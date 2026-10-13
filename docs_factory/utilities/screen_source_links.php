<?php

/**
 * Screens every recorded source page for one or more jurisdictions, from the command line.
 *
 * Screening costs nothing (no AI calls, just page fetches), so it is the cheapest way to
 * establish a known-health baseline before any paid discovery or model comparison. The
 * verdict logic is NOT reimplemented here — screenSourceLink() in legal_maint.php is the
 * single source of truth, shared with the checkSourceLinks HTTP action, so the CLI and
 * the admin UI cannot drift into disagreeing about the same page.
 *
 * A plain reachability check is not a substitute: every dead Colorado source returned
 * HTTP 200 while no longer displaying its cited section.
 *
 * Usage:
 *   php docs_factory/utilities/screen_source_links.php --jurisdictions=all
 *   php docs_factory/utilities/screen_source_links.php --jurisdictions=us/fl,us/az
 *   php docs_factory/utilities/screen_source_links.php --jurisdictions=all --dry-run
 *   php docs_factory/utilities/screen_source_links.php --jurisdictions=us/ut --prune
 *
 *   --dry-run  Report verdicts without writing rules.json.
 *   --prune    Delete every source that does not screen 'ok'. Off by default: a
 *              'blocked' verdict means the site refuses robots, not that the source is
 *              wrong, so pruning is a judgment call the operator has to make.
 *   --out      Write the full per-source report to this JSON path.
 *   --limit-usd=N  Spending limit for the AI excerpt reader's first reads (ai_excerpt.php). At the limit, screening goes
 *              on with the code's own excerpts and the remaining reads stay owed for the next run. Without it the
 *              reads are not capped. --dry-run never spends: the AI reader is off for it.
 */

require_once __DIR__ . '/legal_maint.php';

$options = ['jurisdictions' => '', 'out' => '', 'limit-usd' => ''];
$flags = ['dry-run' => false, 'prune' => false];
foreach (array_slice($argv, 1) as $arg) {
    foreach (array_keys($options) as $key) {
        if (str_starts_with($arg, "--$key=")) {
            $options[$key] = trim(substr($arg, strlen($key) + 3));
        }
    }
    foreach (array_keys($flags) as $flag) {
        if ($arg === "--$flag") $flags[$flag] = true;
    }
}

if ($options['jurisdictions'] === '') {
    fwrite(STDERR, "--jurisdictions is required (comma-separated keys, or 'all').\n");
    exit(1);
}

$systemBase = systemBase();
$rulesPathFor = static function (string $jKey) use ($systemBase): string {
    return $systemBase . '/jurisdictions/' . $jKey . '/rules.json';
};

if (strtolower($options['jurisdictions']) === 'all') {
    $jurisdictionKeys = [];
    foreach (glob($systemBase . '/jurisdictions/*/*/rules.json') as $path) {
        $rel = substr($path, strlen($systemBase . '/jurisdictions/'));
        $jurisdictionKeys[] = dirname($rel);
    }
    sort($jurisdictionKeys);
} else {
    $jurisdictionKeys = array_values(array_filter(array_map('trim', explode(',', $options['jurisdictions']))));
}

$timeout = max(5, (int)(sourceDiscoveryPolicy()['request_timeout_secs'] ?? 15));
$checkedAt = date('c');
// A dry run reports and writes nothing, so it must not pay for AI reads it would then throw away.
if ($flags['dry-run']) aiExcerptEnabled(false);
if ($options['limit-usd'] !== '') {
    $ledger = \HOAKit\AI\AiSpendLedger::open(max(0.0, (float)$options['limit-usd']), 'screen_source_links ' . $options['jurisdictions']);
    \HOAKit\AI\AiSpendLedger::useScope((string)$ledger['scope']);
}
$report = [];
$grandTotal = [];

foreach ($jurisdictionKeys as $jKey) {
    $path = $rulesPathFor($jKey);
    if (!is_file($path)) {
        fwrite(STDERR, "skip $jKey — no rules.json\n");
        continue;
    }

    // Read and write the raw file rather than going through loadRulesJsonFromBase(),
    // which rebuilds source records from a field whitelist and would drop anything not
    // on that list.
    $rules = json_decode(file_get_contents($path), true) ?? [];
    $sources = is_array($rules['sources'] ?? null) ? $rules['sources'] : [];
    if (empty($sources)) {
        fwrite(STDOUT, sprintf("%-8s no sources\n", $jKey));
        continue;
    }

    fwrite(STDOUT, sprintf("%-8s screening %d source(s)...\n", $jKey, count($sources)));

    $summary = [];
    $failures = [];
    foreach ($sources as $idx => $source) {
        if (!is_array($source)) continue;

        $verdict = screenSourceLink($source, $timeout);
        if (!$flags['dry-run']) {
            applySourceLinkVerdict($sources[$idx], $verdict, $checkedAt, $jKey, 'system');
        }

        $summary[$verdict['status']] = (int)($summary[$verdict['status']] ?? 0) + 1;
        $grandTotal[$verdict['status']] = (int)($grandTotal[$verdict['status']] ?? 0) + 1;

        if ($verdict['status'] !== 'ok') {
            $failures[] = $idx;
            fwrite(STDOUT, sprintf("           [%s] %s — %s\n", $verdict['status'], (string)($source['citation'] ?? '(no citation)'), $verdict['detail']));
        }

        $report[] = [
            'jurisdiction' => $jKey,
            'index' => $idx,
            'citation' => (string)($source['citation'] ?? ''),
            'status' => $verdict['status'],
            'detail' => $verdict['detail'],
            'url' => $verdict['url'],
        ];
    }

    if ($flags['prune'] && $failures) {
        foreach (array_reverse($failures) as $idx) {
            unset($sources[$idx]);
        }
        $sources = array_values($sources);
        fwrite(STDOUT, sprintf("           pruned %d failing source(s)\n", count($failures)));
    }

    if (!$flags['dry-run']) {
        $rules['sources'] = $sources;
        saveRulesJson($jKey, 'system', $rules);
    }

    ksort($summary);
    fwrite(STDOUT, sprintf("%-8s %s  (AI reader so far: $%.2f)\n\n", $jKey, json_encode($summary), \HOAKit\AI\AiSpendLedger::requestSpentUsd()));
}

ksort($grandTotal);
$okCount = (int)($grandTotal['ok'] ?? 0);
$total = array_sum($grandTotal);
fwrite(STDOUT, sprintf(
    "TOTAL %d source(s): %s — %d ok (%s)%s\n",
    $total,
    json_encode($grandTotal),
    $okCount,
    $total > 0 ? round($okCount / $total * 100) . '%' : '0%',
    $flags['dry-run'] ? ' [dry run, nothing written]' : ''
));

if ($options['out'] !== '') {
    file_put_contents($options['out'], json_encode([
        'checked_at' => $checkedAt,
        'totals' => $grandTotal,
        'results' => $report,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    fwrite(STDOUT, "Report written to {$options['out']}\n");
}
