<?php

// Never active on Apache/production. Each dashboard request shadows live tables with connection-local fixtures.
if (PHP_SAPI !== 'cli-server' || getenv('AI_AUDIT_FIXTURE') !== '1') {
    http_response_code(404);
    exit;
}
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($path === '/css/bootstrap.min.css') return false;
if ($path === '/ready') {
    echo 'ready';
    return;
}
if (str_starts_with($path, '/dashboard')) {
    chdir(dirname(__DIR__, 3));
    session_save_path(getenv('AI_STATE_DIR'));
    session_name('AI_USAGE_FIXTURE');
    putenv('AI_API_KEY=fixture-not-a-real-key');
    require_once 'vendor/autoload.php';
    require_once 'docs_factory/config.php';
    $db = \HOAKit\Db::connection();
    foreach (['0007_ai_usage_audit.sql', '0008_ai_usage_audit_coverage.sql'] as $file) {
        $db->query(str_replace('CREATE TABLE ', 'CREATE TEMPORARY TABLE ', file_get_contents('migrations/' . $file)));
    }
    $db->query('CREATE TEMPORARY TABLE users (uid INT PRIMARY KEY, user_type INT, is_suspended INT)');
    $role = $path === '/dashboard-denied' ? USER_TYPE_USER : USER_TYPE_ADMIN;
    $suspended = $path === '/dashboard-suspended' ? 1 : 0;
    $db->query("INSERT INTO users VALUES (991, $role, $suspended)");
    (new ReflectionProperty(\HOAKit\AI\AiUsageAudit::class, 'connection'))->setValue(null, $db);
    $_SESSION = ['login' => true, 'uid' => 991, 'last_activity' => time(), 'user_type' => USER_TYPE_ADMIN];
    $id = \HOAKit\AI\AiUsageAudit::start('messages', 'claude-sonnet-5', 'provider_client');
    \HOAKit\AI\AiUsageAudit::finish($id, 'messages', 'claude-sonnet-5', 200, 'req_fixture', ['usage' => ['input_tokens' => 100, 'output_tokens' => 20]], false);
    \HOAKit\AI\AiUsageAudit::start('messages', 'claude-sonnet-5', 'provider_client');
    if ($path === '/dashboard-unavailable') $db->query('ALTER TABLE ai_usage_audit DROP COLUMN estimated_usd');
    require 'pages/admin_ai_usage.php';
    return;
}
if ($path === '/v1/models') {
    header('Content-Type: application/json');
    header('request-id: req_catalog_fixture');
    echo '{"data":[]}';
    return;
}
if ($path === '/v1/messages') {
    header('Content-Type: application/json');
    header('request-id: req_message_fixture');
    $payload = json_decode(file_get_contents('php://input'), true);
    $marker = $payload['messages'][0]['content'] ?? '';
    if (str_contains($payload['model'] ?? '', 'missing')) {
        http_response_code(404);
        echo '{"error":{"type":"not_found_error","message":"model: missing"}}';
        return;
    }
    if ($marker === 'failure') {
        http_response_code(429);
        echo '{"error":{"message":"sensitive-provider-error https://example.invalid/?secret=fixture"}}';
        return;
    }
    if ($marker === 'invalid') {
        echo 'not json';
        return;
    }
    $stop = isset($payload['tools']) && count($payload['messages']) === 1 ? 'pause_turn' : 'end_turn';
    echo json_encode([
        'model' => $payload['model'],
        'stop_reason' => $stop,
        'content' => [['type' => 'text', 'text' => 'sensitive-response-fixture']],
        'usage' => [
            'input_tokens' => 100, 'output_tokens' => 20,
            'cache_creation_input_tokens' => 40, 'cache_read_input_tokens' => 60,
            'server_tool_use' => ['web_search_requests' => 2],
        ],
    ]);
    return;
}
http_response_code(404);
