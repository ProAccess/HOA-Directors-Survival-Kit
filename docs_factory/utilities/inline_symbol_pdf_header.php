<?php

/** Creates the temporary, engine-specific TeX header used to publish inline symbols in PDF. */
function createInlineSymbolPdfHeader(string $gendocs): string
{
    $directory = realpath($gendocs);
    if ($directory === false || preg_match('/[{}%#\\\\\r\n]/', $directory)) {
        throw new RuntimeException('The PDF symbol resource path is unavailable or contains characters TeX cannot safely use.');
    }
    $pdf = $directory . '/inline-symbol-pdf.tex';
    $xe = $directory . '/inline-symbol-xelatex.tex';
    $font = $directory . '/fonts/NotoSansSymbols2/';
    foreach ([$pdf, $xe, $font . 'NotoSansSymbols2-Regular-pdf-subset.ttf'] as $path) {
        if (!is_file($path) || !is_readable($path)) {
            throw new RuntimeException("Cannot read PDF symbol resource: $path");
        }
    }
    $header = implode("\n", [
        '\usepackage{iftex}',
        '\ifPDFTeX',
        '\input{\detokenize{' . $pdf . '}}',
        '\else',
        '\ifXeTeX',
        '\def\HOAInlineSymbolFontDirectory{\detokenize{' . $font . '}}',
        '\input{\detokenize{' . $xe . '}}',
        '\else',
        '\PackageError{hoa-inline-symbols}{Unsupported PDF engine}{Use pdfLaTeX or XeLaTeX.}',
        '\fi',
        '\fi',
        '',
    ]);
    $temporary = tempnam(sys_get_temp_dir(), 'hoa-pdf-symbol-');
    if ($temporary === false) throw new RuntimeException('Cannot create a temporary PDF symbol header.');
    if (file_put_contents($temporary, $header) !== strlen($header)) {
        if (!unlink($temporary)) error_log("Cannot remove temporary PDF symbol header: $temporary");
        throw new RuntimeException('Cannot write the temporary PDF symbol header.');
    }
    return $temporary;
}
