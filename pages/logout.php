<?php
session_start(); // Start session first
include_once("../docs_factory/config.php"); // Include globals

// Clear all session data (including Author Mode)
session_unset();
session_destroy();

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
        localStorage.removeItem('isAuthorMode');
        localStorage.removeItem('authorModeTimestamp');

        // Always redirect to login page
        window.location.href = '/pages/login.php';
    </script>
    <p>Logging out...</p>
</body>

</html>