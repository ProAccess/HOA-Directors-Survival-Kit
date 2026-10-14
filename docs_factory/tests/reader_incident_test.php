<?php

/**
 * Reader incidents: many sources on one site failing the same way at once is a reading fault, not the law.
 * Alabama, 2026-10-12: all of its alison.legislature.state.al.us sources flipped from ok to "unreadable" in one pass
 * when the site's data service changed, and lost their verified status. These tests replay that shape and check that
 * the last good results are kept, that one genuinely broken source is still reported, and that an incident resolves
 * once the site reads correctly again.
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

$tmp = sys_get_temp_dir() . '/reader_incidents_test_' . getmypid() . '.json';
@unlink($tmp);
readerIncidentsPath($tmp);

$okSource = static function (string $section, string $host = 'alison.legislature.state.al.us'): array {
    return [
        'citation' => 'Ala. Code § ' . $section,
        'url' => 'https://' . $host . '/code-of-alabama?section=' . $section,
        'link_status' => 'ok',
        'link_status_detail' => 'Cited section is still displayed on this page.',
        'link_checked_at' => '2026-09-29T15:50:57-07:00',
        'last_verified' => '2026-10-05T15:42:56-07:00',
        'last_verified_method' => 'ai',
    ];
};
$unreadable = static fn(string $section): array => [
    'status' => 'unreadable_content',
    'detail' => 'The page is online and answers normally, but no text could be extracted from it.',
    'url' => 'https://alison.legislature.state.al.us/code-of-alabama?section=' . $section,
];

// --- A whole site flips: Alabama's shape -------------------------------------------------------------------
$sections = ['35-20-1', '35-20-2', '35-20-4', '35-20-5', '35-20-9', '35-20-11'];
$rules = ['sources' => array_map($okSource, $sections)];
$rules['sources'][] = $okSource('x', 'www.hopb.co');
$now = time();
$at = date('c', $now);

// Flipped one at a time, as the per-source screening requests do; the guard runs at each save.
$opened = [];
foreach ($sections as $i => $section) {
    applySourceLinkVerdict($rules['sources'][$i], $unreadable($section), $at, 'test/reader');
    $opened = array_merge($opened, readerIncidentGuardRules('test/reader', 'system', $rules, $now));
}
$check('one incident is opened for the site', count($opened) === 1, json_encode($opened));
$incident = readerIncidentOpenFor('test/reader', 'system', 'alison.legislature.state.al.us');
$check('the incident names the site and the verdict', $incident !== null && $incident['verdict'] === 'unreadable_content' && $incident['signature'] === 'mass_flip');
$allKept = true;
foreach ($sections as $i => $_) {
    $s = $rules['sources'][$i];
    if (($s['link_status'] ?? '') !== 'ok' || ($s['last_verified'] ?? '') !== '2026-10-05T15:42:56-07:00' || ($s['last_verified_method'] ?? '') !== 'ai' || ($s['link_suspect']['status'] ?? '') !== 'unreadable_content') {
        $allKept = false;
    }
}
$check('every flipped source keeps its last good result, including the ones flipped before the threshold', $allKept, json_encode($rules['sources'][0]));
$check('the new reading is kept as a suspicion, not hidden', ($rules['sources'][5]['link_suspect']['incident'] ?? '') === $incident['id']);
$check('the other site is untouched', !isset($rules['sources'][6]['link_suspect']) && ($rules['sources'][6]['link_status'] ?? '') === 'ok');
$check('no snapshot is left behind', !array_filter($rules['sources'], static fn($s) => isset($s['reader_flip'])));

// While the incident is open, a further failing reading is held straight away.
applySourceLinkVerdict($rules['sources'][0], $unreadable('35-20-1'), date('c', $now + 60), 'test/reader');
readerIncidentGuardRules('test/reader', 'system', $rules, $now + 60);
$check('a later failure on the same site is held too', ($rules['sources'][0]['link_status'] ?? '') === 'ok' && isset($rules['sources'][0]['link_suspect']));

// The site reads correctly again (a repair): each source clears, then the incident resolves.
foreach ($sections as $i => $section) {
    applySourceLinkVerdict($rules['sources'][$i], ['status' => 'ok', 'detail' => 'Cited section is still displayed on this page.', 'url' => 'https://alison.legislature.state.al.us/code-of-alabama?section=' . $section], date('c', $now + 120 + $i), 'test/reader');
}
readerIncidentGuardRules('test/reader', 'system', $rules, $now + 200);
$check('a source that reads correctly again loses its suspicion', !array_filter($rules['sources'], static fn($s) => isset($s['link_suspect'])));
$check('the incident resolves once nothing is held', readerIncidentOpenFor('test/reader', 'system', 'alison.legislature.state.al.us') === null
    && (readerIncidentsLoad()[$incident['id']]['status'] ?? '') === 'resolved');

// --- One genuinely broken source is still reported --------------------------------------------------------
@unlink($tmp);
$rules = ['sources' => array_map($okSource, $sections)];
applySourceLinkVerdict($rules['sources'][2], ['status' => 'section_missing', 'detail' => 'The cited section is not on this page.', 'url' => $rules['sources'][2]['url']], $at, 'test/reader');
readerIncidentGuardRules('test/reader', 'system', $rules, $now);
$check('a single failure is not an incident', readerIncidentsLoad() === []);
$check('a single failure is recorded as it is', ($rules['sources'][2]['link_status'] ?? '') === 'section_missing' && !isset($rules['sources'][2]['last_verified']));

// Two of six is below half, even with the minimum count met by a third elsewhere in time.
$rules = ['sources' => array_map($okSource, $sections)];
foreach ([0, 1] as $i) applySourceLinkVerdict($rules['sources'][$i], $unreadable($sections[$i]), $at, 'test/reader');
readerIncidentGuardRules('test/reader', 'system', $rules, $now);
$check('two failures on a site of six are not an incident', readerIncidentsLoad() === []);
// A flip older than the window no longer counts.
$old = date('c', $now - READER_FLIP_WINDOW_SECS - 10);
$rules = ['sources' => array_map($okSource, $sections)];
foreach ([0, 1, 2, 3] as $i) applySourceLinkVerdict($rules['sources'][$i], $unreadable($sections[$i]), $i < 2 ? $old : $at, 'test/reader');
readerIncidentGuardRules('test/reader', 'system', $rules, $now);
$check('failures a day apart are not counted together', readerIncidentsLoad() === []);
$check('an expired snapshot is removed', !isset($rules['sources'][0]['reader_flip']));

// A dead link (404) for many sources on one site is still a site event worth holding: the law did not vanish.
$rules = ['sources' => array_map($okSource, $sections)];
foreach ($sections as $i => $section) applySourceLinkVerdict($rules['sources'][$i], ['status' => 'not_found', 'detail' => 'HTTP 404 — the page is gone.', 'url' => $rules['sources'][$i]['url']], $at, 'test/reader');
readerIncidentGuardRules('test/reader', 'system', $rules, $now);
$check('a whole site of 404s opens an incident', count(readerIncidentsOpen('test/reader')) === 1);

// A whole site of bills is a fact about what is cited, not a reading fault: nothing is held back and no incident opens
// (Mississippi's 16 sources all cite HB 1554).
@unlink($tmp);
$rules = ['sources' => array_map($okSource, $sections)];
foreach ($sections as $i => $section) applySourceLinkVerdict($rules['sources'][$i], ['status' => 'bill_not_statute', 'detail' => 'Page is a bill or session law, not the codified statute.', 'url' => $rules['sources'][$i]['url']], $at, 'test/reader');
readerIncidentGuardRules('test/reader', 'system', $rules, $now);
$check('a whole site of bills opens no incident', readerIncidentsOpen('test/reader') === [], json_encode(readerIncidentsOpen('test/reader')));
$check('and each source reports the bill', count(array_filter($rules['sources'], static fn($s) => ($s['link_status'] ?? '') === 'bill_not_statute' && !isset($s['link_suspect']))) === count($sections));

@unlink($tmp);
@unlink($tmp . '.lock');
echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
