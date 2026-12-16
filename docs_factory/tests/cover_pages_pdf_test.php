<?php

require dirname(__DIR__, 2) . '/vendor/autoload.php';

use HOAKit\CoverPages;

function checkPages(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
    echo "PASS $message\n";
}

function pagesCommand(array $arguments): string
{
    $process = proc_open($arguments, [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
    if (!is_resource($process)) throw new RuntimeException('Cannot start test tool.');
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    if (proc_close($process) !== 0) throw new RuntimeException($stderr);
    return $stdout;
}

function expectPagesFailure(callable $action, string $expected): void
{
    try {
        $action();
    } catch (RuntimeException $error) {
        checkPages(str_contains($error->getMessage(), $expected), 'reports ' . $expected);
        return;
    }
    throw new RuntimeException('Expected failure: ' . $expected);
}

function writeNavigationFixture(string $path): void
{
    $content = "BT /F1 24 Tf 30 700 Td (BODY PAGE) Tj ET\n";
    $objects = [
        '<< /Type /Catalog /Pages 2 0 R /Names << /Dests << /Names [(body-target) [3 0 R /XYZ null null null]] >> >> /Outlines 7 0 R >>',
        '<< /Type /Pages /Kids [3 0 R] /Count 1 /MediaBox [0 0 612 792] >>',
        '<< /Type /Page /Parent 2 0 R /Resources << /Font << /F1 5 0 R >> >> /Contents 4 0 R /Annots [6 0 R] >>',
        "<< /Length " . strlen($content) . " >>\nstream\n$content" . 'endstream',
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        '<< /Type /Annot /Subtype /Link /Rect [20 680 250 730] /A << /S /GoTo /D (body-target) >> >>',
        '<< /Type /Outlines /First 8 0 R /Last 8 0 R /Count 1 >>',
        '<< /Title (Body bookmark) /Parent 7 0 R /Dest (body-target) >>'
    ];
    $pdf = "%PDF-1.4\n";
    $offsets = [0];
    foreach ($objects as $index => $object) {
        $offsets[] = strlen($pdf);
        $pdf .= ($index + 1) . " 0 obj\n$object\nendobj\n";
    }
    $xref = strlen($pdf);
    $pdf .= "xref\n0 9\n0000000000 65535 f \n";
    foreach (array_slice($offsets, 1) as $offset) $pdf .= sprintf("%010d 00000 n \n", $offset);
    $pdf .= "trailer\n<< /Size 9 /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";
    file_put_contents($path, $pdf);
}

$valid = "cover_back_enabled: true\ncover_pages:\n  - id: back\n    output_svg: 'cover/back: graphic.svg'\n";
checkPages(CoverPages::readBack([$valid])['output_svg'] === 'cover/back: graphic.svg', 'real YAML parsing handles quoted filenames');
checkPages(CoverPages::readBack([str_replace('cover_back_enabled:', "'cover_back_enabled':", $valid)]) !== null,
    'quoted YAML keys cannot silently bypass enabled-back publishing');
checkPages(CoverPages::readBack(["cover_back_enabled: false\n", $valid]) === null, 'explicit front-matter false overrides companion true');
checkPages(CoverPages::readBack(["cover_enabled: false\n", $valid]) === null, 'disabled covers preserve front-only behavior');
checkPages(CoverPages::readBack(['old non-YAML legacy input']) === null, 'legacy publications without back settings retain their existing reader');
checkPages(CoverPages::readBack(["title: Test\n", $valid]) !== null, 'companion supplies missing back settings');
// Save Publication Properties writes companion YAML as a delimited block, with Windows or Unix line endings.
foreach (["---\n" . $valid . "\n---", "---\r\n" . str_replace("\n", "\r\n", $valid) . "\r\n---\r\n", "---\n" . $valid . "...\n"] as $delimited) {
    checkPages(CoverPages::readBack([$delimited])['output_svg'] === 'cover/back: graphic.svg',
        'companion YAML saved between --- markers is read as one document');
}
checkPages(CoverPages::readBack(["title: 'a --- b'\n" . $valid])['output_svg'] === 'cover/back: graphic.svg',
    'dashes inside values are not treated as markers');
expectPagesFailure(fn() => CoverPages::readBack(["cover_back_enabled: 'true'\n"]), 'true or false');
expectPagesFailure(fn() => CoverPages::readBack(["cover_back_enabled: true\n"]), 'no saved artwork');
expectPagesFailure(fn() => CoverPages::readBack(["cover_back_enabled: true\ncover_pages: {}\n"]), 'no saved artwork');
expectPagesFailure(fn() => CoverPages::readBack([$valid . "  - id: back\n    output_svg: another.svg\n"]), 'unique ID');
expectPagesFailure(fn() => CoverPages::readBack(["cover_back_enabled: true\ncover_pages: [broken\n"]), 'Cannot read publication cover settings');
expectPagesFailure(fn() => CoverPages::readBack(["cover_back_enabled: true\ncover_pages: []\n", $valid]), 'no saved artwork');

// Unused cover-back sets are removed once no publication YAML refers to them, however recent.
$pub = sys_get_temp_dir() . '/hoakit-prune-' . bin2hex(random_bytes(4));
mkdir("$pub/cover", 0777, true);
$kept = 'cover-back-11111111-1111-4111-8111-111111111111';
$other = 'cover-back-22222222-2222-4222-8222-222222222222';
$stale = 'cover-back-33333333-3333-4333-8333-333333333333';
$fresh = 'cover-back-44444444-4444-4444-8444-444444444444';
foreach ([$kept, $other, $stale, $fresh] as $set) {
    foreach (['svg', 'pdf', 'png', 'jpg'] as $ext) file_put_contents("$pub/cover/$set.$ext", 'x');
}
file_put_contents("$pub/cover/Binder spine front.svg", 'front');
foreach (glob("$pub/cover/$stale.*") as $file) touch($file, time() - 3600);
checkPages(CoverPages::pruneUnusedBackOutputs($pub) === [] && count(glob("$pub/cover/cover-back-*")) === 16,
    'nothing is removed from a folder without publication YAML');
file_put_contents("$pub/Pub_YAML.yaml", "---\r\ncover_pages:\r\n  - id: back\r\n    output_svg: cover/$kept.svg\r\n---");
file_put_contents("$pub/Variant_YAML.yaml", "cover_pages:\n  - id: back\n    output_pdf: cover/$other.pdf\n");
$removed = CoverPages::pruneUnusedBackOutputs($pub);
sort($removed);
checkPages($removed === ["$stale.jpg", "$stale.pdf", "$stale.png", "$stale.svg", "$fresh.jpg", "$fresh.pdf", "$fresh.png", "$fresh.svg"],
    'every unreferenced cover-back set is removed, old or just saved');
checkPages(count(glob("$pub/cover/$kept.*")) === 4 && count(glob("$pub/cover/$other.*")) === 4,
    'sets referenced by any YAML in the publication are kept');
checkPages(is_file("$pub/cover/Binder spine front.svg"), 'front cover files are never touched');
checkPages(CoverPages::pruneUnusedBackOutputs("$pub/missing") === [], 'a publication without a cover folder is left alone');
array_map('unlink', glob("$pub/cover/*"));
rmdir("$pub/cover");
array_map('unlink', glob("$pub/*"));
rmdir($pub);

$dir = sys_get_temp_dir() . '/cover-pages-pdf-' . bin2hex(random_bytes(8));
mkdir($dir);
try {
    foreach (['front' => 'FRONT GRAPHIC', 'back' => 'BACK GRAPHIC', 'small' => 'WRONG SIZE',
        'tolerated' => 'HALF POINT', 'outside' => 'OVER HALF POINT'] as $name => $text) {
        $width = ['small' => 500, 'tolerated' => 612.5, 'outside' => 612.6][$name] ?? 612;
        file_put_contents("$dir/$name.svg",
            '<svg xmlns="http://www.w3.org/2000/svg" width="' . $width . 'pt" height="792pt" viewBox="0 0 ' . $width . ' 792">'
            . '<rect width="100%" height="100%" fill="white"/><text x="30" y="80" font-size="24">' . $text . '</text></svg>');
        pagesCommand(['rsvg-convert', '-f', 'pdf', '-o', "$dir/$name.pdf", "$dir/$name.svg"]);
    }
    writeNavigationFixture("$dir/body.pdf");
    $front = "$dir/front.pdf";
    $back = "$dir/back.pdf";
    $output = "$dir/output.pdf";
    file_put_contents($output, 'previous published PDF');
    CoverPages::assemble($front, $back, null, $output);
    checkPages(trim(pagesCommand(['qpdf', '--show-npages', $output])) === '2', 'cover-only PDF has exactly two graphic pages, with no blank body');
    $text = pagesCommand(['pdftotext', $output, '-']);
    checkPages(strpos($text, 'FRONT GRAPHIC') < strpos($text, 'BACK GRAPHIC'), 'front precedes back and both retain selectable text');
    $bodyBytes = file_get_contents("$dir/body.pdf");
    CoverPages::assemble($front, $back, "$dir/body.pdf", $output);
    checkPages(trim(pagesCommand(['qpdf', '--show-npages', $output])) === '3', 'body follows both graphic pages');
    $text = pagesCommand(['pdftotext', $output, '-']);
    checkPages(strpos($text, 'FRONT GRAPHIC') < strpos($text, 'BACK GRAPHIC')
        && strpos($text, 'BACK GRAPHIC') < strpos($text, 'BODY PAGE'), 'exact Front Back Body output order');
    $json = json_decode(pagesCommand(['qpdf', '--json', $output]), true, 512, JSON_THROW_ON_ERROR);
    $pageObject = $json['pages'][2]['object'];
    $objects = $json['qpdf'][1];
    $catalog = null;
    foreach ($objects as $object) {
        if (($object['value']['/Type'] ?? null) === '/Catalog') $catalog = $object['value'];
    }
    $names = $catalog['/Names'];
    if (is_string($names)) $names = $objects['obj:' . $names]['value'];
    $destinations = $names['/Dests'];
    if (is_string($destinations)) $destinations = $objects['obj:' . $destinations]['value'];
    checkPages($destinations['/Names'][1][0] === $pageObject, 'named destinations still target the original body page after prepend');
    checkPages(count($json['outlines']) === 1 && count($json['pages'][2]['outlines']) === 1,
        'body bookmark survives and points to page three');
    $bodyPage = $objects['obj:' . $pageObject]['value'];
    $annotation = $objects['obj:' . $bodyPage['/Annots'][0]]['value'];
    checkPages($annotation['/A']['/D'] === 'u:body-target', 'body TOC-style link retains its named destination');
    checkPages(file_get_contents("$dir/body.pdf") === $bodyBytes, 'input body PDF is not changed by assembly');
    CoverPages::assemble($front, "$dir/tolerated.pdf", null, "$dir/tolerance.pdf");
    checkPages(trim(pagesCommand(['qpdf', '--show-npages', "$dir/tolerance.pdf"])) === '2', 'page-box tolerance accepts exactly 0.5 point');
    expectPagesFailure(fn() => CoverPages::assemble($front, "$dir/outside.pdf", null, $output), 'same physical page size');
    $beforeFailure = file_get_contents($output);
    expectPagesFailure(fn() => CoverPages::assemble($front, "$dir/small.pdf", null, $output), 'same physical page size');
    checkPages(file_get_contents($output) === $beforeFailure, 'page-size failure preserves the previous published output');
    expectPagesFailure(fn() => CoverPages::assemble($front, "$dir/missing.pdf", null, $output), 'qpdf exit');
    checkPages(file_get_contents($output) === $beforeFailure, 'missing-back failure cannot replace the previous output');
    expectPagesFailure(fn() => CoverPages::assemble($output, $back, null, $output), 'exactly one PDF page');
    CoverPages::assemble($front, $back, "$dir/body.pdf", "$dir/body.pdf");
    checkPages(trim(pagesCommand(['qpdf', '--show-npages', "$dir/body.pdf"])) === '3', 'staged body can be replaced atomically by the assembled document');
    checkPages(count(glob($dir . '/.cover_pages_*')) === 0, 'successful and failed assembly clean their staging files');
} finally {
    foreach (['front.svg', 'back.svg', 'small.svg', 'tolerated.svg', 'outside.svg', 'front.pdf', 'back.pdf',
        'small.pdf', 'tolerated.pdf', 'outside.pdf', 'tolerance.pdf', 'body.pdf', 'output.pdf'] as $file) {
        if (is_file("$dir/$file")) unlink("$dir/$file");
    }
    rmdir($dir);
}
