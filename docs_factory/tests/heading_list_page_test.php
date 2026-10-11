<?php

/**
 * Pages that list section headings with no law under them (Virginia's /vacode/ chapters, Minnesota's /statutes/cite/
 * pages): told from pages of text by the page check's own test, never recorded as an act's text page, their headings
 * not catalogued as sections, and their text read from the page they link to. No network: pages are handed in.
 */

chdir(dirname(__DIR__, 2));
require_once 'docs_factory/config.php';
require_once 'docs_factory/utilities/legal_maint.php';
require_once 'docs_factory/utilities/document_ingest.php';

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
$law = static fn(string $subject): string => 'The board of directors of the association shall give each owner written notice of ' . $subject
    . ' at least ten days before the meeting, and the notice shall state the time, the place and the purpose of the meeting.';

echo "A: a list of headings is told from text\n";
$headings = [];
foreach (range(1800, 1807) as $n) $headings["55.1-$n"] = "§ 55.1-$n Definitions of terms";
$check('headings alone are a list', documentIngestPageIsHeadingList($headings));
$text = [];
foreach (range(1800, 1807) as $n) $text["55.1-$n"] = "§ 55.1-$n. " . $law("item $n");
$check('sections of law are not', !documentIngestPageIsHeadingList($text));
$mostly = $headings;
foreach (['55.1-1800', '55.1-1801'] as $k) $mostly[$k] = $text[$k];
$check('three quarters headings is still a list', documentIngestPageIsHeadingList($mostly));
$half = array_slice($headings, 0, 4, true) + array_slice($text, 4, 4, true);
$check('half and half is not (the page check decides each section)', !documentIngestPageIsHeadingList($half));
$check('too few sections are never called a list', !documentIngestPageIsHeadingList(array_slice($headings, 0, 4, true)));

echo "\nB: the link to a list's text\n";
$page = 'https://law.example.gov/vacode/title55.1/chapter19/';
$html = static fn(string ...$links): string => '<html><body>' . implode('', $links) . '</body></html>';
$a = static fn(string $label, string $href): string => '<a href="' . $href . '">' . $label . '</a>';
$check('"Read Chapter" leads to the whole chapter', documentIngestFullTextLink($page, $html($a('Read Chapter', '/vacodefull/title55.1/chapter19/'))) === 'https://law.example.gov/vacodefull/title55.1/chapter19/');
$check('"Full Chapter Text" does too', documentIngestFullTextLink('https://www.example.gov/statutes/cite/515B', $html($a('Full Chapter Text', '/statutes/cite/515B/full'))) === 'https://www.example.gov/statutes/cite/515B/full');
$check('an article\'s "Read all" is not the chapter', documentIngestFullTextLink($page, $html($a('Read all', '/vacodefull/title55.1/chapter19/article1/'))) === '');
$check('another chapter\'s link is not followed', documentIngestFullTextLink($page, $html($a('Read Chapter', '/vacodefull/title55.1/chapter5/'))) === '');
$check('another site\'s link is not followed', documentIngestFullTextLink($page, $html($a('Read Chapter', 'https://elsewhere.example/vacodefull/title55.1/chapter19/'))) === '');
$check('a page of text is preferred to a PDF', documentIngestFullTextLink($page, $html($a('Download Entire Chapter (PDF)', '/files/chapter19.pdf'), $a('Read Chapter', '/vacodefull/title55.1/chapter19/'))) === 'https://law.example.gov/vacodefull/title55.1/chapter19/');
$check('a PDF serves when it is all there is', documentIngestFullTextLink($page, $html($a('Download Entire Chapter (PDF)', '/files/chapter19.pdf'))) === 'https://law.example.gov/files/chapter19.pdf');
$check('a script link is ignored', documentIngestFullTextLink($page, $html($a('Read Chapter', 'javascript:void(0)'))) === '');
$check('a page whose address names no chapter offers nothing', documentIngestFullTextLink('https://law.example.gov/statutes/index.htm', $html($a('Read Chapter', '/statutes/full.htm'))) === '');

echo "\nC: the finder does not take a list for an act's text\n";
$va = 'us/va';
$listText = "Chapter 19. Condominium Act\n" . implode("\n", array_map(static fn(int $n): string => "§ 55.1-$n. Definitions of terms used in this chapter relating to condominiums and their regulation", range(1900, 1907)));
$fullText = "Chapter 19. Condominium Act\n" . implode("\n\n", array_map(static fn(int $n): string => "§ 55.1-$n. " . $law("matter $n"), range(1900, 1907)));
$pages = [
    'https://law.lis.virginia.gov/vacode/title55.1/chapter19/' => ['ok' => true, 'text' => $listText, 'html' => '<html><body>' . $listText . $a('Read Chapter', '/vacodefull/title55.1/chapter19/') . '</body></html>'],
    'https://law.lis.virginia.gov/vacodefull/title55.1/chapter19/' => ['ok' => true, 'text' => $fullText, 'html' => '<html><body>' . $fullText . '</body></html>'],
];
$fetch = static fn(string $url): array => $pages[$url] ?? ['ok' => false, 'text' => '', 'html' => ''];
$tokens = [];
$full = 'unset';
$carriesList = documentIngestPageCarriesAct($va, 'system', 'condominium', 'https://law.lis.virginia.gov/vacode/title55.1/chapter19/', $fetch, $tokens, $full);
$check('a list does not carry the act', $carriesList === false, json_encode($tokens));
$check('and says where the text is', $full === 'https://law.lis.virginia.gov/vacodefull/title55.1/chapter19/', (string)$full);
$carriesText = documentIngestPageCarriesAct($va, 'system', 'condominium', 'https://law.lis.virginia.gov/vacodefull/title55.1/chapter19/', $fetch, $tokens, $full);
$check('the page of text does', $carriesText === true, json_encode($tokens));
$check('with no full-text link to follow', $full === '');

echo "\nD: records made before lists were recognised\n";
$refused = static fn(string $reason): array => ['heading' => 'x', 'text_hash' => 'h', 'words' => 12, 'examined' => [], 'topics' => [], 'page' => ['contains' => false, 'reason' => $reason, 'checked_at' => date('c')]];
$headingReason = PAGE_CHECK_HEADING_ONLY_REASON . ', so there is nothing to rely on or to detect a later change in.';
$judged = ['heading' => 'y', 'text_hash' => 'h2', 'words' => 80, 'examined' => ['quorum'], 'topics' => ['quorum' => ['verdict' => 'yes']], 'page' => ['contains' => true, 'reason' => '', 'checked_at' => date('c')]];
$legacy = ['sections' => []];
foreach (range(1, 9) as $i) $legacy['sections'][(string)$i] = $refused($headingReason);
$check('most sections refused makes a record worth another look', documentIngestMayBeHeadingList($legacy));
$check('the stored verdict is recognised as heading-only', pageVerdictIsHeadingOnly($legacy['sections']['1']['page']) && !pageVerdictIsHeadingOnly($judged['page']));
$few = ['sections' => array_slice($legacy['sections'], 0, 4, true)];
$check('too few sections are left alone', !documentIngestMayBeHeadingList($few));
$healthy = ['sections' => ['1' => $judged, '2' => $judged, '3' => $judged, '4' => $judged, '5' => $judged, '6' => $refused('The official page shows this section as repealed.')]];
$check('a page that mostly verified is left alone', !documentIngestMayBeHeadingList($healthy));
$check('a contents list is left alone', !documentIngestMayBeHeadingList(['kind' => 'contents'] + $legacy));
$check('a page already recorded as a list is left alone', !documentIngestMayBeHeadingList(['heading_only' => true, 'too_few' => 9] + $legacy));
$check('a page looked at recently is not fetched again', !documentIngestMayBeHeadingList(['heading_list_checked' => date('c')] + $legacy));
$check('one looked at long ago is', documentIngestMayBeHeadingList(['heading_list_checked' => date('c', strtotime('-200 days'))] + $legacy));

echo "\nE: recording a list, and reading its text page instead\n";
$j = 'test/headinglist';
$listUrl = 'https://law.example.gov/vacode/title55.1/chapter19/';
$fullUrl = 'https://law.example.gov/vacodefull/title55.1/chapter19/';
$dir = systemBase() . '/jurisdictions/' . $j;
$prior = ['sections' => ['1' => $judged, '2' => $refused($headingReason), '3' => $refused($headingReason)]];
documentIngestSaveIndex($j, 'system', $listUrl, $prior);
$returned = documentIngestFullTextLink($listUrl, $html($a('Read Chapter', '/vacodefull/title55.1/chapter19/')));
documentIngestRecordHeadingList($j, 'system', $listUrl, $returned, 'Code', 9);
$doc = sectionIndexLoad($j, 'system')['documents'][$listUrl] ?? [];
$check('the full-text page is returned', $returned === $fullUrl, $returned);
$check('the page is recorded as a list, with where its text is', !empty($doc['heading_only']) && ($doc['full_text_url'] ?? '') === $fullUrl, json_encode(array_keys($doc)));
$check('the headings are not kept as sections', array_map('strval', array_keys((array)($doc['sections'] ?? []))) === ['1'], json_encode(array_keys((array)($doc['sections'] ?? []))));
$check('a judgment already made is kept', !empty($doc['sections']['1']['examined']));
$check('a list owes nothing for a year', !sectionIndexOwesWork($doc, ['quorum'], ['quorum']));
$cands = documentIngestCandidates($j, 'system', [$listUrl, 'https://law.example.gov/vacode/title55.1/chapter19']);
$urls = array_column($cands, 'url');
$check('the candidate is the text page, not the list', in_array($fullUrl, $urls, true) && !in_array($listUrl, $urls, true), json_encode($urls));
$check('a list reached under two spellings still has the one text page', count(array_keys($urls, $fullUrl, true)) === 1, json_encode($urls));

@unlink($dir . '/section_index.json');
@rmdir($dir);
@rmdir(dirname($dir));

echo "\nF: markup the tag stripper must not trip on\n";
$tricky = '<html><body><nav><a title=\'Chapter 18. Property Owners\' Association Act\' href="/x/">Prev</a></nav>'
    . '<section><b>§ 55.1-1901. Application and construction of chapter.</b><p>A. This chapter applies to all condominiums and to all horizontal property regimes or condominium projects.</p></section>'
    . '<script>if (a < b) { x = "<b>"; }</script><!-- <p>hidden</p> --></body></html>';
$blocks = documentIngestBlockText($tricky);
$check('text after an apostrophe in an attribute survives', str_contains($blocks, '§ 55.1-1901. Application and construction of chapter.') && str_contains($blocks, 'applies to all condominiums'), $blocks);
$check('a heading still starts its own line', (bool)preg_match('/^§ 55\.1-1901\./m', $blocks), $blocks);
$check('script and comments are not text', !str_contains($blocks, 'x =') && !str_contains($blocks, 'hidden'), $blocks);
$check('a less-than sign in prose is kept', str_contains(documentIngestBlockText('<p>If the amount is < 5 days, notice is not required.</p>'), 'amount is < 5 days'));

echo "\nG: a list whose section links lead to the text\n";
$links = implode('', array_map(static fn(int $n): string => '<li><a href="/vacode/title55.1/chapter19/section55.1-' . $n . '/">§ 55.1-' . $n . '. Definitions of terms used in this chapter relating to condominiums</a></li>', range(1900, 1907)));
$route = documentIngestHeadingListRoute('us/va', 'https://law.lis.virginia.gov/vacode/title55.1/chapter19/', '<html><body><ul>' . $links . '</ul></body></html>', 'Va. Code');
$check('with no whole-chapter link, the section links are the route', $route['full'] === '' && count($route['entries']) >= DOCUMENT_INGEST_MIN_SECTIONS, json_encode([$route['full'], count($route['entries'])]));
$route = documentIngestHeadingListRoute('us/va', 'https://law.lis.virginia.gov/vacode/title55.1/chapter19/', '<html><body>' . $a('Read Chapter', '/vacodefull/title55.1/chapter19/') . '<ul>' . $links . '</ul></body></html>', 'Va. Code');
$check('a whole-chapter link is preferred to them', $route['full'] === 'https://law.lis.virginia.gov/vacodefull/title55.1/chapter19/' && $route['entries'] === []);
$j2 = 'test/headinglist2';
$queued = 'https://law.example.gov/onecle/chapter-8a/index.html';
documentIngestSaveIndex($j2, 'system', $queued, ['sections' => ['1' => $judged, '2' => $refused($headingReason), '3' => $refused($headingReason)], 'heading_list_checked' => date('c')]);
documentIngestQueueContentsRead($j2, 'system', $queued);
$after = sectionIndexLoad($j2, 'system')['documents'][$queued];
$check('queued for reading: headings dropped, judgments kept', array_map('strval', array_keys($after['sections'])) === ['1'] && !empty($after['reread']));
$allJudged = ['sections' => ['1' => ['examined' => ['quorum'], 'topics' => [], 'words' => 80, 'read_by' => 2]]];
$check('a record holding only judged sections owes nothing', !sectionIndexOwesWork($allJudged, ['quorum'], []));
$check('the same record marked to be read again owes work', sectionIndexOwesWork($allJudged + ['reread' => true], ['quorum'], []));
$check('it is not recorded as a dead list', empty($after['heading_only']) && empty($after['heading_list_checked']));
$dir2 = systemBase() . '/jurisdictions/' . $j2;
@unlink($dir2 . '/section_index.json');
@rmdir($dir2);

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
