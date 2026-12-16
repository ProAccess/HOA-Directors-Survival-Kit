<?php
/**
 * Composition file retention: each publish deletes its own document folder's expired
 * composition working files and reports, and nothing else.
 *
 *     php docs_factory/tests/composition_retention_test.php
 */

chdir(__DIR__ . '/../..');
require_once 'docs_factory/src/CompositionLedger.php';

use HOAKit\CompositionLedger;

$pass = 0;
$check = function (bool $ok, string $label) use (&$pass): void {
    if (!$ok) {
        throw new RuntimeException("FAIL $label");
    }
    $pass++;
    echo "PASS $label\n";
};

$sandbox = sys_get_temp_dir() . '/composition_retention_' . bin2hex(random_bytes(4));
$GLOBALS['path_userfiles'] = $sandbox . '/userfiles/';
$folder = $sandbox . '/userfiles/940437614505CPLAKE/documents/Directors_Handbook';
$work = "$folder/.composition";
$reports = "$folder/reports";
mkdir($work, 0777, true);
mkdir($reports, 0777, true);

$daysAgo = static fn(int $days): int => time() - $days * 86400 - 60;
$make = static function (string $path, int $mtime): void {
    file_put_contents($path, 'x');
    touch($path, $mtime);
};

try {
    // Working files: 30-day limit
    $make("$work/settled_2026-01-01T00-00-00-000-old111.md", $daysAgo(45));
    $make("$work/prescan_2026-01-01T00-00-00-000-old111.json", $daysAgo(45));
    $make("$work/composition_diff_2026-01-01T00-00-00-000-old111.diff", $daysAgo(45));
    $make("$work/progress_2026-01-01T00-00-00-000-old111.json", $daysAgo(45));
    $make("$work/screening_2026-02-01T00-00-00-000-new222.json", $daysAgo(10));
    $make("$work/notes.md", $daysAgo(400));
    // The current run's files are kept even if their timestamps look old
    $make("$work/entries_RUNNOW.json", $daysAgo(400));
    // Reports: 90-day limit
    $make("$reports/Report_Composition-2026-01-01T00-00-00-000-old111.md", $daysAgo(120));
    $make("$reports/Report_Composition_Rewrite_Effects-2026-01-01T00-00-00-000-old111.md", $daysAgo(120));
    $make("$reports/Report_Composition-2026-03-01T00-00-00-000-mid333.md", $daysAgo(45));
    $make("$reports/Board minutes.md", $daysAgo(400));
    // Another document folder is never touched
    mkdir("$sandbox/userfiles/940437614505CPLAKE/documents/Other/.composition", 0777, true);
    $make("$sandbox/userfiles/940437614505CPLAKE/documents/Other/.composition/settled_x.md", $daysAgo(400));
    // A link is never followed or removed
    $outside = "$sandbox/outside.md";
    $make($outside, $daysAgo(400));
    symlink($outside, "$work/settled_link.md");

    $ledger = new CompositionLedger('940437614505CPLAKE', 'Directors_Handbook', 'RUNNOW');
    $deleted = $ledger->pruneExpired(30, 90);
    $left = static fn(string $dir): array => array_values(array_diff(scandir($dir), ['.', '..']));

    $check($deleted === 6, 'six expired files deleted');
    $check($left($work) === ['entries_RUNNOW.json', 'notes.md', 'screening_2026-02-01T00-00-00-000-new222.json', 'settled_link.md'],
        'working files past 30 days removed; newer, current-run, and unrelated files kept');
    $check($left($reports) === ['Board minutes.md', 'Report_Composition-2026-03-01T00-00-00-000-mid333.md'],
        'reports past 90 days removed; newer reports and member documents kept');
    $check(is_file("$sandbox/userfiles/940437614505CPLAKE/documents/Other/.composition/settled_x.md"), 'other document folders untouched');
    $check(is_file($outside) && is_link("$work/settled_link.md"), 'links are neither followed nor removed');

    $make("$work/settled_2026-01-01T00-00-00-000-old444.md", $daysAgo(500));
    $make("$reports/Report_Composition-2026-01-01T00-00-00-000-old444.md", $daysAgo(500));
    $check($ledger->pruneExpired(0, 0) === 0 && is_file("$work/settled_2026-01-01T00-00-00-000-old444.md"), 'zero days keeps everything');
    $check((new CompositionLedger('940437614505CPLAKE', 'Missing_Folder', 'R'))->pruneExpired(30, 90) === 0, 'missing folders are fine');

    require 'docs_factory/config.php';
    $check($composition_retention === ['working_files_days' => 30, 'reports_days' => 90], 'defaults: 30 days for working files, 90 for reports');
} finally {
    exec('rm -rf ' . escapeshellarg($sandbox));
}

echo "$pass passed\n";
