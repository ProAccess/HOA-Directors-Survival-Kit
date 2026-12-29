<?php

/** Estimates shown to users rest on enough real runs, and the reason given for extra AI work is the true one. */

require dirname(__DIR__, 2) . '/vendor/autoload.php';

use HOAKit\AI\AiCallCalibrator;
use HOAKit\GovdocModifiedService;
use HOAKit\ProcessingTimes;

$passed = 0;
$check = static function (bool $ok, string $claim) use (&$passed): void {
    if (!$ok) throw new RuntimeException("FAILED: {$claim}");
    $passed++;
};
$dir = sys_get_temp_dir() . '/hoa-times-' . bin2hex(random_bytes(8));
mkdir($dir, 0700);
putenv('AI_STATE_DIR=' . $dir);
try {
    $check(ProcessingTimes::key('create', 'directors-handbook', 'draft', 'ai', 'CA') === 'create|directors-handbook|draft|ai|CA', 'a run is identified by its publication and state');
    foreach ([['other', 'guide', 'pdf', '', ''], ['publish', '', 'pdf', '', ''], ['publish', 'Smith Family Copy', 'pdf', '', ''], ['publish', 'guide', '../x', '', ''], ['publish', 'guide', 'pdf', 'A B', ''], ['publish', 'guide', 'pdf', '', 'Ohio']] as $bad) {
        $check(ProcessingTimes::key(...$bad) === null, 'an unexpected value is refused: ' . implode('|', $bad));
    }
    $manifest = ['publications' => [['id' => 'users-guide', 'entry_file' => 'Users Guide.md'], ['id' => 'admin-guide', 'entry_file' => 'Admin Guide.md']]];
    $check(ProcessingTimes::publicationId($manifest, 'Admin Guide.md') === 'admin-guide', 'publications sharing a folder are timed apart');
    $check(ProcessingTimes::publicationId($manifest, 'Other.md') === '' && ProcessingTimes::publicationId([], 'Admin Guide.md') === '', 'an unregistered document has no ID');
    $check(ProcessingTimes::isBusy(4.0, 4) && !ProcessingTimes::isBusy(3.9, 4) && !ProcessingTimes::isBusy(50.0, 0), 'a server is busy when waiting work fills its processors, and never when their number is unknown');
    if (!ProcessingTimes::serverIsBusy()) {
        $key = (string)ProcessingTimes::key('publish', 'guide', 'pdf', '', 'CA');
        ProcessingTimes::record($key, 60);
        ProcessingTimes::record($key, 80);
        ProcessingTimes::record($key, 0.2);
        ProcessingTimes::record($key, 99999);
        $check(ProcessingTimes::usualSeconds($key) === null, 'two believable runs are not enough to promise a time');
        ProcessingTimes::record($key, 100);
        $check(ProcessingTimes::usualSeconds($key) === 120, 'the estimate covers most runs with a 20 percent margin');
        $check(ProcessingTimes::usualSeconds((string)ProcessingTimes::key('publish', 'guide', 'pdf', '', 'MS')) === null, 'a state with few topics is not given the time of a state with many');
        for ($i = 0; $i < 12; $i++) ProcessingTimes::record($key, 10);
        $check(ProcessingTimes::usualSeconds($key) === 12, 'old runs give way to recent ones');
    }

    $calibrator = new AiCallCalibrator('extraction', 'test|model', $dir . '/calibration.json');
    $check($calibrator->averageSeconds() === null && $calibrator->percentile('duration_ms', 0.9) === null, 'no average is given without evidence');
    for ($i = 0; $i < 5; $i++) $calibrator->record(100, ['ok' => true, 'response' => ['stop_reason' => 'end_turn', 'usage' => ['output_tokens' => 5]]], microtime(true) - 8);
    $check(abs($calibrator->averageSeconds() - 8) < 0.5 && $calibrator->percentile('duration_ms', 0.9) > 7900, 'the average time for a topic is measured');

    $state = ['a/one' => 'First text.', 'a/two' => 'Second text.', 'a/none' => ''];
    $plan = static fn(array $results, bool $changed = false): array => GovdocModifiedService::planTopicWork(array_keys($state), static fn($t) => $state[$t], $results, 'us/ca', 'docs', 'model', $changed);
    $record = static fn(string $topic, array $with = []): array => $with + ['topic_key' => $topic, 'jurisdiction_key' => 'us/ca', 'content' => 'x', 'ai_modified' => false,
        'base_hash' => hash('sha256', $state[$topic]), 'govdoc_hash' => 'docs', 'model_signature' => 'model'];
    $check($plan([]) === ['topics' => ['a/one', 'a/two'], 'reason' => 'first_time'], 'the first run customizes every topic that has text');
    $check($plan([$record('a/one'), $record('a/two')])['topics'] === [], 'saved answers need no AI');
    $check($plan([$record('a/one'), $record('a/two', ['base_hash' => 'old'])]) === ['topics' => ['a/two'], 'reason' => 'guidance_updated'], 'a corrected state topic is named as the reason, and only it is redone');
    $check($plan([$record('a/one', ['govdoc_hash' => 'old']), $record('a/two', ['govdoc_hash' => 'old'])]) === ['topics' => ['a/one', 'a/two'], 'reason' => 'documents_changed'], 'changed governing documents are named as the reason');
    $check($plan([], true)['reason'] === 'documents_changed', 'documents that cleared the saved answers are still the reason');
    $check($plan([$record('a/one')]) === ['topics' => ['a/two'], 'reason' => 'other'], 'finishing an interrupted run claims no change');
    $check($plan([$record('a/one', ['jurisdiction_key' => 'us/va'])])['reason'] === 'first_time', 'another state\'s answers do not count');
    echo "{$passed} passed, 0 failed\n";
} finally {
    putenv('AI_STATE_DIR');
    array_map('unlink', glob($dir . '/*'));
    rmdir($dir);
}
