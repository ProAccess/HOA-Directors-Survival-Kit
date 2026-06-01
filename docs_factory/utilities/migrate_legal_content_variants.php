<?php

declare(strict_types=1);

/**
 * Migrate legacy legal package file names to canonical brief/full variants.
 *
 * Legacy:
 *   topic_key.snippet.md
 *   topic_key.section.md
 *
 * Canonical:
 *   topic_key_brief.md
 *   topic_key_full.md
 *
 * Default mode is dry-run.
 *
 * Usage:
 *   php migrate_legal_content_variants.php
 *   php migrate_legal_content_variants.php --apply
 *   php migrate_legal_content_variants.php --apply --copy
 *   php migrate_legal_content_variants.php --apply --to-insert
 *
 * Behavior:
 * - Dry-run: report planned operations only.
 * - --apply: rename source files to canonical names.
 * - --copy: copy source files to canonical names (source retained).
 * - --to-insert: migrate legacy files to *_insert.md instead of *_brief.md/_full.md.
 */

$opts = getopt('', ['apply', 'copy', 'to-insert', 'help']);

if (isset($opts['help'])) {
    echo "Usage: php migrate_legal_content_variants.php [--apply] [--copy]\n";
    echo "                     [--to-insert]\n";
    echo "  (default)      Dry-run; no filesystem changes\n";
    echo "  --apply        Perform file operations\n";
    echo "  --copy         Copy instead of rename (requires --apply to take effect)\n";
    echo "  --to-insert     Target *_insert.md instead of *_brief.md/_full.md\n";
    exit(0);
}

$apply = isset($opts['apply']);
$copyMode = isset($opts['copy']);
$toInsert = isset($opts['to-insert']);

$repoRoot = dirname(__DIR__, 2);
$systemBase = $repoRoot . '/docs_factory/gendocs/legal_packages/jurisdictions';
$authorRoot = $repoRoot . '/docs_factory/authorfiles';

$roots = [];
if (is_dir($systemBase)) {
    $roots[] = ['scope' => 'system', 'path' => $systemBase];
}
if (is_dir($authorRoot)) {
    foreach (glob($authorRoot . '/*/legal_packages/jurisdictions', GLOB_ONLYDIR) ?: [] as $path) {
        $roots[] = ['scope' => 'author', 'path' => $path];
    }
}

if (empty($roots)) {
    fwrite(STDERR, "No jurisdiction roots found.\n");
    exit(1);
}

$summary = [
    'scanned' => 0,
    'legacy_found' => 0,
    'planned' => 0,
    'created' => 0,
    'renamed' => 0,
    'copied' => 0,
    'skipped_exists' => 0,
    'errors' => 0,
];

$ops = [];

foreach ($roots as $rootInfo) {
    $scope = $rootInfo['scope'];
    $rootPath = $rootInfo['path'];

    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($rootPath, FilesystemIterator::SKIP_DOTS)
    );

    foreach ($it as $file) {
        if (!$file->isFile()) {
            continue;
        }

        $summary['scanned']++;
        $fullPath = $file->getPathname();
        $name = $file->getFilename();

        $variant = null;
        if (str_ends_with($name, '.snippet.md')) {
            $variant = 'brief';
        } elseif (str_ends_with($name, '.section.md')) {
            $variant = 'full';
        }

        if ($variant === null) {
            continue;
        }

        $summary['legacy_found']++;
        $base = preg_replace('/\.(snippet|section)\.md$/', '', $name);
        if ($base === null || $base === '') {
            continue;
        }

        $targetVariant = $toInsert ? 'insert' : $variant;
        $targetName = $base . '_' . $targetVariant . '.md';
        $targetPath = $file->getPath() . '/' . $targetName;

        $ops[] = [
            'scope' => $scope,
            'source' => $fullPath,
            'target' => $targetPath,
            'variant' => $variant,
            'exists' => file_exists($targetPath),
        ];
    }
}

usort($ops, static function (array $a, array $b): int {
    return strcmp($a['source'], $b['source']);
});

$mode = $apply ? ($copyMode ? 'APPLY(COPY)' : 'APPLY(RENAME)') : 'DRY-RUN';
echo "Mode: {$mode}\n";
echo "\n";

foreach ($ops as $op) {
    $summary['planned']++;

    $source = $op['source'];
    $target = $op['target'];
    $scope = $op['scope'];
    $variant = $op['variant'];

    if ($op['exists']) {
        $summary['skipped_exists']++;
        echo "[SKIP exists] [{$scope}] {$source} => {$target}\n";
        continue;
    }

    $planVariant = $toInsert ? 'insert' : $variant;
    echo "[PLAN {$planVariant}] [{$scope}] {$source} => {$target}\n";

    if (!$apply) {
        continue;
    }

    $ok = false;
    if ($copyMode) {
        $ok = @copy($source, $target);
        if ($ok) {
            $summary['copied']++;
            $summary['created']++;
        }
    } else {
        $ok = @rename($source, $target);
        if ($ok) {
            $summary['renamed']++;
            $summary['created']++;
        }
    }

    if (!$ok) {
        $summary['errors']++;
        $err = error_get_last();
        $msg = $err['message'] ?? 'unknown error';
        echo "[ERROR] {$source} => {$target} :: {$msg}\n";
    }
}

echo "\nSummary:\n";
foreach ($summary as $k => $v) {
    echo '  ' . str_pad($k, 14, ' ', STR_PAD_RIGHT) . ': ' . $v . "\n";
}

if ($summary['errors'] > 0) {
    exit(2);
}

exit(0);
