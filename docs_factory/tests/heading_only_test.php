<?php

/**
 * The containment check proves a section NUMBER is on the page. This pins the separate
 * question of whether the page carries any LAW.
 *
 * Alaska's cross-reference endpoint returned a heading, a history note and a disclaimer for
 * every section, and screening recorded `ok` for months. The numbers below are measured from
 * that real response and from real statutes, not chosen: they are the evidence for the
 * threshold, so a future change to it has to argue with them.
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

echo "A: the response that passed verification for months\n";
$akMetadata = 'Sec. 34.08.800. Obligation of good faith. HistoryHistory. (? 1 ch 95 SLA 1985)here '
    . 'NOTICE: This online infobase is an unofficial version of the Alaska Statutes and may contain '
    . 'errors or omissions. The information is provided as a convenience to the public.';
$check('heading + history + disclaimer is caught', excerptLooksHeadingOnly($akMetadata), 'not caught');
// The heading itself contains the citation's own words, so any keyword test passes here.
$check(
    'it would have satisfied a keyword check for its subject',
    stripos($akMetadata, 'good faith') !== false,
    'no keyword'
);

echo "\nB: real statutes are left alone, including the shortest one\n";
$shortest = 'Sec. 34.08.800. Obligation of good faith. A contract or duty governed by this chapter '
    . 'imposes an obligation of good faith in its performance or enforcement.';
$check('a one-sentence statute passes', !excerptLooksHeadingOnly($shortest), 'wrongly flagged');
$check(
    'a subsectioned statute passes',
    !excerptLooksHeadingOnly('Sec. 34.08.590. Resales of units. (a) Except for a sale in which delivery of a public offering statement is required, the seller shall furnish to the purchaser a copy of the declaration.'),
    'wrongly flagged'
);

echo "\nC: wording that broke the first attempt at this rule\n";
// "notice" is among the commonest words in association statutes; stripping from it
// case-insensitively deleted the operative text of five sound sources.
$check(
    '"Notice of meetings" text is not mistaken for a disclaimer',
    !excerptLooksHeadingOnly('Sec. 10.20.066. Notice of meetings. Unless otherwise provided in the articles of incorporation or bylaws, written notice stating the place, day and hour of the meeting shall be delivered.'),
    'wrongly flagged'
);
$check(
    '"shall give notice of" text is not mistaken for a disclaimer',
    !excerptLooksHeadingOnly('4920. (a) Except as provided in subdivision (b), the association shall give notice of the time and place of a meeting to the members.'),
    'wrongly flagged'
);

echo "\nD: an empty excerpt is a fetch failure, reported elsewhere\n";
$check('empty is not called heading-only', !excerptLooksHeadingOnly(''), 'wrongly flagged');
$check('whitespace is not called heading-only', !excerptLooksHeadingOnly("  \n\t "), 'wrongly flagged');

echo "\nE: the verdict is ranked as its own outcome\n";
$check('heading_only is a known verdict', isset(SOURCE_LINK_STATUS_RANK['heading_only']), 'missing');
$check(
    'it ranks worse than ok',
    SOURCE_LINK_STATUS_RANK['heading_only'] > SOURCE_LINK_STATUS_RANK['ok'],
    'not worse than ok'
);
$check(
    'but better than having lost the section',
    SOURCE_LINK_STATUS_RANK['heading_only'] < SOURCE_LINK_STATUS_RANK['section_missing'],
    'not better'
);
$check(
    'every verdict rank is distinct',
    count(SOURCE_LINK_STATUS_RANK) === count(array_unique(SOURCE_LINK_STATUS_RANK)),
    json_encode(SOURCE_LINK_STATUS_RANK)
);

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
