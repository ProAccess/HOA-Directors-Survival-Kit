<?php

/**
 * Screens every PDF-hosted source with each PDF text reader and reports verdicts that differ.
 * Read-only and free (page fetches only, no AI); nothing is written to rules.json.
 *
 * Any change to PDF extraction or to section anchoring has to be measured against the whole set of
 * PDF sources, not only the case that motivated it: switching to poppler fixed Indiana's scrambled
 * text but first turned 6 of 227 sources from `ok` to something worse (a repeated page header and a
 * date footer), which only this comparison showed (Technical Guide 12.26).
 *
 * Usage:
 *   php docs_factory/utilities/compare_pdf_readers.php                 compare ghostscript vs poppler
 *   php docs_factory/utilities/compare_pdf_readers.php --jurisdictions=us/in,us/me
 *   php docs_factory/utilities/compare_pdf_readers.php --reader=poppler   one reader, verdict totals only
 *
 * A source counts as PDF-hosted when its URL ends in .pdf or has a /pdf path segment. Exits non-zero
 * when the two readers disagree on any source, so it can gate a change.
 */

require_once __DIR__ . '/legal_maint.php';

$only = [];
$reader = '';
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--jurisdictions=')) $only = array_values(array_filter(array_map('trim', explode(',', substr($arg, 16)))));
    if (str_starts_with($arg, '--reader=')) $reader = trim(substr($arg, 9));
}

$targets = [];
foreach (allJurisdictions() as $j) {
    $jKey = (string)$j['key'];
    if ($only && !in_array($jKey, $only, true)) continue;
    foreach ((array)(loadRulesJson($jKey, 'system')['sources'] ?? []) as $i => $source) {
        $url = (string)($source['url'] ?? '');
        if ($url !== '' && preg_match('~\.pdf($|[?#])|/pdf($|[?#/])~i', $url)) $targets[] = [$jKey, (int)$i];
    }
}

$timeout = max(5, (int)(sourceDiscoveryPolicy()['request_timeout_secs'] ?? 15));
$run = static function (string $readerName) use ($targets, $timeout): array {
    putenv('PDF_TEXT_READER=' . $readerName);
    $verdicts = [];
    $started = microtime(true);
    foreach ($targets as [$jKey, $i]) {
        $source = loadRulesJson($jKey, 'system')['sources'][$i];
        $verdicts["$jKey#$i"] = (string)(screenSourceLink($source, $timeout)['status'] ?? '?');
    }
    return ['verdicts' => $verdicts, 'secs' => round(microtime(true) - $started)];
};

// A child process measures one reader and prints its result as JSON; the parent only compares.
if ($reader !== '' && in_array('--json', $argv, true)) {
    echo json_encode($run($reader));
    exit(0);
}

echo count($targets) . " PDF-hosted sources\n";
if ($reader !== '') {
    $r = $run($reader);
    echo "$reader: {$r['secs']}s " . json_encode(array_count_values($r['verdicts'])) . "\n";
    exit(0);
}

// Each reader runs in its own process: fetched pages and extracted text are cached per process, so a second
// reader in the same process would silently reuse the first one's text and the comparison would prove nothing.
$measure = static function (string $readerName) use ($only): array {
    $cmd = escapeshellarg((string)PHP_CLI_BIN) . ' ' . escapeshellarg(__FILE__) . ' --reader=' . escapeshellarg($readerName) . ' --json'
        . ($only ? ' --jurisdictions=' . escapeshellarg(implode(',', $only)) : '');
    $decoded = json_decode((string)shell_exec($cmd), true);
    if (!is_array($decoded)) {
        fwrite(STDERR, "The $readerName run produced no result.\n");
        exit(2);
    }
    return $decoded;
};
$gs = $measure('ghostscript');
$pp = $measure('poppler');
echo "ghostscript: {$gs['secs']}s " . json_encode(array_count_values($gs['verdicts'])) . "\n";
echo "poppler:     {$pp['secs']}s " . json_encode(array_count_values($pp['verdicts'])) . "\n";

$differ = 0;
foreach ($gs['verdicts'] as $key => $verdict) {
    if ($verdict === $pp['verdicts'][$key]) continue;
    $differ++;
    printf("  %-9s ghostscript=%-16s poppler=%s\n", $key, $verdict, $pp['verdicts'][$key]);
}
echo $differ === 0 ? "No source changes verdict.\n" : "$differ source(s) change verdict. Read each before trusting either reader.\n";
exit($differ === 0 ? 0 : 1);
