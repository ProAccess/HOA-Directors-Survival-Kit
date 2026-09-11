<?php

/**
 * Head-to-head discovery comparison across models.
 *
 * Calls the production discoverSourceForTopic() directly with an injected client per
 * model, so the comparison exercises the real pipeline and its gates rather than a
 * parallel copy that can silently drift (try_source_search.php already keeps its own
 * candidate loop for tracing; a third copy here would be a third thing to keep in sync).
 *
 * discoverSourceForTopic() ADMITS accepted sources into rules.json as a side effect —
 * it is not a read-only probe. Without isolation the first model's admissions become
 * part of the corpus the next model sees, so this snapshots every target rules.json up
 * front, restores it before each model's leg, and restores once more at the end. Each
 * model therefore faces an identical starting state and a measurement run leaves the
 * real data as it found it.
 *
 * Usage:
 *   php docs_factory/utilities/compare_discovery_models.php \
 *     --models=claude-opus-5,claude-sonnet-5,claude-haiku-4-5-20251001 \
 *     --jurisdictions=us/wa,us/va,us/az,us/al \
 *     --topics=fiduciary/standard_of_care,fiduciary/due_diligence,reserves/study_requirement,meetings/notice_requirement,architectural/approval_authority \
 *     --out=docs_factory/gendocs/legal_packages/cache/model_comparison.json
 */

require_once __DIR__ . '/legal_maint.php';

$options = ['models' => '', 'jurisdictions' => '', 'topics' => '', 'out' => ''];
foreach (array_slice($argv, 1) as $arg) {
    foreach (array_keys($options) as $key) {
        if (str_starts_with($arg, "--$key=")) {
            $options[$key] = trim(substr($arg, strlen($key) + 3));
        }
    }
}

$models = array_values(array_filter(array_map('trim', explode(',', $options['models']))));
$jurisdictionKeys = array_values(array_filter(array_map('trim', explode(',', $options['jurisdictions']))));
$topicKeys = array_values(array_filter(array_map('trim', explode(',', $options['topics']))));
$outPath = $options['out'] !== '' ? $options['out'] : 'model_comparison.json';

if (!$models || !$jurisdictionKeys || !$topicKeys) {
    fwrite(STDERR, "--models, --jurisdictions and --topics are all required.\n");
    exit(1);
}

$policy = sourceDiscoveryPolicy();
$results = [];
$startedAll = microtime(true);
$total = count($models) * count($jurisdictionKeys) * count($topicKeys);
$done = 0;

$rulesPathFor = static function (string $jKey): string {
    return __DIR__ . '/../gendocs/legal_packages/jurisdictions/' . $jKey . '/rules.json';
};

$snapshotDir = sys_get_temp_dir() . '/lp_compare_' . date('Ymd_His');
mkdir($snapshotDir, 0775, true);
$snapshots = [];
foreach ($jurisdictionKeys as $jKey) {
    $path = $rulesPathFor($jKey);
    if (!is_file($path)) continue;
    $snap = $snapshotDir . '/' . str_replace('/', '_', $jKey) . '.json';
    copy($path, $snap);
    $snapshots[$jKey] = $snap;
}

$restoreBaseline = static function () use ($snapshots, $rulesPathFor): void {
    foreach ($snapshots as $jKey => $snap) {
        copy($snap, $rulesPathFor($jKey));
    }
};

// Leaves real data untouched even if the run dies midway.
register_shutdown_function($restoreBaseline);

fwrite(STDERR, sprintf("Snapshotted %d rules.json file(s) to %s\n", count($snapshots), $snapshotDir));
fwrite(STDERR, sprintf("Running %d combinations (%d models x %d jurisdictions x %d topics)\n\n", $total, count($models), count($jurisdictionKeys), count($topicKeys)));

foreach ($models as $model) {
    $restoreBaseline();
    $client = makeConfiguredAiClient($model, (int)$policy['web_search_timeout_secs']);

    foreach ($jurisdictionKeys as $jKey) {
        $rules = loadRulesJson($jKey, 'system');
        if (empty($rules)) {
            fwrite(STDERR, "  skip $jKey — no rules.json\n");
            continue;
        }
        $jurisdiction = ['key' => $jKey, 'label' => (string)($rules['jurisdiction_label'] ?? $jKey)];

        foreach ($topicKeys as $topicKey) {
            $topics = sourceDiscoveryTopicDefinitions([$topicKey]);
            if (empty($topics)) {
                fwrite(STDERR, "  skip $topicKey — not in manifest\n");
                continue;
            }

            $done++;
            $startedAt = microtime(true);
            $label = sprintf('[%d/%d] %-28s %-8s %-34s', $done, $total, $model, $jKey, $topicKey);
            fwrite(STDERR, $label . ' ... ');

            try {
                $r = discoverSourceForTopic($client, $jurisdiction, $topics[0], $jKey, 'system', $rules);
                $elapsed = round(microtime(true) - $startedAt, 1);
                $row = [
                    'model_requested' => $model,
                    'model_answered' => (string)($r['model'] ?? ''),
                    'jurisdiction' => $jKey,
                    'topic_key' => $topicKey,
                    'reason_code' => (string)($r['reason_code'] ?? ''),
                    'citation' => (string)($r['citation'] ?? ''),
                    'url' => (string)($r['url'] ?? ''),
                    'authority_tier' => (string)($r['authority_tier'] ?? ''),
                    'confidence' => $r['confidence'] ?? null,
                    'detail' => (string)($r['detail'] ?? ''),
                    'candidates_tried' => count((array)($r['candidates_tried'] ?? [])),
                    'search_requests' => (int)($r['search_requests'] ?? 0),
                    'input_tokens' => (int)($r['input_tokens'] ?? 0),
                    'output_tokens' => (int)($r['output_tokens'] ?? 0),
                    'elapsed_secs' => $elapsed,
                ];
                fwrite(STDERR, sprintf("%-18s %-42s %ss\n", $row['reason_code'], mb_substr($row['citation'], 0, 42), $elapsed));
            } catch (\Throwable $e) {
                $row = [
                    'model_requested' => $model,
                    'jurisdiction' => $jKey,
                    'topic_key' => $topicKey,
                    'reason_code' => 'error',
                    'detail' => mb_substr($e->getMessage(), 0, 200),
                    'elapsed_secs' => round(microtime(true) - $startedAt, 1),
                ];
                fwrite(STDERR, "ERROR: " . mb_substr($e->getMessage(), 0, 80) . "\n");
            }

            $results[] = $row;
            // Written after every item so a long run is never lost to a late failure.
            file_put_contents($outPath, json_encode([
                'generated_at' => date('c'),
                'models' => $models,
                'jurisdictions' => $jurisdictionKeys,
                'topics' => $topicKeys,
                'results' => $results,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        }
    }
}

fwrite(STDERR, sprintf("\nCompleted %d items in %s minutes -> %s\n", count($results), round((microtime(true) - $startedAll) / 60, 1), $outPath));
