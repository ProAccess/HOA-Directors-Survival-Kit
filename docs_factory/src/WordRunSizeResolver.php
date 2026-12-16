<?php

namespace HOAKit;

use DOMDocument;
use DOMElement;
use DOMXPath;
use RuntimeException;

/**
 * Resolves the non-complex-script font size of a Word text run in half-points.
 */
final class WordRunSizeResolver
{
    private const W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    private DOMXPath $styles;
    /** @var array<string, DOMElement> */
    private array $styleById = [];
    /** @var array<string, string> */
    private array $defaultStyleByType = [];

    public function __construct(DOMDocument $styles)
    {
        $this->styles = new DOMXPath($styles);
        $this->styles->registerNamespace('w', self::W);
        foreach ($this->styles->query('/w:styles/w:style') as $style) {
            if (!$style instanceof DOMElement) {
                continue;
            }
            $id = $style->getAttributeNS(self::W, 'styleId');
            if ($id === '' || isset($this->styleById[$id])) {
                throw new RuntimeException('Word styles contain a missing or duplicate style ID.');
            }
            $this->styleById[$id] = $style;
            $type = $style->getAttributeNS(self::W, 'type');
            $default = $style->getAttributeNS(self::W, 'default');
            if ($default === '1' || $default === 'true' || $default === 'on') {
                if (isset($this->defaultStyleByType[$type])) {
                    throw new RuntimeException("Word styles contain multiple default $type styles.");
                }
                $this->defaultStyleByType[$type] = $id;
            }
        }
    }

    public function resolve(DOMElement $run): int
    {
        if ($run->namespaceURI !== self::W || $run->localName !== 'r') {
            throw new RuntimeException('Expected a Word text run.');
        }
        $doc = $run->ownerDocument;
        if (!$doc) {
            throw new RuntimeException('Word run has no document.');
        }
        $xp = new DOMXPath($doc);
        $xp->registerNamespace('w', self::W);

        $directSize = $this->size($xp, 'w:rPr/w:sz', $run);
        if ($directSize !== null) {
            return $directSize;
        }
        $paragraph = $xp->query('ancestor::w:p[1]', $run)->item(0);
        if (!$paragraph instanceof DOMElement) {
            throw new RuntimeException('Word run is not inside a paragraph.');
        }

        $characterStyle = $xp->evaluate('string(w:rPr/w:rStyle/@w:val)', $run);
        $size = $this->styleSize($characterStyle, 'character');
        if ($size !== null) {
            return $size;
        }

        $paragraphStyle = $xp->evaluate('string(w:pPr/w:pStyle/@w:val)', $paragraph);
        if ($paragraphStyle === '' || !isset($this->styleById[$paragraphStyle])) {
            $paragraphStyle = $this->defaultStyleByType['paragraph'] ?? '';
        }
        $size = $this->styleSize($paragraphStyle, 'paragraph');
        if ($size !== null) {
            return $size;
        }

        // Table styles can apply conditional formatting based on row and column.
        // Do not guess when their contribution has not been resolved.
        $table = $xp->query('ancestor::w:tbl[1]', $run)->item(0);
        if ($table instanceof DOMElement) {
            $tableStyle = $xp->evaluate('string(w:tblPr/w:tblStyle/@w:val)', $table);
            // Undefined style references do not contribute formatting.
            if ($tableStyle === '' || !isset($this->styleById[$tableStyle])) {
                $tableStyle = $this->defaultStyleByType['table'] ?? '';
            }
            if ($tableStyle !== '' && $this->tableStyleMaySetSize($tableStyle)) {
                throw new RuntimeException('Cannot resolve Word run size inherited from a table style.');
            }
        }

        $size = $this->size($this->styles, '/w:styles/w:docDefaults/w:rPrDefault/w:rPr/w:sz');
        if ($size === null) {
            throw new RuntimeException('Cannot resolve Word run size: no effective font size is specified.');
        }
        return $size;
    }

    private function tableStyleMaySetSize(string $id): bool
    {
        $seen = [];
        while ($id !== '') {
            if (isset($seen[$id])) {
                throw new RuntimeException("Circular Word style inheritance at '$id'.");
            }
            $seen[$id] = true;
            $style = $this->styleById[$id] ?? null;
            if (!$style || $style->getAttributeNS(self::W, 'type') !== 'table') {
                throw new RuntimeException("Unknown Word table style '$id'.");
            }
            if ($this->styles->query('.//w:rPr/w:sz', $style)->length > 0) {
                return true;
            }
            $id = $this->styles->evaluate('string(w:basedOn/@w:val)', $style);
        }
        return false;
    }

    private function styleSize(?string $id, string $expectedType): ?int
    {
        $seen = [];
        // OOXML ignores a run or paragraph style reference that is not defined.
        if ($id === null || $id === '' || !isset($this->styleById[$id])) {
            return null;
        }
        while ($id !== null && $id !== '') {
            if (isset($seen[$id])) {
                throw new RuntimeException("Circular Word style inheritance at '$id'.");
            }
            $seen[$id] = true;
            $style = $this->styleById[$id] ?? null;
            if (!$style || $style->getAttributeNS(self::W, 'type') !== $expectedType) {
                throw new RuntimeException("Unknown Word $expectedType style '$id'.");
            }
            $size = $this->size($this->styles, 'w:rPr/w:sz', $style);
            if ($size !== null) {
                return $size;
            }
            $base = $this->styles->evaluate('string(w:basedOn/@w:val)', $style);
            $id = $base !== '' ? $base : null;
        }
        return null;
    }

    private function size(DOMXPath $xp, string $path, ?DOMElement $context = null): ?int
    {
        $node = $xp->query($path, $context)->item(0);
        if (!$node instanceof DOMElement) {
            return null;
        }
        $value = $node->getAttributeNS(self::W, 'val');
        if (!preg_match('/^[1-9][0-9]*$/D', $value) || (int)$value > 3276) {
            throw new RuntimeException("Invalid Word font size '$value'.");
        }
        return (int)$value;
    }
}
