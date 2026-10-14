<?php

/**
 * Replaces a secondary source's primary link with the state's own official page, when one can be proven.
 *
 * A source found on a code publisher or a law-firm page is admitted as a fallback (see
 * addAdmittedDiscoveredSource), on the understanding that it is upgraded once an official page is
 * reachable. This is that upgrade, and it needs no one to remember to ask:
 *
 *   free pass    a state with an official URL pattern (hand-built, or learned and proven by
 *                url_pattern_learning.php) rebuilds each secondary source's official address and keeps it only if
 *                the page displays the cited section.
 *   probe        a state with no pattern cannot learn one, because learning needs working official links to learn
 *                from. One bounded web search per source finds an official page for that exact citation, and the
 *                same containment gate proves it. Probes are spread across chapters so their proofs also teach the pattern.
 *   learn        once five official links exist, urlPatternEnsure() learns the state's pattern, and the free pass
 *                finishes every remaining source at no cost.
 *
 * A source whose main page the AI excerpt reader disputes (it read the page and the cited section was not there: a bill,
 * a seminar outline, a chapter's contents, another title's section of the same number) is repaired the same way. Its
 * official page must then be confirmed by the AI reader too, and the disputed page is dropped, not kept as an alternate.
 *
 * Every other source keeps the secondary page as an alternate link, and its stored passage is re-recorded as a change of
 * location, not an amendment. What was tried is remembered per source (`official_upgrade`): a free check repeats
 * only when the state's pattern changes, a paid probe at most once a year.
 */

require_once __DIR__ . '/legal_maint.php';
require_once __DIR__ . '/url_pattern_learning.php';
// The free pass reads the state's section index (sectionIndexLoad); the web app had loaded it elsewhere, so only the
// command line failed without it.
require_once __DIR__ . '/section_index.php';

const OFFICIAL_UPGRADE_RECHECK_DAYS = 365;
const OFFICIAL_UPGRADE_PROBES_PER_RUN = 8;
const OFFICIAL_UPGRADE_MISSES_TO_SETTLE = 3;

/** Which version of a state's pattern a free check used: 'builder', the learned pattern's attempt date, or '' for none. */
function officialUpgradePatternStamp(string $jKey): string
{
    if (isset(sourceOfficialUrlBuilders()[$jKey])) return 'builder';
    $entry = loadSourceInferredUrlPatterns()[$jKey] ?? [];
    return trim((string)($entry['template'] ?? '')) === '' ? '' : (string)($entry['attempt']['on'] ?? 'learned');
}

/** True when the link ends at a whole chapter, title, article or part and does not name the cited section. */
function officialUpgradeIsChapterLevel(string $url, string $citation): bool
{
    $section = sourceExtractPrimarySectionToken($citation);
    $path = (string)(parse_url($url, PHP_URL_PATH) ?: '');
    $squash = static fn(string $s): string => strtolower((string)preg_replace('/[^a-z0-9]/i', '', $s));
    if ($section === '' || str_contains($squash($path . (string)(parse_url($url, PHP_URL_FRAGMENT) ?: '')), $squash($section))) return false;
    return (bool)preg_match('~/(?:chapter|title|article|part)[-_]?[\dA-Za-z.]+/?$~i', $path);
}

/** Whether $url is already the source's primary page, ignoring case, a trailing slash and a session token. */
function officialUpgradeSameUrl(string $url, string $sourceUrls): bool
{
    $norm = static fn(string $u): string => strtolower(rtrim(sourceUrlStripSessionToken(trim($u)), '/'));
    return $norm($url) === $norm(explode('|', $sourceUrls)[0]);
}

/** Pages of a source the AI excerpt reader disputes, that no person has said to keep. */
function officialUpgradeDisputedUrls(array $source): array
{
    return array_values(array_unique(array_column(aiExcerptOpenDisputes($source), 'url')));
}

/**
 * Admitted sources whose primary link is not an official site, is only a chapter's contents page (when
 * $withContentsPages), or is a page the AI excerpt reader disputes.
 */
function officialUpgradeCandidates(array $sources, bool $withContentsPages = false): array
{
    $out = [];
    foreach ($sources as $index => $source) {
        if (!is_array($source) || (string)($source['admission_status'] ?? '') === 'rejected') continue;
        if (sourceExtractPrimarySectionToken((string)($source['citation'] ?? '')) === '') continue;
        $primary = trim(explode('|', (string)($source['url'] ?? ''))[0]);
        $chapterLevel = $withContentsPages && officialUpgradeIsChapterLevel($primary, (string)($source['citation'] ?? ''));
        $disputed = in_array($primary, officialUpgradeDisputedUrls($source), true);
        if (sourceAuthorityTierForUrl((string)($source['url'] ?? '')) !== 'secondary' && !$chapterLevel && !$disputed) continue;
        $out[(int)$index] = $source;
    }
    return $out;
}

function officialUpgradeOlderThanRecheck(string $when, int $now): bool
{
    $at = strtotime($when);
    return $at === false || $at < $now - OFFICIAL_UPGRADE_RECHECK_DAYS * 86400;
}

/** Whether a free check is owed: a pattern exists that this source has not yet been tried against. */
function officialUpgradeFreeDue(array $source, string $patternStamp, int $now): bool
{
    if ($patternStamp === '') return false;
    $memory = (array)($source['official_upgrade'] ?? []);
    return ($memory['pattern_on'] ?? '') !== $patternStamp || officialUpgradeOlderThanRecheck((string)($memory['free_checked_at'] ?? ''), $now);
}

/** Whether a paid probe is owed: never probed, or last probed over a year ago. */
function officialUpgradeProbeDue(array $source, int $now): bool
{
    $memory = (array)($source['official_upgrade'] ?? []);
    return officialUpgradeOlderThanRecheck((string)($memory['probe_checked_at'] ?? ''), $now);
}

/**
 * Sources the paid search for an official page may try now, by index: candidates not searched in the past year, in a state
 * not already settled as having official pages the search cannot find (OFFICIAL_UPGRADE_MISSES_TO_SETTLE misses in the
 * year, and no pattern to build them from). With $disputedOnly, only sources whose main page the AI reader disputes: the
 * health check searches for those, so a person is not asked about a page software can replace.
 *
 * @return array<int,array>
 */
function officialUpgradeSearchDue(array $sources, string $patternStamp, int $now, bool $disputedOnly = false): array
{
    if (officialUpgradeSearchMisses($sources, $now) >= OFFICIAL_UPGRADE_MISSES_TO_SETTLE && $patternStamp === '') return [];
    $due = [];
    foreach (officialUpgradeCandidates($sources) as $index => $source) {
        if (!officialUpgradeProbeDue($source, $now)) continue;
        if ($disputedOnly && !in_array(trim(explode('|', (string)($source['url'] ?? ''))[0]), officialUpgradeDisputedUrls($source), true)) continue;
        $due[(int)$index] = $source;
    }
    return $due;
}

/** Searches in the past year that found no official page, across a state's candidates. */
function officialUpgradeSearchMisses(array $sources, int $now): int
{
    return count(array_filter(officialUpgradeCandidates($sources), static fn(array $s): bool => ($s['official_upgrade']['probe_result'] ?? '') === 'none_found'
        && !officialUpgradeOlderThanRecheck((string)($s['official_upgrade']['probe_checked_at'] ?? ''), $now)));
}

/**
 * Sources to probe, spread across chapters so the proofs they yield teach the state's pattern, at most $limit.
 *
 * @param array<int,array> $due index => source
 * @return int[] source indexes
 */
function officialUpgradeProbeOrder(array $due, int $limit): array
{
    $byChapter = [];
    foreach ($due as $index => $source) {
        $chapter = strtolower(sourceSectionChapter(sourceExtractPrimarySectionToken((string)($source['citation'] ?? ''))));
        $byChapter[$chapter][] = (int)$index;
    }
    $order = [];
    while ($byChapter && count($order) < $limit) {
        foreach ($byChapter as $chapter => $indexes) {
            $order[] = array_shift($byChapter[$chapter]);
            if (!$byChapter[$chapter]) unset($byChapter[$chapter]);
            if (count($order) >= $limit) break;
        }
    }
    return $order;
}

/**
 * One bounded web search for official pages showing exactly this citation. Official hosts only; whether a page
 * really displays the section is decided by the caller's containment gate, not by the model.
 *
 * @return array{urls:string[],usage:array{input_tokens:int,output_tokens:int,search_requests:int},error:string}
 */
function officialUpgradeProbe($client, string $jurisdictionLabel, string $citation, string $knownUrl): array
{
    $usage = ['input_tokens' => 0, 'output_tokens' => 0, 'search_requests' => 0];
    $system = implode("\n", [
        'You find the official web page that displays one specific statute section.',
        'Use the web search tool. Official means the state legislature\'s or state government\'s own website.',
        'The section is already known from an unofficial publisher; you are looking for the state\'s own page for the same section.',
        'Report only pages you actually retrieved. Never supply a URL from memory.',
        'Prefer a page that displays the cited section itself over a chapter index or landing page. Do not report a bill or session law.',
        'Return one compact JSON object only, with no markdown fences: {"official_urls":["..."],"notes":"..."}.',
        'Use an empty list when no official page displaying the section could be retrieved.',
    ]);
    $user = (string)json_encode(['jurisdiction' => $jurisdictionLabel, 'citation' => $citation, 'unofficial_page' => $knownUrl], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    $policy = sourceDiscoveryPolicy();
    $tool = ['type' => (string)$policy['web_search_tool_version'], 'name' => 'web_search', 'max_uses' => 2, 'allowed_callers' => ['direct']];
    $calibrator = \HOAKit\AI\AiCallCalibrator::forFlow('source_search', $client->resolveEffectiveModel());
    $baseChars = mb_strlen($user);
    $startedAt = microtime(true);
    try {
        $result = $client->createMessageWithTools([['role' => 'user', 'content' => $user]], $system, $calibrator->maxTokens($baseChars, 2.0, 1500, 4000), [$tool]);
    } catch (Throwable $e) {
        return ['urls' => [], 'usage' => $usage, 'error' => 'The AI request failed: ' . $e->getMessage()];
    }
    $calibrator->record($baseChars, $result, $startedAt, 1);
    $usage = [
        'input_tokens' => (int)($result['input_tokens'] ?? 0),
        'output_tokens' => (int)($result['output_tokens'] ?? 0),
        'search_requests' => (int)($result['web_search_requests'] ?? 0),
    ];
    if (empty($result['ok'])) return ['urls' => [], 'usage' => $usage, 'error' => (string)($result['error'] ?? 'Search request failed.')];

    $urls = [];
    $add = static function (string $url) use (&$urls): void {
        $url = trim($url);
        if ($url !== '' && sourceDiscoveryIsLikelyOfficialHost((string)(parse_url($url, PHP_URL_HOST) ?: ''))) $urls[$url] = true;
    };
    $decoded = aiExtractJsonObject(aiResponseTextForJson($result['response'] ?? null), ['official_urls']);
    foreach ((array)($decoded['official_urls'] ?? []) as $url) $add((string)$url);
    foreach (\HOAKit\AI\AbstractAiClient::extractWebSearchCitations($result['response'] ?? null) as $cited) $add((string)($cited['url'] ?? ''));
    foreach (\HOAKit\AI\AbstractAiClient::extractWebSearchResults($result['response'] ?? null) as $page) $add((string)($page['url'] ?? ''));

    return ['urls' => array_slice(array_keys($urls), 0, 4), 'usage' => $usage, 'error' => ''];
}

/**
 * The official page a state's own contents list gives for a cited section, or ''. Reading a contents page already pairs each
 * section with its own page (Kentucky's statute.aspx?id=... has no pattern to build), so a source found earlier on a
 * publisher's copy can be pointed at it for free. In a state that numbers sections within chapters the page must also name
 * the citation's chapter, since "Section 5" is in every chapter.
 *
 * @param array $index a state's section index (sectionIndexLoad())
 */
function officialUpgradeIndexUrl(string $jKey, string $citation, array $index): string
{
    $token = sourceExtractPrimarySectionToken($citation);
    if ($token === '') return '';
    $chapters = array_column(citationChapterSections($citation, $jKey), 'chapter');
    foreach ((array)($index['documents'] ?? []) as $doc) {
        $entry = is_array($doc) ? ($doc['contents'][$token] ?? null) : null;
        $url = is_array($entry) ? trim((string)($entry['url'] ?? '')) : '';
        if ($url === '' || sourceAuthorityTierForUrl($url) !== 'official') continue;
        if ($chapters && !array_filter($chapters, static fn(string $c): bool => str_contains(strtolower($url), strtolower('chapter' . $c)))) continue;
        return $url;
    }
    return '';
}

/**
 * The source with its official page first and the old pages kept as alternates, re-screened, and its stored passage
 * re-recorded as a change of location. Fetches; touches no file.
 */
/**
 * The source with $official as its first page and every page the AI reader disputes removed. A page found not to hold
 * the section is no use as an alternate: kept, it would leave the dispute open. Each is recorded in `replaced_urls`, so a
 * person can see what was there and why it went.
 */
function officialUpgradeWithOfficialFirst(array $source, string $official): array
{
    $disputes = array_filter(aiExcerptOpenDisputes($source), static fn(array $d): bool => $d['url'] !== $official);
    $dropped = array_values(array_unique(array_column($disputes, 'url')));
    foreach ($disputes as $d) {
        $source['replaced_urls'][] = ['url' => $d['url'], 'replaced_by' => $official, 'at' => date('c'), 'reason' => 'The AI excerpt reader found that this page does not hold ' . $d['token'] . ($d['notes'] !== '' ? ': ' . $d['notes'] : '.')];
    }
    foreach ($dropped as $url) unset($source['excerpt_anchors'][$url]);

    $urls = array_values(array_filter(array_map('trim', explode('|', (string)($source['url'] ?? ''))), static fn(string $u): bool => $u !== '' && !in_array($u, $dropped, true)));
    array_unshift($urls, $official);
    $source['url'] = implode('|', array_values(array_unique($urls)));
    return $source;
}

function officialUpgradeRepointed(array $source, string $official, string $jKey, string $layer, int $timeout): array
{
    $source = officialUpgradeWithOfficialFirst($source, $official);
    $source['authority_tier'] = sourceAuthorityTierForUrl($source['url']);
    // Per-URL verdicts describe the old ordering, so a new primary would inherit a page it has nothing to do with.
    unset($source['link_url_status']);

    applySourceLinkVerdict($source, screenSourceLink($source, $timeout), date('c'), $jKey, $layer);
    if (acceptSourceTextChanges($source, $jKey, $layer, date('c')) > 0) {
        $source['baseline_rebased_at'] = date('c');
        $source['baseline_rebased_reason'] = 'The passage on file was re-recorded because this source was repointed to the official publisher, not because the law changed. No one has reviewed the wording.';
    }
    return $source;
}

/**
 * Whether a repointed source may replace one the AI reader disputed: its new page screened ok and, where the AI reader
 * reads that page, the AI found the cited section there. A code check alone is what accepted the disputed page.
 *
 * @return array{ok:bool,settled:bool,reason:string} settled false when the AI gave no answer (off budget, failed call),
 *         so the repair is tried again on the next run instead of being remembered as failed.
 */
function officialUpgradeRepairConfirmed(array $repointed, string $official): array
{
    if ((string)($repointed['link_status'] ?? '') !== 'ok') {
        return ['ok' => false, 'settled' => true, 'reason' => 'The official page did not screen ok (' . (string)($repointed['link_status'] ?? '') . ').'];
    }
    $citation = (string)($repointed['citation'] ?? '');
    // A site's own reader (Alabama, Alaska, Texas...) takes the section's text from the official site itself.
    if (!aiExcerptApplies($official, $citation)) return ['ok' => true, 'settled' => true, 'reason' => ''];
    $statuses = array_map(static fn($a): string => (string)($a['status'] ?? ''), aiExcerptAnchorsFor($repointed, $official));
    if (in_array('not_found', $statuses, true)) {
        return ['ok' => false, 'settled' => true, 'reason' => 'The AI excerpt reader did not find the cited section on the official page either.'];
    }
    // "unverified" is the AI reader saying the section IS on the page with quotes that did not line up exactly
    // (us/wa § 64.90.410, 2026-10-14): a confirmation, not a missing answer. Held as unanswered, it was retried and paid
    // for on every check and never settled.
    if (!array_intersect(['located', 'unverified'], $statuses)) {
        return ['ok' => false, 'settled' => false, 'reason' => 'The AI excerpt reader has not confirmed the official page yet.'];
    }
    return ['ok' => true, 'settled' => true, 'reason' => ''];
}

/**
 * Upgrades one state's secondary sources as far as it can.
 *
 * With $apply false it runs only the free check, writes nothing and spends nothing, and reports what a paid probe
 * would cover. $client may be null for a free-only run.
 *
 * @return array{upgraded:array,free_failed:int,probed:int,probe_found:int,probe_owed:int,pattern:string,usage:array,message:string,gated:bool}
 */
function officialUpgradeJurisdiction($client, string $jKey, string $layer, bool $apply, int $probeLimit = OFFICIAL_UPGRADE_PROBES_PER_RUN, ?callable $progress = null, bool $disputedOnly = false): array
{
    $report = ['upgraded' => [], 'disputes_repaired' => 0, 'unconfirmed' => 0, 'free_failed' => 0, 'probed' => 0, 'probe_found' => 0, 'probe_owed' => 0, 'pattern' => '', 'usage' => ['input_tokens' => 0, 'output_tokens' => 0, 'search_requests' => 0], 'message' => '', 'gated' => false];
    $note = static function (string $text) use ($progress): void {
        if ($progress) $progress($text);
    };

    // Lifted only on a real run; a dry run reports as if it were lifted and writes nothing.
    $lift = sourceDiscoveryRevisitLearnedGate($jKey, $layer, !$apply);
    $rules = loadRulesJson($jKey, $layer);
    if ($lift !== '' && !$apply) $rules['source_discovery']['authority_preference'] = 'official_first';
    if ($lift !== '') $note('Official pages first again: ' . $lift);
    if (jurisdictionAuthorityPreference($jKey, $rules) === 'secondary_only') {
        $report['gated'] = true;
        $report['message'] = 'This state\'s official site cannot be read by software, so its sources stay on a code publisher on purpose.';
        return $report;
    }

    $timeout = sourceValidationPolicy()['fetch_timeout_secs'];
    $label = (string)($rules['jurisdiction_label'] ?? $jKey);
    // Changes to apply to the file, keyed by the source's identity so an index shifting meanwhile does no harm.
    $pending = [];

    // Repoints one source and decides whether to keep it. Returns the pending change, or null when the repair was not
    // confirmed and should simply be tried again next time.
    $attempt = function (array $source, string $url, string $method, array $memory, string $resultKey) use (&$report, $jKey, $layer, $apply, $timeout): ?array {
        $citation = (string)$source['citation'];
        $disputed = officialUpgradeDisputedUrls($source) !== [];
        $replacement = null;
        if ($apply) {
            $replacement = officialUpgradeRepointed($source, $url, $jKey, $layer, $timeout);
            if ($disputed) {
                $confirmed = officialUpgradeRepairConfirmed($replacement, $url);
                if (!$confirmed['ok']) {
                    $report['unconfirmed']++;
                    if (!$confirmed['settled']) return null;
                    return ['citation' => $citation, 'url' => (string)$source['url'], 'memory' => $memory + [$resultKey => 'not_confirmed: ' . $confirmed['reason']]];
                }
            }
        }
        $report['upgraded'][] = ['citation' => $citation, 'url' => $url, 'method' => $method . ($disputed ? ' (disputed page replaced)' : '')];
        if ($disputed) $report['disputes_repaired']++;
        return ['citation' => $citation, 'url' => (string)$source['url'], 'memory' => $memory + [$resultKey => 'upgraded'], 'replacement' => $replacement];
    };

    $freePass = function () use (&$report, &$pending, $jKey, $layer, $apply, $timeout, $note, $attempt): void {
        $stamp = officialUpgradePatternStamp($jKey);
        $report['pattern'] = $stamp;
        $now = time();
        $index = sectionIndexLoad($jKey, $layer);
        foreach (officialUpgradeCandidates((array)(loadRulesJson($jKey, $layer)['sources'] ?? []), true) as $source) {
            $citation = (string)$source['citation'];
            $key = $citation . "\n" . (string)$source['url'];
            // The state's own contents list, when it has one, names the page; it is tried before any pattern or search.
            $listed = officialUpgradeIndexUrl($jKey, $citation, $index);
            $indexMemory = (array)($source['official_upgrade'] ?? []);
            if ($listed !== '' && !sectionIndexRecently((string)($indexMemory['index_checked_at'] ?? ''), 30) && !isset($pending[$key]['replacement'])) {
                $note('Checking the official page for ' . $citation . ' from the state\'s contents list…');
                $check = verifyCandidateContainsSection($listed, $citation, $timeout);
                $memory = ['index_checked_at' => date('c')];
                if (!empty($check['contains']) && !officialUpgradeSameUrl($listed, (string)$source['url'])) {
                    $change = $attempt($source, $listed, 'contents_list', $memory, 'free_result');
                    if ($change !== null) $pending[$key] = $change;
                    if (isset($pending[$key]['replacement'])) continue;
                }
                if (empty($check['contains'])) $pending[$key] = ['citation' => $citation, 'url' => (string)$source['url'], 'memory' => $memory + ['index_result' => 'official_page_failed: ' . (string)($check['reason'] ?? '')]];
            }
            if (!officialUpgradeFreeDue($source, $stamp, $now)) continue;
            if (isset($pending[$key]['replacement'])) continue;
            $official = sourceOfficialUrlForCitation($jKey, $citation);
            // The pattern builds the page the source already has: nothing better to move to.
            if ($official === '' || officialUpgradeSameUrl($official, (string)$source['url'])) continue;

            $note('Checking the official page for ' . $citation . '…');
            $check = verifyCandidateContainsSection($official, $citation, $timeout);
            $memory = (array)($pending[$key]['memory'] ?? []) + ['pattern_on' => $stamp, 'free_checked_at' => date('c')];
            if (empty($check['contains'])) {
                $report['free_failed']++;
                $pending[$key] = ['citation' => $citation, 'url' => (string)$source['url'], 'memory' => $memory + ['free_result' => 'official_page_failed: ' . (string)($check['reason'] ?? '')]];
                continue;
            }
            $change = $attempt($source, $official, 'pattern', $memory, 'free_result');
            if ($change !== null) $pending[$key] = $change;
        }
    };

    $commit = function () use (&$pending, $jKey, $layer, $apply): void {
        if (!$apply || !$pending) return;
        $changes = $pending;
        $pending = [];
        updateRulesJson($jKey, $layer, static function (array &$rules) use ($changes): bool {
            foreach ((array)($rules['sources'] ?? []) as $i => $source) {
                $change = $changes[(string)($source['citation'] ?? '') . "\n" . (string)($source['url'] ?? '')] ?? null;
                if ($change === null) continue;
                $next = is_array($change['replacement'] ?? null) ? $change['replacement'] : $source;
                $next['official_upgrade'] = array_merge((array)($source['official_upgrade'] ?? []), $change['memory']);
                $rules['sources'][$i] = $next;
            }
            return true;
        });
    };

    $freePass();
    $commit();

    $now = time();
    $due = officialUpgradeSearchDue((array)(loadRulesJson($jKey, $layer)['sources'] ?? []), $report['pattern'], $now, $disputedOnly);
    $report['probe_owed'] = count($due);
    $misses = officialUpgradeSearchMisses((array)(loadRulesJson($jKey, $layer)['sources'] ?? []), $now);

    if ($apply && $due && $client !== null && $probeLimit > 0) {
        $run = 0;
        foreach (officialUpgradeProbeOrder($due, $probeLimit) as $index) {
            if ($report['probe_found'] === 0 && $misses + $run >= OFFICIAL_UPGRADE_MISSES_TO_SETTLE) break;
            $run++;
            $source = $due[$index];
            $citation = (string)$source['citation'];
            $note('Looking for the official page for ' . $citation . '…');
            $probe = officialUpgradeProbe($client, $label, $citation, trim(explode('|', (string)$source['url'])[0]));
            foreach ($probe['usage'] as $k => $v) $report['usage'][$k] += $v;
            $report['probed']++;

            $found = '';
            foreach ($probe['urls'] as $url) {
                if (!empty(verifyCandidateContainsSection($url, $citation, $timeout)['contains'])) {
                    $found = $url;
                    break;
                }
            }
            $memory = ['probe_checked_at' => date('c'), 'probe_result' => $found !== '' ? 'upgraded' : ($probe['error'] !== '' ? 'search_failed: ' . $probe['error'] : 'none_found')];
            $change = ['citation' => $citation, 'url' => (string)$source['url'], 'memory' => $memory];
            if ($found !== '') {
                $report['probe_found']++;
                // With no answer from the AI reader nothing is remembered, so the page is tried again; recording "upgraded"
                // for a move that was not made hid the source from the search for a year.
                $change = $attempt($source, $found, 'probe', ['probe_checked_at' => date('c')], 'probe_result') ?? ['citation' => $citation, 'url' => (string)$source['url'], 'memory' => []];
            }
            $pending[$citation . "\n" . (string)$source['url']] = $change;
            $commit();
            unset($due[$index]);
        }

        // Nothing found anywhere in the state: the rest are settled with the others, not searched next time.
        if ($report['probe_found'] === 0 && $report['probed'] > 0) {
            foreach ($due as $source) {
                $pending[(string)$source['citation'] . "\n" . (string)$source['url']] = ['citation' => (string)$source['citation'], 'url' => (string)$source['url'], 'memory' => ['probe_checked_at' => date('c'), 'probe_result' => 'none_found']];
            }
            $commit();
        }

        // The proofs just gathered may be enough to learn the state's pattern, which finishes the rest for free.
        if ($report['probe_found'] > 0) {
            $note('Learning how this state\'s official site links to each section…');
            $learned = urlPatternEnsure($client, $jKey, $layer, true, true);
            foreach ($learned['usage'] as $k => $v) $report['usage'][$k] += (int)$v;
            $freePass();
            $commit();
        }
    }

    if ($apply) {
        appendAuditLog('officialUpgrade', ['jurisdiction' => $jKey, 'layer' => $layer, 'upgraded' => count($report['upgraded']), 'probed' => $report['probed'], 'probe_found' => $report['probe_found']]);
    }

    $left = count(officialUpgradeCandidates((array)(loadRulesJson($jKey, $layer)['sources'] ?? [])));
    $report['message'] = sprintf(
        '%s %d source(s) to the state\'s official page%s; %d still %s on a secondary site or a page the AI reader disputes.',
        $apply ? 'Moved' : 'Could move',
        count($report['upgraded']),
        $report['probed'] ? ' (' . $report['probed'] . ' searched for)' : '',
        $left,
        $left === 1 ? 'relies' : 'rely'
    );
    return $report;
}

if (PHP_SAPI === 'cli' && isset($argv[0]) && realpath($argv[0]) === __FILE__) {
    $jKey = '';
    $apply = false;
    $limit = OFFICIAL_UPGRADE_PROBES_PER_RUN;
    foreach (array_slice($argv, 1) as $arg) {
        if (str_starts_with($arg, '--jurisdiction=')) $jKey = trim(substr($arg, 15));
        if ($arg === '--apply') $apply = true;
        if (str_starts_with($arg, '--probes=')) $limit = max(0, (int)substr($arg, 9));
    }
    if ($jKey === '') {
        fwrite(STDERR, "Usage: --jurisdiction=us/xx [--apply] [--probes=N]\nWithout --apply: free check only, nothing written. With --apply: may COST MONEY (up to N searches, default " . OFFICIAL_UPGRADE_PROBES_PER_RUN . ").\n");
        exit(1);
    }
    $client = $apply ? makeConfiguredAiClient('', (int)(sourceDiscoveryPolicy()['request_timeout_secs'] ?? 15)) : null;
    $report = officialUpgradeJurisdiction($client, $jKey, 'system', $apply, $limit, static function (string $text): void {
        fwrite(STDERR, "\r" . str_pad(mb_substr($text, 0, 90), 90));
    });
    fwrite(STDERR, "\n");
    echo $report['message'], "\n";
    foreach ($report['upgraded'] as $row) printf("  %-6s %-40s %s\n", $row['method'], mb_substr($row['citation'], 0, 40), $row['url']);
    if ($report['probe_owed'] && !$apply) echo $report['probe_owed'], " source(s) would be searched for with --apply.\n";
    exit(0);
}
