<?php

declare(strict_types=1);

/**
 * Batch worker for retrieval-grounded source discovery.
 *
 * Purpose:
 *   Runs a durable, resumable discovery sweep outside the web request cycle. Several
 *   workers can run against the same job at once; each claims one jurisdiction/topic
 *   pair at a time under a lock, so no pair is ever worked twice concurrently.
 *
 * Interrupting and resuming:
 *   Ctrl-C (or any crash, outage, or reboot) is safe. Results are written to
 *   rules.json as each item finishes, so at most the single in-flight item is lost —
 *   and even that is reclaimed automatically once its lease expires. Resume with the
 *   same --run id and it continues where it stopped.
 *
 * Usage:
 *   Start a new sweep (prints the run id):
 *     php discovery_worker.php --start --jurisdictions=us/nv,us/or --topics=all
 *     php discovery_worker.php --start --jurisdictions=all --topics=all --workers=4
 *
 *   Resume, or add capacity to a run already going:
 *     php discovery_worker.php --run=20260910_153000_ab12cd34
 *     php discovery_worker.php --run=<id> --workers=4
 *
 *   Inspect, pause, resume, cancel:
 *     php discovery_worker.php --status[=<id>]
 *     php discovery_worker.php --pause=<id>
 *     php discovery_worker.php --resume=<id>
 *     php discovery_worker.php --cancel=<id>
 *
 *   Requeue items that failed for transient reasons (timeouts), then work them:
 *     php discovery_worker.php --retry=<id>
 *
 * Costs real money: one web search call per jurisdiction/topic pair.
 */

require_once __DIR__ . '/discovery_batch.php';
// Not reachable through discovery_batch.php, and a qualified item needs declaredRegimes().
require_once __DIR__ . '/regime_registry.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This utility runs from the command line only.\n");
}

$opt = ['start' => false, 'run' => '', 'jurisdictions' => '', 'topics' => '', 'workers' => 1, 'layer' => 'system', 'retry' => false];
$command = '';
$commandArg = '';

foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--start') {
        $opt['start'] = true;
    } elseif (str_starts_with($arg, '--run=')) {
        $opt['run'] = trim(substr($arg, 6));
    } elseif (str_starts_with($arg, '--jurisdictions=')) {
        $opt['jurisdictions'] = trim(substr($arg, 16));
    } elseif (str_starts_with($arg, '--topics=')) {
        $opt['topics'] = trim(substr($arg, 9));
    } elseif (str_starts_with($arg, '--workers=')) {
        $opt['workers'] = max(1, min(10, (int)substr($arg, 10)));
    } elseif (str_starts_with($arg, '--layer=')) {
        $opt['layer'] = trim(substr($arg, 8)) === 'author' ? 'author' : 'system';
    } elseif ($arg === '--status' || str_starts_with($arg, '--status=')) {
        $command = 'status';
        $commandArg = str_contains($arg, '=') ? trim(substr($arg, 9)) : '';
    } elseif (str_starts_with($arg, '--pause=')) {
        $command = 'pause';
        $commandArg = trim(substr($arg, 8));
    } elseif (str_starts_with($arg, '--resume=')) {
        $command = 'resume';
        $commandArg = trim(substr($arg, 9));
    } elseif (str_starts_with($arg, '--cancel=')) {
        $command = 'cancel';
        $commandArg = trim(substr($arg, 9));
    } elseif (str_starts_with($arg, '--retry=')) {
        $opt['retry'] = true;
        $opt['run'] = trim(substr($arg, 8));
    } else {
        fwrite(STDERR, "Unknown option: {$arg}\n");
        exit(2);
    }
}

function printRunProgress(array $p): void
{
    if (empty($p)) {
        echo "  (run not found)\n";
        return;
    }
    printf("  %s  [%s]  %d%%  %s\n", $p['run_id'], $p['status'], $p['percent'], $p['position']);
    printf(
        "     cost:     %s so far (%d searches)%s\n",
        $p['approx_cost'],
        $p['web_searches'],
        $p['approx_cost_projected'] !== '' ? '; ' . $p['approx_cost_projected'] . ' projected for the full run' : ''
    );
    printf(
        "     time:     %s elapsed%s\n",
        $p['elapsed'],
        ($p['avg_item_secs'] ?? 0) > 0 ? '; ' . $p['avg_item_secs'] . 's average per item' : ''
    );
    if (!empty($p['reason_codes'])) {
        $parts = [];
        foreach ($p['reason_codes'] as $code => $n) $parts[] = "{$code}={$n}";
        echo "     outcomes: " . implode('  ', $parts) . "\n";
    }
    if (!empty($p['authority_tiers'])) {
        $parts = [];
        foreach ($p['authority_tiers'] as $tier => $n) $parts[] = "{$tier}={$n}";
        echo "     sources:  " . implode('  ', $parts) . "\n";
    }
    foreach ($p['in_flight'] as $item) {
        echo "     working:  {$item['jurisdiction']}  {$item['topic_key']}  ({$item['worker']})\n";
    }
}

if ($command === 'status') {
    if ($commandArg !== '') {
        printRunProgress(discoveryRunProgress($commandArg));
    } else {
        $runs = listDiscoveryRuns();
        if (empty($runs)) {
            echo "No discovery runs recorded yet.\n";
        }
        foreach ($runs as $run) printRunProgress($run);
    }
    exit(0);
}

if (in_array($command, ['pause', 'resume', 'cancel'], true)) {
    $target = ['pause' => 'paused', 'resume' => 'running', 'cancel' => 'canceled'][$command];
    if (!setDiscoveryRunStatus($commandArg, $target)) {
        fwrite(STDERR, "Could not set run {$commandArg} to {$target}.\n");
        exit(1);
    }
    echo "Run {$commandArg} is now {$target}.\n";
    if ($command === 'pause') {
        echo "Workers will stop after finishing the item each is on. Nothing is lost.\n";
    }
    exit(0);
}

// --- Start a new run -------------------------------------------------------
$runId = $opt['run'];

if ($opt['start']) {
    if ($opt['jurisdictions'] === '' || $opt['topics'] === '') {
        fwrite(STDERR, "--start requires --jurisdictions and --topics (use 'all' for everything).\n");
        exit(2);
    }

    $allTopics = sourceDiscoveryTopicDefinitions([]);
    $topicKeys = strtolower($opt['topics']) === 'all'
        ? array_map(static fn(array $t): string => (string)$t['topic_key'], $allTopics)
        : array_values(array_filter(array_map('trim', explode(',', $opt['topics']))));

    if (strtolower($opt['jurisdictions']) === 'all') {
        $jurisdictionKeys = [];
        foreach (glob(systemBase() . '/jurisdictions/*/*/rules.json') ?: [] as $path) {
            $dir = dirname($path);
            $jurisdictionKeys[] = basename(dirname($dir)) . '/' . basename($dir);
        }
        sort($jurisdictionKeys);
    } else {
        $jurisdictionKeys = array_values(array_filter(array_map('trim', explode(',', $opt['jurisdictions']))));
    }

    if (empty($jurisdictionKeys) || empty($topicKeys)) {
        fwrite(STDERR, "Nothing to do: no jurisdictions or no topics resolved.\n");
        exit(2);
    }

    $runId = createDiscoveryRun($jurisdictionKeys, $topicKeys, $opt['layer']);
    if ($runId === '') {
        fwrite(STDERR, "Unable to create the run.\n");
        exit(1);
    }

    $total = count($jurisdictionKeys) * count($topicKeys);
    echo "Created run {$runId}: " . count($jurisdictionKeys) . " jurisdictions x "
        . count($topicKeys) . " topics = {$total} items.\n";
    echo "Resume at any time with:  php " . basename(__FILE__) . " --run={$runId}\n\n";
}

if ($runId === '') {
    fwrite(STDERR, "Specify --run=<id>, or --start to create a run. Use --status to list runs.\n");
    exit(2);
}

$state = readDiscoveryRunState($runId);
if (empty($state)) {
    fwrite(STDERR, "Run {$runId} not found.\n");
    exit(1);
}

if ($opt['retry']) {
    $requeued = retryDiscoveryRunFailures($runId);
    echo "Requeued {$requeued} item(s) that failed for transient reasons.\n";
    if ($requeued === 0) {
        exit(0);
    }
    $state = readDiscoveryRunState($runId);
}

// An interrupted predecessor left claimed-but-unfinished items behind; return them to
// the pool before doing anything else so a resume actually resumes them.
$recovered = recoverStaleDiscoveryItems($runId);
if ($recovered > 0) {
    echo "Recovered {$recovered} item(s) left unfinished by an interrupted run.\n";
}

if ((string)$state['status'] === 'paused') {
    echo "Run {$runId} is paused. Resume it with --resume={$runId}.\n";
    exit(0);
}

// --- Fan out ---------------------------------------------------------------
if ($opt['workers'] > 1) {
    $children = [];
    for ($i = 1; $i <= $opt['workers']; $i++) {
        $pid = pcntl_fork();
        if ($pid === -1) {
            fwrite(STDERR, "Unable to start worker {$i}.\n");
            break;
        }
        if ($pid === 0) {
            $opt['workers'] = 1; // Child does the actual work below.
            break;
        }
        $children[] = $pid;
    }
    if (!empty($children) && ($pid ?? 0) > 0) {
        echo "Started " . count($children) . " workers on run {$runId}.\n";
        foreach ($children as $child) pcntl_waitpid($child, $childStatus);
        printRunProgress(discoveryRunProgress($runId));
        exit(0);
    }
}

$workerId = gethostname() . ':' . getmypid();
$layer = (string)$state['layer'];
$topicCache = [];

global $ai_discovery_model;
$client = makeConfiguredAiClient((string)$ai_discovery_model, (int)sourceDiscoveryPolicy()['web_search_timeout_secs']);
if (!$client->isConfigured()) {
    fwrite(STDERR, "AI client is not configured (missing API key or model).\n");
    exit(1);
}

// Ctrl-C finishes the current item rather than abandoning it mid-write.
$stopRequested = false;
if (function_exists('pcntl_signal')) {
    pcntl_async_signals(true);
    $handler = static function () use (&$stopRequested): void {
        $stopRequested = true;
        echo "\nStopping after the current item. Progress is saved; resume with the same run id.\n";
    };
    pcntl_signal(SIGINT, $handler);
    pcntl_signal(SIGTERM, $handler);
}

echo "[{$workerId}] working run {$runId}\n";

while (!$stopRequested) {
    $item = claimNextDiscoveryItem($runId, $workerId);
    if ($item === null) break;

    $jKey = (string)$item['jurisdiction'];
    $topicKey = (string)$item['topic_key'];

    if (!isset($topicCache[$topicKey])) {
        $definitions = sourceDiscoveryTopicDefinitions([$topicKey]);
        $topicCache[$topicKey] = $definitions[0] ?? null;
    }
    $topic = $topicCache[$topicKey];

    $progress = discoveryRunProgress($runId);
    printf("[%s] %s  %-38s%s  (%d%% — %s — %s)\n", $workerId, $jKey, $topicKey, ($item['regime'] ?? '') !== '' ? '  [' . $item['regime'] . ']' : '', $progress['percent'], $progress['position'], $progress['approx_cost']);

    if ($topic === null) {
        completeDiscoveryItem($runId, (int)$item['index'], [
            'reason_code' => 'unknown_topic',
            'reasons' => ['Topic key is not present in the manifest.'],
        ]);
        continue;
    }

    $rules = loadRulesJson($jKey, $layer);
    $jurisdiction = ['key' => $jKey, 'label' => (string)($rules['jurisdiction_label'] ?? $jKey)];

    // Absent on unqualified work, which is every item until the queue builder starts
    // enqueueing one item per declared regime for parallel jurisdictions.
    $regime = [];
    $regimeKey = trim((string)($item['regime'] ?? ''));
    if ($regimeKey !== '') {
        foreach (declaredRegimes($jKey) as $declared) {
            if ((string)($declared['key'] ?? '') === $regimeKey) {
                $regime = $declared;
                break;
            }
        }
    }

    try {
        $outcome = discoverSourceForTopic($client, $jurisdiction, $topic, $jKey, $layer, $rules, $regime);
    } catch (Throwable $e) {
        // Left unclaimed rather than marked done, so the lease expiry hands it to a
        // later worker instead of silently dropping the pair from the sweep.
        fwrite(STDERR, "  error: " . $e->getMessage() . "\n");
        continue;
    }

    recordTopicDiscoveryStatus($jKey, $layer, $topicKey, $outcome, $regimeKey);
    // Falls back to the requested id only when the provider reported nothing.
    if (trim((string)($outcome['model'] ?? '')) === '') {
        $outcome['model'] = (string)$ai_discovery_model;
    }
    completeDiscoveryItem($runId, (int)$item['index'], $outcome);

    $label = (string)$outcome['reason_code'];
    if ($label === 'admitted') {
        $label .= ' (' . (string)($outcome['authority_tier'] ?? '') . '): ' . (string)$outcome['citation'];
    }
    echo "     -> {$label}\n";
}

$final = discoveryRunProgress($runId);
echo "\n[{$workerId}] stopped.\n";
printRunProgress($final);
if (($final['counts']['pending'] ?? 0) > 0) {
    echo "\nResume with:  php " . basename(__FILE__) . " --run={$runId}\n";
}

exit(0);
