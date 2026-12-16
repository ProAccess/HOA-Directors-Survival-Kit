<?php

$gendocs = dirname(__DIR__) . '/gendocs';
$dir = sys_get_temp_dir() . '/hoa-symbol-pdf-' . bin2hex(random_bytes(8));
if (!mkdir($dir, 0700)) throw new RuntimeException('Cannot create PDF symbol test directory.');
$input = $dir . '/sample.md';
$output = $dir . '/sample.pdf';
$run = static function (array $command): string {
    $process = proc_open($command, [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
    if (!is_resource($process)) throw new RuntimeException('Cannot start PDF test process.');
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]); fclose($pipes[1]);
    $stderr = stream_get_contents($pipes[2]); fclose($pipes[2]);
    $status = proc_close($process);
    if ($status !== 0) throw new RuntimeException("PDF test failed ($status): $stderr $stdout");
    return $stdout;
};
try {
    $source = <<<'MD'
---
title: PDF symbol test
book: true
---

# Heading ☐ ☑ ☒ ▢

Body ☐(1.4x) ☑(c#336699) ☒(y-2px) ▢.

Linked [start ☑ end](https://example.com) follows.

Styled ☐ ☑ {style size=14pt}

| Choice | Mark |
|---|---|
| One | ☐ |

Literal inline `☐(1.3) ☑(s12pt)`.

```text
☐(1.3) ☑(s12pt) ☒ ▢
```
MD;
    if (file_put_contents($input, $source) === false) throw new RuntimeException('Cannot write PDF test source.');
    $run([getenv('PANDOC_BIN') ?: 'pandoc', $input, '-f', 'markdown',
        '--template=' . $gendocs . '/templates/eisvogel.latex', '-V', 'book=true',
        '--lua-filter=' . $gendocs . '/lua_filters/makeup.lua',
        '--lua-filter=' . $gendocs . '/lua_filters/inline-symbol.lua',
        '--include-in-header=' . $gendocs . '/inline-symbol-pdf.tex',
        '--pdf-engine=pdflatex', '-o', $output]);
    $text = $run([getenv('PDFTOTEXT_BIN') ?: 'pdftotext', '-layout', $output, '-']);
    $raw = $run([getenv('PDFTOTEXT_BIN') ?: 'pdftotext', '-raw', $output, '-']);
    foreach (['layout' => $text, 'raw' => $raw] as $mode => $extracted) {
        if (str_contains($extracted, "\u{FEFF}")) {
            throw new RuntimeException("FAIL $mode extraction contains an unexpected Unicode byte-order mark");
        }
        echo "PASS $mode extraction contains no unexpected byte-order mark\n";
    }
    foreach ([
        'heading symbols are copyable' => 'Heading ☐ ☑ ☒ ▢',
        'body symbols and options are rendered' => 'Body ☐ ☑ ☒ ▢.',
        'linked symbol retains surrounding text' => 'Linked start ☑ end follows.',
        'styled paragraph symbols survive' => 'Styled ☐ ☑',
        'inline code remains literal' => 'Literal inline ☐(1.3) ☑(s12pt).',
        'fenced code remains literal' => '☐(1.3) ☑(s12pt) ☒ ▢',
    ] as $label => $expected) {
        if (!str_contains($text, $expected)) throw new RuntimeException("FAIL $label: $text");
        echo "PASS $label\n";
    }
} finally {
    foreach ([$input, $output] as $path) {
        if (file_exists($path) && !unlink($path)) error_log("Cannot remove test file $path.");
    }
    if (!rmdir($dir)) error_log("Cannot remove PDF symbol test directory $dir.");
}
