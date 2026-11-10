<?php
// Compose a cover image from a template PDF or SVG + element overrides
// Output: PNG (600ppi) stored in user/author images-md/

session_start();
header('Content-Type: application/json');

require_once(__DIR__ . '/../config.php');
require_once __DIR__ . '/publication_retirement.php';

// Basic auth guard
if (!isset($_SESSION['login']) || !$_SESSION['login']) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Not authenticated']);
    exit;
}

// Session context
$isAuthorMode = !empty($_SESSION['is_author_mode']);
$authorId = $_SESSION['author_id'] ?? null;
$userId = $_SESSION['assn_ID'] ?? null;
$authorIdInt = $authorId !== null ? (int) $authorId : null;
$canWriteGlobal = $isAuthorMode && $authorIdInt !== null && $authorIdInt > 0 && $authorIdInt < 10;

// Imagick/rsvg/ghostscript work below is slow; release the session lock so other
// requests for this user are not serialized behind it.
session_write_close();

// Read JSON payload
$payload = json_decode(file_get_contents('php://input'), true);
if (!is_array($payload)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Invalid JSON payload']);
    exit;
}
if (!empty($payload['portable_svg'])) {
    set_time_limit($publish_config['timeout_config']['pdf_conversion_timeout'] ?? 180);
}

// In normal mode, prefer explicit assn_id from the request so output context does not depend
// on session restoration timing. Author mode continues to use author_id.
$payloadAssnId = $payload['assn_id'] ?? null;
if (!$isAuthorMode && !empty($payloadAssnId)) {
    $userId = $payloadAssnId;
}

$templateSource = $payload['template_source'] ?? null; // shared|author|user
$templateName = $payload['template_name'] ?? null;
$publication = $payload['publication'] ?? null; // current document/template folder
$mergedSvg = $payload['merged_svg'] ?? null;
$templateExt = strtolower(pathinfo($templateName, PATHINFO_EXTENSION));
$elements = isset($payload['elements']) && is_array($payload['elements']) ? $payload['elements'] : [];
$outputName = $payload['output_name'] ?? ('cover_' . uniqid() . '.png');
$forceOverwrite = !empty($payload['force_overwrite']);
$exportFormat = strtolower($payload['export_format'] ?? 'jpeg-high');
$exportQuality = isset($payload['export_quality']) ? (float) $payload['export_quality'] : null;
$photoPathPayload = $payload['photo_path'] ?? null;
$photoHrefPayload = $payload['photo_href'] ?? null;

// Initialize output/cover paths early; merged-SVG localization callbacks may reference these.
$outputDir = null;
$outputUrlBase = null;
$coverDir = null;
$coverUrlBase = null;
$safePub = $publication ? basename($publication) : null;
if ($isAuthorMode && $authorId) {
    require_once __DIR__ . '/publication_retirement.php';
    guardCatalogWritePaths([
        rtrim($path_authorfiles, '/') . '/' . (int)$authorId . '/templates/' . ($safePub ?? ''),
    ], $path_authorfiles, (int)$authorId);
}
if (!class_exists('Imagick')) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Imagick extension is not available on this server']);
    exit;
}

// Normalize export quality for JPEG presets
if ($exportQuality === null) {
    if ($exportFormat === 'jpeg-medium') $exportQuality = 60;
    elseif ($exportFormat === 'jpeg-medium-high') $exportQuality = 80;
    elseif ($exportFormat === 'jpeg-high') $exportQuality = 90;
}
// If quality arrives as 0-1, scale to 1-100
if ($exportQuality !== null && $exportQuality > 0 && $exportQuality <= 1) {
    $exportQuality = $exportQuality * 100.0;
}
// Final clamp to [1,100] for JPEG
if ($exportQuality !== null) {
    $exportQuality = (float) max(1, min(100, $exportQuality));
}

// Enforce extension to match requested format
$outExt = (strpos($exportFormat, 'jpeg') === 0 || $exportFormat === 'jpg' || $exportFormat === 'jpeg') ? 'jpg' : 'png';
$outputName = preg_replace('/\.(png|jpg|jpeg)$/i', '', $outputName) . '.' . $outExt;

if (!$templateSource || !$templateName) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Missing template source or name']);
    exit;
}

// Resolve template path/url pairs safely (or use merged SVG when provided)
$sourceDir = null;
$sourceUrl = null;
$templatePath = null;

// Track which SVG should be used for vector-preserving PDF export (prefer localized temp when merged)
$pdfSvgSourcePath = null;

// Track background photo so we can copy it into the publication images-md folder and use a served URL
$bgPhotoPathOrUrl = null;
foreach ($elements as $el) {
    if (!empty($el['isBackgroundProxy']) && !empty($el['imagePath'])) {
        $bgPhotoPathOrUrl = $el['imagePath'];
        break;
    }
}
// Fallback to explicit photo metadata from request (e.g., persisted photo_path/photo_href)
if (!$bgPhotoPathOrUrl) {
    $bgPhotoPathOrUrl = $photoPathPayload ?: $photoHrefPayload;
}

// When a merged SVG is provided, it already contains background + elements;
// clear overlays only after we captured any background-proxy image path.
if ($mergedSvg) {
    $elements = [];
}

if ($mergedSvg) {
    error_log('[compose_cover] mergedSvg present; bgPhotoPathOrUrl=' . ($bgPhotoPathOrUrl ?: 'none'));
    // Use localized hrefs for rasterization, but preserve the original merged SVG for saving back to disk later
    $mergedSvgForRaster = localize_svg_image_hrefs($mergedSvg, function ($href) use (
        $isAuthorMode,
        $authorId,
        $userId,
        $url_base,
        $authorfiles_segment,
        $userfiles_segment,
        $path_authorfiles,
        $path_userfiles,
        $path_gendocs_abs,
        $path_cover_templates_global,
        $url_cover_templates_global,
        $bgPhotoPathOrUrl,
        $outputDir,
        $outputUrlBase
    ) {
        static $materializedPath = null;
        static $materializedUrl = null;
        static $materializedRel = null;

        // If this href matches the background photo, materialize it into images-md and use that path
        $matchesBg = false;
        if ($bgPhotoPathOrUrl) {
            $cleanHref = $href;
            $cleanBg = $bgPhotoPathOrUrl;
            // Normalize to compare without cache-busters
            $cleanHref = preg_replace('/[?#].*/', '', $cleanHref);
            $cleanBg = preg_replace('/[?#].*/', '', $cleanBg);
            $matchesBg = ($cleanHref === $cleanBg) || (basename($cleanHref) === basename($cleanBg));
        }

        if ($matchesBg && $outputDir && $outputUrlBase) {
            if ($materializedPath === null && $materializedUrl === null) {
                [$materializedPath, $materializedUrl, $materializedRel] = materialize_cover_photo($bgPhotoPathOrUrl, $outputDir, $outputUrlBase);
            }
            if ($materializedPath) {
                error_log('[compose_cover] bg materialized for raster: href=' . $href . ' -> ' . $materializedPath);
                return $materializedPath;
            }
        }

        // Early fallback: for relative hrefs inside merged SVG (e.g., ../images-md/*.jpg),
        // resolve using explicit background photo metadata from payload.
        if ($matchesBg && $bgPhotoPathOrUrl) {
            $bgResolved = resolve_local_image($bgPhotoPathOrUrl, $isAuthorMode, $authorId, $userId, $url_base, $authorfiles_segment, $userfiles_segment, $path_authorfiles, $path_userfiles, $path_gendocs_abs, $path_cover_templates_global, $url_cover_templates_global);
            if ($bgResolved && is_file($bgResolved)) {
                error_log('[compose_cover] bg resolved from payload: href=' . $href . ' bg=' . $bgPhotoPathOrUrl . ' -> ' . $bgResolved);
                return $bgResolved;
            }
            error_log('[compose_cover] merged bg unresolved: href=' . $href . ' bg=' . $bgPhotoPathOrUrl);
        }

        return resolve_local_image($href, $isAuthorMode, $authorId, $userId, $url_base, $authorfiles_segment, $userfiles_segment, $path_authorfiles, $path_userfiles, $path_gendocs_abs, $path_cover_templates_global, $url_cover_templates_global);
    });

    // Guard against null/empty localization results.
    if (!is_string($mergedSvgForRaster) || trim($mergedSvgForRaster) === '') {
        error_log('[compose_cover] warning: localized merged SVG was empty; falling back to original merged SVG');
        $mergedSvgForRaster = (string) $mergedSvg;
    }

    // Enforce right-aligned fill for primary cover photo in raster path.
    $tmpRaster = preg_replace('/(<image[^>]*id="photo-1"[^>]*preserveAspectRatio=")([^"]*)(")/i', '$1xMaxYMid slice$3', $mergedSvgForRaster, 1);
    if (is_string($tmpRaster) && $tmpRaster !== '') {
        $mergedSvgForRaster = $tmpRaster;
    }
    $tmpRaster = preg_replace('/(<image[^>]*id="photo-1"[^>]*\sx=")([^"]*)(")/i', '${1}0${3}', $mergedSvgForRaster, 1);
    if (is_string($tmpRaster) && $tmpRaster !== '') {
        $mergedSvgForRaster = $tmpRaster;
    }

    if (trim($mergedSvgForRaster) === '') {
        throw new Exception('Merged SVG raster content is empty after localization');
    }

    $tmpSvg = tempnam(sys_get_temp_dir(), 'cover_merged_') . '.svg';
    file_put_contents($tmpSvg, $mergedSvgForRaster);
    error_log('[compose_cover] mergedSvgForRaster localized: hasDataUri=' . (strpos($mergedSvgForRaster, 'data:image') !== false ? 'yes' : 'no') . ' tmpSvg=' . $tmpSvg);
    $templatePath = $tmpSvg;
    $templateExt = 'svg';
    $pdfSvgSourcePath = $tmpSvg; // localized + inlined assets for reliable PDF export
} else {
    if ($templateSource === 'shared') {
        $sourceDir = rtrim($path_cover_templates_global, '/\\') . '/';
        $sourceUrl = $url_cover_templates_global;
    } elseif ($templateSource === 'author' && $authorId) {
        $sourceDir = rtrim($path_authorfiles, '/\\') . '/' . $authorId . '/cover_templates/';
        $sourceUrl = $url_base . $authorfiles_segment . $authorId . '/cover_templates/';
    } elseif ($templateSource === 'user' && $userId) {
        $sourceDir = rtrim($path_userfiles, '/\\') . '/' . $userId . '/cover_templates/';
        $sourceUrl = $url_base . $userfiles_segment . $userId . '/cover_templates/';
    } else {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'No template access context available']);
        exit;
    }

    $templatePath = realpath($sourceDir . $templateName);
    if (!$templatePath || !is_file($templatePath)) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Template not found']);
        exit;
    }

    // Ensure path is inside the expected directory
    if (strpos($templatePath, realpath($sourceDir)) !== 0) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Template path is invalid']);
        exit;
    }

    // Validate template type and single-page for PDF
    if (!in_array($templateExt, ['pdf', 'svg'], true)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Unsupported template type']);
        exit;
    }

    if ($templateExt === 'pdf') {
        try {
            $probe = new Imagick($templatePath);
            $pageCount = $probe->getNumberImages();
            $probe->clear();
            $probe->destroy();
            if ($pageCount > 1) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'Template must be a single-page PDF']);
                exit;
            }
        } catch (Exception $e) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Unable to read template PDF']);
            exit;
        }
    }
}

// Resolve output directories
// Primary: document/template-specific cover folder (preferred for Save Cover)
// Secondary: publication images-md (legacy)
// Tertiary: root images-md (legacy fallback)
$outputDir = null;
$outputUrlBase = null;
$coverDir = null;
$coverUrlBase = null;
$safePub = $publication ? basename($publication) : null;

if ($safePub && $isAuthorMode && $authorId) {
    $coverDir = rtrim($path_authorfiles, '/\\') . '/' . $authorId . '/' . $templates_area_segment . $safePub . '/cover/';
    $coverUrlBase = $url_base . $authorfiles_segment . $authorId . '/' . $templates_area_segment . rawurlencode($safePub) . '/cover/';
    $outputDir = rtrim($path_authorfiles, '/\\') . '/' . $authorId . '/' . $templates_area_segment . $safePub . '/images-md/';
    $outputUrlBase = $url_base . $authorfiles_segment . $authorId . '/' . $templates_area_segment . rawurlencode($safePub) . '/images-md/';
} elseif ($safePub && !$isAuthorMode && $userId) {
    $coverDir = rtrim($path_userfiles, '/\\') . '/' . $userId . '/' . $documents_area_segment . $safePub . '/cover/';
    $coverUrlBase = $url_base . $userfiles_segment . $userId . '/' . $documents_area_segment . rawurlencode($safePub) . '/cover/';
    $outputDir = rtrim($path_userfiles, '/\\') . '/' . $userId . '/' . $documents_area_segment . $safePub . '/images-md/';
    $outputUrlBase = $url_base . $userfiles_segment . $userId . '/' . $documents_area_segment . rawurlencode($safePub) . '/images-md/';
}

// Fallback to legacy root images-md if publication not provided or resolution failed
if (!$outputDir || !$outputUrlBase) {
    if ($isAuthorMode && $authorId) {
        $outputDir = rtrim($path_authorfiles, '/\\') . '/' . $authorId . '/images-md/';
        $outputUrlBase = $url_base . $authorfiles_segment . $authorId . '/images-md/';
    } elseif (!$isAuthorMode && $userId) {
        $outputDir = rtrim($path_userfiles, '/\\') . '/' . $userId . '/images-md/';
        $outputUrlBase = $url_base . $userfiles_segment . $userId . '/images-md/';
    } else {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'No output context available']);
        exit;
    }
}

// Create folders up front so both bitmap and SVG saves succeed
$dirsToEnsure = array_filter([$outputDir, $coverDir]);
foreach ($dirsToEnsure as $dirToMake) {
    guardCatalogWritePaths([$dirToMake], $path_authorfiles);
    if (!is_dir($dirToMake) && !mkdir($dirToMake, 0777, true)) {
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Unable to create output folder: ' . $dirToMake]);
        exit;
    }
}

// Locate rsvg-convert if available for vector-preserving PDF export
function find_rsvg_convert()
{
    $bin = trim((string) @shell_exec('command -v rsvg-convert 2>/dev/null'));
    if ($bin && is_file($bin) && is_executable($bin)) return $bin;
    $fallbacks = [
        '/usr/local/bin/rsvg-convert',
        '/opt/homebrew/bin/rsvg-convert',
        '/usr/bin/rsvg-convert'
    ];
    foreach ($fallbacks as $fb) {
        if (is_file($fb) && is_executable($fb)) return $fb;
    }
    return null;
}

function find_ghostscript()
{
    $bin = trim((string) @shell_exec('command -v gs 2>/dev/null'));
    if ($bin && is_file($bin) && is_executable($bin)) return $bin;
    $fallbacks = [
        '/opt/homebrew/bin/gs',
        '/usr/local/bin/gs',
        '/usr/bin/gs'
    ];
    foreach ($fallbacks as $fb) {
        if (is_file($fb) && is_executable($fb)) return $fb;
    }
    return null;
}

// Helper: resolve a usable font path, with fallbacks to common system fonts
function resolve_font_path($font)
{
    // Prefer explicit paths if provided
    if ($font && file_exists($font)) {
        return $font;
    }

    $norm = '';
    if ($font) {
        $norm = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '', $font)));
    }

    // Map allowed families to likely file names on macOS (MAMP host) and common Microsoft installs
    $familyMap = [
        'garamond' => ['Garamond.ttc', 'Garamond.ttf', 'AppleGaramond.ttf', 'AGaramondPro-Regular.otf', 'GARA.ttf', 'GARA.TTF', 'GaramondPremrPro.otf', 'EBGaramond-Regular.ttf'],
        'georgia' => ['Georgia.ttf'],
        'timesnewroman' => ['Times New Roman.ttf', 'TimesNewRoman.ttf'],
        'couriernew' => ['Courier New.ttf', 'Courier New Bold.ttf', 'Courier New.ttf'],
        'verdana' => ['Verdana.ttf', 'Verdana-Bold.ttf'],
        'arial' => ['Arial.ttf', 'Arial Bold.ttf'],
        'helvetica' => ['Helvetica.ttc', 'Helvetica.dfont'],
        'opensans' => ['OpenSans-Regular.ttf', 'OpenSans.ttf', 'OpenSans-VariableFont_wdth,wght.ttf'],
        'cormorantsc' => ['CormorantSC-Regular.ttf'],
        'encodesanssemicondensed' => ['EncodeSansSemiCondensed-Regular.ttf'],
        'meaculpa' => ['MeaCulpa-Regular.ttf'],
        'oswald' => ['Oswald-VariableFont_wght.ttf', 'Oswald-Regular.ttf'],
        'poppins' => ['Poppins-Regular.ttf']
    ];

    $systemDirs = [
        '/Library/Fonts/',
        '/Library/Fonts/Microsoft/',
        '/Library/Application Support/Microsoft/Fonts/',
        '/System/Library/Fonts/Supplemental/',
        '/System/Library/Fonts/',
        '/System/Library/Fonts/Helvetica/',
        '/System/Library/Fonts/Cache/',
        '/System/Library/AssetsV2/com_apple_MobileAsset_Font6/',
        // Docker image: Debian fonts-open-sans and the bundled docker/fonts families
        '/usr/share/fonts/truetype/open-sans/',
        '/usr/local/share/fonts/hoakit/CormorantSC/',
        '/usr/local/share/fonts/hoakit/EncodeSansSemiCondensed/',
        '/usr/local/share/fonts/hoakit/MeaCulpa/',
        '/usr/local/share/fonts/hoakit/Oswald/',
        '/usr/local/share/fonts/hoakit/Poppins/'
    ];

    $candidates = [];
    if ($norm && isset($familyMap[$norm])) {
        foreach ($familyMap[$norm] as $fname) {
            foreach ($systemDirs as $dir) {
                $candidates[] = $dir . $fname;
            }
        }
    }

    // If the font looked like a file name, try it in common dirs
    if ($font && !isset($familyMap[$norm])) {
        $base = basename($font);
        foreach ($systemDirs as $dir) {
            $candidates[] = $dir . $base;
        }
    }

    // Serif-forward fallbacks when a serif family was requested
    $isSerifRequested = in_array($norm, ['garamond', 'georgia', 'timesnewroman', 'times', 'serif'], true);
    if ($isSerifRequested) {
        $serifFallbacks = ['Georgia.ttf', 'Times New Roman.ttf', 'TimesNewRoman.ttf', 'Times.ttc', 'Palatino.ttc'];
        foreach ($serifFallbacks as $sf) {
            foreach ($systemDirs as $dir) {
                $candidates[] = $dir . $sf;
            }
        }
    }

    // General fallbacks (last resort)
    $candidates[] = '/System/Library/Fonts/Supplemental/Helvetica.ttc';
    $candidates[] = '/Library/Fonts/Helvetica.ttf';
    $candidates[] = '/System/Library/Fonts/Supplemental/Arial.ttf';
    $candidates[] = '/Library/Fonts/Arial.ttf';

    foreach ($candidates as $c) {
        if ($c && file_exists($c)) {
            return $c;
        }
    }
    return null;
}

// Helper: resolve an image path for overlays, constrained to current user/author cover_templates and images-md
function resolve_local_image($pathOrUrl, $isAuthorMode, $authorId, $userId, $url_base, $authorfiles_segment, $userfiles_segment, $path_authorfiles, $path_userfiles, $path_gendocs_abs, $path_cover_templates_global, $url_cover_templates_global)
{
    if (!$pathOrUrl) return null;

    // Decode XML/HTML entities from SVG attrs (e.g., &amp; in query strings)
    // so parse_url/parse_str can detect path=... parameters.
    $pathOrUrl = html_entity_decode($pathOrUrl, ENT_QUOTES | ENT_XML1);

    // If a file_functions URL with path=... is provided, extract the path parameter for direct resolution
    $parsed = parse_url($pathOrUrl);
    if (!empty($parsed['query'])) {
        parse_str($parsed['query'], $qs);
        if (!empty($qs['path'])) {
            $pathOrUrl = $qs['path'];
        }
    }

    // Normalize absolute HTTP(S) URLs to path form for filesystem mapping
    // only after query extraction above.
    if (preg_match('#^https?://#i', $pathOrUrl)) {
        $u = parse_url($pathOrUrl);
        if (!empty($u['path'])) {
            $pathOrUrl = rawurldecode($u['path']);
        }
    }

    // Normalize leading slash paths (e.g. /docs_factory/...).
    $pathOrUrl = ltrim($pathOrUrl, '/');

    // Normalize common relative prefixes into absolute filesystem paths for direct file_exists checks
    $normPath = $pathOrUrl;
    // Strip leading docs_factory/
    if (strpos($normPath, 'docs_factory/') === 0) {
        $normPath = substr($normPath, strlen('docs_factory/'));
    }
    // authorfiles
    if (strpos($normPath, 'authorfiles/') === 0 && $path_authorfiles) {
        $candidate = rtrim($path_authorfiles, '/\\') . '/' . substr($normPath, strlen('authorfiles/'));
        if (is_file($candidate)) return $candidate;
    }
    // userfiles
    if (strpos($normPath, 'userfiles/') === 0 && $path_userfiles) {
        $candidate = rtrim($path_userfiles, '/\\') . '/' . substr($normPath, strlen('userfiles/'));
        if (is_file($candidate)) return $candidate;
    }
    // publications cover templates (global)
    if (strpos($normPath, 'publications/cover_templates/') === 0 && $path_cover_templates_global) {
        $candidate = rtrim($path_cover_templates_global, '/\\') . '/' . substr($normPath, strlen('publications/cover_templates/'));
        if (is_file($candidate)) return $candidate;
    }
    // Author-mode publication-relative path (templates/...)
    if ($isAuthorMode && $authorId && strpos($normPath, 'templates/') === 0 && $path_authorfiles) {
        $candidate = rtrim($path_authorfiles, '/\\') . '/' . $authorId . '/' . $normPath;
        if (is_file($candidate)) return $candidate;
    }
    // Author-mode publication-relative path without templates/ prefix
    // e.g., Directors_Handbook/images-md/meadow.jpg
    if ($isAuthorMode && $authorId && strpos($normPath, 'templates/') !== 0 && strpos($normPath, 'documents/') !== 0 && $path_authorfiles) {
        $candidate = rtrim($path_authorfiles, '/\\') . '/' . $authorId . '/templates/' . $normPath;
        if (is_file($candidate)) return $candidate;
    }
    // User-mode publication-relative path (documents/...)
    if (!$isAuthorMode && $userId && strpos($normPath, 'documents/') === 0 && $path_userfiles) {
        $candidate = rtrim($path_userfiles, '/\\') . '/' . $userId . '/' . $normPath;
        if (is_file($candidate)) return $candidate;
    }
    // User-mode publication-relative path without documents/ prefix
    if (!$isAuthorMode && $userId && strpos($normPath, 'templates/') !== 0 && strpos($normPath, 'documents/') !== 0 && $path_userfiles) {
        $candidate = rtrim($path_userfiles, '/\\') . '/' . $userId . '/documents/' . $normPath;
        if (is_file($candidate)) return $candidate;
    }

    $candidates = [];
    if ($isAuthorMode && $authorId) {
        $candidates[] = [
            'dir' => rtrim($path_authorfiles, '/\\') . '/' . $authorId . '/images-md/',
            'url' => $url_base . $authorfiles_segment . $authorId . '/images-md/'
        ];
        $candidates[] = [
            'dir' => rtrim($path_authorfiles, '/\\') . '/' . $authorId . '/cover_templates/',
            'url' => $url_base . $authorfiles_segment . $authorId . '/cover_templates/'
        ];
    }
    if (!$isAuthorMode && $userId) {
        $candidates[] = [
            'dir' => rtrim($path_userfiles, '/\\') . '/' . $userId . '/images-md/',
            'url' => $url_base . $userfiles_segment . $userId . '/images-md/'
        ];
        $candidates[] = [
            'dir' => rtrim($path_userfiles, '/\\') . '/' . $userId . '/cover_templates/',
            'url' => $url_base . $userfiles_segment . $userId . '/cover_templates/'
        ];
    }
    // Allow shared covers for read-only overlays
    $candidates[] = [
        'dir' => rtrim($path_cover_templates_global, '/\\') . '/',
        'url' => $url_cover_templates_global
    ];

    foreach ($candidates as $c) {
        $dir = $c['dir'];
        $url = $c['url'];
        // URL match
        if (strpos($pathOrUrl, $url) === 0) {
            $local = realpath($dir . str_replace($url, '', $pathOrUrl));
            if ($local && strpos($local, realpath($dir)) === 0 && is_file($local)) {
                return $local;
            }
        }
        // Relative match
        $local = realpath($dir . $pathOrUrl);
        if ($local && strpos($local, realpath($dir)) === 0 && is_file($local)) {
            return $local;
        }
    }
    return null;
}

// Helper: rewrite <image> href/xlink:href values in an SVG to point to local file:// paths for rasterization
function localize_svg_image_hrefs($svgString, callable $resolver)
{
    if (!$svgString) return $svgString;

    // DOM load gives us safer attribute editing than regex for mixed namespaces
    $prevUse = libxml_use_internal_errors(true);
    $doc = new DOMDocument();
    $doc->preserveWhiteSpace = true;
    $doc->formatOutput = false;
    if (!$doc->loadXML($svgString)) {
        libxml_clear_errors();
        libxml_use_internal_errors($prevUse);
        return $svgString;
    }

    $xpath = new DOMXPath($doc);
    $xpath->registerNamespace('svg', 'http://www.w3.org/2000/svg');
    $xpath->registerNamespace('xlink', 'http://www.w3.org/1999/xlink');
    $images = $xpath->query('//svg:image');

    foreach ($images as $img) {
        $imgId = (string)$img->getAttribute('id');
        $href = $img->getAttribute('href');
        if (!$href) {
            $href = $img->getAttribute('xlink:href');
        }
        if (!$href) continue;

        // Keep the main cover photo anchored to the right and scaled to fill.
        if (in_array($imgId, ['photo-1', 'photo_1', 'photo_x5F_1', 'photo_x5f_1', 'photo'], true)) {
            $img->setAttribute('preserveAspectRatio', 'xMaxYMid slice');
            if ($img->hasAttribute('x')) {
                $img->setAttribute('x', '0');
            }
        }

        $localPath = $resolver($href);
        if (!$localPath) continue;

        $replacement = null;
        // Prefer inlining to avoid delegate/network/policy issues during rasterization
        if (is_file($localPath) && is_readable($localPath) && filesize($localPath) > 0) {
            $mime = mime_content_type($localPath) ?: 'image/png';
            $data = @file_get_contents($localPath);
            if ($data !== false && $data !== '') {
                $replacement = 'data:' . $mime . ';base64,' . base64_encode($data);
            }
        }

        if (!$replacement) {
            // Fallback to file:// so librsvg/Imagick can load without network access; encode spaces to avoid parse errors
            $replacement = (stripos($localPath, 'file://') === 0)
                ? $localPath
                : 'file://' . str_replace(' ', '%20', $localPath);
        }

        $img->setAttribute('href', $replacement);
        $img->setAttribute('xlink:href', $replacement);
    }

    $out = $doc->saveXML();
    libxml_clear_errors();
    libxml_use_internal_errors($prevUse);
    return $out ?: $svgString;
}

// Helper: rewrite saved SVG background image hrefs safely (without cascading string replacements)
function rewrite_saved_svg_background_href($svgString, $replacementHref, $matchHints = [])
{
    if (!$svgString || !$replacementHref) return $svgString;

    $prevUse = libxml_use_internal_errors(true);
    $doc = new DOMDocument();
    $doc->preserveWhiteSpace = true;
    $doc->formatOutput = false;
    if (!$doc->loadXML($svgString)) {
        libxml_clear_errors();
        libxml_use_internal_errors($prevUse);
        return $svgString;
    }

    $xpath = new DOMXPath($doc);
    $xpath->registerNamespace('svg', 'http://www.w3.org/2000/svg');
    $images = $xpath->query('//svg:image');

    $idTargets = ['photo-1', 'photo_1', 'photo_x5F_1', 'photo_x5f_1', 'photo'];
    $hintStrings = [];
    foreach ((array)$matchHints as $hint) {
        if (!is_string($hint) || $hint === '') continue;
        $hintStrings[] = $hint;
    }

    $updated = 0;
    foreach ($images as $img) {
        // Editable overlay images are not the replaceable background photo, regardless of their names.
        $inOverlay = false;
        for ($parent = $img->parentNode; $parent instanceof DOMElement; $parent = $parent->parentNode) {
            if ($parent->getAttribute('id') === 'hoakit-overlays') {
                $inOverlay = true;
                break;
            }
        }
        if ($inOverlay) continue;
        $id = strtolower((string)$img->getAttribute('id'));
        $href = (string)$img->getAttribute('href');
        if ($href === '') {
            $href = (string)$img->getAttribute('xlink:href');
        }

        $shouldReplace = in_array($id, array_map('strtolower', $idTargets), true);
        if (!$shouldReplace && $href !== '') {
            foreach ($hintStrings as $hint) {
                if ($hint !== '' && strpos($href, $hint) !== false) {
                    $shouldReplace = true;
                    break;
                }
            }
        }

        if ($shouldReplace) {
            $img->setAttribute('href', $replacementHref);
            $img->setAttribute('xlink:href', $replacementHref);
            // Keep the main cover photo anchored to the right and scaled to fill.
            if (in_array((string)$img->getAttribute('id'), $idTargets, true)) {
                $img->setAttribute('preserveAspectRatio', 'xMaxYMid slice');
                if ($img->hasAttribute('x')) {
                    $img->setAttribute('x', '0');
                }
            }
            $updated++;
        }
    }

    if ($updated === 0) error_log('[compose_cover] No background image matched the saved photo metadata; image hrefs preserved.');

    $out = $doc->saveXML();
    libxml_clear_errors();
    libxml_use_internal_errors($prevUse);
    return $out ?: $svgString;
}

// Helper: wrap text to width using font metrics
function wrap_text_to_width($image, $draw, $text, $maxWidth)
{
    $words = preg_split('/\s+/', $text);
    $lines = [];
    $current = '';
    foreach ($words as $word) {
        $test = trim($current === '' ? $word : $current . ' ' . $word);
        $metrics = $image->queryFontMetrics($draw, $test);
        if ($metrics && $metrics['textWidth'] > $maxWidth && $current !== '') {
            $lines[] = $current;
            $current = $word;
        } else {
            $current = $test;
        }
    }
    if ($current !== '') {
        $lines[] = $current;
    }
    return $lines;
}

// Helper: copy a photo into the publication images-md folder and return [localPath, servedUrl, relativePath]
function materialize_cover_photo($pathOrUrl, $outputDir, $outputUrlBase)
{
    if (!$pathOrUrl || !$outputDir || !$outputUrlBase) return [null, null];

    $normalizePhotoBasename = function ($raw) {
        $name = (string)$raw;
        // Collapse accidental multi-encoding (%2520 -> %20 -> space)
        for ($i = 0; $i < 3; $i++) {
            $decoded = rawurldecode($name);
            if ($decoded === $name) break;
            $name = $decoded;
        }
        // Keep filename safe but human-readable.
        $name = str_replace(["\r", "\n", "\t"], ' ', $name);
        $name = preg_replace('/\s+/', ' ', $name);
        $name = trim((string)$name);
        return $name;
    };

    $baseName = basename(parse_url($pathOrUrl, PHP_URL_PATH) ?: $pathOrUrl);
    $baseName = $normalizePhotoBasename($baseName);
    if (!$baseName) return [null, null];
    $destPath = rtrim($outputDir, '/\\') . '/' . $baseName;
    $destUrl = $outputUrlBase . rawurlencode($baseName);
    $destRel = null;

    // If a previously encoded duplicate already exists, prefer that existing file
    // while still keeping canonical naming for new writes.
    $encodedOnce = rawurlencode($baseName);
    $encodedTwice = rawurlencode($encodedOnce);
    $existingVariants = [
        $destPath,
        rtrim($outputDir, '/\\') . '/' . $encodedOnce,
        rtrim($outputDir, '/\\') . '/' . $encodedTwice,
    ];
    foreach ($existingVariants as $existingPath) {
        if (is_file($existingPath) && filesize($existingPath) > 0) {
            $existingBase = basename($existingPath);
            $destPath = $existingPath;
            $destUrl = $outputUrlBase . rawurlencode($existingBase);
            break;
        }
    }

    // Derive relative path under docs_factory for YAML storage
    if (!empty($GLOBALS['path_authorfiles']) && !empty($GLOBALS['path_userfiles'])) {
        $rootAuth = rtrim($GLOBALS['path_authorfiles'], '/\\') . '/';
        $rootUser = rtrim($GLOBALS['path_userfiles'], '/\\') . '/';
        if (strpos($destPath, $rootAuth) === 0) {
            $destRel = 'docs_factory/authorfiles/' . ltrim(substr($destPath, strlen($rootAuth)), '/\\');
        } elseif (strpos($destPath, $rootUser) === 0) {
            $destRel = 'docs_factory/userfiles/' . ltrim(substr($destPath, strlen($rootUser)), '/\\');
        }
    }

    // If already present, just use it
    if (is_file($destPath) && filesize($destPath) > 0) {
        return [$destPath, $destUrl, $destRel];
    }

    // Try to resolve a readable source on disk
    global $isAuthorMode, $authorId, $userId, $url_base, $authorfiles_segment, $userfiles_segment, $path_authorfiles, $path_userfiles, $path_gendocs_abs, $path_cover_templates_global, $url_cover_templates_global;
    guardCatalogWritePaths([$destPath], $path_authorfiles);
    $srcPath = resolve_local_image($pathOrUrl, $isAuthorMode, $authorId, $userId, $url_base, $authorfiles_segment, $userfiles_segment, $path_authorfiles, $path_userfiles, $path_gendocs_abs, $path_cover_templates_global, $url_cover_templates_global);
    // Additional mapping: if path is a cover_templates URL or file_utils query, derive directly
    if (!$srcPath) {
        $candidate = null;
        if (strpos($pathOrUrl, 'cover_templates/') !== false) {
            $candidate = rtrim($path_cover_templates_global ?? '', '/\\') . '/' . $baseName;
        } else {
            // If file_functions.php?path=... provided, extract that path
            $parts = parse_url($pathOrUrl);
            if (!empty($parts['query'])) {
                parse_str($parts['query'], $q);
                if (!empty($q['path'])) {
                    $cleanPath = ltrim($q['path'], '/');
                    // Map docs_factory/publications/cover_templates/... directly
                    if (strpos($cleanPath, 'publications/cover_templates/') !== false) {
                        $candidate = rtrim($path_cover_templates_global ?? '', '/\\') . '/' . basename($cleanPath);
                    }
                }
            }
        }
        if ($candidate && is_file($candidate)) {
            $srcPath = $candidate;
        }
    }

    if ($srcPath && is_file($srcPath)) {
        if (@copy($srcPath, $destPath)) {
            return [$destPath, $destUrl, $destRel];
        }
    }

    // As a fallback, download to temp then copy
    if (preg_match('#^https?://#i', $pathOrUrl)) {
        $tmp = tempnam(sys_get_temp_dir(), 'cover_photo_dl_');
        $ctx = stream_context_create([
            'ssl' => [
                'verify_peer' => false,
                'verify_peer_name' => false
            ]
        ]);
        $data = @file_get_contents($pathOrUrl, false, $ctx);
        if ($data !== false && $data !== '') {
            file_put_contents($tmp, $data);
            if (@copy($tmp, $destPath)) {
                @unlink($tmp);
                return [$destPath, $destUrl, $destRel];
            }
            @unlink($tmp);
        }
        @unlink($tmp);
    }

    return [null, null, null];
}

// Helper: build a filesystem-relative href from one directory to a file path (for SVG image href)
function build_relative_href($fromDir, $toPath)
{
    if (!$fromDir || !$toPath) return null;
    $fromReal = realpath($fromDir);
    $toReal = realpath($toPath);
    if (!$fromReal || !$toReal) return null;

    $fromNorm = str_replace('\\', '/', rtrim($fromReal, '/'));
    $toNorm = str_replace('\\', '/', $toReal);

    $fromParts = explode('/', ltrim($fromNorm, '/'));
    $toParts = explode('/', ltrim($toNorm, '/'));

    // If on Windows with different drive roots, don't attempt relative path
    if (
        isset($fromParts[0], $toParts[0]) &&
        preg_match('/^[A-Za-z]:$/', $fromParts[0]) &&
        strcasecmp($fromParts[0], $toParts[0]) !== 0
    ) {
        return null;
    }

    while (!empty($fromParts) && !empty($toParts) && $fromParts[0] === $toParts[0]) {
        array_shift($fromParts);
        array_shift($toParts);
    }

    $up = array_fill(0, count($fromParts), '..');
    $relParts = array_merge($up, $toParts);
    $rel = implode('/', $relParts);

    return $rel !== '' ? $rel : basename($toNorm);
}

try {
    // Target render for letter at 600 ppi (8.5" x 11" => 5100 x 6600)
    $ppi = 600;
    $targetWidth = (int) round(8.5 * $ppi);
    $targetHeight = (int) round(11 * $ppi);

    // Use a lower read density for SVG to avoid delegate/memory failures, then scale to target
    $readPpi = ($templateExt === 'svg') ? 300 : $ppi;

    // Quick delegate check so we fail early with a clear message if SVG/PDF support is missing
    $imagickVersion = Imagick::getVersion();
    $svgFormats = Imagick::queryFormats('SVG');
    $pdfFormats = Imagick::queryFormats('PDF');
    if ($templateExt === 'svg' && empty($svgFormats)) {
        throw new Exception('Imagick is missing an SVG delegate (install librsvg/inkscape or enable svg policy).');
    }
    if ($templateExt === 'pdf' && empty($pdfFormats)) {
        throw new Exception('Imagick is missing a PDF delegate (install ghostscript or enable pdf policy).');
    }

    // Load template at high resolution to preserve detail before scaling to the target canvas
    // If SVG, try direct rsvg-convert first to avoid ImageMagick delegate issues
    $img = null;
    if ($templateExt === 'svg') {
        // Even for template SVGs, prefer the already localized temp path if set
        if ($pdfSvgSourcePath === null) {
            $pdfSvgSourcePath = $templatePath;
        }
        $rsvgBin = trim((string) @shell_exec('command -v rsvg-convert 2>/dev/null'));
        $fallbackBins = [
            '/usr/local/bin/rsvg-convert',
            '/opt/homebrew/bin/rsvg-convert',
            '/usr/bin/rsvg-convert'
        ];
        foreach ($fallbackBins as $fb) {
            if (!$rsvgBin && is_file($fb) && is_executable($fb)) {
                $rsvgBin = $fb;
            }
        }

        if ($rsvgBin) {
            $tmpSvgPng = tempnam(sys_get_temp_dir(), 'cover_svg_direct_') . '.png';
            $cmd = escapeshellcmd($rsvgBin) . ' --dpi-x ' . escapeshellarg((string)$readPpi) . ' --dpi-y ' . escapeshellarg((string)$readPpi) . ' -f png -o ' . escapeshellarg($tmpSvgPng) . ' ' . escapeshellarg($templatePath);
            $ret = 0;
            $out = [];
            @exec($cmd, $out, $ret);
            $fs = (is_file($tmpSvgPng) ? filesize($tmpSvgPng) : 0);
            if ($ret === 0 && $fs > 0) {
                try {
                    $img = new Imagick($tmpSvgPng);
                    @unlink($tmpSvgPng);
                } catch (Exception $rsvgLoadEx) {
                    @unlink($tmpSvgPng);
                    $img = null;
                }
            } else {
                @unlink($tmpSvgPng);
            }
        }
    }

    // Fallback to Imagick reading (PDF or SVG if rsvg was unavailable/failed)
    if (!$img) {
        $img = new Imagick();
        $img->setResolution($readPpi, $readPpi);
        $img->setImageUnits(Imagick::RESOLUTION_PIXELSPERINCH);
        $img->setImageBackgroundColor(new ImagickPixel('white'));
        try {
            if ($templateExt === 'pdf') {
                $img->readImage($templatePath . '[0]');
            } else {
                $svgBlob = file_get_contents($templatePath);
                if ($svgBlob === false || strlen($svgBlob) === 0) {
                    throw new Exception('SVG template could not be read from disk.');
                }
                $img->readImageBlob($svgBlob);
            }
        } catch (Exception $readEx) {
            throw $readEx;
        }
    }

    // Ensure we actually loaded at least one frame (delegate issues can produce empties)
    $frames = 0;
    $geomW = 0;
    $geomH = 0;
    $format = 'unknown';
    try {
        $frames = $img->getNumberImages();
        $geomW = $img->getImageWidth();
        $geomH = $img->getImageHeight();
        $format = $img->getImageFormat() ?: 'unknown';
    } catch (Exception $geomEx) {
    }

    if ($frames < 1 || $geomW < 1 || $geomH < 1) {
        // Attempt an external rasterization fallback via rsvg-convert if available
        // Prefer PATH, but also try common Homebrew/MAMP locations
        $rsvgBin = trim((string) @shell_exec('command -v rsvg-convert 2>/dev/null'));
        $fallbackBins = [
            '/usr/local/bin/rsvg-convert',
            '/opt/homebrew/bin/rsvg-convert',
            '/usr/bin/rsvg-convert'
        ];
        foreach ($fallbackBins as $fb) {
            if (!$rsvgBin && is_file($fb) && is_executable($fb)) {
                $rsvgBin = $fb;
            }
        }

        if ($templateExt === 'svg' && $rsvgBin) {
            $tmpPng = tempnam(sys_get_temp_dir(), 'cover_svg_') . '.png';
            // rsvg-convert uses dpi switches; scale to readPpi, we will later resize to target 600ppi letter
            $cmd = escapeshellcmd($rsvgBin) . ' --dpi-x ' . escapeshellarg((string)$readPpi) . ' --dpi-y ' . escapeshellarg((string)$readPpi) . ' -f png -o ' . escapeshellarg($tmpPng) . ' ' . escapeshellarg($templatePath);
            $ret = 0;
            $out = [];
            @exec($cmd, $out, $ret);
            $fs = (is_file($tmpPng) ? filesize($tmpPng) : 0);
            if ($ret === 0 && $fs > 0) {
                $img = new Imagick();
                $img->readImage($tmpPng);
                @unlink($tmpPng);
                try {
                    $frames = $img->getNumberImages();
                    $geomW = $img->getImageWidth();
                    $geomH = $img->getImageHeight();
                    $format = $img->getImageFormat() ?: 'unknown';
                } catch (Exception $fallbackGeomEx) {
                    $frames = 0;
                    $geomW = 0;
                    $geomH = 0;
                }
            } else {
                @unlink($tmpPng);
            }
        }
    }

    if ($frames < 1 || $geomW < 1 || $geomH < 1) {
        throw new Exception('Template could not be rasterized (delegate blocked or produced empty image). Check ImageMagick policy.xml and ensure librsvg/ghostscript or rsvg-convert are available.');
    }

    try {
        $img->setImageAlphaChannel(Imagick::ALPHACHANNEL_ACTIVATE);
    } catch (Exception $alphaEx) {
        // Some delegate paths can produce objects that reject alpha toggles.
        // Continue; flatten/write below may still succeed.
        error_log('[compose_cover] warning: setImageAlphaChannel skipped: ' . $alphaEx->getMessage());
    }

    // For merged SVGs (already fully composed), skip trimming to avoid shifting overlays
    if (!$mergedSvg) {
        // Center artwork by trimming white margins with fuzz, then re-extend to original canvas
        $origWidth = $img->getImageWidth();
        $origHeight = $img->getImageHeight();
        $trimmed = clone $img;
        $trimmed->setImageBackgroundColor(new ImagickPixel('white'));
        $trimmed->setImageAlphaChannel(Imagick::ALPHACHANNEL_DEACTIVATE);
        $trimmed->trimImage(15); // allow fuzz for near-white background
        $trimmed->setImagePage(0, 0, 0, 0);
        $trimW = $trimmed->getImageWidth();
        $trimH = $trimmed->getImageHeight();
        if ($trimW > 50 && $trimH > 50 && $trimW <= $origWidth && $trimH <= $origHeight) {
            $xOff = (int) max(0, ($origWidth - $trimW) / 2);
            $yOff = (int) max(0, ($origHeight - $trimH) / 2);
            $trimmed->extentImage($origWidth, $origHeight, $xOff, $yOff);
            $img->clear();
            $img->destroy();
            $img = $trimmed;
        } else {
            $trimmed->clear();
            $trimmed->destroy();
        }
    }

    // Flatten on white to avoid transparent background.
    // For merged SVGs, skip flatten because this branch is prone to producing
    // empty Imagick objects on some templates (notably cover-example-2.svg).
    $img->setImageBackgroundColor(new ImagickPixel('white'));
    if (!$mergedSvg) {
        try {
            $flattened = $img->mergeImageLayers(Imagick::LAYERMETHOD_FLATTEN);
            if ($flattened instanceof Imagick) {
                $framesAfterFlatten = 0;
                $wAfterFlatten = 0;
                $hAfterFlatten = 0;
                try {
                    $framesAfterFlatten = $flattened->getNumberImages();
                    $wAfterFlatten = $flattened->getImageWidth();
                    $hAfterFlatten = $flattened->getImageHeight();
                } catch (Exception $flattenMetricsEx) {
                    // Keep defaults to force fallback to original image.
                }

                if ($framesAfterFlatten > 0 && $wAfterFlatten > 0 && $hAfterFlatten > 0) {
                    $img = $flattened;
                } else {
                    error_log('[compose_cover] warning: mergeImageLayers returned empty image; using pre-flatten image');
                    $flattened->clear();
                    $flattened->destroy();
                }
            }
        } catch (Exception $flattenEx) {
            error_log('[compose_cover] warning: mergeImageLayers skipped: ' . $flattenEx->getMessage());
        }
    }
    $img->setImageUnits(Imagick::RESOLUTION_PIXELSPERINCH);
    $img->setIteratorIndex(0);
    // Set format and compression according to requested export
    if ($outExt === 'jpg') {
        $img->setImageFormat('jpeg');
        $img->setImageCompression(Imagick::COMPRESSION_JPEG);
        if ($exportQuality !== null) {
            $img->setImageCompressionQuality((int) $exportQuality);
        }
        // JPEG cannot carry alpha; ensure flattened already
    } else {
        $img->setImageFormat('png');
        $img->setImageAlphaChannel(Imagick::ALPHACHANNEL_ACTIVATE);
    }

    foreach ($elements as $el) {
        if (!is_array($el)) continue;
        $type = $el['type'] ?? 'text';
        $x = isset($el['x']) ? (float) $el['x'] : 0;
        $y = isset($el['y']) ? (float) $el['y'] : 0;
        $width = isset($el['width']) ? (float) $el['width'] : 0;
        $height = isset($el['height']) ? (float) $el['height'] : 0;
        $color = $el['color'] ?? '#000000';
        $opacity = isset($el['opacity']) ? max(0.0, min(1.0, (float) $el['opacity'])) : 1.0;

        if ($type === 'text') {
            $text = $el['text'] ?? '';
            if ($text === '') continue;
            $font = $el['font']['family'] ?? null;
            $fontSize = isset($el['font']['size']) ? (float) $el['font']['size'] : 14;
            $fontWeight = $el['font']['weight'] ?? 'normal';
            $fontStyle = $el['font']['style'] ?? 'normal';

            $draw = new ImagickDraw();
            $fontPath = resolve_font_path($font);
            if ($fontPath) {
                $draw->setFont($fontPath);
            } elseif ($font) {
                // Hint desired family even if path not resolved; Imagick may pick closest match
                $draw->setFontFamily($font);
                // Prefer serif fallback if a serif family was requested and no path was found
                $serifFallback = ['Garamond', 'Georgia', 'Times New Roman', 'Times', 'Palatino'];
                if (in_array($font, $serifFallback, true)) {
                    $draw->setFontFamily('Times New Roman');
                }
            }
            $draw->setFontSize($fontSize);
            $draw->setFillColor(new ImagickPixel($color));
            $draw->setFillOpacity($opacity);
            if ($fontWeight) {
                $weightNorm = strtolower((string) $fontWeight);
                if (is_numeric($fontWeight)) {
                    $draw->setFontWeight((int) $fontWeight);
                } elseif ($weightNorm === 'bold' || $weightNorm === '700') {
                    $draw->setFontWeight(700);
                }
            }
            if ($fontStyle) {
                $styleNorm = strtolower((string) $fontStyle);
                if ($styleNorm === 'italic' || $styleNorm === 'oblique') {
                    $draw->setFontStyle(Imagick::STYLE_ITALIC);
                }
            }

            $maxWidth = $width > 0 ? $width : ($img->getImageWidth() * 0.8);
            $lines = wrap_text_to_width($img, $draw, $text, $maxWidth);
            $lineHeight = $img->queryFontMetrics($draw, 'Mg')['textHeight'] ?? ($fontSize * 1.2);
            $cursorY = $y;
            try {
                foreach ($lines as $line) {
                    $img->annotateImage($draw, $x, $cursorY, 0, $line);
                    $cursorY += $lineHeight;
                }
            } catch (Exception $textEx) {
                // Skip text rendering if font resolution fails
                continue;
            }
        } elseif ($type === 'image') {
            $imgPath = resolve_local_image(
                $el['imagePath'] ?? null,
                $isAuthorMode,
                $authorId,
                $userId,
                $url_base,
                $authorfiles_segment,
                $userfiles_segment,
                $path_authorfiles,
                $path_userfiles,
                $path_gendocs_abs,
                $path_cover_templates_global,
                $url_cover_templates_global
            );
            if (!$imgPath) continue;
            if ($width <= 0 || $height <= 0) continue;
            try {
                $overlay = new Imagick();
                $overlay->readImage($imgPath);
                $overlay->resizeImage((int) $width, (int) $height, Imagick::FILTER_LANCZOS, 1);
                if ($opacity < 1.0) {
                    $overlay->setImageAlphaChannel(Imagick::ALPHACHANNEL_ACTIVATE);
                    $overlay->evaluateImage(Imagick::EVALUATE_MULTIPLY, $opacity, Imagick::CHANNEL_ALPHA);
                }
                $img->compositeImage($overlay, Imagick::COMPOSITE_DEFAULT, (int) $x, (int) $y);
                $overlay->clear();
                $overlay->destroy();
            } catch (Exception $ex) {
                throw new Exception('Overlay image failed for ' . ($el['imagePath'] ?? 'unknown') . ': ' . $ex->getMessage());
            }
        } elseif ($type === 'shape') {
            $shapeKind = $el['shape'] ?? 'rect';
            $fill = $el['fill'] ?? $color;
            $stroke = $el['stroke'] ?? 'none';
            $strokeWidth = isset($el['strokeWidth']) ? (float) $el['strokeWidth'] : 0;
            $rotation = isset($el['rotation']) ? (float) $el['rotation'] : 0.0;
            $flipX = !empty($el['flipX']) ? -1.0 : 1.0;
            $flipY = !empty($el['flipY']) ? -1.0 : 1.0;

            // Helper to apply rotation/flip around center
            $cx = $x + $width / 2;
            $cy = $y + $height / 2;
            $rad = deg2rad($rotation);
            $cosr = cos($rad);
            $sinr = sin($rad);
            $tx = function ($px, $py) use ($cx, $cy, $flipX, $flipY, $cosr, $sinr) {
                $dx = $px - $cx;
                $dy = $py - $cy;
                $dx *= $flipX;
                $dy *= $flipY;
                $rx = $dx * $cosr - $dy * $sinr;
                $ry = $dx * $sinr + $dy * $cosr;
                return [$cx + $rx, $cy + $ry];
            };

            $draw = new ImagickDraw();
            $draw->setFillColor(new ImagickPixel($fill));
            $draw->setFillOpacity($opacity);
            if ($stroke !== 'none' && $strokeWidth > 0) {
                $draw->setStrokeColor(new ImagickPixel($stroke));
                $draw->setStrokeWidth($strokeWidth);
            } else {
                $draw->setStrokeColor(new ImagickPixel('transparent'));
                $draw->setStrokeWidth(0);
            }

            if ($shapeKind === 'ellipse') {
                // Ellipse supports rotation via annotate with translate/rotate
                $draw->push();
                $draw->translate($cx, $cy);
                $draw->rotate($rotation);
                $draw->scale($flipX, $flipY);
                $draw->ellipse(0, 0, $width / 2, $height / 2, 0, 360);
                $draw->pop();
            } elseif ($shapeKind === 'polygon' && !empty($el['points']) && is_array($el['points'])) {
                $pts = [];
                foreach ($el['points'] as $p) {
                    $px = isset($p['x']) ? (float) $p['x'] : 0.0;
                    $py = isset($p['y']) ? (float) $p['y'] : 0.0;
                    [$fx, $fy] = $tx($px, $py);
                    $pts[] = ['x' => $fx, 'y' => $fy];
                }
                $draw->polygon($pts);
            } elseif ($shapeKind === 'path' && !empty($el['pathData'])) {
                // Render complex paths via an SVG snippet and composite
                $viewW = max(1, (float) ($el['pathViewW'] ?? $el['baseWidth'] ?? $width));
                $viewH = max(1, (float) ($el['pathViewH'] ?? $el['baseHeight'] ?? $height));
                $targetW = max(1, (float) ($width ?: $viewW));
                $targetH = max(1, (float) ($height ?: $viewH));
                $scaleX = $targetW / $viewW;
                $scaleY = $targetH / $viewH;
                $offX = isset($el['pathOffsetX']) ? (float) $el['pathOffsetX'] : 0.0;
                $offY = isset($el['pathOffsetY']) ? (float) $el['pathOffsetY'] : 0.0;
                $fx = $flipX;
                $fy = $flipY;
                $rot = $rotation;
                $pathTransform = "translate({$x},{$y}) translate(" . ($targetW / 2) . "," . ($targetH / 2) . ") rotate({$rot}) translate(-" . ($targetW / 2) . ",-" . ($targetH / 2) . ") scale(" . ($scaleX * $fx) . "," . ($scaleY * $fy) . ") translate(-{$offX},-{$offY})";
                $svg = "<?xml version='1.0' encoding='UTF-8'?>" .
                    "<svg xmlns='http://www.w3.org/2000/svg' width='{$targetWidth}' height='{$targetHeight}' viewBox='0 0 {$targetWidth} {$targetHeight}'>" .
                    "<path d='" . htmlspecialchars($el['pathData'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "' transform='{$pathTransform}' fill='{$fill}' fill-opacity='{$opacity}' stroke='{$stroke}' stroke-width='{$strokeWidth}' />" .
                    "</svg>";
                $overlay = new Imagick();
                $overlay->readImageBlob($svg);
                $overlay->setImageFormat('png');
                $img->compositeImage($overlay, Imagick::COMPOSITE_DEFAULT, 0, 0);
                $overlay->clear();
                $overlay->destroy();
            } elseif ($shapeKind === 'line') {
                [$x1, $y1] = $tx($x, $y);
                [$x2, $y2] = $tx($x + $width, $y + $height);
                $draw->line($x1, $y1, $x2, $y2);
            } else {
                // Rect (default) with rotation/flip
                [$p1x, $p1y] = $tx($x, $y);
                [$p2x, $p2y] = $tx($x + $width, $y);
                [$p3x, $p3y] = $tx($x + $width, $y + $height);
                [$p4x, $p4y] = $tx($x, $y + $height);
                $draw->polygon([
                    ['x' => $p1x, 'y' => $p1y],
                    ['x' => $p2x, 'y' => $p2y],
                    ['x' => $p3x, 'y' => $p3y],
                    ['x' => $p4x, 'y' => $p4y]
                ]);
            }
            // Only draw direct shapes (rect/ellipse/polygon/line); path handled via SVG above
            if ($shapeKind !== 'path') {
                $img->drawImage($draw);
            }
        }
    }

    // Normalize output to 600 ppi letter dimensions so downstream previews and exports align
    $img->setImageResolution($ppi, $ppi);
    $img->setImageUnits(Imagick::RESOLUTION_PIXELSPERINCH);
    $img->resizeImage($targetWidth, $targetHeight, Imagick::FILTER_LANCZOS, 1);

    $outPath = rtrim(($coverDir ?: $outputDir), '/\\') . '/' . basename($outputName);
    $outUrl = ($coverUrlBase ?: $outputUrlBase) . rawurlencode(basename($outputName));
    $imgWidth = $img->getImageWidth();
    $imgHeight = $img->getImageHeight();

    if (!$forceOverwrite && file_exists($outPath)) {
        http_response_code(409);
        echo json_encode([
            'success' => false,
            'conflict' => true,
            'error' => 'Output already exists'
        ]);
        exit;
    }

    // JPEG cannot represent transparency. In merged-SVG compose flows we may keep
    // alpha to avoid delegate failures, so force a white canvas composite for
    // primary JPEG output to prevent black background fills.
    if ($outExt === 'jpg') {
        try {
            $jpgCanvas = new Imagick();
            $jpgCanvas->newImage($imgWidth, $imgHeight, new ImagickPixel('white'), 'jpeg');
            $jpgCanvas->setImageUnits(Imagick::RESOLUTION_PIXELSPERINCH);
            $jpgCanvas->setImageResolution($ppi, $ppi);
            $jpgCanvas->compositeImage($img, Imagick::COMPOSITE_OVER, 0, 0);
            $img->clear();
            $img->destroy();
            $img = $jpgCanvas;
            $img->setImageFormat('jpeg');
            $img->setImageCompression(Imagick::COMPRESSION_JPEG);
            if ($exportQuality !== null) {
                $img->setImageCompressionQuality((int) max(1, min(100, round($exportQuality * 100))));
            }
        } catch (Exception $jpegCanvasEx) {
            error_log('[compose_cover] warning: primary JPEG white-canvas composite failed: ' . $jpegCanvasEx->getMessage());
        }
    }

    guardCatalogWritePaths([$outPath], $path_authorfiles);
    // Encode before replacing the saved cover so a failed write cannot truncate it.
    $stagedCoverPath = tempnam(dirname($outPath), '.cover-image-');
    if ($stagedCoverPath === false) {
        throw new RuntimeException('Cannot create a temporary cover image. Check that the cover folder is writable.');
    }
    try {
        try {
            $encoded = $img->writeImage($stagedCoverPath);
        } catch (ImagickException $writeError) {
            error_log('[compose_cover] image encoding failed: format=' . $outExt
                . ' dimensions=' . $imgWidth . 'x' . $imgHeight . ' destination=' . $outPath
                . ' detail=' . $writeError->getMessage());
            throw new RuntimeException('The cover image could not be encoded or written to temporary storage. '
                . 'The previously saved image has not been replaced. Please try Save again. '
                . 'Image writer: ' . $writeError->getMessage(), 0, $writeError);
        }
        clearstatcache(true, $stagedCoverPath);
        if (!$encoded || !is_file($stagedCoverPath) || filesize($stagedCoverPath) === 0) {
            throw new RuntimeException('The image writer produced no cover image. The previously saved image has not been replaced.');
        }
        $coverPermissions = is_file($outPath) ? fileperms($outPath) & 0777 : 0666 & ~umask();
        if (!chmod($stagedCoverPath, $coverPermissions)) {
            throw new RuntimeException('Cannot set permissions on the new cover image. The previously saved image has not been replaced.');
        }
        if (!rename($stagedCoverPath, $outPath)) {
            throw new RuntimeException('Cannot replace the saved cover image. Check the cover folder permissions. The previously saved image has not been replaced.');
        }
    } finally {
        if (is_file($stagedCoverPath)) unlink($stagedCoverPath);
    }

    $siblingJpgPath = null;

    // If primary output is PNG, also write a sibling JPG with white background.
    // This keeps output_jpg coherent and prevents black backgrounds from stale or
    // transparency-unaware conversions.
    if ($outExt === 'png') {
        try {
            $jpgPath = preg_replace('/\.png$/i', '.jpg', $outPath);
            if ($jpgPath && $jpgPath !== $outPath) {
                // Build JPG using an explicit white canvas to avoid black backgrounds
                // from transparency/alpha edge-cases in delegate flattening.
                $base = new Imagick($outPath);
                $canvas = new Imagick();
                $canvas->newImage($base->getImageWidth(), $base->getImageHeight(), new ImagickPixel('white'), 'jpeg');
                $canvas->setImageUnits(Imagick::RESOLUTION_PIXELSPERINCH);
                $canvas->setImageResolution($ppi, $ppi);
                $canvas->compositeImage($base, Imagick::COMPOSITE_OVER, 0, 0);
                $canvas->setImageFormat('jpeg');
                $canvas->setImageCompression(Imagick::COMPRESSION_JPEG);
                $canvas->setImageCompressionQuality(90);
                guardCatalogWritePaths([$jpgPath], $path_authorfiles);
                $canvas->writeImage($jpgPath);
                $base->clear();
                $base->destroy();
                $canvas->clear();
                $canvas->destroy();
                if (is_file($jpgPath) && filesize($jpgPath) > 0) {
                    $siblingJpgPath = $jpgPath;
                }
            }
        } catch (Exception $jpgEx) {
            error_log('[compose_cover] warning: sibling JPG generation failed: ' . $jpgEx->getMessage());
        }
    }

    // Resolve/materialize background photo before persisting merged SVG so href replacement
    // can use a stable doc-local served URL/path.
    $photoServedUrl = null;
    $photoLocalPath = null;
    $photoRelativePath = null;
    if ($bgPhotoPathOrUrl && $outputDir && $outputUrlBase) {
        [$photoLocalPath, $photoServedUrl, $photoRelativePath] = materialize_cover_photo($bgPhotoPathOrUrl, $outputDir, $outputUrlBase);
    }
    $svgUrl = null;
    $svgPath = null;
    // Persist merged SVG alongside the bitmap when an SVG payload is provided
    if ($mergedSvg) {
        $svgName = preg_replace('/\.(png|jpg|jpeg)$/i', '', basename($outputName)) . '.svg';
        $svgDir = $coverDir ?: $outputDir;
        $svgUrlBaseFinal = $coverUrlBase ?: $outputUrlBase;
        $svgPathCandidate = rtrim($svgDir, '/\\') . '/' . $svgName;
        $portableSvg = !empty($payload['portable_svg']);
        $finalSvg = $portableSvg ? $mergedSvgForRaster : $mergedSvg;
        // Enforce right-aligned fill for primary cover photo in saved SVG path.
        $finalSvg = preg_replace('/(<image[^>]*id="photo-1"[^>]*preserveAspectRatio=")([^"]*)(")/i', '$1xMaxYMid slice$3', $finalSvg, 1);
        $finalSvg = preg_replace('/(<image[^>]*id="photo-1"[^>]*\sx=")([^"]*)(")/i', '${1}0${3}', $finalSvg, 1);
        // Normalize background href in saved SVG to a stable served URL.
        // Relative paths break when SVG is loaded through file_functions.php (proxy URL base).
        $replacementHrefForSearch = $photoRelativePath ?: $photoLocalPath ?: $bgPhotoPathOrUrl;
        $replacementHref = $photoServedUrl ?: ($photoRelativePath ? ($url_base . ltrim($photoRelativePath, '/')) : null);
        if (!$replacementHref) {
            // Last-resort fallback for unusual environments.
            $replacementHref = build_relative_href($svgDir, $photoLocalPath);
        }
        if (!$replacementHref) {
            $replacementHref = $replacementHrefForSearch;
        }

        if ($replacementHref && !$portableSvg) {
            $servedBase = $url_base . $utilities_segment . 'file_functions.php';
            $finalSvg = rewrite_saved_svg_background_href($finalSvg, $replacementHref, [
                $photoServedUrl,
                $photoRelativePath,
                $photoLocalPath,
                $bgPhotoPathOrUrl,
                $replacementHrefForSearch,
                $servedBase
            ]);
        }
        if ($portableSvg) {
            $portableDoc = new DOMDocument();
            if (!$portableDoc->loadXML($finalSvg)) throw new RuntimeException('The portable cover SVG is invalid.');
            foreach ($portableDoc->getElementsByTagNameNS('*', 'image') as $image) {
                $href = $image->getAttribute('href') ?: $image->getAttributeNS('http://www.w3.org/1999/xlink', 'href');
                if (!str_starts_with($href, 'data:image/')) {
                    throw new RuntimeException('A cover image could not be embedded. Check its source image and try saving again.');
                }
            }
        }
        guardCatalogWritePaths([$svgPathCandidate], $path_authorfiles);
        $written = file_put_contents($svgPathCandidate, $finalSvg);
        if ($written !== false) {
            $svgPath = $svgPathCandidate;
            $svgUrl = $svgUrlBaseFinal . rawurlencode($svgName);
        }
    }
    // Optional: generate a vector-preserving PDF from the merged SVG; fall back to bitmap->PDF if needed
    $pdfPath = null;
    $pdfUrl = null;
    $pdfName = preg_replace('/\.(png|jpg|jpeg)$/i', '', basename($outputName)) . '.pdf';
    $pdfDir = $coverDir ?: $outputDir;
    $pdfUrlBase = $coverUrlBase ?: $outputUrlBase;

    $rsvgBin = find_rsvg_convert();
    // Prefer the final saved SVG in /cover/ so PDF generation uses the same resolved hrefs as downloads.
    $pdfSourceForVector = $svgPath ?: $pdfSvgSourcePath;
    $pdfTempLocalizedSvg = null;
    if ($pdfSourceForVector && is_file($pdfSourceForVector) && strtolower(pathinfo($pdfSourceForVector, PATHINFO_EXTENSION)) === 'svg') {
        $svgSrcRaw = @file_get_contents($pdfSourceForVector);
        if ($svgSrcRaw !== false && $svgSrcRaw !== '') {
            $svgSrcDir = dirname($pdfSourceForVector);
            $svgLocalizedForPdf = localize_svg_image_hrefs($svgSrcRaw, function ($href) use (
                $svgSrcDir,
                $isAuthorMode,
                $authorId,
                $userId,
                $url_base,
                $authorfiles_segment,
                $userfiles_segment,
                $path_authorfiles,
                $path_userfiles,
                $path_gendocs_abs,
                $path_cover_templates_global,
                $url_cover_templates_global
            ) {
                if (!$href || stripos($href, 'data:') === 0) return null;
                $localCandidate = realpath(rtrim($svgSrcDir, '/\\') . '/' . ltrim($href, '/'));
                if ($localCandidate && is_file($localCandidate)) {
                    return $localCandidate;
                }
                return resolve_local_image($href, $isAuthorMode, $authorId, $userId, $url_base, $authorfiles_segment, $userfiles_segment, $path_authorfiles, $path_userfiles, $path_gendocs_abs, $path_cover_templates_global, $url_cover_templates_global);
            });

            if ($svgLocalizedForPdf && $svgLocalizedForPdf !== $svgSrcRaw) {
                $pdfTempLocalizedSvg = tempnam(sys_get_temp_dir(), 'cover_pdf_svg_') . '.svg';
                @file_put_contents($pdfTempLocalizedSvg, $svgLocalizedForPdf);
                if (is_file($pdfTempLocalizedSvg) && filesize($pdfTempLocalizedSvg) > 0) {
                    $pdfSourceForVector = $pdfTempLocalizedSvg;
                }
            }
        }
    }

    // Generate PDF from vector artwork before considering raster fallback.
    if (!$pdfPath && $pdfSourceForVector && $rsvgBin) {
        $pdfCandidate = rtrim($pdfDir, '/\\') . '/' . $pdfName;
        guardCatalogWritePaths([$pdfCandidate], $path_authorfiles);
        // Force letter page size (612x792 pt) so the cover fills the page without margin shrink
        $cmd = escapeshellcmd($rsvgBin) . ' -f pdf --width 612 --height 792 -o ' . escapeshellarg($pdfCandidate) . ' ' . escapeshellarg($pdfSourceForVector);
        $ret = 0;
        $out = [];
        @exec($cmd, $out, $ret);
        $fs = (is_file($pdfCandidate) ? filesize($pdfCandidate) : 0);
        if ($ret === 0 && $fs > 0) {
            // Normalize page box to letter via Ghostscript and fit to page (allows scaling to fill)
            $gsBin = find_ghostscript();
            if ($gsBin) {
                $gsOut = tempnam(sys_get_temp_dir(), 'cover_letter_') . '.pdf';
                $gsCmd = escapeshellcmd($gsBin)
                    . ' -dNOPAUSE -dBATCH -dSAFER'
                    . ' -sDEVICE=pdfwrite'
                    . ' -dCompatibilityLevel=1.5'
                    . ' -dFIXEDMEDIA -dPDFFitPage'
                    . ' -sPAPERSIZE=letter'
                    . ' -o ' . escapeshellarg($gsOut)
                    . ' ' . escapeshellarg($pdfCandidate);
                $gsRet = 0;
                $gsOutArr = [];
                @exec($gsCmd . ' 2>&1', $gsOutArr, $gsRet);
                if ($gsRet === 0 && is_file($gsOut) && filesize($gsOut) > 0) {
                    @rename($gsOut, $pdfCandidate);
                } else {
                    @unlink($gsOut);
                }
            }

            $pdfPath = $pdfCandidate;
            $pdfUrl = $pdfUrlBase . rawurlencode(basename($pdfCandidate));
        } else {
            error_log('[compose_cover] warning: vector PDF generation failed (exit ' . $ret . ')');
        }
    }
    if ($pdfTempLocalizedSvg && is_file($pdfTempLocalizedSvg)) {
        @unlink($pdfTempLocalizedSvg);
    }

    // Fallback: raster PDF from the bitmap if vector render failed
    if (!$pdfPath) {
        error_log('[compose_cover] warning: using raster PDF fallback; vector cover generation was unavailable or failed');
        try {
            $imgPdf = new Imagick($outPath);
            $imgPdf->setImageUnits(Imagick::RESOLUTION_PIXELSPERINCH);
            $imgPdf->setImageResolution($ppi, $ppi);
            $imgPdf->setImageFormat('pdf');
            $pdfCandidate = rtrim($pdfDir, '/\\') . '/' . $pdfName;
            guardCatalogWritePaths([$pdfCandidate], $path_authorfiles);
            $imgPdf->writeImage($pdfCandidate);
            $imgPdf->clear();
            $imgPdf->destroy();
            if (is_file($pdfCandidate)) {
                $pdfPath = $pdfCandidate;
                $pdfUrl = $pdfUrlBase . rawurlencode(basename($pdfCandidate));
            }
        } catch (Exception $pdfEx) {
            error_log('[compose_cover] warning: raster PDF fallback failed: ' . $pdfEx->getMessage());
        }
    }

    $img->clear();
    $img->destroy();

    echo json_encode([
        'success' => true,
        'png' => $outUrl,
        'path' => $outPath,
        'width' => $imgWidth,
        'height' => $imgHeight,
        'svg' => $svgUrl,
        'svg_path' => $svgPath,
        'pdf' => $pdfUrl,
        'pdf_path' => $pdfPath,
        'cover_url_base' => $coverUrlBase,
        'cover_path' => $coverDir,
        'photo_href' => $photoServedUrl,
        'photo_path' => $photoRelativePath ?: $photoLocalPath,
        'can_write_global' => $canWriteGlobal
    ]);
    exit;
} catch (Exception $e) {
    error_log('[compose_cover] exception: ' . $e->getMessage());

    // Last-resort fallback for delegate edge-cases where Imagick ends up empty.
    // This path rasterizes the merged SVG directly and still returns success.
    $errMsg = (string) $e->getMessage();
    $canFallbackRaster = $mergedSvg &&
        stripos($errMsg, 'empty imagick object') !== false &&
        !empty($templatePath) && is_file($templatePath) &&
        strtolower((string) pathinfo($templatePath, PATHINFO_EXTENSION)) === 'svg';

    if ($canFallbackRaster) {
        try {
            $outPath = rtrim(($coverDir ?: $outputDir), '/\\') . '/' . basename($outputName);
            guardCatalogWritePaths([$outPath], $path_authorfiles);
            $outUrl = ($coverUrlBase ?: $outputUrlBase) . rawurlencode(basename($outputName));

            if (!$forceOverwrite && file_exists($outPath)) {
                http_response_code(409);
                echo json_encode([
                    'success' => false,
                    'conflict' => true,
                    'error' => 'Output already exists'
                ]);
                exit;
            }

            $rsvgBin = find_rsvg_convert();
            if (!$rsvgBin) {
                throw new Exception('rsvg-convert not available for compose fallback');
            }

            $renderOk = false;
            if ($outExt === 'png') {
                $cmd = escapeshellcmd($rsvgBin) . ' --dpi-x 600 --dpi-y 600 -f png -o ' . escapeshellarg($outPath) . ' ' . escapeshellarg($templatePath);
                $ret = 1;
                $out = [];
                @exec($cmd . ' 2>&1', $out, $ret);
                $renderOk = ($ret === 0 && is_file($outPath) && filesize($outPath) > 0);
            } else {
                $tmpPng = tempnam(sys_get_temp_dir(), 'cover_fb_') . '.png';
                @unlink($tmpPng);
                $cmd = escapeshellcmd($rsvgBin) . ' --dpi-x 600 --dpi-y 600 -f png -o ' . escapeshellarg($tmpPng) . ' ' . escapeshellarg($templatePath);
                $ret = 1;
                $out = [];
                @exec($cmd . ' 2>&1', $out, $ret);
                if ($ret === 0 && is_file($tmpPng) && filesize($tmpPng) > 0) {
                    $magickCmds = [
                        '/opt/homebrew/bin/magick ' . escapeshellarg($tmpPng) . ' -quality 90 ' . escapeshellarg($outPath),
                        'magick ' . escapeshellarg($tmpPng) . ' -quality 90 ' . escapeshellarg($outPath),
                        '/opt/homebrew/bin/convert ' . escapeshellarg($tmpPng) . ' -quality 90 ' . escapeshellarg($outPath),
                        'convert ' . escapeshellarg($tmpPng) . ' -quality 90 ' . escapeshellarg($outPath),
                    ];
                    foreach ($magickCmds as $mc) {
                        $mret = 1;
                        $mout = [];
                        @exec($mc . ' 2>&1', $mout, $mret);
                        if ($mret === 0 && is_file($outPath) && filesize($outPath) > 0) {
                            $renderOk = true;
                            break;
                        }
                    }
                }
                @unlink($tmpPng);
            }

            if ($renderOk) {
                $imgWidth = 0;
                $imgHeight = 0;
                $imgInfo = @getimagesize($outPath);
                if (is_array($imgInfo)) {
                    $imgWidth = (int)($imgInfo[0] ?? 0);
                    $imgHeight = (int)($imgInfo[1] ?? 0);
                }

                $svgUrl = null;
                $svgPath = null;
                $svgName = preg_replace('/\.(png|jpg|jpeg)$/i', '', basename($outputName)) . '.svg';
                $svgDir = $coverDir ?: $outputDir;
                $svgUrlBaseFinal = $coverUrlBase ?: $outputUrlBase;
                $svgPathCandidate = rtrim($svgDir, '/\\') . '/' . $svgName;
                guardCatalogWritePaths([$svgPathCandidate], $path_authorfiles);
                if (@file_put_contents($svgPathCandidate, $mergedSvg) !== false) {
                    $svgPath = $svgPathCandidate;
                    $svgUrl = $svgUrlBaseFinal . rawurlencode($svgName);
                }

                error_log('[compose_cover] fallback rasterization succeeded after Imagick empty-object failure');
                echo json_encode([
                    'success' => true,
                    'png' => $outUrl,
                    'path' => $outPath,
                    'width' => $imgWidth,
                    'height' => $imgHeight,
                    'svg' => $svgUrl,
                    'svg_path' => $svgPath,
                    'pdf' => null,
                    'pdf_path' => null,
                    'cover_url_base' => $coverUrlBase,
                    'cover_path' => $coverDir,
                    'photo_href' => null,
                    'photo_path' => null,
                    'can_write_global' => $canWriteGlobal
                ]);
                exit;
            }
        } catch (Exception $fallbackEx) {
            error_log('[compose_cover] fallback failed: ' . $fallbackEx->getMessage());
        }
    }

    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Compose failed: ' . $e->getMessage(),
        'trace' => $e->getTraceAsString()
    ]);
    exit;
}
