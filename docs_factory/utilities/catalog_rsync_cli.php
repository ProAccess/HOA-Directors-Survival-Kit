<?php
declare(strict_types=1);
require_once __DIR__ . '/publication_retirement.php';

/** Resolve the receive destination inside the container, never trust the host path. */
function catalogRsyncReceiveCommand(int $author, string $folder, array $serverArguments, string $authorRoot, ?string $templateGuard = null): array
{
    if ($author <= 0 || !isSafeCatalogFolderName($folder) || count($serverArguments) < 3
        || $serverArguments[0] !== '--server' || in_array('--sender', $serverArguments, true)
        || $serverArguments[count($serverArguments) - 2] !== '.') {
        throw new RuntimeException('Invalid template rsync receive request.');
    }
    if ($templateGuard !== null) {
        if ($folder !== 'common_content' || !isSafeCatalogFolderName($templateGuard) || $templateGuard === 'common_content') {
            throw new RuntimeException('Invalid shared content sync request.');
        }
        assertCatalogTemplateWritable($author, $templateGuard);
        catalogRetirementFolder($authorRoot, $author, $templateGuard);
    }
    assertCatalogTemplateWritable($author, $folder);
    $target = catalogRetirementFolder($authorRoot, $author, $folder);
    if ($templateGuard !== null) {
        require_once __DIR__ . '/shared_content.php';
        sharedContentFiles($target);
    }
    if (!is_dir(dirname($target)) && !mkdir(dirname($target), 0755, true)) {
        throw new RuntimeException('Unable to prepare template sync parent directory.');
    }
    $serverArguments[count($serverArguments) - 1] = $target . '/';
    return array_merge(['/usr/bin/rsync'], $serverArguments);
}

function catalogRsyncReceive(int $author, string $folder, array $arguments, string $authorRoot, ?string $templateGuard = null): void
{
    $command = catalogRsyncReceiveCommand($author, $folder, $arguments, $authorRoot, $templateGuard);
    $libraryPath = $templateGuard !== null ? catalogRetirementFolder($authorRoot, $author, $folder) : null;
    $before = $libraryPath !== null ? sharedContentFiles($libraryPath) : [];
    $templatePath = $libraryPath === null ? catalogRetirementFolder($authorRoot, $author, $folder) : null;
    if ($templatePath !== null) require_once __DIR__ . '/shared_content.php';
    $copiesBefore = $templatePath !== null ? sharedContentFiles($templatePath . '/common') : [];
    $process = proc_open($command, [0 => STDIN, 1 => STDOUT, 2 => STDERR], $pipes);
    if (!is_resource($process)) throw new RuntimeException('Unable to start template rsync receiver.');
    // The writer's lock outlives the receiver, including its final filesystem flush.
    $code = proc_close($process);
    if ($templatePath !== null && is_dir($templatePath)
        && $copiesBefore !== sharedContentFiles($templatePath . '/common')) {
        sharedContentReviewChanged($templatePath);
    }
    if ($libraryPath !== null) {
        $templatesRoot = dirname($libraryPath);
        foreach (sharedContentFiles($libraryPath) as $path => $hash) {
            if (($before[$path] ?? null) === $hash) continue;
            $result = sharedContentPropagate($templatesRoot, $path,
                static fn(string $name) => assertCatalogTemplateWritable($author, $name));
            foreach ($result['updated'] as $name) {
                fwrite(STDERR, "Shared content updated in {$name}: {$path}; retest and rebuild before publishing.\n");
            }
            foreach ($result['skipped'] as $item) {
                fwrite(STDERR, "Shared content not updated in {$item['template']}: {$path}: {$item['reason']}\n");
            }
        }
    }
    if ($code !== 0) throw new RuntimeException('Template rsync receiver failed with exit code ' . $code);
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
    require_once __DIR__ . '/../../vendor/autoload.php';
    require_once __DIR__ . '/../config.php';
    try {
        $author = (int)($argv[1] ?? 0);
        $folder = (string)($argv[2] ?? '');
        $offset = 3;
        $templateGuard = null;
        if (($argv[$offset] ?? '') === '--for-template') {
            $templateGuard = (string)($argv[$offset + 1] ?? '');
            $offset += 2;
        }
        catalogRsyncReceive($author, $folder, array_slice($argv, $offset), $path_authorfiles, $templateGuard);
        exit(0);
    } catch (Throwable $e) {
        fwrite(STDERR, 'Template sync refused/failed: ' . $e->getMessage() . "\n");
        exit(1);
    }
}
