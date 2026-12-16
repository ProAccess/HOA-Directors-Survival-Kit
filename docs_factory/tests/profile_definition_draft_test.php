<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

use HOAKit\ProfileDefinitionDraft;

function checkDraft(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}
function rejectedDraft(callable $run, string $expected): void
{
    try {
        $run();
    } catch (InvalidArgumentException $error) {
        checkDraft(str_contains($error->getMessage(), $expected), $error->getMessage());
        return;
    }
    throw new RuntimeException("Expected rejection: $expected");
}

$json = file_get_contents(dirname(__DIR__) . '/formfields.json');
$revision = hash('sha256', $json);
$validator = new ProfileDefinitionDraft();
$draft = json_decode($json, false, 64, JSON_THROW_ON_ERROR);
checkDraft($validator->validate($json, $draft, $revision)['changes'] === [], 'Real no-op draft must pass.');
$draft->ar_ID_fields->name_first->placeholder = 'Draft first name';
$changes = $validator->validate($json, $draft, $revision)['changes'];
checkDraft(count($changes) === 1 && $changes[0]['field'] === 'name_first' && $changes[0]['after'] === 'Draft first name', 'Changed label must be reviewed.');
rejectedDraft(fn() => $validator->validate($json, $draft, str_repeat('0', 64)), 'changed');
$draft->ar_ID_fields->name_first->errCheck = '';
rejectedDraft(fn() => $validator->validate($json, $draft, $revision), 'errCheck');

$draft = json_decode($json, false, 64, JSON_THROW_ON_ERROR);
$draft->ar_ID_fields->name_first->hlpMsg = 'Name: {ifThen(valueExists(assn_name), assn_name, "your association")}';
checkDraft(count($validator->validate($json, $draft, $revision)['changes']) === 1, 'Valid changed help expression must pass.');
foreach ([
    'Unknown {missing_field}' => 'Unknown help value',
    'Incomplete {assn_name' => 'incomplete expression',
    'Nested {assn_name {city}}' => 'nested opening brace',
    'Bad function {danger(assn_name)}' => 'Function not permitted',
    'Bad syntax {ifThen(assn_name,)}' => 'help:',
    'Object access {assn_name.foo}' => 'not permitted',
] as $text => $error) {
    $draft->ar_ID_fields->name_first->hlpMsg = $text;
    rejectedDraft(fn() => $validator->validate($json, $draft, $revision), $error);
}

$fixture = '{"setup":{"config":{"unknown":{},"list":[]},"field":{"type":"number","default_value":1,"options":{},"unknown":{"x":[]}}}}';
$rev = hash('sha256', $fixture);
$copy = fn() => json_decode($fixture, false, 64, JSON_THROW_ON_ERROR);
$d = $copy();
$d->setup->field->default_value = 1.5;
rejectedDraft(fn() => $validator->validate($fixture, $d, $rev), 'default_value');
$d = $copy(); $d->setup->field->label = 'New';
rejectedDraft(fn() => $validator->validate($fixture, $d, $rev), 'label');
$d = $copy(); $d->setup->field->default_value = '1';
rejectedDraft(fn() => $validator->validate($fixture, $d, $rev), 'default_value');
$d = $copy(); $d->setup->field->options = [];
rejectedDraft(fn() => $validator->validate($fixture, $d, $rev), 'options');
$d = $copy(); $d->setup->field->unknown->x[] = 1;
rejectedDraft(fn() => $validator->validate($fixture, $d, $rev), 'unknown');
$d = $copy(); unset($d->setup->field->type);
rejectedDraft(fn() => $validator->validate($fixture, $d, $rev), 'type');
$d = $copy(); unset($d->setup->field);
rejectedDraft(fn() => $validator->validate($fixture, $d, $rev), 'field');
$d = $copy(); $d->extra = new stdClass();
rejectedDraft(fn() => $validator->validate($fixture, $d, $rev), 'extra');
rejectedDraft(fn() => $validator->validate($fixture, [], $rev), 'JSON objects');
$layout = '{"setup":{"system":{"type":"text"}},"section":{"field":{"type":"text","width":"legacy-width","label_align":"legacy"},"check":{"type":"checkbox","width":"cf_size_small"}}}';
$layoutRev = hash('sha256', $layout);
$d = json_decode($layout);
$d->section->field->width = '12.5rem';
$d->section->field->label_align = 'center';
checkDraft(count($validator->validate($layout, $d, $layoutRev)['changes']) === 2, 'Valid appearance edits must pass.');
foreach (['-1px', '20vh', 'calc(1px)', '10 px', ''] as $invalid) {
    $d->section->field->width = $invalid;
    rejectedDraft(fn() => $validator->validate($layout, $d, $layoutRev), 'width');
}
$d = json_decode($layout); $d->section->check->width = '100px';
rejectedDraft(fn() => $validator->validate($layout, $d, $layoutRev), 'width');
$d = json_decode($layout); $d->setup->system->label_align = 'left';
rejectedDraft(fn() => $validator->validate($layout, $d, $layoutRev), 'label_align');
$d = json_decode($layout); $d->section->field->label_align = 'justify';
rejectedDraft(fn() => $validator->validate($layout, $d, $layoutRev), 'label_align');
$d = json_decode($layout); $d->section->field->type = 'number';
rejectedDraft(fn() => $validator->validate($layout, $d, $layoutRev), 'type');
$d = json_decode($layout); $d->section->check->type = 'checkbox_h';
$changes = $validator->validate($layout, $d, $layoutRev)['changes'];
checkDraft(count($changes) === 1 && $changes[0]['field'] === 'check' &&
    $changes[0]['property'] === 'type' && $changes[0]['after'] === 'checkbox_h', 'Checkbox layout change must be reviewed.');
$reverse = '{"setup":{"check":{"type":"checkbox_h"}},"section":{"check":{"type":"checkbox_h","options":{"one":true}}}}';
$d = json_decode($reverse); $d->section->check->type = 'checkbox';
checkDraft(count($validator->validate($reverse, $d, hash('sha256', $reverse))['changes']) === 1, 'Reverse checkbox layout must pass.');
$d = json_decode($reverse); $d->setup->check->type = 'checkbox';
rejectedDraft(fn() => $validator->validate($reverse, $d, hash('sha256', $reverse)), 'type');
$d = json_decode($reverse); $d->section->check->type = 'text';
rejectedDraft(fn() => $validator->validate($reverse, $d, hash('sha256', $reverse)), 'type');
$d = json_decode($reverse); $d->section->check->type = 'checkbox'; $d->section->check->options->one = false;
rejectedDraft(fn() => $validator->validate($reverse, $d, hash('sha256', $reverse)), 'options');
$d = json_decode($layout); $d->section->section_hue = 360;
$changes = $validator->validate($layout, $d, $layoutRev)['changes'];
checkDraft(count($changes) === 1 && $changes[0]['field'] === null && $changes[0]['after'] === 360, 'Section hue must be reviewed separately from fields.');
foreach ([-1, 361, 1.5, '20', null] as $badHue) {
    $d->section->section_hue = $badHue;
    rejectedDraft(fn() => $validator->validate($layout, $d, $layoutRev), 'section_hue');
}
$d = json_decode($layout); $d->setup->section_hue = 90;
rejectedDraft(fn() => $validator->validate($layout, $d, $layoutRev), 'section_hue');
$withHue = '{"section":{"section_hue":0,"section_appearance":{"section_hue":150},"field":{"type":"text"}}}';
$d = json_decode($withHue); unset($d->section->section_hue);
checkDraft(count($validator->validate($withHue, $d, hash('sha256', $withHue))['changes']) === 1, 'Hue fallback must allow removing section override.');
$d = json_decode($withHue); $d->section->section_appearance->section_hue = 0;
$changes = $validator->validate($withHue, $d, hash('sha256', $withHue))['changes'];
checkDraft(count($changes) === 1 && $changes[0]['property'] === 'section_appearance.section_hue' &&
    $changes[0]['before'] === 150 && $changes[0]['after'] === 0, 'Appearance hue changes must be reviewed.');
$d = json_decode($withHue); unset($d->section->section_appearance->section_hue);
checkDraft(count($validator->validate($withHue, $d, hash('sha256', $withHue))['changes']) === 1, 'Appearance hue can be removed.');
$withoutAppearanceHue = '{"section":{"section_appearance":{"border":"retained"}}}';
$d = json_decode($withoutAppearanceHue); $d->section->section_appearance->section_hue = 360;
rejectedDraft(fn() => $validator->validate($withoutAppearanceHue, $d, hash('sha256', $withoutAppearanceHue)),
    'section_appearance.section_hue');
$legacyAppearanceHue = '{"section":{"section_appearance":{"section_hue":"legacy"}}}';
$d = json_decode($legacyAppearanceHue); $d->section->section_appearance->section_hue = 10;
rejectedDraft(fn() => $validator->validate($legacyAppearanceHue, $d, hash('sha256', $legacyAppearanceHue)), 'section_appearance.section_hue');
foreach ([-1, 361, 1.5, '20', null] as $badHue) {
    $d = json_decode($withHue); $d->section->section_appearance->section_hue = $badHue;
    rejectedDraft(fn() => $validator->validate($withHue, $d, hash('sha256', $withHue)), 'section_appearance.section_hue');
}
$d = json_decode($withHue); $d->section->section_appearance->other = 'not allowed';
rejectedDraft(fn() => $validator->validate($withHue, $d, hash('sha256', $withHue)), 'section_appearance');
$d = json_decode($withHue); $d->section->section_appearance = [];
rejectedDraft(fn() => $validator->validate($withHue, $d, hash('sha256', $withHue)), 'section_appearance');
$setupHue = '{"setup":{"section_appearance":{"section_hue":200}}}';
$d = json_decode($setupHue); $d->setup->section_appearance->section_hue = 210;
rejectedDraft(fn() => $validator->validate($setupHue, $d, hash('sha256', $setupHue)), 'setup.section_appearance');
$d = json_decode($layout); $d->section->section_appearance = (object)['section_hue' => 10];
rejectedDraft(fn() => $validator->validate($layout, $d, $layoutRev), 'section_appearance');
echo "PASS server profile draft review, revision, types and structure preservation\n";
