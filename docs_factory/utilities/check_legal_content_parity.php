<?php

declare(strict_types=1);

/**
 * Verify canonical legal files are present and content-equal to legacy files.
 *
 * Legacy:
 *   topic_key.snippet.md
 *   topic_key.section.md
 *
 * Canonical:
 *   topic_key_insert.md
 *   topic_key_brief.md
 *   topic_key_full.md
 *
 * Usage:
 *   php check_legal_content_parity.php
 *
 * Exit codes:
 *   0 = all good (or only warnings)
 *   2 = parity mismatches or missing canonical files found
 */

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
    fwrite(STDERR, "No legal jurisdiction roots found.\n");
    exit(1);
}

$summary = [
    'legacy_scanned' => 0,
    'canonical_found' => 0,
    'missing_canonical' => 0,
    'content_mismatch' => 0,
    'content_match' => 0,
];

$issues = [];

foreach ($roots as $rootInfo) {
    $scope = $rootInfo['scope'];
    $root = $rootInfo['path'];

    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)
    );

    foreach ($it as $file) {
        if (!$file->isFile()) {
            continue;
        }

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

        $summary['legacy_scanned']++;

        $legacyPath = $file->getPathname();
        $baseName = preg_replace('/\.(snippet|section)\.md$/', '', $name);
        if ($baseName === null || $baseName === '') {
            continue;
        }
        $canonicalCandidates = [
            $file->getPath() . '/' . $baseName . '_insert.md',
            $file->getPath() . '/' . $baseName . '_' . $variant . '.md',
        ];
        $canonicalPath = '';
        foreach ($canonicalCandidates as $candidate) {
            if (file_exists($candidate)) {
                $canonicalPath = $candidate;
                break;
            }
        }

        if ($canonicalPath === '') {
            $summary['missing_canonical']++;
            $issues[] = [
                'type' => 'missing_canonical',
                'scope' => $scope,
                'legacy' => $legacyPath,
                'canonical' => $file->getPath() . '/' . $baseName . '_insert.md',
            ];
            continue;
        }

        $summary['canonical_found']++;

        $legacyContent = @file_get_contents($legacyPath);
        $canonicalContent = @file_get_contents($canonicalPath);
        if ($legacyContent === false || $canonicalContent === false) {
            $summary['content_mismatch']++;
            $issues[] = [
                'type' => 'read_error',
                'scope' => $scope,
                'legacy' => $legacyPath,
                'canonical' => $canonicalPath,
            ];
            continue;
        }

        if (!hash_equals(hash('sha256', $legacyContent), hash('sha256', $canonicalContent))) {
            $summary['content_mismatch']++;
            $issues[] = [
                'type' => 'content_mismatch',
                'scope' => $scope,
                'legacy' => $legacyPath,
                'canonical' => $canonicalPath,
            ];
            continue;
        }

        $summary['content_match']++;
    }
}

// Detect canonical files with no legacy counterpart (informational)
$orphanCanonical = 0;
foreach ($roots as $rootInfo) {
    $scope = $rootInfo['scope'];
    $root = $rootInfo['path'];
    foreach (glob($root . '/*/*/*_insert.md') ?: [] as $canonical) {
        $legacyBrief = preg_replace('/_insert\.md$/', '.snippet.md', $canonical);
        $legacyFull  = preg_replace('/_insert\.md$/', '.section.md', $canonical);
        if (($legacyBrief !== null && file_exists($legacyBrief)) || ($legacyFull !== null && file_exists($legacyFull))) {
            continue;
        }
        $orphanCanonical++;
        $issues[] = [
            'type' => 'canonical_without_legacy',
            'scope' => $scope,
            'canonical' => $canonical,
        ];
    }
    foreach (glob($root . '/*/*/*_brief.md') ?: [] as $canonical) {
        $legacy = preg_replace('/_brief\.md$/', '.snippet.md', $canonical);
        if ($legacy !== null && !file_exists($legacy)) {
            $orphanCanonical++;
            $issues[] = [
                'type' => 'canonical_without_legacy',
                'scope' => $scope,
                'canonical' => $canonical,
            ];
        }
    }
    foreach (glob($root . '/*/*/*_full.md') ?: [] as $canonical) {
        $legacy = preg_replace('/_full\.md$/', '.section.md', $canonical);
        if ($legacy !== null && !file_exists($legacy)) {
            $orphanCanonical++;
            $issues[] = [
                'type' => 'canonical_without_legacy',
                'scope' => $scope,
                'canonical' => $canonical,
            ];
        }
    }
}

echo "Legal Content Parity Report\n";
echo "==========================\n";
foreach ($summary as $k => $v) {
    echo str_pad($k, 20, ' ', STR_PAD_RIGHT) . ': ' . $v . "\n";
}
echo str_pad('canonical_orphaned', 20, ' ', STR_PAD_RIGHT) . ': ' . $orphanCanonical . "\n";

if (!empty($issues)) {
    echo "\nIssues:\n";
    foreach ($issues as $issue) {
        $type = $issue['type'];
        if ($type === 'missing_canonical') {
            echo "- [missing_canonical] {$issue['legacy']} -> {$issue['canonical']}\n";
        } elseif ($type === 'content_mismatch') {
            echo "- [content_mismatch] {$issue['legacy']} != {$issue['canonical']}\n";
        } elseif ($type === 'read_error') {
            echo "- [read_error] {$issue['legacy']} or {$issue['canonical']}\n";
        } elseif ($type === 'canonical_without_legacy') {
            echo "- [canonical_without_legacy] {$issue['canonical']}\n";
        }
    }
}

$hasFailure = ($summary['missing_canonical'] > 0) || ($summary['content_mismatch'] > 0);
exit($hasFailure ? 2 : 0);
