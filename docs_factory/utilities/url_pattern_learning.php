<?php

/**
 * Learns a jurisdiction's official link pattern and proves it before anything relies on it.
 *
 * A pattern does two jobs. Discovery uses it to try the official page first, where a wrong
 * pattern only wastes a fetch. Existence checks use it to decide that a cited section is not in
 * the code, where a wrong pattern edits a citation. The second job is why proof is strict: the
 * old single held-out test passed Oregon's ors0{chapter}, which builds ors0100.html for
 * chapter 100, and Connecticut's one-link pattern, which hard-coded chapter 828.
 *
 * The division of labour matches the rest of source maintenance. The free learner, or one AI
 * call when the learner cannot, PROPOSES a template and optionally a chapter-index template.
 * urlPatternProve() DISPOSES, using only page fetches:
 *   1. It builds a working page for unseen citations spread across chapters.
 *   2. A made-up section in a real chapter must not display.
 *   3. A whole-chapter page must list the sections it is used for.
 *   4. A chapter index must list the tested sections and not the made-up one.
 * Only a proven pattern is used for existence (sourcePatternExistenceMode()), and only for the
 * chapters it was proven on unless it held across two or more.
 *
 * Each attempt is recorded in official_url_patterns.json with the evidence count it saw, and is
 * not repeated until the jurisdiction has more official links to learn from.
 */

require_once __DIR__ . '/legal_maint.php';

/** Placeholders a proposed template may use; each is filled by sourceCitationUrlTokens(). */
function urlPatternAllowedPlaceholders(): array
{
    return ['section', 'section_squashed', 'tail', 'tail_squashed', 'chapter', 'chapter_padded3', 'head', 'head_padded', 'code', 'title'];
}

/** Placeholders a chapter-index template may use; filled by sourceRenderChapterIndexTemplate(). */
function urlPatternAllowedIndexPlaceholders(): array
{
    return ['chapter', 'chapter_padded3', 'parent'];
}

/** Official citation/URL pairs whose page screened ok, one per source. */
function urlPatternOfficialPairs(array $rules): array
{
    $pairs = [];
    foreach ((array)($rules['sources'] ?? []) as $source) {
        if (!is_array($source) || (string)($source['admission_status'] ?? '') === 'rejected') continue;
        $citation = trim((string)($source['citation'] ?? ''));
        if ($citation === '' || sourceExtractPrimarySectionToken($citation) === '') continue;
        foreach (array_filter(array_map('trim', explode('|', (string)($source['url'] ?? '')))) as $url) {
            if (!sourceDiscoveryIsLikelyOfficialHost((string)(parse_url($url, PHP_URL_HOST) ?: ''))) continue;
            $status = (string)($source['link_url_status'][$url]['status'] ?? ($source['link_status'] ?? ''));
            if ($status !== 'ok') continue;
            $pairs[] = ['citation' => $citation, 'url' => $url];
            break;
        }
    }
    return $pairs;
}

/**
 * Splits pairs into training and unseen tests, holding one test out of every chapter so a
 * pattern tied to a single chapter meets a citation from another.
 *
 * @return array{0:array,1:array} [training, tests]
 */
function urlPatternSplitPairs(array $pairs): array
{
    $byChapter = [];
    foreach ($pairs as $pair) {
        $chapter = strtolower(sourceSectionChapter(sourceExtractPrimarySectionToken((string)$pair['citation'])));
        $byChapter[$chapter][] = $pair;
    }

    $training = [];
    $tests = [];
    foreach ($byChapter as $chapterPairs) {
        $tests[] = array_pop($chapterPairs);
        foreach ($chapterPairs as $pair) $training[] = $pair;
    }
    while (count($tests) < 2 && count($training) > 3) $tests[] = array_pop($training);
    return [$training, array_slice($tests, 0, 6)];
}

/** A section with the same chapter and shape as $section but a number no code uses. */
function urlPatternFakeSection(string $section): string
{
    $bare = (string)preg_replace('/(?:\s*\([0-9a-zA-Z]{1,4}\))+$/', '', trim($section));
    return preg_match('/^(.*[.\-])(\d+)[A-Za-z]?$/', $bare, $m)
        ? $m[1] . str_repeat('9', max(5, strlen($m[2]) + 2))
        : '';
}

/**
 * The free proof. $contains and $pageText are injectable so the rules can be tested without
 * network access; by default they are the real containment gate and a real fetch.
 *
 * @return array{passed:bool,reasons:array,tests:array,proven_chapters:array,chapter_wide:bool,index_passed:bool,checked_at:string}
 */
function urlPatternProve(array $entry, array $tests, ?callable $contains = null, ?callable $pageText = null): array
{
    $contains ??= static fn(string $url, string $citation): bool => !empty(verifyCandidateContainsSection($url, $citation)['contains']);
    $pageCache = [];
    $fetch = $pageText ?? static function (string $url): string {
        $document = fetchUrlDocument($url, sourceValidationPolicy()['fetch_retry_timeout_secs']);
        return !empty($document['ok']) ? (string)($document['text'] ?? '') : '';
    };
    $read = static function (string $url) use (&$pageCache, $fetch): string {
        if (!array_key_exists($url, $pageCache)) $pageCache[$url] = (string)$fetch($url);
        return $pageCache[$url];
    };

    $result = [
        'passed' => false,
        'reasons' => [],
        'tests' => [],
        'proven_chapters' => [],
        'chapter_wide' => false,
        'index_passed' => false,
        'checked_at' => date('c'),
    ];
    $template = trim((string)($entry['template'] ?? ''));
    if ($template === '') {
        $result['reasons'][] = 'No pattern was proposed.';
        return $result;
    }
    if (count($tests) < 2) {
        $result['reasons'][] = 'Fewer than two unseen citations were available to test the pattern against.';
        return $result;
    }

    $chapters = [];
    $allWide = true;
    $built = [];
    foreach ($tests as $test) {
        $section = sourceExtractPrimarySectionToken((string)$test['citation']);
        $url = sourceRenderOfficialUrlTemplate($template, (string)$test['citation']);
        $passed = $url !== '' && $contains($url, '§ ' . $section);
        $result['tests'][] = ['citation' => (string)$test['citation'], 'section' => $section, 'url' => $url, 'passed' => $passed];
        if (!$passed) {
            $result['reasons'][] = 'The pattern did not build a page displaying ' . $section . ($url === '' ? '.' : ' (' . $url . ').');
            return $result;
        }
        $chapter = strtolower(sourceSectionChapter($section));
        if ($chapter !== '') $chapters[$chapter] = true;
        $built[] = ['section' => $section, 'url' => $url];
        if (!sourceOfficialUrlIsChapterWide($url, $section)) $allWide = false;
    }
    $result['proven_chapters'] = array_keys($chapters);

    // A page that "displays" a section no code has is echoing the address, not showing law.
    // Any test whose number has a shape to imitate will do: Maine's held-out "13-B § 605" has none, "33 § 1603-102" has.
    $fake = '';
    $fakeUrl = '';
    $fakeFrom = 0;
    foreach ($built as $i => $b) {
        $fake = urlPatternFakeSection($b['section']);
        $fakeUrl = $fake === '' ? '' : sourceRenderOfficialUrlTemplate($template, str_replace($b['section'], $fake, (string)$tests[$i]['citation']));
        if ($fakeUrl !== '') {
            $fakeFrom = $i;
            break;
        }
    }
    if ($fakeUrl === '') {
        $result['reasons'][] = 'No made-up section could be built to check the pattern against.';
        return $result;
    }
    if ($contains($fakeUrl, '§ ' . $fake)) {
        $result['reasons'][] = 'A made-up section (' . $fake . ') displayed as though it were real, so the site answers any address.';
        return $result;
    }

    if ($allWide) {
        foreach ($built as $i => $b) {
            $listing = sourceParseChapterIndexSections($read((string)preg_replace('/#.*$/', '', $b['url'])), sourceSectionChapter($b['section']), false);
            if (
                sourceSectionExistenceInIndex($listing, $b['section']) !== 'exists'
                || ($i === $fakeFrom && sourceSectionExistenceInIndex($listing, $fake) !== 'absent')
            ) {
                $allWide = false;
                break;
            }
        }
    }
    $result['chapter_wide'] = $allWide;

    $indexTemplate = trim((string)($entry['index_template'] ?? ''));
    if ($indexTemplate !== '') {
        $indexOk = true;
        foreach ($built as $i => $b) {
            $indexUrl = sourceRenderChapterIndexTemplate($indexTemplate, $b['section']);
            $listing = $indexUrl === '' ? [] : sourceParseChapterIndexSections($read($indexUrl), sourceSectionChapter($b['section']), false);
            if (
                sourceSectionExistenceInIndex($listing, $b['section']) !== 'exists'
                || ($i === $fakeFrom && sourceSectionExistenceInIndex($listing, $fake) !== 'absent')
            ) {
                $indexOk = false;
                $result['reasons'][] = 'The chapter index did not list ' . $b['section'] . ', so it is not used.';
                break;
            }
        }
        $result['index_passed'] = $indexOk;
    }

    $result['passed'] = true;
    return $result;
}

/**
 * Checks a proposal's shape before it is tested: known placeholders only, and addresses on the
 * jurisdiction's own official host, so a proposal cannot point existence checks elsewhere.
 *
 * @return array{template:string,index_template:string}
 */
function urlPatternValidateProposal(array $proposal, string $host): array
{
    $host = strtolower($host);
    $check = static function (string $template, array $allowed) use ($host): string {
        $template = trim($template);
        if ($template === '' || !preg_match_all('/\{([a-z0-9_]+)\}/', $template, $m)) return '';
        if (array_diff($m[1], $allowed)) return '';
        $sample = (string)preg_replace('/\{[a-z0-9_]+\}/', 'x', $template);
        $proposedHost = strtolower((string)(parse_url($sample, PHP_URL_HOST) ?: ''));
        if ($proposedHost === '' || ($proposedHost !== $host && !str_ends_with($proposedHost, '.' . $host) && !str_ends_with($host, '.' . $proposedHost))) return '';
        return $template;
    };
    return [
        'template' => $check((string)($proposal['template'] ?? ''), urlPatternAllowedPlaceholders()),
        'index_template' => $check((string)($proposal['index_template'] ?? ''), urlPatternAllowedIndexPlaceholders()),
    ];
}

/** One AI call proposing a link template and chapter-index template from working examples. */
function urlPatternProposeWithAi($client, string $jKey, string $label, array $examples, string $host, string $knownTemplate = ''): array
{
    $system = implode("\n", [
        'You work out how a legislature\'s official website addresses individual statute sections.',
        'You are given citations with the working official URL for each, and the pieces each citation breaks into.',
        'Return one compact JSON object only, with no markdown fences and no commentary.',
        'Use exactly these keys: template, index_template, notes.',
        $knownTemplate !== ''
            ? 'The section template is already proven. Return it unchanged as template; your task is index_template.'
            : 'template is a URL pattern that rebuilds EVERY example URL exactly when its placeholders are filled with that example\'s pieces.',
        'Use only these placeholders in template: {' . implode('}, {', urlPatternAllowedPlaceholders()) . '}.',
        'Text that is the same in every example, such as an edition year, stays as literal text; it is not a placeholder.',
        'index_template is the URL of an official page showing EVERY section number of one chapter, whether as a table of contents or as the chapter\'s full text, using only {' . implode('}, {', urlPatternAllowedIndexPlaceholders()) . '}. {parent} is everything before a section\'s last separator. A page listing only part of a chapter does not qualify.',
        'Search only the given host. Set index_template to "" unless you retrieved such a page and it lists the chapter\'s sections.',
        'Never guess. If the examples do not determine one pattern, set template to "".',
    ]);
    $user = json_encode([
        'jurisdiction' => $label,
        'official_host' => $host,
        'proven_template' => $knownTemplate,
        'examples' => array_map(static fn(array $pair): array => [
            'citation' => (string)$pair['citation'],
            'url' => (string)$pair['url'],
            'pieces' => sourceCitationUrlTokens((string)$pair['citation']),
        ], array_slice($examples, 0, 12)),
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    $policy = sourceDiscoveryPolicy();
    $tool = [
        'type' => (string)$policy['web_search_tool_version'],
        'name' => 'web_search',
        'max_uses' => 2,
        'allowed_callers' => ['direct'],
        'allowed_domains' => [$host],
    ];

    $calibrator = \HOAKit\AI\AiCallCalibrator::forFlow('source_search', $client->resolveEffectiveModel());
    $baseChars = mb_strlen((string)$user);
    $startedAt = microtime(true);
    try {
        // Same budget as the source search: a search result can exhaust a smaller one before any answer is written.
        $result = $client->createMessageWithTools([['role' => 'user', 'content' => (string)$user]], $system, $calibrator->maxTokens($baseChars, 2.0, 1500, 4000), [$tool]);
    } catch (Throwable $e) {
        return ['template' => '', 'index_template' => '', 'notes' => 'The AI request failed: ' . $e->getMessage(), 'input_tokens' => 0, 'output_tokens' => 0, 'search_requests' => 0];
    }
    $calibrator->record($baseChars, $result, $startedAt, 1);

    $usage = [
        'input_tokens' => (int)($result['input_tokens'] ?? 0),
        'output_tokens' => (int)($result['output_tokens'] ?? 0),
        'search_requests' => (int)($result['web_search_requests'] ?? 0),
    ];
    if (empty($result['ok'])) {
        return ['template' => '', 'index_template' => '', 'notes' => 'The AI request failed: ' . (string)($result['error'] ?? '')] + $usage;
    }

    $text = \HOAKit\AI\AbstractAiClient::extractTextFromResponse($result['response'] ?? null);
    $text = trim((string)preg_replace('/^```(?:json)?\s*|\s*```$/i', '', trim($text)));
    $decoded = json_decode($text, true);
    if (!is_array($decoded) && preg_match('/\{.*\}/s', $text, $m)) $decoded = json_decode($m[0], true);
    if (!is_array($decoded)) {
        return ['template' => '', 'index_template' => '', 'notes' => 'The AI response could not be read: ' . mb_substr(trim((string)$text), 0, 300)] + $usage;
    }

    $valid = urlPatternValidateProposal($decoded, $host);
    $notes = mb_substr(trim((string)($decoded['notes'] ?? '')), 0, 400);
    foreach (['template', 'index_template'] as $field) {
        $raw = trim((string)($decoded[$field] ?? ''));
        if ($raw !== '' && $valid[$field] === '') $notes .= ' [Refused ' . $field . ' ' . $raw . ': unknown placeholder or another host.]';
    }
    return $valid + ['notes' => trim($notes)] + $usage;
}

/**
 * Learns, proves and records a jurisdiction's link pattern: learner first, then one AI call if
 * the learner cannot produce a proven pattern or one usable for existence checks. Skipped when
 * a hand-written builder exists, the state is gated, or the evidence has not grown since the
 * last attempt.
 *
 * @return array{status:string,detail:string,entry:array,usage:array}
 */
function urlPatternEnsure($client, string $jKey, string $layer, bool $apply, bool $allowAi, bool $force = false): array
{
    $jKey = strtolower(trim($jKey));
    $usage = ['input_tokens' => 0, 'output_tokens' => 0, 'search_requests' => 0];
    $done = static function (string $status, string $detail, array $entry = []) use (&$usage): array {
        return ['status' => $status, 'detail' => $detail, 'entry' => $entry, 'usage' => $usage];
    };

    if (isset(sourceOfficialUrlBuilders()[$jKey])) return $done('hand_built', 'A hand-written link builder is on file.');

    $rules = loadRulesJson($jKey, $layer);
    if (jurisdictionAuthorityPreference($jKey, $rules) === 'secondary_only') {
        return $done('gated', 'This state\'s official site cannot be verified, so its sources come from a code publisher.');
    }

    $pairs = urlPatternOfficialPairs($rules);
    $patterns = loadSourceInferredUrlPatterns();
    $existing = is_array($patterns[$jKey] ?? null) ? $patterns[$jKey] : [];
    $existingProof = is_array($existing['proof'] ?? null) ? $existing['proof'] : [];
    $existingUsable = !empty($existingProof['passed']) && (!empty($existingProof['chapter_wide']) || !empty($existingProof['index_passed']));
    // A free-only attempt that fell short is not settled for a caller that may use AI.
    $settled = !$force && (int)($existing['attempt']['evidence'] ?? -1) >= count($pairs)
        && ($existingUsable || !empty($existing['attempt']['ai_used']) || !$allowAi);
    if ($settled) {
        return $done('settled', 'Already attempted with this many official links; tried again once more are on file.', $existing);
    }
    if (count($pairs) < 5) {
        return $done('too_few_links', 'Only ' . count($pairs) . ' working official link(s) are on file; 5 are needed to learn and test a pattern.');
    }

    // Each official host is learned separately: Florida's links split evenly between
    // leg.state.fl.us, whose paths carry a hundreds folder, and flsenate.gov, which does not.
    $byHost = [];
    foreach ($pairs as $pair) {
        $byHost[strtolower((string)(parse_url((string)$pair['url'], PHP_URL_HOST) ?: ''))][] = $pair;
    }
    uasort($byHost, static fn(array $a, array $b): int => count($b) <=> count($a));

    $usable = static fn(?array $p): bool => $p !== null && !empty($p['passed']) && (!empty($p['chapter_wide']) || !empty($p['index_passed']));
    $best = null;
    foreach ($byHost as $hostKey => $hostPairs) {
        if (count($hostPairs) < 5) continue;
        [$hostTraining, $hostTests] = urlPatternSplitPairs($hostPairs);
        $inferred = sourceInferUrlTemplateFromPairs($hostTraining);
        $candidate = ['host' => $hostKey, 'training' => $hostTraining, 'tests' => $hostTests, 'entry' => [], 'proof' => null];
        if ($inferred['template'] !== '' && (int)$inferred['support'] >= 3) {
            $candidate['entry'] = ['template' => $inferred['template'], 'support' => (int)$inferred['support'], 'method' => 'inferred_from_stored_official_urls'];
            $candidate['proof'] = urlPatternProve($candidate['entry'], $hostTests);
        }
        $rank = static fn(?array $c): int => $c === null ? -1 : ($usable($c['proof']) ? 2 : (!empty($c['proof']['passed']) ? 1 : 0));
        if ($rank($candidate) > $rank($best)) $best = $candidate;
        if ($usable($candidate['proof'])) break;
    }
    if ($best === null) {
        return $done('too_few_links', 'No single official site has the 5 working links needed to learn and test a pattern.');
    }

    $training = $best['training'];
    $tests = $best['tests'];
    $entry = $best['entry'];
    $proof = $best['proof'];

    $usableForExistence = $proof !== null && !empty($proof['passed']) && (!empty($proof['chapter_wide']) || !empty($proof['index_passed']));
    $aiUsed = false;
    if (!$usableForExistence && $allowAi && $client !== null) {
        $host = (string)$best['host'];
        $label = (string)($rules['jurisdiction_label'] ?? $jKey);
        $learnedPassed = $proof !== null && !empty($proof['passed']);
        // Mixed examples (Florida's links span three edition years) make a proven template look
        // inconsistent to the AI, so it sees only the examples that template rebuilds exactly.
        $examples = $training;
        if ($learnedPassed) {
            $normalize = static fn(string $u): string => strtolower(rtrim(trim($u), '/'));
            $examples = array_values(array_filter($training, static fn(array $p): bool =>
            $normalize(sourceRenderOfficialUrlTemplate((string)$entry['template'], (string)$p['citation'])) === $normalize((string)$p['url'])));
        }
        $ai = urlPatternProposeWithAi($client, $jKey, $label, $examples ?: $training, $host, $learnedPassed ? (string)$entry['template'] : '');
        $aiUsed = true;
        foreach (['input_tokens', 'output_tokens', 'search_requests'] as $k) $usage[$k] += (int)($ai[$k] ?? 0);

        $candidate = $learnedPassed ? $entry : ['template' => (string)$ai['template'], 'method' => 'proposed_by_ai'];
        if ((string)$ai['index_template'] !== '') $candidate['index_template'] = (string)$ai['index_template'];
        if ((string)$ai['notes'] !== '') $candidate['ai_notes'] = (string)$ai['notes'];
        if (trim((string)($candidate['template'] ?? '')) !== '') {
            $candidateProof = urlPatternProve($candidate, $tests);
            if (!empty($candidateProof['passed'])) {
                $entry = $candidate;
                $proof = $candidateProof;
            } elseif ($proof === null) {
                $proof = $candidateProof;
            }
        }
    }

    $proof ??= ['passed' => false, 'reasons' => ['No consistent pattern could be inferred from the stored links.'], 'checked_at' => date('c')];
    $attempt = ['on' => date('c'), 'evidence' => count($pairs), 'ai_used' => $aiUsed];
    $record = !empty($proof['passed'])
        ? $entry + ['human_confirmed' => false, 'proof' => $proof, 'attempt' => $attempt]
        : array_merge($existing, ['proof' => $proof, 'attempt' => $attempt]);

    if ($apply) {
        $patterns[$jKey] = $record;
        saveSourceInferredUrlPatterns($patterns);
        appendAuditLog('urlPatternLearned', [
            'jurisdiction' => $jKey,
            'passed' => !empty($proof['passed']),
            'template' => (string)($record['template'] ?? ''),
            'index_template' => (string)($record['index_template'] ?? ''),
            'chapter_wide' => !empty($proof['chapter_wide']),
            'index_passed' => !empty($proof['index_passed']),
            'ai_used' => $aiUsed,
            'reasons' => (array)($proof['reasons'] ?? []),
        ]);
    }

    $mode = !empty($proof['passed'])
        ? (!empty($proof['index_passed']) ? 'index' : (!empty($proof['chapter_wide']) ? 'whole-chapter page' : 'discovery only'))
        : '';
    return $done(
        !empty($proof['passed']) ? 'passed' : 'failed',
        !empty($proof['passed'])
            ? 'Proven across ' . count((array)$proof['proven_chapters']) . ' chapter(s); usable for existence checks via: ' . $mode . '.'
            : implode(' ', (array)($proof['reasons'] ?? [])),
        $record
    );
}
