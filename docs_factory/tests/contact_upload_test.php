<?php

$root = dirname(__DIR__, 2);
$dir = sys_get_temp_dir() . '/hoa-contact-test-' . bin2hex(random_bytes(8));
if (!mkdir($dir, 0700)) throw new RuntimeException('Cannot create contact test directory.');
$capture = $dir . '/mail.json';
$small = $dir . '/small.txt';
$limit = $dir . '/limit.bin';
$oversize = $dir . '/oversize.bin';
$uploadFailure = $dir . '/upload-failure.bin';
file_put_contents($small, "attachment\n");
file_put_contents($limit, str_repeat('X', 6000000));
file_put_contents($oversize, str_repeat('X', 6000001));
file_put_contents($uploadFailure, str_repeat('X', 9000000));
$socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
if (!$socket) throw new RuntimeException("Cannot choose local test port: $errstr");
$address = stream_socket_get_name($socket, false);
fclose($socket);
$process = proc_open([PHP_BINARY, '-d', 'disable_functions=mail', '-d', 'upload_max_filesize=8M',
    '-d', 'post_max_size=16M', '-d', 'session.save_path=' . $dir,
    '-S', $address, $root . '/docs_factory/tests/contact_upload_fixture.php'],
    [['pipe', 'r'], ['file', $dir . '/server.log', 'a'], ['file', $dir . '/server.log', 'a']], $pipes, $root,
    array_merge($_ENV, ['PATH' => getenv('PATH'), 'HOA_CONTACT_TEST_CAPTURE' => $capture]));
if (!is_resource($process)) throw new RuntimeException('Cannot start local test server.');
fclose($pipes[0]);
$request = static function (array $files, string $query = '', array $extra = []) use ($address, $capture): array {
    if (file_exists($capture) && !unlink($capture)) throw new RuntimeException('Cannot clear captured mail.');
    $command = ['curl', '--silent', '--show-error', '--max-time', '30',
        '-w', "\n%{http_code}", '-X', 'POST',
        '-F', 'user_name=Test Visitor', '-F', 'user_email=visitor@example.test',
        '-F', 'subject=Feedback', '-F', 'message=Test message'];
    foreach ($extra as $item) { $command[] = '-F'; $command[] = $item; }
    foreach ($files as $file) { $command[] = '-F'; $command[] = 'attachments[]=@' . $file; }
    $command[] = 'http://' . $address . '/pages/contact.php' . $query;
    $child = proc_open($command, [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
    if (!is_resource($child)) throw new RuntimeException('Cannot start upload request.');
    fclose($pipes[0]); $out = stream_get_contents($pipes[1]); fclose($pipes[1]);
    $err = stream_get_contents($pipes[2]); fclose($pipes[2]);
    if (proc_close($child) !== 0) throw new RuntimeException("Upload request failed: $err");
    $break = strrpos($out, "\n");
    return [(int)substr($out, $break + 1), substr($out, 0, $break),
        is_file($capture) ? json_decode(file_get_contents($capture), true, 512, JSON_THROW_ON_ERROR) : null];
};
try {
    $ready = false;
    for ($i = 0; $i < 100; $i++) {
        $connection = @stream_socket_client('tcp://' . $address, $errno, $errstr, 0.1);
        if ($connection) { fclose($connection); $ready = true; break; }
        usleep(50000);
    }
    if (!$ready) throw new RuntimeException('Local contact test server did not start.');
    [$status, , $mail] = $request([$small, $small, $small, $small], '?hoa_mode=author&hoa_context=1&hoa_account=42&hoa_assn=TEST_ASSOC');
    if ($status !== 200 || !$mail || mb_decode_mimeheader($mail['subject']) !== 'Feedback — 42 — TEST_ASSOC'
        || substr_count($mail['body'], 'Content-Disposition: attachment;') !== 4
        || substr_count($mail['body'], base64_encode("attachment\n")) !== 4
        || !str_contains(base64_decode(explode("\r\n\r\n", $mail['body'])[1]), 'Test Visitor')) {
        throw new RuntimeException('Four-file upload or active workspace email context failed.');
    }
    echo "PASS four real attachments and active association reach captured email\n";
    [$status, , $mail] = $request([], '?hoa_mode=author&hoa_context=1&hoa_account=42');
    if ($status !== 200 || !$mail || mb_decode_mimeheader($mail['subject']) !== 'Feedback — 42 — unknown') {
        throw new RuntimeException('An author workspace without a selected profile must not use a normal-mode association.');
    }
    echo "PASS author workspace without an active association reports unknown\n";
    [$status, , $mail] = $request([$limit]);
    if ($status !== 200 || !$mail || mb_decode_mimeheader($mail['subject']) !== 'Feedback — 42 — SESSION_ASSOC') {
        throw new RuntimeException('Exact configured size or session association fallback failed.');
    }
    echo "PASS exactly 6,000,000 bytes accepted and session association used when no workspace context is supplied\n";
    foreach ([
        [[$oversize], 'combined attachment size'],
        [[$small, $small, $small, $small, $small], 'no more than 4'],
    ] as [$files, $expected]) {
        [$status, $body, $mail] = $request($files, '', ['file_num_max=99', 'file_size_max_mb=999']);
        if ($status !== 400 || !str_contains($body, $expected) || $mail !== null) {
            throw new RuntimeException("Server did not reject invalid attachments: $status $body");
        }
    }
    echo "PASS over-limit count and byte size rejected despite forged client limits\n";
    [$status, $body, $mail] = $request([$uploadFailure]);
    if ($status !== 400 || !str_contains($body, 'could not be uploaded') || $mail !== null) {
        throw new RuntimeException("PHP upload failure was not reported: $status $body");
    }
    echo "PASS PHP upload failure is reported without sending mail\n";
    [$status, $body, $mail] = $request([], '?hoa_context=1&hoa_account=99&hoa_assn=OTHER');
    if ($status !== 409 || !str_contains($body, 'login has changed') || $mail !== null) {
        throw new RuntimeException("Changed login was not rejected: $status $body");
    }
    echo "PASS stale workspace login is rejected instead of misattributing feedback\n";
} finally {
    proc_terminate($process);
    proc_close($process);
    foreach ([$capture, $small, $limit, $oversize, $uploadFailure, $dir . '/server.log',
        $dir . '/sess_contact-upload-fixture'] as $file) {
        if (is_file($file) && !unlink($file)) error_log("Cannot remove contact test file $file");
    }
    if (!rmdir($dir)) error_log("Cannot remove contact test directory $dir");
}
