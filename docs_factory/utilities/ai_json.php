<?php

/**
 * Reading a structured (JSON) answer from an AI reply, in one place.
 *
 * Four flows parsed replies in four ways, and the act lookup lost whole paid answers as
 * "unparseable" (Tennessee, Wyoming, Minnesota, Iowa on 2026-10-01). Two causes are handled here:
 *   - A reply that used web search arrives as many text blocks, split wherever a citation is
 *     attached, often inside a JSON string. Joining the blocks with newlines put raw line breaks
 *     inside strings, which is invalid JSON. Blocks are joined with nothing instead, and any raw
 *     control character left inside a string is turned into a space.
 *   - Prose around the object, or several objects, defeated a first-brace-to-last-brace cut. Every
 *     balanced object is tried, and the last one carrying the required keys wins.
 * When a reply still cannot be read, aiJsonRepair() asks once, without tools, for just the object:
 * the paid search already happened and its findings are in the reply.
 */

/** The reply's text blocks joined as they were written, for JSON parsing. */
function aiResponseTextForJson(?array $response): string
{
    $parts = [];
    foreach ((array)($response['content'] ?? []) as $block) {
        if (is_array($block) && isset($block['text']) && is_string($block['text'])) $parts[] = $block['text'];
    }
    return trim(implode('', $parts));
}

/** Replaces raw control characters inside JSON string literals with spaces. */
function aiJsonSanitizeStrings(string $text): string
{
    $out = '';
    $inString = false;
    $escaped = false;
    $length = strlen($text);
    for ($i = 0; $i < $length; $i++) {
        $c = $text[$i];
        if ($inString) {
            if ($escaped) {
                $escaped = false;
            } elseif ($c === '\\') {
                $escaped = true;
            } elseif ($c === '"') {
                $inString = false;
            } elseif (ord($c) < 0x20) {
                $c = ' ';
            }
        } elseif ($c === '"') {
            $inString = true;
        }
        $out .= $c;
    }
    return $out;
}

/**
 * The JSON object in a reply, or null. With $requiredKeys, the last object that has all of them;
 * otherwise the last object that decodes.
 */
function aiExtractJsonObject(string $text, array $requiredKeys = []): ?array
{
    $text = trim((string)preg_replace('/```(?:json)?/i', '', $text));
    if ($text === '') return null;
    $text = aiJsonSanitizeStrings($text);

    $whole = json_decode($text, true);
    $candidates = is_array($whole) ? [$whole] : [];

    // Every top-level balanced {...}, skipping braces inside strings.
    $depth = 0;
    $start = -1;
    $inString = false;
    $escaped = false;
    $length = strlen($text);
    for ($i = 0; $i < $length; $i++) {
        $c = $text[$i];
        if ($inString) {
            if ($escaped) $escaped = false;
            elseif ($c === '\\') $escaped = true;
            elseif ($c === '"') $inString = false;
            continue;
        }
        if ($c === '"') {
            $inString = $depth > 0;
            continue;
        }
        if ($c === '{') {
            if ($depth === 0) $start = $i;
            $depth++;
        } elseif ($c === '}' && $depth > 0) {
            $depth--;
            if ($depth === 0 && $start >= 0) {
                $decoded = json_decode(substr($text, $start, $i - $start + 1), true);
                if (is_array($decoded)) $candidates[] = $decoded;
            }
        }
    }

    foreach (array_reverse($candidates) as $candidate) {
        if (!$requiredKeys || !array_diff($requiredKeys, array_keys($candidate))) return $candidate;
    }
    return null;
}

/**
 * Asks once, without tools, for the reply rewritten as only the JSON object. Cheap next to the
 * search that produced the reply. Returns the object, or null.
 *
 * @param array $usage receives the repair call's raw result, for cost recording
 */
function aiJsonRepair($client, string $system, string $user, string $reply, array $requiredKeys, ?array &$usage = null): ?array
{
    if (trim($reply) === '') return null;
    try {
        $usage = $client->createMessage([
            ['role' => 'user', 'content' => $user],
            ['role' => 'assistant', 'content' => mb_substr($reply, 0, 8000)],
            ['role' => 'user', 'content' => 'That reply could not be read as the required JSON object. Reply with only that one JSON object, no other text, using exactly these keys: '
                . implode(', ', $requiredKeys) . '. Use only what your reply above already found.'],
        ], $system, 1200);
    } catch (Throwable $e) {
        return null;
    }
    if (empty($usage['ok'])) return null;
    return aiExtractJsonObject(aiResponseTextForJson($usage['response'] ?? null), $requiredKeys);
}
