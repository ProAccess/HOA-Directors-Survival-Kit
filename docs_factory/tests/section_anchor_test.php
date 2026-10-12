<?php

/**
 * Where a section STARTS and where the next one BEGINS are different jobs, and they need
 * different strictness. Measured 2026-09-22 by running the estate both ways:
 *
 *   loosening both      -> 241 of 260 sources ok  (three Alaska sources truncated to nothing)
 *   loosening the start -> 244 of 260 sources ok  (baseline preserved, South Carolina fixed)
 *
 * South Carolina prints "SECTION 27-30-110." in capitals. With a case-sensitive prefix every
 * section on scstatehouse.gov failed to anchor while its number sat plainly on the page - the
 * state looked host-walled when the site was fine.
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

$anchors = static function (string $text, string $token): bool {
    return (bool)preg_match(citedSectionHeadingRegex($token, false), $text);
};

echo "A: a section heading anchors whatever case the publisher uses\n";
$check('SECTION in capitals (South Carolina)', $anchors('SECTION 27-30-110. Short title.', '27-30-110'));
$check('Section in title case', $anchors('Section 27-30-110. Short title.', '27-30-110'));
$check('Sec. abbreviated (Alaska)', $anchors('Sec. 10.06.450. Quorum.', '10.06.450'));
$check('bare number then a title (Oregon, Nevada)', $anchors('94.630 Powers of association.', '94.630'));
$check('number then a subdivision (California)', $anchors('4040.  (a) (1) A member may', '4040'));
$check('section sign', $anchors('§ 55.1-1809. Contents of packet.', '55.1-1809'));

echo "\nB: a mention of a section is not the section\n";
// The heading must OPEN the element. This is what keeps a cross-reference inside a sentence
// from being mistaken for the provision itself.
$check(
    'a mid-sentence cross-reference does not anchor',
    !$anchors('as provided in Section 27-30-130 of this chapter', '27-30-130')
);
$check(
    'a different section does not anchor',
    !$anchors('SECTION 27-30-140. Fines.', '27-30-110')
);

echo "\nC: the excerpt TERMINATOR stays case-sensitive\n";
// Deliberately NOT loosened. This decides where an excerpt stops, so a looser match ends it
// too early: three Alaska sources were truncated to no text at all when this was relaxed.
$check(
    'title-case heading still ends the excerpt',
    looksLikeDifferentSectionHeading('Sec. 10.06.478. Conflicts.', '10.06.450')
);
$check(
    'the cited section itself does not end its own excerpt',
    !looksLikeDifferentSectionHeading('Sec. 10.06.450. Quorum.', '10.06.450')
);
$check(
    'an all-capitals heading does NOT end the excerpt (asymmetry is intentional)',
    !looksLikeDifferentSectionHeading('SECTION 27-30-140. Fines.', '27-30-110'),
    'terminator was loosened — re-measure the estate before keeping this'
);

echo "\nE: a PDF's running page header is not the section, and a date is not the next section\n";
// Maine's PDFs repeat "§1603-103. Executive board members..." as a page header on every page. Read in order
// (poppler), the LAST heading match was the final page's header followed only by a footer, so the excerpt was 88
// characters and screened heading_only. Measured 2026-10-01 over the 227 PDF-hosted sources.
$body = str_repeat('The executive board may act in all instances on behalf of the association. ', 12);
$pdfText = "§1603-103. Executive board members and officers\n(a) $body\n[PL 1981, c. 699 (NEW).]\n"
    . "§1603-103. Executive board members and officers\n| 1\n"
    . "§1603-103. Executive board members and officers\nGenerated\n10.20.2025";
$found = [];
$excerpts = extractCitedSectionExcerpts('', $pdfText, ['1603-103'], 3000, $found);
$check('a trailing running header does not replace the body', !empty($excerpts) && str_word_count((string)$excerpts[0]) >= 100, (string)($excerpts[0] ?? ''));
$check('a short section with no body still anchors on its last heading', (function () {
    $f = [];
    $e = extractCitedSectionExcerpts('', "Contents\n§9-1. Short title\nSec. 9-1. Short title\nThis act is the Example Act.", ['9-1'], 3000, $f);
    return !empty($e) && str_contains((string)$e[0], 'Example Act');
})());
$check('a US date footer is not another section heading', !looksLikeDifferentSectionHeading("10.20.2025\nPage 2", '1603-103'));
$check('a real neighbouring section still ends the excerpt', looksLikeDifferentSectionHeading("1603-104. Meetings\nText", '1603-103'));

// Michigan prints the Act's own section number alone under the code heading: "559.206 Default…" then "Sec. 106."
$check('a bare "Sec. 106." under a dotted heading is a label, not the next section', !looksLikeDifferentSectionHeading('Sec. 106.', '559.206'));
$check('a bare number-only heading is still a section where the code is not dotted', looksLikeDifferentSectionHeading('Sec. 106.', '4040'));
$mi = '<html><body><h1>559.206 Default by co-owner; relief.</h1><p></p><p>Sec. 106.</p><p>A default by a co-owner shall entitle the association of co-owners to the following relief:</p><p>(a) Failure to comply with the condominium documents is grounds for relief.</p><h1>559.207 Next section.</h1><p>Other text.</p></body></html>';
$f = [];
$e = extractSectionExcerptsByDom($mi, ['559.206'], 3000, $f);
$check('Michigan: the excerpt carries the law, not just the heading', !empty($e) && str_contains((string)$e[0], 'shall entitle the association') && !str_contains((string)$e[0], 'Other text'));

// Ohio (codes.ohio.gov) prints "Section 5311.05 | Title" and names the enacting bill under it.
$ohio = "Section 5311.05 - Ohio Revised Code | Ohio Laws\nHome\nSection 5311.05 | Condominium declaration.\nEffective:\nSeptember 13, 2022\nLatest Legislation:\nSenate Bill 61 - 134th General Assembly\n(A) A declaration submitting property shall be signed.";
$f = [];
$e = extractCitedSectionExcerpts('', $ohio, ['5311.05'], 3000, $f);
$check('a "Section N | Title" heading anchors', !empty($e) && str_contains((string)$e[0], 'Condominium declaration'));
$check('the Latest Legislation line does not make a codified page a bill', !looksLikeBillOrSessionLaw('https://codes.ohio.gov/ohio-revised-code/section-5311.05', (string)($e[0] ?? '')));
$check('a real bill is still recognised', looksLikeBillOrSessionLaw('https://example.gov/x', "SENATE BILL 61\nAn act to amend section 5311.05"));
$check('a short section\'s "Available versions" footer is not a bill', !looksLikeBillOrSessionLaw('https://codes.ohio.gov/x', "Section 5312.10 | Common expense liability.\n(A) Costs are shared.\nAvailable versions of this section September 10, 2010 - Senate Bill 187 - 128th General Assembly [ View ]\nDisclaimer"));

// "Chapter 5311" names a chapter; it must not be screened as a section of that number.
$check('a chapter number is not a section token', extractCitedSectionTokens('Chapter 5311 — Condominium Property') === []);
$check('a section number after a chapter name is still a token', extractCitedSectionTokens('Ohio Rev. Code § 5311.05') === ['5311.05'] && extractCitedSectionTokens('Cal. Civ. Code § 4000') === ['4000']);
$check('a chapter-level citation is recognised as whole-act', citationNamesWholeAct('Chapter 5311 — Condominium Property') && !citationNamesWholeAct('Ohio Rev. Code § 5311.05'));

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
