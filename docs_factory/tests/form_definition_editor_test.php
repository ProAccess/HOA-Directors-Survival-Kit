<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

use HOAKit\TemplateDefinitionEditor;
use HOAKit\TemplateSettings;
use Symfony\Component\Yaml\Yaml;

function definitionCheck(bool $ok, string $message): void
{
    if (!$ok) throw new RuntimeException($message);
    echo "PASS $message\n";
}
function definitionFails(callable $run, string $message): void
{
    try { $run(); } catch (Throwable $error) {
        definitionCheck(str_contains(strtolower($error->getMessage()), strtolower($message)), $error->getMessage());
        return;
    }
    throw new RuntimeException('Expected failure: ' . $message);
}
$directory = sys_get_temp_dir() . '/FormDefinitionTest_' . bin2hex(random_bytes(6));
mkdir($directory);
$yamlPath = $directory . '/Example_YAML.yaml';
$path = $directory . '/template-settings.json';
$editor = new TemplateDefinitionEditor();
try {
    file_put_contents($yamlPath, "title: Example\n");
    $initial = $editor->describe($directory, []);
    definitionCheck(!$initial['exists'] && $initial['revision'] === '', 'An unrelated template gets a new draft without writing files');
    definitionCheck(!is_file($path), 'Opening definition creation does not create a definition');
    $definition = $initial['definition'];
    $definition['unknown_future_property'] = ['preserve' => true];
    $definition['fields'][] = ['id' => 'double_amount', 'label' => 'Double amount', 'type' => 'number', 'expression' => 'example_amount * 2'];
    $definition['sections'][0]['fields'][] = 'double_amount';
    $definition['checks'][] = ['expression' => 'double_amount == example_amount * 2', 'message' => 'Amounts agree.'];
    $result = $editor->validate($definition, null, []);
    definitionCheck($result['values']['double_amount'] === 200.0, 'New calculated field and check use the shared evaluator');
    $saved = $editor->save($directory, $yamlPath, $definition, '', []);
    definitionCheck(json_decode(file_get_contents($path), true)['unknown_future_property']['preserve'] === true,
        'Unknown template properties survive saving');
    definitionCheck(str_contains(file_get_contents($path), '"inputs": {}'), 'An empty profile-input map stays a JSON object');
    $updated = $definition;
    $updated['fields'][0]['default_value'] = 250;
    $editor->save($directory, $yamlPath, $updated, $saved['revision'], []);
    definitionCheck($editor->previous($directory, []) === $definition, 'Previous definition can be recovered losslessly into a draft');
    definitionFails(fn() => $editor->save($directory, $yamlPath, $definition, $saved['revision'], []), 'another window');
    $bad = $updated;
    $bad['id'] = 'renamed';
    definitionFails(fn() => $editor->validate($bad, $updated, []), 'cannot be renamed');
    $bad = $updated;
    array_shift($bad['fields']);
    $bad['sections'][0]['fields'] = ['double_amount'];
    definitionFails(fn() => $editor->validate($bad, $updated, []), 'cannot be removed');
    $bad = $updated;
    $bad['fields'][0]['type'] = 'text';
    definitionFails(fn() => $editor->validate($bad, $updated, []), 'types cannot');
    $bad = $updated;
    $bad['fields'][1]['expression'] = 'double_amount + 1';
    definitionFails(fn() => $editor->validate($bad, $updated, []), 'circular');
    $bad['fields'][1]['expression'] = 'unknown_value * 2';
    definitionFails(fn() => $editor->validate($bad, $updated, []), 'unknown field');
    $bad['fields'][1]['expression'] = 'requireOnce("private.md")';
    definitionFails(fn() => $editor->validate($bad, $updated, []), 'not permitted');
    $bad = $updated;
    $bad['fields'][0]['hlpMsg'] = 'Unknown {not_a_setting}';
    $currentRevision = hash_file('sha256', $path);
    definitionFails(fn() => $editor->save($directory, $yamlPath, $bad, $currentRevision, []), 'example_amount help');
    definitionCheck(hash_file('sha256', $path) === $currentRevision, 'Invalid help cannot be saved');
    $yaml = ['title' => 'Example', 'template_settings' => ['version' => 1, 'definition' => 'template-settings.json',
        'definition_id' => $updated['id'], 'values' => ['example_amount' => 90]]];
    file_put_contents($yamlPath, Yaml::dump($yaml, 8));
    $bad = $updated;
    $bad['fields'][0]['min'] = 100;
    $currentRevision = hash_file('sha256', $path);
    definitionFails(fn() => $editor->save($directory, $yamlPath, $bad, $currentRevision, []), 'Example_YAML.yaml');
    definitionCheck(hash_file('sha256', $path) === $currentRevision, 'A saved-value incompatibility leaves the working definition untouched');
    file_put_contents($directory . '/Other_YAML.yaml', Yaml::dump($yaml, 8));
    $bad = $updated;
    $bad['fields'][0]['max'] = 50;
    definitionFails(fn() => $editor->validatePublications($directory, 'template-settings.json', $bad, []), 'permitted range');
    definitionCheck(TemplateSettings::readYaml($yamlPath) === $yaml, 'Definition edits never rewrite publication values');
} finally {
    foreach (['template-settings.json', 'template-settings.json.previous', '.template-settings.lock', 'Example_YAML.yaml', 'Other_YAML.yaml'] as $file) {
        if (is_file($directory . '/' . $file)) unlink($directory . '/' . $file);
    }
    rmdir($directory);
}
