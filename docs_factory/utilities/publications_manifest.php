<?php

/**
 * publications_manifest.php — Publication Manifest Helper Functions
 *
 * Provides utilities to read, write, and manage _publications.json manifest files
 * in template folders. Used by edit.php, publish.php, and publication management UI.
 */

declare(strict_types=1);

/**
 * Build canonical YAML filename from an entry markdown filename.
 *
 * Convention:
 * - One YAML per publishable markdown entry file.
 * - Stem normalization: spaces and punctuation become underscores.
 * - Suffix: _YAML.yaml
 *
 * Example:
 *   "Directors Handbook.md" -> "Directors_Handbook_YAML.yaml"
 */
function derivePublicationYamlFilename(string $entryFile): string
{
    return derivePublicationFolderStem($entryFile) . '_YAML.yaml';
}

/**
 * Filesystem stem shared by a publication's YAML file and the folder a user's
 * generated document is saved in. "Directors Handbook.md" -> "Directors_Handbook".
 */
function derivePublicationFolderStem(string $entryFile): string
{
    $stem = pathinfo($entryFile, PATHINFO_FILENAME);
    $stem = preg_replace('/[^A-Za-z0-9]+/', '_', $stem);
    $stem = trim((string)$stem, '_');
    return $stem === '' ? 'publication' : $stem;
}

/**
 * Publication types, from the manifest entry's "type" (default "publication"):
 *   publication  a document users generate (handbooks, policies)
 *   companion    a supporting item, listed separately in Create Documents (binder inserts)
 *   internal     never submitted to the catalog (the Authors and Administrators Guides)
 */
const PUBLICATION_TYPES = ['publication', 'companion', 'internal'];

function publicationType(array $publication): string
{
    $type = (string)($publication['type'] ?? '');
    return $type === '' ? 'publication' : $type;
}

/** Manifest template_id for a template folder. "Directors_Handbook" -> "directors_handbook". */
function deriveTemplateId(string $templateFolder): string
{
    return (string)preg_replace('/[^a-z0-9_]+/', '_', strtolower($templateFolder));
}

/** Catches manifests copied from another template without updating template_id. */
function templateIdMismatchError(array $manifest, string $templateFolder): ?string
{
    $expected = deriveTemplateId($templateFolder);
    $actual = (string)($manifest['template_id'] ?? '');
    return $actual === $expected ? null
        : "Manifest template_id \"{$actual}\" must be \"{$expected}\" to match template folder \"{$templateFolder}\".";
}

/**
 * Load publications manifest from a template folder.
 *
 * @param string $templatePath Absolute path to template folder
 * @return array|null Decoded manifest or null if not found/invalid
 */
function loadPublicationsManifest(string $templatePath): ?array
{
    $manifestPath = $templatePath . '/_publications.json';
    if (!file_exists($manifestPath)) {
        return null;
    }

    $content = @file_get_contents($manifestPath);
    if (!$content) {
        return null;
    }

    $decoded = @json_decode($content, true);
    if (!is_array($decoded)) {
        return null;
    }

    return $decoded;
}

function assertTestPublishTemporaryFilename(string $templatePath, string $filename): void
{
    $manifestPath = rtrim($templatePath, '/') . '/_publications.json';
    if (!file_exists($manifestPath)) return;
    $manifest = loadPublicationsManifest($templatePath);
    if ($manifest === null || !validatePublicationsManifest($manifest)['ok']) {
        throw new RuntimeException('The publications manifest is invalid. Fix it before Test Publish.');
    }
    foreach ($manifest['publications'] as $publication) {
        if (strtolower($publication['entry_file']) === strtolower($filename)) {
            throw new RuntimeException('Test Publish cannot overwrite the registered publication entry '
                . $publication['entry_file'] . '. Rename that entry before publishing.');
        }
    }
}

function writeTestPublishTemporary(string $templatePath, string $filename, string $content): void
{
    if (basename($filename) !== $filename
        || !preg_match('/^temp_hoakit_[a-f0-9]{32}_.+\.md$/i', $filename)) {
        throw new RuntimeException('Invalid Test Publish temporary file.');
    }
    assertTestPublishTemporaryFilename($templatePath, $filename);
    $path = rtrim($templatePath, '/') . '/' . $filename;
    $handle = @fopen($path, 'x');
    if ($handle === false) throw new RuntimeException('Cannot create the Test Publish temporary file without replacing an existing file.');
    $success = false;
    try {
        if (!chmod($path, 0600)) throw new RuntimeException('Cannot protect the Test Publish temporary file.');
        $length = strlen($content);
        $written = 0;
        while ($written < $length) {
            $count = fwrite($handle, substr($content, $written));
            if ($count === false || $count === 0) throw new RuntimeException('Cannot write the Test Publish temporary file.');
            $written += $count;
        }
        if (!fflush($handle)) throw new RuntimeException('Cannot finish the Test Publish temporary file.');
        $success = true;
    } finally {
        fclose($handle);
        if (!$success && !unlink($path)) error_log('Cannot remove incomplete Test Publish temporary file: ' . $path);
    }
}

function replacePreparedPublishOutput(string $templatePath, string $temporary, string $destination, ?string $entryFile = null, ?string $storageRoot = null): void
{
    if (basename($temporary) !== $temporary || basename($destination) !== $destination
        || !preg_match('/^temp_hoakit_[a-f0-9]{32}_(.+)\.(pdf|docx|html|tex)$/i', $temporary, $match)
        || strtolower(pathinfo($destination, PATHINFO_EXTENSION)) !== strtolower($match[2])) {
        throw new RuntimeException('Invalid prepared publication output.');
    }
    $stem = pathinfo($destination, PATHINFO_FILENAME);
    if ($match[1] !== $stem && $match[1] !== str_replace(' ', '-', $stem)) {
        throw new RuntimeException('The prepared output does not match the selected publication.');
    }
    $source = rtrim($templatePath, '/') . '/' . $temporary;
    $target = rtrim($templatePath, '/') . '/' . $destination;
    if (is_link($source) || is_link($target) || !is_file($source) || filesize($source) === 0) {
        throw new RuntimeException('The prepared publication output is missing or invalid.');
    }
    if ($entryFile === null) {
        if (strtolower($match[2]) === 'html') {
            \HOAKit\HtmlSupportAssets::normalize($source, $stem);
        }
        if (!rename($source, $target)) {
            throw new RuntimeException('Cannot replace the published output. The previous output was retained.');
        }
        return;
    }
    if ($storageRoot === null || pathinfo($entryFile, PATHINFO_FILENAME) !== $stem
        || !in_array(strtolower($match[2]), ['pdf', 'docx'], true)) {
        throw new RuntimeException('Invalid publication entry for the downloadable copy.');
    }
    $templateRoot = realpath($templatePath);
    if ($templateRoot === false) throw new RuntimeException('Publication folder does not exist.');
    $lockDir = \HOAKit\PublicationPreparationCache::directoryForStorageRoot($storageRoot) . '/output-locks';
    if ((!is_dir($lockDir) && !mkdir($lockDir, 0700, true) && !is_dir($lockDir)) || is_link($lockDir)) {
        throw new RuntimeException('Cannot create the publication output lock directory.');
    }
    $lockPath = $lockDir . '/' . hash('sha256', $templateRoot . '/' . $destination) . '.lock';
    if (is_link($lockPath)) throw new RuntimeException('Invalid publication output lock.');
    $lock = fopen($lockPath, 'c');
    if ($lock === false) throw new RuntimeException('Cannot open the publication output lock.');
    try {
        if (!flock($lock, LOCK_EX)) throw new RuntimeException('Cannot lock the publication output.');
        [$staged, $example] = stagePublicationExampleOutput($templatePath, $entryFile, $source, strtolower($match[2]));
        $backup = null;
        $preserveBackup = false;
        try {
            if (is_link($example) || (file_exists($example) && !is_file($example))) {
                throw new RuntimeException('The publication download is not a regular file.');
            }
            if (is_file($example)) {
                $backup = tempnam(dirname($example), '.publication-backup-');
                if ($backup === false) throw new RuntimeException('Cannot preserve the previous publication download.');
                if (!copy($example, $backup) || !chmod($backup, 0644)) {
                    throw new RuntimeException('Cannot preserve the previous publication download.');
                }
            }
            if (!@rename($staged, $example)) {
                throw new RuntimeException('Cannot replace the publication download. The previous download was retained.');
            }
            if (!@rename($source, $target)) {
                $restored = $backup !== null ? @rename($backup, $example) : @unlink($example);
                if (!$restored) {
                    $preserveBackup = $backup !== null;
                    if ($preserveBackup) error_log('Previous publication download preserved at: ' . $backup);
                    throw new RuntimeException('Cannot replace the published output or restore the previous download. Check the publication examples folder.');
                }
                throw new RuntimeException('Cannot replace the published output. The previous output and download were retained.');
            }
        } finally {
            if (is_file($staged) && !unlink($staged)) error_log('Cannot remove staged publication download: ' . $staged);
            if (!$preserveBackup && $backup !== null && is_file($backup) && !unlink($backup)) error_log('Cannot remove publication download backup: ' . $backup);
        }
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

/**
 * Save publications manifest to a template folder.
 *
 * @param string $templatePath Absolute path to template folder
 * @param array  $manifest     Decoded manifest structure
 * @return bool True on success, false on failure
 */
function savePublicationsManifest(string $templatePath, array $manifest): bool
{
    require_once __DIR__ . '/publication_retirement.php';
    assertCatalogDevelopmentWrite($templatePath);
    $manifestPath = $templatePath . '/_publications.json';
    $encoded = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    if (!is_string($encoded)) {
        return false;
    }

    $temporaryPath = @tempnam($templatePath, '.manifest-');
    if ($temporaryPath === false) {
        return false;
    }
    try {
        if (@file_put_contents($temporaryPath, $encoded . "\n") !== strlen($encoded) + 1
            || !@chmod($temporaryPath, is_file($manifestPath) ? fileperms($manifestPath) & 0777 : 0666 & ~umask())) {
            return false;
        }
        return @rename($temporaryPath, $manifestPath);
    } finally {
        if (is_file($temporaryPath)) {
            unlink($temporaryPath);
        }
    }
}

/**
 * Create a YAML file without exposing a partial target if the write fails.
 *
 * The temporary file is staged in the target directory, then linked into place
 * atomically so an existing YAML file is never replaced.
 */
function createPublicationYamlFile(string $yamlPath, string $content, ?callable $writeChunk = null): bool
{
    $directory = dirname($yamlPath);
    $temporaryPath = @tempnam($directory, '.publication-yaml-');
    if ($temporaryPath === false) {
        return false;
    }

    try {
        $handle = @fopen($temporaryPath, 'wb');
        if ($handle === false) {
            return false;
        }

        $offset = 0;
        $contentLength = strlen($content);
        $writeSucceeded = true;
        $flushed = false;
        $closed = false;
        try {
            while ($offset < $contentLength) {
                $chunk = substr($content, $offset);
                $bytesWritten = $writeChunk !== null
                    ? $writeChunk($handle, $chunk)
                    : @fwrite($handle, $chunk);
                if (!is_int($bytesWritten) || $bytesWritten <= 0 || $bytesWritten > strlen($chunk)) {
                    $writeSucceeded = false;
                    break;
                }
                $offset += $bytesWritten;
            }
            $flushed = $writeSucceeded && @fflush($handle);
        } finally {
            $closed = @fclose($handle);
        }

        if (!$writeSucceeded || !$flushed || !$closed || $offset !== $contentLength) {
            return false;
        }

        $targetMode = is_file($yamlPath)
            ? (fileperms($yamlPath) & 0777)
            : (0666 & ~umask());
        if (!@chmod($temporaryPath, $targetMode) || !@link($temporaryPath, $yamlPath)) {
            return false;
        }

        return true;
    } finally {
        if (is_file($temporaryPath) && !@unlink($temporaryPath)) {
            error_log('Unable to remove staged publication YAML: ' . $temporaryPath);
        }
    }
}

/**
 * Save author properties and Special catalog presentation for one manifest entry.
 * Stage YAML first and restore the old manifest if committing YAML fails.
 */
function savePublicationPropertiesWithSpecial(string $templatePath, string $entryFile, string $yamlFile, string $yamlContent, array $settings): array
{
    require_once __DIR__ . '/publication_retirement.php';
    assertCatalogDevelopmentWrite($templatePath);
    if (!is_dir($templatePath) || basename($entryFile) !== $entryFile
        || !preg_match('/\.md$/i', $entryFile) || !is_file($templatePath . '/' . $entryFile)
        || basename($yamlFile) !== $yamlFile || !str_ends_with($yamlFile, '_YAML.yaml')) {
        throw new InvalidArgumentException('Special settings require an existing publication and its YAML file in the template folder.');
    }
    if (!isset($settings['enabled']) || !is_bool($settings['enabled'])
        || !is_string($settings['label'] ?? null) || !is_string($settings['description'] ?? null)) {
        throw new InvalidArgumentException('Invalid Special template settings.');
    }
    $label = trim($settings['label']);
    $description = trim($settings['description']);

    $manifestPath = $templatePath . '/_publications.json';
    $original = loadPublicationsManifest($templatePath);
    if ($original === null && file_exists($manifestPath)) {
        throw new RuntimeException('Cannot save Special settings: _publications.json is invalid.');
    }
    $id = str_replace('_', '-', strtolower(derivePublicationFolderStem($entryFile)));
    $manifest = $original ?? [
        'template_id' => deriveTemplateId(basename($templatePath)),
        'template_label' => str_replace('_', ' ', basename($templatePath)),
        'primary_publication' => $id,
        'publications' => [[
            'id' => $id,
            'label' => pathinfo($entryFile, PATHINFO_FILENAME),
            'entry_file' => $entryFile,
            'yaml_file' => $yamlFile,
            'type' => 'publication',
        ]],
    ];
    $matched = false;
    foreach ($manifest['publications'] ?? [] as $index => $publication) {
        if (($publication['entry_file'] ?? '') !== $entryFile) {
            continue;
        }
        if (($publication['yaml_file'] ?? derivePublicationYamlFilename($entryFile)) !== $yamlFile) {
            throw new InvalidArgumentException('Selected YAML does not match the publication manifest.');
        }
        $internal = publicationType($publication) === 'internal';
        if ($internal && $settings['enabled']) {
            throw new InvalidArgumentException('Internal guides cannot be marked Special.');
        }
        $publication['type'] = $internal ? 'internal' : ($settings['enabled'] ? 'companion' : 'publication');
        $publication['special_label'] = $label;
        $publication['special_description'] = $description;
        $manifest['publications'][$index] = $publication;
        $matched = true;
        break;
    }
    if (!$matched) {
        throw new InvalidArgumentException('Selected publication was not found in _publications.json.');
    }
    $validation = validatePublicationsManifest($manifest);
    if (!$validation['ok']) {
        throw new InvalidArgumentException('Cannot save publication properties: ' . implode('; ', $validation['errors']));
    }

    $yamlPath = $templatePath . '/' . $yamlFile;
    $temporaryPath = @tempnam($templatePath, '.properties-');
    if ($temporaryPath === false) {
        throw new RuntimeException('Could not stage publication properties.');
    }
    try {
        if (@file_put_contents($temporaryPath, $yamlContent) !== strlen($yamlContent)
            || !@chmod($temporaryPath, is_file($yamlPath) ? fileperms($yamlPath) & 0777 : 0666 & ~umask())) {
            throw new RuntimeException('Could not stage publication YAML.');
        }
        if (!savePublicationsManifest($templatePath, $manifest)) {
            throw new RuntimeException('Could not save Special template settings.');
        }
        if (!@rename($temporaryPath, $yamlPath)) {
            $restored = $original === null ? unlink($manifestPath) : savePublicationsManifest($templatePath, $original);
            throw new RuntimeException($restored
                ? 'Could not save YAML; Special settings were rolled back.'
                : 'Could not save YAML or restore the manifest. Review _publications.json before continuing.');
        }
    } finally {
        if (is_file($temporaryPath)) {
            unlink($temporaryPath);
        }
    }
    return $publication;
}

/**
 * Get all publication variants from manifest.
 *
 * @param array $manifest Loaded manifest
 * @return array Array of publication entries (id => entry)
 */
function getPublicationsFromManifest(array $manifest): array
{
    $publications = $manifest['publications'] ?? [];
    if (!is_array($publications)) {
        return [];
    }

    $result = [];
    foreach ($publications as $pub) {
        if (is_array($pub) && !empty($pub['id'])) {
            $result[$pub['id']] = $pub;
        }
    }
    return $result;
}

/**
 * Get the primary publication from manifest.
 *
 * @param array $manifest Loaded manifest
 * @return array|null Primary publication entry or null if not found
 */
function getPrimaryPublicationFromManifest(array $manifest): ?array
{
    $primaryId = $manifest['primary_publication'] ?? null;
    if (!$primaryId) {
        return null;
    }

    $publications = getPublicationsFromManifest($manifest);
    return $publications[$primaryId] ?? null;
}

function readPublicationDeliveryYaml(string $templatePath, string $entryFile): ?array
{
    require_once __DIR__ . '/../../vendor/autoload.php';
    $yamlFile = derivePublicationYamlFilename($entryFile);
    $manifest = loadPublicationsManifest($templatePath);
    foreach ($manifest['publications'] ?? [] as $publication) {
        if (($publication['entry_file'] ?? '') === $entryFile) {
            $yamlFile = $publication['yaml_file'] ?? $yamlFile;
            break;
        }
    }
    if (!is_string($yamlFile) || basename($yamlFile) !== $yamlFile || !str_ends_with($yamlFile, '_YAML.yaml')) {
        throw new RuntimeException('Invalid publication YAML filename in manifest.');
    }
    $yamlPath = rtrim($templatePath, '/') . '/' . $yamlFile;
    if (!is_file($yamlPath)) return null;
    $content = file_get_contents($yamlPath);
    if ($content === false) throw new RuntimeException('Cannot read publication delivery settings.');
    $yaml = \Symfony\Component\Yaml\Yaml::parse(trim(preg_replace('/^---\s*\R|\R---\s*$/', '', trim($content))));
    if (!is_array($yaml)) throw new RuntimeException('Publication YAML must contain properties.');
    return $yaml;
}

function markdown_body_is_empty(string $content): bool
{
    $body = preg_replace('/\A(?:\xEF\xBB\xBF)?---[ \t]*\r?\n.*?\r?\n(?:---|\.\.\.)[ \t]*(?:\r?\n|\z)/s', '', $content, 1);
    return trim($body) === '';
}

function isCoverOnlyPublication(string $templatePath, string $entryFile): bool
{
    $content = file_get_contents(rtrim($templatePath, '/') . '/' . $entryFile);
    if ($content === false) throw new RuntimeException('Cannot read publication entry file.');
    if (!markdown_body_is_empty($content)) return false;
    $yaml = readPublicationDeliveryYaml($templatePath, $entryFile);
    return $yaml !== null && ($yaml['customized'] ?? true) !== false
        && ($yaml['cover_enabled'] ?? true) !== false
        && (!empty($yaml['cover']['output_svg']) || !empty($yaml['cover_template']) || !empty($yaml['cover']['template']));
}

function getPublicationDeliverySettings(string $templatePath, string $entryFile): array
{
    $yaml = readPublicationDeliveryYaml($templatePath, $entryFile);
    if ($yaml === null) return ['customized' => true, 'customize' => true, 'available_formats' => ['docx', 'pdf']];
    $customized = $yaml['customized'] ?? true;
    $customize = $yaml['customize'] ?? true;
    $formats = $yaml['available_formats'] ?? ['docx', 'pdf'];
    if (!is_bool($customized) || !is_bool($customize) || !is_array($formats) ||
        array_filter($formats, static fn($format): bool => !in_array($format, ['docx', 'html', 'pdf'], true))) {
        throw new RuntimeException('Invalid publication customization or available formats.');
    }
    $formats = array_values(array_intersect(['docx', 'pdf'], $formats));
    if (!$formats) throw new RuntimeException('Select at least one download format: Word or PDF.');
    return ['customized' => $customized, 'customize' => $customize, 'available_formats' => $formats];
}

function getPublicationAiEnhancementAllowed(string $templatePath, string $entryFile): bool
{
    $yaml = readPublicationDeliveryYaml($templatePath, $entryFile);
    if (isset($yaml['allow_ai_enhancement'])) {
        if (!is_bool($yaml['allow_ai_enhancement'])) {
            throw new RuntimeException('Allow AI Enhancement must be checked or unchecked.');
        }
        return $yaml['allow_ai_enhancement'];
    }
    return !isCoverOnlyPublication($templatePath, $entryFile);
}

function validatePublicationDownloadFiles(string $templatePath, array $manifest): void
{
    foreach ($manifest['publications'] as $publication) {
        if (($publication['type'] ?? '') === 'internal') continue;
        $settings = getPublicationDeliverySettings($templatePath, $publication['entry_file']);
        if ($settings['customized']) continue;
        foreach ($settings['available_formats'] as $format) {
            $file = rtrim($templatePath, '/') . '/examples/' .
                pathinfo($publication['entry_file'], PATHINFO_FILENAME) . '.' . $format;
            if (!is_file($file) || filesize($file) === 0) {
                throw new RuntimeException('Publish the required fixed download before submitting: ' . basename($file));
            }
        }
    }
}

function getPublicationDownloadFiles(string $templatePath, string $entryFile): array
{
    if (basename($entryFile) !== $entryFile || strtolower(pathinfo($entryFile, PATHINFO_EXTENSION)) !== 'md'
        || !is_file(rtrim($templatePath, '/') . '/' . $entryFile)) {
        throw new RuntimeException('Select a publication Markdown entry before choosing downloads.');
    }
    $base = pathinfo($entryFile, PATHINFO_FILENAME);
    if (is_link(rtrim($templatePath, '/') . '/examples')) {
        throw new RuntimeException('The examples folder cannot be a symbolic link.');
    }
    $formats = [];
    foreach (['docx', 'pdf'] as $format) {
        $file = rtrim($templatePath, '/') . '/examples/' . $base . '.' . $format;
        if (is_link($file)) throw new RuntimeException('Download files cannot be symbolic links.');
        if (is_file($file) && filesize($file) > 0) $formats[] = $format;
    }
    return ['base_name' => $base, 'available_formats' => $formats];
}

function importPublicationDownloadFiles(string $templatePath, string $entryFile, string $sourcePath): array
{
    getPublicationDownloadFiles($templatePath, $entryFile);
    $format = strtolower(pathinfo($sourcePath, PATHINFO_EXTENSION));
    if (!in_array($format, ['docx', 'pdf'], true) || !is_file($sourcePath) || is_link($sourcePath)
        || !is_readable($sourcePath) || filesize($sourcePath) === 0) {
        throw new RuntimeException('Select a nonempty PDF (.pdf) or Word (.docx) file.');
    }
    $sources = [$format => $sourcePath];
    $sourceBase = pathinfo($sourcePath, PATHINFO_FILENAME);
    $siblings = scandir(dirname($sourcePath));
    if ($siblings === false) throw new RuntimeException('Cannot read the selected file folder.');
    foreach ($siblings as $name) {
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if ($extension === $format || !in_array($extension, ['docx', 'pdf'], true)
            || pathinfo($name, PATHINFO_FILENAME) !== $sourceBase) continue;
        if (isset($sources[$extension])) throw new RuntimeException('More than one complementary file has the same base name.');
        $sibling = dirname($sourcePath) . '/' . $name;
        if (is_link($sibling) || !is_file($sibling) || !is_readable($sibling) || filesize($sibling) === 0) {
            throw new RuntimeException('The complementary download file is empty or unreadable: ' . $name);
        }
        $sources[$extension] = $sibling;
    }
    // Each replacement is atomic; report any failure, retaining successful copies for retry.
    foreach ($sources as $extension => $source) {
        savePublicationExampleOutput($templatePath, $entryFile, $source, $extension);
    }
    return getPublicationDownloadFiles($templatePath, $entryFile);
}

function savePublicationExampleOutput(string $templatePath, string $entryFile, string $outputPath, string $format): void
{
    [$temporary, $destination] = stagePublicationExampleOutput($templatePath, $entryFile, $outputPath, $format);
    try {
        if (!rename($temporary, $destination)) {
            throw new RuntimeException('Cannot replace the publication download. The previous download was retained.');
        }
    } finally {
        if (is_file($temporary) && !unlink($temporary)) error_log('Cannot remove staged publication download: ' . $temporary);
    }
}

function stagePublicationExampleOutput(string $templatePath, string $entryFile, string $outputPath, string $format): array
{
    if (!in_array($format, ['docx', 'pdf'], true) || basename($entryFile) !== $entryFile ||
        strtolower(pathinfo($entryFile, PATHINFO_EXTENSION)) !== 'md' ||
        !is_file(rtrim($templatePath, '/') . '/' . $entryFile)) {
        throw new RuntimeException('Published output does not identify a valid publication entry.');
    }
    if (!is_file($outputPath) || filesize($outputPath) === 0) {
        throw new RuntimeException('Cannot publish an empty download.');
    }
    $folder = rtrim($templatePath, '/') . '/examples';
    if (is_link($folder)) throw new RuntimeException('The examples folder cannot be a symbolic link.');
    if (!is_dir($folder) && !mkdir($folder, 0755) && !is_dir($folder)) {
        throw new RuntimeException('Cannot create the publication examples folder.');
    }
    $temporary = tempnam($folder, '.publication-');
    if ($temporary === false) throw new RuntimeException('Cannot stage the publication download.');
    if (!copy($outputPath, $temporary) || !chmod($temporary, 0644)) {
        if (!unlink($temporary)) error_log('Cannot remove staged publication download: ' . $temporary);
        throw new RuntimeException('Cannot stage the publication download. The previous download was retained.');
    }
    return [$temporary, $folder . '/' . pathinfo($entryFile, PATHINFO_FILENAME) . '.' . $format];
}

function requirePackagedPublicationsManifest(string $templatePath, ?array &$settingsDefinitionFiles = null): array
{
    $manifest = loadPublicationsManifest($templatePath);
    if ($manifest === null) {
        throw new RuntimeException('A valid _publications.json manifest is required. Rebuild the package from the author template.');
    }
    $validation = validatePublicationsManifest($manifest);
    if (!$validation['ok']) {
        throw new RuntimeException('Invalid publication manifest: ' . implode('; ', $validation['errors']));
    }
    $root = realpath($templatePath);
    foreach ($manifest['publications'] as $publication) {
        foreach (['entry_file', 'yaml_file'] as $key) {
            $file = $publication[$key] ?? ($key === 'yaml_file' ? derivePublicationYamlFilename($publication['entry_file']) : '');
            $path = realpath($templatePath . '/' . $file);
            if (!$root || !$path || !is_file($path) || !str_starts_with($path, $root . DIRECTORY_SEPARATOR)) {
                throw new RuntimeException("Publication {$publication['id']}: missing or invalid {$key}: {$file}");
            }
        }
    }
    require_once dirname(__DIR__, 2) . '/vendor/autoload.php';
    $settingsDefinitionFiles = (new \HOAKit\TemplateSettings())->packageDefinitions($templatePath, $manifest);
    return $manifest;
}

/**
 * Get a specific publication by ID.
 *
 * @param array  $manifest Loaded manifest
 * @param string $pubId    Publication ID
 * @return array|null Publication entry or null if not found
 */
function getPublicationById(array $manifest, string $pubId): ?array
{
    $publications = getPublicationsFromManifest($manifest);
    return $publications[$pubId] ?? null;
}

/**
 * Add a new publication variant to manifest.
 *
 * @param array  $manifest  Loaded manifest
 * @param string $id        Unique publication ID
 * @param string $label     Display label
 * @param string $entryFile Markdown entry file name
 * @param string $yamlFile  Optional YAML front-matter file (auto-derived if omitted)
 * @return array Updated manifest
 */
function addPublicationVariant(
    array $manifest,
    string $id,
    string $label,
    string $entryFile,
    string $yamlFile = '',
    string $type = 'publication'
): array {
    if (!in_array($type, PUBLICATION_TYPES, true)) {
        throw new InvalidArgumentException('Publication type must be publication, companion, or internal.');
    }

    // Derive YAML file if not provided
    if (!$yamlFile) {
        $yamlFile = derivePublicationYamlFilename($entryFile);
    }

    $now = date('c');
    $newEntry = [
        'id' => $id,
        'label' => $label,
        'entry_file' => $entryFile,
        'yaml_file' => $yamlFile,
        'type' => $type,
        'intended_for' => [],
        'version' => '1.0.0',
        'last_published' => null,
        'created' => $now,
        'created_by' => $_SESSION['login'] ?? '1',
    ];

    if (!is_array($manifest['publications'])) {
        $manifest['publications'] = [];
    }

    $manifest['publications'][] = $newEntry;
    return $manifest;
}

/**
 * Validate a publications manifest against required schema and naming rules.
 *
 * Rules enforced:
 * - required top-level keys
 * - primary publication exists in publications[]
 * - publication ids are unique and kebab-case
 * - entry_file is unique and ends with .md
 * - yaml_file is unique and ends with _YAML.yaml
 * - optional file existence checks when templatePath is provided
 */
function validatePublicationsManifest(array $manifest, string $templatePath = ''): array
{
    $errors = [];
    $warnings = [];

    foreach (['template_id', 'template_label', 'primary_publication', 'publications'] as $requiredKey) {
        if (!array_key_exists($requiredKey, $manifest)) {
            $errors[] = "Missing required key: {$requiredKey}";
        }
    }

    if (!is_array($manifest['publications'] ?? null)) {
        $errors[] = 'publications must be an array';
        return ['ok' => false, 'errors' => $errors, 'warnings' => $warnings];
    }

    if (count($manifest['publications']) === 0) {
        $errors[] = 'publications array cannot be empty';
    }

    $ids = [];
    $entryFiles = [];
    $yamlFiles = [];
    $primaryId = (string)($manifest['primary_publication'] ?? '');
    $primaryFound = false;

    foreach ($manifest['publications'] as $index => $pub) {
        $prefix = "publications[{$index}]";
        if (!is_array($pub)) {
            $errors[] = "{$prefix} must be an object";
            continue;
        }

        foreach (['id', 'label', 'entry_file'] as $requiredField) {
            if (empty($pub[$requiredField]) || !is_string($pub[$requiredField])) {
                $errors[] = "{$prefix}.{$requiredField} is required";
            }
        }

        $id = (string)($pub['id'] ?? '');
        if ($id !== '') {
            if (!preg_match('/^[a-z0-9-]+$/', $id)) {
                $errors[] = "{$prefix}.id must be kebab-case ([a-z0-9-]+)";
            }
            if (isset($ids[$id])) {
                $errors[] = "Duplicate publication id: {$id}";
            }
            $ids[$id] = true;
            if ($id === $primaryId) {
                $primaryFound = true;
            }
        }

        $entryFile = (string)($pub['entry_file'] ?? '');
        if ($entryFile !== '') {
            if (!preg_match('/\.md$/i', $entryFile)) {
                $errors[] = "{$prefix}.entry_file must end with .md";
            }
            if (isset($entryFiles[strtolower($entryFile)])) {
                $errors[] = "Duplicate entry_file: {$entryFile}";
            }
            $entryFiles[strtolower($entryFile)] = true;
        }

        $yamlFile = (string)($pub['yaml_file'] ?? derivePublicationYamlFilename($entryFile));
        if (!preg_match('/_YAML\.yaml$/', $yamlFile)) {
            $errors[] = "{$prefix}.yaml_file must end with _YAML.yaml";
        }
        if (isset($yamlFiles[strtolower($yamlFile)])) {
            $errors[] = "Duplicate yaml_file: {$yamlFile}";
        }
        $yamlFiles[strtolower($yamlFile)] = true;

        if (!in_array(publicationType($pub), PUBLICATION_TYPES, true)) {
            $errors[] = "{$prefix}.type must be one of: " . implode(', ', PUBLICATION_TYPES) . ' (or omitted)';
        }
        foreach (['special_label', 'special_description'] as $field) {
            if (isset($pub[$field]) && !is_string($pub[$field])) {
                $errors[] = "{$prefix}.{$field} must be a string";
            }
        }

        // Enforce single source of truth: render/publication properties belong in YAML only.
        if (array_key_exists('metadata', $pub)) {
            $errors[] = "{$prefix}.metadata is not allowed; move publication/render settings to the publication YAML file";
        }

        if ($templatePath !== '') {
            $entryPath = rtrim($templatePath, '/') . '/' . $entryFile;
            if ($entryFile !== '' && !file_exists($entryPath)) {
                $warnings[] = "{$prefix}.entry_file does not exist on disk: {$entryFile}";
            }
            $yamlPath = rtrim($templatePath, '/') . '/' . $yamlFile;
            if (!file_exists($yamlPath)) {
                $warnings[] = "{$prefix}.yaml_file does not exist on disk: {$yamlFile}";
            }
        }
    }

    if ($primaryId === '') {
        $errors[] = 'primary_publication cannot be empty';
    } elseif (!$primaryFound) {
        $errors[] = "primary_publication '{$primaryId}' does not match any publications[].id";
    }

    return [
        'ok' => count($errors) === 0,
        'errors' => $errors,
        'warnings' => $warnings,
    ];
}

/**
 * Update publication metadata.
 *
 * @param array  $manifest Loaded manifest
 * @param string $pubId    Publication ID
 * @param array  $updates  Fields to update (e.g., ['label' => 'New Label', 'version' => '2.0.0'])
 * @return array Updated manifest
 */
function updatePublicationMetadata(array $manifest, string $pubId, array $updates): array
{
    if (!is_array($manifest['publications'])) {
        return $manifest;
    }

    foreach ($manifest['publications'] as &$pub) {
        if (is_array($pub) && ($pub['id'] ?? null) === $pubId) {
            foreach ($updates as $key => $value) {
                $pub[$key] = $value;
            }
            break;
        }
    }

    return $manifest;
}

/**
 * Mark a publication as published (update last_published timestamp).
 *
 * @param array  $manifest Loaded manifest
 * @param string $pubId    Publication ID
 * @return array Updated manifest
 */
function markPublicationPublished(array $manifest, string $pubId): array
{
    return updatePublicationMetadata($manifest, $pubId, [
        'last_published' => date('c'),
    ]);
}

/**
 * Remove a publication variant from manifest.
 *
 * @param array  $manifest Loaded manifest
 * @param string $pubId    Publication ID to remove
 * @return array Updated manifest
 */
function removePublicationVariant(array $manifest, string $pubId): array
{
    if (!is_array($manifest['publications'])) {
        return $manifest;
    }

    $manifest['publications'] = array_filter(
        $manifest['publications'],
        static fn($pub) => !is_array($pub) || ($pub['id'] ?? null) !== $pubId
    );

    // Re-index array
    $manifest['publications'] = array_values($manifest['publications']);

    // If removed publication was primary, set primary to first publication
    if (($manifest['primary_publication'] ?? null) === $pubId && !empty($manifest['publications'])) {
        $manifest['primary_publication'] = $manifest['publications'][0]['id'] ?? null;
    }

    return $manifest;
}

/**
 * Get YAML front-matter file path for a publication.
 *
 * @param string $templatePath Absolute path to template folder
 * @param array  $publication  Publication entry from manifest
 * @return string|null Absolute path to YAML file or null if not found
 */
function getPublicationYamlPath(string $templatePath, array $publication): ?string
{
    $entryFile = $publication['entry_file'] ?? null;
    $yamlFile = $publication['yaml_file'] ?? ($entryFile ? derivePublicationYamlFilename($entryFile) : null);
    if (!$yamlFile) {
        return null;
    }

    $path = $templatePath . '/' . $yamlFile;
    return file_exists($path) ? $path : null;
}

/**
 * Get markdown entry file path for a publication.
 *
 * @param string $templatePath Absolute path to template folder
 * @param array  $publication  Publication entry from manifest
 * @return string|null Absolute path to markdown file or null if not found
 */
function getPublicationMarkdownPath(string $templatePath, array $publication): ?string
{
    $entryFile = $publication['entry_file'] ?? null;
    if (!$entryFile) {
        return null;
    }

    $path = $templatePath . '/' . $entryFile;
    return file_exists($path) ? $path : null;
}
