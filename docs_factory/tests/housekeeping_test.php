<?php
/**
 * Daily housekeeping (docs_factory/utilities/housekeeping.php): removes only expired
 * generated files, and nothing on a developer machine unless configured.
 *
 *     php docs_factory/tests/housekeeping_test.php
 */

chdir(__DIR__ . '/../..');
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
    require 'docs_factory/config.php';

    $check(($publish_config['cleanup_config']['test_output_days'] ?? null) === (APP_ENV === 'production' ? 60 : 0),
        'limit is 60 days in production and 0 elsewhere');
} finally {
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    housekeepingRemove($sandbox);
}

echo "$pass passed\n";
