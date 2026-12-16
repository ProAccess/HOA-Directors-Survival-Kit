<?php
session_start();
include_once("../config.php"); // Include globals;
header('Content-Type: application/json');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $assn_ID = $_POST['assn_ID'] ?? '';
  if (!empty($assn_ID)) {
    // Use the absolute path directly from config.php
    $filePath = $path_userfiles . $assn_ID . "/Profile_" . $assn_ID . ".json";
    if (file_exists($filePath)) {
      $jsonData = file_get_contents($filePath);
      // The save time travels in a header so the profile JSON itself is unchanged
      header('X-Profile-Saved-At: ' . filemtime($filePath));
      echo $jsonData;
    } else {
      http_response_code(404);
      echo json_encode(['message' => 'File not found. The filePath: ' . $filePath]);
      echo "The filePath: " . $filePath;
    }
  } else {
    http_response_code(400);
    echo json_encode(['message' => 'Invalid request.']);
  }
} else {
  http_response_code(405);
  echo json_encode(['message' => 'Method not allowed.']);
}
