<?php

/**
 * User Email Lookup Tool for Support
 * 
 * PURPOSE: Database debugging tool to check if email addresses exist in the system
 * STATUS: Active utility - kept for user support and troubleshooting
 * 
 * Usage: https://hoadirectorssurvivalkit:8890/check_email.php?email=user@email.com
 * 
 * Displays:
 * - Whether email exists in users table
 * - Associated user ID and profile information
 * - Helpful for diagnosing login issues
 */

include_once("./Connections/hoa_kit_db.php");

$email = $_GET['email'] ?? '';

if (empty($email)) {
    echo "<h3>Email Check Tool</h3>";
    echo "<p>Usage: Add ?email=your@email.com to the URL</p>";
    exit;
}

echo "<h3>Email Check Results</h3>";
echo "<p>Checking for: <strong>" . htmlspecialchars($email) . "</strong></p>";

// Check users table
$sql = "SELECT uid, login_email FROM users WHERE login_email = ?";
$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, "s", $email);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);

if ($row = mysqli_fetch_assoc($result)) {
    echo "<div style='background: #fff3cd; padding: 15px; border: 1px solid #ffc107; border-radius: 5px;'>";
    echo "<p><strong>✓ FOUND in users table</strong></p>";
    echo "<p>UID: " . $row['uid'] . "</p>";
    echo "<p>Email: " . htmlspecialchars($row['login_email']) . "</p>";

    // Get user_info details
    $sql_info = "SELECT * FROM user_info WHERE uid = ?";
    $stmt_info = mysqli_prepare($conn, $sql_info);
    mysqli_stmt_bind_param($stmt_info, "i", $row['uid']);
    mysqli_stmt_execute($stmt_info);
    $result_info = mysqli_stmt_get_result($stmt_info);

    if ($info_row = mysqli_fetch_assoc($result_info)) {
        echo "<h4>User Info:</h4>";
        echo "<p>Name: " . htmlspecialchars($info_row['name_first'] ?? '') . " " . htmlspecialchars($info_row['name_last'] ?? '') . "</p>";
        echo "<p>Organization: " . htmlspecialchars($info_row['organization'] ?? '') . "</p>";
        echo "<p>Author Mode: " . ($info_row['enable_author_mode'] ? 'Enabled' : 'Disabled') . "</p>";
    } else {
        echo "<p style='color: orange;'>⚠ No user_info record found for this UID</p>";
    }

    mysqli_stmt_close($stmt_info);
    echo "</div>";
} else {
    echo "<div style='background: #d4edda; padding: 15px; border: 1px solid #28a745; border-radius: 5px;'>";
    echo "<p><strong>✗ NOT FOUND in users table</strong></p>";
    echo "<p>This email address is available for registration.</p>";
    echo "</div>";
}

mysqli_stmt_close($stmt);

// Also check for case-insensitive matches
echo "<hr>";
echo "<h4>Case-Insensitive Search:</h4>";
$sql_insensitive = "SELECT uid, login_email FROM users WHERE LOWER(login_email) = LOWER(?)";
$stmt_insensitive = mysqli_prepare($conn, $sql_insensitive);
mysqli_stmt_bind_param($stmt_insensitive, "s", $email);
mysqli_stmt_execute($stmt_insensitive);
$result_insensitive = mysqli_stmt_get_result($stmt_insensitive);

$count = 0;
while ($row = mysqli_fetch_assoc($result_insensitive)) {
    $count++;
    echo "<p>UID " . $row['uid'] . ": " . htmlspecialchars($row['login_email']) . "</p>";
}

if ($count === 0) {
    echo "<p>No matches found (case-insensitive)</p>";
} else {
    echo "<p style='color: red;'><strong>Found $count match(es)</strong></p>";
}

mysqli_stmt_close($stmt_insensitive);

// Show ALL users in the database
echo "<hr>";
echo "<h3>ALL Users in Database:</h3>";
echo "<div style='background: #e9ecef; padding: 15px; border: 1px solid #dee2e6; border-radius: 5px;'>";

$sql_all = "SELECT u.uid, u.login_email, ui.name_first, ui.name_last, ui.organization, ui.enable_author_mode 
            FROM users u 
            LEFT JOIN user_info ui ON u.uid = ui.uid 
            ORDER BY u.uid";
$result_all = mysqli_query($conn, $sql_all);

if ($result_all && mysqli_num_rows($result_all) > 0) {
    echo "<table border='1' cellpadding='8' cellspacing='0' style='border-collapse: collapse; width: 100%;'>";
    echo "<tr style='background: #6c757d; color: white;'>";
    echo "<th>UID</th><th>Email</th><th>Name</th><th>Organization</th><th>Author Mode</th>";
    echo "</tr>";

    while ($user = mysqli_fetch_assoc($result_all)) {
        $highlight = (strtolower($user['login_email']) === strtolower($email)) ? "background: #fff3cd;" : "";
        echo "<tr style='$highlight'>";
        echo "<td>" . $user['uid'] . "</td>";
        echo "<td>" . htmlspecialchars($user['login_email']) . "</td>";
        echo "<td>" . htmlspecialchars(($user['name_first'] ?? '') . ' ' . ($user['name_last'] ?? '')) . "</td>";
        echo "<td>" . htmlspecialchars($user['organization'] ?? 'N/A') . "</td>";
        echo "<td>" . ($user['enable_author_mode'] ? 'Yes' : 'No') . "</td>";
        echo "</tr>";
    }
    echo "</table>";
    echo "<p style='margin-top: 10px;'><em>Highlighted row matches the searched email (if found)</em></p>";
} else {
    echo "<p>No users found in database!</p>";
}

echo "</div>";

mysqli_close($conn);
