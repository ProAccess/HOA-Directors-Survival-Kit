<?php

/**
 * Source readiness across every jurisdiction: what "Check saved sources for problems" and
 * "New Search for Official Sources" still have to do. The same figures appear in the Review
 * Status table's To tidy / Acts / Gaps columns (sourceReadinessSummary()). Read-only and free.
 *
 * Usage:
 *   php docs_factory/utilities/source_readiness_survey.php
 *   php docs_factory/utilities/source_readiness_survey.php --jurisdictions=us/va,us/az
 */

require_once __DIR__ . '/source_integrity.php';

$only = [];
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--jurisdictions=')) $only = array_values(array_filter(array_map('trim', explode(',', substr($arg, 16)))));
}

printf("%-10s %8s %8s %8s %6s %10s %9s  %-16s  %s\n", 'State', 'To split', 'Dupes', 'Actions', 'Acts', 'Uncovered', 'Searches', 'Last check', 'Next step');
$totals = ['to_tidy' => 0, 'actions' => 0, 'searches' => 0];
foreach (glob(systemBase() . '/jurisdictions/*/*/rules.json') ?: [] as $path) {
    $jKey = basename(dirname(dirname($path))) . '/' . basename(dirname($path));
    if (str_starts_with($jKey, 'test/') || str_ends_with($jKey, '/default')) continue;
    if ($only && !in_array($jKey, $only, true)) continue;
    $r = sourceReadinessSummary($jKey);
    $required = array_values(array_filter($r['next_steps'], static fn($s) => empty($s['optional'])));
    $next = $required[0] ?? $r['next_steps'][0] ?? null;
    printf(
        "%-10s %8d %8d %8d %6s %10d %9d  %-16s  %s\n",
        $jKey,
        $r['to_split'],
        $r['duplicates'],
        $r['actions'],
        $r['acts_confirmed'] === null ? '-' : ($r['acts_confirmed'] ? 'yes' : 'NO'),
        $r['uncovered'],
        $r['searches'],
        $r['last_check'] !== '' ? substr($r['last_check'], 0, 16) : 'never',
        $next ? (!empty($next['needs_person']) ? '[needs a person] ' : '') . $next['text'] : 'source work up to date'
    );
    foreach ($totals as $k => $_) $totals[$k] += (int)$r[$k];
}
printf("\n%d source(s) to tidy, %d finding(s) needing a look, about %d paid search(es) outstanding.\n", $totals['to_tidy'], $totals['actions'], $totals['searches']);
