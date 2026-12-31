<?php
declare(strict_types=1);

function hoaHasTrustedForwardedHttps(array $server): bool
{
    return in_array($server['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)
        && ($server['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
}
