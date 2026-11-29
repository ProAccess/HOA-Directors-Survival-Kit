<?php

namespace HOAKit;

use DOMElement;
use DOMXPath;
use InvalidArgumentException;
use RuntimeException;

/**
 * Applies symbol formatting to an already isolated Word text run.
 */
final class WordSymbolRunStyler
{
    private const W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
    private const SYMBOLS = ['☐', '☑', '☒', '▢'];

    public function __construct(private WordRunSizeResolver $sizeResolver)
    {
    }

    /**
     * The run must contain exactly one supported symbol and no other content.
     * Size is either a multiplier of the effective run size or an absolute point size.
     */
    public function apply(
        DOMElement $run,
        float $size,
        bool $relative = true,
        ?string $color = null,
        ?float $verticalOffsetPixels = null
    ): void {
        if ($run->namespaceURI !== self::W || $run->localName !== 'r' || !$run->ownerDocument) {
            throw new InvalidArgumentException('Expected an attached Word text run.');
        }
        if (!is_finite($size) || $size <= 0) {
            throw new InvalidArgumentException('Symbol size must be a positive finite number.');
        }
        if ($color !== null && !preg_match('/^#[0-9a-fA-F]{6}$/D', $color)) {
            throw new InvalidArgumentException('Symbol color must be a six-digit hexadecimal color.');
        }
        if ($verticalOffsetPixels !== null && !is_finite($verticalOffsetPixels)) {
            throw new InvalidArgumentException('Symbol vertical offset must be finite.');
        }

        $xpath = new DOMXPath($run->ownerDocument);
        $xpath->registerNamespace('w', self::W);
        $text = $xpath->query('w:t', $run);
        if ($text->length !== 1 || !in_array($text->item(0)->textContent, self::SYMBOLS, true)) {
            throw new InvalidArgumentException('Word symbol run must contain exactly one supported symbol.');
        }
        if ($xpath->query('w:rPr', $run)->length > 1) {
            throw new InvalidArgumentException('Word symbol run contains duplicate property blocks.');
        }
        foreach ($run->childNodes as $child) {
            if ($child instanceof DOMElement &&
                ($child->namespaceURI !== self::W || !in_array($child->localName, ['rPr', 't'], true))) {
                throw new InvalidArgumentException('Word symbol run contains additional content.');
            }
        }
        foreach (['rFonts', 'sz', 'szCs', 'color', 'position'] as $name) {
            if ($xpath->query('w:rPr/w:' . $name, $run)->length > 1) {
                throw new InvalidArgumentException("Word symbol run contains duplicate $name properties.");
            }
        }

        $calculatedSize = $relative ? $this->sizeResolver->resolve($run) * $size : $size * 2;
        if (!is_finite($calculatedSize) || round($calculatedSize) < 1 || round($calculatedSize) > 3276) {
            throw new RuntimeException('Calculated Word symbol size is outside the supported range.');
        }
        $halfPoints = (int)round($calculatedSize);
        $calculatedPosition = $verticalOffsetPixels === null ? null : $verticalOffsetPixels * 1.5;
        if ($calculatedPosition !== null && (!is_finite($calculatedPosition)
            || round($calculatedPosition) < -31680 || round($calculatedPosition) > 31680)) {
            throw new RuntimeException('Word symbol vertical offset is outside the supported range.');
        }
        $position = $calculatedPosition === null ? null : (int)round($calculatedPosition);

        $properties = $xpath->query('w:rPr', $run)->item(0);
        if (!$properties instanceof DOMElement) {
            $properties = $run->ownerDocument->createElementNS(self::W, 'w:rPr');
            $run->insertBefore($properties, $run->firstChild);
        }
        $fonts = $this->property($properties, 'rFonts');
        foreach (['ascii', 'hAnsi', 'eastAsia', 'cs'] as $name) {
            $fonts->setAttributeNS(self::W, 'w:' . $name, 'HOA Inline Symbols');
        }
        foreach (['asciiTheme', 'hAnsiTheme', 'eastAsiaTheme', 'cstheme'] as $name) {
            $fonts->removeAttributeNS(self::W, $name);
        }
        $this->property($properties, 'sz')->setAttributeNS(self::W, 'w:val', (string)$halfPoints);
        $this->property($properties, 'szCs')->setAttributeNS(self::W, 'w:val', (string)$halfPoints);
        if ($color !== null) {
            $colorNode = $this->property($properties, 'color');
            $colorNode->setAttributeNS(self::W, 'w:val', strtoupper(substr($color, 1)));
            foreach (['themeColor', 'themeTint', 'themeShade'] as $name) {
                $colorNode->removeAttributeNS(self::W, $name);
            }
        }
        if ($position !== null) {
            $this->property($properties, 'position')->setAttributeNS(self::W, 'w:val', (string)$position);
        }
    }

    private function property(DOMElement $properties, string $name): DOMElement
    {
        foreach ($properties->childNodes as $node) {
            if ($node instanceof DOMElement && $node->namespaceURI === self::W && $node->localName === $name) {
                return $node;
            }
        }
        $property = $properties->ownerDocument->createElementNS(self::W, 'w:' . $name);
        $properties->appendChild($property);
        return $property;
    }
}
