<?php
/**
 * Render check: builds a short sample document (docs_factory/gendocs/render_check/) as a
 * PDF, a web page, and a Word document, the way a publish does, and reports any failure in
 * plain language. deploy.sh runs it on the server after every deploy, as the web user and
 * without HOME, as web requests run, so a template or toolchain problem shows up at deploy
 * time rather than when a member publishes. Developers can run it locally too:
 *
 *   php docs_factory/utilities/render_check.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../config.php'; // Also supplies HOME, exactly as for web requests
require_once __DIR__ . '/conversion_errors.php';

$formats = [
    'pdf_document' => ['pdf', 'PDF'],
    'html_document' => ['html', 'Web page'],
    'word_document' => ['docx', 'Word'],
];
$sample = realpath(__DIR__ . '/../gendocs/render_check');
$root = sys_get_temp_dir() . '/hoakit-render-check-' . bin2hex(random_bytes(4));
// Same depth as a member's document folder, so the templates' ../../../../gendocs paths resolve
$work = "$root/docs_factory/userfiles/render-check/documents/Render_Check";

$failed = 0;
try {
    mkdir($work, 0777, true);
    symlink(realpath(__DIR__ . '/../gendocs'), "$root/docs_factory/gendocs");
    exec('cp -R ' . escapeshellarg("$sample/.") . ' ' . escapeshellarg($work), $copyOutput, $copyCode);
    if ($copyCode !== 0) {
        throw new RuntimeException('Could not copy the sample document.');
    }
    chdir($work);
    useConfiguredTex(); // The same TeX a publish uses (config.php)
    // Which TeX the conversion uses, as R sees it (should match on developer machines and the server)
    exec(escapeshellarg(R_BIN) . ' --vanilla -s -e ' . escapeshellarg("cat(system('pdflatex --version', intern = TRUE)[1])") . ' 2>/dev/null', $texVersion);
    echo '  TeX:      ' . (trim(implode(' ', $texVersion)) ?: 'not found') . "\n";
    foreach ($formats as $format => [$extension, $label]) {
        $started = microtime(true);
        $expression = "rmarkdown::render('render_check.Rmd', output_format = '$format', quiet = TRUE)";
        $output = [];
        exec(escapeshellarg(R_BIN) . ' --vanilla -s -e ' . escapeshellarg($expression) . ' 2>&1', $output, $code);
        $file = "$work/render_check.$extension";
        $seconds = round(microtime(true) - $started, 1);
        if ($code === 0 && is_file($file) && filesize($file) > 0) {
            printf("  %-9s OK (%s KB, %s s)\n", "$label:", max(1, round(filesize($file) / 1024)), $seconds);
            continue;
        }
        $failed++;
        $explanation = explainConversionFailure($output, $extension, $code);
        printf("  %-9s FAILED. %s\n", "$label:", $explanation['message']);
        if ($explanation['detail'] !== '') {
            echo "             Details: {$explanation['detail']}\n";
        }
    }
} catch (Throwable $error) {
    $failed++;
    echo "  The render check could not run: {$error->getMessage()}\n";
} finally {
    exec('rm -rf ' . escapeshellarg($root));
}

exit($failed ? 1 : 0);
