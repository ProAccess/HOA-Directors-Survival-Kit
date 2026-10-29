<?php

// Exercise the actual composition block that writes the Cover Builder's downloadable PDF.
$source = file_get_contents(dirname(__DIR__) . '/utilities/compose_cover.php');
$start = strpos($source, '// Generate PDF from vector artwork before considering raster fallback.');
$end = strpos($source, '$img->clear();', $start);
if ($start === false || $end === false) {
    throw new RuntimeException('Cannot locate cover PDF generation block');
}
$generatePdf = substr($source, $start, $end - $start);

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

    $pdfSourceForVector = null;
    $pdfPath = $pdfUrl = null;
    eval($generatePdf);
    checkCoverPdf(is_file($pdfPath), 'raster-only covers still generate a downloadable PDF');
    checkCoverPdf(trim(runCoverPdfCommand(['pdftotext', $pdfPath, '-']), " \t\r\n\f") === '', 'raster fallback replaces previous vector PDF');
} finally {
    foreach (['photo.png', 'cover.svg', 'cover.png', 'cover.jpg', 'cover.pdf'] as $name) {
        if (is_file($dir . '/' . $name)) unlink($dir . '/' . $name);
    }
    rmdir($dir);
}
