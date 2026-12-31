<?php

require_once __DIR__ . '/return_navigation.php';

function contact_return_path($value): ?string
{
    if (!is_string($value) || $value === '') {
        return null;
    }
    $decoded = rawurldecode($value);
    if (hoaLocalReturnPath($decoded) === null || str_contains($decoded, ' ')) {
        return null;
    }
    $parts = parse_url($value);
    if ($parts === false || isset($parts['host']) || isset($parts['scheme'])
        || strcasecmp(basename(rawurldecode($parts['path'] ?? '')), 'contact.php') === 0) {
        return null;
    }
    return $value;
}
