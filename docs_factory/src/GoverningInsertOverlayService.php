<?php

namespace HOAKit;

/**
 * GoverningInsertOverlayService
 *
 * Optional AI overlay for adaptiveTopic(topic/subtopic) output. It reads association
 * governing docs (CC&Rs/Bylaws), asks AI for relevant non-conflicting additions,
 * and records conflicts for attorney review.
 */
class GoverningInsertOverlayService
{
    private const CACHE_FILE = '.insert_overlay_cache.json';
    private const REPORT_TRACE_VERSION = 'v1';

    /**
     * @param string $topicKey Topic/subtopic key being inserted.
     * @param string $jurisdictionKey Jurisdiction key (e.g., us/ca).
     * @param string $baseContent Statute/adaptive-topic content from LegalPackageResolver.
     * @param array $context Generation context from Symfony processor.
     * @return array{content:string, conflicts:array, cache_hit:bool, additions_count:int, conflicts_count:int, overlay_source:string, overlay_applied:bool, skip_reason:string, ai_status:string, ai_response_chars:int, ai_response_preview:string}
     */
    public function overlayInsert(string $topicKey, string $jurisdictionKey, string $baseContent, array $context): array
    {
        $baseContent = trim($baseContent);
        if ($baseContent === '') {
            return [
                'content' => $baseContent,
                'conflicts' => [],
                'cache_hit' => false,
                'additions_count' => 0,
                'conflicts_count' => 0,
                'overlay_source' => 'skipped',
                'overlay_applied' => false,
                'skip_reason' => 'Base insert content was empty.',
                'ai_status' => 'skipped_base_empty',
                'ai_response_chars' => 0,
                'ai_response_preview' => '',
            ];
        }

        $assnId = trim((string)($context['assn_id'] ?? ''));
        if ($assnId === '') {
            return [
                'content' => $baseContent,
                'conflicts' => [],
                'cache_hit' => false,
                'additions_count' => 0,
                'conflicts_count' => 0,
                'overlay_source' => 'skipped',
                'overlay_applied' => false,
                'skip_reason' => 'Association ID missing from generation context.',
                'ai_status' => 'skipped_missing_assn_id',
                'ai_response_chars' => 0,
                'ai_response_preview' => '',
            ];
        }

        $docs = $this->loadGoverningDocuments($assnId);
        $trace = [
            'generated_at' => date('c'),
            'topic_key' => $topicKey,
            'jurisdiction_key' => $jurisdictionKey,
            'generation_run_id' => (string)($context['generation_run_id'] ?? ''),
            'assn_id' => $assnId,
            'create_ai_enhance_enabled' => !empty($context['create_ai_enhance_enabled']),
            'mode' => (string)($context['mode'] ?? ''),
            'force_overlay_refresh' => !empty($context['force_overlay_refresh']),
            'docs_count' => count($docs),
            'docs' => $this->summarizeDocs($docs),
        ];

        if (empty($docs)) {
            $trace['cache_hit'] = false;
            $trace['overlay_source'] = 'skipped';
            $trace['overlay_additions_count'] = 0;
            $trace['overlay_conflicts_count'] = 0;
            $trace['skip_reason'] = 'No governing documents with extractable text were available.';
            $this->appendConflictReport($assnId, $topicKey, $jurisdictionKey, $baseContent, [], $context, $trace);
            return [
                'content' => $baseContent,
                'conflicts' => [],
                'cache_hit' => false,
                'additions_count' => 0,
                'conflicts_count' => 0,
                'overlay_source' => 'skipped',
                'overlay_applied' => false,
                'skip_reason' => 'No governing documents with extractable text were available.',
                'ai_status' => 'skipped_no_docs',
                'ai_response_chars' => 0,
                'ai_response_preview' => '',
            ];
        }

        $cacheKey = $this->buildCacheKey($topicKey, $jurisdictionKey, $baseContent, $docs, $context);
        $trace['cache_key'] = $cacheKey;
        $forceRefresh = !empty($context['force_overlay_refresh']);
        $trace['cache_bypassed'] = $forceRefresh;

        $cached = $forceRefresh ? null : $this->readCacheEntry($assnId, $cacheKey);
        if (is_array($cached)) {
            $additions = $this->normalizeAdditions((array)($cached['additions'] ?? []));
            $conflicts = $this->normalizeConflicts((array)($cached['conflicts'] ?? []));
            $trace['cache_hit'] = true;
            $trace['overlay_additions_count'] = count($additions);
            $trace['overlay_conflicts_count'] = count($conflicts);
            $trace['overlay_source'] = 'cache';
            $trace['ai_status'] = 'cache_hit';
            $trace['ai_response_chars'] = 0;
            $trace['ai_response_preview'] = '';
            $content = $this->composeFinalContent($baseContent, $additions);
            $this->appendConflictReport($assnId, $topicKey, $jurisdictionKey, $baseContent, $conflicts, $context, $trace, $additions);
            return [
                'content' => $content,
                'conflicts' => $conflicts,
                'cache_hit' => true,
                'additions_count' => count($additions),
                'conflicts_count' => count($conflicts),
                'overlay_source' => 'cache',
                'overlay_applied' => count($additions) > 0 || count($conflicts) > 0,
                'skip_reason' => '',
                'ai_status' => 'cache_hit',
                'ai_response_chars' => 0,
                'ai_response_preview' => '',
            ];
        }

        $trace['cache_hit'] = false;

        $aiResult = $this->askAiForOverlay($topicKey, $jurisdictionKey, $baseContent, $docs);
        $additions = $this->normalizeAdditions((array)($aiResult['additions'] ?? []));
        $conflicts = $this->normalizeConflicts((array)($aiResult['conflicts'] ?? []));
        $trace['overlay_additions_count'] = count($additions);
        $trace['overlay_conflicts_count'] = count($conflicts);
        $trace['overlay_source'] = 'ai';
        $trace['ai_status'] = (string)($aiResult['ai_status'] ?? 'ai_unknown');
        $trace['ai_response_chars'] = (int)($aiResult['ai_response_chars'] ?? 0);
        $trace['ai_response_preview'] = (string)($aiResult['ai_response_preview'] ?? '');

        $this->writeCacheEntry($assnId, $cacheKey, [
            'created_at' => date('c'),
            'topic_key' => $topicKey,
            'jurisdiction_key' => $jurisdictionKey,
            'additions' => $additions,
            'conflicts' => $conflicts,
        ]);

        $this->appendConflictReport($assnId, $topicKey, $jurisdictionKey, $baseContent, $conflicts, $context, $trace, $additions);

        return [
            'content' => $this->composeFinalContent($baseContent, $additions),
            'conflicts' => $conflicts,
            'cache_hit' => false,
            'additions_count' => count($additions),
            'conflicts_count' => count($conflicts),
            'overlay_source' => 'ai',
            'overlay_applied' => count($additions) > 0 || count($conflicts) > 0,
            'skip_reason' => '',
            'ai_status' => (string)($aiResult['ai_status'] ?? 'ai_unknown'),
            'ai_response_chars' => (int)($aiResult['ai_response_chars'] ?? 0),
            'ai_response_preview' => (string)($aiResult['ai_response_preview'] ?? ''),
        ];
    }

    private function composeFinalContent(string $baseContent, array $additions): string
    {
        $lines = [];
        foreach ($additions as $item) {
            if (!is_array($item)) {
                continue;
            }
            $text = trim((string)($item['text'] ?? ''));
            $source = trim((string)($item['source'] ?? ''));
            if ($text === '' || $source === '') {
                continue;
            }
            $lines[] = '- ' . $text . ' (Source: ' . $source . ')';
        }

        if (empty($lines)) {
            return $baseContent;
        }

        return rtrim($baseContent) . "\n\n" .
            'Additional relevant governing document language:' . "\n" .
            implode("\n", $lines);
    }

    private function normalizeAdditions(array $additions): array
    {
        $normalized = [];
        $seen = [];

        foreach ($additions as $item) {
            if (!is_array($item)) {
                continue;
            }
            $text = trim((string)($item['text'] ?? ''));
            $source = trim((string)($item['source'] ?? ''));
            if ($text === '' || $source === '') {
                continue;
            }
            if (!$this->hasCitationLikeSource($source)) {
                continue;
            }
            // Keep additions concise and avoid bloated injections.
            if (mb_strlen($text) > 380) {
                $text = rtrim(mb_substr($text, 0, 377)) . '...';
            }

            $fingerprint = hash('sha256', strtolower($source . '|' . $text));
            if (isset($seen[$fingerprint])) {
                continue;
            }
            $seen[$fingerprint] = true;

            $normalized[] = [
                'text' => $text,
                'source' => $source,
            ];
        }

        return $normalized;
    }

    private function normalizeConflicts(array $conflicts): array
    {
        $normalized = [];
        $seen = [];

        foreach ($conflicts as $item) {
            if (!is_array($item)) {
                continue;
            }
            $source = trim((string)($item['source'] ?? ''));
            $text = trim((string)($item['text'] ?? ''));
            $reason = trim((string)($item['reason'] ?? ''));

            if ($source === '' || $text === '') {
                continue;
            }
            if (!$this->hasCitationLikeSource($source)) {
                continue;
            }

            if ($reason === '') {
                $reason = 'Conflicts with statute adaptive topic; omitted from generated text.';
            }

            $fingerprint = hash('sha256', strtolower($source . '|' . $text . '|' . $reason));
            if (isset($seen[$fingerprint])) {
                continue;
            }
            $seen[$fingerprint] = true;

            $normalized[] = [
                'source' => $source,
                'text' => $text,
                'reason' => $reason,
                'fingerprint' => $fingerprint,
            ];
        }

        return $normalized;
    }

    private function hasCitationLikeSource(string $source): bool
    {
        $s = strtolower($source);
        return (bool)preg_match('/(article|section|sec\.?|\u00a7|cc&r|ccrs|bylaws?)/i', $s);
    }

    private function summarizeDocs(array $docs): array
    {
        $out = [];
        foreach ($docs as $doc) {
            if (!is_array($doc)) {
                continue;
            }
            $out[] = [
                'name' => (string)($doc['name'] ?? ''),
                'text_source' => (string)($doc['text_source'] ?? 'unknown'),
                'chars' => mb_strlen((string)($doc['text'] ?? '')),
                'hash12' => substr((string)($doc['hash'] ?? ''), 0, 12),
                'mtime' => !empty($doc['mtime']) ? date('c', (int)$doc['mtime']) : '',
            ];
        }
        return $out;
    }

    private function askAiForOverlay(string $topicKey, string $jurisdictionKey, string $baseContent, array $docs): array
    {
        if (!function_exists('makeConfiguredAiClient')) {
            return ['additions' => [], 'conflicts' => [], 'ai_status' => 'ai_client_factory_missing', 'ai_response_chars' => 0, 'ai_response_preview' => ''];
        }

        try {
            $client = \makeConfiguredAiClient();
        } catch (\Throwable $e) {
            error_log('GoverningInsertOverlayService: AI client init failed: ' . $e->getMessage());
            return ['additions' => [], 'conflicts' => [], 'ai_status' => 'ai_client_init_failed', 'ai_response_chars' => 0, 'ai_response_preview' => $e->getMessage()];
        }

        if (!method_exists($client, 'isConfigured') || !$client->isConfigured()) {
            return ['additions' => [], 'conflicts' => [], 'ai_status' => 'ai_client_not_configured', 'ai_response_chars' => 0, 'ai_response_preview' => ''];
        }

        $docDigest = [];
        foreach ($docs as $doc) {
            $docDigest[] = [
                'name' => $doc['name'],
                'text' => mb_substr($doc['text'], 0, 80000),
            ];
        }

        $system = implode("\n", [
            'You compare HOA governing documents to a statute-derived jurisdiction adaptive topic.',
            'Return ONLY JSON with this shape:',
            '{"additions":[{"text":"...","source":"CC&Rs Article 8"}],"conflicts":[{"source":"Bylaws Section 3.2","text":"...","reason":"..."}]}',
            'Rules:',
            '1) Include only concise governing-document language that is relevant to the topic and does not conflict with statute content.',
            '2) If governing text conflicts with statute content, DO NOT include it as an addition. Put it in conflicts instead.',
            '3) Each addition must include a citation-like source (e.g., CC&Rs Article 8, Bylaws Section 5.1).',
            '4) Keep additions concise and practical.',
            '5) If nothing relevant exists, return empty arrays.',
        ]);

        $user = [
            'topic_key' => $topicKey,
            'jurisdiction_key' => $jurisdictionKey,
            'statute_adaptive_topic' => $baseContent,
            'governing_documents' => $docDigest,
        ];

        try {
            $result = $client->createMessage(
                [['role' => 'user', 'content' => json_encode($user, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)]],
                $system,
                1200,
                null
            );

            if (empty($result['ok']) || !is_array($result['response'] ?? null)) {
                return ['additions' => [], 'conflicts' => [], 'ai_status' => 'ai_request_not_ok', 'ai_response_chars' => 0, 'ai_response_preview' => (string)($result['error'] ?? '')];
            }

            $raw = \HOAKit\AI\AbstractAiClient::extractTextFromResponse($result['response'] ?? null);
            if ($raw === '') {
                return ['additions' => [], 'conflicts' => [], 'ai_status' => 'ai_empty_text', 'ai_response_chars' => 0, 'ai_response_preview' => ''];
            }

            $responsePreview = mb_substr($raw, 0, 280);
            $raw = preg_replace('/^```[a-zA-Z0-9_-]*\s*/', '', $raw);
            $raw = preg_replace('/\s*```\s*$/', '', (string)$raw);
            $decoded = json_decode((string)$raw, true);
            if (!is_array($decoded)) {
                return [
                    'additions' => [],
                    'conflicts' => [],
                    'ai_status' => 'ai_non_json_response',
                    'ai_response_chars' => mb_strlen((string)$raw),
                    'ai_response_preview' => $responsePreview,
                ];
            }

            return [
                'additions' => is_array($decoded['additions'] ?? null) ? $decoded['additions'] : [],
                'conflicts' => is_array($decoded['conflicts'] ?? null) ? $decoded['conflicts'] : [],
                'ai_status' => 'ai_json_parsed',
                'ai_response_chars' => mb_strlen((string)$raw),
                'ai_response_preview' => $responsePreview,
            ];
        } catch (\Throwable $e) {
            error_log('GoverningInsertOverlayService: AI overlay failed: ' . $e->getMessage());
            return ['additions' => [], 'conflicts' => [], 'ai_status' => 'ai_exception', 'ai_response_chars' => 0, 'ai_response_preview' => $e->getMessage()];
        }
    }

    private function loadGoverningDocuments(string $assnId): array
    {
        global $path_userfiles;

        $root = function_exists('hoaIsAuthorMode') && \hoaIsAuthorMode()
            ? \getGoverningDataRoot($assnId)
            : rtrim((string)$path_userfiles, '/') . '/' . $assnId;
        $dir = $root . '/governing_docs/';
        if (!is_dir($dir)) {
            return [];
        }

        $docs = [];
        foreach (new \DirectoryIterator($dir) as $entry) {
            if ($entry->isDot() || !$entry->isFile()) {
                continue;
            }

            $name = $entry->getFilename();
            $ext = strtolower((string)pathinfo($name, PATHINFO_EXTENSION));
            if (!in_array($ext, ['pdf', 'docx', 'doc', 'rtf', 'txt', 'md', 'markdown'], true)) {
                continue;
            }
            if (str_ends_with(strtolower($name), '.analysis.json')) {
                continue;
            }

            $text = $this->extractText($entry->getPathname(), $ext);
            $textSource = 'direct';

            if (trim((string)$text) === '') {
                $fallbackText = $this->extractTextFromAnalysisSidecar($entry->getPathname());
                if (trim((string)$fallbackText) !== '') {
                    $text = $fallbackText;
                    $textSource = 'analysis_sidecar';
                }
            }

            $text = trim(preg_replace('/\s+/', ' ', $text));
            if ($text === '') {
                continue;
            }

            $docs[] = [
                'name' => $name,
                'text_source' => $textSource,
                'text' => $text,
                'hash' => hash('sha256', $text),
                'mtime' => $entry->getMTime(),
            ];
        }

        return $docs;
    }

    private function extractText(string $fullPath, string $ext): string
    {
        if (in_array($ext, ['txt', 'md', 'markdown'], true)) {
            return (string)@file_get_contents($fullPath);
        }

        if ($ext === 'rtf') {
            $raw = (string)@file_get_contents($fullPath);
            $raw = preg_replace('/\\\\par[d]?\b/i', "\n", $raw);
            $raw = preg_replace('/\\\\[a-z]+-?\d*\s?/i', ' ', $raw);
            $raw = str_replace(['{', '}'], ' ', $raw);
            return html_entity_decode(strip_tags((string)$raw));
        }

        if ($ext === 'docx' && class_exists('ZipArchive')) {
            $zip = new \ZipArchive();
            if ($zip->open($fullPath) === true) {
                $xml = $zip->getFromName('word/document.xml');
                $zip->close();
                if ($xml !== false) {
                    $xml = str_replace('</w:p>', "\n", $xml);
                    return html_entity_decode(strip_tags((string)$xml));
                }
            }
        }

        if ($ext === 'pdf') {
            $pdftotext = trim((string)@shell_exec('command -v pdftotext 2>/dev/null'));
            if ($pdftotext !== '') {
                $tmp = tempnam(sys_get_temp_dir(), 'govpdf_');
                if ($tmp !== false) {
                    $cmd = escapeshellarg($pdftotext) . ' -layout ' . escapeshellarg($fullPath) . ' ' . escapeshellarg($tmp) . ' 2>/dev/null';
                    @shell_exec($cmd);
                    $txt = (string)@file_get_contents($tmp);
                    @unlink($tmp);
                    return $txt;
                }
            }
        }

        return '';
    }

    /**
     * Fallback extraction from precomputed analysis sidecar.
     * Supports both naming styles:
     *   file.pdf -> file.analysis.json
     *   file.pdf -> file.pdf.analysis.json
     */
    private function extractTextFromAnalysisSidecar(string $fullPath): string
    {
        $dir = dirname($fullPath);
        $basename = basename($fullPath);
        $nameNoExt = pathinfo($basename, PATHINFO_FILENAME);

        $candidates = [
            $dir . '/' . $nameNoExt . '.analysis.json',
            $fullPath . '.analysis.json',
        ];

        foreach ($candidates as $sidecar) {
            if (!is_file($sidecar)) {
                continue;
            }

            $decoded = json_decode((string)@file_get_contents($sidecar), true);
            if (!is_array($decoded)) {
                continue;
            }

            $parts = [];
            $chunks = $decoded['chunks'] ?? null;
            if (is_array($chunks)) {
                foreach ($chunks as $chunk) {
                    if (!is_array($chunk)) {
                        continue;
                    }
                    $text = trim((string)($chunk['text'] ?? ''));
                    if ($text !== '') {
                        $parts[] = $text;
                    }
                }
            }

            if (!empty($parts)) {
                return implode("\n\n", $parts);
            }

            // Fallback to top-level text-like fields if chunks are absent.
            foreach (['text', 'content', 'body'] as $key) {
                $candidateText = trim((string)($decoded[$key] ?? ''));
                if ($candidateText !== '') {
                    return $candidateText;
                }
            }
        }

        return '';
    }

    private function buildCacheKey(string $topicKey, string $jurisdictionKey, string $baseContent, array $docs, array $context): string
    {
        $docHashes = array_map(static function ($d) {
            return (string)($d['hash'] ?? '');
        }, $docs);

        $payload = [
            'topic_key' => $topicKey,
            'jurisdiction_key' => $jurisdictionKey,
            'base_hash' => hash('sha256', $baseContent),
            'docs' => $docHashes,
            'model' => (string)($context['ai_model'] ?? ''),
            'prompt_version' => 'gov-insert-overlay-v1',
        ];

        return hash('sha256', json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    private function readCacheEntry(string $assnId, string $cacheKey): ?array
    {
        $cache = $this->readCacheFile($assnId);
        if (!isset($cache[$cacheKey]) || !is_array($cache[$cacheKey])) {
            return null;
        }
        return $cache[$cacheKey];
    }

    private function writeCacheEntry(string $assnId, string $cacheKey, array $entry): void
    {
        $cache = $this->readCacheFile($assnId);
        $cache[$cacheKey] = $entry;
        $this->writeCacheFile($assnId, $cache);
    }

    private function readCacheFile(string $assnId): array
    {
        $path = $this->cachePath($assnId);
        if (!is_file($path)) {
            return [];
        }
        $decoded = json_decode((string)@file_get_contents($path), true);
        return is_array($decoded) ? $decoded : [];
    }

    private function writeCacheFile(string $assnId, array $cache): void
    {
        $path = $this->cachePath($assnId);
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0777, true);
        }
        @file_put_contents($path, json_encode($cache, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    private function cachePath(string $assnId): string
    {
        global $path_userfiles;
        $root = function_exists('hoaIsAuthorMode') && \hoaIsAuthorMode()
            ? \getGoverningDataRoot($assnId)
            : rtrim((string)$path_userfiles, '/') . '/' . $assnId;
        return $root . '/governing_docs/' . self::CACHE_FILE;
    }

    private function appendConflictReport(
        string $assnId,
        string $topicKey,
        string $jurisdictionKey,
        string $baseContent,
        array $conflicts,
        array $context,
        array $trace = [],
        array $additions = []
    ): void {
        global $path_userfiles;

        $docFolder = trim((string)($context['generated_doc_folder'] ?? ''), '/');
        if ($docFolder === '') {
            return;
        }

        $runId = trim((string)($context['generation_run_id'] ?? ''));
        if ($runId === '') {
            $runId = date('Ymd-His');
        }

        $root = function_exists('hoaIsAuthorMode') && \hoaIsAuthorMode()
            ? \getGoverningDataRoot($assnId)
            : rtrim((string)$path_userfiles, '/') . '/' . $assnId;
        $reportsDir = $root . '/documents/' . $docFolder . '/reports/';
        if (!is_dir($reportsDir) && !@mkdir($reportsDir, 0777, true)) {
            return;
        }

        $safeRun = preg_replace('/[^A-Za-z0-9\-_.]/', '_', $runId);
        $reportFile = $reportsDir . 'Report_Issues in document generation-' . $safeRun . '.md';

        $header = '';
        if (!is_file($reportFile)) {
            $header = "# Issues in document generation\n\n" .
                '- Generated at: ' . date('c') . "\n" .
                '- Association ID: ' . $assnId . "\n" .
                '- Generated folder: ' . $docFolder . "\n" .
                '- Jurisdiction: ' . $jurisdictionKey . "\n\n";
        }

        $chunk = "## Topic: " . $topicKey . "\n\n";
        $chunk .= "### Statute Adaptive Topic (excerpt)\n\n";
        $chunk .= "```\n" . mb_substr($baseContent, 0, 800) . "\n```\n\n";

        // Additions from governing documents (content that enriched the insert)
        if (!empty($additions)) {
            $chunk .= "### Additions from Governing Documents\n\n";
            foreach ($additions as $addition) {
                if (!is_array($addition)) continue;
                $addText = trim((string)($addition['text'] ?? ''));
                $addSource = trim((string)($addition['source'] ?? ''));
                if ($addText === '' || $addSource === '') continue;
                $chunk .= '- **' . $addSource . ':** ' . $addText . "\n";
            }
            $chunk .= "\n";
        }

        $chunk .= "### Conflicts Omitted From Generated Output\n\n";
        $wroteAnyConflict = false;

        $traceMarker = '';
        if ($this->shouldIncludeTrace($context)) {
            $traceKey = trim((string)($trace['cache_key'] ?? ''));
            if ($traceKey === '') {
                $traceKey = hash('sha256', $topicKey . '|' . $jurisdictionKey . '|' . (string)($trace['generation_run_id'] ?? ''));
            }
            $traceMarker = '<!-- trace-key:' . $traceKey . ':' . hash('sha256', $topicKey) . ' -->';
            if ($this->reportContainsMarker($reportFile, $traceMarker)) {
                return;
            }
        }

        foreach ($conflicts as $conflict) {
            if (!is_array($conflict)) {
                continue;
            }
            $fingerprint = trim((string)($conflict['fingerprint'] ?? ''));
            if ($fingerprint === '') {
                $fingerprint = hash('sha256', json_encode($conflict, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            }
            $marker = '<!-- conflict-fingerprint:' . $fingerprint . ' -->';
            if ($this->reportContainsMarker($reportFile, $marker)) {
                continue;
            }

            $source = trim((string)($conflict['source'] ?? 'Unknown source'));
            $text = trim((string)($conflict['text'] ?? ''));
            $reason = trim((string)($conflict['reason'] ?? 'Conflicts with statute adaptive topic; omitted from generated text.'));

            $chunk .= $marker . "\n";
            $chunk .= '- Source: ' . $source . "\n";
            if ($text !== '') {
                $chunk .= '  - HOA text: ' . $text . "\n";
            }
            $chunk .= '  - Omission reason: ' . $reason . "\n\n";
            $wroteAnyConflict = true;
        }

        if (!$wroteAnyConflict) {
            $chunk .= '- No statute-superseding conflicts were identified for this topic in this run.' . "\n\n";
        }

        // Do not append empty topic blocks when all conflicts were already reported.
        if (!$wroteAnyConflict && !$this->shouldIncludeTrace($context)) {
            return;
        }

        if ($this->shouldIncludeTrace($context)) {
            $tracePayload = [
                'trace_version' => self::REPORT_TRACE_VERSION,
                'generated_at' => (string)($trace['generated_at'] ?? date('c')),
                'generation_run_id' => (string)($trace['generation_run_id'] ?? ''),
                'mode' => (string)($trace['mode'] ?? ''),
                'force_overlay_refresh' => (bool)($trace['force_overlay_refresh'] ?? false),
                'cache_bypassed' => (bool)($trace['cache_bypassed'] ?? false),
                'cache_hit' => (bool)($trace['cache_hit'] ?? false),
                'overlay_source' => (string)($trace['overlay_source'] ?? ''),
                'skip_reason' => (string)($trace['skip_reason'] ?? ''),
                'ai_status' => (string)($trace['ai_status'] ?? ''),
                'ai_response_chars' => (int)($trace['ai_response_chars'] ?? 0),
                'ai_response_preview' => (string)($trace['ai_response_preview'] ?? ''),
                'cache_key' => (string)($trace['cache_key'] ?? ''),
                'docs_count' => (int)($trace['docs_count'] ?? 0),
                'overlay_additions_count' => (int)($trace['overlay_additions_count'] ?? 0),
                'overlay_conflicts_count' => (int)($trace['overlay_conflicts_count'] ?? 0),
                'docs' => (array)($trace['docs'] ?? []),
            ];

            $chunk .= "### Development Trace (temporary)\n\n";
            if ($traceMarker !== '') {
                $chunk .= $traceMarker . "\n";
            }
            $chunk .= "```json\n" . json_encode($tracePayload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n```\n\n";
        }

        @file_put_contents($reportFile, $header . $chunk, FILE_APPEND);
    }

    private function shouldIncludeTrace(array $context): bool
    {
        global $generation_report_detailed_trace_enabled;

        if (!empty($generation_report_detailed_trace_enabled)) {
            return true;
        }
        return !empty($context['report_trace']);
    }

    private function reportContainsMarker(string $reportFile, string $marker): bool
    {
        if (!is_file($reportFile)) {
            return false;
        }
        $content = (string)@file_get_contents($reportFile);
        return $content !== '' && str_contains($content, $marker);
    }
}
