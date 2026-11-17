<?php
declare(strict_types=1);

session_start();
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../../hoa_kit_db.php';
require_once __DIR__ . '/catalog_deployment.php';

header('Content-Type: application/json');
header('Cache-Control: no-store');
set_time_limit(210);
try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || APP_ENV !== 'development') {
        http_response_code(403);
        throw new RuntimeException('Remote publishing controls are available only on the development installation.');
    }
    $author = requireAuthorCatalogSession($_SESSION);
    requireCatalogDeploymentAdministrator($author);
    if (empty($_SESSION['author_catalog_csrf']) ||
        !hash_equals($_SESSION['author_catalog_csrf'], (string)($_POST['csrf'] ?? ''))) {
        http_response_code(403);
        throw new RuntimeException('Publication confirmation session expired. Reload Publish.');
    }
    $action = (string)($_POST['action'] ?? '');
    $config = catalogRemoteConfiguration();
    if ($action === 'configuration') {
        echo json_encode(['success' => true, 'origin' => $config['origin'], 'available' => $config['available'],
            'message' => $config['available'] ? '' : 'Live publishing needs one-time server credential and private-storage setup. Local catalog publishing remains available.']);
        exit;
    }
    if ($action === 'stage') {
        $template = (string)($_POST['templateName'] ?? '');
        $zip = catalogDeploymentZip($author, $template, $path_authorfiles);
        $hash = hash_file('sha256', $zip);
        if ($hash === false) throw new RuntimeException('Cannot verify the local package ZIP.');
        session_write_close();
        $result = catalogRemoteRequest(['action' => 'stage', 'templateName' => $template], $zip);
        if (($result['status'] ?? '') !== 'ready' || empty($result['releaseId']) || empty($result['confirmation'])) throw new RuntimeException('Remote site did not return a staged release.');
        if (!session_start() || requireAuthorCatalogSession($_SESSION) !== $author ||
            !hash_equals((string)($_SESSION['author_catalog_csrf'] ?? ''), (string)($_POST['csrf'] ?? ''))) {
            throw new RuntimeException('Your login changed during upload. Sign in and prepare a fresh release.');
        }
        requireCatalogDeploymentAdministrator($author);
        $_SESSION['catalog_deployments'][$result['releaseId']] = [
            'author' => $author, 'template' => $template, 'zipHash' => $hash,
            'origin' => $config['origin'], 'confirmation' => $result['confirmation'],
        ];
    } elseif ($action === 'publish' || $action === 'status') {
        $id = (string)($_POST['releaseId'] ?? '');
        $pending = $_SESSION['catalog_deployments'][$id] ?? null;
        if (!$pending || $pending['author'] !== $author || $pending['origin'] !== $config['origin']) {
            throw new RuntimeException('This release is not associated with your current login and destination.');
        }
        if ($action === 'publish') {
            $zip = catalogDeploymentZip($author, $pending['template'], $path_authorfiles);
            $hash = hash_file('sha256', $zip);
            if ($hash === false) throw new RuntimeException('Cannot verify the local package ZIP.');
            if (!hash_equals($pending['zipHash'], $hash)) throw new RuntimeException('The local package changed after staging. Prepare and review the new package.');
        }
        session_write_close();
        $result = catalogRemoteRequest(['action' => $action, 'releaseId' => $id, 'confirmation' => $pending['confirmation']]);
    } else {
        throw new RuntimeException('Unknown publication destination action.');
    }
    echo json_encode($result, JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    error_log('Catalog deployment failed: ' . $error->getMessage());
    if (http_response_code() < 400) http_response_code(409);
    echo json_encode(['success' => false, 'error' => $error->getMessage()]);
}
