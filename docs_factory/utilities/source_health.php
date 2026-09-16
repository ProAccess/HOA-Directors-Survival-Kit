<?php

/**
 * One free, read-only snapshot of a jurisdiction's source health: everything already
 * recorded on disk by the three per-source checks (integrity, link screening, relevance),
 * never a fresh check of its own. Feeds the Health column on the Review Status table.
 *
 * Deliberately not topic-scoped: the Health column reports on the whole jurisdiction
 * regardless of whatever the operator currently has selected in the topic picker, so a
 * narrow selection can never make a jurisdiction with real problems look clean. The topic
 * picker instead controls what the estate-wide checker re-examines; this function only
 * reads what that (or the per-jurisdiction Sources tab) has already found.
 */

require_once __DIR__ . '/source_integrity.php';

/**
 * @return array{
 *   integrity: array{blocking:int,review:int,info:int},
 *   links: array{ok:int,bad:int,unchecked:int,total:int},
 *   relevance: array{checked_at:string,never_run:bool,record_count:int},
 *   problems: array<int,array{severity:string,count:int,text:string,action:string}>,
 *   worst: string,
 * }
 */
function sourceHealthSummary(string $jKey, string $layer = 'system'): array
{
    $rules = loadRulesJson($jKey, $layer);
    $sources = is_array($rules['sources'] ?? null) ? $rules['sources'] : [];

    $integrity = ['blocking' => 0, 'review' => 0, 'info' => 0];
    foreach (sourceIntegrityFindings($jKey, $layer) as $f) {
        $severity = (string)$f['severity'];
        $integrity[$severity] = ($integrity[$severity] ?? 0) + 1;
    }

    $links = ['ok' => 0, 'bad' => 0, 'unchecked' => 0, 'total' => count($sources)];
    foreach ($sources as $source) {
        $status = trim((string)($source['link_status'] ?? ''));
        if ($status === '') {
            $links['unchecked']++;
        } elseif ($status === 'ok') {
            $links['ok']++;
        } else {
            $links['bad']++;
        }
    }

    $run = loadCheckRun($jKey, $layer);
    $relevance = [
        'checked_at' => (string)($run['checked_at'] ?? ''),
        'never_run' => empty($run['checked_at']) && empty($run['records']),
        'record_count' => count((array)($run['records'] ?? [])),
    ];

    $problems = [];
    if ($integrity['blocking'] > 0) {
        $problems[] = [
            'severity' => 'blocking',
            'count' => $integrity['blocking'],
            'text' => $integrity['blocking'] . ' source(s) should not be relied on yet.',
            'action' => 'Open Sources and use "Check saved sources for problems" to see which, and repair them.',
        ];
    }
    if ($integrity['review'] > 0) {
        $problems[] = [
            'severity' => 'review',
            'count' => $integrity['review'],
            'text' => $integrity['review'] . ' source(s) need a look.',
            'action' => 'Open Sources and use "Check saved sources for problems" to review them.',
        ];
    }
    if ($links['bad'] > 0) {
        $problems[] = [
            'severity' => 'blocking',
            'count' => $links['bad'],
            'text' => $links['bad'] . ' source page(s) failed their last link check.',
            'action' => 'Open Sources and use "Screen source pages" to see which, and replace or repair them.',
        ];
    }
    if ($links['unchecked'] > 0 && $links['total'] > 0) {
        $problems[] = [
            'severity' => 'info',
            'count' => $links['unchecked'],
            'text' => $links['unchecked'] . ' of ' . $links['total'] . ' source page(s) have never been screened.',
            'action' => 'Screen them from Sources, or from the estate-wide checker above the jurisdiction table.',
        ];
    }
    if ($relevance['never_run'] && $links['total'] > 0) {
        $problems[] = [
            'severity' => 'info',
            'count' => $links['total'],
            'text' => 'Source relevance has never been verified for this jurisdiction.',
            'action' => 'Verify it from Sources, or from the estate-wide checker above the jurisdiction table.',
        ];
    }

    $worst = 'ok';
    foreach ($problems as $p) {
        if ($p['severity'] === 'blocking') {
            $worst = 'blocking';
            break;
        }
        if ($p['severity'] === 'review' && $worst !== 'blocking') $worst = 'review';
        if ($p['severity'] === 'info' && $worst === 'ok') $worst = 'info';
    }

    // Zero sources is not a clean bill of health - it means nothing has been checked, which
    // is a different fact from having checked everything and found no problem. The problems
    // loop above can never have run in this case (every check reads $sources), so this is
    // safe to apply unconditionally rather than only when $problems is empty.
    if ($links['total'] === 0) {
        $worst = 'empty';
    }

    return [
        'integrity' => $integrity,
        'links' => $links,
        'relevance' => $relevance,
        'problems' => $problems,
        'worst' => $worst,
    ];
}
