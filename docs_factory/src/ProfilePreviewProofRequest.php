<?php
declare(strict_types=1);

namespace HOAKit;

final class ProfilePreviewProofRequest
{
    public function render(string $proof, array $types, array $values): string
    {
        foreach ($types as $name => $type) {
            if (!is_string($name) || !preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/D', $name) ||
                !is_string($type) || $type === '') {
                throw new \InvalidArgumentException('Preview proof types require valid field identifiers and text types.');
            }
            if (!array_key_exists($name, $values)) {
                throw new \InvalidArgumentException("Missing preview proof value: $name.");
            }
        }
        foreach ($values as $name => $_value) {
            if (!is_string($name) || !array_key_exists($name, $types)) {
                throw new \InvalidArgumentException('Preview proof contains an unknown field.');
            }
        }
        return (new ProfilePreviewProofRenderer())->render($proof, $values, $types);
    }
}
