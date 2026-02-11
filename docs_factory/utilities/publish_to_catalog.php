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
    $authorId = $_POST['authorId'] ?? '';
    $templateName = $_POST['templateName'] ?? '';

    if (empty($authorId) || empty($templateName)) {
        echo json_encode([
            'success' => false,
            'error' => 'Missing required parameters'
        ]);
        exit;
    }

    // NOTE: pub_filename stores the primary markdown filename (template name with spaces, not underscores)
    // Check if publication exists for this specific author
    $pubFilename = str_replace('_', ' ', $templateName);
    $checkSql = "SELECT pub_id, pub_title, pub_author_ID FROM publications WHERE pub_filename = ? AND pub_author_ID = ?";
    $checkStmt = $conn->prepare($checkSql);
    $checkStmt->bind_param('si', $pubFilename, $authorId);
    $checkStmt->execute();
    $checkResult = $checkStmt->get_result();

    if ($checkResult->num_rows > 0) {
        $row = $checkResult->fetch_assoc();
        echo json_encode([
            'success' => true,
            'exists' => true,
            'publicationTitle' => $row['pub_title']
        ]);
    } else {
        echo json_encode([
            'success' => true,
            'exists' => false
        ]);
    }
    exit;
} elseif ($action === 'publishToCatalog') {
    $authorId = $_POST['authorId'] ?? '';
    $templateName = $_POST['templateName'] ?? '';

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
            deleteDirectoryRecursive($destPath);
        }

        // Copy the directory
        if (!copyDirectoryRecursive($sourcePath, $destPath)) {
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

        $pubEnable = $validationResult['valid'] ? 1 : 0;

        // Check if publication already exists for this specific author
        // NOTE: pub_filename stores the primary markdown filename (template name with spaces, not underscores)
        $pubFilename = str_replace('_', ' ', $templateName);
        $checkSql = "SELECT pub_id FROM publications WHERE pub_filename = ? AND pub_author_ID = ?";
        $checkStmt = $conn->prepare($checkSql);
        $checkStmt->bind_param('si', $pubFilename, $authorId);
        $checkStmt->execute();
        $checkResult = $checkStmt->get_result();

        if ($checkResult->num_rows > 0) {
            // Update existing publication
            error_log("📚 Updating existing publication record");

            $updateSql = "UPDATE publications 
                         SET pub_title = ?, 
                             pub_subtitle = ?, 
                             pub_description = ?, 
                             pub_author_ID = ?, 
                             pub_enable = ?,
                             pub_rating = ?
                         WHERE pub_filename = ? AND pub_author_ID = ?";

            $updateStmt = $conn->prepare($updateSql);
            $rating = 5; // Default rating
            // NOTE: pub_filename stores the primary markdown filename (template name with spaces, not underscores)
            $pubFilename = str_replace('_', ' ', $templateName);
            $updateStmt->bind_param(
                'sssiiisi',
                $metadata['title'],
                $metadata['subtitle'],
                $metadata['description'],
                $authorId,
                $pubEnable,
                $rating,
                $pubFilename,
                $authorId
            );

            if (!$updateStmt->execute()) {
                error_log("❌ Database update failed: " . $updateStmt->error);
                echo json_encode([
                    'success' => false,
                    'error' => 'Failed to update publication database record.'
                ]);
                exit;
            }

            error_log("✅ Database record updated successfully");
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
function copyDirectoryRecursive($src, $dst)
{
    if (!is_dir($src)) {
        error_log("copyDirectoryRecursive: Source is not a directory: " . $src);
        return false;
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
        $srcPath = $src . DIRECTORY_SEPARATOR . $file;
        $dstPath = $dst . DIRECTORY_SEPARATOR . $file;

        if (is_dir($srcPath)) {
            if (!copyDirectoryRecursive($srcPath, $dstPath)) {
                error_log("copyDirectoryRecursive: Failed to copy subdirectory: " . $srcPath);
                return false;
            }
        } else {
            if (!copy($srcPath, $dstPath)) {
                error_log("copyDirectoryRecursive: Failed to copy file: " . $srcPath . " to " . $dstPath);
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
