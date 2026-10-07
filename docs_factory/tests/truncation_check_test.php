<?php

/**
 * Text that stops mid-sentence is refused for acceptance; text that is complete must not be.
 *
 * An odd number of asterisks means an emphasis marker was left open. A template expression such as
 * {ceil(num_homes * 0.2)} contains a multiplication asterisk, which made a finished draft read as cut off
 * (Illinois quorum, 2026-10-05). Nothing is read from the web or written to disk.
 */

chdir(dirname(__DIR__, 2));
require_once 'docs_factory/config.php';
require_once 'vendor/autoload.php';

use HOAKit\AI\AbstractAiClient;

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
$cut = static fn(string $t): bool => AbstractAiClient::looksTruncated($t);

echo "A: complete text with a multiplication in an expression\n";
$draft = "Under the Act, *20% of the membership* constitutes a quorum. With {num_homes} homes, 20% works out to at least {ceil(num_homes * 0.2)} members.\n\nIf an election is questioned, that entry is often what settles it.";
$check('the Illinois draft is complete', !$cut($draft));
$check('a nested expression with a multiplication is complete', !$cut('We need {ifThen(num_homes > 10, {num_homes * 2}, 5)} members present.'));
$check('several expressions with multiplications are complete', !$cut('Quorum is {ceil(a * 0.2)} of {b * 3} members.'));
$check('emphasis and an expression ending the text', !$cut('The figure is *about* {ceil(num_homes * 0.2)}'));

echo "\nB: genuinely cut-off text is still caught\n";
$check('an emphasis marker left open', $cut('Quorum is *20% of the membership.'));
$check('an emphasis marker left open, beside an expression', $cut('Quorum is {ceil(n * 0.2)} and *20% of the membership.'));
$check('ending mid-sentence', $cut('Directors continue to serve until a valid election seats their'));
$check('cut off inside an expression', $cut('At least {ceil(num_homes * 0.2'));
$check('an unclosed brace before the end', $cut('At least {ceil(num_homes * 0.2) members are needed.'));

echo "\nC: unchanged behaviour\n";
$check('empty text is not flagged', !$cut(''));
$check('plain complete text', !$cut('Quorum is the minimum share of the membership.'));
$check('two emphasis markers', !$cut('*Quorum* is the *minimum* share.'));
$check('ending in a balanced expression', !$cut('Notice must go out {ifThen(a, "10 days", "30 days")}'));
$check('a trailing HTML comment is ignored', !$cut('Complete sentence. <!-- note -->'));

echo "\nD: list styles that are complete\n";
$check('asterisk bullets are not emphasis markers', !$cut("Steps:\n\n* Accept the appointment.\n* Record it.\n* Keep it on file."));
$check('italic labels beside asterisk bullets', !$cut("*The threshold.* Count members.\n\n* Accept proxies.\n* Record them.\n\n*Documentation.* Note the count."));
$check('a list of bare items ends complete', !$cut("We should:\n- adopt a consistent format\n- approve minutes promptly\n- keep approved minutes in a minute book"));
$check('a numbered list of bare items ends complete', !$cut("Steps:\n1. Send notice\n2. Hold the meeting\n3. Record the vote"));

echo "\nE: list endings that are still cut off\n";
$check('a punctuated list whose last item is bare', $cut("We should:\n- adopt a consistent format.\n- approve minutes promptly.\n- keep approved minutes in a minute book"));
$check('a single bare bullet', $cut("We should:\n- keep approved minutes in a minute"));
$check('an unclosed emphasis marker after bullets', $cut("Steps:\n* Accept it.\n* Record it, *and"));
$check('prose after a bare list that stops mid-sentence', $cut("We should:\n- adopt a format\n- approve minutes\n\nThe board should then"));

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
