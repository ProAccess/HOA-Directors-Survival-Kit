<?php

/**
 * Publish Template to Catalog
 * 
 * Processes a packaged template for publication by:
 * 1. Copying the unzipped folder to the publications directory
 * 2. Reading each manifest publication's YAML metadata
 * 3. Recording one catalog row per publication (author + template folder + publication id)
 * 4. Enabling new rows only when valid; existing rows keep their pub_id and enabled setting
 */

session_start();
require_once(__DIR__ . '/../config.php');
require_once(__DIR__ . '/../../hoa_kit_db.php');
require_once(__DIR__ . '/../../vendor/autoload.php');
require_once(__DIR__ . '/publication_catalog.php');

use HOAKit\Db;

// Verify this is a POST request
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
    exit;
}

// Get parameters
$action = $_POST['action'] ?? '';

if ($action === 'checkExistingPublication') {
    // Check if this author already has this publication
    $authorId = isset($_POST['authorId']) ? (int)$_POST['authorId'] : 0;
    $templateName = trim($_POST['templateName'] ?? '');

    if (empty($authorId) || empty($templateName)) {
        echo json_encode([
            'success' => false,
            'error' => 'Missing required parameters'
        ]);
        exit;
    }

    if (!isSafeCatalogFolderName($templateName)) {
        echo json_encode(['success' => false, 'error' => 'Invalid template folder name.']);
        exit;
    }

    $rows = findCatalogPublicationsForTemplate($authorId, $templateName);
    $destPath = $path_publications . 'authors/' . $authorId . '/templates/' . $templateName;
    echo json_encode([
        'success' => true,
        'exists' => count($rows) > 0,
        'folderExists' => is_dir($destPath),
        'destPath' => $destPath,
        'publicationTitle' => $rows[0]['pub_title'] ?? null,
        'matches' => count($rows),
    ]);
    exit;
} elseif ($action === 'publishToCatalog') {
    $authorId = isset($_POST['authorId']) ? (int)$_POST['authorId'] : 0;
    $templateName = trim($_POST['templateName'] ?? '');

    error_log("📚 publishToCatalog inputs: authorId={$authorId}, templateName={$templateName}");

    error_log("📚 Publish to Catalog: Starting publication process for author $authorId, template $templateName");

    if (empty($authorId) || empty($templateName)) {
        echo json_encode([
            'success' => false,
            'error' => 'Missing required parameters: authorId or templateName'
        ]);
        exit;
    }

    try {
        // Define paths - NEW STRUCTURE: publications/authors/{uid}/templates/{templateName}
        // Source has the prefixed folder name like "17_Directors_Handbook"
        $packageFolderName = $authorId . "_" . $templateName;
        $sourcePath = $path_authorfiles . $authorId . '/templates/' . $templateName . '/' . $packageFolderName;

        // Destination uses new structure WITHOUT the prefix
        $destBasePath = $path_publications . 'authors/' . $authorId . '/templates/';
        $destPath = $destBasePath . $templateName; // Just the template name, no prefix

        if (!isSafeCatalogFolderName($templateName)) {
            throw new RuntimeException('Invalid template folder name.');
        }

        // Validate the package before changing anything already in the catalog.
        $manifest = requirePackagedPublicationsManifest($sourcePath);
        $templateIdError = templateIdMismatchError($manifest, $templateName);
        if ($templateIdError !== null) {
            throw new RuntimeException($templateIdError);
        }
        foreach ($manifest['publications'] as $publication) {
            $namingError = catalogPublicationNamingError($publication);
            if ($namingError !== null) {
                throw new RuntimeException($namingError);
            }
        }
        $primaryKey = (string)$manifest['primary_publication'];

        error_log("📚 Source path: $sourcePath");
        error_log("📚 Destination path: $destPath");

        // 1. Verify source folder exists
        if (!is_dir($sourcePath)) {
            error_log("❌ Source folder does not exist: $sourcePath");
            echo json_encode([
                'success' => false,
                'error' => 'Package folder not found. Please ensure the package has been created.'
            ]);
            exit;
        }

        // 2. Copy folder to publications directory with new structure
        error_log("📚 Step 1: Copying folder to publications directory...");

        // Create author's templates directory if it doesn't exist
        if (!is_dir($destBasePath)) {
            error_log("📚 Creating author templates directory: $destBasePath");
            if (!mkdir($destBasePath, 0755, true)) {
                error_log("❌ Failed to create author templates directory");
                echo json_encode([
                    'success' => false,
                    'error' => 'Failed to create author directory structure.'
                ]);
                exit;
            }
        }

        // Remove existing publication if it exists
        if (is_dir($destPath)) {
            error_log("📚 Removing existing publication folder: $destPath");
            if (!deleteDirectoryRecursive($destPath)) {
                error_log("❌ Failed to remove existing publication folder: $destPath");
                echo json_encode([
                    'success' => false,
                    'error' => 'Failed to clear existing publication folder before overwrite.'
                ]);
                exit;
            }
        }

        // Copy the directory
        if (!copyDirectoryRecursive($sourcePath, $destPath, true)) {
            error_log("❌ Failed to copy directory from $sourcePath to $destPath");
            echo json_encode([
                'success' => false,
                'error' => 'Failed to copy template folder to publications directory.'
            ]);
            exit;
        }

        error_log("✅ Folder copied successfully to: $destPath");

        // 3. Read each publication's metadata from the copied package
        error_log("📚 Step 2: Reading publication metadata...");
        $catalogEntries = [];
        $allIssues = [];
        $labelIssues = count($manifest['publications']) > 1;
        foreach ($manifest['publications'] as $publication) {
            $yamlPath = getPublicationYamlPath($destPath, $publication);
            if ($yamlPath === null) {
                throw new RuntimeException("YAML metadata for publication {$publication['id']} was not copied to the catalog.");
            }
            $entryMetadata = parseYamlMetadata((string)file_get_contents($yamlPath));
            $entryValidation = validateTemplateMetadata($entryMetadata, $templateName);
            foreach ($entryValidation['issues'] as $issue) {
                $allIssues[] = ($labelIssues ? $publication['label'] . ': ' : '') . $issue;
            }
            $catalogEntries[] = [
                'publication' => $publication,
                'metadata' => $entryMetadata,
                'valid' => $entryValidation['valid'],
            ];
        }
        $validationResult = ['valid' => empty($allIssues), 'issues' => $allIssues];
        if (!$validationResult['valid']) {
            error_log("⚠️ Validation issues found: " . implode(', ', $allIssues));
        }

        // 4. Record one catalog row per manifest publication
        error_log("📚 Step 3: Updating publications database...");
        $savedEntries = Db::transaction(static function () use ($catalogEntries, $authorId, $templateName) {
            $saved = [];
            foreach ($catalogEntries as $entry) {
                $saved[] = upsertCatalogPublication($authorId, $templateName, $entry['publication'], $entry['metadata'], $entry['valid'])
                    + ['title' => $entry['metadata']['title']];
            }
            return $saved;
        });
        $published = !in_array(false, array_column($savedEntries, 'enabled'), true);
        $metadata = [];
        foreach ($catalogEntries as $entry) {
            if ($entry['publication']['id'] === $primaryKey) {
                $metadata = $entry['metadata'];
            }
        }

        // 6. Prepare response
        $response = [
            'success' => true,
            'published' => $published,
            'packageFolderName' => $packageFolderName,
            'metadata' => $metadata,
            'validation' => $validationResult,
            'publications' => $savedEntries
        ];

        if (!$validationResult['valid']) {
            $response['message'] = 'Template submitted to catalog with validation issues: ' .
                implode(', ', $validationResult['issues']);
        } elseif (!$published) {
            $response['message'] = 'Template submitted successfully and metadata validation passed. '
                . 'The existing catalog entry remains disabled and is not available to users. '
                . 'Resubmission preserves its enabled/disabled setting.';
        } else {
            $response['message'] = 'Template successfully published to catalog and enabled for users.';
        }

        error_log("✅ Publication process completed successfully");
        error_log("📚 Published: " . ($published ? 'Yes' : 'No (disabled)'));

        echo json_encode($response);
    } catch (Exception $e) {
        error_log("❌ Exception during publication: " . $e->getMessage());
        echo json_encode([
            'success' => false,
            'error' => 'Publication failed: ' . $e->getMessage()
        ]);
    }
} else {
    echo json_encode([
        'success' => false,
        'error' => 'Unknown action: ' . $action
    ]);
}

/**
 * Parse YAML metadata file
 * 
 * @param string $yamlContent - Content of YAML file
 * @return array - Parsed metadata
 */
function parseYamlMetadata($yamlContent)
{
    $metadata = [
        'title' => '',
        'subtitle' => '',
        'description' => '',
        'author' => '',
        'date' => ''
    ];

    // Simple YAML parsing - look for key: value pairs
    $lines = explode("\n", $yamlContent);

    foreach ($lines as $line) {
        $line = trim($line);

        // Skip comments and empty lines
        if (empty($line) || strpos($line, '#') === 0) {
            continue;
        }

        // Parse key: value
        if (strpos($line, ':') !== false) {
            list($key, $value) = explode(':', $line, 2);
            $key = trim(strtolower($key));
            $value = trim($value, " \t\n\r\0\x0B\"'");

            if (array_key_exists($key, $metadata)) {
                $metadata[$key] = $value;
            }
        }
    }

    return $metadata;
}

/**
 * Validate template metadata
 * 
 * @param array $metadata - Parsed metadata
 * @param string $templateName - Template folder name
 * @return array - Validation result with 'valid' boolean and 'issues' array
 */
function validateTemplateMetadata($metadata, $templateName)
{
    $issues = [];

    // Check required fields
    if (empty($metadata['title'])) {
        $issues[] = 'Missing title in YAML metadata';
    }

    if (empty($metadata['description'])) {
        $issues[] = 'Missing description in YAML metadata';
    }

    // Check for template expressions that might fail
    if (strpos($metadata['title'], '{') !== false && strpos($metadata['title'], '}') !== false) {
        // Has template expressions - this is actually OK, but note it
        error_log("📚 Title contains template expressions: " . $metadata['title']);
    }

    return [
        'valid' => empty($issues),
        'issues' => $issues
    ];
}

/**
 * Recursively copy a directory
 * 
 * @param string $src - Source directory path
 * @param string $dst - Destination directory path
 * @return bool - Success status
 */
function publishToCatalogShouldSkipEntry(string $name): bool
{
    if ($name === '.DS_Store' || $name === 'Thumbs.db') {
        return true;
    }

    // AppleDouble sidecars and Office lock files.
    return str_starts_with($name, '._') || str_starts_with($name, '~$');
}

function publishToCatalogIsConflictCopyWithBaseSibling(string $fullPath): bool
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

    return file_exists(dirname($fullPath) . DIRECTORY_SEPARATOR . $base . $ext);
}

function copyDirectoryRecursive($src, $dst, $replaceExisting = false)
{
    if (!is_dir($src)) {
        error_log("copyDirectoryRecursive: Source is not a directory: " . $src);
        return false;
    }

    if ($replaceExisting && is_dir($dst)) {
        if (!deleteDirectoryRecursive($dst)) {
            error_log("copyDirectoryRecursive: Failed to replace existing destination directory: " . $dst);
            return false;
        }
    }

    // Create destination directory
    if (!is_dir($dst)) {
        if (!mkdir($dst, 0755, true)) {
            error_log("copyDirectoryRecursive: Failed to create destination directory: " . $dst);
            return false;
        }
    }

    $files = array_diff(scandir($src), array('.', '..'));
    foreach ($files as $file) {
        if (publishToCatalogShouldSkipEntry($file)) {
            continue;
        }

        $srcPath = $src . DIRECTORY_SEPARATOR . $file;

        // Ignore iCloud/Finder conflict copies like "examples 2" when base sibling exists.
        if (publishToCatalogIsConflictCopyWithBaseSibling($srcPath)) {
            continue;
        }

        $dstPath = $dst . DIRECTORY_SEPARATOR . $file;

        if (is_dir($srcPath)) {
            if ($replaceExisting && is_dir($dstPath)) {
                if (!deleteDirectoryRecursive($dstPath)) {
                    error_log("copyDirectoryRecursive: Failed to replace subdirectory: " . $dstPath);
                    return false;
                }
            }
            if (!copyDirectoryRecursive($srcPath, $dstPath, false)) {
                error_log("copyDirectoryRecursive: Failed to copy subdirectory: " . $srcPath);
                return false;
            }
        } else {
            if ($replaceExisting && file_exists($dstPath)) {
                if (is_dir($dstPath)) {
                    if (!deleteDirectoryRecursive($dstPath)) {
                        error_log("copyDirectoryRecursive: Failed to replace destination path: " . $dstPath);
                        return false;
                    }
                } else {
                    if (!unlink($dstPath)) {
                        error_log("copyDirectoryRecursive: Failed to replace destination file: " . $dstPath);
                        return false;
                    }
                }
            }
            if (!@copy($srcPath, $dstPath)) {
                $lastError = error_get_last();
                error_log("copyDirectoryRecursive: Failed to copy file: " . $srcPath . " to " . $dstPath .
                    " - Error: " . ($lastError ? $lastError['message'] : 'Unknown error'));
                return false;
            }
        }
    }

    return true;
}

/**
 * Recursively delete a directory
 * 
 * @param string $dir - Directory path to delete
 * @return bool - Success status
 */
function deleteDirectoryRecursive($dir)
{
    if (!is_dir($dir)) {
        return true;
    }

    $files = array_diff(scandir($dir), array('.', '..'));
    foreach ($files as $file) {
        $path = $dir . DIRECTORY_SEPARATOR . $file;

        if (is_dir($path)) {
            if (!deleteDirectoryRecursive($path)) {
                return false;
            }
        } else {
            if (!unlink($path)) {
                return false;
            }
        }
    }

    return rmdir($dir);
}
