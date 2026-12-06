<?php

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

use HOAKit\PublicationPreparationCache;
use HOAKit\LegalPackageResolver;
use HOAKit\LegalZoneProcessor;

$source = file_get_contents(dirname(__DIR__) . '/utilities/file_functions.php');
foreach ([
    ['function normalizeRmdTextForLatex(', 'function getPublicationPreparationSnapshot('],
    ['function prepareRmdDocument(', "/**\n * Converts an Rmd"],
    ['function strip_yaml_front_matter(', '/* function convert_format_indicators'],
] as [$start, $end]) {
    $from = strpos($source, $start);
    $to = strpos($source, $end, $from);
    if ($from === false || $to === false) {
        throw new RuntimeException('Cannot locate production assembler.');
    }
    eval(substr($source, $from, $to - $from));
}

$testDir = sys_get_temp_dir() . '/publication-preparation-' . bin2hex(random_bytes(8)) . '/';
mkdir($testDir);
$preprocessCalls = 0;
function getFileOperationBasePath($assn_ID) { global $testDir; return $testDir; }
function validatePath($path) { return $path; }
function preprocess_images_for_pandoc_php($content) { global $preprocessCalls; $preprocessCalls++; return $content; }
function processYamlTemplateExpressions($content, $assn_ID) { return $content; }
function checkPreparation(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
    echo 'PASS ' . $message . "\n";
}

try {
    mkdir($testDir . 'sources');
    mkdir($testDir . 'sources/Test');
    mkdir($testDir . 'sources/Test/examples');
    mkdir($testDir . 'sources/Test/images-md');
    mkdir($testDir . 'legal');
    mkdir($testDir . 'code');
    file_put_contents($testDir . 'sources/Test/source.md', '# Guide');
    file_put_contents($testDir . 'sources/Test/include.md', 'Included guidance');
    file_put_contents($testDir . 'sources/Test/Test_YAML.yaml', "title: Guide\npreferred_format: pdf\navailable_formats: [pdf]\n");
    file_put_contents($testDir . 'sources/Test/images-md/figure.svg', '<svg/>');
    file_put_contents($testDir . 'sources/Test/template-settings.json', '{"version":1,"id":"example"}');
    file_put_contents($testDir . 'legal/authority.json', '{"version":1}');
    file_put_contents($testDir . 'code/engine.php', '<?php // version 1');
    $roots = [
        'templates' => ['path' => $testDir . 'sources', 'kind' => 'templates'],
        'legal' => ['path' => $testDir . 'legal', 'kind' => 'inputs'],
        'code' => ['path' => $testDir . 'code', 'kind' => 'code'],
    ];
    $context = ['profile' => ['name' => 'Acres'], 'ai' => true, 'entry' => 'Test/source.md'];
    $fingerprint = PublicationPreparationCache::fingerprint($roots, $context);
    checkPreparation(!str_starts_with(PublicationPreparationCache::directoryForStorageRoot($testDir), $testDir) &&
        PublicationPreparationCache::directoryForStorageRoot($testDir) !==
        PublicationPreparationCache::directoryForStorageRoot($testDir . 'sources'),
        'cache storage is outside publication folders and scoped by canonical storage root');
    $cache = new PublicationPreparationCache($testDir . 'cache');
    checkPreparation($cache->read('entry', $fingerprint) === null, 'missing cache is an explicit miss');
    $cache->write('entry', $fingerprint, 'Resolved guide');
    checkPreparation((new PublicationPreparationCache($testDir . 'cache'))->read('entry', $fingerprint) === 'Resolved guide',
        'assembly survives a new cache instance');
    checkPreparation($cache->read('other entry', $fingerprint) === null, 'publication slots are isolated');
    $settingsYamlPath = $testDir . 'sources/Test/Test_YAML.yaml';
    $withoutSettings = file_get_contents($settingsYamlPath);
    file_put_contents($settingsYamlPath, $withoutSettings . "template_settings:\n  version: 1\n  values: {amount: 0}\n");
    $settingsFingerprint = PublicationPreparationCache::fingerprint($roots, $context);
    checkPreparation($settingsFingerprint !== $fingerprint && $cache->read('entry', $settingsFingerprint) === null,
        'saved settings, including explicit zero, invalidate prepared content');
    file_put_contents($settingsYamlPath, $withoutSettings);
    foreach ([
        'sources/Test/include.md' => 'Changed include',
        'sources/Test/Test_YAML.yaml' => "title: Changed\n",
        'sources/Test/images-md/figure.svg' => '<svg>changed</svg>',
        'sources/Test/template-settings.json' => '{"version":1,"id":"changed"}',
        'legal/authority.json' => '{"version":2}',
        'code/engine.php' => '<?php // version 2',
    ] as $file => $changed) {
        $original = file_get_contents($testDir . $file);
        $mtime = filemtime($testDir . $file);
        file_put_contents($testDir . $file, $changed);
        touch($testDir . $file, $mtime);
        $next = PublicationPreparationCache::fingerprint($roots, $context);
        checkPreparation($next !== $fingerprint && $cache->read('entry', $next) === null,
            $file . ' invalidates by content, even with unchanged mtime');
        file_put_contents($testDir . $file, $original);
    }
    file_put_contents($testDir . 'sources/Test/new-include.md', 'New component');
    checkPreparation(PublicationPreparationCache::fingerprint($roots, $context) !== $fingerprint,
        'new dependencies invalidate preparation');
    unlink($testDir . 'sources/Test/new-include.md');
    checkPreparation(PublicationPreparationCache::fingerprint($roots, $context) === $fingerprint,
        'removed dependencies return to the original input snapshot');
    foreach ([
        ['profile' => ['name' => 'Other Acres'], 'ai' => true, 'entry' => 'Test/source.md'],
        ['profile' => ['name' => 'Acres'], 'ai' => false, 'entry' => 'Test/source.md'],
        ['profile' => ['name' => 'Acres'], 'ai' => true, 'entry' => 'Test/variant.md'],
    ] as $changedContext) {
        checkPreparation(PublicationPreparationCache::fingerprint($roots, $changedContext) !== $fingerprint,
            'profile, AI choice, and variant independently invalidate assembly');
    }
    file_put_contents($testDir . 'sources/Test/Test_YAML.yaml', "available_formats: [docx, pdf]\npreferred_format: docx\ntitle: Guide\n");
    foreach (['Customized_source.md', 'Customized_source.Rmd', 'source.docx', 'source.pdf', 'examples/source.pdf'] as $file) {
        file_put_contents($testDir . 'sources/Test/' . $file, 'Rendered output');
    }
    file_put_contents($testDir . 'sources/Test/temp_hoakit_' . str_repeat('a', 32) . '_source.md', 'Another profile');
    checkPreparation(PublicationPreparationCache::fingerprint($roots, $context) === $fingerprint,
        'format preferences, download availability, and rendered artifacts do not invalidate assembly');
    checkPreparation(PublicationPreparationCache::yamlFingerprint("title: Guide\nvalue: !r 1 + 2\n") !==
        PublicationPreparationCache::yamlFingerprint("title: Guide\nvalue: !r 3 + 4\n"), 'R YAML tags retain their values in fingerprints');

    $yaml = "---\ntitle: Guide\npreferred_format: pdf\noutput:\n  pdf_document: {}\n  word_document: {}\n---";
    $symbolBody = "☐ Test\n☑ Test\n☐(s1.5) Test\n☐(s1.5, c#00ffff) Test\n"
        . "☒ ▢ `☐(s1.5)`\n\n```\n☑(s1.5)\n```\n\n\u{F06F}\n";
    file_put_contents($testDir . 'source.md', "# Prepared guidance\n\n" . $symbolBody);
    file_put_contents($testDir . 'source.yaml', $yaml);
    $first = prepareRmdDocument('association', 'source.md', 'source.yaml', 'working.Rmd', $yaml);
    $master = file_get_contents($testDir . 'working.Rmd');
    checkPreparation($first['success'] && !$first['cacheHit'] && $preprocessCalls === 1, 'first publish performs Rmd preparation once');
    checkPreparation(str_contains($master, str_replace("\u{F06F}", '[ ]', $symbolBody)),
        'Rmd preparation preserves all supported symbols, options and code while normalizing the legacy checkbox');
    // Represent the converter's PDF-specific input mutation.
    file_put_contents($testDir . 'working.Rmd', 'PDF-only mutation');
    $wordYaml = str_replace('preferred_format: pdf', 'preferred_format: docx', $yaml);
    $second = prepareRmdDocument('association', 'source.md', 'source.yaml', 'working.Rmd', $wordYaml);
    checkPreparation($second['success'] && $second['cacheHit'] && $preprocessCalls === 1 &&
        file_get_contents($testDir . 'working.Rmd') === $master, 'PDF to Word reuses master and removes converter mutations');
    file_put_contents($testDir . 'working.Rmd', 'Word-only mutation');
    $third = prepareRmdDocument('association', 'source.md', 'source.yaml', 'working.Rmd', $yaml);
    checkPreparation($third['cacheHit'] && file_get_contents($testDir . 'working.Rmd') === $master,
        'Word to PDF also restores clean master');
    unlink($testDir . 'working.Rmd');
    checkPreparation(prepareRmdDocument('association', 'source.md', 'source.yaml', 'working.Rmd', $yaml)['cacheHit'],
        'artifact cleanup does not remove persistent preparation');
    $forced = prepareRmdDocument('association', 'source.md', 'source.yaml', 'working.Rmd', $yaml, true);
    checkPreparation($forced['success'] && !$forced['cacheHit'] && $preprocessCalls === 2, 'explicit rebuild reruns preparation');
    $changedYaml = str_replace('title: Guide', 'title: Updated', $yaml);
    checkPreparation(!prepareRmdDocument('association', 'source.md', 'source.yaml', 'working.Rmd', $changedYaml)['cacheHit'],
        'resolved metadata changes rebuild Rmd');
    file_put_contents($testDir . 'source.md', '# Edited guidance');
    checkPreparation(!prepareRmdDocument('association', 'source.md', 'source.yaml', 'working.Rmd', $changedYaml)['cacheHit'],
        'edited body rebuilds Rmd');
    checkPreparation(file_get_contents($testDir . 'source.yaml') === $yaml, 'author YAML stays untouched');

    $reservationStart = strpos($source, "if ((\$_POST['isolatedPublish'] ?? '') === 'true') {");
    $reservationEnd = strpos($source, '            $result = prepareRmdDocument(', $reservationStart);
    if ($reservationStart === false || $reservationEnd === false) throw new RuntimeException('Cannot find isolated preparation reservation.');
    $reservationCode = substr($source, $reservationStart, $reservationEnd - $reservationStart);
    $rel_pages_base_dir = $testDir;
    $markdownFileRelativePath = 'source.md';
    $outputRmdFileRelativePath = 'temp_hoakit_' . str_repeat('a', 32) . '_source.Rmd';
    $previousPost = $_POST;
    $_POST['isolatedPublish'] = 'true';
    try {
        $reservedOutput = null;
        eval($reservationCode);
        file_put_contents($reservedOutput, 'Existing content');
        try {
            eval($reservationCode);
            throw new LogicException('An existing preparation was replaced.');
        } catch (RuntimeException $error) {
            checkPreparation(str_contains($error->getMessage(), 'separate publication preparation')
                && file_get_contents($testDir . $outputRmdFileRelativePath) === 'Existing content',
                'isolated preparation reserves its file without overwriting an existing file');
        }
        unlink($testDir . $outputRmdFileRelativePath);
        $firstIsolated = 'temp_hoakit_' . str_repeat('b', 32) . '_source.Rmd';
        $secondIsolated = 'temp_hoakit_' . str_repeat('c', 32) . '_source.Rmd';
        $firstResult = prepareRmdDocument('association', 'source.md', 'source.yaml', $firstIsolated, $yaml);
        $secondResult = prepareRmdDocument('association', 'source.md', 'source.yaml', $secondIsolated, $changedYaml);
        checkPreparation($firstResult['success'] && $secondResult['success']
            && str_contains(file_get_contents($testDir . $firstIsolated), 'title: Guide')
            && str_contains(file_get_contents($testDir . $secondIsolated), 'title: Updated'),
            'isolated Rmd inputs retain their own profile metadata');
    } finally {
        $_POST = $previousPost;
    }

    mkdir($testDir . 'author-legal');
    $legalDependencies = [
        'author' => ['path' => $testDir . 'author-legal', 'kind' => 'inputs'],
        'system' => ['path' => $testDir . 'legal', 'kind' => 'inputs'],
    ];
    $legalCache = new PublicationPreparationCache($testDir . 'optimized-cache');
    $resolver = new LegalPackageResolver($testDir . 'author-legal', $testDir . 'legal');
    $newProcessor = static function () use ($testDir, $resolver, $legalDependencies) {
        return new class($testDir . 'legal/cache', $resolver,
            PublicationPreparationCache::fingerprint($legalDependencies, [])) extends LegalZoneProcessor {
            public int $calls = 0;
            public function processZones(string $content, string $jurisdictionKey): array
            {
                $this->calls++;
                return parent::processZones($content, $jurisdictionKey);
            }
        };
    };
    $legalInput = "---\ntitle: Guide\n---\n\n<!-- LEGAL:START meetings/overview -->\nOriginal guidance.\n<!-- LEGAL:END -->\n";
    $processor = $newProcessor();
    $firstLegal = $processor->prepareWithCache($legalInput, 'us/ca', $legalCache, 'guide', $legalDependencies);
    checkPreparation(!$firstLegal['cacheHit'] && $processor->calls === 1 &&
        !str_contains($firstLegal['content'], 'LEGAL:START'), 'initial legal optimization creates an optimized master');
    $secondLegal = $processor->prepareWithCache($legalInput, 'us/ca', $legalCache, 'guide', $legalDependencies);
    checkPreparation($secondLegal['cacheHit'] && $processor->calls === 1 &&
        $secondLegal['content'] === $firstLegal['content'], 'another format reuses the fully optimized master');
    $forcedLegal = $processor->prepareWithCache($legalInput, 'us/ca', $legalCache, 'guide', $legalDependencies, true);
    checkPreparation(!$forcedLegal['cacheHit'] && $processor->calls === 2,
        'explicit rebuild reruns legal preparation while retaining zone cache rules');
    $editedLegal = $processor->prepareWithCache(str_replace('Original', 'Changed', $legalInput),
        'us/ca', $legalCache, 'guide', $legalDependencies);
    checkPreparation(!$editedLegal['cacheHit'] && str_contains($editedLegal['content'], 'Changed guidance'),
        'changed prepared content invalidates the optimized master');
    $otherJurisdiction = $processor->prepareWithCache($legalInput, 'us/ny', $legalCache, 'guide', $legalDependencies);
    checkPreparation(!$otherJurisdiction['cacheHit'], 'jurisdiction changes invalidate the optimized master');
    file_put_contents($testDir . 'legal/authority.json', '{"version":3}');
    $changedProcessor = $newProcessor();
    $changedLegal = $changedProcessor->prepareWithCache($legalInput, 'us/ca', $legalCache, 'guide', $legalDependencies);
    checkPreparation(!$changedLegal['cacheHit'] && $changedLegal['report'][0]['source'] === 'ai_generated',
        'changed legal sources invalidate both the optimized master and individual zone results');
    $zonePath = $testDir . 'legal/cache/' . $changedLegal['report'][0]['cache_key'] . '.md';
    file_put_contents($zonePath, 'Updated cached guidance.');
    $updatedLegal = $changedProcessor->prepareWithCache($legalInput, 'us/ca', $legalCache, 'guide', $legalDependencies);
    checkPreparation(!$updatedLegal['cacheHit'] && str_contains($updatedLegal['content'], 'Updated cached guidance.'),
        'updated legal-zone results invalidate the optimized master');
    unlink($zonePath);
    $missingLegal = $changedProcessor->prepareWithCache($legalInput, 'us/ca', $legalCache, 'guide', $legalDependencies);
    checkPreparation(!$missingLegal['cacheHit'] && $missingLegal['report'][0]['source'] === 'ai_generated',
        'removed legal-zone results cannot be hidden by an optimized master');
    $zoneMeta = glob($testDir . 'legal/cache/*.meta.json');
    foreach ($zoneMeta as $metaPath) {
        $meta = json_decode(file_get_contents($metaPath), true, 512, JSON_THROW_ON_ERROR);
        $meta['created'] = '2000-01-01T00:00:00';
        file_put_contents($metaPath, json_encode($meta, JSON_THROW_ON_ERROR));
    }
    $expiredLegal = $changedProcessor->prepareWithCache($legalInput, 'us/ca', $legalCache, 'guide', $legalDependencies);
    checkPreparation(!$expiredLegal['cacheHit'] && $expiredLegal['report'][0]['source'] === 'ai_generated',
        'expired zone results cannot be hidden by an optimized master');

    $recordPath = glob($testDir . 'cache/*.json')[0];
    file_put_contents($recordPath, '{"fingerprint":"bad","content":"tampered","content_hash":"bad"}');
    try {
        $cache->read('entry', $fingerprint);
        throw new LogicException('Corrupt cache was accepted');
    } catch (RuntimeException $e) {
        checkPreparation(str_contains($e->getMessage(), 'integrity'), 'corrupt cache reports an explicit integrity error');
    }
    checkPreparation(!glob($testDir . 'cache/.preparation-*'), 'atomic cache writes leave no staging files');
} finally {
    $cacheDir = PublicationPreparationCache::directoryForStorageRoot($testDir);
    foreach (glob($cacheDir . '/*.json') as $file) unlink($file);
    if (is_dir($cacheDir)) rmdir($cacheDir);
    $paths = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($testDir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($paths as $path) {
        if ($path->isDir()) rmdir($path->getPathname());
        else unlink($path->getPathname());
    }
    rmdir($testDir);
}
