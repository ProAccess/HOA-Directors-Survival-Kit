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
        ['id' => 'blank', 'entry_file' => 'Blank_Guide.md', 'label' => '  '],
        ['id' => 'companion', 'entry_file' => 'Companion.md', 'label' => 'Internal Label',
            'special_label' => '  Catalog Label  ', 'special_description' => '  Catalog description  '],
        ['id' => 'dynamic-description', 'entry_file' => 'Dynamic.md', 'label' => 'Dynamic',
            'special_description' => 'For {assn_name}'],
        ['id' => 'blank-description', 'entry_file' => 'Blank.md', 'label' => 'Blank',
            'special_description' => '  ']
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
    $companion = array_replace($entry, ['pub_publication_key' => 'companion', 'pub_filename' => 'Companion.md', 'pub_kind' => 'companion']);
    $check('Catalog Label', $companion);
    $check('Internal Label', array_replace($companion, ['pub_kind' => 'publication']));
    $check('Internal Label', array_replace($companion, ['pub_filename' => 'Other.md']));
    $check('Administrator Guide', array_replace($entry, ['pub_kind' => 'companion']));
    $checkSubtitle = static function (string $expected, array $row) use ($root): void {
        $actual = catalogAdminPublicationPresentation($row, $root)['subtitle'];
        if ($actual !== $expected) throw new RuntimeException("Expected subtitle {$expected}; got {$actual}");
    };
    $checkSubtitle('Catalog description', array_replace($companion, ['pub_subtitle' => '{ifThen(test, "yes", "no")}']));
    $checkSubtitle('Plain subtitle', array_replace($companion, ['pub_kind' => 'publication', 'pub_subtitle' => 'Plain subtitle']));
    $checkSubtitle('', array_replace($companion, ['pub_kind' => 'publication', 'pub_subtitle' => 'For {assn_name}']));
    $checkSubtitle('', array_replace($companion, ['pub_filename' => 'Other.md', 'pub_subtitle' => '{assn_name}']));
    $checkSubtitle('', array_replace($companion, ['pub_publication_key' => 'dynamic-description', 'pub_filename' => 'Dynamic.md', 'pub_subtitle' => 'Plain']));
    $checkSubtitle('Plain subtitle', array_replace($companion, ['pub_publication_key' => 'blank-description', 'pub_filename' => 'Blank.md', 'pub_subtitle' => 'Plain subtitle']));
    $checkSubtitle('', array_replace($companion, ['pub_template_folder' => 'Missing', 'pub_subtitle' => '{assn_name}']));
    if (catalogDisplayTitle('companion', 'Document title', ' Catalog Label ') !== 'Catalog Label'
        || catalogDisplayTitle('companion', 'Document title', '  ') !== 'Document title'
        || catalogDisplayTitle('publication', 'Document title', 'Catalog Label') !== 'Document title') {
        throw new RuntimeException('Catalog title selection is inconsistent.');
    }
    $adminPage = file_get_contents(__DIR__ . '/../../pages/admin.php');
    if ($adminPage === false || !str_contains($adminPage, "htmlspecialchars(\$entry['admin_presentation']['name'])")
        || !str_contains($adminPage, "htmlspecialchars(\$entry['admin_presentation']['subtitle'])")
        || str_contains($adminPage, 'Document title:')) {
        throw new RuntimeException('Dashboard must display the escaped presentation without the raw document title.');
    }
    if ($entry['pub_title'] !== 'Redwood Acres Homeowners Association') {
        throw new RuntimeException('Document metadata was modified.');
    }
    echo "PASS dashboard labels, companion catalog labels, fallbacks, and unchanged document titles\n";
} finally {
    unlink($manifestPath);
    rmdir($template);
    rmdir(dirname($template));
    rmdir(dirname($template, 2));
    rmdir(dirname($template, 3));
    rmdir($root);
}
