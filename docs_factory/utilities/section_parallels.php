<?php

/**
 * Parallel sections across sibling acts.
 *
 * Some states enacted sibling uniform acts with matching section numbers: Pennsylvania's Condominium (§ 33xx),
 * Real Estate Cooperative (§ 43xx) and Planned Community (§ 53xx) Acts carry the same provision under the same
 * last digits. A search that finds the rule in one act often misses its twin: the planned-community rejection of a
 * board budget, 68 Pa.C.S. § 5303(b), sits late in a long section that search pages showed only in part, while
 * § 3303 was found (2026-10-10).
 *
 * The registry declares each group (jurisdiction_regimes.json "section_parallels": act key => number offset, or act key => section prefix for North Carolina's 47C-/47F- acts). When
 * a section of one act is admitted for a subject, its counterpart in each sibling act is read from that act's own
 * text page and admitted for the same subject only when it states the same rule. It takes the original's standing
 * (coverage, review flag), never more: it is the same provision, not new evidence about the subject.
 */

require_once __DIR__ . '/document_ingest.php';

// A counterpart judged not to carry the provision is asked about again only after this long, or when either text changes.
const SECTION_PARALLEL_RECHECK_DAYS = 180;
const SECTION_PARALLEL_TEXT_CHARS = 12000;

/**
 * The jurisdiction's declared groups. Each act maps to either a number offset (Pennsylvania: § 3303 ↔ § 5303, offsets
 * 3000 and 5000) or a section prefix (North Carolina: § 47C-3-102 ↔ § 47F-3-102, prefixes "47C-" and "47F-"). A
 * group mixing the two forms is ignored.
 *
 * @return array<int,array{acts:array<string,int|string>}>
 */
function sectionParallelGroups(string $jKey): array
{
    $out = [];
    foreach ((array)(loadRegimeRegistry()[$jKey]['section_parallels'] ?? []) as $group) {
        $acts = [];
        foreach ((array)($group['acts'] ?? []) as $act => $spec) {
            if (is_string($act) && (is_int($spec) || (is_string($spec) && $spec !== ''))) $acts[$act] = $spec;
        }
        $kinds = array_unique(array_map('gettype', $acts));
        if (count($acts) >= 2 && count($kinds) === 1) $out[] = ['acts' => $acts];
    }
    return $out;
}

/** Section $token of the act declared $from, renumbered into the act declared $to; '' when it does not belong to $from. */
function sectionParallelMapToken(string $token, int|string $from, int|string $to): string
{
    if (is_int($from) && is_int($to)) return ctype_digit($token) ? (string)((int)$token - $from + $to) : '';
    if (is_string($from) && is_string($to)) return str_starts_with($token, $from) ? $to . substr($token, strlen($from)) : '';
    return '';
}

/** "68 Pa.C.S. §" from "68 Pa.C.S. § 3303 (…)": the code a section number is read in; '' when no section sign. */
function sectionParallelCitationStem(string $citation): string
{
    return preg_match('/^(.*?)§+/u', $citation, $m) ? trim($m[1]) . ' §' : '';
}

/**
 * Each section a citation names, with the one act it falls under: [token => act]. A section under no act or under
 * more than one is left out, since its twin could not be placed.
 *
 * @return array<string,string>
 */
function sectionParallelCitedSections(string $jKey, string $citation): array
{
    $stem = sectionParallelCitationStem($citation);
    if ($stem === '') return [];
    $out = [];
    foreach (extractCitedSectionTokens($citation) as $token) {
        $acts = matchDeclaredRegimes($jKey, $stem . ' ' . $token);
        if (count($acts) === 1) $out[(string)$token] = (string)$acts[0];
    }
    return $out;
}

/**
 * The same provision in each sibling act, for every section the citation names. Each twin must fall inside its own
 * act's recorded range, in the same code.
 *
 * @return array<int,array{act:string,from_act:string,from_token:string,token:string,citation:string}>
 */
function sectionParallelCounterparts(string $jKey, string $citation): array
{
    $groups = sectionParallelGroups($jKey);
    if (!$groups) return [];
    $stem = sectionParallelCitationStem($citation);
    $labels = [];
    foreach (declaredRegimes($jKey) as $regime) $labels[(string)($regime['key'] ?? '')] = trim((string)preg_replace('/\s*\(.*$/', '', (string)($regime['label'] ?? '')));

    $out = [];
    foreach (sectionParallelCitedSections($jKey, $citation) as $fromToken => $from) {
        foreach ($groups as $group) {
            if (!isset($group['acts'][$from])) continue;
            foreach ($group['acts'] as $act => $spec) {
                if ($act === $from) continue;
                $token = sectionParallelMapToken((string)$fromToken, $group['acts'][$from], $spec);
                if ($token === '') continue;
                $bare = $stem . ' ' . $token;
                if (matchDeclaredRegimes($jKey, $bare) !== [$act]) continue;
                $out[] = ['act' => $act, 'from_act' => $from, 'from_token' => (string)$fromToken, 'token' => $token, 'citation' => $bare . (($labels[$act] ?? '') !== '' ? ' (' . $labels[$act] . ')' : '')];
            }
        }
    }
    return $out;
}

/**
 * An admitted record citing exactly section $token of $act and nothing else, kept for any subject: the record a newly
 * admitted twin joins, so one section is not held in two records.
 *
 * @return array{citation:string,url:string}|null
 */
function sectionParallelExistingRecord(string $jKey, array $rules, string $act, string $token): ?array
{
    foreach ((array)($rules['sources'] ?? []) as $source) {
        if (!is_array($source) || (string)($source['admission_status'] ?? '') !== 'admitted') continue;
        $citation = (string)($source['citation'] ?? '');
        $url = (string)($source['url'] ?? '');
        if ($url === '' || sectionParallelCitedSections($jKey, $citation) !== [$token => $act]) continue;
        if (count(extractCitedSectionTokens($citation)) !== 1) continue;
        return ['citation' => $citation, 'url' => $url];
    }
    return null;
}

/**
 * Counterparts owed a check for the given subjects: an admitted source's twin that no source already carries for
 * that subject, that was not set aside for it, and that was not judged recently against the same texts. Pure.
 *
 * @param array $rules rules.json
 * @param string[] $topicKeys subjects to consider; empty means all
 * @param array $ledger section_index.json "parallels", keyed "topic|act|token"
 * @return array<int,array{topic_key:string,from_citation:string,from_index:int,act:string,from_act:string,from_token:string,token:string,citation:string}>
 */
function sectionParallelPlan(string $jKey, array $rules, array $topicKeys, array $ledger): array
{
    if (!sectionParallelGroups($jKey)) return [];
    $sources = array_filter((array)($rules['sources'] ?? []), 'is_array');

    // Sections already carrying each subject, or set aside for it, per act: [topic][act][token].
    $held = [];
    foreach ($sources as $source) {
        $citation = (string)($source['citation'] ?? '');
        $rejected = (string)($source['admission_status'] ?? '') === 'rejected';
        if ($rejected && (string)($source['admission_rejected_by'] ?? '') === 'auto_exhausted') continue;
        foreach (sectionParallelCitedSections($jKey, $citation) as $token => $act) {
            foreach ((array)($source['topic_keys'] ?? []) as $topicKey) $held[(string)$topicKey][$act][(string)$token] = true;
        }
    }

    $out = [];
    // Counterparts depend only on the citation, which recurs once per subject; computed once each.
    $counterparts = [];
    foreach ($sources as $index => $source) {
        if ((string)($source['admission_status'] ?? '') !== 'admitted') continue;
        $citation = (string)($source['citation'] ?? '');
        foreach ((array)($source['topic_keys'] ?? []) as $topicKey) {
            $topicKey = (string)$topicKey;
            if ($topicKeys && !in_array($topicKey, $topicKeys, true)) continue;
            $counterparts[$citation] ??= sectionParallelCounterparts($jKey, $citation);
            foreach ($counterparts[$citation] as $twin) {
                if (isset($held[$topicKey][$twin['act']][$twin['token']])) continue;
                $key = $topicKey . '|' . $twin['act'] . '|' . $twin['token'];
                // Two records of one section (two printings, two subsections) owe one check.
                if (isset($out[$key])) continue;
                $prior = $ledger[$key] ?? null;
                if (is_array($prior) && sectionIndexRecently((string)($prior['at'] ?? ''), SECTION_PARALLEL_RECHECK_DAYS)) continue;
                $out[$key] = ['topic_key' => $topicKey, 'from_citation' => $citation, 'from_index' => (int)$index] + $twin;
            }
        }
    }
    return array_values($out);
}

/**
 * A section's text as its act's own text page carries it, with the page. Pages are fetched once per run.
 *
 * @return array{text:string,url:string}
 */
function sectionParallelSectionText(string $jKey, string $act, string $token): array
{
    static $pages = [];
    $read = false;
    $best = ['text' => '', 'url' => '', 'count' => PHP_INT_MAX];
    foreach (declaredRegimes($jKey) as $regime) {
        if ((string)($regime['key'] ?? '') !== $act) continue;
        foreach ((array)($regime['text_pages'] ?? []) as $url) {
            $url = (string)$url;
            if (!isset($pages[$url])) {
                $doc = fetchUrlDocument($url, DOCUMENT_INGEST_FETCH_TIMEOUT_SECS);
                $text = (string)($doc['text'] ?? '');
                $pages[$url] = !empty($doc['ok']) ? documentIngestSegment($jKey, $text, documentIngestDesignation($jKey, 'system', $url, $text)) : [];
            }
            // The page carrying fewest sections is the most specific address for the citation.
            if ($pages[$url]) $read = true;
            if (isset($pages[$url][$token]) && count($pages[$url]) < $best['count']) $best = ['text' => (string)$pages[$url][$token], 'url' => $url, 'count' => count($pages[$url])];
        }
    }
    return ['text' => $best['text'], 'url' => $best['url'], 'read' => $read];
}

/**
 * Whether section B states the rule section A was admitted for. Asked as a comparison, not as a fresh judgment of
 * the subject: A's standing was already settled, and only the sameness of the provision is in question.
 *
 * @return array{same:string,subsection:string,reason:string,failed?:bool}
 */
function sectionParallelSameProvision($client, array $topic, string $fromCitation, string $fromText, string $why, string $toCitation, string $toText): array
{
    $system = implode("\n", [
        'You compare two sections of sibling statutes enacted with parallel numbering (for example a condominium act and a planned community act).',
        'Section A was accepted as authority on a homeowners association subject for the reason given. Decide whether section B\'s own text states the same rule.',
        'Wording adapted to its act (unit and lot, condominium and planned community, declaration terms) does not make a rule different. A missing, narrower or contrary rule does.',
        'Return one compact JSON object only, with no markdown fences: {"same":"yes|no|uncertain","subsection":"(b)","reason":"..."}.',
        'subsection is the subsection of B holding the rule, such as "(b)" or "(c)(2)", or "" when the rule is the whole section or has no subsection. reason is one short sentence.',
    ]);
    $user = (string)json_encode([
        'subject' => ['topic_key' => (string)($topic['topic_key'] ?? ''), 'description' => (string)($topic['description'] ?? '')],
        'section_a' => ['citation' => $fromCitation, 'accepted_because' => mb_substr($why, 0, 1500), 'text' => mb_substr($fromText, 0, SECTION_PARALLEL_TEXT_CHARS)],
        'section_b' => ['citation' => $toCitation, 'text' => mb_substr($toText, 0, SECTION_PARALLEL_TEXT_CHARS)],
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    $calibrator = \HOAKit\AI\AiCallCalibrator::forFlow('section_parallel', $client->resolveEffectiveModel());
    $baseChars = mb_strlen($user);
    $startedAt = microtime(true);
    try {
        $result = $client->createMessage([['role' => 'user', 'content' => $user]], $system, $calibrator->maxTokens($baseChars, 1.0, 400, 1200));
    } catch (Throwable $e) {
        return ['same' => 'uncertain', 'subsection' => '', 'reason' => '', 'failed' => true];
    }
    $calibrator->record($baseChars, $result, $startedAt, 1);
    if (empty($result['ok'])) return ['same' => 'uncertain', 'subsection' => '', 'reason' => '', 'failed' => true];
    $response = is_array($result['response'] ?? null) ? $result['response'] : null;
    $decoded = \HOAKit\AI\AiCallCalibrator::wasTruncated($response) ? null : aiExtractJsonObject(\HOAKit\AI\AbstractAiClient::extractTextFromResponse($response), ['same']);
    if (!is_array($decoded)) return ['same' => 'uncertain', 'subsection' => '', 'reason' => '', 'failed' => true];

    $same = strtolower(trim((string)$decoded['same']));
    $subsection = trim((string)($decoded['subsection'] ?? ''));
    // A subsection is kept only when it is well formed and its opening marker is in B's text.
    if (!preg_match('/^(\([A-Za-z0-9]+\))+$/', $subsection) || !preg_match('/(^|\s)' . preg_quote((string)strtok($subsection, ')') . ')', '/') . '\s/', $toText)) $subsection = '';
    return [
        'same' => in_array($same, ['yes', 'no', 'uncertain'], true) ? $same : 'uncertain',
        'subsection' => $subsection,
        'reason' => trim((string)($decoded['reason'] ?? '')),
        'usage' => aiResultUsage($result),
    ];
}

/** Why a source was admitted for a subject, as recorded. */
function sectionParallelAdmittedBecause(array $source, string $topicKey): string
{
    $entry = (array)($source['topic_discovery'][$topicKey] ?? []);
    $parts = array_merge((array)($entry['reasons'] ?? []), [(string)($entry['verification']['topic_match_reason'] ?? ''), (string)($source['notes'] ?? '')]);
    return trim(implode(' ', array_filter(array_map('strval', $parts), static fn(string $p): bool => trim($p) !== '')));
}

/**
 * Checks and admits the counterparts sectionParallelPlan() lists. Each check is recorded in section_index.json
 * ("parallels"), so a counterpart is asked about once, not on every run.
 *
 * @param string[] $topicKeys subjects to consider; empty means all
 * @return array{checked:int,admitted:array<int,array{citation:string,topic_key:string,from:string}>,refused:array<int,array{citation:string,topic_key:string,reason:string}>}
 */
function sectionParallelSweep($client, string $jKey, string $layer, array $topicKeys = [], ?callable $progress = null, bool $apply = true): array
{
    $out = ['checked' => 0, 'admitted' => [], 'refused' => [], 'planned' => [], 'usage' => ['input_tokens' => 0, 'output_tokens' => 0], 'stopped' => ''];
    if (!sectionParallelGroups($jKey)) return $out;
    $rules = loadRulesJson($jKey, $layer);
    $ledger = (array)(sectionIndexLoad($jKey, $layer)['parallels'] ?? []);
    $plan = sectionParallelPlan($jKey, $rules, $topicKeys, $ledger);
    $out['planned'] = $plan;
    if (!$apply || !$plan || $client === null) return $out;

    $definitions = [];
    foreach (sourceDiscoveryTopicDefinitions() as $topic) $definitions[$topic['topic_key']] = $topic;

    $failedInARow = 0;
    foreach ($plan as $n => $pair) {
        // A search run's Stop is honoured between comparisons; what is left stays owed, since nothing is ledgered for it.
        if (documentIngestStopRequested()) {
            $out['stopped'] = 'stopped';
            break;
        }
        // An unreachable AI service would fail every remaining comparison the same way.
        if ($failedInARow >= 3) {
            $out['stopped'] = 'ai_unavailable';
            break;
        }
        if (!isset($definitions[$pair['topic_key']])) continue;
        if ($progress) $progress('Checking ' . $pair['citation'] . ', the parallel of ' . $pair['from_token'] . ' (' . ($n + 1) . ' of ' . count($plan) . ')…');
        $from = sectionParallelSectionText($jKey, $pair['from_act'], $pair['from_token']);
        $to = sectionParallelSectionText($jKey, $pair['act'], $pair['token']);
        $key = $pair['topic_key'] . '|' . $pair['act'] . '|' . $pair['token'];
        if ($from['text'] === '' || $to['text'] === '') {
            $reason = $to['text'] === '' && $to['read'] ? 'The sibling act has no section ' . $pair['token'] . '.' : 'One of the two sections could not be read from its act\'s text page.';
            $out['refused'][] = ['citation' => $pair['citation'], 'topic_key' => $pair['topic_key'], 'reason' => $reason];
            // A twin the act does not have is not looked for again until the recheck period passes; an unread page is retried.
            if ($to['text'] === '' && $to['read']) {
                sectionIndexUpdate($jKey, $layer, static function (array &$index) use ($key, $pair, $reason): bool {
                    $index['parallels'][$key] = ['from' => $pair['from_citation'], 'same' => 'absent', 'admitted' => false, 'reason' => $reason, 'at' => date('c')];
                    return true;
                });
            }
            continue;
        }

        $source = (array)($rules['sources'][$pair['from_index']] ?? []);
        $verdict = sectionParallelSameProvision($client, $definitions[$pair['topic_key']], $pair['from_citation'], $from['text'], sectionParallelAdmittedBecause($source, $pair['topic_key']), $pair['citation'], $to['text']);
        foreach (['input_tokens', 'output_tokens'] as $k) $out['usage'][$k] += (int)($verdict['usage'][$k] ?? 0);
        if (!empty($verdict['failed'])) {
            $failedInARow++;
            continue;
        }
        $failedInARow = 0;
        $out['checked']++;
        $citation = $verdict['subsection'] !== '' ? (string)preg_replace('/(§\s*' . preg_quote($pair['token'], '/') . ')/u', '$1' . $verdict['subsection'], $pair['citation'], 1) : $pair['citation'];
        // A record of the twin kept for other subjects gains this one, rather than a second record of the section.
        $existing = sectionParallelExistingRecord($jKey, $rules, $pair['act'], $pair['token']);
        $toUrl = $existing ? $existing['url'] : $to['url'];

        $admitted = false;
        $reason = $verdict['reason'];
        if ($verdict['same'] === 'yes') {
            if ($existing) $citation = $existing['citation'];
            $check = verifyCandidateContainsSection($toUrl, $citation);
            if (!empty($check['contains'])) {
                $entry = (array)($source['topic_discovery'][$pair['topic_key']] ?? []);
                $coverage = (string)($entry['coverage'] ?? 'full');
                $write = addAdmittedDiscoveredSource($jKey, $layer, [
                    'confidence' => min(0.8, (float)($entry['confidence'] ?? $source['discovery_confidence'] ?? 0.5)),
                    'governs_topic' => (string)($entry['governs_topic'] ?? ''),
                    'notes' => 'The same provision as ' . $pair['from_citation'] . ', in the sibling act. ' . $reason,
                ], [
                    'citation' => $citation,
                    'url' => $toUrl,
                    'confidence' => min(0.8, (float)($entry['confidence'] ?? $source['discovery_confidence'] ?? 0.5)),
                    'coverage' => $coverage,
                    'reasons' => ['Parallel of ' . $pair['from_citation'] . ', admitted for this subject; read from the act\'s own text page, it states the same rule: ' . $reason],
                ], $pair['topic_key'], $check + [
                    'url' => $toUrl,
                    'citation_claimed' => $citation,
                    'authority_tier' => sourceAuthorityTierForUrl($toUrl),
                    'topic_match' => (string)($entry['verification']['topic_match'] ?? ''),
                    'topic_match_reason' => $reason,
                    'method' => 'section_parallel',
                ], $pair['act']);
                $admitted = !empty($write['ok']);
                if (!$admitted) $reason = (string)($write['error'] ?? 'Not saved.');
            } else {
                $reason = (string)($check['reason'] ?? 'The page did not show the section.');
            }
        }

        if ($admitted) $out['admitted'][] = ['citation' => $citation, 'topic_key' => $pair['topic_key'], 'from' => $pair['from_citation']];
        else $out['refused'][] = ['citation' => $citation, 'topic_key' => $pair['topic_key'], 'reason' => $verdict['same'] . ': ' . $reason];
        sectionIndexUpdate($jKey, $layer, static function (array &$index) use ($key, $pair, $verdict, $admitted, $reason): bool {
            $index['parallels'][$key] = ['from' => $pair['from_citation'], 'same' => $verdict['same'], 'admitted' => $admitted, 'reason' => $reason, 'at' => date('c')];
            return true;
        });
    }
    return $out;
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $options = ['jurisdiction' => '', 'layer' => 'system', 'topic' => '', 'apply' => false];
    foreach (array_slice($argv, 1) as $arg) {
        if (str_starts_with($arg, '--jurisdiction=')) $options['jurisdiction'] = trim(substr($arg, 15));
        if (str_starts_with($arg, '--topic=')) $options['topic'] = trim(substr($arg, 8));
        if ($arg === '--apply') $options['apply'] = true;
    }
    if ($options['jurisdiction'] === '') {
        fwrite(STDERR, "Usage: php section_parallels.php --jurisdiction=us/pa [--topic=category/key] [--apply]\n  Without --apply, lists the counterparts owed a check; nothing is read or asked.\n");
        exit(1);
    }
    $client = $options['apply'] ? makeConfiguredAiClient('', 60) : null;
    $report = sectionParallelSweep($client, $options['jurisdiction'], $options['layer'], $options['topic'] !== '' ? [$options['topic']] : [], static function (string $activity): void {
        fwrite(STDERR, $activity . "\n");
    }, $options['apply']);
    printf("%d counterpart(s) owed a check.\n", count($report['planned']));
    foreach ($report['planned'] as $pair) printf("  %-34s parallel of %-26s %s\n", $pair['citation'], $pair['from_token'], $pair['topic_key']);
    if ($options['apply']) {
        printf("\n%d checked, %d admitted.\n", $report['checked'], count($report['admitted']));
        foreach ($report['admitted'] as $row) printf("  ADMITTED %-30s %s\n", $row['citation'], $row['topic_key']);
        foreach ($report['refused'] as $row) printf("  refused  %-30s %s  %s\n", $row['citation'], $row['topic_key'], mb_substr($row['reason'], 0, 110));
    }
}
