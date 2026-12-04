#!/usr/bin/env python3
"""Exercise coordinated PDF image layout with the production Pandoc filters."""

import re
import struct
import subprocess
import tempfile
import xml.etree.ElementTree as ET
import zipfile
import zlib
from pathlib import Path


ROOT = Path(__file__).resolve().parents[2]
GENDOCS = ROOT / "docs_factory/gendocs"
FILTERS = [
    GENDOCS / "lua_filters/place-image.lua",
    GENDOCS / "lua_filters/makeup.lua",
    GENDOCS / "lua_filters/sectionator.lua",
]


def run(command, cwd):
    result = subprocess.run(command, cwd=cwd, text=True, capture_output=True)
    if result.returncode:
        raise RuntimeError(f"{command[0]} failed:\n{result.stdout}\n{result.stderr}")
    return result.stdout


def write_png(path, width, height, color):
    def chunk(kind, data):
        body = kind + data
        return struct.pack(">I", len(data)) + body + struct.pack(">I", zlib.crc32(body))

    row = b"\0" + bytes(color) * width
    path.write_bytes(
        b"\x89PNG\r\n\x1a\n"
        + chunk(b"IHDR", struct.pack(">IIBBBBB", width, height, 8, 2, 0, 0, 0))
        + chunk(b"IDAT", zlib.compress(row * height))
        + chunk(b"IEND", b"")
    )


def render_tex(source, output, directory):
    command = [
        "pandoc", str(source), "-f", "markdown", "-t", "latex", "--standalone",
        "--template=" + str(GENDOCS / "templates/eisvogel.latex"),
        "--include-in-header=" + str(GENDOCS / "css-md/pdf.tex"),
    ]
    command.extend("--lua-filter=" + str(path) for path in FILTERS)
    run(command + ["-o", str(output)], directory)


def check_geometry(pdf, directory):
    images = ET.fromstring(run(
        ["pdftohtml", "-q", "-xml", "-stdout", "-zoom", "1", "-noroundcoord",
         "-hidden", str(pdf)], directory
    ))
    text = ET.fromstring(run(["pdftotext", "-bbox", str(pdf), "-"], directory))
    ns = {"x": "http://www.w3.org/1999/xhtml"}
    image_pages = images.findall("page")
    text_pages = text.findall(".//x:page", ns)
    assert len(image_pages) == len(text_pages), "PDF page extraction disagrees"
    count = 0
    for number, (image_page, text_page) in enumerate(zip(image_pages, text_pages), 1):
        words = text_page.findall(".//x:word", ns)
        for image in image_page.findall("image"):
            count += 1
            attrs = image.attrib
            left, top = float(attrs["left"]), float(attrs["top"])
            right = left + float(attrs["width"])
            bottom = top + float(attrs["height"])
            width, height = float(image_page.attrib["width"]), float(image_page.attrib["height"])
            assert 71 <= left < right <= width - 71 and 71 <= top < bottom <= height - 71, (
                f"image outside one-inch page margins on page {number}: {attrs}"
            )
            for word in words:
                x1, y1, x2, y2 = (float(word.attrib[key]) for key in
                                  ("xMin", "yMin", "xMax", "yMax"))
                assert not (x1 < right - 1 and x2 > left + 1
                            and y1 < bottom - 1 and y2 > top + 1), (
                    f"image overlaps '{word.text}' on page {number}"
                )
    assert count == 8, f"expected eight images, found {count}"

    page_text = [" ".join((word.text or "") for word in page.findall(".//x:word", ns))
                 for page in text_pages]
    listing = run(["pdfimages", "-list", str(pdf)], directory)
    image_locations = {}
    for line in listing.splitlines()[2:]:
        fields = line.split()
        if len(fields) >= 5 and fields[2] == "image":
            image_locations[(int(fields[3]), int(fields[4]))] = int(fields[0])
    for dimensions, heading, body in [
        ((640, 420), "Short text before a list", "One short sentence."),
        ((641, 420), "Consecutive images", "First image short."),
        ((350, 1400), "Oversized image", "Oversized body."),
        ((646, 420), "A long heading", "Long heading body."),
        ((646, 420), "A related subheading", "Long heading body."),
    ]:
        page = image_locations.get(dimensions)
        assert page is not None, f"image {dimensions} is missing"
        assert heading in page_text[page - 1] and body in page_text[page - 1], (
            f"'{heading}' or its body was separated from image {dimensions}: {page_text}"
        )


def check_wrap_alignment(directory):
    source = directory / "alignment.md"
    parts = ["---\nbook: 'no'\npapersize: letter\ngeometry: margin=1in\n---\n"]
    cases = []
    for height in (80, 200, 420, 780):
        image = f"alignment-{height}.png"
        write_png(directory / image, 640, height, (210, 80, 60))
        for caption in ("none", "above", "below"):
            for side in ("left", "right"):
                name = f"{height}-{caption}-{side}"
                cases.append(name)
                caption_text = "" if caption == "none" else "Caption words here"
                position = "above" if caption == "none" else caption
                preface = "" if height == 80 else "Text before the image.\n\n"
                body = " ".join(
                    ["Alpha bravo charlie delta echo foxtrot golf hotel india juliet."] * 25
                )
                separator = "\n\n" if height == 420 else "\n"
                parts.append(
                    f"{preface}![{caption_text}]({image})"
                    f"{{width=45% position=float-{side} cap_position={position} v_padding=0in}}"
                    f"{separator}"
                    f"{body}\n\n\\newpage\n"
                )
    source.write_text("\n".join(parts), encoding="utf-8")
    tex = directory / "alignment.tex"
    render_tex(source, tex, directory)
    body_words = {"Alpha", "bravo", "charlie", "delta", "echo", "foxtrot",
                  "golf", "hotel", "india", "juliet."}
    for engine in ("pdflatex", "xelatex"):
        job = "alignment-" + engine
        run([engine, "-interaction=nonstopmode", "-halt-on-error",
             "-jobname=" + job, str(tex)], directory)
        pdf = directory / (job + ".pdf")
        images = ET.fromstring(run(
            ["pdftohtml", "-q", "-xml", "-stdout", "-zoom", "1", "-noroundcoord",
             "-hidden", str(pdf)], directory
        )).findall("page")
        text = ET.fromstring(run(["pdftotext", "-bbox", str(pdf), "-"], directory))
        pages = text.findall(".//{http://www.w3.org/1999/xhtml}page")
        assert len(images) == len(pages) == len(cases), f"{engine}: unexpected page count"
        for name, image_page, page in zip(cases, images, pages):
            image = image_page.find("image")
            assert image is not None, f"{engine} {name}: image missing"
            left = float(image.attrib["left"])
            top = float(image.attrib["top"])
            right = left + float(image.attrib["width"])
            bottom = top + float(image.attrib["height"])
            lines, caption = {}, []
            for word in page.findall(".//{http://www.w3.org/1999/xhtml}word"):
                bounds = tuple(float(word.attrib[key]) for key in
                               ("xMin", "yMin", "xMax", "yMax"))
                if word.text in body_words:
                    lines.setdefault(round(bounds[1], 1), []).append(bounds)
                elif word.text in {"Caption", "words", "here"}:
                    caption.append(bounds)
            assert lines, f"{engine} {name}: body text missing"
            frame_top = min([top] + [bounds[1] for bounds in caption])
            frame_bottom = max([bottom] + [bounds[3] for bounds in caption])
            assert abs(frame_top - min(lines)) < 3, (
                f"{engine} {name}: frame and first text line are misaligned"
            )
            for words in lines.values():
                for x1, y1, x2, y2 in words:
                    assert not (x1 < right - 1 and x2 > left + 1
                                and y1 < frame_bottom - 1 and y2 > frame_top + 1), (
                        f"{engine} {name}: body overlaps image or caption"
                    )
            full_width = [y for y, words in lines.items()
                          if min(word[0] for word in words) < 100
                          and max(word[2] for word in words) > 400
                          and y >= frame_bottom]
            assert full_width and min(full_width) - frame_bottom < 23, (
                f"{engine} {name}: text does not resume promptly below the image"
            )
        print(f"PASS {engine}: aligned frames and prompt, overlap-free text wrapping")


def main():
    with tempfile.TemporaryDirectory(prefix="hoa-pdf-image-layout-") as tmp:
        directory = Path(tmp)
        check_wrap_alignment(directory)
        for index in range(7):
            write_png(directory / f"wide{index}.png", 640 + index, 420, (210, 80, 60))
        write_png(directory / "tall.png", 350, 1400, (30, 110, 180))
        source = directory / "layout.md"
        source.write_text("""---
book: 'no'
papersize: letter
geometry: margin=1in
sectionator:
  numbering: false
---

# Short text before a list

![](wide0.png){width=65% position=float-left close_frame=true}
One short sentence.

- A first item that must not overlap the image.
- A second item with more words to check the available width.

# Consecutive images

![](wide1.png){width=55% position=float-left}
First image short.

![](wide2.png){width=55% position=float-right}
Second image short.

The final paragraph must remain readable.

# Heading after short text

![](wide3.png){width=65% position=float-left}
Short text.

## Following heading

The following sentence must not overlap the image.

# An image without adjacent paragraph text

![](wide4.png){width=45% position=float-right}

## Next section after the image

This section starts after the image.

# Styled content after an image

![](wide5.png){width=45% position=float-right}

**Centered heading**{style align=center size=1.2em}

Centered line with more text so it approaches the image area.{style align=center size=0.8em pdf.offset=-12pt}

# A long heading with enough extra words to wrap across multiple lines in the document and test the space reserved before it

## A related subheading

![A caption long enough to wrap across several lines while describing the image in useful, readable terms for the reader.](wide6.png){width=45% position=float-left}
Long heading body.

# Oversized image

![](tall.png){width=65% position=float-right}
Oversized body.
""", encoding="utf-8")
        tex = directory / "layout.tex"
        render_tex(source, tex, directory)
        latex = tex.read_text(encoding="utf-8")
        assert "\\newsavebox{\\HOAPdfImageBox}" in latex
        assert "\\WFclear" in latex
        original = source.read_text(encoding="utf-8")
        for paper in ("letter", "a4"):
            source.write_text(original.replace("papersize: letter", "papersize: " + paper),
                              encoding="utf-8")
            render_tex(source, tex, directory)
            for engine in ("pdflatex", "xelatex"):
                job = "layout-" + paper + "-" + engine
                for _ in range(2):
                    run([engine, "-interaction=nonstopmode", "-halt-on-error",
                         "-jobname=" + job, str(tex)], directory)
                log = (directory / (job + ".log")).read_text(encoding="utf-8")
                assert not re.search(r"Package wrapfig Warning:|Overfull \\[hv]box", log), (
                    f"{engine} reported layout warnings"
                )
                check_geometry(directory / (job + ".pdf"), directory)
                print(f"PASS {engine} {paper}: boundaries, placement and oversized fallback")

        source.write_text(original + "\n![](wide0.png){width=30% position=float-left} "
                          "Text ![](wide1.png){width=30% position=float-right}\n",
                          encoding="utf-8")
        render_tex(source, tex, directory)
        assert tex.read_text(encoding="utf-8").count("\\HOAPdfImageStandalonefalse") == 8, (
            "a paragraph containing multiple wrapped images should retain legacy handling"
        )
        print("PASS multiple images in one paragraph retain legacy handling")

        source.write_text(original.replace("book: 'no'", "book: 'no'\npdf_image_layout: legacy"),
                          encoding="utf-8")
        render_tex(source, tex, directory)
        legacy = tex.read_text(encoding="utf-8")
        assert "\\HOAPdfImageBox" not in legacy and "\\vfill" in legacy, (
            "legacy mode did not preserve the original image handling"
        )
        print("PASS legacy PDF mode")

        source.write_text(original.replace("book: 'no'", "book: 'no'\npdf_image_layout: invalid"),
                          encoding="utf-8")
        command = ["pandoc", str(source), "-t", "latex",
                   "--lua-filter=" + str(FILTERS[0])]
        invalid = subprocess.run(command, cwd=directory, text=True, capture_output=True)
        assert invalid.returncode and "pdf_image_layout must be" in invalid.stderr
        html = run(["pandoc", str(source), "-t", "html",
                    "--lua-filter=" + str(FILTERS[0])], directory)
        assert "HOAPdfImageBox" not in html and "wide0.png" in html
        docx = directory / "layout.docx"
        run(["pandoc", str(source), "-o", str(docx),
             "--lua-filter=" + str(FILTERS[0])], directory)
        with zipfile.ZipFile(docx) as document:
            word_xml = document.read("word/document.xml")
            assert b"HOAPdfImageBox" not in word_xml and b"One short sentence" in word_xml
            assert any(name.startswith("word/media/") for name in document.namelist())
        print("PASS invalid PDF mode is rejected; HTML and Word remain unaffected")


if __name__ == "__main__":
    main()
