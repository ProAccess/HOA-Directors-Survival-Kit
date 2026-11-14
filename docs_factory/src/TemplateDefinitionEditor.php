<?php
declare(strict_types=1);

namespace HOAKit;

final class TemplateDefinitionEditor
{
    public function describe(string $directory, array $yaml): array
    {
        $loaded = (new TemplateSettings())->load($directory, $yaml);
        $definition = $loaded['definition'] ?? [
            'version' => 1, 'id' => 'publication_settings', 'title' => 'Publication settings',
            'description' => 'Assumptions for this publication.', 'inputs' => [],
            'fields' => [['id' => 'example_amount', 'label' => 'Example amount', 'type' => 'number', 'default_value' => 100]],
            'tables' => [], 'checks' => [],
            'sections' => [['id' => 'assumptions', 'label' => 'Assumptions', 'fields' => ['example_amount']]],
        ];
        return [
            'definition' => $definition, 'file' => $loaded['file'] ?? TemplateSettings::DEFAULT_FILE,
            'revision' => $loaded['revision'] ?? '', 'exists' => $loaded !== null,
        ];
    }

    public function validate(array $definition, ?array $before, array $profile): array
    {
        (new TemplateSettingsPreview())->validateDefinition($definition);
        if (strlen(json_encode($definition, JSON_THROW_ON_ERROR)) > 100000) {
            throw new \InvalidArgumentException('Settings definition exceeds 100 KB.');
        }
        if ($before !== null) {
            if ($definition['id'] !== $before['id']) {
                throw new \InvalidArgumentException('An existing definition identifier cannot be renamed.');
            }
            // Stable identifiers may be referenced in templates, not only in this definition.
            // Deferred: rename/removal requires dependency-impact review, explicit confirmation,
            // and migration of saved values and template references; keep these guards until then.
            foreach (['fields', 'tables'] as $group) {
                $current = array_column($definition[$group] ?? [], null, 'id');
                foreach ($before[$group] as $item) {
                    if (!isset($current[$item['id']])) {
                        throw new \InvalidArgumentException('Existing identifiers cannot be removed or renamed: ' . $item['id']);
                    }
                    if ($group === 'fields' && $current[$item['id']]['type'] !== $item['type']) {
                        throw new \InvalidArgumentException('Existing field types cannot be changed: ' . $item['id']);
                    }
                    if ($group === 'tables') {
                        foreach (['rows', 'columns'] as $part) {
                            if (array_diff(array_column($item[$part], 'id'), array_column($current[$item['id']][$part] ?? [], 'id'))) {
                                throw new \InvalidArgumentException('Existing table row/column identifiers cannot be removed or renamed.');
                            }
                            $columns = array_column($current[$item['id']]['columns'], null, 'id');
                            foreach ($item['columns'] as $column) {
                                if (($columns[$column['id']]['type'] ?? null) !== $column['type']) {
                                    throw new \InvalidArgumentException('Existing table column types cannot be changed.');
                                }
                            }
                        }
                    }
                }
            }
            if (array_diff(array_keys($before['inputs']), array_keys($definition['inputs'] ?? []))) {
                throw new \InvalidArgumentException('Existing profile input identifiers cannot be removed or renamed.');
            }
            foreach ($before['inputs'] as $id => $input) {
                if ($definition['inputs'][$id]['type'] !== $input['type']) {
                    throw new \InvalidArgumentException('Existing profile input types cannot be changed.');
                }
            }
        }
        $engine = new TemplateSettingsPreview();
        $engine->evaluate($definition, [], [], true);
        return $engine->evaluate($definition, $profile, [], true);
    }

    public function validatePublications(string $directory, string $file, array $definition, array $profile): void
    {
        foreach (glob($directory . '/*_YAML.yaml') ?: [] as $yamlPath) {
            if (is_link($yamlPath)) throw new \InvalidArgumentException('Publication YAML cannot be a symbolic link.');
            $yaml = TemplateSettings::readYaml($yamlPath);
            if (($yaml['template_settings']['definition'] ?? TemplateSettings::DEFAULT_FILE) !== $file) continue;
            if (isset($yaml['template_settings']['definition_id']) && $yaml['template_settings']['definition_id'] !== $definition['id']) {
                throw new \InvalidArgumentException('Definition identifier does not match ' . basename($yamlPath));
            }
            try {
                $draft = (new TemplateSettings())->values($definition, $yaml);
                (new TemplateSettingsPreview())->evaluate($definition, $profile, $draft, true);
            } catch (\Throwable $error) {
                throw new \InvalidArgumentException(basename($yamlPath) . ': ' . $error->getMessage(), 0, $error);
            }
        }
    }

    public function save(string $directory, string $yamlPath, array $definition, string $revision, array $profile, ?string $expectedFile = null): array
    {
        return TemplateSettings::withRevisionLock($yamlPath, null, function () use ($directory, $yamlPath, $definition, $revision, $profile, $expectedFile) {
            $current = $this->describe($directory, TemplateSettings::readYaml($yamlPath));
            if (!hash_equals($current['revision'], $revision) || ($expectedFile !== null && $expectedFile !== $current['file'])) {
                throw new \RuntimeException('The definition changed in another window. Reopen the definition editor.');
            }
            $this->validate($definition, $current['exists'] ? $current['definition'] : null, $profile);
            $this->validatePublications($directory, $current['file'], $definition, $profile);
            $path = $directory . '/' . $current['file'];
            $definition['inputs'] = (object)$definition['inputs'];
            $text = json_encode($definition, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
            if (strlen($text) > 100000) throw new \InvalidArgumentException('Formatted settings definition exceeds 100 KB.');
            if ($current['exists']) {
                $old = file_get_contents($path);
                if ($old === false) throw new \RuntimeException('Cannot back up the definition.');
                TemplateSettings::atomicWrite($path . '.previous', $old);
            }
            TemplateSettings::atomicWrite($path, $text);
            return ['revision' => hash('sha256', $text), 'file' => $current['file']];
        });
    }

    public function previous(string $directory, array $yaml): array
    {
        $current = $this->describe($directory, $yaml);
        $path = $directory . '/' . $current['file'] . '.previous';
        if (!is_file($path) || is_link($path) || filesize($path) > 100000) {
            throw new \InvalidArgumentException('No previous definition is available.');
        }
        $definition = json_decode(file_get_contents($path), true, 32, JSON_THROW_ON_ERROR);
        (new TemplateSettingsPreview())->validateDefinition($definition);
        return $definition;
    }
}
