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

// Helper: resolve an image path for overlays, constrained to current user/author cover_templates and images-md
function resolve_local_image($pathOrUrl, $isAuthorMode, $authorId, $userId, $url_base, $authorfiles_segment, $userfiles_segment, $path_authorfiles, $path_userfiles, $path_gendocs_abs)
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
    // Load template at 600 ppi, PDF or SVG
    $img = new Imagick();
    if ($templateExt === 'svg') {
        // Prefer librsvg via Imagick: set format and density then read
        $img->setResolution(600, 600);
        $img->readImage($templatePath);
    } else {
        $img->setResolution(600, 600);
        $img->readImage($templatePath);
    }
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
            if ($font) $draw->setFont($font);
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
            foreach ($lines as $line) {
                $img->annotateImage($draw, $x, $cursorY, 0, $line);
                $cursorY += $lineHeight;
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
                $path_gendocs_abs
            );
            if (!$imgPath) continue;
            $overlay = new Imagick();
            $overlay->readImage($imgPath);
            if ($width > 0 && $height > 0) {
                $overlay->resizeImage((int) $width, (int) $height, Imagick::FILTER_LANCZOS, 1);
            }
            if ($opacity < 1.0) {
                $overlay->setImageAlphaChannel(Imagick::ALPHACHANNEL_ACTIVATE);
                $overlay->evaluateImage(Imagick::EVALUATE_MULTIPLY, $opacity, Imagick::CHANNEL_ALPHA);
            }
            $img->compositeImage($overlay, Imagick::COMPOSITE_DEFAULT, (int) $x, (int) $y);
            $overlay->clear();
            $overlay->destroy();
        } elseif ($type === 'shape') {
            $shapeKind = $el['shape'] ?? 'rect';
            $draw = new ImagickDraw();
            $draw->setFillColor(new ImagickPixel($color));
            $draw->setFillOpacity($opacity);
            if ($shapeKind === 'ellipse') {
                $draw->ellipse($x + $width / 2, $y + $height / 2, $width / 2, $height / 2, 0, 360);
            } else { // rect default
                $draw->rectangle($x, $y, $x + $width, $y + $height);
            }
            $img->drawImage($draw);
        }
    }

    $outPath = rtrim($outputDir, '/\\') . '/' . basename($outputName);
    $outUrl = $outputUrlBase . rawurlencode(basename($outputName));
    $img->writeImage($outPath);
    $img->clear();
    $img->destroy();

    echo json_encode([
        'success' => true,
        'png' => $outUrl,
        'path' => $outPath,
        'can_write_global' => $canWriteGlobal
    ]);
    exit;
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Compose failed: ' . $e->getMessage()]);
    exit;
}

```