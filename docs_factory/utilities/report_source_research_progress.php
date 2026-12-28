<?php

declare(strict_types=1);

/**
 * Report progress for source-research queue CSV files.
 *
 * Usage:
 *   /Applications/MAMP/bin/php/php8.4.17/bin/php docs_factory/utilities/report_source_research_progress.php [queue.csv]
 */

$defaultQueue = __DIR__ . '/../../Documentation/AI_Jurisdiction_Context_Engine_Rollout/us_source_research_queue.csv';
$queuePath = $argv[1] ?? $defaultQueue;

if (!is_file($queuePath)) {
    fwrite(STDERR, "Queue file not found: {$queuePath}\n");
    exit(1);
}

$h = fopen($queuePath, 'r');
if ($h === false) {
    fwrite(STDERR, "Unable to open queue file: {$queuePath}\n");
    exit(1);
}

$header = fgetcsv($h, 0, ',', '"', '');
if (!is_array($header)) {
    fclose($h);
    fwrite(STDERR, "Invalid CSV header in queue file.\n");
    exit(1);
}

$idx = array_flip($header);
$required = ['source_found', 'ai_research_status', 'review_status', 'jurisdiction_key', 'topic_key'];
foreach ($required as $col) {
    if (!array_key_exists($col, $idx)) {
        fclose($h);
        fwrite(STDERR, "Missing required column: {$col}\n");
        exit(1);
    }
}

$total = 0;
$sourceFoundYes = 0;
$sourceFoundNo = 0;
$sourceFoundBlank = 0;
$ready = 0;
$researched = 0;
$reviewPending = 0;
$reviewValidated = 0;
$perJurisdiction = [];

while (($row = fgetcsv($h, 0, ',', '"', '')) !== false) {
    $total++;
    $j = (string)($row[$idx['jurisdiction_key']] ?? '');
    if ($j !== '' && !isset($perJurisdiction[$j])) {
        $perJurisdiction[$j] = ['total' => 0, 'yes' => 0, 'no' => 0, 'blank' => 0];
    }
    if ($j !== '') {
        $perJurisdiction[$j]['total']++;
    }

    $sourceFound = trim((string)($row[$idx['source_found']] ?? ''));
    if ($sourceFound === 'yes') {
        $sourceFoundYes++;
        if ($j !== '') $perJurisdiction[$j]['yes']++;
    } elseif ($sourceFound === 'no') {
        $sourceFoundNo++;
        if ($j !== '') $perJurisdiction[$j]['no']++;
    } else {
        $sourceFoundBlank++;
        if ($j !== '') $perJurisdiction[$j]['blank']++;
    }

    $status = trim((string)($row[$idx['ai_research_status']] ?? ''));
    if ($status === 'ready_for_ai_research') $ready++;
    if ($status === 'researched') $researched++;

    $review = trim((string)($row[$idx['review_status']] ?? ''));
    if ($review === 'pending_human_review') $reviewPending++;
    if ($review === 'validated') $reviewValidated++;
}
fclose($h);

$percent = static function (int $part, int $whole): string {
    if ($whole <= 0) return '0.00%';
    return number_format(($part / $whole) * 100, 2) . '%';
};

echo "queue=" . $queuePath . "\n";
echo "total_rows={$total}\n";
echo "source_found_yes={$sourceFoundYes} (" . $percent($sourceFoundYes, $total) . ")\n";
echo "source_found_no={$sourceFoundNo} (" . $percent($sourceFoundNo, $total) . ")\n";
echo "source_found_blank={$sourceFoundBlank} (" . $percent($sourceFoundBlank, $total) . ")\n";
echo "ai_ready_for_research={$ready}\n";
echo "ai_researched={$researched}\n";
echo "review_pending={$reviewPending}\n";
echo "review_validated={$reviewValidated}\n";

echo "\nper_jurisdiction_summary:\n";
ksort($perJurisdiction);
foreach ($perJurisdiction as $j => $stats) {
    echo $j
        . ", total=" . $stats['total']
        . ", yes=" . $stats['yes']
        . ", no=" . $stats['no']
        . ", blank=" . $stats['blank']
        . "\n";
}
