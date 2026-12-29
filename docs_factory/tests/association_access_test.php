<?php
declare(strict_types=1);

// Run: php docs_factory/tests/association_access_test.php
require_once __DIR__ . '/../utilities/association_access.php';

$root = sys_get_temp_dir() . '/hoa_assn_access_test_' . bin2hex(random_bytes(4));
mkdir($root, 0775, true);
$members = [];
$tableReady = true;
hoaUseAssociationStore([
    'root' => $root,
    'ready' => function () use (&$tableReady): bool { return $tableReady; },
    'members' => function (string $id) use (&$members): array { return $members[$id] ?? []; },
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
function outcome(string $id, bool $establish = false): string
{
    try {
        return hoaAuthorizeAssociation($id, $establish);
    } catch (HoaAssociationAccessDenied $denied) {
        return 'denied';
    }
}
function save_profile(string $id): void
{
    file_put_contents(hoaAssociationDir($id) . "/Profile_$id.json", '{}');
}
$members_of = function (string $id) use (&$members): array { return array_keys($members[$id] ?? []); };

try {
    check('rejects traversal IDs', outcome('../etc') === 'denied' && !hoaValidAssociationID('a/b') && !hoaValidAssociationID(''));

    // Guest creates an association; only the same browser key may use it.
    as_guest(null);
    check('unsaved ID is open (nothing to protect)', outcome('GUESTA0000000001') === 'new');
    check('guest save establishes', outcome('GUESTA0000000001', true) === 'guest');
    $key = $_COOKIE[HOA_GUEST_KEY_COOKIE];
    save_profile('GUESTA0000000001');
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
    check('guest key holder who signs in claims it', outcome('GUESTA0000000001') === 'claimed'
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
    check('signed-in save makes owner', outcome('USERB00000000001', true) === 'member' && $members_of('USERB00000000001') === [11]);

    // Profiles saved before access control existed.
    mkdir("$root/LEGACY0000000001", 0775, true);
    save_profile('LEGACY0000000001');
    as_guest(null);
    check('legacy profile asks guests to sign in', outcome('LEGACY0000000001') === 'denied');
    as_user(9, true);
    check('admin does not claim legacy profile', outcome('LEGACY0000000001') === 'admin' && $members_of('LEGACY0000000001') === []);
    as_user(12);
    check('first signed-in user claims legacy profile', outcome('LEGACY0000000001') === 'claimed' && $members_of('LEGACY0000000001') === [12]);
    as_user(13);
    check('later users are denied', outcome('LEGACY0000000001') === 'denied');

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

    // Directors and invitations (user 12 owns LEGACY0000000001).
    function fails(callable $action): bool
    {
        try { $action(); return false; } catch (HoaAssociationAccessDenied | InvalidArgumentException) { return true; }
    }
    $assn = 'LEGACY0000000001';
    as_user(12);
    $mine = hoaMyAssociations();
    check('my associations lists owned profiles', count($mine) === 1 && $mine[0]['assn_id'] === $assn && $mine[0]['role'] === 'owner');
    check('invite rejects a bad e-mail address', fails(fn() => hoaCreateInvite($assn, 'not-an-email')));
    parse_str((string)parse_url(hoaCreateInvite($assn, 'User13@Example.com'), PHP_URL_QUERY), $link);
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
    hoaRemoveDirector($assn, 12);
    check('owner can leave once another owner exists', $members_of($assn) === [13] && hoaAssociationRole($assn) === null);
    as_user(13);
    hoaCreateInvite($assn, 'user15@example.com');
    hoaRevokeInvite($assn, 'USER15@example.com');
    check('invitations can be cancelled', hoaReadInvites($assn) === []);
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
