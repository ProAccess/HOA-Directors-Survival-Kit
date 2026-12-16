<?php
declare(strict_types=1);

$_SERVER['REQUEST_METHOD'] = 'CLI';
chdir(dirname(__DIR__) . '/utilities');
require_once dirname(__DIR__) . '/utilities/file_functions.php';
error_reporting(E_ALL);
ini_set('display_errors', '1');

function checkWordField(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

$ns = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
$document = <<<XML
<w:document xmlns:w="$ns"><w:body>
  <w:p><w:r><w:t>Before.</w:t><w:fldChar w:fldCharType="begin"/><w:instrText xml:space="preserve"> IF </w:instrText></w:r>
    <w:fldSimple w:instr="MERGEFIELD mg_has"><w:r><w:instrText>cached flag</w:instrText></w:r></w:fldSimple>
    <w:r><w:instrText>= “true” "Administrative insulation—We let our </w:instrText></w:r>
    <w:fldSimple w:instr="MERGEFIELD mg_ref"><w:r><w:t>cached manager</w:t></w:r></w:fldSimple>
    <w:r><w:instrText xml:space="preserve"> work with </w:instrText><w:fldChar w:fldCharType="begin"/><w:instrText>MERGEFIELD mg_reference</w:instrText><w:fldChar w:fldCharType="separate"/><w:t>cached reference</w:t><w:fldChar w:fldCharType="end"/><w:instrText xml:space="preserve"> provides.</w:instrText></w:r>
  </w:p>
  <w:p><w:r><w:instrText>" "" </w:instrText><w:fldChar w:fldCharType="separate"/><w:t>cached outer result</w:t></w:r>
    <w:r><w:fldChar w:fldCharType="begin"/><w:instrText>MERGEFIELD cached_nested</w:instrText><w:fldChar w:fldCharType="separate"/><w:t>cached nested result</w:t><w:fldChar w:fldCharType="end"/></w:r>
  </w:p>
  <w:p><w:r><w:fldChar w:fldCharType="end"/><w:t>After.</w:t></w:r></w:p>
</w:body></w:document>
XML;
$result = convertWordXmlToFieldCodes($document);
$expected = '{IF {MERGEFIELD mg_has}= “true” "Administrative insulation—We let our {MERGEFIELD mg_ref} work with {MERGEFIELD mg_reference} provides.' . "\n\n" . '" ""}';
checkWordField($result['success'], $result['error'] ?? 'Extraction failed');
checkWordField($result['content'] === 'Before.' . $expected . "\n\nAfter.", $result['content']);
checkWordField(!str_contains($result['content'], 'cached'), 'Cached field results must never leak into the instruction or document.');

$broken = str_replace('<w:fldChar w:fldCharType="end"/><w:t>After.</w:t>', '<w:t>After.</w:t>', $document);
$failed = convertWordXmlToFieldCodes($broken);
checkWordField(!$failed['success'] && str_contains($failed['error'], 'unclosed field'), 'Unbalanced Word field markers must fail explicitly.');

$zip = new ZipArchive();
$source = dirname(__DIR__) . '/authorfiles/1/templates/Committees_Handbook/Committees.docx';
checkWordField($zip->open($source) === true, 'Could not open Committees Word fixture.');
$result = convertWordXmlToFieldCodes($zip->getFromName('word/document.xml'), null,
    $zip->getFromName('word/numbering.xml') ?: '', $zip->getFromName('word/styles.xml') ?: '');
$zip->close();
checkWordField($result['success'], $result['error'] ?? 'Fixture extraction failed');
$fields = array_values(array_filter($result['extractedFields'], static fn($field) => str_contains($field, 'Administrative insulation')));
checkWordField(count($fields) === 1, 'Expected one complete administrative-insulation IF field.');
checkWordField(str_contains($fields[0], '{MERGEFIELD mg_reference} provides.'), 'The complete branch and final merge field must survive extraction.');
checkWordField(str_ends_with($fields[0], '" ""}'), 'The original true-branch closing quote and empty false branch must be retained.');

if (in_array('--json', $argv, true)) {
    echo json_encode(['content' => $result['content'], 'field' => $fields[0]], JSON_THROW_ON_ERROR);
} else {
    echo "PASS cross-paragraph Word fields, mixed control runs, nested fields, cached results and real Committee IF extraction\n";
}
