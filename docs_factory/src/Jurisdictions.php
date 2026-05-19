<?php

namespace HOAKit;

/**
 * Jurisdictions — single source of truth for country/subdivision identification.
 *
 * Backed by docs_factory/jurisdictions/registry.json, which follows ISO 3166:
 *   - Country keys: ISO 3166-1 alpha-2 (lowercase). Example: 'us', 'au', 'ca'.
 *   - Subdivision keys: ISO 3166-2 subdivision code with the country prefix stripped,
 *     lowercased. Example: 'ca' (US-CA), 'nsw' (AU-NSW).
 *
 * A "jurisdiction key" string is "{country}/{subdivision}" and is the same value
 * used to locate folders under docs_factory/gendocs/legal_packages/jurisdictions/.
 *
 * This class replaces the static $stateKeyMap previously in LegalPackageResolver
 * and is used by:
 *   - LegalPackageResolver (resolves jurisdiction-specific legal content)
 *   - TemplateExpressionHandler (legalSnippet / legalSection / legalExists / legalVersion)
 *   - Profile form rendering (country / state dropdowns sourced from this registry)
 *
 * Fallback semantics for keyFromProfile():
 *   - Blank country and blank stateAbbr        → "global/default"
 *   - Known country/subdivision                → "{country}/{subdivision}" (e.g. "us/ca")
 *   - Known country, unknown subdivision       → "{country}/default"        (e.g. "us/default")
 *   - Unknown country                          → "global/default"
 *   - Blank country with non-blank stateAbbr   → legacy US fallback (back-compat for
 *                                                callers that only pass state_abbr)
 *
 * All inputs are normalized to lowercase. Unicode is not expected in country or
 * subdivision codes.
 */
class Jurisdictions
{
    /** @var array<string, mixed>|null  Lazy-loaded registry contents. */
    private static ?array $registry = null;

    /** @var string|null  Override registry path (primarily for tests). */
    private static ?string $registryPathOverride = null;

    /**
     * Resolve a jurisdiction key from a profile's country and state_abbr fields.
     *
     * @param string|null $country    e.g. "us", "US", or null/'' if not yet known
     * @param string|null $stateAbbr  e.g. "CA", "ca", "NSW", or null/'' if not known
     * @return string                 "us/ca" | "us/default" | "global/default"
     */
    public static function keyFromProfile(?string $country, ?string $stateAbbr): string
    {
        $cc  = self::normalizeKey($country);
        $sub = self::normalizeKey($stateAbbr);

        // Nothing to work with.
        if ($cc === '' && $sub === '') {
            return 'global/default';
        }

        // Back-compat: legacy callers pass only state_abbr (no country). Try US.
        if ($cc === '' && $sub !== '') {
            $cc = 'us';
        }

        $registry = self::load();
        $country  = $registry['countries'][$cc] ?? null;

        // Unknown country → global default. We do NOT silently fall through to
        // some other country that happens to share a subdivision code.
        if ($country === null) {
            return 'global/default';
        }

        if ($sub !== '' && isset($country['subdivisions'][$sub])) {
            return $cc . '/' . $sub;
        }

        return $cc . '/default';
    }

    /**
     * Display label for a country code, or '' if unknown.
     */
    public static function countryLabel(?string $country): string
    {
        $cc = self::normalizeKey($country);
        $registry = self::load();
        return (string)($registry['countries'][$cc]['label'] ?? '');
    }

    /**
     * Display label for a subdivision, or '' if unknown.
     */
    public static function subdivisionLabel(?string $country, ?string $stateAbbr): string
    {
        $cc  = self::normalizeKey($country);
        $sub = self::normalizeKey($stateAbbr);
        $registry = self::load();
        return (string)($registry['countries'][$cc]['subdivisions'][$sub]['label'] ?? '');
    }

    /**
     * List all known countries.
     *
     * @return array<string, string>  Map of country code → label, sorted by label.
     */
    public static function countries(): array
    {
        $registry = self::load();
        $out = [];
        foreach (($registry['countries'] ?? []) as $code => $entry) {
            $out[$code] = (string)($entry['label'] ?? $code);
        }
        asort($out, SORT_NATURAL | SORT_FLAG_CASE);
        return $out;
    }

    /**
     * List subdivisions for a given country.
     *
     * @return array<string, string>  Map of subdivision code → label, sorted by label.
     */
    public static function subdivisions(?string $country): array
    {
        $cc = self::normalizeKey($country);
        $registry = self::load();
        $subs = $registry['countries'][$cc]['subdivisions'] ?? [];
        $out = [];
        foreach ($subs as $code => $entry) {
            $out[(string)$code] = (string)($entry['label'] ?? $code);
        }
        asort($out, SORT_NATURAL | SORT_FLAG_CASE);
        return $out;
    }

    /**
     * True if the country code is registered.
     */
    public static function isKnownCountry(?string $country): bool
    {
        $cc = self::normalizeKey($country);
        $registry = self::load();
        return $cc !== '' && isset($registry['countries'][$cc]);
    }

    /**
     * True if the country/subdivision pair is registered.
     */
    public static function isKnownSubdivision(?string $country, ?string $stateAbbr): bool
    {
        $cc  = self::normalizeKey($country);
        $sub = self::normalizeKey($stateAbbr);
        $registry = self::load();
        return $cc !== '' && $sub !== ''
            && isset($registry['countries'][$cc]['subdivisions'][$sub]);
    }

    /**
     * Override the registry file path. Intended for tests only.
     * Pass null to restore the default path.
     */
    public static function setRegistryPath(?string $absolutePath): void
    {
        self::$registryPathOverride = $absolutePath;
        self::$registry = null; // force reload
    }

    // -------------------------------------------------------------------------
    // Internal
    // -------------------------------------------------------------------------

    /**
     * Lazy-load and cache the registry. Returns an empty skeleton on any failure
     * so callers can keep functioning (and just resolve to "global/default").
     *
     * @return array<string, mixed>
     */
    private static function load(): array
    {
        if (self::$registry !== null) {
            return self::$registry;
        }

        $path = self::$registryPathOverride
            ?? \dirname(__DIR__) . '/jurisdictions/registry.json';

        if (!is_file($path) || !is_readable($path)) {
            self::$registry = ['countries' => []];
            return self::$registry;
        }

        $raw = file_get_contents($path);
        $data = is_string($raw) ? json_decode($raw, true) : null;

        if (!is_array($data) || !isset($data['countries']) || !is_array($data['countries'])) {
            self::$registry = ['countries' => []];
            return self::$registry;
        }

        self::$registry = $data;
        return self::$registry;
    }

    /**
     * Lowercase + trim. Returns '' for null.
     */
    private static function normalizeKey(?string $value): string
    {
        if ($value === null) return '';
        return strtolower(trim($value));
    }
}
