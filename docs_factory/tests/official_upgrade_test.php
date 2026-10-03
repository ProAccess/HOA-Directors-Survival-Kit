<?php

/**
 * Deciding what to upgrade to an official page, and when to look again. No network and no writes.
 *
 * A secondary source is a fallback until the state's own page is proven. The free check repeats only when the
 * state's pattern changes; the paid search repeats at most yearly, and is spread across chapters so the proofs it
 * yields can teach the state's pattern, which then finishes every other source for nothing.
 */

chdir(dirname(__DIR__, 2));
require_once 'docs_factory/config.php';
require_once 'docs_factory/utilities/official_upgrade.php';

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

$now = strtotime('2026-10-01T12:00:00-07:00');
$sources = [
    0 => ['citation' => 'Tenn. Code Ann. § 66-27-401', 'url' => 'https://communityassociations.law/tennessee-condominium-act/'],
    1 => ['citation' => 'Tenn. Code Ann. § 66-27-402', 'url' => 'https://www.tn.gov/x|https://communityassociations.law/y'],
    2 => ['citation' => 'Tenn. Code Ann. § 66-27-403', 'url' => 'https://communityassociations.law/z', 'admission_status' => 'rejected'],
    3 => ['citation' => 'Condominium Act generally', 'url' => 'https://communityassociations.law/w'],
    4 => ['citation' => 'Tenn. Code Ann. § 66-27-502', 'url' => 'https://law.justia.com/codes/tennessee/66-27-502'],
    5 => ['citation' => 'Tenn. Code Ann. § 48-58-301', 'url' => 'https://law.justia.com/codes/tennessee/48-58-301'],
];

echo "A: only admitted sources on a secondary site with a section are candidates\n";
$candidates = officialUpgradeCandidates($sources);
$check('secondary sources are candidates', array_keys($candidates) === [0, 4, 5], json_encode(array_keys($candidates)));
$check('one already on an official page is not', !isset($candidates[1]));
$check('a rejected source is not', !isset($candidates[2]));
$check('a citation naming no section is not', !isset($candidates[3]));

echo "\nB: a free check repeats only when the pattern changes\n";
$fresh = $sources[0];
$check('no pattern, nothing owed', officialUpgradeFreeDue($fresh, '', $now) === false);
$check('a pattern never tried against this source is owed', officialUpgradeFreeDue($fresh, 'learned-1', $now) === true);
$tried = $fresh + ['official_upgrade' => ['pattern_on' => 'learned-1', 'free_checked_at' => '2026-09-01T00:00:00-07:00']];
$check('the same pattern is not tried again', officialUpgradeFreeDue($tried, 'learned-1', $now) === false);
$check('a new pattern is tried', officialUpgradeFreeDue($tried, 'learned-2', $now) === true);
$old = $fresh + ['official_upgrade' => ['pattern_on' => 'learned-1', 'free_checked_at' => '2025-01-01T00:00:00-07:00']];
$check('and the same pattern again after a year', officialUpgradeFreeDue($old, 'learned-1', $now) === true);

echo "\nC: a paid search is owed once, then yearly\n";
$check('never searched is owed', officialUpgradeProbeDue($fresh, $now) === true);
$check('searched recently is not', officialUpgradeProbeDue($fresh + ['official_upgrade' => ['probe_checked_at' => '2026-06-01T00:00:00-07:00']], $now) === false);
$check('searched over a year ago is owed again', officialUpgradeProbeDue($fresh + ['official_upgrade' => ['probe_checked_at' => '2025-06-01T00:00:00-07:00']], $now) === true);
$check('a free check does not count as a search', officialUpgradeProbeDue($fresh + ['official_upgrade' => ['free_checked_at' => '2026-09-30T00:00:00-07:00']], $now) === true);

echo "\nD: searches are spread across chapters and capped\n";
$many = [];
foreach (['66-27-401', '66-27-402', '66-27-403', '66-27-404', '48-58-301', '48-58-302', '35-5-101'] as $i => $section) {
    $many[$i] = ['citation' => 'Tenn. Code Ann. § ' . $section, 'url' => 'https://x.example/' . $i];
}
$order = officialUpgradeProbeOrder($many, 4);
$chapters = array_map(static fn(int $i): string => sourceSectionChapter(sourceExtractPrimarySectionToken($many[$i]['citation'])), $order);
$check('at most the limit', count($order) === 4, json_encode($order));
$check('each of the first three picks is from a different chapter', count(array_unique(array_slice($chapters, 0, 3))) === 3, json_encode($chapters));
$check('every source is eventually reachable', count(officialUpgradeProbeOrder($many, 99)) === 7);
$check('no duplicates', count(array_unique(officialUpgradeProbeOrder($many, 99))) === 7);

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
