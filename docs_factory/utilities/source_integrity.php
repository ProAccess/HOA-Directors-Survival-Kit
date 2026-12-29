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
require_once __DIR__ . '/source_split.php';

/**
 * Link verdicts that condemn the source rather than merely failing to reach it.
 *
 * The page was served and read, and what came back is definitively not the cited law. Every
 * other verdict is about our side of the wire - a site down, a robots refusal, a PDF we could
 * not extract - and must never cost a sound source its standing. A legislature being briefly
 * unreachable today cannot be allowed to reject good authority tomorrow.
 */
function sourceIntegrityCondemningLinkStatuses(): array
{
    return ['section_missing', 'bill_not_statute', 'repealed'];
}

/**
 * topic_status reason codes meaning a replacement search genuinely ran and found nothing.
 *
 * search_failed / unreadable_response / write_failed are deliberately absent: those say the
 * attempt did not complete, so they prove nothing about whether a replacement exists.
 */
function sourceIntegritySearchExhaustedReasons(): array
{
    return ['no_verifiable_page', 'citation_set_aside', 'no_authority_found', 'topic_not_governed'];
}

/**
 * Rejects sources that are settled rather than merely unresolved, and restores any that
 * have since started verifying again.
 *
 * Both halves are free and deterministic - no AI, no searches - and both are reversible.
 * A source qualifies when its own page was READ and did not show the cited section (or every link is a bill): such a page
 * is not authority, so leaving the source in use, flagged red, asks the operator to decide something no decision changes.
 * It used to wait until a replacement search had run for every subject and found nothing, but nothing ran that search for
 * this failure, so the source stayed in use. Rejection is soft: the citation stays on file, its subjects become gaps the
 * search for missing sources fills, and the restore half below brings it back by itself if the page ever starts
 * displaying the section again. A source on a site with an open reading problem waits for it to be settled.
 *
 * @return array{rejected:array<int,array>,restored:array<int,array>}
 */
function sourceIntegritySettleExhaustedSources(string $jKey, string $layer = 'system', bool $apply = true): array
{
    $rules = loadRulesJson($jKey, $layer);
    $sources = is_array($rules['sources'] ?? null) ? $rules['sources'] : [];
    if (!$sources) return ['rejected' => [], 'restored' => []];

    $topicStatus = is_array($rules['topic_status'] ?? null) ? $rules['topic_status'] : [];
    $condemning = sourceIntegrityCondemningLinkStatuses();
    $exhausted = sourceIntegritySearchExhaustedReasons();
    require_once __DIR__ . '/reader_doctor.php';
    $incidentHosts = [];
    $redundantPlan = null;
    foreach (readerIncidentsOpen($jKey, $layer) as $incident) $incidentHosts[strtolower((string)($incident['host'] ?? ''))] = true;

    $rejected = [];
    $restored = [];

    foreach ($sources as $i => $source) {
        if (!is_array($source)) continue;
        $linkStatus = trim((string)($source['link_status'] ?? ''));
        $wasAutoRejected = (string)($source['admission_rejected_by'] ?? '') === 'auto_exhausted';

        // Restoring is judged on the page alone: if it displays the cited section again, the
        // reason this was rejected has gone, whatever the search history says. Only automatic
        // rejections are reversed automatically - a person's decision is not overturned by a
        // background job. A page the AI reader still finds without the section's text (a table
        // that lists it, us/tn 2026-10-14) does not display it, whatever the code's reader found.
        if ($wasAutoRejected && $linkStatus === 'ok' && !aiExcerptOpenDisputes($source)) {
            $restored[] = ['index' => (int)$i, 'citation' => (string)($source['citation'] ?? '')];
            if ($apply) {
                unset(
                    $sources[$i]['admission_status'],
                    $sources[$i]['admission_rejected_reason'],
                    $sources[$i]['admission_rejected_at'],
                    $sources[$i]['admission_rejected_by']
                );
                $sources[$i]['admission_restored_at'] = date('c');
                $sources[$i]['admission_restored_reason'] = 'The page displays the cited section again, so the reason for rejecting it no longer holds.';
            }
            continue;
        }

        if ((string)($source['admission_status'] ?? '') === 'rejected') continue;

        // A page the AI reader found without the section's text, where no automatic fix is left (no other link, source or
        // official page holds it): the code's reader found only the number, in a table or a heading list. It is set aside like
        // a page without the section (us/tn § 66-27-311, a comparison table, 2026-10-14). The restore half above brings it
        // back once the AI reader finds the text there.
        $disputes = aiExcerptOpenDisputes($source);
        if ($disputes && !in_array($linkStatus, $condemning, true) && !in_array($linkStatus, sourceIntegrityPageLacksSectionStatuses(), true)) {
            $redundantPlan ??= sourceIntegrityRedundantDisputePlan($sources);
            $settled = true;
            foreach ($disputes as $dispute) {
                if (sourceIntegrityDisputeAutoFix($jKey, $sources, (int)$i, (string)$dispute['url'], $redundantPlan, $layer) !== 'set_aside') $settled = false;
            }
            $host = strtolower((string)parse_url(trim(explode('|', (string)($source['url'] ?? ''))[0]), PHP_URL_HOST));
            if ($settled && !($host !== '' && isset($incidentHosts[$host]))) {
                $rejected[] = ['index' => (int)$i, 'citation' => (string)($source['citation'] ?? ''), 'link_status' => 'ai_disputed', 'searched_at' => ''];
                if ($apply) {
                    $note = trim((string)($disputes[0]['notes'] ?? ''));
                    $sources[$i]['admission_status'] = 'rejected';
                    $sources[$i]['admission_rejected_reason'] = 'The AI reader found that this page does not print the cited section\'s text'
                        . ($note !== '' ? ' (' . rtrim($note, '.') . ')' : '')
                        . ', and no other link, source or official page holding it could be found. Set aside automatically; the citation is kept, a search for its subjects looks for a page that shows the section, and it returns by itself if the AI reader later finds the section\'s text on its page.';
                    $sources[$i]['admission_rejected_at'] = date('c');
                    $sources[$i]['admission_rejected_by'] = 'auto_exhausted';
                }
            }
            continue;
        }

        if (!in_array($linkStatus, $condemning, true) && !in_array($linkStatus, sourceIntegrityPageLacksSectionStatuses(), true)) continue;

        // A bill is never the law, whatever a later search finds, so a source whose only link is one is set aside at once;
        // its subjects become gaps that "Search for missing sources" fills with the codified section. Waiting for a search
        // first, as for a missing section, left Mississippi's 16 bill citations with a person (2026-10-13).
        if ($linkStatus === 'bill_not_statute') {
            $rejected[] = [
                'index' => (int)$i,
                'citation' => (string)($source['citation'] ?? ''),
                'link_status' => $linkStatus,
                'searched_at' => '',
            ];
            if ($apply) {
                $sources[$i]['admission_status'] = 'rejected';
                $sources[$i]['admission_rejected_reason'] = 'Every link of this source is a bill, session law or other legislative paper, not the codified law, so it cannot be relied on as authority. Set aside automatically; the citation is kept, and a search for its subjects looks for the codified section.';
                $sources[$i]['admission_rejected_at'] = date('c');
                $sources[$i]['admission_rejected_by'] = 'auto_bill';
            }
            continue;
        }

        $topicKeys = array_values(array_filter(array_map(
            static fn($t): string => normalizeSourceTopicKey((string)$t),
            (array)($source['topic_keys'] ?? [])
        )));
        if (!$topicKeys) continue;

        // While the site has an open reading problem, a page "without the section" may be the reader's fault, not the
        // page's (reader_doctor.php); the source waits for that problem to be settled.
        $host = strtolower((string)parse_url(trim(explode('|', (string)($source['url'] ?? ''))[0]), PHP_URL_HOST));
        if ($host !== '' && isset($incidentHosts[$host])) continue;

        // A page that was read and does not show the section is not authority, so the source is set aside at once rather
        // than after a replacement search: nothing ran that search for this failure, and the source stayed in use with a
        // person asked what to do (us/sc, an Attorney General opinion cited for § 33-31-1601, 2026-10-14). Its subjects become
        // gaps the search for missing sources fills; this rejection ('auto_exhausted') lets that search propose the same
        // citation on a page that shows it, and the restore half above brings the source back if its own page does.
        $searchedAt = '';
        foreach ($topicKeys as $topicKey) {
            $entry = is_array($topicStatus[$topicKey] ?? null) ? $topicStatus[$topicKey] : [];
            if (!in_array((string)($entry['reason_code'] ?? ''), $exhausted, true)) continue;
            $checkedAt = (string)($entry['checked_at'] ?? '');
            if ($checkedAt !== '' && $checkedAt > $searchedAt) $searchedAt = $checkedAt;
        }

        $rejected[] = [
            'index' => (int)$i,
            'citation' => (string)($source['citation'] ?? ''),
            'link_status' => $linkStatus,
            'searched_at' => $searchedAt,
        ];
        if ($apply) {
            $sources[$i]['admission_status'] = 'rejected';
            $sources[$i]['admission_rejected_reason'] = 'The page was read and does not show the cited section, so it cannot be relied on as authority. Set aside automatically; the citation is kept, a search for its subjects looks for a page that shows the section, and it returns by itself if its own page shows the section again.';
            $sources[$i]['admission_rejected_at'] = date('c');
            $sources[$i]['admission_rejected_by'] = 'auto_exhausted';
        }
    }

    if (!$apply || (!$rejected && !$restored)) return ['rejected' => $rejected, 'restored' => $restored];

    $base = $layer === 'system' ? systemBase() : authorBase();
    if ($base === '') return ['rejected' => [], 'restored' => []];
    $rules['sources'] = array_values($sources);
    if (!saveRulesJson($jKey, $layer, $rules)) {
        return ['rejected' => [], 'restored' => []];
    }

    return ['rejected' => $rejected, 'restored' => $restored];
}

/**
 * Brings back sources rejected only because their citation fell under no recorded act, once an
 * act that covers them is recorded or its rule corrected. Free and deterministic.
 *
 * Only automatic rejections are reversed, and only those nothing replaced: a replaced source's
 * subject is already covered, so restoring it would put a duplicate back. A source whose section
 * is already on file in use gives that record its subjects instead of returning beside it.
 *
 * @return array{restored:array<int,array>,folded:array<int,array>}
 */
function sourceIntegrityRestoreActMatched(string $jKey, string $layer = 'system', bool $apply = true): array
{
    require_once __DIR__ . '/regime_registry.php';
    $rules = loadRulesJson($jKey, $layer);
    $sources = is_array($rules['sources'] ?? null) ? $rules['sources'] : [];

    $inUse = [];
    foreach ($sources as $i => $source) {
        if (!is_array($source) || (string)($source['admission_status'] ?? '') === 'rejected') continue;
        $inUse[sourceExtractPrimarySectionToken((string)($source['citation'] ?? ''))] ??= (int)$i;
    }

    $restored = [];
    $folded = [];
    $now = date('c');
    foreach ($sources as $i => $source) {
        if (!is_array($source) || (string)($source['admission_status'] ?? '') !== 'rejected') continue;
        if ((string)($source['admission_rejected_by'] ?? '') !== 'auto_repair') continue;
        $reason = (string)($source['admission_rejected_reason'] ?? '');
        // Older records carry the finding only in the reason text.
        $code = (string)($source['admission_rejected_code'] ?? '');
        if ($code !== '' ? $code !== 'citation_unmatched' : !str_contains($reason, 'does not fall under any act')) continue;
        // Older records carry the replacement only in the reason text.
        $replacedFlag = $source['admission_replaced'] ?? null;
        $replaced = $replacedFlag !== null ? (bool)$replacedFlag : !str_contains($reason, 'confirmed nothing');
        if ($replaced || isset($source['folded_into']) || str_contains((string)($source['notes'] ?? ''), 'moved to source')) continue;
        $citation = (string)($source['citation'] ?? '');
        if (!matchDeclaredRegimes($jKey, $citation)) continue;

        $section = sourceExtractPrimarySectionToken($citation);
        if ($section !== '' && isset($inUse[$section])) {
            $target = $inUse[$section];
            $folded[] = ['index' => (int)$i, 'citation' => $citation, 'into' => (string)($sources[$target]['citation'] ?? '')];
            if (!$apply) continue;
            $topics = array_values(array_unique(array_merge((array)($sources[$target]['topic_keys'] ?? []), (array)($source['topic_keys'] ?? []))));
            sort($topics);
            $sources[$target]['topic_keys'] = $topics;
            $sources[$target]['topic_discovery'] = (array)($sources[$target]['topic_discovery'] ?? []) + (array)($source['topic_discovery'] ?? []);
            $sources[$i]['folded_into'] = $target;
            $sources[$i]['notes'] = trim((string)($source['notes'] ?? '') . ' On ' . substr($now, 0, 10) . ' its subjects were moved to source [' . $target . '], which cites the same section.');
            continue;
        }

        $restored[] = ['index' => (int)$i, 'citation' => $citation];
        if ($section !== '') $inUse[$section] = (int)$i;
        if (!$apply) continue;
        $sources[$i]['admission_status'] = 'admitted';
        $sources[$i]['admission_restored_at'] = $now;
        $sources[$i]['admission_restored_reason'] = 'Rejected only because its citation fell under no act recorded for this state. A recorded act now covers it, and nothing replaced it.';
    }

    if (!$apply || (!$restored && !$folded)) return ['restored' => $restored, 'folded' => $folded];
    $base = $layer === 'system' ? systemBase() : authorBase();
    if ($base === '') return ['restored' => [], 'folded' => []];
    $rules['sources'] = $sources;
    if (!saveRulesJson($jKey, $layer, $rules)) {
        return ['restored' => [], 'folded' => []];
    }
    return ['restored' => $restored, 'folded' => $folded];
}

/**
 * Deletes sources the repair rejected only because their citation fell under no recorded act, once a recorded act
 * covers them and an active source of that same act already carries every subject they had. Such a record is a plain duplicate: the
 * reason it was set aside is gone, restoring it would double the section, and no citation outside the acts remains
 * for its rejection to keep from coming back. Other rejected records are left, because they do block re-proposal.
 *
 * Deleting shifts later sources' positions, so check-run records are renumbered in the same step.
 *
 * @return array<int,array{index:int,citation:string}> the records deleted (or that would be)
 */
function sourceIntegrityPurgeSupersededRepairs(string $jKey, string $layer = 'system', bool $apply = true): array
{
    require_once __DIR__ . '/regime_registry.php';
    $rules = loadRulesJson($jKey, $layer);
    $sources = is_array($rules['sources'] ?? null) ? $rules['sources'] : [];

    $covered = [];
    foreach ($sources as $source) {
        if (!is_array($source) || (string)($source['admission_status'] ?? '') === 'rejected') continue;
        foreach (matchDeclaredRegimes($jKey, (string)($source['citation'] ?? '')) as $act) {
            foreach ((array)($source['topic_keys'] ?? []) as $t) $covered[normalizeSourceTopicKey((string)$t)][$act] = true;
        }
    }

    $purge = [];
    foreach ($sources as $i => $source) {
        if (!is_array($source) || (string)($source['admission_status'] ?? '') !== 'rejected') continue;
        if ((string)($source['admission_rejected_by'] ?? '') !== 'auto_repair') continue;
        $reason = (string)($source['admission_rejected_reason'] ?? '');
        $code = (string)($source['admission_rejected_code'] ?? '');
        if ($code !== '' ? $code !== 'citation_unmatched' : !str_contains($reason, 'does not fall under any act')) continue;
        $replacedFlag = $source['admission_replaced'] ?? null;
        if (!($replacedFlag !== null ? (bool)$replacedFlag : !str_contains($reason, 'confirmed nothing'))) continue;
        $citation = (string)($source['citation'] ?? '');
        if (!matchDeclaredRegimes($jKey, $citation)) continue;
        $acts = matchDeclaredRegimes($jKey, $citation);
        $topics = array_values(array_filter(array_map(static fn($t): string => normalizeSourceTopicKey((string)$t), (array)($source['topic_keys'] ?? []))));
        if (!$topics || array_filter($topics, static fn(string $t): bool => !array_intersect($acts, array_keys($covered[$t] ?? [])))) continue;
        $purge[(int)$i] = $citation;
    }

    $report = array_map(static fn($i, $c) => ['index' => $i, 'citation' => $c], array_keys($purge), $purge);
    if (!$purge || !$apply) return $report;

    $map = [];
    $next = 0;
    foreach (array_keys($sources) as $old) $map[(int)$old] = isset($purge[(int)$old]) ? null : $next++;
    renumberCheckRunSourcePositions($jKey, $layer, $map);

    $rules['sources'] = array_values(array_diff_key($sources, $purge));
    if (!saveRulesJson($jKey, $layer, $rules)) return [];
    return $report;
}

/**
 * Records that a reviewer restored a source whose prior rejection was specifically for an
 * unmatched citation. The citation hash makes the decision expire if the source is edited.
 */
function sourceIntegrityManualRestoreAcknowledgement(array $source, ?string $reviewedAt = null): ?array
{
    $rejectedCode = (string)($source['admission_rejected_code'] ?? '');
    $rejectedReason = (string)($source['admission_rejected_reason'] ?? '');
    if ($rejectedCode !== 'citation_unmatched'
        && !str_contains(strtolower($rejectedReason), 'does not fall under any act')) {
        return null;
    }

    $citation = trim((string)($source['citation'] ?? ''));
    if ($citation === '') return null;

    return [
        'citation_sha256' => hash('sha256', $citation),
        'reviewed_at' => $reviewedAt ?? date('c'),
        'method' => 'manual_restore',
    ];
}

/** Adds durable restore history and acknowledges only the exact restored citation's old finding. */
function sourceIntegrityRecordManualRestore(array $before, array $after, ?string $restoredAt = null): array
{
    if ((string)($before['admission_status'] ?? '') !== 'rejected'
        || (string)($after['admission_status'] ?? '') !== 'admitted'
        || trim((string)($before['citation'] ?? '')) !== trim((string)($after['citation'] ?? ''))
        || trim((string)($before['url'] ?? '')) !== trim((string)($after['url'] ?? ''))) {
        return $after;
    }

    $restoredAt ??= date('c');
    $after['admission_restored_at'] = $restoredAt;
    $after['admission_restored_reason'] = 'Manually restored through the Sources review.';
    $acknowledgement = sourceIntegrityManualRestoreAcknowledgement($after, $restoredAt);
    if ($acknowledgement !== null) {
        $acknowledgements = (array)($after['integrity_acknowledgements'] ?? []);
        $acknowledgements['citation_unmatched'] = $acknowledgement;
        $after['integrity_acknowledgements'] = $acknowledgements;
    }
    return $after;
}

/**
 * Classifies an unmatched citation after checking any reviewer acknowledgement or completed repair.
 *
 * @return array{severity:string,code:string,detail:string,repair:string}
 */
function sourceIntegrityUnmatchedCitationFinding(array $source, string $citation): array
{
    $acknowledgement = (array)(($source['integrity_acknowledgements'] ?? [])['citation_unmatched'] ?? []);
    $citationHash = hash('sha256', trim($citation));
    if (($acknowledgement['method'] ?? '') === 'manual_restore'
        && trim((string)($acknowledgement['reviewed_at'] ?? '')) !== ''
        && hash_equals((string)($acknowledgement['citation_sha256'] ?? ''), $citationHash)) {
        return [
            'severity' => 'info',
            'code' => 'citation_outside_recorded_acts',
            'detail' => 'A reviewer restored this source after reviewing it. Its citation is outside the acts recorded for this state, but the source remains in use.',
            'repair' => 'No action unless the source or this state\'s recorded acts change.',
        ];
    }

    if (in_array((string)($source['repair_checked']['outcome'] ?? ''), ['replacements_share_defect', 'no_replacement_found'], true)) {
        return [
            'severity' => 'info',
            'code' => 'citation_outside_recorded_acts',
            'detail' => 'This citation is outside the acts recorded for this state, and a repair search found '
                . ((string)$source['repair_checked']['outcome'] === 'no_replacement_found' ? 'nothing to replace it.' : 'only more law outside them.')
                . ' That usually means an act that applies here is not recorded yet, rather than that this source is wrong.',
            'repair' => 'No automated step. If this law governs associations here, it belongs among the state\'s recorded acts; until then this source stays in use.',
        ];
    }

    return [
        'severity' => 'review',
        'code' => 'citation_unmatched',
        'detail' => 'This citation does not fall under any act recorded for this state, so it may be the wrong body of law.',
        'repair' => 'Search again for this subject; the current source is kept unless a verified replacement is found.',
    ];
}

/**
 * Other admitted sources in the state that cite the same section and were read successfully with no AI dispute of their
 * own, by list index. A disputed page that another source already covers is redundant. A bare small number ("5") is too
 * common across a state's codes to say the same section, so only a distinctive number counts.
 *
 * @return array<int,int>
 */
function sourceIntegrityOtherCopyIndexes(array $sources, int $skipIndex, string $token): array
{
    $token = strtolower(trim($token));
    if (strlen($token) < 4 || !preg_match('/[.\-:]/', $token)) return [];
    $found = [];
    foreach ($sources as $i => $other) {
        if ((int)$i === $skipIndex || !is_array($other)) continue;
        if ((string)($other['admission_status'] ?? '') === 'rejected' || (string)($other['link_status'] ?? '') !== 'ok') continue;
        if (aiExcerptOpenDisputes($other)) continue;
        if (!in_array($token, array_map('strtolower', citationVerificationTokens((string)($other['citation'] ?? ''))), true)) continue;
        if (!sourceIntegrityHoldsSectionText($other, $token)) continue;
        $found[] = (int)$i;
    }
    return $found;
}

/** Whether a source's page was shown to hold the section's own text: a located AI anchor for it, or a page a site-specific reader extracts the section from. */
function sourceIntegrityHoldsSectionText(array $source, string $token): bool
{
    foreach (explode('|', (string)($source['url'] ?? '')) as $url) {
        $url = trim($url);
        if ($url === '') continue;
        foreach (aiExcerptAnchorsFor($source, $url) as $anchorToken => $anchor) {
            if (strtolower((string)$anchorToken) === $token && (string)($anchor['status'] ?? '') === 'located') return true;
        }
        if (sourceUrlUsesSpecializedContentFetcher($url)) return true;
    }
    return false;
}

/**
 * The same sources as "#N (host)" labels, numbered as the admin list numbers them, for a finding to name.
 *
 * @return array<int,string>
 */
function sourceIntegrityOtherCopies(array $sources, int $skipIndex, string $token): array
{
    $labels = [];
    foreach (sourceIntegrityOtherCopyIndexes($sources, $skipIndex, $token) as $i) {
        $host = (string)parse_url((string)explode('|', (string)($sources[$i]['url'] ?? ''))[0], PHP_URL_HOST);
        $labels[] = '#' . ($i + 1) . ($host !== '' ? ' (' . $host . ')' : '');
    }
    return array_slice($labels, 0, 4);
}

/**
 * Sources whose disputed page another source makes redundant, by index: every section the source cites is held by another
 * source read successfully with no dispute of its own, and every topic it is linked to is linked from one of those. A
 * source with a link of its own that shows the text is not redundant; only its disputed link is (see
 * sourceDisputedAlternateUrlsRemovable()).
 *
 * @return array<int,array{copies:array<int,int>,kind:string,token:string}>
 */
function sourceIntegrityRedundantDisputePlan(array $sources): array
{
    $plan = [];
    foreach ($sources as $i => $source) {
        if (!is_array($source) || (string)($source['admission_status'] ?? '') === 'rejected') continue;
        $disputes = aiExcerptOpenDisputes($source);
        if (!$disputes) continue;
        if (sourceDisputedAlternateUrlsRemovable($source, (array)($source['link_url_status'] ?? []))) continue;
        $tokens = citationVerificationTokens((string)($source['citation'] ?? ''));
        if (!$tokens) continue;
        $copies = [];
        $allHeld = true;
        $disputedTokens = array_map('strtolower', array_column($disputes, 'token'));
        $unheldUndisputed = false;
        foreach ($tokens as $token) {
            $held = sourceIntegrityOtherCopyIndexes($sources, (int)$i, $token);
            if (!$held) {
                $allHeld = false;
                if (!in_array(strtolower((string)$token), $disputedTokens, true)) $unheldUndisputed = true;
                continue;
            }
            $copies = array_merge($copies, $held);
        }
        if (!$allHeld) {
            // A section no other source holds is still not lost when this page was found not to hold it and the state's own
            // page for it could not be found either: the source then adds nothing but its subjects, and those are already
            // held. us/nh's "§ 356", a citation a splitting fault wrote for a section that does not exist (2026-10-14). A
            // section the page may still hold (no dispute about it) keeps the source.
            if ($unheldUndisputed || !sourceIntegrityOfficialRepairExhausted($sources, $source)) continue;
            $copies = sourceIntegrityTopicHolders($sources, (int)$i);
            if ($copies === null) continue;
            $plan[(int)$i] = ['copies' => $copies, 'kind' => (string)$disputes[0]['page_kind'], 'token' => (string)$disputes[0]['token'], 'by_topic' => true];
            continue;
        }
        $copies = array_values(array_unique($copies));
        $heldTopics = [];
        foreach ($copies as $c) foreach ((array)($sources[$c]['topic_keys'] ?? []) as $t) $heldTopics[(string)$t] = true;
        foreach ((array)($source['topic_keys'] ?? []) as $t) if (!isset($heldTopics[(string)$t])) continue 2;
        $plan[(int)$i] = ['copies' => $copies, 'kind' => (string)$disputes[0]['page_kind'], 'token' => (string)$disputes[0]['token']];
    }
    return $plan;
}

/**
 * Whether the search for the state's own page of a disputed source has run and found nothing: this source was searched for
 * in the past year with no result, or the state is settled as having official pages the search cannot find.
 */
function sourceIntegrityOfficialRepairExhausted(array $sources, array $source): bool
{
    require_once __DIR__ . '/official_upgrade.php';
    $now = time();
    $memory = (array)($source['official_upgrade'] ?? []);
    if (($memory['probe_result'] ?? '') === 'none_found' && !officialUpgradeOlderThanRecheck((string)($memory['probe_checked_at'] ?? ''), $now)) return true;
    return officialUpgradeSearchMisses($sources, $now) >= OFFICIAL_UPGRADE_MISSES_TO_SETTLE;
}

/**
 * Other sources that together hold every subject a source is filed under, each read successfully, with no dispute of its
 * own, and shown to hold the text of a section it cites; null when a subject has no such source.
 *
 * @return array<int,int>|null
 */
function sourceIntegrityTopicHolders(array $sources, int $skipIndex): ?array
{
    $holders = [];
    foreach ((array)($sources[$skipIndex]['topic_keys'] ?? []) as $topic) {
        $found = null;
        foreach ($sources as $i => $other) {
            if ((int)$i === $skipIndex || !is_array($other)) continue;
            if ((string)($other['admission_status'] ?? '') === 'rejected' || (string)($other['link_status'] ?? '') !== 'ok') continue;
            if (!in_array((string)$topic, (array)($other['topic_keys'] ?? []), true) || aiExcerptOpenDisputes($other)) continue;
            foreach (citationVerificationTokens((string)($other['citation'] ?? '')) as $token) {
                if (sourceIntegrityHoldsSectionText($other, strtolower((string)$token))) {
                    $found = (int)$i;
                    break 2;
                }
            }
        }
        if ($found === null) return null;
        $holders[$found] = true;
    }
    return $holders ? array_keys($holders) : null;
}

/**
 * Rejects a source the AI reader judged not to hold the law's own words when other sources already hold everything it
 * stands for (sourceIntegrityRedundantDisputePlan()), so nothing is lost. A person's "Keep this source" closes the dispute,
 * so such a source is never reached. The source stays on file marked Rejected (admission_rejected_by = auto_redundant),
 * restorable in one click, and no repair step restores it by itself.
 *
 * @return array<int,array{index:int,citation:string,covered_by:array<int,string>}>
 */
function sourceIntegrityRejectRedundantDisputes(string $jKey, string $layer = 'system', bool $apply = true): array
{
    $done = [];
    $rules = loadRulesJson($jKey, $layer);
    $sources = is_array($rules['sources'] ?? null) ? $rules['sources'] : [];
    $plan = sourceIntegrityRedundantDisputePlan($sources);
    foreach ($plan as $i => $p) {
        $done[] = ['index' => $i, 'citation' => (string)($sources[$i]['citation'] ?? ''), 'covered_by' => sourceIntegrityRedundantLabels($sources, $i, $p)];
    }
    if (!$apply || !$plan) return $done;

    updateRulesJson($jKey, $layer, static function (array &$rules) use ($plan): bool {
        // Decided again under the lock, so a source changed meanwhile is not rejected on a stale view.
        $now = sourceIntegrityRedundantDisputePlan(is_array($rules['sources'] ?? null) ? $rules['sources'] : []);
        $changed = false;
        foreach (array_intersect_key($now, $plan) as $i => $p) {
            $labels = sourceIntegrityRedundantLabels($rules['sources'], $i, $p);
            $rules['sources'][$i]['admission_status'] = 'rejected';
            $rules['sources'][$i]['admission_rejected_by'] = 'auto_redundant';
            $rules['sources'][$i]['admission_rejected_at'] = date('c');
            $rules['sources'][$i]['admission_rejected_reason'] = !empty($p['by_topic'])
                ? 'The AI reader found that this page does not hold the cited section, no official page for it could be found, and every subject this source is filed under is already on file from ' . implode(', ', $labels) . ', each read successfully. Rejected automatically; restorable in one click.'
                : 'The AI reader judged this page to be a summary or explanation of the law, not its text, and every section and topic it stands for is already on file from ' . implode(', ', $labels) . ', each read successfully. Rejected automatically; restorable in one click.';
            $changed = true;
        }
        return $changed;
    });
    return $done;
}

/** "#N (host)" labels for the sources that make a disputed one redundant, numbered as the admin list numbers them. */
function sourceIntegrityRedundantLabels(array $sources, int $index, array $plan): array
{
    if (empty($plan['by_topic'])) return sourceIntegrityOtherCopies($sources, $index, (string)$plan['token']);
    $labels = [];
    foreach ((array)$plan['copies'] as $c) {
        $host = (string)parse_url((string)explode('|', (string)($sources[$c]['url'] ?? ''))[0], PHP_URL_HOST);
        $labels[] = '#' . ((int)$c + 1) . ($host !== '' ? ' (' . $host . ')' : '');
    }
    return array_slice($labels, 0, 6);
}

/**
 * Drops, across a state, every disputed link whose source has another link showing the section's text
 * (sourceRemoveDisputedAlternateUrls()). Free: nothing is fetched.
 *
 * @return array<int,array{index:int,citation:string,removed:array<int,string>}>
 */
function sourceIntegrityDropDisputedLinks(string $jKey, string $layer = 'system', bool $apply = true): array
{
    $rules = loadRulesJson($jKey, $layer);
    $done = [];
    foreach ((array)($rules['sources'] ?? []) as $i => $source) {
        if (!is_array($source)) continue;
        $removable = sourceDisputedAlternateUrlsRemovable($source, (array)($source['link_url_status'] ?? []));
        if ($removable) $done[] = ['index' => (int)$i, 'citation' => (string)($source['citation'] ?? ''), 'removed' => array_column($removable, 'url')];
    }
    if (!$apply || !$done) return $done;

    $at = date('c');
    updateRulesJson($jKey, $layer, static function (array &$rules) use ($at, $jKey, $layer): bool {
        $changed = false;
        foreach ((array)($rules['sources'] ?? []) as $i => $source) {
            if (!is_array($source)) continue;
            $removed = sourceRemoveDisputedAlternateUrls($source, (array)($source['link_url_status'] ?? []), $at);
            if (!$removed) continue;
            $rules['sources'][$i] = $source;
            appendAuditLog('sourceCommentaryUrlRemoved', ['jurisdiction' => $jKey, 'layer' => $layer, 'citation' => (string)($source['citation'] ?? ''), 'removed' => $removed]);
            $changed = true;
        }
        return $changed;
    });
    return $done;
}

/**
 * How Check Source Health resolves a disputed page by itself, or '' when a person must decide:
 *   drop_link  another link of the same source shows the text, so the disputed link is removed (free)
 *   redundant  other sources hold every section and topic, so the source is set aside (free)
 *   official   the state's own page for the section can be built and has not been tried yet; the move is kept only if
 *              the AI reader finds the section there, and a failed try is remembered, so this is never promised twice
 *   search     no page can be built, so the check's bounded web search looks for the state's own page (a few cents, at
 *              most OFFICIAL_UPGRADE_PROBES_PER_RUN a run, once a year a source, none once a state is settled)
 *   set_aside  none of those is left and no link of the source was shown to hold any cited section's text, so the source is
 *              set aside like any page without its section (sourceIntegritySettleExhaustedSources()): its subjects become
 *              gaps for the search for missing sources, and it returns by itself if the AI reader later finds the text
 * '' only when one of the source's links does hold a cited section's text, so setting it aside would lose that.
 */
function sourceIntegrityDisputeAutoFix(string $jKey, array $sources, int $index, string $disputedUrl, array $redundantPlan, string $layer = 'system'): string
{
    $source = (array)($sources[$index] ?? []);
    foreach (sourceDisputedAlternateUrlsRemovable($source, (array)($source['link_url_status'] ?? [])) as $item) {
        if ($item['url'] === $disputedUrl) return 'drop_link';
    }
    if (isset($redundantPlan[$index])) return 'redundant';

    require_once __DIR__ . '/official_upgrade.php';
    $primary = trim(explode('|', (string)($source['url'] ?? ''))[0]);
    if ($primary === $disputedUrl && jurisdictionAuthorityPreference($jKey, loadRulesJson($jKey, $layer)) !== 'secondary_only') {
        $stamp = officialUpgradePatternStamp($jKey);
        if (officialUpgradeFreeDue($source, $stamp, time())) {
            $official = sourceOfficialUrlForCitation($jKey, (string)($source['citation'] ?? ''));
            if ($official !== '' && !officialUpgradeSameUrl($official, (string)($source['url'] ?? ''))) return 'official';
        }
        // No page can be built: the check's bounded web search looks for one, once a year, until the state is settled.
        if (isset(officialUpgradeSearchDue($sources, $stamp, time(), true)[$index])) return 'search';
    }
    foreach (citationVerificationTokens((string)($source['citation'] ?? '')) as $token) {
        if (sourceIntegrityHoldsSectionText($source, strtolower((string)$token))) return '';
    }
    return 'set_aside';
}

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
    $actKeys = array_map(static fn($r): string => (string)($r['key'] ?? ''), declaredRegimes($jKey));
    $actsOnRecord = (bool)$actKeys;
    $allSources = (array)($rules['sources'] ?? []);
    $redundantPlan = sourceIntegrityRedundantDisputePlan($allSources);

    foreach ((array)($rules['sources'] ?? []) as $sourceIndex => $source) {
        if (!is_array($source)) continue;
        // A rejected source is not used as authority, so its defects are not outstanding work.
        // Without this the red badge survived the rejection and the operator saw nothing change
        // after doing exactly what the panel asked - which would make auto-rejection look broken.
        if ((string)($source['admission_status'] ?? '') === 'rejected') continue;

        $citation = trim((string)($source['citation'] ?? ''));
        $url = explode('|', (string)($source['url'] ?? ''))[0];
        $topicKeys = array_map(
            static fn($t): string => normalizeSourceTopicKey((string)$t),
            (array)($source['topic_keys'] ?? [])
        );
        $matched = $citation === '' ? [] : matchDeclaredRegimes($jKey, $citation);
        // An overlay (e.g. nonprofit corporation law) applies alongside whichever act governs, so
        // it never makes a citation ambiguous between acts. Counting it did so for us/al's quorum
        // source, which cites the HOA Act and the Nonprofit Corporation Law it imports.
        $matchedActs = array_values(array_intersect($matched, $actKeys));
        // With no act recorded at all, every sectioned citation would read as "the wrong body of law".
        $reportsUnmatched = $citation !== '' && !$matched && extractCitedSectionTokens($citation) && $actsOnRecord;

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

        // The last actual page fetch already found this source could not be relied on - a
        // stronger signal than any URL pattern this function can guess at, and one this
        // function previously ignored entirely. Without this, a source screening just flagged
        // (visible as a red "needs attention" card the operator is looking straight at) could
        // still be reported "Healthy" by this same check, because pattern-matching found
        // nothing wrong with the URL itself.
        $linkStatus = trim((string)($source['link_status'] ?? ''));
        if ($linkStatus === 'no_url') {
            // Not a screening failure: screening never ran, because there was nothing to
            // fetch. Routing it through link_check_failed produced all 5 of the estate's
            // "do not rely on this yet" blockers on 2026-09-20, every one of them a named
            // body of guidance in a fallback jurisdiction - CAI best practices, UCIOA,
            // general nonprofit governance - which is exactly what those jurisdictions are
            // for. Whether a missing link is a gap depends on what the citation claims.
            if (extractCitedSectionTokens((string)($source['citation'] ?? ''))) {
                $add(
                    'review',
                    'cited_section_has_no_link',
                    implode(', ', $topicKeys),
                    'This cites a specific section but no web address is on file, so the wording cannot be confirmed or watched for change.',
                    'Add the page for this section, or search again for this topic to obtain one.'
                );
            } else {
                $add(
                    'info',
                    'general_reference_no_link',
                    implode(', ', $topicKeys),
                    'This names a body of guidance rather than a section of enacted law, so there is no page to check. Nothing on file is wrong.',
                    'No action.'
                );
            }
        } elseif ($linkStatus === 'bill_not_statute') {
            $add(
                'blocking',
                'bill_only_source',
                implode(', ', $topicKeys),
                'Every link of this source is a bill or session law, not the law itself. Do not rely on it.',
                'Check Source Health sets it aside by itself; \'Search for missing sources\' then looks for the codified section. Nothing for you to decide.'
            );
        } elseif (in_array($linkStatus, sourceIntegrityPageLacksSectionStatuses(), true)) {
            // The page was read and is the wrong page: evidence, not an outage. Check Source Health sets the source aside
            // (sourceIntegritySettleExhaustedSources()), its subjects become gaps the search for missing sources fills, and it
            // returns by itself if its page shows the section again. Held only while its site has an open reading problem.
            $add(
                'blocking',
                'page_lacks_section',
                implode(', ', $topicKeys),
                'The page this source links to loads but does not show the cited section: ' . rtrim((string)($source['link_status_detail'] ?? $linkStatus), '.') . '. Do not rely on it.',
                'Check Source Health sets it aside by itself; \'Search for missing sources\' then looks for the section on a page that shows it. It comes back by itself if its page shows the section again. Nothing for you to decide.'
            );
        } elseif ($linkStatus !== '' && $linkStatus !== 'ok') {
            $add(
                'blocking',
                'link_check_failed',
                implode(', ', $topicKeys),
                'The last time this source\'s page was screened, it failed: ' . (string)($source['link_status_detail'] ?? $linkStatus) . '.',
                'Screen this source\'s page again to confirm. If it still fails, search again for a replacement or edit/remove this source.'
            );
        }

        $missingSections = array_values(array_filter(array_map('strval', (array)($source['nonexistent_sections'] ?? []))));
        if ($missingSections) {
            $add(
                'review',
                'cited_section_not_in_code',
                implode(', ', $topicKeys),
                'This citation is chiefly about a section the official code does not contain (' . implode(', ', $missingSections) . '): its page is gone and the state\'s official chapter index does not list it. It could not be removed automatically because the citation rests on it.',
                'Search again for this subject; the current source is kept unless a verified replacement is found.'
            );
        }

        // A source listing several pages reports one verdict, so a working primary hides a
        // dead alternate until the day the primary fails and the alternate is relied on. A page that could not be read
        // (the site refuses automated requests, or did not answer) says nothing about the page, and a site-wide one is
        // already its own reading problem, so it is not reported here: us/ca's official leginfo links refused the app
        // while the same sections read fine from another link (2026-10-14). A page read and found wrong is removed by the
        // check when another link shows the text (sourceDisputedAlternateUrlsRemovable()), so it is only noted.
        if ($linkStatus === 'ok') {
            $removable = array_column(sourceDisputedAlternateUrlsRemovable($source, (array)($source['link_url_status'] ?? [])), 'url');
            $deadAlternates = [];
            $autoRemoved = [];
            foreach ((array)($source['link_url_status'] ?? []) as $altUrl => $altResult) {
                $altStatus = trim((string)($altResult['status'] ?? ''));
                if ($altStatus === '' || $altStatus === 'ok' || in_array($altStatus, SOURCE_LINK_UNREAD_STATUSES, true)) continue;
                if (in_array((string)$altUrl, $removable, true)) $autoRemoved[] = (string)$altUrl;
                else $deadAlternates[] = (string)$altUrl;
            }
            if ($autoRemoved) {
                $add(
                    'info',
                    'alternate_link_autofix',
                    implode(', ', $topicKeys),
                    'One of this source\'s other links no longer shows the section: ' . implode(', ', array_slice($autoRemoved, 0, 2)) . '. Another of its links does.',
                    'Check Source Health removes the failing link by itself and keeps a record of it on the source. Nothing for you to decide.'
                );
            }
            if ($deadAlternates) {
                $add(
                    'review',
                    'alternate_link_failed',
                    implode(', ', $topicKeys),
                    'This source works, but ' . count($deadAlternates) . ' of its other listed page(s) did not: ' . implode(', ', array_slice($deadAlternates, 0, 2)) . '. Those pages cover sections the working one may not.',
                    'Open the failing page. If the section moved, replace that address; if the page is redundant, remove it from this source.'
                );
            }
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

        // Information, not a defect badge: a bundle is usually real law cited too loosely. But only
        // the section its link shows is ever checked, and sections with no bearing on its subjects
        // ride along, so splitting is offered (source_split.php). Once tried, it is settled.
        $splitPieces = sourceSplitNeedsCheck($jKey, $source) ? sourceSplitPieces($jKey, $citation) : [];
        if ($splitPieces) {
            $add(
                'info',
                'citation_spans_acts',
                implode(', ', $topicKeys),
                'This citation bundles sections from more than one act in a single record. Only the section its link displays is checked, and sections that do not bear on its subjects are carried along as if they did.',
                'Split it: each cited section is checked on its own official page and kept only for the subjects its own text addresses. The original stays on file, marked Rejected, and can be restored.',
                array_map(static fn(array $p): string => (string)preg_replace('/^chapter:/', 'ch. ', $p['act']), $splitPieces)
            );
        } elseif (sourceSplitNeedsCheck($jKey, $source)) {
            $add(
                'info',
                'subjects_unverified',
                implode(', ', $topicKeys),
                'This source is filed under ' . count($topicKeys) . ' subjects, and nothing has yet checked its own text against each one. Bulk imports filed whole lists of sections under every subject in a category.',
                'Check each subject against the section text; subjects it does not address are dropped. The original stays on file, marked Rejected, and can be restored.'
            );
        }

        // Acts are matched by section-number prefix, so a citation carrying no section
        // number cannot match one no matter how sound it is. Five of the estate's ten
        // mismatches on 2026-09-20 were named bodies of guidance - CAI, UCIOA, general
        // nonprofit governance - being told they "may be the wrong body of law" for not
        // having a section number they were never going to have.
        if ($reportsUnmatched) {
            $finding = sourceIntegrityUnmatchedCitationFinding($source, $citation);
            $add(
                $finding['severity'],
                $finding['code'],
                implode(', ', $topicKeys),
                $finding['detail'],
                $finding['repair']
            );
        }

        foreach ($topicKeys as $topicKey) {
            $entry = (array)($source['topic_discovery'][$topicKey] ?? []);
            if (!$entry) continue;

            // Only when the citation cannot settle it. A section number plus the prefixes the
            // registry already declares identifies the act outright, so reporting "we do not
            // know which act" about a citation that plainly says so was asking for a paid
            // search to establish a fact already on the page. What an unqualified search can
            // still leave behind is missing coverage of the OTHER act, which is reported per
            // topic below rather than per source.
            // A citation under no act at all is already reported as unmatched, with the same
            // repair; saying it again here listed us/ak's AS 10.06 sources twice, with two buttons.
            $actUnclear = count($matchedActs) > 1 || (!$matched && !$reportsUnmatched);
            if ($isParallel && trim((string)($entry['regime'] ?? '')) === '' && $actUnclear) {
                $add(
                    'review',
                    'act_not_recorded',
                    $topicKey,
                    'This source was found without specifying which of the state\'s acts to search, and its citation does not identify one act on its own.',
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

            // Screening a page now keeps the passage it read (recordScreenedSourceProof()),
            // so an absent block on a source nobody has screened yet is work not started,
            // not a defect - and reporting it asked a person to supply what the next free
            // screening supplies by itself. What remains worth saying is the case where a
            // page WAS read successfully and still yielded nothing to keep.
            if (empty($entry['verification']) && $linkStatus === 'ok') {
                $add(
                    'info',
                    'no_proof_recorded',
                    $topicKey,
                    'This source\'s page was read successfully, but no passage from it is on file, so a later change to the wording cannot be detected automatically.',
                    'Screen this source\'s page again; screening now keeps a passage whenever it can read one.'
                );
            }

            // The one finding here that means the LAW may have moved rather than the record
            // being incomplete. Cosmetic differences never reach this point; screening
            // rebaselines those silently. What is known is that the recorded text differs; whether
            // the law changed is the AI comparison's judgment (sourceReviewTextChanges), and a
            // difference not yet compared may still be how the page was read.
            $change = (array)($entry['verification']['change'] ?? []);
            if ($change) {
                $review = (array)($change['ai_review'] ?? []);
                $verdict = (string)($review['verdict'] ?? '');
                $summary = trim((string)($review['summary'] ?? ''));
                $measured = ' (' . (int)($change['words_added'] ?? 0) . ' word(s) added, '
                    . (int)($change['words_removed'] ?? 0) . ' removed, first noticed '
                    . substr((string)($change['detected_at'] ?? ''), 0, 10) . ').';
                $add(
                    'changed',
                    'source_text_changed',
                    $topicKey,
                    'The text recorded for this section now differs from the reading accepted earlier' . $measured
                        . match ($verdict) {
                            'law_changed' => ' An AI comparison of both readings judged this a change in the law\'s wording, not in how the page was read'
                                . ($summary !== '' ? ': ' . $summary : '.'),
                            'uncertain' => ' An AI comparison of both readings could not tell whether the law changed or only how the page was read'
                                . ($summary !== '' ? ': ' . $summary : '.'),
                            default => ' The two readings have not been compared yet, so this may be an amendment or only a difference in how the page was read. The next \'Check Source Health\' compares them.',
                        }
                        . ' Nothing on file is broken, but guidance written against the earlier wording may need revisiting.',
                    'Open \'Show me\' and compare both readings. If the guidance still holds against the current text, click \'Accept new text\' to make it the baseline. Until then this stays listed so the difference is not forgotten.'
                );
            }
        }

        // The AI excerpt reader judged that this page does not hold the section's own words (a manual that paraphrases the
        // law, an opinion letter quoting it, a contents page), where the code's reader had found the number. The code's
        // verdict stands, so the source is still in use. Where Check Source Health resolves it by itself
        // (sourceIntegrityDisputeAutoFix()), it is reported as information, not as a decision for a person.
        foreach (aiExcerptOpenDisputes($source) as $dispute) {
            $kind = match ($dispute['page_kind']) {
                'bill' => 'a bill or other legislative paper, not the codified law',
                'summary' => 'a summary or explanation of the law',
                'citation_list' => 'a page that only cites the section',
                'contents', 'heading_list' => 'a contents list or list of headings',
                default => 'a page without the section\'s own text',
            };
            $fix = sourceIntegrityDisputeAutoFix($jKey, $allSources, (int)$sourceIndex, (string)$dispute['url'], $redundantPlan, $layer);
            if ($fix !== '') {
                $waits = '';
                if ($fix === 'set_aside') {
                    require_once __DIR__ . '/reader_doctor.php';
                    $primaryHost = strtolower((string)parse_url(trim(explode('|', (string)($source['url'] ?? ''))[0]), PHP_URL_HOST));
                    foreach (readerIncidentsOpen($jKey, $layer) as $incident) {
                        if (strtolower((string)($incident['host'] ?? '')) === $primaryHost) $waits = ' It waits until the reading problem on ' . $primaryHost . ' is settled, since that problem may be why the page reads this way.';
                    }
                }
                $add(
                    'info',
                    $waits !== '' ? 'ai_disputes_page_waits' : 'ai_disputes_page_autofix',
                    '',
                    'The AI reader found that a page on file explains or lists the law rather than printing it.' . $waits,
                    'Check Source Health fixes this by itself: it removes the link where the source has another that shows the text, sets the source aside where other sources already hold the section, or finds the state\'s own page and moves the source there if that page shows the section. When none of those is possible it sets the source aside, and a search for its subjects looks for a page that shows the section. Nothing for you to decide.'
                );
                continue;
            }
            $copies = sourceIntegrityOtherCopies($allSources, (int)$sourceIndex, (string)$dispute['token']);
            $add(
                'review',
                'ai_disputes_page',
                '',
                'The AI reader found that this page is ' . $kind . ', not the text of § ' . $dispute['token']
                    . ($dispute['notes'] !== '' ? ' (' . rtrim($dispute['notes'], '.') . ')' : '') . '. The source stays in use until you decide.',
                $copies
                    ? 'Other sources already hold this section (' . implode(', ', $copies) . '). Open \'Show me\': click \'Keep this source\' to keep it as extra reading, or use Review to reject it.'
                    : 'No automatic fix was found. Open \'Show me\': if the page does print the section, click \'Keep this source\'; if not, use Review to reject it, or run \'New Search for Official Sources\' for its subjects.'
            );
        }
    }

    foreach (sourceIntegrityCoverageGaps($jKey, $rules, $isParallel, $isParallel ? sourceIntegrityReadingOwed($jKey, $layer, $rules) : []) as $gap) {
        $findings[] = $gap;
    }

    return $findings;
}

/**
 * Reading still owed toward each act and subject, which keeps a "searched, nothing found" from being called settled:
 *   sections  a section of the act on file not yet judged against the subject, including a reading
 *             sectionIndexExamined() no longer trusts (a cut-off reply once filed as "addresses nothing"),
 *             or one proposed for the subject and not yet confirmed; under '*' when the act's own text page
 *             was never read, which owes every subject
 *   parallels the matching section of a sibling act, whose twin is already admitted for the subject, not yet compared
 *
 * @return array{sections:array<string,array<string,int>>,parallels:array<string,array<string,int>>} act => subject => count
 */
function sourceIntegrityReadingOwed(string $jKey, string $layer, array $rules): array
{
    require_once __DIR__ . '/section_parallels.php';
    $out = ['sections' => [], 'parallels' => []];
    $topicKeys = array_column(sourceDiscoveryTopicDefinitions(), 'topic_key');
    $index = sectionIndexLoad($jKey, $layer);
    $documents = (array)($index['documents'] ?? []);

    foreach ($documents as $doc) {
        if (!is_array($doc)) continue;
        $designation = trim((string)($doc['designation'] ?? ''));
        if ($designation === '') continue;
        $actOf = [];
        $owe = static function (string $token, string $topicKey) use ($jKey, $designation, &$actOf, &$out): void {
            if (!isset($actOf[$token])) {
                $acts = matchDeclaredRegimes($jKey, $designation . ' § ' . $token);
                $actOf[$token] = count($acts) === 1 ? (string)$acts[0] : '';
            }
            if ($actOf[$token] === '') return;
            $out['sections'][$actOf[$token]][$topicKey] = ($out['sections'][$actOf[$token]][$topicKey] ?? 0) + 1;
        };
        foreach (sectionIndexUnexamined($doc, $topicKeys) as $token => $need) {
            foreach ($need as $topicKey) $owe((string)$token, (string)$topicKey);
        }
        foreach (sectionIndexUnconfirmed($doc, $topicKeys) as $pending) $owe($pending['section'], $pending['topic_key']);
    }

    foreach (regimeTextPages($jKey) as $act => $urls) {
        foreach ($urls as $url) {
            $doc = (array)($documents[(string)preg_replace('/#.*$/', '', trim((string)$url))] ?? []);
            if (!sectionIndexLiveSections($doc) && sectionIndexOwesWork($doc, $topicKeys, [])) {
                $out['sections'][(string)$act]['*'] = ($out['sections'][(string)$act]['*'] ?? 0) + 1;
            }
        }
    }

    foreach (sectionParallelPlan($jKey, $rules, [], (array)($index['parallels'] ?? [])) as $pair) {
        $out['parallels'][$pair['act']][$pair['topic_key']] = ($out['parallels'][$pair['act']][$pair['topic_key']] ?? 0) + 1;
    }
    return $out;
}

/** Reading owed toward $act for $topicKey ('' for any subject), as [sections, parallels]. */
function sourceIntegrityOwedFor(array $readingOwed, string $act, string $topicKey = ''): array
{
    $sections = (array)($readingOwed['sections'][$act] ?? []);
    $parallels = (array)($readingOwed['parallels'][$act] ?? []);
    if ($topicKey === '') return [array_sum($sections), array_sum($parallels)];
    return [(int)($sections[$topicKey] ?? 0) + (int)($sections['*'] ?? 0), (int)($parallels[$topicKey] ?? 0)];
}

/** One sentence naming reading still owed; '' when none. */
function sourceIntegrityOwedSentence(int $sections, int $parallels, string $actLabel): string
{
    $parts = [];
    if ($sections) $parts[] = $sections . ' section reading(s) of the ' . $actLabel . ' already on file';
    if ($parallels) $parts[] = $parallels . ' comparison(s) with a matching section of the ' . $actLabel . ' whose twin in a sibling act is already on file';
    return $parts ? 'Not settled yet: ' . implode(' and ', $parts) . ' are still owed' . (count($parts) > 1 ? ', and either' : ' and') . ' may supply this.' : '';
}

/** What to do about owed reading: the next search does both before it searches, far more cheaply than a search. */
function sourceIntegrityOwedRepair(int $sections, int $parallels): string
{
    $parts = [];
    if ($sections) $parts[] = 'reads the sections already on file';
    if ($parallels) $parts[] = 'compares the matching sections (one small AI check each)';
    return $parts ? 'Run \'New Search for Official Sources\' for this state: before searching, it ' . implode(' and ', $parts) . ', which costs far less than a search.' : '';
}

/**
 * Subjects answered for some of a state's acts but not others.
 *
 * This is what an unqualified search actually leaves behind. Which act a source belongs to is
 * readable from its citation, so that is bookkeeping; whether anyone ever looked in the OTHER
 * act is a real gap, and one that stays invisible while the same fact is reported per source
 * as an unknown act. Utah is the case in point: thirteen sources on the Community Association
 * Act, none on the Condominium Ownership Act, so a condominium board would be shown
 * neighbouring law or nothing.
 *
 * An act cited nowhere in the jurisdiction is reported ONCE, not against every subject. The
 * per-subject form was measured on us/or and was noise: it raised 33 findings, nearly all of
 * them the manufactured dwelling park cooperative act, which genuinely has no provision on
 * most subjects. One statement that an act is wholly uncited is both truer and actionable;
 * thirty-three identical ones bury the two states where a real per-subject gap exists.
 *
 * That single statement is split by whether the act has ever been searched, because the two
 * cases need opposite handling and neither is a fault in the stored sources: unsearched is
 * work not started, and searched-with-nothing-found is settled and must not be re-offered -
 * unless reading of that act already on file is still owed ($readingOwed, from
 * sourceIntegrityReadingOwed()): a search that found nothing settles nothing while sections it
 * did not read, or read with a since-distrusted reader, may hold the provision. Pennsylvania's
 * § 5303(b) was such a case (2026-10-10).
 */
function sourceIntegrityCoverageGaps(string $jKey, array $rules, bool $isParallel, array $readingOwed = []): array
{
    if (!$isParallel) return [];

    $acts = [];
    foreach (declaredRegimes($jKey) as $regime) {
        $key = (string)($regime['key'] ?? '');
        if ($key !== '') $acts[$key] = (string)($regime['label'] ?? $key);
    }
    if (count($acts) < 2) return [];

    $covered = [];
    $actTotals = array_fill_keys(array_keys($acts), 0);
    foreach ((array)($rules['sources'] ?? []) as $source) {
        if (!is_array($source)) continue;
        $citation = trim((string)($source['citation'] ?? ''));
        if ($citation === '') continue;

        foreach (matchDeclaredRegimes($jKey, $citation) as $regimeKey) {
            if (!isset($acts[$regimeKey])) continue;
            $actTotals[$regimeKey]++;
            foreach ((array)($source['topic_keys'] ?? []) as $topic) {
                $covered[normalizeSourceTopicKey((string)$topic)][$regimeKey] = true;
            }
        }
    }

    $findings = [];
    $uncited = array_keys(array_filter($actTotals, static fn($n) => $n === 0));
    $searchMap = sourceIntegrityActSearchMap($rules);

    foreach ($uncited as $regimeKey) {
        // An act nobody has searched and an act searched to exhaustion look identical from
        // the source list alone - both simply have no citations - so both used to be
        // reported as something needing a look. They call for opposite responses, and
        // telling an operator that unstarted work is a fault in what is on file is the
        // kind of false alarm that teaches people to ignore the whole report.
        $searched = count($searchMap[$regimeKey] ?? []);
        $subjects = count($covered);
        [$owedSections, $owedParallels] = sourceIntegrityOwedFor($readingOwed, $regimeKey);
        $owedSentence = sourceIntegrityOwedSentence($owedSections, $owedParallels, $acts[$regimeKey]);

        if ($searched === 0) {
            $findings[] = [
                'severity' => 'info',
                'code' => 'act_not_searched_yet',
                'topic_key' => '',
                'citation' => '',
                'url' => '',
                'detail' => 'No saved source cites the ' . $acts[$regimeKey] . ' yet: no search has been aimed at it. The act is listed under Governing acts; it just has no sources of its own. '
                    . 'Nothing on file is wrong; the work has not been started. Until it is, guidance for an association governed by '
                    . 'that act rests on the other acts\' provisions or on general guidance.'
                    . ($owedSentence !== '' ? ' ' . $owedSentence : ''),
                'repair' => ($owedSentence !== '' ? sourceIntegrityOwedRepair($owedSections, $owedParallels) . ' Then, if still needed, s' : 'S')
                    . 'earch this act on its own when you are ready to spend on it: in the search setup, tick \'Also search each act with no source yet\' and check the cost in the preview.',
                'source_index' => -1,
                'acts' => [$acts[$regimeKey]],
            ];
            continue;
        }

        $exhausted = $searched >= $subjects && $subjects > 0;
        $settled = $exhausted && $owedSentence === '';
        $findings[] = [
            'severity' => 'info',
            'code' => 'act_searched_nothing_found',
            'topic_key' => '',
            'citation' => '',
            'url' => '',
            'detail' => $searched . ' subject(s) have already been searched against the ' . $acts[$regimeKey]
                . ' and none produced a citable provision'
                . ($settled ? ', which covers every subject on file. This is settled, not outstanding.' : '.')
                . ($owedSentence !== '' ? ' ' . $owedSentence : ''),
            'repair' => $owedSentence !== ''
                ? sourceIntegrityOwedRepair($owedSections, $owedParallels)
                : ($exhausted
                    ? 'No action. Search again only if the act itself has been amended since then.'
                    : 'Search the remaining ' . max(0, $subjects - $searched) . ' subject(s) against this act if you want full coverage.'),
            'source_index' => -1,
            'acts' => [$acts[$regimeKey]],
        ];
    }

    foreach ($covered as $topicKey => $present) {
        // Only acts that ARE cited somewhere: an act cited nowhere is reported once above.
        $missing = array_diff_key(array_diff_key($acts, $present), array_flip($uncited));
        if (!$missing) continue;

        // Same test as the uncited acts above, asked per subject. There is no state in
        // which this is a fault in the stored sources: the missing act has either never
        // been searched for this subject, or was searched and held nothing. Reporting it
        // as "someone should look at this" put 53 such lines in front of the operator
        // with no defect behind any of them.
        $unsearched = [];
        $owedSections = 0;
        $owedParallels = 0;
        $owedSentences = [];
        foreach ($missing as $actKey => $label) {
            if (!isset($searchMap[$actKey][$topicKey])) $unsearched[$actKey] = $label;
            [$s, $p] = sourceIntegrityOwedFor($readingOwed, (string)$actKey, (string)$topicKey);
            $owedSections += $s;
            $owedParallels += $p;
            $sentence = sourceIntegrityOwedSentence($s, $p, $label);
            if ($sentence !== '') $owedSentences[] = $sentence;
        }
        $owed = $owedSentences !== [];

        $findings[] = [
            'severity' => 'info',
            'code' => $unsearched ? 'subject_act_not_searched_yet' : ($owed ? 'subject_act_reading_owed' : 'subject_act_searched_nothing_found'),
            'topic_key' => (string)$topicKey,
            'citation' => '',
            'url' => '',
            'detail' => 'This subject has authority from ' . implode(' and ', array_map(static fn($k) => $acts[$k], array_keys($present)))
                . ', but none from ' . implode(' or ', array_values($missing)) . '. '
                . ($unsearched
                    ? 'No search has been aimed at ' . implode(' or ', array_values($unsearched)) . ' for this subject yet, so guidance for an association governed by it rests on the other act\'s provision or on general guidance.'
                    : ($owed
                        ? 'A search of that act for this subject found no provision.'
                        : 'A search of that act for this subject found no provision, so guidance for an association governed by it rests on the other act\'s provision or on general guidance.'))
                . ($owed ? ' ' . implode(' ', $owedSentences) : ''),
            'repair' => $owed
                ? sourceIntegrityOwedRepair($owedSections, $owedParallels) . ($unsearched ? ' Then, if still needed, search this subject in the missing act: in the search setup, tick \'Also search each act with no source yet\' and check the cost in the preview.' : '')
                : ($unsearched
                    ? 'Search this subject in the missing act when you are ready to spend on it: in the search setup, tick \'Also search each act with no source yet\' and check the cost in the preview.'
                    : 'No action. Search again only if the act itself has been amended since then.'),
            'source_index' => -1,
            'acts' => array_values($missing),
        ];
    }

    return $findings;
}

/**
 * Which subjects have ever been searched against each act, whatever the outcome.
 *
 * Read from both places an act-qualified attempt leaves a trace: `topic_status.acts_searched`
 * (recorded for every outcome, including the ones that found nothing) and the `regime` on an
 * admitted source (recorded when the attempt succeeded). A search that returns nothing writes
 * only the first, which is exactly the case this has to see.
 *
 * @return array<string,array<string,bool>> act key => subject key => true
 */
function sourceIntegrityActSearchMap(array $rules): array
{
    $map = [];
    $note = static function (string $act, string $topicKey) use (&$map): void {
        if ($act === '' || $topicKey === '') return;
        $map[$act][$topicKey] = true;
    };

    foreach ((array)($rules['topic_status'] ?? []) as $topicKey => $entry) {
        if (!is_array($entry)) continue;
        foreach ((array)($entry['acts_searched'] ?? []) as $act) {
            $note(trim((string)$act), normalizeSourceTopicKey((string)$topicKey));
        }
    }

    foreach ((array)($rules['sources'] ?? []) as $source) {
        if (!is_array($source)) continue;
        foreach ((array)($source['topic_discovery'] ?? []) as $topicKey => $entry) {
            if (!is_array($entry)) continue;
            $note(trim((string)($entry['regime'] ?? '')), normalizeSourceTopicKey((string)$topicKey));
        }
    }

    return $map;
}

/**
 * Groups sourceIntegrityFindings() the same way the Sources tab presents them: findings
 * currently blocked on acts confirmation that a real search already exhausted are moved into
 * a "not actionable right now" bucket and excluded from $counts, exactly like the deferred
 * bucket the operator sees. Every caller that needs a health verdict for a jurisdiction —
 * the Sources tab's own check and the Review table's Health pill (sourceHealthSummary()) —
 * must call this rather than re-tallying sourceIntegrityFindings() itself, or the two will
 * disagree the moment a jurisdiction has an acts-confirmation dead end (confirmed on us/al:
 * the pill counted 3 "review" findings the Sources tab correctly excluded as not actionable).
 *
 * @return array{
 *   counts: array{blocking:int,review:int,info:int},
 *   total: int,
 *   acts_confirmed: bool,
 *   acts_last_search: ?string,
 *   groups: array<int,array>,
 *   deferred_groups: array<int,array>,
 * }
 */
function sourceIntegrityGroupedReport(string $jKey, string $layer = 'system'): array
{
    $findings = sourceIntegrityFindings($jKey, $layer);

    // Repair searches one act at a time using the recorded act names, which is only
    // allowed once those names have been confirmed. Offering the button anyway would
    // promise an action that refuses every time it is pressed.
    $canRepair = !empty(loadRegimeRegistry()[$jKey]['verified']);

    // A finding blocked on acts confirmation is only a live "problem" while confirming
    // the acts is itself a real next step. Once a real search has already been tried
    // and failed, repeating that instruction is asking the operator to fix a stuck
    // finding using a step already proven not to work - noise, not a problem report.
    // Such findings are moved out of the counted, headline "problems" list below into
    // a separate, quieter bucket that still shows the citation but does not claim
    // urgency the app cannot back up.
    $actsExhausted = !$canRepair && !empty(loadRegimeRegistry()[$jKey]['bootstrap']['generated_on'] ?? '')
        && !regimeEvidenceSearchOwed((array)(loadRegimeRegistry()[$jKey] ?? []));

    // Settling which act a source belongs to needs a search aimed at one act, and a state whose
    // acts cannot be searched one at a time would only repeat the search that left it unsettled.
    $actsSearchableSeparately = count(discoveryRegimePasses($jKey)) > 1;

    // Grouped by problem so the operator reads one explanation rather than the same
    // sentence repeated once per affected source.
    $groups = [];
    $deferredGroups = [];
    // 'changed' is deliberately not folded in with the defect tallies: an upstream amendment
    // is the watch succeeding, not a fault in anything stored, and counting it as a problem
    // taught the operator that a working alarm means something is wrong.
    $counts = ['blocking' => 0, 'review' => 0, 'changed' => 0, 'info' => 0];
    foreach ($findings as $f) {
        $code = (string)$f['code'];
        // Only findings a search could actually repair get the confirm-acts
        // instruction. Applying it to the rest told the operator to go and confirm
        // the acts in order to fix something confirming the acts would not fix.
        $blockedOnActs = !$canRepair && in_array($code, sourceIntegrityRepairableCodes(), true);
        $unsearchableAct = $canRepair && $code === 'act_not_recorded' && !$actsSearchableSeparately;
        $deferred = ($blockedOnActs && $actsExhausted) || $unsearchableAct;

        if ($deferred) {
            if (!isset($deferredGroups[$code])) {
                $deferredGroups[$code] = [
                    'code' => $code,
                    'severity' => (string)$f['severity'],
                    'label' => sourceIntegritySeverityLabel((string)$f['severity']),
                    'detail' => (string)$f['detail'],
                    'repair' => $unsearchableAct
                        ? 'This state\'s acts cannot yet be searched one at a time, because at least one has no search instructions recorded, so searching again would not settle which act this source belongs to. There is currently no automated next step for this finding.'
                        : 'This state\'s governing acts could not be confirmed, even after searching official sources. There is currently no automated next step for this finding.',
                    'repairable' => false,
                    'topics' => [],
                    'count' => 0,
                    'source_indexes' => [],
                    'examples' => [],
                ];
            }
            $bucket = &$deferredGroups[$code];
        } else {
            if (!isset($groups[$code])) {
                $groups[$code] = [
                    'code' => $code,
                    'severity' => (string)$f['severity'],
                    'label' => sourceIntegritySeverityLabel((string)$f['severity']),
                    'detail' => (string)$f['detail'],
                    'repair' => $blockedOnActs
                        ? 'Confirm this state\'s governing acts first, using the button above. Until then a fresh search cannot tell the acts apart.'
                        : (string)$f['repair'],
                    'repairable' => $canRepair && in_array($code, sourceIntegrityRepairableCodes(), true),
                    'topics' => [],
                    'count' => 0,
                    'source_indexes' => [],
                    'examples' => [],
                ];
            }
            $bucket = &$groups[$code];
        }

        foreach (array_filter(array_map('trim', explode(',', (string)$f['topic_key']))) as $t) {
            if (!in_array($t, $bucket['topics'], true)) $bucket['topics'][] = $t;
        }
        $bucket['count']++;

        // One source covering several subjects produces one finding EACH, so the raw count
        // answers "how many findings", not "how many sources" - the UI said "9 source(s)"
        // for 8. Tracked separately rather than derived, because a state-level finding has no
        // source at all and must not be counted as one.
        $sourceIndex = (int)($f['source_index'] ?? -1);
        if ($sourceIndex >= 0 && !in_array($sourceIndex, $bucket['source_indexes'], true)) {
            $bucket['source_indexes'][] = $sourceIndex;
        }

        // Deduplicated by source for the same reason: listing one citation twice looks like a
        // duplicate record, and it spends a limited example slot saying nothing new.
        $alreadyShown = $sourceIndex >= 0 && array_filter(
            $bucket['examples'],
            static fn($e): bool => (int)($e['source_index'] ?? -1) === $sourceIndex
        );
        if (!$alreadyShown && count($bucket['examples']) < 5) {
            $example = (string)($f['citation'] !== '' ? $f['citation'] : ($f['url'] !== '' ? $f['url'] : $f['topic_key']));
            if (!empty($f['acts'])) $example .= $example === '' ? implode(' and ', (array)$f['acts']) : '  (' . implode(' and ', (array)$f['acts']) . ')';
            $bucket['examples'][] = [
                'text' => $example,
                'source_index' => (int)($f['source_index'] ?? -1),
            ];
        }
        // Deferred findings do not count toward the headline severity tally - they
        // are not being presented as something needing attention right now.
        if (!$deferred) $counts[(string)$f['severity']] = ($counts[(string)$f['severity']] ?? 0) + 1;
        unset($bucket);
    }

    // source_count is what the panel shows as "N source(s)"; count stays the finding total.
    $withSourceCount = static function (array $bucket): array {
        $bucket['source_count'] = count($bucket['source_indexes'] ?? []);
        unset($bucket['source_indexes']);
        return $bucket;
    };

    return [
        'counts' => $counts,
        'total' => count($findings),
        'acts_confirmed' => $canRepair,
        // Without this, an operator can see "search official sources" as a fresh,
        // untried option immediately after that exact search already ran and failed -
        // measured on us/al, where a search from earlier the same day is still on
        // record but the panel gave no sign of it.
        'acts_last_search' => ($canRepair || !$actsExhausted) ? null : (string)(loadRegimeRegistry()[$jKey]['bootstrap']['generated_on'] ?? ''),
        'groups' => array_values(array_map($withSourceCount, $groups)),
        'deferred_groups' => array_values(array_map($withSourceCount, $deferredGroups)),
        'split_candidates' => sourceSplitCandidates($jKey, $layer),
        'readable_copies_owed' => (static function () use ($jKey, $layer): int {
            require_once __DIR__ . '/source_mirror.php';
            return readableCopyOwed($jKey, $layer);
        })(),
        'auto_repair_topics' => $canRepair ? sourceIntegrityAutoRepairTopics($jKey, $layer, $findings) : [],
        'search_blocker' => sourceIntegritySearchBlocker($jKey, $layer, $counts, $canRepair),
    ];
}

/**
 * Why an automatic search for missing sources should wait, or '' if the sources are settled.
 * Searching first wastes money: new sources can need narrowing, and a parallel-act state searched
 * before its acts are confirmed silently gets one act's law presented as the state's answer.
 */
function sourceIntegritySearchBlocker(string $jKey, string $layer, array $counts, bool $actsConfirmed): string
{
    if ((int)($counts['blocking'] ?? 0) + (int)($counts['review'] ?? 0) > 0) return 'some saved sources still need a look';
    if (sourceSplitCandidates($jKey, $layer)) return 'some saved sources still need splitting or narrowing';
    if (!empty(sourceDuplicateConsolidationPlan($jKey, $layer)['duplicate_groups'])) return 'some saved sources are duplicates still to merge';
    $entry = loadRegimeRegistry()[$jKey] ?? null;
    if (!is_array($entry)) return 'this state\'s governing acts are not recorded yet';
    if (!$actsConfirmed && count(declaredRegimes($jKey)) > 1) return 'this state has more than one governing act and they are not confirmed yet';
    return '';
}

/** Operator-facing wording for each severity. */
function sourceIntegritySeverityLabel(string $severity): string
{
    return match ($severity) {
        'blocking' => 'Do not rely on this yet',
        'changed' => 'Cited text changed - check your guidance',
        'review' => 'Someone should look at this',
        default => 'For information',
    };
}

/** Defects a fresh search can fix. The rest need a person, and saying so is the honest answer. */
function sourceIntegrityRepairableCodes(): array
{
    return ['uncodified_url', 'insecure_url', 'act_not_recorded', 'citation_unmatched', 'cited_section_not_in_code'];
}

/**
 * Screening verdicts that mean the page was read and does not show the cited section (it is gone from the page, only its
 * heading or a contents line is there, the page only cites it, or it is repealed). Unlike an outage or a site refusing
 * automated access, these are evidence about the link, so the source is repaired or set aside without a person.
 */
function sourceIntegrityPageLacksSectionStatuses(): array
{
    return ['section_missing', 'heading_only', 'contents_listing', 'citation_list', 'repealed'];
}

/** Marks the subject's flagged sources as repair-searched, so an automatic repair never buys it twice. */
function sourceIntegrityNoteRepairSearched(string $jKey, string $layer, string $topicKey): void
{
    $indexes = [];
    foreach (sourceIntegrityFindings($jKey, $layer) as $f) {
        if ((int)$f['source_index'] < 0 || !in_array((string)$f['code'], sourceIntegrityRepairableCodes(), true)) continue;
        if (in_array($topicKey, array_filter(array_map('trim', explode(',', (string)$f['topic_key']))), true)) $indexes[(int)$f['source_index']] = true;
    }
    if (!$indexes) return;
    $rules = loadRulesJson($jKey, $layer);
    foreach (array_keys($indexes) as $i) {
        if (!is_array($rules['sources'][$i] ?? null)) continue;
        $checked = (array)($rules['sources'][$i]['repair_checked'] ?? []);
        $checked['searched'][$topicKey] = date('c');
        $rules['sources'][$i]['repair_checked'] = $checked;
    }
    saveRulesJson($jKey, $layer, $rules);
}

/**
 * Subjects with a repairable finding on a source never repair-searched for that subject: what an
 * automatic repair may spend on. Anything already searched is left to a person's Repair button.
 */
function sourceIntegrityAutoRepairTopics(string $jKey, string $layer, ?array $findings = null): array
{
    $sources = (array)(loadRulesJson($jKey, $layer)['sources'] ?? []);
    $topics = [];
    foreach ($findings ?? sourceIntegrityFindings($jKey, $layer) as $f) {
        $i = (int)($f['source_index'] ?? -1);
        if ($i < 0 || !in_array((string)$f['code'], sourceIntegrityRepairableCodes(), true)) continue;
        $searched = (array)($sources[$i]['repair_checked']['searched'] ?? []);
        foreach (array_filter(array_map('trim', explode(',', (string)$f['topic_key']))) as $t) {
            if (!isset($searched[$t])) $topics[$t] = true;
        }
    }
    return array_keys($topics);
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
    return ['url_is_contents_page', 'alternate_link_failed'];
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
    return ['uncodified_url', 'insecure_url', 'citation_unmatched', 'cited_section_not_in_code'];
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
    $searchErrors = [];
    $searched = false;
    foreach (discoveryRegimePasses($jKey) as $regime) {
        $found = discoverSourceForTopic($client, $jurisdiction, $topic, $jKey, $layer, loadRulesJson($jKey, $layer), $regime);
        if ((string)($found['status'] ?? '') === 'admitted') {
            $added[] = trim((string)($found['citation'] ?? ''));
        }
        if ((string)($found['status'] ?? '') === 'blocked') {
            $searchErrors[] = trim(implode(' ', (array)($found['reasons'] ?? []))) ?: (string)($found['reason_code'] ?? 'unknown');
        } else {
            $searched = true;
        }
    }

    // A search that never ran has confirmed nothing. Treating it as "searched, found nothing"
    // rejected three us/ak sources on 2026-09-24 when every call failed in about a second.
    if (!$added && !$searched) {
        return [
            'repaired' => false,
            'added' => [],
            'rejected' => [],
            'detail' => 'The search could not run (' . mb_strimwidth(implode('; ', array_unique($searchErrors)), 0, 200, '...') . '), so nothing was changed.',
        ];
    }
    sourceIntegrityNoteRepairSearched($jKey, $layer, $topicKey);

    if (!$added) {
        // Outside the recorded acts is not proof of wrong law: on 2026-10-01 every such rejection examined
        // (Indiana, Maryland, Illinois, nonprofit law in 13 states) was a gap in the acts, so those are kept.
        $kept = sourceIntegrityNoteOutsideActs($jKey, $layer, $topicKey);
        $rejected = sourceIntegrityRejectUnrepairable($jKey, $layer, $topicKey, '', array_values(array_diff(sourceIntegrityCitationLevelCodes(), ['citation_unmatched'])));
        return [
            'repaired' => false,
            'added' => [],
            'rejected' => $rejected,
            'detail' => ($rejected
                ? 'No replacement could be confirmed on an official page, so ' . count($rejected) . ' source(s) whose citation could not be validated were rejected. They stay on file, marked Rejected, and can be restored; general guidance is used for their subjects meanwhile.'
                : 'No replacement could be confirmed on an official page, so the current source has been left in place.')
                . ($kept ? ' ' . $kept . ' source(s) citing law outside this state\'s recorded acts were kept: that usually means an act is not recorded yet, not that the source is wrong.' : ''),
        ];
    }

    // A replacement only counts if it does not carry the same fault. Virginia's resale repair kept
    // finding Resale Disclosure Act sections - sound law, but outside the acts on record - so each
    // "repair" added another flagged source and the original stayed flagged: a loop (2026-09-26).
    $stillFlagged = [];
    foreach (sourceIntegrityFindings($jKey, $layer) as $f) {
        if (!in_array((string)$f['code'], sourceIntegrityCitationLevelCodes(), true)) continue;
        if (!in_array($topicKey, array_filter(array_map('trim', explode(',', (string)$f['topic_key']))), true)) continue;
        $stillFlagged[(int)$f['source_index']] = trim((string)$f['citation']);
    }
    // A found citation that names the same section as a flagged source was merged back into it under its old
    // wording, so it carries the same fault and is no replacement (Rhode Island § 7-6-26.1 rejected itself).
    $flaggedSections = array_filter(array_map(static fn(string $c): string => sourceExtractPrimarySectionToken($c), $stillFlagged));
    $sound = array_values(array_filter($added, static function (string $c) use ($stillFlagged, $flaggedSections): bool {
        if (in_array($c, $stillFlagged, true)) return false;
        $section = sourceExtractPrimarySectionToken($c);
        return $section === '' || !in_array($section, $flaggedSections, true);
    }));

    if ($sound) {
        $replaced = sourceIntegrityRejectUnrepairable(
            $jKey,
            $layer,
            $topicKey,
            'It was replaced by a source confirmed on an official page: ' . implode('; ', $sound) . '.'
        );
        return [
            'repaired' => true,
            'added' => $sound,
            'rejected' => [],
            'detail' => 'Confirmed ' . count($sound) . ' replacement source(s).' . ($replaced ? ' The source(s) they replace were set aside and can be restored.' : ''),
        ];
    }

    // Every replacement shares the fault: the acts on record are the likelier gap, so nothing is
    // rejected and the finding is settled as information rather than offered for repair again.
    $rules = loadRulesJson($jKey, $layer);
    foreach (array_keys($stillFlagged) as $idx) {
        if (!isset($rules['sources'][$idx])) continue;
        $rules['sources'][$idx]['repair_checked'] = ['at' => date('c'), 'outcome' => 'replacements_share_defect', 'found' => $added];
    }
    saveRulesJson($jKey, $layer, $rules);

    return [
        'repaired' => false,
        'added' => [],
        'rejected' => [],
        'detail' => 'The search found only more law outside this state\'s recorded acts (' . implode('; ', $added) . '). That usually means an act that applies here is not recorded yet, not that the source is wrong, so nothing was rejected and this is no longer offered for repair.',
    ];
}

/**
 * Marks a subject's sources that fall outside every recorded act as searched with nothing found,
 * so they stay in use, are reported as information, and are not offered for repair again.
 * Returns how many were marked.
 */
function sourceIntegrityNoteOutsideActs(string $jKey, string $layer, string $topicKey): int
{
    $indexes = [];
    foreach (sourceIntegrityFindings($jKey, $layer) as $f) {
        if ((string)$f['code'] !== 'citation_unmatched') continue;
        if (!in_array($topicKey, array_filter(array_map('trim', explode(',', (string)$f['topic_key']))), true)) continue;
        $indexes[(int)$f['source_index']] = true;
    }
    if (!$indexes) return 0;
    $rules = loadRulesJson($jKey, $layer);
    foreach (array_keys($indexes) as $idx) {
        if (isset($rules['sources'][$idx])) $rules['sources'][$idx]['repair_checked'] = ['at' => date('c'), 'outcome' => 'no_replacement_found'];
    }
    if (!saveRulesJson($jKey, $layer, $rules)) return 0;
    return count($indexes);
}

/**
 * Rejects sources whose own citation could not be validated, after a repair search has
 * genuinely been tried and found nothing. Soft rejection only: this sets the same
 * admission_status the reviewer's own "Reject this entire source" button sets, so the record,
 * its badge and its one-click restore all behave exactly as a hand-rejected source does.
 *
 * @return array<int,array{index:int,citation:string,code:string}>
 */
function sourceIntegrityRejectUnrepairable(string $jKey, string $layer, string $topicKey, string $replacedBy = '', ?array $codes = null): array
{
    $codes ??= sourceIntegrityCitationLevelCodes();
    $condemning = [];
    foreach (sourceIntegrityFindings($jKey, $layer) as $f) {
        if (!in_array((string)$f['code'], $codes, true)) continue;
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
            . ($replacedBy !== '' ? ' ' . $replacedBy : ' A replacement search was run for this subject and confirmed nothing, so the source was rejected rather than left standing as authority.');
        $sources[$sourceIndex]['admission_rejected_at'] = date('c');
        $sources[$sourceIndex]['admission_rejected_by'] = 'auto_repair';
        $sources[$sourceIndex]['admission_rejected_code'] = (string)$f['code'];
        $sources[$sourceIndex]['admission_replaced'] = $replacedBy !== '';
        $rejected[] = [
            'index' => $sourceIndex,
            'citation' => (string)($sources[$sourceIndex]['citation'] ?? ''),
            'code' => (string)$f['code'],
        ];
    }
    if (!$rejected) return [];

    $rules['sources'] = $sources;
    if (!saveRulesJson($jKey, $layer, $rules)) return [];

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
        if (!saveRulesJson($jKey, $layer, $rules)) {
            return ['fixed' => [], 'unfixable' => $unfixable];
        }
    }

    return ['fixed' => $fixed, 'unfixable' => $unfixable];
}

/**
 * Replaces a working source's failing extra pages with the official page of each section it
 * cites. Chapter indexes stored beside a section link (all nine us/nc sources, 2026-09-24)
 * screen as citation lists, so they carried no law for the sections they stood in for.
 * Applied only when every cited section gets a page, so no section loses its only address.
 *
 * @return array{fixed:array<int,array{index:int,citation:string,url:string}>,unfixable:int}
 */
function sourceIntegrityRebuildFailedAlternateLinks(string $jKey, string $layer): array
{
    $base = $layer === 'system' ? systemBase() : authorBase();
    if ($base === '') return ['fixed' => [], 'unfixable' => 0];
    $path = $base . '/jurisdictions/' . $jKey . '/rules.json';

    $rules = loadRulesJson($jKey, $layer);
    $sources = is_array($rules['sources'] ?? null) ? $rules['sources'] : [];

    $fixed = [];
    $unfixable = 0;

    foreach ($sources as $i => $source) {
        if (!is_array($source) || (string)($source['admission_status'] ?? '') === 'rejected') continue;
        if ((string)($source['link_status'] ?? '') !== 'ok') continue;

        $perUrl = is_array($source['link_url_status'] ?? null) ? $source['link_url_status'] : [];
        $urls = array_values(array_filter(array_map('trim', explode('|', (string)($source['url'] ?? '')))));
        $failing = array_values(array_filter($urls, static function (string $u) use ($perUrl): bool {
            $status = trim((string)($perUrl[$u]['status'] ?? ''));
            return $status !== '' && $status !== 'ok';
        }));
        if (!$failing) continue;

        $citation = trim((string)($source['citation'] ?? ''));
        $tokens = extractCitedSectionTokens($citation);
        $built = [];
        foreach ($tokens as $token) {
            $url = sourceOfficialUrlForSection($jKey, $citation, (string)$token);
            if ($url !== '') $built[] = $url;
        }
        if (!$tokens || count($built) !== count($tokens)) {
            $unfixable++;
            continue;
        }

        $kept = array_values(array_diff($urls, $failing));
        $merged = array_values(array_unique(array_merge($kept, $built)));
        foreach ($failing as $url) unset($perUrl[$url]);

        $sources[$i]['url'] = implode('|', $merged);
        $sources[$i]['link_url_status'] = $perUrl;
        $fixed[] = ['index' => $i, 'citation' => $citation, 'url' => $sources[$i]['url']];
    }

    if ($fixed) {
        $rules['sources'] = $sources;
        if (!saveRulesJson($jKey, $layer, $rules)) {
            return ['fixed' => [], 'unfixable' => $unfixable];
        }
    }

    return ['fixed' => $fixed, 'unfixable' => $unfixable];
}

/**
 * How settled a jurisdiction's sources are, for the Review Status table and the command-line
 * survey (source_readiness_survey.php), so both report the same figures. Read-only and free.
 * "searches" uses the same skip rules as the search and its preview, with neither option ticked.
 *
 * @return array{to_split:int,duplicates:int,to_tidy:int,actions:int,acts_confirmed:?bool,uncovered:int,searches:int,last_check:string,healthy:?bool}
 */
function sourceReadinessSummary(string $jKey, string $layer = 'system'): array
{
    $rules = loadRulesJson($jKey, $layer);
    $toSplit = count(sourceSplitCandidates($jKey, $layer));
    $duplicates = 0;
    foreach ((array)(sourceDuplicateConsolidationPlan($jKey, $layer)['duplicate_groups'] ?? []) as $group) {
        $duplicates += max(0, count((array)($group['records'] ?? $group['indices'] ?? [])) - 1);
    }
    $actions = 0;
    $findings = sourceIntegrityFindings($jKey, $layer);
    $autoDisputes = 0;
    $billsToSetAside = 0;
    foreach ($findings as $f) {
        if (in_array((string)$f['code'], ['bill_only_source', 'page_lacks_section'], true)) {
            $billsToSetAside++;
            continue;
        }
        if (in_array((string)$f['severity'], ['blocking', 'review'], true)) $actions++;
        if ((string)$f['code'] === 'ai_disputes_page_autofix') $autoDisputes++;
        if ((string)$f['code'] === 'alternate_link_autofix') $autoDisputes++;
    }
    $repairTopics = sourceIntegrityAutoRepairTopics($jKey, $layer, $findings);

    $topics = array_column(sourceDiscoveryTopicDefinitions([]), 'topic_key');
    $covered = [];
    foreach ((array)($rules['sources'] ?? []) as $s) {
        if (!is_array($s) || (string)($s['admission_status'] ?? '') === 'rejected') continue;
        foreach ((array)($s['topic_keys'] ?? []) as $t) $covered[normalizeSourceTopicKey((string)$t)] = true;
    }
    $searches = 0;
    $searchesFill = 0;
    $passes = discoveryRegimePasses($jKey);
    foreach ($topics as $topicKey) {
        $reliable = !empty(sourceDiscoveryExistingRegistration($jKey, $layer, $topicKey)['registered_reliable']);
        foreach ($passes as $regime) {
            $regimeKey = (string)($regime['key'] ?? '');
            if ($reliable && sourceDiscoveryTopicHasActSource($jKey, $layer, $topicKey, $regimeKey)) continue;
            if (sourceDiscoverySettledAnswer($jKey, $layer, $topicKey, $regimeKey) !== null) continue;
            if ($reliable) $searchesFill++;
            else $searches++;
        }
    }

    $registry = loadRegimeRegistry()[$jKey] ?? null;
    $last = (array)($rules['integrity_last_check'] ?? []);
    $lastAny = jurisdictionLastHealthCheckAt($jKey, $layer, $rules);

    $activeSources = count(array_filter((array)($rules['sources'] ?? []), static fn($s): bool => is_array($s) && (string)($s['admission_status'] ?? '') !== 'rejected'));
    $actsConfirmed = is_array($registry) ? !empty($registry['verified']) : null;
    // Same test as the report's: the acts search already ran and nothing is left for it to try.
    $actsExhausted = $actsConfirmed !== true && is_array($registry) && !empty($registry['bootstrap']['generated_on'] ?? '')
        && !regimeEvidenceSearchOwed($registry);
    $pendingReview = [];
    foreach ((array)($rules['topic_status'] ?? []) as $topicKey => $entry) {
        if (!is_array($entry) || (string)($entry['status'] ?? '') !== 'needs_review') continue;
        if (!empty(sourceDiscoveryExistingRegistration($jKey, $layer, (string)$topicKey)['registered_reliable'])) continue;
        $pendingReview[] = (string)$topicKey;
    }
    $rawCounts = ['blocking' => $actions, 'review' => 0];

    // A detected change the check has not compared yet is its own work; one it compared and
    // could not dismiss is a person's, since only they can say the guidance still holds.
    $changesToCompare = 0;
    $changesToConfirm = 0;
    $compareFailed = 0;
    foreach ((array)($rules['sources'] ?? []) as $s) {
        if (!is_array($s) || (string)($s['admission_status'] ?? '') === 'rejected') continue;
        foreach ((array)($s['topic_discovery'] ?? []) as $entry) {
            $change = (array)($entry['verification']['change'] ?? []);
            if (!$change) continue;
            if (sourceChangeReviewIsCurrent($change)) {
                $changesToConfirm++;
            } else {
                $changesToCompare++;
                if (!empty($change['ai_review_failed_at'])) $compareFailed++;
            }
        }
    }

    // In the order the work has to happen; a step waits while an earlier one can still change its answer.
    $steps = [];
    // A site whose reading broke comes first: its sources hold their last good results until it is repaired, so
    // nothing built on them should move (reader_doctor.php).
    foreach (readerIncidentsOpen($jKey, $layer) as $incident) {
        $state = (string)($incident['status'] ?? '');
        if (!empty($incident['advisory'])) {
            // Tells a person something; holds nothing, so it never stands in the way of drafting (optional).
            $steps[] = [
                'key' => 'reader',
                'text' => (string)($incident['title'] ?? 'Look at a site problem'),
                'why' => (string)($incident['explanation'] ?? '') . ' ' . (string)($incident['suggestion'] ?? ''),
                'needs_person' => true,
                'optional' => true,
                'incident' => (string)$incident['id'],
            ];
            continue;
        }
        $steps[] = [
            'key' => 'reader',
            'text' => $state === 'rule_proven' ? 'Approve a reading repair for ' . $incident['host'] : 'Look at a reading problem on ' . $incident['host'],
            'why' => (string)($incident['counts']['flipped'] ?? 0) . ' sources on ' . $incident['host'] . ' stopped reading at once, which points to how the site is read rather than to the law. Their last good results are kept meanwhile. ' . ($state === 'rule_proven' ? 'A repair was proved on live pages and waits for your approval.' : 'Open Reader problems for the diagnosis.'),
            'needs_person' => in_array($state, ['rule_proven', 'developer_report', 'needs_person'], true),
            'optional' => false,
            'incident' => (string)$incident['id'],
        ];
    }
    $checkWhy = [];
    // Repairs search one act at a time, so they wait for confirmed acts; offering them earlier looped forever.
    $repairTopics = $actsConfirmed === true ? $repairTopics : [];
    $lastRatify = is_array($registry) ? (array)($registry['ratify_last'] ?? []) : [];
    if ($activeSources && $lastAny === '') $checkWhy[] = 'the saved sources have never been checked';
    // Same count the Health column reports, so the two never disagree about whether work remains.
    $unscreenedIndexes = array_keys(array_filter((array)($rules['sources'] ?? []), static fn($s): bool => is_array($s)
        && (string)($s['admission_status'] ?? '') !== 'rejected'
        && trim((string)($s['url'] ?? '')) !== ''
        && trim((string)($s['link_status'] ?? '')) === ''));
    $unscreened = count($unscreenedIndexes);
    if ($toSplit) $checkWhy[] = $toSplit . ' source(s) to split or narrow';
    if ($duplicates) $checkWhy[] = $duplicates . ' duplicate(s) to merge';
    if ($repairTopics) $checkWhy[] = count($repairTopics) . ' flagged subject(s) to repair';
    if ($autoDisputes) $checkWhy[] = $autoDisputes . ' link(s) that do not show the law\'s text, to replace or remove';
    if ($billsToSetAside) $checkWhy[] = $billsToSetAside . ' source(s) whose page is a bill or does not show the cited section, to set aside';
    require_once __DIR__ . '/source_mirror.php';
    $copiesOwed = readableCopyOwed($jKey, $layer);
    if ($copiesOwed) $checkWhy[] = $copiesOwed . ' source(s) whose own pages the app cannot read, to give a readable copy';
    if ($changesToCompare) $checkWhy[] = $changesToCompare . ' changed section(s) to compare with the text on file' . ($compareFailed ? ' (the last comparison could not run, so the next check tries it again)' : '');
    if ($actsConfirmed !== true && !$actsExhausted) $checkWhy[] = 'the governing acts are not confirmed yet';
    if ($actsConfirmed !== true && $actsExhausted && !empty($lastRatify['transient'])) {
        $checkWhy[] = 'a page holding the proof of this state\'s acts did not respond last time, so the free re-read should be tried again';
    }
    $autoWork = (bool)$checkWhy;
    // When the governing acts are all the check has to do, say so: 'Run Check Source Health' reads as a
    // generic re-run of something that may already have run, and hides what is actually owed.
    $actsOnly = $autoWork && $actsConfirmed !== true && !$toSplit && !$duplicates && !$repairTopics && !$changesToCompare && !$autoDisputes && !$billsToSetAside && !$copiesOwed
        && !($activeSources && $lastAny === '');
    // Pages never screened need only those pages read, not the whole library: the full check is
    // offered only when it has other work, and then screens them along the way.
    if ($unscreened && $lastAny !== '') {
        if ($autoWork) {
            $checkWhy[] = $unscreened . ' source page(s) never screened';
        } else {
            $steps[] = ['key' => 'screen', 'text' => 'Screen ' . $unscreened . ' unscreened source page(s)', 'why' => 'Quick: only these pages are read. Free, except that a source read for the first time by the AI excerpt reader costs about 2 cents, once. This runs by itself when the table loads.', 'needs_person' => false, 'optional' => false, 'indexes' => array_values(array_map('intval', $unscreenedIndexes))];
        }
    }
    if ($autoWork) {
        $steps[] = ['key' => 'check', 'text' => $actsOnly ? 'Confirm this state\'s governing acts' : 'Run \'Check Source Health\'', 'why' => ucfirst(implode('; ', $checkWhy)) . '. The check does these steps on its own.', 'needs_person' => false, 'optional' => false];
    } else {
        // First: confirming the acts can clear findings and unblocks the repairs for them.
        if ($actsConfirmed !== true && $actsExhausted && is_array($registry)) {
            $steps[] = ['key' => 'acts', 'text' => 'Review this state\'s governing acts', 'why' => 'The automatic search could not confirm them, so a person decides: confirm them, or remove any that do not apply. Per-act searches and repairs wait until then.', 'needs_person' => true, 'optional' => false];
        }
        if ($actions) {
            $steps[] = ['key' => 'look', 'text' => 'Look at ' . $actions . ' finding(s) in the check report', 'why' => 'The check found problems it cannot fix on its own.', 'needs_person' => true, 'optional' => false];
        }
        if ($changesToConfirm) {
            $steps[] = ['key' => 'look', 'text' => 'Review ' . $changesToConfirm . ' change(s) in cited text', 'why' => 'The recorded wording of a cited section changed. The report says what differs and whether it looks like an amendment; compare both readings with \'Show me\', check the guidance still holds, then click \'Accept new text\'.', 'needs_person' => true, 'optional' => false];
        }
        $blocker = sourceIntegritySearchBlocker($jKey, $layer, $rawCounts, $actsConfirmed === true);
        if ($blocker === '' && $searches) {
            $steps[] = ['key' => 'search', 'text' => 'Search for missing sources (about ' . $searches . ' search' . ($searches === 1 ? '' : 'es') . ')', 'why' => 'Some subjects have no source of this state\'s own yet. Paid: the preview shows the cost before anything is spent.', 'needs_person' => false, 'optional' => false];
        }
        if ($blocker === '' && $searchesFill) {
            $steps[] = ['key' => 'search_fill', 'text' => 'Optional: search each act with no source yet (about ' . $searchesFill . ' search' . ($searchesFill === 1 ? '' : 'es') . ')', 'why' => 'Some subjects have a source from one act but none from another. Tick \'Also search each act with no source yet\' in the search setup.', 'needs_person' => false, 'optional' => true];
        }
    }
    if ($pendingReview) {
        $steps[] = ['key' => 'review', 'text' => 'Review ' . count($pendingReview) . ' proposed source(s)', 'why' => 'A search found possible sources a person must approve or reject: ' . implode(', ', array_slice($pendingReview, 0, 6)) . (count($pendingReview) > 6 ? ', ...' : '') . '.', 'needs_person' => true, 'optional' => false, 'topics' => $pendingReview];
    }

    return [
        'source_count' => $activeSources,
        'next_steps' => $steps,
        'to_split' => $toSplit,
        'duplicates' => $duplicates,
        'to_tidy' => $toSplit + $duplicates,
        'actions' => $actions,
        'acts_confirmed' => is_array($registry) ? !empty($registry['verified']) : null,
        'uncovered' => count(array_diff($topics, array_keys($covered))),
        'searches' => $searches,
        // Extra searches "Also search each act with no source yet" adds, as in the search preview.
        'searches_fill' => $searchesFill,
        // Upper bound: the free link rebuild and splitting run first and can clear some of these.
        'repair_searches' => $actsConfirmed === true ? count($repairTopics) * max(1, count($passes)) : 0,
        'last_check' => $lastAny !== '' ? $lastAny : (string)($last['checked_at'] ?? ''),
        'healthy' => isset($last['healthy']) ? (bool)$last['healthy'] : null,
        // Sources whose page the AI excerpt reader has not yet read (a one-time small AI check each, ai_excerpt.php).
        'ai_reads_owed' => array_sum(array_map(static fn($s): int => is_array($s) ? aiExcerptReadsOwed($s) : 0, (array)($rules['sources'] ?? []))),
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
$totals = ['blocking' => 0, 'review' => 0, 'changed' => 0, 'info' => 0];

foreach ($keys as $jKey) {
    $findings = sourceIntegrityFindings((string)$jKey);
    if ($severityFilter !== '') {
        $findings = array_values(array_filter($findings, static fn($f) => $f['severity'] === $severityFilter));
    }
    foreach ($findings as $f) {
        $totals[$f['severity']] = ($totals[$f['severity']] ?? 0) + 1;
    }

    $problems = count(array_filter($findings, static fn($f) => !in_array($f['severity'], ['info', 'changed'], true)));
    printf(
        "\n%s  %d issue(s)%s\n",
        (string)$jKey,
        $problems,
        count($findings) > $problems ? sprintf(', %d note(s)', count($findings) - $problems) : ''
    );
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
        // A finding with no source_index describes the jurisdiction, not a source record.
        $unit = (int)($first['source_index'] ?? -1) >= 0 ? 'source(s)' : 'finding(s)';
        printf("   %-28s %d %s — %s\n", $code, count($group), $unit, sourceIntegritySeverityLabel($first['severity']));
        printf("      %s\n", $first['detail']);
        printf("      What to do: %s\n", $first['repair']);
        foreach (array_slice($group, 0, 3) as $f) {
            $label = $f['citation'] !== '' ? $f['citation'] : ($f['url'] !== '' ? $f['url'] : $f['topic_key']);
            if (!empty($f['acts'])) $label .= $label === '' ? implode(' and ', $f['acts']) : '  (' . implode(' and ', $f['acts']) . ')';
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
printf("%d do not rely on yet, %d needing a look, %d change(s) in cited text to review, %d for information.\n", $totals['blocking'], $totals['review'], $totals['changed'], $totals['info']);
echo "Nothing was changed. Sources are never deleted automatically: an empty topic is silent,\n";
echo "while a flagged source is visible. Replace a source by searching again for its topic.\n";
