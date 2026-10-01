<?php

/**
 * Reading a whole statute document: segmentation, the address guard, and the read loop with the
 * AI replaced by stubs. No network and no writes.
 *
 * Indiana's homeowners act is one PDF whose text repeats each section number in a contents list
 * and a running header before the real heading, and its headings carry the "IC" designation that
 * section anchoring did not recognize until 2026-10-01 (it anchored the contents list instead).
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

$text = implode("\n", [
    'Chapter 3. Homeowners Associations',
    '32-25.5-3-1',
    '32-25.5-3-2',
    'IC 32-25.5-3-1',
    'Roster of members',
    'Sec. 1. (a) A homeowners association shall maintain a current roster of all members of the association and the mailing address of each member, and shall make it available on request.',
    'IC 32-25.5-3-2',
    'Indiana Code 2017',
    'Special meetings',
    'Sec. 2. (a) A board shall hold a special meeting of the members if members holding at least ten percent of the votes request it in writing, and shall give notice of it.',
    'IC 32-25.5-3-2. (4) A violation of this section has occurred.',
    'IC 32-21-1-1',
    'Sec. 1. A conveyance of land must be in writing, signed by the person conveying it, and acknowledged before an officer authorized to take acknowledgments.',
]);

echo "A: segmentation keeps the real section text\n";
$sections = documentIngestSegment('us/in', $text, 'Ind. Code');
$check('both act sections found', array_keys($sections) === ['32-25.5-3-1', '32-25.5-3-2'], json_encode(array_keys($sections)));
$check('the contents entries are not taken as the section', str_contains($sections['32-25.5-3-1'] ?? '', 'current roster'), (string)($sections['32-25.5-3-1'] ?? ''));
$check('a wrapped cross-reference does not replace the real heading', str_contains($sections['32-25.5-3-2'] ?? '', 'special meeting'), (string)($sections['32-25.5-3-2'] ?? ''));
$check('a section outside every recorded act is skipped', !isset($sections['32-21-1-1']));
$check('anchoring recognizes the IC designation', sectionHeadingTokenAt('IC 32-25.5-3-3') === '32-25.5-3-3', sectionHeadingTokenAt('IC 32-25.5-3-3'));

echo "\nB: only public web addresses may be typed in\n";
foreach (['http://127.0.0.1/x.pdf', 'http://10.0.0.5/x.pdf', 'http://192.168.1.1/', 'file:///etc/passwd', 'ftp://example.com/x.pdf', 'http://localhost/'] as $url) {
    $check("refused: $url", !documentIngestUrlAllowed($url));
}
$check('allowed: a public address', documentIngestUrlAllowed('https://8.8.8.8/x.pdf'));

echo "\nC: only a confirmed pairing counts, and a section the page check refuses is not read\n";
$classify = static fn(string $citation, string $t, array $topics): array => ['topics' => ['meetings/notice_requirement' => 'notice of special meetings', 'records/member_access' => 'roster'], 'failed' => false];
$confirm = static fn(array $topic, string $citation, string $t): array => ['matches' => $topic['topic_key'] === 'meetings/notice_requirement' && str_contains($t, 'special meeting') ? 'yes' : 'no', 'reason' => 'stub'];
$contains = static fn(string $citation): array => ['contains' => true, 'excerpt' => ''];
$definitions = ['meetings/notice_requirement' => ['topic_key' => 'meetings/notice_requirement', 'description' => ''], 'records/member_access' => ['topic_key' => 'records/member_access', 'description' => '']];
$plan = documentIngestPairs($sections, $definitions, 'Ind. Code', $classify, $confirm, $contains);
$check('one pairing confirmed', count($plan['pairs']) === 1, json_encode(array_column($plan['pairs'], 'citation')));
$check('it is the special-meetings section', ($plan['pairs'][0]['citation'] ?? '') === 'Ind. Code § 32-25.5-3-2', json_encode(array_column($plan['pairs'], 'citation')));
$refused = documentIngestPairs($sections, $definitions, 'Ind. Code', $classify, $confirm, static fn(string $c): array => ['contains' => false, 'reason' => 'repealed']);
$check('refused sections are reported, not read', $refused['sections_read'] === 0 && count($refused['not_on_page']) === 2 && !$refused['pairs'], json_encode($refused));
$down = documentIngestPairs($sections, $definitions, 'Ind. Code', static fn(): array => ['topics' => [], 'failed' => true], $confirm, $contains);
$check('an unreachable AI stops at the first section', $down['unavailable'] === true && $down['sections_read'] === 1, json_encode($down));

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
