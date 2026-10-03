<?php

/**
 * Reads a whole statute document (an act's PDF, a chapter page) section by section and admits
 * each section whose own text addresses a subject.
 *
 * Discovery is topic-first: it searches per subject, then needs a fetchable page for the cited
 * section. Indiana's homeowners act is one PDF on a secondary host; 26 of its 35 subjects ended
 * "no verifiable page" although every section was in a document already on file (2026-10-01).
 * This reads the document instead: segment it, ask which subjects each section addresses, confirm
 * each pairing with the same per-section relevance check admission uses, then admit through the
 * ordinary path so every gate (repealed, heading-only, citation list, contents page) still applies.
 *
 *   php docs_factory/utilities/document_ingest.php --jurisdiction=us/in                (free: list documents)
 *   php docs_factory/utilities/document_ingest.php --jurisdiction=us/in --url=URL      (paid: report only)
 *   php docs_factory/utilities/document_ingest.php --jurisdiction=us/in --url=URL --apply
 */

require_once __DIR__ . '/legal_maint.php';
require_once __DIR__ . '/regime_registry.php';
require_once __DIR__ . '/section_index.php';

const DOCUMENT_INGEST_MAX_SECTIONS = 150;
// Below this a document is a single section's page, which topic-first discovery already handles.
const DOCUMENT_INGEST_MIN_SECTIONS = 5;
// Sections one discovery run reads on its own in one state; above the largest state's whole backlog (472, 2026-10-02), so a state finishes in one run.
const DOCUMENT_INGEST_PENDING_BUDGET = 500;
// What reading documents may spend in one discovery run, across every state in it, before the rest waits for the next run.
const DOCUMENT_INGEST_RUN_BUDGET_USD = 100.0;
// Adjacent sections confirmed for one subject are admitted as a single range citation from this many up.
const DOCUMENT_INGEST_MIN_RUN = 3;

/**
 * The code designation this state's own sources cite with ("Ind. Code"), preferring sources on
 * the same document. Citations are built by documentIngestCitation() so they match the rest.
 */
function documentIngestDesignation(string $jKey, string $layer, string $url, ?string $text = null): string
{
    // A document that names its own act ("(765 ILCS 605/9.1)") says which act it is; sources citing the page can be wrong about that.
    if ($text !== null) {
        $named = [];
        foreach (citationActPrefixMatches($text, $jKey) as $match) $named[$match['act']] = ($named[$match['act']] ?? 0) + 1;
        arsort($named);
        $top = array_key_first($named);
        if ($top !== null && $named[$top] >= 2 && $named[$top] > (array_values($named)[1] ?? 0) && matchDeclaredRegimes($jKey, $top)) return $top . '/';
    }

    // Where several titles or codes share a state (Maine's Title 33 and Title 13-B), the designation whose sources
    // cite sections this document actually carries is the document's own.
    $present = [];
    if ($text !== null) {
        foreach (preg_split('/\n/', $text) ?: [] as $line) {
            $token = sectionHeadingTokenAt(trim($line), $jKey);
            if ($token !== '') $present[$token] = true;
        }
    }
    $fits = [];
    $counts = [];
    foreach ((array)(loadRulesJson($jKey, $layer)['sources'] ?? []) as $source) {
        if (!is_array($source)) continue;
        $citation = (string)($source['citation'] ?? '');
        $weight = str_contains((string)($source['url'] ?? ''), $url) ? 10 : 1;
        // A state that cites by act ("765 ILCS 160/1-35") has no section sign; its designation is the act, ending in '/'.
        $acts = citationActs($citation, $jKey);
        if ($acts && matchDeclaredRegimes($jKey, $citation)) {
            $counts[$acts[0] . '/'] = ($counts[$acts[0] . '/'] ?? 0) + $weight;
            continue;
        }
        if (!str_contains($citation, '§') || !matchDeclaredRegimes($jKey, $citation)) continue;
        $designation = trim((string)strstr($citation, '§', true), " ,");
        if ($designation === '' || preg_match_all('/[A-Za-z]/', $designation) < 2) continue;
        $counts[$designation] = ($counts[$designation] ?? 0) + $weight;
        $cited = array_intersect(extractCitedSectionTokens((string)substr($citation, (int)strpos($citation, '§'))), array_keys($present));
        $fits[$designation] = ($fits[$designation] ?? 0) + count($cited);
    }
    uksort($counts, static fn(string $a, string $b): int => [$fits[$b] ?? 0, $counts[$b]] <=> [$fits[$a] ?? 0, $counts[$a]]);
    return (string)(array_key_first($counts) ?? '');
}

/** One citation for a run of adjacent sections: "O.C.G.A. §§ 14-3-851 to 14-3-859", or "765 ILCS 160/1-30 to 1-35" where the designation names an act. */
function documentIngestRunCitation(string $designation, string $first, string $last): string
{
    return str_ends_with($designation, '/') ? $designation . $first . ' to ' . $last : trim($designation . ' §§ ' . $first . ' to ' . $last);
}

/** A section's citation in the state's own form: "765 ILCS 160/1-35" when the designation names an act, else "Ind. Code § 32-25.5-3-3". */
function documentIngestCitation(string $designation, string $token): string
{
    return str_ends_with($designation, '/') ? $designation . $token : trim($designation . ' § ' . $token);
}

/**
 * Sections the document heads, in order, each with its own text up to the next heading.
 *
 * A section number appears several times in a statute document: in the contents list, as a
 * running page header, and once as the real heading. The occurrence kept is the one with the
 * longest body: a contents entry has none, and a cross-reference wrapped onto its own line
 * ("IC 32-25.5-3-10. (4) A violation of...") is a fragment. Bodies under 12 words are not sections. Only sections under one
 * of the state's recorded acts are returned; cross-references to other law are not sections here.
 *
 * @return array<string,string> section number => section text
 */
function documentIngestSegment(string $jKey, string $text, string $designation): array
{
    $lines = preg_split('/\n/', $text) ?: [];
    $headings = [];
    foreach ($lines as $i => $line) {
        $token = sectionHeadingTokenAt(trim($line), $jKey);
        if ($token === '') continue;
        if (!matchDeclaredRegimes($jKey, documentIngestCitation($designation, $token))) continue;
        $headings[] = ['line' => $i, 'token' => $token];
    }

    $sections = [];
    foreach ($headings as $n => $heading) {
        $end = count($lines);
        for ($k = $n + 1; $k < count($headings); $k++) {
            if ($headings[$k]['token'] !== $heading['token']) {
                $end = $headings[$k]['line'];
                break;
            }
        }
        $body = trim(implode("\n", array_slice($lines, $heading['line'], $end - $heading['line'])));
        $words = str_word_count($body);
        if ($words < 12 || $words <= str_word_count($sections[$heading['token']] ?? '')) continue;
        $sections[$heading['token']] = $body;
    }
    return $sections;
}

/**
 * Subjects a section's own text addresses, as topic key => reason. One call reads the section
 * against every candidate subject; documentIngestRead() confirms each answer separately.
 *
 * @return array{topics: array<string,string>, failed: bool}
 */
/**
 * The request for one section. The subjects come first and are the same for every section of a run, so they carry the
 * prompt-cache marker and each later section pays a tenth of the price for them (measured 2026-10-02: 1,681 tokens
 * written once, then read for every following section). Put the section first and nothing would ever be shared. The
 * marker goes on the last block that stays identical, not on the section: top-level automatic caching marks the last
 * block, which here changes every call, and would charge a 25% write premium each time and never read.
 */
function documentIngestClassifyMessages(string $citation, string $text, array $topics): array
{
    $subjects = (string)json_encode(array_map(static fn(array $t): array => ['topic_key' => $t['topic_key'], 'description' => $t['description']], $topics), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $section = (string)json_encode(['citation' => $citation, 'section_text' => mb_substr($text, 0, 4000)], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    return [['role' => 'user', 'content' => [
        ['type' => 'text', 'text' => "Subjects to consider:\n" . $subjects, 'cache_control' => ['type' => 'ephemeral']],
        ['type' => 'text', 'text' => "Section to read:\n" . $section],
    ]]];
}

function documentIngestClassify($client, string $citation, string $text, array $topics): array
{
    $system = implode("\n", [
        'You read one section of a statute and decide which homeowners association governance subjects its own text addresses.',
        'A section addresses a subject only when its text states a rule, duty, right, procedure, deadline or limit on that subject.',
        'A passing mention, a definition used elsewhere, or a cross-reference to another section does not count.',
        'Return one compact JSON object only, with no markdown fences: {"topics":[{"topic_key":"...","reason":"..."}]}.',
        'Use only topic_key values from the list given. reason is one short sentence naming what the section requires.',
        'Return {"topics":[]} when the section addresses none of them.',
    ]);
    $messages = documentIngestClassifyMessages($citation, $text, $topics);

    $calibrator = \HOAKit\AI\AiCallCalibrator::forFlow('source_discovery', $client->resolveEffectiveModel());
    $baseChars = mb_strlen((string)$messages[0]['content'][0]['text']) + mb_strlen((string)$messages[0]['content'][1]['text']);
    $startedAt = microtime(true);
    try {
        $result = $client->createMessage($messages, $system, $calibrator->maxTokens($baseChars, 1.0, 300, 1200));
    } catch (Throwable $e) {
        return ['topics' => [], 'failed' => true];
    }
    $calibrator->record($baseChars, $result, $startedAt, 1);
    if (empty($result['ok'])) return ['topics' => [], 'failed' => true];

    $reply = \HOAKit\AI\AbstractAiClient::extractTextFromResponse($result['response'] ?? null);
    $decoded = aiExtractJsonObject($reply, ['topics']);
    if (!is_array($decoded)) return ['topics' => [], 'failed' => false, 'usage' => aiResultUsage($result)];

    $known = array_flip(array_map(static fn(array $t): string => (string)$t['topic_key'], $topics));
    $out = [];
    foreach ((array)($decoded['topics'] ?? []) as $row) {
        $key = normalizeSourceTopicKey((string)($row['topic_key'] ?? ''));
        if (isset($known[$key])) $out[$key] = trim((string)($row['reason'] ?? ''));
    }
    return ['topics' => $out, 'failed' => false, 'usage' => aiResultUsage($result)];
}

/**
 * Whether a typed-in URL may be fetched by the server: http(s) to a host whose every address is
 * public. Documents already on file are trusted as they are; this guards the free-text box.
 */
function documentIngestUrlAllowed(string $url): bool
{
    $parts = parse_url($url);
    if (!is_array($parts) || !in_array(strtolower((string)($parts['scheme'] ?? '')), ['http', 'https'], true)) return false;
    $host = (string)($parts['host'] ?? '');
    if ($host === '') return false;
    $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);
    if (!$ips) return false;
    foreach ($ips as $ip) {
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) return false;
    }
    return true;
}

/**
 * Documents on file worth reading whole: a PDF, or a page that two or more sources share.
 * Free; nothing is fetched.
 *
 * A link to a spot within a page (#NRS116Sec3103) is the page itself: counted once, and read once, not once per
 * section anchor (Nevada's chapter 116 was on file under ten of them). An archived edition is not current law and
 * is never read as if it were: an address under /archive/ is skipped, and of the same page under several years
 * (crs2015-title-07.pdf, crs2024-title-07.pdf) only the newest is read.
 *
 * @return array<int,array{url:string,sources:int}>
 */
function documentIngestCandidates(string $jKey, string $layer): array
{
    // Grouped by address ignoring case and the year of an edition; the newest edition of a page stands for the group.
    $groups = [];
    foreach ((array)(loadRulesJson($jKey, $layer)['sources'] ?? []) as $i => $source) {
        if (!is_array($source)) continue;
        foreach (array_filter(array_map('trim', explode('|', (string)($source['url'] ?? '')))) as $url) {
            $url = (string)preg_replace('/#.*$/', '', $url);
            if ($url === '' || preg_match('~/archive/~i', $url)) continue;
            $key = (string)preg_replace('/(?:19|20)\d\d/', 'YYYY', strtolower($url));
            $year = preg_match_all('/(?:19|20)\d\d/', $url, $m) ? (int)max($m[0]) : 0;
            $groups[$key]['citing'][$i] = true;
            if (!isset($groups[$key]['url']) || $year > $groups[$key]['year']) {
                $groups[$key]['url'] = $url;
                $groups[$key]['year'] = $year;
            }
        }
    }
    $out = [];
    foreach ($groups as $group) {
        $isPdf = (bool)preg_match('/\.pdf(?:$|[?#])/i', $group['url']);
        if ($isPdf || count($group['citing']) >= 2) $out[] = ['url' => $group['url'], 'sources' => count($group['citing'])];
    }
    usort($out, static fn(array $a, array $b): int => $b['sources'] <=> $a['sources']);
    return $out;
}

/**
 * Judges a document's sections against subjects, recording every answer in $doc (the section index).
 *
 * Each live section is read once per subject: one reading proposes which subjects it addresses, and a
 * second check per proposal confirms it, but only for subjects still wanted (someone lacks a reliable
 * source for them). A section the page check refuses (repealed, heading only, not locatable) is noted
 * and not read. $persist receives the document after each section, so a stopped run loses nothing.
 * At most $maxSections are read in one run; the rest wait for the next.
 *
 * @param array<string,string> $sections section number => current text
 * @param array<string,array>  $definitions topic key => definition, every subject to judge
 * @param string[]             $wantedKeys subjects still wanting a source
 * @return array{doc:array,sections_read:int,confirmed:int,not_on_page:string[],ai_failures:int,deferred:int,unavailable:bool}
 */
function documentIngestJudge(array $doc, array $sections, array $definitions, array $wantedKeys, string $designation, callable $classify, callable $confirm, callable $contains, ?callable $progress = null, ?callable $persist = null, int $maxSections = DOCUMENT_INGEST_MAX_SECTIONS): array
{
    $out = ['doc' => $doc, 'sections_read' => 0, 'confirmed' => 0, 'not_on_page' => [], 'ai_failures' => 0, 'deferred' => 0, 'unavailable' => false, 'usage' => ['input_tokens' => 0, 'output_tokens' => 0, 'cache_read_tokens' => 0, 'cache_write_tokens' => 0]];
    $need = sectionIndexUnexamined($doc, array_keys($definitions));
    $unconfirmed = [];
    foreach (sectionIndexUnconfirmed($doc, $wantedKeys) as $pair) $unconfirmed[$pair['section']][] = $pair['topic_key'];

    $tokens = array_values(array_filter(array_unique(array_merge(array_keys($need), array_keys($unconfirmed))), static fn($t): bool => isset($sections[$t])));
    $attempts = 0;
    $done = 0;
    foreach ($tokens as $token) {
        $done++;
        $text = (string)$sections[$token];
        $citation = documentIngestCitation($designation, $token);
        if ($progress) $progress('Reading ' . $citation . ' (' . $done . ' of ' . count($tokens) . ')…', $done, count($tokens));
        $record = $out['doc']['sections'][$token];

        if (isset($need[$token])) {
            if ($out['sections_read'] >= $maxSections) {
                $out['deferred']++;
                continue;
            }
            $check = $contains($citation);
            $record['page'] = ['contains' => !empty($check['contains']), 'reason' => (string)($check['reason'] ?? ''), 'checked_at' => date('c')];
            if (empty($check['contains'])) {
                $out['not_on_page'][] = $citation . ': ' . (string)($check['reason'] ?? '');
                $out['doc']['sections'][$token] = $record;
                if ($persist) $persist($out['doc']);
                continue;
            }

            $attempts++;
            $proposed = $classify($citation, $text, array_values(array_intersect_key($definitions, array_flip($need[$token]))));
            if (!empty($proposed['failed'])) {
                $out['ai_failures']++;
                // A refusal on the first reading means the service is down; every later one would fail too.
                if ($attempts === 1) {
                    $out['unavailable'] = true;
                    return $out;
                }
                continue;
            }
            $out['sections_read']++;
            foreach (['input_tokens', 'output_tokens', 'cache_read_tokens', 'cache_write_tokens'] as $k) $out['usage'][$k] += (int)($proposed['usage'][$k] ?? 0);
            $record['examined'] = array_values(array_unique(array_merge((array)($record['examined'] ?? []), $need[$token])));
            foreach ((array)($proposed['topics'] ?? []) as $topicKey => $reason) {
                // Only subjects this reading was asked about; an answer already on file is not overwritten.
                if (!in_array($topicKey, $need[$token], true)) continue;
                $record['topics'][$topicKey] = ['verdict' => 'proposed', 'reason' => (string)$reason, 'at' => date('c')];
            }
        }

        foreach ((array)($record['topics'] ?? []) as $topicKey => $judgment) {
            if (($judgment['verdict'] ?? '') !== 'proposed' || !in_array($topicKey, $wantedKeys, true) || !isset($definitions[$topicKey])) continue;
            $verdict = $confirm($definitions[$topicKey], $citation, $text);
            foreach (['input_tokens', 'output_tokens', 'cache_read_tokens', 'cache_write_tokens'] as $k) $out['usage'][$k] += (int)($verdict['usage'][$k] ?? 0);
            if (!empty($verdict['failed'])) {
                $out['ai_failures']++;
                continue;
            }
            $answer = in_array((string)($verdict['matches'] ?? ''), ['yes', 'no', 'uncertain'], true) ? (string)$verdict['matches'] : 'uncertain';
            $record['topics'][$topicKey] = ['verdict' => $answer, 'reason' => trim((string)($verdict['reason'] ?? '')) ?: (string)($judgment['reason'] ?? ''), 'at' => date('c')];
            if ($answer === 'yes') $out['confirmed']++;
        }

        $out['doc']['sections'][$token] = $record;
        if ($persist) $persist($out['doc']);
    }
    return $out;
}

/** Saves one document's index record. */
function documentIngestSaveIndex(string $jKey, string $layer, string $url, array $doc): void
{
    sectionIndexUpdate($jKey, $layer, static function (array &$index) use ($url, $doc): bool {
        $index['documents'][$url] = $doc;
        return true;
    });
}

/**
 * Reads the document at $url into the section index and admits what it shows.
 *
 * Every subject is judged against every section, once; the judgments are kept, so a later run, or a
 * subject added later, pays only for what is new. The index is saved whether or not $apply is set,
 * because it holds judgments, not sources: with $apply false nothing is admitted, and the same
 * answers admit for free later. $allTopics also confirms and admits subjects that already have a
 * reliable source. $classify and $confirm are injectable for testing.
 */
function documentIngestRead($client, string $jKey, string $layer, string $url, bool $apply, bool $allTopics = false, ?callable $onProgress = null, ?callable $classify = null, ?callable $confirm = null, ?int $maxSections = null): array
{
    $classify ??= static fn(string $citation, string $text, array $topics): array => documentIngestClassify($client, $citation, $text, $topics);
    $confirm ??= static fn(array $topic, string $citation, string $text): array => verifyFetchedContentMatchesTopic($client, $topic, $citation, $text, 4000);
    $progress = static function (string $activity, int $done, int $total) use ($onProgress): void {
        if ($onProgress) $onProgress($activity, $done, $total);
    };

    $report = ['ok' => false, 'url' => $url, 'sections_found' => 0, 'sections_read' => 0, 'deferred' => 0, 'admitted' => [], 'not_on_page' => [], 'ai_failures' => 0, 'usage' => ['input_tokens' => 0, 'output_tokens' => 0, 'cache_read_tokens' => 0, 'cache_write_tokens' => 0], 'message' => ''];

    $progress('Reading the document…', 0, 1);
    $document = fetchUrlDocument($url);
    if (empty($document['ok'])) return ['message' => 'The document could not be retrieved.'] + $report;

    $designation = documentIngestDesignation($jKey, $layer, $url, (string)$document['text']);
    $sections = documentIngestSegment($jKey, (string)$document['text'], $designation);
    $report['sections_found'] = count($sections);
    if (count($sections) < DOCUMENT_INGEST_MIN_SECTIONS) {
        // Recorded so a discovery run does not fetch the same contents page again; sectionIndexOwesWork() lets it expire.
        documentIngestSaveIndex($jKey, $layer, $url, ['read_at' => date('c'), 'designation' => $designation, 'sections' => [], 'too_few' => count($sections)]);
        return ['message' => count($sections) . ' section(s) of this state\'s recorded acts were found in the document, too few to be a whole act. Single sections are found by the ordinary search.'] + $report;
    }

    $definitions = [];
    $wanted = [];
    foreach (sourceDiscoveryTopicDefinitions() as $topic) {
        $definitions[$topic['topic_key']] = $topic;
        if ($allTopics || empty(sourceDiscoveryExistingRegistration($jKey, $layer, $topic['topic_key'])['registered_reliable'])) $wanted[] = $topic['topic_key'];
    }

    // A section a person rejected stays rejected; reading it again is not new evidence.
    $personRejected = [];
    foreach ((array)(loadRulesJson($jKey, $layer)['sources'] ?? []) as $source) {
        if (!is_array($source) || (string)($source['admission_status'] ?? '') !== 'rejected') continue;
        if (str_starts_with((string)($source['admission_rejected_by'] ?? ''), 'auto')) continue;
        $personRejected[sourceExtractPrimarySectionToken((string)($source['citation'] ?? ''))] = true;
    }
    $readable = array_diff_key($sections, $personRejected);
    // A section another document already judged is not judged again; only ones this document already holds stay.
    $own = (array)(sectionIndexLoad($jKey, $layer)['documents'][$url]['sections'] ?? []);
    $elsewhere = array_diff_key(sectionIndexJudgedElsewhere(sectionIndexLoad($jKey, $layer), $url, array_keys($definitions)), $own);
    $readable = array_diff_key($readable, $elsewhere);
    $report['covered_elsewhere'] = count($sections) - count($readable) - count($personRejected);

    $now = date('c');
    $doc = sectionIndexUpdate($jKey, $layer, static function (array &$index) use ($url, $readable, $designation, $now): array {
        $index['documents'][$url] = sectionIndexMergeDocument((array)($index['documents'][$url] ?? []), $readable, $designation, $now);
        return $index['documents'][$url];
    });
    if (!is_array($doc)) return ['message' => 'The section index could not be saved.'] + $report;

    $tier = sourceAuthorityTierForUrl($url);
    $host = (string)(parse_url($url, PHP_URL_HOST) ?: $url);
    $judged = documentIngestJudge(
        $doc,
        $readable,
        $definitions,
        $wanted,
        $designation,
        $classify,
        $confirm,
        static fn(string $citation): array => verifyCandidateContainsSection($url, $citation),
        $progress,
        static function (array $updated) use ($jKey, $layer, $url): void {
            documentIngestSaveIndex($jKey, $layer, $url, $updated);
        },
        $maxSections ?? DOCUMENT_INGEST_MAX_SECTIONS
    );
    $doc = $judged['doc'];
    $report = array_merge($report, array_intersect_key($judged, array_flip(['sections_read', 'deferred', 'not_on_page', 'ai_failures', 'usage'])));
    if ($judged['unavailable']) return ['message' => 'The AI service could not be reached, so nothing was read.'] + $report;

    // Sections next to each other that all address one subject are admitted as one source ("§§ 14-3-851 to 14-3-859").
    $owedByTopic = [];
    foreach (sectionIndexAdmissionOwed($doc, $wanted) as $pair) $owedByTopic[$pair['topic_key']][$pair['section']] = true;
    $units = [];
    foreach ($owedByTopic as $topicKey => $set) {
        foreach (sectionIndexRuns(array_keys(sectionIndexLiveSections($doc)), $set, DOCUMENT_INGEST_MIN_RUN) as $tokens) $units[] = ['topic_key' => (string)$topicKey, 'tokens' => $tokens];
    }

    foreach ($units as $unit) {
        $tokens = $unit['tokens'];
        $topicKey = $unit['topic_key'];
        $citation = count($tokens) > 1
            ? documentIngestRunCitation($designation, $tokens[0], (string)end($tokens))
            : documentIngestCitation($designation, $tokens[0]);
        $why = (string)($doc['sections'][$tokens[0]]['topics'][$topicKey]['reason'] ?? '');
        if (count($tokens) > 1) $why = 'Each of ' . count($tokens) . ' adjacent sections addresses the subject. ' . $why;
        if (!$apply) {
            $report['admitted'][] = ['citation' => $citation, 'topic_key' => $topicKey, 'reason' => $why];
            continue;
        }

        $check = verifyCandidateContainsSection($url, $citation);
        $ok = false;
        if (!empty($check['contains'])) {
            $write = addAdmittedDiscoveredSource($jKey, $layer, [
                'confidence' => 0.8,
                'governs_topic' => 'yes',
                'notes' => 'Found by reading the whole document at ' . $host . '.',
            ], [
                'citation' => $citation,
                'url' => $url,
                'confidence' => 0.8,
                'coverage' => 'full',
                'reasons' => ['Read section by section from the whole document; the section\'s own text addresses the subject: ' . $why],
            ], $topicKey, $check + [
                'url' => $url,
                'citation_claimed' => $citation,
                'authority_tier' => $tier,
                'topic_match' => 'yes',
                'topic_match_reason' => $why,
                'method' => 'document_read',
            ]);
            $ok = !empty($write['ok']);
            if ($ok) {
                recordTopicDiscoveryStatus($jKey, $layer, $topicKey, [
                    'status' => 'admitted',
                    'reason_code' => 'admitted',
                    'citation' => $citation,
                    'authority_tier' => $tier,
                    'reasons' => ['Found by reading the whole document at ' . $host . '.'],
                ]);
                $report['admitted'][] = ['citation' => $citation, 'topic_key' => $topicKey, 'reason' => $why];
            }
        }
        foreach ($tokens as $token) {
            $doc['sections'][$token]['topics'][$topicKey]['admission'] = ['ok' => $ok, 'at' => date('c'), 'reason' => $ok ? '' : (string)($check['reason'] ?? 'Not admitted.')]
                + (count($tokens) > 1 ? ['consolidated_into' => $citation] : []);
        }
    }
    if ($apply) {
        documentIngestSaveIndex($jKey, $layer, $url, $doc);
    }

    $subjects = count(array_unique(array_column($report['admitted'], 'topic_key')));
    $report['ok'] = true;
    $report['message'] = sprintf(
        '%d section(s) of %d read%s; %d subject(s) %s by %d section(s).',
        $report['sections_read'],
        $report['sections_found'],
        $report['deferred'] ? ', ' . $report['deferred'] . ' left for the next run' : '',
        $subjects,
        $apply ? 'now covered' : 'would be covered (nothing admitted; the readings are kept)',
        count(array_unique(array_column($report['admitted'], 'citation')))
    );
    return $report;
}

/**
 * Reads every document on file that still owes work, before a search pays to look for the same law
 * subject by subject. A document that is fully indexed owes nothing, so this costs nothing until a
 * subject is added, a section's text changes, or an admission is outstanding.
 *
 * @return array<int,array> one documentIngestRead() report per document read
 */
function documentIngestReadPending($client, string $jKey, string $layer, ?callable $onProgress = null, int $budget = DOCUMENT_INGEST_PENDING_BUDGET): array
{
    $index = sectionIndexLoad($jKey, $layer);
    $topicKeys = [];
    $wanted = [];
    foreach (sourceDiscoveryTopicDefinitions() as $topic) {
        $topicKeys[] = $topic['topic_key'];
        if (empty(sourceDiscoveryExistingRegistration($jKey, $layer, $topic['topic_key'])['registered_reliable'])) $wanted[] = $topic['topic_key'];
    }

    $reports = [];
    foreach (documentIngestCandidates($jKey, $layer) as $candidate) {
        $doc = (array)($index['documents'][$candidate['url']] ?? []);
        if (!sectionIndexOwesWork($doc, $topicKeys, $wanted)) continue;
        $report = documentIngestRead($client, $jKey, $layer, $candidate['url'], true, false, $onProgress, null, null, $budget);
        $reports[] = $report;
        if (str_contains((string)$report['message'], 'AI service could not be reached')) break;
        $budget -= (int)$report['sections_read'];
        if ($budget <= 0) break;
    }
    return $reports;
}

/**
 * What reading every document on file would cost, without paying it: each document is fetched and cut into
 * sections (free), and sections not yet judged against every subject are counted. An upper bound: the page check
 * that refuses repealed or heading-only sections runs only when a section is read.
 *
 * @return array<int,array{url:string,sources:int,sections:int,unjudged:int,note:string}>
 */
function documentIngestPlan(string $jKey, string $layer): array
{
    $index = sectionIndexLoad($jKey, $layer);
    $topicKeys = array_column(sourceDiscoveryTopicDefinitions(), 'topic_key');
    $out = [];
    foreach (documentIngestCandidates($jKey, $layer) as $candidate) {
        $row = ['url' => $candidate['url'], 'sources' => $candidate['sources'], 'sections' => 0, 'unjudged' => 0, 'note' => ''];
        $document = fetchUrlDocument($candidate['url']);
        if (empty($document['ok'])) {
            $out[] = ['note' => 'could not be retrieved'] + $row;
            continue;
        }
        $designation = documentIngestDesignation($jKey, $layer, $candidate['url'], (string)$document['text']);
        $sections = documentIngestSegment($jKey, (string)$document['text'], $designation);
        $row['sections'] = count($sections);
        if (count($sections) < DOCUMENT_INGEST_MIN_SECTIONS) {
            $out[] = ['note' => 'too few sections to read whole'] + $row;
            continue;
        }
        $own = (array)($index['documents'][$candidate['url']]['sections'] ?? []);
        $sections = array_diff_key($sections, array_diff_key(sectionIndexJudgedElsewhere($index, $candidate['url'], $topicKeys), $own));
        $doc = sectionIndexMergeDocument((array)($index['documents'][$candidate['url']] ?? []), $sections, $designation, date('c'));
        $row['unjudged'] = count(sectionIndexUnexamined($doc, $topicKeys));
        $out[] = $row;
    }
    return $out;
}

if (PHP_SAPI === 'cli' && isset($argv[0]) && realpath($argv[0]) === __FILE__) {
    $options = ['jurisdiction' => '', 'url' => '', 'apply' => false, 'all' => false, 'coverage' => false, 'plan' => false, 'layer' => 'system'];
    foreach (array_slice($argv, 1) as $arg) {
        if (str_starts_with($arg, '--jurisdiction=')) $options['jurisdiction'] = trim(substr($arg, 15));
        if (str_starts_with($arg, '--url=')) $options['url'] = trim(substr($arg, 6));
        if ($arg === '--apply') $options['apply'] = true;
        if ($arg === '--all-topics') $options['all'] = true;
        if ($arg === '--coverage') $options['coverage'] = true;
        if ($arg === '--plan') $options['plan'] = true;
    }
    if ($options['jurisdiction'] === '') {
        fwrite(STDERR, "Usage: --jurisdiction=us/xx [--coverage] [--plan] [--url=URL [--apply] [--all-topics]]\nWithout --url, lists documents on file (free); --coverage reports what the section index knows (free); --plan fetches each document and counts the sections still to judge (free). With --url, COSTS MONEY for anything not yet judged.\n");
        exit(1);
    }
    if ($options['plan']) {
        $total = 0;
        foreach (documentIngestPlan($options['jurisdiction'], $options['layer']) as $row) {
            $total += $row['unjudged'];
            printf("%4d section(s)  %4d to judge  %2d source(s)  %s%s\n", $row['sections'], $row['unjudged'], $row['sources'], $row['url'], $row['note'] !== '' ? '  [' . $row['note'] . ']' : '');
        }
        printf("%d section reading(s) would be paid for, at most; a discovery run reads up to %d per state, and stops reading at about $%d for the whole run.\n", $total, DOCUMENT_INGEST_PENDING_BUDGET, DOCUMENT_INGEST_RUN_BUDGET_USD);
        exit(0);
    }
    if ($options['coverage']) {
        $index = sectionIndexLoad($options['jurisdiction'], $options['layer']);
        $keys = array_column(sourceDiscoveryTopicDefinitions(), 'topic_key');
        foreach ((array)$index['documents'] as $url => $doc) printf("%3d section(s)  %s\n", count(sectionIndexLiveSections((array)$doc)), $url);
        foreach (sectionIndexCoverage($index, $keys) as $topicKey => $state) printf("  %-14s %s\n", $state, $topicKey);
        exit(0);
    }
    if ($options['url'] === '') {
        foreach (documentIngestCandidates($options['jurisdiction'], $options['layer']) as $c) printf("%3d source(s)  %s\n", $c['sources'], $c['url']);
        exit(0);
    }

    $client = makeConfiguredAiClient('', (int)(sourceDiscoveryPolicy()['request_timeout_secs'] ?? 15));
    $report = documentIngestRead($client, $options['jurisdiction'], $options['layer'], $options['url'], $options['apply'], $options['all'], static function (string $activity): void {
        fwrite(STDERR, "\r" . str_pad(mb_substr($activity, 0, 90), 90));
    });
    fwrite(STDERR, "\n");
    echo $report['message'], "\n";
    foreach ($report['admitted'] as $row) printf("  %-28s %-40s %s\n", $row['citation'], $row['topic_key'], mb_substr($row['reason'], 0, 90));
    if ($report['not_on_page']) echo "Not usable on the page:\n  ", implode("\n  ", array_slice($report['not_on_page'], 0, 20)), "\n";
    if ($report['ai_failures']) echo $report['ai_failures'], " AI request(s) failed.\n";
    $usage = (array)($report['usage'] ?? []);
    if (!empty($usage['input_tokens'])) {
        $sections = max(1, (int)$report['sections_read']);
        $usd = estimateAiSpendUsd((int)$usage['input_tokens'], (int)$usage['output_tokens'], 0, (string)$client->resolveEffectiveModel());
        printf("Used %d input and %d output tokens, %s (%s per section read).\n", $usage['input_tokens'], $usage['output_tokens'], formatApproxSpend($usd), '$' . number_format($usd / $sections, 4));
    }
    exit($report['ok'] ? 0 : 1);
}
