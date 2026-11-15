<?php
declare(strict_types=1);

namespace HOAKit;

use InvalidArgumentException;
use stdClass;

final class ProfileDefinitionDraft
{
    public function validate(string $originalJson, mixed $draft, string $revision): array
    {
        if (!hash_equals(hash('sha256', $originalJson), $revision)) {
            throw new InvalidArgumentException('The profile definition changed. Reopen the profile inspector.');
        }
        $original = json_decode($originalJson, false, 64, JSON_THROW_ON_ERROR);
        if (!$original instanceof stdClass || !$draft instanceof stdClass) {
            throw new InvalidArgumentException('The profile definition and draft must be JSON objects.');
        }
        $changes = [];
        foreach (array_unique([...array_keys(get_object_vars($original)), ...array_keys(get_object_vars($draft))]) as $section) {
            if (!property_exists($original, $section) || !property_exists($draft, $section)) {
                throw new InvalidArgumentException("Profile section cannot be added or removed: $section.");
            }
            $before = $original->$section;
            $after = $draft->$section;
            if (!$before instanceof stdClass || !$after instanceof stdClass) {
                if (!$this->equal($before, $after)) throw new InvalidArgumentException("Profile section cannot be edited: $section.");
                continue;
            }
            foreach (array_unique([...array_keys(get_object_vars($before)), ...array_keys(get_object_vars($after))]) as $field) {
                if (!property_exists($before, $field) || !property_exists($after, $field)) {
                    throw new InvalidArgumentException("Profile field or property cannot be added or removed: $section.$field.");
                }
                $old = $before->$field;
                $new = $after->$field;
                if (!$old instanceof stdClass || !$new instanceof stdClass || !isset($old->type) || !is_string($old->type)) {
                    if (!$this->equal($old, $new)) throw new InvalidArgumentException("Profile property cannot be edited: $section.$field.");
                    continue;
                }
                foreach (array_unique([...array_keys(get_object_vars($old)), ...array_keys(get_object_vars($new))]) as $key) {
                    $had = property_exists($old, $key);
                    $has = property_exists($new, $key);
                    if ($had && $has && $this->equal($old->$key, $new->$key)) continue;
                    $text = in_array($key, ['label', 'placeholder', 'hlpMsg'], true)
                        && (!$had || is_string($old->$key)) && $has && is_string($new->$key);
                    $default = $key === 'default_value' && $had && $has && (
                        (is_string($old->$key) && is_string($new->$key)) ||
                        (is_bool($old->$key) && is_bool($new->$key)) ||
                        ($this->number($old->$key) && $this->number($new->$key))
                    );
                    if (!$text && !$default) {
                        throw new InvalidArgumentException("Profile property cannot be edited: $section.$field.$key.");
                    }
                    $changes[] = ['section' => $section, 'field' => $field, 'property' => $key,
                        'beforePresent' => $had, 'before' => $had ? $old->$key : null, 'after' => $new->$key];
                }
            }
        }
        $names = [];
        foreach ($original as $section) {
            if (!$section instanceof stdClass) continue;
            foreach ($section as $name => $field) {
                if ($field instanceof stdClass && isset($field->type) && is_string($field->type)) {
                    $names[] = $name;
                }
            }
        }
        $help = [];
        foreach ($changes as $change) {
            if ($change['property'] === 'hlpMsg') {
                $help[$change['section'] . '.' . $change['field']] = $change['after'];
            }
        }
        (new FormHelpExpressionEvaluator())->validateMessages($help, $names);
        return ['changes' => $changes];
    }

    private function number(mixed $value): bool
    {
        return (is_int($value) || is_float($value)) && is_finite((float)$value);
    }

    private function equal(mixed $left, mixed $right): bool
    {
        if ($left instanceof stdClass && $right instanceof stdClass) {
            $a = get_object_vars($left);
            $b = get_object_vars($right);
            if (count($a) !== count($b)) return false;
            foreach ($a as $key => $value) {
                if (!array_key_exists($key, $b) || !$this->equal($value, $b[$key])) return false;
            }
            return true;
        }
        if (is_array($left) && is_array($right)) {
            if (count($left) !== count($right)) return false;
            foreach ($left as $index => $value) {
                if (!array_key_exists($index, $right) || !$this->equal($value, $right[$index])) return false;
            }
            return true;
        }
        if ($this->number($left) && $this->number($right)) return $left == $right;
        return $left === $right;
    }
}
