<?php

/**
 * Splits a source whose citation bundles several acts into one source per act.
 *
 * In a state with parallel acts, a search asked for "the" statute has nowhere to put the
 * alternatives, so it bundles them: Texas stored "Tex. Prop. Code § 82.109 (...); Tex. Bus.
 * Orgs. Code § 22.153 (...); see also Tex. Prop. Code ch. 209 (§§ 209.0056, ...)" as ONE source
 * for election/quorum, linked only to chapter 82. Screening passed because § 82.109 was on
 * that page; the other sections were never checked, and the chapter 209 clause was about
 * notice and ballots, not quorum. 114 of 319 sources estate-wide spanned acts on 2026-09-25.
 *
 * Each piece must stand on its own: its sections displayed on a page (the state's official
 * link first, the original's links second), and each subject kept only where the piece's own
 * text addresses it. New records are written before the original is retired, and the original
 * stays on file marked Rejected (admission_rejected_by = auto_split), restorable in one click.
 * Every attempt is recorded on the original (split_checked), so none is paid for twice.
 */

require_once __DIR__ . '/legal_maint.php';
require_once __DIR__ . '/regime_registry.php';
require_once __DIR__ . '/citation_regimes.php';

const SOURCE_SPLIT_VERSION = 1;

/**
 * A citation's pieces, one per act (declared act, overlay, or else chapter), each with the one-section citation written
 * for every section in it. Fewer than two pieces means not bundled, and returns none unless $allowSingle asks for the
 * single piece anyway.
 *
 * The sections are the ones screening reads (citationVerificationTokens()), so a chapter, an act's own number or a
 * chapter-scoped state's form is never taken for a section. Each section's own citation is the AI's rewrite in the
 * citation's style (aiCitationSectionCitations(), asked only when $ask) or else the code's "designation § section", and
 * one is kept only if it reads back as that section under the same chapter and act (sourceSplitCitationKeepsSection()).
 * A section with neither is listed in `unwritten`, still grouped so the source is known to need a split, and never
 * written.
 *
 * @return array<int,array{act:string,citation:string,sections:string[],section_citations:array<string,string>,unwritten:string[]}>
 */
function sourceSplitPieces(string $jKey, string $citation, bool $allowSingle = false, bool $ask = false): array
{
    $reviewed = array_map('strtolower', citationVerificationTokens($citation));
    if (!$reviewed) return [];
    $clean = citationStripNonSectionNumbers($citation);
    $groups = [];
    $designation = '';
    $proposals = null;

    foreach (preg_split('/\s*;\s*/', $clean) ?: [] as $clause) {
        $clause = trim((string)preg_replace('/^(?:see\s+also|see|and|also|cf\.)\s+/i', '', trim($clause)));
        // Michigan states a section twice, "MCL 559.206 (Sec. 106)": the second is the same section's number within its act, not another.
        $withoutActNumber = (string)preg_replace('/[\s,(]*\bSec(?:tion)?s?\.\s*\d+[A-Za-z]?\b\)?/i', '', $clause);
        if (citationParsedTokens($withoutActNumber)) $clause = $withoutActNumber;
        // Only sections the citation as a whole cites: an act's range or a section named in passing is not split out.
        $tokens = array_values(array_filter(citationParsedTokens($clause), static fn($t): bool => in_array(strtolower((string)$t), $reviewed, true)));
        if (!$tokens) continue;

        // The code name sits before the first section mark, chapter or number in the clause.
        $cut = strlen($clause);
        if (preg_match('/§|\bch(?:apter)?\.?\s*\d|\btit(?:le)?\.?\s*\d|\(/iu', $clause, $m, PREG_OFFSET_CAPTURE)) $cut = min($cut, (int)$m[0][1]);
        $firstAt = strpos($clause, (string)$tokens[0]);
        if ($firstAt !== false) $cut = min($cut, $firstAt);
        $lead = trim(substr($clause, 0, $cut), " ,.");
        if (str_contains($lead, ',')) $lead = trim((string)substr($lead, strrpos($lead, ',') + 1));
        if ($lead !== '' && preg_match('/[A-Za-z]{2,}/', $lead)) $designation = $lead;

        foreach ($tokens as $token) {
            $token = (string)$token;
            // "ch. 209" and "tit. 10A" name a whole chapter or title, not a section.
            if (preg_match('/\b(?:ch(?:apter)?|tit(?:le)?)\.?\s*' . preg_quote($token, '/') . '\b/i', $clause)) continue;
            $mini = trim($designation . ' § ' . $token);
            $one = sourceSplitCitationKeepsSection($jKey, $citation, $mini, $token) ? $mini : '';
            if ($one === '') {
                $proposals ??= array_change_key_case(aiCitationSectionCitations($citation, $ask), CASE_LOWER);
                $proposed = (string)($proposals[strtolower($token)] ?? '');
                if ($proposed !== '' && sourceSplitCitationKeepsSection($jKey, $citation, $proposed, $token, $ask)) $one = $proposed;
            }
            $acts = matchDeclaredRegimes($jKey, $one !== '' ? $one : $mini);
            $act = $acts[0] ?? ('chapter:' . citationRegimeKey($token, citationCodeName($one !== '' ? $one : $mini)));
            $groups[$act] ??= ['act' => $act, 'sections' => [], 'section_citations' => [], 'unwritten' => []];
            if (in_array($token, $groups[$act]['sections'], true)) continue;
            $groups[$act]['sections'][] = $token;
            if ($one !== '') $groups[$act]['section_citations'][$token] = $one;
            else $groups[$act]['unwritten'][] = $token;
        }
    }

    // A section the citation cites that no clause offered (Illinois "605/12": a bare small number is not read as a section
    // by the parser) is placed from the AI's own citation for it, or listed as unwritten.
    $placed = [];
    foreach ($groups as $group) foreach ($group['sections'] as $s) $placed[strtolower((string)$s)] = true;
    foreach (citationVerificationTokens($citation) as $token) {
        $token = (string)$token;
        if (isset($placed[strtolower($token)])) continue;
        $proposals ??= array_change_key_case(aiCitationSectionCitations($citation, $ask), CASE_LOWER);
        $proposed = (string)($proposals[strtolower($token)] ?? '');
        $one = $proposed !== '' && sourceSplitCitationKeepsSection($jKey, $citation, $proposed, $token, $ask) ? $proposed : '';
        $acts = matchDeclaredRegimes($jKey, $one !== '' ? $one : $citation);
        $act = $acts[0] ?? ('chapter:' . citationRegimeKey($token, citationCodeName($one !== '' ? $one : $citation)));
        $groups[$act] ??= ['act' => $act, 'sections' => [], 'section_citations' => [], 'unwritten' => []];
        $groups[$act]['sections'][] = $token;
        if ($one !== '') $groups[$act]['section_citations'][$token] = $one;
        else $groups[$act]['unwritten'][] = $token;
    }

    $pieces = [];
    foreach ($groups as $group) {
        $pieces[] = $group + ['citation' => implode('; ', $group['section_citations'] ?: $group['sections'])];
    }
    return (count($pieces) > 1 || ($allowSingle && $pieces)) ? $pieces : [];
}

/**
 * Whether a one-section citation written for a split reads back as exactly that section, under the chapter and act the
 * original cites it under. Screening, the AI excerpt reader and the official-page builders all read sections from the
 * citation, so a citation that reads back as anything else would be a record for a different provision.
 */
function sourceSplitCitationKeepsSection(string $jKey, string $original, string $one, string $section, bool $ask = false): bool
{
    $lower = static fn(array $a): array => array_map(static fn($v): string => strtolower(trim((string)$v)), $a);
    // The same reading screening will make of the new record: the parser's, reviewed by the AI where it has read it.
    if ($ask && !citationParsedTokens($one)) aiCitationTokensEnsure($one);
    if ($lower(citationVerificationTokens($one)) !== [strtolower($section)]) return false;

    foreach (citationChapterSections($original, $jKey) as $entry) {
        if (strtolower((string)$entry['token']) !== strtolower($section)) continue;
        $kept = false;
        foreach (citationChapterSections($one, $jKey) as $mine) {
            if (strtolower((string)$mine['token']) === strtolower($section) && strtolower((string)$mine['chapter']) === strtolower((string)$entry['chapter'])) $kept = true;
        }
        if (!$kept) return false;
    }

    $acts = [];
    foreach (citationParts($original, $jKey) as $part) {
        $partSection = strtolower(trim((string)preg_replace('/\(.*$/s', '', (string)$part['section'])));
        if ($part['act'] !== '' && $partSection === strtolower($section)) $acts[$part['act']] = true;
    }
    if ($acts) {
        $mine = citationActs($one, $jKey);
        $want = array_keys($acts);
        sort($want);
        if ($mine !== $want) return false;
    }
    return true;
}

/** Subjects a source is filed under, normalized. */
function sourceSplitTopics(array $source): array
{
    return array_values(array_unique(array_filter(array_map(static fn($t): string => normalizeSourceTopicKey((string)$t), (array)($source['topic_keys'] ?? [])))));
}

/**
 * Whether a source still owes a check: it bundles several acts, or it is filed under several
 * subjects that nothing has checked against its own text. us/tx § 209.00505, the architectural
 * review section, was filed under 18 subjects by a bulk import, assessments and entity type among them.
 */
function sourceSplitNeedsCheck(string $jKey, array $source): bool
{
    if ((string)($source['admission_status'] ?? '') === 'rejected') return false;
    $checked = (array)($source['split_checked'] ?? []);
    // A page nobody could find is worth one more look once the state gains a link builder.
    $retryWithBuilder = (string)($checked['outcome'] ?? '') === 'nothing_verified' && empty($checked['had_builder'])
        && isset(sourceOfficialUrlBuilders()[strtolower($jKey)]);
    if ((int)($checked['version'] ?? 0) >= SOURCE_SPLIT_VERSION && !$retryWithBuilder) return false;
    $citation = (string)($source['citation'] ?? '');
    return (bool)sourceSplitPieces($jKey, $citation, count(sourceSplitTopics($source)) > 1);
}

/** Indexes of sources that still owe a check by the current method. */
function sourceSplitCandidates(string $jKey, string $layer): array
{
    $out = [];
    foreach ((array)(loadRulesJson($jKey, $layer)['sources'] ?? []) as $i => $source) {
        if (is_array($source) && sourceSplitNeedsCheck($jKey, $source)) $out[] = (int)$i;
    }
    return $out;
}

/**
 * Screens each cited section on a page and checks it against each of the source's subjects,
 * then gives every subject, per act, exactly the sections whose own text addresses it.
 *
 * Judged per section because the topic check reads only the opening of the text it is given:
 * a three-section piece was judged on its first section alone. A subject no section addresses
 * is not carried over: a citation with no real bearing on a subject is worse than none, and the
 * original stays on file, restorable. An inconclusive check keeps the section rather than drop it.
 * $contains and $matches are injectable for testing.
 */
function sourceSplitPlan($client, string $jKey, array $source, ?callable $contains = null, ?callable $matches = null): array
{
    $timeout = sourceValidationPolicy()['fetch_timeout_secs'];
    $contains ??= static fn(string $url, string $citation): array => verifyCandidateContainsSection($url, $citation, $timeout);
    $matches ??= static fn(array $topic, string $citation, string $text): array => verifyFetchedContentMatchesTopic($client, $topic, $citation, $text, 4000);

    $citation = trim((string)($source['citation'] ?? ''));
    $topics = sourceSplitTopics($source);
    // The AI writes each section's own citation only in a real split (a client is given); tests and previews stay offline.
    $pieces = sourceSplitPieces($jKey, $citation, count($topics) > 1, $client !== null);
    if (!$pieces) return ['pieces' => [], 'kept' => [], 'dropped' => [], 'uncovered' => [], 'verified_any' => false, 'unchanged' => false, 'reason' => 'This source neither bundles several acts nor is filed under several subjects.'];

    $definitions = [];
    foreach (sourceDiscoveryTopicDefinitions($topics) as $definition) $definitions[$definition['topic_key']] = $definition;
    $originalUrls = array_values(array_filter(array_map('trim', explode('|', (string)($source['url'] ?? '')))));

    // A section whose own citation cannot be written would be lost from the split, so the source is left whole instead.
    $unwritten = array_merge(...array_map(static fn(array $p): array => (array)($p['unwritten'] ?? []), $pieces));
    if ($unwritten) {
        return ['pieces' => $pieces, 'kept' => [], 'dropped' => [], 'uncovered' => [], 'verified_any' => false, 'unchanged' => false, 'unwritten' => $unwritten,
            'reason' => 'A citation for ' . (count($unwritten) === 1 ? 'section ' . $unwritten[0] : 'sections ' . implode(', ', $unwritten)) . ' on its own could not be written and confirmed, so the source was left whole.'];
    }

    foreach ($pieces as &$piece) {
        $piece['found'] = [];
        foreach ($piece['sections'] as $section) {
            // A section whose own citation could not be written is never screened or kept (see sourceSplitPieces()).
            $one = (string)($piece['section_citations'][$section] ?? '');
            if ($one === '') continue;
            $candidates = array_values(array_unique(array_filter(array_merge([sourceOfficialUrlForSection($jKey, $one, (string)$section)], $originalUrls))));
            foreach ($candidates as $url) {
                $check = $contains($url, $one);
                if (empty($check['contains'])) continue;
                $text = trim((string)($check['excerpt'] ?? ''));
                $verdicts = [];
                foreach ($topics as $topicKey) {
                    $topic = $definitions[$topicKey] ?? ['topic_key' => $topicKey, 'description' => ''];
                    $verdicts[$topicKey] = $text === '' ? ['matches' => 'uncertain', 'reason' => ''] : $matches($topic, $one, $text);
                }
                $piece['found'][(string)$section] = ['url' => $url, 'check' => $check, 'topic_match' => $verdicts];
                break;
            }
        }
        $piece['verified'] = (bool)$piece['found'];
    }
    unset($piece);

    $records = [];
    $add = static function (array $piece, array $sections, string $topicKey, array $fit) use (&$records): void {
        $recordCitation = (string)$piece['section_citations'][$sections[0]];
        $first = $piece['found'][$sections[0]];
        $records[$recordCitation] ??= [
            'act' => $piece['act'],
            'citation' => $recordCitation,
            'sections' => $sections,
            'urls' => array_values(array_unique(array_map(static fn($s) => $piece['found'][$s]['url'], $sections))),
            'check' => $first['check'],
            'topics' => [],
        ];
        $records[$recordCitation]['topics'][$topicKey] = $fit;
    };

    // One record per section: grouping by subject produced overlapping records (§§ 209.006, 209.007 and § 209.007).
    $uncovered = [];
    foreach ($topics as $topicKey) {
        $placed = false;
        foreach ($pieces as $piece) {
            foreach ($piece['found'] as $section => $found) {
                $verdict = (string)($found['topic_match'][$topicKey]['matches'] ?? 'uncertain');
                if ($verdict === 'no') continue;
                $add($piece, [(string)$section], $topicKey, ['match' => $verdict === 'yes' ? 'yes' : 'uncertain', 'reason' => trim((string)($found['topic_match'][$topicKey]['reason'] ?? ''))]);
                $placed = true;
            }
        }
        if (!$placed) $uncovered[] = $topicKey;
    }

    $keptSections = [];
    foreach ($records as $record) foreach ($record['sections'] as $s) $keptSections[$record['act'] . '|' . $s] = true;
    $dropped = [];
    foreach ($pieces as $piece) {
        foreach ($piece['sections'] as $section) {
            if (isset($keptSections[$piece['act'] . '|' . $section])) continue;
            $written = (string)($piece['section_citations'][$section] ?? '');
            $dropped[] = [
                'citation' => $written !== '' ? $written : $section,
                'why' => isset($piece['found'][(string)$section])
                    ? 'its own text does not address ' . implode(', ', $topics)
                    : ($written === '' ? 'a citation for it on its own could not be written and confirmed' : 'no page could be found that displays it'),
            ];
        }
    }

    $verifiedAny = (bool)array_filter($pieces, static fn(array $p): bool => $p['verified']);
    $aiUnavailable = false;
    foreach ($pieces as $piece) foreach ($piece['found'] as $found) foreach ((array)$found['topic_match'] as $v) {
        if (!empty($v['failed'])) $aiUnavailable = true;
    }
    // A single-act source whose every section still addresses every subject needs no new record.
    $records = array_values($records);
    $unchanged = count($pieces) === 1 && !$dropped && !$uncovered
        && count($pieces[0]['found']) === count($pieces[0]['sections'])
        && !array_filter($pieces[0]['found'], static fn(array $f): bool => in_array('no', array_column($f['topic_match'], 'matches'), true));
    return [
        'pieces' => $pieces,
        'kept' => $records,
        'dropped' => $dropped,
        'uncovered' => $uncovered,
        'verified_any' => $verifiedAny,
        'unchanged' => $unchanged,
        'ai_unavailable' => $aiUnavailable,
        'reason' => $verifiedAny ? '' : 'None of the cited sections could be confirmed on a page, so the source was left as it is.',
    ];
}

/**
 * Splits one stored source and retires the original, or records why it was left alone.
 *
 * @return array{split:bool,added:string[],dropped:array,detail:string}
 */
function sourceSplitBundledSource($client, string $jKey, string $layer, int $index, bool $apply, ?callable $contains = null, ?callable $matches = null): array
{
    $none = static fn(string $detail): array => ['split' => false, 'added' => [], 'dropped' => [], 'detail' => $detail];
    $rules = loadRulesJson($jKey, $layer);
    $source = $rules['sources'][$index] ?? null;
    if (!is_array($source) || (string)($source['admission_status'] ?? '') === 'rejected') return $none('This source is no longer in use.');
    $citation = trim((string)($source['citation'] ?? ''));

    $plan = sourceSplitPlan($client, $jKey, $source, $contains, $matches);
    if (!$plan['pieces']) return $none($plan['reason']);
    if (!empty($plan['unwritten'])) {
        // Settled once the AI has answered and its citations still did not read back; otherwise tried again next time.
        $asked = is_array((aiCitationTokensLoad()[aiCitationKey($citation)] ?? [])['section_citations'] ?? null);
        if ($apply && $asked) {
            $rules['sources'][$index]['split_checked'] = ['version' => SOURCE_SPLIT_VERSION, 'at' => date('c'), 'outcome' => 'citation_unwritable', 'sections' => $plan['unwritten']];
            saveRulesJson($jKey, $layer, $rules);
        }
        return $none($plan['reason']) + ['ai_unavailable' => !$asked];
    }
    // Not recorded as checked: a split judged without its AI checks would be settled for good on no evidence.
    if (!empty($plan['ai_unavailable'])) {
        return $none('The AI check could not run, so this source was left as it is. It will be checked again next time.') + ['ai_unavailable' => true];
    }
    $bundled = count($plan['pieces']) > 1;
    if ($plan['unchanged']) {
        if ($apply) {
            $rules['sources'][$index]['split_checked'] = ['version' => SOURCE_SPLIT_VERSION, 'at' => date('c'), 'outcome' => 'all_subjects_confirmed'];
            saveRulesJson($jKey, $layer, $rules);
        }
        return $none('Its own text addresses every subject it is filed under, so it was left as it is.');
    }
    if (!$apply) {
        return ['split' => $plan['verified_any'], 'added' => array_column($plan['kept'], 'citation'), 'dropped' => $plan['dropped'], 'uncovered' => $plan['uncovered'], 'detail' => $plan['reason']];
    }

    $declared = array_merge(
        array_map(static fn($r): string => (string)($r['key'] ?? ''), declaredRegimes($jKey)),
        array_map(static fn($r): string => (string)($r['key'] ?? ''), (array)(loadRegimeRegistry()[$jKey]['overlays'] ?? []))
    );
    $rejectedCitations = sourceDiscoveryRejectedCitations($jKey, $layer);
    $added = [];
    $written = [];
    foreach ($plan['kept'] as $piece) {
        // A person already set this exact citation aside; splitting must not bring it back.
        if (isset($rejectedCitations[strtolower((string)preg_replace('/[^a-z0-9]+/i', '', $piece['citation']))])) continue;
        $url = implode(' | ', $piece['urls']);
        foreach ($piece['topics'] as $topicKey => $fit) {
            $original = (array)($source['topic_discovery'][$topicKey] ?? []);
            $matchReason = trim((string)($fit['reason'] ?? ''));
            $reasons = [$bundled
                ? 'Split from a citation that bundled several acts; this section was confirmed on its own page and addresses this subject.'
                : 'Narrowed from a source filed under subjects never checked against its text; this section was confirmed on its page and addresses this subject.'];
            $write = addAdmittedDiscoveredSource(
                $jKey,
                $layer,
                [
                    'notes' => ($bundled ? 'Split on ' : 'Narrowed on ') . date('Y-m-d') . ' from: ' . $citation . (trim((string)($source['notes'] ?? '')) !== '' ? ' — ' . trim((string)$source['notes']) : ''),
                    'governs_topic' => $fit['match'] === 'yes' ? 'yes' : 'partial',
                ],
                [
                    'citation' => $piece['citation'],
                    'url' => $url,
                    'confidence' => (float)($original['confidence'] ?? $source['discovery_confidence'] ?? 0.5),
                    'coverage' => ($fit['match'] === 'yes' && (string)($original['coverage'] ?? 'full') === 'full') ? 'full' : 'partial',
                    'reasons' => $reasons,
                ],
                $topicKey,
                (array)$piece['check'] + [
                    'url' => $piece['urls'][0],
                    'citation_claimed' => $piece['citation'],
                    'authority_tier' => sourceAuthorityTierForUrl($piece['urls'][0]),
                    'topic_match' => $fit['match'],
                    'topic_match_reason' => $matchReason,
                ],
                in_array($piece['act'], $declared, true) ? $piece['act'] : '',
                [],
                $index
            );
            if (!empty($write['ok']) && !in_array($piece['citation'], $added, true)) $added[] = $piece['citation'];
            if (!empty($write['ok'])) $written[$piece['citation']][] = $topicKey;
        }
    }

    // Re-read: every admission above rewrote the file. Appends never move the original.
    $rules = loadRulesJson($jKey, $layer);
    $sources = (array)($rules['sources'] ?? []);
    if (trim((string)($sources[$index]['citation'] ?? '')) !== $citation) return $none('The source list changed during the split, so the original was left in place.');

    $now = date('c');
    // A new record was just checked subject by subject; one that merged into an older record with
    // other subjects is left to be checked itself.
    foreach ($sources as $i => $other) {
        if ($i === $index || !is_array($other) || !empty($other['split_checked'])) continue;
        $madeFor = $written[trim((string)($other['citation'] ?? ''))] ?? null;
        if ($madeFor !== null && !array_diff(sourceSplitTopics($other), $madeFor)) {
            $sources[$i]['split_checked'] = ['version' => SOURCE_SPLIT_VERSION, 'at' => $now, 'outcome' => 'created_by_split'];
        }
    }
    // Retired only when something was actually confirmed: an unreadable page proves nothing either way.
    $retire = $plan['verified_any'] && ($added || !$plan['kept']);
    $sources[$index]['split_checked'] = [
        'version' => SOURCE_SPLIT_VERSION,
        'at' => $now,
        'outcome' => $added ? 'split' : ($retire ? 'no_relevant_section' : 'nothing_verified'),
        'had_builder' => isset(sourceOfficialUrlBuilders()[strtolower($jKey)])
    ];
    $droppedText = array_map(static fn(array $d): string => $d['citation'] . ' (' . $d['why'] . ')', $plan['dropped']);
    if ($retire) {
        $sources[$index]['admission_status'] = 'rejected';
        $sources[$index]['admission_rejected_at'] = $now;
        $sources[$index]['admission_rejected_by'] = 'auto_split';
        $sources[$index]['admission_rejected_reason'] = ($bundled
            ? 'This citation bundled several acts in one record, so only part of it was ever checked. '
            : 'This source was filed under subjects its own text had never been checked against. ')
            . 'Each cited section was then checked on its own page against the subjects it was filed under. '
            . ($added
                ? 'It was replaced by ' . count($added) . ' source(s), each kept only for the subjects its own text addresses: ' . implode('; ', $added) . '.'
                : 'None of its sections addresses those subjects, so it is no longer used as authority for them.')
            . ($droppedText ? ' Not carried over: ' . implode('; ', $droppedText) . '.' : '')
            . ($plan['uncovered'] ? ' No cited section addresses ' . implode(', ', $plan['uncovered']) . ', so general guidance is used there until a better source is found.' : '');
    }
    $rules['sources'] = $sources;
    if ($retire) sourceSplitSettleUncoveredTopics($rules, $plan['uncovered'], $now);
    if (!saveRulesJson($jKey, $layer, $rules)) {
        return $none('The split sources were saved, but the original could not be updated.');
    }

    appendAuditLog('sourceSplit', [
        'jurisdiction' => $jKey,
        'layer' => $layer,
        'source_index' => $index,
        'citation' => $citation,
        'added' => $added,
        'dropped' => $droppedText,
        'uncovered' => $plan['uncovered'],
    ]);

    return [
        'split' => $retire,
        'added' => $added,
        'dropped' => $droppedText,
        'uncovered' => $plan['uncovered'],
        'detail' => $retire ? '' : $plan['reason'],
    ];
}

const SOURCE_SPLIT_PURGE_AFTER_DAYS = 30;

/**
 * A subject whose only source was found, then read and judged not to address it, has had its
 * answer: another search would most likely return the same sections (us/va, 8 subjects, about 24
 * searches re-offered on 2026-09-26). Recorded as settled for the acts already searched, and due
 * again after the usual window; an act never searched is still offered.
 */
function sourceSplitSettleUncoveredTopics(array &$rules, array $topics, string $now): void
{
    foreach ($topics as $topicKey) {
        $topicKey = (string)$topicKey;
        if (jurisdictionTopicHasOwnSource($rules, $topicKey)) continue;
        $entry = is_array($rules['topic_status'][$topicKey] ?? null) ? $rules['topic_status'][$topicKey] : [];
        $rules['topic_status'][$topicKey] = array_merge($entry, [
            'status' => 'no_authority_found',
            'reason_code' => 'no_relevant_section',
            'detail' => 'A source was found for this subject, but reading its sections showed none addresses it.',
            'checked_at' => $now,
            'recheck_after' => nextLawChangeRecheck((int)strtotime($now)),
        ]);
    }
}

/**
 * Deletes originals a split replaced, once they can no longer be needed. A rejected record
 * normally earns its keep by blocking re-admission and allowing a restore; a split original does
 * neither usefully after the grace period, since a returning bundle is split again on arrival.
 * Deleted only when all hold: rejected by the split and never restored, older than the grace
 * period, its split recorded in the audit log, and every piece it produced still active.
 *
 * Deleting shifts every later source's position, and check-run records point at sources by
 * position, so those are renumbered in the same step; evidence about a deleted source is dropped.
 *
 * @return array<int,array{index:int,citation:string}> the originals deleted (or that would be)
 */
function sourceSplitPurgeReplacedOriginals(string $jKey, string $layer, bool $apply, ?int $now = null): array
{
    $now ??= time();
    $rules = loadRulesJson($jKey, $layer);
    $sources = (array)($rules['sources'] ?? []);

    $recorded = [];
    foreach (glob(systemBase() . '/cache/audit/*.jsonl') ?: [] as $file) {
        foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $entry = json_decode($line, true);
            if (($entry['event'] ?? '') !== 'sourceSplit' || ($entry['details']['jurisdiction'] ?? '') !== $jKey) continue;
            $recorded[trim((string)($entry['details']['citation'] ?? ''))] = (array)($entry['details']['added'] ?? []);
        }
    }

    $active = [];
    foreach ($sources as $s) {
        if (is_array($s) && (string)($s['admission_status'] ?? '') !== 'rejected') $active[trim((string)($s['citation'] ?? ''))] = true;
    }

    $purge = [];
    foreach ($sources as $i => $s) {
        if (!is_array($s) || (string)($s['admission_status'] ?? '') !== 'rejected') continue;
        if ((string)($s['admission_rejected_by'] ?? '') !== 'auto_split') continue;
        $rejectedAt = strtotime((string)($s['admission_rejected_at'] ?? ''));
        if ($rejectedAt === false || $now - $rejectedAt < SOURCE_SPLIT_PURGE_AFTER_DAYS * 86400) continue;
        $citation = trim((string)($s['citation'] ?? ''));
        if (!array_key_exists($citation, $recorded)) continue;
        // A piece set aside since means the original may be wanted again as the fallback.
        if (array_filter($recorded[$citation], static fn($piece): bool => !isset($active[trim((string)$piece)]))) continue;
        $purge[(int)$i] = $citation;
    }
    if (!$purge || !$apply) return array_map(static fn($i, $c) => ['index' => $i, 'citation' => $c], array_keys($purge), $purge);

    $map = [];
    $next = 0;
    foreach (array_keys($sources) as $old) $map[(int)$old] = isset($purge[(int)$old]) ? null : $next++;
    renumberCheckRunSourcePositions($jKey, $layer, $map);

    $rules['sources'] = array_values(array_diff_key($sources, $purge));
    if (!saveRulesJson($jKey, $layer, $rules)) return [];

    appendAuditLog('sourceSplitOriginalsPurged', [
        'jurisdiction' => $jKey,
        'layer' => $layer,
        'deleted' => array_values($purge),
        'grace_days' => SOURCE_SPLIT_PURGE_AFTER_DAYS,
    ]);
    return array_map(static fn($i, $c) => ['index' => $i, 'citation' => $c], array_keys($purge), $purge);
}
