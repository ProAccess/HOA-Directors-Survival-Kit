<?php // Check if logged in as manager or administrator and eject if not
session_start();
include( "../Connections/db_connection.php" ); // Connect
include_once( "../chromephp-master/ChromePhp.php" );
if (! ( $_SESSION[ 'user_type' ] == "manager" || $_SESSION[ 'user_type' ] == "admin" )) {
	$_SESSION[ 'emsg' ] = "You must be signed in as a manager or administrator to access this page.";
	header( "Location: ./err_message.php" ); // Go here
}
?>