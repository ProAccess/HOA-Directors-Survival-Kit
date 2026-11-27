<?php

/**
 * Shared content endpoint for the Publish page (author mode).
 *
 * summary: attention counts for the listed templates
 * status:  one template's copies, missing references and available library files
 * apply:   add, update, update_all, use_library or save_to_library (see shared_content.php)
 */

declare(strict_types=1);

session_start();
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../../hoa_kit_db.php';
require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/shared_content.php';
require_once __DIR__ . '/publication_retirement.php';

header('Content-Type: application/json');
header('Cache-Control: no-store');

function sharedContentRespond(int $code, array $body): never
{
    http_response_code($code);
    echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sharedContentRespond(405, ['success' => false, 'error' => 'POST required.']);
}
$authorId = (int)($_SESSION['author_id'] ?? 0);
if (empty($_SESSION['login']) || !hoaIsAuthorMode() || $authorId <= 0) {
    sharedContentRespond(403, ['success' => false, 'error' => 'Sign in and use author mode to manage shared content.']);
}
if (empty($_SESSION['author_catalog_csrf']) || !hash_equals($_SESSION['author_catalog_csrf'], (string)($_POST['csrf'] ?? ''))) {
    sharedContentRespond(403, ['success' => false, 'error' => 'Your session expired. Reload Publish and try again.']);
}

$templatesRoot = getAuthorfilesTemplatesPath($authorId);
$libraryPath = sharedContentLibraryPath($templatesRoot);
$action = (string)($_POST['action'] ?? '');

try {
    if ($action === 'summary') {
        $folders = json_decode((string)($_POST['templates'] ?? '[]'), true);
        if (!is_array($folders) || count($folders) > 500) {
            throw new InvalidArgumentException('A list of templates is required.');
        }
        $summary = [];
        foreach ($folders as $folder) {
            if (!is_string($folder)) continue;
            try {
                $status = sharedContentStatus($templatesRoot, $folder);
                $summary[$folder] = ['files' => count($status['files']), 'missing' => count($status['missing']),
                    'attention' => $status['attention']];
            } catch (InvalidArgumentException | RuntimeException $e) {
                $summary[$folder] = ['error' => $e->getMessage()];
            } catch (Throwable $e) {
                error_log('shared_content_actions summary: ' . $e->getMessage());
                $summary[$folder] = ['error' => 'Shared content status is unavailable.'];
            }
        }
        sharedContentRespond(200, ['success' => true, 'templates' => $summary]);
    }

    $folder = (string)($_POST['templateName'] ?? '');
    if ($action === 'status') {
        // Create the library on first use so authors can open it in the editor.
        if (!is_dir($libraryPath)) {
            guardCatalogWritePaths([$libraryPath], $path_authorfiles, $authorId);
            if (!mkdir($libraryPath, 0755, true) && !is_dir($libraryPath)) {
                throw new RuntimeException('Cannot create the shared content library folder.');
            }
        }
        sharedContentRespond(200, ['success' => true, 'status' => sharedContentStatus($templatesRoot, $folder)]);
    }

    if ($action === 'apply') {
        $templatePath = sharedContentTemplatePath($templatesRoot, $folder);
        assertCatalogTemplateWritable($authorId, $folder);
        guardCatalogWritePaths([$templatePath . '/' . SHARED_CONTENT_TEMPLATE_FOLDER, $libraryPath], $path_authorfiles, $authorId);
        $expected = static fn(string $key): ?string => array_key_exists($key, $_POST) ? (string)$_POST[$key] : null;
        $result = sharedContentApply($templatesRoot, $folder, (string)($_POST['operation'] ?? ''), (string)($_POST['path'] ?? ''),
            $expected('expected_local'), $expected('expected_library'));
        sharedContentRespond(200, ['success' => true] + $result + ['status' => sharedContentStatus($templatesRoot, $folder)]);
    }

    throw new InvalidArgumentException('Unknown shared content action.');
} catch (InvalidArgumentException $e) {
    sharedContentRespond(400, ['success' => false, 'error' => $e->getMessage()]);
} catch (RuntimeException $e) {
    sharedContentRespond(409, ['success' => false, 'error' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log('shared_content_actions: ' . $e->getMessage());
    sharedContentRespond(500, ['success' => false, 'error' => 'Shared content could not be updated. Please try again.']);
}
