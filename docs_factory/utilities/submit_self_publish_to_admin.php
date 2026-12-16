<?php

/**
 * Self-Publish Admin Notifier
 *
 * Sends a simple notification to the configured admin email when an approved
 * publisher self-publishes a document.
 */

ob_start();
set_time_limit(60);

session_start();
require_once __DIR__ . '/request_context.php';
initializeHoaRequestContext();

header('Content-Type: application/json');

if (!isset($_SESSION['login']) || empty($_SESSION['login'])) {
    ob_end_clean();
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Not authenticated']);
    exit;
}

if (!hoaIsAuthorMode()) {
    ob_end_clean();
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Author mode required']);
    exit;
}

require_once(__DIR__ . '/../config.php');
require_once(__DIR__ . '/../../hoa_kit_db.php');
require_once(__DIR__ . '/../../vendor/autoload.php');
require_once(__DIR__ . '/email.php'); // send_app_email() helper

use HOAKit\Db;

ob_end_clean();

try {
    $action = $_POST['action'] ?? '';
    if ($action !== 'selfPublishNotice') {
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
        exit;
    }

    $authorId = (int)($_POST['authorId'] ?? ($_SESSION['uid'] ?? 0));
    $publicationName = trim((string)($_POST['publicationName'] ?? ''));
    require_once __DIR__ . '/publication_retirement.php';
    assertCatalogTemplateWritable($authorId, $publicationName);

    if ($authorId <= 0 || $publicationName === '') {
        echo json_encode(['success' => false, 'message' => 'Missing required parameters']);
        exit;
    }

    $user = Db::fetchOne('SELECT email_author, enable_publishing FROM user_info WHERE uid = ?', [$authorId]);

    if (!is_array($user)) {
        echo json_encode(['success' => false, 'message' => 'User not found']);
        exit;
    }

    if (empty($user['enable_publishing']) || $user['enable_publishing'] == 0) {
        echo json_encode(['success' => false, 'message' => 'Publishing privileges not enabled']);
        exit;
    }

    $authorEmail = trim((string)($user['email_author'] ?? ''));
    if ($authorEmail === '') {
        echo json_encode(['success' => false, 'message' => 'Author email not found']);
        exit;
    }

    $subject = 'SELF-PUBLISHED - HOA Kit document: ' . $publicationName . '; ' . $authorEmail;
    $message = 'An approved publisher has submitted a document entitled: ' . $publicationName . "\n";
    $message .= "Author's e-mail: " . $authorEmail . "\n";

    $headers = "From: {$noreply_email}\r\n";
    $headers .= "Reply-To: {$authorEmail}\r\n";
    $headers .= 'X-Mailer: PHP/' . phpversion() . "\r\n";
    $headers .= "Content-Type: text/plain; charset=UTF-8\r\n";

    $success = send_app_email($admin_email, $subject, $message, $headers);

    if ($success) {
        error_log('✅ Self-publish notice sent to admin: ' . $publicationName . ' author=' . $authorEmail);
        echo json_encode(['success' => true, 'message' => 'Self-publish notice sent']);
        exit;
    }

    error_log('❌ Failed to send self-publish notice to admin for ' . $publicationName);
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Failed to send self-publish notice']);
} catch (Exception $e) {
    error_log('❌ Self-publish notifier error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Server error: ' . $e->getMessage()]);
}
