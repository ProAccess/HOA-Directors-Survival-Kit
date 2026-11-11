<?php
session_start(); // Start session first
include_once("../docs_factory/config.php"); // Include globals

// Clear all session data (including Author Mode)
session_unset();
session_destroy();

// Start a fresh session for the login page
session_start();

// Always redirect to login page
$redirect_url = '/pages/login.php';
?>
<!DOCTYPE html>
<html>

<head>
    <title>Logging out...</title>
</head>

<body>
    <script>
        // Clear Author Mode from localStorage on logout
        // Note: assn_ID is stored in a cookie, so it persists automatically across logout/login
        localStorage.removeItem('isAuthorMode');
        localStorage.removeItem('authorModeTimestamp');
        for (let index = sessionStorage.length - 1; index >= 0; index--) {
            const key = sessionStorage.key(index);
            if (key.startsWith('hoa.workspace.v1:') || key.startsWith('hoa.handoff:')) sessionStorage.removeItem(key);
        }
        localStorage.setItem('hoa.logout', String(Date.now()));

        // Always redirect to login page
        window.location.href = '/pages/login.php';
    </script>
    <p>Logging out...</p>
</body>

</html>