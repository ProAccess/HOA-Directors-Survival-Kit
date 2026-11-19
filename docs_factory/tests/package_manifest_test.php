<?php

require_once dirname(__DIR__) . '/utilities/package_publish.php';

$root = dirname(__DIR__, 2) . '/.package-manifest-' . bin2hex(random_bytes(8));
mkdir($root);
mkdir($root . '/Binder');
$publish_config = [];
function getFileOperationBasePath($authorId)
{
    global $root;
    return $root . '/';
}
function checkPackage(bool $ok, string $label): void
{
    if (!$ok) throw new RuntimeException($label);
    echo "PASS $label\n";
}
$manifest = [
    'template_id' => 'binder',
    'template_label' => 'Binder',
    'primary_publication' => 'cover-inserts',
    'publications' => [
        ['id' => 'cover-inserts', 'label' => 'Cover Inserts', 'entry_file' => 'Cover Inserts.md', 'yaml_file' => 'Cover_Inserts_YAML.yaml'],
        ['id' => 'spine', 'label' => 'Spine', 'entry_file' => 'Spine.md', 'yaml_file' => 'Spine_YAML.yaml'],
    ],
];
$yaml = "title: '{assn_name} Binder'\nsubtitle: Cover Inserts\ndescription: A useful binder cover.\nauthor: Author\n";
file_put_contents($root . '/Binder/_publications.json', json_encode($manifest));
file_put_contents($root . '/Binder/Cover Inserts.md', "# Cover\n");
file_put_contents($root . '/Binder/Spine.md', "# Spine\n");
file_put_contents($root . '/Binder/Cover_Inserts_YAML.yaml', $yaml);
file_put_contents($root . '/Binder/Spine_YAML.yaml', "title: Spine\n");
file_put_contents($root . '/Binder/Binder_YAML.yaml', "title: Wrong metadata\ndescription: ''\n");
$settingsDefinition = json_encode(['version' => 1, 'id' => 'example', 'title' => 'Example', 'description' => '',
    'inputs' => [], 'fields' => [['id' => 'amount', 'label' => 'Amount', 'type' => 'number', 'default_value' => 1]],
    'tables' => [], 'checks' => []]);
file_put_contents($root . '/Binder/template-settings.json', $settingsDefinition);
foreach (['images-md', 'css-md'] as $folder) {
    $assetRoot = $root . '/Binder/' . $folder;
    mkdir($assetRoot . '/nested', 0755, true);
    file_put_contents($assetRoot . '/asset.txt', 'retained resource');
    file_put_contents($assetRoot . '/Standalone 2.txt', 'retained numbered resource');
    foreach (['.DS_Store', 'Thumbs.db', '._asset.txt', '~$asset.txt', '.template-settings.lock'] as $metadataFile) {
        file_put_contents($assetRoot . '/' . $metadataFile, 'metadata');
        file_put_contents($assetRoot . '/nested/' . $metadataFile, 'nested metadata');
    }
    foreach (['assets', 'assets 2', 'assets copy', '._metadata'] as $directory) {
        mkdir($assetRoot . '/' . $directory);
        file_put_contents($assetRoot . '/' . $directory . '/resource.txt', 'resource');
    }
}

// Catalog metadata functions (no database or HTTP dispatcher is involved)
require_once dirname(__DIR__) . '/utilities/catalog_submission.php';
$catalog = file_get_contents(dirname(__DIR__) . '/utilities/catalog_submission.php');
try {
    $copySource = $root . '/copy-source-fixture';
    $copyDestination = $root . '/copy-destination-fixture';
    mkdir($copySource);
    mkdir($copySource . '/examples');
    file_put_contents($copySource . '/examples/Guide.pdf', 'original PDF');
    mkdir($copySource . '/examples 2');
    file_put_contents($copySource . '/examples 2/Guide.pdf', 'Finder conflict PDF');
    mkdir($copySource . '/assets copy');
    file_put_contents($copySource . '/assets copy/image.png', 'backup image');
    file_put_contents($copySource . '/Guide.md', 'original guide');
    file_put_contents($copySource . '/Guide 2.md', 'Finder conflict guide');
    file_put_contents($copySource . '/Standalone 2.md', 'numbered file without a base sibling');
    file_put_contents($copySource . '/Guide copy.md', 'backup guide');
    file_put_contents($copySource . '/.DS_Store', 'system metadata');
    file_put_contents($copySource . '/._Guide.md', 'AppleDouble metadata');
    checkPackage(copyDirectoryRecursive($copySource, $copyDestination), 'catalog copy succeeds with Finder conflicts and backup entries');
    checkPackage(catalogPackageFingerprint($copySource) === catalogPackageFingerprint($copyDestination),
        'catalog verification uses the same exclusions as copying, including examples 2');
    checkPackage(!file_exists($copyDestination . '/examples 2') && !file_exists($copyDestination . '/Guide 2.md')
        && !file_exists($copyDestination . '/assets copy') && !file_exists($copyDestination . '/Guide copy.md')
        && !file_exists($copyDestination . '/.DS_Store') && !file_exists($copyDestination . '/._Guide.md'),
        'catalog copy preserves existing duplicate and system-file exclusions');
    checkPackage(is_file($copyDestination . '/Standalone 2.md'), 'numbered files without base siblings are retained');
    $copyHash = catalogPackageFingerprint($copySource);
    file_put_contents($copyDestination . '/examples/Guide.pdf', 'corrupted PDF');
    checkPackage($copyHash !== catalogPackageFingerprint($copyDestination), 'catalog verification still rejects changed publication content');

    $missingMetadata = validateTemplateMetadata(['title' => '', 'description' => ''], 'Binder');
    checkPackage(str_contains($missingMetadata['issues'][0], 'Enter a Title in Finalize Publication Info'), 'missing title identifies the author field to complete');
    checkPackage(str_contains($missingMetadata['issues'][1], 'Enter a Description in Finalize Publication Info')
        && str_contains($missingMetadata['issues'][1], 'Subtitle does not replace'), 'missing description identifies its field and distinguishes subtitle');
    $result = packageTemplateForPublication('1', 'Binder', 'Cover Inserts.md');
    checkPackage($result['success'], 'manifest-based template packages successfully');
    checkPackage($result['package_info']['yaml_file'] === 'Cover_Inserts_YAML.yaml', 'package reports primary YAML rather than last scanned YAML');
    $package = $result['package_info']['package_path'];
    $packagedManifest = requirePackagedPublicationsManifest($package);
    $primary = getPrimaryPublicationFromManifest($packagedManifest);
    $metadata = parseYamlMetadata(file_get_contents(getPublicationYamlPath($package, $primary)));
    checkPackage($metadata['description'] === 'A useful binder cover.', 'catalog resolves description from primary YAML, not folder-named decoy');
    checkPackage($metadata['title'] === '{assn_name} Binder', 'catalog preserves intentional profile expressions');
    checkPackage(validateTemplateMetadata($metadata, 'Binder')['valid'], 'primary metadata passes catalog validation');
    $zip = new ZipArchive();
    checkPackage($zip->open($result['zip_path']) === true, 'package ZIP opens');
    checkPackage($zip->getFromName('_publications.json') === json_encode($manifest), 'ZIP includes manifest without modification');
    checkPackage($zip->getFromName('Cover_Inserts_YAML.yaml') === $yaml, 'ZIP preserves complete source YAML');
    checkPackage($zip->getFromName('Spine_YAML.yaml') !== false, 'ZIP includes secondary publication YAML');
    checkPackage($zip->getFromName('template-settings.json') === $settingsDefinition, 'ZIP includes the validated settings definition without modification');
    foreach (['images-md', 'css-md', 'examples/images-md', 'examples/css-md'] as $folder) {
        checkPackage($zip->getFromName($folder . '/asset.txt') === 'retained resource' &&
            $zip->getFromName($folder . '/Standalone 2.txt') === 'retained numbered resource' &&
            $zip->getFromName($folder . '/assets/resource.txt') === 'resource', "$folder retains required resources");
        checkPackage($zip->locateName($folder . '/.DS_Store') === false &&
            $zip->locateName($folder . '/nested/.DS_Store') === false &&
            $zip->locateName($folder . '/nested/Thumbs.db') === false &&
            $zip->locateName($folder . '/nested/._asset.txt') === false &&
            $zip->locateName($folder . '/nested/~$asset.txt') === false &&
            $zip->locateName($folder . '/nested/.template-settings.lock') === false &&
            $zip->locateName($folder . '/assets copy/resource.txt') === false &&
            $zip->locateName($folder . '/assets 2/resource.txt') === false &&
            $zip->locateName($folder . '/._metadata/resource.txt') === false,
            "$folder excludes metadata and prunes excluded directory subtrees");
        checkPackage(!file_exists($package . '/' . $folder . '/.DS_Store') &&
            !is_dir($package . '/' . $folder . '/assets copy'), "$folder is clean in the unpacked local catalog package too");
    }
    $zip->close();
    HOAKit\CatalogPackageImport::extractArchive($result['zip_path'], $root . '/received-package');
    checkPackage(file_get_contents($root . '/received-package/images-md/asset.txt') === 'retained resource',
        'generated ZIP passes the real live-import extractor without relaxing hidden-path validation');
    file_put_contents($package . '/images-md/.DS_Store', 'late Finder metadata');
    file_put_contents($package . '/examples/images-md/._asset.txt', 'late AppleDouble metadata');
    $zipCandidates = [];
    foreach (packagePublishDirectoryIterator($package) as $entry) $zipCandidates[] = $entry->getPathname();
    checkPackage(!in_array($package . '/images-md/.DS_Store', $zipCandidates, true) &&
        !in_array($package . '/examples/images-md/._asset.txt', $zipCandidates, true),
        'final ZIP iterator also excludes metadata arriving after resources were copied');

    mkdir($root . '/Binder/examples');
    file_put_contents($root . '/Binder/examples/Cover Inserts.pdf', 'Ready PDF');
    file_put_contents($root . '/Binder/Cover_Inserts_YAML.yaml', $yaml . "customized: false\navailable_formats: [pdf]\n");
    $fixedResult = packageTemplateForPublication('1', 'Binder', 'Cover Inserts.md');
    checkPackage($fixedResult['success'], 'fixed publication packages from uploaded PDF without HTML or test render');
    checkPackage($zip->open($fixedResult['zip_path']) === true, 'fixed package ZIP opens');
    checkPackage($zip->getFromName('examples/Cover Inserts.pdf') === 'Ready PDF', 'fixed package includes exact uploaded PDF bytes');
    $zip->close();

    $legacyManifest = $manifest;
    $legacyManifest['publications'][0]['yaml_file'] = 'Binder-Cover_YAML.yaml';
    rename($root . '/Binder/Cover_Inserts_YAML.yaml', $root . '/Binder/Binder-Cover_YAML.yaml');
    file_put_contents($root . '/Binder/_publications.json', json_encode($legacyManifest));
    $legacyResult = packageTemplateForPublication('1', 'Binder', 'Cover Inserts.md');
    checkPackage($legacyResult['success'], 'fixed publication packages with explicit non-derived YAML filename');
    $legacyPackage = $legacyResult['package_info']['package_path'];
    $legacyPublication = getPrimaryPublicationFromManifest(requirePackagedPublicationsManifest($legacyPackage));
    checkPackage(catalogPublicationNamingError($legacyPublication) === null, 'submission naming validation accepts packaged explicit YAML mapping');
    $legacyMetadata = parseYamlMetadata(file_get_contents(getPublicationYamlPath($legacyPackage, $legacyPublication)));
    checkPackage($legacyMetadata['title'] === '{assn_name} Binder', 'submission reads metadata from explicitly mapped YAML');
    rename($root . '/Binder/Binder-Cover_YAML.yaml', $root . '/Binder/Cover_Inserts_YAML.yaml');
    file_put_contents($root . '/Binder/_publications.json', json_encode($manifest));

    unlink($root . '/Binder/Spine_YAML.yaml');
    $failure = packageTemplateForPublication('1', 'Binder', 'Cover Inserts.md');
    checkPackage(!$failure['success'] && str_contains($failure['message'], 'Spine_YAML.yaml'), 'missing secondary YAML blocks packaging');
    checkPackage(is_file($package . '/_publications.json'), 'validation failure leaves previous package intact');
    unlink($root . '/Binder/_publications.json');
    $failure = packageTemplateForPublication('1', 'Binder', 'Cover Inserts.md');
    checkPackage(!$failure['success'] && str_contains($failure['message'], '_publications.json'), 'no legacy fallback without manifest');
    file_put_contents($root . '/Binder/_publications.json', '{invalid json');
    $failure = packageTemplateForPublication('1', 'Binder', 'Cover Inserts.md');
    checkPackage(!$failure['success'], 'malformed manifest is rejected');
    $invalid = $manifest;
    $invalid['primary_publication'] = 'not-defined';
    file_put_contents($root . '/Binder/_publications.json', json_encode($invalid));
    $failure = packageTemplateForPublication('1', 'Binder', 'Cover Inserts.md');
    checkPackage(!$failure['success'] && str_contains($failure['message'], 'primary_publication'), 'undefined primary publication is rejected');
    $copied = $manifest;
    $copied['template_id'] = 'directors_handbook';
    file_put_contents($root . '/Binder/_publications.json', json_encode($copied));
    file_put_contents($root . '/Binder/Spine_YAML.yaml', "title: Spine\n");
    $failure = packageTemplateForPublication('1', 'Binder', 'Cover Inserts.md');
    checkPackage(!$failure['success'] && str_contains($failure['message'], 'template_id'), 'template_id copied from another template blocks packaging');

    $manifest['publications'][1]['yaml_file'] = '../outside_YAML.yaml';
    file_put_contents($root . '/outside_YAML.yaml', 'title: Outside');
    file_put_contents($root . '/Binder/_publications.json', json_encode($manifest));
    try {
        requirePackagedPublicationsManifest($root . '/Binder');
        throw new RuntimeException('Escaping path was accepted');
    } catch (RuntimeException $e) {
        checkPackage(str_contains($e->getMessage(), 'missing or invalid yaml_file'), 'manifest paths must remain inside template folder');
    }
    foreach (['Directors_Handbook', 'HOA_Directors_Survival_Kit', 'Directors_Binder_Cover_Art_Inserts'] as $name) {
        $active = requirePackagedPublicationsManifest(dirname(__DIR__) . '/authorfiles/1/templates/' . $name);
        checkPackage(getPrimaryPublicationFromManifest($active) !== null, "$name supports manifest-only packaging");
        $activeRoot = dirname(__DIR__) . '/authorfiles/1/templates/' . $name;
        foreach ($active['publications'] as $publication) {
            $activeMetadata = parseYamlMetadata(file_get_contents(getPublicationYamlPath($activeRoot, $publication)));
            checkPackage(validateTemplateMetadata($activeMetadata, $name)['valid'], "{$publication['id']} has required catalog metadata");
        }
    }
    checkPackage(str_contains($catalog, 'getPublicationYamlPath($sourcePath, $publication)'), 'catalog validates each manifest publication YAML before activation');
    checkPackage(strpos($catalog, 'catalogPackageDetails($sourcePath, $templateName, $requireValidMetadata)')
        < strpos($catalog, 'rename($destPath, $previous)'), 'catalog validates package before replacing existing template');
} finally {
    // Delete only the unique temporary fixture created by this test.
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($iterator as $item) {
        $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    }
    rmdir($root);
}
