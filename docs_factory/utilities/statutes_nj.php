<?php

/**
 * New Jersey's statutes, read from the Legislature's own daily file.
 *
 * Every public page that shows N.J.S.A. text refuses software (Justia answers 403 to every automated read, the
 * Legislature's viewer is a client-side app), so 31 of 35 subjects searched for us/nj on 2026-10-02 ended "no
 * verifiable page" although the model had named the right sections. The Legislature publishes the whole code as plain
 * text, refreshed every weekday (https://pub.njleg.gov/statutes/STATUTES-TEXT.zip). This reads that file and answers
 * for any N.J.S.A. citation, so a link a person can open (Justia's section page) is verified against the official text
 * rather than against a page this application cannot read. Registered in sourceContentFetchers().
 *
 * The archive (about 41 MB zipped, 84 MB of text) is kept in cache/statutes_nj, fetched again only when the
 * Legislature's copy is newer and at most once a day, and indexed once per copy: section number to byte range.
 */

require_once __DIR__ . '/legal_maint.php';

const STATUTES_NJ_ZIP_URL = 'https://pub.njleg.gov/statutes/STATUTES-TEXT.zip';
const STATUTES_NJ_MAX_AGE_SECONDS = 86400;

function statutesNjDir(): string
{
    $dir = systemBase() . '/cache/statutes_nj';
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    return $dir;
}

/**
 * The N.J.S.A. sections a citation names, as "46:8B-15" (title, colon, section), in order. A section cited without its
 * title ("8B-16", as a "see also" is passed on) is returned as it stands and resolved by statutesNjResolve().
 *
 * @return string[]
 */
function statutesNjParseCitation(string $citation): array
{
    $found = [];
    if (preg_match_all('/\b(\d{1,3}[A-Z]{0,2}):(\d[0-9A-Za-z.]*(?:-\d[0-9A-Za-z.]*)*)/', $citation, $m, PREG_SET_ORDER)) {
        foreach ($m as $hit) $found[$hit[1] . ':' . rtrim($hit[2], '.')] = true;
    }
    if (!$found && preg_match_all('/\b\d+[A-Za-z]*(?:-\d[0-9A-Za-z.]*)+/', $citation, $m)) {
        foreach ($m[0] as $bare) $found[rtrim($bare, '.')] = true;
    }
    return array_map('strval', array_keys($found));
}

/**
 * Section number to its byte range in the text, from the heading lines ("46:8B-15  Powers of association." and
 * "46:8B-1.  Short title"). A section starts at its heading and ends where the next heading begins, so its own history
 * note, which the file prints after the text, goes with it.
 *
 * @return array<string,array{0:int,1:int}>
 */
function statutesNjBuildIndex(string $path): array
{
    $handle = @fopen($path, 'rb');
    if (!$handle) return [];
    $index = [];
    $last = null;
    while (true) {
        $offset = ftell($handle);
        $line = fgets($handle);
        if ($line === false) break;
        if (!isset($line[2]) || !ctype_digit($line[0])) continue;
        if (!preg_match('/^(\d{1,3}[A-Z]{0,2}:\d[0-9A-Za-z.\-]*?)\.?  \S/', $line, $m)) continue;
        if ($last !== null) $index[$last[0]][1] = $offset;
        $key = $m[1];
        // The first heading is the section; a repeat is a cross-reference or a table of contents line.
        if (isset($index[$key])) {
            $last = null;
            continue;
        }
        $index[$key] = [$offset, $offset];
        $last = [$key];
    }
    if ($last !== null) $index[$last[0]][1] = (int)ftell($handle);
    fclose($handle);
    return $index;
}

/** The full key for a citation's first section, or '' when none is on file or a bare section number is ambiguous. */
function statutesNjResolve(array $index, string $citation): string
{
    foreach (statutesNjParseCitation($citation) as $section) {
        if (isset($index[$section])) return $section;
        if (!str_contains($section, ':')) {
            $matches = array_filter(array_keys($index), static fn($k): bool => str_ends_with((string)$k, ':' . $section));
            if (count($matches) === 1) return (string)array_values($matches)[0];
        }
    }
    return '';
}

/** A section's text, as the Legislature prints it, with its runs of blank space folded. */
function statutesNjReadSection(string $path, array $range): string
{
    $handle = @fopen($path, 'rb');
    if (!$handle || $range[1] <= $range[0]) return '';
    fseek($handle, $range[0]);
    $text = (string)fread($handle, min($range[1] - $range[0], 200000));
    fclose($handle);
    $text = (string)preg_replace('/[ \t]+/', ' ', $text);
    return trim((string)preg_replace('/\s*\n\s*/', "\n", $text));
}

/**
 * Makes sure a copy of the Legislature's file is on disk, fetching a newer one at most once a day. A failure keeps the
 * copy already held; with none, there is nothing to read.
 */
function statutesNjEnsureFresh(): bool
{
    $dir = statutesNjDir();
    $text = $dir . '/STATUTES.TXT';
    $metaPath = $dir . '/meta.json';
    $meta = is_file($metaPath) ? (array)json_decode((string)file_get_contents($metaPath), true) : [];
    $have = is_file($text);
    if ($have && (time() - (int)($meta['checked_at'] ?? 0)) < STATUTES_NJ_MAX_AGE_SECONDS) return true;

    $lock = @fopen(legalDataLockPath($dir . '/lock'), 'c');
    if ($lock) flock($lock, LOCK_EX);
    try {
        // Another request may have refreshed it while this one waited.
        $meta = is_file($metaPath) ? (array)json_decode((string)file_get_contents($metaPath), true) : [];
        if (is_file($text) && (time() - (int)($meta['checked_at'] ?? 0)) < STATUTES_NJ_MAX_AGE_SECONDS) return true;

        $zip = $dir . '/download.zip';
        $out = @fopen($zip, 'wb');
        if (!$out) return is_file($text);
        $headers = [];
        $ch = curl_init(STATUTES_NJ_ZIP_URL);
        curl_setopt_array($ch, [
            CURLOPT_FILE => $out,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT => 600,
            CURLOPT_USERAGENT => 'HOA-Directors-Survival-Kit/1.0',
            CURLOPT_HEADERFUNCTION => static function ($c, string $line) use (&$headers): int {
                if (str_contains($line, ':')) {
                    [$k, $v] = explode(':', $line, 2);
                    $headers[strtolower(trim($k))] = trim($v);
                }
                return strlen($line);
            },
        ]);
        if (is_file($text) && !empty($meta['last_modified'])) {
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['If-Modified-Since: ' . $meta['last_modified']]);
        }
        curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        fclose($out);

        if ($status === 304) {
            @unlink($zip);
            $meta['checked_at'] = time();
            file_put_contents($metaPath, json_encode($meta));
            return true;
        }
        if ($status !== 200 || !class_exists('ZipArchive')) {
            @unlink($zip);
            return is_file($text);
        }

        $archive = new ZipArchive();
        $extracted = false;
        if ($archive->open($zip) === true) {
            $stream = $archive->getStream('STATUTES.TXT');
            if ($stream) {
                $tmp = $dir . '/STATUTES.TXT.tmp' . getmypid();
                $target = fopen($tmp, 'wb');
                if ($target) {
                    $extracted = stream_copy_to_stream($stream, $target) > 0;
                    fclose($target);
                    if ($extracted) $extracted = @rename($tmp, $text);
                    else @unlink($tmp);
                }
                fclose($stream);
            }
            $archive->close();
        }
        @unlink($zip);
        if (!$extracted) return is_file($text);

        @unlink($dir . '/index.json');
        file_put_contents($metaPath, json_encode(['checked_at' => time(), 'last_modified' => (string)($headers['last-modified'] ?? ''), 'size' => filesize($text)]));
        return true;
    } finally {
        if ($lock) {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}

/** The section index for the copy on disk, built once per copy. */
function statutesNjIndex(): array
{
    static $cache = null;
    static $stamp = '';
    $dir = statutesNjDir();
    $text = $dir . '/STATUTES.TXT';
    if (!is_file($text)) return [];
    $now = filemtime($text) . '-' . filesize($text);
    if ($cache !== null && $stamp === $now) return $cache;

    $indexPath = $dir . '/index.json';
    $index = null;
    if (is_file($indexPath) && filemtime($indexPath) >= filemtime($text)) {
        $decoded = json_decode((string)file_get_contents($indexPath), true);
        if (is_array($decoded) && $decoded) $index = $decoded;
    }
    if ($index === null) {
        $index = statutesNjBuildIndex($text);
        if ($index) {
            $tmp = $indexPath . '.tmp' . getmypid();
            if (@file_put_contents($tmp, json_encode($index)) !== false) @rename($tmp, $indexPath);
        }
    }
    $stamp = $now;
    return $cache = $index;
}

/** The text of the first N.J.S.A. section a citation names, from the Legislature's own file, or ''. */
function statutesNjFetchSectionText(string $citation): string
{
    if (!statutesNjParseCitation($citation) || !statutesNjEnsureFresh()) return '';
    $index = statutesNjIndex();
    if (!$index) return '';
    $key = statutesNjResolve($index, $citation);
    // A section the current code does not contain is an answer, not an outage: returning nothing would report it as an
    // unreachable page and offer a retry that cannot succeed. The sentence names no section, so it anchors nothing.
    if ($key === '') return 'The New Jersey Legislature\'s current statutes file has no section matching this citation.';
    return statutesNjReadSection(statutesNjDir() . '/STATUTES.TXT', $index[$key]);
}
