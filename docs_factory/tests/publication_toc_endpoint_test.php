<?php

$root = dirname(__DIR__, 2);
$name = 'toc_validation_' . bin2hex(random_bytes(8));
$dir = $root . '/docs_factory/authorfiles/1/templates/' . $name;
$sessions = sys_get_temp_dir() . '/' . $name;
if (!mkdir($dir) || !mkdir($sessions)) throw new RuntimeException('Cannot create TOC test directories.');
$input = $dir . '/Fixture.Rmd';
$run = static function (string $format, bool $proof = false) use ($root, $name, $sessions): array {
    // The production converter's legacy name-based process cleanup is unsafe in a shared test environment.
    $bootstrap = 'session_save_path(' . var_export($sessions, true) . ');'
        . 'session_id("fixture"); session_start();'
        . '$_SESSION=["login"=>true,"uid"=>1,"author_id"=>"1","is_author"=>true,"is_author_mode"=>true]; session_write_close();'
        . '$_SERVER["REQUEST_METHOD"]="POST"; $_SERVER["HTTP_HOST"]="proaccess:8890";'
        . '$_POST=' . var_export(['assn_ID' => '1', 'markdownFile' => "$name/Fixture.Rmd", 'format' => $format,
            'isAuthorMode' => 'true', 'legal_optimization' => 'false', 'isProof' => $proof ? 'true' : 'false'], true) . ';'
        . '$source=file_get_contents("convert_md.php");'
        . 'if (substr_count($source, \'shell_exec($cleanupCmd);\') !== 1) throw new RuntimeException("Unexpected cleanup code");'
        . '$source=str_replace(\'shell_exec($cleanupCmd);\', "", $source);'
        . 'eval("?>" . $source);';
    $errors = tmpfile();
    $process = proc_open([PHP_BINARY, '-r', $bootstrap], [['pipe', 'r'], ['pipe', 'w'], $errors], $pipes, $root . '/docs_factory/utilities');
    if (!is_resource($process)) throw new RuntimeException('Cannot start converter.');
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    $status = proc_close($process);
    rewind($errors);
    $stderr = stream_get_contents($errors);
    fclose($errors);
    $result = json_decode($stdout, true);
    if ($status !== 0 || !is_array($result) || empty($result['success'])) {
        throw new RuntimeException("$format endpoint failed: $stdout\n$stderr");
    }
    return $result;
};
$remove = static function (string $path) use (&$remove): void {
    if (is_dir($path) && !is_link($path)) {
        foreach (new FilesystemIterator($path) as $entry) $remove($entry->getPathname());
        if (!rmdir($path)) throw new RuntimeException("Cannot remove $path");
    } elseif (file_exists($path) && !unlink($path)) {
        throw new RuntimeException("Cannot remove $path");
    }
};
$wordXPath = static function (string $document): DOMXPath {
    $dom = new DOMDocument();
    if (!$dom->loadXML($document, LIBXML_NONET)) throw new RuntimeException('Invalid Word document XML.');
    $xpath = new DOMXPath($dom);
    $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
    return $xpath;
};
$makeInput = static function (bool $enabled, bool $recovery = false) use ($input): void {
    $toc = $enabled ? 'true' : 'false';
    $opposite = $enabled ? 'false' : 'true';
    $header = $recovery ? "header-includes:\n  - '\\ifPDFTeX\\errmessage{Forced pdfLaTeX failure}\\fi'\n" : '';
    $yaml = "---\ntitle: Fixture title\ndate: Fixture date\nbook: true\ncover_enabled: false\ntitlepage: false\ntoc: $opposite\n"
        . "toc_float: true\ntoc-own-page: false\noutput:\n"
        . "  html_document:\n    toc: $toc\n    toc_float: true\n    template: ../../../../gendocs/templates/default.html5\n"
        . "  pdf_document:\n    toc: $toc\n  word_document:\n    toc: $toc\n"
        . $header . "---\n\n# First heading\n\nBody text.\n\n## Second heading\n\nMore body.\n";
    if (file_put_contents($input, $yaml) === false) throw new RuntimeException('Cannot write TOC fixture.');
};
try {
    foreach ([false, true] as $enabled) {
        $makeInput($enabled);
        $run('html');
        $html = file_get_contents($dir . '/Fixture.html');
        if ($html === false || (str_contains($html, '<nav id="TOC"') !== $enabled)
            || (str_contains($html, 'margin-left: 280px !important') !== $enabled)) {
            throw new RuntimeException('HTML TOC or reserved margin is incorrect for ' . (int)$enabled);
        }
        $run('docx');
        $zip = new ZipArchive();
        if ($zip->open($dir . '/Fixture.docx') !== true) throw new RuntimeException('Cannot open Word output.');
        $document = $zip->getFromName('word/document.xml');
        $core = $zip->getFromName('docProps/core.xml');
        $zip->close();
        if ($document === false || $core === false) throw new RuntimeException('Missing Word output parts.');
        $xpath = $wordXPath($document);
        if ((str_contains($document, 'TOC ') !== $enabled)
            || $xpath->query('/w:document/w:body/w:p[w:pPr/w:pStyle[@w:val="Title" or @w:val="Date"]]')->length !== 0
            || str_contains($document, 'HOAWordBodyBoundary')
            || !str_contains($document, 'First') || !str_contains($core, 'Fixture title')) {
            throw new RuntimeException('Word TOC, title block, metadata, or body is incorrect for ' . (int)$enabled);
        }
        $run('pdf');
        $process = proc_open([getenv('PDFTOTEXT_BIN') ?: 'pdftotext', '-layout', $dir . '/Fixture.pdf', '-'],
            [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
        if (!is_resource($process)) throw new RuntimeException('Cannot extract PDF text.');
        fclose($pipes[0]);
        $text = stream_get_contents($pipes[1]); fclose($pipes[1]);
        $errors = stream_get_contents($pipes[2]); fclose($pipes[2]);
        if (proc_close($process) !== 0) throw new RuntimeException("Cannot extract PDF: $errors");
        $firstPage = explode("\f", $text)[0];
        if ((str_contains($text, 'Contents') !== $enabled)
            || (!$enabled && !str_contains($firstPage, 'First heading'))) {
            throw new RuntimeException('PDF TOC or first-page body is incorrect for ' . (int)$enabled . ": $text");
        }
        echo 'PASS TOC ' . ($enabled ? 'on' : 'off') . " in HTML, Word, and PDF\n";
    }
    $makeInput(false);
    $fixture = str_replace("title: Fixture title\n", '', file_get_contents($input));
    if (file_put_contents($input, $fixture) === false) throw new RuntimeException('Cannot write date-only fixture.');
    $run('docx');
    $zip = new ZipArchive();
    if ($zip->open($dir . '/Fixture.docx') !== true) throw new RuntimeException('Cannot open date-only Word output.');
    $document = $zip->getFromName('word/document.xml');
    $zip->close();
    if ($document === false || $wordXPath($document)->query('/w:document/w:body/w:p[w:pPr/w:pStyle[@w:val="Date"]]')->length !== 0
        || !str_contains($document, 'First')) {
        throw new RuntimeException('Word did not omit its date-only title block.');
    }
    echo "PASS Word omits a date-only title block\n";
    $makeInput(false);
    $fixture = str_replace("date: Fixture date\n", '', file_get_contents($input));
    $fixture = str_replace("---\n\n# First heading", "---\n\n::: {custom-style=\"Date\"}\nAuthored date-style text.\n:::\n\n# First heading", $fixture);
    if (file_put_contents($input, $fixture) === false) throw new RuntimeException('Cannot write styled Word fixture.');
    $run('docx');
    $zip = new ZipArchive();
    if ($zip->open($dir . '/Fixture.docx') !== true) throw new RuntimeException('Cannot open styled Word output.');
    $document = $zip->getFromName('word/document.xml');
    $zip->close();
    if ($document === false || !str_contains($document, 'Authored')) {
        throw new RuntimeException('Word lost authored date-style content.');
    }
    echo "PASS Word retains authored date-style content\n";
    $makeInput(false);
    $fixture = str_replace('cover_enabled: false', 'cover_enabled: true', file_get_contents($input));
    if (file_put_contents($input, $fixture) === false) throw new RuntimeException('Cannot write cover-enabled fixture.');
    $run('docx');
    $zip = new ZipArchive();
    if ($zip->open($dir . '/Fixture.docx') !== true) throw new RuntimeException('Cannot open cover-enabled Word output.');
    $document = $zip->getFromName('word/document.xml');
    $zip->close();
    if ($document === false || $wordXPath($document)->query('/w:document/w:body/w:p[w:pPr/w:pStyle[@w:val="Title"]]')->length !== 1) {
        throw new RuntimeException('Word unexpectedly removed the title when cover is enabled.');
    }
    echo "PASS Word preserves existing cover-enabled behavior\n";
    $makeInput(false);
    $run('html', true);
    $html = file_get_contents($dir . '/Fixture.html');
    if (!str_contains($html, 'id="TOC"')) throw new RuntimeException('Proof lost its navigation TOC.');
    echo "PASS proof retains navigation TOC\n";
    foreach ([false, true] as $enabled) {
        $makeInput($enabled, true);
        $result = $run('pdf');
        if (!str_contains(implode("\n", $result['debug_output'] ?? []), '--pdf-engine xelatex')) {
            throw new RuntimeException('PDF recovery did not use XeLaTeX.');
        }
        $process = proc_open([getenv('PDFTOTEXT_BIN') ?: 'pdftotext', $dir . '/Fixture.pdf', '-'],
            [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
        if (!is_resource($process)) throw new RuntimeException('Cannot extract recovery PDF.');
        fclose($pipes[0]);
        $text = stream_get_contents($pipes[1]); fclose($pipes[1]);
        $errors = stream_get_contents($pipes[2]); fclose($pipes[2]);
        if (proc_close($process) !== 0 || (str_contains($text, 'Contents') !== $enabled)
            || (!$enabled && !str_contains(explode("\f", $text)[0], 'First heading'))) {
            throw new RuntimeException("Recovery PDF TOC is incorrect: $errors $text");
        }
    }
    echo "PASS TOC on and off in XeLaTeX recovery\n";
} finally {
    $remove($dir);
    $remove($sessions);
}
