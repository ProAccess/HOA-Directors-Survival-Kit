<?php
declare(strict_types=1);

require_once __DIR__ . '/../utilities/publication_catalog.php';

$root = sys_get_temp_dir() . '/hoa-catalog-names-' . bin2hex(random_bytes(6));
$template = $root . '/authors/1/templates/Guide';
if (!mkdir($template, 0700, true)) throw new RuntimeException('Cannot create test fixture.');
$manifestPath = $template . '/_publications.json';
try {
    $manifest = ['publications' => [
        ['id' => 'first', 'entry_file' => 'First_Guide.md', 'label' => 'Board Guide'],
        ['id' => 'second', 'entry_file' => 'Second-Guide.md', 'label' => 'Administrator Guide'],
        ['id' => 'blank', 'entry_file' => 'Blank_Guide.md', 'label' => '  ']
    ]];
    if (file_put_contents($manifestPath, json_encode($manifest, JSON_THROW_ON_ERROR)) === false) {
        throw new RuntimeException('Cannot write test manifest.');
    }
    $entry = ['pub_author_ID' => 1, 'pub_template_folder' => 'Guide',
        'pub_publication_key' => 'second', 'pub_filename' => 'Second-Guide.md',
        'pub_title' => 'Redwood Acres Homeowners Association'];
    $check = static function (string $expected, array $entry) use ($root): void {
        $actual = catalogAdminPublicationName($entry, $root);
        if ($actual !== $expected) throw new RuntimeException("Expected {$expected}; got {$actual}");
    };
    $check('Administrator Guide', $entry);
    $check('Board Guide', array_replace($entry, ['pub_publication_key' => 'first']));
    $check('Administrator Guide', array_replace($entry, ['pub_publication_key' => '']));
    $check('Second Guide', array_replace($entry, ['pub_publication_key' => 'missing']));
    $check('Blank Guide', array_replace($entry, ['pub_publication_key' => 'blank', 'pub_filename' => 'Blank_Guide.md']));
    $check('Second Guide', array_replace($entry, ['pub_template_folder' => 'Missing']));
    $check('Second Guide', array_replace($entry, ['pub_template_folder' => '../Guide']));
    if ($entry['pub_title'] !== 'Redwood Acres Homeowners Association') {
        throw new RuntimeException('Document metadata was modified.');
    }
    echo "PASS manifest labels, variant identity, legacy entries, filename fallbacks, and unchanged titles\n";
} finally {
    unlink($manifestPath);
    rmdir($template);
    rmdir(dirname($template));
    rmdir(dirname($template, 2));
    rmdir(dirname($template, 3));
    rmdir($root);
}
