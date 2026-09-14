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
 * Case C  verify_topic_match=no -> still admitted (this check flags, it does not reject),
 *                                  coverage forced to 'partial' even though the model
 *                                  claimed governs_topic='yes', and the mismatch recorded.
 * Case D  verify_topic_match=yes-> coverage left at 'full'.
 *
 * Cases B, C and D perform a real page fetch (free) and a real write, so they snapshot and
 * restore the target rules.json themselves.
 *
 * Usage: php docs_factory/utilities/test_governs_topic_gate.php
 */

require_once __DIR__ . '/legal_maint.php';

/** Minimal stand-in for the AI client: returns one canned proposal, performs no I/O. */
function makeStubAiClient(array $proposalJson, array $topicMatchJson = ['matches' => 'yes', 'reason' => '']): object
{
    return new class($proposalJson, $topicMatchJson) {
        public function __construct(private array $proposal, private array $topicMatch) {}

        public function resolveEffectiveModel(): string
        {
            return 'stub-model';
        }

        public function createMessageWithTools(array $messages, string $system, int $maxTokens, array $tools): array
        {
            return $this->canned($this->proposal);
        }

        // Serves verifyFetchedContentMatchesTopic(). Without it that call throws and is
        // swallowed as 'uncertain', which still passes every assertion while testing nothing.
        public function createMessage(array $messages, string $system, int $maxTokens): array
        {
            return $this->canned($this->topicMatch);
        }

        private function canned(array $payload): array
        {
            return [
                'ok' => true,
                'response' => ['content' => [['type' => 'text', 'text' => json_encode($payload)]]],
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

// Each stubbed call still records a calibration sample. Bucketing by model keeps those
// zero-valued samples out of real budgets, but they would dirty a tracked cache file on
// every run, so the file is restored alongside rules.json.
$calibrationPath = systemBase() . '/cache/extraction_calibration.json';
$calibrationSnapshot = is_file($calibrationPath) ? file_get_contents($calibrationPath) : null;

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

// ── Cases C/D: verify_topic_match reads the retrieved text ───────────────────
// Both use governs_topic='yes' so coverage is driven only by the text reading, isolating
// this check from the Case B path. rules.json is reset first so each case starts from the
// original corpus rather than inheriting the previous case's admitted source.
$policy = sourceDiscoveryPolicy();
$runTopicMatchCase = static function (string $label, array $topicMatch, array $expect) use (
    $policy,
    $partialUrl,
    $partialCitation,
    $rulesPath,
    $snapshot,
    $jKey,
    $jurisdiction,
    $topic,
    $check
): void {
    echo "\n$label\n";
    if (empty($policy['verify_topic_match'])) {
        echo "  SKIP   verify_topic_match is disabled in configuration\n";
        return;
    }
    if ($partialUrl === '') {
        echo "  SKIP   no stored us/fl source page could be confirmed to display 720.303\n";
        return;
    }

    file_put_contents($rulesPath, $snapshot);
    $rules = loadRulesJsonFromBase($jKey, systemBase());

    $client = makeStubAiClient([
        'source_found' => 'yes',
        'citation' => $partialCitation,
        'url' => $partialUrl,
        'section_number' => '720.303',
        'governs_topic' => 'yes',
        'confidence' => 0.9,
        'notes' => 'Model reports this governs the topic.',
    ], $topicMatch);

    $r = discoverSourceForTopic($client, $jurisdiction, $topic, $jKey, 'system', $rules);

    $check('admitted', ($r['status'] ?? '') === 'admitted', (string)($r['reason_code'] ?? ''));
    $check('topic_match recorded as ' . $expect['topic_match'], ($r['topic_match'] ?? '') === $expect['topic_match'], (string)($r['topic_match'] ?? ''));
    $check('coverage is ' . $expect['coverage'], ($r['coverage'] ?? '') === $expect['coverage'], (string)($r['coverage'] ?? ''));

    if ($expect['topic_match'] === 'no') {
        $check(
            'mismatch reason recorded',
            (bool)array_filter((array)($r['reasons'] ?? []), static fn($x) => str_contains((string)$x, 'does not appear to address this topic'))
        );
        $stored = '';
        foreach ((loadRulesJsonFromBase($jKey, systemBase())['sources'] ?? []) as $s) {
            $entry = $s['topic_discovery'][(string)$topic['topic_key']] ?? null;
            if (is_array($entry) && ($entry['coverage'] ?? '') === 'partial') {
                $stored = 'partial';
                break;
            }
        }
        $check('coverage=partial survives reload', $stored === 'partial');
    }
};

$runTopicMatchCase(
    'Case C — verify_topic_match=no (section is on the page but addresses another topic)',
    ['matches' => 'no', 'reason' => 'The section concerns association records, not reserve studies.'],
    ['topic_match' => 'no', 'coverage' => 'partial']
);

$runTopicMatchCase(
    'Case D — verify_topic_match=yes',
    ['matches' => 'yes', 'reason' => 'The section sets the reserve disclosure duty.'],
    ['topic_match' => 'yes', 'coverage' => 'full']
);

file_put_contents($rulesPath, $snapshot);
$restored = file_get_contents($rulesPath) === $snapshot;
if ($calibrationSnapshot !== null) {
    file_put_contents($calibrationPath, $calibrationSnapshot);
}
printf("\n%s\n", $restored ? 'rules.json restored to its original state.' : 'WARNING: could not restore rules.json.');

printf("%s\n", $failures === 0 ? 'All checks passed.' : $failures . ' check(s) FAILED.');
exit($failures === 0 ? 0 : 1);
