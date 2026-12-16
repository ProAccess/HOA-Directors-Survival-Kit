<?php

namespace HOAKit\AI;

/**
 * Approximate AI spending for one 'Process Selected Jurisdictions' run, against a limit.
 *
 * A batch is many requests (each state, each step), so no single request can see what the whole run has cost. Every
 * request the batch makes carries its ledger's scope (spend_scope); ProviderAiClient counts each AI call made under it
 * here, and refuses further calls once the estimate reaches the limit. Long loops also check exhausted() beside their
 * Cancel checks, so they stop cleanly instead of recording a refused call as an answer.
 *
 * Figures are estimates from $ai_cost_estimates (config.php), not a bill. A call already under way when the limit is
 * reached completes, so a run can end slightly above it. Ledgers are small JSON files under cache/spend_ledgers/,
 * pruned after 30 days.
 */
final class AiSpendLedger
{
    public const REFUSAL = 'Not sent: this batch run reached its spending limit. It asks whether to continue for more.';

    private static string $scope = '';
    // What every AI call this request has cost so far, in or out of a batch: the live figure progress displays use.
    private static float $requestUsd = 0.0;

    /** Approximate dollars of AI calls made so far by the current request, counted as each call returns. */
    public static function requestSpentUsd(): float
    {
        return self::$requestUsd;
    }

    /** Starts the request tally over (a long-running worker handling several jobs, and tests). */
    public static function resetRequestTally(): void
    {
        self::$requestUsd = 0.0;
    }

    public static function dir(): string
    {
        return AiStateDir::path('spend_ledgers');
    }

    public static function validScope(string $scope): bool
    {
        return (bool)preg_match('/^sl_[a-f0-9]{16}$/', $scope);
    }

    public static function path(string $scope): string
    {
        return self::dir() . '/' . $scope . '.json';
    }

    /** Counts this request's AI calls against $scope from here on; an unknown or malformed scope counts nothing. */
    public static function useScope(string $scope): void
    {
        self::$scope = self::validScope($scope) && is_file(self::path($scope)) ? $scope : '';
    }

    public static function currentScope(): string
    {
        return self::$scope;
    }

    /** A new ledger with the given limit (0 = no limit, counted only). Returns it, scope included. */
    /**
     * The limit a run opens with: what the admin asked for, but never more than the configured value (config.php is the
     * ceiling, so a mistyped field cannot authorise a larger spend than the administrator allowed). Nothing valid asked
     * for means the configured value; a configured 0 means no ceiling.
     */
    public static function limitForRun(float $configured, mixed $requested): float
    {
        $configured = max(0.0, $configured);
        $asked = is_numeric($requested) ? (float)$requested : 0.0;
        if (!is_finite($asked) || $asked <= 0) return $configured;
        return $configured > 0 ? min($asked, $configured) : $asked;
    }

    public static function open(float $limitUsd, string $label = ''): array
    {
        $dir = self::dir();
        if (!is_dir($dir)) @mkdir($dir, 0775, true);
        foreach (glob($dir . '/sl_*.json') ?: [] as $old) {
            if (@filemtime($old) < time() - 30 * 86400) @unlink($old);
        }
        $ledger = [
            'scope' => 'sl_' . bin2hex(random_bytes(8)),
            'label' => mb_substr($label, 0, 200),
            'limit_usd' => max(0.0, $limitUsd),
            // What the run opened with, offered as the amount to add when it pauses at its limit.
            'first_limit_usd' => max(0.0, $limitUsd),
            'spent_usd' => 0.0,
            'calls' => 0,
            'opened_at' => date('c'),
            'updated_at' => date('c'),
            'raised' => [],
        ];
        @file_put_contents(self::path($ledger['scope']), json_encode($ledger, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
        return $ledger;
    }

    public static function get(string $scope): ?array
    {
        if (!self::validScope($scope)) return null;
        $data = json_decode((string)@file_get_contents(self::path($scope)), true);
        return is_array($data) ? $data : null;
    }

    /** Raises the limit by $addUsd, recorded with when. Returns the ledger, or null if there is none. */
    public static function raise(string $scope, float $addUsd): ?array
    {
        if ($addUsd <= 0) return self::get($scope);
        return self::update($scope, static function (array $ledger) use ($addUsd): array {
            $ledger['limit_usd'] = (float)$ledger['limit_usd'] + $addUsd;
            $ledger['raised'][] = ['by_usd' => $addUsd, 'at' => date('c'), 'spent_usd' => (float)$ledger['spent_usd']];
            return $ledger;
        });
    }

    /** Whether the current request's batch has reached its limit. False outside a batch or with no limit. */
    public static function exhausted(): bool
    {
        if (self::$scope === '') return false;
        $ledger = self::get(self::$scope);
        return is_array($ledger) && (float)$ledger['limit_usd'] > 0 && (float)$ledger['spent_usd'] >= (float)$ledger['limit_usd'];
    }

    /** Adds one AI response's cost to the request tally, and to the current request's batch ledger if it is in one. $json is the provider's response. */
    public static function record(string $model, ?array $json): void
    {
        if (!is_array($json)) return;
        $usage = (array)($json['usage'] ?? []);
        $usd = self::estimateResponseUsd($usage, $model) ?? 0.0;
        self::$requestUsd += $usd;
        if (self::$scope === '') return;
        self::update(self::$scope, static function (array $ledger) use ($usd): array {
            $ledger['spent_usd'] = round((float)$ledger['spent_usd'] + $usd, 6);
            $ledger['calls'] = (int)$ledger['calls'] + 1;
            return $ledger;
        });
    }

    /** What every response of a batch request reports about its ledger, or null outside a batch. */
    public static function summary(): ?array
    {
        if (self::$scope === '') return null;
        $ledger = self::get(self::$scope);
        if (!is_array($ledger)) return null;
        $limit = (float)$ledger['limit_usd'];
        return [
            'scope' => self::$scope,
            'spent_usd' => round((float)$ledger['spent_usd'], 2),
            'limit_usd' => round($limit, 2),
            'reached' => $limit > 0 && (float)$ledger['spent_usd'] >= $limit,
        ];
    }

    /**
     * Approximate cost of one call's usage at the configured rates. The single estimate used everywhere: legal_maint's
     * estimateAiSpendUsd() delegates here. An unrecognised model is costed at the default (most expensive) rate.
     */
    public static function estimateUsd(int $inputTokens, int $outputTokens, int $webSearches, string $model = ''): float
    {
        $config = is_array($GLOBALS['ai_cost_estimates'] ?? null) ? $GLOBALS['ai_cost_estimates'] : [];
        $rates = self::ratesForModel($model);
        return ($inputTokens / 1_000_000) * (float)($rates['per_million_input_usd'] ?? 0)
            + ($outputTokens / 1_000_000) * (float)($rates['per_million_output_usd'] ?? 0)
            + $webSearches * (float)($config['per_web_search_usd'] ?? 0);
    }

    /** Null means usage or pricing is unavailable, not a free request. Cache weighting matches the batch estimate. */
    public static function estimateResponseUsd(array $usage, string $model): ?float
    {
        if (self::measuredUsage($usage) === null) return null;
        $rates = self::ratesForModel($model);
        $searches = (int)($usage['server_tool_use']['web_search_requests'] ?? 0);
        $required = [$rates['per_million_input_usd'] ?? null, $rates['per_million_output_usd'] ?? null];
        if ($searches > 0) $required[] = $GLOBALS['ai_cost_estimates']['per_web_search_usd'] ?? null;
        foreach ($required as $rate) {
            if (!is_numeric($rate) || !is_finite((float)$rate) || (float)$rate < 0) return null;
        }
        $input = $usage['input_tokens'] + (int)round(
            ($usage['cache_creation_input_tokens'] ?? 0) * 1.25 + ($usage['cache_read_input_tokens'] ?? 0) * 0.1
        );
        return self::estimateUsd($input, $usage['output_tokens'], $searches, $model);
    }

    /** Only numerical usage fields are permitted into the audit, never other response data. */
    public static function measuredUsage(array $usage): ?array
    {
        $values = [
            $usage['input_tokens'] ?? null, $usage['output_tokens'] ?? null,
            $usage['cache_creation_input_tokens'] ?? 0, $usage['cache_read_input_tokens'] ?? 0,
            $usage['server_tool_use']['web_search_requests'] ?? 0,
        ];
        foreach ($values as $value) {
            if (!is_int($value) || $value < 0) return null;
        }
        return $values;
    }

    private static function ratesForModel(string $model): array
    {
        $config = is_array($GLOBALS['ai_cost_estimates'] ?? null) ? $GLOBALS['ai_cost_estimates'] : [];
        $rates = is_array($config['default'] ?? null) ? $config['default'] : [];
        $modelKey = strtolower(trim($model));
        foreach ((array)($config['tiers'] ?? []) as $tier => $tierRates) {
            if ($modelKey !== '' && is_array($tierRates) && str_contains($modelKey, strtolower((string)$tier))) {
                $rates = $tierRates;
                break;
            }
        }
        return $rates;
    }

    /** Reads, changes and writes a ledger under an exclusive lock, so concurrent requests of one batch add up. */
    private static function update(string $scope, callable $change): ?array
    {
        if (!self::validScope($scope)) return null;
        $handle = @fopen(self::path($scope), 'c+');
        if ($handle === false) return null;
        try {
            if (!flock($handle, LOCK_EX)) return null;
            $ledger = json_decode((string)stream_get_contents($handle), true);
            if (!is_array($ledger)) return null;
            $ledger = $change($ledger);
            $ledger['updated_at'] = date('c');
            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, (string)json_encode($ledger, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            fflush($handle);
            return $ledger;
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }
}
