<?php

namespace HOAKit;

use DOMDocument;
use DOMElement;
use DOMXPath;
use RuntimeException;
use ZipArchive;

/** Applies temporary symbol and paragraph-formatting markers in generated Word documents. */
final class WordSymbolPostProcessor
{
    private const W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    public function __construct(private WordSymbolFontEmbedder $fontEmbedder)
    {
    }

    /** Processes a private working copy and replaces the output only on success. */
    public function process(string $path): int
    {
        $source = new ZipArchive();
        if ($source->open($path) !== true) throw new RuntimeException('Cannot open Word output for symbol processing.');
        try {
            $hasMarkers = false;
            foreach (['word/document.xml', 'word/footnotes.xml', 'word/endnotes.xml', 'word/comments.xml'] as $part) {
                $data = $source->getFromName($part);
                if ($part === 'word/document.xml' && $data === false) {
                    throw new RuntimeException('Word output has no document.xml.');
                }
                if ($data !== false && (str_contains($data, 'HOASym_') || str_contains($data, 'HOAPara_'))) {
                    $hasMarkers = true;
                }
            }
        } finally {
            $source->close();
        }
        if (!$hasMarkers) return 0;
        $temporary = tempnam(dirname($path), '.hoa-symbol-');
        if ($temporary === false) throw new RuntimeException('Cannot create a temporary Word output.');
        try {
            if (!copy($path, $temporary)) throw new RuntimeException('Cannot copy the Word output for symbol processing.');
            $zip = new ZipArchive();
            if ($zip->open($temporary) !== true) throw new RuntimeException('Cannot open Word output for symbol processing.');
            try {
                $styles = $zip->getFromName('word/styles.xml');
                if ($styles === false) throw new RuntimeException('Word output has no styles.xml.');
                $styler = new WordSymbolRunStyler(new WordRunSizeResolver($this->xml($styles, 'word/styles.xml')));
                $count = 0;
                $markerCount = 0;
                foreach (['word/document.xml', 'word/footnotes.xml', 'word/endnotes.xml', 'word/comments.xml'] as $part) {
                    $data = $zip->getFromName($part);
                    if ($data === false) continue;
                    $doc = $this->xml($data, $part);
                    [$processed, $markers] = $this->processPart($doc, $styler);
                    if ($markers > 0) {
                        $serialized = $doc->saveXML();
                        if ($serialized === false || !$zip->addFromString($part, $serialized)) {
                            throw new RuntimeException("Cannot update Word package part '$part'.");
                        }
                        $count += $processed;
                        $markerCount += $markers;
                    }
                }
                if ($count > 0) $this->fontEmbedder->embed($zip);
                if (!$zip->close()) throw new RuntimeException('Cannot save Word symbol formatting.');
            } catch (\Throwable $error) {
                $zip->close();
                throw $error;
            }
            if ($markerCount > 0) {
                clearstatcache(true, $path);
                $permissions = fileperms($path);
                if ($permissions === false || !chmod($temporary, $permissions & 0777)) {
                    throw new RuntimeException('Cannot preserve Word output permissions during symbol processing.');
                }
                if (!rename($temporary, $path)) {
                    throw new RuntimeException('Cannot replace the published Word document with its symbol-formatted version.');
                }
            }
            return $count;
        } finally {
            if (file_exists($temporary) && !unlink($temporary)) {
                error_log("Cannot remove temporary Word symbol file: $temporary");
            }
        }
    }

    /** @return array{int, int} Number of symbols and temporary bookmarks processed. */
    private function processPart(DOMDocument $doc, WordSymbolRunStyler $styler): array
    {
        $xp = new DOMXPath($doc);
        $xp->registerNamespace('w', self::W);
        $markers = [];
        foreach ($xp->query('//w:bookmarkStart[starts-with(@w:name,"HOASym_") or starts-with(@w:name,"HOAPara_")]') as $start) {
            $id = $start->getAttributeNS(self::W, 'id');
            if (!preg_match('/^[0-9]+$/D', $id)
                || $xp->query('//w:bookmarkStart[@w:id="' . $id . '"]')->length !== 1
                || $xp->query('//w:bookmarkEnd[@w:id="' . $id . '"]')->length !== 1) {
                throw new RuntimeException('A temporary Word symbol bookmark has a conflicting or missing ID.');
            }
            $end = $xp->query('//w:bookmarkEnd[@w:id="' . $id . '"]')->item(0);
            if (!$end instanceof DOMElement || !$start->parentNode->isSameNode($end->parentNode)) {
                throw new RuntimeException('A temporary Word symbol bookmark is not properly contained.');
            }
            $markers[] = [$start, $end];
        }
        foreach ($markers as [$start, $end]) {
            $name = $start->getAttributeNS(self::W, 'name');
            if (str_starts_with($name, 'HOAPara_')) {
                $this->applyParagraph($xp, $start, $end, $this->decode(substr($name, 8)));
            }
        }
        $count = 0;
        foreach ($markers as [$start, $end]) {
            $name = $start->getAttributeNS(self::W, 'name');
            if (str_starts_with($name, 'HOASym_')) {
                $run = $this->nextElement($start);
                if (!$run || !$this->nextElement($run)?->isSameNode($end)) {
                    throw new RuntimeException('A temporary symbol bookmark does not contain exactly one run.');
                }
                $parts = explode('|', $this->decode(substr($name, 7)));
                if (count($parts) !== 4 || !in_array($parts[0], ['R', 'A'], true)
                    || !is_numeric($parts[1]) || ($parts[3] !== '' && !is_numeric($parts[3]))) {
                    throw new RuntimeException('Invalid temporary Word symbol options.');
                }
                $styler->apply($run, (float)$parts[1], $parts[0] === 'R',
                    $parts[2] === '' ? null : $parts[2], $parts[3] === '' ? null : (float)$parts[3]);
                $count++;
            }
        }
        foreach ($markers as [$start, $end]) {
            $start->parentNode->removeChild($start);
            $end->parentNode->removeChild($end);
        }
        return [$count, count($markers)];
    }

    private function applyParagraph(DOMXPath $xp, DOMElement $start, DOMElement $end, string $payload): void
    {
        $paragraph = $start->parentNode;
        if (!$paragraph instanceof DOMElement || $paragraph->namespaceURI !== self::W || $paragraph->localName !== 'p') {
            throw new RuntimeException('A temporary paragraph marker is not in a Word paragraph.');
        }
        $previous = $start->previousSibling;
        while ($previous && !$previous instanceof DOMElement) $previous = $previous->previousSibling;
        $after = $this->nextElement($end);
        if (($previous && ($previous->namespaceURI !== self::W || $previous->localName !== 'pPr'))
            || $after || !$this->isBefore($start, $end)) {
            throw new RuntimeException('A temporary paragraph bookmark does not cover the paragraph.');
        }
        $pieces = explode('|', $payload, 2);
        if (count($pieces) !== 2) throw new RuntimeException('Invalid temporary Word paragraph formatting.');
        $fragment = $this->xml('<root xmlns:w="' . self::W . '">' . $pieces[0] . $pieces[1] . '</root>', 'paragraph formatting');
        foreach ($fragment->documentElement->childNodes as $propertyGroup) {
            if (!$propertyGroup instanceof DOMElement || $propertyGroup->namespaceURI !== self::W
                || !in_array($propertyGroup->localName, ['pPr', 'rPr'], true)) {
                throw new RuntimeException('Invalid temporary Word paragraph properties.');
            }
            if ($propertyGroup->localName === 'pPr') {
                $target = $xp->query('w:pPr', $paragraph)->item(0);
                if (!$target instanceof DOMElement) {
                    $target = $paragraph->ownerDocument->createElementNS(self::W, 'w:pPr');
                    $paragraph->insertBefore($target, $paragraph->firstChild);
                }
                $this->mergeProperties($target, $propertyGroup, false);
            } else {
                foreach ($xp->query('.//w:r', $paragraph) as $run) {
                    $nearest = $xp->query('ancestor::w:p[1]', $run)->item(0);
                    if (!$nearest || !$nearest->isSameNode($paragraph)) continue;
                    $target = $xp->query('w:rPr', $run)->item(0);
                    if (!$target instanceof DOMElement) {
                        $target = $paragraph->ownerDocument->createElementNS(self::W, 'w:rPr');
                        $run->insertBefore($target, $run->firstChild);
                    }
                    $this->mergeProperties($target, $propertyGroup, true);
                }
            }
        }
    }

    private function mergeProperties(DOMElement $target, DOMElement $source, bool $preserveExisting): void
    {
        foreach ($source->childNodes as $property) {
            if (!$property instanceof DOMElement || $property->namespaceURI !== self::W) {
                throw new RuntimeException('Invalid temporary Word formatting property.');
            }
            $existing = null;
            foreach ($target->childNodes as $child) {
                if ($child instanceof DOMElement && $child->namespaceURI === self::W && $child->localName === $property->localName) {
                    $existing = $child;
                    break;
                }
            }
            if ($existing && $preserveExisting) continue;
            $copy = $target->ownerDocument->importNode($property, true);
            if ($existing) $target->replaceChild($copy, $existing);
            elseif ($target->localName === 'pPr') $this->insertParagraphProperty($target, $copy);
            else $target->appendChild($copy);
        }
    }

    private function insertParagraphProperty(DOMElement $target, DOMElement $property): void
    {
        $order = array_flip([
            'pStyle', 'keepNext', 'keepLines', 'pageBreakBefore', 'framePr', 'widowControl',
            'numPr', 'suppressLineNumbers', 'pBdr', 'shd', 'tabs', 'suppressAutoHyphens',
            'kinsoku', 'wordWrap', 'overflowPunct', 'topLinePunct', 'autoSpaceDE', 'autoSpaceDN',
            'bidi', 'adjustRightInd', 'snapToGrid', 'spacing', 'ind', 'contextualSpacing',
            'mirrorIndents', 'suppressOverlap', 'jc', 'textDirection', 'textAlignment',
            'textboxTightWrap', 'outlineLvl', 'divId', 'cnfStyle', 'rPr', 'sectPr', 'pPrChange'
        ]);
        $rank = $order[$property->localName] ?? null;
        if ($rank !== null) {
            foreach ($target->childNodes as $child) {
                if ($child instanceof DOMElement && $child->namespaceURI === self::W
                    && isset($order[$child->localName]) && $order[$child->localName] > $rank) {
                    $target->insertBefore($property, $child);
                    return;
                }
            }
        }
        $target->appendChild($property);
    }

    private function nextElement(DOMElement $node): ?DOMElement
    {
        for ($next = $node->nextSibling; $next; $next = $next->nextSibling) {
            if ($next instanceof DOMElement) return $next;
        }
        return null;
    }

    private function isBefore(DOMElement $start, DOMElement $end): bool
    {
        for ($node = $start->nextSibling; $node; $node = $node->nextSibling) {
            if ($node->isSameNode($end)) return true;
        }
        return false;
    }

    private function decode(string $hex): string
    {
        if ($hex === '' || !preg_match('/^(?:[0-9A-F]{2})+$/D', $hex)) {
            throw new RuntimeException('Invalid temporary Word symbol marker.');
        }
        $result = hex2bin($hex);
        if ($result === false) throw new RuntimeException('Invalid temporary Word symbol marker.');
        return $result;
    }

    private function xml(string $data, string $part): DOMDocument
    {
        $doc = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        try {
            if (!$doc->loadXML($data, LIBXML_NONET) || !$doc->documentElement) {
                throw new RuntimeException("Invalid Word XML in '$part'.");
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        return $doc;
    }
}
