<?php

/**
 * Session Validation Endpoint
 * 
 * PURPOSE: AJAX endpoint for session validation with timeout management
 * STATUS: Active functionality - critical for session monitoring
 * 
 * Handles:
 * - Session validity checks
 * - Session timeout enforcement (2 hours)
 * - Last activity tracking
 * - Session cleanup on expiration
 * 
 * Called by: Frontend session monitoring (session-monitor.js)
 */

session_start();
include_once("docs_factory/config.php");

header('Content-Type: application/json');

// Handle POST request for session validation
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true);

    if ($input && isset($input['check']) && $input['check'] === 'session') {
        // Check if session is valid
        $isValid = isset($_SESSION['login']) && $_SESSION['login'] == true;

        // Optional: Check session timeout
        // Source timeout from config.php publish_config (single source of truth), with fallback.
        global $publish_config, $session_timeout;
        $sessionTimeout = $publish_config['timeouts']['session_timeout'] ?? $session_timeout ?? (2 * 60 * 60);
        if ($isValid && isset($_SESSION['last_activity'])) {
            $timeElapsed = time() - $_SESSION['last_activity'];
            if ($timeElapsed > $sessionTimeout) {
                $isValid = false;
                // Log session timeout before clearing
                $userEmail = isset($_SESSION['user_email']) ? $_SESSION['user_email'] : 'unknown';
                $assnId = isset($_SESSION['assn_ID']) ? $_SESSION['assn_ID'] : 'unknown';
                error_log("[SESSION-EXPIRED] user_email={$userEmail}; assn_ID={$assnId}; at=" . date('c'));

                // Clear expired session
                session_unset();
                session_destroy();
            } else {
                // Update last activity
                $_SESSION['last_activity'] = time();
            }
        } else if ($isValid) {
            // Set last activity if not set
            $_SESSION['last_activity'] = time();
        }

        echo json_encode([
            'valid' => $isValid,
            'timestamp' => time(),
            'timeout' => $sessionTimeout
        ]);
        exit;
    }
}

// Handle GET request - redirect based on session status
$isLoggedIn = isset($_SESSION['login']) && $_SESSION['login'] == true;

if ($isLoggedIn) {
    // User is logged in, redirect to main app
    $homepage = isset($_SESSION['homepage']) ? $_SESSION['homepage'] : '/pages/profiler_form.php';
    header("Location: $homepage");
} else {
    // User is not logged in, redirect to login
    header("Location: /pages/login.php");
}
exit;
