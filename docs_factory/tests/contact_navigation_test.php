<?php

require_once dirname(__DIR__) . '/utilities/contact_navigation.php';
$failures = 0;
foreach ([
    ['/pages/profiler_form.php?tab=edit', '/pages/profiler_form.php?tab=edit'],
    ['/home.php', '/home.php'],
    [null, null],
    [['/home.php'], null],
    ['https://other.example/home.php', null],
    ['//other.example/home.php', null],
    ['/%2fother.example', null],
    ["/\\other.example", null],
    ['/%5cother.example', null],
    ['/%0d%0aLocation:other', null],
    ['/pages/contact.php?return_url=/home.php', null],
] as [$input, $expected]) {
    $ok = contact_return_path($input) === $expected;
    echo ($ok ? 'PASS ' : 'FAIL ') . 'return path ' . json_encode($input) . "\n";
    if (!$ok) {
        $failures++;
    }
}
exit($failures === 0 ? 0 : 1);
