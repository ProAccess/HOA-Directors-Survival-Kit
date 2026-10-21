<?php

/**
 * Render only runtime values; callers must never print the returned configuration.
 */
function hoa_msmtp_config(array $environment): string
{
    $values = [];
    foreach (['SMTP_HOST', 'SMTP_PORT', 'SMTP_USER', 'SMTP_PASSWORD', 'SMTP_FROM'] as $key) {
        $value = (string)($environment[$key] ?? '');
        if ($value === '' || preg_match('/[\x00-\x1f\x7f]/', $value)) {
            throw new RuntimeException("Missing or invalid {$key}");
        }
        $values[$key] = $value;
    }
    if (!preg_match('/^[a-zA-Z0-9.-]+$/D', $values['SMTP_HOST'])
        || $values['SMTP_PORT'] !== '465'
        || !filter_var($values['SMTP_FROM'], FILTER_VALIDATE_EMAIL)) {
        throw new RuntimeException('SMTP requires a valid host, sender and implicit-TLS port 465');
    }

    $quote = static fn(string $value): string => '"' . str_replace(['\\', '"'], ['\\\\', '\\"'], $value) . '"';
    return "defaults\n"
        . "auth on\ntls on\ntls_starttls off\ntls_certcheck on\n"
        . "tls_trust_file /etc/ssl/certs/ca-certificates.crt\n"
        . "timeout 20\nsyslog off\n"
        . "account default\n"
        . 'host ' . $quote($values['SMTP_HOST']) . "\n"
        . "port 465\n"
        . 'user ' . $quote($values['SMTP_USER']) . "\n"
        . 'password ' . $quote($values['SMTP_PASSWORD']) . "\n"
        . 'from ' . $quote($values['SMTP_FROM']) . "\n"
        . "allow_from_override off\nset_from_header on\n";
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    if (getenv('APP_ENV') === 'development') {
        // Do not retain credentials if a container is restarted in simulation mode.
        if (is_file('/etc/msmtprc')) {
            unlink('/etc/msmtprc');
        }
        exit(0);
    }
    try {
        $config = hoa_msmtp_config(getenv());
        umask(0077);
        if (file_put_contents('/etc/msmtprc', $config) === false
            || !chown('/etc/msmtprc', 'www-data') || !chgrp('/etc/msmtprc', 'www-data')
            || !chmod('/etc/msmtprc', 0600)) {
            throw new RuntimeException('Cannot secure runtime SMTP configuration');
        }
    } catch (Throwable $error) {
        // Only our validation messages are emitted, never credentials/configuration.
        fwrite(STDERR, "SMTP startup configuration failed; check runtime settings and permissions.\n");
        exit(1);
    }
}
