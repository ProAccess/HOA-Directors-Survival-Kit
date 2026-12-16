<?php

/**
 * A learned or AI-proposed link pattern is trusted for existence checks only after a strict,
 * free proof. Each case here is a way a pattern fooled the old single held-out test: Oregon's
 * ors0{chapter} (right for chapter 94, wrong for 100) and Connecticut's hard-coded chapter 828.
 * Containment and page text are injected, so no request leaves this machine.
 */

chdir(dirname(__DIR__, 2));
require_once 'docs_factory/config.php';
require_once 'docs_factory/utilities/url_pattern_learning.php';

$pass = 0;
$fail = 0;
$check = function (string $label, bool $ok, string $actual = '') use (&$pass, &$fail): void {
    echo ($ok ? '  PASS  ' : '  FAIL  ') . $label . ($ok || $actual === '' ? '' : "  ({$actual})") . "\n";
    $ok ? $pass++ : $fail++;
};

echo "A: learning chooses the template that rebuilds the links\n";
$oregon = [
    ['citation' => 'ORS 94.630', 'url' => 'https://www.oregonlegislature.gov/bills_laws/ors/ors094.html'],
    ['citation' => 'ORS 94.635', 'url' => 'https://www.oregonlegislature.gov/bills_laws/ors/ors094.html'],
    ['citation' => 'ORS 100.410', 'url' => 'https://www.oregonlegislature.gov/bills_laws/ors/ors100.html'],
    ['citation' => 'ORS 100.415', 'url' => 'https://www.oregonlegislature.gov/bills_laws/ors/ors100.html'],
];
$check('the padded chapter is offered as a piece', (sourceCitationUrlTokens('ORS 94.630')['chapter_padded3'] ?? '') === '094');
$learned = sourceInferUrlTemplateFromPairs($oregon);
$check('Oregon learns the padded template, not ors0{chapter}', str_contains($learned['template'], '{chapter_padded3}'), $learned['template']);
$check('support counts links rebuilt exactly', $learned['support'] === 4, (string)$learned['support']);

echo "\nB: ordering and range\n";
$check('decimal parts order as fractions', sourceSectionCompare('116.3102', '116.795') < 0);
$check('hyphen parts order as numbers', sourceSectionCompare('47F-3-9', '47F-3-10') < 0);
$ct828 = array_fill_keys(['47-200', '47-222', '47-244', '47-257', '47-295'], false);
$check('a section inside the listed span is in range', sourceSectionWithinListedRange($ct828, '47-250'));
$check('a section outside the listed span is not', !sourceSectionWithinListedRange($ct828, '47-68a'));

echo "\nC: the proof\n";
$real = ['94.630', '94.635', '100.410', '100.415', '720.305', '720.303', '718.111', '718.112'];
$contains = static function (string $url, string $citation) use ($real): bool {
    preg_match('/§ (\S+)/', $citation, $m);
    $section = $m[1] ?? '';
    if (!in_array($section, $real, true)) return false;
    // A page displays a section only when it is that section's page or its chapter's page.
    return str_contains($url, $section) || str_contains($url, 'ors' . str_pad(explode('.', $section)[0], 3, '0', STR_PAD_LEFT));
};
$orTests = [['citation' => 'ORS 94.630'], ['citation' => 'ORS 100.415']];
$chapterText = static fn(string $url): string => str_contains($url, 'ors094')
    ? 'ORS 94.625. A. ORS 94.630. B. ORS 94.635. C. ORS 94.640. D. ORS 94.645. E.'
    : 'ORS 100.405. A. ORS 100.410. B. ORS 100.415. C. ORS 100.420. D. ORS 100.425. E.';

$good = urlPatternProve(['template' => 'https://www.oregonlegislature.gov/bills_laws/ors/ors{chapter_padded3}.html'], $orTests, $contains, $chapterText);
$check('a correct whole-chapter pattern passes', $good['passed'], implode(' ', $good['reasons']));
$check('it is recognised as whole-chapter', $good['chapter_wide']);
$check('it is proven on both chapters', count($good['proven_chapters']) === 2);

$bad = urlPatternProve(['template' => 'https://www.oregonlegislature.gov/bills_laws/ors/ors0{chapter}.html'], $orTests, $contains, $chapterText);
$check('Oregon\'s ors0{chapter} fails on chapter 100', !$bad['passed']);

$echo = urlPatternProve(['template' => 'https://example.gov/search?q={section}'], [['citation' => '§ 720.305'], ['citation' => '§ 718.111']], static fn() => true, $chapterText);
$check('a site that answers any address fails the made-up section', !$echo['passed'] && str_contains(implode(' ', $echo['reasons']), 'made-up'));

$one = urlPatternProve(['template' => 'https://www.flsenate.gov/Laws/Statutes/2025/{section}'], [['citation' => '§ 720.305']], $contains, $chapterText);
$check('one unseen citation is not enough', !$one['passed']);

$perSection = urlPatternProve(['template' => 'https://www.flsenate.gov/Laws/Statutes/2025/{section}'], [['citation' => '§ 720.305'], ['citation' => '§ 718.111']], $contains, $chapterText);
$check('a per-section pattern passes but is not whole-chapter', $perSection['passed'] && !$perSection['chapter_wide']);

echo "\nD: when existence checks may use a pattern\n";
$check('an unproven pattern is never used', sourcePatternExistenceMode(['template' => 'x'], '720.305') === 'none');
$single = ['proof' => ['passed' => true, 'proven_chapters' => ['47'], 'chapter_wide' => true]];
$check('a pattern proven on one chapter is not used on another', sourcePatternExistenceMode($single, '33-1104') === 'none');
$check('it is used on the chapter it was proven on', sourcePatternExistenceMode($single, '47-257') === 'page');
$check('a proven whole-chapter pattern is used as a page', sourcePatternExistenceMode(['proof' => $good], '94.630') === 'page');
$check('a proven per-section pattern alone is discovery only', sourcePatternExistenceMode(['proof' => $perSection], '720.305') === 'none');

echo "\nE: proposals and test selection\n";
$v = urlPatternValidateProposal(['template' => 'https://www.flsenate.gov/Laws/Statutes/2025/{section}', 'index_template' => 'https://www.flsenate.gov/Laws/Statutes/2025/Chapter{chapter}'], 'www.flsenate.gov');
$check('a proposal on the official host is kept', $v['template'] !== '' && $v['index_template'] !== '');
$check('an unknown placeholder is refused', urlPatternValidateProposal(['template' => 'https://www.flsenate.gov/{statute}'], 'www.flsenate.gov')['template'] === '');
$check('another host is refused', urlPatternValidateProposal(['template' => 'https://law.justia.com/{section}'], 'www.flsenate.gov')['template'] === '');
$check('a made-up section keeps its chapter', urlPatternFakeSection('47F-3-102') === '47F-3-99999' && urlPatternFakeSection('116.3102') === '116.999999');
[$training, $tests] = urlPatternSplitPairs($oregon);
$testChapters = array_unique(array_map(static fn($t) => sourceSectionChapter(sourceExtractPrimarySectionToken($t['citation'])), $tests));
$check('tests are drawn from every chapter', count($testChapters) === 2);

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
