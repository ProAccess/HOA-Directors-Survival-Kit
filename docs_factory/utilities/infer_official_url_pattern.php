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
 */

require_once __DIR__ . '/legal_maint.php';

$apply = false;
$only = [];
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--apply') $apply = true;
    elseif (str_starts_with($arg, '--jurisdictions=')) {
        $only = array_values(array_filter(array_map('trim', explode(',', substr($arg, 16)))));
    }
}

$layer = 'system';
$base = systemBase();
$timeout = sourceValidationPolicy()['fetch_timeout_secs'];
$existingPatterns = loadSourceInferredUrlPatterns();
$handBuilt = sourceOfficialUrlBuilders();

$keys = $only;
if (empty($keys)) {
    foreach (glob($base . '/jurisdictions/*/*/rules.json') ?: [] as $path) {
        $key = dirname(substr($path, strlen($base . '/jurisdictions/')));
        if (!in_array($key, ['global/default', 'us/default'], true)) $keys[] = $key;
    }
    sort($keys);
}

$learned = 0;
$needed = 0;

foreach ($keys as $jKey) {
    $rules = loadRulesJson($jKey, $layer);
    $sources = (array)($rules['sources'] ?? []);
    if (empty($sources)) continue;

    // Gated jurisdictions are on a mirror because their official host cannot be verified.
    // Reporting them as "needing a pattern" every run would be a standing chore for a
    // decision already made.
    if (jurisdictionAuthorityPreference($jKey, $rules) === 'secondary_only') continue;

    $mirrors = [];
    $officialPairs = [];
    foreach ($sources as $i => $source) {
        if (!is_array($source)) continue;
        $citation = trim((string)($source['citation'] ?? ''));
        $urls = array_values(array_filter(array_map('trim', explode('|', (string)($source['url'] ?? '')))));
        if ($citation === '' || empty($urls)) continue;

        $official = '';
        foreach ($urls as $url) {
            if (sourceDiscoveryIsLikelyOfficialHost((string)(parse_url($url, PHP_URL_HOST) ?: ''))) {
                $official = $url;
                break;
            }
        }
        if ($official !== '') $officialPairs[$i] = ['citation' => $citation, 'url' => $official];
        else $mirrors[$i] = $citation;
    }

    if (empty($mirrors)) continue;
    if (isset($handBuilt[$jKey])) continue;

    $needed++;
    printf("\n%s — %d source(s) with no official URL, no pattern on file\n", $jKey, count($mirrors));

    if (isset($existingPatterns[$jKey])) {
        printf("  pattern already inferred: %s\n", (string)$existingPatterns[$jKey]['template']);
        continue;
    }
    if (count($officialPairs) < 3) {
        // Two examples can agree by coincidence; that is not a pattern, it is a pair.
        printf("  cannot infer: only %d official link(s) on file. Needs research — see jurisdiction_recon.php\n", count($officialPairs));
        continue;
    }

    // Hold one pair out of the inference so the check is against a link the template has
    // never seen. Validating on an input is how a learner grades its own homework.
    $heldOutIndex = array_key_last($officialPairs);
    $heldOut = $officialPairs[$heldOutIndex];
    $training = $officialPairs;
    unset($training[$heldOutIndex]);

    $inferred = sourceInferUrlTemplateFromPairs(array_values($training));
    if ($inferred['template'] === '') {
        printf("  cannot infer: no consistent pattern across %d official link(s)\n", count($training));
        continue;
    }

    printf("  template : %s\n", $inferred['template']);
    printf("  support  : %d of %d official link(s)\n", $inferred['support'], count($training));

    $rebuilt = sourceRenderOfficialUrlTemplate($inferred['template'], $heldOut['citation']);
    if ($rebuilt === '') {
        printf("  REJECTED: template could not be filled for the held-out citation\n");
        continue;
    }

    $check = verifyCandidateContainsSection($rebuilt, $heldOut['citation'], $timeout);
    if (empty($check['contains'])) {
        printf("  REJECTED: held-out check failed (%s)\n    %s\n", substr((string)$check['reason'], 0, 60), $rebuilt);
        continue;
    }

    printf("  VERIFIED against held-out %s -> %s\n", $heldOut['citation'], $rebuilt);
    $learned++;

    if (!$apply) continue;

    $existingPatterns[$jKey] = [
        'template' => $inferred['template'],
        'support' => $inferred['support'],
        'inferred_at' => date('c'),
        'method' => 'inferred_from_stored_official_urls',
        'human_confirmed' => false,
        'verified_against' => [
            'source_index' => $heldOutIndex,
            'citation' => $heldOut['citation'],
            'url' => $rebuilt,
        ],
    ];
    saveSourceInferredUrlPatterns($existingPatterns);
    appendAuditLog('inferOfficialUrlPattern', [
        'jurisdiction' => $jKey,
        'template' => $inferred['template'],
        'support' => $inferred['support'],
    ]);
}

printf(
    "\n%s: %d pattern(s) learned | %d jurisdiction(s) needing one\n",
    $apply ? 'Recorded' : 'Would record (dry run - pass --apply to write)',
    $learned,
    $needed
);
if ($learned > 0) {
    printf("Follow with: php docs_factory/utilities/repoint_to_official.php%s\n", $apply ? ' --apply' : '');
}
