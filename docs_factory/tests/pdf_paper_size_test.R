root <- normalizePath("docs_factory", mustWork = TRUE)
template <- file.path(root, "gendocs/templates/eisvogel.latex")
dir <- tempfile("hoakit-paper-size-")
if (!dir.create(dir)) stop("Cannot create PDF paper-size test directory.")

local({
  on.exit(unlink(dir, recursive = TRUE))
  cases <- list(
    list(name = "letter", yaml = "papersize: Letter\nbook: true", width = 612, height = 792),
    list(name = "mixed-case", yaml = "papersize: LETTER\nbook: true", width = 612, height = 792),
    list(name = "legal", yaml = "papersize: Legal\nbook: true", width = 612, height = 1008),
    list(name = "a4", yaml = "papersize: A4\nbook: true", width = 595.276, height = 841.89),
    list(name = "default", yaml = "book: true", width = 595.276, height = 841.89),
    list(name = "landscape", yaml = "papersize: Letter\nbook: true\nclassoption: [landscape]", width = 792, height = 612),
    list(name = "geometry", yaml = "papersize: Letter\nbook: true\ngeometry: paperwidth=7in,paperheight=9in,margin=1in", width = 504, height = 648)
  )

  for (engine in c("pdflatex", "xelatex")) {
    for (case in cases) {
      input <- file.path(dir, paste0(engine, "-", case$name, ".Rmd"))
      writeLines(c("---", "title: Paper size test", case$yaml, "---", "", "Body text."), input)
      output <- rmarkdown::render(
        input, output_format = rmarkdown::pdf_document(template = template, latex_engine = engine),
        quiet = TRUE
      )
      info <- system2("pdfinfo", shQuote(output), stdout = TRUE, stderr = TRUE)
      if (!is.null(attr(info, "status"))) stop("pdfinfo failed: ", paste(info, collapse = "\n"))
      line <- grep("^Page size:", info, value = TRUE)
      match <- regexec("^Page size:[[:space:]]+([0-9.]+) x ([0-9.]+) pts", line)
      dimensions <- regmatches(line, match)[[1]]
      if (length(dimensions) != 3 ||
          abs(as.numeric(dimensions[2]) - case$width) > 0.1 ||
          abs(as.numeric(dimensions[3]) - case$height) > 0.1) {
        stop(engine, " ", case$name, " produced unexpected dimensions: ", paste(line, collapse = " "))
      }
      cat("PASS", engine, case$name, "page dimensions\n")
    }
  }
})
