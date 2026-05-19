<?php

/**
 * generate_jurisdiction_options.php
 *
 * Regenerate the per-state `options` block(s) embedded in formfields.json from
 * docs_factory/jurisdictions/registry.json (the single source of truth for
 * jurisdiction identifiers — see HOAKit\Jurisdictions).
 *
 * Replaces the deprecated CSV-driven workflow under
 *   docs_factory/utilities/selection_options_update for development/
 *
 * Output files (overwritten on each run):
 *   docs_factory/jurisdictions/generated/{country}_state_abbr_options.json
 *   docs_factory/jurisdictions/generated/{country}_mg_state_abbr_options.json
 *
 * The author then splices the desired country's block into the corresponding
 * field's `options` object in docs_factory/formfields.json.
 *
 * The output preserves the legacy "select_smart" runtime contract:
 *   - "_select_column" / "_record_column" describe the synthetic column layout
 *     so existing Vue logic in profiler_form.php continues to work unchanged.
 *   - Synthetic columns are:
 *       [0] subdivision code (uppercase, e.g. "CA")
 *       [1] subdivision label             (e.g. "California")
 *       [2] display string                 (e.g. "CA - California")
 *
 * Usage:
 *   /Applications/MAMP/bin/php/php8.4.17/bin/php docs_factory/utilities/generate_jurisdiction_options.php
 *   /Applications/MAMP/bin/php/php8.4.17/bin/php docs_factory/utilities/generate_jurisdiction_options.php us
 *
 * With no argument, all registered countries are regenerated.
 */

require __DIR__ . '/../../vendor/autoload.php';

use HOAKit\Jurisdictions;

$projectRoot = dirname(__DIR__, 2);
$outputDir   = $projectRoot . '/docs_factory/jurisdictions/generated';

if (!is_dir($outputDir) && !mkdir($outputDir, 0775, true) && !is_dir($outputDir)) {
    fwrite(STDERR, "Cannot create output directory: $outputDir\n");
    exit(1);
}

$requestedCountries = array_slice($argv, 1);
$countryMap         = Jurisdictions::countries();

if (empty($requestedCountries)) {
    $countryCodes = array_keys($countryMap);
} else {
    $countryCodes = array_map('strtolower', $requestedCountries);
}

$written = 0;
foreach ($countryCodes as $cc) {
    if (!isset($countryMap[$cc])) {
        fwrite(STDERR, "Skipping unknown country: $cc\n");
        continue;
    }

    $countryLabel = $countryMap[$cc];
    $subs         = Jurisdictions::subdivisions($cc); // sorted by label

    if (empty($subs)) {
        fwrite(STDERR, "No subdivisions registered for $cc; skipping.\n");
        continue;
    }

    // ---- HOA-side block: state_abbr (autofills both `state` and management mirror) ----
    $stateBlock = [
        '_select_column' => 2,
        '_record_column' => 0,
    ];
    foreach ($subs as $subCode => $subLabel) {
        $codeForRecord = strtoupper($subCode); // preserve traditional uppercase storage
        $stateBlock[$codeForRecord] = [
            'option_labels' => [
                $subLabel,
                '{_column[0]} - {_column[1]}',
            ],
            'auto_fills' => [
                [
                    'source_column' => 1,
                    'dest_field'    => 'state',
                    'overwrite'     => true,
                ],
                [
                    'source_column' => 0,
                    'dest_field'    => 'mg_state_abbrev',
                ],
                [
                    'source_column' => '1',
                    'dest_field'    => 'mg_state',
                ],
            ],
        ];
    }

    // ---- Management-side block: mg_state_abbr (autofills `mg_state` only) ----
    $mgBlock = [
        '_select_column' => 2,
        '_record_column' => 0,
    ];
    foreach ($subs as $subCode => $subLabel) {
        $codeForRecord = strtoupper($subCode);
        $mgBlock[$codeForRecord] = [
            'option_labels' => [
                $subLabel,
                '{_column[0]} - {_column[1]}',
            ],
            'auto_fills' => [
                [
                    'source_column' => 1,
                    'dest_field'    => 'mg_state',
                    'overwrite'     => true,
                ],
            ],
        ];
    }

    $statePath = $outputDir . '/' . $cc . '_state_abbr_options.json';
    $mgPath    = $outputDir . '/' . $cc . '_mg_state_abbr_options.json';

    file_put_contents(
        $statePath,
        json_encode($stateBlock, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n"
    );
    file_put_contents(
        $mgPath,
        json_encode($mgBlock, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n"
    );

    printf(
        "Generated %s (%d subdivisions): %s, %s\n",
        $countryLabel,
        count($subs),
        basename($statePath),
        basename($mgPath)
    );
    $written += 2;
}

printf("\nWrote %d file(s) to %s\n", $written, $outputDir);
