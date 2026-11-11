<?php
// All database writes use connection-local temporary tables; files stay in a project-local fixture.
chdir(dirname(__DIR__, 2));
$sandbox = getcwd() . '/.author-catalog-test-' . bin2hex(random_bytes(6));
mkdir("$sandbox/sessions", 0700, true);
ini_set('session.save_path', "$sandbox/sessions");
require 'vendor/autoload.php';
require 'docs_factory/config.php';
require 'hoa_kit_db.php';
require 'docs_factory/utilities/author_publication.php';
require 'docs_factory/utilities/catalog_submission.php';

use HOAKit\Db;

$tables = ['publications', 'published', 'users', 'user_info', 'publication_retirements'];
$counts = [];
foreach ($tables as $table) {
    $counts[$table] = (int)Db::fetchOne("SELECT COUNT(*) n FROM $table")['n'];
    Db::execute("CREATE TEMPORARY TABLE {$table}_author_schema LIKE $table");
    Db::execute("CREATE TEMPORARY TABLE $table LIKE {$table}_author_schema");
}
$endpointScopeCheck = null;
register_shutdown_function(static function () use ($sandbox, &$endpointScopeCheck): void {
    try {
        if ($endpointScopeCheck) $endpointScopeCheck();
    } finally {
        if (is_dir($sandbox)) removeCatalogDeletionTree($sandbox);
    }
});
Db::execute("INSERT INTO users (uid, login_email, pw_hash) VALUES (1, 'author@example.invalid', 'not-a-password')");
Db::execute("INSERT INTO user_info (uid, state, enable_author_mode, enable_publishing, enable_legal_maint, enable_system_legal_maint) VALUES (1, 'CA', 1, 1, 0, 0)");
$meta = ['title' => 'Guide', 'subtitle' => '', 'description' => 'Board guide'];
$add = static fn(int $author, string $key) => upsertCatalogPublication($author, 'Shared', ['id' => $key, 'entry_file' => "$key.md"], $meta, true)['pub_id'];
$first = $add(1, 'main');
$second = $add(1, 'companion');
$other = $add(2, 'main');
$path_authorfiles = "$sandbox/authorfiles/";
$path_publications = "$sandbox/publications/";
$package = "{$path_authorfiles}1/templates/Shared/1_Shared";
mkdir($package, 0700, true);
mkdir("{$path_publications}authors/1/templates/Shared", 0700, true);
foreach (['main', 'companion'] as $key) {
    file_put_contents("$package/$key.md", "# Guide\n");
    file_put_contents("$package/{$key}_YAML.yaml", "title: Guide\ndescription: Board guide\n");
    file_put_contents("{$path_publications}authors/1/templates/Shared/$key.md", '# Old version');
}
file_put_contents("$package/_publications.json", json_encode([
    'template_id' => 'shared', 'template_label' => 'Shared', 'primary_publication' => 'main',
    'publications' => [
        ['id' => 'main', 'label' => 'Main', 'entry_file' => 'main.md', 'yaml_file' => 'main_YAML.yaml'],
        ['id' => 'companion', 'label' => 'Companion', 'entry_file' => 'companion.md', 'yaml_file' => 'companion_YAML.yaml', 'type' => 'companion'],
    ],
]));
$session = ['login' => true, 'uid' => 1, 'is_author_mode' => true, 'author_catalog_csrf' => 'fixture-csrf'];
$GLOBALS['hoa_request_context'] = ['mode' => 'author', 'explicit' => true];

// Run the actual HTTP dispatcher in separate PHP processes, still entirely isolated.
$case = getenv('AUTHOR_CATALOG_ENDPOINT_CASE');
if ($case !== false && $case !== '') {
    session_start();
    $_SESSION = $session;
    $_SERVER['REQUEST_METHOD'] = $case === 'method' ? 'GET' : 'POST';
    $_POST = ['action' => 'authorStatus', 'authorId' => 2, 'csrf' => 'fixture-csrf'];
    if ($case === 'anonymous') $_SESSION['login'] = false;
    if ($case === 'normal-mode') $GLOBALS['hoa_request_context'] = ['mode' => 'normal', 'explicit' => true];
    if ($case === 'csrf') $_POST['csrf'] = 'wrong';
    if ($case === 'permission') Db::execute('UPDATE user_info SET enable_publishing = 0 WHERE uid = 1');
    if ($case === 'author-permission') Db::execute('UPDATE user_info SET enable_author_mode = 0 WHERE uid = 1');
    if ($case === 'suspended') Db::execute('UPDATE users SET is_suspended = 1 WHERE uid = 1');
    if ($case === 'cross-owner') $_POST += ['pub_id' => $other, 'templateName' => 'Shared', 'confirmation' => catalogDeletionPreview($other)['confirmation']];
    if ($case === 'cross-owner') $_POST['action'] = 'remove';
    if ($case === 'scheduled-delete') $_POST['action'] = 'delete';
    if ($case === 'spoofed-publish') {
        $_POST['action'] = 'publishToCatalog';
        $_POST['templateName'] = 'Shared';
    }
    if (in_array($case, ['withdraw', 'restore', 'remove', 'stale', 'frozen-withdraw', 'frozen-restore', 'frozen-remove'], true)) {
        $_POST['action'] = str_starts_with($case, 'frozen-') ? substr($case, 7) : ($case === 'stale' ? 'withdraw' : $case);
        if ($case === 'restore') Db::execute('UPDATE publications SET pub_author_withdrawn = 1, pub_enable = 0 WHERE pub_id = ?', [$first]);
        if (str_starts_with($case, 'frozen-')) beginCatalogRetirement($first, 'delete', catalogDeletionPreview($first)['confirmation'], 99);
        $_POST += ['pub_id' => $first, 'templateName' => 'Shared', 'confirmation' => $case === 'stale' ? 'stale' : catalogDeletionPreview($first)['confirmation']];
    }
    if ($case === 'remove') {
        $_POST['scope'] = 'delete'; // Must not turn immediate unpublishing into source deletion.
        $endpointScopeCheck = static function () use ($package, $other): void {
            if (!is_file("$package/main.md") || !Db::fetchOne('SELECT pub_id FROM publications WHERE pub_id = ?', [$other])) {
                throw new RuntimeException('Author removal exceeded distributed-package scope.');
            }
        };
    }
    require 'docs_factory/utilities/publish_to_catalog.php';
    exit;
}

$passed = 0;
$check = static function (bool $ok, string $label) use (&$passed): void {
    if (!$ok) throw new RuntimeException("FAIL $label");
    $passed++;
    echo "PASS $label\n";
};
$reject = static function (callable $call, string $label) use ($check): void {
    try { $call(); } catch (Throwable $e) { $check(true, $label); return; }
    $check(false, $label);
};
$change = static function (int $id, string $action, ?string $confirmation = null) use ($path_authorfiles, $path_publications): void {
    changeAuthorCatalogEntry(1, $id, 'Shared', $action, $confirmation ?? catalogDeletionPreview($id)['confirmation'], $path_authorfiles, $path_publications);
};
try {
    $check(requireAuthorCatalogSession($session) === 1, 'session identity and refreshed permissions accepted');
    $preview = authorCatalogPreview(1, $first, 'Shared');
    $check(count($preview['entries']) === 2, 'shared preview contains every own entry, excludes other author');
    $reject(fn() => authorCatalogPreview(1, $other, 'Shared'), 'other author ownership rejected');
    $reject(fn() => authorCatalogPreview(1, $first, '../Shared'), 'unsafe identity rejected');
    $reject(fn() => $change($first, 'delete'), 'author cannot schedule deletion');
    $reject(fn() => $change($first, 'withdraw', 'stale'), 'stale affected-entry preview rejected');
    $change($first, 'withdraw');
    $rows = findCatalogPublicationsForTemplate(1, 'Shared');
    $check((int)$rows[0]['pub_author_withdrawn'] === 1 && (int)$rows[1]['pub_author_withdrawn'] === 0, 'withdrawal affects chosen entry only');
    $check((int)$rows[0]['pub_enable'] === 1, 'author withdrawal leaves administrator Shown intact');
    $resubmitted = submitTemplateToCatalog(1, 'Shared', $path_authorfiles, $path_publications);
    $check(!$resubmitted['published'] && $resubmitted['publications'][0]['author_withdrawn'], 'web/CLI shared submission preserves withdrawal and reports not published');
    $check(is_file("{$path_publications}authors/1/templates/Shared/main.md"), 'updated files submitted without removing the old catalog identity');
    updateCatalogAdminSettings($first, false, 4);
    $change($first, 'restore');
    $row = Db::fetchOne('SELECT * FROM publications WHERE pub_id = ?', [$first]);
    $check((int)$row['pub_author_withdrawn'] === 0 && (int)$row['pub_enable'] === 0 && (int)$row['pub_pin_order'] === 4, 'explicit restore preserves admin hidden/featured settings');
    $check(!catalogEntryStatus($row + ['enable_publishing' => 1], $path_publications)['listed'], 'admin-hidden entry remains absent after restore');
    $change($first, 'withdraw');
    $job = beginCatalogRetirement($first, 'delete', catalogDeletionPreview($first)['confirmation'], 99);
    foreach (['withdraw', 'restore', 'remove'] as $action) {
        $reject(fn() => $change($first, $action), "active administrator retirement freezes author $action");
    }
    cancelCatalogRetirement($job, 99);
    $row = Db::fetchOne('SELECT * FROM publications WHERE pub_id = ?', [$first]);
    $check((int)$row['pub_author_withdrawn'] === 1 && (int)$row['pub_pin_order'] === 4, 'retirement cancellation preserves author withdrawal and admin settings');
    $change($first, 'restore');
    updateCatalogAdminSettings($first, true, null);
    $change($first, 'withdraw');
    $row = Db::fetchOne('SELECT * FROM publications WHERE pub_id = ?', [$first]);
    $check(!catalogEntryStatus($row + ['enable_publishing' => 1], $path_publications)['listed'], 'author-withdrawn entry not listed even when admin Shown');
    $changedPreview = catalogDeletionPreview($first)['confirmation'];
    updateCatalogAdminSettings($second, false, 5);
    $reject(fn() => $change($first, 'remove', $changedPreview), 'changed shared-package settings invalidate confirmation');
    file_put_contents("{$path_authorfiles}1/templates/Shared/original.md", 'author original');
    file_put_contents("$sandbox/member.md", 'member document');
    Db::execute("INSERT INTO published (user_id, pub_id, pub_title, output_format) VALUES (1, ?, 'Historical title', 'pdf')", [$first]);
    $change($first, 'remove');
    $check(!is_dir("{$path_publications}authors/1/templates/Shared") && findCatalogPublicationsForTemplate(1, 'Shared') === [], 'removal deletes distributed package and all package catalog rows');
    $check(count(findCatalogPublicationsForTemplate(2, 'Shared')) === 1, 'another author with same folder remains untouched');
    $check(file_get_contents("{$path_authorfiles}1/templates/Shared/original.md") === 'author original' && is_file("$package/main.md") && file_get_contents("$sandbox/member.md") === 'member document', 'all author originals and member files preserved');
    $history = Db::fetchOne('SELECT pub_id, pub_title FROM published LIMIT 1');
    $check($history['pub_id'] === null && $history['pub_title'] === 'Historical title', 'publishing history retained and detached from removed row');

    $first = $add(1, 'main');
    mkdir("$sandbox/outside", 0700);
    file_put_contents("$sandbox/outside/keep.md", 'untouched');
    symlink("$sandbox/outside", "{$path_publications}authors/1/templates/Shared");
    $reject(fn() => $change($first, 'remove'), 'unsafe distributed symlink removal fails visibly');
    $job = activeCatalogRetirement(1, 'Shared');
    $check($job['operation'] === 'unpublish' && $job['status'] === 'cleanup_failed', 'failure records durable immediate-unpublish retirement, never source deletion');
    $check(file_get_contents("$sandbox/outside/keep.md") === 'untouched' && is_file("{$path_authorfiles}1/templates/Shared/original.md"), 'failure does not follow links or touch originals');
    unlink("{$path_publications}authors/1/templates/Shared");
    cleanupCatalogRetirement((int)$job['id'], $path_authorfiles, $path_publications, '');
    $check(activeCatalogRetirement(1, 'Shared') === null, 'administrator can safely retry immediate cleanup without emails');

    // Release test locks before child requests (production requests hold theirs until shutdown).
    foreach ([1, 2] as $author) Db::fetchOne('SELECT RELEASE_LOCK(?) released', ['hoakit-author-' . $author]);
    foreach (['anonymous', 'normal-mode', 'csrf', 'permission', 'author-permission', 'suspended', 'cross-owner', 'scheduled-delete', 'stale', 'method', 'spoofed-status', 'spoofed-publish', 'withdraw', 'restore', 'remove', 'frozen-withdraw', 'frozen-restore', 'frozen-remove'] as $endpointCase) {
        $env = ['AUTHOR_CATALOG_ENDPOINT_CASE' => $endpointCase] + getenv();
        $process = proc_open([PHP_BINARY, __FILE__], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($process);
        $response = json_decode($output, true);
        $check($exit === 0 && is_array($response), "actual endpoint returns JSON for $endpointCase: $errors");
        if ($endpointCase === 'spoofed-status') {
            $check($response['success'] && count($response['entries']) === 2 && (int)$response['entries'][0]['pub_author_ID'] === 1, 'status ignores forged client author ID');
        } elseif ($endpointCase === 'spoofed-publish') {
            $check($response['success'] && $response['publications'][0]['publication_key'] === 'main', 'publishing ignores forged client author ID and updates own catalog');
        } else {
            $check((bool)$response['success'] === in_array($endpointCase, ['withdraw', 'restore', 'remove'], true), "actual endpoint $endpointCase permission/scope result");
        }
    }
} finally {
    foreach ($tables as $table) {
        Db::execute("DROP TEMPORARY TABLE $table");
        $check((int)Db::fetchOne("SELECT COUNT(*) n FROM $table")['n'] === $counts[$table], "real $table unchanged");
    }
}
echo "$passed author publication assertions passed.\n";
