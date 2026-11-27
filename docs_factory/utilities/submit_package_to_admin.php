<?php

/**
 * Package Submission Mailer
 *
 * Emails a packaged template ZIP to the configured admin address for review.
 */

ob_start();
set_time_limit(180);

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
require_once(__DIR__ . '/email.php'); // send_app_email() helper

ob_end_clean();

try {
    $action = $_POST['action'] ?? '';
    if ($action !== 'submitPackageToAdmin') {
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
        exit;
    }

    $templateName = trim((string)($_POST['templateName'] ?? ''));
    $authorEmail = trim((string)($_POST['authorEmail'] ?? ($_SESSION['login_email'] ?? '')));
    $zipPath = trim((string)($_POST['zipPath'] ?? ''));
    $zipLabel = trim((string)($_POST['zipLabel'] ?? ''));

    if ($templateName === '' || $authorEmail === '' || $zipPath === '') {
        echo json_encode(['success' => false, 'message' => 'Missing required parameters']);
        exit;
    }

    $fullZipPath = $zipPath;
    require_once __DIR__ . '/publication_retirement.php';
    guardCatalogWritePaths([$fullZipPath, rtrim($path_authorfiles, '/') . '/' . (int)($_SESSION['author_id'] ?? $_SESSION['uid'] ?? 0) . '/templates/' . $templateName], $path_authorfiles);
    if (!is_file($fullZipPath)) {
        echo json_encode(['success' => false, 'message' => 'Zip file not found']);
        exit;
    }
    require_once __DIR__ . '/shared_content.php';
    $authorId = (int)($_SESSION['author_id'] ?? $_SESSION['uid'] ?? 0);
    $templatePath = catalogRetirementFolder($path_authorfiles, $authorId, $templateName);
    $packageName = $authorId . '_' . $templateName;
    $expectedZip = $templatePath . '/' . $packageName . '.zip';
    if (is_link($fullZipPath) || realpath($fullZipPath) !== realpath($expectedZip)) {
        throw new RuntimeException('The selected ZIP is not this template’s package. Package the template again.');
    }
    sharedContentAssertPackageCurrent($templatePath, $templatePath . '/' . $packageName, $expectedZip);

    $destination = $admin_email;
    $subject = 'SUBMISSION: ' . $templateName . '; ' . $authorEmail;
    $body = "A template package has been submitted for review.\n\n";
    $body .= "Template: {$templateName}\n";
    $body .= "Submitted by: {$authorEmail}\n";
    $body .= "Submitted at: " . date('Y-m-d H:i:s') . "\n";
    if ($zipLabel !== '') {
        $body .= "Package: {$zipLabel}\n";
    }
    $body .= "\nThe package ZIP is attached to this message.\n";

    $fileContents = file_get_contents($fullZipPath);
    if ($fileContents === false) {
        echo json_encode(['success' => false, 'message' => 'Unable to read zip file']);
        exit;
    }

    $boundary = '=_pkg_' . md5(uniqid((string)microtime(true), true));
    $headers = [];
    $headers[] = 'From: ' . $noreply_email;
    $headers[] = 'Reply-To: ' . $authorEmail;
    $headers[] = 'X-Mailer: PHP/' . phpversion();
    $headers[] = 'MIME-Version: 1.0';
    $headers[] = 'Content-Type: multipart/mixed; boundary="' . $boundary . '"';

    $message = "--{$boundary}\r\n";
    $message .= "Content-Type: text/plain; charset=UTF-8\r\n";
    $message .= "Content-Transfer-Encoding: 7bit\r\n\r\n";
    $message .= $body . "\r\n";
    $message .= "--{$boundary}\r\n";
    $message .= "Content-Type: application/zip; name=\"" . basename($fullZipPath) . "\"\r\n";
    $message .= "Content-Transfer-Encoding: base64\r\n";
    $message .= "Content-Disposition: attachment; filename=\"" . basename($fullZipPath) . "\"\r\n\r\n";
    $message .= chunk_split(base64_encode($fileContents)) . "\r\n";
    $message .= "--{$boundary}--\r\n";

    $success = send_app_email($destination, $subject, $message, implode("\r\n", $headers));

    if ($success) {
        error_log('✅ Package submission email sent to admin: ' . $destination . ' template=' . $templateName . ' author=' . $authorEmail);
        echo json_encode(['success' => true, 'message' => 'Package sent to admin']);
    } else {
        error_log('❌ Failed to send package submission email to admin for ' . $templateName);
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Failed to send package email']);
    }
} catch (Exception $e) {
    error_log('❌ Package submission mailer error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Server error: ' . $e->getMessage()]);
}
