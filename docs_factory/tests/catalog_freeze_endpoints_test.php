<?php
// Exercise the real dispatchers, with private session files, isolated tables,
// project-local fixtures, and a mail stub that cannot send anything.
chdir(dirname(__DIR__, 2));
require 'vendor/autoload.php';
require 'docs_factory/utilities/publication_retirement.php';
require 'docs_factory/utilities/shared_content.php';
$sandbox = getcwd() . '/.catalog-freeze-' . bin2hex(random_bytes(6));
mkdir($sandbox, 0700);
$fixtureLock = fopen("$sandbox/.test-active.lock", 'x+');
if (!$fixtureLock || !flock($fixtureLock, LOCK_EX)) {
    throw new RuntimeException('Cannot lock catalog freeze test fixture.');
}
mkdir("$sandbox/authorfiles/77/templates/Frozen", 0700, true);
mkdir("$sandbox/authorfiles/77/templates/Other", 0700, true);
mkdir("$sandbox/authorfiles/77/templates/Ready", 0700, true);
mkdir("$sandbox/authorfiles/77/templates/Frozen/cover", 0700);
file_put_contents("$sandbox/authorfiles/77/templates/Frozen/cover/cover.svg", '<svg/>');
symlink("$sandbox/authorfiles/77/templates/Frozen/cover", "$sandbox/authorfiles/77/cover_templates");
mkdir("$sandbox/userfiles", 0700);
mkdir("$sandbox/sessions", 0700);
file_put_contents("$sandbox/authorfiles/77/templates/Frozen/Guide.md", 'unchanged');
$templates = "$sandbox/authorfiles/77/templates";
mkdir("$templates/common_content");
file_put_contents("$templates/common_content/Shared.md", 'original master');
file_put_contents("$templates/Other/_publications.json", json_encode(['publications' => [['entry_file' => 'Guide.md']]]));
file_put_contents("$templates/Ready/_publications.json", json_encode([
    'template_id' => 'ready', 'template_label' => 'Ready', 'primary_publication' => 'guide',
    'publications' => [['id' => 'guide', 'label' => 'Guide', 'entry_file' => 'Guide.md', 'yaml_file' => 'Guide_YAML.yaml']]
]));
file_put_contents("$templates/Ready/Guide.md", "# Ready\n");
file_put_contents("$templates/Ready/Guide_YAML.yaml", "title: Guide\ndescription: A guide.\nauthor: Author\n");
sharedContentApply($templates, 'Other', 'ensure', 'Shared.md');
sharedContentApply($templates, 'Frozen', 'ensure', 'Shared.md');
$harness = <<<'PHP'
<?php
chdir(getenv('FIXTURE_REPO'));
require 'vendor/autoload.php';
session_start();
require 'docs_factory/config.php';
require 'hoa_kit_db.php';
foreach (['users', 'user_info'] as $table) {
    HOAKit\Db::execute("CREATE TEMPORARY TABLE {$table}_author_schema LIKE $table");
    HOAKit\Db::execute("CREATE TEMPORARY TABLE $table LIKE {$table}_author_schema");
}
HOAKit\Db::execute('INSERT INTO users (uid, login_email, pw_hash) VALUES (77, ?, ?)', ['author@example.invalid', 'not-a-password']);
HOAKit\Db::execute('INSERT INTO user_info (uid, state, enable_author_mode, enable_publishing, enable_legal_maint, enable_system_legal_maint) VALUES (77, ?, 1, 1, 0, 0)', ['CA']);
HOAKit\Db::execute(str_replace('CREATE TABLE', 'CREATE TEMPORARY TABLE', file_get_contents('migrations/0006_publication_retirements.sql')));
HOAKit\Db::execute("INSERT INTO publication_retirements (author_id, template_folder, operation, status, requested_by, requested_at, visibility_snapshot) VALUES (77, 'Frozen', 'delete', 'pending', 99, 1, '[]')");
$path_authorfiles = getenv('FIXTURE_ROOT') . '/authorfiles/';
$path_userfiles = getenv('FIXTURE_ROOT') . '/userfiles/';
$_SESSION = ['login' => true, 'uid' => 77, 'author_id' => 77, 'is_author_mode' => true, 'assn_ID' => 'fixture', 'author_catalog_csrf' => 'test-author-csrf'];
$GLOBALS['hoa_request_context'] = ['mode' => 'author', 'explicit' => true];
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = json_decode(getenv('FIXTURE_POST'), true);
$_POST['csrf'] = 'test-author-csrf';
$_FILES = ['fileToUpload' => ['error' => UPLOAD_ERR_OK, 'name' => 'cover.svg', 'tmp_name' => getenv('FIXTURE_ROOT') . '/upload.svg']];
$payloadText = getenv('FIXTURE_JSON');
class FixtureInput {
    public $context;
    private $offset = 0;
    function stream_open($path, $mode, $options, &$opened): bool { return true; }
    function stream_read($count): string {
        global $payloadText;
        $text = substr($payloadText, $this->offset, $count);
        $this->offset += strlen($text);
        return $text;
    }
    function stream_eof(): bool { global $payloadText; return $this->offset >= strlen($payloadText); }
    function stream_stat(): array { return []; }
}
stream_wrapper_unregister('php');
stream_wrapper_register('php', FixtureInput::class);
function send_app_email(...$args): bool { throw new RuntimeException('Unexpected mail attempt in freeze test.'); }
$endpoint = getenv('FIXTURE_ENDPOINT');
chdir('docs_factory/utilities');
include $endpoint;
PHP;
file_put_contents("$sandbox/harness.php", $harness);
$passed = 0;
$run = static function (string $endpoint, array $post, ?array $json = null, bool $expectFrozen = true) use ($sandbox, &$passed): array {
    $env = ['FIXTURE_REPO' => getcwd(), 'FIXTURE_ROOT' => $sandbox, 'FIXTURE_ENDPOINT' => $endpoint,
        'FIXTURE_POST' => json_encode($post), 'FIXTURE_JSON' => json_encode($json ?? []), 'TMPDIR' => $sandbox] + getenv();
    $proc = proc_open([PHP_BINARY, '-d', "session.save_path=$sandbox/sessions", "$sandbox/harness.php"],
        [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, null, $env);
    fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($proc);
    $result = json_decode($out, true);
    if ($expectFrozen && (!$result || !empty($result['success']) || !str_contains(strtolower($result['error'] ?? $result['message'] ?? ''), 'frozen'))) {
        throw new RuntimeException("$endpoint did not enforce freeze: $out $err");
    }
    if (!$expectFrozen && (!$result || isset($result['error']) || ($result['success'] ?? true) === false)) {
        throw new RuntimeException("$endpoint unexpectedly refused unrelated/read request: $out $err");
    }
    echo 'PASS ' . ($expectFrozen ? 'frozen' : 'allowed read/unrelated') . ' request: ' . $endpoint . ' / ' . ($post['action'] ?? 'JSON') . "\n";
    $passed++;
    return $result;
};
try {
    foreach ([
        ['saveAs', ['pathFile' => 'Frozen/Guide.md', 'content' => 'changed']],
        ['saveAs', ['pathFile' => 'Fro:zen/Guide.md', 'content' => 'sanitization bypass']],
        ['saveAs', ['pathFile' => 'frozen/Guide.md', 'content' => 'case bypass']],
        ['renameFile', ['pathFile' => 'Frozen/', 'newFileName' => 'Renamed']],
        ['deleteFile', ['pathFile' => 'Frozen/', 'forceDelete' => 'true']],
        ['uploadFile', ['pathFile' => 'Frozen/']],
        ['createFolder', ['parentDirectory' => 'Frozen/', 'folderName' => 'Nested']],
        ['moveFile', ['sourcePath' => 'Other/Guide.md', 'targetPath' => 'Frozen/Guide.md']],
        ['copyFile', ['sourcePath' => 'Other/Guide.md', 'targetPath' => 'Frozen/Guide.md']],
        ['multiMoveFiles', ['filesToMove' => json_encode(['Frozen/Guide.md']), 'targetPath' => 'Other/']],
        ['duplicateDirectory', ['sourcePath' => 'Frozen/', 'newName' => 'Duplicate']],
        ['updatePublicationManifest', ['templateName' => 'Frozen']],
        ['saveYamlString', ['yamlFilePath' => 'Frozen/Guide_YAML.yaml', 'yamlString' => 'title: changed']],
        ['saveYamlData', ['yamlPathFile' => 'Frozen/Guide_YAML.yaml']],
        ['pruneCoverBacks', ['yamlFilePath' => 'Frozen/Guide_YAML.yaml']],
        ['prepareRmdFile', ['markdownPath' => 'Frozen/Guide.md']],
        ['packageTemplate', ['author_id' => 77, 'template_folder' => 'Frozen']],
    ] as [$action, $fields]) {
        $run('file_functions.php', ['action' => $action, 'assn_ID' => 77] + $fields);
    }
    $run('package_zip.php', ['action' => 'createPackage', 'templateName' => 'Frozen', 'templatePath' => 'Frozen/Guide.md']);
    $run('package_zip.php', ['action' => 'createPackage', 'templateName' => 'Ready', 'templatePath' => 'Ready/Guide.md'], null, false);
    $ready = $run('package_zip.php', ['action' => 'packageReadiness', 'templateName' => 'Ready'], null, false);
    if (($ready['ready'] ?? false) !== true) throw new RuntimeException('An unchanged package was not restored across requests.');
    file_put_contents("$templates/Ready/Guide.md", "# Changed\n");
    $stale = $run('package_zip.php', ['action' => 'packageReadiness', 'templateName' => 'Ready'], null, false);
    if (($stale['ready'] ?? true) !== false) throw new RuntimeException('Changed template source restored stale readiness.');
    $run('publish_to_catalog.php', ['action' => 'publishToCatalog', 'authorId' => 77, 'templateName' => 'Frozen']);
    $run('submit_template.php', ['action' => 'submitTemplate', 'authorId' => 77, 'templateName' => 'Frozen']);
    $run('submit_package_to_admin.php', ['action' => 'submitPackageToAdmin', 'templateName' => 'Frozen',
        'authorEmail' => 'nobody@example.invalid', 'zipPath' => "$sandbox/authorfiles/77/templates/Frozen/package.zip"]);
    $run('submit_self_publish_to_admin.php', ['action' => 'selfPublishNotice', 'authorId' => 77, 'publicationName' => 'Frozen']);
    $run('compose_cover.php', [], ['publication' => 'Frozen', 'template_source' => 'author', 'template_name' => 'cover.svg']);
    $run('save_cover_svg.php', [], ['publication' => 'Frozen', 'svg_content' => '<svg/>', 'output_name' => 'cover.svg']);
    $run('download_cover_pdf.php', [], ['publication' => 'Frozen', 'front_pdf' => 'front.pdf']);
    $run('delete_cover_template.php', [], ['source' => 'doc', 'template_path' => 'Frozen/cover/cover.svg', 'template_name' => 'cover.svg']);
    $run('upload_cover_template.php', ['target' => 'author']);
    $run('convert_md.php', ['assn_ID' => 77, 'markdownFile' => 'Frozen/Guide.md', 'format' => 'html', 'isAuthorMode' => 'true']);
    $run('file_functions.php', ['action' => 'getFileList', 'assn_ID' => 77, 'pathFile' => ''], null, false);
    $run('file_functions.php', ['action' => 'saveAs', 'assn_ID' => 77, 'pathFile' => 'Other/Guide.md', 'content' => 'unrelated'], null, false);
    $saved = $run('file_functions.php', ['action' => 'saveAs', 'assn_ID' => 77, 'pathFile' => 'common_content/Shared.md', 'content' => 'updated master'], null, false);
    if (file_get_contents("$templates/Other/common/Shared.md") !== 'updated master'
        || file_get_contents("$templates/Frozen/common/Shared.md") !== 'original master'
        || sharedContentReview("$templates/Other")['revision'] === ''
        || ($saved['sharedPropagation']['updated'] ?? []) !== ['Other']
        || ($saved['sharedPropagation']['skipped'][0]['template'] ?? '') !== 'Frozen') {
        throw new RuntimeException('Saving master failed to update the unedited copy or protect the frozen template.');
    }
    echo "PASS saving master propagates under the author lock and preserves frozen copies\n";
    $summary = $run('shared_content_actions.php', ['action' => 'summary', 'templates' => '["Other"]'], null, false);
    if (($summary['templates']['Other']['retest'] ?? []) !== ['Guide.md']
        || !in_array('local', $summary['templates']['Other']['unpublished'] ?? [], true)) {
        throw new RuntimeException('Persistent review warning was not returned by the endpoint.');
    }
    $review = $run('shared_content_actions.php', ['action' => 'review', 'templateName' => 'Other'], null, false);
    sharedContentReviewPublished("$templates/Other", 'local', $review['revision']);
    $summary = $run('shared_content_actions.php', ['action' => 'summary', 'templates' => '["Other"]'], null, false);
    if (in_array('local', $summary['templates']['Other']['unpublished'] ?? [], true)
        || ($summary['templates']['Other']['retest'] ?? []) !== ['Guide.md']) {
        throw new RuntimeException('Publishing status did not clear independently of the test warning.');
    }
    $run('shared_content_actions.php', ['action' => 'tested', 'templateName' => 'Other',
        'entry' => 'Guide.md', 'revision' => $review['revision']], null, false);
    $summary = $run('shared_content_actions.php', ['action' => 'summary', 'templates' => '["Other"]'], null, false);
    if (($summary['templates']['Other']['retest'] ?? null) !== []) {
        throw new RuntimeException('Completed publication test did not clear its review warning.');
    }
    echo "PASS review warning persists across requests until that publication is tested\n";
    if (file_get_contents("$sandbox/authorfiles/77/templates/Frozen/Guide.md") !== 'unchanged') {
        throw new RuntimeException('Frozen source was modified.');
    }
    echo "$passed endpoint checks passed; frozen source unchanged.\n";
} finally {
    removeCatalogDeletionTree($sandbox);
    fclose($fixtureLock);
}
