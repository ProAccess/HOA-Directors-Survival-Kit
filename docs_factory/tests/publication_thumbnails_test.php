<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/utilities/package_publish.php';
define('PDFTOPPM_BIN', getenv('PDFTOPPM_BIN') ?: '/opt/homebrew/bin/pdftoppm');
$root = sys_get_temp_dir() . '/publication-thumbnails-' . bin2hex(random_bytes(8));
mkdir($root);
$root = realpath($root);
$template = $root . '/Guide';
mkdir($template);
mkdir($template . '/cover');
mkdir($template . '/images-md');
mkdir($template . '/examples');
$publish_config = [];

function thumbnailCheck(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
    echo "PASS $message\n";
}

function thumbnailFixturePdf(): string
{
    $red = "1 0 0 rg 0 0 612 792 re f\n";
    $blue = "0 0 1 rg 0 0 612 792 re f\n";
    $objects = [
        '<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Kids [3 0 R 4 0 R] /Count 2 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << >> /Contents 5 0 R >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << >> /Contents 6 0 R >>',
        '<< /Length ' . strlen($red) . " >>\nstream\n" . $red . 'endstream',
        '<< /Length ' . strlen($blue) . " >>\nstream\n" . $blue . 'endstream',
    ];
    $pdf = "%PDF-1.4\n";
    $offsets = [0];
    foreach ($objects as $index => $object) {
        $offsets[] = strlen($pdf);
        $pdf .= ($index + 1) . " 0 obj\n$object\nendobj\n";
    }
    $xref = strlen($pdf);
    $pdf .= "xref\n0 7\n0000000000 65535 f \n";
    foreach (array_slice($offsets, 1) as $offset) $pdf .= sprintf("%010d 00000 n \n", $offset);
    return $pdf . "trailer\n<< /Size 7 /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";
}

try {
    $manifest = [
        'template_id' => 'guide', 'template_label' => 'Guide', 'primary_publication' => 'guide',
        'publications' => [
            ['id' => 'guide', 'label' => 'Guide', 'entry_file' => 'Guide.md', 'yaml_file' => 'Guide_YAML.yaml'],
            ['id' => 'companion', 'label' => 'Companion', 'type' => 'companion', 'entry_file' => 'Companion.md', 'yaml_file' => 'Companion_YAML.yaml'],
            ['id' => 'second', 'label' => 'Second', 'entry_file' => 'Second.md', 'yaml_file' => 'Second_YAML.yaml'],
        ],
    ];
    file_put_contents($template . '/_publications.json', json_encode($manifest));
    file_put_contents($template . '/Guide.md', "# Guide\n");
    file_put_contents($template . '/Companion.md', "# Companion\n");
    file_put_contents($template . '/Second.md', "# Second\n");
    $yaml = "title: Guide\ndescription: Example guide.\nauthor: Example Author\n";
    file_put_contents($template . '/Guide_YAML.yaml', $yaml . "cover_enabled: false\n");
    file_put_contents($template . '/Companion_YAML.yaml', $yaml . "cover_enabled: false\n");
    file_put_contents($template . '/Second_YAML.yaml', $yaml . "cover_enabled: false\n");
    file_put_contents($template . '/examples/Guide.pdf', thumbnailFixturePdf());
    file_put_contents($template . '/examples/Second.pdf', str_replace('1 0 0 rg', '0 0 1 rg', thumbnailFixturePdf()));
    $thumbnail = $template . '/' . publicationFirstPageThumbnail('Guide.md');
    createPublicationFirstPageThumbnail($template . '/examples/Guide.pdf', $thumbnail);
    $size = getimagesize($thumbnail);
    thumbnailCheck($size[0] === 200 && abs($size[1] - 200 * 792 / 612) <= 1 && $size[2] === IMAGETYPE_JPEG,
        'first-page JPEG is 200 px wide with proportional height');
    $image = imagecreatefromjpeg($thumbnail);
    $pixel = imagecolorat($image, 100, 100);
    imagedestroy($image);
    thumbnailCheck((($pixel >> 16) & 255) > 240 && ($pixel & 255) < 10,
        'thumbnail renders the red first page, not the blue second page');
    $url = publicationCatalogThumbnail($template, '/templates/Guide/', 'Guide.md');
    thumbnailCheck($url === '/templates/Guide/examples/Guide.example-first-page.jpg?v=' . hash_file('sha256', $thumbnail),
        'coverless catalog uses the packaged JPEG with a content-based cache key');
    file_put_contents($template . '/cover/Front cover.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>');
    file_put_contents($template . '/Guide_YAML.yaml', $yaml . "cover_enabled: true\ncover:\n  output_svg: https://old-host/templates/Guide/cover/Front%20cover.svg\n");
    thumbnailCheck(publicationCatalogThumbnail($template, '/templates/Guide/', 'Guide.md') === $url,
        'enabled template cover cannot override the PDF example');
    unlink($thumbnail);
    file_put_contents($template . '/examples/Guide.first-page.jpg', 'obsolete thumbnail');
    thumbnailCheck(publicationCatalogThumbnail($template, '/templates/Guide/', 'Guide.md') === null,
        'legacy thumbnails cannot be mistaken for PDF-derived previews');
    createPublicationFirstPageThumbnail($template . '/examples/Guide.pdf', $thumbnail);
    unlink($template . '/examples/Guide.pdf');
    thumbnailCheck(publicationCatalogThumbnail($template, '/templates/Guide/', 'Guide.md') === null,
        'a missing example PDF cannot display a stale thumbnail or template cover');
    file_put_contents($template . '/examples/Guide.pdf', str_replace('1 0 0 rg', '0 1 0 rg', thumbnailFixturePdf()));
    $result = packageTemplateForPublication('1', 'Guide', 'Guide.md', $root . '/');
    thumbnailCheck($result['success'], 'thumbnail generation preserves packaging success');
    thumbnailCheck(count($result['package_info']['thumbnail_warnings']) === 1 &&
        str_contains($result['package_info']['thumbnail_warnings'][0], 'Companion.md'),
        'missing PDF is reported as a per-publication advisory');
    $zip = new ZipArchive();
    $zip->open($result['zip_path']);
    $bytes = $zip->getFromName('examples/Guide.example-first-page.jpg');
    $secondBytes = $zip->getFromName('examples/Second.example-first-page.jpg');
    $zip->close();
    thumbnailCheck($bytes !== false && getimagesizefromstring($bytes)[0] === 200,
        'generated thumbnail is included in the submitted package ZIP');
    $image = imagecreatefromstring($bytes);
    $pixel = imagecolorat($image, 100, 100);
    imagedestroy($image);
    thumbnailCheck((($pixel >> 8) & 255) > 240 && (($pixel >> 16) & 255) < 10,
        'repackaging a publication with a cover replaces the old thumbnail with the updated PDF page');
    $image = imagecreatefromstring($secondBytes);
    $pixel = imagecolorat($image, 100, 100);
    imagedestroy($image);
    thumbnailCheck(($pixel & 255) > 240 && (($pixel >> 16) & 255) < 10,
        'multi-publication package generates each entry from its own example PDF');
    file_put_contents($template . '/examples/Guide.pdf', 'not a PDF');
    try {
        createPublicationFirstPageThumbnail($template . '/examples/Guide.pdf', $thumbnail);
        throw new RuntimeException('Invalid PDF accepted.');
    } catch (RuntimeException $expected) {
        thumbnailCheck(str_contains($expected->getMessage(), 'Cannot render'), 'invalid PDF fails explicitly');
    }
    thumbnailCheck(glob($template . '/examples/.page-thumbnail-*') === [], 'temporary renderer files are cleaned');
    $source = file_get_contents(dirname(__DIR__, 2) . '/pages/publications.php');
    $start = strpos($source, 'function renderPublicationEntry(');
    $end = strpos($source, 'mysqli_close($conn)', $start);
    eval(substr($source, $start, $end - $start));
    $entry = [
        'pub_id' => 1, 'pub_title' => 'Example Guide', 'pub_subtitle' => 'Subtitle',
        'pub_author' => 'Example Author', 'position' => '', 'organization' => '',
        'pub_description' => 'Description text.', 'author_id' => 1, 'template_dir_name' => 'Guide',
        'base_pub_filename' => 'Guide.md', 'link_example_pdf' => '', 'link_example_html' => '',
        'pub_examples_folder_filesystem' => $template . '/examples/', 'pub_examples_folder_url' => '/examples/',
        'template_folder_url' => '/templates/Guide/', 'generated_doc_folder_base' => 'Guide',
        'kind' => 'publication', 'pin_order' => null, 'thumbnail' => '/examples/Guide.example-first-page.jpg',
    ];
    ob_start();
    renderPublicationEntry($entry, '/images/');
    $html = ob_get_clean();
    thumbnailCheck(str_contains($html, "<div class='pub-description'><img class='pub-cover-thumbnail'") &&
        str_contains($html, "loading='lazy'"), 'catalog renderer places lazy-loaded thumbnail beside the description');
    $entry['thumbnail'] = null;
    ob_start();
    renderPublicationEntry($entry, '/images/');
    $html = ob_get_clean();
    thumbnailCheck(!str_contains($html, 'pub-cover-thumbnail') && str_contains($html, 'Description text.'),
        'entries without a thumbnail retain existing catalog content');
} finally {
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($iterator as $file) {
        $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
    }
    rmdir($root);
}
