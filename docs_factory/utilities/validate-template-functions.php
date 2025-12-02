<?php

/**
 * Template Functions Validation Utility
 * 
 * PURPOSE: Development tool for verifying template system integrity
 * STATUS: Active development utility - run when adding/modifying template functions
 * 
 * Validates that all functions in the unified system are properly implemented
 * in both Symfony and JavaScript evaluation systems.
 * 
 * Usage: Run directly via web browser or CLI to check function synchronization
 * Critical after: Adding new template functions, modifying expression handlers
 */

require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../config.php';

use HOAKit\TemplateExpressionHandler;

echo "🔍 Template Functions Synchronization Check (Unified System)\n";
echo "============================================================\n\n";

try {
    // Load unified functions from config.php
    $unifiedFunctions = getUnifiedTemplateFunctions();
    echo "✅ Unified system loaded: " . count($unifiedFunctions) . " functions\n\n";

    // Get Symfony functions
    $handler = new TemplateExpressionHandler();
    $symphonyFunctions = $handler->getAvailableFunctions();
    echo "📋 Symfony functions: " . implode(', ', $symphonyFunctions) . "\n\n";

    // Get unified system function names
    $unifiedFunctionNames = array_keys($unifiedFunctions);
    echo "📋 Unified system functions: " . implode(', ', $unifiedFunctionNames) . "\n\n";

    // For JavaScript validation, extract function names from unified system JavaScript implementations
    $knownJavaScriptFunctions = [];
    foreach ($unifiedFunctions as $name => $func) {
        if (!empty($func['jsImplementation'])) {
            $knownJavaScriptFunctions[] = $name;
        }
    }
    echo "📋 JavaScript functions (from unified system): " . implode(', ', $knownJavaScriptFunctions) . "\n\n";

    // Perform validation
    $missingFromSymfony = array_diff($unifiedFunctionNames, $symphonyFunctions);
    $missingFromJavaScript = array_diff($unifiedFunctionNames, $knownJavaScriptFunctions);
    $extraInSymfony = array_diff($symphonyFunctions, $unifiedFunctionNames);
    $extraInJavaScript = array_diff($knownJavaScriptFunctions, $unifiedFunctionNames);

    echo "🔍 VALIDATION RESULTS:\n";
    echo "=====================\n";
    echo "Unified System: " . count($unifiedFunctionNames) . " functions\n";
    echo "Symfony:       " . count($symphonyFunctions) . " functions\n";
    echo "JavaScript:    " . count($knownJavaScriptFunctions) . " functions\n\n";

    if (empty($missingFromSymfony) && empty($missingFromJavaScript)) {
        echo "✅ ALL FUNCTIONS SYNCHRONIZED!\n";
    } else {
        echo "❌ SYNCHRONIZATION ISSUES FOUND:\n\n";

        if (!empty($missingFromSymfony)) {
            echo "🚫 Missing from Symfony: " . implode(', ', $missingFromSymfony) . "\n";
        }

        if (!empty($missingFromJavaScript)) {
            echo "🚫 Missing from JavaScript: " . implode(', ', $missingFromJavaScript) . "\n";
        }
    }

    if (!empty($extraInSymfony) || !empty($extraInJavaScript)) {
        echo "\n⚠️  EXTRA FUNCTIONS (not in unified system):\n";

        if (!empty($extraInSymfony)) {
            echo "➕ Extra in Symfony: " . implode(', ', $extraInSymfony) . "\n";
        }

        if (!empty($extraInJavaScript)) {
            echo "➕ Extra in JavaScript: " . implode(', ', $extraInJavaScript) . "\n";
        }
    }

    echo "\n📝 Unified System Function Details:\n";
    echo "===================================\n";
    foreach ($unifiedFunctions as $name => $func) {
        echo "• {$name}: {$func['signature']}\n";
        echo "  Description: {$func['description']}\n";
        echo "  Example: {$func['example']}\n";
        echo "  PHP: " . (!empty($func['phpImplementation']) ? "✅ {$func['phpImplementation']}" : "❌ Not implemented") . "\n";
        echo "  JS:  " . (!empty($func['jsImplementation']) ? "✅ Implemented" : "❌ Not implemented") . "\n\n";
    }
} catch (Exception $e) {
    echo "❌ ERROR: " . $e->getMessage() . "\n";
    exit(1);
}

echo "\n\n✅ Validation complete!\n";
