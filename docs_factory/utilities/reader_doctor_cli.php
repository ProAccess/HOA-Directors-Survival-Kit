<?php

/**
 * Reader Doctor from the command line: gathers the evidence packet for one page or an open incident, and optionally
 * asks the AI for a diagnosis. Gathering is free (page fetches only); --diagnose uses AI.
 *
 * Usage:
 *   php docs_factory/utilities/reader_doctor_cli.php --url="https://…" --citation="Ala. Code § 35-20-11" [--jurisdiction=us/al]
 *   php docs_factory/utilities/reader_doctor_cli.php --incident=<id>
 *   php docs_factory/utilities/reader_doctor_cli.php --list
 *   php docs_factory/utilities/reader_doctor_cli.php --scan [--jurisdiction=us/dc]    (free: slow decay and contradicting settings, from the rules on file)
 * Options:
 *   --har=path   a HAR file saved from the browser's Network tab, for pages built in the browser
 *   --json       print the whole packet (or diagnosis) as JSON
 *   --diagnose   ask the AI to diagnose (paid; uses the default spending limit)
 */

require_once __DIR__ . '/legal_maint.php';

$opts = ['url' => '', 'citation' => '', 'jurisdiction' => '', 'incident' => '', 'har' => ''];
$flags = ['json' => false, 'diagnose' => false, 'list' => false, 'scan' => false];
foreach (array_slice($argv, 1) as $arg) {
    foreach (array_keys($opts) as $k) {
        if (str_starts_with($arg, "--$k=")) $opts[$k] = substr($arg, strlen($k) + 3);
    }
    foreach (array_keys($flags) as $f) {
        if ($arg === "--$f") $flags[$f] = true;
    }
}

if ($flags['scan']) {
    $keys = $opts['jurisdiction'] !== '' ? [$opts['jurisdiction']] : array_map(
        static fn($f) => substr(dirname($f), strlen(systemBase() . '/jurisdictions/')),
        glob(systemBase() . '/jurisdictions/*/*/rules.json') ?: []
    );
    $total = 0;
    foreach ($keys as $jKey) {
        foreach (readerAdvisoryFindings($jKey, loadRulesJson($jKey, 'system')) as $f) {
            $total++;
            echo str_pad($jKey, 7), ' ', str_pad($f['signature'] . '/' . $f['kind'], 44), ' ', $f['host'], ' ', json_encode($f['counts']), "\n";
        }
    }
    echo $total . " finding(s) in " . count($keys) . " jurisdiction(s). Nothing was written.\n";
    exit(0);
}

if ($flags['list']) {
    foreach (readerIncidentsLoad() as $i) {
        printf("%-12s %-10s %-8s %-40s %s\n", $i['id'] ?? '', $i['status'] ?? '', $i['jurisdiction'] ?? '', $i['host'] ?? '', $i['verdict'] ?? '');
    }
    exit(0);
}

if ($opts['incident'] !== '') {
    $incident = readerIncidentsLoad()[$opts['incident']] ?? null;
    if (!$incident) {
        fwrite(STDERR, "No incident {$opts['incident']}. Use --list.\n");
        exit(1);
    }
} elseif ($opts['url'] !== '' && $opts['citation'] !== '') {
    $incident = readerAdHocIncident($opts['url'], $opts['citation'], $opts['jurisdiction']);
} else {
    fwrite(STDERR, "Give --url and --citation, or --incident, or --list.\n");
    exit(1);
}

$har = $opts['har'] !== '' ? (string)@file_get_contents($opts['har']) : '';
$packet = readerEvidencePacket($incident, $har);

if ($flags['diagnose']) {
    $diagnosis = readerDiagnose($incident, $packet);
    echo $flags['json'] ? json_encode($diagnosis, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n" : readerDiagnosisText($diagnosis) . "\n";
    exit(empty($diagnosis['ok']) ? 1 : 0);
}

if ($flags['json']) {
    echo json_encode($packet, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
    exit(0);
}

foreach ($packet['samples'] as $s) {
    $f = $s['live_fetch'];
    $r = $s['our_reading'];
    echo "== {$s['citation']}\n   {$s['url']}\n";
    echo "   live: HTTP {$f['status']} {$f['content_type']}, {$f['raw_bytes']} bytes raw, {$f['text_chars']} chars of text" . ($f['looks_like_browser_built_page'] ? ', looks built in the browser' : '') . "\n";
    echo "   ours: " . ($r['verdict_contains'] ? 'reads' : 'refused') . ($r['reason'] !== '' ? " — {$r['reason']}" : '') . "\n";
    if ($r['excerpt_opening'] !== '') echo "   excerpt: " . str_replace("\n", ' / ', substr($r['excerpt_opening'], 0, 200)) . "\n";
    if (!empty($s['scripts'])) {
        echo "   scripts read: {$s['scripts']['scripts_read']}; endpoints: " . implode(', ', $s['scripts']['endpoints']) . "; snippets: " . count($s['scripts']['snippets']) . "\n";
    }
}
echo "adapter: " . ($packet['adapter']['kind'] ?? '?') . ' ' . ($packet['adapter']['id'] ?? '') . "\n";
if ($packet['comparison']) echo "comparison: {$packet['comparison']['citation']} " . ($packet['comparison']['reads'] ? 'reads' : 'refused') . "\n";
if ($packet['har']) echo 'HAR data requests: ' . count($packet['har']) . "\n";
