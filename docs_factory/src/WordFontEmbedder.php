<?php

namespace HOAKit;

use DOMDocument;
use DOMElement;
use DOMXPath;
use RuntimeException;
use ZipArchive;

/** Adds one licensed TrueType face to an open Word package. */
final class WordFontEmbedder
{
    private const W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
    private const R = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    private const REL = 'http://schemas.openxmlformats.org/package/2006/relationships';
    private const CT = 'http://schemas.openxmlformats.org/package/2006/content-types';

    /**
     * The caller must discard the working-copy archive if this method fails.
     * Complete fonts must not be marked as subsets, so Word can use them for editing.
     */
    public function embed(
        ZipArchive $zip,
        string $family,
        string $face,
        string $fontFile,
        string $licenseFile,
        bool $subset = false,
        string $partPrefix = 'hoa-font',
        string $relationshipPrefix = 'rIdHOAFont'
    ): void {
        $this->embedMany($zip, [[
            'family' => $family,
            'face' => $face,
            'fontFile' => $fontFile,
            'licenseFile' => $licenseFile,
            'subset' => $subset,
            'partPrefix' => $partPrefix,
            'relationshipPrefix' => $relationshipPrefix,
        ]]);
    }

    /**
     * @param list<array{family: string, face: string, fontFile: string, licenseFile: string,
     *     subset?: bool, partPrefix?: string, relationshipPrefix?: string}> $fonts
     */
    public function embedMany(ZipArchive $zip, array $fonts): void
    {
        if ($fonts === []) throw new RuntimeException('No Word fonts were supplied for embedding.');
        $fontTable = $this->loadXml($zip, 'word/fontTable.xml');
        $contentTypes = $this->loadXml($zip, '[Content_Types].xml');
        $relsPath = 'word/_rels/fontTable.xml.rels';
        $relsContent = $zip->getFromName($relsPath);
        $rels = $relsContent === false
            ? $this->parseXml('<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="' . self::REL . '"/>', $relsPath)
            : $this->parseXml($relsContent, $relsPath);
        $fx = new DOMXPath($fontTable);
        $fx->registerNamespace('w', self::W);
        $rx = new DOMXPath($rels);
        $rx->registerNamespace('p', self::REL);
        $used = [];
        foreach ($rx->query('/p:Relationships/p:Relationship') as $relationship) {
            $used[$relationship->getAttribute('Id')] = true;
        }
        $cx = new DOMXPath($contentTypes);
        $cx->registerNamespace('ct', self::CT);
        $nodes = $cx->query('/ct:Types/ct:Default[translate(@Extension,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")="odttf"]');
        $type = 'application/vnd.openxmlformats-officedocument.obfuscatedFont';
        if ($nodes->length > 1 || ($nodes->length === 1 && $nodes->item(0)->getAttribute('ContentType') !== $type)) {
            throw new RuntimeException('Conflicting Word content type for .odttf files.');
        }
        if ($nodes->length === 0) {
            $node = $contentTypes->createElementNS(self::CT, 'Default');
            $node->setAttribute('Extension', 'odttf');
            $node->setAttribute('ContentType', $type);
            $contentTypes->documentElement->appendChild($node);
        }
        foreach ($fonts as $settings) {
            $this->appendFont($zip, $fontTable, $contentTypes, $rels, $fx, $used, $settings);
        }
        foreach ([
            'word/fontTable.xml' => $fontTable->saveXML(),
            $relsPath => $rels->saveXML(),
            '[Content_Types].xml' => $contentTypes->saveXML(),
        ] as $path => $content) {
            if ($content === false || !$zip->addFromString($path, $content)) {
                throw new RuntimeException("Cannot write Word package part '$path'.");
            }
        }
    }

    /**
     * @param array<string, bool> $used
     * @param array{family: string, face: string, fontFile: string, licenseFile: string,
     *     subset?: bool, partPrefix?: string, relationshipPrefix?: string} $settings
     */
    private function appendFont(
        ZipArchive $zip,
        DOMDocument $fontTable,
        DOMDocument $contentTypes,
        DOMDocument $rels,
        DOMXPath $fx,
        array &$used,
        array $settings
    ): void {
        $family = $settings['family'];
        $face = $settings['face'];
        $fontFile = $settings['fontFile'];
        $licenseFile = $settings['licenseFile'];
        $subset = $settings['subset'] ?? false;
        $partPrefix = $settings['partPrefix'] ?? 'hoa-font';
        $relationshipPrefix = $settings['relationshipPrefix'] ?? 'rIdHOAFont';
        if ($family === '' || !in_array($face, ['Regular', 'Bold', 'Italic', 'BoldItalic'], true)
            || !preg_match('/^[a-z0-9-]+$/D', $partPrefix)
            || !preg_match('/^[A-Za-z][A-Za-z0-9]*$/D', $relationshipPrefix)) {
            throw new RuntimeException('Invalid Word embedded font settings.');
        }
        if (!is_readable($fontFile) || !is_readable($licenseFile)) {
            throw new RuntimeException("The font or its license could not be read for '$family'.");
        }
        $font = file_get_contents($fontFile);
        $license = file_get_contents($licenseFile);
        if ($font === false || strlen($font) < 32 || $license === false || $license === '') {
            throw new RuntimeException("The font or its license could not be read for '$family'.");
        }
        $entry = null;
        foreach ($fx->query('/w:fonts/w:font') as $candidate) {
            if ($candidate instanceof DOMElement && $candidate->getAttributeNS(self::W, 'name') === $family) {
                if ($entry !== null) throw new RuntimeException("Duplicate Word font entries for '$family'.");
                $entry = $candidate;
            }
        }
        if (!$entry instanceof DOMElement) {
            $entry = $fontTable->createElementNS(self::W, 'w:font');
            $entry->setAttributeNS(self::W, 'w:name', $family);
            $fontTable->documentElement->appendChild($entry);
        }
        if ($fx->query('w:embed' . $face, $entry)->length !== 0) {
            throw new RuntimeException("The Word document already contains an embedded $family $face font.");
        }

        $key = random_bytes(16);
        $key[6] = chr((ord($key[6]) & 0x0f) | 0x40);
        $key[8] = chr((ord($key[8]) & 0x3f) | 0x80);
        $hex = strtoupper(bin2hex($key));
        $guid = sprintf('{%s-%s-%s-%s-%s}', substr($hex, 0, 8), substr($hex, 8, 4),
            substr($hex, 12, 4), substr($hex, 16, 4), substr($hex, 20, 12));
        $obfuscation = strrev($key);
        for ($i = 0; $i < 32; $i++) $font[$i] = $font[$i] ^ $obfuscation[$i % 16];

        $id = $relationshipPrefix;
        for ($i = 1; isset($used[$id]); $i++) $id = $relationshipPrefix . $i;
        $used[$id] = true;
        $fontPath = 'word/fonts/' . $partPrefix . '-' . strtolower($hex) . '.odttf';
        $licensePath = 'word/fonts/' . $partPrefix . '-' . strtolower($hex) . '-OFL.txt';
        if ($zip->locateName($fontPath) !== false || $zip->locateName($licensePath) !== false) {
            throw new RuntimeException('Cannot create unique names for the embedded Word font.');
        }
        $relationship = $rels->createElementNS(self::REL, 'Relationship');
        $relationship->setAttribute('Id', $id);
        $relationship->setAttribute('Type', self::R . '/font');
        $relationship->setAttribute('Target', substr($fontPath, strlen('word/')));
        $rels->documentElement->appendChild($relationship);

        $embed = $fontTable->createElementNS(self::W, 'w:embed' . $face);
        $order = array_flip(['embedRegular', 'embedBold', 'embedItalic', 'embedBoldItalic']);
        $before = null;
        foreach ($entry->childNodes as $child) {
            if ($child instanceof DOMElement && $child->namespaceURI === self::W
                && isset($order[$child->localName]) && $order[$child->localName] > $order['embed' . $face]) {
                $before = $child;
                break;
            }
        }
        $entry->insertBefore($embed, $before);
        $embed->setAttributeNS(self::R, 'r:id', $id);
        $embed->setAttributeNS(self::W, 'w:fontKey', $guid);
        if ($subset) $embed->setAttributeNS(self::W, 'w:subsetted', '1');

        $licenseType = $contentTypes->createElementNS(self::CT, 'Override');
        $licenseType->setAttribute('PartName', '/' . $licensePath);
        $licenseType->setAttribute('ContentType', 'text/plain');
        $contentTypes->documentElement->appendChild($licenseType);
        foreach ([
            $fontPath => $font,
            $licensePath => $license,
        ] as $path => $content) {
            if ($content === false || !$zip->addFromString($path, $content)) {
                throw new RuntimeException("Cannot write Word package part '$path'.");
            }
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
