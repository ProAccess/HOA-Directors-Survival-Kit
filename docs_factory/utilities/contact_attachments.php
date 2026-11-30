<?php

function contact_attachments(array $files, int $maxFiles, int $maxBytes): array
{
    if ($files === []) return [];
    foreach (['name', 'tmp_name', 'size', 'error'] as $key) {
        if (!isset($files[$key]) || !is_array($files[$key])) {
            throw new InvalidArgumentException('Invalid attachment upload.');
        }
    }
    $keys = array_keys($files['name']);
    foreach (['tmp_name', 'size', 'error'] as $key) {
        if (array_keys($files[$key]) !== $keys) throw new InvalidArgumentException('Invalid attachment upload.');
    }
    $attachments = [];
    $total = 0;
    foreach ($keys as $index) {
        $error = $files['error'][$index];
        if ($error === UPLOAD_ERR_NO_FILE) continue;
        if ($error !== UPLOAD_ERR_OK) {
            throw new InvalidArgumentException('An attachment could not be uploaded. Check the server upload limits and try again.');
        }
        $name = $files['name'][$index];
        $tmp = $files['tmp_name'][$index];
        $size = $files['size'][$index];
        if (!is_string($name) || !is_string($tmp) || !is_int($size) || $size < 0
            || !is_uploaded_file($tmp) || !is_file($tmp)) {
            throw new InvalidArgumentException('Invalid attachment upload.');
        }
        if (count($attachments) >= $maxFiles) throw new InvalidArgumentException("Select no more than $maxFiles files.");
        $total += $size;
        if ($total > $maxBytes) throw new InvalidArgumentException('The combined attachment size exceeds the allowed limit.');
        $content = file_get_contents($tmp);
        if ($content === false || strlen($content) !== $size) {
            throw new RuntimeException('Could not read an uploaded contact attachment.');
        }
        $name = basename(str_replace('\\', '/', $name));
        if ($name === '' || !mb_check_encoding($name, 'UTF-8')) throw new InvalidArgumentException('Invalid attachment filename.');
        $safeName = preg_replace('/[^A-Za-z0-9._-]/', '_', $name);
        $attachments[] = ['name' => $safeName ?: 'attachment', 'original' => $name, 'content' => $content];
    }
    return $attachments;
}

function contact_email_body(string $text, array $attachments, string $boundary): string
{
    $body = "--$boundary\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n";
    $body .= chunk_split(base64_encode($text));
    foreach ($attachments as $attachment) {
        $body .= "--$boundary\r\nContent-Type: application/octet-stream\r\n"
            . 'Content-Disposition: attachment; filename="' . $attachment['name'] . '"; filename*=UTF-8\'\''
            . rawurlencode($attachment['original']) . "\r\n"
            . "Content-Transfer-Encoding: base64\r\n\r\n"
            . chunk_split(base64_encode($attachment['content']));
    }
    return $body . "--$boundary--\r\n";
}
