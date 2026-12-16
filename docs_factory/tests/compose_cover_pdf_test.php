<?php

require_once dirname(__DIR__) . '/utilities/publication_retirement.php';
require_once dirname(__DIR__) . '/utilities/cover_pdf_svg.php';
$path_authorfiles = dirname(__DIR__) . '/authorfiles';

// Exercise the actual composition block that writes the Cover Builder's downloadable PDF.
$source = file_get_contents(dirname(__DIR__) . '/utilities/compose_cover.php');
$start = strpos($source, '// Generate PDF from vector artwork before considering raster fallback.');
$end = strpos($source, '$img->clear();', $start);
if ($start === false || $end === false) {
    throw new RuntimeException('Cannot locate cover PDF generation block');
}
$generatePdf = substr($source, $start, $end - $start);
$localizeStart = strpos($source, '// Prefer the final saved SVG in /cover/');
$localizeEnd = strpos($source, '// Generate PDF from vector artwork before considering raster fallback.', $localizeStart);
$helperStart = strpos($source, 'function localize_svg_image_hrefs(');
$helperEnd = strpos($source, '// Helper: rewrite saved SVG background image hrefs', $helperStart);
if ($localizeStart === false || $localizeEnd === false || $helperStart === false || $helperEnd === false) {
    throw new RuntimeException('Cannot locate SVG localization logic.');
}
$localizePdf = substr($source, $localizeStart, $localizeEnd - $localizeStart);
eval(substr($source, $helperStart, $helperEnd - $helperStart));
$rewriteStart = strpos($source, 'function rewrite_saved_svg_background_href(');
$rewriteEnd = strpos($source, '// Helper: wrap text to width', $rewriteStart);
if ($rewriteStart === false || $rewriteEnd === false) throw new RuntimeException('Cannot locate photo URL writer.');
eval(substr($source, $rewriteStart, $rewriteEnd - $rewriteStart));
$url_base = 'https://test.invalid/docs_factory/';
$utilities_segment = 'utilities/';

function find_ghostscript()
{
    return trim((string) shell_exec('command -v gs'));
}

function runCoverPdfCommand(array $command): string
{
    $process = proc_open($command, [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
    if (!is_resource($process)) throw new RuntimeException('Cannot start validation command');
    fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    if (proc_close($process) !== 0) throw new RuntimeException($err);
    return $out;
}

function checkCoverPdf(bool $ok, string $label): void
{
    if (!$ok) throw new RuntimeException($label);
    echo "PASS $label\n";
}

$dir = sys_get_temp_dir() . '/compose-cover-pdf-' . bin2hex(random_bytes(8));
mkdir($dir);
$pdfDir = $dir;
$pdfName = 'cover.pdf';
$pdfUrlBase = '/cover/';
$pdfSourceForVector = $dir . '/cover.svg';
$pdfTempLocalizedSvg = null;
$rsvgBin = trim((string) shell_exec('command -v rsvg-convert'));
$outPath = $dir . '/cover.jpg';
$ppi = 96;
$pdfPath = null;
$pdfUrl = null;
try {
    $photo = new Imagick();
    $photo->newImage(50, 50, new ImagickPixel('blue'), 'png');
    $photo->writeImage($dir . '/photo.png');
    $photo->clear();
    file_put_contents($pdfSourceForVector,
        '<svg xmlns="http://www.w3.org/2000/svg" width="612" height="792" viewBox="0 0 612 792">'
        . '<rect width="612" height="792" fill="white"/>'
        . '<text x="30" y="80" font-size="24">DOWNLOAD VECTOR COVER</text>'
        . '<image href="photo.png" x="30" y="120" width="50" height="50"/></svg>');
    runCoverPdfCommand([$rsvgBin, '-f', 'png', '-o', $dir . '/cover.png', $pdfSourceForVector]);
    $raster = new Imagick($dir . '/cover.png');
    $raster->setImageFormat('jpeg');
    $raster->writeImage($outPath);
    $raster->clear();

    eval($generatePdf);
    checkCoverPdf($pdfPath === $dir . '/cover.pdf' && $pdfUrl === '/cover/cover.pdf', 'composition exposes generated PDF for download');
    $text = runCoverPdfCommand(['pdftotext', $pdfPath, '-']);
    checkCoverPdf(str_contains($text, 'DOWNLOAD VECTOR COVER'), 'downloadable PDF retains selectable vector text despite existing JPEG');
    $images = runCoverPdfCommand(['pdfimages', '-list', $pdfPath]);
    checkCoverPdf((bool) preg_match('/image\s+50\s+50/', $images), 'photo survives vector PDF generation');
    checkCoverPdf(!preg_match('/image\s+612\s+792/', $images), 'PDF does not contain a full-page raster of the cover');
    $info = runCoverPdfCommand(['pdfinfo', $pdfPath]);
    checkCoverPdf((bool) preg_match('/Page size:\s+612 x 792 pts/', $info), 'downloaded cover uses letter page size');
    $svgPath = $pdfSourceForVector;
    $pdfSvgSourcePath = null;
    $isAuthorMode = true;
    $authorId = $userId = 1;
    $authorfiles_segment = $userfiles_segment = $path_userfiles = $path_gendocs_abs = '';
    $path_cover_templates_global = $url_cover_templates_global = '';
    eval($localizePdf);
    $localizedPath = $pdfTempLocalizedSvg;
    $pdfPath = $pdfUrl = null;
    eval($generatePdf);
    $images = runCoverPdfCommand(['pdfimages', '-list', $pdfPath]);
    checkCoverPdf($localizedPath && !file_exists($localizedPath) && (bool) preg_match('/image\s+50\s+50/', $images),
        'localized linked photo renders and its temporary SVG is removed');
    $pdfSourceForVector = $svgPath;
    $pdfTempLocalizedSvg = null;
    foreach ([
        ['viewBox="0 0 595.3 841.9"', '595.3 x 841.9'],
        ['width="5in" height="7in" viewBox="0 0 500 700"', '360 x 504'],
    ] as [$attributes, $expected]) {
        file_put_contents($pdfSourceForVector, '<svg xmlns="http://www.w3.org/2000/svg" ' . $attributes
            . '><text x="30" y="80">CUSTOM COVER</text></svg>');
        $pdfPath = $pdfUrl = null;
        eval($generatePdf);
        $info = runCoverPdfCommand(['pdfinfo', $pdfPath]);
        checkCoverPdf(str_contains($info, 'Page size:       ' . $expected . ' pts'),
            'downloaded cover preserves non-Letter physical dimensions');
    }
    $oldPdf = hash_file('sha256', $dir . '/cover.pdf');
    file_put_contents($pdfSourceForVector, '<svg xmlns="http://www.w3.org/2000/svg" width="5in" height="100"/>');
    $pdfPath = $pdfUrl = null;
    $rejected = false;
    try {
        eval($generatePdf);
    } catch (RuntimeException $error) {
        $rejected = str_contains($error->getMessage(), 'both specify physical units');
    }
    checkCoverPdf($rejected && hash_file('sha256', $dir . '/cover.pdf') === $oldPdf,
        'invalid dimensions report an error and preserve the previous downloadable PDF');
    $pdfTempLocalizedSvg = $dir . '/localized-svg';
    file_put_contents($pdfTempLocalizedSvg, '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 612 792"/>');
    $pdfSourceForVector = $pdfTempLocalizedSvg;
    $originalRsvg = $rsvgBin;
    $rsvgBin = '/usr/bin/false';
    $failed = false;
    try {
        eval($generatePdf);
    } catch (RuntimeException $error) {
        $failed = str_contains($error->getMessage(), 'could not be rendered');
    }
    $rsvgBin = $originalRsvg;
    checkCoverPdf($failed && hash_file('sha256', $dir . '/cover.pdf') === $oldPdf && !file_exists($pdfTempLocalizedSvg),
        'failed rendering preserves the previous PDF and cleans localized artwork');

    $persistStart = strpos($source, '// Persist merged SVG alongside the bitmap');
    $persistEnd = strpos($source, '// Generate a vector-preserving PDF', $persistStart);
    if ($persistStart === false || $persistEnd === false) throw new RuntimeException('Cannot locate SVG persistence block.');
    $persistSvg = substr($source, $persistStart, $persistEnd - $persistStart);
    $payload = ['portable_svg' => true];
    $coverDir = $outputDir = $dir;
    $coverUrlBase = $outputUrlBase = '/cover/';
    $outputName = 'portable.png';
    $photoServedUrl = 'https://original-author.invalid/photo.png';
    $photoRelativePath = $photoLocalPath = $bgPhotoPathOrUrl = null;
    $mergedSvg = '<svg xmlns="http://www.w3.org/2000/svg"><image id="photo-1" x="59.1421" y="-36.6087"'
        . ' width="553.392" height="829.44" preserveAspectRatio="xMidYMid meet" href="https://original-author.invalid/photo.png"/></svg>';
    $mergedSvgForRaster = str_replace($photoServedUrl,
        'data:image/png;base64,' . base64_encode(file_get_contents($dir . '/photo.png')), $mergedSvg);
    eval($persistSvg);
    $portable = file_get_contents($dir . '/portable.svg');
    checkCoverPdf(str_contains($portable, 'data:image/png;base64,') && !str_contains($portable, 'original-author.invalid'),
        'portable SVG stores embedded artwork rather than original author URLs');
    $portableDoc = new DOMDocument();
    $portableDoc->loadXML($portable);
    checkCoverPdf($portableDoc->getElementsByTagName('image')->item(0)->getAttribute('x') === '59.1421' &&
        $portableDoc->getElementsByTagName('image')->item(0)->getAttribute('preserveAspectRatio') === 'xMidYMid meet',
        'persisted portable cover preserves the photo offset and fitting mode');
    $mergedSvgForRaster = $mergedSvg;
    $photoServedUrl = 'data:image/png;base64,' . base64_encode(file_get_contents($dir . '/photo.png'));
    $portableFailure = false;
    try {
        eval($persistSvg);
    } catch (RuntimeException $error) {
        $portableFailure = str_contains($error->getMessage(), 'could not be embedded');
    }
    checkCoverPdf($portableFailure, 'portable export rejects unresolved images explicitly');
    checkCoverPdf(file_get_contents($dir . '/portable.svg') === $portable,
        'invalid portable artwork cannot replace the last valid SVG');

    $mergedSvg = '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="612" height="792" viewBox="0 0 612 792">'
        . '<defs><clipPath id="frame"><path d="M0 792L612 0V792Z"/></clipPath></defs>'
        . '<rect width="612" height="792" fill="white"/><g clip-path="url(#frame)">'
        . '<image id="photo-1" x="59.1421" y="-36.6087" width="553.392" height="829.44"'
        . ' preserveAspectRatio="xMidYMid meet" href="data:image/png;base64,'
        . base64_encode(file_get_contents($dir . '/photo.png')) . '"/></g></svg>';
    $mergedSvgForRaster = $mergedSvg;
    file_put_contents($dir . '/cover.svg', $mergedSvg);
    runCoverPdfCommand([$rsvgBin, '-f', 'png', '-o', $dir . '/cover.png', $dir . '/cover.svg']);
    $before = new Imagick($dir . '/cover.png');
    foreach ([false, true] as $portableMode) {
        $payload['portable_svg'] = $portableMode;
        eval($persistSvg);
        runCoverPdfCommand([$rsvgBin, '-f', 'png', '-o', $dir . '/photo-check.png', $dir . '/portable.svg']);
        $after = new Imagick($dir . '/photo-check.png');
        checkCoverPdf($before->getImageSignature() === $after->getImageSignature(),
            ($portableMode ? 'Portable' : 'Front') . ' saved SVG renders pixel-identically to the original photo layout');
        $after->clear();
    }
    $before->clear();

    $pdfSourceForVector = null;
    $pdfPath = $pdfUrl = null;
    eval($generatePdf);
    checkCoverPdf(is_file($pdfPath), 'raster-only covers still generate a downloadable PDF');
    checkCoverPdf(trim(runCoverPdfCommand(['pdftotext', $pdfPath, '-']), " \t\r\n\f") === '', 'raster fallback replaces previous vector PDF');
} finally {
    foreach (['photo.png', 'cover.svg', 'cover.png', 'cover.jpg', 'cover.pdf', 'portable.svg', 'photo-check.png'] as $name) {
        if (is_file($dir . '/' . $name)) unlink($dir . '/' . $name);
    }
    rmdir($dir);
}
