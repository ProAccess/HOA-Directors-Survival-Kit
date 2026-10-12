<?php

/**
 * Alabama's Code is read from the ALISON site's GraphQL service, because its pages are built in the browser and carry
 * no text when fetched. On 2026-10-12 the service dropped the "versions" argument the request used; every request was
 * rejected, all 27 Alabama sources read as "no text could be extracted", and the state's topic drafting was blocked.
 * These tests read answers the way the service gives them (offline), and keep the request to arguments it accepts.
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

$answer = json_encode(['data' => ['codesOfAlabama' => ['data' => [[
    'codeId' => '46944',
    'displayId' => '35-20-11',
    'title' => 'Section 35-20-11 Powers of Board.',
    'content' => '<p>(a) The board of directors, to the extent authorized, may do the following:</p><p>(1) Suspend a member&rsquo;s right to use facilities.</p>',
    'history' => '(Act 2017-xxx.)',
    'effectiveDate' => null,
]]]]]);
$text = alabamaSectionTextFromResponse((string)$answer);
$check('the title heads the text', str_starts_with($text, 'Section 35-20-11 Powers of Board.'), $text);
$check('paragraphs stay on separate lines', str_contains($text, "following:\n(1) Suspend"), $text);
$check('entities are decoded', str_contains($text, 'member’s right'), $text);

$check('an error answer carries no text', alabamaSectionTextFromResponse('{"errors":[{"message":"Unknown argument \"versions\""}]}') === '');
$check('a section the service does not have carries no text', alabamaSectionTextFromResponse('{"data":{"codesOfAlabama":{"data":[]}}}') === '');
$check('an answer that is not JSON carries no text', alabamaSectionTextFromResponse('<html>Bad gateway</html>') === '');

// The request itself: only arguments the service accepts today.
$source = (string)file_get_contents('docs_factory/utilities/legal_maint.php');
preg_match('/function fetchAlabamaCodeOfAlabamaSectionText\(.*?\n}\n/s', $source, $m);
$check('the request does not use the removed "versions" argument', isset($m[0]) && !str_contains($m[0], 'versions: true'));

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
