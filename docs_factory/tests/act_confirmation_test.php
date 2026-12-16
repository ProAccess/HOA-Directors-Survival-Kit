<?php

/**
 * A person confirms acts one at a time, and a state counts as confirmed only while every act is.
 *
 * A confirmed act needs no proof and cannot hold its state back; an unconfirmed act without proof does.
 * Withdrawing a confirmation leaves the state unconfirmed and keeps the withdrawn record. The one-time
 * migration gives a state the standing it already had. Nothing is read from the web or written to disk.
 */

chdir(dirname(__DIR__, 2));
require_once 'docs_factory/config.php';
require_once 'docs_factory/utilities/regime_registry.php';
require_once 'docs_factory/utilities/migrate_act_confirmation.php';

$pass = 0;
$fail = 0;
$check = function (string $label, bool $ok, string $got = '') use (&$pass, &$fail) {
    if ($ok) {
        $pass++;
        echo "  PASS  $label\n";
    } else {
        $fail++;
        echo "  FAIL  $label  -> $got\n";
    }
};

$now = '2026-10-04T12:00:00-07:00';
$entry = [
    'verified' => true,
    'verified_by' => 'auto:corroborated',
    'regimes' => [['key' => 'condo', 'label' => 'Condominium Act', 'evidence' => []]],
    'overlays' => [['key' => 'npc', 'label' => 'Nonprofit Act', 'evidence' => []]],
];

echo "A: confirming and withdrawing\n";
$c = regimeApplyActConfirmation($entry, ['condo'], 'person:7', false, $now);
$check('confirming records who and when', ($c['entry']['regimes'][0]['person_confirmed'] ?? null) === ['by' => 'person:7', 'on' => $now], json_encode($c['entry']['regimes'][0]));
$check('it changes one act and leaves the other alone', $c['changed'] === 1 && empty($c['entry']['overlays'][0]['person_confirmed']));
$again = regimeApplyActConfirmation($c['entry'], ['condo'], 'person:7', false, $now);
$check('confirming an act already confirmed changes nothing', $again['changed'] === 0);
$both = regimeApplyActConfirmation($entry, ['condo', 'npc'], 'person:7', false, $now);
$check('several acts can be confirmed at once', $both['changed'] === 2);
$check('an unknown act changes nothing', regimeApplyActConfirmation($entry, ['nope'], 'person:7', false, $now)['changed'] === 0);

$w = regimeApplyActConfirmation($c['entry'], ['condo'], 'person:8', true, $now);
$check('withdrawing removes the confirmation', empty($w['entry']['regimes'][0]['person_confirmed']) && $w['changed'] === 1);
$check('the withdrawn confirmation is kept, with who withdrew it', ($w['entry']['regimes'][0]['confirmation_withdrawn'][0]['by'] ?? '') === 'person:7' && ($w['entry']['regimes'][0]['confirmation_withdrawn'][0]['withdrawn_by'] ?? '') === 'person:8');
$check('withdrawing leaves the state unconfirmed', $w['entry']['verified'] === false && !isset($w['entry']['verified_by']));
$check('withdrawing what was never confirmed changes nothing', regimeApplyActConfirmation($entry, ['condo'], 'person:8', true, $now)['changed'] === 0);

echo "\nB: what holds a state back\n";
$blocked = regimeAutoRatifyAssessment('us/zz', $entry);
$check('acts with no proof block the state', !$blocked['eligible'], json_encode($blocked['blockers']));
$one = regimeAutoRatifyAssessment('us/zz', $c['entry']);
$check('one confirmed act is not enough while another has no proof', !$one['eligible'] && ($one['claims']['condo']['status'] ?? '') === 'person_confirmed' && ($one['claims']['npc']['status'] ?? '') === 'no_evidence', json_encode($one['claims']));
$all = regimeAutoRatifyAssessment('us/zz', $both['entry']);
$check('every act confirmed by a person makes the state eligible', $all['eligible'] && !$all['blockers'], json_encode($all['blockers']));
$check('a confirmed act is not re-checked, so it adds no failure', $all['regressions'] === 0 && $all['evidence_checked'] === 0);

echo "\nC: the one-time migration\n";
$byPerson = ['verified' => true, 'verified_by' => 'person:3', 'verified_on' => '2026-09-01T10:00:00-07:00', 'regimes' => [['key' => 'a', 'evidence' => [['quote' => 'q']]]], 'overlays' => [['key' => 'b', 'evidence' => []]]];
$m = regimeMigrateActConfirmation($byPerson, $now);
$check('a list a person confirmed carries that person onto every act', count($m['marked']) === 2 && ($m['entry']['regimes'][0]['person_confirmed']['by'] ?? '') === 'person:3' && ($m['entry']['overlays'][0]['person_confirmed']['on'] ?? '') === '2026-09-01T10:00:00-07:00', json_encode($m['entry']));
$auto = ['verified' => true, 'verified_by' => 'auto:corroborated', 'verified_on' => '2026-09-02T10:00:00-07:00', 'regimes' => [['key' => 'a', 'evidence' => [['quote' => 'q']]]], 'overlays' => [['key' => 'b', 'evidence' => []]]];
$m = regimeMigrateActConfirmation($auto, $now);
$check('an automatically confirmed state marks only the acts that have no proof', count($m['marked']) === 1 && empty($m['entry']['regimes'][0]['person_confirmed']) && str_starts_with((string)($m['entry']['overlays'][0]['person_confirmed']['by'] ?? ''), 'migration:'), json_encode($m['entry']));
$check('an unconfirmed state is left alone', regimeMigrateActConfirmation(['verified' => false] + $auto, $now)['marked'] === []);
$check('running it again changes nothing', regimeMigrateActConfirmation($m['entry'], $now)['marked'] === []);

echo "\nD: what a card shows before any page is read\n";
$proof = [['quote' => 'q', 'url' => 'https://example.gov/x']];
$check('a person-confirmed act says so', regimeActStoredStatus(['verified' => false], ['key' => 'a', 'person_confirmed' => ['by' => 'person:1'], 'evidence' => $proof]) === 'person_confirmed');
$check('an act with no proof is not confirmed', regimeActStoredStatus(['verified' => true], ['key' => 'a', 'evidence' => []]) === 'no_evidence');
$check('an act with proof in a confirmed state is confirmed', regimeActStoredStatus(['verified' => true], ['key' => 'a', 'evidence' => $proof]) === 'confirmed');
$check('an act in an unconfirmed state shows its last blocked result', regimeActStoredStatus(['verified' => false, 'ratify_last' => ['acts' => ['a' => 'unreachable']]], ['key' => 'a', 'evidence' => $proof]) === 'unreachable');
$check('with nothing recorded it is unchecked', regimeActStoredStatus(['verified' => false], ['key' => 'a', 'evidence' => $proof]) === 'unchecked');

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
