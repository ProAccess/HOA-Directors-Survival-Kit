<?php   // Load specified file and return its contents.
include_once("../docs_factory/config.php"); // Inlude globals;
session_start();
//$action = $_GET["action"]; // Get action requested on mlhttp ajax call
$loadErr = ""; // Initialize load error message

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    if ($_POST["action"] === "getFile") {
        if (empty($_POST["filename"])) {
            $loadErr = "A valid file name is required";
        } else {
            $myfile = fopen("filename", "r") or die("Unable to open file!");
            echo fread($myfile, filesize("webdictionary.txt"));
            fclose($myfile);
        }
    }
}
