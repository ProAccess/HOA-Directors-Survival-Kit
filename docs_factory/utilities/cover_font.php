<?php

require_once __DIR__ . '/../../vendor/autoload.php';

$family = $_GET['family'] ?? null;
$weight = $_GET['weight'] ?? null;
$style = $_GET['style'] ?? null;
if (!is_string($family) || !is_string($weight) || !preg_match('/^[1-9]00$/', $weight)
    || !is_string($style) || !in_array($style, ['normal', 'italic'], true)) {
    http_response_code(400);
    exit('Invalid cover font request.');
}

try {
    $font = \HOAKit\CoverFonts::resolve($family, (int) $weight, $style === 'italic');
    if ($font === null) {
        http_response_code(404);
        exit('Unknown cover font.');
    }
    header('Content-Type: font/ttf');
    header('X-Cover-Font-Style: ' . ($font['italic'] ? 'italic' : 'normal'));
    header('Cache-Control: public, max-age=86400');
    if (readfile($font['path']) === false) {
        throw new RuntimeException('Unable to serve the bundled cover font.');
    }
} catch (Throwable $error) {
    error_log('Cover font request failed: ' . $error->getMessage());
    http_response_code(500);
    exit('Unable to load the cover font.');
}
