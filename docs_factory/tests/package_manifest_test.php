<?php

require_once dirname(__DIR__) . '/utilities/package_publish.php';

$root = dirname(__DIR__, 2) . '/.package-manifest-' . bin2hex(random_bytes(8));
mkdir($root);
$fixtureLock = fopen("$root/.test-active.lock", 'x+');
if (!$fixtureLock || !flock($fixtureLock, LOCK_EX)) {
    throw new RuntimeException('Cannot lock package manifest test fixture.');
}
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
file_put_contents($root . '/Binder/Customized_Cover Inserts.md', "Test profile data\n");
file_put_contents($root . '/Binder/Customized_Spine.md', "Another test profile\n");
file_put_contents($root . '/Binder/Customized_Notes.md', "Reusable included notes\n");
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
    $offloaded = packagePublishUnreadableFileMessage('cover/Art.jpg',
        'hash_file(): Read of 8192 bytes failed with errno=11 Resource deadlock avoided', 'Darwin');
    checkPackage(str_contains($offloaded, 'cover/Art.jpg') && str_contains($offloaded, 'stored only in iCloud'),
        'offloaded iCloud package file names the file and explains how to download it');
    checkPackage(!str_contains(packagePublishUnreadableFileMessage('cover/Art.jpg', 'Permission denied'), 'iCloud'),
        'other unreadable package files omit the iCloud hint');
    checkPackage(!str_contains(packagePublishUnreadableFileMessage('cover/Art.jpg',
            'hash_file(): Read of 8192 bytes failed with errno=11 Resource temporarily unavailable', 'Darwin'), 'iCloud')
        && !str_contains(packagePublishUnreadableFileMessage('cover/Art.jpg',
            'hash_file(): Read of 8192 bytes failed with errno=11 Resource deadlock avoided', 'Linux'), 'iCloud'),
        'errno 11 on Linux (EAGAIN) or without the macOS deadlock text omits the iCloud hint');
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
    checkPackage($zip->locateName('Customized_Cover Inserts.md') === false &&
        $zip->locateName('Customized_Spine.md') === false &&
        !file_exists($package . '/Customized_Cover Inserts.md') &&
        !file_exists($package . '/Customized_Spine.md'),
        'temporary test-published Markdown for every variant is excluded from folder and ZIP');
    checkPackage($zip->getFromName('Customized_Notes.md') === "Reusable included notes\n" &&
        file_get_contents($root . '/Binder/Customized_Cover Inserts.md') === "Test profile data\n",
        'unrelated source Markdown and original test files remain unchanged');
    checkPackage($zip->getFromName('template-settings.json') === $settingsDefinition, 'ZIP includes the validated settings definition without modification');
    foreach (['images-md', 'css-md'] as $folder) {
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
    $readinessPath = $root . '/Binder/.package-readiness.json';
    $sourceFingerprint = packagePublishSourceFingerprint($root . '/Binder', '1_Binder');
    $packageFingerprint = packagePublishFingerprint(['package' => $package, 'package.zip' => $result['zip_path']]);
    checkPackage(!packagePublishReadiness($root . '/Binder', '1_Binder')['ready'],
        'an existing package without a readiness record is not assumed current');
    sharedContentWriteFile($readinessPath, json_encode([
        'version' => 1, 'source' => $sourceFingerprint, 'package' => $packageFingerprint
    ], JSON_THROW_ON_ERROR));
    checkPackage(packagePublishReadiness($root . '/Binder', '1_Binder')['ready'],
        'unchanged source, package folder and ZIP restore readiness from disk');
    $tempResources = $root . '/Binder/temp_hoakit_' . str_repeat('a', 32) . '_Guide_files';
    mkdir($tempResources);
    file_put_contents($tempResources . '/asset.js', 'temporary');
    checkPackage(packagePublishReadiness($root . '/Binder', '1_Binder')['ready'],
        'unreferenced temporary Test Publish resources do not invalidate a package');
    unlink($tempResources . '/asset.js');
    rmdir($tempResources);
    file_put_contents($root . '/Binder/Spine.md', "# Changed\n");
    checkPackage(!packagePublishReadiness($root . '/Binder', '1_Binder')['ready'],
        'a changed source file invalidates persisted readiness');
    file_put_contents($root . '/Binder/Spine.md', "# Spine\n");
    file_put_contents($root . '/Binder/Additional.md', "# New include\n");
    checkPackage(!packagePublishReadiness($root . '/Binder', '1_Binder')['ready'],
        'a newly added source file invalidates persisted readiness');
    unlink($root . '/Binder/Additional.md');
    file_put_contents($package . '/Spine.md', "# Tampered\n");
    checkPackage(!packagePublishReadiness($root . '/Binder', '1_Binder')['ready'],
        'a changed package folder invalidates persisted readiness');
    file_put_contents($package . '/Spine.md', "# Spine\n");
    $zipBytes = file_get_contents($result['zip_path']);
    file_put_contents($result['zip_path'], $zipBytes . 'changed');
    checkPackage(!packagePublishReadiness($root . '/Binder', '1_Binder')['ready'],
        'a changed ZIP invalidates persisted readiness');
    file_put_contents($result['zip_path'], $zipBytes);
    checkPackage(packagePublishReadiness($root . '/Binder', '1_Binder')['ready'],
        'unchanged bytes remain ready regardless of modification times');
    HOAKit\CatalogPackageImport::extractArchive($result['zip_path'], $root . '/received-package');
    checkPackage(file_get_contents($root . '/received-package/images-md/asset.txt') === 'retained resource',
        'generated ZIP passes the real live-import extractor without relaxing hidden-path validation');
    file_put_contents($package . '/images-md/.DS_Store', 'late Finder metadata');
    file_put_contents($package . '/images-md/._asset.txt', 'late AppleDouble metadata');
    $zipCandidates = [];
    foreach (packagePublishDirectoryIterator($package) as $entry) $zipCandidates[] = $entry->getPathname();
    checkPackage(!in_array($package . '/images-md/.DS_Store', $zipCandidates, true) &&
        !in_array($package . '/images-md/._asset.txt', $zipCandidates, true),
        'final ZIP iterator also excludes metadata arriving after resources were copied');

    mkdir($root . '/Binder/cover');
    $coverPath = $root . '/Binder/cover/Front.svg';
    $renderedCover = '<svg xmlns="http://www.w3.org/2000/svg"><g id="hoakit-overlays">'
        . '<text id="Title" data-cover-template-placeholder="{assn_name}" data-text="Test association" '
        . 'data-cover-original-text="Test association" transform="translate(5 8)">Test association</text></g></svg>';
    file_put_contents($coverPath, $renderedCover);
    $previousZipHash = hash_file('sha256', $result['zip_path']);
    $blocked = packageTemplateForPublication('1', 'Binder', 'Cover Inserts.md');
    checkPackage(!$blocked['success'] && str_contains($blocked['message'], 'test-profile text')
        && hash_file('sha256', $result['zip_path']) === $previousZipHash
        && file_get_contents($coverPath) === $renderedCover,
        'rendered cover text blocks packaging without changing the prior package or source');
    file_put_contents($root . '/Binder/cover/Front.pdf', 'test-profile PDF');
    $coverUpdates = ['Front.svg' => [
        'sha256' => hash('sha256', $renderedCover),
        'patches' => [['path' => [0, 0], 'template_text' => '{assn_name}',
            'template_placeholder' => '{assn_name}',
            'text_svg' => '<text xmlns="http://www.w3.org/2000/svg" transform="translate(5 8)">{assn_name}</text>']]
    ]];
    $preparedPackage = packageTemplateForPublication('1', 'Binder', 'Cover Inserts.md', null, $coverUpdates);
    checkPackage($preparedPackage['success'], 'validated reusable cover patches permit packaging');
    $preparedCover = file_get_contents($preparedPackage['package_info']['package_path'] . '/cover/Front.svg');
    checkPackage(str_contains($preparedCover, '{assn_name}') && !str_contains($preparedCover, 'Test association')
        && str_contains($preparedCover, 'translate(5 8)')
        && !file_exists($preparedPackage['package_info']['package_path'] . '/cover/Front.pdf')
        && file_get_contents($coverPath) === $renderedCover
        && file_get_contents($root . '/Binder/cover/Front.pdf') === 'test-profile PDF',
        'package contains the reusable design without rendered siblings, preserving author files');
    $previousZipHash = hash_file('sha256', $preparedPackage['zip_path']);
    $staleUpdates = $coverUpdates;
    $staleUpdates['Front.svg']['sha256'] = str_repeat('0', 64);
    $stale = packageTemplateForPublication('1', 'Binder', 'Cover Inserts.md', null, $staleUpdates);
    checkPackage(!$stale['success'] && hash_file('sha256', $preparedPackage['zip_path']) === $previousZipHash,
        'stale cover patches cannot replace the previous package');
    unlink($root . '/Binder/cover/Front.pdf');
    $reusableCover = str_replace('Test association', '{assn_name}', $renderedCover);
    file_put_contents($coverPath, str_replace('>{assn_name}</text>', '>Test association</text>', $reusableCover));
    $blocked = packageTemplateForPublication('1', 'Binder', 'Cover Inserts.md');
    checkPackage(!$blocked['success'] && str_contains($blocked['message'], 'test-profile text'),
        'placeholder metadata cannot hide rendered visible cover text');
    $groupSource = '<text xmlns="http://www.w3.org/2000/svg" data-text="{assn_name}"><tspan>{assn_name}</tspan></text>';
    file_put_contents($coverPath, '<svg xmlns="http://www.w3.org/2000/svg"><g id="hoakit-overlays"><g>'
        . '<text data-cover-template-node="' . htmlspecialchars($groupSource, ENT_QUOTES | ENT_XML1, 'UTF-8')
        . '" data-text="Test association"><tspan>Test association</tspan></text></g></g></svg>');
    $blocked = packageTemplateForPublication('1', 'Binder', 'Cover Inserts.md');
    checkPackage(!$blocked['success'] && str_contains($blocked['message'], 'test-profile text'),
        'rendered grouped text blocks packaging');
    $legacy = '<svg xmlns="http://www.w3.org/2000/svg"><g id="hoakit-overlays">'
        . '<text id="Title" data-text="Test association">Test association</text></g></svg>';
    file_put_contents($coverPath, $legacy);
    $blocked = packageTemplateForPublication('1', 'Binder', 'Cover Inserts.md');
    checkPackage(!$blocked['success'] && str_contains($blocked['message'], 'legacy cover contains rendered text')
        && hash_file('sha256', $result['zip_path']) === $previousZipHash,
        'legacy named fields without provenance cannot package rendered profile text');
    file_put_contents($coverPath, str_replace('Test association', 'Title', $legacy));
    file_put_contents($root . '/Binder/cover/Front.pdf', 'test-profile PDF');
    $blocked = packageTemplateForPublication('1', 'Binder', 'Cover Inserts.md');
    checkPackage(!$blocked['success'] && str_contains($blocked['message'], 'rendered PDF or image'),
        'legacy placeholders also protect against rendered cover siblings');
    unlink($root . '/Binder/cover/Front.pdf');
    file_put_contents($coverPath, $reusableCover);
    file_put_contents($root . '/Binder/cover/Front.pdf', 'test-profile PDF');
    $blocked = packageTemplateForPublication('1', 'Binder', 'Cover Inserts.md');
    checkPackage(!$blocked['success'] && str_contains($blocked['message'], 'rendered PDF or image')
        && hash_file('sha256', $result['zip_path']) === $previousZipHash,
        'rendered cover siblings block packaging without changing the prior package');
    unlink($root . '/Binder/cover/Front.pdf');
    $cleanResult = packageTemplateForPublication('1', 'Binder', 'Cover Inserts.md');
    checkPackage($cleanResult['success']
        && file_get_contents($cleanResult['package_info']['package_path'] . '/cover/Front.svg') === $reusableCover,
        'clean reusable cover retains its expression and design in the package');
    unlink($coverPath);
    rmdir($root . '/Binder/cover');

    $temporaryOne = 'temp_hoakit_' . str_repeat('a', 32) . '_Spine.md';
    $temporaryTwo = 'temp_hoakit_' . str_repeat('b', 32) . '_Spine.md';
    writeTestPublishTemporary($root . '/Binder', $temporaryOne, 'First profile');
    writeTestPublishTemporary($root . '/Binder', $temporaryTwo, 'Second profile');
    try {
        writeTestPublishTemporary($root . '/Binder', $temporaryOne, 'Replacement');
        throw new RuntimeException('An existing temporary file was replaced.');
    } catch (RuntimeException $error) {
        checkPackage(str_contains($error->getMessage(), 'without replacing') &&
            file_get_contents($root . '/Binder/' . $temporaryOne) === 'First profile' &&
            file_get_contents($root . '/Binder/' . $temporaryTwo) === 'Second profile',
            'concurrent Test Publish files are isolated and cannot overwrite existing content');
    }
    file_put_contents($root . '/Binder/' . substr($temporaryOne, 0, -3) . '.pdf', 'Temporary output');
    $currentResources = substr($temporaryOne, 0, -3) . ' cover_files';
    $staleResources = substr($temporaryTwo, 0, -3) . '_files';
    mkdir($root . '/Binder/' . $currentResources);
    mkdir($root . '/Binder/' . $staleResources);
    file_put_contents($root . '/Binder/' . $currentResources . '/script.js', 'current dependency');
    file_put_contents($root . '/Binder/' . $staleResources . '/script.js', 'stale dependency');
    file_put_contents($root . '/Binder/Spine.html', '<script src="' . rawurlencode($currentResources) . '/script.js"></script>');
    file_put_contents($root . '/Binder/Spine.pdf', 'root PDF');
    mkdir($root . '/Binder/examples');
    file_put_contents($root . '/Binder/examples/Spine.pdf', 'prebuilt PDF');
    file_put_contents($root . '/Binder/examples/Spine.docx', 'prebuilt Word download');
    file_put_contents($root . '/Binder/examples/Spine.html', 'old HTML example');
    mkdir($root . '/Binder/examples/Spine_html_support');
    file_put_contents($root . '/Binder/examples/Spine_html_support/script.js', 'old dependency');
    $temporaryPackage = packageTemplateForPublication('1', 'Binder', 'Cover Inserts.md');
    $packageDir = $temporaryPackage['package_info']['package_path'];
    checkPackage($temporaryPackage['success'] && !file_exists($packageDir . '/' . $temporaryOne)
        && !file_exists($packageDir . '/' . $temporaryTwo)
        && !file_exists($packageDir . '/examples/' . substr($temporaryOne, 0, -3) . '.pdf'),
        'active Test Publish inputs and outputs are excluded from the package');
    checkPackage(!file_exists($packageDir . '/examples/Spine.html')
        && !file_exists($packageDir . '/examples/' . $currentResources)
        && !file_exists($packageDir . '/examples/' . $staleResources)
        && !file_exists($packageDir . '/examples/Spine_html_support')
        && !file_exists($packageDir . '/examples/images-md')
        && !file_exists($packageDir . '/examples/css-md'),
        'root and prebuilt HTML examples and their resources are excluded');
    checkPackage(file_get_contents($packageDir . '/examples/Spine.pdf') === 'prebuilt PDF'
        && file_get_contents($packageDir . '/examples/Spine.docx') === 'prebuilt Word download',
        'prebuilt PDF examples and fixed Word downloads remain in the package');
    $pdfFingerprint = packagePublishSourceFingerprint($root . '/Binder', '1_Binder');
    file_put_contents($root . '/Binder/Spine.html', '<script src="' . rawurlencode($currentResources) . '/script.js"></script><!-- updated -->');
    file_put_contents($root . '/Binder/' . $currentResources . '/script.js', 'changed test output dependency');
    file_put_contents($root . '/Binder/examples/Spine.html', 'changed HTML');
    file_put_contents($root . '/Binder/examples/Spine_html_support/script.js', 'changed dependency');
    checkPackage(packagePublishSourceFingerprint($root . '/Binder', '1_Binder') === $pdfFingerprint,
        'changes to excluded HTML and its assets do not invalidate packaging');
    file_put_contents($root . '/Binder/examples/Spine.pdf', 'changed PDF');
    checkPackage(packagePublishSourceFingerprint($root . '/Binder', '1_Binder') !== $pdfFingerprint,
        'changes to a PDF example invalidate packaging');
    file_put_contents($root . '/Binder/examples/Spine.pdf', 'prebuilt PDF');
    $htmlTemporary = substr($temporaryOne, 0, -3) . '.html';
    copy($root . '/Binder/Spine.html', $root . '/Binder/' . $htmlTemporary);
    replacePreparedPublishOutput($root . '/Binder', $htmlTemporary, 'Spine.html');
    $readablePackage = packageTemplateForPublication('1', 'Binder', 'Cover Inserts.md');
    $readablePath = $readablePackage['package_info']['package_path'];
    checkPackage($readablePackage['success']
        && str_contains(file_get_contents($root . '/Binder/Spine.html'), 'Spine_html_support/script.js')
        && is_file($root . '/Binder/Spine_html_support/script.js')
        && !file_exists($readablePath . '/examples/Spine.html')
        && !file_exists($readablePath . '/examples/Spine_html_support'),
        'HTML Test Publish remains available without including it in the package');
    checkPackage($zip->open($readablePackage['zip_path']) === true
        && $zip->locateName('examples/Spine.html') === false
        && $zip->locateName('examples/Spine_html_support/script.js') === false
        && $zip->getFromName('examples/Spine.pdf') === 'prebuilt PDF'
        && $zip->getFromName('examples/Spine.docx') === 'prebuilt Word download',
        'package ZIP excludes HTML assets while retaining PDF and Word downloads');
    $zip->close();
    unlink($root . '/Binder/examples/Spine.html');
    unlink($root . '/Binder/examples/Spine_html_support/script.js');
    rmdir($root . '/Binder/examples/Spine_html_support');
    unlink($root . '/Binder/examples/Spine.pdf');
    unlink($root . '/Binder/examples/Spine.docx');
    unlink($root . '/Binder/Spine_html_support/script.js');
    rmdir($root . '/Binder/Spine_html_support');
    unlink($root . '/Binder/' . $currentResources . '/script.js');
    unlink($root . '/Binder/' . $staleResources . '/script.js');
    rmdir($root . '/Binder/' . $currentResources);
    rmdir($root . '/Binder/' . $staleResources);
    unlink($root . '/Binder/Spine.html');
    file_put_contents($root . '/Binder/Spine.pdf', 'Previous output');
    try {
        replacePreparedPublishOutput($root . '/Binder', substr($temporaryOne, 0, -3) . '.pdf', 'Cover Inserts.pdf');
        throw new RuntimeException('An unrelated output was accepted.');
    } catch (RuntimeException $error) {
        checkPackage(str_contains($error->getMessage(), 'does not match')
            && is_file($root . '/Binder/' . substr($temporaryOne, 0, -3) . '.pdf'),
            'a temporary output cannot replace a different publication');
    }
    replacePreparedPublishOutput($root . '/Binder', substr($temporaryOne, 0, -3) . '.pdf', 'Spine.pdf');
    checkPackage(file_get_contents($root . '/Binder/Spine.pdf') === 'Temporary output',
        'Test Publish replaces the prior output with a complete file');
    try {
        replacePreparedPublishOutput($root . '/Binder', substr($temporaryOne, 0, -3) . '.pdf', 'Spine.pdf');
        throw new RuntimeException('Missing output was accepted.');
    } catch (RuntimeException $error) {
        checkPackage(str_contains($error->getMessage(), 'missing or invalid')
            && file_get_contents($root . '/Binder/Spine.pdf') === 'Temporary output',
            'a missing Test Publish output leaves the prior output intact');
    }
    $outputOne = substr($temporaryOne, 0, -3) . '.pdf';
    $outputTwo = substr($temporaryTwo, 0, -3) . '.pdf';
    file_put_contents($root . '/Binder/' . $outputOne, 'First run');
    file_put_contents($root . '/Binder/' . $outputTwo, 'Second run');
    $lockDir = \HOAKit\PublicationPreparationCache::directoryForStorageRoot($root) . '/output-locks';
    if (!is_dir($lockDir)) mkdir($lockDir, 0700, true);
    $lockPath = $lockDir . '/' . hash('sha256', realpath($root . '/Binder') . '/Spine.pdf') . '.lock';
    $lock = fopen($lockPath, 'c');
    if ($lock === false || !flock($lock, LOCK_EX)) throw new RuntimeException('Cannot set up concurrency test.');
    $workerCode = 'require $argv[1]; require $argv[2]; replacePreparedPublishOutput($argv[3], $argv[4], "Spine.pdf", "Spine.md", $argv[5]);';
    $workers = [];
    foreach ([$outputOne, $outputTwo] as $outputName) {
        $process = proc_open([PHP_BINARY, '-r', $workerCode, dirname(__DIR__, 2) . '/vendor/autoload.php',
            dirname(__DIR__) . '/utilities/publications_manifest.php', $root . '/Binder', $outputName, $root],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($process)) throw new RuntimeException('Cannot start publication worker.');
        fclose($pipes[0]);
        $workers[] = [$process, $pipes];
    }
    usleep(200000);
    $bothWaiting = array_reduce($workers, static fn($waiting, $worker) =>
        $waiting && proc_get_status($worker[0])['running'], true);
    flock($lock, LOCK_UN);
    fclose($lock);
    foreach ($workers as [$process, $pipes]) {
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        if (proc_close($process) !== 0) throw new RuntimeException('Publication worker failed: ' . $stdout . $stderr);
    }
    checkPackage($bothWaiting && file_get_contents($root . '/Binder/Spine.pdf') ===
        file_get_contents($root . '/Binder/examples/Spine.pdf'),
        'concurrent Test Publish promotions serialize and leave matching output and download');
    file_put_contents($root . '/Binder/' . $outputOne, 'New run');
    unlink($root . '/Binder/Spine.pdf');
    mkdir($root . '/Binder/Spine.pdf');
    file_put_contents($root . '/Binder/examples/Spine.pdf', 'Previous download');
    try {
        replacePreparedPublishOutput($root . '/Binder', $outputOne, 'Spine.pdf', 'Spine.md', $root);
        throw new RuntimeException('A directory was accepted as an output file.');
    } catch (RuntimeException $error) {
        checkPackage(str_contains($error->getMessage(), 'previous output and download')
            && file_get_contents($root . '/Binder/examples/Spine.pdf') === 'Previous download'
            && file_get_contents($root . '/Binder/' . $outputOne) === 'New run',
            'a failed final output replacement restores the prior download');
    }
    rmdir($root . '/Binder/Spine.pdf');
    file_put_contents($root . '/Binder/Spine.pdf', 'Previous output');
    unlink($root . '/Binder/examples/Spine.pdf');
    mkdir($root . '/Binder/examples/Spine.pdf');
    try {
        replacePreparedPublishOutput($root . '/Binder', $outputOne, 'Spine.pdf', 'Spine.md', $root);
        throw new RuntimeException('A directory was accepted as a download.');
    } catch (RuntimeException $error) {
        checkPackage(str_contains($error->getMessage(), 'not a regular file')
            && file_get_contents($root . '/Binder/Spine.pdf') === 'Previous output'
            && file_get_contents($root . '/Binder/' . $outputOne) === 'New run',
            'an invalid download destination leaves the prior output intact');
    }
    rmdir($root . '/Binder/examples/Spine.pdf');
    unlink($root . '/Binder/' . $outputOne);
    unlink($root . '/Binder/Spine.pdf');
    unlink($root . '/Binder/' . $temporaryOne);
    unlink($root . '/Binder/' . $temporaryTwo);

    $explicitManifest = $manifest;
    $explicitManifest['publications'][] = [
        'id' => 'customized-notes', 'label' => 'Customized Notes',
        'entry_file' => 'Customized_Notes.md', 'yaml_file' => 'Customized_Notes_YAML.yaml'
    ];
    file_put_contents($root . '/Binder/_publications.json', json_encode($explicitManifest));
    file_put_contents($root . '/Binder/Customized_Notes_YAML.yaml', "title: Registered variant\n");
    $explicitResult = packageTemplateForPublication('1', 'Binder', 'Cover Inserts.md');
    checkPackage($explicitResult['success'] &&
        file_get_contents($explicitResult['package_info']['package_path'] . '/Customized_Notes.md') === "Reusable included notes\n",
        'an unrelated registered Customized_ entry remains in the package');
    $explicitManifest['publications'][] = [
        'id' => 'customized-spine', 'label' => 'Customized Spine',
        'entry_file' => 'Customized_Spine.md', 'yaml_file' => 'Customized_Spine_YAML.yaml'
    ];
    file_put_contents($root . '/Binder/_publications.json', json_encode($explicitManifest));
    file_put_contents($root . '/Binder/Customized_Spine_YAML.yaml', "title: Conflicting variant\n");
    try {
        assertTestPublishTemporaryFilename($root . '/Binder', 'Customized_Spine.md');
        throw new RuntimeException('Conflicting Test Publish temporary filename was allowed.');
    } catch (RuntimeException $error) {
        checkPackage(str_contains($error->getMessage(), 'registered publication entry') &&
            file_get_contents($root . '/Binder/Customized_Spine.md') === "Another test profile\n",
            'Test Publish rejects a registered entry before it can be overwritten');
    }
    assertTestPublishTemporaryFilename($root . '/Binder', 'Customized_Cover Inserts.md');
    try {
        assertTestPublishTemporaryFilename($root . '/Binder', 'customized_spine.md');
        throw new RuntimeException('Case-insensitive Test Publish collision was allowed.');
    } catch (RuntimeException $error) {
        checkPackage(str_contains($error->getMessage(), 'registered publication entry'),
            'Test Publish protects entries on case-insensitive filesystems');
    }
    $collision = packageTemplateForPublication('1', 'Binder', 'Cover Inserts.md');
    checkPackage(!$collision['success'] && str_contains($collision['message'], 'Customized_Spine.md') &&
        is_file($package . '/Customized_Notes.md'),
        'ambiguous test filename blocks packaging without changing the prior package');
    file_put_contents($root . '/Binder/_publications.json', json_encode($manifest));

    if (!is_dir($root . '/Binder/examples')) mkdir($root . '/Binder/examples');
    file_put_contents($root . '/Binder/examples/Cover Inserts.pdf', 'Ready PDF');
    file_put_contents($root . '/Binder/examples/Cover Inserts.docx', 'Ready Word');
    file_put_contents($root . '/Binder/Cover_Inserts_YAML.yaml', $yaml . "customized: false\navailable_formats: [pdf, docx]\n");
    $fixedResult = packageTemplateForPublication('1', 'Binder', 'Cover Inserts.md');
    checkPackage($fixedResult['success'], 'fixed publication packages from uploaded downloads without HTML or test render');
    checkPackage($zip->open($fixedResult['zip_path']) === true, 'fixed package ZIP opens');
    checkPackage($zip->getFromName('examples/Cover Inserts.pdf') === 'Ready PDF'
        && $zip->getFromName('examples/Cover Inserts.docx') === 'Ready Word',
        'fixed package includes exact uploaded PDF and Word bytes');
    $zip->close();
    file_put_contents($root . '/Binder/Spine_YAML.yaml', "title: Spine\ncustomized: false\navailable_formats: [pdf]\n");
    file_put_contents($root . '/Binder/examples/Spine.pdf', 'Ready fixed spine');
    mkdir($root . '/Binder/cover');
    file_put_contents($coverPath, $renderedCover);
    file_put_contents($root . '/Binder/cover/Front.pdf', 'Fixed cover');
    $allFixed = packageTemplateForPublication('1', 'Binder', 'Cover Inserts.md');
    checkPackage($allFixed['success'], 'fixed-only packages keep their intentionally rendered cover assets');
    unlink($root . '/Binder/cover/Front.pdf');
    unlink($coverPath);
    rmdir($root . '/Binder/cover');
    unlink($root . '/Binder/examples/Spine.pdf');
    file_put_contents($root . '/Binder/Spine_YAML.yaml', "title: Spine\n");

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
    try {
        assertTestPublishTemporaryFilename($root . '/Binder', 'Customized_Spine.md');
        throw new RuntimeException('Invalid manifest was accepted for Test Publish.');
    } catch (RuntimeException $error) {
        checkPackage(str_contains($error->getMessage(), 'manifest is invalid'),
            'invalid manifest blocks Test Publish before writing temporary Markdown');
    }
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
    if (isset($lockPath) && is_file($lockPath)) unlink($lockPath);
    if (isset($lockDir) && is_dir($lockDir)) {
        rmdir($lockDir);
        rmdir(dirname($lockDir));
    }
    // Delete only the unique temporary fixture created by this test.
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($iterator as $item) {
        $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    }
    rmdir($root);
    fclose($fixtureLock);
}
