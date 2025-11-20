<?php

/**
 * Refresh Author Session
 * 
 * PURPOSE: Session recovery utility for author_id compatibility
 * STATUS: Active utility - maintains session integrity after system changes
 * 
 * Updates $_SESSION['author_id'] from uid if it's missing
 * This ensures compatibility after the author_id simplification
 * 
 * Called by: Author mode initialization and session management
 */

session_start();
header('Content-Type: application/json');

try {
    // Check if user is logged in
    if (!isset($_SESSION['login']) || $_SESSION['login'] != true) {
        echo json_encode([
            'success' => false,
            'error' => 'Not logged in'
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

    // Query database to get uid
    $stmt = $conn->prepare("SELECT uid FROM user_info WHERE login_email = ?");
    $stmt->bind_param("s", $user_email);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($row = $result->fetch_assoc()) {
        // Update session with author_id from uid
        $_SESSION['author_id'] = $row['uid'];

        echo json_encode([
            'success' => true,
            'author_id' => $row['uid'],
            'message' => 'Session refreshed successfully'
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'error' => 'User not found in database'
        ]);
    }

    $stmt->close();
    mysqli_close($conn);
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'error' => 'Error refreshing session: ' . $e->getMessage()
    ]);
}
