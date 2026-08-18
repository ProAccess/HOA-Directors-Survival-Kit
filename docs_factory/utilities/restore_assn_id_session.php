<?php

/**
 * Restore Association ID to Session
 *
 * Canonical location under docs_factory/utilities.
 * Restores $_SESSION['assn_ID'] from client-side localStorage value.
 */

session_start();
header('Content-Type: application/json');

try {
    // Check if user is logged in
    if (!isset($_SESSION['login']) || $_SESSION['login'] != true) {
        echo json_encode([
            'success' => false,
            'error' => 'Not logged in',
            'requiresLogin' => true
        ]);
        exit;
    }

    // Get assn_ID from POST request
    $assn_ID = $_POST['assn_ID'] ?? null;

    if (!$assn_ID) {
        echo json_encode([
            'success' => false,
            'error' => 'No assn_ID provided'
        ]);
        exit;
    }

    // user_info does not store assn_ID; rely on lightweight format validation.
    if (!preg_match('/^[A-Za-z0-9_-]{8,64}$/', $assn_ID)) {
        echo json_encode([
            'success' => false,
            'error' => 'Invalid assn_ID format',
            'clearLocalStorage' => true
        ]);
        exit;
    }

    $_SESSION['assn_ID'] = $assn_ID;

    echo json_encode([
        'success' => true,
        'assn_ID' => $assn_ID,
        'message' => 'Association ID restored to session'
    ]);
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'error' => 'Server error: ' . $e->getMessage()
    ]);
}
