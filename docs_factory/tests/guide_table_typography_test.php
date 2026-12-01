<?php

$pass = 0;
$fail = 0;
$check = function (string $label, bool $ok) use (&$pass, &$fail): void {
    echo ($ok ? 'PASS ' : 'FAIL ') . $label . "\n";
    $ok ? $pass++ : $fail++;
};
$render = function (string $input, string $format): string {
    $outputFile = tempnam(sys_get_temp_dir(), 'table-typography-');
    if ($outputFile === false) {
        throw new RuntimeException('Cannot create Pandoc output file');
    }
    $process = proc_open([
        getenv('PANDOC_BIN') ?: 'pandoc', '-f', 'markdown', '-t', $format,
        '--lua-filter=' . dirname(__DIR__) . '/gendocs/lua_filters/place-image.lua',
        '--lua-filter=' . dirname(__DIR__) . '/gendocs/lua_filters/makeup.lua',
        '-o', $outputFile
    ], [['pipe', 'r'], ['file', '/dev/null', 'w'], ['pipe', 'w']], $pipes);
    if (!is_resource($process)) {
        unlink($outputFile);
        throw new RuntimeException('Cannot start Pandoc');
    }
    fwrite($pipes[0], $input);
    fclose($pipes[0]);
    $errors = stream_get_contents($pipes[2]);
    fclose($pipes[2]);
    if (proc_close($process) !== 0) {
        unlink($outputFile);
        throw new RuntimeException($errors);
    }
    $output = file_get_contents($outputFile);
    unlink($outputFile);
    if ($output === false) {
        throw new RuntimeException('Cannot read Pandoc output');
    }
    return $output;
};
$body = <<<'MD'
Before `us/ca`, after.

| Term | Meaning |
| --- | --- |
| Key | `gendocs/legal_packages/jurisdictions/[jurisdiction]/[topic].md` |

::: table-9pt-20-80

| First | Second |
| --- | --- |
| A | B |

:::

After table.
MD;
$meta = "---\nflowing_inline_code: true\ntable_font_size: 10pt\n---\n\n";
$latex = $render($meta . $body, 'latex');
$check('guide inline code has no forced newline', !str_contains($latex, '\newline'));
$check('long paths allow line wrapping', substr_count($latex, '\allowbreak{}') > 5
    && substr_count($latex, '\penalty200') > 30);
$check('code boxes protect preceding prose spaces from colorbox trimming',
    str_contains($latex, '\fboxsep}{0pt}\kern0pt '));
$check('table default is 10pt', str_contains($latex, '\fontsize{10.00pt}{12.00pt}'));
$check('table override is 9pt', str_contains($latex, '\fontsize{9.00pt}{10.80pt}'));
$check('column proportions are honored', str_contains($latex, '\real{0.20}') && str_contains($latex, '\real{0.80}'));
$check('table size is locally scoped', substr_count($latex, '\begingroup') === 2
    && substr_count($latex, '\endgroup') === 2);
$legacy = $render("Before `us/ca`, after.\n\n| A | B |\n|---|---|\n| C | D |\n", 'latex');
$check('other publications keep existing inline-code behavior', str_contains($legacy, '\newline'));
$check('other publications have no new table-size default', !str_contains($legacy, '\fontsize'));
$html = $render($meta . $body, 'html');
$check('HTML code stays semantic and unfragmented', str_contains($html, '<code>us/ca</code>, after.'));
$check('HTML has no injected LaTeX commands', !str_contains($html, '\fontsize') && !str_contains($html, '\allowbreak'));
$check('HTML default sizes table headers, cells, and code',
    str_contains($html, '#facelift-table-1 th,#facelift-table-1 td,#facelift-table-1 code{font-size:10.00pt!important}'));
$check('HTML override is isolated to its own table',
    str_contains($html, '#facelift-table-2 code{font-size:9.00pt!important}')
    && str_contains($html, 'id="facelift-table-2"'));
$check('unconfigured HTML has no new size rules',
    !str_contains($render("| A | B |\n|---|---|\n| C | D |\n", 'html'), 'font-size:'));
$docx = $render($meta . $body, 'native');
$check('non-LaTeX output retains code nodes', str_contains($docx, '"us/ca"') && !str_contains($docx, '\colorbox'));
$wordBody = <<<'MD'
Outside paragraph.

| Heading | Details |
| --- | --- |
| **Bold** *italic* ~~strike~~ ^super^ ~sub~ | `code` [external](https://example.org) [internal](#target) |
| {style weight=bold size=14pt} Styled | More |

::: table-9pt

| Smaller | Header |
| --- | --- |
| body | `small_code` |

:::

# Target

After paragraph.
MD;
$file = tempnam(sys_get_temp_dir(), 'table-size-docx-');
if ($file === false) {
    throw new RuntimeException('Cannot create DOCX test file');
}
try {
    if (file_put_contents($file, $render($meta . $wordBody, 'docx')) === false) {
        throw new RuntimeException('Cannot write DOCX test file');
    }
    $zip = new ZipArchive();
    if ($zip->open($file) !== true) {
        throw new RuntimeException('Cannot open rendered DOCX');
    }
    $xml = $zip->getFromName('word/document.xml');
    $relationships = $zip->getFromName('word/_rels/document.xml.rels');
    $zip->close();
    if ($xml === false || $relationships === false) {
        throw new RuntimeException('Missing DOCX document or relationship XML');
    }
    $dom = new DOMDocument();
    if (!$dom->loadXML($xml)) {
        throw new RuntimeException('Invalid DOCX document XML');
    }
    $xpath = new DOMXPath($dom);
    $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
    foreach ([1 => '20', 2 => '18'] as $table => $expected) {
        $runs = $xpath->query("(//w:tbl)[$table]//w:r[w:t]");
        $sized = true;
        foreach ($runs as $run) {
            $sized = $sized && $xpath->evaluate('string(w:rPr/w:sz/@w:val)', $run) === $expected
                && $xpath->evaluate('string(w:rPr/w:szCs/@w:val)', $run) === $expected;
        }
        $check("DOCX table $table sizes every header, body, and code text run", $runs->length > 0 && $sized);
    }
    $check('DOCX preserves bold and italic', $xpath->query('//w:r[w:t="Bold"]/w:rPr/w:b')->length === 1
        && $xpath->query('//w:r[w:t="italic"]/w:rPr/w:i')->length === 1);
    $check('DOCX preserves strikeout and superscript',
        $xpath->query('//w:r[w:t="strike"]/w:rPr/w:strike')->length === 1
        && $xpath->query('//w:r[w:t="super"]/w:rPr/w:vertAlign[@w:val="superscript"]')->length === 1);
    $check('DOCX keeps code monospace',
        $xpath->query('//w:r[w:t="code"]/w:rPr/w:rFonts[@w:ascii="Courier New"]')->length === 1);
    $check('DOCX preserves existing cell styling while applying table size',
        $xpath->query('//w:r[w:t="Styled"]/w:rPr/w:b')->length === 1);
    $check('DOCX has one property block per text run',
        $xpath->query('//w:tbl//w:r[count(w:rPr) > 1]')->length === 0);
    $check('DOCX preserves hyperlinks and destination bookmarks',
        $xpath->query('//w:hyperlink[@w:anchor="target"]')->length === 1
        && $xpath->query('//w:bookmarkStart[@w:name="target"]')->length === 1
        && str_contains($relationships, 'https://example.org'));
    $check('DOCX does not size surrounding prose',
        $xpath->query('//w:p[w:r/w:t="Outside paragraph."]//w:sz')->length === 0
        && $xpath->query('//w:p[w:r/w:t="After paragraph."]//w:sz')->length === 0);
} finally {
    unlink($file);
}
echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
