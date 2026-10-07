<?php

/**
 * Checks that a weak per-subject source rating does not count as coverage, and that deleting or rejecting a
 * source reopens the subjects it alone covered.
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
        echo "  FAIL  $l  -> $got\n";
    }
};

echo "1: coverage needs adequate per-subject confidence\n";
$weak   = ['topic_discovery' => ['a/b' => ['confidence' => 0.2]]];
$strong = ['topic_discovery' => ['a/b' => ['confidence' => 0.88]]];
$check('a 0.2 rating is not coverage', !sourceCoversTopicAdequately($weak, 'a/b'));
$check('a 0.88 rating is coverage', sourceCoversTopicAdequately($strong, 'a/b'));
$check('no per-subject record keeps the tag', sourceCoversTopicAdequately(['topic_discovery' => []], 'a/b'));
$check('another subject\'s rating does not apply', sourceCoversTopicAdequately($weak, 'c/d'));
$confirmed = ['topic_discovery' => ['a/b' => ['confidence' => 0.2, 'confirmed_by_person' => date('c')]]];
$check('a person\'s confirmation overrides a low rating', sourceCoversTopicAdequately($confirmed, 'a/b'));

$jKey = 'test/coverageconfirm';
$dir = systemBase() . '/jurisdictions/' . $jKey;
@mkdir($dir, 0775, true);
file_put_contents($dir . '/rules.json', json_encode(['jurisdiction_label' => 'T', 'sources' => [['citation' => 'c', 'url' => 'https://x', 'topic_keys' => ['a/b'], 'topic_discovery' => $confirmed['topic_discovery']]]]));
$back = loadRulesJson($jKey, 'system');
$check('the confirmation survives a read', !empty($back['sources'][0]['topic_discovery']['a/b']['confirmed_by_person'] ?? ''), json_encode($back['sources'][0]['topic_discovery'] ?? null));
@unlink($dir . '/rules.json');
@rmdir($dir);
@rmdir(dirname($dir));

echo "1b: only a manual search applies the AI-rating test\n";
$jKey = 'test/coveragerule';
$dir = systemBase() . '/jurisdictions/' . $jKey;
@mkdir($dir, 0775, true);
file_put_contents($dir . '/rules.json', json_encode(['jurisdiction_label' => 'T', 'sources' => [[
    'citation' => 'c', 'url' => 'https://x', 'topic_keys' => ['a/b'], 'admission_status' => 'admitted', 'discovered_at' => date('c'),
    'topic_discovery' => ['a/b' => ['confidence' => 0.2]],
]]]));
$check('automatic checks still count a weakly rated source as covering', !empty(sourceDiscoveryExistingRegistration($jKey, 'system', 'a/b')['registered_reliable']));
$check('a manual search does not', empty(sourceDiscoveryExistingRegistration($jKey, 'system', 'a/b', true)['registered_reliable']));
@unlink($dir . '/rules.json');
@rmdir($dir);
@rmdir(dirname($dir));

echo "2: removing a source reopens subjects it alone covered\n";
$src = static fn(string $c, array $topics, string $status = 'admitted'): array => ['citation' => $c, 'url' => 'https://x/' . $c, 'topic_keys' => $topics, 'admission_status' => $status];
$future = date('c', time() + 20 * 86400);
$status = ['a/b' => ['recheck_after' => $future], 'c/d' => ['recheck_after' => $future], 'e/f' => ['recheck_after' => $future]];

$before = [$src('one', ['a/b', 'c/d']), $src('two', ['c/d'])];
$after  = [$src('two', ['c/d'])];
$reopened = sourceDiscoveryReopenAfterRemoval($before, $after, $status);
$check('subject only the deleted source covered is reopened', $reopened === ['a/b'], json_encode($reopened));
$check('its window is now past', strtotime($status['a/b']['recheck_after']) <= time());
$check('subject another source covers stays settled', strtotime($status['c/d']['recheck_after']) > time());
$check('unrelated subject stays settled', strtotime($status['e/f']['recheck_after']) > time());

$status = ['a/b' => ['recheck_after' => $future]];
$reopened = sourceDiscoveryReopenAfterRemoval([$src('one', ['a/b'])], [$src('one', ['a/b'], 'rejected')], $status);
$check('rejecting a source reopens like deleting it', $reopened === ['a/b'], json_encode($reopened));

$status = ['a/b' => ['recheck_after' => $future]];
$reopened = sourceDiscoveryReopenAfterRemoval([$src('one', ['a/b'], 'rejected')], [], $status);
$check('deleting an already-rejected source reopens nothing', $reopened === [], json_encode($reopened));

$status = ['a/b' => ['recheck_after' => $future], 'c/d' => ['recheck_after' => $future]];
$reopened = sourceDiscoveryReopenAfterRemoval([$src('one', ['a/b', 'c/d'])], [$src('one', ['c/d'])], $status);
$check('unticking a topic on a source that stays reopens that topic', $reopened === ['a/b'], json_encode($reopened));
$check('the topic still ticked stays settled', strtotime($status['c/d']['recheck_after']) > time());

echo "3: what counts as a subject with a source\n";
$linked = sourceLinkedTopics(['sources' => [
    ['topic_keys' => ['a/b', 'c/d'], 'admission_status' => 'admitted', 'topic_discovery' => ['c/d' => ['governs_topic' => 'no']]],
    ['topic_keys' => ['e/f'], 'admission_status' => 'rejected'],
    ['topic_keys' => ['g/h'], 'admission_status' => ''],
]]);
$check('an active source links its subject', isset($linked['a/b']) && isset($linked['g/h']));
$check('a rejected source does not', !isset($linked['e/f']));
$check('a source that says it does not govern the subject does not', !isset($linked['c/d']));

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
