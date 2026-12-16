<?php

// A CLI-only TLS/authentication probe. Never issues MAIL FROM, RCPT TO or DATA.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$socket = null;
try {
    $host = (string)getenv('SMTP_HOST');
    $port = (string)getenv('SMTP_PORT');
    $user = (string)getenv('SMTP_USER');
    $password = (string)getenv('SMTP_PASSWORD');
    if (!preg_match('/^[a-zA-Z0-9.-]+$/D', $host) || $port !== '465'
        || $user === '' || $password === '') {
        throw new RuntimeException('Invalid runtime settings');
    }
    $context = stream_context_create(['ssl' => [
        'verify_peer' => true,
        'verify_peer_name' => true,
        'allow_self_signed' => false,
        'peer_name' => $host,
        'SNI_enabled' => true,
    ]]);
    $socket = @stream_socket_client("tls://{$host}:465", $errno, $error, 20, STREAM_CLIENT_CONNECT, $context);
    if ($socket === false) {
        throw new RuntimeException('TLS connection failed');
    }
    stream_set_timeout($socket, 20);
    $expect = static function (int $code) use ($socket): void {
        for ($lineCount = 0; $lineCount < 100; $lineCount++) {
            $line = fgets($socket, 4096);
            if ($line === false || (int)substr($line, 0, 3) !== $code) {
                throw new RuntimeException('Unexpected SMTP response');
            }
            if (substr($line, 3, 1) === ' ') {
                return;
            }
        }
        throw new RuntimeException('SMTP response too long');
    };
    $expect(220);
    fwrite($socket, "EHLO hoakit.org\r\n");
    $expect(250);
    fwrite($socket, "AUTH LOGIN\r\n");
    $expect(334);
    fwrite($socket, base64_encode($user) . "\r\n");
    $expect(334);
    fwrite($socket, base64_encode($password) . "\r\n");
    $expect(235);
    fwrite($socket, "QUIT\r\n");
    $expect(221);
    fclose($socket);
    echo "SMTP certificate verification and authentication succeeded. No email sent.\n";
} catch (Throwable $error) {
    if (is_resource($socket)) {
        fclose($socket);
    }
    fwrite(STDERR, "SMTP TLS/authentication check failed. No email sent; check runtime settings and relay access.\n");
    exit(1);
}
