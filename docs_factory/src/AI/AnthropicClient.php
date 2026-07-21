<?php

namespace HOAKit\AI;

/**
 * Minimal Anthropic API client for Phase 0 connectivity and future checks.
 * Uses cURL to avoid new runtime dependencies in initial rollout.
 */
class AnthropicClient extends AbstractAiClient
{
    public function __construct(string $apiKey, string $model, string $baseUrl = 'https://api.anthropic.com/v1', int $timeoutSecs = 30, string $modelStrategy = 'configured')
    {
        parent::__construct($apiKey, $model, $baseUrl, $timeoutSecs, $modelStrategy);
    }

    public function getProviderName(): string
    {
        return 'anthropic';
    }

    public function createMessage(array $messages, string $system = '', int $maxTokens = 512, ?float $temperature = null): array
    {
        if (!$this->isConfigured()) {
            return [
                'ok' => false,
                'error' => 'Anthropic client is not configured (missing API key or model).',
                'http_status' => 0,
                'request_id' => '',
                'response' => null,
            ];
        }

        $payload = [
            'model' => $this->model,
            'max_tokens' => max(1, $maxTokens),
            'messages' => $messages,
        ];
        if ($temperature !== null) {
            $payload['temperature'] = max(0.0, min(1.0, $temperature));
        }
        if ($system !== '') {
            $payload['system'] = $system;
        }

        $result = $this->postJsonWithModelFallback('/messages', $payload);
        $ok = $result['http_status'] >= 200 && $result['http_status'] < 300;

        return [
            'ok' => $ok,
            'http_status' => $result['http_status'],
            'request_id' => $result['request_id'] ?? '',
            'model' => (string)($result['model'] ?? $this->model),
            'error' => $ok ? '' : ($result['error'] ?? 'Anthropic call failed.'),
            'response' => $result['json'] ?? null,
        ];
    }

    /**
     * Resolve the effective model candidate currently preferred for calls.
     * Useful for status/reporting so UI can show runtime-effective model.
     */
    public function resolveEffectiveModel(): string
    {
        $family = $this->inferModelFamily($this->model);
        $candidates = $this->buildModelCandidates($family);
        return (string)($candidates[0] ?? $this->model);
    }

    private function postJsonWithModelFallback(string $path, array $payload): array
    {
        $family = $this->inferModelFamily($this->model);
        $candidates = $this->buildModelCandidates($family);

        $lastError = [
            'http_status' => 0,
            'error' => 'No model candidates available.',
            'request_id' => '',
            'json' => null,
            'model' => $this->model,
        ];

        foreach ($candidates as $model) {
            $attemptPayload = $payload;
            $attemptPayload['model'] = $model;
            $result = $this->postJson($path, $attemptPayload);
            $result['model'] = $model;

            if ($result['http_status'] >= 200 && $result['http_status'] < 300) {
                return $result;
            }

            $err = strtolower((string)($result['error'] ?? ''));
            $isModelNotFound = str_contains($err, 'not_found_error') || str_contains($err, 'model:');
            if (!$isModelNotFound) {
                return $result;
            }

            $lastError = $result;
        }

        return $lastError;
    }

    private function buildModelCandidates(string $family): array
    {
        $candidates = [];
        $latestFamilyModel = $this->latestModelForFamily($family);

        if ($this->modelStrategy === 'latest_family' && $latestFamilyModel !== '') {
            $candidates[] = $latestFamilyModel;
        }

        $candidates[] = $this->model;

        foreach ($this->knownFamilyFallbacks($family) as $m) {
            $candidates[] = $m;
        }

        if ($this->modelStrategy !== 'latest_family' && $latestFamilyModel !== '') {
            $candidates[] = $latestFamilyModel;
        }

        $candidates = array_values(array_filter(array_unique(array_map('strval', $candidates)), static function ($m) {
            return trim((string)$m) !== '';
        }));

        return $candidates;
    }

    private function inferModelFamily(string $model): string
    {
        $m = strtolower($model);
        if (str_contains($m, 'sonnet')) return 'sonnet';
        if (str_contains($m, 'opus')) return 'opus';
        if (str_contains($m, 'haiku')) return 'haiku';
        return 'sonnet';
    }

    private function knownFamilyFallbacks(string $family): array
    {
        return match ($family) {
            'opus' => ['claude-opus-4-7', 'claude-opus-4-6', 'claude-opus-4-1'],
            'haiku' => ['claude-haiku-4-0', 'claude-3-5-haiku-20241022'],
            default => ['claude-sonnet-4-6', 'claude-sonnet-4-5', 'claude-sonnet-4-0'],
        };
    }

    private function latestModelForFamily(string $family): string
    {
        $catalog = $this->fetchModelCatalog();
        if (empty($catalog)) return '';

        $matches = array_values(array_filter($catalog, function ($m) use ($family) {
            $id = strtolower((string)($m['id'] ?? ''));
            return str_contains($id, $family);
        }));

        if (empty($matches)) return '';

        usort($matches, function ($a, $b) {
            return strcmp((string)($b['created_at'] ?? ''), (string)($a['created_at'] ?? ''));
        });

        return (string)($matches[0]['id'] ?? '');
    }

    private function fetchModelCatalog(): array
    {
        $url = $this->baseUrl . '/models';
        $ch = curl_init($url);
        if ($ch === false) return [];

        $headers = [
            'Content-Type: application/json',
            'x-api-key: ' . $this->apiKey,
            'anthropic-version: 2023-06-01',
        ];

        curl_setopt_array($ch, [
            CURLOPT_HTTPGET => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => $this->timeoutSecs,
        ]);

        $raw = curl_exec($ch);
        if ($raw === false) {
            curl_close($ch);
            return [];
        }
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($status < 200 || $status >= 300) return [];

        $json = json_decode($raw, true);
        return is_array($json['data'] ?? null) ? $json['data'] : [];
    }

    private function postJson(string $path, array $payload): array
    {
        $url = $this->baseUrl . '/' . ltrim($path, '/');
        $ch = curl_init($url);
        if ($ch === false) {
            return [
                'http_status' => 0,
                'error' => 'Unable to initialize cURL.',
                'request_id' => '',
                'json' => null,
            ];
        }

        $headers = [
            'Content-Type: application/json',
            'x-api-key: ' . $this->apiKey,
            'anthropic-version: 2023-06-01',
        ];

        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            CURLOPT_TIMEOUT => $this->timeoutSecs,
            CURLOPT_HEADER => true,
        ]);

        $raw = curl_exec($ch);
        if ($raw === false) {
            $err = curl_error($ch);
            curl_close($ch);
            return [
                'http_status' => 0,
                'error' => 'cURL error: ' . $err,
                'request_id' => '',
                'json' => null,
            ];
        }

        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $headerSize = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        curl_close($ch);

        $rawHeaders = substr($raw, 0, $headerSize);
        $body = substr($raw, $headerSize);
        $json = json_decode($body, true);

        $requestId = '';
        foreach (preg_split('/\r\n|\n|\r/', $rawHeaders) as $line) {
            if (stripos($line, 'request-id:') === 0) {
                $requestId = trim(substr($line, strlen('request-id:')));
                break;
            }
        }

        $error = '';
        if ($status < 200 || $status >= 300) {
            if (is_array($json) && isset($json['error']['message'])) {
                $error = (string)$json['error']['message'];
            } elseif (is_array($json) && isset($json['error'])) {
                $error = is_string($json['error']) ? $json['error'] : 'Anthropic API error.';
            } else {
                $error = 'HTTP ' . $status . ' from Anthropic API.';
            }
        }

        return [
            'http_status' => $status,
            'error' => $error,
            'request_id' => $requestId,
            'json' => $json,
        ];
    }
}
