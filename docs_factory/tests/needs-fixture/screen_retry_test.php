<?php
chdir(dirname(__DIR__, 2));   // repo root, so the suite runs from any checkout
require_once 'docs_factory/config.php';
require_once 'docs_factory/utilities/legal_maint.php';

$pass = 0;
$fail = 0;
$check = function (string $label, bool $ok, string $got = '') use (&$pass, &$fail) {
    if ($ok) {
        $pass++;
        echo "  PASS  $label\n";
    } else {
        $fail++;
        echo "  FAIL  $label  -> $got\n";
    }
};

echo "A: first read overruns the budget, HEAD says the server is fine -> retried, not flagged\n";
@unlink(sys_get_temp_dir() . '/slowsrv_hits');
$t = microtime(true);
$v = screenSourceLink(['citation' => 'Utah Code § 57-8a-109', 'url' => 'http://127.0.0.1:8899/'], 5);
printf("   verdict=%s  detail=%s  (%.1fs)\n", $v['status'], $v['detail'], microtime(true) - $t);
$check('recovers to ok', $v['status'] === 'ok', $v['status']);
$check('proof kept from the retry', mb_strlen((string)($v['proof']['excerpt'] ?? '')) > 0, (string)mb_strlen((string)($v['proof']['excerpt'] ?? '')));

echo "B: server answers 200 but nothing readable comes back\n";
$v = screenSourceLink(['citation' => 'Utah Code § 57-8a-109', 'url' => 'http://127.0.0.1:8899/?mode=json'], 5);
printf("   verdict=%s  detail=%s\n", $v['status'], $v['detail']);
$check('verdict is unreadable_content', $v['status'] === 'unreadable_content', $v['status']);
$check('does not claim unreachable', !str_contains(strtolower($v['detail']), 'unreachable'), $v['detail']);
$check('does not contradict itself with HTTP 200', !str_contains($v['detail'], 'HTTP 200'), $v['detail']);
$check('says the page is online', str_contains($v['detail'], 'online'), $v['detail']);

echo "C: the real Utah chapter PDF\n";
$t = microtime(true);
$v = screenSourceLink([
    'citation' => 'Utah Code § 57-8a-109',
    'url' => 'https://le.utah.gov/xcode/Title57/Chapter8a/C57-8a_1800010118000101.pdf',
], 20);
printf("   verdict=%s  detail=%s  (%.1fs)\n", $v['status'], $v['detail'], microtime(true) - $t);
$check('screens ok', $v['status'] === 'ok', $v['status'] . ' / ' . $v['detail']);
$check('section observed', in_array('57-8a-109', (array)($v['proof']['found_sections'] ?? []), true), json_encode($v['proof']['found_sections'] ?? []));

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
