<?php
// Real rsync protocol over a local fake SSH transport. No network or live table writes.
chdir(dirname(__DIR__, 2));
require 'vendor/autoload.php';
require 'docs_factory/utilities/publication_retirement.php';
$sandbox = getcwd() . '/.catalog-rsync-' . bin2hex(random_bytes(6));
mkdir("$sandbox/source", 0700, true);
mkdir("$sandbox/authorfiles/77/templates/Deploy", 0700, true);
mkdir("$sandbox/sessions", 0700);
file_put_contents("$sandbox/source/Guide.md", 'new source');
file_put_contents("$sandbox/authorfiles/77/templates/Deploy/stale.md", 'stale');
file_put_contents("$sandbox/authorfiles/77/templates/neighbor.md", 'neighbor');
$harness = <<<'PHP'
<?php
chdir(getenv('FIXTURE_REPO'));
require 'vendor/autoload.php';
require 'docs_factory/config.php';
require 'hoa_kit_db.php';
require 'docs_factory/utilities/catalog_rsync_cli.php';
HOAKit\Db::execute(str_replace('CREATE TABLE', 'CREATE TEMPORARY TABLE', file_get_contents('migrations/0006_publication_retirements.sql')));
if (getenv('FIXTURE_PENDING') === '1') {
    HOAKit\Db::execute("INSERT INTO publication_retirements (author_id, template_folder, operation, status, requested_by, requested_at, visibility_snapshot) VALUES (77, 'Deploy', 'delete', 'pending', 99, 1, '[]')");
}
try {
    $args = array_slice($argv, 2); // fake SSH dropped hostname; drop harness and rsync command.
    $shared = getenv('FIXTURE_SHARED') === '1';
    catalogRsyncReceive(77, $shared ? 'common_content' : 'Deploy', $args,
        getenv('FIXTURE_ROOT') . '/authorfiles', $shared ? 'Deploy' : null);
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
PHP;
file_put_contents("$sandbox/receive.php", $harness);
file_put_contents("$sandbox/ssh", "#!/bin/sh\nshift\nexec " . escapeshellarg(PHP_BINARY)
    . ' -d ' . escapeshellarg("session.save_path=$sandbox/sessions") . ' '
    . escapeshellarg("$sandbox/receive.php") . " \"\$@\"\n");
chmod("$sandbox/ssh", 0700);
$run = static function (bool $pending, bool $shared = false) use ($sandbox): array {
    $env = ['FIXTURE_REPO' => getcwd(), 'FIXTURE_ROOT' => $sandbox, 'FIXTURE_PENDING' => $pending ? '1' : '0',
        'FIXTURE_SHARED' => $shared ? '1' : '0', 'TMPDIR' => $sandbox] + getenv();
    $arguments = ['/usr/bin/rsync', '-az'];
    if (!$shared) $arguments[] = '--delete';
    array_push($arguments, '-e', "$sandbox/ssh",
        "$sandbox/source/", 'fixture.invalid:/ignored-host-path/');
    $proc = proc_open($arguments, [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, null, $env);
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    return [proc_close($proc), $output];
};
try {
    [$code, $out] = $run(false);
    if ($code !== 0 || file_get_contents("$sandbox/authorfiles/77/templates/Deploy/Guide.md") !== 'new source'
        || file_exists("$sandbox/authorfiles/77/templates/Deploy/stale.md")) {
        throw new RuntimeException("Locked receive failed: $out");
    }
    echo "PASS real rsync receiver syncs/deletes only within validated container destination\n";
    file_put_contents("$sandbox/source/Guide.md", 'must not sync');
    [$code, $out] = $run(true);
    if ($code === 0 || !str_contains($out, 'frozen')
        || file_get_contents("$sandbox/authorfiles/77/templates/Deploy/Guide.md") !== 'new source'
        || file_get_contents("$sandbox/authorfiles/77/templates/neighbor.md") !== 'neighbor') {
        throw new RuntimeException('Pending retirement did not freeze source deployment.');
    }
    echo "PASS pending retirement refuses rsync before changing any source files; sibling preserved\n";
    mkdir("$sandbox/authorfiles/77/templates/common_content");
    file_put_contents("$sandbox/authorfiles/77/templates/common_content/keep.md", 'keep');
    [$code, $out] = $run(true, true);
    if ($code === 0 || !str_contains($out, 'frozen')
        || file_exists("$sandbox/authorfiles/77/templates/common_content/Guide.md")) {
        throw new RuntimeException("Frozen template must prevent shared sync: $out");
    }
    [$code, $out] = $run(false, true);
    if ($code !== 0 || file_get_contents("$sandbox/authorfiles/77/templates/common_content/Guide.md") !== 'must not sync'
        || file_get_contents("$sandbox/authorfiles/77/templates/common_content/keep.md") !== 'keep') {
        throw new RuntimeException("Guarded shared receive failed: $out");
    }
    echo "PASS shared receive respects template retirement and preserves unrelated files\n";
    require_once 'docs_factory/utilities/shared_content.php';
    $templates = "$sandbox/authorfiles/77/templates";
    mkdir("$templates/Other");
    file_put_contents("$templates/Other/Other.md", '# Other');
    sharedContentApply($templates, 'Other', 'ensure', 'Guide.md');
    file_put_contents("$sandbox/source/Guide.md", 'newer library version');
    [$code, $out] = $run(false, true);
    if ($code !== 0 || file_get_contents("$templates/Other/common/Guide.md") !== 'newer library version'
        || sharedContentReview("$templates/Other")['revision'] === '' || !str_contains($out, 'Shared content updated in Other')) {
        throw new RuntimeException("Shared receive did not propagate: $out");
    }
    echo "PASS real receiver propagates changed masters and records retest revision\n";
    symlink("$sandbox/source", "$sandbox/authorfiles/77/templates/common_content/link");
    [$code, $out] = $run(false, true);
    if ($code === 0 || !str_contains($out, 'symbolic links')) {
        throw new RuntimeException("Shared receive must reject symlinks: $out");
    }
    unlink("$sandbox/authorfiles/77/templates/common_content/link");
    echo "PASS shared receive refuses symlinked library content\n";
} finally {
    removeCatalogDeletionTree($sandbox);
}
