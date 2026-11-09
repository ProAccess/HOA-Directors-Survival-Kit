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
 *  1. Validate the package: manifest, template_id, and catalog naming rules.
 *  2. Replace the catalog copy at publications/authors/{author}/templates/{template}.
 *  3. Read each catalog publication's YAML metadata (internal publications are skipped).
 *  4. Record one catalog row per publication (see publication_catalog.php).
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
    if ($authorId <= 0 || !isSafeCatalogFolderName($templateName)) {
        throw new RuntimeException('Invalid author or template folder name.');
    }
    require_once __DIR__ . '/publication_retirement.php';
    assertCatalogTemplateWritable($authorId, $templateName);

    // The package folder is prefixed with the author id, e.g. "1_Directors_Handbook"
    $packageFolderName = $authorId . '_' . $templateName;
    $sourcePath = rtrim($authorfilesRoot, '/') . '/' . $authorId . '/templates/' . $templateName . '/' . $packageFolderName;
    $destBasePath = rtrim($publicationsRoot, '/') . '/authors/' . $authorId . '/templates/';
    $destPath = $destBasePath . $templateName;

    if (!is_dir($sourcePath)) {
        throw new RuntimeException('Package folder not found. Please ensure the package has been created.');
    }

    // 1. Validate the package before changing anything already in the catalog
    $manifest = requirePackagedPublicationsManifest($sourcePath);
    validatePublicationDownloadFiles($sourcePath, $manifest);
    $templateIdError = templateIdMismatchError($manifest, $templateName);
    if ($templateIdError !== null) {
        throw new RuntimeException($templateIdError);
    }
    $catalogPublications = catalogPublicationsInManifest($manifest);
    foreach ($catalogPublications as $publication) {
        $namingError = catalogPublicationNamingError($publication);
        if ($namingError !== null) {
            throw new RuntimeException($namingError);
        }
    }

    // 2. Replace the catalog copy of this template
    if (!is_dir($destBasePath) && !mkdir($destBasePath, 0755, true)) {
        throw new RuntimeException('Failed to create author directory structure.');
    }
    if (is_dir($destPath) && !deleteDirectoryRecursive($destPath)) {
        throw new RuntimeException('Failed to clear existing publication folder before overwrite.');
    }
    if (!copyDirectoryRecursive($sourcePath, $destPath, true)) {
        throw new RuntimeException('Failed to copy template folder to publications directory.');
    }

    // 3. Read each publication's metadata from the copied package
    $catalogEntries = [];
    $allIssues = [];
    $labelIssues = count($catalogPublications) > 1;
    foreach ($catalogPublications as $publication) {
        $yamlPath = getPublicationYamlPath($destPath, $publication);
        if ($yamlPath === null) {
            throw new RuntimeException("YAML metadata for publication {$publication['id']} was not copied to the catalog.");
        }
        $entryMetadata = parseYamlMetadata((string)file_get_contents($yamlPath));
        $entryValidation = validateTemplateMetadata($entryMetadata, $templateName);
        foreach ($entryValidation['issues'] as $issue) {
            $allIssues[] = ($labelIssues ? $publication['label'] . ': ' : '') . $issue;
        }
        $catalogEntries[] = [
            'publication' => $publication,
            'metadata' => $entryMetadata,
            'valid' => $entryValidation['valid'],
        ];
    }
    $validation = ['valid' => empty($allIssues), 'issues' => $allIssues];

    // 4. Record one catalog row per manifest publication
    $savedEntries = Db::transaction(static function () use ($catalogEntries, $authorId, $templateName) {
        $saved = [];
        foreach ($catalogEntries as $entry) {
            $saved[] = upsertCatalogPublication($authorId, $templateName, $entry['publication'], $entry['metadata'], $entry['valid'])
                + ['title' => $entry['metadata']['title']];
        }
        return $saved;
    });

    $published = !in_array(false, array_column($savedEntries, 'enabled'), true);
    $metadata = [];
    foreach ($catalogEntries as $entry) {
        if ($entry['publication']['id'] === (string)$manifest['primary_publication']) {
            $metadata = $entry['metadata'];
        }
    }

    if (!$validation['valid']) {
        $message = 'Template submitted to catalog with validation issues: ' . implode(', ', $allIssues);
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
