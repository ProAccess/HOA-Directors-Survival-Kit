#!/usr/bin/env python3
"""Exercise coordinated PDF image layout with the production Pandoc filters."""

import json
import os
import re
import struct
import subprocess
import sys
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


def run(command, cwd, env=None):
    result = subprocess.run(command, cwd=cwd, text=True, capture_output=True, env=env)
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


def render_tex(source, output, directory, dropcap=False):
    command = [
        "pandoc", str(source), "-f", "markdown", "-t", "latex", "--standalone",
        "--template=" + str(GENDOCS / "templates/eisvogel.latex"),
        "--include-in-header=" + str(GENDOCS / "css-md/pdf.tex"),
    ]
    if dropcap:
        command.append("--include-in-header=" + str(
            GENDOCS / "lua_filters/makeup_styles/dropcap/dropcap.tex"
        ))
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


def visible_tops(pdf, page_number, regions, directory):
    result = subprocess.run(
        ["pdftoppm", "-f", str(page_number), "-l", str(page_number),
         "-r", "144", "-singlefile", str(pdf)],
        cwd=directory, capture_output=True,
    )
    if result.returncode:
        raise RuntimeError(f"pdftoppm failed: {result.stderr.decode(errors='replace')}")
    header = re.match(rb"P6\s+(\d+)\s+(\d+)\s+255(?:\r\n|[\n\r ])", result.stdout)
    if not header:
        raise RuntimeError("Cannot parse the rendered PDF page.")
    width, height = (int(value) for value in header.groups())
    pixels = result.stdout[header.end():]
    assert len(pixels) == width * height * 3, "Incomplete rendered PDF page"
    tops = []
    for boxes in regions:
        found = []
        for x1, y1, x2, y2 in boxes:
            left = max(0, int(x1 * 2))
            right = min(width, int(x2 * 2 + 1))
            for y in range(max(0, int(y1 * 2)), min(height, int(y2 * 2 + 1))):
                row = pixels[(y * width + left) * 3:(y * width + right) * 3]
                if any(min(row[i:i + 3]) < 200 for i in range(0, len(row), 3)):
                    found.append(y / 2)
                    break
        assert found, "Cannot find visible content in a PDF geometry region"
        tops.append(min(found))
    return tops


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
        for page_number, (name, image_page, page) in enumerate(zip(cases, images, pages), 1):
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
            if abs(frame_top - min(lines)) >= 3:
                first_line = lines[min(lines)]
                visible_frame, visible_text = visible_tops(
                    pdf, page_number, [[(left, top, right, bottom)] + caption, first_line],
                    directory,
                )
                assert abs(visible_frame - visible_text) < 3, (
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


def check_dropcap_wrapping(directory, paper):
    source = directory / "dropcap-wrap.md"
    parts = [f"---\nbook: 'no'\npapersize: {paper}\ngeometry: margin=1in\n---\n"]
    cases = []
    for height, caption in ((80, ""), (420, "Caption words here"), (780, "")):
        image = f"dropcap-{height}.png"
        write_png(directory / image, 640, height, (210, 80, 60))
        for side in ("left", "right"):
            for lines in (2, 3):
                name = f"{height}-{side}-{lines}"
                cases.append(name)
                body = " ".join(
                    ["Evergreen governance keeps reliable records and supports every director."] * 24
                )
                if height == 420 and side == "right" and lines == 3:
                    body += " A [reference](https://example.com) and a note.^[Footnote survives.]"
                heading = f"# Heading for {name}\n\n" if lines == 2 else ""
                parts.append(
                    f"{heading}![{caption}]({image})"
                    f"{{width=40% position=float-{side} cap_position=above v_padding=0in}}\n"
                    f"{body}{{style pstyle=dropcap{lines} dropcap.font=serif dropcap.color=#5CAC34}}\n\n\\newpage\n"
                )
    cases.extend(("short", "oversized"))
    parts.append(
        "![Short caption](dropcap-420.png){width=40% position=float-left}\n"
        "A{style pstyle=dropcap3}\n\n"
        "Following short text must remain outside the image.\n\n\\newpage\n"
    )
    write_png(directory / "dropcap-oversized.png", 350, 1400, (30, 110, 180))
    parts.append(
        "# Oversized drop-cap image\n\n"
        "![Oversized caption](dropcap-oversized.png){width=65% position=float-right}\n"
        "Evergreen text follows the oversized image.{style pstyle=dropcap2}\n"
    )
    source.write_text("\n".join(parts), encoding="utf-8")
    tex = directory / "dropcap-wrap.tex"
    render_tex(source, tex, directory, dropcap=True)
    mixed = directory / "dropcap-multiple-images.md"
    mixed.write_text(
        "![First](dropcap-420.png){width=40% position=float-right}\n"
        "Evergreen ![Second](dropcap-80.png){width=20% position=center}"
        "{style pstyle=dropcap2}\n",
        encoding="utf-8"
    )
    command = ["pandoc", str(mixed), "-t", "latex"]
    command.extend("--lua-filter=" + str(path) for path in FILTERS)
    invalid = subprocess.run(command, cwd=directory, text=True, capture_output=True)
    assert invalid.returncode and "Paragraph styles cannot be applied" in invalid.stderr, (
        "a second image must not be incorporated into a drop-cap paragraph"
    )
    env = os.environ.copy()
    fonts = str(GENDOCS / "lua_filters/makeup_styles/dropcap/pdf_fonts")
    for variable in ("TFMFONTS", "TTFONTS"):
        env[variable] = fonts + os.pathsep + env.get(variable, "")
    for engine in ("pdflatex", "xelatex", "lualatex"):
        job = "dropcap-wrap-" + paper + "-" + engine
        run([engine, "-interaction=nonstopmode", "-halt-on-error",
             "-jobname=" + job, str(tex)], directory, env=env)
        log = (directory / (job + ".log")).read_text(encoding="utf-8")
        assert "Package wrapfig Warning:" not in log, f"{engine}: wrapfig conflict"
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
            words = page.findall(".//{http://www.w3.org/1999/xhtml}word")
            if name == "420-right-3":
                page_text = " ".join(word.text or "" for word in words)
                assert "reference" in page_text and "Footnote survives." in page_text, (
                    f"{engine} {name}: link text or footnote was lost"
                )
            if name in ("short", "oversized"):
                page_text = " ".join(word.text or "" for word in words)
                expected = "Following short text" if name == "short" else "Evergreen text follows"
                assert expected in page_text, f"{engine} {name}: following text missing"
                following = next(word for word in words
                                 if word.text == ("Following" if name == "short" else "Evergreen"))
                assert float(following.attrib["yMin"]) >= bottom - 1, (
                    f"{engine} {name}: following text overlaps image"
                )
                continue
            body_words = [word for word in words if word.text in {
                "Evergreen", "governance", "keeps", "reliable", "records",
                "and", "supports", "every", "director."
            }]
            assert any(word.text == "Evergreen" for word in body_words), (
                f"{engine} {name}: opening word missing from PDF text"
            )
            first = next(word for word in body_words if word.text == "Evergreen")
            caption_words = [word for word in words if word.text in {"Caption", "words", "here"}]
            frame_top = min([top] + [float(word.attrib["yMin"]) for word in caption_words])
            assert abs(float(first.attrib["yMin"]) - frame_top) < 5, (
                f"{engine} {name}: image and initial text are misaligned"
            )
            for word in body_words:
                x1, y1, x2, y2 = (float(word.attrib[key]) for key in
                                  ("xMin", "yMin", "xMax", "yMax"))
                assert not (x1 < right - 1 and x2 > left + 1
                            and y1 < bottom - 1 and y2 > top + 1), (
                    f"{engine} {name}: '{word.text}' overlaps the image"
                )
            assert any(float(word.attrib["yMin"]) < bottom for word in body_words), (
                f"{engine} {name}: text did not wrap alongside the image"
            )
            assert any(float(word.attrib["yMin"]) >= bottom for word in body_words), (
                f"{engine} {name}: no text flowed below the image"
            )
            lines = {}
            for word in body_words:
                y = round(float(word.attrib["yMin"]), 1)
                lines.setdefault(y, []).append(word)
            full = [y for y, line in lines.items() if y >= bottom
                    and min(float(word.attrib["xMin"]) for word in line) < 100
                    and max(float(word.attrib["xMax"]) for word in line) > 400]
            assert full and min(full) - bottom < 40, (
                f"{engine} {name}: text did not promptly return to full width"
            )
        print(f"PASS {engine} {paper}: drop caps alongside left and right floating images")


def check_implicit_figures(directory):
    source = directory / "implicit-figure.md"
    write_png(directory / "implicit-figure.png", 640, 420, (210, 80, 60))
    for metadata, attributes in (
        ("", "width=40% position=float-right #board-image"),
        ("imageplacement:\n  position: float-left\n", "width=40% #board-image"),
    ):
        source.write_text(
            f"---\nbook: 'no'\n{metadata}---\n\n"
            f"![Caption for board members](implicit-figure.png){{{attributes}}}\n\n"
            "Text continues beside the figure.\n",
            encoding="utf-8",
        )
        tex = directory / "implicit-figure.tex"
        render_tex(source, tex, directory)
        latex = tex.read_text(encoding="utf-8")
        assert "\\HOAPdfImageStandalonefalse" in latex, "Captioned float was not coordinated"
        assert "\\hypertarget{board-image}" in latex, "Figure identifier was lost"
        assert "\\caption{Caption for board members}" not in latex, (
            "Pandoc generated a duplicate caption for the managed float"
        )

    source.write_text(
        "![Ordinary figure](implicit-figure.png){width=40% position=center}\n",
        encoding="utf-8",
    )
    native = run(["pandoc", str(source), "-f", "markdown", "-t", "native"], directory)
    if "Figure" in native:
        command = ["pandoc", str(source), "-f", "markdown", "-t", "latex"]
        command.extend("--lua-filter=" + str(path) for path in FILTERS)
        ordinary = run(command, directory)
        assert "\\begin{figure}" in ordinary and "\\HOAPdfImageStandalonefalse" not in ordinary, (
            "A non-floating Pandoc figure must retain its existing handling"
        )
        html = run(["pandoc", str(source), "-f", "markdown", "-t", "html",
                    "--lua-filter=" + str(FILTERS[0])], directory)
        assert "<figure" in html, "HTML figure handling changed"
        figure_body = (
            '[Plain [Image ("",[],[("width","40%"),("position","float-right")]) '
            '[Str "Caption"] ("implicit-figure.png","")]]]'
        )
        figures = [
            '[Figure ("explicit",["special"],[]) '
            '(Caption Nothing [Plain [Str "Caption"]]) ' + figure_body,
            '[Figure ("explicit",[],[]) '
            '(Caption Nothing [Plain [Str "Different caption"]]) ' + figure_body,
        ]
        native_file = directory / "explicit-figure.native"
        for explicit in figures:
            native_file.write_text(explicit, encoding="utf-8")
            command = ["pandoc", str(native_file), "-f", "native", "-t", "latex"]
            command.extend("--lua-filter=" + str(path) for path in FILTERS)
            original_figure = run(command, directory)
            assert "\\begin{figure}" in original_figure, "A custom figure was incorrectly normalized"
    print("PASS captioned floats preserve identifiers; other figures retain their handling")


def check_caption_special_characters(directory):
    source = directory / "caption.md"
    write_png(directory / "caption.png", 640, 420, (210, 80, 60))
    source.write_text(
        "---\nbook: 'no'\npapersize: letter\ngeometry: margin=1in\n---\n\n"
        "![Select CC&Rs and review 50% of costs: $5, #1, file_name.]"
        "(caption.png){width=60% cap_position=above cap_text_style=italic}\n\n"
        "![You can either select your CC&Rs file, or simply drag and drop it into the CC&Rs "
        "field of the 'Governing Documents' screen. Do the same with your Bylaws file.]"
        "(caption.png){width=60% cap_position=above}\n\n"
        "![Other](caption.png){width=30% cap_label=\"Q&A\" cap_label_sep=\"%\" cap_label_style=italic}\n",
        encoding="utf-8",
    )
    tex = directory / "caption.tex"
    render_tex(source, tex, directory)
    latex = tex.read_text(encoding="utf-8")
    for escaped in (r"CC\&Rs", r"50\%", r"\$5", r"\#1", r"file\_name", r"Q\&A", r"1\%"):
        assert escaped in latex, f"caption did not escape {escaped}"
    for engine in ("pdflatex", "xelatex"):
        run([engine, "-interaction=nonstopmode", "-halt-on-error",
             "-jobname=caption-" + engine, str(tex)], directory)
        text = run(["pdftotext", str(directory / ("caption-" + engine + ".pdf")), "-"], directory)
        assert "CC&Rs" in text and "50%" in text and "$5" in text and "#1" in text and "file_name" in text, (
            f"{engine}: special characters were not preserved in the caption"
        )
        assert text.count("CC&Rs") == 3 and "Bylaws file." in text and "Q&A" in text, (
            f"{engine}: the Users Guide caption was not preserved"
        )
    rmd = directory / "caption.Rmd"
    rmd.write_text(source.read_text(encoding="utf-8"), encoding="utf-8")
    args = ",".join(json.dumps("--lua-filter=" + str(path)) for path in FILTERS)
    expression = (
        f"rmarkdown::render({json.dumps(str(rmd))}, "
        f"output_format=rmarkdown::pdf_document(template={json.dumps(str(GENDOCS / 'templates/eisvogel.latex'))}, "
        f"includes=rmarkdown::includes(in_header={json.dumps(str(GENDOCS / 'css-md/pdf.tex'))}), "
        f"pandoc_args=c({args})), output_file='caption-rmarkdown.pdf', quiet=TRUE)"
    )
    run(["Rscript", "--vanilla", "-e", expression], directory)
    rmd_text = run(["pdftotext", str(directory / "caption-rmarkdown.pdf"), "-"], directory)
    assert rmd_text.count("CC&Rs") == 3 and "Bylaws file." in rmd_text, (
        "R Markdown did not preserve the Users Guide caption"
    )
    print("PASS PDF image captions preserve LaTeX special characters")


def main():
    with tempfile.TemporaryDirectory(prefix="hoa-pdf-image-layout-") as tmp:
        directory = Path(tmp)
        check_caption_special_characters(directory)
        if sys.argv[1:] == ["--captions"]:
            return
        check_implicit_figures(directory)
        check_wrap_alignment(directory)
        for paper in ("letter", "a4"):
            check_dropcap_wrapping(directory, paper)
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
