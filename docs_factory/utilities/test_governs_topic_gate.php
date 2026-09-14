<?php

/**
 * Regression test for the governs_topic admission gate. No AI cost — the AI client is
 * stubbed with canned proposals, so this can be run freely and often.
 *
 * What it guards: a model will name the closest related provision with high confidence
 * while reporting that the jurisdiction imposes no such duty at all. Confidence cannot
 * catch that (it grades the citation, not the duty's existence), so admission is gated on
 * governs_topic instead. Measured on 17 live items, the confidence threshold caught 0 of
 * the 6 non-governing proposals; their confidence ran 0.80-0.92.
 *
 * Case A  governs_topic=no      -> reason_code 'topic_not_governed', nothing admitted,
 *                                  and gated BEFORE any page fetch is paid for.
 * Case B  governs_topic=partial -> admitted, but recorded with coverage='partial' so it
 *                                  is flagged for review rather than treated as complete.
 *
 * Case B performs a real page fetch (free) and a real write, so it snapshots and restores
 * the target rules.json itself.
 *
 * Usage: php docs_factory/utilities/test_governs_topic_gate.php
 */

require_once __DIR__ . '/legal_maint.php';

/** Minimal stand-in for the AI client: returns one canned proposal, performs no I/O. */
function makeStubAiClient(array $proposalJson): object
{
    return new class($proposalJson) {
        public function __construct(private array $proposal) {}

        public function resolveEffectiveModel(): string
        {
            return 'stub-model';
        }

        public function createMessageWithTools(array $messages, string $system, int $maxTokens, array $tools): array
        {
            return [
                'ok' => true,
                'response' => ['content' => [['type' => 'text', 'text' => json_encode($this->proposal)]]],
                'model' => 'stub-model',
                'input_tokens' => 0,
                'output_tokens' => 0,
                'web_search_requests' => 0,
                'legs' => 1,
            ];
        }
    };
}

$jKey = 'us/fl';
$topicKey = 'reserves/study_requirement';
$rules = loadRulesJson($jKey, 'system');
$jurisdiction = ['key' => $jKey, 'label' => (string)($rules['jurisdiction_label'] ?? $jKey)];
$topic = sourceDiscoveryTopicDefinitions([$topicKey])[0] ?? null;
if (!$topic) {
    fwrite(STDERR, "Topic $topicKey not in manifest.\n");
    exit(1);
}

$rulesPath = systemBase() . '/jurisdictions/' . $jKey . '/rules.json';
$snapshot = file_get_contents($rulesPath);
$failures = 0;

$check = static function (string $label, bool $ok, string $detail = '') use (&$failures): void {
    printf("  %-6s %s%s\n", $ok ? 'PASS' : 'FAIL', $label, $detail !== '' ? "  ($detail)" : '');
    if (!$ok) $failures++;
};

// ── Case A: governs_topic=no must block admission ────────────────────────────
echo "Case A — governs_topic=no with a plausible citation\n";
$clientA = makeStubAiClient([
    'source_found' => 'yes',
    'citation' => 'Fla. Stat. § 720.303(6)',
    'url' => 'https://www.flsenate.gov/Laws/Statutes/2024/720.303',
    'section_number' => '720.303',
    'governs_topic' => 'no',
    'confidence' => 0.92,
    'notes' => 'Chapter 720 imposes no reserve-study mandate; that duty is the ch. 718 SIRS for condominiums.',
]);

$before = file_get_contents($rulesPath);
$a = discoverSourceForTopic($clientA, $jurisdiction, $topic, $jKey, 'system', $rules);

$check('reason_code is topic_not_governed', ($a['reason_code'] ?? '') === 'topic_not_governed', (string)($a['reason_code'] ?? ''));
$check('status is no_authority_found', ($a['status'] ?? '') === 'no_authority_found', (string)($a['status'] ?? ''));
$check('closest citation retained for the record', trim((string)($a['citation'] ?? '')) !== '');
$check('gated before paying for page fetches', count((array)($a['candidates_tried'] ?? [])) === 0);
$check('confidence 0.92 did NOT admit it', ($a['status'] ?? '') !== 'admitted');
$check('rules.json untouched', file_get_contents($rulesPath) === $before);

// ── Case B: governs_topic=partial must admit but flag ────────────────────────
echo "\nCase B — governs_topic=partial\n";

// Reuse a stored URL already proven to display 720.303 rather than hardcoding one that
// may rot; the point of this case is the coverage flag, not link discovery. Candidates are
// verified here rather than taken on faith, because stored citations routinely name several
// sections and the first match can easily be an adjacent section's page (720.3035).
$partialCitation = 'Fla. Stat. § 720.303';
$partialUrl = '';
$seen = [];
foreach (($rules['sources'] ?? []) as $s) {
    if (!is_array($s)) continue;
    if (!str_contains((string)($s['citation'] ?? ''), '720.303')) continue;
    $candidate = explode('|', (string)$s['url'])[0];
    if ($candidate === '' || isset($seen[$candidate])) continue;
    $seen[$candidate] = true;
    if (count($seen) > 6) break;
    if (!empty(verifyCandidateContainsSection($candidate, $partialCitation)['contains'])) {
        $partialUrl = $candidate;
        break;
    }
}

if ($partialUrl === '') {
    echo "  SKIP   no stored us/fl source page could be confirmed to display 720.303\n";
} else {
    $clientB = makeStubAiClient([
        'source_found' => 'yes',
        'citation' => $partialCitation,
        'url' => $partialUrl,
        'section_number' => '720.303',
        'governs_topic' => 'partial',
        'confidence' => 0.8,
        'notes' => 'Addresses part of the topic only.',
    ]);

    $b = discoverSourceForTopic($clientB, $jurisdiction, $topic, $jKey, 'system', $rules);

    $check('admitted', ($b['status'] ?? '') === 'admitted', (string)($b['reason_code'] ?? ''));
    $check('coverage reported as partial', ($b['coverage'] ?? '') === 'partial', (string)($b['coverage'] ?? ''));

    if (($b['status'] ?? '') === 'admitted') {
        $reloaded = loadRulesJsonFromBase($jKey, systemBase());
        $storedCoverage = '';
        $storedReasons = [];
        foreach (($reloaded['sources'] ?? []) as $s) {
            $entry = $s['topic_discovery'][$topicKey] ?? null;
            if (is_array($entry) && ($entry['coverage'] ?? '') === 'partial') {
                $storedCoverage = 'partial';
                $storedReasons = (array)($entry['reasons'] ?? []);
                break;
            }
        }
        // Survives loadRulesJsonFromBase()'s field whitelist, which has silently dropped
        // newly added source fields twice before.
        $check('coverage=partial survives reload', $storedCoverage === 'partial');
        $check('review reason recorded', (bool)array_filter($storedReasons, static fn($r) => str_contains((string)$r, 'part of the topic')));
    }
}

file_put_contents($rulesPath, $snapshot);
$restored = file_get_contents($rulesPath) === $snapshot;
printf("\n%s\n", $restored ? 'rules.json restored to its original state.' : 'WARNING: could not restore rules.json.');

printf("%s\n", $failures === 0 ? 'All checks passed.' : $failures . ' check(s) FAILED.');
exit($failures === 0 ? 0 : 1);
