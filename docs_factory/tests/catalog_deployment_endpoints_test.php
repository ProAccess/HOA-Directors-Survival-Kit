<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';
require_once dirname(__DIR__) . '/utilities/publication_catalog.php';

$root = sys_get_temp_dir() . '/hoakit-import-http-' . bin2hex(random_bytes(12));
foreach (['www', 'private', 'publications', 'sessions', 'authorfiles'] as $dir) mkdir("$root/$dir", 0700, true);
$listener = stream_socket_server('tcp://127.0.0.1:0');
$address = stream_socket_get_name($listener, false);
fclose($listener);
$token = bin2hex(random_bytes(32));
$router = <<<'PHP'
<?php
chdir(getenv('FIXTURE_REPO'));
putenv('APP_ENV=' . ($_GET['environment'] ?? 'production'));
session_start();
$_SESSION = ['login' => true, 'uid' => 99, 'is_author' => true, 'author_id' => 99, 'author_catalog_csrf' => 'fixture-csrf'];
$_SERVER['SCRIPT_FILENAME'] = getcwd() . '/docs_factory/utilities/' . (str_contains($_SERVER['REQUEST_URI'], 'catalog_deployment_actions.php') ? 'catalog_deployment_actions.php' : 'catalog_import.php');
require 'vendor/autoload.php';
require 'docs_factory/config.php';
require 'hoa_kit_db.php';
foreach (['users', 'user_info', 'publications'] as $table) {
    HOAKit\Db::execute("CREATE TEMPORARY TABLE {$table}_fixture LIKE $table");
    HOAKit\Db::execute("CREATE TEMPORARY TABLE $table LIKE {$table}_fixture");
}
HOAKit\Db::execute('INSERT INTO users (uid, login_email, pw_hash, user_type, is_suspended) VALUES (99, ?, ?, ?, ?)',
    ['fixture@example.invalid', 'not-a-password', ($_POST['fixtureRole'] ?? '') === 'normal' ? USER_TYPE_USER : USER_TYPE_ADMIN, ($_POST['fixtureRole'] ?? '') === 'suspended' ? 1 : 0]);
HOAKit\Db::execute('INSERT INTO user_info (uid, state, enable_author_mode, enable_publishing, enable_legal_maint, enable_system_legal_maint) VALUES (99, ?, 1, 1, 0, 0)', ['CA']);
HOAKit\Db::execute(str_replace('CREATE TABLE', 'CREATE TEMPORARY TABLE', file_get_contents('migrations/0006_publication_retirements.sql')));
$rows = is_file(getenv('FIXTURE_ROOT') . '/rows.json') ? json_decode(file_get_contents(getenv('FIXTURE_ROOT') . '/rows.json'), true, 512, JSON_THROW_ON_ERROR) : [];
foreach ($rows as $row) {
    HOAKit\Db::execute('INSERT INTO publications (`' . implode('`,`', array_keys($row)) . '`) VALUES (' . implode(',', array_fill(0, count($row), '?')) . ')', array_values($row));
}
$path_publications = getenv('FIXTURE_ROOT') . '/publications/';
$path_authorfiles = getenv('FIXTURE_ROOT') . '/authorfiles/';
if (!empty($_POST['fixtureRemoteAddress'])) $_SERVER['REMOTE_ADDR'] = '198.51.100.1';
if (!empty($_POST['fixtureOriginalHeadersOnly'])) {
    unset($_SERVER['HTTP_AUTHORIZATION'], $_SERVER['REDIRECT_HTTP_AUTHORIZATION']);
}
if (!empty($_POST['fixtureRedirectedHeader'])) {
    $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    $_SERVER['HTTP_AUTHORIZATION'] = '';
}
if (!empty($_POST['fixtureConflictingHeader'])) $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer incorrect';
if (!empty($_POST['fixturePending'])) {
    $_SESSION['catalog_deployments']['fixture-release'] = ['author' => 98, 'origin' => 'https://example.invalid'];
}
session_write_close();
include 'docs_factory/utilities/' . (str_contains($_SERVER['REQUEST_URI'], 'catalog_deployment_actions.php') ? 'catalog_deployment_actions.php' : 'catalog_import.php');
file_put_contents(getenv('FIXTURE_ROOT') . '/rows.json', json_encode(HOAKit\Db::fetchAll('SELECT * FROM publications'), JSON_THROW_ON_ERROR));
PHP;
file_put_contents("$root/router.php", $router);
$env = ['FIXTURE_REPO' => dirname(__DIR__, 2), 'FIXTURE_ROOT' => $root, 'CATALOG_IMPORT_TOKEN' => $token,
    'CATALOG_IMPORT_AUTHOR_ID' => '99', 'CATALOG_IMPORT_PRIVATE_DIR' => "$root/private",
    'CATALOG_REMOTE_URL' => 'https://example.invalid', 'CATALOG_REMOTE_TOKEN' => ''] + getenv();
$server = proc_open([PHP_BINARY, '-d', "session.save_path=$root/sessions", '-S', $address, '-t', "$root/www", "$root/router.php"],
    [['pipe', 'r'], ['file', "$root/server.log", 'a'], ['file', "$root/server.log", 'a']], $pipes, null, $env);
if (!is_resource($server)) throw new RuntimeException('Cannot start isolated endpoint fixture.');
fclose($pipes[0]);
$checks = 0;
function endpointCheck(bool $condition, string $label): void
{
    global $checks;
    if (!$condition) throw new RuntimeException($label);
    $checks++;
}
$request = static function (string $endpoint, array $post, bool $https = true, ?string $credential = null, string $mode = 'author', string $environment = 'production') use ($address, $token): array {
    $curl = curl_init("http://$address/docs_factory/utilities/$endpoint?environment=$environment");
    $headers = ['Authorization: Bearer ' . ($credential ?? $token)];
    if ($endpoint === 'catalog_deployment_actions.php') array_push($headers, 'X-HOA-Context: 1', 'X-HOA-Account: 99', 'X-HOA-Mode: ' . $mode);
    if ($https) $headers[] = 'X-Forwarded-Proto: https';
    curl_setopt_array($curl, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $post, CURLOPT_HTTPHEADER => $headers,
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_PROXY => '']);
    $body = curl_exec($curl);
    $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $contentType = (string)curl_getinfo($curl, CURLINFO_CONTENT_TYPE);
    curl_close($curl);
    if (str_contains($contentType, 'application/x-ndjson')) {
        $events = array_map(fn($line) => json_decode($line, true, 512, JSON_THROW_ON_ERROR), explode("\n", trim($body)));
        endpointCheck($events[0]['type'] === 'progress' && $events[0]['progress']['phase'] === 'preparing',
            'Streaming must begin with a preparation event.');
        $last = $events[array_key_last($events)];
        endpointCheck($last['type'] === 'result', 'Streaming must end with a structured result, including on failure.');
        $result = $last['result'];
    } else {
        $result = json_decode($body ?: '', true);
    }
    endpointCheck(is_array($result), "Endpoint returned non-JSON HTTP $status: $body");
    return [$status, $result];
};
try {
    $started = false;
    for ($attempt = 0; $attempt < 50; $attempt++) {
        $socket = @stream_socket_client("tcp://$address", $code, $error, 0.1);
        if ($socket) { fclose($socket); $started = true; break; }
        usleep(100000);
    }
    endpointCheck($started, 'Endpoint fixture must be running and responsive.');
    foreach ([
        [[], false, null], [[], true, 'wrong'], [['fixtureRemoteAddress' => '1'], true, null],
        [['fixtureRole' => 'normal'], true, null], [['fixtureRole' => 'suspended'], true, null],
    ] as [$fields, $https, $credential]) {
        [$status, $result] = $request('catalog_import.php', ['action' => 'stage'] + $fields, $https, $credential);
        endpointCheck($status === 403 && !$result['success'], 'Receiver must enforce TLS, credential and fresh administrator permission.');
    }
    $zip = new ZipArchive();
    $zip->open("$root/package.zip", ZipArchive::CREATE);
    $zip->addFromString('_publications.json', json_encode(['template_id' => 'deploy', 'template_label' => 'Deploy',
        'primary_publication' => 'guide', 'publications' => [['id' => 'guide', 'label' => 'Guide', 'entry_file' => 'Guide.md']]], JSON_THROW_ON_ERROR));
    $zip->addFromString('Guide.md', '# Uploaded guide');
    $zip->addFromString('Guide_YAML.yaml', "title: Guide\ndescription: Useful.\ncustomized: false\navailable_formats: [pdf]\n");
    $zip->addFromString('examples/Guide.pdf', '%PDF-1.4 fixture');
    $zip->close();
    foreach (['fixtureOriginalHeadersOnly', 'fixtureRedirectedHeader'] as $headerPath) {
        [$status, $probe] = $request('catalog_import.php', ['action' => 'status', 'releaseId' => 'diagnostic', $headerPath => '1']);
        endpointCheck($status === 409 && str_contains($probe['error'] ?? '', 'Invalid release identifier'),
            'Valid bearer authentication must survive the ' . $headerPath . ' Apache header path.');
        [$status, $probe] = $request('catalog_import.php', ['action' => 'status', 'releaseId' => 'diagnostic', $headerPath => '1'], true, 'wrong');
        endpointCheck($status === 403 && !$probe['success'], 'Header fallback must still reject an incorrect credential.');
    }
    [$status, $probe] = $request('catalog_import.php', ['action' => 'status', 'releaseId' => 'diagnostic', 'fixtureConflictingHeader' => '1']);
    endpointCheck($status === 403 && !$probe['success'], 'Raw headers must not override a nonempty conflicting server Authorization value.');
    [$status, $ready] = $request('catalog_import.php', ['action' => 'stage', 'authorId' => '1', 'templateName' => 'Deploy',
        'package' => new CURLFile("$root/package.zip", 'application/zip', 'package.zip')]);
    endpointCheck($status === 200 && ($ready['status'] ?? '') === 'ready' && $ready['authorId'] === 99, 'Multipart staging failed: ' . ($ready['error'] ?? "HTTP $status"));
    endpointCheck(!is_dir("$root/publications/authors/99/templates/Deploy"), 'Receiver staging must not install live files.');
    [$status, $completed] = $request('catalog_import.php', ['action' => 'publish', 'releaseId' => $ready['releaseId'], 'confirmation' => $ready['confirmation']]);
    endpointCheck($status === 200 && $completed['status'] === 'completed', 'Receiver confirmation must install the staged release.');
    endpointCheck(file_get_contents("$root/publications/authors/99/templates/Deploy/Guide.md") === '# Uploaded guide', 'Confirmed HTTP release must have exact uploaded contents.');
    [$status, $retry] = $request('catalog_import.php', ['action' => 'publish', 'releaseId' => $ready['releaseId'], 'confirmation' => $ready['confirmation']]);
    endpointCheck($status === 200 && $retry === $completed, 'Receiver retries must return the stored completion receipt.');
    [$status, $receipt] = $request('catalog_import.php', ['action' => 'status', 'releaseId' => $ready['releaseId']]);
    endpointCheck($status === 200 && $receipt === $completed, 'Receiver status must recover the exact receipt after uncertain transport.');
    [$status, $hiddenReady] = $request('catalog_import.php', ['action' => 'stage', 'templateName' => 'Deploy',
        'package' => new CURLFile("$root/package.zip", 'application/zip', 'package.zip')]);
    endpointCheck($status === 200 && $hiddenReady['publications'][0]['enabled'] === true, 'Live review must report current visibility.');
    [$status, $badChoice] = $request('catalog_import.php', ['action' => 'publish', 'releaseId' => $hiddenReady['releaseId'],
        'confirmation' => $hiddenReady['confirmation'], 'catalogHidden' => 'false']);
    endpointCheck($status === 409 && !$badChoice['success'], 'Invalid visibility must be rejected before activation.');
    [$status, $hiddenReceipt] = $request('catalog_import.php', ['action' => 'publish', 'releaseId' => $hiddenReady['releaseId'],
        'confirmation' => $hiddenReady['confirmation'], 'catalogHidden' => '1']);
    endpointCheck($status === 200 && !$hiddenReceipt['result']['published'], 'HTTP confirmation must apply the hidden choice.');
    [$status, $showReady] = $request('catalog_import.php', ['action' => 'stage', 'templateName' => 'Deploy',
        'package' => new CURLFile("$root/package.zip", 'application/zip', 'package.zip')]);
    endpointCheck($status === 200 && $showReady['publications'][0]['enabled'] === false, 'Review must preserve hidden defaults.');
    [$status, $shownReceipt] = $request('catalog_import.php', ['action' => 'publish', 'releaseId' => $showReady['releaseId'],
        'confirmation' => $showReady['confirmation'], 'catalogHidden' => '0']);
    endpointCheck($status === 200 && $shownReceipt['result']['published'], 'HTTP confirmation must apply the shown choice.');
    [$status, $disabled] = $request('catalog_import.php', ['action' => 'status'], true, null, 'author', 'development');
    endpointCheck($status === 403 && !$disabled['success'], 'Import receiver must be disabled on developer installations.');
    foreach ([
        ['production', 'author', 'fixture-csrf', [], 403],
        ['development', 'normal', 'fixture-csrf', [], 409],
        ['development', 'author', 'wrong', [], 403],
        ['development', 'author', 'fixture-csrf', ['fixtureRole' => 'normal'], 409],
    ] as [$environment, $mode, $csrf, $fields, $expected]) {
        [$status, $result] = $request('catalog_deployment_actions.php', ['action' => 'configuration', 'csrf' => $csrf] + $fields, true, null, $mode, $environment);
        endpointCheck($status === $expected && !$result['success'], 'Development proxy must enforce environment, mode, CSRF and fresh role.');
    }
    [$status, $config] = $request('catalog_deployment_actions.php', ['action' => 'configuration', 'csrf' => 'fixture-csrf'], true, null, 'author', 'development');
    endpointCheck($status === 200 && !$config['available'] && !isset($config['token']), 'Unconfigured proxy must report setup without exposing credentials.');
    [$status, $streamedError] = $request('catalog_deployment_actions.php', ['action' => 'stage', 'csrf' => 'fixture-csrf',
        'progress' => '1', 'templateName' => 'Missing'], true, null, 'author', 'development');
    endpointCheck($status === 200 && !$streamedError['success'] && !empty($streamedError['error']),
        'An error after flushed progress must remain an explicit terminal failure rather than a false success.');
    [$status, $foreign] = $request('catalog_deployment_actions.php', ['action' => 'status', 'csrf' => 'fixture-csrf',
        'releaseId' => 'fixture-release', 'fixturePending' => '1'], true, null, 'author', 'development');
    endpointCheck($status === 409 && str_contains($foreign['error'], 'current login'), 'Proxy must reject releases bound to another local account.');
    echo "PASS $checks real multipart, import confirmation/status, role, TLS, environment, CSRF and account-bound proxy checks\n";
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    $failed = true;
} finally {
    proc_terminate($server);
    proc_close($server);
    removeCatalogDeletionTree($root);
}
if (!empty($failed)) exit(1);
