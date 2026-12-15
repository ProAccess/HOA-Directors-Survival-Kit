<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

use HOAKit\HtmlSupportAssets;

$root = sys_get_temp_dir() . '/hoa-html-support-' . bin2hex(random_bytes(6));
mkdir($root);
$check = static function (bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
};
$remove = static function (string $path) use (&$remove): void {
    if (is_dir($path) && !is_link($path)) {
        foreach (new DirectoryIterator($path) as $item) {
            if (!$item->isDot()) $remove($item->getPathname());
        }
        rmdir($path);
    } else {
        unlink($path);
    }
};
try {
    $html = $root . '/Users Guide.html';
    foreach (['a', 'b'] as $run) {
        $name = 'temp_hoakit_' . str_repeat($run, 32) . '_Users-Guide_files';
        mkdir("$root/$name");
        file_put_contents("$root/$name/script.js", $run);
        file_put_contents($html, '<script src="' . $name . '/script.js"></script>');
        HtmlSupportAssets::normalize($html, 'Users Guide');
        $check(str_contains(file_get_contents($html), 'Users%20Guide_html_support/script.js'), 'HTML references must use the stable support name.');
        $check(file_get_contents("$root/Users Guide_html_support/script.js") === $run, 'Regeneration must refresh support assets.');
        touch("$root/$name", time() - 172800);
        touch("$root/$name/script.js", time() - 172800);
    }
    file_put_contents("$root/snapshot.html", '<script src="temp_hoakit_' . str_repeat('a', 32) . '_Users-Guide_files/script.js"></script>');
    $check(HtmlSupportAssets::pruneLegacy($root, time() - 86400) === 1, 'Only unreferenced legacy folders may be pruned.');
    $check(is_file("$root/temp_hoakit_" . str_repeat('a', 32) . '_Users-Guide_files/script.js'), 'Existing HTML snapshots must retain their dependencies.');
    $check(HtmlSupportAssets::isSupportFolder('Users Guide_html_support') && HtmlSupportAssets::isSupportFolder('Users-Guide_files'), 'Packaging must accept new and legacy support names.');
    mkdir("$root/New-Document_files");
    file_put_contents("$root/New-Document_files/asset.css", 'new');
    file_put_contents($html, '<link href="New-Document_files/asset.css">');
    symlink("$root/New-Document_files", "$root/Unsafe_html_support");
    try {
        HtmlSupportAssets::normalize($html, 'Unsafe');
        throw new RuntimeException('Symbolic-link destination was accepted.');
    } catch (RuntimeException $error) {
        $check(str_contains($error->getMessage(), 'symbolic links'), 'Unsafe paths must fail explicitly.');
    }
    echo "PASS stable HTML support names, refreshed assets, reference-safe cleanup and link protection\n";
} finally {
    $remove($root);
}
