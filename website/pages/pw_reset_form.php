<?php
// Rev. 7/7/19 George Markle   Need to regen pw using latest method in cplakes.php
//include_once( "./check.php" );
session_start();
include_once("../docs_factory/config.php"); // Include globals;
include_once("../docs_factory/utilities/secure.php"); // Inlude security functions;
include_once("../Connections/hoa_kit_db.php");
// define form variables and set to empty values
$success = false; // Init success flag
$fatal_error = false;	// Init fatal error message
$pwchange_error = "";	// Init error message
$login_email = $login_pw = $login_pw1 = $login_pw2 = "";
$login_emailErr = $login_pw1Err = $login_pw2Err = $pwchange_error = "";
$login_email = $_GET['em'];
$hash = $_REQUEST['hs']; // Get sent hash
$t_original = $_REQUEST['tm']; // Get timestamp seconds
$t_now = $t = time(); // Get seconds timestamp
$t_elapsed = $t_now - $t_original;
if ($t_elapsed > $timeout_duration) {
	$pwchange_error = "Sorry, that password reset link has expired."; // Set error msg
	$success = false;
	$fatal_error = true;
} else if ($_SERVER["REQUEST_METHOD"] == "POST") { // If form submitted
	/* 	if (empty($_POST["login_email"])) {
		$login_emailErr = "Your e-mail address is required";
	} else {
		$login_email = protect_input($_POST["login_email"]);
		if (!filter_var($login_email, FILTER_VALIDATE_EMAIL)) {
			$login_emailErr = "Your e-mail address appears to be in an incorrect format";
		}
	}
 */
	if (empty($_POST["login_pw1"])) {
		$login_pw1Err = "Password is required";
	} elseif (strlen($_POST["login_pw1"]) < $min_password_length) {
		$login_pw1Err = "Password must be at least $min_password_length characters";
	} else {
		$login_pw1 = protect_input($_POST["login_pw1"]);
	}
	if (empty($_POST["login_pw2"])) {
		$login_pw2Err = "Password is required";
	} elseif (strlen($_POST["login_pw2"]) < $min_password_length) {
		$login_pw2Err = "Password must be minumum number of $min_password_length characters";
	} elseif (!empty($_POST["login_pw1"]) and !empty($_POST["login_pw2"]) and $_POST["login_pw1"] != $_POST["login_pw2"]) {
		$login_pw2Err = "Passwords are not the same";
	} else {
		$login_pw2 = protect_input($_POST["login_pw2"]);
	}

	$formError = $login_emailErr . $login_pw1Err . $login_pw2Err;	// Concatenate error messages
	if ($formError == "") { // If no errors, proceed to password reset
		$resetkey = genhash("", $login_email);	// Recreate unique user reset key
		if ($resetkey != $hash) { // Does the new reset key match the one sent? 
			$pwchange_error = "Sorry, that e-mail address is not registered.";
			$success = false;
			$fatal_error = true;
		} else {
			$pw_hash = genhash($login_pw1, $login_email);
			$sql = "SELECT login_email FROM users WHERE login_email='$login_email'";
			$result = mysqli_query($conn, $sql);
			$row = mysqli_fetch_array($result, MYSQLI_ASSOC);
			if (mysqli_num_rows($result) > 0) { // Found record
				$user_type == 'user';
				$sql = "UPDATE users SET pw_hash='$pw_hash', login_email='$login_email' WHERE login_email='$login_email'"; // Change password
				$result = mysqli_query($conn, $sql);
				if ($conn->query($sql) === TRUE) {
					$success = true; // Set success flag
				} else {
					$success = false; // Set msg
					$pwchange_error = "Change was not successful";
				}
			}
		}
	}
}

function protect_input($data)
{
	$data = trim($data);
	$data = stripslashes($data);
	$data = htmlspecialchars($data);
	return $data;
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
	<script type="text/javascript">
		function stopRKey(evt) {
			var evt = (evt) ? evt : ((event) ? event : null);
			var node = (evt.target) ? evt.target : ((evt.srcElement) ? evt.srcElement : null);
			if ((evt.keyCode == 13) && (node.type == "text")) {
				return false;
			}
		}
		document.onkeypress = stopRKey;
	</script>
</head>

<body class="img-responsive">
	<?php include_once("../pages/nav_header.php"); // Inlude navigation header 
	?>
	<div class="container-fluid">
		<span class="text_column">
			<section class="section_well_translucent" style="max-width: 800px; margin-left: auto; margin-right: auto">
				<br>
				<h3>Password Reset</h3>
				<p>
				<section class="section_well_translucent" style="max-width: 600px; margin-left: auto; margin-right: auto">
					<form name="login" id="login" action="<?php ($_SERVER['PHP_SELF']); ?>" method="POST">
						<p>&nbsp;</p>
						<row>
							<div class="form_grp form_field">
								<div class="form_field_label indent_small">Your e-mail address<span class="required">*</span>
								</div>
								<div class="form_field_input"><span class="field_input"><input type="text" name="login_email" value="<?php echo $login_email; ?>" size="35" placeholder="E-mail" disabled /></span>
									<span class="error">
										<?php echo $login_emailErr; ?>
									</span>
								</div>
							</div><br>
						</row>
						<?php echo '
						<row>
							<div class="form_grp form_field">
								<div class="form_field_label indent_small">New password<span class="required">*</span>
								</div>
								<div class="form_field_input"><span class="field_input"><input type="password" name="login_pw1" value="<?php echo $login_pw1; ?>" size="35" placeholder="New password" /></span>
									<span class="error">
										<?php echo $login_pw1Err; ?>
									</span>
								</div>
							</div><br>
						</row>
						<row>
							<div class="form_grp form_field">
								<div class="form_field_label indent_small">New password again<span class="required">*</span>
								</div>
								<div class="form_field_input"><span class="field_input"><input type="password" name="login_pw2" value="<?php echo $login_pw2; ?>" size="35" placeholder="New password again" /></span>
									<span class="error">
										<?php echo $login_pw2Err; ?>
									</span>
								</div>
							</div><br>
						</row>
						<p>&nbsp;
							<span class="error">
								<?php echo $pwchange_error; ?>
							</span>
						</p>
						' ?>
						<p style="text-align: center">
							<?php
							if ($success) {
								echo ("
								<p style='color: green; text-align: center'>Your password has been successfully reset.</p><br>
								<p style='text-align: center'><button type='button' class='btn-md btn-success' onclick='document.location=&apos;../index.php&apos;';>Cool</button></p>");
							} else {
								if ($fatal_error) {	// If fatal error, no submit button
									echo ("<p style='text-align: center'><button type='button' class='btn-md btn-success' onclick='<document.location=\'../index.php\'>Darn</p>");
								} else	// If no fatal error, normal submit button
									echo ("<p style='text-align: center'><button type='submit' class='btn-md btn-success'>Submit</button></p>");
							} ?>
					</form>
				</section>
		</span>
		<!-- text_column -->
	</div>
	<!-- Modal dialog for indicating success -->
	<!-- 	<div id="dialog-overlay"></div>
	<div id="dialog">
		<h3>Success</h3>
		<p>Your new account has been created.</p><br>
		<p style="text-align: center"><a href="../index.php" class="btn-sm btn-success" role="button">Link Button</a></p>
	</div>
	-->
	<script src="../js/jquery-3.5.1.min.js"></script>
	<script src="../js/bootstrap-4.4.1.js"></script>
</body>

</html>