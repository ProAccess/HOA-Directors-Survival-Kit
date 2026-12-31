<?php
// Accepts an e-mailed invitation to become a director of an association (see association_access.php).
session_start();
include_once("../docs_factory/config.php"); // Include globals
require_once("../docs_factory/utilities/association_access.php");

$assnId = (string)($_POST['a'] ?? $_GET['a'] ?? '');
$token = (string)($_POST['t'] ?? $_GET['t'] ?? '');
$selfUrl = '/pages/accept_invite.php?' . http_build_query(['a' => $assnId, 't' => $token]);
$signedIn = hoaSignedInUid() !== null;
$accepted = false;
$error = '';

try {
	if (!hoaValidAssociationID($assnId) || !preg_match('/^[a-f0-9]{64}$/D', $token)) {
		$error = 'That invitation link is incomplete. Please open the link exactly as it appears in your e-mail.';
	} elseif ($signedIn && $_SERVER['REQUEST_METHOD'] === 'POST') {
		hoaAcceptInvite($assnId, $token, (string)($_SESSION['user_email'] ?? ''));
		$accepted = true;
	} elseif (!in_array(hash('sha256', $token), array_column(hoaReadInvites($assnId), 'token_hash'), true)) {
		$error = 'That invitation is not valid. It may have expired or already been used; ask a director to send a new one.';
	}
} catch (HoaAssociationAccessDenied | InvalidArgumentException | HoaInvitationStorageException $failure) {
	$error = $failure->getMessage();
}
$associationName = $error === '' ? hoaProfileName($assnId) : '';
?>
<!DOCTYPE html>
<!-- This comment line needed for bootstrap to work on mobile devices -->
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta http-equiv="X-UA-Compatible" content="IE=edge">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex">
	<meta name="referrer" content="no-referrer">
	<title>Accept Invitation</title>
	<link href="/css/bootstrap.min.css" rel="stylesheet" type="text/css">
	<link href="/css/style_sheet.css" rel="stylesheet" type="text/css">
</head>
<body class="img-responsive">
	<?php include_once("../pages/nav_header.php"); ?>
	<div class="container-fluid">
		<span class="text_column">
			<section class="section_well_translucent" style="max-width: 800px; margin-left: auto; margin-right: auto">
				<br>
				<h3>Join Your Board's Profile</h3>
				<?php if ($error !== ''): ?>
					<p style="color: red"><?php echo htmlspecialchars($error); ?></p>
					<p style="text-align: center"><a class="dialog-button button-default" href="/pages/profiler_form.php">Go to Your Profile</a></p>
				<?php elseif ($accepted): ?>
					<p style="color: green">Welcome aboard! You are now a director of <strong><?php echo htmlspecialchars($associationName); ?></strong> and can load, review and update its profile.</p>
					<p style="text-align: center"><a class="dialog-button button-default" href="/pages/profiler_form.php?<?php echo htmlspecialchars(http_build_query(['open_assn' => $assnId])); ?>">Open the Profile</a></p>
				<?php elseif (!$signedIn): ?>
					<p>You've been invited to help maintain the profile for <strong><?php echo htmlspecialchars($associationName); ?></strong>.</p>
					<p>Please sign in with the e-mail address the invitation was sent to. New here? Choose <em>Request Account</em> on the sign-in page; you'll come right back to this invitation.</p>
					<p style="text-align: center"><a class="dialog-button button-default" href="/pages/login.php?<?php echo htmlspecialchars(http_build_query(['return_url' => $selfUrl])); ?>">Sign In</a></p>
				<?php else: ?>
					<p>You've been invited to help maintain the profile for <strong><?php echo htmlspecialchars($associationName); ?></strong>.</p>
					<p>Accepting lets you load the profile from any computer, update it, and invite other directors.</p>
					<form method="POST" action="/pages/accept_invite.php">
						<input type="hidden" name="a" value="<?php echo htmlspecialchars($assnId); ?>">
						<input type="hidden" name="t" value="<?php echo htmlspecialchars($token); ?>">
						<p style="text-align: center">
							<a class="dialog-button" href="/pages/profiler_form.php" style="margin-right: 10px">Not Now</a>
							<button class="dialog-button button-default" type="submit">Accept Invitation</button>
						</p>
					</form>
				<?php endif; ?>
			</section>
		</span>
	</div>
	<script src="../js/jquery-3.5.1.min.js"></script>
	<script src="../js/bootstrap-4.4.1.js"></script>
</body>
</html>
