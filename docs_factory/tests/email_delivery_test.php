<?php

// Child processes disable PHP's native mail() before installing this in-memory
// transport stub. These tests cannot submit a real message.
if (($argv[1] ?? '') === '--child') {
    if (function_exists('mail')) {
        exit(2);
    }
    function mail($to, $subject, $body, $headers): bool
    {
        $GLOBALS['capturedMail'] = compact('to', 'subject', 'body', 'headers');
        return ($GLOBALS['mailResult'] ?? true);
    }
    $case = $argv[2];
    define('APP_ENV', str_starts_with($case, 'development') ? 'development' : 'production');
    putenv('SMTP_FROM=sender@example.test');
    if ($case === 'invalid-sender') {
        putenv("SMTP_FROM=invalid\r\nBcc: injected@example.test");
    }
    $GLOBALS['mailResult'] = $case !== 'failure';
    require dirname(__DIR__) . '/utilities/email.php';
    if (str_starts_with($case, 'development')) {
        session_save_path(__DIR__);
        session_start();
    }
    $headers = ["From: visitor@example.test", "\told sender", "Sender: other@example.test",
        "Return-Path: bounce@example.test", "Reply-To: visitor@example.test",
        "MIME-Version: 1.0", "Content-Type: multipart/mixed; boundary=test"];
    $result = $case === 'development-redacted'
        ? send_app_email('recipient@example.test', 'Test only', '--test--', $headers, false, 'readable secret')
        : ($case === 'development-preview'
            ? send_app_email('recipient@example.test', 'Test only', '--test--', $headers, true, 'readable message')
            : send_app_email('recipient@example.test', 'Test only', '--test--', $headers));
    echo json_encode([
        'result' => $result,
        'captured' => $GLOBALS['capturedMail'] ?? null,
        'simulated' => count($_SESSION['dev_simulated_emails'] ?? []),
        'preview' => $_SESSION['dev_simulated_emails'][0]['body'] ?? null,
    ]);
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
    exit;
}
$pass = $fail = 0;
$check = static function (string $label, bool $ok) use (&$pass, &$fail): void {
    echo ($ok ? 'PASS ' : 'FAIL ') . $label . "\n";
    $ok ? $pass++ : $fail++;
};
foreach (['success', 'failure', 'invalid-sender', 'development', 'development-preview', 'development-redacted'] as $case) {
    $process = proc_open([PHP_BINARY, '-d', 'disable_functions=mail', '-d', 'error_log=/dev/stderr', __FILE__, '--child', $case],
        [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
    fclose($pipes[0]);
    $result = json_decode(stream_get_contents($pipes[1]), true);
    $logs = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $status = proc_close($process);
    $check("{$case} child completed", $status === 0 && is_array($result));
    if (!is_array($result)) {
        continue;
    }
    if ($case === 'success') {
        $headers = $result['captured']['headers'];
        $check('production relay acceptance returned', $result['result'] === true);
        $check('configured From replaces caller identity and continuation lines',
            str_starts_with($headers, "From: sender@example.test\r\n")
            && !str_contains($headers, 'old sender') && !str_contains($headers, 'Sender:')
            && !str_contains($headers, 'Return-Path:'));
        $check('visitor Reply-To and MIME attachment headers preserved',
            str_contains($headers, 'Reply-To: visitor@example.test')
            && str_contains($headers, 'Content-Type: multipart/mixed; boundary=test'));
    } elseif ($case === 'failure') {
        $check('relay rejection reported as failure', $result['result'] === false);
    } elseif ($case === 'invalid-sender') {
        $check('invalid sender fails without invoking transport',
            $result['result'] === false && $result['captured'] === null);
    } else {
        $check('development simulates without invoking transport',
            $result['result'] === true && $result['captured'] === null && $result['simulated'] === 1);
        $expectedPreview = $case === 'development-redacted' ? '[Message and attachments omitted from development preview.]'
            : ($case === 'development-preview' ? 'readable message' : '--test--');
        $check('development preview and log honor body visibility',
            $result['preview'] === $expectedPreview && str_contains($logs, $expectedPreview)
            && ($case !== 'development-redacted' || !str_contains($logs, 'readable secret')));
    }
}
$root = dirname(__DIR__, 2);
$reset = file_get_contents($root . '/docs_factory/utilities/password_reset.php');
$account = file_get_contents($root . '/pages/edit_account_form.php');
$check('password reset reports the actual send result',
    str_contains($reset, "send_app_email(\$user['login_email']")
    && str_contains($reset, "? 'sent' : 'failed'")
    && !str_contains($reset, 'mysqli_num_rows('));
$check('duplicate registration sends a working reset link and does not promise delivery on failure',
    str_contains($account, '$resetStatus = send_password_reset_email(')
    && !str_contains($account, 'reset_password.php')
    && str_contains($account, 'but we could not send the confirmation email'));
echo "\n{$pass} passed, {$fail} failed\n";
exit($fail ? 1 : 0);
