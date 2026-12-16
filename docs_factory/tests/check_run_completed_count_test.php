<?php

/**
 * Checks that a saved run's completed_count follows its records, so discarding drafts cannot leave a later
 * cached run reporting drafts that no longer exist.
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

$synth = static fn(string $t): array => ['record_stage' => 'synthesis', 'entity' => ['topic_key' => $t]];
$evid  = static fn(string $t): array => ['record_stage' => 'evidence', 'entity' => ['topic_key' => $t]];

$run = [
    'category' => 'all',
    'topic_key' => '',
    'run_mode' => 'synthesis_only',
    'completed_count' => 25,
    'records' => [$synth('a/one'), $synth('a/two'), $evid('a/one'), $evid('b/three')],
];
checkRunRefreshCompletedCount($run);
$check('synthesis run counts its remaining drafts, not evidence', $run['completed_count'] === 2, (string)$run['completed_count']);

$run['records'] = [$evid('a/one')];
checkRunRefreshCompletedCount($run);
$check('no drafts left gives 0, not the stale figure', $run['completed_count'] === 0, (string)$run['completed_count']);

$run = ['category' => 'all', 'topic_key' => '', 'run_mode' => 'evidence_only', 'completed_count' => 9, 'records' => [$evid('a/one'), $evid('a/one'), $evid('b/two')]];
checkRunRefreshCompletedCount($run);
$check('evidence run counts topics with evidence', $run['completed_count'] === 2, (string)$run['completed_count']);

$run = ['category' => 'a', 'topic_key' => '', 'run_mode' => 'synthesis_only', 'records' => [$synth('a/one'), $synth('b/two')]];
checkRunRefreshCompletedCount($run);
$check('category-scoped run ignores other categories', $run['completed_count'] === 1, (string)$run['completed_count']);

$before = [['record_id' => 'a', 'record_stage' => 'synthesis', 'entity' => ['topic_key' => 'a/one']], ['record_id' => 'b', 'record_stage' => 'evidence', 'entity' => ['topic_key' => 'a/two']]];
$after = array_merge($before, [['record_id' => 'c', 'record_stage' => 'synthesis', 'entity' => ['topic_key' => 'a/two']], ['record_id' => 'd', 'record_stage' => 'synthesis', 'entity' => ['topic_key' => 'b/three']]]);
$check('only drafts created by this request count as generated', countNewlyDraftedTopics($after, $before, '', 'all') === 2, (string)countNewlyDraftedTopics($after, $before, '', 'all'));
$check('a reused run generated nothing', countNewlyDraftedTopics($before, $before, '', 'all') === 0);
$check('generated drafts outside the request\'s category are not counted', countNewlyDraftedTopics($after, $before, '', 'a') === 1, (string)countNewlyDraftedTopics($after, $before, '', 'a'));

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
