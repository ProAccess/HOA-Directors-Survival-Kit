<?php
session_start();
include_once("../config.php"); // Include globals; also enforces association access in normal mode
require_once __DIR__ . '/association_access.php';
header('Content-Type: application/json');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  http_response_code(405);
  echo json_encode(['message' => 'Method not allowed.']);
  exit;
}
$assn_ID = $_POST['assn_ID'] ?? '';
if (!hoaValidAssociationID($assn_ID)) {
  http_response_code(400);
  echo json_encode(['message' => 'Invalid request.']);
  exit;
}
if (hoaIsAuthorMode()) {
  http_response_code(409);
  echo json_encode(['message' => 'Use Load Test Profile in author mode.']);
  exit;
}
try {
  hoaAuthorizeAssociation($assn_ID, claimGuest: true);
} catch (HoaAssociationAccessDenied $denied) {
  hoaSendAssociationDenied($denied);
}
$filePath = hoaAssociationDir($assn_ID) . "/Profile_" . $assn_ID . ".json";
if (!is_file($filePath)) {
  http_response_code(404);
  echo json_encode(['message' => 'No saved profile was found for that association ID.']);
  exit;
}
// The save time travels in a header so the profile JSON itself is unchanged
header('X-Profile-Saved-At: ' . filemtime($filePath));
readfile($filePath);
