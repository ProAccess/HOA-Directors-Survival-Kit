<?php

/**
 * Admin User Actions (AJAX)
 *
 * JSON endpoint backing the Site Administration dashboard's User Permissions
 * table (pages/admin.php) - lets Save/Suspend/Delete update in place via
 * fetch() instead of a full-page form POST, so the admin doesn't lose their
 * scroll position in the table after every action.
 *
 * Actions (POST):
 *   update_user_perms   { uid, user_type, enable_author_mode, enable_legal_maint, enable_system_legal_maint }
 *   toggle_suspend_user { uid, new_suspended }
 *   delete_user         { uid }
 */

session_start();
header('Content-Type: application/json');

include_once(__DIR__ . '/../config.php');
include_once(__DIR__ . '/../../hoa_kit_db.php');
require_once(__DIR__ . '/../../vendor/autoload.php');

use HOAKit\Db;

function respond(bool $success, string $message, array $extra = []): void
{
    echo json_encode(array_merge(['success' => $success, 'message' => $message], $extra));
    exit;
}

if (!isset($_SESSION['login']) || !$_SESSION['login']) {
    http_response_code(403);
    respond(false, 'Not authenticated.');
}

// Refresh role from DB to avoid stale-session admin access (mirrors admin.php).
$currentUid = (int)($_SESSION['uid'] ?? 0);
$roleRow = $currentUid > 0 ? Db::fetchOne('SELECT user_type FROM users WHERE uid = ? LIMIT 1', [$currentUid]) : null;
$_SESSION['user_type'] = (int)($roleRow['user_type'] ?? USER_TYPE_USER);
if ($_SESSION['user_type'] !== USER_TYPE_ADMIN) {
    http_response_code(403);
    respond(false, 'Admin access required.');
}

$action = $_POST['action'] ?? '';
$uid = (int)($_POST['uid'] ?? 0);

if ($uid <= 0) {
    respond(false, 'Missing or invalid user id.');
}

if ($action === 'update_user_perms') {
    $user_type = isset($_POST['user_type']) ? (int)$_POST['user_type'] : USER_TYPE_USER;
    if ($user_type < 0) $user_type = 0;
    if ($user_type > 9) $user_type = 9; // Single-digit role code for future expansion.

    $self_role_notice = '';
    if ($uid === $currentUid && $user_type !== USER_TYPE_ADMIN) {
        // Safety guard: prevent admins from demoting their own account.
        $user_type = USER_TYPE_ADMIN;
        $self_role_notice = ' Your own role is locked to admin.';
    }

    $enable_author    = isset($_POST['enable_author_mode']) ? 1 : 0;
    $enable_legal     = isset($_POST['enable_legal_maint']) ? 1 : 0;
    $enable_sys_legal = isset($_POST['enable_system_legal_maint']) ? 1 : 0;

    try {
        Db::transaction(function () use ($enable_author, $enable_legal, $enable_sys_legal, $uid, $user_type) {
            Db::execute(
                'UPDATE user_info SET enable_author_mode=?, enable_legal_maint=?, enable_system_legal_maint=? WHERE uid=?',
                [$enable_author, $enable_legal, $enable_sys_legal, $uid]
            );
            Db::execute('UPDATE users SET user_type=? WHERE uid=?', [$user_type, $uid]);
        });
        respond(true, 'Permissions and role updated for user #' . $uid . ' (user_type=' . $user_type . ').' . $self_role_notice, ['user_type' => $user_type]);
    } catch (Throwable $e) {
        respond(false, 'Unable to update user #' . $uid . ': ' . $e->getMessage());
    }
}

if ($action === 'toggle_suspend_user') {
    if ($uid === $currentUid) {
        respond(false, 'You cannot suspend your own account.');
    }
    $newSuspended = !empty($_POST['new_suspended']) ? 1 : 0;
    Db::execute('UPDATE users SET is_suspended=? WHERE uid=?', [$newSuspended, $uid]);
    respond(
        true,
        $newSuspended
            ? 'User #' . $uid . ' has been suspended and can no longer log in.'
            : 'User #' . $uid . ' has been reactivated.',
        ['is_suspended' => $newSuspended]
    );
}

if ($action === 'delete_user') {
    if ($uid === $currentUid) {
        respond(false, 'You cannot delete your own account.');
    }
    try {
        Db::transaction(function () use ($uid) {
            foreach (['password_resets', 'user_info'] as $relatedTable) {
                Db::execute("DELETE FROM {$relatedTable} WHERE uid=?", [$uid]);
            }
            Db::execute('DELETE FROM users WHERE uid=?', [$uid]);
        });
        respond(true, 'User #' . $uid . ' has been permanently deleted.');
    } catch (Throwable $e) {
        respond(false, 'Unable to delete user #' . $uid . ': ' . $e->getMessage());
    }
}

respond(false, 'Unknown action.');
