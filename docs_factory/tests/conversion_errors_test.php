<?php
/**
 * Failed conversions are explained in plain language (docs_factory/utilities/conversion_errors.php),
 * using real output from R, Pandoc, and LaTeX.
 *
 *     php docs_factory/tests/conversion_errors_test.php
 */

chdir(__DIR__ . '/../..');
require_once 'docs_factory/utilities/conversion_errors.php';

$pass = 0;
$check = function (bool $ok, string $label) use (&$pass): void {
    if (!$ok) {
        throw new RuntimeException("FAIL $label");
    }
    $pass++;
    echo "PASS $label\n";
};

// The PDF failure of Oct 27 (heading color template), as convert_md.php captured it
$latex = explainConversionFailure([
    '+                         cat(\'CONVERSION ERROR:\', err_msg, \'\\n\')',
    '[DEBUG] Working directory set to: /var/www/html/docs_factory/userfiles/995517947123REDWOO/documents/Directors_Handbook',
    'Fontconfig error: No writable cache directories',
    'Found error: Bad attribute name (\'section_hdg_size\')  in markdown file Meta \'sectionator\' statement.',
    '! Illegal parameter number in definition of \reserved@a.',
    '<to be read again>',
    '\expandafter',
    'l.333 }',
    'Error: LaTeX failed to compile Directors-Handbook.tex. See https://yihui.org/tinytex/r/#debugging for debugging tips.',
    'RECOVERY ERROR: Error in cat("RECOVERY ERROR:", e, "\n") :',
    'Execution halted',
    '[RECOVERY: Failed with XeLaTeX engine as well - duration: 9297.1131801605ms]',
], 'pdf', 1);
$check(str_starts_with($latex['message'], "The PDF couldn't be typeset.") && str_contains($latex['message'], 'web page or Word'),
    'LaTeX failure explained, with what to do meanwhile');
$check($latex['detail'] === 'LaTeX: Illegal parameter number in definition of \reserved@a. (line 333 of the intermediate .tex file)',
    'LaTeX detail names the error and where');

$image = explainConversionFailure([
    'Writing html image',
    'Error running filter ../../../../gendocs/lua_filters/place-image.lua:',
    '../../../../gendocs/lua_filters/place-image.lua:3637: Missing image file: images-md/logo-CAI.png',
    'stack traceback:',
    'Error: pandoc document conversion failed with error 83',
], 'html5', 1);
$check(str_contains($image['message'], 'The web page couldn\'t be created because an image it uses wasn\'t found: "images-md/logo-CAI.png"'),
    'missing image named, ahead of the generic filter failure');

$home = explainConversionFailure(['CONVERSION ERROR: Error: Error in with_pandoc_safe_environment(system(paste(shQuote(path), "--version"), : The \'HOME\' environment variable must be set before running Pandoc.'], 'docx', 1);
$check(str_contains($home['message'], 'The Word document') && str_contains($home['message'], 'site administrator'),
    'server setup problem directed to the administrator');

$package = explainConversionFailure(["! LaTeX Error: File `fontawesome5.sty' not found.", 'l.12 ^^M'], 'pdf', 1);
$check(str_contains($package['message'], '"fontawesome5.sty"') && str_contains($package['message'], 'site administrator'),
    'missing typesetting package named');

$filter = explainConversionFailure(['Error running filter ../../../../gendocs/lua_filters/sectionator.lua:', '../../../../gendocs/lua_filters/sectionator.lua:88: attempt to index a nil value'], 'html', 1);
$check($filter['message'] === "The web page couldn't be created because a formatting step (sectionator.lua) stopped: attempt to index a nil value",
    'formatting step failure names the step and its reason');

$symbolOutput = ['Error running filter /app/gendocs/lua_filters/inline-symbol.lua:',
    'HOA_INLINE_SYMBOL_ERROR: invalid options for ☐: color must be a six-digit hexadecimal value'];
$symbol = explainConversionFailure($symbolOutput, 'docx', 83);
$check(isInlineSymbolConversionFailure($symbolOutput) && str_contains($symbol['message'], 'color must be a six-digit'),
    'invalid symbol options are surfaced and do not qualify for stale-output recovery');
$check(isInlineSymbolConversionFailure(['Error running filter /app/gendocs/lua_filters/inline-symbol.lua:'])
    && isInlineSymbolConversionFailure(['cannot open /app/gendocs/lua_filters/inline-symbol-syntax.lua: No such file']),
    'symbol filter and parser loading failures do not qualify for stale-output recovery');
$check(!isInlineSymbolConversionFailure(['Error running filter /app/gendocs/lua_filters/sectionator.lua:']),
    'unrelated conversion failures retain their existing handling');
$symbolConfig = ['HOA_INLINE_SYMBOL_CONFIG_ERROR: symbol default must be a JSON number from above 0 to 100'];
$check(isInlineSymbolConversionFailure($symbolConfig)
    && str_contains(explainConversionFailure($symbolConfig, 'docx', 83)['message'], 'site administrator'),
    'invalid symbol configuration is explicit and cannot use stale output');

$styleOutput = [
    'Error running filter makeup.lua:',
    'HOA_MARKDOWN_STYLE_ERROR: Paragraph styles cannot be applied to images or floating content.',
    'HOA_MARKDOWN_STYLE_CONTEXT: Style marker: {style pstyle=dropcap3} | Nearby text: Every successful organization',
];
$style = explainConversionFailure($styleOutput, 'pdf', 83);
$check(isMarkdownStyleConversionFailure($styleOutput)
    && str_contains($style['message'], 'Style marker: {style pstyle=dropcap3}')
    && str_contains($style['message'], 'Nearby text: Every successful organization')
    && !str_contains($style['detail'], 'HOA_MARKDOWN_STYLE_CONTEXT:'),
    'style failures include searchable context without changing their technical detail');
$styleWithoutContext = explainConversionFailure([$styleOutput[1]], 'pdf', 83);
$check($styleWithoutContext['message'] === "The PDF couldn't be created: Paragraph styles cannot be applied to images or floating content.",
    'style failures without source context retain their existing explanation');

$yaml = explainConversionFailure(['Error in yaml::yaml.load(..., eval.expr = TRUE) :', 'Scanner error: mapping values are not allowed in this context at line 3, column 9'], 'pdf', 1);
$check(str_contains($yaml['message'], 'settings at the top'), 'YAML problem explained');

$timeout = explainConversionFailure([], 'pdf', 124);
$check(str_contains($timeout['message'], 'took too long'), 'timeout explained');

$other = explainConversionFailure(['+ echoed code', 'Something unexpected happened in the converter'], 'pdf', 2);
$check($other['message'] === "The PDF couldn't be created: Something unexpected happened in the converter",
    'anything else shows the last real message, not echoed code');
$check(explainConversionFailure([], 'html', 1)['message'] === "The web page couldn't be created (the converter stopped with code 1).",
    'no output at all still gives a sentence');

echo "$pass passed\n";
