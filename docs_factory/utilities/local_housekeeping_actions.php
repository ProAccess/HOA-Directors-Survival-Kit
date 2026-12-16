<?php
declare(strict_types=1);

session_start();
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../../hoa_kit_db.php';
require_once __DIR__ . '/local_housekeeping.php';

header('Content-Type: application/json');
header('Cache-Control: no-store');
try {
    if (APP_ENV !== 'development' || PHP_OS_FAMILY !== 'Darwin'
        || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || empty($_SESSION['login'])) {
        http_response_code(403);
        throw new RuntimeException('Local scheduler recovery requires a development Mac and administrator login.');
    }
    $account = \HOAKit\Db::fetchOne('SELECT user_type, is_suspended FROM users WHERE uid = ?', [(int)($_SESSION['uid'] ?? 0)]);
    if (!$account || (int)$account['user_type'] !== USER_TYPE_ADMIN || !empty($account['is_suspended'])
        || empty($_SESSION['local_housekeeping_csrf'])
        || !hash_equals($_SESSION['local_housekeeping_csrf'], (string)($_POST['csrf'] ?? ''))) {
        http_response_code(403);
        throw new RuntimeException('Scheduler confirmation requires an active administrator session. Reload the app.');
    }
    $scheduler = LocalHousekeeping::forCurrentMac();
    $action = $_POST['action'] ?? '';
    if ($action === 'install' && ($_POST['approved'] ?? '') !== '1') {
        throw new RuntimeException('Developer approval is required before installing housekeeping.');
    }
    session_write_close();
    $result = match ($action) {
        'status' => $scheduler->status(),
        'install' => $scheduler->install(),
        default => throw new RuntimeException('Unknown local housekeeping action.'),
    };
    echo json_encode($result, JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    error_log('Local housekeeping recovery failed: ' . $error->getMessage());
    if (http_response_code() < 400) http_response_code(409);
    echo json_encode(['success' => false, 'error' => $error->getMessage()]);
}
