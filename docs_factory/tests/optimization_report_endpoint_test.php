<?php

$sandbox = sys_get_temp_dir() . '/hoa-report-test-' . bin2hex(random_bytes(8));
$root = dirname(__DIR__, 2);
mkdir($sandbox, 0700, true);
$router = <<<'PHP'
<?php
session_start();
$_SESSION = [
    'login' => true, 'is_author' => true, 'author_id' => '47', 'uid' => '47',
    'user_type' => ($_GET['admin'] ?? '1') === '1' ? 1 : 0,
];
session_write_close();
$_SERVER['HTTP_X_HOA_MODE'] = $_GET['mode'] ?? 'author';
$_SERVER['HTTP_X_HOA_CONTEXT'] = '1';
$_SERVER['HTTP_X_HOA_ACCOUNT'] = '47';
$_SERVER['SCRIPT_FILENAME'] = getenv('HOA_TEST_ROOT') . '/docs_factory/utilities/file_functions.php';
require getenv('HOA_TEST_ROOT') . '/docs_factory/config.php';
$path_userfiles = getenv('HOA_TEST_SANDBOX') . '/userfiles/';
$path_authorfiles = getenv('HOA_TEST_SANDBOX') . '/authorfiles/';
require getenv('HOA_TEST_ROOT') . '/docs_factory/utilities/file_functions.php';
PHP;
file_put_contents($sandbox . '/router.php', $router);
$profile = '940437866123REDWOO';
$otherProfile = '940437614505CPLAKE';
$reports = "$sandbox/authorfiles/47/test_profile_inputs/$profile/documents/Guide/reports";
$otherReports = "$sandbox/authorfiles/47/test_profile_inputs/$otherProfile/documents/Guide/reports";
mkdir($reports, 0700, true);
mkdir($otherReports, 0700, true);
file_put_contents("$reports/Report_Composition-older.md", 'Older report');
file_put_contents("$reports/Report_Composition-newer.md", 'Latest report');
file_put_contents("$reports/Report_Composition_Rewrite_Effects-newer.md", 'Different report');
file_put_contents("$otherReports/Report_Composition-other.md", 'Other profile');
touch("$reports/Report_Composition-older.md", time() - 60);
touch("$reports/Report_Composition_Rewrite_Effects-newer.md", time() + 60);
symlink("$otherReports/Report_Composition-other.md", "$reports/Report_Composition-link.md");
mkdir("$sandbox/outside", 0700);
mkdir("$sandbox/authorfiles/47/test_profile_inputs/$profile/documents/Linked", 0700, true);
symlink("$sandbox/outside", "$sandbox/authorfiles/47/test_profile_inputs/$profile/documents/Linked/reports");
mkdir("$sandbox/authorfiles/47/test_profile_inputs/$profile/documents/OtherGuide", 0700, true);
symlink($reports, "$sandbox/authorfiles/47/test_profile_inputs/$profile/documents/OtherGuide/reports");

$socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
if (!$socket) throw new RuntimeException("Cannot allocate test port: $error");
$address = stream_socket_get_name($socket, false);
fclose($socket);
$env = array_merge($_ENV, [
    'PATH' => getenv('PATH'), 'APP_ENV' => 'production',
    'HOA_TEST_ROOT' => $root, 'HOA_TEST_SANDBOX' => $sandbox,
]);
$server = proc_open([PHP_BINARY, '-S', $address, $sandbox . '/router.php'],
    [['pipe', 'r'], ['file', $sandbox . '/server.log', 'a'], ['file', $sandbox . '/server.log', 'a']],
    $pipes, $root, $env);
if (!is_resource($server)) throw new RuntimeException('Cannot start test server.');
fclose($pipes[0]);

$checks = 0;
$check = static function (bool $ok, string $message) use (&$checks): void {
    if (!$ok) throw new RuntimeException($message);
    $checks++;
};
$post = static function (array $fields, string $query = '') use ($address): array {
    $context = stream_context_create(['http' => [
        'method' => 'POST', 'ignore_errors' => true, 'timeout' => 10,
        'header' => "Content-Type: application/x-www-form-urlencoded\r\n",
        'content' => http_build_query($fields),
    ]]);
    $body = file_get_contents("http://$address/$query", false, $context);
    if ($body === false) throw new RuntimeException('Report request failed.');
    $data = json_decode($body, true);
    if (!is_array($data)) throw new RuntimeException("Invalid endpoint response: $body");
    preg_match('/\s(\d{3})\s/', $http_response_header[0] ?? '', $match);
    return [(int)($match[1] ?? 0), $data];
};
$remove = static function (string $dir) use (&$remove): void {
    foreach (new DirectoryIterator($dir) as $entry) {
        if ($entry->isDot()) continue;
        if ($entry->isDir() && !$entry->isLink()) $remove($entry->getPathname());
        else unlink($entry->getPathname());
    }
    rmdir($dir);
};

try {
    $ready = false;
    for ($i = 0; $i < 100; $i++) {
        $connection = @fsockopen('127.0.0.1', (int)substr(strrchr($address, ':'), 1), $errno, $error, 0.1);
        if ($connection) { fclose($connection); $ready = true; break; }
        usleep(50000);
    }
    $check($ready, 'Test server did not start.');
    $request = ['action' => 'readDocumentReport', 'assn_ID' => $profile,
        'latest_optimization_report' => '1', 'template_folder' => 'Guide'];
    [$status, $result] = $post($request);
    $check($status === 200 && ($result['content'] ?? '') === 'Latest report'
        && ($result['filename'] ?? '') === 'Report_Composition-newer.md',
        'Latest report selection must ignore other report types and symlinks.');
    [$status, $result] = $post(array_replace($request, ['assn_ID' => $otherProfile]));
    $check($status === 200 && ($result['content'] ?? '') === 'Other profile', 'Profiles must remain isolated.');
    [$status] = $post(array_replace($request, ['template_folder' => 'Missing']));
    $check($status === 404, 'A missing template must not return another report.');
    [$status] = $post(array_replace($request, ['template_folder' => '../Guide']));
    $check($status === 400, 'A traversal template must be rejected.');
    [$status] = $post(array_replace($request, ['template_folder' => 'Linked']));
    $check($status === 403, 'A reports directory symlink outside the profile must be rejected.');
    [$status] = $post(array_replace($request, ['template_folder' => 'OtherGuide']));
    $check($status === 403, 'A reports directory symlink must not select another template report.');
    [$status] = $post($request, '?admin=0');
    $check($status === 403, 'The saved-report endpoint must remain admin-only.');
    [$status] = $post($request, '?mode=normal');
    $check($status === 400, 'Author report discovery must not run in normal mode.');
    [$status, $result] = $post(['action' => 'readDocumentReport', 'assn_ID' => $profile,
        'pathFile' => 'Guide/reports/Report_Composition-older.md']);
    $check($status === 200 && ($result['content'] ?? '') === 'Older report', 'Explicit report reads must still work.');
    echo "$checks optimization report endpoint checks passed\n";
} finally {
    proc_terminate($server);
    proc_close($server);
    $remove($sandbox);
}
