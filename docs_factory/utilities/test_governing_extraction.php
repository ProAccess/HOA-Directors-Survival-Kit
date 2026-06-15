<?php

/**
 * test_governing_extraction.php  —  Reusable CLI diagnostic harness
 * -----------------------------------------------------------------
 * PURPOSE
 *   Inspect AI-only governing-document field extraction stage by stage:
 *     1. AI (raw)        — buildGoverningDocSuggestionsWithAI()
 *     2. ENRICHED        — enrichSuggestionsFromFormfields() (canonicalize + auto-fill)
 *     3. APPLIED         — rows that clear the min_confidence floor (what the
 *                          form would auto-complete into EMPTY fields)
 *   It also prints an ENRICHMENT DELTA showing what canonicalization changed
 *   and which related fields were auto-filled from formfields.json.
 *
 *   NOTE: the procedural/regex extractor was retired; AI reads the document
 *   text and omits unknowns, which proved far more reliable in practice.
 *
 * WHEN TO RUN
 *   - After changing the AI prompt / field guidance.
 *   - After changing the formfields enrichment pass or min_confidence floor.
 *   - To verify a new governing document extracts sensible values.
 *
 * USAGE (run with MAMP's PHP, from anywhere)
 *   /Applications/MAMP/bin/php/php8.4.17/bin/php \
 *     docs_factory/utilities/test_governing_extraction.php \
 *     "docs_factory/userfiles/<assn>/documents/governing_docs/<file>.pdf"
 *
 *   With no argument it defaults to the CP Lakes CC&R sample document.
 *
 * NOTES
 *   - Requires $anthropic_api_key + $ai_model in config. Without them, AI
 *     returns an empty set (the harness still runs and reports zero rows).
 *   - Read-only: it does not write any .analysis.json or modify the profile.
 */

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script is CLI-only.\n");
    exit(1);
}

// Keep output clean; config/session emit harmless web-context notices under CLI.
error_reporting(E_ALL & ~E_DEPRECATED & ~E_WARNING & ~E_NOTICE);

// file_functions.php includes "../config.php" relative to its own directory,
// so run from there to resolve includes correctly.
chdir(__DIR__);

// Both request-method branches in file_functions.php are skipped under CLI,
// so including it simply loads config + defines the extraction functions.
require_once __DIR__ . '/file_functions.php';

// Parse args: optional file path and --no-ai flag (skip the network AI call).
$skipAi = false;
$path = null;
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--no-ai') {
        $skipAi = true;
    } elseif ($path === null) {
        $path = $arg;
    }
}
$path = $path ?? (__DIR__ . "/../userfiles/940437614505CPLAKE/documents/governing_docs/CP Lakes CC&R's.pdf");
if (!is_file($path)) {
    fwrite(STDERR, "File not found: {$path}\n");
    exit(1);
}

$realPath = realpath($path) ?: $path;
$sourceFile = basename($realPath);

$minConfidence = (float)($GLOBALS['governing_suggestions_config']['min_confidence'] ?? 0.5);

/** Flush output immediately so progress is visible during the AI call. */
function out(string $msg): void
{
    echo $msg;
    flush();
}

/**
 * Pretty-print a suggestion set.
 */
function printRows(string $label, array $rows): void
{
    echo "\n=== {$label} (" . count($rows) . ") ===\n";
    if (empty($rows)) {
        echo "  (none)\n";
        return;
    }
    foreach ($rows as $r) {
        $value = $r['value'] ?? '';
        if (is_bool($value)) {
            $value = $value ? 'true' : 'false';
        }
        $extra = '';
        if (!empty($r['canonicalized_from'])) {
            $extra = '   [from: "' . $r['canonicalized_from'] . '"]';
        }
        printf(
            "  %-22s = %-44s conf=%.2f  src=%s%s\n",
            (string)($r['field'] ?? '?'),
            (string)$value,
            (float)($r['confidence'] ?? 0),
            (string)($r['extraction_source'] ?? '?'),
            $extra
        );
    }
}

out("File: {$sourceFile}\n");
out("Extracting text...\n");
$extract = extractGoverningDocumentText($realPath);
$text = $extract['text'] ?? '';
out("Extractor: " . ($extract['extractor'] ?? 'unknown') . " | characters: " . strlen($text)
    . " | min_confidence floor: " . $minConfidence . "\n");
if (!empty($extract['warnings'])) {
    out("Warnings: " . implode('; ', (array)$extract['warnings']) . "\n");
}

if ($skipAi) {
    out("\n(AI skipped via --no-ai — nothing to extract in AI-only mode)\n");
    $aiRaw = [];
} else {
    out("\nCalling AI (use --no-ai to skip)...\n");
    $t0 = microtime(true);
    $aiRaw = buildGoverningDocSuggestionsWithAI($text, $sourceFile);
    out("AI returned " . count($aiRaw) . " row(s) in " . round(microtime(true) - $t0, 1) . "s\n");
}
printRows('1. AI (raw)', $aiRaw);

$enriched = enrichSuggestionsFromFormfields($aiRaw);
printRows('2. ENRICHED (formfields canonicalization + auto-fill)', $enriched);

// What the form would actually auto-complete into EMPTY fields: rows clearing
// the configured min_confidence floor.
$applied = array_values(array_filter($enriched, static function ($r) use ($minConfidence) {
    return (float)($r['confidence'] ?? 0) >= $minConfidence;
}));
printRows("3. APPLIED (confidence >= {$minConfidence} floor)", $applied);

// Rows that fall below the floor (left blank for the user to complete).
$belowFloor = array_values(array_filter($enriched, static function ($r) use ($minConfidence) {
    return (float)($r['confidence'] ?? 0) < $minConfidence;
}));
if (!empty($belowFloor)) {
    printRows('   (below floor — left blank for user)', $belowFloor);
}

// Show exactly what the formfields enrichment changed vs raw AI.
echo "\n=== ENRICHMENT DELTA (formfields.json effect) ===\n";
$beforeIndex = [];
foreach ($aiRaw as $r) {
    $beforeIndex[(string)($r['field'] ?? '')] = $r['value'] ?? '';
}
$changes = 0;
foreach ($enriched as $r) {
    $f = (string)($r['field'] ?? '');
    $v = $r['value'] ?? '';
    if (is_bool($v)) {
        $v = $v ? 'true' : 'false';
    }
    if (!array_key_exists($f, $beforeIndex)) {
        echo "  + ADDED    {$f} = {$v}  (" . ($r['extraction_source'] ?? '') . ")\n";
        $changes++;
    } elseif (!empty($r['canonicalized_from'])) {
        echo "  ~ CHANGED  {$f}: \"" . $r['canonicalized_from'] . "\" -> \"{$v}\"\n";
        $changes++;
    }
}
if ($changes === 0) {
    echo "  (no changes — all values already canonical and related fields present)\n";
}
echo "\n";
