<?php
// Password reset links and password changes shared by pw_reset_request.php,
// pw_reset_form.php, pw_change_form.php and edit_account_form.php.
//
// A reset link carries the e-mail address, the time it was issued and an HMAC
// signature keyed by the account's current pw_hash. Links therefore cannot be
// forged without database access, expire after $password_reset_link_lifetime_secs,
// and stop working as soon as the password changes (single use).

require_once __DIR__ . '/secure.php';
require_once __DIR__ . '/email.php';
require_once __DIR__ . '/../../vendor/autoload.php';

use HOAKit\Db;

if (!defined('PASSWORD_RESET_LINK_LIFETIME_SECS')) {
    define('PASSWORD_RESET_LINK_LIFETIME_SECS', (int)($GLOBALS['password_reset_link_lifetime_secs'] ?? 3600));
}
if (!defined('PASSWORD_RESET_EMAIL_INTERVAL_SECS')) {
    define('PASSWORD_RESET_EMAIL_INTERVAL_SECS', (int)($GLOBALS['password_reset_email_interval_secs'] ?? 300));
}

/** Normalizes a submitted password exactly as login.php and edit_account_form.php do before hashing. */
function password_input_for_hash(string $raw): string
{
    return htmlspecialchars(stripslashes(trim($raw)));
}

function password_reset_base_url(): string
{
    if (defined('APP_URL') && APP_URL !== '') {
        return APP_URL;
    }
    $host = (string)($_SERVER['SERVER_NAME'] ?? 'localhost');
    $port = (string)($_SERVER['SERVER_PORT'] ?? '443');
    $portSuffix = in_array($port, ['80', '443', ''], true) ? '' : ':' . $port;
    return resolveAppProtocol($host) . '://' . $host . $portSuffix;
}

function password_reset_signature(string $email, int $issued, string $pwHash): string
{
    return hash_hmac('sha256', strtolower($email) . '|' . $issued, $pwHash);
}

function password_reset_find_user(string $email): ?array
{
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return null;
    }
    return Db::fetchOne('SELECT uid, login_email, pw_hash FROM users WHERE login_email = ?', [$email]);
}

/** Allows one reset e-mail per address per interval, so the form cannot be used to flood an inbox. */
function password_reset_email_allowed(string $email): bool
{
    $dir = sys_get_temp_dir() . '/hoakit_pw_reset';
    if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
        return true;
    }
    $marker = $dir . '/' . hash('sha256', strtolower($email));
    if (is_file($marker) && (time() - (int)@filemtime($marker)) < PASSWORD_RESET_EMAIL_INTERVAL_SECS) {
        return false;
    }
    @touch($marker);
    return true;
}

/**
 * Sends a reset link when the address belongs to an account.
 * Returns 'sent', 'failed', 'throttled' or 'unknown' (no such account).
 */
function send_password_reset_email(string $email, string $intro = ''): string
{
    $user = password_reset_find_user($email);
    if ($user === null) {
        return 'unknown';
    }
    if (!password_reset_email_allowed($user['login_email'])) {
        return 'throttled';
    }
    $issued = time();
    $url = password_reset_base_url() . '/pages/pw_reset_form.php?' . http_build_query([
        'em' => $user['login_email'],
        'tm' => $issued,
        'sig' => password_reset_signature($user['login_email'], $issued, (string)$user['pw_hash']),
    ]);
    $minutes = (int)round(PASSWORD_RESET_LINK_LIFETIME_SECS / 60);
    $siteName = $GLOBALS['site_name'] ?? "Directors' Survival Kit";
    $intro = $intro !== '' ? $intro
        : "Someone asked to reset the password for your " . $siteName . " account.";
    $body = "(Replies to this e-mail address are not monitored.)\n\n"
        . $intro . " If this was you, click the link below or paste it into your browser's address bar. "
        . "The link works once and expires in " . $minutes . " minutes.\n\n"
        . $url . "\n\n"
        . "If you did not ask for this, you can ignore this message; your password will not change.\n\n"
        . "Thanks,\nWeb administrator";
    $headers = 'From: ' . ($GLOBALS['noreply_email'] ?? 'no-reply@hoakit.org');
    return send_app_email($user['login_email'], "Password Reset - HOA Directors' Survival Kit", $body, $headers) ? 'sent' : 'failed';
}

/** Returns ['ok' => bool, 'error' => string, 'email' => string] for a reset link's parameters. */
function verify_password_reset_link(string $email, string $issued, string $signature): array
{
    $invalid = ['ok' => false, 'error' => 'That password reset link is not valid. Please request a new one.', 'email' => ''];
    if ($email === '' || !ctype_digit($issued) || $signature === '') {
        return $invalid;
    }
    $age = time() - (int)$issued;
    if ($age < -60 || $age > PASSWORD_RESET_LINK_LIFETIME_SECS) {
        return ['ok' => false, 'error' => 'That password reset link has expired. Please request a new one.', 'email' => ''];
    }
    $user = password_reset_find_user($email);
    if ($user === null || !hash_equals(password_reset_signature($user['login_email'], (int)$issued, (string)$user['pw_hash']), $signature)) {
        return ['ok' => false, 'error' => 'That password reset link has already been used or is not valid. Please request a new one.', 'email' => ''];
    }
    return ['ok' => true, 'error' => '', 'email' => $user['login_email']];
}

/** Returns field errors for a proposed new password: ['pw1' => string, 'pw2' => string]. */
function validate_new_password(string $pw1, string $pw2, int $minLength): array
{
    $errors = ['pw1' => '', 'pw2' => ''];
    if ($pw1 === '') {
        $errors['pw1'] = 'Password is required';
    } elseif (strlen($pw1) < $minLength) {
        $errors['pw1'] = "Password must be at least $minLength characters";
    }
    if ($pw2 === '') {
        $errors['pw2'] = 'Please enter the password again';
    } elseif ($pw1 !== $pw2) {
        $errors['pw2'] = 'Passwords are not the same';
    }
    return $errors;
}

function set_user_password(string $email, string $rawPassword): bool
{
    try {
        Db::execute('UPDATE users SET pw_hash = ? WHERE login_email = ?',
            [hashPassword(password_input_for_hash($rawPassword)), $email]);
        return true;
    } catch (\Throwable $e) {
        error_log('Password update failed: ' . $e->getMessage());
        return false;
    }
}

// Sign-in e-mail changes. Legacy password hashes include the sign-in address, so the address
// and the hash change together, which needs the password itself. A change is
// confirmed from the new address with a link signed like a reset link (keyed by the current
// pw_hash, so it is single use) and finished by entering the password once more.

/** Returns an error message for a proposed new sign-in address, or '' when it may be used. */
function email_change_address_error(string $newEmail, string $currentEmail, int $uid): string
{
    if (!filter_var($newEmail, FILTER_VALIDATE_EMAIL) || htmlspecialchars($newEmail) !== $newEmail) {
        return 'Please enter a valid e-mail address.';
    }
    if (strcasecmp($newEmail, $currentEmail) === 0) {
        return 'That is already your sign-in e-mail address.';
    }
    $existing = Db::fetchOne('SELECT uid FROM users WHERE login_email = ?', [$newEmail]);
    if ($existing !== null && (int)$existing['uid'] !== $uid) {
        return 'That e-mail address belongs to another account.';
    }
    return '';
}

function email_change_signature(int $uid, string $oldEmail, string $newEmail, int $issued, string $pwHash): string
{
    return hash_hmac('sha256', 'email-change|' . $uid . '|' . strtolower($oldEmail) . '|' . strtolower($newEmail) . '|' . $issued, $pwHash);
}

/** E-mails a confirmation link to the new address. Returns 'sent', 'failed' or 'throttled'. */
function send_email_change_link(array $user, string $newEmail): string
{
    if (!password_reset_email_allowed($newEmail)) {
        return 'throttled';
    }
    $issued = time();
    $url = password_reset_base_url() . '/pages/email_change.php?' . http_build_query([
        'uid' => (int)$user['uid'],
        'new' => $newEmail,
        'tm' => $issued,
        'sig' => email_change_signature((int)$user['uid'], $user['login_email'], $newEmail, $issued, (string)$user['pw_hash']),
    ]);
    $minutes = (int)round(PASSWORD_RESET_LINK_LIFETIME_SECS / 60);
    $siteName = $GLOBALS['site_name'] ?? "Directors' Survival Kit";
    $body = "(Replies to this e-mail address are not monitored.)\n\n"
        . "Someone asked to make this address the sign-in e-mail for a " . $siteName . " account. "
        . "If this was you, click the link below or paste it into your browser's address bar, then enter your password to finish. "
        . "The link works once and expires in " . $minutes . " minutes.\n\n"
        . $url . "\n\n"
        . "If you did not ask for this, you can ignore this message; nothing will change.\n\n"
        . "Thanks,\nWeb administrator";
    $headers = 'From: ' . ($GLOBALS['noreply_email'] ?? 'no-reply@hoakit.org');
    return send_app_email($newEmail, "Confirm Your New Sign-in E-mail - HOA Directors' Survival Kit", $body, $headers) ? 'sent' : 'failed';
}

/** Returns ['ok' => bool, 'error' => string, 'user' => ?array] for a confirmation link's parameters. */
function verify_email_change_link(string $uid, string $newEmail, string $issued, string $signature): array
{
    $invalid = ['ok' => false, 'error' => 'That confirmation link has already been used or is not valid. Please request a new one from Edit Account Info.', 'user' => null];
    if (!ctype_digit($uid) || !ctype_digit($issued) || $signature === '' || $newEmail === '') {
        return $invalid;
    }
    $age = time() - (int)$issued;
    if ($age < -60 || $age > PASSWORD_RESET_LINK_LIFETIME_SECS) {
        return ['ok' => false, 'error' => 'That confirmation link has expired. Please request a new one from Edit Account Info.', 'user' => null];
    }
    $user = Db::fetchOne('SELECT uid, login_email, pw_hash FROM users WHERE uid = ?', [(int)$uid]);
    if ($user === null || !hash_equals(email_change_signature((int)$user['uid'], $user['login_email'], $newEmail, (int)$issued, (string)$user['pw_hash']), $signature)) {
        return $invalid;
    }
    return ['ok' => true, 'error' => '', 'user' => $user];
}

/**
 * Switches the sign-in address and stores a fresh hash of the password (legacy hashes included
 * the address), which also retires the confirmation link. Then notifies the old address.
 */
function apply_email_change(array $user, string $newEmail, string $rawPassword): bool
{
    try {
        $changed = Db::execute('UPDATE users SET login_email = ?, pw_hash = ? WHERE uid = ? AND login_email = ? AND pw_hash = ?', [
            $newEmail,
            hashPassword(password_input_for_hash($rawPassword)),
            (int)$user['uid'],
            $user['login_email'],
            $user['pw_hash'],
        ]);
    } catch (\Throwable $e) {
        error_log('Sign-in e-mail change failed: ' . $e->getMessage());
        return false;
    }
    if ((int)$changed !== 1) {
        return false;
    }
    error_log('Sign-in e-mail changed for uid ' . (int)$user['uid']);
    $siteName = $GLOBALS['site_name'] ?? "Directors' Survival Kit";
    send_app_email($user['login_email'], "Your Sign-in E-mail Changed - HOA Directors' Survival Kit",
        "(Replies to this e-mail address are not monitored.)\n\n"
        . "The sign-in e-mail for your " . $siteName . " account was changed from this address to " . $newEmail . ". "
        . "From now on, sign in with the new address and your usual password.\n\n"
        . "If you did not make this change, please contact us right away through the Contact page.\n\n"
        . "Thanks,\nWeb administrator",
        'From: ' . ($GLOBALS['noreply_email'] ?? 'no-reply@hoakit.org'));
    return true;
}
