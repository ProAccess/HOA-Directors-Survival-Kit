<?php

/**
 * An act's match rule must match the citations that belong to it.
 *
 * Indiana recorded `32-25-1` for the whole condominium article (Chapter 1 only) and `25` for the
 * homeowners act, whose sections begin `32-25.5-`. Neither matched a real citation, so on 2026-10-01
 * every Indiana source was auto-rejected as "the wrong body of law" - on an OCR'd PDF, but the same
 * would have happened on HTML. The trailing dash is what keeps `32-25-` (condominiums) from also
 * matching `32-25.5-` (homeowners): a bare `32-25` would claim both.
 *
 * Reads the live registry for Indiana only; the estate-wide audit is audit_act_matching.php, which
 * reports other states' mismatches without failing this suite.
 */

chdir(dirname(__DIR__, 2));
require_once 'docs_factory/config.php';
require_once 'docs_factory/utilities/legal_maint.php';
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

$match = static fn(string $citation): array => matchDeclaredRegimes('us/in', $citation);

echo "A: Indiana's homeowners act owns Article 25.5\n";
foreach (['Ind. Code § 32-25.5-3-3 (Annual budget)', 'IC 32-25.5-1-1', 'Ind. Code § 32-25.5-5-9'] as $c) {
    $check("$c -> planned_community", $match($c) === ['planned_community'], json_encode($match($c)));
}

echo "\nB: Indiana's condominium act owns Article 25, every chapter\n";
foreach (['IC 32-25-1-1', 'Ind. Code § 32-25-8-3', 'Ind. Code 32-25-4-1'] as $c) {
    $check("$c -> condominium", $match($c) === ['condominium'], json_encode($match($c)));
}

echo "\nC: the two acts are not confused with each other\n";
$check('a condominium section is not claimed by the homeowners act', !in_array('planned_community', $match('IC 32-25-8-3'), true));
$check('a homeowners section is not claimed by the condominium act', !in_array('condominium', $match('IC 32-25.5-3-3'), true));

echo "\nD: a citation outside both acts still matches neither\n";
$check('IC 32-21-1-1 (conveyances) matches no act', $match('IC 32-21-1-1') === [], json_encode($match('IC 32-21-1-1')));

echo "\nE: the other states corrected on 2026-10-01 match their real citations\n";
// Each rule was changed to agree with the span its own act records in plain words (citation_prefix).
$cases = [
    ['us/dc', 'D.C. Code § 42-1903.08(a)(11)', 'condominium'],
    ['us/dc', 'D.C. Official Code § 42-1904.11', 'condominium'],
    ['us/mn', 'Minn. Stat. § 515B.3-1151', 'common_interest'],
    ['us/mn', 'Minn. Stat. § 515B.4-116(c)', 'common_interest'],
    ['us/ma', 'M.G.L. c. 183A, § 12(d)', 'condominium'],
    ['us/ia', 'Iowa Code § 499B.14', 'common_interest'],
    ['us/nm', '47-7A-2 NMSA 1978', 'condominium'],
    ['us/pa', '68 Pa.C.S. § 3102', 'condominium'],
];
foreach ($cases as [$j, $citation, $act]) {
    $check("$j: $citation -> $act", in_array($act, matchDeclaredRegimes($j, $citation), true), json_encode(matchDeclaredRegimes($j, $citation)));
}
$check('Iowa: a nonprofit-corporation citation (chapter 504) falls under the nonprofit overlay only', matchDeclaredRegimes('us/ia', 'Iowa Code § 504.708') === ['nonprofit_corp'], json_encode(matchDeclaredRegimes('us/ia', 'Iowa Code § 504.708')));
$check('Minnesota: the nonprofit act (317A) falls under the nonprofit overlay only', matchDeclaredRegimes('us/mn', 'Minn. Stat. § 317A.251') === ['nonprofit_corp'], json_encode(matchDeclaredRegimes('us/mn', 'Minn. Stat. § 317A.251')));

echo "\nF: rules that matched only the first article of their act (fixed 2026-10-01)\n";
// Each rule matched its act's first section and missed its own recorded last section.
$cases = [
    ['us/wv', 'W. Va. Code § 36B-3-103', 'common_interest'],
    ['us/ri', 'R.I. Gen. Laws § 34-36.1-3.08', 'condominium'],
    ['us/mo', 'Mo. Rev. Stat. § 448.3-102(1)', 'condominium'],
    ['us/me', '33 M.R.S. § 1603-108', 'condominium'],
    ['us/la', 'La. R.S. 9:1124.107', 'condominium'],
    ['us/vt', '27A V.S.A. § 3-103', 'common_interest'],
    ['us/vt', '27A V.S.A. § 1-102', 'common_interest'],
    ['us/il', '765 ILCS 160/1-45', 'planned_community'],
    ['us/az', 'A.R.S. § 10-3722', 'nonprofit_corp'],
    ['us/mi', 'MCL 559.184a', 'condominium'],
];
foreach ($cases as [$j, $citation, $act]) {
    $check("$j: $citation -> $act", in_array($act, matchDeclaredRegimes($j, $citation), true), json_encode(matchDeclaredRegimes($j, $citation)));
}
$check('Vermont: the cooperative act (11 V.S.A. § 1584) is not also claimed by 27A', matchDeclaredRegimes('us/vt', '11 V.S.A. § 1584') === ['cooperative'], json_encode(matchDeclaredRegimes('us/vt', '11 V.S.A. § 1584')));
$check('Arizona: a business-corporation section (10-301) is not claimed by the nonprofit overlay', !matchDeclaredRegimes('us/az', 'A.R.S. § 10-301'), json_encode(matchDeclaredRegimes('us/az', 'A.R.S. § 10-301')));

echo "\nG: Illinois chapter and act numbers are not sections\n";
// The split read "765 ILCS 160/1-35" as three sections and retired every Illinois source as "§ 765".
$check('765 ILCS 160/1-35(d) has one section', citationSectionSignature('765 ILCS 160/1-35(d)') === ['1-35(d)'], json_encode(citationSectionSignature('765 ILCS 160/1-35(d)')));
$check('an act-level cite (765 ILCS 160) has no section', citationSectionSignature('Illinois Common Interest Community Association Act, 765 ILCS 160') === [], json_encode(citationSectionSignature('Illinois Common Interest Community Association Act, 765 ILCS 160')));
require_once 'docs_factory/utilities/source_split.php';
$check('a single-section Illinois cite is not split', sourceSplitPieces('us/il', '765 ILCS 160/1-35(d) (Common Interest Community Association Act)') === [], json_encode(sourceSplitPieces('us/il', '765 ILCS 160/1-35(d)')));

echo "\nH: acts added or corrected after the 2026-10-01 bootstrap runs\n";
$cases = [
    ['us/il', '765 ILCS 605/22.1', ['condominium']],
    ['us/md', 'Md. Code, Real Property § 11B-111.10', ['planned_community']],
    ['us/md', 'Md. Code, Real Prop. § 11-109', ['condominium']],
    ['us/me', '13-B M.R.S. § 718', ['nonprofit_corp']],
    ['us/me', '33 M.R.S. § 1603-108', ['condominium']],
    ['us/ks', 'K.S.A. 17-6304', ['nonprofit_corp']],
    ['us/ne', 'Neb. Rev. Stat. § 21-1951', ['nonprofit_corp']],
];
foreach ($cases as [$j, $citation, $want]) {
    $check("$j: $citation -> " . implode(',', $want), matchDeclaredRegimes($j, $citation) === $want, json_encode(matchDeclaredRegimes($j, $citation)));
}
// Flat sections repeat across Maine titles, so the 13-B rule must not reach Title 33.
$check('Maine: 33 M.R.S. § 576-A is not claimed by the nonprofit overlay', !in_array('nonprofit_corp', matchDeclaredRegimes('us/me', '33 M.R.S. § 576-A'), true), json_encode(matchDeclaredRegimes('us/me', '33 M.R.S. § 576-A')));
$check('range parser: "317A.001 to 317A.909" is not the range 1 to 317', regimeParseCitationRange('Minn. Stat. §§ 317A.001 to 317A.909') === null, json_encode(regimeParseCitationRange('Minn. Stat. §§ 317A.001 to 317A.909')));
$check('range parser: "765 ILCS 605/1 to 605/35" is not the range 1 to 605', regimeParseCitationRange('765 ILCS 605/1 to 605/35') === null, json_encode(regimeParseCitationRange('765 ILCS 605/1 to 605/35')));
$check('range parser: a plain range still parses', regimeParseCitationRange('RSMo 357.010 to 357.190') === ['min' => 357.01, 'max' => 357.19], json_encode(regimeParseCitationRange('RSMo 357.010 to 357.190')));

echo "\nA person's new act must not claim another act's sections\n";
$entry = ['regimes' => [['key' => 'condominium', 'label' => 'Chapter 183A: CONDOMINIUMS', 'match' => ['section_prefixes' => ['183A']]]], 'overlays' => []];
$short = regimeBuildActNode(['label' => 'Cooperative Housing Act', 'citation' => 'General Laws Chapter 157B Section 1-13', 'prefixes' => '1'], $entry, 'person:1', date('c'));
$check('a start that also opens another act\'s sections is refused', empty($short['ok']) && str_contains((string)($short['message'] ?? ''), '183A'), json_encode($short));
$long = regimeBuildActNode(['label' => 'Cooperative Housing Act', 'citation' => 'General Laws Chapter 157B Section 1-13', 'prefixes' => '157B'], $entry, 'person:1', date('c'));
$check('a start only this act\'s sections begin with is accepted', !empty($long['ok']), json_encode($long));

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
