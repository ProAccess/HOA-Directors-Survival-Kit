<?php

declare(strict_types=1);

/**
 * Exercise retrieval-grounded source discovery for one jurisdiction/topic pair.
 *
 * Purpose:
 *   Runs the real pipeline end to end — official-domain allowlist, web search,
 *   candidate loop, and the deterministic cited-section containment test — and prints
 *   every intermediate decision. Use it to sanity-check search quality and candidate
 *   fallback before running a batch, and to compare the model's claimed citation
 *   against the section actually found on the page.
 *
 *   This spends real money: one web search call per run (plus tokens).
 *
 * Usage:
 *   php docs_factory/utilities/try_source_search.php --jurisdiction=us/co --topic=reserves/study_requirement
 *
 * Options:
 *   --jurisdiction=us/co   Required. Jurisdiction key.
 *   --topic=cat/sub        Required. Topic key.
 *   --no-domain-filter     Search without the official-domain allowlist (for comparison).
 */

require_once __DIR__ . '/legal_maint.php';

$options = ['jurisdiction' => '', 'topic' => '', 'domainFilter' => true];
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--no-domain-filter') {
        $options['domainFilter'] = false;
    } elseif (str_starts_with($arg, '--jurisdiction=')) {
        $options['jurisdiction'] = strtolower(trim(substr($arg, 15)));
    } elseif (str_starts_with($arg, '--topic=')) {
        $options['topic'] = trim(substr($arg, 8));
    } else {
        fwrite(STDERR, "Unknown option: {$arg}\n");
        exit(2);
    }
}

if ($options['jurisdiction'] === '' || $options['topic'] === '') {
    fwrite(STDERR, "Both --jurisdiction and --topic are required.\n");
    exit(2);
}

$rules = loadRulesJson($options['jurisdiction'], 'system');
if (empty($rules)) {
    fwrite(STDERR, "No rules.json for {$options['jurisdiction']}.\n");
    exit(2);
}

$topics = sourceDiscoveryTopicDefinitions([$options['topic']]);
if (empty($topics)) {
    fwrite(STDERR, "Topic not found in manifest: {$options['topic']}\n");
    exit(2);
}
$topic = $topics[0];

$jurisdiction = [
    'key' => $options['jurisdiction'],
    'label' => (string)($rules['jurisdiction_label'] ?? $options['jurisdiction']),
];

$domains = $options['domainFilter'] ? jurisdictionSearchDomains($options['jurisdiction'], $rules) : [];

echo "Jurisdiction : {$jurisdiction['label']} ({$jurisdiction['key']})\n";
echo "Topic        : {$topic['topic_key']}\n";
echo "Description  : " . (string)$topic['description'] . "\n";
echo "Search terms : " . implode(', ', sourceDiscoverySearchTerms((string)$topic['topic_key'], (string)$topic['description'])) . "\n";
echo "Query        : " . buildSourceSearchQuery($jurisdiction, $topic) . "\n";
echo "Domains      : " . (empty($domains) ? '(unrestricted)' : implode(', ', $domains)) . "\n\n";

global $ai_discovery_model;
$client = makeConfiguredAiClient((string)$ai_discovery_model, (int)sourceDiscoveryPolicy()['web_search_timeout_secs']);

$startedAt = microtime(true);
$authorityPreference = jurisdictionAuthorityPreference($options['jurisdiction'], $rules);
$search = runRetrievalSourceSearch($client, $jurisdiction, $topic, $domains, $authorityPreference);
$elapsed = round(microtime(true) - $startedAt, 1);

if (!empty($search['error'])) {
    echo "SEARCH ERROR: {$search['error']}\n";
    exit(1);
}

echo "Search took {$elapsed}s, {$search['search_requests']} search request(s) over "
    . (int)($search['legs'] ?? 0) . " API leg(s), "
    . "{$search['retrieved_count']} page(s) retrieved.\n";
foreach ((array)($search['search_queries'] ?? []) as $qi => $issued) {
    echo '  query ' . ($qi + 1) . ': ' . $issued . "\n";
}
if (!empty($search['parse_error'])) {
    echo "Proposal parse issue: {$search['parse_error']}\n";
}

$proposal = $search['proposal'] ?? [];
$claimedCitation = trim((string)($proposal['citation'] ?? ''));
echo "\n-- Model proposal --\n";
echo "  source_found   : " . (string)($proposal['source_found'] ?? '(none)') . "\n";
echo "  citation       : " . ($claimedCitation !== '' ? $claimedCitation : '(none)') . "\n";
echo "  section_number : " . (string)($proposal['section_number'] ?? '') . "\n";
echo "  url            : " . (string)($proposal['url'] ?? '') . "\n";
echo "  confidence     : " . (string)($proposal['confidence'] ?? '') . "\n";
echo "  notes          : " . (string)($proposal['notes'] ?? '') . "\n";

if ($claimedCitation === '') {
    echo "\nNo citation proposed; nothing to verify.\n";
    exit(0);
}

$policy = sourceDiscoveryPolicy();
$maxCandidates = (int)$policy['max_candidates_per_topic'];

// Mirror the production gate, or this trace reports on candidates discovery would
// never have tried and quietly disagrees with the real run.
$candidates = (array)$search['candidates'];
if ($authorityPreference === 'secondary_only') {
    $before = count($candidates);
    $candidates = array_values(array_filter($candidates, static function (array $candidate): bool {
        $host = (string)(parse_url((string)$candidate['url'], PHP_URL_HOST) ?: '');
        return !sourceDiscoveryIsLikelyOfficialHost($host);
    }));
    echo "\nAuthority preference: secondary_only — skipped " . ($before - count($candidates)) . " official-host candidate(s).\n";
}

// Production builds the publisher's URL from the citation and tries it first; without the
// same step here the trace would show a mirror winning a race production never ran.
if ($authorityPreference !== 'secondary_only') {
    $claimed = (string)($search['proposal']['citation'] ?? '');
    $officialUrl = $claimed === '' ? '' : sourceOfficialUrlForCitation($options['jurisdiction'], $claimed);
    if ($officialUrl !== '') {
        $already = false;
        foreach ($candidates as $candidate) {
            if (strcasecmp(trim((string)($candidate['url'] ?? '')), $officialUrl) === 0) $already = true;
        }
        if (!$already) {
            array_unshift($candidates, ['url' => $officialUrl, 'origin' => 'official_pattern']);
            echo "Official pattern: built " . $officialUrl . " and queued it first.\n";
        }
    }
}

echo "\n-- Candidate loop (max {$maxCandidates}) --\n";
$accepted = null;
$tried = 0;
foreach ($candidates as $candidate) {
    if ($tried >= $maxCandidates) break;
    $tried++;

    $url = (string)$candidate['url'];
    echo "  [{$tried}] ({$candidate['origin']}) {$url}\n";

    $check = verifyCandidateContainsSection($url, $claimedCitation);
    if (!empty($check['contains'])) {
        echo "      PASS  sections found: " . implode(', ', $check['found_sections']) . "\n";
        if (!empty($check['missing_sections'])) {
            echo "            not on this page: " . implode(', ', $check['missing_sections']) . "\n";
        }
        $accepted = ['url' => $url, 'check' => $check, 'origin' => $candidate['origin']];
        break;
    }

    echo "      FAIL  {$check['reason']}\n";
}

echo "\n-- Result --\n";
if ($accepted === null) {
    echo "REJECTED: no candidate page contained the cited section. This is the class of\n";
    echo "source that previously reached a human reviewer.\n";
    exit(1);
}

$check = $accepted['check'];
$pageAge = (string)($search['page_ages'][$accepted['url']] ?? '');
echo "ACCEPTED via {$accepted['origin']}\n";
echo "  url               : {$accepted['url']}\n";
echo "  citation_claimed  : {$claimedCitation}\n";
echo "  sections_observed : " . implode(', ', $check['found_sections']) . "\n";
echo "  content_hash      : " . substr((string)$check['content_hash'], 0, 16) . "\n";
if ($pageAge !== '') {
    echo "  page_age          : {$pageAge}\n";
}
echo "  excerpt opens     : " . mb_strimwidth(preg_replace('/\s+/', ' ', trim((string)$check['excerpt'])), 0, 220, '…') . "\n";

exit(0);
