<?php

require_once dirname(__DIR__) . '/gendocs/lua_filters/makeup_styles/dropcap/WordTrueTypeMetrics.php';

use HOAKit\MakeupStyles\dropcap\WordTrueTypeMetrics;

$fonts = dirname(__DIR__, 2) . '/docker/fonts/';
$cases = [
    ['Noto_Sans/static/NotoSans-Regular.ttf', 0x0124, 1000, [741, 97, 0, 643, 944]],
    ['Noto_Sans/static/NotoSans-Regular.ttf', 0x10780, 1000, [629, 7, 287, 622, 610]],
    ['Poppins/Poppins-Regular.ttf', 0x00c9, 1000, [513, 77, 0, 452, 927]],
    ['Tinos/Tinos-Regular.ttf', 0x0053, 2048, [1139, 137, -20, 1012, 1356]],
    ['MeaCulpa/MeaCulpa-Regular.ttf', 0x0046, 1000, [918, 14, -220, 1410, 799]],
];
foreach ($cases as [$path, $codepoint, $units, $expected]) {
    $font = new WordTrueTypeMetrics($fonts . $path);
    $actual = array_values($font->glyph($codepoint));
    if ($font->unitsPerEm !== $units || $actual !== $expected) {
        throw new RuntimeException("Incorrect glyph metrics in $path: " . json_encode($actual));
    }
}
echo "PASS regular and compound glyph metrics across the bundled fonts\n";

$font = new WordTrueTypeMetrics($fonts . 'Noto_Sans/static/NotoSans-Regular.ttf');
foreach ([0xd800, 0x110000, 0x10ffff] as $codepoint) {
    try {
        $font->glyph($codepoint);
        throw new LogicException(sprintf('Unsupported code point U+%X was accepted.', $codepoint));
    } catch (RuntimeException $error) {
        if ($error->getMessage() === '') throw $error;
    }
}
echo "PASS invalid and missing characters fail explicitly\n";

$path = tempnam(sys_get_temp_dir(), 'hoa-truncated-font-');
if ($path === false) throw new RuntimeException('Cannot create a font test fixture.');
try {
    if (file_put_contents($path, "\x00\x01\x00\x00") !== 4) {
        throw new RuntimeException('Cannot write the font test fixture.');
    }
    try {
        new WordTrueTypeMetrics($path);
        throw new LogicException('A truncated font was accepted.');
    } catch (RuntimeException $error) {
        if (!str_contains($error->getMessage(), 'truncated')) throw $error;
    }
} finally {
    if (!unlink($path)) error_log("Cannot remove font test fixture: $path");
}
echo "PASS truncated fonts fail explicitly\n";
