<?php

/**
 * Check Author Privileges
 * 
 * Verifies that a user exists in the database and has author privileges enabled.
 * Called before allowing template submission.
 */

session_start();
require_once __DIR__ . '/request_context.php';
initializeHoaRequestContext();

header('Content-Type: application/json');

// Security check
if (!isset($_SESSION['login']) || empty($_SESSION['login'])) {
    http_response_code(403);
    echo json_encode([
        'success' => false,
        'authorized' => false,
        'message' => 'Not authenticated'
    ]);
    exit;
}

// Require author mode in session
if (!hoaIsAuthorMode()) {
    echo json_encode([
        'success' => true,
        'authorized' => false,
        'message' => 'Author mode not enabled in session'
    ]);
    exit;
}

require_once(__DIR__ . '/../../hoa_kit_db.php');
require_once(__DIR__ . '/../../vendor/autoload.php');

use HOAKit\Db;

try {
    $authorId = $_POST['authorId'] ?? $_SESSION['uid'] ?? $_SESSION['author_id'] ?? null;

    if (empty($authorId)) {
        echo json_encode([
            'success' => false,
            'authorized' => false,
            'message' => 'Author ID not provided'
        ]);
        exit;
    }

    error_log("🔐 Checking author privileges for user ID: " . $authorId);

    // Query the user_info table to verify user exists and has publishing privileges
    $user = Db::fetchOne('SELECT uid, enable_publishing FROM user_info WHERE uid = ?', [$authorId]);

    if ($user === null) {
        // User not found in database
        error_log("❌ User ID $authorId not found in user_info table");
        echo json_encode([
            'success' => true,
            'authorized' => false,
            'message' => 'User not found in database'
        ]);
        exit;
    }

    error_log("✅ User found: uid=" . $user['uid'] . ", enable_publishing=" . $user['enable_publishing']);

    // Publishing approval is driven solely by the enable_publishing flag.
    if (empty($user['enable_publishing']) || $user['enable_publishing'] == 0) {
        error_log("❌ User ID $authorId does not have publishing privileges (enable_publishing=0)");
        echo json_encode([
            'success' => true,
            'authorized' => false,
            'message' => 'Publishing privileges not enabled for this user'
        ]);
        exit;
    }

    // User exists and has publishing privileges
    error_log("✅ User ID $authorId is authorized to publish templates");
    echo json_encode([
        'success' => true,
        'authorized' => true,
        'message' => 'User authorized to publish templates',
        'uid' => $user['uid']
    ]);
} catch (Exception $e) {
    error_log("❌ Author privilege check error: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'authorized' => false,
        'message' => 'Server error: ' . $e->getMessage()
    ]);
}
