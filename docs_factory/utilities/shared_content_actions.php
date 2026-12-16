<?php

/**
 * Shared content endpoint for the Publish page (author mode).
 *
 * summary: attention counts for the listed templates
 * status:  one template's copies, missing references and available library files
 * apply:   add, ensure, update, update_all, use_library or save_to_library (see shared_content.php)
 * library: the library's files, for the include and image pickers
 * library_usage / propagate: templates holding a library file; update their unedited copies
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
                $review = sharedContentReview(sharedContentTemplatePath($templatesRoot, $folder));
                $needsRetest = [];
                if ($review['revision'] !== '') {
                    $manifest = loadPublicationsManifest(sharedContentTemplatePath($templatesRoot, $folder));
                    foreach ($manifest['publications'] ?? [] as $publication) {
                        $entry = $publication['entry_file'] ?? '';
                        if (is_string($entry) && $entry !== '' && ($review['tested'][$entry] ?? '') !== $review['revision']) {
                            $needsRetest[] = $entry;
                        }
                    }
                }
                $summary[$folder] = ['files' => count($status['files']), 'missing' => count($status['missing']),
                    'attention' => $status['attention'], 'retest' => $needsRetest,
                    'revision' => $review['revision'],
                    'unpublished' => $review['revision'] === '' ? [] : array_values(array_filter(
                        APP_ENV === 'development' ? ['local', 'live'] : ['local'],
                        static fn(string $destination) => ($review['published'][$destination] ?? '') !== $review['revision']
                    ))];
            } catch (InvalidArgumentException | RuntimeException $e) {
                $summary[$folder] = ['error' => $e->getMessage()];
            } catch (Throwable $e) {
                error_log('shared_content_actions summary: ' . $e->getMessage());
                $summary[$folder] = ['error' => 'Shared content status is unavailable.'];
            }
        }
        sharedContentRespond(200, ['success' => true, 'templates' => $summary]);
    }

    if ($action === 'library') {
        sharedContentRespond(200, ['success' => true, 'files' => sharedContentLibraryList($templatesRoot)]);
    }

    if ($action === 'library_usage') {
        sharedContentRespond(200, ['success' => true,
            'templates' => sharedContentLibraryUsage($templatesRoot, (string)($_POST['path'] ?? ''))]);
    }

    if ($action === 'review') {
        $template = (string)($_POST['templateName'] ?? '');
        $templatePath = sharedContentTemplatePath($templatesRoot, $template);
        catalogAuthorLock($authorId);
        $review = sharedContentReview($templatePath);
        sharedContentRespond(200, ['success' => true, 'revision' => $review['revision']]);
    }

    if ($action === 'tested') {
        $template = (string)($_POST['templateName'] ?? '');
        assertCatalogTemplateWritable($authorId, $template);
        $templatePath = sharedContentTemplatePath($templatesRoot, $template);
        sharedContentReviewTested($templatePath, (string)($_POST['entry'] ?? ''), (string)($_POST['revision'] ?? ''));
        sharedContentRespond(200, ['success' => true]);
    }

    if ($action === 'propagate') {
        $path = (string)($_POST['path'] ?? '');
        catalogAuthorLock($authorId);
        $result = sharedContentPropagate($templatesRoot, $path,
            static fn(string $folder) => assertCatalogTemplateWritable($authorId, $folder));
        sharedContentRespond(200, ['success' => true] + $result);
    }

    $folder = (string)($_POST['templateName'] ?? '');
    if ($action === 'status') {
        // Create the library on first use so authors can open it in the editor.
        if (!is_dir($libraryPath)) {
            guardCatalogWritePaths([$libraryPath], $path_authorfiles, $authorId);
            if (!mkdir($libraryPath, 0755, true) && !is_dir($libraryPath)) {
                throw new RuntimeException('Cannot create the common_content folder.');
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
        if (($_POST['operation'] ?? '') === 'save_to_library' && $result['changed']) {
            try {
                $propagation = sharedContentPropagate($templatesRoot, (string)($_POST['path'] ?? ''),
                    static fn(string $name) => assertCatalogTemplateWritable($authorId, $name));
                $result['message'] .= ' Updated templates: ' . ($propagation['updated'] ? implode(', ', $propagation['updated']) : 'none') . '.';
                foreach ($propagation['skipped'] as $item) {
                    $result['message'] .= ' Not updated: ' . $item['template'] . ': ' . $item['reason'];
                }
                $result['propagationWarning'] = (bool)$propagation['skipped'];
            } catch (Throwable $e) {
                error_log('Shared content propagation after recovery failed: ' . $e->getMessage());
                $result['message'] .= ' The common_content file was saved, but propagation failed: ' . $e->getMessage();
                $result['propagationWarning'] = true;
            }
        }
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
