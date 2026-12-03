<?php

namespace HOAKit;

use ZipArchive;

require_once __DIR__ . '/WordFontEmbedder.php';

/** Embeds the licensed inline-symbol font in a generated Word document. */
final class WordSymbolFontEmbedder
{
    public function __construct(private string $fontFile, private string $licenseFile)
    {
    }

    /** The caller must discard its working-copy archive if embedding fails. */
    public function embed(ZipArchive $zip): void
    {
        (new WordFontEmbedder())->embed(
            $zip,
            'HOA Inline Symbols',
            'Regular',
            $this->fontFile,
            $this->licenseFile,
            true,
            'hoa-symbol',
            'rIdHOASymbolFont'
        );
    }
}
