<?php
// Provides security services

/**
 * Legacy password hash (SHA-512 with a fixed salt and the sign-in e-mail).
 * Kept only to verify accounts that have not signed in since password_hash() was adopted;
 * login.php upgrades each such hash the first time its owner signs in.
 */
function genHash($str1, $str2)
{
    $salt = "498#2D83B631%3800EBD!801600D*7E3CC13";
    return hash('sha512', $salt . $str1 . $str2);
}

/** Argon2id where PHP supports it; bcrypt (PASSWORD_DEFAULT) ignores characters past 72 bytes. */
function passwordHashAlgorithm(): string
{
    return defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
}

/** Hashes a password (already normalized by password_input_for_hash or login.php's protect_input). */
function hashPassword(string $password): string
{
    return password_hash($password, passwordHashAlgorithm());
}

/** Modern hashes start with "$" (e.g. "$argon2id$", "$2y$"); legacy ones are 128 hex digits. */
function isLegacyPasswordHash(string $storedHash): bool
{
    return $storedHash !== '' && $storedHash[0] !== '$';
}

/** Checks a password against a stored hash of either kind. $loginEmail is the users.login_email value. */
function verifyPassword(string $password, string $loginEmail, string $storedHash): bool
{
    if ($storedHash === '') {
        return false;
    }
    if (isLegacyPasswordHash($storedHash)) {
        return hash_equals($storedHash, genHash($password, $loginEmail));
    }
    return password_verify($password, $storedHash);
}

/** True when a verified password's stored hash should be replaced by hashPassword(). */
function passwordHashNeedsUpgrade(string $storedHash): bool
{
    return isLegacyPasswordHash($storedHash) || password_needs_rehash($storedHash, passwordHashAlgorithm());
}
