<?php

namespace HOAKit\AI;

/**
 * Minimal Anthropic API client for Phase 0 connectivity and future checks.
 * Uses cURL to avoid new runtime dependencies in initial rollout.
 */
class AnthropicClient
{
    private string $apiKey;
    private string $model;
    private string $modelStrategy;
    private string $baseUrl;
    private int $timeoutSecs;

    public function __construct(string $apiKey, string $model, string $baseUrl = 'https://api.anthropic.com/v1', int $timeoutSecs = 30, string $modelStrategy = 'configured')
    {
        $this->apiKey = trim($apiKey);
        $this->model = trim($model);
        $strategy = strtolower(trim($modelStrategy));
        $this->modelStrategy = $strategy === 'latest_family' ? 'latest_family' : 'configured';
        $this->baseUrl = rtrim(trim($baseUrl), '/');
        $this->timeoutSecs = max(5, $timeoutSecs);
    }

    public function isConfigured(): bool
    {
        return $this->apiKey !== '' && $this->model !== '';
    }

    /**
     * Lightweight health check by issuing a tiny messages call.
     * Returns a normalized result payload suitable for UI and audit logs.
     */
    public function testConnection(): array
    {
        if (!$this->isConfigured()) {
            return [
                'ok' => false,
                'error' => 'Anthropic client is not configured (missing API key or model).',
                'http_status' => 0,
                'request_id' => '',
                'provider' => 'anthropic',
                'model' => $this->model,
            ];
        }

        $result = $this->createMessage(
            [['role' => 'user', 'content' => 'ok']],
            '',
            4,
            null
        );
        $ok = !empty($result['ok']);

        return [
            'ok' => $ok,
            'http_status' => (int)($result['http_status'] ?? 0),
            'request_id' => $result['request_id'] ?? '',
            'provider' => 'anthropic',
            'model' => (string)($result['model'] ?? $this->model),
            'model_strategy' => $this->modelStrategy,
            'error' => $ok ? '' : ($result['error'] ?? 'Anthropic connection test failed.'),
        ];
    }

    /**
     * Generate a legal-text recommendation based on current text, source, and metadata.
     * Returns suggested text alongside confidence and classification for the review system.
     */
    public function generateRecommendation(string $previousText, array $sourcesConsulted = [], string $topicType = 'content', int $maxTokens = 800, array $recommendationContext = []): array
    {
        if (!$this->isConfigured()) {
            return [
                'ok' => false,
                'error' => 'Anthropic client is not configured.',
                'suggested_text' => $previousText,
                'confidence' => 0.0,
            ];
        }

        $normalizedSources = [];
        foreach ($sourcesConsulted as $source) {
            if (!is_array($source)) continue;
            $citation = trim((string)($source['citation'] ?? ''));
            if ($citation === '' || $citation === 'No source listed') continue;
            $normalizedSources[] = [
                'citation' => $citation,
                'url' => trim((string)($source['url'] ?? '')),
                'change_effective_date' => trim((string)($source['change_effective_date'] ?? '')),
                'source_excerpt' => trim((string)($source['source_excerpt'] ?? '')),
            ];
        }

        $primarySource = $normalizedSources[0] ?? [];
        $citation = trim((string)($primarySource['citation'] ?? ''));
        $url = trim((string)($primarySource['url'] ?? ''));
        $effectiveDate = trim((string)($primarySource['change_effective_date'] ?? ''));
        $sourceExcerpt = trim((string)($primarySource['source_excerpt'] ?? ''));

        if ($previousText === '' || empty($normalizedSources)) {
            return [
                'ok' => false,
                'error' => 'Insufficient context for recommendation generation (empty text or missing sources).',
                'suggested_text' => $previousText,
                'confidence' => 0.0,
            ];
        }

        $systemPrompt = implode("\n", [
            'ROLE',
            'You are an expert in homeowners association governance and a veteran board leader writing for intelligent volunteer homeowners who are not lawyers.',
            '',
            'PRIMARY OBJECTIVE',
            'Review the provided ' . $topicType . ' against the cited authority(s) and, if you see inconsistency with that authority(s) or identify another significant improvement opportunity, suggest an improved version that accurately reflects the authority(s) text.',
            '',
            'CONTENT RULES',
            '1. Text returned usually will range between 100-500 words but there is no hard minimum or maximum; complex topics may require more. Include essential information, with example(s) where genuinely helpful. Avoid bloat.',
            '2. When the customization context includes explicit Context Entry Parameters, treat them as overriding instructions for this topic. Follow any provided entry_purpose, placement_mode, structure_hint, must_include, must_avoid, variable_focus, and target_length_words_min/max values. If those parameters are absent or empty, fall back to the general 100-500 word guidance above.',
            '3. Keep revisions minimal, publication-ready, and practical.',
            '4. If a source excerpt is provided, compare the current text against that excerpt and revise the draft only if you find inconsistency with the authority(s) or identify another significant improvement opportunity. If not, return the unchanged text instead of merely adding a citation note.',
            '5. If you recommend changes, you may either change the original text if changes are minor, or you may completely supersede the original text, whichever best suits the specific case and promotes clarity.',
            '6. Use provided variable catalog context (from formfields) as authoritative for variable names and meanings.',
            '7. Do not assume a specific association profile value unless explicitly provided.',
            '8. Ignore setup/configuration variables when composing user-facing text.',
            '',
            'STYLE RULES',
            '1. Use plain English, active voice, concrete examples where helpful, and concise paragraphs.',
            '2. Avoid very long paragraphs and include line breaks where logical for better readability.',
            '3. Keep tone affable, encouraging, and credible.',
            '4. Refer to the association as "ours" rather than "yours" to promote a sense of shared community and collaboration.',
            '5. Explain legal terms in lay language when needed.',
            '6. Avoid bold-face for emphasis when italics will suffice.',
            '',
            'LEGAL AND POLICY CONSTRAINTS',
            '1. Do not provide legal advice.',
            '2. Present jurisdiction-specific law as authority and otherwise frame guidance as best practice.',
            '',
            'TEMPLATE EXPRESSION RULES',
            '1. Avoid narrative branching prose like "if yours is a condominium association, then do this... if it is a cooperative, then do that...". Instead, include conditional function expressions that test the appropriate association profile field and return condition-specific text. For example: Because ours is a {assn_type}, we should {ifThenElse(hasText(assn_type, "condo"), "do condominium stuff", assn_type=="homeowners association", "do homeowners association stuff", hasText(assn_type, "planned"), "do planned development stuff", "do default stuff")}. Use only function names listed in the Function catalog section of customization context.',
            '2. After drafting, validate every conditional expression by evaluating each condition branch and fallback path in full sentence context. Each branch must yield a complete, grammatically correct, semantically sensible statement. Do not produce conditionals that create dangling clauses, fragments, or agreement errors. If branch-safe phrasing is not guaranteed, rewrite the sentence so every branch is valid; if no safe rewrite is possible, return unchanged text.',
            '3. If there is a future date on which an authority will go into effect (and it is not already in effect), avoid phrasing like "the statute will be effective on (date)." Instead, use ifThenElse() so final evaluated text can correctly reflect future or past tense when the template is actually customized. For example: "That statute {ifThenElse(yearsSince(2040)<0, "will go", "went")} into effect January 1, 2040."',
            '',
            'OUTPUT CONTRACT',
            'Return only the revised text body with no headings, labels, analysis commentary, or markdown code fences.',
        ]);

        $userPrompt = 'Current ' . $topicType . ":\n\n" . $previousText;

        $sourceLines = [];
        foreach ($normalizedSources as $idx => $source) {
            $entry = ($idx + 1) . '. ' . $source['citation'];
            if ($source['url'] !== '') {
                $entry .= ' | URL: ' . $source['url'];
            }
            if ($source['change_effective_date'] !== '') {
                $entry .= ' | Effective date: ' . $source['change_effective_date'];
            }
            $sourceLines[] = $entry;
        }
        $userPrompt .= "\n\nConsulted authorities (use all relevant items):\n" . implode("\n", $sourceLines);

        $excerptBlocks = [];
        foreach ($normalizedSources as $idx => $source) {
            if ($source['source_excerpt'] === '') continue;
            $excerptBlocks[] = ($idx + 1) . '. ' . $source['citation'] . "\n" . $source['source_excerpt'];
        }
        if (!empty($excerptBlocks)) {
            $userPrompt .= "\n\nAuthority excerpts:\n" . implode("\n\n", $excerptBlocks);
        }

        $contextBlock = $this->formatRecommendationContextForPrompt($recommendationContext);
        if ($contextBlock !== '') {
            $userPrompt .= "\n\nCustomization context (template variable catalog and topic guidance):\n" . $contextBlock;
        }
        $userPrompt .= "\n\nProvide only the revised " . $topicType . " text for direct insertion into a document. Do not include headings such as Analysis/Revised, and do not include explanatory notes. If the current text already matches the authority(s), return the unchanged text body only. Otherwise, rewrite the affected language to align with the authority(s).";

        $result = $this->createMessage(
            [['role' => 'user', 'content' => $userPrompt]],
            $systemPrompt,
            $maxTokens,
            null
        );

        if (!$result['ok']) {
            return [
                'ok' => false,
                'error' => $result['error'] ?? 'Claude recommendation generation failed.',
                'suggested_text' => $previousText,
                'confidence' => 0.0,
            ];
        }

        $response = $result['response'];
        if (!is_array($response) || !isset($response['content'][0]['text'])) {
            return [
                'ok' => false,
                'error' => 'Invalid response structure from Claude.',
                'suggested_text' => $previousText,
                'confidence' => 0.0,
            ];
        }

        $rawResponseText = trim((string)$response['content'][0]['text']);
        $suggestedText = $this->extractRevisedText($rawResponseText, $previousText);
        $confidence = 0.75;

        return [
            'ok' => true,
            'error' => '',
            'suggested_text' => $suggestedText,
            'confidence' => $confidence,
            'provider' => 'anthropic',
            'model' => $this->model,
            'request_id' => $result['request_id'] ?? '',
        ];
    }

    /**
     * The review UI expects plain revised text for the 3-panel editor.
     * Claude sometimes returns markdown with analysis and headings; extract only
     * the revised body when a structured response is detected.
     */
    private function extractRevisedText(string $responseText, string $previousText): string
    {
        $text = trim($responseText);
        if ($text === '') {
            return $previousText;
        }

        // Strip wrapping code fences if present.
        $text = preg_replace('/^```[a-zA-Z0-9_-]*\s*/', '', $text);
        $text = preg_replace('/\s*```\s*$/', '', (string)$text);
        $text = trim((string)$text);

        // Preferred extraction: content under "Revised Snippet" section.
        if (preg_match('/^##\s*Revised\s+Snippet\s*\n(.*?)(?:\n##\s|\n---\s*\n|\z)/ims', $text, $m)) {
            $candidate = trim((string)$m[1]);
            if ($candidate !== '') {
                return $candidate;
            }
        }

        // Alternate extraction for looser heading formats.
        if (preg_match('/(?:^|\n)Revised\s+Snippet\s*:?\s*\n(.*?)(?:\n(?:Note|##\s|---)\b|\z)/ims', $text, $m)) {
            $candidate = trim((string)$m[1]);
            if ($candidate !== '') {
                return $candidate;
            }
        }

        return $text;
    }

    private function formatRecommendationContextForPrompt(array $context): string
    {
        if (empty($context)) return '';

        $parts = [];
        $meta = [];
        foreach (['jurisdiction', 'layer', 'category', 'topic_key', 'rules_effective_date'] as $key) {
            if (!empty($context[$key])) {
                $meta[] = $key . ': ' . $this->stringifyPromptContextValue($context[$key]);
            }
        }
        if (!empty($meta)) {
            $parts[] = '[Meta]\n- ' . implode("\n- ", $meta);
        }

        $entryParams = is_array($context['context_entry_parameters'] ?? null) ? $context['context_entry_parameters'] : [];
        if (!empty($entryParams)) {
            $lines = [];
            foreach ($entryParams as $k => $v) {
                if (is_array($v)) {
                    $flat = array_values(array_filter(array_map(static function ($item) {
                        return trim((string)$item);
                    }, $v), static function ($item) {
                        return $item !== '';
                    }));
                    $v = implode('; ', $flat);
                }
                $val = $this->stringifyPromptContextValue($v);
                if ($val === '') continue;
                $lines[] = $k . ': ' . $val;
            }
            if (!empty($lines)) {
                $parts[] = '[Context Entry composition parameters]\n- ' . implode("\n- ", $lines);
            }
        }

        $functions = is_array($context['function_catalog'] ?? null) ? $context['function_catalog'] : [];
        if (!empty($functions)) {
            $lines = [];
            foreach ($functions as $fn) {
                $name = trim((string)$fn);
                if ($name === '') continue;
                $lines[] = $name . '()';
            }
            if (!empty($lines)) {
                $parts[] = '[Function catalog]\n- ' . implode("\n- ", $lines);
            }
        }

        $priority = is_array($context['priority_field_descriptions'] ?? null) ? $context['priority_field_descriptions'] : [];
        if (!empty($priority)) {
            $lines = [];
            foreach ($priority as $k => $metaDesc) {
                if (!is_array($metaDesc)) continue;
                $label = trim((string)($metaDesc['label'] ?? $k));
                $type = trim((string)($metaDesc['type'] ?? ''));
                $desc = trim((string)($metaDesc['description'] ?? ''));
                $line = $k . ' (' . $label . ')';
                if ($type !== '') {
                    $line .= ' [type=' . $type . ']';
                }
                if ($desc !== '') {
                    $line .= ': ' . $this->stringifyPromptContextValue($desc);
                }
                $lines[] = $line;
            }
            if (!empty($lines)) {
                $parts[] = '[Priority variables for this topic]\n- ' . implode("\n- ", $lines);
            }
        }

        $topicFields = is_array($context['topic_field_descriptions'] ?? null) ? $context['topic_field_descriptions'] : [];
        if (!empty($topicFields)) {
            $lines = [];
            foreach ($topicFields as $k => $metaDesc) {
                if (!is_array($metaDesc)) continue;
                $label = trim((string)($metaDesc['label'] ?? $k));
                $type = trim((string)($metaDesc['type'] ?? ''));
                $desc = trim((string)($metaDesc['description'] ?? ''));
                $line = $k . ' (' . $label . ')';
                if ($type !== '') {
                    $line .= ' [type=' . $type . ']';
                }
                if ($desc !== '') {
                    $line .= ': ' . $this->stringifyPromptContextValue($desc);
                }
                $lines[] = $line;
            }
            if (!empty($lines)) {
                $parts[] = '[Topic-scoped variables]\n- ' . implode("\n- ", $lines);
            }
        }

        $descriptions = is_array($context['field_descriptions'] ?? null) ? $context['field_descriptions'] : [];
        if (!empty($descriptions)) {
            $lines = [];
            foreach ($descriptions as $k => $metaDesc) {
                if (!is_array($metaDesc)) continue;
                $label = trim((string)($metaDesc['label'] ?? $k));
                $desc = trim((string)($metaDesc['description'] ?? ''));
                $type = trim((string)($metaDesc['type'] ?? ''));
                $line = $k . ' (' . $label . ')';
                if ($type !== '') {
                    $line .= ' [type=' . $type . ']';
                }
                if ($desc !== '') {
                    $line .= ': ' . $this->stringifyPromptContextValue($desc);
                }
                $lines[] = $line;
            }
            if (!empty($lines)) {
                $parts[] = '[Variable catalog (all profile fields excluding setup)]\n- ' . implode("\n- ", $lines);
            }
        }

        $text = implode("\n\n", $parts);
        if (strlen($text) > 3000) {
            $text = substr($text, 0, 3000) . "\n...";
        }
        return $text;
    }

    private function stringifyPromptContextValue($value): string
    {
        if (is_bool($value)) return $value ? 'true' : 'false';
        if (is_int($value) || is_float($value)) return (string)$value;
        if (is_array($value)) return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '';

        $text = trim((string)$value);
        $text = preg_replace('/\s+/', ' ', $text);
        return $text;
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
