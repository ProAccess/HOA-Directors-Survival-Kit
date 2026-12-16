<?php

declare(strict_types=1);

/**
 * Build source-research-only queue and batch manifest from ai_research_queue.csv
 *
 * Usage:
 *   php docs_factory/utilities/build_source_research_batches.php [batchSize]
 *
 * Outputs:
 *   docs_factory/Documentation/AI_Jurisdiction_Context_Engine_Rollout/us_source_research_queue.csv
 *   docs_factory/Documentation/AI_Jurisdiction_Context_Engine_Rollout/us_source_research_batch_manifest.csv
 *   docs_factory/Documentation/AI_Jurisdiction_Context_Engine_Rollout/us_source_research_batch_001.csv ...
 */

$repoRoot = realpath(__DIR__ . '/..');
if ($repoRoot === false) {
    fwrite(STDERR, "Unable to resolve docs_factory root.\n");
    exit(1);
}

$docDir = $repoRoot . '/Documentation/AI_Jurisdiction_Context_Engine_Rollout';
$inQueue = $docDir . '/ai_research_queue.csv';
$outQueue = $docDir . '/us_source_research_queue.csv';
$outManifest = $docDir . '/us_source_research_batch_manifest.csv';

$batchSize = 150;
if (isset($argv[1]) && is_numeric($argv[1])) {
    $batchSize = max(25, (int)$argv[1]);
}

if (!is_file($inQueue)) {
    fwrite(STDERR, "Input queue missing: {$inQueue}\n");
    exit(1);
}

$h = fopen($inQueue, 'r');
if ($h === false) {
    fwrite(STDERR, "Unable to read input queue.\n");
    exit(1);
}
$header = fgetcsv($h, 0, ',', '"', '');
if (!is_array($header)) {
    fclose($h);
    fwrite(STDERR, "Invalid CSV header in input queue.\n");
    exit(1);
}

$rows = [];
while (($r = fgetcsv($h, 0, ',', '"', '')) !== false) {
    $rec = array_combine($header, $r);
    if (!is_array($rec)) continue;
    if (($rec['country_code'] ?? '') !== 'us') continue;

    // Source-first execution: keep research fields, drop draft generation intent.
    $rec['draft_adaptive_topic_status'] = 'pending';
    $rec['review_status'] = 'pending_human_review';
    $rec['ai_research_status'] = 'ready_for_ai_research';

    $rows[] = $rec;
}
fclose($h);

$priorityOrder = ['high' => 1, 'medium' => 2, 'low' => 3];
usort($rows, static function (array $a, array $b) use ($priorityOrder): int {
    $pa = $priorityOrder[$a['ai_research_priority'] ?? ''] ?? 9;
    $pb = $priorityOrder[$b['ai_research_priority'] ?? ''] ?? 9;
    if ($pa !== $pb) return $pa <=> $pb;
    if (($a['jurisdiction_key'] ?? '') !== ($b['jurisdiction_key'] ?? '')) {
        return strcmp((string)$a['jurisdiction_key'], (string)$b['jurisdiction_key']);
    }
    return strcmp((string)$a['topic_key'], (string)$b['topic_key']);
});

$out = fopen($outQueue, 'w');
if ($out === false) {
    fwrite(STDERR, "Unable to write output queue: {$outQueue}\n");
    exit(1);
}
fputcsv($out, $header, ',', '"', '');
foreach ($rows as $rec) {
    $line = [];
    foreach ($header as $col) {
        $line[] = (string)($rec[$col] ?? '');
    }
    fputcsv($out, $line, ',', '"', '');
}
fclose($out);

// Clean old batch files.
foreach (glob($docDir . '/us_source_research_batch_*.csv') ?: [] as $old) {
    @unlink($old);
}

// Write batch files and manifest.
$manifest = fopen($outManifest, 'w');
if ($manifest === false) {
    fwrite(STDERR, "Unable to write manifest: {$outManifest}\n");
    exit(1);
}
fputcsv($manifest, ['batch_id', 'row_count', 'priority_profile', 'jurisdiction_count'], ',', '"', '');

$total = count($rows);
$batchCount = (int)ceil($total / $batchSize);
for ($i = 0; $i < $batchCount; $i++) {
    $batchRows = array_slice($rows, $i * $batchSize, $batchSize);
    $batchId = 'batch_' . str_pad((string)($i + 1), 3, '0', STR_PAD_LEFT);

    $high = 0;
    $medium = 0;
    $jur = [];
    foreach ($batchRows as $rec) {
        if (($rec['ai_research_priority'] ?? '') === 'high') $high++;
        if (($rec['ai_research_priority'] ?? '') === 'medium') $medium++;
        $jur[(string)($rec['jurisdiction_key'] ?? '')] = true;
    }

    fputcsv($manifest, [
        $batchId,
        count($batchRows),
        'high=' . $high . '; medium=' . $medium,
        count($jur),
    ], ',', '"', '');

    $batchPath = $docDir . '/us_source_research_' . $batchId . '.csv';
    $bh = fopen($batchPath, 'w');
    if ($bh === false) continue;
    fputcsv($bh, $header, ',', '"', '');
    foreach ($batchRows as $rec) {
        $line = [];
        foreach ($header as $col) {
            $line[] = (string)($rec[$col] ?? '');
        }
        fputcsv($bh, $line, ',', '"', '');
    }
    fclose($bh);
}

fclose($manifest);

echo "Built US source-research artifacts.\n";
echo "- queue rows (incl header): " . ($total + 1) . "\n";
echo "- batches: " . $batchCount . "\n";
echo "- batch size: " . $batchSize . "\n";
