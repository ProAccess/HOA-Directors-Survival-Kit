<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$script = <<<'PHP'
chdir($argv[1] . '/pages');
putenv('APP_ENV=development');
$_SERVER['REQUEST_METHOD'] = $argv[2] === '' ? 'GET' : 'POST';
$_SERVER['PHP_SELF'] = $_SERVER['REQUEST_URI'] = '/pages/login.php';
$_SERVER['SERVER_NAME'] = $_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['SERVER_PORT'] = '443';
$_SERVER['HTTPS'] = 'on';
parse_str($argv[2], $_POST);
parse_str($argv[3], $_GET);
$_SERVER['HTTP_REFERER'] = $argv[4];
register_shutdown_function(static function (): void {
    if (session_status() === PHP_SESSION_ACTIVE) session_destroy();
});
require 'login.php';
PHP;

$invite = '/pages/accept_invite.php?a=fixture&t=fixture-token';
$destination = '/pages/profiler_form.php?from=sign-in';
$failures = 0;
foreach ([
    'local invitation via GET' => [[], ['return_url' => $invite], '', $invite],
    'local invitation via POST' => [['return_url' => $invite], ['return_url' => $destination], '', $invite],
    'same-host referrer' => [[], [], 'https://localhost' . $destination, $destination],
    'control character in a GET path' => [[], ['return_url' => "/\t/pages/profiler_form.php"], '', null],
    'control character in a POST URL' => [['return_url' => "https://localhost/pages/\nprofiler_form.php"], [], '', null],
    'non-string POST value' => [['return_url' => [$invite]], [], '', null],
] as $label => [$post, $query, $referrer, $expected]) {
    $process = proc_open([PHP_BINARY, '-r', $script, dirname(__DIR__, 2), http_build_query($post),
        http_build_query($query), $referrer], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($process)) throw new RuntimeException('Cannot start the login render test.');
    $html = stream_get_contents($pipes[1]);
    $errors = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $status = proc_close($process);

    $document = new DOMDocument();
    if ($html !== '') @$document->loadHTML($html);
    $xpath = new DOMXPath($document);
    $returnField = $xpath->query('//form[@id="login"]//input[@name="return_url"]')->item(0);
    $cancel = $xpath->query('//form[@id="login"]//button[normalize-space(.)="Cancel"]')->item(0);
    $ok = $status === 0 && $returnField?->getAttribute('value') === $expected
        && $cancel?->getAttribute('onclick') === 'window.location.href='
            . json_encode($expected ?? '/pages/profiler_form.php', JSON_HEX_AMP) . ';';
    echo ($ok ? 'PASS ' : 'FAIL ') . $label . PHP_EOL;
    if (!$ok) {
        fwrite(STDERR, $errors);
        $failures++;
    }
}
exit($failures === 0 ? 0 : 1);
