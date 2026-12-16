<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';
require_once dirname(__DIR__) . '/config.php';

use HOAKit\ProfilePreviewProofRenderer;

function renderCheck(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

$renderer = new ProfilePreviewProofRenderer();
$values = [
    'name' => '<img src=x onerror=alert(1)> & "friends"',
    'count' => '2',
    'word' => '<em>home</em>',
    'flag' => false,
    'empty' => null,
];
$html = $renderer->render(
    '<EM>Welcome {name}</EM><BR />{conditionalPlural("count", 2, word, ", ")}<br>{flag}|{empty}',
    $values
);
renderCheck($html === '<em>Welcome &lt;img src=x onerror=alert(1)&gt; &amp; &quot;friends&quot;</em>' .
    '<br>two &lt;em&gt;home&lt;/em&gt;s, <br>false|', 'Proof markup or value escaping changed.');

$hostile = '<script>alert(1)</script><img src=x onerror=alert(1)>' .
    '<em onclick="alert(1)">bad</em><a href="javascript:alert(1)">link</a>' .
    '<svg onload=alert(1)></svg><!-- comment --><br onmouseover="alert(1)">';
$safe = $renderer->render($hostile, []);
renderCheck(!str_contains($safe, '<script') && !str_contains($safe, '<img') &&
    !str_contains($safe, '<a ') && !str_contains($safe, '<svg') &&
    !str_contains($safe, '<!--') && !str_contains($safe, '<br onmouseover'),
    'Unapproved literal markup must not become HTML.');
renderCheck(str_contains($safe, '&lt;em onclick=') && str_contains($safe, '</em>'),
    'An attribute-bearing tag must be escaped rather than accepted.');
renderCheck($renderer->render('<em{value}>', ['value' => ' onclick="alert(1)"']) ===
    '&lt;em onclick=&quot;alert(1)&quot;&gt;', 'Expressions must not assemble markup.');
renderCheck($renderer->render('{ifThen(true, "<br>", "")}', []) === '&lt;br&gt;',
    'Expression-produced markup must be escaped.');
renderCheck($renderer->render('{ifThen(true, "a}b", "")}', []) === 'a}b',
    'A quoted closing brace must not end an expression.');
renderCheck($renderer->render('<em>One & two</em><br/>', []) === '<em>One &amp; two</em><br>',
    'Literal text and approved markup must be preserved safely.');

foreach (['Broken {name', 'Nested {{name}}', '{unknown}', '{let("name", "changed")}',
    '{conditionalPlural("unknown", 1, "home", "")}'] as $bad) {
    try {
        $renderer->render($bad, $values);
        throw new RuntimeException("Invalid proof was accepted: $bad");
    } catch (InvalidArgumentException $expected) {
        renderCheck(str_contains(strtolower($expected->getMessage()), 'proof'), 'Proof errors must identify their context.');
    }
}
try {
    $renderer->render(str_repeat('{name}', 201), $values);
    throw new RuntimeException('An oversized proof expression batch was accepted.');
} catch (InvalidArgumentException $expected) {
    renderCheck(str_contains($expected->getMessage(), '200'), 'Proof batch limit must be explicit.');
}
try {
    $renderer->render('plain', ['name' => ['nested' => true]]);
    throw new RuntimeException('An invalid snapshot without expressions was accepted.');
} catch (InvalidArgumentException $expected) {
    renderCheck(str_contains($expected->getMessage(), 'Proof values'), 'Proof snapshots must always be validated.');
}

$definition = json_decode(file_get_contents(dirname(__DIR__) . '/formfields.json'), true, 512, JSON_THROW_ON_ERROR);
$profileValues = [];
$types = [];
foreach ($definition as $section) {
    foreach ($section as $name => $field) {
        if (!is_array($field) || !isset($field['type'])) continue;
        $types[$name] = $field['type'];
        if (in_array($field['type'], ['checkbox', 'checkbox_h'], true)) {
            $options = array_fill_keys(array_keys($field['options'] ?? []), false);
            $profileValues[$name] = count($options) === 1 ? false : $options;
        } else {
            $profileValues[$name] = $field['default_value'] ?? '';
        }
    }
}
$profileValues['formal_name'] = '<unsafe>';
$profileValues['clubhouses'] = '2';
$profileValues['clubhouse_ref'] = 'clubhouse';
$rendered = [];
foreach ($definition as $name => $section) {
    if (isset($section['section_proof'])) {
        $rendered[$name] = $renderer->render($section['section_proof'], $profileValues, $types);
    }
}
renderCheck(count($rendered) === 5, 'All current section proofs must render.');
renderCheck(str_contains($rendered['ar_GovDocs_fields'], '&lt;unsafe&gt;') &&
    str_contains($rendered['ar_GovDocs_fields'], '<em>') &&
    str_contains($rendered['ar_GovDocs_fields'], '<br><br>'), 'Current proof markup or escaping changed.');
renderCheck(str_contains($rendered['ar_Assets_fields'], 'two clubhouses, '),
    'Current assets proof must use the draft snapshot.');

echo "PASS isolated proof rendering, current sections, unsafe markup and errors\n";
