<?php

/**
 * The Authority gauge counts every subject a state has a source for, not only those a check has since confirmed.
 *
 * It read the last check run's evidence alone, so a state whose sources came from reading a whole act and which
 * had not been checked since showed 0 of 35 beside a source list that covered a third of them (Indiana, Tennessee,
 * 2026-10-02). Nothing is read from disk but the check run, which a made-up state does not have.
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

$topics = ['meetings/notice_requirement', 'meetings/minutes_requirement', 'election/quorum', 'reserves/study_requirement'];
$count = static fn(array $sources): int => jurisdictionReadinessSummary('test/authority-' . getmypid(), 'system', $GLOBALS['topics'], ['sources' => $sources], '', 'current')['authority_count'];

echo "A: an admitted source gives its subjects authority with no check run\n";
$check('no sources, none', $count([]) === 0);
$check('one source for two subjects, two', $count([['citation' => 'X § 1', 'topic_keys' => ['meetings/notice_requirement', 'meetings/minutes_requirement']]]) === 2);
$check('two sources for one subject count it once', $count([['topic_keys' => ['election/quorum']], ['topic_keys' => ['election/quorum']]]) === 1);

echo "\nB: what is not authority is not counted\n";
$check('a rejected source gives none', $count([['admission_status' => 'rejected', 'topic_keys' => ['election/quorum']]]) === 0);
$check('a source recorded as not governing the subject gives none', $count([['topic_keys' => ['election/quorum'], 'topic_discovery' => ['election/quorum' => ['governs_topic' => 'no']]]]) === 0);
$check('a subject no longer in the manifest is not counted', $count([['topic_keys' => ['retired/topic']]]) === 0);

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
