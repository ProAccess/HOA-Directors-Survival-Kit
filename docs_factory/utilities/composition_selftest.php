<?php

/**
 * Composition tier self-test (CLI).
 *
 * Runs the Phase 1 ledger and Phase 2 screener over synthetic entries so the
 * pipeline and the tuning thresholds in config.php can be checked without
 * generating a real document. Writes nothing outside a temp directory.
 *
 * Usage:
 *   /Applications/MAMP/bin/php/php8.4.17/bin/php docs_factory/utilities/composition_selftest.php
 *
 * Reads the live $composition_tuning values, so it is also the quickest way to
 * see the effect of a threshold change before regenerating a document.
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../src/CompositionLedger.php';
require_once __DIR__ . '/../src/CompositionScreener.php';

use HOAKit\CompositionLedger;
use HOAKit\CompositionScreener;

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

$tempRoot = sys_get_temp_dir() . '/hoa_composition_selftest_' . getmypid();
$path_userfiles = $tempRoot;

$assnId = 'SELFTEST';
$docFolder = 'Selftest_Doc';
$runId = 'selftest-' . date('Ymd-His');

$ledger = new CompositionLedger($assnId, $docFolder, $runId);

$entries = [
    'architectural/approval_authority' => "The board holds final authority over architectural applications under Civil Code §4765. "
        . "An owner must submit a written application before beginning any exterior change. "
        . "The board must act in good faith and apply the standards consistently across all owners.",

    'architectural/decision_timeline' => "The board must act on a completed architectural application within the period set by Civil Code §4765. "
        . "An owner must submit a written application before beginning any exterior change. "
        . "If the board does not act, the owner should treat the lapse as a procedural failure rather than an automatic approval.",

    'reserves/study_requirement' => "A reserve study must be prepared and reviewed at least once every three years. "
        . "The study identifies major components, their remaining useful life, and the cost of replacement. "
        . "Directors use it to set funding levels that avoid sudden special assessments.",
];

$sentinels = [];
foreach ($entries as $topicKey => $content) {
    $sentinels[$topicKey] = $ledger->recordEntry($topicKey, 'us/ca', 'system_jurisdiction', $content);
}

// The same entry placed twice must yield two distinct records, otherwise the two
// occurrences can never diverge.
$duplicateSentinel = $ledger->recordEntry(
    'reserves/study_requirement',
    'us/ca',
    'system_jurisdiction',
    $entries['reserves/study_requirement']
);

$markdown = "# Directors Handbook\n\n"
    . "## Architectural Review\n\n"
    . "### Who Decides\n\n"
    . "Every association needs a predictable way to answer requests about exterior changes.\n\n"
    . $sentinels['architectural/approval_authority'] . "\n\n"
    . "Owners deserve to know how long a decision will take.\n\n"
    . $sentinels['architectural/decision_timeline'] . "\n\n"
    . "## Reserves\n\n"
    . str_repeat("Reserve planning is the least glamorous and most consequential work a board does. ", 40) . "\n\n"
    . $sentinels['reserves/study_requirement'] . "\n\n"
    . "Boards sometimes restate the reserve rule later in the same chapter.\n\n"
    . $duplicateSentinel . "\n";

$prescan = $ledger->buildPrescan($markdown, 'Selftest/Handbook.md', 'us/ca');

$screener = new CompositionScreener($composition_tuning ?? []);
$windows = $screener->buildWindows((array)$prescan['occurrences']);
$screening = $screener->screen($windows, $ledger->readStore());
$substitution = $ledger->substitute($markdown);

$failures = [];

if ((int)$prescan['stats']['occurrence_count'] !== 4) {
    $failures[] = 'Expected 4 occurrences, got ' . (int)$prescan['stats']['occurrence_count'];
}
if ($duplicateSentinel === $sentinels['reserves/study_requirement']) {
    $failures[] = 'Duplicate placement reused the same sentinel; occurrences cannot diverge.';
}
if ((int)$prescan['stats']['duplicate_content_placements'] !== 1) {
    $failures[] = 'Expected 1 duplicate content placement, got '
        . (int)$prescan['stats']['duplicate_content_placements'];
}
$entryKeys = array_column((array)$prescan['occurrences'], 'entry_key');
if (count($entryKeys) !== count(array_unique($entryKeys))) {
    $failures[] = 'Entry keys are not unique per occurrence: ' . json_encode($entryKeys);
}
if ((int)$prescan['stats']['entries_missing_from_store'] !== 0) {
    $failures[] = 'Some entries were not found in the store.';
}
if ($prescan['occurrences'][0]['heading_path'] !== ['Directors Handbook', 'Architectural Review', 'Who Decides']) {
    $failures[] = 'Heading path incorrect: ' . json_encode($prescan['occurrences'][0]['heading_path']);
}
if ((int)$substitution['substituted'] !== 4 || !empty($substitution['unresolved'])) {
    $failures[] = 'Substitution did not restore all entries.';
}
if (str_contains($substitution['markdown'], '<!--ctx:')) {
    $failures[] = 'Sentinels remain after substitution.';
}
if (count($windows) < 1) {
    $failures[] = 'Expected the two architectural entries to form a window.';
}

echo "Composition self-test\n";
echo str_repeat('=', 60) . "\n\n";
echo "Occurrences        : " . (int)$prescan['stats']['occurrence_count'] . "\n";
echo "Distinct topics    : " . (int)$prescan['stats']['distinct_topics'] . "\n";
echo "Duplicate placements: " . (int)$prescan['stats']['duplicate_content_placements'] . "\n";
echo "Windows built      : " . count($windows) . "\n";
echo "Windows flagged    : " . (int)$screening['flagged_count'] . "\n";
echo "Entries restored   : " . (int)$substitution['substituted'] . "\n";
echo "Thresholds version : " . (string)($composition_tuning['thresholds_version'] ?? 'n/a') . "\n\n";

foreach ((array)$screening['windows'] as $window) {
    echo '- ' . $window['window_id'] . ' [' . implode(' + ', $window['topic_keys']) . ']'
        . ' jaccard=' . $window['scores']['max_jaccard']
        . ' sentence=' . $window['scores']['max_sentence_similarity']
        . ' flagged=' . ($window['flagged'] ? 'YES' : 'no');
    if (!empty($window['repeated_citations'])) {
        echo ' citations=' . implode(',', $window['repeated_citations']);
    }
    echo "\n";
}

echo "\n" . str_repeat('-', 60) . "\n";
echo $screener->renderReport($prescan, $screening);
echo str_repeat('-', 60) . "\n\n";

$ledger->discardStore();
foreach (glob($tempRoot . '/*/documents/*/.composition/*') ?: [] as $file) {
    @unlink($file);
}

if (!empty($failures)) {
    echo "FAILED\n";
    foreach ($failures as $failure) {
        echo '  - ' . $failure . "\n";
    }
    exit(1);
}

echo "PASSED\n";
exit(0);
