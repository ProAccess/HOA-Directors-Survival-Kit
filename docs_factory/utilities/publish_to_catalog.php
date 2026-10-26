<?php

/**
 * Publish Template to Catalog (Package & Publish endpoint)
 *
 * checkExistingPublication: reports whether the author already has catalog entries for a template.
 * publishToCatalog: submits the author's package via submitTemplateToCatalog() (catalog_submission.php).
 */

session_start();
require_once(__DIR__ . '/../config.php');
require_once(__DIR__ . '/../../hoa_kit_db.php');
require_once(__DIR__ . '/../../vendor/autoload.php');
require_once(__DIR__ . '/catalog_submission.php');

use HOAKit\Db;

// Verify this is a POST request
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
    exit;
}

// Get parameters
$action = $_POST['action'] ?? '';

if ($action === 'checkExistingPublication') {
    // Check if this author already has this publication
    $authorId = isset($_POST['authorId']) ? (int)$_POST['authorId'] : 0;
    $templateName = trim($_POST['templateName'] ?? '');

    if (empty($authorId) || empty($templateName)) {
        echo json_encode([
            'success' => false,
            'error' => 'Missing required parameters'
        ]);
        exit;
    }

    if (!isSafeCatalogFolderName($templateName)) {
        echo json_encode(['success' => false, 'error' => 'Invalid template folder name.']);
        exit;
    }

    $rows = findCatalogPublicationsForTemplate($authorId, $templateName);
    $destPath = $path_publications . 'authors/' . $authorId . '/templates/' . $templateName;
    echo json_encode([
        'success' => true,
        'exists' => count($rows) > 0,
        'folderExists' => is_dir($destPath),
        'destPath' => $destPath,
        'publicationTitle' => $rows[0]['pub_title'] ?? null,
        'matches' => count($rows),
    ]);
    exit;
} elseif ($action === 'publishToCatalog') {
    $authorId = isset($_POST['authorId']) ? (int)$_POST['authorId'] : 0;
    $templateName = trim($_POST['templateName'] ?? '');

    error_log("📚 publishToCatalog: authorId={$authorId}, templateName={$templateName}");

    if (empty($authorId) || empty($templateName)) {
        echo json_encode([
            'success' => false,
            'error' => 'Missing required parameters: authorId or templateName'
        ]);
        exit;
    }

    try {
        $response = submitTemplateToCatalog($authorId, $templateName, $path_authorfiles, $path_publications);
        error_log("📚 Published: " . ($response['published'] ? 'Yes' : 'No (disabled)') . " - " . $response['message']);
        echo json_encode($response);
    } catch (Throwable $e) {
        error_log("❌ Exception during publication: " . $e->getMessage());
        echo json_encode([
            'success' => false,
            'error' => 'Publication failed: ' . $e->getMessage()
        ]);
    }
} else {
    echo json_encode([
        'success' => false,
        'error' => 'Unknown action: ' . $action
    ]);
}
