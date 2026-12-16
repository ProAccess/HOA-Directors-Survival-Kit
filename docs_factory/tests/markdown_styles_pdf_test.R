root <- normalizePath("docs_factory", mustWork = TRUE)
Sys.setenv(openout_any = "p")
options(tinytex.install_packages = FALSE)
gendocs <- file.path(root, "gendocs")
source(file.path(gendocs, "lua_filters", "makeup_styles", "common_helpers", "render_pdf.R"))
source(file.path(gendocs, "lua_filters", "makeup_styles", "sandwich", "validate_pdf.R"))
filter <- file.path(gendocs, "lua_filters", "makeup.lua")
fontDir <- file.path(gendocs, "lua_filters", "makeup_styles", "dropcap", "pdf_fonts")

catalog <- jsonlite::fromJSON(file.path(gendocs, "lua_filters", "makeup_styles", "markdown_styles.json"))
styleTex <- normalizePath(file.path(gendocs, "lua_filters", "makeup_styles", "sandwich", "sandwich.tex"))
borderTest <- tempfile("hoa-style-border-", fileext = ".tex")
borderBase <- tools::file_path_sans_ext(borderTest)
writeLines(c(
  "\\documentclass{article}",
  sprintf("\\def\\HOASandwichBorderEm{%s}", catalog$sandwich$border_em),
  sprintf("\\def\\HOASandwichMarginEm{%s}", catalog$sandwich$pdf_margin_em),
  sprintf("\\input{%s}", styleTex),
  "\\begin{document}",
  "\\fontfamily{phv}\\selectfont",
  "\\fontsize{8}{10}\\selectfont\\begin{HOASandwich}\\typeout{BORDER-8=\\the\\HOASandwichBorder}Eight.\\end{HOASandwich}",
  "\\fontsize{10}{12}\\selectfont\\begin{HOASandwich}\\typeout{BORDER-10=\\the\\HOASandwichBorder}Ten.\\end{HOASandwich}",
  "\\fontsize{20}{24}\\selectfont\\begin{HOASandwich}\\typeout{BORDER-20=\\the\\HOASandwichBorder}Twenty.\\end{HOASandwich}",
  "\\end{document}"
), borderTest)
tryCatch({
  for (engine in c("pdflatex", "xelatex")) {
    output <- system2(engine, c("-interaction=nonstopmode", "-halt-on-error",
                                paste0("-output-directory=", shQuote(dirname(borderTest))),
                                shQuote(borderTest)), stdout = TRUE, stderr = TRUE)
    if (!is.null(attr(output, "status"))) stop(paste(engine, "border test failed:", paste(output, collapse = "\n")))
    for (size in c(8, 10, 20)) {
      line <- grep(paste0("^BORDER-", size, "="), output, value = TRUE)
      actual <- as.numeric(sub("pt$", "", sub(".*=", "", line)))
      if (length(actual) != 1L || is.na(actual) || abs(actual - size * 0.075) > 0.001) {
        stop(paste(engine, "border width is incorrect for", size, "point text:", line))
      }
    }
    cat("PASS", engine, "proportional borders at 8, 10, and 20 points in Helvetica\n")
  }
}, finally = {
  for (path in c(borderTest, paste0(borderBase, c(".aux", ".log", ".pdf")))) {
    if (file.exists(path) && unlink(path) != 0L) warning(paste("Cannot remove test file:", path))
  }
})

missingTex <- tempfile("hoa-dropcap-missing-", fileext = ".tex")
missingBase <- tools::file_path_sans_ext(missingTex)
tryCatch({
  for (useStyle in c(FALSE, TRUE)) {
    writeLines(c(
      "\\documentclass{article}",
      "\\usepackage{iftex,accsupp,needspace}",
      "\\let\\hoaOriginalIfFileExists\\IfFileExists",
      "\\def\\IfFileExists#1#2#3{\\def\\hoaFile{#1}\\def\\hoaMissing{lettrine.sty}\\ifx\\hoaFile\\hoaMissing#3\\else\\hoaOriginalIfFileExists{#1}{#2}{#3}\\fi}",
      sprintf("\\input{%s}", normalizePath(file.path(gendocs, "lua_filters", "makeup_styles", "dropcap", "dropcap.tex"))),
      "\\let\\IfFileExists\\hoaOriginalIfFileExists",
      "\\begin{document}",
      if (useStyle) "\\HOADropCap{2}{A}{A} sample.\\HOADropCapEnd{2}" else "An ordinary paragraph.",
      "\\end{document}"
    ), missingTex)
    result <- system2("pdflatex", c("-interaction=nonstopmode", "-halt-on-error",
                                   paste0("-output-directory=", shQuote(dirname(missingTex))),
                                   shQuote(missingTex)), stdout = TRUE, stderr = TRUE)
    failed <- !is.null(attr(result, "status"))
    if ((!useStyle && failed) || (useStyle && (!failed || !any(grepl("Missing lettrine package", result, fixed = TRUE))))) {
      stop(paste("A missing lettrine package did not fail only when a PDF drop cap was used:",
                 paste(tail(result, 20), collapse = "\n")))
    }
  }
  cat("PASS missing lettrine does not break unrelated PDF output\n")
}, finally = {
  for (path in c(missingTex, paste0(missingBase, c(".aux", ".log", ".pdf")))) {
    if (file.exists(path) && unlink(path) != 0L) warning(paste("Cannot remove test file:", path))
  }
})

inheritedTex <- tempfile("hoa-dropcap-inherited-", fileext = ".tex")
inheritedBase <- tools::file_path_sans_ext(inheritedTex)
tryCatch({
  for (engine in c("pdflatex", "xelatex", "lualatex")) {
    for (shape in c("bold", "italic")) {
      writeLines(c(
        "\\documentclass{article}",
        sprintf("\\input{%s}", normalizePath(file.path(gendocs, "lua_filters", "makeup_styles", "dropcap", "dropcap.tex"))),
        "\\begin{document}",
        if (shape == "bold") "\\bfseries" else "\\itshape",
        "\\HOADropCap{2}{{\\HOAInitialFont{decor}{}{unused}{regular}{regular}{regular}D}}{D}ecorative.\\HOADropCapEnd{2}",
        "\\end{document}"
      ), inheritedTex)
      result <- suppressWarnings(system2(engine, c("-interaction=nonstopmode", "-halt-on-error",
                                                  paste0("-output-directory=", shQuote(dirname(inheritedTex))),
                                                  shQuote(inheritedTex)), stdout = TRUE, stderr = TRUE))
      if (is.null(attr(result, "status")) ||
          !grepl(paste("decorative PDF drop-cap font has no", shape, "face"), paste(result, collapse = ""), fixed = TRUE)) {
        stop(paste(engine, "did not reject inherited", shape, "on the decorative initial:", paste(result, collapse = "\n")))
      }
    }
    if (engine != "pdflatex") {
      writeLines(c(
        "\\documentclass{article}",
        sprintf("\\input{%s}", normalizePath(file.path(gendocs, "lua_filters", "makeup_styles", "dropcap", "dropcap.tex"))),
        "\\begin{document}",
        sprintf("\\HOADropCap{2}{{\\HOAInitialFont{sans}{\\detokenize{%s/}}{hoa-dropcap-poppins}{bold}{italic}{bolditalic}\\HOARequireInitialGlyph{1046}Ж}}{X} text.\\HOADropCapEnd{2}",
                normalizePath(fontDir)),
        "\\end{document}"
      ), inheritedTex, useBytes = TRUE)
      result <- suppressWarnings(system2(engine, c("-interaction=nonstopmode", "-halt-on-error",
                                                  paste0("-output-directory=", shQuote(dirname(inheritedTex))),
                                                  shQuote(inheritedTex)), stdout = TRUE, stderr = TRUE))
      if (is.null(attr(result, "status")) ||
          !grepl("selected drop-cap font lacks the initial glyph", paste(result, collapse = ""), fixed = TRUE)) {
        stop(paste(engine, "did not reject an initial missing from the selected font:", paste(result, collapse = "\n")))
      }
    }
    cat("PASS", engine, "rejects inherited bold and italic decorative initials\n")
  }
}, finally = {
  for (path in c(inheritedTex, paste0(inheritedBase, c(".aux", ".log", ".pdf")))) {
    if (file.exists(path) && unlink(path) != 0L) warning(paste("Cannot remove test file:", path))
  }
})

for (engine in c("pdflatex", "xelatex")) {
  input <- tempfile("hoa-style-test-", fileext = ".Rmd")
  output <- paste0(tools::file_path_sans_ext(input), ".pdf")
  writeLines(c(
    "---", "title: PDF Style Test", "accent_palette:", "  accent: '#FF0000'", "---", "",
    "{style pstyle=sandwich}Short **bold** text with [a link](https://example.com) and a note.^[The note survives.]", "",
    "{style pstyle=sandwich color=accent}Colored **sandwich** text.", "",
    "{style pstyle=sandwich}Second paragraph.", "",
    "{style pstyle=sandwich}First forced line.  ", "Second forced line.", "",
    paste("{style pstyle=sandwich}Wrapped start", paste(rep("wrapping", 120), collapse = " "), "wrapped end."), ""
  ), input)
  format <- rmarkdown::pdf_document(
    latex_engine = engine, keep_tex = FALSE,
    pandoc_args = paste0("--lua-filter=", filter)
  )
  tryCatch({
    renderMarkdownStylePdf(input, format, FALSE, validateSandwichPdf)
    if (!file.exists(output)) stop("The PDF was not created.")
    text <- system2("pdftotext", c("-layout", shQuote(output), "-"), stdout = TRUE)
    text <- paste(text, collapse = " ")
    if (!grepl("Short bold text with a link", text, fixed = TRUE) ||
        !grepl("Colored sandwich text.", text, fixed = TRUE) ||
        !grepl("The note survives.", text, fixed = TRUE) ||
        !grepl("Second paragraph.", text, fixed = TRUE) ||
        !grepl("First forced line.", text, fixed = TRUE) ||
        !grepl("Second forced line.", text, fixed = TRUE) ||
        !grepl("Wrapped start", text, fixed = TRUE) ||
        !grepl("wrapped end.", text, fixed = TRUE)) stop("The PDF lost styled content.")
    svg <- paste0(tools::file_path_sans_ext(input), ".svg")
    converted <- system2("pdftocairo", c("-f", "1", "-l", "1", "-svg", shQuote(output), shQuote(svg)),
                         stdout = TRUE, stderr = TRUE)
    if (!is.null(attr(converted, "status")) || !file.exists(svg)) stop("Cannot inspect PDF sandwich colors.")
    rendered <- readLines(svg, warn = FALSE)
    if (sum(grepl('stroke="rgb\\(100%, ?0%, ?0%\\)"', rendered)) != 2L ||
        !any(grepl('fill="rgb\\(100%, ?0%, ?0%\\)"', rendered)) ||
        sum(grepl('stroke="rgb\\(0%, ?0%, ?0%\\)"', rendered)) < 2L) {
      stop(paste(engine, "sandwich borders do not match the paragraph color"))
    }
    keepFormat <- rmarkdown::pdf_document(
      latex_engine = engine, keep_tex = TRUE,
      pandoc_args = paste0("--lua-filter=", filter)
    )
    validated <- FALSE
    renderMarkdownStylePdf(input, keepFormat, TRUE, function(pdf) {
      validateSandwichPdf(pdf)
      validated <<- TRUE
    })
    if (!validated) stop("The supplied PDF validator was not called.")
    if (!file.exists(paste0(tools::file_path_sans_ext(input), ".tex"))) {
      stop("Requested TeX output was not preserved.")
    }
    writeLines("previous output", output)
    if (engine == "pdflatex") {
      previousFonts <- Sys.getenv(c("TFMFONTS", "TTFONTS"), unset = NA_character_)
      failure <- tryCatch({
        renderMarkdownStylePdf(input, format, FALSE, function(pdf) stop("Custom validator failed."), fontDir)
        NULL
      }, error = identity)
      if (!inherits(failure, "error") || !grepl("Custom validator failed.", conditionMessage(failure), fixed = TRUE) ||
          !identical(readLines(output, warn = FALSE), "previous output") ||
          !identical(previousFonts, Sys.getenv(c("TFMFONTS", "TTFONTS"), unset = NA_character_))) {
        stop("A custom validator failure did not preserve the previous PDF.")
      }
      failure <- tryCatch(renderMarkdownStylePdf(input, format, FALSE, NULL), error = identity)
      if (!inherits(failure, "error") || !grepl("validator function is required", conditionMessage(failure), fixed = TRUE)) {
        stop("A missing PDF validator did not fail explicitly.")
      }
      cat("PASS reusable renderer rejects invalid and failing validators without replacing output\n")
    }
    writeLines(c(
      "---", "title: PDF Overflow Test", "---", "",
      paste0("{style pstyle=sandwich}A note.^[The note survives.] ",
             paste(rep("X", 500), collapse = "")), ""
    ), input)
    failure <- tryCatch({
      renderMarkdownStylePdf(input, format, FALSE, validateSandwichPdf)
      NULL
    }, error = identity)
    if (!inherits(failure, "error") || !grepl("wider than", conditionMessage(failure), fixed = TRUE)) {
      stop("Overflow did not produce the expected style error.")
    }
    if (!identical(readLines(output, warn = FALSE), "previous output")) {
      stop("A failed conversion replaced the previous PDF.")
    }
    cat("PASS", engine, "paragraphs, footnotes, keep_tex, overflow, and previous output\n")
  }, finally = {
    for (path in c(input, output, paste0(tools::file_path_sans_ext(input), c(".tex", ".svg")))) {
      if (file.exists(path) && unlink(path) != 0L) warning(paste("Cannot remove test file:", path))
    }
  })
}

for (engine in c("pdflatex", "xelatex", "lualatex")) {
  input <- tempfile("hoa-dropcap-", fileext = ".Rmd")
  base <- tools::file_path_sans_ext(input)
  output <- paste0(base, ".pdf")
  writeLines(c(
    "---", "title: PDF Drop Cap Test", "---", "",
    "{style pstyle=dropcap2}“This starts with a quote and includes **bold text**, a [link](https://example.com), and a note.^[The drop cap note survives.] Additional words wrap around the initial and continue beneath it.”", "",
    "{style pstyle=dropcap3}**Bold** text starts this paragraph and continues over several lines to show the full three-line initial. More words make sure the paragraph wraps around the drop cap.", "",
    "{style pstyle=dropcap2 size=18pt}Élan begins with an accented letter and continues over several lines to exercise a larger font size.", "",
    "{style pstyle=dropcap2 dropcap.color=#ff0000}Colored initials preserve the complete opening word and the surrounding text.", "",
    "{style pstyle=dropcap2 dropcap.font=sans dropcap.color=#ff0000}“Poppins begins this paragraph with enough words to wrap around the initial.”", "",
    "{style pstyle=dropcap3 dropcap.font=serif weight=bold style=italic}Élan continues with a bold italic Tinos initial and accompanying paragraph.", "",
    "{style pstyle=dropcap2 dropcap.font=decor}Decorative initials use Mea Culpa only for the first letter.", "",
    "{style pstyle=dropcap3}A", "", "Following short paragraph.", "",
    "\\newpage", "", "\\vspace*{.97\\textheight}", "",
    "{style pstyle=dropcap3}Page-break sentence starts on a new page and has enough text to wrap around the initial over multiple lines, rather than leaving the drop cap stranded at the bottom of the previous page.", ""
  ), input, useBytes = TRUE)
  format <- rmarkdown::pdf_document(
    latex_engine = engine, keep_tex = FALSE,
    pandoc_args = paste0("--lua-filter=", filter)
  )
  tryCatch({
    previousFonts <- Sys.getenv(c("TFMFONTS", "TTFONTS"), unset = NA_character_)
    renderMarkdownStylePdf(input, format, FALSE, validateSandwichPdf, fontDir)
    if (!identical(previousFonts, Sys.getenv(c("TFMFONTS", "TTFONTS"), unset = NA_character_))) {
      stop("PDF font search paths were not restored.")
    }
    if (!file.exists(output)) stop("The drop-cap PDF was not created.")
    for (option in c("", "-layout")) {
      args <- c(if (nzchar(option)) option, shQuote(output), "-")
      text <- system2("pdftotext", args, stdout = TRUE, stderr = TRUE)
      if (!is.null(attr(text, "status"))) stop(paste(engine, "text extraction failed"))
      text <- paste(text, collapse = " ")
      for (phrase in c("“This starts with a quote", "Bold text starts this paragraph",
                       "Élan begins with an accented letter", "The drop cap note survives.",
                       "Colored initials preserve", "“Poppins begins", "Élan continues",
                       "Decorative initials", "Following short paragraph.", "Page-break sentence")) {
        if (!grepl(phrase, text, fixed = TRUE)) stop(paste(engine, option, "lost:", phrase))
      }
    }
    bbox <- system2("pdftotext", c("-bbox", shQuote(output), "-"), stdout = TRUE)
    short <- grep('>A</word>', bbox, value = TRUE, fixed = TRUE)
    following <- grep('>Following</word>', bbox, value = TRUE, fixed = TRUE)
    top <- function(line) as.numeric(sub('.*yMin="([^"]+)".*', '\\1', line))
    if (length(short) != 1L || length(following) != 1L || top(following) - top(short) < 30) {
      stop(paste(engine, "short drop-cap paragraph overlaps its successor"))
    }
    layout <- system2("pdftotext", c("-layout", shQuote(output), "-"), stdout = TRUE)
    pages <- strsplit(paste(layout, collapse = "\n"), "\f", fixed = TRUE)[[1]]
    if (length(pages) < 3L || !grepl("Page-break sentence", pages[[3]], fixed = TRUE)) {
      stop(paste(engine, "did not keep the drop cap off the bottom of the page"))
    }
    checked <- system2("qpdf", c("--check", shQuote(output)), stdout = TRUE, stderr = TRUE)
    if (!is.null(attr(checked, "status"))) stop(paste(engine, "produced an invalid PDF"))
    fonts <- system2("pdffonts", shQuote(output), stdout = TRUE, stderr = TRUE)
    if (!is.null(attr(fonts, "status"))) stop(paste(engine, "could not inspect the embedded fonts"))
    for (name in c("Poppins-Regular", "Tinos-BoldItalic", "MeaCulpa-Regular")) {
      line <- grep(name, fonts, value = TRUE, fixed = TRUE)
      if (length(line) != 1L || !grepl("\\byes\\s+yes\\b", line, perl = TRUE)) {
        stop(paste(engine, "did not embed and subset", name))
      }
    }
    svg <- paste0(base, ".svg")
    converted <- system2("pdftocairo", c("-f", "1", "-l", "1", "-svg", shQuote(output), shQuote(svg)),
                         stdout = TRUE, stderr = TRUE)
    if (!is.null(attr(converted, "status")) || !file.exists(svg)) {
      stop(paste(engine, "could not render the PDF for color validation"))
    }
    rendered <- paste(readLines(svg, warn = FALSE), collapse = "\n")
    if (!grepl('fill="rgb\\(100%, ?0%, ?0%\\)"', rendered) ||
        !grepl('fill="rgb\\(0%, ?0%, ?0%\\)"', rendered)) {
      stop(paste(engine, "did not render both the red initial and black body text"))
    }
    links <- system2("pdfinfo", c("-url", shQuote(output)), stdout = TRUE, stderr = TRUE)
    if (!is.null(attr(links, "status")) || !any(grepl("https://example.com", links, fixed = TRUE))) {
      stop(paste(engine, "lost the PDF hyperlink target"))
    }
    cat("PASS", engine, "drop caps, extraction, short paragraph, and page break\n")
  }, finally = {
    for (path in c(input, output, paste0(base, ".svg"))) {
      if (file.exists(path) && unlink(path) != 0L) warning(paste("Cannot remove test file:", path))
    }
  })
}

for (engine in c("pdflatex", "xelatex", "lualatex")) {
  input <- tempfile("hoa-dropcap-layout-", fileext = ".Rmd")
  base <- tools::file_path_sans_ext(input)
  output <- paste0(base, ".pdf")
  pages <- list(c("sans", "2", "P"), c("serif", "2", "P"),
                c("decor", "3", "P"), c("decor", "3", "N"))
  body <- paste(rep("production continues with enough ordinary words to wrap across several lines", 8), collapse = " ")
  content <- c("---", "titlepage: false", "---", "")
  for (case in pages) {
    content <- c(content, sprintf("{style pstyle=dropcap%s dropcap.font=%s dropcap.color=#ff0000}%s %s",
                                  case[2], case[1], case[3], body), "", "\\newpage", "")
  }
  writeLines(content, input)
  format <- rmarkdown::pdf_document(
    latex_engine = engine, pandoc_args = paste0("--lua-filter=", filter)
  )
  tryCatch({
    renderMarkdownStylePdf(input, format, FALSE, validateSandwichPdf, fontDir)
    for (page in seq_along(pages)) {
      bbox <- system2("pdftotext", c("-f", page, "-l", page, "-bbox", shQuote(output), "-"), stdout = TRUE)
      words <- grep("<word ", bbox, value = TRUE, fixed = TRUE)
      initial <- words[grepl(paste0(">", pages[[page]][3], "</word>"), words, fixed = TRUE)]
      attribute <- function(line, name) as.numeric(sub(paste0('.*', name, '="([^"]+)".*'), '\\1', line))
      if (length(initial) != 1L) stop(paste(engine, "missing layout-test initial"))
      firstY <- attribute(initial, "yMin")
      later <- words[attribute(words, "yMin") > firstY + 1]
      if (!length(later)) stop(paste(engine, "layout-test paragraph did not wrap"))
      bodyLeft <- attribute(initial, "xMax")
      lineTops <- sort(unique(round(attribute(later, "yMin"), 1)))
      wrappedLines <- as.integer(pages[[page]][2]) - 1L
      if (length(lineTops) <= wrappedLines) stop(paste(engine, "layout-test paragraph is too short"))
      for (lineTop in lineTops[seq_len(wrappedLines)]) {
        lineWords <- later[abs(attribute(later, "yMin") - lineTop) < 0.1]
        lineLeft <- min(attribute(lineWords, "xMin"))
        if (abs(bodyLeft - lineLeft) > 1) {
          stop(sprintf("%s %s drop cap has uneven wrapped-line indentation: %.2f vs %.2f",
                       engine, pages[[page]][1], bodyLeft, lineLeft))
        }
      }
      below <- later[abs(attribute(later, "yMin") - lineTops[wrappedLines + 1L]) < 0.1]
      if (min(attribute(below, "xMin")) >= bodyLeft - 2) {
        stop(paste(engine, "text below the drop cap did not return to the left margin"))
      }

      raster <- paste0(base, "-", page, ".ppm")
      result <- system2("pdftoppm", c("-f", page, "-l", page, "-r", "144", "-singlefile",
                                     shQuote(output), shQuote(paste0(base, "-", page))),
                        stdout = TRUE, stderr = TRUE)
      if (!is.null(attr(result, "status"))) stop(paste(engine, "could not rasterize layout test"))
      connection <- file(raster, "rb")
      header <- readLines(connection, n = 3L)
      dimensions <- as.integer(strsplit(header[2], " ", fixed = TRUE)[[1]])
      if (header[1] != "P6" || header[3] != "255" || length(dimensions) != 2L) {
        close(connection)
        stop("Unexpected PPM raster format")
      }
      pixels <- readBin(connection, "raw", n = prod(dimensions) * 3L)
      close(connection)
      if (length(pixels) != prod(dimensions) * 3L) stop("Truncated PPM raster")
      pixels <- matrix(as.integer(pixels), nrow = 3L)
      red <- which(pixels[1, ] > 180 & pixels[2, ] < 100 & pixels[3, ] < 100)
      if (!length(red)) stop(paste(engine, "layout-test initial was not rendered in red"))
      rightmostInk <- (max((red - 1L) %% dimensions[1]) + 1) / 2
      if (bodyLeft - rightmostInk < 1) {
        stop(sprintf("%s %s %s drop cap lacks clearance: %.2f pt",
                     engine, pages[[page]][1], pages[[page]][3], bodyLeft - rightmostInk))
      }
      if (unlink(raster) != 0L) stop("Cannot remove layout-test raster")
    }
    cat("PASS", engine, "wrapped-line alignment and decorative glyph clearance\n")
  }, finally = {
    for (path in c(input, output, paste0(base, "-", seq_along(pages), ".ppm"))) {
      if (file.exists(path) && unlink(path) != 0L) warning(paste("Cannot remove test file:", path))
    }
  })
}

input <- tempfile("hoa-dropcap-template-", fileext = ".Rmd")
header <- tempfile("hoa-dropcap-header-", fileext = ".tex")
output <- paste0(tools::file_path_sans_ext(input), ".pdf")
writeLines(c(
  "---", "title: PDF Drop Cap Test", "book: true", "---", "",
  "{style pstyle=dropcap2 dropcap.font=sans}This paragraph uses the application template and its explicit headers.", "",
  "{style pstyle=sandwich}A sandwich.", ""
), input)
writeLines(c(
  sprintf("\\def\\HOASandwichBorderEm{%s}", catalog$sandwich$border_em),
  sprintf("\\def\\HOASandwichMarginEm{%s}", catalog$sandwich$pdf_margin_em),
  sprintf("\\input{\\detokenize{%s}}", styleTex),
  sprintf("\\input{\\detokenize{%s}}", normalizePath(file.path(gendocs, "lua_filters", "makeup_styles", "dropcap", "dropcap.tex")))
), header)
tryCatch({
  format <- rmarkdown::pdf_document(
    latex_engine = "pdflatex",
    template = file.path(gendocs, "templates", "eisvogel.latex"),
    includes = rmarkdown::includes(in_header = file.path(gendocs, "css-md", "pdf.tex")),
    pandoc_args = c(paste0("--lua-filter=", filter), paste0("--include-in-header=", header))
  )
  renderMarkdownStylePdf(input, format, FALSE, validateSandwichPdf, fontDir)
  text <- paste(system2("pdftotext", c("-layout", shQuote(output), "-"), stdout = TRUE), collapse = " ")
  if (!grepl("This paragraph uses the application template", text, fixed = TRUE)
      || !grepl("A sandwich.", text, fixed = TRUE)) stop("Application PDF headers lost a paragraph style.")
  cat("PASS application PDF template and explicit style header\n")
}, finally = {
  for (path in c(input, header, output)) {
    if (file.exists(path) && unlink(path) != 0L) warning(paste("Cannot remove test file:", path))
  }
})

base <- tempfile("hoa-style-position-")
tryCatch({
  writeLines(c("HOA-SANDWICH-BEGIN", "HOA-SANDWICH-END", "HOA-SANDWICH-POS 1 11 100"), paste0(base, ".log"))
  writeLines(c("\\zref@newlabel{hoa-sandwich-1-start}{\\posx{10}\\posy{20}\\abspage{1}}",
               "\\zref@newlabel{hoa-sandwich-1-end}{\\posx{20}\\posy{20}\\abspage{1}}"), paste0(base, ".aux"))
  failure <- tryCatch(validateSandwichPdf(paste0(base, ".pdf")), error = identity)
  if (!inherits(failure, "error") || !grepl("did not converge", conditionMessage(failure), fixed = TRUE)) {
    stop("Nonconverged PDF positions did not fail.")
  }
  writeLines("No named styles.", paste0(base, ".log"))
  unlink(paste0(base, ".aux"))
  if (!identical(validateSandwichPdf(paste0(base, ".pdf")), 0L)) {
    stop("An unstyled PDF incorrectly requires a style auxiliary file.")
  }
  cat("PASS position convergence and unstyled auxiliary handling\n")
}, finally = {
  for (path in paste0(base, c(".log", ".aux"))) {
    if (file.exists(path) && unlink(path) != 0L) warning(paste("Cannot remove test file:", path))
  }
})
