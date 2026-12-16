<?php
session_start();
include_once("../docs_factory/config.php"); // Inlude globals;
include_once("../docs_factory/utilities/secure.php"); // Inlude security functions;
include_once("../docs_factory/utilities/email.php"); // send_app_email() helper
include_once("../hoa_kit_db.php");
require_once("../vendor/autoload.php");

use HOAKit\Db;

// Get submitted e-mail address
$email = isset($_GET['em']) ? (string)$_GET['em'] : '';
$row = null;
$resetMailSent = false;
// Was this password reset authorized?
if (!empty($_SESSION["resetpassword"])) {
	$row = Db::fetchOne(
		"SELECT users.pw_hash FROM users
			INNER JOIN user_info ON users.uid=user_info.uid 
			WHERE login_email = ?",
		[$email]
	);
	if ($row !== null) { // If found user logon record
		$resetkey = genhash("", $email);	// Create the unique user password reset key
		$tm = time(); // Get seconds timestamp
		// Create a url which we will direct them to reset their password
		$pwrurl = 'https://' . $_SERVER['SERVER_NAME'] . "/pages/pw_reset_form.php?" . http_build_query(['em' => $email, 'hs' => $resetkey, 'tm' => $tm]);
		// Set no-reply header
		$headers = 'From: ' . $noreply_email;
		// Mail them their key
		$mailbody = "(Replies to this e-mail address are not serviced.)\n\nSomeone has asked to reset the password for '" . $site_name . ".' If this was you, please click the link below. (If it does not work, please paste it into your web browser address bar.)\n\n" . $pwrurl . "\n\nThanks,\nWeb administrator";
		$resetMailSent = send_app_email($email, "Password Reset - HOA Directors' Survival Kit", $mailbody, $headers);
		//		echo "Your password recovery key has been sent to your e-mail address.";
		//echo "<script type='text/javascript'>alert('tm: " . $tm . "');</script>";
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
	<title>
		Password Reset
	</title>
	<!-- Bootstrap -->
	<link href="/css/bootstrap.min.css" rel="stylesheet" type="text/css">
	<link href="/css/style_sheet.css" rel="stylesheet" type="text/css">
	<!-- Prevent Enter key from submitting form -->
	<script>
		function goBack() {
			window.history.back();
		}
	</script>

</head>

<body class="img-responsive">
	<?php include_once("../pages/nav_header.php"); // Inlude navigation header 
	?>
	<div class="container-fluid">
		<span class="text_column">
			<section class="section_well_translucent" style="max-width: 800px; margin-left: auto; margin-right: auto">
				<h3>Password Reset</h3>
				<p>
					<?php if ($row === null) {	// If e-mail not found or reset not authorized
						echo ("The e-mail address you entered has not been registered with this website. Please return to previous page to reenter.</p><p>&nbsp;</p><p style='text-align: center'><button class='btn-success btn-sm' onclick='goBack()'>Go Back</button>");
					} elseif (!$resetMailSent) {
						echo ("We could not send your password reset instructions. Please try again later or contact support.");
					} else {
						echo ("Instructions for resetting your password have been accepted for delivery to the e-mail address you previously provided us. If you haven't received them within a few minutes, please check your junk folder.");
					} ?>
				</p>
			</section>
		</span>
		<!-- text_column -->
	</div>

	<script src="../js/jquery-3.5.1.min.js"></script>
	<script src="../js/bootstrap-4.4.1.js"></script>
</body>

</html>