<?php

require_once dirname(__DIR__) . '/utilities/contact_navigation.php';
$failures = 0;
foreach ([
    ['/pages/profiler_form.php?tab=edit', '/pages/profiler_form.php?tab=edit'],
    ['/index.php', '/index.php'],
    [null, null],
    [['/index.php'], null],
    ['https://other.example/index.php', null],
    ['//other.example/index.php', null],
    ['/%2fother.example', null],
    ["/\\other.example", null],
    ['/%5cother.example', null],
    ['/%0d%0aLocation:other', null],
    ['/pages/contact.php?return_url=/index.php', null],
] as [$input, $expected]) {
    $ok = contact_return_path($input) === $expected;
    echo ($ok ? 'PASS ' : 'FAIL ') . 'return path ' . json_encode($input) . "\n";
    if (!$ok) {
        $failures++;
    }
}
exit($failures === 0 ? 0 : 1);
