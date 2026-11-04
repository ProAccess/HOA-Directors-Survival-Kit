<?php

namespace HOAKit\AI;

/**
 * Provider-neutral AI API client implementation for the currently configured
 * runtime. Naming stays neutral while preserving existing behavior.
 */
class ProviderAiClient extends AbstractAiClient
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
            AiAccountStatus::record('not_configured');
            return [
                'ok' => false,
                'error' => 'AI provider client is not configured (missing API key or model).',
                'account_problem' => 'not_configured',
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
            'error' => $ok ? '' : ($result['error'] ?? 'AI provider call failed.'),
            'account_problem' => (string)($result['account_problem'] ?? ''),
            'response' => $result['json'] ?? null,
        ];
    }

    public function resolveEffectiveModel(): string
    {
        $family = $this->inferModelFamily($this->model);
        $candidates = $this->buildModelCandidates($family);
        return (string)($candidates[0] ?? $this->model);
    }

    /**
     * A server tool run can exceed one turn: the provider returns stop_reason
     * "pause_turn" with a partial assistant message that must be echoed back
     * unchanged to resume. Content blocks are accumulated across every leg so the
     * caller sees the whole run (search queries, results, citations, final text)
     * regardless of how many legs it took.
     */
    public function createMessageWithTools(array $messages, string $system, int $maxTokens, array $tools, int $maxContinuations = 4): array
    {
        if (!$this->isConfigured()) {
            AiAccountStatus::record('not_configured');
            return [
                'ok' => false,
                'error' => 'AI provider client is not configured (missing API key or model).',
                'account_problem' => 'not_configured',
                'http_status' => 0,
                'request_id' => '',
                'response' => null,
                'content_blocks' => [],
                'web_search_requests' => 0,
                'input_tokens' => 0,
                'output_tokens' => 0,
            ];
        }

        $conversation = $messages;
        $allBlocks = [];
        $searchRequests = 0;
        $inputTokens = 0;
        $outputTokens = 0;
        $legs = 0;
        $result = null;

        for ($leg = 0; $leg <= max(0, $maxContinuations); $leg++) {
            $legs++;
            $payload = [
                'model' => $this->model,
                'max_tokens' => max(1, $maxTokens),
                'messages' => $conversation,
                'tools' => $tools,
            ];
            if ($system !== '') {
                $payload['system'] = $system;
            }

            $result = $this->postJsonWithModelFallback('/messages', $payload);
            $ok = $result['http_status'] >= 200 && $result['http_status'] < 300;
            if (!$ok) {
                return [
                    'ok' => false,
                    'http_status' => $result['http_status'],
                    'request_id' => $result['request_id'] ?? '',
                    'model' => (string)($result['model'] ?? $this->model),
                    'error' => $result['error'] ?? 'AI provider call failed.',
                    'account_problem' => (string)($result['account_problem'] ?? ''),
                    'response' => $result['json'] ?? null,
                    'content_blocks' => $allBlocks,
                    'web_search_requests' => $searchRequests,
                    'input_tokens' => $inputTokens,
                    'output_tokens' => $outputTokens,
                ];
            }

            $json = $result['json'] ?? null;
            $blocks = is_array($json['content'] ?? null) ? $json['content'] : [];
            foreach ($blocks as $block) {
                $allBlocks[] = $block;
            }
            $searchRequests += (int)($json['usage']['server_tool_use']['web_search_requests'] ?? 0);
            // Each continuation reports only its own usage, so totals must accumulate here
            // or a paused turn undercounts everything before the final leg.
            $inputTokens += (int)($json['usage']['input_tokens'] ?? 0);
            $outputTokens += (int)($json['usage']['output_tokens'] ?? 0);

            if ((string)($json['stop_reason'] ?? '') !== 'pause_turn') {
                break;
            }

            // Echoed verbatim: encrypted_content/encrypted_index in the blocks are
            // validated provider-side and a modified copy is rejected with a 400.
            $conversation[] = [
                'role' => 'assistant',
                'content' => $blocks,
            ];
        }

        $json = $result['json'] ?? null;
        $merged = is_array($json) ? $json : [];
        $merged['content'] = $allBlocks;

        return [
            'ok' => true,
            'http_status' => $result['http_status'],
            'request_id' => $result['request_id'] ?? '',
            'model' => (string)($result['model'] ?? $this->model),
            'error' => '',
            'response' => $merged,
            'content_blocks' => $allBlocks,
            'web_search_requests' => $searchRequests,
            'legs' => $legs,
            'input_tokens' => $inputTokens,
            'output_tokens' => $outputTokens,
        ];
    }

    private function postJsonWithModelFallback(string $path, array $payload): array
    {
        // A batch run past its spending limit sends nothing. Not an account problem: the site-wide notice is not set.
        if (AiSpendLedger::exhausted()) {
            return [
                'http_status' => 0,
                'error' => AiSpendLedger::REFUSAL,
                'request_id' => '',
                'json' => null,
                'model' => $this->model,
                'account_problem' => '',
                'spend_limit' => true,
            ];
        }
        $result = $this->postJsonTryingModels($path, $payload);
        $ok = $result['http_status'] >= 200 && $result['http_status'] < 300;
        if ($ok) AiSpendLedger::record((string)($result['model'] ?? $this->model), is_array($result['json'] ?? null) ? $result['json'] : null);
        $result['account_problem'] = AiAccountStatus::observe(
            $ok,
            (int)$result['http_status'],
            (string)($result['json']['error']['type'] ?? ''),
            (string)($result['error'] ?? ''),
            (string)($result['request_id'] ?? '')
        );
        return $result;
    }

    private function postJsonTryingModels(string $path, array $payload): array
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
            'opus' => ['claude-opus-4-8', 'claude-opus-4-7', 'claude-opus-4-6'],
            'haiku' => ['claude-haiku-4-5-20251001'],
            default => ['claude-sonnet-4-6', 'claude-sonnet-4-5-20250929'],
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

        $raw = AuditedProviderTransport::execute($ch, 'models', '', AiUsageAudit::feature());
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

        $raw = AuditedProviderTransport::execute($ch, 'messages', (string)$payload['model'], AiUsageAudit::feature(), true);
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
                $error = is_string($json['error']) ? $json['error'] : 'AI provider API error.';
            } else {
                $error = 'HTTP ' . $status . ' from AI provider API.';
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
