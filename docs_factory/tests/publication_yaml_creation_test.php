<?php

chdir(dirname(__DIR__, 2));
require_once 'docs_factory/utilities/publications_manifest.php';

$directory = sys_get_temp_dir() . '/hoakit-publication-yaml-' . bin2hex(random_bytes(6));
if (!mkdir($directory, 0700)) {
    throw new RuntimeException('Cannot create publication YAML test directory.');
}

$target = $directory . '/Guide_YAML.yaml';
$content = "title: Guide\nsubtitle: A test\n";
$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
    echo "PASS $message\n";
};

try {
    $partialWriter = static function ($handle, string $chunk): int {
        fwrite($handle, substr($chunk, 0, 5));
        return 0;
    };
    $assert(!createPublicationYamlFile($target, $content, $partialWriter),
        'failed staged YAML write returns failure');
    $assert(!file_exists($target), 'failed staged YAML write leaves no partial target');
    $temporaryFiles = array_values(array_filter(
        scandir($directory) ?: [],
        static fn(string $name): bool => str_starts_with($name, '.publication-yaml-')
    ));
    $assert($temporaryFiles === [], 'failed staged YAML write removes its temporary file');

    $assert(createPublicationYamlFile($target, $content),
        'retry creates YAML after a failed staged write');
    $assert(file_get_contents($target) === $content, 'created YAML contains the complete content');
    $assert(!createPublicationYamlFile($target, 'replacement'),
        'YAML creation does not replace an existing target');
    $assert(file_get_contents($target) === $content,
        'failed replacement leaves the original YAML unchanged');
} finally {
    foreach (array_diff(scandir($directory) ?: [], ['.', '..']) as $name) {
        unlink($directory . '/' . $name);
    }
    rmdir($directory);
}
