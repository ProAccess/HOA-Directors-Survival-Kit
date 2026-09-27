<?php

/**
 * An AI account that stops working (no credit, spend limit, revoked or missing key) must be
 * reported in plain words and must never leave work recorded as done. Free and offline: the
 * AI is stubbed, and the real account-status file is put back afterwards.
 */

chdir(dirname(__DIR__, 2));   // repo root, so the suite runs from any checkout
require_once 'docs_factory/config.php';
require_once 'docs_factory/utilities/legal_maint.php';
require_once 'docs_factory/utilities/source_split.php';

use HOAKit\AI\AiAccountStatus;

$pass = 0;
$fail = 0;
$check = function (string $l, bool $ok, string $got = '') use (&$pass, &$fail) {
    if ($ok) {
        $pass++;
        echo "  PASS  $l\n";
    } else {
        $fail++;
        echo "  FAIL  $l  -> $got\n";
    }
};

$statusPath = AiAccountStatus::path();
$savedStatus = is_file($statusPath) ? file_get_contents($statusPath) : null;

echo "1: account problems are told apart from passing outages\n";
$check('credit balance -> no_credit', AiAccountStatus::classify(400, 'invalid_request_error', 'Your credit balance is too low to access the Anthropic API.') === 'no_credit');
$check('usage limit -> spend_limit', AiAccountStatus::classify(400, 'invalid_request_error', 'You have reached your specified API usage limits.') === 'spend_limit');
$check('401 -> key_invalid', AiAccountStatus::classify(401, 'authentication_error', 'invalid x-api-key') === 'key_invalid');
$check('403 -> key_not_permitted', AiAccountStatus::classify(403, 'permission_error', 'not allowed') === 'key_not_permitted');
$check('rate limit is not an account problem', AiAccountStatus::classify(429, 'rate_limit_error', 'rate limited') === '');
$check('overload is not an account problem', AiAccountStatus::classify(529, 'overloaded_error', 'Overloaded') === '');
$check('network failure is not an account problem', AiAccountStatus::classify(0, '', 'cURL error: timed out') === '');

echo "2: a problem is recorded, worded for a non-technical reader, and cleared by success\n";
@unlink($statusPath);
$before = microtime(true);
AiAccountStatus::observe(false, 400, 'invalid_request_error', 'Your credit balance is too low.');
$p = AiAccountStatus::current($before);
$check('recorded', ($p['problem'] ?? '') === 'no_credit', json_encode($p));
$check('flagged as new for this request', !empty($p['new']));
$check('says what to do', str_contains((string)($p['what_to_do'] ?? ''), 'console.anthropic.com'), (string)($p['what_to_do'] ?? ''));
$check('says nothing skipped is recorded as done', str_contains((string)($p['what_still_works'] ?? ''), 'nothing skipped is recorded as done'));
$check('not new for a later request', empty(AiAccountStatus::current(microtime(true) + 1)['new']));
AiAccountStatus::observe(false, 429, 'rate_limit_error', 'rate limited');
$check('a passing outage leaves the account problem in place', (AiAccountStatus::current()['problem'] ?? '') === 'no_credit');
AiAccountStatus::observe(true);
$check('a successful call clears it', AiAccountStatus::current() === null);

echo "3: a split whose AI checks could not run is left alone and not recorded as checked\n";
$jKey = 'test/aifail';
$dir = systemBase() . '/jurisdictions/' . $jKey;
@mkdir($dir, 0775, true);
file_put_contents($dir . '/rules.json', json_encode([
    'jurisdiction_label' => 'AI Failure Test',
    'sources' => [[
        'citation' => 'Tex. Prop. Code § 209.00505',
        'url' => 'https://statutes.capitol.texas.gov/Docs/PR/htm/PR.209.htm',
        'topic_keys' => ['architectural/approval_authority', 'assessments/general_and_notices'],
    ]],
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
$contains = static fn(string $url, string $citation): array => ['contains' => true, 'excerpt' => 'Text of ' . $citation];
$aiDown = static fn(array $t, string $c, string $x): array => ['matches' => 'uncertain', 'reason' => '', 'failed' => true];
$aiUnsure = static fn(array $t, string $c, string $x): array => ['matches' => 'uncertain', 'reason' => ''];
$source = loadRulesJson($jKey, 'system')['sources'][0];
$check('plan knows the AI could not run', !empty(sourceSplitPlan(null, $jKey, $source, $contains, $aiDown)['ai_unavailable']));
$check('an unsure answer is still an answer', empty(sourceSplitPlan(null, $jKey, $source, $contains, $aiUnsure)['ai_unavailable']));
$hash = sha1_file($dir . '/rules.json');
$r = sourceSplitBundledSource(null, $jKey, 'system', 0, true, $contains, $aiDown);
$check('reported as AI unavailable', !empty($r['ai_unavailable']) && empty($r['split']), json_encode($r));
$check('nothing written', sha1_file($dir . '/rules.json') === $hash);
$check('still owes a check', sourceSplitNeedsCheck($jKey, loadRulesJson($jKey, 'system')['sources'][0]));

echo "4: a search that failed to run neither settles the subject nor erases an earlier answer\n";
recordTopicDiscoveryStatus($jKey, 'system', 'election/quorum', ['status' => 'no_authority_found', 'reason_code' => 'no_authority_found'], 'condominium');
recordTopicDiscoveryStatus($jKey, 'system', 'election/quorum', ['status' => 'blocked', 'reason_code' => 'search_failed', 'reasons' => ['credit balance too low']], 'planned_community');
$entry = loadRulesJson($jKey, 'system')['topic_status']['election/quorum'] ?? [];
$check('earlier answer kept', ($entry['reason_code'] ?? '') === 'no_authority_found', json_encode($entry));
$check('failed act not counted as searched', !in_array('planned_community', (array)($entry['acts_searched'] ?? []), true), json_encode($entry['acts_searched'] ?? null));
$check('failure noted beside it', !empty($entry['last_failed_at']), json_encode($entry));
recordTopicDiscoveryStatus($jKey, 'system', 'election/timeline', ['status' => 'blocked', 'reason_code' => 'search_failed'], 'condominium');
$check('a failure alone is not a settled answer', sourceDiscoverySettledAnswer($jKey, 'system', 'election/timeline', 'condominium') === null);

@unlink($dir . '/rules.json');
@rmdir($dir);
@rmdir(dirname($dir));
if ($savedStatus === null) @unlink($statusPath);
else file_put_contents($statusPath, $savedStatus);

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
