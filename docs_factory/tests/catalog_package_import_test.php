<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__, 2) . '/hoa_kit_db.php';
require_once dirname(__DIR__) . '/utilities/catalog_deployment.php';

use HOAKit\Db;
use HOAKit\CatalogPackageImport;

set_exception_handler(static function (Throwable $error): void {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
});
$root = sys_get_temp_dir() . '/hoakit-import-' . bin2hex(random_bytes(12));
mkdir($root, 0700);
mkdir($root . '/publications', 0700);
mkdir($root . '/private', 0700);
$author = 99;
$checks = 0;
function importCheck(bool $condition, string $message): void
{
    global $checks;
    if (!$condition) throw new RuntimeException($message);
    $checks++;
}
function importReject(callable $call, string $message): void
{
    try {
        $call();
    } catch (RuntimeException $error) {
        importCheck(str_contains($error->getMessage(), $message), "Expected {$message}; got: " . $error->getMessage());
        return;
    }
    throw new RuntimeException('Expected rejection: ' . $message);
}
function importZip(string $path, array $files): void
{
    $zip = new ZipArchive();
    importCheck($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true, 'Cannot make ZIP fixture.');
    foreach ($files as $name => $contents) $zip->addFromString($name, $contents);
    importCheck($zip->close(), 'Cannot finish ZIP fixture.');
}
$savedEnv = [];
foreach (['CATALOG_IMPORT_TOKEN', 'CATALOG_IMPORT_AUTHOR_ID', 'CATALOG_REMOTE_URL', 'CATALOG_REMOTE_TOKEN', 'CATALOG_IMPORT_TOKEN_FILE', 'CATALOG_REMOTE_TOKEN_FILE'] as $key) $savedEnv[$key] = getenv($key);
putenv('CATALOG_IMPORT_TOKEN_FILE');
putenv('CATALOG_REMOTE_TOKEN_FILE');
$tables = ['publications', 'users', 'user_info'];
try {
    foreach ($tables as $table) {
        Db::execute("CREATE TEMPORARY TABLE {$table}_import_schema LIKE $table");
        Db::execute("CREATE TEMPORARY TABLE $table LIKE {$table}_import_schema");
        Db::execute("DROP TEMPORARY TABLE {$table}_import_schema");
    }
    // Keep oversized-title failure fixtures independent of production column widths.
    Db::execute('ALTER TABLE publications MODIFY COLUMN pub_title VARCHAR(255) NULL');
    Db::execute(str_replace('CREATE TABLE', 'CREATE TEMPORARY TABLE', file_get_contents(dirname(__DIR__, 2) . '/migrations/0006_publication_retirements.sql')));
    Db::execute('SET SESSION sql_mode = ?', ['STRICT_ALL_TABLES']);
    Db::execute('INSERT INTO users (uid, login_email, pw_hash, user_type, is_suspended) VALUES (?, ?, ?, ?, 0)',
        [$author, 'fixture@example.invalid', 'not-a-password', USER_TYPE_ADMIN]);
    Db::execute('INSERT INTO user_info (uid, state, enable_author_mode, enable_publishing, enable_legal_maint, enable_system_legal_maint) VALUES (?, ?, 1, 1, 0, 0)', [$author, 'CA']);
    $token = bin2hex(random_bytes(32));
    putenv('CATALOG_IMPORT_TOKEN=' . $token);
    putenv('CATALOG_IMPORT_AUTHOR_ID=' . $author);
    importCheck(requireCatalogImportAuthor('Bearer ' . $token) === $author, 'Deployment credential must bind the configured author.');
    file_put_contents($root . '/private/token', $token . "\n");
    chmod($root . '/private/token', 0600);
    putenv('CATALOG_IMPORT_TOKEN=');
    putenv('CATALOG_IMPORT_TOKEN_FILE=' . $root . '/private/token');
    importCheck(requireCatalogImportAuthor('Bearer ' . $token) === $author, 'Private credential file must support the same authenticated author binding.');
    $docRoot = $_SERVER['DOCUMENT_ROOT'] ?? null;
    $_SERVER['DOCUMENT_ROOT'] = $root;
    importReject(fn() => requireCatalogImportAuthor('Bearer ' . $token), 'outside the application and web roots');
    if ($docRoot === null) unset($_SERVER['DOCUMENT_ROOT']); else $_SERVER['DOCUMENT_ROOT'] = $docRoot;
    putenv('CATALOG_IMPORT_TOKEN=' . $token);
    putenv('CATALOG_IMPORT_TOKEN_FILE');
    importReject(fn() => requireCatalogImportAuthor('Bearer wrong'), 'credential is invalid');
    Db::execute('UPDATE users SET is_suspended = 1 WHERE uid = ?', [$author]);
    importReject(fn() => requireCatalogImportAuthor('Bearer ' . $token), 'active administrator');
    Db::execute('UPDATE users SET is_suspended = 0, user_type = ? WHERE uid = ?', [USER_TYPE_USER, $author]);
    importReject(fn() => requireCatalogImportAuthor('Bearer ' . $token), 'active administrator');
    Db::execute('UPDATE users SET user_type = ? WHERE uid = ?', [USER_TYPE_ADMIN, $author]);
    Db::execute('UPDATE user_info SET enable_publishing = 0 WHERE uid = ?', [$author]);
    importReject(fn() => requireCatalogImportAuthor('Bearer ' . $token), 'publishing permission');
    Db::execute('UPDATE user_info SET enable_publishing = 1 WHERE uid = ?', [$author]);
    foreach (['http://example.invalid', 'https://user:pass@example.invalid', 'https://example.invalid/path', 'https://example.invalid?token=x'] as $bad) {
        putenv('CATALOG_REMOTE_URL=' . $bad);
        importReject(fn() => catalogRemoteConfiguration(), 'HTTPS origin');
    }
    putenv('CATALOG_REMOTE_URL=https://example.invalid');
    putenv('CATALOG_REMOTE_TOKEN=');
    importCheck(!catalogRemoteConfiguration()['available'], 'Missing credential must disable live publishing.');
    putenv('CATALOG_REMOTE_URL');
    importCheck(catalogRemoteConfiguration()['origin'] === 'https://hoakit.org', 'Default receiving hostname must match the deployed TLS certificate.');

    $manifest = json_encode([
        'template_id' => 'deploy', 'template_label' => 'Deploy', 'primary_publication' => 'guide',
        'publications' => [['id' => 'guide', 'label' => 'Guide', 'entry_file' => 'Guide.md', 'yaml_file' => 'Guide_YAML.yaml']],
    ], JSON_THROW_ON_ERROR);
    $files = [
        '_publications.json' => $manifest, 'Guide.md' => '# Version one',
        'Guide_YAML.yaml' => "title: Guide\ndescription: Useful governance guidance.\ncustomized: false\navailable_formats: [pdf]\n",
        'examples/Guide.pdf' => '%PDF-1.4 fixture',
    ];
    $zipPath = $root . '/package.zip';
    importZip($zipPath, $files);
    $import = new CatalogPackageImport($root . '/private', $author, $root . '/publications');
    $ready = $import->stage($zipPath, 'Deploy');
    $dir = $root . '/private/catalog-import/' . $author . '/' . $ready['releaseId'];
    $destination = $root . '/publications/authors/' . $author . '/templates/Deploy';
    importCheck($ready['status'] === 'ready' && $ready['authorId'] === $author, 'Stage must return a bound release review.');
    importCheck($ready['publications'][0]['enabled'] === true, 'New publications must default to visible in review.');
    importCheck(!file_exists($destination) && !Db::fetchAll('SELECT pub_id FROM publications'), 'Staging must not publish files or rows.');
    importCheck(!file_exists($dir . '/upload.zip') && is_file($dir . '/package/_publications.json'), 'ZIP must be deleted after verified extraction.');
    importCheck((fileperms($dir) & 0777) === 0700 && (fileperms($dir . '/release.json') & 0777) === 0600, 'Private release permissions must be restrictive.');
    importReject(fn() => $import->publish($ready['releaseId'], 'wrong'), 'confirmation does not match');
    $completed = $import->publish($ready['releaseId'], $ready['confirmation']);
    importCheck($completed['status'] === 'completed' && $completed['result']['published'], 'Confirmed release must publish.');
    $id = (int)Db::fetchOne('SELECT pub_id FROM publications')['pub_id'];
    importCheck(file_get_contents($destination . '/Guide.md') === '# Version one', 'Published package contents must match the ZIP.');
    importCheck(!is_dir($dir . '/package'), 'Unneeded staged package must be removed after publication.');
    importCheck($import->publish($ready['releaseId'], $ready['confirmation']) === $completed, 'Repeated confirmation must return the same receipt without republishing.');
    importCheck(count(Db::fetchAll('SELECT pub_id FROM publications')) === 1, 'Retry must not duplicate catalog rows.');

    $files['Guide.md'] = '# Version two';
    importZip($zipPath, $files);
    $stale = $import->stage($zipPath, 'Deploy');
    Db::execute('UPDATE publications SET pub_enable = 0, pub_author_withdrawn = 1 WHERE pub_id = ?', [$id]);
    importReject(fn() => $import->publish($stale['releaseId'], $stale['confirmation']), 'catalog changed after review');
    importCheck(file_get_contents($destination . '/Guide.md') === '# Version one', 'Stale review must leave live files untouched.');
    $replacement = $import->stage($zipPath, 'Deploy');
    importCheck($replacement['publications'][0]['enabled'] === false, 'Review must reflect existing hidden visibility.');
    $replaced = $import->publish($replacement['releaseId'], $replacement['confirmation']);
    importCheck(file_get_contents($destination . '/Guide.md') === '# Version two',
        'Republishing must replace files in the original catalog folder.');
    importCheck(array_values(array_diff(scandir(dirname($destination)), ['.', '..'])) === ['Deploy'],
        'Republishing must not leave numbered versions or temporary release folders in the catalog.');
    $row = Db::fetchOne('SELECT pub_id, pub_enable, pub_author_withdrawn FROM publications');
    importCheck((int)$row['pub_id'] === $id && (int)$row['pub_enable'] === 0 && (int)$row['pub_author_withdrawn'] === 1,
        'Update must preserve identity, administrator visibility and author withdrawal.');
    importCheck(!$replaced['result']['published'], 'Hidden catalog entries must not be reported as publicly published.');
    $backup = $root . '/private/catalog-import/' . $author . '/' . $replacement['releaseId'] . '/previous/Guide.md';
    importCheck(file_get_contents($backup) === '# Version one', 'Previous release must remain privately recoverable.');

    $show = $import->stage($zipPath, 'Deploy');
    $shown = $import->publish($show['releaseId'], $show['confirmation'], false);
    $row = Db::fetchOne('SELECT pub_id, pub_enable, pub_author_withdrawn FROM publications');
    importCheck($shown['result']['published'] && (int)$row['pub_id'] === $id && (int)$row['pub_enable'] === 1 && (int)$row['pub_author_withdrawn'] === 0,
        'Explicit show must restore visibility without changing catalog identity.');
    $hide = $import->stage($zipPath, 'Deploy');
    $hidden = $import->publish($hide['releaseId'], $hide['confirmation'], true);
    $row = Db::fetchOne('SELECT pub_enable, pub_author_withdrawn FROM publications');
    importCheck(!$hidden['result']['published'] && (int)$row['pub_author_withdrawn'] === 1 && (int)$row['pub_enable'] === 1,
        'Explicit hide must withdraw the publication without clearing administrator approval.');
    importCheck($import->publish($hide['releaseId'], $hide['confirmation'], false) === $hidden,
        'A completed release must not change visibility on repeated confirmation.');
    importCheck(catalogDeploymentHiddenChoice([]) === null && catalogDeploymentHiddenChoice(['catalogHidden' => '0']) === false &&
        catalogDeploymentHiddenChoice(['catalogHidden' => '1']) === true, 'Visibility choices must retain preserve/show/hide states.');
    foreach (['true', '', 1, [], '2'] as $invalidChoice) {
        importReject(fn() => catalogDeploymentHiddenChoice(['catalogHidden' => $invalidChoice]), 'Invalid catalog visibility choice');
    }

    $tampered = $import->stage($zipPath, 'Deploy');
    file_put_contents($root . '/private/catalog-import/' . $author . '/' . $tampered['releaseId'] . '/package/Guide.md', 'tampered');
    importReject(fn() => $import->publish($tampered['releaseId'], $tampered['confirmation']), 'staged package changed');
    $other = new CatalogPackageImport($root . '/private', $author + 1, $root . '/publications');
    importReject(fn() => $other->status($replacement['releaseId']), 'unavailable');
    importReject(fn() => $import->status('../escape'), 'Invalid release identifier');

    $files['Guide_YAML.yaml'] = "title: " . str_repeat('X', 10000) . "\ndescription: Valid.\ncustomized: false\navailable_formats: [pdf]\n";
    importZip($zipPath, $files);
    $rollback = $import->stage($zipPath, 'Deploy');
    $before = catalogPackageFingerprint($destination);
    try {
        $import->publish($rollback['releaseId'], $rollback['confirmation']);
        throw new RuntimeException('Database failure fixture did not fail.');
    } catch (mysqli_sql_exception $expected) {
        importCheck(catalogPackageFingerprint($destination) === $before, 'Database failure must restore the previous live directory.');
        importCheck((int)Db::fetchOne('SELECT pub_id FROM publications')['pub_id'] === $id, 'Database failure must preserve prior rows.');
        importCheck($import->status($rollback['releaseId'])['status'] === 'failed', 'Failed publication must have an explicit status.');
    }
    Db::execute("INSERT INTO publication_retirements (author_id, template_folder, operation, status, requested_by, requested_at, visibility_snapshot)
        VALUES (?, 'Deploy', 'delete', 'pending', ?, ?, '[]')", [$author, $author, time()]);
    importReject(fn() => $import->stage($zipPath, 'Deploy'), 'frozen');
    Db::execute('DELETE FROM publication_retirements');

    $files['Guide_YAML.yaml'] = "title: Guide\ndescription: Valid.\ncustomized: false\navailable_formats: [pdf]\n";
    $internal = $files;
    $internalManifest = json_decode($manifest, true, 512, JSON_THROW_ON_ERROR);
    $internalManifest['publications'][0]['type'] = 'internal';
    $internal['_publications.json'] = json_encode($internalManifest, JSON_THROW_ON_ERROR);
    importZip($zipPath, $internal);
    importReject(fn() => $import->stage($zipPath, 'Deploy'), '--source-only');
    $omitted = $files;
    $omittedManifest = json_decode($manifest, true, 512, JSON_THROW_ON_ERROR);
    $omittedManifest['primary_publication'] = 'other';
    $omittedManifest['publications'][0] = ['id' => 'other', 'label' => 'Other', 'entry_file' => 'Guide.md', 'yaml_file' => 'Guide_YAML.yaml'];
    $omitted['_publications.json'] = json_encode($omittedManifest, JSON_THROW_ON_ERROR);
    importZip($zipPath, $omitted);
    importReject(fn() => $import->stage($zipPath, 'Deploy'), 'omits an existing catalog publication');
    importCheck(catalogPackageFingerprint($destination) === $before, 'Manifest rejection must preserve live contents.');
    importZip($zipPath, $files);
    $expired = $import->stage($zipPath, 'Deploy');
    $expiredDir = $root . '/private/catalog-import/' . $author . '/' . $expired['releaseId'];
    $record = json_decode(file_get_contents($expiredDir . '/release.json'), true, 512, JSON_THROW_ON_ERROR);
    $record['createdAt'] = time() - 86401;
    file_put_contents($expiredDir . '/release.json', json_encode($record, JSON_THROW_ON_ERROR));
    importReject(fn() => $import->publish($expired['releaseId'], $expired['confirmation']), 'expired');
    $held = fopen($expiredDir . '/lock', 'c');
    flock($held, LOCK_EX);
    $import->stage($zipPath, 'Deploy');
    importCheck(is_dir($expiredDir), 'Pruning must not remove a locked release.');
    flock($held, LOCK_UN);
    fclose($held);
    $import->stage($zipPath, 'Deploy');
    importCheck(!is_dir($expiredDir), 'Pruning must remove an unlocked expired ready release.');

    foreach (['../outside.md', '/absolute.md', 'folder\\escape.md', '.env', 'folder/.htaccess', 'execute.php', 'execute.php.md'] as $path) {
        importZip($zipPath, [$path => 'bad']);
        importReject(fn() => $import->stage($zipPath, 'Deploy'), str_contains($path, '.php') ? 'executable' : ($path === '.env' || str_contains($path, '.htaccess') ? 'hidden' : (str_starts_with($path, '..') ? 'hidden' : 'unsafe path')));
    }
    importZip($zipPath, ['images-md/.DS_Store' => 'Finder metadata']);
    importReject(fn() => $import->stage($zipPath, 'Deploy'), 'hidden or traversing path: "images-md/.DS_Store"');
    importZip($zipPath, ['Guide.md' => 'one', 'guide.md' => 'two']);
    importReject(fn() => $import->stage($zipPath, 'Deploy'), 'case-conflicting');
    importZip($zipPath, ['Assets/one.md' => 'one', 'assets/two.md' => 'two']);
    importReject(fn() => $import->stage($zipPath, 'Deploy'), 'case-conflicting');
    importZip($zipPath, ['assets' => 'file', 'assets/two.md' => 'two']);
    importReject(fn() => $import->stage($zipPath, 'Deploy'), 'case-conflicting');
    importZip($zipPath, ['link.md' => '/etc/passwd']);
    $zip = new ZipArchive();
    $zip->open($zipPath);
    $zip->setExternalAttributesName('link.md', ZipArchive::OPSYS_UNIX, 0120777 << 16);
    $zip->close();
    importReject(fn() => $import->stage($zipPath, 'Deploy'), 'symbolic link');
    $large = fopen($root . '/too-large.zip', 'wb');
    ftruncate($large, CatalogPackageImport::MAX_ZIP_BYTES + 1);
    fclose($large);
    importReject(fn() => $import->stage($root . '/too-large.zip', 'Deploy'), '200 MiB');
    $many = array_fill_keys(array_map(fn(int $n): string => "file-$n.md", range(1, CatalogPackageImport::MAX_ENTRIES + 1)), '');
    importZip($zipPath, $many);
    importReject(fn() => $import->stage($zipPath, 'Deploy'), 'too many entries');
    $expanded = fopen($root . '/expanded-source', 'wb');
    ftruncate($expanded, CatalogPackageImport::MAX_EXPANDED_BYTES + 1);
    fclose($expanded);
    $zip = new ZipArchive();
    $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $zip->addFile($root . '/expanded-source', 'large.md');
    importCheck($zip->close(), 'Cannot finish expanded-size fixture.');
    importReject(fn() => $import->stage($zipPath, 'Deploy'), '512 MiB');
    $multiManifest = json_decode($manifest, true, 512, JSON_THROW_ON_ERROR);
    $multiManifest['template_id'] = 'multi';
    $multiManifest['publications'][] = ['id' => 'second', 'label' => 'Second', 'entry_file' => 'Second.md', 'yaml_file' => 'Second_YAML.yaml'];
    $multiFiles = $files;
    $multiFiles['_publications.json'] = json_encode($multiManifest, JSON_THROW_ON_ERROR);
    $multiFiles['Second.md'] = '# Second';
    $multiFiles['Second_YAML.yaml'] = "title: Second\ndescription: Valid.\ncustomized: false\navailable_formats: [pdf]\n";
    $multiFiles['examples/Second.pdf'] = '%PDF-1.4 fixture';
    importZip($zipPath, $multiFiles);
    $newHidden = $import->stage($zipPath, 'Multi');
    $multiHidden = $import->publish($newHidden['releaseId'], $newHidden['confirmation'], true);
    importCheck(!$multiHidden['result']['published'] && count($multiHidden['result']['publications']) === 2 &&
        !in_array(false, array_column($multiHidden['result']['publications'], 'author_withdrawn'), true),
        'A new multi-publication package must support hiding every entry on its first installation.');
    Db::execute("UPDATE publications SET pub_author_withdrawn = 0 WHERE pub_template_folder = 'Multi' AND pub_publication_key = 'guide'");
    $mixedReady = $import->stage($zipPath, 'Multi');
    importCheck(array_column($mixedReady['publications'], 'enabled') === [true, false], 'Review must retain per-publication mixed visibility.');
    $mixedResult = $import->publish($mixedReady['releaseId'], $mixedReady['confirmation']);
    importCheck(array_column($mixedResult['result']['publications'], 'enabled') === [true, false], 'Default publication must preserve mixed visibility.');
    $allShown = $import->stage($zipPath, 'Multi');
    $allShownResult = $import->publish($allShown['releaseId'], $allShown['confirmation'], false);
    importCheck($allShownResult['result']['published'], 'Explicit show must apply to every entry in a multi-publication package.');
    $multiFiles['Second_YAML.yaml'] = "title: " . str_repeat('X', 10000) . "\ndescription: Valid.\ncustomized: false\navailable_formats: [pdf]\n";
    importZip($zipPath, $multiFiles);
    $visibilityRollback = $import->stage($zipPath, 'Multi');
    $visibilityBefore = Db::fetchAll("SELECT pub_id, pub_enable, pub_author_withdrawn FROM publications WHERE pub_template_folder = 'Multi' ORDER BY pub_id");
    try {
        $import->publish($visibilityRollback['releaseId'], $visibilityRollback['confirmation'], true);
        throw new RuntimeException('Visibility rollback fixture did not fail.');
    } catch (mysqli_sql_exception $expected) {
        importCheck(Db::fetchAll("SELECT pub_id, pub_enable, pub_author_withdrawn FROM publications WHERE pub_template_folder = 'Multi' ORDER BY pub_id") === $visibilityBefore,
            'A failed multi-publication update must roll back earlier visibility changes in the same release.');
    }
    echo "PASS {$checks} archive, credential binding, staging, confirmation, visibility, recovery, identity and retry checks\n";
} finally {
    foreach ($savedEnv as $key => $value) putenv($value === false ? $key : $key . '=' . $value);
    foreach (array_merge($tables, ['publication_retirements']) as $table) Db::execute("DROP TEMPORARY TABLE IF EXISTS $table");
    removeCatalogDeletionTree($root);
}
