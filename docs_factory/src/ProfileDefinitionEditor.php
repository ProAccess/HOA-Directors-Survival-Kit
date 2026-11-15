<?php
declare(strict_types=1);

namespace HOAKit;

use InvalidArgumentException;
use stdClass;

final class ProfileDefinitionEditor
{
    private const TEXT_PROPERTIES = ['label', 'placeholder', 'hlpMsg'];

    public function save(string $path, mixed $draft, string $revision): array
    {
        $newRevision = '';
        ProfileDefinitionStore::update($path, static function (string $original) use ($draft, $revision, &$newRevision): string {
            $review = (new ProfileDefinitionDraft())->validate($original, $draft, $revision);
            if ($review['changes'] === []) throw new InvalidArgumentException('There are no changes to save.');
            $definition = json_decode($original, false, 64, JSON_THROW_ON_ERROR);
            foreach ($review['changes'] as $change) {
                $section = $definition->{$change['section']};
                $field = $change['field'] === null ? $section : $section->{$change['field']};
                $property = $change['property'];
                if ($change['field'] === null && $property === 'section_appearance.section_hue') {
                    $field = $section->section_appearance;
                    $property = 'section_hue';
                }
                if ($change['afterPresent']) {
                    $field->$property = $change['after'];
                } else {
                    unset($field->$property);
                }
            }
            $json = json_encode($definition, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES |
                JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
            $json = preg_replace_callback('/^( +)/m', static fn($match) =>
                str_repeat(' ', intdiv(strlen($match[1]), 4) * 2), $json) . "\n";
            $newRevision = hash('sha256', $json);
            return $json;
        });
        return ['revision' => $newRevision];
    }

    public function backups(string $path): array
    {
        $result = [];
        foreach (glob($path . '.bak-*') ?: [] as $backup) {
            if (is_link($backup) || !is_file($backup)) continue;
            $name = basename($backup);
            if (!preg_match('/^' . preg_quote(basename($path), '/') . '\.bak-\d{8}-\d{6}(?:-[a-zA-Z0-9]+)?$/D', $name)) continue;
            $time = filemtime($backup);
            if ($time === false) throw new \RuntimeException('Cannot read backup metadata.');
            $result[] = ['id' => $name, 'modified' => $time];
        }
        usort($result, static fn($a, $b) => $b['modified'] <=> $a['modified'] ?: strcmp($b['id'], $a['id']));
        return $result;
    }

    public function recovery(string $path, string $id, string $revision): array
    {
        $allowed = array_column($this->backups($path), 'id');
        if (!in_array($id, $allowed, true)) throw new InvalidArgumentException('The selected profile backup is unavailable.');
        $backupPath = dirname($path) . '/' . $id;
        if (is_link($backupPath)) throw new InvalidArgumentException('The selected profile backup is unavailable.');
        $original = file_get_contents($path);
        $previous = file_get_contents($backupPath);
        if ($original === false || $previous === false) throw new \RuntimeException('Cannot read profile definition or backup.');
        if (!hash_equals(hash('sha256', $original), $revision)) {
            throw new InvalidArgumentException('The profile definition changed. Reopen the profile inspector.');
        }
        $draft = json_decode($original, false, 64, JSON_THROW_ON_ERROR);
        $backup = json_decode($previous, false, 64, JSON_THROW_ON_ERROR);
        if (!$draft instanceof stdClass || !$backup instanceof stdClass) throw new InvalidArgumentException('Invalid profile backup.');
        $skipped = [];
        foreach ($draft as $sectionId => $section) {
            if ($sectionId === 'setup' || !$section instanceof stdClass) continue;
            foreach ($section as $fieldId => $field) {
                if (!$field instanceof stdClass || !isset($field->type) || !is_string($field->type)) continue;
                $oldSection = $backup->$sectionId ?? null;
                $old = $oldSection instanceof stdClass ? ($oldSection->$fieldId ?? null) : null;
                if (!$old instanceof stdClass || !isset($old->type) || $old->type !== $field->type) {
                    $skipped[] = "$sectionId.$fieldId: absent from backup or field type changed.";
                    continue;
                }
                foreach (self::TEXT_PROPERTIES as $property) {
                    if (property_exists($old, $property) && is_string($old->$property) &&
                        (!property_exists($field, $property) || is_string($field->$property))) {
                        $field->$property = $old->$property;
                    } elseif (!property_exists($old, $property) && property_exists($field, $property) && is_string($field->$property)) {
                        unset($field->$property);
                    } elseif ((property_exists($old, $property) && !is_string($old->$property)) ||
                        (property_exists($field, $property) && !is_string($field->$property))) {
                        $skipped[] = "$sectionId.$fieldId.$property: non-text value retained.";
                    }
                }
            }
        }
        foreach ($backup as $sectionId => $section) {
            if ($sectionId === 'setup' || !$section instanceof stdClass) continue;
            $currentSection = $draft->$sectionId ?? null;
            foreach ($section as $fieldId => $field) {
                if ($field instanceof stdClass && isset($field->type) && is_string($field->type) &&
                    (!$currentSection instanceof stdClass || !property_exists($currentSection, $fieldId))) {
                    $skipped[] = "$sectionId.$fieldId: no longer exists in the current definition.";
                }
            }
        }
        $review = (new ProfileDefinitionDraft())->validate($original, $draft, $revision);
        return ['definition' => $draft, 'changes' => $review['changes'], 'skipped' => $skipped];
    }
}
