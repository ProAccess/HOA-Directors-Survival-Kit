<?php
// Password reset link signing and validation that does not need a database row.

define('APP_ENV', 'development');
require dirname(__DIR__) . '/config.php';
require dirname(__DIR__) . '/utilities/password_reset.php';

$pass = $fail = 0;
$check = function (string $name, bool $ok) use (&$pass, &$fail) {
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . "\n";
    $ok ? $pass++ : $fail++;
};

$issued = time();
$sig = password_reset_signature('Owner@Example.test', $issued, 'hash-before');
$check('a link stops working once the password hash changes',
    !hash_equals($sig, password_reset_signature('Owner@Example.test', $issued, 'hash-after')));
$check('the signed timestamp cannot be edited to extend a link',
    !hash_equals($sig, password_reset_signature('Owner@Example.test', $issued + 3600, 'hash-before')));
$check('signatures ignore e-mail capitalization',
    hash_equals($sig, password_reset_signature('owner@example.test', $issued, 'hash-before')));

$expired = verify_password_reset_link('owner@example.test', (string)($issued - PASSWORD_RESET_LINK_LIFETIME_SECS - 1), $sig);
$check('expired links are rejected', !$expired['ok'] && str_contains($expired['error'], 'expired'));
$check('malformed links are rejected', !verify_password_reset_link('owner@example.test', 'abc', $sig)['ok']
    && !verify_password_reset_link('', (string)$issued, $sig)['ok']);

$check('new passwords are normalized as login.php normalizes them',
    password_input_for_hash(" a<b\\'c ") === htmlspecialchars(stripslashes(trim(" a<b\\'c "))));
$errors = validate_new_password('short', 'short', 8);
$check('short passwords are rejected', $errors['pw1'] !== '');
$errors = validate_new_password('long enough', 'different!', 8);
$check('mismatched passwords are rejected', $errors['pw1'] === '' && $errors['pw2'] !== '');

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail ? 1 : 0);
