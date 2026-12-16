<?php

function createSandwichPdfHeader(string $gendocs): string
{
    $stylesDirectory = realpath($gendocs . '/lua_filters/makeup_styles');
    $directory = $stylesDirectory === false ? false : realpath($stylesDirectory . '/sandwich');
    $dropcapDirectory = $stylesDirectory === false ? false : realpath($stylesDirectory . '/dropcap');
    if ($directory === false || $dropcapDirectory === false
        || preg_match('/[{}%#\\\\\r\n]/', $directory)
        || preg_match('/[{}%#\\\\\r\n]/', $dropcapDirectory)) {
        throw new RuntimeException('The PDF style resource path is unavailable or contains unsupported characters.');
    }
    $catalog = file_get_contents($stylesDirectory . '/markdown_styles.json');
    if ($catalog === false || !is_readable($directory . '/sandwich.tex')
        || !is_readable($dropcapDirectory . '/dropcap.tex')) {
        throw new RuntimeException('Cannot read the PDF style resources.');
    }
    try {
        $catalog = json_decode($catalog, true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $error) {
        throw new RuntimeException('The Markdown style catalog is invalid JSON.', 0, $error);
    }
    $style = is_array($catalog) ? ($catalog['sandwich'] ?? null) : null;
    if (!is_array($style)) throw new RuntimeException('The sandwich style definition is missing.');
    foreach (['border_em', 'pdf_margin_em'] as $key) {
        if (!isset($style[$key]) || (!is_int($style[$key]) && !is_float($style[$key]))
            || $style[$key] <= 0 || $style[$key] > 1) {
            throw new RuntimeException("Invalid sandwich PDF setting '$key'.");
        }
    }
    $header = sprintf(
        "\\def\\HOASandwichBorderEm{%.12F}\n\\def\\HOASandwichMarginEm{%.12F}\n\\input{\\detokenize{%s}}\n\\input{\\detokenize{%s}}\n",
        $style['border_em'], $style['pdf_margin_em'], $directory . '/sandwich.tex', $dropcapDirectory . '/dropcap.tex'
    );
    $temporary = tempnam(sys_get_temp_dir(), 'hoa-pdf-style-');
    if ($temporary === false) throw new RuntimeException('Cannot create a temporary PDF style header.');
    if (file_put_contents($temporary, $header) !== strlen($header)) {
        if (!unlink($temporary)) error_log("Cannot remove temporary PDF style header: $temporary");
        throw new RuntimeException('Cannot write the temporary PDF style header.');
    }
    return $temporary;
}
