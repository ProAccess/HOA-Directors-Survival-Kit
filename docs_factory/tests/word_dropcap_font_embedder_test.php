<?php

require_once dirname(__DIR__) . '/src/WordSymbolFontEmbedder.php';

use HOAKit\WordFontEmbedder;
use HOAKit\WordSymbolFontEmbedder;

$base = dirname(__DIR__, 2);
$fonts = $base . '/docker/fonts/';
$symbol = $base . '/docs_factory/gendocs/fonts/NotoSansSymbols2/';
$path = tempnam(sys_get_temp_dir(), 'hoa-dropcap-font-');
if ($path === false) throw new RuntimeException('Cannot create a test document.');

try {
    $process = proc_open([getenv('PANDOC_BIN') ?: 'pandoc', '-f', 'markdown', '-t', 'docx', '-o', $path],
        [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
    if (!is_resource($process)) throw new RuntimeException('Cannot start Pandoc.');
    fwrite($pipes[0], "A paragraph with [a link](https://example.com).\n");
    fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]); fclose($pipes[1]);
    $err = stream_get_contents($pipes[2]); fclose($pipes[2]);
    if (proc_close($process) !== 0) throw new RuntimeException("Pandoc failed: $err $out");
    $zip = new ZipArchive();
    if ($zip->open($path) !== true) throw new RuntimeException('Cannot open test DOCX.');
    $document = $zip->getFromName('word/document.xml');
    $embedder = new WordFontEmbedder();
    $notoLicense = $fonts . 'Noto_Sans/OFL.txt';
    (new WordSymbolFontEmbedder($symbol . 'NotoSansSymbols2-Regular-subset.ttf', $symbol . 'OFL.txt'))->embed($zip);
    if (!$zip->close()) throw new RuntimeException('Cannot save the symbol font.');
    if ($zip->open($path) !== true) throw new RuntimeException('Cannot reopen the symbol test DOCX.');
    $embedder->embedMany($zip, [
        ['family' => 'Noto Sans', 'face' => 'Bold', 'fontFile' => $fonts . 'Noto_Sans/static/NotoSans-Bold.ttf', 'licenseFile' => $notoLicense],
        ['family' => 'Noto Sans', 'face' => 'Regular', 'fontFile' => $fonts . 'Noto_Sans/static/NotoSans-Regular.ttf', 'licenseFile' => $notoLicense],
        ['family' => 'Mea Culpa', 'face' => 'Regular', 'fontFile' => $fonts . 'MeaCulpa/MeaCulpa-Regular.ttf', 'licenseFile' => $fonts . 'MeaCulpa/OFL.txt'],
    ]);
    if (!$zip->close()) throw new RuntimeException('Cannot save test DOCX.');
    if ($zip->open($path) !== true) throw new RuntimeException('Cannot reopen test DOCX.');
    try {
        $embedder->embed($zip, 'Noto Sans', 'Regular', $fonts . 'Noto_Sans/static/NotoSans-Regular.ttf', $notoLicense);
        throw new LogicException('A duplicate embedded face was accepted.');
    } catch (RuntimeException $error) {
        if (!str_contains($error->getMessage(), 'already contains')) throw $error;
    }
    $fontTable = new DOMDocument();
    if (!$fontTable->loadXML($zip->getFromName('word/fontTable.xml'), LIBXML_NONET)) {
        throw new RuntimeException('Cannot read the Word font table.');
    }
    $xp = new DOMXPath($fontTable);
    $w = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
    $r = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    $xp->registerNamespace('w', $w);
    $relationships = new DOMDocument();
    if (!$relationships->loadXML($zip->getFromName('word/_rels/fontTable.xml.rels'), LIBXML_NONET)) {
        throw new RuntimeException('Cannot read Word font relationships.');
    }
    $rx = new DOMXPath($relationships);
    $rx->registerNamespace('p', 'http://schemas.openxmlformats.org/package/2006/relationships');
    foreach ([
        ['Noto Sans', 'Regular', $fonts . 'Noto_Sans/static/NotoSans-Regular.ttf', $notoLicense],
        ['Noto Sans', 'Bold', $fonts . 'Noto_Sans/static/NotoSans-Bold.ttf', $notoLicense],
        ['Mea Culpa', 'Regular', $fonts . 'MeaCulpa/MeaCulpa-Regular.ttf', $fonts . 'MeaCulpa/OFL.txt'],
    ] as [$family, $face, $font, $license]) {
        $entry = $xp->query('/w:fonts/w:font[@w:name="' . $family . '"]/w:embed' . $face)->item(0);
        if (!$entry instanceof DOMElement || $entry->hasAttributeNS($w, 'subsetted')) {
            throw new RuntimeException("Full $family $face font is missing or marked as a subset.");
        }
        $id = $entry->getAttributeNS($r, 'id');
        $target = $rx->evaluate('string(/p:Relationships/p:Relationship[@Id="' . $id . '"]/@Target)');
        $encoded = $zip->getFromName('word/' . $target);
        $key = hex2bin(str_replace(['{', '}', '-'], '', $entry->getAttributeNS($w, 'fontKey')));
        if ($encoded === false || $key === false || strlen($key) !== 16) {
            throw new RuntimeException("Invalid $family $face font data.");
        }
        $key = strrev($key);
        for ($i = 0; $i < 32; $i++) $encoded[$i] = $encoded[$i] ^ $key[$i % 16];
        $licenseName = preg_replace('/\.odttf$/', '-OFL.txt', 'word/' . $target);
        if ($encoded !== file_get_contents($font) || $zip->getFromName($licenseName) !== file_get_contents($license)) {
            throw new RuntimeException("The $family $face font or license did not survive embedding.");
        }
    }
    if ($xp->query('/w:fonts/w:font[@w:name="Noto Sans"]/w:embedRegular/following-sibling::w:embedBold')->length !== 1
        || $xp->query('/w:fonts/w:font[@w:name="HOA Inline Symbols"]/w:embedRegular[@w:subsetted="1"]')->length !== 1
        || $zip->getFromName('word/document.xml') !== $document) {
        throw new RuntimeException('Embedding disturbed another font or the document.');
    }
    if (!$zip->close()) throw new RuntimeException('Cannot close test DOCX.');
    echo "PASS full editable fonts, face ordering, licenses, and symbol coexistence\n";
} finally {
    if (file_exists($path) && !unlink($path)) error_log("Cannot remove test DOCX: $path");
}
