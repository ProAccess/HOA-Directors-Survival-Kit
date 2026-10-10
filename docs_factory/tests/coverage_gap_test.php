<?php
chdir(dirname(__DIR__, 2));   // repo root, so the suite runs from any checkout
require_once 'docs_factory/config.php';
require_once 'docs_factory/utilities/source_integrity.php';

$jKey = 'us/ut';           // declares community_association + condominium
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

// One CAA source covering two subjects; nothing on the Condominium Ownership Act.
$base = [
    'sources' => [
        ['citation' => 'Utah Code § 57-8a-109', 'topic_keys' => ['meetings/notice_requirement', 'election/quorum']],
    ],
];

echo "case 1: condominium act never searched\n";
$f = sourceIntegrityCoverageGaps($jKey, $base, true);
$check('one finding', count($f) === 1, (string)count($f));
$check('code act_not_searched_yet', ($f[0]['code'] ?? '') === 'act_not_searched_yet', (string)($f[0]['code'] ?? ''));
$check('severity info', ($f[0]['severity'] ?? '') === 'info', (string)($f[0]['severity'] ?? ''));
$check('names the act', str_contains((string)$f[0]['detail'], 'Condominium Ownership Act'), '');
$check('says nothing is wrong', str_contains((string)$f[0]['detail'], 'work has not been started'), '');

echo "case 2: one of two subjects searched against it, nothing found\n";
$partial = $base;
$partial['topic_status'] = [
    'meetings/notice_requirement' => ['status' => 'no_authority_found', 'acts_searched' => ['condominium']],
];
$f = sourceIntegrityCoverageGaps($jKey, $partial, true);
$check('code act_searched_nothing_found', ($f[0]['code'] ?? '') === 'act_searched_nothing_found', (string)($f[0]['code'] ?? ''));
$check('counts 1 searched', str_starts_with((string)$f[0]['detail'], '1 subject(s)'), (string)$f[0]['detail']);
$check('offers the remaining 1', str_contains((string)$f[0]['repair'], 'remaining 1 subject(s)'), (string)$f[0]['repair']);

echo "case 3: every subject searched, nothing found -> settled, not re-offered\n";
$done = $base;
$done['topic_status'] = [
    'meetings/notice_requirement' => ['acts_searched' => ['condominium']],
    'election/quorum' => ['acts_searched' => ['condominium', 'community_association']],
];
$f = sourceIntegrityCoverageGaps($jKey, $done, true);
$check('code act_searched_nothing_found', ($f[0]['code'] ?? '') === 'act_searched_nothing_found', (string)($f[0]['code'] ?? ''));
$check('says settled', str_contains((string)$f[0]['detail'], 'settled, not outstanding'), (string)$f[0]['detail']);
$check('no further search offered', str_starts_with((string)$f[0]['repair'], 'No action.'), (string)$f[0]['repair']);

echo "case 4: an admitted qualified source also counts as searched\n";
$viaSource = $base;
$viaSource['sources'][0]['topic_discovery'] = [
    'meetings/notice_requirement' => ['regime' => 'condominium'],
    'election/quorum' => ['regime' => 'condominium'],
];
$f = sourceIntegrityCoverageGaps($jKey, $viaSource, true);
$check('code act_searched_nothing_found', ($f[0]['code'] ?? '') === 'act_searched_nothing_found', (string)($f[0]['code'] ?? ''));
$check('says settled', str_contains((string)$f[0]['detail'], 'settled, not outstanding'), (string)$f[0]['detail']);

echo "case 5: both acts cited -> no uncited finding at all\n";
$bothCited = $base;
$bothCited['sources'][] = ['citation' => 'Utah Code § 57-8-7', 'topic_keys' => ['meetings/notice_requirement']];
$f = sourceIntegrityCoverageGaps($jKey, $bothCited, true);
$codes = array_column($f, 'code');
$check('no act_not_searched_yet', !in_array('act_not_searched_yet', $codes, true), implode(',', $codes));
$check('no act_searched_nothing_found', !in_array('act_searched_nothing_found', $codes, true), implode(',', $codes));

echo "case 6: a subject missing one cited act, never searched there\n";
$check('subject-level not-searched finding', in_array('subject_act_not_searched_yet', $codes, true), implode(',', $codes));
$sub = $f[array_search('subject_act_not_searched_yet', $codes, true)];
$check('is the uncovered subject', ($sub['topic_key'] ?? '') === 'election/quorum', (string)($sub['topic_key'] ?? ''));
$check('severity info', ($sub['severity'] ?? '') === 'info', (string)($sub['severity'] ?? ''));
$check('says no search aimed at it', str_contains((string)$sub['detail'], 'No search has been aimed at'), (string)$sub['detail']);

echo "case 7: same subject, that act already searched and empty -> settled\n";
$settled = $bothCited;
$settled['topic_status'] = ['election/quorum' => ['acts_searched' => ['condominium']]];
$f = sourceIntegrityCoverageGaps($jKey, $settled, true);
$codes = array_column($f, 'code');
$check('subject-level settled finding', in_array('subject_act_searched_nothing_found', $codes, true), implode(',', $codes));
$sub = $f[array_search('subject_act_searched_nothing_found', $codes, true)];
$check('no further search offered', str_starts_with((string)$sub['repair'], 'No action.'), (string)$sub['repair']);
$check('severity info', ($sub['severity'] ?? '') === 'info', (string)($sub['severity'] ?? ''));
$check('does not claim the other act\'s rule applies', !str_contains((string)$sub['detail'], 'best answer'), (string)$sub['detail']);

echo "case 8: searched and empty, but sections of that act on file are still unread for it -> not settled\n";
$owed = ['sections' => ['condominium' => ['election/quorum' => 3]], 'parallels' => []];
$f = sourceIntegrityCoverageGaps($jKey, $settled, true, $owed);
$codes = array_column($f, 'code');
$check('subject-level reading-owed finding', in_array('subject_act_reading_owed', $codes, true), implode(',', $codes));
$sub = $f[array_search('subject_act_reading_owed', $codes, true)] ?? [];
$check('says not settled and counts the readings', str_contains((string)($sub['detail'] ?? ''), 'Not settled yet: 3 section reading(s)'), (string)($sub['detail'] ?? ''));
$check('points at the search, which reads them first', str_contains((string)($sub['repair'] ?? ''), 'New Search for Official Sources'), (string)($sub['repair'] ?? ''));

echo "case 9: an unread text page owes every subject; a parallel comparison owes its own\n";
$f = sourceIntegrityCoverageGaps($jKey, $settled, true, ['sections' => ['condominium' => ['*' => 1]], 'parallels' => []]);
$check('whole-act reading counts for the subject', in_array('subject_act_reading_owed', array_column($f, 'code'), true), implode(',', array_column($f, 'code')));
$f = sourceIntegrityCoverageGaps($jKey, $settled, true, ['sections' => [], 'parallels' => ['condominium' => ['election/quorum' => 1]]]);
$sub = $f[array_search('subject_act_reading_owed', array_column($f, 'code'), true)] ?? [];
$check('names the owed comparison', str_contains((string)($sub['detail'] ?? ''), '1 comparison(s) with a matching section'), (string)($sub['detail'] ?? ''));
$check('the search is offered for the comparison', str_contains((string)($sub['repair'] ?? ''), 'compares the matching sections'), (string)($sub['repair'] ?? ''));

echo "case 10: an act searched for every subject is not called settled while its reading is owed\n";
$f = sourceIntegrityCoverageGaps($jKey, $done, true, ['sections' => ['condominium' => ['meetings/notice_requirement' => 2]], 'parallels' => []]);
$check('still act_searched_nothing_found', ($f[0]['code'] ?? '') === 'act_searched_nothing_found', (string)($f[0]['code'] ?? ''));
$check('not called settled', !str_contains((string)$f[0]['detail'], 'settled, not outstanding'), (string)$f[0]['detail']);
$check('reading offered, not "No action"', !str_starts_with((string)$f[0]['repair'], 'No action.'), (string)$f[0]['repair']);

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
