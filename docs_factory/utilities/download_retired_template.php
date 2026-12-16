<?php
declare(strict_types=1);
require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/publication_retirement.php';

header('Cache-Control: no-store, private');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
    $nonce = bin2hex(random_bytes(16));
    header("Content-Security-Policy: default-src 'none'; script-src 'nonce-$nonce'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
    header('Content-Type: text/html; charset=UTF-8');
    echo '<!doctype html><html lang="en"><meta charset="UTF-8"><title>Private template download</title>'
        . '<p id="status">Preparing your private download...</p><noscript>Enable JavaScript to open this private download link, or contact an administrator.</noscript>'
        . '<form id="download" method="post"><input type="hidden" name="token" id="token"></form>'
        . '<script nonce="' . $nonce . '">
        (function() {
            const token = new URLSearchParams(window.location.hash.slice(1)).get("token") || "";
            window.history.replaceState(null, "", window.location.pathname);
            if (!/^[a-f0-9]{64}$/.test(token)) {
                document.getElementById("status").textContent = "This download link is incomplete. Contact an administrator.";
                return;
            }
            document.getElementById("token").value = token;
            const form = document.getElementById("download");
            form.action = window.location.pathname;
            form.submit();
        })();
        </script></html>';
    exit;
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    exit;
}
try {
    $archive = retirementDownloadArchive((string)($_POST['token'] ?? ''), catalogRetirementPrivateRoot());
    $handle = fopen($archive['path'], 'rb');
    if ($handle === false) throw new RuntimeException('Archive unavailable.');
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="' . $archive['filename'] . '"');
    header('Content-Length: ' . fstat($handle)['size']);
    fpassthru($handle);
    fclose($handle);
} catch (Throwable $e) {
    http_response_code(404);
    echo 'Download unavailable or expired. Contact an administrator.';
}
