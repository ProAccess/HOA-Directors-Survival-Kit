<?php

namespace HOAKit;

/**
 * LegalPackageResolver
 *
 * Resolves jurisdiction-specific legal content (snippets and sections) from a
 * two-tier package hierarchy:
 *
 *   Tier 1 (author layer)  - docs_factory/authorfiles/{user_ID}/legal_packages/
 *   Tier 2 (system base)   - docs_factory/gendocs/legal_packages/
 *
 * Resolution chain for any topic key and jurisdiction (most-specific first):
 *   author:us/ca  → author:us/default → author:global/default
 *   → base:us/ca  → base:us/default  → base:global/default → ""
 *
 * Content classes (determined by file suffix, not by folder):
 *   {topic}.snippet.md  - Class A: short inline insert (a sentence to a paragraph)
 *   {topic}.section.md  - Class B: full section block (multi-paragraph, heading-level content)
 *
 * Topic key format: "category/sub_key"
 *   e.g. "open_meeting/notice_requirement", "corp_structure/quasi_government"
 *
 * Snippet/section files may contain HOA Kit template expressions ({variables}, {ifThen(...)}, etc.)
 * which are evaluated in context at the time the surrounding template is processed.
 *
 * Annual review cadence: January 1 (typical US statute effective date).
 *
 * @see docs_factory/gendocs/legal_packages/manifest.json  - topic key registry
 * @see docs_factory/gendocs/legal_packages/jurisdictions/{country}/{region}/rules.json - version metadata
 */
class LegalPackageResolver
{
    /** @var string Absolute path to author-owned legal packages (highest priority) */
    private string $authorLayerBase;

    /** @var string Absolute path to system-maintained legal packages (fallback) */
    private string $systemLayerBase;

    /**
     * @param string $authorLayerBase  Absolute path to author's legal_packages/ directory
     * @param string $systemLayerBase  Absolute path to system gendocs/legal_packages/ directory
     */
    public function __construct(string $authorLayerBase, string $systemLayerBase)
    {
        $this->authorLayerBase = rtrim($authorLayerBase, '/');
        $this->systemLayerBase = rtrim($systemLayerBase, '/');
    }

    // -------------------------------------------------------------------------
    // Public API - called by TemplateExpressionHandler registered functions
    // -------------------------------------------------------------------------

    /**
     * Resolve legal content using canonical brief/full variants.
     *
     * Canonical key style:
     *   category/topic_key_brief
     *   category/topic_key_full
     *
     * Canonical file style:
     *   category/topic_key_brief.md
     *   category/topic_key_full.md
     *
     * Transitional fallback file style:
     *   category/topic_key.snippet.md
     *   category/topic_key.section.md
     */
    public function content(string $topicKey, string $jKey, string $variant = 'brief', string $fallbackKey = ''): string
    {
        [$baseTopic, $effectiveVariant] = $this->parseTopicVariant($topicKey, $variant);
        if ($effectiveVariant === null) {
            $effectiveVariant = $this->normalizeVariant($variant);
        }
        [$content] = $this->resolveVariant($baseTopic, $effectiveVariant, $jKey);

        if ($content === null && $fallbackKey !== '') {
            [$fallbackBaseTopic, $fallbackVariant] = $this->parseTopicVariant($fallbackKey, $effectiveVariant);
            if ($fallbackVariant === null) {
                $fallbackVariant = $effectiveVariant;
            }
            [$content] = $this->resolveVariant($fallbackBaseTopic, $fallbackVariant, $jKey);
        }

        return $content ?? '';
    }

    /**
     * Resolve and return a snippet (Class A) for the given topic key.
     *
     * @param string $topicKey     e.g. "open_meeting/notice_requirement"
     * @param string $jKey         Jurisdiction key e.g. "us/ca" (from jurisdictionKey())
     * @param string $fallbackKey  Optional explicit fallback topic key if primary not found
     * @return string              Resolved markdown content, or "" if not found anywhere
     */
    public function snippet(string $topicKey, string $jKey, string $fallbackKey = ''): string
    {
        return $this->content($topicKey, $jKey, 'brief', $fallbackKey);
    }

    /**
     * Resolve and return a section (Class B) for the given topic key.
     *
     * @param string $topicKey     e.g. "corp_structure/quasi_government"
     * @param string $jKey         Jurisdiction key e.g. "us/ca"
     * @param string $fallbackKey  Optional explicit fallback topic key
     * @return string              Resolved markdown content, or "" if not found anywhere
     */
    public function section(string $topicKey, string $jKey, string $fallbackKey = ''): string
    {
        return $this->content($topicKey, $jKey, 'full', $fallbackKey);
    }

    /**
     * Return true if any tier has either a snippet or section for this topic+jurisdiction.
     *
     * @param string $topicKey  e.g. "open_meeting/executive_session"
     * @param string $jKey      Jurisdiction key e.g. "us/ca"
     * @return bool
     */
    public function exists(string $topicKey, string $jKey): bool
    {
        [$baseTopic, $detectedVariant] = $this->parseTopicVariant($topicKey, 'brief');

        if ($detectedVariant !== null) {
            [, $path] = $this->resolveVariant($baseTopic, $detectedVariant, $jKey);
            return $path !== null;
        }

        [, $briefPath] = $this->resolveVariant($baseTopic, 'brief', $jKey);
        if ($briefPath !== null) return true;
        [, $fullPath] = $this->resolveVariant($baseTopic, 'full', $jKey);
        return $fullPath !== null;
    }

    /**
     * Return version/effective-date string for the tier that would serve this topic.
     * Format: "us.ca v1.0 eff.2025-01-01" or "not found"
     *
     * @param string $topicKey  e.g. "open_meeting/notice_requirement"
     * @param string $jKey      Jurisdiction key e.g. "us/ca"
     * @return string
     */
    public function version(string $topicKey, string $jKey): string
    {
        $fallbacks = $this->fallbackChain($jKey);
        $layers    = [$this->authorLayerBase, $this->systemLayerBase];
        [$baseTopic, $detectedVariant] = $this->parseTopicVariant($topicKey, 'brief');

        foreach ($layers as $base) {
            foreach ($fallbacks as $fKey) {
                $dir = $base . '/jurisdictions/' . $fKey . '/';
                if ($this->topicExistsAtTier($dir, $baseTopic, $detectedVariant)) {
                    $rulesPath = $dir . 'rules.json';
                    if (file_exists($rulesPath)) {
                        $rules = json_decode(file_get_contents($rulesPath), true) ?? [];
                        $ver   = $rules['version'] ?? '?.?';
                        $eff   = $rules['effective_date'] ?? '';
                        $label = str_replace('/', '.', $fKey) . ' v' . $ver;
                        return $eff ? $label . ' eff.' . $eff : $label;
                    }
                    return str_replace('/', '.', $fKey) . ' v?.?';
                }
            }
        }
        return 'not found';
    }

    /**
     * Map a profile state_abbr (and optional country) to a jurisdiction key path segment.
     *
     * This is the country-aware form. Prefer this over jurisdictionKey() when the
     * profile's country field is available.
     *
     * Fallback semantics:
     *   - Blank country and blank state         → "global/default"
     *   - Blank country + non-blank state       → assumed US (legacy behaviour)
     *   - Known country + known subdivision     → "{country}/{subdivision}"
     *   - Known country + unknown subdivision   → "{country}/default"
     *   - Unknown country                       → "global/default"
     *
     * Resolution is delegated to the central registry in
     * docs_factory/jurisdictions/registry.json (see HOAKit\Jurisdictions).
     *
     * @param string|null $country    Profile country value e.g. "us", "AU", or null
     * @param string|null $stateAbbr  Profile state_abbr value e.g. "CA", "nsw", or null
     * @return string                 e.g. "us/ca", "us/default", "global/default"
     */
    public static function jurisdictionKeyFromProfile(?string $country, ?string $stateAbbr): string
    {
        return Jurisdictions::keyFromProfile($country, $stateAbbr);
    }

    /**
     * Map a profile state_abbr to a jurisdiction key path segment (legacy single-arg form).
     *
     * Retained for back-compat with callers that don't yet pass a country.
     * Behaves as if country were "us": "CA" → "us/ca", unknown US state → "us/default",
     * blank → "global/default".
     *
     * New callers should prefer jurisdictionKeyFromProfile($country, $stateAbbr).
     *
     * @param string $stateAbbr  Profile state_abbr value e.g. "CA"
     * @return string            e.g. "us/ca"
     */
    public static function jurisdictionKey(string $stateAbbr): string
    {
        return Jurisdictions::keyFromProfile(null, $stateAbbr);
    }

    // -------------------------------------------------------------------------
    // Internal helpers
    // -------------------------------------------------------------------------

    /**
     * Build the ordered fallback chain for a jurisdiction key.
     * e.g. "us/ca" → ["us/ca", "us/default", "global/default"]
     */
    private function fallbackChain(string $jKey): array
    {
        $chain  = [$jKey];
        $parts  = explode('/', $jKey, 2);
        $country = $parts[0] ?? 'global';
        $region  = $parts[1] ?? 'default';

        // Add country-level default if not already there
        if ($region !== 'default') {
            $chain[] = $country . '/default';
        }
        // Always end with global default
        if (!in_array('global/default', $chain, true)) {
            $chain[] = 'global/default';
        }
        return array_unique($chain);
    }

    /**
     * Search both tiers, all fallbacks, for a specific topic+suffix file.
     * Returns [content, resolvedPath] or [null, null] if not found anywhere.
     */
    private function resolve(string $topicKey, string $suffix, string $jKey): array
    {
        return $this->resolveAny($topicKey, [$suffix], $jKey);
    }

    /**
     * Search both tiers, all fallbacks, for a specific topic and candidate suffixes.
     * Returns [content, resolvedPath] or [null, null] if not found anywhere.
     */
    private function resolveAny(string $topicKey, array $suffixes, string $jKey): array
    {
        // Sanitize topic key - prevent directory traversal
        $topicKey = $this->sanitizeTopicKey($topicKey);
        if ($topicKey === '') {
            return [null, null];
        }

        $fallbacks = $this->fallbackChain($jKey);
        $layers    = [$this->authorLayerBase, $this->systemLayerBase];

        foreach ($layers as $base) {
            foreach ($fallbacks as $fKey) {
                foreach ($suffixes as $suffix) {
                    $path = $base . '/jurisdictions/' . $fKey . '/' . $topicKey . $suffix;
                    if (file_exists($path) && is_readable($path)) {
                        $content = file_get_contents($path);
                        error_log("⚖️ LegalPackage: resolved '$topicKey$suffix' from: $path");
                        return [$content !== false ? $content : '', $path];
                    }
                }
            }
        }
        error_log("⚖️ LegalPackage: '$topicKey' not found for jurisdiction '$jKey'");
        return [null, null];
    }

    /**
     * Resolve a canonical variant first, then legacy suffix fallback.
     */
    private function resolveVariant(string $baseTopic, string $variant, string $jKey): array
    {
        $variant = $this->normalizeVariant($variant);

        // Canonical: category/topic_key_brief.md or category/topic_key_full.md
        [$content, $path] = $this->resolveAny($baseTopic . '_' . $variant, ['.md'], $jKey);
        if ($path !== null) {
            return [$content, $path];
        }

        // Transitional fallback: explicitly renamed legacy files first,
        // then original legacy suffixes for backward compatibility.
        $legacySuffixes = $variant === 'full'
            ? ['_legacy_section.md', '.section.md']
            : ['_legacy_snippet.md', '.snippet.md'];
        return $this->resolveAny($baseTopic, $legacySuffixes, $jKey);
    }

    /**
     * Parse an optional _brief/_full variant from topic key.
     * Returns [baseTopicKey, detectedVariantOrNull].
     */
    private function parseTopicVariant(string $topicKey, string $defaultVariant = 'brief'): array
    {
        $cleanTopic = $this->sanitizeTopicKey($topicKey);
        if ($cleanTopic === '') {
            return ['', $this->normalizeVariant($defaultVariant)];
        }

        $parts = explode('/', $cleanTopic);
        $last = end($parts);

        if (preg_match('/^(.*)_(brief|full)$/', (string)$last, $m)) {
            $parts[count($parts) - 1] = $m[1];
            return [implode('/', $parts), $this->normalizeVariant($m[2])];
        }

        return [$cleanTopic, null];
    }

    private function normalizeVariant(string $variant): string
    {
        return strtolower(trim($variant)) === 'full' ? 'full' : 'brief';
    }

    private function topicExistsAtTier(string $dir, string $baseTopic, ?string $detectedVariant): bool
    {
        if ($detectedVariant !== null) {
            $variant = $this->normalizeVariant($detectedVariant);
            $canonicalPath = $dir . $baseTopic . '_' . $variant . '.md';
            if (file_exists($canonicalPath)) {
                return true;
            }
            $legacyPaths = $variant === 'full'
                ? [$dir . $baseTopic . '_legacy_section.md', $dir . $baseTopic . '.section.md']
                : [$dir . $baseTopic . '_legacy_snippet.md', $dir . $baseTopic . '.snippet.md'];
            foreach ($legacyPaths as $legacyPath) {
                if (file_exists($legacyPath)) {
                    return true;
                }
            }
            return false;
        }

        $paths = [
            $dir . $baseTopic . '_brief.md',
            $dir . $baseTopic . '_full.md',
            $dir . $baseTopic . '_legacy_snippet.md',
            $dir . $baseTopic . '_legacy_section.md',
            $dir . $baseTopic . '.snippet.md',
            $dir . $baseTopic . '.section.md',
        ];
        foreach ($paths as $path) {
            if (file_exists($path)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Sanitize topic key to prevent directory traversal.
     * Allows: letters, digits, hyphens, underscores, forward slash (single segments only).
     */
    private function sanitizeTopicKey(string $key): string
    {
        // Allow only safe path characters; block .. and absolute paths
        $clean = preg_replace('/[^a-zA-Z0-9_\-\/]/', '', $key);
        // Block traversal attempts
        if (str_contains($clean, '..') || str_starts_with($clean, '/')) {
            error_log("⚠️ LegalPackage: unsafe topic key rejected: '$key'");
            return '';
        }
        return $clean;
    }
}
