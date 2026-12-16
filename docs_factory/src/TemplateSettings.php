<?php
declare(strict_types=1);

namespace HOAKit;

use Symfony\Component\Yaml\Yaml;

final class TemplateSettings
{
    public const DEFAULT_FILE = 'template-settings.json';

    public static function usesSettings(string $yamlPath, string $incoming): bool
    {
        if (is_file(dirname($yamlPath) . '/' . self::DEFAULT_FILE)) return true;
        $existing = is_file($yamlPath) ? file_get_contents($yamlPath) : '';
        if ($existing === false) throw new \RuntimeException('Cannot read publication settings.');
        return str_contains($incoming, 'template_settings') || str_contains($existing, 'template_settings');
    }

    public static function readYaml(string $path): array
    {
        $text = file_get_contents($path);
        if ($text === false) throw new \RuntimeException('Cannot read publication settings.');
        return self::parseYaml($text);
    }

    public static function parseYaml(string $text): array
    {
        $data = Yaml::parse(preg_replace('/^---[ \t]*\r?\n|\r?\n---[ \t]*$/', '', trim($text)), Yaml::PARSE_CUSTOM_TAGS);
        if (!is_array($data) || array_is_list($data)) {
            throw new \InvalidArgumentException('Publication YAML must contain a metadata object.');
        }
        return $data;
    }

    public static function workspaceYaml(string $base, string $relative, bool $mustExist = true): string
    {
        $relative = preg_replace('#^(?:templates|documents)/#', '', $relative);
        $root = realpath($base);
        if ($relative === '' || str_starts_with($relative, '/') || str_contains($relative, '\\') ||
            in_array('..', explode('/', $relative), true) || !str_ends_with($relative, '_YAML.yaml')) {
            throw new \InvalidArgumentException('Invalid publication YAML path.');
        }
        $candidate = rtrim($base, '/') . '/' . $relative;
        $path = realpath($candidate);
        if (!$path && !$mustExist && is_dir(dirname($candidate))) {
            $path = realpath(dirname($candidate)) . '/' . basename($candidate);
        }
        if (!$root || !$path || !str_starts_with($path, $root . '/') || ($mustExist && !is_file($path))) {
            throw new \InvalidArgumentException('Publication YAML is outside the current workspace or unavailable.');
        }
        return $path;
    }

    public function load(string $directory, array $yaml): ?array
    {
        $hasSaved = array_key_exists('template_settings', $yaml);
        $saved = $yaml['template_settings'] ?? null;
        if ($hasSaved && (!is_array($saved) || ($saved['version'] ?? null) !== 1)) {
            throw new \InvalidArgumentException('Unsupported template settings version.');
        }
        if ($hasSaved && !is_string($saved['definition'] ?? null)) {
            throw new \InvalidArgumentException('Saved settings require a definition filename.');
        }
        $file = $saved['definition'] ?? self::DEFAULT_FILE;
        if (!is_string($file) || !preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.-]*\.json$/D', $file)) {
            throw new \InvalidArgumentException('Invalid template settings definition filename.');
        }
        $path = $directory . '/' . $file;
        if (!file_exists($path) && !$hasSaved) return null;
        $root = realpath($directory);
        $real = realpath($path);
        if (!$root || !$real || dirname($real) !== $root || is_link($path) ||
            !is_file($real) || filesize($real) > 100000) {
            throw new \InvalidArgumentException('Missing, invalid, or oversized template settings definition: ' . $file);
        }
        $text = file_get_contents($real);
        if ($text === false) throw new \RuntimeException('Cannot read template settings definition.');
        $definition = json_decode($text, true, 32, JSON_THROW_ON_ERROR);
        if (!is_array($definition)) throw new \InvalidArgumentException('Settings definition must be an object.');
        (new TemplateSettingsPreview())->validateDefinition($definition);
        if ($hasSaved && ($saved['definition_id'] ?? null) !== $definition['id']) {
            throw new \InvalidArgumentException('Saved settings belong to a different definition.');
        }
        return ['definition' => $definition, 'file' => $file, 'revision' => hash('sha256', $text)];
    }

    public function values(array $definition, array $yaml): array
    {
        $values = [];
        $legacy = $definition['legacy'] ?? [];
        $read = static function (array $data, string $path): mixed {
            foreach (explode('.', $path) as $key) {
                if (!is_array($data) || !array_key_exists($key, $data)) return null;
                $data = $data[$key];
            }
            return $data;
        };
        if (isset($legacy['enabled_path']) && $read($yaml, $legacy['enabled_path']) === true) {
            foreach ($legacy['fields'] ?? [] as $id => $path) {
                $value = $read($yaml, $path);
                $values[$id] = $value ?? 0;
            }
            $defaults = array_column($definition['fields'], 'default_value', 'id');
            foreach ($legacy['fallback_groups'] ?? [] as $group) {
                $total = 0;
                foreach ($group as $id) {
                    $value = $values[$id] ?? $defaults[$id] ?? null;
                    if (!is_numeric($value)) throw new \InvalidArgumentException("Invalid legacy settings value: $id.");
                    $total += (float)$value;
                }
                if ($total <= 0) {
                    foreach ($group as $id) $values[$id] = $defaults[$id];
                }
            }
        }
        if (array_key_exists('template_settings', $yaml)) {
            $saved = $yaml['template_settings'];
            if (!is_array($saved) || !is_array($saved['values'] ?? null)) {
                throw new \InvalidArgumentException('Saved template settings require a values object.');
            }
            $values = array_replace($values, $saved['values']);
        }
        // Preserve the effective split of older relative-weight settings.
        $defaults = array_column($definition['fields'], 'default_value', 'id');
        foreach ($definition['percentage_pairs'] ?? [] as [$first, $second]) {
            $a = $values[$first] ?? $defaults[$first];
            $b = $values[$second] ?? $defaults[$second];
            if (is_numeric($a) && is_numeric($b) && $a >= 0 && $a <= 100 && $b >= 0 && $b <= 100 &&
                $a + $b > 0 && abs($a + $b - 100) > 0.00000001) {
                $values[$first] = (float)$a / ($a + $b) * 100;
                $values[$second] = 100 - $values[$first];
            }
        }
        return $values;
    }

    public function resolve(string $directory, array $yaml, array $profile): ?array
    {
        $loaded = $this->load($directory, $yaml);
        if ($loaded === null) return null;
        $draft = $this->values($loaded['definition'], $yaml);
        $result = (new TemplateSettingsPreview())->evaluate($loaded['definition'], $profile, $draft);
        return $loaded + $result + ['draft' => $draft];
    }

    public function validateSave(string $directory, array $before, array $after, array $profile, bool $author): ?array
    {
        if (!$author && (
            ($before['template_settings'] ?? null) !== ($after['template_settings'] ?? null) ||
            ($before['special_author_overrides'] ?? null) !== ($after['special_author_overrides'] ?? null))) {
            throw new \InvalidArgumentException('Only authors can change template-specific settings.');
        }
        if (($before['template_settings'] ?? null) !== ($after['template_settings'] ?? null) &&
            isset($after['template_settings'])) {
            $loaded = $this->load($directory, $after);
            (new TemplateSettingsPreview())->evaluate($loaded['definition'], $profile, $after['template_settings']['values'] ?? [], true);
        }
        return $this->resolve($directory, $after, $profile);
    }

    public function saveValidated(string $yamlPath, string $content, array $profile, bool $author,
        ?string $yamlRevision, ?string $definitionRevision, callable $commit): mixed
    {
        return self::withRevisionLock($yamlPath, $yamlRevision, function () use (
            $yamlPath, $content, $profile, $author, $definitionRevision, $yamlRevision, $commit
        ) {
            $before = self::readYaml($yamlPath);
            $after = self::parseYaml($content);
            if (($before['template_settings'] ?? null) !== ($after['template_settings'] ?? null) &&
                (!$yamlRevision || !$definitionRevision)) {
                throw new \RuntimeException('Reopen Publication Properties before changing template settings.');
            }
            $resolved = $this->validateSave(dirname($yamlPath), $before, $after, $profile, $author);
            if ($definitionRevision !== null && (!$resolved || !hash_equals($resolved['revision'], $definitionRevision))) {
                throw new \RuntimeException('The settings definition changed. Reopen Publication Properties before saving.');
            }
            if ($resolved !== null && hash_file('sha256', dirname($yamlPath) . '/' . $resolved['file']) !== $resolved['revision']) {
                throw new \RuntimeException('The settings definition changed during validation. Reopen Publication Properties before saving.');
            }
            return $commit();
        });
    }

    public function packageDefinitions(string $directory, array $manifest): array
    {
        $files = [];
        foreach ($manifest['publications'] as $publication) {
            $yamlFile = $publication['yaml_file'] ?? derivePublicationYamlFilename($publication['entry_file']);
            $yaml = self::readYaml($directory . '/' . $yamlFile);
            $resolved = $this->resolve($directory, $yaml, []);
            if ($resolved !== null) $files[$resolved['file']] = true;
        }
        return array_keys($files);
    }

    public static function withRevisionLock(string $yamlPath, ?string $expected, callable $save): mixed
    {
        $lock = fopen(dirname($yamlPath) . '/.template-settings.lock', 'c');
        if ($lock === false) throw new \RuntimeException('Cannot lock publication settings.');
        try {
            if (!flock($lock, LOCK_EX)) throw new \RuntimeException('Cannot lock publication settings.');
            if ($expected !== null && (!is_file($yamlPath) || !hash_equals(hash_file('sha256', $yamlPath), $expected))) {
                throw new \RuntimeException('Publication properties changed in another window. Reopen the dialog before saving.');
            }
            return $save();
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    public static function atomicWrite(string $path, string $content): void
    {
        $temporary = tempnam(dirname($path), '.settings-');
        if ($temporary === false) throw new \RuntimeException('Cannot stage publication settings.');
        try {
            if (file_put_contents($temporary, $content) !== strlen($content) ||
                !chmod($temporary, is_file($path) ? fileperms($path) & 0777 : 0666 & ~umask()) ||
                !rename($temporary, $path)) {
                throw new \RuntimeException('Cannot save publication settings.');
            }
        } finally {
            if (is_file($temporary)) unlink($temporary);
        }
    }
}
