<?php

namespace HOAKit;

use DOMDocument;
use DOMElement;
use DOMXPath;
use RuntimeException;
use ZipArchive;

/** Embeds the licensed inline-symbol font in a generated Word document. */
final class WordSymbolFontEmbedder
{
    private const W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
    private const R = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    private const REL = 'http://schemas.openxmlformats.org/package/2006/relationships';
    private const CT = 'http://schemas.openxmlformats.org/package/2006/content-types';
    private const FONT_NAME = 'HOA Inline Symbols';

    public function __construct(private string $fontFile, private string $licenseFile)
    {
    }

    /**
     * Adds the font to an open working-copy archive. The caller must discard
     * that copy if an exception occurs or the archive cannot be closed.
     */
    public function embed(ZipArchive $zip): void
    {
        if (!is_readable($this->fontFile) || !is_readable($this->licenseFile)) {
            throw new RuntimeException('The bundled symbol font or its license could not be read.');
        }
        $font = file_get_contents($this->fontFile);
        $license = file_get_contents($this->licenseFile);
        if ($font === false || strlen($font) < 32 || $license === false || $license === '') {
            throw new RuntimeException('The bundled symbol font or its license could not be read.');
        }
        $fontTable = $this->loadXml($zip, 'word/fontTable.xml');
        $contentTypes = $this->loadXml($zip, '[Content_Types].xml');
        $relsPath = 'word/_rels/fontTable.xml.rels';
        $relsContent = $zip->getFromName($relsPath);
        $rels = $relsContent === false
            ? $this->parseXml('<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="' . self::REL . '"/>', $relsPath)
            : $this->parseXml($relsContent, $relsPath);
        $fx = new DOMXPath($fontTable);
        $fx->registerNamespace('w', self::W);
        $entries = $fx->query('/w:fonts/w:font[@w:name="' . self::FONT_NAME . '"]');
        if ($entries->length > 1) {
            throw new RuntimeException('The Word font table contains duplicate symbol font entries.');
        }
        $entry = $entries->item(0);
        if (!$entry instanceof DOMElement) {
            $entry = $fontTable->createElementNS(self::W, 'w:font');
            $entry->setAttributeNS(self::W, 'w:name', self::FONT_NAME);
            $fontTable->documentElement->appendChild($entry);
        }
        $existing = $fx->query('w:embedRegular', $entry);
        if ($existing->length !== 0) {
            throw new RuntimeException('The Word document already contains an embedded HOA Inline Symbols font.');
        }

        $key = random_bytes(16);
        $key[6] = chr((ord($key[6]) & 0x0f) | 0x40);
        $key[8] = chr((ord($key[8]) & 0x3f) | 0x80);
        $hex = strtoupper(bin2hex($key));
        $guid = sprintf('{%s-%s-%s-%s-%s}', substr($hex, 0, 8), substr($hex, 8, 4),
            substr($hex, 12, 4), substr($hex, 16, 4), substr($hex, 20, 12));
        $obfuscation = strrev($key);
        for ($i = 0; $i < 32; $i++) {
            $font[$i] = $font[$i] ^ $obfuscation[$i % 16];
        }

        $rx = new DOMXPath($rels);
        $rx->registerNamespace('p', self::REL);
        $used = [];
        foreach ($rx->query('/p:Relationships/p:Relationship') as $relationship) {
            $used[$relationship->getAttribute('Id')] = true;
        }
        $id = 'rIdHOASymbolFont';
        for ($i = 1; isset($used[$id]); $i++) {
            $id = 'rIdHOASymbolFont' . $i;
        }
        $fontPath = 'word/fonts/hoa-symbol-' . strtolower($hex) . '.odttf';
        $licensePath = 'word/fonts/hoa-symbol-' . strtolower($hex) . '-OFL.txt';
        if ($zip->locateName($fontPath) !== false || $zip->locateName($licensePath) !== false) {
            throw new RuntimeException('Cannot create unique names for the embedded symbol font.');
        }
        $relationship = $rels->createElementNS(self::REL, 'Relationship');
        $relationship->setAttribute('Id', $id);
        $relationship->setAttribute('Type', self::R . '/font');
        $relationship->setAttribute('Target', substr($fontPath, strlen('word/')));
        $rels->documentElement->appendChild($relationship);

        $embed = $fontTable->createElementNS(self::W, 'w:embedRegular');
        $entry->appendChild($embed);
        $embed->setAttributeNS(self::R, 'r:id', $id);
        $embed->setAttributeNS(self::W, 'w:fontKey', $guid);
        $embed->setAttributeNS(self::W, 'w:subsetted', '1');

        $cx = new DOMXPath($contentTypes);
        $cx->registerNamespace('ct', self::CT);
        $this->ensureContentType($contentTypes, $cx, 'odttf', 'application/vnd.openxmlformats-officedocument.obfuscatedFont');
        $licenseType = $contentTypes->createElementNS(self::CT, 'Override');
        $licenseType->setAttribute('PartName', '/' . $licensePath);
        $licenseType->setAttribute('ContentType', 'text/plain');
        $contentTypes->documentElement->appendChild($licenseType);
        foreach ([
            $fontPath => $font,
            $licensePath => $license,
            'word/fontTable.xml' => $fontTable->saveXML(),
            $relsPath => $rels->saveXML(),
            '[Content_Types].xml' => $contentTypes->saveXML(),
        ] as $path => $content) {
            if ($content === false || !$zip->addFromString($path, $content)) {
                throw new RuntimeException("Cannot write Word package part '$path'.");
            }
        }
    }

    private function ensureContentType(DOMDocument $doc, DOMXPath $xp, string $extension, string $type): void
    {
        $nodes = $xp->query('/ct:Types/ct:Default[translate(@Extension,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")="' . $extension . '"]');
        if ($nodes->length > 1 || ($nodes->length === 1 && $nodes->item(0)->getAttribute('ContentType') !== $type)) {
            throw new RuntimeException("Conflicting Word content type for .$extension files.");
        }
        if ($nodes->length === 0) {
            $node = $doc->createElementNS(self::CT, 'Default');
            $node->setAttribute('Extension', $extension);
            $node->setAttribute('ContentType', $type);
            $doc->documentElement->appendChild($node);
        }
    }

    private function loadXml(ZipArchive $zip, string $path): DOMDocument
    {
        $content = $zip->getFromName($path);
        if ($content === false) throw new RuntimeException("Missing Word package part '$path'.");
        return $this->parseXml($content, $path);
    }

    private function parseXml(string $content, string $path): DOMDocument
    {
        $doc = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        try {
            if (!$doc->loadXML($content, LIBXML_NONET) || !$doc->documentElement) {
                throw new RuntimeException("Invalid Word package XML in '$path'.");
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        return $doc;
    }
}
