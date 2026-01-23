<?php
session_start(); // Start session to access Author mode information
error_reporting(E_ERROR | E_PARSE); // Suppress notices/warnings that could corrupt JSON
ini_set('display_errors', 0);
include_once("../config.php"); // Include globals

// Global lock file variable for cleanup
$globalLockFile = null;

// Register shutdown function to ensure lock cleanup on ANY exit (including 500 errors)
register_shutdown_function(function () {
    global $globalLockFile;
    if ($globalLockFile && file_exists($globalLockFile)) {
        unlink($globalLockFile);
        error_log("convert_md.php: [SHUTDOWN-CLEANUP] Lock file cleaned up on exit: " . basename($globalLockFile));
    }
});

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $assn_ID = $_POST['assn_ID'] ?? null;
    $markdownFileRelativePath = $_POST['markdownFile'] ?? null;
    $outputFormatKey = $_POST['format'] ?? null; // e.g., "html5", "pdf", "docx"
    $isProof = isset($_POST['isProof']) && $_POST['isProof'] === 'true'; // Add this line
    $isAuthorMode = isset($_POST['isAuthorMode']) && $_POST['isAuthorMode'] === 'true'; // Author mode flag
    $pubRelativePath = pathinfo($markdownFileRelativePath, PATHINFO_DIRNAME) . "/"; // Relative path to the publication

    header('Content-Type: application/json');

    $response = ['success' => false, 'message' => '', 'output_file' => null, 'debug_output' => []];
    $conversion_start_time = microtime(true);

    // --- Basic Validation ---
    if (!$assn_ID || !$markdownFileRelativePath || !$outputFormatKey) {
        $response['message'] = 'Missing required parameters.';
        if (ob_get_length()) {
            ob_clean();
        }
        header('Content-Type: application/json');
        echo json_encode($response);
        exit;
    }

    global $publish_config;
    if (!isset($publish_config['supported_formats'][$outputFormatKey])) {
        $response['message'] = "Unsupported output format: $outputFormatKey";
        if (ob_get_length()) {
            ob_clean();
        }
        header('Content-Type: application/json');
        echo json_encode($response);
        exit;
    }

    $formatInfo = $publish_config['supported_formats'][$outputFormatKey];
    $engine = $formatInfo['engine'];
    $format = $formatInfo['format'];
    $outputFileExtension = $formatInfo['ext'];

    $response['debug_output'][] = "Using engine: $engine, format: $format";

    // Validate input file exists - use mode-aware path resolution
    // Use explicit Author mode parameter passed from client, with session fallback
    if ($isAuthorMode) {
        $author_id = $_SESSION['author_id'] ?? $assn_ID;
        $baseUserFilesPath = getAuthorfilesTemplatesPath($author_id);
    } else {
        $sessionAuthorMode = session_status() === PHP_SESSION_ACTIVE && isset($_SESSION['is_author_mode']) && $_SESSION['is_author_mode'];
        if ($sessionAuthorMode) {
            $author_id = $_SESSION['author_id'] ?? $assn_ID;
            $baseUserFilesPath = getAuthorfilesTemplatesPath($author_id);
        } else {
            $baseUserFilesPath = $path_userfiles . $assn_ID . '/' . $documents_area_segment;
        }
    }
    $markdown_path_file = $baseUserFilesPath . $markdownFileRelativePath;

    if (!file_exists($markdown_path_file)) {
        error_log("convert_md.php: File not found at constructed path: " . $markdown_path_file);
        $response['message'] = "Input file not found: $markdownFileRelativePath (full path: $markdown_path_file)";
        if (ob_get_length()) {
            ob_clean();
        }
        header('Content-Type: application/json');
        echo json_encode($response);
        exit;
    }

    // Parse YAML front matter to determine if we need special handling
    $yamlFrontMatter = null;
    $markdownContent = file_get_contents($markdown_path_file);
    if (preg_match('/^---\s*\n(.*?)\n---\s*\n/s', $markdownContent, $matches)) {
        try {
            // Simple check for toc_float - let R Markdown handle the full parsing
            $yamlText = $matches[1];
            if (strpos($yamlText, 'html_document:') !== false && strpos($yamlText, 'toc_float:') !== false) {
                // Basic structure to indicate toc_float is present
                $yamlFrontMatter = [
                    'output' => [
                        'html_document' => [
                            'toc_float' => true
                        ]
                    ]
                ];
                error_log("convert_md.php: toc_float detected in YAML");
            }
        } catch (Exception $e) {
            error_log("convert_md.php: Error parsing YAML front matter: " . $e->getMessage());
        }
    }

    // For Proof mode, force toc_float behavior
    if ($isProof) {
        $yamlFrontMatter = [
            'output' => [
                'html_document' => [
                    'toc_float' => true
                ]
            ]
        ];
        error_log("convert_md.php: Proof mode - forcing toc_float");
    }

    // --- Resource Management & Environment Setup ---
    $rExecutablePath = '/usr/local/bin/R';
    $pandocDirectory = '/usr/local/bin';

    // Cleanup any orphaned R processes from previous failed attempts
    $cleanupCmd = "pkill -f 'R.*rmarkdown::render.*" . basename($inputFile) . "' 2>/dev/null || true";
    shell_exec($cleanupCmd);

    // Ensure clean environment variable state
    if (is_dir($pandocDirectory)) {
        putenv("RSTUDIO_PANDOC=" . $pandocDirectory);
        $response['debug_RSTUDIO_PANDOC_SET'] = getenv('RSTUDIO_PANDOC');
        $response['debug_environment_cleanup'] = 'Process cleanup executed';
    } else {
        error_log("convert_md.php: Specified pandoc directory for RSTUDIO_PANDOC ('" . $pandocDirectory . "') not found.");
    }

    // Handle filenames with special characters that R can't process
    $needsTemporaryFile = false;
    $temporaryFile = null;
    $originalInputPath = $markdown_path_file;

    // --- Palette extraction (front matter + companion YAML) for downstream use ---
    $palette = [
        'accent-darkest' => null,
        'accent-darker' => null,
        'accent-dark' => null,
        'accent-medium' => null,
        'accent' => null,
        'accent-light' => null,
        'accent-lighter' => null,
        'accent-lightest' => null
    ];

    $paletteSections = [];
    if (preg_match('/^---\s*\r?\n(.*?)\r?\n---/s', $markdownContent, $mYaml)) {
        $paletteSections[] = $mYaml[1];
    }
    $yamlCandidates = glob(dirname($markdown_path_file) . '/*_YAML.txt');
    if ($yamlCandidates) {
        foreach ($yamlCandidates as $yc) {
            $content = file_get_contents($yc);
            if ($content !== false) {
                $paletteSections[] = $content;
            }
        }
    }

    foreach ($paletteSections as $section) {
        foreach ($palette as $k => $_) {
            if (empty($palette[$k]) && preg_match('/^\s*' . preg_quote($k, '/') . '\s*:\s*["\']?([#A-Fa-f0-9]{3,9})["\']?/m', $section, $mVal)) {
                $palette[$k] = $mVal[1];
            }
        }
        if (empty($palette['accent']) && preg_match('/^\s*accent_color\s*:\s*["\']?([#A-Fa-f0-9]{3,9})["\']?/m', $section, $mAccent)) {
            $palette['accent'] = $mAccent[1];
        }
    }

    $paletteDefaults = [
        'accent-darkest' => '#1e3a5f',
        'accent-darker' => '#25527f',
        'accent-dark' => '#2a5f93',
        'accent-medium' => '#3069A6',
        'accent' => '#3069A6',
        'accent-light' => '#5a8dc2',
        'accent-lighter' => '#8bb2d8',
        'accent-lightest' => '#e8f2ff'
    ];
    foreach ($paletteDefaults as $k => $v) {
        if (empty($palette[$k])) {
            $palette[$k] = $v;
        }
    }

    // Check if filename contains characters that R's rmarkdown::render() doesn't support
    $basename = basename($markdown_path_file);
    if (preg_match('/[ <>()|\\\\:&;#?*\']/', $basename)) {
        $needsTemporaryFile = true;

        // Create a safe temporary filename with descriptive prefix for HTML dependencies
        $safeBasename = preg_replace('/[ <>()|\\\\:&;#?*\']/', '_', $basename);
        $temporaryFile = dirname($markdown_path_file) . '/' . 'html_dependencies_' . $safeBasename;

        // Copy original file to temporary location
        if (!copy($markdown_path_file, $temporaryFile)) {
            $response['message'] = "Failed to create temporary file for processing: $temporaryFile";
            if (ob_get_length()) {
                ob_end_clean();
            }
            echo json_encode($response);
            return;
        }

        // Fix relative paths in temporary file for LaTeX resources
        $tempContent = file_get_contents($temporaryFile);
        if ($tempContent !== false) {
            // Convert relative image paths to absolute paths based on original document location
            $originalDir = dirname($originalInputPath);

            // Fix ALL resource paths (relative and malformed absolute) to clean absolute paths
            // This ensures reliability across Normal mode and Author mode directory structures

            // Pattern 1A removed - malformed paths now fixed at source in file_functions.php

            // Pattern 1B: Template files in YAML front matter (relative paths - use config.php paths)
            $tempContent = preg_replace_callback(
                '/(\s*template:\s*)(\.\.\/[^\s\n]+)/',
                function ($matches) use ($path_gendocs_abs) {
                    $prefix = $matches[1];
                    $relativePath = $matches[2];

                    // Use proper path resolution based on gendocs structure
                    // Convert ../../../../gendocs/templates/eisvogel.latex to absolute path
                    if (preg_match('/^(\.\.\/)*gendocs\/(.+)$/', $relativePath, $pathMatches)) {
                        $templatePath = $pathMatches[2]; // e.g., "templates/eisvogel.latex"
                        $absolutePath = $path_gendocs_abs . $templatePath;

                        if (file_exists($absolutePath)) {
                            error_log("convert_md.php: Resolved template path: $relativePath -> $absolutePath");
                            return $prefix . $absolutePath;
                        } else {
                            error_log("convert_md.php: Template file not found: $absolutePath (from $relativePath)");
                        }
                    } else {
                        error_log("convert_md.php: Template path does not match expected gendocs pattern: $relativePath");
                    }

                    return $matches[0]; // Keep original if resolution fails
                },
                $tempContent
            );

            // Pattern 2: titlepage-background images (use proper path resolution from document context)
            $tempContent = preg_replace_callback(
                '/titlepage-background:\s*([\.\/]+[^\s\n]+)/',
                function ($matches) use ($originalDir) {
                    $relativePath = $matches[1];

                    // Build absolute path by combining document directory with relative path
                    $testPath = $originalDir . '/' . $relativePath;
                    $absolutePath = realpath($testPath);

                    if ($absolutePath && file_exists($absolutePath)) {
                        error_log("convert_md.php: Resolved titlepage path: $relativePath -> $absolutePath");
                        return 'titlepage-background: ' . $absolutePath;
                    }

                    // If that fails, try adding /authors/ to publications paths
                    if (strpos($relativePath, '/publications/') !== false) {
                        $correctedPath = str_replace('/publications/', '/publications/authors/', $relativePath);
                        $testPath = $originalDir . '/' . $correctedPath;
                        $absolutePath = realpath($testPath);

                        if ($absolutePath && file_exists($absolutePath)) {
                            error_log("convert_md.php: Corrected titlepage path: $relativePath -> $correctedPath -> $absolutePath");
                            return 'titlepage-background: ' . $absolutePath;
                        }
                    }

                    error_log("convert_md.php: Could not resolve titlepage path: $relativePath (from $originalDir)");
                    return $matches[0]; // Keep original if resolution fails
                },
                $tempContent
            );

            // Pattern 3: Lua filters in pandoc_args (use config.php paths for gendocs resources)
            $tempContent = preg_replace_callback(
                '/(--lua-filter=)([\.\/]+[^\s\'"]+)/',
                function ($matches) use ($path_gendocs_abs, $originalDir) {
                    $prefix = $matches[1];
                    $relativePath = $matches[2];

                    // Handle gendocs paths specially using config.php paths
                    if (preg_match('/^(\.\.\/)*gendocs\/(.+)$/', $relativePath, $pathMatches)) {
                        $luaPath = $pathMatches[2]; // e.g., "place-image.lua"
                        $absolutePath = $path_gendocs_abs . $luaPath;

                        if (file_exists($absolutePath)) {
                            error_log("convert_md.php: Resolved Lua filter path: $relativePath -> $absolutePath");
                            return $prefix . $absolutePath;
                        }
                    } else {
                        // For non-gendocs paths, resolve from document directory
                        $testPath = $originalDir . '/' . $relativePath;
                        $absolutePath = realpath($testPath);

                        if ($absolutePath && file_exists($absolutePath)) {
                            error_log("convert_md.php: Resolved Lua filter path: $relativePath -> $absolutePath");
                            return $prefix . $absolutePath;
                        }
                    }

                    error_log("convert_md.php: Could not resolve Lua filter path: $relativePath (from $originalDir)");
                    return $matches[0]; // Keep original if resolution fails
                },
                $tempContent
            );

            // Pattern 4: CSS files (use config.php paths for gendocs resources)
            $tempContent = preg_replace_callback(
                '/(css:\s*)([\.\/]+[^\s\n]+)/',
                function ($matches) use ($path_gendocs_abs, $originalDir) {
                    $prefix = $matches[1];
                    $relativePath = $matches[2];

                    // Handle gendocs paths specially using config.php paths
                    if (preg_match('/^(\.\.\/)*gendocs\/(.+)$/', $relativePath, $pathMatches)) {
                        $cssPath = $pathMatches[2]; // e.g., "css-md/mdstyles.css"
                        $absolutePath = $path_gendocs_abs . $cssPath;

                        if (file_exists($absolutePath)) {
                            error_log("convert_md.php: Resolved CSS path: $relativePath -> $absolutePath");
                            return $prefix . $absolutePath;
                        }
                    } else {
                        // For non-gendocs paths, resolve from document directory
                        $testPath = $originalDir . '/' . $relativePath;
                        $absolutePath = realpath($testPath);

                        if ($absolutePath && file_exists($absolutePath)) {
                            error_log("convert_md.php: Resolved CSS path: $relativePath -> $absolutePath");
                            return $prefix . $absolutePath;
                        }
                    }

                    error_log("convert_md.php: Could not resolve CSS path: $relativePath (from $originalDir)");
                    return $matches[0]; // Keep original if resolution fails
                },
                $tempContent
            );

            // Pattern 5: includes/in_header (resolve pdf.tex and similar resources)
            $tempContent = preg_replace_callback(
                '/(in_header:\s*)([\.\/]+[^\s\n]+)/',
                function ($matches) use ($path_gendocs_abs, $originalDir) {
                    $prefix = $matches[1];
                    $relativePath = $matches[2];

                    // Establish gendocs base with fallback
                    $gendocsBase = $path_gendocs_abs;
                    if (!$gendocsBase || !is_dir($gendocsBase)) {
                        $maybe = realpath(__DIR__ . '/../gendocs/');
                        if ($maybe) {
                            $gendocsBase = rtrim($maybe, '/') . '/';
                        }
                    }

                    if (preg_match('/^(\.\.\/)*gendocs\/(.+)$/', $relativePath, $pathMatches)) {
                        $incPath = $pathMatches[2];
                        $absolutePath = $gendocsBase . $incPath;
                        if ($absolutePath && file_exists($absolutePath)) {
                            error_log("convert_md.php: Resolved in_header path: $relativePath -> $absolutePath");
                            return $prefix . $absolutePath;
                        }
                    } else {
                        $testPath = $originalDir . '/' . $relativePath;
                        $absolutePath = realpath($testPath);
                        if ($absolutePath && file_exists($absolutePath)) {
                            error_log("convert_md.php: Resolved in_header path: $relativePath -> $absolutePath");
                            return $prefix . $absolutePath;
                        }
                    }

                    // If unresolved, fallback to gendocs/css-md/pdf.tex when available
                    if ($gendocsBase && file_exists($gendocsBase . 'css-md/pdf.tex')) {
                        $fallbackPdf = $gendocsBase . 'css-md/pdf.tex';
                        error_log("convert_md.php: Fallback in_header to gendocs pdf.tex for: $relativePath");
                        return $prefix . $fallbackPdf;
                    }

                    error_log("convert_md.php: Skipping unresolved in_header path: $relativePath (from $originalDir)");
                    return '';
                },
                $tempContent
            );

            // Hard fallback replacement for common pdf.tex include when still unresolved
            if (strpos($tempContent, 'in_header: css-md/pdf.tex') !== false) {
                $gendocsBase = $path_gendocs_abs;
                if (!$gendocsBase || !is_dir($gendocsBase)) {
                    $maybe = realpath(__DIR__ . '/../gendocs/');
                    if ($maybe) {
                        $gendocsBase = rtrim($maybe, '/') . '/';
                    }
                }
                if ($gendocsBase && file_exists($gendocsBase . 'css-md/pdf.tex')) {
                    $absPdf = $gendocsBase . 'css-md/pdf.tex';
                    $tempContent = str_replace('in_header: css-md/pdf.tex', 'in_header: ' . $absPdf, $tempContent);
                    error_log("convert_md.php: Applied hard fallback to absolute pdf.tex include: $absPdf");
                }
            }

            // Write the modified content back
            if (file_put_contents($temporaryFile, $tempContent) === false) {
                error_log("convert_md.php: Warning - Failed to update temporary file with absolute paths");
            } else {
                error_log("convert_md.php: Updated temporary file with absolute image paths");
            }
        }

        $rInputPath = $temporaryFile;
        error_log("convert_md.php: Created temporary file '$temporaryFile' for '$markdown_path_file'");
    } else {
        $rInputPath = $markdown_path_file;
    }

    // For PDF outputs, ensure eisvogel heading-color follows accent palette and map titlepage colors
    if (($format === 'pdf_document' || $outputFileExtension === 'pdf') && !empty($palette['accent'])) {
        $headingColorHex = ltrim($palette['accent'], '#');
        $titleTextHex = !empty($palette['accent-dark']) ? ltrim($palette['accent-dark'], '#') : null;
        $titleRuleHex = !empty($palette['accent']) ? ltrim($palette['accent'], '#') : null;
        $patchPath = $rInputPath;
        if (!$needsTemporaryFile) {
            $needsTemporaryFile = true;
            $safeBasename = preg_replace('/[ <>()|\\:&;#?*"]/', '_', basename($markdown_path_file));
            $temporaryFile = dirname($markdown_path_file) . '/' . 'palette_' . $safeBasename;
            if (!copy($rInputPath, $temporaryFile)) {
                error_log("convert_md.php: Failed to create palette temporary file: $temporaryFile");
            } else {
                $patchPath = $temporaryFile;
                $rInputPath = $temporaryFile;
                $originalInputPath = $markdown_path_file; // ensure rename logic uses original name
            }
        }

        if ($patchPath && file_exists($patchPath)) {
            $content = file_get_contents($patchPath);
            if ($content !== false) {
                $patched = false;

                $applyYamlKey = function ($content, $key, $value) use (&$patched) {
                    if (!$value) {
                        return $content;
                    }
                    if (preg_match('/^' . preg_quote($key, '/') . '\s*:\s*.+$/m', $content)) {
                        $content = preg_replace('/^' . preg_quote($key, '/') . '\s*:\s*.+$/m', $key . ': ' . $value, $content);
                        $patched = true;
                    } elseif (preg_match('/^(---\s*\r?\n)/', $content)) {
                        $content = preg_replace('/^(---\s*\r?\n)/', "\\1{$key}: {$value}\n", $content, 1);
                        $patched = true;
                    }
                    return $content;
                };

                $content = $applyYamlKey($content, 'heading-color', $headingColorHex);
                // Leave titlepage-color at template default (white) intentionally
                $content = $applyYamlKey($content, 'titlepage-text-color', $titleTextHex);
                $content = $applyYamlKey($content, 'titlepage-rule-color', $titleRuleHex);

                if ($patched) {
                    file_put_contents($patchPath, $content);
                }
            }
        }
    }

    // Define preprocessing function before using it
    function preprocessMarkdownForEpub($content)
    {
        // Remove LaTeX commands that don't work in EPUB
        $content = preg_replace('/\\\\newpage\s*/', '', $content);

        // Fix malformed abbreviation tags
        $content = preg_replace('/<abbr>([^<]+)<abbr>/', '<abbr>$1</abbr>', $content);

        // Convert complex image attributes to simpler format
        $content = preg_replace('/\{[^}]*position=float-right[^}]*\}/', '{style="float: right; width: 30%;"}', $content);
        $content = preg_replace('/\{[^}]*position=center[^}]*\}/', '{style="display: block; margin: 0 auto;"}', $content);
        $content = preg_replace('/\{width=(\d+)%[^}]*\}/', '{style="width: $1%;"}', $content);

        // Remove other complex attributes that EPUB doesn't support
        $content = preg_replace('/\{[^}]*adjust_frame_ht=[^}]*\}/', '', $content);

        return $content;
    }

    if ($engine === 'rmarkdown') {
        // Use RMarkdown for supported formats
        $rExecutablePath = '/usr/local/bin/R';
        // Environment variable already set at script initialization - avoid duplicate setting

        // Validate environment is properly configured
        $pandocEnv = getenv('RSTUDIO_PANDOC');
        if (!$pandocEnv || !is_dir($pandocEnv)) {
            error_log("convert_md.php: [ENV-ERROR] RSTUDIO_PANDOC not properly set: '$pandocEnv'");
            $response['status'] = 'error';
            $response['message'] = 'Environment configuration error. Please try again.';
            if (isset($lockFile) && file_exists($lockFile)) unlink($lockFile);
            echo json_encode($response);
            exit;
        }
        error_log("convert_md.php: [ENV-OK] RSTUDIO_PANDOC validated: $pandocEnv");

        // Adjust R expression based on format
        if ($format == "pdf_document" || $outputFileExtension == "pdf") {
            // Enhanced PDF-specific expression with better debugging and LaTeX error handling
            // CRITICAL: Use original document directory for working directory to preserve relative paths
            $workingDirectory = dirname($originalInputPath);

            $rExpression = sprintf(
                "tryCatch({
                # Set working directory to ORIGINAL document location for relative path resolution
                setwd('%s')
                
                # Create debug logger
                log_debug <- function(msg) {
                    cat(paste0('[DEBUG] ', msg, '\\n'))
                    flush.console()
                }
                
                # Log working directory and file paths
                log_debug(paste0('Working directory set to: ', getwd()))
                log_debug(paste0('Processing file: ', '%s'))
                
                # Check if image paths resolve correctly
                image_path <- '../../../../publications/images-common/title-page-plain.pdf'
                if (file.exists(image_path)) {
                    log_debug(paste0('Image path FOUND: ', normalizePath(image_path)))
                } else {
                    log_debug(paste0('Image path NOT FOUND: ', image_path))
                    log_debug(paste0('Current files: ', paste(list.files('.', recursive=FALSE), collapse=', ')))
                }
                
                # Log YAML processing
                log_debug('Checking YAML front matter')
                yaml_content <- tryCatch({
                    rmarkdown:::yaml_front_matter('%s')
                }, error = function(e) {
                    log_debug(paste0('YAML ERROR: ', e$message))
                    NULL
                })
                
                if (!is.null(yaml_content)) {
                    log_debug('YAML parsed successfully')
                }
                
                # Use YAML front matter configuration (including eisvogel template and Lua filters)
                rmarkdown::render('%s', output_format = 'pdf_document')

            }, error = function(e) {
                # Specialized error handling for PDF
                err_msg <- if(is.character(e$message)) e$message else paste('Error:', as.character(e))
                
                # Check for common LaTeX errors
                if (grepl('LaTeX Error', err_msg) || grepl('Fatal error', err_msg)) {
                    cat('LATEX ERROR:', err_msg, '\\n')
                } else if (grepl('YAML', err_msg, ignore.case=TRUE)) {
                    cat('YAML ERROR:', err_msg, '\\n')
                } else {
                    cat('CONVERSION ERROR:', err_msg, '\\n')
                }
                quit(status = 1)
            })",
                $workingDirectory,     // Working directory - ORIGINAL document location
                $rInputPath,           // File being processed (may be temporary)
                $rInputPath,           // For YAML check - properly quoted for R
                $rInputPath            // For rendering - properly quoted for R
            );
        } else {
            // DOCX via RMarkdown: apply reference palette/template through reference_docx
            if ($format === 'word_document' || $outputFileExtension === 'docx') {
                $gendocsBase = rtrim($path_gendocs_abs ?? '', '/');
                $paletteRef = $gendocsBase ? $gendocsBase . '/templates/reference_palette.dotx' : null;
                $fallbackRef = $gendocsBase ? $gendocsBase . '/templates/reference_template.dotx' : null;

                $selectedRef = null;
                if ($paletteRef && file_exists($paletteRef)) {
                    $selectedRef = $paletteRef;
                } elseif ($fallbackRef && file_exists($fallbackRef)) {
                    $selectedRef = $fallbackRef;
                }

                if ($selectedRef) {
                    error_log("convert_md.php: Using DOCX reference_docx: " . $selectedRef);
                    $rExpression = sprintf(
                        "tryCatch({\n                rmarkdown::render('%s', output_format = rmarkdown::word_document(reference_docx = '%s'))\n            }, error = function(e) {\n                tryCatch({\n                    err_msg <- if(is.character(e$message)) e$message else paste('Error:', as.character(e))\n                    cat('CONVERSION ERROR:', err_msg, '\\n')\n                }, error = function(nested_error) {\n                    cat('CONVERSION ERROR: Failed to process document. Check YAML structure.\\n')\n                })\n                quit(status = 1)\n            })",
                        $rInputPath,
                        $selectedRef
                    );
                } else {
                    error_log("convert_md.php: No DOCX reference template found; rendering without reference_docx");
                    $rExpression = sprintf(
                        "tryCatch({\n                rmarkdown::render('%s', output_format = '%s')\n            }, error = function(e) {\n                tryCatch({\n                    err_msg <- if(is.character(e$message)) e$message else paste('Error:', as.character(e))\n                    cat('CONVERSION ERROR:', err_msg, '\\n')\n                }, error = function(nested_error) {\n                    cat('CONVERSION ERROR: Failed to process document. Check YAML structure.\\n')\n                })\n                quit(status = 1)\n            })",
                        $rInputPath,
                        $format
                    );
                }
            } elseif ($format === 'html_document' && ($yamlFrontMatter && isset($yamlFrontMatter['output']['html_document']) || $isProof)) {
                // For HTML with special YAML configuration (like toc_float), use YAML front matter
                if ($isProof) {
                    $rExpression = sprintf(
                        "tryCatch({
                    rmarkdown::render('%s', output_options = list(
                        self_contained = FALSE,
                        toc = TRUE,
                        toc_float = list(collapsed = FALSE, smooth_scroll = TRUE)
                    ))
                }, error = function(e) {
                    # More robust error handling with better pattern matching
                    tryCatch({
                        err_msg <- if(is.character(e$message)) e$message else paste('Error:', as.character(e))
                        cat('CONVERSION ERROR:', err_msg, '\\n')
                    }, error = function(nested_error) {
                        # If we can't extract the message properly, give a generic error
                        cat('CONVERSION ERROR: Failed to process document. Check YAML structure.\\n')
                    })
                    quit(status = 1)
                })",
                        $rInputPath
                    );
                } else {
                    $rExpression = sprintf(
                        "tryCatch({
                    rmarkdown::render('%s', output_options = list(self_contained = FALSE))
                }, error = function(e) {
                    # More robust error handling with better pattern matching
                    tryCatch({
                        err_msg <- if(is.character(e$message)) e$message else paste('Error:', as.character(e))
                        cat('CONVERSION ERROR:', err_msg, '\\n')
                    }, error = function(nested_error) {
                        # If we can't extract the message properly, give a generic error
                        cat('CONVERSION ERROR: Failed to process document. Check YAML structure.\\n')
                    })
                    quit(status = 1)
                })",
                        $rInputPath
                    );
                }
            } else {
                // Original expression for other non-PDF formats
                $rExpression = sprintf(
                    "tryCatch({
                rmarkdown::render('%s', output_format = '%s')
            }, error = function(e) {
                # More robust error handling with better pattern matching
                tryCatch({
                    err_msg <- if(is.character(e$message)) e$message else paste('Error:', as.character(e))
                    cat('CONVERSION ERROR:', err_msg, '\\n')
                }, error = function(nested_error) {
                    # If we can't extract the message properly, give a generic error
                    cat('CONVERSION ERROR: Failed to process document. Check YAML structure.\\n')
                })
                quit(status = 1)
            })",
                    $rInputPath,
                    $format
                );
            }
        }

        $escapedRExpression = escapeshellarg($rExpression);
        $command = $rExecutablePath . " -e " . $escapedRExpression;
    } elseif ($engine === 'pandoc') {
        // Use Pandoc directly for formats like epub, plain, rtf, etc.
        $pandocExecutablePath = '/usr/local/bin/pandoc';

        $inputFileName = basename($markdown_path_file);
        $escapedInputFileName = escapeshellarg($inputFileName);
        $outputFileName = pathinfo($markdown_path_file, PATHINFO_FILENAME) . '.' . $outputFileExtension;
        $escapedOutputFileName = escapeshellarg($outputFileName);
        $command = $pandocExecutablePath . " " . $escapedInputFileName . " -o " . $escapedOutputFileName . " -t " . $format;
    } else {
        $response['message'] = "Unsupported engine: $engine";
        if (ob_get_length()) {
            ob_clean();
        }
        header('Content-Type: application/json');
        echo json_encode($response);
        exit;
    }

    error_log("convert_md.php: Command to execute: " . $command); // For debugging

    $exec_output = [];
    $return_var = -1;

    // Ensure TeX Live binaries (including tlmgr) are on PATH for LaTeX engines
    $texbin = '/Library/TeX/texbin';
    if (is_dir($texbin)) {
        $currentPath = getenv('PATH') ?: '';
        if (strpos($currentPath, $texbin) === false) {
            $newPath = $texbin . ':' . $currentPath;
            putenv("PATH={$newPath}");
            error_log("convert_md.php: [ENV] Prepending TeX bin to PATH: {$texbin}");
        }
    } else {
        error_log("convert_md.php: [ENV-WARN] TeX bin path not found: {$texbin}");
    }

    // File lock management - prevent concurrent conversions of same file
    $lockFile = dirname($markdown_path_file) . '/.conversion_' . basename($markdown_path_file) . '.lock';
    global $globalLockFile;
    $globalLockFile = $lockFile; // Set global for shutdown cleanup

    if (file_exists($lockFile)) {
        $lockAge = time() - filemtime($lockFile);
        if ($lockAge > 60) { // 1 minute - cleanup stale locks (reduced from 5 minutes for faster retry)
            unlink($lockFile);
            error_log("convert_md.php: Removed stale lock file (age: ${lockAge}s)");
        } else {
            $response['status'] = 'error';
            $response['message'] = 'Document conversion already in progress. Please try again in a moment.';
            error_log("convert_md.php: Active lock detected, conversion blocked (age: ${lockAge}s)");
            echo json_encode($response);
            exit;
        }
    }
    file_put_contents($lockFile, time());
    error_log("convert_md.php: Lock file created: " . basename($lockFile));

    // Change to the directory of the input file so relative paths work
    $original_dir = getcwd();
    chdir(dirname($markdown_path_file));
    // Prepare environment for PDF conversion if needed
    if ($format == "pdf_document" || $outputFileExtension == "pdf") {
        $pdf_prep_start = microtime(true);
        error_log("convert_md.php: [PDF-PREP] Starting PDF environment preparation at " . date('Y-m-d H:i:s.u'));

        // Normalize literal \n escapes in the actual R input file (handles temp/html_dependencies variants)
        $normalizeLiteralNewlines = function ($path) {
            if (!file_exists($path)) {
                return false;
            }
            $content = file_get_contents($path);
            if ($content === false) {
                return false;
            }
            $before = $content;
            $protected = [
                '\\newpage'   => '__PROTECT_NEWPAGE__',
                '\\newline'   => '__PROTECT_NEWLINE__',
                '\\linebreak' => '__PROTECT_LINEBREAK__'
            ];
            $content = strtr($content, $protected);
            $content = preg_replace('/\\\\n/', "\n", $content);
            $content = strtr($content, array_flip($protected));
            if ($content !== $before) {
                file_put_contents($path, $content);
                error_log("convert_md.php: [NORMALIZE] Replaced literal \\n escapes in: $path");
                return true;
            }
            return false;
        };

        // Normalize both the render input and the original markdown path
        $rInputForNormalization = $rInputPath ?? $markdown_path_file;
        $normalizeLiteralNewlines($rInputForNormalization);
        if ($rInputForNormalization !== $markdown_path_file) {
            $normalizeLiteralNewlines($markdown_path_file);
        }

        // Check and fix YAML issues that commonly break PDF conversion
        $content = file_get_contents($markdown_path_file);
        if ($content !== false && preg_match('/^---\s*\n(.*?)\n---\s*\n/s', $content, $matches)) {
            error_log("convert_md.php: [YAML-CHECK] Checking YAML for PDF compatibility");
            $yaml = $matches[1];
            $needsFix = false;

            // Fix common YAML issues for LaTeX
            if (strpos($yaml, '\_--\_') !== false) {
                $yaml = str_replace('\_--\_', '\\textendash{}', $yaml);
                $needsFix = true;
                error_log("convert_md.php: [YAML-FIX] Applied LaTeX dash fix");
            }
        }

        // Normalize literal \n escapes in the full document to real newlines (protect LaTeX commands)
        if ($content !== false) {
            $protected = [
                '\\newpage'   => '__PROTECT_NEWPAGE__',
                '\\newline'   => '__PROTECT_NEWLINE__',
                '\\linebreak' => '__PROTECT_LINEBREAK__'
            ];
            $content = strtr($content, $protected);
            $content = preg_replace('/\\\\n/', "\n", $content);
            $content = strtr($content, array_flip($protected));
            file_put_contents($markdown_path_file, $content);
        }

        // Allow a longer timeout for PDF conversion
        global $publish_config;
        $pdf_timeout = $publish_config['timeout_config']['pdf_conversion_timeout'] ?? 180;
        set_time_limit($pdf_timeout);
        error_log("convert_md.php: [TIMEOUT] Set PDF timeout to {$pdf_timeout} seconds");

        // File stability delay before conversion
        $pre_delay = $publish_config['timeout_config']['file_stability_delay_pre'] ?? 500000;
        error_log("convert_md.php: [DELAY] Starting file stability delay ({$pre_delay} μs)");
        usleep($pre_delay);

        $pdf_prep_end = microtime(true);
        $pdf_prep_duration = ($pdf_prep_end - $pdf_prep_start) * 1000;
        error_log("convert_md.php: [PDF-PREP] Completed in {$pdf_prep_duration}ms");
    }

    // Set timeout for all conversions (not just PDF) - template processing can be time-intensive
    global $publish_config;
    $conversion_timeout = $publish_config['timeout_config']['template_conversion_timeout'] ?? 90;
    set_time_limit($conversion_timeout);
    error_log("convert_md.php: [TIMEOUT] Set conversion timeout to {$conversion_timeout} seconds for {$outputFormatKey} format");

    // Execute the command with enhanced timing
    $exec_start = microtime(true);
    error_log("convert_md.php: [EXEC-START] Executing command at " . date('Y-m-d H:i:s.u') . ": " . $command);

    exec($command . ' 2>&1', $exec_output, $return_var);
    chdir($original_dir);

    // Cleanup lock file immediately after execution
    if (isset($lockFile) && file_exists($lockFile)) {
        unlink($lockFile);
        global $globalLockFile;
        $globalLockFile = null; // Clear global to prevent double cleanup
        error_log("convert_md.php: Lock file cleaned up after execution");
    }

    $exec_end = microtime(true);
    $exec_duration = ($exec_end - $exec_start) * 1000;
    error_log("convert_md.php: [EXEC-END] Command completed in {$exec_duration}ms with return code: $return_var");

    // Post-conversion filesystem stability delay
    $post_delay = $publish_config['timeout_config']['file_stability_delay_post'] ?? 1000000;
    error_log("convert_md.php: [DELAY] Starting filesystem stability delay ({$post_delay} μs)");
    usleep($post_delay);
    error_log("convert_md.php: [DELAY] Filesystem delay completed");

    $response['debug_output'] = array_merge($response['debug_output'], $exec_output);

    // If the tool reported failure but the output file actually exists, treat as warn-only
    if ($return_var !== 0) {
        $expectedPaths = [];

        // Normal expected output next to the markdown/Rmd being processed
        $expectedPaths[] = dirname($markdown_path_file) . '/' . pathinfo($markdown_path_file, PATHINFO_FILENAME) . '.' . $outputFileExtension;

        // If we created a temporary file, also check the temp-named output
        if (!empty($needsTemporaryFile) && !empty($temporaryFile)) {
            $expectedPaths[] = dirname($temporaryFile) . '/' . pathinfo($temporaryFile, PATHINFO_FILENAME) . '.' . $outputFileExtension;
        }

        $foundOutput = null;
        foreach ($expectedPaths as $path) {
            if ($path && file_exists($path)) {
                $foundOutput = $path;
                break;
            }
        }

        if ($foundOutput) {
            error_log("convert_md.php: [WARN] Command returned {$return_var} but output file exists: {$foundOutput}; treating as success with warnings");
            $return_var = 0; // Allow downstream success handling
        }
    }

    // Add PDF-specific recovery for failed conversions with enhanced diagnostics
    if (($format == "pdf_document" || $outputFileExtension == "pdf") && $return_var !== 0) {
        $recovery_start = microtime(true);
        error_log("convert_md.php: [RECOVERY-START] PDF conversion failed (code: $return_var), analyzing error and attempting recovery");

        // Look for specific errors in output
        $errorMessage = implode("\n", $exec_output);
        $latex_error = false;
        $yaml_error = false;

        // Enhanced error pattern detection
        if (
            strpos($errorMessage, "LaTeX Error") !== false ||
            strpos($errorMessage, "Fatal error") !== false ||
            strpos($errorMessage, "Emergency stop") !== false ||
            strpos($errorMessage, "pdflatex") !== false
        ) {
            $latex_error = true;
            error_log("convert_md.php: [ERROR-TYPE] Detected LaTeX engine error");
        }

        if (strpos($errorMessage, "YAML") !== false || strpos($errorMessage, "yaml") !== false) {
            $yaml_error = true;
            error_log("convert_md.php: [ERROR-TYPE] Detected YAML parsing error");
        }

        // Try alternate LaTeX engine as recovery strategy
        if ($latex_error || $yaml_error) {
            error_log("convert_md.php: [RECOVERY-ATTEMPT] Starting XeLaTeX engine recovery");

            // Create a recovery R expression using XeLaTeX with proper working directory
            $recoveryExpression = sprintf(
                "tryCatch({
                # Set working directory to ORIGINAL document location for recovery
                setwd('%s')
                cat('[RECOVERY] Working directory set to:', getwd(), '\\n')
                
                rmarkdown::render('%s', 
                                 output_format = rmarkdown::pdf_document(
                                     latex_engine = 'xelatex',
                                     pandoc_args = c('--pdf-engine-opt=-shell-escape')
                                 ))
            }, error = function(e) {
                cat('RECOVERY ERROR:', e$message, '\\n')
                quit(status = 1)
            })",
                $workingDirectory,  // Use same working directory as main conversion
                $rInputPath
            );

            $escapedRecoveryExpression = escapeshellarg($recoveryExpression);
            $recoveryCommand = $rExecutablePath . " -e " . $escapedRecoveryExpression;

            // Execute recovery command with enhanced timing
            $recovery_output = [];
            $recovery_status = -1;
            $recovery_exec_start = microtime(true);

            error_log("convert_md.php: [RECOVERY-EXEC] Executing XeLaTeX recovery at " . date('Y-m-d H:i:s.u') . ": " . $recoveryCommand);
            // Note: Working directory is handled within R expression for recovery as well
            exec($recoveryCommand . ' 2>&1', $recovery_output, $recovery_status);

            $recovery_exec_end = microtime(true);
            $recovery_exec_duration = ($recovery_exec_end - $recovery_exec_start) * 1000;

            // Check if recovery was successful
            if ($recovery_status === 0) {
                $recovery_end = microtime(true);
                $total_recovery_duration = ($recovery_end - $recovery_start) * 1000;
                error_log("convert_md.php: [RECOVERY-SUCCESS] XeLaTeX recovery successful in {$recovery_exec_duration}ms (total recovery: {$total_recovery_duration}ms)");
                $return_var = 0; // Consider the operation successful
                $exec_output = array_merge($exec_output, ["[RECOVERY: Successfully converted using XeLaTeX engine in {$recovery_exec_duration}ms]"]);
                $response['message'] = "PDF generated using XeLaTeX (recovery mode in {$total_recovery_duration}ms).";
            } else {
                $recovery_end = microtime(true);
                $total_recovery_duration = ($recovery_end - $recovery_start) * 1000;
                error_log("convert_md.php: [RECOVERY-FAILED] XeLaTeX recovery failed in {$recovery_exec_duration}ms (total recovery: {$total_recovery_duration}ms) with code: $recovery_status");
                $exec_output = array_merge($exec_output, $recovery_output);
                $exec_output[] = "[RECOVERY: Failed with XeLaTeX engine as well - duration: {$total_recovery_duration}ms]";
                $response['message'] = "PDF conversion failed with both pdfLaTeX and XeLaTeX engines (recovery attempted for {$total_recovery_duration}ms).";
            }
        }
    }
    // Check if the command was successful
    if ($return_var === 0) {
        $response['success'] = true;

        // Handle temporary file output mapping
        if ($needsTemporaryFile) {
            // R generated output based on temporary filename, need to move to original filename
            $tempOutputFileName = pathinfo($temporaryFile, PATHINFO_FILENAME) . '.' . $outputFileExtension;
            $tempOutputPath = dirname($temporaryFile) . '/' . $tempOutputFileName;

            // Desired output filename based on original file (strip Customized_ prefix if present)
            $originalBasename = pathinfo($originalInputPath, PATHINFO_FILENAME);
            if (strpos($originalBasename, 'Customized_') === 0) {
                $originalBasename = substr($originalBasename, strlen('Customized_'));
            }
            $actualOutputFileName = $originalBasename . '.' . $outputFileExtension;
            $actualOutputPath = dirname($originalInputPath) . '/' . $actualOutputFileName;

            if (file_exists($tempOutputPath)) {
                // Check if the source and destination are the same (avoid unnecessary rename)
                if (realpath($tempOutputPath) === realpath($actualOutputPath)) {
                    error_log("convert_md.php: Output file already has correct name, skipping rename: '$actualOutputPath'");
                } elseif (rename($tempOutputPath, $actualOutputPath)) {
                    error_log("convert_md.php: Moved temporary output '$tempOutputPath' to '$actualOutputPath'");

                    // Also rename the companion _files directory if it exists (applies to author mode too)
                    $tempOutputBasename = pathinfo($tempOutputPath, PATHINFO_FILENAME);
                    $actualOutputBasename = pathinfo($actualOutputPath, PATHINFO_FILENAME);
                    $tempFilesDir = dirname($tempOutputPath) . '/' . $tempOutputBasename . '_files';
                    $actualFilesDir = dirname($actualOutputPath) . '/' . $actualOutputBasename . '_files';

                    if (is_dir($tempFilesDir)) {
                        // Check if the source and destination directories are the same
                        if (realpath($tempFilesDir) === realpath($actualFilesDir)) {
                            error_log("convert_md.php: Companion directory already has correct name, skipping rename: '$actualFilesDir'");
                        } elseif (!is_dir($actualFilesDir)) {
                            if (rename($tempFilesDir, $actualFilesDir)) {
                                error_log("convert_md.php: Moved companion directory '$tempFilesDir' to '$actualFilesDir'");
                            } else {
                                error_log("convert_md.php: Failed to move companion directory from '$tempFilesDir' to '$actualFilesDir'");
                            }
                        } else {
                            error_log("convert_md.php: Target companion directory already exists, skipping rename: '$actualFilesDir'");
                        }
                    }
                } else {
                    error_log("convert_md.php: Failed to move temporary output from '$tempOutputPath' to '$actualOutputPath'");
                }
            } else {
                error_log("convert_md.php: Expected temporary output file not found: $tempOutputPath");
            }
        } else {
            // Normal case - construct the expected output file name (what RMarkdown actually creates)
            $actualOutputFileName = pathinfo($markdown_path_file, PATHINFO_FILENAME) . '.' . $outputFileExtension;
            $actualOutputPath = dirname($markdown_path_file) . '/' . $actualOutputFileName;
        }

        if ($engine === 'rmarkdown') {
            $response['message'] = 'RMarkdown file converted successfully.';

            // RMarkdown converts spaces to hyphens in output filenames
            // Check if the file was created with hyphens instead of spaces
            $baseNameWithSpaces = pathinfo($markdown_path_file, PATHINFO_FILENAME);
            $baseNameWithHyphens = str_replace(' ', '-', $baseNameWithSpaces);

            // If this is an HTML document, add CSS link
            if ($format == "html_document" || $outputFileExtension == "html") {
                // Full path to the actual output file
                $htmlFilePath = dirname($markdown_path_file) . '/' . $actualOutputFileName;
                // Path to the CSS file using config variable
                global $path_css_folder_abs;
                $cssFilePath = $path_css_folder_abs . "mdstyles.css";


                error_log("convert_md.php: Adding CSS to HTML file: " . $htmlFilePath);
                error_log("convert_md.php: CSS file path: " . $cssFilePath);

                if (file_exists($htmlFilePath) && file_exists($cssFilePath)) {
                    // Read the HTML content
                    $htmlContent = file_get_contents($htmlFilePath);
                    // Read the CSS content
                    $cssContent = file_get_contents($cssFilePath);

                    if ($htmlContent !== false && $cssContent !== false) {
                        error_log("convert_md.php: Successfully read HTML and CSS files");

                        // Extract accent palette from YAML (best-effort, non-fatal)
                        $palette = [
                            'accent-darkest' => null,
                            'accent-darker' => null,
                            'accent-dark' => null,
                            'accent-medium' => null,
                            'accent' => null,
                            'accent-light' => null,
                            'accent-lighter' => null,
                            'accent-lightest' => null
                        ];

                        // Collect possible palette sources: markdown front matter + companion *_YAML.txt
                        $paletteSections = [];
                        if (preg_match('/^---\s*\r?\n(.*?)\r?\n---/s', $markdownContent, $mYaml)) {
                            $paletteSections[] = $mYaml[1];
                        }

                        $yamlCandidates = glob(dirname($markdown_path_file) . '/*_YAML.txt');
                        if ($yamlCandidates) {
                            foreach ($yamlCandidates as $yc) {
                                $content = file_get_contents($yc);
                                if ($content !== false) {
                                    $paletteSections[] = $content;
                                }
                            }
                        }

                        foreach ($paletteSections as $section) {
                            foreach ($palette as $k => $_) {
                                if (empty($palette[$k]) && preg_match('/^\s*' . preg_quote($k, '/') . '\s*:\s*["\']?([#A-Fa-f0-9]{3,9})["\']?/m', $section, $mVal)) {
                                    $palette[$k] = $mVal[1];
                                }
                            }
                            if (empty($palette['accent']) && preg_match('/^\s*accent_color\s*:\s*["\']?([#A-Fa-f0-9]{3,9})["\']?/m', $section, $mAccent)) {
                                $palette['accent'] = $mAccent[1];
                            }
                        }

                        // Fallback to defaults if missing
                        $paletteDefaults = [
                            'accent-darkest' => '#1e3a5f',
                            'accent-darker' => '#25527f',
                            'accent-dark' => '#2a5f93',
                            'accent-medium' => '#3069A6',
                            'accent' => '#3069A6',
                            'accent-light' => '#5a8dc2',
                            'accent-lighter' => '#8bb2d8',
                            'accent-lightest' => '#e8f2ff'
                        ];
                        foreach ($paletteDefaults as $k => $v) {
                            if (empty($palette[$k])) {
                                $palette[$k] = $v;
                            }
                        }

                        $cssVars = ":root {\n" .
                            "  --accent-darkest: {$palette['accent-darkest']};\n" .
                            "  --accent-darker: {$palette['accent-darker']};\n" .
                            "  --accent-dark: {$palette['accent-dark']};\n" .
                            "  --accent-medium: {$palette['accent-medium']};\n" .
                            "  --accent: {$palette['accent']};\n" .
                            "  --accent-light: {$palette['accent-light']};\n" .
                            "  --accent-lighter: {$palette['accent-lighter']};\n" .
                            "  --accent-lightest: {$palette['accent-lightest']};\n" .
                            "}\n";

                        // Create the return button HTML
                        $returnButtonHTML = '';
                        if ($isProof) {
                            // Create the return button HTML
                            $returnButtonHTML = '<div style="position: sticky; top: 10px; text-align: left; z-index: 1000; padding: 10px;">
                            <button onclick="window.close();" style="display: inline-block; text-decoration: none; background-color:#C7DFFC; color: #666; border: 1px solid #999;
                                padding: 5px 8px; border-radius: 5px; font-size: 0.9em; font-weight: normal; box-shadow: 0 2px 5px rgba(0,0,0,0.2); border: none; cursor: pointer;">
                                <span style="display: inline-block; margin-right: 5px;"></span>Close Preview
                            </button>
                            </div>';
                        }

                        // Create an inline style tag with the CSS content
                        $enhancedTocCss = "
/* Enhanced TOC Styling for floating TOC */
#TOC {
    font-size: 1.0em !important;
}

#TOC ul {
    font-size: 1.0em !important;
}

#TOC li {
    font-size: 1.0em !important;
}

#TOC a {
    font-size: 1.0em !important;
}

/* Enhanced hover effects */
#TOC a:hover {
    background-color: #f0f0f0 !important;
    border-radius: 3px !important;
}
";
                        $styleTag = "<style>\n" . $cssVars . $cssContent . "\n" . $enhancedTocCss . "\n</style>";

                        // Find where to insert content - only add return button if it exists
                        if ($returnButtonHTML && strpos($htmlContent, '<body') !== false) {
                            // Insert return button after opening body tag
                            $htmlContent = preg_replace('/(<body[^>]*>)/', '$1' . $returnButtonHTML, $htmlContent);
                        }
                        usleep($publish_config['timeout_config']['file_stability_delay_post'] ?? 500000); // File settling delay

                        // Insert CSS into the head
                        if (strpos($htmlContent, '</head>') !== false) {
                            $htmlContent = str_replace('</head>', $styleTag . '</head>', $htmlContent);

                            // Add floating TOC initialization if toc_float is enabled OR if this is Proof mode
                            if (($format === 'html_document' && $yamlFrontMatter &&
                                    isset($yamlFrontMatter['output']['html_document']['toc_float'])) ||
                                $isProof
                            ) {

                                error_log("convert_md.php: Starting floating TOC injection" . ($isProof ? " (Proof mode)" : ""));

                                $tocFloatScript = "
<script>
$(document).ready(function() {
    if ($('#TOC').length > 0) {
        // Style the existing TOC as a floating element
        $('#TOC').css({
            'position': 'fixed',
            'top': '10px',
            'left': '10px',
            'width': '250px',
            'max-height': '95vh',
            'overflow-y': 'auto',
            'background': 'white',
            'border': '1px solid #ddd',
            'border-radius': '5px',
            'padding': '10px',
            'z-index': '1000',
            'box-shadow': '0 2px 10px rgba(0,0,0,0.1)',
            'font-size': '1.0em'
        });
        
        // Style the TOC lists and links
        $('#TOC ul').css({
            'list-style': 'none',
            'margin': '0',
            'padding': '0',
            'font-size': '1.0em'
        });
        
        $('#TOC li').css({
            'margin': '2px 0',
            'line-height': '1.3',
            'font-size': '1.0em'
        });
        
        $('#TOC a').css({
            'display': 'block',
            'padding': '3px 5px',
            'text-decoration': 'none',
            'color': '#333',
            'border-radius': '3px',
            'transition': 'background-color 0.2s ease',
            'font-size': '1.0em'
        });
        
        $('#TOC a:hover').css({
            'background-color': '#f0f0f0'
        });
        
        // Add hierarchical indentation (15px per level) and bold h1 entries
        $('#TOC').find('li').each(function(index) {
            var \$this = \$(this);
            var level = \$this.parents('ul').length - 1;
            var leftPadding = Math.max(0, level * 15);
            \$this.find('> a').css('padding-left', leftPadding + 'px');
            
            // Make h1 level entries bold
            if (level === 0) {
                \$this.find('> a').css('font-weight', 'bold');
            }
        });
        
        // Add margin to body content to make room for the floating TOC
        \$('body').css({
            'margin-left': '280px',
            'padding-left': '20px'
        });
    }
});
</script>";

                                // Insert the floating TOC script before </body>
                                if (strpos($htmlContent, '</body>') !== false) {
                                    $htmlContent = str_replace('</body>', $tocFloatScript . '</body>', $htmlContent);
                                    error_log("convert_md.php: Floating TOC script injected successfully");
                                } else {
                                    error_log("convert_md.php: No </body> tag found for TOC injection");
                                }
                            } else {
                                error_log("convert_md.php: TOC injection skipped - toc_float not detected");
                            }

                            usleep($publish_config['timeout_config']['file_stability_delay_post'] ?? 500000); // File settling delay

                            // Write the modified content back to the file
                            if (file_put_contents($htmlFilePath, $htmlContent) !== false) {
                                error_log("convert_md.php: Successfully embedded CSS and Return button in HTML file");

                                // Verify the file was written correctly
                                if (file_exists($htmlFilePath)) {
                                    $fileSize = filesize($htmlFilePath);
                                    error_log("convert_md.php: HTML file verified - size: $fileSize bytes");
                                } else {
                                    error_log("convert_md.php: HTML file verification failed - file does not exist");
                                }
                            } else {
                                error_log("convert_md.php: Failed to write modified HTML file");
                            }

                            // Read the file again to verify both elements were successfully inserted
                            $verificationContent = file_get_contents($htmlFilePath);

                            // Verify CSS was inserted
                            $cssVerified = strpos($verificationContent, '<style>') !== false;
                            if ($cssVerified) {
                                error_log("convert_md.php: CSS VERIFIED in file after writing");
                            } else {
                                error_log("convert_md.php: CRITICAL - CSS NOT FOUND in file after writing!");
                                // Force a second attempt for CSS
                                $verificationContent = str_replace('<body', $styleTag . '<body', $verificationContent);
                                file_put_contents($htmlFilePath, $verificationContent);
                            }
                        } else {
                            error_log("convert_md.php: No </head> tag found in HTML file");
                        }
                    } else {
                        error_log("convert_md.php: Failed to read HTML or CSS file");
                    }
                } else {
                    error_log("convert_md.php: HTML file or CSS file not found");
                    error_log("convert_md.php: HTML exists: " . (file_exists($htmlFilePath) ? "Yes" : "No"));
                    error_log("convert_md.php: CSS exists: " . (file_exists($cssFilePath) ? "Yes" : "No"));
                }
            }

            if ($baseNameWithSpaces !== $baseNameWithHyphens) {
                // There were spaces that got converted to hyphens
                $hyphenatedOutputFileName = $baseNameWithHyphens . '.' . $outputFileExtension;
                $hyphenatedOutputPath = dirname($markdown_path_file) . '/' . $hyphenatedOutputFileName;
                $desiredOutputPath = dirname($markdown_path_file) . '/' . $baseNameWithSpaces . '.' . $outputFileExtension;

                error_log("convert_md.php: Checking for hyphenated file: " . $hyphenatedOutputPath);

                if (file_exists($hyphenatedOutputPath)) {
                    // Rename the file to restore spaces
                    if (rename($hyphenatedOutputPath, $desiredOutputPath)) {
                        error_log("convert_md.php: Successfully renamed " . $hyphenatedOutputFileName . " to " . basename($desiredOutputPath));
                        $actualOutputFileName = $baseNameWithSpaces . '.' . $outputFileExtension;
                        $response['message'] .= ' Output filename restored to preserve spaces.';
                    } else {
                        error_log("convert_md.php: Failed to rename " . $hyphenatedOutputPath . " to " . $desiredOutputPath);
                        $actualOutputFileName = $hyphenatedOutputFileName; // Keep the hyphenated version
                        $response['message'] .= ' Note: Output filename contains hyphens instead of spaces.';
                    }
                }
            }

            // Sanitize DOCX XML to escape bare ampersands that can corrupt Word docs
            if ($outputFileExtension === 'docx') {
                $docxPath = isset($actualOutputPath) ? $actualOutputPath : (dirname($markdown_path_file) . '/' . $actualOutputFileName);
                if (file_exists($docxPath)) {
                    $zip = new ZipArchive();
                    if ($zip->open($docxPath) === true) {
                        $xmlParts = ['word/document.xml', 'word/footnotes.xml', 'word/endnotes.xml', 'word/comments.xml'];
                        foreach ($xmlParts as $part) {
                            $xml = $zip->getFromName($part);
                            if ($xml !== false) {
                                $sanitized = preg_replace('/&(?![a-zA-Z0-9#]+;)/', '&amp;', $xml);
                                if ($sanitized !== $xml) {
                                    $zip->addFromString($part, $sanitized);
                                }
                            }
                        }
                        $zip->close();
                    }
                }
            }
            //} else {
            $response['message'] = 'Pandoc conversion completed successfully.';
        }

        $response['output_file'] = dirname($markdownFileRelativePath) . '/' . $actualOutputFileName;
    } else {
        if ($engine === 'rmarkdown') {
            $response['message'] = 'Error during RMarkdown conversion. Return code: ' . $return_var;
        } else {
            $response['message'] = 'Error during Pandoc conversion. Return code: ' . $return_var;
        }
    }

    // Clean up temporary file if one was created
    if ($needsTemporaryFile && $temporaryFile && file_exists($temporaryFile)) {
        if (unlink($temporaryFile)) {
            error_log("convert_md.php: Cleaned up temporary file: $temporaryFile");
        } else {
            error_log("convert_md.php: WARNING - Failed to clean up temporary file: $temporaryFile");
        }
    }

    // Final timing summary
    $conversion_end_time = microtime(true);
    $total_conversion_duration = ($conversion_end_time - $conversion_start_time) * 1000;

    error_log("convert_md.php: [COMPLETION] Total conversion duration: {$total_conversion_duration}ms");
    error_log("convert_md.php: [RESPONSE] Preparing JSON response - success: " . ($response['success'] ? 'true' : 'false') . ", message: " . substr($response['message'], 0, 100));

    // Add timing to response for frontend analysis
    $response['timing'] = [
        'total_duration_ms' => round($total_conversion_duration, 2),
        'start_time' => date('Y-m-d H:i:s.u', $conversion_start_time),
        'end_time' => date('Y-m-d H:i:s.u', $conversion_end_time)
    ];

    // Final cleanup before response
    if (isset($lockFile) && file_exists($lockFile)) {
        unlink($lockFile);
        global $globalLockFile;
        $globalLockFile = null; // Clear global to prevent double cleanup
        error_log("convert_md.php: Final lock cleanup completed");
    }

    header('Content-Type: application/json');   // Set the content type to JSON
    ob_clean(); // Clear any previous output
    echo json_encode($response);
    error_log("convert_md.php: [COMPLETE] JSON response sent successfully - total operation: {$total_conversion_duration}ms");

    // Final stability delay before exit
    usleep($publish_config['timeout_config']['file_stability_delay_post'] ?? 500000);
    exit();
}
