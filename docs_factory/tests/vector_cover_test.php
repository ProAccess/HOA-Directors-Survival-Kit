<?php

// Load only the conversion helpers, without the authenticated HTTP entry point.
$source = file_get_contents(dirname(__DIR__) . '/utilities/convert_md.php');
foreach (['resolve_cover_path', 'resolve_cover_path_for_html', 'prepare_cover_svg', 'resolve_cover_svg', 'resolve_cover_svg_for_html', 'embed_cover_svg_in_docx',
    'rasterize_cover_svg_for_docx', 'convert_cover_asset_to_pdf', 'resolve_cover_pdf_for_prepend'] as $name) {
    $start = strpos($source, 'function ' . $name . '(');
    if ($start === false) throw new RuntimeException('Missing helper: ' . $name);
    $tokens = token_get_all('<?php ' . substr($source, $start));
    $code = '';
    $depth = 0;
    $opened = false;
    foreach (array_slice($tokens, 1) as $token) {
        $text = is_array($token) ? $token[1] : $token;
        $code .= $text;
        if (!is_array($token) && $token === '{') {
            $opened = true;
            $depth++;
        }
        if (!is_array($token) && $token === '}' && --$depth === 0 && $opened) break;
    }
    eval($code);
}
define('RSVG_BIN', 'rsvg-convert');
$logs = [];
function cover_log($message)
{
    global $logs;
    $logs[] = $message;
}
function checkVector(bool $ok, string $label): void
{
    if (!$ok) throw new RuntimeException($label);
    echo "PASS $label\n";
}
function runVectorCommand(array $command): string
{
    $process = proc_open($command, [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
    if (!is_resource($process)) throw new RuntimeException('Cannot start validation command');
    fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    if (proc_close($process) !== 0) throw new RuntimeException($err);
    return $out;
}

$dir = realpath(sys_get_temp_dir()) . '/vector-cover-' . bin2hex(random_bytes(8));
mkdir($dir);
mkdir($dir . '/cover');
$temporaryAssets = [];
$svg = '<svg xmlns="http://www.w3.org/2000/svg" width="612" height="792" viewBox="0 0 612 792">'
    . '<rect width="612" height="792" fill="white"/>'
    . '<text x="30" y="80" font-size="30">VECTOR COVER TEST</text>'
    . '<image href="../photo.png" x="20" y="100" width="50" height="50"/></svg>';
file_put_contents($dir . '/cover/saved.svg', $svg);
file_put_contents($dir . '/photo.svg', '<svg xmlns="http://www.w3.org/2000/svg" width="50" height="50"><rect width="50" height="50" fill="blue"/></svg>');
try {
    runVectorCommand(['rsvg-convert', '-f', 'png', '-o', $dir . '/photo.png', $dir . '/photo.svg']);
    $meta = ['output_svg' => 'cover/saved.svg', 'output_png' => 'photo.png'];
    $prepared = prepare_cover_svg($dir . '/cover/saved.svg', $dir);
    checkVector(str_contains($prepared, 'data:image/png;base64,'), 'SVG linked photos become embedded data');
    checkVector(!str_contains($prepared, '../photo.png'), 'embedded SVG needs no external photo file');
    checkVector(file_get_contents($dir . '/cover/saved.svg') === $svg, 'source SVG stays unchanged');
    $htmlSource = resolve_cover_svg_for_html($meta, $dir);
    checkVector(str_starts_with($htmlSource, 'data:image/svg+xml;base64,'), 'HTML uses an embedded SVG even when a raster asset exists');
    $htmlSvg = base64_decode(substr($htmlSource, strlen('data:image/svg+xml;base64,')), true);
    checkVector($htmlSvg === $prepared, 'HTML embeds vector artwork with its linked photo included');
    checkVector(resolve_cover_svg_for_html(['template' => 'saved.svg'], $dir) === $htmlSource, 'HTML supports template-local SVG');
    $htmlStart = strpos($source, '// Prepend cover (HTML only)');
    $htmlEnd = strpos($source, '// Find where to insert content', $htmlStart);
    $injectHtmlCover = substr($source, $htmlStart, $htmlEnd - $htmlStart);
    $format = 'html_document';
    $markdown_path_file = $dir . '/body.md';
    $coverMeta = $meta + ['enabled' => true, 'output_jpg' => null];
    $htmlContent = '<html><body><p>Body text</p></body></html>';
    eval($injectHtmlCover);
    checkVector(str_contains($htmlContent, 'src="data:image/svg+xml;base64,'), 'actual HTML injection chooses SVG over PNG');
    checkVector(substr_count($htmlContent, 'id="cover-page"') === 1, 'HTML has one cover');
    eval($injectHtmlCover);
    checkVector(substr_count($htmlContent, 'id="cover-page"') === 1, 'HTML injection does not duplicate an existing cover');
    $coverMeta['output_svg'] = 'missing.svg';
    $htmlContent = '<html><body><p>Body text</p></body></html>';
    eval($injectHtmlCover);
    checkVector(str_contains($htmlContent, 'src="photo.png"'), 'actual HTML injection falls back to PNG');
    $coverMeta['enabled'] = false;
    $htmlContent = '<html><body><p>Body text</p></body></html>';
    eval($injectHtmlCover);
    checkVector(!str_contains($htmlContent, 'cover-page'), 'disabled HTML cover stays disabled');

    $pdf = resolve_cover_pdf_for_prepend($meta, $dir);
    checkVector($pdf !== null && $pdf['is_temp'], 'SVG cover converts to PDF');
    $temporaryAssets[] = $pdf['path'];
    $text = runVectorCommand(['pdftotext', $pdf['path'], '-']);
    checkVector(str_contains($text, 'VECTOR COVER TEST'), 'PDF retains selectable vector text rather than a full-page bitmap');
    $images = runVectorCommand(['pdfimages', '-list', $pdf['path']]);
    checkVector((bool)preg_match('/image\s+50\s+50/', $images), 'linked photo survives SVG-to-PDF conversion');
    checkVector(str_contains(implode("\n", $logs), 'PDF cover selected: ' . $dir . '/cover/saved.svg'), 'SVG wins when raster cover also exists');
    $png = rasterize_cover_svg_for_docx($dir . '/cover/saved.svg', $dir);
    checkVector($png !== null, 'Word compatibility fallback renders from the same SVG');
    $temporaryAssets[] = $png['path'];

    // Start with a real Pandoc DOCX and attach the vector extension to its image.
    file_put_contents($dir . '/body.md', "![](" . $png['path'] . ")\n\nBody text\n");
    runVectorCommand(['pandoc', $dir . '/body.md', '-o', $dir . '/body.docx']);
    $zip = new ZipArchive();
    checkVector($zip->open($dir . '/body.docx') === true, 'real Word package opens');
    $rels = new DOMDocument();
    $rels->loadXML($zip->getFromName('word/_rels/document.xml.rels'));
    $documentXml = embed_cover_svg_in_docx($zip, $rels, $zip->getFromName('word/document.xml'), $prepared);
    $zip->addFromString('word/document.xml', $documentXml);
    $zip->addFromString('word/_rels/document.xml.rels', $rels->saveXML());
    $zip->close();
    $zip->open($dir . '/body.docx');
    $doc = new DOMDocument();
    checkVector($doc->loadXML($zip->getFromName('word/document.xml')), 'DOCX drawing XML remains valid');
    $xp = new DOMXPath($doc);
    $xp->registerNamespace('a', 'http://schemas.openxmlformats.org/drawingml/2006/main');
    $xp->registerNamespace('asvg', 'http://schemas.microsoft.com/office/drawing/2016/SVG/main');
    $xp->registerNamespace('r', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships');
    checkVector($xp->query('//a:blip/asvg:svgBlip')->length === 0, 'SVG extension is not a direct blip child');
    $vectorNode = $xp->query('//a:blip/a:extLst/a:ext/asvg:svgBlip')->item(0);
    checkVector($vectorNode !== null, 'Word SVG extension is present');
    $svgRid = $vectorNode->getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'embed');
    $rx = new DOMXPath($rels);
    $rx->registerNamespace('pr', 'http://schemas.openxmlformats.org/package/2006/relationships');
    $rel = $rx->query('/pr:Relationships/pr:Relationship[@Id="' . $svgRid . '"]')->item(0);
    checkVector($zip->getFromName('word/' . $rel->getAttribute('Target')) === $prepared, 'SVG relationship targets embedded vector artwork');
    $rasterRid = $xp->query('//a:blip')->item(0)->getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'embed');
    checkVector($rx->query('/pr:Relationships/pr:Relationship[@Id="' . $rasterRid . '"]')->length === 1, 'legacy raster fallback relationship remains');
    checkVector(str_contains($zip->getFromName('[Content_Types].xml'), 'image/svg+xml'), 'SVG content type registered');
    $zip->close();

    file_put_contents($dir . '/cover/broken.svg', str_replace('../photo.png', 'missing.png', $svg));
    checkVector(prepare_cover_svg($dir . '/cover/broken.svg', $dir) === null, 'missing photo is reported instead of exporting incomplete vector artwork');
    checkVector(resolve_cover_svg_for_html(['output_svg' => 'cover/broken.svg'], $dir) === null, 'HTML permits raster fallback when SVG has missing photos');
    checkVector(resolve_cover_svg_for_html(['output_svg' => 'missing.svg'], $dir) === null, 'HTML permits raster fallback when SVG is absent');
    checkVector(resolve_cover_svg(['output_svg' => 'missing.svg', 'template' => 'saved.svg'], $dir) === $dir . '/cover/saved.svg', 'template-local SVG is a fallback');
    $fallback = resolve_cover_pdf_for_prepend(['output_svg' => 'missing.svg', 'output_pdf' => $pdf['path']], $dir);
    checkVector($fallback['path'] === $pdf['path'] && !$fallback['is_temp'], 'saved PDF remains available when SVG is absent');
} finally {
    foreach ($temporaryAssets as $asset) {
        if (is_file($asset)) unlink($asset);
    }
    foreach (['cover/saved.svg', 'cover/broken.svg', 'photo.png', 'photo.svg', 'body.md', 'body.docx'] as $file) {
        if (is_file($dir . '/' . $file)) unlink($dir . '/' . $file);
    }
    rmdir($dir . '/cover');
    rmdir($dir);
}
