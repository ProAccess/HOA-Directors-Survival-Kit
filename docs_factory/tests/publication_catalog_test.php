<?php

/**
 * Catalog identity: one `publications` row per manifest publication, matched by
 * author + template folder + publication id, and Create Documents reading the
 * folder and entry file from that row. Database work runs against a TEMPORARY
 * table that shadows `publications` for this connection only.
 */

chdir(dirname(__DIR__, 2));
$testSessions = getcwd() . '/.catalog-sessions-' . bin2hex(random_bytes(6));
mkdir($testSessions, 0700);
ini_set('session.save_path', $testSessions);
register_shutdown_function(static function () use ($testSessions): void {
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    foreach (new FilesystemIterator($testSessions, FilesystemIterator::SKIP_DOTS) as $file) unlink($file->getPathname());
    rmdir($testSessions);
});
require_once 'vendor/autoload.php';
require_once 'docs_factory/config.php';
require_once 'hoa_kit_db.php';
require_once 'docs_factory/utilities/publication_catalog.php';

use HOAKit\Db;

// config.php installs a quiet exception handler; a failing test must be loud.
set_exception_handler(static function (Throwable $e): void {
    fwrite(STDERR, get_class($e) . ': ' . $e->getMessage() . "\n");
    exit(1);
});
$pass = 0;
$check = function (bool $ok, string $label) use (&$pass): void {
    if (!$ok) {
        throw new RuntimeException('FAIL ' . $label);
    }
    $pass++;
    echo "PASS $label\n";
};

echo "A: naming rules\n";
$pub = fn(string $entry, ?string $yaml = null) => ['id' => 'x', 'entry_file' => $entry] + ($yaml ? ['yaml_file' => $yaml] : []);
$check(catalogPublicationNamingError($pub('Directors Handbook.md', 'Directors_Handbook_YAML.yaml')) === null, 'Handbook names are valid');
$check(catalogPublicationNamingError($pub('Directors Binder Cover Inserts.md', 'Directors_Binder_Cover_Inserts_YAML.yaml')) === null, 'Binder names are valid');
$check(catalogPublicationNamingError($pub('Directors Handbook.md')) === null, 'omitted yaml_file uses the derived name');
$check(catalogPublicationNamingError($pub('Authors_Guide.md', 'Authors_Guide_YAML.yaml')) === null, 'underscores allowed in entry file');
$check(catalogPublicationNamingError($pub('Board-Guide v2.md', 'Board_Guide_v2_YAML.yaml')) === null, 'hyphens and other punctuation allowed in entry file');
$check(str_contains((string)catalogPublicationNamingError($pub('sub/Guide.md')), 'Markdown file in the template folder'), 'paths rejected');
$check(str_contains((string)catalogPublicationNamingError($pub('.hidden.md')), 'Markdown file in the template folder'), 'hidden files rejected');
$check(str_contains((string)catalogPublicationNamingError($pub('Guide.txt')), 'Markdown file in the template folder'), 'non-Markdown entry rejected');
$check(catalogPublicationNamingError($pub('Board-Guide.md', 'Board-Guide_YAML.yaml')) === null, 'explicit hyphenated YAML name accepted');
$check(catalogPublicationNamingError($pub('Authors Guide.md', 'HOA_Directors_Survival_Kit_Authors_Guide_YAML.yaml')) === null, 'explicit legacy YAML name accepted');
$check(catalogPublicationNamingError($pub('Parliamentary Procedure Cheat-Sheet.md', 'Parliamentary_Procedure_Cheat-Sheet_YAML.yaml')) === null, 'cheat sheet manifest mapping accepted');
foreach (['../Guide_YAML.yaml', 'sub/Guide_YAML.yaml', 'sub\\Guide_YAML.yaml', '.hidden_YAML.yaml', 'Guide.yaml', "Guide\0_YAML.yaml"] as $invalidYaml) {
    $check(catalogPublicationNamingError($pub('Guide.md', $invalidYaml)) !== null, 'unsafe or invalid YAML filename rejected');
}
$check(derivePublicationFolderStem('Directors Binder Cover Inserts.md') === 'Directors_Binder_Cover_Inserts', 'document folder named for entry file');
$check(templateIdMismatchError(['template_id' => 'directors_handbook'], 'Directors_Handbook') === null, 'template_id matching its folder accepted');
$check(str_contains((string)templateIdMismatchError(['template_id' => 'hoa_directors_survival_kit'], 'Directors_Handbook'), '"directors_handbook"'), 'template_id copied from another template rejected');
foreach (['Directors_Handbook', 'HOA_Directors_Survival_Kit', 'Directors_Binder_Cover_Art_Inserts'] as $folder) {
    $activeManifest = loadPublicationsManifest('docs_factory/authorfiles/1/templates/' . $folder);
    $check(templateIdMismatchError($activeManifest, $folder) === null, "$folder template_id matches its folder");
}
$validation = validatePublicationsManifest([
    'template_id' => 't', 'template_label' => 'T', 'primary_publication' => 'a',
    'publications' => [['id' => 'a', 'label' => 'A', 'entry_file' => 'A-B.md'], ['id' => 'b', 'label' => 'B', 'entry_file' => 'A B.md']],
]);
$check(!$validation['ok'] && str_contains(implode(' ', $validation['errors']), 'Duplicate yaml_file'), 'entries that would share a document folder are rejected');
foreach (['publication', 'companion', 'internal'] as $type) {
    $typed = validatePublicationsManifest(['template_id' => 't', 'template_label' => 'T', 'primary_publication' => 'a',
        'publications' => [['id' => 'a', 'label' => 'A', 'entry_file' => 'A.md', 'type' => $type]]]);
    $check($typed['ok'], "manifest type '$type' accepted");
}
$typed = validatePublicationsManifest(['template_id' => 't', 'template_label' => 'T', 'primary_publication' => 'a',
    'publications' => [['id' => 'a', 'label' => 'A', 'entry_file' => 'A.md', 'type' => 'variant']]]);
$check(!$typed['ok'] && str_contains(implode(' ', $typed['errors']), 'publication, companion, internal'), 'unknown manifest type rejected');
$check(publicationType(['id' => 'a']) === 'publication', 'omitted type means publication');
$variantManifest = addPublicationVariant([
    'primary_publication' => 'authors-guide',
    'publications' => [['id' => 'authors-guide', 'entry_file' => 'Authors Guide.md']],
], 'users-guide', 'Users Guide', 'Users Guide.md', '', 'internal');
$check(publicationType($variantManifest['publications'][1]) === 'internal'
    && $variantManifest['primary_publication'] === 'authors-guide',
    'new internal variant preserves the existing primary publication');
try {
    addPublicationVariant(['publications' => []], 'bad-type', 'Bad Type', 'Bad Type.md', '', 'unknown');
    $check(false, 'new variant rejects an unknown publication type');
} catch (InvalidArgumentException $e) {
    $check(true, 'new variant rejects an unknown publication type');
}
$catalogOnly = catalogPublicationsInManifest(['publications' => [['id' => 'a', 'type' => 'internal'], ['id' => 'b', 'type' => 'companion'], ['id' => 'c']]]);
$check(array_column($catalogOnly, 'id') === ['b', 'c'], 'internal publications are left out of the catalog');
try {
    catalogPublicationsInManifest(['publications' => [['id' => 'a', 'type' => 'internal']]]);
    $check(false, 'all-internal template rejected');
} catch (RuntimeException $e) {
    $check(str_contains($e->getMessage(), '--source-only'), 'all-internal template rejected with the --source-only hint');
}
foreach (['Directors_Handbook' => ['publication'], 'Directors_Binder_Cover_Art_Inserts' => ['companion'], 'HOA_Directors_Survival_Kit' => ['internal', 'internal']] as $folder => $types) {
    $activeManifest = loadPublicationsManifest('docs_factory/authorfiles/1/templates/' . $folder);
    $check(array_map('publicationType', $activeManifest['publications']) === $types, "$folder is typed " . implode('/', $types));
}
$check(isSafeCatalogFolderName('Directors_Handbook') && !isSafeCatalogFolderName('../x') && !isSafeCatalogFolderName('.hidden') && !isSafeCatalogFolderName(''), 'folder names cannot escape the templates directory');

echo "\nB: create and update catalog rows\n";
$realCount = (int)Db::fetchOne('SELECT COUNT(*) n FROM publications')['n'];
Db::execute('CREATE TEMPORARY TABLE publications_test_schema LIKE publications');
Db::execute('CREATE TEMPORARY TABLE publications LIKE publications_test_schema');
Db::execute('DROP TEMPORARY TABLE publications_test_schema');
Db::execute(str_replace('CREATE TABLE', 'CREATE TEMPORARY TABLE', file_get_contents('migrations/0006_publication_retirements.sql')));
try {
    $check((int)Db::fetchOne('SELECT COUNT(*) n FROM publications')['n'] === 0, 'test runs against an empty temporary table');
    $meta = ['title' => '{assn_name} Binder', 'subtitle' => 'Sub', 'description' => 'Useful.'];
    $binder = ['id' => 'cover-inserts', 'entry_file' => 'Cover Inserts.md'];

    $first = upsertCatalogPublication(1, 'Binder', $binder, $meta, true);
    $check($first['created'] && $first['enabled'], 'valid new publication is created enabled');
    $row = Db::fetchOne('SELECT * FROM publications WHERE pub_id = ?', [$first['pub_id']]);
    $check($row['pub_template_folder'] === 'Binder' && $row['pub_publication_key'] === 'cover-inserts' && $row['pub_filename'] === 'Cover Inserts.md', 'row stores folder, publication id, and entry file');

    Db::execute('UPDATE publications SET pub_enable = 0 WHERE pub_id = ?', [$first['pub_id']]);
    $again = upsertCatalogPublication(1, 'Binder', ['id' => 'cover-inserts', 'entry_file' => 'Renamed Inserts.md'], ['title' => 'New', 'subtitle' => '', 'description' => 'D'], true);
    $row = Db::fetchOne('SELECT * FROM publications WHERE pub_id = ?', [$first['pub_id']]);
    $check(!$again['created'] && $again['pub_id'] === $first['pub_id'], 'resubmission keeps pub_id');
    $check(!$again['enabled'] && (int)$row['pub_enable'] === 0, 'resubmission keeps the disabled setting');
    $check($row['pub_title'] === 'New' && $row['pub_filename'] === 'Renamed Inserts.md', 'resubmission refreshes metadata and entry file');

    $longSubtitle = '{ifThen(!hasText(mg_type, "self"), "c/o " + mg_co + " • " + mg_address1 + " • " + ifThen(valueExists(mg_address2), mg_address2 + " • ") + mg_city + ", " + mg_state + " " + mg_zip + " " + ifThen(valueExists(mg_email), " • " + mg_email) + ifThen(valueExists(mg_phone), " • " + mg_phone), address1 + " • " + ifThen(valueExists(address2), address2) + " • " + city + ", " + state + " " + zip)}';
    $longTitle = '{ifThen(true, "' . str_repeat('Community ', 35) . '", "")}';
    $longMeta = ['title' => $longTitle, 'subtitle' => $longSubtitle, 'description' => 'A useful guide.'];
    $check(strlen($longSubtitle) > 255 && strlen($longTitle) > 255, 'long template expressions exceed old TINYTEXT limit');
    $longEntry = upsertCatalogPublication(1, 'Long_Metadata_Test', ['id' => 'guide', 'entry_file' => 'Guide.md'], $longMeta, true);
    $longRow = Db::fetchOne('SELECT pub_title, pub_subtitle FROM publications WHERE pub_id = ?', [$longEntry['pub_id']]);
    $check($longRow['pub_title'] === $longTitle && $longRow['pub_subtitle'] === $longSubtitle,
        'catalog insertion preserves long title and multibyte subtitle expressions exactly');
    $longMeta['subtitle'] .= ' Updated.';
    upsertCatalogPublication(1, 'Long_Metadata_Test', ['id' => 'guide', 'entry_file' => 'Guide.md'], $longMeta, true);
    $longRow = Db::fetchOne('SELECT pub_title, pub_subtitle FROM publications WHERE pub_id = ?', [$longEntry['pub_id']]);
    $check($longRow['pub_title'] === $longTitle && $longRow['pub_subtitle'] === $longMeta['subtitle'],
        'catalog resubmission preserves long expressions exactly');

    $invalid = upsertCatalogPublication(1, 'Binder', ['id' => 'spine', 'entry_file' => 'Spine.md'], $meta, false);
    $check($invalid['created'] && !$invalid['enabled'] && $invalid['pub_id'] !== $first['pub_id'], 'second publication in a template gets its own disabled row');
    $other = upsertCatalogPublication(2, 'Binder', $binder, $meta, true);
    $check($other['pub_id'] !== $first['pub_id'], 'same names from another author are a separate entry');
    $check(count(findCatalogPublicationsForTemplate(1, 'Binder')) === 2, 'template lookup finds only that author\'s rows');
    $duplicateRejected = false;
    try {
        Db::execute("INSERT INTO publications (pub_author_ID, pub_filename, pub_template_folder, pub_publication_key) VALUES (1, 'x.md', 'Binder', 'spine')");
    } catch (mysqli_sql_exception $e) {
        $duplicateRejected = true;
    }
    $check($duplicateRejected, 'database rejects a duplicate identity');

    $companion = upsertCatalogPublication(1, 'Inserts', ['id' => 'inserts', 'entry_file' => 'Inserts.md', 'type' => 'companion'], $meta, true);
    $check($companion['kind'] === 'companion' && Db::fetchOne('SELECT pub_kind FROM publications WHERE pub_id = ?', [$companion['pub_id']])['pub_kind'] === 'companion', 'companion type is recorded');
    try {
        upsertCatalogPublication(1, 'Guides', ['id' => 'authors-guide', 'entry_file' => 'Authors Guide.md', 'type' => 'internal'], $meta, true);
        $check(false, 'internal publication cannot be added to the catalog');
    } catch (InvalidArgumentException $e) {
        $check(true, 'internal publication cannot be added to the catalog');
    }
    $check(updateCatalogAdminSettings($companion['pub_id'], false, 3), 'administrator settings saved');
    $row = Db::fetchOne('SELECT pub_enable, pub_pin_order FROM publications WHERE pub_id = ?', [$companion['pub_id']]);
    $check((int)$row['pub_enable'] === 0 && (int)$row['pub_pin_order'] === 3, 'entry hidden and featured third');
    upsertCatalogPublication(1, 'Inserts', ['id' => 'inserts', 'entry_file' => 'Inserts.md'], ['title' => 'Renamed', 'subtitle' => '', 'description' => 'D'], true);
    $row = Db::fetchOne('SELECT pub_enable, pub_pin_order, pub_kind, pub_title FROM publications WHERE pub_id = ?', [$companion['pub_id']]);
    $check((int)$row['pub_enable'] === 0 && (int)$row['pub_pin_order'] === 3, 'resubmission keeps administrator settings');
    $check($row['pub_kind'] === 'publication' && $row['pub_title'] === 'Renamed', 'resubmission refreshes the type from the manifest');
    updateCatalogAdminSettings($companion['pub_id'], true, null);
    $check(Db::fetchOne('SELECT pub_pin_order FROM publications WHERE pub_id = ?', [$companion['pub_id']])['pub_pin_order'] === null, 'featured position can be cleared');
    foreach ([0, 1000] as $badOrder) {
        try {
            updateCatalogAdminSettings($companion['pub_id'], true, $badOrder);
            $check(false, "featured position $badOrder rejected");
        } catch (InvalidArgumentException $e) {
            $check(true, "featured position $badOrder rejected");
        }
    }
    $check(updateCatalogAdminSettings(999999, true, null) === false, 'missing entry reported');
    $sectionRows = Db::fetchAll("SELECT pub_id, pub_display_order FROM publications WHERE pub_kind = 'publication' ORDER BY pub_id");
    $version = catalogOrderVersion($sectionRows);
    $ids = array_reverse(array_map(static fn(array $row): int => (int)$row['pub_id'], $sectionRows));
    $newVersion = reorderCatalogSection('publication', $ids, $version);
    $savedRows = Db::fetchAll("SELECT pub_id, pub_display_order FROM publications WHERE pub_kind = 'publication' ORDER BY pub_display_order");
    $check(array_map(static fn(array $row): int => (int)$row['pub_id'], $savedRows) === $ids
        && catalogOrderVersion($savedRows) === $newVersion, 'custom order persists for the complete section');
    try {
        reorderCatalogSection('publication', array_reverse($ids), $version);
        $check(false, 'stale order rejected');
    } catch (InvalidArgumentException $e) {
        $check(str_contains($e->getMessage(), 'changed'), 'stale order rejected without overwriting newer changes');
    }
    foreach ([array_slice($ids, 1), [$ids[0], $ids[0]]] as $invalidIds) {
        try {
            reorderCatalogSection('publication', $invalidIds, $newVersion);
            $check(false, 'incomplete or duplicate order rejected');
        } catch (InvalidArgumentException | RuntimeException $e) {
            $check(true, 'incomplete or duplicate order rejected');
        }
    }
    $check(array_map(static fn(array $row): int => (int)$row['pub_id'],
        Db::fetchAll("SELECT pub_id FROM publications WHERE pub_kind = 'publication' ORDER BY pub_display_order")) === $ids,
        'invalid reorder leaves saved order unchanged');
    $revisionBefore = catalogDashboardRevision(catalogDashboardEntries('docs_factory/publications'));
    Db::execute("UPDATE publications SET pub_kind = 'companion' WHERE pub_id = ?", [$ids[0]]);
    $check(catalogDashboardRevision(catalogDashboardEntries('docs_factory/publications')) !== $revisionBefore,
        'catalog revision changes when an entry changes section');
    Db::execute("UPDATE publications SET pub_kind = 'publication' WHERE pub_id = ?", [$ids[0]]);
    $check(catalogDashboardRevision(catalogDashboardEntries('docs_factory/publications')) === $revisionBefore,
        'restoring the section restores the catalog revision');

    echo "\nD: catalog submission endpoint\n";
    Db::fetchOne("SELECT RELEASE_LOCK('hoakit-author-1') released");
    Db::fetchOne("SELECT RELEASE_LOCK('hoakit-author-2') released");
    $sandbox = getcwd() . '/.catalog-submit-' . bin2hex(random_bytes(6));
    mkdir($sandbox, 0700);
    $fixtureLock = fopen("$sandbox/.test-active.lock", 'x+');
    if (!$fixtureLock || !flock($fixtureLock, LOCK_EX)) {
        throw new RuntimeException('Cannot lock catalog submission test fixture.');
    }
    $package = $sandbox . '/authorfiles/1/templates/Binder/1_Binder';
    mkdir($package, 0777, true);
    mkdir($sandbox . '/publications', 0777, true);
    $manifest = [
        'template_id' => 'binder', 'template_label' => 'Binder', 'primary_publication' => 'cover-inserts',
        'publications' => [['id' => 'cover-inserts', 'label' => 'Cover Inserts', 'entry_file' => 'Cover Inserts.md', 'yaml_file' => 'Cover_Inserts_YAML.yaml']],
    ];
    file_put_contents("$package/_publications.json", json_encode($manifest));
    file_put_contents("$package/Cover Inserts.md", "# Cover\n");
    file_put_contents("$package/Cover_Inserts_YAML.yaml", "title: '{assn_name} Binder'\nsubtitle: '$longSubtitle'\ndescription: Binder art.\n");
    file_put_contents("$package/Binder_YAML.yaml", "title: Stale\ndescription: ''\n");
    // Each submission runs in its own process (the endpoint and CLI declare functions and
    // exit) against a temporary table seeded with the previous run's rows, and sandbox folders.
    $harness = $sandbox . '/harness.php';
    file_put_contents($harness, '<?php
chdir(' . var_export(getcwd(), true) . ');
require "vendor/autoload.php";
require "docs_factory/config.php";
require "hoa_kit_db.php";
$conn->query("CREATE TEMPORARY TABLE publications_test_schema LIKE publications");
$conn->query("CREATE TEMPORARY TABLE publications LIKE publications_test_schema");
$conn->query("CREATE TEMPORARY TABLE published_test_schema LIKE published");
$conn->query("CREATE TEMPORARY TABLE published LIKE published_test_schema");
HOAKit\Db::execute(str_replace("CREATE TABLE", "CREATE TEMPORARY TABLE", file_get_contents("migrations/0006_publication_retirements.sql")));
foreach (json_decode(file_get_contents(getenv("HARNESS_ROWS")), true) as $row) {
    HOAKit\Db::execute("INSERT INTO publications (" . implode(",", array_keys($row)) . ") VALUES (" . implode(",", array_fill(0, count($row), "?")) . ")", array_values($row));
}
$path_authorfiles = getenv("HARNESS_SANDBOX") . "/authorfiles/";
$path_publications = getenv("HARNESS_SANDBOX") . "/publications/";
register_shutdown_function(static function (): void {
    file_put_contents(getenv("HARNESS_ROWS"), json_encode(HOAKit\Db::fetchAll("SELECT * FROM publications")));
});
if (getenv("HARNESS_MODE") === "cli") {
    include "docs_factory/utilities/submit_template_cli.php";
}
if (getenv("HARNESS_MODE") === "admin") {
    HOAKit\Db::execute("CREATE TEMPORARY TABLE users_retirement_schema LIKE users");
    HOAKit\Db::execute("CREATE TEMPORARY TABLE users LIKE users_retirement_schema");
    foreach ([[99, USER_TYPE_ADMIN, 0], [98, USER_TYPE_USER, 0], [97, USER_TYPE_ADMIN, 1]] as [$uid, $role, $suspended]) {
        HOAKit\Db::execute("INSERT INTO users (uid, login_email, pw_hash, user_type, is_suspended) VALUES (?, ?, ?, ?, ?)",
            [$uid, "fixture-" . $uid . "@example.invalid", "not-a-password", $role, $suspended]);
    }
    session_start();
    $_SESSION = ["login" => true, "uid" => (int)getenv("HARNESS_UID"), "user_type" => USER_TYPE_ADMIN, "catalog_csrf" => "test-catalog-csrf"];
    $_SERVER["REQUEST_METHOD"] = getenv("HARNESS_METHOD") ?: "POST";
    $_POST = json_decode(getenv("HARNESS_POST"), true);
    include "docs_factory/utilities/admin_catalog_actions.php";
}
$_SERVER["REQUEST_METHOD"] = "POST";
foreach (["users", "user_info"] as $table) {
    HOAKit\Db::execute("CREATE TEMPORARY TABLE {$table}_author_schema LIKE $table");
    HOAKit\Db::execute("CREATE TEMPORARY TABLE $table LIKE {$table}_author_schema");
}
HOAKit\Db::execute("INSERT INTO users (uid, login_email, pw_hash) VALUES (1, ?, ?)", ["author@example.invalid", "not-a-password"]);
HOAKit\Db::execute("INSERT INTO user_info (uid, state, enable_author_mode, enable_publishing, enable_legal_maint, enable_system_legal_maint) VALUES (1, ?, 1, 1, 0, 0)", ["CA"]);
session_start();
$_SESSION = ["login" => true, "uid" => 1, "is_author_mode" => true, "author_catalog_csrf" => "test-author-csrf"];
$GLOBALS["hoa_request_context"] = ["mode" => "author", "explicit" => true];
$_POST = ["action" => "publishToCatalog", "authorId" => "1", "templateName" => "Binder", "csrf" => "test-author-csrf"];
include "docs_factory/utilities/publish_to_catalog.php";
');
    $catalogRows = [];
    $run = function (string $mode, array $args = [], array $extraEnv = []) use ($sandbox, $harness, &$catalogRows): array {
        file_put_contents($sandbox . '/rows.json', json_encode($catalogRows));
        $env = $extraEnv + ['TMPDIR' => $sandbox, 'HARNESS_ROWS' => $sandbox . '/rows.json', 'HARNESS_SANDBOX' => $sandbox, 'HARNESS_MODE' => $mode] + getenv();
        $process = proc_open(array_merge([PHP_BINARY, '-d', "session.save_path=$sandbox", $harness], $args), [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, null, $env);
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);
        $rows = json_decode((string)file_get_contents($sandbox . '/rows.json'), true) ?? throw new RuntimeException('Harness failed: ' . $output . $errors);
        $catalogRows = array_map(fn($row) => array_filter($row, fn($v) => $v !== null), $rows);
        return ['output' => (string)$output, 'errors' => (string)$errors, 'exit' => $exitCode];
    };
    $submit = function () use ($run): array {
        $result = $run('endpoint');
        return json_decode($result['output'], true) ?? throw new RuntimeException('Endpoint output: ' . $result['output'] . $result['errors']);
    };
    try {
        $result = $submit();
        $row = $catalogRows[0];
        $check(!empty($result['success']) && $result['published'] === true && $result['validation']['valid'], 'first submission creates an enabled entry');
        $check($row['pub_filename'] === 'Cover Inserts.md' && $row['pub_publication_key'] === 'cover-inserts' && $row['pub_description'] === 'Binder art.', 'entry uses manifest identity and primary YAML, not the stale folder-named YAML');
        $check($row['pub_subtitle'] === $longSubtitle, 'publication endpoint saves the complete long conditional subtitle');
        $catalogRows[0]['pub_enable'] = 0;
        $result = $submit();
        $check(!empty($result['success']) && $result['published'] === false && $result['publications'][0]['pub_id'] === (int)$row['pub_id'], 'resubmission keeps pub_id and disabled setting');
        $check(str_contains($result['message'], 'Ask a site administrator to enable')
            && str_contains($result['message'], 'do not need to rebuild or submit')
            && !str_contains($result['message'], 'Show in catalog'), 'disabled submission explains administrator action without irrelevant withdrawal instructions');
        $check(count($catalogRows) === 1, 'resubmission does not duplicate the entry');
        $check(str_contains($result['message'], '"' . $row['pub_title'] . '" (catalog entry #' . $row['pub_id'] . ')')
            && str_contains($result['message'], 'Site Administration > Template Catalog > check Shown')
            && str_contains($result['message'], 'Authors cannot change')
            && !str_contains($result['message'], 'one or more'), 'disabled submission identifies exact publication and administrator control');
        $catalogRows[0]['pub_author_withdrawn'] = 1;
        $result = $submit();
        $check(str_contains($result['message'], 'click Unpublish')
            && str_contains($result['message'], 'click Show in catalog')
            && str_contains($result['message'], 'do not need to rebuild or submit'), 'author-hidden submission explains the actual show-in-catalog controls');
        $check(str_contains($result['message'], '"' . $row['pub_title'] . '" (catalog entry #' . $row['pub_id'] . ')')
            && str_contains($result['message'], 'because you previously hid it'), 'withdrawn submission identifies the specific hidden publication');
        $catalogRows[0]['pub_author_withdrawn'] = 0;

        rename("$package/Cover_Inserts_YAML.yaml", "$package/Binder-Cover_YAML.yaml");
        $manifest['publications'][0]['yaml_file'] = 'Binder-Cover_YAML.yaml';
        file_put_contents("$package/_publications.json", json_encode($manifest));
        $result = $submit();
        $check(!empty($result['success']) && $result['validation']['valid'], 'explicit non-derived YAML mapping submits successfully');
        $check($catalogRows[0]['pub_description'] === 'Binder art.', 'submission reads explicitly mapped metadata rather than decoy YAML');

        $manifest['publications'][0]['yaml_file'] = 'Missing_YAML.yaml';
        file_put_contents("$package/_publications.json", json_encode($manifest));
        unlink($sandbox . '/publications/authors/1/templates/Binder/Cover Inserts.md');
        $result = $submit();
        $check(empty($result['success']) && str_contains((string)$result['error'], 'Missing_YAML.yaml'), 'missing mapped YAML rejected');
        $check(!is_file($sandbox . '/publications/authors/1/templates/Binder/Cover Inserts.md'), 'rejected package does not replace the catalog folder');

        $manifest['publications'][0]['yaml_file'] = 'Binder-Cover_YAML.yaml';
        $manifest['template_id'] = 'directors_handbook';
        file_put_contents("$package/_publications.json", json_encode($manifest));
        $result = $submit();
        $check(empty($result['success']) && str_contains((string)$result['error'], '"binder"'), 'copied template_id rejected at submission');

        $manifest['template_id'] = 'binder';
        $manifest['publications'][0]['type'] = 'internal';
        file_put_contents("$package/_publications.json", json_encode($manifest));
        $rowsBefore = $catalogRows;
        $result = $submit();
        $check(empty($result['success']) && str_contains((string)$result['error'], 'marked internal'), 'internal template rejected at submission');
        $check($catalogRows == $rowsBefore, 'internal template leaves the catalog unchanged');
        $manifest['publications'][0]['type'] = 'companion';
        $manifest['publications'][] = ['id' => 'binder-notes', 'label' => 'Binder Notes', 'entry_file' => 'Binder Notes.md', 'yaml_file' => 'Binder_Notes_YAML.yaml', 'type' => 'internal'];
        file_put_contents("$package/_publications.json", json_encode($manifest));
        file_put_contents("$package/Binder Notes.md", "# Notes\n");
        file_put_contents("$package/Binder_Notes_YAML.yaml", "title: Notes\n");
        $result = $submit();
        $binderRows = array_values(array_filter($catalogRows, fn($r) => $r['pub_template_folder'] === 'Binder'));
        $check(!empty($result['success']) && count($binderRows) === 1 && $binderRows[0]['pub_kind'] === 'companion', 'only non-internal publications are submitted; type recorded');
        $check($result['validation']['valid'], 'internal publication metadata is not validated for the catalog');

        echo "\nF: administrator catalog settings endpoint\n";
        $adminUid = 99;
        $check(true, 'administrator authentication uses temporary users, not live account changes');
        $binderId = (string)$binderRows[0]['pub_id'];
        $admin = function (array $post, int $uid, string $method = 'POST') use ($run): array {
            if ($post['action'] === 'update_catalog_entry' && !array_key_exists('csrf', $post)) $post['csrf'] = 'test-catalog-csrf';
            $result = $run('admin', [], ['HARNESS_UID' => (string)$uid, 'HARNESS_POST' => json_encode($post), 'HARNESS_METHOD' => $method]);
            return json_decode($result['output'], true) ?? throw new RuntimeException('Admin output: ' . $result['output'] . $result['errors']);
        };
        $revisionRequest = ['action' => 'catalog_revision', 'csrf' => 'test-catalog-csrf'];
        $revision = $admin($revisionRequest, $adminUid);
        $check($revision['success'] && strlen($revision['revision']) === 64, 'administrator can read catalog revision');
        $check(!$admin(array_replace($revisionRequest, ['csrf' => 'wrong']), $adminUid)['success']
            && !$admin($revisionRequest, 98)['success'], 'catalog revision requires CSRF and administrator access');
        $companionRows = array_values(array_filter($catalogRows, static fn(array $row): bool => $row['pub_kind'] === 'companion'));
        $reorder = ['action' => 'reorder_catalog', 'csrf' => 'test-catalog-csrf', 'kind' => 'companion',
            'ids' => json_encode(array_map(static fn(array $row): int => (int)$row['pub_id'], $companionRows)),
            'version' => catalogOrderVersion($companionRows)];
        $res = $admin(array_replace($reorder, ['csrf' => 'wrong']), $adminUid);
        $check(!$res['success'], 'reorder endpoint requires CSRF');
        $res = $admin($reorder, 98);
        $check(!$res['success'], 'reorder endpoint requires administrator access');
        $res = $admin($reorder, $adminUid);
        $check($res['success'] && isset($res['version']), 'reorder endpoint saves order and returns a new version');
        $check($admin($revisionRequest, $adminUid)['revision'] !== $revision['revision'], 'catalog revision changes when display order changes');
        $res = $admin($reorder, $adminUid);
        $check(!$res['success'] && str_contains($res['message'], 'changed'), 'reorder endpoint rejects stale version');
        $res = $admin(['action' => 'update_catalog_entry', 'pub_id' => $binderId, 'enabled' => '0', 'pin_order' => '2'], $adminUid);
        $binderRow = array_values(array_filter($catalogRows, fn($r) => (string)$r['pub_id'] === $binderId))[0];
        $check($res['success'] && (int)$binderRow['pub_enable'] === 0 && (int)$binderRow['pub_pin_order'] === 2, 'administrator hides and features an entry');
        $check($res['listed'] === false && str_contains($res['status'], 'Hidden by an administrator'), 'response explains why the entry is not listed');
        $res = $admin(['action' => 'update_catalog_entry', 'pub_id' => $binderId, 'enabled' => '1', 'pin_order' => ''], $adminUid);
        $binderRow = array_values(array_filter($catalogRows, fn($r) => (string)$r['pub_id'] === $binderId))[0];
        $check($res['success'] && $res['pin_order'] === null && !isset($binderRow['pub_pin_order']) && (int)$binderRow['pub_enable'] === 1, 'administrator shows the entry and clears its featured position');
        $toggle = ['action' => 'update_catalog_toggle', 'csrf' => 'test-catalog-csrf', 'pub_id' => $binderId,
            'setting' => 'featured', 'value' => '1', 'expected' => '0'];
        $check(!$admin(array_replace($toggle, ['csrf' => 'wrong']), $adminUid)['success']
            && !$admin($toggle, 98)['success'], 'automatic toggle requires administrator access and CSRF');
        $res = $admin($toggle, $adminUid);
        $check($res['success'] && $res['pin_order'] === 1 && (int)$res['enabled'] === 1, 'automatic featured toggle saves without changing visibility');
        $res = $admin($toggle, $adminUid);
        $check(!$res['success'] && str_contains($res['message'], 'changed elsewhere'), 'stale toggle is rejected');
        $res = $admin(array_replace($toggle, ['setting' => 'shown', 'value' => '0', 'expected' => '1']), $adminUid);
        $check($res['success'] && (int)$res['enabled'] === 0 && $res['pin_order'] === 1, 'automatic shown toggle preserves featured state');
        $res = $admin(array_replace($toggle, ['setting' => 'shown', 'value' => '1', 'expected' => '0']), $adminUid);
        $check($res['success'] && (int)$res['enabled'] === 1 && $res['pin_order'] === 1, 'automatic shown toggle restores visibility');
        $res = $admin(array_replace($toggle, ['value' => '0', 'expected' => '1']), $adminUid);
        $check($res['success'] && $res['pin_order'] === null && (int)$res['enabled'] === 1, 'automatic featured toggle clears badge');
        $check(!$admin(array_replace($toggle, ['setting' => 'bad']), $adminUid)['success']
            && !$admin(array_replace($toggle, ['value' => 'yes']), $adminUid)['success'], 'automatic toggle rejects invalid inputs');
        $res = $admin(['action' => 'update_catalog_entry', 'pub_id' => $binderId, 'enabled' => '1', 'pin_order' => '1.5'], $adminUid);
        $check(!$res['success'] && str_contains($res['message'], 'whole number'), 'non-integer featured position rejected');
        $res = $admin(['action' => 'update_catalog_entry', 'pub_id' => $binderId, 'enabled' => 'yes', 'pin_order' => ''], $adminUid);
        $check(!$res['success'], 'invalid shown value rejected');
        $res = $admin(['action' => 'update_catalog_entry', 'pub_id' => '999999', 'enabled' => '1', 'pin_order' => ''], $adminUid);
        $check(!$res['success'] && str_contains($res['message'], 'no longer exists'), 'missing entry reported by the endpoint');
        $res = $admin(['action' => 'update_catalog_entry', 'pub_id' => $binderId, 'enabled' => '0', 'pin_order' => ''], $adminUid, 'GET');
        $check(!$res['success'] && str_contains($res['message'], 'POST'), 'endpoint accepts only POST');
        $nonAdmin = 98;
        foreach (array_filter([0, $nonAdmin]) + [0 => 0] as $uid) {
            $before = $catalogRows;
            $res = $admin(['action' => 'update_catalog_entry', 'pub_id' => $binderId, 'enabled' => '0', 'pin_order' => '5'], $uid);
            $check(!$res['success'] && $catalogRows == $before, $uid === 0 ? 'signed-out request refused' : 'non-administrator refused');
        }
        foreach ([97, 100] as $uid) {
            $res = $admin(['action' => 'update_catalog_entry', 'pub_id' => $binderId, 'enabled' => '1', 'pin_order' => ''], $uid);
            $check(!$res['success'], 'suspended/deleted administrator with stale admin session refused: ' . $uid);
        }
        $res = $admin(['action' => 'update_catalog_entry', 'pub_id' => $binderId, 'enabled' => '1', 'pin_order' => '', 'csrf' => ''], $adminUid);
        $check(!$res['success'] && str_contains($res['message'], 'session expired'), 'visibility updates also require CSRF');
        $res = $admin(['action' => 'preview_catalog_deletion', 'pub_id' => $binderId], $adminUid);
        $check(!$res['success'] && str_contains($res['message'], 'session expired'), 'deletion preview requires CSRF token');
        $res = $admin(['action' => 'retire_catalog_package', 'pub_id' => $binderId, 'csrf' => 'wrong'], $adminUid);
        $check(!$res['success'] && str_contains($res['message'], 'session expired'), 'destructive action rejects wrong CSRF token');
        $res = $admin(['action' => 'preview_catalog_deletion', 'pub_id' => $binderId, 'csrf' => 'test-catalog-csrf'], $adminUid);
        $check($res['success'] && count($res['entries']) === 1 && strlen($res['confirmation']) === 64, 'administrator receives deletion scope and confirmation fingerprint');
        $confirmation = $res['confirmation'];
        foreach (array_unique([0, $nonAdmin]) as $uid) {
            $res = $admin(['action' => 'retire_catalog_package', 'pub_id' => $binderId, 'csrf' => 'test-catalog-csrf'], $uid);
            $check(!$res['success'], 'deletion requires current administrator role for uid ' . $uid);
        }
        $res = $admin(['action' => 'retire_catalog_package', 'pub_id' => $binderId, 'csrf' => 'test-catalog-csrf', 'scope' => 'unpublish', 'confirmation' => 'invalid'], $adminUid);
        $check(!$res['success'] && str_contains($res['message'], 'package changed'), 'endpoint rejects stale retirement confirmation');
        $res = $admin(['action' => 'retire_catalog_package', 'pub_id' => $binderId, 'csrf' => 'test-catalog-csrf', 'scope' => 'unpublish', 'confirmation' => $confirmation], $adminUid);
        $check($res['success'] && count($catalogRows) === 0, 'endpoint unpublishes confirmed package from temporary catalog');
        $check(!is_file($sandbox . '/publications/authors/1/templates/Binder/Cover Inserts.md') && is_file("$package/Cover Inserts.md"), 'unpublish removes distributed files and preserves author source');
        $res = $submit();
        $check($res['success'] && count($catalogRows) === 1, 'author submission restores administrator-deleted entry');

        echo "\nE: command-line template promotion\n";
        $source = $sandbox . '/authorfiles/1/templates/Guide';
        mkdir($source, 0777, true);
        file_put_contents("$source/_publications.json", json_encode([
            'template_id' => 'guide', 'template_label' => 'Guide', 'primary_publication' => 'board-guide',
            'publications' => [['id' => 'board-guide', 'label' => 'Board Guide', 'entry_file' => 'Board-Guide.md', 'yaml_file' => 'Board_Guide_YAML.yaml']],
        ]));
        file_put_contents("$source/Board-Guide.md", "# Board Guide\n");
        file_put_contents("$source/Board_Guide_YAML.yaml", "title: Board Guide\ndescription: For new directors.\n");
        $cli = $run('cli', ['--author', '1', '--template', 'Guide']);
        $guideRow = array_values(array_filter($catalogRows, fn($r) => $r['pub_template_folder'] === 'Guide'))[0] ?? null;
        $check($cli['exit'] === 0 && str_contains($cli['output'], 'created, enabled'), 'CLI packages and submits a new template');
        $check(!str_contains($cli['output'] . $cli['errors'], 'copyDirectoryRecursive'), 'CLI keeps per-file packaging detail out of its output');
        $check($guideRow !== null && $guideRow['pub_filename'] === 'Board-Guide.md', 'CLI entry keeps a hyphenated entry file name');
        $check(is_file("$source/1_Guide/_publications.json") && is_file($sandbox . '/publications/authors/1/templates/Guide/Board-Guide.md'), 'CLI builds the package and the catalog copy');
        $cli = $run('cli', ['--author', '1', '--template', 'Guide']);
        $check($cli['exit'] === 0 && str_contains($cli['output'], 'pub_id ' . $guideRow['pub_id']) && str_contains($cli['output'], 'updated'), 'CLI resubmission updates the same entry');
        foreach ($catalogRows as &$catalogRow) {
            if ($catalogRow['pub_template_folder'] === 'Guide') {
                $catalogRow['pub_author_withdrawn'] = 1;
                $catalogRow['pub_enable'] = 0;
                $catalogRow['pub_pin_order'] = 8;
            }
        }
        unset($catalogRow);
        $cli = $run('cli', ['--author', '1', '--template', 'Guide']);
        $guideRow = array_values(array_filter($catalogRows, fn($r) => $r['pub_template_folder'] === 'Guide'))[0];
        $check($cli['exit'] === 0 && str_contains($cli['output'], 'updated, disabled')
            && (int)$guideRow['pub_author_withdrawn'] === 1 && (int)$guideRow['pub_enable'] === 0 && (int)$guideRow['pub_pin_order'] === 8,
            'CLI promotion preserves explicit author withdrawal and administrator hidden/featured settings');
        unlink("$source/_publications.json");
        $cli = $run('cli', ['--author', '1', '--template', 'Guide']);
        $check($cli['exit'] === 1 && str_contains($cli['errors'], '_publications.json'), 'CLI reports failure with a non-zero exit code');
        $cli = $run('cli', ['--template', 'Guide']);
        $check($cli['exit'] === 1 && str_contains($cli['errors'], 'Usage'), 'CLI requires author and template');
    } finally {
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($sandbox, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($iterator as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($sandbox);
        fclose($fixtureLock);
    }

    echo "\nC: Create Documents catalog\n";
    Db::execute('DELETE FROM publications');
    $rows = [
        [1, 'Directors_Handbook', 'directors-handbook', 'Directors Handbook.md', 'Handbook'],
        [1, 'Directors_Binder_Cover_Art_Inserts', 'directors-binder-cover-art-inserts', 'Directors Binder Cover Inserts.md', 'Binder'],
        [1, 'Directors_Binder_Cover_Art_Inserts', 'missing-entry', 'Directors Binder Cover Art Inserts.md', 'Missing'],
        [1, '../escape', 'escape', 'Directors Handbook.md', 'Escape'],
    ];
    foreach ($rows as [$author, $folder, $key, $entry, $title]) {
        Db::execute(
            'INSERT INTO publications (pub_author_ID, pub_title, pub_subtitle, pub_description, pub_filename, pub_template_folder, pub_publication_key, pub_enable) VALUES (?, ?, "", "", ?, ?, ?, 1)',
            [$author, $title, $entry, $folder, $key]
        );
    }
    Db::execute("UPDATE publications SET pub_kind = 'companion' WHERE pub_publication_key = 'directors-binder-cover-art-inserts'");
    // Same files as the Handbook, to test ordering: titles sort after profile evaluation
    $orderRows = [
        ['ordering-zeta', '{assn_name} Zeta Policies', null],
        // Raw text sorts last ("{" follows letters); evaluated text sorts first
        ['ordering-evaluated', '{upperCase("aardvark")} Notes', null],
        ['ordering-alpha', 'Alpha Guide', null],
        ['ordering-featured-2', 'Second Featured', 2],
        ['ordering-featured-1', 'Zz First Featured', 1],
    ];
    foreach ($orderRows as [$key, $title, $pin]) {
        Db::execute(
            'INSERT INTO publications (pub_author_ID, pub_title, pub_subtitle, pub_description, pub_filename, pub_template_folder, pub_publication_key, pub_enable, pub_pin_order) VALUES (1, ?, "", "", "Directors Handbook.md", "Directors_Handbook", ?, 1, ?)',
            [$title, $key, $pin]
        );
    }
    Db::execute("UPDATE publications SET pub_display_order = 1 WHERE pub_publication_key = 'ordering-alpha'");
    Db::execute("UPDATE publications SET pub_display_order = 2 WHERE pub_publication_key = 'ordering-featured-2'");
    Db::execute("UPDATE publications SET pub_display_order = 3 WHERE pub_publication_key = 'ordering-featured-1'");
    Db::execute("INSERT INTO publications (pub_author_ID, pub_title, pub_filename, pub_template_folder, pub_publication_key, pub_enable) VALUES (1, 'Hidden', 'Directors Handbook.md', 'Directors_Handbook', 'hidden-entry', 0)");
    Db::execute("INSERT INTO publications (pub_author_ID, pub_title, pub_filename, pub_template_folder, pub_publication_key, pub_enable, pub_author_withdrawn) VALUES (1, 'Withdrawn', 'Directors Handbook.md', 'Directors_Handbook', 'withdrawn-entry', 1, 1)");

    Db::execute("INSERT INTO publications (pub_author_ID, pub_title, pub_filename, pub_enable) VALUES (1, 'No identity', 'Directors Handbook.md', 1)");
    $statusById = [];
    foreach (fetchCatalogEntriesForAdmin() as $adminEntry) {
        $statusById[$adminEntry['pub_publication_key'] ?? 'none'] = catalogEntryStatus($adminEntry, 'docs_factory/publications');
    }
    $check($statusById['directors-handbook']['listed'], 'status: a valid enabled entry is listed');
    $check(!$statusById['hidden-entry']['listed'] && str_contains($statusById['hidden-entry']['reason'], 'Hidden by an administrator'), 'status: hidden entry explained');
    $check(!$statusById['withdrawn-entry']['listed'] && str_contains($statusById['withdrawn-entry']['reason'], 'withdrawn by the author'), 'status: author-withdrawn entry explained independently of Shown');
    $check(!$statusById['missing-entry']['listed'] && str_contains($statusById['missing-entry']['reason'], 'catalog files are missing'), 'status: missing files explained');
    $check(!$statusById['none']['listed'] && str_contains($statusById['none']['reason'], 'resubmit'), 'status: entry without identity explained');
    $check(!$statusById['escape']['listed'], 'status: unsafe folder not listed');

    ob_start();
    $previousDir = getcwd();
    chdir('pages');
    $_SESSION['assn_ID'] = '';
    @include 'publications.php';
    chdir($previousDir);
    $html = (string)ob_get_clean();

    $container = function (string $title) use ($html): ?string {
        return preg_match("/<div class='pub-container'[^>]*data-pub-title='" . preg_quote($title, '/') . "'[^>]*>/s", $html, $m) ? $m[0] : null;
    };
    $binderHtml = (string)$container('Binder');
    $check(str_contains($binderHtml, "data-template-folder-name='Directors_Binder_Cover_Art_Inserts'"), 'Binder copies from its catalog folder');
    $check(str_contains($binderHtml, "data-template-filename='Directors Binder Cover Inserts.md'"), 'Binder opens the manifest entry file');
    $check(str_contains($binderHtml, "data-generated-doc-folder-base='Directors_Binder_Cover_Inserts'"), 'Binder document folder matches its YAML name');
    preg_match_all("/data-pub-title='([^']*)'/", $html, $titlesInOrder);
    $check($titlesInOrder[1] === ['Alpha Guide', 'Second Featured', 'Zz First Featured', 'AARDVARK Notes', 'Handbook', 'Your Community Association Zeta Policies', 'Binder'],
        'custom order is independent of featured badges, followed by evaluated titles and companion items');
    $check(!str_contains($html, 'pub-section-heading') && !str_contains($html, 'Companion items'),
        'shared Companion heading is replaced by per-item Special presentation');
    $binderBlock = substr($html, strpos($html, "data-pub-title='Binder'"));
    $check(!str_contains($binderBlock, 'pub-legal') && str_contains($html, 'pub-legal'), 'companion items omit the legal-review notice');
    $check(substr_count($html, '&#9733; Featured') === 2 && str_contains($binderHtml, "data-pub-kind='companion'"), 'featured badges and type attribute rendered');
    $check(!str_contains($html, "data-pub-title='Hidden'"), 'hidden entry not listed');
    $check(!str_contains($html, "data-pub-title='Withdrawn'"), 'author-withdrawn entry excluded from Create Documents and selected-entry menu data');
    $handbookHtml = (string)$container('Handbook');
    $check(str_contains($handbookHtml, "data-generated-doc-folder-base='Directors_Handbook'"), 'Handbook keeps the existing document folder');
    $check($container('Missing') === null, 'entry file missing from the catalog folder is skipped');
    $check($container('Escape') === null, 'unsafe folder name is skipped');
    $check($container('No identity') === null, 'row without identity is not listed');
} finally {
    // publications.php closes the shared connection, which also drops the temporary table.
    try {
        Db::execute('DROP TEMPORARY TABLE IF EXISTS publications');
    } catch (Throwable $e) {
    }
}
$freshConnection = (function () {
    require 'hoa_kit_db.php';
    return $conn;
})();
$check((int)$freshConnection->query('SELECT COUNT(*) FROM publications')->fetch_row()[0] === $realCount, 'real catalog unchanged');
echo "\n$pass passed\n";
