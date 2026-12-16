<?php

require_once dirname(__DIR__) . '/src/WordSymbolFontEmbedder.php';

use HOAKit\WordSymbolFontEmbedder;

$base = dirname(__DIR__);
$fontPath = $base . '/gendocs/fonts/NotoSansSymbols2/NotoSansSymbols2-Regular-subset.ttf';
$licensePath = $base . '/gendocs/fonts/NotoSansSymbols2/OFL.txt';
$path = tempnam(sys_get_temp_dir(), 'hoa-font-');
if ($path === false) throw new RuntimeException('Cannot create a test document.');
try {
    $process = proc_open([getenv('PANDOC_BIN') ?: 'pandoc', '-f', 'markdown', '-t', 'docx', '-o', $path],
        [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
    if (!is_resource($process)) throw new RuntimeException('Cannot start Pandoc.');
    fwrite($pipes[0], "Text [link](https://example.com).\n");
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[2]);
    if (proc_close($process) !== 0) throw new RuntimeException("Pandoc failed: $stderr $stdout");
    $zip = new ZipArchive();
    if ($zip->open($path) !== true) throw new RuntimeException('Cannot open test DOCX.');
    $originalDocument = $zip->getFromName('word/document.xml');
    $originalRelationships = $zip->getFromName('word/_rels/document.xml.rels');
    (new WordSymbolFontEmbedder($fontPath, $licensePath))->embed($zip);
    if (!$zip->close()) throw new RuntimeException('Cannot save test DOCX.');
    if ($zip->open($path) !== true) throw new RuntimeException('Cannot reopen test DOCX.');
    $fontXml = new DOMDocument();
    $fontXml->loadXML($zip->getFromName('word/fontTable.xml'), LIBXML_NONET);
    $xp = new DOMXPath($fontXml);
    $xp->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
    $xp->registerNamespace('r', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships');
    $node = $xp->query('/w:fonts/w:font[@w:name="HOA Inline Symbols"]/w:embedRegular')->item(0);
    if (!$node instanceof DOMElement) throw new RuntimeException('Missing embedded font metadata.');
    $guid = $node->getAttributeNS('http://schemas.openxmlformats.org/wordprocessingml/2006/main', 'fontKey');
    $relId = $node->getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'id');
    $rels = new DOMDocument();
    $rels->loadXML($zip->getFromName('word/_rels/fontTable.xml.rels'), LIBXML_NONET);
    $rx = new DOMXPath($rels);
    $rx->registerNamespace('p', 'http://schemas.openxmlformats.org/package/2006/relationships');
    $target = $rx->evaluate('string(/p:Relationships/p:Relationship[@Id="' . $relId . '"]/@Target)');
    $encoded = $zip->getFromName('word/' . $target);
    if ($encoded === false) throw new RuntimeException('Embedded font target is missing.');
    $key = hex2bin(str_replace(['{', '}', '-'], '', $guid));
    if ($key === false || strlen($key) !== 16) throw new RuntimeException('Invalid font GUID.');
    $key = strrev($key);
    for ($i = 0; $i < 32; $i++) $encoded[$i] = $encoded[$i] ^ $key[$i % 16];
    $licenseName = preg_replace('/\.odttf$/', '-OFL.txt', 'word/' . $target);
    $checks = [
        'font obfuscation round-trips the bundled subset' => $encoded === file_get_contents($fontPath),
        'font is explicitly marked as subsetted' => $node->getAttributeNS('http://schemas.openxmlformats.org/wordprocessingml/2006/main', 'subsetted') === '1',
        'font license is included in the package' => $zip->getFromName($licenseName) === file_get_contents($licensePath),
        'document and link relationships are unchanged' => $zip->getFromName('word/document.xml') === $originalDocument
            && $zip->getFromName('word/_rels/document.xml.rels') === $originalRelationships,
        'font content type is present' => str_contains($zip->getFromName('[Content_Types].xml'), 'application/vnd.openxmlformats-officedocument.obfuscatedFont'),
    ];
    $zip->close();
    $failed = false;
    foreach ($checks as $label => $ok) {
        echo ($ok ? 'PASS ' : 'FAIL ') . $label . "\n";
        $failed = $failed || !$ok;
    }
    if ($failed) exit(1);
} finally {
    unlink($path);
}
