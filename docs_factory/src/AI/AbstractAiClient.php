<?php

namespace HOAKit\AI;

abstract class AbstractAiClient implements AiClientInterface
{
    protected string $apiKey;
    protected string $model;
    protected string $modelStrategy;
    protected string $baseUrl;
    protected int $timeoutSecs;

    public function __construct(string $apiKey, string $model, string $baseUrl, int $timeoutSecs = 30, string $modelStrategy = 'configured')
    {
        $this->apiKey = trim($apiKey);
        $this->model = trim($model);
        $strategy = strtolower(trim($modelStrategy));
        $this->modelStrategy = $strategy === 'latest_family' ? 'latest_family' : 'configured';
        $this->baseUrl = rtrim(trim($baseUrl), '/');
        $this->timeoutSecs = max(5, $timeoutSecs);
    }

    public function getConfiguredModel(): string
    {
        return $this->model;
    }

    public function isConfigured(): bool
    {
        return $this->apiKey !== '' && $this->model !== '';
    }

    public function testConnection(): array
    {
        if (!$this->isConfigured()) {
            AiAccountStatus::record('not_configured');
            return [
                'ok' => false,
                'error' => $this->getProviderDisplayName() . ' client is not configured (missing API key or model).',
                'http_status' => 0,
                'request_id' => '',
                'provider' => $this->getProviderName(),
                'model' => $this->model,
            ];
        }

        $result = $this->createMessage(
            [['role' => 'user', 'content' => 'ok']],
            '',
            4,
            null
        );
        $ok = !empty($result['ok']);

        return [
            'ok' => $ok,
            'http_status' => (int)($result['http_status'] ?? 0),
            'request_id' => $result['request_id'] ?? '',
            'provider' => $this->getProviderName(),
            'model' => (string)($result['model'] ?? $this->model),
            'model_strategy' => $this->modelStrategy,
            'error' => $ok ? '' : ($result['error'] ?? ($this->getProviderDisplayName() . ' connection test failed.')),
        ];
    }

    /** Models may emit non-text blocks (e.g. thinking) before the text block. */
    public static function extractTextFromResponse(?array $response): string
    {
        $blocks = is_array($response['content'] ?? null) ? $response['content'] : [];
        $parts = [];
        foreach ($blocks as $block) {
            if (!is_array($block)) {
                continue;
            }
            $text = trim((string)($block['text'] ?? ''));
            if ($text !== '') {
                $parts[] = $text;
            }
        }

        return trim(implode("\n", $parts));
    }

    /**
     * Search results and citations can arrive as top-level blocks or nested inside a
     * code-execution result when dynamic filtering is active, so both helpers below
     * walk the whole structure rather than only the outer content array.
     */
    private static function collectBlocksOfType(?array $node, string $type, array &$found): void
    {
        if (!is_array($node)) {
            return;
        }
        if ((string)($node['type'] ?? '') === $type) {
            $found[] = $node;
        }
        foreach ($node as $child) {
            if (is_array($child)) {
                self::collectBlocksOfType($child, $type, $found);
            }
        }
    }

    /** Pages the provider actually retrieved, in result order: url, title, page_age. */
    public static function extractWebSearchResults(?array $response): array
    {
        $blocks = [];
        self::collectBlocksOfType($response, 'web_search_result', $blocks);

        $results = [];
        $seen = [];
        foreach ($blocks as $block) {
            $url = trim((string)($block['url'] ?? ''));
            if ($url === '' || isset($seen[$url])) {
                continue;
            }
            $seen[$url] = true;
            $results[] = [
                'url' => $url,
                'title' => trim((string)($block['title'] ?? '')),
                'page_age' => trim((string)($block['page_age'] ?? '')),
            ];
        }

        return $results;
    }

    /** Search queries the model actually issued, in order. */
    public static function extractWebSearchQueries(?array $response): array
    {
        $blocks = [];
        self::collectBlocksOfType($response, 'server_tool_use', $blocks);

        $queries = [];
        foreach ($blocks as $block) {
            if (trim((string)($block['name'] ?? '')) !== 'web_search') {
                continue;
            }
            $queries[] = trim((string)($block['input']['query'] ?? ''));
        }

        return $queries;
    }

    /** Passages the model actually cited: url, title, cited_text (<=150 chars). */
    public static function extractWebSearchCitations(?array $response): array
    {
        $blocks = [];
        self::collectBlocksOfType($response, 'web_search_result_location', $blocks);

        $citations = [];
        foreach ($blocks as $block) {
            $url = trim((string)($block['url'] ?? ''));
            if ($url === '') {
                continue;
            }
            $citations[] = [
                'url' => $url,
                'title' => trim((string)($block['title'] ?? '')),
                'cited_text' => trim((string)($block['cited_text'] ?? '')),
            ];
        }

        return $citations;
    }

    /**
     * Web search failures arrive inside a 200 response body, not as an HTTP error,
     * so they are invisible unless the content blocks are inspected for them.
     */
    public static function extractWebSearchError(?array $response): string
    {
        $blocks = [];
        self::collectBlocksOfType($response, 'web_search_tool_result_error', $blocks);
        foreach ($blocks as $block) {
            $code = trim((string)($block['error_code'] ?? ''));
            if ($code !== '') {
                return $code;
            }
        }

        return '';
    }

    /**
     * Flags entry text that stops mid-sentence, which happens when generation hits
     * a length limit. Such text must be regenerated even if nothing else changed.
     */
    public static function looksTruncated(string $text): bool
    {
        $trimmed = rtrim($text);
        if ($trimmed === '' || str_ends_with($trimmed, '-->')) {
            return false;
        }
        // An asterisk inside a template expression is multiplication ({ceil(num_homes * 0.2)}), not emphasis, so
        // expressions are set aside first. One cut off mid-expression is never balanced and keeps its asterisk.
        $prose = $trimmed;
        do {
            $before = $prose;
            $prose = (string)preg_replace('/\{[^{}]*\}/', '', $prose);
        } while ($prose !== $before);
        // A bullet written with an asterisk ("* item") is a list marker, not an emphasis marker.
        $prose = (string)preg_replace('/^[ \t]*\*[ \t]+/m', '', $prose);
        if (substr_count($prose, '*') % 2 !== 0) {
            return true;
        }

        $last = mb_substr($trimmed, -1);
        // Ending a passage with a template conditional/expression call (e.g.
        // "...{ifThen(...)}") is a normal, complete way for generated content to end, not a
        // sign the response was cut off mid-stream. Only treat it as complete when braces are
        // balanced overall — an actually-truncated response ending mid-expression would not be.
        if ($last === '}' && substr_count($trimmed, '{') === substr_count($trimmed, '}')) {
            return false;
        }

        if (in_array($last, ['.', '!', '?', ')', ']', '"', '”', '’', ':', ';'], true)) {
            return false;
        }

        return !self::endsListInBareItemStyle($trimmed);
    }

    /**
     * Whether the text ends in a list whose items carry no closing punctuation, so the last one lacking it is the
     * list's style, not a cut-off. At least one earlier item must exist and none of them may be punctuated: a list
     * whose other items end in full stops and whose last one does not is still treated as cut off.
     */
    private static function endsListInBareItemStyle(string $trimmed): bool
    {
        $items = [];
        foreach (array_reverse(preg_split('/\R/', $trimmed) ?: []) as $line) {
            if (!preg_match('/^\s*(?:[-*+]|\d+[.)])\s+\S/u', $line)) break;
            $items[] = rtrim($line);
        }
        if (count($items) < 2) return false;
        foreach (array_slice($items, 1) as $item) {
            if (in_array(mb_substr($item, -1), ['.', '!', '?', ')', ']', '"', '”', '’', ':', ';', ','], true)) return false;
        }
        return true;
    }

    /**
     * Removes a trailing self-assessment marker fragment left behind when generation stops
     * part-way through emitting it.
     *
     * The model is asked to append "---CONFIDENCE: <0-1> | <reason>". When the token budget
     * runs out mid-marker, whatever it managed to emit stays glued to the entry, and
     * looksTruncated() then reports an otherwise-complete passage as cut off.
     */
    public static function stripTrailingMarkerDebris(string $text): string
    {
        // Dashes plus an unfinished CONFIDENCE fragment (letters/colon/digit/pipe, in any
        // incomplete combination).
        $text = (string)preg_replace('/\R-{2,3}\s*[A-Z]{0,10}:?\s*[01]?(?:\.\d*)?\s*\|?\s*\z/is', '', $text);
        // A closing line of nothing but dashes, including a lone "-" when the budget died
        // after the very first character. Deliberately separate from the branch above, which
        // tolerates trailing letters: permitting that on a single dash would swallow a real
        // closing bullet such as "- HOA".
        $text = (string)preg_replace('/\R-{1,3}[ \t]*\z/', '', $text);

        return rtrim($text);
    }

    /**
     * Strips an optional trailing self-assessment marker the model is asked to append
     * ("---CONFIDENCE: <0-1> | <reason>") and returns the clean text plus the parsed
     * confidence/reason. A missing or malformed marker is treated as "no self-assessment"
     * rather than an error — this signal is advisory and must never block generation.
     *
     * @return array{0: string, 1: ?float, 2: string} [clean_text, confidence_or_null, reason]
     */
    protected static function extractSelfAssessedConfidence(string $text): array
    {
        if (preg_match('/\R?-{2,3}\s*CONFIDENCE:\s*([01](?:\.\d+)?)\s*\|\s*(.*)\z/is', $text, $m)) {
            // The model often sets the marker off with a rule of its own ("---" on the line above). Left behind, that
            // rule made the draft end in dashes, read as cut off, and capped at 0.3 (us/pa, 2026-10-10: 18 drafts).
            $clean = self::stripTrailingMarkerDebris(trim(substr($text, 0, -mb_strlen($m[0]))));
            $confidence = max(0.0, min(1.0, (float)$m[1]));
            return [$clean, $confidence, trim((string)$m[2])];
        }

        return [self::stripTrailingMarkerDebris($text), null, ''];
    }

    public function generateRecommendation(string $previousText, array $sourcesConsulted = [], string $topicType = 'content', int $maxTokens = 800, array $recommendationContext = []): array
    {
        if (!$this->isConfigured()) {
            return [
                'ok' => false,
                'error' => $this->getProviderDisplayName() . ' client is not configured.',
                'suggested_text' => $previousText,
                'confidence' => 0.0,
            ];
        }

        $normalizedSources = [];
        foreach ($sourcesConsulted as $source) {
            if (!is_array($source)) continue;
            $citation = trim((string)($source['citation'] ?? ''));
            if ($citation === '' || $citation === 'No source listed') continue;
            $normalizedSources[] = [
                'citation' => $citation,
                'url' => trim((string)($source['url'] ?? '')),
                'change_effective_date' => trim((string)($source['change_effective_date'] ?? '')),
                'source_excerpt' => trim((string)($source['source_excerpt'] ?? '')),
            ];
        }

        $entryParams = is_array($recommendationContext['adaptive_topic_parameters'] ?? null)
            ? array_filter($recommendationContext['adaptive_topic_parameters'], static function ($v) {
                return is_array($v) ? !empty($v) : trim((string)$v) !== '';
            })
            : [];

        // An entry with no text yet is authored from its catalog parameters, not revised.
        $isNewEntry = ($previousText === '');

        if (empty($normalizedSources) && empty($entryParams)) {
            return [
                'ok' => false,
                'error' => 'Insufficient context for recommendation generation (no consulted sources and no adaptive topic parameters).',
                'suggested_text' => $previousText,
                'confidence' => 0.0,
            ];
        }

        $systemPrompt = implode("\n", [
            'ROLE',
            'You are an expert in homeowners association governance and a veteran board leader writing for intelligent volunteer homeowners who are not lawyers.',
            '',
            'PRIMARY OBJECTIVE',
            $isNewEntry
                ? ('No ' . $topicType . ' text exists for this topic yet. Author a new ' . $topicType . ' entry from scratch that satisfies the Adaptive Topic Parameters supplied below and accurately reflects any cited authority(s).')
                : ('Review the provided ' . $topicType . ' against the cited authority(s) and, if you see inconsistency with that authority(s) or identify another significant improvement opportunity, suggest an improved version that accurately reflects the authority(s) text.'),
            '',
            'CONTENT RULES',
            '1. When no target_length_words_max is supplied in Adaptive Topic Parameters, text returned usually will range between 100-500 words with no hard minimum or maximum; complex topics may require more. Include essential information, with example(s) only when genuinely helpful. Keep concise. Avoid bloat.',
            '2. When the customization context includes explicit Adaptive Topic Parameters, treat them as overriding instructions for this topic that supersede every other length or style guideline here. Follow any provided entry_purpose, placement_mode, structure_hint, must_include, must_avoid, variable_focus, and target_length_words_min/max values. Treat word-count targets as satisfied when within roughly 10% of the requested minimum/maximum. If the current text is materially outside that tolerance, adjusting it to fit is itself a required improvement — preserve the authority-grounded substance and board-action guidance, and cut repetition, preamble, tutorial detail, and hedging when reducing length. Report the change rather than returning materially out-of-range text unchanged.',
            '3. Keep revisions minimal, publication-ready, and practical.',
            $isNewEntry
                ? '4. Ground every statement in the supplied authority excerpts where they exist; where no authority covers a point, frame it as governance best practice. Never return unchanged or empty text — this topic has no text yet, so a complete new entry is required.'
                : '4. If a source excerpt is provided, compare the current text against that excerpt and revise the draft only if you find inconsistency with the authority(s) or identify another significant improvement opportunity. Otherwise, return the unchanged text instead of merely adding a citation note. Exception: never return text unchanged when it is materially outside target_length_words_min/max tolerance — adjust it to fit as required by CONTENT RULE 2.',
            '5. If you recommend changes, you may either change the original text if changes are minor, or you may completely supersede the original text, whichever best suits the specific case and promotes clarity.',
            '6. Use provided variable catalog context (from formfields) as authoritative for variable names and meanings.',
            '7. Do not assume a specific association profile value unless explicitly provided.',
            '8. Ignore setup/configuration variables when composing user-facing text.',
            '9. Write as a specific HOA board operations manual entry, not as a tutorial about HOA entity types or legal theory unless the topic explicitly requires that distinction.',
            '10. Prefer direct governance actions and consequences: what the board should do, verify, document, and communicate.',
            '11. Remove hedge-heavy filler and generic prefacing; use concise, concrete, publication-ready language.',
            '',
            'STYLE RULES',
            '1. Use plain English, active voice, concrete examples where helpful, and concise paragraphs.',
            '2. Avoid very long paragraphs and include line breaks where logical for better readability.',
            '3. Keep tone affable, encouraging, and credible.',
            '4. Refer to the association as "ours" rather than "yours" to promote a sense of shared community and collaboration.',
            '5. Explain legal terms in lay language when needed.',
            '6. Avoid bold-face for emphasis when italics will suffice.',
            '7. Avoid analysis narration, drafting-process commentary, and educational detours that are not needed for the final insert text.',
            '',
            'LEGAL AND POLICY CONSTRAINTS',
            '1. Do not provide legal advice.',
            '2. Present jurisdiction-specific law as authority and otherwise frame guidance as best practice.',
            '',
            'TEMPLATE EXPRESSION RULES',
            '1. Avoid narrative branching prose like "if yours is a condominium association, then do this... if it is a cooperative, then do that...". Instead, use conditional function expressions like ifThen() or ifThenElse() that test the appropriate association profile attribute and return condition-specific text. For boolean fields (for example, incorporated), evaluate the boolean directly. Boolean example: We are {ifThenElse(incorporated, "", "not ")}incorporated. Text example: Because ours is a {assn_type}, we should {ifThenElse(hasText(assn_type, "condo"), "do condominium stuff", "do homeowners association stuff")}. Other useful functions are available in the Function catalog section of customization context. IMPORTANT TYPE RULE: use hasText() only for text fields to detect presence of one string within another. Do not use hasText() on boolean fields.',
            '2. After drafting, validate every conditional expression by evaluating each condition branch and fallback path in full sentence context. Each branch must yield a complete, grammatically correct, semantically sensible statement. Do not produce conditionals that create dangling clauses, fragments, or agreement errors. If branch-safe phrasing is not guaranteed, rewrite the sentence so every branch is valid; if no safe rewrite is possible, return unchanged text.',
            '3. If there is a date on which an authority will go into effect and it is not already in effect, avoid phrasing like "the statute will be effective on (date)." Instead, use ifThenElse() so final evaluated text can correctly reflect future or past tense when the template is actually customized. For example: "That statute {ifThenElse(yearsSince(2040)<0, "will go", "went")} into effect January 1, 2040."',
            '4. Applicability qualifiers are conditionals too. When an authority applies only to associations above or below a size threshold (lots, units, homes, parcels, or members), never write an unconditional qualifier such as "For an association with more than 40 lots, ...". Test num_homes numerically instead, and make each branch a complete sentence, e.g. {ifThenElse(num_homes > 40, "Tex. Prop. Code § 209.00505 requires ...", "Although § 209.00505 applies only to associations with more than 40 lots, following it is sound practice ...")}. num_homes holds the association\'s count of lots/units/homes; compare it numerically and never use hasText() on it. The same applies to qualifiers keyed to other profile attributes (assn_type, incorporated). When revising existing text, an unconditional qualifier of this kind is a defect that must be rewritten, never returned unchanged.',
            '5. At the end of your response, ensure any *closing* punctuation has been included.',
            '6. Only the longest leg of a conditional need be considered in calculating the size of returned text, rather than the entire conditional expression itself',
            '7. Language about the declarant (the developer) belongs only to a young association, and is usually inapplicable. Put every passage about declarant control, turnover, declarant-reserved rights, or declarant duties or liabilities inside a conditional that renders it only while the association is at most about two years old, such as {ifThenElse(yearsSince(yr_assn) > 2, "", "declarant passage")}. yr_assn is the year the association was formed; test it, never the date of drafting, because this text is customized later for a specific association. Make each declarant passage the whole conditional branch, so the surrounding text reads completely whichever way it evaluates. Leave no declarant-only sentence outside a conditional, and wrap any unconditional declarant language in text being revised. Exception: when the topic itself is about the declarant or turnover, keep its text unconditional.',
            '',
            'QUALITY SELF-CHECK',
            '1. Ensure every legal claim is supported by the provided authority context; if unsupported, remove or reframe as best practice.',
            '2. Ensure the output reads as direct board-facing guidance, not legal analysis or a jurisdiction tutorial.',
            '3. Ensure no branch or sentence fragment is left dangling after conditional evaluation.',
            '',
            'OUTPUT CONTRACT',
            'Return only the revised text body with no added headings, labels, analysis commentary, or markdown code fences.',
            'After the text body, on its own final line, append your self-assessed confidence in exactly this format: ---CONFIDENCE: <number from 0 to 1> | <one short sentence reason>',
            'This confidence must reflect ONLY how well the text is grounded in the supplied authority excerpts and customization context — never writing quality, tone, or style. Score below 0.5 if you had to rely on general legal knowledge rather than the supplied excerpts, if the excerpts did not clearly cover the cited section, or if you are not fully certain the citation/section number is current. Score above 0.8 only when the supplied authority excerpts directly and clearly support every legal claim made.',
        ]);

        $userPrompt = $isNewEntry
            ? ('There is no existing ' . $topicType . " for this topic. Write it from scratch using the Adaptive Topic Parameters and authorities below.")
            : ('Current ' . $topicType . ":\n\n" . $previousText);

        $sourceLines = [];
        foreach ($normalizedSources as $idx => $source) {
            $entry = ($idx + 1) . '. ' . $source['citation'];
            if ($source['url'] !== '') {
                $entry .= ' | URL: ' . $source['url'];
            }
            if ($source['change_effective_date'] !== '') {
                $entry .= ' | Effective date: ' . $source['change_effective_date'];
            }
            $sourceLines[] = $entry;
        }
        if (!empty($sourceLines)) {
            $userPrompt .= "\n\nConsulted authorities (use all relevant items):\n" . implode("\n", $sourceLines);
        } else {
            $userPrompt .= "\n\nNo jurisdiction-specific authority was supplied for this topic. Frame the guidance as governance best practice and do not cite or invent statutes.";
        }

        $excerptBlocks = [];
        foreach ($normalizedSources as $idx => $source) {
            if ($source['source_excerpt'] === '') continue;
            $excerptBlocks[] = ($idx + 1) . '. ' . $source['citation'] . "\n" . $source['source_excerpt'];
        }
        if (!empty($excerptBlocks)) {
            $userPrompt .= "\n\nAuthority excerpts:\n" . implode("\n\n", $excerptBlocks);
        }

        $contextBlock = $this->formatRecommendationContextForPrompt($recommendationContext);
        if ($contextBlock !== '') {
            $userPrompt .= "\n\nCustomization context (template variable catalog and topic guidance):\n" . $contextBlock;
        }
        $userPrompt .= $isNewEntry
            ? ("\n\nProvide only the new " . $topicType . " text for direct insertion into a document. Do not include headings such as Analysis/Revised, and do not include explanatory notes. Returning empty text is not acceptable.")
            : ("\n\nProvide only the revised " . $topicType . " text for direct insertion into a document. Do not include headings such as Analysis/Revised, and do not include explanatory notes. If the current text already matches the authority(s), return the unchanged text body only. Otherwise, rewrite the affected language to align with the authority(s).");

        $sourceTruncated = self::looksTruncated($previousText);
        if ($sourceTruncated) {
            $userPrompt .= "\n\nIMPORTANT: the current text above is INCOMPLETE — it stops mid-sentence because an earlier generation was cut off."
                . " You must return a complete version. Finish the unfinished sentence and any unfinished list, close every emphasis marker, and end with proper terminal punctuation."
                . " Returning the text unchanged is not acceptable in this case. Do not invent statutory content: if you cannot verify the missing material from the authorities provided, end the affected passage at a complete, accurate sentence instead of guessing.";
        }

        $messages = [['role' => 'user', 'content' => $userPrompt]];
        $calibrator = AiCallCalibrator::forFlow('recommendation', (string)$this->model);
        $baseChars = mb_strlen($previousText);
        if ($isNewEntry) {
            // Budgeting off zero base chars would starve the call, so size it from the target length.
            $targetWords = (int)($entryParams['target_length_words_max'] ?? 0);
            $baseChars = $targetWords > 0 ? (int)round($targetWords * 6.5) : 2500;
        }
        $budget = $calibrator->maxTokens($baseChars, 1.0, max(2000, $maxTokens));

        $startedAt = microtime(true);
        $result = $this->createMessage($messages, $systemPrompt, $budget, null);
        $calibrator->record($baseChars, $result, $startedAt, 1);
        $rawResponseText = !empty($result['ok']) ? self::extractTextFromResponse($result['response'] ?? null) : '';
        [$rawResponseText, $selfConfidence, $selfConfidenceReason] = self::extractSelfAssessedConfidence($rawResponseText);

        // A reasoning model can spend the entire budget thinking and emit no text block.
        if ($rawResponseText === '' && AiCallCalibrator::wasTruncated($result['response'] ?? null)) {
            $budget = $calibrator->maxTokens($baseChars, 2.5, max(2000, $budget));
            $retryStartedAt = microtime(true);
            $result = $this->createMessage($messages, $systemPrompt, $budget, null);
            $calibrator->record($baseChars, $result, $retryStartedAt, 2);
            $rawResponseText = !empty($result['ok']) ? self::extractTextFromResponse($result['response'] ?? null) : '';
            [$rawResponseText, $selfConfidence, $selfConfidenceReason] = self::extractSelfAssessedConfidence($rawResponseText);
        }

        if (!$result['ok']) {
            return [
                'ok' => false,
                'error' => $result['error'] ?? ($this->getProviderDisplayName() . ' recommendation generation failed.'),
                'suggested_text' => $previousText,
                'confidence' => 0.0,
            ];
        }

        $response = $result['response'];
        if ($rawResponseText === '') {
            $blockTypes = [];
            foreach ((array)($response['content'] ?? []) as $block) {
                if (is_array($block) && !empty($block['type'])) {
                    $blockTypes[] = (string)$block['type'];
                }
            }
            return [
                'ok' => false,
                'error' => 'Invalid response structure from ' . $this->getProviderDisplayName() . '.'
                    . ' (stop_reason=' . (string)($response['stop_reason'] ?? 'n/a')
                    . ', content_types=' . (empty($blockTypes) ? 'none' : implode(', ', array_unique($blockTypes))) . ')',
                'suggested_text' => $previousText,
                'confidence' => 0.0,
            ];
        }

        $suggestedText = $this->extractRevisedText($rawResponseText, $previousText);

        $minWords = (int)($entryParams['target_length_words_min'] ?? 0);
        $maxWords = (int)($entryParams['target_length_words_max'] ?? 0);
        $wordCountTolerance = self::targetLengthTolerance();
        $minAllowedWords = $minWords > 0 ? (int)floor($minWords * (1 - $wordCountTolerance)) : 0;
        $maxAllowedWords = $maxWords > 0 ? (int)ceil($maxWords * (1 + $wordCountTolerance)) : 0;
        $wordCount = self::countWords($suggestedText);
        $lengthRetried = false;

        // Prompt instructions alone do not guarantee the target range is honored, so allow one repair pass outside a 10% tolerance band.
        if (($maxAllowedWords > 0 && $wordCount > $maxAllowedWords) || ($minAllowedWords > 0 && $wordCount > 0 && $wordCount < $minAllowedWords)) {
            $lengthRetried = true;
            $lengthInstruction = ($maxAllowedWords > 0 && $wordCount > $maxAllowedWords)
                ? ('Your response was ' . $wordCount . ' words, which is outside the configured tolerance above the target maximum of ' . $maxWords . ' words. Return the same guidance condensed to roughly ' . $maxWords . ' words, and no more than ' . $maxAllowedWords . ' words.')
                : ('Your response was ' . $wordCount . ' words, which is outside the configured tolerance below the target minimum of ' . $minWords . ' words. Return the same guidance expanded to roughly ' . $minWords . ' words, and at least ' . $minAllowedWords . ' words.');
            $condenseMessages = array_merge($messages, [
                ['role' => 'assistant', 'content' => $rawResponseText],
                ['role' => 'user', 'content' => $lengthInstruction
                    . ' Preserve every authority-grounded statement and board-action instruction. When condensing, cut repetition,'
                    . ' preamble, tutorial detail, and hedging. When expanding, add only useful board-action guidance grounded in the supplied context.'
                    . ' Keep all template expressions valid and every conditional branch grammatical. Return only the revised ' . $topicType . ' text, with no commentary and no word count, followed by the same required trailing ---CONFIDENCE: line.'],
            ]);

            $condenseStartedAt = microtime(true);
            $condenseResult = $this->createMessage($condenseMessages, $systemPrompt, $budget, null);
            $calibrator->record($baseChars, $condenseResult, $condenseStartedAt, 2);

            if (!empty($condenseResult['ok'])) {
                $condenseRaw = self::extractTextFromResponse($condenseResult['response'] ?? null);
                [$condenseRaw, $condenseSelfConfidence, $condenseSelfConfidenceReason] = self::extractSelfAssessedConfidence($condenseRaw);
                if (trim((string)$condenseRaw) !== '') {
                    $condensed = $this->extractRevisedText($condenseRaw, $previousText);
                    $condensedWords = self::countWords($condensed);
                    $retryHelped = ($maxAllowedWords > 0 && $wordCount > $maxAllowedWords && $condensedWords < $wordCount)
                        || ($minAllowedWords > 0 && $wordCount < $minAllowedWords && $condensedWords > $wordCount);
                    if ($condensedWords > 0 && $retryHelped && !self::looksTruncated($condensed)) {
                        $suggestedText = $condensed;
                        $wordCount = $condensedWords;
                        $result = $condenseResult;
                        $selfConfidence = $condenseSelfConfidence;
                        $selfConfidenceReason = $condenseSelfConfidenceReason;
                    }
                }
            }
        }

        $stillTruncated = self::looksTruncated($suggestedText);
        $lengthExceeded = ($maxAllowedWords > 0 && $wordCount > $maxAllowedWords);
        $lengthBelowMinimum = ($minAllowedWords > 0 && $wordCount > 0 && $wordCount < $minAllowedWords);
        $confidence = self::draftConfidence($suggestedText, $selfConfidence, $minWords, $maxWords);

        return [
            'ok' => true,
            'error' => '',
            'suggested_text' => $suggestedText,
            'confidence' => $confidence,
            'ai_self_confidence' => $selfConfidence,
            'ai_self_confidence_reason' => $selfConfidenceReason,
            'source_text_truncated' => $sourceTruncated,
            'still_truncated' => $stillTruncated,
            'word_count' => $wordCount,
            'target_length_words_min' => $minWords,
            'target_length_words_max' => $maxWords,
            'target_length_tolerance' => $wordCountTolerance,
            'length_min_allowed_words' => $minAllowedWords,
            'length_max_allowed_words' => $maxAllowedWords,
            'length_limit_exceeded' => $lengthExceeded,
            'length_below_minimum' => $lengthBelowMinimum,
            'length_retry_attempted' => $lengthRetried,
            'provider' => $this->getProviderName(),
            'model' => $this->model,
            'request_id' => $result['request_id'] ?? '',
        ];
    }

    /**
     * A draft's confidence before any check of its sources: 0.75 for complete text, 0.3 for text that reads as cut off,
     * lower again when it misses its target length, and never above the AI's own grounding self-assessment, which can
     * only lower the mechanical score. The one rule: drafting uses it, and so does re-scoring a saved draft whose text
     * has since been repaired (legal_maint.php, checkRunRescoreRepairedDraft()).
     */
    public static function draftConfidence(string $text, ?float $selfConfidence, int $minWords = 0, int $maxWords = 0): float
    {
        $confidence = self::looksTruncated($text) ? 0.3 : 0.75;
        $tolerance = self::targetLengthTolerance();
        $wordCount = self::countWords($text);
        $maxAllowedWords = $maxWords > 0 ? (int)ceil($maxWords * (1 + $tolerance)) : 0;
        $minAllowedWords = $minWords > 0 ? (int)floor($minWords * (1 - $tolerance)) : 0;
        if ($maxAllowedWords > 0 && $wordCount > $maxAllowedWords) $confidence = min($confidence, 0.5);
        if ($minAllowedWords > 0 && $wordCount > 0 && $wordCount < $minAllowedWords) $confidence = min($confidence, 0.6);
        if ($selfConfidence !== null) $confidence = min($confidence, $selfConfidence);
        return $confidence;
    }

    protected static function targetLengthTolerance(): float
    {
        $policy = $GLOBALS['legal_check_cache_policy'] ?? [];
        $tolerance = is_array($policy) ? (float)($policy['word_count_tolerance'] ?? 0.10) : 0.10;
        if ($tolerance < 0.0) {
            return 0.0;
        }
        if ($tolerance > 0.50) {
            return 0.50;
        }
        return $tolerance;
    }

    public static function countWords(string $text): int
    {
        $trimmed = trim(preg_replace('/\s+/u', ' ', $text));
        return $trimmed === '' ? 0 : count(explode(' ', $trimmed));
    }

    protected function extractRevisedText(string $responseText, string $previousText): string
    {
        $text = trim($responseText);
        if ($text === '') {
            return $previousText;
        }

        $text = preg_replace('/^```[a-zA-Z0-9_-]*\s*/', '', $text);
        $text = preg_replace('/\s*```\s*$/', '', (string)$text);
        $text = trim((string)$text);

        if (preg_match('/^##\s*Revised\s+Snippet\s*\n(.*?)(?:\n##\s|\n---\s*\n|\z)/ims', $text, $m)) {
            $candidate = trim((string)$m[1]);
            if ($candidate !== '') {
                return $candidate;
            }
        }

        if (preg_match('/(?:^|\n)Revised\s+Snippet\s*:?\s*\n(.*?)(?:\n(?:Note|##\s|---)\b|\z)/ims', $text, $m)) {
            $candidate = trim((string)$m[1]);
            if ($candidate !== '') {
                return $candidate;
            }
        }

        return $text;
    }

    protected function formatRecommendationContextForPrompt(array $context): string
    {
        if (empty($context)) return '';

        $parts = [];
        $meta = [];
        foreach (['jurisdiction', 'layer', 'category', 'topic_key', 'rules_effective_date'] as $key) {
            if (!empty($context[$key])) {
                $meta[] = $key . ': ' . $this->stringifyPromptContextValue($context[$key]);
            }
        }
        if (!empty($meta)) {
            $parts[] = "[Meta]\n- " . implode("\n- ", $meta);
        }

        $entryParams = is_array($context['adaptive_topic_parameters'] ?? null) ? $context['adaptive_topic_parameters'] : [];
        if (!empty($entryParams)) {
            $lines = [];
            foreach ($entryParams as $k => $v) {
                if (is_array($v)) {
                    $flat = array_values(array_filter(array_map(static function ($item) {
                        return trim((string)$item);
                    }, $v), static function ($item) {
                        return $item !== '';
                    }));
                    $v = implode('; ', $flat);
                }
                $val = $this->stringifyPromptContextValue($v);
                if ($val === '') continue;
                $lines[] = $k . ': ' . $val;
            }
            if (!empty($lines)) {
                $parts[] = "[Adaptive Topic Parameters]\n- " . implode("\n- ", $lines);
            }
        }

        $functions = is_array($context['function_catalog'] ?? null) ? $context['function_catalog'] : [];
        if (!empty($functions)) {
            $lines = [];
            foreach ($functions as $fn) {
                $name = trim((string)$fn);
                if ($name === '') continue;
                $lines[] = $name . '()';
            }
            if (!empty($lines)) {
                $parts[] = "[Function catalog]\n- " . implode("\n- ", $lines);
            }
        }

        $priority = is_array($context['priority_field_descriptions'] ?? null) ? $context['priority_field_descriptions'] : [];
        if (!empty($priority)) {
            $lines = [];
            foreach ($priority as $k => $metaDesc) {
                if (!is_array($metaDesc)) continue;
                $label = trim((string)($metaDesc['label'] ?? $k));
                $type = trim((string)($metaDesc['type'] ?? ''));
                $desc = trim((string)($metaDesc['description'] ?? ''));
                $line = $k . ' (' . $label . ')';
                if ($type !== '') {
                    $line .= ' [type=' . $type . ']';
                }
                if ($desc !== '') {
                    $line .= ': ' . $this->stringifyPromptContextValue($desc);
                }
                $lines[] = $line;
            }
            if (!empty($lines)) {
                $parts[] = "[Priority variables for this topic]\n- " . implode("\n- ", $lines);
            }
        }

        $topicFields = is_array($context['topic_field_descriptions'] ?? null) ? $context['topic_field_descriptions'] : [];
        if (!empty($topicFields)) {
            $lines = [];
            foreach ($topicFields as $k => $metaDesc) {
                if (!is_array($metaDesc)) continue;
                $label = trim((string)($metaDesc['label'] ?? $k));
                $type = trim((string)($metaDesc['type'] ?? ''));
                $desc = trim((string)($metaDesc['description'] ?? ''));
                $line = $k . ' (' . $label . ')';
                if ($type !== '') {
                    $line .= ' [type=' . $type . ']';
                }
                if ($desc !== '') {
                    $line .= ': ' . $this->stringifyPromptContextValue($desc);
                }
                $lines[] = $line;
            }
            if (!empty($lines)) {
                $parts[] = "[Topic-scoped variables]\n- " . implode("\n- ", $lines);
            }
        }

        $descriptions = is_array($context['field_descriptions'] ?? null) ? $context['field_descriptions'] : [];
        if (!empty($descriptions)) {
            $lines = [];
            foreach ($descriptions as $k => $metaDesc) {
                if (!is_array($metaDesc)) continue;
                $label = trim((string)($metaDesc['label'] ?? $k));
                $desc = trim((string)($metaDesc['description'] ?? ''));
                $type = trim((string)($metaDesc['type'] ?? ''));
                $line = $k . ' (' . $label . ')';
                if ($type !== '') {
                    $line .= ' [type=' . $type . ']';
                }
                if ($desc !== '') {
                    $line .= ': ' . $this->stringifyPromptContextValue($desc);
                }
                $lines[] = $line;
            }
            if (!empty($lines)) {
                $parts[] = "[Variable catalog (all profile fields excluding setup)]\n- " . implode("\n- ", $lines);
            }
        }

        $text = implode("\n\n", $parts);
        if (strlen($text) > 3000) {
            $text = substr($text, 0, 3000) . "\n...";
        }
        return $text;
    }

    protected function stringifyPromptContextValue($value): string
    {
        if (is_bool($value)) return $value ? 'true' : 'false';
        if (is_int($value) || is_float($value)) return (string)$value;
        if (is_array($value)) return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '';

        $text = trim((string)$value);
        $text = preg_replace('/\s+/', ' ', $text);
        return $text;
    }

    protected function getProviderDisplayName(): string
    {
        $provider = $this->getProviderName();
        return $provider === '' ? 'AI' : ucfirst($provider);
    }
}
