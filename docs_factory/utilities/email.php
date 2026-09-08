<?php
// Provides application e-mail sending, with a development-mode simulation fallback.

if (!function_exists('send_app_email')) {
    /**
     * Send an application e-mail, or simulate it in development.
     *
     * Local MAMP has no MTA configured, so PHP's mail() silently no-ops there -
     * nothing is sent and nothing tells you it didn't happen. In development,
     * this logs the message and queues it for display as an on-screen banner on
     * the next page load (rendered by pages/nav_header.php) instead of actually
     * calling mail(). In production, it calls mail() as normal.
     *
     * @param string $to
     * @param string $subject
     * @param string $body
     * @param string|array $headers Same shape mail() accepts (string or array of lines)
     * @return bool Mirrors mail()'s return value (always true in development)
     */
    function send_app_email(string $to, string $subject, string $body, $headers = ''): bool
    {
        $headersText = is_array($headers) ? implode("\r\n", $headers) : (string)$headers;

        if (defined('APP_ENV') && APP_ENV === 'development') {
            // Truncate for the log/banner - some callers attach large base64 file bodies.
            $bodyPreview = strlen($body) > 2000 ? substr($body, 0, 2000) . "\n... [truncated, " . strlen($body) . " bytes total]" : $body;

            error_log("DEV EMAIL (not actually sent) - To: {$to} | Subject: {$subject}\nHeaders: {$headersText}\n---\n{$bodyPreview}\n---");

            if (session_status() === PHP_SESSION_ACTIVE) {
                $_SESSION['dev_simulated_emails'][] = [
                    'to' => $to,
                    'subject' => $subject,
                    'body' => $bodyPreview,
                ];
            }
            return true;
        }

        return mail($to, $subject, $body, $headersText);
    }
}
