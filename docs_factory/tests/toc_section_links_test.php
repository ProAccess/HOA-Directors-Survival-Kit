<?php

chdir(dirname(__DIR__, 2));
require_once 'docs_factory/config.php';
require_once 'docs_factory/utilities/legal_maint.php';

$pass = 0;
$fail = 0;
$check = function (string $label, bool $ok) use (&$pass, &$fail): void {
    echo ($ok ? '  PASS  ' : '  FAIL  ') . $label . "\n";
    $ok ? $pass++ : $fail++;
};

$html = <<<'HTML'
<a href="/arkansas-horizontal-property-act-title-18-subtitle-2-chapter-13">18-13-103 Establishment</a>
<a href="/arkansas-horizontal-property-act-title-18-subtitle-2-section-104">18-13-104 Master deed</a>
<a href="https://example.com/18-13-104">18-13-104 external</a>
<a href="/other">18-13-105 unrelated label</a>
HTML;

$links = sourceDiscoveryExtractSectionLinks(
    $html,
    'https://www.hopb.co/arkansas-horizontal-property-act-title-18-subtitle-2-chapter-13',
    '18-13-104'
);

$check('finds the same-site section link', count($links) === 1 && $links[0] === 'https://www.hopb.co/arkansas-horizontal-property-act-title-18-subtitle-2-section-104');
$check('does not return the TOC URL', !in_array('https://www.hopb.co/arkansas-horizontal-property-act-title-18-subtitle-2-chapter-13', $links, true));
$check('rejects a cross-site link', !in_array('https://example.com/18-13-104', $links, true));

$sectionHtml = '<div class="contents">'
    . '18-13-101 Title. 18-13-102 Definitions. 18-13-103 Establishment. 18-13-104 Master deed. '
    . '18-13-105 Plans. 18-13-106 Additional units. 18-13-107 Waiver. 18-13-108 Bylaws. '
    . '18-13-109 Modification. 18-13-110 Receipts. 18-13-111 Status. 18-13-112 Ownership. '
    . '18-13-113 Joint ownership. 18-13-114 Common elements. 18-13-115 Conveyances. '
    . '18-13-116 Assessments. 18-13-117 Insurance. 18-13-118 Reconstruction. '
    . '18-13-119 Costs. 18-13-120 Taxation.</div>'
    . '<h2>§ 18-13-101 Title.</h2><p>This chapter shall be known as the Horizontal Property Act.</p>';
$found = [];
$excerpts = extractSectionExcerptsByDom($sectionHtml, ['18-13-101'], 1000, $found);
$check('skips a navigator and extracts the short section body', count($excerpts) === 1 && str_contains($excerpts[0], 'This chapter shall be known'));

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
