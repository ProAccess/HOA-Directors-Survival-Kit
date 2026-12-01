root <- normalizePath("docs_factory", mustWork = TRUE)
gendocs <- file.path(root, "gendocs")
source(file.path(gendocs, "makeup_styles", "common_helpers", "render_pdf.R"))
source(file.path(gendocs, "makeup_styles", "sandwich", "validate_pdf.R"))
filter <- file.path(gendocs, "lua_filters", "makeup.lua")

for (engine in c("pdflatex", "xelatex")) {
  input <- tempfile("hoa-style-test-", fileext = ".Rmd")
  output <- paste0(tools::file_path_sans_ext(input), ".pdf")
  writeLines(c(
    "---", "title: PDF Style Test", "---", "",
    "{style pstyle=sandwich}Short **bold** text with [a link](https://example.com) and a note.^[The note survives.]", "",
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
        !grepl("The note survives.", text, fixed = TRUE) ||
        !grepl("Second paragraph.", text, fixed = TRUE) ||
        !grepl("First forced line.", text, fixed = TRUE) ||
        !grepl("Second forced line.", text, fixed = TRUE) ||
        !grepl("Wrapped start", text, fixed = TRUE) ||
        !grepl("wrapped end.", text, fixed = TRUE)) stop("The PDF lost styled content.")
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
      failure <- tryCatch({
        renderMarkdownStylePdf(input, format, FALSE, function(pdf) stop("Custom validator failed."))
        NULL
      }, error = identity)
      if (!inherits(failure, "error") || !grepl("Custom validator failed.", conditionMessage(failure), fixed = TRUE) ||
          !identical(readLines(output, warn = FALSE), "previous output")) {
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
    for (path in c(input, output, paste0(tools::file_path_sans_ext(input), ".tex"))) {
      if (file.exists(path) && unlink(path) != 0L) warning(paste("Cannot remove test file:", path))
    }
  })
}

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
