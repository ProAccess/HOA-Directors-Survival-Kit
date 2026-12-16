<?php

/**
 * Package & Publish Utility Functions
 * 
 * This file contains specialized functions for template packaging and publishing operations.
 * Separated from file_functions.php for better organization and maintainability.
 * 
 * Dependencies: Requires config.php and session management from calling context.
 */

// Note: This file is included by file_functions.php, so session and config are already available
require_once __DIR__ . '/publications_manifest.php';
require_once __DIR__ . '/publication_thumbnails.php';
require_once __DIR__ . '/shared_content.php';

/**
 * Recursively delete a directory and all its contents
 * 
 * @param string $dir - Directory path to delete
 * @return bool - Success status
 */
function deleteDirectoryRecursive($dir)
{
    require_once __DIR__ . '/publication_retirement.php';
    assertCatalogDevelopmentWrite($dir);
    if (!is_dir($dir)) {
        error_log("deleteDirectoryRecursive: Path is not a directory: " . $dir);
        return false;
    }

    error_log("deleteDirectoryRecursive: Processing directory: " . $dir);

    $files = array_diff(scandir($dir), array('.', '..'));
    foreach ($files as $file) {
        $path = $dir . DIRECTORY_SEPARATOR . $file;
        if (is_dir($path)) {
            if (!deleteDirectoryRecursive($path)) {
                error_log("deleteDirectoryRecursive: Failed to delete subdirectory: " . $path);
                return false;
            }
        } else {
            if (!unlink($path)) {
                $lastError = error_get_last();
                error_log("deleteDirectoryRecursive: Failed to delete file: " . $path . " - Error: " . ($lastError ? $lastError['message'] : 'Unknown error'));
                return false;
            }
        }
    }

    for ($attempt = 0; $attempt < 3; $attempt++) {
        error_clear_last();
        if (@rmdir($dir)) {
            error_log("deleteDirectoryRecursive: Successfully removed directory: " . $dir);
            return true;
        }
        $lastError = error_get_last();
        // Finder can recreate metadata after the initial directory scan.
        $remaining = scandir($dir);
        if ($remaining === false) {
            error_log("deleteDirectoryRecursive: Cannot inspect remaining entries: " . $dir);
            return false;
        }
        $remaining = array_values(array_diff($remaining, ['.', '..']));
        if (!$remaining || $attempt === 2) {
            error_log("deleteDirectoryRecursive: Failed to remove directory: " . $dir . " - Error: " . ($lastError ? $lastError['message'] : 'Unknown error'));
            return false;
        }
        foreach ($remaining as $name) {
            $path = $dir . DIRECTORY_SEPARATOR . $name;
            if (($name !== '.DS_Store' && $name !== 'Thumbs.db' && !str_starts_with($name, '._')) ||
                (is_dir($path) && !is_link($path))) {
                error_log("deleteDirectoryRecursive: Unexpected entry appeared during cleanup: " . $path);
                return false;
            }
        }
        error_log("deleteDirectoryRecursive: Retrying removal after OS metadata reappeared: " . $dir);
        foreach ($remaining as $name) {
            $path = $dir . DIRECTORY_SEPARATOR . $name;
            if (!unlink($path)) {
                error_log("deleteDirectoryRecursive: Failed to remove recreated metadata: " . $path);
                return false;
            }
        }
    }
    return false;
}

/**
 * Recursively copy a directory and all its contents
 * 
 * @param string $src - Source directory path
 * @param string $dst - Destination directory path
 * @return bool - Success status
 */
function packagePublishShouldSkipEntry(string $name): bool
{
    if ($name === '.DS_Store' || $name === 'Thumbs.db' || $name === '.template-settings.lock') {
        return true;
    }

    // AppleDouble sidecars and Office lock files.
    return str_starts_with($name, '._') || str_starts_with($name, '~$');
}

function packagePublishIsConflictCopyWithBaseSibling(string $fullPath): bool
{
    $name = basename($fullPath);
    if (!preg_match('/^(.*)\s+(\d+)(\.[^.]*)?$/', $name, $m)) {
        return false;
    }

    $base = rtrim((string)$m[1]);
    $ext = (string)($m[3] ?? '');
    if ($base === '') {
        return false;
    }

    return file_exists(dirname($fullPath) . DIRECTORY_SEPARATOR . $base . $ext);
}

function packagePublishShouldSkipCopyEntry(string $fullPath): bool
{
    $name = basename($fullPath);
    return packagePublishShouldSkipEntry($name)
        || stripos($name, ' copy') !== false
        || packagePublishIsConflictCopyWithBaseSibling($fullPath);
}

function packagePublishDirectoryIterator(string $path, int $mode = RecursiveIteratorIterator::SELF_FIRST): RecursiveIteratorIterator
{
    return new RecursiveIteratorIterator(
        new RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator($path, RecursiveDirectoryIterator::SKIP_DOTS),
            static fn(SplFileInfo $entry): bool => !packagePublishShouldSkipCopyEntry($entry->getPathname())
        ),
        $mode
    );
}

/** Hash package inputs and the resulting artifacts without following links. */
function packagePublishFingerprint(array $paths, array $context = []): string
{
    $entries = [];
    $walk = static function (string $path, string $relative) use (&$walk, &$entries): void {
        if (is_link($path)) throw new RuntimeException('Cannot verify a symbolic link in the package: ' . $relative);
        if (is_dir($path)) {
            $entries[$relative . '/'] = 'directory';
            $children = scandir($path);
            if ($children === false) throw new RuntimeException('Cannot inspect package input: ' . $relative);
            foreach ($children as $name) {
                if ($name === '.' || $name === '..' || packagePublishShouldSkipCopyEntry($path . '/' . $name)) continue;
                $walk($path . '/' . $name, $relative . '/' . $name);
            }
        } elseif (is_file($path)) {
            $hash = hash_file('sha256', $path);
            if ($hash === false) throw new RuntimeException('Cannot verify package file: ' . $relative);
            $entries[$relative] = $hash;
        } else {
            throw new RuntimeException('Package input is missing or not a regular file: ' . $relative);
        }
    };
    foreach ($paths as $relative => $path) $walk($path, $relative);
    ksort($entries);
    return hash('sha256', json_encode([$context, $entries], JSON_THROW_ON_ERROR));
}

function packagePublishSourceFingerprint(string $templatePath, string $packageName): string
{
    global $publish_config;
    $rules = $publish_config['packaging_rules'] ?? [];
    $settingsFiles = [];
    $manifest = requirePackagedPublicationsManifest($templatePath, $settingsFiles);
    $testMarkdown = array_map(static fn(string $entry): string => 'Customized_' . $entry,
        array_column($manifest['publications'], 'entry_file'));
    $rootRules = $rules['include_root_files'] ?? [];
    $extensions = array_map('strtolower', (array)($rules['examples_folder']['source_extensions'] ?? ['html', 'pdf']));
    $folders = array_merge((array)($rules['include_folders'] ?? ['images-md', 'css-md']),
        ['cover', SHARED_CONTENT_TEMPLATE_FOLDER, $rules['examples_folder']['folder_name'] ?? 'examples']);
    $paths = [];
    $items = scandir($templatePath);
    if ($items === false) throw new RuntimeException('Cannot inspect template files.');
    foreach ($items as $name) {
        if ($name === '.' || $name === '..' || $name === $packageName || stripos($name, ' copy') !== false) continue;
        $path = $templatePath . '/' . $name;
        if (is_dir($path) && (in_array($name, $folders, true) || \HOAKit\HtmlSupportAssets::isSupportFolder($name))) {
            $paths[$name] = $path;
        } elseif (is_file($path)) {
            $temporary = (str_starts_with($name, 'temp_') && !str_starts_with($name, 'html_dependencies_')) ||
                (str_contains($name, '_temp') && !str_starts_with($name, 'Customized_'));
            $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            if ($name === '_publications.json' || in_array($name, $settingsFiles, true) ||
                (($rootRules['md'] ?? 'all') === 'all' && $extension === 'md' && !$temporary && !in_array($name, $testMarkdown, true)) ||
                str_ends_with($name, (string)($rootRules['yaml'] ?? '_YAML.yaml')) ||
                str_ends_with($name, '_YAML.txt') || (in_array($extension, $extensions, true) && !$temporary)) {
                $paths[$name] = $path;
            }
        }
    }
    $html = null;
    foreach ($paths as $name => $path) {
        if (!is_dir($path) || !preg_match('/^temp_hoakit_[a-f0-9]{32}_.+_files$/i', $name)) continue;
        if ($html === null) {
            $html = [];
            $examplePath = $templatePath . '/' . ($rules['examples_folder']['folder_name'] ?? 'examples');
            $candidates = array_values(array_filter($paths, static fn(string $item): bool =>
                is_file($item) && strtolower(pathinfo($item, PATHINFO_EXTENSION)) === 'html'));
            if (is_dir($examplePath)) {
                $examples = scandir($examplePath);
                if ($examples === false) throw new RuntimeException('Cannot inspect the examples folder.');
                foreach ($examples as $example) {
                    $candidate = $examplePath . '/' . $example;
                    if (is_file($candidate) && strtolower(pathinfo($example, PATHINFO_EXTENSION)) === 'html') $candidates[] = $candidate;
                }
            }
            foreach ($candidates as $candidate) {
                $content = file_get_contents($candidate);
                if ($content === false) throw new RuntimeException('Cannot inspect an HTML example.');
                $html[] = rawurldecode(html_entity_decode($content, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            }
        }
        if (!array_filter($html, static fn(string $content): bool => str_contains($content, $name . '/'))) {
            unset($paths[$name]);
        }
    }
    return packagePublishFingerprint($paths, $rules);
}

function packagePublishReadiness(string $templatePath, string $packageName): array
{
    $recordPath = $templatePath . '/.package-readiness.json';
    if (!file_exists($recordPath)) return ['ready' => false, 'reason' => 'Package this template to record its readiness.'];
    if (is_link($recordPath) || !is_file($recordPath)) throw new RuntimeException('Unsafe package readiness record.');
    $record = json_decode((string)file_get_contents($recordPath), true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($record) || ($record['version'] ?? null) !== 1 ||
        !is_string($record['source'] ?? null) || !is_string($record['package'] ?? null)) {
        throw new RuntimeException('Package readiness record is unreadable. Package the template again.');
    }
    $packagePath = $templatePath . '/' . $packageName;
    $zipPath = $templatePath . '/' . $packageName . '.zip';
    if (!is_dir($packagePath) || !is_file($zipPath)) return ['ready' => false, 'reason' => 'The package folder or ZIP is missing.'];
    if (!hash_equals($record['source'], packagePublishSourceFingerprint($templatePath, $packageName)) ||
        !hash_equals($record['package'], packagePublishFingerprint(['package' => $packagePath, 'package.zip' => $zipPath]))) {
        return ['ready' => false, 'reason' => 'Template or package files changed since packaging.'];
    }
    sharedContentAssertPackageCurrent($templatePath, $packagePath, $zipPath);
    return ['ready' => true, 'revision' => sharedContentReview($templatePath)['revision']];
}

function validateReusableCoverAssets(string $templatePath, array $replacements = [], array $excluded = []): void
{
    $coverDir = rtrim($templatePath, '/') . '/cover';
    if (!is_dir($coverDir)) return;
    foreach (packagePublishDirectoryIterator($coverDir, RecursiveIteratorIterator::LEAVES_ONLY) as $file) {
        if (!$file->isFile() || strtolower($file->getExtension()) !== 'svg') continue;
        $previous = libxml_use_internal_errors(true);
        try {
            $doc = new DOMDocument();
            $relative = substr($file->getPathname(), strlen($coverDir) + 1);
            $loaded = isset($replacements[$relative])
                ? $doc->loadXML($replacements[$relative], LIBXML_NONET)
                : $doc->load($file->getPathname(), LIBXML_NONET);
            if (!$loaded || $doc->doctype
                || !$doc->documentElement || $doc->documentElement->localName !== 'svg'
                || $doc->documentElement->namespaceURI !== 'http://www.w3.org/2000/svg') {
                throw new RuntimeException('Invalid cover SVG: ' . $file->getFilename());
            }
            $xpath = new DOMXPath($doc);
            $xpath->registerNamespace('svg', 'http://www.w3.org/2000/svg');
            $legacyTexts = $xpath->query('//*[@id="hoakit-overlays"]//svg:text'
                . '[not(@data-cover-template-placeholder) and not(@data-cover-template-node)]');
            $legacyFields = 0;
            $normal = static fn(string $value): string => strtolower((string)preg_replace('/\s+/u', '', $value));
            foreach ($legacyTexts as $text) {
                $name = $text->getAttribute('data-name') ?: $text->getAttribute('id');
                if (!preg_match('/^(title|subtitle|date|byline|author|position)(?:[-_ ]?[0-9]+)?$/i', $name, $match)) continue;
                $legacyFields++;
                $field = strtolower($match[1]);
                $source = $text->hasAttribute('data-text') ? $text->getAttribute('data-text') : $text->textContent;
                $placeholder = in_array($normal($source), [$field, $field . ':', '{' . $field . '}',
                    '{' . $field . '_complete}'], true);
                $original = $text->getAttribute('data-cover-original-text');
                $expression = $original !== '' && str_contains($original, '{') && str_contains($original, '}')
                    && $original === $source;
                if ((!$placeholder && !$expression)
                    || $normal($text->textContent) !== $normal($source)
                    || ($text->hasAttribute('data-cover-original-text') && $original !== $source)) {
                    throw new RuntimeException('The legacy cover contains rendered text without a reusable placeholder: '
                        . $file->getFilename());
                }
            }
            $texts = $xpath->query('//svg:text[@data-cover-template-placeholder or @data-cover-template-node]');
            foreach ($texts as $text) {
                if ($text->hasAttribute('data-cover-template-node')) {
                    $source = new DOMDocument();
                    if (!$source->loadXML($text->getAttribute('data-cover-template-node'), LIBXML_NONET)
                        || $source->doctype || !$source->documentElement
                        || $source->documentElement->localName !== 'text'
                        || $source->documentElement->namespaceURI !== 'http://www.w3.org/2000/svg'
                        || $source->documentElement->textContent !== $text->textContent) {
                        throw new RuntimeException('The cover contains rendered test-profile text: ' . $file->getFilename());
                    }
                    foreach (['data-text', 'data-text-override', 'data-cover-original-text', 'data-cover-template-placeholder'] as $name) {
                        if ($text->hasAttribute($name) !== $source->documentElement->hasAttribute($name)
                            || ($text->hasAttribute($name) && $text->getAttribute($name) !== $source->documentElement->getAttribute($name))) {
                            throw new RuntimeException('The cover contains rendered test-profile metadata: ' . $file->getFilename());
                        }
                    }
                }
                if ($text->hasAttribute('data-cover-template-placeholder')) {
                    $placeholder = $text->getAttribute('data-cover-template-placeholder');
                    foreach (['data-text', 'data-cover-original-text'] as $name) {
                        if ($text->hasAttribute($name) && $text->getAttribute($name) !== $placeholder) {
                            throw new RuntimeException('The cover contains rendered test-profile text: ' . $file->getFilename());
                        }
                    }
                    $visible = strtolower((string)preg_replace('/\s+/u', '', $text->textContent));
                    $expected = strtolower((string)preg_replace('/\s+/u', '', $placeholder));
                    if ($visible !== $expected) {
                        throw new RuntimeException('The cover contains rendered test-profile text: ' . $file->getFilename());
                    }
                }
            }
            if ($texts->length || $legacyFields) {
                $stem = pathinfo($file->getFilename(), PATHINFO_FILENAME);
                foreach (new DirectoryIterator($file->getPath()) as $sibling) {
                    if (!$sibling->isFile()) continue;
                    $relativeSibling = substr($sibling->getPathname(), strlen($coverDir) + 1);
                    if (isset($excluded[$relativeSibling])) continue;
                    if (strcasecmp(pathinfo($sibling->getFilename(), PATHINFO_FILENAME), $stem) === 0
                        && in_array(strtolower($sibling->getExtension()), ['pdf', 'png', 'jpg', 'jpeg'], true)) {
                        throw new RuntimeException('The cover has a rendered PDF or image that may contain test-profile data: '
                            . $sibling->getFilename() . '. Reusable cover packaging is not ready.');
                    }
                }
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }
}

function prepareReusableCoverAssets(string $templatePath, array $requests): array
{
    $coverDir = rtrim($templatePath, '/') . '/cover';
    if (!is_dir($coverDir)) {
        if ($requests) throw new RuntimeException('The publication cover folder is missing.');
        return ['replacements' => [], 'excluded' => []];
    }
    $svgFiles = [];
    foreach (packagePublishDirectoryIterator($coverDir, RecursiveIteratorIterator::LEAVES_ONLY) as $file) {
        if ($file->isFile() && strtolower($file->getExtension()) === 'svg') {
            $relative = substr($file->getPathname(), strlen($coverDir) + 1);
            $svgFiles[$relative] = $file->getPathname();
        }
    }
    $replacements = [];
    $excluded = [];
    foreach ($requests as $relative => $request) {
        if (!is_string($relative) || !isset($svgFiles[$relative]) || !is_array($request)
            || is_link($svgFiles[$relative])) {
            throw new RuntimeException('Invalid reusable cover artwork request.');
        }
        $original = file_get_contents($svgFiles[$relative]);
        if ($original === false) throw new RuntimeException('Cannot read the saved cover artwork.');
        $reusable = \HOAKit\CoverTextPatches::apply($original, $original, $request, true);
        $doc = new DOMDocument();
        if (!$doc->loadXML($reusable, LIBXML_NONET)) throw new RuntimeException('Invalid reusable cover artwork.');
        $xpath = new DOMXPath($doc);
        $xpath->registerNamespace('svg', 'http://www.w3.org/2000/svg');
        if (!$xpath->query('//svg:text[@data-cover-template-placeholder or @data-cover-template-node]')->length) continue;
        $replacements[$relative] = $reusable;
        $stem = pathinfo($relative, PATHINFO_FILENAME);
        $folder = dirname($relative);
        foreach (new DirectoryIterator(dirname($svgFiles[$relative])) as $sibling) {
            if (!$sibling->isFile() || strcasecmp(pathinfo($sibling->getFilename(), PATHINFO_FILENAME), $stem) !== 0
                || !in_array(strtolower($sibling->getExtension()), ['pdf', 'png', 'jpg', 'jpeg'], true)) continue;
            $key = ($folder === '.' ? '' : $folder . '/') . $sibling->getFilename();
            $excluded[$key] = true;
        }
    }
    foreach ($excluded as $relative => $_) {
        $name = basename($relative);
        foreach ($svgFiles as $path) {
            $content = file_get_contents($path);
            if ($content === false) throw new RuntimeException('Cannot inspect cover artwork references.');
            if (stripos($content, $name) !== false || stripos($content, rawurlencode($name)) !== false) {
                throw new RuntimeException('A rendered cover asset is also referenced by SVG artwork: ' . $name);
            }
        }
    }
    validateReusableCoverAssets($templatePath, $replacements, $excluded);
    return ['replacements' => $replacements, 'excluded' => $excluded];
}

function copyReusableCoverAssets(string $source, string $destination, array $plan): void
{
    if (!is_dir($destination) && !mkdir($destination, 0755, true)) {
        throw new RuntimeException('Cannot create the package cover folder.');
    }
    foreach (packagePublishDirectoryIterator($source) as $entry) {
        $relative = substr($entry->getPathname(), strlen($source) + 1);
        if (isset($plan['excluded'][$relative])) continue;
        $target = $destination . '/' . $relative;
        if ($entry->isDir()) {
            if (!is_dir($target) && !mkdir($target, 0755, true)) {
                throw new RuntimeException('Cannot create a package cover resource folder.');
            }
        } elseif (isset($plan['replacements'][$relative])) {
            if (file_put_contents($target, $plan['replacements'][$relative]) === false) {
                throw new RuntimeException('Cannot save reusable cover artwork to the package.');
            }
        } elseif (!copy($entry->getPathname(), $target)) {
            throw new RuntimeException('Cannot copy a cover resource to the package.');
        }
    }
}

function copyDirectoryRecursive($src, $dst, $replaceExisting = false)
{
    require_once __DIR__ . '/publication_retirement.php';
    assertCatalogDevelopmentWrite($dst);
    if (!is_dir($src)) {
        error_log("copyDirectoryRecursive: Source is not a directory: " . $src);
        return false;
    }

    if ($replaceExisting && is_dir($dst)) {
        if (!deleteDirectoryRecursive($dst)) {
            error_log("copyDirectoryRecursive: Failed to replace existing destination directory: " . $dst);
            return false;
        }
    }

    // Create destination directory
    if (!is_dir($dst)) {
        if (!mkdir($dst, 0755, true)) {
            error_log("copyDirectoryRecursive: Failed to create destination directory: " . $dst);
            return false;
        }
    }

    error_log("copyDirectoryRecursive: Copying from " . $src . " to " . $dst);

    $files = array_diff(scandir($src), array('.', '..'));
    foreach ($files as $file) {
        $srcPath = $src . DIRECTORY_SEPARATOR . $file;
        if (packagePublishShouldSkipCopyEntry($srcPath)) {
            continue;
        }

        $dstPath = $dst . DIRECTORY_SEPARATOR . $file;

        if (is_dir($srcPath)) {
            if ($replaceExisting && is_dir($dstPath)) {
                if (!deleteDirectoryRecursive($dstPath)) {
                    error_log("copyDirectoryRecursive: Failed to replace subdirectory: " . $dstPath);
                    return false;
                }
            }
            if (!copyDirectoryRecursive($srcPath, $dstPath, false)) {
                error_log("copyDirectoryRecursive: Failed to copy subdirectory: " . $srcPath);
                return false;
            }
        } else {
            if ($replaceExisting && file_exists($dstPath)) {
                if (is_dir($dstPath)) {
                    if (!deleteDirectoryRecursive($dstPath)) {
                        error_log("copyDirectoryRecursive: Failed to replace destination path: " . $dstPath);
                        return false;
                    }
                } else {
                    if (!unlink($dstPath)) {
                        error_log("copyDirectoryRecursive: Failed to replace destination file: " . $dstPath);
                        return false;
                    }
                }
            }
            if (!@copy($srcPath, $dstPath)) {
                $lastError = error_get_last();
                error_log("copyDirectoryRecursive: Failed to copy file: " . $srcPath . " to " . $dstPath .
                    " - Error: " . ($lastError ? $lastError['message'] : 'Unknown error'));
                return false;
            }
        }
    }

    error_log("copyDirectoryRecursive: Successfully copied directory: " . $src . " to " . $dst);
    return true;
}

/**
 * Package a template for publication after successful test conversion
 * Creates a zip file containing template files ready for distribution
 * 
 * @param string $author_id - Author ID for package folder naming
 * @param string $template_folder - Template folder name 
 * @param string $markdown_file - Main markdown file path
 * @param string|null $templates_base_path - Author templates folder; defaults to the session's
 *                                           author-mode path (the CLI passes it explicitly)
 * @return array - Success status and package info
 */
function packageTemplateForPublication($author_id, $template_folder, $markdown_file, ?string $templates_base_path = null, ?array $coverPatches = null)
{
    try {
        require_once __DIR__ . '/../../vendor/autoload.php';
        require_once __DIR__ . '/publication_retirement.php';
        global $publish_config;

        // Determine base paths
        $authorfiles_base = $templates_base_path ?? getFileOperationBasePath($author_id);
        $template_path = $authorfiles_base . $template_folder;
        assertCatalogDevelopmentWrite($template_path);

        $packagingRules = $publish_config['packaging_rules'] ?? [];
        $includeRootFiles = $packagingRules['include_root_files'] ?? [];
        $includeFolders = $packagingRules['include_folders'] ?? ['images-md', 'css-md'];
        $examplesConfig = $packagingRules['examples_folder'] ?? [];
        $mdMode = (string)($includeRootFiles['md'] ?? 'all');
        $yamlSuffix = (string)($includeRootFiles['yaml'] ?? '_YAML.yaml');
        $exampleExtensions = array_map('strtolower', (array)($examplesConfig['source_extensions'] ?? ['html', 'pdf']));
        $examplesFolderName = (string)($examplesConfig['folder_name'] ?? 'examples');

        $includeImagesMd = in_array('images-md', $includeFolders, true);
        $includeCssMd = in_array('css-md', $includeFolders, true);

        if (sharedContentIsLibraryFolder((string)$template_folder)) {
            throw new RuntimeException('common_content is the shared content folder. Package the templates that use it instead.');
        }

        // Validate template folder exists
        if (!is_dir($template_path)) {
            return [
                'success' => false,
                'message' => 'Template folder not found: ' . $template_folder
            ];
        }

        $settingsDefinitionFiles = [];
        $manifest = requirePackagedPublicationsManifest($template_path, $settingsDefinitionFiles);
        validatePublicationDownloadFiles($template_path, $manifest);
        $templateIdError = templateIdMismatchError($manifest, (string)$template_folder);
        if ($templateIdError !== null) {
            throw new RuntimeException($templateIdError);
        }
        $primaryPublication = getPrimaryPublicationFromManifest($manifest);
        $entryFiles = array_column($manifest['publications'], 'entry_file');
        $testMarkdownFiles = array_map(static fn(string $entry): string => 'Customized_' . $entry, $entryFiles);
        $testMarkdownNames = array_map('strtolower', $testMarkdownFiles);
        $collisions = array_values(array_filter($entryFiles, static fn(string $entry): bool =>
            in_array(strtolower($entry), $testMarkdownNames, true)));
        if ($collisions) {
            throw new RuntimeException('A publication entry conflicts with a Test Publish temporary filename: '
                . implode(', ', $collisions) . '. Rename the entry before packaging.');
        }
        $sharedContentIssues = sharedContentPackagingIssues($authorfiles_base, (string)$template_folder);
        if ($sharedContentIssues) {
            throw new RuntimeException('Shared content is not ready. Open Manage shared content for this template: '
                . implode(' ', $sharedContentIssues));
        }
        $coverPlan = null;
        foreach ($manifest['publications'] as $publication) {
            $delivery = getPublicationDeliverySettings($template_path, $publication['entry_file']);
            if ($delivery['customized'] && $delivery['customize']) {
                if ($coverPatches === null) validateReusableCoverAssets($template_path);
                else $coverPlan = prepareReusableCoverAssets($template_path, $coverPatches);
                break;
            }
        }

        // Create package folder name: author_id + "_" + template_folder
        $package_folder_name = $author_id . "_" . $template_folder;
        $package_path = $template_path . "/" . $package_folder_name;

        // Note: Package folder is created within the template directory for easier management        // Remove existing package folder if it exists
        if (is_dir($package_path)) {
            error_log("Packaging: Removing existing package folder: " . $package_path);
            if (!deleteDirectoryRecursive($package_path)) {
                error_log("Packaging: Failed to remove existing package folder: " . $package_path);
                return [
                    'success' => false,
                    'message' => 'Failed to clear existing package folder before repackaging.'
                ];
            }
            error_log("Packaging: Successfully removed existing package folder");
        }

        // Create new package folder
        error_log("Packaging: Attempting to create package folder: " . $package_path);
        $parent_dir = dirname($package_path);
        error_log("Packaging: Parent directory: " . $parent_dir);
        error_log("Packaging: Parent directory exists: " . (is_dir($parent_dir) ? 'YES' : 'NO'));
        error_log("Packaging: Parent directory writable: " . (is_writable($parent_dir) ? 'YES' : 'NO'));

        if (is_dir($parent_dir)) {
            $parent_perms = fileperms($parent_dir);
            error_log("Packaging: Parent directory permissions: " . sprintf('%o', $parent_perms));
        }

        // Clear any previous error state
        error_clear_last();

        // Check if directory already exists before trying to create it
        if (!is_dir($package_path)) {
            if (!mkdir($package_path, 0755, true)) {
                $error = error_get_last();
                error_log("Packaging: mkdir() failed for path: " . $package_path);
                error_log("Packaging: mkdir() error details: " . json_encode($error));
                error_log("Packaging: Attempted permissions: 0755, recursive: true");
                return [
                    'success' => false,
                    'message' => 'Failed to create package folder: ' . $package_path . ' - ' . ($error['message'] ?? 'Unknown mkdir error')
                ];
            }
            error_log("Packaging: Successfully created package folder: " . $package_path);
        } else {
            error_log("Packaging: Package folder already exists, will update contents: " . $package_path);
        }
        error_log("Packaging: Successfully created package folder: " . $package_path);

        $copied_files = [];
        $package_info = [
            'md_files' => [],
            'images' => [],
            'yaml_file' => $primaryPublication['yaml_file'] ?? derivePublicationYamlFilename($primaryPublication['entry_file']),
            'examples' => [],
            'package_folder' => $package_folder_name,
            'package_path' => $package_path
        ];

        // Selective inclusion approach - only scan root level and images-md folder
        // This prevents recursive inclusion of previous packages

        // 1. Scan root level files only (not recursive)
        $root_files = scandir($template_path);
        foreach ($root_files as $item) {
            if ($item === '.' || $item === '..') continue;
            // Skip backups/duplicates that contain " copy"
            if (stripos($item, ' copy') !== false) continue;

            $item_path = $template_path . '/' . $item;

            if (is_file($item_path)) {
                $should_copy = false;
                $destination = null;

                if ($item === '_publications.json' || in_array($item, $settingsDefinitionFiles, true)) {
                    $should_copy = true;
                    $destination = $package_path . '/' . $item;
                }
                // Copy source .md files (templates may use include() function)
                elseif ($mdMode === 'all' && pathinfo($item, PATHINFO_EXTENSION) === 'md') {
                    // Test Publish removes its generated Markdown asynchronously.
                    if (
                        in_array($item, $testMarkdownFiles, true) ||
                        (strpos($item, 'temp_') === 0 && strpos($item, 'html_dependencies_') !== 0) ||
                        (strpos($item, '_temp') !== false && strpos($item, 'Customized_') !== 0)
                    ) {
                        error_log("Packaging: Skipping temporary MD file: " . $item);
                        continue;
                    }

                    $should_copy = true;
                    $destination = $package_path . "/" . $item;
                    $package_info['md_files'][] = $item;
                    error_log("Packaging: Including MD file: " . $item);
                }
                // Copy YAML files ending in "_YAML.yaml" (or legacy _YAML.txt)
                elseif (str_ends_with($item, $yamlSuffix) || str_ends_with($item, '_YAML.txt')) {
                    $should_copy = true;
                    $destination = $package_path . "/" . $item;
                    error_log("Packaging: Including YAML file: " . $item);
                }
                // Collect .html and .pdf files for examples folder (exclude temp_ files but include html_dependencies_ and Customized_ files)
                elseif (in_array(strtolower(pathinfo($item, PATHINFO_EXTENSION)), $exampleExtensions, true)) {
                    // Skip temporary files (temp_, _temp patterns, but NOT html_dependencies_ or Customized_ files)
                    if (
                        (strpos($item, 'temp_') === 0 && strpos($item, 'html_dependencies_') !== 0) ||
                        (strpos($item, '_temp') !== false && strpos($item, 'Customized_') !== 0)
                    ) {
                        error_log("Packaging: Skipping temporary output file: " . $item);
                        continue;
                    }

                    $should_copy = true;
                    // Create examples folder if needed
                    if (!is_dir($package_path . "/" . $examplesFolderName)) {
                        mkdir($package_path . "/" . $examplesFolderName, 0755, true);
                    }
                    $destination = $package_path . "/" . $examplesFolderName . "/" . $item;
                    $package_info['examples'][] = $examplesFolderName . "/" . $item;
                    error_log("Packaging: Moving to " . $examplesFolderName . ": " . $item);
                }

                if ($should_copy && $destination) {
                    // Create destination directory if needed
                    $dest_dir = dirname($destination);
                    if (!is_dir($dest_dir)) {
                        mkdir($dest_dir, 0755, true);
                    }

                    // Copy file
                    if (!copy($item_path, $destination)) {
                        throw new RuntimeException('Failed to copy required package file: ' . $item);
                    }
                    $copied_files[] = $item;
                }
            }
        }

        requirePackagedPublicationsManifest($package_path);

        // 2. Handle images-md folder specifically (if it exists)
        $images_md_path = $template_path . '/images-md';
        if ($includeImagesMd && is_dir($images_md_path)) {
            error_log("Packaging: Including images-md folder");

            // Create images-md folder in package
            $package_images_path = $package_path . '/images-md';
            if (!is_dir($package_images_path)) {
                mkdir($package_images_path, 0755, true);
            }

            // Copy all files from images-md folder recursively
            $images_iterator = packagePublishDirectoryIterator($images_md_path);

            foreach ($images_iterator as $file) {
                $relative_path = substr($file->getRealPath(), strlen($images_md_path) + 1);
                $destination = $package_images_path . '/' . $relative_path;

                if ($file->isDir()) {
                    if (!is_dir($destination)) {
                        mkdir($destination, 0755, true);
                    }
                } elseif ($file->isFile()) {
                    // Create destination directory if needed
                    $dest_dir = dirname($destination);
                    if (!is_dir($dest_dir)) {
                        mkdir($dest_dir, 0755, true);
                    }

                    // Copy file
                    if (copy($file->getRealPath(), $destination)) {
                        $package_info['images'][] = 'images-md/' . $relative_path;
                        $copied_files[] = 'images-md/' . $relative_path;
                    }
                }
            }
        }

        // 2.5. Handle css-md folder specifically (if it exists)
        $css_md_path = $template_path . '/css-md';
        if ($includeCssMd && is_dir($css_md_path)) {
            error_log("Packaging: Including css-md folder");

            // Create css-md folder in package
            $package_css_path = $package_path . '/css-md';
            if (!is_dir($package_css_path)) {
                mkdir($package_css_path, 0755, true);
            }

            // Copy all files from css-md folder recursively
            $css_iterator = packagePublishDirectoryIterator($css_md_path);

            foreach ($css_iterator as $file) {
                $relative_path = substr($file->getRealPath(), strlen($css_md_path) + 1);
                $destination = $package_css_path . '/' . $relative_path;

                if ($file->isDir()) {
                    // Create directory
                    if (!is_dir($destination)) {
                        mkdir($destination, 0755, true);
                    }
                } else {
                    // Create parent directory if it doesn't exist
                    $dest_dir = dirname($destination);
                    if (!is_dir($dest_dir)) {
                        mkdir($dest_dir, 0755, true);
                    }

                    // Copy file
                    if (copy($file->getRealPath(), $destination)) {
                        $package_info['css'][] = 'css-md/' . $relative_path;
                        $copied_files[] = 'css-md/' . $relative_path;
                    }
                }
            }
        }

        // 2.6. Shared content copies travel with the package, keeping the release self-contained.
        // Examples receive the non-Markdown files that HTML examples display.
        $common_path = $template_path . '/' . SHARED_CONTENT_TEMPLATE_FOLDER;
        foreach (sharedContentFiles($common_path) as $relative_path => $hash) {
            $shared_destinations = [SHARED_CONTENT_TEMPLATE_FOLDER . '/' . $relative_path];
            if (strtolower(pathinfo($relative_path, PATHINFO_EXTENSION)) !== 'md') {
                $shared_destinations[] = $examplesFolderName . '/' . SHARED_CONTENT_TEMPLATE_FOLDER . '/' . $relative_path;
            }
            foreach ($shared_destinations as $shared_destination) {
                $destination = $package_path . '/' . $shared_destination;
                if (!is_dir(dirname($destination)) && !mkdir(dirname($destination), 0755, true) && !is_dir(dirname($destination))) {
                    throw new RuntimeException('Failed to create package folder for shared content.');
                }
                if (!copy($common_path . '/' . $relative_path, $destination) || hash_file('sha256', $destination) !== $hash) {
                    throw new RuntimeException('Failed to copy shared content file: common/' . $relative_path);
                }
                $copied_files[] = $shared_destination;
                if (str_starts_with($shared_destination, $examplesFolderName . '/')) {
                    $package_info['examples'][] = $shared_destination;
                }
            }
        }

        // 3.0. Preserve any prebuilt examples folder already in the template
        // This is critical for Create Documents, which expects examples/<pub filename>.pdf and .html
        $template_examples_path = $template_path . '/' . $examplesFolderName;
        if (is_dir($template_examples_path)) {
            error_log("Packaging: Preserving existing " . $examplesFolderName . " folder");
            $package_examples_path = $package_path . '/' . $examplesFolderName;
            if (!copyDirectoryRecursive($template_examples_path, $package_examples_path)) {
                error_log("Packaging: Failed to copy existing " . $examplesFolderName . " folder");
            } else {
                $examples_iterator = packagePublishDirectoryIterator($package_examples_path, RecursiveIteratorIterator::LEAVES_ONLY);
                foreach ($examples_iterator as $file) {
                    if ($file->isFile()) {
                        $relative_path = substr($file->getRealPath(), strlen($package_examples_path) + 1);
                        $package_info['examples'][] = $examplesFolderName . '/' . $relative_path;
                        $copied_files[] = $examplesFolderName . '/' . $relative_path;
                    }
                }
            }
        }

        // 3. Handle HTML resource folders (ending in "_files") - move to examples folder

        // First, clean up any existing _files folders in examples directory
        $examples_path = $package_path . "/examples";
        if (is_dir($examples_path)) {
            $existing_examples = scandir($examples_path);
            foreach ($existing_examples as $existing_item) {
                if ($existing_item === '.' || $existing_item === '..') continue;

                $existing_item_path = $examples_path . '/' . $existing_item;
                if (is_dir($existing_item_path) && \HOAKit\HtmlSupportAssets::isSupportFolder($existing_item)) {
                    error_log("Packaging: Cleaning up existing resource folder in examples: $existing_item");
                    deleteDirectoryRecursive($existing_item_path);
                }
            }
        }

        // Now scan and move new resource folders from template root
        $root_files_scan = scandir($template_path);
        $exampleHtml = null;
        foreach ($root_files_scan as $item) {
            if ($item === '.' || $item === '..') continue;

            $item_path = $template_path . '/' . $item;
            // Skip backup/duplicate folders containing " copy"
            if (stripos($item, ' copy') !== false) continue;
            if (is_dir($item_path) && \HOAKit\HtmlSupportAssets::isSupportFolder($item)) {
                if (preg_match('/^temp_hoakit_[a-f0-9]{32}_.+_files$/i', $item)) {
                    if ($exampleHtml === null) {
                        $exampleHtml = [];
                        foreach (is_dir($examples_path) ? scandir($examples_path) : [] as $example) {
                            $htmlPath = $examples_path . '/' . $example;
                            if (!is_file($htmlPath) || strtolower(pathinfo($example, PATHINFO_EXTENSION)) !== 'html') continue;
                            $content = file_get_contents($htmlPath);
                            if ($content === false) throw new RuntimeException('Cannot read packaged HTML example: ' . $example);
                            $exampleHtml[] = rawurldecode(html_entity_decode($content, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                        }
                    }
                    if (!array_filter($exampleHtml, static fn(string $html): bool => str_contains($html, $item . '/'))) {
                        continue;
                    }
                }
                error_log("Packaging: Moving HTML resource folder to examples: $item");

                // Create examples folder if it doesn't exist
                if (!is_dir($package_path . "/" . $examplesFolderName)) {
                    mkdir($package_path . "/" . $examplesFolderName, 0755, true);
                }

                $package_resource_path = $package_path . '/' . $examplesFolderName . '/' . $item;

                // Copy the entire resource folder to examples (don't move - keep originals for preview)
                if (copyDirectoryRecursive($item_path, $package_resource_path)) {
                    error_log("Packaging: Successfully copied resource folder: $item -> " . $examplesFolderName . "/$item");

                    // Track the moved folder and its contents
                    $resource_iterator = packagePublishDirectoryIterator($package_resource_path, RecursiveIteratorIterator::LEAVES_ONLY);

                    foreach ($resource_iterator as $file) {
                        $relative_path = substr($file->getRealPath(), strlen($package_resource_path) + 1);
                        $package_info['examples'][] = $examplesFolderName . '/' . $item . '/' . $relative_path;
                        $copied_files[] = $examplesFolderName . '/' . $item . '/' . $relative_path;
                    }
                } else {
                    throw new RuntimeException('Failed to copy HTML resource folder: ' . $item);
                }
            }
        }

        // 4. Copy images-md folder to examples folder (for HTML files that need images)
        if ($includeImagesMd && is_dir($images_md_path)) {
            $examples_images_path = $package_path . '/' . $examplesFolderName . '/images-md';
            if (!is_dir($examples_images_path)) {
                if (!is_dir($package_path . "/" . $examplesFolderName)) {
                    mkdir($package_path . "/" . $examplesFolderName, 0755, true);
                }
                mkdir($examples_images_path, 0755, true);
            }

            // Copy all files from images-md folder to examples/images-md
            $images_iterator = packagePublishDirectoryIterator($images_md_path);

            foreach ($images_iterator as $file) {
                $relative_path = substr($file->getRealPath(), strlen($images_md_path) + 1);
                $destination = $examples_images_path . '/' . $relative_path;

                if ($file->isDir()) {
                    if (!is_dir($destination)) {
                        mkdir($destination, 0755, true);
                    }
                } elseif ($file->isFile()) {
                    // Create destination directory if needed
                    $dest_dir = dirname($destination);
                    if (!is_dir($dest_dir)) {
                        mkdir($dest_dir, 0755, true);
                    }

                    // Copy file
                    if (copy($file->getRealPath(), $destination)) {
                        $package_info['examples'][] = $examplesFolderName . '/images-md/' . $relative_path;
                        $copied_files[] = $examplesFolderName . '/images-md/' . $relative_path;
                    }
                }
            }

            error_log("Packaging: Copied images-md folder to " . $examplesFolderName . " for HTML files");
        }

        // 4.5. Copy css-md folder to examples folder (for HTML files that need CSS)
        if ($includeCssMd && is_dir($css_md_path)) {
            $examples_css_path = $package_path . '/' . $examplesFolderName . '/css-md';
            if (!is_dir($examples_css_path)) {
                if (!is_dir($package_path . "/" . $examplesFolderName)) {
                    mkdir($package_path . "/" . $examplesFolderName, 0755, true);
                }
                mkdir($examples_css_path, 0755, true);
            }

            // Copy all files from css-md folder to examples/css-md
            $css_iterator = packagePublishDirectoryIterator($css_md_path);

            foreach ($css_iterator as $file) {
                $relative_path = substr($file->getRealPath(), strlen($css_md_path) + 1);
                $destination = $examples_css_path . '/' . $relative_path;

                if ($file->isDir()) {
                    // Create directory
                    if (!is_dir($destination)) {
                        mkdir($destination, 0755, true);
                    }
                } elseif ($file->isFile()) {
                    // Create destination directory if needed
                    $dest_dir = dirname($destination);
                    if (!is_dir($dest_dir)) {
                        mkdir($dest_dir, 0755, true);
                    }

                    // Copy file
                    if (copy($file->getRealPath(), $destination)) {
                        $package_info['examples'][] = $examplesFolderName . '/css-md/' . $relative_path;
                        $copied_files[] = $examplesFolderName . '/css-md/' . $relative_path;
                    }
                }
            }

            error_log("Packaging: Copied css-md folder to " . $examplesFolderName . " for HTML files");
        }

        // 5. Include cover folder if present (new cover workflow)
        $cover_path = $template_path . '/cover';
        if (is_dir($cover_path)) {
            error_log("Packaging: Including cover folder");
            $package_cover_path = $package_path . '/cover';
            if ($coverPlan !== null) {
                copyReusableCoverAssets($cover_path, $package_cover_path, $coverPlan);
            } elseif (!copyDirectoryRecursive($cover_path, $package_cover_path)) {
                throw new RuntimeException('Failed to copy the cover folder into the package.');
            }
            $cover_iterator = packagePublishDirectoryIterator($package_cover_path, RecursiveIteratorIterator::LEAVES_ONLY);
            foreach ($cover_iterator as $file) {
                if ($file->isFile()) {
                    $relative_path = substr($file->getRealPath(), strlen($package_cover_path) + 1);
                    $package_info['examples'][] = 'cover/' . $relative_path;
                    $copied_files[] = 'cover/' . $relative_path;
                }
            }
        }

        $package_info['thumbnail_warnings'] = [];
        foreach ($manifest['publications'] as $publication) {
            if (($publication['type'] ?? '') === 'internal') continue;
            $entryFile = $publication['entry_file'];
            try {
                $relative = publicationFirstPageThumbnail($entryFile);
                $pdf = $package_path . '/examples/' . pathinfo($entryFile, PATHINFO_FILENAME) . '.pdf';
                if (!is_dir($package_path . '/examples') && !mkdir($package_path . '/examples', 0755, true)) {
                    throw new RuntimeException('Cannot create catalog thumbnail folder.');
                }
                if (is_file($package_path . '/' . $relative) && !unlink($package_path . '/' . $relative)) {
                    throw new RuntimeException('Cannot replace the previous catalog thumbnail.');
                }
                $package_info['examples'] = array_values(array_diff($package_info['examples'], [$relative]));
                $copied_files = array_values(array_diff($copied_files, [$relative]));
                createPublicationFirstPageThumbnail($pdf, $package_path . '/' . $relative);
                $package_info['examples'][] = $relative;
                $copied_files[] = $relative;
            } catch (Exception $e) {
                $warning = $entryFile . ': ' . $e->getMessage();
                error_log('Packaging thumbnail: ' . $warning);
                $package_info['thumbnail_warnings'][] = $warning;
            }
        }

        // Create zip file in the template directory
        $zip_filename = $package_folder_name . '.zip';
        $zip_path = $template_path . "/" . $zip_filename;

        // Remove any existing zip variants so the new package keeps the canonical name
        $zip_variants = glob($template_path . '/' . $package_folder_name . '*.zip');
        if ($zip_variants !== false) {
            foreach ($zip_variants as $old_zip) {
                if (is_file($old_zip)) {
                    @unlink($old_zip);
                }
            }
        }

        $zip = new ZipArchive();
        if ($zip->open($zip_path, ZipArchive::CREATE | ZipArchive::OVERWRITE) === TRUE) {
            // Add all files from package folder to zip
            $package_iterator = packagePublishDirectoryIterator($package_path);
            $package_real_path = realpath($package_path);
            if ($package_real_path === false) throw new RuntimeException('Cannot resolve package folder.');

            foreach ($package_iterator as $file) {
                $file_path = $file->getRealPath();
                $relative_path = substr($file_path, strlen($package_real_path) + 1);

                if ($file->isDir()) {
                    $zip->addEmptyDir($relative_path);
                } else {
                    $zip->addFile($file_path, $relative_path);
                }
            }

            $zip->close();
            $package_info['zip_file'] = $zip_filename;
        } else {
            return [
                'success' => false,
                'message' => 'Failed to create zip file'
            ];
        }

        // Log packaging summary
        error_log("Template packaged successfully: " . $package_folder_name);
        error_log("- MD files: " . count($package_info['md_files']));
        error_log("- Images: " . count($package_info['images']));
        error_log("- Examples: " . count($package_info['examples']));
        error_log("- YAML file: " . ($package_info['yaml_file'] ? 'included' : 'none found'));
        error_log("- Total files copied: " . count($copied_files));

        return [
            'success' => true,
            'message' => 'Template packaged successfully',
            'package_info' => $package_info,
            'copied_files' => $copied_files,
            'zip_path' => $zip_path
        ];
    } catch (Exception $e) {
        error_log('packageTemplateForPublication: ' . $e->getMessage());
        return [
            'success' => false,
            'message' => 'Packaging error: ' . $e->getMessage()
        ];
    }
}

/**
 * Helper function to recursively add directory contents to a ZIP archive
 * Used by HTML package creation and other ZIP operations
 */
function addDirToZip($zip, $dir, $zipDirName)
{
    // Use SELF_FIRST instead of LEAVES_ONLY for better path handling
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );

    // Add the main directory to the zip
    $zip->addEmptyDir($zipDirName);

    // Calculate directory path length for relative path construction
    $dirLength = strlen($dir) + 1; // +1 for the trailing slash

    foreach ($iterator as $path => $fileInfo) {
        // Calculate the relative path for the zip entry
        $relativePath = substr($path, $dirLength);

        if ($fileInfo->isDir()) {
            // Add directory to zip
            $zip->addEmptyDir($zipDirName . '/' . $relativePath);
        } else {
            // Add file to zip
            $zip->addFile($path, $zipDirName . '/' . $relativePath);
        }
    }
}

/**
 * Create a ZIP archive from a directory
 * Used for directory download functionality
 */
function createDirectoryZip($sourceDir, $zipFilePath)
{
    if (!extension_loaded('zip')) {
        error_log("ZIP extension not loaded");
        return false;
    }

    $zip = new ZipArchive();
    if ($zip->open($zipFilePath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== TRUE) {
        error_log("Cannot create ZIP file: " . $zipFilePath);
        return false;
    }

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($sourceDir, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::LEAVES_ONLY
    );

    foreach ($iterator as $file) {
        if ($file->isFile()) {
            $filePath = $file->getRealPath();
            $relativePath = substr($filePath, strlen($sourceDir) + 1);

            if (!$zip->addFile($filePath, $relativePath)) {
                error_log("Failed to add file to ZIP: " . $filePath);
                $zip->close();
                return false;
            }
        }
    }

    $result = $zip->close();
    if (!$result) {
        error_log("Failed to close ZIP file: " . $zipFilePath);
    }
    return $result;
}
