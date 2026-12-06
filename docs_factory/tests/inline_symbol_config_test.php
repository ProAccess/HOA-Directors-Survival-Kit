<?php

require_once dirname(__DIR__) . '/src/WordRunSizeResolver.php';
require_once dirname(__DIR__) . '/src/WordSymbolRunStyler.php';
require_once dirname(__DIR__) . '/src/WordSymbolFontEmbedder.php';
require_once dirname(__DIR__) . '/src/WordSymbolPostProcessor.php';

use HOAKit\WordSymbolFontEmbedder;
use HOAKit\WordSymbolPostProcessor;

$base = dirname(__DIR__) . '/gendocs';
$dir = sys_get_temp_dir() . '/hoa-symbol-config-' . bin2hex(random_bytes(8));
if (!mkdir($dir, 0700)) throw new RuntimeException('Cannot create symbol configuration test directory.');
if (!mkdir($dir . '/lua_filters', 0700)) throw new RuntimeException('Cannot create filter test directory.');
$files = ['lua_filters/inline-symbol.lua', 'lua_filters/inline-symbol-syntax.lua', 'inline-symbol-default.json', 'test.docx'];
$run = static function () use ($dir, $base): array {
    $process = proc_open([
        getenv('PANDOC_BIN') ?: 'pandoc', '-f', 'markdown', '-t', 'docx',
        '--lua-filter=' . $dir . '/lua_filters/inline-symbol.lua',
        '--reference-doc=' . $base . '/templates/reference_template.dotx',
        '-o', $dir . '/test.docx'
    ], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, sys_get_temp_dir());
    if (!is_resource($process)) throw new RuntimeException('Cannot start Pandoc.');
    fwrite($pipes[0], "Default ☐; explicit ☑(1.2x); color ☒(c#336699).\n");
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]); fclose($pipes[1]);
    $stderr = stream_get_contents($pipes[2]); fclose($pipes[2]);
    return [proc_close($process), $stdout . $stderr];
};
try {
    foreach (['inline-symbol.lua', 'inline-symbol-syntax.lua'] as $file) {
        if (!copy($base . '/lua_filters/' . $file, $dir . '/lua_filters/' . $file)) throw new RuntimeException("Cannot copy $file.");
    }
    if (file_put_contents($dir . '/inline-symbol-default.json', "1.35\n") === false) {
        throw new RuntimeException('Cannot write test configuration.');
    }
    [$status, $logs] = $run();
    if ($status !== 0) throw new RuntimeException("Pandoc failed: $logs");
    $processor = new WordSymbolPostProcessor(new WordSymbolFontEmbedder(
        $base . '/fonts/NotoSansSymbols2/NotoSansSymbols2-Regular-subset.ttf',
        $base . '/fonts/NotoSansSymbols2/OFL.txt'
    ));
    if ($processor->process($dir . '/test.docx') !== 3) throw new RuntimeException('Missing formatted symbols.');
    $zip = new ZipArchive();
    if ($zip->open($dir . '/test.docx') !== true) throw new RuntimeException('Cannot open test DOCX.');
    $doc = new DOMDocument();
    if (!$doc->loadXML($zip->getFromName('word/document.xml'), LIBXML_NONET)) throw new RuntimeException('Invalid DOCX XML.');
    $xp = new DOMXPath($doc);
    $xp->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
    foreach (['☐' => '32', '☑' => '29', '☒' => '32'] as $glyph => $expected) {
        $actual = $xp->evaluate('string(//w:r[w:t="' . $glyph . '"]/w:rPr/w:sz/@w:val)');
        if ($actual !== $expected) throw new RuntimeException("$glyph expected $expected half-points, got $actual.");
    }
    $zip->close();
    echo "PASS changed standalone setting controls Word defaults but not explicit size\n";
    if (file_put_contents($dir . '/inline-symbol-default.json', "0\n") === false) throw new RuntimeException('Cannot write invalid configuration.');
    [$status, $logs] = $run();
    if ($status === 0 || !str_contains($logs, 'HOA_INLINE_SYMBOL_CONFIG_ERROR:')) {
        throw new RuntimeException("Invalid configuration did not stop Pandoc: $logs");
    }
    echo "PASS invalid standalone setting stops conversion explicitly\n";
} finally {
    foreach ($files as $file) {
        if (file_exists($dir . '/' . $file) && !unlink($dir . '/' . $file)) error_log("Cannot remove test file $file.");
    }
    if (!rmdir($dir . '/lua_filters')) error_log("Cannot remove filter test directory.");
    if (!rmdir($dir)) error_log("Cannot remove test directory $dir.");
}
