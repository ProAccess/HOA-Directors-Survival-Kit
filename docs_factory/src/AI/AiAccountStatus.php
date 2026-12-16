<?php

namespace HOAKit\AI;

/**
 * Remembers when the AI provider refuses requests because of the ACCOUNT (no credit, spend
 * limit, bad or revoked key, no key) rather than a passing outage, so every screen can say so
 * in plain words. Cleared by the next successful call. Transient failures (rate limits,
 * overload, network) are not recorded: they are not something the account owner must fix.
 */
final class AiAccountStatus
{
    private const FILE = 'ai_account_status.json';

    public static function path(): string
    {
        return AiStateDir::path(self::FILE);
    }

    /** Account-level problem code for a failed provider response, or '' if not account-level. */
    public static function classify(int $httpStatus, string $errorType, string $message): string
    {
        $m = strtolower($message);
        if ($httpStatus === 402 || $errorType === 'billing_error' || str_contains($m, 'credit balance')) return 'no_credit';
        if (str_contains($m, 'usage limit') || str_contains($m, 'spend limit')) return 'spend_limit';
        if ($httpStatus === 401 || $errorType === 'authentication_error') return 'key_invalid';
        if ($httpStatus === 403 || $errorType === 'permission_error') return 'key_not_permitted';
        return '';
    }

    /** Records a problem (or clears one after success). Returns the problem code, '' if none. */
    public static function observe(bool $ok, int $httpStatus = 0, string $errorType = '', string $message = '', string $requestId = ''): string
    {
        if ($ok) {
            if (is_file(self::path())) @unlink(self::path());
            return '';
        }
        $code = self::classify($httpStatus, $errorType, $message);
        if ($code !== '') self::record($code, $message, $requestId);
        return $code;
    }

    public static function record(string $code, string $providerMessage = '', string $requestId = ''): void
    {
        $dir = dirname(self::path());
        if (!is_dir($dir)) @mkdir($dir, 0775, true);
        @file_put_contents(self::path(), json_encode([
            'problem' => $code,
            // Provider errors can echo sensitive request content. Persist only the classified problem.
            'provider_message' => '',
            'request_id' => preg_match('/^req_[a-zA-Z0-9_-]{1,120}$/D', $requestId) ? $requestId : '',
            'at' => date('c'),
            'at_ts' => microtime(true),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX);
    }

    /**
     * The recorded problem with operator-facing wording, or null. $since flags whether it was
     * recorded at or after that moment (e.g. the start of the current request).
     */
    public static function current(?float $since = null): ?array
    {
        $raw = @file_get_contents(self::path());
        $data = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($data) || empty($data['problem'])) return null;
        $code = (string)$data['problem'];
        return [
            'problem' => $code,
            'title' => 'AI service needs attention',
            'what_happened' => self::whatHappened($code),
            'what_to_do' => self::whatToDo($code),
            'what_still_works' => 'Steps that use AI are skipped until this is fixed. Free checks keep working, nothing already on file is changed, and nothing skipped is recorded as done, so it runs by itself once the account works again.',
            'provider_message' => (string)($data['provider_message'] ?? ''),
            'at' => (string)($data['at'] ?? ''),
            'new' => $since !== null && (float)($data['at_ts'] ?? 0) >= $since,
        ];
    }

    private static function whatHappened(string $code): string
    {
        return match ($code) {
            'no_credit' => 'The AI service (Anthropic) refused the request because the account has run out of prepaid credit.',
            'spend_limit' => 'The AI service (Anthropic) refused the request because the account has reached the spending limit set on it.',
            'key_invalid' => 'The AI service (Anthropic) did not accept this site\'s access key. The key may have been deleted or replaced, or the account closed.',
            'key_not_permitted' => 'The AI service (Anthropic) accepted this site\'s access key but refused the request. The key may lack permission, or the account may be suspended.',
            'not_configured' => 'No AI access key is set up for this site, so steps that use AI cannot run.',
            default => 'The AI service (Anthropic) refused the request because of a problem with the account.',
        };
    }

    private static function whatToDo(string $code): string
    {
        $who = 'Whoever manages this site\'s Anthropic account should sign in at console.anthropic.com';
        return match ($code) {
            'no_credit' => $who . ' and add credit under \'Plans & Billing\'. Turning on automatic reload prevents this from happening again.',
            'spend_limit' => $who . ' and raise the monthly spending limit under \'Limits\', or wait for the limit to reset.',
            'key_invalid', 'key_not_permitted' => $who . ', check that the account is active, and create a new API key. Whoever hosts the site then puts that key in the site\'s AI_API_KEY setting.',
            'not_configured' => 'Whoever hosts the site needs to put an Anthropic API key in the site\'s AI_API_KEY setting. The key is created at console.anthropic.com.',
            default => $who . ' and check its billing and API keys.',
        };
    }
}
