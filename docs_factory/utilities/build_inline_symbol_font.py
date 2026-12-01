#!/usr/bin/env python3
"""Build the bundled Word/HTML or XeLaTeX inline-symbol font from Noto Sans Symbols 2."""

import argparse
from pathlib import Path

from fontTools import subset
from fontTools.ttLib import TTFont


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("source", type=Path, help="NotoSansSymbols2-Regular.ttf")
    parser.add_argument("output", type=Path, help="Output subset TTF")
    parser.add_argument("--include-space", action="store_true",
                        help="Include the original space glyph for XeLaTeX.")
    args = parser.parse_args()
    if args.source.resolve() == args.output.resolve():
        parser.error("The output must not overwrite the source font.")

    font = TTFont(args.source)
    if font["OS/2"].fsType != 0:
        parser.error("The source font has embedding restrictions.")
    glyphs = {0x25A2, 0x2610, 0x2611, 0x2612}
    if args.include_space:
        glyphs.add(0x20)
    if not glyphs.issubset(font.getBestCmap()):
        parser.error("The source font does not contain all requested glyphs.")
    options = subset.Options()
    options.name_IDs = ["*"]
    options.name_languages = ["*"]
    options.notdef_glyph = True
    options.notdef_outline = True
    options.recommended_glyphs = True
    builder = subset.Subsetter(options=options)
    builder.populate(unicodes=glyphs)
    builder.subset(font)
    family = "HOA Inline Symbols PDF" if args.include_space else "HOA Inline Symbols"
    postscript = "HOAInlineSymbolsPDF" if args.include_space else "HOAInlineSymbols"
    names = {
        1: family,
        3: f"{postscript}-Regular-2.008",
        4: f"{family} Regular",
        6: f"{postscript}-Regular",
        16: family,
        17: "Regular",
    }
    for record in font["name"].names:
        if record.nameID in names:
            record.string = names[record.nameID].encode(record.getEncoding())
    font.recalcTimestamp = False
    font.save(args.output)


if __name__ == "__main__":
    main()
