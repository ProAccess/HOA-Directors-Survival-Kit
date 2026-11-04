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
require_once(__DIR__ . '/author_publication.php');

header('Content-Type: application/json');

use HOAKit\Db;

// Verify this is a POST request
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
    exit;
}

// Get parameters
$action = $_POST['action'] ?? '';

try {
    $authorId = requireAuthorCatalogSession($_SESSION);
    if (empty($_SESSION['author_catalog_csrf']) || !hash_equals($_SESSION['author_catalog_csrf'], (string)($_POST['csrf'] ?? ''))) {
        throw new RuntimeException('Your confirmation session expired. Reload Publish and try again.');
    }
} catch (Throwable $e) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    exit;
}

if (in_array($action, ['authorStatus', 'authorPreview', 'withdraw', 'restore', 'remove'], true)) {
    try {
        if ($action === 'authorStatus') {
            $entries = Db::fetchAll(
                'SELECT p.*, ui.enable_publishing FROM publications p JOIN user_info ui ON ui.uid = p.pub_author_ID WHERE p.pub_author_ID = ? ORDER BY p.pub_id',
                [$authorId]
            );
            foreach ($entries as &$entry) {
                $entry['catalog_status'] = catalogEntryStatus($entry, $path_publications);
                $entry['frozen'] = activeCatalogRetirement($authorId, (string)$entry['pub_template_folder']) !== null;
            }
            unset($entry);
            echo json_encode(['success' => true, 'entries' => $entries]);
        } else {
            $pubId = (int)($_POST['pub_id'] ?? 0);
            $folder = (string)($_POST['templateName'] ?? '');
            if ($action === 'authorPreview') {
                $preview = authorCatalogPreview($authorId, $pubId, $folder);
                echo json_encode(['success' => true, 'entries' => $preview['entries'], 'confirmation' => $preview['confirmation'],
                    'frozen' => activeCatalogRetirement($authorId, $folder) !== null]);
            } else {
                changeAuthorCatalogEntry($authorId, $pubId, $folder, $action, (string)($_POST['confirmation'] ?? ''), $path_authorfiles, $path_publications);
                echo json_encode(['success' => true, 'message' => $action === 'remove'
                    ? 'The published catalog entries and their related files have been removed. Your original development template files remain untouched and safe. Documents users have already created are not changed.'
                    : ($action === 'restore' ? 'The selected entry is no longer hidden by you. Any administrator restrictions still apply.' : 'The selected entry is now hidden in the catalog. Other entries are unchanged. Use Show in catalog to make it available again.')]);
            }
        }
    } catch (Throwable $e) {
        http_response_code(409);
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

if ($action === 'checkExistingPublication') {
    // Check if this author already has this publication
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
