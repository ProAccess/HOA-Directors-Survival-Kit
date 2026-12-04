<?php

$gendocs = dirname(__DIR__) . '/gendocs';
require_once $gendocs . '/lua_filters/makeup_styles/sandwich/pdf_header.php';
$header = createSandwichPdfHeader($gendocs);
try {
    $headerContent = file_get_contents($header);
    if ($headerContent === false
        || !str_contains($headerContent, $gendocs . '/lua_filters/makeup_styles/sandwich/sandwich.tex')
        || !str_contains($headerContent, $gendocs . '/lua_filters/makeup_styles/dropcap/dropcap.tex')) {
        throw new RuntimeException('PDF header does not reference the relocated style resource.');
    }
    echo "PASS PDF header resolves the relocated style resource\n";
} finally {
    if (!unlink($header)) throw new RuntimeException('Cannot remove temporary PDF style header.');
}
$convert = static function (string $input, string $format) use ($gendocs): array {
    $process = proc_open([
        getenv('PANDOC_BIN') ?: 'pandoc', '-f', 'markdown+smart', '-t', $format, '-s',
        '--lua-filter=' . $gendocs . '/lua_filters/makeup.lua'
    ], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
    if (!is_resource($process)) throw new RuntimeException('Cannot start Pandoc.');
    fwrite($pipes[0], $input); fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]); fclose($pipes[1]);
    $errors = stream_get_contents($pipes[2]); fclose($pipes[2]);
    return [proc_close($process), $output, $errors];
};
$italicInput = "{style style=italic font=\"Style Serif\"}Italic paragraph.\n\n"
    . "# {style style=\"italic\"}Italic heading\n\n"
    . "{style pstyle=sandwich style=italic}Italic sandwich.\n\n"
    . "{style pstyle=dropcap2 style=italic}Italic drop cap.\n";
[$status, $html, $errors] = $convert($italicInput, 'html');
if ($status !== 0) throw new RuntimeException("HTML italic conversion failed: $errors");
$document = new DOMDocument();
if (!$document->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
    throw new RuntimeException('Cannot parse HTML italic output.');
}
$xp = new DOMXPath($document);
$paragraph = $xp->query('//div[p[text()="Italic paragraph."]]')->item(0);
$heading = $xp->query('//h1[text()="Italic heading"]')->item(0);
$sandwich = $xp->query('//span[@class="hoa-sandwich"]')->item(0);
$dropcap = $xp->query('//div[@class="hoa-dropcap2"]')->item(0);
foreach ([$paragraph, $heading, $sandwich, $dropcap] as $element) {
    if (!$element instanceof DOMElement || !str_contains($element->getAttribute('style'), 'font-style:italic')) {
        throw new RuntimeException('HTML italic styling was lost from a paragraph, heading, or named style.');
    }
}
if (!str_contains($paragraph->getAttribute('style'), 'font-family:Style Serif')) {
    throw new RuntimeException('Style marker parsing altered a font name containing "Style".');
}
[$status, $latex, $errors] = $convert($italicInput, 'latex');
if ($status !== 0 || !str_contains($latex, '\\textit{Italic paragraph.}')
    || !preg_match('/\\\\textit\{Italic\s+heading\}/', $latex)
    || !str_contains($latex, '\\itshape \\begin{HOASandwich}')
    || !str_contains($latex, '\\itshape \\HOADropCap{2}')) {
    throw new RuntimeException("LaTeX italic styling was lost: $errors\n$latex");
}
[$status, $docx, $errors] = $convert(
    "{style style=italic}Italic Word paragraph.\n\n"
    . "# {style style=italic}Italic **Word** [heading](https://example.com) with *emphasis*\n", 'docx');
if ($status !== 0) throw new RuntimeException("Word italic conversion failed: $errors");
$path = tempnam(sys_get_temp_dir(), 'hoa-italic-');
if ($path === false || file_put_contents($path, $docx) !== strlen($docx)) {
    throw new RuntimeException('Cannot write the Word italic test document.');
}
try {
    $zip = new ZipArchive();
    if ($zip->open($path) !== true) throw new RuntimeException('Cannot open Word italic test document.');
    $xml = $zip->getFromName('word/document.xml');
    $relationships = $zip->getFromName('word/_rels/document.xml.rels');
    $zip->close();
    $wordDocument = new DOMDocument();
    if ($xml === false || !$wordDocument->loadXML($xml, LIBXML_NONET)) {
        throw new RuntimeException('Cannot parse the Word italic test document.');
    }
    $wordXPath = new DOMXPath($wordDocument);
    $wordXPath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
    $runs = $wordXPath->query('//w:body/w:p//w:r[w:t]');
    $italicRuns = $wordXPath->query('//w:body/w:p//w:r[w:t and w:rPr/w:i]');
    if ($runs->length === 0 || $italicRuns->length !== $runs->length
        || !str_contains($wordDocument->textContent, 'Italic Word paragraph.')
        || !str_contains($wordDocument->textContent, 'Italic Word heading')
        || $wordXPath->query('//w:p[w:pPr/w:pStyle[starts-with(@w:val,"Heading")]]//w:r[w:rPr/w:b]')->length === 0
        || $wordXPath->query('//w:p//w:rPr[count(w:i) > 1 or count(w:iCs) > 1]')->length !== 0
        || $wordXPath->query('//w:p[w:pPr/w:pStyle[starts-with(@w:val,"Heading")]]//w:hyperlink')->length !== 1
        || $relationships === false || !str_contains($relationships, 'https://example.com')) {
        throw new RuntimeException('Word italic styling or heading content was lost.');
    }
} finally {
    if (!unlink($path)) throw new RuntimeException('Cannot remove the Word italic test document.');
}
echo "PASS italic markers in HTML, LaTeX, and Word preserve style values\n";
[$status, $html, $errors] = $convert(
    "{style pstyle=\"sandwich\" size=12pt}Short **bold** [link](https://example.com) text.^[A footnote.]\n\n"
    . "Literal `{style pstyle=sandwich}` code.\n\n"
    . "**{style pstyle=sandwich}Styled bold** paragraph.\n\n"
    . "{style pstyle=sandwich lineheight=1.6}Custom line height.\n\n"
    . "{style size=12pt}Ordinary paragraph.\n", 'html');
if ($status !== 0) throw new RuntimeException("HTML conversion failed: $errors");
$document = new DOMDocument();
if (!$document->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
    throw new RuntimeException('Cannot parse the HTML output.');
}
$xp = new DOMXPath($document);
$span = $xp->query('//span[@class="hoa-sandwich"]')->item(0);
if ($xp->query('//span[@class="hoa-sandwich"]')->length !== 3
    || !$span instanceof DOMElement
    || !str_contains($span->getAttribute('style'), 'display:inline-block')
    || !str_contains($span->getAttribute('style'), 'font-size:12pt')
    || !str_contains($span->getAttribute('style'), 'line-height:normal')
    || !str_contains($span->getAttribute('style'), 'padding:0.150000000000em 0')
    || !str_contains($span->getAttribute('style'), 'border-top:0.075000000000em')
    || !str_contains($span->getAttribute('style'), 'border-bottom:0.075000000000em')
    || $xp->query('.//strong[text()="bold"]', $span)->length !== 1
    || $xp->query('.//a[@href="https://example.com"]', $span)->length !== 1
    || !str_contains($span->textContent, 'Short')
    || $xp->query('//code[text()="{style pstyle=sandwich}"]')->length !== 1
    || $xp->query('//strong[normalize-space(.)="Styled bold"]')->length !== 1
    || !str_contains($document->textContent, 'A footnote.')) {
    throw new RuntimeException('HTML lost style geometry, content, literal code, link, or footnote.');
}
$customSpan = $xp->query('//span[@class="hoa-sandwich" and normalize-space(.)="Custom line height."]')->item(0);
$ordinaryDiv = $xp->query('//div[p[text()="Ordinary paragraph."]]')->item(0);
if (!$customSpan instanceof DOMElement
    || !preg_match('/line-height:\s*normal;.*line-height:\s*1\.6(?:;|$)/', $customSpan->getAttribute('style'))
    || !$ordinaryDiv instanceof DOMElement
    || str_contains($ordinaryDiv->getAttribute('style'), 'line-height')) {
    throw new RuntimeException('HTML sandwich line height did not preserve the author override or ordinary paragraphs.');
}
echo "PASS HTML named styles preserve text, links, notes, and literal code\n";
[$status, $html, $errors] = $convert(
    "---\naccent_palette:\n  accent: '#5CAC34'\n---\n\n"
    . "{style pstyle=sandwich color=accent}Colored sandwich.\n", 'html');
if ($status !== 0) throw new RuntimeException("HTML colored sandwich conversion failed: $errors");
$document = new DOMDocument();
if (!$document->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
    throw new RuntimeException('Cannot parse the colored sandwich output.');
}
$xp = new DOMXPath($document);
$span = $xp->query('//span[@class="hoa-sandwich"]')->item(0);
if (!$span instanceof DOMElement || !str_contains($span->getAttribute('style'), 'color:#5CAC34')
    || !preg_match('/border-top:[^;]+ solid currentColor;/', $span->getAttribute('style'))
    || !preg_match('/border-bottom:[^;]+ solid currentColor;/', $span->getAttribute('style'))) {
    throw new RuntimeException('HTML sandwich borders do not use the paragraph color.');
}
echo "PASS HTML sandwich borders follow the paragraph color\n";
[$status, $html, $errors] = $convert(
    "{style pstyle=dropcap2 size=12pt}“This is a **bold** [link](https://example.com) with a note.^[A drop-cap note.]\n\n"
    . "{style pstyle=dropcap3 font=Georgia size=18pt}Élan continues over several lines.\n\n"
    . "{style pstyle=dropcap2}A\n\nFollowing paragraph.\n", 'html');
if ($status !== 0) throw new RuntimeException("HTML drop-cap conversion failed: $errors");
$document = new DOMDocument();
if (!$document->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
    throw new RuntimeException('Cannot parse the HTML drop-cap output.');
}
$xp = new DOMXPath($document);
$first = $xp->query('//div[@class="hoa-dropcap2"]/p')->item(0);
$second = $xp->query('//div[@class="hoa-dropcap3"]/p')->item(0);
$style = $xp->query('//style[contains(.,".hoa-dropcap2 > p::first-letter")]');
if ($xp->query('//div[@class="hoa-dropcap2"]')->length !== 2
    || !$first instanceof DOMElement || !$second instanceof DOMElement
    || !str_contains($first->textContent, '“This')
    || !str_contains($second->textContent, 'Élan')
    || $xp->query('.//strong[text()="bold"]', $first)->length !== 1
    || $xp->query('.//a[@href="https://example.com"]', $first)->length !== 1
    || !str_contains($document->textContent, 'A drop-cap note.')
    || $xp->query('//p[text()="Following paragraph."]')->length !== 1
    || $style->length !== 1
    || str_contains($style->item(0)->textContent, '@font-face')
    || !str_contains($style->item(0)->textContent, 'margin-right: var(--hoa-dropcap-gap, .2em)')
    || !str_contains($style->item(0)->textContent, 'initial-letter: 2')
    || !str_contains($style->item(0)->textContent, 'initial-letter: 3')
    || !str_contains($style->item(0)->textContent, '@supports (initial-letter: 2) or (-webkit-initial-letter: 2)')
    || !str_contains($style->item(0)->textContent, '-webkit-initial-letter: 2')
    || !str_contains($style->item(0)->textContent, '-webkit-initial-letter: 3')
    || !str_contains($style->item(0)->textContent, 'float: left')) {
    throw new RuntimeException('HTML drop caps lost content, formatting, fallback, or spacing.');
}
echo "PASS HTML drop caps preserve text and formatting with browser fallback\n";
$coloredInput = "---\naccent_palette:\n  accent-dark: '#123456'\n---\n\n"
    . "{style pstyle=dropcap2 color=#222222 dropcap.color=accent-dark}This paragraph keeps its body color.\n\n"
    . "{style pstyle=dropcap3 dropcap.color=#50ee40}Another paragraph.\n";
[$status, $html, $errors] = $convert($coloredInput, 'html');
if ($status !== 0) throw new RuntimeException("HTML colored drop-cap conversion failed: $errors");
$document = new DOMDocument();
if (!$document->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
    throw new RuntimeException('Cannot parse colored drop-cap HTML.');
}
$xp = new DOMXPath($document);
$first = $xp->query('//div[@class="hoa-dropcap2 hoa-dropcap-colored"]')->item(0);
$second = $xp->query('//div[@class="hoa-dropcap3 hoa-dropcap-colored"]')->item(0);
$style = $xp->query('//style[contains(.,".hoa-dropcap2 > p::first-letter")]')->item(0);
if (!$first instanceof DOMElement || !$second instanceof DOMElement || !$style
    || !str_contains($first->getAttribute('style'), 'color:#222222')
    || !str_contains($first->getAttribute('style'), '--hoa-dropcap-color:#123456')
    || !str_contains($second->getAttribute('style'), '--hoa-dropcap-color:#50EE40')
    || !str_contains($style->textContent, '.hoa-dropcap-colored > p::first-letter { color: var(--hoa-dropcap-color); }')) {
    throw new RuntimeException('HTML drop-cap color did not preserve the body color or resolve the palette.');
}
[$status, $latex, $errors] = $convert($coloredInput, 'latex');
if ($status !== 0
    || !str_contains($latex, '\\color[HTML]{222222}')
    || !str_contains($latex, '\\HOADropCap{2}{\\textcolor[HTML]{123456}{T}}{T}his')
    || !str_contains($latex, '\\HOADropCap{3}{\\textcolor[HTML]{50EE40}{A}}{A}nother')) {
    throw new RuntimeException("PDF drop-cap color did not affect only the initial: $errors\n$latex");
}
$fontInput = "{style pstyle=dropcap2 font=Georgia dropcap.font=sans dropcap.color=accent-dark}“Poppins text.”\n\n"
    . "{style pstyle=dropcap3 dropcap.font=Poppins}***Bold italic*** text.\n\n"
    . "{style pstyle=dropcap2 dropcap.font=serif}Élan continues.\n\n"
    . "{style pstyle=dropcap3 dropcap.font=Tinos}Tinos text.\n\n"
    . "{style pstyle=dropcap2 dropcap.font=decor}Decorative text.\n\n"
    . "{style pstyle=dropcap3 dropcap.font=\"Mea Culpa\"}Another paragraph.\n\n"
    . "{style pstyle=dropcap2}Unchanged paragraph.\n";
[$status, $html, $errors] = $convert($fontInput, 'html');
if ($status !== 0) throw new RuntimeException("HTML drop-cap font conversion failed: $errors");
$document = new DOMDocument();
if (!$document->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
    throw new RuntimeException('Cannot parse HTML drop-cap fonts.');
}
$xp = new DOMXPath($document);
$fontDivs = $xp->query('//div[contains(concat(" ", normalize-space(@class), " "), " hoa-dropcap-font ")]');
$fontStyle = $xp->query('//style[contains(.,".hoa-dropcap-font > p::first-letter")]')->item(0);
if ($fontDivs->length !== 6 || !$fontStyle
    || !str_contains($fontDivs->item(0)->getAttribute('style'), 'font-family:Georgia')
    || !str_contains($fontDivs->item(0)->getAttribute('style'), '--hoa-dropcap-font:"HOA Drop Cap Poppins"')
    || !str_contains($fontDivs->item(0)->getAttribute('style'), '--hoa-dropcap-gap:.05em')
    || !str_contains($fontDivs->item(1)->getAttribute('style'), '--hoa-dropcap-gap:.05em')
    || !str_contains($fontDivs->item(0)->getAttribute('style'), '--hoa-dropcap-color:')
    || !str_contains($fontDivs->item(2)->getAttribute('style'), '--hoa-dropcap-font:"HOA Drop Cap Tinos"')
    || !str_contains($fontDivs->item(2)->getAttribute('style'), '--hoa-dropcap-gap:.05em')
    || !str_contains($fontDivs->item(3)->getAttribute('style'), '--hoa-dropcap-gap:.05em')
    || !str_contains($fontDivs->item(4)->getAttribute('style'), '--hoa-dropcap-font:"HOA Drop Cap Mea Culpa"')
    || str_contains($fontDivs->item(4)->getAttribute('style'), '--hoa-dropcap-gap:')
    || str_contains($fontDivs->item(5)->getAttribute('style'), '--hoa-dropcap-gap:')
    || !str_contains($fontDivs->item(4)->getAttribute('class'), 'hoa-dropcap-decor')
    || !str_contains($fontDivs->item(5)->getAttribute('class'), 'hoa-dropcap-decor')
    || !str_contains($fontStyle->textContent, '-webkit-initial-letter: normal;')
    || !str_contains($fontStyle->textContent, 'margin-top: .1em;')
    || !str_contains($fontStyle->textContent, 'margin-bottom: -.1em;')
    || $xp->query('//div[@class="hoa-dropcap2"]/p[text()="Unchanged paragraph."]')->length !== 1
    || $xp->query('.//strong/em[text()="Bold italic"] | .//em/strong[text()="Bold italic"]', $fontDivs->item(1))->length !== 1) {
    throw new RuntimeException('HTML drop-cap font aliases did not preserve paragraph styling or content.');
}
preg_match_all('/@font-face \{ font-family: "HOA Drop Cap ([^"]+)"; font-style: ([^;]+); font-weight: ([^;]+); src: url\(data:font\/ttf;base64,([A-Za-z0-9+\/=]+)\) format\("truetype"\); \}/',
    $fontStyle->textContent, $fontFaces, PREG_SET_ORDER);
$expectedFonts = [
    'Poppins' => ['Poppins', 'Poppins', ['Regular', 'Bold']],
    'Tinos' => ['Tinos', 'Tinos', ['Regular', 'Bold']],
    'Mea Culpa' => ['MeaCulpa', 'MeaCulpa', ['Regular']],
];
if (count($fontFaces) !== 5) throw new RuntimeException('HTML did not embed each required font face exactly once.');
$seenFonts = [];
foreach ($fontFaces as $face) {
    [$directory, $prefix, $variants] = $expectedFonts[$face[1]] ?? throw new RuntimeException('Unexpected font face.');
    $variant = $face[3] === 'bold' ? 'Bold' : '';
    $variant .= $face[2] === 'italic' ? 'Italic' : '';
    $variant = $variant ?: 'Regular';
    if (isset($seenFonts[$face[1]][$variant]) || !in_array($variant, $variants, true)
        || base64_decode($face[4], true) !== file_get_contents(dirname(__DIR__, 2) . "/docker/fonts/$directory/$prefix-$variant.ttf")) {
        throw new RuntimeException("Embedded drop-cap font does not match $face[1] $variant.");
    }
    $seenFonts[$face[1]][$variant] = true;
}
[$status, $latex, $errors] = $convert('{style pstyle=dropcap2 dropcap.font=serif}Text.', 'latex');
if ($status !== 0 || !str_contains($latex, '\\HOAInitialFont{serif}')
    || !str_contains($latex, '}{hoa-dropcap-tinos}{bold}{italic}{bolditalic}\\HOARequireInitialGlyph{84}T}}{T}ext.')) {
    throw new RuntimeException("PDF drop-cap font did not affect only the initial: $errors\n$latex");
}
echo "PASS HTML drop-cap fonts embed their licensed faces and leave body fonts unchanged\n";
foreach ([
    '{style pstyle=dropcap2 dropcap.color=not-a-color}Text.',
    '{style pstyle=dropcap3 dropcap.font=unknown}Text.',
    '{style pstyle=dropcap2 dropcap.colour=#123456}Text.',
    '{style pstyle=sandwich dropcap.color=#123456}Text.',
    '{style dropcap.color=#123456}Text.',
    '{style pstyle=dropcap2}{style dropcap.color=#123456}Text.',
    '# {style dropcap.color=#123456}Heading',
] as $input) {
    foreach (['html', 'latex'] as $format) {
        [$status, , $errors] = $convert($input, $format);
        if ($status === 0 || !str_contains($errors, 'HOA_MARKDOWN_STYLE_ERROR:')) {
            throw new RuntimeException("Invalid drop-cap option was not rejected ($format): $input\n$errors");
        }
    }
}
echo "PASS drop-cap color is initial-only and invalid or unfinished options fail explicitly\n";
[$status, , $errors] = $convert('{style pstyle=dropcap2}"A paragraph."', 'docx');
if ($status !== 0) {
    throw new RuntimeException("Word drop caps did not accept opening punctuation: $errors");
}
[$status, $latex, $errors] = $convert(
    "{style pstyle=dropcap2}“This starts with a quote.”\n\n"
    . "{style pstyle=dropcap3}**Bold** text and a [link](https://example.com).\n\n"
    . "{style pstyle=dropcap2}Élan continues.\n\n"
    . "{style pstyle=sandwich}A sandwich.\n", 'latex');
if ($status !== 0
    || !str_contains($latex, '\\input{\\detokenize{')
    || !str_contains($latex, '/dropcap/dropcap.tex}')
    || !str_contains($latex, '/sandwich/sandwich.tex}')
    || !str_contains($latex, '\\HOADropCap{2}{``T}{``T}his')
    || !str_contains($latex, '\\HOADropCap{3}{\\textbf{B}}{\\textbf{B}}\\textbf{old}')
    || !str_contains($latex, '\\HOADropCap{2}{É}{É}lan')
    || !str_contains($latex, '\\href{https://example.com}{link}')) {
    throw new RuntimeException("LaTeX drop caps lost their initial, formatting, link, or style headers: $errors\n$latex");
}
foreach ([
    '{style pstyle=dropcap2}[Linked](https://example.com) initial.',
    '{style pstyle=dropcap2}😀 emoji initial.',
    "{style pstyle=dropcap2}E\u{0301}lan begins with a decomposed accent.",
    '{style pstyle=dropcap3 align=center}Centered text.',
    '{style pstyle=dropcap3 dropcap.font=decor weight=bold}Bold decorative text.',
    '{style pstyle=dropcap3 dropcap.font=decor}**Bold** decorative text.',
    '{style pstyle=dropcap3 dropcap.font=decor style=italic}Italic decorative text.',
    '{style pstyle=dropcap3 dropcap.font=decor}*Italic* decorative text.',
    '{style pstyle=dropcap2 offset=2pt}Offset text.',
    '{style pstyle=dropcap2}',
] as $input) {
    [$status, , $errors] = $convert($input, 'latex');
    if ($status === 0 || !str_contains($errors, 'HOA_MARKDOWN_STYLE_ERROR:')) {
        throw new RuntimeException("Unsupported PDF drop cap did not report an error: $input\n$errors");
    }
}
echo "PASS LaTeX drop caps preserve supported text and reject unsupported initials and styles\n";
[$status, $latex, $errors] = $convert('{style pstyle=sandwich; size=14pt}Sized paragraph.', 'latex');
if ($status !== 0 || !str_contains($latex, '\fontsize{14.00pt}')
    || !str_contains($latex, '\input{\detokenize{')
    || !str_contains($latex, '\def\HOASandwichBorderEm{0.075000000000}')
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
    '# {style pstyle=dropcap2}Heading',
    '- {style pstyle=dropcap3}List item',
    "- {style pstyle=dropcap2}Loose list item.\n\n  A second paragraph.",
    "1. {style pstyle=dropcap3}Loose list item.\n\n   A second paragraph.",
    '{style pstyle=dropcap2}![Image](example.png)',
] as $input) {
    [$status, , $errors] = $convert($input, 'html');
    if ($status === 0 || !str_contains($errors, 'HOA_MARKDOWN_STYLE_ERROR:')) {
        throw new RuntimeException("Unsupported style did not report an error: $input\n$errors");
    }
}
echo "PASS unsupported named styles and contexts fail explicitly\n";
foreach ([
    ['{style pstyle=dropcap2}![Image](example.png) Nearby text to find.', 'Nearby text to find.'],
    ['# {style pstyle=sandwich}Heading text to find', 'Heading text to find'],
    ['- {style pstyle=dropcap3}List text to find', 'List text to find'],
    ['{style pstyle=dropcap3 dropcap.font=unknown}Paragraph text to find.', 'Paragraph text to find.'],
] as [$input, $nearby]) {
    [$status, , $errors] = $convert($input, 'html');
    if ($status === 0 || !str_contains($errors, 'HOA_MARKDOWN_STYLE_CONTEXT: Style marker: {style ')
        || !str_contains($errors, 'Nearby text: ' . $nearby)) {
        throw new RuntimeException("Style error did not include searchable source context: $input\n$errors");
    }
}
echo "PASS style errors identify markers and nearby text in paragraphs, headings and lists\n";

$imagePath = tempnam(sys_get_temp_dir(), 'hoa-style-image-');
if ($imagePath === false) throw new RuntimeException('Cannot create test image.');
try {
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/l3sAAAAASUVORK5CYII=', true);
    if ($png === false || file_put_contents($imagePath, $png) !== strlen($png)) {
        throw new RuntimeException('Cannot write test image.');
    }
    $process = proc_open([
        getenv('PANDOC_BIN') ?: 'pandoc', '-f', 'markdown', '-t', 'latex',
        '--lua-filter=' . $gendocs . '/lua_filters/place-image.lua',
        '--lua-filter=' . $gendocs . '/lua_filters/makeup.lua',
    ], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
    if (!is_resource($process)) throw new RuntimeException('Cannot start image and style filters.');
    fwrite($pipes[0], "![A caption]($imagePath){width=40% position=float-right}\n"
        . "Every successful organization needs reliable records.{style pstyle=sandwich}\n");
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]); fclose($pipes[1]);
    $errors = stream_get_contents($pipes[2]); fclose($pipes[2]);
    $status = proc_close($process);
    require_once dirname(__DIR__) . '/utilities/conversion_errors.php';
    $explanation = explainConversionFailure(explode("\n", $errors), 'pdf', $status);
    if ($status === 0 || !str_contains($explanation['message'], 'Style marker: {style pstyle=sandwich}')
        || !str_contains($explanation['message'], 'Nearby text: Every successful organization needs reliable records.')) {
        throw new RuntimeException("The publishing filters lost the styled image's source context: $errors\n$output");
    }
} finally {
    if (!unlink($imagePath)) throw new RuntimeException('Cannot remove test image.');
}
echo "PASS publishing filters and conversion errors preserve styled floating-image context\n";
