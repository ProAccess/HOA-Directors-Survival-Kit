<?php

require_once dirname(__DIR__) . '/utilities/conversion_errors.php';
require_once dirname(__DIR__) . '/utilities/inline_symbol_pdf_header.php';

$gendocs = dirname(__DIR__) . '/gendocs';
$dir = sys_get_temp_dir() . '/hoa-symbol-pdf-rmarkdown-' . bin2hex(random_bytes(8));
if (!mkdir($dir, 0700)) throw new RuntimeException('Cannot create PDF R Markdown test directory.');
$input = $dir . '/sample.Rmd';
$output = $dir . '/sample.pdf';
$header = createInlineSymbolPdfHeader($gendocs);
$rString = static fn(string $value): string => json_encode($value, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
$run = static function (array $command): array {
    $stdoutFile = tmpfile();
    $stderrFile = tmpfile();
    if ($stdoutFile === false || $stderrFile === false) throw new RuntimeException('Cannot create process output files.');
    $process = proc_open($command, [['pipe', 'r'], $stdoutFile, $stderrFile], $pipes);
    if (!is_resource($process)) throw new RuntimeException('Cannot start PDF R Markdown test process.');
    fclose($pipes[0]);
    $status = proc_close($process);
    rewind($stdoutFile); $stdout = stream_get_contents($stdoutFile); fclose($stdoutFile);
    rewind($stderrFile); $stderr = stream_get_contents($stderrFile); fclose($stderrFile);
    return [$status, $stdout, $stderr];
};
try {
    $source = <<<'MD'
---
title: PDF R Markdown symbol test
book: true
toc: false
---

## Sizes ☐(0.6x) ☐(1x) ☐(2x)

Default symbols beside text. Empty box Checked box Crossed box Square box.

Body ☐ ☑ ☒ ▢ and [linked ☑](https://example.com).

Beginning ☐ middle ☑ end ☒ final ▢ finish.

| Choice | Mark |
|---|---|
| Empty | ☐ |

Literal `☐(1.3)`.
MD;
    if (file_put_contents($input, $source) === false) throw new RuntimeException('Cannot write R Markdown input.');
    $filters = ['chapter-links.lua', 'place-image.lua', 'makeup.lua',
        'inline-symbol.lua', 'sectionator.lua', 'index.lua'];
    $args = array_map(static fn(string $name): string => '--lua-filter=' . $gendocs . '/lua_filters/' . $name, $filters);
    $args[] = '--include-in-header=' . $header;
    foreach (['pdflatex', 'xelatex'] as $engine) {
        $expression = 'rmarkdown::render(' . $rString($input)
            . ', output_format=rmarkdown::pdf_document(template=' . $rString($gendocs . '/templates/eisvogel.latex')
            . ', latex_engine=' . $rString($engine)
            . ', includes=rmarkdown::includes(in_header=' . $rString($gendocs . '/css-md/pdf.tex') . ')'
            . ', pandoc_args=c(' . implode(',', array_map($rString, $args)) . ')), quiet=TRUE)';
        [$status, $stdout, $stderr] = $run(['Rscript', '--vanilla', '-e', $expression]);
        if ($status !== 0) throw new RuntimeException("$engine R Markdown failed: $stderr $stdout");
        if (str_contains($stdout . $stderr, 'Missing character:')) {
            throw new RuntimeException("$engine R Markdown reported a missing character: $stderr $stdout");
        }
        foreach (['reading order' => [], 'layout' => ['-layout']] as $mode => $options) {
            [$status, $text, $errors] = $run([getenv('PDFTOTEXT_BIN') ?: 'pdftotext', ...$options, $output, '-']);
            if ($status !== 0) throw new RuntimeException("Cannot extract $engine output in $mode mode: $errors");
            foreach (['Sizes ☐ ☐', 'Default symbols beside text. Empty box Checked box Crossed box Square box.',
                      'Body ☐ ☑ ☒ ▢ and linked ☑.', 'Beginning ☐ middle ☑ end ☒ final ▢ finish.',
                      '☐(1.3)'] as $expected) {
                if (!str_contains($text, $expected)) throw new RuntimeException("$engine $mode output lost '$expected': $text");
            }
            if (!preg_match('/Empty\s+☐/u', $text)) {
                throw new RuntimeException("$engine $mode output lost the table cell symbol: $text");
            }
            if (str_contains($text, "\u{FEFF}")) throw new RuntimeException("$engine $mode output contains an unexpected byte-order mark.");
            echo "PASS $engine $mode extraction preserves word spacing, symbols, and literal code\n";
        }

        if (file_put_contents($input, "---\ntitle: Symbol test\n---\n\nInvalid ☐(s0)\n") === false) {
            throw new RuntimeException('Cannot write invalid symbol input.');
        }
        [$status, $stdout, $stderr] = $run(['Rscript', '--vanilla', '-e', $expression]);
        if ($status === 0 || !isInlineSymbolConversionFailure(explode("\n", $stdout . "\n" . $stderr))) {
            throw new RuntimeException("$engine R Markdown did not report invalid options: $stderr $stdout");
        }
        echo "PASS $engine R Markdown rejects invalid options\n";
        if (file_put_contents($input, $source) === false) throw new RuntimeException('Cannot restore R Markdown input.');
    }
} finally {
    foreach ([$input, $output, $header, $dir . '/sample.tex', $dir . '/sample.log'] as $file) {
        if (file_exists($file) && !unlink($file)) error_log("Cannot remove test file $file.");
    }
    if (!rmdir($dir)) error_log("Cannot remove PDF R Markdown test directory $dir.");
}
