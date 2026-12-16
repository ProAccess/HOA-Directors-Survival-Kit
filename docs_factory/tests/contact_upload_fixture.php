<?php
if (PHP_SAPI !== 'cli-server' || getenv('HOA_CONTACT_TEST_CAPTURE') === false) {
    http_response_code(404);
    exit;
}
function mail($to, $subject, $body, $headers): bool
{
    $result = file_put_contents(getenv('HOA_CONTACT_TEST_CAPTURE'), json_encode([
        'to' => $to, 'subject' => $subject, 'body' => $body, 'headers' => $headers
    ], JSON_THROW_ON_ERROR));
    if ($result === false) throw new RuntimeException('Cannot capture test mail.');
    return true;
}
putenv('APP_ENV=production');
putenv('SMTP_FROM=sender@example.test');
define('TURNSTILE_ENABLED', false);
session_id('contact-upload-fixture');
session_start();
$_SESSION = ['login' => true, 'uid' => 42, 'assn_ID' => 'SESSION_ASSOC', 'is_author' => true, 'author_id' => 1];
session_write_close();
chdir(dirname(__DIR__, 2) . '/pages');
require 'contact.php';
