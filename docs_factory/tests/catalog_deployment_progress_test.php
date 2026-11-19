<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';
require_once dirname(__DIR__) . '/utilities/publication_catalog.php';

$root = sys_get_temp_dir() . '/hoakit-transfer-' . bin2hex(random_bytes(12));
mkdir($root, 0700);
mkdir("$root/sessions", 0700);
$processes = [];
$checks = 0;
function transferCheck(bool $condition, string $message): void
{
    global $checks;
    if (!$condition) throw new RuntimeException($message);
    $checks++;
}
try {
    file_put_contents("$root/openssl.cnf", "[req]\ndistinguished_name=dn\n[dn]\nCN=localhost\n[ext]\nsubjectAltName=DNS:localhost\nbasicConstraints=critical,CA:TRUE\n");
    $options = ['config' => "$root/openssl.cnf", 'private_key_bits' => 2048, 'digest_alg' => 'sha256'];
    $key = openssl_pkey_new($options);
    $csr = openssl_csr_new(['commonName' => 'localhost'], $key, $options);
    $cert = openssl_csr_sign($csr, null, $key, 1, $options + ['x509_extensions' => 'ext']);
    if (!$cert || !openssl_x509_export($cert, $pem) || !openssl_pkey_export($key, $private, null, $options)) {
        throw new RuntimeException('Cannot create the isolated TLS fixture certificate.');
    }
    file_put_contents("$root/cert.pem", $pem);
    file_put_contents("$root/server.pem", $pem . $private);
    chmod("$root/server.pem", 0600);
    file_put_contents("$root/package.zip", str_repeat('fixture-data', 350000));
    file_put_contents("$root/remote.php", <<<'PHP'
<?php
$root = getenv('TRANSFER_ROOT');
$context = stream_context_create(['ssl' => ['local_cert' => "$root/server.pem"]]);
$server = stream_socket_server('tcp://127.0.0.1:0', $code, $error, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN, $context);
if (!$server) throw new RuntimeException($error);
file_put_contents("$root/remote-address", stream_socket_get_name($server, false));
for ($request = 0; $request < 2; $request++) {
    $client = stream_socket_accept($server, 20);
    if (!$client || !stream_socket_enable_crypto($client, true, STREAM_CRYPTO_METHOD_TLS_SERVER)) {
        throw new RuntimeException('TLS fixture handshake failed.');
    }
    $headers = '';
    while (($line = fgets($client)) !== false && $line !== "\r\n") $headers .= $line;
    if (!preg_match('/Content-Length:\s*(\d+)/i', $headers, $matches)) throw new RuntimeException('Missing upload length.');
    if (stripos($headers, 'Expect: 100-continue') !== false) fwrite($client, "HTTP/1.1 100 Continue\r\n\r\n");
    $remaining = (int)$matches[1];
    while ($remaining > 0) {
        $chunk = fread($client, min(32768, $remaining));
        if ($chunk === false || $chunk === '') throw new RuntimeException('Upload ended early.');
        $remaining -= strlen($chunk);
        if ($request === 0) usleep(10000);
    }
    if ($request === 0) {
        file_put_contents("$root/upload-received", $matches[1]);
        usleep(1200000);
        file_put_contents("$root/validation-complete", '1');
    }
    $body = '{"success":true,"status":"ready","message":"Fixture validated."}';
    fwrite($client, "HTTP/1.1 200 OK\r\nContent-Type: application/json\r\nContent-Length: " . strlen($body) . "\r\nConnection: close\r\n\r\n$body");
    fclose($client);
}
fclose($server);
PHP);
    file_put_contents("$root/local.php", <<<'PHP'
<?php
declare(strict_types=1);
define('APP_ROOT', getenv('TRANSFER_REPO'));
define('APP_ENV', 'development');
require APP_ROOT . '/vendor/autoload.php';
require APP_ROOT . '/docs_factory/utilities/catalog_deployment.php';
$root = getenv('TRANSFER_ROOT');
session_start();
header('Content-Type: application/x-ndjson');
while (ob_get_level() > 0) ob_end_flush();
if ($_SERVER['REQUEST_URI'] === '/status') {
    $saved = $_SESSION['fixture_release'] ?? null;
    session_write_close();
    $result = catalogRemoteRequest(['action' => 'status']);
    catalogDeploymentStreamEvent('result', $result + ['savedRelease' => $saved]);
    exit;
}
session_write_close();
ini_set('session.use_cookies', '0');
session_cache_limiter('');
catalogDeploymentStreamEvent('progress', ['phase' => 'preparing']);
$result = catalogRemoteRequest(['action' => 'stage'], "$root/package.zip",
    static function (array $progress): void { catalogDeploymentStreamEvent('progress', $progress); });
if (!session_start()) throw new RuntimeException('Cannot reopen streamed session.');
$_SESSION['fixture_release'] = 'prepared-after-streaming';
session_write_close();
catalogDeploymentStreamEvent('result', $result);
PHP);
    $env = ['TRANSFER_ROOT' => $root, 'TRANSFER_REPO' => dirname(__DIR__, 2),
        'CATALOG_REMOTE_TOKEN' => str_repeat('f', 64)] + getenv();
    $start = static function (array $command, array $environment) use (&$processes, $root) {
        $process = proc_open($command, [['pipe', 'r'], ['file', "$root/server.log", 'a'],
            ['file', "$root/server.log", 'a']], $pipes, null, $environment);
        if (!is_resource($process)) throw new RuntimeException('Cannot start transfer fixture.');
        fclose($pipes[0]);
        $processes[] = $process;
    };
    $start([PHP_BINARY, "$root/remote.php"], $env);
    for ($i = 0; $i < 100 && !is_file("$root/remote-address"); $i++) usleep(20000);
    transferCheck(is_file("$root/remote-address"), 'TLS transfer fixture must start.');
    $remotePort = substr(trim(file_get_contents("$root/remote-address")), strrpos(trim(file_get_contents("$root/remote-address")), ':') + 1);
    $listener = stream_socket_server('tcp://127.0.0.1:0');
    $address = stream_socket_get_name($listener, false);
    fclose($listener);
    $env['CATALOG_REMOTE_URL'] = "https://localhost:$remotePort";
    $start([PHP_BINARY, '-d', "curl.cainfo=$root/cert.pem", '-d', 'display_errors=0', '-d', 'log_errors=1',
        '-d', "error_log=$root/server.log", '-d', "session.save_path=$root/sessions",
        '-S', $address, "$root/local.php"], $env);
    $started = false;
    for ($i = 0; $i < 100; $i++) {
        $socket = @stream_socket_client("tcp://$address", $code, $error, 0.1);
        if ($socket) { fclose($socket); $started = true; break; }
        usleep(20000);
    }
    transferCheck($started, 'Local streaming fixture must start.');
    $events = [];
    $buffer = '';
    $sawProgressBeforeResponse = false;
    $sawLiveUpload = false;
    $sawLiveValidation = false;
    $curl = curl_init("http://$address/stage");
    curl_setopt_array($curl, [CURLOPT_COOKIEFILE => '', CURLOPT_TIMEOUT => 20, CURLOPT_PROXY => '',
        CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (
            &$events, &$buffer, &$sawProgressBeforeResponse, &$sawLiveUpload, &$sawLiveValidation, $root
        ): int {
            $buffer .= $chunk;
            while (($newline = strpos($buffer, "\n")) !== false) {
                $line = substr($buffer, 0, $newline);
                try {
                    $event = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
                } catch (JsonException $error) {
                    throw new RuntimeException('Invalid fixture stream line: ' . substr($line, 0, 1000), 0, $error);
                }
                $buffer = substr($buffer, $newline + 1);
                if ($event['type'] === 'progress' && !array_filter($events, fn($item) => $item['type'] === 'result')) {
                    $sawProgressBeforeResponse = true;
                }
                if (($event['progress']['phase'] ?? '') === 'uploading' && !is_file("$root/upload-received")) $sawLiveUpload = true;
                if (($event['progress']['phase'] ?? '') === 'validating' && !is_file("$root/validation-complete")) $sawLiveValidation = true;
                $events[] = $event;
            }
            return strlen($chunk);
        }]);
    transferCheck(curl_exec($curl) === true, 'Measured upload must complete: ' . curl_error($curl));
    $progress = array_column(array_filter($events, fn($event) => $event['type'] === 'progress'), 'progress');
    transferCheck($sawProgressBeforeResponse, 'Progress must arrive before the final remote result.');
    transferCheck($sawLiveUpload, 'Upload measurements must reach the browser while the remote server is still receiving, not in a buffered batch afterward.');
    transferCheck($sawLiveValidation, 'Awaiting-validation activity must arrive before the remote server finishes validation.');
    transferCheck(in_array('uploading', array_column($progress, 'phase'), true), 'Real cURL upload measurements must be streamed.');
    transferCheck(in_array('validating', array_column($progress, 'phase'), true), 'Upload completion must transition to awaiting validation.');
    $complete = array_values(array_filter($progress, fn($event) => ($event['phase'] ?? '') === 'validating'))[0];
    transferCheck($complete['sent'] === $complete['total'] && $complete['sent'] >= filesize("$root/package.zip"),
        'Completed measurements must cover the actual multipart package transfer.');
    transferCheck($complete['total'] === (int)file_get_contents("$root/upload-received"),
        'The reported upload total must exactly match the HTTP body received by the remote fixture.');
    transferCheck($complete['elapsed'] > 0 && $complete['bytesPerSecond'] > 0 && $complete['remainingSeconds'] === null,
        'Speed and elapsed time must be measured, with no remaining upload estimate during validation.');
    transferCheck(($events[array_key_last($events)]['result']['success'] ?? false) === true, 'Stream must end in the real result.');
    $events = [];
    curl_setopt($curl, CURLOPT_URL, "http://$address/status");
    transferCheck(curl_exec($curl) === true, 'Status request must complete.');
    curl_close($curl);
    transferCheck(($events[0]['result']['savedRelease'] ?? '') === 'prepared-after-streaming',
        'A real HTTP session must reopen after flushed progress and persist the prepared release.');
    transferCheck(count($events) === 1, 'Status checks must not emit upload progress.');
    $log = file_get_contents("$root/server.log");
    transferCheck(!str_contains($log, 'Warning') && !str_contains($log, 'Fatal error'), 'Streaming must not cause PHP header/session warnings: ' . $log);
    echo "PASS $checks real TLS upload, transfer measurements, streamed validation and HTTP session persistence checks\n";
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    if (is_file("$root/server.log")) fwrite(STDERR, file_get_contents("$root/server.log"));
    $failed = true;
} finally {
    foreach ($processes as $process) { proc_terminate($process); proc_close($process); }
    removeCatalogDeletionTree($root);
}
if (!empty($failed)) exit(1);
