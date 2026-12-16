<?php

/**
 * Harvests candidate defective sources into a self-contained labelled set.
 *
 * Purpose: the stored corpus is the only evidence of real-world failure modes, and any
 * relevance gate has to be measured against known-bad examples. Those examples disappear the
 * moment the corpus is rediscovered, so they are extracted first. Records are deliberately
 * self-contained — citation, url, notes, sections and signals are copied in full — so the set
 * survives deletion of every rules.json.
 *
 * Nothing here is a verdict. Signals are CANDIDATE flags; `label` and `label_reason` are left
 * empty for human adjudication, because several signals (notably regime-spanning citations)
 * are ambiguous by nature and a few are expected to be correct law.
 *
 * No network, no AI, read-only.
 *
 * Usage:
 *   php docs_factory/utilities/harvest_labelled_source_cases.php
 *   php docs_factory/utilities/harvest_labelled_source_cases.php --jurisdictions=us/al,us/fl
 *   php docs_factory/utilities/harvest_labelled_source_cases.php --out=<path.json>
 */

require_once __DIR__ . '/legal_maint.php';
require_once __DIR__ . '/citation_regimes.php';
require_once __DIR__ . '/regime_registry.php';

/** Curly apostrophes and case differ between citation text and registry labels. */
function harvestNormalizeText(string $text): string
{
    $text = str_replace(["\u{2018}", "\u{2019}", "\u{201C}", "\u{201D}"], ["'", "'", '"', '"'], $text);
    $text = strtolower($text);
    return trim((string)preg_replace('/\s+/', ' ', (string)preg_replace('/[^a-z0-9\'\s]/', ' ', $text)));
}

/**
 * Act names asserted in the citation text, as declared regime keys.
 *
 * Only labels distinctive enough to be worth matching are used: a bare "Condominium Act"
 * appears in several states' labels and in prose, so a label must be at least three words
 * to count as an assertion about which act is being cited.
 */
function harvestAssertedRegimes(string $jKey, string $citation): array
{
    $haystack = ' ' . harvestNormalizeText($citation) . ' ';
    $asserted = [];

    foreach (declaredRegimes($jKey) as $regime) {
        $label = harvestNormalizeText((string)($regime['label'] ?? ''));
        if ($label === '' || count(explode(' ', $label)) < 3) continue;
        if (str_contains($haystack, ' ' . $label . ' ')) $asserted[] = (string)$regime['key'];
    }

    return array_values(array_unique($asserted));
}

/** Phrases in stored notes that assert the jurisdiction imposes no such duty. */
function harvestNegativeFindingPhrases(string $notes): array
{
    $patterns = [
        'no comprehensive',
        'does not impose',
        'does not require',
        'contains no',
        'no statutory',
        'no mandatory',
        'no specific statut',
        'imposes no',
        'is silent',
        'no express',
        'does not mandate',
        'no statute',
    ];
    $haystack = harvestNormalizeText($notes);
    $hits = [];
    foreach ($patterns as $p) {
        if (str_contains($haystack, $p)) $hits[] = $p;
    }
    return $hits;
}

$only = [];
$outPath = systemBase() . '/labelled_cases/known_bad_candidates.json';
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--jurisdictions=')) {
        $only = array_values(array_filter(array_map('trim', explode(',', substr($arg, 16)))));
    }
    if (str_starts_with($arg, '--out=')) $outPath = substr($arg, 6);
}

$base = systemBase();
$cases = [];
$counts = [];
$scanned = 0;

foreach (glob($base . '/jurisdictions/*/*/rules.json') as $path) {
    $jKey = dirname(substr($path, strlen($base . '/jurisdictions/')));
    if (str_ends_with($jKey, '/default')) continue;
    if ($only && !in_array($jKey, $only, true)) continue;

    $rules = json_decode((string)file_get_contents($path), true) ?? [];

    // Regime signals are meaningless where no regimes are declared: every citation would
    // trivially "match no declared regime". us/ca is deliberately absent from the registry.
    $hasRegistry = (bool)declaredRegimes($jKey);

    foreach (($rules['sources'] ?? []) as $index => $source) {
        if (!is_array($source)) continue;
        $scanned++;

        $citation = (string)($source['citation'] ?? '');
        $notes = (string)($source['notes'] ?? '');
        $topics = array_values(array_map('strval', (array)($source['topic_keys'] ?? [])));
        $sections = citationSectionSignature($citation);
        $matched = matchDeclaredRegimes($jKey, $citation);
        $asserted = harvestAssertedRegimes($jKey, $citation);
        $negatives = harvestNegativeFindingPhrases($notes);

        $signals = [];
        $detail = [];

        // The Alabama 35-8B case: the citation names one act while its section number belongs
        // to another. Both halves are verifiable in isolation, so nothing else catches it.
        $contradicted = array_values(array_diff($asserted, $matched));
        if ($hasRegistry && $asserted && $matched && $contradicted) {
            $signals[] = 'act_name_mismatch';
            $detail['asserted_regimes'] = $asserted;
            $detail['section_regimes'] = $matched;
        }

        // The Florida reserves case: the model already wrote the disconfirming finding into
        // notes, and the source was admitted for the topic anyway.
        if ($negatives && $topics) {
            $signals[] = 'notes_report_no_duty';
            $detail['negative_phrases'] = $negatives;
        }

        if ($hasRegistry && count($matched) > 1) $signals[] = 'spans_multiple_regimes';
        if ($hasRegistry && !$matched && $sections) $signals[] = 'matches_no_declared_regime';

        $linkStatus = (string)($source['link_status'] ?? '');
        if ($linkStatus !== '' && $linkStatus !== 'ok') {
            $signals[] = 'link_' . $linkStatus;
        }

        $hasProvenance = !empty($source['topic_discovery']) || !empty($source['discovered_at']);
        if (!$hasProvenance) $signals[] = 'no_provenance';

        if (!$signals) continue;

        foreach ($signals as $s) $counts[$s] = ($counts[$s] ?? 0) + 1;

        $cases[] = [
            'case_id' => $jKey . '#' . $index,
            'jurisdiction' => $jKey,
            'source_index' => $index,
            'citation' => $citation,
            'url' => explode('|', (string)($source['url'] ?? ''))[0],
            'topic_keys' => $topics,
            'notes' => $notes,
            'section_signature' => $sections,
            'matched_regimes' => $matched,
            'registry_declared' => $hasRegistry,
            'link_status' => $linkStatus,
            'has_provenance' => $hasProvenance,
            'signals' => $signals,
            'signal_detail' => $detail,
            // For human adjudication. Leave empty until reviewed.
            'label' => '',
            'label_reason' => '',
            'labelled_by' => '',
            'labelled_on' => '',
        ];
    }
}

usort($cases, static fn($a, $b) => [count($b['signals']), $b['case_id']] <=> [count($a['signals']), $a['case_id']]);

$document = [
    '_comment' => 'Candidate defective sources harvested from the corpus for use as a labelled test set. Signals are candidates, not verdicts; several are ambiguous by nature and some flagged records are expected to be correct law. Records are self-contained so this set survives rediscovery or deletion of the source corpus. Set label to one of: bad_wrong_act, bad_wrong_topic, bad_not_governed, bad_unverifiable, good_despite_signal, unclear.',
    'generated_on' => date('c'),
    'generator' => 'docs_factory/utilities/harvest_labelled_source_cases.php',
    'sources_scanned' => $scanned,
    'cases' => $cases,
];

if (!is_dir(dirname($outPath))) mkdir(dirname($outPath), 0775, true);
file_put_contents($outPath, json_encode($document, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

printf("Scanned %d sources, flagged %d.\n\n", $scanned, count($cases));
arsort($counts);
foreach ($counts as $signal => $n) printf("  %-28s %4d\n", $signal, $n);

$highValue = array_values(array_filter($cases, static fn($c) => array_intersect(['act_name_mismatch', 'notes_report_no_duty'], $c['signals'])));
printf("\nHighest-value cases for relevance testing (%d):\n", count($highValue));
foreach (array_slice($highValue, 0, 12) as $c) {
    printf("  %-12s %-34s %s\n", $c['case_id'], implode(',', array_intersect(['act_name_mismatch', 'notes_report_no_duty'], $c['signals'])), mb_strimwidth($c['citation'], 0, 70, '..'));
}

printf("\nWritten to %s\n", $outPath);
