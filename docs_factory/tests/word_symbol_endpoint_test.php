<?php

$root = dirname(__DIR__, 2);
$name = 'inline_symbol_validation_' . bin2hex(random_bytes(8));
$dir = $root . '/docs_factory/authorfiles/1/templates/' . $name;
$sessionDir = sys_get_temp_dir() . '/' . $name;
if (!mkdir($dir) || !mkdir($sessionDir)) throw new RuntimeException('Cannot create endpoint test directories.');
$input = $dir . '/Fixture.Rmd';
$output = $dir . '/Fixture.docx';
require_once $root . '/vendor/autoload.php';
$assembler = file_get_contents($root . '/docs_factory/utilities/file_functions.php');
foreach ([
    ['function normalizeRmdTextForLatex(', 'function getPublicationPreparationSnapshot('],
    ['function prepareRmdDocument(', "/**\n * Converts an Rmd"],
    ['function strip_yaml_front_matter(', '/* function convert_format_indicators'],
] as [$start, $end]) {
    $from = strpos($assembler, $start);
    $to = $from === false ? false : strpos($assembler, $end, $from);
    if ($from === false || $to === false) throw new RuntimeException('Cannot locate production Rmd preparation.');
    eval(substr($assembler, $from, $to - $from));
}
function getFileOperationBasePath($assn_ID) { global $dir; return $dir . '/'; }
function validatePath($path) { return $path; }
function preprocess_images_for_pandoc_php($content) { return $content; }
function processYamlTemplateExpressions($content, $assn_ID) { return $content; }
$run = static function (bool $withoutStyleAutoload = false) use ($root, $name, $sessionDir): array {
    $bootstrap = $withoutStyleAutoload
        ? '$loader = require ' . var_export($root . '/vendor/autoload.php', true) . ';'
            . '$loader->unregister(); spl_autoload_register(static function($class) use ($loader) {'
            . 'if ($class !== ' . var_export(\HOAKit\MakeupStyles\sandwich\WordSandwichPostProcessor::class, true)
            . ') $loader->loadClass($class); });'
        : '';
    $bootstrap .= 'session_save_path(' . var_export($sessionDir, true) . ');'
        . 'session_id("fixture"); session_start();'
        . '$_SESSION=["login"=>true,"uid"=>1,"author_id"=>"1","is_author"=>true,"is_author_mode"=>true]; session_write_close();'
        . '$_SERVER["REQUEST_METHOD"]="POST"; $_SERVER["HTTP_HOST"]="proaccess:8890";'
        . '$_POST=' . var_export(['assn_ID' => '1', 'markdownFile' => "$name/Fixture.Rmd", 'format' => 'docx',
            'isAuthorMode' => 'true', 'legal_optimization' => 'false'], true) . ';'
        . 'chdir(' . var_export($root . '/docs_factory/utilities', true) . '); include "convert_md.php";';
    $errorsFile = tmpfile();
    $process = proc_open([PHP_BINARY, '-r', $bootstrap],
        [['pipe', 'r'], ['pipe', 'w'], $errorsFile], $pipes, $root);
    if (!is_resource($process)) throw new RuntimeException('Cannot start converter.');
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]); fclose($pipes[1]);
    $status = proc_close($process);
    rewind($errorsFile); $errors = stream_get_contents($errorsFile); fclose($errorsFile);
    $result = json_decode($output, true);
    if ($status !== 0 || !is_array($result)) throw new RuntimeException("Invalid endpoint response: $output\n$errors");
    return $result;
};
try {
    $symbolFilter = json_encode('--lua-filter=' . $root . '/docs_factory/gendocs/lua_filters/inline-symbol.lua', JSON_UNESCAPED_SLASHES);
    $yaml = "---\ntitle: Symbol fixture\ntoc: false\ncover: false\n"
        . "output:\n  word_document:\n    pandoc_args:\n      - $symbolFilter\n---\n";
    $body = "☐ Test\n☑ Test\n☐(s1.5) Test\n☐(s1.5, c#00ffff) Test\n"
        . "\n☒ ▢ [Vote ☑(1.3)](https://example.com) `☐(s1.5)`\n"
        . "\n| Mark | Choice |\n|---|---|\n| ☐ | Default table size |\n";
    file_put_contents($dir . '/Fixture.md', $body);
    file_put_contents($dir . '/Fixture.yaml', $yaml);
    $prepared = prepareRmdDocument('1', 'Fixture.md', 'Fixture.yaml', 'Fixture.Rmd', $yaml);
    if (empty($prepared['success']) || !str_contains(file_get_contents($input), $body)) {
        throw new RuntimeException('Rmd preparation did not preserve the source symbols and options: ' . json_encode($prepared));
    }
    $cached = prepareRmdDocument('1', 'Fixture.md', 'Fixture.yaml', 'Fixture.Rmd', $yaml);
    if (empty($cached['success']) || empty($cached['cacheHit']) || !str_contains(file_get_contents($input), $body)) {
        throw new RuntimeException('Cached Rmd did not preserve the source symbols and options.');
    }
    $result = $run();
    if (!$result['success']) throw new RuntimeException('Endpoint failed: ' . $result['message']);
    $zip = new ZipArchive();
    if ($zip->open($output) !== true) throw new RuntimeException('Endpoint did not produce a DOCX.');
    $doc = $zip->getFromName('word/document.xml');
    $font = $zip->getFromName('word/fontTable.xml');
    $zip->close();
    $xml = new DOMDocument();
    if (!$xml->loadXML($doc)) throw new RuntimeException('Cannot parse Word document XML.');
    $xpath = new DOMXPath($xml);
    $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
    $runs = $xpath->query('//w:r[w:rPr/w:rFonts[@w:ascii="HOA Inline Symbols"]]');
    $glyphs = '';
    $colored = false;
    $sizes = [];
    foreach ($runs as $runNode) {
        $glyphs .= $xpath->evaluate('string(w:t)', $runNode);
        $sizes[] = (int)$xpath->evaluate('string(w:rPr/w:sz/@w:val)', $runNode);
        if ($xpath->evaluate('string(w:rPr/w:color/@w:val)', $runNode) === '00FFFF'
            && $xpath->evaluate('string(w:t)', $runNode) === '☐') $colored = true;
    }
    if ($glyphs !== '☐☑☐☐☒▢☑☐' || !$colored || str_contains($doc, 'HOASym_')
        || $sizes[0] <= 0 || abs($sizes[2] / $sizes[0] - 1.5 / 1.15) > 0.06
        || $sizes[2] !== $sizes[3]
        || !str_contains($doc, '☐(s1.5)') || !str_contains($font, 'w:subsetted="1"')) {
        throw new RuntimeException('Endpoint did not finalize Word symbol formatting.');
    }
    $tableSize = $xpath->evaluate('string(//w:tbl//w:r[w:t="☐"]/w:rPr/w:sz/@w:val)');
    if ((int)$tableSize !== $sizes[0]) {
        throw new RuntimeException('Table symbol did not inherit the surrounding default text size.');
    }
    echo "PASS source preparation, cache reuse, and Word publishing preserve and format symbols\n";
    echo "PASS table symbol without an explicit font size uses normal Word style inheritance\n";
    file_put_contents($dir . '/Fixture.md',
        "{style pstyle=sandwich size=12pt}First **bold** paragraph.\n\n"
        . "{style pstyle=sandwich}A [linked ☑](https://example.com) paragraph with a note.^[The note survives.]\n");
    $styled = prepareRmdDocument('1', 'Fixture.md', 'Fixture.yaml', 'Fixture.Rmd', $yaml);
    if (empty($styled['success'])) throw new RuntimeException('Cannot prepare styled Word fixture.');
    $result = $run();
    if (empty($result['success'])) throw new RuntimeException('Styled Word endpoint failed: ' . json_encode($result));
    if ($zip->open($output) !== true) throw new RuntimeException('Cannot open styled Word output.');
    $doc = $zip->getFromName('word/document.xml');
    $notes = $zip->getFromName('word/footnotes.xml');
    $zip->close();
    $xml = new DOMDocument();
    if (!$xml->loadXML($doc, LIBXML_NONET)) throw new RuntimeException('Cannot parse styled Word output.');
    $xpath = new DOMXPath($xml);
    $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
    if ($xpath->query('//w:tbl[w:tblPr/w:tblCaption[@w:val="HOA sandwich paragraph"]]')->length !== 2
        || $xpath->query('//w:tbl//w:hyperlink/w:r[w:t="☑"]')->length !== 1
        || !str_contains($notes, 'The note survives.')) {
        throw new RuntimeException('Styled Word publishing lost the paragraph layout, link, or note.');
    }
    echo "PASS actual Word endpoint publishes styled paragraphs with symbols, links, and footnotes\n";
    file_put_contents($dir . '/Fixture.md',
        "## Opening\n\n{style pstyle=dropcap2 size=12pt dropcap.color=#336699}A paragraph with **bold** text, "
        . "a [linked ☑](https://example.com), and a note.^[The note survives.]\n\n"
        . "{style pstyle=dropcap3 dropcap.font=serif}**B**oard decisions deserve careful review.\n");
    $dropcap = prepareRmdDocument('1', 'Fixture.md', 'Fixture.yaml', 'Fixture.Rmd', $yaml);
    if (empty($dropcap['success'])) throw new RuntimeException('Cannot prepare Word drop-cap fixture.');
    $result = $run();
    if (empty($result['success'])) throw new RuntimeException('Word drop-cap endpoint failed: ' . json_encode($result));
    if ($zip->open($output) !== true) throw new RuntimeException('Cannot open Word drop-cap output.');
    $doc = $zip->getFromName('word/document.xml');
    $notes = $zip->getFromName('word/footnotes.xml');
    $font = $zip->getFromName('word/fontTable.xml');
    $xml = new DOMDocument();
    if (!$xml->loadXML($doc, LIBXML_NONET)) throw new RuntimeException('Cannot parse Word drop-cap output.');
    $xpath = new DOMXPath($xml);
    $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
    if ($xpath->query('//w:p[w:pPr/w:framePr[@w:dropCap="drop"]]')->length !== 2
        || $xpath->query('//w:p[w:pPr/w:framePr[@w:lines="2"]]//w:r[w:t="A"]/w:rPr/w:color[@w:val="336699"]')->length !== 1
        || $xpath->query('//w:p[w:pPr/w:framePr[@w:lines="3"]]//w:r[w:t="B"]/w:rPr/w:rFonts[@w:ascii="Tinos"]')->length !== 1
        || $xpath->query('//w:hyperlink/w:r[w:t="☑"]')->length !== 1
        || !str_contains($notes, 'The note survives.')
        || !str_contains($font, 'Noto Sans') || !str_contains($font, 'Tinos')
        || str_contains($doc, 'HOADrop_')) {
        throw new RuntimeException('Word publishing lost drop caps, embedded fonts, or rich content.');
    }
    if (!$zip->close()) throw new RuntimeException('Cannot close Word drop-cap output.');
    echo "PASS actual Word endpoint publishes editable drop caps with symbols, links, notes, and fonts\n";
    $result = $run(true);
    if (!empty($result['success']) || !str_contains($result['message'] ?? '', 'Regenerate the Composer autoloader')) {
        throw new RuntimeException('Missing style autoloading was not reported: ' . json_encode($result));
    }
    echo "PASS missing style autoloading reports a clear Word publishing error\n";
    $before = hash_file('sha256', $output);
    file_put_contents($dir . '/Fixture.md', "Invalid ☐(s0)\n");
    $invalid = prepareRmdDocument('1', 'Fixture.md', 'Fixture.yaml', 'Fixture.Rmd', $yaml);
    if (empty($invalid['success']) || !str_contains(file_get_contents($input), '☐(s0)')) {
        throw new RuntimeException('Rmd preparation did not preserve invalid options for validation.');
    }
    $result = $run();
    if ($result['success'] || !str_contains($result['message'], 'inline symbol')
        || hash_file('sha256', $output) !== $before) {
        throw new RuntimeException('Endpoint did not report invalid options while preserving the previous output: ' . json_encode($result));
    }
    echo "PASS actual publishing endpoint rejects invalid options instead of serving stale output\n";
} finally {
    foreach ([$input, $output, $dir . '/Fixture.md', $dir . '/Fixture.yaml', $sessionDir . '/sess_fixture'] as $file) {
        if (file_exists($file) && !unlink($file)) error_log("Cannot remove test file $file");
    }
    $cacheDir = \HOAKit\PublicationPreparationCache::directoryForStorageRoot($dir . '/');
    foreach (glob($cacheDir . '/*.json') ?: [] as $file) {
        if (!unlink($file)) error_log("Cannot remove test cache file $file");
    }
    if (is_dir($cacheDir) && !rmdir($cacheDir)) error_log("Cannot remove test cache directory $cacheDir");
    if (!rmdir($dir)) error_log("Cannot remove test directory $dir");
    if (!rmdir($sessionDir)) error_log("Cannot remove test directory $sessionDir");
}
