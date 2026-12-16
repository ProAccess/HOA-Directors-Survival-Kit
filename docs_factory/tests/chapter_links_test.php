<?php

$pass = 0;
$fail = 0;
$check = function (string $label, bool $ok) use (&$pass, &$fail): void {
    echo ($ok ? 'PASS ' : 'FAIL ') . $label . "\n";
    $ok ? $pass++ : $fail++;
};
$filter = dirname(__DIR__) . '/gendocs/lua_filters/chapter-links.lua';
$warnings = '';
$render = function (string $markdown, string $format = 'html') use ($filter, &$warnings): string {
    $input = tempnam(sys_get_temp_dir(), 'chapter-links-');
    if ($input === false || file_put_contents($input, $markdown) === false) {
        throw new RuntimeException('Cannot create chapter-link test input');
    }
    $process = proc_open(
        [getenv('PANDOC_BIN') ?: 'pandoc', $input, '-f', 'markdown', '-t', $format, '--lua-filter=' . $filter],
        [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']],
        $pipes
    );
    if (!is_resource($process)) {
        unlink($input);
        throw new RuntimeException('Could not start Pandoc');
    }
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]);
    $errors = stream_get_contents($pipes[2]);
    $warnings = $errors;
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exitCode = proc_close($process);
    unlink($input);
    if ($exitCode !== 0) {
        throw new RuntimeException('Pandoc failed: ' . $errors);
    }
    return $output;
};
$source = static fn(string $path, string $content): string =>
    "\n\n<!--hoa-source:start:" . rawurlencode($path) . "-->\n\n"
    . $content . "\n\n<!--hoa-source:end-->\n\n";

$markdown = "# Guide\n\n[From root](sections/b.md)\n\n";
$markdown .= $source('sections/a.md', <<<'MD'
# First

## Purpose

[Other chapter](b.md)
[Duplicate heading](b.md#purpose)
[Second duplicate](b.md#purpose-1)
[Explicit heading](b.md#custom-target)
[Absent chapter](absent.md#purpose)
[External](https://example.org/b.md#purpose)
[Internal](#purpose)
[Wrong directory](other/b.md#purpose)
[Encoded path](../other/space%20name.md)
[Template-root path](other/space%20name.md)
[Explicit title override](b.md#different-id)
[Automatic title after override](b.md#override)
[Number-like explicit ID](b.md#purpose-7)
[Reference][chapter]

[chapter]: b.md#purpose

![Image](b.md)

`[Code](b.md#purpose)`

```markdown
[Fenced code](b.md#purpose)
```
MD);
$markdown .= $source('sections/b.md', "# Second\n\n## Purpose\n\n## Purpose\n\n## Explicit {#custom-target}\n"
    . "\n## Override {#different-id}\n\n## Override\n\n## Purpose {#purpose-7}\n");
$markdown .= $source('other/space name.md', "# Space\n");
$markdown .= $source('outer.md', "# Outer\n" . $source('nested/inner.md', "# Inner\n\n[Inside](../sections/b.md#purpose)\n")
    . "\n[After nested include](sections/b.md#purpose)\n");
$html = $render($markdown);
$check('root links target the included chapter opening', str_contains($html, 'href="#second">From root'));
$check('source-relative chapter links become internal', str_contains($html, 'href="#second">Other chapter'));
$check('global heading suffix is resolved from the local slug', str_contains($html, 'href="#purpose-1">Duplicate heading'));
$check('duplicate headings within a chapter resolve correctly', str_contains($html, 'href="#purpose-2">Second duplicate'));
$check('explicit heading IDs are preserved', str_contains($html, 'href="#custom-target">Explicit heading'));
$check('absent chapters are unchanged', str_contains($html, 'href="absent.md#purpose"'));
$check('external URLs are unchanged', str_contains($html, 'href="https://example.org/b.md#purpose"'));
$check('existing internal links are unchanged', str_contains($html, 'href="#purpose">Internal'));
$check('same basename in the wrong directory is not matched', str_contains($html, 'href="other/b.md#purpose"'));
$check('encoded source paths resolve', str_contains($html, 'href="#space">Encoded path'));
$check('existing template-root paths resolve', str_contains($html, 'href="#space">Template-root path'));
$check('explicit IDs do not consume an automatic heading slug',
    str_contains($html, 'href="#different-id">Explicit title override')
    && str_contains($html, 'href="#override">Automatic title after override'));
$check('explicit IDs resembling generated suffixes stay explicit',
    str_contains($html, 'href="#purpose-7">Number-like explicit ID'));
$check('reference-style links resolve', str_contains($html, 'href="#purpose-1">Reference'));
$check('images are unchanged', str_contains($html, 'src="b.md"'));
$plainText = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
$check('inline and fenced code examples are unchanged', str_contains($plainText, '[Code](b.md#purpose)')
    && str_contains($plainText, '[Fenced code](b.md#purpose)'));
$check('nested source context resolves correctly', str_contains($html, 'href="#purpose-1">Inside'));
$check('parent context is restored after nested includes', str_contains($html, 'href="#purpose-1">After nested include'));
$check('source markers do not leak into output', !str_contains($html, 'hoa-source:'));
$latex = $render($markdown, 'latex');
$check('the same resolver handles PDF/LaTeX links', str_contains($latex, '\\hyperlink{purpose-1}{Duplicate heading}'));
$unresolved = $render($source('a.md', "# First\n\n[Unknown](b.md#missing)\n")
    . $source('b.md', "# Second\n"));
$check('unknown fragments are not redirected to a different heading',
    str_contains($unresolved, 'href="b.md#missing"'));
$check('unknown fragments produce an explicit warning',
    str_contains($warnings, 'WARNING: Unresolved included-chapter link: b.md#missing'));
$plain = $render("# Plain\n\n[Existing](#plain)\n\n[External](https://example.org/doc.md)\n");
$check('documents without includes preserve existing links',
    str_contains($plain, 'href="#plain">Existing')
    && str_contains($plain, 'href="https://example.org/doc.md">External'));

$root = dirname(__DIR__) . '/authorfiles/1/templates/HOA_Directors_Survival_Kit/';
$expand = function (string $content) use (&$expand, $root, $source): string {
    return preg_replace_callback('#^[ \t]{0,3}(`{3,}|~{3,})[^\r\n]*\R.*?^[ \t]{0,3}\1[`~]*[ \t]*$|\{requireOnce\("([^"]+)"\)\}#ms', function (array $match) use (&$expand, $root, $source): string {
        if (!empty($match[1])) return $match[0];
        $content = file_get_contents($root . $match[2]);
        if ($content === false) {
            throw new RuntimeException('Cannot read included chapter: ' . $match[2]);
        }
        return $source($match[2], $expand($content));
    }, $content);
};
$examples = "```text\n{requireOnce(\"missing-example.md\")}\n```\n"
    . "~~~~\n{requireOnce(\"another-missing-example.md\")}\n~~~~\n"
    . "{requireOnce(\"sections/author/Shared_Content.md\")}\n";
$expandedExamples = $expand($examples);
$check('fenced include examples remain literal while actual includes expand',
    str_contains($expandedExamples, "```text\n{requireOnce(\"missing-example.md\")}\n```")
    && str_contains($expandedExamples, "~~~~\n{requireOnce(\"another-missing-example.md\")}\n~~~~")
    && str_contains($expandedExamples, '<!--hoa-source:start:sections%2Fauthor%2FShared_Content.md-->')
    && str_contains($expandedExamples, '# Shared Content: Write It Once, Use It Everywhere'));
$guide = $render($expand(file_get_contents($root . 'Administrators Guide.md')));
$check('actual Administrator guide links to Layer Separation internally',
    str_contains($guide, 'href="#layer-separation">Layer Separation')
    && str_contains($guide, 'id="layer-separation"'));
$check('the reported broken source-file link is gone',
    !str_contains($guide, 'href="Technical_Guide.md#layer-separation"'));
$check('the real template-root rollout reference resolves internally',
    !str_contains($guide, 'href="reference-rollout/CA_Official_Source_Paths.md"'));
$dom = new DOMDocument();
@$dom->loadHTML('<?xml encoding="UTF-8">' . $guide);
$xpath = new DOMXPath($dom);
$missing = [];
foreach ($xpath->query('//a[starts-with(@href, "#")]') as $link) {
    $id = substr($link->getAttribute('href'), 1);
    if ($id !== '' && !$dom->getElementById($id)) {
        $missing[] = $id;
    }
}
$check('every internal link in the assembled Administrator guide has a target', $missing === []);
if ($missing !== []) {
    echo 'Missing targets: ' . implode(', ', array_unique($missing)) . "\n";
}
$authorGuide = $render($expand(file_get_contents($root . 'Authors Guide.md')));
$authorGuideText = html_entity_decode(strip_tags($authorGuide), ENT_QUOTES | ENT_HTML5, 'UTF-8');
$check('Author guide preserves its fenced shared-content example',
    str_contains($authorGuideText, '{requireOnce("common/Firm disclaimer.md")}'));
$check('Author guide retains its link to the absent Technical Guide',
    str_contains($authorGuide, 'href="../admin/Technical_Guide.md"'));
$orientation = $render($source('sections/admin/Jurisdiction_Context_Orientation.md',
    file_get_contents($root . 'sections/admin/Jurisdiction_Context_Orientation.md')));
$check('shared chapters do not get fake anchors for absent Administrator chapters',
    str_contains($orientation, 'href="Technical_Guide.md"')
    && str_contains($orientation, 'href="Verify_Source_Process_Guide.md"'));
$check('source markers are also removed from the Author guide',
    !str_contains($authorGuide, 'hoa-source:'));

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
