<?php

/**
 * Repoints sources that rest on a third-party mirror onto the state's own publisher.
 *
 * Candidate ranking at discovery prefers official hosts, but it can only prefer a page the
 * web search returned; where it returned only a mirror, the mirror was admitted and verified
 * perfectly well. Measured 2026-09-21: 14 of 253 screening-'ok' sources carried no official
 * URL at all, 13 of them public.law mirrors whose official equivalents resolved first try.
 *
 * The mirror is KEPT as an alternate rather than discarded. Colorado is why: the state
 * publishes whole titles as PDF, so its official link is authoritative but far worse to read
 * than the mirror's section page, and a director clicking through deserves both.
 *
 * Runs the whole repair itself - repoint, re-screen, then rebaseline the sources it moved.
 * That last step is not optional bookkeeping: changing WHERE a passage is read from makes the
 * stored proof differ, which change detection would otherwise report as an amendment nobody
 * made. Same reasoning as rebaseline_after_fetcher_change.php, applied to exactly the sources
 * this run touched.
 *
 * Dry run by default; writes nothing without --apply.
 *
 * Usage:
 *   php docs_factory/utilities/repoint_to_official.php
 *   php docs_factory/utilities/repoint_to_official.php --jurisdictions=us/ca
 *   php docs_factory/utilities/repoint_to_official.php --jurisdictions=us/ca,us/co,us/nv --apply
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

$jurisdictions = $only ?: array_keys(sourceOfficialUrlBuilders());
$movedTotal = 0;
$skippedTotal = 0;
$unbuildableTotal = 0;

foreach ($jurisdictions as $jKey) {
    $path = $base . '/jurisdictions/' . $jKey . '/rules.json';
    if (!is_file($path)) {
        printf("%s: no rules.json on file\n", $jKey);
        continue;
    }

    $rules = loadRulesJson($jKey, $layer);
    $sources = (array)($rules['sources'] ?? []);
    $moved = 0;

    // A gated jurisdiction sits on a mirror deliberately: its official host cannot be
    // verified at all. Discovery honours that gate, so repair must too, or this utility
    // quietly undoes a recorded decision.
    if (jurisdictionAuthorityPreference($jKey, $rules) === 'secondary_only') {
        printf("\n%s\n  gated to non-official sources on purpose - skipped\n", $jKey);
        continue;
    }

    printf("\n%s\n", $jKey);
    foreach ($sources as $i => $source) {
        if (!is_array($source)) continue;

        $citation = trim((string)($source['citation'] ?? ''));
        $urls = array_values(array_filter(array_map('trim', explode('|', (string)($source['url'] ?? '')))));
        if ($citation === '' || empty($urls)) continue;

        // An official host is not the same as the right page. All 9 us/nc sources point at
        // the Chapter 47F index, which is a table of section headings: official, reachable,
        // and not the law. Those are repointed too, judged by whether the stored page
        // actually proves the section rather than by its host.
        $hasOfficial = false;
        foreach ($urls as $existing) {
            $host = strtolower((string)(parse_url($existing, PHP_URL_HOST) ?: ''));
            if (sourceDiscoveryIsLikelyOfficialHost($host)) $hasOfficial = true;
        }

        $official = sourceOfficialUrlForCitation($jKey, $citation);
        if ($official === '') {
            // Only a source with no official page at all is a gap worth reporting; one that
            // has a working official link and no builder is simply fine as it stands.
            if (!$hasOfficial) {
                $unbuildableTotal++;
                printf("  [%2d] no official pattern      %s\n", $i, mb_strimwidth($citation, 0, 44, '..'));
            }
            continue;
        }
        if (in_array($official, $urls, true)) continue;

        // Live check, not the stored verdict: link_status can predate the rules that would
        // now judge the page (us/nc still reads 'ok' from before citation lists were caught).
        if ($hasOfficial && !empty(verifyCandidateContainsSection($urls[0], $citation, $timeout)['contains'])) {
            continue;
        }

        // Never install a link that has not been read: the mirror currently works, so an
        // unproven "upgrade" would trade a good link for a guess.
        $check = verifyCandidateContainsSection($official, $citation, $timeout);
        if (empty($check['contains'])) {
            $skippedTotal++;
            printf("  [%2d] official page failed     %s\n", $i, mb_strimwidth($citation, 0, 44, '..'));
            continue;
        }

        printf("  [%2d] %-44s -> %s\n", $i, mb_strimwidth($citation, 0, 44, '..'), $official);
        $moved++;

        if (!$apply) continue;

        array_unshift($urls, $official);
        $sources[$i]['url'] = implode('|', array_values(array_unique($urls)));
        // The tier describes the primary URL, which just changed.
        $sources[$i]['authority_tier'] = sourceAuthorityTierForUrl($sources[$i]['url']);
        // Per-URL verdicts describe the old ordering, so carrying them over would let the
        // new primary inherit a status from a page it has nothing to do with.
        unset($sources[$i]['link_url_status']);

        $verdict = screenSourceLink($sources[$i], $timeout);
        applySourceLinkVerdict($sources[$i], $verdict, date('c'), $jKey, $layer);

        if (acceptSourceTextChanges($sources[$i], $jKey, $layer, date('c')) > 0) {
            $sources[$i]['baseline_rebased_at'] = date('c');
            $sources[$i]['baseline_rebased_reason'] =
                'The passage on file was re-recorded because this source was repointed to the official publisher, not because the law changed. No one has reviewed the wording.';
        }
    }

    if ($moved === 0) {
        printf("  nothing to repoint\n");
        continue;
    }
    $movedTotal += $moved;

    if ($apply) {
        $rules['sources'] = $sources;
        file_put_contents($path, json_encode($rules, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        appendAuditLog('repointToOfficial', [
            'jurisdiction' => $jKey,
            'layer' => $layer,
            'sources_repointed' => $moved,
        ]);
    }
}

printf(
    "\n%s: %d source(s) | official page failed: %d | no official pattern: %d\n",
    $apply ? 'Repointed' : 'Would repoint (dry run - pass --apply to write)',
    $movedTotal,
    $skippedTotal,
    $unbuildableTotal
);
