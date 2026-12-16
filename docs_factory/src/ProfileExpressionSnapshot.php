<?php
declare(strict_types=1);

namespace HOAKit;

final class ProfileExpressionSnapshot
{
    public static function validate(array $values, array $types, string $context): void
    {
        foreach ($values as $name => $value) {
            $checkboxMap = is_array($value) && in_array($types[$name] ?? null, ['checkbox', 'checkbox_h'], true)
                && count($value) <= 200;
            if ($checkboxMap) {
                foreach ($value as $option => $selected) {
                    if ((!is_string($option) && !is_int($option)) || !is_bool($selected)) {
                        $checkboxMap = false;
                        break;
                    }
                }
            }
            if (!is_string($name) || !preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/D', $name) ||
                (!is_scalar($value) && $value !== null && !$checkboxMap) || (is_float($value) && !is_finite($value))) {
                throw new \InvalidArgumentException("$context values must have valid identifiers and scalar values or declared boolean checkbox maps.");
            }
        }
    }
}
