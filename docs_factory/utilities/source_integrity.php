<?php

/**
 * Inspects stored sources for defects an operator could not reasonably be expected to spot,
 * and says in plain language what each one means for the documents being produced.
 *
 * Read-only and free: no AI calls and no network access, so it is safe to run at any time and
 * cheap enough to run on a schedule.
 *
 * WHY REPAIR IS NOT DELETION. The obvious remedy for a bad source — delete it and search
 * again — was measured on 2026-09-14 and made things worse. Deleting Oregon's stored source
 * for architectural approval left the topic empty, the replacement search returned a 2003
 * session law for the planned-community act only, and condominium associations were left with
 * no authority at all. A defective source is usually better than none, because a gap is
 * silent while a flagged source is visible. So healing must go forward: find a replacement,
 * verify it, and retire the old record only once the new one proves out. Nothing here
 * deletes anything.
 *
 * Severity:
 *   blocking  the source should not be relied on for drafting until it is replaced
 *   review    usable, but a person should look at it
 *   info      worth knowing, no action implied
 *
 * Usage:
 *   php docs_factory/utilities/source_integrity.php
 *   php docs_factory/utilities/source_integrity.php --jurisdictions=us/or,us/fl
 *   php docs_factory/utilities/source_integrity.php --severity=blocking
 */

require_once __DIR__ . '/legal_maint.php';
require_once __DIR__ . '/regime_registry.php';

/**
 * Every defect found in one jurisdiction's stored sources.
 *
 * @return array<int,array{severity:string,code:string,topic_key:string,citation:string,url:string,detail:string,repair:string,source_index:int}>
 */
function sourceIntegrityFindings(string $jKey, string $layer = 'system'): array
{
    $rules = loadRulesJson($jKey, $layer);
    if (!is_array($rules)) return [];

    $findings = [];
    // Based on what the state DECLARES, not on whether the entry has been ratified.
    // Ratification governs whether qualified searching is allowed; a citation covering two
    // acts is confusing either way, and gating on ratification hid every bundled Florida
    // citation because that entry is still awaiting review.
    $isParallel = count(declaredRegimes($jKey)) > 1;

    foreach ((array)($rules['sources'] ?? []) as $sourceIndex => $source) {
        if (!is_array($source)) continue;

        $citation = trim((string)($source['citation'] ?? ''));
        $url = explode('|', (string)($source['url'] ?? ''))[0];
        $topicKeys = array_map(
            static fn($t): string => normalizeSourceTopicKey((string)$t),
            (array)($source['topic_keys'] ?? [])
        );
        $matched = $citation === '' ? [] : matchDeclaredRegimes($jKey, $citation);

        $add = static function (string $severity, string $code, string $topicKey, string $detail, string $repair, array $acts = []) use (&$findings, $citation, $url, $sourceIndex): void {
            $findings[] = [
                'severity' => $severity,
                'code' => $code,
                'topic_key' => $topicKey,
                'citation' => $citation,
                'url' => $url,
                'detail' => $detail,
                'repair' => $repair,
                // Position in rules.json['sources'], which is the order the admin screen lists
                // them in, so a report line can point at the card it describes.
                'source_index' => (int)$sourceIndex,
                // Per finding, because sources in one group can span different pairs of acts;
                // naming the first finding's acts in a group heading would misdescribe the rest.
                'acts' => $acts,
            ];
        };

        // A session law shows the text as enacted in one year. It neither reflects later
        // amendments nor ever stops matching, so the annual check passes while the law moves on.
        if ($url !== '' && sourceDiscoveryIsUncodifiedLawUrl($url)) {
            $add(
                'blocking',
                'uncodified_url',
                implode(', ', $topicKeys),
                'The linked page is a session law or bill rather than the law as it currently stands, so it will not show later amendments.',
                'Search again for this topic; the search now refuses these pages.'
            );
        }

        if ($url !== '' && stripos($url, 'https://') !== 0) {
            $add(
                'blocking',
                'insecure_url',
                implode(', ', $topicKeys),
                'The link is not a secure (HTTPS) address.',
                'Search again for this topic to obtain a secure link.'
            );
        }

        // Only meaningful where more than one act governs: elsewhere there is nothing to confuse.
        if ($isParallel && count($matched) > 1) {
            $add(
                'review',
                'citation_spans_acts',
                implode(', ', $topicKeys),
                'Each citation below covers more than one of the state\'s governing acts, so it cannot be matched to a single kind of association.',
                'Search again for these subjects; each act is now searched separately.',
                $matched
            );
        }

        if ($citation !== '' && !$matched) {
            $add(
                'review',
                'citation_unmatched',
                implode(', ', $topicKeys),
                'This citation does not fall under any act recorded for this state, so it may be the wrong body of law.',
                'Check the citation, or check that the state\'s acts are recorded correctly.'
            );
        }

        foreach ($topicKeys as $topicKey) {
            $entry = (array)($source['topic_discovery'][$topicKey] ?? []);
            if (!$entry) continue;

            if ($isParallel && trim((string)($entry['regime'] ?? '')) === '') {
                $add(
                    'review',
                    'act_not_recorded',
                    $topicKey,
                    'This source was found without specifying which of the state\'s acts to search, so it may reflect only one kind of association.',
                    'Search again for this topic; each act is now searched separately.'
                );
            }

            if ((string)($entry['topic_match'] ?? '') === 'no') {
                $add(
                    'review',
                    'flagged_off_topic',
                    $topicKey,
                    'A check of the page text found it does not appear to address this subject.',
                    'Have someone read the cited section, or search again for this topic.'
                );
            }

            if (empty($entry['verification'])) {
                $add(
                    'info',
                    'no_proof_recorded',
                    $topicKey,
                    'No record was kept of what was found on the page when this source was accepted, so changes to it cannot be detected automatically.',
                    'Verify this source to record proof for future checks.'
                );
            }
        }
    }

    return $findings;
}

/** Operator-facing wording for each severity. */
function sourceIntegritySeverityLabel(string $severity): string
{
    return match ($severity) {
        'blocking' => 'Do not rely on this yet',
        'review' => 'Someone should look at this',
        default => 'For information',
    };
}

/** Defects a fresh search can fix. The rest need a person, and saying so is the honest answer. */
function sourceIntegrityRepairableCodes(): array
{
    return ['uncodified_url', 'insecure_url', 'citation_spans_acts', 'act_not_recorded'];
}

/**
 * Replaces a topic's defective sources by searching again, one pass per governing act.
 *
 * Repair-forward, and the ordering is the whole point: the replacement must verify BEFORE the
 * old record loses the topic. Doing it the other way round was measured on 2026-09-14 and left
 * Oregon condominiums with no authority at all when the replacement search went wrong. If
 * nothing verifies, the defective source stays and the operator is told — a flagged source is
 * visible, an empty topic is silent.
 *
 * @return array{repaired:bool,added:array<int,string>,detail:string}
 */
function sourceIntegrityRepairTopic($client, string $jKey, string $layer, string $topicKey, bool $apply): array
{
    $definitions = sourceDiscoveryTopicDefinitions([$topicKey]);
    $topic = $definitions[0] ?? null;
    if ($topic === null) {
        return ['repaired' => false, 'added' => [], 'detail' => 'This subject is no longer in the topic list.'];
    }

    $entry = loadRegimeRegistry()[$jKey] ?? [];
    if (empty($entry['verified'])) {
        return [
            'repaired' => false,
            'added' => [],
            'detail' => 'The acts governing this state have not been confirmed yet, so its sources cannot be repaired automatically.',
        ];
    }

    if (!$apply) {
        $passes = count(discoveryRegimePasses($jKey));
        return [
            'repaired' => false,
            'added' => [],
            'detail' => 'Would search ' . $passes . ' time(s), once per governing act, and keep the current source until a replacement is confirmed.',
        ];
    }

    $rules = loadRulesJson($jKey, $layer);
    $jurisdiction = ['key' => $jKey, 'label' => (string)($rules['jurisdiction_label'] ?? $jKey)];

    $added = [];
    foreach (discoveryRegimePasses($jKey) as $regime) {
        $found = discoverSourceForTopic($client, $jurisdiction, $topic, $jKey, $layer, loadRulesJson($jKey, $layer), $regime);
        if ((string)($found['status'] ?? '') === 'admitted') {
            $added[] = trim((string)($found['citation'] ?? ''));
        }
    }

    if (!$added) {
        return [
            'repaired' => false,
            'added' => [],
            'detail' => 'No replacement could be confirmed on an official page, so the current source has been left in place.',
        ];
    }

    return [
        'repaired' => true,
        'added' => $added,
        'detail' => 'Confirmed ' . count($added) . ' replacement source(s). The previous source was left in place for review rather than deleted.',
    ];
}

if (PHP_SAPI !== 'cli' || !isset($argv[0]) || realpath($argv[0]) !== __FILE__) {
    return;
}

$only = [];
$severityFilter = '';
$heal = false;
$apply = false;
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--jurisdictions=')) {
        $only = array_values(array_filter(array_map('trim', explode(',', substr($arg, 16)))));
    }
    if (str_starts_with($arg, '--severity=')) {
        $severityFilter = trim(substr($arg, 11));
    }
    if ($arg === '--heal') $heal = true;
    if ($arg === '--apply') $apply = true;
}

$client = null;
if ($heal && $apply) {
    $policy = sourceDiscoveryPolicy();
    $client = makeConfiguredAiClient('', (int)$policy['web_search_timeout_secs']);
}

$keys = $only ?: array_keys(loadRegimeRegistry());
$totals = ['blocking' => 0, 'review' => 0, 'info' => 0];

foreach ($keys as $jKey) {
    $findings = sourceIntegrityFindings((string)$jKey);
    if ($severityFilter !== '') {
        $findings = array_values(array_filter($findings, static fn($f) => $f['severity'] === $severityFilter));
    }
    foreach ($findings as $f) {
        $totals[$f['severity']] = ($totals[$f['severity']] ?? 0) + 1;
    }

    printf("\n%s  %d issue(s)\n", (string)$jKey, count($findings));
    if (!$findings) {
        echo "   Nothing to report.\n";
        continue;
    }

    // Grouped by defect so an operator reads one explanation rather than the same sentence
    // repeated for every affected topic.
    $grouped = [];
    foreach ($findings as $f) $grouped[$f['code']][] = $f;

    foreach ($grouped as $code => $group) {
        $first = $group[0];
        printf("   %-28s %d source(s) — %s\n", $code, count($group), sourceIntegritySeverityLabel($first['severity']));
        printf("      %s\n", $first['detail']);
        printf("      What to do: %s\n", $first['repair']);
        foreach (array_slice($group, 0, 3) as $f) {
            $label = $f['citation'] !== '' ? $f['citation'] : $f['url'];
            if (!empty($f['acts'])) $label .= '  (' . implode(' and ', $f['acts']) . ')';
            printf("      - %s\n", mb_strimwidth($label, 0, 88, '..'));
        }
        if (count($group) > 3) printf("      - ...and %d more\n", count($group) - 3);
    }

    if (!$heal) continue;

    // Repaired per topic rather than per source: every act is searched once for the topic, so
    // repeating that for each defective source claiming it would pay for the same search twice.
    $repairTopics = [];
    foreach ($findings as $f) {
        if (!in_array($f['code'], sourceIntegrityRepairableCodes(), true)) continue;
        foreach (array_filter(array_map('trim', explode(',', $f['topic_key']))) as $t) {
            $repairTopics[$t] = true;
        }
    }
    if (!$repairTopics) continue;

    printf("\n   Repair for %s — %d subject(s)%s\n", (string)$jKey, count($repairTopics), $apply ? '' : ' (preview only, nothing will change)');
    foreach (array_keys($repairTopics) as $topicKey) {
        $result = sourceIntegrityRepairTopic($client, (string)$jKey, 'system', (string)$topicKey, $apply);
        printf("      %-44s %s\n", mb_strimwidth((string)$topicKey, 0, 42, '..'), $result['detail']);
        foreach ($result['added'] as $citation) printf("         added: %s\n", $citation);
    }
}

echo "\n" . str_repeat('-', 78) . "\n";
printf("%d do not rely on yet, %d needing a look, %d for information.\n", $totals['blocking'], $totals['review'], $totals['info']);
echo "Nothing was changed. Sources are never deleted automatically: an empty topic is silent,\n";
echo "while a flagged source is visible. Replace a source by searching again for its topic.\n";
