<?php

/**
 * A page recorded as an act's own text page is read in that act's code, even when nothing cites it yet.
 *
 * Pennsylvania's nonprofit law (15 Pa.C.S.) shares section numbers with Title 68's Planned Community Act, and almost
 * every Pennsylvania source cites Title 68. The Chapter 55 page, added as the nonprofit act's text page before any source
 * cited it, took "68 Pa.C.S." and read as no sections at all, so § 5508 (minutes) could never be found (2026-10-10).
 * No page is fetched: the text below stands in for it.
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

$body = ' The corporation shall keep minutes of the proceedings of the incorporators, members, the directors and any other body, and a membership register, with complete and accurate books of account.';
$text = "Chapter 55. Corporate Powers, Duties and Safeguards\n"
    . "§ 5504. Adoption, amendment and contents of bylaws.\n(a) General rule.--Except as otherwise provided, the members shall have the power to adopt, amend and repeal the bylaws of a nonprofit corporation." . $body . "\n"
    . "§ 5508. Corporate records; inspection by members.\n(a) Required records.--Every nonprofit corporation shall keep records." . $body . "\n"
    . "§ 5544. Dues and assessments.\nA nonprofit corporation may levy dues or assessments, or both, on its members if authority to do so is conferred by the bylaws." . $body . "\n";

$ch55 = 'https://www.legis.state.pa.us/WU01/LI/LI/CT/HTM/15/00.055..HTM';
$check('the page is recorded as the nonprofit act\'s text page', in_array($ch55, regimeTextPages('us/pa')['nonprofit_corp'] ?? [], true));
$check('its own act\'s code is 15 Pa.C.S.', documentIngestTextPageDesignation('us/pa', $ch55) === '15 Pa.C.S.', documentIngestTextPageDesignation('us/pa', $ch55));

$designation = documentIngestDesignation('us/pa', 'system', $ch55, $text);
$check('the page is read in its own act\'s code', $designation === '15 Pa.C.S.', $designation);
$sections = documentIngestSegment('us/pa', $text, $designation);
$check('its sections are found, § 5508 among them', isset($sections['5508']) && count($sections) === 3, json_encode(array_keys($sections)));
$check('read as Title 68 it would have none', documentIngestSegment('us/pa', $text, '68 Pa.C.S.') === []);

$check('a page that is no act\'s text page gets no act designation', documentIngestTextPageDesignation('us/pa', 'https://example.test/other') === '');
$check('a text page shared by acts of one code still resolves', documentIngestTextPageDesignation('us/pa', 'https://www.legis.state.pa.us/wu01/li/li/ct/htm/68/68.htm') === '68 Pa.C.S.', documentIngestTextPageDesignation('us/pa', 'https://www.legis.state.pa.us/wu01/li/li/ct/htm/68/68.htm'));

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
