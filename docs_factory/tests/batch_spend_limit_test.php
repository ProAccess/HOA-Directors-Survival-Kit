<?php

/**
 * A batch run's spending limit (AiSpendLedger, $max_batch_dollar_limit).
 *
 * Every AI call made under a batch's scope is costed and counted; past the limit the client sends nothing, without
 * touching the site-wide account notice, and drafting stops before it would record a refused call as a draft. No AI
 * request leaves this machine: the client's refusal happens before any network call, and the provider address is a
 * closed local port in case it did not.
 */

chdir(dirname(__DIR__, 2));
require_once 'docs_factory/config.php';
require_once 'docs_factory/utilities/legal_maint.php';

use HOAKit\AI\AiAccountStatus;
use HOAKit\AI\AiSpendLedger;
use HOAKit\AI\ProviderAiClient;

$pass = 0;
$fail = 0;
$check = function (string $label, bool $ok, string $got = '') use (&$pass, &$fail) {
    if ($ok) {
        $pass++;
        echo "  PASS  $label\n";
    } else {
        $fail++;
        echo "  FAIL  $label  -> $got\n";
    }
};
$usage = static fn(int $in, int $out, int $searches = 0, int $cacheRead = 0): array => ['usage' => [
    'input_tokens' => $in,
    'output_tokens' => $out,
    'cache_read_input_tokens' => $cacheRead,
    'server_tool_use' => ['web_search_requests' => $searches],
]];
$cleanup = [];

echo "A: the setting\n";
$check('config.php sets a limit, $200 unless the environment says otherwise', isset($max_batch_dollar_limit) && (getenv('MAX_BATCH_DOLLAR_LIMIT') !== false || (float)$max_batch_dollar_limit === 200.0), (string)($max_batch_dollar_limit ?? 'unset'));
$check('one extension is capped', defined('BATCH_SPEND_STEP_MAX_USD') && BATCH_SPEND_STEP_MAX_USD > 0);

echo "\nB: one estimate everywhere\n";
$check('estimateAiSpendUsd is the ledger\'s estimate', abs(estimateAiSpendUsd(123456, 7890, 3, 'claude-sonnet-5') - AiSpendLedger::estimateUsd(123456, 7890, 3, 'claude-sonnet-5')) < 1e-12);

echo "\nC: counting\n";
$ledger = AiSpendLedger::open(1.0, 'test');
$scope = $ledger['scope'];
$cleanup[] = AiSpendLedger::path($scope);
$check('a ledger is opened with its limit', AiSpendLedger::validScope($scope) && (float)$ledger['limit_usd'] === 1.0, json_encode($ledger));
AiSpendLedger::useScope('../../etc/passwd');
$check('a malformed scope counts nothing', AiSpendLedger::currentScope() === '');
AiSpendLedger::record('claude-sonnet-5', $usage(100000, 20000));
$check('outside a batch nothing is recorded', (float)AiSpendLedger::get($scope)['spent_usd'] === 0.0);
AiSpendLedger::useScope($scope);
// Sonnet 5: $2 / $10 per million: 0.1M in = $0.20, 0.02M out = $0.20.
AiSpendLedger::record('claude-sonnet-5', $usage(100000, 20000));
$spent = (float)AiSpendLedger::get($scope)['spent_usd'];
$check('a call is costed at its model\'s rate', abs($spent - 0.40) < 1e-9, (string)$spent);
AiSpendLedger::record('claude-sonnet-5', $usage(0, 0, 0, 1000000));
$spent2 = (float)AiSpendLedger::get($scope)['spent_usd'];
$check('cache reads count at a tenth', abs($spent2 - 0.40 - 0.20) < 1e-9, (string)$spent2);
$check('below the limit, not exhausted', !AiSpendLedger::exhausted() && !aiSpendLimitReached());
AiSpendLedger::record('claude-sonnet-5', $usage(100000, 20000));
$check('at the limit, exhausted', AiSpendLedger::exhausted() && aiSpendLimitReached());
$summary = AiSpendLedger::summary();
$check('responses can report it', ($summary['reached'] ?? false) === true && ($summary['scope'] ?? '') === $scope, json_encode($summary));
$check('calls are counted', (int)AiSpendLedger::get($scope)['calls'] === 3);

echo "\nD: refusing past the limit\n";
$accountFileBefore = is_file(AiAccountStatus::path()) ? (string)file_get_contents(AiAccountStatus::path()) : null;
$client = new ProviderAiClient('test-key-not-used', 'claude-sonnet-5', 'http://127.0.0.1:9', 2);
$started = microtime(true);
$r = $client->createMessage([['role' => 'user', 'content' => 'x']], '', 10);
$check('a plain call is refused', empty($r['ok']) && ($r['error'] ?? '') === AiSpendLedger::REFUSAL, json_encode($r));
$t = $client->createMessageWithTools([['role' => 'user', 'content' => 'x']], '', 10, []);
$check('a tool call is refused', empty($t['ok']) && ($t['error'] ?? '') === AiSpendLedger::REFUSAL, json_encode($t));
$check('without any network attempt', microtime(true) - $started < 0.5, (string)(microtime(true) - $started));
$check('not reported as an account problem', ($r['account_problem'] ?? 'x') === '');
$accountFileAfter = is_file(AiAccountStatus::path()) ? (string)file_get_contents(AiAccountStatus::path()) : null;
$check('the site-wide account notice is untouched', $accountFileBefore === $accountFileAfter);
$check('a refused call costs nothing', (int)AiSpendLedger::get($scope)['calls'] === 3);

echo "\nE: drafting stops at the limit instead of filing refused drafts\n";
$jKey = 'test/spendlimit';
$dir = systemBase() . '/jurisdictions/' . $jKey;
@mkdir($dir . '/election', 0775, true);
file_put_contents($dir . '/election/quorum.md', 'Local text for election/quorum');
// No topic basis: the topic is out of date, so it would be drafted.
$rules = ['sources' => [['citation' => 'Code § 1', 'topic_keys' => ['election/quorum'], 'url' => '']]];
file_put_contents($dir . '/rules.json', json_encode($rules));
$built = buildPlaceholderCheckRecords($jKey, 'system', 'election', $rules, loadManifest(), '', [], null, '', false, '', 'synthesis_only', [], 'all', true);
$drafts = array_filter((array)$built['records'], static fn($rec): bool => ($rec['record_stage'] ?? '') === 'synthesis');
$check('the run reports itself stopped', !empty($built['aborted']), json_encode(array_keys($built)));
$check('no draft was recorded', $drafts === [], (string)count($drafts));
$checkRunFile = systemBase() . '/cache/ai_checks/' . str_replace('/', '__', $jKey) . '__system.json';
@unlink($checkRunFile);
@unlink($dir . '/election/quorum.md');
@unlink($dir . '/rules.json');
@rmdir($dir . '/election');
@rmdir($dir);
@rmdir(dirname($dir));

echo "\nF: continuing\n";
AiSpendLedger::raise($scope, 5.0);
$after = AiSpendLedger::get($scope);
$check('raising adds the amount entered', abs((float)$after['limit_usd'] - 6.0) < 1e-9, (string)$after['limit_usd']);
$check('the raise is recorded with when and at what spend', count((array)$after['raised']) === 1 && isset($after['raised'][0]['at']), json_encode($after['raised']));
$check('below the raised limit, calls go out again', !AiSpendLedger::exhausted());
$check('a zero raise changes nothing', abs((float)AiSpendLedger::raise($scope, 0)['limit_usd'] - 6.0) < 1e-9);

echo "\nG: no limit\n";
$open = AiSpendLedger::open(0.0);
$cleanup[] = AiSpendLedger::path($open['scope']);
AiSpendLedger::useScope($open['scope']);
AiSpendLedger::record('claude-sonnet-5', $usage(10000000, 0));
$check('a limit of 0 counts but never stops', !AiSpendLedger::exhausted() && (float)AiSpendLedger::get($open['scope'])['spent_usd'] > 0);

echo "\nH: a limit for one run\n";
$check('nothing asked for gives the configured limit', AiSpendLedger::limitForRun(200.0, null) === 200.0);
$check('a blank, zero, negative or non-numeric field gives the configured limit', AiSpendLedger::limitForRun(200.0, '') === 200.0 && AiSpendLedger::limitForRun(200.0, 0) === 200.0 && AiSpendLedger::limitForRun(200.0, -5) === 200.0 && AiSpendLedger::limitForRun(200.0, 'lots') === 200.0);
$check('a lower figure is used', AiSpendLedger::limitForRun(200.0, 6) === 6.0);
$check('a number typed into the page arrives as text and is accepted', AiSpendLedger::limitForRun(200.0, '3.5') === 3.5);
$check('a higher figure is held to the configured ceiling', AiSpendLedger::limitForRun(200.0, 5000) === 200.0);
$check('infinity and NaN are ignored', AiSpendLedger::limitForRun(200.0, INF) === 200.0 && AiSpendLedger::limitForRun(200.0, NAN) === 200.0);
$check('with no configured ceiling the figure asked for stands', AiSpendLedger::limitForRun(0.0, 12) === 12.0);
$check('with neither, there is no limit', AiSpendLedger::limitForRun(0.0, null) === 0.0);
$mine = AiSpendLedger::open(6.0, 'one run');
$cleanup[] = AiSpendLedger::path($mine['scope']);
$check('a run remembers the limit it opened with', (float)$mine['first_limit_usd'] === 6.0);
AiSpendLedger::raise($mine['scope'], 4.0);
$kept = AiSpendLedger::get($mine['scope']);
$check('raising changes the limit but not what it opened with, which is what the next raise is offered', (float)$kept['limit_usd'] === 10.0 && (float)$kept['first_limit_usd'] === 6.0, json_encode($kept));

AiSpendLedger::useScope('');
foreach ($cleanup as $path) @unlink($path);
echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
