<?php

/**
 * Massachusetts cites by chapter and a small section number ("M.G.L. c. 157B, § 5"), which the section readers
 * took for "section 157B". A state's citation profile now marks it chapter-scoped, so the section is the small
 * number, a chapter page's "Section 1 ... Section 13" links are its sections, and its pages are built per section.
 * Offline: no page is fetched.
 */

chdir(dirname(__DIR__, 2));
require_once 'docs_factory/config.php';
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

echo "A: the section is the number after the section sign\n";
$check('c. 183A, § 12(d) is section 12 of chapter 183A', citationChapterSections('M.G.L. c. 183A, § 12(d) (By-laws)', 'us/ma') === [['chapter' => '183A', 'section' => '12', 'token' => '12']], json_encode(citationChapterSections('M.G.L. c. 183A, § 12(d)', 'us/ma')));
$check('a lettered section keeps its letter', citationVerificationTokens('M.G.L. c. 180, § 6C (Directors)') === ['6C'], json_encode(citationVerificationTokens('M.G.L. c. 180, § 6C')));
$check('the primary section is the small number', sourceExtractPrimarySectionToken('M.G.L. c. 157B, § 5') === '5', sourceExtractPrimarySectionToken('M.G.L. c. 157B, § 5'));
$check('another state still verifies the number it cites', citationVerificationTokens('Fla. Stat. § 720.303') === ['720.303'], json_encode(citationVerificationTokens('Fla. Stat. § 720.303')));
$check('a state that is not chapter-scoped reads no chapter and section', citationChapterSections('Ch. 718, § 303', 'us/fl') === []);
$check('a citation of a whole chapter names no section', citationChapterSections('M.G.L. c. 157B', 'us/ma') === []);
foreach ([
    'Mass. Gen. Laws ch. 183A, § 6 (Common profits and expenses; lien)' => ['183A', '6'],
    'Mass. Gen. Laws ch. 183A, § 6(a)(i) (Common profits and expenses; lien)' => ['183A', '6'],
    'Mass. Gen. Laws ch. 183A, § 10(b)(5)' => ['183A', '10'],
    'Mass. Gen. Laws ch. 180, § 6C (Directors, officers or incorporators)' => ['180', '6C'],
    'Mass. Gen. Laws Ann. ch. 183A, § 6' => ['183A', '6'],
    'Massachusetts General Laws, chapter 183A, section 6' => ['183A', '6'],
    'G.L. c. 183A, § 6' => ['183A', '6'],
    'Mass. G.L. c.183A §6' => ['183A', '6'],
] as $cite => [$chapter, $section]) {
    $got = citationChapterSections($cite, 'us/ma');
    $check('"' . $cite . '" is section ' . $section . ' of chapter ' . $chapter, count($got) === 1 && $got[0]['chapter'] === $chapter && $got[0]['section'] === $section, json_encode($got));
    $check('  and the page must show section ' . $section, citationVerificationTokens($cite) === [$section], json_encode(citationVerificationTokens($cite)));
}
$check('a chapter written the long way, with no section, still names none', citationChapterSections('Mass. Gen. Laws ch. 183A', 'us/ma') === []);
$check('Mass. Gen. Laws § 6 of chapter 183A builds its official page', sourceOfficialUrlForCitation('us/ma', 'Mass. Gen. Laws ch. 183A, § 6') === 'https://malegislature.gov/Laws/GeneralLaws/Chapter183A/Section6', sourceOfficialUrlForCitation('us/ma', 'Mass. Gen. Laws ch. 183A, § 6'));

echo "\nB: the chapter still decides which act a citation belongs to\n";
$check('c. 183A files under condominium', matchDeclaredRegimes('us/ma', 'M.G.L. c. 183A, § 5') === ['condominium'], json_encode(matchDeclaredRegimes('us/ma', 'M.G.L. c. 183A, § 5')));
$check('c. 157B files under cooperative', matchDeclaredRegimes('us/ma', 'M.G.L. c. 157B, § 5') === ['cooperative'], json_encode(matchDeclaredRegimes('us/ma', 'M.G.L. c. 157B, § 5')));

echo "\nC: a section's page is built from its chapter and section\n";
$check('the section page', sourceOfficialUrlForCitation('us/ma', 'M.G.L. c. 183A, § 12(d)') === 'https://malegislature.gov/Laws/GeneralLaws/Chapter183A/Section12', sourceOfficialUrlForCitation('us/ma', 'M.G.L. c. 183A, § 12(d)'));
$check('a section of another chapter in the same citation is not swapped in', sourceOfficialUrlForSection('us/ma', 'M.G.L. c. 183A, § 12', '99') === '');

echo "\nD: a chapter page is read section by section\n";
$url = 'https://malegislature.gov/Laws/GeneralLaws/PartI/TitleXXII/Chapter157B';
$designation = documentIngestDesignation('us/ma', 'system', $url);
$check('the page\'s own address names the chapter', $designation === 'M.G.L. c. 157B', $designation);
$check('a section is cited with a comma', documentIngestCitation($designation, '5') === 'M.G.L. c. 157B, § 5', documentIngestCitation($designation, '5'));
$check('a run of sections is cited as a range', documentIngestRunCitation($designation, '1', '3') === 'M.G.L. c. 157B, §§ 1 to 3', documentIngestRunCitation($designation, '1', '3'));
$check('a contents label opens a section', documentIngestEntryParts('us/ma', "Section 1\nPurpose of chapter") === ['1', 'Purpose of chapter'], json_encode(documentIngestEntryParts('us/ma', "Section 1\nPurpose of chapter")));
$check('a bare number is not a section', documentIngestEntryParts('us/ma', '13 Definitions') === ['', ''], json_encode(documentIngestEntryParts('us/ma', '13 Definitions')));
$check('another state still refuses a bare small number', documentIngestEntryParts('us/fl', 'Section 5 Definitions') === ['', ''], json_encode(documentIngestEntryParts('us/fl', 'Section 5 Definitions')));

$html = '<html><body><table>'
    . '<tr><td><a href="/Laws/GeneralLaws/PartI/TitleXXII/Chapter157B/Section1">Section 1</a></td><td>Purpose of chapter</td></tr>'
    . '<tr><td><a href="/Laws/GeneralLaws/PartI/TitleXXII/Chapter157B/Section2">Section 2</a></td><td>Application of chapter</td></tr>'
    . '<tr><td><a href="/Laws/GeneralLaws/PartI/TitleXXII/Chapter157B/Section13">Section 13</a></td><td>Short title</td></tr>'
    . '</table></body></html>';
$entries = documentIngestContentsEntries('us/ma', $url, $html, $designation);
$check('every listed section is an entry with its title and page', array_map('strval', array_keys($entries)) === ['1', '2', '13'] && $entries[2]['title'] === 'Application of chapter' && str_ends_with($entries[13]['url'], '/Chapter157B/Section13'), json_encode($entries));

echo "\nE: New Hampshire cites 'RSA 356-B:45', and its pages head the section the same way\n";
$check('the section token carries its chapter', citationVerificationTokens('N.H. Rev. Stat. Ann. § 356-B:45 (Liabilities)') === ['356-B:45'], json_encode(citationVerificationTokens('N.H. Rev. Stat. Ann. § 356-B:45')));
$check('a lettered section keeps its letter', citationVerificationTokens('N.H. Rev. Stat. Ann. (RSA) 356-B:40-c') === ['356-B:40-c'], json_encode(citationVerificationTokens('N.H. Rev. Stat. Ann. (RSA) 356-B:40-c')));
$check('a chapter with no letter is read too', citationVerificationTokens('RSA 292:6-a') === ['292:6-a']);
$check('a whole-chapter cite names no section', citationChapterSections('N.H. Rev. Stat. Ann § 356', 'us/nh') === []);
$check('Louisiana\'s colon form is not read as a chapter and section', citationVerificationTokens('La. R.S. 9:1141.2') === ['1141.2'], json_encode(citationVerificationTokens('La. R.S. 9:1141.2')));
$check('the chapter still decides the act', matchDeclaredRegimes('us/nh', 'N.H. Rev. Stat. Ann. § 356-B:45') === ['condominium']);
$check('the section page is built from its chapter\'s title', sourceOfficialUrlForCitation('us/nh', 'RSA 356-B:40-c') === 'https://gc.nh.gov/rsa/html/XXXI/356-B/356-B-40-c.htm', sourceOfficialUrlForCitation('us/nh', 'RSA 356-B:40-c'));
$check('a chapter whose title is not known gets no built page', sourceOfficialUrlForCitation('us/nh', 'RSA 999:1') === '');
$nhUrl = 'https://www.gencourt.state.nh.us/rsa/html/NHTOC/NHTOC-XXXI-356-B.htm';
$nhDes = documentIngestDesignation('us/nh', 'system', $nhUrl);
$check('a contents page is read as the state\'s code', $nhDes === 'N.H. Rev. Stat. Ann.', $nhDes);
$check('a section is cited with its chapter', documentIngestCitation($nhDes, '356-B:45') === 'N.H. Rev. Stat. Ann. § 356-B:45', documentIngestCitation($nhDes, '356-B:45'));
$check('a contents label carries its chapter', documentIngestEntryParts('us/nh', 'Section: 356-B:1 Short Title.') === ['356-B:1', 'Short Title'], json_encode(documentIngestEntryParts('us/nh', 'Section: 356-B:1 Short Title.')));


echo "\nF: a contents list that prints sections without their chapter (Kentucky's \".785\") takes it from the page\n";
$kyHtml = '<html><head><title>Kentucky Revised Statutes - Chapter 381</title></head><body><ul>'
    . '<li><a href="statute.aspx?id=1">.9101  Short title for KRS 381.9101 to 381.9207. </a></li>'
    . '<li><a href="statute.aspx?id=2">.9103  Application and construction. </a></li>'
    . '<li><a href="statute.aspx?id=3">.9105  Definitions. </a></li></ul></body></html>';
$kyEntries = documentIngestContentsEntries('us/ky', 'https://apps.legislature.ky.gov/law/statutes/chapter.aspx?id=39147', $kyHtml, 'KRS');
$check('each section is the chapter then the number', array_map('strval', array_keys($kyEntries)) === ['381.9101', '381.9103', '381.9105'], json_encode(array_keys($kyEntries)));


echo "\nG: a source on a publisher's copy is pointed at the official page its state's contents list names\n";
require_once 'docs_factory/utilities/official_upgrade.php';
$kyIndex = ['documents' => ['https://apps.legislature.ky.gov/law/statutes/chapter.aspx?id=39147' => ['contents' => ['381.9107' => ['title' => 'x', 'url' => 'https://apps.legislature.ky.gov/law/statutes/statute.aspx?id=36818']]]]];
$check('a listed section gives its official page', officialUpgradeIndexUrl('us/ky', 'KRS § 381.9107', $kyIndex) === 'https://apps.legislature.ky.gov/law/statutes/statute.aspx?id=36818', officialUpgradeIndexUrl('us/ky', 'KRS § 381.9107', $kyIndex));
$check('an unlisted section gives none', officialUpgradeIndexUrl('us/ky', 'KRS § 381.9999', $kyIndex) === '');
$maIndex = ['documents' => ['https://malegislature.gov/Laws/GeneralLaws/PartI/TitleXXII/Chapter157B' => ['contents' => ['5' => ['title' => 'x', 'url' => 'https://malegislature.gov/Laws/GeneralLaws/PartI/TitleXXII/Chapter157B/Section5']]]]];
$check('a section number alone does not match another chapter\'s page', officialUpgradeIndexUrl('us/ma', 'M.G.L. c. 183A, § 5', $maIndex) === '' && officialUpgradeIndexUrl('us/ma', 'M.G.L. c. 157B, § 5', $maIndex) !== '');


echo "\nH: New York's lettered sections (\"339-f\") are sections\n";
$check('a lettered section is read whole', extractCitedSectionTokens('N.Y. Real Property Law § 339-f') === ['339-f'], json_encode(extractCitedSectionTokens('N.Y. Real Property Law § 339-f')));
$check('a range of them is read whole', extractCitedSectionTokens('RPL §§ 339-d to 339-mm') === ['339-d', '339-mm'], json_encode(extractCitedSectionTokens('RPL §§ 339-d to 339-mm')));
$check('a lettered title is still a title', extractCitedSectionTokens('Me. Rev. Stat. Title 13-B, § 713') === ['713'], json_encode(extractCitedSectionTokens('Me. Rev. Stat. Title 13-B, § 713')));
$check('a contents label with a non-breaking hyphen opens a section', documentIngestEntryParts('us/ny', "339\u{2011}D\nShort title") === ['339-d', 'Short title'], json_encode(documentIngestEntryParts('us/ny', "339\u{2011}D\nShort title")));
$check('New Hampshire\'s chapter-qualified label is not read as lettered', documentIngestEntryParts('us/nh', 'Section: 356-B:1 Short Title.') === ['356-B:1', 'Short Title']);
$check('a page prints the capital and the citation the small letter', (bool)preg_match(citedSectionHeadingRegex('339-f', false), "Section 339-F Application of article"));


echo "\nI: public.law's statute block is read, not its sidebar\n";
$page = "N.Y. Not-for-Profit Corporation Law Section 717 – Duty of directors (2026)\nLaws\nArt. 7. Dirs.\nN.Y.\nNot-for-Profit Corporation Law Section 717\nDuty of directors, officers and key persons\n(a)\nDirectors, officers and key persons shall discharge the duties of their respective positions in good faith.\nSource:\nSection 717 — Duty of directors\n§ 717. Duty of directors, officers & key persons's source at nysenate.gov Link Style Pragmatic Pedantic";
$block = publicLawSectionBlock('newyork.public.law', $page);
$check('the block is headed as a citation reads and holds the text', str_starts_with($block, '§ 717. Duty of directors, officers and key persons') && str_contains($block, 'shall discharge the duties') && !str_contains($block, 'Pragmatic'), $block);
$check('another host is left alone', publicLawSectionBlock('law.justia.com', $page) === '');
$check('a page with no statute block gives none', publicLawSectionBlock('newyork.public.law', "Laws\nArticle 9-B\n339-D\nShort title") === '');


echo "\nJ: a state's own .us domain is official\n";
$check('legis.state.pa.us is official', sourceDiscoveryIsLikelyOfficialHost('www.legis.state.pa.us'));
$check('palegis.us is official', sourceDiscoveryIsLikelyOfficialHost('www.palegis.us'));
$check('a publisher is not', !sourceDiscoveryIsLikelyOfficialHost('www.hopb.co') && !sourceDiscoveryIsLikelyOfficialHost('www.esign.com'));

echo "\nK: the primary section is never an act's number\n";
$check('765 ILCS 160/1-45 is section 1-45', sourceExtractPrimarySectionToken('765 ILCS 160/1-45 (Common Interest Community Association Act)') === '1-45', sourceExtractPrimarySectionToken('765 ILCS 160/1-45'));
$check('a whole act names no section', sourceExtractPrimarySectionToken('765 ILCS 160') === '', sourceExtractPrimarySectionToken('765 ILCS 160'));

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
