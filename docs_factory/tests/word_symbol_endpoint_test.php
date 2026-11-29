<?php

$root = dirname(__DIR__, 2);
$name = 'inline_symbol_validation_' . bin2hex(random_bytes(8));
$dir = $root . '/docs_factory/authorfiles/1/templates/' . $name;
$sessionDir = sys_get_temp_dir() . '/' . $name;
if (!mkdir($dir) || !mkdir($sessionDir)) throw new RuntimeException('Cannot create endpoint test directories.');
$input = $dir . '/Fixture.Rmd';
$output = $dir . '/Fixture.docx';
$run = static function () use ($root, $name, $sessionDir): array {
    $bootstrap = 'session_save_path(' . var_export($sessionDir, true) . ');'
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
    file_put_contents($input, "---\ntitle: Symbol fixture\ntoc: false\ncover: false\n---\n\n[Vote ☑(1.3)](https://example.com) {style size=14pt}\n");
    $result = $run();
    if (!$result['success']) throw new RuntimeException('Endpoint failed: ' . $result['message']);
    $zip = new ZipArchive();
    if ($zip->open($output) !== true) throw new RuntimeException('Endpoint did not produce a DOCX.');
    $doc = $zip->getFromName('word/document.xml');
    $font = $zip->getFromName('word/fontTable.xml');
    $zip->close();
    if (!str_contains($doc, 'HOA Inline Symbols') || str_contains($doc, 'HOASym_')
        || !str_contains($font, 'w:subsetted="1"')) {
        throw new RuntimeException('Endpoint did not finalize Word symbol formatting.');
    }
    echo "PASS actual publishing endpoint produces a finalized Word symbol\n";
    $before = hash_file('sha256', $output);
    file_put_contents($input, "---\ntitle: Symbol fixture\ntoc: false\ncover: false\n---\n\nInvalid ☐(s0)\n");
    $result = $run();
    if ($result['success'] || !str_contains($result['message'], 'inline symbol')
        || hash_file('sha256', $output) !== $before) {
        throw new RuntimeException('Endpoint did not report invalid options while preserving the previous output: ' . json_encode($result));
    }
    echo "PASS actual publishing endpoint rejects invalid options instead of serving stale output\n";
} finally {
    foreach ([$input, $output, $sessionDir . '/sess_fixture'] as $file) {
        if (file_exists($file) && !unlink($file)) error_log("Cannot remove test file $file");
    }
    if (!rmdir($dir)) error_log("Cannot remove test directory $dir");
    if (!rmdir($sessionDir)) error_log("Cannot remove test directory $sessionDir");
}
