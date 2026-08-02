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

// Release the session lock before the subprocess; otherwise every other request
// for this session (file_functions.php, etc.) blocks until this one finishes.
session_write_close();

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

/**
 * PHP_BINARY is not the CLI binary under Apache/FastCGI; php-cgi blocks on stdin.
 */
function resolveCliPhpBinary(): ?string
{
    $candidates = [];

    if (PHP_SAPI === 'cli' && defined('PHP_BINARY') && PHP_BINARY !== '') {
        $candidates[] = PHP_BINARY;
    }
    if (defined('PHP_BINDIR') && PHP_BINDIR !== '') {
        $candidates[] = PHP_BINDIR . '/php';
    }
    foreach (glob('/Applications/MAMP/bin/php/php*/bin/php') ?: [] as $mampPhp) {
        $candidates[] = $mampPhp;
    }
    $candidates[] = '/usr/bin/php';

    foreach ($candidates as $candidate) {
        if (is_string($candidate) && $candidate !== '' && is_executable($candidate)) {
            return $candidate;
        }
    }

    return null;
}

$php = resolveCliPhpBinary();
if ($php === null) {
    echo json_encode([
        'ok' => false,
        'action' => $action,
        'stale' => false,
        'error' => 'No CLI PHP binary available for guide sync'
    ]);
    exit;
}

$command = escapeshellarg($php) . ' ' . escapeshellarg($syncScript);
if ($action === 'status') {
    $command .= ' --dry-run';
}

$output = [];
$exitCode = 0;
exec($command . ' < /dev/null 2>&1', $output, $exitCode);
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
