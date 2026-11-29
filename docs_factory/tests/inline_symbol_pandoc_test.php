<?php

$base = dirname(__DIR__, 2);
$input = <<<'MD'
# Heading ☐(s12pt)

Text ☐(s1.4x, c#336699, y-2px) ☐(optional, please)
and [☑(1.3)](https://example.com) **☒** `☐(1.3)`
![☐(1.3)](image.png)

```
☐(1.3)
```
MD;
$process = proc_open([
    getenv('PANDOC_BIN') ?: 'pandoc', '-f', 'markdown', '-t', 'json',
    '--lua-filter=docs_factory/tests/fixtures/inline_symbol_parser_filter.lua'
], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, $base);
if (!is_resource($process)) {
    throw new RuntimeException('Cannot start Pandoc.');
}
fwrite($pipes[0], $input);
fclose($pipes[0]);
$output = stream_get_contents($pipes[1]);
fclose($pipes[1]);
$errors = stream_get_contents($pipes[2]);
fclose($pipes[2]);
if (proc_close($process) !== 0) {
    throw new RuntimeException("Pandoc failed: $errors");
}
$document = json_decode($output, true, 512, JSON_THROW_ON_ERROR);
$nodes = [];
$walk = static function ($value) use (&$walk, &$nodes): void {
    if (!is_array($value)) return;
    if (isset($value['t'])) $nodes[$value['t']][] = $value;
    foreach ($value as $child) $walk($child);
};
$walk($document);
$spans = $nodes['Span'] ?? [];
$checks = [
    'heading, paragraph, link, and bold symbols are transformed' => count($spans) === 5,
    'inline code is unchanged' => ($nodes['Code'][0]['c'][1] ?? null) === '☐(1.3)',
    'fenced code is unchanged' => ($nodes['CodeBlock'][0]['c'][1] ?? null) === '☐(1.3)',
    'image alternative text is unchanged' => ($nodes['Image'][0]['c'][1][0]['c'] ?? null) === '☐(1.3)',
    'link destination is preserved' => ($nodes['Link'][0]['c'][2][0] ?? null) === 'https://example.com',
    'parenthetical survives with spaces' => str_contains(json_encode($document, JSON_UNESCAPED_UNICODE), '(optional,'),
];
$attributes = $spans[1]['c'][0][2] ?? [];
$attributes = array_column($attributes, 1, 0);
$checks['split options retain size, color, and offset'] = ($attributes['size'] ?? null) === '1.4'
    && ($attributes['color'] ?? null) === '#336699' && ($attributes['offset'] ?? null) === '-2';
$failed = false;
foreach ($checks as $label => $ok) {
    echo ($ok ? 'PASS ' : 'FAIL ') . $label . "\n";
    $failed = $failed || !$ok;
}
exit($failed ? 1 : 0);
