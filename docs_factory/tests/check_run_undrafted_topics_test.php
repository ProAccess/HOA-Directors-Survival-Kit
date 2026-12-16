<?php

/**
 * A replayed run must not hide a subject that has a source but no text and no draft: the source arrived after the
 * run, so replaying the run drafts nothing for it and the 'Generate Adaptive Topics' step never clears.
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

$topic = 'meetings/notice_requirement';
$j = 'test/undrafted';
$base = systemBase() . '/jurisdictions';
$parentFile = $base . '/test/default/meetings/notice_requirement.md';
$localFile = $base . '/' . $j . '/meetings/notice_requirement.md';
@mkdir(dirname($parentFile), 0775, true);
@mkdir(dirname($localFile), 0775, true);
file_put_contents($parentFile, 'general guidance');

$rules = ['sources' => [['citation' => 'c', 'url' => 'https://x', 'topic_keys' => [$topic], 'admission_status' => 'admitted']]];
$run = ['records' => [['record_stage' => 'evidence', 'entity' => ['topic_key' => $topic]]]];

$out = checkRunUndraftedTopics($j, 'system', $rules, $run, '', 'all');
$check('a sourced subject with only general guidance and no draft is awaiting', $out === [$topic], json_encode($out));

$run['records'][] = ['record_stage' => 'synthesis', 'entity' => ['topic_key' => $topic]];
$check('a draft in the run clears it', checkRunUndraftedTopics($j, 'system', $rules, $run, '', 'all') === []);

// us/ct 2026-10-14: the draft was accepted and written, then retired when its only source was set aside; a new source came.
$run['records'] = [['record_stage' => 'synthesis', 'entity' => ['topic_key' => $topic], 'decision' => 'accepted', 'auto_applied' => true]];
$check('a draft whose written text was retired does not clear it', checkRunUndraftedTopics($j, 'system', $rules, $run, '', 'all') === [$topic]);
file_put_contents($localFile, 'local text');
$check('while that text is still on file, nothing is awaited', checkRunUndraftedTopics($j, 'system', $rules, $run, '', 'all') === []);
@unlink($localFile);
$run['records'] = [['record_stage' => 'synthesis', 'entity' => ['topic_key' => $topic], 'decision' => 'accepted', 'auto_applied' => false]];
$check('an accepted draft not yet written still clears it (writing it is the next step)', checkRunUndraftedTopics($j, 'system', $rules, $run, '', 'all') === []);

$run['records'] = [];
file_put_contents($localFile, 'local text');
$check('text of its own clears it', checkRunUndraftedTopics($j, 'system', $rules, $run, '', 'all') === []);
@unlink($localFile);

$rules['sources'][0]['admission_status'] = 'rejected';
$check('a rejected source does not count', checkRunUndraftedTopics($j, 'system', $rules, $run, '', 'all') === []);
$rules['sources'][0]['admission_status'] = 'admitted';

$check('a subject outside the run\'s scope is ignored', checkRunUndraftedTopics($j, 'system', $rules, $run, '', 'election') === []);

echo "readiness ignores a draft that can never be written\n";
$rj = 'test/unwritable';
$rdir = $base . '/' . $rj;
@mkdir($rdir, 0775, true);
$draft = static fn(string $decision): array => ['record_id' => 'chk_x', 'record_stage' => 'synthesis', 'entity' => ['topic_key' => $topic, 'type' => 'adaptive_topic'], 'decision' => $decision, 'accepted_text' => 'text', 'recommended_text' => 'text', 'checked_at' => date('c')];
$sourceFor = static fn(string $status): array => ['sources' => [['citation' => 'c', 'url' => 'https://x', 'topic_keys' => [$topic], 'admission_status' => $status]]];
$ready = static function (array $rules, string $decision) use ($rj, $topic, $draft): array {
    saveCheckRun($rj, 'system', ['run_id' => 'r', 'checked_at' => date('c'), 'status' => 'completed', 'records' => [$draft($decision)]]);
    return jurisdictionReadinessSummary($rj, 'system', [$topic], $rules, '', 'current');
};
$r = $ready($sourceFor('admitted'), 'accepted');
$check('an accepted draft with an active source is still to be written', $r['ready_blue'] === 1, json_encode($r));
$r = $ready($sourceFor('rejected'), 'accepted');
$check('an accepted draft whose only source was set aside is not counted', $r['ready_blue'] === 0, json_encode($r));
$r = $ready($sourceFor('admitted'), 'deferred');
$check('a pending draft with an active source is still to be reviewed', $r['review_pending'] === 1, json_encode($r));
$r = $ready($sourceFor('rejected'), 'deferred');
$check('a pending draft whose only source was set aside is not counted', $r['review_pending'] === 0, json_encode($r));
@unlink(aiChecksFile($rj, 'system'));
@rmdir($rdir . '/meetings');
@rmdir($rdir);

@unlink($parentFile);
@rmdir(dirname($parentFile));
@rmdir(dirname($parentFile, 2));
@rmdir(dirname($parentFile, 3) . '/test/default');
@rmdir(dirname($localFile));
@rmdir(dirname($localFile, 2));
@rmdir($base . '/test');

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
