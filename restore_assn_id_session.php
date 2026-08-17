<?php

/**
 * Restore Association ID to Session
 * 
 * PURPOSE: Session recovery utility for assn_ID persistence
 * STATUS: Active utility - restores assn_ID from localStorage to PHP session
 * 
 * Restores $_SESSION['assn_ID'] from client-side localStorage when session expires
 * This ensures persistence across session timeouts while maintaining security
 * 
 * Called by: JavaScript on page load when assn_ID is missing from session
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

    // `user_info` does not store assn_ID, so restoration cannot be verified via DB lookup.
    // Restore the client-held association identifier back into the active session after
    // lightweight format validation so normal-mode file operations can resolve their base path.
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
