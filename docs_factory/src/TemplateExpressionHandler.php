<?php

namespace HOAKit;

use Symfony\Component\ExpressionLanguage\ExpressionLanguage;
use Symfony\Component\ExpressionLanguage\SyntaxError;
use Symfony\Component\ExpressionLanguage\ParsedExpression;
use Symfony\Component\ExpressionLanguage\Node\Node;
use Symfony\Component\ExpressionLanguage\Node\BinaryNode;
use Symfony\Component\ExpressionLanguage\Node\ConstantNode;
use Symfony\Component\ExpressionLanguage\Node\NameNode;
use Symfony\Component\ExpressionLanguage\Node\FunctionNode;
use HOAKit\ErrorMessages;
use HOAKit\GoverningInsertOverlayService;
use HOAKit\GovdocModifiedService;

/**
 * Template Expression Handler using Symfony ExpressionLanguage
                                    // 🌟 UNIVERSAL SMART CONTEXT: Add enhanced context for ALL error types
                    error_log("🌟 PROCESS TEMPLATE: About to find error position in content of length " . strlen($content));
                    error_log("🌟 PROCESS TEMPLATE: Error message: " . substr($result['error'], 0, 100));
                    error_log("🌟 PROCESS TEMPLATE: Expression: " . substr($expressionText, 0, 100) . "...");
                    
                    $errorPosition = $this->findErrorPositionInContent($content, $errorData, $result['error']);   // 🌟 UNIVERSAL SMART CONTEXT: Add enhanced context for ALL error types
                    error_log("🌟 PROCESS TEMPLATE: About to find error position in content of length " . strlen($content));
                    error_log("🌟 PROCESS TEMPLATE: Error message: " . substr($result['error'], 0, 100));
                    error_log("🌟 PROCESS TEMPLATE: Expression: " . substr($expressionText, 0, 100) . "...");
                    
                    $errorPosition = $this->findErrorPositionInContent($content, $errorData, $result['error']);
                    if ($errorPosition !== false) {
                        error_log("🌟 PROCESS TEMPLATE: Adding universal smart context at position {$errorPosition}");
                        $smartContext = $this->getUniversalSmartContext($content, $errorPosition, 150);
                        $errorData['contextBefore'] = $smartContext['contextBefore'];
                        $errorData['contextAfter'] = $smartContext['contextAfter'];
                        error_log("🎯 UNIVERSAL CONTEXT RESULT: before='" . substr($smartContext['contextBefore'], -30) . "' after='" . substr($smartContext['contextAfter'], 0, 30) . "'");
                    }JavaScript eval() with secure, author-friendly expression evaluation
 *
 * 📝 TEMPLATE AUTHOR GUIDANCE:
 * Use '+' operator for ALL string concatenation in templates.
 * The system intelligently handles conversion while preserving mathematical operations:
 *   • {"Hello " + assn_name} → string concatenation
 *   • {3 + 2} → mathematical addition (= 5)
 *   • Works consistently across Symfony and JavaScript evaluation levels
 */
class TemplateExpressionHandler
{
    private $expressionLanguage;
    private $availableVariables = [];
    private array $assignedRuntimeVariables = [];
    private $availableFunctions = [];
    private $currentTemplateDir = '';
    private $includedFiles = []; // Track files included with includeOnce/requireOnce
    private ?LegalPackageResolver $legalResolver = null; // Jurisdiction legal content resolver
    private array $generationContext = [];
    private ?GoverningInsertOverlayService $governingOverlayService = null;
    private int $insertInvocationCounter = 0;
    private array $insertTraceBuffer = [];
    private ?GovdocModifiedService $govdocModifiedService = null;
    private ?CompositionLedger $compositionLedger = null;
    private int $currentAdaptiveTopicHeadingLevel = 0; // Heading depth in effect immediately before the expression now being evaluated
    private ?int $explicitHeadingLevelInEffect = null; // Caller-supplied override; wins over offset-based detection (see setGenerationContext)

    public function __construct()
    {
        $this->expressionLanguage = new ExpressionLanguage();
        $this->registerCustomFunctions();
    }

    /**
     * Register all custom functions used in HOA templates
     */
    private function registerCustomFunctions()
    {
        // numberToWords function - converts numbers to English words
        $this->expressionLanguage->register(
            'numberToWords',
            function ($str) {
                return sprintf('numberToWords(%s)', $str);
            },
            function ($arguments, $number) {
                return $this->numberToWords($number);
            }
        );
        $this->availableFunctions[] = 'numberToWords';

        // yearsSince function - calculates years since a given year
        $this->expressionLanguage->register(
            'yearsSince',
            function ($str) {
                return sprintf('yearsSince(%s)', $str);
            },
            function ($arguments, $year) {
                return $this->yearsSince($year);
            }
        );
        $this->availableFunctions[] = 'yearsSince';

        // pluralize function - handles singular/plural forms
        $this->expressionLanguage->register(
            'pluralize',
            function ($count, $singular, $plural = null) {
                return sprintf('pluralize(%s, %s, %s)', $count, $singular, $plural ?? 'null');
            },
            function ($arguments, $count, $singular, $plural = null) {
                return $this->pluralize($count, $singular, $plural);
            }
        );
        $this->availableFunctions[] = 'pluralize';

        // conditionalPlural function - advanced plural handling with format options
        $this->expressionLanguage->register(
            'conditionalPlural',
            function ($fieldname, $format, $word, $post = '""') {
                return sprintf('conditionalPlural(%s, %s, %s, %s)', $fieldname, $format, $word, $post);
            },
            function ($arguments, $fieldname, $format, $word, $post = '') {
                return $this->conditionalPlural($fieldname, $format, $word, $post);
            }
        );
        $this->availableFunctions[] = 'conditionalPlural';

        // objJoined function - join selected checkbox options with a divider
        $this->expressionLanguage->register(
            'objJoined',
            function ($fieldname, $divider = '", "') {
                return sprintf('objJoined(%s, %s)', $fieldname, $divider);
            },
            function ($arguments, $fieldname, $divider = ', ') {
                return $this->objJoined($fieldname, $divider);
            }
        );
        $this->availableFunctions[] = 'objJoined';

        // upperCase function - converts text to uppercase
        $this->expressionLanguage->register(
            'upperCase',
            function ($str) {
                return sprintf('upperCase(%s)', $str);
            },
            function ($arguments, $text) {
                return $this->upperCase($text);
            }
        );
        $this->availableFunctions[] = 'upperCase';

        // lowerCase function - converts text to lowercase
        $this->expressionLanguage->register(
            'lowerCase',
            function ($str) {
                return sprintf('lowerCase(%s)', $str);
            },
            function ($arguments, $text) {
                return $this->lowerCase($text);
            }
        );
        $this->availableFunctions[] = 'lowerCase';

        // titleCase function - converts text to title case
        $this->expressionLanguage->register(
            'titleCase',
            function ($str) {
                return sprintf('titleCase(%s)', $str);
            },
            function ($arguments, $text) {
                return $this->titleCase($text);
            }
        );
        $this->availableFunctions[] = 'titleCase';

        // hasText function - checks if a field contains a specific string
        // Uses a hybrid approach: inline PHP for compilation, direct call for evaluation
        $this->expressionLanguage->register(
            'hasText',
            function ($str, $searchStr) {
                // Compiler: Generate PHP code that will be eval'd
                // Note: This must be valid PHP that can be eval'd with the variable values
                return sprintf('(stripos((string)(%s), (string)(%s)) !== false)', $str, $searchStr);
            },
            function ($arguments, $haystack, $needle) {
                // Evaluator: Direct PHP execution for runtime evaluation
                return stripos((string)$haystack, (string)$needle) !== false;
            }
        );
        // hasText function - checks if string contains substring (case-insensitive)
        $this->expressionLanguage->register(
            'hasText',
            function ($str, $searchStr) {
                return sprintf('(stripos((string)(%s), (string)(%s)) !== false)', $str, $searchStr);
            },
            function ($arguments, $haystack, $needle) {
                return $this->hasText($haystack, $needle);
            }
        );
        $this->availableFunctions[] = 'hasText';

        $this->expressionLanguage->register(
            'digitCount',
            fn($value) => sprintf('\\HOAKit\\TemplateExpressionHandler::digitCount(%s)', $value),
            fn($arguments, $value) => self::digitCount($value)
        );
        $this->availableFunctions[] = 'digitCount';

        $this->expressionLanguage->register(
            'textCharacterCount',
            fn($value) => sprintf('\\HOAKit\\TemplateExpressionHandler::textCharacterCount(%s)', $value),
            fn($arguments, $value) => self::textCharacterCount($value)
        );
        $this->availableFunctions[] = 'textCharacterCount';

        foreach (['left', 'right'] as $name) {
            $this->expressionLanguage->register(
                $name,
                fn($count, $text) => sprintf('\\HOAKit\\TemplateExpressionHandler::textEdge(%s, %s, %s)', $count, $text, var_export($name, true)),
                fn($arguments, $count, $text) => self::textEdge($count, $text, $name)
            );
            $this->availableFunctions[] = $name;
        }

        // DEPRECATED: 'contains' alias for backward compatibility
        // NOTE: 'contains' may conflict with Symfony ExpressionLanguage internals  
        // Use 'hasText' instead in new templates
        $this->expressionLanguage->register(
            'contains',
            function ($str, $searchStr) {
                return sprintf('(stripos((string)(%s), (string)(%s)) !== false)', $str, $searchStr);
            },
            function ($arguments, $haystack, $needle) {
                return $this->hasText($haystack, $needle);
            }
        );
        $this->availableFunctions[] = 'contains';

        // commafy function - format numbers with thousand separators
        $this->expressionLanguage->register(
            'commafy',
            function ($num) {
                return sprintf('commafy(%s)', $num);
            },
            function ($arguments, $num) {
                if (!is_numeric($num)) {
                    return $num; // Return as-is if not numeric
                }
                return number_format((float)$num, 0, '.', ',');
            }
        );
        $this->availableFunctions[] = 'commafy';

        // monthify function - converts number to month (1-12) with optional spelling
        $this->expressionLanguage->register(
            'monthify',
            function ($n, $spelled = 'false') {
                return sprintf('monthify(%s, %s)', $n, $spelled);
            },
            function ($arguments, $n, $spelled = false) {
                // Convert to 1-12 range using modulo arithmetic
                // Handle 0 and negative numbers by adding 12 until positive
                $monthNum = intval($n);
                while ($monthNum <= 0) {
                    $monthNum += 12;
                }
                $monthNum = (($monthNum - 1) % 12) + 1;

                if (!$spelled) {
                    return $monthNum; // Return integer month number
                }

                $months = [
                    'January',
                    'February',
                    'March',
                    'April',
                    'May',
                    'June',
                    'July',
                    'August',
                    'September',
                    'October',
                    'November',
                    'December'
                ];
                return $months[$monthNum - 1]; // Return spelled-out month name
            }
        );
        $this->availableFunctions[] = 'monthify';

        // monthNum function - converts month name to number (1-12)
        $this->expressionLanguage->register(
            'monthNum',
            function ($month) {
                return sprintf('(int)monthNum(%s)', $month);
            },
            function ($arguments, $month) {
                // Convert month name to number (1-12) - returns integer
                $months = [
                    'january',
                    'february',
                    'march',
                    'april',
                    'may',
                    'june',
                    'july',
                    'august',
                    'september',
                    'october',
                    'november',
                    'december'
                ];
                $monthLower = strtolower(trim(strval($month)));
                $index = array_search($monthLower, $months, true);
                if ($index === false) {
                    return 0; // Return 0 for invalid month instead of null
                }
                $result = $index + 1;
                return (int)$result;
            }
        );
        $this->availableFunctions[] = 'monthNum';

        // number function - explicit number conversion
        $this->expressionLanguage->register(
            'number',
            function ($value) {
                return sprintf('number(%s)', $value);
            },
            function ($arguments, $value) {
                $num = is_numeric($value) ? (float)$value : 0;
                return $num;
            }
        );
        $this->availableFunctions[] = 'number';

        // lengthOf function - returns the length of a field's value
        $this->expressionLanguage->register(
            'lengthOf',
            function ($str) {
                return sprintf('lengthOf(%s)', $str);
            },
            function ($arguments, $value) {
                return $this->lengthOf($value);
            }
        );
        $this->availableFunctions[] = 'lengthOf';

        // valueExists function - checks if a field has a legitimate value
        $this->expressionLanguage->register(
            'valueExists',
            function ($str) {
                return sprintf('valueExists(%s)', $str);
            },
            function ($arguments, $value) {
                return !empty($value);
            }
        );
        $this->availableFunctions[] = 'valueExists';

        // requireFieldLength function - validation: returns error message if field value is too short
        // Usage: requireFieldLength(fieldValue, minLength, "error message")
        // Example: requireFieldLength(city, 2, "Please enter the city name.")
        // Returns empty string if valid, error message if invalid
        $this->expressionLanguage->register(
            'requireFieldLength',
            function ($value, $minLength, $errorMessage = '"This field is required."') {
                return sprintf('\\HOAKit\\TemplateExpressionHandler::requireFieldLength(%s, %s, %s)', $value, $minLength, $errorMessage);
            },
            function ($arguments, $value, $minLength, $errorMessage = "This field is required.") {
                return self::requireFieldLength($value, $minLength, $errorMessage);
            }
        );
        $this->availableFunctions[] = 'requireFieldLength';

        // requireFieldMin function - validation: returns error message if numeric value is too small
        // Usage: requireFieldMin(fieldValue, minValue, "error message")
        // Example: requireFieldMin(num_directors, 3, "A minimum of 3 directors is required.")
        // Returns empty string if valid, error message if invalid
        $this->expressionLanguage->register(
            'requireFieldMin',
            function ($value, $minValue, $errorMessage = null) {
                return $errorMessage === null
                    ? sprintf('\\HOAKit\\TemplateExpressionHandler::requireFieldMin(%s, %s)', $value, $minValue)
                    : sprintf('\\HOAKit\\TemplateExpressionHandler::requireFieldMin(%s, %s, %s)', $value, $minValue, $errorMessage);
            },
            function ($arguments, $value, $minValue, $errorMessage = null) {
                return func_num_args() === 3 ? self::requireFieldMin($value, $minValue) :
                    self::requireFieldMin($value, $minValue, $errorMessage);
            }
        );
        $this->availableFunctions[] = 'requireFieldMin';

        // requireFieldRange function - validation: returns error message if numeric value is out of range
        // Usage: requireFieldRange(fieldValue, minValue, maxValue, "error message")
        // Example: requireFieldRange(num_homes, 2, 10000, "Not within required range.")
        // Returns empty string if valid, error message if invalid
        $this->expressionLanguage->register(
            'requireFieldRange',
            function ($value, $minValue, $maxValue, $errorMessage = null) {
                return $errorMessage === null
                    ? sprintf('\\HOAKit\\TemplateExpressionHandler::requireFieldRange(%s, %s, %s)', $value, $minValue, $maxValue)
                    : sprintf('\\HOAKit\\TemplateExpressionHandler::requireFieldRange(%s, %s, %s, %s)', $value, $minValue, $maxValue, $errorMessage);
            },
            function ($arguments, $value, $minValue, $maxValue, $errorMessage = null) {
                return func_num_args() === 4 ? self::requireFieldRange($value, $minValue, $maxValue) :
                    self::requireFieldRange($value, $minValue, $maxValue, $errorMessage);
            }
        );
        $this->availableFunctions[] = 'requireFieldRange';

        // ifThen function - clean conditional logic without ternary operator syntax issues
        // Usage: ifThen(condition, valueIfTrue, valueIfFalse = "")
        // Example: ifThen(zip > 94000, "Northern CA", "Southern CA")
        // Example with default: ifThen(zip > 94000, "Northern CA") - returns "" if false
        // Supports nesting: ifThen(test1, ifThen(test2, "A", "B"), "C")
        $this->expressionLanguage->register(
            'ifThen',
            function ($condition, $trueValue, $falseValue = '""') {
                return sprintf('(%s ? %s : %s)', $condition, $trueValue, $falseValue);
            },
            function ($arguments, $condition, $trueValue, $falseValue = '') {
                return $condition ? $trueValue : $falseValue;
            }
        );
        $this->availableFunctions[] = 'ifThen';

        $compileFirstMatch = function (...$args) {
            $argCount = count($args);
            if ($argCount < 2) {
                return '""';
            }

            $hasElse = ($argCount % 2) === 1;
            $elseExpr = $hasElse ? $args[$argCount - 1] : '""';
            $pairLimit = $hasElse ? $argCount - 1 : $argCount;

            $compiled = $elseExpr;
            for ($i = $pairLimit - 2; $i >= 0; $i -= 2) {
                $condition = $args[$i];
                $value = $args[$i + 1];
                $compiled = sprintf('(%s ? %s : %s)', $condition, $value, $compiled);
            }

            return $compiled;
        };
        $evaluateFirstMatch = function ($arguments, ...$args) {
            $argCount = count($args);
            if ($argCount < 2) {
                return '';
            }

            $hasElse = ($argCount % 2) === 1;
            $pairLimit = $hasElse ? $argCount - 1 : $argCount;

            for ($i = 0; $i < $pairLimit; $i += 2) {
                if ($args[$i]) {
                    return $args[$i + 1];
                }
            }

            return $hasElse ? $args[$argCount - 1] : '';
        };
        foreach (['firstMatch', 'ifThenElse'] as $name) {
            $this->expressionLanguage->register($name, $compileFirstMatch, $evaluateFirstMatch);
            $this->availableFunctions[] = $name;
        }

        // include function - includes the contents of a file
        $this->expressionLanguage->register(
            'include',
            function ($str) {
                return sprintf('include(%s)', $str);
            },
            function ($arguments, $filename) {
                return $this->includeFile($filename);
            }
        );
        $this->availableFunctions[] = 'include';

        // includeOnce function - includes file only once, silent if not found
        $this->expressionLanguage->register(
            'includeOnce',
            function ($str) {
                return sprintf('includeOnce(%s)', $str);
            },
            function ($arguments, $filename) {
                return $this->includeOnceFile($filename);
            }
        );
        $this->availableFunctions[] = 'includeOnce';

        // require function - includes file always, error if not found
        $this->expressionLanguage->register(
            'require',
            function ($str) {
                return sprintf('require(%s)', $str);
            },
            function ($arguments, $filename) {
                return $this->requireFile($filename);
            }
        );
        $this->availableFunctions[] = 'require';

        // requireOnce function - includes file only once, error if not found
        $this->expressionLanguage->register(
            'requireOnce',
            function ($str) {
                return sprintf('requireOnce(%s)', $str);
            },
            function ($arguments, $filename) {
                return $this->requireOnceFile($filename);
            }
        );
        $this->availableFunctions[] = 'requireOnce';

        // let function - creates runtime variables
        $this->expressionLanguage->register(
            'let',
            function ($varName, $value) {
                return sprintf('let(%s, %s)', $varName, $value);
            },
            function ($arguments, $varName, $value) {
                error_log("🔧 LET FUNCTION CALLED: varName='$varName', value='$value'");
                // Store the variable in availableVariables for use in subsequent expressions
                $this->availableVariables[$varName] = $value;
                error_log("✅ LET STORED: Total variables now: " . count($this->availableVariables));
                // Return empty string (variable assignment doesn't produce output)
                return '';
            }
        );
        $this->availableFunctions[] = 'let';

        // typeOf function - returns type of value (mimics JavaScript typeof operator)
        $this->expressionLanguage->register(
            'typeOf',
            function ($value) {
                return sprintf('typeOf(%s)', $value);
            },
            function ($arguments, $value) {
                // Mimic JavaScript typeof behavior
                if ($value === null) {
                    return 'object'; // JavaScript quirk: typeof null === 'object'
                }
                if (is_bool($value)) {
                    return 'boolean';
                }
                if (is_int($value) || is_float($value)) {
                    return 'number';
                }
                if (is_string($value)) {
                    return 'string';
                }
                if (is_array($value) || is_object($value)) {
                    return 'object';
                }
                return 'undefined';
            }
        );
        $this->availableFunctions[] = 'typeOf';

        // Math functions - Common mathematical operations
        $this->expressionLanguage->register(
            'round',
            function ($num, $precision = '0') {
                return sprintf('round(%s, %s)', $num, $precision);
            },
            function ($arguments, $num, $precision = 0) {
                return round((float)$num, (int)$precision);
            }
        );
        $this->availableFunctions[] = 'round';

        $this->expressionLanguage->register(
            'floor',
            function ($num) {
                return sprintf('floor(%s)', $num);
            },
            function ($arguments, $num) {
                return floor((float)$num);
            }
        );
        $this->availableFunctions[] = 'floor';

        $this->expressionLanguage->register(
            'ceil',
            function ($num) {
                return sprintf('ceil(%s)', $num);
            },
            function ($arguments, $num) {
                return ceil((float)$num);
            }
        );
        $this->availableFunctions[] = 'ceil';

        $this->expressionLanguage->register(
            'abs',
            function ($num) {
                return sprintf('abs(%s)', $num);
            },
            function ($arguments, $num) {
                return abs((float)$num);
            }
        );
        $this->availableFunctions[] = 'abs';

        $this->expressionLanguage->register(
            'min',
            function ($a, $b) {
                return sprintf('min(%s, %s)', $a, $b);
            },
            function ($arguments, $a, $b) {
                return min((float)$a, (float)$b);
            }
        );
        $this->availableFunctions[] = 'min';

        $this->expressionLanguage->register(
            'max',
            function ($a, $b) {
                return sprintf('max(%s, %s)', $a, $b);
            },
            function ($arguments, $a, $b) {
                return max((float)$a, (float)$b);
            }
        );
        $this->availableFunctions[] = 'max';

        // let function - runtime variable assignment
        // NOTE: Registered LAST so all other functions are available for use inside let() expressions
        // This stores variables in $this->availableVariables for use in subsequent expressions
        $this->expressionLanguage->register(
            'let',
            function ($varName, $value) {
                // The compiler just passes through - actual evaluation happens at runtime
                // This prevents compilation errors when $value contains other custom functions
                return sprintf('(%s)', $value);
            },
            function ($arguments, $varName, $value) {
                // Call the handler method to store the variable
                return $this->letFunction($varName, $value);
            }
        );
        $this->availableFunctions[] = 'let';
        // =====================================================================
        // Legal package functions — jurisdiction-aware content resolution
        // Requires setLegalPackageResolver() to be called after construction.
        // Returns "" gracefully when no resolver is configured (e.g. in tests).
        // =====================================================================

        $resolveAdaptiveTopic = function ($topicKey) {
            $this->insertInvocationCounter++;

            $country   = (string)($this->availableVariables['country']    ?? '');
            $stateAbbr = (string)($this->availableVariables['state_abbr'] ?? '');
            $jKey = $this->legalResolver !== null
                ? $this->legalResolver::jurisdictionKeyFromProfile($country, $stateAbbr)
                : '';

            // Tier 0: User's governing-document-customized entry (highest priority)
            if ($this->govdocModifiedService !== null) {
                $modified = $this->govdocModifiedService->getTopicContent((string)$topicKey);
                if ($modified !== null) {
                    $this->appendInsertTrace([
                        'insert_occurrence' => $this->insertInvocationCounter,
                        'topic_key'         => (string)$topicKey,
                        'status'            => 'resolved_govdoc_modified',
                        'source'            => 'Govdoc_Modified',
                        'final_length'      => strlen($modified),
                    ]);
                    return $this->emitAdaptiveTopicContent((string)$topicKey, $jKey, 'govdoc_modified', $modified);
                }
            }

            if ($this->legalResolver === null) {
                $this->appendInsertTrace([
                    'insert_occurrence' => $this->insertInvocationCounter,
                    'topic_key' => (string)$topicKey,
                    'status' => 'skipped',
                    'skip_reason' => 'No LegalPackageResolver configured.',
                ]);
                return '';
            }

            $base = $this->legalResolver->content((string)$topicKey, $jKey);

            if (trim((string)$base) === '') {
                $this->appendInsertTrace([
                    'insert_occurrence' => $this->insertInvocationCounter,
                    'topic_key' => (string)$topicKey,
                    'jurisdiction_key' => $jKey,
                    'status' => 'resolved_empty',
                    'skip_reason' => 'No statute/adaptive-topic content resolved for topic.',
                    'base_length' => 0,
                    'final_length' => 0,
                    'overlay_enabled' => $this->shouldApplyGoverningOverlay(),
                ]);
                return (string)$base;
            }

            $final = $this->applyGoverningInsertOverlay((string)$topicKey, $jKey, (string)$base, $this->insertInvocationCounter);
            return $this->emitAdaptiveTopicContent((string)$topicKey, $jKey, 'system_jurisdiction', (string)$final);
        };

        // adaptiveTopic — canonical legal package function.
        $this->expressionLanguage->register(
            'adaptiveTopic',
            function ($topicKey) {
                return sprintf('adaptiveTopic(%s)', $topicKey);
            },
            function ($arguments, $topicKey) use ($resolveAdaptiveTopic) {
                return $resolveAdaptiveTopic($topicKey);
            }
        );
        $this->availableFunctions[] = 'adaptiveTopic';

        // legalExists — returns true if any tier has content for this topic+jurisdiction
        $this->expressionLanguage->register(
            'legalExists',
            function ($topicKey) {
                return sprintf('legalExists(%s)', $topicKey);
            },
            function ($arguments, $topicKey) {
                if ($this->legalResolver === null) return false;
                $country   = (string)($this->availableVariables['country']    ?? '');
                $stateAbbr = (string)($this->availableVariables['state_abbr'] ?? '');
                $jKey = $this->legalResolver::jurisdictionKeyFromProfile($country, $stateAbbr);
                return $this->legalResolver->exists((string)$topicKey, $jKey);
            }
        );
        $this->availableFunctions[] = 'legalExists';

        // legalVersion — returns version/effective-date string for provenance reporting
        $this->expressionLanguage->register(
            'legalVersion',
            function ($topicKey) {
                return sprintf('legalVersion(%s)', $topicKey);
            },
            function ($arguments, $topicKey) {
                if ($this->legalResolver === null) return 'no resolver';
                $country   = (string)($this->availableVariables['country']    ?? '');
                $stateAbbr = (string)($this->availableVariables['state_abbr'] ?? '');
                $jKey = $this->legalResolver::jurisdictionKeyFromProfile($country, $stateAbbr);
                return $this->legalResolver->version((string)$topicKey, $jKey);
            }
        );
        $this->availableFunctions[] = 'legalVersion';
    }

    /**
     * let() function implementation - stores runtime variables
     */
    private function letFunction($varName, $value)
    {
        // Store variable in availableVariables for use in subsequent expressions
        $this->availableVariables[$varName] = $value;
        $this->assignedRuntimeVariables[$varName] = $value;
        $this->runtimeVariableNames[$varName] = true;
        error_log("📝 let(): Created Symfony variable '$varName' = " . (is_scalar($value) ? "'$value'" : gettype($value)));
        return ''; // Return empty string (variable assignment doesn't produce output)
    }

    public function getAssignedRuntimeVariables(): array
    {
        return $this->assignedRuntimeVariables;
    }

    /**
     * Set the current template directory for relative include() path resolution
     */
    public function setTemplateDirectory(string $dir): void
    {
        $this->currentTemplateDir = $dir;
    }

    /**
     * Attach the legal package resolver used by legal template functions.
     * Must be called after construction, before processTemplate(), when legal optimization is active.
     */
    public function setLegalPackageResolver(LegalPackageResolver $resolver): void
    {
        $this->legalResolver = $resolver;
    }

    public function setGovdocModifiedService(GovdocModifiedService $service): void
    {
        $this->govdocModifiedService = $service;
    }

    /**
     * Set generation-time context for optional insert overlays.
     */
    public function setGenerationContext(array $context): void
    {
        $boolKeys = [
            'create_ai_enhance_enabled',
            'is_author_mode_test_publish',
            'disable_ai_overlay',
            'force_overlay_refresh',
        ];
        foreach ($boolKeys as $key) {
            if (array_key_exists($key, $context)) {
                $context[$key] = $this->toBool($context[$key]);
            }
        }

        if (empty($context['assn_id']) && !empty($context['assn_ID'])) {
            $context['assn_id'] = (string)$context['assn_ID'];
        }

        // Explicit override for adaptiveTopic() heading inheritance. Needed because the primary
        // client (profiler_form.php) always evaluates adaptiveTopic() as an isolated single-expression
        // call with no surrounding document text, so offset-based detection in processTemplate()
        // never has anything to detect. The caller computes this from the real document instead.
        $this->explicitHeadingLevelInEffect = (isset($context['heading_level_in_effect']) && $context['heading_level_in_effect'] !== '')
            ? (int)$context['heading_level_in_effect']
            : null;

        $this->generationContext = $context;
        $this->compositionLedger = $this->makeCompositionLedger($context);
    }

    /** Sentinel mode is opt-in so only the flow that performs substitution can turn it on. */
    private function makeCompositionLedger(array $context): ?CompositionLedger
    {
        if (!$this->toBool($context['composition_prescan_enabled'] ?? false)) {
            return null;
        }

        $ledger = new CompositionLedger(
            (string)($context['assn_id'] ?? ''),
            (string)($context['generated_doc_folder'] ?? ''),
            (string)($context['generation_run_id'] ?? '')
        );

        return $ledger->isUsable() ? $ledger : null;
    }

    private function emitAdaptiveTopicContent(string $topicKey, string $jKey, string $tier, string $content): string
    {
        $content = $this->dropDanglingExpressionBraces($topicKey, $content);
        $headingShift = $this->explicitHeadingLevelInEffect ?? $this->currentAdaptiveTopicHeadingLevel;
        $content = $this->shiftHeadingLevels($content, $headingShift);

        if ($this->compositionLedger === null || trim($content) === '') {
            return $content;
        }

        return $this->compositionLedger->recordEntry($topicKey, $jKey, $tier, $content);
    }

    /**
     * Depth (1-6) of the nearest ATX heading ("#", "##", ...) found on its own line
     * before $offset in $content, ignoring headings inside fenced code blocks.
     * Returns 0 when no heading precedes the offset.
     */
    private function headingLevelBeforeOffset(string $content, int $offset): int
    {
        if ($offset <= 0) {
            return 0;
        }

        $level = 0;
        $runningOffset = 0;
        $inFence = false;

        foreach (preg_split('/\r\n|\n|\r/', $content) as $line) {
            if ($runningOffset >= $offset) {
                break;
            }

            $trimmed = ltrim($line);
            if (str_starts_with($trimmed, '```') || str_starts_with($trimmed, '~~~')) {
                $inFence = !$inFence;
            } elseif (!$inFence && preg_match('/^(#{1,6})\s+\S/', $trimmed, $m)) {
                $level = strlen($m[1]);
            }

            $runningOffset += strlen($line) + 1;
        }

        return $level;
    }

    /**
     * Adds $shift to the depth of every ATX heading line in $content (capped at 6 #'s),
     * so a Adaptive Topic authored starting at "#" nests correctly under the heading level
     * in effect at its insertion point. Headings inside fenced code blocks are left alone.
     */
    private function shiftHeadingLevels(string $content, int $shift): string
    {
        if ($shift <= 0 || trim($content) === '') {
            return $content;
        }

        $lines = preg_split('/(\r\n|\n|\r)/', $content, -1, PREG_SPLIT_DELIM_CAPTURE);
        $inFence = false;

        for ($i = 0; $i < count($lines); $i += 2) {
            $trimmed = ltrim($lines[$i]);
            if (str_starts_with($trimmed, '```') || str_starts_with($trimmed, '~~~')) {
                $inFence = !$inFence;
                continue;
            }
            if ($inFence) {
                continue;
            }
            if (preg_match('/^(\s*)(#{1,6})(\s+\S.*)$/', $lines[$i], $m)) {
                $newDepth = min(6, strlen($m[2]) + $shift);
                $lines[$i] = $m[1] . str_repeat('#', $newDepth) . $m[3];
            }
        }

        return implode('', $lines);
    }

    /**
     * Truncated govdoc/AI content can end mid-expression. A single dangling "{"
     * makes the document brace scanner consume everything after it, which surfaces
     * as "unclosed expression" plus hundreds of phantom errors elsewhere.
     */
    private function dropDanglingExpressionBraces(string $topicKey, string $content): string
    {
        if ($content === '' || !str_contains($content, '{')) {
            return $content;
        }

        $openOffsets = [];
        $length = strlen($content);
        for ($i = 0; $i < $length; $i++) {
            $char = $content[$i];
            if ($char === '{') {
                $openOffsets[] = $i;
            } elseif ($char === '}' && !empty($openOffsets)) {
                array_pop($openOffsets);
            }
        }

        if (empty($openOffsets)) {
            return $content;
        }

        $cutAt = (int)$openOffsets[0];
        error_log(sprintf(
            'TemplateExpressionHandler: adaptiveTopic("%s") returned %d unclosed brace(s); truncating at offset %d to protect document parsing.',
            $topicKey,
            count($openOffsets),
            $cutAt
        ));

        return rtrim(substr($content, 0, $cutAt));
    }

    private function applyGoverningInsertOverlay(string $topicKey, string $jKey, string $baseContent, int $occurrence): string
    {
        $gateState = $this->getOverlayGateState();
        if ($baseContent === '' || !$gateState['enabled']) {
            $this->appendInsertTrace([
                'insert_occurrence' => $occurrence,
                'topic_key' => $topicKey,
                'jurisdiction_key' => $jKey,
                'status' => 'resolved_base_only',
                'skip_reason' => $baseContent === '' ? 'Base content empty.' : ('Governing overlay gate disabled: ' . $gateState['reason']),
                'base_length' => strlen($baseContent),
                'final_length' => strlen($baseContent),
                'overlay_enabled' => $gateState['enabled'],
                'overlay_applied' => false,
                'changed_output' => false,
                'additions_count' => 0,
                'conflicts_count' => 0,
                'gate_disable_ai_overlay' => $this->toBool($this->generationContext['disable_ai_overlay'] ?? false),
                'gate_create_ai_enhance_enabled' => $this->toBool($this->generationContext['create_ai_enhance_enabled'] ?? false),
                'gate_is_author_mode_test_publish' => $this->toBool($this->generationContext['is_author_mode_test_publish'] ?? false),
                'gate_assn_id' => (string)($this->generationContext['assn_id'] ?? ''),
            ]);
            return $baseContent;
        }

        if ($this->governingOverlayService === null) {
            $this->governingOverlayService = new GoverningInsertOverlayService();
        }

        try {
            $context = $this->generationContext;
            $context['ai_model'] = $context['ai_model'] ?? ($GLOBALS['ai_model'] ?? '');

            $overlay = $this->governingOverlayService->overlayInsert($topicKey, $jKey, $baseContent, $context);
            $final = trim((string)($overlay['content'] ?? ''));
            $finalContent = $final !== '' ? $final : $baseContent;
            $changed = $finalContent !== $baseContent;

            $this->appendInsertTrace([
                'insert_occurrence' => $occurrence,
                'topic_key' => $topicKey,
                'jurisdiction_key' => $jKey,
                'status' => 'resolved_with_overlay',
                'base_length' => strlen($baseContent),
                'final_length' => strlen($finalContent),
                'overlay_enabled' => true,
                'overlay_applied' => !empty($overlay['overlay_applied']),
                'changed_output' => $changed,
                'overlay_source' => (string)($overlay['overlay_source'] ?? ''),
                'cache_hit' => !empty($overlay['cache_hit']),
                'additions_count' => (int)($overlay['additions_count'] ?? 0),
                'conflicts_count' => (int)($overlay['conflicts_count'] ?? 0),
                'skip_reason' => (string)($overlay['skip_reason'] ?? ''),
                'ai_status' => (string)($overlay['ai_status'] ?? ''),
                'ai_response_chars' => (int)($overlay['ai_response_chars'] ?? 0),
                'ai_response_preview' => (string)($overlay['ai_response_preview'] ?? ''),
            ]);

            return $finalContent;
        } catch (\Throwable $e) {
            error_log('TemplateExpressionHandler insert overlay failed: ' . $e->getMessage());

            $this->appendInsertTrace([
                'insert_occurrence' => $occurrence,
                'topic_key' => $topicKey,
                'jurisdiction_key' => $jKey,
                'status' => 'overlay_error',
                'base_length' => strlen($baseContent),
                'final_length' => strlen($baseContent),
                'overlay_enabled' => true,
                'overlay_applied' => false,
                'changed_output' => false,
                'additions_count' => 0,
                'conflicts_count' => 0,
                'error' => $e->getMessage(),
            ]);

            return $baseContent;
        }
    }

    private function shouldApplyGoverningOverlay(): bool
    {
        $state = $this->getOverlayGateState();
        return $state['enabled'];
    }

    private function getOverlayGateState(): array
    {
        $disableOverlay = $this->toBool($this->generationContext['disable_ai_overlay'] ?? false);
        if ($disableOverlay) {
            return ['enabled' => false, 'reason' => 'disable_ai_overlay flag true'];
        }

        $enabled = $this->toBool($this->generationContext['create_ai_enhance_enabled'] ?? false);
        if (!$enabled) {
            $isNormalCreate = (($this->generationContext['mode'] ?? '') === 'normal_create_document');
            $hasRunId = !empty($this->generationContext['generation_run_id']);
            if ($isNormalCreate && $hasRunId) {
                $enabled = true;
                $this->generationContext['create_ai_enhance_enabled'] = true;
            }
        }
        if (!$enabled) {
            return ['enabled' => false, 'reason' => 'create_ai_enhance_enabled false'];
        }

        if ($this->toBool($this->generationContext['is_author_mode_test_publish'] ?? false)) {
            return ['enabled' => false, 'reason' => 'author mode test/publish run'];
        }

        $assnId = trim((string)($this->generationContext['assn_id'] ?? ''));
        if ($assnId === '') {
            $assnId = trim((string)($this->generationContext['assn_ID'] ?? ''));
        }
        if ($assnId === '' && isset($this->availableVariables['assn_ID'])) {
            $assnId = trim((string)$this->availableVariables['assn_ID']);
        }
        if ($assnId === '' && isset($this->availableVariables['assn_id'])) {
            $assnId = trim((string)$this->availableVariables['assn_id']);
        }
        if ($assnId === '' && isset($_SESSION['assn_ID'])) {
            $assnId = trim((string)$_SESSION['assn_ID']);
        }
        if ($assnId !== '') {
            $this->generationContext['assn_id'] = $assnId;
        }

        if ($assnId === '') {
            return ['enabled' => false, 'reason' => 'assn_id missing'];
        }

        return ['enabled' => true, 'reason' => 'ok'];
    }

    private function toBool($value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value) || is_float($value)) {
            return $value !== 0;
        }
        $norm = strtolower(trim((string)$value));
        return in_array($norm, ['1', 'true', 'yes', 'on'], true);
    }

    private function appendInsertTrace(array $payload): void
    {
        $bufferPayload = $payload;
        $bufferPayload['trace_recorded_at'] = date('c');
        $bufferPayload['generation_run_id'] = (string)($this->generationContext['generation_run_id'] ?? '');
        $this->insertTraceBuffer[] = $bufferPayload;

        $hasRunContext = !empty($this->generationContext['generation_run_id'])
            && !empty($this->generationContext['assn_id'])
            && !empty($this->generationContext['generated_doc_folder']);

        if (empty($this->generationContext['create_ai_enhance_enabled']) && !$hasRunContext) {
            return;
        }
        if (!empty($this->generationContext['is_author_mode_test_publish'])) {
            return;
        }

        $reportFile = $this->resolveGenerationReportFilePath();
        if ($reportFile === null) {
            return;
        }

        $reportDir = dirname($reportFile);
        if (!is_dir($reportDir) && !@mkdir($reportDir, 0777, true)) {
            return;
        }

        if (!is_file($reportFile)) {
            $this->ensureReportBootstrap($reportFile);
        }

        $entry = "## Insert outcome trace\n\n";
        $entry .= "```json\n" . json_encode($bufferPayload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n```\n\n";
        @file_put_contents($reportFile, $entry, FILE_APPEND);
    }

    public function consumeInsertTraceBuffer(): array
    {
        $out = $this->insertTraceBuffer;
        $this->insertTraceBuffer = [];
        return $out;
    }

    private function resolveGenerationReportFilePath(): ?string
    {
        global $path_userfiles;

        $assnId = trim((string)($this->generationContext['assn_id'] ?? ''));
        $docFolder = trim((string)($this->generationContext['generated_doc_folder'] ?? ''), '/');
        if ($assnId === '' || $docFolder === '') {
            return null;
        }

        $runId = trim((string)($this->generationContext['generation_run_id'] ?? ''));
        if ($runId === '') {
            $runId = date('Ymd-His');
        }
        $safeRun = preg_replace('/[^A-Za-z0-9\-_.]/', '_', $runId);
        $reportsDir = rtrim((string)$path_userfiles, '/') . '/' . $assnId . '/documents/' . $docFolder . '/reports/';
        return $reportsDir . 'Report_Issues in document generation-' . $safeRun . '.md';
    }

    private function ensureReportBootstrap(string $reportFile): void
    {
        $assnId = trim((string)($this->generationContext['assn_id'] ?? ''));
        $docFolder = trim((string)($this->generationContext['generated_doc_folder'] ?? ''), '/');
        $mode = trim((string)($this->generationContext['mode'] ?? 'normal_create_document'));
        $runId = trim((string)($this->generationContext['generation_run_id'] ?? date('Ymd-His')));

        $header = "# Issues in document generation\n\n" .
            '- Generated at: ' . date('c') . "\n" .
            '- Association ID: ' . $assnId . "\n" .
            '- Generated folder: ' . $docFolder . "\n" .
            '- Mode: ' . $mode . "\n\n";

        $bootstrap = "## Development bootstrap\n\n" .
            '<!-- generation-trace-stub:' . preg_replace('/[^A-Za-z0-9\-_.]/', '_', $runId) . ' -->' . "\n" .
            "- Report file created at generation start for diagnostics visibility.\n\n";

        @file_put_contents($reportFile, $header . $bootstrap);
    }

    /**
     * Every profile field formfields.json defines, as a blank variable when the profile lacks it.
     *
     * A profile saved before a field existed has no entry for it, and Symfony rejects an unknown variable outright, so a
     * template testing a field added later (valueExists(some_new_field)) failed for every older profile. A
     * field that is absent and a field left blank mean the same thing. Names formfields.json does not define still fail,
     * so a typo in a template is still reported.
     */
    public static function withBlankProfileFields(array $variables): array
    {
        foreach (array_keys(self::profileFieldTypes()) as $name) {
            if (!array_key_exists($name, $variables)) $variables[$name] = '';
        }
        return $variables;
    }

    private static function profileFieldTypes(): array
    {
        static $types = null;
        if ($types === null) {
            $types = [];
            $data = json_decode((string)@file_get_contents(dirname(__DIR__) . '/formfields.json'), true);
            foreach ((array)$data as $section => $fields) {
                if (!is_array($fields) || in_array($section, ['setup', 'appearance'], true)) continue;
                foreach ($fields as $name => $definition) {
                    if (!is_string($name) || !is_array($definition) || !isset($definition['type'])) continue;
                    if (str_starts_with($name, 'section') || str_starts_with($name, '_')) continue;
                    $types[$name] = $definition['type'];
                }
            }
        }
        return $types;
    }

    private array $variableTypes = [];
    private array $runtimeVariableNames = [];

    public function setVariableTypes(array $types): void
    {
        $this->variableTypes = $types;
    }

    public static function digitCount($value): int
    {
        if ($value !== null && !is_scalar($value)) {
            throw new \InvalidArgumentException('digitCount requires a scalar value.');
        }
        return preg_match_all('/[0-9]/', (string) $value);
    }

    private static function parseRequiredNumericValue($value): ?float
    {
        if (is_string($value)) {
            $value = trim($value);
            if (!preg_match('/^[+-]?(?:\d+(?:\.\d*)?|\.\d+)(?:[eE][+-]?\d+)?$/D', $value)) return null;
        } elseif (!is_int($value) && !is_float($value)) {
            return null;
        }
        $number = (float)$value;
        return is_finite($number) ? $number : null;
    }

    public static function requireFieldMin($value, $minimum, $errorMessage = null)
    {
        $number = self::parseRequiredNumericValue($value);
        if (func_num_args() < 3) $errorMessage = "This value must be at least $minimum.";
        return $number !== null && $number >= $minimum ? '' : $errorMessage;
    }

    public static function requireFieldRange($value, $minimum, $maximum, $errorMessage = null)
    {
        $number = self::parseRequiredNumericValue($value);
        if (func_num_args() < 4) $errorMessage = "This value must be between $minimum and $maximum.";
        return $number !== null && $number >= $minimum && $number <= $maximum ? '' : $errorMessage;
    }

    public static function textEdge($count, $value, string $side): string
    {
        if ((!is_int($count) && !is_float($count)) || !is_finite((float)$count) ||
            $count < 0 || floor($count) != $count || $count > 9007199254740991) {
            throw new \InvalidArgumentException("$side requires a nonnegative whole-number count.");
        }
        if ($value !== null && !is_scalar($value)) {
            throw new \InvalidArgumentException("$side requires a scalar text value.");
        }
        $text = (string)$value;
        if (preg_match_all('/./us', $text, $matches) === false) {
            throw new \InvalidArgumentException("$side requires valid Unicode text.");
        }
        $characters = $matches[0];
        $length = min($count, count($characters));
        if ($length === 0) return '';
        return implode('', array_slice($characters, $side === 'right' ? -$length : 0, $length));
    }

    public static function textCharacterCount($value): int
    {
        if ($value !== null && !is_scalar($value)) {
            throw new \InvalidArgumentException('textCharacterCount requires a scalar value.');
        }
        $whitespace = '[\x{0009}-\x{000D}\x{0020}\x{00A0}\x{1680}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}\x{FEFF}]';
        $text = preg_replace("/^$whitespace+|$whitespace+$/u", '', (string) $value);
        if ($text === null) {
            throw new \InvalidArgumentException('textCharacterCount requires valid UTF-8 text.');
        }
        return self::countUnicodeCodePoints($text);
    }

    private static function countUnicodeCodePoints(string $text): int
    {
        $count = preg_match_all('/./us', $text);
        if ($count === false) {
            throw new \InvalidArgumentException('Character counting requires valid UTF-8 text.');
        }
        return $count;
    }

    public static function requireFieldLength($value, $minLength, $errorMessage = "This field is required.")
    {
        if ($value !== null && !is_scalar($value)) {
            throw new \InvalidArgumentException('requireFieldLength requires a scalar value.');
        }
        $text = $value === true ? 'true' :
            ($value === null || $value === false || $value === 0 || $value === 0.0 ? '' : (string)$value);
        return self::countUnicodeCodePoints($text) >= $minLength ? '' : $errorMessage;
    }

    /**
     * Evaluate a template expression with enhanced error handling
     */
    public function evaluate(string $expression, array $variables = []): array
    {
        // Merge provided variables with any runtime variables created by let()
        // Runtime variables (from let()) take precedence over incoming variables
        $this->availableVariables = array_merge($variables, $this->availableVariables);
        $this->availableVariables = self::withBlankProfileFields($this->availableVariables);
        $normalizedVariables = $this->availableVariables;

        // Normalize legacy template syntax without changing quoted prose.
        $expression = $this->normalizeTemplateSyntax($expression);

        // Debug: Log ALL expressions to identify problematic ones (respects $debug from config.php)
        global $debug, $verbose;
        if ($debug || $verbose) {
            $expressionPreview = strlen($expression) > 100 ? substr($expression, 0, 100) . '...' : $expression;
            error_log("🔍 EVALUATING: $expressionPreview");
        }

        // Debug: Check if expression contains 'hasText' function
        if ($debug && strpos($expression, 'hasText(') !== false) {
            error_log("🔍 HASTEXT DEBUG: Expression has hasText() function: $expression");
            error_log("🔍 HASTEXT DEBUG: Registered functions: " . implode(', ', $this->availableFunctions));
        }

        // Debug: Check for potential legacy syntax patterns
        if ($debug && preg_match('/^IF\s+\{/', $expression)) {
            error_log("🚨 POTENTIAL LEGACY SYNTAX: $expression");
        }

        try {
            $normalizedVariables = $this->normalizeVariablesForEvaluation($this->availableVariables);
            $parsed = $this->expressionLanguage->parse($expression, array_keys($normalizedVariables));
            $nodes = $this->normalizeTemplateNode($parsed->getNodes());
            $result = $this->expressionLanguage->evaluate(new ParsedExpression($expression, $nodes), $normalizedVariables);
            if ($debug) {
                error_log("✅ SUCCESS: $expressionPreview → " . (is_string($result) ? substr($result, 0, 50) : json_encode($result)));
            }
            return [
                'success' => true,
                'result' => $result,
                'expression' => $expression,
                'error' => null
            ];
        } catch (SyntaxError $e) {
            if ($debug || $verbose) {
                error_log("🚨 SYMFONY SYNTAX ERROR: " . $e->getMessage());
            }
            if ($debug) {
                error_log("🚨 SYMFONY ERROR FULL: " . print_r($e, true));
            }

            // Try to extract the position from the Symfony error message (1-based index)
            $errorOffset = null;
            if (preg_match('/around position (\d+)/i', $e->getMessage(), $m)) {
                $errorOffset = max(1, (int)$m[1]);
            }

            return [
                'success' => false,
                'result' => null,
                'expression' => $expression,
                'error' => $this->formatErrorForAuthors($e, $expression, $this->availableVariables),
                'errorOffset' => $errorOffset // 1-based offset within the expression text
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'result' => null,
                'expression' => $expression,
                'error' => $this->formatGenericErrorForAuthors($e, $expression, $normalizedVariables)
            ];
        }
    }

    private function normalizeTemplateSyntax(string $expression): string
    {
        // Transform code only; quoted prose must retain its operators and dates.
        $transform = function (string $code): string {
            $code = preg_replace('/\bnew\s+Date\s*\(\s*\)\s*\.\s*getFullYear\s*\(\s*\)/', (string)(int)date('Y'), $code);
            $code = preg_replace('/(?<![!<>=])=(?![=>])/', '==', $code);
            $code = preg_replace('/\{([^{}:]+)\}/', '($1)', $code);
            return preg_replace_callback('/\b(fields\.)?([A-Za-z_]\w*)\.(options|value)\b/', function (array $match): string {
                $name = $match[2];
                $profileField = array_key_exists($name, self::profileFieldTypes()) && !isset($this->runtimeVariableNames[$name]);
                return array_key_exists($name, $this->availableVariables) && ($match[1] || $profileField) ? $name : $match[0];
            }, $code);
        };
        $result = '';
        $offset = 0;
        $length = strlen($expression);
        for ($i = 0; $i < $length; $i++) {
            if ($expression[$i] !== '"' && $expression[$i] !== "'") continue;
            $result .= $transform(substr($expression, $offset, $i - $offset));
            $start = $i;
            $quote = $expression[$i];
            while (++$i < $length) {
                if ($expression[$i] === '\\') $i++;
                elseif ($expression[$i] === $quote) break;
            }
            $result .= substr($expression, $start, $i - $start + 1);
            $offset = $i + 1;
        }
        return $result . $transform(substr($expression, $offset));
    }

    private function normalizeTemplateNode(Node $node): Node
    {
        // Clone cached Symfony nodes before applying template compatibility.
        $node = clone $node;
        foreach ($node->nodes as $key => $child) {
            $node->nodes[$key] = $this->normalizeTemplateNode($child);
        }
        if ($node instanceof NameNode) {
            $name = $node->attributes['name'];
            $type = array_key_exists($name, $this->variableTypes) ? $this->variableTypes[$name] : (self::profileFieldTypes()[$name] ?? null);
            $node->attributes['templateNumeric'] = $type === 'number' && !isset($this->runtimeVariableNames[$name]);
        }
        if ($node instanceof FunctionNode && $node->attributes['name'] === 'ifThen') {
            $branches = array_slice($node->nodes['arguments']->nodes, 1);
            $node->attributes['templateNumeric'] = count($branches) === 2;
            foreach ($branches as $branch) {
                $node->attributes['templateNumeric'] = $node->attributes['templateNumeric'] &&
                    (($branch->attributes['templateNumeric'] ?? false) ||
                        ($branch instanceof ConstantNode && is_numeric($branch->attributes['value']) && !is_string($branch->attributes['value'])));
            }
        }
        if ($node instanceof BinaryNode && in_array($node->attributes['operator'], ['+', '-', '*', '/', '%'], true)) {
            return new TemplateBinaryNode($node->attributes['operator'], $node->nodes['left'], $node->nodes['right']);
        }
        if ($node instanceof ConstantNode && is_string($node->attributes['value']) && str_contains($node->attributes['value'], '{')) {
            $rendered = $this->processTemplate($node->attributes['value'], $this->availableVariables);
            if ($rendered['hasErrors']) {
                throw new \InvalidArgumentException($rendered['errors'][0]['error']);
            }
            return new ConstantNode($rendered['processedContent']);
        }
        return $node;
    }

    private function normalizeVariablesForEvaluation(array $variables): array
    {
        $normalized = [];
        foreach ($variables as $key => $value) {
            $type = array_key_exists($key, $this->variableTypes)
                ? $this->variableTypes[$key]
                : (self::profileFieldTypes()[$key] ?? null);
            $normalized[$key] = !isset($this->runtimeVariableNames[$key]) && $type === 'number'
                ? $this->normalizeScalarForMath($value, (string)$key) : $value;
        }
        return $normalized;
    }

    private function normalizeScalarForMath($value, string $key)
    {
        if (!is_string($value)) {
            return $value;
        }

        $trimmed = trim($value);
        if ($trimmed === '') {
            return $value;
        }

        // Convert common numeric string formats (including comma separators)
        // to numbers so Symfony arithmetic does not hit PHP 8 TypeErrors.
        $candidate = str_replace([',', '$', '%'], '', $trimmed);
        if (!preg_match('/^-?\d+(?:\.\d+)?$/', $candidate)) {
            return $value;
        }

        $number = (float)$candidate;
        if (!is_finite($number) || abs($number) > 9007199254740991) {
            throw new \InvalidArgumentException("Numeric value for $key cannot be represented safely.");
        }
        return str_contains($candidate, '.') ? $number : (int)$candidate;
    }

    /**
     * Detect Facelift style markers (Pandoc attribute blocks) so we skip Symfony evaluation.
     */
    private function isFaceliftStyleMarker(string $expressionText): bool
    {
        $expr = trim($expressionText);
        if ($expr === '') {
            return false;
        }

        $optionToken = '(?:[a-zA-Z_][\w.-]*\s*=\s*[^\s]+|\.[a-zA-Z_][\w-]*|#[a-zA-Z_][\w-]*|close_frame|pdf_anchor_strict)';
        if (str_contains($expr, '=') && preg_match('/(?:^|\s)(?:close_frame|pdf_anchor_strict)(?:\s|$)/', $expr)
            && !preg_match('/[(){}]/', $expr)
            && preg_match('/^' . $optionToken . '(?:\s+' . $optionToken . ')*$/', $expr)) {
            return true;
        }

        // Attribute blocks that start with # or . and include style keywords are display-only
        $first = $expr[0];
        if (($first === '#' || $first === '.') && stripos($expr, 'style') !== false) {
            return true;
        }

        // If it contains the style keyword and no obvious code operators/parens, treat as facelift-only
        if (stripos($expr, 'style') !== false) {
            if (!preg_match('/[(){}<>?+*\\\/]/', $expr)) {
                return true;
            }
        }

        return false;
    }


    /**
     * Process template content with expressions (replaces your current evalExpressions)
     */
    public function processTemplate(string $content, array $variables = []): array
    {
        $this->availableVariables = $variables;
        $errors = [];
        $processedContent = $content;

        // Match expressions using {expression} syntax instead of ${expression}
        $matches = self::templateExpressionMatches($content);

        if ($matches[0]) {
            // Process matches in reverse order to maintain positions
            $matchesReversed = array_reverse(array_map(null, $matches[0], $matches[1]));

            foreach ($matchesReversed as $index => [$fullMatch, $expression]) {
                [$fullText, $position] = $fullMatch;
                [$expressionText, $exprPosition] = $expression;

                // Use $this->availableVariables which includes let() created variables
                error_log("🔍 EVALUATE: About to evaluate expression: " . $expressionText);
                error_log("🔍 EVALUATE: Available variables count: " . count($this->availableVariables));

                if ($this->isFaceliftStyleMarker($expressionText)) {
                    error_log("INFO PROCESS TEMPLATE: Skipping facelift style marker: " . substr($expressionText, 0, 80));
                    continue;
                }
                // Adaptive Topics with markdown headings are nested under whatever heading is in effect here.
                $this->currentAdaptiveTopicHeadingLevel = $this->headingLevelBeforeOffset($content, $position);
                $result = $this->evaluate($expressionText, $this->availableVariables);

                if ($result['success']) {
                    // Replace the expression with the evaluated result
                    $value = $result['result'];
                    if (is_array($value)) {
                        $value = array_is_list($value) ? implode(',', $value) : '[object Object]';
                    }
                    $processedContent = substr_replace($processedContent, (string)$value, $position, strlen($fullText));
                    error_log("✅ PROCESS TEMPLATE: Successfully evaluated expression: " . substr($expressionText, 0, 50));
                } else {
                    error_log("🚨 PROCESS TEMPLATE: Expression failed: " . substr($expressionText, 0, 50));
                    error_log("🚨 PROCESS TEMPLATE: Error: " . $result['error']);

                    // Keep original expression and record error
                    // Derive precise character position when available from Symfony syntax errors
                    $errorOffset = $result['errorOffset'] ?? null; // 1-based offset within expression text
                    $absoluteStart = $position;
                    $absoluteEnd = $position + strlen($fullText);
                    if (is_int($errorOffset) && $errorOffset > 0) {
                        $relativeZeroBased = max(0, $errorOffset - 1);
                        $absoluteStart = $position + $relativeZeroBased;
                        $absoluteEnd = $absoluteStart + 1;
                    }

                    $errorData = [
                        'expression' => $expressionText,
                        'fullMatch' => $fullText,
                        'position' => $position,
                        'startPosition' => $absoluteStart,
                        'endPosition' => $absoluteEnd,
                        'error' => $result['error'],
                        'index' => count($errors) + 1,
                        'errorOffset' => $errorOffset
                    ];

                    // � UNIVERSAL SMART CONTEXT: Add enhanced context for ALL error types
                    $errorPosition = $this->findErrorPositionInContent($content, $errorData, $result['error']);
                    if ($errorPosition !== false) {
                        error_log("� PROCESS TEMPLATE: Adding universal smart context at position {$errorPosition}");
                        $smartContext = $this->getUniversalSmartContext($content, $errorPosition, 150);
                        $errorData['contextBefore'] = $smartContext['contextBefore'];
                        $errorData['contextAfter'] = $smartContext['contextAfter'];
                        error_log("🎯 UNIVERSAL CONTEXT RESULT: before='" . substr($smartContext['contextBefore'], -30) . "' after='" . substr($smartContext['contextAfter'], 0, 30) . "'");
                    } else {
                        error_log("🚨 PROCESS TEMPLATE: Could not determine error position for smart context");
                    }

                    $errors[] = $errorData;
                }
            }
        }

        // Ensure every error has start/end positions; fallback to locating the full match in content
        $errors = $this->fillMissingPositions($content, $errors);

        // Build evaluatedText with error markers for client-side navigation
        $evaluatedText = $this->injectErrorMarkers($content, $errors);

        return [
            'processedContent' => $processedContent,
            'originalContent' => $content,
            'evaluatedText' => $evaluatedText,
            'errors' => $errors,
            'errorCount' => count($errors),
            'hasErrors' => count($errors) > 0
        ];
    }

    private static function templateExpressionMatches(string $content): array
    {
        $matches = [[], []];
        $length = strlen($content);
        $fence = null;
        for ($i = 0; $i < $length; $i++) {
            if (($i === 0 || $content[$i - 1] === "\n") &&
                preg_match('/\G[ \t]*(`{3,}|~{3,})([^\n]*)(?:\n|$)/A', $content, $marker, 0, $i)) {
                if ($fence === null) $fence = $marker[1];
                elseif ($marker[1][0] === $fence[0] && strlen($marker[1]) >= strlen($fence) && trim($marker[2]) === '') $fence = null;
                $i += strlen($marker[0]) - 1;
                continue;
            }
            if ($fence !== null) continue;
            if ($content[$i] !== '{') continue;
            $start = $i;
            $depth = 1;
            $quote = null;
            for ($i++; $i < $length; $i++) {
                $char = $content[$i];
                if ($quote !== null) {
                    if ($char === '\\') $i++;
                    elseif ($char === $quote) $quote = null;
                } elseif ($char === '"' || $char === "'") {
                    $quote = $char;
                } elseif ($char === '{') {
                    $depth++;
                } elseif ($char === '}' && --$depth === 0) {
                    $matches[0][] = [substr($content, $start, $i - $start + 1), $start];
                    $matches[1][] = [substr($content, $start + 1, $i - $start - 1), $start + 1];
                    break;
                }
            }
            if ($depth !== 0) throw new \InvalidArgumentException('Unclosed template expression.');
        }
        return $matches;
    }

    /**
     * Inject error marker spans into the original content for navigation/highlighting
     * @param string $content
     * @param array $errors
     * @return string
     */
    private function injectErrorMarkers(string $content, array $errors): string
    {
        if (empty($errors)) {
            return $content;
        }

        // Sort errors by start position to apply markers from left to right
        usort($errors, function ($a, $b) {
            return ($a['startPosition'] ?? $a['position'] ?? 0) <=> ($b['startPosition'] ?? $b['position'] ?? 0);
        });

        $offset = 0;
        $annotated = $content;

        foreach ($errors as $err) {
            $start = $err['startPosition'] ?? $err['position'] ?? null;
            $end = $err['endPosition'] ?? null;
            if ($start === null || $end === null || $end <= $start) {
                continue;
            }

            $id = $err['index'] ?? null;
            if ($id === null) {
                continue;
            }

            $startAdj = $start + $offset;
            $endAdj = $end + $offset;
            if ($startAdj < 0 || $endAdj > strlen($annotated) || $startAdj >= $endAdj) {
                continue;
            }

            $before = substr($annotated, 0, $startAdj);
            $middle = substr($annotated, $startAdj, $endAdj - $startAdj);
            $after = substr($annotated, $endAdj);

            $marker = '<span data-error-id="' . htmlspecialchars((string)$id, ENT_QUOTES, 'UTF-8') . '" class="template-error-marker">' . $middle . '</span>';
            $annotated = $before . $marker . $after;

            $offset += strlen($marker) - ($endAdj - $startAdj);
        }

        return $annotated;
    }

    /**
     * Best-effort: add start/end positions and context when missing
     */
    private function fillMissingPositions(string $content, array $errors): array
    {
        $length = strlen($content);

        foreach ($errors as &$err) {
            $start = $err['startPosition'] ?? $err['position'] ?? null;
            $end = $err['endPosition'] ?? null;

            if ($start === null || $end === null || $end <= $start || $start < 0 || $end > $length) {
                // Try to locate by fullMatch first, then expression
                $needle = $err['fullMatch'] ?? $err['expression'] ?? null;
                if ($needle !== null && $needle !== '') {
                    $pos = strpos($content, $needle);
                    if ($pos !== false) {
                        $start = $pos;
                        $end = $pos + strlen($needle);
                    }
                }
            }

            if ($start !== null && $end !== null && $end > $start) {
                $err['startPosition'] = $start;
                $err['endPosition'] = $end;

                // Add context if missing
                if (!isset($err['contextBefore']) || !isset($err['contextAfter'])) {
                    $smartContext = $this->getUniversalSmartContext($content, $start, 150);
                    $err['contextBefore'] = $err['contextBefore'] ?? $smartContext['contextBefore'];
                    $err['contextAfter'] = $err['contextAfter'] ?? $smartContext['contextAfter'];
                }
            }
        }

        return $errors;
    }

    /**
     * Format Symfony syntax errors for template authors
     */
    private function formatErrorForAuthors(SyntaxError $e, string $expression, array $variables): string
    {
        $message = $e->getMessage();

        // Apply error pattern translation first
        $translatedMessage = $this->applyErrorPatternTranslation($message);
        if ($translatedMessage !== $message) {
            // Pattern translation was applied, return the author-friendly message
            return $translatedMessage;
        }

        // Extract position information if available
        $position = '';
        $locationContext = '';
        if (preg_match('/around position (\d+)/', $message, $matches)) {
            $pos = (int)$matches[1];
            $position = " at character {$pos}";

            // 🎯 SMART CONTEXT: Use sentence boundary detection for valueOf errors
            $contextBefore = '';
            $contextAfter = '';
            $isValueOfError = strpos($message, 'valueOf') !== false;

            if ($isValueOfError) {
                error_log("🎯 SYMFONY SMART CONTEXT: Found valueOf error at position {$pos}");

                // 🔧 POSITION MAPPING FIX: Symfony expression uses ~ while original uses +
                // Find valueOf in the original expression to get correct position
                $valueOfPosition = strpos($expression, 'valueOf(');
                if ($valueOfPosition !== false) {
                    $correctedPos = $valueOfPosition;
                    error_log("🔧 POSITION CORRECTION: Original pos {$pos} → corrected pos {$correctedPos} by finding 'valueOf(' in original expression");
                } else {
                    $correctedPos = $pos;
                    error_log("🔧 POSITION CORRECTION: valueOf not found in original expression, using original pos {$pos}");
                }

                // Search backwards for sentence boundary (period + space) from corrected position
                $searchStart = max(0, $correctedPos - 300);
                $searchText = substr($expression, $searchStart, $correctedPos - $searchStart);
                $lastPeriodPos = strrpos($searchText, '. ');

                if ($lastPeriodPos !== false) {
                    $sentenceStart = $searchStart + $lastPeriodPos + 2; // +2 to skip ". "
                    $maxLength = 150;
                    $actualLength = min($maxLength, $correctedPos - $sentenceStart);
                    $contextBefore = substr($expression, $sentenceStart, $actualLength);
                    error_log("🎯 SYMFONY SMART CONTEXT: Using sentence boundary context from corrected position: '{$contextBefore}'");
                } else {
                    // Fallback to simple context if no sentence boundary found
                    $beforePos = max(0, $correctedPos - 50);
                    $contextBefore = substr($expression, $beforePos, $correctedPos - $beforePos);
                    error_log("🎯 SYMFONY SMART CONTEXT: No sentence boundary, using fallback context from corrected position");
                }

                // For valueOf errors, after context is less important, keep it short
                $contextAfter = substr($expression, $pos, 20);
            } else {
                // Original logic for non-valueOf errors
                $beforePos = max(0, $pos - 15);
                $afterPos = min(strlen($expression), $pos + 15);
                $contextBefore = substr($expression, $beforePos, $pos - $beforePos);
                $contextAfter = substr($expression, $pos, $afterPos - $pos);
            }

            // Highlight the problematic character/area with visual emphasis
            $problemChar = substr($expression, $pos, 1);
            $highlightedChar = "<span style='background-color: #ffb3ba; padding: 2px 4px; border-radius: 3px; font-weight: bold;'>{$problemChar}</span>";
            $locationContext = "\n📍 Exact location in your expression:\n" .
                "   ...{$contextBefore}{$highlightedChar}{$contextAfter}...";
        }

        // Handle "Unexpected token" errors with author-friendly language
        if (strpos($message, 'Unexpected token') !== false) {
            // Extract the problematic token
            if (preg_match("/Unexpected token '([^']+)'/", $message, $matches)) {
                $token = $matches[1];

                // Provide specific guidance based on the token
                $guidance = $this->getTokenGuidance($token, $expression);

                return "❌ Extra Character Found: '{$token}'{$position}\n" .
                    "💡 {$guidance}\n" .
                    "🔍 Look for unmatched parentheses, brackets, or extra punctuation{$locationContext}";
            }

            // Generic unexpected token handling
            return "❌ Unexpected Character Found{$position}\n" .
                "💡 There's an extra or misplaced character in your expression\n" .
                "🔍 Check for unmatched parentheses ( ), brackets [ ], or extra punctuation{$locationContext}";
        }

        // Handle different types of syntax errors with user-friendly messages
        if (strpos($message, 'Variable') !== false && strpos($message, 'is not defined') !== false) {
            if (preg_match('/Variable "([^"]+)" is not defined/', $message, $matches)) {
                $varName = $matches[1];
                $availableVars = array_keys($variables);
                return ErrorMessages::getVariableError($varName, $availableVars) . $locationContext;
            }
        }

        if (strpos($message, 'Unknown function') !== false) {
            if (preg_match('/Unknown function "([^"]+)"/', $message, $matches)) {
                $funcName = $matches[1];
                return ErrorMessages::getFunctionError($funcName, $this->availableFunctions) . $locationContext;
            }
        }

        if (strpos($message, 'expected') !== false) {
            return ErrorMessages::getSyntaxError('missing_character', [
                'DETAILS' => $message
            ]) . $locationContext;
        }

        // Generic syntax error with helpful context
        return ErrorMessages::getSyntaxError('generic_error', [
            'DETAILS' => $message,
            'EXPRESSION' => $expression
        ]) . $locationContext;
    }

    /**
     * Apply error pattern translation from template-error-messages.json
     */
    private function applyErrorPatternTranslation(string $message): string
    {
        // Load error patterns from JSON
        $jsonPath = __DIR__ . '/template-error-messages.json';
        if (!file_exists($jsonPath)) {
            return $message; // No translation file, return original
        }

        $json = file_get_contents($jsonPath);
        $config = json_decode($json, true);

        if (!isset($config['error_patterns'])) {
            return $message; // No error patterns defined
        }

        // Define pattern priority order - more specific patterns first
        $patternOrder = [
            'parameter_pattern',  // Most specific - exact function parameter errors
            'unexpected_identifier', // Specific - identifier errors in ternary context
            'ternary_operator'    // General - ternary operator structure errors
        ];

        // Check patterns in priority order
        foreach ($patternOrder as $patternKey) {
            if (!isset($config['error_patterns'][$patternKey])) {
                continue;
            }

            $patternData = $config['error_patterns'][$patternKey];
            if (isset($patternData['pattern'])) {
                // Use regex matching for pattern detection
                if (preg_match('/' . $patternData['pattern'] . '/i', $message)) {
                    // Pattern matches - return the author-friendly message
                    return $patternData['message'];
                }
            }
        }

        // Check any remaining patterns not in the priority list
        foreach ($config['error_patterns'] as $patternKey => $patternData) {
            if (in_array($patternKey, $patternOrder)) {
                continue; // Already checked
            }

            if (isset($patternData['pattern'])) {
                if (preg_match('/' . $patternData['pattern'] . '/i', $message)) {
                    return $patternData['message'];
                }
            }
        }

        return $message; // No pattern matched, return original
    }

    /**
     * Public interface for translating JavaScript error messages
     * Used by AJAX endpoint to provide unified error translation
     */
    public function translateErrorForJavaScript(string $message): string
    {
        return $this->applyErrorPatternTranslation($message);
    }

    /**
     * Provide specific guidance based on the unexpected token
     */
    private function getTokenGuidance(string $token, string $expression): string
    {
        return ErrorMessages::getTokenGuidance($token, true);
    }

    /**
     * Format generic errors for template authors
     */
    private function formatGenericErrorForAuthors(\Throwable $e, string $expression, array $variables): string
    {
        if ($e instanceof \TypeError) {
            $msg = $e->getMessage();
            if (stripos($msg, 'Unsupported operand types') !== false && strpos($msg, '+') !== false) {
                return "❌ Type Mismatch in Arithmetic\n" .
                    "💡 One or more values used with '+' are text rather than numbers.\n" .
                    "🔍 Expression: {$expression}";
            }
        }
        $message = $this->applyErrorPatternTranslation($e->getMessage());
        return "❌ Expression Error: {$message}\n" .
            "🔍 Expression: {$expression}";
    }

    /**
     * Implementation of numberToWords function (simplified version)
     */
    private function numberToWords($number): string
    {
        $number = (int)round((float)$number);
        if ($number < 0) return 'negative ' . $this->numberToWords(-$number);
        if ($number == 0) return 'zero';

        $words = [
            '',
            'one',
            'two',
            'three',
            'four',
            'five',
            'six',
            'seven',
            'eight',
            'nine',
            'ten',
            'eleven',
            'twelve',
            'thirteen',
            'fourteen',
            'fifteen',
            'sixteen',
            'seventeen',
            'eighteen',
            'nineteen',
            'twenty'
        ];

        if ($number <= 20) return $words[$number];
        if ($number < 100) {
            $tens = ['', '', 'twenty', 'thirty', 'forty', 'fifty', 'sixty', 'seventy', 'eighty', 'ninety'];
            return $tens[intval($number / 10)] . ($number % 10 ? '-' . $words[$number % 10] : '');
        }

        return (string)$number; // Fallback for larger numbers
    }

    /**
     * Implementation of yearsSince function
     */
    private function yearsSince($year): int
    {
        if (is_string($year) && strlen($year) === 4) {
            $year = (int)$year;
        }
        $yearInt = is_numeric($year) ? (int)$year : 0;
        return (int)date('Y') - $yearInt;
    }

    /**
     * Implementation of lengthOf function
     * Modern syntax only: lengthOf(field_value) - field value is passed directly
     */
    private function lengthOf($value)
    {
        // Check if this looks like a quoted field name (legacy syntax)
        if (is_string($value) && isset($this->availableVariables[$value])) {
            throw new \Exception("❌ Quoted Field Reference Error\n💡 Use lengthOf({$value}) instead of lengthOf(\"{$value}\")\n🔄 Modern syntax passes the field value directly, not the field name in quotes.");
        }

        // Modern syntax: use the value directly (field value was passed)
        $stringValue = (string)$value;
        return strlen($stringValue);
    }
    /**
     * Implementation of valueExists function
     * Modern syntax only: valueExists(field_value) - field value is passed directly
     */
    private function valueExists($value): bool
    {
        // Check if this looks like a quoted field name (legacy syntax)
        if (is_string($value) && isset($this->availableVariables[$value])) {
            throw new \Exception("❌ Quoted Field Reference Error\n💡 Use valueExists({$value}) instead of valueExists(\"{$value}\")\n🔄 Modern syntax passes the field value directly, not the field name in quotes.");
        }

        // Modern syntax: check the value directly (field value was passed)
        return !empty($value);
    }

    /**
     * Implementation of hasText function
     * Modern syntax: hasText(field_value, "search_text") - field value is passed directly
     */
    private function hasText($haystack, $needle): bool
    {
        // Check if first parameter looks like a quoted field name (legacy syntax)
        if (is_string($haystack) && isset($this->availableVariables[$haystack])) {
            throw new \Exception("❌ Quoted Field Reference Error\n💡 Use hasText({$haystack}, \"{$needle}\") instead of hasText(\"{$haystack}\", \"{$needle}\")\n🔄 Modern syntax passes the field value directly as the first parameter.");
        }

        // Case-insensitive search (like JavaScript implementation)
        return stripos((string)$haystack, (string)$needle) !== false;
    }

    /**
     * Implementation of pluralize function
     */
    private function pluralize($count, string $singular, ?string $plural = null): string
    {
        $countNum = is_numeric($count) ? (float)$count : 0.0;
        if ((int)round($countNum) === 1) return $singular;
        return $plural ?? $singular . 's';
    }

    /**
     * Implementation of conditionalPlural function
     * Matches JavaScript implementation in profiler_form.php
     */
    private function conditionalPlural($fieldname, $format, string $word, string $post = ''): string
    {
        $value = is_string($fieldname) && array_key_exists($fieldname, $this->availableVariables)
            ? $this->availableVariables[$fieldname] : $fieldname;
        if (is_array($value) && array_key_exists('value', $value)) $value = $value['value'];
        if ($value !== null && !is_scalar($value)) {
            throw new \InvalidArgumentException('conditionalPlural requires a scalar count or field name.');
        }
        $num = is_numeric($value) || is_bool($value) ? (int)$value : 0;
        $formatInt = is_numeric($format) ? (int)$format : 0;
        if (!$num) return '';
        $result = $num > 1 ? $word . 's' : $word;
        if ($formatInt) {
            $result = ($formatInt === 2 ? $this->numberToWords($num) : $num) . ' ' . $result . $post;
        }
        return $result;
    }

    /**
     * Implementation of objJoined function
     * Join selected checkbox options with a divider
     */
    private function objJoined($fieldname, string $divider = ', '): string
    {
        if (!is_string($fieldname) && !is_array($fieldname)) {
            throw new \InvalidArgumentException('objJoined requires a checkbox options map or field name.');
        }
        if (is_string($fieldname)) {
            if (!isset($this->availableVariables[$fieldname])) return '[No items selected]';
            $fieldValue = $this->availableVariables[$fieldname];
            if (!is_array($fieldValue)) {
                error_log("objJoined: Field '$fieldname' is not a checkbox field (not an array)");
                return '[No items selected]';
            }
        } else $fieldValue = $fieldname;
        $selected = [];
        foreach ($fieldValue as $key => $value) {
            if ($value === true) $selected[] = $key;
        }
        return $selected ? implode($divider, $selected) : '[Nothing selected from list of items]';
    }

    /**
     * Implementation of upperCase function
     */
    private function upperCase(string $text): string
    {
        return strtoupper($text);
    }

    /**
     * Implementation of lowerCase function
     */
    private function lowerCase(string $text): string
    {
        return strtolower($text);
    }

    /**
     * Implementation of titleCase function
     */
    private function titleCase(string $text): string
    {
        // Convert to lowercase first, then capitalize significant words
        $text = strtolower($text);

        // List of words that should not be capitalized (articles, prepositions, conjunctions)
        $lowercaseWords = [
            'a',
            'an',
            'and',
            'as',
            'at',
            'but',
            'by',
            'for',
            'if',
            'in',
            'is',
            'nor',
            'of',
            'on',
            'or',
            'the',
            'to',
            'up',
            'yet',
            'with',
            'from',
            'into',
            'onto',
            'upon',
            'over',
            'under',
            'above',
            'below',
            'across',
            'through',
            'during',
            'before',
            'after',
            'until',
            'while',
            'since'
        ];

        // Split into words and process each
        $words = preg_split('/(\s+)/', $text, -1, PREG_SPLIT_DELIM_CAPTURE);

        for ($i = 0; $i < count($words); $i++) {
            $word = trim($words[$i]);

            // Skip if it's just whitespace
            if (empty($word) || ctype_space($words[$i])) {
                continue;
            }

            // Always capitalize first and last words, regardless of type
            if ($i === 0 || $i === count($words) - 1) {
                $words[$i] = ucfirst($words[$i]);
            }
            // For middle words, check if they should remain lowercase
            else if (in_array($word, $lowercaseWords)) {
                $words[$i] = $word; // Keep lowercase
            }
            // Capitalize significant words
            else {
                $words[$i] = ucfirst($words[$i]);
            }
        }

        return implode('', $words);
    }

    /**
     * Include file contents - uses centralized path resolution from config.php
     * Supports relative paths like ../OtherTemplate/file.md from current template directory
     * Normal mode: /publications/authors/[author_ID]/templates/[document_id]/[document_name]
     * Author mode: /authorfiles/[author_ID]/templates/[document_id]/[document_name]
     */
    private function includeFile(string $filename): string
    {
        try {
            // Load config.php for centralized path resolution
            $configPath = dirname(__DIR__) . '/docs_factory/config.php';
            require_once $configPath;

            // Use centralized include file finder from config.php with current template directory
            $result = findIncludeFile($filename, $this->currentTemplateDir);

            if ($result['found']) {
                error_log("Successfully included file from: {$result['path']}");
                return $result['content'];
            } else {
                error_log("Include file not found: {$result['error']}");
                return '';
            }
        } catch (\Exception $e) {
            error_log("Exception in includeFile: " . $e->getMessage());
            return '';
        }
    }

    private function includeOnceFile(string $filename): string
    {
        try {
            // Load config.php for centralized path resolution
            $configPath = dirname(__DIR__) . '/docs_factory/config.php';
            require_once $configPath;

            // Get the resolved path for tracking
            $result = findIncludeFile($filename, $this->currentTemplateDir);

            if (!$result['found']) {
                error_log("includeOnce: File not found (silent): {$filename}");
                return ''; // Silent failure for includeOnce
            }

            $fullPath = $result['path'];

            // Check if already included
            if (in_array($fullPath, $this->includedFiles)) {
                error_log("includeOnce: File already included, skipping: {$filename}");
                return ''; // Return empty string
            }

            // Mark as included
            $this->includedFiles[] = $fullPath;

            error_log("includeOnce: Successfully included file from: {$fullPath}");
            return $result['content'];
        } catch (\Exception $e) {
            error_log("includeOnce: Exception - {$e->getMessage()}");
            return ''; // Silent failure for includeOnce
        }
    }

    private function requireFile(string $filename): string
    {
        try {
            // Load config.php for centralized path resolution
            $configPath = dirname(__DIR__) . '/docs_factory/config.php';
            require_once $configPath;

            // Use centralized include file finder from config.php with current template directory
            $result = findIncludeFile($filename, $this->currentTemplateDir);

            if ($result['found']) {
                error_log("require: Successfully included file from: {$result['path']}");
                return $result['content'];
            } else {
                $errorMsg = "[ERROR: Required file not found - {$filename}]";
                error_log("require: {$errorMsg}");
                return $errorMsg; // Return error in output
            }
        } catch (\Exception $e) {
            $errorMsg = "[ERROR: Required file access denied - {$filename}]";
            error_log("require: Exception - " . $e->getMessage());
            return $errorMsg; // Return error in output
        }
    }

    private function requireOnceFile(string $filename): string
    {
        try {
            // Load config.php for centralized path resolution
            $configPath = dirname(__DIR__) . '/docs_factory/config.php';
            require_once $configPath;

            // Get the resolved path for tracking
            $result = findIncludeFile($filename, $this->currentTemplateDir);

            if (!$result['found']) {
                $errorMsg = "[ERROR: Required file not found - {$filename}]";
                error_log("requireOnce: {$errorMsg}");
                return $errorMsg; // Return error in output
            }

            $fullPath = $result['path'];

            // Check if already included
            if (in_array($fullPath, $this->includedFiles)) {
                error_log("requireOnce: File already included, skipping: {$filename}");
                return ''; // Return empty string
            }

            // Mark as included
            $this->includedFiles[] = $fullPath;

            error_log("requireOnce: Successfully included file from: {$fullPath}");
            return $result['content'];
        } catch (\Exception $e) {
            $errorMsg = "[ERROR: Required file access denied - {$filename}]";
            error_log("requireOnce: Exception - " . $e->getMessage());
            return $errorMsg; // Return error in output
        }
    }

    /**
     * Reset the included files registry (called at start of each evaluation)
     */
    public function resetIncludedFiles(): void
    {
        $this->includedFiles = [];
        error_log("Include registry reset");
    }

    /**
     * Get available variables for help messages
     */
    public function getAvailableVariables(): array
    {
        return array_keys($this->availableVariables);
    }

    /**
     * Get all available variables with their values (for let() persistence)
     */
    public function getAllVariablesWithValues(): array
    {
        return $this->availableVariables;
    }

    /**
     * Set available variables (for let() persistence across evaluations)
     */
    public function setAvailableVariables(array $variables): void
    {
        $this->availableVariables = array_merge($this->availableVariables, $variables);
        foreach ($variables as $name => $_) $this->runtimeVariableNames[$name] = true;
    }

    /**
     * Get available functions for help messages
     */
    public function getAvailableFunctions(): array
    {
        return $this->availableFunctions;
    }

    /**
     * Find error position in content for universal smart context
     */
    private function findErrorPositionInContent(string $content, array $errorData, string $errorMessage): int|false
    {
        error_log("🔍 FIND ERROR POSITION: Looking for error in content, message: " . substr($errorMessage, 0, 100));

        // Extract function name from error message using regex
        if (preg_match('/The function "([^"]+)" does not exist/', $errorMessage, $matches)) {
            $functionName = $matches[1];
            error_log("🔍 FIND ERROR POSITION: Extracted function name: {$functionName}");

            // Look for the function call in content
            $position = strpos($content, $functionName . '(');
            if ($position !== false) {
                error_log("🎯 FIND ERROR POSITION: Found {$functionName} at position {$position}");
                return $position;
            }

            // Also try without parentheses in case it's a variable reference
            $position = strpos($content, $functionName);
            if ($position !== false) {
                error_log("🎯 FIND ERROR POSITION: Found {$functionName} (variable) at position {$position}");
                return $position;
            }
        }

        // Try other common error patterns
        if (preg_match('/Variable "([^"]+)" is not defined/', $errorMessage, $matches)) {
            $variableName = $matches[1];
            error_log("🔍 FIND ERROR POSITION: Looking for undefined variable: {$variableName}");

            $position = strpos($content, $variableName);
            if ($position !== false) {
                error_log("🎯 FIND ERROR POSITION: Found variable {$variableName} at position {$position}");
                return $position;
            }
        }

        // Generic search for common function names
        $commonFunctions = ['valueOf', 'upperCase', 'lowerCase', 'formatCurrency', 'formatDate', 'numberToWords', 'pluralize'];
        foreach ($commonFunctions as $func) {
            if (strpos($errorMessage, $func) !== false) {
                $position = strpos($content, $func . '(');
                if ($position !== false) {
                    error_log("🎯 FIND ERROR POSITION: Found {$func} at position {$position}");
                    return $position;
                }
            }
        }

        // Fallback: look for any template expression braces and use the middle of the first long one
        if (preg_match_all('/{[^}]+}/', $content, $matches, PREG_OFFSET_CAPTURE)) {
            // Look for the longest expression (most likely to contain the error)
            $longestMatch = '';
            $longestPosition = 0;
            foreach ($matches[0] as $match) {
                if (strlen($match[0]) > strlen($longestMatch)) {
                    $longestMatch = $match[0];
                    $longestPosition = $match[1];
                }
            }

            if ($longestPosition > 0) {
                // Position at the middle of the expression for better context
                $position = $longestPosition + (strlen($longestMatch) / 2);
                error_log("🎯 FIND ERROR POSITION: Found longest template expression at position {$position}");
                return intval($position);
            }
        }

        error_log("🚨 FIND ERROR POSITION: Could not locate error position in content");
        return false;
    }

    /**
     * Universal Smart Context - PHP version matching JavaScript implementation
     */
    private function getUniversalSmartContext(string $content, int $errorPosition, int $contextLength = 150): array
    {
        error_log("🌟 UNIVERSAL SMART CONTEXT PHP: Processing context at position {$errorPosition}");

        if (empty($content) || $errorPosition < 0) {
            error_log("❌ Invalid parameters for universal smart context");
            return ['contextBefore' => '', 'contextAfter' => ''];
        }

        // Ensure we don't exceed content bounds
        $safePosition = min($errorPosition, strlen($content));

        // Calculate initial context boundaries
        $beforeStart = max(0, $safePosition - $contextLength);
        $afterEnd = min(strlen($content), $safePosition + $contextLength);

        // Extract raw context
        $contextBefore = substr($content, $beforeStart, $safePosition - $beforeStart);
        $contextAfter = substr($content, $safePosition, $afterEnd - $safePosition);

        // Smart boundary detection for contextBefore
        if ($beforeStart > 0) {
            // Look for sentence boundaries (period, exclamation, question mark followed by space/newline)
            if (preg_match_all('/[.!?]\s+/', $contextBefore, $matches, PREG_OFFSET_CAPTURE)) {
                $lastMatch = end($matches[0]);
                $lastBoundary = $lastMatch[1] + strlen($lastMatch[0]);

                if ($lastBoundary > 0 && $lastBoundary > strlen($contextBefore) * 0.3) {
                    // Found a good sentence boundary that's not too close to the start
                    $contextBefore = substr($contextBefore, $lastBoundary);
                    error_log("✂️ SMART CONTEXT PHP: Trimmed contextBefore at sentence boundary");
                }
            } else {
                // Look for paragraph breaks as secondary boundary
                $paragraphBreak = strrpos($contextBefore, "\n\n");
                if ($paragraphBreak !== false && $paragraphBreak > strlen($contextBefore) * 0.3) {
                    $contextBefore = substr($contextBefore, $paragraphBreak + 2);
                    error_log("✂️ SMART CONTEXT PHP: Trimmed contextBefore at paragraph boundary");
                } else {
                    // Look for single line breaks as tertiary boundary
                    $lineBreak = strrpos($contextBefore, "\n");
                    if ($lineBreak !== false && $lineBreak > strlen($contextBefore) * 0.5) {
                        $contextBefore = substr($contextBefore, $lineBreak + 1);
                        error_log("✂️ SMART CONTEXT PHP: Trimmed contextBefore at line boundary");
                    }
                }
            }
        }

        // Smart boundary detection for contextAfter
        if ($afterEnd < strlen($content)) {
            // Look for sentence boundaries
            if (preg_match('/[.!?]\s+/', $contextAfter, $matches, PREG_OFFSET_CAPTURE)) {
                $match = $matches[0];
                if ($match[1] < strlen($contextAfter) * 0.7) {
                    // Found a good sentence boundary that's not too close to the end
                    $contextAfter = substr($contextAfter, 0, $match[1] + strlen($match[0]) - 1);
                    error_log("✂️ SMART CONTEXT PHP: Trimmed contextAfter at sentence boundary");
                }
            } else {
                // Look for paragraph breaks as secondary boundary
                $paragraphBreak = strpos($contextAfter, "\n\n");
                if ($paragraphBreak !== false && $paragraphBreak < strlen($contextAfter) * 0.7) {
                    $contextAfter = substr($contextAfter, 0, $paragraphBreak);
                    error_log("✂️ SMART CONTEXT PHP: Trimmed contextAfter at paragraph boundary");
                } else {
                    // Look for single line breaks as tertiary boundary
                    $lineBreak = strpos($contextAfter, "\n");
                    if ($lineBreak !== false && $lineBreak < strlen($contextAfter) * 0.5) {
                        $contextAfter = substr($contextAfter, 0, $lineBreak);
                        error_log("✂️ SMART CONTEXT PHP: Trimmed contextAfter at line boundary");
                    }
                }
            }
        }

        // Clean up context - remove leading/trailing whitespace but preserve internal structure
        $contextBefore = trim($contextBefore);
        $contextAfter = trim($contextAfter);

        error_log("🎯 UNIVERSAL SMART CONTEXT PHP RESULT: beforeLength=" . strlen($contextBefore) . " afterLength=" . strlen($contextAfter));

        return [
            'contextBefore' => $contextBefore,
            'contextAfter' => $contextAfter
        ];
    }

}
