<?php

/**
 * The page greys out what a running process would refuse, from the state locks the server reports.
 * A lock must say what holds it, a crashed run's stale lock must not grey anything, and a second request is refused.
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

$dir = jurisdictionRunLockDir();
$held = static fn(string $jKey): array => array_values(array_filter(jurisdictionRunLocksHeld(), static fn(array $l): bool => $l['jurisdiction'] === $jKey));

echo "A: a held lock says what holds it\n";
$GLOBALS['action'] = 'runSourceValidityCheck';
$first = acquireJurisdictionRunLock('test/runlock', 'system');
$check('the first request takes the lock', !empty($first['ok']));
$found = $held('test/runlock');
$check('it is reported', count($found) === 1, json_encode($found));
$check('with its process in plain words', ($found[0]['label'] ?? '') === 'Generating Adaptive Topics or checking sources', json_encode($found));
$check('and its layer', ($found[0]['layer'] ?? '') === 'system');
$second = acquireJurisdictionRunLock('test/runlock', 'system');
$check('a second request is refused and told what holds it', empty($second['ok']) && $second['action'] === 'runSourceValidityCheck', json_encode($second));
$check('another state is free', !empty(acquireJurisdictionRunLock('test/runlockother', 'system')['ok']));
@unlink($dir . '/test_runlock__system.lock');
@unlink($dir . '/test_runlockother__system.lock');

echo "\nB: a lock left by a crashed run greys nothing\n";
file_put_contents($dir . '/test_runlockstale__system.lock', json_encode(['started_at' => time() - JURISDICTION_RUN_LOCK_STALE_SECS - 5, 'started_at_iso' => date('c', time() - JURISDICTION_RUN_LOCK_STALE_SECS - 5), 'jurisdiction' => 'test/runlockstale', 'layer' => 'system', 'action' => 'checkSourceLinks']));
$check('a stale lock is not reported', $held('test/runlockstale') === []);
@unlink($dir . '/test_runlockstale__system.lock');

echo "\nC: a lock written before locks named their state is still read\n";
file_put_contents($dir . '/test_runlockold__system.lock', json_encode(['started_at' => time(), 'started_at_iso' => date('c'), 'pid' => 1]));
$old = $held('test/runlockold');
$check('its state comes from its file name', count($old) === 1 && $old[0]['layer'] === 'system', json_encode(jurisdictionRunLocksHeld()));
$check('and an unknown process reads plainly', ($old[0]['label'] ?? '') === 'Another task');
@unlink($dir . '/test_runlockold__system.lock');

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
