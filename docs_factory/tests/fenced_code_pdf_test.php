<?php

$root = dirname(__DIR__, 2);
$sandbox = sys_get_temp_dir() . '/fenced-code-pdf-' . bin2hex(random_bytes(8));
if (!mkdir($sandbox, 0700)) {
    throw new RuntimeException('Cannot create fenced-code test directory.');
}
$run = static function (array $command): string {
    $process = proc_open($command, [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
    if (!is_resource($process)) {
        throw new RuntimeException('Cannot start test process.');
    }
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]);
    $errors = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    if (proc_close($process) !== 0) {
        throw new RuntimeException('Test command failed: ' . $errors);
    }
    return $output;
};
$passed = 0;
$check = static function (bool $ok, string $label) use (&$passed): void {
    if (!$ok) {
        throw new RuntimeException('FAIL ' . $label);
    }
    echo "PASS $label\n";
    $passed++;
};
try {
    $guide = file_get_contents($root . '/docs_factory/authorfiles/1/templates/HOA_Directors_Survival_Kit/sections/admin/Server_Deployment_Guide.md');
    if ($guide === false || !preg_match('/### Publishing an updated template\s+(.*?)\n### /s', $guide, $match)) {
        throw new RuntimeException('Cannot extract deployment guide section.');
    }
    $check(str_contains($match[1], "```bash\n./deploy-template.sh Directors_Handbook\n```"),
        'guide command is a properly fenced block');
    $markdown = $match[1] . "\n\n```text\nliteral_# % & {name} \\\\path\nsecond line\n```\n\n"
        . "```\nplain block survives\n```\n";
    $input = $sandbox . '/input.md';
    if (file_put_contents($input, $markdown) === false) {
        throw new RuntimeException('Cannot write test source.');
    }
    $args = [getenv('PANDOC_BIN') ?: 'pandoc', $input, '-f', 'markdown'];
    foreach (['place-image', 'makeup', 'sectionator'] as $filter) {
        $args[] = '--lua-filter=' . $root . '/docs_factory/gendocs/' . $filter . '.lua';
    }
    foreach (['latex', 'html', 'docx'] as $format) {
        $output = $sandbox . '/output.' . $format;
        $run(array_merge($args, ['-t', $format, '-o', $output]));
        $text = $format === 'docx'
            ? $run([getenv('PANDOC_BIN') ?: 'pandoc', $output, '-t', 'plain'])
            : file_get_contents($output);
        if ($format === 'latex' && is_string($text)) {
            $text = str_replace('{-}', '-', $text);
        }
        $check(is_string($text) && str_contains($text, './deploy-template.sh'),
            "$format retains fenced command through all three publishing filters");
        $check(is_string($text) && str_contains($text, 'plain block survives'),
            "$format retains unlabelled code blocks");
    }
    $pdf = $sandbox . '/output.pdf';
    $header = $sandbox . '/header.tex';
    if (file_put_contents($header, "\\usepackage{xcolor}\n\\usepackage{needspace}\n\\definecolor{light-gray}{gray}{0.95}\n") === false) {
        throw new RuntimeException('Cannot write test inline-code color definition.');
    }
    $run(array_merge($args, ['--standalone', '--include-in-header=' . $header,
        '--pdf-engine=' . (getenv('PDF_ENGINE') ?: 'xelatex'), '-o', $pdf]));
    $text = $run([getenv('PDFTOTEXT_BIN') ?: 'pdftotext', '-layout', $pdf, '-']);
    $check(str_contains($text, './deploy-template.sh Directors_Handbook'),
        'actual PDF contains complete deployment command');
    $check(str_contains($text, 'literal_# % & {name}') && str_contains($text, 'second line'),
        'actual PDF preserves multiline code and literal special characters');
    $check(str_contains($text, 'plain block survives'), 'actual PDF contains unlabelled code block');
    echo "$passed passed\n";
} finally {
    foreach (new DirectoryIterator($sandbox) as $item) {
        if (!$item->isDot()) {
            unlink($item->getPathname());
        }
    }
    rmdir($sandbox);
}
