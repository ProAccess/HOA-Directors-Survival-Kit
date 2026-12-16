<?php

/**
 * Email an operational alert to the site administrator. Command line only; the
 * off-site backup job runs it in the app container, whose mail relay is configured.
 *
 *   php docs_factory/utilities/send_alert_cli.php --subject "..." [--to address] < body
 *
 * Without --to, the alert goes to $admin_email in config.php.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

chdir(dirname(__DIR__, 2));
require_once 'docs_factory/config.php';
require_once 'docs_factory/utilities/email.php';

$options = getopt('', ['to:', 'subject:']);
$to = trim((string)($options['to'] ?? $admin_email));
$subject = trim((string)($options['subject'] ?? ''));
if (!filter_var($to, FILTER_VALIDATE_EMAIL) || $subject === '' || preg_match('/[\r\n]/', $subject)) {
    fwrite(STDERR, "Usage: php docs_factory/utilities/send_alert_cli.php --subject <text> [--to <address>] < body\n");
    exit(1);
}

$body = (string)stream_get_contents(STDIN);
if (send_app_email($to, '[HOA Kit] ' . $subject, $body, ['Content-Type: text/plain; charset=UTF-8'])) {
    exit(0);
}
fwrite(STDERR, "The mail relay did not accept the alert.\n");
exit(1);
