<?php

/**
 * catalog_submission.php — Submit a packaged template to the publication catalog.
 *
 * Shared by the Package & Publish endpoint (publish_to_catalog.php) and the
 * command-line promotion tool (submit_template_cli.php), so both apply the same
 * validation and catalog identity rules. Folder roots are parameters rather than
 * globals so the same code runs in the web app, on the CLI, and in tests.
 *
 * Steps:
 *  1. Validate the manifest, downloads, naming and publication metadata.
 *  2. Prepare and verify a replacement copy, preserving the previous release.
 *  3. Activate files and update catalog rows, restoring files if the transaction fails.
 */

declare(strict_types=1);

require_once __DIR__ . '/package_publish.php';
require_once __DIR__ . '/publication_catalog.php';

use HOAKit\Db;

/**
 * @return array{success:true, published:bool, packageFolderName:string, metadata:array,
 *               validation:array{valid:bool, issues:list<string>}, publications:list<array>, message:string}
 * @throws RuntimeException when the package is invalid or cannot be copied
 */
function submitTemplateToCatalog(int $authorId, string $templateName, string $authorfilesRoot, string $publicationsRoot): array
{
    require_once __DIR__ . '/publication_retirement.php';
    assertCatalogTemplateWritable($authorId, $templateName);
    $templatePath = catalogRetirementFolder($authorfilesRoot, $authorId, $templateName);
    $sourcePath = $templatePath . '/' . $authorId . '_' . $templateName;
    sharedContentAssertPackageCurrent($templatePath, $sourcePath);
    $revision = sharedContentReview($templatePath)['revision'];
    $result = submitCatalogPackage($authorId, $templateName, $sourcePath, $publicationsRoot);
    try {
        sharedContentReviewPublished($templatePath, 'local', $revision);
    } catch (Throwable $e) {
        error_log('Shared content publication tracking failed: ' . $e->getMessage());
        $result['warnings'][] = 'The publication succeeded, but its shared-content publication status could not be recorded: ' . $e->getMessage();
    }
    return $result;
}

/** Validate an unpacked release without changing catalog files or rows. */
function catalogPackageDetails(string $sourcePath, string $templateName, bool $requireValidMetadata = false): array
{
    if (!isSafeCatalogFolderName($templateName) || !is_dir($sourcePath) || is_link($sourcePath)) {
        throw new RuntimeException('Package folder not found or unsafe. Create the package first.');
    }
    $manifest = requirePackagedPublicationsManifest($sourcePath);
    validatePublicationDownloadFiles($sourcePath, $manifest);
    $error = templateIdMismatchError($manifest, $templateName);
    if ($error !== null) throw new RuntimeException($error);
    $catalogEntries = [];
    $issues = [];
    foreach (catalogPublicationsInManifest($manifest) as $publication) {
        $error = catalogPublicationNamingError($publication);
        if ($error !== null) throw new RuntimeException($error);
        $yamlPath = getPublicationYamlPath($sourcePath, $publication);
        if ($yamlPath === null) throw new RuntimeException("Missing metadata for publication {$publication['id']}.");
        $yaml = file_get_contents($yamlPath);
        if ($yaml === false) throw new RuntimeException('Cannot read publication metadata.');
        $metadata = parseYamlMetadata($yaml);
        $validation = validateTemplateMetadata($metadata, $templateName);
        foreach ($validation['issues'] as $issue) $issues[] = $publication['label'] . ': ' . $issue;
        $catalogEntries[] = ['publication' => $publication, 'metadata' => $metadata, 'valid' => $validation['valid']];
    }
    if ($requireValidMetadata && $issues) throw new RuntimeException(implode(' ', $issues));
    return ['manifest' => $manifest, 'entries' => $catalogEntries, 'validation' => ['valid' => !$issues, 'issues' => $issues]];
}

/** Hash the files actually copied by the packager; never traverse symlinks. */
function catalogPackageFingerprint(string $path): string
{
    if (is_link($path) || (file_exists($path) && !is_dir($path))) throw new RuntimeException('Unsafe catalog package path.');
    if (!is_dir($path)) return hash('sha256', 'missing');
    $files = [];
    $walk = static function (string $dir, string $prefix) use (&$walk, &$files): void {
        foreach (new FilesystemIterator($dir, FilesystemIterator::SKIP_DOTS) as $entry) {
            if ($entry->isLink()) throw new RuntimeException('Package contains a symbolic link.');
            if (packagePublishShouldSkipCopyEntry($entry->getPathname())) continue;
            $name = $prefix . $entry->getFilename();
            if ($entry->isDir()) {
                $files[$name . '/'] = 'directory';
                $walk($entry->getPathname(), $name . '/');
            } elseif ($entry->isFile()) {
                $hash = hash_file('sha256', $entry->getPathname());
                if ($hash === false) throw new RuntimeException('Cannot verify package file.');
                $files[$name] = $hash;
            } else {
                throw new RuntimeException('Package contains a non-regular file.');
            }
        }
    };
    $walk($path, '');
    ksort($files);
    return hash('sha256', json_encode($files, JSON_THROW_ON_ERROR));
}

/** Shared local/CLI/remote release activation, with filesystem rollback on DB failure. */
function submitCatalogPackage(int $authorId, string $templateName, string $sourcePath, string $publicationsRoot, ?string $backupPath = null, bool $requireValidMetadata = false, ?bool $catalogHidden = null): array
{
    if ($authorId <= 0 || !isSafeCatalogFolderName($templateName)) {
        throw new RuntimeException('Invalid author or template folder name.');
    }
    require_once __DIR__ . '/publication_retirement.php';
    assertCatalogTemplateWritable($authorId, $templateName);

    // The package folder is prefixed with the author id, e.g. "1_Directors_Handbook"
    $packageFolderName = $authorId . '_' . $templateName;
    $destPath = catalogRetirementFolder($publicationsRoot, $authorId, $templateName, true);
    $destBasePath = dirname($destPath) . '/';

    if (!is_dir($sourcePath)) {
        throw new RuntimeException('Package folder not found. Please ensure the package has been created.');
    }

    // 1. Validate the package before changing anything already in the catalog
    $sourceHash = catalogPackageFingerprint($sourcePath);
    $details = catalogPackageDetails($sourcePath, $templateName, $requireValidMetadata);
    if (!hash_equals($sourceHash, catalogPackageFingerprint($sourcePath))) {
        throw new RuntimeException('Package changed during validation. Rebuild and submit it again.');
    }
    $manifest = $details['manifest'];
    $catalogEntries = $details['entries'];
    $validation = $details['validation'];
    $allIssues = $validation['issues'];

    // 2. Replace the catalog copy of this template
    if (!is_dir($destBasePath) && !mkdir($destBasePath, 0755, true)) {
        throw new RuntimeException('Failed to create author directory structure.');
    }
    $candidate = $destBasePath . '.catalog-new-' . bin2hex(random_bytes(16));
    $previous = $destBasePath . '.catalog-old-' . bin2hex(random_bytes(16));
    $hadPrevious = is_dir($destPath);
    $movedPrevious = false;
    $activated = false;
    try {
        if (!copyDirectoryRecursive($sourcePath, $candidate) ||
            !hash_equals($sourceHash, catalogPackageFingerprint($candidate)) ||
            !hash_equals($sourceHash, catalogPackageFingerprint($sourcePath))) {
            throw new RuntimeException('Failed to prepare and verify the catalog release.');
        }
        if ($backupPath !== null && $hadPrevious) {
            $previousHash = catalogPackageFingerprint($destPath);
            if (file_exists($backupPath) || !copyDirectoryRecursive($destPath, $backupPath) ||
                !hash_equals($previousHash, catalogPackageFingerprint($backupPath)) ||
                !hash_equals($previousHash, catalogPackageFingerprint($destPath))) {
                throw new RuntimeException('Cannot preserve the previous release. Nothing was published.');
            }
        }
        $savedEntries = Db::transaction(static function () use ($catalogEntries, $authorId, $templateName, $candidate, $previous, $destPath, $hadPrevious, $catalogHidden, &$movedPrevious, &$activated) {
            if ($hadPrevious) {
                if (!rename($destPath, $previous)) throw new RuntimeException('Cannot move the previous release aside.');
                $movedPrevious = true;
            }
            if (!rename($candidate, $destPath)) throw new RuntimeException('Cannot activate the prepared release.');
            $activated = true;
            $saved = [];
            foreach ($catalogEntries as $entry) {
                $publication = upsertCatalogPublication($authorId, $templateName, $entry['publication'], $entry['metadata'], $entry['valid'])
                    + ['title' => $entry['metadata']['title']];
                if ($catalogHidden !== null) {
                    if (!$entry['valid']) throw new RuntimeException('Catalog visibility cannot be changed for invalid publication metadata.');
                    Db::execute('UPDATE publications SET pub_enable = IF(?, pub_enable, 1), pub_author_withdrawn = ? WHERE pub_id = ?',
                        [$catalogHidden ? 1 : 0, $catalogHidden ? 1 : 0, $publication['pub_id']]);
                    $publication['enabled'] = !$catalogHidden;
                    $publication['author_withdrawn'] = $catalogHidden;
                }
                $saved[] = $publication;
            }
            return $saved;
        });
    } catch (Throwable $error) {
        error_log('Catalog release failed: ' . $error->getMessage());
        if ($activated && !rename($destPath, $candidate)) {
            throw new RuntimeException('Publication failed and file recovery needs administrator attention. Previous files were preserved.', 0, $error);
        }
        if ($movedPrevious && !rename($previous, $destPath)) {
            throw new RuntimeException('Publication failed and the previous release could not be restored. Contact an administrator.', 0, $error);
        }
        if (is_dir($candidate)) {
            try {
                removeCatalogDeletionTree($candidate);
            } catch (Throwable $cleanupError) {
                error_log('Failed catalog release cleanup: ' . $cleanupError->getMessage());
                throw new RuntimeException('Publication failed; previous catalog files were restored, but temporary release cleanup needs administrator attention.', 0, $error);
            }
        }
        throw $error;
    }
    $warnings = [];
    if ($movedPrevious) {
        try {
            removeCatalogDeletionTree($previous);
        } catch (Throwable $error) {
            error_log('Catalog release activated, but previous-copy cleanup failed: ' . $error->getMessage());
            $warnings[] = 'Published successfully, but temporary previous-copy cleanup needs administrator attention.';
        }
    }

    $published = !in_array(false, array_column($savedEntries, 'enabled'), true);
    $metadata = [];
    foreach ($catalogEntries as $entry) {
        if ($entry['publication']['id'] === (string)$manifest['primary_publication']) {
            $metadata = $entry['metadata'];
        }
    }

    if (!$validation['valid']) {
        $message = 'Template submitted to catalog with validation issues: ' . implode(', ', $allIssues);
    } elseif ($catalogHidden === true) {
        $message = 'Package installed on the live website. Its publications are hidden from the catalog as requested. This does not make the files private.';
    } elseif (!$published) {
        $message = 'Your package was submitted and its publication information passed all checks. ';
        foreach ($savedEntries as $entry) {
            if ($entry['enabled']) {
                continue;
            }
            $name = '"' . $entry['title'] . '" (catalog entry #' . $entry['pub_id'] . ')';
            if ($entry['author_withdrawn']) {
                $message .= $name . ' is not visible in Create Documents because you previously hid it. '
                    . 'Return to Templates & Content Files, click Unpublish, select this publication, and click Show in catalog. '
                    . 'If it is still unavailable, ask a site administrator to enable this catalog entry. ';
            } else {
                $message .= $name . ' is not visible in Create Documents because its catalog setting is disabled. '
                    . 'Ask a site administrator to enable this entry: Site Administration > Template Catalog > check Shown. '
                    . 'Authors cannot change this administrator setting. ';
            }
        }
        $message .= 'You do not need to rebuild or submit the package again.';
    } else {
        $message = 'Template successfully published to catalog and enabled for users.';
    }

    return [
        'success' => true,
        'published' => $published,
        'packageFolderName' => $packageFolderName,
        'metadata' => $metadata,
        'validation' => $validation,
        'publications' => $savedEntries,
        'message' => $message,
        'warnings' => $warnings,
    ];
}

/**
 * Read the catalog fields from publication YAML (top-level "key: value" lines).
 *
 * @return array{title:string, subtitle:string, description:string, author:string, date:string}
 */
function parseYamlMetadata($yamlContent)
{
    $metadata = [
        'title' => '',
        'subtitle' => '',
        'description' => '',
        'author' => '',
        'date' => ''
    ];

    foreach (explode("\n", (string)$yamlContent) as $line) {
        $line = trim($line);
        if ($line === '' || strpos($line, '#') === 0 || strpos($line, ':') === false) {
            continue;
        }
        [$key, $value] = explode(':', $line, 2);
        $key = trim(strtolower($key));
        if (array_key_exists($key, $metadata)) {
            $metadata[$key] = trim($value, " \t\n\r\0\x0B\"'");
        }
    }

    return $metadata;
}

/**
 * Catalog entries need a title and a description.
 *
 * @return array{valid:bool, issues:list<string>}
 */
function validateTemplateMetadata($metadata, $templateName)
{
    $issues = [];
    if (empty($metadata['title'])) {
        $issues[] = 'Missing title in YAML metadata. Enter a Title in Finalize Publication Info.';
    }
    if (empty($metadata['description'])) {
        $issues[] = 'Missing description in YAML metadata. Enter a Description in Finalize Publication Info; a Subtitle does not replace the Description.';
    }

    return [
        'valid' => empty($issues),
        'issues' => $issues
    ];
}
