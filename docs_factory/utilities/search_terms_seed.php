<?php

declare(strict_types=1);

/**
 * Drafting of the curated "search terms reference" list for an adaptive topic.
 *
 * Shared by the batch CLI (seed_search_terms_reference.php) and by topic creation, which
 * calls it so a newly added topic is not left searching on its own filing label. A topic
 * with no reference terms falls back to the topic key split apart plus words lifted from
 * its description, which carries no statutory phrasing at all - measured against Utah's
 * condominium act, that fallback finds nothing.
 *
 * Kept out of both callers so the drafting rules exist once: the term limits, the
 * anti-collision instruction, and the validation that rejects a bad draft rather than
 * storing it are all decisions that must not differ between the two entry points.
 */

require_once __DIR__ . '/legal_maint.php';

// SEED_MIN_TERMS / SEED_MAX_TERMS are defined in config.php alongside
// SOURCE_SEARCH_TERM_BUDGET, which caps how many terms reach the query. These fallbacks
// only apply when this file is loaded without it.
if (!defined('SEED_MIN_TERMS')) {
    define('SEED_MIN_TERMS', 4);
}
if (!defined('SEED_MAX_TERMS')) {
    define('SEED_MAX_TERMS', 12);
}

/** Reads the model's reply as a JSON object, tolerating fences or surrounding prose. */
function seedDecodeJsonObject(string $text): ?array
{
    $text = trim($text);
    if ($text === '') return null;

    $text = preg_replace('/^```(?:json)?\s*|\s*```$/m', '', $text) ?? $text;
    $decoded = json_decode($text, true);
    if (is_array($decoded)) return $decoded;

    $start = strpos($text, '{');
    $end = strrpos($text, '}');
    if ($start === false || $end === false || $end <= $start) return null;

    $decoded = json_decode(substr($text, $start, $end - $start + 1), true);
    return is_array($decoded) ? $decoded : null;
}

/**
 * Accepts a draft only if it is usable, so a bad draft is visible instead of silently
 * degrading every future search for the topic.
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
 * Framing is prepended to every query already, so repeating it inside the terms spends the
 * query budget twice on the same words. Reported, not auto-stripped: a phrase like
 * "association records" may legitimately need the word.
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

function seedSearchTermsSystemPrompt(): string
{
    return implode("\n", [
        'You draft search term lists used to find the governing statute for a homeowners association governance topic.',
        'The terms are joined into a web search query that already begins with the jurisdiction name and the body of law being searched.',
        'Therefore do NOT include the jurisdiction, the state, the country, the words "statute", "law", "homeowners association", "HOA", or "common interest community".',
        'Use the wording statutes themselves use, not colloquial or industry wording. Prefer phrases a drafter would put in the section text.',
        'Include the plain name of the concept as well as distinctive phrases: a list that describes a procedure without ever naming it will not match a search for that procedure by name.',
        'Jurisdictions word the same concept differently, so include the common variants where they exist (for example both "reserve study" and "reserve analysis").',
        'Each subtopic must be distinguishable from its siblings: do not give two subtopics overlapping terms, because their searches would then collide.',
        'Give between ' . SEED_MIN_TERMS . ' and ' . SEED_MAX_TERMS . ' terms per subtopic. Each term is a short phrase, not a sentence.',
        'Return one compact JSON object only, no markdown fences and no commentary.',
        'The object maps each requested topic_key to an array of term strings. Include every requested topic_key and nothing else.',
    ]);
}

/**
 * Drafts reference terms for one or more subtopics of a single category.
 *
 * Siblings are always sent whole, even when only one subtopic is being drafted, because the
 * failure worth preventing is overlap: a subtopic drafted in isolation drifts onto its
 * siblings' territory and the searches collide.
 *
 * @param array<int,array{topic_key:string,description:string,existing_terms:array}> $siblings
 * @param string[] $draftFor
 * @return array{ok:bool,error:string,drafts:array<string,array{ok:bool,terms:string[],why:string}>,model:string,input_tokens:int,output_tokens:int}
 */
function draftSearchTermsReference($client, string $category, string $categoryDescription, array $siblings, array $draftFor): array
{
    $base = ['ok' => false, 'error' => '', 'drafts' => [], 'model' => '', 'input_tokens' => 0, 'output_tokens' => 0];

    if (!$draftFor) return $base + ['error' => 'no subtopics requested'];
    if (!$client || !$client->isConfigured()) {
        return array_merge($base, ['error' => 'The AI client is not configured, so terms could not be drafted.']);
    }

    $payload = [];
    foreach ($siblings as $sibling) {
        $payload[] = [
            'topic_key' => (string)($sibling['topic_key'] ?? ''),
            'description' => (string)($sibling['description'] ?? ''),
            'requested' => in_array((string)($sibling['topic_key'] ?? ''), $draftFor, true),
            'existing_terms' => (array)($sibling['existing_terms'] ?? []),
        ];
    }

    $user = json_encode([
        'category' => $category,
        'category_description' => $categoryDescription,
        'subtopics' => $payload,
        'draft_terms_for' => array_values($draftFor),
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    $result = $client->createMessage([['role' => 'user', 'content' => (string)$user]], seedSearchTermsSystemPrompt(), 2000);
    if (empty($result['ok'])) {
        return array_merge($base, ['error' => (string)($result['error'] ?? 'the request failed')]);
    }

    $usage = $result['response']['usage'] ?? [];
    $base['model'] = (string)($result['model'] ?? '');
    $base['input_tokens'] = (int)($usage['input_tokens'] ?? 0);
    $base['output_tokens'] = (int)($usage['output_tokens'] ?? 0);

    $text = \HOAKit\AI\AbstractAiClient::extractTextFromResponse($result['response'] ?? null);
    $decoded = seedDecodeJsonObject($text);
    if ($decoded === null) {
        return array_merge($base, ['error' => 'the reply could not be read as JSON']);
    }

    $drafts = [];
    foreach ($draftFor as $topicKey) {
        $drafts[$topicKey] = seedValidateTerms($decoded[$topicKey] ?? null);
    }

    return array_merge($base, ['ok' => true, 'drafts' => $drafts]);
}

/** Writes the curated list for one topic, which ordinary override saves deliberately cannot touch. */
function saveSearchTermsReference(string $topicKey, array $terms): bool
{
    $path = __DIR__ . '/../gendocs/legal_packages/adaptive_topic_catalog.json';
    $raw = @file_get_contents($path);
    $catalog = is_string($raw) ? json_decode($raw, true) : null;
    if (!is_array($catalog)) return false;

    if (!is_array($catalog['topic_overrides'] ?? null)) $catalog['topic_overrides'] = [];
    if (!is_array($catalog['topic_overrides'][$topicKey] ?? null)) $catalog['topic_overrides'][$topicKey] = [];

    $clean = [];
    foreach ($terms as $term) {
        $term = trim((string)$term);
        if ($term !== '') $clean[] = $term;
    }
    if (!$clean) return false;

    $catalog['topic_overrides'][$topicKey]['search_terms_reference'] = $clean;

    $encoded = json_encode($catalog, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    if (!is_string($encoded) || $encoded === '') return false;

    return file_put_contents($path, $encoded . "\n", LOCK_EX) !== false;
}
