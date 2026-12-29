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

require_once __DIR__ . '/association_access.php';

$data = json_decode(file_get_contents('php://input'), true);
$assn_ID = is_array($data) ? ($data['assn_ID'] ?? '') : '';
$JsonData = is_array($data) ? ($data['JsonData'] ?? '') : '';

if (!hoaValidAssociationID($assn_ID)) {
    http_response_code(400);
    echo json_encode(['message' => 'The profile does not have a valid association ID yet.']);
    exit;
}
if (!is_string($JsonData) || !is_array(json_decode($JsonData, true))) {
    http_response_code(400);
    echo json_encode(['message' => 'The profile data was empty or unreadable.']);
    exit;
}

try {
    $access = hoaAuthorizeAssociation($assn_ID, true);
} catch (HoaAssociationAccessDenied $denied) {
    hoaSendAssociationDenied($denied);
}

$userDir = hoaAssociationDir($assn_ID);
$filePath = $userDir . "/Profile_" . $assn_ID . ".json";
if (!is_dir($userDir) && !mkdir($userDir, 0775, true) && !is_dir($userDir)) {
    error_log("save_json_profile.php: Failed to create directory for $assn_ID");
    http_response_code(500);
    echo json_encode(['message' => 'Failed to create the association folder.']);
    exit;
}

if (file_put_contents($filePath, $JsonData, LOCK_EX) !== false) {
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
    }

    http_response_code(200);
    echo json_encode([
        'message' => 'JSON profile file saved successfully.',
        'access' => $access,
        'savedAt' => filemtime($filePath),
    ]);
} else {
    error_log("save_json_profile.php: Failed to write profile for $assn_ID");
    http_response_code(500);
    echo json_encode(['message' => 'Server error when saving the profile.']);
}
