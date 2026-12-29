<?php

/**
 * Candidate ranking can only prefer an official page the search actually returned. These
 * builders construct the publisher's URL from the citation alone, so a mirror cannot win by
 * being the only result — the failure that put 13 sources on public.law while leginfo,
 * content.leg.colorado.gov and leg.state.nv.us served the same sections fine.
 *
 * A builder must refuse rather than guess: every URL it returns is a claim about where a
 * state publishes its law.
 */

chdir(dirname(__DIR__, 2));
require_once 'docs_factory/config.php';
require_once 'docs_factory/utilities/legal_maint.php';
require_once 'docs_factory/utilities/official_upgrade.php';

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

echo "A: it builds the shape each state actually publishes\n";
$ca = sourceOfficialUrlForCitation('us/ca', 'Cal. Civ. Code § 5300');
$check(
    'California civil code',
    $ca === 'https://leginfo.legislature.ca.gov/faces/codes_displaySection.xhtml?lawCode=CIV&sectionNum=5300.',
    $ca
);
$corp = sourceOfficialUrlForCitation('us/ca', 'Cal. Corp. Code § 7231(a)-(b)');
$check('California corporations code uses CORP', str_contains($corp, 'lawCode=CORP'), $corp);
$co = sourceOfficialUrlForCitation('us/co', 'C.R.S. 38-33.3-302');
$check('Colorado title PDF', str_ends_with($co, 'crs2024-title-38.pdf'), $co);
$check(
    'Colorado single-digit title is zero padded',
    str_ends_with(sourceOfficialUrlForCitation('us/co', 'C.R.S. 7-128-401'), 'crs2024-title-07.pdf'),
    sourceOfficialUrlForCitation('us/co', 'C.R.S. 7-128-401')
);
$nv = sourceOfficialUrlForCitation('us/nv', 'NRS 116.31152 - Study of reserves');
$check(
    'Nevada chapter page with section anchor',
    $nv === 'https://www.leg.state.nv.us/NRS/NRS-116.html#NRS116Sec31152',
    $nv
);
// HTML, never the PDF: the PDF of the same section carries its heading and no statutory
// text, so it is refused by the heading-only rule while looking like a valid link.
$nc = sourceOfficialUrlForCitation('us/nc', 'N.C. Gen. Stat. §§ 47F-3-118, 47F-4-109');
$check(
    'North Carolina per-section HTML',
    $nc === 'https://www.ncleg.gov/EnactedLegislation/Statutes/HTML/BySection/Chapter_47F/GS_47F-3-118.html',
    $nc
);
$check(
    'North Carolina keeps a decimal section intact',
    str_ends_with(sourceOfficialUrlForCitation('us/nc', 'N.C. Gen. Stat. § 47F-3-107.1'), 'GS_47F-3-107.1.html'),
    sourceOfficialUrlForCitation('us/nc', 'N.C. Gen. Stat. § 47F-3-107.1')
);
$tx = sourceOfficialUrlForCitation('us/tx', 'Tex. Prop. Code § 209.005');
$check(
    'Texas property code chapter page',
    $tx === 'https://statutes.capitol.texas.gov/Docs/PR/htm/PR.209.htm',
    $tx
);
// The two-letter code in the path differs per code, so only codes read from a real page are built.
$check(
    'the Business Organizations Code builds its own chapter page',
    sourceOfficialUrlForCitation('us/tx', 'Tex. Bus. Orgs. Code § 22.001') === 'https://statutes.capitol.texas.gov/Docs/BO/htm/BO.22.htm',
    sourceOfficialUrlForCitation('us/tx', 'Tex. Bus. Orgs. Code § 22.001')
);
$check(
    'an unverified Texas code is refused',
    sourceOfficialUrlForCitation('us/tx', 'Tex. Civ. Prac. & Rem. Code § 84.004') === '',
    sourceOfficialUrlForCitation('us/tx', 'Tex. Civ. Prac. & Rem. Code § 84.004')
);

echo "\nB: whatever it builds must be an official host\n";
foreach (['us/ca' => $ca, 'us/co' => $co, 'us/nv' => $nv, 'us/nc' => $nc, 'us/tx' => $tx] as $jKey => $url) {
    $check(
        "$jKey builds an official host",
        sourceDiscoveryIsLikelyOfficialHost((string)(parse_url($url, PHP_URL_HOST) ?: '')),
        $url
    );
}

echo "\nC: it refuses rather than guesses\n";
// California publishes many codes; building a Government Code cite as CIV would invent a link.
$check(
    'an unmapped California code is refused',
    sourceOfficialUrlForCitation('us/ca', 'Cal. Gov. Code § 12956.1') === '',
    sourceOfficialUrlForCitation('us/ca', 'Cal. Gov. Code § 12956.1')
);
$check(
    'a Nevada citation with no NRS marker is refused',
    sourceOfficialUrlForCitation('us/nv', 'Clark County Code § 30.44') === '',
    sourceOfficialUrlForCitation('us/nv', 'Clark County Code § 30.44')
);
$check(
    'a jurisdiction with no known publisher is refused',
    sourceOfficialUrlForCitation('us/ar', 'Ark. Code Ann. § 18-13-116') === '',
    sourceOfficialUrlForCitation('us/ar', 'Ark. Code Ann. § 18-13-116')
);
$check('an empty citation is refused', sourceOfficialUrlForCitation('us/ca', '') === '', 'built something');
$check(
    'a citation carrying no section number is refused',
    sourceOfficialUrlForCitation('us/ca', 'Cal. Civ. Code, Davis-Stirling Act') === '',
    sourceOfficialUrlForCitation('us/ca', 'Cal. Civ. Code, Davis-Stirling Act')
);

echo "\nD: a built URL is a proposal, not proof\n";
// Nothing here bypasses the gate: the builder only adds a candidate, and
// verifyCandidateContainsSection() still has to find the section on the page.
$check(
    'builders are consulted per jurisdiction, not globally',
    array_keys(sourceOfficialUrlBuilders()) === ['us/ca', 'us/co', 'us/nv', 'us/dc', 'us/nc', 'us/ok', 'us/ma', 'us/nh', 'us/oh', 'us/tx', 'us/va'],
    implode(',', array_keys(sourceOfficialUrlBuilders()))
);
$check(
    'Virginia builds the section\'s own page, not its chapter',
    sourceOfficialUrlForCitation('us/va', 'Va. Code § 55.1-1815') === 'https://law.lis.virginia.gov/vacode/55.1-1815/',
    sourceOfficialUrlForCitation('us/va', 'Va. Code § 55.1-1815')
);
$check(
    'Oklahoma builds the whole-title PDF for the title the citation names',
    sourceOfficialUrlForCitation('us/ok', '60 O.S. § 855') === 'https://www.oklegislature.gov/OK_Statutes/CompleteTitles/os60.pdf'
        && sourceOfficialUrlForCitation('us/ok', 'Okla. Stat. tit. 18, § 1004.1') === 'https://www.oklegislature.gov/OK_Statutes/CompleteTitles/os18.pdf'
        && sourceOfficialUrlForCitation('us/ok', '85A O.S. § 2') === 'https://www.oklegislature.gov/OK_Statutes/CompleteTitles/os85A.pdf'
);
$check(
    'Oklahoma\'s "§60-855." headings are read as section 855',
    preg_match(citedSectionHeadingRegex('855', true, 'us/ok'), "text\n§60-855. Application of act.\nbody") === 1
        && preg_match(citedSectionHeadingRegex('855', true, 'us/ok'), "text\n§61-855. Other\nbody") === 0
);
$check(
    'Ohio builds the section\'s own page, not its chapter',
    sourceOfficialUrlForCitation('us/oh', 'Ohio Revised Code § 1702.30(B)') === 'https://codes.ohio.gov/ohio-revised-code/section-1702.30',
    sourceOfficialUrlForCitation('us/oh', 'Ohio Revised Code § 1702.30(B)')
);
$check(
    'a link ending at a chapter is chapter-level; a section link is not',
    officialUpgradeIsChapterLevel('https://codes.ohio.gov/ohio-revised-code/chapter-1702', 'Ohio Revised Code § 1702.30(B)')
        && !officialUpgradeIsChapterLevel('https://codes.ohio.gov/ohio-revised-code/section-1702.30', 'Ohio Revised Code § 1702.30(B)')
);

echo "\nE: every section a citation names gets its own page\n";
$ncCitation = 'N.C. Gen. Stat. §§ 47F-3-102, 47F-3-107.1, 47C-3-102';
$check(
    'a later section in the citation is built, not only the first',
    sourceOfficialUrlForSection('us/nc', $ncCitation, '47C-3-102') === 'https://www.ncleg.gov/EnactedLegislation/Statutes/HTML/BySection/Chapter_47C/GS_47C-3-102.html',
    sourceOfficialUrlForSection('us/nc', $ncCitation, '47C-3-102')
);
$check(
    'the primary section still matches the citation-level builder',
    sourceOfficialUrlForSection('us/nc', $ncCitation, '47F-3-102') === sourceOfficialUrlForCitation('us/nc', $ncCitation),
    sourceOfficialUrlForSection('us/nc', $ncCitation, '47F-3-102')
);
$check('an empty section is refused', sourceOfficialUrlForSection('us/nc', $ncCitation, '') === '', 'built something');

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
