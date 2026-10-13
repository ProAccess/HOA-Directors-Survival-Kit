<?php

/**
 * Advisory detectors (reader_doctor.php): slow decay on one site, and a stored setting that contradicts the sources.
 * District of Columbia, 2026-10-12: six of 24 sources on one law firm's site returned 404 (a quarter, not a burst), and
 * a "secondary only" setting learned two weeks earlier confined every search to that firm while the Council's own
 * site read fine. Neither is a mass flip. These detectors are free, deterministic and hold nothing.
 */

chdir(dirname(__DIR__, 2));
require_once 'docs_factory/config.php';
require_once 'docs_factory/utilities/legal_maint.php';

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

$tmp = sys_get_temp_dir() . '/reader_advisory_test_' . getmypid() . '.json';
@unlink($tmp);
readerIncidentsPath($tmp);

$src = static fn(string $host, string $status = 'ok', string $path = '/a'): array => [
    'citation' => 'D.C. Code § 42-1903.08 (' . $host . $path . ')', 'url' => 'https://' . $host . $path, 'link_status' => $status, 'admission_status' => 'admitted',
];
$many = static function (string $host, int $total, int $dead) use ($src): array {
    $out = [];
    for ($i = 0; $i < $total; $i++) $out[] = $src($host, $i < $dead ? 'not_found' : 'ok', '/p' . $i);
    return $out;
};
$firm = 'www.lawfirm.example.com';
$gov = 'code.dccouncil.gov';
$gate = ['authority_preference' => 'secondary_only', 'search_domains' => [$firm], 'reason' => 'The official site could not be verified.', 'learned' => true];

// --- Slow decay: the threshold ------------------------------------------------------------------------------
$kinds = static fn(array $rules, string $j = 'test/adv'): array => array_map(static fn($f) => $f['signature'] . '/' . $f['kind'], readerAdvisoryFindings($j, $rules));
$check('six of 24 on one site is decay (DC\'s shape)', in_array('host_decay/secondary_site_losing_pages', $kinds(['sources' => $many($firm, 24, 6)])), json_encode($kinds(['sources' => $many($firm, 24, 6)])));
$check('two dead pages are ordinary link rot', $kinds(['sources' => $many($firm, 24, 2)]) === []);
$check('three of thirty is under the share and is not decay', $kinds(['sources' => $many($firm, 30, 3)]) === []);
$check('three of twelve is decay', $kinds(['sources' => $many($firm, 12, 3)]) !== []);
$withOthers = array_merge($many($firm, 10, 0), $many('other.example.com', 10, 0), $many($gov, 10, 4));
$check('decay is judged per site, not across the state', array_column(readerAdvisoryFindings('test/adv', ['sources' => $withOthers]), 'host') === [$gov]);
$check('a page that cannot be reached is not counted as gone', $kinds(['sources' => array_map(static fn($s) => ['link_status' => 'unreachable'] + $s, $many($firm, 10, 0))]) === []);
$rejected = $many($firm, 10, 0);
foreach (array_slice(array_keys($rejected), 0, 6) as $i) $rejected[$i] = ['link_status' => 'not_found', 'admission_status' => 'rejected'] + $rejected[$i];
$check('rejected sources are ignored', $kinds(['sources' => $rejected]) === []);
$official = readerAdvisoryFindings('test/adv', ['sources' => $many($gov, 10, 5)])[0] ?? [];
$check('an official site losing pages is described as that', ($official['kind'] ?? '') === 'official_site_losing_pages' && str_contains($official['explanation'] ?? '', 'rearranging'), json_encode($official));

// --- The move-to-official action is offered only when it can work ---------------------------------------------
$f = readerAdvisoryFindings('test/adv', ['sources' => array_merge($many($firm, 12, 4), $many($gov, 3, 0))])[0];
$check('with official sources reading, the free upgrade is offered', $f['actions'] === ['move_to_official']);
$f = readerAdvisoryFindings('test/adv', ['sources' => $many($firm, 12, 4)])[0];
$check('with no official source reading and no builder it is not offered', $f['actions'] === []);
$f = readerAdvisoryFindings('us/dc', ['sources' => $many($firm, 12, 4)])[0];
$check('a state with an official page builder is offered it', $f['actions'] === ['move_to_official']);

// --- Settings that contradict the sources ---------------------------------------------------------------------
$both = readerAdvisoryFindings('test/adv', ['sources' => array_merge($many($firm, 24, 6), $many($gov, 3, 0)), 'source_discovery' => $gate]);
$check('searches confined to a failing site are flagged', in_array('config_drift/search_confined_to_failing_site', array_map(static fn($f) => $f['signature'] . '/' . $f['kind'], $both)));
$check('a search restriction on a healthy site is not', array_filter(readerAdvisoryFindings('test/adv', ['sources' => $many($firm, 24, 0), 'source_discovery' => $gate]), static fn($f) => $f['signature'] === 'config_drift') === []);
$person = ['learned' => false] + $gate;
$drift = static fn(array $d, int $officialOk): array => array_values(array_filter(readerAdvisoryFindings('test/adv', ['sources' => array_merge($many($firm, 5, 0), $many($gov, $officialOk, 0)), 'source_discovery' => $d]), static fn($f) => $f['kind'] === 'gate_contradicted'));
$check('a person-set gate contradicted by official sources reading is flagged', count($drift($person, 2)) === 1);
$check('one official source reading is not yet a contradiction', $drift($person, 1) === []);
$check('a learned gate is left to lift itself', $drift($gate, 5) === []);
$check('a clean state has no findings', readerAdvisoryFindings('test/adv', ['sources' => $many($gov, 10, 0)]) === []);

// --- Mass additions-only changed sections (the Michigan shape) -----------------------------------------------------------
$now = time();
$withChange = static function (string $host, int $total, int $changed, array $change = []) use ($many, $now): array {
    $rules = $many($host, $total, 0);
    foreach (array_slice(array_keys($rules), 0, $changed) as $i) {
        $rules[$i]['topic_discovery'] = ['meetings/notice' => ['verification' => ['change' => $change + [
            'detected_at' => date('c', $now - $i * 60), 'baseline_content_hash' => 'a' . $i, 'current_content_hash' => 'b' . $i, 'words_added' => 413, 'words_removed' => 0,
        ]]]];
    }
    return ['sources' => $rules];
};
$massKinds = static fn(array $rules): array => array_column(array_filter(readerAdvisoryFindings('test/adv', $rules), static fn($f) => $f['signature'] === 'mass_change'), 'host');
$check('fifteen of thirty-eight sources with text added and none removed is flagged (Michigan)', $massKinds($withChange($gov, 38, 15)) === [$gov], json_encode($massKinds($withChange($gov, 38, 15))));
$check('two such sections are an ordinary amendment', $massKinds($withChange($gov, 10, 2)) === []);
$check('three of forty is under the share', $massKinds($withChange($gov, 40, 3)) === []);
$check('sections where words were also removed are not counted', $massKinds($withChange($gov, 12, 6, ['words_removed' => 5])) === []);
$check('a handful of words added is not counted', $massKinds($withChange($gov, 12, 6, ['words_added' => 8])) === []);
$reviewed = $withChange($gov, 12, 6, ['ai_review' => ['pair' => 'x', 'version' => 99]]);
foreach ($reviewed['sources'] as $i => $s) if (isset($s['topic_discovery'])) {
    $c = &$reviewed['sources'][$i]['topic_discovery']['meetings/notice']['verification']['change'];
    $c['ai_review'] = ['pair' => $c['baseline_content_hash'] . '|' . $c['current_content_hash'], 'version' => SOURCE_CHANGE_REVIEW_VERSION];
    unset($c);
}
$check('changes the AI has already compared are left to that review', $massKinds($reviewed) === []);
$spread = $withChange($gov, 12, 6);
foreach (array_keys($spread['sources']) as $i) if (isset($spread['sources'][$i]['topic_discovery'])) $spread['sources'][$i]['topic_discovery']['meetings/notice']['verification']['change']['detected_at'] = date('c', $now - ($i < 2 ? 0 : 3 * 86400));
$check('changes noticed days apart are not one pass (two recent, four days old)', $massKinds($spread) === []);
$mc = array_values(array_filter(readerAdvisoryFindings('test/adv', $withChange($gov, 38, 15)), static fn($f) => $f['signature'] === 'mass_change'))[0];
$check('the finding says what it is and what to do', str_contains($mc['explanation'], '15 of 38') && str_contains($mc['suggestion'], 'Check Source Health') && $mc['counts'] === ['changed' => 15, 'of' => 38] && count($mc['samples']) === 3);

// --- Incidents: open, update, resolve, dismiss -----------------------------------------------------------------
$rules = ['sources' => $many($firm, 24, 6), 'source_discovery' => $gate];
$opened = readerAdvisorySync('test/adv', 'system', $rules, true);
$all = readerIncidentsLoad();
$check('findings open advisory incidents', count($opened) === 2 && count($all) === 2, json_encode(array_keys($all)));
$one = $all[$opened[0]];
$check('an advisory incident holds nothing and waits for a person', $one['advisory'] === true && $one['status'] === 'needs_person' && $one['signature'] === 'host_decay', json_encode($one));
$check('it carries a plain explanation and a suggestion', strlen($one['explanation']) > 80 && strlen($one['suggestion']) > 20 && $one['counts'] === ['dead' => 6, 'of' => 24]);
$check('syncing again opens nothing new', readerAdvisorySync('test/adv', 'system', $rules, true) === [] && count(readerIncidentsLoad()) === 2);
$check('test states are skipped unless forced', readerAdvisorySync('test/adv2', 'system', $rules) === [] && count(readerIncidentsLoad()) === 2);
$rules['sources'] = $many($firm, 24, 8);
readerAdvisorySync('test/adv', 'system', $rules, true);
$check('counts are kept current', readerIncidentsLoad()[$opened[0]]['counts']['dead'] === 8);
$check('an advisory step is listed for the state, optional', array_filter(readerIncidentsOpen('test/adv', 'system'), static fn($i) => !empty($i['advisory'])) !== []);

$check('only an advisory problem can be dismissed', readerDismissIncident('deadbeef0000', 'x')['ok'] === false);
$check('dismissing closes it', readerDismissIncident($opened[0], 'tester')['ok'] === true && readerIncidentsLoad()[$opened[0]]['status'] === 'dismissed');
readerAdvisorySync('test/adv', 'system', $rules, true);
$check('a dismissed problem stays quiet', readerIncidentsLoad()[$opened[0]]['status'] === 'dismissed');
$rules['sources'] = $many($firm, 24, 12);
readerAdvisorySync('test/adv', 'system', $rules, true);
$check('it reopens only when clearly worse', readerIncidentsLoad()[$opened[0]]['status'] === 'needs_person');

$rules = ['sources' => $many($gov, 24, 0), 'source_discovery' => ['authority_preference' => 'official_first']];
readerAdvisorySync('test/adv', 'system', $rules, true);
$statuses = array_column(readerIncidentsLoad(), 'status');
$check('incidents resolve themselves once the cause is gone', $statuses === ['resolved', 'resolved'], json_encode($statuses));

// --- The report for an advisory problem ------------------------------------------------------------------------
$noSamples = readerAdvisoryFindings('test/adv', ['sources' => array_merge($many($firm, 5, 0), $many($gov, 3, 0)), 'source_discovery' => $person])[0];
$incident = ['id' => 'x', 'jurisdiction' => 'test/adv', 'host' => '', 'advisory' => true, 'signature' => 'config_drift', 'title' => $noSamples['title'], 'explanation' => $noSamples['explanation'], 'suggestion' => $noSamples['suggestion'], 'samples' => [], 'history' => [['at' => date('c'), 'event' => 'opened', 'detail' => 'x']]];
$md = readerDeveloperReportMarkdown($incident);
$check('the report names the problem and suggests a step', str_contains($md, $noSamples['title']) && str_contains($md, '## Suggested next step'));
$check('the report reproduces with the free scan, not a page check it has no page for', str_contains($md, 'reader_doctor_cli.php --scan') && !str_contains($md, 'verifyCandidateContainsSection'));

@unlink($tmp);
@unlink($tmp . '.lock');
echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
