<?php
declare(strict_types=1);
require_once __DIR__ . '/publication_retirement.php';

/** Resolve the receive destination inside the container, never trust the host path. */
function catalogRsyncReceiveCommand(int $author, string $folder, array $serverArguments, string $authorRoot): array
{
    if ($author <= 0 || !isSafeCatalogFolderName($folder) || count($serverArguments) < 3
        || $serverArguments[0] !== '--server' || in_array('--sender', $serverArguments, true)
        || $serverArguments[count($serverArguments) - 2] !== '.') {
        throw new RuntimeException('Invalid template rsync receive request.');
    }
    assertCatalogTemplateWritable($author, $folder);
    $target = catalogRetirementFolder($authorRoot, $author, $folder);
    if (!is_dir(dirname($target)) && !mkdir(dirname($target), 0755, true)) {
        throw new RuntimeException('Unable to prepare template sync parent directory.');
    }
    $serverArguments[count($serverArguments) - 1] = $target . '/';
    return array_merge(['/usr/bin/rsync'], $serverArguments);
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
    require_once __DIR__ . '/../../vendor/autoload.php';
    require_once __DIR__ . '/../config.php';
    try {
        // --rsync-path supplies author/folder; rsync appends its server arguments.
        $author = (int)($argv[1] ?? 0);
        $folder = (string)($argv[2] ?? '');
        $command = catalogRsyncReceiveCommand($author, $folder, array_slice($argv, 3), $path_authorfiles);
        $process = proc_open($command, [0 => STDIN, 1 => STDOUT, 2 => STDERR], $pipes);
        if (!is_resource($process)) throw new RuntimeException('Unable to start template rsync receiver.');
        // The writer's lock outlives the receiver, including its final filesystem flush.
        $code = proc_close($process);
        if ($code !== 0) throw new RuntimeException('Template rsync receiver failed with exit code ' . $code);
        exit(0);
    } catch (Throwable $e) {
        fwrite(STDERR, 'Template sync refused/failed: ' . $e->getMessage() . "\n");
        exit(1);
    }
}
