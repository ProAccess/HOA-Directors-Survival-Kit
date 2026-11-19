<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../../hoa_kit_db.php';
require_once __DIR__ . '/catalog_deployment.php';

use HOAKit\CatalogPackageImport;

header('Content-Type: application/json');
header('Cache-Control: no-store');
set_time_limit(180);
try {
    if (APP_ENV !== 'production' || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        http_response_code(403);
        throw new RuntimeException('Remote catalog import is available only on the production site via POST.');
    }
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    $forwardedHttps = in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true) &&
        ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    if (!$https && !$forwardedHttps) {
        http_response_code(403);
        throw new RuntimeException('HTTPS is required for remote catalog import.');
    }
    $header = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? '');
    if ($header === '') $header = (string)($_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
    if ($header === '') {
        foreach (getallheaders() as $name => $value) {
            if (strcasecmp($name, 'Authorization') === 0) {
                $header = $value;
                break;
            }
        }
    }
    try {
        $author = requireCatalogImportAuthor($header);
    } catch (Throwable $error) {
        http_response_code(403);
        throw $error;
    }
    $import = new CatalogPackageImport((string)getenv('CATALOG_IMPORT_PRIVATE_DIR'), $author, $path_publications);
    $action = $_POST['action'] ?? '';
    if ($action === 'stage') {
        $upload = $_FILES['package'] ?? [];
        if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name'] ?? '')) {
            throw new RuntimeException('Package upload failed. Check server upload limits and try again.');
        }
        $result = $import->stage($upload['tmp_name'], (string)($_POST['templateName'] ?? ''));
    } elseif ($action === 'publish') {
        $result = $import->publish((string)($_POST['releaseId'] ?? ''), (string)($_POST['confirmation'] ?? ''), catalogDeploymentHiddenChoice($_POST));
    } elseif ($action === 'status') {
        $result = $import->status((string)($_POST['releaseId'] ?? ''));
    } else {
        throw new RuntimeException('Unknown remote catalog import action.');
    }
    echo json_encode($result, JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    error_log('Remote catalog import failed: ' . $error->getMessage());
    if (http_response_code() < 400) http_response_code(409);
    echo json_encode(['success' => false, 'error' => $error->getMessage()]);
}
