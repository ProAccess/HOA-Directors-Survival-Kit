<?php
$hostname = "localhost";
$database = "cypressp_main";
$username = "cypressp_admin";
$password = "redwoods505,";
@session_start();
$db = new mysqli($hostname, $username, $password, $database);
$db->set_charset('utf8');

if ($db->connect_error) {
	die("Connection failed: " . $db->connect_error);
}
