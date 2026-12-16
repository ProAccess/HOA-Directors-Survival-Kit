<?php

require_once dirname(__DIR__) . '/src/WordRunSizeResolver.php';
require_once dirname(__DIR__) . '/src/WordSymbolRunStyler.php';
require_once dirname(__DIR__) . '/src/WordSymbolFontEmbedder.php';
require_once dirname(__DIR__) . '/src/WordSymbolPostProcessor.php';

use HOAKit\WordSymbolFontEmbedder;
use HOAKit\WordSymbolPostProcessor;

$base = dirname(__DIR__, 2);
$gendocs = $base . '/docs_factory/gendocs';
$path = tempnam(sys_get_temp_dir(), 'hoa-pipeline-');
if ($path === false) throw new RuntimeException('Cannot create Word pipeline test file.');
try {
    $process = proc_open([
        getenv('PANDOC_BIN') ?: 'pandoc', '-f', 'markdown', '-t', 'docx',
        '--lua-filter=' . $gendocs . '/lua_filters/inline-symbol.lua',
        '--lua-filter=' . $gendocs . '/lua_filters/makeup.lua',
        '--reference-doc=' . $gendocs . '/templates/reference_template.dotx',
        '-o', $path
    ], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, $base);
    if (!is_resource($process)) throw new RuntimeException('Cannot start Pandoc.');
    fwrite($pipes[0], <<<'MD'
---
table_font_size: 10pt
---

# Heading ☐(s12pt)

Body ☐(s1.4x, c#336699, y-2px) ☐(optional).

[Link ☑](https://example.com) and `literal ☐(1.3)` and **bold** {style size=14pt color=#123456 align=center lineheight=1.5}

Several styled symbols: ☐ ☑ ☒ ▢ {style size=16pt}

| Mark | Choice |
|---|---|
| ☐ | [☒(s10pt)](https://example.com/choice) |

- List item ▢

Footnote reference.[^note]

[^note]: Footnote ☐(s12pt)

```
☐(1.3)
```
MD);
    fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]); fclose($pipes[1]);
    $err = stream_get_contents($pipes[2]); fclose($pipes[2]);
    if (proc_close($process) !== 0) throw new RuntimeException("Pandoc failed: $err $out");
    $processor = new WordSymbolPostProcessor(new WordSymbolFontEmbedder(
        $gendocs . '/fonts/NotoSansSymbols2/NotoSansSymbols2-Regular-subset.ttf',
        $gendocs . '/fonts/NotoSansSymbols2/OFL.txt'
    ));
    $initialHash = hash_file('sha256', $path);
    try {
        (new WordSymbolPostProcessor(new WordSymbolFontEmbedder(
            $gendocs . '/fonts/NotoSansSymbols2/nonexistent.ttf',
            $gendocs . '/fonts/NotoSansSymbols2/OFL.txt'
        )))->process($path);
        throw new LogicException('Missing font unexpectedly succeeded.');
    } catch (RuntimeException $error) {
        if (hash_file('sha256', $path) !== $initialHash) {
            throw new RuntimeException('Failed symbol processing modified the original Word file.');
        }
        echo "PASS missing font fails without modifying output\n";
    }
    $collision = tempnam(sys_get_temp_dir(), 'hoa-collision-');
    if ($collision === false || !copy($path, $collision)) throw new RuntimeException('Cannot create collision test file.');
    try {
        $collisionZip = new ZipArchive();
        if ($collisionZip->open($collision) !== true) throw new RuntimeException('Cannot open collision test file.');
        $data = $collisionZip->getFromName('word/document.xml');
        $data = str_replace('<w:bookmarkStart w:id="1000000001"',
            '<w:bookmarkStart w:id="1000000001" w:name="Foreign"/><w:bookmarkStart w:id="1000000001"',
            $data, $replacements);
        if ($replacements !== 1 || !$collisionZip->addFromString('word/document.xml', $data) || !$collisionZip->close()) {
            throw new RuntimeException('Cannot prepare collision test.');
        }
        $collisionHash = hash_file('sha256', $collision);
        try {
            $processor->process($collision);
            throw new LogicException('Bookmark collision unexpectedly succeeded.');
        } catch (RuntimeException $error) {
            if (hash_file('sha256', $collision) !== $collisionHash) {
                throw new RuntimeException('Bookmark collision modified the original Word file.');
            }
            echo "PASS bookmark collision fails without modifying output\n";
        }
    } finally {
        unlink($collision);
    }
    if (!chmod($path, 0644)) throw new RuntimeException('Cannot prepare output permissions.');
    $count = $processor->process($path);
    $zip = new ZipArchive();
    if ($zip->open($path) !== true) throw new RuntimeException('Cannot open processed DOCX.');
    $doc = new DOMDocument();
    if (!$doc->loadXML($zip->getFromName('word/document.xml'), LIBXML_NONET)) throw new RuntimeException('Invalid document XML.');
    $xp = new DOMXPath($doc);
    $xp->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
    $footnotes = new DOMDocument();
    if (!$footnotes->loadXML($zip->getFromName('word/footnotes.xml'), LIBXML_NONET)) throw new RuntimeException('Invalid footnotes XML.');
    $footXp = new DOMXPath($footnotes);
    $footXp->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
    clearstatcache(true, $path);
    $checks = [
        'all twelve symbols processed' => $count === 12,
        'output permissions are preserved' => (fileperms($path) & 0777) === 0644,
        'temporary bookmarks removed' => $xp->query('//w:bookmarkStart[starts-with(@w:name,"HOASym_") or starts-with(@w:name,"HOAPara_")]')->length === 0,
        'heading uses absolute point size' => $xp->evaluate('string(//w:p[w:pPr/w:pStyle[@w:val="Heading1"]]//w:r[w:t="☐"]/w:rPr/w:sz/@w:val)') === '24',
        'body uses relative size, color, and offset' => $xp->query('//w:r[w:t="☐"]/w:rPr[w:sz[@w:val="34"] and w:color[@w:val="336699"] and w:position[@w:val="-3"]]')->length === 1,
        'default table symbol is 1.15 times 10 points' => $xp->evaluate('string(//w:tbl//w:r[w:t="☐"]/w:rPr/w:sz/@w:val)') === '23',
        'table hyperlink retains symbol and destination' => $xp->query('//w:tbl//w:hyperlink/w:r[w:t="☒"]/w:rPr/w:sz[@w:val="20"]')->length === 1
            && str_contains($zip->getFromName('word/_rels/document.xml.rels'), 'https://example.com/choice'),
        'list symbol is formatted' => $xp->query('//w:p[w:pPr/w:numPr]//w:r[w:t="▢"]/w:rPr/w:rFonts[@w:ascii="HOA Inline Symbols"]')->length === 1,
        'footnote symbol is formatted and its markers removed' => $footXp->query('//w:r[w:t="☐"]/w:rPr/w:sz[@w:val="24"]')->length === 1
            && $footXp->query('//w:bookmarkStart[starts-with(@w:name,"HOASym_")]')->length === 0,
        'styled paragraph link survives and uses the 1.15 default' => $xp->query('//w:hyperlink/w:r[w:t="☑"]/w:rPr/w:sz[@w:val="32"]')->length === 1
            && str_contains($zip->getFromName('word/_rels/document.xml.rels'), 'https://example.com'),
        'styled paragraph keeps inline code and bold' => $xp->query('//w:r[w:t="literal ☐(1.3)"]/w:rPr/w:rStyle[@w:val="VerbatimChar"]')->length === 1
            && $xp->query('//w:r[w:t="bold"]/w:rPr/w:b')->length === 1,
        'styled paragraph keeps alignment and ordered line spacing' => $xp->query('//w:p[w:hyperlink] /w:pPr/w:jc[@w:val="center"]')->length === 1
            && $xp->query('//w:p[w:hyperlink]/w:pPr/w:spacing[following-sibling::w:jc]')->length === 1,
        'multiple styled symbols have no literal bookmark markup' => !str_contains($doc->textContent, '<w:bookmark')
            && $xp->query('//w:p[w:r/w:t="Several styled symbols:"]//w:r[w:rPr/w:rFonts[@w:ascii="HOA Inline Symbols"]]')->length === 4,
        'ordinary parenthetical is preserved' => str_contains($doc->textContent, '(optional).'),
        'fenced code is unchanged' => str_contains($doc->textContent, '☐(1.3)'),
        'embedded font exists' => str_contains($zip->getFromName('word/fontTable.xml'), 'w:subsetted="1"'),
    ];
    $zip->close();
    $processedHash = hash_file('sha256', $path);
    $checks['a document without markers is unchanged'] = $processor->process($path) === 0
        && hash_file('sha256', $path) === $processedHash;
    $failed = false;
    foreach ($checks as $label => $ok) {
        echo ($ok ? 'PASS ' : 'FAIL ') . $label . "\n";
        $failed = $failed || !$ok;
    }
    if ($failed) exit(1);
} finally {
    unlink($path);
}
