<?php

declare(strict_types=1);

/**
 * Validate AI research output CSV for required columns and row-level enums.
 *
 * Usage:
 *   /Applications/MAMP/bin/php/php8.4.17/bin/php docs_factory/utilities/validate_ai_research_output_csv.php <output.csv>
 */

if (!isset($argv[1]) || trim((string)$argv[1]) === '') {
    fwrite(STDERR, "Usage: php validate_ai_research_output_csv.php <output.csv>\n");
    exit(1);
}

$path = $argv[1];
if (!is_file($path)) {
    fwrite(STDERR, "File not found: {$path}\n");
    exit(1);
}

$h = fopen($path, 'r');
if ($h === false) {
    fwrite(STDERR, "Unable to open file: {$path}\n");
    exit(1);
}

$header = fgetcsv($h, 0, ',', '"', '');
if (!is_array($header)) {
    fclose($h);
    fwrite(STDERR, "Invalid CSV header.\n");
    exit(1);
}
$idx = array_flip($header);

$required = [
    'batch_id',
    'jurisdiction_key',
    'topic_key',
    'source_found',
    'source_research_status',
    'review_status',
    'last_updated'
];

$missing = [];
foreach ($required as $c) {
    if (!array_key_exists($c, $idx)) $missing[] = $c;
}
if (!empty($missing)) {
    fclose($h);
    fwrite(STDERR, "Missing required columns: " . implode(', ', $missing) . "\n");
    exit(1);
}

$enumSourceFound = ['yes', 'no', 'uncertain'];
$enumResearchStatus = ['researched', 'no_authority_found', 'insufficient_evidence', 'needs_human_validation'];
$enumReviewStatus = ['pending_human_review', 'validated', 'rejected', 'needs_followup'];

$rowNum = 1;
$errors = [];
while (($row = fgetcsv($h, 0, ',', '"', '')) !== false) {
    $rowNum++;
    $j = trim((string)($row[$idx['jurisdiction_key']] ?? ''));
    $t = trim((string)($row[$idx['topic_key']] ?? ''));
    $sf = trim((string)($row[$idx['source_found']] ?? ''));
    $rs = trim((string)($row[$idx['source_research_status']] ?? ''));
    $rv = trim((string)($row[$idx['review_status']] ?? ''));
    $dt = trim((string)($row[$idx['last_updated']] ?? ''));

    if ($j === '' || $t === '') {
        $errors[] = "row {$rowNum}: missing jurisdiction_key or topic_key";
    }
    if (!in_array($sf, $enumSourceFound, true)) {
        $errors[] = "row {$rowNum}: invalid source_found '{$sf}'";
    }
    if (!in_array($rs, $enumResearchStatus, true)) {
        $errors[] = "row {$rowNum}: invalid source_research_status '{$rs}'";
    }
    if (!in_array($rv, $enumReviewStatus, true)) {
        $errors[] = "row {$rowNum}: invalid review_status '{$rv}'";
    }
    if ($dt !== '' && !preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/', $dt)) {
        $errors[] = "row {$rowNum}: invalid last_updated '{$dt}' (expected YYYY-MM-DD)";
    }
}
fclose($h);

if (!empty($errors)) {
    fwrite(STDERR, "Validation failed with " . count($errors) . " error(s):\n");
    foreach ($errors as $e) {
        fwrite(STDERR, "- {$e}\n");
    }
    exit(1);
}

echo "Validation OK: {$path}\n";
