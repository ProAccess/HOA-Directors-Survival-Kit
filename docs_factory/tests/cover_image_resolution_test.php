<?php

$root = dirname(__DIR__, 2);
require_once $root . '/docs_factory/utilities/association_access.php';
$source = file_get_contents($root . '/docs_factory/utilities/compose_cover.php');
$start = strpos($source, 'function resolve_cover_input_file(');
$end = strpos($source, '// Helper: rewrite saved SVG background', $start);
if ($start === false || $end === false) throw new RuntimeException('Cannot locate cover image helpers.');
eval(substr($source, $start, $end - $start));

function checkCoverImage(bool $ok, string $label): void
{
    if (!$ok) throw new RuntimeException($label);
    echo "PASS $label\n";
}

$factory = $root . '/docs_factory/';
$resolve = function ($href) use ($factory) {
    return resolve_local_image($href, true, '1', null, 'https://proaccess:8890/docs_factory/',
        'authorfiles/', 'userfiles/', $factory . 'authorfiles/', $factory . 'userfiles/',
        $factory . 'gendocs/', $factory . 'authorfiles/1/cover_templates/',
        'https://proaccess:8890/docs_factory/publications/cover_templates/');
};
foreach (['Binder cover inserts.svg', 'Cover-Directors Handbook.svg', 'Users guide.svg', 'cover-example-1.svg'] as $name) {
    $cover = new DOMDocument();
    checkCoverImage($cover->load($factory . 'authorfiles/1/cover_templates/' . $name), "$name is valid SVG");
    foreach ($cover->getElementsByTagName('image') as $image) {
        $href = $image->getAttribute('href') ?: $image->getAttributeNS('http://www.w3.org/1999/xlink', 'href');
        checkCoverImage(str_starts_with($href, '/docs_factory/') && is_file($resolve($href) ?: ''),
            "$name image uses a resolvable local path");
    }
}
$photo = $factory . 'authorfiles/1/cover_templates/gazebo on lake-2400.jpg';
$url = 'https://proaccess:8890/docs_factory/publications/cover_templates/gazebo%20on%20lake-2400.jpg';
checkCoverImage($resolve($url) === $photo, 'Encoded global photo URL resolves to the actual image');
checkCoverImage($resolve($url . '?v=1') === $photo, 'Cache query does not affect image resolution');
checkCoverImage($resolve('https://proaccess:8890/docs_factory/utilities/file_functions.php?path=' .
    rawurlencode('docs_factory/publications/cover_templates/gazebo on lake-2400.jpg')) === $photo,
    'Served image path is decoded exactly once');
$coverDir = realpath($factory . 'authorfiles/1/cover_templates');
$resolveRelative = fn($href) => resolve_local_image($href, true, '1', null, 'https://proaccess:8890/docs_factory/',
    'authorfiles/', 'userfiles/', $factory . 'authorfiles/', $factory . 'userfiles/',
    $factory . 'gendocs/', $factory . 'authorfiles/1/cover_templates/',
    'https://proaccess:8890/docs_factory/publications/cover_templates/', $coverDir);
checkCoverImage($resolveRelative('gazebo%20on%20lake-2400.jpg?v=2#frag') === realpath($photo),
    'Relative SVG image URI is decoded before resolving');
$svg = '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="600" height="800">'
    . '<g id="hoakit-overlays"><image id="Photo" x="0" y="400" width="600" height="194" xlink:href="' . $url . '"/></g></svg>';
$embedded = localize_svg_image_hrefs($svg, $resolve);
$doc = new DOMDocument();
$doc->loadXML($embedded);
$href = $doc->getElementsByTagName('image')->item(0)->getAttribute('href');
checkCoverImage(str_starts_with($href, 'data:image/jpeg;base64,'), 'PDF artwork contains embedded photo bytes');
checkCoverImage(base64_decode(substr($href, strpos($href, ',') + 1), true) === file_get_contents($photo),
    'Embedded photo matches the selected gazebo image exactly');

function runCoverImageCommand(array $command): string
{
    $process = proc_open($command, [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
    if (!is_resource($process)) throw new RuntimeException('Cannot start PDF validation command.');
    fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    if (proc_close($process) !== 0) throw new RuntimeException($err);
    return $out;
}

$dir = sys_get_temp_dir() . '/cover-photo-' . bin2hex(random_bytes(8));
mkdir($dir);
$workspace = $dir . '/WORKSPACE';
try {
    mkdir($workspace);
    copy($photo, "$workspace/photo.jpg");
    hoaUseAssociationStore([
        'root' => $dir,
        'ready' => fn(): bool => true,
        'members' => fn(string $id): array => [['assn_id' => $id, 'uid' => 17, 'role' => 'owner']],
    ]);
    $selectWorkspaceImage = fn() => resolve_cover_input_file($workspace, "$workspace/photo.jpg", $dir);
    $_SESSION = ['login' => true, 'uid' => 17];
    checkCoverImage($selectWorkspaceImage() === realpath("$workspace/photo.jpg"), 'Members can select workspace artwork');
    $_SESSION = ['login' => true, 'uid' => 18, 'is_author' => true, 'author_id' => 5];
    try {
        $selectWorkspaceImage();
        throw new RuntimeException('Workspace artwork authorized a nonmember.');
    } catch (HoaAssociationAccessDenied) {
        checkCoverImage(true, 'Author privileges do not grant workspace artwork access');
    }

    file_put_contents($dir . '/cover.svg', $embedded);
    runCoverImageCommand(['rsvg-convert', '-f', 'pdf', '--width', '612', '--height', '792',
        '-o', $dir . '/cover.pdf', $dir . '/cover.svg']);
    $images = runCoverImageCommand(['pdfimages', '-list', $dir . '/cover.pdf']);
    $foundImage = preg_match('/image\s+(\d+)\s+(\d+)/', $images, $dimensions);
    checkCoverImage($foundImage && (int)$dimensions[1] >= 2400 && (int)$dimensions[2] >= 782,
        'Generated PDF contains the gazebo photo at full resolution');
} finally {
    foreach (['cover.svg', 'cover.pdf', 'WORKSPACE/photo.jpg'] as $name) {
        if (is_file($dir . '/' . $name)) unlink($dir . '/' . $name);
    }
    if (is_dir($workspace)) rmdir($workspace);
    rmdir($dir);
}
