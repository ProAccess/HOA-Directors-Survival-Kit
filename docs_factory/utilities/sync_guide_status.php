<?php

/**
 * Guide sync status/sync wrapper for the HOA_Directors_Survival_Kit template.
 *
 * Actions:
 * - status: run sync_guides_to_templates.php --dry-run and report whether the
 *   Documentation guide sources are stale relative to the template copies.
 * - sync: run sync_guides_to_templates.php for real and report the summary.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config.php';

header('Content-Type: application/json');

if (!isset($_SESSION['login']) || !$_SESSION['login']) {
    http_response_code(403);
    echo json_encode([
        'ok' => false,
        'error' => 'Not authenticated'
    ]);
    exit;
}

if (!isset($_SESSION['is_author_mode']) || !$_SESSION['is_author_mode']) {
    http_response_code(403);
    echo json_encode([
        'ok' => false,
        'error' => 'Author mode required'
    ]);
    exit;
}

$raw = file_get_contents('php://input');
$input = json_decode($raw ?: '[]', true);
if (!is_array($input)) {
    $input = [];
}

$action = (string)($input['action'] ?? '');
if (!in_array($action, ['status', 'sync'], true)) {
    http_response_code(400);
    echo json_encode([
        'ok' => false,
        'error' => 'Invalid action'
    ]);
    exit;
}

$syncScript = __DIR__ . '/sync_guides_to_templates.php';
if (!is_file($syncScript)) {
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'error' => 'sync_guides_to_templates.php not found'
    ]);
    exit;
}

$php = PHP_BINARY ?: 'php';
$command = escapeshellarg($php) . ' ' . escapeshellarg($syncScript);
if ($action === 'status') {
    $command .= ' --dry-run';
}

$output = [];
$exitCode = 0;
exec($command . ' 2>&1', $output, $exitCode);
$text = implode("\n", $output);

$summary = [
    'created' => 0,
    'updated' => 0,
    'unchanged' => 0,
    'failed' => 0,
];

if (preg_match('/(?:Dry run:\s*)?(?<created>\d+) created, (?<updated>\d+) updated, (?<unchanged>\d+) unchanged, (?<failed>\d+) failed\./m', $text, $matches)) {
    $summary = [
        'created' => (int)$matches['created'],
        'updated' => (int)$matches['updated'],
        'unchanged' => (int)$matches['unchanged'],
        'failed' => (int)$matches['failed'],
    ];
}

$result = [
    'ok' => $exitCode === 0,
    'action' => $action,
    'summary' => $summary,
    'rawExitCode' => $exitCode,
];

if ($action === 'status') {
    $result['stale'] = (($summary['created'] ?? 0) + ($summary['updated'] ?? 0)) > 0;
}

if ($exitCode !== 0) {
    $result['error'] = trim($text) !== '' ? trim($text) : 'Sync command failed';
    http_response_code(500);
}

echo json_encode($result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
