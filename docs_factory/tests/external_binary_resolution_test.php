<?php

require_once dirname(__DIR__) . '/config.php';

function assertBinaryResolution(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$originalPath = getenv('PATH');
$originalOverride = getenv('HOAKIT_TEST_BINARY');
$dir = sys_get_temp_dir() . '/hoakit-binary-test-' . bin2hex(random_bytes(8));
mkdir($dir);
mkdir($dir . '/first');
mkdir($dir . '/second');
$first = $dir . '/first/hoakit-test-tool';
$second = $dir . '/second/hoakit-test-tool';
file_put_contents($first, '#!/bin/sh');
file_put_contents($second, '#!/bin/sh');
chmod($first, 0755);
chmod($second, 0755);

try {
    putenv('PATH=' . $dir . '/first' . PATH_SEPARATOR . $dir . '/second');
    putenv('HOAKIT_TEST_BINARY=' . $second);
    assertBinaryResolution(resolveExternalBinary('HOAKIT_TEST_BINARY', 'hoakit-test-tool', []) === $second,
        'Executable override must take precedence.');
    putenv('HOAKIT_TEST_BINARY=' . $dir . '/missing');
    assertBinaryResolution(resolveExternalBinary('HOAKIT_TEST_BINARY', 'hoakit-test-tool', []) === $first,
        'The first executable on PATH must take precedence over fallbacks.');
    chmod($first, 0644);
    clearstatcache();
    assertBinaryResolution(resolveExternalBinary('HOAKIT_TEST_BINARY', 'hoakit-test-tool', []) === $second,
        'Non-executable PATH entries must be skipped.');
    putenv('PATH=' . $dir . '/missing');
    assertBinaryResolution(resolveExternalBinary('HOAKIT_TEST_BINARY', 'hoakit-test-tool', [$second]) === $second,
        'Known executable fallback must be used when PATH has no match.');
    assertBinaryResolution(resolveExternalBinary('HOAKIT_TEST_BINARY', 'missing-tool', []) === 'missing-tool',
        'A missing executable retains the existing command-name fallback.');
    assertBinaryResolution(findExternalBinaryOnPath('missing-tool') === '', 'Missing PATH lookup is empty.');
    echo "PASS external binary overrides, PATH precedence, fallbacks and missing commands\n";
} finally {
    $originalPath === false ? putenv('PATH') : putenv('PATH=' . $originalPath);
    $originalOverride === false ? putenv('HOAKIT_TEST_BINARY') : putenv('HOAKIT_TEST_BINARY=' . $originalOverride);
    unlink($first);
    unlink($second);
    rmdir($dir . '/first');
    rmdir($dir . '/second');
    rmdir($dir);
}
