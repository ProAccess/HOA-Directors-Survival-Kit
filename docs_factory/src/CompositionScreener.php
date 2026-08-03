<?php

namespace HOAKit;

/**
 * CompositionScreener — Phase 2 of the composition tier.
 *
 * Groups adjacent contextTopic() occurrences into windows and scores each window
 * for overlap using three cheap signals: block similarity, near-duplicate
 * sentences, and repeated statute citations. No AI calls; this stage exists to
 * tune thresholds against real documents before any rewriting is considered.
 */
class CompositionScreener
{
    private const SHINGLE_SIZE = 5;
    private const CITATION_PATTERN = '/§+\s*[0-9][0-9.\-]*/u';

    private array $tuning;

    public function __construct(array $tuning)
    {
        $this->tuning = $tuning + [
            'adjacency_char_gap' => 1200,
            'window_max_entries' => 4,
            'window_max_chars' => 8000,
            'similarity_threshold' => 0.18,
            'sentence_dup_threshold' => 0.60,
            'flag_repeated_citations' => true,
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

            if ($fits && $this->areNeighbours($previous, $occurrence)) {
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

            $signals = [
                'block_similarity' => $maxJaccard >= (float)$this->tuning['similarity_threshold'],
                'duplicate_sentence' => $maxSentence >= (float)$this->tuning['sentence_dup_threshold'],
                'repeated_citation' => !empty($this->tuning['flag_repeated_citations']) && !empty($repeatedCitations),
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

        $md = "# Composition analysis\n\n";
        $md .= '- Generated at: ' . date('c') . "\n";
        $md .= '- Template: ' . (string)($prescan['template_id'] ?? '') . "\n";
        $md .= '- Jurisdiction: ' . (string)($prescan['jurisdiction_key'] ?? '') . "\n";
        $md .= '- Run: ' . (string)($prescan['run_id'] ?? '') . "\n\n";

        $md .= "## What this report is\n\n";
        $md .= "Context Entries are written to stand alone. When several land close together, ";
        $md .= "they can repeat a rule or cite the same statute twice. This report measures that. ";
        $md .= "Nothing has been rewritten.\n\n";

        $md .= "## Entries placed\n\n";
        $md .= '- Occurrences: ' . (int)($stats['occurrence_count'] ?? 0) . "\n";
        $md .= '- Distinct topics: ' . (int)($stats['distinct_topics'] ?? 0) . "\n";
        $md .= '- Repeated topics: ' . (int)($stats['repeated_topics'] ?? 0) . "\n";
        if (!empty($stats['entries_missing_from_store'])) {
            $md .= '- Entries missing from store: ' . (int)$stats['entries_missing_from_store'] . "\n";
        }
        $md .= "\n";

        $md .= "## Windows examined\n\n";
        $md .= '- Windows: ' . (int)($screening['window_count'] ?? 0) . "\n";
        $md .= '- Flagged: ' . (int)($screening['flagged_count'] ?? 0) . "\n\n";

        $windows = (array)($screening['windows'] ?? []);
        $flagged = array_values(array_filter($windows, static fn($w) => !empty($w['flagged'])));

        if (empty($flagged)) {
            $md .= "No windows exceeded the configured thresholds.\n\n";
        } else {
            $md .= "### Flagged windows\n\n";
            foreach ($flagged as $window) {
                $md .= '#### ' . (string)$window['window_id'] . ' — ' . implode(' + ', (array)$window['topic_keys']) . "\n\n";
                $heading = implode(' › ', (array)($window['heading_path'] ?? []));
                if ($heading !== '') {
                    $md .= '- Section: ' . $heading . "\n";
                }
                $md .= '- Occurrences: ' . implode(', ', (array)$window['occurrence_indexes']) . "\n";
                $md .= '- Block similarity: ' . (float)($window['scores']['max_jaccard'] ?? 0) . "\n";
                $md .= '- Sentence similarity: ' . (float)($window['scores']['max_sentence_similarity'] ?? 0) . "\n";
                if (!empty($window['repeated_citations'])) {
                    $md .= '- Repeated citations: ' . implode(', ', (array)$window['repeated_citations']) . "\n";
                }
                $reasons = array_keys(array_filter((array)($window['signals'] ?? [])));
                $md .= '- Triggered by: ' . (empty($reasons) ? 'n/a' : implode(', ', $reasons)) . "\n\n";

                foreach (array_slice((array)($window['duplicate_sentences'] ?? []), 0, 3) as $dup) {
                    $md .= '  - Near-duplicate (' . (float)$dup['score'] . "):\n";
                    $md .= '    - #' . (int)$dup['a'] . ': ' . $this->clip((string)$dup['a_text']) . "\n";
                    $md .= '    - #' . (int)$dup['b'] . ': ' . $this->clip((string)$dup['b_text']) . "\n";
                }
                $md .= "\n";
            }
        }

        $md .= "## Settings that produced this report\n\n";
        $md .= "Change one value in `docs_factory/config.php`, regenerate, and compare.\n\n";
        $md .= "| Setting | Value |\n|---|---|\n";
        foreach (['adjacency_char_gap', 'window_max_entries', 'window_max_chars', 'similarity_threshold', 'sentence_dup_threshold', 'flag_repeated_citations', 'thresholds_version'] as $key) {
            $value = $tuning[$key] ?? '';
            if (is_bool($value)) {
                $value = $value ? 'true' : 'false';
            }
            $md .= '| ' . $key . ' | ' . (string)$value . " |\n";
        }
        $md .= "\n";

        $md .= "## How to tune\n\n";
        $md .= "- Too many windows flagged: raise `similarity_threshold`, or lower `adjacency_char_gap`.\n";
        $md .= "- Real redundancy missed: lower `similarity_threshold`, or raise `adjacency_char_gap`.\n";
        $md .= "- Only exact repeats matter: raise `sentence_dup_threshold` toward 0.8.\n";
        $md .= "- Citation repeats are noisy for this jurisdiction: set `flag_repeated_citations` to false.\n";

        return $md;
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
    private function citations(string $text): array
    {
        if (!preg_match_all(self::CITATION_PATTERN, $text, $matches)) {
            return [];
        }
        $out = [];
        foreach ($matches[0] as $hit) {
            // Trailing sentence punctuation would otherwise split one citation into two.
            $clean = rtrim((string)preg_replace('/\s+/', '', $hit), '.-');
            if ($clean !== '' && $clean !== '§') {
                $out[$clean] = true;
            }
        }
        return array_keys($out);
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

    private function clip(string $text, int $max = 160): string
    {
        $flat = trim((string)preg_replace('/\s+/', ' ', $text));
        return strlen($flat) <= $max ? $flat : substr($flat, 0, $max - 1) . '…';
    }
}
