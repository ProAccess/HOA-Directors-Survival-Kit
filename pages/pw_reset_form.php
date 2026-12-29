<?php
session_start();
include_once("../docs_factory/config.php"); // Include globals
include_once("../hoa_kit_db.php");
require_once("../docs_factory/utilities/password_reset.php");

$linkEmail = (string)($_POST['em'] ?? $_GET['em'] ?? '');
$linkIssued = (string)($_POST['tm'] ?? $_GET['tm'] ?? '');
$linkSignature = (string)($_POST['sig'] ?? $_GET['sig'] ?? '');
$link = verify_password_reset_link($linkEmail, $linkIssued, $linkSignature);

$errors = ['pw1' => '', 'pw2' => ''];
$success = false;
$saveError = '';

if ($link['ok'] && $_SERVER['REQUEST_METHOD'] === 'POST') {
	$pw1 = (string)($_POST['login_pw1'] ?? '');
	$pw2 = (string)($_POST['login_pw2'] ?? '');
	$errors = validate_new_password($pw1, $pw2, $min_password_length);
	if ($errors['pw1'] === '' && $errors['pw2'] === '') {
		$success = set_user_password($link['email'], $pw1);
		if (!$success) {
			$saveError = 'Your password could not be changed. Please try again later or contact support.';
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
	<meta name="referrer" content="no-referrer">
	<title>Choose a New Password</title>
	<link href="/css/bootstrap.min.css" rel="stylesheet" type="text/css">
	<link href="/css/style_sheet.css" rel="stylesheet" type="text/css">
</head>

<body class="img-responsive">
	<?php include_once("../pages/nav_header.php"); ?>
	<div class="container-fluid">
		<span class="text_column">
			<section class="section_well_translucent" style="max-width: 800px; margin-left: auto; margin-right: auto">
				<br>
				<h3>Choose a New Password</h3>
				<?php if ($success): ?>
					<p style="color: green">Your password has been changed. Please log in with your new password.</p>
					<p style="text-align: center"><a class="dialog-button button-default" href="/pages/login.php">Log In</a></p>
				<?php elseif (!$link['ok']): ?>
					<p style="color: red"><?php echo htmlspecialchars($link['error']); ?></p>
					<p style="text-align: center"><a class="dialog-button button-default" href="/pages/pw_reset_request.php">Request a New Link</a></p>
				<?php else: ?>
					<form method="POST" action="/pages/pw_reset_form.php" autocomplete="off">
						<input type="hidden" name="em" value="<?php echo htmlspecialchars($linkEmail); ?>">
						<input type="hidden" name="tm" value="<?php echo htmlspecialchars($linkIssued); ?>">
						<input type="hidden" name="sig" value="<?php echo htmlspecialchars($linkSignature); ?>">
						<row>
							<div class="col-5">Your e-mail address</div>
							<div class="col-6"><input type="email" name="username" value="<?php echo htmlspecialchars($link['email']); ?>" size="35" autocomplete="username" readonly></div>
						</row>
						<row>
							<div class="col-5">New password</div>
							<div class="col-6"><input type="password" name="login_pw1" size="35" placeholder="At least <?php echo (int)$min_password_length; ?> characters" autocomplete="new-password" required autofocus><br>
								<span class="error" style="color:red"><?php echo htmlspecialchars($errors['pw1']); ?></span>
							</div>
						</row>
						<row>
							<div class="col-5">New password again</div>
							<div class="col-6"><input type="password" name="login_pw2" size="35" placeholder="New password again" autocomplete="new-password" required><br>
								<span class="error" style="color:red"><?php echo htmlspecialchars($errors['pw2']); ?></span>
							</div>
						</row>
						<p style="color: red"><?php echo htmlspecialchars($saveError); ?></p>
						<p style="text-align: center">
							<a class="dialog-button" href="/pages/login.php" style="margin-right: 10px">Cancel</a>
							<button class="dialog-button button-default" type="submit">Change Password</button>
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
