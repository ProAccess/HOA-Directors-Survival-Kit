<?php
// Load .env if not already loaded by config.php (this file is included standalone in some entry points)
if (getenv('DB_NAME') === false && file_exists(__DIR__ . '/.env')) {
    $usesMampMysqlSocket = file_exists('/Applications/MAMP/tmp/mysql/mysql.sock');
    $lines = file(__DIR__ . '/.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (strpos(trim($line), '#') === 0) continue;
        if (strpos($line, '=') === false) continue;
        [$envKey, $envVal] = explode('=', $line, 2);
        $envKey = trim($envKey);
        $envVal = trim($envVal);
        if ($usesMampMysqlSocket && str_starts_with($envKey, 'DB_')) continue;
        if ($envKey && getenv($envKey) === false) {
            putenv("$envKey=$envVal");
        }
    }
}

$hostname_hoa_kit = getenv('DB_HOST') ?: 'localhost';
$database_hoa_kit = getenv('DB_NAME') ?: 'hoa_kit';
$username_hoa_kit = getenv('DB_USER') ?: 'root';
$password_hoa_kit = getenv('DB_PASSWORD') !== false ? getenv('DB_PASSWORD') : 'root';
@session_start();

$conn = new mysqli($hostname_hoa_kit, $username_hoa_kit, $password_hoa_kit, $database_hoa_kit);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}
