<?php
require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

$handler = new HOAKit\TemplateExpressionHandler();
foreach ([
    '{position=float-right width=50% adjust_frame_ht=2 close_frame}',
    '{width=50% position=float-left adjust_frame_ht=-2 close_frame}',
    '{width==50% position==float-left adjust_frame_ht==-2 close_frame}',
    '{width=40% pdf_anchor_strict close_frame}',
] as $options) {
    $result = $handler->processTemplate($options, []);
    if ($result['hasErrors'] || $result['processedContent'] !== $options) {
        throw new RuntimeException('Image options were evaluated: ' . $options);
    }
}
$math = $handler->processTemplate('{3 + 2}', []);
if ($math['hasErrors'] || trim($math['processedContent']) !== '5') {
    throw new RuntimeException('Mathematical expressions must still evaluate to 5.');
}
$invalid = $handler->processTemplate('{missing_variable}', []);
if (!$invalid['hasErrors']) {
    throw new RuntimeException('Real expression errors must remain visible.');
}
echo "PASS Symfony image boolean options, math and real error reporting\n";
