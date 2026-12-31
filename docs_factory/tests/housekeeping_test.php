<?php
/**
 * Daily housekeeping (docs_factory/utilities/housekeeping.php): removes only expired
 * generated files and abandoned test fixtures, preserving active runs.
 *
 *     php docs_factory/tests/housekeeping_test.php
 */

chdir(__DIR__ . '/../..');
require_once 'vendor/autoload.php';
require_once 'docs_factory/utilities/housekeeping.php';

$pass = 0;
$check = function (bool $ok, string $label) use (&$pass): void {
    if (!$ok) {
        throw new RuntimeException("FAIL $label");
    }
    $pass++;
    echo "PASS $label\n";
};

$sandbox = getcwd() . '/.housekeeping_' . bin2hex(random_bytes(4));
mkdir($sandbox, 0700);
ini_set('session.save_path', $sandbox);
$now = time();
$age = static fn(int $days): int => $now - $days * 86400 - 60;
$make = static function (string $path, int $mtime, string $content = 'x'): void {
    @mkdir(dirname($path), 0777, true);
    file_put_contents($path, $content);
    touch($path, $mtime);
};

try {
    $template = "$sandbox/authorfiles/1/templates/Directors_Handbook";
    // Expired output (61 days)
    $make("$template/Directors Handbook.pdf", $age(61), str_repeat('p', 2048));
    $make("$template/Directors Handbook 2.html", $age(61));
    $make("$template/Directors Handbook.docx", $age(61));
    $make("$template/Customized_Directors-Handbook_files/lib/a.js", $age(70));
    touch("$template/Customized_Directors-Handbook_files/lib", $age(70));
    touch("$template/Customized_Directors-Handbook_files", $age(70));
    // Recent output (10 days) and an asset folder with one recent file
    $make("$template/Directors Handbook.html", $age(10));
    $make("$template/Other_files/old.css", $age(90));
    $make("$template/Other_files/new.css", $age(5));
    // Template source of any age is never touched
    $make("$template/Directors Handbook.md", $age(400));
    $make("$template/_publications.json", $age(400));
    $make("$template/1_Directors_Handbook.zip", $age(400));
    $make("$template/images-md/cover.pdf", $age(400));
    $make("$template/examples/Directors Handbook.pdf", $age(400));
    // A link to something outside is neither followed nor removed
    $make("$sandbox/outside.pdf", $age(400));
    symlink("$sandbox/outside.pdf", "$template/linked.pdf");

    $kept = static fn(): array => array_values(array_diff(scandir($template), ['.', '..']));

    $none = housekeepingTestOutputs("$sandbox/authorfiles", 0, ['html', 'pdf', 'docx', 'tex'], $now);
    $check($none['items'] === 0 && count($kept()) === 12, 'zero days (developer machine) removes nothing');

    $result = housekeepingTestOutputs("$sandbox/authorfiles", 60, ['html', 'pdf', 'docx', 'tex'], $now);
    $check($result['items'] === 4 && $result['bytes'] >= 2048, 'expired outputs and asset folder removed, with bytes counted');
    $check($kept() === ['1_Directors_Handbook.zip', 'Directors Handbook.html', 'Directors Handbook.md', 'Other_files',
        '_publications.json', 'examples', 'images-md', 'linked.pdf'], 'recent output, source, examples, packages, and links kept');
    $check(is_file("$template/Other_files/old.css"), 'asset folder with a recent file kept whole');
    $check(is_file("$sandbox/outside.pdf"), 'link target untouched');
    $make("$template/Kept_html_support/script.js", $age(90));
    touch("$template/Kept_html_support", $age(90));
    file_put_contents("$template/Directors Handbook.html", '<script src="Kept_html_support/script.js"></script>');
    $check(housekeepingTestOutputs("$sandbox/authorfiles", 60, ['html', 'pdf', 'docx', 'tex'], $now)['items'] === 0
        && is_file("$template/Kept_html_support/script.js"),
        'stable support assets survive while retained HTML references them');

    // HTML download packages
    $temp = "$sandbox/userfiles/940437614505CPLAKE/documents/temp";
    $make("$temp/html_pkg_old/Handbook/index.html", $age(2));
    $make("$temp/html_pkg_old/Handbook.zip", $age(2));
    touch("$temp/html_pkg_old/Handbook", $age(2));
    touch("$temp/html_pkg_old", $age(2));
    $packages = housekeepingDownloadPackages("$sandbox/userfiles", 86400, $now);
    $check($packages['items'] === 1 && !is_dir($temp), 'expired download package and its empty temp folder removed');
    $make("$temp/html_pkg_new/Handbook.zip", $now - 600);
    $check(housekeepingDownloadPackages("$sandbox/userfiles", 86400, $now)['items'] === 0 && is_dir("$temp/html_pkg_new"),
        'download package within its age kept');
    foreach (['temp', 'temp_package'] as $folder) {
        $authorTemp = "$sandbox/authorfiles/1/templates/$folder";
        $make("$authorTemp/html_pkg_old/Guide.zip", $age(2));
        touch("$authorTemp/html_pkg_old", $age(2));
        $make("$authorTemp/html_pkg_new/Guide.zip", $now - 600);
    }
    $newTemp = "$sandbox/userfiles/940437614505CPLAKE/documents/temp_package";
    $make("$newTemp/html_pkg_old/Guide.zip", $age(2));
    touch("$newTemp/html_pkg_old", $age(2));
    $packages = housekeepingDownloadPackages("$sandbox/userfiles", 86400, $now, "$sandbox/authorfiles");
    $check($packages['items'] === 3 && !is_dir($newTemp)
        && is_file("$sandbox/authorfiles/1/templates/temp_package/html_pkg_new/Guide.zip"),
        'new and legacy download staging folders are cleaned in both workspaces, preserving recent packages');

    // Debug snapshots
    $make("$sandbox/userfiles/940437614505CPLAKE/documents/Directors_Handbook/Handbook_pre-optimized.md", $now - 3600);
    $make("$sandbox/userfiles/940437614505CPLAKE/documents/Directors_Handbook/Recent_pre-optimized.md", $now - 60);
    $snapshots = housekeepingDebugSnapshots(["$sandbox/userfiles", "$sandbox/authorfiles"], 1800, $now);
    $check($snapshots['items'] === 1
        && is_file("$sandbox/userfiles/940437614505CPLAKE/documents/Directors_Handbook/Recent_pre-optimized.md"),
        'only debug snapshots past their age removed');

    // Frozen folders must survive ordinary generated-output and debug retention too.
    $GLOBALS['housekeeping_retirement_folders'] = [$template];
    $make("$template/Frozen.pdf", $age(90));
    $make("$template/Frozen_pre-optimized.md", $now - 3600);
    $check(housekeepingTestOutputs("$sandbox/authorfiles", 60, ['pdf'], $now)['items'] === 0
        && housekeepingDebugSnapshots(["$sandbox/authorfiles"], 1800, $now)['items'] === 0
        && is_file("$template/Frozen.pdf") && is_file("$template/Frozen_pre-optimized.md"), 'ordinary housekeeping preserves frozen development files');
    unset($GLOBALS['housekeeping_retirement_folders']);

    $fixturesRoot = "$sandbox/project";
    mkdir($fixturesRoot);
    $expired = $now - 86401;
    foreach (['.catalog-freeze-aaaaaaaaaaaa', '.catalog-submit-bbbbbbbbbbbb', '.package-manifest-cccccccccccccccc'] as $name) {
        $make("$fixturesRoot/$name/fixture.txt", $expired);
        touch("$fixturesRoot/$name", $expired);
    }
    $stale = "$fixturesRoot/.catalog-submit-bbbbbbbbbbbb";
    $make("$stale/.test-active.lock", $expired, '');
    touch($stale, $expired);
    $recent = "$fixturesRoot/.catalog-freeze-dddddddddddd";
    $make("$recent/nested/recent.txt", $now - 60);
    touch("$recent/nested", $expired);
    touch($recent, $expired);
    $boundary = "$fixturesRoot/.catalog-submit-eeeeeeeeeeee";
    $make("$boundary/fixture.txt", $now - 86400);
    touch($boundary, $now - 86400);
    $active = "$fixturesRoot/.package-manifest-ffffffffffffffff";
    $make("$active/.test-active.lock", $expired, '');
    $activeLock = fopen("$active/.test-active.lock", 'r+');
    if (!$activeLock || !flock($activeLock, LOCK_EX)) {
        throw new RuntimeException('Cannot lock active fixture for housekeeping test.');
    }
    touch($active, $expired);
    $make("$fixturesRoot/.catalog-freeze-not-a-test/fixture.txt", $expired);
    $make("$fixturesRoot/nested/.catalog-freeze-111111111111/fixture.txt", $expired);
    $make("$fixturesRoot/.catalog-submit-222222222222", $expired);
    symlink($template, "$fixturesRoot/.catalog-freeze-333333333333");
    try {
        clearstatcache();
        $fixtures = housekeepingTestFixtures($fixturesRoot, $now);
        $check($fixtures['items'] === 3 && $fixtures['bytes'] === 3
            && !is_dir($stale), 'all three exact expired fixture patterns removed, including abandoned locks');
        $check(is_dir($recent) && is_dir($boundary), 'newest nested change and exact 24-hour boundary protect fixtures');
        $check(is_dir($active), 'locked active fixture survives even when older than 24 hours');
        $check(is_file("$template/Directors Handbook.md")
            && is_link("$fixturesRoot/.catalog-freeze-333333333333"),
            'fixture links never remove or traverse external targets');
        $check(is_dir("$fixturesRoot/.catalog-freeze-not-a-test")
            && is_dir("$fixturesRoot/nested/.catalog-freeze-111111111111")
            && is_file("$fixturesRoot/.catalog-submit-222222222222"),
            'unmatched names, nested fixtures and matching regular files preserved');
    } finally {
        fclose($activeLock);
    }
    $check(housekeepingTestFixtures($fixturesRoot, $now)['items'] === 1 && !is_dir($active),
        'released expired test lock permits later cleanup');
    $linkRoot = "$sandbox/link-project";
    $linkedFixture = "$linkRoot/.catalog-submit-555555555555";
    mkdir($linkedFixture, 0700, true);
    symlink($template, "$linkedFixture/outside");
    $check(housekeepingTestFixtures($linkRoot, $now + 2 * 86400)['items'] === 1
        && is_file("$template/Directors Handbook.md"),
        'expired fixture containing a directory link is removed without touching its target');
    $invalidLock = "$fixturesRoot/.catalog-freeze-444444444444";
    mkdir("$invalidLock/.test-active.lock", 0700, true);
    touch("$invalidLock/.test-active.lock", $expired);
    touch($invalidLock, $expired);
    try {
        housekeepingTestFixtures($fixturesRoot, $now);
        throw new RuntimeException('Invalid fixture lock was silently ignored.');
    } catch (RuntimeException $error) {
        $check(str_contains($error->getMessage(), 'Cannot open test fixture lock') && is_dir($invalidLock),
            'invalid lock fails explicitly without deleting the fixture');
    }
    require_once 'docs_factory/utilities/association_access.php';
    $guestRoot = "$sandbox/guestfiles";
    $guestMembers = ['GUESTMEMBER00001' => [['uid' => 4, 'role' => 'owner']]];
    $guestTableReady = true;
    hoaUseAssociationStore(['root' => $guestRoot, 'ready' => function () use (&$guestTableReady): bool { return $guestTableReady; },
        'lock' => function (string $id, callable $action) use (&$guestMembers, $guestRoot, $now): mixed {
            if ($id === 'GUESTCLAIM00001') {
                $guestMembers[$id] = [['uid' => 5, 'role' => 'owner']];
            } elseif ($id === 'GUESTSAVED00001') {
                touch("$guestRoot/$id/Profile_$id.json", $now);
            }
            return $action();
        },
        'members' => function (string $id) use (&$guestMembers): array {
            return array_map(fn(array $member): array => $member + ['assn_id' => $id], $guestMembers[$id] ?? []);
        }]);
    $guestFolder = static function (string $id, int $daysOld, bool $guestKey = true) use ($guestRoot, $make, $age): string {
        $dir = "$guestRoot/$id";
        $make("$dir/Profile_$id.json", $age($daysOld), '{}');
        if ($guestKey) $make("$dir/.access.json", $age($daysOld), '{"guest_key_hashes":["abc"]}');
        touch($dir, $age($daysOld));
        return $dir;
    };
    $staleGuest = $guestFolder('GUESTSTALE000001', 100);
    $recentGuest = $guestFolder('GUESTRECENT00001', 30);
    $claimed = $guestFolder('GUESTMEMBER00001', 100);
    $justClaimed = $guestFolder('GUESTCLAIM00001', 100);
    $justSaved = $guestFolder('GUESTSAVED00001', 100);
    $legacy = $guestFolder('LEGACYPROFILE001', 400, false);
    $check(housekeepingGuestAssociations(0, $now)['items'] === 0 && is_dir($staleGuest),
        'guest cleanup does nothing when guest_profile_days is 0');
    $guestTableReady = false;
    try {
        housekeepingGuestAssociations(90, $now);
        $check(false, 'guest cleanup refuses to run without the members table');
    } catch (HoaAssociationAccessDenied) {
        $check(is_dir($staleGuest), 'guest cleanup refuses to run without the members table');
    }
    $guestTableReady = true;
    $guests = housekeepingGuestAssociations(90, $now);
    $check($guests['items'] === 1 && !is_dir($staleGuest) && is_dir($recentGuest) && is_dir($claimed)
        && is_dir($justClaimed) && is_dir($justSaved) && is_dir($legacy),
        'only unclaimed guest associations unused past the limit are removed');

    require 'docs_factory/config.php';

    $check(($publish_config['cleanup_config']['guest_profile_days'] ?? null) === (APP_ENV === 'production' ? 90 : 0),
        'guest profiles are kept 90 days in production and indefinitely elsewhere');
    $check(($publish_config['cleanup_config']['test_output_days'] ?? null) === (APP_ENV === 'production' ? 60 : 0),
        'limit is 60 days in production and 0 elsewhere');
} finally {
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    housekeepingRemove($sandbox);
}

$sleeps = [];
$attempts = 0;
$check(housekeepingWaitForDatabase(function () use (&$attempts) { return ++$attempts === 3; }, 600, 10,
    function (int $s) use (&$sleeps) { $sleeps[] = $s; }) && $sleeps === [10, 10],
    'housekeeping waits for a database that is still starting');
$sleeps = [];
$check(!housekeepingWaitForDatabase(fn() => false, 30, 10, function (int $s) use (&$sleeps) { $sleeps[] = $s; })
    && array_sum($sleeps) === 30, 'housekeeping gives up once the database wait times out');

$driver = new mysqli_driver();
$originalMode = $driver->report_mode;
mysqli_report(MYSQLI_REPORT_OFF);
$originalHost = getenv('DB_HOST');
putenv('DB_HOST=127.0.0.1:1');
try {
    $unreachable = housekeepingDatabaseReachable();
} finally {
    putenv($originalHost === false ? 'DB_HOST' : 'DB_HOST=' . $originalHost);
}
$check(!$unreachable && $driver->report_mode === MYSQLI_REPORT_OFF,
    'the database probe restores the earlier mysqli error mode');
mysqli_report($originalMode);

echo "$pass passed\n";
