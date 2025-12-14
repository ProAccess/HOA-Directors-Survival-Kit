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

    // Include database connection
    include_once("Connections/hoa_kit_db.php");

    // Get user email from session
    $user_email = $_SESSION['user_email'] ?? null;

    if (!$user_email) {
        echo json_encode([
            'success' => false,
            'error' => 'User email not found in session'
        ]);
        exit;
    }

    // Verify that this assn_ID belongs to the logged-in user
    // Query user_info to confirm ownership
    $stmt = $conn->prepare("SELECT assn_ID FROM user_info WHERE login_email = ?");
    $stmt->bind_param("s", $user_email);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($row = $result->fetch_assoc()) {
        // Verify the provided assn_ID matches the user's actual assn_ID
        if ($row['assn_ID'] === $assn_ID) {
            // Restore to session
            $_SESSION['assn_ID'] = $assn_ID;

            echo json_encode([
                'success' => true,
                'assn_ID' => $assn_ID,
                'message' => 'Association ID restored to session'
            ]);
        } else {
            // Provided assn_ID doesn't match user's actual assn_ID
            // This could be a security issue - clear localStorage
            echo json_encode([
                'success' => false,
                'error' => 'Association ID mismatch',
                'clearLocalStorage' => true
            ]);
        }
    } else {
        echo json_encode([
            'success' => false,
            'error' => 'User not found in database'
        ]);
    }

    $stmt->close();
    $conn->close();
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'error' => 'Server error: ' . $e->getMessage()
    ]);
}
