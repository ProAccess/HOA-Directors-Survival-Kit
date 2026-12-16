<?php

/**
 * Package Template Endpoint
 * 
 * Creates a ZIP package of a template for publication.
 * Called from the Package & Publish page.
 */

// Start output buffering to prevent any stray output from breaking JSON response
ob_start();

// Increase execution time for packaging (can take 60+ seconds for large templates)
set_time_limit(180);

session_start();
require_once __DIR__ . '/request_context.php';
initializeHoaRequestContext();

// Set JSON header early
header('Content-Type: application/json');

// Security check
if (!isset($_SESSION['login']) || empty($_SESSION['login'])) {
    ob_end_clean();
    http_response_code(403);
    echo json_encode([
        'success' => false,
        'message' => 'Not authenticated'
    ]);
    exit;
}

// Require author mode
if (!hoaIsAuthorMode()) {
    ob_end_clean();
    http_response_code(403);
    echo json_encode([
        'success' => false,
        'message' => 'Author mode required'
    ]);
    exit;
}

require_once(__DIR__ . '/../config.php');
require_once(__DIR__ . '/package_publish.php');

// Clear any output from included files
ob_end_clean();

try {
    $action = $_POST['action'] ?? '';

    if ($action === 'listCoverSources') {
        $templateName = $_POST['templateName'] ?? '';
        $authorId = $_SESSION['uid'] ?? $_SESSION['author_id'] ?? '';
        $base = realpath(getFileOperationBasePath($authorId));
        if (!is_string($templateName) || $templateName === '' || basename($templateName) !== $templateName
            || in_array($templateName, ['.', '..'], true) || !$base) {
            throw new RuntimeException('Invalid template selection.');
        }
        $template = realpath($base . '/' . $templateName);
        if (!$template || dirname($template) !== $base || is_link($base . '/' . $templateName)) {
            throw new RuntimeException('The selected template folder is unavailable.');
        }
        $cover = $template . '/cover';
        $sources = [];
        $manifest = requirePackagedPublicationsManifest($template);
        $customizable = false;
        foreach ($manifest['publications'] as $publication) {
            $delivery = getPublicationDeliverySettings($template, $publication['entry_file']);
            if ($delivery['customized'] && $delivery['customize']) {
                $customizable = true;
                break;
            }
        }
        if ($customizable && is_dir($cover)) {
            if (is_link($cover)) throw new RuntimeException('The cover folder cannot be a symbolic link.');
            foreach (packagePublishDirectoryIterator($cover, RecursiveIteratorIterator::LEAVES_ONLY) as $file) {
                if (!$file->isFile() || strtolower($file->getExtension()) !== 'svg') continue;
                $real = $file->getRealPath();
                if (!$real || is_link($file->getPathname()) || !str_starts_with($real, $cover . DIRECTORY_SEPARATOR)) {
                    throw new RuntimeException('A cover source is outside the selected template.');
                }
                $content = file_get_contents($real);
                if ($content === false) throw new RuntimeException('Cannot read a cover source.');
                $previous = libxml_use_internal_errors(true);
                try {
                    $doc = new DOMDocument();
                    if (!$doc->loadXML($content, LIBXML_NONET) || $doc->doctype
                        || !$doc->documentElement || $doc->documentElement->localName !== 'svg'
                        || $doc->documentElement->namespaceURI !== 'http://www.w3.org/2000/svg') {
                        throw new RuntimeException('Invalid cover SVG: ' . $file->getFilename());
                    }
                    $xpath = new DOMXPath($doc);
                    $xpath->registerNamespace('svg', 'http://www.w3.org/2000/svg');
                    if ($xpath->query('//*[@id="hoakit-overlays"]//svg:text')->length) {
                        $sources[] = [
                            'path' => substr($file->getPathname(), strlen($cover) + 1),
                            'content' => $content,
                            'sha256' => hash('sha256', $content),
                        ];
                    }
                } finally {
                    libxml_clear_errors();
                    libxml_use_internal_errors($previous);
                }
            }
        }
        echo json_encode(['success' => true, 'sources' => $sources], JSON_THROW_ON_ERROR);
    } elseif ($action === 'createPackage' || $action === 'packageReadiness') {
        $templateName = $_POST['templateName'] ?? '';
        $templatePath = $_POST['templatePath'] ?? '';

        if (!is_string($templateName) || $templateName === '' || basename($templateName) !== $templateName ||
            in_array($templateName, ['.', '..'], true) || str_contains($templateName, '\\')) {
            throw new RuntimeException('Invalid template selection.');
        }

        // Get author ID from session
        $author_id = $_SESSION['uid'] ?? $_SESSION['author_id'] ?? '1';
        $base = realpath(getFileOperationBasePath($author_id));
        $folder = $base ? realpath($base . '/' . $templateName) : false;
        if (!$folder || dirname($folder) !== $base || is_link($base . '/' . $templateName)) {
            throw new RuntimeException('The selected template folder is unavailable.');
        }
        $packageName = $author_id . '_' . $templateName;
        if ($action === 'packageReadiness') {
            echo json_encode(['success' => true] + packagePublishReadiness($folder, $packageName), JSON_THROW_ON_ERROR);
            exit;
        }
        require_once __DIR__ . '/publication_retirement.php';
        assertCatalogDevelopmentWrite($folder);
        if (!is_string($templatePath) || $templatePath === '') {
            throw new RuntimeException('Template name and path are required.');
        }

        // Extract the markdown filename from the full path
        // Path format: Directors_Handbook/Directors_Handbook.md (relative to templates folder)
        $pathParts = explode('/', $templatePath);
        $markdownFile = end($pathParts);

        // Template folder is just the template name (e.g., "Directors_Handbook")
        // getFileOperationBasePath() already returns path ending with "templates/"
        $templateFolder = $templateName;

        error_log("📦 Package Template Request:");
        error_log("  - Author ID: " . $author_id);
        error_log("  - Template Name: " . $templateName);
        error_log("  - Template Path: " . $templatePath);
        error_log("  - Template Folder: " . $templateFolder);
        error_log("  - Markdown File: " . $markdownFile);

        // Call the packaging function from package_publish.php utilities
        $coverPatches = isset($_POST['coverPatches'])
            ? json_decode((string)$_POST['coverPatches'], true, 64, JSON_THROW_ON_ERROR) : null;
        if ($coverPatches !== null && !is_array($coverPatches)) {
            throw new RuntimeException('Invalid reusable cover artwork request.');
        }
        $sourceFingerprint = packagePublishSourceFingerprint($folder, $packageName);
        $recordPath = $folder . '/.package-readiness.json';
        if (is_link($recordPath) || (file_exists($recordPath) && !unlink($recordPath))) {
            throw new RuntimeException('Cannot clear the previous package readiness record.');
        }
        $result = packageTemplateForPublication($author_id, $templateFolder, $markdownFile, null, $coverPatches);

        if ($result['success']) {
            if (!hash_equals($sourceFingerprint, packagePublishSourceFingerprint($folder, $packageName))) {
                throw new RuntimeException('Template files changed while packaging. Package the template again.');
            }
            $packageFingerprint = packagePublishFingerprint([
                'package' => $folder . '/' . $packageName,
                'package.zip' => $folder . '/' . $packageName . '.zip'
            ]);
            sharedContentWriteFile($recordPath, json_encode([
                'version' => 1,
                'source' => $sourceFingerprint,
                'package' => $packageFingerprint
            ], JSON_THROW_ON_ERROR) . "\n");
            // Add the zip file name to the response
            $zipFilename = $author_id . '_' . $templateName . '.zip';
            $result['packageFile'] = $zipFilename;

            error_log("✅ Package created successfully: " . $zipFilename);
        } else {
            error_log("❌ Package creation failed: " . ($result['message'] ?? 'Unknown error'));
        }

        echo json_encode($result);
    } elseif ($action === 'fileExists') {
        // New action to check if package file exists
        global $path_userfiles;

        $filename = $_POST['filename'] ?? '';
        $authorId = $_POST['authorId'] ?? '';

        error_log("🔍 File existence check:");
        error_log("  - Filename: " . $filename);
        error_log("  - Author ID: " . $authorId);

        if (empty($filename) || empty($authorId)) {
            echo json_encode([
                'success' => false,
                'exists' => false,
                'message' => 'Filename and author ID are required'
            ]);
            exit;
        }

        // Extract template name from filename (format: authorId_TemplateName.zip)
        // Example: "1_Directors_Handbook.zip" -> "Directors_Handbook"
        $templateName = preg_replace('/^' . preg_quote($authorId, '/') . '_(.+)\.zip$/', '$1', $filename);

        error_log("  - Extracted template name: " . $templateName);

        // Construct the full path to the package file
        // Packages are created in the template folder: authorfiles/{authorId}/templates/{templateName}/
        $authorfiles_base = getFileOperationBasePath($authorId);
        $packageZipPath = $authorfiles_base . $templateName . '/' . $filename;
        $packageFolderPath = $authorfiles_base . $templateName . '/' . $authorId . '_' . $templateName;

        error_log("  - Package zip path: " . $packageZipPath);
        error_log("  - Package folder path: " . $packageFolderPath);

        $zipExists = file_exists($packageZipPath);
        $folderExists = is_dir($packageFolderPath);

        error_log("  - Zip file exists: " . ($zipExists ? 'YES' : 'NO'));
        error_log("  - Package folder exists: " . ($folderExists ? 'YES' : 'NO'));

        // Both must exist for a complete package
        $packageComplete = $zipExists && $folderExists;

        echo json_encode([
            'success' => true,
            'exists' => $packageComplete,
            'zipExists' => $zipExists,
            'folderExists' => $folderExists,
            'zipPath' => $packageZipPath,
            'folderPath' => $packageFolderPath
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'message' => 'Invalid action'
        ]);
    }
} catch (Exception $e) {
    error_log("❌ Package Template Error: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'message' => 'Server error: ' . $e->getMessage()
    ]);
}
