<?php
session_start();
include_once("../docs_factory/config.php"); // Include globals
include_once("../hoa_kit_db.php");
require_once("../docs_factory/utilities/password_reset.php");

use HOAKit\Db;

if (empty($_SESSION['login']) || empty($_SESSION['uid'])) {
	header('Location: /pages/login.php?return_url=' . rawurlencode('/pages/pw_change_form.php'));
	exit;
}
if (empty($_SESSION['pw_change_csrf'])) {
	$_SESSION['pw_change_csrf'] = bin2hex(random_bytes(32));
}

$user = Db::fetchOne('SELECT login_email, pw_hash FROM users WHERE uid = ?', [(int)$_SESSION['uid']]);
$errors = ['current' => '', 'pw1' => '', 'pw2' => ''];
$success = false;
$formError = $user === null ? 'Your account could not be found. Please log out and log in again.' : '';

if ($user !== null && $_SERVER['REQUEST_METHOD'] === 'POST') {
	if (!hash_equals($_SESSION['pw_change_csrf'], (string)($_POST['csrf'] ?? ''))) {
		$formError = 'Your session changed while this page was open. Please try again.';
	} else {
		$current = (string)($_POST['current_pw'] ?? '');
		$pw1 = (string)($_POST['login_pw1'] ?? '');
		$pw2 = (string)($_POST['login_pw2'] ?? '');
		if (!hash_equals((string)$user['pw_hash'], genHash(password_input_for_hash($current), $user['login_email']))) {
			$errors['current'] = 'Your current password is not correct';
		}
		$errors = array_merge($errors, validate_new_password($pw1, $pw2, $min_password_length));
		if (implode('', $errors) === '') {
			$success = set_user_password($user['login_email'], $pw1);
			if ($success) {
				$_SESSION['pw_change_csrf'] = bin2hex(random_bytes(32));
			} else {
				$formError = 'Your password could not be changed. Please try again later or contact support.';
			}
		}
	}
}
?>
<!DOCTYPE html>
<!-- This comment line needed for bootstrap to work on mobile devices -->
<html lang="en">

<head>
	<meta charset="UTF-8">
	<meta http-equiv="X-UA-Compatible" content="IE=edge">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex">
	<title>Change Password</title>
	<link href="/css/bootstrap.min.css" rel="stylesheet" type="text/css">
	<link href="/css/style_sheet.css" rel="stylesheet" type="text/css">
</head>

<body class="img-responsive">
	<?php include_once("../pages/nav_header.php"); ?>
	<div class="container-fluid">
		<span class="text_column">
			<section class="section_well_translucent" style="max-width: 800px; margin-left: auto; margin-right: auto">
				<br>
				<h3>Change Password</h3>
				<?php if ($success): ?>
					<p style="color: green">Your password has been changed. Use your new password the next time you log in.</p>
					<p style="text-align: center"><a class="dialog-button button-default" href="<?php echo htmlspecialchars($_SESSION['homepage'] ?? '/pages/profiler_form.php'); ?>">Done</a></p>
				<?php else: ?>
					<form method="POST" action="/pages/pw_change_form.php">
						<input type="hidden" name="csrf" value="<?php echo htmlspecialchars($_SESSION['pw_change_csrf']); ?>">
						<input type="email" name="username" value="<?php echo htmlspecialchars($user['login_email'] ?? ''); ?>" autocomplete="username" readonly hidden>
						<row>
							<div class="col-5">Current password</div>
							<div class="col-6"><input type="password" name="current_pw" size="35" placeholder="Current password" autocomplete="current-password" required autofocus><br>
								<span class="error" style="color:red"><?php echo htmlspecialchars($errors['current']); ?></span>
							</div>
						</row>
						<row>
							<div class="col-5">New password</div>
							<div class="col-6"><input type="password" name="login_pw1" size="35" placeholder="At least <?php echo (int)$min_password_length; ?> characters" autocomplete="new-password" required><br>
								<span class="error" style="color:red"><?php echo htmlspecialchars($errors['pw1']); ?></span>
							</div>
						</row>
						<row>
							<div class="col-5">New password again</div>
							<div class="col-6"><input type="password" name="login_pw2" size="35" placeholder="New password again" autocomplete="new-password" required><br>
								<span class="error" style="color:red"><?php echo htmlspecialchars($errors['pw2']); ?></span>
							</div>
						</row>
						<p style="color: red"><?php echo htmlspecialchars($formError); ?></p>
						<p style="text-align: center">
							<a class="dialog-button" href="<?php echo htmlspecialchars($_SESSION['homepage'] ?? '/pages/profiler_form.php'); ?>" style="margin-right: 10px">Cancel</a>
							<button class="dialog-button button-default" type="submit">Change Password</button>
						</p>
						<p style="font-size: 90%">Forgot your current password? <a href="/pages/pw_reset_request.php?em=<?php echo rawurlencode($user['login_email'] ?? ''); ?>">E-mail me a reset link</a> instead.</p>
					</form>
				<?php endif; ?>
			</section>
		</span>
	</div>

	<script src="../js/jquery-3.5.1.min.js"></script>
	<script src="../js/bootstrap-4.4.1.js"></script>
</body>

</html>
