<?php

namespace HOAKit;

/**
 * CompositionScreener — Phase 2 of the composition tier.
 *
 * Groups adjacent adaptiveTopic() occurrences into windows and scores each window
 * for overlap using three cheap signals: block similarity, near-duplicate
 * sentences, and repeated statute citations. No AI calls; this stage exists to
 * tune thresholds against real documents before any rewriting is considered.
 */
class CompositionScreener
{
    private const SHINGLE_SIZE = 5;
    private const CITATION_PATTERN = '/(?:§+\s*|(?:civil\s+code\s+)?sections?\s+)[0-9][0-9.\-]*/iu';

    private array $tuning;

    public function __construct(array $tuning)
    {
        $this->tuning = $tuning + [
            'adjacency_char_gap' => 1200,
            'window_max_entries' => 4,
            'window_max_chars' => 8000,
            'similarity_threshold' => 0.12,
            'sentence_dup_threshold' => 0.60,
            'flag_repeated_citations' => true,
            'flag_repeated_phrases' => true,
            'flag_same_heading_proximity' => true,
            'same_heading_gap_chars' => 600,
            'thresholds_version' => 'thr-unversioned',
        ];
    }

    /**
     * Chains neighbouring occurrences into windows of two or more entries.
     */
    public function buildWindows(array $occurrences): array
    {
        $windows = [];
        $current = [];
        $currentChars = 0;

        foreach ($occurrences as $occurrence) {
            $chars = (int)($occurrence['content_char_length'] ?? 0);

            if (empty($current)) {
                $current = [$occurrence];
                $currentChars = $chars;
                continue;
            }

            $previous = $current[count($current) - 1];
            $fits = count($current) < (int)$this->tuning['window_max_entries']
                && ($currentChars + $chars) <= (int)$this->tuning['window_max_chars'];

            if ($fits && $this->canShareWindow($previous, $occurrence) && $this->areNeighbours($previous, $occurrence)) {
                $current[] = $occurrence;
                $currentChars += $chars;
                continue;
            }

            if (count($current) >= 2) {
                $windows[] = $current;
            }
            $current = [$occurrence];
            $currentChars = $chars;
        }

        if (count($current) >= 2) {
            $windows[] = $current;
        }

        $out = [];
        foreach ($windows as $i => $window) {
            $out[] = [
                'window_id' => 'w' . ($i + 1),
                'occurrence_indexes' => array_map(static fn($o) => (int)$o['occurrence_index'], $window),
                'topic_keys' => array_map(static fn($o) => (string)$o['topic_key'], $window),
                'heading_path' => $window[0]['heading_path'] ?? [],
                'entry_chars' => array_sum(array_map(static fn($o) => (int)($o['content_char_length'] ?? 0), $window)),
                'occurrences' => $window,
            ];
        }

        return $out;
    }

    /**
     * Scores every window and marks those exceeding any configured threshold.
     */
    public function screen(array $windows, array $store): array
    {
        $results = [];
        $flaggedCount = 0;

        foreach ($windows as $window) {
            $profiles = [];
            foreach ($window['occurrences'] as $occurrence) {
                $entryKey = (string)($occurrence['entry_key'] ?? $occurrence['content_hash']);
                $content = (string)($store[$entryKey]['content'] ?? '');
                $profiles[] = [
                    'occurrence_index' => (int)$occurrence['occurrence_index'],
                    'topic_key' => (string)$occurrence['topic_key'],
                    'shingles' => $this->shingles($this->normalize($content)),
                    'sentences' => $this->sentences($content),
                    'citations' => $this->citations($content),
                    'legal_phrases' => $this->legalPhrases($content),
                ];
            }

            $pairScores = [];
            $duplicateSentences = [];
            $maxJaccard = 0.0;
            $maxSentence = 0.0;

            $total = count($profiles);
            for ($i = 0; $i < $total; $i++) {
                for ($j = $i + 1; $j < $total; $j++) {
                    $jaccard = $this->jaccard($profiles[$i]['shingles'], $profiles[$j]['shingles']);
                    $maxJaccard = max($maxJaccard, $jaccard);
                    $pairScores[] = [
                        'a' => $profiles[$i]['occurrence_index'],
                        'b' => $profiles[$j]['occurrence_index'],
                        'jaccard' => round($jaccard, 4),
                    ];

                    foreach ($this->duplicateSentencePairs($profiles[$i], $profiles[$j]) as $pair) {
                        $maxSentence = max($maxSentence, (float)$pair['score']);
                        $duplicateSentences[] = $pair;
                    }
                }
            }

            $repeatedCitations = $this->repeatedCitations($profiles);
            $repeatedPhrases = $this->repeatedLegalPhrases($profiles);

            $signals = [
                'block_similarity' => $maxJaccard >= (float)$this->tuning['similarity_threshold'],
                'duplicate_sentence' => $maxSentence >= (float)$this->tuning['sentence_dup_threshold'],
                'repeated_citation' => !empty($this->tuning['flag_repeated_citations']) && !empty($repeatedCitations),
                'repeated_legal_phrase' => !empty($this->tuning['flag_repeated_phrases']) && !empty($repeatedPhrases),
                'same_heading_proximity' => !empty($this->tuning['flag_same_heading_proximity'])
                    && $this->sameHeadingProximity((array)$window['occurrences']),
            ];
            $flagged = in_array(true, $signals, true);
            if ($flagged) {
                $flaggedCount++;
            }

            $results[] = [
                'window_id' => $window['window_id'],
                'occurrence_indexes' => $window['occurrence_indexes'],
                'topic_keys' => $window['topic_keys'],
                'heading_path' => $window['heading_path'],
                'entry_chars' => $window['entry_chars'],
                'flagged' => $flagged,
                'signals' => $signals,
                'scores' => [
                    'max_jaccard' => round($maxJaccard, 4),
                    'max_sentence_similarity' => round($maxSentence, 4),
                ],
                'pair_scores' => $pairScores,
                'duplicate_sentences' => array_slice($duplicateSentences, 0, 10),
                'repeated_citations' => $repeatedCitations,
                'repeated_phrases' => array_slice($repeatedPhrases, 0, 15),
            ];
        }

        return [
            'schema_version' => 'screening-v1',
            'generated_at' => date('c'),
            'tuning' => $this->tuning,
            'window_count' => count($results),
            'flagged_count' => $flaggedCount,
            'windows' => $results,
        ];
    }

    /**
     * Renders the attorney/author-readable summary that accompanies the JSON artifacts.
     */
    public function renderReport(array $prescan, array $screening): string
    {
        $stats = (array)($prescan['stats'] ?? []);
        $tuning = (array)($screening['tuning'] ?? []);
        $harmonization = (array)($screening['harmonization'] ?? []);

        $md = "# Optimization report\n\n";
        $md .= '- Generated: ' . date('c') . "\n";
        $md .= '- Template: ' . (string)($prescan['template_id'] ?? '') . "\n";
        $md .= '- Jurisdiction: ' . (string)($prescan['jurisdiction_key'] ?? '') . "\n";
        $md .= '- Run: ' . (string)($prescan['run_id'] ?? '') . "\n\n";

        $md .= "## What this report tells you\n\n";
        $md .= "This document is assembled from many separate pieces of legal content, each written to stand on its own. ";
        $md .= "When two pieces land close together and say something similar, that reads as repetitive to the homeowner. ";
        $md .= "This report shows where that happened and, if AI optimization was turned on, what was done about it.\n\n";
        if (empty($harmonization)) {
            $md .= "This report does not include an AI optimization result.\n\n";
        } elseif (!empty($harmonization['deferred'])) {
            $md .= "AI optimization was deferred and had not run when this report was generated.\n\n";
        } elseif (!empty($harmonization['enabled'])) {
            if (!empty($harmonization['rewritten_entries'])) {
                $md .= "AI optimization rewrote some sections. Review the results and any groups left unchanged.\n\n";
            } elseif (!empty($harmonization['skipped_windows']) || !empty($harmonization['failed_windows'])) {
                $md .= "AI optimization did not rewrite any sections. See the groups left unchanged below for details.\n\n";
            } else {
                $md .= "AI optimization did not rewrite any sections.\n\n";
            }
        } else {
            $md .= "AI optimization did not run for this report, so this step did not rewrite any sections.\n\n";
        }

        $md .= "## Content placed in the document\n\n";
        $md .= '- Pieces of legal content inserted: ' . (int)($stats['occurrence_count'] ?? 0) . "\n";
        $md .= '- Different topics covered: ' . (int)($stats['distinct_topics'] ?? 0) . "\n";
        $md .= '- Topics that appear more than once: ' . (int)($stats['repeated_topics'] ?? 0) . "\n";
        if (!empty($stats['entries_missing_from_store'])) {
            $md .= '- Pieces that could not be found and were skipped: ' . (int)$stats['entries_missing_from_store'] . "\n";
        }
        $md .= "\n";

        $md .= "## Repetition check\n\n";
        $md .= "The system groups nearby pieces of content together and checks each group for repeated wording, repeated sentences, or repeated legal citations.\n\n";
        $md .= '- Groups checked: ' . (int)($screening['window_count'] ?? 0) . "\n";
        $md .= '- Groups found repetitive in the final text: ' . (int)($screening['flagged_count'] ?? 0) . "\n\n";

        $windows = (array)($screening['windows'] ?? []);
        $flagged = array_values(array_filter($windows, static fn($w) => !empty($w['flagged'])));

        if (!empty($harmonization)) {
            $md .= "## AI optimization\n\n";
            $md .= '- Turned on for this run: ' . (!empty($harmonization['enabled']) ? 'yes' : 'no') . "\n";
            $md .= '- AI optimization requested: ' . (!empty($harmonization['ai_enhance_enabled']) ? 'yes' : 'no') . "\n";
            $md .= '- Test-only setting active: ' . (!empty($harmonization['dry_run']) ? 'yes' : 'no') . "\n";
            if (isset($harmonization['pre_flagged_count']) || isset($harmonization['post_flagged_count'])) {
                $md .= '- Repetitive groups before → after optimization: '
                    . (int)($harmonization['pre_flagged_count'] ?? 0)
                    . ' → '
                    . (int)($harmonization['post_flagged_count'] ?? 0)
                    . "\n";
            }
            $md .= "\n";
            $md .= "When enabled, AI optimization may rewrite selected groups. Some groups may be left unchanged or excluded by configured limits.\n\n";

            $md .= '- Repetitive groups selected for optimization: ' . (int)($harmonization['windows_examined'] ?? 0) . "\n";
            $md .= '- Groups with successful AI results (including unchanged): ' . (int)($harmonization['harmonized_windows'] ?? 0) . "\n";
            $md .= '- Groups where optimization failed: ' . (int)($harmonization['failed_windows'] ?? 0) . "\n";
            $md .= '- Individual sections rewritten: ' . (int)($harmonization['rewritten_entries'] ?? 0) . "\n";

            $rewriteDetails = is_array($harmonization['rewritten_entry_details'] ?? null)
                ? $harmonization['rewritten_entry_details']
                : [];
            $totalBeforeChars = 0;
            $totalAfterChars = 0;
            foreach ($rewriteDetails as $rewrite) {
                $totalBeforeChars += strlen((string)($rewrite['before_text'] ?? ''));
                $totalAfterChars += strlen((string)($rewrite['after_text'] ?? ''));
            }
            if ($totalBeforeChars > 0) {
                $reductionPct = round((1 - ($totalAfterChars / $totalBeforeChars)) * 100, 1);
                $md .= '- How much shorter the rewritten sections are: ' . ($reductionPct >= 0 ? $reductionPct . '% shorter' : abs($reductionPct) . '% longer')
                    . ' (' . $totalBeforeChars . ' characters before, ' . $totalAfterChars . ' after)' . "\n";
            }
            $md .= "\n";

            $skipped = is_array($harmonization['skipped_windows'] ?? null) ? $harmonization['skipped_windows'] : [];
            if (!empty($skipped)) {
                $md .= "### Groups left unchanged\n\n";
                foreach ($skipped as $skip) {
                    $md .= '- ' . (string)($skip['window_id'] ?? '') . ': ' . (string)($skip['reason'] ?? '') . "\n";
                }
                $md .= "\n";
            }

            $notes = is_array($harmonization['window_notes'] ?? null) ? $harmonization['window_notes'] : [];
            if (!empty($notes)) {
                $md .= "### What changed\n\n";
                foreach ($notes as $note) {
                    $triggers = is_array($note['triggers'] ?? null) ? $note['triggers'] : [];
                    $md .= '- ' . (string)($note['window_id'] ?? '');
                    if (!empty($triggers)) {
                        $md .= ' (found because: ' . implode(', ', array_map([$this, 'describeSignal'], $triggers)) . ')';
                    }
                    $md .= ': ' . (string)($note['notes'] ?? '') . "\n";
                }
                $md .= "\n";
            }

            $rewrites = is_array($harmonization['rewritten_entry_details'] ?? null)
                ? $harmonization['rewritten_entry_details']
                : [];
            if (!empty($rewrites)) {
                $md .= "### Sections that were rewritten\n\n";
                foreach ($rewrites as $rewrite) {
                    $beforeChars = strlen((string)($rewrite['before_text'] ?? ''));
                    $afterChars = strlen((string)($rewrite['after_text'] ?? ''));
                    $entryPct = $beforeChars > 0 ? round((1 - ($afterChars / $beforeChars)) * 100, 1) : 0.0;

                    $md .= '- Topic "' . (string)($rewrite['topic_key'] ?? '') . '"';
                    if ($beforeChars > 0) {
                        $md .= ' — ' . ($entryPct >= 0 ? $entryPct . '% shorter' : abs($entryPct) . '% longer')
                            . ' (' . $beforeChars . ' → ' . $afterChars . ' characters)';
                    }
                    // Technical identifiers, kept for correlating with the JSON artifacts and diagnosing retries/splits.
                    $md .= ' _(group ' . (string)($rewrite['window_id'] ?? '') . ', occurrence #' . (int)($rewrite['occurrence_index'] ?? 0)
                        . ', entry `' . (string)($rewrite['entry_key'] ?? '') . '`, method `' . (string)($rewrite['strategy'] ?? '') . '`)_';
                    $md .= "\n";
                }
                $md .= "\n";
            }
        }

        if (empty($flagged)) {
            $md .= "No repetitive groups were flagged in the material checked.\n\n";
        } else {
            $md .= "### Repetitive sections found\n\n";
            foreach ($flagged as $window) {
                $md .= '#### ' . implode(' + ', (array)$window['topic_keys']) . ' _(group ' . (string)($window['window_id'] ?? '') . ')_' . "\n\n";
                $heading = implode(' › ', (array)($window['heading_path'] ?? []));
                if ($heading !== '') {
                    $md .= '- Found under this heading: ' . $heading . "\n";
                }
                $md .= '- Occurrence numbers involved: ' . implode(', ', (array)($window['occurrence_indexes'] ?? [])) . "\n";
                $md .= '- Wording overlap score: ' . (float)($window['scores']['max_jaccard'] ?? 0) . ' (0 = no overlap, 1 = identical wording)' . "\n";
                $md .= '- Duplicate sentence score: ' . (float)($window['scores']['max_sentence_similarity'] ?? 0) . ' (0 = no repeated sentences, 1 = an identical sentence appears twice)' . "\n";
                if (!empty($window['repeated_citations'])) {
                    $md .= '- Same legal citation cited more than once: ' . implode(', ', (array)$window['repeated_citations']) . "\n";
                }
                if (!empty($window['repeated_phrases'])) {
                    $md .= '- Repeated legal phrases: ' . implode(', ', array_slice((array)$window['repeated_phrases'], 0, 10)) . "\n";
                }
                $reasons = array_keys(array_filter((array)($window['signals'] ?? [])));
                $md .= '- Why this was flagged: ' . (empty($reasons) ? 'n/a' : implode(', ', array_map([$this, 'describeSignal'], $reasons))) . "\n\n";

                foreach (array_slice((array)($window['duplicate_sentences'] ?? []), 0, 3) as $dup) {
                    $md .= '  - Near-identical sentences (similarity ' . (float)$dup['score'] . "):\n";
                    $md .= '    - ' . $this->clip((string)$dup['a_text']) . "\n";
                    $md .= '    - ' . $this->clip((string)$dup['b_text']) . "\n";
                }
                $md .= "\n";
            }
        }

        $md .= "## Advanced settings (for developers)\n\n";
        $md .= "The numbers below control how sensitive the repetition check is. Change one value in `docs_factory/config.php`, regenerate, and compare.\n\n";
        $md .= "| Setting | Value |\n|---|---|\n";
        foreach (['adjacency_char_gap', 'window_max_entries', 'window_max_chars', 'similarity_threshold', 'sentence_dup_threshold', 'flag_repeated_citations', 'flag_repeated_phrases', 'flag_same_heading_proximity', 'same_heading_gap_chars', 'harmonize_timeout_secs', 'harmonize_max_windows', 'thresholds_version'] as $key) {
            $value = $tuning[$key] ?? '';
            if (is_bool($value)) {
                $value = $value ? 'true' : 'false';
            }
            $md .= '| ' . $key . ' | ' . (string)$value . " |\n";
        }
        $md .= "\n";

        $md .= "## How to tune\n\n";
        $md .= "- Too many groups flagged as repetitive: raise `similarity_threshold`, or lower `adjacency_char_gap`.\n";
        $md .= "- Real repetition being missed: lower `similarity_threshold`, or raise `adjacency_char_gap`.\n";
        $md .= "- Only exact repeats should count: raise `sentence_dup_threshold` toward 0.8.\n";
        $md .= "- Citation repeats are noisy for this jurisdiction: set `flag_repeated_citations` to false.\n";
        $md .= "- Repeated legal phrases are noisy for this jurisdiction: set `flag_repeated_phrases` to false.\n";
        $md .= "- AI optimization takes too long: lower `harmonize_max_windows` or `harmonize_timeout_secs`.\n";
        $md .= "- Awkward seams between sections are being missed: raise `same_heading_gap_chars`.\n";
        $md .= "- Sections under one heading are being combined when they read fine apart: lower `same_heading_gap_chars`, or set `flag_same_heading_proximity` to false.\n";

        return $md;
    }

    /** Plain-language label for an internal screening signal key. */
    private function describeSignal(string $signal): string
    {
        $labels = [
            'block_similarity' => 'similar wording nearby',
            'duplicate_sentence' => 'a duplicate sentence',
            'repeated_citation' => 'the same legal citation repeated',
            'repeated_legal_phrase' => 'the same legal phrase repeated',
            'same_heading_proximity' => 'sitting close together under the same heading',
        ];

        return $labels[$signal] ?? $signal;
    }


    /** Awkward seams are not lexical, so proximity under a shared heading is flagged on its own. */
    private function sameHeadingProximity(array $occurrences): bool
    {
        $gapLimit = (int)$this->tuning['same_heading_gap_chars'];

        $count = count($occurrences);
        for ($i = 1; $i < $count; $i++) {
            $previousPath = (array)($occurrences[$i - 1]['heading_path'] ?? []);
            $currentPath = (array)($occurrences[$i]['heading_path'] ?? []);
            if (empty($currentPath) || $previousPath !== $currentPath) {
                continue;
            }

            $gap = $occurrences[$i]['gap_before_chars'] ?? null;
            if (is_int($gap) && $gap <= $gapLimit) {
                return true;
            }
        }

        return false;
    }

    private function canShareWindow(array $previous, array $next): bool
    {
        if (empty($this->tuning['harmonize_same_category_only'])) {
            return true;
        }

        $previousCategory = $this->topicCategory((string)($previous['topic_key'] ?? ''));
        $nextCategory = $this->topicCategory((string)($next['topic_key'] ?? ''));
        return $previousCategory !== '' && $previousCategory === $nextCategory;
    }

    private function topicCategory(string $topicKey): string
    {
        $parts = explode('/', $topicKey, 2);
        return strtolower(trim((string)($parts[0] ?? '')));
    }

    private function areNeighbours(array $previous, array $next): bool
    {
        $gap = $next['gap_before_chars'];
        if (is_int($gap) && $gap <= (int)$this->tuning['adjacency_char_gap']) {
            return true;
        }

        $a = (array)($previous['heading_path'] ?? []);
        $b = (array)($next['heading_path'] ?? []);
        return !empty($a) && $a === $b;
    }

    private function normalize(string $text): string
    {
        $out = strtolower($text);
        $out = (string)preg_replace('/```.*?```/s', ' ', $out);
        $out = (string)preg_replace('/!?\[([^\]]*)\]\([^)]*\)/', '$1', $out);
        $out = (string)preg_replace(self::CITATION_PATTERN, ' ', $out);
        $out = (string)preg_replace('/[^a-z0-9\s]/', ' ', $out);
        return trim((string)preg_replace('/\s+/', ' ', $out));
    }

    /** @return array<string, true> */
    private function shingles(string $normalized): array
    {
        $words = $normalized === '' ? [] : explode(' ', $normalized);
        $count = count($words);
        if ($count < self::SHINGLE_SIZE) {
            return $count > 0 ? [implode(' ', $words) => true] : [];
        }

        $shingles = [];
        for ($i = 0; $i + self::SHINGLE_SIZE <= $count; $i++) {
            $shingles[implode(' ', array_slice($words, $i, self::SHINGLE_SIZE))] = true;
        }
        return $shingles;
    }

    private function jaccard(array $a, array $b): float
    {
        if (empty($a) || empty($b)) {
            return 0.0;
        }
        $intersection = count(array_intersect_key($a, $b));
        $union = count($a) + count($b) - $intersection;
        return $union > 0 ? $intersection / $union : 0.0;
    }

    /** @return array<int, string> */
    private function sentences(string $text): array
    {
        $flat = (string)preg_replace('/\s+/', ' ', strip_tags($text));
        $parts = preg_split('/(?<=[.!?])\s+/', $flat) ?: [];

        $out = [];
        foreach ($parts as $part) {
            $clean = trim($part);
            if (str_word_count($clean) >= 6) {
                $out[] = $clean;
            }
        }
        return $out;
    }

    private function duplicateSentencePairs(array $left, array $right): array
    {
        $threshold = (float)$this->tuning['sentence_dup_threshold'];
        $pairs = [];

        foreach ($left['sentences'] as $a) {
            $tokensA = $this->tokenSet($a);
            foreach ($right['sentences'] as $b) {
                $score = $this->jaccard($tokensA, $this->tokenSet($b));
                if ($score >= $threshold) {
                    $pairs[] = [
                        'a' => $left['occurrence_index'],
                        'b' => $right['occurrence_index'],
                        'score' => round($score, 4),
                        'a_text' => $a,
                        'b_text' => $b,
                    ];
                }
            }
        }

        return $pairs;
    }

    /** @return array<string, true> */
    private function tokenSet(string $sentence): array
    {
        $normalized = $this->normalize($sentence);
        if ($normalized === '') {
            return [];
        }
        $tokens = [];
        foreach (explode(' ', $normalized) as $word) {
            if (strlen($word) > 2) {
                $tokens[$word] = true;
            }
        }
        return $tokens;
    }

    /** @return array<int, string> */
    private function legalPhrases(string $text): array
    {
        $words = $this->normalizedWords($text);
        if (count($words) < 2) {
            return [];
        }

        $phrases = [];
        $count = count($words);
        for ($size = 2; $size <= 5; $size++) {
            for ($i = 0; $i + $size <= $count; $i++) {
                $candidate = $this->trimPhraseWords(array_slice($words, $i, $size));
                if (!$this->isUsefulLegalPhrase($candidate)) {
                    continue;
                }
                $phrases[implode(' ', $candidate)] = true;
            }
        }

        $out = array_keys($phrases);
        sort($out, SORT_STRING);
        return $out;
    }

    /** @return array<int, string> */
    private function normalizedWords(string $text): array
    {
        $normalized = $this->normalize($text);
        if ($normalized === '') {
            return [];
        }

        return array_values(array_filter(explode(' ', $normalized), static fn($word) => $word !== ''));
    }

    /** @param array<int, string> $words @return array<int, string> */
    private function trimPhraseWords(array $words): array
    {
        while (!empty($words) && $this->isPhraseStopword((string)$words[0])) {
            array_shift($words);
        }
        while (!empty($words) && $this->isPhraseStopword((string)$words[count($words) - 1])) {
            array_pop($words);
        }
        return array_values($words);
    }

    /** @param array<int, string> $words */
    private function isUsefulLegalPhrase(array $words): bool
    {
        if (count($words) < 2) {
            return false;
        }

        $significant = 0;
        $hasConceptWord = false;
        foreach ($words as $word) {
            if ($this->isPhraseConnectorStopword($word)) {
                return false;
            }
            if (!$this->isPhraseStopword($word) && strlen($word) > 2) {
                $significant++;
            }
            if ($this->isLegalConceptWord($word)) {
                $hasConceptWord = true;
            }
        }

        return $significant >= 2 && $hasConceptWord;
    }

    private function isPhraseStopword(string $word): bool
    {
        static $stopwords = null;
        if ($stopwords === null) {
            $stopwords = array_fill_keys([
                'a',
                'after',
                'an',
                'and',
                'are',
                'as',
                'at',
                'be',
                'been',
                'before',
                'by',
                'each',
                'every',
                'for',
                'from',
                'has',
                'have',
                'if',
                'in',
                'into',
                'is',
                'it',
                'its',
                'of',
                'on',
                'or',
                'our',
                'should',
                'that',
                'the',
                'their',
                'them',
                'these',
                'this',
                'to',
                'under',
                'using',
                'when',
                'where',
                'which',
                'who',
                'with',
                'within',
            ], true);
        }

        return isset($stopwords[$word]);
    }

    private function isPhraseConnectorStopword(string $word): bool
    {
        static $connectors = null;
        if ($connectors === null) {
            $connectors = array_fill_keys([
                'and',
                'are',
                'be',
                'been',
                'each',
                'has',
                'have',
                'is',
                'or',
                'that',
                'these',
                'this',
                'was',
                'were',
                'which',
            ], true);
        }

        return isset($connectors[$word]);
    }

    private function isLegalConceptWord(string $word): bool
    {
        static $conceptWords = null;
        if ($conceptWords === null) {
            $conceptWords = array_fill_keys([
                'access',
                'approval',
                'approve',
                'assessment',
                'assessments',
                'ballot',
                'ballots',
                'board',
                'budget',
                'candidate',
                'candidates',
                'collection',
                'deadline',
                'decision',
                'deliver',
                'delivered',
                'delivery',
                'director',
                'directors',
                'disclosure',
                'disclosures',
                'document',
                'documents',
                'duty',
                'election',
                'elections',
                'enforcement',
                'fine',
                'fines',
                'hearing',
                'inspection',
                'inspector',
                'lien',
                'meeting',
                'meetings',
                'member',
                'members',
                'method',
                'minutes',
                'notice',
                'notices',
                'participation',
                'policy',
                'preference',
                'preferences',
                'procedure',
                'procedures',
                'quorum',
                'record',
                'recordkeeping',
                'records',
                'request',
                'requirement',
                'requirements',
                'reserve',
                'reserves',
                'review',
                'right',
                'rights',
                'rule',
                'rules',
                'secret',
                'standard',
                'standards',
                'statutory',
                'timeline',
                'vote',
                'votes',
                'voting',
            ], true);
        }

        return isset($conceptWords[$word]);
    }

    /** @return array<int, string> */
    private function citations(string $text): array
    {
        if (!preg_match_all(self::CITATION_PATTERN, $text, $matches)) {
            return [];
        }
        $out = [];
        foreach ($matches[0] as $hit) {
            $clean = self::canonicalCitation($hit);
            if ($clean !== '' && $clean !== '§') {
                $out[$clean] = true;
            }
        }
        return array_keys($out);
    }

    /**
     * Legal drafting writes a range as "§§5900" and a single section as "§5900".
     * Both point at the same authority for redundancy purposes, so they are counted
     * as one citation. Only this in-memory comparison is affected; entry text is
     * never modified.
     */
    public static function canonicalCitation(string $citation): string
    {
        // Trailing sentence punctuation and equivalent prose prefixes would otherwise
        // split one citation into multiple redundancy buckets.
        $clean = strtolower(trim((string)preg_replace('/\s+/', ' ', $citation)));
        $clean = rtrim($clean, '.-');
        $clean = (string)preg_replace('/^(?:civil code\s+)?sections?\s+/i', '§', $clean);
        $clean = (string)preg_replace('/^\x{00A7}+\s*/u', '§', $clean);
        return (string)preg_replace('/\s+/', '', $clean);
    }

    /** @return array<int, string> */
    private function repeatedCitations(array $profiles): array
    {
        $counts = [];
        foreach ($profiles as $profile) {
            foreach ($profile['citations'] as $citation) {
                $counts[$citation] = ($counts[$citation] ?? 0) + 1;
            }
        }

        $repeated = array_keys(array_filter($counts, static fn($n) => $n >= 2));
        sort($repeated, SORT_STRING);
        return $repeated;
    }

    /** @return array<int, string> */
    private function repeatedLegalPhrases(array $profiles): array
    {
        $counts = [];
        foreach ($profiles as $profile) {
            foreach (array_unique((array)($profile['legal_phrases'] ?? [])) as $phrase) {
                $counts[$phrase] = ($counts[$phrase] ?? 0) + 1;
            }
        }

        $repeated = array_keys(array_filter($counts, static fn($n) => $n >= 2));
        usort($repeated, static function ($a, $b) use ($counts) {
            $byCount = $counts[$b] <=> $counts[$a];
            return $byCount !== 0 ? $byCount : strcmp((string)$a, (string)$b);
        });
        return $repeated;
    }

    private function clip(string $text, int $max = 160): string
    {
        $flat = trim((string)preg_replace('/\s+/', ' ', $text));
        return strlen($flat) <= $max ? $flat : substr($flat, 0, $max - 1) . '…';
    }
}
