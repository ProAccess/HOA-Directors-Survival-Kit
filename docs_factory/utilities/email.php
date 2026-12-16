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
     * @param bool $logBodyInDevelopment Whether to include the body in the simulated preview
     * @param ?string $developmentBodyPreview Readable alternative to the transport body
     * @return bool Mirrors mail()'s return value (always true in development)
     */
    function send_app_email(string $to, string $subject, string $body, $headers = '', bool $logBodyInDevelopment = true, ?string $developmentBodyPreview = null): bool
    {
        $headersText = is_array($headers) ? implode("\r\n", $headers) : (string)$headers;

        if (defined('APP_ENV') && APP_ENV === 'development') {
            // Truncate for the log/banner - some callers attach large base64 file bodies.
            $preview = $developmentBodyPreview ?? $body;
            $bodyPreview = !$logBodyInDevelopment ? '[Message and attachments omitted from development preview.]'
                : (strlen($preview) > 2000 ? substr($preview, 0, 2000) . "\n... [truncated, " . strlen($preview) . " bytes total]" : $preview);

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

        // The authenticated mailbox is the sender for every production message.
        // Visitor/author addresses belong in Reply-To, not From.
        $sender = trim((string)(getenv('SMTP_FROM') ?: ''));
        if ($sender !== '') {
            if (!filter_var($sender, FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/', $sender)) {
                error_log('Application email rejected: invalid configured sender.');
                return false;
            }
            $lines = preg_split('/\r\n|\r|\n/', $headersText);
            $kept = [];
            $droppingFrom = false;
            foreach ($lines as $line) {
                if (preg_match('/^[ \t]/', $line)) {
                    if (!$droppingFrom) {
                        $kept[] = $line;
                    }
                    continue;
                }
                $droppingFrom = preg_match('/^(?:From|Sender|Return-Path)\s*:/i', $line) === 1;
                if (!$droppingFrom && $line !== '') {
                    $kept[] = $line;
                }
            }
            $headersText = implode("\r\n", array_merge(['From: ' . $sender], $kept));
        }

        try {
            // PHP warnings may contain recipients; report failure without message content.
            $accepted = @mail($to, $subject, $body, $headersText);
        } catch (Throwable $error) {
            $accepted = false;
        }
        if (!$accepted) {
            error_log('Application email failed: relay did not accept the message.');
        }
        return $accepted;
    }
}
