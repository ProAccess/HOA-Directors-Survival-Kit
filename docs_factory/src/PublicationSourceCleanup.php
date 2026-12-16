<?php

namespace HOAKit;

use RuntimeException;

final class PublicationSourceCleanup
{
    public static function clean(string $markdown, string $pandoc, string $filter): string
    {
        if (!str_contains($markdown, '<!--hoa-source:')) {
            return preg_replace('/\A(?:[ \t]*\r?\n)+/', '', $markdown);
        }

        $input = tmpfile();
        $output = tmpfile();
        $errors = tmpfile();
        if ($input === false || $output === false || $errors === false) {
            throw new RuntimeException('Unable to create private source-analysis files.');
        }
        if (fwrite($input, $markdown) !== strlen($markdown) || !rewind($input)) {
            throw new RuntimeException('Unable to prepare source analysis.');
        }
        $environment = getenv();
        $environment['HOAKIT_ANALYZE_PUBLICATION_SOURCES'] = '1';
        $process = @proc_open(
            [$pandoc, '-f', 'markdown', '-t', 'plain', '--wrap=none', '--lua-filter=' . $filter],
            [0 => $input, 1 => $output, 2 => $errors],
            $pipes,
            null,
            $environment
        );
        if (!is_resource($process)) {
            throw new RuntimeException('Unable to start publication source analysis.');
        }
        $status = proc_close($process);
        rewind($output);
        rewind($errors);
        $result = stream_get_contents($output);
        $diagnostic = stream_get_contents($errors);
        if ($status !== 0 || $result === false || $diagnostic === false) {
            throw new RuntimeException('Publication source analysis failed: ' . trim((string)$diagnostic));
        }
        $lines = preg_split('/\r?\n/', trim($result));
        if (!preg_match('/^HOAKIT-SOURCES-1:(\d+)$/', array_shift($lines), $header)) {
            throw new RuntimeException('Publication source analysis returned an invalid result.');
        }
        $needed = [];
        foreach ($lines as $line) {
            if ($line === '') {
                continue;
            }
            if (!preg_match('/^(?:[A-Za-z0-9._\/-]|%[0-9A-F]{2})+$/', $line)) {
                throw new RuntimeException('Publication source analysis returned an invalid path.');
            }
            $needed[rawurldecode($line)] = true;
        }

        preg_match_all('/<!--hoa-source:(?:start:[^\r\n]*?|end)-->/',
            $markdown, $allMarkers);
        preg_match_all('/^[ \t]*<!--hoa-source:(start:([^\r\n]*?)|end)-->[ \t]*(?:\r?\n|$)/m',
            $markdown, $matches, PREG_OFFSET_CAPTURE);
        if (count($allMarkers[0]) !== count($matches[0]) || count($matches[0]) !== (int)$header[1]) {
            throw new RuntimeException('Publication source markers could not be matched safely.');
        }

        $stack = [];
        $remove = [];
        foreach ($matches[0] as $i => [$line, $offset]) {
            $marker = $matches[1][$i][0];
            if (str_starts_with($marker, 'start:')) {
                $path = self::normalize(rawurldecode($matches[2][$i][0]));
                $stack[] = [$path, $offset, strlen($line)];
            } else {
                if ($stack === []) {
                    throw new RuntimeException('Unmatched publication source end marker.');
                }
                [$path, $start, $length] = array_pop($stack);
                if (!isset($needed[$path])) {
                    $remove[] = [$start, $length];
                    $remove[] = [$offset, strlen($line)];
                }
            }
        }
        if ($stack !== []) {
            throw new RuntimeException('Unclosed publication source marker.');
        }
        usort($remove, static fn(array $a, array $b): int => $b[0] <=> $a[0]);
        foreach ($remove as [$offset, $length]) {
            $before = substr($markdown, 0, $offset);
            $after = substr($markdown, $offset + $length);
            if (($offset === 0 || preg_match('/(?:\A|\n)[ \t]*\r?\n\z/', $before))
                && preg_match('/\A[ \t]*\r?\n/', $after, $blank)) {
                $length += strlen($blank[0]);
            }
            $markdown = substr_replace($markdown, '', $offset, $length);
        }
        return preg_replace('/\A(?:[ \t]*\r?\n)+/', '', $markdown);
    }

    private static function normalize(string $path): string
    {
        $parts = [];
        foreach (explode('/', $path) as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }
            if ($part === '..' && $parts !== [] && end($parts) !== '..') {
                array_pop($parts);
            } else {
                $parts[] = $part;
            }
        }
        return implode('/', $parts);
    }
}
