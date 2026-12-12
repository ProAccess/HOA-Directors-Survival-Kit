<?php

// Load only the conversion helpers, without the authenticated HTTP entry point.
define('APP_ROOT', dirname(__DIR__, 2));
require_once dirname(__DIR__) . '/utilities/publications_manifest.php';
require_once dirname(__DIR__) . '/utilities/cover_pdf_svg.php';
require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

class_alias(HOAKit\CoverPages::class, 'CoverPages');
class_alias(HOAKit\CoverTextPatches::class, 'CoverTextPatches');
$source = file_get_contents(dirname(__DIR__) . '/utilities/convert_md.php');
$helperCode = '';
foreach (['acquire_conversion_lock', 'resolve_cover_path', 'resolve_cover_path_for_html', 'prepare_cover_svg', 'resolve_cover_svg', 'resolve_cover_svg_for_html', 'embed_cover_svg_in_docx',
    'rasterize_cover_svg_for_docx', 'merge_cover_pdf', 'convert_cover_asset_to_pdf', 'resolve_cover_pdf_for_prepend',
    'write_cover_only_pdf', 'write_cover_pages_pdf'] as $name) {
    $start = strpos($source, 'function ' . $name . '(');
    if ($start === false) throw new RuntimeException('Missing helper: ' . $name);
    $tokens = token_get_all('<?php ' . substr($source, $start));
    $code = '';
    $depth = 0;
    $opened = false;
    foreach (array_slice($tokens, 1) as $token) {
        $text = is_array($token) ? $token[1] : $token;
        $code .= $text;
        if (!is_array($token) && $token === '{') {
            $opened = true;
            $depth++;
        }
        if (!is_array($token) && $token === '}' && --$depth === 0 && $opened) break;
    }
    eval($code);
    if ($name === 'acquire_conversion_lock') $lockHelperCode = $code;
    $helperCode .= $code . "\n";
}
define('RSVG_BIN', 'rsvg-convert');
$logs = [];
function cover_log($message)
{
    global $logs;
    $logs[] = $message;
}
function log_debug_msg($message) {}
function checkVector(bool $ok, string $label): void
{
    if (!$ok) throw new RuntimeException($label);
    echo "PASS $label\n";
}
function runVectorCommand(array $command): string
{
    $process = proc_open($command, [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
    if (!is_resource($process)) throw new RuntimeException('Cannot start validation command');
    fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    if (proc_close($process) !== 0) throw new RuntimeException($err);
    return $out;
}

$dir = realpath(sys_get_temp_dir()) . '/vector-cover-' . bin2hex(random_bytes(8));
mkdir($dir);
mkdir($dir . '/cover');
$temporaryAssets = [];
$svg = '<svg xmlns="http://www.w3.org/2000/svg" width="612" height="792" viewBox="0 0 612 792">'
    . '<rect width="612" height="792" fill="white"/>'
    . '<text x="30" y="80" font-size="30">VECTOR COVER TEST</text>'
    . '<image href="../photo.png" x="20" y="100" width="50" height="50"/></svg>';
file_put_contents($dir . '/cover/saved.svg', $svg);
file_put_contents($dir . '/photo.svg', '<svg xmlns="http://www.w3.org/2000/svg" width="50" height="50"><rect width="50" height="50" fill="blue"/></svg>');
try {
    $lockInput = $dir . '/one.Rmd';
    $otherInput = $dir . '/two.Rmd';
    $firstLock = acquire_conversion_lock($dir, $lockInput);
    $childCode = 'require $argv[1]; eval($argv[2]); try { $h = acquire_conversion_lock($argv[3], $argv[4]); echo "acquired"; }'
        . ' catch (RuntimeException $error) { echo $error->getMessage(); }';
    $runLockCheck = static fn(string $input): string => runVectorCommand([
        PHP_BINARY, '-r', $childCode, dirname(__DIR__, 2) . '/vendor/autoload.php', $lockHelperCode, $dir, $input
    ]);
    try {
        checkVector(str_contains($runLockCheck($lockInput), 'already in progress'),
            'a separate process cannot convert the same input concurrently');
        checkVector($runLockCheck($otherInput) === 'acquired',
            'different publication inputs do not block each other');
        checkVector($runLockCheck($otherInput) === 'acquired',
            'a completed process releases its conversion lock');
    } finally {
        fclose($firstLock);
    }
    checkVector($runLockCheck($lockInput) === 'acquired', 'conversion lock releases when its owner closes it');
    $lockDirectory = HOAKit\PublicationPreparationCache::directoryForStorageRoot($dir) . '/conversion-locks';
    foreach ([$lockInput, $otherInput] as $input) unlink($lockDirectory . '/' . hash('sha256', $input) . '.lock');
    rmdir($lockDirectory);
    rmdir(dirname($lockDirectory));
    foreach (['', " \r\n\t", "---\ntitle: Insert\n---\n", "---\r\ncover_enabled: true\r\n---\r\n \r\n",
        "\xEF\xBB\xBF---\ntitle: Insert\n...\n"] as $empty) {
        checkVector(markdown_body_is_empty($empty), 'empty or metadata-only document has no body');
    }
    foreach (["Body text\n", "---\ntitle: Insert\n---\nBody text", "---\ninvalid front matter",
        "---\ntitle: Insert\n---\n![Art](art.svg)", "```\n---\n```"] as $body) {
        checkVector(!markdown_body_is_empty($body), 'actual body content stays on normal rendering path');
    }
    runVectorCommand(['rsvg-convert', '-f', 'png', '-o', $dir . '/photo.png', $dir . '/photo.svg']);
    $meta = ['output_svg' => 'cover/saved.svg', 'output_png' => 'photo.png'];
    $runtimeSource = '<svg xmlns="http://www.w3.org/2000/svg" width="612" height="792" viewBox="0 0 612 792">'
        . '<g id="hoakit-overlays"><text id="Title" data-cover-template-placeholder="{assn_name}" '
        . 'data-text="Previous association"><tspan x="30" y="80">Previous association</tspan></text></g></svg>';
    file_put_contents($dir . '/cover/runtime-source.svg', $runtimeSource);
    checkVector(str_contains(prepare_cover_svg($dir . '/cover/runtime-source.svg', $dir, null, $svg), 'VECTOR COVER TEST'),
        'SVG preparation uses the captured source bytes rather than rereading changed artwork');
    foreach (['First association', 'Second association'] as $index => $profile) {
        $patches = ['sha256' => hash('sha256', $runtimeSource), 'patches' => [[
            'path' => [0, 0],
            'text_svg' => '<text xmlns="http://www.w3.org/2000/svg" font-size="30">'
                . '<tspan x="30" y="80">' . $profile . '</tspan></text>'
        ]]];
        $runtimePath = $dir . '/runtime-' . $index . '.svg';
        file_put_contents($runtimePath, HOAKit\CoverTextPatches::apply($runtimeSource, $runtimeSource, $patches));
        $runtimeMeta = ['_runtime_svg' => $runtimePath, 'output_pdf' => 'cover/old.pdf'];
        $runtimePdf = $dir . '/runtime-' . $index . '.pdf';
        write_cover_only_pdf($runtimeMeta, $dir, $runtimePdf);
        $text = runVectorCommand(['pdftotext', $runtimePdf, '-']);
        checkVector(str_contains($text, $profile) && !str_contains($text, 'Previous association'),
            'profile-specific staged SVG produces current selectable PDF text');
        $htmlSvg = resolve_cover_svg_for_html($runtimeMeta, $dir);
        $svgContent = base64_decode(substr($htmlSvg, strpos($htmlSvg, ',') + 1), true);
        checkVector($svgContent !== false && str_contains($svgContent, $profile)
            && !str_contains($svgContent, 'Previous association'), 'HTML embeds the current staged SVG');
    }
    checkVector(file_get_contents($dir . '/cover/runtime-source.svg') === $runtimeSource,
        'isolated profile renders leave the source design unchanged');
    try {
        resolve_cover_pdf_for_prepend(['_runtime_svg' => $dir . '/missing-runtime.svg', 'output_png' => 'photo.png'], $dir);
        throw new LogicException('A missing current cover was replaced by a stale fallback.');
    } catch (RuntimeException $error) {
        checkVector(str_contains($error->getMessage(), 'current cover'),
            'a missing runtime cover cannot silently fall back to an old asset');
    }
    $runtimeBlockStart = strpos($source, "if (isset(\$_POST['runtime_cover_patches'])) {");
    $runtimeBlockEnd = strpos($source, '$coverBackHtmlSvg = null;', $runtimeBlockStart);
    if ($runtimeBlockStart === false || $runtimeBlockEnd === false) throw new RuntimeException('Runtime cover staging is missing.');
    $conversionSource = $source;
    $previousPost = $_POST;
    $coverMeta = ['enabled' => true, 'output_svg' => 'cover/runtime-source.svg'];
    $coverBack = ['output_svg' => 'cover/runtime-source.svg'];
    $originalInputPath = $dir . '/document.Rmd';
    $outputFileExtension = 'pdf';
    $response = ['success' => false, 'message' => ''];
    $_POST['runtime_cover_patches'] = json_encode(['front' => $patches, 'back' => $patches], JSON_THROW_ON_ERROR);
    try {
        eval(substr($conversionSource, $runtimeBlockStart, $runtimeBlockEnd - $runtimeBlockStart));
        $source = $conversionSource;
        $stagingDir = dirname($coverMeta['_runtime_svg']);
        checkVector(is_file($coverMeta['_runtime_svg']) && is_file($coverBack['_runtime_svg'])
            && (fileperms($stagingDir) & 0777) === 0700 && dirname($coverBack['_runtime_svg']) === $stagingDir,
            'conversion stages both cover sides in a private directory');
        checkVector(str_contains(file_get_contents($coverMeta['_runtime_svg']), 'Second association'),
            'conversion stages the validated current-profile text');
    } finally {
        $source = $conversionSource;
        $_POST = $previousPost;
        if (isset($coverMeta['_runtime_svg']) && is_file($coverMeta['_runtime_svg'])) unlink($coverMeta['_runtime_svg']);
        if (isset($coverBack['_runtime_svg']) && is_file($coverBack['_runtime_svg'])) unlink($coverBack['_runtime_svg']);
        if (isset($stagingDir) && is_dir($stagingDir)) rmdir($stagingDir);
        $coverBack = null;
    }
    $wordBlockStart = strpos($source, "if (\$outputFileExtension === 'docx') {", strpos($source, '// Sanitize DOCX XML'));
    $wordBlockEnd = strpos($source, '            //} else {', $wordBlockStart);
    if ($wordBlockStart === false || $wordBlockEnd === false) throw new RuntimeException('Word cover processing is missing.');
    file_put_contents($dir . '/word-runtime.md', "Body text\n");
    foreach (['First association', 'Second association', null] as $profile) {
        runVectorCommand(['pandoc', $dir . '/word-runtime.md', '-o', $dir . '/word-runtime.docx']);
        $profileText = $profile ?? 'Third association';
        $patches = ['sha256' => hash('sha256', $runtimeSource), 'patches' => [[
            'path' => [0, 0],
            'text_svg' => '<text xmlns="http://www.w3.org/2000/svg" font-size="30">'
                . '<tspan x="30" y="80">' . $profileText . '</tspan></text>'
        ]]];
        $coverMeta = ['enabled' => true, 'output_svg' => 'cover/runtime-source.svg', 'output_png' => 'photo.png'];
        $coverBack = null;
        $originalInputPath = $dir . '/document.Rmd';
        $outputFileExtension = 'docx';
        $response = ['success' => false, 'message' => ''];
        $_POST['runtime_cover_patches'] = json_encode(['front' => $patches], JSON_THROW_ON_ERROR);
        $stage = null;
        try {
            eval(substr($conversionSource, $runtimeBlockStart, $runtimeBlockEnd - $runtimeBlockStart));
            $source = $conversionSource;
            $stage = dirname($coverMeta['_runtime_svg']);
            $expectedRaster = file_get_contents($runtimeDocxCoverRaster['path']);
            if ($profile === null) unlink($runtimeDocxCoverRaster['path']);
            $actualOutputPath = $dir . '/word-runtime.docx';
            $markdown_path_file = $originalInputPath;
            $docxCoverPrependedInSource = false;
            eval(substr($source, $wordBlockStart, $wordBlockEnd - $wordBlockStart));
            checkVector($runtimeDocxCoverInserted === ($profile !== null),
                $profile === null ? 'missing staged Word raster cannot fall back to old cover artwork'
                    : 'Word cover processing inserts the current profile');
            if ($profile === null) {
                $failureStart = strpos($source, "if (\$outputFileExtension === 'docx' && isset(\$coverMeta['_runtime_svg'])", $wordBlockEnd);
                $failureEnd = strpos($source, '        if ($coverOnlyPdf) {', $failureStart);
                if ($failureStart === false || $failureEnd === false) throw new RuntimeException('Word failure handling is missing.');
                $response = ['success' => true, 'message' => ''];
                eval(substr($source, $failureStart, $failureEnd - $failureStart));
                checkVector(!$response['success'] && str_contains($response['message'], 'current Word cover'),
                    'Word reports an explicit failure when current artwork cannot be inserted');
            }
            $word = new ZipArchive();
            if ($word->open($actualOutputPath) !== true) throw new RuntimeException('Cannot open Word test output.');
            try {
                if ($profile !== null) {
                    $vector = $word->getFromName('word/media/cover_prepend.svg');
                    $raster = $word->getFromName('word/media/cover_prepend.' . $runtimeDocxCoverRaster['ext']);
                    checkVector(is_string($vector) && str_contains($vector, $profile)
                        && !str_contains($vector, 'Previous association') && $raster === $expectedRaster,
                        'Word embeds the current vector and matching raster fallback');
                } else {
                    checkVector($word->getFromName('word/media/cover_prepend.svg') === false
                        && $word->getFromName('word/media/cover_prepend.png') === false,
                        'failed Word cover processing does not embed stale fallback assets');
                }
            } finally {
                $word->close();
            }
        } finally {
            $_POST = $previousPost;
            if ($stage) {
                foreach (['front.svg', 'front.png', 'front.jpg'] as $name) {
                    if (is_file($stage . '/' . $name)) unlink($stage . '/' . $name);
                }
                if (is_dir($stage)) rmdir($stage);
            }
            unset($runtimeDocxCoverRaster);
        }
    }
    write_cover_pages_pdf(['_runtime_svg' => $dir . '/runtime-0.svg'],
        ['_runtime_svg' => $dir . '/runtime-1.svg', 'output_svg' => 'cover/old-back.svg'],
        $dir, null, $dir . '/runtime-pages.pdf');
    $runtimePagesText = runVectorCommand(['pdftotext', $dir . '/runtime-pages.pdf', '-']);
    checkVector(str_contains($runtimePagesText, 'First association') && str_contains($runtimePagesText, 'Second association'),
        'front and back assembly uses both staged designs');
    $userDoc = $dir . '/docs_factory/userfiles/123/documents/Guide';
    mkdir($userDoc . '/cover', 0700, true);
    file_put_contents($userDoc . '/cover/Business cards.svg', $svg);
    $authorUrl = 'https://old-host/docs_factory/authorfiles/1/templates/Business_Cards/cover/Business%20cards.svg';
    checkVector(resolve_cover_path($authorUrl, $userDoc) === realpath($userDoc . '/cover/Business cards.svg'),
        'copied cover URL resolves to the current document, not the author artwork');
    checkVector(resolve_cover_path_for_html($authorUrl, $userDoc) === realpath($userDoc . '/cover/Business cards.svg'),
        'HTML uses the same document-local cover resolution');
    $authorLibraryUrl = 'https://old-host/docs_factory/authorfiles/1/cover_templates/Business%20cards.svg';
    checkVector(resolve_cover_path($authorLibraryUrl, $userDoc) === realpath($userDoc . '/cover/Business cards.svg'),
        'author cover-template URLs use the document-local copy');
    $proxyUrl = 'https://old-host/docs_factory/utilities/file_functions.php?action=getFile&path=' .
        rawurlencode('docs_factory/authorfiles/1/templates/Business_Cards/cover/Business cards.svg');
    checkVector(resolve_cover_path($proxyUrl, $userDoc) === realpath($userDoc . '/cover/Business cards.svg'),
        'proxied author cover URL also resolves to the current document');
    mkdir($userDoc . '/images-md');
    copy($dir . '/photo.png', $userDoc . '/images-md/meadow.png');
    $authorPhotoUrl = 'https://old-host/docs_factory/authorfiles/1/templates/Guide/images-md/meadow.png';
    checkVector(resolve_cover_path($authorPhotoUrl, $userDoc) === realpath($userDoc . '/images-md/meadow.png'),
        'copied cover photo resolves to the current document');
    $photoSvg = str_replace('../photo.png', $authorPhotoUrl, $svg);
    file_put_contents($userDoc . '/cover/photo.svg', $photoSvg);
    $preparedPhoto = prepare_cover_svg($userDoc . '/cover/photo.svg', $userDoc, $authorPhotoUrl);
    checkVector(str_contains($preparedPhoto, base64_encode(file_get_contents($userDoc . '/images-md/meadow.png'))),
        'published cover embeds the copied document photo');
    unlink($userDoc . '/images-md/meadow.png');
    checkVector(resolve_cover_path($authorPhotoUrl, $userDoc) === null &&
        prepare_cover_svg($userDoc . '/cover/photo.svg', $userDoc, $authorPhotoUrl) === null,
        'missing copied photo cannot fall back to author artwork');
    unlink($userDoc . '/cover/photo.svg');
    rmdir($userDoc . '/images-md');
    unlink($userDoc . '/cover/Business cards.svg');
    checkVector(resolve_cover_path($authorUrl, $userDoc) === null,
        'missing document cover cannot fall back to another user or author');
    checkVector(resolve_cover_path($authorLibraryUrl, $userDoc) === null,
        'missing document cover cannot fall back to an author cover template');
    file_put_contents($userDoc . '/cover/other.svg', $svg);
    checkVector(resolve_cover_svg(['output_svg' => $authorUrl, 'template' => 'other.svg'], $userDoc) === null,
        'missing saved document SVG cannot silently switch to a different template');
    $authorTemplate = $dir . '/docs_factory/authorfiles/1/templates/Guide';
    mkdir($authorTemplate . '/cover', 0700, true);
    mkdir($authorTemplate . '/images-md');
    copy($dir . '/photo.png', $authorTemplate . '/images-md/kit case.png');
    $modeRootUrl = 'https://host/docs_factory/utilities/file_functions.php?action=getFile&amp;assn_ID=1&amp;path=Guide%2Fimages-md%2Fkit+case.png&amp;hoa_mode=author';
    file_put_contents($authorTemplate . '/cover/front.svg', str_replace('../photo.png', $modeRootUrl, $svg));
    $preparedModeRoot = prepare_cover_svg($authorTemplate . '/cover/front.svg', $authorTemplate);
    checkVector(is_string($preparedModeRoot) && str_contains($preparedModeRoot, base64_encode(file_get_contents($authorTemplate . '/images-md/kit case.png'))),
        'file_functions image paths relative to the author templates root are embedded');
    file_put_contents($authorTemplate . '/cover/front.svg', str_replace('../photo.png',
        str_replace('Guide%2Fimages-md%2Fkit+case.png', '..%2F..%2F..%2F..%2Fphoto.png', $modeRootUrl), $svg));
    checkVector(prepare_cover_svg($authorTemplate . '/cover/front.svg', $authorTemplate) === null,
        'file_functions image paths cannot escape the author templates root');
    unlink($authorTemplate . '/cover/front.svg');
    unlink($authorTemplate . '/images-md/kit case.png');
    foreach (['1/templates/Guide/cover', '1/templates/Guide/images-md', '1/templates/Guide', '1/templates', '1', ''] as $folder) {
        rmdir(rtrim($dir . '/docs_factory/authorfiles/' . $folder, '/'));
    }
    $coverOnlyPath = $dir . '/Cover only.pdf';
    file_put_contents($coverOnlyPath, 'stale output');
    write_cover_only_pdf($meta, $dir, $coverOnlyPath);
    checkVector(str_contains(runVectorCommand(['pdftotext', $coverOnlyPath, '-']), 'VECTOR COVER TEST'), 'cover-only PDF replaces stale output with selectable cover text');
    checkVector((bool)preg_match('/Pages:\s+1\b/', runVectorCommand(['pdfinfo', $coverOnlyPath])), 'cover-only PDF has exactly one page, with no blank body page');
    checkVector((bool)preg_match('/image\s+50\s+50/', runVectorCommand(['pdfimages', '-list', $coverOnlyPath])), 'cover-only PDF retains its linked photo');
    $dispatchStart = strpos($source, "if (\$coverOnlyPdf) {\n        try {");
    $dispatchEnd = strpos($source, 'chdir($original_dir);', $dispatchStart);
    $dispatch = substr($source, $dispatchStart, $dispatchEnd - $dispatchStart);
    $originalInputPath = $markdown_path_file = $dir . '/Cover only.Rmd';
    $coverOnlyPdf = true;
    $coverMeta = $meta;
    $exec_output = [];
    $return_var = -1;
    $command = 'this-command-must-not-be-executed-for-a-cover-only-pdf';
    eval($dispatch);
    checkVector($return_var === 0 && count($exec_output) === 1, 'cover-only dispatch succeeds without invoking R or LaTeX');
    checkVector((bool)preg_match('/Pages:\s+1\b/', runVectorCommand(['pdfinfo', $coverOnlyPath])), 'actual conversion dispatch writes a single-page output');
    $coverMeta = [];
    eval($dispatch);
    checkVector($return_var === 1 && str_contains($coverOnlyError, 'enabled cover could not be loaded'), 'cover-only dispatch reports failure even when old output exists');
    $coverOnlyPdf = false;
    $command = "printf 'NORMAL_RENDER'";
    $exec_output = [];
    eval($dispatch);
    checkVector($return_var === 0 && $exec_output === ['NORMAL_RENDER'], 'ordinary document dispatch still runs its rendering command');
    $coverOnlyPdf = true;
    $markdown_path_file = $originalInputPath = $dir . '/Customized_Cover only.Rmd';
    $needsTemporaryFile = true;
    $temporaryFile = null;
    $outputFileExtension = 'pdf';
    $return_var = 0;
    $response = [];
    $engine = 'rmarkdown';
    $mappingStart = strpos($source, '// Handle temporary file output mapping');
    $mappingEnd = strpos($source, "if (\$engine === 'rmarkdown')", $mappingStart);
    eval(substr($source, $mappingStart, $mappingEnd - $mappingStart));
    checkVector($actualOutputFileName === 'Customized_Cover only.pdf',
        'cover-only output mapping reports the file actually written even with temporary-file state');
    checkVector($actualOutputPath === $dir . '/Customized_Cover only.pdf',
        'cover-only output verification cannot accept an older final-named PDF');
    $outputFileExtension = 'pdf';
    $markdown_path_file = $dir . '/Cover only.Rmd';
    $baseNameWithSpaces = 'Cover only';
    $baseNameWithHyphens = 'Cover-only';
    $actualOutputFileName = 'Cover only.pdf';
    $actualOutputPath = $coverOnlyPath;
    $coverBytes = file_get_contents($coverOnlyPath);
    file_put_contents($dir . '/palette_Cover only.pdf', 'stale palette output');
    file_put_contents($dir . '/Cover-only.pdf', 'stale hyphenated output');
    $renameStart = strpos($source, '$desiredOutputPath = dirname($markdown_path_file)');
    $renameEnd = strpos($source, '// Prepend cover PDF when requested', $renameStart);
    eval(substr($source, $renameStart, $renameEnd - $renameStart));
    checkVector(file_get_contents($coverOnlyPath) === $coverBytes, 'stale palette and hyphenated outputs cannot replace a cover-only PDF');
    $coverOnlyPdf = false;
    $coverBack = null;
    $markdown_path_file = $dir . '/Expected.Rmd';
    $baseNameWithSpaces = $baseNameWithHyphens = 'Expected';
    $actualOutputFileName = 'Expected.pdf';
    $actualOutputPath = $dir . '/Expected.pdf';
    file_put_contents($dir . '/palette_Other.pdf', 'Another publication');
    eval(substr($source, $renameStart, $renameEnd - $renameStart));
    checkVector(!file_exists($actualOutputPath) && file_get_contents($dir . '/palette_Other.pdf') === 'Another publication',
        'another publication palette output cannot be selected as the current result');
    $failureReported = false;
    try {
        write_cover_only_pdf([], $dir, $coverOnlyPath);
    } catch (RuntimeException $e) {
        $failureReported = str_contains($e->getMessage(), 'enabled cover could not be loaded');
    }
    checkVector($failureReported, 'missing cover reports an actionable failure rather than using stale output');
    checkVector(file_get_contents($coverOnlyPath) === $coverBytes, 'failed cover resolution does not damage existing output');
    $prepared = prepare_cover_svg($dir . '/cover/saved.svg', $dir);
    checkVector(str_contains($prepared, 'data:image/png;base64,'), 'SVG linked photos become embedded data');
    checkVector(!str_contains($prepared, '../photo.png'), 'embedded SVG needs no external photo file');
    checkVector(file_get_contents($dir . '/cover/saved.svg') === $svg, 'source SVG stays unchanged');
    $htmlSource = resolve_cover_svg_for_html($meta, $dir);
    checkVector(str_starts_with($htmlSource, 'data:image/svg+xml;base64,'), 'HTML uses an embedded SVG even when a raster asset exists');
    $htmlSvg = base64_decode(substr($htmlSource, strlen('data:image/svg+xml;base64,')), true);
    checkVector($htmlSvg === $prepared, 'HTML embeds vector artwork with its linked photo included');
    checkVector(resolve_cover_svg_for_html(['template' => 'saved.svg'], $dir) === $htmlSource, 'HTML supports template-local SVG');
    $fontSvg = str_replace('<text x="30"', '<text font-family="Cormorant SC" font-weight="600" x="30"', $svg);
    file_put_contents($dir . '/cover/fonts.svg', $fontSvg);
    $fontHtmlSource = resolve_cover_svg_for_html(['output_svg' => 'cover/fonts.svg'], $dir);
    $fontHtmlSvg = base64_decode(substr($fontHtmlSource, strlen('data:image/svg+xml;base64,')), true);
    checkVector(str_contains($fontHtmlSvg, 'hoakit-embedded-cover-fonts')
        && str_contains($fontHtmlSvg, "font-family:'Cormorant SC';font-weight:600"),
        'HTML SVG embeds the requested cover font family and weight');
    preg_match('/data:font\\/ttf;base64,([A-Za-z0-9+\\/=]+)/', $fontHtmlSvg, $fontMatch);
    checkVector(base64_decode($fontMatch[1], true) === file_get_contents(APP_ROOT . '/docker/fonts/CormorantSC/CormorantSC-SemiBold.ttf'),
        'HTML cover contains actual bundled font bytes, not an external font link');
    checkVector(file_get_contents($dir . '/cover/fonts.svg') === $fontSvg, 'HTML font embedding does not modify saved cover artwork');
    foreach ([
        '<text style="font-family:CormorantSC-SemiBold, &quot;Cormorant SC&quot;;font-weight:600"><tspan>DIRECTOR’S BINDER</tspan></text>',
        '<g style="font-family: &quot;Cormorant SC&quot;;font-weight:600"><text><tspan>DIRECTOR’S BINDER</tspan></text></g>',
        '<text font-family="Poppins" font-weight="400" style="font-family:Cormorant SC;font-weight:600 !important"><tspan>DIRECTOR’S BINDER</tspan></text>',
        '<text><tspan style="font-family:Cormorant SC;font-weight:600">DIRECTOR’S BINDER</tspan></text>',
    ] as $styledText) {
        $styledSvg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 612 792">' . $styledText . '</svg>';
        file_put_contents($dir . '/cover/fonts.svg', $styledSvg);
        $styledSource = resolve_cover_svg_for_html(['output_svg' => 'cover/fonts.svg'], $dir);
        $styledXml = base64_decode(substr($styledSource, strlen('data:image/svg+xml;base64,')), true);
        checkVector(str_contains($styledXml, "font-family:'Cormorant SC';font-weight:600")
            && str_contains($styledXml, base64_encode(file_get_contents(APP_ROOT . '/docker/fonts/CormorantSC/CormorantSC-SemiBold.ttf'))),
            'Illustrator font lists, inline precedence, inherited text, and tspan styles embed the actual semibold face');
        checkVector(substr_count($styledXml, "font-family:'Cormorant SC';font-weight:600") === 1,
            'inherited text runs reuse one embedded font face');
        checkVector(file_get_contents($dir . '/cover/fonts.svg') === $styledSvg,
            'styled artwork is unchanged by HTML publishing');
    }
    foreach ([
        ['Poppins', '400', 'italic', 'Poppins/Poppins-Italic.ttf'],
        ['Oswald', '600', 'normal', 'Oswald/Oswald-VariableFont_wght.ttf'],
        ['Cormorant SC', '600', 'italic', 'CormorantSC/CormorantSC-SemiBold.ttf'],
    ] as [$family, $weight, $style, $fontFile]) {
        $variantSvg = str_replace('<text x="30"', '<text font-family="' . $family . '" font-weight="'
            . $weight . '" font-style="' . $style . '" x="30"', $svg);
        file_put_contents($dir . '/cover/fonts.svg', $variantSvg);
        $variantSource = resolve_cover_svg_for_html(['output_svg' => 'cover/fonts.svg'], $dir);
        $variantXml = base64_decode(substr($variantSource, strlen('data:image/svg+xml;base64,')), true);
        checkVector(str_contains($variantXml, base64_encode(file_get_contents(APP_ROOT . '/docker/fonts/' . $fontFile))),
            $family . ' HTML embeds the correct italic, variable, or synthesized-italic font source');
    }
    $htmlStart = strpos($source, '// Prepend cover (HTML only)');
    $htmlEnd = strpos($source, '// Find where to insert content', $htmlStart);
    $injectHtmlCover = substr($source, $htmlStart, $htmlEnd - $htmlStart);
    $format = 'html_document';
    $markdown_path_file = $dir . '/body.md';
    $coverMeta = $meta + ['enabled' => true, 'output_jpg' => null];
    $outputFileExtension = 'html';
    $coverBackHtmlSvg = null;
    $markdownContent = '';
    $preflightStart = strpos($source, '$coverOnlyHtml =');
    $preflightEnd = strpos($source, '$coverPagesFinalPath =', $preflightStart);
    $htmlPreflight = substr($source, $preflightStart, $preflightEnd - $preflightStart);
    eval($htmlPreflight);
    checkVector($coverOnlyHtml && $coverOnlyHtmlSvg === $htmlSource, 'empty HTML body validates and reuses embedded cover artwork');
    $childCode = 'define("APP_ROOT", ' . var_export(APP_ROOT, true) . ');'
        . 'require_once ' . var_export(dirname(__DIR__) . '/utilities/publications_manifest.php', true) . ';'
        . $helperCode . 'function cover_log($message) { fwrite(STDERR, $message); }'
        . '$outputFileExtension = "html"; $coverBackHtmlSvg = null; $markdownContent = ""; $response = ["success" => false];'
        . '$coverMeta = ["enabled" => true, "output_svg" => "missing.svg", "output_jpg" => null, "output_png" => null];'
        . '$markdown_path_file = ' . var_export($markdown_path_file, true) . ';' . $htmlPreflight;
    $missingHtml = json_decode(runVectorCommand([PHP_BINARY, '-r', $childCode]), true, 512, JSON_THROW_ON_ERROR);
    checkVector(!$missingHtml['success'] && str_contains($missingHtml['message'], 'save the cover in Cover Builder'),
        'missing artwork returns an actionable HTML failure before rendering');
    file_put_contents($markdown_path_file, '');
    runVectorCommand(['R', '--vanilla', '--slave', '-e',
        'Sys.setenv(RSTUDIO_PANDOC=dirname(Sys.which("pandoc"))); rmarkdown::render('
        . json_encode($markdown_path_file, JSON_UNESCAPED_SLASHES) . ', output_format="html_document", quiet=TRUE)']);
    $htmlContent = file_get_contents($dir . '/body.html');
    eval($injectHtmlCover);
    checkVector(str_contains($htmlContent, 'src="data:image/svg+xml;base64,')
        && substr_count($htmlContent, 'id="cover-page"') === 1,
        'real RMarkdown empty-body HTML receives exactly one saved cover');
    $coverOnlyHtml = false;
    $htmlContent = '<html><body><p>Body text</p></body></html>';
    eval($injectHtmlCover);
    checkVector(str_contains($htmlContent, 'src="data:image/svg+xml;base64,'), 'actual HTML injection chooses SVG over PNG');
    checkVector(substr_count($htmlContent, 'id="cover-page"') === 1, 'HTML has one cover');
    eval($injectHtmlCover);
    checkVector(substr_count($htmlContent, 'id="cover-page"') === 1, 'HTML injection does not duplicate an existing cover');
    $coverMeta['output_svg'] = 'missing.svg';
    $htmlContent = '<html><body><p>Body text</p></body></html>';
    eval($injectHtmlCover);
    checkVector(str_contains($htmlContent, 'src="photo.png"'), 'actual HTML injection falls back to PNG');
    $coverMeta['enabled'] = false;
    $htmlContent = '<html><body><p>Body text</p></body></html>';
    eval($injectHtmlCover);
    checkVector(!str_contains($htmlContent, 'cover-page'), 'disabled HTML cover stays disabled');

    $pdf = resolve_cover_pdf_for_prepend($meta, $dir);
    checkVector($pdf !== null && $pdf['is_temp'], 'SVG cover converts to PDF');
    $temporaryAssets[] = $pdf['path'];
    $text = runVectorCommand(['pdftotext', $pdf['path'], '-']);
    checkVector(str_contains($text, 'VECTOR COVER TEST'), 'PDF retains selectable vector text rather than a full-page bitmap');
    $images = runVectorCommand(['pdfimages', '-list', $pdf['path']]);
    checkVector((bool)preg_match('/image\s+50\s+50/', $images), 'linked photo survives SVG-to-PDF conversion');
    checkVector(str_contains(implode("\n", $logs), 'PDF cover selected: ' . $dir . '/cover/saved.svg'), 'SVG wins when raster cover also exists');
    $size = runVectorCommand(['pdfinfo', $pdf['path']]);
    checkVector((bool) preg_match('/Page size:\s+612 x 792 pts/', $size), 'unitless Letter cover viewBox is rendered in points');
    file_put_contents($dir . '/cover/back.svg', str_replace('VECTOR COVER TEST', 'BACK COVER TEST', $svg));
    file_put_contents($dir . '/body.md', "---\ntitle: Body\nbook: true\npapersize: Letter\n---\n\nBody text.\n");
    runVectorCommand(['pandoc', $dir . '/body.md', '--pdf-engine=pdflatex',
        '--template=' . dirname(__DIR__) . '/gendocs/templates/eisvogel.latex', '-o', $dir . '/body.pdf']);
    write_cover_pages_pdf($meta, ['output_svg' => 'cover/back.svg'], $dir, $dir . '/body.pdf', $dir . '/assembled.pdf');
    $info = runVectorCommand(['pdfinfo', '-f', '1', '-l', '3', $dir . '/assembled.pdf']);
    checkVector(preg_match_all('/Page\s+\d+\s+size:\s+612 x 792 pts/', $info) === 3,
        'assembled front, back, and Letter body retain matching physical page sizes');
    $singleBody = $dir . '/single-body.pdf';
    copy($dir . '/body.pdf', $singleBody);
    checkVector(merge_cover_pdf($pdf['path'], $singleBody), 'single-cover PDF assembly succeeds');
    $info = runVectorCommand(['pdfinfo', '-f', '1', '-l', '2', $singleBody]);
    checkVector(preg_match_all('/Page\s+\d+\s+size:\s+612 x 792 pts/', $info) === 2,
        'single cover and Letter body retain matching physical page sizes');
    foreach ([
        ['viewBox="0 0 595.3 841.9"', 595.3, 841.9],
        ['width="612px" height="100%" viewBox="0 0 595.3 841.9"', 595.3, 841.9],
        ['width="5in" height="7in" viewBox="0 0 500 700"', 360, 504],
        ['width="5in" height="7in"', 360, 504],
    ] as [$attributes, $width, $height]) {
        $asset = $dir . '/cover/sized.svg';
        file_put_contents($asset, '<svg xmlns="http://www.w3.org/2000/svg" ' . $attributes
            . '><text x="20" y="40">SIZED COVER</text></svg>');
        $converted = convert_cover_asset_to_pdf($asset);
        checkVector($converted !== null, 'non-Letter cover converts');
        $temporaryAssets[] = $converted['path'];
        $info = runVectorCommand(['pdfinfo', $converted['path']]);
        checkVector((bool) preg_match('/Page size:\s+' . preg_quote((string) $width, '/') . ' x '
            . preg_quote((string) $height, '/') . ' pts/', $info),
            'non-Letter cover preserves its viewBox or physical dimensions');
    }
    foreach ([
        'width="100" height="100"',
        'width="8in" height="100" viewBox="0 0 612 792"',
        'width="8in" viewBox="0 0 612 792"',
        'width="0pt" height="9in" viewBox="0 0 612 792"',
        'width="-1" height="100" viewBox="0 0 612 792"',
        'width="garbage" height="100" viewBox="0 0 612 792"',
        'width="1e309in" height="9in" viewBox="0 0 612 792"',
        'viewBox="1e309 0 612 792"',
        'viewBox="0 0 0 792"',
    ] as $attributes) {
        file_put_contents($dir . '/cover/sized.svg', '<svg xmlns="http://www.w3.org/2000/svg" ' . $attributes . '/>');
        $rejected = false;
        try {
            convert_cover_asset_to_pdf($dir . '/cover/sized.svg');
        } catch (RuntimeException $error) {
            $rejected = str_contains($error->getMessage(), 'Cover SVG');
        }
        checkVector($rejected, 'invalid or ambiguous SVG dimensions are rejected: ' . $attributes);
    }
    $custom = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 595.3 841.9"><text x="20" y="40">CUSTOM</text></svg>';
    file_put_contents($dir . '/cover/sized.svg', $custom);
    file_put_contents($dir . '/cover/back.svg', $custom);
    write_cover_pages_pdf(['output_svg' => 'cover/sized.svg'], ['output_svg' => 'cover/back.svg'],
        $dir, $dir . '/body.pdf', $dir . '/assembled.pdf');
    $info = runVectorCommand(['pdfinfo', '-f', '1', '-l', '3', $dir . '/assembled.pdf']);
    checkVector(preg_match_all('/Page\s+[12]\s+size:\s+595\.3 x 841\.9 pts/', $info) === 2
        && (bool) preg_match('/Page\s+3\s+size:\s+612 x 792 pts/', $info),
        'assembly preserves non-Letter cover pages and the separate Letter body');
    $png = rasterize_cover_svg_for_docx($dir . '/cover/saved.svg', $dir);
    checkVector($png !== null, 'Word compatibility fallback renders from the same SVG');
    $temporaryAssets[] = $png['path'];

    // Start with a real Pandoc DOCX and attach the vector extension to its image.
    file_put_contents($dir . '/body.md', "![](" . $png['path'] . ")\n\nBody text\n");
    runVectorCommand(['pandoc', $dir . '/body.md', '-o', $dir . '/body.docx']);
    $zip = new ZipArchive();
    checkVector($zip->open($dir . '/body.docx') === true, 'real Word package opens');
    $rels = new DOMDocument();
    $rels->loadXML($zip->getFromName('word/_rels/document.xml.rels'));
    $contentTypes = new DOMDocument();
    checkVector($contentTypes->loadXML($zip->getFromName('[Content_Types].xml')), 'Word content types load');
    $ctXPath = new DOMXPath($contentTypes);
    $ctXPath->registerNamespace('ct', 'http://schemas.openxmlformats.org/package/2006/content-types');
    $pngType = $ctXPath->query('/ct:Types/ct:Default[@Extension="png"]')->item(0);
    if ($pngType !== null) {
        $pngType->parentNode->removeChild($pngType);
    }
    $replacement = $contentTypes->createElementNS('http://schemas.openxmlformats.org/package/2006/content-types', 'Default');
    $replacement->setAttribute('Extension', 'png');
    $replacement->setAttribute('ContentType', 'image/png');
    $contentTypes->documentElement->appendChild($replacement);
    $documentXml = embed_cover_svg_in_docx($zip, $rels, $contentTypes, $zip->getFromName('word/document.xml'), $prepared);
    $zip->addFromString('word/document.xml', $documentXml);
    $zip->addFromString('word/_rels/document.xml.rels', $rels->saveXML());
    $zip->close();
    $zip->open($dir . '/body.docx');
    $doc = new DOMDocument();
    checkVector($doc->loadXML($zip->getFromName('word/document.xml')), 'DOCX drawing XML remains valid');
    $xp = new DOMXPath($doc);
    $xp->registerNamespace('a', 'http://schemas.openxmlformats.org/drawingml/2006/main');
    $xp->registerNamespace('asvg', 'http://schemas.microsoft.com/office/drawing/2016/SVG/main');
    $xp->registerNamespace('r', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships');
    checkVector($xp->query('//a:blip/asvg:svgBlip')->length === 0, 'SVG extension is not a direct blip child');
    $vectorNode = $xp->query('//a:blip/a:extLst/a:ext/asvg:svgBlip')->item(0);
    checkVector($vectorNode !== null, 'Word SVG extension is present');
    $svgRid = $vectorNode->getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'embed');
    $rx = new DOMXPath($rels);
    $rx->registerNamespace('pr', 'http://schemas.openxmlformats.org/package/2006/relationships');
    $rel = $rx->query('/pr:Relationships/pr:Relationship[@Id="' . $svgRid . '"]')->item(0);
    checkVector($zip->getFromName('word/' . $rel->getAttribute('Target')) === $prepared, 'SVG relationship targets embedded vector artwork');
    $rasterRid = $xp->query('//a:blip')->item(0)->getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'embed');
    checkVector($rx->query('/pr:Relationships/pr:Relationship[@Id="' . $rasterRid . '"]')->length === 1, 'legacy raster fallback relationship remains');
    checkVector(str_contains($zip->getFromName('[Content_Types].xml'), 'image/svg+xml'), 'SVG content type registered');
    $savedTypes = new DOMDocument();
    checkVector($savedTypes->loadXML($zip->getFromName('[Content_Types].xml')), 'updated Word content types remain valid');
    $savedXPath = new DOMXPath($savedTypes);
    $savedXPath->registerNamespace('ct', 'http://schemas.openxmlformats.org/package/2006/content-types');
    checkVector($savedXPath->query('/ct:Types/ct:Default[@Extension="png" and @ContentType="image/png"]')->length === 1,
        'new raster content type is preserved alongside SVG');
    $zip->close();

    file_put_contents($dir . '/cover/broken.svg', str_replace('../photo.png', 'missing.png', $svg));
    checkVector(prepare_cover_svg($dir . '/cover/broken.svg', $dir) === null, 'missing photo is reported instead of exporting incomplete vector artwork');
    checkVector(resolve_cover_svg_for_html(['output_svg' => 'cover/broken.svg'], $dir) === null, 'HTML permits raster fallback when SVG has missing photos');
    checkVector(resolve_cover_svg_for_html(['output_svg' => 'missing.svg'], $dir) === null, 'HTML permits raster fallback when SVG is absent');
    checkVector(resolve_cover_svg(['output_svg' => 'missing.svg', 'template' => 'saved.svg'], $dir) === $dir . '/cover/saved.svg', 'template-local SVG is a fallback');
    $fallback = resolve_cover_pdf_for_prepend(['output_svg' => 'missing.svg', 'output_pdf' => $pdf['path']], $dir);
    checkVector($fallback['path'] === $pdf['path'] && !$fallback['is_temp'], 'saved PDF remains available when SVG is absent');
} finally {
    foreach ($temporaryAssets as $asset) {
        if (is_file($asset)) unlink($asset);
    }
    foreach (['cover/saved.svg', 'cover/fonts.svg', 'cover/broken.svg', 'cover/back.svg', 'cover/sized.svg', 'cover/runtime-source.svg',
        'docs_factory/userfiles/123/documents/Guide/cover/Business cards.svg',
        'docs_factory/userfiles/123/documents/Guide/cover/other.svg',
        'photo.png', 'photo.svg', 'body.md', 'body.docx', 'body.pdf', 'single-body.pdf', 'assembled.pdf',
        'body.html', 'Cover only.pdf', 'palette_Cover only.pdf', 'Cover-only.pdf',
        'runtime-0.svg', 'runtime-1.svg', 'runtime-0.pdf', 'runtime-1.pdf', 'runtime-pages.pdf',
        'word-runtime.md', 'word-runtime.docx', 'palette_Other.pdf'] as $file) {
        if (is_file($dir . '/' . $file)) unlink($dir . '/' . $file);
    }
    foreach (['docs_factory/userfiles/123/documents/Guide/cover', 'docs_factory/userfiles/123/documents/Guide',
        'docs_factory/userfiles/123/documents', 'docs_factory/userfiles/123', 'docs_factory/userfiles', 'docs_factory'] as $folder) {
        if (is_dir($dir . '/' . $folder)) rmdir($dir . '/' . $folder);
    }
    rmdir($dir . '/cover');
    rmdir($dir);
}
