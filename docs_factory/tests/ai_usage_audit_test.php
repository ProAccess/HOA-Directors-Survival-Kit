<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
chdir(dirname(__DIR__, 2));
$root = getcwd() . '/docs_factory/tests/.ai_usage_fixture_' . bin2hex(random_bytes(6));
mkdir($root, 0700, true);
ini_set('session.save_path', $root);
$originalState = getenv('AI_STATE_DIR');
putenv('AI_STATE_DIR=' . $root);
putenv('AI_API_KEY=fixture-not-a-real-key');
require_once 'vendor/autoload.php';
require_once 'docs_factory/config.php';

use HOAKit\AI\AiAccountStatus;
use HOAKit\AI\AiSpendLedger;
use HOAKit\AI\AiUsageAdminAccess;
use HOAKit\AI\AiUsageAudit;
use HOAKit\AI\AuditedProviderTransport;
use HOAKit\AI\ProviderAiClient;
use HOAKit\Db;

$pass = $fail = 0;
$check = static function (string $label, bool $ok) use (&$pass, &$fail): void {
    $ok ? $pass++ : $fail++;
    echo ($ok ? 'PASS ' : 'FAIL ') . $label . "\n";
};
putenv('AI_AUDIT_FIXTURE=1');
$server = null;
$pipes = [];
$db = Db::connection();
$liveCount = (int)$db->query('SELECT COUNT(*) AS n FROM ai_usage_audit')->fetch_assoc()['n'];
$audit = new mysqli(getenv('DB_HOST') ?: 'localhost', getenv('DB_USER') ?: 'root',
    getenv('DB_PASSWORD') !== false ? getenv('DB_PASSWORD') : 'root', getenv('DB_NAME') ?: 'hoa_kit');
$audit->query("SET time_zone = '+00:00'");
foreach (['0007_ai_usage_audit.sql', '0008_ai_usage_audit_coverage.sql'] as $file) {
    $audit->query(str_replace('CREATE TABLE ', 'CREATE TEMPORARY TABLE ', file_get_contents('migrations/' . $file)));
}
(new ReflectionProperty(AiUsageAudit::class, 'connection'))->setValue(null, $audit);
$db->query('CREATE TEMPORARY TABLE users (uid INT PRIMARY KEY, user_type INT, is_suspended INT)');
$db->query('INSERT INTO users VALUES (991, ' . USER_TYPE_ADMIN . ', 0), (992, ' . USER_TYPE_USER . ', 0), (993, ' . USER_TYPE_ADMIN . ', 1)');
$count = static fn(): int => (int)$audit->query('SELECT COUNT(*) AS n FROM ai_usage_audit')->fetch_assoc()['n'];
$row = static fn(int $id): array => $audit->query('SELECT * FROM ai_usage_audit WHERE id = ' . $id)->fetch_assoc();

try {
    $check('fresh DB role authorizes administrator', AiUsageAdminAccess::allowed(['login' => true, 'uid' => 991]));
    $check('anonymous denied', !AiUsageAdminAccess::allowed([]));
    $check('stale admin session cannot elevate a user', !AiUsageAdminAccess::allowed(['login' => true, 'uid' => 992, 'user_type' => USER_TYPE_ADMIN]));
    $check('suspended admin denied', !AiUsageAdminAccess::allowed(['login' => true, 'uid' => 993]));
    $check('deleted user denied', !AiUsageAdminAccess::allowed(['login' => true, 'uid' => 994]));
    $periods = AiUsageAudit::periods(new DateTimeImmutable('2026-11-04T10:30:00-08:00'));
    $check('UTC periods include six preceding days', $periods === ['today' => '2026-11-04 00:00:00', '7days' => '2026-10-29 00:00:00', 'month' => '2026-11-01 00:00:00']);
    $coverage = AiUsageAudit::coverage();
    $check('coverage available even before first request', $coverage !== '' && $count() === 0);

    $id = AiUsageAudit::start('messages', 'https://secret.invalid/?key=fixture', 'raw-secret-fixture');
    $r = $row($id);
    $check('pending persists without usage or fabricated zero cost', $r['outcome'] === 'pending' && $r['finished_at'] === null && $r['estimated_usd'] === null && $r['input_tokens'] === null);
    $check('CLI metadata has no user or unvalidated model/feature', $r['source'] === 'cli' && $r['user_id'] === null && $r['model'] === 'unknown' && $r['feature'] === 'provider_client');
    $db->begin_transaction();
    $crashId = AiUsageAudit::start('messages', 'claude-sonnet-5', 'provider_client');
    $db->rollback();
    $check('caller rollback cannot remove durable start', $row($crashId)['outcome'] === 'pending');

    $usage = ['input_tokens' => 100, 'output_tokens' => 20, 'cache_creation_input_tokens' => 40, 'cache_read_input_tokens' => 60, 'server_tool_use' => ['web_search_requests' => 2]];
    $expected = AiSpendLedger::estimateUsd(156, 20, 2, 'claude-sonnet-5');
    $check('cache writes, reads and searches reuse weighted pricing', abs(AiSpendLedger::estimateResponseUsd($usage, 'claude-sonnet-5') - $expected) < 1e-12);
    $rates = $GLOBALS['ai_cost_estimates'];
    $GLOBALS['ai_cost_estimates'] = [];
    $check('missing rates are unknown', AiSpendLedger::estimateResponseUsd($usage, 'claude-sonnet-5') === null);
    AiUsageAudit::finish($id, 'messages', 'claude-sonnet-5', 200, 'req_safe', ['usage' => $usage, 'content' => 'sensitive-response-fixture'], false);
    $check('measured usage stays measured with unknown cost', $row($id)['usage_state'] === 'measured' && $row($id)['estimated_usd'] === null);
    $GLOBALS['ai_cost_estimates'] = $rates;
    $check('missing or malformed usage is unknown', AiSpendLedger::estimateResponseUsd([], 'claude-sonnet-5') === null && AiSpendLedger::measuredUsage(['input_tokens' => -1, 'output_tokens' => 0]) === null);
    $rateWithoutSearch = $rates;
    unset($GLOBALS['ai_cost_estimates']['per_web_search_usd']);
    $check('missing search rate is not zero search cost', AiSpendLedger::estimateResponseUsd($usage, 'claude-sonnet-5') === null);
    $GLOBALS['ai_cost_estimates'] = $rateWithoutSearch;
    AiUsageAudit::finish($crashId, 'messages', 'claude-sonnet-5', 429, '=SECRET', ['error' => ['message' => 'sensitive-provider-error']], false);
    $check('failed requests with no usage have unknown tokens/cost and safe IDs', $row($crashId)['usage_state'] === 'unknown' && $row($crashId)['estimated_usd'] === null && $row($crashId)['request_id'] === '');

    $socket = stream_socket_server('tcp://127.0.0.1:0');
    $address = stream_socket_get_name($socket, false);
    fclose($socket);
    $server = proc_open([PHP_BINARY, '-S', $address, 'docs_factory/tests/fixtures/ai_usage_router.php'],
        [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, getcwd());
    foreach ($pipes as $pipe) stream_set_blocking($pipe, false);
    $base = 'http://' . $address;
    $ready = false;
    for ($i = 0; $i < 50; $i++) {
        $probe = curl_init($base . '/ready');
        curl_setopt_array($probe, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 1]);
        $ready = curl_exec($probe) === 'ready';
        curl_close($probe);
        if ($ready) break;
        usleep(100000);
    }
    $check('local fixture is ready, no paid provider calls', $ready);
    if (!$ready) throw new RuntimeException('Local fixture failed to start.');
    $client = new ProviderAiClient('fixture-not-a-real-key', 'claude-sonnet-missing', $base . '/v1', 5);
    $before = $count();
    $result = $client->createMessage([['role' => 'user', 'content' => 'sensitive-prompt-fixture']]);
    $check('catalog, failed model, successful fallback each recorded', $result['ok'] && $count() - $before === 3);
    $latest = $audit->query('SELECT * FROM ai_usage_audit ORDER BY id DESC LIMIT 1')->fetch_assoc();
    $check('returned request ID and all measured usage persist', $latest['request_id'] === 'req_message_fixture' && (int)$latest['cache_write_tokens'] === 40 && (int)$latest['cache_read_tokens'] === 60 && (int)$latest['web_search_requests'] === 2);
    $check('per-call cost matches shared helper for actual fallback model', abs((float)$latest['estimated_usd'] - AiSpendLedger::estimateResponseUsd($usage, $latest['model'])) < 1e-8);
    $catalog = $audit->query("SELECT * FROM ai_usage_audit WHERE endpoint = 'models' LIMIT 1")->fetch_assoc();
    $check('catalog calls are explicitly nonbillable', $catalog['usage_state'] === 'not_applicable' && (float)$catalog['estimated_usd'] === 0.0);

    $client = new ProviderAiClient('fixture-not-a-real-key', 'claude-sonnet-5', $base . '/v1', 5);
    $before = $count();
    $tools = $client->createMessageWithTools([['role' => 'user', 'content' => 'tools']], '', 100, [['type' => 'web_search_20250305', 'name' => 'web_search']], 2);
    $check('tool continuation records each catalog and message leg', $tools['ok'] && $tools['legs'] === 2 && $count() - $before === 4);
    $before = $count();
    for ($i = 0; $i < 2; $i++) $client->createMessage([['role' => 'user', 'content' => 'failure']]);
    $check('external retries and failures are separate attempts', $count() - $before === 4);
    $client->createMessage([['role' => 'user', 'content' => 'invalid']]);
    $check('malformed JSON success is distinguished', $audit->query('SELECT outcome FROM ai_usage_audit ORDER BY id DESC LIMIT 1')->fetch_assoc()['outcome'] === 'invalid_response');

    $ch = curl_init('http://127.0.0.1:1/v1/messages');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 1, CURLOPT_TIMEOUT => 1]);
    AuditedProviderTransport::execute($ch, 'messages', 'claude-sonnet-5');
    curl_close($ch);
    $check('network failure leaves completed unknown-usage record', $audit->query('SELECT outcome FROM ai_usage_audit ORDER BY id DESC LIMIT 1')->fetch_assoc()['outcome'] === 'transport_failure');

    $failedMeasured = AiUsageAudit::start('messages', 'claude-sonnet-5', 'provider_client');
    AiUsageAudit::finish($failedMeasured, 'messages', 'claude-sonnet-5', 500, 'req_failed_measured', ['usage' => $usage], false);
    $check('failed response can retain measured usage and estimated cost', $row($failedMeasured)['outcome'] === 'http_error' && $row($failedMeasured)['usage_state'] === 'measured' && (float)$row($failedMeasured)['estimated_usd'] > 0);
    $ledger = AiSpendLedger::open(0.000001, 'fixture');
    AiSpendLedger::useScope($ledger['scope']);
    AiSpendLedger::record('claude-sonnet-5', ['usage' => $usage]);
    $before = $count();
    $refused = $client->createMessage([['role' => 'user', 'content' => 'not sent']]);
    $check('preflight spending refusal records no outbound attempts', !$refused['ok'] && $count() === $before);
    AiSpendLedger::useScope('');

    $pending = AiUsageAudit::start('messages', 'claude-sonnet-5', 'provider_client');
    $summary = AiUsageAudit::summary('2000-01-01 00:00:00');
    $check('summary includes all attempts and separates pending/failures/unknown', (int)$summary['calls'] === $count() && (int)$summary['pending'] === 1 && (int)$summary['failures'] >= 4 && (int)$summary['unknown_cost'] >= 4 && (int)$summary['measured_tokens'] > 0);
    $stream = fopen('php://memory', 'w+');
    AiUsageAudit::exportCsv($stream, '2000-01-01 00:00:00');
    rewind($stream);
    $csv = stream_get_contents($stream);
    fclose($stream);
    $check('CSV includes timestamps, model, request IDs and estimated cost', str_contains($csv, 'started_at,finished_at') && str_contains($csv, 'estimated_usd') && str_contains($csv, 'req_message_fixture'));
    $check('CSV excludes keys, prompts, responses, URLs and raw errors', !str_contains($csv, 'sensitive-') && !str_contains($csv, 'secret.invalid') && !str_contains($csv, 'fixture-not-a-real-key'));
    $check('spreadsheet formula and whitespace guards', AiUsageAudit::csvCell('=1+1') === "'=1+1" && AiUsageAudit::csvCell('  @SUM(1)') === "'  @SUM(1)" && AiUsageAudit::csvCell("\ttext") === "'\ttext");
    AiAccountStatus::record('key_invalid', 'sensitive-provider-error', 'https://secret.invalid');
    $status = json_decode(file_get_contents(AiAccountStatus::path()), true);
    $check('account status no longer persists raw provider errors or unsafe IDs', $status['provider_message'] === '' && $status['request_id'] === '');

    // More than one CSV page, without live data changes.
    for ($i = 0; $i < 505; $i++) {
        $audit->query("INSERT INTO ai_usage_audit (started_at, source, feature, endpoint, model) VALUES (UTC_TIMESTAMP(6), 'cli', 'provider_client', 'messages', 'claude-sonnet-5')");
    }
    $stream = fopen('php://memory', 'w+');
    AiUsageAudit::exportCsv($stream, '2000-01-01 00:00:00');
    rewind($stream);
    $lines = 0;
    while (fgetcsv($stream, 0, ',', '"', '') !== false) $lines++;
    fclose($stream);
    $check('CSV keyset pagination exports every record exactly once', $lines === $count() + 1);

    foreach (['/dashboard', '/dashboard-denied', '/dashboard-suspended', '/dashboard-unavailable', '/dashboard?csv=1&period=month', '/dashboard-denied?csv=1', '/dashboard?csv=1&period=invalid'] as $route) {
        $ch = curl_init($base . $route);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10]);
        $body = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $expectedStatus = str_contains($route, 'denied') || str_contains($route, 'suspended') ? 403 : (str_contains($route, 'unavailable') ? 503 : (str_contains($route, 'invalid') ? 400 : 200));
        $check('HTTP auth and report route ' . $route, $status === $expectedStatus && ($status !== 200 || str_contains($body, str_contains($route, 'csv') ? 'estimated_usd' : 'App AI usage and estimated cost')));
    }

    $audit->query("UPDATE ai_usage_audit SET started_at = '2025-11-04 12:00:00' WHERE id = $id");
    $audit->query("UPDATE ai_usage_audit SET started_at = '2025-11-04 11:59:59' WHERE id = $pending");
    $removed = AiUsageAudit::prune(new DateTimeImmutable('2026-11-04T12:00:00Z'));
    $check('one-year retention is strict at boundary', $removed === 1 && $row($id)['id'] !== null);
    $check('pruning never destroys coverage start', AiUsageAudit::coverage() === $coverage);

    $audit->query("DELETE FROM ai_usage_audit WHERE id = $id");
    $caught = false;
    try { AiUsageAudit::finish($id, 'messages', 'claude-sonnet-5', 200, '', null, false); }
    catch (RuntimeException $e) { $caught = true; }
    $check('missing completion row throws explicitly', $caught);
    $unfinished = AiUsageAudit::start('messages', 'claude-sonnet-5', 'provider_client');
    $audit->query('ALTER TABLE ai_usage_audit DROP COLUMN estimated_usd');
    $caught = false;
    try { AiUsageAudit::finish($unfinished, 'messages', 'claude-sonnet-5', 200, '', ['usage' => $usage], false); }
    catch (RuntimeException $e) { $caught = true; }
    $check('finish DB failure is explicit and leaves durable pending row', $caught && $row($unfinished)['outcome'] === 'pending');
    $audit->query('ALTER TABLE ai_usage_audit DROP COLUMN started_at');
    $caught = false;
    $ch = curl_init($base . '/v1/messages');
    try { AuditedProviderTransport::execute($ch, 'messages', 'claude-sonnet-5'); }
    catch (RuntimeException $e) { $caught = str_contains($e->getMessage(), 'requests are stopped'); }
    $sent = curl_getinfo($ch, CURLINFO_TOTAL_TIME) > 0;
    curl_close($ch);
    $check('audit start failure stops outbound request explicitly', $caught && !$sent);
    $check('live audit count remains unchanged', (int)$db->query('SELECT COUNT(*) AS n FROM ai_usage_audit')->fetch_assoc()['n'] === $liveCount);
} finally {
    if (is_resource($server)) {
        proc_terminate($server);
        foreach ($pipes as $pipe) fclose($pipe);
        proc_close($server);
    }
    $audit->close();
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($files as $file) $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
    rmdir($root);
    $originalState === false ? putenv('AI_STATE_DIR') : putenv('AI_STATE_DIR=' . $originalState);
}
echo "$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
