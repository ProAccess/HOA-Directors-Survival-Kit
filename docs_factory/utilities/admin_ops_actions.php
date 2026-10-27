<?php

/**
 * Admin Server Operations (AJAX)
 *
 * JSON endpoint behind the Site Administration dashboard's Backups & Server Health,
 * Restore Files, and Recent Errors panels. It only files requests for the server job
 * service and reads results (see server_ops.php); it never runs anything itself.
 *
 * Actions (POST):
 *   status                         status, recent errors, recent jobs
 *   submit { job, ...params }      queue refresh_status | backup_now | verify | test_alert
 *                                  | list_files { assn_id, snapshot }
 *                                  | restore { assn_id, snapshot, path, mode, confirm_replace }
 *   job { id }                     one job, including its result
 */

session_start();
header('Content-Type: application/json');

include_once(__DIR__ . '/../config.php');
include_once(__DIR__ . '/../../hoa_kit_db.php');
require_once(__DIR__ . '/../../vendor/autoload.php');
require_once(__DIR__ . '/server_ops.php');

use HOAKit\Db;

function respondOps(bool $success, string $message, array $extra = []): void
{
    echo json_encode(array_merge(['success' => $success, 'message' => $message], $extra));
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    respondOps(false, 'POST required.');
}
if (!isset($_SESSION['login']) || !$_SESSION['login']) {
    http_response_code(403);
    respondOps(false, 'Not authenticated.');
}

// Refresh role from DB to avoid stale-session admin access (mirrors admin.php).
$currentUid = (int)($_SESSION['uid'] ?? 0);
$roleRow = $currentUid > 0 ? Db::fetchOne('SELECT u.user_type, u.login_email FROM users u WHERE u.uid = ? LIMIT 1', [$currentUid]) : null;
$_SESSION['user_type'] = (int)($roleRow['user_type'] ?? USER_TYPE_USER);
if ($_SESSION['user_type'] !== USER_TYPE_ADMIN) {
    http_response_code(403);
    respondOps(false, 'Admin access required.');
}

$action = (string)($_POST['action'] ?? '');

if ($action === 'status') {
    respondOps(true, '', [
        'available' => opsAvailable(),
        'status' => opsReadJson(opsDir() . '/status/status.json'),
        'errors' => opsReadJson(opsDir() . '/status/errors.json'),
        'jobs' => opsRecentJobs(),
    ]);
}

if ($action === 'job') {
    respondOps(true, '', ['job' => opsJob((string)($_POST['id'] ?? ''))]);
}

if ($action === 'submit') {
    $job = (string)($_POST['job'] ?? '');
    if ($job === 'restore' && ($_POST['mode'] ?? '') === 'replace' && ($_POST['confirm_replace'] ?? '') !== '1') {
        respondOps(false, 'Replacing files requires confirmation.');
    }
    $requestedBy = trim((string)($roleRow['login_email'] ?? '')) ?: "user #{$currentUid}";
    try {
        $id = opsSubmit($job, $_POST, $requestedBy);
    } catch (InvalidArgumentException $e) {
        respondOps(false, $e->getMessage());
    }
    respondOps(true, 'Queued.', ['id' => $id]);
}

respondOps(false, 'Unknown action.');
