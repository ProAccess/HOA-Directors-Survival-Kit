<?php

/**
 * Dashboard side of the server job service: request validation (server_ops.php), the
 * admin-only endpoint (admin_ops_actions.php), and a round trip through the real job
 * service (scripts/vps_ops_agent.py) in a sandbox queue. No backups are involved.
 */

chdir(dirname(__DIR__, 2));
require_once 'vendor/autoload.php';
require_once 'docs_factory/config.php';
require_once 'hoa_kit_db.php';
require_once 'docs_factory/utilities/server_ops.php';

use HOAKit\Db;

set_exception_handler(static function (Throwable $e): void {
    fwrite(STDERR, get_class($e) . ': ' . $e->getMessage() . "\n");
    exit(1);
});
$pass = 0;
$check = function (bool $ok, string $label) use (&$pass): void {
    if (!$ok) {
        throw new RuntimeException('FAIL ' . $label);
    }
    $pass++;
    echo "PASS $label\n";
};
$refused = function (callable $fn, string $expected) {
    try {
        $fn();
    } catch (InvalidArgumentException $e) {
        return str_contains($e->getMessage(), $expected);
    }
    return false;
};

$sandbox = realpath(sys_get_temp_dir()) . '/ops-' . bin2hex(random_bytes(6));
mkdir("$sandbox/ops/status/jobs", 0777, true);
mkdir("$sandbox/userfiles/940437614505CPLAKE", 0777, true);
mkdir("$sandbox/userfiles/995517947123REDWOO", 0777, true);
mkdir("$sandbox/userfiles/(Not yet determined)", 0777, true);
mkdir("$sandbox/userfiles/1", 0777, true);
file_put_contents("$sandbox/userfiles/940437614505CPLAKE/Profile_940437614505CPLAKE.json", '{"formal_name":{"value":"C. P. Lakes Association"}}');
putenv("HOAKIT_OPS_DIR=$sandbox/ops");
try {
    echo "A: availability and associations\n";
    $check(!opsAvailable(), 'not available until the queue exists');
    $check($refused(fn() => opsSubmit('backup_now', [], 'a'), 'not set up'), 'submissions refused when not set up');
    mkdir("$sandbox/ops/requests");
    $check(opsAvailable(), 'available once the queue is writable');
    $associations = opsAssociations("$sandbox/userfiles");
    $check(array_column($associations, 'id') === ['940437614505CPLAKE', '995517947123REDWOO'], 'only valid association folders listed');
    $check($associations[0]['name'] === 'C. P. Lakes Association' && $associations[1]['name'] === '', 'names come from each profile');

    echo "\nB: request validation\n";
    $id = opsSubmit('backup_now', ['ignored' => 'x'], 'admin@example.test');
    $request = json_decode(file_get_contents("$sandbox/ops/requests/$id.json"), true);
    $check(preg_match('/^\d{8}-\d{6}-[0-9a-f]{6}$/', $id) === 1 && $request['action'] === 'backup_now' && $request['params'] === [], 'request queued without unexpected values');
    $check(str_contains(file_get_contents("$sandbox/ops/requests/$id.json"), '"params":{}'), 'empty parameters are sent as a JSON object');
    $check($request['requested_by'] === 'admin@example.test', 'request records who asked');
    $check(opsJob($id)['state'] === 'queued', 'queued job reported as waiting');
    $check($refused(fn() => opsSubmit('backup_now', [], 'a'), 'already waiting'), 'duplicate operation refused while waiting');
    unlink("$sandbox/ops/requests/$id.json");
    file_put_contents("$sandbox/ops/status/jobs/20261026-010101-aaaaaa.json", json_encode(['action' => 'backup_now', 'state' => 'running']));
    $check($refused(fn() => opsSubmit('backup_now', [], 'a'), 'already waiting'), 'duplicate operation refused while running');
    unlink("$sandbox/ops/status/jobs/20261026-010101-aaaaaa.json");
    $check($refused(fn() => opsSubmit('shell', [], 'a'), 'Unknown operation'), 'unknown operation refused');
    $clearId = opsSubmit('clear_errors', ['lines' => 'ignored'], 'admin@example.test');
    $check(json_decode(file_get_contents("$sandbox/ops/requests/$clearId.json"), true)['params'] === [], 'clearing Recent Errors queued without parameters');
    $check($refused(fn() => opsSubmit('clear_errors', [], 'a'), 'already waiting'), 'second clear refused while the first waits');
    unlink("$sandbox/ops/requests/$clearId.json");
    $good = ['assn_id' => '940437614505CPLAKE', 'snapshot' => '85fde072', 'path' => 'documents/x.md', 'mode' => 'alongside'];
    foreach ([
        [['assn_id' => '../etc'] + $good, 'Choose an association', 'bad association'],
        [['snapshot' => 'latest; rm'] + $good, 'Choose a backup', 'bad backup ID'],
        [['path' => '../../etc/passwd'] + $good, 'not valid', 'path escaping the folder'],
        [['path' => 'documents//x'] + $good, 'not valid', 'empty path segment'],
        [['path' => 'documents/./x'] + $good, 'not valid', 'dot path segment'],
        [['mode' => 'overwrite'] + $good, 'Choose whether', 'unknown restore mode'],
    ] as [$params, $expected, $label]) {
        $check($refused(fn() => opsSubmit('restore', $params, 'a'), $expected), "refused: $label");
    }
    $id = opsSubmit('restore', ['path' => '/documents/x.md/', 'extra' => 'dropped'] + $good, 'a');
    $params = json_decode(file_get_contents("$sandbox/ops/requests/$id.json"), true)['params'];
    $check($params === ['assn_id' => '940437614505CPLAKE', 'snapshot' => '85fde072', 'path' => 'documents/x.md', 'mode' => 'alongside'], 'restore request normalized and limited to known values');
    $check(opsSubmit('list_files', $good, 'a') !== opsSubmit('list_files', $good, 'a'), 'browsing a backup may be repeated');
    array_map('unlink', glob("$sandbox/ops/requests/*.json"));
    for ($i = 0; $i < OPS_MAX_QUEUED; $i++) {
        file_put_contents(sprintf("$sandbox/ops/requests/20261026-0000%02d-bbbbbb.json", $i), '{}');
    }
    $check($refused(fn() => opsSubmit('verify', [], 'a'), 'Too many'), 'queue length limited');
    array_map('unlink', glob("$sandbox/ops/requests/*.json"));
    $check(opsJob('../../etc/passwd')['state'] === 'unknown', 'job lookup refuses malformed IDs');

    echo "\nB2: read-only diagnostic details\n";
    $detailsId = '20261115-031500-abcdef';
    $detailsPath = "$sandbox/ops/status/jobs/$detailsId.json";
    putenv('OPS_TEST_API_KEY=test-private-value');
    $details = [
        'id' => $detailsId, 'action' => 'housekeeping', 'state' => 'failed',
        'started_at' => '2026-11-15T03:15:00-08:00', 'finished_at' => '2026-11-15T03:15:01-08:00',
        'summary' => 'The daily cleanup failed.',
        'output' => "Missing publication_retirements table\nAPI_KEY=test-private-value\npassword=\"other secret\"\nAuthorization: Bearer abc123\nhttps://user:pass@example.test/",
        'result' => ['files' => ['example.md']],
    ];
    file_put_contents($detailsPath, json_encode($details));
    $read = opsJob($detailsId);
    $check($read['started_at'] === $details['started_at'] && $read['finished_at'] === $details['finished_at'], 'job details retain start and finish times');
    $check(str_contains($read['output'], 'Missing publication_retirements table'), 'diagnostic error preserved');
    foreach (['test-private-value', 'other secret', 'abc123', 'user:pass'] as $secret) {
        $check(!str_contains($read['output'], $secret), 'sensitive diagnostic value redacted: ' . $secret);
    }
    $recent = array_values(array_filter(opsRecentJobs(), fn(array $job): bool => ($job['id'] ?? '') === $detailsId))[0];
    $check($recent['output'] === $read['output'] && !isset($recent['result']), 'recent history uses the same redaction without large results');
    $check(json_decode(file_get_contents($detailsPath), true) === $details, 'viewing details leaves original job record unchanged');
    $check(glob("$sandbox/ops/requests/*.json") === [], 'reading history does not queue an operation');
    $check(opsJob($detailsId)['result'] === $details['result'], 'per-job file results remain available');
    unlink($detailsPath);
    putenv('OPS_TEST_API_KEY');

    echo "\nC: endpoint and round trip through the job service\n";
    $adminUid = (int)(Db::fetchOne('SELECT uid FROM users WHERE user_type = ? ORDER BY uid LIMIT 1', [USER_TYPE_ADMIN])['uid'] ?? 0);
    $nonAdmin = (int)(Db::fetchOne('SELECT uid FROM users WHERE IFNULL(user_type, 0) <> ? ORDER BY uid LIMIT 1', [USER_TYPE_ADMIN])['uid'] ?? 0);
    $harness = "$sandbox/harness.php";
    file_put_contents($harness, '<?php
chdir(' . var_export(getcwd(), true) . ');
session_start();
$_SESSION = ["login" => getenv("H_UID") !== "0", "uid" => (int)getenv("H_UID")];
$_SERVER["REQUEST_METHOD"] = getenv("H_METHOD");
$_POST = json_decode(getenv("H_POST"), true);
include "docs_factory/utilities/admin_ops_actions.php";
');
    $endpoint = function (array $post, int $uid, string $method = 'POST') use ($harness, $sandbox): array {
        $env = ['H_UID' => (string)$uid, 'H_METHOD' => $method, 'H_POST' => json_encode($post), 'HOAKIT_OPS_DIR' => "$sandbox/ops"] + getenv();
        $process = proc_open([PHP_BINARY, '-d', 'display_errors=stderr', $harness], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, null, $env);
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);
        return json_decode((string)$output, true) ?? throw new RuntimeException('Endpoint output: ' . $output);
    };
    $check($adminUid > 0, 'an administrator account exists for the endpoint test');
    $res = $endpoint(['action' => 'submit', 'job' => 'refresh_status'], $adminUid);
    $check($res['success'] && is_file("$sandbox/ops/requests/{$res['id']}.json"), 'administrator queues a status refresh');
    $requestedBy = json_decode(file_get_contents("$sandbox/ops/requests/{$res['id']}.json"), true)['requested_by'];
    $check(str_contains($requestedBy, '@') || str_starts_with($requestedBy, 'user #'), 'endpoint records the administrator');

    // The real job service processes the queue (no off-site backups in this sandbox).
    $agentEnv = ['HOAKIT_OPS_DIR' => "$sandbox/ops", 'HOAKIT_DATA_ROOT' => "$sandbox", 'HOAKIT_CODE_PATH' => "$sandbox",
        'HOAKIT_BACKUP_ROOT' => "$sandbox/none", 'OFFSITE_STATE' => "$sandbox/none", 'OFFSITE_ENV_FILE' => "$sandbox/none.env",
        'PATH' => "$sandbox/bin:" . getenv('PATH')] + getenv();
    mkdir("$sandbox/bin");
    foreach (['docker' => 'exit 1', 'curl' => 'exit 0'] as $tool => $body) {
        file_put_contents("$sandbox/bin/$tool", "#!/bin/bash\n$body\n");
        chmod("$sandbox/bin/$tool", 0755);
    }
    $process = proc_open(['python3', 'scripts/vps_ops_agent.py', 'process'], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, null, $agentEnv);
    fclose($pipes[0]);
    stream_get_contents($pipes[1]);
    $agentErrors = stream_get_contents($pipes[2]);
    $check(proc_close($process) === 0, 'job service processed the queue' . ($agentErrors ? ": $agentErrors" : ''));
    $job = $endpoint(['action' => 'job', 'id' => $res['id']], $adminUid)['job'];
    $check($job['state'] === 'succeeded' && $job['summary'] === 'Status refreshed.', 'endpoint reports the finished job');
    $status = $endpoint(['action' => 'status'], $adminUid);
    $check($status['available'] && $status['status']['site_ok'] === true && $status['status']['offsite']['configured'] === false, 'status shows site up and off-site not configured');
    $check($status['errors']['available'] === false && $status['jobs'][0]['id'] === $res['id'], 'status lists the job; error log unavailable without docker');
    foreach ([['action' => 'status'], ['action' => 'job', 'id' => $job['id']]] as $readRequest) {
        $before = glob("$sandbox/ops/requests/*.json");
        $check($endpoint($readRequest, $adminUid)['success'] && glob("$sandbox/ops/requests/*.json") === $before, 'administrator reads details without queuing work');
        $check(!$endpoint($readRequest, 0)['success'], 'signed-out diagnostic reads refused');
        if ($nonAdmin > 0) {
            $check(!$endpoint($readRequest, $nonAdmin)['success'], 'non-administrator diagnostic reads refused');
        }
    }

    $res = $endpoint(['action' => 'submit', 'job' => 'restore', 'assn_id' => '940437614505CPLAKE', 'snapshot' => '85fde072', 'path' => '', 'mode' => 'replace'], $adminUid);
    $check(!$res['success'] && str_contains($res['message'], 'confirmation'), 'replacing files requires confirmation');
    $before = glob("$sandbox/ops/requests/*.json");
    foreach ([[0, 'POST', 'signed-out request refused'], [$nonAdmin, 'POST', 'non-administrator refused'], [$adminUid, 'GET', 'GET refused']] as [$uid, $method, $label]) {
        if ($uid === $nonAdmin && $nonAdmin === 0) {
            continue;
        }
        $res = $endpoint(['action' => 'submit', 'job' => 'backup_now'], $uid, $method);
        $check(!$res['success'] && glob("$sandbox/ops/requests/*.json") === $before, $label);
    }
} finally {
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($sandbox, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($iterator as $item) {
        $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    }
    rmdir($sandbox);
}
echo "\n$pass passed\n";
