<?php

session_start();
header('Content-Type: application/json');
if (empty($_SESSION['login'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Sign in to assemble a document.']);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['markdown']) || !is_string($_POST['markdown'])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'A Markdown document is required.']);
    exit;
}
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../src/PublicationSourceCleanup.php';

try {
    $markdown = \HOAKit\PublicationSourceCleanup::clean(
        $_POST['markdown'],
        PANDOC_BIN,
        __DIR__ . '/../gendocs/lua_filters/chapter-links.lua'
    );
    echo json_encode(['success' => true, 'markdown' => $markdown], JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    error_log('Publication source cleanup failed: ' . $error->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Unable to analyze included chapter links.']);
}
