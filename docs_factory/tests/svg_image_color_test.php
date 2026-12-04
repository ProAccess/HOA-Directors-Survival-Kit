<?php

$root = dirname(__DIR__);
$filter = $root . '/gendocs/lua_filters/place-image.lua';
$dir = sys_get_temp_dir() . '/hoa-svg-color-' . bin2hex(random_bytes(8));
foreach ([$dir, "$dir/common", "$dir/images-md", "$dir/stage"] as $path) {
    if (!mkdir($path, 0700)) throw new RuntimeException("Cannot create $path.");
}
$svg = "$dir/common/divider space.svg";
$original = '<svg xmlns="http://www.w3.org/2000/svg" width="100" height="40">' .
    '<rect x="5" y="5" width="20" height="20" fill="#ff0000"/>' .
    '<path d="M40 5 V25" fill="none" stroke="#ff0000" stroke-width="6"/>' .
    '<rect x="60" y="5" width="20" height="20" fill="#00ff00" opacity=".5"/></svg><!-- end -->';
file_put_contents($svg, $original);
$previousPalette = getenv('HOAKIT_IMAGE_PALETTE');
$previousStage = getenv('HOAKIT_PDF_IMAGE_DIR');
putenv('HOAKIT_IMAGE_PALETTE=accent=#112233;accent-dark=#336699');
putenv("HOAKIT_PDF_IMAGE_DIR=$dir/stage");

function log_verbose_msg($message): void {}
function log_debug_msg($message): void {}
function runSvgCommand(array $command, string $cwd, string $input = ''): void {
    $process = proc_open($command, [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, $cwd);
    if (!is_resource($process)) throw new RuntimeException('Cannot start image test command.');
    fwrite($pipes[0], $input); fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]); fclose($pipes[1]);
    $stderr = stream_get_contents($pipes[2]); fclose($pipes[2]);
    if (proc_close($process) !== 0) throw new RuntimeException("Image test command failed: $stdout $stderr");
}
function assertSvgPixels(string $png, array $color): void {
    $image = imagecreatefrompng($png);
    if (!$image) throw new RuntimeException("Cannot open $png.");
    $width = imagesx($image);
    $height = imagesy($image);
    foreach ([[10, 10, 0], [40, 10, 0], [65, 10, 63]] as [$x, $y, $alpha]) {
        $pixel = imagecolorsforindex($image, imagecolorat($image, (int)($x * $width / 100), (int)($y * $height / 40)));
        foreach (['red', 'green', 'blue'] as $index => $component) {
            if (abs($pixel[$component] - $color[$index]) > 2) {
                throw new RuntimeException("Incorrect $component at ($x,$y): " . json_encode($pixel));
            }
        }
        if (abs($pixel['alpha'] - $alpha) > 2) throw new RuntimeException("Incorrect opacity at ($x,$y).");
    }
    $transparent = imagecolorsforindex($image, imagecolorat($image, (int)(90 * $width / 100), (int)(10 * $height / 40)));
    if ($transparent['alpha'] !== 127) throw new RuntimeException('Transparent background was changed.');
    imagedestroy($image);
}

try {
    $pandoc = getenv('PANDOC_BIN') ?: 'pandoc';
    $rsvg = getenv('RSVG_BIN') ?: '/usr/local/bin/rsvg-convert';
    $markdown = '![](<common/divider space.svg>){width=100px fill=accent-dark}';
    runSvgCommand([$pandoc, '-f', 'markdown', '-t', 'html', '--lua-filter=' . $filter, '-o', "$dir/out.html"], $dir, $markdown);
    $html = file_get_contents("$dir/out.html");
    if (!preg_match("~<img src='([^']+\\.svg)'~", $html, $match)) {
        throw new RuntimeException('HTML did not reference a recolored SVG.');
    }
    $colored = "$dir/" . $match[1];
    runSvgCommand([$rsvg, $colored, '-o', "$dir/stage/html.png"], $dir);
    assertSvgPixels("$dir/stage/html.png", [51, 102, 153]);

    $hexMarkdown = '![](<common/divider space.svg>){width=100px fill=#abc}';
    runSvgCommand([$pandoc, '-f', 'markdown', '-t', 'html', '--lua-filter=' . $filter, '-o', "$dir/out.html"], $dir, $hexMarkdown);
    if (!preg_match("~<img src='([^']+\\.svg)'~", file_get_contents("$dir/out.html"), $hexMatch)) {
        throw new RuntimeException('HTML did not reference the hex-colored SVG.');
    }
    runSvgCommand([$rsvg, "$dir/" . $hexMatch[1], '-o', "$dir/stage/hex.png"], $dir);
    assertSvgPixels("$dir/stage/hex.png", [170, 187, 204]);
    file_put_contents($svg, $original . '<!-- changed source -->');
    runSvgCommand([$pandoc, '-f', 'markdown', '-t', 'html', '--lua-filter=' . $filter, '-o', "$dir/out.html"], $dir, $markdown);
    if (!preg_match("~<img src='([^']+\\.svg)'~", file_get_contents("$dir/out.html"), $changedMatch) ||
        $changedMatch[1] === $match[1]) {
        throw new RuntimeException('HTML reused a recolored asset after its source changed.');
    }
    file_put_contents($svg, $original);

    runSvgCommand([$pandoc, '-f', 'markdown', '-t', 'latex', '--lua-filter=' . $filter, '-o', "$dir/out.tex"], $dir, $markdown);
    $latex = file_get_contents("$dir/out.tex");
    $pdfImages = array_values(array_filter(glob("$dir/stage/*.png"), fn($p) => !in_array(basename($p), ['html.png', 'hex.png'], true)));
    if (count($pdfImages) !== 1 || !str_contains($latex, $pdfImages[0])) {
        throw new RuntimeException('PDF did not reference the staged image.');
    }
    assertSvgPixels($pdfImages[0], [51, 102, 153]);
    file_put_contents("$dir/header.tex", "\\usepackage[export]{adjustbox}\n");
    runSvgCommand([$pandoc, '-f', 'markdown', '-t', 'pdf', '--pdf-engine=pdflatex', '-V', 'graphics',
        '--include-in-header=' . "$dir/header.tex", '--lua-filter=' . $filter, '-o', "$dir/out.pdf"], $dir, $markdown);
    runSvgCommand(['pdftoppm', '-f', '1', '-l', '1', '-singlefile', '-png', '-r', '96',
        "$dir/out.pdf", "$dir/stage/pdf-page"], $dir);
    $pdfPage = imagecreatefrompng("$dir/stage/pdf-page.png");
    $matches = 0;
    for ($y = 0; $y < imagesy($pdfPage); $y++) {
        for ($x = 0; $x < imagesx($pdfPage); $x++) {
            $pixel = imagecolorsforindex($pdfPage, imagecolorat($pdfPage, $x, $y));
            if (abs($pixel['red'] - 51) <= 2 && abs($pixel['green'] - 102) <= 2 &&
                abs($pixel['blue'] - 153) <= 2) $matches++;
        }
    }
    imagedestroy($pdfPage);
    if ($matches < 100) throw new RuntimeException('Published PDF did not contain the requested SVG color.');

    $converter = file_get_contents($root . '/utilities/convert_md.php');
    $prepass = strpos($converter, '// DOCX-only prepass:');
    $start = strpos($converter, '$originalDir = dirname($originalInputPath);', $prepass);
    $end = strpos($converter, 'if ($convertedAny) {', $start);
    if ($prepass === false || $start === false || $end === false) throw new RuntimeException('Cannot locate Word SVG prepass.');
    $originalInputPath = "$dir/document.Rmd";
    $rsvgBinary = $rsvg;
    $palette = ['accent' => '#112233', 'accent-dark' => '#336699'];
    $contentForDocx = "$markdown\n\n![](<common/divider space.svg>){width=100px fill=#aabbcc}\n\n" .
        "![](<common/divider space.svg>){width=100px}\n";
    eval(substr($converter, $start, $end - $start));
    if (!preg_match_all('~!\\[\\]\\(<([^>]+\\.png)>\\)~', $contentForDocx, $wordImages) || count($wordImages[1]) !== 3) {
        throw new RuntimeException('Word did not stage all three SVG variants: ' . $contentForDocx);
    }
    assertSvgPixels($wordImages[1][0], [51, 102, 153]);
    assertSvgPixels($wordImages[1][1], [170, 187, 204]);
    $wordOriginal = imagecreatefrompng($wordImages[1][2]);
    $pixel = imagecolorsforindex($wordOriginal, imagecolorat($wordOriginal, 30, 30));
    if ($pixel['red'] < 250 || $pixel['green'] > 2 || $pixel['blue'] > 2) {
        throw new RuntimeException('Word changed the original SVG color without an explicit fill.');
    }
    imagedestroy($wordOriginal);
    runSvgCommand([$pandoc, '-f', 'markdown', '-t', 'docx', '--lua-filter=' . $filter,
        '-o', "$dir/out.docx"], $dir, $contentForDocx);
    $zip = new ZipArchive();
    if ($zip->open("$dir/out.docx") !== true) throw new RuntimeException('Cannot open Word output.');
    $wordColors = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = $zip->getNameIndex($i);
        if (!str_starts_with($name, 'word/media/') || !str_ends_with($name, '.png')) continue;
        $data = $zip->getFromIndex($i);
        file_put_contents("$dir/stage/word-$i.png", $data);
        $image = imagecreatefromstring($data);
        $pixel = imagecolorsforindex($image, imagecolorat($image, (int)(imagesx($image) / 10), (int)(imagesy($image) / 4)));
        $wordColors[] = [$pixel['red'], $pixel['green'], $pixel['blue']];
        imagedestroy($image);
    }
    $zip->close();
    foreach ([[51, 102, 153], [170, 187, 204], [255, 0, 0]] as $expected) {
        if (!in_array($expected, $wordColors, true)) throw new RuntimeException('Published Word output lost an SVG color.');
    }
    if (file_get_contents($svg) !== $original || count(scandir("$dir/common")) !== 3) {
        throw new RuntimeException('Publishing changed the shared SVG or its folder.');
    }
    echo "PASS HTML, PDF and Word SVG accent/hex colors, stroke, opacity, original color and shared assets\n";
} finally {
    $previousPalette === false ? putenv('HOAKIT_IMAGE_PALETTE') : putenv('HOAKIT_IMAGE_PALETTE=' . $previousPalette);
    $previousStage === false ? putenv('HOAKIT_PDF_IMAGE_DIR') : putenv('HOAKIT_PDF_IMAGE_DIR=' . $previousStage);
    foreach (glob("$dir/stage/*") ?: [] as $file) unlink($file);
    foreach (glob("$dir/images-md/*") ?: [] as $file) unlink($file);
    foreach (["$dir/out.html", "$dir/out.tex", "$dir/out.pdf", "$dir/out.docx", "$dir/header.tex", $svg] as $file) if (is_file($file)) unlink($file);
    foreach (["$dir/stage", "$dir/images-md", "$dir/common", $dir] as $path) rmdir($path);
}
