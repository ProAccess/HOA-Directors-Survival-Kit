<?php

/**
 * Composition harmonization probe (CLI).
 *
 * Re-runs AI composition optimization against a SAVED composition run and prints
 * the outcome or the full exception. Read-only: it never rewrites the ledger,
 * the saved run, or any template source.
 *
 * Why this exists: the web endpoint returns HTTP 500 with the error only in the
 * response body, so a failing AI optimization is invisible in the logs. This
 * probe surfaces the real error without a full publish cycle.
 *
 * Usage:
 *   /Applications/MAMP/bin/php/php8.4.17/bin/php \
 *     docs_factory/utilities/composition_harmonize_probe.php <assn_id> <doc_folder> [run_id] [max_windows]
 *
 * Omit run_id to probe the most recent run that still has its entries ledger.
 * max_windows defaults to 1 to keep diagnostic AI calls cheap.
 * Note: this makes real AI calls for flagged windows.
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../src/CompositionLedger.php';
require_once __DIR__ . '/../src/CompositionScreener.php';
require_once __DIR__ . '/../src/CompositionHarmonizer.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$assnId = $argv[1] ?? '';
$docFolder = $argv[2] ?? '';
$runId = $argv[3] ?? '';
$maxWindows = isset($argv[4]) ? max(1, (int)$argv[4]) : 1;

if ($assnId === '' || $docFolder === '') {
    fwrite(STDERR, "Usage: composition_harmonize_probe.php <assn_id> <doc_folder> [run_id] [max_windows]\n");
    exit(2);
}

$compositionDir = rtrim($path_userfiles, '/') . '/' . $assnId . '/documents/' . trim($docFolder, '/') . '/.composition';

// Only runs that still have an entries ledger can be replayed; the endpoint
// discards the ledger once a run substitutes cleanly.
if ($runId === '') {
    $stores = glob($compositionDir . '/entries_*.json') ?: [];
    if (empty($stores)) {
        fwrite(STDERR, "No replayable runs (entries_*.json) found in {$compositionDir}\n");
        exit(1);
    }
    usort($stores, static fn($a, $b) => filemtime($b) <=> filemtime($a));
    $runId = preg_replace('/^entries_|\.json$/', '', basename($stores[0]));
}

echo "Composition harmonization probe\n";
echo str_repeat('=', 60) . "\n";
echo "Run: {$runId}\n";
echo 'AI model: ' . $ai_model . ' (strategy: ' . $ai_model_strategy . ")\n";
echo 'AI key configured: ' . ($ai_api_key !== '' ? 'yes' : 'NO') . "\n\n";

$ledger = new HOAKit\CompositionLedger($assnId, $docFolder, $runId);
$store = $ledger->readStore();

if (!$ledger->isUsable() || empty($store)) {
    fwrite(STDERR, "Run {$runId} has no entries ledger to replay.\n");
    exit(1);
}

$prescan = is_file($ledger->prescanPath())
    ? json_decode((string)@file_get_contents($ledger->prescanPath()), true)
    : null;
if (!is_array($prescan)) {
    fwrite(STDERR, "Run {$runId} has no prescan artifact to replay.\n");
    exit(1);
}

$screener = new HOAKit\CompositionScreener($composition_tuning ?? []);
$windows = $screener->buildWindows((array)($prescan['occurrences'] ?? []));
$screening = $screener->screen($windows, $store);

$occurrenceByIndex = [];
foreach ((array)($prescan['occurrences'] ?? []) as $occ) {
    $idx = (int)($occ['occurrence_index'] ?? 0);
    if ($idx > 0) {
        $occurrenceByIndex[$idx] = $occ;
    }
}

$flagged = array_values(array_filter(
    (array)($screening['windows'] ?? []),
    static fn($w) => !empty($w['flagged'])
));

echo 'Flagged windows: ' . count($flagged) . "\n\n";

$harmonizer = new HOAKit\CompositionHarmonizer($composition_tuning ?? []);

foreach ($flagged as $position => $window) {
    if ($position >= $maxWindows) {
        break;
    }

    $windowId = (string)($window['window_id'] ?? '');
    $indexes = array_map('intval', (array)($window['occurrence_indexes'] ?? []));
    sort($indexes, SORT_NUMERIC);

    $entries = [];
    foreach ($indexes as $idx) {
        $occ = $occurrenceByIndex[$idx] ?? null;
        $entryKey = (string)($occ['entry_key'] ?? '');
        if ($entryKey === '' || empty($store[$entryKey]['content'])) {
            continue;
        }
        $entries[] = [
            'occurrence_index' => $idx,
            'topic_key' => (string)($occ['topic_key'] ?? ''),
            'entry_key' => $entryKey,
            'content' => (string)$store[$entryKey]['content'],
        ];
    }

    $chars = array_sum(array_map(static fn($e) => strlen($e['content']), $entries));
    echo "--- {$windowId} — " . implode(' + ', (array)($window['topic_keys'] ?? [])) . "\n";
    echo '    entries: ' . count($entries) . ", chars: {$chars}\n";

    if (count($entries) < 2) {
        echo "    SKIP: fewer than two resolvable entries\n\n";
        continue;
    }

    $started = microtime(true);
    try {
        $result = $harmonizer->harmonizeWindowWithRecovery($entries, (string)($prescan['jurisdiction_key'] ?? ''));
        $elapsed = round(microtime(true) - $started, 1);

        if (!empty($result['ok'])) {
            echo "    OK in {$elapsed}s — rewritten entries: " . count((array)($result['entries'] ?? []));
            echo (!empty($result['recovery_strategy']) ? " (recovery: {$result['recovery_strategy']})" : '') . "\n\n";
        } else {
            echo "    FAILED in {$elapsed}s — " . (string)($result['error'] ?? 'unknown') . "\n\n";
        }
    } catch (\Throwable $e) {
        $elapsed = round(microtime(true) - $started, 1);
        echo "    EXCEPTION in {$elapsed}s\n";
        echo '    ' . get_class($e) . ': ' . $e->getMessage() . "\n";
        echo '    at ' . $e->getFile() . ':' . $e->getLine() . "\n\n";
        echo $e->getTraceAsString() . "\n";
        exit(1);
    }
}

echo "Probe complete.\n";
