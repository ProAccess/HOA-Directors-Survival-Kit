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
    session_write_close();
    $body = file_get_contents('php://input', false, null, 0, 250001);
    if ($body === false || strlen($body) > 250000) {
        throw new InvalidArgumentException('Profile validation request is too large.');
    }
    $request = json_decode($body, true, 32, JSON_THROW_ON_ERROR);
    if (!is_array($request) || !isset($request['values']) || !is_array($request['values']) ||
        array_diff(array_keys($request), ['values'])) {
        throw new InvalidArgumentException('A profile value snapshot is required.');
    }
    $definitionText = file_get_contents(dirname(__DIR__) . '/formfields.json');
    if ($definitionText === false) {
        throw new RuntimeException('Profile field definitions are unavailable.');
    }
    try {
        $definitions = json_decode($definitionText, true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $error) {
        throw new RuntimeException('Profile field definitions are invalid.', 0, $error);
    }
    if (!is_array($definitions)) {
        throw new RuntimeException('Profile field definitions are invalid.');
    }
    $results = (new \HOAKit\ProfileValidationRequest())->evaluate($definitions, $request['values']);
    foreach ($results as $name => $result) {
        if ($result['status'] === 'error') {
            error_log("Profile validation failed for field $name.");
        }
    }
    echo json_encode(['success' => true, 'results' => $results], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
} catch (Throwable $error) {
    error_log('Profile validation: ' . $error->getMessage());
    if (http_response_code() < 400) {
        http_response_code($error instanceof InvalidArgumentException || $error instanceof JsonException ? 422 : 500);
    }
    echo json_encode(['success' => false, 'error' => $error->getMessage()], JSON_INVALID_UTF8_SUBSTITUTE);
}
