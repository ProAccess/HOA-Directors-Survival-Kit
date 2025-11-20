<?php

/**
 * Dynamic SVG Progress Button Generator
 * Creates theme-aware hexagonal progress buttons with automatic text centering
 * 
 * Usage: progress_button_generator.php?text=Your+Text&bg=color&text_color=color&width=number
 */

// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Include config for theme colors
$config_paths = [
    '../config.php',           // Normal web path
    dirname(__DIR__) . '/config.php',  // Absolute path from images directory
    __DIR__ . '/../config.php' // Another absolute path option
];

$config_loaded = false;
foreach ($config_paths as $path) {
    if (file_exists($path)) {
        require_once $path;
        $config_loaded = true;
        break;
    }
}

if (!$config_loaded) {
    die('Error: Could not locate config.php');
}

// Set SVG content type
header('Content-Type: image/svg+xml');
header('Cache-Control: no-cache'); // Allow dynamic content

// Get parameters
$text = $_GET['text'] ?? 'Button Text';
$bg_color = $_GET['bg'] ?? $color_dark_norm; // Use theme color as default
$text_color = $_GET['text_color'] ?? $color_text_light; // Use theme text color
$base_width = floatval($_GET['width'] ?? 212); // Base width, adjustable
$font_size = floatval($_GET['font_size'] ?? 24); // Font size

// Calculate text metrics for centering
$text_length = strlen($text);
$char_width_estimate = $font_size * 0.6; // Approximate character width for AvenirNextCondensed
$text_width = $text_length * $char_width_estimate;

// Adjust button width based on text length with padding
$min_width = 150;
$text_padding = 60; // Padding on both sides
$calculated_width = max($min_width, $text_width + $text_padding);
$final_width = max($base_width, $calculated_width);

// Standard button height
$height = 48.24078;

// Calculate text positioning for center alignment
$text_x = ($final_width - $text_width) / 2;
$text_y = 32.597; // Standard y position from original

// Arrow/hexagon shape calculations (proportional to width)
$arrow_width = 19.65; // Standard arrow width on right
$left_indent = 2.15; // Left side indent

// Generate the hexagonal path coordinates (scaled for new width)
$path_width = $final_width - $arrow_width - $left_indent;
$right_x = $left_indent + $path_width;

// SVG path data (dynamically calculated)
$main_path = sprintf(
    "M%.5f,%.5f l%.5f,-%.5f c%.5f,-%.5f %.5f,-%.5f 0,-%.5f L%.5f,%.5f h%.5f l%.5f,%.5f -%.5f,%.5f H%.5f Z",
    $left_indent,
    $height - 1,                    // Start point
    19.126,
    22.486,                               // Left arrow point
    0.318,
    0.374,
    0.318,
    0.922,                  // Arrow curve
    $left_indent + 0.052,
    1.029,                 // Top left
    $path_width,                                   // Top edge width
    $arrow_width,
    23.106,                         // Right arrow out
    $arrow_width,
    23.106                          // Right arrow back
);

// Border path (for the outline effect)
$border_path = sprintf(
    "M%.5f,%.5f l%.5f,%.5f -%.5f,%.5f H%.5f l%.5f,-%.5f c%.5f,-%.5f %.5f,-%.5f 0,-%.5f L%.5f,%.5f h%.5f M%.5f,0 l-%.5f,%.5f h%.5f l-%.5f,-%.5f H%.5f ZM%.5f,%.5f H%.5f l%.5f,%.5f L%.5f,%.5f l-%.5f,%.5f h%.5f Z",
    $right_x,
    2.028,                             // Border calculations...
    18.799,
    22.106,
    18.799,
    22.106,
    4.321,
    17.722,
    20.839,
    0.635,
    0.747,
    0.635,
    1.844,
    4.369,
    2.028,
    185.706,
    0.019,
    0.028,
    0.043,
    0.024,
    0.019,
    $final_width - 1,
    0.028,
    0.043,
    20.476,
    24.078,
    0.019,
    48.212,
    0.019,
    0.028,
    $final_width - 1,
    20.5,
    24.106
);

?>
<svg id="dynamic_progress_button" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 <?php echo $final_width; ?> <?php echo $height; ?>">
    <defs>
        <style>
            .button-fill {
                fill: <?php echo htmlspecialchars($bg_color); ?>;
            }

            .button-text {
                fill: <?php echo htmlspecialchars($text_color); ?>;
                font-family: 'AvenirNextCondensed-DemiBold', 'Avenir Next Condensed', 'Arial Narrow', sans-serif;
                font-size: <?php echo $font_size; ?>px;
                font-weight: 600;
                text-anchor: middle;
                dominant-baseline: middle;
            }

            .button-outline {
                fill: <?php echo htmlspecialchars($bg_color); ?>;
                stroke: none;
            }
        </style>
    </defs>

    <!-- Main button shape -->
    <path class="button-fill" d="M<?php echo $left_indent; ?>,<?php echo $height - 1; ?>l19.126-22.486c0.318-0.374,0.318-0.922,0-1.296L<?php echo $left_indent + 0.052; ?>,1.029h<?php echo $path_width; ?>l19.65,23.106-19.65,23.106H<?php echo $left_indent; ?>Z" />

    <!-- Button outline/border effect -->
    <path class="button-outline" d="M<?php echo $right_x; ?>,2.028l18.799,22.106-18.799,22.106H4.321l17.722-20.839c0.635-0.747,0.635-1.844,0-2.591L4.369,2.028h<?php echo $path_width - 2.2; ?>M0.019,0l-0.019,0.028h0.043l-0.024-0.028H0.019ZM<?php echo $final_width - 1; ?>,0.028H0.043l20.476,24.078L0.019,48.212l-0.019,0.028h<?php echo $final_width - 1; ?>l20.5-24.106L<?php echo $final_width - 1; ?>,0.028h0Z" />

    <!-- Text element - automatically centered -->
    <text class="button-text" x="<?php echo $final_width / 2; ?>" y="<?php echo $height / 2 + 1; ?>">
        <?php echo htmlspecialchars($text); ?>
    </text>
</svg>