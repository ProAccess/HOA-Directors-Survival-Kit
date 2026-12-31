<?php
declare(strict_types=1);

/**
 * Serves files under docs_factory/userfiles/<assn_ID>/ only to people who may use that
 * association (see association_access.php). The root .htaccess routes every web request
 * for userfiles here, so profiles, published documents, covers and images are never
 * public just because their association ID is known. Hidden files (.access.json,
 * .invites.json, .composition/) and scripts are never served.
 */

session_start(['read_and_close' => true]); // Read-only: parallel image requests must not queue on the session lock
require_once __DIR__ . '/association_access.php';

function userfileRefuse(int $status): never
{
    http_response_code($status);
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
    echo match ($status) {
        403 => 'You do not have access to this file.',
        503 => 'This association is busy. Please try again.',
        default => 'File not found.',
    };
    exit;
}

$requestPath = rawurldecode((string)parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH));
if (!preg_match('#/docs_factory/userfiles/(.+)$#', $requestPath, $match) || str_contains($match[1], "\0")) {
    userfileRefuse(404);
}
$segments = explode('/', $match[1]);
foreach ($segments as $segment) {
    if ($segment === '' || $segment[0] === '.' || str_contains($segment, '\\')) {
        userfileRefuse(404); // Also blocks directory listings (trailing slash) and traversal
    }
}
$assnId = array_shift($segments);
if ($segments === [] || preg_match('/\.(php\d?|phtml|phar|htaccess|htpasswd|ini)$/i', end($segments))) {
    userfileRefuse(404);
}

try {
    $status = hoaAuthorizeAssociation($assnId);
} catch (HoaAssociationAccessDenied $denied) {
    userfileRefuse($denied->getCode() === 503 ? 503 : 403);
}
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}
// Documents are only created after a profile is saved, so a folder with neither profile nor
// owner holds nothing anyone is entitled to (only stray or legacy files).
if ($status === 'new' && !hoaIsSiteAdmin()) {
    userfileRefuse(404);
}

$base = realpath(hoaAssociationDir($assnId));
$file = realpath(hoaAssociationDir($assnId) . '/' . implode('/', $segments));
if ($base === false || $file === false || !str_starts_with($file, $base . DIRECTORY_SEPARATOR) || !is_file($file)) {
    userfileRefuse(404);
}

$types = [
    'html' => 'text/html; charset=utf-8', 'htm' => 'text/html; charset=utf-8', 'css' => 'text/css; charset=utf-8',
    'js' => 'text/javascript; charset=utf-8', 'json' => 'application/json', 'md' => 'text/markdown; charset=utf-8',
    'txt' => 'text/plain; charset=utf-8', 'csv' => 'text/csv; charset=utf-8', 'yaml' => 'text/yaml; charset=utf-8',
    'yml' => 'text/yaml; charset=utf-8', 'svg' => 'image/svg+xml', 'png' => 'image/png', 'jpg' => 'image/jpeg',
    'jpeg' => 'image/jpeg', 'gif' => 'image/gif', 'webp' => 'image/webp', 'ico' => 'image/x-icon',
    'pdf' => 'application/pdf', 'zip' => 'application/zip', 'woff' => 'font/woff', 'woff2' => 'font/woff2',
    'ttf' => 'font/ttf', 'otf' => 'font/otf', 'tex' => 'application/x-tex', 'epub' => 'application/epub+zip',
    'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
];
$extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));
$type = $types[$extension] ?? ((function_exists('mime_content_type') ? mime_content_type($file) : false) ?: 'application/octet-stream');

$modified = (int)filemtime($file);
$size = (int)filesize($file);
$etag = '"' . dechex($modified) . '-' . dechex($size) . '"';
header('Content-Type: ' . $type);
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-cache'); // Revalidate each time so a removed director loses access
header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $modified) . ' GMT');
header('ETag: ' . $etag);
if ($extension === 'svg') {
    header("Content-Security-Policy: script-src 'none'");
}
if (trim((string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $etag
    || (!isset($_SERVER['HTTP_IF_NONE_MATCH']) && strtotime((string)($_SERVER['HTTP_IF_MODIFIED_SINCE'] ?? '')) === $modified)) {
    http_response_code(304);
    exit;
}
header('Content-Length: ' . $size);
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') {
    readfile($file);
}
