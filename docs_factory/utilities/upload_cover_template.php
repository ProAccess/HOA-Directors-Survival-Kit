<?php
// Dedicated cover template upload endpoint
// Accepts a single PDF and stores it in the mode-appropriate cover_templates folder

session_start();
header('Content-Type: application/json');

require_once(__DIR__ . '/../config.php');

// Basic auth guard
if (!isset($_SESSION['login']) || !$_SESSION['login']) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Not authenticated']);
    exit;
}

// Determine mode and target folder
$isAuthorMode = !empty($_SESSION['is_author_mode']);
$authorId = $_SESSION['author_id'] ?? null;
$userId = $_SESSION['uid'] ?? null;

$baseDir = null;
$baseUrl = null;
$locationLabel = null;

$target = $_POST['target'] ?? null;
$authorIdInt = $authorId !== null ? (int) $authorId : null;
$allowGlobalWrite = $isAuthorMode && $authorIdInt !== null && $authorIdInt > 0 && $authorIdInt < 10;

if ($target === 'global' && $allowGlobalWrite) {
    $baseDir = rtrim($path_cover_templates_global, '/\\') . '/';
    $baseUrl = $url_cover_templates_global;
    $locationLabel = 'global cover templates';
} elseif ($isAuthorMode && $authorId) {
    $baseDir = rtrim($path_authorfiles, '/\\') . '/' . $authorId . '/cover_templates/';
    $baseUrl = $url_base . $authorfiles_segment . $authorId . '/cover_templates/';
    $locationLabel = 'author cover templates';
} elseif (!$isAuthorMode && $userId) {
    $baseDir = rtrim($path_userfiles, '/\\') . $userId . '/cover_templates/';
    $baseUrl = $url_base . $userfiles_segment . $userId . '/cover_templates/';
    $locationLabel = 'your cover templates';
} else {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'No upload context available']);
    exit;
}

// Validate upload
if (!isset($_FILES['fileToUpload']) || $_FILES['fileToUpload']['error'] !== UPLOAD_ERR_OK) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'No file uploaded or upload error']);
    exit;
}

$file = $_FILES['fileToUpload'];
$origName = $file['name'] ?? 'upload.pdf';
$ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
if (!in_array($ext, ['pdf', 'svg'], true)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Only PDF or SVG files are allowed']);
    exit;
}

// Validate single-page for PDF if Imagick is available
if ($ext === 'pdf' && class_exists('Imagick')) {
    try {
        $probe = new Imagick($file['tmp_name']);
        $pageCount = $probe->getNumberImages();
        $probe->clear();
        $probe->destroy();
        if ($pageCount > 1) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Please upload a single-page PDF']);
            exit;
        }
    } catch (Exception $e) {
        // If probing fails, continue; compose can reject later if needed
    }
}

// Sanitize filename (ASCII only, remove dangerous chars)
$safeName = preg_replace("/[^A-Za-z0-9_.-]/", "_", basename($origName));
if ($safeName === '' || $safeName === '.' || $safeName === '..') {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Invalid filename']);
    exit;
}

// Ensure target folder exists
if (!is_dir($baseDir) && !mkdir($baseDir, 0777, true)) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Failed to create cover_templates directory']);
    exit;
}

$targetPath = $baseDir . $safeName;
if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Failed to store file']);
    exit;
}

$publicUrl = $baseUrl . rawurlencode($safeName);

echo json_encode([
    'success' => true,
    'name' => $safeName,
    'url' => $publicUrl,
    'location' => $locationLabel,
]);
