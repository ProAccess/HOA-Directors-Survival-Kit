<?php
declare(strict_types=1);

/** Accept a site-relative path, or reduce an HTTP(S) URL on the given host to its path and query. */
function hoaLocalReturnPath(mixed $value, string $requestHost = ''): ?string
{
    // Reject before parse_url(), which replaces control characters instead of reporting them.
    if (!is_string($value) || $value === '' || preg_match('/[\x00-\x1f\x7f\\\\]/', $value)) {
        return null;
    }

    $parts = parse_url($value);
    if ($parts === false) {
        return null;
    }
    if (isset($parts['scheme']) || isset($parts['host'])) {
        $host = parse_url('//' . $requestHost, PHP_URL_HOST);
        if (!is_string($host) || !isset($parts['host']) || strcasecmp($parts['host'], $host) !== 0
            || !in_array($parts['scheme'] ?? '', ['http', 'https'], true)) {
            return null;
        }
        $value = ($parts['path'] ?? '/') . (isset($parts['query']) ? '?' . $parts['query'] : '');
    }

    return str_starts_with($value, '/') && !str_starts_with($value, '//') ? $value : null;
}
