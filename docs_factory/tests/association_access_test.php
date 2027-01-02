<?php
declare(strict_types=1);

// Run: php docs_factory/tests/association_access_test.php
require_once __DIR__ . '/../utilities/association_access.php';

if (PHP_SAPI === 'cli-server' && getenv('HOA_GUEST_COOKIE_FIXTURE') === '1') {
    // Simulate the connection metadata Apache would provide, independently of request headers.
    if (isset($_GET['direct'])) $_SERVER['HTTPS'] = 'on';
    if (isset($_GET['remote'])) $_SERVER['REMOTE_ADDR'] = '198.51.100.1';
    hoaIssueGuestKey();
    return;
}
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = sys_get_temp_dir() . '/hoa_assn_access_test_' . bin2hex(random_bytes(4));
mkdir($root, 0775, true);
$members = [];
$tableReady = true;
$onLock = null;
hoaUseAssociationStore([
    'root' => $root,
    'ready' => function () use (&$tableReady): bool { return $tableReady; },
    'lock' => function (string $id, callable $action) use (&$onLock): mixed {
        if ($onLock !== null) {
            $onLock($id);
        }
        return $action();
    },
    'members' => function (string $id) use (&$members): array {
        foreach ($members as $storedId => $list) {
            if (strcasecmp((string)$storedId, $id) === 0) {
                return array_map(fn(array $member): array => $member + ['assn_id' => (string)$storedId], $list);
            }
        }
        return [];
    },
    'add' => function (string $id, int $uid, string $role, ?int $by) use (&$members): int {
        $members[$id][$uid] = ['uid' => $uid, 'role' => $role];
        return 1;
    },
    'byUser' => function (int $uid) use (&$members): array {
        $rows = [];
        foreach ($members as $id => $list) {
            if (isset($list[$uid])) $rows[] = ['assn_id' => (string)$id, 'role' => $list[$uid]['role']];
        }
        return $rows;
    },
    'remove' => function (string $id, int $uid) use (&$members): int { unset($members[$id][$uid]); return 1; },
    'setRole' => function (string $id, int $uid, string $role) use (&$members): int { $members[$id][$uid]['role'] = $role; return 1; },
    'user' => fn(int $uid): array => ['login_email' => "user$uid@example.com", 'name_first' => "User$uid", 'name_last' => ''],
]);

$failures = 0;
function check(string $name, bool $ok): void
{
    global $failures;
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . PHP_EOL;
    if (!$ok) $failures++;
}
function as_guest(?string $key): void
{
    $_SESSION = [];
    unset($_COOKIE[HOA_GUEST_KEY_COOKIE]);
    if ($key !== null) $_COOKIE[HOA_GUEST_KEY_COOKIE] = $key;
}
function as_user(int $uid, bool $admin = false): void
{
    $_SESSION = ['login' => 1, 'uid' => $uid, 'user_type' => $admin ? 1 : 0];
}
function outcome(string $id, bool $claimGuest = false): string
{
    try {
        return hoaAuthorizeAssociation($id, $claimGuest);
    } catch (HoaAssociationAccessDenied $denied) {
        return 'denied';
    }
}
function fails(callable $action): bool
{
    try { $action(); return false; } catch (HoaAssociationAccessDenied | InvalidArgumentException) { return true; }
}
function denial(string $id): string
{
    try { hoaAuthorizeAssociation($id); return ''; } catch (HoaAssociationAccessDenied $denied) { return $denied->getMessage(); }
}
function save_profile(string $id): void
{
    file_put_contents(hoaAssociationDir($id) . "/Profile_$id.json", '{}');
}

function check_guest_cookie(): void
{
    $listener = stream_socket_server('tcp://127.0.0.1:0');
    if ($listener === false) throw new RuntimeException('Cannot allocate a port for the cookie test.');
    $address = stream_socket_get_name($listener, false);
    fclose($listener);
    $server = proc_open([PHP_BINARY, '-S', $address, '-t', __DIR__, __FILE__],
        [1 => STDERR, 2 => ['pipe', 'w']], $pipes, __DIR__, ['HOA_GUEST_COOKIE_FIXTURE' => '1'] + getenv());
    if (!is_resource($server)) throw new RuntimeException('Cannot start the cookie test server.');
    try {
        for ($attempt = 0; $attempt < 50; $attempt++) {
            $socket = @stream_socket_client("tcp://$address", $code, $error, 0.1);
            if ($socket !== false) {
                fclose($socket);
                break;
            }
            usleep(100000);
        }
        if ($socket === false) throw new RuntimeException("Cookie test server is not ready: $error");

        foreach ([
            'direct HTTPS' => ['?direct=1', '', true],
            'HTTPS from loopback proxy' => ['', 'X-Forwarded-Proto: https', true],
            'forwarded HTTPS from a non-loopback peer' => ['?remote=1', 'X-Forwarded-Proto: https', false],
            'plain HTTP' => ['', '', false],
        ] as $label => [$query, $header, $secure]) {
            $context = stream_context_create(['http' => ['header' => $header, 'timeout' => 3]]);
            $headers = get_headers("http://$address/$query", true, $context);
            $cookie = $headers['Set-Cookie'] ?? '';
            check("guest cookie over $label", is_string($cookie)
                && preg_match('/^hoa_guest_key=[a-f0-9]{64};/', $cookie) === 1
                && (preg_match('/;\s*secure(?:;|$)/i', $cookie) === 1) === $secure);
        }
    } finally {
        proc_terminate($server);
        fclose($pipes[2]);
        proc_close($server);
    }
}

$members_of = function (string $id) use (&$members): array { return array_keys($members[$id] ?? []); };

try {
    check_guest_cookie();
    check('rejects traversal IDs', outcome('../etc') === 'denied' && !hoaValidAssociationID('a/b') && !hoaValidAssociationID(''));

    // Guest creates an association; only the same browser key may use it.
    as_guest(null);
    check('unsaved ID is open (nothing to protect)', outcome('GUESTA0000000001') === 'new');
    $saved = hoaSaveAssociationProfile('GUESTA0000000001', '{}');
    check('guest save establishes and returns the save time', $saved['access'] === 'guest'
        && $saved['savedAt'] === filemtime("$root/GUESTA0000000001/Profile_GUESTA0000000001.json"));
    $key = $_COOKIE[HOA_GUEST_KEY_COOKIE];
    check('guest key is 64 hex chars and only its hash is stored', strlen($key) === 64
        && !str_contains((string)file_get_contents("$root/GUESTA0000000001/.access.json"), $key));
    as_guest($key);
    touch("$root/GUESTA0000000001/.access.json", time() - 5 * 86400);
    check('same guest key reloads', outcome('GUESTA0000000001') === 'guest');
    clearstatcache();
    check('guest use counts as activity for cleanup', filemtime("$root/GUESTA0000000001/.access.json") > time() - 60);
    as_guest(bin2hex(random_bytes(32)));
    check('other guest is denied', outcome('GUESTA0000000001') === 'denied');
    as_guest(null);
    check('guest without key is denied', outcome('GUESTA0000000001') === 'denied');
    as_user(7);
    check('signed-in user without the key is denied', outcome('GUESTA0000000001') === 'denied');

    // The guest signs in: the association becomes theirs and members-only.
    as_user(5);
    $_COOKIE[HOA_GUEST_KEY_COOKIE] = $key;
    check('ordinary access does not convert an existing guest workspace to account ownership',
        outcome('GUESTA0000000001') === 'guest' && $members_of('GUESTA0000000001') === []);
    check('loading the profile links a signed-in guest key holder to the workspace', outcome('GUESTA0000000001', true) === 'claimed'
        && $members_of('GUESTA0000000001') === [5] && !is_file("$root/GUESTA0000000001/.access.json"));
    check('member keeps access', outcome('GUESTA0000000001') === 'member');
    as_guest($key);
    check('guest key no longer works after claim', outcome('GUESTA0000000001') === 'denied');
    as_user(8);
    check('other account is denied', outcome('GUESTA0000000001') === 'denied');
    as_user(9, true);
    check('site admin may use it', outcome('GUESTA0000000001') === 'admin');

    // Signed-in user creates an association.
    as_user(11);
    $onLock = function (string $id) use (&$members): void {
        $members[$id][10] = ['uid' => 10, 'role' => 'owner'];
    };
    check('save respects ownership established while waiting for the lock',
        fails(fn() => hoaSaveAssociationProfile('USERB00000000001', '{}'))
        && $members_of('USERB00000000001') === [10]
        && !file_exists("$root/USERB00000000001/Profile_USERB00000000001.json"));
    $onLock = null;

    // Profiles saved before access control existed.
    mkdir("$root/LEGACY0000000001", 0775, true);
    save_profile('LEGACY0000000001');
    as_guest(null);
    check('legacy profile is private until recovery', outcome('LEGACY0000000001') === 'denied');
    check('signed-out visitors are asked to sign in before being told about ownership',
        denial('LEGACY0000000001') === 'This association\'s profile is protected. Sign in to use it.');
    as_user(12);
    check('a signed-in account without access is told the profile needs verified ownership',
        str_contains(denial('LEGACY0000000001'), 'needs verified ownership'));
    as_user(9, true);
    check('admin does not claim legacy profile', outcome('LEGACY0000000001') === 'admin' && $members_of('LEGACY0000000001') === []);
    as_user(12);
    mkdir("$root/OLDDOCUMENTS001/documents", 0775, true);
    check('legacy profile cannot be claimed by an ordinary account',
        outcome('LEGACY0000000001', true) === 'denied'
        && fails(fn() => hoaSaveAssociationProfile('LEGACY0000000001', '{"updated":true}'))
        && $members_of('LEGACY0000000001') === []
        && file_get_contents("$root/LEGACY0000000001/Profile_LEGACY0000000001.json") === '{}');
    check('existing legacy storage is reserved even without a profile or when another casing is used',
        outcome('OLDDOCUMENTS001') === 'denied'
        && fails(fn() => hoaSaveAssociationProfile('OLDDOCUMENTS001', '{}'))
        && fails(fn() => hoaSaveAssociationProfile('legacy0000000001', '{}'))
        && $members_of('OLDDOCUMENTS001') === []);

    // Request scanning.
    as_guest(null);
    $_GET = ['assn_ID' => 'GUESTA0000000001'];
    $denied = false;
    try { hoaRequestedAssociationIDs(); } catch (HoaAssociationAccessDenied) { $denied = true; }
    check('request IDs are collected', !$denied && hoaRequestedAssociationIDs() === ['GUESTA0000000001']);
    $_GET = ['hoa_assn' => '../x'];
    try { hoaRequestedAssociationIDs(); } catch (HoaAssociationAccessDenied) { $denied = true; }
    check('malformed request ID is refused', $denied);
    $_GET = [];

    // Directors and invitations (user 12 creates and owns the association).
    $assn = 'DIRECTORS0000001';
    as_user(12);
    check('signed-in save makes owner',
        hoaSaveAssociationProfile($assn, '{}')['access'] === 'member' && $members_of($assn) === [12]);
    check('membership only authorizes the exact association folder', outcome(strtolower($assn)) === 'denied');
    $mine = hoaMyAssociations();
    check('my associations lists owned profiles', count($mine) === 1 && $mine[0]['assn_id'] === $assn && $mine[0]['role'] === 'owner');
    check('invite rejects a bad e-mail address', fails(fn() => hoaCreateInvite($assn, 'not-an-email')));
    $invite = hoaCreateInvite($assn, 'User13@Example.com');
    parse_str((string)parse_url($invite['path'], PHP_URL_QUERY), $link);
    check('invite link carries the ID and a 64-hex token, stored only as a hash', $link['a'] === $assn
        && preg_match('/^[a-f0-9]{64}$/', $link['t']) === 1 && !str_contains((string)file_get_contents("$root/$assn/.invites.json"), $link['t']));
    as_user(14);
    check('non-directors cannot invite or view directors', fails(fn() => hoaCreateInvite($assn, 'x@example.com'))
        && fails(fn() => hoaDirectorsOverview($assn)));
    $_SESSION['user_email'] = 'user14@example.com';
    check('invite only works for the invited address', fails(fn() => hoaAcceptInvite($assn, $link['t'], 'user14@example.com')));
    as_user(13);
    check('wrong token is refused', fails(fn() => hoaAcceptInvite($assn, str_repeat('0', 64), 'user13@example.com')));
    hoaAcceptInvite($assn, $link['t'], 'user13@example.com');
    check('invited user becomes a director and the invite is used up', hoaAssociationRole($assn) === 'director'
        && outcome($assn) === 'member' && hoaReadInvites($assn) === []);
    check('invite cannot be reused', fails(fn() => hoaAcceptInvite($assn, $link['t'], 'user13@example.com')));
    check('directors cannot remove others or make owners', fails(fn() => hoaRemoveDirector($assn, 12)) && fails(fn() => hoaMakeOwner($assn, 13)));
    $overview = hoaDirectorsOverview($assn);
    check('overview lists members with e-mail and marks you', count($overview['members']) === 2
        && array_column($overview['members'], 'you', 'uid') === [12 => false, 13 => true] && $overview['role'] === 'director');
    as_user(12);
    check('last owner cannot leave', fails(fn() => hoaRemoveDirector($assn, 12)));
    check('owner cannot promote a non-member', fails(fn() => hoaMakeOwner($assn, 99)));
    hoaMakeOwner($assn, 13);
    $onLock = function (string $id) use (&$members): void {
        unset($members[$id][13]);
    };
    check('last owner cannot leave after a competing departure finishes',
        fails(fn() => hoaRemoveDirector($assn, 12)) && $members_of($assn) === [12]);
    $onLock = null;
    $members[$assn][13] = ['uid' => 13, 'role' => 'owner'];
    hoaRemoveDirector($assn, 12);
    check('an owner can leave while another owner remains', $members_of($assn) === [13] && hoaAssociationRole($assn) === null);
    as_user(13);
    hoaCreateInvite($assn, 'user15@example.com');
    hoaRevokeInvite($assn, 'USER15@example.com');
    check('invitations can be cancelled', hoaReadInvites($assn) === []);

    $onLock = static function (string $id) use (&$onLock): void {
        $onLock = null;
        hoaCreateInvite($id, 'user16@example.com');
    };
    hoaCreateInvite($assn, 'user15@example.com');
    $onLock = null;
    check('creating an invitation preserves another invitation issued while waiting for the lock',
        array_column(hoaReadInvites($assn), 'email') === ['user16@example.com', 'user15@example.com']);

    $onLock = static function (string $id) use (&$onLock): void {
        $onLock = null;
        hoaCreateInvite($id, 'user17@example.com');
    };
    hoaRevokeInvite($assn, 'user15@example.com');
    $onLock = null;
    $emails = array_column(hoaReadInvites($assn), 'email');
    check('revoking an invitation preserves another invitation issued while waiting for the lock',
        in_array('user17@example.com', $emails, true) && !in_array('user15@example.com', $emails, true));

    $revokedInvite = hoaCreateInvite($assn, 'user18@example.com');
    parse_str((string)parse_url($revokedInvite['path'], PHP_URL_QUERY), $revokedLink);
    as_user(18);
    $onLock = static function (string $id) use (&$onLock): void {
        $onLock = null;
        as_user(13);
        hoaRevokeInvite($id, 'user18@example.com');
        as_user(18);
    };
    check('acceptance cannot add a director if the invitation was revoked while waiting for the lock',
        fails(fn() => hoaAcceptInvite($assn, $revokedLink['t'], 'user18@example.com'))
        && !in_array(18, $members_of($assn), true));
    $onLock = null;

    as_user(13);
    $unsent = hoaCreateInvite($assn, 'user19@example.com');
    $replacement = hoaCreateInvite($assn, 'user19@example.com');
    hoaDiscardUndeliveredInvite($assn, $unsent['token_hash']);
    $hashes = array_column(hoaReadInvites($assn), 'token_hash');
    check('failed delivery cannot withdraw a replacement invitation for the same address',
        in_array($replacement['token_hash'], $hashes, true) && !in_array($unsent['token_hash'], $hashes, true));
    hoaDiscardUndeliveredInvite($assn, $replacement['token_hash']);
    check('failed delivery withdraws the invitation when it has not been replaced',
        !in_array('user19@example.com', array_column(hoaReadInvites($assn), 'email'), true));

    $invitePath = hoaAssociationDir($assn) . '/.invites.json';
    file_put_contents($invitePath, '{"incomplete":');
    $storageFailure = false;
    try {
        hoaCreateInvite($assn, 'user20@example.com');
    } catch (HoaInvitationStorageException $error) {
        $storageFailure = true;
    }
    check('an unreadable invitation list is not overwritten', $storageFailure && file_get_contents($invitePath) === '{"incomplete":');

    as_user(9, true);
    check('site admin manages without being able to invite', hoaAssociationRole($assn) === 'admin'
        && fails(fn() => hoaCreateInvite($assn, 'y@example.com')));

    $tableReady = false;
    as_user(12);
    check('fails closed before the migration', outcome('LEGACY0000000001') === 'denied');
} finally {
    exec('rm -rf ' . escapeshellarg($root));
}

echo $failures === 0 ? "All association access tests passed.\n" : "$failures association access test(s) failed.\n";
exit($failures === 0 ? 0 : 1);
