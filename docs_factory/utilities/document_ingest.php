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

const DOCUMENT_INGEST_MAX_SECTIONS = 150;
// Below this a document is a single section's page, which topic-first discovery already handles.
const DOCUMENT_INGEST_MIN_SECTIONS = 5;

/**
 * The code designation this state's own sources cite with ("Ind. Code"), preferring sources on
 * the same document. Citations are built as "designation § section" so they match the rest.
 */
function documentIngestDesignation(string $jKey, string $layer, string $url): string
{
    $counts = [];
    foreach ((array)(loadRulesJson($jKey, $layer)['sources'] ?? []) as $source) {
        if (!is_array($source)) continue;
        $citation = (string)($source['citation'] ?? '');
        if (!str_contains($citation, '§') || !matchDeclaredRegimes($jKey, $citation)) continue;
        $designation = trim((string)strstr($citation, '§', true), " ,.");
        if ($designation === '' || !preg_match('/[A-Za-z]{2,}/', $designation)) continue;
        $weight = str_contains((string)($source['url'] ?? ''), $url) ? 10 : 1;
        $counts[$designation] = ($counts[$designation] ?? 0) + $weight;
    }
    arsort($counts);
    return (string)(array_key_first($counts) ?? '');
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
        $token = sectionHeadingTokenAt(trim($line));
        if ($token === '') continue;
        if (!matchDeclaredRegimes($jKey, trim($designation . ' § ' . $token))) continue;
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
    $user = json_encode([
        'citation' => $citation,
        'section_text' => mb_substr($text, 0, 4000),
        'subjects' => array_map(static fn(array $t): array => ['topic_key' => $t['topic_key'], 'description' => $t['description']], $topics),
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    $calibrator = \HOAKit\AI\AiCallCalibrator::forFlow('source_discovery', $client->resolveEffectiveModel());
    $baseChars = mb_strlen((string)$user);
    $startedAt = microtime(true);
    try {
        $result = $client->createMessage([['role' => 'user', 'content' => (string)$user]], $system, $calibrator->maxTokens($baseChars, 1.0, 300, 1200));
    } catch (Throwable $e) {
        return ['topics' => [], 'failed' => true];
    }
    $calibrator->record($baseChars, $result, $startedAt, 1);
    if (empty($result['ok'])) return ['topics' => [], 'failed' => true];

    $reply = \HOAKit\AI\AbstractAiClient::extractTextFromResponse($result['response'] ?? null);
    if (preg_match('/\{.*\}/s', $reply, $m)) $reply = $m[0];
    $decoded = json_decode($reply, true);
    if (!is_array($decoded)) return ['topics' => [], 'failed' => false];

    $known = array_flip(array_map(static fn(array $t): string => (string)$t['topic_key'], $topics));
    $out = [];
    foreach ((array)($decoded['topics'] ?? []) as $row) {
        $key = normalizeSourceTopicKey((string)($row['topic_key'] ?? ''));
        if (isset($known[$key])) $out[$key] = trim((string)($row['reason'] ?? ''));
    }
    return ['topics' => $out, 'failed' => false];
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
 * @return array<int,array{url:string,sources:int}>
 */
function documentIngestCandidates(string $jKey, string $layer): array
{
    $byUrl = [];
    foreach ((array)(loadRulesJson($jKey, $layer)['sources'] ?? []) as $source) {
        if (!is_array($source)) continue;
        foreach (array_filter(array_map('trim', explode('|', (string)($source['url'] ?? '')))) as $url) {
            $byUrl[$url] = ($byUrl[$url] ?? 0) + 1;
        }
    }
    $out = [];
    foreach ($byUrl as $url => $count) {
        $isPdf = (bool)preg_match('/\.pdf(?:$|[?#])/i', (string)$url);
        if ($isPdf || $count >= 2) $out[] = ['url' => (string)$url, 'sources' => $count];
    }
    usort($out, static fn(array $a, array $b): int => $b['sources'] <=> $a['sources']);
    return $out;
}

/**
 * Which subjects each section addresses: one reading per section proposes, a second check per
 * proposal confirms, and only a confirmed "yes" counts. Sections the page check refuses (repealed,
 * heading only) are not read at all. Writes nothing.
 *
 * @return array{pairs: array, sections_read: int, not_on_page: string[], ai_failures: int, unavailable: bool}
 */
function documentIngestPairs(array $sections, array $definitions, string $designation, callable $classify, callable $confirm, callable $contains, ?callable $progress = null): array
{
    $out = ['pairs' => [], 'sections_read' => 0, 'not_on_page' => [], 'ai_failures' => 0, 'unavailable' => false];
    $done = 0;
    foreach ($sections as $token => $text) {
        $done++;
        $citation = trim($designation . ' § ' . $token);
        if ($progress) $progress('Reading ' . $citation . ' (' . $done . ' of ' . count($sections) . ')…', $done, count($sections));

        $check = $contains($citation);
        if (empty($check['contains'])) {
            $out['not_on_page'][] = $citation . ': ' . (string)($check['reason'] ?? '');
            continue;
        }
        $out['sections_read']++;

        $proposed = $classify($citation, (string)$text, array_values($definitions));
        if (!empty($proposed['failed'])) {
            $out['ai_failures']++;
            // A refusal on the first section means the service is down; every later one would fail too.
            if ($out['sections_read'] === 1) return ['unavailable' => true] + $out;
            continue;
        }

        foreach ((array)($proposed['topics'] ?? []) as $topicKey => $reason) {
            if (!isset($definitions[$topicKey])) continue;
            $verdict = $confirm($definitions[$topicKey], $citation, (string)$text);
            if (!empty($verdict['failed'])) {
                $out['ai_failures']++;
                continue;
            }
            if ((string)($verdict['matches'] ?? '') !== 'yes') continue;
            $out['pairs'][] = [
                'citation' => $citation,
                'topic_key' => (string)$topicKey,
                'reason' => trim((string)($verdict['reason'] ?? '')) ?: (string)$reason,
                'check' => $check,
            ];
        }
    }
    return $out;
}

/**
 * Reads the document at $url and admits every section whose text addresses a subject.
 *
 * $allTopics false limits the reading to subjects with no reliable source yet. With $apply false
 * the AI still reads (that is the cost) but nothing is written, so the report shows what would be.
 * $classify and $confirm are injectable for testing.
 */
function documentIngestRead($client, string $jKey, string $layer, string $url, bool $apply, bool $allTopics = false, ?callable $onProgress = null, ?callable $classify = null, ?callable $confirm = null): array
{
    $classify ??= static fn(string $citation, string $text, array $topics): array => documentIngestClassify($client, $citation, $text, $topics);
    $confirm ??= static fn(array $topic, string $citation, string $text): array => verifyFetchedContentMatchesTopic($client, $topic, $citation, $text, 4000);
    $progress = static function (string $activity, int $done, int $total) use ($onProgress): void {
        if ($onProgress) $onProgress($activity, $done, $total);
    };

    $report = ['ok' => false, 'url' => $url, 'sections_found' => 0, 'sections_read' => 0, 'admitted' => [], 'not_on_page' => [], 'ai_failures' => 0, 'message' => ''];

    $progress('Reading the document…', 0, 1);
    $document = fetchUrlDocument($url);
    if (empty($document['ok'])) return ['message' => 'The document could not be retrieved.'] + $report;

    $designation = documentIngestDesignation($jKey, $layer, $url);
    $sections = documentIngestSegment($jKey, (string)$document['text'], $designation);
    $report['sections_found'] = count($sections);
    if (count($sections) < DOCUMENT_INGEST_MIN_SECTIONS) {
        if ($apply) documentIngestRecordRead($jKey, $layer, $url, count($sections), 0);
        return ['message' => count($sections) . ' section(s) of this state\'s recorded acts were found in the document, too few to be a whole act. Single sections are found by the ordinary search.'] + $report;
    }
    if (count($sections) > DOCUMENT_INGEST_MAX_SECTIONS) $sections = array_slice($sections, 0, DOCUMENT_INGEST_MAX_SECTIONS, true);

    $definitions = [];
    foreach (sourceDiscoveryTopicDefinitions() as $topic) {
        if (!$allTopics && !empty(sourceDiscoveryExistingRegistration($jKey, $layer, $topic['topic_key'])['registered_reliable'])) continue;
        $definitions[$topic['topic_key']] = $topic;
    }
    if (!$definitions) return ['ok' => true, 'message' => 'Every subject already has a reliable source, so there was nothing to look for.'] + $report;

    // A section a person rejected stays rejected; reading it again is not new evidence.
    $personRejected = [];
    foreach ((array)(loadRulesJson($jKey, $layer)['sources'] ?? []) as $source) {
        if (!is_array($source) || (string)($source['admission_status'] ?? '') !== 'rejected') continue;
        if (str_starts_with((string)($source['admission_rejected_by'] ?? ''), 'auto')) continue;
        $personRejected[sourceExtractPrimarySectionToken((string)($source['citation'] ?? ''))] = true;
    }

    $tier = sourceAuthorityTierForUrl($url);
    $host = (string)(parse_url($url, PHP_URL_HOST) ?: $url);
    $plan = documentIngestPairs(
        array_diff_key($sections, $personRejected),
        $definitions,
        $designation,
        $classify,
        $confirm,
        static fn(string $citation): array => verifyCandidateContainsSection($url, $citation),
        $progress
    );
    $report = array_merge($report, array_intersect_key($plan, array_flip(['sections_read', 'not_on_page', 'ai_failures'])));
    if (!empty($plan['unavailable'])) return ['message' => 'The AI service could not be reached, so nothing was read.'] + $report;

    foreach ($plan['pairs'] as $pair) {
        [$citation, $topicKey, $why] = [$pair['citation'], $pair['topic_key'], $pair['reason']];
        if ($apply) {
            $write = addAdmittedDiscoveredSource($jKey, $layer, [
                'confidence' => 0.8,
                'governs_topic' => 'yes',
                'notes' => 'Found by reading the whole document at ' . $host . '.',
            ], [
                'citation' => $citation,
                'url' => $url,
                'confidence' => 0.8,
                'coverage' => 'full',
                'reasons' => ['Read section by section from the whole document; this section\'s own text addresses the subject: ' . $why],
            ], $topicKey, $pair['check'] + [
                'url' => $url,
                'citation_claimed' => $citation,
                'authority_tier' => $tier,
                'topic_match' => 'yes',
                'topic_match_reason' => $why,
                'method' => 'document_read',
            ]);
            if (empty($write['ok'])) continue;
            recordTopicDiscoveryStatus($jKey, $layer, $topicKey, [
                'status' => 'admitted',
                'reason_code' => 'admitted',
                'citation' => $citation,
                'authority_tier' => $tier,
                'reasons' => ['Found by reading the whole document at ' . $host . '.'],
            ]);
        }
        $report['admitted'][] = ['citation' => $citation, 'topic_key' => $topicKey, 'reason' => $why];
    }

    $subjects = count(array_unique(array_column($report['admitted'], 'topic_key')));
    if ($apply) documentIngestRecordRead($jKey, $layer, $url, $report['sections_found'], count($report['admitted']));
    $report['ok'] = true;
    $report['message'] = sprintf(
        '%s %d section(s) of %d found; %d subject(s) %s by %d section(s).',
        $apply ? 'Read' : 'Read (nothing saved)',
        $report['sections_read'],
        $report['sections_found'],
        $subjects,
        $apply ? 'now covered' : 'would be covered',
        count(array_unique(array_column($report['admitted'], 'citation')))
    );
    return $report;
}

/** Notes that a document was read, so searches do not pay to read it again. */
function documentIngestRecordRead(string $jKey, string $layer, string $url, int $sectionsFound, int $admitted): void
{
    $rules = loadRulesJson($jKey, $layer);
    if (!$rules) return;
    $rules['documents_read'][$url] = ['read_at' => date('c'), 'sections_found' => $sectionsFound, 'pairs_admitted' => $admitted];
    $base = $layer === 'system' ? systemBase() : authorBase();
    if ($base !== '') @file_put_contents($base . '/jurisdictions/' . $jKey . '/rules.json', json_encode($rules, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
}

/**
 * Reads every document on file that has not been read yet, before a search pays to look for the
 * same law subject by subject. A document is read once; a law change in it is caught by screening.
 *
 * @return array<int,array> one documentIngestRead() report per document read
 */
function documentIngestReadPending($client, string $jKey, string $layer, ?callable $onProgress = null): array
{
    $read = (array)(loadRulesJson($jKey, $layer)['documents_read'] ?? []);
    $reports = [];
    foreach (documentIngestCandidates($jKey, $layer) as $candidate) {
        if (isset($read[$candidate['url']])) continue;
        $report = documentIngestRead($client, $jKey, $layer, $candidate['url'], true, false, $onProgress);
        $reports[] = $report;
        if (str_contains((string)$report['message'], 'AI service could not be reached')) break;
    }
    return $reports;
}

if (PHP_SAPI === 'cli' && isset($argv[0]) && realpath($argv[0]) === __FILE__) {
    $options = ['jurisdiction' => '', 'url' => '', 'apply' => false, 'all' => false, 'layer' => 'system'];
    foreach (array_slice($argv, 1) as $arg) {
        if (str_starts_with($arg, '--jurisdiction=')) $options['jurisdiction'] = trim(substr($arg, 15));
        if (str_starts_with($arg, '--url=')) $options['url'] = trim(substr($arg, 6));
        if ($arg === '--apply') $options['apply'] = true;
        if ($arg === '--all-topics') $options['all'] = true;
    }
    if ($options['jurisdiction'] === '') {
        fwrite(STDERR, "Usage: --jurisdiction=us/xx [--url=URL [--apply] [--all-topics]]\nWithout --url, lists documents on file (free). With --url, COSTS MONEY.\n");
        exit(1);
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
    exit($report['ok'] ? 0 : 1);
}
