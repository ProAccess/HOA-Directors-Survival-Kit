<?php

/** Statute text for the Report For Attorney is used only when it is shown to be whole. Offline. */
chdir(dirname(__DIR__, 2));
require_once 'docs_factory/config.php';
require_once 'docs_factory/utilities/build_statute_checks.php';

$passed = 0;
$check = static function (bool $ok, string $claim) use (&$passed): void {
    if (!$ok) throw new RuntimeException("FAILED: {$claim}");
    $passed++;
};
$rest = ' The board shall give each member written notice of the meeting, and the notice must state the date, time, place and subjects of the meeting in full.';
$page = "Contents\n101.05 Notice\n101.06 Quorum\n§ 101.05. Notice of meetings.\n(a) First.{$rest}\n(b) Second.{$rest}\n§ 101.06. Quorum.\n(a) Third.{$rest}";
$section = statuteCheckSection('us/zz', $page, '101.05');
$check($section['problem'] === '' && str_contains($section['text'], '(b) Second.') && !str_contains($section['text'], 'Third'),
    'a section runs from its heading to the next section, not from the contents list: ' . json_encode($section));
$check(statuteCheckSection('us/zz', $page, '101.07')['text'] === '', 'a section that is not on the page is not invented');

foreach ([
    "101.05 Notice.{$rest}" => '',
    "101.05 Notice. (a) One.{$rest} (b) Two.{$rest} (c) Three.{$rest}" => '',
    '101.05 Definitions. Title 1. Property and Conveyances » Subtitle II. Associations » Chapter 5. Meetings and Notice » Article 1. General Provisions » Notice » Definitions and Terms for This Whole Chapter' => 'heading',
    "101.05 Notice.{$rest} The resale certificate must contain a statement of:" => 'middle',
    "101.05 Notice. Sec. 5. (1)(a) One.{$rest} (b) Two.{$rest} (2) Three.{$rest}" => '',
    "101.05 Notice. (3) (4) Four.{$rest} (5) Five.{$rest}" => 'but no (1)',
    "101.05 Notice. (a) One.{$rest} (b) Two.{$rest} (d) Four.{$rest}" => 'missing before (d)',
    "101.05 Notice. (a) Except as provided by Subsection (c), one.{$rest}" => 'missing',
    "101.05 Notice. (a) Except as provided by Subsection (c) of Section 9, one.{$rest}" => '',
    "101.05 Notice.{$rest} Privacy Policy" => 'menus',
    '101.05 (Effective until ' . date('F j, Y', strtotime(nextLawChangeRecheck(time()))) . ") Notice.{$rest}" => strtotime(nextLawChangeRecheck(time())) < time() + 60 * 86400 ? 'ends' : '',
] as $text => $expected) {
    $problem = statuteCheckProblem($text);
    $check($expected === '' ? $problem === '' : str_contains($problem, $expected), "\"{$text}\" gives: {$problem}");
}

foreach (['History: 1978, Act 59, Eff. July 1, 1978', 'Amended by Chapter 218, 2021 General Session', '68c3203v Cross References. Section 3203 is referred to', '76 Del. Laws, c. 422, § 2; §', 'SUBARTICLE D Officers', 'Page 3'] as $note) {
    $check(statuteCheckTrim("101.05 Notice.{$rest} {$note}") === "101.05 Notice.{$rest}", "\"{$note}\" is not part of the law");
}
$check(statuteCheckTrim("101.05 Notice.{$rest} Chapter 7 of this title and its history: both apply.") === "101.05 Notice.{$rest} Chapter 7 of this title and its history: both apply.", 'law that mentions a chapter is kept');
foreach (['356-B:40-a' => 'Section 356-B:40-a', '8B-21' => '46:8B-21', '27-30-130' => 'SECTION 27-30-130.', '13' => 'Section 13'] as $token => $heading) {
    $following = strtr($heading, [$token => strtr($token, ['40-a' => '41', '21' => '22', '130' => '140', '13' => '14'])]);
    $section = statuteCheckSection('us/zz', "{$heading} Notice.\n{$rest}\n{$following} Quorum.\n(a) Third.{$rest}", (string)$token);
    $check($section['problem'] === '' && !str_contains($section['text'], 'Third'), "headings such as \"{$heading}\" are read: " . json_encode($section));
}
$check(statuteCheckUrlProblem('https://law.lis.virginia.gov/vacode/55.1-1959/') === '' && statuteCheckUrlProblem('https://law.justia.com/codes/new-jersey/title-46/') === '', 'official pages and word-for-word copies are used');
$check(str_contains(statuteCheckUrlProblem('https://www.example.co/maryland-homeowners-association-act'), 'word-for-word'), 'a site that may summarize the law is not');
$check(str_contains(statuteCheckUrlProblem('https://mgaleg.maryland.gov/2022RS/Statute_Web/grp/11B-111.pdf'), 'older edition')
    && statuteCheckUrlProblem('https://le.utah.gov/xcode/C57-8a-S227_2026050620260506.pdf') === '', 'nor is an old edition');

$check(statuteCheckOfficialUrl('us/mt', 'Mont. Code Ann. § 70-23-607', '70-23-607') === 'https://archive.legmt.gov/bills/mca/title_0700/chapter_0230/part_0060/section_0070/0700-0230-0060-0070.html'
    && str_contains(statuteCheckOfficialUrl('us/md', 'Md. Code, Real Property § 11B-111', '11B-111'), 'article=grp&section=11B-111&'), 'the state\'s own page is found from the citation');
$pages = sys_get_temp_dir() . '/statute-pages-' . getmypid();
mkdir($pages);
$wanted = [];
foreach (range(1, 7) as $n) {
    $url = "https://example.gov/{$n}" . ($n === 7 ? '#same' : '');
    file_put_contents("{$pages}/" . sha1(strtok($url, '#')) . '.json', json_encode(["Site menu\n(1)\nLaw number {$n}."]));
    file_put_contents("{$pages}/" . sha1("special|{$url}|x") . '.json', '""');
    $wanted[] = [$url, 'x'];
}
$check(statuteCheckPages($wanted, $pages)['https://example.gov/2|x'] === ["(1)\nLaw number 2."], 'lines every page shares are dropped, but never a subdivision number');
array_map('unlink', glob("{$pages}/*"));
rmdir($pages);

$check(statuteCheckAppliesTo('condominium') === ['condo'] && statuteCheckAppliesTo('poa') === ['homeowner'] && statuteCheckAppliesTo('cooperative') === ['coop']
    && statuteCheckAppliesTo('nonprofit_corp') === [] && statuteCheckAppliesTo('common_interest') === [], 'each act is limited to the associations it covers');
$check(statuteCheckIsLegacyAct('legacy_condominium', ['condominium']) && statuteCheckIsLegacyAct('horizontal_property', ['ucioa', 'horizontal_property'])
    && !statuteCheckIsLegacyAct('unit_ownership', ['unit_ownership']), 'an older act is set aside only where a newer one exists');
echo "{$passed} passed, 0 failed\n";
