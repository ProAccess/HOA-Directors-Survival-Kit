<?php

/**
 * A session token rides on top of a stable address and expires. us/mi MCL 559.206 was stored
 * with ASP.NET's cookieless "/(S(...))/" segment; stripping it gave the same PDF and the same
 * statutory text. These pin what is stripped, and what is deliberately left alone.
 */

chdir(dirname(__DIR__, 2));
require_once 'docs_factory/config.php';
require_once 'docs_factory/utilities/legal_maint.php';

$pass = 0;
$fail = 0;
$check = function (string $label, string $in, string $want) use (&$pass, &$fail) {
    $got = sourceUrlStripSessionToken($in);
    if ($got === $want) {
        $pass++;
        echo "  PASS  $label\n";
    } else {
        $fail++;
        echo "  FAIL  $label  -> $got\n";
    }
};

echo "A: session tokens are removed\n";
$check(
    'ASP.NET cookieless segment (the Michigan case)',
    'https://www.legislature.mi.gov/(S(jqsmu5khkakur0v0s5qy24eh))/documents/mcl/pdf/mcl-559-206.pdf',
    'https://www.legislature.mi.gov/documents/mcl/pdf/mcl-559-206.pdf'
);
$check(
    'stacked cookieless segments',
    'https://example.gov/(S(abc))(F(def))/page.aspx',
    'https://example.gov/page.aspx'
);
$check('Java path parameter', 'https://example.gov/law/sec.jsp;jsessionid=A1B2C3?x=1', 'https://example.gov/law/sec.jsp?x=1');
$check('PHP session in query, other params kept', 'https://example.gov/s.php?PHPSESSID=abc&section=12', 'https://example.gov/s.php?section=12');
$check('session as the only query param', 'https://example.gov/s.php?jsessionid=abc', 'https://example.gov/s.php');

echo "\nB: ordinary addresses are left alone\n";
$check(
    'Michigan stable URL',
    'https://www.legislature.mi.gov/Laws/MCL?objectName=mcl-559-169',
    'https://www.legislature.mi.gov/Laws/MCL?objectName=mcl-559-169'
);
// Some code sites use sid for a section id; stripping it would break a working link.
$check('sid is not a session key', 'https://example.gov/code?sid=34.08.590', 'https://example.gov/code?sid=34.08.590');
$check(
    'parentheses in a real path are kept',
    'https://example.gov/codes/title(5)/sec-10',
    'https://example.gov/codes/title(5)/sec-10'
);

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
