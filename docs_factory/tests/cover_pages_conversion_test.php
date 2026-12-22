<?php

// Run the actual conversion endpoint in isolated CLI sessions and publication folders.
$root = dirname(__DIR__, 2);
$name = 'cover_pages_validation_' . bin2hex(random_bytes(8));
$sandbox = sys_get_temp_dir() . '/' . $name;
$authorRoot = $sandbox . '/authorfiles/';
$userRoot = $sandbox . '/userfiles/';
$dir = $authorRoot . '1/templates/' . $name;
$normalRoot = $userRoot . $name;
$normalDir = $normalRoot . '/documents/' . $name;
$sessionDir = $sandbox . '/sessions';
$tempDir = $sandbox . '/tmp';
$legalTopic = 'fixture/' . $name;
require_once $root . '/vendor/autoload.php';
if (!mkdir($sandbox, 0700)) throw new RuntimeException('Cannot create conversion test workspace.');

function checkConversion(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
    echo "PASS $message\n";
}

function convertFixture(string $format = 'pdf', ?string $rBinary = null, bool $authorMode = true,
    string $input = 'Fixture.Rmd', bool $legalOptimization = false, bool $forceRebuild = false,
    ?array $runtimeCoverPatches = null): array
{
    global $root, $name, $sessionDir, $authorRoot, $userRoot, $tempDir;
    $post = ['assn_ID' => $authorMode ? '1' : $name, 'markdownFile' => "$name/$input",
        'format' => $format, 'isAuthorMode' => $authorMode ? 'true' : 'false',
        'legal_optimization' => $legalOptimization ? 'true' : 'false',
        'forceRebuild' => $forceRebuild ? 'true' : 'false', 'state_abbr' => 'CA'];
    if ($runtimeCoverPatches !== null) {
        $post['runtime_cover_patches'] = json_encode($runtimeCoverPatches, JSON_THROW_ON_ERROR);
    }
    $bootstrap = 'session_save_path(' . var_export($sessionDir, true) . ');'
        . 'session_id("fixture"); session_start();'
        . '$_SESSION = ["login"=>true, "uid"=>1, "author_id"=>"1", "is_author"=>true, "is_author_mode"=>true]; session_write_close();'
        . '$_SERVER["REQUEST_METHOD"]="POST"; $_SERVER["HTTP_HOST"]="proaccess:8890";'
        . '$_POST=' . var_export($post, true) . ';'
        . 'chdir(' . var_export($root . '/docs_factory/utilities', true) . ');'
        . 'include "../config.php";'
        . '$path_authorfiles=' . var_export($authorRoot, true) . ';'
        . '$path_userfiles=' . var_export($userRoot, true) . ';'
        . 'include "convert_md.php";';
    $stderr = tmpfile();
    $env = array_merge(getenv(), ['TMPDIR' => $tempDir]);
    if ($rBinary !== null) $env['R_BIN'] = $rBinary;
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

function checkWordPalette(ZipArchive $zip, string $dark, string $medium): void
{
    $styles = new DOMDocument();
    $theme = new DOMDocument();
    if (!$styles->loadXML($zip->getFromName('word/styles.xml'), LIBXML_NONET)
        || !$theme->loadXML($zip->getFromName('word/theme/theme1.xml'), LIBXML_NONET)) {
        throw new RuntimeException('Cannot read Word palette styles or theme.');
    }
    $sx = new DOMXPath($styles);
    $sx->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
    $tx = new DOMXPath($theme);
    $tx->registerNamespace('a', 'http://schemas.openxmlformats.org/drawingml/2006/main');
    $matches = true;
    foreach ([
        ['Heading1', 'w:rPr/w:color', 'val', 'accent3', $dark],
        ['Heading1', 'w:pPr/w:pBdr/w:bottom', 'color', 'accent3', $dark],
        ['Title', 'w:rPr/w:color', 'val', 'accent3', $dark],
        ['Title', 'w:pPr/w:pBdr/w:bottom', 'color', 'accent3', $dark],
        ['Subtitle', 'w:rPr/w:color', 'val', 'accent3', $dark],
        ['Header', 'w:pPr/w:pBdr/w:bottom', 'color', 'accent4', $medium],
        ['Footer', 'w:pPr/w:pBdr/w:top', 'color', 'accent4', $medium],
    ] as [$style, $path, $attribute, $slot, $value]) {
        $node = $sx->query("/w:styles/w:style[@w:styleId='$style']/$path")->item(0);
        $ns = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
        $matches = $matches && $node instanceof DOMElement
            && $node->getAttributeNS($ns, 'themeColor') === $slot
            && $node->getAttributeNS($ns, $attribute) === $value;
    }
    foreach (['accent3' => $dark, 'accent4' => $medium] as $slot => $value) {
        $node = $tx->query("//a:clrScheme/a:$slot/a:srgbClr")->item(0);
        $matches = $matches && $node instanceof DOMElement && $node->getAttribute('val') === $value;
    }
    checkConversion($matches, "Word theme and heading/header/footer fallback colors match palette $dark/$medium");
}

try {
    foreach ([$dir . '/cover', $dir . '/css-md', $sessionDir, $tempDir] as $folder) {
        if (!mkdir($folder, 0700, true)) throw new RuntimeException('Cannot create test directory: ' . $folder);
    }
    if (!symlink($root . '/docs_factory/gendocs', $sandbox . '/gendocs')) {
        throw new RuntimeException('Cannot link conversion test resources.');
    }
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
    mkdir("$normalDir/images-md");
    $photo = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/l3sAAAAASUVORK5CYII=', true);
    file_put_contents("$normalDir/images-md/meadow.png", $photo);
    $front = '<svg xmlns="http://www.w3.org/2000/svg" width="612pt" height="792pt" viewBox="0 0 612 792">'
        . '<image href="https://old.example/docs_factory/authorfiles/1/templates/Handbook/images-md/meadow.png" width="50" height="50"/>'
        . '<g id="hoakit-overlays"><text x="30" y="80">Template title</text></g></svg>';
    file_put_contents("$normalDir/cover/Cover Handbook.svg", $front);
    $url = 'https://old.example/docs_factory/authorfiles/1/templates/Handbook/cover/Cover%20Handbook.svg';
    $yaml = str_replace('cover/front.svg', $url, fixtureYaml(false));
    file_put_contents("$normalDir/Fixture.Rmd", str_replace("\n", "\r\n", $yaml));
    $patches = ['front' => ['sha256' => hash('sha256', $front), 'patches' => [[
        'path' => [1, 0],
        'text_svg' => '<text xmlns="http://www.w3.org/2000/svg" x="30" y="80">Current association</text>'
    ]]]];
    $preview = convertFixture('html', null, false, 'Fixture.Rmd', false, false, $patches);
    checkConversion($preview['success'], 'normal preview resolves a copied cover from CRLF publication metadata: ' . $preview['message']);
    $previewHtml = file_get_contents("$normalDir/Fixture.html");
    preg_match('/<img src="data:image\/svg\+xml;base64,([^"]+)" alt="Cover"/', $previewHtml, $coverImage);
    $previewSvg = isset($coverImage[1]) ? base64_decode($coverImage[1], true) : false;
    checkConversion(is_string($previewSvg) && str_contains($previewSvg, 'Current association')
        && str_contains($previewSvg, base64_encode($photo)),
        'normal preview displays the copied design, current profile text, and copied photo');
    checkConversion(file_get_contents("$normalDir/cover/Cover Handbook.svg") === $front,
        'normal preview leaves the reusable copied cover unchanged');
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

    file_put_contents("$dir/float.png", base64_decode(
        'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/l3sAAAAASUVORK5CYII=', true));
    $floatYaml = str_replace("title: Fixture\n", "title: Fixture\ndate: 'Rev. January 1, 2027'\n"
        . "accent_color: '#994422'\naccent_palette:\n  accent-dark: '#773311'\n  accent-medium: '#aa5533'\n",
        fixtureYaml(false));
    file_put_contents("$dir/Float.Rmd", $floatYaml . "\n# Float fixture\n\n"
        . "![A caption](float.png){width=40% position=float-right cap_text_style=italic}\n"
        . "Every successful organization needs reliable records.{style pstyle=dropcap3 dropcap.font=serif}\n");
    $floatWord = convertFixture('docx', null, true, 'Float.Rmd');
    checkConversion($floatWord['success'], 'actual Word endpoint publishes a right-floated image beside a drop cap: '
        . $floatWord['message']);
    $floatZip = new ZipArchive();
    checkConversion($floatZip->open("$dir/Float.docx") === true, 'float/drop-cap Word output is a valid package');
    $floatDoc = new DOMDocument();
    checkConversion($floatDoc->loadXML($floatZip->getFromName('word/document.xml'), LIBXML_NONET),
        'float/drop-cap Word body is valid XML');
    $floatXPath = new DOMXPath($floatDoc);
    $floatXPath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
    checkConversion($floatXPath->query('//w:p[w:pPr/w:framePr[@w:xAlign="right"]]//w:drawing')->length === 1
        && $floatXPath->query('//w:p[w:pPr/w:framePr[@w:dropCap="drop"]]//w:t[text()="E"]')->length === 1
        && str_contains($floatDoc->textContent, 'A caption')
        && str_contains($floatDoc->textContent, 'very successful organization needs reliable records.'),
        'actual Word output retains the image, caption, drop cap, and paragraph text');
    $header = new DOMDocument();
    checkConversion($header->loadXML($floatZip->getFromName('word/header2.xml'), LIBXML_NONET),
        'actual Word output has a valid reference header');
    $headerXPath = new DOMXPath($header);
    $headerXPath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
    checkConversion($headerXPath->query('//w:fldSimple[contains(@w:instr,"DOCPROPERTY") and contains(@w:instr,"date")]'
        . '//w:rPr[w:b[@w:val="false"] and w:bCs[@w:val="false"]]')->length > 0,
        'actual Word output uses the standard reference and keeps its revision date unbolded');
    checkWordPalette($floatZip, '773311', 'AA5533');
    $floatZip->close();
    $previousFront = file_get_contents("$dir/cover/front.svg");
    $runtimeFront = '<svg xmlns="http://www.w3.org/2000/svg" width="612pt" height="792pt" viewBox="0 0 612 792">'
        . '<g id="hoakit-overlays"><text x="30" y="80">Saved cover</text></g></svg>';
    file_put_contents("$dir/cover/front.svg", $runtimeFront);
    file_put_contents("$dir/body.svg", '<svg xmlns="http://www.w3.org/2000/svg" width="100" height="100">'
        . '<rect width="100" height="100" fill="blue"/></svg>');
    $runtimeInput = 'temp_hoakit_' . bin2hex(random_bytes(16)) . '_Users Guide.Rmd';
    $runtimeOutput = substr($runtimeInput, 0, -4) . '.docx';
    file_put_contents("$dir/$runtimeInput", fixtureYaml(false) . "\n# Body\n\n"
        . "![Select your CC&Rs file](body.svg){width=70% position=float-right cap_position=above}\n");
    $wordPatches = ['front' => ['sha256' => hash('sha256', $runtimeFront), 'patches' => [[
        'path' => [0, 0],
        'text_svg' => '<text xmlns="http://www.w3.org/2000/svg" x="30" y="80">Current cover</text>'
    ]]]];
    $runtimeWord = convertFixture('docx', null, true, $runtimeInput, false, false, $wordPatches);
    checkConversion($runtimeWord['success'], 'Word publishes a current cover with SVG body images and a spaced filename: '
        . $runtimeWord['message']);
    $runtimeZip = new ZipArchive();
    checkConversion($runtimeZip->open("$dir/$runtimeOutput") === true, 'runtime cover Word output is a valid package');
    $runtimeSvg = $runtimeZip->getFromName('word/media/cover_prepend.svg');
    checkConversion(is_string($runtimeSvg) && str_contains($runtimeSvg, 'Current cover'),
        'Word output embeds the current cover, not the saved artwork');
    $runtimeDoc = new DOMDocument();
    checkConversion($runtimeDoc->loadXML($runtimeZip->getFromName('word/document.xml'), LIBXML_NONET)
        && str_contains($runtimeDoc->textContent, 'Select your CC&Rs file'),
        'Word output retains the image caption and has valid sanitized XML');
    $runtimeZip->close();
    file_put_contents("$dir/cover/front.svg", $previousFront);
    $blueYaml = str_replace(['#994422', '#773311', '#aa5533'], ['#335599', '#223377', '#4466aa'], $floatYaml);
    file_put_contents("$dir/Color.Rmd", $blueYaml . "\n# Palette fixture\n\nBody text.\n");
    $colorWord = convertFixture('docx', null, true, 'Color.Rmd');
    checkConversion($colorWord['success'], 'actual Word endpoint publishes with a different accent color');
    $colorZip = new ZipArchive();
    checkConversion($colorZip->open("$dir/Color.docx") === true, 'second Word palette output is a valid package');
    checkWordPalette($colorZip, '223377', '4466AA');
    $colorZip->close();
    $failed = convertFixture('pdf', '/usr/bin/false');
    checkConversion(!$failed['success'], 'body render failure is reported rather than serving an old output');
    checkConversion(file_get_contents("$dir/Fixture.pdf") === $before, 'body render failure preserves the previous published PDF');
    $result = convertFixture();
    checkConversion($result['success'], 'actual R/LaTeX body plus two graphic pages succeeds: '
        . $result['message'] . ($result['success'] ? '' : "\n" . implode("\n", $result['debug_output'] ?? [])));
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

    $legalRmd = fixtureYaml(false) . "\n# Legal fixture\n\n<!-- LEGAL:START $legalTopic -->\n"
        . "SAME LEGAL GUIDANCE $name.\n<!-- LEGAL:END -->\n";
    $firstInput = 'temp_hoakit_' . bin2hex(random_bytes(16)) . '_Legal Fixture.Rmd';
    $secondInput = 'temp_hoakit_' . bin2hex(random_bytes(16)) . '_Legal Fixture.Rmd';
    $thirdInput = 'temp_hoakit_' . bin2hex(random_bytes(16)) . '_Legal Fixture.Rmd';
    foreach ([$firstInput, $secondInput, $thirdInput] as $input) file_put_contents("$dir/$input", $legalRmd);
    $legalHtml = convertFixture('html', null, true, $firstInput, true);
    checkConversion($legalHtml['success'] && in_array('Legal zone processing: 1 zone(s) processed.', $legalHtml['debug_output'], true),
        'actual HTML conversion creates the legally optimized master');
    $legalWord = convertFixture('docx', null, true, $secondInput, true);
    checkConversion($legalWord['success'] && in_array('Reused the optimized publication master.', $legalWord['debug_output'], true),
        'actual Word conversion reuses the HTML optimized master');
    $wordPath = "$dir/" . substr($secondInput, 0, -4) . '.docx';
    $zip = new ZipArchive();
    checkConversion($zip->open($wordPath) === true, 'optimized Word output is a valid package');
    $wordXml = $zip->getFromName('word/document.xml');
    $zip->close();
    checkConversion(str_contains($wordXml, "SAME LEGAL GUIDANCE $name"),
        'reused optimized guidance appears in Word output');
    $forcedWord = convertFixture('docx', null, true, $thirdInput, true, true);
    checkConversion($forcedWord['success'] && in_array('Legal zone processing: 1 zone(s) processed.', $forcedWord['debug_output'], true),
        'actual conversion honors forced legal preparation');
} finally {
    $legalCacheDir = $root . '/docs_factory/gendocs/legal_packages/cache';
    foreach (glob($legalCacheDir . '/*.meta.json') ?: [] as $metaPath) {
        $meta = json_decode(file_get_contents($metaPath), true);
        if (($meta['topic'] ?? null) !== $legalTopic) continue;
        $zonePath = substr($metaPath, 0, -strlen('.meta.json')) . '.md';
        if (is_file($zonePath)) unlink($zonePath);
        unlink($metaPath);
    }
    $entries = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($sandbox, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($entries as $entry) {
        $removed = $entry->isDir() && !$entry->isLink()
            ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
        if (!$removed) throw new RuntimeException('Cannot remove test fixture: ' . $entry->getPathname());
    }
    if (!rmdir($sandbox)) throw new RuntimeException('Cannot remove conversion test workspace: ' . $sandbox);
}
