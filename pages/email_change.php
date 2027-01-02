<?php
// Changes the sign-in e-mail address in two steps: a signed-in user asks for the change
// (new address twice plus current password), then confirms it from the link e-mailed to
// the new address by entering the password again. See password_reset.php for the helpers.
session_start();
include_once("../docs_factory/config.php"); // Include globals
include_once("../hoa_kit_db.php");
require_once("../docs_factory/utilities/password_reset.php");

use HOAKit\Db;

$homepage = $_SESSION['homepage'] ?? '/pages/profiler_form.php';
$confirming = isset($_REQUEST['sig']);
$formError = '';
$errors = ['new1' => '', 'new2' => '', 'password' => ''];
$done = '';
$newEmail = trim((string)($_REQUEST['new'] ?? $_POST['new1'] ?? ''));

if ($confirming) {
	$link = verify_email_change_link((string)($_REQUEST['uid'] ?? ''), $newEmail, (string)($_REQUEST['tm'] ?? ''), (string)($_REQUEST['sig'] ?? ''));
	$user = $link['user'];
	$formError = $link['error'];
	if ($link['ok'] && $_SERVER['REQUEST_METHOD'] === 'POST') {
		$password = (string)($_POST['current_pw'] ?? '');
		$addressError = email_change_address_error($newEmail, $user['login_email'], (int)$user['uid']);
		if (!verifyPassword(password_input_for_hash($password), $user['login_email'], (string)$user['pw_hash'])) {
			$errors['password'] = 'That password is not correct';
		} elseif ($addressError !== '') {
			$formError = $addressError;
		} elseif (apply_email_change($user, $newEmail, $password)) {
			if ((int)($_SESSION['uid'] ?? 0) === (int)$user['uid']) {
				$_SESSION['user_email'] = $newEmail;
				if (isset($_SESSION['email'])) $_SESSION['email'] = $newEmail;
			}
			$done = 'Your sign-in e-mail is now ' . $newEmail . '. Use it, with your usual password, the next time you sign in.';
		} else {
			$formError = 'Your sign-in e-mail could not be changed. Please request a new link and try again.';
		}
	}
} else {
	if (empty($_SESSION['login']) || empty($_SESSION['uid'])) {
		header('Location: /pages/login.php?return_url=' . rawurlencode('/pages/email_change.php'));
		exit;
	}
	if (empty($_SESSION['email_change_csrf'])) {
		$_SESSION['email_change_csrf'] = bin2hex(random_bytes(32));
	}
	$user = Db::fetchOne('SELECT uid, login_email, pw_hash FROM users WHERE uid = ?', [(int)$_SESSION['uid']]);
	if ($user === null) {
		$formError = 'Your account could not be found. Please log out and log in again.';
	} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
		if (!hash_equals($_SESSION['email_change_csrf'], (string)($_POST['csrf'] ?? ''))) {
			$formError = 'Your session changed while this page was open. Please try again.';
		} else {
			$errors['new1'] = email_change_address_error($newEmail, $user['login_email'], (int)$user['uid']);
			if (strcasecmp($newEmail, trim((string)($_POST['new2'] ?? ''))) !== 0) {
				$errors['new2'] = 'The two addresses are not the same';
			}
			if (!verifyPassword(password_input_for_hash((string)($_POST['current_pw'] ?? '')), $user['login_email'], (string)$user['pw_hash'])) {
				$errors['password'] = 'Your current password is not correct';
			}
			if (implode('', $errors) === '') {
				$status = send_email_change_link($user, $newEmail);
				if ($status === 'sent') {
					$done = 'We e-mailed a confirmation link to ' . $newEmail . '. Open it within '
						. (int)round(PASSWORD_RESET_LINK_LIFETIME_SECS / 60) . ' minutes and enter your password to finish. '
						. 'Until then, keep signing in with ' . $user['login_email'] . '.';
				} elseif ($status === 'throttled') {
					$formError = 'A confirmation link was sent to that address in the last few minutes. Please check its inbox, including the junk folder, or try again shortly.';
				} else {
					$formError = 'We could not send the confirmation e-mail. Please try again later or contact support.';
				}
			}
		}
	}
}
$error = static fn(string $key): string => '<span class="error" style="color:red">' . htmlspecialchars($errors[$key]) . '</span>';
?>
<!DOCTYPE html>
<!-- This comment line needed for bootstrap to work on mobile devices -->
<html lang="en">

<head>
	<meta charset="UTF-8">
	<meta http-equiv="X-UA-Compatible" content="IE=edge">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex">
	<title>Change Sign-in E-mail</title>
	<link href="/css/bootstrap.min.css" rel="stylesheet" type="text/css">
	<link href="/css/style_sheet.css" rel="stylesheet" type="text/css">
</head>

<body class="img-responsive">
	<?php include_once("../pages/nav_header.php"); ?>
	<div class="container-fluid">
		<span class="text_column">
			<section class="section_well_translucent" style="max-width: 800px; margin-left: auto; margin-right: auto">
				<br>
				<h3>Change Sign-in E-mail</h3>
				<?php if ($done !== ''): ?>
					<p style="color: green"><?php echo htmlspecialchars($done); ?></p>
					<p style="text-align: center"><a class="dialog-button button-default" href="<?php echo htmlspecialchars($homepage); ?>">Done</a></p>
				<?php elseif ($confirming): ?>
					<?php if ($user !== null): ?>
						<p>Enter your password to make <strong><?php echo htmlspecialchars($newEmail); ?></strong> your sign-in e-mail. Your password stays the same.</p>
						<form method="POST" action="/pages/email_change.php">
							<?php foreach (['uid', 'new', 'tm', 'sig'] as $param): ?>
								<input type="hidden" name="<?php echo $param; ?>" value="<?php echo htmlspecialchars((string)($_REQUEST[$param] ?? '')); ?>">
							<?php endforeach; ?>
							<input type="email" name="username" value="<?php echo htmlspecialchars($user['login_email']); ?>" autocomplete="username" readonly hidden>
							<row>
								<div class="col-5"><label for="email_change_current_pw">Password</label></div>
								<div class="col-6"><input type="password" id="email_change_current_pw" name="current_pw" size="35" placeholder="Password" autocomplete="current-password" required autofocus><br><?php echo $error('password'); ?></div>
							</row>
							<p style="color: red"><?php echo htmlspecialchars($formError); ?></p>
							<p style="text-align: center"><button class="dialog-button button-default" type="submit">Change Sign-in E-mail</button></p>
						</form>
					<?php else: ?>
						<p style="color: red"><?php echo htmlspecialchars($formError); ?></p>
					<?php endif; ?>
				<?php elseif ($user !== null): ?>
					<p>You sign in with <strong><?php echo htmlspecialchars($user['login_email']); ?></strong>, and the Kit's e-mails go there. To use a different address, enter it twice and your current password. We'll e-mail the new address a link to confirm the change; nothing changes until you open it.</p>
					<form method="POST" action="/pages/email_change.php">
						<input type="hidden" name="csrf" value="<?php echo htmlspecialchars($_SESSION['email_change_csrf']); ?>">
						<input type="email" name="username" value="<?php echo htmlspecialchars($user['login_email']); ?>" autocomplete="username" readonly hidden>
						<row>
							<div class="col-5"><label for="email_change_new1">New e-mail address</label></div>
							<div class="col-6"><input type="email" id="email_change_new1" name="new1" size="35" value="<?php echo htmlspecialchars($newEmail); ?>" placeholder="name@example.com" autocomplete="email" required autofocus><br><?php echo $error('new1'); ?></div>
						</row>
						<row>
							<div class="col-5"><label for="email_change_new2">New e-mail address again</label></div>
							<div class="col-6"><input type="email" id="email_change_new2" name="new2" size="35" placeholder="name@example.com" autocomplete="off" required><br><?php echo $error('new2'); ?></div>
						</row>
						<row>
							<div class="col-5"><label for="email_change_current_pw">Current password</label></div>
							<div class="col-6"><input type="password" id="email_change_current_pw" name="current_pw" size="35" placeholder="Current password" autocomplete="current-password" required><br><?php echo $error('password'); ?></div>
						</row>
						<p style="color: red"><?php echo htmlspecialchars($formError); ?></p>
						<p style="text-align: center">
							<a class="dialog-button" href="/pages/edit_account_form.php" style="margin-right: 10px">Cancel</a>
							<button class="dialog-button button-default" type="submit">Send Confirmation Link</button>
						</p>
					</form>
				<?php else: ?>
					<p style="color: red"><?php echo htmlspecialchars($formError); ?></p>
				<?php endif; ?>
			</section>
		</span>
	</div>

	<script src="../js/jquery-3.5.1.min.js"></script>
	<script src="../js/bootstrap-4.4.1.js"></script>
</body>

</html>
