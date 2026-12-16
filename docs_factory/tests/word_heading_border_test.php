<?php

$root = dirname(__DIR__, 2);
$reference = $root . '/docs_factory/gendocs/templates/reference_template.dotx';
$assertHeading = static function (string $path, string $styleId = 'Heading1', string $spacing = '3'): void {
    $zip = new ZipArchive();
    if ($zip->open($path) !== true) throw new RuntimeException("Cannot open Word package: $path");
    try {
        $xml = $zip->getFromName('word/styles.xml');
        $document = new DOMDocument();
        if ($xml === false || !$document->loadXML($xml, LIBXML_NONET)) {
            throw new RuntimeException('Cannot read Word styles.');
        }
        $namespace = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('w', $namespace);
        $heading = '/w:styles/w:style[@w:styleId="' . $styleId . '"]';
        $color = $xpath->query($heading . '/w:rPr/w:color')->item(0);
        $border = $xpath->query($heading . '/w:pPr/w:pBdr/w:bottom')->item(0);
        if (!$color instanceof DOMElement || !$border instanceof DOMElement) {
            throw new RuntimeException('Heading 1 color or bottom border is missing.');
        }
        foreach (['val' => 'color', 'themeColor' => 'themeColor', 'themeTint' => 'themeTint', 'themeShade' => 'themeShade'] as $text => $line) {
            if ($color->getAttributeNS($namespace, $text) !== $border->getAttributeNS($namespace, $line)) {
                throw new RuntimeException("Heading 1 text and border disagree on $line.");
            }
        }
        if ($border->getAttributeNS($namespace, 'val') !== 'single'
            || $border->getAttributeNS($namespace, 'sz') !== '4'
            || $border->getAttributeNS($namespace, 'space') !== $spacing) {
            throw new RuntimeException('Heading 1 border geometry changed.');
        }
    } finally {
        $zip->close();
    }
};
$assertHeading($reference);
$assertHeading($reference, 'Title', '9');
echo "PASS reference Heading 1 border matches text color and preserves geometry\n";
echo "PASS reference Title border matches text color and preserves geometry\n";
$output = tempnam(sys_get_temp_dir(), 'hoa-heading-border-');
if ($output === false) throw new RuntimeException('Cannot create Word test output.');
try {
    $process = proc_open([
        getenv('PANDOC_BIN') ?: 'pandoc', '-f', 'markdown', '-t', 'docx',
        '--reference-doc=' . $reference, '-o', $output
    ], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
    if (!is_resource($process)) throw new RuntimeException('Cannot start Pandoc.');
    fwrite($pipes[0], "---\ntitle: Title color test\n---\n\n# Heading color test\n\nBody text.\n");
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]); fclose($pipes[1]);
    $stderr = stream_get_contents($pipes[2]); fclose($pipes[2]);
    if (proc_close($process) !== 0) throw new RuntimeException("Pandoc failed: $stderr $stdout");
    $assertHeading($output);
    $assertHeading($output, 'Title', '9');
    echo "PASS generated Word Heading 1 retains matching theme color\n";
    echo "PASS generated Word Title retains matching theme color\n";
} finally {
    if (!unlink($output)) error_log("Cannot remove Word test output: $output");
}
