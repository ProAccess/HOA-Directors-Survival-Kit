<?php

/**
 * migrate_to_publications_manifest.php
 *
 * Utility to migrate a template folder from individual YAML files to _publications.json manifest format.
 *
 * Usage:
 *   php docs_factory/utilities/migrate_to_publications_manifest.php <template_path> [--dry-run]
 *
 * Example:
 *   php docs_factory/utilities/migrate_to_publications_manifest.php docs_factory/authorfiles/1/templates/Directors_Handbook
 *   php docs_factory/utilities/migrate_to_publications_manifest.php docs_factory/authorfiles/1/templates/Directors_Handbook --dry-run
 */

declare(strict_types=1);

if (php_sapi_name() !== 'cli') {
    fwrite(STDERR, "This script must be run from the command line.\n");
    exit(1);
}

$templatePath = isset($argv[1]) ? realpath($argv[1]) : null;
$dryRun = isset($argv[2]) && $argv[2] === '--dry-run';

if (!$templatePath || !is_dir($templatePath)) {
    fwrite(STDERR, "Usage: php migrate_to_publications_manifest.php <template_path> [--dry-run]\n");
    fwrite(STDERR, "Error: Invalid template path.\n");
    exit(1);
}

echo "=== Publication Manifest Migration Utility ===\n";
echo "Template: $templatePath\n";
echo "Mode: " . ($dryRun ? "DRY-RUN" : "LIVE") . "\n\n";

// ────────────────────────────────────────────────────────────────────────────────

function guessEntryFile(string $templatePath, string $yamlFilename): ?string
{
    // Try to find a corresponding markdown file by name inference.
    // E.g., Directors_Handbook_YAML.yaml → Directors_Handbook.md or Directors Handbook core.md
    $stem = preg_replace('/_YAML$/', '', pathinfo($yamlFilename, PATHINFO_FILENAME));
    $stem = preg_replace('/_copy\s*\d*$/', '', $stem);

    // Build candidate patterns (prefer exact match first, then core variants)
    $candidates = [
        $stem . '.md',                              // Exact: Directors_Handbook.md
        str_replace('_', ' ', $stem) . '.md',      // Space version: Directors Handbook.md
        $stem . ' core.md',                         // With core: Directors_Handbook core.md
        str_replace('_', ' ', $stem) . ' core.md', // Space + core: Directors Handbook core.md
    ];

    foreach ($candidates as $candidate) {
        $path = $templatePath . '/' . $candidate;
        if (file_exists($path)) {
            return $candidate;
        }
    }

    // Fallback: look for any .md file in the root without "copy"
    $files = scandir($templatePath);
    if (!is_array($files)) {
        return null;
    }

    foreach ($files as $file) {
        if (pathinfo($file, PATHINFO_EXTENSION) === 'md' && !str_starts_with($file, '.')) {
            if (!str_contains(strtolower($file), 'copy')) {
                return $file;
            }
        }
    }

    return null;
}

function extractYamlMetadata(string $yamlPath): ?array
{
    $content = @file_get_contents($yamlPath);
    if (!$content) {
        return null;
    }

    $lines = explode("\n", $content);
    $metadata = [];

    foreach ($lines as $line) {
        if (str_starts_with(trim($line), '---')) {
            continue;
        }
        if (trim($line) === '') {
            continue;
        }

        if (preg_match('/^(\w+):\s*(.+)$/', trim($line), $matches)) {
            $key = $matches[1];
            $value = trim($matches[2], ' "\'"');
            $metadata[$key] = $value;
        }
    }

    return $metadata;
}

function buildPublicationEntry(
    string $id,
    string $label,
    string $entryFile,
    string $yamlFile,
    string $type = 'publication',
    ?array $yamlMetadata = null
): array {
    $now = date('c');
    $preferredFormat = 'html';
    $accentColor = '#5cac34';

    if ($yamlMetadata) {
        $preferredFormat = $yamlMetadata['preferred_format'] ?? 'html';
        $accentColor = $yamlMetadata['accent_color'] ?? '#5cac34';
    }

    return [
        'id' => $id,
        'label' => $label,
        'description' => '',
        'entry_file' => $entryFile,
        'yaml_file' => $yamlFile,
        'type' => $type,
        'intended_for' => ['board_members', 'normal_mode'],
        'version' => '1.0.0',
        'last_published' => null,
        'created' => $now,
        'created_by' => '1',
        'metadata' => [
            'accent_color' => $accentColor,
            'preferred_format' => $preferredFormat,
            'number_sections' => false,
            'toc' => true,
            'index_enabled' => false,
        ],
    ];
}

// ────────────────────────────────────────────────────────────────────────────────

$manifestPath = $templatePath . '/_publications.json';
$existing = file_exists($manifestPath) ? @json_decode(file_get_contents($manifestPath), true) : null;

if ($existing && is_array($existing)) {
    echo "Warning: _publications.json already exists. Skipping migration.\n";
    exit(0);
}

// Find all YAML files (skip "copy" variants)
$files = scandir($templatePath);
if (!is_array($files)) {
    fwrite(STDERR, "Error: Unable to read template directory.\n");
    exit(1);
}

$yamlFiles = array_filter(
    $files,
    static fn($f) => pathinfo($f, PATHINFO_EXTENSION) === 'yaml' &&
        str_contains($f, 'YAML') &&
        !str_contains(strtolower($f), 'copy')  // Skip backups
);
$yamlFiles = array_values(array_diff($yamlFiles, ['_publications.json']));

if (empty($yamlFiles)) {
    echo "No YAML publication files found. Nothing to migrate.\n";
    exit(0);
}

echo "Found " . count($yamlFiles) . " publication file(s):\n";
foreach ($yamlFiles as $yaml) {
    echo "  - $yaml\n";
}
echo "\n";

// Build manifest
$publications = [];
$templateId = null;
$templateLabel = null;
$primaryId = null;

foreach ($yamlFiles as $yamlFile) {
    $yamlPath = $templatePath . '/' . $yamlFile;
    $yamlMetadata = extractYamlMetadata($yamlPath);
    $entryFile = guessEntryFile($templatePath, $yamlFile);

    if (!$entryFile) {
        echo "⚠ Warning: Could not determine entry file for $yamlFile. Skipping.\n";
        continue;
    }

    // Infer IDs and labels
    $stem = preg_replace('/_YAML$/', '', pathinfo($yamlFile, PATHINFO_FILENAME));
    $stem = preg_replace('/\s*copy\s*\d*$/i', '', $stem); // Strip copy variants
    $id = strtolower(trim(preg_replace('/([a-z])([A-Z])/', '$1-$2', $stem), '-'));
    $id = preg_replace('/[^a-z0-9-]/', '-', $id); // Replace spaces/underscores with hyphens
    $id = preg_replace('/-+/', '-', $id); // Collapse multiple hyphens
    $label = $stem;

    $type = 'publication';
    if ($templateId === null) {
        $primaryId = $id;
        $templateId = 'hoa_directors_survival_kit'; // Default; can be refined
        $templateLabel = str_replace('_', ' ', $stem);
    }

    $entry = buildPublicationEntry($id, $label, $entryFile, $yamlFile, $type, $yamlMetadata);
    $publications[] = $entry;

    echo "✓ Processed: $yamlFile\n";
    echo "    Entry file: $entryFile\n";
    echo "    ID: $id | Label: $label | Type: $type\n";
}

if (empty($publications)) {
    echo "Error: No publications could be processed.\n";
    exit(1);
}

$manifest = [
    'template_id' => $templateId ?? 'template_' . strtolower(basename($templatePath)),
    'template_label' => $templateLabel ?? basename($templatePath),
    'template_description' => '',
    'primary_publication' => $primaryId ?? ($publications[0]['id'] ?? ''),
    'publications' => $publications,
];

echo "\n--- Generated Manifest ---\n";
echo json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n";

if ($dryRun) {
    echo "\n[DRY-RUN] No changes written. Run without --dry-run to create _publications.json.\n";
    exit(0);
}

// Write manifest
$encoded = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
if (!$encoded) {
    fwrite(STDERR, "Error: Failed to encode manifest JSON.\n");
    exit(1);
}

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/publication_retirement.php';
assertCatalogDevelopmentWrite($templatePath);
if (@file_put_contents($manifestPath, $encoded . "\n") === false) {
    fwrite(STDERR, "Error: Failed to write _publications.json.\n");
    exit(1);
}

echo "\n✓ Migration complete!\n";
echo "✓ Created: $manifestPath\n";
echo "✓ Existing YAML files remain unchanged.\n";
echo "\nNext steps:\n";
echo "  1. Review _publications.json for accuracy.\n";
echo "  2. Edit template_id, template_label, and descriptions as needed.\n";
echo "  3. Update publish.php and edit.php to read from _publications.json.\n";
