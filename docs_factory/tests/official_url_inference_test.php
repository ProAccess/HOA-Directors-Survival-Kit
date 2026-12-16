<?php

/**
 * A jurisdiction's URL pattern is usually already answered by its own data: a state gathers
 * official links before it picks up a stray mirror. California had 18 leginfo URLs sitting
 * beside 7 public.law mirrors the whole time.
 *
 * Pairs below are the real shapes from us/ca, us/co and us/nv, inlined rather than read from
 * live jurisdiction data so this test cannot break when those records legitimately change.
 * They are also the three hand-written builders, so a failure here means the learner can no
 * longer recover a pattern a person already confirmed.
 */

chdir(dirname(__DIR__, 2));
require_once 'docs_factory/config.php';
require_once 'docs_factory/utilities/legal_maint.php';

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

echo "A: California — the code name is part of the address\n";
$caPairs = [
    ['citation' => 'Cal. Civ. Code § 4765', 'url' => 'https://leginfo.legislature.ca.gov/faces/codes_displaySection.xhtml?lawCode=CIV&sectionNum=4765.'],
    ['citation' => 'Cal. Civ. Code § 5600', 'url' => 'https://leginfo.legislature.ca.gov/faces/codes_displaySection.xhtml?lawCode=CIV&sectionNum=5600.'],
    ['citation' => 'Cal. Civ. Code § 4800', 'url' => 'https://leginfo.legislature.ca.gov/faces/codes_displaySection.xhtml?lawCode=CIV&sectionNum=4800.'],
    ['citation' => 'Cal. Corp. Code § 7231', 'url' => 'https://leginfo.legislature.ca.gov/faces/codes_displaySection.xhtml?lawCode=CORP&sectionNum=7231.'],
];
$ca = sourceInferUrlTemplateFromPairs($caPairs);
$check(
    'learns one template across CIV and CORP',
    $ca['template'] === 'https://leginfo.legislature.ca.gov/faces/codes_displaySection.xhtml?lawCode={code}&sectionNum={section}.',
    $ca['template']
);
// The whole point of {code}: without it CORP would be rebuilt as CIV and quietly resolve to
// a real but WRONG section.
$check('support counts every code', $ca['support'] === 4, (string)$ca['support']);
$check(
    'renders a corporations cite as CORP',
    sourceRenderOfficialUrlTemplate($ca['template'], 'Cal. Corp. Code § 7231(a)-(b)')
        === 'https://leginfo.legislature.ca.gov/faces/codes_displaySection.xhtml?lawCode=CORP&sectionNum=7231.',
    sourceRenderOfficialUrlTemplate($ca['template'], 'Cal. Corp. Code § 7231(a)-(b)')
);

echo "\nB: Colorado — files by title, and pads it\n";
$coPairs = [
    ['citation' => 'Colo. Rev. Stat. § 38-33.3-209.5', 'url' => 'https://content.leg.colorado.gov/olls/crs2024-title-38.pdf'],
    ['citation' => 'Colo. Rev. Stat. § 38-33.3-308', 'url' => 'https://content.leg.colorado.gov/olls/crs2024-title-38.pdf'],
    ['citation' => 'C.R.S. 7-128-401', 'url' => 'https://content.leg.colorado.gov/olls/crs2024-title-07.pdf'],
];
$co = sourceInferUrlTemplateFromPairs($coPairs);
// "38" and "07" must reach the SAME template; a learner that kept them apart would report
// no consistent pattern and send someone off to research one that already existed.
$check(
    'padded and unpadded titles agree on one template',
    $co['template'] === 'https://content.leg.colorado.gov/olls/crs2024-title-{head_padded}.pdf',
    $co['template']
);
$check('support counts all three', $co['support'] === 3, (string)$co['support']);

echo "\nC: Nevada — chapter and section are separated\n";
$nvPairs = [
    ['citation' => 'Nev. Rev. Stat. § 116.3115', 'url' => 'https://www.leg.state.nv.us/NRS/NRS-116.html#NRS116Sec3115'],
    ['citation' => 'Nev. Rev. Stat. § 116.3101', 'url' => 'https://www.leg.state.nv.us/NRS/NRS-116.html#NRS116Sec3101'],
    ['citation' => 'Nev. Rev. Stat. § 116.4109', 'url' => 'https://www.leg.state.nv.us/NRS/NRS-116.html#NRS116Sec4109'],
];
$nv = sourceInferUrlTemplateFromPairs($nvPairs);
$check(
    'learns chapter and section separately',
    $nv['template'] === 'https://www.leg.state.nv.us/NRS/NRS-{chapter}.html#NRS{chapter}Sec{tail_squashed}',
    $nv['template']
);
$check(
    'renders both occurrences of the chapter',
    sourceRenderOfficialUrlTemplate($nv['template'], 'NRS 116.31152')
        === 'https://www.leg.state.nv.us/NRS/NRS-116.html#NRS116Sec31152',
    sourceRenderOfficialUrlTemplate($nv['template'], 'NRS 116.31152')
);

echo "\nD: it refuses rather than inventing a link\n";
$check(
    'a citation missing a needed piece renders nothing',
    sourceRenderOfficialUrlTemplate($nv['template'], 'Ark. Code Ann. § 4-33-830') === '',
    sourceRenderOfficialUrlTemplate($nv['template'], 'Ark. Code Ann. § 4-33-830')
);
$check(
    'a citation with no section number renders nothing',
    sourceRenderOfficialUrlTemplate($ca['template'], 'Davis-Stirling Act') === '',
    sourceRenderOfficialUrlTemplate($ca['template'], 'Davis-Stirling Act')
);
$check('an empty template renders nothing', sourceRenderOfficialUrlTemplate('', 'NRS 116.3115') === '', 'built something');
$check(
    'pairs sharing no pattern produce no template',
    sourceInferUrlTemplateFromPairs([
        ['citation' => 'NRS 116.3115', 'url' => 'https://example.gov/a'],
        ['citation' => 'NRS 116.4109', 'url' => 'https://example.gov/b'],
    ])['template'] === '',
    'invented one'
);

echo "\nE: one-character values are never substituted\n";
// Substituting "7" would rewrite any stray 7 in the path and silently corrupt the template.
$tokens = sourceCitationUrlTokens('C.R.S. 7-128-401');
$check('single digits are excluded from tokens', !in_array('7', $tokens, true), json_encode($tokens));
$check('the padded form is kept instead', in_array('07', $tokens, true), json_encode($tokens));

echo "\nF: a hand-written builder outranks an inferred pattern\n";
// Hand-written entries were confirmed by a person reading a real section.
$check(
    'us/ca still resolves through its builder',
    sourceOfficialUrlForCitation('us/ca', 'Cal. Civ. Code § 5300')
        === 'https://leginfo.legislature.ca.gov/faces/codes_displaySection.xhtml?lawCode=CIV&sectionNum=5300.',
    sourceOfficialUrlForCitation('us/ca', 'Cal. Civ. Code § 5300')
);

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
