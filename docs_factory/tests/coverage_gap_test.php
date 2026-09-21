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

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
