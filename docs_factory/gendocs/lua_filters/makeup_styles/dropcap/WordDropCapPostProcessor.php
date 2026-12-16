<?php

namespace HOAKit\MakeupStyles\dropcap;

use DOMDocument;
use DOMElement;
use DOMXPath;
use HOAKit\WordFontEmbedder;
use HOAKit\WordRunSizeResolver;
use RuntimeException;
use ZipArchive;

/** Replaces temporary Pandoc bookmarks with editable Word drop-cap frames. */
final class WordDropCapPostProcessor
{
    private const W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
    private const PARTS = ['word/document.xml', 'word/footnotes.xml', 'word/endnotes.xml', 'word/comments.xml'];

    public function __construct(private string $fontRoot)
    {
    }

    /** Processes a private working copy and replaces the output only on success. */
    public function process(string $path): int
    {
        $source = new ZipArchive();
        if ($source->open($path) !== true) throw new RuntimeException('Cannot open Word output for drop caps.');
        try {
            $parts = [];
            $hasMarkers = false;
            foreach (self::PARTS as $part) {
                $data = $source->getFromName($part);
                if ($part === 'word/document.xml' && $data === false) throw new RuntimeException('Word output has no document.xml.');
                if ($data !== false) {
                    $parts[$part] = $data;
                    $hasMarkers = $hasMarkers || str_contains($data, 'HOADrop_');
                }
            }
            if (!$hasMarkers) return 0;
            $styles = $source->getFromName('word/styles.xml');
            if ($styles === false) throw new RuntimeException('Word output has no styles.xml.');
        } finally {
            $source->close();
        }

        $stylesDoc = $this->xml($styles, 'word/styles.xml');
        $resolver = new WordRunSizeResolver($stylesDoc);
        $fonts = [];
        $updated = [];
        $count = 0;
        foreach ($parts as $part => $data) {
            if (!str_contains($data, 'HOADrop_')) continue;
            $document = $this->xml($data, $part);
            $number = $this->processPart($document, $stylesDoc, $resolver, $fonts, $part);
            if ($number > 0) {
                $xml = $document->saveXML();
                if ($xml === false) throw new RuntimeException("Cannot serialize Word package part '$part'.");
                $updated[$part] = $xml;
                $count += $number;
            }
        }
        if ($count === 0) throw new RuntimeException('The Word drop-cap markers could not be processed.');
        $temporary = tempnam(dirname($path), '.hoa-dropcap-');
        if ($temporary === false) throw new RuntimeException('Cannot create a temporary Word output.');
        try {
            if (!copy($path, $temporary)) throw new RuntimeException('Cannot copy the Word output for drop caps.');
            $zip = new ZipArchive();
            if ($zip->open($temporary) !== true) throw new RuntimeException('Cannot open temporary Word output.');
            try {
                foreach ($updated as $part => $data) {
                    if (!$zip->addFromString($part, $data)) throw new RuntimeException("Cannot update Word package part '$part'.");
                }
                (new WordFontEmbedder())->embedMany($zip, array_values($fonts));
                if (!$zip->close()) throw new RuntimeException('Cannot save Word drop caps.');
            } catch (\Throwable $error) {
                $zip->close();
                throw $error;
            }
            clearstatcache(true, $path);
            $permissions = fileperms($path);
            if ($permissions === false || !chmod($temporary, $permissions & 0777)) {
                throw new RuntimeException('Cannot preserve Word output permissions.');
            }
            if (!rename($temporary, $path)) throw new RuntimeException('Cannot replace the published Word document.');
            return $count;
        } finally {
            if (file_exists($temporary) && !unlink($temporary)) {
                error_log("Cannot remove temporary Word drop-cap file: $temporary");
            }
        }
    }

    /** @param array<string, array{family: string, face: string, fontFile: string, licenseFile: string}> $fonts */
    private function processPart(
        DOMDocument $doc,
        DOMDocument $styles,
        WordRunSizeResolver $resolver,
        array &$fonts,
        string $part
    ): int {
        $xp = new DOMXPath($doc);
        $xp->registerNamespace('w', self::W);
        $markers = [];
        foreach ($xp->query('//w:bookmarkStart[starts-with(@w:name,"HOADrop_")]') as $start) {
            if (!$start instanceof DOMElement) continue;
            $id = $start->getAttributeNS(self::W, 'id');
            if (!preg_match('/^[0-9]+$/D', $id)
                || $xp->query('//w:bookmarkStart[@w:id="' . $id . '"]')->length !== 1
                || $xp->query('//w:bookmarkEnd[@w:id="' . $id . '"]')->length !== 1) {
                throw new RuntimeException('A Word drop-cap bookmark has a conflicting or missing ID.');
            }
            $end = $xp->query('//w:bookmarkEnd[@w:id="' . $id . '"]')->item(0);
            if (!$end instanceof DOMElement || !$start->parentNode->isSameNode($end->parentNode)) {
                throw new RuntimeException('A Word drop-cap bookmark is not properly contained.');
            }
            $markers[] = [$start, $end];
        }
        foreach ($markers as [$start, $end]) {
            $paragraph = $start->parentNode;
            $parent = $paragraph?->parentNode;
            if ($part !== 'word/document.xml' || !$paragraph instanceof DOMElement || $paragraph->localName !== 'p'
                || $paragraph->namespaceURI !== self::W || !$parent instanceof DOMElement
                || $parent->namespaceURI !== self::W || $parent->localName !== 'body') {
                throw new RuntimeException('Word drop caps require an ordinary body paragraph.');
            }
            $previous = $this->adjacentElement($start, false);
            if ($previous && !($previous->namespaceURI === self::W && $previous->localName === 'pPr')) {
                throw new RuntimeException('The Word drop cap must begin the paragraph.');
            }
            $runs = [];
            $initialText = '';
            for ($node = $this->adjacentElement($start, true); $node && !$node->isSameNode($end);
                 $node = $this->adjacentElement($node, true)) {
                if ($node->namespaceURI !== self::W || $node->localName !== 'r'
                    || $xp->query('w:t', $node)->length !== 1
                    || $xp->query('w:*[not(self::w:rPr or self::w:t)]', $node)->length !== 0) {
                    throw new RuntimeException('A Word drop-cap initial must contain text runs.');
                }
                $initialText .= $xp->query('w:t', $node)->item(0)->textContent;
                $runs[] = $node;
            }
            if (!$node || $runs === [] || $initialText === '') throw new RuntimeException('A Word drop-cap initial is empty.');
            $run = $runs[count($runs) - 1];
            $initial = mb_substr($initialText, -1, 1, 'UTF-8');
            $payload = substr($start->getAttributeNS(self::W, 'name'), 8);
            if (!preg_match('/^(?:[0-9A-F]{2})+$/D', $payload)) throw new RuntimeException('Invalid Word drop-cap marker.');
            $decoded = hex2bin($payload);
            $fields = $decoded === false ? [] : explode('|', $decoded);
            if (count($fields) !== 3 || !in_array($fields[0], ['2', '3'], true)
                || !in_array($fields[1], ['noto', 'sans', 'serif', 'decor'], true)
                || ($fields[2] !== '' && !preg_match('/^[0-9A-F]{6}$/D', $fields[2]))) {
                throw new RuntimeException('Invalid Word drop-cap options.');
            }
            $lines = (int)$fields[0];
            $bold = $this->runFlag($xp, $run, $styles, 'b');
            $italic = $this->runFlag($xp, $run, $styles, 'i');
            $face = $fields[1] === 'decor' ? 'Regular'
                : ($bold ? ($italic ? 'BoldItalic' : 'Bold') : ($italic ? 'Italic' : 'Regular'));
            $font = $this->font($fields[1], $face);
            $metrics = new WordTrueTypeMetrics($font['fontFile']);
            $glyph = $metrics->glyph(mb_ord($initial, 'UTF-8'));
            $bodySize = $resolver->resolve($run);
            $lineHp = $this->lineHeight($xp, $paragraph, $styles, $bodySize);
            $normalLineHp = $bodySize * 1.21875;
            $height = ($glyph['yMax'] - $glyph['yMin']) / $metrics->unitsPerEm;
            $size = (int)round((($lines - 1) * $lineHp + $bodySize * 0.72) / $height);
            $bottom = $bodySize * (0.0275 - 0.245 * ($lines - 1))
                + min(0, $lineHp - $normalLineHp) * 0.61;
            $position = (int)round($bottom - $size * $glyph['yMin'] / $metrics->unitsPerEm);
            // Extra leading belongs between body lines, not below the final line.
            $lineTwips = (int)floor((min($normalLineHp, $lineHp) + ($lines - 1) * $lineHp) * 10);
            // Word can draw italic initials beyond its calculated frame even when font metrics do not.
            $gap = (int)round($bodySize * 1.5 + $size * 10
                * (max(0, $glyph['xMax'] - $glyph['advance']) / $metrics->unitsPerEm
                    + ($italic ? 0.2 : 0)));
            if ($size < 1 || $size > 3276 || $position < -31680 || $position > 31680
                || $lineTwips < 1 || $lineTwips > 31680 || $gap > 31680) {
                throw new RuntimeException('The calculated Word drop-cap dimensions are out of range.');
            }
            foreach ($runs as $initialRun) {
                $initialBold = $this->runFlag($xp, $initialRun, $styles, 'b');
                $initialItalic = $this->runFlag($xp, $initialRun, $styles, 'i');
                $initialFace = $fields[1] === 'decor' ? 'Regular'
                    : ($initialBold ? ($initialItalic ? 'BoldItalic' : 'Bold') : ($initialItalic ? 'Italic' : 'Regular'));
                $initialFont = $this->font($fields[1], $initialFace);
                $properties = $xp->query('w:rPr', $initialRun)->item(0);
                if (!$properties instanceof DOMElement) {
                    $properties = $doc->createElementNS(self::W, 'w:rPr');
                    $initialRun->insertBefore($properties, $initialRun->firstChild);
                }
                if ($xp->query('w:vertAlign | w:position', $properties)->length > 0) {
                    throw new RuntimeException('Word drop caps do not support positioned initials.');
                }
                $this->setRunProperty($properties, 'rFonts', ['ascii' => $initialFont['family'], 'hAnsi' => $initialFont['family'], 'cs' => $initialFont['family']]);
                $this->setRunProperty($properties, 'b', ['val' => $initialBold ? '1' : '0']);
                $this->setRunProperty($properties, 'i', ['val' => $initialItalic ? '1' : '0']);
                if ($fields[2] !== '') $this->setRunProperty($properties, 'color', ['val' => $fields[2]]);
                elseif ($xp->query('w:color', $properties)->length === 0) {
                    $color = $this->inheritedRunColor($xp, $initialRun, $styles);
                    if ($color !== null) $this->setRunProperty($properties, 'color', $color);
                }
                $this->setRunProperty($properties, 'position', ['val' => (string)$position]);
                $this->setRunProperty($properties, 'sz', ['val' => (string)$size]);
                $this->setRunProperty($properties, 'szCs', ['val' => (string)$size]);
                $fonts[$initialFont['family'] . '|' . $initialFont['face']] = $initialFont;
            }
            $frame = $doc->createElementNS(self::W, 'w:p');
            $ppr = $this->element($frame, 'pPr');
            $this->element($ppr, 'keepNext');
            $this->element($ppr, 'framePr', [
                'dropCap' => 'drop', 'lines' => (string)$lines, 'wrap' => 'around', 'vAnchor' => 'text',
                'hAnchor' => 'text', 'hSpace' => (string)$gap,
            ]);
            $spacing = ['line' => (string)$lineTwips, 'lineRule' => 'exact'];
            $previousParagraph = $this->previousParagraph($paragraph);
            if ($previousParagraph) {
                $before = $this->paragraphSpacing($xp, $paragraph, $previousParagraph, $styles, $resolver, 'before');
                $after = $this->paragraphSpacing($xp, $previousParagraph, $paragraph, $styles, $resolver, 'after');
                $spacing['before'] = (string)max(0, $before - $after);
            }
            $this->element($ppr, 'spacing', $spacing);
            $this->element($ppr, 'textAlignment', ['val' => 'baseline']);
            $ppr->appendChild($properties->cloneNode(true));
            $paragraph->removeChild($start);
            $paragraph->removeChild($end);
            foreach ($runs as $initialRun) $frame->appendChild($initialRun);
            $parent->insertBefore($frame, $paragraph);
        }
        return count($markers);
    }

    /** @return array{family: string, face: string, fontFile: string, licenseFile: string} */
    private function font(string $alias, string $face): array
    {
        $families = [
            'noto' => ['Noto Sans', 'Noto_Sans/static/NotoSans', 'Noto_Sans/OFL.txt'],
            'sans' => ['Poppins', 'Poppins/Poppins', 'Poppins/OFL.txt'],
            'serif' => ['Tinos', 'Tinos/Tinos', 'Tinos/OFL.txt'],
            'decor' => ['Mea Culpa', 'MeaCulpa/MeaCulpa', 'MeaCulpa/OFL.txt'],
        ];
        [$family, $prefix, $license] = $families[$alias];
        return ['family' => $family, 'face' => $face,
            'fontFile' => $this->fontRoot . '/' . $prefix . '-' . $face . '.ttf',
            'licenseFile' => $this->fontRoot . '/' . $license];
    }

    private function runFlag(DOMXPath $xp, DOMElement $run, DOMDocument $styles, string $name): bool
    {
        $node = $xp->query('w:rPr/w:' . $name, $run)->item(0);
        if ($node instanceof DOMElement) return $this->enabled($node);
        $sx = new DOMXPath($styles);
        $sx->registerNamespace('w', self::W);
        $node = $sx->query('/w:styles/w:docDefaults/w:rPrDefault/w:rPr/w:' . $name)->item(0);
        $value = $node instanceof DOMElement && $this->enabled($node);
        foreach ($this->runStyles($xp, $run, $styles) as $style) {
            $node = $sx->query('w:rPr/w:' . $name, $style)->item(0);
            if ($node instanceof DOMElement && $this->enabled($node)) $value = !$value;
        }
        return $value;
    }

    /** @return array<string, string>|null */
    private function inheritedRunColor(DOMXPath $xp, DOMElement $run, DOMDocument $styles): ?array
    {
        $sx = new DOMXPath($styles);
        $sx->registerNamespace('w', self::W);
        $color = $sx->query('/w:styles/w:docDefaults/w:rPrDefault/w:rPr/w:color')->item(0);
        foreach ($this->runStyles($xp, $run, $styles) as $style) {
            $node = $sx->query('w:rPr/w:color', $style)->item(0);
            if ($node instanceof DOMElement) $color = $node;
        }
        if (!$color instanceof DOMElement) return null;
        $attributes = [];
        foreach ($color->attributes as $attribute) {
            if ($attribute->namespaceURI === self::W) $attributes[$attribute->localName] = $attribute->value;
        }
        return $attributes;
    }

    /** @return list<DOMElement> */
    private function runStyles(DOMXPath $xp, DOMElement $run, DOMDocument $styles): array
    {
        $sx = new DOMXPath($styles);
        $sx->registerNamespace('w', self::W);
        $paragraph = $xp->query('ancestor::w:p[1]', $run)->item(0);
        if (!$paragraph instanceof DOMElement) throw new RuntimeException('Word initial has no paragraph.');
        $stylesById = [];
        $default = '';
        foreach ($sx->query('/w:styles/w:style') as $style) {
            if (!$style instanceof DOMElement) continue;
            $id = $style->getAttributeNS(self::W, 'styleId');
            $stylesById[$id] = $style;
            if ($style->getAttributeNS(self::W, 'type') === 'paragraph'
                && $this->enabledAttribute($style->getAttributeNS(self::W, 'default'), false)) $default = $id;
        }
        $paragraphId = $xp->evaluate('string(w:pPr/w:pStyle/@w:val)', $paragraph);
        if ($paragraphId === '' || !isset($stylesById[$paragraphId])) $paragraphId = $default;
        $characterId = $xp->evaluate('string(w:rPr/w:rStyle/@w:val)', $run);
        $result = [];
        foreach ([[$paragraphId, 'paragraph'], [$characterId, 'character']] as [$id, $type]) {
            if ($id === '' || !isset($stylesById[$id])) continue;
            $chain = [];
            $seen = [];
            while ($id !== '') {
                if (isset($seen[$id])) throw new RuntimeException('Circular Word run style inheritance.');
                $seen[$id] = true;
                $style = $stylesById[$id] ?? null;
                if (!$style || $style->getAttributeNS(self::W, 'type') !== $type) {
                    throw new RuntimeException("Unknown Word $type style '$id'.");
                }
                $chain[] = $style;
                $id = $sx->evaluate('string(w:basedOn/@w:val)', $style);
            }
            array_push($result, ...array_reverse($chain));
        }
        return $result;
    }

    private function enabled(DOMElement $node): bool
    {
        return $this->enabledAttribute($node->getAttributeNS(self::W, 'val'), true);
    }

    private function enabledAttribute(string $value, bool $whenMissing): bool
    {
        return $value === '' ? $whenMissing : !in_array(strtolower($value), ['0', 'false', 'off'], true);
    }

    private function previousParagraph(DOMElement $paragraph): ?DOMElement
    {
        for ($node = $paragraph->previousSibling; $node; $node = $node->previousSibling) {
            if (!$node instanceof DOMElement) continue;
            if ($node->namespaceURI !== self::W) return null;
            if (in_array($node->localName, ['bookmarkStart', 'bookmarkEnd', 'proofErr'], true)) continue;
            return $node->localName === 'p' ? $node : null;
        }
        return null;
    }

    private function paragraphSpacing(
        DOMXPath $xp,
        DOMElement $paragraph,
        DOMElement $other,
        DOMDocument $styles,
        WordRunSizeResolver $resolver,
        string $side
    ): int
    {
        $sx = new DOMXPath($styles);
        $sx->registerNamespace('w', self::W);
        [$sources, $paragraphId] = $this->paragraphProperties($xp, $paragraph, $sx);
        [, $otherId] = $this->paragraphProperties($xp, $other, $sx);
        $value = null;
        $auto = null;
        $lines = null;
        $contextual = null;
        foreach ($sources as $source) {
            $sourceXp = $source->ownerDocument === $paragraph->ownerDocument ? $xp : $sx;
            $node = $sourceXp->query('w:spacing', $source)->item(0);
            if ($node instanceof DOMElement) {
                if ($value === null && $node->hasAttributeNS(self::W, $side)) $value = $node->getAttributeNS(self::W, $side);
                if ($auto === null && $node->hasAttributeNS(self::W, $side . 'Autospacing')) {
                    $auto = $node->getAttributeNS(self::W, $side . 'Autospacing');
                }
                if ($lines === null && $node->hasAttributeNS(self::W, $side . 'Lines')) {
                    $lines = $node->getAttributeNS(self::W, $side . 'Lines');
                }
            }
            if ($contextual === null) {
                $node = $sourceXp->query('w:contextualSpacing', $source)->item(0);
                if ($node instanceof DOMElement) {
                    $contextual = $node->hasAttributeNS(self::W, 'val') ? $node->getAttributeNS(self::W, 'val') : '1';
                }
            }
        }
        if ($contextual !== null && $this->enabledAttribute($contextual, true) && $paragraphId === $otherId) {
            return 0;
        }
        if ($auto !== null && $this->enabledAttribute($auto, true)) {
            error_log("Word drop caps: approximating automatic paragraph spacing using the available $side value.");
        } elseif ($lines !== null) {
            if (!preg_match('/^[0-9]+$/D', $lines) || (int)$lines > 31680) {
                throw new RuntimeException('Invalid Word line-based paragraph spacing.');
            }
            $run = $xp->query('.//w:r[w:t]', $paragraph)->item(0);
            if ($run instanceof DOMElement) {
                $size = $resolver->resolve($run);
                return (int)round($this->lineHeight($xp, $paragraph, $styles, $size) * 10 * (int)$lines / 100);
            }
            error_log("Word drop caps: approximating line-based $side spacing for an empty paragraph.");
        }
        if ($value === null) return 0;
        if (!preg_match('/^[0-9]+$/D', $value) || (int)$value > 31680) {
            throw new RuntimeException('Invalid Word paragraph spacing.');
        }
        return (int)$value;
    }

    /** @return array{list<DOMElement>, string} */
    private function paragraphProperties(DOMXPath $xp, DOMElement $paragraph, DOMXPath $sx): array
    {
        $sources = [];
        $direct = $xp->query('w:pPr', $paragraph)->item(0);
        if ($direct instanceof DOMElement) $sources[] = $direct;
        $id = $xp->evaluate('string(w:pPr/w:pStyle/@w:val)', $paragraph);
        $allStyles = [];
        $default = '';
        foreach ($sx->query('/w:styles/w:style[@w:type="paragraph"]') as $style) {
            if (!$style instanceof DOMElement) continue;
            $styleId = $style->getAttributeNS(self::W, 'styleId');
            $allStyles[$styleId] = $style;
            if (in_array($style->getAttributeNS(self::W, 'default'), ['1', 'true', 'on'], true)) $default = $styleId;
        }
        if ($id === '' || !isset($allStyles[$id])) $id = $default;
        $effectiveId = $id;
        $seen = [];
        while ($id !== '') {
            if (isset($seen[$id])) throw new RuntimeException('Circular Word paragraph style inheritance.');
            $seen[$id] = true;
            $style = $allStyles[$id] ?? null;
            if (!$style) throw new RuntimeException("Unknown Word paragraph style '$id'.");
            $ppr = $sx->query('w:pPr', $style)->item(0);
            if ($ppr instanceof DOMElement) $sources[] = $ppr;
            $id = $sx->evaluate('string(w:basedOn/@w:val)', $style);
        }
        $defaults = $sx->query('/w:styles/w:docDefaults/w:pPrDefault/w:pPr')->item(0);
        if ($defaults instanceof DOMElement) $sources[] = $defaults;
        return [$sources, $effectiveId];
    }

    private function lineHeight(DOMXPath $xp, DOMElement $paragraph, DOMDocument $styles, int $size): float
    {
        $sx = new DOMXPath($styles);
        $sx->registerNamespace('w', self::W);
        [$sources] = $this->paragraphProperties($xp, $paragraph, $sx);
        $value = null;
        $rule = null;
        foreach ($sources as $source) {
            $sourceXp = $source->ownerDocument === $paragraph->ownerDocument ? $xp : $sx;
            $spacing = $sourceXp->query('w:spacing', $source)->item(0);
            if (!$spacing instanceof DOMElement) continue;
            if ($value === null && $spacing->hasAttributeNS(self::W, 'line')) $value = $spacing->getAttributeNS(self::W, 'line');
            if ($rule === null && $spacing->hasAttributeNS(self::W, 'lineRule')) $rule = $spacing->getAttributeNS(self::W, 'lineRule');
        }
        $normal = $size * 1.21875;
        if ($value === null) return $normal;
        $rule = $rule ?: 'auto';
        if (!preg_match('/^[1-9][0-9]*$/D', $value)) throw new RuntimeException('Invalid Word paragraph line spacing.');
        if ($rule === 'auto') return $normal * ((int)$value / 240);
        if ($rule === 'exact') return (int)$value / 10;
        if ($rule === 'atLeast') return max($normal, (int)$value / 10);
        throw new RuntimeException('Unsupported Word paragraph line spacing.');
    }

    /** @param array<string, string> $attributes */
    private function setRunProperty(DOMElement $properties, string $name, array $attributes): void
    {
        $order = array_flip(['rStyle', 'rFonts', 'b', 'bCs', 'i', 'iCs', 'caps', 'smallCaps', 'strike',
            'dstrike', 'outline', 'shadow', 'emboss', 'imprint', 'noProof', 'snapToGrid', 'vanish',
            'webHidden', 'color', 'spacing', 'w', 'kern', 'position', 'sz', 'szCs', 'highlight', 'u',
            'effect', 'bdr', 'shd', 'fitText', 'vertAlign', 'rtl', 'cs', 'em', 'lang', 'eastAsianLayout',
            'specVanish', 'oMath', 'rPrChange']);
        $existing = null;
        $before = null;
        foreach ($properties->childNodes as $child) {
            if (!$child instanceof DOMElement || $child->namespaceURI !== self::W) continue;
            if ($child->localName === $name) {
                if ($existing) throw new RuntimeException("Duplicate Word run property '$name'.");
                $existing = $child;
            } elseif ($before === null && isset($order[$child->localName]) && $order[$child->localName] > $order[$name]) {
                $before = $child;
            }
        }
        $element = $properties->ownerDocument->createElementNS(self::W, 'w:' . $name);
        foreach ($attributes as $key => $value) $element->setAttributeNS(self::W, 'w:' . $key, $value);
        if ($existing) $properties->replaceChild($element, $existing);
        else $properties->insertBefore($element, $before);
    }

    /** @param array<string, string> $attributes */
    private function element(DOMElement $parent, string $name, array $attributes = []): DOMElement
    {
        $element = $parent->ownerDocument->createElementNS(self::W, 'w:' . $name);
        foreach ($attributes as $key => $value) $element->setAttributeNS(self::W, 'w:' . $key, $value);
        $parent->appendChild($element);
        return $element;
    }

    private function adjacentElement(DOMElement $element, bool $forward): ?DOMElement
    {
        for ($node = $forward ? $element->nextSibling : $element->previousSibling;
             $node; $node = $forward ? $node->nextSibling : $node->previousSibling) {
            if ($node instanceof DOMElement) return $node;
        }
        return null;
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
