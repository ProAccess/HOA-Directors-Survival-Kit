<?php
declare(strict_types=1);

require_once __DIR__ . '/publications_manifest.php';

function publicationFirstPageThumbnail(string $entryFile): string
{
    if (basename($entryFile) !== $entryFile || $entryFile === '') {
        throw new InvalidArgumentException('Invalid thumbnail publication filename.');
    }
    return 'examples/' . pathinfo($entryFile, PATHINFO_FILENAME) . '.first-page.jpg';
}

function publicationCoverThumbnail(string $templatePath, string $entryFile): ?string
{
    $yaml = readPublicationDeliveryYaml($templatePath, $entryFile);
    if (($yaml['cover_enabled'] ?? true) === false) return null;
    $cover = $yaml['cover'] ?? [];
    foreach ([$cover['output_svg'] ?? null, $yaml['cover_template'] ?? null,
        $cover['template'] ?? null, $cover['output_jpg'] ?? null,
        $cover['output_png'] ?? null, $cover['output_path'] ?? null] as $value) {
        if (!is_string($value) || $value === '') continue;
        $name = basename(rawurldecode((string)parse_url($value, PHP_URL_PATH)));
        if ($name === '' || preg_match('/[\\\\\x00-\x1f]/', $name) ||
            !in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), ['svg', 'jpg', 'jpeg', 'png'], true)) continue;
        $relative = 'cover/' . $name;
        $root = realpath($templatePath);
        $path = realpath(rtrim($templatePath, '/') . '/' . $relative);
        if ($root && $path && str_starts_with($path, $root . '/') && is_file($path)) return $relative;
    }
    return null;
}

/** SVG images cannot load linked photos in an HTML img; embed template-local raster assets. */
function publicationSvgThumbnail(string $templatePath, string $relative): string
{
    $root = realpath($templatePath);
    $path = realpath(rtrim($templatePath, '/') . '/' . $relative);
    if (!$root || !$path || !str_starts_with($path, $root . '/')) {
        throw new RuntimeException('Cover thumbnail must be inside its template folder.');
    }
    $xml = file_get_contents($path);
    if ($xml === false) throw new RuntimeException('Cannot read cover thumbnail.');
    $document = new DOMDocument();
    $previous = libxml_use_internal_errors(true);
    try {
        if (!$document->loadXML($xml, LIBXML_NONET) || $document->doctype ||
            $document->documentElement?->localName !== 'svg') {
            throw new RuntimeException('Invalid cover SVG thumbnail.');
        }
        foreach ($document->getElementsByTagNameNS('http://www.w3.org/2000/svg', 'image') as $image) {
            $href = $image->getAttribute('href') ?: $image->getAttributeNS('http://www.w3.org/1999/xlink', 'href');
            if ($href === '' || str_starts_with($href, 'data:image/')) continue;
            $urlPath = rawurldecode((string)parse_url($href, PHP_URL_PATH));
            // Published SVGs may still name the author's original images-md URL.
            $imagesOffset = strpos($urlPath, '/images-md/');
            $candidate = $imagesOffset !== false
                ? $root . substr($urlPath, $imagesOffset)
                : dirname($path) . '/' . $urlPath;
            $local = realpath($candidate);
            if (!$local || !str_starts_with($local, $root . '/') || !is_file($local)) {
                throw new RuntimeException('Cover thumbnail has an unavailable linked image.');
            }
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($local);
            if (!in_array($mime, ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true)) {
                throw new RuntimeException('Cover thumbnail linked image must be a raster image.');
            }
            $bytes = file_get_contents($local);
            if ($bytes === false) throw new RuntimeException('Cannot read cover thumbnail linked image.');
            $data = 'data:' . $mime . ';base64,' . base64_encode($bytes);
            $image->setAttribute('href', $data);
            $image->setAttributeNS('http://www.w3.org/1999/xlink', 'xlink:href', $data);
        }
        $serialized = $document->saveXML();
        if ($serialized === false) throw new RuntimeException('Cannot serialize cover thumbnail.');
        return 'data:image/svg+xml;base64,' . base64_encode($serialized);
    } finally {
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
    }
}

function publicationCoverThumbnailSource(string $templatePath, string $templateUrl, string $entryFile): ?string
{
    $cover = publicationCoverThumbnail($templatePath, $entryFile);
    if ($cover !== null) {
        if (strtolower(pathinfo($cover, PATHINFO_EXTENSION)) === 'svg') {
            try {
                return publicationSvgThumbnail($templatePath, $cover);
            } catch (RuntimeException $e) {
                // Saved raster exports can still represent covers with stale SVG photo links.
                error_log('Catalog SVG thumbnail: ' . $entryFile . ': ' . $e->getMessage());
                foreach (['jpg', 'png'] as $extension) {
                    $raster = substr($cover, 0, -3) . $extension;
                    $root = realpath($templatePath);
                    $path = realpath(rtrim($templatePath, '/') . '/' . $raster);
                    if ($root && $path && str_starts_with($path, $root . '/') && is_file($path)) {
                        return rtrim($templateUrl, '/') . '/cover/' . rawurlencode(basename($raster));
                    }
                }
                throw $e;
            }
        }
        return rtrim($templateUrl, '/') . '/cover/' . rawurlencode(basename($cover));
    }
    return null;
}

function publicationCatalogThumbnail(string $templatePath, string $templateUrl, string $entryFile): ?string
{
    $coverError = null;
    try {
        $cover = publicationCoverThumbnailSource($templatePath, $templateUrl, $entryFile);
        if ($cover !== null) return $cover;
    } catch (RuntimeException $e) {
        $coverError = $e;
    }
    $relative = publicationFirstPageThumbnail($entryFile);
    if (!is_file(rtrim($templatePath, '/') . '/' . $relative)) {
        if ($coverError !== null) throw $coverError;
        return null;
    }
    return rtrim($templateUrl, '/') . '/examples/' . rawurlencode(basename($relative));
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
