<?php

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

use HOAKit\MakeupStyles\dropcap\WordDropCapPostProcessor;
use HOAKit\WordSymbolFontEmbedder;
use HOAKit\WordSymbolPostProcessor;

$base = dirname(__DIR__, 2);
$gendocs = $base . '/docs_factory/gendocs';
$path = tempnam(sys_get_temp_dir(), 'hoa-dropcap-pipeline-');
if ($path === false) throw new RuntimeException('Cannot create a test document.');

try {
    $process = proc_open([
        getenv('PANDOC_BIN') ?: 'pandoc', '-f', 'markdown', '-t', 'docx',
        '--reference-doc=' . $gendocs . '/templates/reference_template.dotx',
        '--lua-filter=' . $gendocs . '/lua_filters/inline-symbol.lua',
        '--lua-filter=' . $gendocs . '/lua_filters/makeup.lua',
        '-o', $path,
    ], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, $base);
    if (!is_resource($process)) throw new RuntimeException('Cannot start Pandoc.');
    fwrite($pipes[0], <<<'MD'
## Heading

{style pstyle=dropcap2 size=12pt font="Georgia" dropcap.color=#336699}A paragraph with **bold** text, a [link](https://example.com), an inline ☐, and a note.^[Footnote content.]

{style pstyle=dropcap3 size=12pt dropcap.font=sans}**B**old initial with ordinary body text and enough additional words to wrap across lines.

{style pstyle=dropcap2 size=12pt dropcap.font=serif}“*É*lan continues with an italic initial and ordinary body text.”

{style pstyle=dropcap3 size=12pt dropcap.font=decor}Flowering text has an ornamental initial.

Ordinary paragraph remains unchanged.
MD);
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]); fclose($pipes[1]);
    $stderr = stream_get_contents($pipes[2]); fclose($pipes[2]);
    if (proc_close($process) !== 0) throw new RuntimeException("Pandoc failed: $stderr $stdout");
    $symbols = new WordSymbolPostProcessor(new WordSymbolFontEmbedder(
        $gendocs . '/fonts/NotoSansSymbols2/NotoSansSymbols2-Regular-subset.ttf',
        $gendocs . '/fonts/NotoSansSymbols2/OFL.txt'
    ));
    if ($symbols->process($path) !== 1) throw new RuntimeException('The inline symbol was not processed.');
    $drop = new WordDropCapPostProcessor($base . '/docker/fonts');
    $before = hash_file('sha256', $path);
    try {
        (new WordDropCapPostProcessor($base . '/missing-fonts'))->process($path);
        throw new LogicException('Missing drop-cap font unexpectedly succeeded.');
    } catch (RuntimeException $error) {
        if (hash_file('sha256', $path) !== $before) throw new RuntimeException('A failed drop cap modified the output.');
    }
    $styledPath = tempnam(sys_get_temp_dir(), 'hoa-dropcap-spacing-');
    if ($styledPath === false || !copy($path, $styledPath)) throw new RuntimeException('Cannot create spacing test output.');
    try {
        $zip = new ZipArchive();
        if ($zip->open($styledPath) !== true) throw new RuntimeException('Cannot open spacing test output.');
        $styles = new DOMDocument();
        if (!$styles->loadXML($zip->getFromName('word/styles.xml'), LIBXML_NONET)) throw new RuntimeException('Invalid styles.');
        $sx = new DOMXPath($styles);
        $word = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
        $sx->registerNamespace('w', $word);
        $ppr = $sx->query('/w:styles/w:style[@w:styleId="Normal"]/w:pPr')->item(0);
        if (!$ppr instanceof DOMElement) throw new RuntimeException('Missing Normal style properties.');
        $ppr->appendChild($styles->createElementNS($word, 'w:contextualSpacing'));
        $rpr = $sx->query('/w:styles/w:style[@w:styleId="Normal"]/w:rPr')->item(0);
        if (!$rpr instanceof DOMElement) throw new RuntimeException('Missing Normal run properties.');
        $firstSize = $sx->query('w:szCs', $rpr)->item(0);
        $rpr->insertBefore($styles->createElementNS($word, 'w:b'), $firstSize);
        $rpr->insertBefore($styles->createElementNS($word, 'w:i'), $firstSize);
        $color = $styles->createElementNS($word, 'w:color');
        $color->setAttributeNS($word, 'w:val', '123456');
        $rpr->insertBefore($color, $firstSize);
        $input = new DOMDocument();
        if (!$input->loadXML($zip->getFromName('word/document.xml'), LIBXML_NONET)) throw new RuntimeException('Invalid input document.');
        $ix = new DOMXPath($input);
        $ix->registerNamespace('w', $word);
        foreach (['A', 'B'] as $letter) {
            $paragraphProperties = $ix->query('//w:p[w:bookmarkStart[starts-with(@w:name,"HOADrop_")] and w:r/w:t="' . $letter . '"]/w:pPr')->item(0);
            if (!$paragraphProperties instanceof DOMElement) throw new RuntimeException("Missing paragraph for $letter.");
            $spacing = $input->createElementNS($word, 'w:spacing');
            $spacing->setAttributeNS($word, 'w:line', '330');
            $spacing->setAttributeNS($word, 'w:lineRule', 'auto');
            $paragraphProperties->appendChild($spacing);
        }
        if (!$zip->addFromString('word/styles.xml', $styles->saveXML())
            || !$zip->addFromString('word/document.xml', $input->saveXML()) || !$zip->close()) {
            throw new RuntimeException('Cannot write spacing test output.');
        }
        if ($drop->process($styledPath) !== 4 || $zip->open($styledPath) !== true) {
            throw new RuntimeException('Inherited Word styles or contextual spacing prevented publishing.');
        }
        $styled = new DOMDocument();
        if (!$styled->loadXML($zip->getFromName('word/document.xml'), LIBXML_NONET)) throw new RuntimeException('Invalid styled output.');
        $zx = new DOMXPath($styled);
        $zx->registerNamespace('w', $word);
        if ($zx->query('//w:p[w:pPr/w:framePr]')->length !== 4
            || $zx->query('//w:p[w:pPr/w:framePr]//w:r[w:t="A"]/w:rPr[w:b[@w:val="1"] and w:i[@w:val="1"]]')->length !== 1
            || $zx->query('//w:p[w:pPr/w:framePr]//w:r[w:t="F"]/w:rPr[w:b[@w:val="1"] and w:i[@w:val="1"] and w:color[@w:val="123456"]]')->length !== 1
            || $zx->query('//w:p[w:pPr/w:framePr and w:r/w:t="B"]/w:pPr/w:spacing[@w:before="0"]')->length !== 1
            || $zx->query('//w:p[w:pPr/w:framePr and w:r/w:t="A"]/w:pPr/w:spacing[@w:line="694"]')->length !== 1
            || $zx->query('//w:p[w:pPr/w:framePr and w:r/w:t="B"]/w:pPr/w:spacing[@w:line="1096"]')->length !== 1
            || $zx->query('//w:p[w:pPr/w:framePr and w:r/w:t="A"]/w:r/w:rPr/w:position[@w:val="-5"]')->length !== 1
            || $zx->query('//w:p[w:pPr/w:framePr and w:r/w:t="B"]/w:r/w:rPr/w:position[@w:val="-11"]')->length !== 1
            || !str_contains($zip->getFromName('word/fontTable.xml'), 'w:embedBoldItalic')) {
            throw new RuntimeException('Inherited emphasis, color, or contextual spacing was not preserved.');
        }
        if (!$zip->close()) throw new RuntimeException('Cannot close spacing test output.');
    } finally {
        if (file_exists($styledPath) && !unlink($styledPath)) error_log("Cannot remove test DOCX: $styledPath");
    }
    if ($drop->process($path) !== 4) throw new RuntimeException('Expected four Word drop caps.');
    $zip = new ZipArchive();
    if ($zip->open($path) !== true) throw new RuntimeException('Cannot open Word test output.');
    $document = new DOMDocument();
    $data = $zip->getFromName('word/document.xml');
    if ($data === false || !$document->loadXML($data, LIBXML_NONET)) throw new RuntimeException('Invalid Word document XML.');
    $xp = new DOMXPath($document);
    $xp->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
    $frames = $xp->query('/w:document/w:body/w:p[w:pPr/w:framePr[@w:dropCap="drop"]]');
    if ($frames->length !== 4) throw new RuntimeException('Expected four native Word frames.');
    if ($xp->evaluate('string(w:pPr/w:spacing/@w:before)', $frames->item(0)) !== '40'
        || $xp->evaluate('string(w:pPr/w:spacing/@w:before)', $frames->item(1)) !== '100') {
        throw new RuntimeException('Word frame spacing did not account for the preceding paragraph.');
    }
    if ((int)$xp->evaluate('string(w:pPr/w:framePr/@w:hSpace)', $frames->item(2)) <= 100) {
        throw new RuntimeException('The italic Word drop cap lacks clearance from the body text.');
    }
    foreach ([
        ['A', '2', 'Noto Sans', '336699'],
        ['B', '3', 'Poppins', null],
        ['“É', '2', 'Tinos', null],
        ['F', '3', 'Mea Culpa', null],
    ] as $index => [$letter, $lines, $family, $color]) {
        $frame = $frames->item($index);
        $properties = $xp->query('w:r/w:rPr', $frame)->item(0);
        $body = $frame->nextSibling;
        while ($body && !$body instanceof DOMElement) $body = $body->nextSibling;
        if ($frame->textContent !== $letter
            || $xp->evaluate('string(w:pPr/w:framePr/@w:lines)', $frame) !== $lines
            || $xp->evaluate('string(w:rFonts/@w:ascii)', $properties) !== $family
            || (int)$xp->evaluate('string(w:sz/@w:val)', $properties) <= 24
            || ($color !== null && $xp->evaluate('string(w:color/@w:val)', $properties) !== $color)
            || !$body instanceof DOMElement || $body->localName !== 'p') {
            throw new RuntimeException("Incorrect Word frame for $letter.");
        }
    }
    $firstBody = $frames->item(0)->nextSibling;
    while ($firstBody && !$firstBody instanceof DOMElement) $firstBody = $firstBody->nextSibling;
    $fontTable = $zip->getFromName('word/fontTable.xml');
    $rels = $zip->getFromName('word/_rels/document.xml.rels');
    if ($xp->query('.//w:r[w:t[contains(.,"paragraph")]]/w:rPr/w:rFonts[@w:ascii="Georgia"]', $firstBody)->length === 0
        || $xp->query('.//w:hyperlink/w:r/w:t[text()="link"]', $firstBody)->length !== 1
        || $xp->query('.//w:r[w:t="☐"]/w:rPr/w:rFonts[@w:ascii="HOA Inline Symbols"]', $firstBody)->length !== 1
        || $xp->query('.//w:r[w:t="bold"]/w:rPr/w:b', $firstBody)->length !== 1
        || $rels === false || !str_contains($rels, 'https://example.com')
        || !str_contains($zip->getFromName('word/footnotes.xml'), 'Footnote content.')
        || $xp->query('.//w:r[w:t="É"]/w:rPr/w:i[@w:val="1"]', $frames->item(2))->length !== 1
        || $fontTable === false || !str_contains($fontTable, 'w:embedBold')
        || !str_contains($fontTable, 'w:embedItalic')
        || !str_contains($fontTable, 'HOA Inline Symbols')
        || str_contains($data, 'HOADrop_') || str_contains($data, 'HOAPara_')) {
        throw new RuntimeException('Word drop caps lost rich content, font embedding, or body formatting.');
    }
    if (!$zip->close()) throw new RuntimeException('Cannot close Word test output.');
    $after = hash_file('sha256', $path);
    if ($drop->process($path) !== 0 || hash_file('sha256', $path) !== $after) {
        throw new RuntimeException('Repeated Word drop-cap processing changed the output.');
    }
    echo "PASS Word drop-cap frames, rich body content, full fonts, and repeat processing\n";

    $floatImage = tempnam(sys_get_temp_dir(), 'hoa-dropcap-image-');
    $floatDocx = tempnam(sys_get_temp_dir(), 'hoa-dropcap-float-');
    if ($floatImage === false || $floatDocx === false) throw new RuntimeException('Cannot create float fixtures.');
    try {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/l3sAAAAASUVORK5CYII=', true);
        file_put_contents($floatImage, $png);
        $process = proc_open([
            getenv('PANDOC_BIN') ?: 'pandoc', '-f', 'markdown', '-t', 'docx',
            '--lua-filter=' . $gendocs . '/lua_filters/place-image.lua',
            '--lua-filter=' . $gendocs . '/lua_filters/makeup.lua', '-o', $floatDocx,
        ], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, $base);
        if (!is_resource($process)) throw new RuntimeException('Cannot start float conversion.');
        fwrite($pipes[0], "![A caption]($floatImage){width=40% position=float-right cap_text_style=italic}\n"
            . "Every successful organization needs reliable records.{style pstyle=dropcap3 dropcap.font=serif}\n");
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]); fclose($pipes[1]);
        $stderr = stream_get_contents($pipes[2]); fclose($pipes[2]);
        if (proc_close($process) !== 0) throw new RuntimeException("Float conversion failed: $stderr $stdout");
        $symbols->process($floatDocx);
        if ($drop->process($floatDocx) !== 1) throw new RuntimeException('The floated image lost its drop cap.');
        $floatZip = new ZipArchive();
        if ($floatZip->open($floatDocx) !== true) throw new RuntimeException('Cannot open float output.');
        $floatXml = new DOMDocument();
        if (!$floatXml->loadXML($floatZip->getFromName('word/document.xml'), LIBXML_NONET)) {
            throw new RuntimeException('Invalid floated image document.');
        }
        $fx = new DOMXPath($floatXml);
        $fx->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
        if ($fx->query('//w:p[w:pPr/w:framePr[@w:xAlign="right"]]//w:drawing')->length !== 1
            || $fx->query('//w:p[w:pPr/w:framePr[@w:dropCap="drop"]]//w:t[text()="E"]')->length !== 1
            || !str_contains($floatXml->textContent, 'very successful organization needs reliable records.')
            || !str_contains($floatXml->textContent, 'A caption')) {
            throw new RuntimeException('Word did not preserve the right-floated image, caption, and drop-cap paragraph.');
        }
        $floatZip->close();
        echo "PASS right-floated image and caption coexist with a Word drop cap\n";
        $process = proc_open([
            getenv('PANDOC_BIN') ?: 'pandoc', '-f', 'markdown', '-t', 'docx',
            '--lua-filter=' . $gendocs . '/lua_filters/place-image.lua',
            '--lua-filter=' . $gendocs . '/lua_filters/makeup.lua', '-o', $floatDocx,
        ], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, $base);
        if (!is_resource($process)) throw new RuntimeException('Cannot start unsupported float conversion.');
        fwrite($pipes[0], "![]($floatImage){width=40% position=float-left}\n"
            . "Every successful organization needs reliable records.{style pstyle=dropcap3}\n");
        fclose($pipes[0]);
        stream_get_contents($pipes[1]); fclose($pipes[1]);
        $stderr = stream_get_contents($pipes[2]); fclose($pipes[2]);
        if (proc_close($process) === 0 || !str_contains($stderr, 'Paragraph styles cannot be applied to images or floating content')) {
            throw new RuntimeException('Unsupported left-floated Word drop cap must fail explicitly.');
        }
        echo "PASS unsupported left-floated Word drop cap remains an explicit error\n";
    } finally {
        if (is_file($floatImage)) unlink($floatImage);
        if (is_file($floatDocx)) unlink($floatDocx);
    }
} finally {
    if (file_exists($path) && !unlink($path)) error_log("Cannot remove test DOCX: $path");
}
