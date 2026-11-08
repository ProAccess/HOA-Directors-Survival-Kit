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
checkSavedCoverPhoto($doc->getElementsByTagName('image')->item(1)->getAttribute('href') === 'gazebo.jpg',
    'Changing a background leaves editable photos alone');

$svg = '<svg xmlns="http://www.w3.org/2000/svg"><image id="Logo" href="logo.png"/></svg>';
$doc->loadXML(rewrite_saved_svg_background_href($svg, 'old-canopy.jpg', ['unrelated.jpg']));
checkSavedCoverPhoto($doc->getElementsByTagName('image')->item(0)->getAttribute('href') === 'logo.png',
    'Unmatched stale photo metadata no longer replaces the first image');
