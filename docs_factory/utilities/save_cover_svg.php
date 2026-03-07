<?php
// Save an edited cover SVG to the appropriate cover_templates folder
// Input: JSON { svg_content, output_name }
// Output: { success: true, url, path }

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

$svgContent = $payload['svg_content'] ?? '';
$outputName = $payload['output_name'] ?? '';

if (!$svgContent) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Missing svg_content']);
    exit;
}

if (!$outputName) {
    $outputName = 'cover_edited_' . uniqid() . '.svg';
}

// Enforce .svg extension
if (strtolower(pathinfo($outputName, PATHINFO_EXTENSION)) !== 'svg') {
    $outputName .= '.svg';
}

$isAuthorMode = !empty($_SESSION['is_author_mode']);
$authorId = $_SESSION['author_id'] ?? null;
$userId = $_SESSION['uid'] ?? null;

if ($isAuthorMode && !$authorId) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Author context not available']);
    exit;
}
if (!$isAuthorMode && !$userId) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'User context not available']);
    exit;
}

if ($isAuthorMode) {
    $targetDir = rtrim($path_authorfiles, '/\\') . '/' . $authorId . '/cover_templates/';
    $urlBase = $url_base . $authorfiles_segment . $authorId . '/cover_templates/';
} else {
    $targetDir = rtrim($path_userfiles, '/\\') . '/' . $userId . '/cover_templates/';
    $urlBase = $url_base . $userfiles_segment . $userId . '/cover_templates/';
}

if (!is_dir($targetDir) && !mkdir($targetDir, 0777, true)) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Unable to create cover_templates folder']);
    exit;
}

$targetPath = realpath($targetDir) . '/' . basename($outputName);

if (strpos($targetPath, realpath($targetDir)) !== 0) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Invalid output path']);
    exit;
}

if (file_put_contents($targetPath, $svgContent) === false) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Failed to write SVG']);
    exit;
}

$targetUrl = $urlBase . rawurlencode(basename($outputName));

echo json_encode([
    'success' => true,
    'url' => $targetUrl,
    'path' => $targetPath
]);
exit;
