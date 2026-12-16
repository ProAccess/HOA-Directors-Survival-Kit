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
$tmp = sys_get_temp_dir() . '/draft_plan_' . getmypid();
@mkdir($tmp . '/jurisdictions/us/zz/a', 0775, true);
$local = static fn(string $topic): string => $tmp . '/jurisdictions/us/zz/' . $topic . '.md';
$parent = static fn(string $topic): string => '/x/jurisdictions/us/default/' . $topic . '.md';
$item = static fn(string $topic, string $path): array => ['topic_key' => $topic, 'category' => explode('/', $topic)[0], 'found' => true, 'full_path' => $path];
// Text that rests on a bill: the one written text the plan should redraft for what it cites.
file_put_contents($local('a/billcite'), 'Under Z.S. § 4444, the board must give notice.');
file_put_contents($local('a/current'), 'Under Z.S. § 1, the board must give notice.');

$rules = ['sources' => [
    ['citation' => 'Z.S. § 1', 'url' => 'https://example.test/1', 'topic_keys' => ['a/current', 'a/stale', 'a/nobasis', 'a/missing', 'b/other', 'a/added', 'a/billcite']],
    // The law changed for a/stale: its section's text differs from the reading accepted earlier.
    ['citation' => 'Z.S. § 2', 'url' => 'https://example.test/2', 'topic_keys' => ['a/stale'], 'topic_discovery' => ['a/stale' => ['verification' => ['change' => ['detected_at' => '2026-10-14']]]]],
    ['citation' => 'Z.S. § 3', 'url' => 'https://example.test/3', 'topic_keys' => ['a/orphan'], 'admission_status' => 'rejected'],
    // A source admitted for a/added after its text was accepted: the law stated is the same, so no redraft.
    ['citation' => 'Z.S. § 5', 'url' => 'https://example.test/5', 'topic_keys' => ['a/added']],
    ['citation' => 'Z.S. § 4444', 'url' => 'https://example.test/bill', 'topic_keys' => ['a/billcite'], 'admission_status' => 'rejected', 'admission_rejected_by' => 'auto_exhausted', 'nonexistent_sections' => ['4444']],
    // A change recorded on a source no longer in use says nothing about the text.
    ['citation' => 'Z.S. § 6', 'url' => 'https://example.test/6', 'topic_keys' => ['a/current'], 'admission_status' => 'rejected', 'topic_discovery' => ['a/current' => ['verification' => ['change' => ['detected_at' => '2026-10-14']]]]],
]];
$sourcesNow = normalizeSourcesForCheck($rules);
$rules['topic_basis'] = [
    'a/current' => ['sources_signature' => topicSourceBasisSignature($sourcesNow, 'a/current')],
    'a/added' => ['sources_signature' => topicSourceBasisSignature(normalizeSourcesForCheck(['sources' => [$rules['sources'][0]]]), 'a/added')],
];

$inv = [
    $item('a/current', $local('a/current')),
    $item('a/stale', $local('a/stale')),
    $item('a/nobasis', $local('a/nobasis')),
    $item('a/missing', $parent('a/missing')),
    $item('a/inherit', $parent('a/inherit')),
    $item('a/orphan', $local('a/orphan')),
    $item('b/other', $local('b/other')),
    $item('a/added', $local('a/added')),
    $item('a/billcite', $local('a/billcite')),
    ['topic_key' => 'a/unfound', 'category' => 'a', 'found' => false, 'full_path' => ''],
];

$plan = synthesisDraftPlan($inv, $jKey, $rules, '', 'all', true);
$check('only missing: the changed law, the bill-citing text and the missing topic are drafted', $plan['planned'] === 3, json_encode($plan));
$check('only missing: current, never-based, source-added and b/other are skipped as current', $plan['skipped_current'] === 4, json_encode($plan));
$check('only missing: inherited and orphaned topics are skipped for want of a source', $plan['skipped_no_source'] === 2, json_encode($plan));
$check('the plan starts with nothing drafted and records its mode', $plan['drafted'] === 0 && $plan['only_missing'] === true, json_encode($plan));

$plan = synthesisDraftPlan($inv, $jKey, $rules, '', 'all', false);
$check('every topic: all seven with a source are drafted', $plan['planned'] === 7 && $plan['skipped_current'] === 0, json_encode($plan));

$plan = synthesisDraftPlan($inv, $jKey, $rules, '', 'a', true);
$check('a category run counts only that category', $plan['planned'] === 3, json_encode($plan));

$plan = synthesisDraftPlan($inv, $jKey, $rules, 'a/stale', 'a', true);
$check('a single-topic run counts that topic', $plan['planned'] === 1 && $plan['skipped_current'] === 0, json_encode($plan));

$processed = [buildCheckRecordKey(['topic_key' => 'a/stale'], 'adaptive_topic', null, '', 'synthesis') => true];
$plan = synthesisDraftPlan($inv, $jKey, $rules, '', 'all', true, $processed);
$check('a topic already drafted in this run is not counted again', $plan['planned'] === 2, json_encode($plan));

$skip = synthesisTopicSkip($item('a/current', $local('a/current')), $jKey, $rules, topicsWithLocalAuthority($rules), true);
$check('the shared decision gives the loop its skip reason', ($skip['reason_code'] ?? '') === 'not_missing_or_stale', json_encode($skip));
$check('the shared decision drafts a topic whose law changed', synthesisTopicSkip($item('a/stale', $local('a/stale')), $jKey, $rules, topicsWithLocalAuthority($rules), true) === null);
$check('a source added since the text was accepted is no reason to redraft', synthesisTopicSkip($item('a/added', $local('a/added')), $jKey, $rules, topicsWithLocalAuthority($rules), true) !== null);
$check('text citing a section the code does not contain is redrafted', topicTextStaleReason($rules, 'a/billcite', (string)file_get_contents($local('a/billcite'))) === 'cites_non_law');
$billOnly = ['sources' => [['citation' => 'Z.S. § 4444', 'url' => 'https://example.test/bill', 'topic_keys' => ['a/billcite'], 'admission_status' => 'rejected', 'admission_rejected_by' => 'person_cites_bill']]];
$check('a section whose only source was a bill link is not "not law": bills amend sections in force (us/ms HB 1554)', topicTextStaleReason($billOnly, 'a/billcite', 'Under Z.S. § 4444.') === '');
$check('a change on a source no longer in use is no reason', topicTextStaleReason($rules, 'a/current', (string)file_get_contents($local('a/current'))) === '');
$check('a bill section another source in use cites is law after all', topicTextStaleReason(['sources' => array_merge($rules['sources'], [['citation' => 'Z.S. § 4444', 'url' => 'https://example.test/4444', 'topic_keys' => ['a/x']]])], 'a/billcite', 'Under Z.S. § 4444.') === '');

// A source for a subject general guidance covers makes it the state's own to draft, unless the source was judged not to govern it.
$newSource = ['sources' => [['citation' => 'Z.S. § 7', 'url' => 'https://example.test/7', 'topic_keys' => ['a/inherit']]]];
$check('a source added for a subject that used general guidance gets it drafted', synthesisTopicSkip($item('a/inherit', $parent('a/inherit')), $jKey, $newSource, topicsWithLocalAuthority($newSource), true) === null);
$notGoverning = ['sources' => [['citation' => 'Z.S. § 7', 'url' => 'https://example.test/7', 'topic_keys' => ['a/inherit'], 'topic_discovery' => ['a/inherit' => ['governs_topic' => 'no']]]]];
$check('not when that source was judged not to govern the subject', synthesisTopicSkip($item('a/inherit', $parent('a/inherit')), $jKey, $notGoverning, topicsWithLocalAuthority($notGoverning), true) !== null);
array_map('unlink', glob($tmp . '/jurisdictions/us/zz/a/*') ?: []);
@rmdir($tmp . '/jurisdictions/us/zz/a');
@rmdir($tmp . '/jurisdictions/us/zz');
@rmdir($tmp . '/jurisdictions/us');
@rmdir($tmp . '/jurisdictions');
@rmdir($tmp);

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
