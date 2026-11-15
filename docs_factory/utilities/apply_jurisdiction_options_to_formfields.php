<?php
declare(strict_types=1);

require __DIR__ . '/../../vendor/autoload.php';

try {
    $result = \HOAKit\JurisdictionSync::applyToFormfields();
    printf("Wrote %s (%d bytes)\nBackup: %s\n", $result['path'], $result['bytes'], $result['backup']);
} catch (\RuntimeException $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
}
