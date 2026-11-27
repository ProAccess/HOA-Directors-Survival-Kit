<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

require_once __DIR__ . '/../docs_factory/utilities/shared_content.php';

try {
    $root = $argv[1] ?? '';
    $template = $argv[2] ?? '';
    $issues = sharedContentPackagingIssues($root, $template);
    if ($issues) {
        throw new RuntimeException('Shared content is not ready. Open Manage shared content for this template: '
            . implode(' ', $issues));
    }
    $status = sharedContentStatus($root, $template);
    foreach ($status['files'] as $file) {
        echo $file['path'], "\0";
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'Shared content deployment refused: ' . $e->getMessage() . "\n");
    exit(1);
}
