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
$templateExt = strtolower(pathinfo($templateName, PATHINFO_EXTENSION));
$elements = isset($payload['elements']) && is_array($payload['elements']) ? $payload['elements'] : [];
$outputName = $payload['output_name'] ?? ('cover_' . uniqid() . '.png');

if (!$templateSource || !$templateName) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Missing template source or name']);
    exit;
}

// Resolve template path/url pairs safely
$sourceDir = null;
$sourceUrl = null;

if ($templateSource === 'shared') {
    $sourceDir = rtrim($path_cover_templates_global, '/\\') . '/';
    $sourceUrl = $url_cover_templates_global;
} elseif ($templateSource === 'author' && $authorId) {
    $sourceDir = rtrim($path_authorfiles, '/\\') . '/' . $authorId . '/cover_templates/';
    $sourceUrl = $url_base . $authorfiles_segment . $authorId . '/cover_templates/';
} elseif ($templateSource === 'user' && $userId) {
    $sourceDir = rtrim($path_userfiles, '/\\') . $userId . '/cover_templates/';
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

// Resolve output directory (images-md) based on mode
$outputDir = null;
$outputUrlBase = null;
if ($isAuthorMode && $authorId) {
    $outputDir = rtrim($path_authorfiles, '/\\') . '/' . $authorId . '/images-md/';
    $outputUrlBase = $url_base . $authorfiles_segment . $authorId . '/images-md/';
} elseif (!$isAuthorMode && $userId) {
    $outputDir = rtrim($path_userfiles, '/\\') . $userId . '/images-md/';
    $outputUrlBase = $url_base . $userfiles_segment . $userId . '/images-md/';
} else {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'No output context available']);
    exit;
}

if (!is_dir($outputDir) && !mkdir($outputDir, 0777, true)) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Unable to create images-md output folder']);
    exit;
}

// Helper: resolve a usable font path, with fallbacks to common system fonts
function resolve_font_path($font)
{
    $candidates = [];
    if ($font) {
        if (file_exists($font)) {
            $candidates[] = $font;
        } else {
            $base = basename($font);
            $candidates[] = "/System/Library/Fonts/Supplemental/" . $base;
            $candidates[] = "/Library/Fonts/" . $base;
        }
    }
    // Common macOS system fonts as fallback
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
            'dir' => rtrim($path_userfiles, '/\\') . $userId . '/images-md/',
            'url' => $url_base . $userfiles_segment . $userId . '/images-md/'
        ];
        $candidates[] = [
            'dir' => rtrim($path_userfiles, '/\\') . $userId . '/cover_templates/',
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

    // Flatten on white to avoid transparent background
    $img->setImageBackgroundColor(new ImagickPixel('white'));
    $img = $img->mergeImageLayers(Imagick::LAYERMETHOD_FLATTEN);
    $img->setImageUnits(Imagick::RESOLUTION_PIXELSPERINCH);
    $img->setIteratorIndex(0);
    $img->setImageFormat('png');
    $img->setImageAlphaChannel(Imagick::ALPHACHANNEL_ACTIVATE);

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
            }
            $draw->setFontSize($fontSize);
            $draw->setFillColor(new ImagickPixel($color));
            $draw->setFillOpacity($opacity);
            if ($fontWeight === 'bold') {
                $draw->setFontWeight(700);
            }
            if ($fontStyle === 'italic') {
                $draw->setFontStyle(Imagick::STYLE_ITALIC);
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
            $draw = new ImagickDraw();
            $draw->setFillColor(new ImagickPixel($color));
            $draw->setFillOpacity($opacity);
            if ($shapeKind === 'ellipse') {
                $draw->ellipse($x + $width / 2, $y + $height / 2, $width / 2, $height / 2, 0, 360);
            } else {
                $draw->rectangle($x, $y, $x + $width, $y + $height);
            }
            $img->drawImage($draw);
        }
    }

    // Normalize output to 600 ppi letter dimensions so downstream previews and exports align
    $img->setImageResolution($ppi, $ppi);
    $img->setImageUnits(Imagick::RESOLUTION_PIXELSPERINCH);
    $img->resizeImage($targetWidth, $targetHeight, Imagick::FILTER_LANCZOS, 1);

    $outPath = rtrim($outputDir, '/\\') . '/' . basename($outputName);
    $outUrl = $outputUrlBase . rawurlencode(basename($outputName));
    $imgWidth = $img->getImageWidth();
    $imgHeight = $img->getImageHeight();

    $img->writeImage($outPath);
    $img->clear();
    $img->destroy();

    echo json_encode([
        'success' => true,
        'png' => $outUrl,
        'path' => $outPath,
        'width' => $imgWidth,
        'height' => $imgHeight,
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
