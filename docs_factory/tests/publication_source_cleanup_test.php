<?php

require_once __DIR__ . '/../src/PublicationSourceCleanup.php';

use HOAKit\PublicationSourceCleanup;

$pass = 0;
$fail = 0;
$check = static function (string $name, bool $condition) use (&$pass, &$fail): void {
    echo ($condition ? 'PASS ' : 'FAIL ') . $name . "\n";
    $condition ? $pass++ : $fail++;
};
$pandoc = getenv('PANDOC_BIN') ?: 'pandoc';
$filter = __DIR__ . '/../gendocs/lua_filters/chapter-links.lua';
$source = static fn(string $path, string $text): string =>
    "\n\n<!--hoa-source:start:" . rawurlencode($path) . "-->\n\n"
    . $text . "\n\n<!--hoa-source:end-->\n\n";
$clean = static fn(string $markdown): string => PublicationSourceCleanup::clean($markdown, $pandoc, $filter);
$render = static function (string $markdown) use ($pandoc, $filter): string {
    $input = tempnam(sys_get_temp_dir(), 'hoa-source-test-');
    $out = tmpfile();
    $err = tmpfile();
    file_put_contents($input, $markdown);
    $p = proc_open([$pandoc, $input, '-f', 'markdown', '-t', 'html', '--lua-filter=' . $filter],
        [0 => ['file', '/dev/null', 'r'], 1 => $out, 2 => $err], $pipes);
    $status = is_resource($p) ? proc_close($p) : -1;
    unlink($input);
    if ($status !== 0) {
        rewind($err);
        throw new RuntimeException('Rendering failed: ' . stream_get_contents($err));
    }
    rewind($out);
    return stream_get_contents($out);
};

$empty = $source('calculated_values.md', $source('reserve_example_values.md', ''));
$plain = $empty . $source('introduction.md', "# Introduction\n\nWelcome.\n") . $source('core.md', "# Core\n\nText.\n");
$result = $clean($plain);
$check('unused nested and content-bearing pairs are removed', !str_contains($result, 'hoa-source:'));
$check('leading blank lines are removed', str_starts_with($result, '# Introduction'));
$check('rendered content is preserved without links', $render($plain) === $render($result));

$linked = $source('sections/a.md', "# First\n\n[Budget][ref]\n\n[ref]: b.md#budget\n")
    . $source('sections/unused.md', "# Unused\n\nUnrelated text.\n")
    . $source('sections/b.md', "# Budget\n\n## Budget\n")
    . $source('other/b.md', "# Other\n");
$result = $clean($linked);
$check('reference link source and target are retained',
    str_contains($result, 'start:sections%2Fa.md') && str_contains($result, 'start:sections%2Fb.md'));
$check('unrelated chapter markers are removed',
    !str_contains($result, 'start:sections%2Funused.md') && !str_contains($result, 'start:other%2Fb.md'));
$check('link text is unchanged', str_contains($result, '[ref]: b.md#budget'));
$check('reference link and duplicate heading output is unchanged', $render($linked) === $render($result));

$nested = $source('outer.md', "# Outer\n" . $source('nested/inner.md', "# Inner\n\n[Budget](../sections/b.md#budget)\n")
    . "\n[Budget again](sections/b.md#budget)\n")
    . $source('sections/b.md', "# Budget\n\n## Budget\n")
    . $source('unused.md', "# Spare\n");
$result = $clean($nested);
$check('nested source, parent and destination stay paired',
    str_contains($result, 'start:outer.md') && str_contains($result, 'start:nested%2Finner.md')
    && str_contains($result, 'start:sections%2Fb.md') && !str_contains($result, 'start:unused.md'));
$check('nested linking renders identically', $render($nested) === $render($result));
$parentTarget = $source('outer.md', "# Parent\n\n[Inside](inner.md#child)\n"
    . $source('inner.md', "## Child\n\nText.\n"));
$result = $clean($parentTarget);
$check('nested destination and parent remain available', $render($parentTarget) === $render($result));

$root = "[Target](sections/b.md)\n" . $source('sections/b.md', "# Target\n");
$check('root link retains destination', str_contains($clean($root), 'start:sections%2Fb.md'));
$noLink = $source('a.md', "# A\n\n![Image](b.md)\n\n`[Example](b.md)`\n\n```md\n[Example](b.md)\n```\n");
$check('images and code examples do not retain boundaries', !str_contains($clean($noLink), 'hoa-source:'));
$literal = $source('a.md', "# A\n\n```html\n<!--hoa-source:end-->\n```\n");
try {
    $clean($literal);
    $check('ambiguous literal marker fails safely', false);
} catch (RuntimeException $error) {
    $check('ambiguous literal marker fails safely', true);
}
try {
    $clean("<!--hoa-source:end-->\n");
    $check('unmatched marker fails safely', false);
} catch (RuntimeException $error) {
    $check('unmatched marker fails safely', true);
}
try {
    PublicationSourceCleanup::clean($plain, '/nonexistent/pandoc', $filter);
    $check('missing Pandoc fails explicitly', false);
} catch (RuntimeException $error) {
    $check('missing Pandoc fails explicitly', true);
}

$handbook = __DIR__ . '/../authorfiles/1/templates/Directors_Handbook/';
$large = $empty . $source('Directors Handbook introduction.md', file_get_contents($handbook . 'Directors Handbook introduction.md'))
    . $source('Directors Handbook core.md', file_get_contents($handbook . 'Directors Handbook core.md'));
$start = microtime(true);
$result = $clean($large);
$elapsed = microtime(true) - $start;
$check('handbook-sized document removes all unused markers', !str_contains($result, 'hoa-source:'));
$check('handbook scan completes within two seconds', $elapsed < 2.0);
printf("Handbook cleanup: %.3f seconds (%d bytes)\n", $elapsed, strlen($large));

$guideRoot = __DIR__ . '/../authorfiles/1/templates/HOA_Directors_Survival_Kit/';
$expand = static function (string $content) use (&$expand, $guideRoot, $source): string {
    return preg_replace_callback('/\{requireOnce\("([^"]+)"\)\}/',
        static function (array $match) use (&$expand, $guideRoot, $source): string {
            $chapter = file_get_contents($guideRoot . $match[1]);
            if ($chapter === false) {
                throw new RuntimeException('Cannot read chapter: ' . $match[1]);
            }
            return $source($match[1], $expand($chapter));
        }, $content);
};
$guide = $expand(file_get_contents($guideRoot . 'Administrators Guide.md'));
$cleanGuide = $clean($guide);
$check('real Administrator guide keeps linked chapter boundaries',
    str_contains($cleanGuide, '<!--hoa-source:start:'));
$check('real Administrator guide renders identically after cleanup', $render($guide) === $render($cleanGuide));
echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
