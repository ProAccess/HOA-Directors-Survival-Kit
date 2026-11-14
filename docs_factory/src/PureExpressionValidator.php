<?php
declare(strict_types=1);

namespace HOAKit;

use Symfony\Component\ExpressionLanguage\Lexer;
use Symfony\Component\ExpressionLanguage\Token;

final class PureExpressionValidator
{
    public static function dependencies(
        string $expression,
        array $functions,
        string $context,
        bool $allowSymbolicLogicalOperators = false
    ): array
    {
        if (strlen($expression) > 4000) throw new \InvalidArgumentException('Calculation is too long.');
        $stream = (new Lexer())->tokenize($expression);
        $dependencies = [];
        while (!$stream->isEOF()) {
            $token = $stream->current;
            $stream->next();
            if ($token->type === Token::NAME_TYPE) {
                if ($stream->current->value === '(') {
                    if (!in_array($token->value, $functions, true)) {
                        throw new \InvalidArgumentException("Function not permitted in $context: {$token->value}.");
                    }
                } elseif (!in_array($token->value, ['true', 'false', 'null'], true)) {
                    $dependencies[] = $token->value;
                }
            } elseif ($token->type === Token::PUNCTUATION_TYPE && !in_array($token->value, ['(', ')', ','], true)) {
                throw new \InvalidArgumentException("Object and collection access is not permitted in $context.");
            } elseif ($token->type === Token::OPERATOR_TYPE &&
                !in_array($token->value, ['+', '-', '*', '/', '%', '==', '!=', '>', '<', '>=', '<=', 'and', 'or', 'not'], true) &&
                !($allowSymbolicLogicalOperators && in_array($token->value, ['&&', '||'], true))) {
                throw new \InvalidArgumentException("Operator not permitted in $context: " . $token->value);
            }
        }
        return array_values(array_unique($dependencies));
    }
}
