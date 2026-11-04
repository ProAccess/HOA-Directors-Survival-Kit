<?php
// Only connection-local TEMPORARY tables and a project-local random sandbox.
chdir(dirname(__DIR__, 2));
$sandbox = getcwd() . '/.catalog-retirement-test-' . bin2hex(random_bytes(8));
mkdir($sandbox . '/sessions', 0700, true);
ini_set('session.save_path', $sandbox . '/sessions');
require 'vendor/autoload.php';
require 'docs_factory/config.php';
require 'hoa_kit_db.php';
require 'docs_factory/utilities/publication_retirement.php';
require 'docs_factory/utilities/catalog_submission.php';
require 'docs_factory/utilities/housekeeping.php';

use HOAKit\Db;

set_exception_handler(static function (Throwable $e): void {
    fwrite(STDERR, get_class($e) . ': ' . $e->getMessage() . "\n");
    exit(1);
});
$passed = 0;
$check = static function (bool $ok, string $label) use (&$passed): void {
    if (!$ok) throw new RuntimeException('FAIL ' . $label);
    echo "PASS $label\n";
    $passed++;
};
$reject = static function (callable $action, string $label) use ($check): void {
    try { $action(); } catch (Throwable $e) { $check(true, $label); return; }
    $check(false, $label);
};
$counts = [];
foreach (['publications', 'published', 'users'] as $table) {
    $counts[$table] = (int)Db::fetchOne("SELECT COUNT(*) n FROM $table")['n'];
    Db::execute("CREATE TEMPORARY TABLE {$table}_retire_schema LIKE $table");
    Db::execute("CREATE TEMPORARY TABLE $table LIKE {$table}_retire_schema");
    Db::execute("DROP TEMPORARY TABLE {$table}_retire_schema");
}
$ddl = file_get_contents('migrations/0006_publication_retirements.sql');
Db::execute(str_replace('CREATE TABLE', 'CREATE TEMPORARY TABLE', $ddl));
$root = "$sandbox/web/publications";
$authorRoot = "$sandbox/web/authorfiles";
$private = "$sandbox/private";
mkdir($private, 0700, true);
mkdir($root, 0700, true);
mkdir($authorRoot, 0700, true);
$private = catalogRetirementPrivateRoot($private, ["$sandbox/web"]);
$now = 1800000000;
$add = static function (string $folder, string $key, int $author = 1): int {
    return upsertCatalogPublication($author, $folder, ['id' => $key, 'entry_file' => "$key.md"],
        ['title' => $key, 'subtitle' => '', 'description' => 'Test'], true)['pub_id'];
};
$seed = static function (string $folder) use ($root, $authorRoot, $add): int {
    foreach (["$root/authors/1/templates/$folder", "$authorRoot/1/templates/$folder"] as $path) {
        mkdir("$path/images", 0700, true);
        file_put_contents("$path/Guide.md", 'source');
        file_put_contents("$path/.hidden", 'hidden source');
        file_put_contents("$path/images/art.svg", 'art');
        mkdir("$path/empty");
    }
    return $add($folder, 'guide');
};
$start = static function (int $pub, string $operation = 'delete') {
    return beginCatalogRetirement($pub, $operation, catalogDeletionPreview($pub)['confirmation'], 99);
};
$email = '';
$mailer = static function ($to, $subject, $body) use (&$email): bool { $email = $body; return true; };
$notify = static function (int $id, ?callable $send = null) use ($authorRoot, $private, $now, $mailer): void {
    notifyCatalogRetirement($id, $authorRoot, $private, 'https://example.invalid', $send ?? $mailer, $now);
};
$tokenFromMail = static function () use (&$email): string {
    preg_match('/token=([a-f0-9]{64})/', $email, $match);
    return $match[1] ?? '';
};
try {
    Db::execute("INSERT INTO users (uid, login_email, pw_hash, user_type) VALUES (1, 'author@example.invalid', 'not-a-real-password', 1)");
    file_put_contents("$sandbox/member-document.md", 'member copy');
    $first = $seed('Shared');
    $second = $add('Shared', 'companion');
    $other = $add('Shared', 'other', 2);
    Db::execute("INSERT INTO published (user_id, pub_id, pub_title, output_format) VALUES (1, ?, 'Historical title', 'pdf')", [$first]);
    $preview = catalogDeletionPreview($first);
    $check(count($preview['entries']) === 2, 'preview warns about every entry sharing folder, not other authors');
    $reject(fn() => beginCatalogRetirement($first, 'entry', $preview['confirmation'], 99), 'old single-entry destructive scope rejected');
    $reject(fn() => beginCatalogRetirement($first, 'delete', 'stale', 99), 'stale confirmation rejected');
    updateCatalogAdminSettings($second, false, 5);
    $reject(fn() => beginCatalogRetirement($first, 'delete', $preview['confirmation'], 99), 'changed shared entries invalidate preview');
    $job = $start($first);
    $check((int)Db::fetchOne('SELECT SUM(pub_enable) n FROM publications WHERE pub_author_ID = 1')['n'] === 0, 'all related rows hidden immediately');
    $reject(fn() => $add('Shared', 'new'), 'catalog resubmission frozen');
    $reject(fn() => submitTemplateToCatalog(1, 'Shared', $authorRoot, $root), 'shared CLI/web submission rejects pending folder before files change');
    $reject(fn() => updateCatalogAdminSettings($first, true, null), 'admin cannot bypass pending visibility freeze');
    $reject(fn() => assertCatalogPathWritable("$authorRoot/1/templates/Shared/new.md", $authorRoot), 'new files in pending folder frozen');
    $reject(fn() => assertCatalogPathWritable("$authorRoot/1/templates", $authorRoot), 'moving or deleting ancestor frozen');
    $reject(fn() => assertCatalogPathWritable("$authorRoot/1/templates/Else/../Shared/new.md", $authorRoot), 'normalized paths cannot bypass freeze');
    symlink("$authorRoot/1/templates/Shared", "$authorRoot/1/templates/Alias");
    $reject(fn() => assertCatalogPathWritable("$authorRoot/1/templates/Alias/new.md", $authorRoot), 'symlink alias cannot bypass freeze');
    unlink("$authorRoot/1/templates/Alias");
    assertCatalogPathWritable("$authorRoot/1/templates/Other/new.md", $authorRoot);
    $check(true, 'unrelated template remains writable');
    $GLOBALS['housekeeping_author_root'] = $authorRoot;
    file_put_contents("$authorRoot/1/templates/Shared/old.pdf", 'generated output');
    touch("$authorRoot/1/templates/Shared/old.pdf", $now - 90 * 86400);
    $check(housekeepingTestOutputs($authorRoot, 60, ['pdf'], $now)['items'] === 0, 'live housekeeping rechecks retirement under writer lock, without relying on a stale snapshot');
    unset($GLOBALS['housekeeping_author_root']);
    $reject(fn() => $notify($job, static fn() => false), 'mail failure reported visibly');
    $row = activeCatalogRetirement(1, 'Shared');
    $check($row['status'] === 'notification_failed' && $row['notified_at'] === null && $row['cleanup_after'] === null && $row['token_hash'] === null, 'mail failure never starts countdown or exposes token');
    $reject(fn() => cleanupCatalogRetirement($job, $authorRoot, $root, $private, $now + 100 * 86400), 'failed notification never authorizes scheduled deletion');
    $notify($job);
    $token = $tokenFromMail();
    $row = activeCatalogRetirement(1, 'Shared');
    $check(strlen($token) === 64 && $row['token_hash'] === hash('sha256', $token) && $row['token_hash'] !== $token, 'cryptorandom download token stored only as SHA-256');
    $check((int)$row['download_until'] === $now + 60 * 86400 && (int)$row['cleanup_after'] === $now + 62 * 86400, 'exact 60-day and 62-day deadlines persist after accepted mail');
    $check(str_contains($email, gmdate('Y-m-d H:i:s', $now + 60 * 86400)) && str_contains($email, gmdate('Y-m-d H:i:s', $now + 62 * 86400)), 'warning mail includes exact UTC dates');
    $check(str_contains($email, '#token=') && !str_contains($email, '?token=') && !str_contains($email, $private), 'warning link keeps secret out of access-log URL and exposes no private archive path');
    $archive = retirementDownloadArchive($token, $private, $now + 59 * 86400);
    $zip = new ZipArchive();
    $zip->open($archive['path']);
    $check($zip->getFromName('Shared/.hidden') === 'hidden source' && $zip->getFromName('Shared/images/art.svg') === 'art' && $zip->locateName('Shared/empty/') !== false, 'verified archive includes hidden files, nested assets and empty directories');
    $zip->close();
    $check((fileperms($archive['path']) & 0777) === 0600 && (fileperms($private) & 0777) === 0700, 'archive and private directory have restrictive permissions');
    $check(is_file("$authorRoot/1/templates/Shared/Guide.md") && is_file("$root/authors/1/templates/Shared/Guide.md"), 'pending lifecycle retains both source and distributed files');
    $reject(fn() => retirementDownloadArchive($token, $private, $now + 60 * 86400), 'download expires exactly at day 60');
    $reject(fn() => retirementDownloadArchive(str_repeat('a', 64), $private, $now), 'unknown token rejected');
    $reject(fn() => cleanupCatalogRetirement($job, $authorRoot, $root, $private, $now + 62 * 86400 - 1), 'cleanup cannot start early');
    cancelCatalogRetirement($job, 98);
    $check(activeCatalogRetirement(1, 'Shared') === null, 'cancellation releases freeze');
    $reject(fn() => retirementDownloadArchive($token, $private, $now), 'cancellation revokes archive link');
    $check((int)Db::fetchOne('SELECT pub_enable FROM publications WHERE pub_id = ?', [$first])['pub_enable'] === 1
        && (int)Db::fetchOne('SELECT pub_enable FROM publications WHERE pub_id = ?', [$second])['pub_enable'] === 0
        && (int)Db::fetchOne('SELECT pub_pin_order FROM publications WHERE pub_id = ?', [$second])['pub_pin_order'] === 5, 'cancellation restores mixed visibility and pin settings');
    housekeepingCatalogRetirements($authorRoot, $root, $private, $now);
    $check(!is_file($archive['path']), 'canceled archive purged by existing housekeeping');

    $job = $start($first, 'unpublish');
    symlink("$sandbox/member-document.md", "$root/authors/1/templates/Shared/external");
    cleanupCatalogRetirement($job, $authorRoot, $root, $private, $now);
    $check(!is_dir("$root/authors/1/templates/Shared") && is_file("$authorRoot/1/templates/Shared/Guide.md"), 'unpublish removes distributed package but preserves author development folder');
    $check(count(findCatalogPublicationsForTemplate(1, 'Shared')) === 0 && Db::fetchOne('SELECT pub_id FROM publications WHERE pub_id = ?', [$other]) !== null, 'unpublish removes all related catalog rows only');
    $history = Db::fetchOne('SELECT pub_id, pub_title, output_format FROM published');
    $check($history['pub_id'] === null && $history['pub_title'] === 'Historical title' && $history['output_format'] === 'pdf'
        && file_get_contents("$sandbox/member-document.md") === 'member copy', 'publishing history and member documents survive; symlink target untouched');
    $restored = $add('Shared', 'guide');
    $check($restored !== $first, 'unpublished folder can be resubmitted with new catalog ID');

    $first = $seed('Permanent');
    $add('Permanent', 'companion');
    Db::execute("INSERT INTO published (user_id, pub_id, pub_title, output_format) VALUES (1, ?, 'Permanent history', 'docx')", [$first]);
    $job = $start($first);
    $notify($job);
    $token = $tokenFromMail();
    $archive = retirementDownloadArchive($token, $private, $now);
    file_put_contents($archive['path'], 'corrupt');
    $reject(fn() => retirementDownloadArchive($token, $private, $now), 'corrupt download ZIP rejected');
    // Missing archive must not prevent due cleanup; the deadline, not ZIP availability, governs deletion.
    $result = housekeepingCatalogRetirements($authorRoot, $root, $private, $now + 62 * 86400);
    $check($result['completed'] === 1 && $result['failed'] === 0, 'existing housekeeping executes due lifecycle');
    $check(!file_exists("$authorRoot/1/templates/Permanent") && !file_exists("$root/authors/1/templates/Permanent") && !file_exists($archive['path']), 'day 62 removes exact author folder, distributed package, and private archive');
    $check(count(findCatalogPublicationsForTemplate(1, 'Permanent')) === 0
        && (int)Db::fetchOne('SELECT COUNT(*) n FROM published WHERE pub_id IS NULL')['n'] === 2, 'permanent cleanup clears all shared rows while preserving both publishing histories');
    $reject(fn() => cancelCatalogRetirement($job, 99), 'cannot cancel completed destructive cleanup');
    $check(Db::fetchOne('SELECT status FROM publication_retirements WHERE id = ?', [$job])['status'] === 'completed', 'completed retirement retained for audit');

    $first = $seed('UnsafeSource');
    symlink("$sandbox/member-document.md", "$authorRoot/1/templates/UnsafeSource/link");
    $job = $start($first);
    $reject(fn() => $notify($job), 'archive rejects source symlinks rather than copying outside folder');
    $check(activeCatalogRetirement(1, 'UnsafeSource')['cleanup_after'] === null, 'archive failure never starts countdown');
    $check(!file_exists("$private/retirement-$job.zip"), 'failed archive leaves no incomplete ZIP behind');
    cancelCatalogRetirement($job, 99);
    $reject(fn() => catalogRetirementPrivateRoot("$sandbox/web", ["$sandbox/web"]), 'private archives cannot reside under web root');
    symlink("$sandbox", "$root/authors/1/templates/Linked");
    $reject(fn() => catalogRetirementFolder($root, 1, 'Linked', true), 'destructive cleanup rejects symlinked package root');
    unlink("$root/authors/1/templates/Linked");

    $first = $seed('Retry');
    $job = $start($first, 'unpublish');
    Db::execute('ALTER TABLE published CHANGE pub_id unavailable_pub_id INT NULL');
    $reject(fn() => cleanupCatalogRetirement($job, $authorRoot, $root, $private, $now), 'database failure after filesystem cleanup reported');
    $row = activeCatalogRetirement(1, 'Retry');
    $check($row['status'] === 'cleanup_failed' && $row['cleanup_started_at'] !== null && (int)$row['attempts'] === 1 && $row['last_error'] !== null, 'partial cleanup remains durable, hidden, frozen and retryable');
    Db::execute('ALTER TABLE published CHANGE unavailable_pub_id pub_id INT NULL');
    cleanupCatalogRetirement($job, $authorRoot, $root, $private, $now);
    $check(activeCatalogRetirement(1, 'Retry') === null && is_file("$authorRoot/1/templates/Retry/Guide.md"), 'idempotent retry completes without harming author files');
    $first = $seed('PermanentRetry');
    $job = $start($first);
    $notify($job);
    $package = "$root/authors/1/templates/PermanentRetry";
    rename($package, "$package-kept");
    symlink($sandbox, $package);
    $reject(fn() => cleanupCatalogRetirement($job, $authorRoot, $root, $private, $now + 62 * 86400), 'due cleanup refuses unexpected symlinked root');
    $reject(fn() => cancelCatalogRetirement($job, 99), 'cancellation refused once irreversible cleanup boundary was recorded');
    $check(is_file("$authorRoot/1/templates/PermanentRetry/Guide.md") && file_get_contents("$sandbox/member-document.md") === 'member copy', 'failed path validation leaves source and unrelated targets intact');
    unlink($package);
    rename("$package-kept", $package);
    $result = housekeepingCatalogRetirements($authorRoot, $root, $private, $now + 62 * 86400);
    $check($result['completed'] === 1 && $result['failed'] === 0 && activeCatalogRetirement(1, 'PermanentRetry') === null, 'housekeeping retries failed permanent cleanup to completion');
} finally {
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    removeCatalogDeletionTree($sandbox);
    Db::execute('DROP TEMPORARY TABLE publication_retirements');
    foreach (['publications', 'published', 'users'] as $table) {
        Db::execute("DROP TEMPORARY TABLE $table");
        $check((int)Db::fetchOne("SELECT COUNT(*) n FROM $table")['n'] === $counts[$table], "real $table unchanged");
    }
}
echo "$passed passed\n";
