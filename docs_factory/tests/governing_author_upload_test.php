<?php

$sandbox = sys_get_temp_dir() . '/hoa-governing-upload-' . bin2hex(random_bytes(8));
mkdir($sandbox, 0700, true);
$root = dirname(__DIR__, 2);
$router = <<<'PHP'
<?php
if (isset($_GET['health'])) { echo 'ready'; return; }
session_start();
$_SESSION = ['login' => true, 'is_author' => true, 'author_id' => '47', 'uid' => '47'];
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
$socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
if (!$socket) throw new RuntimeException("Cannot allocate test port: $error");
$address = stream_socket_get_name($socket, false);
fclose($socket);
$env = array_merge($_ENV, ['PATH' => getenv('PATH'), 'APP_ENV' => 'production',
    'HOA_TEST_ROOT' => $root, 'HOA_TEST_SANDBOX' => $sandbox]);
$server = proc_open([PHP_BINARY, '-S', $address, $sandbox . '/router.php'],
    [['pipe', 'r'], ['file', $sandbox . '/server.log', 'a'], ['file', $sandbox . '/server.log', 'a']], $pipes, $root, $env);
if (!is_resource($server)) throw new RuntimeException('Cannot start test server.');
fclose($pipes[0]);
$checks = 0;

function checkGoverningUpload(bool $condition, string $message): void
{
    global $checks;
    if (!$condition) throw new RuntimeException($message);
    $checks++;
}

function postGoverningUpload(string $address, string $mode, array $fields, ?string $file = null, string $filename = 'test.txt'): array
{
    $boundary = 'hoa-test-boundary';
    $body = '';
    foreach ($fields as $name => $value) {
        $body .= "--$boundary\r\nContent-Disposition: form-data; name=\"$name\"\r\n\r\n$value\r\n";
    }
    if ($file !== null) {
        $body .= "--$boundary\r\nContent-Disposition: form-data; name=\"fileToUpload\"; filename=\"$filename\"\r\n";
        $body .= "Content-Type: text/plain\r\n\r\n$file\r\n";
    }
    $body .= "--$boundary--\r\n";
    $context = stream_context_create(['http' => ['method' => 'POST', 'ignore_errors' => true, 'timeout' => 10,
        'header' => "Content-Type: multipart/form-data; boundary=$boundary\r\n", 'content' => $body]]);
    $response = file_get_contents("http://$address/?mode=$mode", false, $context);
    if ($response === false) throw new RuntimeException('Test server request failed.');
    $data = json_decode($response, true);
    if (!is_array($data)) throw new RuntimeException("Invalid endpoint response: $response");
    return $data;
}

function removeGoverningUploadDir(string $dir): void
{
    if (!is_dir($dir)) return;
    foreach (new DirectoryIterator($dir) as $entry) {
        if ($entry->isDot()) continue;
        if ($entry->isDir()) removeGoverningUploadDir($entry->getPathname());
        else unlink($entry->getPathname());
    }
    rmdir($dir);
}

try {
    $ready = false;
    for ($i = 0; $i < 100; $i++) {
        $connection = @fsockopen('127.0.0.1', (int)substr(strrchr($address, ':'), 1), $errno, $error, 0.1);
        if ($connection) { fclose($connection); $ready = true; break; }
        usleep(50000);
    }
    checkGoverningUpload($ready, 'Test server did not start.');
    $id = '940437866123REDWOO';
    $other = '940437614505CPLAKE';
    $upload = ['action' => 'uploadFile', 'assn_ID' => $id, 'pathFile' => 'governing_docs/'];
    checkGoverningUpload(!empty(postGoverningUpload($address, 'author', $upload, 'Test profile source.')['success']),
        'Author upload failed.');
    $authorFile = "$sandbox/authorfiles/47/test_profile_inputs/$id/governing_docs/test.txt";
    checkGoverningUpload(file_get_contents($authorFile) === 'Test profile source.', 'Author upload was not isolated.');
    checkGoverningUpload(!file_exists("$sandbox/userfiles/$id/governing_docs/test.txt"), 'Author upload reached normal storage.');
    checkGoverningUpload(isset(postGoverningUpload($address, 'author', $upload, 'Different contents.')['error']),
        'Duplicate upload should not overwrite the original.');
    checkGoverningUpload(file_get_contents($authorFile) === 'Test profile source.', 'Duplicate overwrote the document.');
    $otherUpload = $upload;
    $otherUpload['assn_ID'] = $other;
    checkGoverningUpload(!empty(postGoverningUpload($address, 'author', $otherUpload, 'Other test profile.')['success']),
        'Second test profile upload failed.');
    checkGoverningUpload(file_get_contents("$sandbox/authorfiles/47/test_profile_inputs/$other/governing_docs/test.txt") === 'Other test profile.',
        'Different test associations must not share uploads.');
    $badUpload = $upload;
    $badUpload['assn_ID'] = '../escape';
    checkGoverningUpload(isset(postGoverningUpload($address, 'author', $badUpload, 'Invalid.')['error']),
        'Invalid test association should be rejected.');
    checkGoverningUpload(!empty(postGoverningUpload($address, 'author',
        ['action' => 'getGoverningDocsStatus', 'assn_ID' => $id, 'pathFile' => 'governing_docs/'])['success']),
        'Author retention status failed.');
    checkGoverningUpload(!empty(postGoverningUpload($address, 'normal', $upload, 'Normal association source.')['success']),
        'Normal upload failed.');
    checkGoverningUpload(file_get_contents("$sandbox/userfiles/$id/governing_docs/test.txt") === 'Normal association source.',
        'Normal upload must remain independent.');
    mkdir("$sandbox/authorfiles/47/templates/Guide", 0700, true);
    file_put_contents("$sandbox/authorfiles/47/templates/Guide/Guide.md", 'Test template.');
    $cacheRequest = [
        'action' => 'publicationPreparationCache', 'assn_ID' => '47',
        'markdownFileRelativePath' => 'Guide/Guide.md', 'operation' => 'read',
        'preparationContext' => json_encode(['profileAssociationId' => $id, 'aiEnabled' => true]),
    ];
    $before = postGoverningUpload($address, 'author', $cacheRequest);
    checkGoverningUpload(!empty($before['success']) && !empty($before['fingerprint']),
        'Author preparation fingerprint failed.');
    checkGoverningUpload(!empty(postGoverningUpload($address, 'author', $upload, 'Test bylaws.', 'bylaws.txt')['success']),
        'Second governing document upload failed.');
    $after = postGoverningUpload($address, 'author', $cacheRequest);
    checkGoverningUpload(!empty($after['success']) && $after['fingerprint'] !== $before['fingerprint'],
        'Author preparation cache must change when a test document is uploaded.');
    touch($authorFile, strtotime('-14 months'));
    touch("$sandbox/authorfiles/47/test_profile_inputs/$id/governing_docs/bylaws.txt", strtotime('-14 months'));
    $status = postGoverningUpload($address, 'author',
        ['action' => 'getGoverningDocsStatus', 'assn_ID' => $id, 'pathFile' => 'governing_docs/']);
    checkGoverningUpload(!empty($status['success']) && empty($status['retention_enabled']) && empty($status['requires_reupload']) &&
        is_file($authorFile) && is_file("$sandbox/authorfiles/47/test_profile_inputs/$id/governing_docs/bylaws.txt"),
        'Older test documents must remain available without a re-upload warning.');
    checkGoverningUpload(is_file("$sandbox/userfiles/$id/governing_docs/test.txt") &&
        is_file("$sandbox/authorfiles/47/test_profile_inputs/$other/governing_docs/test.txt"),
        'Author status checks must not purge other associations.');
    $normalFile = "$sandbox/userfiles/$id/governing_docs/test.txt";
    touch($normalFile, strtotime('-14 months'));
    $normalStatus = postGoverningUpload($address, 'normal',
        ['action' => 'getGoverningDocsStatus', 'assn_ID' => $id, 'pathFile' => 'governing_docs/']);
    checkGoverningUpload(!empty($normalStatus['success']) && !empty($normalStatus['retention_enabled']) && !empty($normalStatus['requires_reupload']) &&
        !file_exists($normalFile) && is_file($authorFile), 'Normal retention must remain unchanged and isolated.');
    echo "$checks passed, 0 failed\n";
} finally {
    proc_terminate($server);
    proc_close($server);
    removeGoverningUploadDir($sandbox);
}
