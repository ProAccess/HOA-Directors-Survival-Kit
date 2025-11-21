<?php
$hostname_hoa_kit = "localhost";
$database_hoa_kit = "hoa_kit";
$username_hoa_kit = "root";
$password_hoa_kit = "root";
@session_start();

$conn = new mysqli($hostname_hoa_kit, $username_hoa_kit, $password_hoa_kit, $database_hoa_kit);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}
