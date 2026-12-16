<?php

require dirname(__DIR__, 2) . '/docker/configure-smtp.php';

$pass = $fail = 0;
$check = static function (string $label, bool $ok) use (&$pass, &$fail): void {
    echo ($ok ? 'PASS ' : 'FAIL ') . $label . "\n";
    $ok ? $pass++ : $fail++;
};
$environment = [
    'SMTP_HOST' => 'smtp.example.test',
    'SMTP_PORT' => '465',
    'SMTP_USER' => 'sender@example.test',
    'SMTP_PASSWORD' => 'test-"quoted\\value#only',
    'SMTP_FROM' => 'sender@example.test',
];
$config = hoa_msmtp_config($environment);
$check('implicit TLS with certificate and hostname verification enabled',
    str_contains($config, "tls on\ntls_starttls off\ntls_certcheck on\n")
    && str_contains($config, 'tls_trust_file /etc/ssl/certs/ca-certificates.crt'));
$check('authenticated envelope sender cannot be overridden',
    str_contains($config, "auth on\n") && str_contains($config, "allow_from_override off\nset_from_header on\n"));
$check('quotes and backslashes in password are escaped',
    str_contains($config, 'password "test-\\"quoted\\\\value#only"'));
$check('no SMTP debug or message logs configured',
    str_contains($config, 'syslog off') && !str_contains($config, 'logfile'));
foreach (['SMTP_HOST', 'SMTP_PORT', 'SMTP_USER', 'SMTP_PASSWORD', 'SMTP_FROM'] as $key) {
    $missing = $environment;
    unset($missing[$key]);
    try {
        hoa_msmtp_config($missing);
        $check("missing {$key} rejected", false);
    } catch (RuntimeException $error) {
        $check("missing {$key} rejected without exposing credentials",
            !str_contains($error->getMessage(), $environment['SMTP_PASSWORD']));
    }
}
foreach ([
    ['SMTP_HOST', "smtp.example.test\nlogfile /somewhere"],
    ['SMTP_PASSWORD', "secret\naccount injected"],
    ['SMTP_PORT', '587'],
    ['SMTP_FROM', 'not-a-mailbox'],
] as [$key, $value]) {
    try {
        hoa_msmtp_config(array_replace($environment, [$key => $value]));
        $check("invalid {$key} rejected", false);
    } catch (RuntimeException $error) {
        $check("invalid {$key} rejected", true);
    }
}
$root = dirname(__DIR__, 2);
$startup = file_get_contents($root . '/docker/configure-smtp.php');
$check('runtime configuration belongs only to the msmtp worker',
    str_contains($startup, "chown('/etc/msmtprc', 'www-data')")
    && str_contains($startup, "chmod('/etc/msmtprc', 0600)"));
$ignore = file_get_contents($root . '/.dockerignore');
$check('build context excludes dotenv credentials',
    str_contains($ignore, "\n.env\n") && str_contains($ignore, "\n.env.*\n"));
$deploy = file_get_contents($root . '/deploy.sh');
$check('deployment protects dotenv file permissions',
    str_contains($deploy, "-name '.env*' -type f -exec chmod 600")
    && str_contains($deploy, "! -name '.env*' -exec chmod a+rX"));
$check('deployment includes Docker build context exclusions',
    !preg_match('/^\\.dockerignore$/m', file_get_contents($root . '/deploy-exclude.txt')));
echo "\n{$pass} passed, {$fail} failed\n";
exit($fail ? 1 : 0);
