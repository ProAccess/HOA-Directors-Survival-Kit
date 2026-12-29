<?php
session_start();
include_once("../docs_factory/config.php"); // Include globals
include_once("../hoa_kit_db.php");
require_once("../docs_factory/utilities/password_reset.php");

$email = trim((string)($_POST['email'] ?? $_GET['em'] ?? ''));
$emailErr = '';
$resetStatus = null; // null = show the request form

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
		$emailErr = 'Please enter a valid e-mail address.';
	} else {
		$resetStatus = send_password_reset_email($email);
	}
}
$minutes = (int)round(PASSWORD_RESET_LINK_LIFETIME_SECS / 60);
?>
<!DOCTYPE html>
<!-- This comment line needed for bootstrap to work on mobile devices -->
<html lang="en">

<head>
	<meta charset="UTF-8">
	<meta http-equiv="X-UA-Compatible" content="IE=edge">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex">
	<title>Password Reset</title>
	<link href="/css/bootstrap.min.css" rel="stylesheet" type="text/css">
	<link href="/css/style_sheet.css" rel="stylesheet" type="text/css">
</head>

<body class="img-responsive">
	<?php include_once("../pages/nav_header.php"); ?>
	<div class="container-fluid">
		<span class="text_column">
			<section class="section_well_translucent" style="max-width: 800px; margin-left: auto; margin-right: auto">
				<br>
				<h3>Password Reset</h3>
				<?php if ($resetStatus === 'failed'): ?>
					<p>We could not send your password reset e-mail. Please try again later or contact support.</p>
					<p style="text-align: center"><a class="dialog-button" href="/pages/login.php">Back to Login</a></p>
				<?php elseif ($resetStatus !== null): // 'sent', 'throttled' and 'unknown' share one message so the page does not reveal which addresses have accounts ?>
					<p>If an account uses <strong><?php echo htmlspecialchars($email); ?></strong>, we have sent it a link for choosing a new password. The link works once and expires in <?php echo $minutes; ?> minutes.</p>
					<p>If it hasn't arrived within a few minutes, check your junk or spam folder. To prevent abuse, we send no more than one reset e-mail to an address every few minutes.</p>
					<p style="text-align: center"><a class="dialog-button" href="/pages/login.php">Back to Login</a></p>
				<?php else: ?>
					<p>Enter the e-mail address you use to log in, and we will send you a link for choosing a new password.</p>
					<form method="POST" action="/pages/pw_reset_request.php">
						<row>
							<div class="col-5">Your e-mail address</div>
							<div class="col-6"><input type="email" name="email" value="<?php echo htmlspecialchars($email); ?>" size="35" placeholder="E-mail" autocomplete="email" required autofocus><br>
								<span class="error" style="color:red"><?php echo htmlspecialchars($emailErr); ?></span>
							</div>
						</row>
						<p style="text-align: center; margin-top: 1rem">
							<a class="dialog-button" href="/pages/login.php" style="margin-right: 10px">Cancel</a>
							<button class="dialog-button button-default" type="submit">Send Reset Link</button>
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
