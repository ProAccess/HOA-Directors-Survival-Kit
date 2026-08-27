<?php

namespace HOAKit;

/**
 * CompositionHarmonizer — Phase 3 of the composition tier.
 *
 * Library Context Entries are authored to stand alone, so each one restates its
 * own setup. When several land next to each other in a generated document, the
 * reader meets the same rule, the same citation, or the same lead-in twice, and
 * the seams between entries read as abrupt. Phase 2 detects those windows; this
 * class asks the AI to recompose them as a single continuous passage.
 *
 * Entries are rewritten in place, keyed by occurrence index, so the document's
 * structure and entry ordering are untouched.
 */
class CompositionHarmonizer
{
    private const CITATION_PATTERN = '/(?:§+\s*|(?:civil\s+code\s+)?sections?\s+)[0-9][0-9.\-]*/iu';

    private array $tuning;

    public function __construct(array $tuning)
    {
        $this->tuning = $tuning + [
            'harmonize_same_category_only' => true,
            'harmonize_timeout_secs' => 90,
        ];
    }

    /**
     * Rewrites one flagged window as a group.
     *
     * @param array $entries Ordered [occurrence_index, topic_key, content]
     * @return array{ok:bool, error:string, entries:array<int,array{status:string,entry:string}>, notes:string}
     */
    public function harmonizeWindow(array $entries, string $jurisdictionKey = ''): array
    {
        $entries = array_values(array_filter($entries, static function ($e): bool {
            return is_array($e) && trim((string)($e['content'] ?? '')) !== '';
        }));

        if (count($entries) < 2) {
            return $this->failure('Harmonization needs at least two entries.');
        }

        if (!empty($this->tuning['harmonize_same_category_only']) && !$this->sharesTopicCategory($entries)) {
            return $this->failure('Window spans multiple topic categories; skipped by configuration.');
        }

        $client = $this->makeClient();
        if ($client === null) {
            return $this->failure('AI client not available.');
        }
        if (!$client->isConfigured()) {
            return $this->failure('AI client not configured.');
        }

        $totalChars = 0;
        foreach ($entries as $entry) {
            $totalChars += strlen((string)$entry['content']);
        }

        // Learned budget instead of a fixed cap: a static number goes stale as models,
        // pricing, and verbosity change, silently truncating output until someone notices.
        $calibrator = \HOAKit\AI\AiCallCalibrator::forFlow('composition_harmonize', $this->modelName());
        $budget = $calibrator->maxTokens(
            $totalChars,
            (float)($this->tuning['harmonize_token_multiplier'] ?? 1.6),
            2000,
            (int)($this->tuning['harmonize_token_ceiling'] ?? 16000)
        );

        $startedAt = microtime(true);
        $result = $client->createMessage(
            [['role' => 'user', 'content' => $this->buildUserPrompt($entries, $jurisdictionKey)]],
            $this->buildSystemPrompt(),
            $budget,
            null
        );
        $calibrator->record($totalChars, $result, $startedAt);

        if (empty($result['ok']) || !is_array($result['response'] ?? null)) {
            return $this->failure((string)($result['error'] ?? 'AI request failed.'));
        }

        $response = (array)$result['response'];

        if (\HOAKit\AI\AiCallCalibrator::wasTruncated($response)) {
            return $this->failure('AI response hit the output token limit before finishing.');
        }

        $raw = \HOAKit\AI\AbstractAiClient::extractTextFromResponse($response);
        if (trim($raw) === '') {
            return $this->failure('Empty AI response.');
        }

        return $this->parseResponse($raw, $entries);
    }

    public function harmonizeWindowWithRecovery(array $entries, string $jurisdictionKey = ''): array
    {
        $first = $this->harmonizeWindow($entries, $jurisdictionKey);
        if (!empty($first['ok']) || !$this->isTokenLimitFailure($first)) {
            return $first;
        }

        $retryTuning = $this->tuning + [
            'harmonize_token_multiplier' => 2.5,
            'harmonize_token_ceiling' => 32000,
        ];
        $retry = new self($retryTuning);
        $second = $retry->harmonizeWindow($entries, $jurisdictionKey);
        if (!empty($second['ok'])) {
            $second['recovery_strategy'] = 'larger_output_budget';
            return $second;
        }

        if (count($entries) < 3 || !$this->isTokenLimitFailure($second)) {
            return $second;
        }

        $mergedEntries = [];
        $notes = [];
        $chunks = array_chunk($entries, 2);
        foreach ($chunks as $chunkIndex => $chunk) {
            if (count($chunk) < 2) {
                $mergedEntries[(int)$chunk[0]['occurrence_index']] = ['entry' => (string)$chunk[0]['content']];
                continue;
            }

            $chunkResult = $retry->harmonizeWindow($chunk, $jurisdictionKey);
            if (empty($chunkResult['ok'])) {
                return [
                    'ok' => false,
                    'error' => 'AI composition optimization hit the output token limit after retrying and splitting the window.',
                    'entries' => [],
                    'notes' => '',
                    'recovery_strategy' => 'split_windows_failed',
                ];
            }

            foreach ((array)($chunkResult['entries'] ?? []) as $index => $entry) {
                $mergedEntries[(int)$index] = $entry;
            }
            if (trim((string)($chunkResult['notes'] ?? '')) !== '') {
                $notes[] = (string)$chunkResult['notes'];
            }
        }

        ksort($mergedEntries, SORT_NUMERIC);
        return [
            'ok' => true,
            'entries' => $mergedEntries,
            'notes' => implode(' ', $notes),
            'recovery_strategy' => 'split_windows',
        ];
    }

    /**
     * Covers both truncation signals: a whole-response cutoff caught by
     * AiCallCalibrator::wasTruncated(), and a per-entry cutoff caught by
     * AbstractAiClient::looksTruncated() during parseResponse(). Both mean the same
     * thing — the AI ran out of output budget — and both should trigger the
     * larger-budget retry / window-splitting recovery below.
     */
    private function isTokenLimitFailure(array $result): bool
    {
        $error = strtolower((string)($result['error'] ?? ''));
        return str_contains($error, 'output token limit') || str_contains($error, 'truncated text');
    }

    /** @return array<int, string> Distinct statute citations found in the text. */
    public static function citations(string $text): array
    {
        if (!preg_match_all(self::CITATION_PATTERN, $text, $matches)) {
            return [];
        }

        $out = [];
        foreach ($matches[0] as $match) {
            $normalized = CompositionScreener::canonicalCitation($match);
            if ($normalized !== '' && $normalized !== '§') {
                $out[$normalized] = true;
            }
        }

        return array_keys($out);
    }

    private function buildSystemPrompt(): string
    {
        return implode("\n", [
            'ROLE',
            'You are an expert in homeowners association governance and a veteran board leader, editing a passage that will be read by intelligent volunteer homeowners who are not lawyers.',
            'Your output will be consumed by an automated JSON parser. Return strict JSON only.',
            '',
            'THE PROBLEM YOU ARE SOLVING',
            'The passage below is assembled from separate Context Entries, each written to stand alone without knowing what would precede or follow it. Placed next to each other, they read poorly: the same rule gets stated twice, the same statute gets cited again a paragraph later, each entry restates context the reader just finished reading, and the transitions between entries are abrupt or repetitive.',
            'Your job is to harmonize them — to recompose the group so it reads as one continuous, well-edited passage written by a single author who knew the whole sequence in advance.',
            '',
            'WHAT TO FIX',
            '1. Redundancy: if two entries explain the same rule, requirement, deadline, or definition, keep the fullest explanation where it first belongs and reduce the later one to a brief reference or remove it.',
            '2. Shared legal concepts: if adjacent entries discuss the same legal mechanism, operational duty, defined term, procedural step, actor, notice or delivery method, deadline framework, approval standard, recordkeeping duty, enforcement path, meeting requirement, election requirement, assessment process, or disclosure obligation, treat that overlap as one shared concept even when the wording or jurisdiction-specific terminology differs.',
            '3. Concept-first rewrite: explain each shared concept once where it first naturally belongs. Later entries should apply that concept only to their distinct subject matter, using a short reference when needed instead of re-explaining the same mechanism.',
            '4. Repeated citations: cite a statute in full where it is first relied upon. Treat equivalent forms such as "§1234," "Civil Code §1234," and "section 1234" as the same citation. Later entries in this passage may refer back to it in short form or omit it, provided the reader can still tell which authority governs. Do not repeat a full citation merely because the source entry contained it.',
            '5. Awkward adjacency: fix abrupt transitions, repeated lead-ins ("As noted above...", "The Davis-Stirling Act requires..."), and restated setup. Add brief connective phrasing where it genuinely helps the passage flow.',
            '6. Repeated phrasing: treat repeated legal phrases and near-synonyms as evidence of a shared concept, not as proof that each entry needs its own full explanation. Examples include notice methods, records access processes, approval standards, hearing procedures, voting thresholds, reserve study requirements, and disclosure frameworks. These examples are illustrative, not exhaustive.',
            '7. Sequencing: if a later entry assumes something the reader has already been told, trim that assumption rather than repeating it.',
            '',
            'WHAT TO PRESERVE',
            '1. Every substantive rule, obligation, deadline, dollar figure, percentage, and procedural step present anywhere in the passage must survive somewhere in your output. Consolidate freely; do not discard substance.',
            '2. Governing-document references (for example "CC&Rs Article 5, Section 5") identify this association\'s own documents. Preserve them wherever they carry meaning.',
            '3. Any template variable in braces, for example {assn_name}, must be reproduced exactly. Never rename, remove, or invent one.',
            '4. Markdown formatting, including lists, emphasis, and paragraph breaks.',
            '5. The independent purpose of each entry. You are smoothing a seam, not merging entries into one blob.',
            '',
            'CONSTRAINTS',
            '1. Do not invent statutes, citations, locators, facts, or requirements. Work only from the text provided.',
            '2. Do not provide legal advice or add editorial commentary about the law.',
            '3. Return an object ONLY for an entry you actually changed. Omit unchanged entries from the array entirely; anything you omit is kept exactly as written. If nothing needs changing, return an empty entries array.',
            '4. Never merge two entries into one object, and never invent an occurrence_index that was not given to you.',
            '5. Total output length across all entries should be at or below the total input length. Harmonization removes redundancy; it does not expand.',
            '6. Do not add headings, preamble, process narration, or explanation of your edits inside entry text.',
            '7. Each entry you return must be complete publication-ready prose. Never stop mid-sentence.',
            '8. The template engine cannot parse a {variableName} placeholder written inside the string arguments of a function call such as ifThen(...). If a function call already embeds a variable using string concatenation, for example " + dwelling_type + ", keep that exact concatenation style. Never convert it to a nested {dwelling_type} placeholder.',
            '',
            'STYLE',
            '1. Plain English, active voice, concise paragraphs, avoid bloat.',
            '2. Affable, encouraging, and credible; refer to the association as "ours" rather than "yours".',
            '3. Explain legal terms in lay language when needed.',
            '4. Prefer italics over bold for emphasis.',
            '5. Match the voice already present in the entries.',
            '',
            'RESPONSE FORMAT (STRICT JSON, NO MARKDOWN FENCES, NO EXTRA TEXT):',
            '{',
            '  "entries": [',
            '    {"occurrence_index": 1, "entry": "full rewritten text for this entry only"}',
            '  ],',
            '  "notes": "one sentence naming what was harmonized, or empty string"',
            '}',
            'Contract constraints: include only these top-level keys (entries, notes). entries must be an array, and may be empty. Escape every newline inside entry text as \\n. Use valid JSON with double quotes and no trailing commas. Do not return null for entry.',
            '',
            'VALID JSON EXAMPLE (ONE ENTRY OF THREE NEEDED CHANGING):',
            '{"entries":[{"occurrence_index":8,"entry":"Delinquent assessments also accrue interest at ten percent per year (CC&Rs Article IV, Section 4.11)."}],"notes":"Removed a restatement of the pre-lien notice requirement and a duplicate citation already given in the preceding entry."}',
            '',
            'VALID JSON EXAMPLE (NOTHING NEEDED CHANGING):',
            '{"entries":[],"notes":""}',
        ]);
    }

    private function buildUserPrompt(array $entries, string $jurisdictionKey): string
    {
        $lines = [];
        $lines[] = 'JURISDICTION: ' . ($jurisdictionKey !== '' ? $jurisdictionKey : 'unspecified');
        $lines[] = 'ENTRIES IN THIS PASSAGE: ' . count($entries) . ' (given in the order the reader meets them)';
        $lines[] = '';

        foreach ($entries as $position => $entry) {
            $lines[] = '---';
            $lines[] = 'ENTRY ' . ($position + 1)
                . ' | occurrence_index: ' . (int)$entry['occurrence_index']
                . ' | topic: ' . (string)$entry['topic_key'];
            $lines[] = '';
            $lines[] = (string)$entry['content'];
            $lines[] = '';
        }

        $lines[] = '---';
        $lines[] = 'Harmonize these entries. Return an object only for an entry you actually changed.';

        return implode("\n", $lines);
    }

    /**
     * @param array $entries Original entries, used to validate shape and detect truncation.
     */
    private function parseResponse(string $raw, array $entries): array
    {
        $text = trim($raw);
        $text = (string)preg_replace('/^```[a-zA-Z0-9_-]*\s*/', '', $text);
        $text = trim((string)preg_replace('/\s*```\s*$/', '', $text));

        $decoded = json_decode($text, true);
        if (!is_array($decoded)) {
            $candidate = $this->extractJsonObjectCandidate($text);
            if ($candidate !== '') {
                $decoded = json_decode($candidate, true);
                if (!is_array($decoded)) {
                    $decoded = json_decode($this->repairJson($candidate), true);
                }
            }
            if (!is_array($decoded)) {
                $decoded = json_decode($this->repairJson($text), true);
            }
        }

        if (!is_array($decoded) || !is_array($decoded['entries'] ?? null)) {
            return $this->failure('Invalid AI JSON response. Response began: ' . $this->rawExcerpt($raw));
        }

        $byIndex = [];
        foreach ($entries as $entry) {
            $byIndex[(int)$entry['occurrence_index']] = (string)$entry['content'];
        }

        $out = [];
        foreach ((array)$decoded['entries'] as $item) {
            if (!is_array($item)) {
                continue;
            }

            $index = (int)($item['occurrence_index'] ?? 0);
            if (!isset($byIndex[$index])) {
                return $this->failure('AI returned an unknown occurrence_index (' . $index . ').');
            }

            $entryText = trim((string)($item['entry'] ?? ''));
            if ($entryText === '') {
                return $this->failure('AI returned an empty entry for occurrence ' . $index . '.');
            }
            if (\HOAKit\AI\AbstractAiClient::looksTruncated($entryText)) {
                return $this->failure('AI returned truncated text for occurrence ' . $index . '.');
            }

            $missingVariables = $this->missingVariables($byIndex[$index], $entryText);
            if (!empty($missingVariables)) {
                return $this->failure(
                    'AI dropped template variable(s) for occurrence ' . $index . ': ' . implode(', ', $missingVariables) . '.'
                );
            }

            if ($this->hasNestedBraceVariable($entryText) && !$this->hasNestedBraceVariable($byIndex[$index])) {
                return $this->failure(
                    'AI introduced a {variable} placeholder nested inside another expression for occurrence '
                        . $index . ', which this template engine cannot evaluate.'
                );
            }

            // Omitted entries are unchanged by contract, so only real edits are carried forward.
            if ($entryText !== $byIndex[$index]) {
                $out[$index] = ['status' => 'modified', 'entry' => $entryText];
            }
        }

        return [
            'ok' => true,
            'error' => '',
            'entries' => $out,
            'notes' => trim((string)($decoded['notes'] ?? '')),
        ];
    }

    private function extractJsonObjectCandidate(string $text): string
    {
        $start = strpos($text, '{');
        $end = strrpos($text, '}');
        if ($start === false || $end === false || $end <= $start) {
            return '';
        }

        return trim(substr($text, $start, $end - $start + 1));
    }

    private function repairJson(string $text): string
    {
        $s = trim($text);
        if ($s === '') {
            return $s;
        }

        $s = (string)preg_replace('/^\xEF\xBB\xBF/', '', $s);
        $s = (string)preg_replace('/^json\s*/i', '', $s);
        $s = str_replace(
            ["\xE2\x80\x9C", "\xE2\x80\x9D", "\xE2\x80\x98", "\xE2\x80\x99"],
            ['"', '"', "'", "'"],
            $s
        );
        $s = (string)preg_replace('/,\s*([}\]])/', '$1', $s);

        return trim($s);
    }

    private function rawExcerpt(string $raw): string
    {
        $flat = trim((string)preg_replace('/\s+/', ' ', $raw));
        return $flat === '' ? '(empty)' : mb_substr($flat, 0, 220);
    }

    /**
     * Template variables are substituted downstream, so a dropped one leaves a
     * visible hole in the published document.
     *
     * @return array<int, string>
     */
    private function missingVariables(string $original, string $rewritten): array
    {
        if (!preg_match_all('/\{[a-zA-Z_][a-zA-Z0-9_]*\}/', $original, $matches)) {
            return [];
        }

        $missing = [];
        foreach (array_unique($matches[0]) as $variable) {
            if (!str_contains($rewritten, $variable)) {
                $missing[] = $variable;
            }
        }

        return $missing;
    }

    /**
     * The document's expression parser balances braces without regard to quoting, so a
     * {variableName} placeholder written inside the string arguments of an outer
     * {funcCall(...)} expression is swallowed as part of that outer expression instead of
     * being evaluated on its own, and is left in the published document verbatim.
     */
    private function hasNestedBraceVariable(string $text): bool
    {
        $depth = 0;
        $len = strlen($text);
        for ($i = 0; $i < $len; $i++) {
            $ch = $text[$i];
            if ($ch === '{') {
                if ($depth >= 1 && preg_match('/^\{[a-zA-Z_][a-zA-Z0-9_]*\}/', substr($text, $i))) {
                    return true;
                }
                $depth++;
            } elseif ($ch === '}') {
                $depth = max(0, $depth - 1);
            }
        }

        return false;
    }

    private function sharesTopicCategory(array $entries): bool
    {
        $category = null;
        foreach ($entries as $entry) {
            $topicKey = (string)($entry['topic_key'] ?? '');
            $current = str_contains($topicKey, '/') ? explode('/', $topicKey, 2)[0] : $topicKey;
            if ($category === null) {
                $category = $current;
                continue;
            }
            if ($current !== $category) {
                return false;
            }
        }

        return $category !== null;
    }

    /** Budget assumes the worst case where every entry in the window comes back rewritten. */
    private function modelName(): string
    {
        return trim((string)(getenv('AI_COMPOSITION_MODEL') ?: getenv('AI_LEGAL_MODEL') ?: ''));
    }

    private function makeClient(): ?\HOAKit\AI\AiClientInterface
    {
        if (!function_exists('makeConfiguredAiClient')) {
            return null;
        }

        $timeout = (int)($this->tuning['harmonize_timeout_secs'] ?? 90);
        $model = trim((string)(getenv('AI_COMPOSITION_MODEL') ?: getenv('AI_LEGAL_MODEL') ?: ''));

        try {
            return \makeConfiguredAiClient($model !== '' ? $model : null, $timeout);
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function failure(string $error): array
    {
        return ['ok' => false, 'error' => $error, 'entries' => [], 'notes' => ''];
    }
}
