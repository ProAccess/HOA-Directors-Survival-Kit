<?php

$root = dirname(__DIR__, 2);
$name = 'inline_symbol_html_validation_' . bin2hex(random_bytes(8));
$dir = $root . '/docs_factory/authorfiles/1/templates/' . $name;
$sessionDir = sys_get_temp_dir() . '/' . $name;
if (!mkdir($dir) || !mkdir($sessionDir)) throw new RuntimeException('Cannot create endpoint test directories.');
$input = $dir . '/Fixture.Rmd';
$output = $dir . '/Fixture.html';
$run = static function (bool $proof) use ($root, $name, $sessionDir): array {
    $bootstrap = 'session_save_path(' . var_export($sessionDir, true) . ');'
        . 'session_id("fixture"); session_start();'
        . '$_SESSION=["login"=>true,"uid"=>1,"author_id"=>"1","is_author"=>true,"is_author_mode"=>true]; session_write_close();'
        . '$_SERVER["REQUEST_METHOD"]="POST"; $_SERVER["HTTP_HOST"]="proaccess:8890";'
        . '$_POST=' . var_export(['assn_ID' => '1', 'markdownFile' => "$name/Fixture.Rmd", 'format' => 'html',
            'isAuthorMode' => 'true', 'legal_optimization' => 'false', 'isProof' => $proof ? 'true' : 'false'], true) . ';'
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
    return $result;
};
$checkHtml = static function () use ($output, $root): void {
    $html = file_get_contents($output);
    if ($html === false) throw new RuntimeException('Cannot read HTML output.');
    if (!preg_match('/data:font\/ttf;base64,([A-Za-z0-9+\/=]+)/', $html, $match)
        || base64_decode($match[1], true) !== file_get_contents($root . '/docs_factory/gendocs/fonts/NotoSansSymbols2/NotoSansSymbols2-Regular-subset.ttf')) {
        throw new RuntimeException('HTML did not embed the expected symbol font.');
    }
    $previous = libxml_use_internal_errors(true);
    $document = new DOMDocument();
    $document->loadHTML('<?xml encoding="UTF-8">' . $html);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    $xpath = new DOMXPath($document);
    $headings = $xpath->query('//h2//span[contains(concat(" ", normalize-space(@class), " "), " hoa-inline-symbol ")]');
    $body = $xpath->query('//p//span[contains(concat(" ", normalize-space(@class), " "), " hoa-inline-symbol ")]');
    $list = $xpath->query('//li//span[contains(@class,"hoa-inline-symbol")]');
    $table = $xpath->query('//td//span[contains(@class,"hoa-inline-symbol")]');
    if ($headings->length !== 1 || $headings->item(0)->textContent !== '☐'
        || !str_contains($headings->item(0)->getAttribute('style'), '12pt')
        || $body->length !== 2 || !str_contains($body->item(0)->getAttribute('style'), '#336699')
        || !str_contains($body->item(0)->getAttribute('style'), 'top:2px')
        || $list->length !== 1 || $list->item(0)->textContent !== '☒'
        || $table->length !== 1 || $table->item(0)->textContent !== '▢'
        || !preg_match('/font-size:([0-9.]+)em/', $table->item(0)->getAttribute('style'), $sizeMatch)
        || abs((float)$sizeMatch[1] - 1.15) > 0.000001
        || $xpath->query('//a[@href="https://example.com"]//span[contains(@class,"hoa-inline-symbol")]')->length !== 1
        || $xpath->query('//code[contains(text(),"☒(1.3)")]')->length !== 1
        || !str_contains($document->textContent, '☐(1.3)')
        || $xpath->query('//span[contains(@class,"hoa-inline-symbol")]//span[contains(@class,"hoa-inline-symbol")]')->length !== 0
        || substr_count($html, "font-family:'HOA Inline Symbols';src:url(data:font/ttf;base64,") !== 1) {
        throw new RuntimeException('HTML symbol output did not preserve heading, options, link, or literal code: ' . substr($html, -5000));
    }
};
$removeTree = static function (string $path) use (&$removeTree): void {
    if (is_dir($path) && !is_link($path)) {
        foreach (new FilesystemIterator($path) as $entry) $removeTree($entry->getPathname());
        if (!rmdir($path)) throw new RuntimeException("Cannot remove test directory $path");
    } elseif (file_exists($path) && !unlink($path)) {
        throw new RuntimeException("Cannot remove test file $path");
    }
};
try {
    $filter = json_encode('--lua-filter=' . $root . '/docs_factory/gendocs/lua_filters/sectionator.lua', JSON_UNESCAPED_SLASHES);
    $body = "\n## Heading ☐(s12pt)\n\nText ☐(s1.4x,c#336699,y-2px) [☑](https://example.com) `☒(1.3)`.\n\n"
        . "- ☒(2x)\n\n| Choice | Mark |\n|---|---|\n| Square | ▢ |\n\n```\n☐(1.3)\n```\n";
    foreach (['plain', 'yaml', 'proof', 'duplicate', 'duplicate-pair', 'duplicate-relative'] as $scenario) {
        $yaml = "---\ntitle: Symbol fixture\nbook: true\ntoc: false\ncover: false\n";
        if ($scenario === 'duplicate-relative') {
            $yaml .= "pandoc_args:\n  - -L../../../../gendocs/lua_filters/inline-symbol.lua\n";
        }
        if ($scenario !== 'plain') $yaml .= "output:\n  html_document:\n    toc: false\n    pandoc_args:\n      - $filter\n";
        $symbolFilter = $root . '/docs_factory/gendocs/lua_filters/inline-symbol.lua';
        if ($scenario === 'duplicate') {
            $yaml .= '      - ' . json_encode('--lua-filter=' . $symbolFilter, JSON_UNESCAPED_SLASHES) . "\n";
        } elseif ($scenario === 'duplicate-pair') {
            $yaml .= "      - --lua-filter\n      - " . json_encode($symbolFilter, JSON_UNESCAPED_SLASHES) . "\n";
        }
        if (file_put_contents($input, $yaml . "---\n" . $body) === false) throw new RuntimeException('Cannot write fixture.');
        $result = $run($scenario === 'proof');
        if (empty($result['success'])) throw new RuntimeException("$scenario HTML endpoint failed: " . json_encode($result));
        $checkHtml();
        echo "PASS $scenario HTML endpoint preserves formatted symbols and literal code\n";
    }
    $before = hash_file('sha256', $output);
    if (file_put_contents($input, "---\ntitle: Symbol fixture\n---\n\nInvalid ☐(s0)\n") === false) {
        throw new RuntimeException('Cannot write invalid fixture.');
    }
    $result = $run(false);
    if (!empty($result['success']) || !str_contains($result['message'] ?? '', 'inline symbol')
        || hash_file('sha256', $output) !== $before) {
        throw new RuntimeException('Invalid HTML options did not report failure while retaining previous output: ' . json_encode($result));
    }
    echo "PASS invalid HTML symbol options do not serve stale output\n";
} finally {
    $removeTree($dir);
    $removeTree($sessionDir);
}
