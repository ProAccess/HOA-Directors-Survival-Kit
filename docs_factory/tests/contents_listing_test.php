<?php

/**
 * A table of contents names every section in a chapter, so the cited section is "on the page"
 * without its law. The citation-list rule misses it because the entries carry no section signs.
 * Numbers are measured from the hopb.co listing that verified Ark. Code 18-13-101, and from
 * the 128 sound passages on file, where the most headings any one carries is 5.
 */

chdir(dirname(__DIR__, 2));
require_once 'docs_factory/config.php';
require_once 'docs_factory/utilities/legal_maint.php';

$pass = 0;
$fail = 0;
$check = function (string $label, bool $ok) use (&$pass, &$fail) {
    if ($ok) {
        $pass++;
        echo "  PASS  $label\n";
    } else {
        $fail++;
        echo "  FAIL  $label\n";
    }
};

echo "A: the listing that verified as statute text\n";
$toc = '18-13-101 Title. 18-13-102 Definitions. 18-13-103 Establishment of horizontal property regimes. '
    . '18-13-104 Master deed. 18-13-105 Plans to be attached to master deed. 18-13-106 Additional units in excess. '
    . '18-13-107 Individual title. 18-13-108 Common elements. 18-13-109 Use of common elements. '
    . '18-13-110 Bylaws. 18-13-111 Contents of bylaws. 18-13-112 Compliance with bylaws.';
$check('a table of contents is caught', excerptLooksLikeContentsListing($toc));
$check('the citation-list rule does not catch it', !excerptLooksLikeCitationList($toc));

echo "\nB: real statutes are left alone\n";
$check('a one-sentence statute passes', !excerptLooksLikeContentsListing(
    '559.169 Assessment of common expenses. Common expenses shall be specially assessed.'
));
$check('a statute with subsection headings passes', !excerptLooksLikeContentsListing(
    '18-13-116 Liability for expenses and assessments. (a)(1) The co-owners of an apartment or unit are bound to '
        . 'contribute pro rata toward the expenses of administration and of maintenance and repair of the general common '
        . 'elements, as provided in 18-13-104 and 18-13-110, and to any other expense lawfully agreed upon.'
));
$check('empty is not a table of contents', !excerptLooksLikeContentsListing(''));

echo "\nC: the verdict is ranked as its own outcome\n";
$check('contents_listing is a known verdict', isset(SOURCE_LINK_STATUS_RANK['contents_listing']));
$check('it ranks worse than ok', SOURCE_LINK_STATUS_RANK['contents_listing'] > SOURCE_LINK_STATUS_RANK['ok']);
$check('every verdict rank is distinct', count(SOURCE_LINK_STATUS_RANK) === count(array_unique(SOURCE_LINK_STATUS_RANK)));

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
