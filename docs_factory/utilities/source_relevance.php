<?php

/**
 * Topic-relevance scoring for discovered sources.
 *
 * Verification proves a cited section is DISPLAYED on a page. It never proves the
 * section is ABOUT the topic it was admitted for, which is how Cal. Civ. Code § 4775
 * (maintenance of common areas) was admitted for fiduciary/due_diligence and NRS
 * 116.3108 (units' owners meetings) for a board-meeting notice topic. Both passed
 * verification because both were genuinely on the retrieved page.
 *
 * This scores the section-anchored excerpt against every topic's vocabulary and
 * reports which topic it actually looks like. The verdict is comparative rather than
 * an absolute threshold: a statute is "wrong for this topic" only relative to a topic
 * it fits better, and a fixed cutoff would need retuning for every new topic.
 */

require_once __DIR__ . '/legal_maint.php';

/**
 * Vocabulary that characterises a topic, as phrase => weight.
 *
 * Curated search terms carry the statutory language of the topic; the description and
 * subtopic label carry the distinguishing words the terms often omit (the curated
 * meetings/notice_requirement terms describe notice mechanics but never say "board",
 * which is the only thing separating the board-meeting statute from the owners' one).
 */
function topicRelevanceVocabulary(array $topic): array
{
    $topicKey = (string)($topic['topic_key'] ?? '');
    $description = (string)($topic['description'] ?? '');

    $vocab = [];

    foreach (sourceDiscoverySearchTerms($topicKey, $description) as $term) {
        $term = strtolower(trim((string)$term));
        if ($term === '') continue;
        // Multi-word statutory phrases are far more diagnostic than loose words.
        $wordCount = count(preg_split('/\s+/', $term) ?: []);
        $vocab[$term] = max($vocab[$term] ?? 0, $wordCount >= 3 ? 3.0 : ($wordCount === 2 ? 2.0 : 1.0));
    }

    [$category, $subtopic] = array_pad(explode('/', $topicKey, 2), 2, '');
    foreach ([$description, str_replace('_', ' ', (string)$subtopic), str_replace('_', ' ', (string)$category)] as $phrase) {
        foreach (sourceRelevanceTokens((string)$phrase) as $word) {
            $vocab[$word] = max($vocab[$word] ?? 0, 1.0);
        }
    }

    return $vocab;
}

/** Content words of a phrase, lowercased, with legal/HOA filler removed. */
function sourceRelevanceTokens(string $text): array
{
    $text = strtolower($text);
    $text = preg_replace('/[^a-z0-9\s]/', ' ', $text) ?? '';
    $words = preg_split('/\s+/', trim($text)) ?: [];

    // Words that appear across most HOA statutes carry no discriminating signal.
    static $stop = [
        'the' => 1,
        'and' => 1,
        'or' => 1,
        'of' => 1,
        'for' => 1,
        'to' => 1,
        'in' => 1,
        'a' => 1,
        'an' => 1,
        'is' => 1,
        'are' => 1,
        'be' => 1,
        'by' => 1,
        'on' => 1,
        'at' => 1,
        'as' => 1,
        'its' => 1,
        'their' => 1,
        'any' => 1,
        'all' => 1,
        'may' => 1,
        'must' => 1,
        'shall' => 1,
        'with' => 1,
        'that' => 1,
        'this' => 1,
        'which' => 1,
        'such' => 1,
        'from' => 1,
        'not' => 1,
        'association' => 1,
        'hoa' => 1,
        'homeowners' => 1,
        'community' => 1,
        'common' => 1,
        'interest' => 1,
        'unit' => 1,
        'units' => 1,
        'owner' => 1,
        'owners' => 1,
        'statute' => 1,
        'section' => 1,
        'law' => 1,
        'code' => 1,
        'act' => 1,
        'requirements' => 1,
        'requirement' => 1,
    ];

    $out = [];
    foreach ($words as $w) {
        if (strlen($w) < 4) continue;
        if (isset($stop[$w])) continue;
        $out[$w] = true;
    }

    return array_keys($out);
}

/**
 * Down-weights vocabulary shared by many topics.
 *
 * Without this, "meeting" and "notice" dominate every meetings/* comparison and the
 * five meetings subtopics become indistinguishable from one another.
 */
function sourceRelevanceIdf(array $topics): array
{
    $documentFrequency = [];
    foreach ($topics as $topic) {
        foreach (array_keys(topicRelevanceVocabulary($topic)) as $phrase) {
            $documentFrequency[$phrase] = (int)($documentFrequency[$phrase] ?? 0) + 1;
        }
    }

    $total = max(1, count($topics));
    $idf = [];
    foreach ($documentFrequency as $phrase => $freq) {
        $idf[$phrase] = log(($total + 1) / ($freq + 1)) + 0.25;
    }

    return $idf;
}

/**
 * Scores one excerpt against every topic and names the best-fitting one.
 *
 * Returns requested_score, best_topic, best_score, ranked topics and the phrases that
 * matched, so a reviewer can see WHY a source was flagged rather than just a number.
 */
function scoreExcerptRelevance(string $excerpt, string $requestedTopicKey, array $topics, ?array $idf = null): array
{
    $idf = $idf ?? sourceRelevanceIdf($topics);
    $haystack = ' ' . preg_replace('/\s+/', ' ', strtolower(preg_replace('/[^a-z0-9\s]/i', ' ', $excerpt) ?? '')) . ' ';

    $scores = [];
    $matches = [];
    foreach ($topics as $topic) {
        $key = (string)($topic['topic_key'] ?? '');
        $score = 0.0;
        $hit = [];
        foreach (topicRelevanceVocabulary($topic) as $phrase => $weight) {
            $needle = preg_replace('/\s+/', ' ', preg_replace('/[^a-z0-9\s]/', ' ', $phrase) ?? '');
            if ($needle === '' || strpos($haystack, ' ' . $needle . ' ') === false) continue;
            $score += $weight * ($idf[$phrase] ?? 1.0);
            $hit[] = $phrase;
        }
        // Longer vocabularies would otherwise win on volume alone.
        $scores[$key] = $score / sqrt(max(1, count(topicRelevanceVocabulary($topic))));
        $matches[$key] = $hit;
    }

    arsort($scores);
    $bestTopic = (string)array_key_first($scores);
    $requested = (float)($scores[$requestedTopicKey] ?? 0.0);
    $best = (float)($scores[$bestTopic] ?? 0.0);

    $rank = array_search($requestedTopicKey, array_keys($scores), true);

    return [
        'requested_topic' => $requestedTopicKey,
        'requested_score' => round($requested, 4),
        'requested_rank' => $rank === false ? -1 : ((int)$rank + 1),
        'best_topic' => $bestTopic,
        'best_score' => round($best, 4),
        'ratio' => $best > 0 ? round($requested / $best, 3) : 0.0,
        'matched_phrases' => $matches[$requestedTopicKey] ?? [],
        'best_matched_phrases' => $matches[$bestTopic] ?? [],
        'top5' => array_slice(array_map(static fn($k, $v) => ['topic' => $k, 'score' => round($v, 4)], array_keys($scores), $scores), 0, 5),
    ];
}
