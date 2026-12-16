<?php

function contact_return_path($value): ?string
{
    if (!is_string($value) || $value === '') {
        return null;
    }
    $decoded = rawurldecode($value);
    if (!str_starts_with($decoded, '/') || str_starts_with($decoded, '//')
        || preg_match('/[\x00-\x20\x7f\\\\]/', $decoded)) {
        return null;
    }
    $parts = parse_url($value);
    if ($parts === false || isset($parts['host']) || isset($parts['scheme'])
        || strcasecmp(basename(rawurldecode($parts['path'] ?? '')), 'contact.php') === 0) {
        return null;
    }
    return $value;
}
