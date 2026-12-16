<?php

$root = dirname(__DIR__, 2);
$script = <<<'PHP'
chdir($argv[1] . '/pages');
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['PHP_SELF'] = '/pages/contact.php';
$_SERVER['REQUEST_URI'] = '/pages/contact.php';
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['SERVER_NAME'] = 'localhost';
$_SERVER['SERVER_PORT'] = '443';
$_SERVER['HTTPS'] = 'on';
if (isset($argv[2]) && $argv[2] !== '') {
    $_GET['return_url'] = $argv[2];
}
$_SERVER['HTTP_REFERER'] = $argv[3] ?? '';
putenv('DB_HOST=invalid-contact-test.invalid');
include 'contact.php';
foreach (get_included_files() as $file) {
    if (basename($file) === 'hoa_kit_db.php') {
        fwrite(STDERR, "Public contact page unexpectedly opened a database connection\n");
        exit(1);
    }
}
PHP;
$process = proc_open(
    [PHP_BINARY, '-r', $script, $root],
    [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']],
    $pipes
);
if (!is_resource($process)) {
    throw new RuntimeException('Could not start contact page test');
}
fclose($pipes[0]);
$html = stream_get_contents($pipes[1]);
$errors = stream_get_contents($pipes[2]);
fclose($pipes[1]);
fclose($pipes[2]);
$status = proc_close($process);
$pass = 0;
$fail = 0;
$check = function (string $label, bool $ok) use (&$pass, &$fail): void {
    echo ($ok ? 'PASS ' : 'FAIL ') . $label . "\n";
    $ok ? $pass++ : $fail++;
};
$check('public contact page renders without a database dependency', $status === 0);
$check('contact form and navigation remain present',
    str_contains($html, 'id="msg_form"') && str_contains($html, 'Login/New account'));
$check('message and attachment form behavior remains available',
    str_contains($html, 'name="message"') && str_contains($html, 'multipart/form-data')
    && str_contains($html, 'onClick="sendMessage()"')
    && str_contains($html, 'id="contact_files"') && str_contains($html, 'id="contact_file_total"')
    && str_contains($html, 'data-max-bytes="6000000"'));
$previewScript = <<<'PHP'
$_SERVER['REQUEST_URI'] = '/index.php';
$_SERVER['SERVER_NAME'] = 'localhost';
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['SERVER_PORT'] = '443';
$_SERVER['HTTPS'] = 'on';
require $argv[1] . '/docs_factory/config.php';
$_SESSION['dev_simulated_emails'] = [
    ['to' => 'recipient@example.test',
     'subject' => 'My test here =?UTF-8?B?4oCUIDEg4oCUIDk0MDQzNzg2NjEyM1JFRFdPTw==?=',
     'body' => 'Test'],
    ['to' => 'recipient@example.test',
     'subject' => mb_encode_mimeheader('Café <files> — 17 — 940437866123REDWOO', 'UTF-8', 'B', "\r\n"),
     'body' => 'Test'],
];
include $argv[1] . '/pages/nav_header.php';
PHP;
$child = proc_open([PHP_BINARY, '-r', $previewScript, $root],
    [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $childPipes);
if (!is_resource($child)) throw new RuntimeException('Could not start email preview render test');
fclose($childPipes[0]);
$previewHtml = stream_get_contents($childPipes[1]);
$previewErrors = stream_get_contents($childPipes[2]);
fclose($childPipes[1]);
fclose($childPipes[2]);
$previewStatus = proc_close($child);
$check('simulated email displays decoded subjects and escapes HTML',
    $previewStatus === 0 && $previewErrors === ''
    && str_contains($previewHtml, 'My test here — 1 — 940437866123REDWOO')
    && str_contains($previewHtml, 'Café &lt;files&gt; — 17 — 940437866123REDWOO'));
foreach ([
    ['/pages/profiler_form.php?tab=edit&mode=author', '', '/pages/profiler_form.php?tab=edit&amp;mode=author'],
    ['https://outside.example/', '', '/index.php'],
    ['', 'https://localhost/index.php?from=landing', '/index.php?from=landing'],
    ['', 'https://outside.example/index.php?from=landing', '/index.php'],
    ['/pages/contact.php', '', '/index.php'],
] as [$returnPath, $referrer, $expectedPath]) {
    $child = proc_open(
        [PHP_BINARY, '-r', $script, $root, $returnPath, $referrer],
        [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']],
        $childPipes
    );
    if (!is_resource($child)) {
        throw new RuntimeException('Could not start return navigation render test');
    }
    fclose($childPipes[0]);
    $childHtml = stream_get_contents($childPipes[1]);
    $childErrors = stream_get_contents($childPipes[2]);
    fclose($childPipes[1]);
    fclose($childPipes[2]);
    $childStatus = proc_close($child);
    $check('return button renders safe destination ' . $expectedPath,
        $childStatus === 0 && $childErrors === ''
        && str_contains($childHtml, 'href="' . $expectedPath . '">Return to ')
        && str_contains($childHtml, 'id="contact_return" hidden'));
}
if ($status !== 0) {
    fwrite(STDERR, $errors);
}
echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
