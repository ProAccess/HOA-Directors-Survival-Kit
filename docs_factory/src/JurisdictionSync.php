<?php

namespace HOAKit;

/**
 * JurisdictionSync — runs the data pipeline that keeps profile-form dropdowns
 * (docs_factory/formfields.json) in sync with the jurisdiction registry
 * (docs_factory/jurisdictions/registry.json).
 *
 * Two stages:
 *
 *   1. regenerateOptionFiles($outputDir)
 *      Reads the registry and writes per-country and merged dropdown option
 *      blocks (the same files generate_jurisdiction_options.php produces).
 *
 *   2. applyToFormfields($formfieldsPath, $generatedDir)
 *      Splices the generated blocks into the four jurisdiction-aware fields in
 *      formfields.json (the same change apply_jurisdiction_options_to_formfields.php
 *      makes). Creates a timestamped backup before overwriting.
 *
 * Both stages are also exposed via the CLI scripts in docs_factory/utilities/.
 *
 * @see docs_factory/utilities/generate_jurisdiction_options.php
 * @see docs_factory/utilities/apply_jurisdiction_options_to_formfields.php
 */
class JurisdictionSync
{
    /**
     * Default output directory for generated option files (under docs_factory/).
     */
    public static function defaultGeneratedDir(): string
    {
        return \dirname(__DIR__) . '/jurisdictions/generated';
    }

    /**
     * Default path to formfields.json.
     */
    public static function defaultFormfieldsPath(): string
    {
        return \dirname(__DIR__) . '/formfields.json';
    }

    // -------------------------------------------------------------------------
    // Stage 1 — emit generated option JSON files
    // -------------------------------------------------------------------------

    /**
     * Regenerate all dropdown option files from the registry.
     *
     * @param string|null $outputDir  Override target directory. Default: docs_factory/jurisdictions/generated.
     * @return array<string,string>   Map: filename → full path, for every file written.
     * @throws \RuntimeException      On directory or write failure.
     */
    public static function regenerateOptionFiles(?string $outputDir = null): array
    {
        $dir = $outputDir ?? self::defaultGeneratedDir();
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException("Cannot create output directory: $dir");
        }

        $countryMap = Jurisdictions::countries(); // sorted by label
        $written    = [];

        // 1a. Per-country state files
        foreach (array_keys($countryMap) as $cc) {
            $subs = Jurisdictions::subdivisions($cc);
            if (empty($subs)) continue;

            self::writeJson(
                $dir . '/' . $cc . '_state_abbr_options.json',
                self::buildStateBlock($subs),
                $written
            );
            self::writeJson(
                $dir . '/' . $cc . '_mg_state_abbr_options.json',
                self::buildMgStateBlock($subs),
                $written
            );
        }

        // 1b. Merged state blocks (country-grouped, for `depends_on` dropdowns)
        $mergedState = [
            '_select_column' => 2,
            '_record_column' => 0,
        ];
        $mergedMg = [
            '_select_column' => 2,
            '_record_column' => 0,
        ];
        foreach (array_keys($countryMap) as $cc) {
            $subs = Jurisdictions::subdivisions($cc);
            if (empty($subs)) continue;

            $inner = self::buildStateBlock($subs);
            unset($inner['_select_column'], $inner['_record_column']);
            $mergedState[$cc] = $inner;

            $innerMg = self::buildMgStateBlock($subs);
            unset($innerMg['_select_column'], $innerMg['_record_column']);
            $mergedMg[$cc] = $innerMg;
        }
        self::writeJson($dir . '/state_abbr_options.merged.json',    $mergedState, $written);
        self::writeJson($dir . '/mg_state_abbr_options.merged.json', $mergedMg,    $written);

        // 1c. Country dropdowns
        $countryBlock = [
            '_select_column' => 2,
            '_record_column' => 0,
        ];
        $mgCountryBlock = [
            '_select_column' => 2,
            '_record_column' => 0,
        ];
        foreach ($countryMap as $cc => $label) {
            $entry = [
                'option_labels' => [$label, '{_column[0]} - {_column[1]}'],
            ];
            $countryBlock[$cc] = $entry + [
                'auto_fills' => [
                    [
                        'source_column' => 0,
                        'dest_field'    => 'mg_country',
                    ],
                ],
            ];
            $mgCountryBlock[$cc] = $entry;
        }
        self::writeJson($dir . '/country_options.json',    $countryBlock,   $written);
        self::writeJson($dir . '/mg_country_options.json', $mgCountryBlock, $written);

        return $written;
    }

    // -------------------------------------------------------------------------
    // Stage 2 — splice generated blocks into formfields.json
    // -------------------------------------------------------------------------

    /**
     * Apply the generated option blocks to formfields.json. Idempotent.
     * Creates a timestamped .bak of formfields.json before writing.
     *
     * @param string|null $formfieldsPath  Override formfields.json path.
     * @param string|null $generatedDir    Override generated/ directory.
     * @return array{path:string, backup:string, bytes:int}
     * @throws \RuntimeException on read/parse/write failure
     */
    public static function applyToFormfields(
        ?string $formfieldsPath = null,
        ?string $generatedDir = null
    ): array {
        $formfieldsPath = $formfieldsPath ?? self::defaultFormfieldsPath();
        $generatedDir   = $generatedDir   ?? self::defaultGeneratedDir();

        if (!is_file($formfieldsPath)) {
            throw new \RuntimeException("Not found: $formfieldsPath");
        }
        $data = json_decode(file_get_contents($formfieldsPath), true);
        if (!is_array($data)) {
            throw new \RuntimeException("Could not parse formfields.json");
        }

        $countryOpts       = self::loadGenerated($generatedDir, 'country_options.json');
        $mgCountryOpts     = self::loadGenerated($generatedDir, 'mg_country_options.json');
        $stateMergedOpts   = self::loadGenerated($generatedDir, 'state_abbr_options.merged.json');
        $mgStateMergedOpts = self::loadGenerated($generatedDir, 'mg_state_abbr_options.merged.json');

        $located = ['country' => null, 'state_abbr' => null, 'mg_country' => null, 'mg_state_abbr' => null];
        foreach ($data as $sectionKey => $section) {
            if (!is_array($section)) continue;
            foreach (array_keys($located) as $fname) {
                if (isset($section[$fname]) && is_array($section[$fname])) {
                    $located[$fname] = $sectionKey;
                }
            }
        }
        foreach ($located as $f => $s) {
            if ($s === null) {
                throw new \RuntimeException("Could not find field `$f` in any section of formfields.json");
            }
        }

        $data[$located['country']]['country'] = self::makeCountryField(
            $data[$located['country']]['country'],
            $countryOpts
        );
        $data[$located['mg_country']]['mg_country'] = self::makeCountryField(
            $data[$located['mg_country']]['mg_country'],
            $mgCountryOpts
        );
        $data[$located['state_abbr']]['state_abbr'] = self::makeStateField(
            $data[$located['state_abbr']]['state_abbr'],
            $stateMergedOpts,
            'country'
        );
        $data[$located['mg_state_abbr']]['mg_state_abbr'] = self::makeStateField(
            $data[$located['mg_state_abbr']]['mg_state_abbr'],
            $mgStateMergedOpts,
            'mg_country'
        );

        // Serialize with 2-space indentation to match existing style.
        $pretty4 = json_encode(
            $data,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        );
        if ($pretty4 === false) {
            throw new \RuntimeException("json_encode failed: " . json_last_error_msg());
        }
        $pretty2 = preg_replace_callback(
            '/^( +)/m',
            fn($m) => str_repeat(' ', (int)(strlen($m[1]) / 4) * 2),
            $pretty4
        );

        $backup = $formfieldsPath . '.bak-' . date('Ymd-His');
        if (!copy($formfieldsPath, $backup)) {
            throw new \RuntimeException("Could not create backup at $backup");
        }
        if (file_put_contents($formfieldsPath, $pretty2 . "\n") === false) {
            throw new \RuntimeException("Could not write formfields.json");
        }

        return [
            'path'   => $formfieldsPath,
            'backup' => $backup,
            'bytes'  => strlen($pretty2) + 1,
        ];
    }

    /**
     * Convenience: run regenerate + apply in one call. Used by the admin add-jurisdiction flow.
     *
     * @return array  Combined report.
     * @throws \RuntimeException
     */
    public static function syncAll(): array
    {
        $generated = self::regenerateOptionFiles();
        $applied   = self::applyToFormfields();
        return [
            'generated_files' => array_keys($generated),
            'formfields'      => $applied,
        ];
    }

    // -------------------------------------------------------------------------
    // Internal builders
    // -------------------------------------------------------------------------

    /**
     * Per-country state_abbr options block (HOA side).
     *
     * @param array<string,string> $subs  subdivision code => label
     */
    private static function buildStateBlock(array $subs): array
    {
        $block = ['_select_column' => 2, '_record_column' => 0];
        foreach ($subs as $subCode => $subLabel) {
            $key = strtoupper($subCode);
            $block[$key] = [
                'option_labels' => [$subLabel, '{_column[0]} - {_column[1]}'],
                'auto_fills'    => [
                    ['source_column' => 1,   'dest_field' => 'state',           'overwrite' => true],
                    ['source_column' => 0,   'dest_field' => 'mg_state_abbrev'],
                    ['source_column' => '1', 'dest_field' => 'mg_state'],
                ],
            ];
        }
        return $block;
    }

    /**
     * Per-country mg_state_abbr options block (management side; mirror).
     */
    private static function buildMgStateBlock(array $subs): array
    {
        $block = ['_select_column' => 2, '_record_column' => 0];
        foreach ($subs as $subCode => $subLabel) {
            $key = strtoupper($subCode);
            $block[$key] = [
                'option_labels' => [$subLabel, '{_column[0]} - {_column[1]}'],
                'auto_fills'    => [
                    ['source_column' => 1, 'dest_field' => 'mg_state', 'overwrite' => true],
                ],
            ];
        }
        return $block;
    }

    /**
     * Help text used on both country / mg_country fields. Identical text by design.
     */
    private const COUNTRY_HLP_MSG =
    "The country in which {ifThen(lengthOf(assn_name) > 2, assn_name + \" \", \"your association\")} is physically located. Selecting a different country adjusts the list of regions available in the State/Region dropdown.";

    private static function makeCountryField(array $existing, array $generatedOpts): array
    {
        $out = $existing;
        $out['type']          = 'select_smart';
        $out['placeholder']   = $existing['placeholder']   ?? 'Country';
        $out['width']         = $existing['width']         ?? 'cf_size_medium';
        $out['default_value'] = $existing['default_value'] ?? 'us';
        $out['hlpMsg']        = self::COUNTRY_HLP_MSG;
        $out['options']       = $generatedOpts;
        unset($out['select']);    // legacy CSV pipeline reference
        unset($out['errCheck']);  // dropdown enforces validity
        return $out;
    }

    private static function makeStateField(array $existing, array $generatedOpts, string $parentName): array
    {
        $out = $existing;
        $out['type']          = 'select_smart';
        $out['placeholder']   = $existing['placeholder']   ?? 'State abbrev';
        $out['width']         = $existing['width']         ?? 'cf_size_small';
        $out['depends_on']    = $parentName;
        $out['default_value'] = $existing['default_value'] ?? '';
        $out['options']       = $generatedOpts;
        unset($out['select']);
        return $out;
    }

    private static function writeJson(string $path, array $data, array &$written): void
    {
        $json = json_encode(
            $data,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        );
        if ($json === false || file_put_contents($path, $json . "\n") === false) {
            throw new \RuntimeException("Could not write $path");
        }
        $written[basename($path)] = $path;
    }

    private static function loadGenerated(string $dir, string $name): array
    {
        $path = $dir . '/' . $name;
        if (!is_file($path)) {
            throw new \RuntimeException("Missing generated file: $path (run regenerateOptionFiles first)");
        }
        $arr = json_decode(file_get_contents($path), true);
        if (!is_array($arr)) {
            throw new \RuntimeException("Could not parse $path");
        }
        return $arr;
    }
}
