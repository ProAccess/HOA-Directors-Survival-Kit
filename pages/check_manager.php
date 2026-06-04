<?php // Check if logged in as manager or administrator and eject if not
session_start();
include_once("../docs_factory/config.php");
include("../Connections/db_connection.php"); // Connect
include_once("../chromephp-master/ChromePhp.php");

$roleCode = isset($_SESSION['user_type']) ? (int)$_SESSION['user_type'] : USER_TYPE_USER;
if (!in_array($roleCode, [USER_TYPE_MANAGER, USER_TYPE_ADMIN], true)) {
	$_SESSION['emsg'] = "You must be signed in as a manager or administrator to access this page.";
	header("Location: ./err_message.php"); // Go here
}
