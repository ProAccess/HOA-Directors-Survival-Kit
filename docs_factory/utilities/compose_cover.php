<?php
// Compose a cover image from a template PDF or SVG + element overrides
// Output: PNG (600ppi) stored in user/author images-md/

session_start();
header('Content-Type: application/json');

require_once(__DIR__ . '/../config.php');

// Basic auth guard
if (!isset($_SESSION['login']) || !$_SESSION['login']) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Not authenticated']);
    exit;
}

if (!class_exists('Imagick')) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Imagick extension is not available on this server']);
    exit;
}

// Session context
$isAuthorMode = !empty($_SESSION['is_author_mode']);
$authorId = $_SESSION['author_id'] ?? null;
$userId = $_SESSION['uid'] ?? null;
$authorIdInt = $authorId !== null ? (int) $authorId : null;
$canWriteGlobal = $isAuthorMode && $authorIdInt !== null && $authorIdInt > 0 && $authorIdInt < 10;

// Read JSON payload
$payload = json_decode(file_get_contents('php://input'), true);
if (!is_array($payload)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Invalid JSON payload']);
    exit;
}

$templateSource = $payload['template_source'] ?? null; // shared|author|user
$templateName = $payload['template_name'] ?? null;
$publication = $payload['publication'] ?? null; // current document/template folder
$mergedSvg = $payload['merged_svg'] ?? null;
$templateExt = strtolower(pathinfo($templateName, PATHINFO_EXTENSION));
$elements = isset($payload['elements']) && is_array($payload['elements']) ? $payload['elements'] : [];
$outputName = $payload['output_name'] ?? ('cover_' . uniqid() . '.png');
$forceOverwrite = !empty($payload['force_overwrite']);
$exportFormat = strtolower($payload['export_format'] ?? 'png-24');
$exportQuality = isset($payload['export_quality']) ? (float) $payload['export_quality'] : null;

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

// When a merged SVG is provided, it already contains background + elements; avoid double-drawing overlays
if ($mergedSvg) {
    $elements = [];
}

if (!$templateSource || !$templateName) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Missing template source or name']);
    exit;
}

// Resolve template path/url pairs safely (or use merged SVG when provided)
$sourceDir = null;
$sourceUrl = null;
$templatePath = null;

if ($mergedSvg) {
    $tmpSvg = tempnam(sys_get_temp_dir(), 'cover_merged_') . '.svg';
    file_put_contents($tmpSvg, $mergedSvg);
    $templatePath = $tmpSvg;
    $templateExt = 'svg';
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
    $coverUrlBase = $url_base . $authorfiles_segment . $authorId . '/' . $templates_area_segment . $safePub . '/cover/';
    $outputDir = rtrim($path_authorfiles, '/\\') . '/' . $authorId . '/' . $templates_area_segment . $safePub . '/images-md/';
    $outputUrlBase = $url_base . $authorfiles_segment . $authorId . '/' . $templates_area_segment . $safePub . '/images-md/';
} elseif ($safePub && !$isAuthorMode && $userId) {
    $coverDir = rtrim($path_userfiles, '/\\') . '/' . $userId . '/' . $documents_area_segment . $safePub . '/cover/';
    $coverUrlBase = $url_base . $userfiles_segment . $userId . '/' . $documents_area_segment . $safePub . '/cover/';
    $outputDir = rtrim($path_userfiles, '/\\') . '/' . $userId . '/' . $documents_area_segment . $safePub . '/images-md/';
    $outputUrlBase = $url_base . $userfiles_segment . $userId . '/' . $documents_area_segment . $safePub . '/images-md/';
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
        'opensans' => ['OpenSans-Regular.ttf', 'OpenSans.ttf']
    ];

    $systemDirs = [
        '/Library/Fonts/',
        '/Library/Fonts/Microsoft/',
        '/Library/Application Support/Microsoft/Fonts/',
        '/System/Library/Fonts/Supplemental/',
        '/System/Library/Fonts/',
        '/System/Library/Fonts/Helvetica/',
        '/System/Library/Fonts/Cache/',
        '/System/Library/AssetsV2/com_apple_MobileAsset_Font6/'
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
    error_log('[compose_cover] font not found, requested=' . ($font ?: 'null') . ' norm=' . ($norm ?: '')); // helps diagnose missing fonts on host
    return null;
}

// Helper: resolve an image path for overlays, constrained to current user/author cover_templates and images-md
function resolve_local_image($pathOrUrl, $isAuthorMode, $authorId, $userId, $url_base, $authorfiles_segment, $userfiles_segment, $path_authorfiles, $path_userfiles, $path_gendocs_abs, $path_cover_templates_global, $url_cover_templates_global)
{
    if (!$pathOrUrl) return null;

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
    error_log('[compose_cover] delegates svg=' . json_encode(array_slice($svgFormats, 0, 5)) . ' pdf=' . json_encode(array_slice($pdfFormats, 0, 5)) . ' ver=' . ($imagickVersion['versionString'] ?? 'unknown'));
    if ($templateExt === 'svg' && empty($svgFormats)) {
        throw new Exception('Imagick is missing an SVG delegate (install librsvg/inkscape or enable svg policy).');
    }
    if ($templateExt === 'pdf' && empty($pdfFormats)) {
        throw new Exception('Imagick is missing a PDF delegate (install ghostscript or enable pdf policy).');
    }

    // Load template at high resolution to preserve detail before scaling to the target canvas
    error_log('[compose_cover] start read: path=' . $templatePath . ' ext=' . $templateExt . ' size=' . (is_file($templatePath) ? filesize($templatePath) : 0) . ' readPpi=' . $readPpi . ' ppi=' . $ppi);

    // If SVG, try direct rsvg-convert first to avoid ImageMagick delegate issues
    $img = null;
    if ($templateExt === 'svg') {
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
            error_log('[compose_cover] svg direct rsvg exit=' . $ret . ' size=' . $fs . ' cmd=' . $cmd);
            if ($ret === 0 && $fs > 0) {
                try {
                    $img = new Imagick($tmpSvgPng);
                    @unlink($tmpSvgPng);
                } catch (Exception $rsvgLoadEx) {
                    error_log('[compose_cover] svg direct rsvg load failed: ' . $rsvgLoadEx->getMessage());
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
            error_log('[compose_cover] readImage failed: ' . $readEx->getMessage());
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
        error_log('[compose_cover] geom probe failed: ' . $geomEx->getMessage());
    }
    error_log('[compose_cover] post-read frames=' . $frames . ' format=' . $format . ' geom=' . $geomW . 'x' . $geomH);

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
            error_log('[compose_cover] fallback rsvg cmd: ' . $cmd);
            $ret = 0;
            $out = [];
            @exec($cmd, $out, $ret);
            $fs = (is_file($tmpPng) ? filesize($tmpPng) : 0);
            error_log('[compose_cover] fallback rsvg exit=' . $ret . ' size=' . $fs);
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
                    error_log('[compose_cover] fallback geom probe failed: ' . $fallbackGeomEx->getMessage());
                    $frames = 0;
                    $geomW = 0;
                    $geomH = 0;
                }
                error_log('[compose_cover] fallback read frames=' . $frames . ' format=' . $format . ' geom=' . $geomW . 'x' . $geomH);
            } else {
                @unlink($tmpPng);
            }
        }
    }

    if ($frames < 1 || $geomW < 1 || $geomH < 1) {
        throw new Exception('Template could not be rasterized (delegate blocked or produced empty image). Check ImageMagick policy.xml and ensure librsvg/ghostscript or rsvg-convert are available.');
    }

    $img->setImageAlphaChannel(Imagick::ALPHACHANNEL_ACTIVATE);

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

    // Flatten on white to avoid transparent background
    $img->setImageBackgroundColor(new ImagickPixel('white'));
    $img = $img->mergeImageLayers(Imagick::LAYERMETHOD_FLATTEN);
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

    error_log('[compose_cover] write start format=' . $img->getImageFormat() . ' quality=' . ($exportQuality !== null ? $exportQuality : 'null') . ' out=' . $outPath . ' export_format=' . $exportFormat);
    $img->writeImage($outPath);
    error_log('[compose_cover] wrote bitmap ' . $outPath . ' (' . $imgWidth . 'x' . $imgHeight . ')');
    $svgUrl = null;
    $svgPath = null;
    // Persist merged SVG alongside the bitmap when an SVG payload is provided
    if ($mergedSvg) {
        $svgName = preg_replace('/\.(png|jpg|jpeg)$/i', '', basename($outputName)) . '.svg';
        $svgDir = $coverDir ?: $outputDir;
        $svgUrlBaseFinal = $coverUrlBase ?: $outputUrlBase;
        $svgPathCandidate = rtrim($svgDir, '/\\') . '/' . $svgName;
        $written = file_put_contents($svgPathCandidate, $mergedSvg);
        error_log('[compose_cover] write mergedSvg ' . $svgPathCandidate . ' bytes=' . ($written !== false ? $written : 'false'));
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
    if ($svgPath && $rsvgBin) {
        $pdfCandidate = rtrim($pdfDir, '/\\') . '/' . $pdfName;
        // Force letter page size (612x792 pt) so the cover fills the page without margin shrink
        $cmd = escapeshellcmd($rsvgBin) . ' -f pdf --width 612 --height 792 -o ' . escapeshellarg($pdfCandidate) . ' ' . escapeshellarg($svgPath);
        error_log('[compose_cover] rsvg pdf cmd: ' . $cmd);
        $ret = 0;
        $out = [];
        @exec($cmd, $out, $ret);
        $fs = (is_file($pdfCandidate) ? filesize($pdfCandidate) : 0);
        error_log('[compose_cover] rsvg pdf exit=' . $ret . ' size=' . $fs);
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
                error_log('[compose_cover] gs letter cmd: ' . $gsCmd);
                $gsRet = 0;
                $gsOutArr = [];
                @exec($gsCmd . ' 2>&1', $gsOutArr, $gsRet);
                error_log('[compose_cover] gs letter exit=' . $gsRet . ' log=' . implode(' | ', $gsOutArr));
                if ($gsRet === 0 && is_file($gsOut) && filesize($gsOut) > 0) {
                    @rename($gsOut, $pdfCandidate);
                } else {
                    @unlink($gsOut);
                }
            }

            $pdfPath = $pdfCandidate;
            $pdfUrl = $pdfUrlBase . rawurlencode(basename($pdfCandidate));
        }
    }

    // Fallback: raster PDF from the bitmap if vector render failed
    if (!$pdfPath) {
        try {
            $imgPdf = new Imagick($outPath);
            $imgPdf->setImageUnits(Imagick::RESOLUTION_PIXELSPERINCH);
            $imgPdf->setImageResolution($ppi, $ppi);
            $imgPdf->setImageFormat('pdf');
            $pdfCandidate = rtrim($pdfDir, '/\\') . '/' . $pdfName;
            $imgPdf->writeImage($pdfCandidate);
            $imgPdf->clear();
            $imgPdf->destroy();
            if (is_file($pdfCandidate)) {
                $pdfPath = $pdfCandidate;
                $pdfUrl = $pdfUrlBase . rawurlencode(basename($pdfCandidate));
            }
        } catch (Exception $pdfEx) {
            error_log('[compose_cover] bitmap->pdf fallback failed: ' . $pdfEx->getMessage());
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
        'can_write_global' => $canWriteGlobal
    ]);
    exit;
} catch (Exception $e) {
    error_log('[compose_cover] exception: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Compose failed: ' . $e->getMessage(),
        'trace' => $e->getTraceAsString()
    ]);
    exit;
}
