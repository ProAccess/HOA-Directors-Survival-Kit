<?php

/**
 * Runs every *_test.php in this folder and reports one total.
 *
 * Deliberately dependency-free. Adding PHPUnit would mean a dev dependency, a vendor tree and
 * a config file before a single assertion ran; these tests need a way to say "this passed" and
 * a non-zero exit code, which is all this provides. If the suite ever outgrows that, swapping
 * in a real framework is a contained change because each test is already a standalone script.
 *
 * Each test is run in its OWN process. One fatal error then fails that test rather than
 * silently ending the whole run, and no test can leave global state behind for the next.
 *
 * Usage:
 *   php docs_factory/tests/run_tests.php
 *   php docs_factory/tests/run_tests.php recheck        (only tests whose name contains it)
 *   composer test   /   npm test
 */

$dir = __DIR__;
$filter = trim((string)($argv[1] ?? ''));

// Two homes on purpose. Tests written for the source-integrity work live here; two older
// ones predate this folder and are referenced by path from the Technical Guide, so they stay
// in utilities/ and are picked up where they are rather than moved out from under those links.
$files = array_merge(
    glob($dir . '/*_test.php') ?: [],
    glob(dirname($dir) . '/utilities/test_*.php') ?: []
);
sort($files);
if ($filter !== '') {
    $files = array_values(array_filter($files, static fn($f) => str_contains(basename($f), $filter)));
}

if (!$files) {
    fwrite(STDERR, $filter === '' ? "No tests found in $dir\n" : "No test matches \"$filter\"\n");
    exit(1);
}

$php = PHP_BINARY;
// No test may spend on the AI excerpt reader by accident: it is on by default and screening a live page would call it.
// A test that exercises it turns it back on with a scripted client. config.php leaves a variable already set alone.
putenv('AI_EXCERPT_READER=off');
$failedFiles = [];
$totalPass = 0;
$totalFail = 0;

foreach ($files as $file) {
    $name = basename($file, '.php');
    $output = [];
    $exitCode = 0;
    exec(escapeshellarg($php) . ' ' . escapeshellarg($file) . ' 2>&1', $output, $exitCode);
    $text = implode("\n", $output);

    // Each test prints its own "N passed, M failed" summary line.
    $pass = 0;
    $fail = 0;
    $noSummary = false;
    if (preg_match('/(\d+)\s+passed,\s+(\d+)\s+failed/', $text, $m)) {
        $pass = (int)$m[1];
        $fail = (int)$m[2];
    } elseif (preg_match_all('/^\s*(PASS|FAIL)\b/mi', $text, $m2)) {
        // The older utilities/ tests print a PASS/FAIL line per check and no total.
        foreach ($m2[1] as $verdict) {
            strtoupper($verdict) === 'PASS' ? $pass++ : $fail++;
        }
    } elseif ($exitCode !== 0) {
        // A test that died before printing a summary is a failure, not a zero.
        $fail = 1;
    } else {
        $noSummary = true;
    }

    $totalPass += $pass;
    $totalFail += $fail;

    // A file that asserts nothing must never report success. Exiting 0 having checked nothing
    // is the most expensive kind of green light: it looks like coverage and is not.
    $assertsNothing = $noSummary || ($pass === 0 && $fail === 0);
    $ok = $exitCode === 0 && $fail === 0 && !$assertsNothing;
    if (!$ok) $failedFiles[] = $name;

    printf(
        "%-28s %s  (%d passed, %d failed)%s\n",
        $name,
        $ok ? ' ok ' : 'FAIL',
        $pass,
        $fail,
        $assertsNothing ? '  <- asserts nothing' : ''
    );

    if ($assertsNothing) {
        printf("      This file checks nothing. A diagnostic probe belongs outside the suite,\n");
        printf("      or it needs assertions - otherwise it reports success for doing no work.\n");
        continue;
    }

    // Only a failing test prints its detail, so a green run stays readable.
    if (!$ok) {
        foreach (explode("\n", $text) as $line) {
            if (str_contains($line, 'FAIL') || str_contains($line, 'Fatal') || str_contains($line, 'Error')) {
                printf("      %s\n", trim($line));
            }
        }
    }
}

printf("\n%d file(s): %d assertion(s) passed, %d failed\n", count($files), $totalPass, $totalFail);
if ($failedFiles) {
    printf("failed: %s\n", implode(', ', $failedFiles));
}
exit($failedFiles ? 1 : 0);
