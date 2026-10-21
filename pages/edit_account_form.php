<?php
session_start();

// Log errors but don't display them to user
ini_set('display_errors', 0);
ini_set('log_errors', 1);
error_reporting(E_ALL);

// Debug: Check if page is loading at all
error_log("Edit Account Form Debug - Page loading started at " . date('Y-m-d H:i:s'));

include_once("../docs_factory/config.php"); // Include globals
include_once("../hoa_kit_db.php");
include_once("../docs_factory/utilities/secure.php"); // Include security functions
include_once("../docs_factory/utilities/turnstile.php"); // Turnstile verification helpers
include_once("../docs_factory/utilities/email.php"); // send_app_email() helper
require_once("../vendor/autoload.php");

use HOAKit\Db;

/**
 * Insert or update the user_info row for $uid with the given profile fields.
 * Single source of truth for this table's column list, so the NOT NULL
 * columns with no schema default (enable_legal_maint, enable_system_legal_maint)
 * can never again be silently omitted from just one of several call sites.
 *
 * @param array<string,mixed> $fields Column => value, uid excluded
 */
function upsertUserProfile(int $uid, array $fields): void
{
    $insertDefaults = ['enable_legal_maint' => 0, 'enable_system_legal_maint' => 0];

    $existing = Db::fetchOne('SELECT uid FROM user_info WHERE uid = ?', [$uid]);
    if ($existing !== null) {
        $columns = array_keys($fields);
        $set = implode(', ', array_map(fn($col) => "$col = ?", $columns));
        Db::execute("UPDATE user_info SET $set WHERE uid = ?", [...array_values($fields), $uid]);
    } else {
        $fields = array_merge($insertDefaults, $fields); // caller's values win if provided
        $columns = array_keys($fields);
        $placeholders = implode(', ', array_fill(0, count($columns) + 1, '?'));
        Db::execute(
            'INSERT INTO user_info (uid, ' . implode(', ', $columns) . ") VALUES ($placeholders)",
            [$uid, ...array_values($fields)]
        );
    }
}

// Determine mode: registration or edit
$mode = isset($_GET['mode']) && $_GET['mode'] === 'registration' ? 'registration' : 'edit';

// Handle return URL like login.php
$return_url = '';
if (isset($_POST['return_url']) && !empty($_POST['return_url'])) {
    $return_url = $_POST['return_url'];
} elseif (isset($_GET['return_url'])) {
    $return_url = $_GET['return_url'];
} else {
    // If no return URL provided, use the referring page or default to homepage.
    // Exclude this form itself - otherwise a successful registration redirects
    // right back to the (now blank) registration form instead of the homepage.
    $referer = $_SERVER['HTTP_REFERER'] ?? '';
    if (!empty($referer) && strpos($referer, $_SERVER['SERVER_NAME']) !== false && strpos($referer, 'edit_account_form.php') === false) {
        $return_url = $referer;
    }
}

// Check if user is logged in (only required for edit mode)
if ($mode === 'edit' && (!isset($_SESSION['login']) || !$_SESSION['login'])) {
    header("Location: login.php");
    exit;
}

// Initialize form variables
$_SESSION['sMsg'] = "";
$name_first = $name_last = $login_email = $organization = $position = $zip = "";
$name_first_err = $name_last_err = $login_email_err = $organization_err = $position_err = $zip_err = "";
$prefix = $suffix = $address1 = $address2 = $city = $state = $state_abr = "";
$prefix_err = $suffix_err = $address1_err = $address2_err = $city_err = $state_err = $state_abr_err = "";
$email_author = $website_author = "";
$email_author_err = $website_author_err = "";
$password1 = $password2 = "";
$password1_err = $password2_err = "";
$captcha_err = "";
$enable_author_mode = false;
// SIMPLIFIED ARCHITECTURE: author_id is now just the uid (no separate calculated field)
$existing_author_id = ""; // Will hold uid value for display purposes
$display_author_id = ""; // Will hold uid value for form display
$update_success = false;

// Handle email parameter for registration mode
if ($mode === 'registration' && isset($_GET['email'])) {
    $login_email = $_GET['email'];
}

// Get current user data (only in edit mode)
if ($mode === 'edit') {
    $uid = $_SESSION['uid'];

    if ($uid) {
        // NOTE: author_ID column doesn't exist in user_info - removed from SELECT
        $row = Db::fetchOne(
            "SELECT u.login_email, ui.name_first, ui.name_last, ui.position, ui.organization, ui.zip, ui.enable_author_mode,
                    ui.prefix, ui.suffix, ui.address1, ui.address2, ui.city, ui.state, ui.state_abr, ui.email_author, ui.website_author
             FROM users u
             LEFT JOIN user_info ui ON u.uid = ui.uid
             WHERE u.uid = ?",
            [$uid]
        );

        if ($row !== null) {
            $original_login_email = $row['login_email']; // Store original email for comparison
            $login_email = $row['login_email'];
            $name_first = $row['name_first'];
            $name_last = $row['name_last'];
            $position = $row['position'];
            $organization = $row['organization'];
            $zip = $row['zip'];
            $enable_author_mode = $row['enable_author_mode'];
            // SIMPLIFIED: author_id is now just the uid (no separate database field)
            $existing_author_id = $uid; // Use uid as the author identifier
            $display_author_id = $uid; // Use uid directly as author identifier

            $prefix = $row['prefix'] === '0' ? '' : $row['prefix']; // Convert '0' to empty string
            $suffix = $row['suffix'] === '0' ? '' : $row['suffix']; // Convert '0' to empty string
            $address1 = $row['address1'];
            $address2 = $row['address2'];
            $city = $row['city'];
            $state = $row['state'];
            $state_abr = $row['state_abr'];
            $email_author = $row['email_author'];
            $website_author = $row['website_author'];
            $_SESSION['sMsg'] = ""; // Clear debug message on success
        } else {
            // Debug: No data found
            $_SESSION['sMsg'] = "Debug: No user data found for UID: " . $uid;
        }
    }
    // UID debug info already set above in $session_debug
}

if ($_SERVER["REQUEST_METHOD"] == "POST") { // If form submitted
    $name_first = protect_input($_POST["name_first"]);
    $name_last = protect_input($_POST["name_last"]);
    $login_email = protect_input($_POST["login_email"]);
    $organization = protect_input($_POST["organization"]);
    $position = protect_input($_POST["position"]);
    $enable_author_mode = isset($_POST["enable_author_mode"]) ? 1 : 0;

    // ZIP field only comes from author mode section if enabled
    if ($enable_author_mode && isset($_POST["zip"])) {
        $zip = protect_input($_POST["zip"]);
        // Validate ZIP is provided when author mode is enabled
        if (empty(trim($zip))) {
            $_SESSION['sMsg'] = "ZIP code is required when Author Mode is enabled (needed for Author ID calculation).";
            // Redirect back to form with error
            $redirect_url = $_SERVER['PHP_SELF'] . "?mode=" . $mode;
            header("Location: " . $redirect_url);
            exit();
        }
    } else {
        $zip = ""; // No ZIP required for non-author mode
    }

    // Author mode fields
    $prefix = protect_input($_POST["prefix"] ?? "");
    $suffix = protect_input($_POST["suffix"] ?? "");
    $address1 = protect_input($_POST["address1"] ?? "");
    $address2 = protect_input($_POST["address2"] ?? "");
    $city = protect_input($_POST["city"] ?? "");
    $state = protect_input($_POST["state"] ?? "");
    $state_abr = protect_input($_POST["state_abr"] ?? "");
    $email_author = protect_input($_POST["email_author"] ?? "");
    $website_author = protect_input($_POST["website_author"] ?? "");

    // Password fields (only for registration)
    $password1 = protect_input($_POST["password1"] ?? "");
    $password2 = protect_input($_POST["password2"] ?? "");

    if ($mode === 'registration') {
        // Registration mode - INSERT new user

        // Validate passwords
        if (empty($password1) || strlen($password1) < $min_password_length) {
            $password1_err = "Password must be at least $min_password_length characters long";
        }
        if ($password1 !== $password2) {
            $password2_err = "Passwords don't match";
        }

        if (is_turnstile_enabled()) {
            if (!empty($_POST['website_url'] ?? '')) {
                $captcha_err = "Please retry registration.";
            } else {
                $captchaResult = verify_turnstile_token(
                    trim((string)($_POST['cf-turnstile-response'] ?? '')),
                    trim((string)($_SERVER['REMOTE_ADDR'] ?? '')),
                    'register'
                );
                if (empty($captchaResult['success'])) {
                    $captcha_err = "Please complete the CAPTCHA challenge.";
                }
            }
        }

        if (!empty($captcha_err)) {
            $_SESSION['sMsg'] = $captcha_err;
        }

        // Check if email already exists
        $existing_user = Db::fetchOne('SELECT uid FROM users WHERE login_email = ?', [$login_email]);

        // Log the check result for debugging
        error_log("Registration: Email check for '$login_email' - " . ($existing_user ? "FOUND uid=" . $existing_user['uid'] : "NOT FOUND"));

        if ($existing_user) {
            // User already exists - log details and send reset email
            error_log("Registration: Blocked duplicate registration attempt for '$login_email' (uid=" . $existing_user['uid'] . ")");
            $reset_link = "https://" . $_SERVER['SERVER_NAME'] . "/pages/reset_password.php";
            $subject = "Account Confirmation";
            $message = "Someone has requested either to open an account or to reset a password related to an account using this e-mail address: " . $login_email . " If this was you, please click here to confirm your account and reset your password: " . $reset_link . " Otherwise, you need not take any action.";
            $headers = "From: " . $noreply_email;
            $confirmationSent = send_app_email($login_email, $subject, $message, $headers);
            $_SESSION['sMsg'] = $confirmationSent
                ? "An account already exists for that e-mail address. A confirmation email has been accepted for delivery. Please check your email and follow the instructions to reset your password."
                : "An account already exists for that e-mail address, but we could not send the confirmation email. Please try password recovery later or contact support.";
        } else if (empty($password1_err) && empty($password2_err) && empty($captcha_err)) {
            // Create new user account
            $hash = genHash($password1, $login_email);
            $uid = null;

            try {
                $uid = Db::insertGetId(
                    'INSERT INTO users (login_email, pw_hash, user_type) VALUES (?, ?, ?)',
                    [$login_email, $hash, USER_TYPE_USER]
                );
                error_log("Registration: Created users record - uid=$uid, email=$login_email");

                // SIMPLIFIED: author_id is just the uid (no calculation needed)
                $final_author_id = $uid;

                upsertUserProfile($uid, [
                    'name_first' => $name_first,
                    'name_last' => $name_last,
                    'position' => $position,
                    'organization' => $organization,
                    'zip' => $zip,
                    'enable_author_mode' => (int)$enable_author_mode,
                    'prefix' => $prefix,
                    'suffix' => $suffix,
                    'address1' => $address1,
                    'address2' => $address2,
                    'city' => $city,
                    'state' => $state,
                    'state_abr' => $state_abr,
                    'email_author' => $email_author,
                    'website_author' => $website_author,
                ]);
                error_log("Registration: Successfully created user_info record for uid=$uid, email=$login_email");

                // Log the user in (mirrors login.php session setup)
                $_SESSION['login'] = true;
                $_SESSION['uid'] = $uid;
                $_SESSION['email'] = $login_email;
                $_SESSION['user_email'] = $login_email;
                $_SESSION['user_type'] = USER_TYPE_USER;
                $_SESSION['is_admin'] = 0;
                $_SESSION['author_id'] = $uid;
                $_SESSION['is_author'] = (bool)$enable_author_mode;
                $_SESSION['enable_legal_maint'] = false;
                $_SESSION['enable_system_legal_maint'] = false;
                $_SESSION['user_name_first'] = $name_first;
                $_SESSION['user_name_last'] = $name_last;
                $_SESSION['user_name'] = trim($name_first . ' ' . $name_last);
                $_SESSION['last_activity'] = time();

                // Send the newly-registered (now logged-in) user to the main app.
                header("Location: /pages/profiler_form.php");
                exit;
            } catch (\Throwable $e) {
                error_log("Registration: FAILED creating account for email=$login_email - Error: " . $e->getMessage());
                if ($uid !== null) {
                    // user_info failed after users succeeded - roll back the orphaned users row
                    Db::execute('DELETE FROM users WHERE uid = ?', [$uid]);
                    error_log("Registration: Rolled back users record for uid=$uid due to user_info failure");
                }
                $_SESSION['sMsg'] = "Error creating user account: " . $e->getMessage() . " - Please try again.";
                // Don't redirect, stay on page to show error
            }
        }
    } else {
        // Edit mode - UPDATE existing user
        $uid = $_SESSION['uid'];

        // Only update users table if login_email has changed
        if ($login_email !== $original_login_email) {
            error_log("Edit Account Form Debug - Email changed from '$original_login_email' to '$login_email', updating users table");
            $result_users = true;
            try {
                Db::execute('UPDATE users SET login_email = ? WHERE uid = ?', [$login_email, $uid]);
            } catch (\Throwable $e) {
                error_log("Edit Account Form Debug - users email UPDATE failed: " . $e->getMessage());
                $result_users = false;
            }
        } else {
            error_log("Edit Account Form Debug - Email unchanged, skipping users table update");
            $result_users = true; // Set to true since no update was needed
        }

        // SIMPLIFIED: author_id is just the uid (no calculation, no special handling)
        // We keep the author_id database field for now (will be removed in future migration)
        // but always populate it with uid value
        $final_author_id = $uid;

        $result_user_info = true;
        try {
            upsertUserProfile((int)$uid, [
                'name_first' => $name_first,
                'name_last' => $name_last,
                'position' => $position,
                'organization' => $organization,
                'zip' => $zip,
                'enable_author_mode' => (int)$enable_author_mode,
                'prefix' => $prefix,
                'suffix' => $suffix,
                'address1' => $address1,
                'address2' => $address2,
                'city' => $city,
                'state' => $state,
                'state_abr' => $state_abr,
                'email_author' => $email_author,
                'website_author' => $website_author,
            ]);
            error_log("Edit Account Form Debug - user_info upsert successful");
        } catch (\Throwable $e) {
            error_log("Edit Account Form Debug - user_info upsert failed: " . $e->getMessage());
            $_SESSION['sMsg'] = "Database error: " . $e->getMessage();
            $result_user_info = false; // Set to false to trigger error handling
        }

        error_log("About to check results: result_users=" . var_export($result_users, true) . ", result_user_info=" . var_export($result_user_info, true));

        if ($result_users && $result_user_info) {
            error_log("Success path: Starting success processing");
            $update_success = true;
            // Keep session in sync with author capability toggle
            $_SESSION['is_author'] = $enable_author_mode ? 1 : 0;
            if ($enable_author_mode) {
                $_SESSION['author_id'] = $_SESSION['uid'] ?? null; // Author ID mirrors uid
            } else {
                unset($_SESSION['author_id']);
                $_SESSION['is_author_mode'] = false; // Force Author Mode off when capability is removed
            }
            $_SESSION['user_name_first'] = $name_first; // Update session
            if ($enable_author_mode && !empty($final_author_id)) {
                $_SESSION['sMsg'] = "Account information updated successfully! Your Author ID is: " . $final_author_id;
            } else {
                $_SESSION['sMsg'] = "Account information updated successfully!";
            }

            error_log("Success path: Database operation completed successfully");
            // Redirect to prevent resubmission
            error_log("Success path: About to redirect. return_url=" . var_export($return_url, true));

            // Redirect to prevent resubmission and avoid any rendering issues
            if (!empty($return_url)) {
                error_log("Success path: Redirecting to return_url: " . $return_url);
                header("Location: " . $return_url);
            } else {
                // For registration mode, redirect to login with success message
                if ($mode === 'registration') {
                    error_log("Success path: Registration complete, redirecting to login page");
                    $_SESSION['sMsg'] = "Account created successfully! Please log in with your new credentials.";
                    header("Location: login.php");
                } else {
                    // For edit mode, redirect to self with success flag
                    $redirect_url = $_SERVER['PHP_SELF'] . "?mode=" . $mode . "&success=1";
                    error_log("Success path: Redirecting to self: " . $redirect_url);
                    header("Location: " . $redirect_url);
                }
            }
            exit();
        } else {
            error_log("Error path: Database operation failed");
            if (empty($_SESSION['sMsg'])) {
                $_SESSION['sMsg'] = "Error updating account information. Please try again.";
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

// REMOVED: calculate_author_id() function - no longer needed
// SIMPLIFIED ARCHITECTURE: author_id is now just the uid (user ID)
// This eliminates the complex calculation and makes the system simpler to maintain

// Debug: Check if we're reaching HTML output section
error_log("Edit Account Form Debug - About to start HTML output at " . date('Y-m-d H:i:s'));
?>
<!DOCTYPE html>
<!-- This comment line needed for bootstrap to work on mobile devices -->
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title><?php echo $mode === 'registration' ? 'Request New Account' : 'Edit Account Information'; ?></title>
    <?php if ($mode === 'registration' && is_turnstile_enabled()): ?>
        <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
    <?php endif; ?>
    <!-- Bootstrap -->
    <link href="/css/bootstrap.min.css" rel="stylesheet" type="text/css">
    <link href="/css/style_sheet.css" rel="stylesheet" type="text/css">

    <script type="text/javascript">
        // Pass PHP config values to JavaScript
        const MIN_PASSWORD_LENGTH = <?php echo $min_password_length; ?>;
        const TURNSTILE_ENABLED_JS = <?php echo ($mode === 'registration' && is_turnstile_enabled()) ? 'true' : 'false'; ?>;

        document.onkeypress = stopRKey;

        function stopRKey(evt) {
            var evt = (evt) ? evt : ((event) ? event : null);
            var node = (evt.target) ? evt.target : ((evt.srcElement) ? evt.srcElement : null);
            if ((evt.keyCode == 13) && (node.type == "text")) {
                return false;
            }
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

        function checkThisEmail(eml) { // Check for valid e-mail address
            atpos = eml.indexOf("@", 0);
            let dotpos = eml.lastIndexOf(".");
            if (atpos < 1 || dotpos < atpos + 2 || dotpos + 2 >= eml.length) {
                emsg = "Please enter a correct e-mail address.";
            } else {
                emsg = "";
            }
            return emsg; // Return error message
        }

        function check_all_fields() { // Verify fields
            // Declare all error variables
            name_first_err = name_last_err = login_email_err = organization_err = position_err = zip_err = "";
            password1_err = password2_err = "";

            check_name_first();
            check_name_last();
            check_login_email();
            check_organization();
            check_position();
            check_zip();
            check_author_mode();

            // Check passwords only for registration mode
            const isRegistration = document.querySelector('button[name="btn_send"]').textContent.trim() === 'Register';
            if (isRegistration) {
                check_password1();
                check_password2();
            }

            const allFieldsValid = name_first_err === "" && name_last_err === "" && login_email_err === "" &&
                organization_err === "" && position_err === "" && zip_err === "" &&
                (!isRegistration || (password1_err === "" && password2_err === ""));

            if (allFieldsValid) {
                if (isRegistration && TURNSTILE_ENABLED_JS) {
                    const tokenField = document.querySelector('input[name="cf-turnstile-response"]');
                    if (!tokenField || tokenField.value.trim() === "") {
                        const msgBox = document.getElementById("captcha_err_msg");
                        if (msgBox) {
                            msgBox.innerText = "Please complete the CAPTCHA challenge.";
                        }
                        return;
                    }
                }

                // Sync localStorage with the author mode checkbox state before submission
                const enableAuthorMode = document.getElementById("enable_author_mode").checked;
                localStorage.setItem('isAuthorMode', enableAuthorMode.toString());
                console.log('Author mode localStorage synced:', enableAuthorMode);

                // Add the button value to the form since we're using type="button"
                const form = document.getElementById("userForm");
                const hiddenField = document.createElement("input");
                hiddenField.type = "hidden";
                hiddenField.name = "btn_send";
                hiddenField.value = document.querySelector('button[name="btn_send"]').textContent;
                form.appendChild(hiddenField);

                form.submit(); // All fields are OK, submit form
            }
        }

        function check_name_first() { // Verify fields
            name_first = document.getElementById("name_first").value;
            name_first_err = "";
            if (name_first.length < 2) {
                name_first_err = "Please enter your first name";
            } else if (!name_first.match(/^[a-zA-Z\-]*$/)) {
                name_first_err = "Your first name allows only letters and white space";
            }
            document.getElementById("name_first_err_msg").innerText = name_first_err;
        }

        function check_name_last() { // Verify fields
            name_last = document.getElementById("name_last").value;
            name_last_err = "";
            if (name_last.length < 2) {
                name_last_err = "Please enter your last name";
            } else if (!name_last.match(/^[a-zA-Z\-]*$/)) {
                name_last_err = "Your name allows only letters and white space";
            }
            document.getElementById("name_last_err_msg").innerText = name_last_err;
        }

        function check_position() { // Verify fields
            position = document.getElementById("position").value;
            position_err = "";
            if (position.length < 2) {
                position_err = "Please enter your position with your organization";
            }
            document.getElementById("position_err_msg").innerText = position_err;
        }

        function check_organization() { // Verify fields
            organization = document.getElementById("organization").value;
            organization_err = "";
            if (organization.length < 2) {
                organization_err = "Please enter the name of your organization";
            }
            document.getElementById("organization_err_msg").innerText = organization_err;
        }

        function check_login_email() { // Verify fields
            login_email = document.getElementById("login_email").value;
            login_email_err = "";
            if (login_email.length < 4) {
                login_email_err = "Your e-mail address is required";
            } else if (checkThisEmail(login_email) != "") {
                login_email_err = "Your e-mail address appears to be in an incorrect format";
            }
            document.getElementById("login_email_err_msg").innerText = login_email_err;
        }

        function check_zip() { // Verify ZIP code field
            const enableAuthorMode = document.getElementById("enable_author_mode").checked;
            if (!enableAuthorMode) {
                // ZIP is only required in author mode
                zip_err = ""; // Clear global error
                document.getElementById("zip_err_msg").innerText = "";
                return;
            }

            const zipField = document.getElementById("zip");
            const zip = zipField ? zipField.value.trim() : "";

            if (zip === "") {
                zip_err = "ZIP code is required when Author Mode is enabled";
            } else if (!zip.match(/^[0-9\-]*$/)) {
                zip_err = "ZIP code allows only numbers and hyphens";
            } else {
                zip_err = ""; // Clear error if valid
            }

            document.getElementById("zip_err_msg").innerText = zip_err;
        }

        function check_password1() { // Verify password field
            const password1 = document.getElementById("password1").value;
            let password1_err = "";
            if (password1.length < MIN_PASSWORD_LENGTH) {
                password1_err = `Password must be at least ${MIN_PASSWORD_LENGTH} characters long`;
            }
            document.getElementById("password1_err_msg").innerText = password1_err;
        }

        function check_password2() { // Verify password confirmation field
            const password1 = document.getElementById("password1").value;
            const password2 = document.getElementById("password2").value;
            let password2_err = "";
            if (password1 !== password2) {
                password2_err = "Passwords do not match";
            }
            document.getElementById("password2_err_msg").innerText = password2_err;
        }

        function check_author_mode() { // Handle author mode checkbox validation
            const enableAuthorMode = document.getElementById("enable_author_mode").checked;
            const zip = document.getElementById("zip").value;

            if (enableAuthorMode && zip.length === 0) {
                // Author mode requires some zip
                check_zip();
            }
        }

        function toggleAuthorIdDisplay() { // Handle author ID display toggle
            const enableAuthorMode = document.getElementById("enable_author_mode").checked;
            const authorIdDisplay = document.getElementById("author_id_display");

            if (enableAuthorMode) {
                updateAuthorIdDisplay();
                authorIdDisplay.style.display = "inline";
            } else {
                authorIdDisplay.style.display = "none";
            }
        }

        function updateAuthorIdDisplay() { // Calculate and update author ID display
            const uid = "<?php echo $uid; ?>";
            const enableAuthorMode = document.getElementById("enable_author_mode").checked;
            const existingAuthorId = "<?php echo htmlspecialchars($existing_author_id); ?>";

            // SIMPLIFIED: author_id is just the uid (no complex calculation)
            let displayId = uid; // Always use uid as the author identifier

            const authorIdElement = document.getElementById("author_id_display");
            if (authorIdElement) {
                authorIdElement.innerHTML = "Author ID: " + displayId;
            }
        }

        function toggleAuthorModeWithConfirmation(checkbox) { // Handle author mode toggle with confirmation
            const isAuthorMode = checkbox.checked;
            const wasAuthorMode = !isAuthorMode; // Previous state is opposite of current

            // Show confirmation dialog for any mode change
            const modeText = isAuthorMode ? 'Enable Author Mode' : 'Disable Author Mode';
            const warningText = isAuthorMode ?
                "For authors and professionals who wish to create and contribute their own templates that users can select from the Create Documents menu. A few additional form fields must be completed.\n\nContinue?" :
                "You are disabling Author Mode.\n\nContinue?";

            // Use browser confirm dialog
            const confirmed = confirm(`${modeText}?\n\n${warningText}`);

            if (confirmed) {
                // User confirmed, proceed with mode change
                const authorModeSection = document.getElementById("authorModeSection");
                const authorIdDisplay = document.getElementById("author_id_display");

                if (isAuthorMode) {
                    // Enabling Author Mode
                    authorModeSection.style.display = "block";

                    // Show author ID display and update it (only if elements exist in edit mode)
                    updateAuthorIdDisplay();
                    if (authorIdDisplay) authorIdDisplay.style.display = "inline";
                    updateAuthorDisplayPreview();
                } else {
                    // Disabling Author Mode
                    authorModeSection.style.display = "none";

                    // Hide author ID display (only if element exists in edit mode)
                    if (authorIdDisplay) authorIdDisplay.style.display = "none";
                }

                // Run validation logic for ZIP if enabling author mode
                if (isAuthorMode) {
                    const zipField = document.getElementById("zip");
                    if (zipField && zipField.value.length === 0) {
                        check_zip();
                    }
                }

                toggleAuthorIdDisplay();
            } else {
                // User cancelled, revert checkbox
                checkbox.checked = wasAuthorMode;

                // Update display based on reverted state
                toggleAuthorIdDisplay();
            }
        }

        function updateAuthorDisplayPreview() { // Update the author display preview
            const prefix = document.getElementById("prefix").value;
            const nameFirst = document.getElementById("name_first").value;
            const nameLast = document.getElementById("name_last").value;
            const suffix = document.getElementById("suffix").value;
            const position = document.getElementById("position").value; // Use main position field
            const organization = document.getElementById("organization").value;

            let preview = "";

            if (prefix) preview += prefix + " ";
            if (nameFirst || nameLast) preview += nameFirst + " " + nameLast;
            if (suffix) preview += ", " + suffix;
            if (position) preview += ", " + position;
            if (organization) preview += ", " + organization;

            const previewElement = document.getElementById("authorDisplayPreview");
            if (previewElement) {
                previewElement.textContent = preview || "Enter information above to see preview";
            }
        }

        // REMOVED: calculateAuthorId() JavaScript function - no longer needed
        // SIMPLIFIED ARCHITECTURE: author_id is now just the uid (user ID)

        // Add event listeners to update author ID and preview when relevant fields change
        document.addEventListener('DOMContentLoaded', function() {
            const nameFirst = document.getElementById("name_first");
            const nameLast = document.getElementById("name_last");
            const zip = document.getElementById("zip");
            const prefix = document.getElementById("prefix");
            const suffix = document.getElementById("suffix");
            const position = document.getElementById("position");
            const organization = document.getElementById("organization");

            // Function to handle field changes - author ID is now just uid (no recalculation needed)
            function handleFieldChange() {
                updateAuthorDisplayPreview();
            }

            // Add listeners for fields that affect preview only (author ID no longer changes)
            if (nameFirst) nameFirst.addEventListener('input', handleFieldChange);
            if (nameLast) nameLast.addEventListener('input', handleFieldChange);
            if (zip) zip.addEventListener('input', handleFieldChange);

            // Add listeners for fields that only affect preview
            if (prefix) prefix.addEventListener('input', updateAuthorDisplayPreview);
            if (suffix) suffix.addEventListener('input', updateAuthorDisplayPreview);
            if (position) position.addEventListener('input', updateAuthorDisplayPreview);
            if (organization) organization.addEventListener('input', updateAuthorDisplayPreview);

            // Initialize preview on page load
            updateAuthorDisplayPreview();
        });
    </script>
</head>

<body class="page_background img-responsive">
    <?php include_once("../pages/nav_header.php"); // Include navigation header 
    ?>
    <div class="container-fluid">
        <span class="text_column">
            <section class="section_well_translucent" style="max-width: 800px; margin-left: auto; margin-right: auto">
                <br>
                <h3><?php echo $mode === 'registration' ? 'Request New Account' : 'Edit Account Information'; ?></h3>

                <?php if ($update_success): ?>
                    <div class="alert alert-success" role="alert">
                        Account information updated successfully!
                    </div>
                <?php endif; ?>

                <?php if (!empty($_SESSION['sMsg'])): ?>
                    <div class="alert alert-info" role="alert">
                        <?php echo $_SESSION['sMsg'];
                        $_SESSION['sMsg'] = ""; ?>
                    </div>
                <?php endif; ?>

                <p style="font-size: smaller; color: #888">Update your account information below.</p><br>

                <form name="user" id="userForm" action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]) . '?mode=' . $mode; ?>" method="POST">
                    <?php if (!empty($return_url)): ?>
                        <input type="hidden" name="return_url" value="<?php echo htmlspecialchars($return_url); ?>">
                    <?php endif; ?>
                    <?php if ($mode === 'registration'): ?>
                        <input type="text" name="website_url" value="" autocomplete="off" tabindex="-1" style="display:none;">
                    <?php endif; ?>

                    <!-- Form fields in aligned 3-column layout -->
                    <row>
                        <div style="display: flex; gap: 15px;">
                            <!-- Column 1: First name, Position -->
                            <div style="flex: 1;">
                                <div class="form_field_label indent_small">First name<span class="required">*</span></div>
                                <div class="form_field_input">
                                    <span class="field_input">
                                        <input type="text" name="name_first" id="name_first" value="<?php echo $name_first; ?>" size="15" placeholder="First name" tabindex="1" />
                                    </span>
                                    <span class="errorExplan" id="name_first_err_msg"></span>
                                </div>
                                <br>
                                <div class="form_field_label indent_small">Position<span class="required">*</span></div>
                                <div class="form_field_input">
                                    <span class="field_input">
                                        <input type="text" name="position" id="position" value="<?php echo $position; ?>" size="25" placeholder="Position" tabindex="4" />
                                    </span>
                                    <span class="errorExplan" id="position_err_msg"></span>
                                </div>
                                <?php if ($mode === 'registration'): ?>
                                    <br>
                                    <div class="form_field_label indent_small">Password<span class="required">*</span></div>
                                    <div class="form_field_input">
                                        <span class="field_input">
                                            <input type="password" name="password1" id="password1" value="" size="25" placeholder="Password" tabindex="7" />
                                        </span>
                                        <span class="errorExplan" id="password1_err_msg"></span>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <!-- Column 2: Last name, Organization -->
                            <div style="flex: 1;">
                                <div class="form_field_label indent_small">Last name<span class="required">*</span></div>
                                <div class="form_field_input">
                                    <span class="field_input">
                                        <input type="text" name="name_last" id="name_last" value="<?php echo $name_last; ?>" size="15" placeholder="Last name" tabindex="2" />
                                    </span>
                                    <span class="errorExplan" id="name_last_err_msg"></span>
                                </div>
                                <br>
                                <div class="form_field_label indent_small">Organization<span class="required">*</span></div>
                                <div class="form_field_input">
                                    <span class="field_input">
                                        <input type="text" name="organization" id="organization" value="<?php echo $organization; ?>" size="25" placeholder="Organization" tabindex="5" />
                                    </span>
                                    <span class="errorExplan" id="organization_err_msg"></span>
                                </div>
                                <?php if ($mode === 'registration'): ?>
                                    <br>
                                    <div class="form_field_label indent_small">Confirm Password<span class="required">*</span></div>
                                    <div class="form_field_input">
                                        <span class="field_input">
                                            <input type="password" name="password2" id="password2" value="" size="25" placeholder="Confirm password" tabindex="8" />
                                        </span>
                                        <span class="errorExplan" id="password2_err_msg"></span>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <!-- Column 3: Email -->
                            <div style="flex: 1;">
                                <div class="form_field_label indent_small">Your e-mail address<span class="required">*</span></div>
                                <div class="form_field_input">
                                    <span class="field_input">
                                        <input type="text" name="login_email" id="login_email"
                                            data-toggle="tooltip"
                                            title="This is your sign-in e-mail." value="<?php echo $login_email; ?>" size="25" placeholder="E-mail" tabindex="3" />
                                    </span>
                                    <span class="errorExplan" id="login_email_err_msg"></span>
                                </div>
                            </div>
                        </div>
                    </row><br>

                    <!-- Enable Author Mode checkbox with Author ID display -->
                    <row>
                        <div style="display: flex; gap: 15px;">
                            <div style="flex: 1;">
                                <div class="form_field_label indent_small">
                                    <input type="checkbox" name="enable_author_mode" id="enable_author_mode" value="1" <?php echo $enable_author_mode ? 'checked' : ''; ?>
                                        data-toggle="tooltip"
                                        title="For authors and professionals who wish to create and contribute their own templates that users can select from the Create Documents menu."
                                        onchange="toggleAuthorModeWithConfirmation(this)" tabindex="<?php echo $mode === 'registration' ? '10' : '6'; ?>" />
                                    <label for="enable_author_mode" style="margin-left: 8px;">Enable Author Mode?</label>
                                </div>
                            </div>
                            <div style="flex: 1;">
                                <?php if ($mode === 'edit' && !empty($display_author_id)): ?>
                                    <span id="author_id_display" style="color:#666" data-toggle="tooltip" title="This is your unique author ID">
                                        Author ID: <?php echo htmlspecialchars($display_author_id); ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                            <div style="flex: 1;">
                                <!-- Empty column for layout consistency -->
                            </div>
                        </div>
                    </row><br>

                    <!-- Author Mode section (conditionally displayed) -->
                    <div id="authorModeSection" style="<?php echo $enable_author_mode ? '' : 'display: none;'; ?>">
                        <!-- Prefix, Credentials, and Position Display on same line -->
                        <row>
                            <div style="display: flex; gap: 15px;">
                                <div style="flex: 1;">
                                    <div class="form_field_label indent_small">Prefix</div>
                                    <div class="form_field_input">
                                        <span class="field_input">
                                            <input type="text" name="prefix" id="prefix" value="<?php echo $prefix; ?>" size="10" placeholder="Mr., Dr., etc." tabindex="<?php echo $mode === 'registration' ? '11' : '7'; ?>" />
                                        </span>
                                        <span class="errorExplan" id="prefix_err_msg"></span>
                                    </div>
                                </div>
                                <div style="flex: 1;">
                                    <div class="form_field_label indent_small">Credential(s)</div>
                                    <div class="form_field_input">
                                        <span class="field_input">
                                            <input type="text" name="suffix" id="suffix" value="<?php echo $suffix; ?>" size="15" placeholder="JD, CAM, CPA, etc." tabindex="<?php echo $mode === 'registration' ? '12' : '8'; ?>" />
                                        </span>
                                        <span class="errorExplan" id="suffix_err_msg"></span>
                                    </div>
                                </div>
                                <div style="flex: 1;">
                                    <!-- Empty column for layout consistency -->
                                </div>
                            </div>
                        </row><br>

                        <!-- Author Display Preview -->
                        <row>
                            <div class="form_field_label indent_small">Author Display Preview:</div>
                            <div class="form_field_input">
                                <span id="authorDisplayPreview" style="color: #888; padding: 8px; width: 50px;"
                                    data-toggle="tooltip"
                                    title="This is how your name will appear in publications derived from templates you author. This is determined, in part, by your name, zip code, and user ID">
                                    <?php
                                    // Build preview parts conditionally
                                    $preview = "";
                                    if (!empty($prefix)) $preview .= $prefix . " ";
                                    $preview .= trim($name_first . ' ' . $name_last);
                                    if (!empty($suffix)) $preview .= ", " . $suffix;
                                    if (!empty($position)) $preview .= ", " . $position;
                                    if (!empty($organization)) $preview .= ", " . $organization;

                                    if (!empty(trim($preview))) {
                                        echo htmlspecialchars($preview);
                                    } else {
                                        echo "Enter information above to see how your name will appear in publications";
                                    }
                                    ?>
                                </span>
                            </div>
                        </row><br>

                        <!-- Address fields -->
                        <row>
                            <div style="display: flex; gap: 15px;">
                                <div style="flex: 2;">
                                    <div class="form_field_label indent_small">Street Address</div>
                                    <div class="form_field_input">
                                        <span class="field_input">
                                            <input type="text" name="address1" id="address1"
                                                data-toggle="tooltip"
                                                title="Your street address is optional and may be used for correspondence." value="<?php echo $address1; ?>" size="35" placeholder="Street address" tabindex="<?php echo $mode === 'registration' ? '14' : '10'; ?>" />
                                        </span>
                                        <span class="errorExplan" id="address1_err_msg"></span>
                                    </div>
                                </div>
                                <div style="flex: 1;">
                                    <div class="form_field_label indent_small">Street Address (optional)</div>
                                    <div class="form_field_input">
                                        <span class="field_input">
                                            <input type="text" name="address2" id="address2" value="<?php echo $address2; ?>" size="20" placeholder="Apt, Suite, etc." tabindex="<?php echo $mode === 'registration' ? '15' : '11'; ?>" />
                                        </span>
                                        <span class="errorExplan" id="address2_err_msg"></span>
                                    </div>
                                </div>
                            </div>
                        </row><br>

                        <!-- City, State, Abbr, Zip (just for display - ZIP input is above) -->
                        <row>
                            <div style="display: flex; gap: 15px;">
                                <div style="flex: 2;">
                                    <div class="form_field_label indent_small">City</div>
                                    <div class="form_field_input">
                                        <span class="field_input">
                                            <input type="text" name="city" id="city"
                                                data-toggle="tooltip"
                                                title="City is optional and may be used for correspondence and location in documents derived from templates you author." value="<?php echo $city; ?>" size="25" placeholder="City" tabindex="<?php echo $mode === 'registration' ? '16' : '12'; ?>" />
                                        </span>
                                        <span class="errorExplan" id="city_err_msg"></span>
                                    </div>
                                </div>
                                <div style="flex: 1;">
                                    <div class="form_field_label indent_small">State</div>
                                    <div class="form_field_input">
                                        <span class="field_input">
                                            <input type="text" name="state" id="state"
                                                data-toggle="tooltip"
                                                title="State is optional and may be used for correspondence and location in documents derived from templates you author." value=" <?php echo $state; ?>" size="15" placeholder="State/Province" tabindex="<?php echo $mode === 'registration' ? '17' : '13'; ?>" />
                                        </span>
                                        <span class="errorExplan" id="state_err_msg"></span>
                                    </div>
                                </div>
                                <div style="flex: 0 0 80px;">
                                    <div class="form_field_label indent_small">Abbr</div>
                                    <div class="form_field_input">
                                        <span class="field_input">
                                            <input type="text" name="state_abr" id="state_abr" value="<?php echo $state_abr; ?>" size="5" maxlength="3" tabindex="<?php echo $mode === 'registration' ? '18' : '14'; ?>" />
                                        </span>
                                        <span class="errorExplan" id="state_abr_err_msg"></span>
                                    </div>
                                </div>

                                <div style="flex: 1;">
                                    <div class="form_field_label indent_small">ZIP Code<span class="required" style="color: <?php echo $color_medium_dev; ?>">*</span></div>
                                    <div class="form_field_input">
                                        <span class="field_input">
                                            <input type="text" name="zip" id="zip" value="<?php echo $zip; ?>" size="8" placeholder="ZIP/Postal"
                                                data-toggle="tooltip"
                                                title="<?php echo $mode === 'registration' ? 'Your ZIP or postal code' : 'Your ZIP or postal code - may be used for correspondence and location in documents derived from templates you author and for author ID generation'; ?>" tabindex="<?php echo $mode === 'registration' ? '19' : '15'; ?>" />
                                        </span>
                                        <span class="errorExplan" id="zip_err_msg"></span>
                                    </div>
                                </div>

                            </div>
                        </row><br>

                        <!-- Author Contact Information -->
                        <row>
                            <div style="display: flex; gap: 15px;">
                                <div style="flex: 1;">
                                    <div class="form_field_label indent_small">Author Contact email</div>
                                    <div class="form_field_input">
                                        <span class="field_input">
                                            <input type="text" name="email_author" id="email_author" value="<?php echo $email_author; ?>" size="25" placeholder="Contact email"
                                                data-toggle="tooltip"
                                                title="This optional field allows author to provide an e-mail address for potential clients. It may be included along with your name on documents derived from templates you author." tabindex="<?php echo $mode === 'registration' ? '20' : '16'; ?>" />
                                        </span>
                                        <span class="errorExplan" id="email_author_err_msg"></span>
                                    </div>
                                </div>
                                <div style="flex: 1;">
                                    <div class="form_field_label indent_small">Web address</div>
                                    <div class="form_field_input">
                                        <span class="field_input">
                                            <input type="text" name="website_author" id="website_author" value="<?php echo $website_author; ?>" size="25" placeholder="mywebsite.com"
                                                data-toggle="tooltip"
                                                title="This optional field allows you to provide a web url for potential clients. This field may be included along with your name on documents derived from templates you author." tabindex="<?php echo $mode === 'registration' ? '21' : '17'; ?>" />
                                        </span>
                                        <span class="errorExplan" id="website_author_err_msg"></span>
                                    </div>
                                </div>
                                <div style="flex: 1;">
                                    <!-- Empty column for layout consistency -->
                                </div>
                            </div>
                        </row><br>
                    </div>

                    <p style="text-align: right">
                        <?php if ($mode === 'registration' && is_turnstile_enabled()): ?>
                            <span id="captcha_err_msg" class="errorExplan" style="display:block; text-align:left; margin-bottom:8px;"></span>
                    <div style="display:flex; justify-content:flex-start; margin-bottom:8px;">
                        <div class="cf-turnstile" data-sitekey="<?php echo htmlspecialchars(TURNSTILE_SITE_KEY, ENT_QUOTES); ?>" data-action="register"></div>
                    </div>
                <?php endif; ?>
                <?php
                // Smart Cancel button logic based on mode
                if ($mode === 'registration') {
                    // In registration mode, return to login.php instead of following return_url
                    $cancel_url = '/pages/login.php';
                } else {
                    // In edit mode, use return_url or default to profiler_form.php
                    $cancel_url = !empty($return_url) ? $return_url : '/pages/profiler_form.php';
                }
                ?>
                <button type="button" class="dialog-button" onclick="window.location.href='<?php echo htmlspecialchars($cancel_url); ?>';" tabindex="<?php echo $mode === 'registration' ? '22' : '18'; ?>">Cancel</button>
                <button type="button" class="dialog-button button-default" onclick="check_all_fields()" name="btn_send" tabindex="<?php echo $mode === 'registration' ? '23' : '19'; ?>"><?php echo ($mode === 'registration') ? 'Register' : 'Update Account'; ?></button>
                </p>
                </form>
            </section>
        </span>
    </div>
    <script>
        // Add event listeners to form fields
        document.getElementById("name_first").addEventListener("blur", check_name_first);
        document.getElementById("name_last").addEventListener("blur", check_name_last);
        document.getElementById("login_email").addEventListener("blur", check_login_email);
        document.getElementById("organization").addEventListener("blur", check_organization);
        document.getElementById("position").addEventListener("blur", check_position);

        // ZIP field handling (only in author mode)
        if (document.getElementById("zip")) {
            document.getElementById("zip").addEventListener("blur", check_zip);
            document.getElementById("zip").addEventListener("input", function() {
                updateAuthorIdDisplay();
            });
        }

        // Author mode specific fields
        ["prefix", "suffix", "address1", "address2", "city", "state", "state_abr"].forEach(function(fieldId) {
            const field = document.getElementById(fieldId);
            if (field) {
                field.addEventListener("input", updateAuthorDisplayPreview);
                field.addEventListener("blur", updateAuthorDisplayPreview);
            }
        });

        // Update preview when core name/org fields change
        ["name_first", "name_last", "organization"].forEach(function(fieldId) {
            const field = document.getElementById(fieldId);
            if (field) {
                field.addEventListener("input", function() {
                    updateAuthorDisplayPreview();
                    // Author ID no longer needs updating (it's just uid)
                });
            }
        });

        // Special handling for position field to sync with display field
        if (document.getElementById("position")) {
            document.getElementById("position").addEventListener("input", function() {
                const positionDisplay = document.getElementById("position_display");
                if (positionDisplay) positionDisplay.value = this.value;
                updateAuthorDisplayPreview();
                // Author ID no longer needs updating (it's just uid)
            });
        }

        // Password fields for registration mode
        <?php if ($mode === 'registration'): ?>
            if (document.getElementById("password1")) {
                document.getElementById("password1").addEventListener("blur", check_password1);
            }
            if (document.getElementById("password2")) {
                document.getElementById("password2").addEventListener("blur", check_password2);
            }
        <?php endif; ?>

        // Note: enable_author_mode uses onchange="toggleAuthorModeWithConfirmation(this)" instead of event listeners
    </script>
    <script src="../js/jquery-3.5.1.min.js"></script> <!-- Still required -->
    <script src="../js/popper.min.js"></script> <!-- Must be loaded before bootstrap.min.js -->
    <script src="../js/bootstrap-4.4.1.js"></script> <!-- Bootstrap-Vue requires bootstrap -->

    <script>
        // Initialize Bootstrap tooltips with enhanced styling (same as profiler_form.php)
        $(document).ready(function() {
            $('[data-toggle="tooltip"]').tooltip({
                trigger: 'hover',
                html: true,
                container: 'body', // Prevent tooltip from being clipped by parent containers
                delay: {
                    "show": 1000,
                    "hide": 100
                }, // Global delay configuration: 1000ms show, 100ms hide
                template: '<div class="tooltip" role="tooltip"><div class="arrow"></div><div class="tooltip-inner" style="font-size: 0.85em;"></div></div>'
            });
        });
    </script>
</body>

</html>