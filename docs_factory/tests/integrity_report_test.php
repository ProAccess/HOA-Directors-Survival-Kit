<?php
/**
 * Builds its own jurisdiction rather than asserting against live data: the earlier version
 * pinned itself to Alaska's pending findings and broke the moment those were legitimately
 * cleared, reporting a failure where the app had worked correctly.
 */
chdir(dirname(__DIR__, 2));   // repo root, so the suite runs from any checkout
require_once 'docs_factory/config.php';
require_once 'docs_factory/utilities/source_integrity.php';

$pass = 0; $fail = 0;
$check = function (string $l, bool $ok, string $got = '') use (&$pass, &$fail) {
    if ($ok) { $pass++; echo "  PASS  $l\n"; } else { $fail++; echo "  FAIL  $l -> $got\n"; }
};

$jKey = 'test/integrity';
$dir = systemBase() . '/jurisdictions/' . $jKey;
@mkdir($dir, 0775, true);

$changed = ['words_added' => 10, 'words_removed' => 2, 'detected_at' => date('c'), 'current_content_hash' => 'abc'];
$src = function (string $cite, array $topics, bool $withChange) use ($changed): array {
    $td = [];
    foreach ($topics as $t) {
        $td[$t] = ['verification' => ['content_hash' => 'old', 'excerpt_opening' => 'x'] + ($withChange ? ['change' => $changed] : [])];
    }
    return ['citation' => $cite, 'url' => 'https://e.gov/x#1', 'link_status' => 'ok',
        'topic_keys' => $topics, 'topic_discovery' => $td];
};

// One source covering two subjects, one covering one: 3 findings, 2 sources.
file_put_contents($dir . '/rules.json', json_encode([
    'jurisdiction_label' => 'Integrity Test',
    'sources' => [
        $src('Test Code 1-1-1', ['a/one', 'a/two'], true),
        $src('Test Code 2-2-2', ['b/one'], true),
        $src('Test Code 3-3-3', ['c/one'], false),
    ],
], JSON_PRETTY_PRINT));

$rep = sourceIntegrityGroupedReport($jKey, 'system');
$g = null;
foreach ((array)$rep['groups'] as $grp) if (($grp['code'] ?? '') === 'source_text_changed') $g = $grp;

$check('a law change is reported', is_array($g), 'missing');
$check('findings count every subject (3)', (int)($g['count'] ?? 0) === 3, (string)($g['count'] ?? 0));
$check('source count counts sources (2)', (int)($g['source_count'] ?? 0) === 2, (string)($g['source_count'] ?? 0));
$seen = array_map(static fn($e) => (int)($e['source_index'] ?? -1), (array)($g['examples'] ?? []));
$check('no source is listed twice', count($seen) === count(array_unique($seen)), json_encode($seen));
$check('internal index list is not leaked', !array_key_exists('source_indexes', (array)$g), 'leaked');

$check('severity is its own category', (string)($g['severity'] ?? '') === 'changed', (string)($g['severity'] ?? ''));
$check('label does not accuse the record', str_contains((string)($g['label'] ?? ''), 'text changed') && !str_contains(strtolower((string)($g['label'] ?? '')), 'record'), (string)($g['label'] ?? ''));
$check('detail says nothing is broken', str_contains((string)($g['detail'] ?? ''), 'Nothing on file is broken'), '');
$check('an uncompared change is not called a change in the law', str_contains((string)($g['detail'] ?? ''), 'have not been compared yet') && !str_contains((string)($g['detail'] ?? ''), 'The law itself has moved on'), (string)($g['detail'] ?? ''));
$check('law changes are tallied separately', (int)($rep['counts']['changed'] ?? 0) === 3, (string)($rep['counts']['changed'] ?? 0));
// This fixture declares no acts, so it also raises act_not_recorded per subject - genuine
// review findings. What matters is that no LAW CHANGE is filed among them.
$reviewCodes = [];
foreach ((array)$rep['groups'] as $grp) {
    if ((string)($grp['severity'] ?? '') === 'review') $reviewCodes[] = (string)$grp['code'];
}
foreach ((array)$rep['deferred_groups'] as $grp) {
    if ((string)($grp['severity'] ?? '') === 'review') $reviewCodes[] = (string)$grp['code'];
}
$check('no law change is filed as a review finding',
    !in_array('source_text_changed', $reviewCodes, true), json_encode($reviewCodes));
$check('the review tally excludes the 3 law changes',
    (int)($rep['counts']['review'] ?? 0) + (int)($rep['counts']['changed'] ?? 0) === (int)$rep['total'] - (int)($rep['counts']['info'] ?? 0),
    'review=' . (int)($rep['counts']['review'] ?? 0) . ' changed=' . (int)($rep['counts']['changed'] ?? 0) . ' total=' . (int)$rep['total']);

@unlink($dir . '/rules.json');
@rmdir($dir);
@rmdir(dirname($dir));
$check('scratch jurisdiction removed', !is_dir($dir), $dir);

$unmatched = [
    'citation' => 'Ala. Code § 6-5-336',
    'admission_rejected_reason' => 'This citation does not fall under any act recorded for this state.',
];
$acknowledgement = sourceIntegrityManualRestoreAcknowledgement($unmatched, '2026-10-13T14:51:08-07:00');
$check('manual restore acknowledges only a prior unmatched-citation rejection', is_array($acknowledgement), json_encode($acknowledgement));
$restored = sourceIntegrityRecordManualRestore(
    ['admission_status' => 'rejected', 'citation' => $unmatched['citation'], 'url' => 'https://official.example/section'],
    $unmatched + ['admission_status' => 'admitted', 'url' => 'https://official.example/section'],
    '2026-10-13T14:51:08-07:00'
);
$check('restoring the same rejected source records the reviewer decision',
    ($restored['admission_restored_at'] ?? '') === '2026-10-13T14:51:08-07:00'
        && ($restored['integrity_acknowledgements']['citation_unmatched']['method'] ?? '') === 'manual_restore');
$changedSource = sourceIntegrityRecordManualRestore(
    ['admission_status' => 'rejected', 'citation' => $unmatched['citation'], 'url' => 'https://official.example/section'],
    $unmatched + ['admission_status' => 'admitted', 'url' => 'https://official.example/other'],
    '2026-10-13T14:51:08-07:00'
);
$check('a changed source is not treated as a reviewed restore',
    !isset($changedSource['integrity_acknowledgements']) && !isset($changedSource['admission_restored_at']));
$unmatched['integrity_acknowledgements']['citation_unmatched'] = $acknowledgement ?? [];
$reviewedFinding = sourceIntegrityUnmatchedCitationFinding($unmatched, 'Ala. Code § 6-5-336');
$check('reviewed unmatched citation is informational, not a health warning',
    $reviewedFinding['severity'] === 'info' && $reviewedFinding['code'] === 'citation_outside_recorded_acts',
    json_encode($reviewedFinding));
$check('editing the citation reopens the unmatched-citation finding',
    sourceIntegrityUnmatchedCitationFinding($unmatched, 'Ala. Code § 6-5-337')['severity'] === 'review');
$unmatched['repair_checked'] = ['outcome' => 'no_replacement_found'];
$check('a completed repair search remains informational',
    sourceIntegrityUnmatchedCitationFinding($unmatched, 'Ala. Code § 6-5-337')['severity'] === 'info');
$unmatched['admission_rejected_reason'] = 'Page could not be retrieved.';
$check('restoring for a different issue does not acknowledge unmatched citation',
    sourceIntegrityManualRestoreAcknowledgement($unmatched, '2026-10-13T14:51:08-07:00') === null);

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
