<?php

$root = dirname(__DIR__);
$filter = $root . '/gendocs/lua_filters/place-image.lua';
$dir = sys_get_temp_dir() . '/hoakit-svg-test-' . bin2hex(random_bytes(6));
mkdir($dir);
mkdir($dir . '/common');
mkdir($dir . '/stage');
$svg = $dir . '/common/divider with space.svg';
file_put_contents($svg, '<svg xmlns="http://www.w3.org/2000/svg" width="100" height="20"><rect width="100" height="20" fill="#448026"/></svg>');
$oldStage = getenv('HOAKIT_PDF_IMAGE_DIR');
putenv('HOAKIT_PDF_IMAGE_DIR=' . $dir . '/stage');

try {
    $markdown = $dir . '/input.md';
    file_put_contents($markdown, "![](<common/divider with space.svg>){width=100px}\n");
    $command = [getenv('PANDOC_BIN') ?: 'pandoc', $markdown, '-f', 'markdown', '-t', 'latex',
        '--lua-filter=' . $filter, '-o', $dir . '/out.tex'];
    $process = proc_open($command, [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, $dir);
    if (!is_resource($process)) throw new RuntimeException('Cannot start Pandoc.');
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    if (proc_close($process) !== 0) throw new RuntimeException("Pandoc failed: $stdout $stderr");
    $latex = file_get_contents($dir . '/out.tex');
    $images = glob($dir . '/stage/*.png');
    if (count($images) !== 1 || !str_contains($latex, $images[0]) ||
        !str_starts_with(file_get_contents($images[0]), "\x89PNG\r\n\x1a\n") ||
        file_exists($dir . '/common/divider with space.png')) {
        throw new RuntimeException('Uncolored shared SVG was not safely converted to a staged PNG.');
    }
    echo "PASS shared SVG without fill converts for LaTeX without changing managed content\n";
} finally {
    $oldStage === false ? putenv('HOAKIT_PDF_IMAGE_DIR') : putenv('HOAKIT_PDF_IMAGE_DIR=' . $oldStage);
    foreach (glob($dir . '/stage/*') ?: [] as $file) unlink($file);
    foreach ([$dir . '/out.tex', $dir . '/input.md', $svg] as $file) if (is_file($file)) unlink($file);
    rmdir($dir . '/stage');
    rmdir($dir . '/common');
    rmdir($dir);
}
