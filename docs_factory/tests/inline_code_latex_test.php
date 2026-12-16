<?php

$pass = 0;
$fail = 0;
$check = function (string $label, bool $ok) use (&$pass, &$fail): void {
    echo ($ok ? 'PASS ' : 'FAIL ') . $label . "\n";
    $ok ? $pass++ : $fail++;
};
$filter = dirname(__DIR__) . '/gendocs/lua_filters/place-image.lua';
$render = function (string $markdown, string $format) use ($filter): string {
    $input = tempnam(sys_get_temp_dir(), 'inline-code-');
    $output = tempnam(sys_get_temp_dir(), 'inline-code-output-');
    if ($input === false || $output === false) {
        throw new RuntimeException('Cannot create inline-code test files');
    }
    try {
        if (file_put_contents($input, $markdown) === false) {
            throw new RuntimeException('Cannot write inline-code test input');
        }
        $command = [getenv('PANDOC_BIN') ?: 'pandoc', $input, '-f', 'markdown', '-t', $format,
            '--lua-filter=' . $filter, '-o', $output];
        $process = proc_open($command, [['pipe', 'r'], ['file', '/dev/null', 'w'], ['pipe', 'w']], $pipes);
        if (!is_resource($process)) {
            throw new RuntimeException('Cannot start Pandoc');
        }
        fclose($pipes[0]);
        $errors = stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        if (proc_close($process) !== 0) {
            throw new RuntimeException('Pandoc failed: ' . $errors);
        }
        $result = file_get_contents($output);
        if ($result === false) {
            throw new RuntimeException('Cannot read Pandoc output');
        }
        return $result;
    } finally {
        unlink($input);
        unlink($output);
    }
};

$cases = [
    'currency' => ['revenues of $500,000 or more', 'revenues of \$500,000 or more'],
    'ampersand' => ['A&B', 'A\&B'],
    'percent' => ['100%', '100\%'],
    'replacement captures' => ['%1 %0 %%', '\%1 \%0 \%\%'],
    'backslash' => ['C:\folder', 'C:\textbackslash{}folder'],
    'braces' => ['{name}', '\{name\}'],
    'underscore and hash' => ['field_name#id', 'field\_name\#id'],
    'caret and tilde' => ['x^2~y', 'x\textasciicircum{}2\textasciitilde{}y'],
];
foreach ($cases as $label => [$literal, $escaped]) {
    $latex = $render('`' . $literal . "`\n", 'latex');
    $check($label . ' is escaped without altering inserted commands',
        str_contains($latex, '\colorbox{light-gray}{\texttt{' . $escaped . '}}'));
}
$latex = $render('`' . str_repeat('word ', 40) . '100% $500 A&B`', 'latex');
$check('wrapped code retains literal percent, currency and ampersands',
    str_contains($latex, '100\%') && str_contains($latex, '\$500') && str_contains($latex, 'A\&B'));
$check('long code still wraps into multiple styled segments', substr_count($latex, '\colorbox{light-gray}') > 1);
$html = $render('`revenues of $500,000 or more; A&B 100% {name} x^2~y`', 'html');
$check('HTML inline code remains unchanged', str_contains($html,
    '<code>revenues of $500,000 or more; A&amp;B 100% {name} x^2~y</code>'));
$guide = file_get_contents(dirname(__DIR__)
    . '/authorfiles/1/templates/HOA_Directors_Survival_Kit/sections/admin/Technical_Guide.md');
if ($guide === false) {
    throw new RuntimeException('Cannot read Technical Guide');
}
$latex = $render($guide, 'latex');
$check('guide prose currency stays literal rather than opening math',
    str_contains($latex, '\$200 by default'));
$check('code following prose currency remains an escaped code span',
    str_contains($latex, '\texttt{HOAKit\textbackslash{}AI\textbackslash{}AiSpendLedger}'));
echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
