<?php
declare(strict_types=1);

use HOAKit\Db;

if (PHP_SAPI === 'cli-server' && getenv('HOA_REGISTRATION_FIXTURE') === '1') {
    chdir(dirname(__DIR__, 2) . '/pages');
    putenv('APP_ENV=development');
    $_SERVER['PHP_SELF'] = '/pages/edit_account_form.php';
    $_SERVER['SCRIPT_FILENAME'] = __DIR__ . '/../../pages/edit_account_form.php';
    require_once '../hoa_kit_db.php';
    require_once '../docs_factory/src/Db.php';
    foreach (['users', 'user_info'] as $table) {
        Db::execute("CREATE TEMPORARY TABLE {$table}_fixture LIKE $table");
        Db::execute("CREATE TEMPORARY TABLE $table LIKE {$table}_fixture");
    }
    session_write_close();
    ob_start();
    register_shutdown_function(static function (): void {
        if (!empty($_SESSION['login'])) header('X-Fixture-Registered: yes');
        if (session_status() === PHP_SESSION_ACTIVE) session_destroy();
    });
    require 'edit_account_form.php';
    return;
}
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$socket = stream_socket_server('tcp://127.0.0.1:0');
if ($socket === false) throw new RuntimeException('Cannot allocate a port for the registration fixture.');
$address = stream_socket_get_name($socket, false);
fclose($socket);
$server = proc_open([PHP_BINARY, '-S', $address, '-t', __DIR__, __FILE__],
    [1 => STDERR, 2 => ['pipe', 'w']], $pipes, __DIR__, ['HOA_REGISTRATION_FIXTURE' => '1'] + getenv());
if (!is_resource($server)) throw new RuntimeException('Cannot start the registration fixture.');

$request = static function (array $query = [], array $fields = []) use ($address): array {
    $http = ['follow_location' => 0, 'ignore_errors' => true, 'timeout' => 5];
    if ($fields !== []) {
        $http += ['method' => 'POST', 'header' => 'Content-Type: application/x-www-form-urlencoded',
            'content' => http_build_query($fields)];
    }
    $url = "http://$address/pages/edit_account_form.php?" . http_build_query(['mode' => 'registration'] + $query);
    $body = file_get_contents($url, false, stream_context_create(['http' => $http]));
    if ($body === false) throw new RuntimeException('Registration fixture did not respond.');
    return [$body, $http_response_header];
};
$failures = 0;
$check = static function (string $label, bool $ok) use (&$failures): void {
    echo ($ok ? 'PASS ' : 'FAIL ') . $label . PHP_EOL;
    if (!$ok) $failures++;
};
try {
    for ($attempt = 0; $attempt < 50; $attempt++) {
        $probe = @stream_socket_client("tcp://$address", $code, $error, 0.1);
        if ($probe !== false) {
            fclose($probe);
            break;
        }
        usleep(100000);
    }
    if ($probe === false) throw new RuntimeException("Registration fixture not ready: $error");

    $invite = '/pages/accept_invite.php?a=REGISTRATION-FIXTURE&t=' . str_repeat('a', 64);
    $fields = ['name_first' => 'Registration', 'name_last' => 'Fixture', 'login_email' => 'registration@example.invalid',
        'organization' => 'Fixture', 'position' => 'Director', 'password1' => 'fixture-password', 'password2' => 'fixture-password'];
    [$body] = $request(['return_url' => $invite]);
    $formValue = 'name="return_url" value="' . htmlspecialchars($invite) . '"';
    $check('registration carries the invitation into the form', str_contains($body, $formValue));
    [$body] = $request(['return_url' => 'https://outside.example.invalid' . $invite]);
    $check('registration does not keep an external destination', !str_contains($body, 'name="return_url"'));
    [$body, $headers] = $request([], ['return_url' => $invite, 'password2' => 'different'] + $fields);
    $check('failed password validation keeps the invitation', str_contains($body, $formValue)
        && !in_array('X-Fixture-Registered: yes', $headers, true));

    [, $headers] = $request([], ['return_url' => $invite, 'enable_author_mode' => '1', 'zip' => ''] + $fields);
    $retry = '/pages/edit_account_form.php?' . http_build_query(['mode' => 'registration', 'return_url' => $invite]);
    $check('author ZIP validation redirects back with the invitation', in_array('Location: ' . $retry, $headers, true));

    foreach ([
        'invited registration' => [['return_url' => $invite], $invite],
        'ordinary registration from login' => [['return_url' => '/pages/login.php'], '/pages/profiler_form.php'],
        'registration with an external destination' => [['return_url' => 'https://outside.example.invalid' . $invite],
            '/pages/profiler_form.php'],
    ] as $label => [$destination, $expected]) {
        [, $headers] = $request([], $destination + $fields);
        $check($label . ' signs in and redirects safely', in_array('X-Fixture-Registered: yes', $headers, true)
            && str_contains($headers[0] ?? '', ' 303 ') && in_array('Location: ' . $expected, $headers, true));
    }
} finally {
    proc_terminate($server);
    fclose($pipes[2]);
    proc_close($server);
}
exit($failures === 0 ? 0 : 1);
