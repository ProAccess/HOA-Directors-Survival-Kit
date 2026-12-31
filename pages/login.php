<?php
session_start();
include_once("../docs_factory/config.php"); // Inlude globals;
include_once("../docs_factory/utilities/secure.php"); // Inlude security functions;
include_once("../docs_factory/utilities/turnstile.php"); // Turnstile verification helpers
include_once("../hoa_kit_db.php");
require_once("../vendor/autoload.php");

use HOAKit\Db;

// Capture the return URL if provided
$return_url = '';
if (isset($_POST['return_url']) && !empty($_POST['return_url'])) {
	$return_url = $_POST['return_url'];
} elseif (isset($_GET['return_url'])) {
	$return_url = $_GET['return_url'];
} elseif (isset($_SERVER['HTTP_REFERER'])) {
	// Use the referring page, but only if it's from the same domain
	// and it's not the login or logout page
	$referer = $_SERVER['HTTP_REFERER'];
	$host = $_SERVER['HTTP_HOST'];
	if (
		strpos($referer, $host) !== false &&
		!strpos($referer, 'login.php') &&
		!strpos($referer, 'logout.php')
	) {
		$return_url = $referer;
	}
}

// Additional safety: If return_url points to login.php or logout.php, clear it
if (!empty($return_url) && (strpos($return_url, 'login.php') !== false || strpos($return_url, 'logout.php') !== false)) {
	$return_url = '';
}

// Only return to pages on this site (an absolute same-host URL is reduced to its path), never to another site or a script URL.
if ($return_url !== '') {
	$returnParts = parse_url((string)$return_url);
	if ($returnParts === false || isset($returnParts['scheme']) || isset($returnParts['host'])) {
		$sameHost = $returnParts !== false && in_array($returnParts['scheme'] ?? '', ['http', 'https'], true)
			&& strcasecmp($returnParts['host'] ?? '', (string)parse_url('//' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST)) === 0;
		$return_url = $sameHost ? ($returnParts['path'] ?? '/') . (isset($returnParts['query']) ? '?' . $returnParts['query'] : '') : '';
	}
	if (!str_starts_with($return_url, '/') || str_starts_with($return_url, '//') || str_contains($return_url, '\\')) {
		$return_url = '';
	}
}

$email = $login_pw = "";
$emailErr = $login_pwErr = $loginErr = "";
$captchaErr = "";
$turnstileLocalBypassActive = function_exists('is_turnstile_local_bypass_allowed') && is_turnstile_local_bypass_allowed();

if ($_SERVER["REQUEST_METHOD"] == "POST") {
	if (empty($_POST["email"])) {
		$emailErr = "<span style='color:red'>Your e-mail address is required</span>";
	} else {
		$email = protect_input($_POST["email"]);
		$email = filter_var($email, FILTER_SANITIZE_EMAIL);
		if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
			$emailErr = "<span style='color:red'>Your e-mail address appears to be in an incorrect format</span>";
		}
	}
	// Admin authorization is role-based via users.user_type (not email-based).
	if (empty($_POST["login_pw"])) {
		$login_pwErr = "<span style='color:red'>Password is required</span>";
	} else {
		// For login, accept any password length - minimum length only applies to password creation
		$login_pw = protect_input($_POST["login_pw"]);
	}

	if (is_turnstile_enabled()) {
		if (!empty($_POST['website_url'] ?? '')) {
			$captchaErr = "<span style='color:red'>Please retry sign-in.</span>";
		} else {
			$captchaResult = verify_turnstile_token(
				trim((string)($_POST['cf-turnstile-response'] ?? '')),
				trim((string)($_SERVER['REMOTE_ADDR'] ?? '')),
				'login'
			);
			if (empty($captchaResult['success'])) {
				$captchaErr = "<span style='color:red'>Please complete the CAPTCHA challenge.</span>";
			}
		}
	}

	$formError = $emailErr . $login_pwErr . $captchaErr;
	if ($formError === "") { // If no errors process form
		if (strlen($email . $login_pw) > 0) { // If an entry already has been made
			error_log("LOGIN DEBUG: Attempting login for email: " . $email);
			try {
				$rows = Db::fetchAll(
					"SELECT users.uid, users.pw_hash, users.login_email, users.user_type, users.is_suspended,
							user_info.name_first, user_info.name_last,
							user_info.state_abr,
							user_info.enable_author_mode,
							user_info.enable_legal_maint,
							user_info.enable_system_legal_maint
							FROM users
					LEFT JOIN user_info ON users.uid=user_info.uid
					WHERE login_email = ?",
					[$email]
				);
			} catch (\Throwable $e) {
				error_log("LOGIN ERROR: Query failed: " . $e->getMessage());
				$rows = false;
			}
			if ($rows === false) {
				$loginErr = "<span style='color:red'>Temporary login issue. Please try again.</span>";
			} elseif (count($rows) > 0) { // If found user logon record
				$row = $rows[0];
				$row_count = count($rows);
				error_log("LOGIN DEBUG: Query executed, rows found: " . $row_count);
				$pw_hash = $row['pw_hash']; // Get password hash
				error_log("LOGIN DEBUG: Password hash retrieved");
				if (verifyPassword($login_pw, (string)$row['login_email'], (string)$pw_hash)) {	// If password is correct
					error_log("LOGIN DEBUG: Password correct!");
					if (passwordHashNeedsUpgrade((string)$pw_hash)) {
						try {
							// The pw_hash condition keeps a concurrent password change from being overwritten.
							Db::execute('UPDATE users SET pw_hash = ? WHERE uid = ? AND pw_hash = ?',
								[hashPassword($login_pw), (int)$row['uid'], $pw_hash]);
						} catch (\Throwable $e) {
							error_log("LOGIN WARNING: Password hash upgrade failed: " . $e->getMessage());
						}
					}
					if (!empty($row['is_suspended'])) {
						error_log("LOGIN DEBUG: Account is suspended, blocking login");
						$loginErr = "<span style='color:red'>This account has been suspended. Please contact an administrator.</span>";
					} elseif ($row_count == 1) { // If found user logon record
						error_log("LOGIN DEBUG: Setting session variables...");
						$_SESSION['uid'] = $row['uid']; // Store the user ID
						$_SESSION['user_email'] = $row['login_email']; // Get user e-mail
						$_SESSION['user_type'] = (int)($row['user_type'] ?? USER_TYPE_USER); // Role from users.user_type
						$_SESSION['is_admin'] = ($_SESSION['user_type'] === USER_TYPE_ADMIN) ? 1 : 0; // Backward-compatible helper
						// SIMPLIFIED ARCHITECTURE: author_id is now just the uid (user ID)
						// We keep the author_id variable name throughout the codebase for consistency,
						// but it's populated from uid instead of a separate calculated field
						$_SESSION['author_id'] = $row['uid']; // Author ID is simply the user ID
						$_SESSION['is_author'] = !empty($row['enable_author_mode']); // Author status based on enable_author_mode flag
						$_SESSION['enable_legal_maint'] = !empty($row['enable_legal_maint']); // Can manage author-layer legal packages
						$_SESSION['enable_system_legal_maint'] = !empty($row['enable_system_legal_maint']); // Can also edit system-base legal packages
						$_SESSION['has_clients'] = $row['has_clients'] ?? 0; // Get clients status (handle NULL)
						$_SESSION['user_name_first'] = $row['name_first'] ?? 'User'; // Get user name (handle NULL)
						$_SESSION['user_name_last'] = $row['name_last'] ?? ''; // Get user name (handle NULL)
						$_SESSION['user_name'] = trim($_SESSION['user_name_first'] . " " . $_SESSION['user_name_last']);
						$stateAbbr = strtolower(trim((string)($row['state_abr'] ?? '')));
						if ($stateAbbr !== '') {
							$_SESSION['state_abbr'] = $stateAbbr;
							$_SESSION['state_abr'] = $stateAbbr; // Backward-compatible alias
							unset($_SESSION['own_jurisdiction']); // Recompute from current login context
						} else {
							unset($_SESSION['state_abbr'], $_SESSION['state_abr'], $_SESSION['own_jurisdiction']);
						}
						$_SESSION['last_activity'] = time(); // Update the last activity time
						$_SESSION['login'] = 1; // User is logged in
						$loginErr = ""; // No error
						error_log("LOGIN DEBUG: Session set - uid=" . $_SESSION['uid'] . ", login=" . $_SESSION['login']);

						// Determine where to redirect after login
						$redirect_url = $_SESSION['homepage']; // Default fallback
						if (!empty($return_url)) {
							$redirect_url = $return_url;
						} elseif (isset($_SESSION['intended_url'])) {
							$redirect_url = $_SESSION['intended_url'];
							unset($_SESSION['intended_url']); // Clear it after use
						}
						error_log("LOGIN DEBUG: Redirect URL: " . $redirect_url);
						error_log("LOGIN DEBUG: Headers sent: " . (headers_sent() ? 'YES' : 'NO'));

						// Try PHP redirect first
						if (!headers_sent()) {
							error_log("LOGIN DEBUG: Attempting header redirect...");
							header("Location: " . $redirect_url);
							exit;
						} else {
							error_log("LOGIN DEBUG: Headers already sent, using JavaScript");
							// Fallback to JavaScript redirect if headers already sent
							echo "<script>window.location.href = '" . htmlspecialchars($redirect_url, ENT_QUOTES) . "';</script>";
							exit;
						}
					} else { // Incorrect owner password
						error_log("LOGIN DEBUG: Row count check failed");
						$loginErr = "<span style='color:red'>Incorrect e-mail or password</span>"; // Bad password
					}
				} else { // Incorrect password
					error_log("LOGIN DEBUG: Password mismatch");
					$loginErr = "<span style='color:red'>Incorrect e-mail or password</span>"; // Bad password
				}
			} else { // Bad login
				error_log("LOGIN DEBUG: No user found with that email");
				$loginErr = "<span style='color:red'>No account found with that e-mail address</span>"; // Bad e-mail
			}
		}
	}
}

function protect_input($data)
{ // Safeguard data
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
	<title>Login</title>
	<?php if (is_turnstile_enabled()): ?>
		<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
	<?php endif; ?>
	<!-- Bootstrap -->
	<link href="/css/bootstrap.min.css" rel="stylesheet" type="text/css">
	<link href="/css/style_sheet.css" rel="stylesheet" type="text/css">
	<link href="/css/style_sheet.css" rel="stylesheet" type="text/css"> <!-- Local stylesheet -->
	<!--<link rel="icon" type="image/png" href="../images/favicon.png">-->

	</style>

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

		function resetPWdialog() {
			var emailErr = "";
			var eml = document.getElementById("email").value;
			if (ValidateEmail(eml) != true) { // If no valid e-mail entered
				document.getElementById('emailErrMsg').innerHTML = "<span style='color:red'>A valid e-mail address is required to reset your password</span>";
			} else {
				const form = document.createElement('form');
				form.method = 'POST';
				form.action = './pw_reset_request.php';
				const field = document.createElement('input');
				field.type = 'hidden';
				field.name = 'email';
				field.value = eml.trim();
				form.appendChild(field);
				document.body.appendChild(form);
				form.submit();
			}
		}

		function requestAccount() { // Requesting new account
			let eml = document.getElementById("email").value;
			eml = (ValidateEmail(eml) === true ? "?mode=registration&email=" + eml : "?mode=registration");

			// Extract the original return_url from current page if it exists
			let urlParams = new URLSearchParams(window.location.search);
			let originalReturnUrl = urlParams.get('return_url');

			// If there's an original return_url, pass it along; otherwise use login.php as the return destination
			let returnUrl = originalReturnUrl || '/pages/login.php';
			let separator = eml.includes('?') ? '&' : '?';
			eml += separator + "return_url=" + encodeURIComponent(returnUrl);

			/* 			saveInfoDiv = document.getElementById('lastSavedSpan');
						saveInfoDiv.innerHTML = lastSavedDate + ' ' + lastSavedTime;
			 */
			sessionStorage.setItem("newaccount", true);
			location.assign("/pages/edit_account_form.php" + eml); // Go here to request new account	
		}

		function ValidateEmail(x) {
			var eml = String(x);
			var atpos = eml.indexOf("@");
			var dotpos = eml.lastIndexOf(".");
			if (atpos < 1 || dotpos < atpos + 2 || dotpos + 2 >= eml.length) {
				return false;
			} else {
				return true;
			}
		}
	</script>
</head>

<body class="img-responsive">
	<?php include_once("../pages/nav_header.php"); // Inlude navigation header 
	?>
	<div class="container-fluid">
		<span class="text_column">
			<section class="section_well_translucent" style="max-width: 800px; margin-left: auto; margin-right: auto">
				<br>

				<!-- Session expiration message (hidden by default) -->
				<div id="sessionExpiredMsg" style="display: none; background: #f8d7da; color: #721c24; padding: 15px; margin-bottom: 20px; border-radius: 4px; border-left: 4px solid #dc3545; text-align: center;">
					<strong>⚠️ Your session has expired.</strong> Please sign in again.
				</div>

				<h3>Login</h3>
				<?php if (is_turnstile_enabled() && $turnstileLocalBypassActive): ?>
					<div style="font-size: 0.85em; color: #666; margin-bottom: 8px;">
						Dev note: local CAPTCHA bypass is active on this host.
					</div>
				<?php endif; ?>

				<?php if (!empty($_SESSION['sMsg'])): ?>
					<div class="alert alert-success" role="alert">
						<?php
						echo $_SESSION['sMsg'];
						$_SESSION['sMsg'] = ""; // Clear the message after displaying
						?>
					</div>
				<?php endif; ?>

				<form name="login" id="login" action="<?php ($_SERVER['PHP_SELF']); ?>" method="POST">
					<!-- Hidden field to preserve return URL -->
					<?php if (!empty($return_url)): ?>
						<input type="hidden" name="return_url" value="<?php echo htmlspecialchars($return_url); ?>">
					<?php endif; ?>
					<input type="text" name="website_url" value="" autocomplete="off" tabindex="-1" style="display:none;">
					<row>
						<div class="col-5">Your e-mail address</div>
						<div class="col-6"><input type="text" name="email" id="email" value="<?php echo $email; ?>" size="35" placeholder="E-mail"><br>
							<span class="error" id="emailErrMsg"><?php echo $emailErr; ?></span>
						</div><br>
					</row>
					<row>
						<div class="col-5">Password</div>
						<div class="col-6"><input type="password" name="login_pw" id="login_pw" value="<?php echo $login_pw; ?>" size="35" placeholder="Password" /><br>
							<span class="error"><?php echo $login_pwErr; ?></span>
						</div>
						&nbsp;
						<span class="error"><?php echo $loginErr; ?></span>
						<span class="error"><?php echo $captchaErr; ?></span>
					</row>
					<?php if (is_turnstile_enabled()): ?>
						<div style="margin: 12px 0;">
							<div class="cf-turnstile" data-sitekey="<?php echo htmlspecialchars(TURNSTILE_SITE_KEY, ENT_QUOTES); ?>" data-action="login"></div>
						</div>
					<?php endif; ?>
					<p style="text-align: center">
						<button type="button" class="dialog-button" onclick="window.location.href=<?php echo htmlspecialchars(json_encode(!empty($return_url) ? $return_url : '/pages/profiler_form.php', JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP)); ?>;" style="margin-right: 10px;">Cancel</button>
						<button class="dialog-button button-default" name="btn_send" type="submit">Log in</button>
					</p>
				</form>

				<!-- Side-by-side sections for password reset and new account -->
				<div class="row mt-4" style="margin-top: 2rem; display: flex;">
					<div class="col-md-6 mb-3" style="display: flex;">
						<div class="rounded p-3" style="background-color: <?php echo $color_lightest_norm; ?>; border: 1px solid <?php echo $color_light_norm; ?>; flex: 1; display: flex; flex-direction: column;">
							<h5 class="text-center mb-3" style="color: <?php echo $color_dark_norm; ?>;">Forgot Password?</h5>
							<p class="text-center">
								<a href="#" onclick="resetPWdialog()" style="color: <?php echo $color_medium_norm; ?>; text-decoration: none; font-weight: 500;">Reset Password</a>
							</p>
							<p style="font-size: 90%; color: <?php echo $color_text_secondary; ?>; margin-bottom: 0; flex-grow: 1;">
								If you have an account but have misplaced or forgotten your password, enter your e-mail address above and
								<a href="#" onclick="resetPWdialog()" style="color: <?php echo $color_medium_norm; ?>;">click here</a> to reset your password.
							</p>
						</div>
					</div>
					<div class="col-md-6 mb-3" style="display: flex;">
						<div class="rounded p-3" style="background-color: <?php echo $color_lightest_norm; ?>; border: 1px solid <?php echo $color_light_norm; ?>; flex: 1; display: flex; flex-direction: column;">
							<h5 class="text-center mb-3" style="color: <?php echo $color_dark_norm; ?>;">Need an Account?</h5>
							<p class="text-center">
								<a href="#" onclick="requestAccount()" style="color: <?php echo $color_medium_norm; ?>; text-decoration: none; font-weight: 500;">Request New Account</a>
							</p>
							<p style="font-size: 90%; color: <?php echo $color_text_secondary; ?>; margin-bottom: 0; flex-grow: 1;">
								To create an account that allows you to create customized HOA documents,
								<a href="#" onclick="requestAccount()" style="color: <?php echo $color_medium_norm; ?>;">click here</a>.
							</p>
						</div>
					</div>
				</div>
			</section>
		</span>
	</div>

	<script>
		// Check if redirected due to session expiration
		document.addEventListener('DOMContentLoaded', function() {
			const urlParams = new URLSearchParams(window.location.search);
			if (urlParams.get('expired') === '1') {
				const msgDiv = document.getElementById('sessionExpiredMsg');
				if (msgDiv) {
					msgDiv.style.display = 'block';
				}
			}
		});
	</script>

	<script src="../js/jquery-3.5.1.min.js"></script>
	<script src="../js/bootstrap-4.4.1.js"></script>
</body>

</html>