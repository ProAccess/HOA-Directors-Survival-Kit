<?php
// Download the publication's saved cover as one PDF: the front, followed by the back when requested.
// Input (POST JSON): { publication, front_pdf, back_pdf?, assn_id? }; PDF names are files in the
// publication's cover/ folder, written by the Cover Builder's Save buttons.
// Output: the PDF as an attachment, or { success: false, error } JSON.

session_start();

require_once(__DIR__ . '/../config.php');
require_once(__DIR__ . '/../../vendor/autoload.php');

use HOAKit\CoverPages;

function cover_pdf_error(int $status, string $message, string $side = ''): void
{
    http_response_code($status);
    header('Content-Type: application/json');
    // "side" (front or back) tells the editor which design must be saved again to recreate its PDF.
    echo json_encode(['success' => false, 'error' => $message] + ($side !== '' ? ['side' => $side] : []));
    exit;
}

if (empty($_SESSION['login'])) {
    cover_pdf_error(401, 'Not authenticated.');
}
$isAuthorMode = !empty($_SESSION['is_author_mode']);
$authorId = $_SESSION['author_id'] ?? null;
$userId = $_SESSION['assn_ID'] ?? null;
// PDF assembly can take a moment; don't hold this user's other requests behind the session lock.
session_write_close();

$payload = json_decode(file_get_contents('php://input'), true);
if (!is_array($payload)) {
    cover_pdf_error(400, 'Invalid request.');
}
// Same normal-mode fallback as compose_cover.php and save_cover_svg.php.
if (!$isAuthorMode && !$userId && !empty($payload['assn_id'])) {
    $userId = (string) $payload['assn_id'];
}
$publication = basename((string) ($payload['publication'] ?? ''));
if ($publication === '' || $publication === '.' || $publication === '..') {
    cover_pdf_error(400, 'No publication is selected.');
}
$ownerId = basename((string) ($isAuthorMode ? $authorId : $userId));
if ($ownerId === '' || $ownerId === '.' || $ownerId === '..') {
    cover_pdf_error(403, $isAuthorMode ? 'Author context not available.' : 'User context not available.');
}
$ownerRoot = $isAuthorMode
    ? rtrim($path_authorfiles, '/\\') . '/' . $ownerId . '/' . $templates_area_segment
    : rtrim($path_userfiles, '/\\') . '/' . $ownerId . '/' . $documents_area_segment;
$coverDir = realpath($ownerRoot . $publication . '/cover');
require_once __DIR__ . '/publication_retirement.php';
guardCatalogWritePaths([$ownerRoot . $publication], $path_authorfiles, $isAuthorMode ? (int)$authorId : 0);
if ($coverDir === false || !is_dir($coverDir)) {
    cover_pdf_error(404, 'This publication has no saved cover yet. Click Save under the front cover first.', 'front');
}

// A saved cover PDF in this publication's cover folder, rejected when its SVG was saved after it.
function saved_cover_pdf(string $coverDir, string $name, string $side): string
{
    $name = basename($name);
    if ($name === '' || strtolower(pathinfo($name, PATHINFO_EXTENSION)) !== 'pdf') {
        cover_pdf_error(400, "The $side cover has no saved PDF. Click Save under the $side cover first.", $side);
    }
    $path = realpath($coverDir . '/' . $name);
    if ($path === false || dirname($path) !== $coverDir || !is_file($path) || filesize($path) === 0) {
        cover_pdf_error(404, "The $side cover PDF is missing. Click Save under the $side cover first.", $side);
    }
    $svg = substr($path, 0, -4) . '.svg';
    if (is_file($svg) && filemtime($svg) > filemtime($path) + 2) {
        cover_pdf_error(409, "The $side cover PDF is out of date. Click Save under the $side cover first.", $side);
    }
    return $path;
}

$front = saved_cover_pdf($coverDir, (string) ($payload['front_pdf'] ?? ''), 'front');
$back = trim((string) ($payload['back_pdf'] ?? '')) !== ''
    ? saved_cover_pdf($coverDir, (string) $payload['back_pdf'], 'back')
    : null;

$download = $front;
$assembled = null;
$failure = null;
try {
    if ($back !== null) {
        $assembled = tempnam(sys_get_temp_dir(), 'hoakit_cover_');
        if ($assembled === false) {
            throw new RuntimeException('Cannot stage the cover PDF.');
        }
        CoverPages::assemble($front, $back, null, $assembled);
        $download = $assembled;
    }
    $filename = trim(preg_replace('/[\x00-\x1F"\\\\\/]+/', ' ', str_replace('_', ' ', $publication))) . ' cover.pdf';
    $asciiName = preg_replace('/[^\x20-\x7E]+/', '_', $filename);
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $asciiName . '"; filename*=UTF-8\'\'' . rawurlencode($filename));
    header('Content-Length: ' . filesize($download));
    header('Cache-Control: no-store');
    readfile($download);
} catch (Throwable $error) {
    error_log('[download_cover_pdf] ' . $error->getMessage());
    $failure = $error->getMessage();
} finally {
    // Cleanup happens here because cover_pdf_error() exits, which would skip a finally block.
    if (is_string($assembled) && is_file($assembled)) {
        unlink($assembled);
    }
}
if ($failure !== null) {
    cover_pdf_error(422, $failure);
}
