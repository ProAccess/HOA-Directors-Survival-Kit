<?php

/**
 * Parallel sections across sibling acts: the counterpart mapping and the plan of checks owed. Pure; no network,
 * no AI and no writes. Uses Pennsylvania's declared group (Title 68 §§ 33xx / 43xx / 53xx).
 */

chdir(dirname(__DIR__, 2));
require_once 'docs_factory/config.php';
require_once 'docs_factory/utilities/section_parallels.php';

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

$twins = sectionParallelCounterparts('us/pa', '68 Pa.C.S. § 3303 (Uniform Condominium Act), Executive board members and officers');
$byAct = array_column($twins, 'citation', 'act');
ksort($byAct);
$check('a condominium section maps to its cooperative and planned-community twins',
    array_keys($byAct) === ['cooperative', 'planned_community']
    && str_starts_with($byAct['cooperative'], '68 Pa.C.S. § 4303')
    && str_starts_with($byAct['planned_community'], '68 Pa.C.S. § 5303'), json_encode($twins));
$check('a twin citation names its own act', str_contains($byAct['planned_community'] ?? '', 'Planned Community'), json_encode($byAct));

$back = array_column(sectionParallelCounterparts('us/pa', '68 Pa.C.S. § 5303(b)'), 'token', 'act');
ksort($back);
$check('a planned-community subsection maps back to the whole twin sections', $back === ['condominium' => '3303', 'cooperative' => '4303'], json_encode($back));

$check('a Title 15 nonprofit section has no twins', sectionParallelCounterparts('us/pa', '15 Pa.C.S. § 5303') === []);
$check('a state with no declared group has none', sectionParallelGroups('us/fl') === [] && sectionParallelCounterparts('us/fl', 'Fla. Stat. § 720.303') === []);

$topic = 'assessments/special_assessment_procedures';
$source = static fn(string $citation, string $status = 'admitted', array $extra = []): array => ['citation' => $citation, 'admission_status' => $status, 'topic_keys' => [$topic]] + $extra;
$planned = static fn(array $sources, array $ledger = []): array => array_column(sectionParallelPlan('us/pa', ['sources' => $sources], [$topic], $ledger), 'token');

$check('an admitted section owes a check of each twin', $planned([$source('68 Pa.C.S. § 3303')]) === ['4303', '5303']);
$check('a twin already carrying the subject is not checked',
    $planned([$source('68 Pa.C.S. § 3303'), $source('68 Pa.C.S. § 5303(b)')]) === ['4303']);
$check('a twin set aside for the subject is not checked again',
    $planned([$source('68 Pa.C.S. § 3303'), $source('68 Pa.C.S. § 5303', 'rejected', ['admission_rejected_by' => 'user'])]) === ['4303']);
$check('a twin only exhausted by search is still checked',
    $planned([$source('68 Pa.C.S. § 3303'), $source('68 Pa.C.S. § 5303', 'rejected', ['admission_rejected_by' => 'auto_exhausted'])]) === ['4303', '5303']);
$check('a twin judged recently is not asked again',
    $planned([$source('68 Pa.C.S. § 3303')], [$topic . '|planned_community|5303' => ['at' => date('c'), 'same' => 'no']]) === ['4303']);
$check('a twin judged long ago is asked again',
    $planned([$source('68 Pa.C.S. § 3303')], [$topic . '|planned_community|5303' => ['at' => date('c', strtotime('-400 days')), 'same' => 'no']]) === ['4303', '5303']);
$check('two records of one section owe one check of each twin',
    $planned([$source('68 Pa.C.S. § 3303'), $source('68 Pa.C.S. § 3303(c)')]) === ['4303', '5303']);
$check('a pending source owes nothing', $planned([$source('68 Pa.C.S. § 3303', 'pending')]) === []);
$check('another subject is not planned', sectionParallelPlan('us/pa', ['sources' => [$source('68 Pa.C.S. § 3303')]], ['meetings/open_meetings'], []) === []);

$problems = regimeRegistryProblems();
$check('the registry declarations pass validation', !array_filter($problems['errors'], static fn($e) => str_contains($e, 'section_parallels')), json_encode($problems['errors']));

// North Carolina: the sibling acts share article and section numbers under different chapter prefixes.
$nc = array_column(sectionParallelCounterparts('us/nc', 'N.C. Gen. Stat. § 47C-3-102(a)(11)'), 'token', 'act');
$check('a 47C section maps to its 47F twin by prefix', $nc === ['planned_community' => '47F-3-102'], json_encode($nc));
$check('a 47F section maps back to 47C', array_column(sectionParallelCounterparts('us/nc', 'N.C. Gen. Stat. § 47F-3-107.1'), 'token') === ['47C-3-107.1']);
$check('a 47A unit-ownership section has no twin', sectionParallelCounterparts('us/nc', 'N.C. Gen. Stat. § 47A-13') === []);
$many = sectionParallelCounterparts('us/nc', 'N.C. Gen. Stat. §§ 47F-3-118, 47C-4-109');
$check('every section a citation names gets its twin', array_column($many, 'token') === ['47C-3-118', '47F-4-109'], json_encode($many));
$check('each twin remembers which section it came from', array_column($many, 'from_token') === ['47F-3-118', '47C-4-109']);

$ncSource = static fn(string $citation): array => ['citation' => $citation, 'admission_status' => 'admitted', 'topic_keys' => [$topic]];
$ncPlan = static fn(array $sources): array => array_column(sectionParallelPlan('us/nc', ['sources' => $sources], [$topic], []), 'token');
$check('a citation naming both twins owes nothing', $ncPlan([$ncSource('N.C. Gen. Stat. §§ 47F-3-102, 47F-3-107.1, 47C-3-102')]) === ['47C-3-107.1'], json_encode($ncPlan([$ncSource('N.C. Gen. Stat. §§ 47F-3-102, 47F-3-107.1, 47C-3-102')])));
$check('a twin named in another source counts as held', $ncPlan([$ncSource('N.C. Gen. Stat. § 47C-3-102'), $ncSource('N.C. Gen. Stat. §§ 47F-3-115, 47F-3-102')]) === ['47C-3-115']);

$check('offsets and prefixes do not mix', sectionParallelMapToken('3303', 3000, '47F-') === '' && sectionParallelMapToken('47C-3-102', '47C-', '47F-') === '47F-3-102' && sectionParallelMapToken('47A-13', '47C-', '47F-') === '');

$records = ['sources' => [
    ['citation' => 'N.C. Gen. Stat. §§ 47C-3-107.1, 47C-3-102', 'url' => 'https://x/both', 'admission_status' => 'admitted'],
    ['citation' => 'N.C. Gen. Stat. § 47C-3-107.1 (Procedures for fines)', 'url' => 'https://x/own', 'admission_status' => 'rejected'],
    ['citation' => 'N.C. Gen. Stat. § 47C-3-107.1 (Procedures for fines)', 'url' => 'https://x/own', 'admission_status' => 'admitted'],
]];
$joined = sectionParallelExistingRecord('us/nc', $records, 'condominium', '47C-3-107.1');
$check('a twin joins the admitted record of that one section', ($joined['url'] ?? '') === 'https://x/own', json_encode($joined));
$check('no record of the section means a new one', sectionParallelExistingRecord('us/nc', $records, 'condominium', '47C-3-106') === null);

// The comparison ledger lives beside the reading index and must survive the index being reloaded and saved.
$scratchKey = 'test/parallels_ledger_' . getmypid();
$scratchPath = sectionIndexPath($scratchKey, 'system');
sectionIndexUpdate($scratchKey, 'system', static function (array &$index): bool { $index['parallels']['t|a|1'] = ['same' => 'no', 'at' => date('c')]; return true; });
sectionIndexUpdate($scratchKey, 'system', static function (array &$index): bool { $index['parallels']['t|a|2'] = ['same' => 'absent', 'at' => date('c')]; return true; });
sectionIndexUpdate($scratchKey, 'system', static function (array &$index): bool { $index['documents']['d'] = []; return true; });
$kept = array_keys((array)(sectionIndexLoad($scratchKey, 'system')['parallels'] ?? []));
$check('each comparison is kept, and a later reading-index save keeps them all', $kept === ['t|a|1', 't|a|2'], json_encode($kept));
@unlink($scratchPath);
@unlink(legalDataLockPath($scratchPath));
@rmdir(dirname($scratchPath));
@rmdir(dirname($scratchPath, 2));

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
