<?php
declare(strict_types=1);

require_once __DIR__ . '/../utilities/local_housekeeping.php';
require_once __DIR__ . '/../utilities/housekeeping.php';

define('APP_ENV', 'production');
$check = static function (bool $ok, string $label): void {
    if (!$ok) throw new RuntimeException("FAIL $label");
    echo "PASS $label\n";
};
try {
    LocalHousekeeping::forCurrentMac();
    throw new RuntimeException('Production scheduler recovery was allowed.');
} catch (RuntimeException $error) {
    $check(str_contains($error->getMessage(), 'only on the development Mac'), 'production cannot recover a local scheduler');
}
$root = realpath(sys_get_temp_dir()) . '/hoakit-local-scheduler-' . bin2hex(random_bytes(6));
mkdir("$root/project", 0700, true);
$config = [
    'project' => "$root/project", 'php' => PHP_BINARY, 'domain' => 'gui/99999',
    'plist' => "$root/LaunchAgents/org.hoakit.housekeeping.plist",
    'logs' => "$root/logs", 'private' => "$root/private",
];
$service = null;
$calls = [];
$runner = static function (array $command) use (&$service, &$calls): array {
    $calls[] = $command;
    if ($command[0] === '/bin/launchctl') {
        if ($command[1] === 'print') {
            return $service === null
                ? ['exit' => 113, 'output' => 'Could not find service "org.hoakit.housekeeping"']
                : ['exit' => 0, 'output' => $service];
        }
        if ($command[1] === 'bootout') $service = null;
        if ($command[1] === 'bootstrap') $service = "state = running\n";
        return ['exit' => 0, 'output' => ''];
    }
    exec(implode(' ', array_map('escapeshellarg', $command)) . ' 2>&1', $output, $exit);
    return ['exit' => $exit, 'output' => implode("\n", $output)];
};
$scheduler = new LocalHousekeeping($config, $runner);
try {
    $check($scheduler->status()['needsRepair'] && count($calls) === 1 && !is_dir($config['private']),
        'missing scheduler detection performs no installation or provisioning');
    $scheduler->install();
    $status = $scheduler->status();
    $check(!$status['needsRepair'] && $status['running'] && $status['lastExit'] === null,
        'installation recreates matching agent and reports pending first run, not premature success');
    $check((fileperms($config['private']) & 0777) === 0700 && (fileperms($config['plist']) & 0777) === 0600,
        'recovered private storage and LaunchAgent have restricted permissions');
    $check(count(array_filter($calls, static fn(array $call): bool => $call[0] === '/bin/launchctl' && $call[1] === 'bootstrap')) === 1,
        'approved installation bootstraps exactly one scheduler');
    $service = "state = not running\nlast exit code = 1\n";
    $check($scheduler->status()['lastExit'] === 1, 'failed first run is reported explicitly');
    $service = "state = not running\nlast exit code = 0\n";
    $check($scheduler->status()['lastExit'] === 0, 'successful first run is distinguishable from pending and failed runs');
    $changed = $config;
    $changed['project'] = "$root/new-project";
    $check((new LocalHousekeeping($changed, $runner))->status()['needsRepair'], 'moved checkout invalidates old scheduled paths');
    rmdir($config['private']);
    $check($scheduler->status()['needsRepair'], 'lost protected storage requests developer-approved repair');
    $scheduler->install();
    $check(is_dir($config['private']), 'approved retry recreates missing protected storage');
    $service = "state = running\n";
    try {
        $scheduler->install();
        throw new RuntimeException('Running scheduler was replaced.');
    } catch (RuntimeException $error) {
        $check(str_contains($error->getMessage(), 'already running'), 'active housekeeping cannot be replaced');
    }
    $service = "state = not running\nlast exit code = 0\n";
    unlink($config['plist']);
    symlink("$root/elsewhere", $config['plist']);
    try {
        $scheduler->install();
        throw new RuntimeException('Linked LaunchAgent was replaced.');
    } catch (RuntimeException $error) {
        $check(str_contains($error->getMessage(), 'symbolic link'), 'linked LaunchAgent is rejected without following it');
    }
    unlink($config['plist']);
    $denied = new LocalHousekeeping($config, static fn(array $command): array =>
        ['exit' => 1, 'output' => 'Not privileged']);
    try {
        $denied->status();
        throw new RuntimeException('Permission failure was reported as a missing scheduler.');
    } catch (RuntimeException $error) {
        $check(str_contains($error->getMessage(), 'Cannot inspect'), 'launchctl permission failures are not treated as missing schedules');
    }
    $repo = dirname(__DIR__, 2);
    $harness = "$root/endpoint.php";
    file_put_contents($harness, <<<'PHP'
<?php
chdir(getenv('FIXTURE_REPO'));
require_once 'docs_factory/config.php';
require_once 'vendor/autoload.php';
require_once 'hoa_kit_db.php';
HOAKit\Db::execute('CREATE TEMPORARY TABLE users (uid INT, user_type INT, is_suspended INT)');
foreach ([[77, USER_TYPE_ADMIN, 0], [78, USER_TYPE_USER, 0], [79, USER_TYPE_ADMIN, 1]] as $row) {
    HOAKit\Db::execute('INSERT INTO users VALUES (?, ?, ?)', $row);
}
session_start();
$_SESSION = ['login' => true, 'uid' => (int)getenv('FIXTURE_UID'), 'local_housekeeping_csrf' => 'fixture-csrf'];
session_write_close();
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = json_decode(getenv('FIXTURE_POST'), true);
ob_start();
include 'docs_factory/utilities/local_housekeeping_actions.php';
$body = ob_get_clean();
echo json_encode(['status' => http_response_code() ?: 200, 'body' => json_decode($body, true)]);
PHP);
    $endpoint = static function (int $uid, array $post) use ($repo, $root, $harness): array {
        $environment = ['FIXTURE_REPO' => $repo, 'FIXTURE_UID' => (string)$uid, 'FIXTURE_POST' => json_encode($post)] + getenv();
        $process = proc_open([PHP_BINARY, '-d', "session.save_path=$root", $harness],
            [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, $repo, $environment);
        if (!is_resource($process)) throw new RuntimeException('Cannot run scheduler endpoint test.');
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($process);
        if ($exit !== 0) throw new RuntimeException("Scheduler endpoint fixture failed: $output $errors");
        return json_decode($output, true, 512, JSON_THROW_ON_ERROR);
    };
    $statusRequest = ['action' => 'status', 'csrf' => 'fixture-csrf'];
    foreach ([0, 78, 79] as $uid) {
        $result = $endpoint($uid, $statusRequest);
        $check($result['status'] === 403 && !$result['body']['success'],
            "scheduler endpoint rejects missing, non-admin or suspended account $uid");
    }
    $result = $endpoint(77, ['action' => 'status', 'csrf' => 'wrong']);
    $check($result['status'] === 403 && !$result['body']['success'], 'scheduler status requires session CSRF');
    $result = $endpoint(77, ['action' => 'install', 'csrf' => 'fixture-csrf', 'approved' => '0']);
    $check(!$result['body']['success'] && str_contains($result['body']['error'], 'Developer approval'),
        'real installation endpoint rejects requests without explicit developer approval');
    $result = $endpoint(77, $statusRequest);
    $check($result['status'] === 200 && $result['body']['success'], 'active administrator can inspect the actual Mac scheduler');
} finally {
    housekeepingRemove($root, true);
}
