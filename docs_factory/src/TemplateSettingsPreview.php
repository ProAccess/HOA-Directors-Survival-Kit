<?php
declare(strict_types=1);

namespace HOAKit;

use Symfony\Component\ExpressionLanguage\Lexer;
use Symfony\Component\ExpressionLanguage\Token;

/** Pure definition validation and calculation shared by forms and generation. */
final class TemplateSettingsPreview
{
    private const FUNCTIONS = ['ifThen', 'hasText', 'min', 'max', 'round', 'ceil'];

    public function evaluate(array $definition, array $profile, array $draft): array
    {
        $this->validateDefinition($definition);
        $fields = [];
        $values = [];
        $origins = [];
        foreach ($definition['inputs'] ?? [] as $id => $input) {
            $this->identifier($id);
            $values[$id] = $this->value(array_key_exists($id, $profile) ? $profile[$id] : $input['default_value'], $input, $id);
            $origins[$id] = array_key_exists($id, $profile) ? 'Profile' : 'Default';
        }
        foreach ($definition['fields'] ?? [] as $field) {
            $this->addField($fields, $field);
        }
        foreach ($definition['tables'] ?? [] as $table) {
            foreach ($table['rows'] as $row) {
                $this->identifier($row['id']);
                foreach ($table['columns'] as $column) {
                    $field = $column;
                    $field['id'] = $row['id'] . '_' . $column['id'];
                    if (isset($column['expression'])) {
                        $field['expression'] = str_replace('ROW_', $row['id'] . '_', $column['expression']);
                    } elseif (isset($column['row_expression'])) {
                        $field['expression'] = $row[$column['row_expression']];
                    } else {
                        $field['default_value'] = $row[$column['id']];
                    }
                    $this->addField($fields, $field);
                }
            }
        }
        foreach ($fields as $id => &$field) {
            if (isset($field['sum'])) {
                $matches = array_values(array_filter($definition['tables'] ?? [],
                    static fn(array $table): bool => $table['id'] === $field['sum']['table']));
                if (count($matches) !== 1) throw new \InvalidArgumentException("Invalid aggregate table for $id.");
                $field['expression'] = implode(' + ', array_map(
                    static fn(array $row): string => $row['id'] . '_' . $field['sum']['column'],
                    $matches[0]['rows']
                ));
            }
            if (array_key_exists($id, $values)) throw new \InvalidArgumentException("Input/field collision: $id.");
        }
        unset($field);
        foreach ($draft as $id => $value) {
            if (!isset($fields[$id]) || isset($fields[$id]['expression'])) {
                throw new \InvalidArgumentException("Unknown or calculated draft field: $id.");
            }
        }
        $pending = $fields;
        $handler = new TemplateExpressionHandler();
        while ($pending) {
            $progress = false;
            foreach ($pending as $id => $field) {
                if (!isset($field['expression'])) {
                    $values[$id] = $this->value(array_key_exists($id, $draft) ? $draft[$id] : $field['default_value'], $field, $id);
                    $origins[$id] = array_key_exists($id, $draft) ? 'Draft' : 'Default';
                } else {
                    $dependencies = $this->dependencies($field['expression']);
                    foreach ($dependencies as $dependency) {
                        if (!array_key_exists($dependency, $values) && !isset($fields[$dependency])) {
                            throw new \InvalidArgumentException("$id references unknown field $dependency.");
                        }
                    }
                    if (array_diff($dependencies, array_keys($values))) continue;
                    $result = $handler->evaluate($field['expression'], $values);
                    if (!$result['success']) {
                        throw new \InvalidArgumentException("$id: " . strip_tags($result['error']));
                    }
                    $values[$id] = $this->value($result['result'], $field, $id);
                    $origins[$id] = 'Calculated';
                }
                unset($pending[$id]);
                $progress = true;
            }
            if (!$progress) throw new \InvalidArgumentException('Circular calculation dependencies: ' . implode(', ', array_keys($pending)));
        }
        foreach ($definition['percentage_pairs'] ?? [] as [$first, $second]) {
            if (abs($values[$first] + $values[$second] - 100) > 0.00000001) {
                throw new \InvalidArgumentException($fields[$first]['label'] . ' and ' . $fields[$second]['label'] . ' must total 100%.');
            }
        }
        $checkDefinitions = $definition['checks'] ?? [];
        foreach ($definition['tables'] ?? [] as $table) {
            foreach ($table['rows'] as $row) {
                foreach ($table['checks'] ?? [] as $check) {
                    $checkDefinitions[] = [
                        'expression' => str_replace('ROW_', $row['id'] . '_', $check['expression']),
                        'message' => $row['label'] . ': ' . $check['message']
                    ];
                }
            }
        }
        $checks = [];
        foreach ($checkDefinitions as $check) {
            foreach ($this->dependencies($check['expression']) as $dependency) {
                if (!array_key_exists($dependency, $values)) throw new \InvalidArgumentException("Unknown check reference: $dependency.");
            }
            $result = $handler->evaluate($check['expression'], $values);
            if (!$result['success'] || $result['result'] !== true) {
                throw new \InvalidArgumentException($check['message']);
            }
            $checks[] = $check['message'];
        }
        return ['definition' => $definition, 'values' => $values, 'origins' => $origins, 'checks' => $checks];
    }

    public function validateDefinition(array $definition): void
    {
        if (($definition['version'] ?? null) !== 1) {
            throw new \InvalidArgumentException('Unsupported settings definition version.');
        }
        foreach (['id', 'title', 'description'] as $key) {
            if (!isset($definition[$key]) || !is_string($definition[$key])) {
                throw new \InvalidArgumentException("Definition requires text: $key.");
            }
        }
        $this->identifier($definition['id']);
        foreach (['inputs', 'fields', 'tables', 'checks'] as $key) {
            if (!isset($definition[$key]) || !is_array($definition[$key]) || count($definition[$key]) > 100) {
                throw new \InvalidArgumentException("Invalid or oversized definition section: $key.");
            }
        }
        foreach ($definition['inputs'] as $id => $input) {
            $this->identifier($id);
            if (!is_array($input)) {
                throw new \InvalidArgumentException("Input requires a default: $id.");
            }
            $this->validateFieldProperties($input, $id);
            if (!array_key_exists('default_value', $input)) {
                throw new \InvalidArgumentException("Input requires a default: $id.");
            }
            $this->value($input['default_value'], $input, $id);
        }
        foreach ($definition['tables'] as $table) {
            $this->identifier($table['id']);
            if (!is_string($table['label'] ?? null) || !is_array($table['rows'] ?? null) ||
                !is_array($table['columns'] ?? null) || count($table['rows']) > 100 || count($table['columns']) > 20) {
                throw new \InvalidArgumentException('Invalid or oversized table definition.');
            }
            foreach ($table['columns'] as $column) {
                $this->validateFieldProperties($column, $column['id']);
            }
            foreach ($table['rows'] as $row) {
                $this->identifier($row['id']);
                if (!is_string($row['label'] ?? null)) throw new \InvalidArgumentException('Table row requires a label.');
                foreach ($table['columns'] as $column) {
                    if (isset($column['row_expression'])) {
                        if (!is_string($row[$column['row_expression']] ?? null)) {
                            throw new \InvalidArgumentException('Table row requires its calculation expression.');
                        }
                    } elseif (!isset($column['expression']) && !array_key_exists($column['id'], $row)) {
                        throw new \InvalidArgumentException('Table row requires a default for ' . $column['id']);
                    }
                }
            }
        }
        $validatedFields = [];
        foreach ($definition['fields'] as $field) $this->addField($validatedFields, $field);
        $paired = [];
        $pairs = $definition['percentage_pairs'] ?? [];
        if (!is_array($pairs) || !array_is_list($pairs) || count($pairs) > 50) {
            throw new \InvalidArgumentException('Invalid percentage pairs.');
        }
        foreach ($pairs as $pair) {
            if (!is_array($pair) || !array_is_list($pair) || count($pair) !== 2) {
                throw new \InvalidArgumentException('A percentage pair requires two editable numeric fields.');
            }
            foreach ($pair as $id) {
                $field = is_string($id) ? ($validatedFields[$id] ?? []) : [];
                if (($field['type'] ?? null) !== 'number' || !isset($field['default_value']) ||
                    isset($field['expression']) || isset($field['sum']) || isset($paired[$id]) ||
                    !isset($field['min'], $field['max']) || $field['min'] != 0 || $field['max'] != 100) {
                    throw new \InvalidArgumentException('Invalid or repeated percentage pair field.');
                }
                $paired[$id] = true;
            }
        }
        if (isset($definition['legacy'])) {
            $legacy = $definition['legacy'];
            if (!is_array($legacy) || !is_string($legacy['enabled_path'] ?? null) ||
                !is_array($legacy['fields'] ?? null) || !is_array($legacy['fallback_groups'] ?? null)) {
                throw new \InvalidArgumentException('Invalid legacy settings mapping.');
            }
            foreach ($legacy['fields'] as $id => $path) {
                if (!isset($validatedFields[$id]['default_value']) || !is_string($path)) {
                    throw new \InvalidArgumentException('Legacy mapping requires an editable field and a text path.');
                }
            }
            foreach ($legacy['fallback_groups'] as $group) {
                if (!is_array($group) || !$group) throw new \InvalidArgumentException('Invalid legacy fallback group.');
                foreach ($group as $id) {
                    if (!is_string($id) || !isset($legacy['fields'][$id])) {
                        throw new \InvalidArgumentException('Unknown legacy fallback field.');
                    }
                }
            }
        }
        $this->validateSections($definition);
    }

    private function validateSections(array $definition): void
    {
        if (!array_key_exists('sections', $definition)) return;
        if (!is_array($definition['sections']) || !array_is_list($definition['sections']) ||
            !$definition['sections'] || count($definition['sections']) > 100) {
            throw new \InvalidArgumentException('Invalid or oversized layout sections.');
        }
        $fieldIds = array_column($definition['fields'], 'id');
        $tableIds = array_column($definition['tables'], 'id');
        $sections = [];
        $seenFields = [];
        $seenTables = [];
        foreach ($definition['sections'] as $section) {
            if (!is_array($section) || !is_string($section['id'] ?? null) ||
                !is_string($section['label'] ?? null) || trim($section['label']) === '' ||
                (isset($section['description']) && !is_string($section['description']))) {
                throw new \InvalidArgumentException('Layout section requires an identifier, label, and text description.');
            }
            $id = $section['id'];
            $this->identifier($id);
            if (isset($sections[$id])) throw new \InvalidArgumentException("Duplicate layout section: $id.");
            $sections[$id] = true;
            if (array_key_exists('fields', $section) === array_key_exists('table', $section)) {
                throw new \InvalidArgumentException("Layout section $id requires either fields or a table.");
            }
            if (array_key_exists('table', $section)) {
                $table = $section['table'];
                if (!is_string($table) || !in_array($table, $tableIds, true)) {
                    throw new \InvalidArgumentException("Unknown layout table in $id.");
                }
                if (isset($seenTables[$table])) throw new \InvalidArgumentException("Duplicate layout table: $table.");
                $seenTables[$table] = true;
                continue;
            }
            if (!is_array($section['fields']) || !array_is_list($section['fields']) ||
                !$section['fields'] || count($section['fields']) > 100) {
                throw new \InvalidArgumentException("Layout section $id requires a list of fields.");
            }
            foreach ($section['fields'] as $field) {
                if (!is_string($field) || !in_array($field, $fieldIds, true)) {
                    throw new \InvalidArgumentException("Unknown layout field in $id.");
                }
                if (isset($seenFields[$field])) throw new \InvalidArgumentException("Duplicate layout field: $field.");
                $seenFields[$field] = true;
            }
        }
        if (array_diff($fieldIds, array_keys($seenFields)) || array_diff($tableIds, array_keys($seenTables))) {
            throw new \InvalidArgumentException('Layout must include every field and table exactly once.');
        }
    }

    private function addField(array &$fields, array $field): void
    {
        $id = $field['id'];
        $this->identifier($id);
        if (isset($fields[$id])) throw new \InvalidArgumentException("Duplicate field: $id.");
        if (!in_array($field['type'] ?? null, ['number', 'boolean', 'text'], true)) {
            throw new \InvalidArgumentException("Unsupported field type: $id.");
        }
        if (!is_string($field['label'] ?? null) ||
            (!isset($field['expression']) && !isset($field['sum']) && !array_key_exists('default_value', $field))) {
            throw new \InvalidArgumentException("Field requires a label and a default or calculation: $id.");
        }
        $this->validateFieldProperties($field, $id);
        if (count($fields) >= 500) throw new \InvalidArgumentException('Too many settings fields.');
        $fields[$id] = $field;
    }

    private function validateFieldProperties(array $field, string $id): void
    {
        if (array_key_exists('default', $field) || array_key_exists('help', $field)) {
            throw new \InvalidArgumentException("$id uses obsolete default/help properties; use default_value and hlpMsg.");
        }
        if (array_key_exists('errCheck', $field)) {
            throw new \InvalidArgumentException("$id errCheck validation is not yet supported in template settings; use checks.");
        }
        if (array_key_exists('hlpMsg', $field)) {
            if (!is_string($field['hlpMsg'])) throw new \InvalidArgumentException("$id help must be text.");
            if (preg_match('/\{[^{}]*\}/', $field['hlpMsg'])) {
                throw new \InvalidArgumentException("$id help expressions are not yet supported in template settings.");
            }
        }
    }

    private function identifier(string $id): void
    {
        if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/D', $id) ||
            in_array($id, ['__proto__', 'constructor', 'prototype'], true)) {
            throw new \InvalidArgumentException("Invalid field identifier: $id.");
        }
    }

    private function value(mixed $value, array $field, string $id): mixed
    {
        if (!in_array($field['type'] ?? null, ['number', 'boolean', 'text'], true)) {
            throw new \InvalidArgumentException("Unsupported field type: $id.");
        }
        if (($field['type'] ?? '') === 'number') {
            if ($value === '' || !is_numeric($value) || !is_finite((float)$value)) {
                throw new \InvalidArgumentException("$id requires a finite number.");
            }
            $value = (float)$value;
            if ((isset($field['min']) && $value < $field['min']) || (isset($field['max']) && $value > $field['max'])) {
                throw new \InvalidArgumentException("$id is outside its permitted range.");
            }
        } elseif (($field['type'] ?? '') === 'boolean') {
            if (!is_bool($value)) throw new \InvalidArgumentException("$id requires true or false.");
        } elseif (!is_string($value)) {
            throw new \InvalidArgumentException("$id requires text.");
        }
        return $value;
    }

    private function dependencies(string $expression): array
    {
        if (strlen($expression) > 4000) throw new \InvalidArgumentException('Calculation is too long.');
        $stream = (new Lexer())->tokenize($expression);
        $dependencies = [];
        while (!$stream->isEOF()) {
            $token = $stream->current;
            $stream->next();
            if ($token->type === Token::NAME_TYPE) {
                if ($stream->current->value === '(') {
                    if (!in_array($token->value, self::FUNCTIONS, true)) {
                        throw new \InvalidArgumentException("Function not permitted in settings: {$token->value}.");
                    }
                } elseif (!in_array($token->value, ['true', 'false', 'null'], true)) {
                    $dependencies[] = $token->value;
                }
            } elseif ($token->type === Token::PUNCTUATION_TYPE && !in_array($token->value, ['(', ')', ','], true)) {
                throw new \InvalidArgumentException('Object and collection access is not permitted in settings.');
            } elseif ($token->type === Token::OPERATOR_TYPE &&
                !in_array($token->value, ['+', '-', '*', '/', '%', '==', '!=', '>', '<', '>=', '<=', 'and', 'or', 'not'], true)) {
                throw new \InvalidArgumentException('Operator not permitted in settings: ' . $token->value);
            }
        }
        return array_unique($dependencies);
    }
}
