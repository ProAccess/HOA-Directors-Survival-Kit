<?php

namespace HOAKit;

/**
 * GovdocModifiedService
 *
 * Manages user-specific, governing-document-customized jurisdiction entries.
 * Per-topic .md files are extracted once and cached in the association's
 * Govdoc_Modified/ folder, then used by contextTopic() as the highest-priority tier.
 *
 * Storage: userfiles/[assn_id]/Govdoc_Modified/[topic/subtopic].md
 * Metadata: userfiles/[assn_id]/Govdoc_Modified/extraction_metadata.json
 */
class GovdocModifiedService
{
    const MODIFIED_DIR  = 'Govdoc_Modified';
    const METADATA_FILE = 'extraction_metadata.json';
    const CALIBRATION_FILE = 'extraction_calibration.json';

    private const CALIBRATION_SAMPLE_LIMIT = 60;
    private const CALIBRATION_MIN_SAMPLES = 5;

    private string $assnId;
    private string $assnRoot;
    private string $modifiedDir;
    private string $govdocsDir;

    public function __construct(string $assnId, string $assnRoot)
    {
        $this->assnId      = $assnId;
        $this->assnRoot    = rtrim($assnRoot, '/') . '/';
        $this->modifiedDir = $this->assnRoot . self::MODIFIED_DIR . '/';
        $this->govdocsDir  = $this->assnRoot . 'governing_docs/';
    }

    // -------------------------------------------------------------------------
    // Fingerprinting & invalidation
    // -------------------------------------------------------------------------

    public function computeGovdocFingerprints(): array
    {
        $fingerprints = [];
        if (!is_dir($this->govdocsDir)) {
            return $fingerprints;
        }
        foreach (new \DirectoryIterator($this->govdocsDir) as $entry) {
            if ($entry->isDot() || !$entry->isFile()) {
                continue;
            }
            $filename = $entry->getFilename();
            $ext = strtolower((string)pathinfo($filename, PATHINFO_EXTENSION));
            if (!in_array($ext, ['pdf', 'docx', 'doc', 'rtf', 'txt'], true)) {
                continue;
            }
            $hash = hash_file('sha256', $entry->getPathname());
            if ($hash !== false) {
                $fingerprints[$filename] = $hash;
            }
        }
        ksort($fingerprints);
        return $fingerprints;
    }

    public function needsInvalidation(): bool
    {
        $metadata = $this->loadMetadata();
        if (empty($metadata['govdoc_fingerprints'])) {
            return false;
        }
        return (array)($metadata['govdoc_fingerprints']) !== $this->computeGovdocFingerprints();
    }

    public function invalidate(): void
    {
        if (!is_dir($this->modifiedDir)) {
            return;
        }
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->modifiedDir, \RecursiveDirectoryIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $path) {
            if ($path->isFile() && $path->getFilename() !== self::METADATA_FILE) {
                @unlink($path->getPathname());
            } elseif ($path->isDir()) {
                @rmdir($path->getPathname());
            }
        }
        $this->saveMetadata([
            'assn_id'             => $this->assnId,
            'invalidated_at'      => date('c'),
            'govdoc_fingerprints' => $this->computeGovdocFingerprints(),
            'extracted_topics'    => [],
            'conflicts'           => [],
        ]);
    }

    // -------------------------------------------------------------------------
    // Topic management
    // -------------------------------------------------------------------------

    public function topicsNeedingExtraction(array $topicKeys): array
    {
        $metadata        = $this->loadMetadata();
        $extractedTopics = array_flip((array)($metadata['extracted_topics'] ?? []));
        $needing         = [];
        foreach ($topicKeys as $topicKey) {
            if (!isset($extractedTopics[$topicKey])) {
                $needing[] = $topicKey;
                continue;
            }
            $path = $this->getTopicFilePath($topicKey);
            if ($path === null || !is_file($path)) {
                $needing[] = $topicKey;
            }
        }
        return $needing;
    }

    public function getTopicContent(string $topicKey): ?string
    {
        $path = $this->getTopicFilePath($topicKey);
        if ($path === null || !is_file($path)) {
            return null;
        }
        $content = @file_get_contents($path);
        return ($content !== false && trim($content) !== '') ? $content : null;
    }

    public function getAllConflicts(): array
    {
        return (array)(($this->loadMetadata())['conflicts'] ?? []);
    }

    // -------------------------------------------------------------------------
    // Extraction
    // -------------------------------------------------------------------------

    public function extractAndSaveTopic(
        string $topicKey,
        string $jurisdictionKey,
        string $baseContent,
        array  $govdocTexts
    ): array {
        if (empty($govdocTexts)) {
            return ['success' => false, 'error' => 'No governing document text available', 'content' => $baseContent, 'conflicts' => []];
        }

        // Call AI extraction
        $aiResult = $this->callExtractionAI($topicKey, $jurisdictionKey, $baseContent, $govdocTexts);
        if (!$aiResult['success']) {
            return $aiResult;
        }

        $rawContent   = (string)($aiResult['raw_content'] ?? $aiResult['content'] ?? '');
        $finalContent = (string)($aiResult['content'] ?? '');
        if ($rawContent === '') {
            $rawContent = $finalContent;
        }

        if ($this->shouldSaveGovdocAnalysis()) {
            $this->saveTopicAnalysisFile($topicKey, $rawContent);
        }

        $conflicts = is_array($aiResult['conflicts'] ?? null)
            ? (array)$aiResult['conflicts']
            : [];

        // Deterministic guardrails for known conflict patterns so we don't
        // rely entirely on the model to surface them.
        $knownConflicts = $this->detectKnownConflictPatterns($govdocTexts, $jurisdictionKey);
        if (!empty($knownConflicts)) {
            foreach ($knownConflicts as $knownConflict) {
                $conflicts[] = $knownConflict;
            }
        }

        if (!empty($conflicts)) {
            $this->recordTopicConflicts($topicKey, $conflicts);
        }

        $cleanContent = $this->stripAuthorityUpdateNotes($this->stripConflictBlock($finalContent));
        $cleanBaseContent = $this->stripAuthorityUpdateNotes($this->stripConflictBlock($baseContent));

        // Determine if AI actually modified the content (not just returned base content)
        $aiModified = ($cleanContent !== $cleanBaseContent);

        // Only save if AI found actual modifications
        if ($aiModified) {
            $this->saveTopicFile($topicKey, $cleanContent);
            $this->markTopicExtracted($topicKey, $conflicts);
        }

        $clean = $this->sanitizeTopicKey($topicKey);
        if ($clean !== '' && is_file($this->modifiedDir . $clean . '.failure.txt')) {
            @unlink($this->modifiedDir . $clean . '.failure.txt');
        }

        return [
            'success'      => true,
            'content'      => $cleanContent,
            'conflicts'    => $conflicts,
            'raw_content'  => $rawContent,
            'ai_modified'  => $aiModified,  // Key flag: only topics with modifications get cached
        ];
    }

    public function loadGovdocTexts(): array
    {
        $texts = [];
        if (!is_dir($this->govdocsDir)) {
            return $texts;
        }
        foreach (new \DirectoryIterator($this->govdocsDir) as $entry) {
            if ($entry->isDot() || !$entry->isFile()) {
                continue;
            }
            $filename = $entry->getFilename();
            $ext = strtolower((string)pathinfo($filename, PATHINFO_EXTENSION));
            if (!in_array($ext, ['pdf', 'docx', 'doc', 'rtf', 'txt'], true)) {
                continue;
            }
            $baseName    = pathinfo($filename, PATHINFO_FILENAME);
            $sidecarPath = $this->govdocsDir . $baseName . '.analysis.json';
            if (!is_file($sidecarPath)) {
                continue;
            }
            $decoded = json_decode((string)@file_get_contents($sidecarPath), true);
            if (!is_array($decoded)) {
                continue;
            }
            $parts = [];
            foreach ((array)($decoded['chunks'] ?? []) as $chunk) {
                $chunkText = trim((string)($chunk['text'] ?? ''));
                if ($chunkText !== '') {
                    $parts[] = $chunkText;
                }
            }
            $text = implode("\n\n", $parts);
            if (trim($text) !== '') {
                $texts[] = [
                    'name' => $filename,
                    'text' => mb_substr($text, 0, 80000),
                ];
            }
        }
        return $texts;
    }

    // -------------------------------------------------------------------------
    // Metadata
    // -------------------------------------------------------------------------

    public function loadMetadata(): array
    {
        $metaPath = $this->modifiedDir . self::METADATA_FILE;
        if (!is_file($metaPath)) {
            return [];
        }
        $decoded = json_decode((string)@file_get_contents($metaPath), true);
        return is_array($decoded) ? $decoded : [];
    }

    public function saveMetadata(array $metadata): void
    {
        if (!is_dir($this->modifiedDir)) {
            @mkdir($this->modifiedDir, 0777, true);
        }
        @file_put_contents(
            $this->modifiedDir . self::METADATA_FILE,
            json_encode($metadata, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        );
    }

    // -------------------------------------------------------------------------
    // Private helpers
    // -------------------------------------------------------------------------

    private function getTopicFilePath(string $topicKey): ?string
    {
        $clean = $this->sanitizeTopicKey($topicKey);
        if ($clean === '') {
            return null;
        }
        return $this->modifiedDir . $clean . '.md';
    }

    private function getTopicAnalysisFilePath(string $topicKey): ?string
    {
        $clean = $this->sanitizeTopicKey($topicKey);
        if ($clean === '') {
            return null;
        }
        return $this->modifiedDir . $clean . '.analysis.txt';
    }

    private function saveTopicFile(string $topicKey, string $content): void
    {
        $path = $this->getTopicFilePath($topicKey);
        if ($path === null) {
            return;
        }
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0777, true);
        }
        @file_put_contents($path, $content);
    }

    private function saveTopicAnalysisFile(string $topicKey, string $content): void
    {
        $path = $this->getTopicAnalysisFilePath($topicKey);
        if ($path === null) {
            return;
        }
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0777, true);
        }
        @file_put_contents($path, $content);
    }

    private function shouldSaveGovdocAnalysis(): bool
    {
        return !empty($GLOBALS['save_govdoc_analysis']);
    }

    private function markTopicExtracted(string $topicKey, array $conflicts): void
    {
        $metadata = $this->loadMetadata();
        if (empty($metadata)) {
            $metadata = [
                'assn_id'             => $this->assnId,
                'govdoc_fingerprints' => $this->computeGovdocFingerprints(),
                'extracted_topics'    => [],
                'conflicts'           => [],
            ];
        }
        $extracted = (array)($metadata['extracted_topics'] ?? []);
        if (!in_array($topicKey, $extracted, true)) {
            $extracted[] = $topicKey;
        }
        $metadata['extracted_topics'] = $extracted;
        $metadata['last_extraction']  = date('c');
        if (!empty($conflicts)) {
            $metadata['conflicts'][$topicKey] = $conflicts;
        }
        $this->saveMetadata($metadata);
    }

    private function recordTopicConflicts(string $topicKey, array $conflicts): void
    {
        if (empty($conflicts)) {
            return;
        }

        $metadata = $this->loadMetadata();
        if (empty($metadata)) {
            $metadata = [
                'assn_id'             => $this->assnId,
                'govdoc_fingerprints' => $this->computeGovdocFingerprints(),
                'extracted_topics'    => [],
                'conflicts'           => [],
            ];
        }

        $existing = (array)($metadata['conflicts'][$topicKey] ?? []);
        foreach ($conflicts as $c) {
            if (!is_array($c) || empty($c)) {
                continue;
            }
            $existing[] = $c;
        }

        // Deduplicate by source+text+reason signature.
        $dedup = [];
        foreach ($existing as $item) {
            $src = (string)($item['source'] ?? '');
            $txt = (string)($item['text'] ?? '');
            $rsn = (string)($item['reason'] ?? '');
            $sig = md5($src . '|' . $txt . '|' . $rsn);
            $dedup[$sig] = $item;
        }

        $metadata['conflicts'][$topicKey] = array_values($dedup);
        $metadata['last_extraction'] = date('c');
        $this->saveMetadata($metadata);
    }

    private function callExtractionAI(
        string $topicKey,
        string $jurisdictionKey,
        string $baseContent,
        array  $govdocTexts
    ): array {
        if (!function_exists('makeConfiguredAiClient')) {
            return ['success' => false, 'error' => 'AI client factory not available', 'content' => $baseContent, 'conflicts' => []];
        }
        try {
            $client = $this->makeExtractionAiClient();
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => $e->getMessage(), 'content' => $baseContent, 'conflicts' => []];
        }
        if (!method_exists($client, 'isConfigured') || !$client->isConfigured()) {
            return ['success' => false, 'error' => 'AI client not configured', 'content' => $baseContent, 'conflicts' => []];
        }

        $govdocBlock = $this->buildFocusedGovdocBlock($topicKey, $govdocTexts, 24000);

        $system = implode("\n", [
            'You are customizing a short discussion on a very specific subtopic that will appear within a topic for a specific HOA, based on their uploaded CC&Rs and Bylaws.',
            'Your output will be consumed by an automated JSON parser. Return strict JSON only.',
            '',
            'RULES:',
            '1) Preserve ALL statute content from the original subtopic discussion.',
            '2) Scope discipline: use the topic key as a hard boundary. Include only material that logically belongs to that exact subtopic.',
            '3) Exclude tangential material that belongs under another subtopic, even if nearby in the same governing-document section.',
            '4) Integrate only governing-document provisions that are both in-scope and consistent with statute.',
            '5) Omit any temporary or expired provisions (for example sunset clauses or temporary amendments).',
            '6) Omit any governing-document provision that conflicts with current statute.',
            '7) Every governing-document addition must include a citation in the entry text (for example "CC&Rs Article 5, Section 5"). Do not invent citations or locators.',
            '8) STATUS RULE: set status="modified" only if at least one in-scope, statute-consistent governing-document provision is actually integrated into entry.',
            '9) Otherwise set status="unchanged" and return the original subtopic discussion text unchanged (except harmless whitespace normalization).',
            '10) If in-scope conflicts exist, include them in conflicts even when omitted from entry. If none exist, return conflicts as [].',
            '11) Include only in-scope conflicts in conflicts. Do not report out-of-scope conflicts.',
            '12) For each conflict object, use source + brief quote + reason. Keep the quote under 25 words and the reason under 40 words, concrete and statute-based.',
            '13) Match the voice/style of the original discussion. Keep concise, readable paragraphs. Prefer italics over bold for emphasis.',
            '14) Length control: keep entry close to base length; do not exceed about 115% of base length.',
            '15) Do not add headings, preamble, process narration, or analysis text.',
            '16) Do not speculate with conditional phrasing about document location (for example "If this rule exists in the CC&Rs, then...").',
            '17) If relevance is uncertain or weak, prefer unchanged rather than speculative additions.',
            '18) Output only publication-ready entry text in the entry field.',
            '',
            'RESPONSE FORMAT (STRICT JSON, NO MARKDOWN FENCES, NO EXTRA TEXT):',
            '{',
            '  "status": "modified" | "unchanged",',
            '  "entry": "full rewritten or unchanged subtopic discussion text",',
            '  "conflicts": [',
            '    {"source": "citation", "text": "brief quote", "reason": "why conflict"}',
            '  ]',
            '}',
            'Contract constraints: include only these top-level keys (status, entry, conflicts). conflicts must always be an array (use [] when none). Use valid JSON with double quotes and no trailing commas. Do not return null for entry or conflicts.',
            '',
            'VALID JSON EXAMPLE (UNCHANGED):',
            '{"status":"unchanged","entry":"<base text unchanged>","conflicts":[]}',
            '',
            'VALID JSON EXAMPLE (MODIFIED WITH CONFLICT):',
            '{"status":"modified","entry":"... integrated HOA language ... (CC&Rs Article 5, Section 5).","conflicts":[{"source":"CC&Rs Article 8, Section 2","text":"brief conflicting quote","reason":"Conflicts with current statute for this in-scope topic."}]}',
            '',
            'EXAMPLE OF SCOPE DISCIPLINE:',
            '- If TOPIC is "disclosure/assessment_disclosure" (meaning "disclosure" is the topic and "assessment_disclosure" is the subtopic), include only ASSESSMENT disclosure-related material (e.g., collection policy, lien language, delinquency notice references).',
            '- For that topic, you would exclude discussion related to architectural review and approval, which may appear nearby in the CC&Rs and Bylaws since architectural review rules are required to be disclosed in certain annual disclosures; those would belong under architectural/rules topics or a broader disclosure subtopic (e.g., disclosure/required_disclosures) if such a topic exists.',
            '',
            'EXAMPLE OF REQUIRED IN-SCOPE CONFLICT REPORTING:',
            '- If TOPIC is "disclosure/assessment_disclosure" and governing documents cite repealed Civil Code for assessment-lien recordation, this IS in-scope and MUST be listed in the conflicts array, because it directly affects assessment collection/lien disclosure accuracy.',
            '- Keep that conflict in the conflicts array even though you omit the outdated citation from the final rewritten entry text.',
        ]);

        $user = "TOPIC: {$topicKey} (Jurisdiction: {$jurisdictionKey})\n\n"
            . "---\n\nJURISDICTION CONTEXT ENTRY (base — preserve this):\n\n"
            . $baseContent
            . "\n\n---\n\nGOVERNING DOCUMENTS:\n\n"
            . $govdocBlock;

        try {
            $initialMaxTokens = $this->extractionMaxTokens($baseContent);
            $attemptStart = microtime(true);
            $result = $client->createMessage(
                [['role' => 'user', 'content' => $user]],
                $system,
                $initialMaxTokens,
                null
            );
            $this->recordAttempt($topicKey, 1, $baseContent, $result, $attemptStart);
            if (empty($result['ok']) || !is_array($result['response'] ?? null)) {
                $error = (string)($result['error'] ?? 'AI request failed');

                // One retry on timeout with smaller context and lower output budget.
                if ($this->isTimeoutLikeError($error)) {
                    $retryUser = "TOPIC: {$topicKey} (Jurisdiction: {$jurisdictionKey})\n\n"
                        . "---\n\nJURISDICTION CONTEXT ENTRY (base — preserve this):\n\n"
                        . $baseContent
                        . "\n\n---\n\nGOVERNING DOCUMENTS (compact context):\n\n"
                        . $this->buildFocusedGovdocBlock($topicKey, $govdocTexts, 12000);

                    // Compact the input and widen the deadline; a short budget truncates the entry.
                    $retryStart = microtime(true);
                    $retry = $this->makeRetryClient($client, 2)->createMessage(
                        [['role' => 'user', 'content' => $retryUser]],
                        $system,
                        $this->extractionMaxTokens($baseContent),
                        null
                    );
                    $this->recordAttempt($topicKey, 2, $baseContent, $retry, $retryStart);

                    if (!empty($retry['ok']) && is_array($retry['response'] ?? null)) {
                        $retryRaw = $this->extractTextFromAiResponse($retry['response']);
                        if ($retryRaw !== '') {
                            $parsedRetry = $this->parseExtractionJsonResponse($retryRaw, $baseContent);
                            if (!empty($parsedRetry['ok'])) {
                                return [
                                    'success' => true,
                                    'content' => (string)$parsedRetry['content'],
                                    'raw_content' => $retryRaw,
                                    'conflicts' => (array)($parsedRetry['conflicts'] ?? []),
                                    'status' => (string)($parsedRetry['status'] ?? 'unchanged'),
                                ];
                            }
                            $error = (string)($parsedRetry['error'] ?? 'Invalid AI JSON response after retry');
                            return [
                                'success' => false,
                                'error' => $error,
                                'content' => $baseContent,
                                'conflicts' => [],
                                'raw_excerpt' => $this->buildErrorRawExcerpt($retryRaw),
                            ];
                        }
                        if ($error === '') {
                            $error = 'Empty AI response after retry';
                        }
                    } else {
                        $error = (string)($retry['error'] ?? $error);
                    }
                }

                if ($this->isTimeoutLikeError($error)) {
                    $probe = $this->probeAiProviderAvailability();
                    if (!empty($probe['ok'])) {
                        $error .= ' | AI probe: provider reachable; likely transient latency/queueing.';
                    } else {
                        $error .= ' | AI probe: ' . (string)($probe['reason'] ?? 'provider unavailable');
                    }
                }
                return ['success' => false, 'error' => $error, 'content' => $baseContent, 'conflicts' => []];
            }
            $raw = $this->extractTextFromAiResponse((array)$result['response']);
            if ($raw === '') {
                // One retry on empty response with compact context.
                $retryUser = "TOPIC: {$topicKey} (Jurisdiction: {$jurisdictionKey})\n\n"
                    . "---\n\nJURISDICTION CONTEXT ENTRY (base — preserve this):\n\n"
                    . $baseContent
                    . "\n\n---\n\nGOVERNING DOCUMENTS (compact context):\n\n"
                    . $this->buildFocusedGovdocBlock($topicKey, $govdocTexts, 12000);

                $emptyRetryStart = microtime(true);
                $retry = $this->makeRetryClient($client, 2)->createMessage(
                    [['role' => 'user', 'content' => $retryUser]],
                    $system,
                    $this->extractionMaxTokens($baseContent, 1.35),
                    null
                );
                $this->recordAttempt($topicKey, 2, $baseContent, $retry, $emptyRetryStart);
                if (!empty($retry['ok']) && is_array($retry['response'] ?? null)) {
                    $retryRaw = $this->extractTextFromAiResponse($retry['response']);
                    if ($retryRaw !== '') {
                        $parsedRetry = $this->parseExtractionJsonResponse($retryRaw, $baseContent);
                        if (!empty($parsedRetry['ok'])) {
                            return [
                                'success' => true,
                                'content' => (string)$parsedRetry['content'],
                                'raw_content' => $retryRaw,
                                'conflicts' => (array)($parsedRetry['conflicts'] ?? []),
                                'status' => (string)($parsedRetry['status'] ?? 'unchanged'),
                            ];
                        }
                        return [
                            'success' => false,
                            'error' => $this->recordExtractionFailure(
                                $topicKey,
                                $retryRaw,
                                $retry['response'] ?? null,
                                $this->extractionMaxTokens($baseContent, 1.35),
                                (string)($parsedRetry['error'] ?? 'Invalid AI JSON response')
                            ),
                            'content' => $baseContent,
                            'conflicts' => [],
                            'raw_excerpt' => $this->buildErrorRawExcerpt($retryRaw),
                        ];
                    }
                }
                return ['success' => false, 'error' => 'Empty AI response', 'content' => $baseContent, 'conflicts' => []];
            }
            $parsed = $this->parseExtractionJsonResponse($raw, $baseContent);
            if (empty($parsed['ok'])) {
                // Retry once with compact context if parsing fails.
                $retryUser = "TOPIC: {$topicKey} (Jurisdiction: {$jurisdictionKey})\n\n"
                    . "---\n\nJURISDICTION CONTEXT ENTRY (base — preserve this):\n\n"
                    . $baseContent
                    . "\n\n---\n\nGOVERNING DOCUMENTS (compact context):\n\n"
                    . $this->buildFocusedGovdocBlock($topicKey, $govdocTexts, 12000);

                // A confirmed truncation needs materially more room; an unused cap costs nothing.
                $retryMaxTokens = $this->aiResponseWasTruncated((array)($result['response'] ?? []))
                    ? $this->extractionMaxTokens($baseContent, 2.5)
                    : $this->extractionMaxTokens($baseContent);

                $parseRetryStart = microtime(true);
                $retry = $this->makeRetryClient($client, 2)->createMessage(
                    [['role' => 'user', 'content' => $retryUser]],
                    $system,
                    $retryMaxTokens,
                    null
                );
                $this->recordAttempt($topicKey, 2, $baseContent, $retry, $parseRetryStart);

                if (!empty($retry['ok']) && is_array($retry['response'] ?? null)) {
                    $retryRaw = $this->extractTextFromAiResponse($retry['response']);
                    if ($retryRaw !== '') {
                        $parsedRetry = $this->parseExtractionJsonResponse($retryRaw, $baseContent);
                        if (!empty($parsedRetry['ok'])) {
                            return [
                                'success' => true,
                                'content' => (string)$parsedRetry['content'],
                                'raw_content' => $retryRaw,
                                'conflicts' => (array)($parsedRetry['conflicts'] ?? []),
                                'status' => (string)($parsedRetry['status'] ?? 'unchanged'),
                            ];
                        }

                        $nonJsonFallback = $this->fallbackIfNonJsonProse($retryRaw, $baseContent);
                        if ($nonJsonFallback !== null && $this->describeIncompleteExtraction($nonJsonFallback, $baseContent) === '') {
                            return [
                                'success' => true,
                                'content' => $nonJsonFallback,
                                'raw_content' => $retryRaw,
                                'conflicts' => [],
                                'status' => 'unchanged',
                            ];
                        }

                        return [
                            'success' => false,
                            'error' => $this->recordExtractionFailure(
                                $topicKey,
                                $retryRaw,
                                $retry['response'] ?? null,
                                $retryMaxTokens,
                                (string)($parsedRetry['error'] ?? 'Invalid AI JSON response')
                            ),
                            'content' => $baseContent,
                            'conflicts' => [],
                            'raw_excerpt' => $this->buildErrorRawExcerpt($retryRaw),
                        ];
                    }
                }

                $nonJsonFallback = $this->fallbackIfNonJsonProse($raw, $baseContent);
                if ($nonJsonFallback !== null && $this->describeIncompleteExtraction($nonJsonFallback, $baseContent) === '') {
                    return [
                        'success' => true,
                        'content' => $nonJsonFallback,
                        'raw_content' => $raw,
                        'conflicts' => [],
                        'status' => 'unchanged',
                    ];
                }

                return [
                    'success' => false,
                    'error' => $this->recordExtractionFailure(
                        $topicKey,
                        $raw,
                        $result['response'] ?? null,
                        $initialMaxTokens,
                        (string)($parsed['error'] ?? 'Invalid AI JSON response')
                    ),
                    'content' => $baseContent,
                    'conflicts' => [],
                    'raw_excerpt' => $this->buildErrorRawExcerpt($raw),
                ];
            }

            return [
                'success' => true,
                'content' => (string)$parsed['content'],
                'raw_content' => $raw,
                'conflicts' => (array)($parsed['conflicts'] ?? []),
                'status' => (string)($parsed['status'] ?? 'unchanged'),
            ];
        } catch (\Throwable $e) {
            error_log('GovdocModifiedService extraction failed: ' . $e->getMessage());
            $error = (string)$e->getMessage();
            if ($this->isTimeoutLikeError($error)) {
                $probe = $this->probeAiProviderAvailability();
                if (!empty($probe['ok'])) {
                    $error .= ' | AI probe: provider reachable; likely transient latency/queueing.';
                } else {
                    $error .= ' | AI probe: ' . (string)($probe['reason'] ?? 'provider unavailable');
                }
            }
            return ['success' => false, 'error' => $error, 'content' => $baseContent, 'conflicts' => []];
        }
    }

    private function makeExtractionAiClient(int $timeoutSecs = 0)
    {
        if (!function_exists('getConfiguredAiProvider') || !function_exists('getConfiguredAiProviderConfig')) {
            return \makeConfiguredAiClient();
        }

        $provider = (string)getConfiguredAiProvider();
        $cfg = getConfiguredAiProviderConfig($provider);
        if (!is_array($cfg)) {
            return \makeConfiguredAiClient();
        }

        $configuredModel = trim((string)($cfg['model'] ?? getenv('AI_MODEL') ?: 'claude-sonnet-4-6'));
        if ($configuredModel === '') {
            $configuredModel = 'claude-sonnet-4-6';
        }

        // Extraction-specific model precedence:
        // 1) AI_EXTRACTION_MODEL (explicit override for govdoc extraction)
        // 2) AI_LEGAL_MODEL      (reuse legal-specialist model when extraction override is unset)
        // 3) Provider-configured model
        $extractionModel = trim((string)(getenv('AI_EXTRACTION_MODEL') ?: ''));
        if ($extractionModel === '') {
            $extractionModel = trim((string)(getenv('AI_LEGAL_MODEL') ?: ''));
        }
        if ($extractionModel !== '') {
            $configuredModel = $extractionModel;
        }

        // Ensure extraction timeout is explicitly elevated for this pathway.
        $timeoutOverride = $timeoutSecs > 0
            ? $timeoutSecs
            : (int)(getenv('AI_EXTRACTION_TIMEOUT_SECS') ?: 60);
        $cfg['timeout_secs'] = max((int)($cfg['timeout_secs'] ?? 30), max(30, $timeoutOverride));

        try {
            return \HOAKit\AI\AiClientFactory::makeFromConfig(
                $provider,
                $cfg,
                $configuredModel,
                (string)(getenv('AI_MODEL_STRATEGY') ?: 'configured')
            );
        } catch (\Throwable $e) {
            // Fallback for resilience if provider-specific wiring fails.
            $fallback = \makeConfiguredAiClient();
            return $this->buildExtractionTimeoutClient($fallback);
        }
    }

    private function parseExtractionJsonResponse(string $raw, string $baseContent): array
    {
        $text = trim($raw);
        if ($text === '') {
            return ['ok' => false, 'error' => 'Empty AI response'];
        }

        // Strip optional markdown fences before JSON decoding.
        $text = preg_replace('/^```[a-zA-Z0-9_-]*\s*/', '', $text);
        $text = preg_replace('/\s*```\s*$/', '', (string)$text);
        $text = trim((string)$text);

        $decoded = json_decode($text, true);
        if (!is_array($decoded)) {
            $candidate = $this->extractJsonObjectCandidate($text);
            if ($candidate !== '') {
                $decoded = json_decode($candidate, true);
                if (!is_array($decoded)) {
                    $decoded = json_decode($this->repairLikelyJson($candidate), true);
                }
            }
            if (!is_array($decoded)) {
                $decoded = json_decode($this->repairLikelyJson($text), true);
            }
        }

        if (!is_array($decoded)) {
            return ['ok' => false, 'error' => 'Invalid AI JSON response'];
        }

        $status = strtolower(trim((string)($decoded['status'] ?? '')));
        if ($status !== 'modified' && $status !== 'unchanged') {
            $status = '';
        }

        $entry = trim((string)($decoded['entry'] ?? ''));
        if ($entry === '') {
            return ['ok' => false, 'error' => 'Invalid AI JSON response: missing required field entry'];
        }

        $content = $this->normalizeAiExtractionOutput($entry, $baseContent);

        $incomplete = $this->describeIncompleteExtraction($content, $baseContent);
        if ($incomplete !== '') {
            return ['ok' => false, 'error' => 'Incomplete AI extraction (' . $incomplete . ')'];
        }

        if ($status === '') {
            $status = ($content === $baseContent) ? 'unchanged' : 'modified';
        }

        $conflicts = [];
        if (is_array($decoded['conflicts'] ?? null)) {
            foreach ((array)$decoded['conflicts'] as $c) {
                if (!is_array($c)) {
                    continue;
                }
                $source = trim((string)($c['source'] ?? ''));
                $quote = trim((string)($c['text'] ?? ''));
                $reason = trim((string)($c['reason'] ?? ''));
                if ($source === '' && $quote === '' && $reason === '') {
                    continue;
                }
                $conflicts[] = [
                    'source' => $source,
                    'text' => $quote,
                    'reason' => $reason,
                ];
            }
        }

        return [
            'ok' => true,
            'status' => $status,
            'content' => $content,
            'conflicts' => $conflicts,
        ];
    }

    private function extractTextFromAiResponse(array $response): string
    {
        $blocks = $response['content'] ?? null;
        if (!is_array($blocks)) {
            return '';
        }

        $parts = [];
        foreach ($blocks as $block) {
            if (!is_array($block)) {
                continue;
            }

            $type = strtolower(trim((string)($block['type'] ?? '')));
            if (($type === '' || $type === 'text') && isset($block['text'])) {
                $txt = trim((string)$block['text']);
                if ($txt !== '') {
                    $parts[] = $txt;
                }
            }
        }

        return trim(implode("\n", $parts));
    }

    private function extractJsonObjectCandidate(string $text): string
    {
        $start = strpos($text, '{');
        $end = strrpos($text, '}');
        if ($start === false || $end === false || $end <= $start) {
            return '';
        }
        return trim(substr($text, $start, $end - $start + 1));
    }

    private function repairLikelyJson(string $text): string
    {
        $s = trim($text);
        if ($s === '') {
            return $s;
        }

        // Remove UTF-8 BOM and markdown-ish JSON labels.
        $s = preg_replace('/^\xEF\xBB\xBF/', '', $s);
        $s = preg_replace('/^json\s*/i', '', (string)$s);

        // Normalize smart quotes that often break strict JSON decoding.
        $s = str_replace(
            ["\xE2\x80\x9C", "\xE2\x80\x9D", "\xE2\x80\x98", "\xE2\x80\x99"],
            ['"', '"', "'", "'"],
            $s
        );

        // Drop trailing commas before object/array closure.
        $s = preg_replace('/,\s*([}\]])/', '$1', (string)$s);

        return trim((string)$s);
    }

    /** Providers report truncation explicitly; inferring it from malformed JSON is unreliable. */
    private function aiResponseWasTruncated(?array $response): bool
    {
        if (!is_array($response)) {
            return false;
        }

        $stop = strtolower(trim((string)($response['stop_reason'] ?? '')));
        if ($stop === 'max_tokens' || $stop === 'length') {
            return true;
        }

        $finish = strtolower(trim((string)($response['choices'][0]['finish_reason'] ?? '')));

        return $finish === 'length';
    }

    /** Output budget from measured tokens-per-base-char, falling back to an estimate before evidence exists. */
    private function extractionMaxTokens(string $baseContent, float $multiplier = 1.0): int
    {
        $baseLength = max(1, mb_strlen($baseContent));

        $observedRatio = $this->calibrationPercentile('tokens_per_base_char', 0.90);
        $budget = $observedRatio !== null
            ? (int)ceil($baseLength * $observedRatio * 1.35)
            // Output carries the rewritten entry plus a conflicts array plus JSON escaping, and
            // dense statutory text runs well under 2 chars/token, so it exceeds the base length.
            : (int)ceil($baseLength * 1.5);

        $budget = (int)ceil($budget * max(1.0, $multiplier));

        // A cap is free unless consumed, so err high: truncation destroys content, headroom does not.
        return max(2000, min(16000, $budget));
    }

    /** Deadline tracks observed latency and widens per attempt, so drifting provider speed self-corrects. */
    private function extractionTimeoutSecs(int $attempt = 1): int
    {
        $configuredFloor = (int)(getenv('AI_EXTRACTION_TIMEOUT_SECS') ?: 60);

        $observedMs = $this->calibrationPercentile('duration_ms', 0.95);
        $anchor = $observedMs !== null
            ? (int)ceil(($observedMs / 1000) * 1.5)
            : $configuredFloor;

        $scaled = (int)ceil(max($configuredFloor, $anchor) * (1.0 + (0.5 * max(0, $attempt - 1))));

        return max(30, min(300, $scaled));
    }

    private function makeRetryClient($fallbackClient, int $attempt)
    {
        try {
            return $this->makeExtractionAiClient($this->extractionTimeoutSecs($attempt));
        } catch (\Throwable $e) {
            return $fallbackClient;
        }
    }

    private function aiResponseOutputTokens(?array $response): int
    {
        if (!is_array($response)) {
            return 0;
        }
        $usage = is_array($response['usage'] ?? null) ? $response['usage'] : [];

        return (int)($usage['output_tokens'] ?? $usage['completion_tokens'] ?? 0);
    }

    /** Verbosity and latency are properties of the provider/model pair, not of any association. */
    private function extractionModelSignature(): string
    {
        $provider = function_exists('getConfiguredAiProvider')
            ? trim((string)getConfiguredAiProvider())
            : '';

        $model = trim((string)(getenv('AI_EXTRACTION_MODEL') ?: ''));
        if ($model === '') {
            $model = trim((string)(getenv('AI_LEGAL_MODEL') ?: ''));
        }
        if ($model === '' && function_exists('getConfiguredAiProviderConfig')) {
            $cfg = getConfiguredAiProviderConfig($provider !== '' ? $provider : null);
            if (is_array($cfg)) {
                $model = trim((string)($cfg['model'] ?? ''));
            }
        }
        if ($model === '') {
            $model = trim((string)(getenv('AI_MODEL') ?: ''));
        }

        return ($provider !== '' ? $provider : 'unknown') . '|' . ($model !== '' ? $model : 'default');
    }

    /** Shared across associations: every association calls the same provider for the same base entries. */
    private function calibrationPath(): string
    {
        return dirname(__DIR__) . '/gendocs/legal_packages/cache/' . self::CALIBRATION_FILE;
    }

    private function recordAttempt(string $topicKey, int $attempt, string $baseContent, array $result, float $startedAt): void
    {
        $response = is_array($result['response'] ?? null) ? $result['response'] : null;
        $outputTokens = $this->aiResponseOutputTokens($response);
        $baseLength = max(1, mb_strlen($baseContent));
        $truncated = $this->aiResponseWasTruncated($response);

        $this->recordExtractionSample([
            'topic' => $topicKey,
            'attempt' => $attempt,
            // Only clean completions calibrate; a truncated run reports the cap, not the need.
            'ok' => (!empty($result['ok']) && $response !== null && !$truncated),
            'truncated' => $truncated,
            'base_len' => mb_strlen($baseContent),
            'output_tokens' => $outputTokens,
            'tokens_per_base_char' => $outputTokens > 0 ? round($outputTokens / $baseLength, 5) : 0,
            'duration_ms' => (int)round((microtime(true) - $startedAt) * 1000),
        ]);
    }

    private function recordExtractionSample(array $sample): void
    {
        $path = $this->calibrationPath();
        $dir = dirname($path);
        if (!is_dir($dir) && !@mkdir($dir, 0777, true)) {
            return;
        }

        // Shared file: serialize writers on a dedicated lock so concurrent runs cannot lose samples.
        $lock = @fopen($path . '.lock', 'c');
        if ($lock === false) {
            return;
        }

        try {
            if (!flock($lock, LOCK_EX)) {
                return;
            }

            $decoded = is_file($path)
                ? json_decode((string)@file_get_contents($path), true)
                : null;
            $buckets = is_array($decoded['models'] ?? null) ? $decoded['models'] : [];

            $key = $this->extractionModelSignature();
            $samples = is_array($buckets[$key]['samples'] ?? null) ? $buckets[$key]['samples'] : [];

            $sample['at'] = date('c');
            $samples[] = $sample;
            if (count($samples) > self::CALIBRATION_SAMPLE_LIMIT) {
                $samples = array_slice($samples, -self::CALIBRATION_SAMPLE_LIMIT);
            }
            $buckets[$key] = ['samples' => $samples];

            $payload = json_encode(['models' => $buckets], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
            if (!is_string($payload)) {
                return;
            }

            // Publish by rename so a reader always sees a complete file, never a torn one.
            $tmp = $path . '.tmp.' . getmypid();
            if (@file_put_contents($tmp, $payload) !== false) {
                @rename($tmp, $path);
            } else {
                @unlink($tmp);
            }
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /** Percentile over successful runs; null until there is enough evidence to trust. */
    private function calibrationPercentile(string $field, float $percentile): ?float
    {
        $path = $this->calibrationPath();
        if (!is_file($path)) {
            return null;
        }

        $decoded = json_decode((string)@file_get_contents($path), true);
        $key = $this->extractionModelSignature();
        $samples = is_array($decoded['models'][$key]['samples'] ?? null)
            ? $decoded['models'][$key]['samples']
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

        if (count($values) < self::CALIBRATION_MIN_SAMPLES) {
            return null;
        }

        return $this->robustPercentile($values, $percentile);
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

    /**
     * Returns why extracted content looks cut off, or '' when it passes.
     * Truncated legal text that reads as complete is more dangerous than no text.
     */
    private function describeIncompleteExtraction(string $content, string $baseContent): string
    {
        $trimmed = trim($content);
        if ($trimmed === '') {
            return 'empty entry';
        }

        $depth = 0;
        $length = strlen($trimmed);
        for ($i = 0; $i < $length; $i++) {
            if ($trimmed[$i] === '{') {
                $depth++;
            } elseif ($trimmed[$i] === '}' && $depth > 0) {
                $depth--;
            }
        }
        if ($depth > 0) {
            return $depth . ' unclosed expression brace(s)';
        }

        $baseLength = strlen(trim($baseContent));
        if ($baseLength > 0 && strlen($trimmed) < (int)floor($baseLength * 0.5)) {
            return 'entry is ' . strlen($trimmed) . ' chars against a ' . $baseLength . ' char base';
        }

        $tail = preg_replace('/[\s*_`"\'\)\]\x{201D}\x{2019}]+$/u', '', $trimmed);
        if (!is_string($tail) || $tail === '') {
            return 'entry has no terminal sentence punctuation';
        }
        if (!in_array(substr($tail, -1), ['.', '!', '?'], true)) {
            return 'entry ends mid-sentence: "' . mb_substr($tail, -45) . '"';
        }

        return '';
    }

    /** Persists the unparseable response so a failure can be inspected instead of guessed at. */
    private function recordExtractionFailure(string $topicKey, string $raw, ?array $response, int $requestedMaxTokens, string $parseError): string
    {
        $stopReason = is_array($response) ? trim((string)($response['stop_reason'] ?? '')) : '';
        $stopReason = $stopReason !== '' ? $stopReason : 'n/a';
        $outputTokens = $this->aiResponseOutputTokens($response);

        $clean = $this->sanitizeTopicKey($topicKey);
        if ($clean !== '') {
            $path = $this->modifiedDir . $clean . '.failure.txt';
            $dir = dirname($path);
            if (is_dir($dir) || @mkdir($dir, 0777, true)) {
                @file_put_contents($path, sprintf(
                    "topic: %s\nwhen: %s\nparse_error: %s\nstop_reason: %s\noutput_tokens: %d\nrequested_max_tokens: %d\nraw_length: %d\n\n--- RAW RESPONSE ---\n%s\n",
                    $topicKey,
                    date('c'),
                    $parseError,
                    $stopReason,
                    $outputTokens,
                    $requestedMaxTokens,
                    strlen($raw),
                    $raw
                ));
            }
        }

        return sprintf(
            '%s [stop_reason=%s, output_tokens=%d/%d, raw_len=%d]',
            $parseError,
            $stopReason,
            $outputTokens,
            $requestedMaxTokens,
            strlen($raw)
        );
    }

    private function buildErrorRawExcerpt(string $raw): string
    {
        $flat = trim(preg_replace('/\s+/', ' ', $raw) ?? '');
        if ($flat === '') {
            return '';
        }

        $length = mb_strlen($flat);
        if ($length <= 900) {
            return $flat;
        }

        // Head shows the shape of the response; tail shows where it stopped.
        return mb_substr($flat, 0, 450)
            . ' […' . ($length - 900) . ' chars omitted…] '
            . mb_substr($flat, -450);
    }

    private function fallbackIfNonJsonProse(string $raw, string $baseContent): ?string
    {
        $text = trim((string)$raw);
        if ($text === '') {
            return null;
        }

        // If this clearly looks like JSON payload (even malformed), keep normal failure path.
        if (str_contains($text, '"status"') || str_contains($text, '"entry"') || str_contains($text, '"conflicts"')) {
            return null;
        }

        // Prose with no JSON structure is treated as a non-contract response;
        // safest fallback is unchanged base content.
        $hasJsonBraces = (strpos($text, '{') !== false && strpos($text, '}') !== false);
        if ($hasJsonBraces) {
            return null;
        }

        return $baseContent;
    }

    private function buildExtractionTimeoutClient($fallbackClient)
    {
        try {
            if (!function_exists('getConfiguredAiProvider') || !function_exists('getConfiguredAiProviderConfig')) {
                return $fallbackClient;
            }

            $provider = (string)getConfiguredAiProvider();
            $cfg = getConfiguredAiProviderConfig($provider);
            if (!is_array($cfg)) {
                return $fallbackClient;
            }

            $configuredModel = method_exists($fallbackClient, 'getConfiguredModel')
                ? trim((string)$fallbackClient->getConfiguredModel())
                : trim((string)(getenv('AI_MODEL') ?: 'claude-sonnet-4-6'));

            // Extraction-specific model precedence:
            // 1) AI_EXTRACTION_MODEL (explicit override for govdoc extraction)
            // 2) AI_LEGAL_MODEL      (reuse legal-specialist model when extraction override is unset)
            // 3) Existing configured/default model (typically AI_MODEL)
            $extractionModel = trim((string)(getenv('AI_EXTRACTION_MODEL') ?: ''));
            if ($extractionModel === '') {
                $extractionModel = trim((string)(getenv('AI_LEGAL_MODEL') ?: ''));
            }
            if ($extractionModel !== '') {
                $configuredModel = $extractionModel;
            }

            $timeoutOverride = (int)(getenv('AI_EXTRACTION_TIMEOUT_SECS') ?: 60);
            $cfg['timeout_secs'] = max((int)($cfg['timeout_secs'] ?? 30), max(30, $timeoutOverride));

            return \HOAKit\AI\AiClientFactory::makeFromConfig(
                $provider,
                $cfg,
                $configuredModel,
                (string)(getenv('AI_MODEL_STRATEGY') ?: 'configured')
            );
        } catch (\Throwable $e) {
            return $fallbackClient;
        }
    }

    private function isTimeoutLikeError(string $error): bool
    {
        $e = strtolower($error);
        return str_contains($e, 'timed out') || str_contains($e, 'timeout');
    }

    private function probeAiProviderAvailability(): array
    {
        if (!function_exists('getConfiguredAiProviderConfig')) {
            return ['ok' => false, 'reason' => 'provider config function unavailable'];
        }

        $cfg = getConfiguredAiProviderConfig();
        $apiKey = trim((string)($cfg['api_key'] ?? ''));
        $baseUrl = rtrim(trim((string)($cfg['base_url'] ?? '')), '/');
        if ($apiKey === '' || $baseUrl === '') {
            return ['ok' => false, 'reason' => 'missing API key or base URL'];
        }

        $url = $baseUrl . '/models';
        $ch = curl_init($url);
        if ($ch === false) {
            return ['ok' => false, 'reason' => 'cURL init failed'];
        }

        curl_setopt_array($ch, [
            CURLOPT_HTTPGET => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'x-api-key: ' . $apiKey,
                'anthropic-version: 2023-06-01',
            ],
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 8,
        ]);

        $started = microtime(true);
        $raw = curl_exec($ch);
        $elapsedMs = (int)round((microtime(true) - $started) * 1000);

        if ($raw === false) {
            $err = curl_error($ch);
            $errno = curl_errno($ch);
            curl_close($ch);
            return ['ok' => false, 'reason' => 'transport failure (' . $errno . '): ' . $err . ' after ' . $elapsedMs . 'ms'];
        }

        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($status >= 200 && $status < 300) {
            return ['ok' => true, 'reason' => 'models endpoint ok in ' . $elapsedMs . 'ms'];
        }

        if ($status === 401 || $status === 403) {
            return ['ok' => false, 'reason' => 'provider reachable but auth rejected (HTTP ' . $status . ')'];
        }

        return ['ok' => false, 'reason' => 'provider returned HTTP ' . $status . ' in ' . $elapsedMs . 'ms'];
    }

    /**
     * Normalize AI output so only publication-ready entry text is saved.
     * Strips process narration/preambles and removes non-contract comment artifacts.
     */
    private function normalizeAiExtractionOutput(string $raw, string $baseContent): string
    {
        $text = trim($raw);
        if ($text === '') {
            return $baseContent;
        }

        // Strip fences if model returns markdown code blocks.
        $text = preg_replace('/^```[a-zA-Z0-9_-]*\s*/', '', $text);
        $text = preg_replace('/\s*```\s*$/', '', (string)$text);
        $text = trim((string)$text);

        // Remove non-contract conflict comment artifacts; conflicts are JSON-native.
        $text = trim((string)preg_replace('/<!--\s*DEFECTS_FOUND.*?-->/s', '', $text));
        $text = $this->stripAuthorityUpdateNotes($text);

        // If model explicitly says unchanged and includes a delimiter, keep the content section after delimiter.
        $lower = strtolower($text);
        if (str_contains($lower, 'returning the base entry unchanged')) {
            $parts = preg_split('/\n\s*---\s*\n/', $text);
            if (is_array($parts) && count($parts) > 1) {
                $text = trim((string)end($parts));
            }
        }

        // Common analysis-leak marker: if nothing relevant found, return base.
        if (preg_match('/\b(no specific|nothing relevant|no relevant|do not contain|does not contain).*(return base|base entry unchanged)\b/is', $text)) {
            return $baseContent;
        }

        // Drop analysis/process paragraphs from the top.
        $paragraphs = preg_split('/\n\s*\n/', $text) ?: [];
        $clean = [];
        $started = false;
        foreach ($paragraphs as $p) {
            $para = trim((string)$p);
            if ($para === '') {
                continue;
            }

            $isMeta = (bool)preg_match(
                '/^(let me\b|scanning\b|i need to\b|i found\b|given rule\b|returning\b|nothing in\b|no specific\b|no relevant\b|the excerpts?\b|the provided\b|the governing documents?\b|document text provided\b|so nothing relevant\b)/i',
                $para
            );

            if (!$started && ($isMeta || $para === '---')) {
                continue;
            }

            $started = true;
            $clean[] = $para;
        }

        $text = trim(implode("\n\n", $clean));
        if ($text === '') {
            $text = $baseContent;
        }

        return $text;
    }

    private function detectKnownConflictPatterns(array $govdocTexts, string $jurisdictionKey): array
    {
        $patterns = $this->getGovdocConflictPatterns();

        $found = [];
        foreach ($govdocTexts as $doc) {
            $text = (string)($doc['text'] ?? '');
            if ($text === '') {
                continue;
            }

            foreach ($patterns as $pattern) {
                $hits = 0;
                foreach ($pattern['needles'] as $needle) {
                    if (preg_match($needle, $text)) {
                        $hits++;
                    }
                }

                if ($hits >= (int)($pattern['min_hits'] ?? 2)) {
                    $found[] = [
                        'source' => (string)$pattern['source'],
                        'text' => (string)$pattern['text'],
                        'reason' => $this->resolveGovdocConflictPatternReason($pattern, $jurisdictionKey),
                    ];
                }
            }
        }

        return $found;
    }

    private function getGovdocConflictPatterns(): array
    {
        if (isset($GLOBALS['govdoc_conflict_patterns']) && is_array($GLOBALS['govdoc_conflict_patterns'])) {
            return array_values(array_filter($GLOBALS['govdoc_conflict_patterns'], static function ($pattern) {
                return is_array($pattern) && !empty($pattern['needles']) && !empty($pattern['source']) && (!empty($pattern['reason']) || !empty($pattern['reason_template']));
            }));
        }

        return [];
    }

    private function resolveGovdocConflictPatternReason(array $pattern, string $jurisdictionKey): string
    {
        if ($jurisdictionKey !== '' && !empty($pattern['jurisdiction_overrides'][$jurisdictionKey])) {
            return (string)$pattern['jurisdiction_overrides'][$jurisdictionKey];
        }

        if (!empty($pattern['reason_template'])) {
            $reason = (string)$pattern['reason_template'];
            return str_replace(
                ['{jurisdiction_key}', '{jurisdiction}'],
                [$jurisdictionKey !== '' ? $jurisdictionKey : 'the governing jurisdiction', $jurisdictionKey !== '' ? $jurisdictionKey : 'the governing jurisdiction'],
                $reason
            );
        }

        return (string)($pattern['reason'] ?? 'Potential conflict detected.');
    }

    /**
     * Build a topic-focused governing-document block to reduce token volume and
     * improve extraction relevance/latency.
     */
    private function buildFocusedGovdocBlock(string $topicKey, array $govdocTexts, int $maxCombinedChars = 24000): string
    {
        $keywords = $this->keywordsFromTopicKey($topicKey);
        $docSections = [];

        foreach ($govdocTexts as $doc) {
            $name = (string)($doc['name'] ?? 'Document');
            $text = (string)($doc['text'] ?? '');
            if ($text === '') {
                continue;
            }

            $focused = $this->extractFocusedTextByKeywords($text, $keywords);
            if ($focused === '') {
                // Fallback to a bounded prefix to keep prompt size stable.
                $focused = mb_substr($text, 0, 6000);
            }

            $docSections[] = '### ' . $name . "\n\n" . $focused;
        }

        // Hard cap final payload so each topic call remains tractable.
        $combined = implode("\n\n---\n\n", $docSections);
        return mb_substr($combined, 0, max(4000, $maxCombinedChars));
    }

    private function keywordsFromTopicKey(string $topicKey): array
    {
        $parts = preg_split('/[\/_-]+/', strtolower($topicKey)) ?: [];
        $parts = array_values(array_filter(array_map('trim', $parts), static function ($p) {
            return $p !== '' && strlen($p) >= 3;
        }));

        $synonyms = [
            'assessment' => ['assessment', 'assessments', 'lien', 'delinquent', 'collection'],
            'assessments' => ['assessment', 'assessments', 'lien', 'delinquent', 'collection'],
            'disclosure' => ['disclosure', 'policy statement', 'annual policy', 'notice'],
            'election' => ['election', 'ballot', 'inspector', 'candidate', 'quorum'],
            'enforcement' => ['enforcement', 'discipline', 'violation', 'hearing', 'idr', 'adr'],
            'meeting' => ['meeting', 'notice', 'executive session', 'minutes'],
            'reserve' => ['reserve', 'study', 'funding'],
            'fiduciary' => ['fiduciary', 'duty', 'care', 'loyalty'],
            'rules' => ['rule', 'rules', 'amendment', 'enforcement'],
            'arc' => ['architectural', 'approval', 'committee', 'review'],
            'approval' => ['approval', 'architectural', 'committee', 'review'],
        ];

        $keywords = [];
        foreach ($parts as $part) {
            $keywords[] = $part;
            if (!empty($synonyms[$part])) {
                foreach ($synonyms[$part] as $syn) {
                    $keywords[] = $syn;
                }
            }
        }

        return array_values(array_unique($keywords));
    }

    private function extractFocusedTextByKeywords(string $text, array $keywords): string
    {
        if (empty($keywords)) {
            return mb_substr($text, 0, 12000);
        }

        $chunks = [];
        $maxChunks = 8;
        $contextChars = 320;

        foreach ($keywords as $kw) {
            if ($kw === '' || count($chunks) >= $maxChunks) {
                continue;
            }

            $offset = 0;
            $hitsForKeyword = 0;
            while (($pos = mb_stripos($text, $kw, $offset)) !== false) {
                $start = max(0, $pos - $contextChars);
                $len = min(mb_strlen($text) - $start, mb_strlen($kw) + ($contextChars * 2));
                $snippet = trim(mb_substr($text, $start, $len));
                if ($snippet !== '') {
                    $chunks[] = $snippet;
                }

                $hitsForKeyword++;
                if ($hitsForKeyword >= 1 || count($chunks) >= $maxChunks) {
                    break;
                }
                $offset = $pos + mb_strlen($kw);
            }
        }

        if (empty($chunks)) {
            return '';
        }

        $joined = implode("\n\n...\n\n", array_unique($chunks));
        return mb_substr($joined, 0, 12000);
    }

    private function stripConflictBlock(string $content): string
    {
        return trim((string)preg_replace('/<!--\s*DEFECTS_FOUND.*?-->/s', '', $content));
    }

    private function stripAuthorityUpdateNotes(string $content): string
    {
        $text = (string)$content;

        // Remove AI-review authority update notes that are guidance artifacts,
        // not publication-ready context-entry content.
        $text = preg_replace('/^\s*_?Suggested authority update for this\s+(?:context_entry|snippet):\s*review against[^\n]*\._?\s*$/imu', '', $text);

        // Collapse excess blank lines created by note removal.
        $text = preg_replace('/\n{3,}/', "\n\n", (string)$text);

        return trim((string)$text);
    }

    private function sanitizeTopicKey(string $key): string
    {
        $clean = preg_replace('/[^a-zA-Z0-9_\-\/]/', '', $key);
        if (str_contains((string)$clean, '..') || str_starts_with((string)$clean, '/')) {
            return '';
        }
        return trim((string)$clean, '/');
    }
}
