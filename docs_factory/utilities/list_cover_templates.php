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
$userId = $_SESSION['assn_ID'] ?? ($_GET['assn_id'] ?? null);
$authorIdInt = $authorId !== null ? (int) $authorId : null;
$canWriteGlobal = $isAuthorMode && $authorIdInt !== null && $authorIdInt > 0 && $authorIdInt < 10;

// Helper to collect templates from a directory; optionally ensure it exists and filter to single-page PDFs.
function collect_cover_templates($dir, $baseUrl, $source, $ensureDir = false)
{
    if (!$dir || !$baseUrl) {
        return [];
    }

    if (!is_dir($dir)) {
        if ($ensureDir) {
            @mkdir($dir, 0777, true);
        }
        if (!is_dir($dir)) {
            return [];
        }
    }

    $files = array_merge(
        glob(rtrim($dir, '/\\') . '/*.pdf') ?: [],
        glob(rtrim($dir, '/\\') . '/*.svg') ?: []
    );
    $templates = [];
    foreach ($files as $filePath) {
        $filename = basename($filePath);
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

        // Skip multi-page PDFs when possible
        $pageCount = null;
        if ($ext === 'pdf' && class_exists('Imagick')) {
            try {
                $img = new Imagick($filePath);
                $pageCount = $img->getNumberImages();
                $img->clear();
                $img->destroy();
                if ($pageCount > 1) {
                    continue;
                }
            } catch (Exception $e) {
                // If probing fails, continue without blocking the listing
            }
        }

        $jsonPath = preg_replace('/\.(pdf|svg)$/i', '.json', $filePath);
        $hasJson = file_exists($jsonPath);

        $templates[] = [
            'name' => $filename,
            'url' => $baseUrl . rawurlencode($filename),
            'jsonUrl' => $hasJson ? $baseUrl . rawurlencode(basename($jsonPath)) : null,
            'source' => $source,
            'pages' => $pageCount
        ];
    }
    return $templates;
}

// Build grouped sources (my templates first, then global)
$groups = [];
$flat = [];

if ($isAuthorMode && $authorId) {
    $authorTemplates = collect_cover_templates(
        rtrim($path_authorfiles, '/\\') . '/' . $authorId . '/cover_templates/',
        $url_base . $authorfiles_segment . $authorId . '/cover_templates/',
        'author',
        true
    );
    $groups[] = [
        'label' => 'My Templates',
        'source' => 'author',
        'templates' => $authorTemplates
    ];
    $flat = array_merge($flat, $authorTemplates);
} elseif (!$isAuthorMode && $userId) {
    $userTemplates = collect_cover_templates(
        rtrim($path_userfiles, '/\\') . '/' . $userId . '/cover_templates/',
        $url_base . $userfiles_segment . $userId . '/cover_templates/',
        'user',
        true
    );
    $groups[] = [
        'label' => 'My Templates',
        'source' => 'user',
        'templates' => $userTemplates
    ];
    $flat = array_merge($flat, $userTemplates);
}

$sharedTemplates = collect_cover_templates(
    rtrim($path_cover_templates_global, '/\\') . '/',
    $url_cover_templates_global,
    'shared',
    false
);
$groups[] = [
    'label' => 'Global Templates',
    'source' => 'shared',
    'templates' => $sharedTemplates
];
$flat = array_merge($flat, $sharedTemplates);

echo json_encode([
    'success' => true,
    'groups' => $groups,
    'templates' => $flat,
    'can_write_global' => $canWriteGlobal
]);
