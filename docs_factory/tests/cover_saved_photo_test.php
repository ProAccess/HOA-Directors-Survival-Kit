<?php

$source = file_get_contents(dirname(__DIR__) . '/utilities/compose_cover.php');
$start = strpos($source, 'function rewrite_saved_svg_background_href(');
$end = strpos($source, '// Helper: wrap text to width', $start);
if ($start === false || $end === false) throw new RuntimeException('Cannot locate saved cover photo helper.');
eval(substr($source, $start, $end - $start));

function checkSavedCoverPhoto(bool $ok, string $label): void
{
    if (!$ok) throw new RuntimeException($label);
    echo "PASS $label\n";
}

$svg = '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink">'
    . '<g id="hoakit-overlays"><image id="Photo" href="gazebo.jpg" x="12" width="600" height="194"/>'
    . '<g><image id="photo-1" xlink:href="gazebo.jpg" x="15"/></g></g></svg>';
$saved = rewrite_saved_svg_background_href($svg, 'old-canopy.jpg', ['gazebo.jpg']);
$doc = new DOMDocument();
$doc->loadXML($saved);
checkSavedCoverPhoto($doc->getElementsByTagName('image')->item(0)->getAttribute('href') === 'gazebo.jpg',
    'Explicit Photo keeps its image despite a matching background hint');
checkSavedCoverPhoto($doc->getElementsByTagName('image')->item(0)->getAttribute('x') === '12',
    'Explicit overlay photo placement is not reset');
checkSavedCoverPhoto($doc->getElementsByTagName('image')->item(1)->getAttribute('xlink:href') === 'gazebo.jpg',
    'Nested editable photo-1 retains its xlink image');

$svg = '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink">'
    . '<image id="photo-1" href="background.jpg" x="10"/>'
    . '<g id="hoakit-overlays"><image id="Photo" href="gazebo.jpg"/></g></svg>';
$doc->loadXML(rewrite_saved_svg_background_href($svg, 'new-background.jpg', ['background.jpg']));
checkSavedCoverPhoto($doc->getElementsByTagName('image')->item(0)->getAttribute('href') === 'new-background.jpg',
    'Actual background photo still receives its saved served URL');
checkSavedCoverPhoto($doc->getElementsByTagName('image')->item(0)->getAttribute('x') === '10',
    'Saving a background photo preserves its horizontal position');
checkSavedCoverPhoto($doc->getElementsByTagName('image')->item(1)->getAttribute('href') === 'gazebo.jpg',
    'Changing a background leaves editable photos alone');

$svg = '<svg xmlns="http://www.w3.org/2000/svg"><image id="Logo" href="logo.png"/></svg>';
$doc->loadXML(rewrite_saved_svg_background_href($svg, 'old-canopy.jpg', ['unrelated.jpg']));
checkSavedCoverPhoto($doc->getElementsByTagName('image')->item(0)->getAttribute('href') === 'logo.png',
    'Unmatched stale photo metadata no longer replaces the first image');

$localizeStart = strpos($source, 'function localize_svg_image_hrefs(');
if ($localizeStart === false) throw new RuntimeException('Cannot locate SVG image localization helper.');
eval(substr($source, $localizeStart, $start - $localizeStart));
$geometry = [
    'x' => '59.1421', 'y' => '-36.6087', 'width' => '553.392', 'height' => '829.44',
    'preserveAspectRatio' => 'xMidYMid meet', 'transform' => 'rotate(2 300 400)'
];
foreach (['photo-1', 'photo_1', 'photo_x5F_1', 'photo_x5f_1', 'photo'] as $id) {
    foreach (['linked.jpg', 'data:image/png;base64,AAAA'] as $href) {
        $original = new DOMDocument();
        $original->loadXML('<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink"><defs><clipPath id="frame">'
            . '<path d="M0 792L612 0V792Z"/></clipPath></defs><g clip-path="url(#frame)"><image/></g></svg>');
        $image = $original->getElementsByTagName('image')->item(0);
        $image->setAttribute('id', $id);
        $image->setAttribute('href', $href);
        foreach ($geometry as $name => $value) $image->setAttribute($name, $value);
        $originalSvg = $original->saveXML();
        $localized = localize_svg_image_hrefs($originalSvg, static fn($href) =>
            dirname(__DIR__) . '/authorfiles/1/cover_templates/gazebo on lake-2400.jpg');
        foreach ([$localized, rewrite_saved_svg_background_href($originalSvg, 'saved-photo.jpg')] as $saved) {
            $doc->loadXML($saved);
            $image = $doc->getElementsByTagName('image')->item(0);
            foreach ($geometry as $name => $value) {
                if ($image->getAttribute($name) !== $value) {
                    throw new RuntimeException("$id changed $name while saving $href");
                }
            }
            if ($image->parentNode->getAttribute('clip-path') !== 'url(#frame)') {
                throw new RuntimeException('Saving changed the photo clipping group');
            }
        }
    }
}
checkSavedCoverPhoto(true, 'All background photo names preserve position, size, fitting, transforms, and clipping for linked and embedded images');

try {
    localize_svg_image_hrefs($svg, static fn($href) => null);
    throw new RuntimeException('An unresolved image should not be passed to the renderer.');
} catch (InvalidArgumentException $expected) {
    checkSavedCoverPhoto(str_contains($expected->getMessage(), 'linked cover image is unavailable'),
        'Unresolved links are reported before rendering');
}
