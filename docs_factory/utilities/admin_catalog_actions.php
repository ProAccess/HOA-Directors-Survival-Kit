<?php

/**
 * Admin Catalog Actions (AJAX)
 *
 * JSON endpoint behind the Site Administration dashboard's Template Catalog table
 * (pages/admin.php). Changes only administrator settings; titles, files, and type
 * come from the author's template and are refreshed by catalog submission.
 * Retirement always affects the entire author/template package.
 *
 * Actions (POST):
 *   update_catalog_entry { pub_id, csrf, enabled (0|1), pin_order (blank = not featured, 1-999) }
 *   update_catalog_toggle { pub_id, csrf, setting (shown|featured), value (0|1), expected (0|1) }
 *   preview_catalog_deletion { pub_id, csrf }
 *   retire_catalog_package { pub_id, csrf, scope (unpublish|delete), confirmation }
 *   cancel_retirement / retry_retirement { retirement_id, csrf }
 */

session_start();
header('Content-Type: application/json');

include_once(__DIR__ . '/../config.php');
include_once(__DIR__ . '/../../hoa_kit_db.php');
require_once(__DIR__ . '/../../vendor/autoload.php');
require_once(__DIR__ . '/publication_catalog.php');
require_once(__DIR__ . '/publication_retirement.php');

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
$roleRow = $currentUid > 0 ? Db::fetchOne('SELECT user_type, is_suspended FROM users WHERE uid = ? LIMIT 1', [$currentUid]) : null;
$_SESSION['user_type'] = empty($roleRow['is_suspended']) ? (int)($roleRow['user_type'] ?? USER_TYPE_USER) : USER_TYPE_USER;
if ($_SESSION['user_type'] !== USER_TYPE_ADMIN) {
    http_response_code(403);
    respondCatalog(false, 'Admin access required.');
}

$action = (string)($_POST['action'] ?? '');
if (empty($_SESSION['catalog_csrf']) || !hash_equals($_SESSION['catalog_csrf'], (string)($_POST['csrf'] ?? ''))) {
    http_response_code(403);
    respondCatalog(false, 'Your confirmation session expired. Reload the dashboard.');
}
if ($action === 'catalog_revision') {
    try {
        respondCatalog(true, 'Catalog revision retrieved.', [
            'revision' => catalogDashboardRevision(catalogDashboardEntries($path_publications)),
        ]);
    } catch (Throwable $e) {
        error_log('admin_catalog_actions revision: ' . $e->getMessage());
        http_response_code(500);
        respondCatalog(false, 'Unable to check for catalog changes.');
    }
}
if ($action === 'update_catalog_toggle') {
    try {
        $pubId = (int)($_POST['pub_id'] ?? 0);
        $setting = (string)($_POST['setting'] ?? '');
        $value = (string)($_POST['value'] ?? '');
        $expected = (string)($_POST['expected'] ?? '');
        if ($pubId <= 0 || !in_array($value, ['0', '1'], true) || !in_array($expected, ['0', '1'], true)) {
            throw new InvalidArgumentException('Invalid catalog setting.');
        }
        updateCatalogAdminToggle($pubId, $setting, $value === '1', $expected === '1');
        $entry = fetchCatalogEntriesForAdmin($pubId)[0] ?? null;
        if ($entry === null) {
            throw new RuntimeException('The catalog entry was removed after the update.');
        }
        $status = catalogEntryStatus($entry, $path_publications);
        respondCatalog(true, 'Catalog setting saved.', [
            'enabled' => (int)$entry['pub_enable'],
            'author_withdrawn' => (bool)$entry['pub_author_withdrawn'],
            'pin_order' => $entry['pub_pin_order'] === null ? null : (int)$entry['pub_pin_order'],
            'listed' => $status['listed'],
            'status' => $status['reason'],
        ]);
    } catch (InvalidArgumentException $e) {
        respondCatalog(false, $e->getMessage());
    } catch (Throwable $e) {
        error_log('admin_catalog_actions toggle: ' . $e->getMessage());
        http_response_code(500);
        respondCatalog(false, 'Unable to save the catalog setting. Reload the dashboard to confirm its current state.');
    }
}
if ($action === 'reorder_catalog') {
    try {
        $ids = json_decode((string)($_POST['ids'] ?? ''), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($ids) || !array_is_list($ids)) {
            throw new InvalidArgumentException('Invalid catalog ordering.');
        }
        $version = reorderCatalogSection((string)($_POST['kind'] ?? ''), $ids, (string)($_POST['version'] ?? ''));
        respondCatalog(true, 'Catalog order saved.', ['version' => $version]);
    } catch (JsonException $e) {
        respondCatalog(false, 'Invalid catalog ordering. Reload the dashboard and try again.');
    } catch (InvalidArgumentException $e) {
        respondCatalog(false, $e->getMessage());
    } catch (Throwable $e) {
        error_log('admin_catalog_actions reorder: ' . $e->getMessage());
        http_response_code(500);
        respondCatalog(false, 'Unable to save catalog order. Reload the dashboard and try again.');
    }
}
if (in_array($action, ['preview_catalog_deletion', 'retire_catalog_package', 'cancel_retirement', 'retry_retirement'], true)) {
    try {
        $pubId = (int)($_POST['pub_id'] ?? 0);
        if ($action === 'preview_catalog_deletion') {
            $preview = catalogDeletionPreview($pubId);
            $entry = $preview['entry'];
            respondCatalog(true, 'Review all entries sharing this package.', [
                'title' => $entry['pub_title'],
                'folder' => 'authors/' . (int)$entry['pub_author_ID'] . '/templates/' . $entry['pub_template_folder'],
                'entries' => array_map(static fn(array $row): array => [
                    'id' => (int)$row['pub_id'], 'title' => $row['pub_title'], 'file' => $row['pub_filename'],
                ], $preview['entries']),
                'package_allowed' => $preview['package_allowed'],
                'confirmation' => $preview['confirmation'],
            ]);
        }
        $id = (int)($_POST['retirement_id'] ?? 0);
        if ($action === 'cancel_retirement') {
            cancelCatalogRetirement($id, $currentUid);
            respondCatalog(true, 'Retirement canceled. Previous visibility settings restored; author permissions and file availability still apply.');
        }
        if ($action === 'retire_catalog_package') {
            $id = beginCatalogRetirement($pubId, (string)($_POST['scope'] ?? ''), (string)($_POST['confirmation'] ?? ''), $currentUid);
        }
        $job = Db::fetchOne('SELECT * FROM publication_retirements WHERE id = ?', [$id]);
        if (!$job) throw new InvalidArgumentException('Unknown retirement.');
        catalogAuthorLock((int)$job['author_id']);
        $job = Db::fetchOne('SELECT * FROM publication_retirements WHERE id = ?', [$id]);
        if (!$job['active']) throw new InvalidArgumentException('This retirement is no longer active.');
        if ($action === 'retry_retirement' && !in_array($job['status'], ['preparing', 'notification_failed', 'unpublishing', 'cleanup_failed', 'cleaning'], true)) {
            throw new InvalidArgumentException('This retirement is pending normally and does not need a retry.');
        }
        $private = '';
        if ($job['operation'] === 'delete') {
            try {
                $private = catalogRetirementPrivateRoot();
            } catch (Throwable $e) {
                catalogRetirementError($id, $job['cleanup_started_at'] === null ? 'notification_failed' : 'cleanup_failed', $e);
                throw $e;
            }
        }
        if ($job['operation'] === 'delete' && $job['cleanup_started_at'] === null) {
            notifyCatalogRetirement($id, $path_authorfiles, $private, (string)getenv('CATALOG_RETIREMENT_BASE_URL'));
            respondCatalog(true, 'Archive verified and warning email accepted. The 60-day download and 62-day cleanup countdown has started.');
        }
        cleanupCatalogRetirement($id, $path_authorfiles, $path_publications, $private);
        respondCatalog(true, 'Package unpublished/cleaned up. All related catalog entries removed; user documents and publishing history preserved.');
    } catch (InvalidArgumentException $e) {
        respondCatalog(false, $e->getMessage());
    } catch (Throwable $e) {
        error_log('admin_catalog_actions retirement: ' . $e->getMessage());
        http_response_code(500);
        respondCatalog(false, 'Retirement failed: ' . $e->getMessage() . ' Reload the dashboard to review its durable status.');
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
} catch (RuntimeException $e) {
    respondCatalog(false, $e->getMessage());
} catch (Throwable $e) {
    error_log('admin_catalog_actions: ' . $e->getMessage());
    respondCatalog(false, "Unable to update catalog entry #{$pubId}.");
}

$entry = fetchCatalogEntriesForAdmin($pubId)[0];
$status = catalogEntryStatus($entry, $path_publications);
respondCatalog(true, "Saved catalog entry #{$pubId}. " . $status['reason'], [
    'enabled' => (int)$entry['pub_enable'],
    'author_withdrawn' => (bool)$entry['pub_author_withdrawn'],
    'pin_order' => $entry['pub_pin_order'] === null ? null : (int)$entry['pub_pin_order'],
    'listed' => $status['listed'],
    'status' => $status['reason'],
]);
