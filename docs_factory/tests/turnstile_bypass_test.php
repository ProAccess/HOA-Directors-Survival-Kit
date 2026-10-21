<?php

if (($argv[1] ?? '') === '--child') {
    $environment = $argv[2];
    if ($environment !== 'undefined') {
        define('APP_ENV', $environment);
    }
    define('TURNSTILE_ENABLED', true);
    define('TURNSTILE_SITE_KEY', 'fixture-site-key');
    define('TURNSTILE_SECRET_KEY', 'fixture-secret-key');
    define('TURNSTILE_ALLOW_LOCAL_BYPASS', true);
    define('TURNSTILE_LOCAL_BYPASS_HOSTS', 'localhost');
    $_SERVER['REMOTE_ADDR'] = $argv[3];
    $_SERVER['SERVER_NAME'] = $argv[4];
    require dirname(__DIR__) . '/utilities/turnstile.php';
    echo json_encode([
        'bypass' => is_turnstile_local_bypass_allowed(),
        'verification' => verify_turnstile_token('', '', 'contact'),
    ]);
    exit;
}

$failures = 0;
foreach ([
    ['production', '127.0.0.1', 'hoakit.org', false],
    ['production', '::1', 'localhost', false],
    ['staging', '127.0.0.1', 'localhost', false],
    ['undefined', '127.0.0.1', 'localhost', false],
    ['development', '127.0.0.1', 'localhost', true],
    ['development', '192.0.2.1', 'localhost', true],
    ['development', '192.0.2.1', 'hoakit.org', false],
] as [$environment, $ip, $host, $expected]) {
    $process = proc_open(
        [PHP_BINARY, __FILE__, '--child', $environment, $ip, $host],
        [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']],
        $pipes
    );
    if (!is_resource($process)) {
        throw new RuntimeException('Could not start Turnstile bypass test');
    }
    fclose($pipes[0]);
    $result = json_decode(stream_get_contents($pipes[1]), true);
    $errors = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $status = proc_close($process);
    $ok = $status === 0 && $errors === ''
        && ($result['bypass'] ?? null) === $expected
        && ($result['verification']['success'] ?? null) === $expected;
    echo ($ok ? 'PASS ' : 'FAIL ') . "{$environment} {$ip} {$host}\n";
    if (!$ok) {
        $failures++;
    }
}
exit($failures === 0 ? 0 : 1);
