<?php

/**
 * Pilot: can a small AI model (Haiku) find where a cited section starts and ends on a source page as well as the
 * code's own reader does, or better? Run 2026-10-13 to decide whether AI should read pages (see the cost assessment
 * of that date). The model returns only verbatim quotes of the section's first and last words; the code checks they
 * exist exactly in the page and cuts the text itself, so the model never writes statute text.
 *
 * Two sets of pages:
 *   known   pages behind reader bugs fixed this month, each with what a correct reading must (or must not) contain
 *   sample  a random sample of sources that read correctly today, to compare the two readers
 *
 *   php docs_factory/utilities/ai_reader_pilot.php [--sample=30] [--limit-usd=3] [--model=claude-haiku-5] [--out=file.json]
 *
 * Costs AI money (about a cent per page with Haiku). Writes nothing except the --out report.
 *
 * Since 2026-10-13 it measures the production reader itself (ai_excerpt.php: aiExcerptAsk, aiExcerptCompare), so a
 * rerun after a change to the prompt or the rules shows what that change did.
 */

require_once __DIR__ . '/legal_maint.php';

$opts = ['sample' => '30', 'limit-usd' => '3', 'model' => 'claude-haiku-5', 'out' => '', 'seed' => '13'];
foreach (array_slice($argv, 1) as $arg) {
    foreach (array_keys($opts) as $k) {
        if (str_starts_with($arg, "--$k=")) $opts[$k] = substr($arg, strlen($k) + 3);
    }
}

/** The pages behind the reader bugs fixed this month, and what a correct reading of each must show. */
function pilotKnownCases(): array
{
    return [
        ['label' => 'MI label line "Sec. 106." (cut the excerpt to the heading)', 'url' => 'https://www.legislature.mi.gov/Laws/MCL?objectName=mcl-559-206', 'citation' => 'MCL 559.206',
            'expect_found' => true, 'must_contain' => ['shall entitle the association of co-owners', 'late charges']],
        ['label' => 'VA dated versions; the one in force today', 'url' => 'https://law.lis.virginia.gov/vacodefull/title13.1/chapter10/', 'citation' => 'Va. Code § 13.1-870',
            'expect_found' => true, 'must_contain' => ['Effective until'], 'must_not_contain' => ['(Effective January 1, 2027)']],
        ['label' => 'VA heading-list page (headings only, no law)', 'url' => 'https://law.lis.virginia.gov/vacode/title55.1/chapter19/', 'citation' => 'Va. Code § 55.1-1900',
            'expect_found' => false],
        ['label' => 'GA publisher prefix "Georgia Code § 44-3-76 - Title"', 'url' => 'https://law.onecle.com/georgia/title-44/44-3-76.html', 'citation' => 'Ga. Code § 44-3-76',
            'expect_found' => true, 'must_contain' => ['condominium instruments']],
        ['label' => 'ME PDF with a "Generated" date footer', 'url' => 'https://legislature.maine.gov/statutes/13-b/title13-Bch7.pdf', 'citation' => '13-B M.R.S. § 705',
            'expect_found' => true, 'must_contain' => ['directors'], 'min_words' => 60],
        ['label' => 'SC chapter page, "SECTION" in capitals', 'url' => 'https://www.scstatehouse.gov/code/t27c030.php', 'citation' => 'S.C. Code Ann. § 27-30-140',
            'expect_found' => true, 'must_contain' => ['budget']],
        ['label' => 'NV chapter page (whole chapter 116)', 'url' => 'https://www.leg.state.nv.us/NRS/NRS-116.html#NRS116Sec3109', 'citation' => 'Nev. Rev. Stat. § 116.3109',
            'expect_found' => true, 'must_contain' => ['quorum']],
        ['label' => 'TX public.law section page', 'url' => 'https://texas.public.law/statutes/tex._prop._code_section_82.102', 'citation' => 'Tex. Prop. Code § 82.102',
            'expect_found' => true, 'must_contain' => ['unit owners']],
        ['label' => 'CO whole-title PDF (very large)', 'url' => 'https://content.leg.colorado.gov/sites/default/files/images/olls/crs2024-title-38.pdf', 'citation' => 'C.R.S. 38-33.3-308',
            'expect_found' => true, 'must_contain' => ['meetings']],
    ];
}

/** A random sample of sources that screen ok today, one per page, skipping pages read through a site-specific reader. */
function pilotSample(int $n, int $seed): array
{
    $pool = [];
    foreach (glob(systemBase() . '/jurisdictions/*/*/rules.json') ?: [] as $f) {
        $jKey = substr(dirname($f), strlen(systemBase() . '/jurisdictions/'));
        foreach ((array)(json_decode((string)file_get_contents($f), true)['sources'] ?? []) as $s) {
            if (!is_array($s) || (string)($s['admission_status'] ?? '') === 'rejected' || (string)($s['link_status'] ?? '') !== 'ok') continue;
            $url = trim(explode('|', (string)($s['url'] ?? ''))[0]);
            if ($url === '' || sourceUrlUsesSpecializedContentFetcher($url)) continue;
            $pool[preg_replace('/#.*$/', '', $url)] ??= ['label' => $jKey, 'url' => $url, 'citation' => (string)$s['citation'], 'expect_found' => true];
        }
    }
    $pool = array_values($pool);
    mt_srand($seed);
    shuffle($pool);
    return array_slice($pool, 0, $n);
}

// ---------------------------------------------------------------------------------------------------------------------

$ledger = \HOAKit\AI\AiSpendLedger::open((float)$opts['limit-usd'], 'AI reader pilot');
\HOAKit\AI\AiSpendLedger::useScope($ledger['scope']);
$client = makeConfiguredAiClient($opts['model'], 120);
$model = $client->resolveEffectiveModel();
$cap = (int)sourceValidationPolicy()['excerpt_chars_per_url'];
$cases = array_merge(
    array_map(static fn($c) => $c + ['set' => 'known'], pilotKnownCases()),
    array_map(static fn($c) => $c + ['set' => 'sample'], pilotSample((int)$opts['sample'], (int)$opts['seed']))
);
fwrite(STDERR, count($cases) . " page(s) with $model, limit \${$opts['limit-usd']}\n");

$results = [];
foreach ($cases as $n => $case) {
    if (\HOAKit\AI\AiSpendLedger::exhausted()) {
        fwrite(STDERR, "Spending limit reached; stopping.\n");
        break;
    }
    $url = (string)$case['url'];
    $citation = (string)$case['citation'];
    $token = sourceExtractPrimarySectionToken($citation);
    $doc = fetchUrlDocument($url, 90);
    $text = (string)($doc['text'] ?? '');
    $row = ['set' => $case['set'], 'label' => $case['label'], 'url' => $url, 'citation' => $citation, 'page_chars' => strlen($text)];
    if ($text === '') {
        $results[] = $row + ['error' => 'page not fetched'];
        continue;
    }
    // The code's own reading of the same page.
    $check = verifyCandidateContainsSection($url, $citation, 90);
    $codeFound = !empty($check['contains']);
    $codeExcerpt = (string)($check['excerpt'] ?? '');

    [, $windowed] = aiExcerptPageForModel($text, $token);
    $before = \HOAKit\AI\AiSpendLedger::requestSpentUsd();
    $t0 = microtime(true);
    $answer = aiExcerptAsk($client, $citation, $token, $text);
    $secs = round(microtime(true) - $t0, 1);
    $cost = \HOAKit\AI\AiSpendLedger::requestSpentUsd() - $before;
    if ($answer['error'] !== '' && !$answer['found'] && $answer['page_kind'] === '') {
        $results[] = $row + ['error' => 'AI: ' . $answer['error'], 'cost' => $cost];
        continue;
    }
    $aiFound = $answer['found'];
    $loc = ['start_ok' => $answer['verified'], 'end_ok' => $answer['verified'], 'span' => $answer['span']];
    $row += [
        'windowed' => $windowed, 'seconds' => $secs, 'cost' => round($cost, 5),
        'code_found' => $codeFound, 'code_reason' => $codeFound ? '' : (string)($check['reason'] ?? ''),
        'ai_found' => $aiFound, 'ai_page_kind' => (string)($answer['page_kind'] ?? ''),
        'ai_start_verified' => $loc['start_ok'], 'ai_end_verified' => $loc['end_ok'],
        'version_note' => (string)$answer['version_note'],
        'code_excerpt_head' => mb_substr(aiExcerptNorm($codeExcerpt), 0, 160), 'code_excerpt_tail' => mb_substr(aiExcerptNorm($codeExcerpt), -160),
        'ai_span_head' => mb_substr($loc['span'], 0, 160), 'ai_span_tail' => mb_substr($loc['span'], -160),
        'ai_quotes' => ['start' => $answer['start_quote'], 'end' => $answer['end_quote']],
    ];
    if ($codeFound && $aiFound && $loc['start_ok']) $row['compare'] = aiExcerptCompare($codeExcerpt, $loc['span'], $cap);

    // Known cases: is each reading right?
    if ($case['set'] === 'known') {
        $judge = static function (bool $found, string $text) use ($case): bool {
            if (!$case['expect_found']) return !$found;
            if (!$found) return false;
            foreach ((array)($case['must_contain'] ?? []) as $p) if (stripos($text, $p) === false) return false;
            foreach ((array)($case['must_not_contain'] ?? []) as $p) if (stripos($text, $p) !== false) return false;
            return str_word_count($text) >= (int)($case['min_words'] ?? 0);
        };
        $row['code_correct'] = $judge($codeFound, aiExcerptNorm($codeExcerpt));
        $row['ai_correct'] = $judge($aiFound && $loc['start_ok'], $loc['span']);
    }
    $results[] = $row;
    fwrite(STDERR, sprintf("%2d/%d %-6s %-8s code=%s ai=%s%s  %.1fs  $%.4f\n", $n + 1, count($cases), $case['set'], substr((string)$case['label'], 0, 8),
        $codeFound ? 'found' : 'no', $aiFound ? ($loc['start_ok'] ? ($loc['end_ok'] ? 'found' : 'start-only') : 'UNVERIFIED') : 'no',
        isset($row['compare']) ? ' ' . $row['compare']['kind'] : '', $secs, $cost));
}

$summary = ['model' => $model, 'pages' => count($results), 'spent_usd' => round(\HOAKit\AI\AiSpendLedger::requestSpentUsd(), 4)];
if ($opts['out'] !== '') file_put_contents($opts['out'], json_encode(['summary' => $summary, 'results' => $results], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
echo json_encode($summary), "\n";
