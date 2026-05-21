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
    // Write API — additive only. Used by admin tools that grow the registry.
    //
    // All writes are atomic (temp file + rename) and clear the in-memory cache
    // so subsequent reads see the change in the same request.
    // -------------------------------------------------------------------------

    /**
     * Add a new country entry to the registry.
     *
     * @param string $countryCode  ISO 3166-1 alpha-2 (case-insensitive). Lowercased on save.
     * @param string $label        Human-readable country name (required, non-empty).
     * @return string              The normalized country code that was written.
     * @throws \InvalidArgumentException  On invalid inputs.
     * @throws \RuntimeException          On already-exists or write failure.
     */
    public static function addCountry(string $countryCode, string $label): string
    {
        $cc    = self::normalizeKey($countryCode);
        $label = trim($label);

        if (!preg_match('/^[a-z]{2}$/', $cc)) {
            throw new \InvalidArgumentException(
                "Country code must be exactly 2 ASCII letters (ISO 3166-1 alpha-2); got '$countryCode'."
            );
        }
        if ($label === '') {
            throw new \InvalidArgumentException("Country label is required.");
        }

        $registry = self::load();
        if (isset($registry['countries'][$cc])) {
            throw new \RuntimeException("Country '$cc' is already registered.");
        }

        $registry['countries'][$cc] = [
            'label'        => $label,
            'subdivisions' => new \stdClass(), // emits {} not [] in JSON
        ];
        self::saveAndReload($registry);
        return $cc;
    }

    /**
     * Add a new subdivision entry under an existing country.
     *
     * @param string $countryCode  Existing ISO 3166-1 alpha-2 country code.
     * @param string $subCode      ISO 3166-2 subdivision code (country prefix stripped).
     *                             Lowercased on save. 1–4 alphanumeric characters.
     * @param string $label        Human-readable subdivision name (required).
     * @param string $iso3166_2    Full ISO 3166-2 identifier, e.g. "US-CA". Optional but
     *                             recommended.
     * @return string              The normalized "country/sub" key written.
     * @throws \InvalidArgumentException  On invalid inputs.
     * @throws \RuntimeException          On unknown country, already-exists, or write failure.
     */
    public static function addSubdivision(
        string $countryCode,
        string $subCode,
        string $label,
        string $iso3166_2 = ''
    ): string {
        $cc    = self::normalizeKey($countryCode);
        $sub   = self::normalizeKey($subCode);
        $label = trim($label);
        $iso   = trim($iso3166_2);

        if (!preg_match('/^[a-z]{2}$/', $cc)) {
            throw new \InvalidArgumentException(
                "Country code must be exactly 2 ASCII letters; got '$countryCode'."
            );
        }
        if (!preg_match('/^[a-z0-9]{1,4}$/', $sub)) {
            throw new \InvalidArgumentException(
                "Subdivision code must be 1–4 alphanumeric characters; got '$subCode'."
            );
        }
        if ($label === '') {
            throw new \InvalidArgumentException("Subdivision label is required.");
        }
        if ($iso !== '' && !preg_match('/^[A-Z]{2}-[A-Z0-9]{1,4}$/', $iso)) {
            throw new \InvalidArgumentException(
                "ISO 3166-2 must look like 'US-CA' or 'SA-01'; got '$iso3166_2'."
            );
        }

        $registry = self::load();
        if (!isset($registry['countries'][$cc])) {
            throw new \RuntimeException(
                "Country '$cc' is not registered. Add it before adding subdivisions."
            );
        }
        if (isset($registry['countries'][$cc]['subdivisions'][$sub])) {
            throw new \RuntimeException("Subdivision '$cc/$sub' is already registered.");
        }

        // Coerce subdivisions to a mutable array if it was previously empty {} → stdClass.
        $existingSubs = $registry['countries'][$cc]['subdivisions'] ?? [];
        if (!is_array($existingSubs)) {
            $existingSubs = [];
        }

        $entry = ['label' => $label];
        if ($iso !== '') {
            $entry['iso_3166_2'] = $iso;
        }
        $existingSubs[$sub] = $entry;
        $registry['countries'][$cc]['subdivisions'] = $existingSubs;

        self::saveAndReload($registry);
        return $cc . '/' . $sub;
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
     * Resolve the registry file path (respects the test override).
     */
    private static function registryPath(): string
    {
        return self::$registryPathOverride
            ?? \dirname(__DIR__) . '/jurisdictions/registry.json';
    }

    /**
     * Atomically save the registry to disk, then refresh the in-memory cache.
     * Writes to a sibling temp file and renames into place — partial writes
     * cannot leave the registry corrupt.
     *
     * @throws \RuntimeException  On write or rename failure.
     */
    private static function saveAndReload(array $registry): void
    {
        $path = self::registryPath();
        $dir  = \dirname($path);
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException("Cannot create registry directory: $dir");
        }
        if (file_exists($path) && !is_writable($path)) {
            throw new \RuntimeException("Registry file not writable: $path");
        }

        $json = json_encode(
            $registry,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        );
        if ($json === false) {
            throw new \RuntimeException("Could not encode registry to JSON: " . json_last_error_msg());
        }

        $tmp = $path . '.tmp.' . bin2hex(random_bytes(4));
        if (file_put_contents($tmp, $json . "\n", LOCK_EX) === false) {
            throw new \RuntimeException("Could not write temp registry file: $tmp");
        }
        if (!rename($tmp, $path)) {
            @unlink($tmp);
            throw new \RuntimeException("Could not move temp file into place: $path");
        }

        // Force reload on next read.
        self::$registry = null;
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
