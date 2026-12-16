<?php

$source = file_get_contents(dirname(__DIR__) . '/config.php');
$end = strpos($source, '// Set default timezone');
if ($end === false) {
    throw new RuntimeException('Could not locate environment loader boundary');
}
$fixture = sys_get_temp_dir() . '/hoa-env-test-' . bin2hex(random_bytes(8));
mkdir($fixture . '/docs_factory', 0700, true);
$config = $fixture . '/docs_factory/config.php';
file_put_contents($config, substr($source, 0, $end));
$failures = 0;

try {
    $cases = [
        ['production ignores dotenv', 'production', 'runtime', 'runtime'],
        ['development loads dotenv', 'development', null, 'fixture'],
        ['existing runtime values take precedence', 'development', 'runtime', 'runtime'],
    ];
    foreach ($cases as [$label, $mode, $initial, $expected]) {
        // A directory in place of .env makes any accidental production file read fail.
        if ($mode === 'production') {
            mkdir($fixture . '/.env');
        } else {
            file_put_contents($fixture . '/.env', "HOA_ENV_LOADER_TEST=fixture\n");
        }
        $environment = getenv();
        $environment['APP_ENV'] = $mode;
        unset($environment['HOA_ENV_LOADER_TEST']);
        if ($initial !== null) {
            $environment['HOA_ENV_LOADER_TEST'] = $initial;
        }
        $process = proc_open(
            [PHP_BINARY, '-r', 'require $argv[1]; echo getenv("HOA_ENV_LOADER_TEST");', $config],
            [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']],
            $pipes,
            null,
            $environment
        );
        if (!is_resource($process)) {
            throw new RuntimeException('Could not start environment loader test');
        }
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $status = proc_close($process);
        $ok = $status === 0 && $errors === '' && $output === $expected;
        echo ($ok ? 'PASS ' : 'FAIL ') . $label . "\n";
        if (!$ok) {
            $failures++;
        }
        if (is_dir($fixture . '/.env')) {
            rmdir($fixture . '/.env');
        } else {
            unlink($fixture . '/.env');
        }
    }
} finally {
    if (is_dir($fixture . '/.env')) {
        rmdir($fixture . '/.env');
    } elseif (is_file($fixture . '/.env')) {
        unlink($fixture . '/.env');
    }
    unlink($config);
    rmdir($fixture . '/docs_factory');
    rmdir($fixture);
}
exit($failures === 0 ? 0 : 1);
