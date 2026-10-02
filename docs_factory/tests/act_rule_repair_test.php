<?php

/**
 * Act-matching rules repair themselves: derived from both ends of the act's own span, corrected
 * when they miss it, and merged when one act was recorded twice. Replays the faults fixed by hand
 * on 2026-10-01, against copies of the entries as they were, so nothing is fetched or written.
 */

chdir(dirname(__DIR__, 2));
require_once 'docs_factory/config.php';
require_once 'docs_factory/utilities/regime_registry.php';

$pass = 0;
$fail = 0;
$check = function (string $label, bool $ok, string $got = '') use (&$pass, &$fail) {
    if ($ok) {
        $pass++;
        echo "  PASS  $label\n";
    } else {
        $fail++;
        echo "  FAIL  $label  -> $got\n";
    }
};

echo "A: rules derived from both ends of the span\n";
$cases = [
    ['W. Va. Code §36B-1-101 to §36B-4-120', ['section_prefixes' => ['36B-1-', '36B-2-', '36B-3-', '36B-4-']]],
    ['R.I. Gen. Laws § 34-36.1-1.01 to § 34-36.1-4.20', ['section_prefixes' => ['34-36.1-1.', '34-36.1-2.', '34-36.1-3.', '34-36.1-4.']]],
    ['RSMo 448.1-101 to 448.4-120', ['section_prefixes' => ['448.1-', '448.2-', '448.3-', '448.4-']]],
    ['33 M.R.S. §1601-101 to §1604-118', ['section_prefixes' => ['1601-', '1602-', '1603-', '1604-']]],
    ['27A V.S.A. § 1-101 to § 4-118', ['section_prefixes' => ['1-', '2-', '3-', '4-']]],
    ['Minn. Stat. §§ 515B.1-101 to 515B.4-118', ['section_prefixes' => ['515B.1-', '515B.2-', '515B.3-', '515B.4-']]],
    // Names its article, not a section; the article number is still a usable stem.
    ['IC 32-25.5 (Article 25.5, Chapters 1 through 5)', ['section_prefixes' => ['32-25.']]],
    ['Md. Code, Corps. & Ass\'ns §§ 5-201 et seq.', []],
    ['K.S.A. 17-6001 et seq.', []],
    ['Title 13-B, §101 - §1406', ['section_ranges' => [['min' => 101.0, 'max' => 1406.0]]]],
    ['O.C.G.A. §§ 14-3-101 to 14-3-1703', ['section_ranges' => [['min' => '14-3-101', 'max' => '14-3-1703']]]],
    ['Ark. Code Ann. § 18-13-101 et seq.', ['section_prefixes' => ['18-13-']]],
];
foreach ($cases as [$span, $want]) {
    $got = regimeRuleFromSpan($span);
    $check("$span", $got == $want, json_encode($got));
}

echo "\nB: a rule that misses its own span is corrected\n";
$wv = ['regimes' => [[
    'key' => 'common_interest',
    'label' => 'UCIOA',
    'citation_prefix' => 'W. Va. Code §36B-1-101 to §36B-4-120',
    'match' => ['section_prefixes' => ['36B-1']],
    'evidence' => [['authority' => 'W. Va. Code §36B-1-201']],
]]];
$r = regimeRepairEntry($wv, ['W. Va. Code § 36B-3-103']);
$check('West Virginia corrected to articles 1 to 4', ($r['entry']['regimes'][0]['match'] ?? []) == ['section_prefixes' => ['36B-1-', '36B-2-', '36B-3-', '36B-4-']], json_encode($r['entry']['regimes'][0]['match'] ?? []));
$check('the previous rule is kept', ($r['entry']['regimes'][0]['match_replaced']['previous'] ?? []) == ['section_prefixes' => ['36B-1']]);
$check('one change reported', count($r['changes']) === 1, json_encode($r['changes']));

echo "\nC: a correction that would take another act's citations is left for review\n";
$clash = ['regimes' => [
    ['key' => 'condominium', 'label' => 'Condo', 'citation_prefix' => '§ 47-1-101 to § 47-9-120', 'match' => ['section_prefixes' => ['47-1-']]],
    ['key' => 'planned_community', 'label' => 'HOA', 'citation_prefix' => '§ 47-9-101 to § 47-9-120', 'match' => ['section_ranges' => [['min' => '47-9-101', 'max' => '47-9-120']]]],
]];
$r = regimeRepairEntry($clash, ['§ 47-9-105']);
$check('not applied', ($r['entry']['regimes'][0]['match'] ?? []) == ['section_prefixes' => ['47-1-']], json_encode($r['entry']['regimes'][0]['match'] ?? []));
$check('reported as unresolved', count($r['unresolved']) === 1 && !$r['changes'], json_encode($r));

echo "\nD: one act recorded twice with the same rule becomes one act\n";
$vt = ['regimes' => [
    ['key' => 'condominium', 'label' => 'UCIOA (1994)', 'citation_prefix' => '27A V.S.A. § 1-101 et seq.', 'match' => ['section_prefixes' => ['1']], 'covers_association_types' => ['condominium'], 'bootstrap_status' => 'unverified_text_unreadable', 'evidence' => [['authority' => '27A V.S.A. § 1-102', 'url' => 'a']]],
    ['key' => 'planned_community', 'label' => 'Vermont CIOA', 'citation_prefix' => '27A V.S.A. § 1-101 to § 4-118', 'match' => ['section_prefixes' => ['1']], 'covers_association_types' => ['planned_community'], 'bootstrap_status' => 'verified', 'evidence' => [['authority' => '27A V.S.A. § 1-201', 'url' => 'b']]],
    ['key' => 'cooperative', 'label' => 'Coop', 'citation_prefix' => '11 V.S.A. §§ 1581–1610', 'match' => ['section_ranges' => [['min' => 1581, 'max' => 1610]]], 'covers_association_types' => ['cooperative']],
]];
$r = regimeRepairEntry($vt, ['11 V.S.A. § 1584']);
$keys = array_column($r['entry']['regimes'], 'key');
$check('two acts left', $keys === ['common_interest', 'cooperative'], json_encode($keys));
$merged = $r['entry']['regimes'][0];
$check('it covers both association types', $merged['covers_association_types'] === ['planned_community', 'condominium'] || $merged['covers_association_types'] === ['condominium', 'planned_community'], json_encode($merged['covers_association_types']));
$check('the verified record was kept as the base', $merged['label'] === 'Vermont CIOA', (string)$merged['label']);
$check('its rule now covers articles 1 to 4', $merged['match'] == ['section_prefixes' => ['1-', '2-', '3-', '4-']], json_encode($merged['match']));
$check('the cooperative act no longer collides', matchRegimesInEntry($r['entry'], '11 V.S.A. § 1584') === ['cooperative'], json_encode(matchRegimesInEntry($r['entry'], '11 V.S.A. § 1584')));

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
