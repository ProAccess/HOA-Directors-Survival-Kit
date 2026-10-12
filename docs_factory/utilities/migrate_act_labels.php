<?php

/**
 * One-time cleanup of act names that carry the model's remarks (see regimeCleanActLabel()).
 *
 * "Cooperative affordable housing corporations (Title 13, Chapter 85, Subchapter 2). The retrieved pages give no formal
 * short title." becomes "Cooperative affordable housing corporations (Title 13, Chapter 85, Subchapter 2)", with the
 * original kept as `label_original` so nothing is lost. Only the name changes: keys, match rules, evidence and
 * confirmations are untouched. Safe to run again: a clean name is left alone.
 *
 *   php docs_factory/utilities/migrate_act_labels.php            (report only)
 *   php docs_factory/utilities/migrate_act_labels.php --apply    (backs up the registry, then writes)
 */

require_once __DIR__ . '/regime_registry.php';

/** @return array{entry:array,changed:array<int,array{from:string,to:string}>} */
function regimeMigrateActLabels(array $entry): array
{
    $changed = [];
    foreach (['regimes', 'overlays'] as $bucket) {
        foreach ((array)($entry[$bucket] ?? []) as $i => $node) {
            if (!is_array($node) || !isset($node['label'])) continue;
            $clean = regimeCleanActLabel((string)$node['label']);
            if ($clean['note'] === '' || $clean['label'] === (string)$node['label']) continue;
            $entry[$bucket][$i]['label_original'] = (string)$node['label'];
            $entry[$bucket][$i]['label'] = $clean['label'];
            $changed[] = ['from' => (string)$node['label'], 'to' => $clean['label']];
        }
    }
    return ['entry' => $entry, 'changed' => $changed];
}

if (PHP_SAPI === 'cli' && isset($argv[0]) && realpath($argv[0]) === __FILE__) {
    $apply = in_array('--apply', $argv, true);
    $path = regimeRegistryPath();
    $document = json_decode((string)file_get_contents($path), true);
    $total = 0;
    foreach ((array)($document['jurisdictions'] ?? []) as $jKey => $entry) {
        $result = regimeMigrateActLabels((array)$entry);
        if (!$result['changed']) continue;
        $document['jurisdictions'][$jKey] = $result['entry'];
        $total += count($result['changed']);
        foreach ($result['changed'] as $c) printf("%-7s %s\n        -> %s\n", $jKey, mb_substr($c['from'], 0, 150), $c['to']);
    }
    if (!$apply) {
        echo "\n$total act name(s) would be cleaned. Run with --apply to write.\n";
        exit(0);
    }
    $backup = sys_get_temp_dir() . '/regimes_before_label_cleanup_' . date('Ymd_His') . '.json';
    copy($path, $backup);
    $lock = @fopen(legalDataLockPath($path), 'c');
    if ($lock) flock($lock, LOCK_EX);
    file_put_contents($path, json_encode($document, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    if ($lock) {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
    echo "\n$total act name(s) cleaned. Backup: $backup\n";
}
