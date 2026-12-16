<?php
declare(strict_types=1);

namespace HOAKit;

final class ProfileValidationRequest
{
    public function evaluate(array $definitions, array $values): array
    {
        $checks = [];
        $types = [];
        foreach ($definitions as $section) {
            if (!is_array($section)) continue;
            foreach ($section as $name => $field) {
                if (!is_array($field) || !isset($field['type'])) continue;
                if (!is_string($name) || !preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/D', $name) ||
                    !is_string($field['type']) || array_key_exists($name, $types)) {
                    throw new \UnexpectedValueException('Profile definition contains an invalid or duplicate field.');
                }
                $types[$name] = $field['type'];
                $checks[$name] = array_key_exists('errCheck', $field) ? $field['errCheck'] : '';
            }
        }
        if ($types === []) {
            throw new \UnexpectedValueException('Profile definition contains no fields.');
        }
        foreach ($values as $name => $_value) {
            if (!is_string($name) || !array_key_exists($name, $types)) {
                throw new \InvalidArgumentException('Profile validation contains an unknown field.');
            }
        }
        return (new ProfileValidationEvaluator())->evaluate($checks, $values, $types);
    }
}
