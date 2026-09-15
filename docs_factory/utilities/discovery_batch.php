<?php

declare(strict_types=1);

/**
 * Durable, resumable batch runs for source discovery.
 *
 * WHY THIS EXISTS
 *   A full sweep is thousands of jurisdiction/topic pairs at roughly a minute or two
 *   each — far longer than any HTTP request, laptop lid, or home internet connection
 *   can be trusted to survive. This turns a run into a durable job whose unit of work
 *   is ONE jurisdiction/topic pair, so an interruption of any kind costs at most the
 *   single item that was in flight.
 *
 * WHY NO WORK IS LOST
 *   Results are already durable before this layer sees them: an admitted source is
 *   written to rules.json, and every non-admitted outcome is written to topic_status,
 *   at the moment it happens. This store only records WHICH pairs are finished, so a
 *   resume knows where to pick up. Re-running an item is harmless — sources merge by
 *   identity and topic status overwrites — so an item interrupted mid-flight can
 *   simply be retried.
 *
 * HOW CRASHES ARE DETECTED
 *   A worker claims an item under an exclusive lock and stamps a lease on it. A worker
 *   that dies (crash, power loss, dropped connection, closed laptop) never clears its
 *   lease, so the item stays 'in_progress' with an expiry in the past. Any later worker
 *   — or a plain resume — reclaims expired leases automatically. Nothing needs to know
 *   *why* the worker vanished, which is what makes this robust to causes we did not
 *   anticipate.
 */

require_once __DIR__ . '/legal_maint.php';
// Not reachable through legal_maint.php, which loads it lazily inside a qualified run only.
require_once __DIR__ . '/regime_registry.php';

const DISCOVERY_ITEM_LEASE_SECS = 900;   // Generous: one item can legitimately take minutes.
const DISCOVERY_MAX_ATTEMPTS = 3;        // Stops a poison item from being retried forever.

function discoveryRunsDir(): string
{
    $base = systemBase();
    if ($base === '') return '';
    $dir = $base . '/cache/discovery_runs';
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) return '';
    return $dir;
}

function discoveryRunDir(string $runId): string
{
    $runId = preg_replace('/[^a-z0-9_\-]/i', '', $runId);
    $base = discoveryRunsDir();
    return ($base === '' || $runId === '') ? '' : $base . '/' . $runId;
}

/**
 * Runs every mutation of the run state under an exclusive lock, so concurrent workers
 * cannot claim the same item or interleave writes.
 */
function withDiscoveryRunLock(string $runId, callable $fn)
{
    $dir = discoveryRunDir($runId);
    if ($dir === '' || !is_dir($dir)) return null;

    $lockPath = $dir . '/run.lock';
    $lock = @fopen($lockPath, 'c');
    if ($lock === false) return null;

    try {
        if (!flock($lock, LOCK_EX)) return null;

        $statePath = $dir . '/state.json';
        $state = is_file($statePath)
            ? json_decode((string)@file_get_contents($statePath), true)
            : null;
        if (!is_array($state)) return null;

        $result = $fn($state);

        // Written via a temp file + rename so a crash mid-write cannot leave the run
        // state truncated, which would strand every remaining item.
        $tmp = $statePath . '.tmp';
        if (@file_put_contents($tmp, json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) !== false) {
            @rename($tmp, $statePath);
        }

        flock($lock, LOCK_UN);
        return $result;
    } finally {
        fclose($lock);
    }
}

function readDiscoveryRunState(string $runId): array
{
    $dir = discoveryRunDir($runId);
    if ($dir === '') return [];
    $state = json_decode((string)@file_get_contents($dir . '/state.json'), true);
    return is_array($state) ? $state : [];
}

/**
 * Creates a run covering the cross product of jurisdictions and topics.
 *
 * A ratified jurisdiction declaring more than one act gets one item per act, because a single
 * unqualified search in a parallel-regime state returns whichever act the model favours and
 * records nothing to say the others were never considered — measured on us/or, the
 * unqualified leg returned ORS ch. 94 for 3 topics of 3. This multiplies that jurisdiction's
 * item count by its regime count, which is visible in the run's progress and cost estimate.
 *
 * Returns the run id, or '' on failure.
 */
function createDiscoveryRun(array $jurisdictionKeys, array $topicKeys, string $layer, array $options = []): string
{
    $runId = date('Ymd_His') . '_' . substr(bin2hex(random_bytes(4)), 0, 8);
    $dir = discoveryRunDir($runId);
    if ($dir === '' || (!is_dir($dir) && !@mkdir($dir, 0775, true))) return '';

    $items = [];
    foreach ($jurisdictionKeys as $jKey) {
        foreach ($topicKeys as $topicKey) {
            foreach (discoveryRegimePasses((string)$jKey) as $regime) {
                $items[] = [
                    'jurisdiction' => (string)$jKey,
                    'topic_key' => (string)$topicKey,
                    'regime' => (string)($regime['key'] ?? ''),
                    'status' => 'pending',
                    'attempts' => 0,
                    'lease_until' => 0,
                    'worker' => '',
                    'reason_code' => '',
                    'detail' => '',
                    'started_at' => '',
                    'finished_at' => '',
                    'duration_secs' => 0,
                ];
            }
        }
    }

    $state = [
        'run_id' => $runId,
        'created_at' => date('c'),
        'updated_at' => date('c'),
        'status' => 'running',
        'layer' => $layer === 'author' ? 'author' : 'system',
        'label' => (string)($options['label'] ?? ''),
        'jurisdiction_count' => count($jurisdictionKeys),
        'topic_count' => count($topicKeys),
        'items' => $items,
    ];

    if (@file_put_contents(
        $dir . '/state.json',
        json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
    ) === false) {
        return '';
    }

    return $runId;
}

/**
 * Returns items that failed for transient reasons to the pending pool.
 *
 * A network timeout produces no searches and no tokens, so it says nothing about
 * whether authority exists — leaving it recorded as a result would understate
 * coverage. Genuine outcomes (no_authority_found, no_verifiable_page) are left
 * alone; only transport-level failures are eligible.
 *
 * @return int Number of items requeued.
 */
function retryDiscoveryRunFailures(string $runId, array $reasonCodes = ['search_failed', 'abandoned']): int
{
    return (int)withDiscoveryRunLock($runId, static function (array &$state) use ($reasonCodes): int {
        $requeued = 0;
        foreach ($state['items'] as $index => $item) {
            if (!in_array((string)($item['reason_code'] ?? ''), $reasonCodes, true)) continue;

            $state['items'][$index]['status'] = 'pending';
            $state['items'][$index]['attempts'] = 0;
            $state['items'][$index]['lease_until'] = 0;
            $state['items'][$index]['worker'] = '';
            $state['items'][$index]['reason_code'] = '';
            $state['items'][$index]['detail'] = '';
            $state['items'][$index]['started_at'] = '';
            $state['items'][$index]['finished_at'] = '';
            $state['items'][$index]['duration_secs'] = 0;
            $requeued++;
        }
        if ($requeued > 0 && (string)($state['status'] ?? '') === 'completed') {
            $state['status'] = 'running';
        }
        $state['updated_at'] = date('c');
        return $requeued;
    });
}

/**
 * Returns expired-lease items to the pending pool.
 *
 * This is the entire crash-recovery mechanism: a worker that died left its lease
 * behind, and an expired lease is indistinguishable from — and handled identically to
 * — any other kind of interruption.
 *
 * @return int Number of items recovered.
 */
function recoverStaleDiscoveryItems(string $runId): int
{
    return (int)withDiscoveryRunLock($runId, static function (array &$state): int {
        $now = time();
        $recovered = 0;
        foreach ($state['items'] as $index => $item) {
            if (($item['status'] ?? '') !== 'in_progress') continue;
            if ((int)($item['lease_until'] ?? 0) > $now) continue;

            $state['items'][$index]['status'] = ((int)$item['attempts'] >= DISCOVERY_MAX_ATTEMPTS)
                ? 'failed'
                : 'pending';
            $state['items'][$index]['lease_until'] = 0;
            $state['items'][$index]['worker'] = '';
            if ($state['items'][$index]['status'] === 'failed') {
                $state['items'][$index]['reason_code'] = 'abandoned';
                $state['items'][$index]['detail'] = 'Interrupted repeatedly without completing.';
            }
            $recovered++;
        }
        $state['updated_at'] = date('c');
        return $recovered;
    });
}

/**
 * Claims the next pending item for this worker, or null when the run is finished,
 * paused, or every remaining item is already held by another live worker.
 */
function claimNextDiscoveryItem(string $runId, string $workerId): ?array
{
    return withDiscoveryRunLock($runId, static function (array &$state) use ($workerId): ?array {
        if (($state['status'] ?? '') !== 'running') return null;

        foreach ($state['items'] as $index => $item) {
            if (($item['status'] ?? '') !== 'pending') continue;

            $state['items'][$index]['status'] = 'in_progress';
            $state['items'][$index]['attempts'] = (int)$item['attempts'] + 1;
            $state['items'][$index]['lease_until'] = time() + DISCOVERY_ITEM_LEASE_SECS;
            $state['items'][$index]['worker'] = $workerId;
            $state['items'][$index]['started_at'] = date('c');
            $state['updated_at'] = date('c');

            return ['index' => $index] + $state['items'][$index];
        }

        return null;
    });
}

function completeDiscoveryItem(string $runId, int $index, array $outcome): void
{
    withDiscoveryRunLock($runId, static function (array &$state) use ($index, $outcome): void {
        if (!isset($state['items'][$index])) return;

        $state['items'][$index]['status'] = 'done';
        $state['items'][$index]['lease_until'] = 0;
        $state['items'][$index]['worker'] = '';
        $state['items'][$index]['reason_code'] = (string)($outcome['reason_code'] ?? '');
        $state['items'][$index]['authority_tier'] = (string)($outcome['authority_tier'] ?? '');
        $state['items'][$index]['citation'] = (string)($outcome['citation'] ?? '');
        $state['items'][$index]['detail'] = trim(implode(' ', array_map('strval', (array)($outcome['reasons'] ?? []))));
        $state['items'][$index]['input_tokens'] = (int)($outcome['input_tokens'] ?? 0);
        $state['items'][$index]['output_tokens'] = (int)($outcome['output_tokens'] ?? 0);
        // Stamped per item, not just per run: a resume can pick up a different
        // AI_DISCOVERY_MODEL, so only the item knows which model actually produced it.
        $state['items'][$index]['model'] = (string)($outcome['model'] ?? '');
        $state['items'][$index]['search_requests'] = (int)($outcome['search_requests'] ?? 0);
        $state['items'][$index]['search_queries'] = array_values(array_map('strval', (array)($outcome['search_queries'] ?? [])));
        $state['items'][$index]['legs'] = (int)($outcome['legs'] ?? 0);
        $state['items'][$index]['finished_at'] = date('c');
        $startedAt = (string)($state['items'][$index]['started_at'] ?? '');
        $state['items'][$index]['duration_secs'] = $startedAt !== ''
            ? max(0, time() - (int)strtotime($startedAt))
            : 0;
        $state['updated_at'] = date('c');

        foreach ($state['items'] as $item) {
            if (in_array($item['status'] ?? '', ['pending', 'in_progress'], true)) return;
        }
        $state['status'] = 'completed';
    });
}

/** Pause and resume are cooperative: workers stop claiming, in-flight items finish. */
function setDiscoveryRunStatus(string $runId, string $status): bool
{
    if (!in_array($status, ['running', 'paused', 'canceled'], true)) return false;

    return (bool)withDiscoveryRunLock($runId, static function (array &$state) use ($status): bool {
        $state['status'] = $status;
        $state['updated_at'] = date('c');
        return true;
    });
}

/**
 * Aggregate progress across every worker, including a human-readable position and the
 * pacing explanation, so a paused or slow run never looks like a hung one.
 */
function discoveryRunProgress(string $runId): array
{
    $state = readDiscoveryRunState($runId);
    if (empty($state)) return [];

    $counts = ['pending' => 0, 'in_progress' => 0, 'done' => 0, 'failed' => 0];
    $reasons = [];
    $tiers = [];
    $current = [];
    // Bucketed per model: a resumed run can span models, whose rates differ by an
    // order of magnitude, so one pooled total would misreport the spend.
    $usageByModel = [];
    $searches = 0;
    $workSecs = 0;
    foreach ($state['items'] as $item) {
        $status = (string)($item['status'] ?? 'pending');
        $counts[$status] = ($counts[$status] ?? 0) + 1;

        $model = (string)($item['model'] ?? '');
        if (!isset($usageByModel[$model])) $usageByModel[$model] = ['input' => 0, 'output' => 0, 'searches' => 0];
        $usageByModel[$model]['input'] += (int)($item['input_tokens'] ?? 0);
        $usageByModel[$model]['output'] += (int)($item['output_tokens'] ?? 0);
        $usageByModel[$model]['searches'] += (int)($item['search_requests'] ?? 0);
        $searches += (int)($item['search_requests'] ?? 0);
        $workSecs += (int)($item['duration_secs'] ?? 0);

        if ($status === 'done') {
            $code = (string)($item['reason_code'] ?? '');
            if ($code !== '') $reasons[$code] = ($reasons[$code] ?? 0) + 1;
            $tier = (string)($item['authority_tier'] ?? '');
            if ($tier !== '') $tiers[$tier] = ($tiers[$tier] ?? 0) + 1;
        } elseif ($status === 'in_progress') {
            $current[] = [
                'jurisdiction' => (string)$item['jurisdiction'],
                'topic_key' => (string)$item['topic_key'],
                'worker' => (string)$item['worker'],
            ];
        }
    }

    $total = count($state['items']);
    $finished = $counts['done'] + $counts['failed'];
    $spend = 0.0;
    foreach ($usageByModel as $model => $usage) {
        $spend += estimateAiSpendUsd($usage['input'], $usage['output'], $usage['searches'], (string)$model);
    }
    // Cost per finished item is the only sound basis for projecting the remainder;
    // topics vary widely in how many searches they need.
    $projected = $finished > 0 ? ($spend / $finished) * $total : 0.0;
    // Wall clock spans pauses and idle time; summed item durations measure actual work.
    $wallSecs = max(0, (int)strtotime((string)$state['updated_at']) - (int)strtotime((string)$state['created_at']));

    return [
        'run_id' => (string)$state['run_id'],
        'status' => (string)$state['status'],
        'total' => $total,
        'finished' => $finished,
        'counts' => $counts,
        'reason_codes' => $reasons,
        'authority_tiers' => $tiers,
        'in_flight' => $current,
        'percent' => $total > 0 ? (int)round(($finished / $total) * 100) : 0,
        'position' => $finished . ' done, ' . $counts['in_progress'] . ' running, '
            . max(0, $total - $finished - $counts['in_progress']) . ' queued (of ' . $total . ')',
        'web_searches' => $searches,
        'elapsed_secs' => $wallSecs,
        'work_secs' => $workSecs,
        'avg_item_secs' => $finished > 0 ? (int)round($workSecs / $finished) : 0,
        'elapsed' => formatDuration($wallSecs),
        'approx_cost' => formatApproxSpend($spend),
        'approx_cost_projected' => $finished > 0 ? formatApproxSpend($projected) : '',
        'approx_cost_note' => 'Approximate, estimated from usage at operator-maintained rates. Not a bill.',
        'pacing_note' => 'Requests to each government website are deliberately spaced out so this search does not slow the site down for anyone else. This makes the run take longer on purpose.',
        'updated_at' => (string)$state['updated_at'],
    ];
}

/** Most recent runs first, for a resume picker. */
function listDiscoveryRuns(int $limit = 20): array
{
    $dir = discoveryRunsDir();
    if ($dir === '') return [];

    $runs = [];
    foreach (glob($dir . '/*/state.json') ?: [] as $path) {
        $progress = discoveryRunProgress(basename(dirname($path)));
        if (!empty($progress)) $runs[] = $progress;
    }
    usort($runs, static fn(array $a, array $b): int => strcmp($b['updated_at'], $a['updated_at']));

    return array_slice($runs, 0, max(1, $limit));
}
