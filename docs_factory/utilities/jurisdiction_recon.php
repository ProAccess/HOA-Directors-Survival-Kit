<?php

/**
 * Reconnaissance pass over jurisdictions: establishes how each one's statute site actually
 * behaves before any AI bootstrap is designed against it.
 *
 * Motivation: nearly every wrong conclusion during this work came from a tool reporting a
 * confident result where it could not actually tell — collapsed chapter keys, regime signals
 * on a jurisdiction with no regimes declared, a table-of-contents page searched as though it
 * were statute text. This utility therefore reports `unknown` or `inconclusive` wherever the
 * evidence does not support a verdict, and those are useful outputs rather than failures:
 * they are precisely the cases an AI bootstrap has to handle.
 *
 * Read-only. No AI. Network fetches only.
 *
 * Usage:
 *   php docs_factory/utilities/jurisdiction_recon.php
 *   php docs_factory/utilities/jurisdiction_recon.php --jurisdictions=us/or,us/wa
 *   php docs_factory/utilities/jurisdiction_recon.php --out=<path.json>
 */

require_once __DIR__ . '/legal_maint.php';
require_once __DIR__ . '/citation_regimes.php';
require_once __DIR__ . '/regime_registry.php';

/** Statute text stripped of markup; '' when the fetch failed. */
function reconFetchText(string $url): string
{
    $ctx = stream_context_create([
        'http' => ['header' => "User-Agent: Mozilla/5.0\r\n", 'timeout' => 40, 'follow_location' => 1],
        'ssl' => ['verify_peer' => false, 'verify_peer_name' => false],
    ]);
    $raw = @file_get_contents($url, false, $ctx);
    if ($raw === false) return '';
    return trim((string)preg_replace('/\s+/', ' ', html_entity_decode(strip_tags((string)$raw), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
}

/**
 * Whether a page actually contains statute prose.
 *
 * Page size does not answer this: Alabama's 27KB landing page is navigation chrome with no
 * statute on it. Section-number density is worse than useless — it is ANTI-correlated, because
 * a table of contents is by definition a dense list of section numbers (Washington's TOC
 * scores 81 per 10k against real Nevada statute text at 12.5). Long sentences are what
 * statutes have and lists do not: measured, real statute pages returned 124/997/1495 long
 * sentences while a shell and two TOCs returned 3/3/6.
 */
function reconStatuteProse(string $text): array
{
    if ($text === '') return ['shape' => 'unreachable', 'long_sentences' => 0];

    $long = 0;
    foreach (preg_split('/(?<=[.;:])\s+/', $text) ?: [] as $sentence) {
        if (strlen($sentence) > 140) $long++;
    }

    if ($long >= 50) return ['shape' => 'statute_text', 'long_sentences' => $long];
    if ($long <= 15) return ['shape' => 'no_statute_prose', 'long_sentences' => $long];

    return ['shape' => 'inconclusive', 'long_sentences' => $long];
}

/**
 * Looks for an act's self-declared short title by trying the opening sections of its range.
 *
 * Needed because the chapter page is not readable on every site; Alabama's short title is
 * only visible by requesting section 35-20-1 directly. Returns null when nothing was found,
 * which is a real finding — Oregon's acts carry no short title at all.
 */
function reconProbeShortTitle(array $regime, int $maxAttempts = 3): ?array
{
    $prefixes = (array)($regime['match']['section_prefixes'] ?? []);
    if (!$prefixes) return null;

    $prefix = rtrim((string)$prefixes[0], '.-');
    $separator = str_contains((string)$prefixes[0], '.') ? '.' : '-';
    $candidates = [$prefix . $separator . '1', $prefix . $separator . '101', $prefix . $separator . '005'];

    foreach (array_slice($candidates, 0, $maxAttempts) as $section) {
        foreach (regimeAuthorityVariants('Code § ' . $section) as $authority) {
            $verify = verifyCandidateContainsSection((string)($regime['_probe_url'] ?? ''), $authority);
            $excerpt = (string)($verify['excerpt'] ?? '');
            if ($excerpt === '') continue;
            $titles = reconFindShortTitles($excerpt);
            if ($titles) return ['section' => $section, 'title' => $titles[0]];
        }
    }

    return null;
}

/** Short titles are how an act names itself; absence is a finding, not an error. */
function reconFindShortTitles(string $text): array
{
    if (!preg_match_all('/(?:known and may be cited as|may be cited as|shall be known as)[^.]{0,110}\./iu', $text, $m)) {
        return [];
    }
    $out = [];
    foreach (array_unique($m[0]) as $hit) {
        $out[] = trim((string)preg_replace('/\s+/', ' ', $hit));
    }
    return array_slice($out, 0, 6);
}

$only = [];
$outPath = systemBase() . '/labelled_cases/jurisdiction_recon.json';
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--jurisdictions=')) $only = array_values(array_filter(array_map('trim', explode(',', substr($arg, 16)))));
    if (str_starts_with($arg, '--out=')) $outPath = substr($arg, 6);
}

$base = systemBase();
$report = [];

$jurisdictions = $only;
if (!$jurisdictions) {
    foreach (glob($base . '/jurisdictions/*/*/rules.json') as $p) {
        $j = dirname(substr($p, strlen($base . '/jurisdictions/')));
        if (!str_ends_with($j, '/default')) $jurisdictions[] = $j;
    }
    sort($jurisdictions);
}

foreach ($jurisdictions as $jKey) {
    $path = $base . '/jurisdictions/' . $jKey . '/rules.json';
    $rules = is_file($path) ? (json_decode((string)file_get_contents($path), true) ?? []) : [];
    $sources = $rules['sources'] ?? [];

    $urls = [];
    $citationForUrl = [];
    foreach ($sources as $s) {
        if (!is_array($s)) continue;
        $u = explode('|', (string)($s['url'] ?? ''))[0];
        if ($u === '') continue;
        $urls[$u] = ($urls[$u] ?? 0) + 1;
        $citationForUrl[$u] = $citationForUrl[$u] ?? (string)($s['citation'] ?? '');
    }
    arsort($urls);

    $entry = [
        'jurisdiction' => $jKey,
        'sources' => count($sources),
        'distinct_urls' => count($urls),
        'registry_entry' => isset(loadRegimeRegistry()[$jKey]),
        'gate' => [
            'authority_preference' => jurisdictionAuthorityPreference($jKey, $rules),
            'search_domains' => jurisdictionSearchDomains($jKey, $rules),
        ],
        'representative_url' => null,
        'page_bytes' => 0,
        'page_shape' => 'unknown',
        'section_excerpt_works' => 'unknown',
        'section_symbol_required' => 'unknown',
        'short_titles_found' => [],
        'needs_ai' => [],
    ];

    if (!$urls) {
        $entry['needs_ai'][] = 'no stored URLs; entry point must be discovered';
        $report[] = $entry;
        continue;
    }

    $repUrl = (string)array_key_first($urls);
    $entry['representative_url'] = $repUrl;
    $text = reconFetchText($repUrl);
    $entry['page_bytes'] = strlen($text);
    $prose = reconStatuteProse($text);
    $entry['page_shape'] = $prose['shape'];
    $entry['long_sentences'] = $prose['long_sentences'];

    $citation = (string)($citationForUrl[$repUrl] ?? '');
    if ($citation !== '') {
        $verify = verifyCandidateContainsSection($repUrl, $citation);
        $excerpt = (string)($verify['excerpt'] ?? '');
        $entry['section_excerpt_works'] = $excerpt !== '' ? 'yes' : 'no';

        // Whether the section symbol is load-bearing is invisible until tested, and its
        // absence presents as "the section is not on this page" rather than as a bad citation.
        if (str_contains($citation, '§')) {
            $without = verifyCandidateContainsSection($repUrl, str_replace('§', '', $citation));
            $entry['section_symbol_required'] = ($excerpt !== '' && (string)($without['excerpt'] ?? '') === '') ? 'yes' : 'no';
        } else {
            $entry['section_symbol_required'] = 'not_applicable_in_stored_citations';
        }
    }

    if ($entry['page_shape'] === 'statute_text') {
        $entry['short_titles_found'] = reconFindShortTitles($text);
    }

    // Where the chapter page is unreadable, the short title may still be reachable one
    // section at a time, which is the only way Alabama's is visible.
    if (!$entry['short_titles_found'] && $entry['section_excerpt_works'] === 'yes') {
        foreach (declaredRegimes($jKey) as $regime) {
            $regime['_probe_url'] = $repUrl;
            $probe = reconProbeShortTitle($regime);
            if ($probe) {
                $entry['short_titles_found'][] = $probe['section'] . ': ' . $probe['title'];
            }
        }
    }

    if (!$entry['short_titles_found']) {
        $entry['needs_ai'][] = $entry['page_shape'] === 'statute_text'
            ? 'statute text readable but no short-title provision found; act names are conventional and must be supplied'
            : 'could not confirm act names from this site (' . $entry['page_shape'] . ')';
    }

    if ($entry['page_shape'] === 'unreachable') $entry['needs_ai'][] = 'official host unusable; needs a secondary-source gate';
    if (!$entry['registry_entry']) $entry['needs_ai'][] = 'no registry entry; regimes must be bootstrapped';

    $report[] = $entry;
}

if (!is_dir(dirname($outPath))) mkdir(dirname($outPath), 0775, true);
file_put_contents($outPath, json_encode([
    'generated_on' => date('c'),
    'generator' => 'docs_factory/utilities/jurisdiction_recon.php',
    'jurisdictions' => $report,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

printf("%-8s %5s %6s %-18s %-10s %-8s %s\n", 'JURIS', 'SRCS', 'BYTES', 'PAGE SHAPE', 'EXCERPT', 'SEC SYM', 'SHORT TITLE / NEEDS AI');
foreach ($report as $r) {
    printf(
        "%-8s %5d %6s %-18s %-10s %-8s %s\n",
        $r['jurisdiction'],
        $r['sources'],
        $r['page_bytes'] > 9999 ? round($r['page_bytes'] / 1000) . 'k' : (string)$r['page_bytes'],
        $r['page_shape'],
        $r['section_excerpt_works'],
        $r['section_symbol_required'] === 'yes' ? 'REQUIRED' : ($r['section_symbol_required'] === 'no' ? 'no' : '?'),
        $r['short_titles_found'] ? mb_strimwidth($r['short_titles_found'][0], 0, 62, '..') : ('-- ' . implode('; ', array_slice($r['needs_ai'], 0, 1)))
    );
}

$shapes = array_count_values(array_column($report, 'page_shape'));
echo "\nPage shapes: ";
foreach ($shapes as $s => $n) echo "$s=$n  ";
printf(
    "\nJurisdictions needing AI for at least one reason: %d of %d\n",
    count(array_filter($report, static fn($r) => !empty($r['needs_ai']))),
    count($report)
);
printf("Written to %s\n", $outPath);
