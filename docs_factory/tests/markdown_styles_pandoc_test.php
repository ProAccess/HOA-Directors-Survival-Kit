<?php

$gendocs = dirname(__DIR__) . '/gendocs';
$convert = static function (string $input, string $format) use ($gendocs): array {
    $process = proc_open([
        getenv('PANDOC_BIN') ?: 'pandoc', '-f', 'markdown+smart', '-t', $format, '-s',
        '--lua-filter=' . $gendocs . '/makeup.lua'
    ], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
    if (!is_resource($process)) throw new RuntimeException('Cannot start Pandoc.');
    fwrite($pipes[0], $input); fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]); fclose($pipes[1]);
    $errors = stream_get_contents($pipes[2]); fclose($pipes[2]);
    return [proc_close($process), $output, $errors];
};
[$status, $html, $errors] = $convert(
    "{style pstyle=\"sandwich\" size=12pt}Short **bold** [link](https://example.com) text.^[A footnote.]\n\n"
    . "Literal `{style pstyle=sandwich}` code.\n\n"
    . "**{style pstyle=sandwich}Styled bold** paragraph.\n", 'html');
if ($status !== 0) throw new RuntimeException("HTML conversion failed: $errors");
$document = new DOMDocument();
if (!$document->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
    throw new RuntimeException('Cannot parse the HTML output.');
}
$xp = new DOMXPath($document);
$span = $xp->query('//span[@class="hoa-sandwich"]')->item(0);
if ($xp->query('//span[@class="hoa-sandwich"]')->length !== 2
    || !$span instanceof DOMElement
    || !str_contains($span->getAttribute('style'), 'display:inline-block')
    || !str_contains($span->getAttribute('style'), 'font-size:12pt')
    || $xp->query('.//strong[text()="bold"]', $span)->length !== 1
    || $xp->query('.//a[@href="https://example.com"]', $span)->length !== 1
    || !str_contains($span->textContent, 'Short')
    || $xp->query('//code[text()="{style pstyle=sandwich}"]')->length !== 1
    || $xp->query('//strong[text()="Styled bold"]')->length !== 1
    || !str_contains($document->textContent, 'A footnote.')) {
    throw new RuntimeException('HTML lost style geometry, content, literal code, link, or footnote.');
}
echo "PASS HTML named styles preserve text, links, notes, and literal code\n";
$process = proc_open([
    getenv('PANDOC_BIN') ?: 'pandoc', '-f', 'markdown', '-t', 'html',
    '--lua-filter=' . $gendocs . '/facelift.lua'
], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
if (!is_resource($process)) throw new RuntimeException('Cannot start the compatibility filter.');
fwrite($pipes[0], '{style pstyle=sandwich}Legacy filter reference.'); fclose($pipes[0]);
$output = stream_get_contents($pipes[1]); fclose($pipes[1]);
$errors = stream_get_contents($pipes[2]); fclose($pipes[2]);
if (proc_close($process) !== 0 || !str_contains($output, 'class="hoa-sandwich"')) {
    throw new RuntimeException("The legacy filter reference did not load Markdown Makeup: $errors");
}
echo "PASS old filter references load Markdown Makeup\n";
[$status, $latex, $errors] = $convert('{style pstyle=sandwich; size=14pt}Sized paragraph.', 'latex');
if ($status !== 0 || !str_contains($latex, '\fontsize{14.00pt}')
    || !str_contains($latex, '\input{\detokenize{')
    || !str_contains($latex, '\begin{HOASandwich}Sized')) {
    throw new RuntimeException("LaTeX lost the style header, size, or content: $errors\n$latex");
}
echo "PASS LaTeX emits a font-sized named style and its header\n";
foreach ([
    '# {style pstyle=sandwich}Heading',
    '- {style pstyle=sandwich}List item',
    '{style pstyle=missing}Text',
    '{style pstyle=sandwich align=right}Text',
    '{style pstyle=sandwich}![Image](example.png)',
] as $input) {
    [$status, , $errors] = $convert($input, 'html');
    if ($status === 0 || !str_contains($errors, 'HOA_MARKDOWN_STYLE_ERROR:')) {
        throw new RuntimeException("Unsupported style did not report an error: $input\n$errors");
    }
}
echo "PASS unsupported named styles and contexts fail explicitly\n";
