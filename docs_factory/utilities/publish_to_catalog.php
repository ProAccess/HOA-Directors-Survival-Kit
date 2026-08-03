<?php

/**
 * Publish Template to Catalog
 * 
 * Processes a packaged template for publication by:
 * 1. Copying the unzipped folder to the publications directory
 * 2. Parsing the _YAML.yaml file for metadata (legacy .txt supported)
 * 3. Inserting/updating the publications database table
 * 4. Setting pub_enable based on validation results
 */

session_start();
require_once(__DIR__ . '/../config.php');
require_once(__DIR__ . '/../../Connections/hoa_kit_db.php');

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

    // NOTE: pub_filename stores the primary markdown filename (template name with spaces, not underscores)
    // Check if publication exists for this specific author (try both spaced and underscored variants)
    $pubFilenameSpace = str_replace('_', ' ', $templateName);
    $pubFilenameRaw = $templateName;
    $pubFilenameSpaceMd = $pubFilenameSpace . '.md';
    $pubFilenameRawMd = $pubFilenameRaw . '.md';
    $checkSql = "SELECT pub_id, pub_title, pub_author_ID, pub_filename 
                                 FROM publications 
                                 WHERE pub_author_ID = ? 
                                     AND (pub_filename = ? OR pub_filename = ? OR pub_filename = ? OR pub_filename = ? )";
    $checkStmt = $conn->prepare($checkSql);
    $checkStmt->bind_param('issss', $authorId, $pubFilenameSpace, $pubFilenameRaw, $pubFilenameSpaceMd, $pubFilenameRawMd);
    $checkStmt->execute();
    $checkResult = $checkStmt->get_result();
    $rowsFound = $checkResult->num_rows;
    $destPath = $path_publications . 'authors/' . $authorId . '/templates/' . $templateName;
    $publicationFolderExists = is_dir($destPath);
    error_log("📚 checkExistingPublication rows=" . $rowsFound . " (authorId={$authorId}, names=['{$pubFilenameSpace}','{$pubFilenameRaw}','{$pubFilenameSpaceMd}','{$pubFilenameRawMd}'])");

    if ($rowsFound > 0) {
        $row = $checkResult->fetch_assoc();
        echo json_encode([
            'success' => true,
            'exists' => true,
            'folderExists' => $publicationFolderExists,
            'destPath' => $destPath,
            'publicationTitle' => $row['pub_title'],
            'pub_id' => $row['pub_id'] ?? null,
            'matches' => $rowsFound,
            'matchedFilename' => $row['pub_filename'] ?? null,
            'attemptedFilenames' => [$pubFilenameSpace, $pubFilenameRaw]
        ]);
    } else {
        // Also return what filenames were attempted so frontend can see the variants
        // Additionally, provide a sample of existing filenames for this author for debugging
        $sampleSql = "SELECT pub_id, pub_filename FROM publications WHERE pub_author_ID = ? LIMIT 5";
        $sampleStmt = $conn->prepare($sampleSql);
        $sampleStmt->bind_param('i', $authorId);
        $sampleStmt->execute();
        $sampleResult = $sampleStmt->get_result();
        $sampleFilenames = [];
        while ($r = $sampleResult->fetch_assoc()) {
            $sampleFilenames[] = $r;
        }

        echo json_encode([
            'success' => true,
            'exists' => false,
            'folderExists' => $publicationFolderExists,
            'destPath' => $destPath,
            'matches' => 0,
            'attemptedFilenames' => [$pubFilenameSpace, $pubFilenameRaw, $pubFilenameSpaceMd, $pubFilenameRawMd],
            'sampleExisting' => $sampleFilenames
        ]);
    }
    exit;
} elseif ($action === 'publishToCatalog') {
    $authorId = isset($_POST['authorId']) ? (int)$_POST['authorId'] : 0;
    $templateName = trim($_POST['templateName'] ?? '');
    $pubId = isset($_POST['pubId']) && $_POST['pubId'] !== '' ? (int)$_POST['pubId'] : null;

    error_log("📚 publishToCatalog inputs: authorId={$authorId}, templateName={$templateName}, pubId=" . ($pubId ?? 'null'));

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

        $yamlFilePath = $sourcePath . '/' . $templateName . '_YAML.yaml';
        if (!file_exists($yamlFilePath)) {
            $yamlFilePath = $sourcePath . '/' . $templateName . '_YAML.txt'; // legacy
        }

        error_log("📚 Source path: $sourcePath");
        error_log("📚 Destination path: $destPath");
        error_log("📚 YAML file path: $yamlFilePath");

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

        // 3. Parse YAML file for metadata
        error_log("📚 Step 2: Parsing YAML metadata...");

        $yamlFileInDest = $destPath . '/' . $templateName . '_YAML.yaml';

        if (!file_exists($yamlFileInDest)) {
            error_log("❌ YAML file not found: $yamlFileInDest");
            echo json_encode([
                'success' => false,
                'error' => 'YAML metadata file not found in package.'
            ]);
            exit;
        }

        $yamlContent = file_get_contents($yamlFileInDest);

        // Parse YAML content for key fields
        $metadata = parseYamlMetadata($yamlContent);

        error_log("📚 Parsed metadata: " . json_encode($metadata));

        // 4. Validate metadata
        error_log("📚 Step 3: Validating metadata...");

        $validationResult = validateTemplateMetadata($metadata, $templateName);

        if (!$validationResult['valid']) {
            error_log("⚠️ Validation issues found: " . implode(', ', $validationResult['issues']));
        } else {
            error_log("✅ Metadata validation passed");
        }

        // 5. Insert/Update publications table
        error_log("📚 Step 4: Updating publications database...");

        // Default enable state derived from validation (used for new inserts; existing records preserve current enable)
        $pubEnable = $validationResult['valid'] ? 1 : 0;

        // Check if publication already exists for this specific author
        // Prefer explicit pubId when provided (more reliable than name match)
        $existingRow = null;

        if ($pubId) {
            $checkSqlById = "SELECT pub_id, pub_enable, pub_rating, pub_filename FROM publications WHERE pub_id = ? AND pub_author_ID = ?";
            $checkStmtById = $conn->prepare($checkSqlById);
            $checkStmtById->bind_param('ii', $pubId, $authorId);
            $checkStmtById->execute();
            $resultById = $checkStmtById->get_result();
            error_log("📚 Lookup by pub_id: rows=" . $resultById->num_rows . " (pub_id={$pubId}, authorId={$authorId})");
            if ($resultById->num_rows > 0) {
                $existingRow = $resultById->fetch_assoc();
            }
        }

        // Fallback to filename match if pubId not provided or not found
        if (!$existingRow) {
            $pubFilenameSpace = str_replace('_', ' ', $templateName);
            $pubFilenameRaw = $templateName;
            $pubFilenameSpaceMd = $pubFilenameSpace . '.md';
            $pubFilenameRawMd = $pubFilenameRaw . '.md';
            $checkSql = "SELECT pub_id, pub_enable, pub_rating, pub_filename FROM publications WHERE pub_author_ID = ? AND (pub_filename = ? OR pub_filename = ? OR pub_filename = ? OR pub_filename = ?)";
            $checkStmt = $conn->prepare($checkSql);
            $checkStmt->bind_param('issss', $authorId, $pubFilenameSpace, $pubFilenameRaw, $pubFilenameSpaceMd, $pubFilenameRawMd);
            $checkStmt->execute();
            $checkResult = $checkStmt->get_result();
            error_log("📚 Lookup by filename variants: rows=" . $checkResult->num_rows . " (pub_filename_space={$pubFilenameSpace}, pub_filename_raw={$pubFilenameRaw}, pub_filename_space_md={$pubFilenameSpaceMd}, pub_filename_raw_md={$pubFilenameRawMd}, authorId={$authorId})");
            if ($checkResult->num_rows > 0) {
                $existingRow = $checkResult->fetch_assoc();
            }
        }

        if ($existingRow) {
            // Update existing publication; prefer targeting by pub_id when available to avoid duplicate inserts
            if (isset($existingRow['pub_enable'])) {
                $pubEnable = (int)$existingRow['pub_enable'];
            }
            $targetPubId = $existingRow['pub_id'] ?? null;
            error_log("📚 Updating existing publication record while preserving non-YAML fields (pub_id=" . ($targetPubId ?? 'unknown') . ")");

            $updated = false;

            if ($targetPubId) {
                $updateSql = "UPDATE publications 
                             SET pub_title = ?, 
                                 pub_subtitle = ?, 
                                 pub_description = ?, 
                                 pub_author_ID = ?
                             WHERE pub_id = ? AND pub_author_ID = ?";

                $updateStmt = $conn->prepare($updateSql);
                $updateStmt->bind_param(
                    'sssiii',
                    $metadata['title'],
                    $metadata['subtitle'],
                    $metadata['description'],
                    $authorId,
                    $targetPubId,
                    $authorId
                );

                if ($updateStmt->execute()) {
                    // Even if affected_rows is 0 (data unchanged), treat as success because the record exists
                    $updated = true;
                } else {
                    error_log("⚠️ Update by pub_id failed to execute. pub_id={$targetPubId}, authorId={$authorId}, error=" . $updateStmt->error);
                    echo json_encode([
                        'success' => false,
                        'error' => 'Failed to update existing publication by pub_id.'
                    ]);
                    exit;
                }
            }

            if (!$updated) {
                // Fallback to filename match (legacy behavior)
                $updateSql = "UPDATE publications 
                             SET pub_title = ?, 
                                 pub_subtitle = ?, 
                                 pub_description = ?, 
                                 pub_author_ID = ?
                             WHERE pub_filename = ? AND pub_author_ID = ?";

                $updateStmt = $conn->prepare($updateSql);
                $updateStmt->bind_param(
                    'sssisi',
                    $metadata['title'],
                    $metadata['subtitle'],
                    $metadata['description'],
                    $authorId,
                    $pubFilename,
                    $authorId
                );

                if ($updateStmt->execute()) {
                    // Even if affected_rows is 0 (data unchanged), treat as success because the record exists
                    $updated = true;
                } else {
                    error_log("⚠️ Update by filename failed to execute. filename={$pubFilename}, authorId={$authorId}, error=" . $updateStmt->error);
                    echo json_encode([
                        'success' => false,
                        'error' => 'Failed to update existing publication by filename.'
                    ]);
                    exit;
                }
            }

            error_log("✅ Database record updated successfully (non-YAML fields preserved)");
        } else {
            // Insert new publication
            error_log("📚 Creating new publication record");

            $insertSql = "INSERT INTO publications 
                         (pub_title, pub_subtitle, pub_description, pub_author_ID, pub_filename, pub_enable, pub_rating) 
                         VALUES (?, ?, ?, ?, ?, ?, ?)";

            $insertStmt = $conn->prepare($insertSql);
            $rating = 5; // Default rating
            // NOTE: pub_filename stores the primary markdown filename (template name with spaces, not underscores)
            $pubFilename = str_replace('_', ' ', $templateName);
            $insertStmt->bind_param(
                'sssissi',
                $metadata['title'],
                $metadata['subtitle'],
                $metadata['description'],
                $authorId,
                $pubFilename,
                $pubEnable,
                $rating
            );

            if (!$insertStmt->execute()) {
                error_log("❌ Database insert failed: " . $insertStmt->error);
                echo json_encode([
                    'success' => false,
                    'error' => 'Failed to insert publication database record.'
                ]);
                exit;
            }

            error_log("✅ Database record created successfully");
        }

        // 6. Prepare response
        $response = [
            'success' => true,
            'published' => $pubEnable === 1,
            'packageFolderName' => $packageFolderName,
            'metadata' => $metadata,
            'validation' => $validationResult
        ];

        if (!$validationResult['valid']) {
            $response['message'] = 'Template published to catalog but disabled due to validation issues: ' .
                implode(', ', $validationResult['issues']);
        } else {
            $response['message'] = 'Template successfully published to catalog and enabled for users.';
        }

        error_log("✅ Publication process completed successfully");
        error_log("📚 Published: " . ($pubEnable ? 'Yes' : 'No (disabled)'));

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
