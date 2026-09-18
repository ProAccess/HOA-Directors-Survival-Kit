<?php

/**
 * Govdoc override health check (CLI).
 *
 * Purpose:
 *   Govdoc_Modified/<topic>.md overrides shadow the system base legal package via
 *   adaptiveTopic(). A truncated override therefore publishes incomplete legal text
 *   while the Jurisdiction Context Engine admin dialog still shows the healthy base,
 *   so the damage is invisible in the UI. This reports overrides that look cut off.
 *
 * When to run:
 *   - After any batch of govdoc extractions.
 *   - Before publishing a handbook for an association.
 *   - When diagnosing missing or truncated legal content in generated documents.
 *
 * Usage:
 *   php docs_factory/utilities/govdoc_override_health.php [--jurisdiction=us/ca] [assn_ID ...]
 *
 * Exit code: 0 when all overrides pass, 1 when any override looks incomplete.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

$repoRoot = dirname(__DIR__, 2);
$userfiles = $repoRoot . '/docs_factory/userfiles';
$jurisdictionsRoot = $repoRoot . '/docs_factory/gendocs/legal_packages/jurisdictions';

$requested = [];
$jurisdiction = 'us/ca';
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--jurisdiction=')) {
        $jurisdiction = substr($arg, strlen('--jurisdiction='));
        continue;
    }
    $requested[] = $arg;
}

/** Mirrors GovdocModifiedService::describeIncompleteExtraction(). */
function describeIncomplete(string $override, string $base): array
{
    $reasons = [];
    $text = trim($override);

    if ($text === '') {
        return ['empty override'];
    }

    $depth = 0;
    $length = strlen($text);
    for ($i = 0; $i < $length; $i++) {
        if ($text[$i] === '{') {
            $depth++;
        } elseif ($text[$i] === '}' && $depth > 0) {
            $depth--;
        }
    }
    if ($depth > 0) {
        $reasons[] = $depth . ' unclosed expression brace(s)';
    }

    $baseLength = strlen(trim($base));
    if ($baseLength > 0 && mb_strlen($text) < (int)floor(mb_strlen(trim($base)) * 0.5)) {
        $reasons[] = sprintf('%d chars against a %d char base (<50%%)', mb_strlen($text), mb_strlen(trim($base)));
    }

    $tail = preg_replace('/[\s*_`"\'\)\]\x{201D}\x{2019}]+$/u', '', $text);
    if (!is_string($tail) || $tail === '') {
        $reasons[] = 'no terminal sentence punctuation';
    } elseif (!in_array(substr($tail, -1), ['.', '!', '?'], true)) {
        $reasons[] = 'ends mid-sentence: ...' . mb_substr($tail, -50);
    }

    return $reasons;
}

/** Other jurisdictions carry stub entries for the same topic, so prefer the requested one. */
function findBaseForTopic(string $jurisdictionsRoot, string $topicKey, string $jurisdiction): ?string
{
    $preferred = $jurisdictionsRoot . '/' . trim($jurisdiction, '/') . '/' . $topicKey . '.md';
    if (is_file($preferred)) {
        return $preferred;
    }

    // Fall back to the largest match so a stub does not masquerade as the real base.
    $best = null;
    $bestSize = -1;
    foreach (glob($jurisdictionsRoot . '/*/*', GLOB_ONLYDIR) ?: [] as $jurisdictionDir) {
        $candidate = $jurisdictionDir . '/' . $topicKey . '.md';
        if (is_file($candidate) && filesize($candidate) > $bestSize) {
            $best = $candidate;
            $bestSize = filesize($candidate);
        }
    }

    return $best;
}

$assnDirs = [];
foreach (glob($userfiles . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
    $assnId = basename($dir);
    if ($requested && !in_array($assnId, $requested, true)) {
        continue;
    }
    if (is_dir($dir . '/Govdoc_Modified')) {
        $assnDirs[$assnId] = $dir . '/Govdoc_Modified';
    }
}

if (empty($assnDirs)) {
    echo "No associations with a Govdoc_Modified folder were found.\n";
    exit(0);
}

$totalChecked = 0;
$totalBad = 0;

foreach ($assnDirs as $assnId => $modifiedDir) {
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($modifiedDir, FilesystemIterator::SKIP_DOTS)
    );

    $overrides = [];
    foreach ($iterator as $file) {
        if ($file->isFile() && strtolower($file->getExtension()) === 'md') {
            $overrides[] = $file->getPathname();
        }
    }
    sort($overrides);

    echo "\n=== Association {$assnId} (" . count($overrides) . " overrides) ===\n";

    $bad = [];
    foreach ($overrides as $path) {
        $topicKey = substr(str_replace($modifiedDir . '/', '', $path), 0, -3);
        $basePath = findBaseForTopic($jurisdictionsRoot, $topicKey, $jurisdiction);

        $override = (string)file_get_contents($path);
        $base = $basePath !== null ? (string)file_get_contents($basePath) : '';

        $totalChecked++;
        $reasons = describeIncomplete($override, $base);
        if ($reasons) {
            $bad[] = [$topicKey, mb_strlen(trim($base)), mb_strlen(trim($override)), $reasons];
        }
    }

    if (empty($bad)) {
        echo "  All overrides look complete.\n";
        continue;
    }

    $totalBad += count($bad);
    foreach ($bad as [$topicKey, $baseLen, $overrideLen, $reasons]) {
        printf("  INCOMPLETE  %s  (base=%d, override=%d)\n", $topicKey, $baseLen, $overrideLen);
        foreach ($reasons as $reason) {
            echo "      - {$reason}\n";
        }
    }
}

echo "\n" . str_repeat('-', 60) . "\n";
printf("Checked %d override(s); %d look incomplete.\n", $totalChecked, $totalBad);

if ($totalBad > 0) {
    echo "Re-extract the topics listed above (Create Documents > Test Topic/Subtopic,\n";
    echo "with Force refresh enabled) so the override is rebuilt from the base entry.\n";
}

exit($totalBad > 0 ? 1 : 0);
