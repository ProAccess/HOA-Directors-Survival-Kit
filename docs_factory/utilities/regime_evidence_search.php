<?php

/**
 * Finds the missing scope passage for a declared act, so confirming a state's governing acts
 * does not stop at a gap only a developer could fill.
 *
 * The bootstrap asks about association TYPES (condominium, planned community, cooperative), so
 * it never looks for an act declared for another reason. North Carolina's Unit Ownership Act,
 * the older condominium act, stayed without evidence for exactly that reason, which blocked the
 * whole state and left the operator with no next step.
 *
 * The division of labour is the same as everywhere else here. One AI search per act PROPOSES a
 * section, a page and a sentence; code DISPOSES: the section must belong to that act and the
 * sentence must appear on the official page (checkRegimeEvidence()). Every attempt is recorded
 * on the act, found or not, so none is paid for twice.
 */

require_once __DIR__ . '/regime_registry.php';

/** Official domains to search: those configured for the state, else its most-used official hosts. */
function regimeEvidenceDomains(string $jKey, array $rules): array
{
    $domains = jurisdictionSearchDomains($jKey, $rules);
    if ($domains) return $domains;

    $hosts = [];
    foreach ((array)($rules['sources'] ?? []) as $source) {
        foreach (array_filter(array_map('trim', explode('|', (string)($source['url'] ?? '')))) as $url) {
            $host = strtolower((string)(parse_url($url, PHP_URL_HOST) ?: ''));
            if ($host !== '' && sourceDiscoveryIsLikelyOfficialHost($host)) $hosts[$host] = ($hosts[$host] ?? 0) + 1;
        }
    }
    arsort($hosts);
    return array_slice(array_keys($hosts), 0, 2);
}

/** One AI search for the provision of a named act that says what it governs. */
function regimeEvidenceProposeWithAi($client, string $place, array $node, array $domains, bool $anyPublisher = false): array
{
    $label = trim((string)($node['label'] ?? $node['key'] ?? ''));
    $system = implode("\n", [
        'You find, in a named statute, the provision stating what that statute applies to.',
        $anyPublisher
            ? 'Use the web search tool. The official legislature pages could not be used, so also search publishers of this jurisdiction\'s code whose pages show the full section text, such as law.onecle.com or codes.findlaw.com.'
            : 'Use the web search tool. Search official government and legislative sources only.',
        'Report only what the pages you actually retrieved say. Never supply a citation, URL or quotation from memory.',
        'Return one compact JSON object only, with no markdown fences and no commentary.',
        'Use exactly these keys: section, url, quote, notes.',
        'section is the citation of the single section, in this jurisdiction\'s own format, stating which property, communities or associations the act governs, or how property becomes subject to it.',
        'url must display that section. quote must be a VERBATIM sentence or clause copied from that page establishing what the act governs. The quote will be checked against the page.',
        'The section must belong to the act named, not to another act, even a related one.',
        'If you cannot find such a provision on a page you retrieved, return empty strings for section, url and quote, and say why in notes.',
    ]);
    $user = json_encode([
        'jurisdiction' => $place,
        'act' => $label,
        'act_citation' => regimeCleanCitationPrefix((string)($node['citation_prefix'] ?? ''))['text'],
        'applies_when' => (string)($node['applies_when'] ?? ''),
        'official_domains' => $anyPublisher ? [] : array_values($domains),
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    $policy = sourceDiscoveryPolicy();
    $tool = ['type' => (string)$policy['web_search_tool_version'], 'name' => 'web_search', 'max_uses' => (int)$policy['max_searches_per_topic'], 'allowed_callers' => ['direct']];
    if ($domains && !$anyPublisher) $tool['allowed_domains'] = array_values($domains);

    $calibrator = \HOAKit\AI\AiCallCalibrator::forFlow('source_search', $client->resolveEffectiveModel());
    $baseChars = mb_strlen((string)$user);
    $startedAt = microtime(true);
    try {
        $result = $client->createMessageWithTools([['role' => 'user', 'content' => (string)$user]], $system, $calibrator->maxTokens($baseChars, 2.0, 1500, 4000), [$tool]);
    } catch (Throwable $e) {
        return ['section' => '', 'url' => '', 'quote' => '', 'notes' => 'The AI request failed: ' . $e->getMessage(), 'ai_failed' => true, 'input_tokens' => 0, 'output_tokens' => 0, 'search_requests' => 0];
    }
    $calibrator->record($baseChars, $result, $startedAt, 1);

    $usage = [
        'input_tokens' => (int)($result['input_tokens'] ?? 0),
        'output_tokens' => (int)($result['output_tokens'] ?? 0),
        'search_requests' => (int)($result['web_search_requests'] ?? 0),
    ];
    $text = !empty($result['ok']) ? \HOAKit\AI\AbstractAiClient::extractTextFromResponse($result['response'] ?? null) : '';
    $decoded = preg_match('/\{.*\}/s', (string)$text, $m) ? json_decode($m[0], true) : null;
    if (!is_array($decoded)) {
        return ['section' => '', 'url' => '', 'quote' => '', 'notes' => empty($result['ok']) ? 'The AI request failed.' : 'The AI response could not be read.', 'ai_failed' => empty($result['ok']), 'ai_unreadable' => !empty($result['ok'])] + $usage;
    }
    return [
        'section' => trim((string)($decoded['section'] ?? '')),
        'url' => trim((string)($decoded['url'] ?? '')),
        'quote' => trim((string)($decoded['quote'] ?? '')),
        'notes' => mb_substr(trim((string)($decoded['notes'] ?? '')), 0, 400),
    ] + $usage;
}

/**
 * The first few sections of an act, where scope provisions sit: from a hyphenated range
 * (47-200 to 47-295 gives 47-200, 47-201...), a dotted chapter prefix (34.07 gives 34.07.010,
 * 34.07.005...) or a bare chapter prefix (47A gives 47A-1, 47A-2...).
 */
function regimeOpeningSectionCandidates(array $node): array
{
    $candidates = [];
    $range = regimeParseCitationRange((string)($node['citation_prefix'] ?? ''));
    if ($range && !regimeRangeIsNumeric($range)) {
        $start = regimeSectionParts((string)$range['min']);
        if ($start) for ($i = 0; $i < 6; $i++) $candidates[] = $start['stem'] . '-' . ($start['num'] + $i);
    }
    foreach ((array)($node['match']['section_prefixes'] ?? []) as $prefix) {
        $prefix = rtrim(trim((string)$prefix), '.-');
        if (preg_match('/^\d+[A-Za-z]?\.\d+[A-Za-z]?$/', $prefix)) {
            foreach (['010', '005', '020', '030', '040', '050'] as $tail) $candidates[] = $prefix . '.' . $tail;
        } elseif (preg_match('/^\d+[A-Za-z]?$/', $prefix)) {
            for ($i = 1; $i <= 6; $i++) $candidates[] = $prefix . '-' . $i;
        }
    }
    return array_slice(array_values(array_unique($candidates)), 0, 8);
}

/**
 * Free first: reads an act's opening sections through the state's own official link pattern
 * and our fetcher, then asks for the scope sentence from that real text. Needs no web search,
 * so it works where a search cannot read the site, as with Alaska's statute viewer.
 */
function regimeEvidenceScanOpeningSections($client, string $jKey, array $node): array
{
    $out = ['section' => '', 'url' => '', 'quote' => '', 'notes' => '', 'input_tokens' => 0, 'output_tokens' => 0];
    $read = [];
    foreach (regimeOpeningSectionCandidates($node) as $section) {
        $url = sourceOfficialUrlForCitation($jKey, '§ ' . $section);
        if ($url === '') continue;
        $excerpt = (string)(verifyCandidateContainsSection($url, '§ ' . $section)['excerpt'] ?? '');
        if ($excerpt === '') continue;
        $heading = mb_substr(trim((string)preg_replace('/\s+/', ' ', $excerpt)), 0, 140);
        $read[] = [
            'section' => $section,
            'url' => $url,
            'excerpt' => $excerpt,
            'scope' => (bool)preg_match('/\b(purpose\w*|scope|applicab\w*|application|coverage|creat\w*|establish\w*|submission|submit\w*)\b/i', $heading)
        ];
    }
    if (!$read) {
        $out['notes'] = 'The act\'s opening sections could not be read through an official link pattern.';
        return $out;
    }

    usort($read, static fn(array $a, array $b): int => (int)$b['scope'] <=> (int)$a['scope']);
    foreach (array_slice($read, 0, 4) as $candidate) {
        $picked = regimeEvidenceSelectQuote($client, $candidate['section'], $candidate['excerpt']);
        $out['input_tokens'] += $picked['input_tokens'];
        $out['output_tokens'] += $picked['output_tokens'];
        if ($picked['quote'] === '') continue;
        return ['section' => '§ ' . $candidate['section'], 'url' => $candidate['url'], 'quote' => $picked['quote'], 'notes' => 'Found by reading the act\'s opening sections.']
            + ['input_tokens' => $out['input_tokens'], 'output_tokens' => $out['output_tokens']];
    }
    $out['notes'] = 'None of the act\'s opening sections that could be read states what it governs.';
    return $out;
}

/**
 * Picks the scope sentence from section text we fetched ourselves. Used when the AI named the
 * right section but its own search could not read the page, as with Alaska's statute viewer,
 * which our specialized fetcher reads and a web search does not. No web search is needed.
 */
function regimeEvidenceSelectQuote($client, string $section, string $excerpt): array
{
    $system = implode("\n", [
        'You select the one sentence in a statute section that states what the statute applies to, or how property or associations become subject to it.',
        'Return one compact JSON object only, with exactly one key: quote.',
        'quote must be copied VERBATIM from the supplied section_text, or be exactly "" if no sentence there states what the statute applies to.',
        'Never paraphrase, and never return a sentence that is not present in section_text.',
    ]);
    $user = json_encode(['section' => $section, 'section_text' => mb_substr($excerpt, 0, 4000)], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $calibrator = \HOAKit\AI\AiCallCalibrator::forFlow('source_search', $client->resolveEffectiveModel());
    $baseChars = mb_strlen((string)$user);
    $startedAt = microtime(true);
    try {
        $result = $client->createMessage([['role' => 'user', 'content' => (string)$user]], $system, $calibrator->maxTokens($baseChars, 1.0, 300, 900));
    } catch (Throwable $e) {
        return ['quote' => '', 'input_tokens' => 0, 'output_tokens' => 0];
    }
    $calibrator->record($baseChars, $result, $startedAt, 1);
    $text = !empty($result['ok']) ? \HOAKit\AI\AbstractAiClient::extractTextFromResponse($result['response'] ?? null) : '';
    $decoded = preg_match('/\{.*\}/s', (string)$text, $m) ? json_decode($m[0], true) : null;
    // A plain message call carries usage only inside the raw response.
    $usage = (array)($result['response']['usage'] ?? []);
    return [
        'quote' => is_array($decoded) ? trim((string)($decoded['quote'] ?? '')) : '',
        'input_tokens' => (int)($result['input_tokens'] ?? $usage['input_tokens'] ?? 0),
        'output_tokens' => (int)($result['output_tokens'] ?? $usage['output_tokens'] ?? 0),
    ];
}

/**
 * Turns a proposal into an evidence record, or explains why not. The section must fall under
 * the act it is evidence for, and the quote must be on the page. When the proposed page fails,
 * the jurisdiction's own official link for that section is tried. $matches and $check are
 * injectable for testing.
 *
 * @return array{record:array,reason:string}
 */
function regimeEvidenceVerify(string $jKey, array $node, array $proposal, ?callable $matches = null, ?callable $check = null): array
{
    $matches ??= static fn(string $j, string $citation): array => matchDeclaredRegimes($j, $citation);
    $check ??= static fn(array $record): array => checkRegimeEvidence($record);

    $key = (string)($node['key'] ?? '');
    $section = trim((string)($proposal['section'] ?? ''));
    $quote = trim((string)($proposal['quote'] ?? ''));
    if ($section === '' || $quote === '') {
        return ['record' => [], 'reason' => (string)($proposal['notes'] ?? '') !== '' ? (string)$proposal['notes'] : 'No provision was proposed.'];
    }
    $authority = str_contains($section, '§') || preg_match('/[A-Za-z]{2,}/', $section) ? $section : '§ ' . $section;
    if (!in_array($key, $matches($jKey, $authority), true)) {
        return ['record' => [], 'reason' => 'The proposed section ' . $section . ' does not belong to this act.'];
    }

    $urls = array_values(array_unique(array_filter([trim((string)($proposal['url'] ?? '')), sourceOfficialUrlForCitation($jKey, $authority)])));
    $last = 'No page was proposed for the section.';
    $lastStatus = '';
    foreach ($urls as $url) {
        $record = ['claim' => (string)($node['label'] ?? $key), 'authority' => $authority, 'url' => $url, 'quote' => $quote];
        $verdict = $check($record);
        if ((string)($verdict['status'] ?? '') === 'ok') {
            return ['record' => $record + [
                'checked_on' => date('Y-m-d'),
                'proposed_by' => 'regime_evidence_search.php (AI proposed; quote confirmed on the page)',
                'authority_tier' => sourceDiscoveryIsLikelyOfficialHost((string)(parse_url($url, PHP_URL_HOST) ?: '')) ? 'official' : 'secondary',
                'verification' => $verdict,
            ], 'reason' => ''];
        }
        $lastStatus = (string)($verdict['status'] ?? '');
        $last = 'The quote was not found on ' . $url . ' (' . (string)($verdict['detail'] ?? $verdict['status'] ?? '') . ').';
    }
    // A page that did not answer says nothing about the act, unlike one that was read and lacked the quote.
    return ['record' => [], 'reason' => $last, 'transient' => $lastStatus === 'unreachable'];
}

/**
 * Searches once for each declared act still owing evidence, records what was found and every
 * attempt, and returns a plain-language log.
 *
 * @return array{searched:int,found:array,not_found:array,log:array,usage:array}
 */
function regimeSearchMissingEvidence($client, string $jKey, bool $apply, ?callable $report = null): array
{
    $out = ['searched' => 0, 'found' => [], 'not_found' => [], 'log' => [], 'usage' => ['input_tokens' => 0, 'output_tokens' => 0, 'search_requests' => 0]];
    $path = regimeRegistryPath();
    $document = json_decode((string)@file_get_contents($path), true);
    $entry = (array)($document['jurisdictions'][$jKey] ?? []);
    $owed = regimeEvidenceSearchOwed($entry);
    if (!$owed) return $out;

    $rules = loadRulesJson($jKey, 'system');
    $place = trim((string)($entry['label'] ?? '')) ?: (string)($rules['jurisdiction_label'] ?? $jKey);
    $domains = regimeEvidenceDomains($jKey, $rules);

    foreach ($owed as $item) {
        $node = (array)$item['node'];
        $label = trim((string)($node['label'] ?? $node['key'] ?? 'this act'));
        if ($report) $report('Reading the opening sections of the ' . $label . ' for where it says what it governs.');
        $out['searched']++;

        $scan = regimeEvidenceScanOpeningSections($client, $jKey, $node);
        $out['usage']['input_tokens'] += (int)$scan['input_tokens'];
        $out['usage']['output_tokens'] += (int)$scan['output_tokens'];
        $verified = $scan['quote'] !== '' ? regimeEvidenceVerify($jKey, $node, $scan) : ['record' => [], 'reason' => (string)$scan['notes']];

        if (empty($verified['record'])) {
            // Proposes, and when the AI named a section without quoting it, reads the section with
            // our own fetcher and chooses the sentence from the real text.
            $propose = static function (bool $anyPublisher) use ($client, $place, $node, $domains, $jKey, &$out): array {
                $proposal = regimeEvidenceProposeWithAi($client, $place, $node, $domains, $anyPublisher);
                foreach (array_keys($out['usage']) as $k) $out['usage'][$k] += (int)($proposal[$k] ?? 0);
                $named = trim((string)$proposal['section']);
                if ($named !== '' && trim((string)$proposal['quote']) === '') {
                    $authority = str_contains($named, '§') || preg_match('/[A-Za-z]{2,}/', $named) ? $named : '§ ' . $named;
                    foreach (array_values(array_unique(array_filter([(string)$proposal['url'], sourceOfficialUrlForCitation($jKey, $authority)]))) as $url) {
                        $excerpt = (string)(verifyCandidateContainsSection($url, $authority)['excerpt'] ?? '');
                        if ($excerpt === '') continue;
                        $picked = regimeEvidenceSelectQuote($client, $named, $excerpt);
                        $out['usage']['input_tokens'] += $picked['input_tokens'];
                        $out['usage']['output_tokens'] += $picked['output_tokens'];
                        if ($picked['quote'] === '') continue;
                        $proposal['quote'] = $picked['quote'];
                        $proposal['url'] = $url;
                        break;
                    }
                }
                return $proposal;
            };

            if ($report) $report('Searching official sources for where the ' . $label . ' says what it governs.');
            $proposal = $propose(false);
            $verified = regimeEvidenceVerify($jKey, $node, $proposal);

            // Same preference as source discovery: official first, a code publisher only when no
            // official page proves the act. us/co's CCIOA could not be read on the legislature's site.
            if (empty($verified['record']) && empty($proposal['ai_failed']) && !empty(sourceDiscoveryPolicy()['publisher_fallback_enabled'])) {
                if ($report) $report('No official page proved it; searching publishers of the state\'s code for the ' . $label . '.');
                $fallback = $propose(true);
                $fallbackVerified = regimeEvidenceVerify($jKey, $node, $fallback);
                if (!empty($fallbackVerified['record']) || empty($fallback['ai_failed'])) {
                    $fallbackVerified['reason'] = empty($fallbackVerified['record'])
                        ? trim((string)$verified['reason'] . ' No code publisher\'s page proved it either: ' . (string)$fallbackVerified['reason'])
                        : '';
                    $proposal = $fallback;
                    $verified = $fallbackVerified;
                } else {
                    // The publisher search never ran, so the act is not settled.
                    $verified['transient'] = true;
                }
            }
        }

        $found = !empty($verified['record']);
        // A search that could not reach the AI has answered nothing; recording it would stop it being owed.
        if (!$found && !empty($proposal['ai_failed'])) {
            $out['log'][] = $label . ': the AI request failed, so nothing was recorded and it will be searched again next time.';
            continue;
        }
        $previous = (array)($node['evidence_search'] ?? []);
        $transient = !$found && (!empty($verified['transient']) || !empty($proposal['ai_unreadable']));
        $attempt = [
            'attempted_on' => date('c'),
            'found' => $found,
            'reason' => $found ? '' : (string)$verified['reason'],
            'version' => REGIME_EVIDENCE_SEARCH_VERSION,
            'transient' => $transient,
            'retries' => !empty($previous['transient']) && (int)($previous['version'] ?? 0) >= REGIME_EVIDENCE_SEARCH_VERSION ? (int)($previous['retries'] ?? 0) + 1 : 0,
            'for_unreadable_proof' => !empty($item['replace_unreadable']),
        ];
        $document['jurisdictions'][$jKey][$item['bucket']][$item['index']]['evidence_search'] = $attempt;
        if ($found) {
            $current = (array)($document['jurisdictions'][$jKey][$item['bucket']][$item['index']]['evidence'] ?? []);
            // A record with no page or quote proves nothing and would keep the act unconfirmed; one
            // whose page cannot be read proves nothing either, so it is kept aside, not deleted.
            if (!empty($item['replace_unreadable'])) {
                $document['jurisdictions'][$jKey][$item['bucket']][$item['index']]['superseded_evidence'] = array_values(array_merge(
                    (array)($document['jurisdictions'][$jKey][$item['bucket']][$item['index']]['superseded_evidence'] ?? []),
                    array_map(static fn($r): array => (array)$r + ['superseded_on' => date('Y-m-d'), 'superseded_because' => 'its page could not be read'], $current)
                ));
                $current = [];
            }
            $kept = array_values(array_filter(
                $current,
                static fn($r): bool => is_array($r) && trim((string)($r['url'] ?? '')) !== '' && trim((string)($r['quote'] ?? '')) !== ''
            ));
            $kept[] = $verified['record'];
            $document['jurisdictions'][$jKey][$item['bucket']][$item['index']]['evidence'] = $kept;
            $out['found'][] = $label;
            $out['log'][] = $label . ': found ' . $verified['record']['authority'] . ' - "' . mb_strimwidth((string)$verified['record']['quote'], 0, 160, '...') . '"';
        } else {
            $out['not_found'][$label] = (string)$verified['reason'];
            $out['log'][] = $label . ': not found. ' . (string)$verified['reason'];
        }
    }

    if ($apply) {
        file_put_contents($path, json_encode($document, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        appendAuditLog('regimeEvidenceSearch', [
            'jurisdiction' => $jKey,
            'found' => $out['found'],
            'not_found' => array_keys($out['not_found']),
        ]);
    }
    return $out;
}
