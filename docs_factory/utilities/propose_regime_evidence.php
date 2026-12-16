<?php

/**
 * Proposes evidence records for declared regimes by extracting applicability language from
 * the statute itself.
 *
 * Why not short titles: the reconnaissance pass found exactly one across thirteen
 * jurisdictions, and four states with fully readable statute text declare none at all. What
 * a statute reliably does contain is language naming the kind of association it governs, and
 * that is what the registry's `applies_when` actually claims. So the quote harvested here is
 * applicability language, not a name.
 *
 * Safety: a proposal is only written after it round-trips through checkRegimeEvidence(), the
 * same function the health check uses. A quote that cannot immediately be re-verified through
 * the normal path is discarded rather than stored, so the registry never gains a claim that
 * would fail its own health check.
 *
 * Dry-run by default. Read-only without --apply.
 *
 * Usage:
 *   php docs_factory/utilities/propose_regime_evidence.php
 *   php docs_factory/utilities/propose_regime_evidence.php --jurisdictions=us/nv --apply
 */

require_once __DIR__ . '/legal_maint.php';
require_once __DIR__ . '/citation_regimes.php';
require_once __DIR__ . '/regime_registry.php';

/** Terms a statute would use to name the association type a regime governs. */
function proposeRegimeTypeTerms(array $regime): array
{
    $terms = [];
    $haystack = strtolower((string)($regime['key'] ?? '') . ' ' . (string)($regime['label'] ?? ''));

    $map = [
        'planned community' => ['planned community'],
        'planned_community' => ['planned community'],
        'condominium' => ['condominium'],
        'condo' => ['condominium'],
        'hoa' => ['homeowners association', "homeowners' association", 'homeowner association'],
        'homeowner' => ['homeowners association', "homeowners' association"],
        'cooperative' => ['cooperative'],
        'horizontal' => ['horizontal property'],
        'unit_ownership' => ['unit ownership'],
        'community_development' => ['community development district'],
        'timeshare' => ['time share', 'timeshare'],
        'cic' => ['common-interest community', 'common interest community'],
        'wuciowa' => ['common interest community'],
        'ccioa' => ['common interest community'],
        'ucioa' => ['common interest community', 'common interest ownership'],
        'poa' => ['property owners association', "property owners' association"],
        'community_association' => ['community association'],
    ];

    foreach ($map as $needle => $candidates) {
        if (str_contains($haystack, $needle)) {
            foreach ($candidates as $c) $terms[] = $c;
        }
    }

    return array_values(array_unique($terms));
}

/**
 * Best applicability sentence containing one of the terms.
 *
 * Two requirements learned from a first pass that produced unusable output. The fragment must
 * begin and end on word boundaries, or it stores things like "al foreclosure action" from the
 * middle of "judicial". And it must contain scope language, because an incidental mention
 * ("terminate the common-interest community") would re-verify forever while proving nothing
 * about which associations the act governs — false confidence is worse than a gap.
 */
function proposeExtractQuote(string $excerpt, array $terms): ?string
{
    $normalized = regimeNormalizeForQuote($excerpt);
    $scopeMarkers = ['applies to', 'application to', 'governed by', 'governs', 'this chapter', 'this act', 'means a', 'means any', 'is subject to', 'shall apply'];

    $best = null;
    $bestScore = 0;

    foreach (preg_split('/(?<=[.;:])\s+/', $normalized) ?: [] as $sentence) {
        $sentence = trim($sentence);
        if (strlen($sentence) < 40 || strlen($sentence) > 400) continue;

        $hasTerm = false;
        foreach ($terms as $term) {
            if (str_contains($sentence, regimeNormalizeForQuote($term))) {
                $hasTerm = true;
                break;
            }
        }
        if (!$hasTerm) continue;

        $score = 0;
        foreach ($scopeMarkers as $marker) {
            if (str_contains($sentence, $marker)) $score++;
        }
        if ($score === 0) continue;

        $fragment = strlen($sentence) <= 180 ? $sentence : trim(substr($sentence, 0, 180));
        // Trim to whole words so the stored quote is not a mid-word fragment.
        if (strlen($sentence) > 180 && ($cut = strrpos($fragment, ' ')) !== false) {
            $fragment = substr($fragment, 0, $cut);
        }
        $fragment = trim($fragment, " ,;:");

        if ($score > $bestScore || ($score === $bestScore && ($best === null || strlen($fragment) < strlen($best)))) {
            $best = $fragment;
            $bestScore = $score;
        }
    }

    return $best;
}

/**
 * A stored URL that actually serves running statute text, or null.
 *
 * Scope provisions are the sections topic-driven discovery never collects, because "which
 * associations does this act govern" is not one of the topics searched. Where a publisher
 * serves the whole chapter on one page, those provisions are reachable anyway.
 */
function proposeChapterText(array $rules, string $jKey = ''): ?array
{
    $urls = [];
    foreach (($rules['sources'] ?? []) as $source) {
        if (!is_array($source)) continue;
        $u = explode('|', (string)($source['url'] ?? ''))[0];
        if ($u !== '') $urls[$u] = ($urls[$u] ?? 0) + 1;
    }
    arsort($urls);

    // Evidence URLs are considered too, and last: they are known-readable pages a check has
    // already proved out, and on publishers whose section pages are script shells the chapter
    // PDF recorded there is the only copy of the text that can actually be read.
    $candidates = array_keys($urls);
    if ($jKey !== '') {
        foreach (regimeEvidenceRecords($jKey) as $record) {
            $u = trim((string)($record['evidence']['url'] ?? ''));
            if ($u !== '' && !in_array($u, $candidates, true)) $candidates[] = $u;
        }
    }

    foreach (array_slice($candidates, 0, 6) as $url) {
        if (preg_match('/\.pdf($|[?#])/i', $url)) {
            $text = trim((string)preg_replace('/\s+/', ' ', regimeFetchPdfText($url)));
        } else {
            $ctx = stream_context_create([
                'http' => ['header' => "User-Agent: Mozilla/5.0\r\n", 'timeout' => 40, 'follow_location' => 1],
                'ssl' => ['verify_peer' => false, 'verify_peer_name' => false],
            ]);
            $raw = @file_get_contents($url, false, $ctx);
            if ($raw === false) continue;
            $text = trim((string)preg_replace('/\s+/', ' ', html_entity_decode(strip_tags((string)$raw), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        }
        if ($text === '') continue;

        $long = 0;
        foreach (preg_split('/(?<=[.;:])\s+/', $text) ?: [] as $s) {
            if (strlen($s) > 140) $long++;
        }
        if ($long >= 50) return ['url' => $url, 'text' => $text];
    }

    return null;
}

// Included elsewhere for proposeExtractQuote(); only run the pass when invoked directly.
if (!(PHP_SAPI === 'cli' && isset($argv[0]) && realpath($argv[0]) === __FILE__)) {
    return;
}

$only = [];
$apply = in_array('--apply', array_slice($argv, 1), true);
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--jurisdictions=')) $only = array_values(array_filter(array_map('trim', explode(',', substr($arg, 16)))));
}

$base = systemBase();
$registry = loadRegimeRegistry();
$proposals = [];
$skipped = [];

foreach ($registry as $jKey => $entry) {
    if ($only && !in_array($jKey, $only, true)) continue;

    $path = $base . '/jurisdictions/' . $jKey . '/rules.json';
    if (!is_file($path)) continue;
    $rules = json_decode((string)file_get_contents($path), true) ?? [];
    $chapter = proposeChapterText($rules, $jKey);

    foreach ((array)($entry['regimes'] ?? []) as $regime) {
        $key = (string)($regime['key'] ?? '');
        if ($key === '' || !empty($regime['evidence'])) continue;

        $terms = proposeRegimeTypeTerms($regime);
        if (!$terms) {
            $skipped[] = "$jKey/$key: no association-type term derivable from key or label";
            continue;
        }

        // Only unambiguous sources are usable: a citation spanning several acts would yield a
        // quote that does not belong to the regime being evidenced.
        $candidate = null;
        foreach (($rules['sources'] ?? []) as $source) {
            if (!is_array($source)) continue;
            $citation = (string)($source['citation'] ?? '');
            $matched = matchDeclaredRegimes($jKey, $citation);
            if ($matched !== [$key]) continue;
            $candidate = $source;
            break;
        }

        if (!$candidate) {
            // Fall back to whole-chapter text where the publisher serves it, which is the
            // only route to scope provisions no stored source cites.
            if ($chapter && ($quote = proposeExtractQuote($chapter['text'], $terms)) !== null) {
                $evidence = [
                    'claim' => 'Sections in this range govern ' . implode(' / ', $terms),
                    'authority' => (string)($regime['citation_prefix'] ?? ''),
                    'url' => $chapter['url'],
                    'quote' => $quote,
                    'checked_on' => date('Y-m-d'),
                    'proposed_by' => 'propose_regime_evidence.php (chapter text)',
                ];
                $check = checkRegimeEvidence($evidence);
                if (($check['status'] ?? '') === 'ok') {
                    $proposals[] = ['jurisdiction' => $jKey, 'regime' => $key, 'evidence' => $evidence];
                    continue;
                }
                $skipped[] = "$jKey/$key: chapter-text proposal failed round-trip (" . (string)($check['status'] ?? '?') . ')';
                continue;
            }
            $skipped[] = "$jKey/$key: no source citing this regime alone, and no readable chapter text";
            continue;
        }

        $url = explode('|', (string)($candidate['url'] ?? ''))[0];
        $citation = (string)($candidate['citation'] ?? '');

        $excerpt = '';
        foreach (regimeAuthorityVariants($citation) as $variant) {
            $verify = verifyCandidateContainsSection($url, $variant);
            $excerpt = (string)($verify['excerpt'] ?? '');
            if ($excerpt !== '') break;
        }

        if ($excerpt === '') {
            $skipped[] = "$jKey/$key: section text not retrievable from " . $url;
            continue;
        }

        $quote = proposeExtractQuote($excerpt, $terms);
        if ($quote === null) {
            $skipped[] = "$jKey/$key: section text retrieved but names no association type";
            continue;
        }

        $evidence = [
            'claim' => 'Sections in this range govern ' . implode(' / ', $terms),
            'authority' => $citation,
            'url' => $url,
            'quote' => $quote,
            'checked_on' => date('Y-m-d'),
            'proposed_by' => 'propose_regime_evidence.php',
        ];

        // Round-trip through the health check's own verifier before this is allowed to exist.
        $check = checkRegimeEvidence($evidence);
        if (($check['status'] ?? '') !== 'ok') {
            $skipped[] = "$jKey/$key: proposal failed its own round-trip re-check (" . (string)($check['status'] ?? '?') . ')';
            continue;
        }

        $proposals[] = ['jurisdiction' => $jKey, 'regime' => $key, 'evidence' => $evidence];
    }
}

printf("PROPOSED %d evidence record(s), round-trip verified:\n\n", count($proposals));
foreach ($proposals as $p) {
    printf("  %-8s %-28s %s\n      quote: \"%s\"\n", $p['jurisdiction'], $p['regime'], (string)$p['evidence']['authority'], mb_strimwidth((string)$p['evidence']['quote'], 0, 110, '..'));
}

if ($skipped) {
    printf("\nSKIPPED %d (reported, not guessed at):\n", count($skipped));
    foreach ($skipped as $s) echo "  - $s\n";
}

// Overlays are proposed from the act's own applicability provision, reached by reshaping an
// address this jurisdiction has already read. Kept separate from the regime pass above because
// it names a chapter no source cites, so there is no chapter text to harvest from.
$overlayProposals = [];
foreach (loadRegimeRegistry() as $jKey => $entry) {
    if ($only && !in_array($jKey, $only, true)) continue;
    foreach (regimeProposeOverlayEvidence($jKey, regimeAdoptRecordedFindings($entry)['entry']) as $proposal) {
        $proposal['jurisdiction'] = $jKey;
        $overlayProposals[] = $proposal;
    }
}

if ($overlayProposals) {
    printf("\nPROPOSED %d overlay evidence record(s), round-trip verified:\n\n", count($overlayProposals));
    foreach ($overlayProposals as $p) {
        printf("  %-8s %-20s %s\n      quote: %s\n", $p['jurisdiction'], $p['overlay'], $p['authority'], json_encode($p['quote']));
    }
}

if (!$apply) {
    echo "\nDry run. Re-run with --apply to write these into the registry.\n";
    return;
}

$registryPath = regimeRegistryPath();
$document = json_decode((string)file_get_contents($registryPath), true);
$written = 0;

foreach ($proposals as $p) {
    foreach ($document['jurisdictions'][$p['jurisdiction']]['regimes'] as $i => $regime) {
        if ((string)($regime['key'] ?? '') !== $p['regime']) continue;
        $document['jurisdictions'][$p['jurisdiction']]['regimes'][$i]['evidence'][] = $p['evidence'];
        $written++;
    }
}

foreach ($overlayProposals as $p) {
    foreach (($document['jurisdictions'][$p['jurisdiction']]['overlays'] ?? []) as $i => $overlay) {
        if ((string)($overlay['key'] ?? '') !== $p['overlay']) continue;
        if (!empty($overlay['evidence'])) continue;
        $document['jurisdictions'][$p['jurisdiction']]['overlays'][$i]['evidence'][] = $p['record'];
        $written++;
    }
}

file_put_contents($registryPath, json_encode($document, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
printf("\nWrote %d evidence record(s) to %s\n", $written, $registryPath);
