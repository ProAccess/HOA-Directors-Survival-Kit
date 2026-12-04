<?php
/**
 * Plain-language explanations for failed document conversions (convert_md.php).
 *
 * R, Pandoc, and LaTeX report failures in their own terms, mixed with progress output.
 * This picks out the line that matters and explains it in words an author or board
 * member can act on, keeping the technical line as a detail for support.
 */

/** Short name for the kind of file being produced. */
function conversionFormatLabel(string $format): string
{
    $format = strtolower($format);
    return match (true) {
        str_contains($format, 'pdf') => 'The PDF',
        str_contains($format, 'docx'), str_contains($format, 'word') => 'The Word document',
        str_contains($format, 'html') => 'The web page',
        str_contains($format, 'latex'), $format === 'tex' => 'The LaTeX file',
        default => 'The document',
    };
}

function isInlineSymbolConversionFailure(array $output): bool
{
    foreach ($output as $line) {
        if (str_contains((string)$line, 'HOA_INLINE_SYMBOL_ERROR:')
            || str_contains((string)$line, 'HOA_INLINE_SYMBOL_CONFIG_ERROR:')
            || preg_match('/^Error running filter .*inline-symbol\.lua:/', trim((string)$line))
            || preg_match('/cannot open .*inline-symbol-syntax\.lua/i', (string)$line)) {
            return true;
        }
    }
    return false;
}

function isMarkdownStyleConversionFailure(array $output): bool
{
    foreach ($output as $line) {
        if (str_contains((string)$line, 'HOA_MARKDOWN_STYLE_ERROR:')) return true;
    }
    return false;
}

/**
 * Explains a failed conversion. Returns ['message' => text for the user, 'detail' => the
 * technical line it is based on (may be empty)].
 *
 * @param string[] $output Combined output of the conversion command(s)
 */
function explainConversionFailure(array $output, string $format, int $exitCode): array
{
    $label = conversionFormatLabel($format);
    // Keep the tools' own messages; drop echoed R code, progress, and known noise
    $lines = array_values(array_filter(array_map(static fn($line): string => trim((string)$line), $output),
        static fn(string $line): bool => $line !== ''
            && !preg_match('/^(\+|>|\[DEBUG\]|\[RECOVERY|\[EXEC|Fontconfig|processing file|output file:|\/\S*pandoc |Calls:|Execution halted|\d+\/\d+\s)/', $line)));
    $find = static function (string $pattern) use ($lines): ?array {
        foreach ($lines as $index => $line) {
            if (preg_match($pattern, $line, $match)) {
                return [$index, $match];
            }
        }
        return null;
    };
    $result = static fn(string $message, string $detail = ''): array => [
        'message' => $message,
        'detail' => mb_strimwidth($detail, 0, 300, '…'),
    ];

    if ($hit = $find('/HOA_INLINE_SYMBOL_CONFIG_ERROR:\s*(.+)$/')) {
        return $result("$label couldn't be created because the server's inline symbol configuration is invalid. "
            . 'Please tell your site administrator.', $lines[$hit[0]]);
    }
    if ($hit = $find('/HOA_INLINE_SYMBOL_ERROR:\s*(.+)$/')) {
        return $result("$label couldn't be created because an inline symbol has invalid options: " . $hit[1][1],
            $lines[$hit[0]]);
    }
    if ($hit = $find('/HOA_MARKDOWN_STYLE_ERROR:\s*(.+)$/')) {
        $context = $find('/^HOA_MARKDOWN_STYLE_CONTEXT:\s*(.+)$/');
        return $result("$label couldn't be created: " . $hit[1][1]
            . ($context ? ' ' . $context[1][1] : ''), $lines[$hit[0]]);
    }
    if ($hit = $find("/The 'HOME' environment variable must be set/")) {
        return $result("$label couldn't be created because the server isn't set up to run the document "
            . 'converter. Please tell your site administrator.', $lines[$hit[0]]);
    }
    if ($hit = $find('/Missing image file: (.+)$/')) {
        $image = trim($hit[1][1]);
        return $result("$label couldn't be created because an image it uses wasn't found: \"$image\". Check that "
            . 'the image is in the document\'s images-md folder and that its name in the document matches the file '
            . 'name exactly.', $lines[$hit[0]]);
    }
    if ($hit = $find("/^! LaTeX Error: File `([^']+)' not found/")) {
        return $result("$label couldn't be created because the server lacks a typesetting component "
            . "(\"{$hit[1][1]}\"). Please tell your site administrator; the web page and Word formats should still work.",
            $lines[$hit[0]]);
    }
    if ($hit = $find('/^! (.+)$/')) {
        $where = $find('/^l\.(\d+)\b/');
        return $result("$label couldn't be typeset. Usually a special character or a formatting instruction "
            . 'that PDF typesetting can\'t handle is to blame. Try the web page or Word format meanwhile, and send '
            . 'this message to your site administrator.',
            'LaTeX: ' . $hit[1][1] . ($where ? " (line {$where[1][1]} of the intermediate .tex file)" : ''));
    }
    if ($hit = $find('/^Error running filter (\S+):/')) {
        $next = $lines[$hit[0] + 1] ?? '';
        return $result("$label couldn't be created because a formatting step (" . basename($hit[1][1])
            . ') stopped' . ($next !== '' ? ': ' . preg_replace('/^\S+:\d+:\s*/', '', $next) : '.'),
            $lines[$hit[0]] . ($next !== '' ? ' ' . $next : ''));
    }
    if ($hit = $find('/Error in yaml|yaml::|Scanner error|Parser error|mapping values are not allowed|could not find expected/i')) {
        return $result("$label couldn't be created because the document's settings at the top (between the "
            . '"---" lines) couldn\'t be read. Check for a missing colon, quote, or indentation there.', $lines[$hit[0]]);
    }
    if ($exitCode === 124 || ($hit = $find('/timed? ?out|Maximum execution time/i'))) {
        return $result("$label took too long to create and was stopped. Try again; if it keeps happening, the "
            . 'document may be too large for this format.', $hit ? $lines[$hit[0]] : '');
    }
    if ($hit = $find('/^CONVERSION ERROR:\s*(?:Error:\s*)?(.+)$/')) {
        return $result("$label couldn't be created: " . $hit[1][1], $lines[$hit[0]]);
    }
    $last = $lines ? end($lines) : '';
    return $result("$label couldn't be created" . ($last !== '' ? ": $last" : " (the converter stopped with code $exitCode).")
        , $last);
}
