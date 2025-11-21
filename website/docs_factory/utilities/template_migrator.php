<?php

/**
 * Template Migration Tool
 * 
 * PURPOSE: Converts templates from ${...} syntax to {...} syntax
 * STATUS: Migration completed November 2024 - kept for reference
 * 
 * Historical tool used during template syntax standardization.
 * Converts ${expression} to {expression} format across templates.
 * 
 * NOT INTENDED FOR REGULAR USE - archived as reference for future migrations
 */

session_start();
require_once('../config.php');
require_once('file_functions.php');

// CORS headers
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

/**
 * Convert template content from ${...} to {...} syntax
 */
function migrateTemplateContent($content)
{
    $original = $content;
    $changes = [];

    // Step 1: Handle nested expressions first (flatten them)
    // Find patterns like: ${function(${inner})} and convert to {function(inner)}
    $nestedPattern = '/\$\{([^{}]*)\$\{([^}]*)\}([^{}]*)\}/';
    while (preg_match($nestedPattern, $content)) {
        $content = preg_replace_callback($nestedPattern, function ($matches) use (&$changes) {
            $before = $matches[1];
            $inner = $matches[2];
            $after = $matches[3];

            $oldExpr = $matches[0];

            // Simple flattening: if it's just concatenation
            if (empty($before) && empty($after)) {
                $newExpr = '{' . $inner . '}';
            } else {
                // More complex - combine with string concatenation
                $newExpr = '{' . trim($before) . ' + ' . $inner . ' + ' . trim($after) . '}';
            }

            $changes[] = [
                'type' => 'nested_expression',
                'old' => $oldExpr,
                'new' => $newExpr,
                'description' => 'Flattened nested expression'
            ];

            return $newExpr;
        }, $content);
    }

    // Step 2: Convert remaining ${...} to {...}
    $content = preg_replace_callback('/\$\{([^}]+)\}/', function ($matches) use (&$changes) {
        $inner = $matches[1];
        $oldExpr = $matches[0];
        $newExpr = '{' . $inner . '}';

        $changes[] = [
            'type' => 'simple_conversion',
            'old' => $oldExpr,
            'new' => $newExpr,
            'description' => 'Converted ${} to {} syntax'
        ];

        return $newExpr;
    }, $content);

    return [
        'originalContent' => $original,
        'migratedContent' => $content,
        'changes' => $changes,
        'hasChanges' => $content !== $original,
        'changeCount' => count($changes)
    ];
}

/**
 * Get preview of changes without saving
 */
function previewMigration($content)
{
    return migrateTemplateContent($content);
}

/**
 * Apply migration to file
 */
function applyMigration($filePath, $assnId)
{
    // Validate path
    $fullPath = validatePath($filePath, $assnId);
    if (!$fullPath) {
        return ['error' => 'Invalid file path'];
    }

    if (!file_exists($fullPath)) {
        return ['error' => 'File not found'];
    }

    // Read current content
    $content = file_get_contents($fullPath);
    if ($content === false) {
        return ['error' => 'Could not read file'];
    }

    // Migrate content
    $migration = migrateTemplateContent($content);

    if (!$migration['hasChanges']) {
        return [
            'success' => true,
            'message' => 'No migration needed - file already uses correct syntax',
            'changes' => []
        ];
    }

    // Create backup
    $backupPath = $fullPath . '.backup.' . date('Y-m-d_H-i-s');
    if (!copy($fullPath, $backupPath)) {
        return ['error' => 'Could not create backup file'];
    }

    // Write migrated content
    if (file_put_contents($fullPath, $migration['migratedContent']) === false) {
        return ['error' => 'Could not write migrated content'];
    }

    return [
        'success' => true,
        'message' => 'Migration completed successfully',
        'backupPath' => basename($backupPath),
        'changes' => $migration['changes'],
        'changeCount' => $migration['changeCount']
    ];
}

// Handle requests
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw_input = file_get_contents('php://input');
    error_log("DEBUG: Raw input: " . $raw_input);

    $input = json_decode($raw_input, true);
    error_log("DEBUG: Decoded input: " . json_encode($input));
    error_log("DEBUG: JSON error: " . json_last_error_msg());

    if (!$input || json_last_error() !== JSON_ERROR_NONE) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid JSON input: ' . json_last_error_msg()]);
        exit;
    }

    $action = $input['action'] ?? '';
    error_log("DEBUG: Action: '$action'");

    switch ($action) {
        case 'preview':
            error_log("DEBUG: Preview case reached");
            $content = $input['content'] ?? '';
            error_log("DEBUG: Content length for preview: " . strlen($content));
            $result = previewMigration($content);
            error_log("DEBUG: Preview result: " . json_encode($result));
            echo json_encode($result);
            break;

        case 'migrate':
            $filePath = $input['filePath'] ?? '';
            $assnId = $input['assnId'] ?? $_SESSION['assn_ID'] ?? '';

            if (!$filePath || !$assnId) {
                echo json_encode(['error' => 'Missing required parameters']);
                exit;
            }

            $result = applyMigration($filePath, $assnId);
            echo json_encode($result);
            break;

        default:
            error_log("DEBUG: Unknown action reached: '$action'");
            echo json_encode(['error' => 'Unknown action']);
    }
    error_log("DEBUG: Request processing completed");
} else {
    // Return a simple status page
    echo json_encode([
        'status' => 'Template Migrator Ready',
        'actions' => ['preview', 'migrate']
    ]);
}
