<?php
declare(strict_types=1);

namespace HOAKit;

use Symfony\Component\ExpressionLanguage\Lexer;
use Symfony\Component\ExpressionLanguage\Token;

final class ProfilePreviewProofEvaluator
{
    private const FUNCTIONS = [
        'ifThen', 'hasText', 'lengthOf', 'valueExists', 'objJoined', 'min', 'max', 'round', 'ceil',
        'conditionalPlural',
    ];

    public function evaluate(array $expressions, array $values, array $types = []): array
    {
        return (new ProfilePureExpressionEvaluator())->evaluate(
            $expressions, $values, $types, self::FUNCTIONS, 'proof', self::validatePluralReferences(...)
        );
    }

    private static function validatePluralReferences(string $expression, array $values): void
    {
        $stream = (new Lexer())->tokenize($expression);
        while (!$stream->isEOF()) {
            $token = $stream->current;
            $stream->next();
            if ($token->type !== Token::NAME_TYPE || $token->value !== 'conditionalPlural' ||
                $stream->current->value !== '(') continue;

            $stream->next();
            $field = $stream->current;
            if ($field->type !== Token::STRING_TYPE) {
                throw new \InvalidArgumentException('Proof conditionalPlural requires a literal field name.');
            }
            $stream->next();
            if ($stream->current->value !== ',') {
                throw new \InvalidArgumentException('Proof conditionalPlural requires a literal field name.');
            }
            if (!array_key_exists($field->value, $values)) {
                throw new \InvalidArgumentException("Unknown proof value: {$field->value}.");
            }
            if (!is_scalar($values[$field->value]) && $values[$field->value] !== null) {
                throw new \InvalidArgumentException('Proof conditionalPlural requires a scalar field value.');
            }
        }
    }
}
