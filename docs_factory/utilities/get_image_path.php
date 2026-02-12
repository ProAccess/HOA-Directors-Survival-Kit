<?php

/**
 * Server-side API endpoint for reliable images-md path determination
 * Uses config.php functions for 100% accurate mode-aware paths
 * 
 * This endpoint leverages getFileOperationBasePath() which provides reliable
 * path determination for both Author mode and Normal mode contexts.
 */

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Include configuration and required functions
require_once('../config.php');

// Set JSON response header
header('Content-Type: application/json');

// Check if user is logged in
if (!isset($_SESSION['user_email'])) {
    http_response_code(401);
    echo json_encode([
        'success' => false,
        'error' => 'User not authenticated',
        'images_path' => null
    ]);
    exit;
}

try {
    // Get the user/association ID from request parameters (consistent with file_functions.php)
    $user_id = $_GET['assn_ID'] ?? $_POST['assn_ID'] ?? '';

    // Determine user_id based on current mode
    $is_author_mode = isset($_SESSION['is_author_mode']) && $_SESSION['is_author_mode'];

    if ($is_author_mode && (!isset($_SESSION['is_author']) || !$_SESSION['is_author'])) {
        // Session says author mode but user is not marked author; if client supplied an assn_ID, downgrade to normal mode
        if (!empty($user_id)) {
            $is_author_mode = false;
        } else {
            throw new Exception('User is not authorized for Author mode');
        }
    }

    if ($is_author_mode) {
        // In Author mode, use author_id from session if assn_ID not provided
        if (empty($user_id)) {
            $user_id = $_SESSION['author_id'] ?? '';
            if (empty($user_id)) {
                throw new Exception('Author ID not found in session - Author mode requires valid author_id');
            }
        }
    } else {
        // In Normal mode, require assn_ID as request parameter
        if (empty($user_id)) {
            throw new Exception('Association ID not provided - Normal mode requires assn_ID parameter');
        }

        // Basic validation for normal mode
        if (!is_string($user_id)) {
            throw new Exception('Invalid association ID format');
        }
    }

    // Get the reliable base path using config.php function
    $base_path = getFileOperationBasePath($user_id);

    if (empty($base_path)) {
        throw new Exception('Could not determine base path for user: ' . $user_id);
    }

    // Get the current project directory from session storage data if provided
    $project_subdir = '';

    $base_has_documents_prefix = false;
    $base_path_trimmed = rtrim($base_path, '/');
    if (str_ends_with($base_path_trimmed, '/documents')) {
        $base_has_documents_prefix = true;
    }

    if (isset($_GET['current_path'])) {
        $current_path = $_GET['current_path'];

        // Security validation - prevent directory traversal
        if (strpos($current_path, '..') !== false || strpos($current_path, '\\') !== false) {
            throw new Exception('Invalid path - directory traversal not allowed');
        }

        // Clean and validate the current path
        $current_path = trim($current_path, '/');

        if ($is_author_mode) {
            // In Author mode, remove documents/ prefix if present (legacy session data)
            if (strpos($current_path, 'documents/') === 0) {
                $current_path = substr($current_path, strlen('documents/'));
            }

            // Additional validation for author mode paths
            if (!empty($current_path) && !preg_match('/^[a-zA-Z0-9_\-\/\.]+$/', $current_path)) {
                throw new Exception('Invalid path format for Author mode');
            }
        } else {
            // In Normal mode, align with base path to avoid duplicate documents/ segments
            if ($base_has_documents_prefix && strpos($current_path, 'documents/') === 0) {
                // Strip leading documents/ because base_path already includes it
                $current_path = substr($current_path, strlen('documents/'));
            }
            if (!$base_has_documents_prefix && strpos($current_path, 'documents/') !== 0 && !empty($current_path)) {
                // If base path has no documents/ suffix, prepend it when missing
                $current_path = 'documents/' . $current_path;
            }

            // Additional validation for normal mode paths
            if (!empty($current_path)) {
                $pattern = $base_has_documents_prefix ? '/^[a-zA-Z0-9_\-\/\.]*$/' : '/^documents\/[a-zA-Z0-9_\-\/\.]*$/';
                if (!preg_match($pattern, $current_path)) {
                    throw new Exception('Invalid path format for Normal mode');
                }
            }
        }

        // If we're in an images-md subdirectory, get the parent directory
        if (preg_match('/(.+?)\/images-md\/?$/', $current_path, $matches)) {
            $project_subdir = $matches[1];
        } else {
            $project_subdir = $current_path;
        }
    } else {
        // No current_path provided - this might be valid for root-level operations
        error_log("get_image_path.php: No current_path provided, using root level");
    }

    // Construct the final images-md path
    if (!empty($project_subdir)) {
        // We're in a specific project directory
        $images_path = $project_subdir . '/images-md/';
    } else {
        // We're at the root level, use images-md directly
        $images_path = 'images-md/';
    }

    // Construct absolute path for validation
    $absolute_images_path = $base_path;
    if (!empty($project_subdir)) {
        $absolute_images_path .= $project_subdir . '/';
    }
    $absolute_images_path .= 'images-md/';

    // Additional security check - ensure the constructed path is within expected boundaries
    $real_base_path = realpath($base_path);
    $real_absolute_path = realpath(dirname($absolute_images_path));

    if ($real_base_path && $real_absolute_path && !str_starts_with($real_absolute_path, $real_base_path)) {
        throw new Exception('Security violation - constructed path is outside allowed base directory');
    }

    // Validate that the path structure makes sense
    $path_info = [
        'mode' => $is_author_mode ? 'author' : 'normal',
        'user_id' => $user_id,
        'base_path' => $base_path,
        'project_subdir' => $project_subdir,
        'images_path' => $images_path,
        'absolute_path' => $absolute_images_path,
        'path_exists' => is_dir($absolute_images_path),
        'parent_exists' => is_dir(dirname($absolute_images_path)),
        'timestamp' => time()
    ];

    // Log successful path determination for debugging
    error_log("get_image_path.php: SUCCESS - Mode: {$path_info['mode']}, User: {$user_id}, Path: {$images_path}");

    // Return successful response
    echo json_encode([
        'success' => true,
        'error' => null,
        'images_path' => $images_path,
        'path_info' => $path_info
    ]);
} catch (Exception $e) {
    // Log error for debugging
    error_log("get_image_path.php: ERROR - " . $e->getMessage());

    // Return error response with appropriate HTTP status
    $status_code = 500; // Default to internal server error

    // Use more specific status codes for certain error types
    if (strpos($e->getMessage(), 'not authenticated') !== false) {
        $status_code = 401; // Unauthorized
    } elseif (strpos($e->getMessage(), 'not authorized') !== false || strpos($e->getMessage(), 'Security violation') !== false) {
        $status_code = 403; // Forbidden
    } elseif (strpos($e->getMessage(), 'Invalid path') !== false || strpos($e->getMessage(), 'not found') !== false) {
        $status_code = 400; // Bad Request
    }

    http_response_code($status_code);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage(),
        'images_path' => null,
        'status_code' => $status_code,
        'timestamp' => time()
    ]);
}
