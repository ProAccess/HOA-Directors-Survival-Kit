<?php

/**
 * Finds jurisdictions whose sources sit on third-party mirrors with no way to build the
 * official URL, and learns that pattern from the official links already on file.
 *
 * The need used to be invisible. repoint_to_official.php printed a "no official pattern"
 * count and nothing accumulated it, so a state could collect mirror-backed sources
 * indefinitely without anything saying so.
 *
 * The pattern rarely needs researching. A state normally gathers official links before it
 * picks up a stray mirror, so the answer is already in its own rules.json - California had 18
 * leginfo URLs beside the 7 mirrors the whole time. This reads those pairs, infers the
 * template, and PROVES it by building a URL for a source that was held out of the inference
 * and checking the page displays that section.
 *
 * A pattern is recorded as inferred, not human-confirmed, so the distinction survives. The
 * verification gates do the reading: a page that is a heading, a citation list or the wrong
 * section cannot pass them (Technical Guide 12.11-12.13).
 *
 * Dry run by default; writes nothing without --apply.
 *
 * Usage:
 *   php docs_factory/utilities/infer_official_url_pattern.php
 *   php docs_factory/utilities/infer_official_url_pattern.php --jurisdictions=us/tx
 *   php docs_factory/utilities/infer_official_url_pattern.php --apply
 *   php docs_factory/utilities/infer_official_url_pattern.php --ai [--apply]
 *   php docs_factory/utilities/infer_official_url_pattern.php --jurisdictions=us/fl --ai --apply --force
 *
 * Learning and proof live in url_pattern_learning.php, shared with the source search, which
 * runs the same step automatically. --ai allows one paid AI call per jurisdiction when the
 * free learner cannot produce a proven pattern; like the bootstrap, a dry run still spends.
 * --force repeats an attempt already recorded, for use after the learning itself changes.
 */

require_once __DIR__ . '/url_pattern_learning.php';

$apply = false;
$allowAi = false;
$force = false;
$only = [];
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--apply') $apply = true;
    elseif ($arg === '--ai') $allowAi = true;
    elseif ($arg === '--force') $force = true;
    elseif (str_starts_with($arg, '--jurisdictions=')) {
        $only = array_values(array_filter(array_map('trim', explode(',', substr($arg, 16)))));
    }
}

$layer = 'system';
$base = systemBase();

$keys = $only;
if (empty($keys)) {
    foreach (glob($base . '/jurisdictions/*/*/rules.json') ?: [] as $path) {
        $key = dirname(substr($path, strlen($base . '/jurisdictions/')));
        if (!in_array($key, ['global/default', 'us/default'], true)) $keys[] = $key;
    }
    sort($keys);
}

$client = null;
if ($allowAi) {
    global $ai_discovery_model;
    $client = makeConfiguredAiClient($ai_discovery_model ?? null, (int)sourceDiscoveryPolicy()['web_search_timeout_secs']);
    if (!$client->isConfigured()) {
        fwrite(STDERR, "--ai needs a configured AI service.\n");
        exit(1);
    }
}

$counts = [];
foreach ($keys as $jKey) {
    $rules = loadRulesJson($jKey, $layer);
    if (empty($rules['sources'])) continue;

    // The watcher: sources resting only on a mirror are invisible unless something says so.
    $mirrors = 0;
    foreach ((array)$rules['sources'] as $source) {
        $urls = array_filter(array_map('trim', explode('|', (string)($source['url'] ?? ''))));
        if ($urls && !array_filter($urls, static fn(string $u): bool => sourceDiscoveryIsLikelyOfficialHost((string)(parse_url($u, PHP_URL_HOST) ?: '')))) $mirrors++;
    }

    $r = urlPatternEnsure($client, $jKey, $layer, $apply, $allowAi, $force);
    $counts[$r['status']] = ($counts[$r['status']] ?? 0) + 1;
    printf("\n%s — %s%s\n  %s\n", $jKey, strtoupper($r['status']), $mirrors ? " ({$mirrors} source(s) on a mirror only)" : '', $r['detail']);
    if (!empty($r['entry']['template'])) printf("  template : %s\n", $r['entry']['template']);
    if (!empty($r['entry']['index_template'])) printf("  index    : %s\n", $r['entry']['index_template']);
}

ksort($counts);
printf("\n%s: %s\n", $apply ? 'Recorded' : 'Dry run, nothing written (pass --apply)', json_encode($counts));
if (!empty($counts['passed'])) {
    printf("Follow with: php docs_factory/utilities/repoint_to_official.php%s\n", $apply ? ' --apply' : '');
}
