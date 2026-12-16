<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

use HOAKit\CoverTextPatches;

function checkCoverPatch(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
    echo "PASS $message\n";
}

$original = '<svg xmlns="http://www.w3.org/2000/svg" width="300" height="200">'
    . '<rect width="300" height="200" fill="white"/>'
    . '<g id="hoakit-overlays"><text id="Title" data-cover-template-placeholder="{assn_name}" '
    . 'data-text="Old profile" x="10" y="20"><tspan>Old profile</tspan></text>'
    . '<g transform="translate(5 10)"><text style="fill:blue" data-cover-template-node="source" '
    . 'data-text="Old group"><tspan x="30" y="40">Old group</tspan></text></g></g></svg>';
$request = [
    'sha256' => hash('sha256', $original),
    'patches' => [
        ['path' => [1, 0], 'text_svg' => '<text xmlns="http://www.w3.org/2000/svg" fill="black" '
            . 'font-size="20"><tspan x="10" y="20">Current profile</tspan></text>'],
        ['path' => [1, 1, 0], 'group_text' => 'Current group'],
    ],
];
$rendered = CoverTextPatches::apply($original, $original, $request);
$doc = new DOMDocument();
$doc->loadXML($rendered);
$xp = new DOMXPath($doc);
$xp->registerNamespace('svg', 'http://www.w3.org/2000/svg');
$texts = $xp->query('//svg:text');
checkCoverPatch($texts->item(0)->textContent === 'Current profile'
    && $texts->item(0)->getAttribute('id') === 'Title'
    && $texts->item(0)->firstElementChild->getAttribute('x') === '10',
    'current text replaces old data while preserving its target and layout');
checkCoverPatch($texts->item(1)->textContent === 'Current group'
    && $texts->item(1)->getAttribute('style') === 'fill:blue'
    && !$texts->item(1)->hasAttribute('data-text')
    && $texts->item(1)->parentNode->getAttribute('transform') === 'translate(5 10)',
    'group text changes without losing its original styling or transform');
checkCoverPatch(!str_contains($rendered, 'Old profile') && !str_contains($rendered, 'Old group')
    && str_contains($original, 'Old profile'), 'rendering does not retain prior profile text or alter the source');

$sandwichOriginal = '<svg xmlns="http://www.w3.org/2000/svg"><g id="hoakit-overlays">'
    . '<text id="Title" data-fit-mode="sandwich" data-cover-template-placeholder="{assn_name}" '
    . 'data-text="Old profile"><tspan>Old profile</tspan></text>'
    . '<g data-cover-sandwich="1" data-cover-inherited-stroke="accent-dark"><line/><line/></g>'
    . '<text id="Other"><tspan>Other</tspan></text></g></svg>';
$sandwichRequest = [
    'sha256' => hash('sha256', $sandwichOriginal),
    'patches' => [
        ['path' => [0, 0], 'sandwich' => [12, 72, 10, 1.5, 40],
            'text_svg' => '<text xmlns="http://www.w3.org/2000/svg" fill="#123456" fill-opacity="0.5" '
                . 'transform="rotate(10 20 30)"><tspan>Current</tspan></text>'],
        ['path' => [0, 2], 'text_svg' => '<text xmlns="http://www.w3.org/2000/svg"><tspan>Other</tspan></text>'],
    ],
];
$sandwichOutput = CoverTextPatches::apply($sandwichOriginal, $sandwichOriginal, $sandwichRequest);
$sandwichDoc = new DOMDocument();
$sandwichDoc->loadXML($sandwichOutput);
$sandwichXpath = new DOMXPath($sandwichDoc);
$sandwichXpath->registerNamespace('svg', 'http://www.w3.org/2000/svg');
$lines = $sandwichXpath->query('//svg:g[@data-cover-sandwich="1"]/svg:line');
checkCoverPatch($lines->length === 2 && $lines->item(0)->getAttribute('x1') === '12'
    && $lines->item(0)->getAttribute('x2') === '72' && $lines->item(1)->getAttribute('y1') === '40'
    && $lines->item(0)->getAttribute('stroke') === '#123456'
    && $lines->item(0)->getAttribute('stroke-opacity') === '0.5'
    && $lines->item(0)->parentNode->getAttribute('transform') === 'rotate(10 20 30)'
    && str_contains($sandwichOutput, '>Other<'),
    'sandwich patch updates both rules without shifting other text paths');
$transparent = $sandwichRequest;
$transparent['patches'][0]['text_svg'] = str_replace('fill-opacity="0.5"', 'fill-opacity="0"',
    $transparent['patches'][0]['text_svg']);
$transparentOutput = CoverTextPatches::apply($sandwichOriginal, $sandwichOriginal, $transparent);
checkCoverPatch(str_contains($transparentOutput, 'stroke-opacity="0"'), 'transparent text keeps transparent borders');
$sandwichTemplate = $sandwichRequest;
$sandwichTemplate['patches'][0]['template_text'] = '{assn_name}';
$sandwichTemplate['patches'][0]['template_placeholder'] = '{assn_name}';
$sandwichTemplate['patches'][0]['text_svg'] = str_replace('Current', '{assn_name}',
    $sandwichTemplate['patches'][0]['text_svg']);
$sandwichTemplate['patches'][1]['template_text'] = 'Other';
$sandwichTemplate['patches'][1]['template_placeholder'] = null;
$result = CoverTextPatches::apply($sandwichOriginal, $sandwichOriginal, $sandwichTemplate, true);
checkCoverPatch(str_contains($result, 'data-fit-mode="sandwich"') && str_contains($result, '{assn_name}')
    && str_contains($result, 'data-cover-inherited-stroke="accent-dark"')
    && !str_contains($result, 'Old profile'), 'sandwich template preserves fitting and restores the expression');
foreach ([[12, 72, 10, -1, 40], [12, 'url(file:///etc/passwd)', 10, 1, 40], [12, 72, 40, 1, 10]] as $geometry) {
    $bad = $sandwichRequest;
    $bad['patches'][0]['sandwich'] = $geometry;
    try {
        CoverTextPatches::apply($sandwichOriginal, $sandwichOriginal, $bad);
        throw new LogicException('Invalid sandwich geometry was accepted.');
    } catch (RuntimeException $error) {
        checkCoverPatch(true, 'invalid sandwich geometry is rejected');
    }
}
$bad = $sandwichRequest;
$bad['patches'][0] = ['path' => [0, 0], 'group_text' => 'Current'];
try {
    CoverTextPatches::apply($sandwichOriginal, $sandwichOriginal, $bad);
    throw new LogicException('A sandwich text update without borders was accepted.');
} catch (RuntimeException $error) {
    checkCoverPatch(true, 'sandwich text cannot bypass border updates');
}

$invalidRequests = [
    array_replace($request, ['sha256' => str_repeat('0', 64)]),
    array_replace($request, ['patches' => [$request['patches'][0]]]),
    array_replace($request, ['patches' => [$request['patches'][0], $request['patches'][0]]]),
    array_replace($request, ['patches' => [
        ['path' => [1, 0], 'text_svg' => '<text xmlns="http://www.w3.org/2000/svg" href="file:///etc/passwd"/>'],
        $request['patches'][1],
    ]]),
    array_replace($request, ['patches' => [
        ['path' => [1, 0], 'text_svg' => '<text xmlns="http://www.w3.org/2000/svg"><image href="file:///etc/passwd"/></text>'],
        $request['patches'][1],
    ]]),
];
foreach ($invalidRequests as $invalid) {
    try {
        CoverTextPatches::apply($original, $original, $invalid);
        throw new LogicException('An unsafe or incomplete cover update was accepted.');
    } catch (RuntimeException $error) {
        checkCoverPatch(true, 'unsafe, stale, duplicate, or incomplete update is rejected');
    }
}

$groupSource = '<text xmlns="http://www.w3.org/2000/svg" data-text="{assn_name}">'
    . '<tspan x="30" y="40">{assn_name}</tspan></text>';
$templateOriginal = '<svg xmlns="http://www.w3.org/2000/svg"><g id="hoakit-overlays">'
    . '<text id="Title" data-x="12" data-y="24" data-width="100" data-height="30" '
    . 'data-cover-template-placeholder="{assn_name}" data-text="Test association" '
    . 'data-cover-original-text="Test association" data-text-override="1"><tspan>Test association</tspan></text>'
    . '<g transform="translate(5 10)"><text style="fill:blue" data-text="Test group" '
    . 'data-cover-template-node="' . htmlspecialchars($groupSource, ENT_QUOTES | ENT_XML1, 'UTF-8')
    . '"><tspan>Test group</tspan></text></g></g></svg>';
$templateRequest = [
    'sha256' => hash('sha256', $templateOriginal),
    'patches' => [
        ['path' => [0, 0], 'template_text' => '{assn_name}', 'template_placeholder' => '{assn_name}',
            'text_svg' => '<text xmlns="http://www.w3.org/2000/svg" fill="black"><tspan x="12" y="24">{assn_name}</tspan></text>'],
        ['path' => [0, 1, 0], 'group_text' => '{assn_name}'],
    ],
];
$template = CoverTextPatches::apply($templateOriginal, $templateOriginal, $templateRequest, true);
$doc = new DOMDocument();
$doc->loadXML($template);
$xp = new DOMXPath($doc);
$xp->registerNamespace('svg', 'http://www.w3.org/2000/svg');
$texts = $xp->query('//svg:text');
checkCoverPatch($texts->item(0)->getAttribute('data-text') === '{assn_name}'
    && $texts->item(0)->getAttribute('data-cover-original-text') === '{assn_name}'
    && $texts->item(0)->getAttribute('data-width') === '100'
    && !$texts->item(0)->hasAttribute('data-text-override'),
    'reusable text restores its expression and keeps edited geometry');
checkCoverPatch($texts->item(1)->textContent === '{assn_name}'
    && $texts->item(1)->firstElementChild->getAttribute('x') === '30'
    && $texts->item(1)->getAttribute('style') === 'fill:blue'
    && $texts->item(1)->parentNode->getAttribute('transform') === 'translate(5 10)',
    'reusable group restores authored text while keeping group formatting');
checkCoverPatch(!str_contains($template, 'Test association') && !str_contains($template, 'Test group')
    && str_contains($templateOriginal, 'Test association'), 'reusable artwork excludes test-profile text without changing its source');
$mismatch = $templateRequest;
$mismatch['patches'][0]['template_placeholder'] = 'Different';
try {
    CoverTextPatches::apply($templateOriginal, $templateOriginal, $mismatch, true);
    throw new LogicException('A mismatched reusable placeholder was accepted.');
} catch (RuntimeException $error) {
    checkCoverPatch(true, 'reusable patches reject a mismatched placeholder');
}
$unsafeSource = str_replace('<tspan x="30"', '<tspan href="file:///etc/passwd" x="30"', $groupSource);
$unsafeOriginal = str_replace(htmlspecialchars($groupSource, ENT_QUOTES | ENT_XML1, 'UTF-8'),
    htmlspecialchars($unsafeSource, ENT_QUOTES | ENT_XML1, 'UTF-8'), $templateOriginal);
$unsafeRequest = $templateRequest;
$unsafeRequest['sha256'] = hash('sha256', $unsafeOriginal);
try {
    CoverTextPatches::apply($unsafeOriginal, $unsafeOriginal, $unsafeRequest, true);
    throw new LogicException('An unsafe reusable group was accepted.');
} catch (RuntimeException $error) {
    checkCoverPatch(true, 'reusable groups cannot introduce external references');
}
