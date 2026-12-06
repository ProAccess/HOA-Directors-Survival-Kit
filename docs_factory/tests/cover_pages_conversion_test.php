<?php

// Run the actual conversion endpoint in isolated CLI sessions and publication folders.
$root = dirname(__DIR__, 2);
$name = 'cover_pages_validation_' . bin2hex(random_bytes(8));
$dir = $root . '/docs_factory/authorfiles/1/templates/' . $name;
$normalRoot = $root . '/docs_factory/userfiles/' . $name;
$normalDir = $normalRoot . '/documents/' . $name;
$sessionDir = sys_get_temp_dir() . '/' . $name;
mkdir($dir);
mkdir($dir . '/cover');
mkdir($dir . '/css-md');
mkdir($sessionDir);

function checkConversion(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
    echo "PASS $message\n";
}

function convertFixture(string $format = 'pdf', ?string $rBinary = null, bool $authorMode = true, string $input = 'Fixture.Rmd'): array
{
    global $root, $name, $sessionDir;
    $bootstrap = 'session_save_path(' . var_export($sessionDir, true) . ');'
        . 'session_id("fixture"); session_start();'
        . '$_SESSION = ["login"=>true, "uid"=>1, "author_id"=>"1", "is_author"=>true, "is_author_mode"=>true]; session_write_close();'
        . '$_SERVER["REQUEST_METHOD"]="POST"; $_SERVER["HTTP_HOST"]="proaccess:8890";'
        . '$_POST=' . var_export(['assn_ID' => $authorMode ? '1' : $name, 'markdownFile' => "$name/$input",
            'format' => $format, 'isAuthorMode' => $authorMode ? 'true' : 'false', 'legal_optimization' => 'false'], true) . ';'
        . 'chdir(' . var_export($root . '/docs_factory/utilities', true) . '); include "convert_md.php";';
    $stderr = tmpfile();
    $env = null;
    if ($rBinary !== null) $env = array_merge(getenv(), ['R_BIN' => $rBinary]);
    $process = proc_open([PHP_BINARY, '-r', $bootstrap],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => $stderr], $pipes, $root, $env);
    if (!is_resource($process)) throw new RuntimeException('Cannot start converter.');
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    $status = proc_close($process);
    rewind($stderr);
    $errors = stream_get_contents($stderr);
    fclose($stderr);
    $response = json_decode($output, true);
    if ($status !== 0 || !is_array($response)) {
        throw new RuntimeException("Converter failed: $output\n$errors");
    }
    return $response;
}

function fixtureYaml(bool $back = true): string
{
    return "---\ntitle: Fixture\nbook: true\nclassoption: [oneside, openany]\npapersize: Letter\ntoc: false\ncover_enabled: true\ncover_back_enabled: " . ($back ? 'true' : 'false')
        . "\ncover:\n  output_svg: cover/front.svg\ncover_pages:\n  - id: back\n    output_svg: cover/back.svg\n"
        . "output:\n  pdf_document:\n    toc: false\n---\n";
}

function pdfPages(string $path): int
{
    return (int) shell_exec('qpdf --show-npages ' . escapeshellarg($path));
}

try {
    foreach (['front' => 'FRONT GRAPHIC', 'back' => 'BACK GRAPHIC'] as $side => $label) {
        file_put_contents("$dir/cover/$side.svg",
            '<svg xmlns="http://www.w3.org/2000/svg" width="612pt" height="792pt" viewBox="0 0 612 792">'
            . '<rect width="612" height="792" fill="white"/><text x="30" y="80" font-size="24">' . $label . '</text></svg>');
    }
    file_put_contents("$dir/css-md/pdf.tex", '');
    file_put_contents("$dir/Fixture.Rmd", fixtureYaml());
    file_put_contents("$dir/Fixture.pdf", 'old output');
    $result = convertFixture();
    checkConversion($result['success'], 'actual cover-only endpoint succeeds: ' . $result['message']);
    checkConversion($result['output_file'] === "$name/Fixture.pdf", 'response names the final publication, not a staging file');
    checkConversion(pdfPages("$dir/Fixture.pdf") === 2, 'actual endpoint publishes exactly two graphics without R/LaTeX body pages');
    checkConversion(count(glob("$dir/hoakit_graphics_*")) === 0 && count(glob("$dir/palette_hoakit_graphics_*")) === 0,
        'endpoint cleans all named staging files');
    $before = file_get_contents("$dir/Fixture.pdf");
    mkdir("$normalDir/cover", 0700, true);
    mkdir("$normalDir/css-md", 0700);
    foreach (['front', 'back'] as $side) copy("$dir/cover/$side.svg", "$normalDir/cover/$side.svg");
    file_put_contents("$normalDir/css-md/pdf.tex", '');
    file_put_contents("$normalDir/Fixture.Rmd", fixtureYaml());
    $normalResult = convertFixture('pdf', null, false);
    checkConversion($normalResult['success'] && pdfPages("$normalDir/Fixture.pdf") === 2,
        'explicit normal conversion publishes in userfiles despite legacy author session mode');
    checkConversion(file_get_contents("$dir/Fixture.pdf") === $before,
        'normal conversion cannot replace the author workspace output');
    $unsupported = convertFixture('docx');
    checkConversion(!$unsupported['success'] && str_contains($unsupported['message'], 'PDF and HTML publishing only'),
        'actual endpoint explicitly rejects unsupported back formats');
    checkConversion(file_get_contents("$dir/Fixture.pdf") === $before, 'unsupported format leaves the existing PDF intact');
    $htmlResult = convertFixture('html');
    checkConversion($htmlResult['success'], 'actual cover-only HTML endpoint succeeds: ' . $htmlResult['message']);
    $html = file_get_contents("$dir/Fixture.html");
    checkConversion(substr_count($html, 'id="cover-page"') === 1 && substr_count($html, 'id="cover-back-page"') === 1,
        'cover-only HTML contains exactly one front and one back');
    checkConversion(str_contains($html, '@media screen { #cover-page + #cover-back-page { margin-top: 1em; } }'),
        'HTML separates front and back with a screen-only gap without changing print spacing');
    preg_match_all('/<img src="data:image\/svg\+xml;base64,([^"]+)" alt="(Cover|Cover back)"/', $html, $htmlCovers);
    checkConversion(count($htmlCovers[1]) === 2
        && str_contains(base64_decode($htmlCovers[1][0]), 'FRONT GRAPHIC')
        && str_contains(base64_decode($htmlCovers[1][1]), 'BACK GRAPHIC'),
        'HTML embeds portable front and back SVGs in exact order');
    checkConversion(file_get_contents("$dir/Fixture.pdf") === $before,
        'HTML publishing leaves the published PDF unchanged');
    $beforeHtml = $html;
    $backSvg = file_get_contents("$dir/cover/back.svg");
    unlink("$dir/cover/back.svg");
    $failedHtml = convertFixture('html');
    checkConversion(!$failedHtml['success'] && str_contains($failedHtml['message'], 'cover-back artwork'),
        'missing back artwork explicitly rejects HTML publishing');
    checkConversion(file_get_contents("$dir/Fixture.html") === $beforeHtml,
        'missing back preserves the previous HTML publication');
    file_put_contents("$dir/cover/back.svg", str_replace('</svg>',
        '<image href="missing-photo.png" width="50" height="50"/></svg>', $backSvg));
    $failedHtml = convertFixture('html');
    checkConversion(!$failedHtml['success'] && file_get_contents("$dir/Fixture.html") === $beforeHtml,
        'unresolved back photos fail explicitly and preserve the previous HTML');
    file_put_contents("$dir/cover/back.svg", $backSvg);
    file_put_contents("$dir/Fixture.Rmd", fixtureYaml(false));
    $frontHtml = convertFixture('html');
    $html = file_get_contents("$dir/Fixture.html");
    checkConversion($frontHtml['success'] && substr_count($html, 'id="cover-page"') === 1
        && !str_contains($html, 'id="cover-back-page"'),
        'disabled back retains front-only HTML publishing');

    file_put_contents("$dir/Fixture.Rmd", fixtureYaml() . "\n# Body heading\n\nBODY CONTENT.\n");
    $bodyHtml = convertFixture('html');
    checkConversion($bodyHtml['success'], 'actual HTML with body plus front and back succeeds');
    $html = file_get_contents("$dir/Fixture.html");
    checkConversion(strpos($html, 'id="cover-page"') < strpos($html, 'id="cover-back-page"')
        && strpos($html, 'id="cover-back-page"') < strpos($html, 'BODY CONTENT'),
        'HTML body follows both artwork pages');
    $failed = convertFixture('pdf', '/usr/bin/false');
    checkConversion(!$failed['success'], 'body render failure is reported rather than serving an old output');
    checkConversion(file_get_contents("$dir/Fixture.pdf") === $before, 'body render failure preserves the previous published PDF');
    $result = convertFixture();
    checkConversion($result['success'], 'actual R/LaTeX body plus two graphic pages succeeds: ' . $result['message']);
    checkConversion(pdfPages("$dir/Fixture.pdf") === 3, 'actual body conversion produces Front Back Body with exactly three pages');
    $text = shell_exec('pdftotext ' . escapeshellarg("$dir/Fixture.pdf") . ' -');
    checkConversion(strpos($text, 'FRONT GRAPHIC') < strpos($text, 'BACK GRAPHIC')
        && strpos($text, 'BACK GRAPHIC') < strpos($text, 'BODY CONTENT'), 'actual converted PDF has exact Front Back Body order');
    $before = file_get_contents("$dir/Fixture.pdf");
    file_put_contents("$dir/cover/back.svg", str_replace('612pt', '500pt', file_get_contents("$dir/cover/back.svg")));
    $failed = convertFixture();
    checkConversion(!$failed['success'] && $failed['output_file'] === null && str_contains($failed['message'], 'same physical page size'),
        'actual body conversion reports cover size errors with no success-shaped output link');
    checkConversion(file_get_contents("$dir/Fixture.pdf") === $before, 'assembly failure after body render preserves the previous published PDF');
    file_put_contents("$dir/Fixture.Rmd", fixtureYaml());
    $failed = convertFixture();
    checkConversion(!$failed['success'], 'cover-only endpoint also reports mismatched page sizes');
    checkConversion(file_get_contents("$dir/Fixture.pdf") === $before, 'cover-only failure preserves the previous published PDF');

    $isolatedInput = 'temp_hoakit_' . bin2hex(random_bytes(16)) . '_Fixture With Spaces.Rmd';
    $isolatedPdf = substr($isolatedInput, 0, -4) . '.pdf';
    $paletteInput = 'palette_' . str_replace(' ', '_', $isolatedInput);
    $palettePdf = substr($paletteInput, 0, -4) . '.pdf';
    file_put_contents("$dir/$isolatedInput", fixtureYaml(false) . "\n# Isolated body\n\nISOLATED CONTENT.\n");
    file_put_contents("$dir/palette_unrelated.Rmd", 'keep');
    $isolated = convertFixture('pdf', null, true, $isolatedInput);
    checkConversion($isolated['success'] && $isolated['output_file'] === "$name/$isolatedPdf"
        && is_file("$dir/$isolatedPdf") && !file_exists("$dir/$paletteInput") && !file_exists("$dir/$palettePdf"),
        'isolated PDF with spaces publishes under its original name and cleans palette files');
    $isolatedText = shell_exec('pdftotext ' . escapeshellarg("$dir/$isolatedPdf") . ' -');
    checkConversion(strpos($isolatedText, 'FRONT GRAPHIC') < strpos($isolatedText, 'ISOLATED CONTENT')
        && str_contains($isolatedText, 'FRONT GRAPHIC') && str_contains($isolatedText, 'ISOLATED CONTENT'),
        'isolated PDF with spaces includes its cover and body');
    $failedIsolated = convertFixture('pdf', '/usr/bin/false', true, $isolatedInput);
    checkConversion(!$failedIsolated['success'] && !file_exists("$dir/$paletteInput")
        && file_get_contents("$dir/palette_unrelated.Rmd") === 'keep',
        'failed isolated PDF conversion cleans only its own palette input');
} finally {
    foreach ([$dir, $normalDir] as $fixtureDir) {
        if (!is_dir($fixtureDir)) continue;
        $entries = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($fixtureDir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($entries as $entry) {
            $entry->isDir() && !$entry->isLink() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
        }
        rmdir($fixtureDir);
    }
    foreach (["$normalRoot/documents", $normalRoot] as $folder) {
        if (!is_dir($folder)) continue;
        if (is_file("$folder/.DS_Store")) unlink("$folder/.DS_Store");
        rmdir($folder);
    }
    foreach (new DirectoryIterator($sessionDir) as $entry) {
        if ($entry->isFile()) unlink($entry->getPathname());
    }
    rmdir($sessionDir);
}
