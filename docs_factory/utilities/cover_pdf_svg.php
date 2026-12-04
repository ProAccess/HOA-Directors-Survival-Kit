<?php

/**
 * Returns rsvg-convert options for the physical size of a cover SVG.
 * Cover artwork without physical dimensions uses its viewBox dimensions as points.
 */
function coverSvgPdfSizeOptions(string $svgPath): array
{
    $svg = file_get_contents($svgPath);
    if ($svg === false) throw new RuntimeException('Cannot read the cover SVG.');
    $document = new DOMDocument();
    $previous = libxml_use_internal_errors(true);
    try {
        $valid = $document->loadXML($svg, LIBXML_NONET);
    } finally {
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
    }
    $root = $document->documentElement;
    if (!$valid || !$root || $root->localName !== 'svg') {
        throw new RuntimeException('Cannot read the cover SVG dimensions.');
    }

    $width = trim($root->getAttribute('width'));
    $height = trim($root->getAttribute('height'));
    $number = '[+]?(?:\d+(?:\.\d*)?|\.\d+)(?:[eE][+-]?\d+)?';
    foreach ([$width, $height] as $dimension) {
        if ($dimension !== '' && (!preg_match('/^' . $number . '(?:pt|pc|in|cm|mm|q|px|%)?$/i', $dimension)
            || !is_finite((float) $dimension) || (float) $dimension <= 0)) {
            throw new RuntimeException('Cover SVG width and height must be valid positive lengths.');
        }
    }
    $length = '/^' . $number . '(?:pt|pc|in|cm|mm|q)$/i';
    $widthPhysical = preg_match($length, $width) === 1;
    $heightPhysical = preg_match($length, $height) === 1;
    if ($widthPhysical && $heightPhysical) return [];
    if ($widthPhysical || $heightPhysical) {
        throw new RuntimeException('Cover SVG width and height must both specify physical units, or neither should.');
    }

    $viewBox = trim($root->getAttribute('viewBox'));
    $parts = $viewBox === '' ? [] : preg_split('/[\s,]+/', $viewBox);
    if (count($parts) !== 4 || count(array_filter($parts, 'is_numeric')) !== 4
        || count(array_filter($parts, static fn($part) => is_finite((float) $part))) !== 4
        || (float) $parts[2] <= 0 || (float) $parts[3] <= 0) {
        throw new RuntimeException('Cover SVG needs a valid viewBox or physical width and height.');
    }
    return ['--width', $parts[2] . 'pt', '--height', $parts[3] . 'pt'];
}
