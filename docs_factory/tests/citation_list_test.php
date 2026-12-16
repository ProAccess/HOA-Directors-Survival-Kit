<?php

/**
 * The heading-only rule proves a page carries SOME text. This pins the separate question of
 * whether that text is the law or merely a reference to it.
 *
 * Arkansas's stored proof was the footnote block of a 2009 charity guide, and it satisfied
 * both the containment check and the heading-only rule for as long as it was on file: a
 * citation check satisfied by a citation list. The numbers below are measured from that real
 * passage and from the 88 sound passages on file beside it, not chosen, so a future change to
 * the thresholds has to argue with them.
 */

chdir(dirname(__DIR__, 2));
require_once 'docs_factory/config.php';
require_once 'docs_factory/utilities/legal_maint.php';
require_once 'docs_factory/utilities/source_integrity.php';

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

echo "A: the passage that passed verification until now\n";
$arFootnotes = '1993 Ark. Acts 1147, codified at Ark. Code Ann. § 4-33-101-1707 (West 2004). '
    . '10 Ark. Code Ann. § 4-33-203.  11 Ark. Code Ann. §§ 4-33-701, 820.  12 Ark. Code Ann. §§ 4-33-160, 704, 821. '
    . '13 Ark. Code Ann. §§ 4-33-721-30.  14 Ark. Code Ann. §§ 4-33-141, 705, 706, 822, 823. '
    . '15 Ark. Code Ann. §§ 4-33-207, 303.  16 Ark. Code Ann. § 4-33-840(a).  17 Ark. Code Ann. § 4-33-824(a). '
    . '18 16 U. Ark. Little Rock L. J. 1 (1994).  19 Ark. Code Ann. § 4-33-1701.  20 Ark. Code Ann. § 4-33-1707. '
    . '21 Ark. Code Ann. § 4-33-1701.  22 Ark. Code Ann. § 4-33-122.  23 Ark. Code Ann. § 4-33-1701. '
    . '24 Ark. Code Ann. § 4-28-401(1)(A)(i).  25 Ark. Code Ann. § 4-28-401(1)(A)(ii).  26 Ark. Code Ann. § 4-28-401(1)(B).';
$check('a footnote block is caught', excerptLooksLikeCitationList($arFootnotes), 'not caught');
// This is why it needed its own rule: it is long and wordy, so the heading-only bar clears it.
$check(
    'the heading-only rule does not catch it',
    !excerptLooksHeadingOnly($arFootnotes),
    'the earlier rule already covered this'
);
$check(
    'and it names the very section the citation claims',
    str_contains($arFootnotes, '4-33-203'),
    'no section token'
);

echo "\nB: real statutes are left alone, including the most cross-referential on file\n";
// us/al source 14 - the lowest prose share of any sound passage in the estate at 0.81.
$check(
    'a statute that cites other statutes passes',
    !excerptLooksLikeCitationList(
        'Section 10A-3-2.06 Quorum of Members. The bylaws may provide the number or percentage of '
            . 'members entitled to vote represented in person or by proxy, or the number or percentage of '
            . 'votes represented in person or by proxy, which shall constitute a quorum at a meeting of '
            . 'members, subject to Section 10A-3-2.05 and Section 10A-3-2.07. In the absence of any such '
            . 'provision, members holding one tenth of the votes entitled to be cast on the matter to be '
            . 'voted upon represented in person or by proxy shall constitute a quorum.'
    ),
    'wrongly flagged'
);
$check(
    'a one-sentence statute passes',
    !excerptLooksLikeCitationList(
        'Sec. 34.08.800. Obligation of good faith. A contract or duty governed by this chapter '
            . 'imposes an obligation of good faith in its performance or enforcement.'
    ),
    'wrongly flagged'
);
$check(
    'a court opinion quoting cases passes',
    !excerptLooksLikeCitationList(
        'The only question to be answered by this opinion is whether the chancellor erred in awarding '
            . 'attorney\'s fees to the appellee. Our general rule relating to attorney\'s fees is well '
            . 'established and is that attorney\'s fees are not allowed except when expressly provided for '
            . 'by statute. Harper v. Wheatley Implement Co., 278 Ark. 27, 643 S.W.2d 537 (1982).'
    ),
    'wrongly flagged'
);

echo "\nC: density alone is not enough to condemn a short passage\n";
// Two references in twenty words is 10 per 100 - denser than the footnote block - and is
// simply a statute pointing elsewhere.
$check(
    'a short statute with two cross-references passes',
    !excerptLooksLikeCitationList(
        'Except as provided in § 4-33-203, a director elected under § 4-33-701 serves until a '
            . 'successor is elected and qualified.'
    ),
    'wrongly flagged'
);

echo "\nD: an empty excerpt is a fetch failure, reported elsewhere\n";
$check('empty is not called a citation list', !excerptLooksLikeCitationList(''), 'wrongly flagged');
$check('whitespace is not called a citation list', !excerptLooksLikeCitationList("  \n\t "), 'wrongly flagged');

echo "\nE: the verdict is ranked as its own outcome\n";
$check('citation_list is a known verdict', isset(SOURCE_LINK_STATUS_RANK['citation_list']), 'missing');
$check(
    'it ranks worse than ok',
    SOURCE_LINK_STATUS_RANK['citation_list'] > SOURCE_LINK_STATUS_RANK['ok'],
    'not worse than ok'
);
$check(
    'but better than having lost the section',
    SOURCE_LINK_STATUS_RANK['citation_list'] < SOURCE_LINK_STATUS_RANK['section_missing'],
    'not better'
);
$check(
    'every verdict rank is distinct',
    count(SOURCE_LINK_STATUS_RANK) === count(array_unique(SOURCE_LINK_STATUS_RANK)),
    json_encode(SOURCE_LINK_STATUS_RANK)
);
// It is not condemning: the document does discuss the section, so the repair is to read the
// page differently, not to conclude the citation is wrong.
$check(
    'it does not by itself reject the source',
    !in_array('citation_list', sourceIntegrityCondemningLinkStatuses(), true),
    'wrongly condemning'
);

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
