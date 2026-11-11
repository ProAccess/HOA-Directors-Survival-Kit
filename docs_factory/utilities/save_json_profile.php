<?php
session_start();
require_once __DIR__ . '/request_context.php';
initializeHoaRequestContext();
header('Content-Type: application/json');
if (hoaIsAuthorMode()) {
    http_response_code(409);
    echo json_encode(['message' => 'Use Save Test Profile in author mode; the normal profile was not changed.']);
    exit;
}

require_once __DIR__ . '/../src/LegalPackageResolver.php';
require_once __DIR__ . '/../../vendor/autoload.php';

use HOAKit\LegalPackageResolver;

// Enable error logging for debugging
error_log("save_json_profile.php: Starting profile save process");

$data = json_decode(file_get_contents('php://input'), true);

error_log("save_json_profile.php: Received data: " . print_r($data, true));

if (isset($data['assn_ID']) && !empty($data['assn_ID'])) {
    $assn_ID = $data['assn_ID'];
    $JsonData = $data['JsonData'];

    // Create the directory path
    $userDir = "../userfiles/" . $assn_ID;
    $filePath = $userDir . "/Profile_" . $assn_ID . ".json";

    error_log("save_json_profile.php: Target directory: " . $userDir);
    error_log("save_json_profile.php: Target file: " . $filePath);

    // Create directory if it doesn't exist
    if (!is_dir($userDir)) {
        error_log("save_json_profile.php: Creating directory: " . $userDir);
        if (!mkdir($userDir, 0777, true)) {
            error_log("save_json_profile.php: Failed to create directory: " . $userDir);
            http_response_code(500);
            echo json_encode(['message' => 'Failed to create user directory.']);
            exit;
        }
    }

    // Validate that we have JsonData
    if (empty($JsonData)) {
        error_log("save_json_profile.php: JsonData is empty");
        http_response_code(400);
        echo json_encode(['message' => 'JsonData is empty.']);
        exit;
    }

    error_log("save_json_profile.php: Attempting to save to: " . $filePath);

    //if (file_put_contents($filePath, json_encode($JsonData))) {
    if (file_put_contents($filePath, $JsonData)) {
        error_log("save_json_profile.php: Successfully saved profile");

        // Derive and cache the user's jurisdiction from state_abbr so the
        // Jurisdiction Customizations badge reflects the correct jurisdiction.
        $profileData = json_decode($JsonData, true);
        // Profile fields are stored as objects with a 'value' key e.g. {"state_abbr":{"value":"CA",...}}
        $stateAbbrField = $profileData['state_abbr'] ?? null;
        $stateAbbr = is_array($stateAbbrField)
            ? trim((string)($stateAbbrField['value'] ?? ''))
            : trim((string)($stateAbbrField ?? ''));
        if ($stateAbbr !== '') {
            $_SESSION['state_abbr']       = $stateAbbr;
            $_SESSION['own_jurisdiction'] = LegalPackageResolver::jurisdictionKey($stateAbbr);
            error_log("save_json_profile.php: Set own_jurisdiction=" . $_SESSION['own_jurisdiction'] . " from state_abbr=$stateAbbr");
        }

        http_response_code(200);
        echo json_encode(['message' => 'JSON profile file saved successfully.']);
    } else {
        error_log("save_json_profile.php: Failed to write file: " . $filePath);
        http_response_code(500);
        echo json_encode(['message' => 'Server error when saving JSON profile.']);
    }
} else {
    error_log("save_json_profile.php: Invalid data - missing or empty assn_ID");
    http_response_code(400);
    echo json_encode(['message' => 'Invalid JSON data.']);
}
