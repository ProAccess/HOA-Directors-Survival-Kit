<?php
session_start(); // Start session to access Author mode information
error_reporting(E_ERROR | E_PARSE); // Suppress notices/warnings that could corrupt JSON
ini_set('display_errors', 0);
include_once("../config.php"); // Include globals
require_once __DIR__ . "/conversion_errors.php"; // Plain-language explanations for failed conversions
require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/publications_manifest.php';
require_once __DIR__ . '/cover_pdf_svg.php';
require_once __DIR__ . '/../src/LegalPackageResolver.php';
require_once __DIR__ . '/../src/LegalZoneProcessor.php';

use HOAKit\LegalPackageResolver;
use HOAKit\LegalZoneProcessor;
use HOAKit\CoverPages;
use HOAKit\CoverTextPatches;

// R/pandoc renders can run for minutes; holding the session lock would block every
// other request for this user. $_SESSION stays readable after this call.
session_write_close();

// Lightweight logging helpers honoring config flags
function log_debug_msg($msg)
{
    global $debug;
    if (!empty($debug)) {
        error_log("convert_md.php: [DEBUG] " . $msg);
    }
}

function log_verbose_msg($msg)
{
    global $verbose;
    if (!empty($verbose)) {
        error_log("convert_md.php: [INFO] " . $msg);
    }
}

// Cover-specific logging (always on to aid diagnostics)
function cover_log($msg)
{
    error_log("convert_md.php: [COVER] " . $msg);
}

function add_debug_output(array &$response, $msg)
{
    global $debug;
    if (!empty($debug)) {
        $response['debug_output'][] = $msg;
    }
}

function acquire_conversion_lock(string $storageRoot, string $inputPath)
{
    $directory = \HOAKit\PublicationPreparationCache::directoryForStorageRoot($storageRoot) . '/conversion-locks';
    if ((!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory))
        || is_link($directory)) {
        throw new RuntimeException('Cannot create the publication conversion lock directory.');
    }
    $path = $directory . '/' . hash('sha256', $inputPath) . '.lock';
    if (is_link($path)) throw new RuntimeException('Invalid publication conversion lock.');
    $handle = fopen($path, 'c');
    if ($handle === false) throw new RuntimeException('Cannot open the publication conversion lock.');
    if (!flock($handle, LOCK_EX | LOCK_NB)) {
        fclose($handle);
        throw new RuntimeException('Document conversion is already in progress. Please try again in a moment.');
    }
    return $handle;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $assn_ID = $_POST['assn_ID'] ?? null;
    $markdownFileRelativePath = $_POST['markdownFile'] ?? null;
    $outputFormatKey = $_POST['format'] ?? null; // e.g., "html5", "pdf", "docx"
    $isProof = isset($_POST['isProof']) && $_POST['isProof'] === 'true'; // Add this line
    $isAuthorMode = hoaIsAuthorMode();
    // Legal optimization flag: default true for normal users; authors can disable via UI checkbox for faster Test Publish
    $legalOptimization = !isset($_POST['legal_optimization']) || $_POST['legal_optimization'] !== 'false';
    $pubRelativePath = pathinfo($markdownFileRelativePath, PATHINFO_DIRNAME) . "/"; // Relative path to the publication

    // Propagate debug/verbose flags to child processes (R Markdown + Lua filters)
    putenv('DEBUG=' . (!empty($debug) ? '1' : '0'));
    putenv('VERBOSE=' . (!empty($verbose) ? '1' : '0'));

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
    // Both branches use this request's validated workspace, not another window's mode.
    if ($isAuthorMode) {
        $author_id = $_SESSION['author_id'] ?? $assn_ID;
        $baseUserFilesPath = getAuthorfilesTemplatesPath($author_id);
    } else {
        $baseUserFilesPath = $path_userfiles . $assn_ID . '/' . $documents_area_segment;
    }
    $markdown_path_file = $baseUserFilesPath . $markdownFileRelativePath;
    require_once __DIR__ . '/publication_retirement.php';
    guardCatalogWritePaths([$markdown_path_file], $path_authorfiles, $isAuthorMode ? (int)($_SESSION['author_id'] ?? $_SESSION['uid'] ?? 0) : 0);

    if (!file_exists($markdown_path_file)) {
        log_verbose_msg("File not found at constructed path: " . $markdown_path_file);
        $response['message'] = "Input file not found: $markdownFileRelativePath (full path: $markdown_path_file)";
        if (ob_get_length()) {
            ob_clean();
        }
        header('Content-Type: application/json');
        echo json_encode($response);
        exit;
    }

    try {
        $canonicalInput = realpath($markdown_path_file);
        if ($canonicalInput === false) throw new RuntimeException('Cannot resolve the publication conversion input.');
        $conversionLock = acquire_conversion_lock($baseUserFilesPath, $canonicalInput);
        register_shutdown_function(static function () use ($conversionLock): void {
            fclose($conversionLock);
        });
    } catch (RuntimeException $error) {
        $response['message'] = $error->getMessage();
        error_log('convert_md.php: ' . $response['message']);
        echo json_encode($response);
        exit;
    }

    // Parse YAML front matter to determine if we need special handling
    $yamlFrontMatter = null;
    $markdownContent = file_get_contents($markdown_path_file);
    // Allow CRLF or LF in front matter delimiters so toc_float is detected reliably
    if (preg_match('/^---\s*\r?\n([\s\S]*?)\r?\n---/s', $markdownContent, $matches)) {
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
                log_verbose_msg("toc_float detected in YAML");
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
        log_verbose_msg("Proof mode - forcing toc_float");
    }

    // --- Legal Zone Processing (Class C AI zones) ---
    // Run after YAML parsing so the markdown is fully resolved before AI zone tailoring.
    // Skipped when legal_optimization is disabled (author fast-test path).
    if ($legalOptimization && LegalZoneProcessor::hasZones($markdownContent)) {
        try {
            $authorIdForZones = $isAuthorMode ? ($_SESSION['author_id'] ?? OUR_AUTHOR_ID) : OUR_AUTHOR_ID;
            $authorLegalPath = rtrim(getAuthorfilesLegalPackagesPath($authorIdForZones), '/');
            $systemLegalPath = $path_gendocs_abs . '/legal_packages';
            $dependencies = [
                'author_legal' => ['path' => $authorLegalPath, 'kind' => 'inputs'],
                'system_legal' => ['path' => $systemLegalPath, 'kind' => 'inputs'],
                'processor' => ['path' => __DIR__ . '/../src/LegalZoneProcessor.php', 'kind' => 'code'],
                'resolver' => ['path' => __DIR__ . '/../src/LegalPackageResolver.php', 'kind' => 'code'],
                'cache' => ['path' => __DIR__ . '/../src/PublicationPreparationCache.php', 'kind' => 'code'],
                'converter' => ['path' => __FILE__, 'kind' => 'code'],
                'configuration' => ['path' => __DIR__ . '/../config.php', 'kind' => 'code'],
            ];
            $legalContext = \HOAKit\PublicationPreparationCache::fingerprint($dependencies, []);
            $zoneResolver = new LegalPackageResolver(
                $authorLegalPath,
                $systemLegalPath
            );
            // Derive jurisdiction from profile state_abbr stored in session or request context.
            // Falls back to 'us/default' if not available — correct for most US associations.
            $stateAbbr = $_POST['state_abbr'] ?? ($isAuthorMode ? '' : ($_SESSION['state_abbr'] ?? ''));
            $jKey      = LegalPackageResolver::jurisdictionKey($stateAbbr);

            $zoneProcessor = new LegalZoneProcessor(
                $systemLegalPath . '/cache',
                $zoneResolver,
                $legalContext
            );
            $cache = new \HOAKit\PublicationPreparationCache(
                \HOAKit\PublicationPreparationCache::directoryForStorageRoot($baseUserFilesPath)
            );
            $inputName = preg_replace('/^temp_hoakit_[a-f0-9]{32}_/i', '', basename($markdown_path_file));
            $slot = 'optimized:' . dirname($markdownFileRelativePath) . '/' . $inputName;
            $zoneResult = $zoneProcessor->prepareWithCache(
                $markdownContent, $jKey, $cache, $slot, $dependencies,
                ($_POST['forceRebuild'] ?? 'false') === 'true'
            );
            $markdownContent = $zoneResult['content'];

            if ($zoneResult['cacheHit']) {
                $response['debug_output'][] = 'Reused the optimized publication master.';
            } elseif (!empty($zoneResult['report'])) {
                $response['debug_output'][] = 'Legal zone processing: ' . count($zoneResult['report']) . ' zone(s) processed.';
                if (!empty($debug)) {
                    foreach ($zoneResult['report'] as $zr) {
                        $response['debug_output'][] = "  Zone '{$zr['topic']}' ({$zr['jurisdiction']}): source={$zr['source']}";
                    }
                }
            }

            // Write processed content back to the markdown file so R/pandoc uses the final content.
            if (file_put_contents($markdown_path_file, $markdownContent) !== strlen($markdownContent)) {
                throw new RuntimeException('Cannot write the optimized publication working file.');
            }
            log_verbose_msg('Legal zone processing complete, updated: ' . $markdown_path_file);
        } catch (Throwable $e) {
            error_log('convert_md.php: Legal zone processing error: ' . $e->getMessage());
            $response['message'] = 'Legal optimization failed: ' . $e->getMessage();
            echo json_encode($response);
            exit;
        }
    }

    // --- Resource Management & Environment Setup ---
    $rExecutablePath = R_BIN;
    $pandocDirectory = PANDOC_DIR;

    if ($outputFileExtension === 'pdf') {
        $imageStage = tempnam(sys_get_temp_dir(), 'hoakit_pdf_images_');
        if ($imageStage === false || !unlink($imageStage) || !mkdir($imageStage, 0700)) {
            throw new RuntimeException('Could not create temporary storage for PDF images.');
        }
        $previousImageStage = getenv('HOAKIT_PDF_IMAGE_DIR');
        $previousRsvgBin = getenv('HOAKIT_RSVG_BIN');
        putenv('HOAKIT_PDF_IMAGE_DIR=' . $imageStage);
        putenv('HOAKIT_RSVG_BIN=' . RSVG_BIN);
        register_shutdown_function(static function () use ($imageStage, $previousImageStage, $previousRsvgBin): void {
            foreach (glob($imageStage . '/*') ?: [] as $image) {
                if (!unlink($image)) error_log('Cannot remove temporary PDF image: ' . $image);
            }
            if (!rmdir($imageStage)) error_log('Cannot remove temporary PDF image directory: ' . $imageStage);
            $previousImageStage === false ? putenv('HOAKIT_PDF_IMAGE_DIR') : putenv('HOAKIT_PDF_IMAGE_DIR=' . $previousImageStage);
            $previousRsvgBin === false ? putenv('HOAKIT_RSVG_BIN') : putenv('HOAKIT_RSVG_BIN=' . $previousRsvgBin);
        });
    }

    // Ensure clean environment variable state
    if (is_dir($pandocDirectory)) {
        putenv("RSTUDIO_PANDOC=" . $pandocDirectory);
        $response['debug_RSTUDIO_PANDOC_SET'] = getenv('RSTUDIO_PANDOC');
    } else {
        error_log("convert_md.php: Specified pandoc directory for RSTUDIO_PANDOC ('" . $pandocDirectory . "') not found.");
    }

    // Handle filenames with special characters that R can't process
    $needsTemporaryFile = false;
    $temporaryFile = null;
    $originalInputPath = $markdown_path_file;
    $docxCoverPrependedInSource = false;
    $docxUseZipCoverPrependOnly = true;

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


    // Resolve cover assets (for HTML: svg preferred, then png/jpg)
    $coverMeta = [
        'enabled' => null,
        'output_pdf' => null,
        'output_png' => null,
        'output_jpg' => null,
        'output_jpeg' => null,
        'output_path' => null,
        'output_svg' => null,
        'template' => null
    ];

    $extractCover = function ($section) use (&$coverMeta) {
        if ($coverMeta['enabled'] === null && preg_match('/^\s*cover_enabled\s*:\s*(true|false)\s*$/mi', $section, $m)) {
            $coverMeta['enabled'] = (strtolower($m[1]) === 'true');
        }
        if (preg_match('/^\s*cover\s*:\s*\n((?:\s{2,}.+\n?)+)/m', $section, $block)) {
            $body = $block[1];
            foreach (
                [
                    'output_pdf' => 'output_pdf',
                    'output_png' => 'output_png',
                    'output_jpg' => 'output_jpg',
                    'output_jpeg' => 'output_jpeg',
                    'output_path' => 'output_path',
                    'output_svg' => 'output_svg',
                    'template' => 'template'
                ] as $key => $yamlKey
            ) {
                if (empty($coverMeta[$key]) && preg_match('/^\s*' . preg_quote($yamlKey, '/') . '\s*:\s*(.+)$/mi', $body, $mVal)) {
                    $coverMeta[$key] = trim($mVal[1], " \"'\t\r\n");
                }
            }
        }
    };

    // Build paletteSections first (front matter + companion yaml) to use for both palette and cover extraction
    $paletteSections = [];
    if (preg_match('/^---\s*\r?\n(.*?)\r?\n---/s', $markdownContent, $mYaml)) {
        $paletteSections[] = $mYaml[1];
    }
    $yamlCandidates = array_merge(
        glob(dirname($markdown_path_file) . '/*_YAML.yaml'),
        glob(dirname($markdown_path_file) . '/*_YAML.txt')
    );
    if ($yamlCandidates) {
        foreach ($yamlCandidates as $yc) {
            $content = file_get_contents($yc);
            if ($content !== false) {
                $paletteSections[] = $content;
            }
        }
    }

    foreach ($paletteSections as $section) {
        $extractCover($section);
    }

    $coverBack = null;
    try {
        $coverBack = CoverPages::readBack($paletteSections);
        if ($coverBack && !in_array($outputFileExtension, ['pdf', 'html'], true)) {
            throw new RuntimeException('Cover backs support PDF and HTML publishing only. Choose PDF or HTML, or uncheck Include cover back and save Publication Properties to publish another format.');
        }
    } catch (RuntimeException $error) {
        $response['message'] = $error->getMessage();
        cover_log($response['message']);
        echo json_encode($response);
        exit;
    }

    // Helper: resolve cover path/URL to local file (if exists)
    function resolve_cover_path_for_html($val, $docDir)
    {
        return resolve_cover_path($val, $docDir);
    }

    // Resolve a cover path for PDF merge; accepts relative paths, app-rooted paths, or full URLs
    function resolve_cover_path($val, $docDir)
    {
        if (empty($val)) return null;
        $candidate = $val;
        if (preg_match('/[?&]path=([^&]+)/', $candidate, $m)) {
            $candidate = urldecode($m[1]);
        }
        if (preg_match('#https?://[^/]+(/.+)$#', $candidate, $m)) {
            $candidate = $m[1];
        }
        $candidate = ltrim($candidate, '/');
        $appRoot = defined('APP_ROOT') ? rtrim(APP_ROOT, '/') : null;
        $variants = [$candidate];
        $decoded = $candidate;
        for ($i = 0; $i < 3; $i++) {
            $next = urldecode($decoded);
            if ($next === $decoded) break;
            $decoded = $next;
            $variants[] = $decoded;
        }
        if (preg_match('#^(cover|images-md)/#i', $decoded, $relativeAsset)) {
            $localRoot = realpath($docDir . '/' . $relativeAsset[1]);
            $local = $localRoot ? realpath($docDir . '/' . $decoded) : false;
            return $local && str_starts_with($local, $localRoot . DIRECTORY_SEPARATOR) && is_file($local) ? $local : null;
        }
        // A catalog cover URL describes the author's saved output. Once copied into
        // a user's document, only that document's own cover may be used.
        if (preg_match('#(?:^|/)docs_factory/(?:authorfiles|userfiles)/[^/]+/(?:(?:templates|documents)/[^/]+/cover|cover_templates)/(.+)$#i', $decoded, $cover)) {
            $localRoot = realpath($docDir . '/cover');
            $local = $localRoot ? realpath($localRoot . '/' . $cover[1]) : false;
            if ($local && str_starts_with($local, $localRoot . DIRECTORY_SEPARATOR) && is_file($local)) {
                return $local;
            }
            if (preg_match('#(?:^|/)docs_factory/userfiles/[^/]+/documents/#', str_replace('\\', '/', $docDir))) {
                return null;
            }
        }
        if (preg_match('#(?:^|/)docs_factory/(?:authorfiles|userfiles)/[^/]+/(?:templates|documents)/[^/]+/images-md/(.+)$#i', $decoded, $image)) {
            $localRoot = realpath($docDir . '/images-md');
            $local = $localRoot ? realpath($localRoot . '/' . $image[1]) : false;
            if ($local && str_starts_with($local, $localRoot . DIRECTORY_SEPARATOR) && is_file($local)) {
                return $local;
            }
            if (preg_match('#(?:^|/)docs_factory/userfiles/[^/]+/documents/#', str_replace('\\', '/', $docDir))) {
                return null;
            }
        }
        $paths = [];
        foreach ($variants as $cand) {
            if ($appRoot) $paths[] = $appRoot . '/' . $cand;
            $paths[] = $docDir . '/' . $cand;
            $paths[] = '/' . $cand;
        }
        foreach ($paths as $p) {
            if ($p && file_exists($p)) {
                return realpath($p) ?: $p;
            }
        }
        return null;
    }

    // Make the vector cover self-contained for offline PDF conversion and Word.
    function prepare_cover_svg($svgPath, $docDir, $preferredPhotoPath = null, $sourceXml = null)
    {
        if (!$svgPath || !file_exists($svgPath)) return null;
        $svgXml = $sourceXml ?? @file_get_contents($svgPath);
        if ($svgXml === false || $svgXml === '') return null;
        $inlinedCount = 0;
        $missedCount = 0;

        $prevUse = libxml_use_internal_errors(true);
        $doc = new DOMDocument();
        if (@$doc->loadXML($svgXml)) {
            $xp = new DOMXPath($doc);
            $xp->registerNamespace('svg', 'http://www.w3.org/2000/svg');
            $images = $xp->query('//svg:image');
            $preferredPhotoLocal = null;
            if (!empty($preferredPhotoPath)) {
                $preferredPhotoLocal = resolve_cover_path($preferredPhotoPath, $docDir);
                $decodedPhotoPath = $preferredPhotoPath;
                for ($i = 0; $i < 3; $i++) {
                    $next = urldecode($decodedPhotoPath);
                    if ($next === $decodedPhotoPath) break;
                    $decodedPhotoPath = $next;
                }
                $localPhotoRequired = preg_match('#(?:^|/)docs_factory/userfiles/[^/]+/documents/#', str_replace('\\', '/', $docDir))
                    && preg_match('#(?:^|/)docs_factory/(?:authorfiles|userfiles)/[^/]+/(?:templates|documents)/[^/]+/images-md/#i', $decodedPhotoPath);
                if (!$localPhotoRequired && (!$preferredPhotoLocal || !is_file($preferredPhotoLocal)) && defined('APP_ROOT')) {
                    $appRoot = rtrim(APP_ROOT, '/');
                    $candidatePreferred = $appRoot . '/docs_factory/' . ltrim($preferredPhotoPath, '/');
                    if (is_file($candidatePreferred)) {
                        $preferredPhotoLocal = $candidatePreferred;
                    }
                }
            }
            if ($images && $images->length) {
                foreach ($images as $img) {
                    $href = (string)$img->getAttribute('href');
                    if ($href === '') $href = (string)$img->getAttribute('xlink:href');
                    if ($href === '' || stripos($href, 'data:image') === 0) continue;

                    $href = html_entity_decode(trim($href), ENT_QUOTES | ENT_XML1);
                    // Recover malformed doubled URLs such as
                    // https://host/https://host/docs_factory/...
                    while (preg_match('#^https?://[^/]+/(https?://.+)$#i', $href, $mDup)) {
                        $href = $mDup[1];
                    }

                    $imgId = strtolower((string)$img->getAttribute('id'));
                    $isBgPhotoNode = in_array($imgId, ['photo-1', 'photo_1', 'photo_x5f_1', 'photo'], true);

                    $local = null;
                    // Explicit metadata wins for the main background photo.
                    if ($isBgPhotoNode && $preferredPhotoLocal && is_file($preferredPhotoLocal)) {
                        $local = $preferredPhotoLocal;
                    }

                    if (!$local || !is_file($local)) {
                        $local = resolve_cover_path($href, $docDir);
                    }

                    $decodedHref = $href;
                    for ($i = 0; $i < 3; $i++) {
                        $next = urldecode($decodedHref);
                        if ($next === $decodedHref) break;
                        $decodedHref = $next;
                    }
                    $localWorkspaceImageRequired = preg_match('#(?:^|/)docs_factory/userfiles/[^/]+/documents/#', str_replace('\\', '/', $docDir))
                        && preg_match('#(?:^|/)docs_factory/(?:authorfiles|userfiles)/[^/]+/(?:templates|documents)/[^/]+/images-md/#i', $decodedHref);

                    // Resolve relative hrefs from SVG location first (../images-md/...)
                    if ((!$local || !is_file($local)) && !preg_match('#^(?:https?:|/)#i', $href)) {
                        $relCandidate = realpath(dirname($svgPath) . '/' . $href);
                        if ($relCandidate && is_file($relCandidate)) {
                            $local = $relCandidate;
                        }
                    }

                    // Direct URL-path mapping fallback for docs_factory URLs.
                    if (!$localWorkspaceImageRequired && (!$local || !is_file($local)) && preg_match('#https?://[^/]+/(docs_factory/.+)$#i', $href, $mDf)) {
                        $appRoot = defined('APP_ROOT') ? rtrim(APP_ROOT, '/') : '';
                        if ($appRoot) {
                            $candidate = $appRoot . '/' . ltrim($mDf[1], '/');
                            if (is_file($candidate)) $local = $candidate;
                        }
                    }
                    if (!$localWorkspaceImageRequired && (!$local || !is_file($local)) && strpos($href, '/docs_factory/') === 0) {
                        $appRoot = defined('APP_ROOT') ? rtrim(APP_ROOT, '/') : '';
                        if ($appRoot) {
                            $candidate = $appRoot . '/' . ltrim($href, '/');
                            if (is_file($candidate)) $local = $candidate;
                        }
                    }

                    // If href is a file_functions URL with a mode-relative path (templates/... or documents/...),
                    // resolve it against the same author/user root as the SVG itself.
                    if (!$localWorkspaceImageRequired && (!$local || !is_file($local)) && preg_match('/[?&]path=([^&]+)/', $href, $mPath)) {
                        $rawPath = urldecode($mPath[1]);
                        if ($rawPath !== '') {
                            $svgPathNorm = str_replace('\\', '/', $svgPath);
                            $appRoot = defined('APP_ROOT') ? rtrim(APP_ROOT, '/') : '';

                            if (strpos($rawPath, 'templates/') === 0 && preg_match('#/docs_factory/authorfiles/([0-9]+)/templates/[^/]+/cover/#', $svgPathNorm, $mAuth)) {
                                $candidate = $appRoot . '/docs_factory/authorfiles/' . $mAuth[1] . '/' . $rawPath;
                                if (is_file($candidate)) $local = $candidate;
                            } elseif (strpos($rawPath, 'documents/') === 0 && preg_match('#/docs_factory/userfiles/([^/]+)/documents/[^/]+/cover/#', $svgPathNorm, $mUser)) {
                                $candidate = $appRoot . '/docs_factory/userfiles/' . $mUser[1] . '/' . $rawPath;
                                if (is_file($candidate)) $local = $candidate;
                            } elseif (preg_match('#^(.*/docs_factory/(?:authorfiles/[0-9]+/templates|userfiles/[^/]+/documents))/[^/]+/cover/#', $svgPathNorm, $mModeRoot)) {
                                // file_functions.php paths are relative to the SVG owner's mode root.
                                $modeRoot = realpath($mModeRoot[1]);
                                $candidate = $modeRoot ? realpath($modeRoot . '/' . ltrim($rawPath, '/')) : false;
                                if ($candidate && str_starts_with($candidate, $modeRoot . DIRECTORY_SEPARATOR) && is_file($candidate)) {
                                    $local = $candidate;
                                }
                            }
                        }
                    }

                    // Forced photo fallback: if this is the background photo node and href failed,
                    // use explicit cover photo_path/photo_local_path metadata.
                    if ((!$local || !is_file($local)) && $isBgPhotoNode && !empty($preferredPhotoPath)) {
                        $local = resolve_cover_path($preferredPhotoPath, $docDir);
                    }

                    if (!$local || !is_file($local)) {
                        $missedCount++;
                        cover_log('Vector cover: unresolved image href=' . $href . ' id=' . $imgId . ' svg=' . $svgPath);
                        continue;
                    }
                    $bin = @file_get_contents($local);
                    if ($bin === false || $bin === '') {
                        $missedCount++;
                        continue;
                    }
                    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($local);
                    $imageUri = 'data:' . $mime . ';base64,' . base64_encode($bin);
                    $img->setAttribute('href', $imageUri);
                    $img->setAttributeNS('http://www.w3.org/1999/xlink', 'xlink:href', $imageUri);
                    $inlinedCount++;
                }
                $svgXml = $doc->saveXML();
            }
        }
        cover_log('Prepare vector cover: svg=' . $svgPath . ' inlined=' . $inlinedCount . ' unresolved=' . $missedCount);
        libxml_clear_errors();
        libxml_use_internal_errors($prevUse);
        if (!$doc->documentElement || $missedCount > 0) {
            cover_log('Vector cover unavailable: invalid SVG or unresolved linked images: ' . $svgPath);
            return null;
        }
        return $svgXml;
    }

    function resolve_cover_svg($coverMeta, $docDir)
    {
        if (isset($coverMeta['_runtime_svg'])) {
            return is_file($coverMeta['_runtime_svg']) ? $coverMeta['_runtime_svg'] : null;
        }
        $candidates = [$coverMeta['output_svg'] ?? null];
        if (!empty($coverMeta['template'])) {
            $candidates[] = 'cover/' . basename($coverMeta['template']);
        }
        foreach ($candidates as $candidate) {
            $path = resolve_cover_path($candidate, $docDir);
            if ($path && strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'svg') {
                return $path;
            }
            if ($candidate && $candidate === ($coverMeta['output_svg'] ?? null)
                && preg_match('#(?:^|/)docs_factory/userfiles/[^/]+/documents/#', str_replace('\\', '/', $docDir))) {
                return null;
            }
        }
        return null;
    }

    function resolve_cover_svg_for_html($coverMeta, $docDir)
    {
        $svgPath = resolve_cover_svg($coverMeta, $docDir);
        if (!$svgPath) return null;
        $svgXml = prepare_cover_svg($svgPath, $docDir);
        if ($svgXml === null) {
            cover_log('HTML SVG cover preparation failed; trying raster assets.');
            return null;
        }
        // An SVG loaded through <img> cannot inherit fonts from the surrounding HTML.
        $doc = new DOMDocument();
        if (!$doc->loadXML($svgXml, LIBXML_NONET)) {
            throw new RuntimeException('Cannot embed cover fonts: the prepared SVG is invalid.');
        }
        $families = \HOAKit\CoverFonts::families();
        $faces = [];
        $xpath = new DOMXPath($doc);
        foreach ($xpath->query('//*[local-name()="text" or local-name()="tspan"]') as $text) {
            $properties = [];
            for ($node = $text; $node instanceof DOMElement; $node = $node->parentNode) {
                $inline = [];
                foreach (explode(';', $node->getAttribute('style')) as $declaration) {
                    $parts = explode(':', $declaration, 2);
                    if (count($parts) === 2) {
                        $inline[strtolower(trim($parts[0]))] = trim(preg_replace('/\s*!important\s*$/i', '', $parts[1]));
                    }
                }
                foreach (['font-family', 'font-weight', 'font-style'] as $property) {
                    if (isset($properties[$property])) continue;
                    $value = $inline[$property] ?? $node->getAttribute($property);
                    if ($value !== '' && !in_array(strtolower($value), ['inherit', 'unset'], true)) {
                        $properties[$property] = $value;
                    }
                }
            }
            $family = null;
            foreach (explode(',', $properties['font-family'] ?? '') as $candidate) {
                $candidate = trim($candidate, " \t\n\r\"'");
                if (in_array($candidate, $families, true)) {
                    $family = $candidate;
                    break;
                }
            }
            if ($family === null) continue;
            $weight = $properties['font-weight'] ?? '400';
            $weight = $weight === 'bold' ? 700 : ($weight === 'normal' ? 400 : (int)$weight);
            $italic = ($properties['font-style'] ?? '') === 'italic';
            $font = \HOAKit\CoverFonts::resolve($family, $weight, $italic);
            $italic = $font['italic'];
            $key = $family . ':' . $weight . ':' . ($italic ? 'italic' : 'normal');
            if (isset($faces[$key])) continue;
            $bytes = file_get_contents($font['path']);
            if ($bytes === false || $bytes === '') {
                throw new RuntimeException('Cannot read the bundled cover font ' . basename($font['path']) . '. Restore the font file and publish again.');
            }
            $faces[$key] = "@font-face{font-family:'" . $family . "';font-weight:"
                . ($font['variable'] ? '100 900' : $weight)
                . ';font-style:' . ($italic ? 'italic' : 'normal')
                . ";src:url(data:font/ttf;base64," . base64_encode($bytes) . ") format('truetype');}";
        }
        if ($faces) {
            $style = $doc->createElementNS('http://www.w3.org/2000/svg', 'style');
            $style->setAttribute('id', 'hoakit-embedded-cover-fonts');
            $style->appendChild($doc->createTextNode(implode("\n", $faces)));
            $doc->documentElement->appendChild($style);
            $svgXml = $doc->saveXML();
        }
        return 'data:image/svg+xml;base64,' . base64_encode($svgXml);
    }

    function embed_cover_svg_in_docx($zip, $relsDom, $ctDom, $coverXml, $svgXml)
    {
        $ctXpath = new DOMXPath($ctDom);
        $ctXpath->registerNamespace('ct', 'http://schemas.openxmlformats.org/package/2006/content-types');
        if (!$ctXpath->query('/ct:Types/ct:Default[translate(@Extension,"SVG","svg")="svg"]')->length) {
            $type = $ctDom->createElementNS('http://schemas.openxmlformats.org/package/2006/content-types', 'Default');
            $type->setAttribute('Extension', 'svg');
            $type->setAttribute('ContentType', 'image/svg+xml');
            $ctDom->documentElement->appendChild($type);
        }
        $usedIds = [];
        foreach ($relsDom->documentElement->childNodes as $node) {
            if ($node instanceof DOMElement) $usedIds[] = $node->getAttribute('Id');
        }
        $rid = 'rIdCoverSvg';
        while (in_array($rid, $usedIds, true)) $rid .= '_';
        $rel = $relsDom->createElementNS('http://schemas.openxmlformats.org/package/2006/relationships', 'Relationship');
        $rel->setAttribute('Id', $rid);
        $rel->setAttribute('Type', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships/image');
        $rel->setAttribute('Target', 'media/cover_prepend.svg');
        $relsDom->documentElement->appendChild($rel);
        if (!$zip->addFromString('word/media/cover_prepend.svg', $svgXml) ||
            !$zip->addFromString('[Content_Types].xml', $ctDom->saveXML())) {
            throw new RuntimeException('Cannot embed SVG cover in DOCX.');
        }
        // Office reads svgBlip; older viewers keep using the existing raster blip.
        $extension = '<a:extLst><a:ext uri="{96DAC541-7B7A-43D3-8B79-37D633B846F1}">'
            . '<asvg:svgBlip xmlns:asvg="http://schemas.microsoft.com/office/drawing/2016/SVG/main" r:embed="'
            . $rid . '"/></a:ext></a:extLst>';
        return preg_replace('/(<a:blip\b[^>]*?)\/>/', '$1>' . $extension . '</a:blip>', $coverXml, 1);
    }

    function rasterize_cover_svg_for_docx($svgPath, $docDir, $preferredPhotoPath = null)
    {
        $svgXml = prepare_cover_svg($svgPath, $docDir, $preferredPhotoPath);
        if ($svgXml === null) return null;
        $tmpSvgBase = tempnam(sys_get_temp_dir(), 'cover_docx_svg_');
        if (!$tmpSvgBase) return null;
        $tmpSvgPath = $tmpSvgBase . '.svg';
        @unlink($tmpSvgPath);
        if (@file_put_contents($tmpSvgPath, $svgXml) === false) {
            @unlink($tmpSvgBase);
            return null;
        }

        $tmpJpg = $tmpSvgBase . '.jpg';
        $tmpPng = $tmpSvgBase . '.png';
        $cmds = [
            RSVG_BIN . ' --dpi-x 150 --dpi-y 150 -f png -o ' . escapeshellarg($tmpPng) . ' ' . escapeshellarg($tmpSvgPath),
            'rsvg-convert --dpi-x 150 --dpi-y 150 -f png -o ' . escapeshellarg($tmpPng) . ' ' . escapeshellarg($tmpSvgPath),
            '/opt/homebrew/bin/magick -density 600 ' . escapeshellarg($tmpSvgPath) . ' -quality 95 ' . escapeshellarg($tmpJpg),
            'magick -density 600 ' . escapeshellarg($tmpSvgPath) . ' -quality 95 ' . escapeshellarg($tmpJpg),
            '/opt/homebrew/bin/convert -density 600 ' . escapeshellarg($tmpSvgPath) . ' -quality 95 ' . escapeshellarg($tmpJpg),
            'convert -density 600 ' . escapeshellarg($tmpSvgPath) . ' -quality 95 ' . escapeshellarg($tmpJpg)
        ];

        foreach ($cmds as $cmd) {
            $out = [];
            $ret = 1;
            @exec($cmd . ' 2>&1', $out, $ret);
            if ($ret === 0 && file_exists($tmpJpg) && filesize($tmpJpg) > 0) {
                @unlink($tmpSvgPath);
                @unlink($tmpSvgBase);
                return ['path' => $tmpJpg, 'ext' => 'jpg'];
            }
            if ($ret === 0 && file_exists($tmpPng) && filesize($tmpPng) > 0) {
                @unlink($tmpSvgPath);
                @unlink($tmpSvgBase);
                return ['path' => $tmpPng, 'ext' => 'png'];
            }
            cover_log('SVG cover raster fallback conversion failed: ' . implode(' | ', $out));
        }

        @unlink($tmpSvgPath);
        @unlink($tmpSvgBase);
        @unlink($tmpJpg);
        @unlink($tmpPng);
        return null;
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

    function merge_cover_pdf($coverPdf, $bodyPdf)
    {
        if (!$coverPdf || !$bodyPdf || !file_exists($coverPdf) || !file_exists($bodyPdf)) return false;
        $mergeOut = tempnam(sys_get_temp_dir(), 'cover_merge_') . '.pdf';
        $runner = null;
        $cmd = null;

        // Ensure common paths are on PATH for subprocesses
        $currentPath = getenv('PATH') ?: '';
        $extras = ['/usr/local/bin', '/opt/homebrew/bin', '/usr/bin'];
        foreach ($extras as $dir) {
            if ($dir && strpos($currentPath, $dir) === false) {
                $currentPath = $dir . PATH_SEPARATOR . $currentPath;
            }
        }
        putenv('PATH=' . $currentPath);

        $qpdf = trim((string) @shell_exec('command -v qpdf 2>/dev/null'));
        $pdfunite = trim((string) @shell_exec('command -v pdfunite 2>/dev/null'));
        cover_log('merge_cover_pdf tool-discovery qpdf=' . ($qpdf ?: 'none') . ' pdfunite=' . ($pdfunite ?: 'none') . ' PATH=' . $currentPath);

        if ($qpdf) {
            $runner = 'qpdf';
            // IMPORTANT: Use the body PDF as the base input so qpdf preserves
            // the body document catalog, including /Names and /Outlines.
            // Using "--empty --pages ..." strips named destinations and breaks
            // clickable PDF TOC links, which then fall back to the front page.
            $cmd = escapeshellcmd($qpdf) . ' ' . escapeshellarg($bodyPdf) . ' --pages ' . escapeshellarg($coverPdf) . ' ' . escapeshellarg($bodyPdf) . ' -- ' . escapeshellarg($mergeOut);
        } elseif ($pdfunite) {
            $runner = 'pdfunite';
            $cmd = escapeshellcmd($pdfunite) . ' ' . escapeshellarg($coverPdf) . ' ' . escapeshellarg($bodyPdf) . ' ' . escapeshellarg($mergeOut);
        }

        if (!$cmd) {
            cover_log('merge_cover_pdf: no merge tool available');
            return false;
        }
        $ret = 0;
        $out = [];
        @exec($cmd . ' 2>&1', $out, $ret);
        cover_log('merge_cover_pdf runner=' . $runner . ' exit=' . $ret . ' cmd=' . $cmd . ' stderr=' . implode(' | ', $out));
        if ($ret === 0 && file_exists($mergeOut) && filesize($mergeOut) > 0) {
            if (@rename($mergeOut, $bodyPdf)) {
                return true;
            }
        }
        @unlink($mergeOut);
        return false;
    }

    function convert_cover_asset_to_pdf($assetPath)
    {
        if (!$assetPath || !file_exists($assetPath)) return null;

        $ext = strtolower((string) pathinfo($assetPath, PATHINFO_EXTENSION));
        if ($ext === 'pdf') {
            return ['path' => $assetPath, 'is_temp' => false];
        }

        $tmpBase = tempnam(sys_get_temp_dir(), 'cover_pdf_');
        if ($tmpBase === false) return null;
        $tmpPdf = $tmpBase . '.pdf';
        $tmpSvg = null;

        $cmds = [];
        if (in_array($ext, ['png', 'jpg', 'jpeg'], true)) {
            $cmds = [
                '/opt/homebrew/bin/magick ' . escapeshellarg($assetPath) . ' ' . escapeshellarg($tmpPdf),
                'magick ' . escapeshellarg($assetPath) . ' ' . escapeshellarg($tmpPdf),
                '/opt/homebrew/bin/convert ' . escapeshellarg($assetPath) . ' ' . escapeshellarg($tmpPdf),
                'convert ' . escapeshellarg($assetPath) . ' ' . escapeshellarg($tmpPdf),
            ];
        } elseif ($ext === 'svg') {
            $svgXml = prepare_cover_svg($assetPath, dirname($assetPath));
            if ($svgXml === null) {
                unlink($tmpBase);
                return null;
            }
            $tmpSvg = $tmpBase . '.svg';
            if (file_put_contents($tmpSvg, $svgXml) === false) {
                unlink($tmpBase);
                return null;
            }
            $assetPath = $tmpSvg;
            try {
                $sizeOptions = coverSvgPdfSizeOptions($assetPath);
            } catch (RuntimeException $error) {
                unlink($tmpSvg);
                unlink($tmpBase);
                throw $error;
            }
            $sizeArgs = implode(' ', array_map('escapeshellarg', $sizeOptions));
            $cmds = [
                RSVG_BIN . ' -f pdf ' . $sizeArgs . ' -o ' . escapeshellarg($tmpPdf) . ' ' . escapeshellarg($assetPath),
                'rsvg-convert -f pdf ' . $sizeArgs . ' -o ' . escapeshellarg($tmpPdf) . ' ' . escapeshellarg($assetPath),
            ];
        }

        foreach ($cmds as $cmd) {
            $out = [];
            $ret = 1;
            @exec($cmd . ' 2>&1', $out, $ret);
            if ($ret === 0 && file_exists($tmpPdf) && filesize($tmpPdf) > 0) {
                if ($tmpSvg) unlink($tmpSvg);
                unlink($tmpBase);
                return ['path' => $tmpPdf, 'is_temp' => true];
            }
            cover_log('Cover PDF conversion failed: ' . implode(' | ', $out));
        }

        if ($tmpSvg) unlink($tmpSvg);
        unlink($tmpBase);
        @unlink($tmpPdf);
        return null;
    }

    function resolve_cover_pdf_for_prepend($coverMeta, $docDir)
    {
        if (isset($coverMeta['_runtime_svg'])) {
            $pdf = convert_cover_asset_to_pdf($coverMeta['_runtime_svg']);
            if (!$pdf) throw new RuntimeException('The current cover artwork could not be rendered.');
            return $pdf;
        }
        // Render the saved SVG first to preserve vector text and artwork.
        $candidates = [
            resolve_cover_svg($coverMeta, $docDir),
            $coverMeta['output_pdf'] ?? null,
            $coverMeta['output_png'] ?? null,
            $coverMeta['output_jpg'] ?? null,
            $coverMeta['output_jpeg'] ?? null,
            $coverMeta['output_path'] ?? null,
        ];

        foreach ($candidates as $cand) {
            if (!$cand) continue;
            $resolved = resolve_cover_path($cand, $docDir);
            if (!$resolved || !file_exists($resolved)) continue;

            $pdf = convert_cover_asset_to_pdf($resolved);
            if ($pdf && !empty($pdf['path'])) {
                cover_log('PDF cover selected: ' . $resolved);
                return $pdf;
            }
            cover_log('PDF cover candidate failed; trying next asset: ' . $resolved);
        }

        return null;
    }

    function write_cover_only_pdf(array $coverMeta, string $docDir, string $outputPath): void
    {
        $cover = resolve_cover_pdf_for_prepend($coverMeta, $docDir);
        if (!$cover) {
            throw new RuntimeException('The document has no body content, and its enabled cover could not be loaded. Save the cover in Cover Builder, then publish again.');
        }
        $temporaryOutput = null;
        try {
            if (!is_file($cover['path']) || filesize($cover['path']) === 0) {
                throw new RuntimeException('The cover PDF is empty or missing. Save the cover in Cover Builder, then publish again.');
            }
            $temporaryOutput = tempnam(dirname($outputPath), '.cover_only_');
            if ($temporaryOutput === false || !copy($cover['path'], $temporaryOutput)
                || !rename($temporaryOutput, $outputPath)) {
                throw new RuntimeException('The cover-only PDF could not be saved. Check the publication folder permissions and available disk space.');
            }
            clearstatcache(true, $outputPath);
            cover_log('Cover-only PDF saved: ' . $outputPath);
        } finally {
            if ($temporaryOutput && is_file($temporaryOutput)) unlink($temporaryOutput);
            if (!empty($cover['is_temp'])) unlink($cover['path']);
        }
    }

    function write_cover_pages_pdf(array $front, array $back, string $docDir, ?string $body, string $output): void
    {
        $frontPdf = resolve_cover_pdf_for_prepend($front, $docDir);
        $backPdf = null;
        try {
            if (!$frontPdf) throw new RuntimeException('The front cover could not be loaded. Save it before publishing a cover back.');
            // Do not fall back to a possibly stale sibling when saved back artwork is broken.
            $backSvg = isset($back['_runtime_svg'])
                ? resolve_cover_svg($back, $docDir)
                : resolve_cover_path($back['output_svg'], $docDir);
            if (!$backSvg || strtolower(pathinfo($backSvg, PATHINFO_EXTENSION)) !== 'svg') {
                throw new RuntimeException('The saved cover-back SVG is missing. Save Publication Properties again.');
            }
            $backPdf = convert_cover_asset_to_pdf($backSvg);
            if (!$backPdf) throw new RuntimeException('The cover-back artwork could not be rendered. Check its linked images and save Publication Properties again.');
            CoverPages::assemble($frontPdf['path'], $backPdf['path'], $body, $output);
        } finally {
            if (!empty($frontPdf['is_temp'])) unlink($frontPdf['path']);
            if (!empty($backPdf['is_temp'])) unlink($backPdf['path']);
        }
    }

    if (isset($_POST['runtime_cover_patches'])) {
        $runtimeCoverDir = null;
        try {
            $updates = json_decode((string)$_POST['runtime_cover_patches'], true, 64, JSON_THROW_ON_ERROR);
            if (!is_array($updates) || array_diff(array_keys($updates), ['front', 'back'])
                || !$updates || (isset($updates['front']) && !is_array($updates['front']))
                || $coverMeta['enabled'] === false
                || (isset($updates['back']) && !is_array($updates['back']))
                || (!$coverBack && isset($updates['back']))
                || !in_array($outputFileExtension, ['pdf', 'html', 'docx'], true)) {
                throw new RuntimeException('Invalid current cover artwork request.');
            }
            $runtimeCoverDir = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR
                . 'hoakit-cover-' . bin2hex(random_bytes(16));
            if (!mkdir($runtimeCoverDir, 0700)) throw new RuntimeException('Cannot create private cover staging.');
            register_shutdown_function(static function () use ($runtimeCoverDir): void {
                foreach (['front.svg', 'back.svg', 'front.png', 'front.jpg'] as $name) {
                    $path = $runtimeCoverDir . DIRECTORY_SEPARATOR . $name;
                    if (is_file($path) && !unlink($path)) error_log('[cover] Cannot clean staged artwork: ' . $path);
                }
                if (is_dir($runtimeCoverDir) && !rmdir($runtimeCoverDir)) {
                    error_log('[cover] Cannot remove private staging directory: ' . $runtimeCoverDir);
                }
            });
            $docDir = dirname($originalInputPath);
            foreach (['front', 'back'] as $side) {
                if (!isset($updates[$side])) continue;
                $metadata = $side === 'front' ? $coverMeta : $coverBack;
                $source = resolve_cover_svg($metadata, $docDir);
                $original = $source ? file_get_contents($source) : false;
                $prepared = $source && $original !== false ? prepare_cover_svg($source, $docDir, null, $original) : null;
                if ($original === false || $prepared === null) {
                    throw new RuntimeException('The saved ' . $side . ' cover artwork could not be loaded.');
                }
                $rendered = CoverTextPatches::apply($original, $prepared, $updates[$side]);
                $target = $runtimeCoverDir . DIRECTORY_SEPARATOR . $side . '.svg';
                if (file_put_contents($target, $rendered, LOCK_EX) === false) {
                    throw new RuntimeException('The current ' . $side . ' cover artwork could not be staged.');
                }
                if ($side === 'front') $coverMeta['_runtime_svg'] = $target;
                else $coverBack['_runtime_svg'] = $target;
            }
            if ($outputFileExtension === 'docx' && isset($coverMeta['_runtime_svg'])) {
                $raster = rasterize_cover_svg_for_docx($coverMeta['_runtime_svg'], $docDir);
                if (!$raster) throw new RuntimeException('The current Word cover could not be rendered. Check the cover artwork and try again.');
                $rasterPath = $runtimeCoverDir . DIRECTORY_SEPARATOR . 'front.' . $raster['ext'];
                if (!rename($raster['path'], $rasterPath)) {
                    if (is_file($raster['path'])) unlink($raster['path']);
                    throw new RuntimeException('The current Word cover could not be staged.');
                }
                $runtimeDocxCoverRaster = ['path' => $rasterPath, 'ext' => $raster['ext']];
            }
        } catch (RuntimeException | JsonException $error) {
            $response['message'] = $error->getMessage();
            cover_log('Current cover preparation failed: ' . $error->getMessage());
            echo json_encode($response);
            exit;
        }
    }

    $coverBackHtmlSvg = null;
    if ($coverBack && $outputFileExtension === 'html') {
        try {
            $coverBackHtmlSvg = resolve_cover_svg_for_html($coverBack, dirname($markdown_path_file));
            if (!$coverBackHtmlSvg) {
                throw new RuntimeException('The cover-back artwork could not be loaded. Check its linked images and save Publication Properties again.');
            }
        } catch (RuntimeException $error) {
            $response['message'] = $error->getMessage();
            cover_log('Cover-back HTML failed: ' . $response['message']);
            echo json_encode($response);
            exit;
        }
    }

    $coverOnlyPdf = $outputFileExtension === 'pdf'
        && $coverMeta['enabled'] !== false
        && markdown_body_is_empty($markdownContent);

    $coverOnlyHtml = $outputFileExtension === 'html'
        && $coverMeta['enabled'] !== false
        && markdown_body_is_empty($markdownContent);
    $coverOnlyHtmlSvg = null;
    if ($coverOnlyHtml || $coverBackHtmlSvg) {
        try {
            $docDir = dirname($markdown_path_file);
            $coverOnlyHtmlSvg = resolve_cover_svg_for_html($coverMeta, $docDir);
            if (!$coverOnlyHtmlSvg
                && !resolve_cover_path_for_html($coverMeta['output_jpg'], $docDir)
                && !resolve_cover_path_for_html($coverMeta['output_png'], $docDir)) {
                throw new RuntimeException('The enabled cover could not be loaded. Open Publication Properties, save the cover in Cover Builder, and try HTML publishing again.');
            }
        } catch (RuntimeException $error) {
            $response['message'] = $error->getMessage();
            cover_log('Cover-only HTML failed: ' . $response['message']);
            echo json_encode($response);
            exit;
        }
    }

    $coverPagesFinalPath = null;
    $coverPagesError = null;
    if ($coverBack && $outputFileExtension === 'pdf') {
        // Render under a unique name so a failed body render/assembly cannot replace the last published PDF.
        $finalStem = pathinfo($originalInputPath, PATHINFO_FILENAME);
        if (!$coverOnlyPdf && str_starts_with($finalStem, 'Customized_')) $finalStem = substr($finalStem, 11);
        $coverPagesFinalPath = dirname($originalInputPath) . '/' . $finalStem . '.pdf';
        $stageStem = 'hoakit_graphics_' . bin2hex(random_bytes(12));
        $stageInput = dirname($originalInputPath) . '/' . $stageStem . '.Rmd';
        if (!copy($originalInputPath, $stageInput)) {
            $response['message'] = 'Cannot stage the publication for two-page cover publishing. Check folder permissions.';
            cover_log($response['message']);
            echo json_encode($response);
            exit;
        }
        register_shutdown_function(static function () use ($stageInput, $stageStem): void {
            foreach ([$stageStem, 'palette_' . $stageStem] as $stem) {
                foreach (['Rmd', 'pdf', 'tex', 'log', 'aux', 'out', 'toc', 'knit.md', 'utf8.md'] as $extension) {
                    $path = dirname($stageInput) . '/' . $stem . '.' . $extension;
                    if (is_file($path) && !unlink($path)) error_log('[cover_pages] Cannot clean staging file: ' . $path);
                }
            }
        });
        $markdown_path_file = $originalInputPath = $stageInput;
    }

    // Default palette for conversions (aligns to green docx theme)
    $paletteDefaults = [
        'accent-darkest' => '#294d17',
        'accent-darker' => '#448026',
        'accent-dark' => '#5fb336',
        'accent-medium' => '#6dcc3d',
        'accent' => '#5cac34',
        'accent-light' => '#99e673',
        'accent-lighter' => '#d2f2c2',
        'accent-lightest' => '#eeffe6'
    ];
    foreach ($paletteDefaults as $k => $v) {
        if (empty($palette[$k])) {
            $palette[$k] = $v;
        }
    }
    $previousImagePalette = getenv('HOAKIT_IMAGE_PALETTE');
    $imagePalette = [];
    foreach ($palette as $key => $value) {
        $imagePalette[] = $key . '=' . $value;
    }
    putenv('HOAKIT_IMAGE_PALETTE=' . implode(';', $imagePalette));
    register_shutdown_function(static function () use ($previousImagePalette): void {
        $previousImagePalette === false ? putenv('HOAKIT_IMAGE_PALETTE') : putenv('HOAKIT_IMAGE_PALETTE=' . $previousImagePalette);
    });

    // Check if filename contains characters that R's rmarkdown::render() doesn't support
    $basename = basename($markdown_path_file);
    // Disable html_dependencies temp copy to avoid YAML/path corruption; rely on original file
    if (false && preg_match('/[ <>()|\\:&;#?*\']/', $basename)) {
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
                            log_debug_msg("Resolved template path: $relativePath -> $absolutePath");
                            return $prefix . $absolutePath;
                        } else {
                            log_debug_msg("Template file not found: $absolutePath (from $relativePath)");
                        }
                    } else {
                        log_debug_msg("Template path does not match expected gendocs pattern: $relativePath");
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
                        log_verbose_msg("Resolved titlepage path: $relativePath -> $absolutePath");
                        return 'titlepage-background: ' . $absolutePath;
                    }

                    // If that fails, try adding /authors/ to publications paths
                    if (strpos($relativePath, '/publications/') !== false) {
                        $correctedPath = str_replace('/publications/', '/publications/authors/', $relativePath);
                        $testPath = $originalDir . '/' . $correctedPath;
                        $absolutePath = realpath($testPath);

                        if ($absolutePath && file_exists($absolutePath)) {
                            log_debug_msg("Corrected titlepage path: $relativePath -> $correctedPath -> $absolutePath");
                            return 'titlepage-background: ' . $absolutePath;
                        }
                    }

                    log_debug_msg("Could not resolve titlepage path: $relativePath (from $originalDir)");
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

                    // Absolute path passthrough when it already exists
                    if (substr($relativePath, 0, 1) === '/' && file_exists($relativePath)) {
                        log_verbose_msg("Using absolute Lua filter path: $relativePath");
                        return $prefix . $relativePath;
                    }

                    // Handle gendocs paths specially using config.php paths
                    if (preg_match('/^(\.\.\/)*gendocs\/(.+)$/', $relativePath, $pathMatches)) {
                        $luaPath = $pathMatches[2]; // e.g., "place-image.lua"
                        $absolutePath = $path_gendocs_abs . $luaPath;

                        if (file_exists($absolutePath)) {
                            log_debug_msg("Resolved Lua filter path: $relativePath -> $absolutePath");
                            return $prefix . $absolutePath;
                        }
                    } else {
                        // For non-gendocs paths, resolve from document directory
                        $testPath = $originalDir . '/' . $relativePath;
                        $absolutePath = realpath($testPath);

                        if ($absolutePath && file_exists($absolutePath)) {
                            log_debug_msg("Resolved Lua filter path: $relativePath -> $absolutePath");
                            return $prefix . $absolutePath;
                        }
                    }

                    log_debug_msg("Could not resolve Lua filter path: $relativePath (from $originalDir)");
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
                            log_debug_msg("Resolved CSS path: $relativePath -> $absolutePath");
                            return $prefix . $absolutePath;
                        }
                    } else {
                        // For non-gendocs paths, resolve from document directory
                        $testPath = $originalDir . '/' . $relativePath;
                        $absolutePath = realpath($testPath);

                        if ($absolutePath && file_exists($absolutePath)) {
                            log_debug_msg("Resolved CSS path: $relativePath -> $absolutePath");
                            return $prefix . $absolutePath;
                        }
                    }

                    log_debug_msg("Could not resolve CSS path: $relativePath (from $originalDir)");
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
                            log_debug_msg("Resolved in_header path: $relativePath -> $absolutePath");
                            return $prefix . $absolutePath;
                        }
                    } else {
                        $testPath = $originalDir . '/' . $relativePath;
                        $absolutePath = realpath($testPath);
                        if ($absolutePath && file_exists($absolutePath)) {
                            log_debug_msg("Resolved in_header path: $relativePath -> $absolutePath");
                            return $prefix . $absolutePath;
                        }
                    }

                    // If unresolved, fallback to gendocs/css-md/pdf.tex when available
                    if ($gendocsBase && file_exists($gendocsBase . 'css-md/pdf.tex')) {
                        $fallbackPdf = $gendocsBase . 'css-md/pdf.tex';
                        log_debug_msg("Fallback in_header to gendocs pdf.tex for: $relativePath");
                        return $prefix . $fallbackPdf;
                    }

                    log_debug_msg("Skipping unresolved in_header path: $relativePath (from $originalDir)");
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
                    log_debug_msg("Applied hard fallback to absolute pdf.tex include: $absPdf");
                }
            }

            // Write the modified content back
            if (file_put_contents($temporaryFile, $tempContent) === false) {
                log_debug_msg("Warning - Failed to update temporary file with absolute paths");
            } else {
                log_debug_msg("Updated temporary file with absolute image paths");
            }
        }

        $rInputPath = $temporaryFile;
        log_debug_msg("Created temporary file '$temporaryFile' for '$markdown_path_file'");
    } else {
        $rInputPath = $markdown_path_file;
    }

    // If a custom cover will be prepended, suppress template titlepage rendering
    // to avoid duplicate cover pages in the final PDF.
    if (($format === 'pdf_document' || $outputFileExtension === 'pdf') && (($coverMeta['enabled'] === null) ? true : (bool)$coverMeta['enabled'])) {
        $content = @file_get_contents($rInputPath);
        if ($content !== false) {
            $patched = false;

            // Force titlepage to boolean false.
            if (preg_match('/^titlepage\s*:\s*.+$/m', $content)) {
                $content = preg_replace('/^titlepage\s*:\s*.+$/m', 'titlepage: false', $content);
                $patched = true;
            } elseif (preg_match('/^(---\s*\r?\n)/', $content)) {
                $content = preg_replace('/^(---\s*\r?\n)/', "\\1titlepage: false\n", $content, 1);
                $patched = true;
            }

            // Remove titlepage-background so missing assets do not break PDF build when titlepage is off.
            if (preg_match('/^titlepage-background\s*:\s*.+$/m', $content)) {
                $content = preg_replace('/^titlepage-background\s*:\s*.+$/m', '# titlepage-background disabled when cover_enabled is true', $content);
                $patched = true;
            }

            if ($patched) {
                @file_put_contents($rInputPath, $content);
            }
        }
    }

    // For PDF outputs, ensure eisvogel heading-color follows accent palette and map titlepage colors.
    // Always work on a fresh palette-patched copy so the first PDF run gets the correct colors.
    if (!$coverOnlyPdf && ($format === 'pdf_document' || $outputFileExtension === 'pdf') && !empty($palette['accent'])) {
        $headingColorHex = ltrim($palette['accent'], '#');
        $titleTextHex = !empty($palette['accent-dark']) ? ltrim($palette['accent-dark'], '#') : null;
        $titleRuleHex = !empty($palette['accent']) ? ltrim($palette['accent'], '#') : null;

        // Always create/overwrite a palette-patched temp file to avoid stale copies
        $safeBasename = preg_replace('/[ <>()|\\:&;#?*"]/', '_', basename($markdown_path_file));
        $paletteTemp = dirname($markdown_path_file) . '/' . 'palette_' . $safeBasename;
        if (!copy($rInputPath, $paletteTemp)) {
            error_log("convert_md.php: Failed to create palette temporary file: $paletteTemp");
        } else {
            if (($publish_config['cleanup_config']['auto_cleanup_enabled'] ?? true)
                && preg_match('/^temp_hoakit_[a-f0-9]{32}_.+\.Rmd$/i', $safeBasename)) {
                register_shutdown_function(static function () use ($paletteTemp): void {
                    if (is_file($paletteTemp) && !unlink($paletteTemp)) {
                        error_log('convert_md.php: Failed to clean palette temporary file: ' . $paletteTemp);
                    }
                });
            }
            $needsTemporaryFile = true;
            $temporaryFile = $rInputPath = $paletteTemp;
            $originalInputPath = $markdown_path_file; // ensure rename logic uses original name

            $content = file_get_contents($paletteTemp);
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
                    file_put_contents($paletteTemp, $content);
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

    $chapterLinkFilterArg = '--lua-filter=' . dirname(__DIR__) . '/gendocs/lua_filters/chapter-links.lua';

    if ($engine === 'rmarkdown') {
        // Use RMarkdown for supported formats
        $rExecutablePath = R_BIN;
        // Environment variable already set at script initialization - avoid duplicate setting

        // Validate environment is properly configured
        $pandocEnv = getenv('RSTUDIO_PANDOC');
        if (!$pandocEnv || !is_dir($pandocEnv)) {
            error_log("convert_md.php: [ENV-ERROR] RSTUDIO_PANDOC not properly set: '$pandocEnv'");
            $response['status'] = 'error';
            $response['message'] = 'Environment configuration error. Please try again.';
            echo json_encode($response);
            exit;
        }
        log_verbose_msg("[ENV-OK] RSTUDIO_PANDOC validated: $pandocEnv");

        // Decide whether to keep intermediate .tex (when cleanup is disabled or debug preservation is on)
        $cleanupConfig = $publish_config['cleanup_config'] ?? [];
        $autoCleanupEnabled = $cleanupConfig['auto_cleanup_enabled'] ?? true;
        $preserveDebugFiles = $cleanupConfig['preserve_debug_files'] ?? false;
        $keepTexFlag = (!$autoCleanupEnabled) || ($preserveDebugFiles ?? false) || (!empty($debug));
        $keepTexR = $keepTexFlag ? 'TRUE' : 'FALSE';
        $indexFeatureEnabled = !empty($publish_config['feature_flags']['index_enabled']);
        $indexFeatureMetaArg = "--metadata=index_feature_enabled=" . ($indexFeatureEnabled ? 'true' : 'false');

        // Adjust R expression based on format
        if ($format == "pdf_document" || $outputFileExtension == "pdf") {
            // Enhanced PDF-specific expression with better debugging and LaTeX error handling
            // CRITICAL: Use original document directory for working directory to preserve relative paths
            $workingDirectory = dirname($originalInputPath);
            $templatePath = "../../../../gendocs/templates/eisvogel.latex";
            $pdfHeaderInclude = rtrim($path_gendocs_abs, '/') . '/css-md/pdf.tex';
            require_once __DIR__ . '/inline_symbol_pdf_header.php';
            require_once __DIR__ . '/../gendocs/lua_filters/makeup_styles/sandwich/pdf_header.php';
            try {
                $pdfSymbolHeader = createInlineSymbolPdfHeader(dirname(__DIR__) . '/gendocs');
                $pdfStyleHeader = createSandwichPdfHeader(dirname(__DIR__) . '/gendocs');
            } catch (RuntimeException $error) {
                if (isset($pdfSymbolHeader) && file_exists($pdfSymbolHeader) && !unlink($pdfSymbolHeader)) {
                    error_log("Cannot remove temporary PDF symbol header: $pdfSymbolHeader");
                }
                error_log('convert_md.php: PDF symbol setup failed: ' . $error->getMessage());
                $response['success'] = false;
                $response['message'] = "The PDF couldn't be created because the server's symbol or style configuration is invalid. Please tell your site administrator.";
                echo json_encode($response);
                exit;
            }
            register_shutdown_function(static function () use ($pdfSymbolHeader, $pdfStyleHeader): void {
                if (file_exists($pdfSymbolHeader) && !unlink($pdfSymbolHeader)) {
                    error_log("Cannot remove temporary PDF symbol header: $pdfSymbolHeader");
                }
                if (file_exists($pdfStyleHeader) && !unlink($pdfStyleHeader)) {
                    error_log("Cannot remove temporary PDF style header: $pdfStyleHeader");
                }
            });
            $pdfSymbolFilterArg = '--lua-filter=' . dirname(__DIR__) . '/gendocs/lua_filters/inline-symbol.lua';
            $pdfSymbolHeaderArg = '--include-in-header=' . $pdfSymbolHeader;
            $pdfStyleHeaderArg = '--include-in-header=' . $pdfStyleHeader;
            $pdfStyleRenderer = dirname(__DIR__) . '/gendocs/lua_filters/makeup_styles/common_helpers/render_pdf.R';
            $pdfStyleValidator = dirname(__DIR__) . '/gendocs/lua_filters/makeup_styles/sandwich/validate_pdf.R';
            $pdfStyleFonts = dirname(__DIR__) . '/gendocs/lua_filters/makeup_styles/dropcap/pdf_fonts';
            $luaFilters = "c(" . json_encode($chapterLinkFilterArg, JSON_UNESCAPED_SLASHES) . ", '--lua-filter=../../../../gendocs/lua_filters/place-image.lua', '--lua-filter=../../../../gendocs/lua_filters/makeup.lua', "
                . json_encode($pdfSymbolFilterArg, JSON_UNESCAPED_SLASHES) . ", "
                . json_encode($pdfSymbolHeaderArg, JSON_UNESCAPED_SLASHES) . ", "
                . json_encode($pdfStyleHeaderArg, JSON_UNESCAPED_SLASHES)
                . ", '--lua-filter=../../../../gendocs/lua_filters/sectionator.lua', '--lua-filter=../../../../gendocs/lua_filters/index.lua', '" . $indexFeatureMetaArg . "', hoa_toc_metadata)";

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
                image_path <- '../../../../publications/images-common/title-page.pdf'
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
                    log_debug(paste0('YAML ERROR: ', e\$message))
                    NULL
                })
                
                if (!is.null(yaml_content)) {
                    log_debug('YAML parsed successfully')
                }
                
                # Use YAML front matter configuration (including eisvogel template and Lua filters)
                source(%s)
                source(%s)
                renderMarkdownStylePdf('%s', rmarkdown::pdf_document(
                                     keep_tex = %s,
                                     toc = hoa_toc,
                                     toc_depth = hoa_toc_depth,
                                     template = '%s',
                                     includes = rmarkdown::includes(in_header = '%s'),
                                     pandoc_args = %s
                                 ), %s, validateSandwichPdf, %s)

            }, error = function(e) {
                # Specialized error handling for PDF
                err_msg <- if(is.character(e\$message)) e\$message else paste('Error:', as.character(e))
                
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
                json_encode($pdfStyleRenderer, JSON_UNESCAPED_SLASHES),
                json_encode($pdfStyleValidator, JSON_UNESCAPED_SLASHES),
                $rInputPath,           // For rendering - properly quoted for R
                $keepTexR,             // keep_tex flag derived from cleanup/debug config
                $templatePath,
                $pdfHeaderInclude,
                $luaFilters,
                $keepTexR,
                json_encode($pdfStyleFonts, JSON_UNESCAPED_SLASHES)
            );
        } else {
            // DOCX via RMarkdown: apply the reference template through reference_docx
            if ($format === 'word_document' || $outputFileExtension === 'docx') {
                // DOCX cover fallback: prepend cover image into markdown before render.
                // This is more resilient than post-zip XML insertion across Word variants.
                $docxCoverContent = file_get_contents($rInputPath);
                $docxCoverTitleBlockFilter = null;
                if ($docxCoverContent !== false && strpos($docxCoverContent, 'DOCX_COVER_PREPEND') === false) {
                    $docDir = dirname($originalInputPath);
                    $coverEnabled = ($coverMeta['enabled'] === null) ? true : $coverMeta['enabled'];
                    if ($coverEnabled) {
                        cover_log('DOCX pre-render cover enabled; evaluating candidates from ' . $docDir);
                        $coverCandidates = [];

                        // Strongest signal: explicit output_path from cover composer.
                        if (!empty($coverMeta['output_path'])) {
                            $coverCandidates[] = (string)$coverMeta['output_path'];
                        }

                        // Prefer concrete local files in this template/document cover folder.
                        if (!empty($coverMeta['template'])) {
                            $templateName = basename((string)$coverMeta['template']);
                            if ($templateName !== '') {
                                $coverCandidates[] = 'cover/' . $templateName;
                                $coverCandidates[] = 'cover/' . preg_replace('/\.svg$/i', '.jpg', $templateName);
                                $coverCandidates[] = 'cover/' . preg_replace('/\.svg$/i', '.jpeg', $templateName);
                                $coverCandidates[] = 'cover/' . preg_replace('/\.svg$/i', '.png', $templateName);
                            }
                        }

                        // DOCX should use raster assets, not SVG.
                        $coverCandidates[] = $coverMeta['output_jpg'] ?? null;
                        $coverCandidates[] = $coverMeta['output_jpeg'] ?? null;
                        $coverCandidates[] = $coverMeta['output_png'] ?? null;

                        // Prefer a concrete file in the local cover/ folder when template name is available.
                        // If we only have PDF, try sibling raster names first, then rasterize page 1 later.
                        if (!empty($coverMeta['output_pdf'])) {
                            $pdfVal = (string)$coverMeta['output_pdf'];
                            $coverCandidates[] = preg_replace('/\.pdf$/i', '.jpg', $pdfVal);
                            $coverCandidates[] = preg_replace('/\.pdf$/i', '.jpeg', $pdfVal);
                            $coverCandidates[] = preg_replace('/\.pdf$/i', '.png', $pdfVal);
                        }

                        $resolvedCover = null;
                        $resolvedCoverSource = null;
                        foreach ($coverCandidates as $candidate) {
                            if (!$candidate) {
                                continue;
                            }
                            $resolved = resolve_cover_path((string)$candidate, $docDir);
                            if ($resolved && file_exists($resolved)) {
                                $resolvedCover = $resolved;
                                $resolvedCoverSource = (string)$candidate;
                                break;
                            }
                        }

                        if ($resolvedCover && !$docxUseZipCoverPrependOnly) {
                            cover_log('DOCX pre-render cover resolved: source=' . ($resolvedCoverSource ?: 'unknown') . ' local=' . $resolvedCover);
                            // Keep paths relative to the source markdown folder when possible.
                            $coverRel = $resolvedCover;
                            $docPrefix = rtrim($docDir, '/') . '/';
                            if (strpos($resolvedCover, $docPrefix) === 0) {
                                $coverRel = substr($resolvedCover, strlen($docPrefix));
                            }
                            $coverRel = str_replace(' ', '%20', $coverRel);

                            $coverBlock = "<!-- DOCX_COVER_PREPEND -->\n\n![](" . $coverRel . "){width=100%}\n\n\\newpage\n\n";

                            if (preg_match('/^---\s*\r?\n[\s\S]*?\r?\n---\s*\r?\n/', $docxCoverContent, $fm)) {
                                $insPos = strlen($fm[0]);
                                $docxCoverContent = substr($docxCoverContent, 0, $insPos) . $coverBlock . substr($docxCoverContent, $insPos);
                            } else {
                                $docxCoverContent = $coverBlock . $docxCoverContent;
                            }

                            if (!$needsTemporaryFile) {
                                $safeBasename = preg_replace('/[ <>()|\\:&;#?*"]/', '_', basename($markdown_path_file));
                                $docxCoverTemp = dirname($markdown_path_file) . '/' . 'docx_cover_' . $safeBasename;
                                if (copy($rInputPath, $docxCoverTemp)) {
                                    $needsTemporaryFile = true;
                                    $temporaryFile = $docxCoverTemp;
                                    $rInputPath = $docxCoverTemp;
                                }
                            }

                            if (file_put_contents($rInputPath, $docxCoverContent) !== false) {
                                log_verbose_msg('DOCX cover pre-render prepend applied from: ' . basename($resolvedCover));
                                cover_log('DOCX pre-render cover block written to ' . $rInputPath);
                                $docxCoverPrependedInSource = true;

                                // Remove Pandoc's generated title block for DOCX so the cover image
                                // becomes page 1 instead of being pushed behind the metadata title page.
                                $docxCoverTitleBlockFilter = tempnam(sys_get_temp_dir(), 'docx_cover_title_');
                                if ($docxCoverTitleBlockFilter !== false) {
                                    $docxCoverTitleBlockFilter .= '.lua';
                                    $docxCoverTitleBlockLua = <<<LUA
function TitleBlock(el)
  if FORMAT == 'docx' then
    return {}
  end
end
LUA;
                                    if (file_put_contents($docxCoverTitleBlockFilter, $docxCoverTitleBlockLua) === false) {
                                        $docxCoverTitleBlockFilter = null;
                                    }
                                }
                            }
                        } elseif ($resolvedCover) {
                            cover_log('DOCX pre-render cover resolved but deferred to ZIP-level prepend: source=' . ($resolvedCoverSource ?: 'unknown') . ' local=' . $resolvedCover);
                        } else {
                            cover_log('DOCX pre-render cover resolution failed; no eligible local file found.');
                            log_verbose_msg('DOCX cover requested but no cover asset could be resolved for pre-render prepend.');
                        }
                    }
                }

                // Ensure rsvg-convert is discoverable so Pandoc can rasterize SVGs for DOCX
                $rsvgCandidates = [
                    '/opt/homebrew/bin/rsvg-convert',
                    '/usr/local/bin/rsvg-convert',
                    '/usr/bin/rsvg-convert'
                ];
                $rsvgBinary = null;
                foreach ($rsvgCandidates as $rsvg) {
                    if (is_executable($rsvg)) {
                        $rsvgBinary = $rsvg;
                        $currentPath = getenv('PATH') ?: '';
                        if (strpos($currentPath, dirname($rsvg)) === false) {
                            putenv('PATH=' . dirname($rsvg) . ':' . $currentPath);
                        }
                        log_verbose_msg("rsvg-convert found: {$rsvg}");
                        break;
                    }
                }
                if (!$rsvgBinary) {
                    log_verbose_msg('rsvg-convert not found on PATH; DOCX SVGs may not render correctly');
                    // Hard-fail docx early so caller sees a clear message
                    $response = [
                        'success' => false,
                        'message' => 'rsvg-convert not available on server; install librsvg (rsvg-convert) so DOCX SVGs rasterize correctly.'
                    ];
                    echo json_encode($response);
                    return;
                }

                // DOCX-only prepass: convert referenced SVGs to PNG and rewrite links to avoid Pandoc fallbacks
                $contentForDocx = file_get_contents($rInputPath);
                if ($contentForDocx !== false) {
                    $originalDir = dirname($originalInputPath);
                    $svgMap = [];
                    $convertedAny = false;
                    $docxImageStage = null;
                    $getDocxImageStage = static function () use (&$docxImageStage): string {
                        if ($docxImageStage !== null) return $docxImageStage;
                        $stage = tempnam(sys_get_temp_dir(), 'hoakit_docx_images_');
                        if ($stage === false || !unlink($stage) || !mkdir($stage, 0700)) {
                            throw new RuntimeException('Could not create temporary storage for Word images.');
                        }
                        $docxImageStage = $stage;
                        register_shutdown_function(static function () use ($stage): void {
                            foreach (glob($stage . '/*') ?: [] as $image) {
                                if (!unlink($image)) error_log('Cannot remove temporary Word image: ' . $image);
                            }
                            if (!rmdir($stage)) error_log('Cannot remove temporary Word image directory: ' . $stage);
                        });
                        return $stage;
                    };

                    $normalize_hex = function ($val) {
                        if (!$val) return null;
                        $val = trim($val);
                        if ($val[0] !== '#') {
                            $val = '#' . $val;
                        }
                        $hex = strtoupper(ltrim($val, '#'));
                        if (!preg_match('/^[0-9A-F]{3}([0-9A-F]{3})?$/i', $hex)) {
                            return null;
                        }
                        if (strlen($hex) === 3) {
                            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
                        }
                        return '#' . $hex;
                    };

                    $parse_attr_string = function ($attrStr) {
                        $out = [];
                        if (!is_string($attrStr)) return $out;
                        if (preg_match_all('/([\w_-]+)\s*=\s*("([^"]*)"|\'([^\']*)\'|([^\s}]+))/', $attrStr, $m, PREG_SET_ORDER)) {
                            foreach ($m as $g) {
                                $key = strtolower($g[1]);
                                $val = $g[3] !== '' ? $g[3] : ($g[4] !== '' ? $g[4] : $g[5]);
                                $out[$key] = $val;
                            }
                        }
                        return $out;
                    };

                    $apply_fill_overlay = function ($svgAbs, $fillColorHex, $strokeColorHex = null, $strokeWidth = null) use (&$normalize_hex, $getDocxImageStage) {
                        $fillNorm = $normalize_hex($fillColorHex);
                        $strokeNorm = $normalize_hex($strokeColorHex);
                        if (!$fillNorm && !$strokeNorm) {
                            return $svgAbs;
                        }
                        $content = file_get_contents($svgAbs);
                        if ($content === false) throw new RuntimeException('Cannot read SVG image for recoloring: ' . $svgAbs);
                        if ($fillNorm && !$strokeNorm) {
                            if (!preg_match('/<svg[^>]*>/', $content, $open, PREG_OFFSET_CAPTURE) ||
                                !preg_match_all('/<\/svg\s*>/', $content, $closes, PREG_OFFSET_CAPTURE)) {
                                throw new RuntimeException('Cannot recolor an invalid SVG: ' . $svgAbs);
                            }
                            $openEnd = $open[0][1] + strlen($open[0][0]);
                            $closeStart = end($closes[0])[1];
                            if ($closeStart < $openEnd) throw new RuntimeException('Cannot recolor an invalid SVG: ' . $svgAbs);
                            $hex = substr($fillNorm, 1);
                            $id = 'hoakit-tint-' . sha1($content . $hex);
                            $matrix = sprintf(
                                '0 0 0 0 %.8F 0 0 0 0 %.8F 0 0 0 0 %.8F 0 0 0 1 0',
                                hexdec(substr($hex, 0, 2)) / 255,
                                hexdec(substr($hex, 2, 2)) / 255,
                                hexdec(substr($hex, 4, 2)) / 255
                            );
                            $filter = '<defs><filter id="' . $id .
                                '" x="-100%" y="-100%" width="300%" height="300%" color-interpolation-filters="sRGB">' .
                                '<feColorMatrix type="matrix" values="' . $matrix . '"/></filter></defs>';
                            $updated = substr($content, 0, $openEnd) . $filter . '<g filter="url(#' . $id . ')">' .
                                substr($content, $openEnd, $closeStart - $openEnd) . '</g>' . substr($content, $closeStart);
                        } else {
                            $parts = [];
                            if ($fillNorm) $parts[] = 'fill: ' . $fillNorm . ' !important;';
                            if ($strokeNorm) $parts[] = 'stroke: ' . $strokeNorm . ' !important;';
                            if ($strokeWidth) $parts[] = 'stroke-width: ' . $strokeWidth . ' !important;';
                            $style = '<style>* { ' . implode(' ', $parts) . ' }</style>';
                            $updated = preg_replace('/<svg([^>]*)>/', '<svg$1>' . $style, $content, 1);
                            if ($updated === null || $updated === $content) {
                                throw new RuntimeException('Cannot recolor an invalid SVG: ' . $svgAbs);
                            }
                        }
                        $tmp = tempnam($getDocxImageStage(), 'svg_fill_');
                        if ($tmp === false) throw new RuntimeException('Could not create temporary Word SVG.');
                        if (file_put_contents($tmp, $updated) === false) {
                            throw new RuntimeException('Could not write temporary Word SVG.');
                        }
                        return $tmp;
                    };

                    $select_svg_source = function ($svgRel, $attrs) use ($originalDir, $palette, $apply_fill_overlay, $normalize_hex) {
                        $svgAbs = realpath($originalDir . '/' . rawurldecode($svgRel));
                        $fillColor = null;
                        $strokeColor = null;
                        $strokeWidth = null;
                        if (!empty($attrs['fill'])) {
                            $val = $attrs['fill'];
                            if (isset($palette[$val])) {
                                $fillColor = $normalize_hex($palette[$val]);
                            } else {
                                $fillColor = $normalize_hex($val);
                            }
                            if (!$fillColor) throw new RuntimeException('Invalid SVG fill color: ' . $val);
                        }
                        if (!empty($attrs['stroke_color'])) {
                            $val = $attrs['stroke_color'];
                            if (isset($palette[$val])) {
                                $strokeColor = $palette[$val];
                            } else {
                                $strokeColor = $normalize_hex($val);
                            }
                        }
                        if (!empty($attrs['stroke_width'])) {
                            $strokeWidth = $attrs['stroke_width'];
                        }
                        if (($fillColor || $strokeColor) && $svgAbs && is_file($svgAbs)) {
                            $colored = $apply_fill_overlay($svgAbs, $fillColor, $strokeColor, $strokeWidth);
                            if ($colored && is_file($colored)) {
                                return [$svgRel, $colored];
                            }
                        }

                        if ($svgAbs && is_file($svgAbs)) {
                            return [$svgRel, $svgAbs];
                        }

                        // Palette-colored sibling variants
                        $accentKeys = ['accent', 'accent-dark', 'accent-medium', 'accent-darker', 'accent-darkest'];
                        foreach ($accentKeys as $k) {
                            if (!empty($palette[$k])) {
                                $hex = strtoupper(ltrim((string)$palette[$k], '#'));
                                $candRel = preg_replace('/\.svg$/i', '__fill-' . $hex . '.svg', $svgRel);
                                $candAbs = realpath($originalDir . '/' . $candRel);
                                if ($candAbs && is_file($candAbs)) {
                                    log_debug_msg("Using palette-colored SVG variant for DOCX: {$candRel}");
                                    return [$candRel, $candAbs];
                                }
                            }
                        }

                        return [$svgRel, $svgAbs]; // may be null
                    };

                    $parse_width_px = function ($attrs) {
                        if (empty($attrs['width'])) return null;
                        if (!preg_match('/^(\d+)(px)?$/i', trim($attrs['width']), $m)) return null;
                        return (int)$m[1];
                    };

                    $normalize_size = function ($attrs) {
                        $sizeTag = null;
                        $widthForCmd = null;
                        if (!empty($attrs['width'])) {
                            $w = $attrs['width'];
                            if (preg_match('/([0-9]+(?:\.[0-9]+)?)/', $w, $m)) {
                                $widthForCmd = (int)round((float)$m[1]);
                                $sizeTag = $widthForCmd . 'px';
                            }
                        }
                        return [$sizeTag, $widthForCmd];
                    };

                    $find_precolored_png = function ($svgRel, $attrs, $targetWidthPx = null) use ($originalDir, $normalize_hex, $palette, $parse_width_px) {
                        // Force regeneration of recolored PNGs; ignore any cached __fill-* variants
                        return [null, null];
                    };

                    // Preserve closed fenced examples during both SVG rewrite passes.
                    $fencedExamples = [];
                    $fencePrefix = '__HOAKIT_FENCED_' . bin2hex(random_bytes(16)) . '_';
                    $fenceLines = preg_split('/(\r\n|\n|\r)/', $contentForDocx, -1, PREG_SPLIT_DELIM_CAPTURE);
                    if ($fenceLines === false) {
                        throw new RuntimeException('Could not read fenced code examples during Word publishing.');
                    }
                    $fence = null;
                    for ($i = 0, $count = count($fenceLines); $i < $count; $i += 2) {
                        $body = $fenceLines[$i];
                        if ($fence !== null) {
                            for ($q = 0; $q < $fence['quotes']; $q++) {
                                if (!preg_match('/^ {0,3}>[ \t]?/', $body, $quote)) {
                                    $fence = null;
                                    break;
                                }
                                $body = substr($body, strlen($quote[0]));
                            }
                            if ($fence !== null && trim($body) !== '' && strspn($body, ' ') < $fence['indent']) {
                                $fence = null;
                            }
                            if ($fence !== null) {
                                if (preg_match('/^( *)(`{3,}|~{3,})(.*)$/', $body, $closing)
                                    && strlen($closing[1]) >= $fence['indent']
                                    && strlen($closing[1]) <= $fence['indent'] + 3
                                    && $closing[2][0] === $fence['marker'][0]
                                    && strlen($closing[2]) >= strlen($fence['marker'])
                                    && trim($closing[3]) === '') {
                                    for ($j = $fence['start']; $j <= $i; $j += 2) {
                                        $placeholder = $fencePrefix . count($fencedExamples) . '__';
                                        $fencedExamples[$placeholder] = $fenceLines[$j];
                                        $fenceLines[$j] = $placeholder;
                                    }
                                    $fence = null;
                                }
                                continue;
                            }
                        }
                        if (preg_match('/^((?: {0,3}>[ \t]?)*)( *)(?:([-+*]|\d{1,9}[.)])([ \t]+))?(`{3,}|~{3,})(.*)$/',
                            $fenceLines[$i], $opening)
                            && !($opening[5][0] === '`' && str_contains($opening[6], '`'))) {
                            $indent = strlen($opening[2]);
                            $fence = [
                                'start' => $i,
                                'marker' => $opening[5],
                                'quotes' => substr_count($opening[1], '>'),
                                'indent' => $opening[3] !== ''
                                    ? $indent + strlen($opening[3]) + strlen($opening[4])
                                    : ($indent >= 4 ? $indent : 0)
                            ];
                        }
                    }
                    $contentForDocx = implode('', $fenceLines);

                    // Convert markdown image links ![alt](path.svg)
                    $contentForDocx = preg_replace_callback(
                        '/!\[[^\]]*\]\((?:<([^<>]+\.svg)(#[^<>]+)?>|([^)]+\.svg)(#[^)]+)?)\)\s*(\{[^}]*\})?/i',
                        function ($m) use ($originalDir, &$svgMap, &$convertedAny, $rsvgBinary, $select_svg_source, $parse_attr_string, $find_precolored_png, $parse_width_px, $getDocxImageStage) {
                            $svgRel = $m[1] !== '' ? $m[1] : $m[3];
                            $anchor = $m[1] !== '' ? ($m[2] ?? '') : ($m[4] ?? '');
                            $attrStr = $m[5] ?? '';
                            $attrs = $parse_attr_string(trim($attrStr, '{} '));
                            [$svgRelUse, $svgAbs] = $select_svg_source($svgRel, $attrs);
                            if (!$svgAbs || !is_file($svgAbs)) {
                                log_verbose_msg("SVG not found for DOCX conversion: {$svgRel}");
                                return $m[0];
                            }
                            $targetWidth = $parse_width_px($attrs);
                            $svgKey = $svgAbs . "\0" . ($targetWidth ?? 'original');

                            // Prefer cached PNGs (size-aware), else generate larger if needed
                            [$prePng, $preSize] = $find_precolored_png($svgRelUse, $attrs, $targetWidth);
                            $pngRel = null;
                            $needGenerate = false;
                            $genWidth = $targetWidth ?: null;

                            if ($prePng) {
                                if ($targetWidth && $preSize && $preSize < $targetWidth) {
                                    $needGenerate = true; // too small; regenerate larger
                                    log_verbose_msg("Regenerating PNG larger for docx markdown image: requested {$targetWidth}px, cached {$preSize}px");
                                } else {
                                    $pngRel = $prePng;
                                }
                            } else {
                                $needGenerate = true;
                                if ($targetWidth) {
                                    log_verbose_msg("No cached PNG found for docx markdown image at {$targetWidth}px; generating");
                                }
                            }

                            if ($needGenerate) {
                                // Generate at 3x requested width (or default to requested if unknown)
                                if ($genWidth) {
                                    $genWidth = max($genWidth, (int)ceil($genWidth * 3));
                                }

                                if (!isset($svgMap[$svgKey])) {
                                    if ($rsvgBinary) {
                                        $pngRel = $getDocxImageStage() . '/image-' . bin2hex(random_bytes(16)) . '.png';
                                        $pngAbs = $pngRel;
                                        $cmd = escapeshellarg($rsvgBinary) . ' ' . escapeshellarg($svgAbs);
                                        if ($genWidth) {
                                            $cmd .= ' -w ' . (int)$genWidth;
                                        }
                                        $cmd .= ' -o ' . escapeshellarg($pngAbs);
                                        exec($cmd, $out, $ret);
                                        if ($ret === 0 && file_exists($pngAbs)) {
                                            $svgMap[$svgKey] = $pngRel;
                                            $convertedAny = true;
                                            log_debug_msg("Converted SVG to PNG for DOCX: {$svgRel} -> {$pngRel}" . ($genWidth ? " at width {$genWidth}px" : ""));
                                        } else {
                                            log_verbose_msg("Failed to convert SVG for DOCX: {$svgRel} (cmd exit {$ret})");
                                            $svgMap[$svgKey] = $svgRel; // fallback keep svg
                                        }
                                    } else {
                                        log_verbose_msg("DOCX prepass could not find or create PNG for {$svgRel}, leaving SVG reference");
                                        $svgMap[$svgKey] = $svgRel; // fallback keep svg
                                    }
                                }
                            } else {
                                $svgMap[$svgKey] = $pngRel;
                            }

                            $replacement = '![](<' . $svgMap[$svgKey] . $anchor . '>)';
                            // Preserve alt text if present
                            if (preg_match('/^!\[([^\]]*)\]/', $m[0], $am)) {
                                $replacement = '![' . ($am[1] ?? '') . '](<' . $svgMap[$svgKey] . $anchor . '>)';
                            }
                            // Re-append attrs if present (other attrs like width)
                            if (!empty($attrs)) {
                                $attrsStr = [];
                                foreach ($attrs as $k => $v) {
                                    $attrsStr[] = $k . '=' . $v;
                                }
                                if ($attrsStr) {
                                    $replacement .= '{' . implode(' ', $attrsStr) . '}';
                                }
                            }
                            return $replacement;
                        },
                        $contentForDocx
                    );

                    // Convert <img src="...svg">
                    $contentForDocx = preg_replace_callback(
                        '/<img\s+([^>]*?)src=["\"]([^"\"]+\.svg)([^>]*)>/i',
                        function ($m) use ($originalDir, &$svgMap, &$convertedAny, $rsvgBinary, $select_svg_source, $parse_attr_string, $find_precolored_png, $parse_width_px, $getDocxImageStage) {
                            $beforeAttrs = $m[1] ?? '';
                            $svgRel = $m[2];
                            $tailAttrs = $m[3] ?? '';
                            $attrs = $parse_attr_string($beforeAttrs . ' ' . $tailAttrs);
                            [$svgRelUse, $svgAbs] = $select_svg_source($svgRel, $attrs);
                            if (!$svgAbs || !is_file($svgAbs)) {
                                log_verbose_msg("SVG not found for DOCX conversion: {$svgRel}");
                                return $m[0];
                            }
                            $targetWidth = $parse_width_px($attrs);
                            $svgKey = $svgAbs . "\0" . ($targetWidth ?? 'original');

                            [$prePng, $preSize] = $find_precolored_png($svgRelUse, $attrs, $targetWidth);
                            $pngRel = null;
                            $needGenerate = false;
                            $genWidth = $targetWidth ?: null;

                            if ($prePng) {
                                if ($targetWidth && $preSize && $preSize < $targetWidth) {
                                    $needGenerate = true;
                                    log_verbose_msg("Regenerating PNG larger for docx <img>: requested {$targetWidth}px, cached {$preSize}px");
                                } else {
                                    $pngRel = $prePng;
                                }
                            } else {
                                $needGenerate = true;
                                if ($targetWidth) {
                                    log_verbose_msg("No cached PNG found for docx <img> at {$targetWidth}px; generating");
                                }
                            }

                            if ($needGenerate) {
                                if ($genWidth) {
                                    $genWidth = max($genWidth, (int)ceil($genWidth * 3));
                                }

                                if (!isset($svgMap[$svgKey])) {
                                    if ($rsvgBinary) {
                                        $pngRel = $getDocxImageStage() . '/image-' . bin2hex(random_bytes(16)) . '.png';
                                        $pngAbs = $pngRel;
                                        $cmd = escapeshellarg($rsvgBinary) . ' ' . escapeshellarg($svgAbs);
                                        if ($genWidth) {
                                            $cmd .= ' -w ' . (int)$genWidth;
                                        }
                                        $cmd .= ' -o ' . escapeshellarg($pngAbs);
                                        exec($cmd, $out, $ret);
                                        if ($ret === 0 && file_exists($pngAbs)) {
                                            $svgMap[$svgKey] = $pngRel;
                                            $convertedAny = true;
                                            log_debug_msg("Converted SVG to PNG for DOCX <img>: {$svgRel} -> {$pngRel}" . ($genWidth ? " at width {$genWidth}px" : ""));
                                        } else {
                                            log_verbose_msg("Failed to convert SVG for DOCX <img>: {$svgRel} (cmd exit {$ret})");
                                            $svgMap[$svgKey] = $svgRel;
                                        }
                                    } else {
                                        log_verbose_msg("DOCX prepass could not find or create PNG for {$svgRel}, leaving SVG reference");
                                        $svgMap[$svgKey] = $svgRel;
                                    }
                                }
                            } else {
                                $svgMap[$svgKey] = $pngRel;
                            }

                            return '<img src="' . $svgMap[$svgKey] . '"' . $tailAttrs . '>';
                        },
                        $contentForDocx
                    );

                    $contentForDocx = strtr($contentForDocx, $fencedExamples);

                    if ($convertedAny) {
                        // Ensure we write to a temporary file so original remains untouched
                        if (!$needsTemporaryFile) {
                            $needsTemporaryFile = true;
                            $safeBasename = preg_replace('/[ <>()|\\:&;#?*"]/', '_', basename($markdown_path_file));
                            $temporaryFile = dirname($markdown_path_file) . '/' . 'docx_svg_' . $safeBasename;
                            if (!copy($rInputPath, $temporaryFile)) {
                                log_verbose_msg("Failed to create DOCX SVG temp file: {$temporaryFile}");
                                $temporaryFile = $rInputPath; // fallback
                            } else {
                                $rInputPath = $temporaryFile;
                            }
                        }
                        if (file_put_contents($rInputPath, $contentForDocx) !== false) {
                            log_verbose_msg("Docx SVG prepass rewrote markdown to use PNG fallbacks");
                        } else {
                            log_verbose_msg("Docx SVG prepass failed to write updated markdown");
                        }
                    }
                }
                $gendocsBase = rtrim($path_gendocs_abs ?? '', '/');
                $referencePath = $gendocsBase ? $gendocsBase . '/templates/reference_template.dotx' : null;

                // Ensure lua filters are passed even when overriding output_format
                $luaFilters = ['--lua-filter=' . __DIR__ . '/../gendocs/lua_filters/inline-symbol.lua'];
                if ($gendocsBase && is_dir($gendocsBase)) {
                    $cand = [
                        $gendocsBase . '/lua_filters/place-image.lua',
                        $gendocsBase . '/lua_filters/makeup.lua',
                        $gendocsBase . '/lua_filters/sectionator.lua',
                        $gendocsBase . '/lua_filters/index.lua'
                    ];
                    foreach ($cand as $lf) {
                        if (file_exists($lf)) {
                            $luaFilters[] = "--lua-filter=" . $lf;
                        }
                    }
                }
                $pandocArgs = $luaFilters;
                $pandocArgs[] = $indexFeatureMetaArg;

                $selectedRef = null;
                if ($referencePath && file_exists($referencePath)) {
                    $selectedRef = $referencePath;
                    add_debug_output($response, "DOCX reference_template.dotx mtime=" . @filemtime($referencePath));
                } else {
                    add_debug_output($response, "DOCX reference template not found");
                }

                // If we have a selected reference and a palette, create a temp reference with patched theme colors
                $patchedRef = null;
                if ($selectedRef && !empty($palette['accent'])) {
                    $applyDocxPalette = function ($sourceDocx, $paletteVals, &$response) {
                        if (!file_exists($sourceDocx)) {
                            return null;
                        }

                        // Normalize hex values (strip #, uppercase)
                        $norm = function ($val) {
                            return strtoupper(ltrim((string)$val, '#'));
                        };

                        $map = [
                            'lt2'      => $paletteVals['accent-lightest'] ?? null,
                            'dk2'      => $paletteVals['accent'] ?? null,
                            'accent1'  => $paletteVals['accent-darkest'] ?? null,
                            'accent2'  => $paletteVals['accent-darker'] ?? null,
                            'accent3'  => $paletteVals['accent-dark'] ?? null,
                            'accent4'  => $paletteVals['accent-medium'] ?? null,
                            'accent5'  => $paletteVals['accent-light'] ?? null,
                            'accent6'  => $paletteVals['accent-lighter'] ?? null,
                            'hlink'    => $paletteVals['accent-dark'] ?? null,
                            'folHlink' => $paletteVals['accent-light'] ?? null
                        ];

                        // Log the palette being applied for debugging
                        add_debug_output(
                            $response,
                            'DOCX palette apply: ' . json_encode($map)
                        );
                        log_debug_msg('DOCX palette apply map=' . json_encode($map));

                        $tmp = tempnam(sys_get_temp_dir(), 'docx_palette_');
                        if ($tmp === false) {
                            return null;
                        }
                        $tmpPath = $tmp . '.dotx';
                        @unlink($tmpPath);
                        if (!copy($sourceDocx, $tmpPath)) {
                            return null;
                        }

                        $zip = new ZipArchive();
                        if ($zip->open($tmpPath) !== true) {
                            return null;
                        }

                        $themeXml = $zip->getFromName('word/theme/theme1.xml');
                        if ($themeXml === false) {
                            $zip->close();
                            return null;
                        }

                        $replacementCounts = [];

                        foreach ($map as $tag => $hex) {
                            if (empty($hex)) {
                                continue;
                            }
                            $hex = $norm($hex);
                            $count = 0;
                            // Replace <a:accentX><a:srgbClr val="..."/></a:accentX> allowing whitespace/newlines
                            $themeXml = preg_replace(
                                '/<a:' . $tag . '>\s*<a:srgbClr val="[A-Fa-f0-9]+"\/>\s*<\/a:' . $tag . '>/is',
                                '<a:' . $tag . '><a:srgbClr val="' . $hex . '"/></a:' . $tag . '>',
                                $themeXml,
                                1,
                                $count
                            );
                            $replacementCounts[$tag] = $count;
                        }

                        add_debug_output(
                            $response,
                            'DOCX palette replacements: ' . json_encode($replacementCounts)
                        );
                        log_debug_msg('DOCX palette replacements=' . json_encode($replacementCounts));

                        // Also patch common hardcoded legacy blue fallbacks in styles.xml to the new palette
                        $stylesXml = $zip->getFromName('word/styles.xml');
                        if ($stylesXml !== false) {
                            $styleReplaceMap = [
                                '2A5F93' => $norm($paletteVals['accent-dark'] ?? $paletteVals['accent'] ?? '2A5F93'),
                                '3069A6' => $norm($paletteVals['accent-medium'] ?? $paletteVals['accent'] ?? '3069A6'),
                                '162B46' => $norm($paletteVals['accent-darkest'] ?? $paletteVals['accent'] ?? '162B46'),
                                '598DC2' => $norm($paletteVals['accent-light'] ?? $paletteVals['accent'] ?? '598DC2'),
                            ];
                            $styleCounts = [];
                            foreach ($styleReplaceMap as $oldHex => $newHex) {
                                $count = 0;
                                $stylesXml = preg_replace(
                                    '/\b' . $oldHex . '\b/i',
                                    $newHex,
                                    $stylesXml,
                                    -1,
                                    $count
                                );
                                $styleCounts[$oldHex] = $count;
                            }
                            $stylesDom = new DOMDocument();
                            if (!$stylesDom->loadXML($stylesXml, LIBXML_NONET)) {
                                throw new RuntimeException('Cannot apply the Word palette: reference styles are invalid.');
                            }
                            $styleXPath = new DOMXPath($stylesDom);
                            $styleXPath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
                            $wordNs = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
                            foreach (['Heading1', 'Title', 'Subtitle', 'Header', 'Footer'] as $styleId) {
                                $nodes = $styleXPath->query('/w:styles/w:style[@w:styleId="' . $styleId
                                    . '"]/w:rPr/w:color | /w:styles/w:style[@w:styleId="' . $styleId . '"]/w:pPr/w:pBdr/*');
                                foreach ($nodes as $node) {
                                    $theme = $node->getAttributeNS($wordNs, 'themeColor');
                                    if (!empty($map[$theme])) {
                                        $attribute = $node->localName === 'color' ? 'val' : 'color';
                                        $node->setAttributeNS($wordNs, 'w:' . $attribute, $norm($map[$theme]));
                                    }
                                }
                            }
                            $stylesXml = $stylesDom->saveXML();
                            $zip->addFromString('word/styles.xml', $stylesXml);
                            add_debug_output($response, 'DOCX styles fallback replacements: ' . json_encode($styleCounts));
                            log_debug_msg('DOCX styles fallback replacements=' . json_encode($styleCounts));
                        }

                        $zip->addFromString('word/theme/theme1.xml', $themeXml);
                        $zip->close();
                        add_debug_output($response, "DOCX patched reference_docx created: " . basename($tmpPath));
                        return $tmpPath;
                    };

                    $patchedRef = $applyDocxPalette($selectedRef, $palette, $response);
                }

                if ($patchedRef) {
                    $selectedRef = $patchedRef;
                }

                // DOCX-specific metadata suppression: avoid propagating author fields
                // into Word footer/header fields that resolve from document properties.
                $docxPandocArgs = $pandocArgs;
                array_unshift($docxPandocArgs, $chapterLinkFilterArg);
                $docxPandocArgs[] = '--metadata=author=';
                $docxPandocArgs[] = '--metadata=author-meta=';
                if ($coverMeta['enabled'] === false) {
                    $docxPandocArgs[] = '--lua-filter=' . dirname(__DIR__) . '/gendocs/lua_filters/word-body-boundary.lua';
                }
                if (!empty($docxCoverTitleBlockFilter)) {
                    $docxPandocArgs[] = '--lua-filter=' . $docxCoverTitleBlockFilter;
                }
                $pandocArgsList = "c('" . implode("','", array_map("addslashes", $docxPandocArgs)) . "', hoa_toc_metadata)";

                if ($selectedRef) {
                    log_verbose_msg("Using DOCX reference_docx: " . $selectedRef);
                    add_debug_output($response, "DOCX using reference_docx=" . $selectedRef);
                    $rExpression = sprintf(
                        "tryCatch({\n                rmarkdown::render('%s', output_format = rmarkdown::word_document(reference_docx = '%s', toc = hoa_toc, toc_depth = hoa_toc_depth, pandoc_args = %s))\n            }, error = function(e) {\n                tryCatch({\n                    err_msg <- if(is.character(e\$message)) e\$message else paste('Error:', as.character(e))\n                    cat('CONVERSION ERROR:', err_msg, '\\n')\n                }, error = function(nested_error) {\n                    cat('CONVERSION ERROR: Failed to process document. Check YAML structure.\\n')\n                })\n                quit(status = 1)\n            })",
                        $rInputPath,
                        $selectedRef,
                        $pandocArgsList
                    );
                } else {
                    log_verbose_msg("No DOCX reference template found; rendering without reference_docx");
                    $response['debug_output'][] = "DOCX rendering without reference_docx";
                    $rExpression = sprintf(
                        "tryCatch({\n                rmarkdown::render('%s', output_format = rmarkdown::word_document(toc = hoa_toc, toc_depth = hoa_toc_depth, pandoc_args = %s))\n            }, error = function(e) {\n                tryCatch({\n                    err_msg <- if(is.character(e\$message)) e\$message else paste('Error:', as.character(e))\n                    cat('CONVERSION ERROR:', err_msg, '\\n')\n                }, error = function(nested_error) {\n                    cat('CONVERSION ERROR: Failed to process document. Check YAML structure.\\n')\n                })\n                quit(status = 1)\n            })",
                        $rInputPath,
                        $pandocArgsList
                    );
                }
            } elseif ($format === 'html_document') {
                // For HTML with special YAML configuration (like toc_float), use YAML front matter
                if ($isProof) {
                    $rExpression = sprintf(
                        "tryCatch({
                    rmarkdown::render('%s', output_format = 'html_document', output_options = list(
                        self_contained = FALSE,
                        pandoc_args = chapter_link_args,
                        toc = TRUE,
                        toc_float = list(collapsed = FALSE, smooth_scroll = TRUE)
                    ))
                }, error = function(e) {
                    # More robust error handling with better pattern matching
                    tryCatch({
                        err_msg <- if(is.character(e\$message)) e\$message else paste('Error:', as.character(e))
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
                    rmarkdown::render('%s', output_format = 'html_document', output_options = c(
                        list(self_contained = FALSE, pandoc_args = chapter_link_args, toc = hoa_toc),
                        if (!hoa_toc) list(toc_float = FALSE) else list()
                    ))
                }, error = function(e) {
                    # More robust error handling with better pattern matching
                    tryCatch({
                        err_msg <- if(is.character(e\$message)) e\$message else paste('Error:', as.character(e))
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
                rmarkdown::render('%s', output_format = '%s', output_options = list(pandoc_args = chapter_link_args))
            }, error = function(e) {
                # More robust error handling with better pattern matching
                tryCatch({
                    err_msg <- if(is.character(e\$message)) e\$message else paste('Error:', as.character(e))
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

        // Preserve format-specific YAML filters, with chapter links resolved before
        // formatting filters alter heading text.
        $htmlSymbolArg = $format === 'html_document'
            ? ', ' . json_encode('--lua-filter=' . dirname(__DIR__) . '/gendocs/lua_filters/inline-symbol.lua', JSON_UNESCAPED_SLASHES)
            : '';
        $symbolYamlDedup = $format === 'html_document'
            ? 'symbol_filter_path <- normalizePath('
                . json_encode(dirname(__DIR__) . '/gendocs/lua_filters/inline-symbol.lua', JSON_UNESCAPED_SLASHES)
                . ', winslash = "/", mustWork = FALSE)' . "\n"
                . 'symbol_input_dir <- dirname(normalizePath(' . json_encode($rInputPath, JSON_UNESCAPED_SLASHES)
                . ', winslash = "/", mustWork = TRUE))' . "\n"
                . 'is_injected_symbol_filter <- function(path) {' . "\n"
                . '  path <- path.expand(path)' . "\n"
                . '  if (!grepl("^(/|[A-Za-z]:[/\\\\\\\\])", path)) path <- file.path(symbol_input_dir, path)' . "\n"
                . '  identical(normalizePath(path, winslash = "/", mustWork = FALSE), symbol_filter_path)' . "\n"
                . '}' . "\n"
                . 'keep <- rep(TRUE, length(chapter_link_yaml_args))' . "\n"
                . 'i <- 1L' . "\n"
                . 'while (i <= length(chapter_link_yaml_args)) {' . "\n"
                . '  arg <- chapter_link_yaml_args[[i]]' . "\n"
                . '  if (startsWith(arg, "--lua-filter=") && is_injected_symbol_filter(substring(arg, 14L))) {' . "\n"
                . '    keep[[i]] <- FALSE' . "\n"
                . '  } else if (arg %in% c("--lua-filter", "-L") && i < length(chapter_link_yaml_args)) {' . "\n"
                . '    if (is_injected_symbol_filter(chapter_link_yaml_args[[i + 1L]])) keep[c(i, i + 1L)] <- FALSE' . "\n"
                . '    i <- i + 1L' . "\n"
                . '  } else if (startsWith(arg, "-L") && nchar(arg) > 2L && is_injected_symbol_filter(substring(arg, 3L))) {' . "\n"
                . '    keep[[i]] <- FALSE' . "\n"
                . '  }' . "\n"
                . '  i <- i + 1L' . "\n"
                . '}' . "\n"
                . 'chapter_link_yaml_args <- chapter_link_yaml_args[keep]' . "\n"
            : '';
        $rTocSetup = 'chapter_link_yaml <- rmarkdown:::yaml_front_matter('
            . json_encode($rInputPath, JSON_UNESCAPED_SLASHES) . ')' . "\n"
            . 'chapter_link_output <- if (is.list(chapter_link_yaml$output)) chapter_link_yaml$output[['
            . json_encode($format) . ']] else NULL' . "\n"
            . 'hoa_toc <- if (is.list(chapter_link_output) && !is.null(chapter_link_output$toc)) chapter_link_output$toc else chapter_link_yaml$toc' . "\n"
            . 'if (is.null(hoa_toc)) hoa_toc <- TRUE' . "\n"
            . 'if (is.character(hoa_toc) && length(hoa_toc) == 1L && tolower(hoa_toc) %in% c("true", "false")) hoa_toc <- tolower(hoa_toc) == "true"' . "\n"
            . 'if (!is.logical(hoa_toc) || length(hoa_toc) != 1L || is.na(hoa_toc)) stop("Invalid table of contents setting in YAML")' . "\n"
            . ($isProof && $format === 'html_document' ? 'hoa_toc <- TRUE' . "\n" : '')
            . 'hoa_toc_depth <- if (is.list(chapter_link_output) && !is.null(chapter_link_output$toc_depth)) chapter_link_output$toc_depth else chapter_link_yaml$toc_depth' . "\n"
            . 'if (is.null(hoa_toc_depth)) hoa_toc_depth <- 3' . "\n"
            . 'hoa_toc_metadata <- paste0("--metadata=toc=", tolower(as.character(hoa_toc)))' . "\n";
        $rExpression = $rTocSetup
            . 'chapter_link_yaml_args <- c(unlist(chapter_link_yaml$pandoc_args), '
            . 'if (is.list(chapter_link_output)) unlist(chapter_link_output$pandoc_args) else NULL)' . "\n"
            . $symbolYamlDedup
            . 'chapter_link_args <- c(' . json_encode($chapterLinkFilterArg, JSON_UNESCAPED_SLASHES) . $htmlSymbolArg
            . ', chapter_link_yaml_args, hoa_toc_metadata)' . "\n"
            . $rExpression;
        $escapedRExpression = escapeshellarg($rExpression);
        $command = $rExecutablePath . " -e " . $escapedRExpression;
    } elseif ($engine === 'pandoc') {
        // Use Pandoc directly for formats like epub, plain, rtf, etc.
        $pandocExecutablePath = PANDOC_BIN;

        $inputFileName = basename($markdown_path_file);
        $escapedInputFileName = escapeshellarg($inputFileName);
        $outputFileName = pathinfo($markdown_path_file, PATHINFO_FILENAME) . '.' . $outputFileExtension;
        $escapedOutputFileName = escapeshellarg($outputFileName);
        $command = $pandocExecutablePath . " " . $escapedInputFileName . " -o " . $escapedOutputFileName . " -t " . $format
            . ' ' . escapeshellarg($chapterLinkFilterArg);
    } else {
        $response['message'] = "Unsupported engine: $engine";
        if (ob_get_length()) {
            ob_clean();
        }
        header('Content-Type: application/json');
        echo json_encode($response);
        exit;
    }

    log_verbose_msg("Command to execute: " . $command);

    $exec_output = [];
    $return_var = -1;

    // Put the configured TeX (TEX_BIN_DIR in config.php; TinyTeX preferred) first on PATH
    useConfiguredTex();
    log_debug_msg("[ENV] TeX bin folder: " . (TEX_BIN_DIR ?: 'none found'));

    // Change to the directory of the input file so relative paths work
    $original_dir = getcwd();
    chdir(dirname($markdown_path_file));
    // Prepare environment for PDF conversion if needed
    if ($format == "pdf_document" || $outputFileExtension == "pdf") {
        $pdf_prep_start = microtime(true);
        log_debug_msg("[PDF-PREP] Starting PDF environment preparation at " . date('Y-m-d H:i:s.u'));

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
                log_debug_msg("[NORMALIZE] Replaced literal \\n escapes in: $path");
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
            log_debug_msg("[YAML-CHECK] Checking YAML for PDF compatibility");
            $yaml = $matches[1];
            $needsFix = false;

            // Fix common YAML issues for LaTeX
            if (strpos($yaml, '\_--\_') !== false) {
                $yaml = str_replace('\_--\_', '\\textendash{}', $yaml);
                $needsFix = true;
                log_debug_msg("[YAML-FIX] Applied LaTeX dash fix");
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
        log_debug_msg("[TIMEOUT] Set PDF timeout to {$pdf_timeout} seconds");

        // File stability delay before conversion
        $pre_delay = $publish_config['timeout_config']['file_stability_delay_pre'] ?? 500000;
        log_debug_msg("[DELAY] Starting file stability delay ({$pre_delay} μs)");
        usleep($pre_delay);

        $pdf_prep_end = microtime(true);
        $pdf_prep_duration = ($pdf_prep_end - $pdf_prep_start) * 1000;
        log_debug_msg("[PDF-PREP] Completed in {$pdf_prep_duration}ms");
    }

    // Set timeout for all conversions (not just PDF) - template processing can be time-intensive
    global $publish_config;
    $conversion_timeout = $publish_config['timeout_config']['template_conversion_timeout'] ?? 90;
    set_time_limit($conversion_timeout);
    log_debug_msg("[TIMEOUT] Set conversion timeout to {$conversion_timeout} seconds for {$outputFormatKey} format");

    // Execute the command with enhanced timing
    $exec_start = microtime(true);
    log_verbose_msg("[EXEC-START] Executing command at " . date('Y-m-d H:i:s.u') . ": " . $command);

    if ($coverOnlyPdf) {
        try {
            $coverOnlyOutput = dirname($markdown_path_file) . '/' . pathinfo($markdown_path_file, PATHINFO_FILENAME) . '.pdf';
            if (!empty($coverBack)) {
                write_cover_pages_pdf($coverMeta, $coverBack, dirname($originalInputPath), null, $coverOnlyOutput);
            } else {
                write_cover_only_pdf($coverMeta, dirname($originalInputPath), $coverOnlyOutput);
            }
            $exec_output[] = 'Published the cover as the entire PDF because the document body is empty.';
            $return_var = 0;
        } catch (RuntimeException $e) {
            $coverOnlyError = $e->getMessage();
            $exec_output[] = 'CONVERSION ERROR: ' . $coverOnlyError;
            $return_var = 1;
            cover_log('Cover-only PDF failed: ' . $coverOnlyError);
        }
    } else {
        exec($command . ' 2>&1', $exec_output, $return_var);
    }
    chdir($original_dir);

    // Log full exec output when debugging to capture pandoc/lua-filter stderr
    if (!empty($debug) && !empty($exec_output)) {
        foreach ($exec_output as $line) {
            log_debug_msg("[EXEC-OUTPUT] " . $line);
        }
    }

    $exec_end = microtime(true);
    $exec_duration = ($exec_end - $exec_start) * 1000;
    log_verbose_msg("[EXEC-END] Command completed in {$exec_duration}ms with return code: $return_var");

    // Post-conversion filesystem stability delay
    $post_delay = $publish_config['timeout_config']['file_stability_delay_post'] ?? 1000000;
    log_debug_msg("[DELAY] Starting filesystem stability delay ({$post_delay} μs)");
    usleep($post_delay);
    log_debug_msg("[DELAY] Filesystem delay completed");

    $response['debug_output'] = array_merge($response['debug_output'], $exec_output);

    // If the tool reported failure but the output file actually exists, treat as warn-only
    if ($return_var !== 0 && !$coverOnlyPdf && $outputFileExtension !== 'pdf'
        && $format !== 'pdf_document' && !isInlineSymbolConversionFailure($exec_output)
        && !isMarkdownStyleConversionFailure($exec_output)) {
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
            log_verbose_msg("[WARN] Command returned {$return_var} but output file exists: {$foundOutput}; treating as success with warnings");
            $return_var = 0; // Allow downstream success handling
        }
    }

    // Add PDF-specific recovery for failed conversions with enhanced diagnostics
    if (($format == "pdf_document" || $outputFileExtension == "pdf") && $return_var !== 0 && !$coverOnlyPdf) {
        $recovery_start = microtime(true);
        log_verbose_msg("[RECOVERY-START] PDF conversion failed (code: $return_var), analyzing error and attempting recovery");

        // Look for specific errors in output
        $errorMessage = implode("\n", $exec_output);
        $latex_error = false;
        $yaml_error = false;

        // Enhanced error pattern detection
        if (
            strpos($errorMessage, "LaTeX Error") !== false ||
            strpos($errorMessage, "LaTeX failed to compile") !== false ||
            strpos($errorMessage, "Fatal error") !== false ||
            strpos($errorMessage, "Emergency stop") !== false ||
            strpos($errorMessage, "pdflatex") !== false
        ) {
            $latex_error = true;
            log_verbose_msg("[ERROR-TYPE] Detected LaTeX engine error");
        }

        if (strpos($errorMessage, "YAML") !== false || strpos($errorMessage, "yaml") !== false) {
            $yaml_error = true;
            log_verbose_msg("[ERROR-TYPE] Detected YAML parsing error");
        }

        // Try alternate LaTeX engine as recovery strategy
        if (($latex_error || $yaml_error) && !isInlineSymbolConversionFailure($exec_output)
            && !isMarkdownStyleConversionFailure($exec_output)) {
            log_verbose_msg("[RECOVERY-ATTEMPT] Starting XeLaTeX engine recovery");

            // Create a recovery R expression using XeLaTeX with proper working directory
            $recoveryExpression = sprintf(
                "tryCatch({
                # Set working directory to ORIGINAL document location for recovery
                setwd('%s')
                cat('[RECOVERY] Working directory set to:', getwd(), '\\n')
                
                source(%s)
                source(%s)
                renderMarkdownStylePdf('%s',
                                 rmarkdown::pdf_document(
                                     keep_tex = %s,
                                     toc = hoa_toc,
                                     toc_depth = hoa_toc_depth,
                                     template = '%s',
                                     includes = rmarkdown::includes(in_header = '%s'),
                                     latex_engine = 'xelatex',
                                     pandoc_args = c(%s, '--pdf-engine-opt=-shell-escape', '--lua-filter=../../../../gendocs/lua_filters/place-image.lua', '--lua-filter=../../../../gendocs/lua_filters/makeup.lua', %s, %s, %s, '--lua-filter=../../../../gendocs/lua_filters/sectionator.lua', '--lua-filter=../../../../gendocs/lua_filters/index.lua', %s, hoa_toc_metadata)
                                 ), %s, validateSandwichPdf, %s)
            }, error = function(e) {
                cat('RECOVERY ERROR:', e\$message, '\\n')
                quit(status = 1)
            })",
                $workingDirectory,  // Use same working directory as main conversion
                json_encode($pdfStyleRenderer, JSON_UNESCAPED_SLASHES),
                json_encode($pdfStyleValidator, JSON_UNESCAPED_SLASHES),
                $rInputPath,
                $keepTexR,
                $templatePath,
                $pdfHeaderInclude,
                json_encode($chapterLinkFilterArg, JSON_UNESCAPED_SLASHES),
                json_encode($pdfSymbolFilterArg, JSON_UNESCAPED_SLASHES),
                json_encode($pdfSymbolHeaderArg, JSON_UNESCAPED_SLASHES),
                json_encode($pdfStyleHeaderArg, JSON_UNESCAPED_SLASHES),
                json_encode($indexFeatureMetaArg, JSON_UNESCAPED_SLASHES),
                $keepTexR,
                json_encode($pdfStyleFonts, JSON_UNESCAPED_SLASHES)
            );

            $escapedRecoveryExpression = escapeshellarg($rTocSetup . $recoveryExpression);
            $recoveryCommand = $rExecutablePath . " -e " . $escapedRecoveryExpression;

            // Execute recovery command with enhanced timing
            $recovery_output = [];
            $recovery_status = -1;
            $recovery_exec_start = microtime(true);

            log_verbose_msg("[RECOVERY-EXEC] Executing XeLaTeX recovery at " . date('Y-m-d H:i:s.u') . ": " . $recoveryCommand);
            // Note: Working directory is handled within R expression for recovery as well
            exec($recoveryCommand . ' 2>&1', $recovery_output, $recovery_status);
            $response['debug_output'] = array_merge($response['debug_output'], $recovery_output);

            $recovery_exec_end = microtime(true);
            $recovery_exec_duration = ($recovery_exec_end - $recovery_exec_start) * 1000;

            // Check if recovery was successful
            if ($recovery_status === 0) {
                $recovery_end = microtime(true);
                $total_recovery_duration = ($recovery_end - $recovery_start) * 1000;
                log_verbose_msg("[RECOVERY-SUCCESS] XeLaTeX recovery successful in {$recovery_exec_duration}ms (total recovery: {$total_recovery_duration}ms)");
                $return_var = 0; // Consider the operation successful
                $exec_output = array_merge($exec_output, ["[RECOVERY: Successfully converted using XeLaTeX engine in {$recovery_exec_duration}ms]"]);
                $response['message'] = "PDF generated using XeLaTeX (recovery mode in {$total_recovery_duration}ms).";
            } else {
                $recovery_end = microtime(true);
                $total_recovery_duration = ($recovery_end - $recovery_start) * 1000;
                log_verbose_msg("[RECOVERY-FAILED] XeLaTeX recovery failed in {$recovery_exec_duration}ms (total recovery: {$total_recovery_duration}ms) with code: $recovery_status");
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
        if ($needsTemporaryFile && !$coverOnlyPdf) {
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
                    log_debug_msg("Output file already has correct name, skipping rename: '$actualOutputPath'");
                } elseif (rename($tempOutputPath, $actualOutputPath)) {
                    log_verbose_msg("Moved temporary output '$tempOutputPath' to '$actualOutputPath'");

                    // Also rename the companion _files directory if it exists (applies to author mode too)
                    $tempOutputBasename = pathinfo($tempOutputPath, PATHINFO_FILENAME);
                    $actualOutputBasename = pathinfo($actualOutputPath, PATHINFO_FILENAME);
                    $tempFilesDir = dirname($tempOutputPath) . '/' . $tempOutputBasename . '_files';
                    $actualFilesDir = dirname($actualOutputPath) . '/' . $actualOutputBasename . '_files';

                    if (is_dir($tempFilesDir)) {
                        // Check if the source and destination directories are the same
                        if (realpath($tempFilesDir) === realpath($actualFilesDir)) {
                            log_verbose_msg("Companion directory already has correct name, skipping rename: '$actualFilesDir'");
                        } elseif (!is_dir($actualFilesDir)) {
                            if (rename($tempFilesDir, $actualFilesDir)) {
                                log_verbose_msg("Moved companion directory '$tempFilesDir' to '$actualFilesDir'");
                            } else {
                                log_debug_msg("Failed to move companion directory from '$tempFilesDir' to '$actualFilesDir'");
                            }
                        } else {
                            log_debug_msg("Target companion directory already exists, skipping rename: '$actualFilesDir'");
                        }
                    }
                } else {
                    log_debug_msg("Failed to move temporary output from '$tempOutputPath' to '$actualOutputPath'");
                }
            } else {
                log_debug_msg("Expected temporary output file not found: $tempOutputPath");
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
                // RMarkdown may have written with hyphens instead of spaces.
                $hyphenHtmlPath = dirname($markdown_path_file) . '/' . $baseNameWithHyphens . '.' . $outputFileExtension;
                // Previously: !file_exists($htmlFilePath) && file_exists($hyphenHtmlPath).
                // The later filename restoration prefers the hyphenated output even when
                // an older spaced output exists, so post-process that same file.
                if ($hyphenHtmlPath !== $htmlFilePath && file_exists($hyphenHtmlPath)) {
                    $htmlFilePath = $hyphenHtmlPath;
                    $actualOutputFileName = basename($hyphenHtmlPath);
                }
                // Path to the CSS file using config variable
                global $path_css_folder_abs;
                $cssFilePath = $path_css_folder_abs . "mdstyles.css";


                log_debug_msg("Adding CSS to HTML file: " . $htmlFilePath);
                log_debug_msg("CSS file path: " . $cssFilePath);

                if (file_exists($htmlFilePath) && file_exists($cssFilePath)) {
                    // Read the HTML content
                    $htmlContent = file_get_contents($htmlFilePath);
                    // Read the CSS content
                    $cssContent = file_get_contents($cssFilePath);

                    if ($htmlContent !== false && $cssContent !== false) {
                        log_debug_msg("Successfully read HTML and CSS files");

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

                        $yamlCandidates = array_merge(
                            glob(dirname($markdown_path_file) . '/*_YAML.yaml'),
                            glob(dirname($markdown_path_file) . '/*_YAML.txt')
                        );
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
                        $styleTag = "<style>\n" . $cssVars . $cssContent . "\n" . $enhancedTocCss . "\n";

                        // Cover CSS (HTML only): full-bleed first page with page break after
                        $coverCss = "#cover-page, #cover-back-page { margin: 0; padding: 0; }\n"
                            . "#cover-page img, #cover-page object, #cover-back-page img { display: block; width: 100%; height: auto; margin: 0; padding: 0; }\n"
                            . "@media screen { #cover-page + #cover-back-page { margin-top: 1em; } }\n"
                            . "@media print { #cover-page, #cover-back-page { page-break-after: always; } body { margin: 0; } }\n";
                        $styleTag .= $coverCss . "</style>";

                        // Prepend cover (HTML only)
                        if ($format === 'html_document') {
                            $coverEnabled = ($coverMeta['enabled'] === null) ? true : $coverMeta['enabled'];
                            $docDir = dirname($markdown_path_file);
                            $coverSrc = null;
                            $coverChoice = null;
                            if ($coverEnabled) {
                                $jpgPath = resolve_cover_path_for_html($coverMeta['output_jpg'], $docDir);
                                $svgSource = $coverOnlyHtml ? $coverOnlyHtmlSvg : resolve_cover_svg_for_html($coverMeta, $docDir);
                                $pngPath = resolve_cover_path_for_html($coverMeta['output_png'], $docDir);
                                if ($svgSource) {
                                    $coverChoice = 'svg';
                                    $coverSrc = $svgSource;
                                } elseif ($jpgPath) {
                                    $coverChoice = 'jpg';
                                    $coverSrc = (strpos($coverMeta['output_jpg'] ?? '', 'http') === 0) ? ($coverMeta['output_jpg']) : ltrim(str_replace($docDir . '/', '', $jpgPath), '/');
                                } elseif ($pngPath) {
                                    $coverChoice = 'png';
                                    $coverSrc = (strpos($coverMeta['output_png'] ?? '', 'http') === 0) ? ($coverMeta['output_png']) : ltrim(str_replace($docDir . '/', '', $pngPath), '/');
                                }

                                if ($coverSrc) {
                                    if (strpos($htmlContent, 'id="cover-page"') !== false) {
                                        cover_log('HTML cover block already present; skipping additional injection.');
                                    } else {
                                        // Remove legacy markdown-included cover image paragraph to avoid duplicate covers in HTML.
                                        $htmlContent = preg_replace('/<p>\s*<img[^>]*(cover-example|cover[_\- ]?example|cover-example-\d+)[^>]*>\s*<\/p>/i', '', $htmlContent, 1);
                                        $coverHtml = '<div id="cover-page"><img src="' . htmlspecialchars($coverSrc, ENT_QUOTES) . '" alt="Cover" /></div>';
                                        if ($coverBackHtmlSvg) {
                                            $coverHtml .= '<div id="cover-back-page"><img src="' . htmlspecialchars($coverBackHtmlSvg, ENT_QUOTES) . '" alt="Cover back" /></div>';
                                        }
                                        // Insert cover immediately after <body>
                                        $htmlContent = preg_replace('/(<body[^>]*>)/i', '$1' . $coverHtml, $htmlContent, 1);
                                        cover_log('HTML cover injected using ' . $coverChoice . ' asset: ' . ($coverChoice === 'svg' ? 'embedded SVG' : $coverSrc));
                                    }
                                } else {
                                    cover_log('HTML cover skipped (no cover asset resolved)');
                                }
                            } else {
                                cover_log('HTML cover disabled by cover_enabled flag');
                            }
                        }

                        // Find where to insert content - only add return button if it exists
                        if ($returnButtonHTML && strpos($htmlContent, '<body') !== false) {
                            // Insert return button after opening body tag
                            $htmlContent = preg_replace('/(<body[^>]*>)/', '$1' . $returnButtonHTML, $htmlContent);
                        }
                        usleep($publish_config['timeout_config']['file_stability_delay_post'] ?? 500000); // File settling delay

                        // Insert CSS into the head
                        if (strpos($htmlContent, '</head>') !== false) {
                            $htmlContent = str_replace('</head>', $styleTag . '</head>', $htmlContent);

                            // Add floating TOC initialization if toc_float is enabled, proof mode, or a TOC exists in HTML
                            $htmlHasToc = (strpos($htmlContent, 'id="TOC"') !== false);
                            if (($format === 'html_document' && $htmlHasToc) ||
                                ($format === 'html_document' && $yamlFrontMatter && isset($yamlFrontMatter['output']['html_document']['toc_float'])) ||
                                $isProof
                            ) {

                                log_debug_msg("Starting floating TOC injection" . ($isProof ? " (Proof mode)" : ""));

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
                                    log_debug_msg("Floating TOC script injected successfully");
                                } else {
                                    log_verbose_msg("No </body> tag found for TOC injection");
                                }
                            } else {
                                log_verbose_msg("TOC injection skipped - toc_float not detected");
                            }

                            usleep($publish_config['timeout_config']['file_stability_delay_post'] ?? 500000); // File settling delay

                            // Write the modified content back to the file
                            if (file_put_contents($htmlFilePath, $htmlContent) !== false) {
                                log_debug_msg("Successfully embedded CSS and Return button in HTML file");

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

            $desiredOutputPath = dirname($markdown_path_file) . '/' . $baseNameWithSpaces . '.' . $outputFileExtension;

            // Handle palette_-prefixed outputs first (created during palette patching for PDF)
            $paletteOutputPathSpaces = dirname($markdown_path_file) . '/palette_' . $baseNameWithSpaces . '.' . $outputFileExtension;
            $paletteOutputPathHyphens = dirname($markdown_path_file) . '/palette_' . $baseNameWithHyphens . '.' . $outputFileExtension;
            $paletteRenamed = false;
            if (!$coverOnlyPdf && file_exists($paletteOutputPathSpaces)) {
                if (rename($paletteOutputPathSpaces, $desiredOutputPath)) {
                    log_verbose_msg("Renamed palette-prefixed output to " . basename($desiredOutputPath));
                    $actualOutputFileName = basename($desiredOutputPath);
                    $paletteRenamed = true;
                } else {
                    log_debug_msg("Failed to rename palette output " . $paletteOutputPathSpaces . " to " . $desiredOutputPath);
                }
            } elseif (!$coverOnlyPdf && file_exists($paletteOutputPathHyphens)) {
                if (rename($paletteOutputPathHyphens, $desiredOutputPath)) {
                    log_verbose_msg("Renamed hyphenated palette output to " . basename($desiredOutputPath));
                    $actualOutputFileName = basename($desiredOutputPath);
                    $paletteRenamed = true;
                } else {
                    log_debug_msg("Failed to rename palette output " . $paletteOutputPathHyphens . " to " . $desiredOutputPath);
                }
            }

            // Handle hyphenated outputs (spaces -> hyphens) as before
            if (!$coverOnlyPdf && $baseNameWithSpaces !== $baseNameWithHyphens) {
                $hyphenatedOutputFileName = $baseNameWithHyphens . '.' . $outputFileExtension;
                $hyphenatedOutputPath = dirname($markdown_path_file) . '/' . $hyphenatedOutputFileName;

                log_debug_msg("Checking for hyphenated file: " . $hyphenatedOutputPath);

                if (file_exists($hyphenatedOutputPath)) {
                    // Rename the file to restore spaces
                    if (!isset($actualOutputPath) || !$actualOutputPath) {
                        $actualOutputPath = $desiredOutputPath;
                    }
                    if (rename($hyphenatedOutputPath, $desiredOutputPath)) {
                        log_verbose_msg("Successfully renamed " . $hyphenatedOutputFileName . " to " . basename($desiredOutputPath));
                        $actualOutputFileName = $baseNameWithSpaces . '.' . $outputFileExtension;
                        $actualOutputPath = $desiredOutputPath;
                        $response['message'] .= ' Output filename restored to preserve spaces.';
                    } else {
                        log_debug_msg("Failed to rename " . $hyphenatedOutputPath . " to " . $desiredOutputPath);
                        $actualOutputFileName = $hyphenatedOutputFileName; // Keep the hyphenated version
                        $actualOutputPath = $hyphenatedOutputPath;
                        $response['message'] .= ' Note: Output filename contains hyphens instead of spaces.';
                    }
                }
            }

            // Prepend cover PDF when requested (PDF outputs only)
            if ($outputFileExtension === 'pdf' && !$coverOnlyPdf) {
                $finalPdfPath = dirname($markdown_path_file) . '/' . ($actualOutputFileName ?? ($baseNameWithSpaces . '.' . $outputFileExtension));
                $actualOutputPath = $finalPdfPath;
                $docDir = dirname($originalInputPath);
                $coverEnabled = ($coverMeta['enabled'] === null) ? true : $coverMeta['enabled'];
                cover_log('Cover prepend check: enabled=' . ($coverEnabled ? 'true' : 'false') . ' finalPdf=' . (file_exists($finalPdfPath) ? 'exists' : 'missing') . ' path=' . $finalPdfPath);
                if ($coverEnabled && file_exists($finalPdfPath)) {
                    if ($coverBack) {
                        try {
                            write_cover_pages_pdf($coverMeta, $coverBack, $docDir, $finalPdfPath, $finalPdfPath);
                            cover_log('Front and back prepended successfully.');
                        } catch (RuntimeException $error) {
                            $coverPagesError = $error->getMessage();
                            cover_log('Two-page cover assembly failed: ' . $coverPagesError);
                        }
                    } else {
                        try {
                            $coverPdfInfo = resolve_cover_pdf_for_prepend($coverMeta, $docDir);
                            $coverPdf = $coverPdfInfo['path'] ?? null;
                            cover_log('Resolved cover prepend PDF path: ' . ($coverPdf ?: 'none'));
                            $merged = false;
                            if ($coverPdf) {
                                $merged = merge_cover_pdf($coverPdf, $finalPdfPath);
                            }
                            if ($merged) {
                                cover_log('Cover PDF prepended successfully: ' . basename($coverPdf));
                            } else {
                                if (isset($coverMeta['_runtime_svg'])) {
                                    throw new RuntimeException('The current cover could not be added to the PDF.');
                                }
                                cover_log('Cover PDF merge skipped or failed (cover=' . ($coverPdf ?: 'none') . ').');
                            }

                            if (!empty($coverPdfInfo['is_temp']) && !empty($coverPdfInfo['path'])) {
                                @unlink($coverPdfInfo['path']);
                            }
                        } catch (RuntimeException $error) {
                            $coverPagesError = $error->getMessage();
                            cover_log('Cover PDF assembly failed: ' . $coverPagesError);
                        }
                    }
                }
            }

            // Sanitize DOCX XML to escape bare ampersands that can corrupt Word docs
            if ($outputFileExtension === 'docx') {
                $runtimeDocxCoverInserted = false;
                $docxPath = isset($actualOutputPath) ? $actualOutputPath : (dirname($markdown_path_file) . '/' . $actualOutputFileName);
                $actualOutputPath = $docxPath;
                if (file_exists($docxPath)) {
                    $coverEnabled = ($coverMeta['enabled'] === null) ? true : $coverMeta['enabled'];
                    $docDir = dirname($originalInputPath);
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

                        // Un-bold revision date fields in headers.
                        $headerParts = [];
                        for ($i = 0; $i < $zip->numFiles; $i++) {
                            $name = $zip->getNameIndex($i);
                            if (preg_match('#^word/header\d+\.xml$#', (string)$name)) {
                                $headerParts[] = $name;
                            }
                        }
                        foreach ($headerParts as $headerPart) {
                            $headerXml = $zip->getFromName($headerPart);
                            if ($headerXml === false) continue;
                            $headerDom = new DOMDocument();
                            if (!@$headerDom->loadXML($headerXml)) continue;
                            $hx = new DOMXPath($headerDom);
                            $hx->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
                            $dateRuns = $hx->query('//w:fldSimple[contains(@w:instr,"DOCPROPERTY") and contains(@w:instr,"date")]//w:r');
                            if ($dateRuns) {
                                foreach ($dateRuns as $run) {
                                    $rPr = $hx->query('w:rPr', $run)->item(0);
                                    if (!$rPr) {
                                        $rPr = $headerDom->createElementNS('http://schemas.openxmlformats.org/wordprocessingml/2006/main', 'w:rPr');
                                        $run->insertBefore($rPr, $run->firstChild);
                                    }
                                    $b = $hx->query('w:b', $rPr)->item(0);
                                    if (!$b) {
                                        $b = $headerDom->createElementNS('http://schemas.openxmlformats.org/wordprocessingml/2006/main', 'w:b');
                                        $rPr->appendChild($b);
                                    }
                                    $b->setAttributeNS('http://schemas.openxmlformats.org/wordprocessingml/2006/main', 'w:val', 'false');
                                    $bCs = $hx->query('w:bCs', $rPr)->item(0);
                                    if (!$bCs) {
                                        $bCs = $headerDom->createElementNS('http://schemas.openxmlformats.org/wordprocessingml/2006/main', 'w:bCs');
                                        $rPr->appendChild($bCs);
                                    }
                                    $bCs->setAttributeNS('http://schemas.openxmlformats.org/wordprocessingml/2006/main', 'w:val', 'false');
                                }
                                $zip->addFromString($headerPart, $headerDom->saveXML());
                            }
                        }

                        // Main DOCX structure updates: optional cover prepend and page numbering sections.
                        $documentXml = $zip->getFromName('word/document.xml');
                        $relsXml = $zip->getFromName('word/_rels/document.xml.rels');
                        if ($documentXml !== false && $relsXml !== false) {
                            $docDom = new DOMDocument();
                            $relsDom = new DOMDocument();
                            if (@$docDom->loadXML($documentXml) && @$relsDom->loadXML($relsXml)) {
                                $wx = new DOMXPath($docDom);
                                $wx->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
                                $rx = new DOMXPath($relsDom);
                                $rx->registerNamespace('pr', 'http://schemas.openxmlformats.org/package/2006/relationships');

                                $body = $wx->query('/w:document/w:body')->item(0);
                                $finalSectPr = $wx->query('/w:document/w:body/w:sectPr')->item(0);

                                if ($body && $finalSectPr) {
                                    if (!$coverEnabled) {
                                        $boundary = $wx->query('w:p[w:pPr/w:pStyle[@w:val="HOAWordBodyBoundary"]]', $body)->item(0);
                                        if ($boundary) {
                                            $first = $wx->query('w:*[1]', $body)->item(0);
                                            while ($first && $first !== $boundary && $first->localName === 'p') {
                                                $style = $wx->evaluate('string(w:pPr/w:pStyle/@w:val)', $first);
                                                if (!in_array($style, ['Title', 'Subtitle', 'Author', 'Date'], true)) break;
                                                $next = $first->nextSibling;
                                                $body->removeChild($first);
                                                while ($next && $next->nodeType !== XML_ELEMENT_NODE) $next = $next->nextSibling;
                                                $first = $next;
                                            }
                                            $body->removeChild($boundary);
                                        } else {
                                            error_log('convert_md.php: Word body boundary was not found; title block was not removed.');
                                        }
                                    }
                                    $firstBodyChild = null;
                                    foreach ($body->childNodes as $child) {
                                        if ($child->nodeType === XML_ELEMENT_NODE && !($child->localName === 'sectPr' && $child->namespaceURI === 'http://schemas.openxmlformats.org/wordprocessingml/2006/main')) {
                                            $firstBodyChild = $child;
                                            break;
                                        }
                                    }

                                    $createSectPrParagraph = function (DOMDocument $dom, DOMNode $sectPrNode) {
                                        $p = $dom->createElementNS('http://schemas.openxmlformats.org/wordprocessingml/2006/main', 'w:p');
                                        $pPr = $dom->createElementNS('http://schemas.openxmlformats.org/wordprocessingml/2006/main', 'w:pPr');
                                        $pPr->appendChild($sectPrNode);
                                        $p->appendChild($pPr);
                                        return $p;
                                    };

                                    $setPgNumType = function (DOMDocument $dom, DOMXPath $xpath, DOMElement $sectPr, $start, $fmt = null) {
                                        $pgNum = $xpath->query('w:pgNumType', $sectPr)->item(0);
                                        if (!$pgNum) {
                                            $pgNum = $dom->createElementNS('http://schemas.openxmlformats.org/wordprocessingml/2006/main', 'w:pgNumType');
                                            $sectPr->appendChild($pgNum);
                                        }
                                        $pgNum->setAttributeNS('http://schemas.openxmlformats.org/wordprocessingml/2006/main', 'w:start', (string)$start);
                                        if ($fmt !== null && $fmt !== '') {
                                            $pgNum->setAttributeNS('http://schemas.openxmlformats.org/wordprocessingml/2006/main', 'w:fmt', $fmt);
                                        } else {
                                            $pgNum->removeAttributeNS('http://schemas.openxmlformats.org/wordprocessingml/2006/main', 'fmt');
                                            $pgNum->removeAttribute('w:fmt');
                                        }
                                    };

                                    $setSectionType = function (DOMDocument $dom, DOMXPath $xpath, DOMElement $sectPr, $typeVal) {
                                        $typeNode = $xpath->query('w:type', $sectPr)->item(0);
                                        if (!$typeNode) {
                                            $typeNode = $dom->createElementNS('http://schemas.openxmlformats.org/wordprocessingml/2006/main', 'w:type');
                                            $sectPr->insertBefore($typeNode, $sectPr->firstChild);
                                        }
                                        $typeNode->setAttributeNS('http://schemas.openxmlformats.org/wordprocessingml/2006/main', 'w:val', $typeVal);
                                    };

                                    // TOC section: lowercase roman numerals. Content section: restart at arabic 1.
                                    $tocSectionNode = $wx->query('//w:sdt[w:sdtContent//w:instrText[contains(.,"TOC ")] or w:sdtPr//w:docPartGallery[@w:val="Table of Contents"]]')->item(0);
                                    if ($tocSectionNode) {
                                        $tocSectPr = $finalSectPr->cloneNode(true);
                                        $setSectionType($docDom, $wx, $tocSectPr, 'nextPage');
                                        $setPgNumType($docDom, $wx, $tocSectPr, 1, 'lowerRoman');

                                        // Replace first page-break paragraph after TOC with a section break paragraph.
                                        $refNode = $tocSectionNode->nextSibling;
                                        while ($refNode && $refNode->nodeType !== XML_ELEMENT_NODE) {
                                            $refNode = $refNode->nextSibling;
                                        }
                                        $removedBreak = false;
                                        if ($refNode && $refNode->nodeType === XML_ELEMENT_NODE && $refNode->localName === 'p') {
                                            $hasPageBreak = ($wx->query('.//w:br[@w:type="page"]', $refNode)->length > 0);
                                            if ($hasPageBreak) {
                                                $nextRef = $refNode->nextSibling;
                                                $body->removeChild($refNode);
                                                $refNode = $nextRef;
                                                while ($refNode && $refNode->nodeType !== XML_ELEMENT_NODE) {
                                                    $refNode = $refNode->nextSibling;
                                                }
                                                $removedBreak = true;
                                            }
                                        }
                                        $sectBreakP = $createSectPrParagraph($docDom, $tocSectPr);
                                        if ($refNode) {
                                            $body->insertBefore($sectBreakP, $refNode);
                                        } else {
                                            $body->insertBefore($sectBreakP, $finalSectPr);
                                        }

                                        $setPgNumType($docDom, $wx, $finalSectPr, 1, null);
                                        if ($removedBreak) {
                                            log_debug_msg('DOCX TOC section break inserted; page break after TOC replaced with section break.');
                                        }
                                    }

                                    // Embed SVG artwork with a raster fallback for older Word viewers.
                                    if ($coverEnabled && $firstBodyChild && !$docxCoverPrependedInSource) {
                                        $coverImagePath = null;
                                        $coverImageExt = null;
                                        $coverSvgPath = resolve_cover_svg($coverMeta, $docDir);
                                        $coverSvgXml = $coverSvgPath ? prepare_cover_svg($coverSvgPath, $docDir) : null;
                                        $coverRasterTemp = $runtimeDocxCoverRaster ?? null;

                                        // Saved raster assets remain available if SVG rendering is unavailable.
                                        $pickCoverImage = function () use (&$coverMeta, $docDir) {
                                            $candidates = [];
                                            // Strongest candidates first: explicit composed JPEG outputs.
                                            $candidates[] = $coverMeta['output_jpg'] ?? null;
                                            $candidates[] = $coverMeta['output_jpeg'] ?? null;
                                            $candidates[] = $coverMeta['output_path'] ?? null;

                                            // Then template-local raster siblings.
                                            if (!empty($coverMeta['template'])) {
                                                $templateName = basename((string)$coverMeta['template']);
                                                if ($templateName !== '') {
                                                    $candidates[] = 'cover/' . preg_replace('/\.svg$/i', '.jpg', $templateName);
                                                    $candidates[] = 'cover/' . preg_replace('/\.svg$/i', '.jpeg', $templateName);
                                                    $candidates[] = 'cover/' . preg_replace('/\.svg$/i', '.png', $templateName);
                                                }
                                            }

                                            // Last raster fallback.
                                            $candidates[] = $coverMeta['output_png'] ?? null;

                                            foreach ($candidates as $c) {
                                                if (!$c) continue;
                                                $p = resolve_cover_path($c, $docDir);
                                                if ($p && file_exists($p)) return $p;
                                            }
                                            return null;
                                        };

                                        if ($coverRasterTemp && !is_file($coverRasterTemp['path'])) {
                                            $coverRasterTemp = null;
                                        }
                                        if ($coverSvgXml !== null && !$coverRasterTemp && !isset($coverMeta['_runtime_svg'])) {
                                            $coverRasterTemp = rasterize_cover_svg_for_docx($coverSvgPath, $docDir);
                                        }
                                        $coverImagePath = $coverRasterTemp['path'] ?? null;
                                        if (!$coverImagePath && !isset($coverMeta['_runtime_svg'])) $coverImagePath = $pickCoverImage();
                                        if ($coverImagePath) {
                                            $coverImageExt = strtolower(pathinfo($coverImagePath, PATHINFO_EXTENSION));
                                            cover_log('DOCX ZIP prepend: raster candidate selected ' . $coverImagePath . ' ext=' . $coverImageExt);
                                        } else {
                                            cover_log('DOCX ZIP prepend: no raster candidate found in output_jpg/output_path/template cover folder.');
                                        }
                                        if (!$coverImagePath && !isset($coverMeta['_runtime_svg']) && !empty($coverMeta['output_pdf'])) {
                                            $coverPdfPath = resolve_cover_path($coverMeta['output_pdf'], $docDir);
                                            if ($coverPdfPath && file_exists($coverPdfPath)) {
                                                $tmpJpg = tempnam(sys_get_temp_dir(), 'cover_docx_');
                                                if ($tmpJpg) {
                                                    $tmpJpgPath = $tmpJpg . '.jpg';
                                                    @unlink($tmpJpgPath);
                                                    $cmds = [
                                                        'magick -density 600 ' . escapeshellarg($coverPdfPath . '[0]') . ' -quality 95 ' . escapeshellarg($tmpJpgPath),
                                                        'convert -density 600 ' . escapeshellarg($coverPdfPath . '[0]') . ' -quality 95 ' . escapeshellarg($tmpJpgPath),
                                                        'gs -q -dSAFER -dBATCH -dNOPAUSE -sDEVICE=jpeg -dFirstPage=1 -dLastPage=1 -r600 -sOutputFile=' . escapeshellarg($tmpJpgPath) . ' ' . escapeshellarg($coverPdfPath)
                                                    ];
                                                    foreach ($cmds as $cmd) {
                                                        $out = [];
                                                        $ret = 1;
                                                        exec($cmd . ' 2>&1', $out, $ret);
                                                        if ($ret === 0 && file_exists($tmpJpgPath) && filesize($tmpJpgPath) > 0) {
                                                            $coverImagePath = $tmpJpgPath;
                                                            $coverImageExt = 'jpg';
                                                            break;
                                                        }
                                                    }
                                                }
                                            }
                                        }

                                        if ($coverImagePath && in_array($coverImageExt, ['png', 'jpg', 'jpeg'], true)) {
                                            $mediaExt = ($coverImageExt === 'jpeg') ? 'jpg' : $coverImageExt;
                                            $mediaTarget = 'word/media/cover_prepend.' . $mediaExt;
                                            $imgInfo = getimagesize($coverImagePath);
                                            $coverImageBytes = file_get_contents($coverImagePath);
                                            if ($coverRasterTemp) unlink($coverRasterTemp['path']);
                                            if ($coverImageBytes !== false && $zip->addFromString($mediaTarget, $coverImageBytes)) {
                                                // Ensure content type exists for image extension.
                                                $ctXml = $zip->getFromName('[Content_Types].xml');
                                                $ctDom = new DOMDocument();
                                                if ($ctXml === false || !@$ctDom->loadXML($ctXml)) {
                                                    throw new RuntimeException('Cannot read DOCX content types for cover.');
                                                }
                                                $ctx = new DOMXPath($ctDom);
                                                $ctx->registerNamespace('ct', 'http://schemas.openxmlformats.org/package/2006/content-types');
                                                $exists = $ctx->query('/ct:Types/ct:Default[translate(@Extension,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")="' . $mediaExt . '"]')->item(0);
                                                if (!$exists) {
                                                    $types = $ctx->query('/ct:Types')->item(0);
                                                    if (!$types) {
                                                        throw new RuntimeException('Cannot find DOCX content types for cover.');
                                                    }
                                                    $d = $ctDom->createElementNS('http://schemas.openxmlformats.org/package/2006/content-types', 'Default');
                                                    $d->setAttribute('Extension', $mediaExt);
                                                    $d->setAttribute('ContentType', $mediaExt === 'png' ? 'image/png' : 'image/jpeg');
                                                    $types->appendChild($d);
                                                }

                                                // Add relationship.
                                                $relsRoot = $relsDom->documentElement;
                                                $usedIds = [];
                                                foreach ($rx->query('/pr:Relationships/pr:Relationship') as $relNode) {
                                                    $id = (string)$relNode->getAttribute('Id');
                                                    if (preg_match('/^rId(\d+)$/', $id, $mId)) {
                                                        $usedIds[] = (int)$mId[1];
                                                    }
                                                }
                                                $nextRid = empty($usedIds) ? 1000 : (max($usedIds) + 1);
                                                $coverRid = 'rId' . $nextRid;
                                                $newRel = $relsDom->createElementNS('http://schemas.openxmlformats.org/package/2006/relationships', 'Relationship');
                                                $newRel->setAttribute('Id', $coverRid);
                                                $newRel->setAttribute('Type', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships/image');
                                                $newRel->setAttribute('Target', 'media/cover_prepend.' . $mediaExt);
                                                $relsRoot->appendChild($newRel);

                                                // Compute max drawing size from FULL page metrics.
                                                // For the cover we intentionally ignore document margins
                                                // so the image can occupy as much of page 1 as possible.
                                                $pgSz = $wx->query('w:pgSz', $finalSectPr)->item(0);
                                                $pageW = $pgSz ? (int)$pgSz->getAttributeNS('http://schemas.openxmlformats.org/wordprocessingml/2006/main', 'w') : 12240;
                                                $pageH = $pgSz ? (int)$pgSz->getAttributeNS('http://schemas.openxmlformats.org/wordprocessingml/2006/main', 'h') : 15840;
                                                $maxWtw = max(1000, $pageW);
                                                $maxHtw = max(1000, $pageH);
                                                $maxWemu = $maxWtw * 635;
                                                $maxHemu = $maxHtw * 635;

                                                $imgW = $imgInfo[0] ?? 1;
                                                $imgH = $imgInfo[1] ?? 1;
                                                $ratio = ($imgH > 0) ? ($imgW / $imgH) : 1;
                                                $cx = $maxWemu;
                                                $cy = (int)round($cx / max($ratio, 0.01));
                                                if ($cy > $maxHemu) {
                                                    $cy = $maxHemu;
                                                    $cx = (int)round($cy * $ratio);
                                                }

                                                $coverXml = '<w:p xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture"><w:pPr><w:jc w:val="center"/></w:pPr><w:r><w:drawing><wp:inline><wp:extent cx="' . $cx . '" cy="' . $cy . '"/><wp:docPr id="7001" name="Cover" descr="Cover"/><a:graphic><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture"><pic:pic><pic:nvPicPr><pic:cNvPr id="7002" name="Cover"/><pic:cNvPicPr/></pic:nvPicPr><pic:blipFill><a:blip r:embed="' . $coverRid . '"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill><pic:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="' . $cx . '" cy="' . $cy . '"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></pic:spPr></pic:pic></a:graphicData></a:graphic></wp:inline></w:drawing></w:r></w:p>';
                                                if ($coverSvgXml !== null) {
                                                    $coverXml = embed_cover_svg_in_docx($zip, $relsDom, $ctDom, $coverXml, $coverSvgXml);
                                                    cover_log('DOCX vector cover embedded: ' . $coverSvgPath);
                                                } else {
                                                    if (!$zip->addFromString('[Content_Types].xml', $ctDom->saveXML())) {
                                                        throw new RuntimeException('Cannot register DOCX raster cover content type.');
                                                    }
                                                    cover_log('DOCX vector cover unavailable; using raster fallback.');
                                                }
                                                $coverPara = $docDom->createDocumentFragment();
                                                if ($coverPara->appendXML($coverXml)) {
                                                    // End the cover with a dedicated section break that
                                                    // gives page 1 zero margins. The following section
                                                    // continues with the normal document geometry.
                                                    $coverSectPr = $finalSectPr->cloneNode(true);
                                                    $coverTypeNode = $wx->query('w:type', $coverSectPr)->item(0);
                                                    if (!$coverTypeNode) {
                                                        $coverTypeNode = $docDom->createElementNS('http://schemas.openxmlformats.org/wordprocessingml/2006/main', 'w:type');
                                                        $coverSectPr->insertBefore($coverTypeNode, $coverSectPr->firstChild);
                                                    }
                                                    $coverTypeNode->setAttributeNS('http://schemas.openxmlformats.org/wordprocessingml/2006/main', 'w:val', 'nextPage');

                                                    $coverPgMar = $wx->query('w:pgMar', $coverSectPr)->item(0);
                                                    if (!$coverPgMar) {
                                                        $coverPgMar = $docDom->createElementNS('http://schemas.openxmlformats.org/wordprocessingml/2006/main', 'w:pgMar');
                                                        $coverSectPr->appendChild($coverPgMar);
                                                    }
                                                    foreach (['top', 'right', 'bottom', 'left', 'header', 'footer', 'gutter'] as $attr) {
                                                        $coverPgMar->setAttributeNS('http://schemas.openxmlformats.org/wordprocessingml/2006/main', 'w:' . $attr, '0');
                                                    }

                                                    $coverBreak = $docDom->createElementNS('http://schemas.openxmlformats.org/wordprocessingml/2006/main', 'w:p');
                                                    $coverBreakPr = $docDom->createElementNS('http://schemas.openxmlformats.org/wordprocessingml/2006/main', 'w:pPr');
                                                    $coverBreakPr->appendChild($coverSectPr);
                                                    $coverBreak->appendChild($coverBreakPr);

                                                    $body->insertBefore($coverBreak, $firstBodyChild);
                                                    $body->insertBefore($coverPara, $coverBreak);
                                                    $runtimeDocxCoverInserted = $coverSvgXml !== null;
                                                    log_debug_msg('DOCX cover page prepended from: ' . basename($coverImagePath));
                                                }
                                                if (!$zip->addFromString('word/_rels/document.xml.rels', $relsDom->saveXML())) {
                                                    $runtimeDocxCoverInserted = false;
                                                }
                                            }
                                        }
                                    }

                                    if (!$zip->addFromString('word/document.xml', $docDom->saveXML())) {
                                        $runtimeDocxCoverInserted = false;
                                    }
                                }
                            }
                        }
                        if (!$zip->close()) $runtimeDocxCoverInserted = false;
                    }
                }
            }
            //} else {
            $response['message'] = 'Pandoc conversion completed successfully.';
        }

        if ($outputFileExtension === 'docx' && isset($coverMeta['_runtime_svg'])
            && empty($runtimeDocxCoverInserted)) {
            $response['success'] = false;
            $response['message'] = 'The current Word cover could not be added to the document. Please try publishing again.';
            cover_log($response['message']);
        }

        if ($coverOnlyPdf) {
            $response['message'] = 'Cover-only PDF published successfully.';
        }

        // Canonicalize output path before verification.
        // Some branches update file name without setting actualOutputPath.
        if (!isset($actualOutputPath) || !$actualOutputPath) {
            if (isset($actualOutputFileName) && $actualOutputFileName) {
                $actualOutputPath = dirname($markdown_path_file) . '/' . $actualOutputFileName;
            } else {
                $actualOutputPath = dirname($markdown_path_file) . '/' . pathinfo($markdown_path_file, PATHINFO_FILENAME) . '.' . $outputFileExtension;
            }
        }

        // Verify the output file was actually produced.
        // R/RMarkdown can exit 0 after a silent LaTeX (or other) failure that writes no output file.
        if (!isset($actualOutputPath) || !file_exists($actualOutputPath) || filesize($actualOutputPath) === 0) {
            // RMarkdown converts spaces → hyphens in output filenames; try that variant before giving up.
            $baseNameNoSpaces = str_replace(' ', '-', pathinfo($markdown_path_file, PATHINFO_FILENAME));
            $hyphenOutputPath  = dirname($markdown_path_file) . '/' . $baseNameNoSpaces . '.' . $outputFileExtension;
            if (file_exists($hyphenOutputPath) && filesize($hyphenOutputPath) > 0) {
                if (rename($hyphenOutputPath, $actualOutputPath)) {
                    log_verbose_msg("[OUTPUT-CHECK] Renamed hyphenated output '$hyphenOutputPath' → '$actualOutputPath'");
                } else {
                    $actualOutputFileName = $baseNameNoSpaces . '.' . $outputFileExtension;
                    $actualOutputPath     = $hyphenOutputPath;
                    log_verbose_msg("[OUTPUT-CHECK] Using hyphenated output (rename failed): '$actualOutputPath'");
                }
            } else {
                log_debug_msg("[OUTPUT-CHECK] Exit code 0 but output file not found or empty: " . ($actualOutputPath ?? 'undefined'));
                $response['success'] = false;
                $response['message'] = 'Conversion appeared to succeed (exit code 0) but no output file was produced. '
                    . 'Check the debug output for LaTeX, YAML, or rendering errors.';
            }
        } else {
            log_verbose_msg("[OUTPUT-CHECK] Output file verified: $actualOutputPath (" . filesize($actualOutputPath) . " bytes)");
        }

        if ($response['success'] && $outputFileExtension === 'docx') {
            try {
                $fontDir = __DIR__ . '/../gendocs/fonts/NotoSansSymbols2';
                $symbolProcessor = new \HOAKit\WordSymbolPostProcessor(new \HOAKit\WordSymbolFontEmbedder(
                    $fontDir . '/NotoSansSymbols2-Regular-subset.ttf',
                    $fontDir . '/OFL.txt'
                ));
                $symbolCount = $symbolProcessor->process($actualOutputPath);
                log_debug_msg("[WORD-SYMBOLS] Formatted {$symbolCount} inline symbols.");
            } catch (RuntimeException | InvalidArgumentException $e) {
                $response['success'] = false;
                $response['message'] = 'The Word document could not be finished because its inline symbols could not be formatted: '
                    . $e->getMessage();
                error_log('convert_md.php: ' . $response['message']);
            }
        }

        if ($response['success'] && $outputFileExtension === 'docx') {
            try {
                if (!class_exists(\HOAKit\MakeupStyles\dropcap\WordDropCapPostProcessor::class)) {
                    throw new RuntimeException('Word drop-cap autoloading is unavailable. Regenerate the Composer autoloader.');
                }
                $dropCaps = new \HOAKit\MakeupStyles\dropcap\WordDropCapPostProcessor(
                    dirname(__DIR__, 2) . '/docker/fonts'
                );
                $dropCapCount = $dropCaps->process($actualOutputPath);
                log_debug_msg("[WORD-DROPCAPS] Formatted {$dropCapCount} drop-cap paragraphs.");
            } catch (RuntimeException | InvalidArgumentException $e) {
                $response['success'] = false;
                $response['message'] = 'The Word document could not be finished because its drop caps could not be formatted: '
                    . $e->getMessage();
                error_log('convert_md.php: ' . $response['message']);
            }
        }

        if ($response['success'] && $outputFileExtension === 'docx') {
            try {
                if (!class_exists(\HOAKit\MakeupStyles\sandwich\WordSandwichPostProcessor::class)) {
                    throw new RuntimeException('Word style autoloading is unavailable. Regenerate the Composer autoloader.');
                }
                $styleProcessor = new \HOAKit\MakeupStyles\sandwich\WordSandwichPostProcessor(
                    __DIR__ . '/../gendocs/lua_filters/makeup_styles/markdown_styles.json'
                );
                $styleCount = $styleProcessor->process($actualOutputPath, $selectedRef ?? null);
                log_debug_msg("[WORD-STYLES] Formatted {$styleCount} sandwich paragraphs.");
            } catch (RuntimeException | InvalidArgumentException $e) {
                $response['success'] = false;
                $response['message'] = 'The Word document could not be finished because its paragraph styling failed: '
                    . $e->getMessage();
                error_log('convert_md.php: ' . $response['message']);
            }
        }

        if ($coverPagesFinalPath) {
            if ($coverPagesError) {
                $response['success'] = false;
                $response['message'] = $coverPagesError;
            } elseif ($response['success']) {
                if (!rename($actualOutputPath, $coverPagesFinalPath)) {
                    $response['success'] = false;
                    $response['message'] = 'Cannot replace the published PDF with its front and back pages. The previous output was retained.';
                    cover_log($response['message']);
                } else {
                    $actualOutputPath = $coverPagesFinalPath;
                    $actualOutputFileName = basename($coverPagesFinalPath);
                    $response['message'] = 'PDF published with front and back graphic pages.';
                }
            }
        }
        $response['output_file'] = $response['success']
            ? dirname($markdownFileRelativePath) . '/' . $actualOutputFileName : null;
    } else {
        // Explain the failure in plain language, keeping the tool's own line as a detail
        $explanation = explainConversionFailure($exec_output ?? [], (string)$outputFormatKey, (int)$return_var);
        $response['message'] = $explanation['message']
            . ($explanation['detail'] !== '' ? ' Details: ' . $explanation['detail'] : '');
        if ($coverOnlyPdf) {
            $response['message'] = $coverOnlyError;
        }
        $response['error_detail'] = $explanation['detail'];
        // Also recorded where administrators look (Site Administration, Recent Errors)
        $failureLines = array_values(array_filter(array_map('trim', $exec_output ?? []),
            static fn(string $line): bool => $line !== '' && !str_starts_with($line, 'Fontconfig error')));
        error_log('HOAKIT ERROR: ' . basename((string)$markdown_path_file) . " could not be converted to {$outputFormatKey} "
            . "({$engine} exit {$return_var}). {$response['message']} Output: " . implode(' | ', array_slice($failureLines, -4)));
    }

    // Clean up temporary file if one was created (honor auto_cleanup_enabled flag)
    $autoCleanupEnabled = $publish_config['cleanup_config']['auto_cleanup_enabled'] ?? true;
    if ($autoCleanupEnabled && $needsTemporaryFile && $temporaryFile && file_exists($temporaryFile)) {
        if (unlink($temporaryFile)) {
            log_debug_msg("Cleaned up temporary file: $temporaryFile");
        } else {
            error_log("convert_md.php: WARNING - Failed to clean up temporary file: $temporaryFile");
        }
    }

    if (isset($docxCoverTitleBlockFilter) && $docxCoverTitleBlockFilter && file_exists($docxCoverTitleBlockFilter)) {
        if (unlink($docxCoverTitleBlockFilter)) {
            log_debug_msg("Cleaned up DOCX title-block filter: $docxCoverTitleBlockFilter");
        } else {
            error_log("convert_md.php: WARNING - Failed to clean up DOCX title-block filter: $docxCoverTitleBlockFilter");
        }
    }

    // Final timing summary
    $conversion_end_time = microtime(true);
    $total_conversion_duration = ($conversion_end_time - $conversion_start_time) * 1000;

    log_verbose_msg("[COMPLETION] Total conversion duration: {$total_conversion_duration}ms");
    log_verbose_msg("[RESPONSE] Preparing JSON response - success: " . ($response['success'] ? 'true' : 'false') . ", message: " . substr($response['message'], 0, 100));

    // Add timing to response for frontend analysis
    $response['timing'] = [
        'total_duration_ms' => round($total_conversion_duration, 2),
        'start_time' => date('Y-m-d H:i:s.u', $conversion_start_time),
        'end_time' => date('Y-m-d H:i:s.u', $conversion_end_time)
    ];

    header('Content-Type: application/json');   // Set the content type to JSON
    ob_clean(); // Clear any previous output
    echo json_encode($response);
    log_verbose_msg("[COMPLETE] JSON response sent successfully - total operation: {$total_conversion_duration}ms");

    // Final stability delay before exit
    usleep($publish_config['timeout_config']['file_stability_delay_post'] ?? 500000);
    exit();
}
