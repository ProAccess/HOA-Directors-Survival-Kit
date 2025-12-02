<?php // Check if logged in and eject if not
session_start();
if (!isset($_SESSION['login'])) { // If not logged in
	header("Location: /pages/not_loggedin.php"); // Go here
}
