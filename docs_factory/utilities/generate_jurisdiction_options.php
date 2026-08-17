<?php

/**
 * generate_jurisdiction_options.php
 *
 * Regenerate the dropdown `options` blocks embedded in formfields.json from
 * docs_factory/jurisdictions/registry.json (the single source of truth for
 * jurisdiction identifiers — see HOAKit\Jurisdictions).
 *
 * Replaces the deprecated CSV-driven workflow under
 *   docs_factory/utilities/selection_options_update for development/
 *
 * Output files (overwritten on each run), written to
 * docs_factory/jurisdictions/generated/:
 *
 *   Per-country state blocks (for reference / single-country use):
 *     {country}_state_abbr_options.json
 *     {country}_mg_state_abbr_options.json
 *
 *   Merged country-grouped state blocks (for the dependent-dropdown UX —
 *   the form's state_abbr / mg_state_abbr fields use `depends_on: "country"`
 *   and select_smart looks options up via the chosen country code):
 *     state_abbr_options.merged.json
 *     mg_state_abbr_options.merged.json
 *
 *   Country dropdowns (for the form's country / mg_country fields):
 *     country_options.json
 *     mg_country_options.json
 *
 * The author then splices these blocks into the corresponding `options` objects
 * in docs_factory/formfields.json.
 *
 * The output preserves the legacy "select_smart" runtime contract:
 *   - "_select_column" / "_record_column" describe the synthetic column layout
 *     so existing Vue logic in profiler_form.php continues to work unchanged.
 *   - State columns are:
 *       [0] subdivision code (uppercase, e.g. "CA")
 *       [1] subdivision label              (e.g. "California")
 *       [2] display string                 (e.g. "CA - California")
 *   - Country columns are:
 *       [0] country code (lowercase, e.g. "us")
 *       [1] country label                  (e.g. "United States")
 *       [2] display string                 (e.g. "us - United States")
 *
 * Usage:
 *   php docs_factory/utilities/generate_jurisdiction_options.php           # all
 *   php docs_factory/utilities/generate_jurisdiction_options.php us au     # subset
 *
 * Country dropdowns and merged state blocks always cover ALL registered
 * countries — country/subset arguments only affect the per-country files.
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
$countryMap         = Jurisdictions::countries(); // sorted by label

if (empty($requestedCountries)) {
    $perCountryCodes = array_keys($countryMap);
} else {
    $perCountryCodes = array_map('strtolower', $requestedCountries);
}

/**
 * Build a per-country state_abbr options block (HOA side: autofills both
 * `state` and the management mirror fields).
 *
 * @param array<string,string> $subs  subdivision code => label
 */
function buildStateBlock(array $subs): array
{
    $block = [
        '_select_column' => 2,
        '_record_column' => 0,
    ];
    foreach ($subs as $subCode => $subLabel) {
        $key = strtoupper($subCode); // traditional uppercase storage
        $block[$key] = [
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
    return $block;
}

/**
 * Build a per-country mg_state_abbr options block (management side: autofills
 * `mg_state` only).
 *
 * @param array<string,string> $subs  subdivision code => label
 */
function buildMgStateBlock(array $subs): array
{
    $block = [
        '_select_column' => 2,
        '_record_column' => 0,
    ];
    foreach ($subs as $subCode => $subLabel) {
        $key = strtoupper($subCode);
        $block[$key] = [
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
    return $block;
}

/** Write JSON to disk with pretty-printing + trailing newline. */
function writeJson(string $path, array $data): void
{
    file_put_contents(
        $path,
        json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n"
    );
}

// -----------------------------------------------------------------------------
// 1. Per-country state files (for inspection or single-country splicing)
// -----------------------------------------------------------------------------
$written = 0;
foreach ($perCountryCodes as $cc) {
    if (!isset($countryMap[$cc])) {
        fwrite(STDERR, "Skipping unknown country: $cc\n");
        continue;
    }
    $subs = Jurisdictions::subdivisions($cc);
    if (empty($subs)) {
        fwrite(STDERR, "No subdivisions registered for $cc; skipping.\n");
        continue;
    }

    $statePath = $outputDir . '/' . $cc . '_state_abbr_options.json';
    $mgPath    = $outputDir . '/' . $cc . '_mg_state_abbr_options.json';

    writeJson($statePath, buildStateBlock($subs));
    writeJson($mgPath,    buildMgStateBlock($subs));

    printf(
        "Per-country: %s (%d subdivisions) → %s, %s\n",
        $countryMap[$cc],
        count($subs),
        basename($statePath),
        basename($mgPath)
    );
    $written += 2;
}

// -----------------------------------------------------------------------------
// 2. Merged state blocks — country-grouped, used with `depends_on: "country"`
//
// Shape:
//   {
//     "_select_column": 2,
//     "_record_column": 0,
//     "us": { "AL": {...}, "CA": {...}, ... },
//     "au": { "NSW": {...}, "VIC": {...}, ... },
//     ...
//   }
//
// The select_smart runtime, when the field has `depends_on: "country"`, picks
// the inner object via the current country code instead of using the top-level
// options directly.
// -----------------------------------------------------------------------------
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

    // Per-country inner blocks omit the column header keys — those live on the
    // outer block. We just need the state entries.
    $inner = buildStateBlock($subs);
    unset($inner['_select_column'], $inner['_record_column']);
    $mergedState[$cc] = $inner;

    $innerMg = buildMgStateBlock($subs);
    unset($innerMg['_select_column'], $innerMg['_record_column']);
    $mergedMg[$cc] = $innerMg;
}

$mergedStatePath = $outputDir . '/state_abbr_options.merged.json';
$mergedMgPath    = $outputDir . '/mg_state_abbr_options.merged.json';
writeJson($mergedStatePath, $mergedState);
writeJson($mergedMgPath,    $mergedMg);
printf(
    "Merged:      %d countries → %s, %s\n",
    count($countryMap),
    basename($mergedStatePath),
    basename($mergedMgPath)
);
$written += 2;

// -----------------------------------------------------------------------------
// 3. Country dropdowns
//
// Shape (analogous to state_abbr but with a single flat options table):
//   {
//     "_select_column": 2,
//     "_record_column": 0,
//     "us": {
//       "option_labels": ["United States", "{_column[0]} - {_column[1]}"],
//       "auto_fills": [ { "source_column": 0, "dest_field": "mg_country" } ]
//     },
//     ...
//   }
//
// The mg_country block is the same minus the autofill (it mirrors, it doesn't
// drive).
// -----------------------------------------------------------------------------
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
        'option_labels' => [
            $label,
            '{_column[0]} - {_column[1]}',
        ],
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

$countryPath   = $outputDir . '/country_options.json';
$mgCountryPath = $outputDir . '/mg_country_options.json';
writeJson($countryPath,   $countryBlock);
writeJson($mgCountryPath, $mgCountryBlock);
printf(
    "Countries:   %d entries → %s, %s\n",
    count($countryMap),
    basename($countryPath),
    basename($mgCountryPath)
);
$written += 2;

printf("\nWrote %d file(s) to %s\n", $written, $outputDir);
