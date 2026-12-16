<?php
declare(strict_types=1);

namespace HOAKit;

final class ProfilePreviewProofRenderer
{
    public function render(string $text, array $values, array $types = []): string
    {
        [$parts, $expressions] = ProfileTextExpressions::extract(['section' => $text], 'proof');
        $results = (new ProfilePreviewProofEvaluator())->evaluate($expressions, $values, $types);
        $html = '';
        foreach ($parts['section'] as $part) {
            if (is_string($part)) {
                $html .= self::renderLiteral($part);
                continue;
            }
            $result = $results[$part['expression']];
            if (!$result['success']) {
                throw new \InvalidArgumentException('Section proof: ' . strip_tags($result['error']));
            }
            $value = $result['result'];
            $html .= self::escape(is_bool($value) ? ($value ? 'true' : 'false') : (string)$value);
        }
        return $html;
    }

    private static function renderLiteral(string $text): string
    {
        $parts = preg_split('~(<em>|</em>|<br>|<br\s*/>)~i', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
        $html = '';
        foreach ($parts as $part) {
            if (preg_match('~^</?em>$~iD', $part)) {
                $html .= strtolower($part);
            } elseif (preg_match('~^<br\s*/?>$~iD', $part)) {
                $html .= '<br>';
            } else {
                $html .= self::escape($part);
            }
        }
        return $html;
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
