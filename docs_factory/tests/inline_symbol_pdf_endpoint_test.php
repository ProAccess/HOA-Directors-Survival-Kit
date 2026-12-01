<?php

$root = dirname(__DIR__, 2);
$name = 'inline_symbol_pdf_validation_' . bin2hex(random_bytes(8));
$dir = $root . '/docs_factory/authorfiles/1/templates/' . $name;
$sessionDir = sys_get_temp_dir() . '/' . $name;
if (!mkdir($dir) || !mkdir($sessionDir)) throw new RuntimeException('Cannot create endpoint test directories.');
$input = $dir . '/Fixture.Rmd';
$output = $dir . '/Fixture.pdf';
$run = static function () use ($root, $name, $sessionDir): array {
    $bootstrap = 'session_save_path(' . var_export($sessionDir, true) . ');'
        . 'session_id("fixture"); session_start();'
        . '$_SESSION=["login"=>true,"uid"=>1,"author_id"=>"1","is_author"=>true,"is_author_mode"=>true]; session_write_close();'
        . '$_SERVER["REQUEST_METHOD"]="POST"; $_SERVER["HTTP_HOST"]="proaccess:8890";'
        . '$_POST=' . var_export(['assn_ID' => '1', 'markdownFile' => "$name/Fixture.Rmd", 'format' => 'pdf',
            'isAuthorMode' => 'true', 'legal_optimization' => 'false'], true) . ';'
        . 'chdir(' . var_export($root . '/docs_factory/utilities', true) . '); include "convert_md.php";';
    $errorsFile = tmpfile();
    if ($errorsFile === false) throw new RuntimeException('Cannot create endpoint error log.');
    $process = proc_open([PHP_BINARY, '-r', $bootstrap], [['pipe', 'r'], ['pipe', 'w'], $errorsFile], $pipes, $root);
    if (!is_resource($process)) throw new RuntimeException('Cannot start converter.');
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]); fclose($pipes[1]);
    $status = proc_close($process);
    rewind($errorsFile); $errors = stream_get_contents($errorsFile); fclose($errorsFile);
    $result = json_decode($stdout, true);
    if ($status !== 0 || !is_array($result)) throw new RuntimeException("Invalid endpoint response: $stdout\n$errors");
    $result['_test_server_errors'] = $errors;
    return $result;
};
$assertOutput = static function (string $expected) use ($output): void {
    $process = proc_open([getenv('PDFTOTEXT_BIN') ?: 'pdftotext', '-layout', $output, '-'],
        [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
    if (!is_resource($process)) throw new RuntimeException('Cannot start PDF extraction.');
    fclose($pipes[0]);
    $text = stream_get_contents($pipes[1]); fclose($pipes[1]);
    $errors = stream_get_contents($pipes[2]); fclose($pipes[2]);
    if (proc_close($process) !== 0) throw new RuntimeException("PDF extraction failed: $errors");
    if (!str_contains($text, $expected) || str_contains($text, "\u{FEFF}")) {
        throw new RuntimeException("PDF content did not contain '$expected' cleanly: $text");
    }
};
try {
    $symbolFilter = json_encode('--lua-filter=' . $root . '/docs_factory/gendocs/lua_filters/inline-symbol.lua', JSON_UNESCAPED_SLASHES);
    $yaml = "---\ntitle: Symbol fixture\nbook: true\ntoc: false\ncover: false\n"
        . "output:\n  pdf_document:\n    pandoc_args:\n      - $symbolFilter\n";
    $body = "\n## Sizes ☐(0.6x) ☐(1x) ☐(2x)\n\nBody ☐ ☑ ☒ ▢ and [linked ☑](https://example.com).\n\n"
        . "| Choice | Mark |\n|---|---|\n| Empty | ☐ |\n\nLiteral `☐(1.3)`.\n";
    if (file_put_contents($input, $yaml . "---\n" . $body) === false) throw new RuntimeException('Cannot write fixture.');
    $result = $run();
    if (empty($result['success'])) throw new RuntimeException('Normal PDF endpoint failed: ' . json_encode($result));
    $assertOutput('Body ☐ ☑ ☒ ▢ and linked ☑.');
    $assertOutput('☐(1.3)');
    echo "PASS actual PDF endpoint renders symbols using pdfLaTeX\n";

    $styledBody = "\n{style pstyle=sandwich}A styled [link ☑](https://example.com) and a note.^[The note survives.]\n";
    if (file_put_contents($input, $yaml . "---\n" . $styledBody) === false) throw new RuntimeException('Cannot write styled fixture.');
    $result = $run();
    if (empty($result['success'])) throw new RuntimeException('Styled PDF endpoint failed: ' . json_encode($result));
    $assertOutput('A styled link ☑ and a note.');
    $assertOutput('The note survives.');
    $before = hash_file('sha256', $output);
    $overflow = "\n{style pstyle=sandwich}A note.^[A note.] " . str_repeat('X', 500) . "\n";
    if (file_put_contents($input, $yaml . "---\n" . $overflow) === false) throw new RuntimeException('Cannot write overflow fixture.');
    $result = $run();
    if (!empty($result['success']) || !str_contains($result['message'] ?? '', 'wider than')
        || hash_file('sha256', $output) !== $before) {
        throw new RuntimeException('Styled PDF overflow did not preserve the previous output: ' . json_encode($result));
    }
    echo "PASS styled PDF endpoint preserves footnotes and rejects overflow without replacing the previous output\n";

    $before = hash_file('sha256', $output);
    if (file_put_contents($input, $yaml . "---\n\nInvalid ☐(s0)\n") === false) throw new RuntimeException('Cannot write invalid fixture.');
    $result = $run();
    if (!empty($result['success']) || !str_contains($result['message'] ?? '', 'inline symbol')
        || hash_file('sha256', $output) !== $before) {
        throw new RuntimeException('Invalid PDF options did not fail while retaining previous output: ' . json_encode($result));
    }
    echo "PASS invalid PDF options are reported instead of serving stale output\n";

    $forcedFailure = "header-includes:\n  - '\\ifPDFTeX\\errmessage{Forced pdfLaTeX failure for recovery test}\\fi'\n";
    if (file_put_contents($input, $yaml . $forcedFailure . "---\n" . $body) === false) throw new RuntimeException('Cannot write recovery fixture.');
    $result = $run();
    if (empty($result['success']) || !str_contains(implode("\n", $result['debug_output'] ?? []), '--pdf-engine xelatex')
        || hash_file('sha256', $output) === $before) {
        throw new RuntimeException('PDF endpoint did not perform XeLaTeX recovery: ' . json_encode($result));
    }
    $assertOutput('Body ☐ ☑ ☒ ▢ and linked ☑.');
    echo "PASS actual PDF endpoint recovers with XeLaTeX despite an existing output\n";

    $before = hash_file('sha256', $output);
    $bothFail = "header-includes:\n  - '\\errmessage{Forced failure in both PDF engines}'\n";
    if (file_put_contents($input, $yaml . $bothFail . "---\n" . $body) === false) throw new RuntimeException('Cannot write failure fixture.');
    $result = $run();
    if (!empty($result['success']) || hash_file('sha256', $output) !== $before
        || !str_contains(implode("\n", $result['debug_output'] ?? []), 'RECOVERY ERROR:')) {
        throw new RuntimeException('Failed PDF recovery did not report failure or preserve the previous output: ' . json_encode($result));
    }
    echo "PASS failed recovery reports an error without serving an old PDF\n";
} finally {
    foreach ([$input, $output, $dir . '/palette_Fixture.Rmd', $dir . '/palette_Fixture.pdf',
        $dir . '/palette_Fixture.tex', $dir . '/palette_Fixture.log',
        $sessionDir . '/sess_fixture'] as $file) {
        if (file_exists($file) && !unlink($file)) error_log("Cannot remove test file $file.");
    }
    if (!rmdir($dir)) error_log("Cannot remove test directory $dir.");
    if (!rmdir($sessionDir)) error_log("Cannot remove test directory $sessionDir.");
}
