#!/usr/bin/env python3
"""Prepare pdfTeX-compatible copies and T1 metrics for the bundled drop-cap fonts."""

import pathlib
import shutil
import subprocess
import tempfile

from fontTools.ttLib import TTFont


ROOT = pathlib.Path(__file__).resolve().parents[5]
OUTPUT = pathlib.Path(__file__).resolve().parent / "pdf_fonts"
FONTS = (
    ("poppins", "Poppins", "Poppins", ("Regular", "Bold", "Italic", "BoldItalic")),
    ("tinos", "Tinos", "Tinos", ("Regular", "Bold", "Italic", "BoldItalic")),
    ("meaculpa", "MeaCulpa", "MeaCulpa", ("Regular",)),
)


def main():
    encoding = subprocess.run(
        ["kpsewhich", "ec.enc"], check=True, capture_output=True, text=True
    ).stdout.strip()
    if not encoding:
        raise RuntimeError("Cannot locate the TeX T1 encoding ec.enc.")
    OUTPUT.mkdir(exist_ok=True)
    with tempfile.TemporaryDirectory(prefix="hoa-pdf-fonts-") as temporary:
        work = pathlib.Path(temporary)
        shutil.copyfile(encoding, work / "ec.enc")
        for alias, directory, prefix, faces in FONTS:
            shutil.copyfile(
                ROOT / "docker" / "fonts" / directory / "OFL.txt",
                OUTPUT / f"hoa-dropcap-{alias}-OFL.txt",
            )
            for face in faces:
                source = ROOT / "docker" / "fonts" / directory / f"{prefix}-{face}.ttf"
                name = f"hoa-dropcap-{alias}-{face.lower()}"
                font = TTFont(source, recalcTimestamp=False)
                if font["OS/2"].version != 4:
                    raise RuntimeError(f"Unexpected OS/2 version in {source}.")
                font["OS/2"].version = 3
                font["OS/2"].fsSelection &= ~0x380
                font.save(OUTPUT / f"{name}.ttf", reorderTables=False)
                shutil.copyfile(OUTPUT / f"{name}.ttf", work / f"{name}.ttf")
                command = ["ttf2tfm", f"{name}.ttf", "-q", "-T", "ec.enc", f"{name}.tfm"]
                subprocess.run(command, cwd=work, check=True, capture_output=True, text=True)
                shutil.copyfile(work / f"{name}.tfm", OUTPUT / f"{name}.tfm")


if __name__ == "__main__":
    main()
