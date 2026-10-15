<?php

/**
 * Automatic follow-up remembers, on the server, which states it ran for which step and reasons (autoFollowUpMemoryUpdate()),
 * so no page or admin pays twice for the same step, and two open pages never run a state together. Offline.
 */
chdir(dirname(__DIR__, 2));
require_once 'docs_factory/config.php';
require_once 'docs_factory/utilities/legal_maint.php';

if (($argv[1] ?? '') === 'claim-child') {
    autoFollowUpMemoryPath($argv[2]);
    $auto_follow_up_policy['once_daily'] = true;
    echo json_encode(autoFollowUpMemoryUpdate(['us/' . $argv[3] => 'new work'], 'claimed', strtotime('2026-10-14 09:00:00')));
    exit;
}

$pass = 0;
$fail = 0;
$check = function (string $l, bool $ok, string $got = '') use (&$pass, &$fail) {
    if ($ok) {
        $pass++;
        echo "  PASS  $l\n";
    } else {
        $fail++;
        echo "  FAIL  $l -> $got\n";
    }
};

$path = sys_get_temp_dir() . '/auto_follow_up_' . getmypid() . '.json';
@unlink($path);
autoFollowUpMemoryPath($path);
$originalPolicy = $auto_follow_up_policy;
$auto_follow_up_policy['once_daily'] = false;

$why = 'system|check|2 duplicate(s) to merge. The check does these steps on its own.';
$claimed = autoFollowUpMemoryUpdate(['us/nh' => $why, 'us/ma' => $why], 'claimed');
$check('a page claims the states it will run', $claimed === ['us/nh', 'us/ma'], json_encode($claimed));
$check('a second page, opened meanwhile, gets none of them', autoFollowUpMemoryUpdate(['us/nh' => $why, 'us/ma' => $why], 'claimed') === []);
autoFollowUpMemoryUpdate(['us/nh' => $why], 'done');
$check('a finished state is not run again for the same reasons', autoFollowUpMemoryUpdate(['us/nh' => $why], 'claimed') === []);
$check('it is run again when its reasons change', autoFollowUpMemoryUpdate(['us/nh' => 'system|check|1 source(s) citing only a bill, to set aside.'], 'claimed') === ['us/nh']);

// A claim nobody finished (the run paused at its spending limit, or the page was closed) lapses.
$memory = json_decode((string)file_get_contents($path), true);
$memory['us/ma']['at'] = date('c', time() - (AUTO_FOLLOW_UP_CLAIM_HOURS + 1) * 3600);
file_put_contents($path, json_encode($memory));
$check('a claim older than ' . AUTO_FOLLOW_UP_CLAIM_HOURS . ' hours that never finished is run again', autoFollowUpMemoryUpdate(['us/ma' => $why], 'claimed') === ['us/ma']);

$auto_follow_up_policy['once_daily'] = true;
$dayOne = strtotime('2026-10-14 09:00:00');
$dayTwo = strtotime('2026-10-15 09:00:00');
file_put_contents($path, '{}');
$check('an empty queue does not reserve the day', autoFollowUpMemoryUpdate([], 'claimed', $dayOne) === []);
$check('the first daily run claims its entire queue', autoFollowUpMemoryUpdate(['us/nh' => $why, 'us/ma' => $why], 'claimed', $dayOne) === ['us/nh', 'us/ma']);
$check('another admin cannot start different work that day', autoFollowUpMemoryUpdate(['us/tx' => $why], 'claimed', $dayOne + 60) === []);
autoFollowUpMemoryUpdate(['us/nh' => $why], 'done', $dayOne + 120);
$check('completing work does not release the daily gate', autoFollowUpMemoryUpdate(['us/nh' => 'changed reasons'], 'claimed', $dayOne + 180) === []);
$check('even an interrupted claim older than six hours waits until tomorrow', autoFollowUpMemoryUpdate(['us/ma' => $why], 'claimed', $dayOne + 7 * 3600) === []);
$check('the next calendar day can claim new work', autoFollowUpMemoryUpdate(['us/tx' => $why], 'claimed', $dayTwo) === ['us/tx']);
$check('done-for-the-same-reasons protection still applies next day', autoFollowUpMemoryUpdate(['us/nh' => $why], 'claimed', $dayTwo + 86400) === []);
$auto_follow_up_policy['once_daily'] = false;
$check('the config flag can permit another run the same day', autoFollowUpMemoryUpdate(['us/nh' => 'changed reasons'], 'claimed', $dayTwo + 60) === ['us/nh']);
file_put_contents($path, '{invalid');
try {
    autoFollowUpMemoryUpdate(['us/tx' => $why], 'claimed', $dayTwo);
    $check('corrupt storage refuses to authorize work', false);
} catch (JsonException $e) {
    $check('corrupt storage refuses to authorize work', true);
}
file_put_contents($path, '{}');
$children = [];
foreach (['nh', 'ma'] as $region) {
    $process = proc_open([PHP_BINARY, __FILE__, 'claim-child', $path, $region], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($process)) throw new RuntimeException('Unable to start concurrent claim test.');
    $children[] = [$process, $pipes];
}
$claimedCount = 0;
foreach ($children as [$process, $pipes]) {
    $output = stream_get_contents($pipes[1]);
    $errors = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exit = proc_close($process);
    $check('concurrent claimant exits successfully', $exit === 0 && $errors === '', $errors);
    $claimedCount += count(json_decode($output, true, 512, JSON_THROW_ON_ERROR));
}
$check('two concurrent pages claim only one daily run', $claimedCount === 1, (string)$claimedCount);
$check('the winning daily reservation persists on disk', (json_decode((string)file_get_contents($path), true)['_daily_run']['date'] ?? '') === '2026-10-14');
$auto_follow_up_policy = $originalPolicy;

@unlink($path);
@unlink($path . '.lock');
echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
