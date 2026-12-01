renderMarkdownStylePdf <- function(input, outputFormat, keepTex, validate) {
  if (!is.function(validate)) stop("HOA_MARKDOWN_STYLE_ERROR: A PDF validator function is required.", call. = FALSE)
  input <- normalizePath(input, mustWork = TRUE)
  directory <- dirname(input)
  staged <- tempfile(".hoa-style-", tmpdir = directory, fileext = ".pdf")
  stageBase <- tools::file_path_sans_ext(staged)
  targetBase <- file.path(directory, tools::file_path_sans_ext(basename(input)))
  extensions <- c("pdf", "tex", "log", "idx", "aux", "bcf", "blg", "bbl", "fls",
                  "out", "lof", "lot", "toc", "nav", "snm", "vrb", "ilg",
                  "ind", "xwm", "brf", "run.xml", "fdb_latexmk", "synctex.gz")
  previousOptions <- options(tinytex.clean = FALSE)
  on.exit({
    options(previousOptions)
    for (path in paste0(stageBase, ".", extensions)) {
      if (file.exists(path) && unlink(path) != 0L) {
        warning(paste("Cannot remove temporary PDF style file:", path), call. = FALSE)
      }
    }
  }, add = TRUE)
  output <- rmarkdown::render(input, output_format = outputFormat,
                              output_file = basename(staged), output_dir = directory)
  validate(output)
  if (isTRUE(keepTex)) {
    tex <- paste0(stageBase, ".tex")
    if (!file.exists(tex) || !file.rename(tex, paste0(targetBase, ".tex"))) {
      stop("HOA_MARKDOWN_STYLE_ERROR: Cannot preserve the generated TeX file.", call. = FALSE)
    }
  }
  if (!file.rename(output, paste0(targetBase, ".pdf"))) {
    stop("HOA_MARKDOWN_STYLE_ERROR: Cannot save the validated PDF.", call. = FALSE)
  }
  invisible(paste0(targetBase, ".pdf"))
}
