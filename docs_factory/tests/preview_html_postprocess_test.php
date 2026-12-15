<?php
require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

$source = file_get_contents(dirname(__DIR__) . '/utilities/convert_md.php');
$start = strpos($source, '// If this is an HTML document, add CSS link');
$end = strpos($source, '// Handle palette_-prefixed outputs', $start);
$renameStart = strpos($source, '// Handle hyphenated outputs (spaces -> hyphens) as before', $end);
$renameEnd = strpos($source, '// Prepend cover PDF when requested', $renameStart);
if ($start === false || $end === false || $renameStart === false || $renameEnd === false) {
    throw new RuntimeException('Cannot locate HTML post-processing or output filename restoration.');
}
$postprocess = substr($source, $start, $end - $start);
$restoreName = substr($source, $renameStart, $renameEnd - $renameStart);

function log_debug_msg($message) {}
function log_verbose_msg($message) {}
function cover_log($message) {}
function resolve_cover_path_for_html($path, $dir) { return null; }
function resolve_cover_svg_for_html($meta, $dir) { return 'data:image/svg+xml,test-cover'; }

$dir = sys_get_temp_dir() . '/hoa-preview-postprocess-' . bin2hex(random_bytes(8));
if (!mkdir($dir)) throw new RuntimeException('Cannot create test directory.');
$path_css_folder_abs = $dir . '/';
file_put_contents($path_css_folder_abs . 'mdstyles.css', '/* test stylesheet */');
$spaced = $dir . '/Proof Document.html';
$hyphenated = $dir . '/Proof-Document.html';
try {
    foreach (['spaced-only', 'hyphen-only', 'repeat'] as $scenario) {
        foreach ([$spaced, $hyphenated] as $path) {
            if (is_file($path) && !unlink($path)) throw new RuntimeException('Cannot reset test output.');
        }
        $fresh = '<html><head></head><body><nav id="TOC"></nav><main>fresh</main></body></html>';
        if ($scenario === 'spaced-only') {
            file_put_contents($spaced, $fresh);
        } else {
            file_put_contents($hyphenated, $fresh);
            if ($scenario === 'repeat') {
                file_put_contents($spaced, '<html><head></head><body>stale</body></html>');
            }
        }
        $markdown_path_file = $dir . '/Proof Document.Rmd';
        $actualOutputFileName = 'Proof Document.html';
        $actualOutputPath = $spaced;
        $baseNameWithSpaces = 'Proof Document';
        $baseNameWithHyphens = 'Proof-Document';
        $outputFileExtension = 'html';
        $format = 'html_document';
        $isProof = true;
        $coverOnlyPdf = false;
        $coverOnlyHtml = false;
        $coverMeta = ['enabled' => true, 'output_jpg' => null, 'output_png' => null];
        $coverBackHtmlSvg = null;
        $markdownContent = '';
        $yamlFrontMatter = null;
        $publish_config = ['timeout_config' => ['file_stability_delay_post' => 0]];
        $response = ['message' => ''];
        eval($postprocess);
        eval($restoreName);
        $result = file_get_contents($spaced);
        foreach (['<main>fresh</main>', 'id="cover-page"', 'id="TOC"', "'position': 'fixed'", 'Close Preview', 'test stylesheet'] as $expected) {
            if (!str_contains($result, $expected)) {
                throw new RuntimeException("$scenario output is missing: $expected");
            }
        }
        if (str_contains($result, 'stale')) throw new RuntimeException("$scenario retained stale content.");
        echo "PASS $scenario preview retains fresh content, cover, floating TOC and proof controls\n";
    }
} finally {
    foreach ([$spaced, $hyphenated, $path_css_folder_abs . 'mdstyles.css'] as $path) {
        if (is_file($path)) unlink($path);
    }
    rmdir($dir);
}
