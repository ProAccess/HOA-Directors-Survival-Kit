<?php

/**
 * One-time move from "a state's acts are confirmed as a list" to "each act is confirmed".
 *
 * A confirmed state keeps exactly the standing it has: where a person confirmed the list, every act
 * carries that person's confirmation; where the checks confirmed it, the acts with no proof on file
 * (added after the checks ran) carry a carried-over confirmation, so the state does not become
 * unconfirmed over acts it was already treated as covering. Acts that have proof are left to the
 * page checks. Safe to run again: an act already confirmed is not touched.
 *
 *   php docs_factory/utilities/migrate_act_confirmation.php            (report only)
 *   php docs_factory/utilities/migrate_act_confirmation.php --apply    (backs up the registry, then writes)
 */

require_once __DIR__ . '/regime_registry.php';

/** @return array{entry:array,marked:string[]} labels of the acts given a confirmation */
function regimeMigrateActConfirmation(array $entry, string $now): array
{
    $marked = [];
    if (empty($entry['verified'])) return ['entry' => $entry, 'marked' => $marked];

    $verifiedBy = (string)($entry['verified_by'] ?? '');
    $byPerson = str_starts_with($verifiedBy, 'person:');
    $by = $byPerson ? $verifiedBy : 'migration:state_was_confirmed';
    $on = (string)($entry['verified_on'] ?? '') !== '' ? (string)$entry['verified_on'] : $now;

    foreach (['regimes', 'overlays'] as $bucket) {
        foreach ((array)($entry[$bucket] ?? []) as $i => $node) {
            if (!is_array($node) || !empty($node['person_confirmed'])) continue;
            if (!$byPerson && !empty($node['evidence'])) continue;
            $entry[$bucket][$i]['person_confirmed'] = ['by' => $by, 'on' => $on, 'carried_over' => true];
            $marked[] = (string)($node['label'] ?? $node['key'] ?? '?');
        }
    }
    return ['entry' => $entry, 'marked' => $marked];
}

if (PHP_SAPI === 'cli' && isset($argv[0]) && realpath($argv[0]) === __FILE__) {
    $apply = in_array('--apply', $argv, true);
    $path = regimeRegistryPath();
    $document = json_decode((string)file_get_contents($path), true);
    $total = 0;
    foreach ((array)($document['jurisdictions'] ?? []) as $jKey => $entry) {
        $result = regimeMigrateActConfirmation((array)$entry, date('c'));
        if (!$result['marked']) continue;
        $document['jurisdictions'][$jKey] = $result['entry'];
        $total += count($result['marked']);
        printf("%-8s %d act(s): %s\n", $jKey, count($result['marked']), implode('; ', $result['marked']));
    }
    if (!$apply) {
        echo "\n$total act(s) would be marked. Run with --apply to write.\n";
        exit(0);
    }
    $backup = sys_get_temp_dir() . '/regimes_before_act_confirmation_' . date('Ymd_His') . '.json';
    copy($path, $backup);
    file_put_contents($path, json_encode($document, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    echo "\n$total act(s) marked. Backup: $backup\n";
}
