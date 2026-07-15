<?php

/**
 * Symfony Expression Processor - AJAX Endpoint
 * Handles template expression evaluation using Symfony ExpressionLanguage
 * 
 * CRITICAL WARNING FOR FUTURE DEVELOPERS & AI AGENTS
 * 
 * This file contains a CRITICAL FIX for mathematical expressions like {3 + 2}.
 * 
 * DO NOT automatically convert + to concatenation operators in all expressions!
 * 
 * PREVIOUS BUG: The original code had blanket operator conversion that BROKE math:
 *   All + operators were changed to string concatenation operators
 *   (Note: We cannot show the actual tilde character here as PHP flags it 
 *   as a syntax error in comments, but it's Symfony's ~ concatenation operator)
 * 
 * This caused {3 + 2} to become string concatenation = "32" instead of 5 (math).
 * 
 * CURRENT APPROACH: Smart conversion that preserves mathematical expressions
 *    - Mathematical: {3 + 2} = 5 
 *    - String concat: {"hello" + "world"} becomes string concatenation = "helloworld"
 *    - Functions: {numberToWords(yearsSince("yr_assn"))} = unchanged
 * 
 * IF YOU NEED TO MODIFY: Only convert + to string operators in very specific string contexts
 * where you can GUARANTEE it's string concatenation, not mathematical addition.
 * 
 * TESTING: Always test {3 + 2} = 5 after any changes to this file.
 */

session_start();
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../src/TemplateExpressionHandler.php';
require_once __DIR__ . '/../src/LegalPackageResolver.php';

use HOAKit\TemplateExpressionHandler;
use HOAKit\LegalPackageResolver;

// Set JSON response headers
header('Content-Type: application/json');

try {
    // Validate request
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('Only POST requests allowed');
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'processTemplate') {
        $content = $_POST['content'] ?? '';
        $variables = $_POST['variables'] ?? [];
        $runtimeVariables = $_POST['runtimeVariables'] ?? []; // Variables created by let()
        $context = $_POST['context'] ?? [];

        // Provide a stable template identity for occurrence-scoped auto.infer keys.
        if (!isset($variables['__templatePath']) || trim((string)$variables['__templatePath']) === '') {
            $ctxTemplatePath = trim((string)($context['templatePath'] ?? $context['templateFile'] ?? ''));
            if ($ctxTemplatePath !== '') {
                $variables['__templatePath'] = $ctxTemplatePath;
            }
        }

        // Debug logging
        error_log("🔍 SYMFONY PROCESSOR: Received variables count: " . count($variables));
        error_log("🔍 SYMFONY PROCESSOR: Received runtime variables count: " . count($runtimeVariables));
        error_log("🔍 SYMFONY PROCESSOR: Has mg_type: " . (isset($variables['mg_type']) ? 'YES' : 'NO'));
        if (isset($variables['mg_type'])) {
            error_log("🔍 SYMFONY PROCESSOR: mg_type value: " . json_encode($variables['mg_type']));
        }
        error_log("🔍 SYMFONY PROCESSOR: Sample variable keys: " . implode(', ', array_slice(array_keys($variables), 0, 10)));

        // Initialize Symfony handler
        $handler = new TemplateExpressionHandler();

        // Set runtime variables from previous let() calls
        if (!empty($runtimeVariables)) {
            error_log("📥 SYMFONY PROCESSOR: Loading " . count($runtimeVariables) . " runtime variables");
            $handler->setAvailableVariables($runtimeVariables);
        }

        // Reset the included files registry at the start of each evaluation
        $handler->resetIncludedFiles();

        // Set template directory for include() path resolution if available
        if (isset($context['templateDir']) && !empty($context['templateDir'])) {
            $handler->setTemplateDirectory($context['templateDir']);
            error_log("📁 Template directory set for include() resolution: " . $context['templateDir']);
        }

        // Wire up legal package resolver so insert/legalExists/legalVersion
        // work in Test & Debug (same resolver as the publish path in convert_md.php).
        $authorIdForLegal = $_SESSION['author_id'] ?? ($_SESSION['user_id'] ?? null);
        $authorLegalBase  = $authorIdForLegal
            ? rtrim(getAuthorfilesLegalPackagesPath($authorIdForLegal), '/')
            : '';
        try {
            $legalResolver = new LegalPackageResolver(
                $authorLegalBase,
                $path_gendocs_abs . '/legal_packages'
            );
            $handler->setLegalPackageResolver($legalResolver);
            error_log('⚖️ SYMFONY PROCESSOR: LegalPackageResolver wired (author=' . ($authorIdForLegal ?? 'none') . ')');
        } catch (\Exception $legalEx) {
            // Non-fatal: legal functions return '' gracefully when resolver is absent
            error_log('⚠️ SYMFONY PROCESSOR: Failed to wire LegalPackageResolver: ' . $legalEx->getMessage());
        }

        // Apply quote tolerance preprocessing
        $content = applyQuoteTolerance($content, $variables);

        // Process {} syntax for Symfony (no conversion needed - native format)
        $symfonyContent = convertToSymfonySyntax($content);

        // Process template
        $result = $handler->processTemplate($symfonyContent, $variables);

        // Get ONLY NEW runtime variables created by let() (not the original variables)
        $allVariables = $handler->getAllVariablesWithValues();
        $newRuntimeVariables = array_diff_key($allVariables, $variables);

        // Merge with existing runtime variables
        $updatedRuntimeVariables = array_merge($runtimeVariables, $newRuntimeVariables);

        error_log("📤 SYMFONY PROCESSOR: Returning " . count($updatedRuntimeVariables) . " runtime variables (" . count($newRuntimeVariables) . " new)");
        if (count($newRuntimeVariables) > 0) {
            error_log("📤 NEW RUNTIME VARS: " . implode(', ', array_keys($newRuntimeVariables)));
        }

        // Convert back to display format if needed
        $processedContent = $result['processedContent'];

        // Format errors for JavaScript compatibility (force numeric array and mirror into expressionErrors)
        $formattedErrors = [];
        if ($result['hasErrors']) {
            foreach ($result['errors'] as $index => $error) {
                $errorData = [
                    'expressionIndex' => $index,
                    'expression' => $error['expression'],
                    'fullMatch' => $error['fullMatch'],
                    'error' => $error['error'],
                    'position' => $error['position'],
                    'startPosition' => $error['startPosition'] ?? $error['position'] ?? null,
                    'endPosition' => $error['endPosition'] ?? null,
                    'itemBeingChecked' => $context['itemBeingChecked'] ?? 'template',
                    'fieldContext' => $context['fieldContext'] ?? null,
                    'isSymfonyError' => true,
                    'enhancedError' => $error['error'], // Symfony already provides enhanced errors
                    'canAutoFix' => false // Symfony errors typically require manual fixing
                ];

                // 🎯 PRESERVE SMART CONTEXT: Transfer context data if available
                if (isset($error['contextBefore'])) {
                    $errorData['contextBefore'] = $error['contextBefore'];
                    error_log("🎯 SYMFONY PROCESSOR: Preserving contextBefore: '{$error['contextBefore']}'");
                }
                if (isset($error['contextAfter'])) {
                    $errorData['contextAfter'] = $error['contextAfter'];
                }

                $formattedErrors[] = $errorData; // numeric array
            }
        }

        $response = [
            'success' => !$result['hasErrors'],
            'processedContent' => $processedContent,
            'evaluatedText' => $result['evaluatedText'] ?? null,
            'originalContent' => $content,
            'errorCount' => $result['errorCount'],
            'errors' => $formattedErrors,
            'expressionErrors' => $formattedErrors, // mirror for consumers expecting expressionErrors
            'hasErrors' => $result['hasErrors'],
            'runtimeVariables' => $updatedRuntimeVariables, // Return updated runtime variables
            'occurrenceCacheStats' => $result['occurrenceCacheStats'] ?? ['hits' => 0, 'misses' => 0],
            'usingSymfony' => true
        ];
    } elseif ($action === 'evaluateExpression') {
        // Single expression evaluation
        $expression = $_POST['expression'] ?? '';
        $variables = $_POST['variables'] ?? [];

        $handler = new TemplateExpressionHandler();
        $handler->resetIncludedFiles();
        $result = $handler->evaluate($expression, $variables);

        $response = [
            'success' => $result['success'],
            'result' => $result['result'],
            'error' => $result['error'],
            'expression' => $expression,
            'usingSymfony' => true
        ];
    } elseif ($action === 'translateError') {
        // Error message translation using unified pattern system
        $errorMessage = $_POST['errorMessage'] ?? '';
        $expression = $_POST['expression'] ?? '';

        $handler = new TemplateExpressionHandler();
        $handler->resetIncludedFiles();
        $translatedMessage = $handler->translateErrorForJavaScript($errorMessage);

        $response = [
            'success' => true,
            'originalMessage' => $errorMessage,
            'translatedMessage' => $translatedMessage,
            'expression' => $expression,
            'usingSymfony' => true
        ];
    } else {
        throw new Exception('Unknown action: ' . $action);
    }

    echo json_encode($response);
} catch (Exception $e) {
    $errorResponse = [
        'success' => false,
        'error' => $e->getMessage(),
        'usingSymfony' => true
    ];

    http_response_code(500);
    echo json_encode($errorResponse);
}

/**
 * Convert template expressions for Symfony processing
 * Since we now use native {expression} syntax, mainly handle string concatenation
 *
 * 📝 AUTHOR GUIDANCE: Symfony uses '~' for string concatenation but use '+' for ALL 
 * string concatenation in templates because the system intelligently converts + to ~ 
 * only in string contexts while preserving math.
 * Examples:
 *   ✅ {"Hello " + assn_name} → string concatenation
 *   ✅ {3 + 2} → mathematical addition (= 5)
 *   ✅ {assn_name + " was started in " + yr_assn} → string concatenation
 * 
 * CRITICAL FOR FUTURE DEVELOPERS & AI AGENTS:
 * 
 * This function fixes the MATHEMATICAL EXPRESSION BUG that occurred when
 * blanket conversion changed ALL + operators to concatenation operators.
 * 
 * NEVER USE THIS BROKEN PATTERN:
 *   Blanket conversion of all + operators to concatenation operators
 *   (Note: The actual operator is Symfony's tilde character, but PHP parser
 *   throws syntax errors when we include it in comments, even escaped)
 * 
 * This converted {3 + 2} to string concatenation = "32" instead of 5.
 * 
 * CURRENT INTELLIGENT APPROACH:
 *   - Detect string concatenation contexts using regex patterns
 *   - Only convert + to string operators when quotes or variables indicate strings
 *   - Preserve mathematical expressions: {3 + 2} = 5
 *   - Preserve function calls: {numberToWords(yearsSince("yr_assn"))}
 * 
 * STRING CONCATENATION PATTERNS WE DETECT:
 *   - "text" + "text" (quoted string + quoted string)
 *   - "text" + variableName (quoted string + variable)
 *   - variableName + "text" (variable + quoted string)
 * 
 * MATHEMATICAL PATTERNS WE PRESERVE:
 *   - Pure numbers: {3 + 2}, {10 + count}, {total + 5}
 *   - Function calls: {func(arg) + other}
 * 
 * IF YOU MODIFY: Test both {3 + 2} = 5 AND {"a" + "b"} = "ab"
 */
function convertToSymfonySyntax($content)
{
    // 🔒 Protect fenced code blocks (``` ... ```) from expression evaluation.
    // R chunks like ```{r chunk-name} contain {braces} that must NOT be sent to Symfony.
    $fencedBlocks = [];
    $fenceIndex = 0;
    $content = preg_replace_callback('/```[\s\S]*?```/U', function ($matches) use (&$fencedBlocks, &$fenceIndex) {
        $placeholder = '__FENCED_CODE_' . $fenceIndex . '__';
        $fencedBlocks[$placeholder] = $matches[0];
        $fenceIndex++;
        return $placeholder;
    }, $content);

    // Handle nested expressions by flattening them first
    $content = flattenNestedExpressions($content);

    // Expressions are already in {expression} format, no conversion needed

    // Smart string concatenation and operator conversion
    $content = preg_replace_callback('/\{([^}]+)\}/', function ($matches) {
        $expression = $matches[1];

        // Convert JavaScript-style operators to Symfony equivalents
        // Convert !== to != and === to == (Symfony doesn't support strict comparison)
        $expression = str_replace('!==', '!=', $expression);
        $expression = str_replace('===', '==', $expression);

        // 🎯 AUTHOR-FRIENDLY: Convert single = to == for equality comparison
        // This allows non-coders to use natural comparison syntax: ifThen(state="CA", "California")
        // Uses negative lookbehind and lookahead to avoid matching operators:
        // - NOT preceded by !, <, >, = (preserves !=, <=, >=, ==)
        // - NOT followed by = or > (preserves ==, ===, =>)
        // This allows: state="CA", state = "CA", (x=5), etc.
        $expression = preg_replace('/(?<![!<>=])=(?![=>])/', '==', $expression);

        // CRITICAL: Smart conversion of + operator
        // - In string contexts: Convert + to ~ (concatenation)
        // - In numeric contexts: Keep + (addition)

        // Pattern 1: "string" + anything → "string" ~ anything
        $expression = preg_replace(
            '/("[^"]*")\s*\+\s*/',
            '$1 ~ ',
            $expression
        );

        // Pattern 2: anything + "string" → anything ~ "string"
        $expression = preg_replace(
            '/\s*\+\s*("[^"]*")/',
            ' ~ $1',
            $expression
        );

        // Pattern 3: variable + "string" or "string" + variable
        // This catches cases where a variable is concatenated with strings
        // E.g., state + " some text" or "text " + state + " more"
        $expression = preg_replace(
            '/([a-zA-Z_][a-zA-Z0-9_\.]*)\s*\+\s*("[^"]*")/',
            '$1 ~ $2',
            $expression
        );

        $expression = preg_replace(
            '/("[^"]*")\s*\+\s*([a-zA-Z_][a-zA-Z0-9_\.]*)/',
            '$1 ~ $2',
            $expression
        );

        return '{' . $expression . '}';
    }, $content);

    // 🔒 Restore fenced code blocks now that expression evaluation is done
    if (!empty($fencedBlocks)) {
        foreach ($fencedBlocks as $placeholder => $original) {
            $content = str_replace($placeholder, $original, $content);
        }
    }

    return $content;
}

/**
 * Flatten nested expressions before conversion
 */
function flattenNestedExpressions($content)
{
    // This is a simplified version - in production you might want more sophisticated handling
    $maxIterations = 10;
    $iteration = 0;

    while ($iteration < $maxIterations && preg_match('/\{[^{}]*\{[^}]*\}[^{}]*\}/', $content)) {
        // Find and flatten simple nested patterns
        $content = preg_replace_callback('/\{([^{}]*)\{([^}]*)\}([^{}]*)\}/', function ($matches) {
            $before = $matches[1];
            $inner = $matches[2];
            $after = $matches[3];

            // Simple flattening: if it's just concatenation, flatten it
            if (empty($before) && empty($after)) {
                return '{' . $inner . '}';
            } elseif (preg_match('/^["\s]*$/', $before) && preg_match('/^["\s]*$/', $after)) {
                return '{' . trim($before, '" ') . ' ~ ' . $inner . ' ~ ' . trim($after, '" ') . '}';
            } else {
                // More complex nesting - return flattened approximation
                return '{' . trim($before) . ' ~ (' . $inner . ') ~ ' . trim($after) . '}';
            }
        }, $content);

        $iteration++;
    }

    return $content;
}

/**
 * Apply quote tolerance preprocessing to make expressions more user-friendly
 */
function applyQuoteTolerance($content, $variables)
{
    $fieldNames = array_keys($variables);

    // Pattern to match function calls with quoted field names like yearsSince("yr_assn")
    $pattern = '/(\w+)\s*\(\s*["\']([^"\']+)["\']\s*\)/';

    $processedContent = preg_replace_callback($pattern, function ($matches) use ($fieldNames) {
        $funcName = $matches[1];
        $fieldName = $matches[2];

        // Check if the quoted string is actually a field name
        if (in_array($fieldName, $fieldNames)) {
            // Remove quotes to make it a direct field reference
            return $funcName . '(' . $fieldName . ')';
        }

        return $matches[0]; // Keep original if not a field name
    }, $content);

    return $processedContent;
}
