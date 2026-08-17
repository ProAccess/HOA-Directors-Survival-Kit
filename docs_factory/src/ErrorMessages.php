<?php

namespace HOAKit;

/**
 * Centralized error message system using JSON configuration
 * Ensures consistency between PHP Symfony and JavaScript error handling
 */
class ErrorMessages
{
    private static $messages = null;
    private static $jsonPath = __DIR__ . '/template-error-messages.json';

    /**
     * Load messages from JSON file
     */
    private static function loadMessages(): array
    {
        if (self::$messages === null) {
            if (!file_exists(self::$jsonPath)) {
                throw new \Exception("Error messages file not found: " . self::$jsonPath);
            }

            $json = file_get_contents(self::$jsonPath);
            self::$messages = json_decode($json, true);

            if (json_last_error() !== JSON_ERROR_NONE) {
                throw new \Exception("Error parsing messages JSON: " . json_last_error_msg());
            }
        }

        return self::$messages;
    }

    /**
     * Get token-specific guidance messages
     */
    public static function getTokenGuidance(string $token, bool $withHtmlStyling = true): string
    {
        $messages = self::loadMessages();

        if (!isset($messages['tokens'][$token])) {
            return str_replace('{TOKEN}', $token, $messages['default_messages']['unknown_token']);
        }

        $tokenData = $messages['tokens'][$token];
        $message = $tokenData['message'];

        // Apply styling if available and requested
        if (isset($tokenData['styling']) && isset($tokenData['html_styling'])) {
            $replacements = $withHtmlStyling ? $tokenData['html_styling'] : $tokenData['styling'];

            foreach ($replacements as $placeholder => $replacement) {
                $message = str_replace('{' . $placeholder . '}', $replacement, $message);
            }
        }

        return $message;
    }

    /**
     * Get JavaScript-safe version of error messages
     */
    public static function getTokenGuidanceForJavaScript(string $token): string
    {
        return self::getTokenGuidance($token, false);
    }

    /**
     * Get function error message
     */
    public static function getFunctionError(string $functionName, array $availableFunctions = []): string
    {
        $messages = self::loadMessages();
        $template = $messages['functions']['unknown']['message'];

        $availableList = empty($availableFunctions) ? 'none available' : implode(', ', $availableFunctions);

        return str_replace([
            '{FUNCTION_NAME}',
            '{AVAILABLE_LIST}'
        ], [
            $functionName,
            $availableList
        ], $template);
    }

    /**
     * Get variable error message
     */
    public static function getVariableError(string $variableName, array $availableVariables = []): string
    {
        $messages = self::loadMessages();
        $template = $messages['variables']['undefined']['message'];

        $availableList = empty($availableVariables) ? 'none available' : implode(', ', $availableVariables);

        return str_replace([
            '{VARIABLE_NAME}',
            '{AVAILABLE_LIST}'
        ], [
            $variableName,
            $availableList
        ], $template);
    }

    /**
     * Get syntax error message
     */
    public static function getSyntaxError(string $type, array $replacements = []): string
    {
        $messages = self::loadMessages();

        if (!isset($messages['syntax'][$type])) {
            $type = 'generic_error';
        }

        $message = $messages['syntax'][$type]['message'];

        foreach ($replacements as $key => $value) {
            $message = str_replace('{' . $key . '}', $value, $message);
        }

        return $message;
    }

    /**
     * Export messages for JavaScript consumption
     */
    public static function getJavaScriptMessages(): string
    {
        $messages = self::loadMessages();

        // Prepare JavaScript-safe version (no HTML styling)
        $jsMessages = $messages;

        // Replace HTML styling with plain text for JavaScript
        foreach ($jsMessages['tokens'] as $token => &$tokenData) {
            if (isset($tokenData['styling'])) {
                $message = $tokenData['message'];
                foreach ($tokenData['styling'] as $placeholder => $replacement) {
                    $message = str_replace('{' . $placeholder . '}', $replacement, $message);
                }
                $tokenData['message'] = $message;
                unset($tokenData['html_styling'], $tokenData['styling']);
            }
        }

        return json_encode($jsMessages, JSON_PRETTY_PRINT);
    }

    /**
     * Get message category information
     */
    public static function getCategory(string $category): array
    {
        $messages = self::loadMessages();
        return $messages['categories'][$category] ?? [];
    }

    /**
     * Get all available message categories
     */
    public static function getCategories(): array
    {
        $messages = self::loadMessages();
        return $messages['categories'] ?? [];
    }

    /**
     * Get suggestions for common typos
     */
    public static function getSuggestions(string $input): array
    {
        $messages = self::loadMessages();
        $suggestions = [];

        if (isset($messages['suggestions']['common_typos'])) {
            foreach ($messages['suggestions']['common_typos'] as $correct => $typos) {
                if (in_array($input, $typos)) {
                    $suggestions[] = $correct;
                }
            }
        }

        if (isset($messages['suggestions']['field_suggestions'][$input])) {
            $suggestions = array_merge($suggestions, $messages['suggestions']['field_suggestions'][$input]);
        }

        return array_unique($suggestions);
    }
}
