<?php

/**
 * A state's citation habits are data in its registry entry, read by one parser.
 *
 * Before the profile, the section-heading prefixes (NRS, RCW, IC ...) and Illinois's "765 ILCS 160/"
 * strip were exceptions hardcoded in shared functions, found one failing state at a time. These
 * checks pin that the data reproduces what the hardcoded lists did, and that act-level matching works.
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

echo "A: heading prefixes come from the profiles\n";
foreach (['NRS 116.3103' => '116.3103', 'RCW 64.90.410' => '64.90.410', 'ORS 94.630' => '94.630', 'IC 32-25.5-3-3' => '32-25.5-3-3', 'HTMLPDF 64.90.530 Financial' => '64.90.530', 'F.S. 720.303 Meetings' => '720.303', 'G.S. 47F-3-102 Powers' => '47F-3-102'] as $heading => $want) {
    $check("'$heading' opens $want", sectionHeadingTokenAt($heading) === $want, sectionHeadingTokenAt($heading));
}
$check("anchoring still reads South Carolina's capitalised SECTION", (bool)preg_match(citedSectionHeadingRegex('27-30-130', false), 'SECTION 27-30-130. Fines'));
$check("Indiana's own profile reads 'IC'", sectionHeadingTokenAt('IC 32-25.5-3-3', 'us/in') === '32-25.5-3-3');
$check("Nevada's profile does not read Indiana's 'IC'", sectionHeadingTokenAt('IC 32-25.5-3-3', 'us/nv') === '');
$check('a heading regex built for one state carries only its prefixes', str_contains(citedSectionHeadingRegex('116.3103', false, 'us/nv'), 'NRS') && !str_contains(citedSectionHeadingRegex('116.3103', false, 'us/nv'), 'RCW'));
$check('a state with no profile still reads Sec. and the section sign', sectionHeadingTokenAt('Sec. 10.06.478. Conflicts.', 'us/ak') === '10.06.478' && sectionHeadingTokenAt('§ 4040. Notice', 'us/ca') === '4040');

echo "\nB: Illinois's act prefix is read by the profile\n";
$check('act and section are separated', citationParts('765 ILCS 160/1-35(d)', 'us/il') === [['act' => '765 ILCS 160', 'section' => '1-35(d)']], json_encode(citationParts('765 ILCS 160/1-35(d)', 'us/il')));
$check('an act-level cite has an act and no section', citationParts('Common Interest Community Association Act, 765 ILCS 160', 'us/il') === [['act' => '765 ILCS 160', 'section' => '']], json_encode(citationParts('Common Interest Community Association Act, 765 ILCS 160', 'us/il')));
$check('two acts in one citation each keep their own sections', citationParts('765 ILCS 160/1-35; 765 ILCS 605/22.1', 'us/il') === [['act' => '765 ILCS 160', 'section' => '1-35'], ['act' => '765 ILCS 605', 'section' => '22.1']], json_encode(citationParts('765 ILCS 160/1-35; 765 ILCS 605/22.1', 'us/il')));
$check('without a state key the same prefix is read', citationActs('765 ILCS 160/1-35') === ['765 ILCS 160']);
$check('a state with no act prefix has no acts', citationActs('Ind. Code § 32-25.5-3-3', 'us/in') === []);
$check('sections with no act prefix come back under no act', citationParts('Ind. Code § 32-25.5-3-3', 'us/in') === [['act' => '', 'section' => '32-25.5-3-3']], json_encode(citationParts('Ind. Code § 32-25.5-3-3', 'us/in')));

echo "\nC: acts match by identity, not by guessing from a section number\n";
$check("'765 ILCS 160/1-35' is the planned-community act", matchDeclaredRegimes('us/il', '765 ILCS 160/1-35') === ['planned_community'], json_encode(matchDeclaredRegimes('us/il', '765 ILCS 160/1-35')));
$check("'765 ILCS 605/22.1' is the condominium act", matchDeclaredRegimes('us/il', '765 ILCS 605/22.1') === ['condominium'], json_encode(matchDeclaredRegimes('us/il', '765 ILCS 605/22.1')));
$check('an act-level citation matches its act', matchDeclaredRegimes('us/il', 'Condominium Property Act, 765 ILCS 605') === ['condominium'], json_encode(matchDeclaredRegimes('us/il', 'Condominium Property Act, 765 ILCS 605')));
$entry = ['regimes' => [['key' => 'one', 'match' => ['acts' => ['765 ILCS 160']]]]];
$check('a proposed rule by act matches before it is saved', matchRegimesInEntry($entry, '765 ILCS 160/1-1', 'us/il') === ['one'], json_encode(matchRegimesInEntry($entry, '765 ILCS 160/1-1', 'us/il')));

echo "\nD: code names tell same-numbered chapters apart\n";
$check('Texas Property Code ch. 22 differs from Business Organizations Code ch. 22', citationRegimeKeys('Tex. Prop. Code § 22.001', 'us/tx') !== citationRegimeKeys('Tex. Bus. Orgs. Code § 22.001', 'us/tx'), json_encode([citationRegimeKeys('Tex. Prop. Code § 22.001', 'us/tx'), citationRegimeKeys('Tex. Bus. Orgs. Code § 22.001', 'us/tx')]));
$check('Texas chapter 209 is Prop|209', citationRegimeKeys('Tex. Prop. Code § 209.003', 'us/tx') === ['Prop|209'], json_encode(citationRegimeKeys('Tex. Prop. Code § 209.003', 'us/tx')));
$check('a state with no code names gives a plain chapter', citationRegimeKeys('Fla. Stat. § 720.303') === ['720'], json_encode(citationRegimeKeys('Fla. Stat. § 720.303')));

echo "\nE: a profile that cannot compile is dropped, not fatal\n";
$bad = citationNormalizeProfile(['heading_prefixes' => [' IC ', '', 'IC'], 'act_prefix' => '(unclosed', 'code_names' => ['X' => '[bad', 'Y' => 'ok']]);
$check('prefixes are trimmed and deduplicated', $bad['heading_prefixes'] === ['IC'], json_encode($bad['heading_prefixes']));
$check('a pattern that does not compile is dropped', $bad['act_prefix'] === '' && array_keys($bad['code_names']) === ['Y'], json_encode($bad));

echo "\nF: the registry validator accepts every profile on file\n";
$problems = regimeRegistryProblems();
$profileProblems = array_values(array_filter((array)($problems['errors'] ?? []), static fn($p): bool => str_contains((string)$p, 'citation_profile')));
$check('no citation_profile problems', $profileProblems === [], json_encode($profileProblems));

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
