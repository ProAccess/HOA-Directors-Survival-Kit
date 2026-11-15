<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

use HOAKit\ProfileDefinitionEditor;
use HOAKit\ProfileDefinitionStore;

if (($argv[1] ?? '') === '--worker') {
    $draft = json_decode(file_get_contents($argv[2]), false, 64, JSON_THROW_ON_ERROR);
    $draft->section->name->label = $argv[4];
    try {
        (new ProfileDefinitionEditor())->save($argv[2], $draft, $argv[3]);
        echo 'saved';
    } catch (InvalidArgumentException $error) {
        if (!str_contains($error->getMessage(), 'changed')) throw $error;
        echo 'conflict';
    }
    exit;
}

function assertProfileEditor(bool $ok, string $message): void
{
    if (!$ok) throw new RuntimeException($message);
}
function rejectedProfileEditor(callable $run, string $message): void
{
    try {
        $run();
    } catch (InvalidArgumentException $error) {
        assertProfileEditor(str_contains($error->getMessage(), $message), $error->getMessage());
        return;
    }
    throw new RuntimeException("Expected rejection: $message");
}

$directory = sys_get_temp_dir() . '/hoa-profile-editor-' . bin2hex(random_bytes(8));
if (!mkdir($directory, 0700)) throw new RuntimeException('Cannot create fixture.');
$path = $directory . '/formfields.json';
try {
    $initial = '{"setup":{"assn_ID":{"type":"text","placeholder":"ID"}},"section":{"name":{"type":"text","label":"Original","hlpMsg":"Hello {name}","options":{},"unknown":[]},"new_field":{"type":"text"},"check":{"type":"checkbox","options":{"one":true,"two":false}},"section_appearance":{"border":"preserved","section_hue":90}}}';
    file_put_contents($path, $initial);
    $revision = hash('sha256', $initial);
    $editor = new ProfileDefinitionEditor();
    $draft = json_decode($initial, false, 64, JSON_THROW_ON_ERROR);
    $draft->section->name->label = 'Changed';
    $draft->section->name->width = '22ch';
    $draft->section->name->label_align = 'right';
    $draft->section->section_hue = 240;
    $draft->section->section_appearance->section_hue = 0;
    $draft->section->check->type = 'checkbox_h';
    $nameField = $draft->section->name;
    unset($draft->section->name);
    $draft->section->name = $nameField;
    $result = $editor->save($path, $draft, $revision);
    $saved = file_get_contents($path);
    assertProfileEditor(array_keys(get_object_vars(json_decode($saved)->section)) === ['name', 'new_field', 'check', 'section_appearance', 'section_hue'], 'Save must preserve server field ordering.');
    assertProfileEditor(json_decode($saved)->section->check->type === 'checkbox_h' &&
        json_decode($saved)->section->check->options->one === true &&
        json_decode($saved)->section->check->options->two === false, 'Layout save must preserve option values.');
    assertProfileEditor(json_decode($saved)->section->section_hue === 240, 'Save must persist section hue.');
    assertProfileEditor(json_decode($saved)->section->section_appearance->section_hue === 0 &&
        json_decode($saved)->section->section_appearance->border === 'preserved', 'Save must persist appearance hue and preserve other settings.');
    assertProfileEditor($result['revision'] === hash('sha256', $saved), 'Save revision must describe written bytes.');
    $backups = $editor->backups($path);
    assertProfileEditor(count($backups) === 1 && file_get_contents($directory . '/' . $backups[0]['id']) === $initial, 'Save must back up exact bytes.');
    rejectedProfileEditor(fn() => $editor->save($path, $draft, $revision), 'changed');
    assertProfileEditor(file_get_contents($path) === $saved, 'Stale save must not write.');
    $bad = json_decode($saved, false, 64, JSON_THROW_ON_ERROR);
    $bad->setup->assn_ID->placeholder = 'Changed';
    rejectedProfileEditor(fn() => $editor->save($path, $bad, $result['revision']), 'setup');
    $bad = json_decode($saved, false, 64, JSON_THROW_ON_ERROR);
    $bad->section->name->default_value = 'bad';
    rejectedProfileEditor(fn() => $editor->save($path, $bad, $result['revision']), 'default_value');
    $bad = json_decode($saved, false, 64, JSON_THROW_ON_ERROR);
    $bad->section->name->hlpMsg = '{unknown_field}';
    rejectedProfileEditor(fn() => $editor->save($path, $bad, $result['revision']), 'Unknown help value');
    rejectedProfileEditor(fn() => $editor->save($path, json_decode($saved), $result['revision']), 'no changes');

    ProfileDefinitionStore::update($path, static function (string $content): string {
        $data = json_decode($content, false, 64, JSON_THROW_ON_ERROR);
        $data->section->name->options = (object)['new_option' => true];
        $data->section->name->placeholder = 'Added later';
        $data->section->added = (object)['type' => 'text', 'label' => 'New field'];
        return json_encode($data, JSON_THROW_ON_ERROR);
    });
    $current = file_get_contents($path);
    $currentRevision = hash('sha256', $current);
    $recovery = $editor->recovery($path, $backups[0]['id'], $currentRevision);
    assertProfileEditor($recovery['definition']->section->name->label === 'Original', 'Recovery must restore old text.');
    assertProfileEditor(!property_exists($recovery['definition']->section->name, 'placeholder'), 'Recovery must preserve absent text properties.');
    assertProfileEditor($recovery['definition']->section->name->options->new_option === true, 'Recovery must preserve newer options.');
    assertProfileEditor($recovery['definition']->section->name->width === '22ch' &&
        $recovery['definition']->section->name->label_align === 'right', 'Text recovery must preserve current field appearance.');
    assertProfileEditor($recovery['definition']->section->section_hue === 240, 'Text recovery must preserve current section hue.');
    assertProfileEditor($recovery['definition']->section->section_appearance->section_hue === 0, 'Text recovery must preserve appearance hue.');
    assertProfileEditor($recovery['definition']->section->added->label === 'New field', 'Recovery must preserve newer fields.');
    assertProfileEditor(count($recovery['skipped']) === 2 &&
        str_contains(implode(' ', $recovery['skipped']), 'section.added') &&
        str_contains(implode(' ', $recovery['skipped']), 'section.check'),
        'Recovery must report new fields and changed checkbox layouts.');
    assertProfileEditor(file_get_contents($path) === $current, 'Recovery must not write.');
    rejectedProfileEditor(fn() => $editor->recovery($path, '../formfields.json', $currentRevision), 'unavailable');
    rejectedProfileEditor(fn() => $editor->recovery($path, $backups[0]['id'], $revision), 'changed');
    $editor->save($path, $recovery['definition'], $currentRevision);
    $restored = json_decode(file_get_contents($path), false, 64, JSON_THROW_ON_ERROR);
    assertProfileEditor($restored->section->name->label === 'Original' && $restored->section->name->options->new_option === true, 'Reviewed recovery must retain newer data.');
    unset($restored->section->section_appearance->section_hue);
    $editor->save($path, $restored, hash_file('sha256', $path));
    $removed = json_decode(file_get_contents($path), false, 64, JSON_THROW_ON_ERROR);
    assertProfileEditor(!property_exists($removed->section->section_appearance, 'section_hue') &&
        $removed->section->section_appearance->border === 'preserved', 'Removing appearance hue must preserve its object and other settings.');
    $concurrentRevision = hash_file('sha256', $path);
    $workers = [];
    foreach (['First', 'Second'] as $label) {
        $process = proc_open([PHP_BINARY, __FILE__, '--worker', $path, $concurrentRevision, $label],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($process)) throw new RuntimeException('Cannot start concurrent save worker.');
        $workers[] = [$process, $pipes];
    }
    $outcomes = [];
    foreach ($workers as [$process, $pipes]) {
        $outcomes[] = stream_get_contents($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        assertProfileEditor(proc_close($process) === 0, "Concurrent worker failed: $errors");
    }
    sort($outcomes);
    assertProfileEditor($outcomes === ['conflict', 'saved'], 'Only one concurrent save with a revision may succeed.');
    echo "PASS profile save, protections, exact backup, stale writes and draft recovery\n";
} finally {
    foreach (glob($directory . '/*') as $file) unlink($file);
    rmdir($directory);
}
