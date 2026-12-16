<?php
declare(strict_types=1);

$source = file_get_contents(dirname(__DIR__) . '/utilities/file_functions.php');
$start = strpos($source, 'function isCopyableTemplateEntry(');
$end = strpos($source, '// Add helper function to delete directory', $start);
if ($start === false || $end === false) throw new RuntimeException('Cannot find template transfer functions.');
eval(str_replace('__DIR__', var_export(dirname(__DIR__) . '/utilities', true),
    substr($source, $start, $end - $start)));

$root = sys_get_temp_dir() . '/hoa-template-transfer-' . bin2hex(random_bytes(8));
$sourceDir = $root . '/source';
mkdir($sourceDir . '/examples/nested', 0700, true);
mkdir($sourceDir . '/assets/examples', 0700, true);
file_put_contents($sourceDir . '/Guide.md', '{assn_name}');
file_put_contents($sourceDir . '/examples/nested/sample.pdf', 'test profile example');
file_put_contents($sourceDir . '/assets/examples/required.svg', 'required asset');
try {
    copyDirectory($sourceDir, $root . '/document', true);
    if (file_exists($root . '/document/examples') ||
        file_get_contents($root . '/document/Guide.md') !== '{assn_name}' ||
        file_get_contents($root . '/document/assets/examples/required.svg') !== 'required asset') {
        throw new RuntimeException('Document transfer must omit only the catalog examples folder.');
    }
    copyDirectory($sourceDir, $root . '/ordinary');
    if (file_get_contents($root . '/ordinary/examples/nested/sample.pdf') !== 'test profile example' ||
        file_get_contents($sourceDir . '/examples/nested/sample.pdf') !== 'test profile example') {
        throw new RuntimeException('Ordinary transfers and the original catalog examples must remain unchanged.');
    }
    echo "PASS catalog examples remain in the catalog and are excluded from user documents\n";
} finally {
    if (is_dir($root)) {
        $entries = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($entries as $entry) {
            $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
        }
        rmdir($root);
    }
}
