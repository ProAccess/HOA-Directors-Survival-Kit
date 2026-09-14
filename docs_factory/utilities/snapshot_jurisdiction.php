<?php

/**
 * Snapshots a jurisdiction's context entries and rules, and compares a snapshot against the
 * current live state.
 *
 * Purpose: before/after comparison across a rebuild. Context entries are authored output and
 * the sources they were drawn from are about to change, so the only way to judge whether a
 * rebuild improved anything is to hold the previous state still and diff against it.
 *
 * Read-only with respect to live data: it copies out, never in.
 *
 * Usage:
 *   php docs_factory/utilities/snapshot_jurisdiction.php --jurisdiction=us/ca --label=before-bootstrap
 *   php docs_factory/utilities/snapshot_jurisdiction.php --list
 *   php docs_factory/utilities/snapshot_jurisdiction.php --compare=us/ca/2026-09-13-before-bootstrap
 */

require_once __DIR__ . '/legal_maint.php';

function snapshotRoot(): string
{
    return systemBase() . '/snapshots';
}

/** Context entries plus the rules file, relative to the jurisdiction directory. */
function snapshotCollectFiles(string $jKey): array
{
    $dir = systemBase() . '/jurisdictions/' . $jKey;
    if (!is_dir($dir)) return [];

    $files = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $file) {
        if (!$file->isFile()) continue;
        $ext = strtolower($file->getExtension());
        if (!in_array($ext, ['md', 'json'], true)) continue;
        $files[] = substr($file->getPathname(), strlen($dir) + 1);
    }

    sort($files);
    return $files;
}

function snapshotFileFacts(string $absolute): array
{
    $content = (string)file_get_contents($absolute);
    return [
        'bytes' => strlen($content),
        'words' => str_word_count(strip_tags($content)),
        'sha1' => sha1($content),
    ];
}

$options = ['jurisdiction' => '', 'label' => 'snapshot', 'list' => false, 'compare' => ''];
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--jurisdiction=')) $options['jurisdiction'] = trim(substr($arg, 15));
    if (str_starts_with($arg, '--label=')) $options['label'] = preg_replace('/[^a-z0-9\-]/i', '-', trim(substr($arg, 8)));
    if (str_starts_with($arg, '--compare=')) $options['compare'] = trim(substr($arg, 10));
    if ($arg === '--list') $options['list'] = true;
}

if ($options['list']) {
    $root = snapshotRoot();
    if (!is_dir($root)) {
        echo "No snapshots yet.\n";
        return;
    }
    foreach (glob($root . '/*/*/manifest.json') as $m) {
        $data = json_decode((string)file_get_contents($m), true) ?? [];
        printf(
            "%-46s %s  %d file(s), %d words\n",
            trim(str_replace($root . '/', '', dirname($m)), '/'),
            (string)($data['created_on'] ?? '?'),
            (int)($data['file_count'] ?? 0),
            (int)($data['total_words'] ?? 0)
        );
    }
    return;
}

if ($options['compare'] !== '') {
    $snapDir = snapshotRoot() . '/' . $options['compare'];
    $manifestPath = $snapDir . '/manifest.json';
    if (!is_file($manifestPath)) {
        fwrite(STDERR, "No manifest at $manifestPath\n");
        exit(1);
    }

    $manifest = json_decode((string)file_get_contents($manifestPath), true) ?? [];
    $jKey = (string)($manifest['jurisdiction'] ?? '');
    $liveDir = systemBase() . '/jurisdictions/' . $jKey;

    $before = (array)($manifest['files'] ?? []);
    $afterFiles = snapshotCollectFiles($jKey);

    $added = array_values(array_diff($afterFiles, array_keys($before)));
    $removed = array_values(array_diff(array_keys($before), $afterFiles));
    $changed = [];
    foreach ($afterFiles as $rel) {
        if (!isset($before[$rel])) continue;
        $now = snapshotFileFacts($liveDir . '/' . $rel);
        if ($now['sha1'] !== ($before[$rel]['sha1'] ?? '')) {
            $changed[$rel] = ['words_before' => (int)($before[$rel]['words'] ?? 0), 'words_after' => $now['words']];
        }
    }

    printf("Comparing %s against live %s\n\n", $options['compare'], $jKey);
    printf("  unchanged : %d\n", count($afterFiles) - count($added) - count($changed));
    printf("  changed   : %d\n", count($changed));
    printf("  added     : %d\n", count($added));
    printf("  removed   : %d\n\n", count($removed));

    foreach ($changed as $rel => $d) {
        printf("  CHANGED  %-52s %d -> %d words (%+d)\n", $rel, $d['words_before'], $d['words_after'], $d['words_after'] - $d['words_before']);
    }
    foreach ($added as $rel) printf("  ADDED    %s\n", $rel);
    foreach ($removed as $rel) printf("  REMOVED  %s\n", $rel);

    return;
}

if ($options['jurisdiction'] === '') {
    fwrite(STDERR, "Usage: --jurisdiction=us/xx [--label=name] | --list | --compare=us/xx/<snapshot>\n");
    exit(1);
}

$jKey = $options['jurisdiction'];
$sourceDir = systemBase() . '/jurisdictions/' . $jKey;
if (!is_dir($sourceDir)) {
    fwrite(STDERR, "No such jurisdiction directory: $sourceDir\n");
    exit(1);
}

$stamp = date('Y-m-d') . '-' . $options['label'];
$targetDir = snapshotRoot() . '/' . $jKey . '/' . $stamp;
if (is_dir($targetDir)) {
    fwrite(STDERR, "Snapshot already exists: $targetDir\nChoose a different --label.\n");
    exit(1);
}

$files = snapshotCollectFiles($jKey);
if (!$files) {
    fwrite(STDERR, "Nothing to snapshot in $sourceDir\n");
    exit(1);
}

$manifestFiles = [];
$totalWords = 0;
foreach ($files as $rel) {
    $from = $sourceDir . '/' . $rel;
    $to = $targetDir . '/files/' . $rel;
    if (!is_dir(dirname($to))) mkdir(dirname($to), 0775, true);
    copy($from, $to);

    $facts = snapshotFileFacts($from);
    $manifestFiles[$rel] = $facts;
    $totalWords += $facts['words'];
}

$manifest = [
    'jurisdiction' => $jKey,
    'label' => $options['label'],
    'created_on' => date('c'),
    'file_count' => count($files),
    'total_words' => $totalWords,
    'files' => $manifestFiles,
];

file_put_contents($targetDir . '/manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

printf("Snapshot written: %s\n", $targetDir);
printf("  %d file(s), %d words total\n\n", count($files), $totalWords);

$entries = array_values(array_filter($files, static fn($f) => str_ends_with($f, '.md')));
printf("  context entries : %d\n", count($entries));
printf("  data files      : %d\n", count($files) - count($entries));
printf("\nCompare later with:\n  php docs_factory/utilities/snapshot_jurisdiction.php --compare=%s/%s\n", $jKey, $stamp);
