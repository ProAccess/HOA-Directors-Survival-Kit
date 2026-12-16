<?php

namespace HOAKit;

final class CoverFonts
{
    private const FAMILIES = [
        'Cormorant SC' => 'CormorantSC',
        'Encode Sans Semi Condensed' => 'EncodeSansSemiCondensed',
        'Mea Culpa' => 'MeaCulpa',
        'Oswald' => 'Oswald',
        'Poppins' => 'Poppins',
    ];
    private const WEIGHTS = [
        100 => 'Thin', 200 => 'ExtraLight', 300 => 'Light', 400 => 'Regular',
        500 => 'Medium', 600 => 'SemiBold', 700 => 'Bold', 800 => 'ExtraBold', 900 => 'Black',
    ];

    public static function families(): array
    {
        return array_keys(self::FAMILIES);
    }

    public static function resolve(string $family, int $weight, bool $italic): ?array
    {
        if (!isset(self::FAMILIES[$family])) return null;
        if (!isset(self::WEIGHTS[$weight])) {
            throw new \InvalidArgumentException("Unsupported cover font weight: $weight.");
        }
        $stem = self::FAMILIES[$family];
        $suffix = self::WEIGHTS[$weight];
        $face = $italic ? ($weight === 400 ? 'Italic' : $suffix . 'Italic') : $suffix;
        $filename = $stem === 'Oswald' ? 'Oswald-VariableFont_wght.ttf' : $stem . '-' . $face . '.ttf';
        $dir = dirname(__DIR__, 2) . '/docker/fonts/' . $stem . '/';
        if ($italic && !is_file($dir . $filename)) {
            $filename = $stem === 'Oswald' ? 'Oswald-VariableFont_wght.ttf' : $stem . '-' . $suffix . '.ttf';
            $italic = false;
        }
        if (!is_file($dir . $filename) || !is_readable($dir . $filename)) {
            throw new \RuntimeException("Cannot read the bundled cover font $filename. Restore the font file and publish again.");
        }
        return ['path' => $dir . $filename, 'italic' => $italic, 'variable' => $stem === 'Oswald'];
    }
}
