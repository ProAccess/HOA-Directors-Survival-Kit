<?php

/**
 * Re-records stored passages after the way a site is READ has changed.
 *
 * Why this exists: a source's baseline is a passage plus a hash of it. Change how the text is
 * fetched - a new endpoint, a site redesign, a corrected extractor - and every baseline for
 * that host stops matching, so the next check reports a wall of "the law changed" findings for
 * statutes nobody amended. Measured 2026-09-20 on us/ak: repointing the Alaska fetcher from the
 * cross-reference endpoint to the print endpoint raised 9 such findings at once.
 *
 * That is a false alarm with a real cost. Left alone it asks a person to read and accept
 * amendments that never happened, and it trains them to wave the finding through - which is
 * how a genuine amendment later gets waved through too.
 *
 * What this does NOT do is stamp human review. Accepting through the normal "Mark reviewed"
 * path records that a person read the section; doing that here would put a false provenance on
 * every affected record. This re-records the passage and says plainly why, leaving
 * last_verified untouched.
 *
 * Usage:
 *   php docs_factory/utilities/rebaseline_after_fetcher_change.php --jurisdictions=us/ak
 *   php docs_factory/utilities/rebaseline_after_fetcher_change.php --jurisdictions=us/ak --apply
 *   php docs_factory/utilities/rebaseline_after_fetcher_change.php --jurisdictions=us/ak --sources=3
 *
 * --sources limits the run to named source indexes. Repointing ONE source to a different
 * publisher raises the same false alarm as a host-wide fetcher change, but a whole-jurisdiction
 * run would also re-record genuine pending changes sitting on other sources and silently
 * retire someone's review queue.
 *
 * Dry run by default: it prints what would change and writes nothing without --apply.
 */

require_once __DIR__ . '/legal_maint.php';

if (PHP_SAPI !== 'cli' || !isset($argv[0]) || realpath($argv[0]) !== __FILE__) {
    return;
}

$apply = false;
$layer = 'system';
$jurisdictions = [];
$onlySources = [];
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--apply') $apply = true;
    elseif (str_starts_with($arg, '--jurisdictions=')) {
        $jurisdictions = array_values(array_filter(array_map('trim', explode(',', substr($arg, 16)))));
    } elseif (str_starts_with($arg, '--sources=')) {
        foreach (explode(',', substr($arg, 10)) as $n) {
            if (trim($n) !== '') $onlySources[(int)trim($n)] = true;
        }
    } elseif (str_starts_with($arg, '--layer=')) {
        $layer = substr($arg, 8) === 'author' ? 'author' : 'system';
    }
}

if (!$jurisdictions) {
    fwrite(STDERR, "Name the jurisdictions to re-record, e.g. --jurisdictions=us/ak\n");
    exit(1);
}

$base = $layer === 'system' ? systemBase() : authorBase();
$totalSources = 0;
$totalTopics = 0;

foreach ($jurisdictions as $jKey) {
    $path = $base . '/jurisdictions/' . $jKey . '/rules.json';
    if (!is_file($path)) {
        printf("%s: no rules.json on file\n", $jKey);
        continue;
    }

    $rules = json_decode((string)file_get_contents($path), true);
    if (!is_array($rules)) {
        printf("%s: rules.json could not be read\n", $jKey);
        continue;
    }

    $sources = (array)($rules['sources'] ?? []);
    $changedSources = 0;
    $changedTopics = 0;

    printf("\n%s%s\n", $jKey, $onlySources ? sprintf('  (sources %s only)', implode(',', array_keys($onlySources))) : '');
    foreach ($sources as $i => $source) {
        if (!is_array($source)) continue;
        if ($onlySources && !isset($onlySources[$i])) continue;

        $pending = 0;
        foreach ((array)($source['topic_discovery'] ?? []) as $entry) {
            if (!empty($entry['verification']['change'])) $pending++;
        }
        if ($pending === 0) continue;

        $accepted = acceptSourceTextChanges($sources[$i], $jKey, $layer, date('c'));
        if ($accepted === 0) continue;

        // Says why the passage moved, so a later reader is not left to assume a person
        // compared the old and new wording.
        $sources[$i]['baseline_rebased_at'] = date('c');
        $sources[$i]['baseline_rebased_reason'] =
            'The passage on file was re-recorded because the way this site is read changed, not because the law changed. No one has reviewed the wording.';

        $changedSources++;
        $changedTopics += $accepted;
        printf(
            "  [%2d] %-44s %d subject(s)\n",
            $i,
            mb_strimwidth((string)($source['citation'] ?? ''), 0, 44, '..'),
            $accepted
        );
    }

    if ($changedSources === 0) {
        printf("  nothing pending\n");
        continue;
    }

    $totalSources += $changedSources;
    $totalTopics += $changedTopics;

    if ($apply) {
        $rules['sources'] = $sources;
        file_put_contents($path, json_encode($rules, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        appendAuditLog('rebaselineAfterFetcherChange', [
            'jurisdiction' => $jKey,
            'layer' => $layer,
            'sources_rebased' => $changedSources,
            'topics_rebased' => $changedTopics,
        ]);
    }
}

printf(
    "\n%s: %d source(s), %d subject(s)\n",
    $apply ? 'Re-recorded' : 'Would re-record (dry run - pass --apply to write)',
    $totalSources,
    $totalTopics
);
