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
 * REJECTION IS NOT DELETION EITHER, and it is the right end state once repair has genuinely
 * failed. The Oregon lesson above is about a SILENT gap; a rejected source is not silent - it
 * keeps its record, shows a "Rejected" badge, and can be restored in one click. What it stops
 * doing is presenting a citation as this jurisdiction's authority when the citation may be the
 * wrong body of law. That matters because the whole product assumes no attorney is involved in
 * running it: every document generated is already marked as requiring attorney review before
 * use, so the realistic choice is not "wrong citation vs. attorney scrutiny", it is "wrong
 * citation presented as law vs. honest general guidance". General guidance is the safer of the
 * two. See sourceIntegrityCitationLevelCodes().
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

        // Unrelated to the act-spanning note below, despite sitting next to it: this reads the
        // URL, that reads the citation text, and neither depends on the other. Confirmed
        // 2026-09-15 - us/al sources with an already-rebuilt, section-specific deep link
        // (?section=35-8A-315) still name sections from more than one act, because the
        // CITATION ITSELF bundles both with "see also", regardless of what the link points at.
        // An earlier version of this comment claimed the link explained the bundling; it did
        // not, and the claim was never checked before it was written.
        //
        // A stored 'link_status: ok' is trusted as proof the LINK is fine only when nothing
        // fetched that content through a side channel. For a host with a specialized content
        // fetcher (see sourceUrlUsesSpecializedContentFetcher()), 'ok' can mean a citation-keyed
        // API call succeeded while the stored URL itself was never read at all - confirmed
        // 2026-09-15 by fetching Alabama's raw landing page directly: 59KB of Table-of-Contents
        // shell with zero bytes of statute text, despite every citation against it scoring 'ok'.
        // A person who clicks that link would see exactly that shell, so it is reported here
        // regardless of 'ok'. A host with no specialized fetcher (e.g. Nevada's PDF manual) has
        // no such side channel - its 'ok' came from actually reading the page - and is trusted.
        $verifiedViaOwnPage = (string)($source['link_status'] ?? '') === 'ok' && !sourceUrlUsesSpecializedContentFetcher($url);
        if ($url !== '' && $citation !== '' && !$verifiedViaOwnPage && sourceUrlIsContentsPage($url, $citation)) {
            $usesSpecialFetcher = sourceUrlUsesSpecializedContentFetcher($url);
            $add(
                'review',
                'url_is_contents_page',
                implode(', ', $topicKeys),
                $usesSpecialFetcher
                    ? 'The link goes to the code\'s contents or landing page, not to the section this citation names. A person clicking it sees only the landing page - the correct text is fetched separately through this site\'s own API, which the stored link does not reflect.'
                    : 'The link looks like it goes to the code\'s contents or landing page rather than the section this citation names, and it has not been screened to confirm otherwise.',
                $usesSpecialFetcher
                    ? 'Rebuild this link so it points at the section directly, for anyone who opens it by hand.'
                    : 'Screen this source\'s page to check whether it actually displays the cited section before assuming the link needs rebuilding.'
            );
        }

        // Information only, deliberately. This was once reported as a defect on the reasoning
        // that one act implies one kind of association - which is false. California declares a
        // single act (Davis-Stirling) that covers condominiums, planned communities and
        // cooperatives alike, so act count says nothing about association type; and the states
        // that DO declare several acts have no covers_association_types recorded, so the claim
        // had no data behind it either. Nothing downstream selects sources by act in any case
        // (selection is by topic_keys), so a citation naming both acts is usually fuller
        // coverage than one naming a single act - the opposite of a fault.
        if ($isParallel && count($matched) > 1) {
            $add(
                'info',
                'citation_spans_acts',
                implode(', ', $topicKeys),
                'This citation names sections from more than one of the state\'s acts. Where a subject is governed separately for each kind of association, citing both is usually the fuller answer rather than a mistake.',
                'No action needed unless the cited sections actually conflict; if they do, record a separate source for each act.',
                $matched
            );
        }

        if ($citation !== '' && !$matched) {
            $add(
                'review',
                'citation_unmatched',
                implode(', ', $topicKeys),
                'This citation does not fall under any act recorded for this state, so it may be the wrong body of law.',
                'Search again for this subject; the current source is kept unless a verified replacement is found.'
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
    return ['uncodified_url', 'insecure_url', 'act_not_recorded', 'citation_unmatched'];
}

/**
 * Defects a free, offline link rebuild can fix - a different, unrelated mechanism from
 * sourceIntegrityRepairableCodes() above. url_is_contents_page must NOT be in that list: its
 * fix is sourceIntegrityRebuildContentsPageLinks(), which does not touch acts confirmation at
 * all, and including it there made this group show "Confirm this state's governing acts
 * first" - wrong, since rebuilding the link needs no such thing and is available right now.
 */
function sourceIntegrityFreeRepairableCodes(): array
{
    return ['url_is_contents_page'];
}

/**
 * Defects that condemn the SOURCE itself: the citation points at no act this state records, or
 * the page behind it is the wrong kind of document. Either way the fault applies to every
 * subject the source covers, so a failed repair justifies rejecting the whole record.
 *
 * citation_spans_acts is deliberately absent - see the note at that finding. A citation naming
 * two acts is usually fuller coverage, not a fault, and rejecting on it would have stripped
 * Alabama of authority for eight subjects over a non-problem.
 *
 * act_not_recorded is absent too: it means one subject was searched without naming an act,
 * which says nothing about whether the citation itself is sound.
 */
function sourceIntegrityCitationLevelCodes(): array
{
    return ['uncodified_url', 'insecure_url', 'citation_unmatched'];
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
        $rejected = sourceIntegrityRejectUnrepairable($jKey, $layer, $topicKey);
        return [
            'repaired' => false,
            'added' => [],
            'rejected' => $rejected,
            'detail' => $rejected
                ? 'No replacement could be confirmed on an official page, so ' . count($rejected) . ' source(s) whose citation could not be validated were rejected. They stay on file, marked Rejected, and can be restored; general guidance is used for their subjects meanwhile.'
                : 'No replacement could be confirmed on an official page, so the current source has been left in place.',
        ];
    }

    return [
        'repaired' => true,
        'added' => $added,
        'rejected' => [],
        'detail' => 'Confirmed ' . count($added) . ' replacement source(s). The previous source was left in place for review rather than deleted.',
    ];
}

/**
 * Rejects sources whose own citation could not be validated, after a repair search has
 * genuinely been tried and found nothing. Soft rejection only: this sets the same
 * admission_status the reviewer's own "Reject this entire source" button sets, so the record,
 * its badge and its one-click restore all behave exactly as a hand-rejected source does.
 *
 * @return array<int,array{index:int,citation:string,code:string}>
 */
function sourceIntegrityRejectUnrepairable(string $jKey, string $layer, string $topicKey): array
{
    $condemning = [];
    foreach (sourceIntegrityFindings($jKey, $layer) as $f) {
        if (!in_array((string)$f['code'], sourceIntegrityCitationLevelCodes(), true)) continue;
        $findingTopics = array_filter(array_map('trim', explode(',', (string)$f['topic_key'])));
        if (!in_array($topicKey, $findingTopics, true)) continue;
        $condemning[(int)$f['source_index']] = $f;
    }
    if (!$condemning) return [];

    $base = $layer === 'system' ? systemBase() : authorBase();
    if ($base === '') return [];
    $path = $base . '/jurisdictions/' . $jKey . '/rules.json';

    $rules = loadRulesJson($jKey, $layer);
    $sources = is_array($rules['sources'] ?? null) ? $rules['sources'] : [];

    $rejected = [];
    foreach ($condemning as $sourceIndex => $f) {
        if (!isset($sources[$sourceIndex]) || !is_array($sources[$sourceIndex])) continue;
        if ((string)($sources[$sourceIndex]['admission_status'] ?? '') === 'rejected') continue;
        $sources[$sourceIndex]['admission_status'] = 'rejected';
        $sources[$sourceIndex]['admission_rejected_reason'] = (string)$f['detail']
            . ' A replacement search was run for this subject and confirmed nothing, so the source was rejected rather than left standing as authority.';
        $sources[$sourceIndex]['admission_rejected_at'] = date('c');
        $rejected[] = [
            'index' => $sourceIndex,
            'citation' => (string)($sources[$sourceIndex]['citation'] ?? ''),
            'code' => (string)$f['code'],
        ];
    }
    if (!$rejected) return [];

    $rules['sources'] = $sources;
    if (@file_put_contents($path, json_encode($rules, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) === false) return [];

    return $rejected;
}

/**
 * Rebuilds contents-page links into section-specific ones, using only the deterministic
 * per-site patterns in sourceDiscoveryUrlSpecializers(). Free: no AI and no network.
 *
 * The rebuilt URL is NOT proven correct - several statute sites answer 200 for any deep-link
 * value - so every page-derived field is cleared rather than carried across. Those values
 * described the contents page that was there before; leaving them attached would let a link
 * that has never been fetched inherit a "checked" status from a different page.
 *
 * @return array{fixed:array<int,array{index:int,citation:string,url:string}>,unfixable:int}
 */
function sourceIntegrityRebuildContentsPageLinks(string $jKey, string $layer): array
{
    $base = $layer === 'system' ? systemBase() : authorBase();
    if ($base === '') return ['fixed' => [], 'unfixable' => 0];
    $path = $base . '/jurisdictions/' . $jKey . '/rules.json';

    $rules = loadRulesJson($jKey, $layer);
    $sources = is_array($rules['sources'] ?? null) ? $rules['sources'] : [];

    $fixed = [];
    $unfixable = 0;

    foreach ($sources as $i => $source) {
        if (!is_array($source)) continue;
        $citation = trim((string)($source['citation'] ?? ''));
        // Alternate URLs are stored pipe-separated; only the primary is rebuilt, and the
        // rest are carried through untouched.
        $parts = explode('|', (string)($source['url'] ?? ''));
        $primary = trim($parts[0] ?? '');
        if ($primary === '' || $citation === '') continue;
        if (!sourceUrlIsContentsPage($primary, $citation)) continue;

        $rebuilt = sourceDiscoverySpecializeUrl($primary, $citation);
        if ($rebuilt === $primary) {
            $unfixable++;
            continue;
        }

        $parts[0] = $rebuilt;
        $sources[$i]['url'] = implode('|', $parts);
        $sources[$i]['content_hash'] = '';
        $sources[$i]['link_status'] = '';
        $sources[$i]['link_status_detail'] = '';
        $sources[$i]['link_checked_at'] = '';
        $sources[$i]['link_content_hash'] = '';

        $fixed[] = ['index' => $i, 'citation' => $citation, 'url' => $rebuilt];
    }

    if ($fixed) {
        $rules['sources'] = $sources;
        if (@file_put_contents($path, json_encode($rules, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) === false) {
            return ['fixed' => [], 'unfixable' => $unfixable];
        }
    }

    return ['fixed' => $fixed, 'unfixable' => $unfixable];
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
