<?php
session_start(); // Start session first
include_once("../docs_factory/config.php"); // Include globals

// Get homepage before destroying session
$homepage = isset($_SESSION['homepage']) ? $_SESSION['homepage'] : '/pages/login.php';

// Clear all session data (including Author Mode)
session_unset();
session_destroy();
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

        // Redirect to homepage or login page
        window.location.href = '<?php echo htmlspecialchars($homepage); ?>';
    </script>
    <p>Logging out...</p>
</body>

</html>