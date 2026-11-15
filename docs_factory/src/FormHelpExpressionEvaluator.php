<?php
declare(strict_types=1);

namespace HOAKit;

use Symfony\Component\ExpressionLanguage\SyntaxError;
use Symfony\Component\ExpressionLanguage\ExpressionLanguage;

final class FormHelpExpressionEvaluator
{
    private const FUNCTIONS = ['ifThen', 'hasText', 'lengthOf', 'valueExists', 'objJoined', 'min', 'max', 'round', 'ceil'];

    /** Interpolate help messages against one snapshot, with field-specific errors. */
    public function render(array $messages, array $values, array $types = []): array
    {
        [$parts, $expressions] = $this->extract($messages);
        $results = [];
        foreach (array_chunk($expressions, 200) as $batch) {
            array_push($results, ...$this->evaluate($batch, $values, $types));
        }
        $rendered = [];
        foreach ($parts as $id => $items) {
            $rendered[$id] = '';
            foreach ($items as $item) {
                if (is_string($item)) {
                    $rendered[$id] .= $item;
                    continue;
                }
                $result = $results[$item['expression']];
                if (!$result['success']) {
                    throw new \InvalidArgumentException("$id help: " . strip_tags($result['error']));
                }
                $value = $result['result'];
                $rendered[$id] .= is_bool($value) ? ($value ? 'true' : 'false') : (string)$value;
            }
        }
        return $rendered;
    }

    /**
     * Check syntax, allowed functions and references without executing expressions.
     * Runtime behavior still depends on profile values and must be tested separately.
     */
    public function validateMessages(array $messages, array $names): void
    {
        $language = new ExpressionLanguage();
        foreach (self::FUNCTIONS as $function) {
            $language->register($function, static fn(...$args) => '', static fn(...$args) => null);
        }
        foreach ($messages as $id => $text) {
            [, $expressions] = $this->extract([$id => $text]);
            foreach ($expressions as $expression) {
                try {
                    $dependencies = PureExpressionValidator::dependencies($expression, self::FUNCTIONS, 'help');
                    foreach ($dependencies as $name) {
                        if (!in_array($name, $names, true)) {
                            throw new \InvalidArgumentException("Unknown help value: $name.");
                        }
                    }
                    $language->lint($expression, $names);
                } catch (\InvalidArgumentException | SyntaxError $error) {
                    throw new \InvalidArgumentException("$id help: " . $error->getMessage(), 0, $error);
                }
            }
        }
    }

    private function extract(array $messages): array
    {
        $expressions = [];
        $parts = [];
        foreach ($messages as $id => $text) {
            if (!is_string($id) || !is_string($text)) {
                throw new \InvalidArgumentException('Help messages must be keyed text.');
            }
            $parts[$id] = [];
            $offset = 0;
            while (($start = strpos($text, '{', $offset)) !== false) {
                $parts[$id][] = substr($text, $offset, $start - $offset);
                $quote = null;
                $escaped = false;
                $end = $start + 1;
                for (; $end < strlen($text); $end++) {
                    $char = $text[$end];
                    if ($quote !== null) {
                        if ($escaped) $escaped = false;
                        elseif ($char === '\\') $escaped = true;
                        elseif ($char === $quote) $quote = null;
                    } elseif ($char === '"' || $char === "'") {
                        $quote = $char;
                    } elseif ($char === '}') {
                        break;
                    } elseif ($char === '{') {
                        throw new \InvalidArgumentException("$id help contains a nested opening brace.");
                    }
                }
                if ($end === strlen($text)) throw new \InvalidArgumentException("$id help contains an incomplete expression.");
                $parts[$id][] = ['expression' => count($expressions)];
                $expressions[] = substr($text, $start + 1, $end - $start - 1);
                $offset = $end + 1;
            }
            $parts[$id][] = substr($text, $offset);
        }
        return [$parts, $expressions];
    }

    /**
     * Evaluate already-extracted expressions independently against one explicit value snapshot.
     * Returns the handler's result objects in input order; no runtime variables are shared.
     */
    public function evaluate(array $expressions, array $values, array $types = []): array
    {
        if (!array_is_list($expressions) || count($expressions) > 200) {
            throw new \InvalidArgumentException('Help expressions must be a list of at most 200 items.');
        }
        ProfileExpressionSnapshot::validate($values, $types, 'Help');

        $results = [];
        foreach ($expressions as $expression) {
            if (!is_string($expression)) throw new \InvalidArgumentException('Each help expression must be text.');
            try {
                $dependencies = PureExpressionValidator::dependencies($expression, self::FUNCTIONS, 'help');
                foreach ($dependencies as $name) {
                    if (!array_key_exists($name, $values)) {
                        throw new \InvalidArgumentException("Unknown help value: $name.");
                    }
                }
            } catch (\InvalidArgumentException | SyntaxError $error) {
                $results[] = ['success' => false, 'result' => null, 'expression' => $expression, 'error' => $error->getMessage()];
                continue;
            }
            $handler = new TemplateExpressionHandler();
            $handler->setVariableTypes($types);
            $result = $handler->evaluate($expression, $values);
            if ($result['success'] && ((!is_scalar($result['result']) && $result['result'] !== null) ||
                (is_float($result['result']) && !is_finite($result['result'])))) {
                $result = ['success' => false, 'result' => null, 'expression' => $expression, 'error' => 'Help expressions must return a scalar value.'];
            }
            $results[] = $result;
        }
        return $results;
    }
}
