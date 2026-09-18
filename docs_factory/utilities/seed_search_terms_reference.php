<?php

declare(strict_types=1);

/**
 * Drafts the read-only "Search Terms — Reference" list for adaptive topic topics.
 *
 * Why this exists:
 *   Discovery builds its query as jurisdiction + statutory framing + search terms.
 *   When a topic has no reference terms, the terms fall back to the topic key split
 *   apart plus words lifted from the description ("reserves | reserve | study |
 *   scope"), which carries no statutory phrasing at all. This fills that gap with
 *   drafted terms that track how the law is actually worded.
 *
 * What it will and will not touch:
 *   Writes ONLY search_terms_reference. The editable search_terms field is left
 *   alone by design — reference is the expert default, search_terms is the operator
 *   override, and resolution prefers the override when present.
 *
 * Topics are drafted one category at a time, with sibling subtopics shown together,
 * because the failure worth preventing is overlap: sibling subtopics given terms in
 * isolation drift onto each other's territory and the searches collide.
 *
 * Usage:
 *   Preview every topic that is missing terms (no writes, no cost surprises):
 *     php seed_search_terms_reference.php
 *
 *   Write them:
 *     php seed_search_terms_reference.php --apply
 *
 *   Scope to categories or topics; redo ones that already have terms:
 *     php seed_search_terms_reference.php --categories=election,enforcement --apply
 *     php seed_search_terms_reference.php --topics=reserves/study_requirement --apply
 *     php seed_search_terms_reference.php --overwrite --apply
 *
 * Costs real money: one model call per category drafted.
 */

require_once __DIR__ . '/legal_maint.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This utility runs from the command line only.\n");
}

const SEED_MIN_TERMS = 4;
const SEED_MAX_TERMS = 8;

$opt = ['apply' => false, 'overwrite' => false, 'categories' => [], 'topics' => [], 'model' => ''];

foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--apply') {
        $opt['apply'] = true;
    } elseif ($arg === '--overwrite') {
        $opt['overwrite'] = true;
    } elseif (str_starts_with($arg, '--categories=')) {
        $opt['categories'] = array_values(array_filter(array_map('trim', explode(',', substr($arg, 13)))));
    } elseif (str_starts_with($arg, '--topics=')) {
        $opt['topics'] = array_values(array_filter(array_map('trim', explode(',', substr($arg, 9)))));
    } elseif (str_starts_with($arg, '--model=')) {
        $opt['model'] = trim(substr($arg, 8));
    } else {
        fwrite(STDERR, "Unknown option: {$arg}\n");
        exit(2);
    }
}

/** Strips markdown fencing a model may wrap around its JSON. */
function seedDecodeJsonObject(string $text): ?array
{
    $text = trim($text);
    $text = (string)preg_replace('/^```(?:json)?\s*|\s*```$/m', '', $text);
    $start = strpos($text, '{');
    $end = strrpos($text, '}');
    if ($start === false || $end === false || $end <= $start) {
        return null;
    }
    $decoded = json_decode(substr($text, $start, $end - $start + 1), true);

    return is_array($decoded) ? $decoded : null;
}

/**
 * Keeps only well-formed term lists.
 *
 * A term list that is too short cannot describe a topic, and one long enough to
 * dilute the query is worse than none — both are rejected rather than trimmed, so a
 * bad draft is visible instead of silently degraded.
 */
function seedValidateTerms(mixed $raw): array
{
    if (!is_array($raw)) {
        return ['ok' => false, 'terms' => [], 'why' => 'not a list'];
    }

    $terms = [];
    foreach ($raw as $term) {
        $term = trim((string)$term);
        if ($term === '' || mb_strlen($term) > 70) continue;
        if (in_array(strtolower($term), array_map('strtolower', $terms), true)) continue;
        $terms[] = $term;
    }

    if (count($terms) < SEED_MIN_TERMS) {
        return ['ok' => false, 'terms' => $terms, 'why' => 'fewer than ' . SEED_MIN_TERMS . ' usable terms'];
    }
    if (count($terms) > SEED_MAX_TERMS) {
        return ['ok' => false, 'terms' => $terms, 'why' => 'more than ' . SEED_MAX_TERMS . ' terms'];
    }

    return ['ok' => true, 'terms' => $terms, 'why' => ''];
}

/**
 * Flags wording that duplicates the statutory framing.
 *
 * Framing is prepended to every query already, so repeating it inside the terms
 * spends the query budget twice on the same words. Reported, not auto-stripped:
 * a phrase like "association records" may legitimately need the word.
 */
function seedFramingWarnings(array $terms): array
{
    $framingWords = ['homeowners association', 'common interest', 'statute', 'hoa ', 'planned community'];
    $warnings = [];
    foreach ($terms as $term) {
        foreach ($framingWords as $word) {
            if (str_contains(strtolower($term) . ' ', $word)) {
                $warnings[] = $term;
                break;
            }
        }
    }

    return $warnings;
}

$catalog = loadAdaptiveTopicCatalog();
$allTopics = sourceDiscoveryTopicDefinitions([]);

$byCategory = [];
foreach ($allTopics as $topic) {
    $key = (string)$topic['topic_key'];
    $category = (string)(explode('/', $key)[0] ?? '');
    $existing = $catalog['topic_overrides'][$key]['search_terms_reference'] ?? null;
    $byCategory[$category][] = [
        'topic_key' => $key,
        'description' => (string)($topic['description'] ?? ''),
        'category_description' => (string)($topic['category_description'] ?? ''),
        'existing' => is_array($existing) ? $existing : [],
    ];
}
ksort($byCategory);

$targets = [];
foreach ($byCategory as $category => $topics) {
    if (!empty($opt['categories']) && !in_array($category, $opt['categories'], true)) continue;
    foreach ($topics as $topic) {
        if (!empty($opt['topics']) && !in_array($topic['topic_key'], $opt['topics'], true)) continue;
        if (!empty($topic['existing']) && !$opt['overwrite']) continue;
        $targets[$category][] = $topic['topic_key'];
    }
}

if (empty($targets)) {
    echo "Nothing to draft. Every selected topic already has reference terms (use --overwrite to redo them).\n";
    exit(0);
}

$totalTargets = array_sum(array_map('count', $targets));
echo "Drafting reference terms for {$totalTargets} topic(s) across " . count($targets) . " category/categories.\n";
echo $opt['apply'] ? "Mode: APPLY (the catalog will be written).\n\n" : "Mode: preview only — no changes will be saved. Re-run with --apply to write.\n\n";

global $ai_legal_model;
$model = $opt['model'] !== '' ? $opt['model'] : (string)$ai_legal_model;
$client = makeConfiguredAiClient($model, 180);
if (!$client->isConfigured()) {
    fwrite(STDERR, "AI client is not configured (missing API key or model).\n");
    exit(1);
}

$system = implode("\n", [
    'You draft search term lists used to find the governing statute for a homeowners association governance topic.',
    'The terms are joined into a web search query that already begins with the jurisdiction name and the body of law being searched.',
    'Therefore do NOT include the jurisdiction, the state, the country, the words "statute", "law", "homeowners association", "HOA", or "common interest community".',
    'Use the wording statutes themselves use, not colloquial or industry wording. Prefer phrases a drafter would put in the section text.',
    'Each subtopic must be distinguishable from its siblings: do not give two subtopics overlapping terms, because their searches would then collide.',
    'Give between ' . SEED_MIN_TERMS . ' and ' . SEED_MAX_TERMS . ' terms per subtopic. Each term is a short phrase, not a sentence.',
    'Return one compact JSON object only, no markdown fences and no commentary.',
    'The object maps each requested topic_key to an array of term strings. Include every requested topic_key and nothing else.',
]);

$applied = 0;
$skipped = 0;
$spendInput = 0;
$spendOutput = 0;
$actualModel = '';

foreach ($targets as $category => $topicKeys) {
    $siblings = [];
    foreach ($byCategory[$category] as $topic) {
        $siblings[] = [
            'topic_key' => $topic['topic_key'],
            'description' => $topic['description'],
            'requested' => in_array($topic['topic_key'], $topicKeys, true),
            // Sibling terms already in use are shown so drafts avoid colliding with them.
            'existing_terms' => $topic['existing'],
        ];
    }

    $user = json_encode([
        'category' => $category,
        'category_description' => (string)($byCategory[$category][0]['category_description'] ?? ''),
        'subtopics' => $siblings,
        'draft_terms_for' => array_values($topicKeys),
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    echo "[{$category}] drafting " . count($topicKeys) . " subtopic(s)...\n";

    $result = $client->createMessage([['role' => 'user', 'content' => $user]], $system, 2000);
    if (empty($result['ok'])) {
        fwrite(STDERR, "  request failed: " . (string)($result['error'] ?? 'unknown error') . "\n");
        $skipped += count($topicKeys);
        continue;
    }

    $actualModel = (string)($result['model'] ?? $model);
    $usage = $result['response']['usage'] ?? [];
    $spendInput += (int)($usage['input_tokens'] ?? 0);
    $spendOutput += (int)($usage['output_tokens'] ?? 0);

    $text = \HOAKit\AI\AbstractAiClient::extractTextFromResponse($result['response'] ?? null);
    $drafted = seedDecodeJsonObject($text);
    if ($drafted === null) {
        fwrite(STDERR, "  could not read a JSON object from the reply; skipping this category.\n");
        $skipped += count($topicKeys);
        continue;
    }

    foreach ($topicKeys as $topicKey) {
        $check = seedValidateTerms($drafted[$topicKey] ?? null);
        if (!$check['ok']) {
            fwrite(STDERR, "  {$topicKey}: rejected ({$check['why']})\n");
            $skipped++;
            continue;
        }

        printf("  %-40s %s\n", $topicKey, implode(' | ', $check['terms']));
        foreach (seedFramingWarnings($check['terms']) as $warned) {
            fwrite(STDERR, "     note: \"{$warned}\" repeats wording the query already carries.\n");
        }

        if ($opt['apply']) {
            if (!is_array($catalog['topic_overrides'] ?? null)) $catalog['topic_overrides'] = [];
            if (!is_array($catalog['topic_overrides'][$topicKey] ?? null)) $catalog['topic_overrides'][$topicKey] = [];
            $catalog['topic_overrides'][$topicKey]['search_terms_reference'] = $check['terms'];
        }
        $applied++;
    }
}

if ($opt['apply'] && $applied > 0) {
    if (!saveAdaptiveTopicCatalog($catalog)) {
        fwrite(STDERR, "\nFailed to write the catalog. Nothing was saved.\n");
        exit(1);
    }
    echo "\nWrote reference terms for {$applied} topic(s).\n";
} else {
    echo "\nPreview complete: {$applied} topic(s) would be written.\n";
}

if ($skipped > 0) {
    echo "Skipped {$skipped} topic(s); see the notes above.\n";
}
printf(
    "Model %s. Approximate cost %s (estimate, not a bill).\n",
    $actualModel !== '' ? $actualModel : $model,
    formatApproxSpend(estimateAiSpendUsd($spendInput, $spendOutput, 0, $actualModel !== '' ? $actualModel : $model))
);
