<?php

$base = dirname(__DIR__, 2);
$gendocs = $base . '/docs_factory/gendocs';
$convert = static function (string $input, string $format, array $filters): array {
    $command = [getenv('PANDOC_BIN') ?: 'pandoc', '-f', 'markdown', '-t', $format];
    foreach ($filters as $filter) $command[] = '--lua-filter=' . $filter;
    $process = proc_open($command, [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
    if (!is_resource($process)) throw new RuntimeException('Cannot start Pandoc.');
    fwrite($pipes[0], $input); fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]); fclose($pipes[1]);
    $errors = stream_get_contents($pipes[2]); fclose($pipes[2]);
    return [proc_close($process), $output, $errors];
};
$input = <<<'MD'
☐(1.15) **Condition of non-conformance** within {formline width=50px thickness=1px color=#ccc} days.

Second {formline width=25px thickness=2px color=#336699} and {formline width=75px thickness=1px} lines.

Literal `{formline width=50px}`.

{formline width=100% thickness=1px color=#ccc}
MD;
foreach ([
    [$gendocs . '/lua_filters/inline-symbol.lua', $gendocs . '/lua_filters/makeup.lua'],
    [$gendocs . '/lua_filters/makeup.lua', $gendocs . '/lua_filters/inline-symbol.lua'],
] as $filters) {
    [$status, $html, $errors] = $convert($input, 'html', $filters);
    if ($status !== 0) throw new RuntimeException("HTML conversion failed: $errors");
    $doc = new DOMDocument();
    $doc->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    $xp = new DOMXPath($doc);
    $span = $xp->query('//span[@class="hoa-inline-symbol"]')->item(0);
    if (!$span instanceof DOMElement
        || !preg_match('/font-size:([\d.]+)em/', $span->getAttribute('style'), $match)
        || abs((float)$match[1] - 1.15) > 0.000001
        || $xp->query('//strong[text()="Condition of non-conformance"]')->length !== 1
        || !str_contains($html, 'width:50px;border-bottom:1px solid #CCCCCC')
        || !str_contains($html, 'width:25px;border-bottom:2px solid #336699')
        || !str_contains($html, 'width:75px;border-bottom:1px solid #000000')
        || !str_contains($html, 'display:block;width:100%;border-bottom:1px solid #CCCCCC')
        || !str_contains($html, '<code>{formline width=50px}</code>')
        || str_contains($html, 'nil')) {
        throw new RuntimeException('HTML lost formline CSS, symbol sizing, or inline formatting.');
    }
    echo "PASS HTML formline CSS, checkbox size, bold, multiple lines, and literal code in either filter order\n";
}
[$status, $html, $errors] = $convert('No ballot symbols here.', 'html', [$gendocs . '/lua_filters/inline-symbol.lua']);
if ($status !== 0 || str_contains($html, 'data:font/ttf;base64,')) {
    throw new RuntimeException("HTML without symbols should not embed the symbol font: $errors");
}
[$status, $plain, $errors] = $convert('Literal ☐(1.3).', 'plain', [$gendocs . '/lua_filters/inline-symbol.lua']);
[$baselineStatus, $baseline] = $convert('Literal ☐(1.3).', 'plain', []);
if ($status !== 0 || $baselineStatus !== 0 || $plain !== $baseline) {
    throw new RuntimeException("Unsupported output format should remain unchanged: $errors");
}
echo "PASS HTML without symbols omits the font and unsupported formats are unchanged\n";
[$status, , $errors] = $convert(
    'Text {formline width=100%width=50px thickness=1px color=#ccc} days.',
    'html', [$gendocs . '/lua_filters/makeup.lua']);
if ($status === 0 || !str_contains($errors, 'Invalid formline width')) {
    throw new RuntimeException('Malformed joined width settings must report an error.');
}
echo "PASS malformed formline width reports an actionable error\n";
[$status, $latex, $errors] = $convert($input, 'latex', [
    $gendocs . '/lua_filters/makeup.lua', $gendocs . '/lua_filters/inline-symbol.lua'
]);
if ($status !== 0 || !str_contains($latex, '\HOAInlineSymbol{2610}{R}{1.15000000}')
    || !preg_match('/\\\\textbf\{Condition of\s+non-conformance\}/', $latex)
    || !str_contains($latex, '\rule[0pt]{37.500pt}{0.750pt}')) {
    throw new RuntimeException("LaTeX lost inline symbol, bold, or formline: $errors\n$latex");
}
echo "PASS LaTeX retains inline symbol, bold, and formline dimensions\n";
[$status, $word, $errors] = $convert(
    "☐(1.15) **Condition of non-conformance** within {formline width=50px thickness=1px color=#ccc} days.",
    'docx', [$gendocs . '/lua_filters/inline-symbol.lua', $gendocs . '/lua_filters/makeup.lua']);
if ($status !== 0) throw new RuntimeException("Word conversion failed: $errors");
require_once $base . '/vendor/autoload.php';
$path = tempnam(sys_get_temp_dir(), 'hoa-formline-word-');
if ($path === false) throw new RuntimeException('Cannot create Word test output.');
try {
    if (file_put_contents($path, $word) === false) throw new RuntimeException('Cannot write Word test output.');
    $processor = new \HOAKit\WordSymbolPostProcessor(new \HOAKit\WordSymbolFontEmbedder(
        $gendocs . '/fonts/NotoSansSymbols2/NotoSansSymbols2-Regular-subset.ttf',
        $gendocs . '/fonts/NotoSansSymbols2/OFL.txt'
    ));
    if ($processor->process($path) !== 1) throw new RuntimeException('Word symbol was not finalized.');
    $zip = new ZipArchive();
    if ($zip->open($path) !== true) throw new RuntimeException('Cannot read Word test output.');
    try {
        $xml = $zip->getFromName('word/document.xml');
        $doc = new DOMDocument();
        if ($xml === false || !$doc->loadXML($xml, LIBXML_NONET)) throw new RuntimeException('Invalid Word test XML.');
        $xp = new DOMXPath($doc);
        $xp->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
        if ($xp->query('//w:r[w:t="☐"]/w:rPr/w:rFonts[@w:ascii="HOA Inline Symbols"]')->length !== 1
            || $xp->query('//w:r[w:t="Condition of non-conformance"]/w:rPr/w:b')->length !== 1
            || $xp->query('//w:r[w:rPr/w:u[@w:val="single"] and w:rPr/w:color[@w:val="CCCCCC"]]')->length !== 1
            || str_contains($doc->textContent, '<w:')
            || str_contains($xml, 'HOASym_')) {
            throw new RuntimeException('Word lost the formline, bold, or symbol formatting.');
        }
    } finally {
        $zip->close();
    }
    echo "PASS Word preserves raw formline XML, bold, and finalized symbol formatting\n";
} finally {
    if (!unlink($path)) error_log("Cannot remove Word test output: $path");
}
