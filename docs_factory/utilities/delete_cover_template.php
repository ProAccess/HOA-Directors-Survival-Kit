<?php
session_start();
header('Content-Type: application/json');

require_once(__DIR__ . '/../config.php');

if (!isset($_SESSION['login']) || !$_SESSION['login']) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Not authenticated']);
    exit;
}

$payload = json_decode(file_get_contents('php://input'), true);
if (!is_array($payload)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Invalid JSON payload']);
    exit;
}

$templateName = $payload['template_name'] ?? '';
$source = $payload['source'] ?? '';
$templatePath = $payload['template_path'] ?? '';

if (!$templateName || !$source) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Missing template name or source']);
    exit;
}

$templateName = basename($templateName); // strip path
$ext = strtolower(pathinfo($templateName, PATHINFO_EXTENSION));
if (!in_array($ext, ['pdf', 'svg'], true)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Unsupported template type']);
    exit;
}

$isAuthorMode = !empty($_SESSION['is_author_mode']);
$authorId = $_SESSION['author_id'] ?? null;
$userId = $_SESSION['assn_ID'] ?? ($payload['assn_id'] ?? null);
$authorIdInt = $authorId !== null ? (int) $authorId : null;

$baseDir = null;
$baseUrl = null;

if ($source === 'author') {
    if (!$isAuthorMode || !$authorId) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Author context required']);
        exit;
    }
    $baseDir = rtrim($path_authorfiles, '/\\') . '/' . $authorId . '/cover_templates/';
    $baseUrl = $url_base . $authorfiles_segment . $authorId . '/cover_templates/';
} elseif ($source === 'user') {
    if ($isAuthorMode) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Switch to normal mode to delete user templates']);
        exit;
    }
    if (!$userId) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'User context required']);
        exit;
    }
    $baseDir = rtrim($path_userfiles, '/\\') . '/' . $userId . '/cover_templates/';
    $baseUrl = $url_base . $userfiles_segment . $userId . '/cover_templates/';
} elseif ($source === 'doc') {
    // Doc-specific cover inside a publication folder (author templates or user documents)
    $templatePath = trim($templatePath);
    if ($templatePath === '') {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Missing template path for doc cover']);
        exit;
    }

    // Prevent directory traversal
    if (strpos($templatePath, '..') !== false) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Invalid template path']);
        exit;
    }

    if ($isAuthorMode && $authorId) {
        $baseDir = rtrim($path_authorfiles, '/\\') . '/' . $authorId . '/templates/';
        $baseUrl = $url_base . $authorfiles_segment . $authorId . '/templates/';
    } else {
        $assnId = $_SESSION['assn_ID'] ?? null;
        if (!$assnId) {
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'Association context required']);
            exit;
        }
        $baseDir = rtrim($path_userfiles, '/\\') . '/' . $assnId . '/documents/';
        $baseUrl = $url_base . $userfiles_segment . $assnId . '/documents/';
    }
} else {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Cannot delete shared templates']);
    exit;
}

if (!$baseDir) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Target path unavailable']);
    exit;
}

if (!is_dir($baseDir)) {
    http_response_code(404);
    echo json_encode(['success' => false, 'error' => 'Template folder not found']);
    exit;
}

$baseReal = realpath($baseDir);
if (!$baseReal) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Base directory unavailable']);
    exit;
}

// Resolve target path (support doc cover paths nested under publication/cover/)
$targetRel = ($source === 'doc' && $templatePath) ? ltrim($templatePath, '/\\') : $templateName;
$target = realpath($baseReal . '/' . $targetRel);
if (!$target) {
    $target = $baseReal . '/' . $targetRel; // fallback when realpath fails (e.g., file missing but path valid)
}

// Security: ensure target stays inside base
$targetRealCheck = realpath($target) ?: $target;
if (strpos($targetRealCheck, $baseReal) !== 0) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Invalid template path']);
    exit;
}

if (!file_exists($target)) {
    http_response_code(404);
    echo json_encode(['success' => false, 'error' => 'Template not found']);
    exit;
}

// Delete main file and optional sidecar JSON
require_once __DIR__ . '/publication_retirement.php';
guardCatalogWritePaths([$target], $path_authorfiles, $isAuthorMode ? (int)$authorId : 0);
$jsonSidecar = preg_replace('/\.(pdf|svg)$/i', '.json', $target);
$errors = [];
if (!@unlink($target)) {
    $errors[] = 'Failed to delete template file';
}
if (file_exists($jsonSidecar) && !@unlink($jsonSidecar)) {
    $errors[] = 'Failed to delete sidecar JSON';
}

if ($errors) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => implode('; ', $errors)]);
    exit;
}

// Build deleted URL for clarity
$deletedUrl = $baseUrl . ltrim(str_replace($baseDir, '', $targetRealCheck), '/\\');

echo json_encode([
    'success' => true,
    'deleted' => $deletedUrl
]);
exit;
