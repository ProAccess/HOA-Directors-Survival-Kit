production <- yaml::read_yaml("docker-compose.prod.yml")
development <- yaml::read_yaml("docker-compose.yml")
mounts <- production$services$web$volumes
ports <- Filter(function(mount) {
  is.list(mount) && identical(mount$target, "/etc/apache2/ports.conf")
}, mounts)
if (length(ports) != 1L || !identical(ports[[1]]$source, "./docker/apache-ports-prod.conf") ||
    !isTRUE(ports[[1]]$read_only) || !identical(ports[[1]]$bind$create_host_path, FALSE)) {
  stop("Production Apache must use the required, read-only ports configuration.")
}
lines <- trimws(readLines(ports[[1]]$source, warn = FALSE))
listeners <- grep("^Listen[[:space:]]", lines, value = TRUE)
if (!identical(listeners, c("Listen 127.0.0.1:80", "Listen 127.0.0.1:443", "Listen 127.0.0.1:443"))) {
  stop("Production Apache listeners must bind to loopback.")
}
devMounts <- development$services$web$volumes
if (any(vapply(devMounts, function(mount) {
  if (is.list(mount)) identical(mount$target, "/etc/apache2/ports.conf")
  else grepl("/etc/apache2/ports.conf", mount, fixed = TRUE)
}, logical(1)))) {
  stop("Development must retain the image's standard Apache listener.")
}
cat("PASS production Apache binds to loopback without changing development\n")
