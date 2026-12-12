<?php
declare(strict_types=1);

session_start();
require_once __DIR__ . '/../docs_factory/config.php';
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../docs_factory/utilities/documentation_guides.php';

header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');

$key = $_GET['guide'] ?? '';
$guides = documentationGuides();
if (!is_string($key) || !isset($guides[$key])) {
    http_response_code(404);
    exit('Guide not found.');
}

$guide = $guides[$key];
try {
    $permissions = $guide['access'] === 'public'
        ? ['public' => true]
        : documentationGuidePermissions($_SESSION);
} catch (Throwable $error) {
    error_log('Documentation guide authorization failed: ' . $error->getMessage());
    http_response_code(503);
    exit('Guide access is temporarily unavailable.');
}
if (empty($permissions[$guide['access']])) {
    http_response_code(403);
    exit('You do not have access to this guide.');
}

$file = $path_authorfiles . OUR_AUTHOR_ID . '/templates/HOA_Directors_Survival_Kit/' . $guide['file'];
if (!is_file($file) || !is_readable($file) || is_link($file)) {
    error_log('Documentation guide PDF is unavailable: ' . $guide['file']);
    http_response_code(404);
    exit('This guide is not currently available.');
}
header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="' . $guide['file'] . '"');
header('Content-Length: ' . filesize($file));
readfile($file);
