<?php
declare(strict_types=1);

session_start();
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__, 2) . '/vendor/autoload.php';
header('Content-Type: application/json');
header('Cache-Control: no-store');

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        throw new RuntimeException('POST required.');
    }
    if (empty($_SESSION['login']) || (int)($_SESSION['uid'] ?? 0) <= 0) {
        http_response_code(403);
        throw new RuntimeException('Sign in to load profile help.');
    }
    session_write_close();
    $body = file_get_contents('php://input', false, null, 0, 250001);
    if ($body === false || strlen($body) > 250000) {
        throw new InvalidArgumentException('Profile help request is too large.');
    }
    $request = json_decode($body, true, 32, JSON_THROW_ON_ERROR);
    if (!is_array($request) || !is_array($request['expressions'] ?? null) ||
        !is_array($request['values'] ?? null) || !is_array($request['types'] ?? null)) {
        throw new InvalidArgumentException('Expressions, values and field types are required.');
    }
    foreach ($request['types'] as $name => $type) {
        if (!is_string($name) || !is_string($type)) {
            throw new InvalidArgumentException('Field types must be keyed text.');
        }
    }
    $results = (new \HOAKit\FormHelpExpressionEvaluator())->evaluate(
        $request['expressions'], $request['values'], $request['types']
    );
    foreach ($results as $result) {
        if (!$result['success']) {
            error_log('Profile help expression: ' . $result['expression'] . ': ' . strip_tags($result['error']));
        }
    }
    echo json_encode(['success' => true, 'results' => $results], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
} catch (Throwable $error) {
    error_log('Profile help: ' . $error->getMessage());
    if (http_response_code() < 400) {
        http_response_code($error instanceof InvalidArgumentException || $error instanceof JsonException ? 422 : 500);
    }
    echo json_encode(['success' => false, 'error' => $error->getMessage()]);
}
