<?php
session_start();
require_once __DIR__ . '/request_context.php';
initializeHoaRequestContext();
header('Content-Type: application/json');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
    exit;
}

// Retained as a validation endpoint for existing callers; never changes the login session.
echo json_encode(['success' => true, 'isAuthorMode' => hoaIsAuthorMode()]);
