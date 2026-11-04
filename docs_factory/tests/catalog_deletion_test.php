<?php

// Only connection-local temporary tables and a randomly named sandbox are modified.
chdir(dirname(__DIR__, 2));
require 'vendor/autoload.php';
require 'docs_factory/config.php';
require 'hoa_kit_db.php';
require 'docs_factory/utilities/publication_catalog.php';

use HOAKit\Db;

set_exception_handler(static function (Throwable $e): void {
    fwrite(STDERR, get_class($e) . ': ' . $e->getMessage() . "\n");
    exit(1);
});
$passed = 0;
$check = static function (bool $ok, string $label) use (&$passed): void {
    if (!$ok) {
        throw new RuntimeException('FAIL ' . $label);
    }
    echo "PASS $label\n";
    $passed++;
};
$reject = static function (callable $action, string $label) use ($check): void {
    try {
        $action();
    } catch (InvalidArgumentException | RuntimeException $e) {
        $check(true, $label);
        return;
    }
    $check(false, $label);
};
$counts = [];
foreach (['publications', 'published'] as $table) {
    $counts[$table] = (int)Db::fetchOne("SELECT COUNT(*) n FROM $table")['n'];
    Db::execute("CREATE TEMPORARY TABLE {$table}_deletion_schema LIKE $table");
    Db::execute("CREATE TEMPORARY TABLE $table LIKE {$table}_deletion_schema");
    Db::execute("DROP TEMPORARY TABLE {$table}_deletion_schema");
}
$sandbox = sys_get_temp_dir() . '/catalog-deletion-test-' . bin2hex(random_bytes(12));
mkdir($sandbox, 0700);
$root = $sandbox . '/publications';
$package = $root . '/authors/1/templates/Shared';
mkdir($package, 0700, true);
file_put_contents($package . '/Guide.md', 'guide');
mkdir($package . '/images');
file_put_contents($package . '/images/art.svg', 'art');
file_put_contents($sandbox . '/author-source.md', 'source');
file_put_contents($sandbox . '/member-document.md', 'member copy');
$add = static function (int $author, string $folder, string $key): int {
    return upsertCatalogPublication($author, $folder, ['id' => $key, 'entry_file' => "$key.md"],
        ['title' => $key, 'subtitle' => '', 'description' => 'Test'], true)['pub_id'];
};
try {
    $first = $add(1, 'Shared', 'guide');
    $second = $add(1, 'Shared', 'companion');
    $other = $add(2, 'Shared', 'guide');
    foreach ([$first, $second] as $id) {
        Db::execute("INSERT INTO published (user_id, pub_id, pub_title, output_format) VALUES (1, ?, 'Historical title', 'pdf')", [$id]);
    }
    $preview = catalogDeletionPreview($first);
    $check(count($preview['entries']) === 2, 'preview includes all entries sharing the author package, not other authors');
    $reject(fn() => deleteCatalogPublication($first, 'invalid', $preview['confirmation'], $root), 'invalid scope rejected');
    $reject(fn() => deleteCatalogPublication($first, 'entry', 'stale', $root), 'invalid confirmation rejected');
    updateCatalogAdminSettings($second, false, null);
    $reject(fn() => deleteCatalogPublication($first, 'package', $preview['confirmation'], $root), 'changed package confirmation rejected');
    $check(is_file($package . '/Guide.md'), 'rejected deletion preserves package files');
    $preview = catalogDeletionPreview($first);
    $result = deleteCatalogPublication($first, 'entry', $preview['confirmation'], $root);
    $check($result['deleted_ids'] === [$first] && $result['warning'] === null, 'entry-only deletion removes exactly one row');
    $check(is_file($package . '/Guide.md') && Db::fetchOne('SELECT pub_id FROM publications WHERE pub_id = ?', [$second]) !== null, 'entry-only deletion preserves shared files and companion entry');
    $history = Db::fetchAll('SELECT pub_id, pub_title, output_format FROM published ORDER BY id');
    $check(count($history) === 2 && $history[0]['pub_id'] === null && $history[0]['pub_title'] === 'Historical title' && $history[0]['output_format'] === 'pdf', 'history retained with original details and removed catalog link');
    $restored = $add(1, 'Shared', 'guide');
    $check($restored !== $first, 'author resubmission restores a deleted entry with a new ID');
    symlink($sandbox . '/author-source.md', $package . '/external-source');
    $preview = catalogDeletionPreview($second);
    $result = deleteCatalogPublication($second, 'package', $preview['confirmation'], $root);
    $check($result['deleted_ids'] === [$second, $restored] && $result['warning'] === null, 'package deletion removes every shared catalog entry');
    $check(!file_exists($package), 'entire distributed directory and nested assets removed');
    $check(file_get_contents($sandbox . '/author-source.md') === 'source' && file_get_contents($sandbox . '/member-document.md') === 'member copy', 'author source, member documents, and symlink targets preserved');
    $check(Db::fetchOne('SELECT pub_id FROM publications WHERE pub_id = ?', [$other]) !== null, 'another author package remains registered');
    $check((int)Db::fetchOne('SELECT COUNT(*) n FROM published WHERE pub_id IS NULL')['n'] === 2, 'all publishing history survives package deletion');

    $missing = $add(1, 'Missing', 'missing');
    $preview = catalogDeletionPreview($missing);
    $result = deleteCatalogPublication($missing, 'package', $preview['confirmation'], $root);
    $check($result['deleted_ids'] === [$missing], 'missing package files do not prevent stale catalog cleanup');
    $unsafe = $add(1, '../escape', 'unsafe');
    $preview = catalogDeletionPreview($unsafe);
    $check(!$preview['package_allowed'], 'unsafe folder cannot offer package deletion');
    $reject(fn() => deleteCatalogPublication($unsafe, 'package', $preview['confirmation'], $root), 'unsafe folder deletion rejected on server');
    deleteCatalogPublication($unsafe, 'entry', $preview['confirmation'], $root);
    $check(Db::fetchOne('SELECT pub_id FROM publications WHERE pub_id = ?', [$unsafe]) === null, 'unsafe legacy identity can still be removed without touching files');
    $linked = $add(1, 'Linked', 'linked');
    symlink($sandbox, $root . '/authors/1/templates/Linked');
    $preview = catalogDeletionPreview($linked);
    $reject(fn() => deleteCatalogPublication($linked, 'package', $preview['confirmation'], $root), 'symlinked package root rejected');
    $check(Db::fetchOne('SELECT pub_id FROM publications WHERE pub_id = ?', [$linked]) !== null, 'path failure rolls back database changes');
    unlink($root . '/authors/1/templates/Linked');

    // Force a database error after staging the files to exercise filesystem rollback.
    mkdir($package, 0700);
    file_put_contents($package . '/Guide.md', 'rollback');
    $rollback = $add(1, 'Shared', 'rollback');
    $preview = catalogDeletionPreview($rollback);
    Db::execute('ALTER TABLE published CHANGE pub_id unavailable_pub_id INT NULL');
    $reject(fn() => deleteCatalogPublication($rollback, 'package', $preview['confirmation'], $root), 'database failure after staging reported');
    $check(file_get_contents($package . '/Guide.md') === 'rollback' && Db::fetchOne('SELECT pub_id FROM publications WHERE pub_id = ?', [$rollback]) !== null, 'database failure restores original package and catalog entry');
    $reject(fn() => catalogDeletionPreview(999999), 'missing entry rejected');
} finally {
    removeCatalogDeletionTree($sandbox);
    foreach (['publications', 'published'] as $table) {
        Db::execute("DROP TEMPORARY TABLE $table");
        $check((int)Db::fetchOne("SELECT COUNT(*) n FROM $table")['n'] === $counts[$table], "real $table table unchanged");
    }
}
echo "$passed passed\n";
