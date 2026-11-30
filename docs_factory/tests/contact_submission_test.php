<?php

if (($argv[1] ?? '') === '--child') {
    if (function_exists('mail')) {
        exit(2);
    }
    function mail($to, $subject, $body, $headers): bool
    {
        $GLOBALS['transportCalls']++;
        return $GLOBALS['transportAccepts'];
    }
    $case = $argv[2];
    $GLOBALS['transportCalls'] = 0;
    $GLOBALS['transportAccepts'] = $case !== 'relay-failure';
    register_shutdown_function(static function (): void {
        fwrite(STDERR, "\nCONTACT_TEST_RESULT:" . json_encode([
            'status' => http_response_code(),
            'calls' => $GLOBALS['transportCalls'],
        ]) . "\n");
    });
    putenv('APP_ENV=production');
    putenv('SMTP_FROM=sender@example.test');
    // Exercise the handler without contacting CAPTCHA or mail services.
    define('TURNSTILE_ENABLED', $case === 'missing-captcha');
    if ($case === 'missing-captcha') {
        define('TURNSTILE_SITE_KEY', 'fixture-site-key');
        define('TURNSTILE_SECRET_KEY', 'fixture-secret-key');
        define('TURNSTILE_ALLOW_LOCAL_BYPASS', true);
    }
    $_SERVER = array_merge($_SERVER, [
        'REQUEST_METHOD' => 'POST',
        'PHP_SELF' => '/pages/contact.php',
        'REQUEST_URI' => '/pages/contact.php',
        'HTTP_HOST' => 'hoakit.org',
        'SERVER_NAME' => 'hoakit.org',
        'SERVER_PORT' => '443',
        'HTTPS' => 'on',
        'REMOTE_ADDR' => '127.0.0.1',
        'CONTENT_LENGTH' => 500,
    ]);
    $_POST = [
        'email_to' => 'recipient@example.test',
        'subject' => 'Contact regression fixture',
        'message' => 'Test message, never delivered.',
        'user_email' => $case === 'invalid-email' ? 'invalid' : 'visitor@example.test',
        'user_name' => 'Test Visitor',
        'file_num_max' => '4',
        'file_size_max_mb' => '8',
    ];
    $_FILES = [];
    if ($case === 'malformed-input') {
        $_POST['subject'] = ['unexpected'];
    }
    chdir(dirname(__DIR__, 2) . '/pages');
    require 'contact.php';
    exit;
}

$failures = 0;
foreach ([
    ['success', 200, 1, 'Message sent.'],
    ['relay-failure', 400, 1, 'Message could not be sent.'],
    ['invalid-email', 400, 0, 'Please provide a valid reply email address.'],
    ['missing-captcha', 400, 0, 'Please complete the CAPTCHA challenge.'],
    ['malformed-input', 400, 0, 'Invalid form input. Please check your entries and try again.'],
] as [$case, $expectedStatus, $expectedCalls, $expectedBody]) {
    $process = proc_open(
        [PHP_BINARY, '-d', 'disable_functions=mail', __FILE__, '--child', $case],
        [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']],
        $pipes
    );
    if (!is_resource($process)) {
        throw new RuntimeException('Could not start contact submission test');
    }
    fclose($pipes[0]);
    $body = stream_get_contents($pipes[1]);
    $errors = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exit = proc_close($process);
    preg_match('/CONTACT_TEST_RESULT:(\{[^\n]+\})/', $errors, $match);
    $result = json_decode($match[1] ?? '', true);
    $ok = $exit === 0 && trim($body) === $expectedBody
        && ($result['status'] ?? null) === $expectedStatus
        && ($result['calls'] ?? null) === $expectedCalls
        && !preg_match('/Warning:|Fatal error:|Notice:/', $body . $errors);
    echo ($ok ? 'PASS ' : 'FAIL ') . $case . "\n";
    if (!$ok) {
        $failures++;
        fwrite(STDERR, $body . $errors);
    }
}
exit($failures === 0 ? 0 : 1);
