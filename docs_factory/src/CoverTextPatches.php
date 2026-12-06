<?php

declare(strict_types=1);

namespace HOAKit;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use RuntimeException;

final class CoverTextPatches
{
    private const SVG_NS = 'http://www.w3.org/2000/svg';
    private const TEXT_ATTRIBUTES = [
        'x', 'y', 'dx', 'dy', 'rotate', 'transform', 'fill', 'fill-opacity',
        'stroke', 'stroke-width', 'stroke-opacity', 'opacity', 'font-family',
        'font-size', 'font-style', 'font-weight', 'letter-spacing', 'text-anchor',
        'visibility', 'display', 'textLength', 'lengthAdjust',
    ];

    public static function apply(string $original, string $prepared, array $request, bool $forTemplate = false): string
    {
        $hash = $request['sha256'] ?? null;
        $patches = $request['patches'] ?? null;
        if (!is_string($hash) || !preg_match('/^[a-f0-9]{64}$/', $hash)
            || !hash_equals(hash('sha256', $original), $hash) || !is_array($patches) || !array_is_list($patches)) {
            throw new RuntimeException('The saved cover changed during publishing. Please publish again.');
        }

        $doc = self::parseSvg($prepared);
        $xpath = new DOMXPath($doc);
        $xpath->registerNamespace('svg', self::SVG_NS);
        $overlay = $xpath->query('//*[@id="hoakit-overlays"]');
        if (!$overlay || $overlay->length !== 1) {
            throw new RuntimeException('The saved cover has no unique editable overlay.');
        }

        $required = [];
        $textNodes = $xpath->query('.//svg:text', $overlay->item(0));
        foreach ($textNodes as $node) $required[self::pathOf($node, $doc->documentElement)] = true;
        $seen = [];
        foreach ($patches as $patch) {
            if (!is_array($patch) || !is_array($patch['path'] ?? null) || !array_is_list($patch['path'])
                || (isset($patch['text_svg']) === isset($patch['group_text']))) {
                throw new RuntimeException('Invalid cover text update.');
            }
            $path = $patch['path'];
            if (!$path || count($path) > 64 || array_filter($path, static fn($index) => !is_int($index) || $index < 0)) {
                throw new RuntimeException('Invalid cover text location.');
            }
            $key = implode('/', $path);
            if (isset($seen[$key])) throw new RuntimeException('Duplicate cover text update.');
            $seen[$key] = true;
            $target = self::elementAt($doc->documentElement, $path);
            if (!$target || $target->namespaceURI !== self::SVG_NS || $target->localName !== 'text'
                || !self::inside($target, $overlay->item(0))) {
                throw new RuntimeException('A cover text update does not match the saved design.');
            }

            if (isset($patch['text_svg'])) {
                if (!is_string($patch['text_svg']) || strlen($patch['text_svg']) > 1048576) {
                    throw new RuntimeException('Invalid cover text artwork.');
                }
                $replacement = self::parseSvgText($patch['text_svg']);
                if ($target->hasAttribute('id')) $replacement->setAttribute('id', $target->getAttribute('id'));
                if ($forTemplate) {
                    $text = $patch['template_text'] ?? null;
                    $placeholder = $patch['template_placeholder'] ?? null;
                    if (!is_string($text) || strlen($text) > 1048576
                        || ($placeholder !== null && (!is_string($placeholder) || $placeholder !== $text))
                        || ($target->hasAttribute('data-cover-template-placeholder')
                            && $target->getAttribute('data-cover-template-placeholder') !== $placeholder)) {
                        throw new RuntimeException('Invalid reusable cover text.');
                    }
                    $visible = (string)preg_replace('/\s+/u', '', $replacement->textContent);
                    $expected = (string)preg_replace('/\s+/u', '', $text);
                    if (preg_match('/\A' . preg_quote($expected, '/') . '\z/ui', $visible) !== 1) {
                        throw new RuntimeException('Reusable cover text does not match its artwork.');
                    }
                    foreach ($target->attributes as $attribute) {
                        if (str_starts_with($attribute->name, 'data-')) {
                            $replacement->setAttribute($attribute->name, $attribute->value);
                        }
                    }
                    $replacement->setAttribute('data-text', $text);
                    if ($placeholder !== null) {
                        $replacement->setAttribute('data-cover-original-text', $placeholder);
                        $replacement->setAttribute('data-cover-template-placeholder', $placeholder);
                        $replacement->removeAttribute('data-text-override');
                        $replacement->removeAttribute('data-cover-template-node');
                    }
                }
                $target->parentNode->replaceChild($doc->importNode($replacement, true), $target);
            } else {
                $text = $patch['group_text'];
                if (!is_string($text) || strlen($text) > 1048576) throw new RuntimeException('Invalid cover group text.');
                if ($forTemplate) {
                    self::restoreGroupTemplate($doc, $target, $text);
                } else {
                    $spans = iterator_to_array($target->getElementsByTagNameNS(self::SVG_NS, 'tspan'));
                    if ($spans) {
                        foreach ($spans as $index => $span) $span->textContent = $index === 0 ? $text : '';
                    } else {
                        $target->textContent = $text;
                    }
                    foreach (['data-text', 'data-cover-original-text', 'data-cover-template-placeholder',
                        'data-cover-template-node'] as $name) $target->removeAttribute($name);
                }
            }
        }
        if (array_diff_key($required, $seen)) throw new RuntimeException('The cover text update is incomplete.');

        $result = $doc->saveXML();
        if ($result === false) throw new RuntimeException('The cover artwork could not be prepared.');
        return $result;
    }

    private static function restoreGroupTemplate(DOMDocument $doc, DOMElement $target, string $text): void
    {
        if (!$target->hasAttribute('data-cover-template-node')) {
            if ($target->textContent !== $text) throw new RuntimeException('Invalid reusable cover group text.');
            return;
        }
        $previous = libxml_use_internal_errors(true);
        try {
            $source = new DOMDocument();
            if (!$source->loadXML($target->getAttribute('data-cover-template-node'), LIBXML_NONET)
                || $source->doctype || !$source->documentElement
                || $source->documentElement->namespaceURI !== self::SVG_NS
                || $source->documentElement->localName !== 'text'
                || $source->documentElement->textContent !== $text) {
                throw new RuntimeException('Invalid reusable cover group text.');
            }
            foreach ($source->documentElement->childNodes as $child) {
                if ($child instanceof DOMElement) {
                    if ($child->namespaceURI !== self::SVG_NS || $child->localName !== 'tspan') {
                        throw new RuntimeException('Unsupported reusable cover group artwork.');
                    }
                    self::validateTextNode($child);
                } elseif (!in_array($child->nodeType, [XML_TEXT_NODE, XML_CDATA_SECTION_NODE], true)) {
                    throw new RuntimeException('Unsupported reusable cover group artwork.');
                }
            }
            foreach (['data-text', 'data-text-override', 'data-cover-original-text', 'data-cover-template-placeholder'] as $name) {
                if ($source->documentElement->hasAttribute($name)) {
                    $target->setAttribute($name, $source->documentElement->getAttribute($name));
                } else {
                    $target->removeAttribute($name);
                }
            }
            while ($target->firstChild) $target->removeChild($target->firstChild);
            foreach (iterator_to_array($source->documentElement->childNodes) as $child) {
                $target->appendChild($doc->importNode($child, true));
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    private static function parseSvg(string $xml): DOMDocument
    {
        $previous = libxml_use_internal_errors(true);
        try {
            $doc = new DOMDocument();
            if (!$doc->loadXML($xml, LIBXML_NONET) || $doc->doctype
                || !$doc->documentElement || $doc->documentElement->namespaceURI !== self::SVG_NS
                || $doc->documentElement->localName !== 'svg') {
                throw new RuntimeException('The saved cover SVG is invalid.');
            }
            return $doc;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    private static function parseSvgText(string $xml): DOMElement
    {
        $previous = libxml_use_internal_errors(true);
        try {
            $doc = new DOMDocument();
            if (!$doc->loadXML($xml, LIBXML_NONET) || $doc->doctype || !$doc->documentElement
                || $doc->documentElement->namespaceURI !== self::SVG_NS || $doc->documentElement->localName !== 'text') {
                throw new RuntimeException('Invalid cover text artwork.');
            }
            self::validateTextNode($doc->documentElement);
            return $doc->documentElement;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    private static function validateTextNode(DOMElement $element): void
    {
        foreach (iterator_to_array($element->attributes) as $attribute) {
            if ($attribute->namespaceURI === 'http://www.w3.org/2000/xmlns/') continue;
            if ($attribute->namespaceURI !== null || !in_array($attribute->name, self::TEXT_ATTRIBUTES, true)
                || preg_match('/(?:url\s*\(|javascript\s*:|@import|expression\s*\()/i', $attribute->value)) {
                throw new RuntimeException('Unsupported cover text formatting.');
            }
        }
        foreach ($element->childNodes as $child) {
            if ($child instanceof DOMElement) {
                if ($child->namespaceURI !== self::SVG_NS || $child->localName !== 'tspan') {
                    throw new RuntimeException('Unsupported cover text artwork.');
                }
                self::validateTextNode($child);
            } elseif (!in_array($child->nodeType, [XML_TEXT_NODE, XML_CDATA_SECTION_NODE], true)) {
                throw new RuntimeException('Unsupported cover text content.');
            }
        }
    }

    private static function elementAt(DOMElement $root, array $path): ?DOMElement
    {
        $node = $root;
        foreach ($path as $index) {
            $children = [];
            foreach ($node->childNodes as $child) {
                if ($child instanceof DOMElement) $children[] = $child;
            }
            $node = $children[$index] ?? null;
            if (!$node) return null;
        }
        return $node;
    }

    private static function pathOf(DOMNode $node, DOMElement $root): string
    {
        $path = [];
        while (!$node->isSameNode($root)) {
            $parent = $node->parentNode;
            if (!$parent) throw new RuntimeException('Invalid cover text location.');
            $index = 0;
            foreach ($parent->childNodes as $child) {
                if ($child->isSameNode($node)) break;
                if ($child instanceof DOMElement) $index++;
            }
            array_unshift($path, $index);
            $node = $parent;
        }
        return implode('/', $path);
    }

    private static function inside(DOMNode $node, DOMNode $ancestor): bool
    {
        for ($parent = $node->parentNode; $parent; $parent = $parent->parentNode) {
            if ($parent->isSameNode($ancestor)) return true;
        }
        return false;
    }
}
