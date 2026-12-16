<?php

require_once dirname(__DIR__) . '/src/WordRunSizeResolver.php';
require_once dirname(__DIR__) . '/src/WordSymbolRunStyler.php';
require_once dirname(__DIR__) . '/src/WordSymbolFontEmbedder.php';
require_once dirname(__DIR__) . '/src/WordSymbolPostProcessor.php';
require_once dirname(__DIR__) . '/utilities/conversion_errors.php';

use HOAKit\WordSymbolFontEmbedder;
use HOAKit\WordSymbolPostProcessor;

$base = dirname(__DIR__) . '/gendocs';
$tmp = tempnam(sys_get_temp_dir(), 'hoa-rmarkdown-symbol-');
if ($tmp === false) throw new RuntimeException('Cannot create R Markdown test file.');
$input = $tmp . '.Rmd';
$output = $tmp . '.docx';
if (!rename($tmp, $input)) throw new RuntimeException('Cannot name R Markdown test file.');
$filters = ['chapter-links.lua', 'inline-symbol.lua', 'place-image.lua', 'makeup.lua', 'sectionator.lua', 'index.lua'];
$args = array_map(static fn(string $name): string => '--lua-filter=' . $base . '/lua_filters/' . $name, $filters);
$rString = static fn(string $s): string => json_encode($s, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
$expression = 'rmarkdown::render(' . $rString($input) . ', output_format = rmarkdown::word_document(reference_docx = '
    . $rString($base . '/templates/reference_template.dotx') . ', pandoc_args = c('
    . implode(', ', array_map($rString, $args)) . ')), quiet = TRUE)';
$run = static function () use ($expression): array {
    $process = proc_open(['Rscript', '--vanilla', '-e', $expression], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
    if (!is_resource($process)) throw new RuntimeException('Cannot start R Markdown.');
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]); fclose($pipes[1]);
    $stderr = stream_get_contents($pipes[2]); fclose($pipes[2]);
    return [proc_close($process), $stdout . "\n" . $stderr];
};
try {
    if (file_put_contents($input, "---\ntitle: Symbol test\n---\n\n[Vote ☑(1.3)](https://example.com) and `☐(1.3)` {style size=14pt}\n") === false) {
        throw new RuntimeException('Cannot write R Markdown test input.');
    }
    [$status, $logs] = $run();
    if ($status !== 0) throw new RuntimeException("R Markdown conversion failed: $logs");
    $processor = new WordSymbolPostProcessor(new WordSymbolFontEmbedder(
        $base . '/fonts/NotoSansSymbols2/NotoSansSymbols2-Regular-subset.ttf', $base . '/fonts/NotoSansSymbols2/OFL.txt'
    ));
    if ($processor->process($output) !== 1) throw new RuntimeException('R Markdown symbol was not processed.');
    $zip = new ZipArchive();
    if ($zip->open($output) !== true) throw new RuntimeException('Cannot open R Markdown output.');
    $doc = new DOMDocument();
    if (!$doc->loadXML($zip->getFromName('word/document.xml'), LIBXML_NONET)) throw new RuntimeException('Invalid R Markdown Word XML.');
    $xp = new DOMXPath($doc);
    $xp->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
    $ok = $xp->query('//w:hyperlink/w:r[w:t="☑"]/w:rPr/w:sz[@w:val="36"]')->length === 1
        && str_contains($zip->getFromName('word/_rels/document.xml.rels'), 'https://example.com')
        && $xp->query('//w:r[w:t="☐(1.3)"]/w:rPr/w:rStyle[@w:val="VerbatimChar"]')->length === 1;
    $zip->close();
    if (!$ok) throw new RuntimeException('R Markdown output lost symbol formatting, link, or inline code.');
    echo "PASS R Markdown full filter sequence preserves styled hyperlink and code\n";

    file_put_contents($input, "---\ntitle: Symbol test\n---\n\nInvalid ☐(s0)\n");
    [$status, $logs] = $run();
    if ($status === 0 || !isInlineSymbolConversionFailure(explode("\n", $logs))) {
        throw new RuntimeException("R Markdown did not report the symbol error: $logs");
    }
    echo "PASS R Markdown reports invalid symbol options as a conversion failure\n";
} finally {
    foreach ([$input, $output] as $file) {
        if (file_exists($file)) unlink($file);
    }
}
