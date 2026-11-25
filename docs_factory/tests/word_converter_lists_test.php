<?php
declare(strict_types=1);

error_reporting(E_ALL & ~E_DEPRECATED & ~E_WARNING & ~E_NOTICE);
$_SERVER['REQUEST_METHOD'] = 'CLI';
chdir(dirname(__DIR__) . '/utilities');
require_once dirname(__DIR__) . '/utilities/file_functions.php';
error_reporting(E_ALL);
ini_set('display_errors', '1');

function checkWordList(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

$ns = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
$numbering = <<<XML
<w:numbering xmlns:w="$ns">
  <w:abstractNum w:abstractNumId="10">
    <w:lvl w:ilvl="0"><w:numFmt w:val="bullet"/></w:lvl>
    <w:lvl w:ilvl="1"><w:numFmt w:val="decimal"/></w:lvl>
  </w:abstractNum>
  <w:abstractNum w:abstractNumId="11"><w:lvl w:ilvl="0"><w:numFmt w:val="decimal"/></w:lvl></w:abstractNum>
  <w:num w:numId="2"><w:abstractNumId w:val="10"/></w:num>
  <w:num w:numId="3"><w:abstractNumId w:val="11"/></w:num>
  <w:num w:numId="4"><w:abstractNumId w:val="11"/><w:lvlOverride w:ilvl="0"><w:lvl><w:numFmt w:val="bullet"/></w:lvl></w:lvlOverride></w:num>
</w:numbering>
XML;
$styles = <<<XML
<w:styles xmlns:w="$ns">
  <w:style w:styleId="BaseList"><w:pPr><w:numPr><w:numId w:val="2"/></w:numPr></w:pPr></w:style>
  <w:style w:styleId="DerivedList"><w:basedOn w:val="BaseList"/></w:style>
</w:styles>
XML;
$document = <<<XML
<w:document xmlns:w="$ns"><w:body>
  <w:p><w:pPr><w:numPr><w:numId w:val="2"/></w:numPr></w:pPr><w:r><w:t>Bullet</w:t></w:r></w:p>
  <w:p><w:pPr><w:numPr><w:ilvl w:val="1"/><w:numId w:val="2"/></w:numPr></w:pPr><w:r><w:t>Nested number</w:t></w:r></w:p>
  <w:p><w:pPr><w:numPr><w:numId w:val="3"/></w:numPr></w:pPr><w:r><w:t>Number</w:t></w:r></w:p>
  <w:p><w:pPr><w:numPr><w:numId w:val="4"/></w:numPr></w:pPr><w:r><w:t>Override</w:t></w:r></w:p>
  <w:p><w:pPr><w:pStyle w:val="DerivedList"/></w:pPr><w:r><w:t>Styled</w:t></w:r></w:p>
  <w:p><w:pPr><w:pStyle w:val="DerivedList"/><w:numPr><w:numId w:val="0"/></w:numPr></w:pPr><w:r><w:t>Not a list</w:t></w:r></w:p>
  <w:p><w:fldSimple w:instr=" IF { MERGEFIELD state } = &quot;CA&quot; &quot;Yes&quot; &quot;No&quot; "><w:r><w:t>Yes</w:t></w:r></w:fldSimple></w:p>
  <w:p><w:r><w:t>Pre</w:t></w:r><w:r><w:t>fix</w:t></w:r><w:r><w:fldChar w:fldCharType="begin"/></w:r><w:r><w:instrText xml:space="preserve"> IF </w:instrText></w:r><w:fldSimple w:instr="MERGEFIELD state \\* MERGEFORMAT"/><w:r><w:instrText xml:space="preserve"> = "CA" "Hello </w:instrText></w:r><w:fldSimple w:instr="MERGEFIELD Community"/><w:r><w:instrText>" "No" </w:instrText></w:r><w:r><w:fldChar w:fldCharType="separate"/></w:r><w:r><w:t>cached result</w:t></w:r><w:r><w:fldChar w:fldCharType="end"/></w:r></w:p>
</w:body></w:document>
XML;
$result = convertWordXmlToFieldCodes($document, null, $numbering, $styles);
checkWordList($result['success'], $result['error'] ?? 'Extraction failed');
checkWordList($result['content'] === "- Bullet\n\n    1. Nested number\n\n1. Number\n\n- Override\n\n- Styled\n\nNot a list\n\n{IF { MERGEFIELD state } = \"CA\" \"Yes\" \"No\"}\n\nPrefix{IF {MERGEFIELD state \\* MERGEFORMAT} = \"CA\" \"Hello {MERGEFIELD Community}\" \"No\"}", $result['content']);
checkWordList($result['warnings'] === [], 'Unexpected warning');
$missing = convertWordXmlToFieldCodes($document);
checkWordList($missing['success'] && count($missing['warnings']) > 0, 'Missing numbering must be reported');
checkWordList(!str_contains($missing['content'], '- Bullet') && !str_contains($missing['content'], '1. Bullet'), 'Do not guess list type');
echo "PASS Word numbering, styles, nesting, simple fields and missing metadata warnings\n";
