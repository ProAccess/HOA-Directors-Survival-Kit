<?php

/**
 * Bootstraps or repairs a jurisdiction's regime structure: which acts govern associations
 * there, which association type each governs, and where each act says so.
 *
 * Why this needs AI at all. Three deterministic routes were measured and all failed:
 * short-title provisions exist in 1 jurisdiction of 13; no regime could be evidenced from a
 * source citing it alone, because the corpus ambiguity is the very thing being resolved; and
 * whole-chapter extraction produced quotes that verify forever while proving nothing, once
 * offering a timeshare definition as evidence for the condominium act. Choosing the right
 * supporting provision is a judgment task.
 *
 * The division of labour is fixed and must not drift:
 *   AI proposes      — which act, which association type, and the provision that says so.
 *   Code disposes    — the cited page is fetched and the quote must actually appear on it.
 *   A human ratifies — `verified` stays false; only a qualified reviewer may set it true.
 *
 * Applying to a jurisdiction that already declares regimes is ADDITIVE: evidence is attached
 * to the matching declared regime and nothing else is altered. Declared `match` rules are the
 * operative field — losing them disables citation-to-regime matching entirely — so replacing
 * the structure requires --force-structure and should be reserved for a jurisdiction whose
 * declared acts are actually wrong.
 *
 * Note that a dry run and an --apply run are SEPARATE AI calls and will not agree. Reviewing
 * a dry run does not tell you what --apply will write.
 *
 * This flow deliberately does NOT reuse the topic-discovery prompt. That prompt injects the
 * jurisdiction's known statutory framing into the search query, which for a bootstrap is
 * circular: asking "which act governs condominiums in California" while the query already
 * contains "Davis-Stirling Common Interest Development Act" measures only whether the model
 * agrees with the answer it was handed. It also demands `governs_topic`, which is meaningless
 * for a question about regime structure.
 *
 * COSTS MONEY. One web search per association type probed (about four per jurisdiction).
 *
 * Usage:
 *   php docs_factory/utilities/bootstrap_jurisdiction_regimes.php --jurisdiction=us/ca --show-prompts
 *   php docs_factory/utilities/bootstrap_jurisdiction_regimes.php --jurisdiction=us/ca
 *   php docs_factory/utilities/bootstrap_jurisdiction_regimes.php --jurisdiction=us/ca --apply
 *   php docs_factory/utilities/bootstrap_jurisdiction_regimes.php --jurisdiction=us/ca --apply --force-structure
 *   php docs_factory/utilities/bootstrap_jurisdiction_regimes.php --jurisdiction=us/md --types=condominium --apply --add-acts
 */

require_once __DIR__ . '/legal_maint.php';
require_once __DIR__ . '/citation_regimes.php';
require_once __DIR__ . '/regime_registry.php';

/**
 * Recovers a missing scope_quote by re-reading the section the model itself cited.
 *
 * Measured on us/fl 2026-09-14: when unsure, the model returns act, section and url but
 * omits the quote, hedging into ~1,300 characters of `notes` instead. Three of four probes
 * failed exactly this way while every field AFTER scope_quote was populated and 0 of 25
 * calls truncated, so the cause is the model declining to commit, not a budget limit.
 *
 * Judgment stays with the model: it must choose the sentence that establishes scope, and the
 * result is still checked for presence by checkRegimeEvidence(). This is NOT the rejected
 * whole-chapter extraction described above, which selected text with no judgment at all and
 * once offered a timeshare definition as evidence for the condominium act. Returning "" is
 * a valid answer here and leaves the finding unverified.
 */
function bootstrapRecoverScopeQuote($client, string $url, string $section): string
{
    $excerpt = '';
    foreach (regimeAuthorityVariants($section) as $variant) {
        $candidate = (string)(verifyCandidateContainsSection($url, $variant)['excerpt'] ?? '');
        if ($candidate !== '') {
            $excerpt = $candidate;
            break;
        }
    }
    if ($excerpt === '') return '';

    return bootstrapSelectScopeSentence($client, $section, $excerpt);
}

/** Asks the model to pick the scope sentence out of section text it can actually see. */
function bootstrapSelectScopeSentence($client, string $section, string $excerpt): string
{
    $system = implode("\n", [
        'You select the one sentence in a statute section that states which associations the act governs.',
        'Return one compact JSON object only. Do not include markdown fences, analysis, or any other text.',
        'Use exactly these keys: quote.',
        'quote must be copied VERBATIM from the supplied section_text, or be exactly "" if no sentence there states the act\'s scope.',
        'Never paraphrase, and never return a sentence that is not present in section_text.',
        'A scope statement normally opens a section headed Purpose, Scope, Application, or Applicability. If section_text is a substantive duty section — records, assessments, meetings, powers and duties — it will not contain one, and "" is the correct answer.',
        'Example: {"quote":"This chapter applies to all common interest communities created within this state."}',
    ]);
    $user = json_encode([
        'section' => $section,
        'section_text' => mb_substr($excerpt, 0, 4000),
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    $calibrator = \HOAKit\AI\AiCallCalibrator::forFlow('source_search', $client->resolveEffectiveModel());
    $baseChars = mb_strlen((string)$user);
    $startedAt = microtime(true);
    try {
        $result = $client->createMessage([['role' => 'user', 'content' => (string)$user]], $system, $calibrator->maxTokens($baseChars, 1.0, 300, 900));
    } catch (Throwable $e) {
        return '';
    }
    $calibrator->record($baseChars, $result, $startedAt, 1);
    if (empty($result['ok'])) return '';

    $text = \HOAKit\AI\AbstractAiClient::extractTextFromResponse($result['response'] ?? null);
    $text = trim((string)preg_replace('/^```(?:json)?\s*|\s*```$/i', '', trim($text)));
    $decoded = json_decode($text, true);
    return is_array($decoded) ? trim((string)($decoded['quote'] ?? '')) : '';
}

/**
 * Finds the act's scope provision by reading headings, when the section the model cited has
 * none.
 *
 * A statute labels its own scope section — "720.302 Purposes, scope, and application",
 * "719.102 Purpose", "718.102 Applicability" — and that heading is a fact on the page rather
 * than a claim, so code can check it where the model cannot fake it. Putting the same hint in
 * the proposal prompt backfired: it produced "719.103 Purposes" for a Definitions section.
 *
 * Only the opening sections of the act are scanned, since scope provisions sit at the front,
 * and the model still chooses the sentence and may still decline. Evidence found this way is
 * tagged `located_by` so a reviewer can see the section was not the one originally proposed.
 *
 * @return array{quote:string,section:string,url:string}|null
 */
function bootstrapScanForScopeSection($client, string $scopeUrl, string $citedSection, string $citationRange): ?array
{
    // The cited section number must appear in its own URL for a sibling URL to be derivable.
    if (!preg_match('/(\d+\.\d+)/', $citedSection, $cm) || !str_contains($scopeUrl, $cm[1])) return null;
    $citedToken = $cm[1];

    // Scan forward from where the act actually begins, not from a fixed .101: Fla. Stat.
    // ch. 720 Part I opens at 720.301 and has no 720.101 at all, so a hardcoded start finds
    // nothing. The cited section is the fallback origin when no range was reported.
    if (!preg_match('/(\d+)\.(\d+)/', $citationRange !== '' ? $citationRange : $citedSection, $om)) return null;
    [$chapter, $first] = [$om[1], (int)$om[2]];

    $width = strlen($om[2]);
    for ($i = 0; $i < 6; $i++) {
        $candidate = $chapter . '.' . str_pad((string)($first + $i), $width, '0', STR_PAD_LEFT);
        if ($candidate === $citedToken) continue;

        $url = str_replace($citedToken, $candidate, $scopeUrl);
        $excerpt = (string)(verifyCandidateContainsSection($url, $candidate)['excerpt'] ?? '');
        if ($excerpt === '') continue;

        $heading = mb_substr(trim(preg_replace('/\s+/', ' ', $excerpt)), 0, 120);
        if (!preg_match('/\b(purpose\w*|scope|applicab\w*|application|coverage|intent|findings|construction)\b/i', $heading)) continue;

        $quote = bootstrapSelectScopeSentence($client, $candidate, $excerpt);
        if ($quote !== '') return ['quote' => $quote, 'section' => $candidate, 'url' => $url];
    }

    return null;
}

/** Match rules a regime can be recognised by, normalised for comparison. */
function bootstrapRegimeMatchKeys(array $regime): array
{
    $match = (array)($regime['match'] ?? []);
    $keys = array_merge((array)($match['section_prefixes'] ?? []), (array)($match['chapters'] ?? []));
    if (!$keys && trim((string)($regime['citation_prefix'] ?? '')) !== '') {
        $keys = array_slice(citationSectionSignature((string)$regime['citation_prefix']), 0, 1);
    }
    return array_values(array_filter(array_map(static fn($k): string => strtolower(trim((string)$k)), $keys)));
}

/**
 * Whether two regimes describe the same act.
 *
 * Compared by match key rather than by `key`, because the bootstrap names regimes after
 * association types while declared entries often use local names — Florida's chapter 720
 * regime is declared as `hoa` but proposed as `planned_community`. Either key being a prefix
 * of the other counts, since a declared rule is frequently broader than a cited section
 * (`33-18` declared against `33-1801` proposed).
 */
function bootstrapRegimesOverlap(array $a, array $b): bool
{
    foreach (bootstrapRegimeMatchKeys($a) as $ka) {
        foreach (bootstrapRegimeMatchKeys($b) as $kb) {
            if ($ka === '' || $kb === '') continue;
            if (str_starts_with($ka, $kb) || str_starts_with($kb, $ka)) return true;
        }
    }
    return false;
}
require_once __DIR__ . '/propose_regime_evidence.php';
require_once __DIR__ . '/ai_json.php';

/**
 * The association types worth probing, and how to ask about each.
 *
 * `corporate_import` exists because of Oregon: ORS 94.640 imports nonprofit-corporation
 * director duties "whether or not the association is incorporated", making the corporate act
 * unconditional law rather than an incorporation-conditional overlay. An earlier registry
 * draft asserted the opposite for all twelve jurisdictions, and a later check found the
 * Oregon mechanism absent in Nevada, Washington and Virginia — so it is asked, never assumed.
 */
function bootstrapProbeTypes(): array
{
    return [
        'condominium' => [
            'label' => 'Condominium associations',
            'question' => 'Which statute governs CONDOMINIUM associations (units in a shared structure with common elements)?',
            'query' => 'statute governing condominium associations scope applicability',
            'terms' => ['condominium'],
        ],
        'planned_community' => [
            'label' => 'Planned communities and homeowners associations',
            'question' => 'Which statute governs PLANNED COMMUNITIES or HOMEOWNERS ASSOCIATIONS of separately owned lots? This is the detached-lot regime, which in many states is a different act from the condominium act. If the same act governs both, say so explicitly in notes.',
            'query' => 'statute governing homeowners association planned community lots scope applicability',
            'terms' => ['planned community', 'homeowners association', "homeowners' association", 'property owners association', 'common interest', 'development'],
        ],
        'cooperative' => [
            'label' => 'Housing cooperatives',
            'question' => 'Which statute governs HOUSING COOPERATIVES (stock cooperatives, where residents own shares rather than real property)? If cooperatives are governed by the same act as condominiums or planned communities, say so explicitly in notes.',
            'query' => 'statute governing housing cooperative stock cooperative association scope',
            'terms' => ['cooperative'],
        ],
        'corporate_import' => [
            'label' => 'Nonprofit corporation duty import',
            'question' => 'Do the association statutes expressly apply nonprofit-corporation director duties to associations REGARDLESS of whether the association is incorporated? Cite the exact section containing that language if it exists. If no such provision exists, answer act_found "no" and say so in notes.',
            'query' => 'association statute director duties nonprofit corporation whether or not incorporated',
            'terms' => ['whether or not', 'incorporated', 'nonprofit corporation', 'director'],
        ],
        // corporate_import above asks only about the UNCONDITIONAL Oregon mechanism and is told
        // to answer "no" otherwise, so it could never evidence an overlay that claims the
        // ordinary conditional thing - "applies when the association is incorporated". Twelve of
        // thirteen jurisdictions declare exactly that, which is why only us/or ever carried
        // nonprofit-overlay evidence. This asks the question those overlays actually make.
        'nonprofit_corporation' => [
            'label' => 'Nonprofit corporation act',
            'question' => 'Which statute is the general NONPROFIT (or nonstock, or not-for-profit) CORPORATION act under which a homeowners association would be incorporated? Cite its applicability or scope section - the provision stating which corporations the act governs - and quote it.',
            'query' => 'nonprofit corporation act applicability scope which corporations governed',
            'terms' => ['nonprofit', 'not-for-profit', 'nonstock', 'corporation'],
        ],
    ];
}

/**
 * Probe types that evidence an overlay rather than naming a regime of their own.
 *
 * Neither answer describes an act that governs associations by type, so letting either reach
 * the regime grouping would manufacture a regime out of a cross-reference.
 */
function bootstrapOverlayProbeTypes(): array
{
    return ['corporate_import', 'nonprofit_corporation'];
}

/** Nonprofit-corporation overlay from this run's findings, or null when none was found or no safe rule exists. */
function bootstrapNonprofitOverlay(array $findings): ?array
{
    foreach ($findings as $f) {
        if ((string)($f['type'] ?? '') !== 'nonprofit_corporation') continue;
        if ((string)($f['status'] ?? '') === 'reported_absent') continue;
        $match = regimeRuleFromSpan((string)($f['citation_range'] ?? ''));
        if (!$match) {
            printf("Nonprofit act found (%s) but no safe match rule could be derived from '%s'; add one by hand.\n", (string)($f['act_name'] ?? ''), (string)($f['citation_range'] ?? ''));
            return null;
        }
        return [
            'key' => 'nonprofit_corp',
            'label' => regimeCleanActLabel((string)($f['act_name'] ?: 'Nonprofit corporation act'))['label'],
            'citation_prefix' => (string)($f['citation_range'] ?? ''),
            'match' => $match,
            'applies_when' => 'PROPOSED BY BOOTSTRAP — requires review. Association is incorporated as a nonprofit corporation.',
            'bootstrap_status' => (string)($f['status'] ?? ''),
            'bootstrap_confidence' => (float)($f['confidence'] ?? 0),
            'evidence' => !empty($f['evidence']) ? [$f['evidence']] : [],
        ];
    }
    return null;
}

/** Place name only; jurisdiction labels carry "Country — Region" decoration. */
function bootstrapPlaceName(array $jurisdiction): string
{
    $label = trim((string)($jurisdiction['label'] ?? $jurisdiction['key'] ?? ''));
    $parts = preg_split('/\s+[—-]\s+/u', $label) ?: [$label];
    $place = trim((string)(count($parts) > 1 ? $parts[1] : $parts[0]));
    return $place !== '' ? $place : $label;
}

/** Place and question only: naming the act we are trying to discover would be circular. */
function bootstrapSearchQuery(array $jurisdiction, array $probe): string
{
    return trim(bootstrapPlaceName($jurisdiction) . ' ' . (string)$probe['query']);
}

function bootstrapPrompt(array $jurisdiction, array $probe, array $domains): array
{
    $system = implode("\n", [
        'You identify which statutes govern community associations in a specific jurisdiction.',
        'Use the web search tool. Search official government, legislative, and code-publisher sources only.',
        'Report only what the pages you actually retrieved say. Never supply an act name, citation, URL, or quotation from memory.',
        'Prefer a URL that displays the specific cited section rather than a chapter index, table of contents, or landing page.',
        'Report codified law as it currently stands. Do not report a bill, enrolled bill, or session law.',
        '',
        'Return one compact JSON object only, with no markdown fences and no commentary.',
        'Use exactly these keys: act_found, act_name, citation_range, scope_section, scope_url, scope_quote, effective_date_note, confidence, notes.',
        '',
        'act_found must be exactly "yes", "no", or "uncertain". Answer "no" when this jurisdiction has no such act,',
        'including when that association type is governed by an act you were asked about separately — name that act in notes.',
        'act_name is the act\'s name as the statute or publisher states it. If the act has no formal short title, give the chapter description and say so in notes.',
        // A worked example here would hand over the answer in the jurisdiction it came from.
        'citation_range is the span the act occupies in this jurisdiction\'s own citation format, from its first section to its last.',
        'scope_section is the single section stating who or what the act applies to — its scope or applicability provision, NOT a substantive duty.',
        // A heading hint was tried here on 2026-09-14 and backfired: told that scope sections
        // are headed Purpose/Scope/Application, the model returned "719.103 Purposes" when
        // 719.103 is Definitions. Naming the shape of a good answer invited it to assert that
        // shape. The hint stays only in the recovery prompt, where real section text is in
        // front of the model and the claim cannot be manufactured.
        'scope_url must display scope_section.',
        'scope_quote must be a VERBATIM sentence or clause copied from the page at scope_url showing which associations the act governs.',
        'Do not paraphrase scope_quote and do not quote a definition of an unrelated term. The quote will be checked against the page.',
        'effective_date_note states any vintage cut-off, for example if the act applies only to associations created after a given date, or "none known".',
        'confidence is a number from 0 to 1 reflecting how certain you are that act_name and scope_section are correct.',
        'notes must be at most two sentences. Never use notes in place of a missing scope_quote.',
        'If you cannot find the act, set act_found to "no" and leave the citation, url, and quote fields empty.',
        // Measured 2026-09-14: given no legal move for a PARTIAL answer, the model filled what
        // it had, left scope_quote empty and explained itself in ~1,300 characters of notes.
        'If act_found is "yes", then scope_section, scope_url and scope_quote must all be non-empty.',
        'If you found the act but cannot supply all three from a page you actually retrieved, set act_found to "uncertain" and name which one is missing in notes. A partial answer with an empty quote is not acceptable.',
    ]);

    $user = json_encode([
        'jurisdiction' => bootstrapPlaceName($jurisdiction),
        'question' => (string)$probe['question'],
        'suggested_search_query' => bootstrapSearchQuery($jurisdiction, $probe),
        'official_domains' => array_values($domains),
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    return [$system, $user];
}

function bootstrapParseAnswer(string $text): array
{
    $text = trim($text);
    if ($text === '') return ['error' => 'empty response'];
    $decoded = aiExtractJsonObject($text, ['act_found']);
    if (!is_array($decoded)) return ['error' => 'response was not JSON'];

    return [
        'act_found' => strtolower(trim((string)($decoded['act_found'] ?? ''))),
        'act_name' => trim((string)($decoded['act_name'] ?? '')),
        'citation_range' => trim((string)($decoded['citation_range'] ?? '')),
        'scope_section' => trim((string)($decoded['scope_section'] ?? '')),
        'scope_url' => trim((string)($decoded['scope_url'] ?? '')),
        'scope_quote' => trim((string)($decoded['scope_quote'] ?? '')),
        'effective_date_note' => trim((string)($decoded['effective_date_note'] ?? '')),
        'confidence' => max(0.0, min(1.0, (float)($decoded['confidence'] ?? 0))),
        'notes' => trim((string)($decoded['notes'] ?? '')),
    ];
}

/**
 * Finds the official domain publishing this jurisdiction's statutes, and confirms we can read it.
 *
 * Without a domain allowlist the model's source choice is a coin flip, and the consequence is
 * not merely stylistic: secondary legal publishers return HTTP 403 to automated fetches.
 * Measured on California — davis-stirling.com, law.justia.com and codes.findlaw.com all 403,
 * while leginfo.legislature.ca.gov returns 200 with 163KB. The model can read those sites
 * through its own search tool, so it cites them happily, but verification then cannot read
 * them back. A claim cited to a blocked publisher is unverifiable by construction, which is
 * why an official domain is a technical requirement here rather than a preference.
 *
 * Proposed by AI, then disposed of by a fetch: a domain that does not answer is not used.
 */
function bootstrapDiscoverOfficialDomain($client, array $jurisdiction, array $policy): array
{
    $place = bootstrapPlaceName($jurisdiction);
    $system = implode("\n", [
        'You identify the official government website that publishes a jurisdiction\'s statutes.',
        'Use the web search tool. Return the primary official source, not a commercial republisher',
        'such as Justia, FindLaw, Casetext or a law firm site.',
        'Return one compact JSON object only: {"domain": "...", "url": "...", "confidence": 0.0}',
        'domain is the bare hostname, for example "leginfo.legislature.state.xx.us".',
        'url is a page on that domain displaying any statute section.',
    ]);
    $user = json_encode(['jurisdiction' => $place, 'question' => 'Which official government domain publishes the statutes or code for ' . $place . '?'], JSON_UNESCAPED_SLASHES);

    $tool = ['type' => (string)$policy['web_search_tool_version'], 'name' => 'web_search', 'max_uses' => 3, 'allowed_callers' => ['direct']];

    try {
        $result = $client->createMessageWithTools([['role' => 'user', 'content' => $user]], $system, 1200, [$tool]);
    } catch (\Throwable $e) {
        return ['domain' => '', 'detail' => 'request failed: ' . mb_substr($e->getMessage(), 0, 80)];
    }
    if (empty($result['ok'])) return ['domain' => '', 'detail' => 'request failed'];

    $text = \HOAKit\AI\AbstractAiClient::extractTextFromResponse($result['response'] ?? null);
    if (preg_match('/\{.*\}/s', $text, $m)) $text = $m[0];
    $decoded = json_decode($text, true);
    if (!is_array($decoded) || empty($decoded['domain'])) return ['domain' => '', 'detail' => 'no domain proposed'];

    $domain = trim((string)$decoded['domain']);
    $probeUrl = trim((string)($decoded['url'] ?? ''));

    if ($probeUrl !== '') {
        // A size test passed Lexis's "prove you're human" page for Tennessee (2026-10-01); statute text has section headings.
        $page = fetchUrlDocument($probeUrl, 30);
        $headings = 0;
        foreach (explode("\n", (string)($page['text'] ?? '')) as $line) {
            if (sectionHeadingTokenAt(trim($line)) !== '' && ++$headings >= 2) break;
        }
        if (empty($page['ok']) || $headings < 2) {
            return ['domain' => '', 'detail' => 'proposed domain ' . $domain . ' could not be read (' . (empty($page['ok']) ? 'fetch refused or failed' : 'no statute text on the page') . ')', 'searches' => (int)($result['web_search_requests'] ?? 0)];
        }
    }

    return ['domain' => $domain, 'detail' => 'confirmed readable', 'searches' => (int)($result['web_search_requests'] ?? 0)];
}

/**
 * Hosts on which this state's own admitted sources were last read showing their cited section.
 * They are proven to carry the state's code and to answer an automated read, which is exactly
 * what the act search needs when the official publisher refuses one.
 */
function bootstrapProvenSourceHosts(string $jKey): array
{
    $hosts = [];
    foreach ((array)(loadRulesJson($jKey, 'system')['sources'] ?? []) as $source) {
        if (!is_array($source) || (string)($source['admission_status'] ?? '') === 'rejected') continue;
        if ((string)($source['link_status'] ?? '') !== 'ok') continue;
        foreach (array_filter(array_map('trim', explode('|', (string)($source['url'] ?? '')))) as $url) {
            $host = strtolower((string)(parse_url($url, PHP_URL_HOST) ?: ''));
            if ($host !== '') $hosts[$host] = true;
        }
    }
    return array_keys($hosts);
}

$options = ['jurisdiction' => '', 'model' => null, 'types' => [], 'apply' => false, 'showPrompts' => false, 'progressId' => '', 'uid' => 0];
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--jurisdiction=')) $options['jurisdiction'] = trim(substr($arg, 15));
    if (str_starts_with($arg, '--model=')) $options['model'] = trim(substr($arg, 8));
    if (str_starts_with($arg, '--types=')) $options['types'] = array_values(array_filter(array_map('trim', explode(',', substr($arg, 8)))));
    if (str_starts_with($arg, '--progress-id=')) $options['progressId'] = preg_replace('/[^a-zA-Z0-9_\-]/', '', substr($arg, 14));
    if (str_starts_with($arg, '--uid=')) $options['uid'] = (int)substr($arg, 6);
    // The spending record of the run that started this, so its AI calls count against that run's limit.
    if (str_starts_with($arg, '--spend-scope=')) \HOAKit\AI\AiSpendLedger::useScope(substr($arg, 14));
    if ($arg === '--apply') $options['apply'] = true;
    if ($arg === '--force-structure') $options['forceStructure'] = true;
    if ($arg === '--add-acts') $options['addActs'] = true;
    if ($arg === '--show-prompts') $options['showPrompts'] = true;
}

if ($options['jurisdiction'] === '') {
    fwrite(STDERR, "Usage: --jurisdiction=us/xx [--types=a,b] [--model=...] [--show-prompts] [--apply]\n");
    fwrite(STDERR, "COSTS MONEY unless --show-prompts is used.\n");
    exit(1);
}

$jKey = $options['jurisdiction'];
$rules = loadRulesJson($jKey, 'system');
$jurisdiction = ['key' => $jKey, 'label' => (string)($rules['jurisdiction_label'] ?? $jKey)];

$probes = bootstrapProbeTypes();
if ($options['types']) {
    $probes = array_intersect_key($probes, array_flip($options['types']));
    if (!$probes) {
        fwrite(STDERR, 'No known types selected. Available: ' . implode(', ', array_keys(bootstrapProbeTypes())) . "\n");
        exit(1);
    }
}

$domains = jurisdictionSearchDomains($jKey, $rules);

if ($options['showPrompts']) {
    printf(
        "Prompts for %s (%s)\nAllowed domains: %s\n\n",
        $jKey,
        bootstrapPlaceName($jurisdiction),
        $domains ? implode(', ', $domains) : '(none configured — open search; official hosts preferred by instruction only)'
    );
    foreach ($probes as $typeKey => $probe) {
        [$system, $user] = bootstrapPrompt($jurisdiction, $probe, $domains);
        echo str_repeat('=', 78) . "\n" . strtoupper($typeKey) . "\n" . str_repeat('=', 78) . "\n";
        printf("SEARCH QUERY: %s\n\nSYSTEM:\n%s\n\nUSER:\n%s\n\n", bootstrapSearchQuery($jurisdiction, $probe), $system, $user);
    }
    echo "No AI calls were made.\n";
    return;
}

$policy = sourceDiscoveryPolicy();
$client = makeConfiguredAiClient($options['model'], (int)$policy['web_search_timeout_secs']);

// Optional: lets a caller (confirmJurisdictionActs) poll the same progress file the
// interactive source search already uses, instead of the browser staring at a static
// "this takes a few minutes" message for the whole run.
$reportBootstrapProgress = static function (string $activity, int $processed) use (&$options, &$probes): void {
    if ($options['progressId'] === '') return;
    saveSourceDiscoveryProgress($options['progressId'], [
        'status' => 'running',
        'jurisdiction' => $options['jurisdiction'],
        'topic_key' => 'governing acts',
        'processed' => $processed,
        'total' => count($probes),
        'activity' => $activity,
    ], $options['uid']);
};

$findings = [];
$searches = 0;
// First URL in this run whose page was actually read, kept as a shape for probes that name a
// section without one.
$urlTemplate = null;

if (!$domains) {
    fwrite(STDERR, "official domain     ... ");
    $reportBootstrapProgress('Finding the state\'s official legislature website…', 0);
    $discovered = bootstrapDiscoverOfficialDomain($client, $jurisdiction, $policy);
    $searches += (int)($discovered['searches'] ?? 0);
    if ($discovered['domain'] !== '') {
        $domains = [$discovered['domain']];
        fwrite(STDERR, $discovered['domain'] . "\n");
    } else {
        fwrite(STDERR, 'NOT FOUND (' . (string)$discovered['detail'] . ")\n");
    }
    // Hosts where this state's own sources already showed their sections. Tennessee's official code
    // is on Lexis, which refuses automated reads, so every probe searched it and found nothing.
    $proven = bootstrapProvenSourceHosts($jKey);
    if ($proven) {
        $domains = array_values(array_unique(array_merge($domains, $proven)));
        fwrite(STDERR, "also searching      ... " . implode(', ', $proven) . " (already verified for this state's sources)\n");
    }
    if (!$domains) fwrite(STDERR, "searching openly; expect unverifiable citations\n");
}

foreach ($probes as $typeKey => $probe) {
    fwrite(STDERR, sprintf('%-20s ... ', $typeKey));
    // count($findings) is how many probes have already FINISHED, so the one about to run is
    // the next position past that - reporting the raw count here would read one behind the
    // probe actually named in the same message (the exact mismatch fixed elsewhere for the
    // interactive source search's own progress counter).
    $reportBootstrapProgress('Searching for the act governing ' . (string)($probe['label'] ?? $typeKey) . '…', count($findings) + 1);

    [$system, $user] = bootstrapPrompt($jurisdiction, $probe, $domains);

    $tool = [
        'type' => (string)$policy['web_search_tool_version'],
        'name' => 'web_search',
        'max_uses' => (int)$policy['max_searches_per_topic'],
        'allowed_callers' => ['direct'],
    ];
    if (!empty($domains)) $tool['allowed_domains'] = array_values($domains);

    $calibrator = \HOAKit\AI\AiCallCalibrator::forFlow('source_search', $client->resolveEffectiveModel());
    $startedAt = microtime(true);

    try {
        $result = $client->createMessageWithTools(
            [['role' => 'user', 'content' => $user]],
            $system,
            $calibrator->maxTokens(mb_strlen($user), 2.0, 1500, 4000),
            [$tool]
        );
    } catch (\Throwable $e) {
        fwrite(STDERR, 'ERROR ' . mb_substr($e->getMessage(), 0, 60) . "\n");
        $findings[] = ['type' => $typeKey, 'status' => 'error', 'detail' => mb_substr($e->getMessage(), 0, 200)];
        continue;
    }

    $calibrator->record(mb_strlen($user), $result, $startedAt, 1);
    $searches += (int)($result['web_search_requests'] ?? 0);

    if (empty($result['ok'])) {
        fwrite(STDERR, "request failed\n");
        $findings[] = ['type' => $typeKey, 'status' => 'error', 'detail' => (string)($result['error'] ?? 'request failed')];
        continue;
    }

    $replyText = aiResponseTextForJson($result['response'] ?? null);
    $answer = bootstrapParseAnswer($replyText);
    if (!empty($answer['error'])) {
        $repaired = aiJsonRepair($client, $system, (string)$user, $replyText, ['act_found', 'act_name', 'citation_range', 'scope_section', 'scope_url', 'scope_quote', 'effective_date_note', 'confidence', 'notes']);
        if ($repaired !== null) $answer = bootstrapParseAnswer((string)json_encode($repaired));
    }
    if (!empty($answer['error'])) {
        fwrite(STDERR, "unparseable\n");
        $findings[] = ['type' => $typeKey, 'status' => 'parse_error', 'detail' => (string)$answer['error']];
        continue;
    }

    $finding = [
        'type' => $typeKey,
        'act_found' => (string)$answer['act_found'],
        'act_name' => (string)$answer['act_name'],
        'citation_range' => (string)$answer['citation_range'],
        'scope_section' => (string)$answer['scope_section'],
        'scope_url' => (string)$answer['scope_url'],
        'claimed_quote' => (string)$answer['scope_quote'],
        'effective_date_note' => (string)$answer['effective_date_note'],
        'confidence' => (float)$answer['confidence'],
        'notes' => (string)$answer['notes'],
        'official_host' => sourceDiscoveryIsLikelyOfficialHost((string)(parse_url((string)$answer['scope_url'], PHP_URL_HOST) ?: '')),
    ];

    // Probes often name the section but omit its URL, which strands both recovery paths since
    // each needs a page to read. A sibling probe in this same run has usually already proved
    // the publisher's URL shape for this jurisdiction, so reuse it rather than losing the probe.
    if (
        (string)$answer['scope_url'] === '' && (string)$answer['scope_section'] !== '' && $urlTemplate !== null
        && preg_match('/(\d+\.\d+)/', (string)$answer['scope_section'], $sm)
    ) {
        $derived = str_replace($urlTemplate['token'], $sm[1], $urlTemplate['url']);
        if (!empty(verifyCandidateContainsSection($derived, $sm[1])['contains'])) {
            $answer['scope_url'] = $derived;
            $finding['scope_url'] = $derived;
            $finding['url_derived'] = true;
        }
    }

    if ($answer['act_found'] === 'no' || $answer['scope_section'] === '' || $answer['scope_url'] === '') {
        $finding['status'] = $answer['act_found'] === 'no' ? 'reported_absent' : 'incomplete';
        fwrite(STDERR, strtoupper((string)$finding['status']) . "\n");
        $findings[] = $finding;
        continue;
    }

    // A missing quote is the dominant failure and it is recoverable: the model cited a
    // section, so read that section and ask it to pick the sentence it would not commit to.
    if ((string)$answer['scope_quote'] === '') {
        $recovered = bootstrapRecoverScopeQuote($client, (string)$answer['scope_url'], (string)$answer['scope_section']);
        if ($recovered !== '') {
            $answer['scope_quote'] = $recovered;
            $finding['claimed_quote'] = $recovered;
            $finding['quote_recovered'] = true;
        } else {
            // The act is usually right and the SECTION wrong, so look for the act's scope
            // provision by heading before giving up on the probe.
            $scan = bootstrapScanForScopeSection($client, (string)$answer['scope_url'], (string)$answer['scope_section'], (string)$answer['citation_range']);
            if ($scan !== null) {
                $answer['scope_section'] = $scan['section'];
                $answer['scope_url'] = $scan['url'];
                $answer['scope_quote'] = $scan['quote'];
                $finding['scope_section'] = $scan['section'];
                $finding['scope_url'] = $scan['url'];
                $finding['claimed_quote'] = $scan['quote'];
                $finding['located_by'] = 'heading_scan';
            } else {
                $finding['detail'] = 'the cited section states no scope for the act, and no scope provision was found in the act\'s opening sections; the act itself may be wrong';
            }
        }
    }

    // The claim is only a claim until the cited page is read. This is the whole safeguard.
    $evidence = [
        'claim' => (string)$probe['label'],
        'authority' => (string)$answer['scope_section'],
        'url' => (string)$answer['scope_url'],
        'quote' => (string)$answer['scope_quote'],
        'checked_on' => date('Y-m-d'),
        'proposed_by' => 'bootstrap_jurisdiction_regimes.php',
        // 'secondary' marks a publisher such as a law firm's reproduction, used where the official text cannot be read.
        'authority_tier' => sourceAuthorityTierForUrl((string)$answer['scope_url']),
    ];
    $check = checkRegimeEvidence($evidence);

    $finding['verification'] = $check;
    $finding['status'] = ($check['status'] ?? '') === 'ok' ? 'verified' : ('unverified_' . (string)($check['status'] ?? 'unknown'));
    // Kept even when the re-read failed. Discarding it made a located act indistinguishable
    // from one never found, so an unreadable publisher site (us/ut) was reported as "nothing
    // has been recorded" about the act. Ratification still refuses it: regimeAutoRatify-
    // Assessment() re-checks every evidence record and blocks on anything that is not ok.
    $evidence['verification'] = $check;
    $finding['evidence'] = $evidence;

    // Remember a URL shape only once the page behind it has been read successfully.
    if (
        $finding['status'] === 'verified' && preg_match('/(\d+\.\d+)/', (string)$answer['scope_section'], $tm)
        && str_contains((string)$answer['scope_url'], $tm[1])
    ) {
        $urlTemplate = ['url' => (string)$answer['scope_url'], 'token' => $tm[1]];
    }

    fwrite(STDERR, strtoupper((string)$finding['status']) . "\n");
    $findings[] = $finding;
}

$reportBootstrapProgress('Finished searching. Checking what was found against official pages…', count($findings));

echo "\n" . str_repeat('=', 78) . "\n";
printf("BOOTSTRAP PROPOSAL for %s  (%d web searches)\n", $jKey, $searches);
echo str_repeat('=', 78) . "\n\n";

foreach ($findings as $f) {
    printf("%-20s %s   confidence %.2f\n", (string)$f['type'], strtoupper((string)($f['status'] ?? '?')), (float)($f['confidence'] ?? 0));
    foreach (['act_name' => 'act', 'citation_range' => 'range', 'scope_section' => 'scope', 'scope_url' => 'url', 'effective_date_note' => 'vintage'] as $key => $label) {
        if (!empty($f[$key])) printf("   %-9s %s\n", $label, mb_strimwidth((string)$f[$key], 0, 110, '..'));
    }
    if (!empty($f['claimed_quote'])) printf("   %-9s \"%s\"%s\n", 'quote', mb_strimwidth((string)$f['claimed_quote'], 0, 130, '..'), !empty($f['located_by']) ? '  (scope section located by heading, not as proposed)' : (!empty($f['quote_recovered']) ? '  (recovered by re-reading the cited section)' : ''));
    if (isset($f['official_host']) && !$f['official_host'] && !empty($f['scope_url'])) echo "   WARNING   cited page is not on a recognised official host\n";
    if (!empty($f['verification']['detail']) && ($f['status'] ?? '') !== 'verified') printf("   %-9s %s\n", 'check', (string)$f['verification']['detail']);
    if (!empty($f['detail'])) printf("   %-9s %s\n", 'detail', (string)$f['detail']);
    if (!empty($f['notes'])) printf("   %-9s %s\n", 'notes', mb_strimwidth((string)$f['notes'], 0, 200, '..'));
    echo "\n";
}

$verified = count(array_filter($findings, static fn($f) => ($f['status'] ?? '') === 'verified'));
printf("%d of %d proposals carry a quote confirmed against the cited page.\n", $verified, count($findings));
echo "Nothing here is authoritative. `verified` stays false until a qualified reviewer\nconfirms the acts, their boundaries and their effective dates.\n";

if (!$options['apply']) {
    echo "\nDry run. Re-run with --apply to write this as an UNVERIFIED registry entry.\n";
    return;
}

// A probe whose request failed has answered nothing. Writing it would replace an earlier real
// answer for that type, and stamping generated_on would stop automatic runs ever retrying.
$failedProbes = count(array_filter($findings, static fn($f) => ($f['status'] ?? '') === 'error'));
$findings = array_values(array_filter($findings, static fn($f) => ($f['status'] ?? '') !== 'error'));
if (!$findings) {
    printf("\nEvery AI request failed (%d), so nothing was recorded and this search will run again next time.\n", $failedProbes);
    exit(1);
}

$registryPath = regimeRegistryPath();
$document = json_decode((string)file_get_contents($registryPath), true);

/**
 * Several probes reporting the SAME act is the expected answer in a unified jurisdiction, not
 * a duplicate to be written twice. California's Davis-Stirling Act governs condominiums,
 * planned developments and stock cooperatives alike; emitting one regime per probe there
 * would manufacture the very regime ambiguity this registry exists to remove.
 */
$byAct = [];
$place = bootstrapPlaceName($jurisdiction);
foreach ($findings as $f) {
    if (in_array((string)$f['type'], bootstrapOverlayProbeTypes(), true)) continue;
    if (($f['status'] ?? '') === 'reported_absent' || empty($f['citation_range'])) continue;

    // Same act if the names agree once decoration is removed, or the ranges share sections.
    $name = regimeActNameKey((string)($f['act_name'] ?: $f['citation_range']), $place);
    $range = regimeParseCitationRange((string)$f['citation_range']);
    $opening = preg_match('/\d+[A-Za-z]?(?:[.\-]\d+[A-Za-z]?)+/', citationStripNonSectionNumbers((string)$f['citation_range']), $om) ? $om[0] : '';
    $actKey = null;
    foreach ($byAct as $key => $group) {
        if (
            $group['name'] === $name
            || ($range && $group['range'] && regimeRangesOverlap($range, $group['range']))
            // Vermont's 27A came back under two names, "1-101 et seq." and "1-101 to 4-118" (2026-10-01).
            || ($opening !== '' && $opening === $group['opening'])
        ) {
            $actKey = $key;
            break;
        }
    }
    if ($actKey === null) {
        $actKey = count($byAct);
        $byAct[$actKey] = ['name' => $name, 'range' => $range, 'opening' => $opening, 'finding' => $f, 'types' => [], 'all' => []];
    }
    $byAct[$actKey]['types'][] = (string)$f['type'];
    $byAct[$actKey]['all'][] = $f;

    // Prefer the probe whose quote actually verified as the record for this act.
    if (($f['status'] ?? '') === 'verified' && ($byAct[$actKey]['finding']['status'] ?? '') !== 'verified') {
        $byAct[$actKey]['finding'] = $f;
    }
}

$regimes = [];
foreach ($byAct as $group) {
    $f = $group['finding'];
    $types = array_values(array_unique($group['types']));

    // Probes routinely disagree about how far an act extends — California came back as both
    // 4000-6150 and 4000-4795 in one run. Taking whichever verified first would have silently
    // dropped sections 5300 and 6150 from the narrower answer, so the widest span is used and
    // every variant is recorded for review rather than discarded.
    $ranges = [];
    foreach ($group['types'] as $i => $_) {
        $variant = $group['all'][$i] ?? null;
        if (!$variant) continue;
        $parsed = regimeParseCitationRange((string)$variant['citation_range']);
        if ($parsed) $ranges[] = $parsed + ['claimed_by' => (string)$variant['type'], 'citation' => (string)$variant['citation_range']];
    }

    $widest = null;
    foreach ($ranges as $r) {
        if ($widest === null || regimeRangeWidth($r) > regimeRangeWidth($widest)) $widest = $r;
    }

    $match = $widest
        ? ['section_ranges' => [['min' => $widest['min'], 'max' => $widest['max']]]]
        : regimeRuleFromSpan((string)$f['citation_range']);

    $regime = [
        'key' => count($types) > 1 ? 'common_interest' : (string)$types[0],
        'label' => regimeCleanActLabel((string)($f['act_name'] ?: ($probes[$types[0]]['label'] ?? $types[0])))['label'],
        'citation_prefix' => (string)$f['citation_range'],
        'match' => $match,
        'covers_association_types' => $types,
        'applies_when' => trim('PROPOSED BY BOOTSTRAP — requires review. ' . (string)($f['effective_date_note'] ?? '')),
        'qualifier' => '',
        'bootstrap_status' => (string)$f['status'],
        'bootstrap_confidence' => (float)($f['confidence'] ?? 0),
    ];

    $distinct = [];
    foreach ($ranges as $r) $distinct[$r['min'] . '-' . $r['max']] = $r['claimed_by'];
    if (count($distinct) > 1) {
        $regime['range_disagreement'] = $distinct;
        $regime['range_note'] = 'Probes disagreed on the act\'s extent. The widest span was used; confirm the true end section before relying on this.';
    }
    if (count($types) > 1) {
        $regime['note'] = 'One act reported for ' . implode(', ', $types) . '. Confirm no separate act governs any of them before relying on this.';
    }
    if (!empty($f['evidence'])) $regime['evidence'] = [$f['evidence']];
    $regimes[] = $regime;
}

$existingEntry = (array)($document['jurisdictions'][$jKey] ?? []);
$existingRegimes = is_array($existingEntry['regimes'] ?? null) ? $existingEntry['regimes'] : [];

if ($existingRegimes && empty($options['forceStructure'])) {
    // Evidence is the ONLY field a bootstrap may add to an already-declared regime.
    // Replacing wholesale dropped a regime and every section_prefix on 2026-09-14, which
    // silently disabled citation->regime matching for the whole jurisdiction.
    //
    // bootstrap_confidence is deliberately NOT written onto a declared regime: it would
    // convert a hand-authored claim into a confidence-gated one (see regimeAutoRatifyPolicy),
    // and a low score for the evidence search would then block a claim a human wrote.
    // Everything else the run learned stays in `bootstrap.findings` for the reviewer.
    $attached = 0;
    $unmatched = [];
    $added = [];
    foreach ($regimes as $proposed) {
        $target = null;
        foreach ($existingRegimes as $i => $current) {
            if (
                (string)($current['key'] ?? '') === (string)($proposed['key'] ?? '')
                || bootstrapRegimesOverlap($current, $proposed)
            ) {
                $target = $i;
                break;
            }
        }
        if ($target === null) {
            // --add-acts keeps every declared act and its corrected match rule (us/md had only its cooperative act).
            if (!empty($options['addActs']) && array_filter((array)($proposed['match'] ?? []))) {
                $proposed['added_by_bootstrap'] = date('c');
                $existingRegimes[] = $proposed;
                $added[] = (string)($proposed['key'] ?? '?');
                continue;
            }
            $unmatched[] = (string)($proposed['key'] ?? '?');
            continue;
        }
        if (!empty($proposed['evidence'])) {
            $existingRegimes[$target]['evidence'] = $proposed['evidence'];
            $attached++;
        }
    }

    // The corporate-import probe is excluded from $byAct above because it names no regime of
    // its own. Its answer is still evidence — of the provision that imports nonprofit
    // corporation duties — and leaving it unattached made an overlay impossible to corroborate
    // at all, which blocked us/fl on 2026-09-14 with no action an operator could take.
    $existingOverlays = is_array($existingEntry['overlays'] ?? null) ? $existingEntry['overlays'] : [];
    $overlayEvidence = null;
    foreach ($findings as $f) {
        if (in_array((string)$f['type'], bootstrapOverlayProbeTypes(), true) && !empty($f['evidence'])) $overlayEvidence = $f['evidence'];
    }
    $overlaysAttached = 0;
    if ($overlayEvidence !== null) {
        foreach ($existingOverlays as $i => $overlay) {
            if (!empty($overlay['evidence'])) continue;
            $name = strtolower((string)($overlay['key'] ?? '') . ' ' . (string)($overlay['label'] ?? ''));
            if (!str_contains($name, 'nonprofit') && !str_contains($name, 'corp')) continue;
            $existingOverlays[$i]['evidence'] = [$overlayEvidence];
            $overlaysAttached++;
        }
    }

    // Attaching to an existing overlay is not enough: a state bootstrapped from nothing has
    // no overlays, so the nonprofit-corporation probe - a paid question - had its answer
    // dropped on the floor. Measured on us/ar 2026-09-20, which named the Arkansas Nonprofit
    // Corporation Act of 1993 and recorded nothing, leaving the state's own 4-33 citations
    // matching no declared act. Declared unverified like any other proposal.
    $hasNonprofitOverlay = false;
    foreach ($existingOverlays as $overlay) {
        $name = strtolower((string)($overlay['key'] ?? '') . ' ' . (string)($overlay['label'] ?? ''));
        if (str_contains($name, 'nonprofit') || str_contains($name, 'corp')) $hasNonprofitOverlay = true;
    }
    $overlaysCreated = 0;
    if (!$hasNonprofitOverlay && ($overlay = bootstrapNonprofitOverlay($findings)) !== null) {
        $existingOverlays[] = $overlay;
        $overlaysCreated++;
    }

    // Same wholesale-replace bug the regimes merge above was already fixed for, just not
    // caught here yet: a scoped run (--types=corporate_import) wrote ONLY this run's findings,
    // discarding every previously recorded finding for every OTHER type. Confirmed 2026-09-17
    // on us/ca: a corporate_import-only run silently deleted its condominium,
    // planned_community and cooperative findings. Merge by type instead - a type this run
    // didn't examine keeps its prior finding(s); a type it did examine gets this run's answer.
    $existingFindings = is_array($existingEntry['bootstrap']['findings'] ?? null) ? $existingEntry['bootstrap']['findings'] : [];
    $probedTypes = array_values(array_unique(array_map(static fn($f) => (string)($f['type'] ?? ''), $findings)));
    $mergedFindings = array_values(array_filter(
        $existingFindings,
        static fn($f) => !in_array((string)($f['type'] ?? ''), $probedTypes, true)
    ));
    foreach ($findings as $f) $mergedFindings[] = $f;

    $document['jurisdictions'][$jKey] = array_merge($existingEntry, [
        // A prior verification of the DECLARED regimes is a separate fact from whether
        // today's probes came back confident, and this run's findings do not retroactively
        // un-verify a regime nothing here touched. Confirmed 2026-09-17: a
        // --types=corporate_import run forced an already-verified us/ca back to unverified
        // for a reason unconnected to what was actually probed.
        'verified' => (bool)($existingEntry['verified'] ?? false),
        'regimes' => $existingRegimes,
        'bootstrap' => ['generated_on' => date('c'), 'findings' => $mergedFindings],
    ], $existingOverlays ? ['overlays' => $existingOverlays] : []);

    file_put_contents($registryPath, json_encode($document, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    printf("\nAttached evidence to %d of %d declared regime(s) and %d overlay(s) for %s. Structure left untouched.\n", $attached, count($existingRegimes), $overlaysAttached, $jKey);
    if ($overlaysCreated > 0) {
        printf("Recorded %d nonprofit-corporation overlay(s) the state did not have, from this run's findings.\n", $overlaysCreated);
    }
    if ($added) {
        printf("Added %d act(s) the state did not declare: %s. Run audit_act_matching.php to check their match rules.\n", count($added), implode(', ', $added));
    }
    if ($unmatched) {
        printf("Not merged, no declared regime matches: %s. Re-run with --add-acts to add them, or --force-structure to replace the declared structure.\n", implode(', ', $unmatched));
    }
    printf("Run --validate and --health next.\n");
    return;
}

$document['jurisdictions'][$jKey] = array_merge($existingEntry, [
    'label' => bootstrapPlaceName($jurisdiction),
    'model' => count($regimes) > 1 ? 'parallel' : 'unified',
    'verified' => false,
    'regimes' => $regimes,
    'bootstrap' => ['generated_on' => date('c'), 'findings' => $findings],
]);
$newOverlay = empty($existingEntry['overlays']) ? bootstrapNonprofitOverlay($findings) : null;
if ($newOverlay !== null) $document['jurisdictions'][$jKey]['overlays'] = [$newOverlay];

file_put_contents($registryPath, json_encode($document, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
printf("\nWrote UNVERIFIED entry for %s with %d regime(s)%s. Run --validate and --health next.\n", $jKey, count($regimes), $newOverlay !== null ? ' and a nonprofit-corporation overlay' : '');
