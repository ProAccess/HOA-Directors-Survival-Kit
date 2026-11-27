<?php

/**
 * Package an author's template and submit it to the publication catalog.
 *
 * Command line only. deploy-template.sh runs this inside the production container
 * after syncing a template's source folder, so locally developed templates reach
 * the catalog through the same validation as Package & Publish:
 *
 *   php docs_factory/utilities/submit_template_cli.php --author 1 --template Directors_Handbook
 *
 * Exit codes: 0 submitted (validation issues are reported, not fatal), 1 failed.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

chdir(dirname(__DIR__, 2));
require_once 'vendor/autoload.php';
require_once 'docs_factory/config.php';
require_once 'hoa_kit_db.php';
require_once 'docs_factory/utilities/catalog_submission.php';

$options = getopt('', ['author:', 'template:']);
$authorId = (int)($options['author'] ?? 0);
$templateName = (string)($options['template'] ?? '');
if ($authorId <= 0 || $templateName === '') {
    fwrite(STDERR, "Usage: php docs_factory/utilities/submit_template_cli.php --author <id> --template <TemplateFolder>\n");
    exit(1);
}

// Packaging logs every file it copies; keep that detail out of the summary.
$logFile = sys_get_temp_dir() . '/submit_template_cli.log';
file_put_contents($logFile, '');
ini_set('error_log', $logFile);

try {
    $package = packageTemplateForPublication($authorId, $templateName, '', getAuthorfilesTemplatesPath($authorId));
    if (empty($package['success'])) {
        throw new RuntimeException((string)($package['message'] ?? 'Packaging failed.'));
    }
    echo "Packaged {$templateName}: " . count($package['copied_files'] ?? []) . " files\n";
    foreach ($package['package_info']['thumbnail_warnings'] ?? [] as $warning) {
        fwrite(STDERR, "Catalog thumbnail advisory: {$warning}\n");
    }

    $result = submitTemplateToCatalog($authorId, $templateName, $path_authorfiles, $path_publications);
    foreach ($result['publications'] as $entry) {
        printf(
            "  pub_id %d  %-40s %s, %s\n",
            $entry['pub_id'],
            $entry['publication_key'],
            $entry['created'] ? 'created' : 'updated',
            $entry['enabled'] ? 'enabled' : 'disabled'
        );
    }
    foreach ($result['validation']['issues'] as $issue) {
        echo "  Validation issue: {$issue}\n";
    }
    foreach ($result['warnings'] ?? [] as $warning) {
        fwrite(STDERR, "  Warning: {$warning}\n");
    }
    echo $result['message'] . "\n";
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, "Template submission failed: " . $e->getMessage() . "\n(Details: {$logFile})\n");
    exit(1);
}
