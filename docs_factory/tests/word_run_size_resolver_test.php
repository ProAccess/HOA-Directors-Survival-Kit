<?php

require_once dirname(__DIR__) . '/src/WordRunSizeResolver.php';

use HOAKit\WordRunSizeResolver;

$namespace = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
$parse = static function (string $content) use ($namespace): DOMDocument {
    $document = new DOMDocument();
    if (!$document->loadXML(str_replace('WORD_NAMESPACE', $namespace, $content), LIBXML_NONET)) {
        throw new RuntimeException('Invalid test XML.');
    }
    return $document;
};
$styles = $parse(<<<'XML'
<w:styles xmlns:w="WORD_NAMESPACE">
  <w:docDefaults><w:rPrDefault><w:rPr><w:sz w:val="24"/></w:rPr></w:rPrDefault></w:docDefaults>
  <w:style w:type="paragraph" w:default="1" w:styleId="Normal"/>
  <w:style w:type="paragraph" w:styleId="Heading"><w:rPr><w:sz w:val="36"/></w:rPr></w:style>
  <w:style w:type="paragraph" w:styleId="HeadingChild"><w:basedOn w:val="Heading"/></w:style>
  <w:style w:type="character" w:styleId="Large"><w:rPr><w:sz w:val="30"/></w:rPr></w:style>
  <w:style w:type="character" w:styleId="Link"/>
  <w:style w:type="table" w:styleId="NoSize"><w:tblStylePr w:type="firstRow"><w:rPr><w:b/></w:rPr></w:tblStylePr></w:style>
  <w:style w:type="table" w:styleId="NoSizeChild"><w:basedOn w:val="NoSize"/></w:style>
  <w:style w:type="table" w:styleId="Sized"><w:rPr><w:sz w:val="20"/></w:rPr></w:style>
  <w:style w:type="paragraph" w:styleId="CycleA"><w:basedOn w:val="CycleB"/></w:style>
  <w:style w:type="paragraph" w:styleId="CycleB"><w:basedOn w:val="CycleA"/></w:style>
</w:styles>
XML);
$document = $parse(<<<'XML'
<w:document xmlns:w="WORD_NAMESPACE"><w:body>
  <w:p><w:r><w:t>default</w:t></w:r></w:p>
  <w:p><w:pPr><w:pStyle w:val="HeadingChild"/></w:pPr><w:r><w:t>heading</w:t></w:r></w:p>
  <w:p><w:pPr><w:pStyle w:val="Heading"/></w:pPr>
    <w:hyperlink><w:r><w:rPr><w:rStyle w:val="Link"/></w:rPr><w:t>link</w:t></w:r></w:hyperlink>
    <w:r><w:rPr><w:rStyle w:val="Large"/></w:rPr><w:t>character</w:t></w:r>
    <w:r><w:rPr><w:sz w:val="28"/></w:rPr><w:t>direct</w:t></w:r>
  </w:p>
  <w:tbl><w:tblPr><w:tblStyle w:val="TableStyle"/></w:tblPr><w:tr><w:tc><w:p>
    <w:r><w:rPr><w:sz w:val="20"/></w:rPr><w:t>table-direct</w:t></w:r>
    <w:r><w:t>table-unknown</w:t></w:r>
  </w:p></w:tc></w:tr></w:tbl>
  <w:tbl><w:tblPr><w:tblStyle w:val="NoSizeChild"/></w:tblPr><w:tr><w:tc><w:p>
    <w:r><w:t>table-no-size</w:t></w:r>
  </w:p></w:tc></w:tr></w:tbl>
  <w:tbl><w:tblPr><w:tblStyle w:val="Sized"/></w:tblPr><w:tr><w:tc><w:p>
    <w:r><w:t>table-sized</w:t></w:r>
  </w:p></w:tc></w:tr></w:tbl>
  <w:p><w:pPr><w:pStyle w:val="CycleA"/></w:pPr><w:r><w:t>cycle</w:t></w:r></w:p>
  <w:p><w:pPr><w:pStyle w:val="Missing"/></w:pPr><w:r><w:t>missing</w:t></w:r></w:p>
  <w:p><w:r><w:rPr><w:sz w:val="invalid"/></w:rPr><w:t>invalid</w:t></w:r></w:p>
</w:body></w:document>
XML);
$xp = new DOMXPath($document);
$xp->registerNamespace('w', $namespace);
$resolver = new WordRunSizeResolver($styles);
$failures = 0;
$run = static function (string $text) use ($xp): DOMElement {
    $node = $xp->query('//w:r[w:t[starts-with(., "' . $text . '")]]')->item(0);
    if (!$node instanceof DOMElement) {
        throw new RuntimeException("Missing test run '$text'.");
    }
    return $node;
};
foreach (['default' => 24, 'heading' => 36, 'link' => 36, 'character' => 30, 'direct' => 28,
    'table-direct' => 20, 'table-unknown' => 24, 'table-no-size' => 24, 'missing' => 24] as $text => $expected) {
    $actual = $resolver->resolve($run($text));
    $ok = $actual === $expected;
    echo ($ok ? 'PASS ' : 'FAIL ') . "$text: expected $expected, got $actual\n";
    $failures += (int)!$ok;
}
foreach (['table-sized', 'cycle', 'invalid'] as $text) {
    try {
        $resolver->resolve($run($text));
        echo "FAIL $text: expected an error\n";
        $failures++;
    } catch (RuntimeException $error) {
        echo "PASS $text: {$error->getMessage()}\n";
    }
}

$defaultStyles = $parse(<<<'XML'
<w:styles xmlns:w="WORD_NAMESPACE">
  <w:docDefaults><w:rPrDefault><w:rPr><w:sz w:val="24"/></w:rPr></w:rPrDefault></w:docDefaults>
  <w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:rPr><w:sz w:val="28"/></w:rPr></w:style>
</w:styles>
XML);
$defaultResolver = new WordRunSizeResolver($defaultStyles);
foreach (['default', 'missing'] as $text) {
    $actual = $defaultResolver->resolve($run($text));
    $ok = $actual === 28;
    echo ($ok ? 'PASS ' : 'FAIL ') . "$text inherits default paragraph style: expected 28, got $actual\n";
    $failures += (int)!$ok;
}
$tableStyles = $parse(<<<'XML'
<w:styles xmlns:w="WORD_NAMESPACE">
  <w:docDefaults><w:rPrDefault><w:rPr><w:sz w:val="24"/></w:rPr></w:rPrDefault></w:docDefaults>
  <w:style w:type="table" w:styleId="Base"><w:tblStylePr w:type="firstRow"><w:rPr><w:sz w:val="30"/></w:rPr></w:tblStylePr></w:style>
  <w:style w:type="table" w:default="1" w:styleId="DefaultTable"><w:basedOn w:val="Base"/></w:style>
</w:styles>
XML);
$implicitTable = $parse('<w:document xmlns:w="WORD_NAMESPACE"><w:body><w:tbl><w:tr><w:tc><w:p><w:r><w:t>symbol</w:t></w:r></w:p></w:tc></w:tr></w:tbl></w:body></w:document>');
$tableXp = new DOMXPath($implicitTable);
$tableXp->registerNamespace('w', $namespace);
try {
    (new WordRunSizeResolver($tableStyles))->resolve($tableXp->query('//w:r')->item(0));
    echo "FAIL implicit table style: expected an error\n";
    $failures++;
} catch (RuntimeException $error) {
    echo "PASS implicit table style: {$error->getMessage()}\n";
}
try {
    (new WordRunSizeResolver($tableStyles))->resolve($run('table-unknown'));
    echo "FAIL undefined table style with size-bearing default: expected an error\n";
    $failures++;
} catch (RuntimeException $error) {
    echo "PASS undefined table style with size-bearing default: {$error->getMessage()}\n";
}

$outputFile = tempnam(sys_get_temp_dir(), 'hoa-word-size-');
if ($outputFile === false) {
    throw new RuntimeException('Cannot create Word test file.');
}
try {
    $base = dirname(__DIR__);
    $process = proc_open([
        getenv('PANDOC_BIN') ?: 'pandoc', '-f', 'markdown', '-t', 'docx',
        '--lua-filter=' . $base . '/gendocs/lua_filters/makeup.lua',
        '--reference-doc=' . $base . '/gendocs/templates/reference_template.dotx',
        '-o', $outputFile,
    ], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
    if (!is_resource($process)) {
        throw new RuntimeException('Cannot start Pandoc.');
    }
    fwrite($pipes[0], "---\ntable_font_size: 10pt\n---\n\nBody text.\n\n# Heading text\n\nStyled text {style size=14pt}\n\n| A | B |\n|---|---|\n| Cell | B |\n");
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[2]);
    if (proc_close($process) !== 0) {
        throw new RuntimeException("Pandoc failed: $stderr $stdout");
    }
    $zip = new ZipArchive();
    if ($zip->open($outputFile) !== true) {
        throw new RuntimeException('Cannot open generated Word document.');
    }
    $documentXml = $zip->getFromName('word/document.xml');
    $stylesXml = $zip->getFromName('word/styles.xml');
    $zip->close();
    if ($documentXml === false || $stylesXml === false) {
        throw new RuntimeException('Generated Word document has missing XML.');
    }
    $document = $parse($documentXml);
    $xp = new DOMXPath($document);
    $xp->registerNamespace('w', $namespace);
    $resolver = new WordRunSizeResolver($parse($stylesXml));
    foreach (['Heading' => 36, 'Styled' => 28, 'Cell' => 20] as $text => $expected) {
        $node = $xp->query('//w:r[w:t[starts-with(., "' . $text . '")]]')->item(0);
        if (!$node instanceof DOMElement) {
            throw new RuntimeException("Missing generated test run '$text'.");
        }
        $actual = $resolver->resolve($node);
        $ok = $actual === $expected;
        echo ($ok ? 'PASS ' : 'FAIL ') . "generated $text: expected $expected, got $actual\n";
        $failures += (int)!$ok;
    }
    $body = $xp->query('//w:r[w:t[starts-with(., "Body")]]')->item(0);
    if (!$body instanceof DOMElement) {
        throw new RuntimeException('Missing generated body test run.');
    }
    $actual = $resolver->resolve($body);
    $ok = $actual === 24;
    echo ($ok ? 'PASS ' : 'FAIL ') . "generated body with undefined FirstParagraph style: expected 24, got $actual\n";
    $failures += (int)!$ok;
} finally {
    unlink($outputFile);
}
exit($failures === 0 ? 0 : 1);
