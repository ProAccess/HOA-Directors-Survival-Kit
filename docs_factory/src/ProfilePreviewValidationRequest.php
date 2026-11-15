<?php
declare(strict_types=1);

namespace HOAKit;

final class ProfilePreviewValidationRequest
{
    public function evaluate(array $fields, array $values): array
    {
        foreach ($fields as $name => $field) {
            if (!is_array($field) || !array_key_exists('type', $field) ||
                !is_string($name) || !preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/D', $name) ||
                !is_string($field['type']) ||
                array_diff(array_keys($field), ['type', 'errCheck'])) {
                throw new \InvalidArgumentException('Preview validation fields require a valid identifier, text type and optional check.');
            }
        }

        try {
            return (new ProfileValidationRequest())->evaluate(['preview' => $fields], $values);
        } catch (\UnexpectedValueException $error) {
            throw new \InvalidArgumentException($error->getMessage(), 0, $error);
        }
    }
}
