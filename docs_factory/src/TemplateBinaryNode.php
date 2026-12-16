<?php

namespace HOAKit;

use Symfony\Component\ExpressionLanguage\Compiler;
use Symfony\Component\ExpressionLanguage\Node\BinaryNode;
use Symfony\Component\ExpressionLanguage\Node\Node;
use Symfony\Component\ExpressionLanguage\Node\ConstantNode;

final class TemplateBinaryNode extends BinaryNode
{
    public function __construct(string $operator, Node $left, Node $right)
    {
        parent::__construct($operator, $left, $right);
        $this->attributes['textAddition'] = $operator === '+' && (self::isText($left) || self::isText($right));
        $this->attributes['templateNumeric'] = !$this->attributes['textAddition'] &&
            ($operator !== '+' || ($left->attributes['templateNumeric'] ?? false) || ($right->attributes['templateNumeric'] ?? false));
    }

    private static function isText(Node $node): bool
    {
        return ($node instanceof ConstantNode && is_string($node->attributes['value'])) ||
            ($node instanceof self && $node->attributes['textAddition']);
    }

    public function evaluate(array $functions, array $values): mixed
    {
        return self::apply(
            $this->attributes['operator'],
            $this->nodes['left']->evaluate($functions, $values),
            $this->nodes['right']->evaluate($functions, $values),
            $this->attributes['textAddition'],
            $this->attributes['templateNumeric']
        );
    }

    public function compile(Compiler $compiler): void
    {
        $compiler->raw('\\HOAKit\\TemplateBinaryNode::apply(')
            ->repr($this->attributes['operator'])->raw(', ')
            ->compile($this->nodes['left'])->raw(', ')
            ->compile($this->nodes['right'])->raw(', ')
            ->repr($this->attributes['textAddition'])->raw(', ')
            ->repr($this->attributes['templateNumeric'])->raw(')');
    }

    public static function apply(string $operator, mixed $left, mixed $right, bool $textAddition = false, bool $numericAddition = false): mixed
    {
        // Decide addition from actual operand types, not function-name guesses.
        if ($operator === '+' && ($textAddition || (!$numericAddition && (
            (is_string($left) && $left !== '' && !is_numeric($left)) ||
            (is_string($right) && $right !== '' && !is_numeric($right)))))) {
            return self::text($left) . self::text($right);
        }
        $left = $left === '' || $left === null ? 0 : $left;
        $right = $right === '' || $right === null ? 0 : $right;
        if ((!is_numeric($left) && !is_bool($left)) || (!is_numeric($right) && !is_bool($right))) {
            throw new \TypeError('Arithmetic operands must be numbers.');
        }
        $result = match ($operator) {
            '+' => $left + $right,
            '-' => $left - $right,
            '*' => $left * $right,
            '/' => $left / $right,
            '%' => $left % $right,
        };
        if (is_float($result) && !is_finite($result)) {
            throw new \InvalidArgumentException('Arithmetic result must be finite.');
        }
        return $result;
    }

    private static function text(mixed $value): string
    {
        if ($value === null) return 'null';
        if (is_bool($value)) return $value ? 'true' : 'false';
        if (!is_scalar($value)) throw new \TypeError('Concatenation operands must be scalar values.');
        return (string)$value;
    }
}
