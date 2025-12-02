<?php // Check if logged in as administrator and eject if not
include( "../Connections/db_connection.php" ); // Connect
session_start();
//$admin_check = $_SESSION[ 'admin' ]; // Get any stored username from successful connect and find
/*if ( !isset( $admin_check ) ) { // If not logged in
 */
if ( $_SESSION[ 'user_type' ] != "admin" ) {
	$_SESSION[ 'emsg' ] = "You must be signed in as an administrator to access this page.";
	header( "Location: ./err_message.php" ); // Go here
}
?>