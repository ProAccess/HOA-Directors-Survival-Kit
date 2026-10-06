<?php

/**
 * A relevance check must not delete drafts.
 *
 * The check run for a jurisdiction holds its synthesis records (AI drafts awaiting review, accepted text not yet
 * written to file) beside the evidence records. A new run starts from the previous run's records minus the synthesis
 * records it is about to regenerate. 'Verify All Source Relevance' (evidence_only) regenerates none, but used to drop
 * them all whenever a source had changed, so drafted topics silently went back to "not started". Nothing is read
 * from the web or written to disk.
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

$rec = static fn(string $stage, string $topic, string $decision = 'deferred', ?int $source = null): array => [
    'record_id' => $stage . ':' . $topic . ':' . $decision . ':' . ($source ?? '-'),
    'record_stage' => $stage,
    'context_key' => '',
    'source_index' => $source,
    'entity' => ['topic_key' => $topic],
    'decision' => $decision,
];
$ids = static fn(array $records): array => array_map(static fn($r): string => $r['record_id'], $records);

$previous = [
    $rec('synthesis', 'election/quorum', 'deferred'),
    $rec('synthesis', 'election/proxies', 'accepted'),
    $rec('synthesis', 'budget/reserves', 'deferred'),
    $rec('evidence', 'election/quorum', 'deferred', 3),
    $rec('evidence', 'budget/reserves', 'deferred', 4),
];

echo "A: a relevance check keeps every draft\n";
$r = checkRunSeedRecords($previous, '', '', 'all', true, null, 'evidence_only', false);
$check('all five records survive', count($r['records']) === 5, json_encode($ids($r['records'])));
$check('the drafts awaiting review and the accepted one are among them', in_array('synthesis:election/quorum:deferred:-', $ids($r['records']), true) && in_array('synthesis:election/proxies:accepted:-', $ids($r['records']), true));
$check('nothing is marked as replaced', $r['superseded'] === []);
$check('the same holds when forced', count(checkRunSeedRecords($previous, '', '', 'all', true, null, 'evidence_only', true)['records']) === 5);

echo "\nB: a draft run still replaces the drafts it regenerates\n";
$r = checkRunSeedRecords($previous, '', '', 'all', true, null, 'synthesis_only', false);
$check('only the evidence records are carried over', $ids($r['records']) === ['evidence:election/quorum:deferred:3', 'evidence:budget/reserves:deferred:4'], json_encode($ids($r['records'])));
$check('a forced run hands the replaced drafts back as previous text', count(checkRunSeedRecords($previous, '', '', 'all', true, null, 'synthesis_only', true)['superseded']) === 3);
$check('a full run replaces them too', count(checkRunSeedRecords($previous, '', '', 'all', true, null, 'full', false)['records']) === 2);

echo "\nC: scope\n";
$r = checkRunSeedRecords($previous, '', '', 'election', true, null, 'synthesis_only', false);
$check('a draft run for one category keeps the other categories\' drafts', in_array('synthesis:budget/reserves:deferred:-', $ids($r['records']), true) && !in_array('synthesis:election/quorum:deferred:-', $ids($r['records']), true), json_encode($ids($r['records'])));
$r = checkRunSeedRecords($previous, '', 'election/quorum', 'all', true, null, 'synthesis_only', false);
$check('a draft run for one topic keeps the other topics\' drafts', count(array_filter($r['records'], static fn($x): bool => $x['record_stage'] === 'synthesis')) === 2, json_encode($ids($r['records'])));
$other = array_merge($previous, [array_merge($rec('synthesis', 'election/quorum'), ['context_key' => 'occurrence'])]);
$r = checkRunSeedRecords($other, '', '', 'all', true, null, 'synthesis_only', false);
$check('drafts under another context are kept', in_array('synthesis:election/quorum:deferred:-', $ids($r['records']), true) && count($r['records']) === 3, json_encode($ids($r['records'])));
$check('an empty previous run gives an empty start', checkRunSeedRecords([], '', '', 'all', true, null, 'evidence_only', false) === ['records' => [], 'superseded' => [], 'replaced' => []]);

echo "\nD: a draft run that skips a topic as already current keeps that topic's draft\n";
$keptTopic = 'election/quorum';
$draft = $rec('synthesis', $keptTopic, 'deferred');
$accepted = $rec('synthesis', 'election/proxies', 'accepted');
$replaced = [$draft, $accepted];
$skippedReasons = [['topic_key' => $keptTopic, 'reason_code' => 'not_missing_or_stale'], ['topic_key' => 'election/proxies', 'reason_code' => 'no_local_source']];
$kept = checkRunKeepSkippedRecords($replaced, [$rec('evidence', $keptTopic, 'deferred', 3)], $skippedReasons);
$check('the skipped-as-current topic gets its draft back', in_array($draft['record_id'], $ids($kept), true), json_encode($ids($kept)));
$check('a topic skipped for having no source of its own stays dropped', !in_array($accepted['record_id'], $ids($kept), true));
$regenerated = $rec('synthesis', $keptTopic, 'deferred');
$regenerated['record_id'] = 'new draft';
$kept = checkRunKeepSkippedRecords($replaced, [$regenerated], $skippedReasons);
$check('a topic the run regenerated keeps only its new record', in_array('new draft', $ids($kept), true) && !in_array($draft['record_id'], $ids($kept), true), json_encode($ids($kept)));
$check('with nothing skipped as current, records are left alone', checkRunKeepSkippedRecords($replaced, [], [['topic_key' => 'x/y', 'reason_code' => 'no_local_source']]) === []);

echo "\nE: the whole path, on a jurisdiction whose topic text is current (no AI is called)\n";
$jKey = 'test/draftskip';
$dir = systemBase() . '/jurisdictions/' . $jKey;
@mkdir($dir . '/election', 0775, true);
file_put_contents($dir . '/election/quorum.md', 'Local text for election/quorum');
$rules = ['sources' => [['citation' => 'Code § 1', 'topic_keys' => ['election/quorum'], 'url' => '']]];
$rules['topic_basis'] = ['election/quorum' => ['sources_signature' => topicSourceBasisSignature(normalizeSourcesForCheck($rules), 'election/quorum')]];
file_put_contents($dir . '/rules.json', json_encode($rules));
$previousRun = [$rec('synthesis', 'election/quorum', 'deferred'), $rec('evidence', 'election/quorum', 'deferred', 0)];
$seeded = checkRunSeedRecords($previousRun, '', '', 'all', true, null, 'synthesis_only', false);
$built = buildPlaceholderCheckRecords($jKey, 'system', 'election', $rules, loadManifest(), '', ['records' => $seeded['records']], null, '', false, '', 'synthesis_only', [], 'all', true);
$reasons = array_column((array)($built['skipped_topics'] ?? []), 'reason_code', 'topic_key');
$check('the topic is skipped as already current', ($reasons['election/quorum'] ?? '') === 'not_missing_or_stale', json_encode($reasons));
$before = count(array_filter($built['records'], static fn($r): bool => ($r['record_stage'] ?? '') === 'synthesis'));
$check('without the fix the draft would be gone', $before === 0, (string)$before);
$final = checkRunKeepSkippedRecords($seeded['replaced'], $built['records'], (array)$built['skipped_topics']);
$check('with it, the draft is still awaiting review', in_array('synthesis:election/quorum:deferred:-', $ids($final), true), json_encode($ids($final)));
@unlink($dir . '/election/quorum.md');
@unlink($dir . '/rules.json');
@rmdir($dir . '/election');
@rmdir($dir);
@rmdir(dirname($dir));

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
