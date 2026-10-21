<?php

/**
 * Cloudflare Turnstile verification helpers.
 *
 * Configuration comes from config.php:
 * - TURNSTILE_ENABLED
 * - TURNSTILE_SITE_KEY
 * - TURNSTILE_SECRET_KEY
 */

if (!function_exists('is_turnstile_enabled')) {
    function is_turnstile_enabled(): bool
    {
        return defined('TURNSTILE_ENABLED')
            && TURNSTILE_ENABLED
            && defined('TURNSTILE_SITE_KEY')
            && TURNSTILE_SITE_KEY !== ''
            && defined('TURNSTILE_SECRET_KEY')
            && TURNSTILE_SECRET_KEY !== '';
    }
}

if (!function_exists('is_turnstile_debug_enabled')) {
    function is_turnstile_debug_enabled(): bool
    {
        return defined('TURNSTILE_DEBUG') && TURNSTILE_DEBUG;
    }
}

if (!function_exists('log_turnstile_debug')) {
    function log_turnstile_debug(string $event, array $details = []): void
    {
        if (!is_turnstile_debug_enabled()) {
            return;
        }

        $prefix = 'TURNSTILE DEBUG: ' . $event;
        if (empty($details)) {
            error_log($prefix);
            return;
        }

        $encoded = json_encode($details, JSON_UNESCAPED_SLASHES);
        if ($encoded === false) {
            $encoded = '{"encode_error":"failed"}';
        }
        error_log($prefix . ' ' . $encoded);
    }
}

if (!function_exists('is_turnstile_local_bypass_allowed')) {
    function is_turnstile_local_bypass_allowed(): bool
    {
        // Production reverse proxies may connect from loopback for public visitors.
        if (!defined('APP_ENV') || APP_ENV !== 'development') {
            return false;
        }
        if (!defined('TURNSTILE_ALLOW_LOCAL_BYPASS') || !TURNSTILE_ALLOW_LOCAL_BYPASS) {
            return false;
        }

        $remoteIp = trim((string)($_SERVER['REMOTE_ADDR'] ?? ''));
        if ($remoteIp === '127.0.0.1' || $remoteIp === '::1') {
            return true;
        }

        $host = strtolower(trim((string)($_SERVER['SERVER_NAME'] ?? $_SERVER['HTTP_HOST'] ?? '')));
        if ($host !== '') {
            if (strpos($host, ':') !== false) {
                $host = explode(':', $host, 2)[0];
            }

            $allowedCsv = defined('TURNSTILE_LOCAL_BYPASS_HOSTS') ? (string)TURNSTILE_LOCAL_BYPASS_HOSTS : '';
            $allowedHosts = array_filter(array_map('trim', explode(',', strtolower($allowedCsv))));

            if (in_array($host, $allowedHosts, true)) {
                return true;
            }
        }

        return false;
    }
}

if (!function_exists('verify_turnstile_token')) {
    function verify_turnstile_token(string $token, string $remoteIp = '', string $expectedAction = ''): array
    {
        if (!is_turnstile_enabled()) {
            return ['success' => true, 'errors' => []];
        }

        if ($token === '') {
            if (is_turnstile_local_bypass_allowed()) {
                log_turnstile_debug('local_bypass_token_missing', [
                    'expected_action' => $expectedAction,
                    'request_uri' => $_SERVER['REQUEST_URI'] ?? '',
                    'host' => $_SERVER['SERVER_NAME'] ?? ($_SERVER['HTTP_HOST'] ?? ''),
                ]);
                return ['success' => true, 'errors' => []];
            }

            log_turnstile_debug('token_missing', [
                'expected_action' => $expectedAction,
                'request_uri' => $_SERVER['REQUEST_URI'] ?? '',
                'host' => $_SERVER['SERVER_NAME'] ?? ($_SERVER['HTTP_HOST'] ?? ''),
                'remote_ip' => $_SERVER['REMOTE_ADDR'] ?? '',
                'bypass_flag' => defined('TURNSTILE_ALLOW_LOCAL_BYPASS') ? TURNSTILE_ALLOW_LOCAL_BYPASS : false,
                'bypass_hosts' => defined('TURNSTILE_LOCAL_BYPASS_HOSTS') ? TURNSTILE_LOCAL_BYPASS_HOSTS : '',
            ]);
            return ['success' => false, 'errors' => ['missing-input-response']];
        }

        $payload = [
            'secret' => TURNSTILE_SECRET_KEY,
            'response' => $token,
        ];

        if ($remoteIp !== '') {
            $payload['remoteip'] = $remoteIp;
        }

        $responseBody = '';

        if (function_exists('curl_init')) {
            $ch = curl_init('https://challenges.cloudflare.com/turnstile/v0/siteverify');
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POSTFIELDS => http_build_query($payload),
                CURLOPT_TIMEOUT => 8,
            ]);
            $responseBody = curl_exec($ch);
            curl_close($ch);
        } else {
            $context = stream_context_create([
                'http' => [
                    'method' => 'POST',
                    'header' => "Content-Type: application/x-www-form-urlencoded\r\n",
                    'content' => http_build_query($payload),
                    'timeout' => 8,
                ],
            ]);
            $responseBody = @file_get_contents('https://challenges.cloudflare.com/turnstile/v0/siteverify', false, $context);
        }

        if (!is_string($responseBody) || $responseBody === '') {
            if (is_turnstile_local_bypass_allowed()) {
                log_turnstile_debug('local_bypass_verification_unavailable', [
                    'expected_action' => $expectedAction,
                    'request_uri' => $_SERVER['REQUEST_URI'] ?? '',
                    'host' => $_SERVER['SERVER_NAME'] ?? ($_SERVER['HTTP_HOST'] ?? ''),
                ]);
                return ['success' => true, 'errors' => []];
            }

            log_turnstile_debug('verification_unavailable', [
                'expected_action' => $expectedAction,
                'request_uri' => $_SERVER['REQUEST_URI'] ?? '',
            ]);
            return ['success' => false, 'errors' => ['verification-unavailable']];
        }

        $decoded = json_decode($responseBody, true);
        if (!is_array($decoded)) {
            log_turnstile_debug('verification_invalid_response', [
                'expected_action' => $expectedAction,
                'request_uri' => $_SERVER['REQUEST_URI'] ?? '',
            ]);
            return ['success' => false, 'errors' => ['verification-invalid-response']];
        }

        $ok = !empty($decoded['success']);

        // If an expected action was provided, enforce it when Turnstile returns one.
        if ($ok && $expectedAction !== '' && isset($decoded['action']) && $decoded['action'] !== '') {
            $ok = hash_equals($expectedAction, (string)$decoded['action']);
            if (!$ok) {
                log_turnstile_debug('action_mismatch', [
                    'expected_action' => $expectedAction,
                    'actual_action' => (string)$decoded['action'],
                    'request_uri' => $_SERVER['REQUEST_URI'] ?? '',
                    'error_codes' => isset($decoded['error-codes']) && is_array($decoded['error-codes'])
                        ? $decoded['error-codes']
                        : [],
                ]);
                return ['success' => false, 'errors' => ['action-mismatch']];
            }
        }

        if (!$ok) {
            log_turnstile_debug('verification_failed', [
                'expected_action' => $expectedAction,
                'actual_action' => isset($decoded['action']) ? (string)$decoded['action'] : '',
                'hostname' => isset($decoded['hostname']) ? (string)$decoded['hostname'] : '',
                'error_codes' => isset($decoded['error-codes']) && is_array($decoded['error-codes'])
                    ? $decoded['error-codes']
                    : [],
                'request_uri' => $_SERVER['REQUEST_URI'] ?? '',
            ]);
        }

        return [
            'success' => $ok,
            'errors' => isset($decoded['error-codes']) && is_array($decoded['error-codes'])
                ? $decoded['error-codes']
                : [],
        ];
    }
}
