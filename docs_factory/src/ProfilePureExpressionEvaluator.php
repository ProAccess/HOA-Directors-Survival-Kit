<?php
declare(strict_types=1);

namespace HOAKit;

use Symfony\Component\ExpressionLanguage\SyntaxError;

final class ProfilePureExpressionEvaluator
{
    public function evaluate(
        array $expressions,
        array $values,
        array $types,
        array $functions,
        string $context,
        ?callable $validateExpression = null
    ): array {
        $label = ucfirst($context);
        if (!array_is_list($expressions) || count($expressions) > 200) {
            throw new \InvalidArgumentException("$label expressions must be a list of at most 200 items.");
        }
        ProfileExpressionSnapshot::validate($values, $types, $label);

        $results = [];
        foreach ($expressions as $expression) {
            if (!is_string($expression)) throw new \InvalidArgumentException("Each $context expression must be text.");
            try {
                $dependencies = PureExpressionValidator::dependencies($expression, $functions, $context);
                foreach ($dependencies as $name) {
                    if (!array_key_exists($name, $values)) {
                        throw new \InvalidArgumentException("Unknown $context value: $name.");
                    }
                }
                if ($validateExpression !== null) $validateExpression($expression, $values);
            } catch (\InvalidArgumentException | SyntaxError $error) {
                $results[] = ['success' => false, 'result' => null, 'expression' => $expression, 'error' => $error->getMessage()];
                continue;
            }
            $handler = new TemplateExpressionHandler();
            $handler->setVariableTypes($types);
            $result = $handler->evaluate($expression, $values);
            if ($result['success'] && ((!is_scalar($result['result']) && $result['result'] !== null) ||
                (is_float($result['result']) && !is_finite($result['result'])))) {
                $result = ['success' => false, 'result' => null, 'expression' => $expression,
                    'error' => "$label expressions must return a scalar value."];
            }
            $results[] = $result;
        }
        return $results;
    }
}
