<?php

/**
 * Citation -> statutory regime parsing, shared by the regime analyzer and the
 * regime-qualified discovery probe so the two cannot disagree about which act a
 * citation belongs to.
 *
 * A "regime" here is the act/chapter a section belongs to — Fla. Stat. ch. 718
 * (Condominium) vs ch. 720 (HOA), ORS ch. 94 (Planned Communities) vs ch. 100
 * (Condominium), RCW 64.90 (WUCIOA) vs 64.38 (older HOA Act). Jurisdictions routinely
 * govern the same topic through several of these depending on association type,
 * vintage, or incorporation status.
 */

require_once __DIR__ . '/citation_profile.php';

/**
 * Reduces a section token to the regime (act/chapter) it belongs to.
 *
 * Chapter depth varies by state: Florida numbers sections chapter.section (720.303 -> 720),
 * Washington title.chapter.section (64.90.410 -> 64.90), Colorado title-article-section
 * (38-33.3-303 -> 38-33.3). Collapsing everything to the first component would merge
 * Washington's WUCIOA and HOA Act, which are exactly the regimes this must separate.
 *
 * Known limitation: Virginia puts the Property Owners' Association Act (55.1-1800..1836)
 * and the Condominium Act (55.1-1900+) in the SAME chapter, so this returns 55.1 for both
 * and under-reports Virginia. California section numbers (4775) carry no chapter component
 * at all, so every section becomes its own "regime" — meaningless there.
 */
function citationRegimeKey(string $token, string $codeName): string
{
    $prefix = $codeName !== '' ? $codeName . '|' : '';

    if (str_contains($token, '-')) {
        $parts = explode('-', $token);
        // a-b-c (CO 38-33.3-303) keeps two components; a-b (AZ 33-1804) keeps one.
        $chapter = count($parts) >= 3 ? $parts[0] . '-' . $parts[1] : $parts[0];
        return $prefix . $chapter;
    }

    $parts = explode('.', $token);
    if (count($parts) >= 3) return $prefix . $parts[0] . '.' . $parts[1];
    return $prefix . $parts[0];
}

/** Distinguishes same-numbered chapters in different codes (Tex. Prop. 22 vs Bus. Orgs. 22); the names come from the state's citation profile. */
function citationCodeName(string $citation, string $jKey = ''): string
{
    return citationCodeNameFor($citation, $jKey);
}

/**
 * Removes numbers that are not section references before section parsing.
 *
 * extractCitedSectionTokens()'s bare 3-6 digit branch reads any loose number as a section,
 * so two things in real citation text have to go first:
 *   - parenthesised years, e.g. "ORS 65.357 (2023)" -> token "2023"
 *   - currency amounts, e.g. "revenues of $500,000 or more" -> tokens "500" and "000"
 * Both appear routinely because threshold statutes state their thresholds in dollars.
 *
 * Years are restricted to 1900-2099 inside parentheses, and currency must carry a leading
 * '$', so ordinary section numbers (Cal. Civ. 4775, Fla. Stat. 720.303) survive untouched.
 */
function citationStripNonSectionNumbers(string $citation, string $jKey = ''): string
{
    // Act prefixes (Illinois "765 ILCS 160/") name a chapter and act, and read as sections cut sources down to "§ 765".
    $clean = citationWithoutActPrefixes($citation, $jKey);
    $clean = preg_replace('/\((?:19|20)\d{2}\)/', ' ', $clean) ?? $clean;
    return preg_replace('/\$\s?[\d,]+(?:\.\d+)?/', ' ', $clean) ?? $clean;
}

/**
 * Every distinct regime a citation touches. More than one means the citation spans
 * parallel acts — the observable symptom of one-slot-per-topic schema pressure.
 *
 * @return string[] sorted, unique regime keys
 */
function citationRegimeKeys(string $citation, string $jKey = ''): array
{
    $citation = citationStripNonSectionNumbers($citation, $jKey);
    $tokens = extractCitedSectionTokens($citation);
    $codeNameGlobal = citationCodeName($citation, $jKey);

    $regimes = [];
    foreach ($tokens as $token) {
        // A citation naming several codes needs the code resolved per segment, so attribute
        // each token to the nearest code name appearing before it in the citation string.
        $pos = strpos($citation, $token);
        $before = $pos === false ? $citation : substr($citation, 0, $pos);
        $codeName = citationLastCodeNameIn($before, $jKey) ?: $codeNameGlobal;
        $regimes[citationRegimeKey($token, $codeName)] = true;
    }

    // array_keys() coerces numeric-string keys to integers ('94' -> 94), which then fails
    // any strict comparison against the string regime keys used everywhere else.
    $regimes = array_map('strval', array_keys($regimes));
    sort($regimes);
    return $regimes;
}

/**
 * Regimes that apply IN ADDITION to the association-type regime rather than instead of it.
 *
 * A state's nonprofit corporation act governs an incorporated association alongside its
 * condominium or HOA act, and the association-type statute often incorporates the corporate
 * standard by cross-reference (ORS 94.640 expressly adopts the ORS 65.357 standard of care).
 * Seeing one of these next to the expected regime is correct law, not cross-contamination,
 * so scoring must not count it as a miss.
 *
 * @return string[]
 */
function citationRegimeOverlays(string $jKey): array
{
    static $overlays = [
        'us/or' => ['65'],
        'us/fl' => ['617'],
        'us/tx' => ['BusOrgs|22'],
        'us/wa' => ['24.03A'],
        'us/co' => ['7-121'],
        'us/nv' => ['82'],
        'us/az' => ['10-33'],
    ];

    return $overlays[$jKey] ?? [];
}

/**
 * Section-level fingerprint of a citation, including subsection markers.
 *
 * Regime keys resolve to the act (chapter), which is the right grain for "which statute
 * governs" but blind to threshold axes: association size and budget usually select a
 * different SUBSECTION of the same section (Fla. Stat. 720.303(7)(a) vs (7)(d)), so a
 * chapter-level comparison would call those identical. This keeps the section number and
 * any trailing parenthetical subsections, so "720.303(7)(a)" and "720.303(7)(d)" differ.
 *
 * @return string[] sorted, unique section signatures
 */
function citationSectionSignature(string $citation, string $jKey = ''): array
{
    $clean = citationStripNonSectionNumbers($citation, $jKey);

    if (!preg_match_all(
        '/(?:(?:§+\s*|\bSection\s+)(\d{1,4}-[A-Za-z]{1,3})\b|\b(\d+[A-Za-z]?(?:[.\-]\d+[A-Za-z]?)+|\d{3,6}[A-Za-z]?)\b)((?:\s*\([0-9a-zA-Z]{1,4}\))*)/u',
        $clean,
        $matches,
        PREG_SET_ORDER
    )) {
        return [];
    }

    $out = [];
    foreach ($matches as $m) {
        $section = ($m[1] ?? '') !== '' ? $m[1] : (string)($m[2] ?? '');
        $out[$section . preg_replace('/\s+/', '', (string)($m[3] ?? ''))] = true;
    }

    $out = array_map('strval', array_keys($out));
    sort($out);
    return $out;
}

/**
 * The code each of citationSectionSignature()'s sections is cited in: the nearest code name before it, else
 * the one the citation names anywhere, else ''. "Cal. Civ. Code § 4100; Cal. Corp. Code § 5047" gives
 * 4100 => Civ, 5047 => Corp.
 *
 * @return array<string,string> section signature => code-name label
 */
function citationSectionCodes(string $citation, string $jKey = ''): array
{
    $clean = citationStripNonSectionNumbers($citation, $jKey);
    $global = citationCodeName($clean, $jKey);
    $out = [];
    foreach (citationSectionSignature($citation, $jKey) as $section) {
        $bare = (string)preg_replace('/\(.*$/', '', $section);
        $code = '';
        if ($bare !== '' && preg_match('/(?<![\d.\-A-Za-z])' . preg_quote($bare, '/') . '(?![\d.\-A-Za-z])/', $clean, $m, PREG_OFFSET_CAPTURE)) {
            $code = citationLastCodeNameIn(substr($clean, 0, (int)$m[0][1]), $jKey);
        }
        $out[$section] = $code !== '' ? $code : $global;
    }
    return $out;
}

/** Human-readable regime labels. Readability only — analysis works on raw keys. */
function citationRegimeLabels(string $jKey): array
{
    static $labels = [
        'us/fl' => [
            '718' => 'Condominium Act',
            '719' => 'Cooperative Act',
            '720' => 'Homeowners Association Act',
            '617' => 'Not For Profit Corporation Act',
            '723' => 'Mobile Home Park Act',
        ],
        'us/tx' => [
            'Prop|82'    => 'Condominium (TUCA)',
            'Prop|81'    => 'Condominium (pre-1994)',
            'Prop|202'   => 'Restrictive Covenants (general)',
            'Prop|204'   => 'Restrictive Covenants (Harris County)',
            'Prop|207'   => 'POA Disclosure',
            'Prop|209'   => 'Residential POA Protection Act',
            'BusOrgs|22' => 'Nonprofit Corporation',
        ],
        'us/wa' => [
            '64.90'  => 'WUCIOA (newer communities)',
            '64.38'  => 'Homeowners Associations Act (older)',
            '64.34'  => 'Condominium Act',
            '64.32'  => 'Horizontal Property Regimes Act',
            '24.03A' => 'Nonprofit Corporation Act',
        ],
        'us/or' => [
            '94'  => 'Planned Communities Act',
            '100' => 'Condominium Act',
            '65'  => 'Nonprofit Corporation Act',
        ],
        'us/co' => [
            '38-33.3' => 'CCIOA',
            '38-33'   => 'Condominium Ownership Act',
            '7-121'   => 'Nonprofit Corporation Act',
        ],
        'us/nv' => [
            '116'  => 'Common-Interest Ownership (CIC)',
            '116B' => 'Condo Hotels',
            '82'   => 'Nonprofit Corporations',
        ],
        'us/az' => [
            '33-18' => 'Planned Communities',
            '33-12' => 'Condominium Act',
            '10-33' => 'Nonprofit Corporation Act',
        ],
    ];

    return $labels[$jKey] ?? [];
}

// ── CLI inspector ────────────────────────────────────────────────────────────
// Guarded so that including this library never executes anything. Exists because every
// registry and metric defect so far has come down to "what does the parser actually see in
// this citation string?", which previously needed a throwaway script each time.
//
//   php docs_factory/utilities/citation_regimes.php --explain="Fla. Stat. 720.303(7)(a)"
//   php docs_factory/utilities/citation_regimes.php --explain="A.R.S. 33-1242" --jurisdiction=us/az
if (PHP_SAPI === 'cli' && isset($argv[0]) && realpath($argv[0]) === __FILE__) {
    require_once __DIR__ . '/legal_maint.php';

    $citation = '';
    $jKey = '';
    foreach (array_slice($argv, 1) as $arg) {
        if (str_starts_with($arg, '--explain=')) $citation = trim(substr($arg, 10), " \"'");
        if (str_starts_with($arg, '--jurisdiction=')) $jKey = trim(substr($arg, 15));
    }

    if ($citation === '') {
        fwrite(STDERR, "Usage: --explain=\"<citation>\" [--jurisdiction=us/xx]\n");
        exit(1);
    }

    printf("citation          %s\n", $citation);
    printf("after cleanup     %s\n", trim((string)preg_replace('/\s+/', ' ', citationStripNonSectionNumbers($citation, $jKey))));
    printf("section tokens    %s\n", json_encode(extractCitedSectionTokens(citationStripNonSectionNumbers($citation, $jKey))));
    printf("section signature %s\n", json_encode(citationSectionSignature($citation, $jKey)));
    printf("parts (act, sec.) %s\n", json_encode(citationParts($citation, $jKey)));
    printf("regime keys       %s\n", json_encode(citationRegimeKeys($citation, $jKey)));

    if ($jKey !== '') {
        $labels = citationRegimeLabels($jKey);
        foreach (citationRegimeKeys($citation) as $key) {
            printf("  %-12s %s\n", $key, $labels[$key] ?? '(unlabelled)');
        }
        printf("overlays          %s\n", json_encode(citationRegimeOverlays($jKey)));

        $registry = __DIR__ . '/regime_registry.php';
        if (is_file($registry)) {
            require_once $registry;
            printf("declared regimes  %s\n", json_encode(matchDeclaredRegimes($jKey, $citation)));
        }
    }
}
