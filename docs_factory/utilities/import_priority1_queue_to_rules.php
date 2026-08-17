<?php

declare(strict_types=1);

/**
 * Import Priority-1 queue source rows into legal package rules.json files.
 *
 * Purpose:
 *   Convert CSV queue progress into rules.json source entries so Sources and
 *   Sources & Review tabs reflect source counts for mapped jurisdictions.
 *
 * Usage:
 *   /Applications/MAMP/bin/php/php8.4.17/bin/php docs_factory/utilities/import_priority1_queue_to_rules.php
 */

$projectRoot = realpath(__DIR__ . '/..' . '/..');
if ($projectRoot === false) {
    fwrite(STDERR, "Unable to resolve project root.\n");
    exit(1);
}

require_once $projectRoot . '/vendor/autoload.php';

use HOAKit\Jurisdictions;

$queuePath = $projectRoot . '/docs_factory/Documentation/AI_Jurisdiction_Context_Engine_Rollout/us_source_research_queue_priority1.csv';
$rulesBase = $projectRoot . '/docs_factory/gendocs/legal_packages/jurisdictions';

if (!is_file($queuePath)) {
    fwrite(STDERR, "Queue file not found: {$queuePath}\n");
    exit(1);
}

$rows = [];
$h = fopen($queuePath, 'r');
if ($h === false) {
    fwrite(STDERR, "Unable to open queue file.\n");
    exit(1);
}

$header = fgetcsv($h);
if (!is_array($header)) {
    fclose($h);
    fwrite(STDERR, "Queue CSV missing header row.\n");
    exit(1);
}
$idx = array_flip($header);
foreach (['jurisdiction_key', 'source_citation', 'source_url', 'source_found', 'source_notes'] as $col) {
    if (!isset($idx[$col])) {
        fclose($h);
        fwrite(STDERR, "Queue CSV missing column: {$col}\n");
        exit(1);
    }
}

while (($r = fgetcsv($h)) !== false) {
    $jurisdiction = trim((string)($r[$idx['jurisdiction_key']] ?? ''));
    $citation = trim((string)($r[$idx['source_citation']] ?? ''));
    $url = trim((string)($r[$idx['source_url']] ?? ''));
    $found = strtolower(trim((string)($r[$idx['source_found']] ?? '')));
    $notes = trim((string)($r[$idx['source_notes']] ?? ''));

    if ($jurisdiction === '' || $citation === '' || $url === '') continue;
    if ($found !== 'yes') continue;

    $rows[] = [
        'jurisdiction' => strtolower($jurisdiction),
        'citation' => $citation,
        'url' => $url,
        'notes' => $notes,
    ];
}
fclose($h);

if (empty($rows)) {
    echo "No importable source rows found.\n";
    exit(0);
}

// Group and dedupe by jurisdiction + citation + url.
$byJurisdiction = [];
foreach ($rows as $r) {
    $j = $r['jurisdiction'];
    $k = strtolower($r['citation']) . '|' . strtolower($r['url']);
    if (!isset($byJurisdiction[$j])) $byJurisdiction[$j] = [];
    $byJurisdiction[$j][$k] = [
        'citation' => $r['citation'],
        'url' => $r['url'],
        'last_verified' => '',
        'last_change_check' => '',
        'content_hash' => '',
        'notes' => $r['notes'] !== '' ? $r['notes'] : 'Imported from Priority-1 source queue (draft; pending human legal review).',
    ];
}

$created = 0;
$updated = 0;
foreach ($byJurisdiction as $jKey => $sourcesMap) {
    $parts = explode('/', $jKey, 2);
    if (count($parts) !== 2) continue;
    [$country, $region] = $parts;

    $countryLabel = Jurisdictions::countryLabel($country);
    if ($country === 'us') $countryLabel = 'United States';
    if ($countryLabel === '') $countryLabel = strtoupper($country);

    if ($region === 'default') {
        $regionLabel = 'General';
    } elseif ($country === 'global') {
        $regionLabel = 'All jurisdictions';
    } else {
        $regionLabel = Jurisdictions::subdivisionLabel($country, $region);
        if ($regionLabel === '') $regionLabel = strtoupper($region);
    }

    $jurisdictionLabel = ($country === 'global' && $region === 'default')
        ? 'Generic fallback for all jurisdictions'
        : ($countryLabel . ' — ' . $regionLabel);

    $dir = $rulesBase . '/' . $country . '/' . $region;
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
        fwrite(STDERR, "Unable to create jurisdiction directory: {$dir}\n");
        continue;
    }

    $rulesPath = $dir . '/rules.json';
    $rules = [];
    $exists = is_file($rulesPath);
    if ($exists) {
        $decoded = json_decode((string)file_get_contents($rulesPath), true);
        if (is_array($decoded)) $rules = $decoded;
    }

    $rules['jurisdiction'] = (string)($rules['jurisdiction'] ?? $jKey);
    $rules['jurisdiction_label'] = (string)($rules['jurisdiction_label'] ?? $jurisdictionLabel);
    $rules['version'] = (string)($rules['version'] ?? '0.1');
    $rules['effective_date'] = (string)($rules['effective_date'] ?? date('Y-m-d'));
    $rules['last_verified'] = (string)($rules['last_verified'] ?? '');
    $rules['next_review_due'] = (string)($rules['next_review_due'] ?? '');

    $existingSources = [];
    foreach (($rules['sources'] ?? []) as $s) {
        if (!is_array($s)) continue;
        $c = trim((string)($s['citation'] ?? ''));
        $u = trim((string)($s['url'] ?? ''));
        if ($c === '' || $u === '') continue;
        $existingSources[strtolower($c) . '|' . strtolower($u)] = [
            'citation' => $c,
            'url' => $u,
            'last_verified' => (string)($s['last_verified'] ?? ''),
            'last_change_check' => (string)($s['last_change_check'] ?? ''),
            'content_hash' => (string)($s['content_hash'] ?? ''),
            'notes' => (string)($s['notes'] ?? ''),
        ];
    }

    $merged = $existingSources;
    foreach ($sourcesMap as $k => $v) {
        if (!isset($merged[$k])) {
            $merged[$k] = $v;
        }
    }

    $rules['sources'] = array_values($merged);

    $json = json_encode($rules, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if ($json === false) {
        fwrite(STDERR, "Failed JSON encode for {$jKey}\n");
        continue;
    }

    if (file_put_contents($rulesPath, $json . "\n") === false) {
        fwrite(STDERR, "Failed writing rules.json: {$rulesPath}\n");
        continue;
    }

    if ($exists) {
        $updated++;
    } else {
        $created++;
    }
}

echo "created_rules={$created} updated_rules={$updated}\n";
