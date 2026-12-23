<?php

namespace HOAKit\AI;

/**
 * Sizes AI output budgets and deadlines from measured behaviour.
 *
 * Model pricing, verbosity, and latency change with every provider release, so
 * fixed caps go stale silently: too low truncates content, too high hides drift.
 * Samples are bucketed per provider|model|flow, so a model change simply starts a
 * new bucket and re-learns instead of inheriting stale numbers.
 *
 * Extraction has carried this logic since the govdoc pipeline was built; this is
 * the shared implementation so other AI flows do not each invent their own.
 */
final class AiCallCalibrator
{
    private const SAMPLE_LIMIT = 60;
    private const MIN_SAMPLES = 5;
    private const CALIBRATION_FILE = 'extraction_calibration.json';

    private string $flow;
    private string $signature;
    private string $path;

    public function __construct(string $flow, string $signature, string $path)
    {
        $this->flow = $flow !== '' ? $flow : 'default';
        $this->signature = $signature !== '' ? $signature : 'unknown|default';
        $this->path = $path;
    }

    public static function forFlow(string $flow, string $model = '', string $provider = ''): self
    {
        if ($provider === '' && function_exists('getConfiguredAiProvider')) {
            $provider = trim((string)getConfiguredAiProvider());
        }
        if ($model === '') {
            $model = trim((string)(getenv('AI_LEGAL_MODEL') ?: getenv('AI_MODEL') ?: ''));
        }

        $signature = ($provider !== '' ? $provider : 'unknown')
            . '|' . ($model !== '' ? $model : 'default')
            . '|' . ($flow !== '' ? $flow : 'default');

        $path = AiStateDir::path(self::CALIBRATION_FILE);

        return new self($flow, $signature, $path);
    }

    /** Output budget from measured tokens-per-base-char, estimated until evidence exists. */
    public function maxTokens(int $baseChars, float $multiplier = 1.0, int $floor = 2000, int $ceil = 16000): int
    {
        $baseLength = max(1, $baseChars);
        $observedRatio = $this->percentile('tokens_per_base_char', 0.90);

        $budget = $observedRatio !== null
            ? (int)ceil($baseLength * $observedRatio * 1.35)
            : (int)ceil($baseLength * 1.5);

        $budget = (int)ceil($budget * max(1.0, $multiplier));

        // A cap is free unless consumed, so err high: truncation destroys content, headroom does not.
        return max($floor, min($ceil, $budget));
    }

    /** Deadline tracks observed latency and widens per attempt, so provider slowdowns self-correct. */
    public function timeoutSecs(int $attempt = 1, int $floorSecs = 90, int $ceilSecs = 300): int
    {
        $observedMs = $this->percentile('duration_ms', 0.95);
        $anchor = $observedMs !== null
            ? (int)ceil(($observedMs / 1000) * 1.5)
            : $floorSecs;

        $scaled = (int)ceil(max($floorSecs, $anchor) * (1.0 + (0.5 * max(0, $attempt - 1))));

        return max(30, min($ceilSecs, $scaled));
    }

    public function record(int $baseChars, array $result, float $startedAt, int $attempt = 1, array $extra = []): void
    {
        $response = is_array($result['response'] ?? null) ? $result['response'] : null;
        $outputTokens = self::outputTokens($response);
        $baseLength = max(1, $baseChars);
        $truncated = self::wasTruncated($response);

        $this->recordSample(array_merge($extra, [
            'flow' => $this->flow,
            'attempt' => $attempt,
            // Only clean completions calibrate; a truncated run reports the cap, not the need.
            'ok' => (!empty($result['ok']) && $response !== null && !$truncated),
            'truncated' => $truncated,
            'base_len' => $baseChars,
            'output_tokens' => $outputTokens,
            'tokens_per_base_char' => $outputTokens > 0 ? round($outputTokens / $baseLength, 5) : 0,
            'duration_ms' => (int)round((microtime(true) - $startedAt) * 1000),
        ]));
    }

    public static function outputTokens(?array $response): int
    {
        if (!is_array($response)) {
            return 0;
        }
        $usage = is_array($response['usage'] ?? null) ? $response['usage'] : [];

        return (int)($usage['output_tokens'] ?? $usage['completion_tokens'] ?? 0);
    }

    /** Providers report truncation explicitly; inferring it from malformed output is unreliable. */
    public static function wasTruncated(?array $response): bool
    {
        if (!is_array($response)) {
            return false;
        }

        $stop = strtolower(trim((string)($response['stop_reason'] ?? '')));
        if ($stop === 'max_tokens' || $stop === 'length') {
            return true;
        }

        return strtolower(trim((string)($response['choices'][0]['finish_reason'] ?? ''))) === 'length';
    }

    /** Mean seconds of successful calls, for telling a user how long a run of them will take; null without enough evidence. */
    public function averageSeconds(): ?float
    {
        $values = $this->values('duration_ms');
        return count($values) < self::MIN_SAMPLES ? null : array_sum($values) / count($values) / 1000;
    }

    /** Percentile over successful runs; null until there is enough evidence to trust. */
    public function percentile(string $field, float $percentile): ?float
    {
        $values = $this->values($field);
        return count($values) < self::MIN_SAMPLES ? null : $this->robustPercentile($values, $percentile);
    }

    /** @return float[] the field's positive values from successful runs */
    private function values(string $field): array
    {
        if (!is_file($this->path)) {
            return [];
        }

        $decoded = json_decode((string)@file_get_contents($this->path), true);
        $samples = is_array($decoded['models'][$this->signature]['samples'] ?? null)
            ? $decoded['models'][$this->signature]['samples']
            : [];

        $values = [];
        foreach ($samples as $sample) {
            if (empty($sample['ok'])) {
                continue;
            }
            $value = (float)($sample[$field] ?? 0);
            if ($value > 0) {
                $values[] = $value;
            }
        }

        return $values;
    }

    private function recordSample(array $sample): void
    {
        $dir = dirname($this->path);
        if (!is_dir($dir) && !@mkdir($dir, 0777, true) && !is_dir($dir)) {
            return;
        }

        // Shared file: serialize writers on a dedicated lock so concurrent runs cannot lose samples.
        $lock = @fopen($this->path . '.lock', 'c');
        if ($lock === false) {
            return;
        }

        try {
            if (!flock($lock, LOCK_EX)) {
                return;
            }

            $decoded = is_file($this->path)
                ? json_decode((string)@file_get_contents($this->path), true)
                : null;
            $buckets = is_array($decoded['models'] ?? null) ? $decoded['models'] : [];

            $samples = is_array($buckets[$this->signature]['samples'] ?? null)
                ? $buckets[$this->signature]['samples']
                : [];

            $sample['at'] = date('c');
            $samples[] = $sample;
            if (count($samples) > self::SAMPLE_LIMIT) {
                $samples = array_slice($samples, -self::SAMPLE_LIMIT);
            }
            $buckets[$this->signature] = ['samples' => $samples];

            $payload = json_encode(['models' => $buckets], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
            if (!is_string($payload)) {
                return;
            }

            // Publish by rename so a reader always sees a complete file, never a torn one.
            $tmp = $this->path . '.tmp.' . getmypid();
            if (@file_put_contents($tmp, $payload) !== false) {
                @rename($tmp, $this->path);
            } else {
                @unlink($tmp);
            }
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /**
     * Percentile after trimming the extreme top of the sample set: a single aberrant run
     * cannot set policy, but a sustained shift still moves the result.
     */
    private function robustPercentile(array $values, float $percentile): float
    {
        sort($values);
        $count = count($values);

        $trim = (int)ceil($count * 0.05);
        if ($trim > 0 && ($count - $trim) >= 3) {
            $values = array_slice($values, 0, $count - $trim);
        }

        $index = (int)ceil($percentile * count($values)) - 1;

        return (float)$values[max(0, min(count($values) - 1, $index))];
    }
}
