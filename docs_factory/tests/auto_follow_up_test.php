<?php

/**
 * Automatic follow-up remembers, on the server, which states it ran for which step and reasons (autoFollowUpMemoryUpdate()),
 * so no page or admin pays twice for the same step, and two open pages never run a state together. Offline.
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
        echo "  FAIL  $l -> $got\n";
    }
};

$path = sys_get_temp_dir() . '/auto_follow_up_' . getmypid() . '.json';
@unlink($path);
autoFollowUpMemoryPath($path);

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

@unlink($path);
@unlink($path . '.lock');
echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
