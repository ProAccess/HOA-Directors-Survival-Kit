<?php

namespace HOAKit;

use RuntimeException;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

final class CoverPages
{
    public static function readBack(array $sections): ?array
    {
        if (!array_filter($sections, static fn(string $section): bool =>
            str_contains($section, 'cover_back_enabled'))) return null;
        $metadata = [];
        foreach ($sections as $section) {
            // Companion YAML files are saved as delimited blocks (---, then a closing --- or ...).
            // The closing marker would otherwise start a second YAML document, which the parser rejects.
            $section = preg_replace('/\A(?:\xEF\xBB\xBF)?---[ \t]*\r?\n/', '', $section, 1);
            $section = preg_replace('/\r?\n(?:---|\.\.\.)[ \t]*\s*\z/', "\n", $section, 1);
            try {
                $parsed = Yaml::parse($section, Yaml::PARSE_CUSTOM_TAGS);
            } catch (ParseException $error) {
                throw new RuntimeException('Cannot read publication cover settings: ' . $error->getMessage(), 0, $error);
            }
            if ($parsed !== null && !is_array($parsed)) {
                throw new RuntimeException('Publication YAML must contain a metadata object.');
            }
            // Front matter takes precedence, including explicit false and empty lists.
            $metadata += $parsed ?? [];
        }
        $enabled = $metadata['cover_back_enabled'] ?? false;
        if (!is_bool($enabled)) throw new RuntimeException('Include cover back must be true or false.');
        if (!$enabled || ($metadata['cover_enabled'] ?? true) === false) return null;
        $pages = $metadata['cover_pages'] ?? [];
        if (!is_array($pages) || !array_is_list($pages)) {
            throw new RuntimeException('Cover pages must be an ordered list.');
        }
        $ids = [];
        $back = null;
        foreach ($pages as $page) {
            $id = is_array($page) ? ($page['id'] ?? null) : null;
            if (!is_string($id) || $id === '' || isset($ids[$id])) {
                throw new RuntimeException('Each supplemental cover page must have a unique ID.');
            }
            $ids[$id] = true;
            if ($id === 'back') $back = $page;
        }
        if (!$back || !is_string($back['output_svg'] ?? null) || $back['output_svg'] === '') {
            throw new RuntimeException('The enabled cover back has no saved artwork. Open Publication Properties and save it again.');
        }
        return $back;
    }

    private static function qpdf(): string
    {
        foreach (['/opt/homebrew/bin/qpdf', '/usr/local/bin/qpdf', '/usr/bin/qpdf'] as $path) {
            if (is_executable($path)) return $path;
        }
        $path = trim((string) shell_exec('command -v qpdf 2>/dev/null'));
        if ($path !== '' && is_executable($path)) return $path;
        throw new RuntimeException('Two-page cover publishing requires qpdf on the server.');
    }

    private static function run(array $arguments): string
    {
        $stderr = tmpfile();
        if ($stderr === false) throw new RuntimeException('Cannot capture cover assembly diagnostics.');
        try {
            $process = proc_open(array_merge([self::qpdf()], $arguments),
                [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => $stderr], $pipes);
            if (!is_resource($process)) throw new RuntimeException('Cannot start qpdf for cover assembly.');
            fclose($pipes[0]);
            $output = stream_get_contents($pipes[1]);
            fclose($pipes[1]);
            $status = proc_close($process);
            if ($status !== 0) {
                rewind($stderr);
                error_log('[cover_pages] qpdf exit ' . $status . ': ' . stream_get_contents($stderr));
                throw new RuntimeException('Cover PDF inspection or assembly failed (qpdf exit ' . $status . '). Check the saved cover assets.');
            }
            return $output;
        } finally {
            fclose($stderr);
        }
    }

    private static function pageBox(string $path): array
    {
        $json = json_decode(self::run(['--json=2', '--json-key=pages', '--json-key=qpdf', $path]), true);
        if (!is_array($json)) throw new RuntimeException('Cannot read qpdf cover inspection results.');
        if (count($json['pages'] ?? []) !== 1) {
            throw new RuntimeException('Each cover graphic must contain exactly one PDF page.');
        }
        $objects = $json['qpdf'][1] ?? [];
        $reference = $json['pages'][0]['object'];
        $properties = [];
        $seen = [];
        while (is_string($reference) && !isset($seen[$reference])) {
            $seen[$reference] = true;
            $object = $objects['obj:' . $reference]['value'] ?? null;
            if (!is_array($object)) throw new RuntimeException('Cannot inspect the cover PDF page dimensions.');
            $properties += $object;
            $reference = $object['/Parent'] ?? null;
        }
        if ((int) ($properties['/Rotate'] ?? 0) !== 0 || ($properties['/UserUnit'] ?? 1) != 1) {
            throw new RuntimeException('Cover graphics require valid, unrotated PDF pages at their original physical size.');
        }
        $coordinates = [];
        foreach (['/MediaBox', '/CropBox'] as $name) {
            $box = $properties[$name] ?? $properties['/MediaBox'] ?? null;
            if (is_string($box)) $box = $objects['obj:' . $box]['value'] ?? null;
            if (!is_array($box) || count($box) !== 4 || count(array_filter($box, 'is_numeric')) !== 4
                || ($box[2] - $box[0]) <= 0 || ($box[3] - $box[1]) <= 0) {
                throw new RuntimeException('Cannot inspect the cover PDF page dimensions.');
            }
            $coordinates = array_merge($coordinates, array_map('floatval', $box));
        }
        return $coordinates;
    }

    /**
     * Deletes cover-back output sets in a publication's cover folder that no publication YAML file refers to.
     * Each changed back save writes a new cover-back-<uuid> set, keeping the previous one valid until the YAML
     * records the new set. Called when publication properties are saved and when their dialog closes, so sets from
     * abandoned or superseded edits do not accumulate. A tab still editing the same publication recovers: its Save
     * Publication Properties regenerates missing back files. Returns the deleted file names.
     */
    public static function pruneUnusedBackOutputs(string $publicationDir): array
    {
        $coverDir = rtrim($publicationDir, '/') . '/cover';
        if (!is_dir($coverDir)) return [];
        $yamlFiles = array_merge(glob($publicationDir . '/*.yaml') ?: [], glob($publicationDir . '/*_YAML.txt') ?: []);
        // Without the publication's YAML there is no way to know which set is in use; delete nothing.
        if (!$yamlFiles) return [];
        $references = '';
        foreach ($yamlFiles as $yamlFile) {
            $text = @file_get_contents($yamlFile);
            // An unreadable publication file could hold the only reference; delete nothing.
            if ($text === false) return [];
            $references .= $text;
        }
        $deleted = [];
        foreach (scandir($coverDir) ?: [] as $name) {
            if (!preg_match('/^(cover-back-[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12})\.(?:svg|pdf|png|jpe?g)$/i', $name, $match)) continue;
            $path = $coverDir . '/' . $name;
            if (str_contains($references, $match[1]) || !is_file($path)) continue;
            if (@unlink($path)) $deleted[] = $name;
        }
        return $deleted;
    }

    public static function assemble(string $front, string $back, ?string $body, string $output): void
    {
        $frontBox = self::pageBox($front);
        $backBox = self::pageBox($back);
        foreach ($frontBox as $index => $coordinate) {
            if (abs($coordinate - $backBox[$index]) > 0.5) {
                throw new RuntimeException('Front and back graphics must have the same physical page size. Select matching templates; artwork is not stretched automatically.');
            }
        }
        $temporary = tempnam(dirname($output), '.cover_pages_');
        if ($temporary === false) throw new RuntimeException('Cannot stage the two-page cover PDF.');
        try {
            $arguments = [$body ?? $front, '--pages', $front, '1', $back, '1'];
            $expectedPages = 2;
            if ($body !== null) {
                $bodyPages = trim(self::run(['--show-npages', $body]));
                if (!ctype_digit($bodyPages) || (int) $bodyPages < 1) throw new RuntimeException('The rendered document PDF has no pages.');
                $expectedPages += (int) $bodyPages;
                $arguments[] = $body;
                $arguments[] = '1-z';
            }
            self::run(array_merge($arguments, ['--', $temporary]));
            if ((int) trim(self::run(['--show-npages', $temporary])) !== $expectedPages) {
                throw new RuntimeException('The assembled PDF has an unexpected page count.');
            }
            if (!rename($temporary, $output)) throw new RuntimeException('Cannot replace the published PDF. Check folder permissions.');
        } finally {
            if (is_file($temporary)) unlink($temporary);
        }
    }
}
