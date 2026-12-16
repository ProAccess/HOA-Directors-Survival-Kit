<?php
declare(strict_types=1);

require_once __DIR__ . '/publications_manifest.php';

function publicationFirstPageThumbnail(string $entryFile): string
{
    if (basename($entryFile) !== $entryFile || $entryFile === '') {
        throw new InvalidArgumentException('Invalid thumbnail publication filename.');
    }
    return 'examples/' . pathinfo($entryFile, PATHINFO_FILENAME) . '.example-first-page.jpg';
}

function publicationCatalogThumbnail(string $templatePath, string $templateUrl, string $entryFile): ?string
{
    $relative = publicationFirstPageThumbnail($entryFile);
    $pdf = rtrim($templatePath, '/') . '/examples/' . pathinfo($entryFile, PATHINFO_FILENAME) . '.pdf';
    $thumbnail = rtrim($templatePath, '/') . '/' . $relative;
    if (!is_file($pdf) || !is_file($thumbnail)) {
        return null;
    }
    $hash = hash_file('sha256', $thumbnail);
    if ($hash === false) throw new RuntimeException('Cannot read catalog thumbnail.');
    return rtrim($templateUrl, '/') . '/examples/' . rawurlencode(basename($relative)) . '?v=' . $hash;
}

function createPublicationFirstPageThumbnail(string $pdf, string $destination): void
{
    if (!is_file($pdf)) throw new RuntimeException('Publish a PDF example to create a first-page catalog thumbnail.');
    $binary = defined('PDFTOPPM_BIN') ? PDFTOPPM_BIN : 'pdftoppm';
    $temporary = tempnam(dirname($destination), '.page-thumbnail-');
    if ($temporary === false) throw new RuntimeException('Cannot create temporary catalog thumbnail.');
    $jpeg = $temporary . '.jpg';
    try {
        $process = proc_open([$binary, '-f', '1', '-l', '1', '-singlefile', '-scale-to-x', '200',
            '-scale-to-y', '-1', '-jpeg', $pdf, $temporary],
            [0 => ['pipe', 'r'], 1 => ['file', $temporary, 'a'], 2 => ['file', $temporary, 'a']], $pipes);
        if (!is_resource($process)) throw new RuntimeException('Cannot start pdftoppm for the catalog thumbnail.');
        fclose($pipes[0]);
        $deadline = microtime(true) + 30;
        do {
            $state = proc_get_status($process);
            if (!$state['running']) break;
            usleep(50000);
        } while (microtime(true) < $deadline);
        if ($state['running']) {
            proc_terminate($process, 9);
            proc_close($process);
            throw new RuntimeException('First-page catalog thumbnail rendering timed out.');
        }
        $closedStatus = proc_close($process);
        $status = $state['exitcode'] >= 0 ? $state['exitcode'] : $closedStatus;
        $size = is_file($jpeg) ? getimagesize($jpeg) : false;
        if ($status !== 0 || !$size || $size[0] !== 200 || $size[2] !== IMAGETYPE_JPEG) {
            $details = file_get_contents($temporary);
            throw new RuntimeException('Cannot render first-page catalog thumbnail: ' . trim((string)$details));
        }
        if (!rename($jpeg, $destination)) throw new RuntimeException('Cannot save first-page catalog thumbnail.');
    } finally {
        if (is_file($temporary)) unlink($temporary);
        if (is_file($jpeg)) unlink($jpeg);
    }
}
