<?php

namespace HOAKit\MakeupStyles\dropcap;

use RuntimeException;

/**
 * Reads the outline metrics needed to size a Word drop-cap initial.
 */
final class WordTrueTypeMetrics
{
    private string $data;
    /** @var array<string, array{offset: int, length: int}> */
    private array $tables = [];
    private int $cmap;
    private int $cmapFormat;
    private int $glyphCount;
    private int $metricCount;
    private int $locaFormat;

    public readonly int $unitsPerEm;
    public readonly int $ascent;
    public readonly int $descent;
    public readonly int $lineGap;
    public readonly int $capHeight;

    public function __construct(string $path)
    {
        if (!is_readable($path)) throw new RuntimeException("Cannot read the drop-cap font '$path'.");
        $data = file_get_contents($path);
        if ($data === false) throw new RuntimeException("Cannot read the drop-cap font '$path'.");
        $this->data = $data;
        if ($this->bytes(0, 4) !== "\x00\x01\x00\x00") {
            throw new RuntimeException('The drop-cap font must be a static TrueType outline font.');
        }
        $count = $this->u16(4);
        for ($i = 0; $i < $count; $i++) {
            $record = 12 + $i * 16;
            $tag = $this->bytes($record, 4);
            $offset = $this->u32($record + 8);
            $length = $this->u32($record + 12);
            $this->bytes($offset, $length);
            if (isset($this->tables[$tag])) throw new RuntimeException("Duplicate TrueType table '$tag'.");
            $this->tables[$tag] = ['offset' => $offset, 'length' => $length];
        }
        $head = $this->table('head', 54);
        $hhea = $this->table('hhea', 36);
        $maxp = $this->table('maxp', 6);
        $os2 = $this->table('OS/2', 90);
        $this->unitsPerEm = $this->u16($head + 18);
        $this->locaFormat = $this->s16($head + 50);
        $this->ascent = $this->s16($hhea + 4);
        $this->descent = $this->s16($hhea + 6);
        $this->lineGap = $this->s16($hhea + 8);
        $this->metricCount = $this->u16($hhea + 34);
        $this->glyphCount = $this->u16($maxp + 4);
        if ($this->u16($os2) < 2) throw new RuntimeException('The drop-cap font does not define a cap height.');
        $this->capHeight = $this->s16($os2 + 88);
        if ($this->unitsPerEm === 0 || !in_array($this->locaFormat, [0, 1], true)
            || $this->glyphCount === 0 || $this->metricCount === 0 || $this->metricCount > $this->glyphCount
            || $this->capHeight <= 0) {
            throw new RuntimeException('The drop-cap font has invalid metrics.');
        }
        $this->table('loca', ($this->glyphCount + 1) * ($this->locaFormat === 0 ? 2 : 4));
        $this->table('hmtx', $this->metricCount * 4 + ($this->glyphCount - $this->metricCount) * 2);
        $this->table('glyf', 0);
        $this->selectCmap();
    }

    /** @return array{advance: int, xMin: int, yMin: int, xMax: int, yMax: int} */
    public function glyph(int $codepoint): array
    {
        if ($codepoint < 0 || $codepoint > 0x10ffff || ($codepoint >= 0xd800 && $codepoint <= 0xdfff)) {
            throw new RuntimeException('Invalid Unicode code point for a Word drop cap.');
        }
        $glyph = $this->glyphIndex($codepoint);
        if ($glyph === 0 || $glyph >= $this->glyphCount) {
            throw new RuntimeException(sprintf('The drop-cap font does not contain U+%04X.', $codepoint));
        }
        $loca = $this->tables['loca']['offset'];
        $start = $this->locaFormat === 0 ? 2 * $this->u16($loca + 2 * $glyph) : $this->u32($loca + 4 * $glyph);
        $end = $this->locaFormat === 0 ? 2 * $this->u16($loca + 2 * ($glyph + 1)) : $this->u32($loca + 4 * ($glyph + 1));
        $table = $this->tables['glyf'];
        if ($end < $start || $end > $table['length'] || $end - $start < 10) {
            throw new RuntimeException(sprintf('The drop-cap font has no outline for U+%04X.', $codepoint));
        }
        $offset = $table['offset'] + $start;
        $advance = $this->u16($this->tables['hmtx']['offset'] + min($glyph, $this->metricCount - 1) * 4);
        $result = ['advance' => $advance];
        foreach (['xMin', 'yMin', 'xMax', 'yMax'] as $i => $key) {
            $result[$key] = $this->s16($offset + 2 + 2 * $i);
        }
        if ($result['xMax'] < $result['xMin'] || $result['yMax'] <= $result['yMin']) {
            throw new RuntimeException(sprintf('The drop-cap font has invalid bounds for U+%04X.', $codepoint));
        }
        return $result;
    }

    private function selectCmap(): void
    {
        $cmap = $this->table('cmap', 4);
        $length = $this->tables['cmap']['length'];
        $count = $this->u16($cmap + 2);
        if (4 + 8 * $count > $length) throw new RuntimeException('The drop-cap font has an invalid character map.');
        $best = null;
        for ($i = 0; $i < $count; $i++) {
            $record = $cmap + 4 + $i * 8;
            $platform = $this->u16($record);
            $encoding = $this->u16($record + 2);
            $relative = $this->u32($record + 4);
            if ($relative + 2 > $length) throw new RuntimeException('The drop-cap font has an invalid character map.');
            $offset = $cmap + $relative;
            $format = $this->u16($offset);
            $rank = match (true) {
                $format === 12 && $platform === 3 && $encoding === 10 => 4,
                $format === 12 && $platform === 0 => 3,
                $format === 4 && $platform === 3 && $encoding === 1 => 2,
                $format === 4 && $platform === 0 => 1,
                default => 0,
            };
            if ($rank === 0 || ($best !== null && $rank <= $best['rank'])) continue;
            $subLength = $format === 12 ? $this->u32($offset + 4) : $this->u16($offset + 2);
            if ($subLength < ($format === 12 ? 16 : 16) || $relative + $subLength > $length) {
                throw new RuntimeException('The drop-cap font has an invalid character map.');
            }
            $best = ['rank' => $rank, 'offset' => $offset, 'format' => $format, 'length' => $subLength];
        }
        if ($best === null) throw new RuntimeException('The drop-cap font has no supported Unicode character map.');
        $this->cmap = $best['offset'];
        $this->cmapFormat = $best['format'];
        $this->cmapEnd = $best['offset'] + $best['length'];
    }

    private int $cmapEnd;

    private function glyphIndex(int $codepoint): int
    {
        $p = $this->cmap;
        if ($this->cmapFormat === 12) {
            $count = $this->u32($p + 12);
            if ($count > intdiv($this->cmapEnd - $p - 16, 12)) {
                throw new RuntimeException('The drop-cap font has an invalid character map.');
            }
            $lo = 0;
            $hi = $count - 1;
            while ($lo <= $hi) {
                $mid = intdiv($lo + $hi, 2);
                $group = $p + 16 + 12 * $mid;
                $first = $this->u32($group);
                $last = $this->u32($group + 4);
                if ($codepoint < $first) $hi = $mid - 1;
                elseif ($codepoint > $last) $lo = $mid + 1;
                else return $this->u32($group + 8) + $codepoint - $first;
            }
            return 0;
        }
        if ($codepoint > 0xffff) return 0;
        $segments = $this->u16($p + 6);
        if ($segments === 0 || $segments % 2 !== 0) throw new RuntimeException('Invalid TrueType character-map segments.');
        $segments = intdiv($segments, 2);
        $endCodes = $p + 14;
        $startCodes = $endCodes + 2 * $segments + 2;
        $deltas = $startCodes + 2 * $segments;
        $ranges = $deltas + 2 * $segments;
        if ($ranges + 2 * $segments > $this->cmapEnd) throw new RuntimeException('Invalid TrueType character-map segments.');
        for ($i = 0; $i < $segments; $i++) {
            $end = $this->u16($endCodes + 2 * $i);
            if ($codepoint > $end) continue;
            $start = $this->u16($startCodes + 2 * $i);
            if ($codepoint < $start) return 0;
            $delta = $this->s16($deltas + 2 * $i);
            $range = $this->u16($ranges + 2 * $i);
            if ($range === 0) return ($codepoint + $delta) & 0xffff;
            $address = $ranges + 2 * $i + $range + 2 * ($codepoint - $start);
            if ($address + 2 > $this->cmapEnd) throw new RuntimeException('Invalid TrueType character-map glyph offset.');
            $glyph = $this->u16($address);
            return $glyph === 0 ? 0 : ($glyph + $delta) & 0xffff;
        }
        return 0;
    }

    private function table(string $name, int $minLength): int
    {
        $table = $this->tables[$name] ?? null;
        if ($table === null || $table['length'] < $minLength) {
            throw new RuntimeException("The drop-cap font has a missing or invalid '$name' table.");
        }
        return $table['offset'];
    }

    private function bytes(int $offset, int $length): string
    {
        if ($offset < 0 || $length < 0 || $offset > strlen($this->data) - $length) {
            throw new RuntimeException('The drop-cap font is truncated.');
        }
        return substr($this->data, $offset, $length);
    }

    private function u16(int $offset): int
    {
        return unpack('n', $this->bytes($offset, 2))[1];
    }

    private function s16(int $offset): int
    {
        $value = $this->u16($offset);
        return $value >= 0x8000 ? $value - 0x10000 : $value;
    }

    private function u32(int $offset): int
    {
        return unpack('N', $this->bytes($offset, 4))[1];
    }
}
