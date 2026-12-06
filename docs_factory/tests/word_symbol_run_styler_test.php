<?php

require_once dirname(__DIR__) . '/src/WordRunSizeResolver.php';
require_once dirname(__DIR__) . '/src/WordSymbolRunStyler.php';

use HOAKit\WordRunSizeResolver;
use HOAKit\WordSymbolRunStyler;

$w = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
$parse = static function (string $xml): DOMDocument {
    $document = new DOMDocument();
    if (!$document->loadXML($xml, LIBXML_NONET)) {
        throw new RuntimeException('Invalid test XML.');
    }
    return $document;
};
$styles = $parse('<w:styles xmlns:w="' . $w . '"><w:docDefaults><w:rPrDefault><w:rPr><w:sz w:val="24"/></w:rPr></w:rPrDefault></w:docDefaults><w:style w:type="paragraph" w:styleId="Heading"><w:rPr><w:sz w:val="36"/></w:rPr></w:style></w:styles>');
$doc = $parse(<<<XML
<w:document xmlns:w="$w"><w:body>
<w:p><w:pPr><w:pStyle w:val="Heading"/></w:pPr>
<w:hyperlink w:anchor="target"><w:r><w:rPr><w:rStyle w:val="Hyperlink"/><w:b/></w:rPr><w:t>☐</w:t></w:r></w:hyperlink>
<w:r><w:rPr><w:rStyle w:val="VerbatimChar"/></w:rPr><w:t>☐(1.3)</w:t></w:r>
</w:p>
<w:tbl><w:tr><w:tc><w:p><w:r><w:rPr><w:sz w:val="20"/><w:color w:val="123456" w:themeColor="accent1"/><w:rFonts w:asciiTheme="minorHAnsi" w:cstheme="minorBidi"/></w:rPr><w:t>☑</w:t></w:r></w:p></w:tc></w:tr></w:tbl>
<w:p><w:r><w:t>☒</w:t></w:r><w:r><w:t>▢</w:t></w:r></w:p>
</w:body></w:document>
XML);
$xpath = new DOMXPath($doc);
$xpath->registerNamespace('w', $w);
$styler = new WordSymbolRunStyler(new WordRunSizeResolver($styles));
$run = static function (string $text) use ($xpath): DOMElement {
    $node = $xpath->query('//w:r[w:t="' . $text . '"]')->item(0);
    if (!$node instanceof DOMElement) {
        throw new RuntimeException("Missing run '$text'.");
    }
    return $node;
};
$failures = 0;
$check = static function (string $label, bool $ok) use (&$failures): void {
    echo ($ok ? 'PASS ' : 'FAIL ') . $label . "\n";
    $failures += (int)!$ok;
};
$styler->apply($run('☐'), 1.3);
$check('relative heading size and existing hyperlink formatting',
    $xpath->evaluate('string(//w:hyperlink/w:r/w:rPr/w:sz/@w:val)') === '47'
    && $xpath->query('//w:hyperlink[@w:anchor="target"]/w:r/w:rPr/w:b')->length === 1
    && $xpath->evaluate('string(//w:hyperlink/w:r/w:rPr/w:rStyle/@w:val)') === 'Hyperlink');
$check('symbol font applied without changing code',
    $xpath->evaluate('string(//w:hyperlink/w:r/w:rPr/w:rFonts/@w:ascii)') === 'HOA Inline Symbols'
    && $xpath->query('//w:r[w:t="☐(1.3)"]/w:rPr/w:sz')->length === 0);

$styler->apply($run('☑'), 1.4, true, '#336699', -2);
$check('table size, explicit color and lowered position',
    $xpath->evaluate('string(//w:r[w:t="☑"]/w:rPr/w:sz/@w:val)') === '28'
    && $xpath->evaluate('string(//w:r[w:t="☑"]/w:rPr/w:color/@w:val)') === '336699'
    && $xpath->evaluate('string(//w:r[w:t="☑"]/w:rPr/w:position/@w:val)') === '-3'
    && $xpath->query('//w:r[w:t="☑"]/w:rPr/w:color/@w:themeColor')->length === 0
    && $xpath->query('//w:r[w:t="☑"]/w:rPr/w:rFonts/@w:asciiTheme')->length === 0
    && $xpath->query('//w:r[w:t="☑"]/w:rPr/w:rFonts/@w:cstheme')->length === 0);
$styler->apply($run('☒'), 12, false);
$styler->apply($run('▢'), 1.2);
$check('absolute size and default-style relative size',
    $xpath->evaluate('string(//w:r[w:t="☒"]/w:rPr/w:sz/@w:val)') === '24'
    && $xpath->evaluate('string(//w:r[w:t="▢"]/w:rPr/w:sz/@w:val)') === '29');

$duplicate = $parse('<w:document xmlns:w="' . $w . '"><w:body><w:p><w:r><w:rPr><w:sz w:val="20"/><w:sz w:val="24"/></w:rPr><w:t>☐</w:t></w:r></w:p></w:body></w:document>');
$duplicateXPath = new DOMXPath($duplicate);
$duplicateXPath->registerNamespace('w', $w);
$duplicateRun = $duplicateXPath->query('//w:r')->item(0);
$duplicateBefore = $duplicate->saveXML();
try {
    $styler->apply($duplicateRun, 1.2);
    $check('duplicate Word properties are rejected', false);
} catch (InvalidArgumentException $error) {
    $check('duplicate Word properties are rejected without mutation', $duplicate->saveXML() === $duplicateBefore);
}

foreach ([
    static fn() => $styler->apply($run('☐(1.3)'), 1.2),
    static fn() => $styler->apply($run('☒'), 0),
    static fn() => $styler->apply($run('☒'), 1.2, true, '#bad'),
    static fn() => $styler->apply($run('☒'), 1.2, true, null, INF),
    static fn() => $styler->apply($run('☒'), 100000),
    static fn() => $styler->apply($run('☒'), PHP_FLOAT_MAX),
    static fn() => $styler->apply($run('☒'), 1.2, true, null, PHP_FLOAT_MAX),
] as $index => $operation) {
    $before = $doc->saveXML();
    try {
        $operation();
        $check("invalid input $index is rejected", false);
    } catch (InvalidArgumentException | RuntimeException $error) {
        $check("invalid input $index is rejected without mutation", $doc->saveXML() === $before);
    }
}

$file = tempnam(sys_get_temp_dir(), 'hoa-symbol-word-');
if ($file === false) {
    throw new RuntimeException('Cannot create Word test file.');
}
try {
    $base = dirname(__DIR__);
    $process = proc_open([
        getenv('PANDOC_BIN') ?: 'pandoc', '-f', 'markdown', '-t', 'docx',
        '--lua-filter=' . $base . '/tests/fixtures/word_symbol_marker.lua',
        '--lua-filter=' . $base . '/gendocs/lua_filters/makeup.lua',
        '--reference-doc=' . $base . '/gendocs/templates/reference_template.dotx',
        '-o', $file,
    ], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
    if (!is_resource($process)) {
        throw new RuntimeException('Cannot start Pandoc.');
    }
    fwrite($pipes[0], "---\ntable_font_size: 10pt\n---\n\n# Heading ☐\n\nA [☐](https://example.com) and `☐(1.3)`.\n\n| Mark | Label |\n|---|---|\n| ☐ | Choice |\n");
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[2]);
    if (proc_close($process) !== 0) {
        throw new RuntimeException("Pandoc failed: $stderr $stdout");
    }
    $zip = new ZipArchive();
    if ($zip->open($file) !== true) {
        throw new RuntimeException('Cannot open generated Word document.');
    }
    $documentXml = $zip->getFromName('word/document.xml');
    $stylesXml = $zip->getFromName('word/styles.xml');
    $relationships = $zip->getFromName('word/_rels/document.xml.rels');
    $zip->close();
    if ($documentXml === false || $stylesXml === false || $relationships === false) {
        throw new RuntimeException('Generated Word document has missing XML.');
    }
    $generated = $parse($documentXml);
    $xp = new DOMXPath($generated);
    $xp->registerNamespace('w', $w);
    $generatedStyler = new WordSymbolRunStyler(new WordRunSizeResolver($parse($stylesXml)));
    $markers = $xp->query('//w:bookmarkStart[@w:name="HOATestSymbol"]');
    $check('generated document has symbol markers but no code marker', $markers->length === 3);
    foreach ($markers as $marker) {
        $symbol = $marker->nextSibling;
        if (!$symbol instanceof DOMElement || $symbol->localName !== 'r') {
            throw new RuntimeException('Marker is not followed by a Word run.');
        }
        $generatedStyler->apply($symbol, 1.3, true, '#336699', -2);
    }
    $check('generated heading uses inherited size',
        $xp->evaluate('string(//w:p[w:pPr/w:pStyle[@w:val="Heading1"]]//w:r[w:t="☐"]/w:rPr/w:sz/@w:val)') === '47');
    $check('generated table uses explicit table size',
        $xp->evaluate('string(//w:tbl//w:r[w:t="☐"]/w:rPr/w:sz/@w:val)') === '26');
    $check('generated hyperlink and code survive symbol styling',
        $xp->query('//w:hyperlink/w:r[w:t="☐"]')->length === 1
        && str_contains($relationships, 'https://example.com')
        && $xp->query('//w:r[w:t="☐(1.3)"]/w:rPr/w:rStyle[@w:val="VerbatimChar"]')->length === 1
        && $xp->query('//w:r[w:t="☐(1.3)"]/w:rPr/w:sz')->length === 0);
    $check('generated symbols receive color and positioning',
        $xp->query('//w:r[w:t="☐"]/w:rPr/w:color[@w:val="336699"]')->length === 3
        && $xp->query('//w:r[w:t="☐"]/w:rPr/w:position[@w:val="-3"]')->length === 3);
} finally {
    unlink($file);
}
exit($failures === 0 ? 0 : 1);
