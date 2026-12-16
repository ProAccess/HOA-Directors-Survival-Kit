<?php
declare(strict_types=1);

namespace HOAKit;

use Symfony\Component\ExpressionLanguage\SyntaxError;

final class ProfileValidationEvaluator
{
    private const FUNCTIONS = [
        'requireFieldLength', 'requireFieldMin', 'requireFieldRange',
        'ifThen', 'valueExists', 'hasText', 'lengthOf', 'digitCount', 'textCharacterCount',
    ];

    /**
     * Checks are field identifiers mapped to complete errCheck strings. An empty
     * string means no check. Each field receives a status and a plain-text message.
     */
    public function evaluate(array $checks, array $values, array $types = []): array
    {
        ProfileExpressionSnapshot::validate($values, $types, 'Validation');
        $results = [];
        foreach ($checks as $name => $check) {
            if (!is_string($name) || !preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/D', $name)) {
                throw new \InvalidArgumentException('Validation checks must have valid field identifiers.');
            }
            if (!array_key_exists($name, $values)) {
                $results[$name] = ['status' => 'error', 'message' => "Missing validation value: $name."];
                continue;
            }
            if (!is_string($check)) {
                $results[$name] = ['status' => 'error', 'message' => 'The validation check must be text.'];
                continue;
            }
            if ($check === '') {
                $results[$name] = ['status' => 'valid', 'message' => ''];
                continue;
            }
            if (!preg_match('/^\{([\s\S]+)\}$/D', $check, $matches)) {
                $results[$name] = ['status' => 'error', 'message' => 'The validation check must be one complete expression in braces.'];
                continue;
            }
            $expression = $matches[1];
            try {
                $dependencies = PureExpressionValidator::dependencies($expression, self::FUNCTIONS, 'validation', true);
                foreach ($dependencies as $dependency) {
                    if (!array_key_exists($dependency, $values)) {
                        throw new \InvalidArgumentException("Unknown validation value: $dependency.");
                    }
                }
            } catch (\InvalidArgumentException | SyntaxError $error) {
                $results[$name] = ['status' => 'error', 'message' => $error->getMessage()];
                continue;
            }
            $handler = new TemplateExpressionHandler();
            $handler->setVariableTypes($types);
            $result = $handler->evaluate($expression, $values);
            if (!$result['success']) {
                $results[$name] = ['status' => 'error', 'message' => strip_tags($result['error'])];
            } elseif (!is_string($result['result'])) {
                $results[$name] = ['status' => 'error', 'message' => 'The validation expression must return text, not null or another value.'];
            } else {
                $message = $result['result'];
                $results[$name] = ['status' => $message === '' ? 'valid' : 'invalid', 'message' => $message];
            }
        }
        return $results;
    }
}
