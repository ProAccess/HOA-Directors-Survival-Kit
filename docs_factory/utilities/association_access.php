<?php
declare(strict_types=1);

/**
 * Who may use a normal-mode association workspace (docs_factory/userfiles/<assn_ID>/).
 *
 * The association ID is computed from public facts (ZIP, street, name, state), so it is
 * a label, not a secret. Access instead rests on one of:
 *   - Membership: a signed-in user listed in association_members for the ID (claimed).
 *   - Guest key: for an association no account has claimed, the random key held in the
 *     HttpOnly cookie of the browser that created it (its hash is in .access.json).
 *   - Site administrators may use any association.
 * The first save of a new ID establishes it for the requester. A guest who signs in
 * while holding the key claims the association, which then becomes members-only.
 * Profiles saved before this scheme have neither; the first signed-in user to use one
 * claims it, and guests are asked to sign in.
 */

require_once __DIR__ . '/../src/Db.php';

use HOAKit\Db;

const HOA_GUEST_KEY_COOKIE = 'hoa_guest_key';
const HOA_ASSOCIATION_ID_PATTERN = '/^[A-Za-z0-9_-]{1,128}$/D';

final class HoaAssociationAccessDenied extends RuntimeException
{
}

function hoaValidAssociationID(mixed $value): bool
{
    return is_string($value) && preg_match(HOA_ASSOCIATION_ID_PATTERN, $value) === 1;
}

/**
 * Where association folders and memberships live. Tests substitute a temporary folder
 * and an in-memory member list through hoaUseAssociationStore().
 * @return array<string, mixed> root folder plus ready/members/add/byUser/remove/setRole/user callables
 */
function hoaAssociationStore(?array $replacement = null): array
{
    static $store = null;
    if ($replacement !== null) {
        $store = $replacement;
    }
    return $store ??= [
        'root' => dirname(__DIR__) . '/userfiles/',
        'ready' => fn(): bool => Db::fetchOne("SHOW TABLES LIKE 'association_members'") !== null,
        'members' => fn(string $assnId): array => Db::fetchAll('SELECT uid, role FROM association_members WHERE assn_id = ?', [$assnId]),
        'add' => fn(string $assnId, int $uid, string $role, ?int $addedBy): int => Db::execute(
            'INSERT IGNORE INTO association_members (assn_id, uid, role, added_by, added_at) VALUES (?, ?, ?, ?, ?)',
            [$assnId, $uid, $role, $addedBy, time()]),
        'byUser' => fn(int $uid): array => Db::fetchAll('SELECT assn_id, role FROM association_members WHERE uid = ? ORDER BY added_at', [$uid]),
        'remove' => fn(string $assnId, int $uid): int => Db::execute('DELETE FROM association_members WHERE assn_id = ? AND uid = ?', [$assnId, $uid]),
        'setRole' => fn(string $assnId, int $uid, string $role): int => Db::execute('UPDATE association_members SET role = ? WHERE assn_id = ? AND uid = ?', [$role, $assnId, $uid]),
        'user' => fn(int $uid): ?array => Db::fetchOne('SELECT users.login_email, user_info.name_first, user_info.name_last FROM users
            LEFT JOIN user_info ON users.uid = user_info.uid WHERE users.uid = ?', [$uid]),
    ];
}

function hoaUseAssociationStore(array $store): void
{
    hoaAssociationStore($store);
}

function hoaUserfilesRoot(): string
{
    return rtrim(hoaAssociationStore()['root'], '/') . '/';
}

function hoaAssociationDir(string $assnId): string
{
    return hoaUserfilesRoot() . $assnId;
}

function hoaSignedInUid(): ?int
{
    return (!empty($_SESSION['login']) && !empty($_SESSION['uid'])) ? (int)$_SESSION['uid'] : null;
}

function hoaIsSiteAdmin(): bool
{
    return hoaSignedInUid() !== null && (int)($_SESSION['user_type'] ?? 0) === (defined('USER_TYPE_ADMIN') ? USER_TYPE_ADMIN : 1);
}

function hoaGuestKey(): ?string
{
    $key = $_COOKIE[HOA_GUEST_KEY_COOKIE] ?? null;
    return (is_string($key) && preg_match('/^[a-f0-9]{64}$/D', $key)) ? $key : null;
}

function hoaIssueGuestKey(): string
{
    $existing = hoaGuestKey();
    if ($existing !== null) {
        return $existing;
    }
    $key = bin2hex(random_bytes(32));
    if (PHP_SAPI !== 'cli' && !headers_sent()) {
        setcookie(HOA_GUEST_KEY_COOKIE, $key, [
            'expires' => time() + 2 * 365 * 24 * 60 * 60,
            'path' => '/',
            'secure' => (($_SERVER['HTTPS'] ?? '') === 'on') || (($_SERVER['SERVER_PORT'] ?? '') === '443'),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
    $_COOKIE[HOA_GUEST_KEY_COOKIE] = $key;
    return $key;
}

/** @return array{guest_key_hashes: list<string>} */
function hoaReadAccessFile(string $assnId): array
{
    $file = hoaAssociationDir($assnId) . '/.access.json';
    $data = is_file($file) ? json_decode((string)file_get_contents($file), true) : null;
    $hashes = is_array($data['guest_key_hashes'] ?? null) ? array_values(array_filter($data['guest_key_hashes'], 'is_string')) : [];
    return ['guest_key_hashes' => $hashes];
}

function hoaWriteAccessFile(string $assnId, array $hashes): void
{
    $dir = hoaAssociationDir($assnId);
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
        throw new RuntimeException('Could not create the association folder.');
    }
    $file = $dir . '/.access.json';
    if ($hashes === []) {
        @unlink($file);
        return;
    }
    file_put_contents($file, json_encode(['guest_key_hashes' => array_values(array_unique($hashes)), 'updated_at' => time()]), LOCK_EX);
}

/** Whether anything has been stored for the association yet (a saved profile or access record). */
function hoaAssociationEstablished(string $assnId): bool
{
    $dir = hoaAssociationDir($assnId);
    return is_file($dir . '/Profile_' . $assnId . '.json') || is_file($dir . '/.access.json');
}

/** Refuses access (fail closed) until migration 0013 has created association_members. */
function hoaRequireAssociationAccessTable(): void
{
    if (!(hoaAssociationStore()['ready'])()) {
        error_log('Association access: table association_members is missing; run "php migrate.php apply".');
        throw new HoaAssociationAccessDenied('Profile access is temporarily unavailable while the site is being updated. Please try again later.');
    }
}

/** @return list<array{uid:int, role:string}> */
function hoaAssociationMembers(string $assnId): array
{
    return array_map(fn($r) => ['uid' => (int)$r['uid'], 'role' => (string)$r['role']],
        (hoaAssociationStore()['members'])($assnId));
}

function hoaAddAssociationMember(string $assnId, int $uid, string $role, ?int $addedBy = null): void
{
    (hoaAssociationStore()['add'])($assnId, $uid, $role, $addedBy);
}

/**
 * Decides access and, where the rules call for it, records ownership.
 * Returns 'member', 'admin', 'guest', 'claimed' or 'new'; throws HoaAssociationAccessDenied otherwise.
 * $establish: the caller is about to store data for the ID (saving a profile).
 */
function hoaAuthorizeAssociation(string $assnId, bool $establish = false): string
{
    if (!hoaValidAssociationID($assnId)) {
        throw new HoaAssociationAccessDenied('That association ID is not valid.');
    }
    hoaRequireAssociationAccessTable();
    $uid = hoaSignedInUid();
    $members = hoaAssociationMembers($assnId);
    $guestHash = hoaGuestKey() !== null ? hash('sha256', (string)hoaGuestKey()) : null;
    $access = hoaReadAccessFile($assnId);
    $holdsGuestKey = $guestHash !== null && in_array($guestHash, $access['guest_key_hashes'], true);

    if ($members !== []) {
        if ($uid !== null && in_array($uid, array_column($members, 'uid'), true)) {
            $result = 'member';
        } elseif (hoaIsSiteAdmin()) {
            $result = 'admin';
        } else {
            throw new HoaAssociationAccessDenied($uid === null
                ? 'This association\'s profile belongs to registered directors. Sign in to use it.'
                : 'Your account does not have access to this association\'s profile. Ask a director who does to invite you.');
        }
    } elseif (!hoaAssociationEstablished($assnId)) {
        if (!$establish) {
            return 'new'; // Nothing stored yet, so nothing to protect.
        }
        if ($uid !== null) {
            hoaAddAssociationMember($assnId, $uid, 'owner');
            error_log("Association access: uid $uid created association $assnId");
            $result = 'member';
        } else {
            hoaWriteAccessFile($assnId, [hash('sha256', hoaIssueGuestKey())]);
            $result = 'guest';
        }
    } elseif ($access['guest_key_hashes'] !== []) {
        if (!$holdsGuestKey) {
            if (hoaIsSiteAdmin()) {
                $result = 'admin';
            } else {
                throw new HoaAssociationAccessDenied('A profile for this association was started on another computer. Use that computer, or sign in there to make the profile available from any computer.');
            }
        } elseif ($uid !== null) {
            hoaAddAssociationMember($assnId, $uid, 'owner');
            hoaWriteAccessFile($assnId, []);
            error_log("Association access: uid $uid claimed guest association $assnId");
            $result = 'claimed';
        } else {
            $result = 'guest';
            // Using the profile counts as activity, even without changes (see guest_profile_days in housekeeping).
            $accessFile = hoaAssociationDir($assnId) . '/.access.json';
            if ((int)@filemtime($accessFile) < time() - 86400) {
                @touch($accessFile);
            }
        }
    } else {
        // Saved before access control existed.
        if ($uid === null) {
            throw new HoaAssociationAccessDenied('Please sign in to keep using this association\'s profile. Signing in links it to your account.');
        }
        if (hoaIsSiteAdmin()) {
            $result = 'admin';
        } else {
            hoaAddAssociationMember($assnId, $uid, 'owner');
            error_log("Association access: uid $uid claimed pre-existing association $assnId");
            $result = 'claimed';
        }
    }

    return $result;
}

/** Association IDs named anywhere in the current request. @return list<string> */
function hoaRequestedAssociationIDs(): array
{
    $candidates = [
        $_SERVER['HTTP_X_HOA_ASSOCIATION'] ?? null,
        $_GET['hoa_assn'] ?? null, $_GET['assn_ID'] ?? null, $_GET['assn_id'] ?? null,
        $_POST['assn_ID'] ?? null, $_POST['assn_id'] ?? null,
    ];
    if (str_contains(strtolower($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json')) {
        $json = json_decode((string)file_get_contents('php://input'), true);
        if (is_array($json)) {
            $candidates[] = $json['assn_ID'] ?? null;
            $candidates[] = $json['assn_id'] ?? null;
        }
    }
    $ids = [];
    foreach ($candidates as $candidate) {
        if ($candidate === null || $candidate === '') continue;
        if (!hoaValidAssociationID($candidate)) {
            throw new HoaAssociationAccessDenied('That association ID is not valid.');
        }
        $ids[] = $candidate;
    }
    return array_values(array_unique($ids));
}

/** Rejects the request (403 JSON) unless every association it names may be used. */
function hoaEnforceAssociationAccess(): void
{
    try {
        $ids = hoaRequestedAssociationIDs();
        if ($ids !== [] && session_status() === PHP_SESSION_NONE && !headers_sent()) {
            session_start(); // Sign-in state decides access
        }
        foreach ($ids as $assnId) {
            hoaAuthorizeAssociation($assnId);
        }
    } catch (HoaAssociationAccessDenied $denied) {
        hoaSendAssociationDenied($denied);
    }
}

function hoaSendAssociationDenied(HoaAssociationAccessDenied $denied): never
{
    error_log('Association access denied (' . basename($_SERVER['SCRIPT_FILENAME'] ?? '') . '): ' . $denied->getMessage());
    if (!headers_sent()) {
        http_response_code(403);
        header('Content-Type: application/json');
    }
    echo json_encode(['success' => false, 'accessDenied' => true, 'error' => $denied->getMessage(), 'message' => $denied->getMessage()]);
    exit;
}

// ---------------------------------------------------------------------------
// Directors and invitations. An invitation is a single-use random token emailed
// to one address; only its hash is kept, in the association's .invites.json.
// ---------------------------------------------------------------------------

const HOA_INVITE_LIFETIME_SECS = 14 * 24 * 60 * 60;

/** Signed-in user's role, or null; admins who are not members get 'admin'. */
function hoaAssociationRole(string $assnId): ?string
{
    $uid = hoaSignedInUid();
    if ($uid === null) return null;
    foreach (hoaAssociationMembers($assnId) as $member) {
        if ($member['uid'] === $uid) return $member['role'];
    }
    return hoaIsSiteAdmin() ? 'admin' : null;
}

function hoaProfileName(string $assnId): string
{
    $file = hoaAssociationDir($assnId) . '/Profile_' . $assnId . '.json';
    $profile = is_file($file) ? json_decode((string)file_get_contents($file), true) : null;
    $name = $profile['formal_name']['value'] ?? $profile['formal_name'] ?? '';
    return is_string($name) && trim($name) !== '' ? trim($name) : $assnId;
}

/** @return list<array{assn_id:string, name:string, role:string}> */
function hoaMyAssociations(): array
{
    $uid = hoaSignedInUid();
    if ($uid === null) return [];
    hoaRequireAssociationAccessTable();
    $list = [];
    foreach ((hoaAssociationStore()['byUser'])($uid) as $row) {
        $id = (string)$row['assn_id'];
        if (is_file(hoaAssociationDir($id) . '/Profile_' . $id . '.json')) {
            $list[] = ['assn_id' => $id, 'name' => hoaProfileName($id), 'role' => (string)$row['role']];
        }
    }
    return $list;
}

/** @return list<array> */
function hoaReadInvites(string $assnId): array
{
    $file = hoaAssociationDir($assnId) . '/.invites.json';
    $data = is_file($file) ? json_decode((string)file_get_contents($file), true) : [];
    return array_values(array_filter(is_array($data) ? $data : [],
        fn($i) => is_array($i) && ($i['expires_at'] ?? 0) > time()));
}

function hoaWriteInvites(string $assnId, array $invites): void
{
    file_put_contents(hoaAssociationDir($assnId) . '/.invites.json', json_encode(array_values($invites)), LOCK_EX);
}

/** Returns the invitation URL path; the caller emails it. */
function hoaCreateInvite(string $assnId, string $email): string
{
    $role = hoaAssociationRole($assnId);
    if ($role === null || $role === 'admin') {
        throw new HoaAssociationAccessDenied('Only this association\'s directors can invite other directors.');
    }
    $email = strtolower(trim($email));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new InvalidArgumentException('Please enter a valid e-mail address.');
    }
    $token = bin2hex(random_bytes(32));
    $invites = array_values(array_filter(hoaReadInvites($assnId), fn($i) => ($i['email'] ?? '') !== $email));
    $invites[] = ['email' => $email, 'token_hash' => hash('sha256', $token), 'invited_by' => hoaSignedInUid(),
        'created_at' => time(), 'expires_at' => time() + HOA_INVITE_LIFETIME_SECS];
    hoaWriteInvites($assnId, $invites);
    return '/pages/accept_invite.php?' . http_build_query(['a' => $assnId, 't' => $token]);
}

/** Adds the signed-in user as a director if the token matches an invitation sent to their e-mail address. */
function hoaAcceptInvite(string $assnId, string $token, string $signedInEmail): void
{
    $invalid = 'That invitation is not valid. It may have expired or already been used; ask a director to send a new one.';
    if (!hoaValidAssociationID($assnId) || !preg_match('/^[a-f0-9]{64}$/D', $token)) {
        throw new InvalidArgumentException($invalid);
    }
    hoaRequireAssociationAccessTable();
    $invites = hoaReadInvites($assnId);
    foreach ($invites as $index => $invite) {
        if (hash_equals((string)($invite['token_hash'] ?? ''), hash('sha256', $token))) {
            if (strtolower(trim($signedInEmail)) !== ($invite['email'] ?? '')) {
                throw new InvalidArgumentException('This invitation was sent to ' . $invite['email']
                    . '. Sign in with that e-mail address (or register it) to accept it.');
            }
            hoaAddAssociationMember($assnId, (int)hoaSignedInUid(), 'director', (int)($invite['invited_by'] ?? 0) ?: null);
            unset($invites[$index]);
            hoaWriteInvites($assnId, $invites);
            error_log('Association access: uid ' . hoaSignedInUid() . " accepted invitation to $assnId");
            return;
        }
    }
    throw new InvalidArgumentException($invalid);
}

/** @return array{members: list<array>, invites: list<array>, role: string} */
function hoaDirectorsOverview(string $assnId): array
{
    $role = hoaAssociationRole($assnId);
    if ($role === null) {
        throw new HoaAssociationAccessDenied('You are not a director of this association.');
    }
    $members = [];
    foreach (hoaAssociationMembers($assnId) as $member) {
        $user = (hoaAssociationStore()['user'])($member['uid']);
        $members[] = ['uid' => $member['uid'], 'role' => $member['role'], 'email' => (string)($user['login_email'] ?? ''),
            'name' => trim(($user['name_first'] ?? '') . ' ' . ($user['name_last'] ?? '')),
            'you' => $member['uid'] === hoaSignedInUid()];
    }
    $invites = array_map(fn($i) => ['email' => $i['email'], 'expires_at' => $i['expires_at']], hoaReadInvites($assnId));
    return ['members' => $members, 'invites' => $invites, 'role' => $role];
}

/** Owners may remove anyone but the last owner; any director may remove themself. */
function hoaRemoveDirector(string $assnId, int $uid): void
{
    $role = hoaAssociationRole($assnId);
    $self = $uid === hoaSignedInUid();
    if (!$self && $role !== 'owner' && $role !== 'admin') {
        throw new HoaAssociationAccessDenied('Only an owner can remove other directors.');
    }
    $members = hoaAssociationMembers($assnId);
    $owners = array_filter($members, fn($m) => $m['role'] === 'owner');
    $target = array_values(array_filter($members, fn($m) => $m['uid'] === $uid))[0] ?? null;
    if ($target === null) {
        throw new InvalidArgumentException('That person is not a director of this association.');
    }
    if ($target['role'] === 'owner' && count($owners) <= 1) {
        throw new InvalidArgumentException('An association needs at least one owner. Make another director an owner first.');
    }
    (hoaAssociationStore()['remove'])($assnId, $uid);
    error_log('Association access: uid ' . hoaSignedInUid() . " removed uid $uid from $assnId");
}

/** Owners may make another director an owner too. */
function hoaMakeOwner(string $assnId, int $uid): void
{
    if (!in_array(hoaAssociationRole($assnId), ['owner', 'admin'], true)) {
        throw new HoaAssociationAccessDenied('Only an owner can make another director an owner.');
    }
    if (!in_array($uid, array_column(hoaAssociationMembers($assnId), 'uid'), true)) {
        throw new InvalidArgumentException('That person is not a director of this association.');
    }
    (hoaAssociationStore()['setRole'])($assnId, $uid, 'owner');
}

function hoaRevokeInvite(string $assnId, string $email): void
{
    if (!in_array(hoaAssociationRole($assnId), ['owner', 'director', 'admin'], true)) {
        throw new HoaAssociationAccessDenied('You are not a director of this association.');
    }
    hoaWriteInvites($assnId, array_filter(hoaReadInvites($assnId), fn($i) => $i['email'] !== strtolower(trim($email))));
}
