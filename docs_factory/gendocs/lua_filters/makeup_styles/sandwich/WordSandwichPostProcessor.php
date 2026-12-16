<?php

namespace HOAKit\MakeupStyles\sandwich;

use DOMDocument;
use DOMElement;
use DOMXPath;
use HOAKit\WordRunSizeResolver;
use JsonException;
use RuntimeException;
use ZipArchive;

final class WordSandwichPostProcessor
{
    private const W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
    private const TABLE_CAPTION = 'HOA sandwich paragraph';

    private string $style;
    private float $border;
    private float $topPadding;
    private float $bottomPadding;

    public function __construct(string $catalogPath)
    {
        $json = file_get_contents($catalogPath);
        if ($json === false) throw new RuntimeException('Cannot read the Markdown style catalog.');
        try {
            $catalog = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $error) {
            throw new RuntimeException('The Markdown style catalog is invalid JSON.', 0, $error);
        }
        $style = is_array($catalog) ? ($catalog['sandwich'] ?? null) : null;
        if (!is_array($style) || !is_string($style['word_style'] ?? null)
            || !preg_match('/^[A-Za-z0-9_-]+$/D', $style['word_style'])
            || !is_numeric($style['border_em'] ?? null)
            || $style['border_em'] <= 0 || $style['border_em'] > 1
            || !is_numeric($style['word_top_padding_em'] ?? null)
            || !is_numeric($style['word_bottom_padding_em'] ?? null)
            || $style['word_top_padding_em'] <= 0 || $style['word_top_padding_em'] > 1
            || $style['word_bottom_padding_em'] <= 0 || $style['word_bottom_padding_em'] > 1) {
            throw new RuntimeException('The sandwich Word style settings are invalid.');
        }
        $this->style = $style['word_style'];
        $this->border = (float)$style['border_em'];
        $this->topPadding = (float)$style['word_top_padding_em'];
        $this->bottomPadding = (float)$style['word_bottom_padding_em'];
    }

    public function validateReference(string $path): void
    {
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) throw new RuntimeException('Cannot open the Word reference template.');
        try {
            $styles = $zip->getFromName('word/styles.xml');
            if ($styles === false) throw new RuntimeException('The Word reference template has no styles.');
            $this->requireStyle($this->xml($styles, 'word/styles.xml'));
        } finally {
            $zip->close();
        }
    }

    /** Processes a private working copy and replaces the output only on success. */
    public function process(string $path, ?string $referencePath = null): int
    {
        $source = new ZipArchive();
        if ($source->open($path) !== true) throw new RuntimeException('Cannot open Word output for paragraph styling.');
        try {
            $parts = [];
            foreach (['word/document.xml', 'word/footnotes.xml', 'word/endnotes.xml', 'word/comments.xml'] as $name) {
                $data = $source->getFromName($name);
                if ($name === 'word/document.xml' && $data === false) throw new RuntimeException('Word output has no document.xml.');
                if ($data !== false) $parts[$name] = $data;
            }
            $hasStyle = false;
            $pattern = '/<(?:[A-Za-z_][\w.-]*:)?pStyle\b[^>]*\b(?:[A-Za-z_][\w.-]*:)?val\s*=\s*(["\'])'
                . preg_quote($this->style, '/') . '\1/s';
            foreach ($parts as $data) {
                if (preg_match($pattern, $data)) {
                    $hasStyle = true;
                    break;
                }
            }
            if (!$hasStyle) return 0;
            $styles = $source->getFromName('word/styles.xml');
            if ($styles === false) throw new RuntimeException('Word output has no styles.xml.');
        } finally {
            $source->close();
        }
        $stylesDoc = $this->xml($styles, 'word/styles.xml');
        $resolver = new WordRunSizeResolver($stylesDoc);
        $updated = [];
        $count = 0;
        foreach ($parts as $name => $data) {
            $document = $this->xml($data, $name);
            $partCount = $this->processPart($document, $resolver);
            if ($partCount > 0) {
                $this->requireStyle($stylesDoc);
                $serialized = $document->saveXML();
                if ($serialized === false) throw new RuntimeException("Cannot serialize Word package part '$name'.");
                $updated[$name] = $serialized;
                $count += $partCount;
            }
        }
        if ($count === 0) return 0;
        if ($referencePath === null) {
            throw new RuntimeException('A Word reference template is required for the sandwich paragraph style.');
        }
        $this->validateReference($referencePath);
        $temporary = tempnam(dirname($path), '.hoa-style-');
        if ($temporary === false) throw new RuntimeException('Cannot create a temporary Word output.');
        try {
            if (!copy($path, $temporary)) throw new RuntimeException('Cannot copy the Word output for paragraph styling.');
            $zip = new ZipArchive();
            if ($zip->open($temporary) !== true) throw new RuntimeException('Cannot open the temporary Word output.');
            try {
                foreach ($updated as $name => $data) {
                    if (!$zip->addFromString($name, $data)) throw new RuntimeException("Cannot update Word package part '$name'.");
                }
                if (!$zip->close()) throw new RuntimeException('Cannot save Word paragraph styling.');
            } catch (\Throwable $error) {
                $zip->close();
                throw $error;
            }
            clearstatcache(true, $path);
            $permissions = fileperms($path);
            if ($permissions === false || !chmod($temporary, $permissions & 0777)) {
                throw new RuntimeException('Cannot preserve Word output permissions during paragraph styling.');
            }
            if (!rename($temporary, $path)) throw new RuntimeException('Cannot replace the published Word document.');
            return $count;
        } finally {
            if (file_exists($temporary) && !unlink($temporary)) {
                error_log("Cannot remove temporary Word style file: $temporary");
            }
        }
    }

    private function processPart(DOMDocument $document, WordRunSizeResolver $resolver): int
    {
        $xp = new DOMXPath($document);
        $xp->registerNamespace('w', self::W);
        $paragraphs = [];
        foreach ($xp->query('//w:p[w:pPr/w:pStyle[@w:val="' . $this->style . '"]]') as $paragraph) {
            if ($paragraph instanceof DOMElement) $paragraphs[] = $paragraph;
        }
        $count = 0;
        foreach ($paragraphs as $paragraph) {
            $cell = $paragraph->parentNode;
            if ($cell instanceof DOMElement && $cell->namespaceURI === self::W && $cell->localName === 'tc') {
                $table = $cell->parentNode?->parentNode;
                if ($table instanceof DOMElement
                    && $xp->query('w:tblPr/w:tblCaption[@w:val="' . self::TABLE_CAPTION . '"]', $table)->length > 0) {
                    continue;
                }
            }
            $size = 0;
            foreach ($xp->query('.//w:r', $paragraph) as $run) {
                if ($run instanceof DOMElement) $size = max($size, $resolver->resolve($run));
            }
            if ($size === 0) throw new RuntimeException('Cannot determine the font size of a sandwich paragraph.');
            $parent = $paragraph->parentNode;
            if (!$parent instanceof DOMElement || $parent->namespaceURI !== self::W
                || !in_array($parent->localName, ['body', 'tc', 'footnote', 'endnote', 'comment'], true)) {
                throw new RuntimeException('A sandwich paragraph is in an unsupported Word context.');
            }
            $properties = $xp->query('w:pPr', $paragraph)->item(0);
            if (!$properties instanceof DOMElement) throw new RuntimeException('A sandwich paragraph has no properties.');
            $spacing = $xp->query('w:spacing', $properties)->item(0);
            if (!$spacing instanceof DOMElement) {
                $spacing = $document->createElementNS(self::W, 'w:spacing');
                $before = $xp->query('w:ind | w:contextualSpacing | w:jc | w:rPr | w:sectPr', $properties)->item(0);
                $properties->insertBefore($spacing, $before);
            }
            $spacing->setAttributeNS(self::W, 'w:before', '0');
            $spacing->setAttributeNS(self::W, 'w:after', '0');
            $spacing->setAttributeNS(self::W, 'w:beforeAutospacing', '0');
            $spacing->setAttributeNS(self::W, 'w:afterAutospacing', '0');
            $color = $xp->evaluate('string(w:rPr/w:color/@w:val)', $properties);
            $table = $this->table($document, $size, $color !== '' ? $color : 'auto');
            $cell = $xp->query('w:tr/w:tc', $table)->item(0);
            if (!$cell instanceof DOMElement) throw new RuntimeException('Cannot create the sandwich table cell.');
            $previous = $this->adjacentElement($paragraph, false);
            $next = $this->adjacentElement($paragraph, true);
            $parent->replaceChild($table, $paragraph);
            $cell->appendChild($paragraph);
            if ($previous instanceof DOMElement && $previous->namespaceURI === self::W && $previous->localName === 'tbl') {
                $parent->insertBefore($this->separator($document), $table);
            }
            if ($next instanceof DOMElement && $next->namespaceURI === self::W && $next->localName === 'tbl') {
                $parent->insertBefore($this->separator($document), $next);
            } elseif ($parent->localName === 'tc' && !$next) {
                $parent->appendChild($this->separator($document));
            }
            $count++;
        }
        return $count;
    }

    private function table(DOMDocument $doc, int $halfPoints, string $color): DOMElement
    {
        $table = $doc->createElementNS(self::W, 'w:tbl');
        $properties = $this->element($table, 'tblPr');
        $this->element($properties, 'tblW', ['w' => '0', 'type' => 'auto']);
        $this->element($properties, 'jc', ['val' => 'center']);
        $borders = $this->element($properties, 'tblBorders');
        $borderSize = max(2, min(96, (int)round($halfPoints * 4 * $this->border)));
        foreach (['top', 'bottom'] as $side) {
            $this->element($borders, $side, ['val' => 'single', 'sz' => (string)$borderSize, 'color' => $color]);
        }
        $this->element($properties, 'tblLayout', ['type' => 'autofit']);
        $margins = $this->element($properties, 'tblCellMar');
        foreach (['top' => $this->topPadding, 'left' => 0, 'bottom' => $this->bottomPadding, 'right' => 0] as $side => $factor) {
            $this->element($margins, $side, ['w' => (string)round($halfPoints * 10 * $factor), 'type' => 'dxa']);
        }
        $this->element($properties, 'tblCaption', ['val' => self::TABLE_CAPTION]);
        $grid = $this->element($table, 'tblGrid');
        $this->element($grid, 'gridCol', ['w' => '0']);
        $row = $this->element($table, 'tr');
        $cell = $this->element($row, 'tc');
        $cellProperties = $this->element($cell, 'tcPr');
        $this->element($cellProperties, 'tcW', ['w' => '0', 'type' => 'auto']);
        return $table;
    }

    private function separator(DOMDocument $doc): DOMElement
    {
        $paragraph = $doc->createElementNS(self::W, 'w:p');
        $properties = $this->element($paragraph, 'pPr');
        $this->element($properties, 'spacing', ['before' => '0', 'after' => '0', 'line' => '20', 'lineRule' => 'exact']);
        $run = $this->element($paragraph, 'r');
        $runProperties = $this->element($run, 'rPr');
        $this->element($runProperties, 'sz', ['val' => '2']);
        return $paragraph;
    }

    private function element(DOMElement $parent, string $name, array $attributes = []): DOMElement
    {
        $element = $parent->ownerDocument->createElementNS(self::W, 'w:' . $name);
        foreach ($attributes as $key => $value) $element->setAttributeNS(self::W, 'w:' . $key, $value);
        $parent->appendChild($element);
        return $element;
    }

    private function adjacentElement(DOMElement $node, bool $next): ?DOMElement
    {
        $sibling = $next ? $node->nextSibling : $node->previousSibling;
        while ($sibling && !$sibling instanceof DOMElement) $sibling = $next ? $sibling->nextSibling : $sibling->previousSibling;
        return $sibling instanceof DOMElement ? $sibling : null;
    }

    private function requireStyle(DOMDocument $styles): void
    {
        $xp = new DOMXPath($styles);
        $xp->registerNamespace('w', self::W);
        if ($xp->query('/w:styles/w:style[@w:type="paragraph" and @w:styleId="' . $this->style . '"]')->length !== 1) {
            throw new RuntimeException("The selected Word reference template does not define the '{$this->style}' paragraph style.");
        }
    }

    private function xml(string $data, string $name): DOMDocument
    {
        $document = new DOMDocument();
        if (!$document->loadXML($data, LIBXML_NONET)) throw new RuntimeException("Invalid XML in '$name'.");
        return $document;
    }
}
