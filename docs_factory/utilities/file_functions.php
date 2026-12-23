<?php
// This file contains functions for handling file operations such as saving, renaming, deleting, and uploading files.
// It also includes functions for creating folders and checking if files exist.
// It is designed to work with a specific directory structure and user permissions.
// The script handles various actions based on the POST request and performs the corresponding file operations.
// It is important to ensure that the paths are validated and sanitized to prevent directory traversal attacks.

session_start(); // Start session to access session variables
include_once("../config.php"); // Include globals;

// Include package & publish utilities
include_once(__DIR__ . "/package_publish.php");
include_once(__DIR__ . "/publications_manifest.php");

// AI client autoload (optional at runtime; extraction falls back gracefully if unavailable)
$aiAutoloadPath = __DIR__ . '/../../vendor/autoload.php';
if (file_exists($aiAutoloadPath)) {
    require_once $aiAutoloadPath;
}

/** After publication properties are saved or their dialog closes, removes cover-back sets no longer used. Never fails. */
function pruneSupersededCoverBacks(string $publicationDir): void
{
    global $path_authorfiles;
    require_once __DIR__ . '/publication_retirement.php';
    guardCatalogWritePaths([$publicationDir . '/cover'], $path_authorfiles);
    try {
        if (!class_exists(\HOAKit\CoverPages::class)) return;
        $deleted = \HOAKit\CoverPages::pruneUnusedBackOutputs($publicationDir);
        if ($deleted) error_log('Removed superseded cover-back files in ' . $publicationDir . ': ' . implode(', ', $deleted));
    } catch (Throwable $e) {
        error_log('Cover-back cleanup skipped: ' . $e->getMessage());
    }
}

function getPublicationAuthorFallbackFromUserRecord(string $fallback = ''): string
{
    if (!isset($_SESSION['login']) || !$_SESSION['login']) {
        return $fallback;
    }

    $userEmail = $_SESSION['user_email'] ?? '';
    if ($userEmail === '') {
        return $fallback;
    }

    try {
        include_once(APP_ROOT . '/hoa_kit_db.php');

        if (!class_exists(\HOAKit\Db::class)) {
            return $fallback;
        }

        $userInfo = \HOAKit\Db::fetchOne('SELECT name_first, name_last, prefix, suffix FROM user_info WHERE email_author = ?', [$userEmail]) ?? [];

        $parts = [];
        foreach (['prefix', 'name_first', 'name_last', 'suffix'] as $key) {
            $value = trim((string)($userInfo[$key] ?? ''));
            if ($value !== '') {
                $parts[] = $value;
            }
        }

        $authorName = trim(implode(' ', $parts));
        if ($authorName !== '') {
            return $authorName;
        }

        return $fallback;
    } catch (Throwable $e) {
        error_log('getPublicationAuthorFallbackFromUserRecord error: ' . $e->getMessage());
        return $fallback;
    }
}

// Handle GET requests for file serving (e.g., images)
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $action = $_GET['action'] ?? '';
    $assn_ID = $_GET['assn_ID'] ?? '';
    $path = $_GET['path'] ?? '';

    if ($action === 'getFile' && !empty($assn_ID) && !empty($path)) {
        // Set up paths using mode-aware helper functions from config.php
        $rel_pages_base_dir = getFileOperationBasePath($assn_ID);
        $area_segment = getAreaSegment(); // Get "documents/" or "templates/" based on current mode

        // Decode the URL-encoded path
        $decodedPath = urldecode($path);

        // Remove leading area segment (documents/ or templates/) if present
        $cleanPath = str_replace($area_segment, "", $decodedPath);

        // Build full file path
        $fullFilePath = $rel_pages_base_dir . $cleanPath;

        // Security validation - ensure file is within allowed directory
        $realBasePath = realpath($rel_pages_base_dir);
        $realFilePath = realpath($fullFilePath);

        if ($realFilePath && $realBasePath && strpos($realFilePath, $realBasePath) === 0 && file_exists($fullFilePath)) {
            // Get file info
            $fileInfo = pathinfo($fullFilePath);
            $extension = strtolower($fileInfo['extension']);

            // Set appropriate content type for images
            $contentTypes = [
                'jpg' => 'image/jpeg',
                'jpeg' => 'image/jpeg',
                'png' => 'image/png',
                'gif' => 'image/gif',
                'webp' => 'image/webp',
                'svg' => 'image/svg+xml'
            ];

            if (isset($contentTypes[$extension])) {
                header('Content-Type: ' . $contentTypes[$extension]);
                header('Content-Length: ' . filesize($fullFilePath));
                readfile($fullFilePath);
                exit;
            }
        }

        // If we get here, file not found or invalid
        http_response_code(404);
        echo "File not found";
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $assn_ID = $_POST['assn_ID'] ?? '';
    if ($assn_ID === '' && $action === 'getGovdocExtractionProgress') {
        $assn_ID = $_GET['assn_ID'] ?? '';
    }
    $pub_ID = $_POST['pub_ID'] ?? '';
    $content = $_POST['content'] ?? '';
    $pathFile = $_POST['pathFile'] ?? 'untitled';   // Posted filename includes local path, (to be added to $rel_pages_base_dir)
    $targetPathFile = $_POST['targetPathFile'] ?? ''; // Target path for moving files

    if ($pathFile === 'undefined') {
        $pathFile = 'untitled'; // Default filename if not provided
    }

    // Get mode-aware area segment and base path
    $area_segment = getAreaSegment(); // Get "documents/" or "templates/" based on current mode

    $pathFile = str_replace($area_segment, "", $pathFile); // Remove any leading area segment from the path
    if ($targetPathFile) {
        $targetPathFile = str_replace($area_segment, "", $targetPathFile); // Remove any leading area segment from the path
    }
    $rel_pages_base_dir = getFileOperationBasePath($assn_ID); // Mode-aware base directory
    $governingRequest = in_array($action, [
        'processGoverningDocument', 'getGoverningDocsStatus', 'prepareGovdocModifiedTopics',
        'getGovdocExtractionProgress',
        'runGoverningDocumentHealthCheck', 'getGoverningDocumentHealthSummary', 'getAttorneyGoverningReport',
        'reviewGoverningDocumentsGroup',
    ], true) || ($action === 'uploadFile' && trim(str_replace('\\', '/', (string)$pathFile), '/') === 'governing_docs');
    if (hoaIsAuthorMode() && $governingRequest) {
        try {
            $rel_pages_base_dir = getGoverningDataRoot((string)$assn_ID) . '/documents/';
        } catch (InvalidArgumentException $error) {
            http_response_code(400);
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'error' => $error->getMessage()]);
            exit;
        }
    }
    $user_publications_path = $rel_pages_base_dir; // Same as rel_pages_base_dir
    require_once __DIR__ . '/publication_retirement.php';
    $GLOBALS['catalog_file_request_read_only'] = in_array($action, [
        'getFileList', 'openFile', 'getPublicationsManifestStatus', 'getPublicationsManifest', 'getAttorneyGoverningReport',
        'getPublicationRegistration', 'readDocumentReport', 'checkFileExists', 'getYamlData',
        'getFileModTime', 'downloadFile', 'downloadAuthorFile', 'openAuthorFileForApp',
        'checkFileSize', 'directoryExists', 'getUserInfo', 'checkPackageExists',
        'getProfileList', 'loadProfile',
    ], true);
    // Cover every source/destination, including arrays used by bulk operations.
    // Actual validated paths are checked again by validatePath below.
    if (!$GLOBALS['catalog_file_request_read_only']) {
        $retirementPaths = [];
        $collectRetirementPaths = static function ($value, $key) use (&$retirementPaths, $rel_pages_base_dir): void {
            if (is_scalar($value) && preg_match('/path|file|folder|directory|publication|template|parent/i', (string)$key)
                && !preg_match('/content|data|profile|force|mode/i', (string)$key)) {
                $value = (string)$value;
                $retirementPaths[] = $rel_pages_base_dir . str_replace('templates/', '', ltrim(str_replace('..', '', $value), '/'));
                if (str_starts_with($value, '/')) $retirementPaths[] = $value;
            }
        };
        array_walk_recursive($_POST, $collectRetirementPaths);
        guardCatalogWritePaths($retirementPaths, $path_authorfiles, hoaIsAuthorMode() ? (int)($_SESSION['author_id'] ?? $_SESSION['uid'] ?? 0) : 0);
        // Template common/ folders hold managed copies of shared content. Authors change them only
        // through the shared content library (templates/common_content) and Manage shared content.
        if (hoaIsAuthorMode()) {
            foreach ($retirementPaths as $retirementPath) {
                $sharedCopy = sharedContentManagedCopyPath($rel_pages_base_dir, $retirementPath);
                if ($sharedCopy !== null) {
                    http_response_code(409);
                    header('Content-Type: application/json');
                    $message = 'Shared content copies in a template\'s common folder are managed for you. Edit '
                        . ($sharedCopy === '' ? 'files in common_content' : 'common_content/' . $sharedCopy)
                        . ' instead, then update the templates that use it.';
                    echo json_encode(['success' => false, 'error' => $message, 'message' => $message]);
                    exit;
                }
            }
        }
    }

    if ($pathFile !== "") { // If a path is provided
        $pathFile = validatePath($pathFile); // Validate the path to prevent directory traversal

        // More permissive sanitization - only remove truly dangerous characters
        // Allow most printable ASCII characters except: < > : " | ? * and control characters
        $pathFile = preg_replace("/[<>:\"|?*\x00-\x1f\x7f]/", '', $pathFile); // Sanitize the path
        if (substr($pathFile, -1, 1) === "/") {  // If the path ends with a slash, not a file
            $isFile = false;
            $pathFile = str_replace("//", "/", $pathFile); // Remove any trailing dual slash
        } else {
            $isFile = true;
            $filename = basename($pathFile); // Get the filename
        }
    }

    if (!$GLOBALS['catalog_file_request_read_only']) {
        guardCatalogWritePaths([$rel_pages_base_dir . $pathFile], $path_authorfiles);
    }

    // Ensure user's base documents directory exists
    if (!is_dir($rel_pages_base_dir)) {
        if (!mkdir($rel_pages_base_dir, 0777, true)) {
            error_log("Failed to create user documents directory: $rel_pages_base_dir");
        }
    }

    if ($action === 'saveAs') {
        header('Content-Type: application/json');
        if (($_POST['createOnly'] ?? '') === 'true') {
            if (!hoaIsAuthorMode() || rtrim($area_segment, '/') !== 'templates') {
                http_response_code(403);
                echo json_encode(['success' => false, 'error' => 'Create-only saves are available only in Author Mode.']);
                exit;
            }

            $createPath = validatePath($pathFile);
            $createFileName = basename($createPath);
            if (!preg_match('/\.md$/i', $createFileName) || str_contains($createFileName, '#')
                || str_starts_with($createFileName, '.')) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'Create-only saves require a visible Markdown filename without # characters.']);
                exit;
            }
            $createFullPath = $rel_pages_base_dir . $createPath;
            $realBase = realpath($rel_pages_base_dir);
            $realParent = realpath(dirname($createFullPath));
            if ($realBase === false || $realParent === false || strpos($realParent, $realBase) !== 0) {
                http_response_code(403);
                echo json_encode(['success' => false, 'error' => 'Access denied: invalid file path.']);
                exit;
            }

            $fileHandle = @fopen($createFullPath, 'x');
            if ($fileHandle === false) {
                http_response_code(file_exists($createFullPath) ? 409 : 500);
                echo json_encode([
                    'success' => false,
                    'error' => file_exists($createFullPath)
                        ? 'A file already exists at that path. Choose a different filename.'
                        : 'Could not create the Markdown master.'
                ]);
                exit;
            }

            $bytesWritten = fwrite($fileHandle, $content);
            $closed = fclose($fileHandle);
            if ($bytesWritten !== strlen($content) || !$closed) {
                @unlink($createFullPath);
                http_response_code(500);
                echo json_encode(['success' => false, 'error' => 'The Markdown master could not be written completely.']);
                exit;
            }

            echo json_encode(['success' => true]);
            exit;
        }
        if (($_POST['testPublishTemporary'] ?? '') === 'true') {
            try {
                if (!hoaIsAuthorMode()) {
                    throw new RuntimeException('Invalid Test Publish temporary file.');
                }
                writeTestPublishTemporary(dirname($rel_pages_base_dir . $pathFile), basename($pathFile), $content);
                echo json_encode(['success' => true]);
            } catch (RuntimeException $error) {
                error_log('Test Publish temporary file: ' . $error->getMessage());
                http_response_code(409);
                echo json_encode(['success' => false, 'message' => $error->getMessage()]);
            }
            exit;
        }
        if (saveToFile($assn_ID, $rel_pages_base_dir . $pathFile, $content)) {
            $response = ['success' => true];
            $libraryPrefix = SHARED_CONTENT_LIBRARY_FOLDER . '/';
            if (hoaIsAuthorMode() && str_starts_with($pathFile, $libraryPrefix)) {
                try {
                    $relative = sharedContentRelativePath(substr($pathFile, strlen($libraryPrefix)));
                    $authorId = (int)($_SESSION['author_id'] ?? $_SESSION['uid'] ?? 0);
                    $response['sharedPropagation'] = sharedContentPropagate($rel_pages_base_dir, $relative,
                        static fn(string $folder) => assertCatalogTemplateWritable($authorId, $folder));
                } catch (Throwable $e) {
                    error_log('Shared content propagation after save failed: ' . $e->getMessage());
                    $response['sharedPropagation'] = ['updated' => [], 'skipped' => [],
                        'error' => 'The master was saved, but template copies could not be updated: ' . $e->getMessage()];
                }
            }
            echo json_encode($response);
        } else {
            http_response_code(500);
            echo json_encode(['error' => 'Failed to save the file.']);
        }
    } elseif ($action === 'publishPreparedOutput') {
        header('Content-Type: application/json');
        try {
            $target = validatePath($targetPathFile);
            if ($pathFile === '' || $target === ''
                || dirname($pathFile) !== dirname($target)) {
                throw new RuntimeException('Invalid publication output location.');
            }
            $format = strtolower(pathinfo($target, PATHINFO_EXTENSION));
            $entryFile = null;
            if (hoaIsAuthorMode() && in_array($format, ['pdf', 'docx'], true)) {
                $entryFile = (string)($_POST['publicationEntryFile'] ?? '');
                guardCatalogWritePaths([$rel_pages_base_dir . dirname($pathFile) . '/examples'], $path_authorfiles,
                    (int)($_SESSION['author_id'] ?? $_SESSION['uid'] ?? 0));
            }
            replacePreparedPublishOutput($rel_pages_base_dir . dirname($pathFile), basename($pathFile), basename($target),
                $entryFile, $rel_pages_base_dir);
            echo json_encode(['success' => true]);
        } catch (RuntimeException $error) {
            error_log('Publication output: ' . $error->getMessage());
            http_response_code(409);
            echo json_encode(['success' => false, 'message' => $error->getMessage()]);
        }
        exit;
    } elseif ($action === 'getFileList') {
        $fullPath = $rel_pages_base_dir . $pathFile;

        $fileListResult = getFileList($fullPath); // Pass the path to list unless it's the documents area

        header('Content-Type: application/json'); // Ensure correct content type
        echo json_encode($fileListResult); // Echo the JSON result
        exit; // Stop script after handling action

    } elseif ($action === 'getPublicationsManifestStatus') {
        header('Content-Type: application/json');

        $templateName = $_POST['templateName'] ?? '';
        $selectedEntryFile = $_POST['selectedEntryFile'] ?? '';

        if (empty($templateName)) {
            echo json_encode([
                'success' => false,
                'error' => 'Missing templateName parameter.'
            ]);
            exit;
        }

        $safeTemplateName = validatePath(str_replace($area_segment, '', $templateName));
        $templatePath = $rel_pages_base_dir . $safeTemplateName;

        // Ensure template folder stays inside allowed base path.
        $realBase = realpath($rel_pages_base_dir);
        $realTemplate = realpath($templatePath);
        if ($realTemplate === false || $realBase === false || strpos($realTemplate, $realBase) !== 0) {
            echo json_encode([
                'success' => false,
                'error' => 'Access denied: template path outside allowed directory.'
            ]);
            exit;
        }

        if (!is_dir($templatePath)) {
            echo json_encode([
                'success' => false,
                'error' => 'Template directory not found.'
            ]);
            exit;
        }

        $manifest = loadPublicationsManifest($templatePath);
        if ($manifest === null) {
            // Legacy mode: no manifest yet, so publishing may proceed as before.
            echo json_encode([
                'success' => true,
                'mode' => 'legacy',
                'hasManifest' => false,
                'validation' => [
                    'ok' => true,
                    'errors' => [],
                    'warnings' => []
                ]
            ]);
            exit;
        }

        $validation = validatePublicationsManifest($manifest, $templatePath);
        $selectedEntryInManifest = true;
        $selectedPublicationId = null;

        if ($selectedEntryFile !== '') {
            $selectedEntryInManifest = false;
            foreach (($manifest['publications'] ?? []) as $pub) {
                if (is_array($pub) && (($pub['entry_file'] ?? '') === $selectedEntryFile)) {
                    $selectedEntryInManifest = true;
                    $selectedPublicationId = $pub['id'] ?? null;
                    break;
                }
            }
            if (!$selectedEntryInManifest) {
                $validation['ok'] = false;
                $validation['errors'][] = "Selected entry file is not registered in _publications.json: {$selectedEntryFile}";
            }
        }

        echo json_encode([
            'success' => true,
            'mode' => 'manifest',
            'hasManifest' => true,
            'primaryPublication' => $manifest['primary_publication'] ?? null,
            'publicationsCount' => is_array($manifest['publications'] ?? null) ? count($manifest['publications']) : 0,
            'selectedEntryInManifest' => $selectedEntryInManifest,
            'selectedPublicationId' => $selectedPublicationId,
            'validation' => $validation,
        ]);
        exit;
    } elseif ($action === 'getPublicationsManifest') {
        header('Content-Type: application/json');

        $templateName = $_POST['templateName'] ?? '';
        if (empty($templateName)) {
            echo json_encode([
                'success' => false,
                'error' => 'Missing templateName parameter.'
            ]);
            exit;
        }

        $safeTemplateName = validatePath(str_replace($area_segment, '', $templateName));
        $templatePath = $rel_pages_base_dir . $safeTemplateName;

        $realBase = realpath($rel_pages_base_dir);
        $realTemplate = realpath($templatePath);
        if ($realTemplate === false || $realBase === false || strpos($realTemplate, $realBase) !== 0) {
            echo json_encode([
                'success' => false,
                'error' => 'Access denied: template path outside allowed directory.'
            ]);
            exit;
        }

        if (!is_dir($templatePath)) {
            echo json_encode([
                'success' => false,
                'error' => 'Template directory not found.'
            ]);
            exit;
        }

        $manifest = loadPublicationsManifest($templatePath);
        if ($manifest === null) {
            echo json_encode([
                'success' => true,
                'hasManifest' => false,
                'manifest' => null,
                'publications' => []
            ]);
            exit;
        }

        $validation = validatePublicationsManifest($manifest, $templatePath);
        $pubs = [];
        foreach (($manifest['publications'] ?? []) as $pub) {
            if (!is_array($pub)) continue;
            $pubs[] = [
                'id' => (string)($pub['id'] ?? ''),
                'label' => (string)($pub['label'] ?? ''),
                'entry_file' => (string)($pub['entry_file'] ?? ''),
                'yaml_file' => (string)($pub['yaml_file'] ?? ''),
                'type' => (string)($pub['type'] ?? ''),
                'special_label' => (string)($pub['special_label'] ?? ''),
                'special_description' => (string)($pub['special_description'] ?? ''),
                'version' => (string)($pub['version'] ?? ''),
                'last_published' => $pub['last_published'] ?? null,
            ];
        }

        echo json_encode([
            'success' => true,
            'hasManifest' => true,
            'manifest' => [
                'template_id' => (string)($manifest['template_id'] ?? ''),
                'template_label' => (string)($manifest['template_label'] ?? ''),
                'template_description' => (string)($manifest['template_description'] ?? ''),
                'primary_publication' => (string)($manifest['primary_publication'] ?? ''),
            ],
            'publications' => $pubs,
            'validation' => $validation,
        ]);
        exit;
    } elseif ($action === 'updatePublicationManifest') {
        header('Content-Type: application/json');

        $templateName = $_POST['templateName'] ?? '';
        $pubId = trim((string)($_POST['pubId'] ?? ''));
        $label = trim((string)($_POST['label'] ?? ''));
        $entryFileInput = trim((string)($_POST['entry_file'] ?? ''));
        $yamlFileInput = trim((string)($_POST['yaml_file'] ?? ''));
        $renameFiles = filter_var($_POST['renameFiles'] ?? false, FILTER_VALIDATE_BOOLEAN);

        if ($templateName === '' || $pubId === '') {
            echo json_encode(['success' => false, 'error' => 'Missing templateName or pubId.']);
            exit;
        }

        $safeTemplateName = validatePath(str_replace($area_segment, '', $templateName));
        $templatePath = $rel_pages_base_dir . $safeTemplateName;

        $realBase = realpath($rel_pages_base_dir);
        $realTemplate = realpath($templatePath);
        if ($realTemplate === false || $realBase === false || strpos($realTemplate, $realBase) !== 0) {
            echo json_encode(['success' => false, 'error' => 'Access denied: template path outside allowed directory.']);
            exit;
        }
        if (!is_dir($templatePath)) {
            echo json_encode(['success' => false, 'error' => 'Template directory not found.']);
            exit;
        }

        $manifest = loadPublicationsManifest($templatePath);
        if ($manifest === null || !is_array($manifest['publications'] ?? null)) {
            echo json_encode(['success' => false, 'error' => 'Manifest not found or invalid.']);
            exit;
        }

        $idx = -1;
        $existing = null;
        foreach ($manifest['publications'] as $i => $pub) {
            if (is_array($pub) && (string)($pub['id'] ?? '') === $pubId) {
                $idx = $i;
                $existing = $pub;
                break;
            }
        }
        if ($idx < 0 || !is_array($existing)) {
            echo json_encode(['success' => false, 'error' => 'Publication not found in manifest.']);
            exit;
        }

        $newEntryFile = basename($entryFileInput !== '' ? $entryFileInput : (string)($existing['entry_file'] ?? ''));
        $newYamlFile = basename($yamlFileInput !== '' ? $yamlFileInput : (string)($existing['yaml_file'] ?? ''));
        if (!preg_match('/\.md$/i', $newEntryFile) || preg_match('/\.rmd$/i', $newEntryFile)) {
            echo json_encode(['success' => false, 'error' => 'entry_file must be a markdown .md file (not .Rmd).']);
            exit;
        }
        if (!preg_match('/_YAML\.yaml$/', $newYamlFile)) {
            echo json_encode(['success' => false, 'error' => 'yaml_file must end with _YAML.yaml.']);
            exit;
        }

        foreach ($manifest['publications'] as $i => $pub) {
            if (!is_array($pub) || $i === $idx) continue;
            if (strcasecmp((string)($pub['entry_file'] ?? ''), $newEntryFile) === 0) {
                echo json_encode(['success' => false, 'error' => "entry_file already used by another publication: {$newEntryFile}"]);
                exit;
            }
            if (strcasecmp((string)($pub['yaml_file'] ?? ''), $newYamlFile) === 0) {
                echo json_encode(['success' => false, 'error' => "yaml_file already used by another publication: {$newYamlFile}"]);
                exit;
            }
        }

        $oldEntryFile = (string)($existing['entry_file'] ?? '');
        $oldYamlFile = (string)($existing['yaml_file'] ?? '');
        $warnings = [];

        if ($renameFiles) {
            if ($newEntryFile !== $oldEntryFile) {
                $oldEntryPath = $templatePath . '/' . $oldEntryFile;
                $newEntryPath = $templatePath . '/' . $newEntryFile;
                if (!file_exists($oldEntryPath)) {
                    echo json_encode(['success' => false, 'error' => "Cannot rename entry_file: source not found ({$oldEntryFile})."]);
                    exit;
                }
                if (file_exists($newEntryPath)) {
                    echo json_encode(['success' => false, 'error' => "Cannot rename entry_file: target already exists ({$newEntryFile})."]);
                    exit;
                }
                if (!@rename($oldEntryPath, $newEntryPath)) {
                    echo json_encode(['success' => false, 'error' => "Failed to rename entry_file to {$newEntryFile}."]);
                    exit;
                }
            }

            if ($newYamlFile !== $oldYamlFile) {
                $oldYamlPath = $templatePath . '/' . $oldYamlFile;
                $newYamlPath = $templatePath . '/' . $newYamlFile;
                if (!file_exists($oldYamlPath)) {
                    echo json_encode(['success' => false, 'error' => "Cannot rename yaml_file: source not found ({$oldYamlFile})."]);
                    exit;
                }
                if (file_exists($newYamlPath)) {
                    echo json_encode(['success' => false, 'error' => "Cannot rename yaml_file: target already exists ({$newYamlFile})."]);
                    exit;
                }
                if (!@rename($oldYamlPath, $newYamlPath)) {
                    echo json_encode(['success' => false, 'error' => "Failed to rename yaml_file to {$newYamlFile}."]);
                    exit;
                }
            }
        } else {
            if ($newEntryFile !== $oldEntryFile) {
                $warnings[] = 'entry_file changed in manifest only (file not renamed on disk).';
            }
            if ($newYamlFile !== $oldYamlFile) {
                $warnings[] = 'yaml_file changed in manifest only (file not renamed on disk).';
            }
        }

        $manifest['publications'][$idx]['label'] = ($label !== '' ? $label : (string)($existing['label'] ?? ''));
        $manifest['publications'][$idx]['entry_file'] = $newEntryFile;
        $manifest['publications'][$idx]['yaml_file'] = $newYamlFile;

        if (!savePublicationsManifest($templatePath, $manifest)) {
            echo json_encode(['success' => false, 'error' => 'Failed to save _publications.json.']);
            exit;
        }

        $validation = validatePublicationsManifest($manifest, $templatePath);
        echo json_encode([
            'success' => true,
            'publication' => $manifest['publications'][$idx],
            'warnings' => $warnings,
            'validation' => $validation,
        ]);
        exit;
    } elseif ($action === 'getPublicationRegistration') {
        header('Content-Type: application/json');

        $inputPath = $_POST['pathFile'] ?? '';
        if (empty($inputPath)) {
            echo json_encode(['success' => false, 'error' => 'Missing pathFile parameter.']);
            exit;
        }

        $relativePath = validatePath(str_replace($area_segment, '', $inputPath));
        $entryFile = basename($relativePath);
        $templateDirRel = trim(dirname($relativePath), '/');

        if (!preg_match('/\.md$/i', $entryFile) || preg_match('/\.rmd$/i', $entryFile) || $entryFile === $untitledName || $templateDirRel === '' || $templateDirRel === '.') {
            echo json_encode([
                'success' => true,
                'applicable' => false,
                'registered' => false,
                'reason' => 'Only saved markdown files inside a publication/template folder are eligible.'
            ]);
            exit;
        }

        $templatePath = $rel_pages_base_dir . rtrim($templateDirRel, '/');
        $realBase = realpath($rel_pages_base_dir);
        $realTemplate = realpath($templatePath);
        if ($realBase === false || $realTemplate === false || strpos($realTemplate, $realBase) !== 0) {
            echo json_encode(['success' => false, 'error' => 'Access denied: invalid template path.']);
            exit;
        }

        $manifest = loadPublicationsManifest($templatePath);
        if ($manifest === null) {
            echo json_encode([
                'success' => true,
                'applicable' => true,
                'hasManifest' => false,
                'registered' => false,
                'entry_file' => $entryFile,
                'suggested_yaml_file' => derivePublicationYamlFilename($entryFile)
            ]);
            exit;
        }

        $registered = false;
        $publication = null;
        foreach (($manifest['publications'] ?? []) as $pub) {
            if (is_array($pub) && (($pub['entry_file'] ?? '') === $entryFile)) {
                $registered = true;
                $publication = $pub;
                break;
            }
        }

        echo json_encode([
            'success' => true,
            'applicable' => true,
            'hasManifest' => true,
            'registered' => $registered,
            'entry_file' => $entryFile,
            'publication' => $publication,
            'primary_publication' => $manifest['primary_publication'] ?? null,
        ]);
        exit;
    } elseif ($action === 'setPublicationRegistration') {
        header('Content-Type: application/json');

        $inputPath = $_POST['pathFile'] ?? '';
        $registerFlag = filter_var($_POST['registered'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $labelInput = trim((string)($_POST['label'] ?? ''));
        $typeInput = trim((string)($_POST['type'] ?? ''));

        if ($registerFlag && $typeInput !== '' && !in_array($typeInput, PUBLICATION_TYPES, true)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Publication type must be publication, companion, or internal.']);
            exit;
        }

        if (empty($inputPath)) {
            echo json_encode(['success' => false, 'error' => 'Missing pathFile parameter.']);
            exit;
        }

        $relativePath = validatePath(str_replace($area_segment, '', $inputPath));
        $entryFile = basename($relativePath);
        $templateDirRel = trim(dirname($relativePath), '/');
        if (str_contains($entryFile, '#')) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Publication filenames cannot contain # because the editor treats it as a URL fragment.']);
            exit;
        }
        if (!preg_match('/\.md$/i', $entryFile) || preg_match('/\.rmd$/i', $entryFile) || $entryFile === $untitledName || $templateDirRel === '' || $templateDirRel === '.') {
            echo json_encode(['success' => false, 'error' => 'Only saved markdown files inside a publication/template folder are eligible.']);
            exit;
        }

        $templatePath = $rel_pages_base_dir . rtrim($templateDirRel, '/');
        $realBase = realpath($rel_pages_base_dir);
        $realTemplate = realpath($templatePath);
        if ($realBase === false || $realTemplate === false || strpos($realTemplate, $realBase) !== 0) {
            echo json_encode(['success' => false, 'error' => 'Access denied: invalid template path.']);
            exit;
        }

        $manifestPath = $templatePath . '/_publications.json';
        $manifest = loadPublicationsManifest($templatePath);
        if ($manifest === null) {
            if (is_file($manifestPath)) {
                http_response_code(409);
                echo json_encode(['success' => false, 'error' => '_publications.json exists but is invalid. Repair it before registering another variant.']);
                exit;
            }
            $folderName = basename($templatePath);
            $manifest = [
                'template_id' => deriveTemplateId((string)$folderName),
                'template_label' => str_replace('_', ' ', (string)$folderName),
                'template_description' => '',
                'primary_publication' => '',
                'publications' => [],
            ];
        }

        // Locate existing entry by markdown file.
        $existingIdx = -1;
        $existingPub = null;
        foreach (($manifest['publications'] ?? []) as $idx => $pub) {
            if (is_array($pub) && (($pub['entry_file'] ?? '') === $entryFile)) {
                $existingIdx = $idx;
                $existingPub = $pub;
                break;
            }
        }

        if ($registerFlag) {
            $label = $labelInput !== '' ? $labelInput : pathinfo($entryFile, PATHINFO_FILENAME);
            if ($existingIdx >= 0 && is_array($existingPub)) {
                if ($typeInput !== '' && publicationType($existingPub) !== $typeInput) {
                    http_response_code(409);
                    echo json_encode(['success' => false, 'error' => 'This entry is already registered with a different publication type.']);
                    exit;
                }
                if ($labelInput !== '') {
                    $manifest['publications'][$existingIdx]['label'] = $label;
                }
                if (empty($manifest['publications'][$existingIdx]['yaml_file'])) {
                    $manifest['publications'][$existingIdx]['yaml_file'] = derivePublicationYamlFilename($entryFile);
                }
            } else {
                $baseId = strtolower(trim((string)preg_replace('/[^a-z0-9]+/i', '-', pathinfo($entryFile, PATHINFO_FILENAME)), '-'));
                if ($baseId === '') {
                    $baseId = 'publication';
                }
                $candidateId = $baseId;
                $n = 2;
                $existingIds = array_map(static function ($p) {
                    return is_array($p) ? (string)($p['id'] ?? '') : '';
                }, $manifest['publications'] ?? []);
                while (in_array($candidateId, $existingIds, true)) {
                    $candidateId = $baseId . '-' . $n;
                    $n++;
                }

                $manifest = addPublicationVariant($manifest, $candidateId, $label, $entryFile, '', $typeInput !== '' ? $typeInput : 'publication');
                if (empty($manifest['primary_publication'])) {
                    $manifest['primary_publication'] = $candidateId;
                }
            }

            $manifestValidation = validatePublicationsManifest($manifest);
            if (!$manifestValidation['ok']) {
                http_response_code(409);
                echo json_encode([
                    'success' => false,
                    'error' => 'Cannot register this publication variant: ' . implode(' ', $manifestValidation['errors']),
                ]);
                exit;
            }

            if (!savePublicationsManifest($templatePath, $manifest)) {
                echo json_encode(['success' => false, 'error' => 'Failed to save _publications.json.']);
                exit;
            }

            // Ensure YAML exists for this registered publication.
            $yamlFile = null;
            foreach (($manifest['publications'] ?? []) as $pub) {
                if (is_array($pub) && (($pub['entry_file'] ?? '') === $entryFile)) {
                    $yamlFile = (string)($pub['yaml_file'] ?? '');
                    break;
                }
            }
            if ($yamlFile === null || $yamlFile === '') {
                $yamlFile = derivePublicationYamlFilename($entryFile);
            }
            $yamlFullPath = $templatePath . '/' . $yamlFile;
            if (!file_exists($yamlFullPath)) {
                $titleDefault = pathinfo($entryFile, PATHINFO_FILENAME);
                $yamlContent = null;

                // 1) Preferred seed: existing primary publication YAML in this template folder.
                $primaryId = (string)($manifest['primary_publication'] ?? '');
                if ($primaryId !== '') {
                    foreach (($manifest['publications'] ?? []) as $pub) {
                        if (!is_array($pub) || (($pub['id'] ?? '') !== $primaryId)) {
                            continue;
                        }
                        $primaryEntry = (string)($pub['entry_file'] ?? '');
                        $primaryYaml = (string)($pub['yaml_file'] ?? '');
                        if ($primaryEntry !== '' && $primaryYaml !== '' && $primaryEntry !== $entryFile && $primaryYaml !== $yamlFile) {
                            $primaryYamlPath = $templatePath . '/' . $primaryYaml;
                            if (file_exists($primaryYamlPath)) {
                                $seed = @file_get_contents($primaryYamlPath);
                                if (is_string($seed) && $seed !== '') {
                                    $yamlContent = $seed;
                                }
                            }
                        }
                        break;
                    }
                }

                // 2) Fallback seed: generic R header template.
                $yamlTemplatePath = APP_ROOT . '/docs_factory/gendocs/R_header.yaml';
                if (file_exists($yamlTemplatePath)) {
                    $templateContent = @file_get_contents($yamlTemplatePath);
                    if ((!is_string($yamlContent) || $yamlContent === '') && is_string($templateContent) && $templateContent !== '') {
                        $authorId = $_SESSION['author_id'] ?? '';
                        $yamlContent = str_replace(
                            ['${title}', '${subtitle}', '${author}', '${author_id}', '${date}'],
                            [$titleDefault, '', '', (string)$authorId, date('F j, Y')],
                            $templateContent
                        );
                    }
                }
                if (!is_string($yamlContent) || $yamlContent === '') {
                    $safeTitle = str_replace('"', '\\"', (string)$titleDefault);
                    $yamlContent = "---\n" .
                        "title: \"{$safeTitle}\"\n" .
                        "output:\n  html_document:\n    toc: true\n  pdf_document:\n    toc: true\n" .
                        "---\n";
                }
                if (!createPublicationYamlFile($yamlFullPath, $yamlContent)) {
                    http_response_code(500);
                    echo json_encode([
                        'success' => false,
                        'registered' => true,
                        'error' => 'The manifest entry was saved, but its YAML properties could not be created. No partial target YAML was published; retry the registration action after fixing the write problem.',
                        'entry_file' => $entryFile,
                        'yaml_file' => $yamlFile,
                        'manifest_file' => basename($manifestPath),
                    ]);
                    exit;
                }
            }

            echo json_encode([
                'success' => true,
                'registered' => true,
                'entry_file' => $entryFile,
                'yaml_file' => $yamlFile,
                'manifest_file' => basename($manifestPath),
            ]);
            exit;
        }

        // Unregister path
        if ($existingIdx < 0 || !is_array($existingPub)) {
            echo json_encode([
                'success' => true,
                'registered' => false,
                'message' => 'Entry was not registered.'
            ]);
            exit;
        }

        $removedYaml = (string)($existingPub['yaml_file'] ?? '');
        $manifest = removePublicationVariant($manifest, (string)($existingPub['id'] ?? ''));

        $remaining = is_array($manifest['publications'] ?? null) ? count($manifest['publications']) : 0;
        if ($remaining === 0) {
            @unlink($manifestPath);
        } else {
            if (!savePublicationsManifest($templatePath, $manifest)) {
                echo json_encode(['success' => false, 'error' => 'Failed to save _publications.json after unregister.']);
                exit;
            }
        }

        if ($removedYaml !== '') {
            $stillReferenced = false;
            foreach (($manifest['publications'] ?? []) as $pub) {
                if (is_array($pub) && (($pub['yaml_file'] ?? '') === $removedYaml)) {
                    $stillReferenced = true;
                    break;
                }
            }
            if (!$stillReferenced) {
                @unlink($templatePath . '/' . $removedYaml);
            }
        }

        echo json_encode([
            'success' => true,
            'registered' => false,
            'entry_file' => $entryFile,
            'yaml_removed' => $removedYaml,
        ]);
        exit;
    } elseif ($action === 'openFile') {
        // Validate the path to prevent directory traversal
        $pathFile = validatePath($pathFile);

        $filePath = $rel_pages_base_dir . $pathFile; // Full path to the file
        header('Content-Type: application/json'); // Ensure correct content type



        // Add path validation check similar to other actions
        if (strpos(realpath(dirname($filePath)), realpath($rel_pages_base_dir)) !== 0) {
            http_response_code(403); // Forbidden
            echo json_encode(['error' => 'Access Denied: Path is outside allowed directory.']);
            exit;
        }

        if (file_exists($filePath) && is_readable($filePath)) { // Check if the file exists and is readable
            $content = file_get_contents($filePath);    // Read the file content
            if ($content === false) {
                http_response_code(500); // Internal Server Error
                echo json_encode(['error' => 'Failed to read file content.']);
            } else {
                //chdir($filePath); // Change directory to the file's directory
                // Return content within a JSON structure
                $fileSizeBytes = @filesize($filePath);
                echo json_encode([
                    'content' => $content,
                    'error' => null,
                    'sizeBytes' => $fileSizeBytes !== false ? $fileSizeBytes : null
                ]);
            }
        } else {
            http_response_code(404); // Not Found
            // Return error within a JSON structure
            echo json_encode(['error' => 'File not found or not readable.']);
        }
        exit; // Stop script after handling action

    } elseif ($action === 'readDocumentReport') {
        header('Content-Type: application/json');

        if (!isset($_SESSION['user_type']) || (int)$_SESSION['user_type'] !== USER_TYPE_ADMIN) {
            http_response_code(403);
            echo json_encode(['error' => 'Access Denied: Admin access required.']);
            exit;
        }

        try {
            $reportsBaseDir = getGoverningDataRoot((string)$assn_ID) . '/documents/';
        } catch (InvalidArgumentException $error) {
            http_response_code(400);
            echo json_encode(['error' => $error->getMessage()]);
            exit;
        }
        if (($_POST['latest_optimization_report'] ?? '') === '1') {
            $templateFolder = (string)($_POST['template_folder'] ?? '');
            if (
                !hoaIsAuthorMode() || $templateFolder === '' || $templateFolder === '.' || $templateFolder === '..'
                || str_contains($templateFolder, '/') || str_contains($templateFolder, '\\') || str_contains($templateFolder, "\0")
            ) {
                http_response_code(400);
                echo json_encode(['error' => 'A valid author template folder is required.']);
                exit;
            }

            $templateDir = $reportsBaseDir . $templateFolder;
            $reportDirPath = $templateDir . '/reports';
            $realBaseDir = realpath($reportsBaseDir);
            $reportsDir = realpath($reportDirPath);
            if ($realBaseDir === false || $reportsDir === false) {
                http_response_code(404);
                echo json_encode(['error' => 'No optimization report was found for this template and test profile.']);
                exit;
            }
            if (is_link($templateDir) || is_link($reportDirPath)
                || !str_starts_with($reportsDir, $realBaseDir . DIRECTORY_SEPARATOR)) {
                http_response_code(403);
                echo json_encode(['error' => 'Access Denied: Path is outside allowed directory.']);
                exit;
            }

            $entries = @scandir($reportsDir);
            if ($entries === false) {
                http_response_code(500);
                echo json_encode(['error' => 'Could not list optimization reports.']);
                exit;
            }
            $latestName = '';
            $latestTime = null;
            foreach ($entries as $entry) {
                if (!preg_match('/^Report_Composition-[A-Za-z0-9._-]+\.md$/D', $entry)) {
                    continue;
                }
                $candidate = $reportsDir . DIRECTORY_SEPARATOR . $entry;
                if (is_link($candidate) || !is_file($candidate)) {
                    continue;
                }
                $modified = @filemtime($candidate);
                if ($modified === false) {
                    http_response_code(500);
                    echo json_encode(['error' => 'Could not determine the latest optimization report.']);
                    exit;
                }
                if ($latestTime === null || $modified > $latestTime || ($modified === $latestTime && strcmp($entry, $latestName) > 0)) {
                    $latestTime = $modified;
                    $latestName = $entry;
                }
            }
            if ($latestName === '') {
                http_response_code(404);
                echo json_encode(['error' => 'No optimization report was found for this template and test profile.']);
                exit;
            }
            $content = @file_get_contents($reportsDir . DIRECTORY_SEPARATOR . $latestName);
            if ($content === false) {
                http_response_code(500);
                echo json_encode(['error' => 'Failed to read the optimization report.']);
                exit;
            }
            echo json_encode(['content' => $content, 'error' => null, 'filename' => $latestName]);
            exit;
        }

        $pathFile = validatePath($pathFile);
        $filePath = $reportsBaseDir . $pathFile;

        $realBaseDir = realpath($reportsBaseDir);
        $realFileDir = realpath(dirname($filePath));
        if (
            $realBaseDir === false || $realFileDir === false || strpos($realFileDir, $realBaseDir) !== 0
            || strpos($pathFile, '/reports/') === false || substr($pathFile, -3) !== '.md'
        ) {
            http_response_code(403);
            echo json_encode(['error' => 'Access Denied: Path is outside allowed directory.']);
            exit;
        }

        if (file_exists($filePath) && is_readable($filePath)) {
            $content = file_get_contents($filePath);
            if ($content === false) {
                http_response_code(500);
                echo json_encode(['error' => 'Failed to read file content.']);
            } else {
                echo json_encode(['content' => $content, 'error' => null]);
            }
        } else {
            http_response_code(404);
            echo json_encode(['error' => 'File not found or not readable.']);
        }
        exit;
    } elseif ($action === 'renameFile') {
        $oldPathFile = $pathFile ?? '';
        $newFileName = $_POST['newFileName'] ?? '';
        $newFileName = validatePath(basename($newFileName)); // Ensure it's just a filename
        header('Content-Type: application/json'); // Ensure JSON response

        if (empty($oldPathFile) || empty($newFileName) || $newFileName === '.' || $newFileName === '..') {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid old path or new filename provided.']);
            exit;
        }
        $fullOldPath = $rel_pages_base_dir . $oldPathFile;
        $directory = dirname($fullOldPath);

        // Check if this is a directory rename (path ends with /)
        $isDirectory = substr($oldPathFile, -1) === '/';
        if ($isDirectory) {
            // For directories, remove trailing slash and adjust paths
            $fullOldPath = rtrim($fullOldPath, '/');
            $directory = dirname($fullOldPath);
            $fullNewPath = $directory . '/' . $newFileName;
        } else {
            $fullNewPath = $directory . '/' . $newFileName;
        }

        if (strpos(realpath($directory), realpath($rel_pages_base_dir)) !== 0 || strpos(realpath($fullOldPath), realpath($rel_pages_base_dir)) !== 0) {
            http_response_code(403); // Forbidden
            echo json_encode(['error' => 'Access Denied: Path is outside allowed directory.']);
            exit;
        }
        // Check if old file/directory exists
        if (!file_exists($fullOldPath)) {
            http_response_code(404);
            echo json_encode(['error' => 'Original file or directory not found.']);
            exit;
        }

        // Verify it's the expected type (file or directory)
        if ($isDirectory && !is_dir($fullOldPath)) {
            http_response_code(400);
            echo json_encode(['error' => 'Expected directory but found file.']);
            exit;
        }
        if (!$isDirectory && !is_file($fullOldPath)) {
            http_response_code(400);
            echo json_encode(['error' => 'Expected file but found directory.']);
            exit;
        }

        // Check if new file/directory name already exists
        if (file_exists($fullNewPath)) {
            http_response_code(409); // Conflict
            echo json_encode(['error' => 'A file or directory with the new name already exists in this location.']);
            exit;
        }

        // Attempt to rename
        if (rename($fullOldPath, $fullNewPath)) {
            echo json_encode(['success' => true]);
        } else {
            http_response_code(500);
            echo json_encode(['error' => 'Failed to rename the ' . ($isDirectory ? 'directory' : 'file') . ' on the server. Check permissions.']);
        }
        exit; // Stop script after handling action

    } elseif ($action === 'deleteFile') {
        $pathToDelete = $pathFile;
        header('Content-Type: application/json');
        if (empty($pathToDelete)) {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid file path provided.']);
            exit;
        }

        // Check if this is a directory delete (path ends with /)
        $isDirectory = substr($pathToDelete, -1) === '/';
        $fullPathToDelete = $rel_pages_base_dir . $pathToDelete;

        if ($isDirectory) {
            // For directories, remove trailing slash
            $fullPathToDelete = rtrim($fullPathToDelete, '/');
        }

        // Security Check
        if (strpos(realpath(dirname($fullPathToDelete)), realpath($rel_pages_base_dir)) !== 0 || strpos(realpath($fullPathToDelete), realpath($rel_pages_base_dir)) !== 0) {
            http_response_code(403);
            echo json_encode(['error' => 'Access Denied: Path is outside allowed directory.']);
            exit;
        }

        // Check existence and type
        if (!file_exists($fullPathToDelete)) {
            http_response_code(404);
            echo json_encode(['error' => ($isDirectory ? 'Directory' : 'File') . ' not found. Path: ' . $pathToDelete]);
            exit;
        }

        // Verify it's the expected type (file or directory)
        if ($isDirectory && !is_dir($fullPathToDelete)) {
            http_response_code(400);
            echo json_encode(['error' => 'Expected directory but found file.']);
            exit;
        }
        if (!$isDirectory && !is_file($fullPathToDelete)) {
            http_response_code(400);
            echo json_encode(['error' => 'Expected file but found directory.']);
            exit;
        }

        // Attempt deletion
        if ($isDirectory) {
            // For directories, check if empty first
            $allFiles = array_diff(scandir($fullPathToDelete), array('..', '.'));

            // Filter out common system/hidden files that we can safely ignore
            $ignoredFiles = ['.DS_Store', 'Thumbs.db', '.localized', '.fseventsd', '.Spotlight-V100', '.Trashes'];
            $significantFiles = array_filter($allFiles, function ($file) use ($ignoredFiles) {
                return !in_array($file, $ignoredFiles);
            });

            $forceDelete = $_POST['forceDelete'] ?? false;

            if (!empty($significantFiles) && !$forceDelete) {
                // Get detailed directory contents for enhanced warning
                $dirContents = getDirectoryContents($fullPathToDelete);
                $totalFileCount = $dirContents['fileCount'];
                $totalDirectoryCount = $dirContents['directoryCount'];

                // Only show significant files in the error message
                http_response_code(409); // Conflict
                echo json_encode([
                    'error' => 'Directory is not empty and cannot be deleted. Contains: ' . implode(', ', $significantFiles),
                    'canForceDelete' => true,
                    'fileCount' => $totalFileCount,
                    'directoryCount' => $totalDirectoryCount,
                    'files' => array_slice($significantFiles, 0, 10), // Limit displayed files to 10
                    'ignoredSystemFiles' => array_intersect($allFiles, $ignoredFiles)
                ]);
                exit;
            }

            // If directory only contains ignored system files, treat as empty and delete directly
            if (empty($significantFiles) && !empty($allFiles)) {
                // Directory only contains system files - delete them first, then the directory
                foreach ($allFiles as $file) {
                    $filePath = $fullPathToDelete . '/' . $file;
                    if (is_file($filePath)) {
                        unlink($filePath);
                    }
                }
                if (rmdir($fullPathToDelete)) {
                    echo json_encode(['success' => true, 'message' => 'Directory deleted (removed system files: ' . implode(', ', $allFiles) . ')']);
                } else {
                    http_response_code(500);
                    echo json_encode(['error' => 'Failed to delete directory after removing system files. Check permissions.']);
                }
                exit;
            }

            if (!empty($significantFiles) && $forceDelete) {
                // Recursive delete for non-empty directory
                if (deleteDirectory($fullPathToDelete)) {
                    echo json_encode(['success' => true, 'message' => 'Directory and all contents deleted successfully.']);
                } else {
                    http_response_code(500);
                    echo json_encode(['error' => 'Failed to delete directory and its contents. Check permissions.']);
                }
            } else if (empty($allFiles)) {
                // Delete truly empty directory
                if (rmdir($fullPathToDelete)) {
                    echo json_encode(['success' => true]);
                } else {
                    http_response_code(500);
                    echo json_encode(['error' => 'Failed to delete directory. Check permissions.']);
                }
            }
        } else {
            // Delete file
            if (unlink($fullPathToDelete)) {
                echo json_encode(['success' => true]);
            } else {
                http_response_code(500);
                echo json_encode(['error' => 'Failed to delete file. Check permissions.']);
            }
        }
        exit;
    } elseif ($action === 'uploadFile') {
        $targetDirRelative = $pathFile ?? ''; // The relative directory path within documents/
        header('Content-Type: application/json');

        if (!isset($_FILES['fileToUpload'])) {
            http_response_code(400);
            echo json_encode(['error' => 'No file uploaded.']);
            exit;
        }
        $file = $_FILES['fileToUpload'];
        if ($file['error'] !== UPLOAD_ERR_OK) {
            http_response_code(500);
            echo json_encode(['error' => 'Upload error code: ' . $file['error']]);
            exit;
        }
        $normalizedTargetDir = trim(str_replace('\\', '/', (string)$targetDirRelative), '/');
        if ($normalizedTargetDir === 'governing_docs') {
            migrateLegacyGoverningDocsStorage($rel_pages_base_dir);
            $targetDirectoryFullPath = getGoverningDocsDirectoryPath($rel_pages_base_dir);
            $realBasePath = realpath(getAssociationStorageRootFromDocumentsBase($rel_pages_base_dir));
        } else {
            $targetDirectoryFullPath = $rel_pages_base_dir . $targetDirRelative;
            $realBasePath = realpath($rel_pages_base_dir);
        }
        // Security Check: Ensure target directory is within baseDir
        $realTargetPath = realpath($targetDirectoryFullPath);

        // If realpath fails (directory doesn't exist), check if parent directory is valid
        if ($realTargetPath === false) {
            $parentDir = dirname($targetDirectoryFullPath);
            $realParentPath = realpath($parentDir);
            if ($realParentPath === false || $realBasePath === false || strpos($realParentPath, $realBasePath) !== 0) {
                http_response_code(403);
                echo json_encode(['error' => 'Access Denied: Invalid upload directory.']);
                exit;
            }
        } else {
            // Directory exists, do normal security check
            if ($realBasePath === false || strpos($realTargetPath, $realBasePath) !== 0) {
                http_response_code(403);
                echo json_encode(['error' => 'Access Denied: Invalid upload directory.']);
                exit;
            }
        }
        // Ensure target directory exists; create for first-time profile document uploads.
        if (!is_dir($targetDirectoryFullPath)) {
            if (!mkdir($targetDirectoryFullPath, 0777, true)) {
                http_response_code(404);
                echo json_encode(['error' => 'Target directory not found and could not be created.']);
                exit;
            }
        }
        // Sanitize filename (important!)
        $fileName = basename($file['name']);
        $fileName = preg_replace("/[<>:\"|?*\x00-\x1f\x7f]/", '', $fileName); // Remove dangerous characters only
        $targetFilePath = rtrim($targetDirectoryFullPath, '/') . '/' . $fileName;
        // Optional: Check if file already exists
        if (file_exists($targetFilePath)) {
            http_response_code(409); // Conflict
            echo json_encode(['error' => 'File with this name already exists in the target directory.']);
            exit;
        }
        // Optional: Check file size/type server-side
        if ($file['size'] > $max_file_size_bytes) {
            http_response_code(405); // Not Allowed
            echo json_encode(['error' => 'File size exceeds the maximum limit of ' . $max_file_size_mb . 'mb.']);
            exit;
        }
        $allowedMimeTypes = [
            'text/plain',
            'text/markdown',
            'image/jpeg',
            'image/jpg',
            'image/gif',
            'image/png',
            'image/apng',
            'image/svg',
            'image/tif',
            'image/tiff',
            'image/ico',
            'image/webp',
            'application/pdf',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/rtf',
            'text/rtf',
            'application/msword'
        ];
        $allowedTextExtensions = ['txt', 'md', 'rmd', 'markdown', 'pdf', 'docx', 'rtf', 'doc']; // Allow governing-doc formats too

        $fileExtension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
        $isAllowedType = false;

        // Check MIME type first
        if (in_array($file['type'], $allowedMimeTypes)) {
            $isAllowedType = true;
        }

        // If MIME type check failed or was generic, check extension for text files
        if (!$isAllowedType && in_array($fileExtension, $allowedTextExtensions)) {
            // Potentially double-check if it's truly a text file if browser sent octet-stream
            // For now, trusting the extension for these types
            $isAllowedType = true;
        }

        if (!$isAllowedType) {
            http_response_code(415); // Unsupported Media Type
            error_log("Unsupported file type. Reported by browser: " . $file['type'] . ", Filename: " . $fileName . ", Extension: " . $fileExtension); // Log details
            echo json_encode(['error' => 'Unsupported file type. Must be text/image or governing document (.pdf, .docx, .rtf, .txt).']);
            exit;
        }

        // Move the uploaded file
        if (move_uploaded_file($file['tmp_name'], $targetFilePath)) {
            // A fresh governing-doc upload clears any retention-expired warning marker.
            if ($normalizedTargetDir === 'governing_docs') {
                $markerPath = getGoverningDocsRetentionMarkerPath($rel_pages_base_dir);
                if (is_file($markerPath)) {
                    @unlink($markerPath);
                }
            }
            echo json_encode(['success' => true]);
        } else {
            http_response_code(500);
            echo json_encode(['error' => 'Failed to move uploaded file. Check permissions.']);
        }
        exit;
    } elseif ($action === 'processGoverningDocument') {
        header('Content-Type: application/json');

        // pdftotext/ghostscript plus an AI call; progress is tracked in
        // extraction_progress.json, not the session, so the lock can go now.
        session_write_close();

        // Enforce age-based retention before processing any previously uploaded
        // governing document.
        runGoverningDocsRetentionPurge($rel_pages_base_dir, 'governing_docs/');

        $relativeDocPath = validatePath($pathFile ?? '');
        if (empty($relativeDocPath)) {
            http_response_code(400);
            echo json_encode(['error' => 'Missing governing document path.']);
            exit;
        }

        $fullDocPath = resolveGoverningDocumentFullPath($rel_pages_base_dir, $relativeDocPath);
        $realDocPath = realpath($fullDocPath);
        $realBasePath = realpath(getAssociationStorageRootFromDocumentsBase($rel_pages_base_dir));

        if (!$realDocPath || !$realBasePath || strpos($realDocPath, $realBasePath) !== 0 || !is_file($realDocPath)) {
            http_response_code(404);
            echo json_encode(['error' => 'Governing document not found.']);
            exit;
        }

        $extractResult = extractGoverningDocumentText($realDocPath);
        $chunks = chunkTextForGoverningDocs($extractResult['text']);

        // AI-only extraction: the procedural/regex extractor was retired because
        // it matched surface patterns (e.g., any "<number> units" line) rather
        // than meaning, producing unreliable values. AI reads the document text
        // and omits unknowns. Results are canonicalized/auto-filled against
        // formfields.json so values align with the profile form's options.
        $aiSuggestions = buildGoverningDocSuggestionsWithAI($extractResult['text'], basename($realDocPath));
        $suggestions = enrichSuggestionsFromFormfields($aiSuggestions);

        $minConfidence = (float)($governing_suggestions_config['min_confidence'] ?? 0.5);

        $analysisPayload = [
            'source_file' => basename($realDocPath),
            'source_relative_path' => $relativeDocPath,
            'processed_at' => date('c'),
            'mime_type' => mime_content_type($realDocPath) ?: 'unknown',
            'bytes' => filesize($realDocPath) ?: 0,
            'extractor' => $extractResult['extractor'],
            'warnings' => $extractResult['warnings'],
            'characters' => strlen($extractResult['text']),
            'min_confidence' => $minConfidence,
            'chunks' => $chunks,
            'suggestions' => $suggestions
        ];

        $analysisFile = dirname($realDocPath) . '/' . pathinfo($realDocPath, PATHINFO_FILENAME) . '.analysis.json';
        file_put_contents($analysisFile, json_encode($analysisPayload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        echo json_encode([
            'success' => true,
            'source_file' => basename($realDocPath),
            'characters' => $analysisPayload['characters'],
            'extractor' => $extractResult['extractor'],
            'warnings' => $extractResult['warnings'],
            'min_confidence' => $minConfidence,
            'suggestions' => $suggestions,
            'analysis_file' => basename($analysisFile),
        ]);
        exit;
    } elseif ($action === 'processingTime') {
        // What to tell the user about a run that is starting, or how long one that finished took.
        header('Content-Type: application/json');
        if (empty($_SESSION['login'])) {
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'Sign in first.']);
            exit;
        }
        session_write_close();
        // Create Documents sends the catalog's ID. Publish sends the Markdown file, whose folder records its ID.
        $timePublication = (string)($_POST['run_publication'] ?? '');
        $timeEntry = (string)($_POST['run_entry'] ?? '');
        if ($timeEntry !== '') {
            $timeEntry = validatePath(str_replace($area_segment, '', $timeEntry));
            $timePublication = \HOAKit\ProcessingTimes::publicationId(
                loadPublicationsManifest($rel_pages_base_dir . dirname($timeEntry)) ?? [], basename($timeEntry));
            if ($timePublication === '') {
                echo json_encode(['success' => true, 'usual_seconds' => null, 'busy' => \HOAKit\ProcessingTimes::serverIsBusy()]);
                exit;
            }
        }
        $timeKey = \HOAKit\ProcessingTimes::key((string)($_POST['run_kind'] ?? ''), $timePublication,
            (string)($_POST['run_format'] ?? ''), (string)($_POST['run_options'] ?? ''), (string)($_POST['run_state'] ?? ''));
        if ($timeKey === null) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Unknown kind of run.']);
            exit;
        }
        if (isset($_POST['seconds'])) {
            \HOAKit\ProcessingTimes::record($timeKey, (float)$_POST['seconds']);
        }
        echo json_encode([
            'success' => true,
            'usual_seconds' => \HOAKit\ProcessingTimes::usualSeconds($timeKey),
            'busy' => \HOAKit\ProcessingTimes::serverIsBusy(),
        ]);
        exit;
    } elseif ($action === 'checkAiProviderHealth') {
        header('Content-Type: application/json');

        // Outbound provider request; do not hold the session lock across it.
        session_write_close();

        if (!function_exists('getConfiguredAiProviderConfig') || !function_exists('getConfiguredAiProvider')) {
            echo json_encode([
                'success' => false,
                'available' => false,
                'reason' => 'AI provider config functions unavailable',
            ]);
            exit;
        }

        $provider = (string)getConfiguredAiProvider();
        $cfg = getConfiguredAiProviderConfig($provider);
        $apiKey = trim((string)($cfg['api_key'] ?? ''));
        $baseUrl = rtrim(trim((string)($cfg['base_url'] ?? '')), '/');

        if ($apiKey === '' || $baseUrl === '') {
            echo json_encode([
                'success' => true,
                'available' => false,
                'provider' => $provider,
                'reason' => 'Missing API key or base URL',
            ]);
            exit;
        }

        $url = $baseUrl . '/models';
        $ch = curl_init($url);
        if ($ch === false) {
            echo json_encode([
                'success' => true,
                'available' => false,
                'provider' => $provider,
                'reason' => 'cURL init failed',
            ]);
            exit;
        }

        curl_setopt_array($ch, [
            CURLOPT_HTTPGET => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'x-api-key: ' . $apiKey,
                'anthropic-version: 2023-06-01',
            ],
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 8,
        ]);

        $started = microtime(true);
        $raw = \HOAKit\AI\AuditedProviderTransport::execute($ch, 'models', '', 'provider_probe');
        $elapsedMs = (int)round((microtime(true) - $started) * 1000);

        if ($raw === false) {
            $err = curl_error($ch);
            $errno = curl_errno($ch);
            curl_close($ch);
            echo json_encode([
                'success' => true,
                'available' => false,
                'provider' => $provider,
                'reason' => 'Transport failure (' . $errno . '): ' . $err,
                'latency_ms' => $elapsedMs,
            ]);
            exit;
        }

        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($status >= 200 && $status < 300) {
            echo json_encode([
                'success' => true,
                'available' => true,
                'provider' => $provider,
                'reason' => 'Provider reachable',
                'latency_ms' => $elapsedMs,
            ]);
            exit;
        }

        if ($status === 401 || $status === 403) {
            echo json_encode([
                'success' => true,
                'available' => false,
                'provider' => $provider,
                'reason' => 'Provider reachable but authentication rejected (HTTP ' . $status . ')',
                'latency_ms' => $elapsedMs,
            ]);
            exit;
        }

        echo json_encode([
            'success' => true,
            'available' => false,
            'provider' => $provider,
            'reason' => 'Provider returned HTTP ' . $status,
            'latency_ms' => $elapsedMs,
        ]);
        exit;
    } elseif ($action === 'getGovdocExtractionProgress') {
        header('Content-Type: application/json');

        $progressAssnId = trim((string)($_POST['assn_ID'] ?? $_GET['assn_ID'] ?? $assn_ID));
        if ($progressAssnId === '') {
            echo json_encode(['success' => false, 'error' => 'Missing assn_ID']);
            exit;
        }

        $progressPath = rtrim(getAssociationStorageRootFromDocumentsBase($rel_pages_base_dir), '/') . '/Govdoc_Modified/extraction_progress.json';
        if (!is_file($progressPath)) {
            echo json_encode(['success' => true, 'available' => false]);
            exit;
        }

        $decoded = json_decode((string)@file_get_contents($progressPath), true);
        if (!is_array($decoded)) {
            echo json_encode(['success' => false, 'error' => 'Could not parse extraction progress.']);
            exit;
        }

        echo json_encode(['success' => true, 'available' => true, 'progress' => $decoded]);
        exit;
    } elseif ($action === 'listGovdocTopicsForTest') {
        header('Content-Type: application/json');

        $roleCode = isset($_SESSION['user_type']) ? (int)$_SESSION['user_type'] : USER_TYPE_USER;
        if ($roleCode !== USER_TYPE_ADMIN) {
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'Admin role required.']);
            exit;
        }

        if ($assn_ID === '') {
            echo json_encode(['success' => false, 'error' => 'Missing assn_ID']);
            exit;
        }

        $jurisdictionKey = 'global/default';
        $profilePaths = [
            rtrim((string)$path_userfiles, '/') . '/' . $assn_ID . '/Profile_' . $assn_ID . '.json',
            rtrim((string)$path_userfiles, '/') . '/' . $assn_ID . '/profile.json',
            rtrim((string)$path_userfiles, '/') . '/' . $assn_ID . '/Profile.json',
        ];
        $profileFound = null;
        foreach ($profilePaths as $profilePath) {
            if (is_file($profilePath)) {
                $profileFound = $profilePath;
                break;
            }
        }
        if ($profileFound !== null) {
            $profileData = json_decode((string)@file_get_contents($profileFound), true);
            if (is_array($profileData)) {
                $country = '';
                $stateAbbr = '';
                if (is_array($profileData['country'] ?? null)) {
                    $countryField = $profileData['country'];
                    if (is_array($countryField) && isset($countryField['value'])) {
                        $country = strtolower(trim((string)$countryField['value']));
                    }
                } elseif (is_string($profileData['country'] ?? null)) {
                    $country = strtolower(trim($profileData['country']));
                }
                if (is_array($profileData['state_abbr'] ?? null)) {
                    $stateField = $profileData['state_abbr'];
                    if (is_array($stateField) && isset($stateField['value'])) {
                        $stateAbbr = strtolower(trim((string)$stateField['value']));
                    }
                } elseif (is_string($profileData['state_abbr'] ?? null)) {
                    $stateAbbr = strtolower(trim($profileData['state_abbr']));
                }

                $jurisdictionKey = \HOAKit\Jurisdictions::keyFromProfile(
                    $country ?: null,
                    $stateAbbr ?: null
                );
            }
        }

        $topicKeys = [];
        $gendocsBase = APP_ROOT . '/docs_factory/gendocs/legal_packages/jurisdictions/' . $jurisdictionKey;
        if (is_dir($gendocsBase)) {
            $scanner = function ($dir, $prefix = '') use (&$scanner, &$topicKeys) {
                if (!is_dir($dir)) return;
                try {
                    $iterator = new \DirectoryIterator($dir);
                    foreach ($iterator as $entry) {
                        if ($entry->isDot()) continue;
                        if ($entry->isFile() && strtolower((string)pathinfo($entry->getFilename(), PATHINFO_EXTENSION)) === 'md') {
                            $filename = pathinfo($entry->getFilename(), PATHINFO_FILENAME);
                            $topicKey = $prefix . $filename;
                            if (!in_array($topicKey, $topicKeys, true)) {
                                $topicKeys[] = $topicKey;
                            }
                        } elseif ($entry->isDir()) {
                            $newPrefix = $prefix . $entry->getFilename() . '/';
                            $scanner($entry->getPathname(), $newPrefix);
                        }
                    }
                } catch (\Exception $e) {
                    // Non-fatal scan issues are ignored for this utility listing.
                }
            };
            $scanner($gendocsBase);
        }

        sort($topicKeys, SORT_STRING);
        echo json_encode([
            'success' => true,
            'assn_id' => $assn_ID,
            'jurisdiction_key' => $jurisdictionKey,
            'topic_keys' => $topicKeys,
        ]);
        exit;
    } elseif ($action === 'testGovdocTopicSubtopic') {
        header('Content-Type: application/json');

        $roleCode = isset($_SESSION['user_type']) ? (int)$_SESSION['user_type'] : USER_TYPE_USER;
        if ($roleCode !== USER_TYPE_ADMIN) {
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'Admin role required.']);
            exit;
        }

        $topicKey = trim((string)($_POST['topic_key'] ?? ''));
        $forceRefresh = !empty($_POST['force_refresh']) && (string)$_POST['force_refresh'] !== '0';
        if ($assn_ID === '') {
            echo json_encode(['success' => false, 'error' => 'Missing assn_ID']);
            exit;
        }
        if (!preg_match('/^[a-z0-9_\-]+\/[a-z0-9_\-]+$/', $topicKey)) {
            echo json_encode(['success' => false, 'error' => 'Invalid topic_key format. Expected category/subtopic.']);
            exit;
        }

        $assnRoot = rtrim((string)$path_userfiles, '/') . '/' . $assn_ID;
        $service = new \HOAKit\GovdocModifiedService($assn_ID, $assnRoot);

        $govdocTexts = $service->loadGovdocTexts();
        if (empty($govdocTexts)) {
            echo json_encode(['success' => false, 'error' => 'No governing document text available.']);
            exit;
        }

        $jurisdictionKey = 'global/default';
        $profilePaths = [
            rtrim((string)$path_userfiles, '/') . '/' . $assn_ID . '/Profile_' . $assn_ID . '.json',
            rtrim((string)$path_userfiles, '/') . '/' . $assn_ID . '/profile.json',
            rtrim((string)$path_userfiles, '/') . '/' . $assn_ID . '/Profile.json',
        ];
        $profileFound = null;
        foreach ($profilePaths as $profilePath) {
            if (is_file($profilePath)) {
                $profileFound = $profilePath;
                break;
            }
        }
        if ($profileFound !== null) {
            $profileData = json_decode((string)@file_get_contents($profileFound), true);
            if (is_array($profileData)) {
                $country = '';
                $stateAbbr = '';
                if (is_array($profileData['country'] ?? null)) {
                    $countryField = $profileData['country'];
                    if (is_array($countryField) && isset($countryField['value'])) {
                        $country = strtolower(trim((string)$countryField['value']));
                    }
                } elseif (is_string($profileData['country'] ?? null)) {
                    $country = strtolower(trim($profileData['country']));
                }
                if (is_array($profileData['state_abbr'] ?? null)) {
                    $stateField = $profileData['state_abbr'];
                    if (is_array($stateField) && isset($stateField['value'])) {
                        $stateAbbr = strtolower(trim((string)$stateField['value']));
                    }
                } elseif (is_string($profileData['state_abbr'] ?? null)) {
                    $stateAbbr = strtolower(trim($profileData['state_abbr']));
                }

                $jurisdictionKey = \HOAKit\Jurisdictions::keyFromProfile(
                    $country ?: null,
                    $stateAbbr ?: null
                );
            }
        }

        $authorIdForLegal = $_SESSION['author_id'] ?? null;
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        $authorLegalBase = $authorIdForLegal ? rtrim(getAuthorfilesLegalPackagesPath($authorIdForLegal), '/') : '';
        $legalResolver = new \HOAKit\LegalPackageResolver($authorLegalBase, APP_ROOT . '/docs_factory/gendocs/legal_packages');
        $baseContent = $legalResolver->content($topicKey, $jurisdictionKey);
        if (trim((string)$baseContent) === '') {
            echo json_encode(['success' => false, 'error' => 'No base content found for selected topic.']);
            exit;
        }

        $clearTopicCacheEntry = static function (string $assnRootPath, string $key): void {
            $clean = preg_replace('/[^a-zA-Z0-9_\-\/]/', '', $key);
            if (!is_string($clean) || $clean === '' || str_contains($clean, '..') || str_starts_with($clean, '/')) {
                return;
            }
            $clean = trim($clean, '/');
            $topicPath = $assnRootPath . '/Govdoc_Modified/' . $clean . '.md';
            if (is_file($topicPath)) {
                @unlink($topicPath);
            }

            $metaPath = $assnRootPath . '/Govdoc_Modified/extraction_metadata.json';
            if (!is_file($metaPath)) return;
            $meta = json_decode((string)@file_get_contents($metaPath), true);
            if (!is_array($meta)) return;

            if (is_array($meta['extracted_topics'] ?? null)) {
                $meta['extracted_topics'] = array_values(array_filter($meta['extracted_topics'], static function ($k) use ($clean) {
                    return (string)$k !== $clean;
                }));
            }
            if (is_array($meta['conflicts'] ?? null) && isset($meta['conflicts'][$clean])) {
                unset($meta['conflicts'][$clean]);
            }
            @file_put_contents($metaPath, json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        };

        $topicResultCachePath = $assnRoot . '/Govdoc_Modified/topic_result_cache.json';
        $legacyTopicTestCachePath = $assnRoot . '/Govdoc_Modified/topic_test_cache.json';
        $loadTopicResultCache = static function (string $cachePath, string $legacyPath = ''): array {
            if (is_file($cachePath)) {
                $decoded = json_decode((string)@file_get_contents($cachePath), true);
                if (is_array($decoded)) {
                    return $decoded;
                }
            }
            if ($legacyPath !== '' && is_file($legacyPath)) {
                $decoded = json_decode((string)@file_get_contents($legacyPath), true);
                if (is_array($decoded)) {
                    return $decoded;
                }
            }
            return [];
        };
        $saveTopicResultCache = static function (string $cachePath, array $cache): void {
            $dir = dirname($cachePath);
            if (!is_dir($dir)) {
                @mkdir($dir, 0777, true);
            }
            // Keep cache bounded to avoid unbounded growth.
            if (count($cache) > 300) {
                $cache = array_slice($cache, -300, null, true);
            }
            @file_put_contents($cachePath, json_encode($cache, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        };

        $govdocFingerprintHash = hash(
            'sha256',
            json_encode($service->computeGovdocFingerprints(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '[]'
        );
        $baseContentHash = hash('sha256', (string)$baseContent);
        $modelSignature = implode('|', [
            (string)(getenv('AI_PROVIDER') ?: ''),
            (string)(getenv('AI_MODEL') ?: ''),
            (string)(getenv('AI_LEGAL_MODEL') ?: ''),
            (string)(getenv('AI_EXTRACTION_MODEL') ?: ''),
            (string)(getenv('AI_PROMPT_VERSION') ?: ''),
        ]);
        $testCacheKey = hash('sha256', implode('|', [
            $topicKey,
            $jurisdictionKey,
            $baseContentHash,
            $govdocFingerprintHash,
            $modelSignature,
        ]));

        $started = microtime(true);
        if (!$forceRefresh) {
            $cached = $service->getTopicContent($topicKey, (string)$baseContent);
            if ($cached !== null && trim($cached) !== '') {
                echo json_encode([
                    'success' => true,
                    'topic_key' => $topicKey,
                    'jurisdiction_key' => $jurisdictionKey,
                    'source' => 'cached',
                    'ai_modified' => true,
                    'content' => $cached,
                    'conflicts' => [],
                    'duration_secs' => round(microtime(true) - $started, 2),
                ]);
                exit;
            }

            $topicResultCache = $loadTopicResultCache($topicResultCachePath, $legacyTopicTestCachePath);
            $cachedRecord = $topicResultCache[$testCacheKey] ?? null;
            if (is_array($cachedRecord) && trim((string)($cachedRecord['content'] ?? '')) !== '') {
                echo json_encode([
                    'success' => true,
                    'topic_key' => $topicKey,
                    'jurisdiction_key' => $jurisdictionKey,
                    'source' => 'test_cache',
                    'ai_modified' => !empty($cachedRecord['ai_modified']),
                    'content' => (string)$cachedRecord['content'],
                    'conflicts' => (array)($cachedRecord['conflicts'] ?? []),
                    'duration_secs' => round(microtime(true) - $started, 2),
                ]);
                exit;
            }
        } else {
            $clearTopicCacheEntry($assnRoot, $topicKey);
            $topicResultCache = $loadTopicResultCache($topicResultCachePath, $legacyTopicTestCachePath);
            $changed = false;
            foreach ($topicResultCache as $key => $record) {
                if (is_array($record) && (string)($record['topic_key'] ?? '') === $topicKey) {
                    unset($topicResultCache[$key]);
                    $changed = true;
                }
            }
            if ($changed) {
                $saveTopicResultCache($topicResultCachePath, $topicResultCache);
            }
            if (is_file($legacyTopicTestCachePath)) {
                @unlink($legacyTopicTestCachePath);
            }
        }

        $result = $service->extractAndSaveTopic($topicKey, $jurisdictionKey, (string)$baseContent, $govdocTexts);
        if (empty($result['success'])) {
            echo json_encode([
                'success' => false,
                'error' => (string)($result['error'] ?? 'Topic test failed.'),
                'raw_excerpt' => (string)($result['raw_excerpt'] ?? ''),
                'duration_secs' => round(microtime(true) - $started, 2),
            ]);
            exit;
        }

        $topicResultCache = $loadTopicResultCache($topicResultCachePath, $legacyTopicTestCachePath);
        $topicResultCache[$testCacheKey] = [
            'topic_key' => $topicKey,
            'jurisdiction_key' => $jurisdictionKey,
            'content' => (string)($result['content'] ?? ''),
            'ai_modified' => !empty($result['ai_modified']),
            'conflicts' => (array)($result['conflicts'] ?? []),
            'attorney_conflicts' => $result['attorney_conflicts'] ?? null,
            'base_hash' => $baseContentHash,
            'govdoc_hash' => $govdocFingerprintHash,
            'model_signature' => $modelSignature,
            'updated_at' => date('c'),
        ];
        $saveTopicResultCache($topicResultCachePath, $topicResultCache);
        if (is_file($legacyTopicTestCachePath)) {
            @unlink($legacyTopicTestCachePath);
        }

        echo json_encode([
            'success' => true,
            'topic_key' => $topicKey,
            'jurisdiction_key' => $jurisdictionKey,
            'source' => 'live',
            'ai_modified' => !empty($result['ai_modified']),
            'content' => (string)($result['content'] ?? ''),
            'conflicts' => (array)($result['conflicts'] ?? []),
            'duration_secs' => round(microtime(true) - $started, 2),
        ]);
        exit;
    } elseif ($action === 'getCachedGovdocTopicSubtopic') {
        header('Content-Type: application/json');

        $roleCode = isset($_SESSION['user_type']) ? (int)$_SESSION['user_type'] : USER_TYPE_USER;
        if ($roleCode !== USER_TYPE_ADMIN) {
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'Admin role required.']);
            exit;
        }

        $topicKey = trim((string)($_POST['topic_key'] ?? ''));
        if ($assn_ID === '') {
            echo json_encode(['success' => false, 'error' => 'Missing assn_ID']);
            exit;
        }
        if (!preg_match('/^[a-z0-9_\-]+\/[a-z0-9_\-]+$/', $topicKey)) {
            echo json_encode(['success' => false, 'error' => 'Invalid topic_key format. Expected category/subtopic.']);
            exit;
        }

        $assnRoot = rtrim((string)$path_userfiles, '/') . '/' . $assn_ID;
        $service = new \HOAKit\GovdocModifiedService($assn_ID, $assnRoot);

        $jurisdictionKey = 'global/default';
        $profilePaths = [
            rtrim((string)$path_userfiles, '/') . '/' . $assn_ID . '/Profile_' . $assn_ID . '.json',
            rtrim((string)$path_userfiles, '/') . '/' . $assn_ID . '/profile.json',
            rtrim((string)$path_userfiles, '/') . '/' . $assn_ID . '/Profile.json',
        ];
        $profileFound = null;
        foreach ($profilePaths as $profilePath) {
            if (is_file($profilePath)) {
                $profileFound = $profilePath;
                break;
            }
        }
        if ($profileFound !== null) {
            $profileData = json_decode((string)@file_get_contents($profileFound), true);
            if (is_array($profileData)) {
                $country = '';
                $stateAbbr = '';
                if (is_array($profileData['country'] ?? null)) {
                    $countryField = $profileData['country'];
                    if (is_array($countryField) && isset($countryField['value'])) {
                        $country = strtolower(trim((string)$countryField['value']));
                    }
                } elseif (is_string($profileData['country'] ?? null)) {
                    $country = strtolower(trim($profileData['country']));
                }
                if (is_array($profileData['state_abbr'] ?? null)) {
                    $stateField = $profileData['state_abbr'];
                    if (is_array($stateField) && isset($stateField['value'])) {
                        $stateAbbr = strtolower(trim((string)$stateField['value']));
                    }
                } elseif (is_string($profileData['state_abbr'] ?? null)) {
                    $stateAbbr = strtolower(trim($profileData['state_abbr']));
                }

                $jurisdictionKey = \HOAKit\Jurisdictions::keyFromProfile(
                    $country ?: null,
                    $stateAbbr ?: null
                );
            }
        }

        $authorIdForLegal = $_SESSION['author_id'] ?? null;
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        $authorLegalBase = $authorIdForLegal ? rtrim(getAuthorfilesLegalPackagesPath($authorIdForLegal), '/') : '';
        $legalResolver = new \HOAKit\LegalPackageResolver($authorLegalBase, APP_ROOT . '/docs_factory/gendocs/legal_packages');
        $baseContent = $legalResolver->content($topicKey, $jurisdictionKey);
        $cachedMd = $service->getTopicContent($topicKey, (string)$baseContent);
        if ($cachedMd !== null) {
            echo json_encode([
                'success' => true,
                'has_cache' => true,
                'source' => 'cached',
                'topic_key' => $topicKey,
                'content' => $cachedMd,
                'updated_at' => null,
            ]);
            exit;
        }
        if (trim((string)$baseContent) === '') {
            echo json_encode(['success' => true, 'has_cache' => false, 'source' => '', 'topic_key' => $topicKey, 'content' => '', 'updated_at' => null]);
            exit;
        }

        $topicResultCachePath = $assnRoot . '/Govdoc_Modified/topic_result_cache.json';
        $legacyTopicTestCachePath = $assnRoot . '/Govdoc_Modified/topic_test_cache.json';
        $cache = [];
        if (is_file($topicResultCachePath)) {
            $decoded = json_decode((string)@file_get_contents($topicResultCachePath), true);
            if (is_array($decoded)) {
                $cache = $decoded;
            }
        }
        if (empty($cache) && is_file($legacyTopicTestCachePath)) {
            $decoded = json_decode((string)@file_get_contents($legacyTopicTestCachePath), true);
            if (is_array($decoded)) {
                $cache = $decoded;
            }
        }

        $govdocFingerprintHash = hash(
            'sha256',
            json_encode($service->computeGovdocFingerprints(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '[]'
        );
        $baseContentHash = hash('sha256', (string)$baseContent);
        $modelSignature = implode('|', [
            (string)(getenv('AI_PROVIDER') ?: ''),
            (string)(getenv('AI_MODEL') ?: ''),
            (string)(getenv('AI_LEGAL_MODEL') ?: ''),
            (string)(getenv('AI_EXTRACTION_MODEL') ?: ''),
            (string)(getenv('AI_PROMPT_VERSION') ?: ''),
        ]);
        $cacheKey = hash('sha256', implode('|', [
            $topicKey,
            $jurisdictionKey,
            $baseContentHash,
            $govdocFingerprintHash,
            $modelSignature,
        ]));

        $record = $cache[$cacheKey] ?? null;
        if (is_array($record) && trim((string)($record['content'] ?? '')) !== '') {
            echo json_encode([
                'success' => true,
                'has_cache' => true,
                'source' => 'result_cache',
                'topic_key' => $topicKey,
                'content' => (string)$record['content'],
                'updated_at' => (string)($record['updated_at'] ?? ''),
            ]);
            exit;
        }

        echo json_encode([
            'success' => true,
            'has_cache' => false,
            'source' => '',
            'topic_key' => $topicKey,
            'content' => '',
            'updated_at' => null,
        ]);
        exit;
    } elseif ($action === 'prepareGovdocModifiedTopics') {
        // Extract / cache user's per-topic governing-document-customized entries.
        // Called at generation start with AIEnhance enabled.
        // If topicKeys is empty, extract ALL topics for the jurisdiction.
        header('Content-Type: application/json');

        // This action can legitimately run for several minutes (multiple AI calls).
        // Prevent PHP max_execution_time from terminating around topic 4-5.
        @set_time_limit(0);
        @ini_set('max_execution_time', '0');

        // author_id is the only session value this branch needs; capture it and drop
        // the lock before any govdoc loading so other requests are not serialized.
        $authorIdForLegal = $_SESSION['author_id'] ?? null;
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        $topicKeys = (array)(json_decode($_POST['topic_keys'] ?? '[]', true) ?: []);
        $generatedDocFolder = trim((string)($_POST['generated_doc_folder'] ?? ''), '/');
        $generationRunId = trim((string)($_POST['generation_run_id'] ?? ''));

        if ($assn_ID === '') {
            echo json_encode(['success' => false, 'error' => 'Missing assn_ID']);
            exit;
        }

        $assnRoot = rtrim(getAssociationStorageRootFromDocumentsBase($rel_pages_base_dir), '/');
        $progressDir = $assnRoot . '/Govdoc_Modified';
        $progressPath = $progressDir . '/extraction_progress.json';
        $historyDir = $progressDir . '/run_history';
        if (!is_dir($progressDir)) {
            @mkdir($progressDir, 0777, true);
        }
        if (!is_dir($historyDir)) {
            @mkdir($historyDir, 0777, true);
        }

        $runId = gmdate('Ymd_His') . '_' . substr(bin2hex(random_bytes(4)), 0, 8);

        // Shown to the user as a countdown; filled in once the work is known.
        $topicWork = [];
        $writeExtractionProgress = function (array $progress) use ($progressPath, &$topicWork) {
            $progress += $topicWork;
            $progress['updated_at'] = date('c');
            @file_put_contents($progressPath, json_encode($progress, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        };

        $classifyExtractionError = function (string $msg): string {
            $m = strtolower(trim($msg));
            if ($m === '') return 'unknown';
            if (str_contains($m, 'timed out') || str_contains($m, 'timeout')) return 'timeout';
            if (str_contains($m, 'empty ai response')) return 'empty_response';
            if (str_contains($m, 'invalid ai json response')) return 'invalid_json';
            if (str_contains($m, 'deprecated')) return 'request_contract';
            if (str_contains($m, 'auth') || str_contains($m, '401') || str_contains($m, '403')) return 'auth';
            return 'other';
        };

        $writeExtractionProgress([
            'phase' => 'starting',
            'done' => false,
            'run_id' => $runId,
            'assn_id' => $assn_ID,
            'message' => 'Preparing extraction context...',
            'started_at' => date('c'),
        ]);

        $service  = new \HOAKit\GovdocModifiedService($assn_ID, $assnRoot);

        // Invalidate if governing docs, or the text read from them, have changed since last extraction.
        $invalidated = false;
        if ($service->needsInvalidation()) {
            $service->invalidate();
            $invalidated = true;
        }

        $govdocTexts = $service->loadGovdocTexts();
        if (empty($govdocTexts)) {
            $writeExtractionProgress([
                'phase' => 'done',
                'done' => true,
                'run_id' => $runId,
                'assn_id' => $assn_ID,
                'message' => 'No governing documents available.',
                'total_topics' => 0,
                'topics_needing_extraction' => 0,
                'cached_topics' => 0,
                'processed_topics' => 0,
                'current_index' => 0,
                'current_topic' => '',
                'changed_count' => 0,
                'extracted_count' => 0,
                'malformed_json_count' => 0,
                'error_count' => 0,
                'started_at' => date('c'),
            ]);
            echo json_encode(['success' => true, 'skipped' => true, 'reason' => 'No governing documents available', 'changed' => [], 'extracted' => [], 'cached' => [], 'malformed_json_count' => 0]);
            exit;
        }

        // Derive jurisdiction key from the association's saved profile.
        $jurisdictionKey = 'global/default';
        if (!empty($assn_ID)) {
            // Try multiple profile filename patterns
            $profilePaths = hoaIsAuthorMode()
                ? [rtrim((string)$path_authorfiles, '/') . '/' . $authorIdForLegal . '/test_profiles/Profile_' . $assn_ID . '.json']
                : [
                    rtrim((string)$path_userfiles, '/') . '/' . $assn_ID . '/Profile_' . $assn_ID . '.json',
                    rtrim((string)$path_userfiles, '/') . '/' . $assn_ID . '/profile.json',
                    rtrim((string)$path_userfiles, '/') . '/' . $assn_ID . '/Profile.json',
                ];
            $profileFound = null;
            foreach ($profilePaths as $profilePath) {
                if (is_file($profilePath)) {
                    $profileFound = $profilePath;
                    break;
                }
            }
            if ($profileFound !== null) {
                $profileData = json_decode((string)@file_get_contents($profileFound), true);
                if (is_array($profileData)) {
                    // The raw profile JSON has form field structures with 'value' properties
                    // Extract the 'value' field from country and state_abbr form fields
                    $country = '';
                    $stateAbbr = '';

                    // Extract country value from form field structure
                    if (is_array($profileData['country'] ?? null)) {
                        $countryField = $profileData['country'];
                        if (is_array($countryField) && isset($countryField['value'])) {
                            $country = strtolower(trim((string)$countryField['value']));
                        }
                    } elseif (is_string($profileData['country'] ?? null)) {
                        $country = strtolower(trim($profileData['country']));
                    }

                    // Extract state_abbr value from form field structure
                    if (is_array($profileData['state_abbr'] ?? null)) {
                        $stateField = $profileData['state_abbr'];
                        if (is_array($stateField) && isset($stateField['value'])) {
                            $stateAbbr = strtolower(trim((string)$stateField['value']));
                        }
                    } elseif (is_string($profileData['state_abbr'] ?? null)) {
                        $stateAbbr = strtolower(trim($profileData['state_abbr']));
                    }

                    // Use the Jurisdictions helper to build the key
                    $jurisdictionKey = \HOAKit\Jurisdictions::keyFromProfile(
                        $country ?: null,
                        $stateAbbr ?: null
                    );
                }
            }
        }

        // If no specific topics requested, scan jurisdiction folder for all available topics.
        if (empty($topicKeys)) {
            // Construct jurisdiction path from gendocs legal_packages/jurisdictions directory
            $gendocs_base = APP_ROOT . '/docs_factory/gendocs/legal_packages/jurisdictions/' . $jurisdictionKey;

            $topicKeys = [];
            if (is_dir($gendocs_base)) {
                $scanner = function ($dir, $prefix = '') use (&$scanner, &$topicKeys) {
                    if (!is_dir($dir)) return;
                    try {
                        $iterator = new \DirectoryIterator($dir);
                        foreach ($iterator as $entry) {
                            if ($entry->isDot()) continue;
                            if ($entry->isFile() && strtolower((string)pathinfo($entry->getFilename(), PATHINFO_EXTENSION)) === 'md') {
                                $filename = pathinfo($entry->getFilename(), PATHINFO_FILENAME);
                                $topicKey = $prefix . $filename;
                                if (!in_array($topicKey, $topicKeys, true)) {
                                    $topicKeys[] = $topicKey;
                                }
                            } elseif ($entry->isDir()) {
                                $newPrefix = $prefix . $entry->getFilename() . '/';
                                $scanner($entry->getPathname(), $newPrefix);
                            }
                        }
                    } catch (\Exception $e) {
                        // Silently skip scanner errors
                    }
                };
                $scanner($gendocs_base);
            }
        }

        // Build LegalPackageResolver to retrieve base content per topic.
        $authorLegalBase  = $authorIdForLegal ? rtrim(getAuthorfilesLegalPackagesPath($authorIdForLegal), '/') : '';
        $legalResolver    = new \HOAKit\LegalPackageResolver($authorLegalBase, APP_ROOT . '/docs_factory/gendocs/legal_packages');

        $topicResultCachePath = $assnRoot . '/Govdoc_Modified/topic_result_cache.json';
        $legacyTopicTestCachePath = $assnRoot . '/Govdoc_Modified/topic_test_cache.json';
        $loadTopicResultCache = static function (string $cachePath, string $legacyPath = ''): array {
            if (is_file($cachePath)) {
                $decoded = json_decode((string)@file_get_contents($cachePath), true);
                if (is_array($decoded)) {
                    return $decoded;
                }
            }
            if ($legacyPath !== '' && is_file($legacyPath)) {
                $decoded = json_decode((string)@file_get_contents($legacyPath), true);
                if (is_array($decoded)) {
                    return $decoded;
                }
            }
            return [];
        };
        $saveTopicResultCache = static function (string $cachePath, array $cache): void {
            $dir = dirname($cachePath);
            if (!is_dir($dir)) {
                @mkdir($dir, 0777, true);
            }
            if (count($cache) > 300) {
                $cache = array_slice($cache, -300, null, true);
            }
            @file_put_contents($cachePath, json_encode($cache, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        };

        $govdocFingerprintHash = hash(
            'sha256',
            json_encode($service->computeGovdocFingerprints(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '[]'
        );
        $modelSignature = implode('|', [
            (string)(getenv('AI_PROVIDER') ?: ''),
            (string)(getenv('AI_MODEL') ?: ''),
            (string)(getenv('AI_LEGAL_MODEL') ?: ''),
            (string)(getenv('AI_EXTRACTION_MODEL') ?: ''),
            (string)(getenv('AI_PROMPT_VERSION') ?: ''),
        ]);
        $topicResultCache = $loadTopicResultCache($topicResultCachePath, $legacyTopicTestCachePath);
        $topicResultCacheDirty = false;

        $needing = $service->topicsNeedingExtraction(
            $topicKeys,
            static fn(string $topicKey): string => (string)$legalResolver->content($topicKey, $jurisdictionKey)
        );
        $cached  = array_values(array_diff($topicKeys, $needing));

        $extracted  = [];
        $unchanged  = [];
        $conflicts  = [];
        $errors     = [];
        $errorDetails = [];
        $skippedTopics = [];
        $topicOutcomes = [];
        $aborted = false;
        $abortReason = '';
        $consecutiveTimeouts = 0;
        $maxConsecutiveTimeouts = 3;
        $malformedJsonCount = 0;

        $plan = \HOAKit\GovdocModifiedService::planTopicWork(
            $needing,
            static fn(string $topicKey): string => (string)$legalResolver->content($topicKey, $jurisdictionKey),
            $topicResultCache,
            $jurisdictionKey,
            $govdocFingerprintHash,
            $modelSignature,
            $invalidated
        );
        $topicWork = [
            'ai_topics_total' => count($plan['topics']),
            'ai_topics_done' => 0,
            'ai_reason' => $plan['reason'],
            'ai_seconds_per_topic' => round($service->expectedSecondsPerTopic(), 1),
        ];

        $processingStartTime = microtime(true);
        $needing_count = count($needing);
        $cached_count = count($cached);
        $totalTopicsToProcess = $needing_count + $cached_count;

        // Log extraction start
        error_log("🔍 Extraction starting: {$totalTopicsToProcess} total topics, {$needing_count} needing extraction, {$cached_count} cached");
        $writeExtractionProgress([
            'phase' => 'processing',
            'done' => false,
            'run_id' => $runId,
            'assn_id' => $assn_ID,
            'message' => 'Extracting topic customizations...',
            'total_topics' => $totalTopicsToProcess,
            'topics_needing_extraction' => $needing_count,
            'cached_topics' => $cached_count,
            'processed_topics' => 0,
            'current_index' => 0,
            'current_topic' => '',
            'current_topic_started_at' => '',
            'changed_count' => 0,
            'extracted_count' => 0,
            'unchanged_count' => 0,
            'conflict_count' => 0,
            'malformed_json_count' => 0,
            'error_count' => 0,
            'last_error' => '',
            'started_at' => date('c'),
        ]);

        foreach ($needing as $idx => $topicKey) {
            $processedSoFar = $idx + 1;
            error_log("🔍 Extracting topic {$processedSoFar}/{$needing_count}: {$topicKey}");
            $writeExtractionProgress([
                'phase' => 'processing',
                'done' => false,
                'run_id' => $runId,
                'assn_id' => $assn_ID,
                'message' => "Processing topic {$processedSoFar}/{$needing_count}",
                'total_topics' => $totalTopicsToProcess,
                'topics_needing_extraction' => $needing_count,
                'cached_topics' => $cached_count,
                'processed_topics' => $processedSoFar - 1,
                'current_index' => $processedSoFar,
                'current_topic' => $topicKey,
                'current_topic_started_at' => date('c'),
                'changed_count' => count($extracted),
                'extracted_count' => count($extracted),
                'unchanged_count' => count($unchanged),
                'conflict_count' => array_sum(array_map('count', $conflicts)),
                'malformed_json_count' => $malformedJsonCount,
                'error_count' => count($errors),
                'last_error' => '',
                'started_at' => date('c'),
            ]);

            $baseContent = $legalResolver->content($topicKey, $jurisdictionKey);
            if (trim($baseContent) === '') {
                error_log("⚠️  Topic {$topicKey} has no base content");
                $errors[] = $topicKey;
                $topicOutcomes[$topicKey] = [
                    'status' => 'error',
                    'error' => 'No base content',
                    'error_class' => 'base_content_missing',
                ];
                continue;
            }

            $baseContentHash = hash('sha256', (string)$baseContent);
            $topicResultCacheKey = hash('sha256', implode('|', [
                $topicKey,
                $jurisdictionKey,
                $baseContentHash,
                $govdocFingerprintHash,
                $modelSignature,
            ]));

            $cachedTopicResult = $topicResultCache[$topicResultCacheKey] ?? null;
            if (is_array($cachedTopicResult) && trim((string)($cachedTopicResult['content'] ?? '')) !== '' && empty($cachedTopicResult['ai_modified'])) {
                $unchanged[] = $topicKey;
                $topicOutcomes[$topicKey] = [
                    'status' => 'unchanged',
                    'conflicts' => count((array)($cachedTopicResult['conflicts'] ?? [])),
                    'source' => 'result_cache',
                ];
                error_log("⚡ Topic {$topicKey} reused from result cache (unchanged)");
                continue;
            }

            $result = $service->extractAndSaveTopic($topicKey, $jurisdictionKey, $baseContent, $govdocTexts);
            $topicWork['ai_topics_done']++;
            if ($result['success']) {
                $consecutiveTimeouts = 0;
                if (!empty($result['conflicts'])) {
                    $conflicts[$topicKey] = $result['conflicts'];
                }

                $topicResultCache[$topicResultCacheKey] = [
                    'topic_key' => $topicKey,
                    'jurisdiction_key' => $jurisdictionKey,
                    'content' => (string)($result['content'] ?? ''),
                    'ai_modified' => !empty($result['ai_modified']),
                    'conflicts' => (array)($result['conflicts'] ?? []),
                    'attorney_conflicts' => $result['attorney_conflicts'] ?? null,
                    'base_hash' => $baseContentHash,
                    'govdoc_hash' => $govdocFingerprintHash,
                    'model_signature' => $modelSignature,
                    'updated_at' => date('c'),
                ];
                // Saved after every topic: an interrupted run must not pay for finished topics again, and a customized copy
                // counts as current only while its record here exists.
                $saveTopicResultCache($topicResultCachePath, $topicResultCache);
                $topicResultCacheDirty = true;

                // Only add to extracted if AI actually modified the content
                if (!empty($result['ai_modified'])) {
                    $extracted[] = $topicKey;
                    $topicOutcomes[$topicKey] = [
                        'status' => 'changed',
                        'conflicts' => count((array)($result['conflicts'] ?? [])),
                    ];
                    error_log("✅ Topic {$topicKey} saved (modified)");
                } else {
                    $unchanged[] = $topicKey;
                    $topicOutcomes[$topicKey] = [
                        'status' => 'unchanged',
                        'conflicts' => count((array)($result['conflicts'] ?? [])),
                    ];
                    error_log("⊘ Topic {$topicKey} processed (no modifications)");
                }
            } else {
                $errMsg = (string)($result['error'] ?? 'unknown');
                $errClass = $classifyExtractionError($errMsg);
                $rawExcerpt = trim((string)($result['raw_excerpt'] ?? ''));
                error_log("❌ Topic {$topicKey} extraction failed: " . $errMsg);
                $errors[] = $topicKey;
                $errorDetails[$topicKey] = $errMsg;
                $topicOutcomes[$topicKey] = [
                    'status' => 'error',
                    'error' => $errMsg,
                    'error_class' => $errClass,
                ];
                if ($errClass === 'invalid_json') {
                    $malformedJsonCount++;
                }
                if ($rawExcerpt !== '') {
                    $topicOutcomes[$topicKey]['raw_excerpt'] = $rawExcerpt;
                }

                $writeExtractionProgress([
                    'phase' => 'processing',
                    'done' => false,
                    'run_id' => $runId,
                    'assn_id' => $assn_ID,
                    'message' => "Topic {$processedSoFar}/{$needing_count} failed.",
                    'total_topics' => $totalTopicsToProcess,
                    'topics_needing_extraction' => $needing_count,
                    'cached_topics' => $cached_count,
                    'processed_topics' => $processedSoFar,
                    'current_index' => $processedSoFar,
                    'current_topic' => $topicKey,
                    'current_topic_started_at' => '',
                    'changed_count' => count($extracted),
                    'extracted_count' => count($extracted),
                    'unchanged_count' => count($unchanged),
                    'conflict_count' => array_sum(array_map('count', $conflicts)),
                    'malformed_json_count' => $malformedJsonCount,
                    'error_count' => count($errors),
                    'last_error' => $errMsg,
                    'started_at' => date('c'),
                ]);

                if (stripos($errMsg, 'timed out') !== false || stripos($errMsg, 'timeout') !== false) {
                    $consecutiveTimeouts++;
                } else {
                    $consecutiveTimeouts = 0;
                }

                if ($consecutiveTimeouts >= $maxConsecutiveTimeouts) {
                    $aborted = true;
                    $abortReason = "AI timed out for {$maxConsecutiveTimeouts} consecutive topics";

                    // Remaining topics are skipped to keep run responsive.
                    for ($j = $idx + 1; $j < $needing_count; $j++) {
                        $skippedTopics[] = $needing[$j];
                    }

                    $writeExtractionProgress([
                        'phase' => 'done',
                        'done' => true,
                        'run_id' => $runId,
                        'assn_id' => $assn_ID,
                        'message' => 'Extraction stopped early due to repeated AI timeouts.',
                        'aborted' => true,
                        'abort_reason' => $abortReason,
                        'total_topics' => $totalTopicsToProcess,
                        'topics_needing_extraction' => $needing_count,
                        'cached_topics' => $cached_count,
                        'processed_topics' => $processedSoFar,
                        'current_index' => $processedSoFar,
                        'current_topic' => $topicKey,
                        'current_topic_started_at' => '',
                        'changed_count' => count($extracted),
                        'extracted_count' => count($extracted),
                        'unchanged_count' => count($unchanged),
                        'conflict_count' => array_sum(array_map('count', $conflicts)),
                        'malformed_json_count' => $malformedJsonCount,
                        'error_count' => count($errors),
                        'skipped_count' => count($skippedTopics),
                        'last_error' => $errMsg,
                        'started_at' => date('c'),
                    ]);

                    error_log("⏹️ Extraction aborted: {$abortReason}; skipped " . count($skippedTopics) . " remaining topic(s)");
                    break;
                }
            }
        }

        if ($topicResultCacheDirty) {
            if (is_file($legacyTopicTestCachePath)) {
                @unlink($legacyTopicTestCachePath);
            }
        }

        $processingEndTime = microtime(true);
        $processingDuration = round($processingEndTime - $processingStartTime, 2);


        $writeExtractionProgress([
            'phase' => 'done',
            'done' => true,
            'run_id' => $runId,
            'assn_id' => $assn_ID,
            'message' => 'Extraction complete.',
            'aborted' => $aborted,
            'abort_reason' => $abortReason,
            'total_topics' => $totalTopicsToProcess,
            'topics_needing_extraction' => $needing_count,
            'cached_topics' => $cached_count,
            'processed_topics' => $aborted ? (count($extracted) + count($errors)) : $needing_count,
            'current_index' => $aborted ? (count($extracted) + count($errors)) : $needing_count,
            'current_topic' => '',
            'current_topic_started_at' => '',
            'changed_count' => count($extracted),
            'extracted_count' => count($extracted),
            'unchanged_count' => count($unchanged),
            'conflict_count' => array_sum(array_map('count', $conflicts)),
            'malformed_json_count' => $malformedJsonCount,
            'error_count' => count($errors),
            'skipped_count' => count($skippedTopics),
            'last_error' => (!empty($errorDetails) ? (string)end($errorDetails) : ''),
            'processing_duration_secs' => $processingDuration,
            'started_at' => date('c'),
        ]);

        // Persist per-run outcomes for cross-run comparison.
        $summaryByClass = [];
        foreach ($topicOutcomes as $topicOutcome) {
            $k = (string)($topicOutcome['error_class'] ?? 'none');
            $summaryByClass[$k] = (int)($summaryByClass[$k] ?? 0) + 1;
        }
        $runHistoryPayload = [
            'run_id' => $runId,
            'assn_id' => $assn_ID,
            'started_at' => date('c', (int)$processingStartTime),
            'finished_at' => date('c'),
            'jurisdiction_key' => $jurisdictionKey,
            'total_topics' => $totalTopicsToProcess,
            'topics_needing_extraction' => $needing_count,
            'cached_topics' => $cached_count,
            'aborted' => $aborted,
            'abort_reason' => $abortReason,
            'processing_duration_secs' => $processingDuration,
            'counts' => [
                'changed' => count($extracted),
                'extracted' => count($extracted),
                'unchanged' => count($unchanged),
                'errors' => count($errors),
                'malformed_json' => (int)($summaryByClass['invalid_json'] ?? 0),
                'skipped' => count($skippedTopics),
                'conflicts' => array_sum(array_map('count', $conflicts)),
            ],
            'error_class_counts' => $summaryByClass,
            'topics' => $topicOutcomes,
        ];
        @file_put_contents(
            $historyDir . '/run_' . $runId . '.json',
            json_encode($runHistoryPayload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        );

        // Enforce run-history retention limit by deleting oldest files first.
        $runHistoryLimit = isset($govdoc_run_history_limit) ? (int)$govdoc_run_history_limit : 100;
        if ($runHistoryLimit < 1) {
            $runHistoryLimit = 1;
        }
        $historyFiles = glob($historyDir . '/run_*.json') ?: [];
        if (count($historyFiles) > $runHistoryLimit) {
            usort($historyFiles, static function (string $a, string $b): int {
                $ta = @filemtime($a) ?: 0;
                $tb = @filemtime($b) ?: 0;
                if ($ta === $tb) {
                    return strcmp($a, $b);
                }
                return $ta <=> $tb;
            });

            $deleteCount = count($historyFiles) - $runHistoryLimit;
            for ($i = 0; $i < $deleteCount; $i++) {
                @unlink($historyFiles[$i]);
            }
        }

        // Co-locate extraction processing diagnostics with other generation reports.
        $extractionReportPath = '';
        if ($generatedDocFolder !== '') {
            $reportsDir = $assnRoot . '/documents/' . $generatedDocFolder . '/reports/';
            if (is_dir($reportsDir) || @mkdir($reportsDir, 0777, true)) {
                $safeRun = preg_replace('/[^A-Za-z0-9\-_.]/', '_', $generationRunId !== '' ? $generationRunId : date('Ymd-His'));
                $extractionReportPath = $reportsDir . 'Report_Extraction-' . $safeRun . '.md';

                $line = function (string $label, $value): string {
                    return '- ' . $label . ': ' . (string)$value . "\n";
                };

                $md = "# Extraction Processing Report\n\n";
                $md .= $line('Generated at', date('c'));
                $md .= $line('Association ID', $assn_ID);
                $md .= $line('Run ID', $runId);
                $md .= $line('Generation run ID', $generationRunId !== '' ? $generationRunId : '(not provided)');
                $md .= $line('Jurisdiction', $jurisdictionKey);
                $md .= $line('Duration (seconds)', $processingDuration);
                $md .= $line('Run-history limit', $runHistoryLimit . ' file(s)');
                $md .= "\n## Outcome\n\n";
                $md .= $line('Changed topics', count($extracted));
                $md .= $line('Unchanged topics', count($unchanged));
                $md .= $line('Cached topics', count($cached));
                $md .= $line('Failed topics', count($errors));
                $md .= $line('Malformed JSON responses', $malformedJsonCount);
                $md .= $line('Skipped topics', count($skippedTopics));
                $md .= $line('Aborted early', $aborted ? 'yes' : 'no');
                if ($abortReason !== '') {
                    $md .= $line('Abort reason', $abortReason);
                }

                if (!empty($errors)) {
                    $md .= "\n## Failed Topics\n\n";
                    foreach ($errors as $i => $topic) {
                        $detail = (string)($errorDetails[$i] ?? 'No detail provided');
                        $md .= ($i + 1) . '. ' . (string)$topic . "\n";
                        $md .= '   - ' . $detail . "\n";
                    }
                }

                @file_put_contents($extractionReportPath, $md);
            }
        }

        echo json_encode([
            'success'                    => true,
            'run_id'                     => $runId,
            'invalidated'                => $invalidated,
            'changed_count'              => count($extracted),
            'changed'                    => $extracted,
            'extracted'                  => $extracted,
            'unchanged'                  => $unchanged,
            'cached'                     => $cached,
            'errors'                     => $errors,
            'malformed_json_count'       => $malformedJsonCount,
            'error_details'              => $errorDetails,
            'skipped'                    => $skippedTopics,
            'aborted'                    => $aborted,
            'abort_reason'               => $abortReason,
            'conflicts_found'            => count($conflicts),
            'total_conflicts'            => array_sum(array_map('count', $conflicts)),
            'total_topics'               => $totalTopicsToProcess,
            'topics_needing_extraction'  => $needing_count,
            'topics_skipped'             => count($skippedTopics),
            'processing_duration_secs'   => $processingDuration,
            'extraction_report_path'     => $extractionReportPath,
        ]);
        exit;
    } elseif (in_array($action, ['getAttorneyGoverningReport', 'runGoverningDocumentHealthCheck', 'reviewGoverningDocumentsGroup'], true)) {
        header('Content-Type: application/json');
        if (empty($_SESSION['login'])) {
            http_response_code(403);
            echo json_encode(['error' => 'Sign in to view this report.']);
            exit;
        }
        if (!preg_match('/^[A-Za-z0-9_-]{1,128}$/D', (string)$assn_ID)
            || (!hoaIsAuthorMode() && hoaAssociationID() !== (string)$assn_ID)) {
            http_response_code(400);
            echo json_encode(['error' => 'Select the association profile for this report.']);
            exit;
        }
        $profilePath = hoaIsAuthorMode()
            ? rtrim($path_authorfiles, '/') . '/' . $_SESSION['author_id'] . '/test_profiles/Profile_' . $assn_ID . '.json'
            : rtrim($path_userfiles, '/') . '/' . $assn_ID . '/Profile_' . $assn_ID . '.json';
        if (is_link($profilePath) || !is_file($profilePath)) {
            http_response_code(404);
            echo json_encode(['error' => 'Save the selected profile before requesting a report.']);
            exit;
        }
        $profileJson = file_get_contents($profilePath);
        $profile = $profileJson === false ? null : json_decode($profileJson, true);
        if (!is_array($profile)) {
            http_response_code(500);
            echo json_encode(['error' => 'The saved profile could not be read.']);
            exit;
        }
        $country = $profile['country']['value'] ?? $profile['country'] ?? '';
        $state = $profile['state_abbr']['value'] ?? $profile['state_abbr'] ?? '';
        $country = is_string($country) ? strtolower(trim($country)) : '';
        $state = is_string($state) ? strtolower(trim($state)) : '';
        if (in_array($country, ['', 'usa', 'united states', 'united states of america'], true)) {
            $country = 'us';
        }
        $jurisdiction = \HOAKit\Jurisdictions::keyFromProfile($country, $state);
        $jurisdictionLabel = \HOAKit\Jurisdictions::subdivisionLabel($country, $state);
        $attorneyReport = $action === 'getAttorneyGoverningReport';
        if ($country !== 'us' || $jurisdictionLabel === '') {
            http_response_code(422);
            echo json_encode(['error' => 'Select a valid United States state in the saved profile.']);
            exit;
        }
        $advisoryPath = APP_ROOT . "/docs_factory/gendocs/legal_packages/jurisdictions/{$jurisdiction}/advisory_statutes.json";
        $advisoryLaw = is_file($advisoryPath) ? \HOAKit\GoverningDocumentAdvisoryService::loadStatutes($advisoryPath) : [];
        if (($advisoryLaw['status'] ?? '') !== 'released') {
            $advisoryLaw = [];
        }
        $associationType = $profile['assn_type']['value'] ?? $profile['assn_type'] ?? '';
        $associationType = is_string($associationType) ? trim($associationType) : '';
        if ($action === 'reviewGoverningDocumentsGroup') {
            // One statute group for each request: the browser shows progress between them, and a dropped connection
            // costs at most one group. The session lock is released so the rest of the app stays usable meanwhile.
            session_write_close();
            @set_time_limit(0);
            ignore_user_abort(true);
            $groupKey = (string)($_POST['statute_group'] ?? '');
            $group = $advisoryLaw['groups'][$groupKey] ?? null;
            if (!is_array($group)) {
                http_response_code(422);
                echo json_encode(['success' => false, 'error' => 'This check is not available for the selected profile.']);
                exit;
            }
            $associationRoot = rtrim(getAssociationStorageRootFromDocumentsBase($rel_pages_base_dir), '/');
            if (is_link($associationRoot . '/governing_docs')) {
                http_response_code(403);
                echo json_encode(['success' => false, 'error' => 'The governing-document folder cannot be a symbolic link.']);
                exit;
            }
            try {
                $loaded = (new \HOAKit\GoverningDocumentHealthService((string)$assn_ID, $associationRoot . '/governing_docs', [['name' => 'none', 'patterns' => []]]))->currentDocuments();
                if ($loaded['unavailable'] || !$loaded['documents']) {
                    http_response_code(422);
                    echo json_encode(['success' => false, 'error' => 'Upload and process every governing document before running this check.']);
                    exit;
                }
                $advisory = new \HOAKit\GoverningDocumentAdvisoryService(makeConfiguredAiClient($ai_advisory_model, $governing_advisory_policy['timeout_secs']));
                $review = $advisory->reviewOnce($associationRoot, $groupKey, $group, $loaded['documents'], $associationType, false, $governing_advisory_policy['daily_requests']);
            } catch (\Throwable $error) {
                error_log('Governing-document advisory failed: ' . $error->getMessage());
                http_response_code(500);
                echo json_encode(['success' => false, 'error' => 'The check could not be completed.']);
                exit;
            }
            if (!$review['success']) {
                error_log("Governing-document advisory {$groupKey}: {$review['error']}");
                http_response_code(empty($review['limit_reached']) ? 502 : 429);
            }
            echo json_encode([
                'success' => $review['success'],
                'group' => $groupKey,
                'from_saved' => $review['from_saved'],
                'error' => $review['success'] ? '' : (empty($review['limit_reached']) ? 'The AI service did not return a usable result.' : $review['error']),
            ]);
            exit;
        }
        if (!$attorneyReport && $jurisdiction !== 'us/ca') {
            http_response_code(422);
            echo json_encode(['error' => 'The automatic pattern screening is currently available only for California profiles.']);
            exit;
        }
        $categories = [['name' => 'No pattern screening', 'patterns' => []]];
        if ($jurisdiction === 'us/ca') {
            $categories = \HOAKit\GoverningDocumentHealthService::loadCategoriesFromFile(__DIR__ . '/../src/defect_categories.json');
            if (!$categories) {
                http_response_code(500);
                echo json_encode(['error' => 'The governing-document screening rules are unavailable.']);
                exit;
            }
        }
        $govDocsDir = getAssociationStorageRootFromDocumentsBase($rel_pages_base_dir) . 'governing_docs';
        if (is_link($govDocsDir)) {
            http_response_code(403);
            echo json_encode(['error' => 'The governing-document folder cannot be a symbolic link.']);
            exit;
        }
        try {
            $service = new \HOAKit\GoverningDocumentHealthService((string)$assn_ID, $govDocsDir, $categories);
            $result = $attorneyReport && !file_exists($govDocsDir)
                ? ['success' => true, 'defects' => [], 'files_analyzed' => 0,
                    'analyzed_documents' => [], 'unavailable_documents' => [], 'generated_at' => date('c')]
                : $service->runHealthCheck(!$attorneyReport, true);
            if ($attorneyReport && !empty($result['success'])) {
                $authorLegalBase = !empty($_SESSION['author_id'])
                    ? getAuthorfilesLegalPackagesPath($_SESSION['author_id']) : '';
                $adaptiveReport = new \HOAKit\AttorneyAdaptiveTopicReportService(
                    dirname($govDocsDir),
                    $authorLegalBase,
                    APP_ROOT . '/docs_factory/gendocs/legal_packages'
                );
                $comparison = $adaptiveReport->report(
                    (string)$assn_ID,
                    $jurisdiction,
                    $result['analyzed_documents'],
                    $result['unavailable_documents']
                );
                $result['defects'] = array_merge($result['defects'], $comparison['defects']);
                $result['topics_available'] = $comparison['topics_available'];
                $result['topics_compared'] = $comparison['topics_compared'];
                $result['topics_missing'] = $comparison['topics_missing'];
                $result['pattern_screening'] = $jurisdiction === 'us/ca';
                if ($advisoryLaw) {
                    $result['advisory'] = buildAttorneyAdvisory($advisoryLaw, $service, dirname($govDocsDir), $associationType);
                }
            }
        } catch (\Throwable $error) {
            error_log('Governing-document screening failed: ' . $error->getMessage());
            http_response_code(500);
            echo json_encode(['error' => 'The governing-document screening could not be completed.']);
            exit;
        }
        if (empty($result['success'])) {
            http_response_code(422);
            echo json_encode(['success' => false, 'error' => $result['error'] ?? 'Governing documents are unavailable for this profile.']);
            exit;
        }
        if (!$attorneyReport && !$result['files_analyzed']) {
            http_response_code(422);
            echo json_encode(['success' => false, 'error' => 'No governing documents could be screened.']);
            exit;
        }
        if ($attorneyReport) {
            echo json_encode(['success' => true, 'jurisdiction' => $jurisdictionLabel] + $result);
        } else {
            echo json_encode([
                'success' => true,
                'files_analyzed' => (int)$result['files_analyzed'],
                'total_defects' => count($result['defects']),
                'high_severity_count' => (int)($result['high_severity_count'] ?? 0),
                'report_path' => $result['report_path'] ?? '',
                'error' => '',
            ]);
        }
        exit;
    } elseif ($action === 'getGoverningDocumentHealthSummary') {
        // Return the stored health check results for a given association.
        header('Content-Type: application/json');

        $govDocsDir = getAssociationStorageRootFromDocumentsBase($rel_pages_base_dir) . 'governing_docs';
        $healthFile  = $govDocsDir . '/governing_doc_health.json';

        if (!is_file($healthFile)) {
            echo json_encode(['success' => true, 'available' => false, 'defects' => []]);
            exit;
        }

        $decoded = json_decode((string)@file_get_contents($healthFile), true);
        if (!is_array($decoded)) {
            echo json_encode(['success' => false, 'error' => 'Could not parse health report.']);
            exit;
        }

        echo json_encode([
            'success'            => true,
            'available'          => true,
            'generated_at'       => $decoded['generated_at'] ?? '',
            'files_analyzed'     => (int)($decoded['files_analyzed'] ?? 0),
            'total_defects'      => (int)($decoded['total_defects_found'] ?? 0),
            'high_severity_count' => count(array_filter($decoded['defects'] ?? [], fn($d) => ($d['severity'] ?? '') === 'high')),
            'defects'            => $decoded['defects'] ?? [],
        ]);
        exit;
    } elseif ($action === 'getGoverningDocsStatus') {
        header('Content-Type: application/json');

        $govDirRelative = validatePath($pathFile ?? 'governing_docs/');
        if ($govDirRelative === '') {
            $govDirRelative = 'governing_docs/';
        }

        $purgeResult = runGoverningDocsRetentionPurge($rel_pages_base_dir, $govDirRelative);
        $status = getGoverningDocsRetentionStatus($rel_pages_base_dir, $govDirRelative, $purgeResult);

        echo json_encode(array_merge(['success' => true], $status));
        exit;
    } elseif ($action === 'createGenerationReportStub') {
        header('Content-Type: application/json');

        $generatedDocFolder = trim((string)($_POST['generated_doc_folder'] ?? ''), '/');
        $generationRunId = trim((string)($_POST['generation_run_id'] ?? ''));
        $mode = trim((string)($_POST['mode'] ?? 'normal_create_document'));

        if ($assn_ID === '' || $generatedDocFolder === '') {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Association ID and generated_doc_folder are required.']);
            exit;
        }

        if ($generationRunId === '') {
            $generationRunId = date('Ymd-His');
        }
        $safeRun = preg_replace('/[^A-Za-z0-9\-_.]/', '_', $generationRunId);

        $reportsDir = rtrim((string)$path_userfiles, '/') . '/' . $assn_ID . '/documents/' . $generatedDocFolder . '/reports/';
        if (!is_dir($reportsDir) && !@mkdir($reportsDir, 0777, true)) {
            http_response_code(500);
            echo json_encode(['success' => false, 'error' => 'Unable to create reports directory.']);
            exit;
        }

        $reportFile = $reportsDir . 'Report_Issues in document generation-' . $safeRun . '.md';
        $stubMarker = '<!-- generation-trace-stub:' . $safeRun . ' -->';

        if (is_file($reportFile)) {
            $existing = (string)@file_get_contents($reportFile);
            if ($existing !== '' && str_contains($existing, $stubMarker)) {
                echo json_encode([
                    'success' => true,
                    'report_path' => $reportFile,
                    'created' => false,
                    'already_exists' => true,
                ]);
                exit;
            }
        }

        $header = "# Issues in document generation\n\n" .
            '- Generated at: ' . date('c') . "\n" .
            '- Association ID: ' . $assn_ID . "\n" .
            '- Generated folder: ' . $generatedDocFolder . "\n" .
            '- Mode: ' . $mode . "\n\n";

        $bootstrap = "## Development bootstrap\n\n" .
            $stubMarker . "\n" .
            "- Report file created at generation start for diagnostics visibility.\n\n";

        if (!is_file($reportFile)) {
            @file_put_contents($reportFile, $header . $bootstrap);
        } else {
            @file_put_contents($reportFile, $bootstrap, FILE_APPEND);
        }

        echo json_encode([
            'success' => true,
            'report_path' => $reportFile,
            'created' => true,
        ]);
        exit;
    } elseif ($action === 'appendGenerationReportTrace') {
        header('Content-Type: application/json');

        $generatedDocFolder = trim((string)($_POST['generated_doc_folder'] ?? ''), '/');
        $generationRunId = trim((string)($_POST['generation_run_id'] ?? ''));
        $mode = trim((string)($_POST['mode'] ?? 'normal_create_document'));
        $traceStage = trim((string)($_POST['trace_stage'] ?? 'unspecified'));
        $tracePayloadRaw = (string)($_POST['trace_payload'] ?? '{}');

        $isDetailedTraceEnabled = !empty($generation_report_detailed_trace_enabled);
        $alwaysKeepStages = ['genDoc2_startup', 'genDoc2_post_expression_pass', 'attorney_summary'];
        if (!$isDetailedTraceEnabled && !in_array($traceStage, $alwaysKeepStages, true)) {
            echo json_encode([
                'success' => true,
                'appended' => false,
                'suppressed' => true,
                'reason' => 'detailed_trace_disabled'
            ]);
            exit;
        }

        if ($assn_ID === '' || $generatedDocFolder === '') {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Association ID and generated_doc_folder are required.']);
            exit;
        }

        if ($generationRunId === '') {
            $generationRunId = date('Ymd-His');
        }
        $safeRun = preg_replace('/[^A-Za-z0-9\-_.]/', '_', $generationRunId);

        $reportsDir = rtrim((string)$path_userfiles, '/') . '/' . $assn_ID . '/documents/' . $generatedDocFolder . '/reports/';
        if (!is_dir($reportsDir) && !@mkdir($reportsDir, 0777, true)) {
            http_response_code(500);
            echo json_encode(['success' => false, 'error' => 'Unable to create reports directory.']);
            exit;
        }

        $reportFile = $reportsDir . 'Report_Issues in document generation-' . $safeRun . '.md';
        $tracePayload = json_decode($tracePayloadRaw, true);
        if (!is_array($tracePayload)) {
            $tracePayload = ['raw' => $tracePayloadRaw];
        }

        if (!is_file($reportFile)) {
            $header = "# Issues in document generation\n\n" .
                '- Generated at: ' . date('c') . "\n" .
                '- Association ID: ' . $assn_ID . "\n" .
                '- Generated folder: ' . $generatedDocFolder . "\n" .
                '- Mode: ' . $mode . "\n\n";
            @file_put_contents($reportFile, $header);
        }

        $tracePayload['trace_stage'] = $traceStage;
        $tracePayload['trace_recorded_at'] = date('c');
        $tracePayload['generation_run_id'] = $generationRunId;

        $traceMarker = '<!-- generation-trace:' . hash('sha256', $traceStage . '|' . json_encode($tracePayload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) . ' -->';

        $existing = (string)@file_get_contents($reportFile);
        if ($existing !== '' && str_contains($existing, $traceMarker)) {
            echo json_encode([
                'success' => true,
                'report_path' => $reportFile,
                'appended' => false,
                'duplicate' => true,
            ]);
            exit;
        }

        // Attorney summary stage gets its own rendered markdown section
        if ($traceStage === 'attorney_summary') {
            $outcomes = is_array($tracePayload['insert_outcomes'] ?? null) ? $tracePayload['insert_outcomes'] : [];
            if (empty($outcomes)) {
                echo json_encode(['success' => true, 'appended' => false, 'reason' => 'no_outcomes']);
                exit;
            }

            $withAdditions   = array_values(array_filter($outcomes, fn($o) => ($o['additions_count'] ?? 0) > 0));
            $withConflicts   = array_values(array_filter($outcomes, fn($o) => ($o['conflicts_count'] ?? 0) > 0));
            $noContent       = array_values(array_filter($outcomes, fn($o) => ($o['additions_count'] ?? 0) === 0 && ($o['conflicts_count'] ?? 0) === 0 && empty($o['skip_reason'])));
            $skipped         = array_values(array_filter($outcomes, fn($o) => !empty($o['skip_reason'])));

            $section  = "---\n\n";
            $section .= "## Governing Document Review Summary\n\n";
            $section .= "*This summary shows how your uploaded governing documents affected the generated content.*\n\n";

            if (!empty($withAdditions)) {
                $section .= "### Relevant Governing Document Language Added\n\n";
                $section .= "The following topics were enriched with content from your CC&Rs or Bylaws:\n\n";
                foreach ($withAdditions as $o) {
                    $section .= '- **' . ($o['topic_key'] ?? '(unknown)') . '**';
                    if (!empty($o['jurisdiction_key'])) $section .= ' (' . $o['jurisdiction_key'] . ')';
                    $section .= ' — ' . (int)($o['additions_count'] ?? 0) . ' addition(s) from governing documents.';
                    $section .= "\n";
                }
                $section .= "\n";
            }

            if (!empty($withConflicts)) {
                $section .= "### Governing Document Provisions Omitted (Conflicts with Statute)\n\n";
                $section .= "The following topics contained governing-document language that conflicts with current statute and was omitted from the generated document. **These require attorney review.**\n\n";
                foreach ($withConflicts as $o) {
                    $section .= '- **' . ($o['topic_key'] ?? '(unknown)') . '**';
                    if (!empty($o['jurisdiction_key'])) $section .= ' (' . $o['jurisdiction_key'] . ')';
                    $section .= ' — ' . (int)($o['conflicts_count'] ?? 0) . ' provision(s) omitted. See topic section above for details.';
                    $section .= "\n";
                }
                $section .= "\n";
            }

            if (!empty($noContent)) {
                $section .= "### Topics Where Governing Documents Had No Relevant Content\n\n";
                foreach ($noContent as $o) {
                    $section .= '- ' . ($o['topic_key'] ?? '(unknown)') . "\n";
                }
                $section .= "\n";
            }

            if (!empty($skipped)) {
                $section .= "### Topics Not Evaluated Against Governing Documents\n\n";
                foreach ($skipped as $o) {
                    $section .= '- ' . ($o['topic_key'] ?? '(unknown)');
                    if (!empty($o['skip_reason'])) $section .= ' — ' . $o['skip_reason'];
                    $section .= "\n";
                }
                $section .= "\n";
            }

            $section .= $traceMarker . "\n";
            @file_put_contents($reportFile, $section, FILE_APPEND);
            echo json_encode(['success' => true, 'report_path' => $reportFile, 'appended' => true]);
            exit;
        }

        $entry = "## Generation trace event\n\n";
        $entry .= $traceMarker . "\n";
        $entry .= "```json\n" . json_encode($tracePayload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n```\n\n";
        @file_put_contents($reportFile, $entry, FILE_APPEND);

        echo json_encode([
            'success' => true,
            'report_path' => $reportFile,
            'appended' => true,
        ]);
        exit;
    } elseif ($action === 'moveFile') {
        $sourcePathRelative =  $pathFile;
        $targetPathRelative = $targetPathFile; // This is the full target path including filename
        header('Content-Type: application/json');
        // Validate and sanitize paths
        $sourcePathRelative = validatePath($sourcePathRelative);
        $targetPathRelative = validatePath($targetPathRelative);

        if (empty($sourcePathRelative) || empty($targetPathRelative)) {
            http_response_code(400);
            echo json_encode(['error' => 'Source or target path missing.']);
            exit;
        }

        // Check if this is a directory move (source path ends with /)
        $isDirectory = substr($sourcePathRelative, -1) === '/';

        $fullSourcePath = $rel_pages_base_dir . $sourcePathRelative;
        $fullTargetPath = $rel_pages_base_dir . $targetPathRelative;

        if ($isDirectory) {
            // For directories, remove trailing slash from source
            $fullSourcePath = rtrim($fullSourcePath, '/');
            // Target path should also not have trailing slash for the move operation
            $fullTargetPath = rtrim($fullTargetPath, '/');
        }

        $fullTargetDir = dirname($fullTargetPath);

        // Security checks
        if (
            strpos(realpath($fullSourcePath), realpath($rel_pages_base_dir)) !== 0 ||
            strpos(realpath($fullTargetDir), realpath($rel_pages_base_dir)) !== 0
        ) {
            http_response_code(403);
            echo json_encode(['error' => 'Access Denied: Operation outside allowed directory.']);
            exit;
        }

        // Check source exists and is the expected type
        if (!file_exists($fullSourcePath)) {
            http_response_code(404);
            echo json_encode(['error' => 'Source ' . ($isDirectory ? 'directory' : 'file') . ' not found.']);
            exit;
        }

        // Verify it's the expected type (file or directory)
        if ($isDirectory && !is_dir($fullSourcePath)) {
            http_response_code(400);
            echo json_encode(['error' => 'Expected directory but found file.']);
            exit;
        }
        if (!$isDirectory && !is_file($fullSourcePath)) {
            http_response_code(400);
            echo json_encode(['error' => 'Expected file but found directory.']);
            exit;
        }

        if (!is_dir($fullTargetDir)) {
            http_response_code(404);
            echo json_encode(['error' => 'Target directory does not exist.']);
            exit;
        }

        if (file_exists($fullTargetPath)) {
            http_response_code(409); // Conflict
            echo json_encode(['error' => 'A ' . ($isDirectory ? 'directory' : 'file') . ' with the same name already exists in the target directory.']);
            exit;
        }

        if (rename($fullSourcePath, $fullTargetPath)) {
            echo json_encode(['success' => true]);
        } else {
            error_log("Failed to move " . ($isDirectory ? 'directory' : 'file') . " from {$fullSourcePath} to {$fullTargetPath}");
            http_response_code(500);
            echo json_encode(['error' => 'Failed to move ' . ($isDirectory ? 'directory' : 'file') . '. Check server logs and permissions.']);
        }
        exit;
    } elseif ($action === 'copyFile') {
        $sourcePathRelative = $_POST['sourceFile'] ?? $pathFile;
        $targetPathRelative = $_POST['targetFile'] ?? $_POST['targetPathFile'];

        // Remove any leading area segment from the paths (same fix as download action)
        $sourcePathRelative = str_replace($area_segment, "", $sourcePathRelative);
        $targetPathRelative = str_replace($area_segment, "", $targetPathRelative);

        header('Content-Type: application/json');

        // Validate and sanitize paths
        $sourcePathRelative = validatePath($sourcePathRelative);
        $targetPathRelative = validatePath($targetPathRelative);

        if (empty($sourcePathRelative) || empty($targetPathRelative)) {
            http_response_code(400);
            echo json_encode(['error' => 'Source or target path missing.']);
            exit;
        }

        $fullSourcePath = $rel_pages_base_dir . $sourcePathRelative;
        $fullTargetPath = $rel_pages_base_dir . $targetPathRelative;
        $fullTargetDir = dirname($fullTargetPath);

        // Security checks - use realpath for directories that exist, but validate paths properly
        $realBaseDir = realpath($rel_pages_base_dir);
        $realSourcePath = realpath($fullSourcePath);
        $realTargetDir = realpath($fullTargetDir);

        // Check source file security
        if (!$realSourcePath || strpos($realSourcePath, $realBaseDir) !== 0) {
            http_response_code(403);
            echo json_encode(['error' => 'Access Denied: Source file outside allowed directory.']);
            exit;
        }

        // Check target directory security
        if (!$realTargetDir || strpos($realTargetDir, $realBaseDir) !== 0) {
            http_response_code(403);
            echo json_encode(['error' => 'Access Denied: Target directory outside allowed directory.']);
            exit;
        }

        if (!file_exists($fullSourcePath) || !is_file($fullSourcePath)) {
            http_response_code(404);
            echo json_encode(['error' => 'Source file not found.']);
            exit;
        }

        if (!is_dir($fullTargetDir)) {
            http_response_code(404);
            echo json_encode(['error' => 'Target directory does not exist.']);
            exit;
        }

        if (file_exists($fullTargetPath)) {
            http_response_code(409); // Conflict
            echo json_encode(['error' => 'A file with the same name already exists in the target directory.']);
            exit;
        }

        // Copy the file
        if (copy($fullSourcePath, $fullTargetPath)) {
            echo json_encode(['success' => true]);
        } else {
            error_log("Failed to copy file from {$fullSourcePath} to {$fullTargetPath}");
            http_response_code(500);
            echo json_encode(['error' => 'Failed to copy file. Check server logs and permissions.']);
        }
        exit;
    } elseif ($action === 'copyGlobalResource') {
        // Special action to copy files from gendocs directory to user directories
        $resourceType = $_POST['resourceType'] ?? '';
        $targetPathRelative = $_POST['targetFile'] ?? '';

        header('Content-Type: application/json');

        // Validate resource type
        $allowedResources = ['mdstyles.css', 'pdf.tex'];
        if (!in_array($resourceType, $allowedResources, true)) {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid resource type. Supported: mdstyles.css, pdf.tex']);
            exit;
        }

        // Remove any leading area segment from target path
        $targetPathRelative = str_replace($area_segment, "", $targetPathRelative);
        $targetPathRelative = validatePath($targetPathRelative);

        if (empty($targetPathRelative)) {
            http_response_code(400);
            echo json_encode(['error' => 'Target path missing.']);
            exit;
        }

        // Use config path for source file
        global $path_css_folder_abs;
        if ($resourceType === 'mdstyles.css') {
            $fullSourcePath = $path_css_folder_abs . 'mdstyles.css';
        } elseif ($resourceType === 'pdf.tex') {
            $fullSourcePath = $path_css_folder_abs . 'pdf.tex';
        }

        $fullTargetPath = $rel_pages_base_dir . $targetPathRelative;
        $fullTargetDir = dirname($fullTargetPath);

        // Security checks for target directory
        $realBaseDir = realpath($rel_pages_base_dir);
        $realTargetDir = realpath($fullTargetDir);

        if (!$realTargetDir || strpos($realTargetDir, $realBaseDir) !== 0) {
            http_response_code(403);
            echo json_encode(['error' => 'Access denied. Target directory is outside allowed path.']);
            exit;
        }

        // Check if source file exists
        if (!file_exists($fullSourcePath)) {
            http_response_code(404);
            echo json_encode(['error' => 'Global resource file not found: ' . $resourceType]);
            exit;
        }

        // Ensure target directory exists
        if (!is_dir($fullTargetDir)) {
            if (!mkdir($fullTargetDir, 0755, true)) {
                http_response_code(500);
                echo json_encode(['error' => 'Failed to create target directory.']);
                exit;
            }
        }

        // Copy the global resource file
        if (copy($fullSourcePath, $fullTargetPath)) {
            echo json_encode([
                'success' => true,
                'message' => "Successfully copied {$resourceType} to target location."
            ]);
        } else {
            error_log("Failed to copy global resource from {$fullSourcePath} to {$fullTargetPath}");
            http_response_code(500);
            echo json_encode(['error' => 'Failed to copy global resource. Check server logs and permissions.']);
        }
        exit;
    } elseif ($action === 'createFolder') {
        $folderName = $_POST['folderName'] ?? "";
        $parentDirectory = $_POST['parentDirectory'] ?? ""; // Use parentDirectory if provided, otherwise empty string for root

        header('Content-Type: application/json');

        if (empty($folderName)) {
            http_response_code(400);
            echo json_encode(['error' => 'Folder name is required.']);
            exit;
        }

        // Ensure parentDirectory is properly formatted
        if (!empty($parentDirectory)) {
            $parentDirectory = str_replace($area_segment, "", $parentDirectory); // Remove any leading area segment from the path
            $parentDirectory = validatePath($parentDirectory); // Validate the path
            // Ensure it ends with a slash if it's not empty
            if (!empty($parentDirectory) && substr($parentDirectory, -1) !== '/') {
                $parentDirectory .= '/';
            }
        }

        $result = createFolder($assn_ID, $rel_pages_base_dir . $parentDirectory, $folderName);
        if ($result['success']) {
            echo json_encode(['success' => true]);
        } else {
            http_response_code(500);
            echo json_encode(['error' => $result['error']]);
        }
        exit;
    } elseif ($action === 'getProfileList') {
        // Get list of available profiles for template testing
        $assn_ID = $_POST['assn_ID'] ?? null;

        // Check if we're in Author Mode (from session)
        $isAuthorMode = hoaIsAuthorMode();

        // Debug logging
        error_log("🔍 getProfileList: assn_ID = " . ($assn_ID ?? 'NULL'));
        error_log("🔍 getProfileList: isAuthorMode = " . ($isAuthorMode ? 'TRUE' : 'FALSE'));
        error_log("🔍 getProfileList: author_id from session = " . ($_SESSION['author_id'] ?? 'NOT SET'));

        header('Content-Type: application/json');

        if (!$assn_ID) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Association ID required']);
            exit;
        }

        try {
            $profiles = [];

            if ($isAuthorMode) {
                // In Author Mode: use author's test_profiles folder
                // First we need to get the author_ID from session or compute it
                $author_ID = getCurrentAuthorID();

                error_log("🔍 getProfileList: getCurrentAuthorID() returned = " . ($author_ID ?? 'NULL'));

                if ($author_ID) {
                    $profilesDir = $path_authorfiles . $author_ID . "/test_profiles/";
                    error_log("🔍 getProfileList: Using author profiles dir = " . $profilesDir);
                } else {
                    // Fallback to old Dev-profiles if no author_ID
                    $userDocumentsDir = getFileOperationBasePath($assn_ID);
                    $profilesDir = $userDocumentsDir . "Dev-profiles/";
                    error_log("🔍 getProfileList: Fallback to Dev-profiles = " . $profilesDir);
                }
            } else {
                // Normal Mode: use the regular user's Dev-profiles directory
                $userDocumentsDir = getFileOperationBasePath($assn_ID);
                $profilesDir = $userDocumentsDir . "Dev-profiles/";
                error_log("🔍 getProfileList: Normal mode Dev-profiles = " . $profilesDir);
            }

            // Check if profiles directory exists
            if (is_dir($profilesDir)) {
                error_log("🔍 getProfileList: Directory exists, scanning...");
                $files = scandir($profilesDir);
                error_log("🔍 getProfileList: Found " . count($files) . " total files/dirs");
                foreach ($files as $file) {
                    if ($file !== '.' && $file !== '..' && is_file($profilesDir . $file)) {
                        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
                        if ($ext === 'json' || $ext === 'txt') {
                            $profiles[] = [
                                'filename' => $file,
                                'displayName' => pathinfo($file, PATHINFO_FILENAME),
                                'lastModified' => filemtime($profilesDir . $file)
                            ];
                        }
                    }
                }
                error_log("🔍 getProfileList: Found " . count($profiles) . " valid profile files");
            } else {
                error_log("❌ getProfileList: Directory does NOT exist: " . $profilesDir);
            }

            // Sort by display name
            usort($profiles, function ($a, $b) {
                return strcmp($a['displayName'], $b['displayName']);
            });

            echo json_encode(['success' => true, 'profiles' => $profiles]);
        } catch (Exception $e) {
            error_log("Error getting profile list: " . $e->getMessage());
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Failed to load profiles']);
        }
        exit;
    } elseif ($action === 'loadProfile') {
        // Load specific profile data for template testing
        $assn_ID = $_POST['assn_ID'] ?? null;
        $filename = $_POST['filename'] ?? null;

        // Check if we're in Author Mode (from session)
        $isAuthorMode = hoaIsAuthorMode();

        header('Content-Type: application/json');

        if (!$assn_ID || !$filename) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Association ID and filename required']);
            exit;
        }

        try {
            // Validate filename to prevent directory traversal
            $filename = basename($filename);
            if (empty($filename) || strpos($filename, '..') !== false) {
                throw new Exception('Invalid filename');
            }

            // Determine profile directory based on mode
            if ($isAuthorMode) {
                // In Author Mode: use author's test_profiles folder
                $author_ID = getCurrentAuthorID();

                if ($author_ID) {
                    $profilesDir = $path_authorfiles . $author_ID . "/test_profiles/";
                } else {
                    // Fallback to old Dev-profiles if no author_ID
                    $userDocumentsDir = getFileOperationBasePath($assn_ID);
                    $profilesDir = $userDocumentsDir . "Dev-profiles/";
                }
            } else {
                // Normal Mode: use the regular user's Dev-profiles directory
                $userDocumentsDir = getFileOperationBasePath($assn_ID);
                $profilesDir = $userDocumentsDir . "Dev-profiles/";
            }

            $profilePath = $profilesDir . $filename;

            if (!file_exists($profilePath)) {
                throw new Exception('Profile file not found');
            }

            $profileContent = file_get_contents($profilePath);
            if ($profileContent === false) {
                throw new Exception('Failed to read profile file');
            }

            // Try to parse as JSON first
            $profileData = json_decode($profileContent, true);

            // If JSON parsing fails, try to parse as simple key=value format
            if ($profileData === null) {
                $profileData = [];
                $lines = explode("\n", $profileContent);
                foreach ($lines as $line) {
                    $line = trim($line);
                    if (!empty($line) && strpos($line, '=') !== false) {
                        list($key, $value) = explode('=', $line, 2);
                        $profileData[trim($key)] = trim($value);
                    }
                }
            }

            if (empty($profileData)) {
                throw new Exception('No valid profile data found');
            }

            echo json_encode(['success' => true, 'profileData' => $profileData, 'savedAt' => filemtime($profilePath)]);
        } catch (Exception $e) {
            error_log("Error loading profile: " . $e->getMessage());
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    } elseif ($action === 'saveProfile') {
        // Save profile data to appropriate directory based on mode
        $assn_ID = $_POST['assn_ID'] ?? null;
        $filename = $_POST['filename'] ?? null;
        $profileData = $_POST['profileData'] ?? null;

        // Check if we're in Author Mode (from session)
        $isAuthorMode = hoaIsAuthorMode();

        header('Content-Type: application/json');

        if (!$assn_ID || !$filename || !$profileData) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Association ID, filename, and profile data required']);
            exit;
        }

        try {
            // Validate filename to prevent directory traversal
            $filename = basename($filename);
            if (empty($filename) || strpos($filename, '..') !== false) {
                throw new Exception('Invalid filename');
            }

            // Ensure filename has .json extension
            if (pathinfo($filename, PATHINFO_EXTENSION) !== 'json') {
                $filename = pathinfo($filename, PATHINFO_FILENAME) . '.json';
            }

            // Determine profile directory based on mode
            if ($isAuthorMode) {
                // In Author Mode: use author's test_profiles folder
                $author_ID = getCurrentAuthorID();

                if ($author_ID) {
                    $profilesDir = $path_authorfiles . $author_ID . "/test_profiles/";
                } else {
                    // Fallback to old Dev-profiles if no author_ID
                    $userDocumentsDir = getFileOperationBasePath($assn_ID);
                    $profilesDir = $userDocumentsDir . "Dev-profiles/";
                }
            } else {
                // Normal Mode: use the regular user's Dev-profiles directory
                $userDocumentsDir = getFileOperationBasePath($assn_ID);
                $profilesDir = $userDocumentsDir . "Dev-profiles/";
            }

            // Create profiles directory if it doesn't exist
            if (!is_dir($profilesDir)) {
                if (!mkdir($profilesDir, 0755, true)) {
                    throw new Exception('Failed to create profiles directory');
                }
            }

            $profilePath = $profilesDir . $filename;

            // Validate that the profileData is valid JSON or convert it
            if (is_string($profileData)) {
                $decoded = json_decode($profileData, true);
                if ($decoded === null && json_last_error() !== JSON_ERROR_NONE) {
                    throw new Exception('Invalid JSON profile data');
                }
                $profileContent = $profileData;
            } else {
                $profileContent = json_encode($profileData, JSON_PRETTY_PRINT);
            }

            // Write the profile file
            if (file_put_contents($profilePath, $profileContent) === false) {
                throw new Exception('Failed to write profile file');
            }

            echo json_encode(['success' => true, 'message' => 'Profile saved successfully', 'filename' => $filename]);
        } catch (Exception $e) {
            error_log("Error saving profile: " . $e->getMessage());
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    } elseif ($action === 'checkFileExists') {
        $assn_ID = $_POST['assn_ID'] ?? null;
        $filePathRelative = $_POST['filePathRelative'] ?? null;

        // Remove any leading area segment from the path (same fix as other actions)
        if ($filePathRelative) {
            $filePathRelative = str_replace($area_segment, "", $filePathRelative);
        }

        header('Content-Type: application/json');
        $response = ['success' => false, 'exists' => false, 'message' => ''];

        if (!$assn_ID || !$filePathRelative) {
            $response['message'] = 'Missing parameters for file check.';
            echo json_encode($response);
            exit;
        }

        // $rel_pages_base_dir is set earlier based on $assn_ID
        $fullFilePath = $rel_pages_base_dir . validatePath($filePathRelative);


        // Security check: Ensure the path is within the user's directory
        if (strpos(realpath(dirname($fullFilePath)), realpath($rel_pages_base_dir)) !== 0) {
            $response['message'] = 'Access Denied: File path is outside the allowed directory.';
            error_log("checkFileExists Access Denied: Path " . dirname($fullFilePath) . " vs Base " . $rel_pages_base_dir);
            echo json_encode($response);
            exit;
        }

        if (file_exists($fullFilePath)) {
            $response['success'] = true;
            $response['exists'] = true;
            if (is_file($fullFilePath)) {
                $response['message'] = 'File exists.';
            } else if (is_dir($fullFilePath)) {
                $response['message'] = 'Directory exists.';
            } else {
                $response['message'] = 'Path exists but is neither file nor directory.';
            }
        } else {
            $response['success'] = true; // Operation successful, file just doesn't exist
            $response['exists'] = false;
            $response['message'] = 'File/directory does not exist.';
        }
        echo json_encode($response);
        exit;
    } elseif ($action === 'recordDownload') {
        // Record document download for analytics tracking
        // Start output buffering to capture any errors
        if (ob_get_level() == 0) ob_start();
        ob_clean();

        header('Content-Type: application/json');

        // Include database connection
        include_once(APP_ROOT . '/hoa_kit_db.php');

        $user_id = $_POST['user_id'] ?? null;
        $pub_title = $_POST['pub_title'] ?? '';
        $pub_category = $_POST['pub_category'] ?? null;
        $pub_id = $_POST['pub_id'] ?? null;
        $assn_id = $_POST['assn_id'] ?? '';
        $author_id = $_POST['author_id'] ?? null;
        $output_format = $_POST['output_format'] ?? '';
        $file_size = $_POST['file_size'] ?? null;
        $origin = $_POST['origin'] ?? 'user'; // 'user' or 'author'

        if (!$user_id || !$pub_title || !$output_format) {
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'message' => 'Missing required parameters (user_id, pub_title, output_format)'
            ]);
            exit;
        }

        // Validate origin - trim whitespace first
        $origin = trim($origin);
        if (!in_array($origin, ['user', 'author'], true)) {
            $origin = 'user';
        }

        // Get IP address
        $ip_address = $_SERVER['REMOTE_ADDR'] ?? null;

        try {
            // Handle NULL values for optional fields
            $pub_id_val = $pub_id ? (int)$pub_id : null;
            $author_id_val = $author_id ? (int)$author_id : null;
            $file_size_val = $file_size ? (float)$file_size : null;

            // Insert into published table
            $download_id = \HOAKit\Db::insertGetId(
                "INSERT INTO published (
                    user_id, pub_id, pub_title, pub_category, assn_id, 
                    author_id, origin, output_format, download_date, 
                    file_size, ip_address
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?, ?)",
                [$user_id, $pub_id_val, $pub_title, $pub_category, $assn_id, $author_id_val, $origin, $output_format, $file_size_val, $ip_address]
            );

            // Update associations table last_activity and total_downloads if assn_id exists
            if (!empty($assn_id)) {
                \HOAKit\Db::execute(
                    "INSERT INTO associations (assn_id, assn_name, last_activity, total_downloads)
                     VALUES (?, 'Unknown', NOW(), 1)
                     ON DUPLICATE KEY UPDATE 
                         last_activity = NOW(),
                         total_downloads = total_downloads + 1",
                    [$assn_id]
                );
            }

            echo json_encode([
                'success' => true,
                'download_id' => $download_id,
                'message' => 'Download recorded successfully'
            ]);
        } catch (Exception $e) {
            error_log("recordDownload error: " . $e->getMessage());
            http_response_code(500);
            echo json_encode([
                'success' => false,
                'message' => 'Database error: ' . $e->getMessage()
            ]);
        }

        exit;
    } elseif ($action === 'createYamlFromTemplate') {
        $destinationFileRelativePath = $_POST['targetPathFile'] ?? null;
        $publicationFolderPath = $_POST['publicationFolderPath'] ?? null;
        $targetFormat = $_POST['targetFormat'] ?? 'html5';
        $yaml_title = $_POST['yaml_title'] ?? '';
        $yaml_subtitle = $_POST['yaml_subtitle'] ?? '';
        $yaml_author = $_POST['yaml_author'] ?? '';
        $yaml_date = $_POST['yaml_date'] ?? '';

        header('Content-Type: application/json');

        // Normalize to .yaml
        if ($destinationFileRelativePath && str_ends_with($destinationFileRelativePath, '_YAML.txt')) {
            $destinationFileRelativePath = preg_replace('/_YAML\.txt$/', '_YAML.yaml', $destinationFileRelativePath);
        }

        if (!$assn_ID || !$destinationFileRelativePath || !$publicationFolderPath) {
            echo json_encode(['success' => false, 'message' => 'Missing parameters for createYamlFromTemplate.']);
            exit;
        }

        global $publish_config;
        $engine = $publish_config['supported_formats'][$targetFormat]['engine'] ?? 'rmarkdown';
        $templateName = ($engine === 'rmarkdown') ? 'R_header.yaml' : 'Pandoc_header.yaml';
        $templatePath = $path_gendocs_abs . $templateName;

        if (!file_exists($templatePath)) {
            echo json_encode(['success' => false, 'message' => 'Template file not found: ' . $templateName]);
            exit;
        }

        $fullDestinationPath = $rel_pages_base_dir . validatePath($destinationFileRelativePath);
        $destinationDir = dirname($fullDestinationPath);

        if (strpos(realpath($destinationDir), realpath($rel_pages_base_dir)) !== 0) {
            echo json_encode(['success' => false, 'message' => 'Access Denied: Destination path is outside allowed directory.']);
            exit;
        }

        $templateContent = file_get_contents($templatePath);

        // Get author_id from session (for author mode)
        $author_id = $_SESSION['author_id'] ?? '';

        // Perform all substitutions
        $processedContent = str_replace(
            ['${title}', '${subtitle}', '${author}', '${author_id}', '${date}', '${targetPathFile}'],
            [$yaml_title, $yaml_subtitle, $yaml_author, $author_id, $yaml_date, $publicationFolderPath],
            $templateContent
        );

        if (!is_dir($destinationDir)) {
            mkdir($destinationDir, 0777, true);
        }

        if (file_put_contents($fullDestinationPath, $processedContent) !== false) {
            echo json_encode(['success' => true, 'message' => 'YAML file created successfully from ' . $templateName]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to write processed YAML file.']);
        }
        exit;
    } elseif ($action === 'copyAndRenameFile') {
        $sourceFileRelativePath = $_POST['sourceFileRelativePath'] ?? null;
        $destinationFileRelativePath = $_POST['destinationFileRelativePath'] ?? null;
        $targetFormat = $_POST['targetFormat'] ?? 'html5';

        // Remove any leading area segment from the paths (same fix as other actions)
        if ($sourceFileRelativePath) {
            $sourceFileRelativePath = str_replace($area_segment, "", $sourceFileRelativePath);
        }
        if ($destinationFileRelativePath) {
            $destinationFileRelativePath = str_replace($area_segment, "", $destinationFileRelativePath);
        }

        // Normalize YAML targets to .yaml
        if ($sourceFileRelativePath && str_ends_with($sourceFileRelativePath, '_YAML.txt')) {
            $sourceFileRelativePath = preg_replace('/_YAML\.txt$/', '_YAML.yaml', $sourceFileRelativePath);
        }
        if ($destinationFileRelativePath && str_ends_with($destinationFileRelativePath, '_YAML.txt')) {
            $destinationFileRelativePath = preg_replace('/_YAML\.txt$/', '_YAML.yaml', $destinationFileRelativePath);
        }

        // Get YAML metadata values from POST
        $yaml_title = $_POST['yaml_title'] ?? '';
        $yaml_subtitle = $_POST['yaml_subtitle'] ?? '';
        $yaml_author = $_POST['yaml_author'] ?? '';
        $yaml_date = $_POST['yaml_date'] ?? '';

        header('Content-Type: application/json');

        if (!$assn_ID || !$sourceFileRelativePath || !$destinationFileRelativePath) {
            echo json_encode(['success' => false, 'message' => 'Missing parameters for file copy operation.']);
            exit;
        }

        global $publish_config;

        // Determine engine based on target format
        $engine = 'rmarkdown'; // default
        if (isset($publish_config['supported_formats'][$targetFormat])) {
            $engine = $publish_config['supported_formats'][$targetFormat]['engine'];
        }

        // Select appropriate template
        if ($engine === 'rmarkdown') {
            $templatePath = $path_gendocs_abs . 'R_header.yaml';
        } else {
            $templatePath = $path_gendocs_abs . 'Pandoc_header.yaml';
        }

        $fullSourcePath = realpath($templatePath);
        if (!$fullSourcePath || !file_exists($fullSourcePath)) {
            echo json_encode(['success' => false, 'message' => 'Template file not found for engine: ' . $engine]);
            exit;
        }

        $fullDestinationPath = $rel_pages_base_dir . validatePath($destinationFileRelativePath);

        // Security check
        if (strpos(realpath(dirname($fullDestinationPath)), realpath($rel_pages_base_dir)) !== 0) {
            echo json_encode(['success' => false, 'message' => 'Access Denied: Destination path outside allowed directory.']);
            exit;
        }

        // Read template content
        $templateContent = file_get_contents($fullSourcePath);
        if ($templateContent === false) {
            echo json_encode(['success' => false, 'message' => 'Failed to read template content.']);
            exit;
        }

        // Set default values
        $default_toc_value = $publish_config['yaml_defaults']['toc'] === 'normal' ? "true" : "false";
        $default_toc_depth_value = (string)$publish_config['yaml_defaults']['toc_depth'];

        // Get author_id from session (for author mode)
        $author_id = $_SESSION['author_id'] ?? '';

        // Replace placeholders based on engine
        if ($engine === 'rmarkdown') {
            // Full replacement for RMarkdown
            $processedContent = str_replace(
                ['${title}', '${subtitle}', '${author}', '${author_id}', '${date}', '${toc}', '${tocDepth}'],
                [$yaml_title, $yaml_subtitle, $yaml_author, $author_id, $yaml_date, $default_toc_value, $default_toc_depth_value],
                $templateContent
            );
        } else {
            // Simple replacement for Pandoc
            $processedContent = str_replace(
                ['${title}', '${subtitle}', '${author}', '${author_id}', '${date}'],
                [$yaml_title, $yaml_subtitle, $yaml_author, $author_id, $yaml_date],
                $templateContent
            );
        }

        /*         // Clean the content (remove YAML delimiters if present)
        $processedContent = trim($processedContent);
        if (substr($processedContent, 0, 3) === '---') {
            $processedContent = substr($processedContent, 3);
        }
        if (substr($processedContent, -3) === '---') {
            $processedContent = substr($processedContent, 0, -3);
        }
        $processedContent = trim($processedContent); */

        // Create directory if needed
        $destinationDir = dirname($fullDestinationPath);
        if (!is_dir($destinationDir)) {
            if (!mkdir($destinationDir, 0777, true)) {
                echo json_encode(['success' => false, 'message' => 'Failed to create destination directory.']);
                exit;
            }
        }

        // Write the processed content
        if (file_put_contents($fullDestinationPath, $processedContent) !== false) {
            echo json_encode(['success' => true, 'message' => 'YAML file created successfully with ' . $engine . ' template.']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to write processed YAML file.']);
        }
        exit;
    } elseif ($action === 'copyTemplateDirectory') {
        // Copy a catalog template folder into the user's document area
        $templateFolderName = $_POST['templateFolderName'] ?? null; // Catalog folder, e.g., "Directors_Handbook"
        $destinationFolderName = $_POST['destinationFolderName'] ?? null; // Named for the entry file
        $authorId = $_POST['authorId'] ?? null;
        $overwrite = isset($_POST['overwrite']) && $_POST['overwrite'] === 'true';

        header('Content-Type: application/json');

        if (!$assn_ID || !$templateFolderName || !$destinationFolderName || !$authorId) {
            echo json_encode(['success' => false, 'message' => 'Missing required parameters for template directory copy.']);
            exit;
        }

        $isSafeFolder = static fn(string $name): bool => basename($name) === $name && $name[0] !== '.';
        if (!$isSafeFolder($templateFolderName) || !$isSafeFolder($destinationFolderName) || !ctype_digit((string)$authorId)) {
            echo json_encode(['success' => false, 'message' => 'Invalid template or document folder name.']);
            exit;
        }

        try {
            // Source: published template directory
            $sourcePath = APP_ROOT . '/docs_factory/publications/authors/' . $authorId . '/templates/' . $templateFolderName;

            // Destination: user's documents area
            $destinationPath = $rel_pages_base_dir . $destinationFolderName;

            // Validate source exists
            if (!is_dir($sourcePath)) {
                echo json_encode(['success' => false, 'message' => 'Template directory not found: ' . $templateFolderName]);
                exit;
            }

            // Warnings raised while deleting/reading (e.g. a stray rmdir() "directory not
            // empty" from an OS-recreated .DS_Store, or cloud-synced source quirks) would
            // otherwise be written into the response body and break JSON parsing on the client.
            ob_start();
            try {
                // Check if destination already exists
                if (is_dir($destinationPath)) {
                    if (!$overwrite) {
                        ob_end_clean();
                        // Don't overwrite - return error so user can be prompted
                        echo json_encode(['success' => false, 'message' => 'A directory with this name already exists in your documents.']);
                        exit;
                    }
                    // Delete existing directory first
                    deleteDirectory($destinationPath);
                }

                copyDirectory($sourcePath, $destinationPath, true);
            } finally {
                $strayOutput = trim((string)ob_get_clean());
            }
            if ($strayOutput !== '') {
                error_log('copyTemplateDirectory: suppressed stray output: ' . $strayOutput);
            }

            echo json_encode([
                'success' => true,
                'message' => 'Template directory copied successfully.',
                'folderName' => $destinationFolderName
            ]);
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => 'Error copying template directory: ' . $e->getMessage()]);
        }
        exit;
    } elseif ($action === 'getYamlData' || $action === 'initializeYamlData') {
        $yamlFileRelativePath = $_POST['yamlFileRelativePath'] ?? '';
        if (!empty($_POST['publicationEntryPath'])) {
            $entryRelative = preg_replace('#^(?:templates|documents)/#', '', (string)$_POST['publicationEntryPath']);
            $entryPath = realpath($rel_pages_base_dir . validatePath($entryRelative));
            $workspaceRoot = realpath($rel_pages_base_dir);
            if (!$workspaceRoot || !$entryPath || !str_starts_with($entryPath, $workspaceRoot . '/') || !is_file($entryPath)) {
                echo json_encode(['success' => false, 'message' => 'Publication entry is outside the current workspace or unavailable.']);
                exit;
            }
            $manifest = loadPublicationsManifest(dirname($entryPath));
            if (($manifest === null && is_file(dirname($entryPath) . '/_publications.json')) ||
                ($manifest !== null && !validatePublicationsManifest($manifest)['ok'])) {
                error_log('getYamlData: invalid publication manifest for ' . $entryRelative);
                echo json_encode(['success' => false, 'message' => 'The publication manifest is invalid. Repair it before testing or generating this publication.']);
                exit;
            }
            if ($manifest) {
                $publications = getPublicationsFromManifest($manifest);
                $chosen = $publications[$manifest['primary_publication'] ?? ''] ?? null;
                foreach ($publications as $publication) {
                    if (($publication['entry_file'] ?? '') === basename($entryPath)) $chosen = $publication;
                }
                if ($chosen && isset($chosen['yaml_file'])) {
                    $yamlFileRelativePath = dirname($entryRelative) . '/' . $chosen['yaml_file'];
                }
            }
        }
        $publicationTitle = $_POST['publicationTitle'] ?? 'Default Title';
        $publicationSubtitle = $_POST['publicationSubtitle'] ?? '';
        $publicationAuthor = $_POST['publicationAuthor'] ?? '';
        // $assn_ID is available

        // Remove any leading area segment from the path (same fix as other actions)
        if ($yamlFileRelativePath) {
            $yamlFileRelativePath = str_replace($area_segment, "", $yamlFileRelativePath);
        }

        header('Content-Type: application/json');
        if (empty($yamlFileRelativePath) || empty($assn_ID)) {
            echo json_encode(['success' => false, 'message' => 'Missing parameters for ' . $action . '.']);
            exit;
        }

        $fullYamlPath = $rel_pages_base_dir . validatePath($yamlFileRelativePath);
        $yamlDir = dirname($fullYamlPath);
        if (!is_dir($yamlDir)) {
            echo json_encode(['success' => false, 'message' => 'Publication folder not found. Select an existing publication or create one first.']);
            exit;
        }
        $templatePath = __DIR__ . '/../gendocs/R_header.yaml'; // More robust path
        $is_template = false;
        $yamlContent = '';

        // Check if the user's YAML file exists
        if (file_exists($fullYamlPath)) {
            $yamlContent = file_get_contents($fullYamlPath);
            if ($yamlContent === false) {
                echo json_encode(['success' => false, 'message' => 'Could not read existing YAML file.']);
                exit;
            }

            // Convert format:parameter to format.parameter
            //$yamlContent = convert_format_indicators($yamlContent);
        } else {
            // Reads return defaults in memory; only explicit initialization persists them.
            if (!file_exists($templatePath)) {
                echo json_encode(['success' => false, 'message' => 'YAML template file not found.']);
                exit;
            }
            $templateContent = file_get_contents($templatePath);
            if ($templateContent === false) {
                echo json_encode(['success' => false, 'message' => 'Could not read YAML template file.']);
                exit;
            }

            // Get author_id from session (for author mode)
            $author_id = $_SESSION['author_id'] ?? '';
            $authorFallback = $publicationAuthor !== '' ? $publicationAuthor : getPublicationAuthorFallbackFromUserRecord('');

            // Replace placeholders
            $yamlContent = str_replace(
                ['${title}', '${subtitle}', '${author}', '${author_id}', '${date}'],
                [$publicationTitle, $publicationSubtitle, $authorFallback, $author_id, date('F j, Y')],
                $templateContent
            );

            if ($action === 'initializeYamlData' && file_put_contents($fullYamlPath, $yamlContent) === false) {
                echo json_encode(['success' => false, 'message' => 'Could not write new YAML file.']);
                exit;
            }
            $is_template = true;
        }

        // Ensure author fields are populated from the user record when the YAML itself does not provide them.
        $authorFallback = getPublicationAuthorFallbackFromUserRecord($publicationAuthor);
        if ($authorFallback !== '' && is_string($yamlContent) && $yamlContent !== '') {
            $parsedYaml = null;
            try {
                if (preg_match('/^---\s*[\r\n]+(.*?)[\r\n]+---\s*$/s', $yamlContent, $matches)) {
                    $parsedYaml = yaml_parse($matches[1]);
                }
            } catch (Throwable $e) {
                $parsedYaml = null;
            }
            if (is_array($parsedYaml) && empty($parsedYaml['author']) && empty($parsedYaml['author_prefix']) && empty($parsedYaml['author_suffix']) && empty($parsedYaml['author_position']) && empty($parsedYaml['author_organization'])) {
                // Return the YAML content as-is, but the client can use these fallbacks in the modal.
                // We include a hint payload so the UI can prefill blanks without mutating the file.
                $authorHint = $authorFallback;
            }
        }

        echo json_encode([
            'success' => true,
            'data' => $yamlContent,
            'is_template' => $is_template,
            'persisted' => !$is_template || $action === 'initializeYamlData',
            'yaml_relative_path' => $yamlFileRelativePath,
            'yaml_content' => $yamlContent, // For compatibility with some client-side logic
            'author_hint' => $authorHint ?? ''
        ]);
        exit;
    } elseif ($action === 'resolveTemplateSettings') {
        header('Content-Type: application/json');
        header('Cache-Control: no-store');
        try {
            if (empty($_SESSION['login'])) throw new RuntimeException('Sign in to resolve publication settings.');
            $yamlPath = \HOAKit\TemplateSettings::workspaceYaml(
                $rel_pages_base_dir, (string)($_POST['yamlFileRelativePath'] ?? ''), false
            );
            $profile = json_decode((string)($_POST['profile'] ?? '{}'), true, 32, JSON_THROW_ON_ERROR);
            if (!is_array($profile)) throw new InvalidArgumentException('Invalid settings profile inputs.');
            $resolved = (new \HOAKit\TemplateSettings())->resolve(
                dirname($yamlPath), is_file($yamlPath) ? \HOAKit\TemplateSettings::readYaml($yamlPath) : [], $profile
            );
            echo json_encode(['success' => true, 'available' => $resolved !== null,
                'values' => $resolved['values'] ?? []], JSON_THROW_ON_ERROR);
        } catch (Throwable $e) {
            error_log('resolveTemplateSettings: ' . $e->getMessage());
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    } elseif ($action === 'saveYamlData') {
        $yamlPathFileRelative = $_POST['yamlPathFile'] ?? '';
        $yamlContent = $_POST['yamlContent'] ?? null; // Content can be empty if user clears all
        // $assn_ID is available

        // Remove any leading area segment from the path (same fix as other actions)
        if ($yamlPathFileRelative) {
            $yamlPathFileRelative = str_replace($area_segment, "", $yamlPathFileRelative);
        }

        header('Content-Type: application/json');
        if (empty($yamlPathFileRelative) || $yamlContent === null || empty($assn_ID)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'YAML file path, content, or Association ID missing.']);
            exit;
        }

        // Convert format:parameter to format.parameter if needed
        //$yamlContent = convert_format_indicators($yamlContent);

        $fullYamlPath = $rel_pages_base_dir . validatePath($yamlPathFileRelative);
        $yamlDir = dirname($fullYamlPath);

        if (!is_dir($yamlDir)) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Publication folder not found. YAML changes were not saved.']);
            exit;
        }
        if (strpos(realpath($yamlDir), realpath($rel_pages_base_dir)) !== 0) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Access Denied: YAML path outside allowed directory.']);
            exit;
        }
        try {
            $settingsService = new \HOAKit\TemplateSettings();
            if (\HOAKit\TemplateSettings::usesSettings($fullYamlPath, $yamlContent)) {
                $fullYamlPath = \HOAKit\TemplateSettings::workspaceYaml($rel_pages_base_dir, $yamlPathFileRelative);
                $settingsService->saveValidated($fullYamlPath, $yamlContent, [], hoaIsAuthorMode(),
                    $_POST['templateSettingsYamlRevision'] ?? null, $_POST['templateSettingsDefinitionRevision'] ?? null,
                    static fn() => \HOAKit\TemplateSettings::atomicWrite($fullYamlPath, $yamlContent));
                echo json_encode(['success' => true, 'message' => 'YAML data saved.']);
                exit;
            }
        } catch (Throwable $e) {
            error_log('saveYamlData template settings: ' . $e->getMessage());
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
            exit;
        }
        if (file_put_contents($fullYamlPath, $yamlContent) !== false) {
            echo json_encode(['success' => true, 'message' => 'YAML data saved.']);
        } else {
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Failed to save YAML data.']);
        }
        exit;
    } elseif ($action === 'pruneCoverBacks') { // Publication Properties closed: remove back-cover sets its YAML does not use
        $yamlFileRelativePath = $_POST['yamlFileRelativePath'] ?? null;
        if ($yamlFileRelativePath) {
            $yamlFileRelativePath = str_replace($area_segment, "", $yamlFileRelativePath);
        }
        header('Content-Type: application/json');
        if (!$assn_ID || !$yamlFileRelativePath) {
            echo json_encode(['success' => false, 'message' => 'Missing parameters for pruneCoverBacks.']);
            exit;
        }
        $publicationDir = realpath(dirname($rel_pages_base_dir . validatePath($yamlFileRelativePath)));
        $baseDir = realpath($rel_pages_base_dir);
        if ($publicationDir === false || $baseDir === false || !str_starts_with($publicationDir, rtrim($baseDir, '/') . '/')) {
            echo json_encode(['success' => false, 'message' => 'Access Denied: publication path is outside the allowed directory.']);
            exit;
        }
        pruneSupersededCoverBacks($publicationDir);
        echo json_encode(['success' => true]);
        exit;
    } elseif ($action === 'saveYamlString') { // This action saves a YAML string to a file
        $yamlFileRelativePath = $_POST['yamlFileRelativePath'] ?? null;
        $yamlContentString = $_POST['yamlContentString'] ?? null;

        // Remove any leading area segment from the path (same fix as other actions)
        if ($yamlFileRelativePath) {
            $yamlFileRelativePath = str_replace($area_segment, "", $yamlFileRelativePath);
            if (str_ends_with($yamlFileRelativePath, '_YAML.txt')) {
                $yamlFileRelativePath = preg_replace('/_YAML\.txt$/', '_YAML.yaml', $yamlFileRelativePath);
            }
        }

        header('Content-Type: application/json');

        if (!$assn_ID || !$yamlFileRelativePath || is_null($yamlContentString)) {
            echo json_encode(['success' => false, 'message' => 'Missing parameters for saveYamlString.']);
            exit;
        }

        // Convert format:parameter to format.parameter
        //$yamlContentString = convert_format_indicators($yamlContentString);

        $fullYamlPath = $rel_pages_base_dir . validatePath($yamlFileRelativePath);
        // Security check to ensure we are writing inside the user's directory
        if (strpos(realpath(dirname($fullYamlPath)), realpath($rel_pages_base_dir)) !== 0) {
            echo json_encode(['success' => false, 'message' => 'Access Denied: YAML file path is outside the allowed directory.']);
            exit;
        }

        try {
            $settingsService = new \HOAKit\TemplateSettings();
            if (\HOAKit\TemplateSettings::usesSettings($fullYamlPath, $yamlContentString)) {
                $fullYamlPath = \HOAKit\TemplateSettings::workspaceYaml($rel_pages_base_dir, $yamlFileRelativePath);
                $isSettingsAuthor = hoaIsAuthorMode();
                $expectedYaml = $_POST['templateSettingsYamlRevision'] ?? null;
                $expectedDefinition = $_POST['templateSettingsDefinitionRevision'] ?? null;
                $profile = json_decode((string)($_POST['templateSettingsProfile'] ?? '{}'), true, 32, JSON_THROW_ON_ERROR);
                if (!is_array($profile)) throw new InvalidArgumentException('Invalid settings profile inputs.');
                $result = $settingsService->saveValidated($fullYamlPath, $yamlContentString, $profile, $isSettingsAuthor,
                    $expectedYaml, $expectedDefinition,
                    function () use ($fullYamlPath, $isSettingsAuthor, $yamlContentString) {
                        if (isset($_POST['specialPublicationSettings'])) {
                            if (!$isSettingsAuthor) throw new RuntimeException('Only authors can change Special template settings.');
                            $special = json_decode($_POST['specialPublicationSettings'], true, 32, JSON_THROW_ON_ERROR);
                            if (!is_array($special)) throw new InvalidArgumentException('Invalid Special template settings.');
                            $publication = savePublicationPropertiesWithSpecial(dirname($fullYamlPath),
                                (string)($_POST['publicationEntryFile'] ?? ''), basename($fullYamlPath), $yamlContentString, $special);
                            return ['publication' => $publication];
                        }
                        \HOAKit\TemplateSettings::atomicWrite($fullYamlPath, $yamlContentString);
                        return [];
                    });
                pruneSupersededCoverBacks(dirname($fullYamlPath));
                echo json_encode(['success' => true, 'message' => 'Publication properties saved.'] + $result);
                exit;
            }
        } catch (Throwable $e) {
            error_log('saveYamlString template settings: ' . $e->getMessage());
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
            exit;
        }

        if (isset($_POST['specialPublicationSettings'])) {
            if (!hoaIsAuthorMode()) {
                echo json_encode(['success' => false, 'message' => 'Only authors can change Special template settings.']);
                exit;
            }
            try {
                $settings = json_decode($_POST['specialPublicationSettings'], true, 512, JSON_THROW_ON_ERROR);
                if (!is_array($settings)) {
                    throw new InvalidArgumentException('Invalid Special template settings.');
                }
                $publication = savePublicationPropertiesWithSpecial(
                    dirname($fullYamlPath),
                    (string)($_POST['publicationEntryFile'] ?? ''),
                    basename($fullYamlPath),
                    $yamlContentString,
                    $settings
                );
                pruneSupersededCoverBacks(dirname($fullYamlPath));
                echo json_encode(['success' => true, 'message' => 'Publication properties saved.', 'publication' => $publication]);
            } catch (Exception $e) {
                error_log('saveYamlString Special settings: ' . $e->getMessage());
                echo json_encode(['success' => false, 'message' => $e->getMessage()]);
            }
            exit;
        }

        // This is the key fix: file_put_contents() by default overwrites the file.
        // This prevents the creation of a multi-document YAML stream.
        if (file_put_contents($fullYamlPath, $yamlContentString) !== false) {
            pruneSupersededCoverBacks(dirname($fullYamlPath));
            echo json_encode(['success' => true, 'message' => 'YAML properties saved successfully.']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to write to YAML file. Check file permissions.']);
        }
        exit;
    } elseif ($action === 'publicationDownloadFiles') {
        header('Content-Type: application/json');
        try {
            if (empty($_SESSION['login']) || !hoaIsAuthorMode() || empty($_SESSION['author_id'])) {
                throw new RuntimeException('Only signed-in authors can choose publication downloads.');
            }
            $base = realpath($rel_pages_base_dir);
            $resolveDownloadPath = static function (string $relative) use ($base, $rel_pages_base_dir): string {
                if (!$base || $relative === '' || str_starts_with($relative, '/')
                    || str_contains($relative, '\\') || in_array('..', explode('/', $relative), true)) {
                    throw new RuntimeException('Invalid publication download path.');
                }
                $relative = preg_replace('#^templates/#', '', $relative);
                $candidate = rtrim($rel_pages_base_dir, '/');
                foreach (explode('/', $relative) as $part) {
                    $candidate .= '/' . $part;
                    if (is_link($candidate)) throw new RuntimeException('Download paths cannot contain symbolic links.');
                }
                $resolved = realpath($rel_pages_base_dir . validatePath($relative));
                if (!$resolved || !str_starts_with($resolved, $base . '/')) {
                    throw new RuntimeException('Download path is outside your author files.');
                }
                return $resolved;
            };
            $entryPath = $resolveDownloadPath((string)($_POST['publicationEntryPath'] ?? ''));
            $templatePath = dirname($entryPath);
            guardCatalogWritePaths([$templatePath], $path_authorfiles);
            $operation = $_POST['operation'] ?? 'status';
            if ($operation === 'upload') {
                $uploads = $_FILES['downloadFiles'] ?? null;
                if (!is_array($uploads) || !is_array($uploads['name'] ?? null)
                    || count($uploads['name']) < 1 || count($uploads['name']) > 2) {
                    throw new RuntimeException('Select PDF and Word versions, or one available version.');
                }
                $sources = [];
                foreach ($uploads['name'] as $index => $name) {
                    $format = strtolower(pathinfo((string)$name, PATHINFO_EXTENSION));
                    $temporary = $uploads['tmp_name'][$index] ?? '';
                    if (!in_array($format, ['pdf', 'docx'], true) || isset($sources[$format])) {
                        throw new RuntimeException('Select at most one PDF and one Word (.docx) file.');
                    }
                    if (($uploads['error'][$index] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
                        || !is_uploaded_file($temporary) || !is_readable($temporary) || filesize($temporary) === 0) {
                        throw new RuntimeException('The selected file could not be uploaded or is empty: ' . basename((string)$name));
                    }
                    $sources[$format] = $temporary;
                }
                getPublicationDownloadFiles($templatePath, basename($entryPath));
                foreach ($sources as $format => $temporary) {
                    savePublicationExampleOutput($templatePath, basename($entryPath), $temporary, $format);
                }
                $result = getPublicationDownloadFiles($templatePath, basename($entryPath));
            } elseif ($operation === 'import') {
                $source = $resolveDownloadPath((string)($_POST['sourceFilePath'] ?? ''));
                $result = importPublicationDownloadFiles($templatePath, basename($entryPath), $source);
            } elseif ($operation === 'list') {
                $folder = (string)($_POST['sourceFolderPath'] ?? '');
                $directory = $folder === '' ? $base : $resolveDownloadPath($folder);
                $result = getFileList($directory);
                if (isset($result['error'])) throw new RuntimeException($result['error']);
            } elseif ($operation === 'readiness') {
                $settings = getPublicationDeliverySettings($templatePath, basename($entryPath));
                $result = getPublicationDownloadFiles($templatePath, basename($entryPath)) + $settings;
                $result['missing_formats'] = array_values(array_diff($settings['available_formats'], $result['available_formats']));
                $manifest = requirePackagedPublicationsManifest($templatePath);
                $result['ready'] = false;
                $result['reason'] = '';
                try {
                    validatePublicationDownloadFiles($templatePath, $manifest);
                    $result['ready'] = !$result['missing_formats'];
                    $result['reason'] = $result['ready'] ? 'Ready to package uploaded downloads.' : 'Upload all declared download formats.';
                } catch (RuntimeException $e) {
                    $result['reason'] = $e->getMessage();
                }
                $relativeFolder = substr($templatePath, strlen($base) + 1);
                $result['examples_url'] = rtrim(getAuthorfilesTemplateBaseUrl($_SESSION['author_id'], ''), '/') . '/' .
                    implode('/', array_map('rawurlencode', explode('/', $relativeFolder))) . '/examples/';
            } elseif ($operation === 'status') {
                $result = getPublicationDownloadFiles($templatePath, basename($entryPath));
            } else {
                throw new RuntimeException('Invalid download operation.');
            }
            echo json_encode(['success' => true] + $result);
        } catch (Exception $e) {
            error_log('publicationDownloadFiles: ' . $e->getMessage());
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    } elseif ($action === 'publicationPreparationCache') {
        header('Content-Type: application/json');
        try {
            if (empty($_SESSION['login'])) {
                throw new RuntimeException('Please log in before preparing a publication.');
            }
            $entry = validatePath((string)($_POST['markdownFileRelativePath'] ?? ''));
            if ($entry === '' || !is_file($rel_pages_base_dir . $entry)) {
                throw new RuntimeException('Publication source file not found: ' . $entry);
            }
            $context = json_decode((string)($_POST['preparationContext'] ?? ''), true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($context)) {
                throw new RuntimeException('Invalid publication preparation context.');
            }
            $snapshot = getPublicationPreparationSnapshot($assn_ID, $entry, $context);
            $cache = new \HOAKit\PublicationPreparationCache(
                \HOAKit\PublicationPreparationCache::directoryForStorageRoot($rel_pages_base_dir)
            );
            $operation = $_POST['operation'] ?? 'read';
            $slot = 'assembly:' . $entry;
            if ($operation === 'store') {
                if (!hash_equals($snapshot, (string)($_POST['fingerprint'] ?? ''))) {
                    throw new RuntimeException('Publication inputs changed during preparation. Publish again to rebuild from the current inputs.');
                }
                $cache->write($slot, $snapshot, (string)($_POST['processedContent'] ?? ''));
                $cachedContent = null;
            } elseif ($operation === 'read') {
                $cachedContent = ($_POST['forceRebuild'] ?? 'false') === 'true' ? null : $cache->read($slot, $snapshot);
            } else {
                throw new RuntimeException('Unknown publication preparation cache operation.');
            }
            echo json_encode(['success' => true, 'fingerprint' => $snapshot,
                'cacheHit' => $cachedContent !== null, 'processedContent' => $cachedContent]);
        } catch (Throwable $e) {
            error_log('Publication preparation cache: ' . $e->getMessage());
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    } elseif ($action === 'prepareRmdFile') {
        $markdownFileRelativePath = $_POST['markdownFileRelativePath'] ?? null;
        $yamlFileRelativePath = $_POST['yamlFileRelativePath'] ?? null;
        $outputRmdFileRelativePath = $_POST['outputRmdFileRelativePath'] ?? null;

        // Remove any leading area segment from the paths (same fix as other actions)
        if ($markdownFileRelativePath) {
            $markdownFileRelativePath = str_replace($area_segment, "", $markdownFileRelativePath);
        }
        if ($yamlFileRelativePath) {
            $yamlFileRelativePath = str_replace($area_segment, "", $yamlFileRelativePath);
        }
        if ($outputRmdFileRelativePath) {
            $outputRmdFileRelativePath = str_replace($area_segment, "", $outputRmdFileRelativePath);
        }

        header('Content-Type: application/json');

        if (!$assn_ID || !$markdownFileRelativePath || !$yamlFileRelativePath || !$outputRmdFileRelativePath) {
            echo json_encode(['success' => false, 'message' => 'Missing parameters for prepareRmdFile.']);
            exit;
        }

        // Normalize YAML path to prefer .yaml over legacy .txt
        if (str_ends_with($yamlFileRelativePath, '_YAML.txt')) {
            $yamlFileRelativePath = preg_replace('/_YAML\.txt$/', '_YAML.yaml', $yamlFileRelativePath);
        }

        // Call the YAML processing function (defined in this file)
        error_log("prepareRmdFile: About to call prepareRmdDocument with params - assn_ID: $assn_ID, markdown: $markdownFileRelativePath, yaml: $yamlFileRelativePath, output: $outputRmdFileRelativePath");

        $reservedOutput = null;
        try {
            if (($_POST['isolatedPublish'] ?? '') === 'true') {
                $input = validatePath($markdownFileRelativePath);
                $output = validatePath($outputRmdFileRelativePath);
                if (dirname($input) !== dirname($output)
                    || !preg_match('/^temp_hoakit_[a-f0-9]{32}_.+\.Rmd$/i', basename($output))) {
                    throw new RuntimeException('Invalid isolated publication preparation path.');
                }
                $reservedOutput = $rel_pages_base_dir . $output;
                $reservation = @fopen($reservedOutput, 'x');
                if ($reservation === false) {
                    $reservedOutput = null;
                    throw new RuntimeException('Cannot create a separate publication preparation file.');
                }
                fclose($reservation);
            }
            $result = prepareRmdDocument(
                $assn_ID,
                $markdownFileRelativePath,
                $yamlFileRelativePath,
                $outputRmdFileRelativePath,
                $_POST['runtimeYamlContent'] ?? null,
                ($_POST['forceRebuild'] ?? 'false') === 'true'
            );
            error_log("prepareRmdFile: prepareRmdDocument returned - success: " . ($result['success'] ? 'true' : 'false') . ", message: " . $result['message']);
        } catch (Exception $e) {
            error_log("prepareRmdFile: Exception in prepareRmdDocument - " . $e->getMessage());
            $result = ['success' => false, 'message' => 'Error: ' . $e->getMessage()];
        }
        if ($reservedOutput !== null && !$result['success'] && is_file($reservedOutput) && !unlink($reservedOutput)) {
            error_log('Cannot remove failed publication preparation: ' . $reservedOutput);
        }

        // Add backwards compatibility fields if needed
        if ($result['success']) {
            $result['rmdPathForConversion'] = $result['rmdPath'];
            $result['yamlSourceFile'] = $yamlFileRelativePath;
        }

        echo json_encode($result);
        exit;
    } elseif ($action === 'getFileModTime') {
        // Get file modification time for cache validation
        $path = $_POST['path'] ?? null;
        $validationTimestamp = $_POST['validationTimestamp'] ?? null;

        header('Content-Type: application/json');

        if (!$assn_ID || !$path || !$validationTimestamp) {
            echo json_encode(['success' => false, 'error' => 'Missing parameters for getFileModTime.']);
            exit;
        }

        // Remove any leading area segment from the path
        $cleanPath = str_replace($area_segment, "", $path);
        $fullFilePath = $rel_pages_base_dir . $cleanPath;

        try {
            // Validate path to prevent directory traversal
            $cleanPath = validatePath($cleanPath);
            $fullFilePath = $rel_pages_base_dir . $cleanPath;

            if (!file_exists($fullFilePath)) {
                echo json_encode(['success' => false, 'error' => 'File not found: ' . $cleanPath]);
                exit;
            }

            // Get file modification time (in milliseconds for JavaScript compatibility)
            $fileModTime = filemtime($fullFilePath) * 1000;
            $validationTime = intval($validationTimestamp);
            $isModified = $fileModTime > $validationTime;

            echo json_encode([
                'success' => true,
                'fileModTime' => $fileModTime,
                'validationTimestamp' => $validationTime,
                'isModified' => $isModified,
                'filePath' => $cleanPath
            ]);
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'error' => 'Error checking file modification time: ' . $e->getMessage()]);
        }
        exit;
    } elseif ($action === 'downloadFile') {
        $filePathRelative = $_POST['pathFile'] ?? null;

        if (!$assn_ID || !$filePathRelative) {
            http_response_code(400);
            echo "Missing parameters for file download.";
            exit;
        }

        // Remove any leading area segment from the path (same as other actions)
        $filePathRelative = str_replace($area_segment, "", $filePathRelative);

        $fullFilePath = $rel_pages_base_dir . validatePath($filePathRelative);

        // Security check - more robust approach
        $realBasePath = realpath($rel_pages_base_dir);
        $realFileDir = realpath(dirname($fullFilePath));

        // First check if the file exists before doing realpath checks
        if (!file_exists($fullFilePath) || !is_file($fullFilePath)) {
            http_response_code(404);
            echo "File not found. Requested: " . htmlspecialchars($filePathRelative) . " (Full path: " . htmlspecialchars($fullFilePath) . ")";
            exit;
        }

        // Now do security check with existing file
        if (!$realBasePath || !$realFileDir || strpos($realFileDir, $realBasePath) !== 0) {
            http_response_code(403);
            echo "Access Denied: File path outside allowed directory.";
            exit;
        }

        // Determine MIME type
        $mimeType = 'application/octet-stream';
        $extension = strtolower(pathinfo($fullFilePath, PATHINFO_EXTENSION));

        $mimeTypes = [
            'pdf' => 'application/pdf',
            'html' => 'text/html',
            'htm' => 'text/html',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'odt' => 'application/odt',
            'latex' => 'application/latex',
            'rtf' => 'application/rtf',
            'txt' => 'text/plain',
            'md' => 'text/markdown',
            'epub' => 'application/epub+zip',
            // Image formats
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            'svg' => 'image/svg+xml',
            'bmp' => 'image/bmp',
            'tif' => 'image/tiff',
            'tiff' => 'image/tiff',
            'ico' => 'image/x-icon'
        ];

        if (isset($mimeTypes[$extension])) {
            $mimeType = $mimeTypes[$extension];
        }

        // Set headers for download
        header('Content-Type: ' . $mimeType);
        header('Content-Disposition: attachment; filename="' . basename($fullFilePath) . '"');
        header('Content-Length: ' . filesize($fullFilePath));
        header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
        header('Pragma: public');

        // Output file content
        readfile($fullFilePath);
        exit;
    } elseif ($action === 'downloadAuthorFile') {
        // Handle downloads for Author mode files
        $filePathRelative = $_POST['pathFile'] ?? null;
        $author_ID = $_SESSION['author_id'] ?? '';

        $previewAuthorId = $_POST['previewAuthorId'] ?? null;
        if ($previewAuthorId !== null && (empty($_SESSION['login']) || !is_string($previewAuthorId)
            || !$author_ID || !hash_equals((string)$author_ID, $previewAuthorId))) {
            http_response_code(403);
            exit('You do not have access to this author preview.');
        }

        if (!$author_ID || !$filePathRelative) {
            http_response_code(400);
            echo "Missing parameters for author file download. Author ID: " . ($author_ID ? 'present' : 'missing') . ", File path: " . ($filePathRelative ? 'present' : 'missing');
            exit;
        }

        // Construct full path for author files
        $fullFilePath = $path_authorfiles . $author_ID . "/templates/" . validatePath($filePathRelative);

        // Security check
        $realBasePath = realpath($path_authorfiles . $author_ID);
        $realFileDir = realpath(dirname($fullFilePath));

        // First check if the file exists
        if (!file_exists($fullFilePath) || !is_file($fullFilePath)) {
            http_response_code(404);
            echo "Author file not found. Requested: " . htmlspecialchars($filePathRelative) . " (Full path: " . htmlspecialchars($fullFilePath) . ")";
            exit;
        }

        // Security check - ensure file is within author's directory
        if (!$realBasePath || !$realFileDir || strpos($realFileDir, $realBasePath) !== 0) {
            http_response_code(403);
            echo "Access Denied: File path outside allowed author directory.";
            exit;
        }

        // Determine MIME type (same logic as downloadFile action)
        $mimeType = 'application/octet-stream';
        $extension = strtolower(pathinfo($fullFilePath, PATHINFO_EXTENSION));

        $mimeTypes = [
            'pdf' => 'application/pdf',
            'html' => 'text/html',
            'htm' => 'text/html',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'odt' => 'application/odt',
            'latex' => 'application/latex',
            'rtf' => 'application/rtf',
            'txt' => 'text/plain',
            'md' => 'text/markdown',
            'epub' => 'application/epub+zip',
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            'svg' => 'image/svg+xml',
            'bmp' => 'image/bmp',
            'tif' => 'image/tiff',
            'tiff' => 'image/tiff',
            'ico' => 'image/x-icon'
        ];

        if (isset($mimeTypes[$extension])) {
            $mimeType = $mimeTypes[$extension];
        }

        // Set headers for download
        header('Content-Type: ' . $mimeType);
        header('Content-Disposition: attachment; filename="' . basename($fullFilePath) . '"');
        header('Content-Length: ' . filesize($fullFilePath));
        header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
        header('Pragma: public');

        // Output file content
        readfile($fullFilePath);
        exit;
    } elseif ($action === 'openAuthorFileForApp') {
        // Handle opening Author mode files for external applications like Word
        // Uses 'inline' disposition to encourage browser to open with associated app
        $filePathRelative = $_POST['pathFile'] ?? null;
        $author_ID = $_SESSION['author_id'] ?? '';

        if (!$author_ID || !$filePathRelative) {
            http_response_code(400);
            echo "Missing parameters for author file opening. Author ID: " . ($author_ID ? 'present' : 'missing') . ", File path: " . ($filePathRelative ? 'present' : 'missing');
            exit;
        }

        // Construct full path for author files
        $fullFilePath = $path_authorfiles . $author_ID . "/templates/" . validatePath($filePathRelative);

        // Security check
        $realBasePath = realpath($path_authorfiles . $author_ID);
        $realFileDir = realpath(dirname($fullFilePath));

        // First check if the file exists
        if (!file_exists($fullFilePath) || !is_file($fullFilePath)) {
            http_response_code(404);
            echo "Author file not found for opening. Requested: " . htmlspecialchars($filePathRelative);
            exit;
        }

        // Security check - ensure file is within author's directory
        if (!$realBasePath || !$realFileDir || strpos($realFileDir, $realBasePath) !== 0) {
            http_response_code(403);
            echo "Access Denied: File path outside allowed author directory.";
            exit;
        }

        // Determine MIME type
        $mimeType = 'application/octet-stream';
        $extension = strtolower(pathinfo($fullFilePath, PATHINFO_EXTENSION));

        $mimeTypes = [
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'pdf' => 'application/pdf',
            'odt' => 'application/odt',
            'rtf' => 'application/rtf'
        ];

        if (isset($mimeTypes[$extension])) {
            $mimeType = $mimeTypes[$extension];
        }

        // Set headers for opening (not downloading)
        header('Content-Type: ' . $mimeType);
        header('Content-Disposition: inline; filename="' . basename($fullFilePath) . '"');
        header('Content-Length: ' . filesize($fullFilePath));
        header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
        header('Pragma: public');

        // Output file content
        readfile($fullFilePath);
        exit;
    } elseif ($action === 'createHtmlZipPackage') {
        $htmlFilePath = $_POST['htmlFilePath'] ?? '';

        // Remove any leading area segment from the path (same fix as other actions)
        if ($htmlFilePath) {
            $htmlFilePath = str_replace($area_segment, "", $htmlFilePath);
        }

        if (empty($htmlFilePath)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'HTML file path not provided']);
            exit;
        }

        // Check for Author mode and use appropriate base directory
        $isAuthorMode = hoaIsAuthorMode();

        if ($isAuthorMode) {
            // Author mode: use authorfiles directory
            $author_ID = $_SESSION['author_id'] ?? '';
            if (empty($author_ID)) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Author ID not found in session']);
                exit;
            }
            $fullHtmlPath = $path_authorfiles . $author_ID . "/templates/" . validatePath($htmlFilePath);
        } else {
            // Normal mode: use regular user documents directory
            $fullHtmlPath = $rel_pages_base_dir . validatePath($htmlFilePath);
        }
        $htmlDirPath = dirname($fullHtmlPath);
        $htmlFileName = basename($fullHtmlPath);
        $fileNameWithoutExt = pathinfo($htmlFileName, PATHINFO_FILENAME);

        // Check if images folder exists
        $imagesFolderPath = $htmlDirPath . '/images-md';
        $hasImagesFolder = is_dir($imagesFolderPath);

        // Create a temporary directory for the zip package
        $tempDir = $rel_pages_base_dir . '/temp_package/' . uniqid('html_pkg_');
        if (!is_dir($tempDir)) {
            mkdir($tempDir, 0777, true);
        }

        // Create a subdirectory with the HTML file name
        $packageDir = $tempDir . '/' . $fileNameWithoutExt;
        mkdir($packageDir, 0777);

        // Copy the HTML file
        copy($fullHtmlPath, $packageDir . '/' . $htmlFileName);

        // Copy the images folder if it exists
        if ($hasImagesFolder) {
            copyDirectory($imagesFolderPath, $packageDir . '/images-md');
        }

        // Copy the css-md folder if it exists
        $cssFolderPath = $htmlDirPath . '/css-md';
        if (is_dir($cssFolderPath)) {
            copyDirectory($cssFolderPath, $packageDir . '/css-md');
        }

        // Include only support folders referenced by this HTML document.
        $packageHtml = file_get_contents($fullHtmlPath);
        if ($packageHtml === false) throw new RuntimeException('Cannot read HTML package dependencies.');
        $packageHtml = rawurldecode(html_entity_decode($packageHtml, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $dirContents = scandir($htmlDirPath);
        foreach ($dirContents as $item) {
            if ($item === '.' || $item === '..') continue;

            $itemPath = $htmlDirPath . '/' . $item;
            if (is_dir($itemPath) && \HOAKit\HtmlSupportAssets::isSupportFolder($item)
                && str_contains($packageHtml, $item . '/')) {
                copyDirectory($itemPath, $packageDir . '/' . $item);
                error_log("HTML ZIP: Included dependency folder: " . $item);
            }
        }

        // Create the ZIP file
        $zipFilePath = $tempDir . '/' . $fileNameWithoutExt . '.zip';
        $zip = new ZipArchive();
        if ($zip->open($zipFilePath, ZipArchive::CREATE) === TRUE) {
            // FIX: Use proper directory prefix for zip entries
            addDirToZip($zip, $packageDir, $fileNameWithoutExt);
            $zip->close();

            // Return the path to the ZIP file (relative to base dir)
            $relativeZipPath = str_replace($rel_pages_base_dir, '', $zipFilePath);
            echo json_encode([
                'success' => true,
                'zipFilePath' => $relativeZipPath,
                'message' => 'HTML package created successfully'
            ]);

            // The temp folder is removed by daily housekeeping (docs_factory/utilities/housekeeping.php)
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to create ZIP file']);
        }
        exit;
    } elseif ($action === 'checkFileSize') {
        $filePath = $_POST['filePath'] ?? '';

        if (empty($filePath)) {
            echo json_encode(['success' => false, 'error' => 'File path is required', 'size' => 0]);
            exit;
        }

        // Handle both absolute and relative paths
        $fullPath = $filePath;
        if (!file_exists($fullPath)) {
            // Try as relative path from base directory
            $fullPath = $rel_pages_base_dir . $filePath;
        }

        if (file_exists($fullPath)) {
            $fileSize = filesize($fullPath);
            echo json_encode(['success' => true, 'size' => $fileSize, 'path' => $fullPath]);
        } else {
            echo json_encode(['success' => false, 'error' => 'File not found', 'size' => 0, 'attempted_path' => $fullPath]);
        }
        exit;
    } elseif ($action === 'multiMoveFiles') {
        $filesToMove = json_decode($_POST['filesToMove'] ?? '[]', true);
        $targetPath = $_POST['targetPath'] ?? '';

        if (empty($filesToMove) || empty($targetPath)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Files to move and target path are required']);
            exit;
        }

        // Remove any leading area segment from the target path
        $targetPath = str_replace($area_segment, "", $targetPath);
        $targetPath = validatePath($targetPath);

        $results = [];
        $errors = [];
        $successful = 0;

        foreach ($filesToMove as $filePath) {
            // Remove any leading area segment from the file path
            $filePath = str_replace($area_segment, "", $filePath);
            $filePath = validatePath($filePath);

            $sourcePath = $rel_pages_base_dir . $filePath;
            $fileName = basename($filePath);
            $targetFilePath = $rel_pages_base_dir . $targetPath . $fileName;

            // Check if source exists
            if (!file_exists($sourcePath)) {
                $errors[] = "Source file not found: $fileName";
                continue;
            }

            // Check if target already exists
            if (file_exists($targetFilePath)) {
                $errors[] = "Target already exists: $fileName";
                continue;
            }

            // Perform the move
            if (rename($sourcePath, $targetFilePath)) {
                $results[] = "Successfully moved: $fileName";
                $successful++;
            } else {
                $errors[] = "Failed to move: $fileName";
            }
        }

        if ($successful > 0) {
            $message = "Successfully moved $successful file(s)";
            if (!empty($errors)) {
                $message .= ". Errors: " . implode(', ', $errors);
            }
            echo json_encode(['success' => true, 'message' => $message, 'results' => $results, 'errors' => $errors]);
        } else {
            echo json_encode(['success' => false, 'error' => 'No files were moved successfully. Errors: ' . implode(', ', $errors)]);
        }
        exit;
    } elseif ($action === 'duplicateDirectory') {
        // Duplicate a directory and all its contents
        $sourcePath = $_POST['sourcePath'] ?? null;
        $newName = $_POST['newName'] ?? null;

        header('Content-Type: application/json');

        if (!$assn_ID || !$sourcePath || !$newName) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Missing parameters for directory duplication']);
            exit;
        }

        // Validate and sanitize paths
        $sourcePath = str_replace($area_segment, "", $sourcePath);
        $sourcePath = validatePath($sourcePath);
        $newName = validatePath(basename($newName)); // Ensure it's just a name, not a path

        if (!$sourcePath || !$newName || $sourcePath === $newName) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Invalid source path or new directory name']);
            exit;
        }

        // Build full paths
        $fullSourcePath = rtrim($rel_pages_base_dir . $sourcePath, '/');
        $parentDir = dirname($fullSourcePath);
        $fullNewPath = $parentDir . '/' . $newName;

        // Security checks
        $realBasePath = realpath($rel_pages_base_dir);
        $realSourcePath = realpath($fullSourcePath);
        $realParentPath = realpath($parentDir);

        if (
            !$realBasePath || !$realSourcePath || !$realParentPath ||
            strpos($realSourcePath, $realBasePath) !== 0 ||
            strpos($realParentPath, $realBasePath) !== 0
        ) {
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'Access denied: Invalid directory paths']);
            exit;
        }

        // Check source exists and is a directory
        if (!is_dir($fullSourcePath)) {
            http_response_code(404);
            echo json_encode(['success' => false, 'error' => 'Source directory not found']);
            exit;
        }

        // Check target doesn't already exist
        if (file_exists($fullNewPath)) {
            http_response_code(409);
            echo json_encode(['success' => false, 'error' => 'A directory with that name already exists']);
            exit;
        }

        // Duplicate the directory recursively
        if (duplicateDirectoryRecursive($fullSourcePath, $fullNewPath)) {
            echo json_encode(['success' => true, 'message' => 'Directory duplicated successfully']);
        } else {
            http_response_code(500);
            echo json_encode(['success' => false, 'error' => 'Failed to duplicate directory']);
        }
        exit;
    } elseif ($action === 'downloadDirectory') {
        // Create a ZIP file of directory contents for download
        $dirPath = $_POST['dirPath'] ?? null;

        header('Content-Type: application/json');

        if (!$assn_ID || !$dirPath) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Missing parameters for directory download']);
            exit;
        }

        // Validate and sanitize path
        $dirPath = str_replace($area_segment, "", $dirPath);
        $dirPath = validatePath($dirPath);

        if (!$dirPath) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Invalid directory path']);
            exit;
        }

        // Build full path
        $fullDirPath = rtrim($rel_pages_base_dir . $dirPath, '/');

        // Security check
        $realBasePath = realpath($rel_pages_base_dir);
        $realDirPath = realpath($fullDirPath);

        if (!$realBasePath || !$realDirPath || strpos($realDirPath, $realBasePath) !== 0) {
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'Access denied: Invalid directory path']);
            exit;
        }

        // Check directory exists
        if (!is_dir($fullDirPath)) {
            http_response_code(404);
            echo json_encode(['success' => false, 'error' => 'Directory not found']);
            exit;
        }

        // Create ZIP file
        $dirName = basename($fullDirPath);
        $zipFileName = $dirName . '_' . date('Y-m-d_H-i-s') . '.zip';
        $tempZipPath = sys_get_temp_dir() . '/' . $zipFileName;

        if (createDirectoryZip($fullDirPath, $tempZipPath)) {
            // Move to a web-accessible location
            $webZipDir = $rel_pages_base_dir . 'temp_downloads/';
            if (!is_dir($webZipDir)) {
                mkdir($webZipDir, 0755, true);
            }

            $webZipPath = $webZipDir . $zipFileName;
            if (rename($tempZipPath, $webZipPath)) {
                // Return the web URL for download
                $downloadUrl = str_replace($_SERVER['DOCUMENT_ROOT'], '', $webZipPath);
                echo json_encode([
                    'success' => true,
                    'zipFile' => $downloadUrl,
                    'message' => 'Directory ZIP created successfully'
                ]);
            } else {
                http_response_code(500);
                echo json_encode(['success' => false, 'error' => 'Failed to prepare ZIP for download']);
            }
        } else {
            http_response_code(500);
            echo json_encode(['success' => false, 'error' => 'Failed to create ZIP file']);
        }
        exit;
    } elseif ($action === 'directoryExists') {
        // Check if a directory exists
        $dirPath = $_POST['dirPath'] ?? null;

        header('Content-Type: application/json');

        if (!$assn_ID || !$dirPath) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Missing parameters']);
            exit;
        }

        // Validate and sanitize path
        $dirPath = str_replace($area_segment, "", $dirPath);
        $dirPath = validatePath($dirPath);

        if (!$dirPath) {
            echo json_encode(['exists' => false]);
            exit;
        }

        $fullDirPath = rtrim($rel_pages_base_dir . $dirPath, '/');

        // Security check
        $realBasePath = realpath($rel_pages_base_dir);
        if ($realBasePath && strpos($fullDirPath, $realBasePath) === 0) {
            echo json_encode(['exists' => is_dir($fullDirPath)]);
        } else {
            echo json_encode(['exists' => false]);
        }
        exit;
    } elseif ($action === 'convertWordXmlToFieldCodes') {
        // Step 1: Extract field codes from Word XML (instruction areas only)
        $xmlContent = $_POST['xmlContent'] ?? '';
        $sessionId = $_POST['sessionId'] ?? null;

        if (empty($xmlContent)) {
            echo json_encode(['success' => false, 'error' => 'No XML content provided']);
            exit;
        }

        $result = convertWordXmlToFieldCodes($xmlContent, $sessionId, $_POST['numberingXml'] ?? '', $_POST['stylesXml'] ?? '');
        echo json_encode($result);
        exit;
    } elseif ($action === 'convertFieldCodesToMarkdownTemplate') {
        // Step 2: Convert field codes to JavaScript template literals
        $markdownContent = $_POST['markdownContent'] ?? '';
        $sessionId = $_POST['sessionId'] ?? null;

        if (empty($markdownContent)) {
            echo json_encode(['success' => false, 'error' => 'No markdown content provided']);
            exit;
        }

        $result = convertFieldCodesToMarkdownTemplate($markdownContent, $sessionId);
        echo json_encode($result);
        exit;
    } elseif ($action === 'getUserInfo') {
        // Get user information from the database for autofill functionality

        // Check if user is logged in
        if (!isset($_SESSION['login']) || !$_SESSION['login']) {
            echo json_encode([
                'success' => false,
                'message' => 'User not logged in',
                'data' => null
            ]);
            exit;
        }

        try {
            // Include database connection
            include_once(APP_ROOT . '/hoa_kit_db.php');

            // Get user email from session
            $userEmail = $_SESSION['user_email'] ?? '';

            if (empty($userEmail)) {
                echo json_encode([
                    'success' => false,
                    'message' => 'No user email in session',
                    'data' => null
                ]);
                exit;
            }

            // Query user_info table for user details
            $userInfo = \HOAKit\Db::fetchOne(
                "SELECT name_first, name_last, prefix, suffix, position, organization, email_author, phone, address1, address2, city, state, zip FROM user_info WHERE email_author = ?",
                [$userEmail]
            );

            if ($userInfo !== null) {
                echo json_encode([
                    'success' => true,
                    'message' => 'User info retrieved successfully',
                    'data' => $userInfo
                ]);
            } else {
                echo json_encode([
                    'success' => false,
                    'message' => 'User not found in database',
                    'data' => null
                ]);
            }
        } catch (Exception $e) {
            error_log("Error getting user info: " . $e->getMessage());
            echo json_encode([
                'success' => false,
                'message' => 'Database error: ' . $e->getMessage(),
                'data' => null
            ]);
        }
        exit;
    } elseif ($action === 'checkPackageExists') {
        // Check if a package zip file exists for the given template
        header('Content-Type: application/json');

        $author_id = $_POST['author_id'] ?? '';
        $template_folder = $_POST['template_folder'] ?? '';
        $zip_name = $_POST['zip_name'] ?? '';

        if (empty($author_id) || empty($template_folder) || empty($zip_name)) {
            echo json_encode([
                'success' => false,
                'exists' => false,
                'message' => 'Missing required parameters: author_id, template_folder, or zip_name'
            ]);
            exit;
        }

        try {
            // Get templates base path
            $templatesBasePath = getFileOperationBasePath($author_id, 'author');

            // Construct expected zip file path: {templates_base}/{template_folder}/{zip_name}
            $zipFilePath = $templatesBasePath . $template_folder . '/' . $zip_name;

            // Check if the zip file exists
            $exists = file_exists($zipFilePath);

            echo json_encode([
                'success' => true,
                'exists' => $exists,
                'zip_path' => $zipFilePath,
                'message' => $exists ? 'Package zip file found' : 'Package zip file not found'
            ]);
        } catch (Exception $e) {
            error_log("Error checking package existence: " . $e->getMessage());
            echo json_encode([
                'success' => false,
                'exists' => false,
                'message' => 'Error checking package: ' . $e->getMessage()
            ]);
        }
        exit;
    } elseif ($action === 'packageTemplate') {
        // Package template for publication after successful test conversion
        $author_id = $_POST['author_id'] ?? '';
        $template_folder = $_POST['template_folder'] ?? '';
        $markdown_file = $_POST['markdown_file'] ?? '';

        if (empty($author_id) || empty($template_folder) || empty($markdown_file)) {
            echo json_encode([
                'success' => false,
                'message' => 'Missing required parameters: author_id, template_folder, or markdown_file'
            ]);
            exit;
        }

        // Call the packaging function
        try {
            // Clear any output buffer to prevent PHP warnings/errors from corrupting JSON
            if (ob_get_level()) {
                ob_clean();
            }

            // Set JSON content type
            header('Content-Type: application/json');

            $result = packageTemplateForPublication($author_id, $template_folder, $markdown_file);

            // Log for debugging
            error_log("Packaging result: " . json_encode($result));

            echo json_encode($result);
            exit;
        } catch (Exception $e) {
            error_log("Package template exception: " . $e->getMessage());
            echo json_encode([
                'success' => false,
                'message' => 'Packaging error: ' . $e->getMessage()
            ]);
            exit;
        }
    } else {
        http_response_code(400);
        //echo "Invalid action requested from " . $path_file_utils . ".";
    }
}

/**
 * Get the current user's author ID for author mode operations.
 * Returns the author_id that was set during login from the database.
 * @return string|null The author ID or null if not available
 */
function getCurrentAuthorID()
{
    // Check if we have author_id in session (set during login from database)
    if (!isset($_SESSION['author_id']) || empty($_SESSION['author_id'])) {
        error_log('getCurrentAuthorID: User must be a registered author to access author mode features.');
        return null;
    }

    $author_id = $_SESSION['author_id'];
    return $author_id;
}

/**
 * Resolve governing-doc retention months from config.
 * 0 disables retention purging.
 */
function getGoverningDocsRetentionMonths(): int
{
    global $governing_suggestions_config;

    if (hoaIsAuthorMode()) {
        return 0;
    }

    $months = (int)($governing_suggestions_config['retention_months'] ?? 0);
    return max(0, $months);
}

/**
 * Resolve user-facing retention warning message.
 */
function getGoverningDocsRetentionWarningMessage(): string
{
    global $governing_suggestions_config;

    $fallback = 'Your previously uploaded CC&Rs/Bylaws files were removed after the retention period. Please upload them again if you want AI-assisted profile completion from governing documents.';
    $msg = trim((string)($governing_suggestions_config['retention_warning_message'] ?? ''));
    return $msg !== '' ? $msg : $fallback;
}

/**
 * Association-scoped storage root that sits above documents/templates.
 */
function getAssociationStorageRootFromDocumentsBase(string $relPagesBaseDir): string
{
    $trimmed = rtrim($relPagesBaseDir, '/');
    $leaf = basename($trimmed);
    if ($leaf === 'documents' || $leaf === 'templates') {
        return dirname($trimmed) . '/';
    }
    return $trimmed . '/';
}

/**
 * Current governing-document directory (association-scoped, not documents-scoped).
 */
function getGoverningDocsDirectoryPath(string $relPagesBaseDir): string
{
    return getAssociationStorageRootFromDocumentsBase($relPagesBaseDir) . 'governing_docs/';
}

/**
 * Legacy governing-document directory used before association-scoped storage.
 */
function getLegacyGoverningDocsDirectoryPath(string $relPagesBaseDir): string
{
    return rtrim($relPagesBaseDir, '/') . '/governing_docs/';
}

/**
 * Move existing governing docs from documents/governing_docs to the new
 * association-level governing_docs directory.
 */
function migrateLegacyGoverningDocsStorage(string $relPagesBaseDir): void
{
    $legacyDir = getLegacyGoverningDocsDirectoryPath($relPagesBaseDir);
    $currentDir = getGoverningDocsDirectoryPath($relPagesBaseDir);

    $legacyReal = realpath($legacyDir);
    $currentReal = realpath($currentDir);
    if ($legacyReal !== false && $currentReal !== false && $legacyReal === $currentReal) {
        return;
    }

    if (!is_dir($legacyDir)) {
        migrateLegacyGoverningDocsRetentionMarker($relPagesBaseDir);
        return;
    }

    if (!is_dir($currentDir) && !@mkdir($currentDir, 0777, true)) {
        return;
    }

    foreach (new DirectoryIterator($legacyDir) as $entry) {
        if ($entry->isDot()) {
            continue;
        }

        $source = $entry->getPathname();
        $target = rtrim($currentDir, '/') . '/' . $entry->getFilename();
        if (file_exists($target)) {
            continue;
        }
        @rename($source, $target);
    }

    $remainingEntries = @scandir($legacyDir) ?: [];
    $remainingEntries = array_values(array_diff($remainingEntries, ['.', '..']));
    if (empty($remainingEntries)) {
        @rmdir($legacyDir);
    }

    migrateLegacyGoverningDocsRetentionMarker($relPagesBaseDir);
}

/**
 * Support older retention markers written under documents/.
 */
function migrateLegacyGoverningDocsRetentionMarker(string $relPagesBaseDir): void
{
    $currentMarker = getGoverningDocsRetentionMarkerPath($relPagesBaseDir);
    $legacyMarker = getLegacyGoverningDocsRetentionMarkerPath($relPagesBaseDir);

    if (!is_file($legacyMarker)) {
        return;
    }

    if (!is_file($currentMarker)) {
        @rename($legacyMarker, $currentMarker);
        return;
    }

    @unlink($legacyMarker);
}

/**
 * Legacy retention marker path used before association-scoped storage.
 */
function getLegacyGoverningDocsRetentionMarkerPath(string $relPagesBaseDir): string
{
    return rtrim($relPagesBaseDir, '/') . '/.governing_docs_retention.json';
}

/**
 * Marker file used to persist retention-expiration warnings until a new
 * governing-doc upload occurs.
 */
function getGoverningDocsRetentionMarkerPath(string $relPagesBaseDir): string
{
    return getAssociationStorageRootFromDocumentsBase($relPagesBaseDir) . '.governing_docs_retention.json';
}

/**
 * Resolve a governing-document path against current storage, with legacy
 * fallback for previously uploaded files.
 */
function resolveGoverningDocumentFullPath(string $relPagesBaseDir, string $relativeDocPath): string
{
    $normalized = trim(str_replace('\\', '/', $relativeDocPath), '/');
    if ($normalized === '') {
        return '';
    }

    if ($normalized === 'governing_docs' || strpos($normalized, 'governing_docs/') === 0) {
        migrateLegacyGoverningDocsStorage($relPagesBaseDir);
        $subPath = ltrim(substr($normalized, strlen('governing_docs')), '/');
        if ($subPath === '') {
            return getGoverningDocsDirectoryPath($relPagesBaseDir);
        }

        $currentPath = getGoverningDocsDirectoryPath($relPagesBaseDir) . $subPath;
        if (is_file($currentPath)) {
            return $currentPath;
        }

        $legacyPath = getLegacyGoverningDocsDirectoryPath($relPagesBaseDir) . $subPath;
        if (is_file($legacyPath)) {
            return $legacyPath;
        }

        return $currentPath;
    }

    return rtrim($relPagesBaseDir, '/') . '/' . $normalized;
}

/**
 * Governing source files users upload for AI extraction.
 */
function isGoverningPrimaryDocFilename(string $filename): bool
{
    $ext = strtolower((string)pathinfo($filename, PATHINFO_EXTENSION));
    return in_array($ext, ['pdf', 'docx', 'doc', 'rtf', 'txt'], true);
}

/**
 * The saved statute check for the Attorney Report, without calling the AI: which groups have a result that still answers
 * for these documents and this law, which are missing, and the findings merged by passage.
 */
function buildAttorneyAdvisory(array $law, \HOAKit\GoverningDocumentHealthService $health, string $associationRoot, string $associationType): array
{
    global $source_discovery_policy;
    $loaded = $health->currentDocuments();
    $textDue = \HOAKit\LawChangeDates::next((int)strtotime(\HOAKit\GoverningDocumentAdvisoryService::textCheckedOn($law)),
        (array)($source_discovery_policy['law_change_recheck_dates'] ?? []));
    $advisory = ['can_run' => $loaded['documents'] && !$loaded['unavailable'], 'provider' => ucfirst(getConfiguredAiProvider()),
        'groups' => [], 'findings' => [], 'sources' => [],
        // A date on which laws commonly change has passed since the statute text was checked.
        'law_may_have_changed_on' => $textDue <= time() ? date('Y-m-d', $textDue) : ''];
    $reviews = [];
    foreach ($law['groups'] as $key => $group) {
        $saved = $advisory['can_run']
            ? \HOAKit\GoverningDocumentAdvisoryService::savedResult($associationRoot, $key, $group, $loaded['documents'], $associationType) : null;
        $advisory['groups'][] = [
            'key' => $key,
            'label' => (string)$group['label'],
            'reviewed_at' => $saved['reviewed_at'] ?? '',
            'sections' => (object)($saved['sections'] ?? []),
            'not_applicable' => $saved['sections_not_applicable'] ?? [],
        ];
        if ($saved !== null) {
            $reviews[$key] = $saved;
        }
        foreach ($group['sections'] as $section) {
            $advisory['sources'][$section['citation']] = ['url' => $section['source_url'], 'checked' => $section['source_checked']];
        }
    }
    $advisory['findings'] = \HOAKit\GoverningDocumentAdvisoryService::mergeFindings($reviews, $loaded['documents']);
    $names = array_column($loaded['documents'], 'name');
    $advisory['document_labels'] = (object)array_combine($names, array_map([\HOAKit\GoverningDocumentHealthService::class, 'documentLabel'], $names));
    return $advisory;
}

/**
 * Purge expired governing docs and their .analysis.json sidecars.
 */
function runGoverningDocsRetentionPurge(string $relPagesBaseDir, string $govDirRelative = 'governing_docs/'): array
{
    migrateLegacyGoverningDocsStorage($relPagesBaseDir);

    $months = getGoverningDocsRetentionMonths();
    $result = [
        'retention_months' => $months,
        'retention_enabled' => $months > 0,
        'purged_count' => 0,
        'purged_files' => [],
        'cutoff_iso' => null,
    ];

    if ($months <= 0) {
        return $result;
    }

    $normalizedRelative = trim(str_replace('\\', '/', $govDirRelative), '/');
    if ($normalizedRelative === '') {
        $normalizedRelative = 'governing_docs';
    }

    if ($normalizedRelative === 'governing_docs') {
        $govDirFullPath = getGoverningDocsDirectoryPath($relPagesBaseDir);
    } else {
        $govDirFullPath = rtrim($relPagesBaseDir, '/') . '/' . $normalizedRelative;
    }
    if (!is_dir($govDirFullPath)) {
        return $result;
    }

    $cutoffTs = strtotime('-' . $months . ' months');
    if ($cutoffTs === false) {
        return $result;
    }
    $result['cutoff_iso'] = date('c', $cutoffTs);

    $purgedFiles = [];
    $purgedDocCount = 0;

    $iterator = new DirectoryIterator($govDirFullPath);
    foreach ($iterator as $entry) {
        if ($entry->isDot() || !$entry->isFile()) {
            continue;
        }

        $filename = $entry->getFilename();
        if (!isGoverningPrimaryDocFilename($filename)) {
            continue;
        }

        $mtime = $entry->getMTime();
        if ($mtime === false || $mtime >= $cutoffTs) {
            continue;
        }

        $fullPath = $entry->getPathname();
        if (@unlink($fullPath)) {
            $purgedDocCount++;
            $purgedFiles[] = $filename;

            $analysisPath = dirname($fullPath) . '/' . pathinfo($fullPath, PATHINFO_FILENAME) . '.analysis.json';
            if (is_file($analysisPath)) {
                @unlink($analysisPath);
            }
        }
    }

    $result['purged_count'] = $purgedDocCount;
    $result['purged_files'] = $purgedFiles;

    if ($purgedDocCount > 0) {
        \HOAKit\GoverningDocumentAdvisoryService::forgetResults(dirname($govDirFullPath));
        $marker = [
            'purged_at' => date('c'),
            'purged_count' => $purgedDocCount,
            'purged_files' => $purgedFiles,
            'retention_months' => $months,
        ];
        @file_put_contents(
            getGoverningDocsRetentionMarkerPath($relPagesBaseDir),
            json_encode($marker, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
        );
    }

    return $result;
}

/**
 * Return retention status and re-upload warning context for profile UI.
 */
function getGoverningDocsRetentionStatus(string $relPagesBaseDir, string $govDirRelative = 'governing_docs/', array $purgeResult = []): array
{
    migrateLegacyGoverningDocsStorage($relPagesBaseDir);

    $months = getGoverningDocsRetentionMonths();
    $normalizedRelative = trim(str_replace('\\', '/', $govDirRelative), '/');
    if ($normalizedRelative === '') {
        $normalizedRelative = 'governing_docs';
    }

    if ($normalizedRelative === 'governing_docs') {
        $govDirFullPath = getGoverningDocsDirectoryPath($relPagesBaseDir);
    } else {
        $govDirFullPath = rtrim($relPagesBaseDir, '/') . '/' . $normalizedRelative;
    }
    $activeDocCount = 0;
    if (is_dir($govDirFullPath)) {
        foreach (new DirectoryIterator($govDirFullPath) as $entry) {
            if ($entry->isDot() || !$entry->isFile()) {
                continue;
            }
            if (isGoverningPrimaryDocFilename($entry->getFilename())) {
                $activeDocCount++;
            }
        }
    }

    $markerPath = getGoverningDocsRetentionMarkerPath($relPagesBaseDir);
    $marker = null;
    if (is_file($markerPath)) {
        $decoded = json_decode((string)file_get_contents($markerPath), true);
        if (is_array($decoded)) {
            $marker = $decoded;
        }
    }

    if ($activeDocCount > 0 && is_file($markerPath)) {
        @unlink($markerPath);
        $marker = null;
    }

    $requiresReupload =
        $months > 0 &&
        $activeDocCount === 0 &&
        is_array($marker) &&
        ((int)($marker['purged_count'] ?? 0) > 0);

    $warningMessage = $requiresReupload ? getGoverningDocsRetentionWarningMessage() : '';

    return [
        'retention_months' => $months,
        'retention_enabled' => $months > 0,
        'active_governing_docs' => $activeDocCount,
        'requires_reupload' => $requiresReupload,
        'warning_message' => $warningMessage,
        'last_retention_purge' => $marker,
        'purge_result' => $purgeResult,
    ];
}

/**
 * Extract normalized text from an uploaded governing document.
 * Supports txt/rtf/docx/pdf with best-effort extraction.
 */
function extractGoverningDocumentText(string $fullPath): array
{
    $ext = strtolower(pathinfo($fullPath, PATHINFO_EXTENSION));
    $warnings = [];
    $extractor = 'plain';
    $text = '';

    if ($ext === 'txt' || $ext === 'md' || $ext === 'markdown') {
        $extractor = 'text';
        $text = (string)file_get_contents($fullPath);
    } elseif ($ext === 'rtf') {
        $extractor = 'rtf';
        $raw = (string)file_get_contents($fullPath);
        $raw = preg_replace('/\\\\par[d]?\b/i', "\n", $raw);
        $raw = preg_replace('/\\\\[a-z]+-?\d*\s?/i', ' ', $raw);
        $raw = str_replace(['{', '}'], ' ', $raw);
        $text = html_entity_decode(strip_tags($raw));
    } elseif ($ext === 'docx') {
        $extractor = 'docx';
        if (class_exists('ZipArchive')) {
            $zip = new ZipArchive();
            if ($zip->open($fullPath) === true) {
                $xml = $zip->getFromName('word/document.xml');
                $zip->close();
                if ($xml !== false) {
                    $xml = str_replace('</w:p>', "\n", $xml);
                    $text = html_entity_decode(strip_tags($xml));
                } else {
                    $warnings[] = 'DOCX parsed but word/document.xml not found.';
                }
            } else {
                $warnings[] = 'DOCX extraction failed to open archive.';
            }
        } else {
            $warnings[] = 'DOCX extraction unavailable: ZipArchive not enabled.';
        }
    } elseif ($ext === 'pdf') {
        $extractor = 'pdf';
        $pdftotext = trim((string)shell_exec('command -v pdftotext 2>/dev/null'));
        if ($pdftotext !== '') {
            $tmpOut = tempnam(sys_get_temp_dir(), 'govpdf_');
            $cmd = escapeshellcmd($pdftotext) . ' -layout ' . escapeshellarg($fullPath) . ' ' . escapeshellarg($tmpOut);
            shell_exec($cmd . ' 2>/dev/null');
            $text = (string)@file_get_contents($tmpOut);
            @unlink($tmpOut);
        } else {
            $gsBin = trim((string)shell_exec('command -v gs 2>/dev/null'));
            if ($gsBin !== '') {
                $tmpOut = tempnam(sys_get_temp_dir(), 'govpdf_');
                $cmd = escapeshellcmd($gsBin) . ' -q -dBATCH -dNOPAUSE -sDEVICE=txtwrite -sOutputFile=' . escapeshellarg($tmpOut) . ' ' . escapeshellarg($fullPath);
                shell_exec($cmd . ' 2>/dev/null');
                $text = (string)@file_get_contents($tmpOut);
                @unlink($tmpOut);
                if (trim($text) === '') {
                    $warnings[] = 'PDF extraction via Ghostscript produced no text.';
                }
            } else {
                $warnings[] = 'PDF extraction unavailable: pdftotext and Ghostscript not installed.';
            }
        }
    } else {
        $warnings[] = 'Unsupported extraction format: ' . $ext;
    }

    $text = preg_replace('/\r\n|\r/', "\n", (string)$text);
    $text = preg_replace('/[ \t]+/', ' ', $text);
    $text = preg_replace('/\n{3,}/', "\n\n", $text);
    $text = trim((string)$text);

    return [
        'text' => $text,
        'extractor' => $extractor,
        'warnings' => $warnings
    ];
}

/**
 * Split extracted text into manageable chunks for downstream AI processing.
 */
function chunkTextForGoverningDocs(string $text, int $chunkSize = 1500, int $maxChunks = 40): array
{
    if ($text === '') {
        return [];
    }

    $chunks = [];
    $offset = 0;
    $length = strlen($text);
    $index = 0;

    while ($offset < $length && $index < $maxChunks) {
        $slice = substr($text, $offset, $chunkSize);
        if ($slice === false || $slice === '') {
            break;
        }

        $chunks[] = [
            'chunk_id' => $index + 1,
            'start_offset' => $offset,
            'end_offset' => $offset + strlen($slice),
            'text' => trim($slice)
        ];

        $offset += strlen($slice);
        $index++;
    }

    return $chunks;
}

/**
 * Canonical list of profile fields the governing-document extractors may populate.
 * Shared by the AI extractor and the formfields enrichment pass.
 */
function governingExtractionAllowedFields(): array
{
    return [
        'docs_name',
        'docs_abbrev',
        'num_directors',
        'yrs_dir_term',
        'month_annual_meeting',
        'month_fiscal_start',
        'yr_built',
        'yr_assn',
        'has_seal',
        'arc_name',
        'arc_abbrev',
        'arc_article',
        'num_homes',
        'assn_type',
        'dwelling_type',
        'formal_name',
        'assn_name',
        'address1',
        'city',
        'state_abbr',
        'zip',
        'country',
        'incorporated'
    ];
}

/**
 * Normalize a string for tolerant comparison (lowercase, alphanumeric only).
 */
function normalizeForMatch(string $value): string
{
    return preg_replace('/[^a-z0-9]+/', '', strtolower(trim($value)));
}

/**
 * Enrich extracted suggestions using structured knowledge in formfields.json.
 *
 * Two deterministic passes that benefit BOTH the regex and AI extractors:
 *   1. Canonicalization: when an extracted value genuinely matches one of a
 *      field's common option values, snap it to that exact option key (e.g.,
 *      "Condominium" -> "Condominium Development") so it aligns with the form's
 *      dropdown when applied. Options are treated as common values, NOT a closed
 *      allow-list: values that do not clearly match an option are left exactly
 *      as extracted (the document's actual value wins).
 *   2. Related-field auto-fill: when a field's selected option declares
 *      auto_fills in formfields.json, derive the related field values (e.g.,
 *      assn_type "Condominium Development" implies dwelling_type "unit",
 *      docs_name "Declaration of Condominium", docs_abbrev "Declaration").
 *      Derived values are only added when the related field is not already
 *      present (respecting the form's overwrite:false intent).
 *
 * The 'setup' section is ignored. Unknown/unmatched values are left untouched.
 *
 * @param array $suggestions Merged suggestion rows.
 * @return array Suggestions with canonicalized values plus any derived rows.
 */
function enrichSuggestionsFromFormfields(array $suggestions): array
{
    $formFieldsPath = __DIR__ . '/../formfields.json';
    if (!is_file($formFieldsPath)) {
        return $suggestions;
    }
    $json = json_decode((string)file_get_contents($formFieldsPath), true);
    if (!is_array($json)) {
        return $suggestions;
    }

    $allowed = array_flip(governingExtractionAllowedFields());
    $metaKeys = ['_select_column', '_record_column', 'option_labels', 'depends_on'];
    // Trailing words that may be omitted in source text but appear in the option key.
    $fillerSuffixes = ['development', 'association'];

    $optionKeysByField = []; // field => [canonical option key, ...]
    $autoFillRules = [];     // field => [normalizedOptionKey => [[dest_field, value], ...]]

    foreach ($json as $sectionKey => $section) {
        if ($sectionKey === 'setup' || !is_array($section)) {
            continue;
        }
        foreach ($section as $fieldKey => $def) {
            if (!is_array($def) || !isset($allowed[$fieldKey])) {
                continue;
            }
            if (!isset($def['options']) || !is_array($def['options'])) {
                continue;
            }
            // Skip parent-grouped fields (e.g., state_abbr depends_on country):
            // their options are nested by parent value, not a flat value list,
            // so flat canonicalization/auto-fill would mishandle them.
            if (isset($def['depends_on'])) {
                continue;
            }
            $opts = $def['options'];

            // List-style options: simple value examples, no auto_fills.
            if (array_is_list($opts)) {
                foreach ($opts as $o) {
                    if (is_string($o) && $o !== '') {
                        $optionKeysByField[$fieldKey][] = $o;
                    }
                }
                continue;
            }

            // Object-style options: keys are canonical values; may carry auto_fills.
            $labels = (isset($opts['option_labels']) && is_array($opts['option_labels']))
                ? array_values($opts['option_labels'])
                : [];
            foreach ($opts as $optKey => $optVal) {
                if (in_array($optKey, $metaKeys, true) || !is_string($optKey) || $optKey === '') {
                    continue;
                }
                $optionKeysByField[$fieldKey][] = $optKey;

                if (is_array($optVal) && isset($optVal['auto_fills']) && is_array($optVal['auto_fills'])) {
                    $rules = [];
                    foreach ($optVal['auto_fills'] as $af) {
                        $dest = $af['dest_field'] ?? null;
                        $srcCol = $af['source_column'] ?? null;
                        if (!is_string($dest) || $dest === $fieldKey || !isset($allowed[$dest])) {
                            continue;
                        }
                        // source_column is 1-based against option_labels.
                        $idx = is_numeric($srcCol) ? ((int)$srcCol - 1) : -1;
                        if ($idx < 0 || !isset($labels[$idx]) || !is_string($labels[$idx]) || $labels[$idx] === '') {
                            continue;
                        }
                        $rules[] = [$dest, (string)$labels[$idx]];
                    }
                    if (!empty($rules)) {
                        $autoFillRules[$fieldKey][normalizeForMatch($optKey)] = $rules;
                    }
                }
            }
        }
    }

    // Pass 1: canonicalize values to known option keys.
    foreach ($suggestions as &$s) {
        $field = (string)($s['field'] ?? '');
        if ($field === '' || empty($optionKeysByField[$field])) {
            continue;
        }
        $val = $s['value'] ?? null;
        if (!is_string($val) || $val === '') {
            continue;
        }
        $nVal = normalizeForMatch($val);
        if ($nVal === '') {
            continue;
        }

        $canonical = null;
        foreach ($optionKeysByField[$field] as $key) {
            if (normalizeForMatch($key) === $nVal) {
                $canonical = $key;
                break;
            }
        }
        if ($canonical === null) {
            // Tolerant match: option key with a trailing filler word removed.
            foreach ($optionKeysByField[$field] as $key) {
                $nKey = normalizeForMatch($key);
                foreach ($fillerSuffixes as $suf) {
                    $nSuf = normalizeForMatch($suf);
                    if ($nSuf !== '' && str_ends_with($nKey, $nSuf)) {
                        $core = substr($nKey, 0, -strlen($nSuf));
                        if ($core !== '' && $core === $nVal) {
                            $canonical = $key;
                            break 2;
                        }
                    }
                }
            }
        }
        if ($canonical !== null && $canonical !== $val) {
            $s['canonicalized_from'] = $val;
            $s['value'] = $canonical;
            $reason = trim((string)($s['reason'] ?? ''));
            $s['reason'] = trim($reason . ' (normalized to profile option "' . $canonical . '")');
        }
    }
    unset($s);

    // Index present fields (post-canonicalization) to respect overwrite:false.
    $presentFields = [];
    foreach ($suggestions as $s) {
        $f = (string)($s['field'] ?? '');
        if ($f !== '') {
            $presentFields[$f] = true;
        }
    }

    // Pass 2: derive related fields from auto_fills.
    $additions = [];
    foreach ($suggestions as $s) {
        $field = (string)($s['field'] ?? '');
        $val = $s['value'] ?? null;
        if ($field === '' || !is_string($val) || $val === '') {
            continue;
        }
        $nVal = normalizeForMatch($val);
        if (!isset($autoFillRules[$field][$nVal])) {
            continue;
        }
        $srcConf = (float)($s['confidence'] ?? 0);
        $derivedConf = max(0.5, round($srcConf - 0.05, 2));
        foreach ($autoFillRules[$field][$nVal] as [$dest, $destVal]) {
            if (isset($presentFields[$dest])) {
                continue;
            }
            $presentFields[$dest] = true;
            $additions[] = [
                'field' => $dest,
                'value' => $destVal,
                'confidence' => $derivedConf,
                'tier' => ($derivedConf >= 0.8 ? 'green' : 'yellow'),
                'source_file' => $s['source_file'] ?? '',
                'reason' => 'Derived from ' . $field . ' = "' . $val . '" via association profile field relationships.',
                'extraction_source' => 'formfields_autofill'
            ];
        }
    }

    return array_merge($suggestions, $additions);
}

/**
 * Strip template expressions ({...}, including simple nesting) from help text
 * so AI prompts receive clean, readable field descriptions.
 */
function stripTemplateExpressions(string $text): string
{
    $result = '';
    $depth = 0;
    $len = strlen($text);
    for ($i = 0; $i < $len; $i++) {
        $ch = $text[$i];
        if ($ch === '{') {
            $depth++;
            continue;
        }
        if ($ch === '}') {
            if ($depth > 0) {
                $depth--;
            }
            continue;
        }
        if ($depth === 0) {
            $result .= $ch;
        }
    }
    return trim(preg_replace('/\s+/', ' ', $result));
}

/**
 * Build per-field guidance for AI extraction from formfields.json.
 * Uses each field's hlpMsg (authoritative description), options (treated as
 * common/typical values, NOT a closed allow-list), and auto_fills (related
 * fields). The 'setup' section is ignored.
 *
 * @param array $allowedFields Field keys the AI is permitted to populate.
 * @return string Newline-delimited guidance, ordered to match $allowedFields.
 */
function loadGoverningFieldGuidance(array $allowedFields): string
{
    $formFieldsPath = __DIR__ . '/../formfields.json';
    if (!is_file($formFieldsPath)) {
        return '';
    }

    $json = json_decode((string)file_get_contents($formFieldsPath), true);
    if (!is_array($json)) {
        return '';
    }

    $metaKeys = ['_select_column', '_record_column', 'option_labels', 'depends_on'];
    $allowedLookup = array_flip($allowedFields);
    $guidanceByField = [];

    foreach ($json as $sectionKey => $section) {
        if ($sectionKey === 'setup' || !is_array($section)) {
            continue;
        }

        foreach ($section as $fieldKey => $fieldDef) {
            if (!is_array($fieldDef) || !isset($allowedLookup[$fieldKey]) || isset($guidanceByField[$fieldKey])) {
                continue;
            }

            // Description: prefer hlpMsg (stripped of template expressions).
            $desc = '';
            if (!empty($fieldDef['hlpMsg']) && is_string($fieldDef['hlpMsg'])) {
                $desc = stripTemplateExpressions($fieldDef['hlpMsg']);
            } elseif (!empty($fieldDef['placeholder']) && is_string($fieldDef['placeholder'])) {
                $desc = (string)$fieldDef['placeholder'];
            } elseif (!empty($fieldDef['label']) && is_string($fieldDef['label'])) {
                $desc = (string)$fieldDef['label'];
            }
            $desc = trim(preg_replace('/\s+/', ' ', $desc));
            if (mb_strlen($desc) > 320) {
                $desc = mb_substr($desc, 0, 317) . '...';
            }

            // Common value examples + related fields from options/auto_fills.
            // NOTE: options are treated as typical/common values, not a closed
            // allow-list. hlpMsg (the description above) is the authoritative
            // guidance; the document's actual value is preferred when it differs.
            // Skip parent-grouped fields (depends_on) whose options are nested
            // by parent value rather than a flat list (e.g., state_abbr).
            $examples = [];
            $related = [];
            if (isset($fieldDef['options']) && is_array($fieldDef['options']) && !isset($fieldDef['depends_on'])) {
                $opts = $fieldDef['options'];
                if (array_is_list($opts)) {
                    foreach ($opts as $o) {
                        if (is_string($o) && $o !== '') {
                            $examples[] = $o;
                        }
                    }
                } else {
                    foreach ($opts as $optKey => $optVal) {
                        if (in_array($optKey, $metaKeys, true) || !is_string($optKey) || $optKey === '') {
                            continue;
                        }
                        $examples[] = $optKey;
                        if (is_array($optVal) && isset($optVal['auto_fills']) && is_array($optVal['auto_fills'])) {
                            foreach ($optVal['auto_fills'] as $af) {
                                $dest = $af['dest_field'] ?? null;
                                if (is_string($dest) && $dest !== $fieldKey && isset($allowedLookup[$dest])) {
                                    $related[$dest] = true;
                                }
                            }
                        }
                    }
                }
            }
            if (count($examples) > 12) {
                $examples = array_slice($examples, 0, 12);
            }

            $line = '- ' . $fieldKey;
            if ($desc !== '') {
                $line .= ': ' . $desc;
            }
            if (!empty($examples)) {
                $line .= ' (common values: ' . implode('; ', $examples) . ')';
            }
            if (!empty($related)) {
                $line .= ' (related fields: ' . implode(', ', array_keys($related)) . ')';
            }
            $guidanceByField[$fieldKey] = $line;
        }
    }

    if (empty($guidanceByField)) {
        return '';
    }

    // Preserve allowedFields ordering.
    $lines = [];
    foreach ($allowedFields as $f) {
        if (isset($guidanceByField[$f])) {
            $lines[] = $guidanceByField[$f];
        }
    }

    return implode("\n", $lines);
}

/**
 * Deterministic fallback rules for fields that are known to be brittle in raw
 * extraction. These rules run AFTER AI extraction and only fill fields the AI
 * omitted, so AI remains primary while this section improves coverage.
 *
 * Current rules:
 * - incorporated: if corporation/incorporation cues appear near the
 *   association name (or the word "association" when a name is unavailable),
 *   set incorporated=true.
 * - arc_name: detect canonical architectural committee names when explicitly
 *   stated in the document (Architectural Control Committee / Architectural
 *   Review Committee / Architectural Committee).
 * - arc_article: if ARTICLE/SECTION <id> appears near ARCHITECTURAL
 *   COMMITTEE/ARCHITECTURAL REVIEW/ARCHITECTURAL CONTROL, return
 *   "Article <id>" or "Section <id>".
 *
 * @param string $text Governing document extracted text.
 * @param string $sourceFile Source filename for suggestion metadata.
 * @param array $existingFields Set-like map of fields already extracted.
 * @return array Fallback suggestion rows in the same shape as AI rows.
 */
function buildProblematicFieldFallbackSuggestions(string $text, string $sourceFile, array $existingFields, array $existingValues = []): array
{
    $fallback = [];

    if (!isset($existingFields['incorporated'])) {
        $incFound = false;
        $formalName = '';
        if (isset($existingValues['formal_name']) && is_string($existingValues['formal_name'])) {
            $formalName = trim((string)$existingValues['formal_name']);
        }
        $informalName = '';
        if ($formalName === '' && isset($existingValues['assn_name']) && is_string($existingValues['assn_name'])) {
            $informalName = trim((string)$existingValues['assn_name']);
        }

        if ($formalName !== '') {
            $nameRx = preg_quote($formalName, '/');
            $incFound =
                preg_match('/' . $nameRx . '[\s,]{0,50}\b(?:inc\.?|incorporated|corporation)\b/i', $text) ||
                preg_match('/\b(?:inc\.?|incorporated|corporation)\b[\s,]{0,50}' . $nameRx . '/i', $text);
        } elseif ($informalName !== '') {
            $nameRx = preg_quote($informalName, '/');
            $incFound =
                preg_match('/' . $nameRx . '[\s,]{0,50}\b(?:inc\.?|incorporated|corporation)\b/i', $text) ||
                preg_match('/\b(?:inc\.?|incorporated|corporation)\b[\s,]{0,50}' . $nameRx . '/i', $text);
        }

        if (!$incFound) {
            // Fallback when no association name was extracted: look for
            // incorporation cues near the association noun itself.
            $incFound =
                preg_match('/\bassociation\b[\s,]{0,50}\b(?:inc\.?|incorporated|corporation)\b/i', $text) ||
                preg_match('/\b(?:inc\.?|incorporated|corporation)\b[\s,]{0,50}\bassociation\b/i', $text);
        }

        if ($incFound) {
            $fallback[] = [
                'field' => 'incorporated',
                'value' => true,
                'confidence' => 0.78,
                'tier' => 'yellow',
                'source_file' => $sourceFile,
                'reason' => 'Deterministic fallback matched incorporation terms (corporation/inc./incorporated) near association naming.',
                'extraction_source' => 'fallback_rule'
            ];
            $existingFields['incorporated'] = true;
        }
    }

    if (!isset($existingFields['arc_name'])) {
        $arcName = null;
        if (preg_match('/\barchitectural\s+control\s+committee\b/i', $text)) {
            $arcName = 'Architectural Control Committee';
        } elseif (preg_match('/\barchitectural\s+review\s+committee\b/i', $text)) {
            $arcName = 'Architectural Review Committee';
        } elseif (preg_match('/\barchitectural\s+committee\b/i', $text)) {
            $arcName = 'Architectural Committee';
        }

        if ($arcName !== null) {
            $fallback[] = [
                'field' => 'arc_name',
                'value' => $arcName,
                'confidence' => 0.8,
                'tier' => 'green',
                'source_file' => $sourceFile,
                'reason' => 'Deterministic fallback matched explicit architectural committee naming in governing text.',
                'extraction_source' => 'fallback_rule'
            ];
            $existingFields['arc_name'] = true;
        }
    }

    if (!isset($existingFields['arc_article'])) {
        $match = [];
        $found =
            preg_match('/\b(article|section)\s+([0-9]{1,2}|[ivxlcdm]{1,8})\b[\s\S]{0,260}\barchitectural\s+(?:committee|review|control)\b/i', $text, $match) ||
            preg_match('/\barchitectural\s+(?:committee|review|control)\b[\s\S]{0,260}\b(article|section)\s+([0-9]{1,2}|[ivxlcdm]{1,8})\b/i', $text, $match);

        if ($found) {
            $type = ucfirst(strtolower((string)$match[1]));
            $rawId = trim((string)$match[2]);
            $id = ctype_digit($rawId) ? $rawId : strtoupper($rawId);

            $fallback[] = [
                'field' => 'arc_article',
                'value' => $type . ' ' . $id,
                'confidence' => 0.74,
                'tier' => 'yellow',
                'source_file' => $sourceFile,
                'reason' => 'Deterministic fallback matched ARTICLE/SECTION heading near architectural committee/review/control language.',
                'extraction_source' => 'fallback_rule'
            ];
        }
    }

    return $fallback;
}

/**
 * AI-assisted extraction pass for governing document suggestions.
 * Returns normalized suggestion rows compatible with frontend handling.
 */
function buildGoverningDocSuggestionsWithAI(string $text, string $sourceFile): array
{
    global $ai_api_key, $ai_model, $ai_model_strategy, $ai_api_base, $ai_timeout_secs;

    if (trim($text) === '') {
        return [];
    }

    if (!function_exists('makeConfiguredAiClient')) {
        return [];
    }

    if (empty($ai_api_key) || empty($ai_model)) {
        return [];
    }

    $allowedFields = governingExtractionAllowedFields();

    $systemLines = [
        'You extract HOA profile values from governing documents.',
        'Return ONLY JSON in this exact shape:',
        '{"suggestions":[{"field":"...","value":"...","confidence":0.0,"reason":"..."}]}',
        'Use only these field keys: ' . implode(', ', $allowedFields) . '.',
        'Confidence must be between 0 and 1.',
        'If unknown, omit the field instead of guessing.',
        'For month fields, return full month name (January..December).',
        'For has_seal, return true or false as JSON boolean.',
        'For incorporated, return true or false as JSON boolean.',
        'For numeric fields, return plain numeric string values.',
        'For arc_name, if the document explicitly names ARCHITECTURAL CONTROL COMMITTEE, ARCHITECTURAL REVIEW COMMITTEE, or ARCHITECTURAL COMMITTEE, return that exact canonical name.',
        'For arc_article, if a heading like ARTICLE/SECTION <id> appears near ARCHITECTURAL COMMITTEE, ARCHITECTURAL REVIEW, or ARCHITECTURAL CONTROL, return Article <id> or Section <id>.'
    ];

    $fieldGuidance = loadGoverningFieldGuidance($allowedFields);
    if ($fieldGuidance !== '') {
        $systemLines[] = '';
        $systemLines[] = 'Field definitions and guidance follow. The description for each field is your primary, authoritative guidance for what to extract and how to phrase it.';
        $systemLines[] = 'Any "common values" listed are typical examples only, NOT a closed list of permitted values. If the document clearly indicates a different value, return the document\'s actual value rather than forcing it to match a listed example.';
        $systemLines[] = '"Related fields" note other fields that commonly share information with this one.';
        $systemLines[] = $fieldGuidance;
    }

    $system = implode("\n", $systemLines);

    $textForModel = mb_substr($text, 0, 45000);
    $user = "Source file: " . $sourceFile . "\n\nExtract profile suggestions from:\n" . $textForModel;

    try {
        $client = makeConfiguredAiClient((string)$ai_model);

        $result = $client->createMessage(
            [['role' => 'user', 'content' => $user]],
            $system,
            1400,
            0.1
        );

        if (empty($result['ok']) || !is_array($result['response'] ?? null)) {
            return [];
        }

        $raw = \HOAKit\AI\AbstractAiClient::extractTextFromResponse($result['response'] ?? null);
        if ($raw === '') {
            return [];
        }

        $raw = preg_replace('/^```[a-zA-Z0-9_-]*\s*/', '', $raw);
        $raw = preg_replace('/\s*```\s*$/', '', (string)$raw);
        $decoded = json_decode((string)$raw, true);

        if (!is_array($decoded) || !is_array($decoded['suggestions'] ?? null)) {
            return [];
        }

        $normalized = [];
        foreach ($decoded['suggestions'] as $s) {
            $field = trim((string)($s['field'] ?? ''));
            if ($field === '' || !in_array($field, $allowedFields, true)) {
                continue;
            }

            $value = $s['value'] ?? null;
            if ($value === null || $value === '') {
                continue;
            }

            if ($field === 'has_seal' || $field === 'incorporated') {
                if (is_string($value)) {
                    $value = in_array(strtolower(trim($value)), ['true', 'yes', '1'], true);
                } else {
                    $value = (bool)$value;
                }
            }

            $confidence = (float)($s['confidence'] ?? 0);
            $confidence = max(0.0, min(1.0, $confidence));

            $normalized[] = [
                'field' => $field,
                'value' => $value,
                'confidence' => $confidence,
                'tier' => ($confidence >= 0.8 ? 'green' : 'yellow'),
                'source_file' => $sourceFile,
                'reason' => trim((string)($s['reason'] ?? 'AI extracted from governing text.')),
                'extraction_source' => 'ai'
            ];
        }

        $existingFields = [];
        $existingValues = [];
        foreach ($normalized as $row) {
            $f = (string)($row['field'] ?? '');
            if ($f !== '') {
                $existingFields[$f] = true;
                $existingValues[$f] = $row['value'] ?? null;
            }
        }

        $fallback = buildProblematicFieldFallbackSuggestions($text, $sourceFile, $existingFields, $existingValues);
        foreach ($fallback as $row) {
            $normalized[] = $row;
        }

        return $normalized;
    } catch (Throwable $e) {
        error_log('buildGoverningDocSuggestionsWithAI failed: ' . $e->getMessage());
        return [];
    }
}

/**
 * Merge regex and AI suggestions into one primary value per field, with the
 * losing candidate retained as a reviewable alternative.
 *
 * Tie-breaking per field (when regex and AI disagree):
 *   1. Clear winner: if one source's confidence exceeds the other by at least
 *      $supersedeDelta, that source becomes the primary.
 *   2. Near-tie (gap < $supersedeDelta): $nearTiePrefer decides the primary
 *      ('ai' by default, since AI reads the document text with a citation while
 *      regex confidences are hand-tuned pattern-reliability priors that are not
 *      directly comparable). Set to 'regex' to prefer the procedural value.
 *   3. Equal values: keep the higher-confidence row, drop the duplicate.
 *
 * Output ordering: each field's primary is emitted BEFORE its alternative so the
 * frontend auto-applies the primary on empty fields and surfaces the alternative
 * for review (gated by the frontend conflict-review thresholds). Alternatives are
 * tagged with is_alternative=true and alternative_to=<source> for clarity.
 *
 * @param array  $regexSuggestions Procedural/regex suggestion rows.
 * @param array  $aiSuggestions    AI suggestion rows.
 * @param float  $supersedeDelta   Confidence gap required for a clear winner.
 * @param string $nearTiePrefer    'ai' or 'regex' — primary source in near-ties.
 * @return array Ordered, deduped suggestion rows (primary then alternative per field).
 */
function mergeGoverningSuggestions(array $regexSuggestions, array $aiSuggestions, float $supersedeDelta = 0.08, string $nearTiePrefer = 'ai'): array
{
    // Highest-confidence candidate per field for each source.
    $bestBySource = static function (array $rows): array {
        $best = [];
        foreach ($rows as $s) {
            $field = (string)($s['field'] ?? '');
            if ($field === '') {
                continue;
            }
            $conf = (float)($s['confidence'] ?? 0);
            if (!isset($best[$field]) || $conf > (float)($best[$field]['confidence'] ?? 0)) {
                $best[$field] = $s;
            }
        }
        return $best;
    };

    $bestRegex = $bestBySource($regexSuggestions);
    $bestAi = $bestBySource($aiSuggestions);

    // Preserve a stable field order: regex fields first (in encounter order),
    // then any AI-only fields.
    $fieldOrder = [];
    foreach ($regexSuggestions as $s) {
        $f = (string)($s['field'] ?? '');
        if ($f !== '' && !in_array($f, $fieldOrder, true)) {
            $fieldOrder[] = $f;
        }
    }
    foreach ($aiSuggestions as $s) {
        $f = (string)($s['field'] ?? '');
        if ($f !== '' && !in_array($f, $fieldOrder, true)) {
            $fieldOrder[] = $f;
        }
    }

    $preferAi = (strtolower($nearTiePrefer) !== 'regex');

    $tagAlternative = static function (array $row, string $primarySource): array {
        $row['is_alternative'] = true;
        $row['alternative_to'] = $primarySource;
        return $row;
    };

    $merged = [];
    foreach ($fieldOrder as $field) {
        $rx = $bestRegex[$field] ?? null;
        $ai = $bestAi[$field] ?? null;

        // Only one source present for this field.
        if ($rx === null) {
            $merged[] = $ai;
            continue;
        }
        if ($ai === null) {
            $merged[] = $rx;
            continue;
        }

        $rxConf = (float)($rx['confidence'] ?? 0);
        $aiConf = (float)($ai['confidence'] ?? 0);
        $rxValue = (string)($rx['value'] ?? '');
        $aiValue = (string)($ai['value'] ?? '');

        // Same value from both sources: keep the higher-confidence row only.
        if (normalizeForMatch($rxValue) === normalizeForMatch($aiValue)) {
            $merged[] = ($aiConf >= $rxConf) ? $ai : $rx;
            continue;
        }

        // Values differ: choose a primary, retain the other as an alternative.
        if ($aiConf >= $rxConf + $supersedeDelta) {
            $primary = $ai;
            $alt = $tagAlternative($rx, 'ai');
        } elseif ($rxConf >= $aiConf + $supersedeDelta) {
            $primary = $rx;
            $alt = $tagAlternative($ai, 'regex');
        } elseif ($preferAi) {
            // Near-tie: prefer AI (document-grounded) as primary.
            $primary = $ai;
            $alt = $tagAlternative($rx, 'ai');
        } else {
            $primary = $rx;
            $alt = $tagAlternative($ai, 'regex');
        }

        $merged[] = $primary; // Primary first so the frontend auto-applies it.
        $merged[] = $alt;      // Alternative after, surfaced for review.
    }

    // Dedupe by field|value (keeps first occurrence, i.e., primary over alternative).
    $seen = [];
    $out = [];
    foreach ($merged as $row) {
        if (!is_array($row)) {
            continue;
        }
        $key = (string)($row['field'] ?? '') . '|' . (string)($row['value'] ?? '');
        if ($key === '|' || isset($seen[$key])) {
            continue;
        }
        $seen[$key] = true;
        $out[] = $row;
    }

    return $out;
}

/**
 * Preprocesses markdown content to properly format images for Pandoc.
 * - Images without captions: Add blank lines before AND after.
 * - Images with captions: Add blank line before, remove blank lines after.
 * @param string $markdownContent The raw markdown content.
 * @return string The processed markdown content.
 */
function preprocess_images_for_pandoc_php($markdownContent)
{
    $lines = explode("\n", $markdownContent);
    $result = [];
    $lineCount = count($lines);

    for ($i = 0; $i < $lineCount; $i++) {
        $currentLine = $lines[$i];

        // Check if this line is an image expression
        $isImageLine = preg_match('/^\s*!\[.*?\]\(.*?\)(?:\s*{.*?})?\s*$/', $currentLine);
        $isFloated = preg_match('/^\s*!\[.*?\]\(.*?\)\s*{.*?\.?float.*?}\s*$/', $currentLine);

        if ($isImageLine) {
            // Determine if it has a caption
            preg_match('/!\[(.*?)\]/', $currentLine, $captionTextMatches);
            $hasAttributeCaption = preg_match('/{\s*(?:\.?caption|fig-cap)/', $currentLine);
            $hasCaption = $hasAttributeCaption || (isset($captionTextMatches[1]) && trim($captionTextMatches[1]) !== "");
            // Ensure there's a blank line before
            if (count($result) > 0 && trim(end($result)) !== '') {
                $result[] = '';
            }
            while ($i + 1 < $lineCount && trim($lines[$i + 1]) === '') {  // Skip any blank lines after image line
                $i++;
            }
            if (!$isFloated) { // If not floated image, add a blank line after
                $result[] = $currentLine;
                $result[] = '';
            } else { // Floated images should not force a trailing blank line
                $result[] = $currentLine;
            }
        } else {  // Not an image line, just add it as is          
            $result[] = $currentLine;
        }
    }
    $markdownContent = implode("\n", $result); // Reassemble the lines into a single string
    return $markdownContent;
}

/**
 * STEP 1: Convert Word XML to Field Codes (instruction extraction only)
 * Extracts field codes from Word XML instruction areas as they would appear 
 * when "Show Field Codes" is enabled in Word.
 * 
 * This is step 1 of the two-step conversion process:
 * Step 1: Word XML → Field Codes (this function)
 * Step 2: Field Codes → JavaScript Templates (separate function)
 *
 * @param string $xmlContent Word document XML content
 * @param string $sessionId Optional session ID for progress tracking
 * @return array Result with extracted field codes
 */
function convertWordXmlToFieldCodes($xmlContent, $sessionId = null, $numberingXml = '', $stylesXml = '')
{

    if ($sessionId) {
        updateConversionProgress($sessionId, 10, 'Starting field code extraction...');
    }

    $result = [
        'success' => true,
        'content' => '',
        'extractedFields' => [],
        'conversionLog' => ['Step 1: Extracting field codes from Word XML instruction areas'],
        'warnings' => []
    ];

    try {
        // Parse XML and extract text with field codes from instruction areas
        $extractedContent = extractTextFromWordXmlWithFieldCodes($xmlContent, $sessionId, $numberingXml, $stylesXml);

        $result['content'] = $extractedContent['content'];
        $result['extractedFields'] = $extractedContent['fields'];
        $result['conversionLog'] = array_merge($result['conversionLog'], $extractedContent['log']);
        $result['warnings'] = $extractedContent['warnings'];

        if ($sessionId) {
            updateConversionProgress($sessionId, 100, 'Field code extraction complete');
        }

        return $result;
    } catch (Exception $e) {
        error_log("ERROR convertWordXmlToFieldCodes: " . $e->getMessage());
        $result['success'] = false;
        $result['error'] = $e->getMessage();
        return $result;
    }
}

/**
 * Extract text from Word XML while preserving field codes from instruction areas
 * Based on the working approach from edit copy 47.php
 */
function extractTextFromWordXmlWithFieldCodes($xmlContent, $sessionId = null, $numberingXml = '', $stylesXml = '')
{
    $log = [];
    $warnings = [];
    $extractedFields = [];

    if ($sessionId) {
        updateConversionProgress($sessionId, 20, 'Parsing Word XML...');
    }

    // Load XML with error handling
    $dom = new DOMDocument();
    $dom->preserveWhiteSpace = false;
    $dom->formatOutput = false;

    // Suppress XML parsing warnings
    libxml_use_internal_errors(true);

    if (!$dom->loadXML($xmlContent)) {
        $errors = libxml_get_errors();
        $errorMsg = "XML parsing failed: " . implode(', ', array_map(function ($e) {
            return $e->message;
        }, $errors));
        throw new Exception($errorMsg);
    }

    libxml_clear_errors();
    libxml_use_internal_errors(false);

    if ($sessionId) {
        updateConversionProgress($sessionId, 40, 'Processing paragraphs...');
    }

    // Find all paragraphs and tables in document order
    $xpath = new DOMXPath($dom);
    $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
    $listDefinitions = parseWordListDefinitions($numberingXml, $stylesXml);
    normalizeWordComplexFields($dom, $xpath);

    $paragraphs = $xpath->query('//w:p');
    $tables = $xpath->query('//w:tbl');
    $log[] = "Found " . $paragraphs->length . " paragraphs and " . $tables->length . " tables to process";

    // Process all body elements (paragraphs and tables) in document order
    $bodyElements = $xpath->query('//w:body/*[self::w:p or self::w:tbl]');
    $log[] = "Processing " . $bodyElements->length . " body elements in document order";

    $markdownContent = '';
    $processedElements = 0;

    foreach ($bodyElements as $element) {
        if ($element->nodeName === 'w:p') {
            // Process paragraph
            $paragraphResult = buildParagraphWithFieldCodes($element, $xpath, $listDefinitions);
            if (!empty($paragraphResult['listInfo']['warning'])) {
                $warnings[] = $paragraphResult['listInfo']['warning'];
            }

            if (!empty($paragraphResult['text'])) {
                if (!empty($markdownContent)) {
                    $markdownContent .= "\n\n";
                }

                // Apply heading formatting if detected
                if ($paragraphResult['headingLevel'] > 0 && $paragraphResult['headingLevel'] <= 6) {
                    $hashMarks = str_repeat('#', $paragraphResult['headingLevel']);
                    $markdownContent .= $hashMarks . ' ' . trim($paragraphResult['text']);
                } elseif ($paragraphResult['listInfo']['isList']) {
                    // Apply list formatting
                    $indent = str_repeat('    ', $paragraphResult['listInfo']['level']);
                    $marker = $paragraphResult['listInfo']['isOrdered'] ? '1. ' : '- ';
                    $markdownContent .= $indent . $marker . trim($paragraphResult['text']);
                } else {
                    $markdownContent .= trim($paragraphResult['text']);
                }
            }

            $extractedFields = array_merge($extractedFields, $paragraphResult['fields']);
        } elseif ($element->nodeName === 'w:tbl') {
            // Process table
            $tableResult = buildTableMarkdown($element, $xpath);

            if (!empty($tableResult['markdown'])) {
                if (!empty($markdownContent)) {
                    $markdownContent .= "\n\n";
                }
                $markdownContent .= $tableResult['markdown'];
            }

            $extractedFields = array_merge($extractedFields, $tableResult['fields']);
        }

        $processedElements++;

        if ($sessionId && $processedElements % 10 == 0) {
            $progress = 40 + (($processedElements / $bodyElements->length) * 50);
            updateConversionProgress($sessionId, intval($progress), "Processed $processedElements elements...");
        }
    }

    if ($sessionId) {
        updateConversionProgress($sessionId, 90, 'Finalizing content...');
    }

    // Final cleanup: collapse excessive blank runs, including whitespace-only lines.
    $markdownContent = trim($markdownContent);
    $markdownContent = preg_replace('/(?:\r?\n[ \t]*){3,}/', "\n\n", $markdownContent);

    $log[] = "Extracted " . strlen($markdownContent) . " characters of content";
    $log[] = "Found " . count($extractedFields) . " field codes";

    return [
        'content' => $markdownContent,
        'fields' => $extractedFields,
        'log' => $log,
        'warnings' => array_values(array_unique($warnings))
    ];
}

function normalizeWordComplexFields(DOMDocument $dom, DOMXPath $xpath): void
{
    $ns = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
    // Split control runs so text before a begin or after an end retains its position.
    foreach (iterator_to_array($xpath->query('//w:body//w:r[w:fldChar][not(ancestor::w:fldSimple)]')) as $run) {
        $properties = $xpath->query('w:rPr', $run)->item(0);
        foreach (iterator_to_array($run->childNodes) as $child) {
            if ($child->nodeType !== XML_ELEMENT_NODE || $child === $properties) continue;
            $part = $run->cloneNode(false);
            if ($properties) $part->appendChild($properties->cloneNode(true));
            $part->appendChild($child->cloneNode(true));
            $run->parentNode->insertBefore($part, $run);
        }
        $run->parentNode->removeChild($run);
    }

    $stack = [];
    $previousParagraph = null;
    $nodes = iterator_to_array($xpath->query('//w:body//w:r[not(ancestor::w:fldSimple)] | //w:body//w:fldSimple[not(ancestor::w:fldSimple)]'));
    foreach ($nodes as $node) {
        $paragraph = $xpath->query('ancestor::w:p[1]', $node)->item(0);
        if ($stack && $paragraph !== $previousParagraph && !$stack[count($stack) - 1]['result']) {
            $stack[count($stack) - 1]['instruction'] .= "\n\n";
        }
        $previousParagraph = $paragraph;
        if ($node->localName === 'fldSimple') {
            if ($stack) {
                if (!$stack[count($stack) - 1]['result']) {
                    $stack[count($stack) - 1]['instruction'] .= '{' . trim($node->getAttributeNS($ns, 'instr')) . '}';
                }
                $node->parentNode->removeChild($node);
            }
            continue;
        }
        $control = $xpath->query('w:fldChar', $node)->item(0);
        $type = $control ? $control->getAttributeNS($ns, 'fldCharType') : '';
        if ($type === 'begin') {
            $placeholder = null;
            if (!$stack) {
                $placeholder = $dom->createElementNS($ns, 'w:fldSimple');
                $node->parentNode->insertBefore($placeholder, $node);
            }
            $stack[] = ['instruction' => '', 'result' => false, 'placeholder' => $placeholder];
        } elseif ($type === 'separate' || $type === 'end') {
            if (!$stack) throw new Exception('Word field has an unmatched ' . $type . ' marker.');
            if ($type === 'separate') {
                $stack[count($stack) - 1]['result'] = true;
            } else {
                $field = array_pop($stack);
                $instruction = trim($field['instruction']);
                if ($stack) {
                    if (!$stack[count($stack) - 1]['result']) {
                        $stack[count($stack) - 1]['instruction'] .= '{' . $instruction . '}';
                    }
                } else {
                    $field['placeholder']->setAttributeNS($ns, 'w:instr', $instruction);
                }
            }
        } elseif ($stack && !$stack[count($stack) - 1]['result']) {
            foreach ($xpath->query('w:instrText | w:t | w:br | w:cr | w:tab', $node) as $text) {
                $stack[count($stack) - 1]['instruction'] .= match ($text->localName) {
                    'br', 'cr' => "\n",
                    'tab' => "\t",
                    default => $text->textContent
                };
            }
        }
        if ($stack || $type !== '') {
            $node->parentNode->removeChild($node);
        }
    }
    if ($stack) throw new Exception('Word document contains an unclosed field. Its instruction cannot be extracted safely.');
}

function parseWordListDefinitions($numberingXml, $stylesXml)
{
    $ns = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
    $result = ['numbers' => [], 'styles' => []];
    foreach (['numbering' => $numberingXml, 'styles' => $stylesXml] as $kind => $xml) {
        if ($xml === '') {
            continue;
        }
        $dom = new DOMDocument();
        if (!$dom->loadXML($xml, LIBXML_NONET)) {
            throw new Exception("Invalid Word $kind XML.");
        }
        $xp = new DOMXPath($dom);
        $xp->registerNamespace('w', $ns);
        $attr = static function ($node, $name) use ($ns) {
            return $node ? $node->getAttributeNS($ns, $name) : '';
        };
        if ($kind === 'numbering') {
            $abstracts = [];
            foreach ($xp->query('/w:numbering/w:abstractNum') as $abstract) {
                $id = $attr($abstract, 'abstractNumId');
                foreach ($xp->query('w:lvl', $abstract) as $level) {
                    $abstracts[$id][$attr($level, 'ilvl')] = $attr($xp->query('w:numFmt', $level)->item(0), 'val');
                }
            }
            foreach ($xp->query('/w:numbering/w:num') as $num) {
                $id = $attr($num, 'numId');
                $abstractId = $attr($xp->query('w:abstractNumId', $num)->item(0), 'val');
                $result['numbers'][$id] = $abstracts[$abstractId] ?? [];
                foreach ($xp->query('w:lvlOverride', $num) as $override) {
                    $format = $attr($xp->query('w:lvl/w:numFmt', $override)->item(0), 'val');
                    if ($format !== '') {
                        $result['numbers'][$id][$attr($override, 'ilvl')] = $format;
                    }
                }
            }
        } else {
            foreach ($xp->query('/w:styles/w:style') as $style) {
                $id = $attr($style, 'styleId');
                $result['styles'][$id] = [
                    'base' => $attr($xp->query('w:basedOn', $style)->item(0), 'val'),
                    'numId' => $attr($xp->query('w:pPr/w:numPr/w:numId', $style)->item(0), 'val'),
                    'level' => $attr($xp->query('w:pPr/w:numPr/w:ilvl', $style)->item(0), 'val')
                ];
            }
        }
    }
    return $result;
}

/**
 * Build paragraph content with field codes extracted from instruction areas
 * This is the core function that distinguishes instruction areas from result areas
 */
function buildParagraphWithFieldCodes($paragraph, $xpath, $listDefinitions = ['numbers' => [], 'styles' => []])
{
    $paragraphText = '';
    $headingLevel = 0;
    $fields = [];
    $listInfo = [
        'isList' => false,
        'isOrdered' => false,
        'level' => 0
    ];

    // Check for heading style and list properties
    $pPr = $xpath->query('w:pPr', $paragraph)->item(0);
    if ($pPr) {
        // Check for heading style
        $pStyle = $xpath->query('w:pStyle', $pPr)->item(0);
        if ($pStyle) {
            $styleId = $pStyle->getAttribute('w:val');
            if (preg_match('/[Hh]eading(\d+)/', $styleId, $matches)) {
                $headingLevel = intval($matches[1]);
            }
        }

        // Resolve paragraph numbering and inherited paragraph styles.
        $numPr = $xpath->query('w:numPr', $pPr)->item(0);
        $ns = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
        $numIdNode = $numPr ? $xpath->query('w:numId', $numPr)->item(0) : null;
        $levelNode = $numPr ? $xpath->query('w:ilvl', $numPr)->item(0) : null;
        $numId = $numIdNode ? $numIdNode->getAttributeNS($ns, 'val') : '';
        $level = $levelNode ? $levelNode->getAttributeNS($ns, 'val') : '';
        $styleId = $pStyle ? $pStyle->getAttributeNS($ns, 'val') : '';
        $visited = [];
        while ($styleId !== '' && !isset($visited[$styleId]) && isset($listDefinitions['styles'][$styleId])) {
            $visited[$styleId] = true;
            $style = $listDefinitions['styles'][$styleId];
            if ($numId === '') $numId = $style['numId'];
            if ($level === '') $level = $style['level'];
            $styleId = $style['base'];
        }
        if ($numId !== '' && $numId !== '0') {
            $listInfo['level'] = max(0, min(8, intval($level)));
            $format = $listDefinitions['numbers'][$numId][$listInfo['level']] ?? '';
            if ($format === 'bullet') {
                $listInfo['isList'] = true;
            } elseif ($format !== '' && $format !== 'none') {
                $listInfo['isList'] = true;
                $listInfo['isOrdered'] = true;
            } elseif ($format === '') {
                $listInfo['warning'] = "Could not determine list formatting for Word numbering ID $numId; review affected paragraphs.";
            }
        }
    }

    // Process all child elements of the paragraph in document order
    // This includes both w:r (runs) and w:fldSimple (simple fields) elements
    $children = $paragraph->childNodes;
    $childIndex = 0;

    while ($childIndex < $children->length) {
        $child = $children->item($childIndex);

        // Skip non-element nodes (text nodes, comments, etc.)
        if ($child->nodeType !== XML_ELEMENT_NODE) {
            $childIndex++;
            continue;
        }

        if ($child->nodeName === 'w:r') {
            // This is a run - check if it starts a complex field
            $fieldBegin = $xpath->query('w:fldChar[@w:fldCharType="begin"]', $child)->item(0);

            if ($fieldBegin) {
                // Process complex field using all paragraph children (w:r AND w:fldSimple elements)
                $fieldResult = processComplexFieldWithAllChildren($children, $childIndex, $xpath);
                $paragraphText .= $fieldResult['fieldCode'];
                $fields[] = $fieldResult['fieldCode'];

                // Also extract any nested MERGEFIELD references within the complex field
                $nestedFields = extractNestedMergeFields($fieldResult['fieldCode']);
                foreach ($nestedFields as $nestedField) {
                    if (!in_array($nestedField, $fields)) {
                        $fields[] = $nestedField;
                    }
                }

                // Skip ahead past all elements that were part of this complex field
                $childIndex = $fieldResult['nextChildIndex'];
                continue;
            }

            // Regular run - check for simple fields and text
            $simpleFields = $xpath->query('w:fldSimple', $child);
            if ($simpleFields->length > 0) {
                foreach ($simpleFields as $field) {
                    $instr = $field->getAttribute('w:instr');
                    $fieldCode = '{' . trim($instr) . '}';
                    $paragraphText .= $fieldCode;
                    $fields[] = $fieldCode;
                }
            } else {
                // Extract regular text from this run with formatting
                $runText = extractFormattedTextFromRun($child, $xpath);
                if (!empty($runText)) {
                    $paragraphText .= $runText;
                }
            }
        } elseif ($child->nodeName === 'w:fldSimple') {
            // This is a simple field at paragraph level
            $instr = $child->getAttribute('w:instr');
            $fieldCode = '{' . trim($instr) . '}';
            $paragraphText .= $fieldCode;
            $fields[] = $fieldCode;
        }
        // For other elements (w:pPr, w:commentRangeStart, etc.), just skip them

        $childIndex++;
    }

    return [
        'text' => $paragraphText,
        'headingLevel' => $headingLevel,
        'listInfo' => $listInfo,
        'fields' => $fields
    ];
}

/**
 * Extract formatted text from a Word run (w:r) element with Markdown conversion
 * Handles bold, italic, underline, strikethrough, superscript, subscript, and line breaks
 */
function extractFormattedTextFromRun($runElement, $xpath)
{
    $runText = '';

    // Get run properties (formatting)
    $runProperties = $xpath->query('w:rPr', $runElement)->item(0);
    $formatting = [
        'bold' => false,
        'italic' => false,
        'underline' => false,
        'strikethrough' => false,
        'superscript' => false,
        'subscript' => false
    ];

    if ($runProperties) {
        // Check for bold
        $bold = $xpath->query('w:b', $runProperties)->item(0);
        if ($bold && ($bold->getAttribute('w:val') !== '0' && $bold->getAttribute('w:val') !== 'false')) {
            $formatting['bold'] = true;
        }

        // Check for italic
        $italic = $xpath->query('w:i', $runProperties)->item(0);
        if ($italic && ($italic->getAttribute('w:val') !== '0' && $italic->getAttribute('w:val') !== 'false')) {
            $formatting['italic'] = true;
        }

        // Check for underline
        $underline = $xpath->query('w:u', $runProperties)->item(0);
        if ($underline && $underline->getAttribute('w:val') !== 'none') {
            $formatting['underline'] = true;
        }

        // Check for strikethrough
        $strike = $xpath->query('w:strike', $runProperties)->item(0);
        if ($strike && ($strike->getAttribute('w:val') !== '0' && $strike->getAttribute('w:val') !== 'false')) {
            $formatting['strikethrough'] = true;
        }

        // Check for superscript/subscript
        $vertAlign = $xpath->query('w:vertAlign', $runProperties)->item(0);
        if ($vertAlign) {
            $alignVal = $vertAlign->getAttribute('w:val');
            if ($alignVal === 'superscript') {
                $formatting['superscript'] = true;
            } elseif ($alignVal === 'subscript') {
                $formatting['subscript'] = true;
            }
        }
    }

    // Extract text content and line breaks
    $children = $runElement->childNodes;
    foreach ($children as $child) {
        if ($child->nodeType === XML_ELEMENT_NODE) {
            if ($child->nodeName === 'w:t') {
                $text = $child->textContent;
                if (!empty($text)) {
                    $runText .= $text;
                }
            } elseif ($child->nodeName === 'w:br') {
                // Handle line breaks
                $breakType = $child->getAttribute('w:type');
                if ($breakType === 'page') {
                    $runText .= "\n\n---\n\n"; // Page break as horizontal rule
                } else {
                    $runText .= "  \n"; // Line break (two spaces + newline for Markdown)
                }
            } elseif ($child->nodeName === 'w:tab') {
                $runText .= "\t"; // Tab character
            } elseif ($child->nodeName === 'w:cr') {
                $runText .= "\n"; // Carriage return
            }
        }
    }

    // Apply Markdown formatting
    if (!empty($runText)) {
        $formattedText = $runText;

        // Apply formatting in order: superscript/subscript first, then others
        if ($formatting['superscript']) {
            $formattedText = '^' . $formattedText . '^';
        } elseif ($formatting['subscript']) {
            $formattedText = '~' . $formattedText . '~';
        }

        if ($formatting['strikethrough']) {
            $formattedText = '~~' . $formattedText . '~~';
        }

        if ($formatting['underline']) {
            // Markdown doesn't have native underline, use HTML
            $formattedText = '<u>' . $formattedText . '</u>';
        }

        if ($formatting['italic']) {
            $formattedText = '*' . $formattedText . '*';
        }

        if ($formatting['bold']) {
            $formattedText = '**' . $formattedText . '**';
        }

        return $formattedText;
    }

    return '';
}

/**
 * Build Markdown table from Word table element
 */
function buildTableMarkdown($tableElement, $xpath)
{
    $tableMarkdown = '';
    $fields = [];

    // Get all table rows
    $rows = $xpath->query('w:tr', $tableElement);

    if ($rows->length === 0) {
        return ['markdown' => '', 'fields' => []];
    }

    $tableData = [];
    $maxCols = 0;

    // Process each row
    foreach ($rows as $row) {
        $cells = $xpath->query('w:tc', $row);
        $rowData = [];

        foreach ($cells as $cell) {
            // Get all paragraphs in the cell
            $cellParagraphs = $xpath->query('w:p', $cell);
            $cellText = '';

            foreach ($cellParagraphs as $para) {
                $paraResult = buildParagraphWithFieldCodes($para, $xpath);
                if (!empty($paraResult['text'])) {
                    if (!empty($cellText)) {
                        $cellText .= ' ';
                    }
                    $cellText .= trim($paraResult['text']);
                    $fields = array_merge($fields, $paraResult['fields']);
                }
            }

            // Clean up cell text for table format
            $cellText = str_replace(["\n", "\r", "|"], [" ", " ", "\\|"], $cellText);
            $rowData[] = trim($cellText);
        }

        $tableData[] = $rowData;
        $maxCols = max($maxCols, count($rowData));
    }

    // Ensure all rows have the same number of columns
    foreach ($tableData as &$row) {
        while (count($row) < $maxCols) {
            $row[] = '';
        }
    }

    if (count($tableData) > 0) {
        // Build Markdown table
        foreach ($tableData as $index => $row) {
            $tableMarkdown .= '| ' . implode(' | ', $row) . ' |' . "\n";

            // Add separator after first row (header)
            if ($index === 0) {
                $separator = '|' . str_repeat(' --- |', $maxCols);
                $tableMarkdown .= $separator . "\n";
            }
        }
    }

    return [
        'markdown' => $tableMarkdown,
        'fields' => $fields
    ];
}

/**
 * Extract nested MERGEFIELD references from a complex field code string
 */
function extractNestedMergeFields($fieldCode)
{
    $nestedFields = [];

    // Look for both simple MERGEFIELD patterns and properly formatted MERGEFIELD patterns within the field code
    // Pattern 1: Simple format "MERGEFIELD field_name"
    if (preg_match_all('/MERGEFIELD\s+([^\s\}\\\\]+)/', $fieldCode, $matches)) {
        foreach ($matches[1] as $fieldName) {
            $nestedField = "{ MERGEFIELD $fieldName }";
            $nestedFields[] = $nestedField;
        }
    }

    // Pattern 2: Already properly formatted "{ MERGEFIELD field_name }"
    if (preg_match_all('/\{\s*MERGEFIELD\s+([^\s\}\\\\]+)\s*\}/', $fieldCode, $matches)) {
        foreach ($matches[0] as $fullMatch) {
            if (!in_array($fullMatch, $nestedFields)) {
                $nestedFields[] = $fullMatch;
            }
        }
    }

    return $nestedFields;
}

/**
 * Process complex field completely - handle nested fields properly
 * This reconstructs the complete field instruction including nested MERGEFIELDs
 */
function processComplexFieldComplete($runs, $startRunIndex, $xpath)
{
    // Find the complete field boundaries (outermost begin/end)
    $separateIndex = null;
    $endIndex = null;
    $fieldDepth = 1; // We start with 1 because we're at the begin

    for ($i = $startRunIndex + 1; $i < $runs->length; $i++) {
        $run = $runs->item($i);
        $fieldChars = $xpath->query('w:fldChar', $run);

        foreach ($fieldChars as $char) {
            $charType = $char->getAttribute('w:fldCharType');

            if ($charType === 'begin') {
                $fieldDepth++;
            } elseif ($charType === 'end') {
                $fieldDepth--;
                if ($fieldDepth === 0) {
                    $endIndex = $i;
                    break 2;
                }
            } elseif ($charType === 'separate' && $fieldDepth === 1 && $separateIndex === null) {
                // Only mark separate for the outermost field
                $separateIndex = $i;
            }
        }
    }

    if ($endIndex === null) {
        $endIndex = $runs->length - 1;
    }

    // Extract ONLY from instruction area (begin to separate of outermost field)
    $instructionEnd = $separateIndex !== null ? $separateIndex : $endIndex;

    // Reconstruct the complete field instruction
    $fieldInstruction = reconstructFieldInstruction($runs, $startRunIndex + 1, $instructionEnd, $xpath);

    // Build final field code
    $finalFieldCode = '{' . trim($fieldInstruction) . '}';

    return [
        'fieldCode' => $finalFieldCode,
        'nextRunIndex' => $endIndex + 1
    ];
}

/**
 * Reconstruct field instruction by processing instruction area runs sequentially
 * This properly handles nested MERGEFIELD references within IF statements
 */
function reconstructFieldInstruction($runs, $startIndex, $endIndex, $xpath)
{
    $instruction = '';
    $i = $startIndex;

    while ($i < $endIndex) {
        $run = $runs->item($i);

        // Check if this run starts a nested field
        $fieldBegin = $xpath->query('w:fldChar[@w:fldCharType="begin"]', $run)->item(0);

        if ($fieldBegin) {
            // Find the end of this nested field
            $nestedEndIndex = findNestedFieldEnd($runs, $i, $xpath);

            // Extract the nested field instruction
            $nestedInstruction = extractNestedFieldInstruction($runs, $i, $nestedEndIndex, $xpath);
            $instruction .= ' { ' . trim($nestedInstruction) . ' }';

            // Move past the nested field
            $i = $nestedEndIndex + 1;
        } else {
            // Extract instruction text from this run
            $instrTexts = $xpath->query('w:instrText', $run);
            foreach ($instrTexts as $instrText) {
                $content = $instrText->textContent;
                if (!empty($content)) {
                    $instruction .= $content;
                }
            }

            // Extract simple fields from this run - these are critical for complex IF statements
            $simpleFields = $xpath->query('w:fldSimple', $run);
            foreach ($simpleFields as $field) {
                $instr = $field->getAttribute('w:instr');
                if (strpos($instr, 'MERGEFIELD') !== false) {
                    if (preg_match('/MERGEFIELD\s+([^\s\\\\]+)/', $instr, $matches)) {
                        $fieldName = $matches[1];
                        // Preserve the MERGEFIELD as a properly formatted field code within the instruction
                        $instruction .= " { MERGEFIELD $fieldName }";
                    }
                } else {
                    // Include other field types too
                    $instruction .= " $instr ";
                }
            }

            // Also check for any regular text that might be part of the instruction
            $textNodes = $xpath->query('w:t', $run);
            foreach ($textNodes as $textNode) {
                $text = $textNode->textContent;
                if (!empty($text)) {
                    // Only include text if we haven't already processed it as an instruction
                    if (empty($instrTexts->length) && empty($simpleFields->length)) {
                        $instruction .= $text;
                    }
                }
            }

            $i++;
        }
    }

    return $instruction;
}

/**
 * Find the end index of a nested field
 */
function findNestedFieldEnd($runs, $startIndex, $xpath)
{
    $fieldDepth = 1;

    for ($i = $startIndex + 1; $i < $runs->length; $i++) {
        $run = $runs->item($i);
        $fieldChars = $xpath->query('w:fldChar', $run);

        foreach ($fieldChars as $char) {
            $charType = $char->getAttribute('w:fldCharType');

            if ($charType === 'begin') {
                $fieldDepth++;
            } elseif ($charType === 'end') {
                $fieldDepth--;
                if ($fieldDepth === 0) {
                    return $i;
                }
            }
        }
    }

    return $runs->length - 1;
}

/**
 * Extract instruction from a nested field
 */
function extractNestedFieldInstruction($runs, $startIndex, $endIndex, $xpath)
{
    $instruction = '';

    for ($i = $startIndex + 1; $i < $endIndex; $i++) {
        $run = $runs->item($i);

        // Skip any nested field markers
        $fieldChars = $xpath->query('w:fldChar', $run);
        if ($fieldChars->length > 0) {
            continue;
        }

        // Extract instruction text
        $instrTexts = $xpath->query('w:instrText', $run);
        foreach ($instrTexts as $instrText) {
            $content = $instrText->textContent;
            if (!empty($content)) {
                $instruction .= $content;
            }
        }

        // Extract simple fields - critical for nested MERGEFIELD references
        $simpleFields = $xpath->query('w:fldSimple', $run);
        foreach ($simpleFields as $field) {
            $instr = $field->getAttribute('w:instr');
            if (strpos($instr, 'MERGEFIELD') !== false) {
                if (preg_match('/MERGEFIELD\s+([^\s\\\\]+)/', $instr, $matches)) {
                    $fieldName = $matches[1];
                    // Preserve the MERGEFIELD as a properly formatted field code within the instruction
                    $instruction .= " { MERGEFIELD $fieldName }";
                }
            } else {
                $instruction .= " $instr ";
            }
        }

        // Also check for any regular text that might be part of the instruction
        $textNodes = $xpath->query('w:t', $run);
        foreach ($textNodes as $textNode) {
            $text = $textNode->textContent;
            if (!empty($text)) {
                // Only include text if we haven't already processed it as an instruction
                if (empty($instrTexts->length) && empty($simpleFields->length)) {
                    $instruction .= $text;
                }
            }
        }
    }

    return trim($instruction);
}

/**
 * Process complex field using all paragraph children (w:r AND w:fldSimple elements)
 * This correctly handles the XML structure where w:fldSimple are siblings to w:r elements
 */
function processComplexFieldWithAllChildren($children, $startChildIndex, $xpath)
{
    // Find the complete field boundaries by scanning all children
    $separateIndex = null;
    $endIndex = null;
    $fieldDepth = 1; // We start with 1 because we're at the begin

    for ($i = $startChildIndex + 1; $i < $children->length; $i++) {
        $child = $children->item($i);

        // Skip non-element nodes
        if ($child->nodeType !== XML_ELEMENT_NODE) {
            continue;
        }

        // Only check field characters in w:r elements
        if ($child->nodeName === 'w:r') {
            $fieldChars = $xpath->query('w:fldChar', $child);

            foreach ($fieldChars as $char) {
                $charType = $char->getAttribute('w:fldCharType');

                if ($charType === 'begin') {
                    $fieldDepth++;
                } elseif ($charType === 'end') {
                    $fieldDepth--;
                    if ($fieldDepth === 0) {
                        $endIndex = $i;
                        break 2; // Break out of foreach and for loops
                    }
                } elseif ($charType === 'separate' && $fieldDepth === 1 && $separateIndex === null) {
                    // Only mark separate for the outermost field
                    $separateIndex = $i;
                }
            }

            // If we found the end, break out of the for loop
            if ($endIndex !== null) {
                break;
            }
        }
    }

    if ($endIndex === null) {
        $endIndex = $children->length - 1;
    }

    // Extract ONLY from instruction area (begin to separate of outermost field)
    $instructionEnd = $separateIndex !== null ? $separateIndex : $endIndex;

    // Reconstruct the complete field instruction by processing all children in order
    $fieldInstruction = reconstructFieldInstructionFromChildren($children, $startChildIndex + 1, $instructionEnd, $xpath);

    // Build final field code
    $finalFieldCode = '{' . trim($fieldInstruction) . '}';

    return [
        'fieldCode' => $finalFieldCode,
        'nextChildIndex' => $endIndex + 1
    ];
}

/**
 * Reconstruct field instruction by processing all children (w:r and w:fldSimple) sequentially
 * This properly handles nested MERGEFIELD references within IF statements
 */
function reconstructFieldInstructionFromChildren($children, $startIndex, $endIndex, $xpath)
{
    $instruction = '';
    $i = $startIndex;

    while ($i < $endIndex) {
        $child = $children->item($i);

        // Skip non-element nodes
        if ($child->nodeType !== XML_ELEMENT_NODE) {
            $i++;
            continue;
        }

        if ($child->nodeName === 'w:r') {
            // Check for nested complex fields
            $nestedBegin = $xpath->query('w:fldChar[@w:fldCharType="begin"]', $child);
            if ($nestedBegin->length > 0) {
                // Handle nested complex field recursively
                $nestedResult = processComplexFieldWithAllChildren($children, $i, $xpath);
                $instruction .= $nestedResult['fieldCode'];
                $i = $nestedResult['nextChildIndex'];
                continue;
            }

            // Extract instruction text from this run
            $instrTexts = $xpath->query('w:instrText', $child);
            foreach ($instrTexts as $instrText) {
                $content = $instrText->textContent;
                if (!empty($content)) {
                    $instruction .= $content;
                }
            }

            // Also check for text content not in instrText (fallback for regular text)
            if ($instrTexts->length === 0) {
                $textNodes = $xpath->query('w:t', $child);
                foreach ($textNodes as $textNode) {
                    $text = $textNode->textContent;
                    if (!empty($text)) {
                        $instruction .= $text;
                    }
                }
            }
        } elseif ($child->nodeName === 'w:fldSimple') {
            // Handle simple field (like MERGEFIELD) - this is the key fix!
            $instr = $child->getAttribute('w:instr');
            $instruction .= '{' . trim($instr) . '}';
        }

        $i++;
    }

    return trim($instruction);
}

/**
 * Process complex field by extracting ONLY from instruction area (before separate marker)
 * This is the critical fix - ignore result area completely
 */
function processComplexFieldFromInstruction($runs, $startRunIndex, $xpath)
{
    // Find field boundaries
    $separateIndex = null;
    $endIndex = null;

    for ($i = $startRunIndex + 1; $i < $runs->length; $i++) {
        $run = $runs->item($i);
        $fieldChars = $xpath->query('w:fldChar', $run);

        foreach ($fieldChars as $char) {
            $charType = $char->getAttribute('w:fldCharType');

            if ($charType === 'separate' && $separateIndex === null) {
                $separateIndex = $i;
                break;
            } elseif ($charType === 'end') {
                $endIndex = $i;
                break 2;
            }
        }
    }

    if ($endIndex === null) {
        $endIndex = $runs->length - 1;
    }

    // CRITICAL: Extract ONLY from instruction area (begin to separate)
    $instructionEnd = $separateIndex !== null ? $separateIndex : $endIndex;

    $fieldInstruction = '';
    $nestedFieldDepth = 0;

    // Process only instruction runs (between begin and separate)
    for ($i = $startRunIndex + 1; $i < $instructionEnd; $i++) {
        $run = $runs->item($i);

        // Check for nested field markers
        $fieldChars = $xpath->query('w:fldChar', $run);
        foreach ($fieldChars as $char) {
            $charType = $char->getAttribute('w:fldCharType');
            if ($charType === 'begin') {
                $nestedFieldDepth++;
            } elseif ($charType === 'end') {
                $nestedFieldDepth--;
            }
        }

        // Extract instruction text
        $instrTexts = $xpath->query('w:instrText', $run);
        foreach ($instrTexts as $instrText) {
            $content = trim($instrText->textContent);
            if (!empty($content)) {
                $fieldInstruction .= ' ' . $content;
            }
        }

        // Extract embedded simple fields in instruction area
        $simpleFields = $xpath->query('w:fldSimple', $run);
        foreach ($simpleFields as $field) {
            $instr = $field->getAttribute('w:instr');
            if (strpos($instr, 'MERGEFIELD') !== false) {
                if (preg_match('/MERGEFIELD\s+([^\s\\\\]+)/', $instr, $matches)) {
                    $fieldName = $matches[1];
                    $fieldInstruction .= " { MERGEFIELD $fieldName }";
                }
            }
        }

        // If we encounter a nested MERGEFIELD in instruction text, format it properly
        if ($nestedFieldDepth > 0) {
            // Look for MERGEFIELD in instrText and wrap it
            $instrTexts = $xpath->query('w:instrText', $run);
            foreach ($instrTexts as $instrText) {
                $content = $instrText->textContent;
                if (strpos($content, 'MERGEFIELD') !== false) {
                    if (preg_match('/MERGEFIELD\s+([^\s\\\\]+)/', $content, $matches)) {
                        $fieldName = $matches[1];
                        // Replace the MERGEFIELD text with properly formatted version
                        $formattedField = "{ MERGEFIELD $fieldName }";
                        $fieldInstruction = str_replace("MERGEFIELD $fieldName", $formattedField, $fieldInstruction);
                    }
                }
            }
        }
    }

    $fieldInstruction = trim($fieldInstruction);

    // Build final field code with proper nested field handling
    $finalFieldCode = '';

    if (strpos($fieldInstruction, 'IF') !== false) {
        // For IF fields, preserve exact instruction format but ensure nested MERGEFIELD are properly formatted
        $processedInstruction = $fieldInstruction;

        // Make sure all MERGEFIELD references are properly wrapped
        $processedInstruction = preg_replace(
            '/(?<!{ )MERGEFIELD\s+([^\s}]+)(?! })/',
            '{ MERGEFIELD $1 }',
            $processedInstruction
        );

        $finalFieldCode = '{' . $processedInstruction . '}';
    } elseif (strpos($fieldInstruction, 'MERGEFIELD') !== false) {
        // Simple MERGEFIELD
        if (preg_match('/MERGEFIELD\s+([^\s\\\\]+)/', $fieldInstruction, $matches)) {
            $finalFieldCode = "{ MERGEFIELD " . $matches[1] . " }";
        }
    } else {
        // Other field types
        $finalFieldCode = '{' . $fieldInstruction . '}';
    }

    return [
        'fieldCode' => $finalFieldCode,
        'nextRunIndex' => $endIndex + 1
    ];
}

/**
 * Progress tracking functions
 */
function updateConversionProgress($sessionId, $progress, $message)
{
    if (empty($sessionId)) return;

    $progressData = [
        'progress' => min(100, max(0, $progress)),
        'message' => $message,
        'timestamp' => time()
    ];

    // Store in session or temporary file
    $_SESSION['conversion_progress_' . $sessionId] = $progressData;
}

function getConversionProgress($sessionId)
{
    if (empty($sessionId)) {
        return ['progress' => 0, 'message' => 'No session ID provided'];
    }

    $key = 'conversion_progress_' . $sessionId;
    return $_SESSION[$key] ?? ['progress' => 0, 'message' => 'Not started'];
}

/**
 * Processes template expressions in YAML content using the unified evaluation system
 * 
 * @param string $yamlContent Raw YAML content that may contain {expression} syntax
 * @param string $assn_ID Association ID for profile data loading
 * @return string YAML content with expressions evaluated
 */
function processYamlTemplateExpressions($yamlContent, $assn_ID)
{
    try {
        error_log("processYamlTemplateExpressions: START - Processing YAML content for assn_ID: $assn_ID");

        // Load profile data for expression evaluation
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
        $profileData = null;

        // Try multiple approaches to get profile data

        // 1. Check session fields (JavaScript fields object converted to PHP)
        if (isset($_SESSION['fields'])) {
            $profileData = $_SESSION['fields'];
            error_log("processYamlTemplateExpressions: Using session fields");
        }

        // 2. Check for Author mode test profile in POST data
        if (!$profileData && isset($_POST['profileData'])) {
            $profileData = json_decode($_POST['profileData'], true);
            error_log("processYamlTemplateExpressions: Using POST profile data");
        }

        // 3. Try to load profile from file system
        if (!$profileData) {
            global $path_userfiles, $documents_area_segment;

            // Try different profile file locations
            $profilePaths = [
                $path_userfiles . $assn_ID . '/profile.json',
                $path_userfiles . $assn_ID . '/Profile_' . $assn_ID . '.json'
            ];

            foreach ($profilePaths as $profilePath) {
                if (file_exists($profilePath)) {
                    $profileJson = file_get_contents($profilePath);
                    $profileData = json_decode($profileJson, true);
                    if ($profileData) {
                        error_log("processYamlTemplateExpressions: Loaded profile from: $profilePath");
                        break;
                    }
                }
            }
        }

        if (!$profileData) {
            error_log("processYamlTemplateExpressions: No profile data available for expressions - assn_ID: $assn_ID");
            error_log("processYamlTemplateExpressions: Checked session, POST, and file system locations");
            return $yamlContent; // Return original if no profile data
        }

        error_log("processYamlTemplateExpressions: Found profile data with keys: " . implode(', ', array_keys($profileData)));

        // Check if YAML content actually contains expressions
        if (strpos($yamlContent, '{') === false) {
            error_log("processYamlTemplateExpressions: No expressions found in YAML content, returning unchanged");
            return $yamlContent;
        }

        error_log("processYamlTemplateExpressions: Found expressions in YAML, processing...");

        // Process all {expression} patterns in YAML content
        $processedYaml = preg_replace_callback(
            '/\{([^}]+)\}/',
            function ($matches) use ($profileData) {
                $expression = trim($matches[1]);

                // Use the existing unified evaluation system from profiler_form.php
                // This gives us access to all template functions (formatDate, if, upperCase, etc.)
                $result = evaluateExpressionForYaml($expression, $profileData);

                if ($result['success']) {
                    return $result['value'];
                } else {
                    // Log error but don't break YAML - return original expression
                    error_log("YAML expression error in '{$expression}': " . $result['message']);
                    return $matches[0]; // Return original {expression}
                }
            },
            $yamlContent
        );

        error_log("processYamlTemplateExpressions: COMPLETE - Processed YAML successfully");
        return $processedYaml;
    } catch (Exception $e) {
        error_log("processYamlTemplateExpressions error: " . $e->getMessage());
        return $yamlContent; // Return original on any error
    }
}

/**
 * Helper function to evaluate expressions in YAML context using unified evaluation system
 * 
 * @param string $expression Expression to evaluate
 * @param array $profileData Profile data for evaluation context
 * @return array Result with success flag and evaluated value
 */
function evaluateExpressionForYaml($expression, $profileData)
{
    try {
        // IMPORTANT: Don't use require_once in this context - files should already be loaded
        // The hanging might be caused by repeated autoloader calls in complex call stacks

        // Instead, check if the class exists and load only if needed
        if (!class_exists('\\HOAKit\\TemplateExpressionHandler')) {
            error_log("YAML Expression Debug - Loading TemplateExpressionHandler class");
            require_once __DIR__ . '/../../vendor/autoload.php';
            require_once __DIR__ . '/../src/TemplateExpressionHandler.php';
        } else {
            error_log("YAML Expression Debug - TemplateExpressionHandler already loaded, skipping requires");
        }

        // Transform nested profile data structure to flat array for expression evaluation
        // Profile data has structure like: {"assn_name": {"value": "Cypress Point Lakes"}}
        // We need to flatten it to: {"assn_name": "Cypress Point Lakes"}
        $flatProfileData = [];
        if (is_array($profileData)) {
            foreach ($profileData as $key => $fieldData) {
                if (is_array($fieldData) && isset($fieldData['value'])) {
                    $flatProfileData[$key] = $fieldData['value'];
                } else {
                    // Handle cases where it's already flat or has different structure
                    $flatProfileData[$key] = $fieldData;
                }
            }
        }

        error_log("YAML Expression Debug - Flattened profile data keys: " . implode(', ', array_keys($flatProfileData)));
        error_log("YAML Expression Debug - About to evaluate: '$expression'");

        // TEST: Try Symfony evaluation now that we fixed the require_once issue
        error_log("YAML Expression Debug - Attempting Symfony evaluation (fixed require_once)");

        try {
            $handler = new \HOAKit\TemplateExpressionHandler();
            error_log("YAML Expression Debug - Handler created successfully");

            $result = $handler->evaluate($expression, $flatProfileData);
            error_log("YAML Expression Debug - Symfony evaluation completed");

            if ($result['success']) {
                error_log("YAML Expression Symfony Success - '{$expression}' resolved to: '{$result['result']}'");
                return ['success' => true, 'value' => $result['result']];
            } else {
                error_log("YAML Expression Symfony Failed - '{$expression}': {$result['error']}");
                // Fall back to direct variable substitution
            }
        } catch (Exception $symfonyException) {
            error_log("YAML Expression Symfony Exception - '{$expression}': {$symfonyException->getMessage()}");
            // Fall back to direct variable substitution
        }

        // FALLBACK: Direct variable substitution if Symfony fails
        error_log("YAML Expression Debug - Using direct variable substitution fallback");

        // Try simple variable lookup from flattened profile data first
        if (isset($flatProfileData[$expression])) {
            $value = $flatProfileData[$expression];
            error_log("YAML Expression Direct Success - '{$expression}' resolved to: '{$value}'");
            return ['success' => true, 'value' => $value];
        }

        // Try nested profile data structure as backup
        foreach ($profileData as $key => $fieldData) {
            if ($key === $expression) {
                $value = is_array($fieldData) && isset($fieldData['value'])
                    ? $fieldData['value']
                    : $fieldData;
                error_log("YAML Expression Direct Success - '{$expression}' resolved to: '{$value}' (from nested structure)");
                return ['success' => true, 'value' => $value];
            }
        }

        // If variable not found in profile data
        error_log("YAML Expression Direct - Variable '{$expression}' not found in profile data, returning original");
        return ['success' => false, 'message' => "Variable '$expression' not found in profile data"];
    } catch (Exception $e) {
        error_log("YAML Expression Error - '{$expression}': {$e->getMessage()}");
        return ['success' => false, 'message' => $e->getMessage()];
    }
}

// Normalize text for LaTeX/pdflatex safety: strip problematic Unicode and expand literals
function normalizeRmdTextForLatex($content, $contextLabel = 'content')
{
    $original = $content;

    // Toggle individual normalizations for phased testing
    $normalizeOptions = [
        'literal_newline_escape' => true,   // convert literal "\n" escapes (not commands) to newlines
        'unicode_spaces'          => true,   // collapse NBSP and U+2000–U+200B, U+2028/2029 to spaces
        'care_of_symbol'          => true,   // U+2105 -> c/o
        'checkbox_glyphs'         => true,   // legacy U+F06F -> [ ]
        'bullet_glyph'            => true,   // U+2022 -> "- "
        'collapse_invisible'      => true    // final catchall collapse of invisible separators
    ];

    // Convert only standalone literal \n escape sequences (not commands like \newpage)
    if ($normalizeOptions['literal_newline_escape']) {
        // Protect real LaTeX commands before converting literal \n escapes
        $protected = [
            '\\newpage'   => '__PROTECT_NEWPAGE__',
            '\\newline'   => '__PROTECT_NEWLINE__',
            '\\linebreak' => '__PROTECT_LINEBREAK__'
        ];
        $content = strtr($content, $protected);

        // Convert any literal \n (not just before letters) to actual newlines
        $content = preg_replace('/\\n/', "\n", $content);

        // Restore protected commands
        $content = strtr($content, array_flip($protected));
    }

    // Replace specific problematic glyphs with ASCII-safe equivalents
    $glyphMap = [];
    if ($normalizeOptions['unicode_spaces']) {
        $glyphMap += [
            "\u{00A0}" => ' ',      // non-breaking space
            "\u{2000}" => ' ',      // en/em/quads and similar spaces
            "\u{2001}" => ' ',
            "\u{2002}" => ' ',
            "\u{2003}" => ' ',
            "\u{2004}" => ' ',
            "\u{2005}" => ' ',
            "\u{2006}" => ' ',
            "\u{2007}" => ' ',
            "\u{2008}" => ' ',
            "\u{2009}" => ' ',
            "\u{200A}" => ' ',
            "\u{200B}" => ' ',
            "\u{2028}" => ' ',      // line separator
            "\u{2029}" => ' ',      // paragraph separator
        ];
    }
    if ($normalizeOptions['care_of_symbol']) {
        $glyphMap["\u{2105}"] = 'c/o';
    }
    if ($normalizeOptions['checkbox_glyphs']) {
        $glyphMap["\u{F06F}"] = '[ ]';    // checkbox glyph (FontAwesome-style)
    }
    if ($normalizeOptions['bullet_glyph']) {
        $glyphMap["\u{2022}"] = '- ';
    }
    if (!empty($glyphMap)) {
        $content = strtr($content, $glyphMap);
    }

    // Collapse any remaining invisible Unicode separators to spaces
    if ($normalizeOptions['collapse_invisible']) {
        $content = preg_replace('/[\x{2000}-\x{200B}\x{2028}\x{2029}]/u', ' ', $content);
    }

    if ($original !== $content) {
        error_log("prepareRmdDocument: [NORMALIZE] Sanitized characters in {$contextLabel}");
    }

    return $content;
}

// Detect unevaluated template expressions that must not reach Rmd generation
function detectUnevaluatedTemplateExpressions($content, $contextLabel = 'content')
{
    $patterns = [
        '/\{[^}]*ifThen\s*\(/i',          // Legacy ifThen expressions
        '/\{[^}]*ifElse\s*\(/i',          // Legacy ifElse expressions
        '/\{[^}]*evalExpressions?\s*\(/i', // Direct evalExpressions calls
        '/\{[^\n{}]*\.[^\n{}]*\}/'      // Dot-path template tokens like {profile.name}
    ];

    $findings = [];
    foreach ($patterns as $pattern) {
        if (preg_match($pattern, $content, $match)) {
            $snippet = isset($match[0]) ? $match[0] : $pattern;
            // Trim snippet to a reasonable length for UI visibility
            if (strlen($snippet) > 160) {
                $snippet = substr($snippet, 0, 157) . '...';
            }
            $findings[] = "$contextLabel contains unevaluated template expression: $snippet";
        }
    }

    return $findings;
}

function getPublicationPreparationSnapshot(string $assn_ID, string $entry, array $context): string
{
    global $path_userfiles, $path_gendocs_abs, $composition_tuning, $ai_model, $ai_legal_model, $ai_model_strategy;
    $profileId = (string)($context['profileAssociationId'] ?? $assn_ID);
    if (!preg_match('/^[A-Za-z0-9_-]+$/D', $profileId)) {
        throw new RuntimeException('Invalid association in publication preparation context.');
    }
    $authorMode = hoaIsAuthorMode();
    $authorId = $_SESSION['author_id'] ?? $assn_ID;
    $base = getFileOperationBasePath($assn_ID);
    $governingRoot = $authorMode ? getGoverningDataRoot($profileId) : rtrim((string)$path_userfiles, '/') . '/' . $profileId;
    $roots = [
        'publication' => ['path' => $authorMode ? $base : dirname($base . $entry), 'kind' => $authorMode ? 'templates' : 'document'],
        'shared_templates' => ['path' => getPubAuthorTemplatesPath(OUR_AUTHOR_ID), 'kind' => 'templates'],
        'profile' => ['path' => $path_userfiles . $profileId . '/Profile_' . $profileId . '.json', 'kind' => 'inputs'],
        'governing_documents' => ['path' => $governingRoot . '/governing_docs', 'kind' => 'inputs'],
        'legacy_governing_documents' => ['path' => $governingRoot . '/documents/governing_docs', 'kind' => 'inputs'],
        'legal_packages' => ['path' => $path_gendocs_abs . 'legal_packages', 'kind' => 'inputs'],
        'author_legal_packages' => ['path' => getAuthorfilesLegalPackagesPath($authorMode ? $authorId : OUR_AUTHOR_ID), 'kind' => 'inputs'],
        'pages' => ['path' => APP_ROOT . '/pages', 'kind' => 'code'],
        'javascript' => ['path' => APP_ROOT . '/js', 'kind' => 'code'],
        'engine' => ['path' => APP_ROOT . '/docs_factory/src', 'kind' => 'code'],
        'utilities' => ['path' => APP_ROOT . '/docs_factory/utilities', 'kind' => 'code'],
        'configuration' => ['path' => APP_ROOT . '/docs_factory/config.php', 'kind' => 'code'],
        'profile_schema' => ['path' => APP_ROOT . '/docs_factory/formfields.json', 'kind' => 'code'],
        'render_header' => ['path' => $path_gendocs_abs . 'R_header.yaml', 'kind' => 'code'],
    ];
    // Author test extraction creates derived topics during assembly; the source
    // documents, profile, legal packages, and models already fingerprint them.
    if (!$authorMode) {
        $roots['governing_topics'] = ['path' => $governingRoot . '/Govdoc_Modified', 'kind' => 'inputs'];
    }
    $context['mode'] = $authorMode ? 'author' : 'normal';
    $context['entry'] = $entry;
    $context['day'] = date('Y-m-d');
    $context['composition'] = $composition_tuning;
    $context['ai_models'] = [$ai_model, $ai_legal_model, $ai_model_strategy];
    return \HOAKit\PublicationPreparationCache::fingerprint($roots, $context);
}

/**
 * Combines resolved YAML and Markdown into a reusable master and fresh working Rmd.
 *
 * @param string|null $runtimeYamlContent Resolved metadata; never saved to source YAML
 * @param bool $forceRebuild Bypass the prepared Rmd cache
 * @return array Result with success, message, rmdPath, and cacheHit
 */
function prepareRmdDocument($assn_ID, $markdownPath, $yamlPath, $outputRmdPath, $runtimeYamlContent = null, $forceRebuild = false)
{
    error_log("prepareRmdDocument: START - assn_ID: $assn_ID, markdownPath: $markdownPath, yamlPath: $yamlPath");

    $result = [
        'success' => false,
        'message' => '',
        'rmdPath' => ''
    ];

    // Build full paths using mode-aware helper function
    $rel_pages_base_dir = getFileOperationBasePath($assn_ID);
    $fullMarkdownPath = $rel_pages_base_dir . validatePath($markdownPath);
    $fullYamlPath = $rel_pages_base_dir . validatePath($yamlPath);
    $fullOutputRmdPath = $rel_pages_base_dir . validatePath($outputRmdPath);

    error_log("prepareRmdDocument: Full paths - YAML: $fullYamlPath, Markdown: $fullMarkdownPath, Output: $fullOutputRmdPath");

    try {
        // Read the markdown file content
        if (!file_exists($fullMarkdownPath)) {
            throw new Exception("Input file not found: $markdownPath (full path: $fullMarkdownPath)");
        }
        $markdownContent = file_get_contents($fullMarkdownPath);
        if ($markdownContent === false) {
            throw new RuntimeException('Cannot read publication Markdown: ' . $markdownPath);
        }

        // Read the YAML file content (auto-create from R_header.yaml if missing and path matches *_YAML.yaml)
        if (!file_exists($fullYamlPath)) {
            $autoYamlCreated = false;
            if (str_ends_with($yamlPath, '_YAML.yaml')) {
                global $path_gendocs_abs;
                $templatePath = $path_gendocs_abs . 'R_header.yaml';
                if (file_exists($templatePath)) {
                    $templateContent = file_get_contents($templatePath);
                    if ($templateContent !== false) {
                        // Try to pull defaults from the markdown front matter
                        $yamlTitle = '';
                        $yamlSubtitle = '';
                        $yamlAuthor = '';
                        $yamlDate = date('F j, Y');
                        $markdownFront = '';
                        if (file_exists($fullMarkdownPath)) {
                            $markdownFront = file_get_contents($fullMarkdownPath);
                        }
                        if ($markdownFront && preg_match('/^---\s*\n(.*?)\n---/s', $markdownFront, $mFront)) {
                            $front = $mFront[1];
                            if (preg_match('/^title:\s*(.+)$/mi', $front, $mt)) {
                                $yamlTitle = trim($mt[1]);
                            }
                            if (preg_match('/^subtitle:\s*(.+)$/mi', $front, $msub)) {
                                $yamlSubtitle = trim($msub[1]);
                            }
                            if (preg_match('/^author:\s*(.+)$/mi', $front, $ma)) {
                                $yamlAuthor = trim($ma[1]);
                            }
                            if (preg_match('/^date:\s*(.+)$/mi', $front, $md)) {
                                $yamlDate = trim($md[1]);
                            }
                        }

                        $author_id = $_SESSION['author_id'] ?? '';
                        $processedTemplate = str_replace(
                            ['${title}', '${subtitle}', '${author}', '${author_id}', '${date}', '${targetPathFile}'],
                            [$yamlTitle, $yamlSubtitle, $yamlAuthor, $author_id, $yamlDate, dirname($markdownPath)],
                            $templateContent
                        );
                        $yamlDir = dirname($fullYamlPath);
                        if (!is_dir($yamlDir)) {
                            mkdir($yamlDir, 0777, true);
                        }
                        if (file_put_contents($fullYamlPath, $processedTemplate) !== false) {
                            $autoYamlCreated = true;
                            error_log("prepareRmdDocument: Auto-created YAML from R_header.yaml at $fullYamlPath");
                        }
                    }
                }
            }
            if (!$autoYamlCreated) {
                throw new Exception("YAML file not found: $yamlPath (full path: $fullYamlPath)");
            }
        }
        $yamlContent = file_get_contents($fullYamlPath);
        if ($yamlContent === false) {
            throw new RuntimeException('Cannot read publication YAML: ' . $yamlPath);
        }

        // If YAML exists but is missing expected sections (e.g., output block), regenerate from template once
        if ($yamlContent !== false && strpos($yamlContent, 'output:') === false && str_ends_with($yamlPath, '_YAML.yaml')) {
            global $path_gendocs_abs;
            $templatePath = $path_gendocs_abs . 'R_header.yaml';
            if (file_exists($templatePath)) {
                $templateContent = file_get_contents($templatePath);
                if ($templateContent !== false) {
                    $yamlTitle = '';
                    $yamlSubtitle = '';
                    $yamlAuthor = '';
                    $yamlDate = date('F j, Y');
                    $markdownFront = '';
                    if (file_exists($fullMarkdownPath)) {
                        $markdownFront = file_get_contents($fullMarkdownPath);
                    }
                    if ($markdownFront && preg_match('/^---\s*\n(.*?)\n---/s', $markdownFront, $mFront)) {
                        $front = $mFront[1];
                        if (preg_match('/^title:\s*(.+)$/mi', $front, $mt)) {
                            $yamlTitle = trim($mt[1]);
                        }
                        if (preg_match('/^subtitle:\s*(.+)$/mi', $front, $msub)) {
                            $yamlSubtitle = trim($msub[1]);
                        }
                        if (preg_match('/^author:\s*(.+)$/mi', $front, $ma)) {
                            $yamlAuthor = trim($ma[1]);
                        }
                        if (preg_match('/^date:\s*(.+)$/mi', $front, $md)) {
                            $yamlDate = trim($md[1]);
                        }
                    }
                    $author_id = $_SESSION['author_id'] ?? '';
                    $regenerated = str_replace(
                        ['${title}', '${subtitle}', '${author}', '${author_id}', '${date}', '${targetPathFile}'],
                        [$yamlTitle, $yamlSubtitle, $yamlAuthor, $author_id, $yamlDate, dirname($markdownPath)],
                        $templateContent
                    );
                    if (file_put_contents($fullYamlPath, $regenerated) !== false) {
                        $yamlContent = $regenerated;
                        error_log("prepareRmdDocument: Regenerated YAML from template because output block missing: $fullYamlPath");
                    }
                }
            }
        }

        if ($runtimeYamlContent !== null && (!is_string($runtimeYamlContent) || trim($runtimeYamlContent) === '')) {
            throw new Exception('Resolved publication YAML must be a non-empty string.');
        }
        $deliveryYaml = $runtimeYamlContent ?? $yamlContent;
        $deliveryProperties = \Symfony\Component\Yaml\Yaml::parse(
            trim(preg_replace('/^---\s*\R|\R---\s*$/', '', trim($deliveryYaml))),
            \Symfony\Component\Yaml\Yaml::PARSE_CUSTOM_TAGS
        );
        if (!is_array($deliveryProperties)) {
            throw new Exception('Publication YAML must contain properties.');
        }
        if (isset($deliveryProperties['customize']) && !is_bool($deliveryProperties['customize'])) {
            throw new Exception('Customize must be checked or unchecked.');
        }
        $allowUnevaluatedExpressions = ($deliveryProperties['customized'] ?? true) === false ||
            ($deliveryProperties['customize'] ?? true) === false;

        // The browser resolves publication fields with the active profile. Only the
        // generated Rmd receives this copy; the author's source YAML stays reusable.
        if ($runtimeYamlContent !== null) {
            $yamlContent = $runtimeYamlContent;
        } elseif (!$allowUnevaluatedExpressions) {
            $yamlContent = processYamlTemplateExpressions($yamlContent, $assn_ID);
        }

        $cache = new \HOAKit\PublicationPreparationCache(
            \HOAKit\PublicationPreparationCache::directoryForStorageRoot($rel_pages_base_dir)
        );
        $cacheMarkdownName = preg_replace('/^temp_hoakit_[a-f0-9]{32}_/i', '', basename($markdownPath));
        $cacheMarkdownPath = dirname($markdownPath) === '.' ? $cacheMarkdownName : dirname($markdownPath) . '/' . $cacheMarkdownName;
        $cacheSlot = 'rmd:' . $cacheMarkdownPath . ':' . $yamlPath;
        $cacheFingerprint = \HOAKit\PublicationPreparationCache::fingerprint(
            ['assembler' => ['path' => __FILE__, 'kind' => 'code'],
             'cache_engine' => ['path' => __DIR__ . '/../src/PublicationPreparationCache.php', 'kind' => 'code']],
            ['markdown' => $markdownContent, 'resolved_yaml' => \HOAKit\PublicationPreparationCache::yamlFingerprint($yamlContent),
             'allow_unevaluated_expressions' => $allowUnevaluatedExpressions]
        );
        $cachedRmd = $forceRebuild ? null : $cache->read($cacheSlot, $cacheFingerprint);
        if ($cachedRmd !== null) {
            // The converter may mutate this working file, never the cached master.
            \HOAKit\PublicationPreparationCache::writeAtomically($fullOutputRmdPath, $cachedRmd);
            return ['success' => true, 'message' => 'Reused prepared Rmd; restored a fresh conversion copy.',
                'rmdPath' => $outputRmdPath, 'cacheHit' => true];
        }

        // Convert format indicators if needed
        //$yamlContent = convert_format_indicators($yamlContent);

        // Ensure the YAML content has correct delimiters
        // Strip any existing delimiters more carefully
        $yamlContent = trim($yamlContent);

        // Remove leading --- if present
        if (substr($yamlContent, 0, 3) === '---') {
            $yamlContent = substr($yamlContent, 3);
        }

        // Remove trailing --- more robustly - handle blank lines
        $lines = explode("\n", $yamlContent);

        // Remove empty lines and --- from the end
        while (count($lines) > 0) {
            $lastLine = trim(end($lines));
            if ($lastLine === '' || $lastLine === '---') {
                array_pop($lines);
            } else {
                break;
            }
        }
        $yamlContent = implode("\n", $lines);


        $yamlContent = trim($yamlContent);

        $yamlContent = preg_replace_callback(
            '/^(titlepage[ \t]*:[ \t]*)([\'"]?)(yes|no)\2(?=[ \t]*(?:#|\r?$))/mi',
            static fn($match) => $match[1] . (strtolower($match[3]) === 'yes' ? 'true' : 'false'),
            $yamlContent
        );

        // Strip any existing YAML front matter from the markdown file
        $markdownContent = strip_yaml_front_matter($markdownContent);

        // Preprocess images in the markdown content for Pandoc
        $markdownContent = preprocess_images_for_pandoc_php($markdownContent);

        // Fail fast only for YAML; log warnings for Markdown (evaluation happens later in pipeline)
        $yamlIssues = detectUnevaluatedTemplateExpressions($yamlContent, 'YAML');
        if (!$allowUnevaluatedExpressions && !empty($yamlIssues)) {
            throw new Exception("Unevaluated template expressions found before Rmd generation: " . implode('; ', $yamlIssues));
        }

        $markdownIssues = detectUnevaluatedTemplateExpressions($markdownContent, 'Markdown');
        if (!$allowUnevaluatedExpressions && !empty($markdownIssues)) {
            error_log("prepareRmdDocument: [WARN] Markdown contains unevaluated template expressions (will be handled in later evaluation): " . implode('; ', $markdownIssues));
        }

        // Sanitize YAML and markdown to avoid pdflatex-unfriendly glyphs
        $yamlContent = normalizeRmdTextForLatex($yamlContent, 'YAML');
        $markdownContent = normalizeRmdTextForLatex($markdownContent, 'Markdown');

        // Combine with proper delimiters
        $combinedRmdContent = "---\n" . $yamlContent . "\n---\n\n" . $markdownContent;

        // Create output directory if needed
        $outputDir = dirname($fullOutputRmdPath);
        if (!is_dir($outputDir)) {
            mkdir($outputDir, 0777, true);
        }

        // Write the combined content to the output Rmd file
        $cache->write($cacheSlot, $cacheFingerprint, $combinedRmdContent);
        \HOAKit\PublicationPreparationCache::writeAtomically($fullOutputRmdPath, $combinedRmdContent);
        if (is_file($fullOutputRmdPath)) {
            $result['success'] = true;
            $result['message'] = 'Rmd file prepared successfully';
            $result['rmdPath'] = $outputRmdPath;
            $result['cacheHit'] = false;
        } else {
            $result['message'] = 'Failed to write combined Rmd file';
        }
    } catch (Exception $e) {
        error_log("prepareRmdDocument: ERROR - " . $e->getMessage());
        $result['message'] = $e->getMessage();
    }

    error_log("prepareRmdDocument: COMPLETE - Success: " . ($result['success'] ? 'true' : 'false') . ", Message: " . $result['message']);
    return $result;
}

/**
 * Converts an Rmd file to the specified format
 * 
 * @param string $assn_ID Association ID
 * @param string $rmdPath Relative path to Rmd file
 * @param string $format Output format (html, pdf, docx, etc.)
 * @return array Result with success status and output file path
 */
function convertRmdToFormat($assn_ID, $rmdPath, $format)
{
    // This function would call your existing conversion utility
    // but handle all the common logic between edit.php and publish.php

    $result = [
        'success' => false,
        'message' => '',
        'output_file' => ''
    ];

    // Prepare form data for the conversion request
    $formData = [
        'assn_ID' => $assn_ID,
        'markdownFile' => $rmdPath,
        'format' => $format
    ];

    // Make the request to convert_md.php
    // This could be done via internal PHP function call or via HTTP request
    // For now, we'll use curl to make an HTTP request to your existing utility

    global $convert_util;
    $url = $_SERVER['REQUEST_SCHEME'] . '://' . $_SERVER['HTTP_HOST'] . $convert_util;

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $formData);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode == 200) {
        $responseData = json_decode($response, true);
        if ($responseData && isset($responseData['success'])) {
            return $responseData;
        } else {
            $result['message'] = 'Invalid response from conversion utility';
        }
    } else {
        $result['message'] = "HTTP error $httpCode from conversion utility";
    }

    return $result;
}

// Helper function to add directory contents to ZIP file


// Helper function to recursively copy a directory
/** OS and editor artifacts that must never be copied into a user's document folder. */
function isCopyableTemplateEntry(string $name): bool
{
    if ($name === '.DS_Store' || $name === 'Thumbs.db') {
        return false;
    }

    // AppleDouble sidecars and Word lock files.
    return !str_starts_with($name, '._') && !str_starts_with($name, '~$');
}

/** Finder/iCloud conflict copies are usually "Name 2.ext" beside "Name.ext". */
function isConflictCopyWithBaseSibling(string $fullPath): bool
{
    $name = basename($fullPath);
    if (!preg_match('/^(.*)\s+(\d+)(\.[^.]*)?$/', $name, $m)) {
        return false;
    }

    $base = rtrim((string)$m[1]);
    $ext = (string)($m[3] ?? '');
    if ($base === '') {
        return false;
    }

    $dir = dirname($fullPath);
    $baseSibling = $dir . '/' . $base . $ext;

    return file_exists($baseSibling);
}

function copyDirectory($source, $dest, bool $excludeCatalogExamples = false)
{
    require_once __DIR__ . '/publication_retirement.php';
    assertCatalogDevelopmentWrite($dest);
    if (!is_dir($source)) {
        throw new InvalidArgumentException("Source directory does not exist: $source");
    }

    // Create the destination directory if it doesn't exist
    if (!is_dir($dest)) {
        if (!mkdir($dest, 0777, true)) {
            throw new RuntimeException("Failed to create destination directory: $dest");
        }
    }

    $iterator = new \RecursiveIteratorIterator(
        new \RecursiveCallbackFilterIterator(
            new \RecursiveDirectoryIterator($source, \RecursiveDirectoryIterator::SKIP_DOTS),
            static fn(\SplFileInfo $item, string $key, \RecursiveDirectoryIterator $directory): bool =>
                !$excludeCatalogExamples || !$item->isDir() || $directory->getSubPathname() !== 'examples'
        ),
        \RecursiveIteratorIterator::SELF_FIRST
    );

    foreach ($iterator as $item) {
        if (!isCopyableTemplateEntry($item->getFilename())) {
            continue;
        }

        if (isConflictCopyWithBaseSibling($item->getPathname())) {
            continue;
        }

        $targetPath = $dest . '/' . $iterator->getSubPathname();
        if ($item->isDir()) {
            if (!is_dir($targetPath)) {
                if (!mkdir($targetPath)) {
                    throw new RuntimeException("Failed to create directory: $targetPath");
                }
            }
        } else {
            // Cloud-synced sources can fail mid-read (macOS dataless files), so name the
            // offending file instead of reporting a bare failure.
            if (!@copy($item->getPathname(), $targetPath)) {
                $last = error_get_last();
                $detail = ($last && !empty($last['message'])) ? ' — ' . $last['message'] : '';
                throw new RuntimeException('Failed to copy file: ' . $iterator->getSubPathname() . $detail);
            }
        }
    }
}
// Add helper function to delete directory and its contents
function deleteDirectory($dir)
{
    require_once __DIR__ . '/publication_retirement.php';
    assertCatalogDevelopmentWrite($dir);
    if (!is_dir($dir)) {
        return true;
    }
    $files = array_diff(scandir($dir), ['.', '..']);
    foreach ($files as $file) {
        $path = $dir . '/' . $file;

        if (is_dir($path) && !is_link($path)) {
            deleteDirectory($path);
        } else {
            @unlink($path);
        }
    }
    if (@rmdir($dir)) {
        return true;
    }
    // rmdir() can fail if the OS (e.g. Finder/Spotlight on macOS) recreated a
    // .DS_Store or similar file in the moment between the scan above and here.
    // Sweep once more and retry before giving up.
    foreach (array_diff(scandir($dir) ?: [], ['.', '..']) as $straggler) {
        @unlink($dir . '/' . $straggler);
    }
    return @rmdir($dir);
}

// Function to validate path to prevent directory traversal
function validatePath($fpath)
{
    $original_path = $fpath;
    $fpath = ltrim($fpath, '/');    // Remove any leading slashes
    // Replace any occurrences of .. (parent directory) with an empty string
    $fpath = str_replace('..', '', $fpath); // Remove any occurrences of .. (parent directory)


    global $rel_pages_base_dir, $path_authorfiles;
    require_once __DIR__ . '/publication_retirement.php';
    if (empty($GLOBALS['catalog_file_request_read_only'])) {
        guardCatalogWritePaths([$rel_pages_base_dir . $fpath], $path_authorfiles);
    }
    return $fpath;
}

function getFileList($fullPathToList)
{
    $flist = []; // Initialize an empty array to hold the file list
    global $rel_pages_base_dir;

    $realFullPath = realpath($fullPathToList);
    $realBasePath = realpath($rel_pages_base_dir);

    // If target directory doesn't exist, check if parent directory is valid
    if ($realFullPath === false) {
        $parentDir = dirname($fullPathToList);
        $realParentPath = realpath($parentDir);
        if ($realParentPath === false || $realBasePath === false || strpos($realParentPath, $realBasePath) !== 0) {
            return ['error' => 'Access Denied: Invalid path.']; // Return error structure
        }
        // If we get here, parent is valid but target doesn't exist
        return ['error' => 'Directory does not exist.'];
    } else {
        // Directory exists, do normal security check
        if ($realBasePath === false || strpos($realFullPath, $realBasePath) !== 0) {
            return ['error' => 'Access Denied: Invalid path.']; // Return error structure
        }
    }

    if (is_dir($fullPathToList)) { // Check if the target directory exists
        // Author mode hides each template's managed common/ folder; shared files are edited in common_content.
        $hideSharedCopies = hoaIsAuthorMode() && $realBasePath !== false && $realFullPath !== false
            && dirname($realFullPath) === $realBasePath && !sharedContentIsLibraryFolder(basename($realFullPath));
        if ($handle = opendir($fullPathToList)) {  // Open the target directory
            while (false !== ($entry = readdir($handle))) {
                // Skip the current and parent directory entries and hidden files
                // Also skip files starting with underscore or containing "INVISIBLE"
                $isDir = is_dir(rtrim($fullPathToList, '/') . '/' . $entry);
                if ($hideSharedCopies && $isDir && strcasecmp($entry, SHARED_CONTENT_TEMPLATE_FOLDER) === 0) {
                    continue;
                }

                if (
                    $entry != "." && $entry != ".." &&
                    ($isDir || ($entry[0] !== '.' && $entry[0] !== '_' && $entry[0] !== '~' &&
                        stripos($entry, 'INVISIBLE') === false))
                ) {

                    $itemFullPath = rtrim($fullPathToList, '/') . '/' . $entry;

                    $modTime = file_exists($itemFullPath) ? filemtime($itemFullPath) : null;
                    $itemType = $isDir ? 'directory' : 'file';

                    // Get file info
                    $fileInfo = [
                        'name' => $entry,
                        'type' => $itemType,
                        'is_symlink' => is_link($itemFullPath),
                        'size' => $isDir ? null : filesize($itemFullPath),
                        'modified' => $modTime
                    ];
                    array_push($flist, $fileInfo);
                }
            }
            closedir($handle);
        } else {
            return ['error' => 'Could not open directory.'];
        }
    } else {
        return ['error' => 'Directory does not exist.'];
    }
    return ['files' => $flist];
}

// Write a generated document to a file on the server
function saveToFile($assn_ID, $full_path, $content)
{
    global $path_authorfiles;
    require_once __DIR__ . '/publication_retirement.php';
    guardCatalogWritePaths([$full_path], $path_authorfiles);
    $directory = dirname($full_path) . "/";   // Get full
    if (!is_dir($directory)) {  // Ensure the directory exists
        if (!mkdir($directory, 0777, true)) { // Create directories recursively
            http_response_code(500);
            //echo "Failed to create directories for the file: $directory";
            return false;
        }
    }

    // Write the content to the file
    if (file_put_contents($full_path, $content) === false) {
        http_response_code(500);
        //echo "Failed to save the file: $full_path";
        return false;    // Return failure
    }
    return true;    // Return success
}

// Function to create a new folder
function createFolder($assn_ID, $path, $folderName)
{
    global $rel_pages_base_dir;

    // Validate the folder name to prevent directory traversal
    $folderName = validatePath($folderName);
    if (empty($folderName) || $folderName === '.' || $folderName === '..') {
        return ['success' => false, 'error' => 'Invalid folder name.'];
    }

    $fullPath = rtrim($path, '/') . '/' . $folderName;

    // Security check to prevent creating folders outside the user's directory
    // Use the parent directory for realpath check since the target folder might not exist yet
    $parentDir = dirname($fullPath);
    $realParentDir = realpath($parentDir);
    $realBaseDir = realpath($rel_pages_base_dir);

    if ($realParentDir === false || $realBaseDir === false || strpos($realParentDir, $realBaseDir) !== 0) {
        return ['success' => false, 'error' => 'Access denied: Invalid path.'];
    }

    if (!is_dir($fullPath)) {
        if (mkdir($fullPath, 0777, true)) {
            return ['success' => true];
        } else {
            return ['success' => false, 'error' => 'Failed to create folder.'];
        }
    } else {
        // Folder already exists - this is OK for our use case
        return ['success' => true];
    }
}

// Helper function to strip YAML front matter from a string
function strip_yaml_front_matter($content)
{
    // Check if content starts with '---' which indicates YAML front matter
    if (!is_string($content) || trim($content) === '') {
        return $content;
    }

    $lines = explode("\n", $content);

    // Check if the first line is the YAML delimiter
    if (count($lines) < 2 || trim($lines[0]) !== '---') {
        return $content; // No YAML front matter found
    }

    // Find the closing '---'
    $end_index = -1;
    for ($i = 1; $i < count($lines); $i++) {
        if (trim($lines[$i]) === '---') {
            $end_index = $i;
            break;
        }
    }

    // If we found a closing delimiter, return everything after it
    if ($end_index > 0) {
        return implode("\n", array_slice($lines, $end_index + 1));
    }

    // No valid YAML front matter found
    return $content;
}

/* function convert_format_indicators($yamlContent)
{
    // This regex finds patterns like 'format:parameter:' and converts to 'format.parameter:'
    $pattern = '/([a-zA-Z0-9_]+):([a-zA-Z0-9_]+):/';
    $replacement = '$1.$2:';

    return preg_replace($pattern, $replacement, $yamlContent);
}
 */

/**
 * Convert field codes to JavaScript template literals (Step 2)
 * 
 * This function takes markdown content with field codes and converts them
 * to JavaScript template literal format for dynamic document generation.
 * 
 * @param string $markdownContent Markdown content with field codes
 * @param string $sessionId Optional session ID for progress tracking
 * @return array Result with JavaScript template
 */
function convertFieldCodesToMarkdownTemplate($markdownContent, $sessionId = null)
{

    if ($sessionId) {
        updateConversionProgress($sessionId, 10, 'Starting template conversion...');
    }

    $result = [
        'success' => true,
        'template' => '',
        'fieldReferences' => [],
        'conversionLog' => [],
        'warnings' => []
    ];

    $log = &$result['conversionLog'];
    $warnings = &$result['warnings'];

    $log[] = "Step 2: Converting field codes to JavaScript template literals";

    // Start with the markdown content
    $template = $markdownContent;

    // Track all field references found
    $fieldReferences = [];

    if ($sessionId) {
        updateConversionProgress($sessionId, 30, 'Processing MERGEFIELD codes...');
    }

    // Convert MERGEFIELD codes to JavaScript template expressions
    // Pattern 1: { MERGEFIELD field_name } -> ${field_name}
    $mergeFieldPattern = '/\{\s*MERGEFIELD\s+([^\s\}\\\\]+)/';
    $template = preg_replace_callback($mergeFieldPattern, function ($matches) use (&$fieldReferences) {
        $fieldName = $matches[1];
        $fieldReferences[] = $fieldName;
        return '${' . $fieldName . '}';
    }, $template);

    // Pattern 2: Handle MERGEFIELD with extra spaces: { MERGEFIELD field_name }
    $mergeFieldPatternSpaced = '/\{\s+MERGEFIELD\s+([^\s\}\\\\]+)/';
    $template = preg_replace_callback($mergeFieldPatternSpaced, function ($matches) use (&$fieldReferences) {
        $fieldName = $matches[1];
        $fieldReferences[] = $fieldName;
        return '${' . $fieldName . '}';
    }, $template);

    // Pattern 3: Handle broken MERGEFIELDs (field name missing) - for debugging
    $brokenMergeFieldPattern = '/\{\s*MERGEFIELD\s*\}/';
    $brokenCount = preg_match_all($brokenMergeFieldPattern, $template, $brokenMatches);
    if ($brokenCount > 0) {
        $log[] = "WARNING: Found $brokenCount broken MERGEFIELD codes (missing field names)";
    }

    $log[] = "Converted " . count($fieldReferences) . " MERGEFIELD references";

    if ($sessionId) {
        updateConversionProgress($sessionId, 60, 'Processing IF statements...');
    }

    // Convert IF statements to JavaScript ternary operators
    // This is more complex as IF statements can be nested
    $template = convertIfStatementsToJavaScript($template, $fieldReferences, $log, $warnings);

    if ($sessionId) {
        updateConversionProgress($sessionId, 80, 'Finalizing template...');
    }

    // Wrap the entire content in a template literal
    $template = "const documentTemplate = `\n" . $template . "\n`;";

    // Remove duplicate field references
    $fieldReferences = array_unique($fieldReferences);
    sort($fieldReferences);

    $log[] = "Template conversion completed";
    $log[] = "Found " . count($fieldReferences) . " unique field references";

    $result['template'] = $template;
    $result['fieldReferences'] = $fieldReferences;

    if ($sessionId) {
        updateConversionProgress($sessionId, 100, 'Template conversion completed');
    }

    return $result;
}

/**
 * Convert IF statements to JavaScript ternary operators using stack-based parsing
 * Based on the recursive expression evaluation approach from generate.php
 */
function convertIfStatementsToJavaScript($content, &$fieldReferences, &$log, &$warnings)
{
    $log[] = "Starting stack-based IF statement conversion...";
    $originalCount = preg_match_all('/\{\s*IF\s+/', $content, $matches);
    $log[] = "Found $originalCount IF statements to process";

    // Use stack-based recursive parsing similar to evalExpressions approach
    $content = parseAndConvertIfStatements($content, $fieldReferences, $log, $warnings);

    $finalCount = preg_match_all('/\{\s*IF\s+/', $content, $matches);
    $convertedCount = $originalCount - $finalCount;

    if ($finalCount > 0) {
        $warnings[] = "Warning: $finalCount IF statements could not be converted (complex patterns)";
        $log[] = "Warning: $finalCount unconverted IF statements remain";

        // Log examples of remaining unconverted patterns for debugging
        preg_match_all('/\{\s*IF\s+[^}]*\}/', $content, $remainingMatches, PREG_SET_ORDER);
        $sampleCount = min(3, count($remainingMatches[0]));
        for ($i = 0; $i < $sampleCount; $i++) {
            $sample = substr($remainingMatches[0][$i], 0, 100) . (strlen($remainingMatches[0][$i]) > 100 ? '...' : '');
            $log[] = "Unconverted IF example " . ($i + 1) . ": " . $sample;
        }
    }

    $log[] = "Successfully converted $convertedCount IF statements";

    return $content;
}

/**
 * Stack-based recursive parser for IF statements
 */
function parseAndConvertIfStatements($text, &$fieldReferences, &$log, &$warnings)
{
    $log[] = "Starting stack-based IF statement parsing...";

    // Find all IF statement positions using stack-based parsing
    $ifStatements = findIfStatements($text, $log);

    if (empty($ifStatements)) {
        $log[] = "No IF statements found to convert";
        return $text;
    }

    $log[] = "Found " . count($ifStatements) . " IF statements to process";

    // Sort IF statements in reverse order (right-to-left) for proper nested evaluation
    usort($ifStatements, function ($a, $b) {
        return $b['start'] - $a['start'];
    });

    // Process each IF statement from right-to-left
    foreach ($ifStatements as $ifStatement) {
        $originalStatement = substr($text, $ifStatement['start'], $ifStatement['length']);
        $convertedStatement = convertSingleIfStatement($originalStatement, $fieldReferences, $log, $warnings);

        if ($convertedStatement !== $originalStatement) {
            // Replace the IF statement with the converted version
            $text = substr($text, 0, $ifStatement['start']) .
                $convertedStatement .
                substr($text, $ifStatement['start'] + $ifStatement['length']);
        }
    }

    return $text;
}

/**
 * Find all IF statements and their boundaries using stack-based parsing
 */
function findIfStatements($text, &$log)
{
    $ifStatements = [];
    $length = strlen($text);
    $i = 0;

    while ($i < $length) {
        // Look for start of IF statement
        if (
            substr($text, $i, 3) === '{IF' ||
            (substr($text, $i, 4) === '{ IF' && preg_match('/\{\s*IF\s+/', substr($text, $i, 10)))
        ) {

            // Find the matching closing brace using bracket counting
            $braceCount = 0;
            $start = $i;
            $current = $i;

            while ($current < $length) {
                if ($text[$current] === '{') {
                    $braceCount++;
                } elseif ($text[$current] === '}') {
                    $braceCount--;
                    if ($braceCount === 0) {
                        // Found the matching closing brace
                        $ifStatements[] = [
                            'start' => $start,
                            'length' => $current - $start + 1,
                            'text' => substr($text, $start, $current - $start + 1)
                        ];
                        break;
                    }
                }
                $current++;
            }

            if ($braceCount > 0) {
                // Unmatched braces - skip this potential IF
                $log[] = "Warning: Unmatched braces in IF statement starting at position $start";
            }

            $i = $current + 1;
        } else {
            $i++;
        }
    }

    return $ifStatements;
}

/**
 * Convert a single IF statement to JavaScript ternary
 */
function convertSingleIfStatement($statement, &$fieldReferences, &$log, &$warnings)
{
    $log[] = "Converting IF statement: " . substr($statement, 0, 100) . (strlen($statement) > 100 ? '...' : '');

    // Remove outer braces and IF keyword
    $inner = trim(substr($statement, 1, -1)); // Remove { and }
    $inner = preg_replace('/^\s*IF\s+/', '', $inner); // Remove IF keyword

    // Try different IF statement patterns

    // Pattern 1: Complex AND with COMPARE - {= AND( {COMPARE {MERGEFIELD field} >= value}, {COMPARE {MERGEFIELD field} <= value} )} = 1 "text" "text"
    if (preg_match('/^\{\s*=\s*AND\(\s*\{\s*COMPARE\s+\{\s*MERGEFIELD\s+(\w+)\s*\}\s*(>=|<=|=|<|>)\s*(\d+)\s*\}\s*,\s*\{\s*COMPARE\s+\{\s*MERGEFIELD\s+(\w+)\s*\}\s*(>=|<=|=|<|>)\s*(\d+)\s*\}\s*\)\s*\}\s*=\s*1\s+"([^"]*(?:\{[^}]*\}[^"]*)*)"\s+"([^"]*)"\s*$/', $inner, $matches)) {

        $field1 = $matches[1];
        $op1 = $matches[2];
        $value1 = $matches[3];
        $field2 = $matches[4];
        $op2 = $matches[5];
        $value2 = $matches[6];
        $trueText = $matches[7];
        $falseText = $matches[8];

        $fieldReferences[] = $field1;
        $fieldReferences[] = $field2;

        // Convert operators
        $jsOp1 = ($op1 === '=') ? '===' : $op1;
        $jsOp2 = ($op2 === '=') ? '===' : $op2;

        // Process any embedded IF statements in the true text
        $processedTrueText = processEmbeddedIfStatements($trueText, $fieldReferences, $log, $warnings);

        $result = '${(' . $field1 . ' ' . $jsOp1 . ' ' . $value1 . ' && ' . $field2 . ' ' . $jsOp2 . ' ' . $value2 . ') ? `' . addslashes($processedTrueText) . '` : "' . addslashes($falseText) . '"}';
        $log[] = "Converted complex AND-COMPARE IF: {$field1} {$jsOp1} {$value1} && {$field2} {$jsOp2} {$value2}";
        return $result;
    }

    // Pattern 2: Simple MERGEFIELD equality with spaced syntax - { MERGEFIELD field } = "value" "text1" "text2"
    if (preg_match('/^\{\s*MERGEFIELD\s+(\w+)\s*\}\s*=\s*"([^"]*)"\s+"([^"]*)"\s+"([^"]*)"\s*$/', $inner, $matches)) {
        $fieldName = $matches[1];
        $value = $matches[2];
        $trueText = $matches[3];
        $falseText = $matches[4];

        $fieldReferences[] = $fieldName;

        $result = '${' . $fieldName . ' === "' . addslashes($value) . '" ? "' . addslashes($trueText) . '" : "' . addslashes($falseText) . '"}';
        $log[] = "Converted spaced MERGEFIELD IF: {$fieldName} === \"{$value}\"";
        return $result;
    }

    // Pattern 3: Handle MERGEFIELD with extra spaces: { MERGEFIELD field_name }
    $mergeFieldPatternSpaced = '/\{\s+MERGEFIELD\s+([^\s\}\\\\]+)/';
    $template = preg_replace_callback($mergeFieldPatternSpaced, function ($matches) use (&$fieldReferences) {
        $fieldName = $matches[1];
        $fieldReferences[] = $fieldName;
        return '${' . $fieldName . '}';
    }, $statement);

    // Pattern 4: Boolean field checks with MERGEFIELD: {MERGEFIELD field} = "true" "text1" "text2"
    if (preg_match('/^\{\s*MERGEFIELD\s+(\w+)\s*\}\s*=\s*"(true|false)"\s+"([^"]*)"\s+"([^"]*)"\s*$/', $inner, $matches)) {
        $fieldName = $matches[1];
        $boolValue = $matches[2];
        $trueText = $matches[3];
        $falseText = $matches[4];

        $fieldReferences[] = $fieldName;

        $result = '${' . $fieldName . ' === "' . $boolValue . '" ? "' . addslashes($trueText) . '" : "' . addslashes($falseText) . '"}';
        $log[] = "Converted boolean MERGEFIELD IF: {$fieldName} === \"{$boolValue}\"";
        return $result;
    }

    // Pattern 5: Simple field equality: field = "value" "text1" "text2"
    if (preg_match('/^(\w+)\s*=\s*"([^"]*)"\s+"([^"]*)"\s+"([^"]*)"\s*$/', $inner, $matches)) {
        $fieldName = $matches[1];
        $value = $matches[2];
        $trueText = $matches[3];
        $falseText = $matches[4];

        $fieldReferences[] = $fieldName;

        $result = '${' . $fieldName . ' === "' . addslashes($value) . '" ? "' . addslashes($trueText) . '" : "' . addslashes($falseText) . '"}';
        $log[] = "Converted simple field IF: {$fieldName} === \"{$value}\"";
        return $result;
    }

    // Pattern 6: Mathematical expressions with PAGE - {=MOD( {PAGE \* arabic}, 2)} = 1 "text1" "text2"
    if (preg_match('/^\{\s*=\s*MOD\(\s*\{\s*PAGE\s*\\\\?\s*\*\s*arabic\s*\}\s*,\s*(\d+)\s*\)\s*\}\s*=\s*(\d+)\s+"([^"]*)"\s+"([^"]*)"\s*$/', $inner, $matches)) {
        $modValue = $matches[1];
        $compareValue = $matches[2];
        $trueText = $matches[3];
        $falseText = $matches[4];

        // Add page reference (assuming it's available as a variable)
        $fieldReferences[] = 'page';

        $result = '${(page % ' . $modValue . ') === ' . $compareValue . ' ? "' . addslashes($trueText) . '" : "' . addslashes($falseText) . '"}';
        $log[] = "Converted PAGE MOD IF: (page % {$modValue}) === {$compareValue}";
        return $result;
    }

    // Pattern 7: Variable syntax IF statements - ${field}= "value" "text1" "text2"
    if (preg_match('/^\s*\$\{(\w+)\}\s*=\s*"([^"]*)"\s+"([^"]*)"\s+"([^"]*)"\s*$/', $inner, $matches)) {
        $fieldName = $matches[1];
        $value = $matches[2];
        $trueText = $matches[3];
        $falseText = $matches[4];

        $fieldReferences[] = $fieldName;

        $result = '${' . $fieldName . ' === "' . addslashes($value) . '" ? "' . addslashes($trueText) . '" : "' . addslashes($falseText) . '"}';
        $log[] = "Converted variable syntax IF: {$fieldName} === \"{$value}\"";
        return $result;
    }

    // Pattern 7b: Variable syntax with escaped quotes - ${field} = \"value\" \"text1\" \"text2\"
    if (preg_match('/^\s*\$\{(\w+)\}\s*=\s*\\"([^\\"]*)\\"\s+\\"([^\\"]*)\\"\s+\\"([^\\"]*)\\"\s*$/', $inner, $matches)) {
        $fieldName = $matches[1];
        $value = $matches[2];
        $trueText = $matches[3];
        $falseText = $matches[4];

        $fieldReferences[] = $fieldName;

        $result = '${' . $fieldName . ' === "' . addslashes($value) . '" ? "' . addslashes($trueText) . '" : "' . addslashes($falseText) . '"}';
        $log[] = "Converted escaped quote variable syntax IF: {$fieldName} === \"{$value}\"";
        return $result;
    }

    // Pattern 7c: Flexible escaped quote pattern - ${field}=\"value\" \"text1\" \"text2\"
    if (preg_match('/^\s*\$\{(\w+)\}\s*=\s*\\"([^\\"]*)\\"\s*\\"([^\\"]*)\\"\s*\\"([^\\"]*)\\"\s*$/', $inner, $matches)) {
        $fieldName = $matches[1];
        $value = $matches[2];
        $trueText = $matches[3];
        $falseText = $matches[4];

        $fieldReferences[] = $fieldName;

        $result = '${' . $fieldName . ' === "' . addslashes($value) . '" ? "' . addslashes($trueText) . '" : "' . addslashes($falseText) . '"}';
        $log[] = "Converted flexible escaped quote variable syntax IF: {$fieldName} === \"{$value}\"";
        return $result;
    }

    // Pattern 7d: Mixed quote pattern - ${field} = "value" \"text1\" \"text2\"
    if (preg_match('/^\s*\$\{(\w+)\}\s*=\s*"([^"]*)"\s+\\\\\"([^\\\\\"]*)\\\\\"\s+\\\\\"([^\\\\\"]*)\\\\\"\s*$/', $inner, $matches)) {
        $fieldName = $matches[1];
        $value = $matches[2];
        $trueText = $matches[3];
        $falseText = $matches[4];

        $fieldReferences[] = $fieldName;

        $result = '${' . $fieldName . ' === "' . addslashes($value) . '" ? "' . addslashes($trueText) . '" : "' . addslashes($falseText) . '"}';
        $log[] = "Converted mixed quote variable syntax IF: {$fieldName} === \"{$value}\"";
        return $result;
    }

    // Pattern 7f: Mixed quote with variables - ${field} = "value" \"text with ${var}\" \"text2\"
    if (preg_match('/^\s*\$\{(\w+)\}\s*=\s*"([^"]*)"\s+\\\\\"(.*?)\\\\\"\s+\\\\\"(.*?)\\\\\"\s*$/', $inner, $matches)) {
        // This pattern allows for ${variable} content between escaped quotes
        $fieldName = $matches[1];
        $value = $matches[2];
        $trueText = $matches[3];
        $falseText = $matches[4];

        $fieldReferences[] = $fieldName;

        $result = '${' . $fieldName . ' === "' . addslashes($value) . '" ? "' . addslashes($trueText) . '" : "' . addslashes($falseText) . '"}';
        $log[] = "Converted mixed quote with variables IF: {$fieldName} === \"{$value}\"";
        return $result;
    }

    // Pattern 7e: Mixed quote pattern without space - ${field}= "value" \"text1\" \"text2\"
    if (preg_match('/^\s*\$\{(\w+)\}\s*=\s*"([^"]*)"\s*\\\\\"([^\\\\\"]*)\\\\\"\s*\\\\\"([^\\\\\"]*)\\\\\"\s*$/', $inner, $matches)) {
        $fieldName = $matches[1];
        $value = $matches[2];
        $trueText = $matches[3];
        $falseText = $matches[4];

        $fieldReferences[] = $fieldName;

        $result = '${' . $fieldName . ' === "' . addslashes($value) . '" ? "' . addslashes($trueText) . '" : "' . addslashes($falseText) . '"}';
        $log[] = "Converted mixed quote compact variable syntax IF: {$fieldName} === \"{$value}\"";
        return $result;
    }

    // Pattern 8: Variable syntax with numeric comparison - ${field}> 0 "text1" "text2"
    if (preg_match('/^\s*\$\{(\w+)\}\s*(>|>=|<|<=|<>)\s*(\d+)\s+"([^"]*)"\s+"([^"]*)"\s*$/', $inner, $matches)) {
        $fieldName = $matches[1];
        $operator = $matches[2];
        $value = $matches[3];
        $trueText = $matches[4];
        $falseText = $matches[5];

        $fieldReferences[] = $fieldName;

        // Convert operators
        $jsOperator = ($operator === '<>') ? '!==' : $operator;

        $result = '${' . $fieldName . ' ' . $jsOperator . ' ' . $value . ' ? "' . addslashes($trueText) . '" : "' . addslashes($falseText) . '"}';
        $log[] = "Converted variable numeric comparison IF: {$fieldName} {$jsOperator} {$value}";
        return $result;
    }

    // Pattern 9: Variable syntax with inequality - ${field}<> "value" "text1" "text2"
    if (preg_match('/^\$\{(\w+)\}\s*<>\s*"([^"]*)"\s+"([^"]*)"\s+"([^"]*)"\s*$/', $inner, $matches)) {
        $fieldName = $matches[1];
        $value = $matches[2];
        $trueText = $matches[3];
        $falseText = $matches[4];

        $fieldReferences[] = $fieldName;

        $result = '${' . $fieldName . ' !== "' . addslashes($value) . '" ? "' . addslashes($trueText) . '" : "' . addslashes($falseText) . '"}';
        $log[] = "Converted variable inequality IF: {$fieldName} !== \"{$value}\"";
        return $result;
    }

    // Pattern 9b: Malformed header with escaped quotes - ${field}= \"value\" \"text\"
    if (preg_match('/^\$\{(\w+)\}\s*=\s*\\"([^\\"]*)\\"\s+\\"([^\\"]*)\\"\s+\\"([^\\"]*)\\"\s*$/', $inner, $matches)) {
        $fieldName = $matches[1];
        $value = $matches[2];
        $text = $matches[3];

        $fieldReferences[] = $fieldName;

        $result = '${' . $fieldName . ' === "' . addslashes($value) . '" ? "' . addslashes($text) . '" : ""}';
        $log[] = "Converted escaped quote malformed header IF: {$fieldName} === \"{$value}\" (true case only)";
        $warnings[] = "Warning: Malformed IF statement for field '{$fieldName}' - assuming true case only";
        return $result;
    }

    // Pattern 9c: Mixed quote malformed header - ${field}= "value" \"text\"
    if (preg_match('/^\$\{(\w+)\}\s*=\s*"([^"]*)"\s+\\"([^\\"]*)\\"\s*$/', $inner, $matches)) {
        $fieldName = $matches[1];
        $value = $matches[2];
        $text = $matches[3];

        $fieldReferences[] = $fieldName;

        $result = '${' . $fieldName . ' === "' . addslashes($value) . '" ? "' . addslashes($text) . '" : ""}';
        $log[] = "Converted mixed quote malformed header IF: {$fieldName} === \"{$value}\" (true case only)";
        $warnings[] = "Warning: Malformed IF statement for field '{$fieldName}' - assuming true case only";
        return $result;
    }

    // Pattern 10: Incomplete patterns - ${field} or {field}
    if (preg_match('/^(?:\$\{(\w+)\}|\{\s*(\w+)\s*\})\s*$/', $inner, $matches)) {
        $fieldName = !empty($matches[1]) ? $matches[1] : $matches[2];

        if ($fieldName === 'document') {
            // Special case for document field - likely a document existence check
            $warnings[] = "Warning: Incomplete IF statement with 'document' field - leaving unconverted for manual review";
            $log[] = "Found incomplete IF with 'document' field - leaving unconverted";
            return $statement; // Return unchanged
        } else {
            // Assume it's a boolean check
            $fieldReferences[] = $fieldName;
            $result = '${' . $fieldName . ' ? "" : ""}'; // Default to empty strings
            $log[] = "Converted incomplete IF to boolean check: {$fieldName}";
            $warnings[] = "Warning: Incomplete IF statement for field '{$fieldName}' - assuming boolean check with empty outputs";
            return $result;
        }
    }

    // Pattern 10: AND-COMPARE pattern - {= AND( {COMPARE ${field} >= value}, {COMPARE ${field} <= value} )} = 1 "text1" "text2"
    if (preg_match('/^\s*\{\s*=\s*AND\(\s*\{COMPARE\s+\$\{(\w+)\}\s*(>=|<=|>|<|=)\s*(\d+)\}\s*,\s*\{COMPARE\s+\$\{(\w+)\}\s*(>=|<=|>|<|=)\s*(\d+)\}\s*\)\s*\}\s*=\s*1\s+"([^"]*)"\s+"([^"]*)"\s*$/', $inner, $matches)) {
        $field1 = $matches[1];
        $op1 = $matches[2];
        $val1 = $matches[3];
        $field2 = $matches[4];
        $op2 = $matches[5];
        $val2 = $matches[6];
        $trueText = $matches[7];
        $falseText = $matches[8];

        $fieldReferences[] = $field1;
        if ($field2 !== $field1) {
            $fieldReferences[] = $field2;
        }

        // Convert operators
        $jsOp1 = ($op1 === '=') ? '===' : $op1;
        $jsOp2 = ($op2 === '=') ? '===' : $op2;

        $result = '${(' . $field1 . ' ' . $jsOp1 . ' ' . $val1 . ' && ' . $field2 . ' ' . $jsOp2 . ' ' . $val2 . ') ? "' . addslashes($trueText) . '" : "' . addslashes($falseText) . '"}';
        $log[] = "Converted AND-COMPARE IF: ({$field1} {$jsOp1} {$val1} && {$field2} {$jsOp2} {$val2})";
        return $result;
    }

    // Pattern 11: OR-COMPARE pattern - {=OR( {COMPARE {COMPARE ${field}= "value"}}, {COMPARE ${field}= "value2"})} = 1 "text1" "text2"

    if (preg_match('/^\s*\{\s*=\s*OR\(\s*\{COMPARE\s+\{COMPARE\s+\$\{(\w+)\}\s*=\s*"([^"]*)"\}\}\s*,\s*\{COMPARE\s+\$\{(\w+)\}\s*=\s*"([^"]*)"\}\s*\)\s*\}\s*=\s*1\s+"([^"]*)"\s+"([^"]*)"\s*$/', $inner, $matches)) {
        $field1 = $matches[1];
        $val1 = $matches[2];
        $field2 = $matches[3];
        $val2 = $matches[4];
        $trueText = $matches[5];
        $falseText = $matches[6];

        $fieldReferences[] = $field1;
        if ($field2 !== $field1) {
            $fieldReferences[] = $field2;
        }

        $result = '${(' . $field1 . ' === "' . addslashes($val1) . '" || ' . $field2 . ' === "' . addslashes($val2) . '") ? "' . addslashes($trueText) . '" : "' . addslashes($falseText) . '"}';
        $log[] = "Converted OR-COMPARE IF: ({$field1} === \"{$val1}\" || {$field2} === \"{$val2}\")";
        return $result;
    }

    // Pattern 12: Nested AND-COMPARE pattern - {=AND( {COMPARE {COMPARE ${field}= "value"}}, {COMPARE ${field2}= "value2"})} = 1 "text1" "text2"
    if (preg_match('/^\s*\{\s*=\s*AND\(\s*\{COMPARE\s+\{COMPARE\s+\$\{(\w+)\}\s*=\s*"([^"]*)"\}\}\s*,\s*\{COMPARE\s+\$\{(\w+)\}\s*=\s*"([^"]*)"\}\s*\)\s*\}\s*=\s*1\s+"([^"]*)"\s+"([^"]*)"\s*$/', $inner, $matches)) {
        $field1 = $matches[1];
        $val1 = $matches[2];
        $field2 = $matches[3];
        $val2 = $matches[4];
        $trueText = $matches[5];
        $falseText = $matches[6];

        $fieldReferences[] = $field1;
        if ($field2 !== $field1) {
            $fieldReferences[] = $field2;
        }

        $result = '${(' . $field1 . ' === "' . addslashes($val1) . '" && ' . $field2 . ' === "' . addslashes($val2) . '") ? "' . addslashes($trueText) . '" : "' . addslashes($falseText) . '"}';
        $log[] = "Converted nested AND-COMPARE IF: ({$field1} === \"{$val1}\" && {$field2} === \"{$val2}\")";
        return $result;
    }

    // Pattern 13: Document reference patterns
    if (preg_match('/^\s*\{\s*IF\s+\{\s*document\s*\}\s*\}\s*$/', $inner)) {
        $log[] = "Converted document reference IF (removed)";
        return ''; // Empty document references are removed
    }

    // Pattern 14: Incomplete closing braces - missing true/false text and closing brace
    if (preg_match('/^\s*\{\s*IF\s+\$\{(\w+)\}\s*=\s*"([^"]*)"\s+"?([^"}]*)"?\s*\}?\s*$/', $inner, $matches)) {
        $field = $matches[1];
        $value = $matches[2];
        $trueText = isset($matches[3]) ? trim($matches[3], '"') : "";

        $fieldReferences[] = $field;

        if (!empty($trueText)) {
            $result = '${(' . $field . ' === "' . addslashes($value) . '") ? "' . addslashes($trueText) . '" : ""}';
            $log[] = "Converted incomplete IF with true text: $field === \"$value\"";
        } else {
            $result = '${(' . $field . ' === "' . addslashes($value) . '") ? "[conditional content]" : ""}';
            $log[] = "Converted incomplete IF (empty true text): $field === \"$value\"";
        }
        return $result;
    }

    // Pattern 15: Nested IF statements (simplified conversion)
    if (preg_match('/^\s*\{\s*IF\s+\$\{(\w+)\}\s*>\s*(\d+)\s+"([^"]*\{\s*IF[^}]*\}[^"]*)"([^}]*)\}\s*$/', $inner, $matches)) {
        $field = $matches[1];
        $value = $matches[2];
        $nestedContent = $matches[3];
        $falseText = isset($matches[4]) ? trim($matches[4], ' "') : "";

        $fieldReferences[] = $field;

        // For now, convert nested IF to a simplified version
        $simpleContent = preg_replace('/\{\s*IF[^}]*\}/', '[conditional text]', $nestedContent);
        $result = '${(' . $field . ' > ' . $value . ') ? "' . addslashes($simpleContent) . '" : "' . addslashes($falseText) . '"}';
        $log[] = "Converted nested IF (simplified): $field > $value";
        return $result;
    }

    // If no pattern matched, return unchanged with warning
    $warnings[] = "Warning: Could not convert IF statement pattern: " . substr($statement, 0, 100) . (strlen($statement) > 100 ? '...' : '');
    $log[] = "No conversion pattern matched for: " . substr($statement, 0, 100) . (strlen($statement) > 100 ? '...' : '');
    return $statement;
}

/**
 * Process embedded IF statements within text content
 */
function processEmbeddedIfStatements($text, &$fieldReferences, &$log, &$warnings)
{
    // Handle embedded IF statements with variable syntax: {IF ${field}= "value" " ${other}" "text"}
    $embeddedIFPattern = '/\{\s*IF\s+\$\{(\w+)\}\s*=\s*"([^"]*)"\s+"([^"]*)"\s+"([^"]*)"\s*\}/';
    $processedText = preg_replace_callback($embeddedIFPattern, function ($matches) use (&$fieldReferences, &$log) {
        $embeddedField = $matches[1];
        $embeddedValue = $matches[2];
        $embeddedTrue = $matches[3];
        $embeddedFalse = $matches[4];

        $fieldReferences[] = $embeddedField;

        // Convert any ${field} references in the embedded text
        $processedEmbeddedTrue = preg_replace('/\$\{(\w+)\}/', '${$1}', $embeddedTrue);
        $processedEmbeddedFalse = preg_replace('/\$\{(\w+)\}/', '${$1}', $embeddedFalse);

        // Extract field references from embedded text
        if (preg_match_all('/\$\{(\w+)\}/', $embeddedTrue . $embeddedFalse, $embeddedFieldMatches)) {
            foreach ($embeddedFieldMatches[1] as $embeddedFieldRef) {
                $fieldReferences[] = $embeddedFieldRef;
            }
        }

        $embeddedResult = '${' . $embeddedField . ' === "' . addslashes($embeddedValue) . '" ? `' . addslashes($processedEmbeddedTrue) . '` : `' . addslashes($processedEmbeddedFalse) . '`}';
        $log[] = "Converted embedded IF: {$embeddedField} === \"{$embeddedValue}\"";
        return $embeddedResult;
    }, $text);

    // Handle any remaining ${field} references
    if (preg_match_all('/\$\{(\w+)\}/', $processedText, $varMatches)) {
        foreach ($varMatches[1] as $varField) {
            $fieldReferences[] = $varField;
        }
    }

    return $processedText;
}

// Directory Operation Helper Functions ================================

/**
 * Recursively duplicate a directory and all its contents
 */
function duplicateDirectoryRecursive($source, $destination)
{
    require_once __DIR__ . '/publication_retirement.php';
    assertCatalogDevelopmentWrite($destination);
    if (!is_dir($source)) {
        return false;
    }

    // Create destination directory
    if (!mkdir($destination, 0755, true)) {
        return false;
    }

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($source, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );

    foreach ($iterator as $item) {
        $targetPath = $destination . DIRECTORY_SEPARATOR . $iterator->getSubPathName();

        if ($item->isDir()) {
            if (!mkdir($targetPath, 0755, true)) {
                return false;
            }
        } else {
            if (!copy($item->getRealPath(), $targetPath)) {
                return false;
            }
        }
    }

    return true;
}

/**
 * Create a ZIP file from a directory
 */


/**
 * Enhanced directory deletion with detailed content reporting
 */
function getDirectoryContents($dirPath)
{
    $contents = [
        'files' => [],
        'directories' => [],
        'fileCount' => 0,
        'directoryCount' => 0
    ];

    if (!is_dir($dirPath)) {
        return $contents;
    }

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dirPath, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );

    foreach ($iterator as $item) {
        $relativePath = substr($item->getRealPath(), strlen($dirPath) + 1);

        if ($item->isDir()) {
            $contents['directories'][] = $relativePath;
            $contents['directoryCount']++;
        } else {
            $contents['files'][] = $relativePath;
            $contents['fileCount']++;
        }
    }

    return $contents;
}
