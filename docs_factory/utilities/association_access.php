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
 * The first save of a new ID establishes it for the requester. A signed-in guest
 * holding the key claims the association by loading or saving the profile.
 * Older profiles without memberships or guest keys require verified recovery.
 */

require_once __DIR__ . '/../src/Db.php';
require_once __DIR__ . '/request_transport.php';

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
 * @return array<string, mixed> root folder plus ready/lock/members/add/byUser/remove/setRole/user callables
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
        'lock' => static function (string $assnId, callable $action): mixed {
            $name = hash('sha256', 'hoakit-association-' . strtolower($assnId));
            if ((int)(Db::fetchOne('SELECT GET_LOCK(?, 15) acquired', [$name])['acquired'] ?? 0) !== 1) {
                throw new HoaAssociationAccessDenied('This association is busy. Please try again.', 503);
            }
            try {
                return $action();
            } finally {
                if ((int)(Db::fetchOne('SELECT RELEASE_LOCK(?) released', [$name])['released'] ?? 0) !== 1) {
                    error_log("Association access: could not release write lock for $assnId");
                }
            }
        },
        'members' => fn(string $assnId): array => Db::fetchAll('SELECT assn_id, uid, role FROM association_members WHERE assn_id = ?', [$assnId]),
        'add' => static function (string $assnId, int $uid, string $role, ?int $addedBy): int {
            return Db::transaction(static function () use ($assnId, $uid, $role, $addedBy): int {
                if (Db::fetchOne('SELECT uid FROM users WHERE uid = ? FOR UPDATE', [$uid]) === null) {
                    throw new HoaAssociationAccessDenied('This account no longer exists. Sign in with an active account.');
                }
                return Db::execute(
                    'INSERT IGNORE INTO association_members (assn_id, uid, role, added_by, added_at) VALUES (?, ?, ?, ?, ?)',
                    [$assnId, $uid, $role, $addedBy, time()]);
            });
        },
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

/** Author mode does not grant access to data stored in userfiles. */
function hoaRequireUserWorkspace(string $assnId): string
{
    if (!hoaValidAssociationID($assnId)) {
        throw new HoaAssociationAccessDenied('That association ID is not valid.');
    }
    $dir = hoaAssociationDir($assnId);
    if (is_link($dir) || hoaAuthorizeAssociation($assnId) === 'new') {
        throw new HoaAssociationAccessDenied('Load or save an association profile before using its workspace.');
    }
    return $dir;
}

/** Resolve a workspace-relative path (including paths not created yet). */
function hoaWorkspaceChildPath(string $root, string $relative): string
{
    if (preg_match('/[\x00-\x1f\x7f\\\\]/', $relative)) {
        throw new HoaAssociationAccessDenied('Invalid workspace path.');
    }
    $path = rtrim($root, '/');
    foreach (explode('/', $relative) as $segment) {
        if ($segment === '' || $segment === '.' || $segment === '..') {
            throw new HoaAssociationAccessDenied('Invalid workspace path.');
        }
        $path .= '/' . $segment;
        if (is_link($path)) {
            throw new HoaAssociationAccessDenied('Workspace paths cannot contain symbolic links.');
        }
    }
    return $path;
}

function hoaGenerationReportPath(string $reportsDir, string $runId): string
{
    $safeRun = preg_replace('/[^A-Za-z0-9\-_.]/', '_', $runId);
    return hoaWorkspaceChildPath($reportsDir, 'Report_Issues in document generation-' . $safeRun . '.md');
}

function hoaWithAssociationLock(string $assnId, callable $action): mixed
{
    if (!hoaValidAssociationID($assnId)) {
        throw new HoaAssociationAccessDenied('That association ID is not valid.');
    }
    return (hoaAssociationStore()['lock'])($assnId, static function () use ($action) {
        clearstatcache(true);
        return $action();
    });
}

/** @param list<string> $assnIds */
function hoaWithAssociationLocks(array $assnIds, callable $action): mixed
{
    sort($assnIds, SORT_STRING | SORT_FLAG_CASE);
    foreach (array_reverse($assnIds) as $assnId) {
        $next = $action;
        $action = static fn(): mixed => hoaWithAssociationLock($assnId, $next);
    }
    return $action();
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
            'secure' => ($_SERVER['HTTPS'] ?? '') === 'on'
                || ($_SERVER['SERVER_PORT'] ?? '') === '443'
                || hoaHasTrustedForwardedHttps($_SERVER),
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
    $json = json_encode(['guest_key_hashes' => array_values(array_unique($hashes)), 'updated_at' => time()], JSON_THROW_ON_ERROR);
    if (file_put_contents($file, $json, LOCK_EX) !== strlen($json)) {
        throw new RuntimeException('Could not write the association access record.');
    }
}

/** Nonempty workspace folders without an access record are treated as legacy data. */
function hoaAssociationEstablished(string $assnId): bool
{
    $dir = hoaAssociationDir($assnId);
    return is_link($dir) || (is_dir($dir) ? (new FilesystemIterator($dir))->valid() : file_exists($dir));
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
    $members = [];
    foreach ((hoaAssociationStore()['members'])($assnId) as $row) {
        // MySQL compares IDs case-insensitively; file paths may not.
        if ($row['assn_id'] !== $assnId) {
            throw new HoaAssociationAccessDenied('Use the Association ID exactly as it appears on the profile.');
        }
        $members[] = ['uid' => (int)$row['uid'], 'role' => (string)$row['role']];
    }
    return $members;
}

function hoaAddAssociationMember(string $assnId, int $uid, string $role, ?int $addedBy = null): void
{
    (hoaAssociationStore()['add'])($assnId, $uid, $role, $addedBy);
}

/** Only a validated profile load may request a guest claim here. */
function hoaAuthorizeAssociation(string $assnId, bool $claimGuest = false): string
{
    if (!hoaValidAssociationID($assnId)) {
        throw new HoaAssociationAccessDenied('That association ID is not valid.');
    }
    hoaRequireAssociationAccessTable();
    $members = hoaAssociationMembers($assnId);
    if ($members !== []) {
        return hoaAuthorizeAssociationMembers($members);
    }
    return hoaWithAssociationLock($assnId, fn(): string => hoaAuthorizeAssociationUnderLock($assnId, false, $claimGuest));
}

function hoaAuthorizeAssociationMembers(array $members): string
{
    $uid = hoaSignedInUid();
    if ($uid !== null && in_array($uid, array_column($members, 'uid'), true)) {
        return 'member';
    }
    if (hoaIsSiteAdmin()) {
        return 'admin';
    }
    throw new HoaAssociationAccessDenied($uid === null
        ? 'This association\'s profile belongs to registered directors. Sign in to use it.'
        : 'Your account does not have access to this association\'s profile. Ask a director who does to invite you.');
}

/** Re-read both stores after acquiring the association lock. */
function hoaAuthorizeAssociationUnderLock(string $assnId, bool $establish, bool $claimGuest): string
{
    $members = hoaAssociationMembers($assnId);
    if ($members !== []) {
        return hoaAuthorizeAssociationMembers($members);
    }

    $uid = hoaSignedInUid();
    if (!hoaAssociationEstablished($assnId)) {
        if (!$establish) {
            return 'new'; // Nothing stored yet, so nothing to protect.
        }
        $root = hoaUserfilesRoot();
        if (is_dir($root)) {
            foreach (new FilesystemIterator($root) as $entry) {
                $existingId = $entry->getFilename();
                if ($existingId !== $assnId && strcasecmp($existingId, $assnId) === 0) {
                    throw new HoaAssociationAccessDenied('Use the Association ID exactly as it appears on the profile.');
                }
            }
        }
        if ($uid !== null) {
            hoaAddAssociationMember($assnId, $uid, 'owner');
            error_log("Association access: uid $uid created association $assnId");
            return 'member';
        }
        hoaWriteAccessFile($assnId, [hash('sha256', hoaIssueGuestKey())]);
        return 'guest';
    }

    $access = hoaReadAccessFile($assnId);
    if ($access['guest_key_hashes'] === []) {
        if (hoaIsSiteAdmin()) {
            return 'admin';
        }
        // Signing in may be all that is needed (administrators), so ask before reporting ownership.
        throw new HoaAssociationAccessDenied($uid === null
            ? 'This association\'s profile is protected. Sign in to use it.'
            : 'This profile needs verified ownership. Contact the site administrator to request access.');
    }

    $guestKey = hoaGuestKey();
    if ($guestKey === null || !in_array(hash('sha256', $guestKey), $access['guest_key_hashes'], true)) {
        if (hoaIsSiteAdmin()) {
            return 'admin';
        }
        throw new HoaAssociationAccessDenied('A profile for this association was started on another computer. Use that computer, or sign in there to make the profile available from any computer.');
    }

    if ($uid !== null && ($establish || ($claimGuest && is_file(hoaAssociationDir($assnId) . "/Profile_$assnId.json")))) {
        hoaAddAssociationMember($assnId, $uid, 'owner');
        hoaWriteAccessFile($assnId, []);
        error_log("Association access: uid $uid claimed guest association $assnId");
        return 'claimed';
    }

    $accessFile = hoaAssociationDir($assnId) . '/.access.json';
    if ((int)filemtime($accessFile) < time() - 86400 && !touch($accessFile)) {
        error_log("Association access: could not refresh guest activity for $assnId");
    }
    return 'guest';
}

/** @return array{access: string, savedAt: int} */
function hoaSaveAssociationProfile(string $assnId, string $json): array
{
    hoaRequireAssociationAccessTable();
    return hoaWithAssociationLock($assnId, static function () use ($assnId, $json): array {
        $access = hoaAuthorizeAssociationUnderLock($assnId, true, true);
        $dir = hoaAssociationDir($assnId);
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException('Could not create the association folder.');
        }
        $path = "$dir/Profile_$assnId.json";
        if (file_put_contents($path, $json, LOCK_EX) !== strlen($json)) {
            throw new RuntimeException('Could not write the profile file.');
        }
        clearstatcache(true, $path);
        $savedAt = filemtime($path);
        if ($savedAt === false) {
            throw new RuntimeException('Could not read the profile save time.');
        }
        return ['access' => $access, 'savedAt' => $savedAt];
    });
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
    $status = $denied->getCode() === 503 ? 503 : 403;
    if (!headers_sent()) {
        http_response_code($status);
        header('Content-Type: application/json');
    }
    echo json_encode(['success' => false, 'accessDenied' => $status === 403, 'error' => $denied->getMessage(), 'message' => $denied->getMessage()]);
    exit;
}

// ---------------------------------------------------------------------------
// Directors and invitations. An invitation is a single-use random token emailed
// to one address; only its hash is kept, in the association's .invites.json.
// ---------------------------------------------------------------------------

const HOA_INVITE_LIFETIME_SECS = 14 * 24 * 60 * 60;

final class HoaInvitationStorageException extends RuntimeException
{
}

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
    if (!file_exists($file)) {
        return [];
    }
    $json = @file_get_contents($file);
    $data = $json !== false ? json_decode($json, true) : null;
    if (!is_array($data) || !array_is_list($data)) {
        error_log("Association access: could not read invitations for $assnId");
        throw new HoaInvitationStorageException('Could not read the association invitations. Please try again later.');
    }
    return array_values(array_filter($data,
        fn($i) => is_array($i) && ($i['expires_at'] ?? 0) > time()));
}

function hoaWriteInvitesUnderLock(string $assnId, array $invites): void
{
    $path = hoaAssociationDir($assnId) . '/.invites.json';
    $directory = realpath(dirname($path));
    $json = json_encode(array_values($invites), JSON_THROW_ON_ERROR);
    $staged = $directory !== false ? @tempnam($directory, '.invites-') : false;
    try {
        if ($staged === false || dirname($staged) !== $directory
            || @file_put_contents($staged, $json) !== strlen($json) || !@rename($staged, $path)) {
            error_log("Association access: could not save invitations for $assnId");
            throw new HoaInvitationStorageException('Could not save the association invitations. Please try again later.');
        }
    } finally {
        if ($staged !== false && is_file($staged) && !@unlink($staged)) {
            error_log("Association access: could not remove staged invitations for $assnId");
        }
    }
}

/** @return array{path:string, token_hash:string} Invitation link and its stored identifier. */
function hoaCreateInvite(string $assnId, string $email): array
{
    return hoaWithAssociationLock($assnId, static function () use ($assnId, $email): array {
        if (!in_array(hoaAssociationRole($assnId), ['owner', 'director'], true)) {
            throw new HoaAssociationAccessDenied('Only this association\'s directors can invite other directors.');
        }
        $email = strtolower(trim($email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Please enter a valid e-mail address.');
        }
        $token = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $token);
        $invites = array_filter(hoaReadInvites($assnId), fn($i) => ($i['email'] ?? '') !== $email);
        $invites[] = ['email' => $email, 'token_hash' => $tokenHash, 'invited_by' => hoaSignedInUid(),
            'created_at' => time(), 'expires_at' => time() + HOA_INVITE_LIFETIME_SECS];
        hoaWriteInvitesUnderLock($assnId, $invites);
        return ['path' => '/pages/accept_invite.php?' . http_build_query(['a' => $assnId, 't' => $token]),
            'token_hash' => $tokenHash];
    });
}

/** Adds the signed-in user as a director if the token matches an invitation sent to their e-mail address. */
function hoaAcceptInvite(string $assnId, string $token): void
{
    $invalid = 'That invitation is not valid. It may have expired or already been used; ask a director to send a new one.';
    if (!hoaValidAssociationID($assnId) || !preg_match('/^[a-f0-9]{64}$/D', $token)) {
        throw new InvalidArgumentException($invalid);
    }
    hoaRequireAssociationAccessTable();
    hoaWithAssociationLock($assnId, static function () use ($assnId, $token, $invalid): void {
        $uid = hoaSignedInUid();
        if ($uid === null) {
            throw new HoaAssociationAccessDenied('Sign in to accept this invitation.');
        }
        // Read the account's current address; the session copy is stale after an e-mail change elsewhere.
        $signedInEmail = (string)((hoaAssociationStore()['user'])($uid)['login_email'] ?? '');
        $tokenHash = hash('sha256', $token);
        $invites = hoaReadInvites($assnId);
        foreach ($invites as $index => $invite) {
            if (hash_equals((string)($invite['token_hash'] ?? ''), $tokenHash)) {
                if (strtolower(trim($signedInEmail)) !== ($invite['email'] ?? '')) {
                    throw new InvalidArgumentException('This invitation was sent to ' . $invite['email']
                        . '. Sign in with that e-mail address (or register it) to accept it.');
                }
                hoaAddAssociationMember($assnId, $uid, 'director', (int)($invite['invited_by'] ?? 0) ?: null);
                unset($invites[$index]);
                hoaWriteInvitesUnderLock($assnId, $invites);
                error_log("Association access: uid $uid accepted invitation to $assnId");
                return;
            }
        }
        throw new InvalidArgumentException($invalid);
    });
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

/** @param list<array{uid:int, role:string}> $members */
function hoaHasOtherAssociationOwner(array $members, int $uid): bool
{
    $findUser = hoaAssociationStore()['user'];
    foreach ($members as $member) {
        if ($member['uid'] !== $uid && $member['role'] === 'owner' && $findUser($member['uid']) !== null) {
            return true;
        }
    }
    return false;
}

/** Owners may remove anyone but the last owner; any director may remove themself. */
function hoaRemoveDirector(string $assnId, int $uid): void
{
    hoaWithAssociationLock($assnId, static function () use ($assnId, $uid): void {
        $role = hoaAssociationRole($assnId);
        $self = $uid === hoaSignedInUid();
        if (!$self && $role !== 'owner' && $role !== 'admin') {
            throw new HoaAssociationAccessDenied('Only an owner can remove other directors.');
        }
        $members = hoaAssociationMembers($assnId);
        $target = array_values(array_filter($members, fn($m) => $m['uid'] === $uid))[0] ?? null;
        if ($target === null) {
            throw new InvalidArgumentException('That person is not a director of this association.');
        }
        if ($target['role'] === 'owner' && !hoaHasOtherAssociationOwner($members, $uid)) {
            throw new InvalidArgumentException('An association needs at least one owner. Make another director an owner first.');
        }
        (hoaAssociationStore()['remove'])($assnId, $uid);
        error_log('Association access: uid ' . hoaSignedInUid() . " removed uid $uid from $assnId");
    });
}

/** Owners may make another director an owner too. */
function hoaMakeOwner(string $assnId, int $uid): void
{
    hoaWithAssociationLock($assnId, static function () use ($assnId, $uid): void {
        if (!in_array(hoaAssociationRole($assnId), ['owner', 'admin'], true)) {
            throw new HoaAssociationAccessDenied('Only an owner can make another director an owner.');
        }
        if (!in_array($uid, array_column(hoaAssociationMembers($assnId), 'uid'), true)) {
            throw new InvalidArgumentException('That person is not a director of this association.');
        }
        (hoaAssociationStore()['setRole'])($assnId, $uid, 'owner');
    });
}

function hoaRevokeInvite(string $assnId, string $email): void
{
    hoaWithAssociationLock($assnId, static function () use ($assnId, $email): void {
        if (!in_array(hoaAssociationRole($assnId), ['owner', 'director', 'admin'], true)) {
            throw new HoaAssociationAccessDenied('You are not a director of this association.');
        }
        $email = strtolower(trim($email));
        hoaRemoveInvitesUnderLock($assnId, static fn(array $i): bool => ($i['email'] ?? '') === $email);
    });
}

/** Undo only the invitation created for the failed delivery, not a newer one for the same address. */
function hoaDiscardUndeliveredInvite(string $assnId, string $tokenHash): void
{
    hoaWithAssociationLock($assnId, static fn() =>
        hoaRemoveInvitesUnderLock($assnId, static fn(array $i): bool => ($i['token_hash'] ?? '') === $tokenHash));
}

function hoaRemoveInvitesUnderLock(string $assnId, callable $matches): void
{
    $invites = hoaReadInvites($assnId);
    $remaining = array_filter($invites, static fn(array $i): bool => !$matches($i));
    if (count($remaining) !== count($invites)) {
        hoaWriteInvitesUnderLock($assnId, $remaining);
    }
}
