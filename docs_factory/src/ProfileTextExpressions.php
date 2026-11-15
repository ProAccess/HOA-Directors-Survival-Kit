<?php
declare(strict_types=1);

namespace HOAKit;

final class ProfileTextExpressions
{
    public static function extract(array $messages, string $context): array
    {
        $expressions = [];
        $parts = [];
        foreach ($messages as $id => $text) {
            if (!is_string($id) || !is_string($text)) {
                throw new \InvalidArgumentException(ucfirst($context) . ' messages must be keyed text.');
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
                        throw new \InvalidArgumentException("$id $context contains a nested opening brace.");
                    }
                }
                if ($end === strlen($text)) throw new \InvalidArgumentException("$id $context contains an incomplete expression.");
                $parts[$id][] = ['expression' => count($expressions)];
                $expressions[] = substr($text, $start + 1, $end - $start - 1);
                $offset = $end + 1;
            }
            $parts[$id][] = substr($text, $offset);
        }
        return [$parts, $expressions];
    }
}
