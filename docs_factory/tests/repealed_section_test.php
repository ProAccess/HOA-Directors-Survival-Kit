<?php

/**
 * A section whose own heading on the official page says it was repealed is not the law, even
 * though the page names it. Virginia's resale provisions were still being cited from their
 * repealed sections (§§ 55.1-1808, 55.1-1990) on 2026-09-26.
 */
chdir(dirname(__DIR__, 2));
require_once 'docs_factory/config.php';
require_once 'docs_factory/utilities/legal_maint.php';

$pass = 0;
$fail = 0;
$check = function (string $l, bool $ok, string $got = '') use (&$pass, &$fail) {
    if ($ok) {
        $pass++;
        echo "  PASS  $l\n";
    } else {
        $fail++;
        echo "  FAIL  $l -> $got\n";
    }
};

$check('a repealed heading is detected', excerptRepealedSections('§ 55.1-1808. Repealed Section Print PDF email', ['55.1-1808']) === ['55.1-1808'], '');
$check('bracketed and expired forms count', excerptRepealedSections('Sec. 12-3-4 [Expired]. Sec. 9.1 (Repealed)', ['12-3-4', '9.1']) === ['12-3-4', '9.1'], '');
$check('current text is not flagged', excerptRepealedSections('§ 55.1-2310. Resale certificate; form and contents. A. The association shall', ['55.1-2310']) === [], '');
$check('"repealed" in ordinary prose is not a heading', excerptRepealedSections('§ 47-257. Any provision repealed by this act remains in force for existing contracts.', ['47-257']) === [], '');
$check('only the sections named are judged', excerptRepealedSections('§ 1-1. Repealed. § 1-2. Meetings shall be held', ['1-1', '1-2']) === ['1-1'], '');
$check('a repealed section is ranked apart from a missing one', SOURCE_LINK_STATUS_RANK['repealed'] !== SOURCE_LINK_STATUS_RANK['section_missing'], '');

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
