<?php

/**
 * Synchronize Au# Update session with Author Mode state
$isAuthorMode = (bool)$input['isAuthorMode'];
$_SESSION['is_author_mode'] = $isAuthorMode; // Using new name instead of dev_mode

// When enabling Author Mode, also set the author_id if not already set
if ($isAuthorMode && (!isset($_SESSION['author_id']) || empty($_SESSION['author_id']))) {
    // Use default author_id for development/testing
    $_SESSION['author_id'] = 'hoakit';
    error_log("Author Mode enabled: Set default author_id to 'hoakit' for session " . session_id());
}

// When disabling Author Mode, clear the author_id to avoid confusion
if (!$isAuthorMode && isset($_SESSION['author_id'])) {
    unset($_SESSION['author_id']);
    error_log("Author Mode disabled: Cleared author_id for session " . session_id());
}r Mode state between client localStorage and server session
 * This endpoint allows JavaScript to inform the server about Author Mode state
 */

session_start();
include_once("../config.php");

// Only accept POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Content-Type: application/json');
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

// Get JSON input
$input = json_decode(file_get_contents('php://input'), true);

if (!isset($input['isAuthorMode'])) {
    http_response_code(400);
    header('Content-Type: application/json');
    echo json_encode(['error' => 'Missing isAuthorMode parameter']);
    exit;
}

// Update session with Author Mode state
$isAuthorMode = (bool)$input['isAuthorMode'];
$_SESSION['is_author_mode'] = $isAuthorMode; // Using new name instead of dev_mode

// Log the change for debugging
error_log("Author Mode synchronized: " . ($isAuthorMode ? 'enabled' : 'disabled') . " for session " . session_id());

// Return success response
header('Content-Type: application/json');
echo json_encode([
    'success' => true,
    'isAuthorMode' => $isAuthorMode,
    'timestamp' => date('c')
]);
