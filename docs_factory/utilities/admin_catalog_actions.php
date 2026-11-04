<?php

/**
 * Admin Catalog Actions (AJAX)
 *
 * JSON endpoint behind the Site Administration dashboard's Template Catalog table
 * (pages/admin.php). Changes only administrator settings; titles, files, and type
 * come from the author's template and are refreshed by catalog submission.
 * Deletion can remove an entry or its entire distributed package.
 *
 * Actions (POST):
 *   update_catalog_entry { pub_id, enabled (0|1), pin_order (blank = not featured, 1-999) }
 *   preview_catalog_deletion { pub_id, csrf }
 *   delete_catalog_entry { pub_id, csrf, scope (entry|package), confirmation }
 */

session_start();
header('Content-Type: application/json');

include_once(__DIR__ . '/../config.php');
include_once(__DIR__ . '/../../hoa_kit_db.php');
require_once(__DIR__ . '/../../vendor/autoload.php');
require_once(__DIR__ . '/publication_catalog.php');

use HOAKit\Db;

function respondCatalog(bool $success, string $message, array $extra = []): void
{
    echo json_encode(array_merge(['success' => $success, 'message' => $message], $extra));
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    respondCatalog(false, 'POST required.');
}
if (!isset($_SESSION['login']) || !$_SESSION['login']) {
    http_response_code(403);
    respondCatalog(false, 'Not authenticated.');
}

// Refresh role from DB to avoid stale-session admin access (mirrors admin.php).
$currentUid = (int)($_SESSION['uid'] ?? 0);
$roleRow = $currentUid > 0 ? Db::fetchOne('SELECT user_type FROM users WHERE uid = ? LIMIT 1', [$currentUid]) : null;
$_SESSION['user_type'] = (int)($roleRow['user_type'] ?? USER_TYPE_USER);
if ($_SESSION['user_type'] !== USER_TYPE_ADMIN) {
    http_response_code(403);
    respondCatalog(false, 'Admin access required.');
}

$action = (string)($_POST['action'] ?? '');
if (in_array($action, ['preview_catalog_deletion', 'delete_catalog_entry'], true)) {
    if (empty($_SESSION['catalog_csrf']) || !hash_equals($_SESSION['catalog_csrf'], (string)($_POST['csrf'] ?? ''))) {
        http_response_code(403);
        respondCatalog(false, 'Your confirmation session expired. Reload the dashboard.');
    }
    try {
        $pubId = (int)($_POST['pub_id'] ?? 0);
        if ($action === 'preview_catalog_deletion') {
            $preview = catalogDeletionPreview($pubId);
            $entry = $preview['entry'];
            respondCatalog(true, 'Review the deletion scope.', [
                'title' => $entry['pub_title'],
                'folder' => 'authors/' . (int)$entry['pub_author_ID'] . '/templates/' . $entry['pub_template_folder'],
                'entries' => array_map(static fn(array $row): array => [
                    'id' => (int)$row['pub_id'], 'title' => $row['pub_title'], 'file' => $row['pub_filename'],
                ], $preview['entries']),
                'package_allowed' => $preview['package_allowed'],
                'confirmation' => $preview['confirmation'],
            ]);
        }
        $result = deleteCatalogPublication($pubId, (string)($_POST['scope'] ?? ''), (string)($_POST['confirmation'] ?? ''), $path_publications);
        error_log('Catalog deletion by admin ' . $currentUid . ': ' . json_encode($result['deleted_ids']));
        respondCatalog(true, 'Deleted ' . count($result['deleted_ids']) . ' catalog entry/entries. Publishing history was preserved.', $result);
    } catch (InvalidArgumentException $e) {
        respondCatalog(false, $e->getMessage());
    } catch (Throwable $e) {
        error_log('admin_catalog_actions deletion: ' . $e->getMessage());
        http_response_code(500);
        respondCatalog(false, 'Deletion failed. Refresh the dashboard before retrying; see the server error log for details.');
    }
}
if ($action !== 'update_catalog_entry') {
    respondCatalog(false, 'Unknown action.');
}

$pubId = (int)($_POST['pub_id'] ?? 0);
$enabledRaw = (string)($_POST['enabled'] ?? '');
$pinRaw = trim((string)($_POST['pin_order'] ?? ''));
if ($pubId <= 0 || !in_array($enabledRaw, ['0', '1'], true)) {
    respondCatalog(false, 'Missing or invalid catalog entry.');
}
if ($pinRaw !== '' && !ctype_digit($pinRaw)) {
    respondCatalog(false, 'Featured position must be a whole number from 1 to 999, or blank.');
}
$pinOrder = $pinRaw === '' ? null : (int)$pinRaw;

try {
    if (!updateCatalogAdminSettings($pubId, $enabledRaw === '1', $pinOrder)) {
        respondCatalog(false, "Catalog entry #{$pubId} no longer exists.");
    }
} catch (InvalidArgumentException $e) {
    respondCatalog(false, $e->getMessage());
} catch (Throwable $e) {
    error_log('admin_catalog_actions: ' . $e->getMessage());
    respondCatalog(false, "Unable to update catalog entry #{$pubId}.");
}

$entry = fetchCatalogEntriesForAdmin($pubId)[0];
$status = catalogEntryStatus($entry, $path_publications);
respondCatalog(true, "Saved catalog entry #{$pubId}. " . $status['reason'], [
    'enabled' => (int)$entry['pub_enable'],
    'pin_order' => $entry['pub_pin_order'] === null ? null : (int)$entry['pub_pin_order'],
    'listed' => $status['listed'],
    'status' => $status['reason'],
]);
