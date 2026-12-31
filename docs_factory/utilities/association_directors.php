<?php
// Directors of an association: list your associations, view and invite directors, remove or promote them.
// POST JSON {action, assn_ID?, email?, uid?}; requires sign-in and normal mode.
session_start();
include_once __DIR__ . '/../config.php'; // Also checks access to any association named in the request
require_once __DIR__ . '/association_access.php';
require_once __DIR__ . '/email.php';
require_once __DIR__ . '/password_reset.php';

header('Content-Type: application/json');

function directorsReply(int $status, array $body): never
{
    http_response_code($status);
    echo json_encode($body);
    exit;
}

// A JSON body cannot be sent by a plain cross-site form, which guards these actions against CSRF.
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !str_contains(strtolower($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json')) {
    directorsReply(405, ['success' => false, 'error' => 'Method not allowed.']);
}
if (hoaSignedInUid() === null) {
    directorsReply(401, ['success' => false, 'requiresLogin' => true, 'error' => 'Please sign in to manage your associations.']);
}
if (hoaIsAuthorMode()) {
    directorsReply(409, ['success' => false, 'error' => 'Directors are managed in normal mode.']);
}

$input = json_decode((string)file_get_contents('php://input'), true) ?: [];
$action = (string)($input['action'] ?? '');
$assnId = (string)($input['assn_ID'] ?? '');

try {
    if ($action === 'mine') {
        directorsReply(200, ['success' => true, 'associations' => hoaMyAssociations()]);
    }
    if (!hoaValidAssociationID($assnId)) {
        throw new InvalidArgumentException('Load or save your association\'s profile first.');
    }
    hoaRequireAssociationAccessTable();
    switch ($action) {
        case 'overview':
            break;
        case 'invite':
            $email = strtolower(trim((string)($input['email'] ?? '')));
            $invite = hoaCreateInvite($assnId, $email);
            $siteName = $GLOBALS['site_name'] ?? "Directors' Survival Kit";
            $inviter = trim((string)($_SESSION['user_name'] ?? '')) ?: 'A fellow director';
            $body = "(Replies to this e-mail address are not monitored.)\n\n"
                . $inviter . ' has invited you to help maintain the profile for ' . hoaProfileName($assnId)
                . ' on ' . $siteName . ".\n\n"
                . "To accept, open the link below, then sign in (or register) using this e-mail address. "
                . 'The invitation works once and expires in ' . (int)(HOA_INVITE_LIFETIME_SECS / 86400) . " days.\n\n"
                . password_reset_base_url() . $invite['path'] . "\n\n"
                . "If you were not expecting this, you can ignore this message.\n\n"
                . "Thanks,\nWeb administrator";
            $sent = send_app_email($email, "Invitation - HOA Directors' Survival Kit", $body,
                'From: ' . ($GLOBALS['noreply_email'] ?? 'no-reply@hoakit.org'));
            if (!$sent) {
                hoaDiscardUndeliveredInvite($assnId, $invite['token_hash']);
                throw new RuntimeException('The invitation e-mail could not be sent. Please try again later.');
            }
            break;
        case 'revoke':
            hoaRevokeInvite($assnId, (string)($input['email'] ?? ''));
            break;
        case 'remove':
            hoaRemoveDirector($assnId, (int)($input['uid'] ?? 0));
            break;
        case 'make_owner':
            hoaMakeOwner($assnId, (int)($input['uid'] ?? 0));
            break;
        default:
            throw new InvalidArgumentException('Unknown action.');
    }
    // After removing yourself there is nothing left to show.
    $overview = hoaAssociationRole($assnId) === null ? ['members' => [], 'invites' => [], 'role' => null] : hoaDirectorsOverview($assnId);
    directorsReply(200, ['success' => true] + $overview);
} catch (HoaAssociationAccessDenied $denied) {
    hoaSendAssociationDenied($denied);
} catch (InvalidArgumentException | RuntimeException $error) {
    directorsReply(400, ['success' => false, 'error' => $error->getMessage()]);
}
