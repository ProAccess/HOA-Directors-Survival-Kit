<?php // Check if logged in as administrator and eject if not
include_once("../docs_factory/config.php");
include("../Connections/db_connection.php"); // Connect
session_start();

if (!isset($_SESSION['user_type']) || (int)$_SESSION['user_type'] !== USER_TYPE_ADMIN) {
	$_SESSION['emsg'] = "You must be signed in as an administrator to access this page.";
	header("Location: ./err_message.php"); // Go here
}
