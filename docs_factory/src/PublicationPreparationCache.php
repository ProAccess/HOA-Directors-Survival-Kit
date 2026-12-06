<?php

namespace HOAKit;

use RuntimeException;
use Symfony\Component\Yaml\Yaml;
use Symfony\Component\Yaml\Tag\TaggedValue;

final class PublicationPreparationCache
{
    private const VERSION = 1;

    public function __construct(private string $directory)
    {
    }

    public static function directoryForStorageRoot(string $storageRoot): string
    {
        $root = realpath($storageRoot);
        if ($root === false) {
            throw new RuntimeException('Publication storage root does not exist: ' . $storageRoot);
        }
        return sys_get_temp_dir() . '/hoakit-publication-preparation-' . hash('sha256', $root);
    }

    public static function fingerprint(array $roots, array $context): string
    {
        $inputs = ['version' => self::VERSION, 'context' => $context, 'files' => []];
        foreach ($roots as $label => $root) {
            $path = rtrim($root['path'], '/');
            if (!file_exists($path)) {
                $inputs['files'][$label] = 'missing';
                continue;
            }
            $walk = static function (string $directory, string $relative = '') use (&$walk, &$inputs, $label, $root): void {
                $names = scandir($directory);
                if ($names === false) {
                    throw new RuntimeException('Cannot read preparation dependencies: ' . $directory);
                }
                foreach ($names as $name) {
                    if ($name[0] === '.' || in_array($name, ['cache', 'examples', 'reports', 'report_history', 'node_modules', 'vendor'], true)) {
                        continue;
                    }
                    $file = $directory . '/' . $name;
                    $relativeFile = $relative . $name;
                    if (is_link($file)) {
                        throw new RuntimeException('Symbolic-link preparation dependency is not supported: ' . $file);
                    }
                    if (is_dir($file)) {
                        if (preg_match('/(?:_files|_cache)$/i', $name)) {
                            continue;
                        }
                        $walk($file, $relativeFile . '/');
                    } elseif (self::isDependency($relativeFile, $root['kind'])) {
                        $inputs['files'][$label . '/' . $relativeFile] = self::hashDependency($file);
                    }
                }
            };
            if (is_dir($path)) {
                $walk($path);
            } else {
                $inputs['files'][$label] = self::hashDependency($path);
            }
        }
        return hash('sha256', self::encodeCanonical($inputs));
    }

    private static function isDependency(string $relative, string $kind): bool
    {
        $name = basename($relative);
        if ($name === '.template-settings.lock' || str_starts_with($name, '.settings-')) {
            return false;
        }
        if ($kind === 'templates' && preg_match('/^(?:Customized_|palette_|html_dependencies_|docx_(?:cover|svg)_|cover_pages_)/i', $name)) {
            return false;
        }
        if (in_array($kind, ['templates', 'document'], true)
            && preg_match('/^temp_hoakit_[a-f0-9]{32}_/i', $name)) {
            return false;
        }
        if (preg_match('/(?:\.analysis|\.validation|\.validated)\.json$/i', $name)) {
            return false;
        }
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if ($kind === 'code') {
            return in_array($ext, ['php', 'js', 'json', 'r', 'lua', 'yaml', 'yml', 'txt'], true);
        }
        if (in_array($ext, ['rmd', 'html', 'log', 'tex', 'aux', 'out', 'toc', 'zip'], true)) {
            return false;
        }
        // Rendered publications are not inputs; PDF/Word assets in subfolders are.
        $entryDepth = $kind === 'templates' ? 1 : 0;
        if (in_array($kind, ['templates', 'document'], true) && in_array($ext, ['pdf', 'docx'], true) && substr_count($relative, '/') <= $entryDepth) {
            return false;
        }
        return true;
    }

    private static function hashDependency(string $path): string
    {
        $content = file_get_contents($path);
        if ($content === false) {
            throw new RuntimeException('Cannot read preparation dependency: ' . $path);
        }
        if (preg_match('/_YAML\.(?:yaml|yml|txt)$/i', $path)) {
            return self::yamlFingerprint($content);
        }
        return hash('sha256', $content);
    }

    public static function yamlFingerprint(string $content): string
    {
        $yaml = Yaml::parse(preg_replace('/^---[ \t]*\r?\n|\r?\n---[ \t]*$/', '', trim($content)), Yaml::PARSE_CUSTOM_TAGS);
        if (!is_array($yaml)) {
            throw new RuntimeException('Publication YAML must contain a metadata object.');
        }
        unset($yaml['preferred_format'], $yaml['available_formats']);
        return hash('sha256', self::encodeCanonical($yaml));
    }

    private static function encodeCanonical(array $value): string
    {
        $sort = static function (array $items) use (&$sort): array {
            if (!array_is_list($items)) {
                ksort($items);
            }
            foreach ($items as &$item) {
                if ($item instanceof TaggedValue) {
                    $item = ['tag' => $item->getTag(), 'value' => $item->getValue()];
                }
                if (is_array($item)) {
                    $item = $sort($item);
                }
            }
            return $items;
        };
        return json_encode($sort($value), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }

    private function path(string $slot): string
    {
        return $this->directory . '/' . hash('sha256', $slot) . '.json';
    }

    public function read(string $slot, string $fingerprint): ?string
    {
        $path = $this->path($slot);
        if (!is_file($path)) {
            return null;
        }
        $record = json_decode($this->readFile($path), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($record) || !isset($record['fingerprint'], $record['content'], $record['content_hash'])) {
            throw new RuntimeException('Invalid prepared-publication cache record: ' . $path);
        }
        if (!is_string($record['fingerprint']) || !is_string($record['content_hash']) ||
            !is_string($record['content']) || !hash_equals($record['content_hash'], hash('sha256', $record['content']))) {
            throw new RuntimeException('Prepared-publication cache failed its integrity check: ' . $path);
        }
        return hash_equals($record['fingerprint'], $fingerprint) ? $record['content'] : null;
    }

    public function write(string $slot, string $fingerprint, string $content): void
    {
        if (trim($content) === '') {
            throw new RuntimeException('Cannot cache an empty prepared publication.');
        }
        $record = ['fingerprint' => $fingerprint, 'content' => $content,
            'content_hash' => hash('sha256', $content), 'prepared_at' => date(DATE_ATOM)];
        self::writeAtomically($this->path($slot), json_encode($record, JSON_THROW_ON_ERROR));
    }

    public static function writeAtomically(string $path, string $content): void
    {
        $directory = dirname($path);
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Cannot create preparation directory: ' . $directory);
        }
        $temp = tempnam($directory, '.preparation-');
        if ($temp === false) {
            throw new RuntimeException('Cannot stage prepared publication: ' . $path);
        }
        try {
            if (file_put_contents($temp, $content) !== strlen($content) || !chmod($temp, 0600) || !rename($temp, $path)) {
                throw new RuntimeException('Cannot save prepared publication: ' . $path);
            }
        } finally {
            if (is_file($temp) && !unlink($temp)) {
                error_log('Cannot remove preparation staging file: ' . $temp);
            }
        }
    }

    private function readFile(string $path): string
    {
        $content = file_get_contents($path);
        if ($content === false) {
            throw new RuntimeException('Cannot read prepared publication: ' . $path);
        }
        return $content;
    }
}
