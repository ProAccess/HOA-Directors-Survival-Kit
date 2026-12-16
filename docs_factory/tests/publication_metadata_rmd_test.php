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

    $taggedYaml = "---\ncustomize: false\ntitle: Fixture\nheader-includes: !expr example()\n---\n";
    $result = prepareRmdDocument('test', 'source.md', 'source.yaml', 'output.Rmd', $taggedYaml);
    checkMetadata($result['success'] && str_contains(file_get_contents($testDir . 'output.Rmd'), '!expr example()'),
        'delivery settings parsing preserves R Markdown custom tags');

    $literalYaml = "---\ncustomize: false\ntitle: '{assn_name} Handbook'\noutput:\n  html_document: default\n---\n";
    $literalMarkdown = "# Codes\n\n{assn_name}\n\n{requireOnce(\"folder/file_name.md\")}\n\n{3 + 2}\n";
    file_put_contents($testDir . 'source.yaml', $literalYaml);
    file_put_contents($testDir . 'source.md', $literalMarkdown);
    $result = prepareRmdDocument('test', 'source.md', 'source.yaml', 'output.Rmd');
    $rmd = file_get_contents($testDir . 'output.Rmd');
    checkMetadata($result['success'] && $legacyCalls === 1, 'preview preparation skips metadata evaluation when Customize is off');
    checkMetadata(str_contains($rmd, "'{assn_name} Handbook'") && str_contains($rmd, $literalMarkdown),
        'literal metadata, variables, include markers, and arithmetic survive preparation');
    checkMetadata(prepareRmdDocument('test', 'source.md', 'source.yaml', 'output.Rmd')['cacheHit'],
        'literal preparation can be reused without evaluating expressions');
    $renderCode = 'f <- commandArgs(TRUE)[1]; for (format in c("html_document", "word_document", "pdf_document")) rmarkdown::render(f, output_format=format, quiet=TRUE)';
    $process = proc_open(['Rscript', '-e', $renderCode, $testDir . 'output.Rmd'],
        [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
    if (!is_resource($process)) throw new RuntimeException('Cannot start RMarkdown.');
    fclose($pipes[0]);
    $renderOutput = stream_get_contents($pipes[1]);
    $renderErrors = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    checkMetadata(proc_close($process) === 0, 'RMarkdown renders literal codes to HTML, Word, and PDF: ' . $renderOutput . $renderErrors);
    $extract = static function (array $command): string {
        $process = proc_open($command, [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
        if (!is_resource($process)) throw new RuntimeException('Cannot extract rendered text.');
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        if (proc_close($process) !== 0) throw new RuntimeException($errors);
        return $output;
    };
    $rendered = [
        'HTML' => file_get_contents($testDir . 'output.html'),
        'Word' => $extract(['unzip', '-p', $testDir . 'output.docx', 'word/document.xml']),
        'PDF' => $extract(['pdftotext', '-layout', $testDir . 'output.pdf', '-'])
    ];
    foreach ($rendered as $format => $output) {
        $plain = html_entity_decode(strip_tags($output), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        checkMetadata(str_contains($plain, '{assn_name}') && str_contains($plain, 'requireOnce')
            && str_contains($plain, 'folder/file_name.md') && str_contains($plain, '{3 + 2}'),
            $format . ' shows literal variable, include marker, and arithmetic');
    }
    $invalidCustomize = str_replace('customize: false', "customize: 'no'", $literalYaml);
    $result = prepareRmdDocument('test', 'source.md', 'source.yaml', 'invalid.Rmd', $invalidCustomize);
    checkMetadata(!$result['success'] && str_contains($result['message'], 'Customize'), 'invalid Customize metadata fails explicitly');
    $result = prepareRmdDocument('test', 'source.md', 'source.yaml', 'invalid.Rmd', []);
    checkMetadata(!$result['success'] && !file_exists($testDir . 'invalid.Rmd'), 'invalid runtime metadata fails before output is written');
} finally {
    foreach (['source.yaml', 'source.md', 'output.Rmd', 'output.html', 'output.docx', 'output.pdf'] as $name) {
        if (is_file($testDir . $name)) unlink($testDir . $name);
    }
    $cacheDir = \HOAKit\PublicationPreparationCache::directoryForStorageRoot($testDir);
    foreach (glob($cacheDir . '/*.json') as $name) {
        unlink($name);
    }
    rmdir($cacheDir);
    rmdir($testDir);
}
