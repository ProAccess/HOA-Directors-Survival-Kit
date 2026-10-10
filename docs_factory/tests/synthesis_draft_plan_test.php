<?php

/**
 * A synthesis run counts the topics it will draft before it starts.
 *
 * With "Only missing or out of date", progress used to read "n of <every topic in the inventory>", skipped topics
 * included, so a run drafting 12 topics looked like one redrafting 35. synthesisDraftPlan() counts the run's real
 * workload with the same decision the drafting loop uses (synthesisTopicSkip). Nothing is read from the web or disk.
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

$jKey = 'us/zz';
$local = static fn(string $topic): string => '/x/jurisdictions/us/zz/' . $topic . '.md';
$parent = static fn(string $topic): string => '/x/jurisdictions/us/default/' . $topic . '.md';
$item = static fn(string $topic, string $path): array => ['topic_key' => $topic, 'category' => explode('/', $topic)[0], 'found' => true, 'full_path' => $path];

$rules = ['sources' => [
    ['citation' => 'Z.S. § 1', 'url' => 'https://example.test/1', 'topic_keys' => ['a/current', 'a/stale', 'a/nobasis', 'a/missing', 'b/other']],
    ['citation' => 'Z.S. § 2', 'url' => 'https://example.test/2', 'topic_keys' => ['a/stale']],
    ['citation' => 'Z.S. § 3', 'url' => 'https://example.test/3', 'topic_keys' => ['a/orphan'], 'admission_status' => 'rejected'],
]];
$sourcesNow = normalizeSourcesForCheck($rules);
$rules['topic_basis'] = [
    'a/current' => ['sources_signature' => topicSourceBasisSignature($sourcesNow, 'a/current')],
    // Drafted before § 2 was admitted for it.
    'a/stale' => ['sources_signature' => topicSourceBasisSignature(normalizeSourcesForCheck(['sources' => [$rules['sources'][0]]]), 'a/stale')],
];

$inv = [
    $item('a/current', $local('a/current')),
    $item('a/stale', $local('a/stale')),
    $item('a/nobasis', $local('a/nobasis')),
    $item('a/missing', $parent('a/missing')),
    $item('a/inherit', $parent('a/inherit')),
    $item('a/orphan', $local('a/orphan')),
    $item('b/other', $local('b/other')),
    ['topic_key' => 'a/unfound', 'category' => 'a', 'found' => false, 'full_path' => ''],
];

$plan = synthesisDraftPlan($inv, $jKey, $rules, '', 'all', true);
$check('only missing: stale, never-based, missing and b/other are drafted', $plan['planned'] === 4, json_encode($plan));
$check('only missing: the current topic is skipped as current', $plan['skipped_current'] === 1, json_encode($plan));
$check('only missing: inherited and orphaned topics are skipped for want of a source', $plan['skipped_no_source'] === 2, json_encode($plan));
$check('the plan starts with nothing drafted and records its mode', $plan['drafted'] === 0 && $plan['only_missing'] === true, json_encode($plan));

$plan = synthesisDraftPlan($inv, $jKey, $rules, '', 'all', false);
$check('every topic: all five with a source are drafted', $plan['planned'] === 5 && $plan['skipped_current'] === 0, json_encode($plan));

$plan = synthesisDraftPlan($inv, $jKey, $rules, '', 'a', true);
$check('a category run counts only that category', $plan['planned'] === 3, json_encode($plan));

$plan = synthesisDraftPlan($inv, $jKey, $rules, 'a/stale', 'a', true);
$check('a single-topic run counts that topic', $plan['planned'] === 1 && $plan['skipped_current'] === 0, json_encode($plan));

$processed = [buildCheckRecordKey(['topic_key' => 'a/stale'], 'adaptive_topic', null, '', 'synthesis') => true];
$plan = synthesisDraftPlan($inv, $jKey, $rules, '', 'all', true, $processed);
$check('a topic already drafted in this run is not counted again', $plan['planned'] === 3, json_encode($plan));

$skip = synthesisTopicSkip($item('a/current', $local('a/current')), $jKey, $rules, topicsWithLocalAuthority($rules), true);
$check('the shared decision gives the loop its skip reason', ($skip['reason_code'] ?? '') === 'not_missing_or_stale', json_encode($skip));
$check('the shared decision drafts a stale topic', synthesisTopicSkip($item('a/stale', $local('a/stale')), $jKey, $rules, topicsWithLocalAuthority($rules), true) === null);

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
