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
$profileData = is_string($JsonData) ? json_decode($JsonData, true) : null;

if (!hoaValidAssociationID($assn_ID)) {
    http_response_code(400);
    echo json_encode(['message' => 'The profile does not have a valid association ID yet.']);
    exit;
}
if (!is_array($profileData)) {
    http_response_code(400);
    echo json_encode(['message' => 'The profile data was empty or unreadable.']);
    exit;
}

try {
    $saved = hoaSaveAssociationProfile($assn_ID, $JsonData);
} catch (HoaAssociationAccessDenied $denied) {
    hoaSendAssociationDenied($denied);
} catch (RuntimeException $error) {
    error_log("save_json_profile.php: Could not save $assn_ID: " . $error->getMessage());
    http_response_code(500);
    echo json_encode(['message' => 'Server error when saving the profile.']);
    exit;
}

// Cache the jurisdiction for the Jurisdiction Customizations badge.
$stateAbbrField = $profileData['state_abbr'] ?? null;
$stateAbbr = is_array($stateAbbrField)
    ? trim((string)($stateAbbrField['value'] ?? ''))
    : trim((string)($stateAbbrField ?? ''));
if ($stateAbbr !== '') {
    $_SESSION['state_abbr']       = $stateAbbr;
    $_SESSION['own_jurisdiction'] = LegalPackageResolver::jurisdictionKey($stateAbbr);
}

http_response_code(200);
echo json_encode(['message' => 'JSON profile file saved successfully.'] + $saved);
