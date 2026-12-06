<?php

namespace HOAKit;

/**
 * LegalZoneProcessor
 *
 * Detects and processes Class C AI legal-review zones in resolved markdown.
 * These are regions of template content that are too nuanced for deterministic
 * package snippets and are marked for optional AI-assisted jurisdiction tailoring.
 *
 * ZONE MARKER SYNTAX (authors write this in templates):
 *
 *   <!-- LEGAL:START meetings/overview -->
 *   Prose that should be jurisdiction-tailored by AI when possible.
 *   May span multiple paragraphs. May contain profile variables already resolved.
 *   <!-- LEGAL:END -->
 *
 * The topic hint (e.g. "meetings/overview") uses the same category/sub_key
 * format as adaptiveTopic() topic keys. It is used in the cache key and included in
 * the AI prompt for context.
 *
 * PROCESSING FLOW:
 *   1. Scan resolved markdown for LEGAL:START ... LEGAL:END blocks.
 *   2. For each block, compute a cache key from content + jurisdiction + prompt version + model.
 *   3. If cached and cache is fresh: substitute cached content, skip AI call.
 *   4. If not cached: call AI (currently a stub - see callAI()). Cache result.
 *   5. Return modified markdown with zone markers stripped and content replaced.
 *
 * CACHE LOCATION:
 *   docs_factory/gendocs/legal_packages/cache/
 *   Each entry: {sha256_key}.md (content) + {sha256_key}.meta.json (metadata)
 *
 * CACHE INVALIDATION:
 *   Cache entries are invalidated when any of these change:
 *   - The zone's resolved content (source text)
 *   - The jurisdiction key
 *   - PROMPT_VERSION constant below
 *   - MODEL_ID constant below
 *   - The legal-package and processor context supplied by the publisher
 *
 * AI INTEGRATION:
 *   callAI() is currently a STUB that returns content unchanged with a log entry.
 *   To connect a real AI provider, replace the stub body with an API call.
 *   The method signature and contract (return tailored string) remain stable.
 *
 * ANNUAL REVIEW:
 *   Cache entries store a 'next_review_due' field set to the following January 1.
 *   The cache is NOT auto-invalidated on this date - it is advisory only.
 *   Run a manual review pass each December to refresh AI-generated content.
 *
 * @see docs_factory/gendocs/legal_packages/README.md  - full system documentation
 */
class LegalZoneProcessor
{
    /** Marker that opens an AI legal-review zone. Topic hint follows on same line. */
    const MARKER_START = '<!-- LEGAL:START';

    /** Marker that closes an AI legal-review zone. */
    const MARKER_END   = '<!-- LEGAL:END -->';

    /**
     * Increment this when the AI prompt changes in a way that should invalidate
     * all existing cache entries (forces fresh AI calls on next publish).
     */
    const PROMPT_VERSION = '1.0';

    /**
     * AI model family identifier included in cache key.
     * Change this when switching to a significantly different model family.
     */
    const MODEL_ID = 'stub-v1';

    /** Maximum age of a cache entry in seconds before it is considered stale (1 year). */
    const CACHE_TTL_SECONDS = 365 * 24 * 3600;

    private string $cacheDir;
    private LegalPackageResolver $resolver;

    /**
     * @param string               $cacheDir  Absolute path to cache directory
     * @param LegalPackageResolver $resolver  Used to provide context about active jurisdiction
     * @param string               $cacheContext Fingerprint of legal sources and processing code
     */
    public function __construct(string $cacheDir, LegalPackageResolver $resolver, private string $cacheContext = '')
    {
        $this->cacheDir = rtrim($cacheDir, '/');
        $this->resolver = $resolver;
    }

    // -------------------------------------------------------------------------
    // Public API
    // -------------------------------------------------------------------------

    /**
     * Scan $content for LEGAL:START/END zones and process each one.
     * Returns the modified markdown with zone markers replaced by tailored content.
     * Non-zone content is passed through untouched.
     *
     * @param string $content         Fully resolved markdown (expressions already evaluated)
     * @param string $jurisdictionKey e.g. "us/ca" - resolved from profile state_abbr
     * @return array{content: string, report: array<int, array>}
     *   'content' - processed markdown ready for R/pandoc
     *   'report'  - per-zone report entries for author-mode provenance logging
     */
    public function processZones(string $content, string $jurisdictionKey): array
    {
        $report = [];
        $processed = preg_replace_callback(
            self::zonePattern(),
            function (array $matches) use ($jurisdictionKey, &$report) {
                $topicHint    = trim($matches[1]);
                $zoneContent  = $matches[2];

                $cacheKey     = $this->makeCacheKey($zoneContent, $topicHint, $jurisdictionKey);
                $cachedResult = $this->getCache($cacheKey);

                if ($cachedResult !== null) {
                    $report[] = [
                        'topic'        => $topicHint,
                        'jurisdiction' => $jurisdictionKey,
                        'source'       => 'cache',
                        'cache_key'    => $cacheKey,
                    ];
                    error_log("⚖️ LegalZone: cache hit for '$topicHint' ($jurisdictionKey)");
                    return $cachedResult;
                }

                // Cache miss - call AI (currently a stub)
                $tailored = $this->callAI($zoneContent, $topicHint, $jurisdictionKey);
                $this->setCache($cacheKey, $tailored, $topicHint, $jurisdictionKey);

                $report[] = [
                    'topic'        => $topicHint,
                    'jurisdiction' => $jurisdictionKey,
                    'source'       => 'ai_generated',
                    'cache_key'    => $cacheKey,
                ];
                error_log("⚖️ LegalZone: AI processed '$topicHint' ($jurisdictionKey), cached as $cacheKey");
                return $tailored;
            },
            $content
        );

        return [
            'content' => $processed ?? $content,
            'report'  => $report,
        ];
    }

    /**
     * Reuse a fully processed master only while its legal-zone cache entries remain current.
     */
    public function prepareWithCache(
        string $content,
        string $jurisdictionKey,
        PublicationPreparationCache $cache,
        string $slot,
        array $dependencies,
        bool $forceRebuild = false
    ): array {
        if ($this->cacheContext !== '' &&
            !hash_equals($this->cacheContext, PublicationPreparationCache::fingerprint($dependencies, []))) {
            throw new \RuntimeException('Legal sources changed during optimization. Publish again.');
        }
        $context = ['content' => hash('sha256', $content), 'jurisdiction' => $jurisdictionKey,
            'legal_context' => $this->cacheContext];
        $dependencyFingerprint = PublicationPreparationCache::fingerprint($dependencies, $context);
        $cachedZones = $this->cachedZoneContent($content, $jurisdictionKey);
        if (!$forceRebuild && $cachedZones !== null) {
            $fingerprint = hash('sha256', $dependencyFingerprint . hash('sha256', $cachedZones));
            $master = $cache->read($slot, $fingerprint);
            if ($master !== null) {
                if ($master !== $cachedZones) {
                    throw new \RuntimeException('The optimized publication cache does not match its legal-zone results.');
                }
                if (!hash_equals($dependencyFingerprint, PublicationPreparationCache::fingerprint($dependencies, $context))) {
                    throw new \RuntimeException('Legal sources changed during optimization. Publish again.');
                }
                return ['content' => $master, 'report' => [], 'cacheHit' => true];
            }
        }

        $result = $this->processZones($content, $jurisdictionKey);
        if ($result['report']) {
            $cachedZones = $this->cachedZoneContent($content, $jurisdictionKey);
            if ($cachedZones === null || $cachedZones !== $result['content']) {
                throw new \RuntimeException('Legal optimization results changed or could not be cached. Publish again.');
            }
            if (!hash_equals($dependencyFingerprint, PublicationPreparationCache::fingerprint($dependencies, $context))) {
                throw new \RuntimeException('Legal sources changed during optimization. Publish again.');
            }
            $fingerprint = hash('sha256', $dependencyFingerprint . hash('sha256', $cachedZones));
            $cache->write($slot, $fingerprint, $result['content']);
        }
        return $result + ['cacheHit' => false];
    }

    private function cachedZoneContent(string $content, string $jurisdictionKey): ?string
    {
        $found = false;
        $missing = false;
        $processed = preg_replace_callback(
            self::zonePattern(),
            function (array $matches) use ($jurisdictionKey, &$found, &$missing): string {
                $found = true;
                $cached = $this->getCache($this->makeCacheKey($matches[2], trim($matches[1]), $jurisdictionKey));
                if ($cached === null) {
                    $missing = true;
                    return $matches[0];
                }
                return $cached;
            },
            $content
        );
        if ($processed === null) throw new \RuntimeException('Cannot inspect legal optimization zones.');
        return $found && !$missing ? $processed : null;
    }

    private static function zonePattern(): string
    {
        return '/' . preg_quote(self::MARKER_START, '/') . '\s+([\w\/\-_]+)\s*-->([\s\S]*?)'
            . preg_quote(self::MARKER_END, '/') . '/m';
    }

    /**
     * Return true if $content contains at least one LEGAL:START zone marker.
     * Cheap pre-check to avoid instantiating this class unnecessarily.
     */
    public static function hasZones(string $content): bool
    {
        return str_contains($content, self::MARKER_START);
    }

    /**
     * Return a summary of all zones found in content (topic hints + positions).
     * Used for author-mode inspection without full processing.
     */
    public function listZones(string $content): array
    {
        $zones = [];
        preg_match_all(
            self::zonePattern(),
            $content,
            $matches,
            PREG_SET_ORDER | PREG_OFFSET_CAPTURE
        );
        foreach ($matches as $m) {
            $topicHint   = trim($m[1][0]);
            $zoneContent = $m[2][0];
            $cacheKey    = 'tbd'; // Would need jurisdiction to compute
            $zones[] = [
                'topic'        => $topicHint,
                'offset'       => $m[0][1],
                'content_len'  => strlen($zoneContent),
            ];
        }
        return $zones;
    }

    // -------------------------------------------------------------------------
    // Cache helpers
    // -------------------------------------------------------------------------

    private function makeCacheKey(string $content, string $topicHint, string $jKey): string
    {
        $raw = implode('|', [
            trim($content),
            $topicHint,
            $jKey,
            self::PROMPT_VERSION,
            self::MODEL_ID,
            $this->cacheContext,
        ]);
        return hash('sha256', $raw);
    }

    private function getCache(string $key): ?string
    {
        $contentFile = $this->cacheDir . '/' . $key . '.md';
        $metaFile    = $this->cacheDir . '/' . $key . '.meta.json';

        if (!file_exists($contentFile) || !file_exists($metaFile)) {
            return null;
        }

        $meta = json_decode(file_get_contents($metaFile), true);
        if (!$meta) {
            return null;
        }

        // Check TTL
        $created = strtotime($meta['created'] ?? '1970-01-01');
        if ((time() - $created) > self::CACHE_TTL_SECONDS) {
            error_log("⚖️ LegalZone: cache expired for key $key");
            return null;
        }

        $cached = file_get_contents($contentFile);
        return ($cached !== false) ? $cached : null;
    }

    private function setCache(string $key, string $content, string $topicHint, string $jKey): void
    {
        if (!is_dir($this->cacheDir)) {
            mkdir($this->cacheDir, 0755, true);
        }

        // Next review due: following January 1
        $nextJan1 = date('Y') + 1 . '-01-01';

        $meta = [
            'key'             => $key,
            'topic'           => $topicHint,
            'jurisdiction'    => $jKey,
            'prompt_version'  => self::PROMPT_VERSION,
            'model_id'        => self::MODEL_ID,
            'created'         => date('Y-m-d\TH:i:s'),
            'next_review_due' => $nextJan1,
        ];

        file_put_contents($this->cacheDir . '/' . $key . '.md',        $content);
        file_put_contents($this->cacheDir . '/' . $key . '.meta.json', json_encode($meta, JSON_PRETTY_PRINT));
    }

    // -------------------------------------------------------------------------
    // AI call (STUB - replace body to connect real provider)
    // -------------------------------------------------------------------------

    /**
     * Call the AI to produce jurisdiction-tailored content for a zone.
     *
     * CURRENT STATUS: STUB. Returns the original content unchanged.
     * The stub logs what it would send so authors can see zone detection is working.
     *
     * TO CONNECT A REAL AI PROVIDER:
     *   1. Replace the stub body with an API call for the selected provider.
     *   2. Update MODEL_ID to reflect the new model family.
     *   3. Increment PROMPT_VERSION to invalidate existing cache entries.
     *   4. Keep the same method signature: string $zoneContent, string $topicHint,
     *      string $jKey -> return string (tailored markdown content).
     *
     * PROMPT GUIDANCE (when implementing):
     *   - Include jurisdiction name and legal context from rules.json.
     *   - Instruct the AI to preserve markdown formatting.
     *   - Ask for jurisdiction-appropriate statute citations where relevant.
     *   - Request the response be at the same reading level and tone as the input.
     *   - Do NOT ask it to add headings or change document structure.
     *
     * @param string $zoneContent The resolved markdown text inside the zone.
     * @param string $topicHint   Topic key hint e.g. "meetings/overview".
     * @param string $jKey        Jurisdiction key e.g. "us/ca".
     * @return string             Tailored markdown content (or original if AI unavailable).
     */
    private function callAI(string $zoneContent, string $topicHint, string $jKey): string
    {
        // STUB: Log what would be sent, return content unchanged.
        error_log("⚖️ LegalZone AI STUB: topic='$topicHint', jurisdiction='$jKey', content_length=" . strlen($zoneContent));
        error_log("⚖️ LegalZone AI STUB: Prompt version=" . self::PROMPT_VERSION . ", Model=" . self::MODEL_ID);
        error_log("⚖️ LegalZone AI STUB: Content preview: " . substr(trim($zoneContent), 0, 120));

        // Return unchanged - stub passes content through so document still renders correctly.
        return trim($zoneContent) . "\n";
    }
}
