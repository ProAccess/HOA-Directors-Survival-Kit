<?php

/**
 * Template Submission Handler
 * Sends email notification for template submissions
 */

session_start();

// Include configuration and security
require_once('../config.php');
require_once(__DIR__ . '/email.php'); // send_app_email() helper

// Debug logging
error_log("📧 Submit Template - Session data: " . json_encode([
    'login' => $_SESSION['login'] ?? 'not set',
    'is_author_mode' => $_SESSION['is_author_mode'] ?? 'not set',
    'author_id' => $_SESSION['author_id'] ?? 'not set',
    'uid' => $_SESSION['uid'] ?? 'not set'
]));

// Security check - ensure user is logged in and is an author
if (!isset($_SESSION['login']) || !$_SESSION['login']) {
    error_log("❌ Submit Template - Auth failed: login check failed");
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Not authenticated']);
    exit;
}

if (!isset($_SESSION['is_author_mode']) || !$_SESSION['is_author_mode']) {
    error_log("❌ Submit Template - Auth failed: is_author_mode = " . ($_SESSION['is_author_mode'] ?? 'not set'));
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Author mode required']);
    exit;
}

// Get POST data
$action = $_POST['action'] ?? '';

if ($action !== 'submitTemplate') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid action']);
    exit;
}

$templateName = $_POST['templateName'] ?? '';
$authorId = $_POST['authorId'] ?? '';
require_once __DIR__ . '/publication_retirement.php';
guardCatalogWritePaths([rtrim($path_authorfiles, '/') . '/' . (int)$authorId . '/templates/' . $templateName], $path_authorfiles, (int)$authorId);
$publicationSuccess = ($_POST['publicationSuccess'] ?? 'false') === 'true';
$publicationMessage = $_POST['publicationMessage'] ?? '';

if (empty($templateName) || empty($authorId)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Missing required parameters']);
    exit;
}

// Get author information from session
$authorName = $_SESSION['user_name'] ?? 'Unknown Author';
$authorEmail = $_SESSION['login_email'] ?? 'unknown@email.com';

// Prepare email
$to = $service_email;
$subject = "SUBMISSION: HOA Kit template - " . ($publicationSuccess ? "PUBLISHED" : "FAILED");

// Build email message
$message = "Template Submission Notification\n\n";

// Add publication status at the top
$message .= "PUBLICATION STATUS: " . ($publicationSuccess ? "✓ SUCCESSFULLY PUBLISHED" : "✗ PUBLICATION FAILED") . "\n";
if (!empty($publicationMessage)) {
    $message .= "Details: {$publicationMessage}\n";
}
$message .= "\n" . str_repeat("-", 60) . "\n\n";

$message .= "Author Information:\n";
$message .= "- Author ID: {$authorId}\n";
$message .= "- Name: {$authorName}\n";
$message .= "- Email: {$authorEmail}\n\n";
$message .= "Template Information:\n";
$message .= "- Template Name: {$templateName}\n";
$message .= "- Submission Date: " . date('Y-m-d H:i:s') . "\n";
$message .= "- Package Location: docs_factory/publications/{$authorId}_{$templateName}/\n\n";

if ($publicationSuccess) {
    $message .= "The template has been successfully published to the catalog and is available to users.\n\n";
} else {
    $message .= "⚠️ WARNING: The template package was created but publication to the catalog failed.\n";
    $message .= "Please review the error details above and take corrective action.\n\n";
}

$message .= "Should you discover errors or wish to 'update' your submission, simply send another with the same template name and the most recent submission will be used. (There is no submission limit; we know you want to get it right! ;-)\n";

// Email headers - must be a string, not array
$headers = "From: {$authorEmail}\r\n";
$headers .= "Reply-To: {$authorEmail}\r\n";
$headers .= "X-Mailer: PHP/" . phpversion() . "\r\n";
$headers .= "Content-Type: text/plain; charset=UTF-8\r\n";

// Send email
$success = send_app_email($to, $subject, $message, $headers);

if ($success) {
    // Log submission
    error_log("✅ Template submission email sent: {$templateName} by {$authorName} ({$authorEmail})");

    echo json_encode([
        'success' => true,
        'message' => 'Template submission sent successfully'
    ]);
} else {
    error_log("❌ Failed to send template submission email for {$templateName}");

    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Failed to send submission email'
    ]);
}
