<?php
chdir(dirname(__DIR__, 2));   // repo root, so the suite runs from any checkout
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
        echo "  FAIL  $l  -> $got\n";
    }
};
$setVersion = function (int $v) {
    file_put_contents(sys_get_temp_dir() . '/statute_version', (string)$v);
};

// A scratch jurisdiction so no real rules.json is touched.
$jKey = 'test/changedetect';
$dir = systemBase() . '/jurisdictions/' . $jKey;
@mkdir($dir, 0775, true);
$url = 'http://127.0.0.1:8898/';

$screen = function (array &$source) use ($jKey, $url) {
    $v = screenSourceLink($source, 20);
    applySourceLinkVerdict($source, $v, date('c'), $jKey, 'system');
    return $v;
};

$source = [
    'citation' => 'Utah Code § 57-8a-109',
    'url' => $url,
    'topic_keys' => ['architectural/approval_authority'],
    'topic_discovery' => ['architectural/approval_authority' => ['admission_status' => 'admitted']],
];

echo "1: first screen records the baseline\n";
$setVersion(1);
$screen($source);
$v = $source['topic_discovery']['architectural/approval_authority']['verification'] ?? [];
$check('proof recorded', !empty($v), json_encode(array_keys($v)));
$check('content_hash stored on the block', trim((string)($v['content_hash'] ?? '')) !== '', '(missing)');
$check('evidence file readable by that hash', loadSourceEvidence($jKey, 'system', (string)$v['content_hash']) !== '', '(empty)');
$check('no change reported', empty($v['change']), json_encode($v['change'] ?? []));
$baselineHash = (string)$v['content_hash'];

echo "\n2: page reflows + rotating footer -> silent rebaseline, no alarm\n";
$setVersion(2);
$screen($source);
$v = $source['topic_discovery']['architectural/approval_authority']['verification'];
$check('no change reported', empty($v['change']), json_encode($v['change'] ?? []));
$check('hash was refreshed', (string)$v['content_hash'] !== $baselineHash, 'unchanged');
$check('change-check timestamped', !empty($v['last_change_check']), '(missing)');
$cosmeticHash = (string)$v['content_hash'];

echo "\n3: section actually amended -> change recorded\n";
$setVersion(3);
$screen($source);
$v = $source['topic_discovery']['architectural/approval_authority']['verification'];
$c = (array)($v['change'] ?? []);
$check('change recorded', !empty($c), '(none)');
$check('counts the added words', (int)($c['words_added'] ?? 0) >= 3, (string)($c['words_added'] ?? 0));
$check('baseline NOT overwritten', (string)$v['content_hash'] === $cosmeticHash, 'baseline moved by itself');
$check('baseline hash referenced', (string)($c['baseline_content_hash'] ?? '') === $cosmeticHash, (string)($c['baseline_content_hash'] ?? ''));
$check('new text kept for the diff', loadSourceEvidence($jKey, 'system', (string)$c['current_content_hash']) !== '', '(empty)');
$check('mentions the new deadline', str_contains(strtolower((string)$c['current_excerpt_opening']), 'forty-five days'), (string)$c['current_excerpt_opening']);

echo "\n4: the integrity check reports it as needing a look\n";
file_put_contents($dir . '/rules.json', json_encode(['jurisdiction_label' => 'Change Detection Test', 'sources' => [$source]], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
$found = null;
foreach (sourceIntegrityFindings($jKey, 'system') as $f) if ($f['code'] === 'source_text_changed') $found = $f;
$check('source_text_changed raised', $found !== null, '(not raised)');
if ($found) {
    $check('severity review', $found['severity'] === 'review', $found['severity']);
    echo "     detail: " . $found['detail'] . "\n";
    echo "     repair: " . $found['repair'] . "\n";
}

echo "\n5: re-screening the SAME amended page does not re-alarm or drift\n";
$before = $source['topic_discovery']['architectural/approval_authority']['verification']['change'];
$screen($source);
$after = $source['topic_discovery']['architectural/approval_authority']['verification']['change'];
$check('same change, not re-detected as new', $after['current_content_hash'] === $before['current_content_hash'], 'drifted');
$check('baseline still the reviewed text', (string)$source['topic_discovery']['architectural/approval_authority']['verification']['content_hash'] === $cosmeticHash, 'moved');

echo "\n6: a person marking it reviewed accepts the new text\n";
$accepted = acceptSourceTextChanges($source, $jKey, 'system', date('c'));
$v = $source['topic_discovery']['architectural/approval_authority']['verification'];
$check('one topic accepted', $accepted === 1, (string)$accepted);
$check('change cleared', empty($v['change']), json_encode($v['change'] ?? []));
$check('baseline moved to the new text', (string)$v['content_hash'] === (string)$before['current_content_hash'], (string)$v['content_hash']);
$check('records what it was accepted from', (string)($v['baseline_accepted_from'] ?? '') === $cosmeticHash, (string)($v['baseline_accepted_from'] ?? ''));

file_put_contents($dir . '/rules.json', json_encode(['jurisdiction_label' => 'Change Detection Test', 'sources' => [$source]], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
$still = false;
foreach (sourceIntegrityFindings($jKey, 'system') as $f) if ($f['code'] === 'source_text_changed') $still = true;
$check('finding gone after acceptance', !$still, 'still reported');

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
