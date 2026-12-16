<?php

require_once dirname(__DIR__) . '/utilities/inline_symbol_pdf_header.php';

$gendocs = dirname(__DIR__) . '/gendocs';
$dir = sys_get_temp_dir() . '/hoa pdf header ' . bin2hex(random_bytes(6));
$fonts = $dir . '/fonts/NotoSansSymbols2';
if (!mkdir($fonts, 0700, true)) throw new RuntimeException('Cannot create header test directory.');
$header = null;
try {
    foreach (['inline-symbol-pdf.tex', 'inline-symbol-xelatex.tex'] as $name) {
        if (!symlink($gendocs . '/' . $name, $dir . '/' . $name)) throw new RuntimeException('Cannot link test header.');
    }
    $font = 'NotoSansSymbols2-Regular-pdf-subset.ttf';
    if (!symlink($gendocs . '/fonts/NotoSansSymbols2/' . $font, $fonts . '/' . $font)) {
        throw new RuntimeException('Cannot link test font.');
    }
    $header = createInlineSymbolPdfHeader($dir);
    $source = $dir . '/sample.md';
    $output = $dir . '/sample.pdf';
    if (file_put_contents($source, "Body ☐ ☑.\n") === false) throw new RuntimeException('Cannot write header test source.');
    foreach (['pdflatex', 'xelatex'] as $engine) {
        $stderr = tmpfile();
        $stdout = tmpfile();
        if ($stderr === false || $stdout === false) throw new RuntimeException('Cannot create test logs.');
        $process = proc_open([getenv('PANDOC_BIN') ?: 'pandoc', $source, '-f', 'markdown',
            '--template=' . $gendocs . '/templates/eisvogel.latex', '-V', 'book=true',
            '--lua-filter=' . $gendocs . '/lua_filters/inline-symbol.lua',
            '--include-in-header=' . $header, '--pdf-engine=' . $engine, '-o', $output],
            [['pipe', 'r'], $stdout, $stderr], $pipes);
        if (!is_resource($process)) throw new RuntimeException('Cannot start Pandoc.');
        fclose($pipes[0]);
        $status = proc_close($process);
        rewind($stdout); $out = stream_get_contents($stdout); fclose($stdout);
        rewind($stderr); $err = stream_get_contents($stderr); fclose($stderr);
        if ($status !== 0 || str_contains($err . $out, 'Missing character:')) {
            throw new RuntimeException("$engine header with spaces failed: $err $out");
        }
        echo "PASS $engine loads resources from a path with spaces\n";
    }
    if (!unlink($fonts . '/' . $font)) throw new RuntimeException('Cannot remove test font link.');
    try {
        $unexpectedHeader = createInlineSymbolPdfHeader($dir);
        unlink($unexpectedHeader);
        throw new LogicException('Missing PDF font unexpectedly succeeded.');
    } catch (RuntimeException $error) {
        if (!str_contains($error->getMessage(), 'Cannot read PDF symbol resource')) throw $error;
        echo "PASS missing PDF font reports a configuration error\n";
    }
} finally {
    foreach ([$header, $dir . '/sample.md', $dir . '/sample.pdf',
        $dir . '/inline-symbol-pdf.tex', $dir . '/inline-symbol-xelatex.tex', $fonts . '/NotoSansSymbols2-Regular-pdf-subset.ttf'] as $file) {
        if ($file !== null && (file_exists($file) || is_link($file)) && !unlink($file)) error_log("Cannot remove test file $file.");
    }
    foreach ([$fonts, $dir . '/fonts', $dir] as $path) {
        if (!rmdir($path)) error_log("Cannot remove test directory $path.");
    }
}
