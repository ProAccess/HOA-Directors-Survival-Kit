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

/** Argon2id where PHP supports it; otherwise bcrypt over a full-password digest (see hashPassword()). */
function passwordHashAlgorithm(): string
{
    return defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
}

/** Marks bcrypt hashes of passwordBcryptInput(); bcrypt alone ignores everything past 72 bytes. */
const PASSWORD_BCRYPT_PREHASH_PREFIX = '$hoa-b1';

function passwordBcryptInput(string $password): string
{
    return base64_encode(hash('sha384', $password, true));
}

/** Hashes a password (already normalized by password_input_for_hash or login.php's protect_input). */
function hashPassword(string $password): string
{
    if (passwordHashAlgorithm() === PASSWORD_BCRYPT) {
        return PASSWORD_BCRYPT_PREHASH_PREFIX . password_hash(passwordBcryptInput($password), PASSWORD_BCRYPT);
    }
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
    if (str_starts_with($storedHash, PASSWORD_BCRYPT_PREHASH_PREFIX . '$')) {
        return password_verify(passwordBcryptInput($password), substr($storedHash, strlen(PASSWORD_BCRYPT_PREHASH_PREFIX)));
    }
    return password_verify($password, $storedHash);
}

/** True when a verified password's stored hash should be replaced by hashPassword(). */
function passwordHashNeedsUpgrade(string $storedHash): bool
{
    if (isLegacyPasswordHash($storedHash)) {
        return true;
    }
    if (str_starts_with($storedHash, PASSWORD_BCRYPT_PREHASH_PREFIX . '$')) {
        return passwordHashAlgorithm() !== PASSWORD_BCRYPT
            || password_needs_rehash(substr($storedHash, strlen(PASSWORD_BCRYPT_PREHASH_PREFIX)), PASSWORD_BCRYPT);
    }
    // Includes plain bcrypt hashes from before the prefixed scheme, which truncate at 72 bytes.
    return str_starts_with($storedHash, '$2') || password_needs_rehash($storedHash, passwordHashAlgorithm());
}
