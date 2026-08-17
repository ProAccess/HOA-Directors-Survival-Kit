<?php

/**
 * apply_jurisdiction_options_to_formfields.php
 *
 * One-shot, idempotent splicer that injects the registry-driven dropdown
 * `options` blocks (produced by generate_jurisdiction_options.php) into
 * docs_factory/formfields.json for the four jurisdiction-aware fields:
 *
 *   - country         (text → select_smart; default "us"; autofills mg_country)
 *   - state_abbr      (US-only options → merged country-grouped + depends_on)
 *   - mg_country      (text → select_smart; default "us")
 *   - mg_state_abbr   (US-only options → merged country-grouped + depends_on)
 *
 * The script is safe to re-run after the registry changes — just rerun
 * generate_jurisdiction_options.php first, then this script, and formfields.json
 * picks up the new countries / subdivisions automatically.
 *
 * Writes a timestamped backup before overwriting formfields.json.
 *
 * Usage:
 *   php docs_factory/utilities/apply_jurisdiction_options_to_formfields.php
 *
 * Output is pretty-printed JSON with 2-space indentation to match the
 * existing formfields.json style.
 */

$projectRoot = dirname(__DIR__, 2);
$formfieldsPath = $projectRoot . '/docs_factory/formfields.json';
$generatedDir   = $projectRoot . '/docs_factory/jurisdictions/generated';

if (!is_file($formfieldsPath)) {
    fwrite(STDERR, "Not found: $formfieldsPath\n");
    exit(1);
}

$raw = file_get_contents($formfieldsPath);
$data = json_decode($raw, true);
if (!is_array($data)) {
    fwrite(STDERR, "Could not parse formfields.json\n");
    exit(1);
}

/** Load a generated options file (must already exist). */
function loadGenerated(string $dir, string $name): array
{
    $path = $dir . '/' . $name;
    if (!is_file($path)) {
        fwrite(STDERR, "Missing generated file: $path\n"
            . "Run generate_jurisdiction_options.php first.\n");
        exit(1);
    }
    $arr = json_decode(file_get_contents($path), true);
    if (!is_array($arr)) {
        fwrite(STDERR, "Could not parse $path\n");
        exit(1);
    }
    return $arr;
}

$countryOpts        = loadGenerated($generatedDir, 'country_options.json');
$mgCountryOpts      = loadGenerated($generatedDir, 'mg_country_options.json');
$stateMergedOpts    = loadGenerated($generatedDir, 'state_abbr_options.merged.json');
$mgStateMergedOpts  = loadGenerated($generatedDir, 'mg_state_abbr_options.merged.json');

// ---------- Locate the four target fields by walking sections ----------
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
        fwrite(STDERR, "Could not find field `$f` in any section of formfields.json\n");
        exit(1);
    }
    printf("Found field %-15s in section %s\n", $f, $s);
}

// ---------- Helper: build select_smart field config for country / mg_country ----------
$countryHlpMsg = "The country in which {ifThen(lengthOf(assn_name) > 2, assn_name + \" \", \"your association\")} is physically located. Selecting a different country adjusts the list of regions available in the State/Region dropdown.";

function makeCountryField(array $existing, array $generatedOpts, string $hlpMsg): array
{
    // Preserve any fields we don't explicitly manage (e.g. row_share_width,
    // label_width, starts_new_group, etc.) by starting from the existing config.
    $out = $existing;

    $out['type']          = 'select_smart';
    $out['placeholder']   = $existing['placeholder'] ?? 'Country';
    $out['width']         = $existing['width'] ?? 'cf_size_medium';
    $out['default_value'] = $existing['default_value'] ?? 'us';
    $out['hlpMsg']        = $hlpMsg;
    $out['options']       = $generatedOpts;

    // Drop legacy/irrelevant text-field properties that no longer apply.
    unset($out['select']);    // CSV-pipeline metadata
    unset($out['errCheck']);  // old errCheck referenced wrong field; dropdown enforces validity

    return $out;
}

// ---------- Helper: build select_smart field config for state_abbr / mg_state_abbr ----------
function makeStateField(array $existing, array $generatedOpts, string $parentName): array
{
    $out = $existing;

    $out['type']          = 'select_smart';
    $out['placeholder']   = $existing['placeholder'] ?? 'State abbrev';
    $out['width']         = $existing['width'] ?? 'cf_size_small';
    $out['depends_on']    = $parentName;
    $out['default_value'] = $existing['default_value'] ?? '';
    $out['options']       = $generatedOpts;

    // Drop the deprecated CSV-pipeline metadata if present.
    unset($out['select']);

    return $out;
}

// ---------- Apply ----------
$data[$located['country']]['country'] = makeCountryField(
    $data[$located['country']]['country'],
    $countryOpts,
    $countryHlpMsg
);
$data[$located['mg_country']]['mg_country'] = makeCountryField(
    $data[$located['mg_country']]['mg_country'],
    $mgCountryOpts,
    $countryHlpMsg
);
$data[$located['state_abbr']]['state_abbr'] = makeStateField(
    $data[$located['state_abbr']]['state_abbr'],
    $stateMergedOpts,
    'country'
);
$data[$located['mg_state_abbr']]['mg_state_abbr'] = makeStateField(
    $data[$located['mg_state_abbr']]['mg_state_abbr'],
    $mgStateMergedOpts,
    'mg_country'
);

// ---------- Serialize with 2-space indentation (matches existing formfields.json style) ----------
$pretty4 = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
if ($pretty4 === false) {
    fwrite(STDERR, "json_encode failed: " . json_last_error_msg() . "\n");
    exit(1);
}

// Convert leading-4-space indent to 2-space indent. Safe because JSON pretty-print
// only emits 4-space sequences at line start for indentation; string values are
// always emitted on a single line.
$pretty2 = preg_replace_callback(
    '/^( +)/m',
    fn($m) => str_repeat(' ', (int)(strlen($m[1]) / 4) * 2),
    $pretty4
);

// ---------- Back up and write ----------
$backupPath = $formfieldsPath . '.bak-' . date('Ymd-His');
if (!copy($formfieldsPath, $backupPath)) {
    fwrite(STDERR, "Could not create backup at $backupPath\n");
    exit(1);
}
file_put_contents($formfieldsPath, $pretty2 . "\n");

printf(
    "\nWrote %s (%d bytes)\nBackup: %s\n",
    $formfieldsPath,
    strlen($pretty2),
    $backupPath
);
