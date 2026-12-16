<?php

$gendocs = dirname(__DIR__) . '/gendocs';
$dir = sys_get_temp_dir() . '/hoa-symbol-headings-' . bin2hex(random_bytes(8));
if (!mkdir($dir, 0700)) throw new RuntimeException('Cannot create heading test directory.');
$input = $dir . '/sample.md';
$header = $dir . '/font.tex';
$output = $dir . '/sample.pdf';
$run = static function (array $command, bool $expectSuccess = true): array {
    $process = proc_open($command, [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
    if (!is_resource($process)) throw new RuntimeException('Cannot start heading test process.');
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]); fclose($pipes[1]);
    $stderr = stream_get_contents($pipes[2]); fclose($pipes[2]);
    $status = proc_close($process);
    if ($expectSuccess && $status !== 0) throw new RuntimeException("Command failed ($status): $stderr $stdout");
    return [$status, $stdout, $stderr];
};
$assert = static function (bool $ok, string $label): void {
    if (!$ok) throw new RuntimeException("FAIL $label");
    echo "PASS $label\n";
};
try {
    $source = <<<'MD'
---
title: Heading symbol test
book: true
---

## Relative ☐(0.6x) ☐(1x) ☐(2x)

## Absolute ☑(s8pt) ☑(s12pt) ☑(s20pt)

## Options HOAINLINESYMBOLMARKER1X **☒(s1.3x,c#336699,y-2px)** ▢(optional)

## Plain heading

Literal `☐(1.3)`.
MD;
    if (file_put_contents($input, $source) === false) throw new RuntimeException('Cannot write heading test source.');
    $fontDir = $gendocs . '/fonts/NotoSansSymbols2/';
    $fontHeader = '\def\HOAInlineSymbolFontDirectory{\detokenize{' . $fontDir . '}}' . "\n"
        . '\input{\detokenize{' . $gendocs . '/inline-symbol-xelatex.tex}}' . "\n";
    if (file_put_contents($header, $fontHeader) === false) {
        throw new RuntimeException('Cannot write heading test header.');
    }
    $base = [getenv('PANDOC_BIN') ?: 'pandoc', $input, '-f', 'markdown',
        '--template=' . $gendocs . '/templates/eisvogel.latex', '-V', 'book=true',
        '--lua-filter=' . $gendocs . '/lua_filters/place-image.lua',
        '--lua-filter=' . $gendocs . '/lua_filters/makeup.lua',
        '--lua-filter=' . $gendocs . '/lua_filters/inline-symbol.lua',
        '--lua-filter=' . $gendocs . '/lua_filters/sectionator.lua'];
    [, $latex] = $run([...$base, '-s', '-t', 'latex']);
    foreach ([
        '\HOAInlineSymbol{2610}{R}{0.60000000}{}{0.00000000}',
        '\HOAInlineSymbol{2610}{R}{1.00000000}{}{0.00000000}',
        '\HOAInlineSymbol{2610}{R}{2.00000000}{}{0.00000000}',
        '\HOAInlineSymbol{2611}{A}{8.00000000}{}{0.00000000}',
        '\HOAInlineSymbol{2611}{A}{12.00000000}{}{0.00000000}',
        '\HOAInlineSymbol{2611}{A}{20.00000000}{}{0.00000000}',
        '\HOAInlineSymbol{2612}{R}{1.30000000}{336699}{-1.50000000}',
    ] as $command) {
        $assert(str_contains($latex, $command), "heading command $command");
    }
    $assert(str_contains($latex, 'HOAINLINESYMBOLMARKER1X'), 'existing marker-like heading text is retained');
    $assert(str_contains($latex, '(optional)') && str_contains($latex, '☐(1.3)'), 'ordinary parenthetical and inline code stay literal');
    $withoutSymbolFilter = array_values(array_filter($base, static fn(string $arg): bool =>
        $arg !== '--lua-filter=' . $gendocs . '/lua_filters/inline-symbol.lua'));
    [, $ordinaryLatex] = $run([...$withoutSymbolFilter, '-s', '-t', 'latex']);
    $plainPattern = '/^\\\\subsection\{[^\n]*Plain heading[^\n]*$/m';
    $assert(preg_match($plainPattern, $latex, $withPlain) === 1
        && preg_match($plainPattern, $ordinaryLatex, $withoutPlain) === 1
        && $withPlain[0] === $withoutPlain[0], 'ordinary heading output is unchanged');
    foreach (['xelatex' => $header, 'pdflatex' => $gendocs . '/inline-symbol-pdf.tex'] as $engine => $engineHeader) {
        $run([...$base, '--include-in-header=' . $engineHeader, '--pdf-engine=' . $engine, '-o', $output]);
        $text = $run([getenv('PDFTOTEXT_BIN') ?: 'pdftotext', '-layout', $output, '-'])[1];
        $assert(!str_contains($text, "\u{FEFF}"), "$engine heading extraction has no unexpected byte-order mark");
        $assert(str_contains($text, 'Relative ☐ ☐') && str_contains($text, 'Absolute ☑ ☑'),
            "$engine heading symbols are extractable in order");
        $assert(str_contains($text, '☐(1.3)'), "$engine literal paragraph code is unchanged");
        $bbox = $run([getenv('PDFTOTEXT_BIN') ?: 'pdftotext', '-bbox', $output, '-'])[1];
        $xml = new DOMDocument();
        if (!$xml->loadXML($bbox)) throw new RuntimeException('Cannot parse PDF bounding boxes.');
        $widths = ['☐' => [], '☑' => []];
        foreach ($xml->getElementsByTagName('word') as $word) {
            $glyph = $word->textContent;
            if (isset($widths[$glyph])) {
                $widths[$glyph][] = (float) $word->getAttribute('xMax') - (float) $word->getAttribute('xMin');
            }
        }
        foreach (['☐' => [0.6, 1, 2], '☑' => [8, 12, 20]] as $glyph => $sizes) {
            $assert(count($widths[$glyph]) >= 3, "$engine measures all three $glyph heading sizes");
            foreach ([1, 2] as $index) {
                $ratio = $widths[$glyph][$index] / $widths[$glyph][0];
                $expected = $sizes[$index] / $sizes[0];
                $assert(abs($ratio - $expected) < 0.03, "$engine $glyph heading size ratio $expected (measured $ratio)");
            }
        }
    }
    if (file_put_contents($input, "## Invalid ☐(s12qq)\n") === false) throw new RuntimeException('Cannot write invalid heading.');
    [$status, , $errors] = $run([...$base, '-s', '-t', 'latex'], false);
    $assert($status !== 0 && str_contains($errors, 'HOA_INLINE_SYMBOL_ERROR:'), 'invalid heading options fail explicitly');
} finally {
    foreach ([$input, $header, $output] as $path) {
        if (file_exists($path) && !unlink($path)) error_log("Cannot remove test file $path.");
    }
    if (!rmdir($dir)) error_log("Cannot remove PDF symbol test directory $dir.");
}
