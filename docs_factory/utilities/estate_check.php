<?php

/**
 * The free checks for every state, run together: act rules corrected where provable, sources
 * restored that a corrected act now covers, and whatever still needs a person, collected in one
 * report, and the reader problems that can be seen from the rules alone (a site losing pages, a setting that
 * contradicts the sources, a burst of additions-only changes; see reader_doctor.php). No AI, no searches, no fetching.
 * The admin page runs it when the last report is more
 * than a day old, so it needs no scheduler; a cron entry can run it nightly as well:
 *
 *   php docs_factory/utilities/estate_check.php            (apply and report)
 *   php docs_factory/utilities/estate_check.php --dry-run  (report only)
 */

require_once __DIR__ . '/legal_maint.php';
require_once __DIR__ . '/regime_registry.php';
require_once __DIR__ . '/source_integrity.php';

const ESTATE_CHECK_MAX_AGE_SECS = 20 * 3600;

function estateCheckReportPath(): string
{
    return systemBase() . '/cache/estate_check.json';
}

function estateCheckLastReport(): array
{
    $data = json_decode((string)@file_get_contents(estateCheckReportPath()), true);
    return is_array($data) ? $data : [];
}

/** @return array{checked_at:string,states:int,changes:array,needs_person:array,reader_findings:int,reader_opened:array,applied:bool} */
function estateCheckRun(bool $apply): array
{
    $changes = [];
    $needsPerson = [];
    $readerOpened = [];
    $readerFindings = 0;
    $states = array_keys(loadRegimeRegistry());
    foreach ($states as $jKey) {
        $rules = regimeRepairMatchRules($jKey, 'system', $apply);
        foreach ($rules['changes'] as $text) $changes[] = ['jurisdiction' => $jKey, 'kind' => 'act_rule', 'text' => $text];
        foreach ($rules['unresolved'] as $text) $needsPerson[] = ['jurisdiction' => $jKey, 'text' => $text];

        $restored = sourceIntegrityRestoreActMatched($jKey, 'system', $apply);
        foreach ($restored['restored'] as $r) $changes[] = ['jurisdiction' => $jKey, 'kind' => 'restored', 'text' => 'Restored ' . $r['citation'] . ': a recorded act now covers it and nothing had replaced it.'];
        foreach ($restored['folded'] as $r) $changes[] = ['jurisdiction' => $jKey, 'kind' => 'folded', 'text' => 'Moved the subjects of ' . $r['citation'] . ' to ' . $r['into'] . ', which cites the same section.'];
        // Decay and drift are seen from the rules alone, but only a save of a state's rules looked for them, and a site
        // can fail while nothing is being saved. A report-only run counts them without writing.
        $stateRules = loadRulesJson($jKey, 'system');
        if ($stateRules) {
            $readerFindings += count(readerAdvisoryFindings($jKey, $stateRules));
            if ($apply) array_push($readerOpened, ...readerAdvisorySync($jKey, 'system', $stateRules));
        }
        foreach (sourceIntegrityPurgeSupersededRepairs($jKey, 'system', $apply) as $r) $changes[] = ['jurisdiction' => $jKey, 'kind' => 'purged', 'text' => 'Deleted the set-aside copy of ' . $r['citation'] . ': a recorded act now covers it and another source already carries its subjects.'];
    }

    foreach (regimeRegistryProblems()['errors'] as $error) {
        $jKey = preg_match('/^\[([^\]]+)\]/', $error, $m) ? $m[1] : '';
        $needsPerson[] = ['jurisdiction' => $jKey, 'text' => estateCheckPlainProblem((string)preg_replace('/^\[[^\]]+\]\s*/', '', $error))];
    }

    $report = [
        'checked_at' => date('c'),
        'states' => count($states),
        'changes' => $changes,
        'needs_person' => $needsPerson,
        'reader_findings' => $readerFindings,
        'reader_opened' => $readerOpened,
        'applied' => $apply,
    ];
    if ($apply) {
        @file_put_contents(estateCheckReportPath(), json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        if ($changes) appendAuditLog('estateCheck', ['changes' => count($changes), 'needs_person' => count($needsPerson)]);
    }
    return $report;
}

/** The validator's wording, said for an operator rather than a developer. */
function estateCheckPlainProblem(string $error): string
{
    if (str_contains($error, 'declares no regimes (only additional acts)')) return 'Only an additional act (such as the nonprofit corporation act) is recorded. The main act for condominiums or planned communities is not, so use \'Add an act...\' under this state\'s governing acts if you know it.';
    if (str_contains($error, 'declares no regimes')) return 'No governing acts are recorded for this state yet. Its act lookup found nothing it could confirm.';
    if (str_contains($error, 'NO declared prefix matches any stored section')) return 'None of this state\'s saved sources cite its recorded acts. The acts may be recorded in the wrong form, or the sources cite other law.';
    if (str_contains($error, 'claimed by both')) return 'Two recorded acts claim the same sections, so citations cannot be told apart.';
    return $error;
}

if (PHP_SAPI === 'cli' && isset($argv[0]) && realpath($argv[0]) === __FILE__) {
    $report = estateCheckRun(!in_array('--dry-run', $argv, true));
    printf("%d state(s) checked; %d change(s)%s; %d item(s) need a person.\n", $report['states'], count($report['changes']), $report['applied'] ? ' made' : ' would be made', count($report['needs_person']));
    foreach ($report['changes'] as $c) echo "  CHANGE  {$c['jurisdiction']}  {$c['text']}\n";
    foreach ($report['needs_person'] as $p) echo "  PERSON  {$p['jurisdiction']}  {$p['text']}\n";
    echo "{$report['reader_findings']} reader problem(s) seen from the rules" . ($report['applied'] ? ', ' . count($report['reader_opened']) . ' newly opened' : ' (report only; nothing written)') . ".\n";
    exit(0);
}
