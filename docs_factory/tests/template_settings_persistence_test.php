<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/vendor/autoload.php';
require_once dirname(__DIR__) . '/utilities/publications_manifest.php';

use HOAKit\TemplateSettings;
use Symfony\Component\Yaml\Yaml;

function settingsCheck(bool $ok, string $message): void
{
    if (!$ok) throw new RuntimeException($message);
}
function settingsFails(callable $run, string $message): void
{
    try { $run(); } catch (Throwable $e) {
        settingsCheck(str_contains(strtolower($e->getMessage()), strtolower($message)), $e->getMessage());
        return;
    }
    throw new RuntimeException('Expected failure: ' . $message);
}

$source = dirname(__DIR__) . '/authorfiles/1/templates/Directors_Handbook';
$workspace = dirname(__DIR__) . '/authorfiles/1/templates';
$normalOperation = in_array($argv[1] ?? '', ['--normal-fixture', '--cleanup-normal'], true);
if ($normalOperation) {
    $association = $argv[2] ?? '';
    if (!preg_match('/^[a-zA-Z0-9_-]+$/D', $association)) throw new RuntimeException('Invalid fixture association.');
    $workspace = dirname(__DIR__) . '/userfiles/' . $association . '/documents';
    settingsCheck(is_dir($workspace), 'Use an existing test association workspace.');
}
if (($argv[1] ?? '') === '--normal-fixture') {
    $folder = $argv[3] ?? '';
    if (!preg_match('/^TemplateSettingsTest_[a-f0-9]{12}$/D', $folder)) throw new RuntimeException('Invalid fixture name.');
    $author = dirname(__DIR__) . '/authorfiles/1/templates/' . $folder;
    settingsCheck(file_get_contents($author . '/.settings-test-fixture') === $folder, 'Not an owned author fixture.');
    $directory = $workspace . '/' . $folder;
    settingsCheck(!file_exists($directory), 'Normal fixture already exists.');
    mkdir($directory);
    foreach (['template-settings.json', $folder . '_YAML.yaml', 'Variant_YAML.yaml', '_publications.json', 'Example.md', 'Variant.md', '.settings-test-fixture'] as $file) {
        settingsCheck(copy($author . '/' . $file, $directory . '/' . $file), 'Cannot copy fixture file.');
    }
    echo "PASS normal-mode fixture copied\n";
    exit;
}
if (in_array($argv[1] ?? '', ['--cleanup-browser', '--cleanup-normal'], true)) {
    $folder = $argv[$normalOperation ? 3 : 2] ?? '';
    if (!preg_match('/^TemplateSettingsTest_[a-f0-9]{12}$/D', $folder)) throw new RuntimeException('Invalid fixture name.');
    $directory = $workspace . '/' . $folder;
    settingsCheck(file_get_contents($directory . '/.settings-test-fixture') === $folder, 'Not an owned settings fixture.');
    foreach (['.template-settings.lock', 'template-settings.json', 'template-settings.json.previous', $folder . '_YAML.yaml', 'Variant_YAML.yaml',
        '_publications.json', 'Example.md', 'Variant.md', '.settings-test-fixture'] as $file) {
        if (is_file($directory . '/' . $file)) unlink($directory . '/' . $file);
    }
    settingsCheck(rmdir($directory), 'Fixture contains unexpected files; not removed.');
    echo "PASS browser fixture cleaned\n";
    exit;
}
$browser = ($argv[1] ?? '') === '--browser-fixture';
$folder = 'TemplateSettingsTest_' . bin2hex(random_bytes(6));
$directory = ($browser ? $workspace : sys_get_temp_dir()) . '/' . $folder;
mkdir($directory);
$yamlPath = $directory . '/' . $folder . '_YAML.yaml';
$definitionPath = $directory . '/template-settings.json';
$definitionText = file_get_contents($source . '/template-settings.json');
$yaml = ['title' => 'Settings test', 'special_author_overrides' => [
    'enabled' => false, 'budget' => ['operating_pct' => 80, 'reserves_pct' => 20],
    'utilities_pct_of_utilities' => ['electricity' => 0, 'water' => 10, 'sewer' => 8, 'garbage' => 6, 'gas' => 3, 'telecom' => 1]
]];
file_put_contents($definitionPath, $definitionText);
file_put_contents($yamlPath, Yaml::dump($yaml, 8));
file_put_contents($directory . '/Variant_YAML.yaml', "title: Other variant\n");
file_put_contents($directory . '/Example.md', '{requireOnce("calculated_values.md")}');
file_put_contents($directory . '/Variant.md', '# Another publication');
$manifest = ['template_id' => strtolower($folder), 'template_label' => 'Settings test',
    'primary_publication' => 'example', 'publications' => [
        ['id' => 'example', 'label' => 'Example', 'entry_file' => 'Example.md', 'yaml_file' => basename($yamlPath)],
        ['id' => 'variant', 'label' => 'Variant', 'entry_file' => 'Variant.md', 'yaml_file' => 'Variant_YAML.yaml']
    ]];
file_put_contents($directory . '/_publications.json', json_encode($manifest));
if ($browser) {
    file_put_contents($directory . '/.settings-test-fixture', $folder);
    echo json_encode(['folder' => $folder, 'directory' => $directory, 'yaml' => $folder . '/' . basename($yamlPath)]) . "\n";
    exit;
}

try {
    $service = new TemplateSettings();
    $profile = ['budget_annual' => 220000, 'num_homes' => 150, 'assn_type' => 'Condominium',
        'pools' => 1, 'hot_tubs' => 1, 'tennis_courts' => 2, 'streets' => 1, 'clubhouses' => 1, 'elevators' => 1, 'laundry_rooms' => 1];
    $defaults = $service->resolve($directory, $yaml, $profile);
    settingsCheck($defaults['values']['operating_pct'] === 67.0, 'Disabled overrides were activated.');
    settingsCheck($yaml['special_author_overrides']['budget']['operating_pct'] === 80, 'Inactive legacy data was lost.');
    $active = $yaml;
    $active['special_author_overrides']['enabled'] = true;
    $migrated = $service->resolve($directory, $active, $profile);
    settingsCheck($migrated['values']['operating_pct'] === 80.0 && $migrated['values']['electricity'] === 0.0, 'Active legacy values or zero were lost.');
    settingsCheck(abs($migrated['values']['operating_annual'] - 176000) < 0.001, 'Legacy operating share changed.');
    settingsCheck($migrated['values']['annual_transfer'] === 64900.0, 'Allocation override changed the separate transfer.');
    $saved = $active;
    $saved['template_settings'] = ['version' => 1, 'definition' => 'template-settings.json',
        'definition_id' => 'handbook_financial_examples', 'values' => ['operating_pct' => 0, 'reserves_pct' => 100, 'roofs_allocation' => 0]];
    $resolved = $service->resolve($directory, $saved, $profile);
    settingsCheck($resolved['values']['operating_annual'] === 0.0 && $resolved['values']['roofs_cost'] === 0.0, 'Explicit saved zero was discarded.');
    settingsCheck($service->resolve($directory, $yaml, $profile)['values']['roofs_cost'] > 100000, 'Publication values leaked to another variant.');
    settingsCheck($service->resolve($directory, $yaml, array_replace($profile, ['budget_annual' => 330000]))['values']['annual_transfer'] === 97350.0, 'Profile-sensitive values were frozen.');
    $service->validateSave($directory, $yaml, $saved, $profile, true);
    $invalidSplit = $saved;
    $invalidSplit['template_settings']['values']['operating_pct'] = 68;
    $invalidSplit['template_settings']['values']['reserves_pct'] = 33;
    settingsFails(fn() => $service->validateSave($directory, $yaml, $invalidSplit, $profile, true), 'must total 100');
    $oldWeights = $saved;
    $oldWeights['template_settings']['values']['operating_pct'] = 60;
    $oldWeights['template_settings']['values']['reserves_pct'] = 20;
    $normalized = $service->resolve($directory, $oldWeights, $profile);
    settingsCheck($normalized['values']['operating_pct'] === 75.0 &&
        $normalized['values']['reserves_pct'] === 25.0, 'Saved relative-weight split was not preserved.');
    settingsFails(fn() => $service->validateSave($directory, $yaml, $saved, $profile, false), 'Only authors');
    $service->validateSave($directory, $saved, $saved, $profile, false);
    $bad = $saved;
    $bad['template_settings']['values']['roofs_life'] = null;
    settingsFails(fn() => $service->resolve($directory, $bad, $profile), 'finite number');
    $bad = $saved;
    $bad['template_settings']['version'] = 999;
    settingsFails(fn() => $service->resolve($directory, $bad, $profile), 'version');
    settingsFails(fn() => $service->resolve($directory, ['template_settings' => null], $profile), 'version');
    $bad = $saved;
    $bad['template_settings']['definition'] = '../outside.json';
    settingsFails(fn() => $service->resolve($directory, $bad, $profile), 'filename');
    $bad = $saved;
    $bad['template_settings']['definition_id'] = 'another_form';
    settingsFails(fn() => $service->resolve($directory, $bad, $profile), 'different definition');
    $bad = $saved;
    $bad['template_settings']['values']['total_assets'] = 1;
    settingsFails(fn() => $service->resolve($directory, $bad, $profile), 'calculated draft');
    $emptyLegacy = ['special_author_overrides' => ['enabled' => true]];
    settingsCheck($service->resolve($directory, $emptyLegacy, $profile)['values']['operating_pct'] === 67.0, 'Empty legacy totals lost the legacy fallback.');
    $revision = hash_file('sha256', $yamlPath);
    TemplateSettings::withRevisionLock($yamlPath, $revision, static fn() => TemplateSettings::atomicWrite($yamlPath, Yaml::dump($saved, 8)));
    $roundTrip = TemplateSettings::readYaml($yamlPath);
    settingsCheck($roundTrip['template_settings']['values']['roofs_allocation'] === 0, 'YAML round trip lost zero.');
    settingsCheck($roundTrip['special_author_overrides'] === $active['special_author_overrides'], 'Migration changed the original legacy data.');
    $currentRevision = hash_file('sha256', $yamlPath);
    $definitionRevision = hash_file('sha256', $definitionPath);
    file_put_contents($definitionPath, $definitionText . "\n");
    settingsFails(fn() => $service->saveValidated($yamlPath, Yaml::dump($saved, 8), $profile, true,
        $currentRevision, $definitionRevision, static fn() => true), 'definition changed');
    file_put_contents($definitionPath, $definitionText);
    settingsFails(fn() => $service->saveValidated($yamlPath, Yaml::dump($yaml, 8), $profile, true,
        null, null, static fn() => true), 'Reopen Publication Properties');
    settingsFails(fn() => TemplateSettings::withRevisionLock($yamlPath, $revision, static fn() => TemplateSettings::atomicWrite($yamlPath, 'title: overwritten')), 'another window');
    settingsCheck(TemplateSettings::readYaml($yamlPath) === $roundTrip, 'Conflict changed the publication.');
    settingsCheck($service->packageDefinitions($directory, $manifest) === ['template-settings.json'], 'Package omitted its definition.');
    settingsCheck(requirePackagedPublicationsManifest($directory) === $manifest, 'Valid settings package was rejected.');
    unlink($definitionPath);
    settingsFails(fn() => requirePackagedPublicationsManifest($directory), 'definition');
    settingsFails(fn() => TemplateSettings::workspaceYaml($directory, '../outside_YAML.yaml'), 'path');
    settingsCheck(TemplateSettings::workspaceYaml($directory, basename($yamlPath)) === realpath($yamlPath), 'Workspace path resolution failed.');
    echo "PASS settings migration, inactive preservation, zero, variants, profile changes, authorization, YAML round trip, conflict protection and package validation\n";
} finally {
    foreach (['.template-settings.lock', 'template-settings.json', basename($yamlPath), 'Variant_YAML.yaml', '_publications.json', 'Example.md', 'Variant.md'] as $file) {
        if (is_file($directory . '/' . $file)) unlink($directory . '/' . $file);
    }
    rmdir($directory);
}
