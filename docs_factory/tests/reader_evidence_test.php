<?php

/**
 * Reader Doctor evidence (reader_doctor.php): the parts of the packet that need no network. The GraphQL scan is what
 * found Alabama's repair without a browser; the HAR digest must never pass on cookies or tokens.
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

// A bundle as Next.js leaves it: the query text in a string with escaped line breaks, beside other operations.
$bundle = 'x={a:1},"\\n\\tquery codeOfAlabamaTitles {\\n\\t\\ttitles: codeOfAlabamaTitles\\n\\t}\\n":{kind:"Document"},'
    . '"\\n\\tquery codeOfAlabamaSection($displayId: String!) {\\n\\t\\tcodesOfAlabama(\\n\\t\\t\\twhere: { type: { eq: Section }, displayId: { eq: $displayId } }\\n\\t\\t) {\\n\\t\\t\\tdata {\\n\\t\\t\\t\\ttitle\\n\\t\\t\\t\\tcontent\\n\\t\\t\\t}\\n\\t\\t}\\n\\t}\\n":{kind:"Document"},'
    . '"mutation saveThing { save }"';
$ops = readerGraphqlOperations([$bundle], ['code', 'of', 'alabama', 'section']);
$check('operations are found in a bundle', count($ops) === 2, json_encode(array_column($ops, 'name')));
$check('the operation matching the page and its parameter ranks first', ($ops[0]['name'] ?? '') === 'codeOfAlabamaSection', json_encode(array_column($ops, 'name')));
$check('escaped line breaks are undone and the body is complete', str_contains($ops[0]['text'] ?? '', "displayId: { eq: \$displayId } }") && str_ends_with(rtrim($ops[0]['text'] ?? ''), '}') && !str_contains($ops[0]['text'] ?? '', '\\n'), $ops[0]['text'] ?? '');
$check('mutations are never offered', !in_array('saveThing', array_column($ops, 'name'), true));

// HAR: only the site's data requests, with no headers at all and no secrets in the address.
$har = json_encode(['log' => ['entries' => [
    ['_resourceType' => 'fetch', 'request' => ['method' => 'POST', 'url' => 'https://alison.legislature.state.al.us/graphql?token=SECRET', 'headers' => [['name' => 'Cookie', 'value' => 'sid=SECRET']], 'postData' => ['mimeType' => 'application/json', 'text' => '{"operationName":"codeOfAlabamaSection"}']], 'response' => ['status' => 200, 'content' => ['mimeType' => 'application/json', 'text' => '{"data":{}}']]],
    ['_resourceType' => 'script', 'request' => ['method' => 'GET', 'url' => 'https://alison.legislature.state.al.us/_next/a.js'], 'response' => ['status' => 200, 'content' => ['mimeType' => 'text/javascript']]],
    ['_resourceType' => 'fetch', 'request' => ['method' => 'GET', 'url' => 'https://tracker.example.com/collect'], 'response' => ['status' => 200, 'content' => ['mimeType' => 'application/json']]],
]]]);
$digest = readerHarDigest((string)$har, 'alison.legislature.state.al.us');
$check('only the site\'s data requests are kept', count($digest) === 1 && str_contains($digest[0]['request_body'], 'codeOfAlabamaSection'), json_encode($digest));
$check('no cookie or token survives', !str_contains(json_encode($digest), 'SECRET'), json_encode($digest));

// A single page can be examined without an incident.
$adhoc = readerAdHocIncident('https://www.legislature.mi.gov/Laws/MCL?objectName=mcl-559-206', 'MCL 559.206', 'us/mi');
$check('an ad hoc incident names the host and the one sample', $adhoc['host'] === 'www.legislature.mi.gov' && count($adhoc['samples']) === 1);

// The reader's own code is shown, read-only, for the functions a diagnosis needs.
$src = readerFunctionSource('sectionHeadingTokenAt');
$check('a pipeline function\'s source is available to the diagnosis', str_contains($src, 'function sectionHeadingTokenAt') && str_starts_with($src, 'legal_maint.php:'));
$check('an unknown function gives nothing', readerFunctionSource('noSuchFunctionHere') === '');

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
