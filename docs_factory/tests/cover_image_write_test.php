<?php

require_once dirname(__DIR__) . '/utilities/publication_retirement.php';
$source = file_get_contents(dirname(__DIR__) . '/utilities/compose_cover.php');
$start = strpos($source, '    // Encode before replacing the saved cover');
$end = strpos($source, '    $siblingJpgPath = null;', $start);
if ($start === false || $end === false) throw new RuntimeException('Cannot locate staged cover image writer.');
$writer = substr($source, $start, $end - $start);
$dir = sys_get_temp_dir() . '/cover-image-write-' . bin2hex(random_bytes(8));
mkdir($dir);
function checkImageWrite(bool $ok, string $label): void
{
    if (!$ok) throw new RuntimeException($label);
    echo "PASS $label\n";
}
try {
    foreach (['jpeg', 'png'] as $format) {
        $outExt = $format;
        $outPath = "$dir/cover.$format";
        file_put_contents($outPath, 'previous cover');
        chmod($outPath, 0644);
        $img = new Imagick();
        $img->newImage(40, 60, new ImagickPixel('white'), $format);
        $imgWidth = 40;
        $imgHeight = 60;
        eval($writer);
        $saved = new Imagick($outPath);
        checkImageWrite($saved->getImageWidth() === 40 && $saved->getImageHeight() === 60, "$format replaces old image with valid encoded output");
        checkImageWrite((fileperms($outPath) & 0777) === 0644, "$format retains saved image permissions");
        $saved->clear();
        $before = file_get_contents($outPath);
        $img->clear();
        try {
            eval($writer);
            throw new LogicException('Expected empty image encoding to fail.');
        } catch (RuntimeException $error) {
            checkImageWrite(str_contains($error->getMessage(), 'previously saved image has not been replaced'), "$format encoding failure is actionable");
        }
        checkImageWrite(file_get_contents($outPath) === $before, "$format failed write preserves previous image bytes");
        checkImageWrite(count(glob("$dir/.cover-image-*")) === 0, "$format cleans temporary files after success and failure");
    }
} finally {
    foreach (new FilesystemIterator($dir, FilesystemIterator::SKIP_DOTS) as $file) {
        unlink($file->getPathname());
    }
    rmdir($dir);
}
