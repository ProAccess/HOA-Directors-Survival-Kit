<?php

$gendocs = dirname(__DIR__) . '/gendocs';
$dir = sys_get_temp_dir() . '/hoa-symbol-xelatex-' . bin2hex(random_bytes(8));
if (!mkdir($dir, 0700)) throw new RuntimeException('Cannot create XeLaTeX test directory.');
$input = $dir . '/sample.md';
$header = $dir . '/header.tex';
$output = $dir . '/sample.pdf';
$fontLink = $dir . '/font path with spaces';
$run = static function (array $command, bool $expectSuccess = true): array {
    $stdoutFile = tmpfile();
    $stderrFile = tmpfile();
    if ($stdoutFile === false || $stderrFile === false) throw new RuntimeException('Cannot create process output files.');
    $process = proc_open($command, [['pipe', 'r'], $stdoutFile, $stderrFile], $pipes);
    if (!is_resource($process)) throw new RuntimeException('Cannot start XeLaTeX test process.');
    fclose($pipes[0]);
    $status = proc_close($process);
    rewind($stdoutFile); $stdout = stream_get_contents($stdoutFile); fclose($stdoutFile);
    rewind($stderrFile); $stderr = stream_get_contents($stderrFile); fclose($stderrFile);
    if ($expectSuccess && $status !== 0) throw new RuntimeException("Command failed ($status): $stderr $stdout");
    return [$status, $stdout, $stderr];
};
$assert = static function (bool $ok, string $label): void {
    if (!$ok) throw new RuntimeException("FAIL $label");
    echo "PASS $label\n";
};
$makeHeader = static function (string $fontDir) use ($header, $gendocs): void {
    $contents = '\def\HOAInlineSymbolFontDirectory{\detokenize{' . $fontDir . '/}}' . "\n"
        . '\input{\detokenize{' . $gendocs . '/inline-symbol-xelatex.tex}}' . "\n";
    if (file_put_contents($header, $contents) === false) throw new RuntimeException('Cannot write test header.');
};
try {
    if (!symlink($gendocs . '/fonts/NotoSansSymbols2', $fontLink)) {
        throw new RuntimeException('Cannot create font path with spaces.');
    }
    $source = <<<'MD'
---
title: XeLaTeX symbol test
book: true
---

Beginning ☐ middle ☑ end ☒ final ▢ finish.

Relative ☐(0.6x) ☐(1x) ☐(2x).

Absolute ☑(s8pt) ☑(s12pt) ☑(s20pt).

Styled ☒(s1.3x,c#336699,y-2px).

[Linked ☑ end](https://example.com) follows.

| Choice | Mark |
|---|---|
| Empty | ☐ |

Literal inline `☐(1.3) ☑(s12pt)`.

```text
☐(1.3) ☑(s12pt) ☒ ▢
```
MD;
    if (file_put_contents($input, $source) === false) throw new RuntimeException('Cannot write test source.');
    $makeHeader($fontLink);
    $command = [getenv('PANDOC_BIN') ?: 'pandoc', $input, '-f', 'markdown',
        '--template=' . $gendocs . '/templates/eisvogel.latex', '-V', 'book=true',
        '--lua-filter=' . $gendocs . '/lua_filters/place-image.lua',
        '--lua-filter=' . $gendocs . '/lua_filters/makeup.lua',
        '--lua-filter=' . $gendocs . '/lua_filters/inline-symbol.lua',
        '--lua-filter=' . $gendocs . '/lua_filters/sectionator.lua',
        '--include-in-header=' . $header, '--pdf-engine=xelatex', '-o', $output];
    [, $stdout, $stderr] = $run($command);
    $assert(!str_contains($stdout . $stderr, 'Missing character:'), 'font path with spaces works without missing-character warnings');
    $pdfText = getenv('PDFTOTEXT_BIN') ?: 'pdftotext';
    $layout = $run([$pdfText, '-layout', $output, '-'])[1];
    $raw = $run([$pdfText, '-raw', $output, '-'])[1];
    foreach (['layout' => $layout, 'raw' => $raw] as $mode => $text) {
        $assert(!str_contains($text, "\u{FEFF}"), "$mode extraction contains no unexpected byte-order mark");
        $assert(str_contains($text, '☐(1.3) ☑(s12pt) ☒ ▢'), "$mode fenced code remains literal");
    }
    foreach (['Beginning ☐ middle ☑ end ☒ final ▢ finish.',
              'Linked ☑ end follows.', '☐(1.3) ☑(s12pt)'] as $expected) {
        $assert(str_contains($layout, $expected), "layout preserves $expected");
    }
    $bbox = $run([$pdfText, '-bbox', $output, '-'])[1];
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
        $assert(count($widths[$glyph]) >= 4, "all $glyph size samples are measurable");
        foreach ([1, 2] as $index) {
            $actual = $widths[$glyph][$index + 1] / $widths[$glyph][1];
            $expected = $sizes[$index] / $sizes[0];
            $assert(abs($actual - $expected) < 0.03, "$glyph size ratio $expected");
        }
    }
    $assert(abs($widths['☐'][0] / $widths['☐'][2] - 1.15) < 0.02, 'default size is 1.15 times the explicit 1x size');
    $assert(abs($widths['☐'][0] - 9.37) < 0.15, 'default box retains the accepted optical calibration');
    $before = hash_file('sha256', $output);
    $makeHeader($dir . '/missing-font');
    [$status, $stdout, $stderr] = $run($command, false);
    $assert($status !== 0 && str_contains($stdout . $stderr, 'font'), 'missing font fails explicitly');
    $assert(hash_file('sha256', $output) === $before, 'failed render leaves existing output untouched');
    if (file_put_contents($header, '\input{\detokenize{' . $gendocs . '/inline-symbol-xelatex.tex}}' . "\n") === false) {
        throw new RuntimeException('Cannot write incomplete test header.');
    }
    [$status, $stdout, $stderr] = $run($command, false);
    $assert($status !== 0 && str_contains($stdout . $stderr, 'Symbol font directory was not provided'),
        'missing font directory configuration fails explicitly');
} finally {
    foreach ([$input, $header, $output, $fontLink] as $file) {
        if ((file_exists($file) || is_link($file)) && !unlink($file)) error_log("Cannot remove test file $file.");
    }
    if (!rmdir($dir)) error_log("Cannot remove XeLaTeX test directory $dir.");
}
