<?php
require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

// Exercise the production Rmd assembler without the authenticated HTTP dispatcher.
$source = file_get_contents(dirname(__DIR__) . '/utilities/file_functions.php');
$loadSection = static function (string $start, string $end) use ($source): void {
    $from = strpos($source, $start);
    $to = strpos($source, $end, $from);
    if ($from === false || $to === false) {
        throw new RuntimeException('Could not locate production function: ' . $start);
    }
    eval(substr($source, $from, $to - $from));
};
$loadSection('function normalizeRmdTextForLatex(', 'function getPublicationPreparationSnapshot(');
$loadSection('function prepareRmdDocument(', "/**\n * Converts an Rmd");
$loadSection('function strip_yaml_front_matter(', '/* function convert_format_indicators');

$testDir = sys_get_temp_dir() . '/publication-metadata-' . bin2hex(random_bytes(8)) . '/';
mkdir($testDir);
$legacyCalls = 0;
function getFileOperationBasePath($assn_ID)
{
    global $testDir;
    return $testDir;
}
function validatePath($path)
{
    return $path;
}
function preprocess_images_for_pandoc_php($content)
{
    return $content;
}
function processYamlTemplateExpressions($yamlContent, $assn_ID)
{
    global $legacyCalls;
    $legacyCalls++;
    return str_replace('{assn_name}', 'Legacy Association', $yamlContent);
}
function checkMetadata(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
    echo 'PASS ' . $message . "\n";
}

$authorYaml = "---\ntitle: '{assn_name} Directors Handbook'\n"
    . "subtitle: Guide for {assn_name}\noutput:\n  word_document:\n    toc: true\n---\n";
$markdown = "---\ntitle: Old front matter\n---\n\n# Customized body\n\nRedWood Acres\n";
file_put_contents($testDir . 'source.yaml', $authorYaml);
file_put_contents($testDir . 'source.md', $markdown);
try {
    foreach (['RedWood Acres', 'Cypress Point Lakes'] as $association) {
        $resolvedYaml = str_replace('{assn_name}', $association, $authorYaml);
        $result = prepareRmdDocument('test', 'source.md', 'source.yaml', 'output.Rmd', $resolvedYaml);
        checkMetadata($result['success'], 'Rmd prepared for ' . $association);
        $rmd = file_get_contents($testDir . 'output.Rmd');
        checkMetadata(str_contains($rmd, "title: '$association Directors Handbook'"), 'resolved title reaches Rmd');
        checkMetadata(str_contains($rmd, "subtitle: Guide for $association"), 'resolved subtitle reaches Rmd');
        checkMetadata(!str_contains($rmd, '{assn_name}'), 'no unresolved association token in Rmd');
        checkMetadata(!str_contains($rmd, 'Old front matter'), 'old Markdown metadata is removed');
        checkMetadata(str_contains($rmd, '# Customized body'), 'body is preserved');
        checkMetadata(file_get_contents($testDir . 'source.yaml') === $authorYaml, 'author YAML remains byte-for-byte unchanged');
        checkMetadata(file_get_contents($testDir . 'source.md') === $markdown, 'source Markdown remains unchanged');
    }
    checkMetadata($legacyCalls === 0, 'resolved metadata is not evaluated a second time');
    foreach (["'no'" => false, '"YES"' => true, 'false' => false, 'true' => true] as $setting => $enabled) {
        $resolvedYaml = "---\ntitle: Fixture\ntitlepage: $setting # legacy setting\n"
            . "titlepage-background: /missing/title-page.pdf\noutput:\n  word_document:\n    toc: true\n---\n";
        $result = prepareRmdDocument('test', 'source.md', 'source.yaml', 'output.Rmd', $resolvedYaml);
        $rmd = file_get_contents($testDir . 'output.Rmd');
        checkMetadata($result['success'] && str_contains($rmd, 'titlepage: ' . ($enabled ? 'true' : 'false') . ' # legacy setting'),
            'title-page setting is a boolean in prepared Rmd: ' . $setting);
        $process = proc_open(['pandoc', '-f', 'markdown', '-t', 'latex', '-s',
            '--template=' . dirname(__DIR__) . '/gendocs/templates/eisvogel.latex', $testDir . 'output.Rmd'],
            [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
        if (!is_resource($process)) throw new RuntimeException('Cannot start Pandoc.');
        fclose($pipes[0]);
        $latex = stream_get_contents($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        checkMetadata(proc_close($process) === 0 && str_contains($latex, '/missing/title-page.pdf') === $enabled,
            'PDF template honors the prepared title-page setting: ' . $setting . ' ' . $errors);
    }
    checkMetadata(file_get_contents($testDir . 'source.yaml') === $authorYaml, 'title-page normalization preserves source YAML');
    $result = prepareRmdDocument('test', 'source.md', 'source.yaml', 'output.Rmd');
    checkMetadata($result['success'] && $legacyCalls === 1, 'legacy callers retain their evaluation path');
    $result = prepareRmdDocument('test', 'source.md', 'source.yaml', 'invalid.Rmd', []);
    checkMetadata(!$result['success'] && !file_exists($testDir . 'invalid.Rmd'), 'invalid runtime metadata fails before output is written');
} finally {
    foreach (['source.yaml', 'source.md', 'output.Rmd'] as $name) {
        unlink($testDir . $name);
    }
    $cacheDir = \HOAKit\PublicationPreparationCache::directoryForStorageRoot($testDir);
    foreach (glob($cacheDir . '/*.json') as $name) {
        unlink($name);
    }
    rmdir($cacheDir);
    rmdir($testDir);
}
