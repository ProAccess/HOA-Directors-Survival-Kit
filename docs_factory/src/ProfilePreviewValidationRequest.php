<?php
declare(strict_types=1);

namespace HOAKit;

final class ProfilePreviewValidationRequest
{
    public function evaluate(array $fields, array $values): array
    {
        foreach ($fields as $field) {
            if (!is_array($field) || !array_key_exists('type', $field) ||
                array_diff(array_keys($field), ['type', 'errCheck'])) {
                throw new \InvalidArgumentException('Preview validation fields require a type and optional check.');
            }
        }

        return (new ProfileValidationRequest())->evaluate(['preview' => $fields], $values);
    }
}
