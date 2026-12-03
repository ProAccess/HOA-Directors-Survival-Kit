<?php

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

use HOAKit\MakeupStyles\sandwich\WordSandwichPostProcessor;
use HOAKit\WordSymbolFontEmbedder;
use HOAKit\WordSymbolPostProcessor;

$gendocs = dirname(__DIR__) . '/gendocs';
$path = tempnam(sys_get_temp_dir(), 'hoa-style-test-');
if ($path === false) throw new RuntimeException('Cannot create Word style test output.');
try {
    $args = [
        getenv('PANDOC_BIN') ?: 'pandoc', '-f', 'markdown', '-t', 'docx',
        '--reference-doc=' . $gendocs . '/templates/reference_palette.dotx',
        '--lua-filter=' . $gendocs . '/lua_filters/inline-symbol.lua',
        '--lua-filter=' . $gendocs . '/lua_filters/makeup.lua', '-o', $path
    ];
    $process = proc_open($args, [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
    if (!is_resource($process)) throw new RuntimeException('Cannot start Pandoc.');
    fwrite($pipes[0], <<<'MD'
---
accent_palette:
  accent: '#5CAC34'
---

{style pstyle=sandwich size=12pt}First **bold** paragraph.

{style pstyle="sandwich"}Second [linked ☑](https://example.com) paragraph with a note.^[Footnote content.]

{style pstyle=sandwich size=8pt}Eight point.

{style pstyle=sandwich size=10pt}Ten point.

{style pstyle=sandwich size=20pt}Twenty point.

{style pstyle=sandwich size=2pt}Tiny point.

{style pstyle=sandwich size=200pt}Huge point.

{style pstyle=sandwich color=accent}[Green link](https://example.com) and **green text**.

{style pstyle=sandwich color=#123456}Custom color.

Ordinary paragraph.
MD);
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]); fclose($pipes[1]);
    $stderr = stream_get_contents($pipes[2]); fclose($pipes[2]);
    if (proc_close($process) !== 0) throw new RuntimeException("Pandoc failed: $stderr $stdout");
    $processor = new WordSandwichPostProcessor($gendocs . '/lua_filters/makeup_styles/markdown_styles.json');
    foreach (['reference_palette.dotx', 'reference_template.dotx'] as $reference) {
        $processor->validateReference($gendocs . '/templates/' . $reference);
    }
    $symbols = new WordSymbolPostProcessor(new WordSymbolFontEmbedder(
        $gendocs . '/fonts/NotoSansSymbols2/NotoSansSymbols2-Regular-subset.ttf',
        $gendocs . '/fonts/NotoSansSymbols2/OFL.txt'
    ));
    if ($symbols->process($path) !== 1) throw new RuntimeException('Word symbol formatting was not applied.');
    $badReference = tempnam(sys_get_temp_dir(), 'hoa-bad-ref-');
    if ($badReference === false || !copy($gendocs . '/templates/reference_palette.dotx', $badReference)) {
        throw new RuntimeException('Cannot create an invalid reference fixture.');
    }
    try {
        $referenceZip = new ZipArchive();
        if ($referenceZip->open($badReference) !== true) throw new RuntimeException('Cannot open reference fixture.');
        $referenceStyles = new DOMDocument();
        if (!$referenceStyles->loadXML($referenceZip->getFromName('word/styles.xml'), LIBXML_NONET)) {
            throw new RuntimeException('Cannot read reference styles.');
        }
        $referenceXp = new DOMXPath($referenceStyles);
        $referenceXp->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
        $style = $referenceXp->query('//w:style[@w:styleId="sandwich"]')->item(0);
        if (!$style) throw new RuntimeException('Reference fixture has no sandwich style.');
        $style->parentNode->removeChild($style);
        if (!$referenceZip->addFromString('word/styles.xml', $referenceStyles->saveXML()) || !$referenceZip->close()) {
            throw new RuntimeException('Cannot save invalid reference fixture.');
        }
        $before = hash_file('sha256', $path);
        try {
            $processor->process($path, $badReference);
            throw new RuntimeException('Missing reference style was not rejected.');
        } catch (RuntimeException $error) {
            if (!str_contains($error->getMessage(), 'sandwich')) throw $error;
        }
        if (hash_file('sha256', $path) !== $before) throw new RuntimeException('Failed styling changed the Word output.');
        echo "PASS missing reference style is rejected without changing output\n";
    } finally {
        if (file_exists($badReference) && !unlink($badReference)) error_log("Cannot remove reference fixture: $badReference");
    }
    if ($processor->process($path, $gendocs . '/templates/reference_palette.dotx') !== 9) {
        throw new RuntimeException('Expected nine sandwich paragraphs.');
    }
    $zip = new ZipArchive();
    if ($zip->open($path) !== true) throw new RuntimeException('Cannot open Word test output.');
    try {
        $document = new DOMDocument();
        $xml = $zip->getFromName('word/document.xml');
        if ($xml === false || !$document->loadXML($xml, LIBXML_NONET)) throw new RuntimeException('Invalid Word document XML.');
        $xp = new DOMXPath($document);
        $xp->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
        $checks = [
            'paragraphs use native style in separate tables' =>
                $xp->query('//w:tbl[w:tblPr/w:tblCaption[@w:val="HOA sandwich paragraph"]]/w:tr/w:tc/w:p[w:pPr/w:pStyle[@w:val="sandwich"]]')->length === 9,
            'adjacent tables have a separating paragraph' =>
                $xp->query('//w:tbl[w:tblPr/w:tblCaption]/following-sibling::*[1][self::w:p]/following-sibling::*[1][self::w:tbl[w:tblPr/w:tblCaption]]')->length === 8,
            'borders use paragraph colors and uncolored borders remain automatic' =>
                $xp->query('//w:tbl[w:tr/w:tc/w:p//w:t[contains(.,"Green link")]]/w:tblPr/w:tblBorders[w:top[@w:color="5CAC34"] and w:bottom[@w:color="5CAC34"]]')->length === 1
                && $xp->query('//w:tbl[w:tr/w:tc/w:p//w:t[contains(.,"Green link")]]//w:r[w:t="green text"]/w:rPr/w:color[@w:val="5CAC34"]')->length === 1
                && $xp->query('//w:tbl[w:tr/w:tc/w:p//w:t[contains(.,"Custom color")]]/w:tblPr/w:tblBorders[w:top[@w:color="123456"] and w:bottom[@w:color="123456"]]')->length === 1
                && $xp->query('//w:tbl[w:tr/w:tc/w:p//w:t[contains(.,"First")]]/w:tblPr/w:tblBorders[w:top[@w:color="auto"] and w:bottom[@w:color="auto"]]')->length === 1,
            '12-point padding is proportional' =>
                $xp->query('//w:tbl[w:tr/w:tc/w:p//w:t[contains(.,"First")]]/w:tblPr/w:tblCellMar[w:top[@w:w="20"] and w:bottom[@w:w="40"]]')->length === 1,
            'border scales with font size and respects Word limits' =>
                $xp->query('//w:tbl[w:tr/w:tc/w:p//w:t[contains(.,"Eight point")]]/w:tblPr/w:tblBorders[w:top[@w:sz="5"] and w:bottom[@w:sz="5"]]')->length === 1
                && $xp->query('//w:tbl[w:tr/w:tc/w:p//w:t[contains(.,"Ten point")]]/w:tblPr/w:tblBorders[w:top[@w:sz="6"] and w:bottom[@w:sz="6"]]')->length === 1
                && $xp->query('//w:tbl[w:tr/w:tc/w:p//w:t[contains(.,"First")]]/w:tblPr/w:tblBorders[w:top[@w:sz="7"] and w:bottom[@w:sz="7"]]')->length === 1
                && $xp->query('//w:tbl[w:tr/w:tc/w:p//w:t[contains(.,"Twenty point")]]/w:tblPr/w:tblBorders[w:top[@w:sz="12"] and w:bottom[@w:sz="12"]]')->length === 1
                && $xp->query('//w:tbl[w:tr/w:tc/w:p//w:t[contains(.,"Tiny point")]]/w:tblPr/w:tblBorders[w:top[@w:sz="2"] and w:bottom[@w:sz="2"]]')->length === 1
                && $xp->query('//w:tbl[w:tr/w:tc/w:p//w:t[contains(.,"Huge point")]]/w:tblPr/w:tblBorders[w:top[@w:sz="96"] and w:bottom[@w:sz="96"]]')->length === 1,
            'rich text and link survive' =>
                $xp->query('//w:r[w:t="bold"]/w:rPr/w:b')->length === 1
                && $xp->query('//w:tbl//w:hyperlink/w:r[w:t="☑"]')->length === 1
                && str_contains($zip->getFromName('word/_rels/document.xml.rels'), 'https://example.com'),
            'footnote and surrounding text survive' =>
                str_contains($zip->getFromName('word/footnotes.xml'), 'Footnote content.')
                && str_contains($document->textContent, 'First')
                && str_contains($document->textContent, 'Ordinary paragraph.'),
            'temporary markers are removed' => !str_contains($xml, 'HOAPara_') && !str_contains($xml, 'HOASym_'),
        ];
    } finally {
        $zip->close();
    }
    foreach ($checks as $label => $ok) {
        if (!$ok) throw new RuntimeException("FAIL $label");
        echo "PASS $label\n";
    }
    $hash = hash_file('sha256', $path);
    if ($processor->process($path) !== 0 || hash_file('sha256', $path) !== $hash) {
        throw new RuntimeException('Word paragraph styling is not idempotent.');
    }
    echo "PASS repeated processing is harmless\n";
} finally {
    if (file_exists($path) && !unlink($path)) error_log("Cannot remove Word style test output: $path");
}
