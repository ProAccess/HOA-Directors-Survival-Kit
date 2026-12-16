<?php

/**
 * Refresh Author Session
 *
 * Canonical location under docs_factory/utilities.
 * Updates $_SESSION['author_id'] from uid if missing/stale.
 */

require_once(__DIR__ . '/../../vendor/autoload.php');

use HOAKit\Db;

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
    include_once(__DIR__ . '/../../hoa_kit_db.php');

    // Get user email from session
    $user_email = $_SESSION['user_email'] ?? null;

    if (!$user_email) {
        echo json_encode([
            'success' => false,
            'error' => 'User email not found in session'
        ]);
        exit;
    }

    // Query database to get uid (login_email lives on the users table, not user_info)
    $row = Db::fetchOne('SELECT uid FROM users WHERE login_email = ?', [$user_email]);

    if ($row !== null) {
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
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'error' => 'Error refreshing session: ' . $e->getMessage()
    ]);
}
