<?php

/**
 * Folds sources that a whole-document reading admitted one section at a time into one source per run of adjacent
 * sections, for each subject: nine consecutive indemnification sections of Georgia's nonprofit code were nine
 * records for one subject (2026-10-02). New reads already admit such runs as one source (document_ingest.php);
 * this repairs what was admitted before.
 *
 * For each run of three or more sections that sit next to each other in the document and are all on file as
 * separate document-read sources for the same subject: the run is admitted as one source ("O.C.G.A. §§ 14-3-851 to
 * 14-3-859"), its end sections proven on the page; each member then drops that subject. A member left with no
 * subject is kept on file marked Rejected (admission_rejected_by = auto_consolidated), so nothing is deleted.
 *
 * Dry run by default; writes nothing without --apply. No AI is used.
 *
 *   php docs_factory/utilities/consolidate_adjacent_sources.php --jurisdiction=us/ga
 *   php docs_factory/utilities/consolidate_adjacent_sources.php --jurisdiction=us/ga --apply
 */

require_once __DIR__ . '/document_ingest.php';

/**
 * Runs to fold, from the section index and the sources on file.
 *
 * @return array<int,array{url:string,topic_key:string,designation:string,tokens:string[],citation:string}>
 */
function consolidationPlan(string $jKey, string $layer): array
{
    $sources = (array)(loadRulesJson($jKey, $layer)['sources'] ?? []);
    $plan = [];
    foreach ((array)sectionIndexLoad($jKey, $layer)['documents'] as $url => $doc) {
        $designation = (string)($doc['designation'] ?? '');
        $live = sectionIndexLiveSections((array)$doc);
        $byTopic = [];
        foreach ($live as $token => $section) {
            foreach ((array)($section['topics'] ?? []) as $topicKey => $judgment) {
                if (($judgment['verdict'] ?? '') !== 'yes') continue;
                $citation = documentIngestCitation($designation, (string)$token);
                foreach ($sources as $source) {
                    if (!is_array($source) || (string)($source['admission_status'] ?? '') === 'rejected') continue;
                    if ((string)($source['citation'] ?? '') !== $citation || !str_contains((string)($source['url'] ?? ''), (string)$url)) continue;
                    if (!in_array($topicKey, (array)($source['topic_keys'] ?? []), true)) continue;
                    if (($source['topic_discovery'][$topicKey]['verification']['method'] ?? '') !== 'document_read') continue;
                    $byTopic[$topicKey][(string)$token] = true;
                }
            }
        }
        foreach ($byTopic as $topicKey => $set) {
            foreach (sectionIndexRuns(array_keys($live), $set, DOCUMENT_INGEST_MIN_RUN) as $tokens) {
                if (count($tokens) < DOCUMENT_INGEST_MIN_RUN) continue;
                $plan[] = [
                    'url' => (string)$url,
                    'topic_key' => (string)$topicKey,
                    'designation' => $designation,
                    'tokens' => $tokens,
                    'citation' => documentIngestRunCitation($designation, $tokens[0], (string)end($tokens)),
                ];
            }
        }
    }
    return $plan;
}

/** Folds one run. @return array{ok:bool,message:string} */
function consolidationApply(string $jKey, string $layer, array $run): array
{
    $check = verifyCandidateContainsSection($run['url'], $run['citation']);
    if (empty($check['contains'])) return ['ok' => false, 'message' => 'The range\'s end sections were not both found on the page: ' . (string)($check['reason'] ?? '')];

    $why = 'Each of ' . count($run['tokens']) . ' adjacent sections addresses the subject.';
    $write = addAdmittedDiscoveredSource($jKey, $layer, [
        'confidence' => 0.8,
        'governs_topic' => 'yes',
        'notes' => 'Adjacent sections of one document folded into one source.',
    ], [
        'citation' => $run['citation'],
        'url' => $run['url'],
        'confidence' => 0.8,
        'coverage' => 'full',
        'reasons' => [$why],
    ], $run['topic_key'], $check + [
        'url' => $run['url'],
        'citation_claimed' => $run['citation'],
        'authority_tier' => sourceAuthorityTierForUrl($run['url']),
        'topic_match' => 'yes',
        'topic_match_reason' => $why,
        'method' => 'document_read',
    ]);
    if (empty($write['ok'])) return ['ok' => false, 'message' => 'The range could not be admitted.'];

    $members = [];
    foreach ($run['tokens'] as $token) $members[documentIngestCitation($run['designation'], $token)] = $token;
    updateRulesJson($jKey, $layer, static function (array &$rules) use ($run, $members): bool {
        foreach ($rules['sources'] as $i => $source) {
            if (!isset($members[(string)($source['citation'] ?? '')]) || !str_contains((string)($source['url'] ?? ''), $run['url'])) continue;
            $topics = array_values(array_diff((array)($source['topic_keys'] ?? []), [$run['topic_key']]));
            $rules['sources'][$i]['topic_keys'] = $topics;
            unset($rules['sources'][$i]['topic_discovery'][$run['topic_key']]);
            if (!$topics) {
                $rules['sources'][$i]['admission_status'] = 'rejected';
                $rules['sources'][$i]['admission_rejected_by'] = 'auto_consolidated';
                $rules['sources'][$i]['admission_rejected_at'] = date('c');
                $rules['sources'][$i]['admission_rejected_reason'] = 'Folded into ' . $run['citation'] . ', which covers this section and its neighbours for the same subject.';
            }
        }
        return true;
    });

    sectionIndexUpdate($jKey, $layer, static function (array &$index) use ($run): bool {
        foreach ($run['tokens'] as $token) {
            if (isset($index['documents'][$run['url']]['sections'][$token]['topics'][$run['topic_key']])) {
                $index['documents'][$run['url']]['sections'][$token]['topics'][$run['topic_key']]['admission'] = ['ok' => true, 'at' => date('c'), 'reason' => '', 'consolidated_into' => $run['citation']];
            }
        }
        return true;
    });
    appendAuditLog('consolidateAdjacentSources', ['jurisdiction' => $jKey, 'layer' => $layer, 'citation' => $run['citation'], 'topic_key' => $run['topic_key'], 'folded' => count($run['tokens'])]);
    return ['ok' => true, 'message' => 'Folded ' . count($run['tokens']) . ' sections.'];
}

if (PHP_SAPI === 'cli' && isset($argv[0]) && realpath($argv[0]) === __FILE__) {
    $jKey = '';
    $apply = false;
    foreach (array_slice($argv, 1) as $arg) {
        if (str_starts_with($arg, '--jurisdiction=')) $jKey = trim(substr($arg, 15));
        if ($arg === '--apply') $apply = true;
    }
    if ($jKey === '') {
        fwrite(STDERR, "Usage: --jurisdiction=us/xx [--apply]\n");
        exit(1);
    }
    $plan = consolidationPlan($jKey, 'system');
    if (!$plan) {
        echo "No runs of three or more adjacent sections to fold.\n";
        exit(0);
    }
    foreach ($plan as $run) {
        printf("%-48s %-34s %d sections\n", $run['citation'], $run['topic_key'], count($run['tokens']));
        if ($apply) echo '    ', consolidationApply($jKey, 'system', $run)['message'], "\n";
    }
    if (!$apply) echo "Dry run: nothing written. Pass --apply to fold these.\n";
    exit(0);
}
