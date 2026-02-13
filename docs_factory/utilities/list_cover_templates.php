<?php

session_start();
header('Content-Type: application/json');

include_once('../config.php');

// Basic auth check
if (!isset($_SESSION['login']) || !$_SESSION['login']) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Not authenticated']);
    exit;
}

// Determine mode and IDs
$isAuthorMode = !empty($_SESSION['is_author_mode']);
$authorId = $_SESSION['author_id'] ?? null;
$userId = $_SESSION['uid'] ?? null;

// Helper to collect templates from a directory
function collect_cover_templates($dir, $baseUrl, $source)
{
    if (!$dir || !$baseUrl || !is_dir($dir)) {
        return [];
    }
    $files = glob(rtrim($dir, '/\\') . '/*.pdf');
    $templates = [];
    foreach ($files as $filePath) {
        $filename = basename($filePath);
        $templates[] = [
            'name' => $filename,
            'url' => $baseUrl . rawurlencode($filename),
            'source' => $source
        ];
    }
    return $templates;
}

// Build source list (author/user specific first, then shared fallback)
$sources = [];

if ($isAuthorMode && $authorId) {
    $sources[] = [
        'dir' => rtrim($path_authorfiles, '/\\') . '/' . $authorId . '/cover_templates/',
        'url' => $url_base . $authorfiles_segment . $authorId . '/cover_templates/',
        'source' => 'author'
    ];
} elseif (!$isAuthorMode && $userId) {
    $sources[] = [
        'dir' => rtrim($path_userfiles, '/\\') . $userId . '/cover_templates/',
        'url' => $url_base . $userfiles_segment . $userId . '/cover_templates/',
        'source' => 'user'
    ];
}

// Shared fallback (available to all)
$sources[] = [
    'dir' => rtrim($path_gendocs_abs, '/\\') . '/publications/cover_templates/',
    'url' => $url_base . $gendocs_segment . 'publications/cover_templates/',
    'source' => 'shared'
];

$templates = [];
foreach ($sources as $src) {
    $templates = array_merge($templates, collect_cover_templates($src['dir'], $src['url'], $src['source']));
}

echo json_encode([
    'success' => true,
    'templates' => $templates
]);
