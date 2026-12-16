<?php

$root = dirname(__DIR__);
$dir = sys_get_temp_dir() . '/hoa-word-svg-' . bin2hex(random_bytes(8));
if (!mkdir($dir, 0700) || !mkdir($dir . '/common', 0700)) {
    throw new RuntimeException('Cannot create Word SVG test directory.');
}
$svg = $dir . '/common/divider.svg';
$png = $dir . '/common/divider.png';
$otherSvg = $dir . '/common/other.svg';
$output = $dir . '/result.docx';
$htmlOutput = $dir . '/html.docx';
file_put_contents($svg, '<svg xmlns="http://www.w3.org/2000/svg" width="100" height="20"><rect width="100" height="20" fill="#448026"/></svg>');
file_put_contents($otherSvg, '<svg xmlns="http://www.w3.org/2000/svg" width="40" height="20"><rect width="40" height="20" fill="#448026"/></svg>');
file_put_contents($png, 'Existing user image');

function log_verbose_msg($message): void {}
function log_debug_msg($message): void {}

try {
    $converter = file_get_contents($root . '/utilities/convert_md.php');
    $prepass = strpos($converter, '// DOCX-only prepass:');
    $start = strpos($converter, '$originalDir = dirname($originalInputPath);', $prepass);
    $end = strpos($converter, 'if ($convertedAny) {', $start);
    if ($prepass === false || $start === false || $end === false) {
        throw new RuntimeException('Cannot locate Word SVG prepass.');
    }
    $originalInputPath = $dir . '/document.Rmd';
    $rsvgBinary = null;
    foreach ([getenv('RSVG_BIN'), '/opt/homebrew/bin/rsvg-convert', '/usr/local/bin/rsvg-convert', '/usr/bin/rsvg-convert'] as $candidate) {
        if ($candidate && is_executable($candidate)) {
            $rsvgBinary = $candidate;
            break;
        }
    }
    if (!$rsvgBinary) throw new RuntimeException('Cannot find rsvg-convert.');
    $palette = ['accent-dark' => '#448026'];
    $fencedExample = "```markdown\n![Example](common/divider.svg){width=100px}\n"
        . "<img src=\"common/divider.svg\" width=\"50px\">\n```\n\n"
        . "> ~~~markdown\n> ![Quote](common/divider.svg)\n> ~~~\n\n"
        . "- Example:\n\n    ```markdown\n    ![List](common/divider.svg)\n    ```\n";
    $contentForDocx = "![Choice](common/divider.svg){width=100px}\n\n"
        . "<img src=\"common/divider.svg\" width=\"50px\">\n\n"
        . "![Other](common/other.svg){width=30px}\n\n" . $fencedExample;
    eval(substr($converter, $start, $end - $start));

    if (!$convertedAny || file_get_contents($png) !== 'Existing user image'
        || file_exists($dir . '/common/other.png')) {
        throw new RuntimeException('Word SVG conversion changed a managed image folder.');
    }
    $staged = glob($docxImageStage . '/*.png');
    if (count($staged) !== 3 || !str_contains($contentForDocx, $docxImageStage)) {
        throw new RuntimeException('Word SVG conversion did not stage all PNGs.');
    }
    if (!str_contains($contentForDocx, $fencedExample)) {
        throw new RuntimeException('Word SVG conversion changed a fenced image example.');
    }
    if (!preg_match('/<img[^>]+>/', $contentForDocx, $htmlImage)) {
        throw new RuntimeException('Word SVG prepass lost the HTML image.');
    }
    foreach ([
        ['markdown', $contentForDocx, $output, 2],
        ['html', $htmlImage[0], $htmlOutput, 1],
    ] as [$format, $input, $destination, $expected]) {
        $process = proc_open([
            getenv('PANDOC_BIN') ?: 'pandoc', '-f', $format, '-t', 'docx',
            '--lua-filter=' . $root . '/gendocs/lua_filters/place-image.lua', '-o', $destination
        ], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, $dir);
        if (!is_resource($process)) throw new RuntimeException('Cannot start Pandoc.');
        fwrite($pipes[0], $input); fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]); fclose($pipes[1]);
        $stderr = stream_get_contents($pipes[2]); fclose($pipes[2]);
        if (proc_close($process) !== 0) throw new RuntimeException("Word conversion failed: $stdout $stderr");
        $zip = new ZipArchive();
        if ($zip->open($destination) !== true) throw new RuntimeException('Cannot read Word output.');
        $media = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if (str_starts_with($name, 'word/media/') && str_ends_with($name, '.png')) {
                $data = $zip->getFromIndex($i);
                if ($data === false || !str_starts_with($data, "\x89PNG\r\n\x1a\n")) {
                    throw new RuntimeException('Word output contains an invalid PNG.');
                }
                $media++;
            }
        }
        $zip->close();
        if ($media !== $expected) throw new RuntimeException("$format Word output has $media PNGs instead of $expected.");
    }
    $contentForDocx = 'A document without images.';
    eval(substr($converter, $start, $end - $start));
    if ($docxImageStage !== null || $contentForDocx !== 'A document without images.') {
        throw new RuntimeException('An image-free document unexpectedly required temporary image storage.');
    }
    $contentForDocx = $fencedExample;
    eval(substr($converter, $start, $end - $start));
    if ($convertedAny || $docxImageStage !== null || $contentForDocx !== $fencedExample) {
        throw new RuntimeException('A fenced SVG example triggered image conversion.');
    }
    echo "PASS Word stages SVG fallbacks and preserves existing shared-folder images\n";
} finally {
    foreach ([$output, $htmlOutput, $png, $svg, $otherSvg] as $file) {
        if (file_exists($file) && !unlink($file)) error_log("Cannot remove test file: $file");
    }
    if (!rmdir($dir . '/common') || !rmdir($dir)) error_log("Cannot remove Word SVG test directory: $dir");
}
