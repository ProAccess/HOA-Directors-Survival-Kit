validateMarkdownStylePdf <- function(pdfPath) {
  base <- tools::file_path_sans_ext(pdfPath)
  logPath <- paste0(base, ".log")
  auxPath <- paste0(base, ".aux")
  fail <- function(message) stop(paste0("HOA_MARKDOWN_STYLE_ERROR: ", message), call. = FALSE)
  if (!file.exists(logPath)) {
    fail("The PDF style diagnostics are missing.")
  }
  log <- readLines(logPath, warn = FALSE)
  inside <- FALSE
  starts <- 0L
  for (line in log) {
    if (grepl("HOA-SANDWICH-BEGIN", line, fixed = TRUE)) {
      if (inside) fail("Nested sandwich paragraphs are not supported.")
      starts <- starts + 1L
      inside <- TRUE
    } else if (grepl("HOA-SANDWICH-END", line, fixed = TRUE)) {
      if (!inside) fail("A sandwich paragraph has an unexpected end.")
      inside <- FALSE
    } else if (inside && grepl("Overfull \\hbox", line, fixed = TRUE)) {
      fail("A sandwich paragraph contains text wider than the available line.")
    }
  }
  if (inside) fail("A sandwich paragraph did not finish.")
  checks <- regmatches(log, regexec("^HOA-SANDWICH-POS ([0-9]+) ([0-9]+) ([0-9]+)$", log))
  checks <- Filter(length, checks)
  if (length(checks) != starts) fail("Sandwich position records are missing or malformed.")
  if (starts == 0L) return(invisible(0L))
  if (!file.exists(auxPath)) fail("The PDF style diagnostics are missing.")
  aux <- readLines(auxPath, warn = FALSE)
  position <- function(id, side) {
    pattern <- paste0("^\\\\zref@newlabel\\{hoa-sandwich-", id, "-", side,
                      "\\}\\{\\\\posx\\{(-?[0-9]+)\\}\\\\posy\\{(-?[0-9]+)\\}\\\\abspage\\{([0-9]+)\\}\\}$")
    values <- regmatches(aux, regexec(pattern, aux))
    values <- Filter(length, values)
    if (length(values) != 1L) fail("A sandwich position is missing or duplicated.")
    as.numeric(values[[1L]][2:4])
  }
  ids <- integer()
  for (check in checks) {
    id <- as.integer(check[2])
    if (id %in% ids) fail("A sandwich paragraph identifier is duplicated.")
    ids <- c(ids, id)
    actual <- as.numeric(check[3])
    limit <- as.numeric(check[4])
    start <- position(id, "start")
    end <- position(id, "end")
    if (start[3] < 1 || end[3] < 1) fail("A sandwich page position is invalid.")
    expected <- limit
    if (start[3] == end[3] && start[2] == end[2]) {
      measured <- end[1] - start[1]
      if (measured >= 0 && measured <= limit) expected <- measured
    }
    if (actual != expected) fail("Sandwich positions did not converge; publish again.")
  }
  invisible(length(checks))
}
