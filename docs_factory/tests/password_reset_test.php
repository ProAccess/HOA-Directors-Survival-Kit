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

$changeSig = email_change_signature(5, 'old@example.test', 'new@example.test', $issued, 'hash-before');
$check('an e-mail change link is bound to the new address',
    !hash_equals($changeSig, email_change_signature(5, 'old@example.test', 'attacker@example.test', $issued, 'hash-before')));
$check('an e-mail change link stops working once the address or password changes',
    !hash_equals($changeSig, email_change_signature(5, 'new@example.test', 'new@example.test', $issued, 'hash-before'))
    && !hash_equals($changeSig, email_change_signature(5, 'old@example.test', 'new@example.test', $issued, 'hash-after')));
$check('a password reset signature cannot be reused as an e-mail change link',
    !hash_equals($sig, email_change_signature(5, 'Owner@Example.test', 'new@example.test', $issued, 'hash-before')));
$expiredChange = verify_email_change_link('5', 'new@example.test', (string)($issued - PASSWORD_RESET_LINK_LIFETIME_SECS - 1), $changeSig);
$check('expired e-mail change links are rejected', !$expiredChange['ok'] && str_contains($expiredChange['error'], 'expired'));
$check('malformed e-mail change links are rejected', !verify_email_change_link('x', 'new@example.test', (string)$issued, $changeSig)['ok']
    && !verify_email_change_link('5', '', (string)$issued, $changeSig)['ok']);
$check('addresses that login.php would alter are refused',
    email_change_address_error('a&b@example.test', 'old@example.test', 5) !== ''
    && email_change_address_error('not-an-address', 'old@example.test', 5) !== ''
    && email_change_address_error('OLD@example.test', 'old@example.test', 5) !== '');

$legacy = genHash('old password', 'owner@example.test');
$check('legacy hashes still verify, salted with the stored sign-in address',
    verifyPassword('old password', 'owner@example.test', $legacy)
    && !verifyPassword('wrong password', 'owner@example.test', $legacy)
    && !verifyPassword('old password', 'other@example.test', $legacy));
$check('legacy hashes are flagged for upgrade', passwordHashNeedsUpgrade($legacy));
$modern = hashPassword('new password');
$check('new hashes use a slow salted algorithm and verify',
    str_starts_with($modern, '$') && $modern !== hashPassword('new password')
    && verifyPassword('new password', 'owner@example.test', $modern)
    && !verifyPassword('New password', 'owner@example.test', $modern)
    && !passwordHashNeedsUpgrade($modern));
$long = str_repeat('a', 72);
$check('characters past 72 bytes still count', !verifyPassword($long . 'x', '', hashPassword($long . 'y')));
$prehashed = PASSWORD_BCRYPT_PREHASH_PREFIX . password_hash(passwordBcryptInput($long . 'y'), PASSWORD_BCRYPT);
$check('bcrypt fallback hashes the whole password',
    verifyPassword($long . 'y', '', $prehashed) && !verifyPassword($long . 'x', '', $prehashed));
$check('plain bcrypt hashes (72-byte limit) are flagged for upgrade',
    passwordHashNeedsUpgrade(password_hash('new password', PASSWORD_BCRYPT)));
$check('empty or placeholder hashes never verify',
    !verifyPassword('', 'owner@example.test', '') && !verifyPassword('not-a-password', 'a@example.test', 'not-a-password'));

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail ? 1 : 0);
