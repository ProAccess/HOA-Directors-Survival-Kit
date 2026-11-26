const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const { spawnSync } = require('node:child_process');
const loadExpressionValues = require('./profile_expression_values_fixture');

const root = path.join(__dirname, '../..');
const source = fs.readFileSync(path.join(root, 'pages/profiler_form.php'), 'utf8');
const php = process.env.PHP_BIN || '/Applications/MAMP/bin/php/php8.4.17/bin/php';
const warnings = [];
const context = vm.createContext({
    console: {...console, warn: (...args) => warnings.push(args)},
    window: { HOA_CONFIG: {} },
    Logger: { debug() {}, truncate: value => String(value) },
    TextEncoder,
});
loadExpressionValues(context);

function load(start, end) {
    const from = source.indexOf(start);
    const to = source.indexOf(end, from);
    assert.ok(from >= 0 && to > from, `Cannot find production function: ${start}`);
    vm.runInContext(source.slice(from, to), context);
}
load('        function makeQuoteTolerant(', '        // Helper function to call Symfony processor');
load('        function evaluateWithJavaScript(', '        // Helper function to get profile data for expression evaluation');
load('        function valueExists(', '        function valueOf(');
load('        function lengthOf(', '        function parseRequiredNumericValue(');
load('        function parseRequiredNumericValue(', '        function objJoined(');
load('        function hasText(', '        function insertFile(');
load('        function evalExpressionsSync(', '        async function resolveExpressions(');
load('        async function evaluateExpression(', '        // Translate JavaScript error messages');
context.recordExpressionEvalStat = () => {};
context.appendClientAdaptiveTopicTrace = () => {};

// Each case includes the authoritative Symfony outcome. Disagreements are
// reported, not treated as desired behavior; later fixes can make them match.
const cases = [
    {name: 'numeric negation call', expression: 'ifThen(!hasText(value, "self"), "managed", "")', values: {value: 'professional'}, expected: 'managed'},
    {name: 'numeric negation false', expression: 'ifThen(!hasText(value, "self"), "managed", "")', values: {value: 'self-managed'}, expected: ''},
    {name: 'numeric repeated negation', expression: '!!hasText(value, "self")', values: {value: 'self-managed'}, expected: true},
    {name: 'numeric negation prose', expression: 'ifThen(!false, "Keep ! and !=!", "")', values: {}, expected: 'Keep ! and !=!'},
    {name: 'numeric negation grouping', expression: '!(true && false)', values: {}, expected: true},
    {name: 'text edge left', expression: 'left(3, "Redwood")', values: {}, expected: 'Red'},
    {name: 'text edge right', expression: 'right(4, "Redwood")', values: {}, expected: 'wood'},
    {name: 'text edge zero', expression: 'right(0, "Redwood")', values: {}, expected: ''},
    {name: 'text edge oversized', expression: 'left(99, "Redwood")', values: {}, expected: 'Redwood'},
    {name: 'text edge right oversized', expression: 'right(99, "Redwood")', values: {}, expected: 'Redwood'},
    {name: 'text edge left zero', expression: 'left(0, "Redwood")', values: {}, expected: ''},
    {name: 'text edge empty', expression: 'right(2, "")', values: {}, expected: ''},
    {name: 'text edge Unicode left', expression: 'left(2, "é😀Z")', values: {}, expected: 'é😀'},
    {name: 'text edge Unicode right', expression: 'right(2, "Aé😀")', values: {}, expected: 'é😀'},
    {name: 'text edge spaces', expression: 'left(2, " A ")', values: {}, expected: ' A'},
    {name: 'text edge newline', expression: 'right(2, "A\\nB")', values: {}, expected: '\nB'},
    {name: 'text edge number', expression: 'right(2, 2025)', values: {}, expected: '25'},
    {name: 'text edge null', expression: 'left(2, null)', values: {}, expected: ''},
    {name: 'text edge false', expression: 'left(2, false)', values: {}, expected: ''},
    {name: 'text edge padding', expression: 'right(2, "00" + (6 - 1))', values: {}, expected: '05'},
    {name: 'text edge previous year', expression: 'right(2, "00" + (new Date().getFullYear() - 1))', values: {}, expected: String(new Date().getFullYear() - 1).slice(-2)},
    {name: 'text edge negative', expression: 'left(-1, "abc")', values: {}, error: true},
    {name: 'text edge fractional', expression: 'right(1.5, "abc")', values: {}, error: true},
    {name: 'text edge text count', expression: 'right("2", "abc")', values: {}, error: true},
    {name: 'text edge bool count', expression: 'left(true, "abc")', values: {}, error: true},
    {name: 'text edge unsafe count', expression: 'left(9007199254740992, "abc")', values: {}, error: true},
    {name: 'text edge array', expression: 'right(2, value)', values: {value: ['a']}, error: true},
    {name: 'arithmetic', expression: '3 + 2', values: {}, expected: 5},
    {name: 'numeric Word current year minus two', expression: 'new Date().getFullYear() - 2', values: {}, expected: new Date().getFullYear() - 2},
    {name: 'numeric Word year in conditional text', expression: 'ifThen(true, "Year: " + (new Date().getFullYear() - 2) + ".", "")', values: {}, expected: 'Year: ' + (new Date().getFullYear() - 2) + '.'},
    {name: 'numeric strings', expression: 'a + b', values: {a: '14', b: '10'}, types: {a: 'number', b: 'number'}, expected: 24},
    {name: 'untyped numeric strings', expression: 'a + b', values: {a: '14', b: '10'}, expected: 24},
    {name: 'numeric formatted field', expression: 'amount + 1', values: {amount: ' $1,200.50% '}, types: {amount: 'number'}, expected: 1201.5},
    {name: 'numeric negative field', expression: 'amount + 1', values: {amount: '-2'}, types: {amount: 'number'}, expected: -1},
    {name: 'postal code text', expression: 'zip', values: {zip: '01234'}, expected: '01234'},
    {name: 'postal code length', expression: 'requireFieldLength(zip, 5, "short")', values: {zip: '01234'}, expected: ''},
    {name: 'association identifier text', expression: 'assn_ID', values: {assn_ID: '00123'}, expected: '00123'},
    {name: 'untyped text preserved', expression: 'value', values: {value: '00123'}, expected: '00123'},
    {name: 'explicit text type overrides profile', expression: 'num_homes', values: {num_homes: '00123'}, types: {num_homes: 'text'}, expected: '00123'},
    {name: 'explicit unknown type overrides profile', expression: 'num_homes', values: {num_homes: '00123'}, types: {num_homes: null}, expected: '00123'},
    {name: 'largest safe integer', expression: 'value', values: {value: '9007199254740991'}, types: {value: 'number'}, expected: 9007199254740991},
    {name: 'numeric formatted text', expression: 'value', values: {value: ' $1,200.50% '}, expected: ' $1,200.50% '},
    {name: 'numeric literals stay text', expression: '"00123"', values: {}, expected: '00123'},
    {name: 'nested strings stay text', expression: 'objJoined("amenities")', values: {amenities: {'00123': true}}, expected: '00123'},
    {name: 'division', expression: '7 / 2', values: {}, expected: 3.5},
    {name: 'string concatenation', expression: 'name + " HOA"', values: {name: 'Redwood'}, expected: 'Redwood HOA'},
    {name: 'empty text', expression: 'valueExists(value)', values: {value: ''}, expected: false},
    {name: 'zero text', expression: 'valueExists(value)', values: {value: '0'}, expected: false},
    {name: 'zero number', expression: 'valueExists(value)', values: {value: 0}, expected: false},
    {name: 'false', expression: 'valueExists(value)', values: {value: false}, expected: false},
    {name: 'false literal', expression: 'valueExists(false)', values: {}, expected: false},
    {name: 'true', expression: 'valueExists(value)', values: {value: true}, expected: true},
    {name: 'null', expression: 'valueExists(value)', values: {value: null}, expected: false},
    {name: 'ASCII length', expression: 'lengthOf(value)', values: {value: 'abc'}, expected: 3},
    {name: 'Unicode length', expression: 'lengthOf(value)', values: {value: 'éa'}, expected: 3},
    {name: 'emoji length', expression: 'lengthOf(value)', values: {value: '😀'}, expected: 4},
    {name: 'blank length', expression: 'lengthOf(value)', values: {value: ''}, expected: 0},
    {name: 'true length', expression: 'lengthOf(true)', values: {}, expected: 1},
    {name: 'false length', expression: 'lengthOf(false)', values: {}, expected: 0},
    {name: 'case-insensitive search', expression: 'hasText(value, "RED")', values: {value: 'Redwood'}, expected: true},
    {name: 'Unicode search', expression: 'hasText(value, "É")', values: {value: 'é'}, expected: false},
    {name: 'digit count phone', expression: 'digitCount(value)', values: {value: '+1 (415) 555-1212'}, expected: 11},
    {name: 'digit count punctuation', expression: 'digitCount(value)', values: {value: '---'}, expected: 0},
    {name: 'digit count zeroes', expression: 'digitCount(value)', values: {value: '00123'}, expected: 5},
    {name: 'digit count null', expression: 'digitCount(value)', values: {value: null}, expected: 0},
    {name: 'digit count true', expression: 'digitCount(value)', values: {value: true}, expected: 1},
    {name: 'digit count false', expression: 'digitCount(value)', values: {value: false}, expected: 0},
    {name: 'digit count invalid object', expression: 'digitCount(value)', values: {value: {phone: '123'}}, error: true},
    {name: 'character count accented', expression: 'textCharacterCount(value)', values: {value: ' José '}, expected: 4},
    {name: 'character count emoji', expression: 'textCharacterCount(value)', values: {value: '😀'}, expected: 1},
    {name: 'character count whitespace', expression: 'textCharacterCount(value)', values: {value: '   '}, expected: 0},
    {name: 'character count invalid object', expression: 'textCharacterCount(value)', values: {value: {name: 'Jane'}}, error: true},
    {name: 'conditional true', expression: 'ifThen(value, "yes", "no")', values: {value: true}, expected: 'yes'},
    {name: 'conditional zero text', expression: 'ifThen(value, "yes", "no")', values: {value: '0'}, expected: 'no'},
    {name: 'conditional numeric zero text', expression: 'ifThen(value, "yes", "no")', values: {value: '0.0'}, types: {value: 'number'}, expected: 'no'},
    {name: 'conditional untyped zero text', expression: 'ifThen(value, "yes", "no")', values: {value: '0.0'}, expected: 'yes'},
    {name: 'conditional literal zero text', expression: 'ifThen("0", "yes", "no")', values: {}, expected: 'no'},
    {name: 'conditional null', expression: 'ifThen(value, "yes", "no")', values: {value: null}, expected: 'no'},
    {name: 'conditional empty array', expression: 'ifThen(value, "yes", "no")', values: {value: []}, expected: 'no'},
    {name: 'conditional populated array', expression: 'ifThen(value, "yes", "no")', values: {value: [false]}, expected: 'yes'},
    {name: 'conditional nonempty text', expression: 'ifThen(value, "yes", "no")', values: {value: 'yes'}, expected: 'yes'},
    {name: 'chained conditional zero', expression: 'ifThenElse("0", "first", true, "second", "last")', values: {}, expected: 'second'},
    {name: 'chained conditional fallback', expression: 'ifThenElse(false, "first", "0", "second", "last")', values: {}, expected: 'last'},
    {name: 'chained conditional no fallback', expression: 'ifThenElse(false, "first")', values: {}, expected: ''},
    {name: 'firstMatch first match wins', expression: 'firstMatch(true, "first", true, "second", "last")', values: {}, expected: 'first'},
    {name: 'firstMatch later match', expression: 'firstMatch(false, "first", true, "second", "last")', values: {}, expected: 'second'},
    {name: 'firstMatch fallback', expression: 'firstMatch(false, "first", false, "second", "last")', values: {}, expected: 'last'},
    {name: 'firstMatch no fallback', expression: 'firstMatch(false, "first", false, "second")', values: {}, expected: ''},
    {name: 'firstMatch zero condition', expression: 'firstMatch("0", "first", true, "second")', values: {}, expected: 'second'},
    {name: 'firstMatch single pair', expression: 'firstMatch(true, "first")', values: {}, expected: 'first'},
    {name: 'firstMatch zero result', expression: 'firstMatch(true, 0, true, 4, 9)', values: {}, expected: 0},
    {name: 'firstMatch nested alias', expression: 'firstMatch(true, ifThenElse(false, "first", true, "second"), "last")', values: {}, expected: 'second'},
    {name: 'firstMatch alias nesting', expression: 'ifThenElse(true, firstMatch(false, "first", true, "second"), "last")', values: {}, expected: 'second'},
    {name: 'firstMatch arithmetic', expression: 'firstMatch(false, 2, true, 3, 0) + 2', values: {}, expected: 5},
    {name: 'nested conditionals', expression: 'ifThen(true, ifThenElse("0", "first", true, "second"), "no")', values: {}, expected: 'second'},
    {name: 'negative rounding', expression: 'round(-1.5)', values: {}, expected: -2},
    {name: 'positive rounding', expression: 'round(1.5)', values: {}, expected: 2},
    {name: 'decimal tie positive', expression: 'round(1.005, 2)', values: {}, expected: 1.01},
    {name: 'decimal tie negative', expression: 'round(-1.005, 2)', values: {}, expected: -1.01},
    {name: 'another decimal tie', expression: 'round(2.675, 2)', values: {}, expected: 2.68},
    {name: 'just below tie', expression: 'round(0.49999999999999994)', values: {}, expected: 0},
    {name: 'just above negative tie', expression: 'round(-0.49999999999999994)', values: {}, expected: -0},
    {name: 'negative precision tie', expression: 'round(-1250, -2)', values: {}, expected: -1300},
    {name: 'negative precision below tie', expression: 'round(1249, -2)', values: {}, expected: 1200},
    {name: 'fractional precision', expression: 'round(1.234, 2.9)', values: {}, expected: 1.23},
    {name: 'large positive precision', expression: 'round(1, 309)', values: {}, expected: 1},
    {name: 'large negative precision', expression: 'round(1, -309)', values: {}, expected: 0},
    {name: 'rounding overflow', expression: 'round(value, -308)', values: {value: 1.7e308}, expected: 1.7e308},
    {name: 'numeric string rounding', expression: 'round(value, 2)', values: {value: '2.675'}, expected: 2.68},
    {name: 'minimum', expression: 'min(4, 9)', values: {}, expected: 4},
    {name: 'maximum', expression: 'max(4, 9)', values: {}, expected: 9},
    {name: 'ceiling', expression: 'ceil(-1.2)', values: {}, expected: -1},
    {name: 'numeric comparison', expression: 'amount > 2', values: {amount: '10'}, expected: true},
    {name: 'Symfony logical operator', expression: 'true and false', values: {}, expected: false},
    {name: 'unknown field', expression: 'no_such_profile_field_xyz', values: {}, error: true},
    {name: 'invalid expression', expression: '1 +', values: {}, error: true},
    {name: 'unknown function', expression: 'notAFunction(1)', values: {}, error: true},
    {name: 'checkbox selection by name', expression: 'objJoined("amenities")', values: {amenities: {pool: true, gym: false}}, expected: 'pool'},
    {name: 'checkbox selection by value', expression: 'objJoined(amenities)', values: {amenities: {pool: true, gym: false}}, expected: 'pool'},
    {name: 'checkbox multiple selections', expression: 'objJoined(amenities, " / ")', values: {amenities: {pool: true, gym: false, spa: true}}, expected: 'pool / spa'},
    {name: 'checkbox empty delimiter', expression: 'objJoined(amenities, "")', values: {amenities: {pool: true, spa: true}}, expected: 'poolspa'},
    {name: 'checkbox no selections', expression: 'objJoined(amenities)', values: {amenities: {pool: false, spa: false}}, expected: '[Nothing selected from list of items]'},
    {name: 'checkbox empty map', expression: 'objJoined(amenities)', values: {amenities: {}}, expected: '[Nothing selected from list of items]'},
    {name: 'checkbox only true selected', expression: 'objJoined(amenities)', values: {amenities: {pool: 1, spa: 'true', gym: true}}, expected: 'gym'},
    {name: 'checkbox invalid scalar', expression: 'objJoined(42)', values: {}, error: true},
    {name: 'checkbox invalid null', expression: 'objJoined(null)', values: {}, error: true},
    {name: 'single checkbox checked', expression: 'ifThen(incorporated, "yes", "no")', values: {incorporated: true}, expected: 'yes'},
    {name: 'single checkbox unchecked', expression: 'ifThen(incorporated, "yes", "no")', values: {incorporated: false}, expected: 'no'},
    {name: 'required length valid', expression: 'requireFieldLength(value, 3)', values: {value: 'abcd'}, expected: ''},
    {name: 'required length invalid', expression: 'requireFieldLength(value, 3)', values: {value: 'a'}, expected: 'This field is required.'},
    {name: 'required length accent short', expression: 'requireFieldLength(value, 2, "short")', values: {value: 'é'}, expected: 'short'},
    {name: 'required length emoji short', expression: 'requireFieldLength(value, 2, "short")', values: {value: '😀'}, expected: 'short'},
    {name: 'required length two characters', expression: 'requireFieldLength(value, 2, "short")', values: {value: 'é😀'}, expected: ''},
    {name: 'required length decomposed', expression: 'requireFieldLength(value, 2, "short")', values: {value: 'e\u0301'}, expected: ''},
    {name: 'required length spaces', expression: 'requireFieldLength(value, 2, "short")', values: {value: '  '}, expected: ''},
    {name: 'required length null', expression: 'requireFieldLength(value, 1, "short")', values: {value: null}, expected: 'short'},
    {name: 'required length zero number', expression: 'requireFieldLength(value, 1, "short")', values: {value: 0}, expected: 'short'},
    {name: 'required length zero text', expression: 'requireFieldLength(value, 1, "short")', values: {value: '0'}, expected: ''},
    {name: 'required length true', expression: 'requireFieldLength(value, 4, "short")', values: {value: true}, expected: ''},
    {name: 'required length object', expression: 'requireFieldLength(value, 2, "short")', values: {value: {name: 'Jane'}}, error: true},
    {name: 'required minimum valid', expression: 'requireFieldMin(value, 3)', values: {value: '4'}, expected: ''},
    {name: 'required minimum default invalid', expression: 'requireFieldMin(value, 3)', values: {value: '2'}, expected: 'This value must be at least 3.'},
    {name: 'required range invalid', expression: 'requireFieldRange(value, 2, 4)', values: {value: '5'}, expected: 'This value must be between 2 and 4.'},
    {name: 'required minimum null error', expression: 'requireFieldMin(value, 3, null)', values: {value: '2'}, expected: null},
    {name: 'required range null error', expression: 'requireFieldRange(value, 2, 4, null)', values: {value: '5'}, expected: null},
];
for (const test of cases.filter(test => test.name.startsWith('firstMatch '))) {
    cases.push({...test, name: test.name.replace('firstMatch ', 'firstMatch compatibility '),
        expression: test.expression.replace(/\bfirstMatch\(/g, 'ifThenElse(')});
}
assert.ok(source.includes("['{firstMatch("), 'The insertion picker must offer firstMatch.');
assert.ok(source.includes('Backward-compatible alias of firstMatch()'), 'The picker must explain the old name.');
const catalogStart = source.indexOf('        const _functions = [');
const catalogEnd = source.indexOf('\n        ]', catalogStart) + '\n        ]'.length;
const pickerContext = vm.createContext({});
vm.runInContext(source.slice(catalogStart, catalogEnd) + '\nthis.catalog = _functions;', pickerContext);
const preferredEntry = pickerContext.catalog.find(entry => entry[0].startsWith('{firstMatch('));
assert.ok(preferredEntry, 'The function catalog must parse and expose the preferred insertion signature.');
assert.match(preferredEntry[1], /first true condition/);
assert.match(preferredEntry[1], /fallback/);
assert.match(preferredEntry[1], /specific conditions first/);
for (const name of ['left', 'right']) {
    const entry = pickerContext.catalog.find(entry => entry[0] === `{${name}(count, text)}`);
    assert.ok(entry, `The picker must expose ${name} with count first.`);
    assert.match(entry[1], /Zero returns empty text/);
}

for (const [label, value, valid] of [
    ['blank', '', false], ['whitespace', '  ', false], ['null', null, false],
    ['nonnumeric', 'not-a-number', false], ['boolean', true, false], ['object', {n: 1}, false],
    ['zero number', 0, true], ['zero text', '0', true], ['negative zero', '-0', true],
    ['decimal', '.5', true], ['scientific', '1e1', true], ['negative', -1, false],
    ['infinity', 'Infinity', false], ['overflow', '1e999', false], ['hexadecimal', '0x10', false],
    ['range maximum', 10, true], ['range high', 11, false],
]) {
    for (const [kind, expression, expectedValid] of [
        ['minimum', 'requireFieldMin(value, 0, "invalid")', label === 'range high' ? true : valid],
        ['range', 'requireFieldRange(value, 0, 10, "invalid")', valid],
    ]) {
        cases.push({name: `numeric ${kind} ${label}`, expression, values: {value}, expected: expectedValid ? '' : 'invalid'});
    }
}
const profile = JSON.parse(fs.readFileSync(path.join(root, 'docs_factory/formfields.json'), 'utf8'));
const profileValues = {};
const profileHelp = [];
const profileTypes = {};
for (const section of Object.values(profile)) {
    if (!section || typeof section !== 'object') continue;
    for (const [name, field] of Object.entries(section)) {
        if (!field || typeof field !== 'object' || !field.type) continue;
        profileValues[name] = ['checkbox', 'checkbox_h'].includes(field.type)
            ? (Object.keys(field.options || {}).length === 1
                ? false : {...field.options})
            : '';
        profileTypes[name] = {type: field.type};
        if (typeof field.hlpMsg === 'string') {
            for (const match of field.hlpMsg.matchAll(/\{([^{}]+)\}/g)) {
                profileHelp.push({name, expression: match[1]});
            }
        }
    }
}
assert.ok(profileHelp.length >= 12, 'Current profile help expressions must be included.');
for (const [scenario, overrides] of [
    ['blank', {}],
    ['populated', {assn_name: 'Redwood Acres', formal_name: 'Redwood Acres HOA', assn_type: 'Homeowners Association'}],
    ['edge', {assn_name: '0', formal_name: 'éa', assn_type: 'Condominium'}],
    ['null', {assn_name: null, formal_name: null, assn_type: null}],
    ['Unicode', {assn_name: 'é😀', formal_name: 'Élan HOA', assn_type: 'HOMEOWNERS'}],
    ['quoted', {assn_name: 'O\'Brien "Acres"', formal_name: 'O\'Brien HOA', assn_type: 'homeowners'}],
    ['short name', {assn_name: 'AB', formal_name: '0', assn_type: ''}],
]) {
    for (const help of profileHelp) {
        cases.push({name: `profile ${scenario} ${help.name}`, expression: help.expression,
            values: {...profileValues, ...overrides},
            types: Object.fromEntries(Object.entries(profileTypes).map(([name, field]) => [name, field.type])),
            profileHelp: true});
    }
}

const backend = spawnSync(php, ['-r', `
    require 'vendor/autoload.php';
    require 'docs_factory/config.php';
    $catalog = getUnifiedTemplateFunctions();
    if (!isset($catalog['firstMatch'], $catalog['ifThenElse'])) {
        throw new RuntimeException('Conditional aliases must both be in the catalog.');
    }
    if ($catalog['firstMatch']['jsImplementation'] !== $catalog['ifThenElse']['jsImplementation']) {
        throw new RuntimeException('Conditional aliases must share the catalog implementation.');
    }
    $available = (new HOAKit\\TemplateExpressionHandler())->getAvailableFunctions();
    foreach (['firstMatch', 'ifThenElse', 'left', 'right'] as $name) {
        if (!in_array($name, $available, true)) throw new RuntimeException("Missing function: $name");
    }
    $cases = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
    $results = [];
    foreach ($cases as $case) {
        $handler = new HOAKit\\TemplateExpressionHandler();
        $handler->setVariableTypes($case['types'] ?? []);
        $result = $handler->evaluate($case['expression'], $case['values']);
        if (!empty($case['profileHelp'])) {
            $result['isolatedHelp'] = (new HOAKit\\FormHelpExpressionEvaluator())->evaluate(
                [$case['expression']], $case['values'], $case['types']
            )[0];
        }
        $results[] = $result;
    }
    echo json_encode($results, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
`], {cwd: root, input: JSON.stringify(cases), encoding: 'utf8'});
assert.equal(backend.status, 0, `Symfony comparison failed: ${backend.stderr}`);
const server = JSON.parse(backend.stdout);
assert.equal(server.length, cases.length);

let differences = 0;
const matched = new Set(['empty text', 'zero text', 'zero number', 'false', 'false literal', 'true', 'null',
    'numeric strings', 'numeric formatted field', 'numeric negative field', 'postal code text', 'postal code length',
    'association identifier text', 'untyped text preserved', 'explicit text type overrides profile', 'explicit unknown type overrides profile', 'largest safe integer',
    'numeric formatted text', 'numeric literals stay text', 'nested strings stay text',
    'checkbox selection by name', 'checkbox selection by value', 'checkbox multiple selections',
    'checkbox empty delimiter', 'checkbox no selections', 'checkbox empty map', 'checkbox only true selected',
    'checkbox invalid scalar', 'checkbox invalid null',
    'single checkbox checked', 'single checkbox unchecked',
    'ASCII length', 'Unicode length', 'emoji length', 'blank length', 'true length', 'false length',
    'case-insensitive search', 'Unicode search',
    'digit count phone', 'digit count punctuation', 'digit count zeroes', 'digit count null', 'digit count true', 'digit count false', 'digit count invalid object',
    'character count accented', 'character count emoji', 'character count whitespace', 'character count invalid object',
    'required length valid', 'required length invalid', 'required length accent short', 'required length emoji short',
    'required length two characters', 'required length decomposed', 'required length spaces', 'required length null',
    'required length zero number', 'required length zero text', 'required length true', 'required length object',
    'required minimum valid', 'required minimum default invalid', 'required range invalid',
    'required minimum null error', 'required range null error',
    'conditional true', 'conditional zero text', 'conditional numeric zero text', 'conditional untyped zero text', 'conditional literal zero text', 'conditional null',
    'conditional empty array', 'conditional populated array', 'conditional nonempty text',
    'chained conditional zero', 'chained conditional fallback', 'chained conditional no fallback', 'nested conditionals',
    'negative rounding', 'positive rounding', 'decimal tie positive', 'decimal tie negative', 'another decimal tie',
    'just below tie', 'just above negative tie', 'negative precision tie', 'negative precision below tie',
    'fractional precision', 'large positive precision', 'large negative precision', 'rounding overflow', 'numeric string rounding']);
for (const [index, test] of cases.entries()) {
    const symfony = server[index];
    if (test.error) assert.equal(symfony.success, false, `${test.name}: Symfony must reject the expression`);
    else if (!test.profileHelp) {
        assert.equal(symfony.success, true, `${test.name}: ${symfony.error}`);
        assert.deepEqual(symfony.result, test.expected, `${test.name}: Symfony result changed`);
    } else {
        assert.equal(symfony.success, true, `${test.name}: ${symfony.error}`);
        assert.equal(symfony.isolatedHelp.success, true, `${test.name}: ${symfony.isolatedHelp.error}`);
        assert.deepEqual(symfony.isolatedHelp.result, symfony.result,
            `${test.name}: Isolated help must match the authoritative Symfony handler`);
    }
    let js;
    try {
        context.fields = {...profileTypes};
        for (const [name, type] of Object.entries(test.types || {})) context.fields[name] = {type};
        const value = context.evaluateWithJavaScript(test.expression, test.values);
        js = {success: true, result: value};
    } catch (error) {
        js = {success: false, error: error.message};
    }
    const differs = symfony.success !== js.success ||
        (symfony.success && !Object.is(symfony.result, js.result));
    if (matched.has(test.name) || test.name.startsWith('profile ') || test.name.startsWith('numeric ') || test.name.startsWith('firstMatch ') || test.name.startsWith('text edge ')) {
        assert.equal(differs, false, `${test.name}: JavaScript must match Symfony`);
    }
    if (differs) {
        differences++;
        const describe = result => result.success
            ? JSON.stringify(result.result)
            : `ERROR: ${String(result.error).replace(/<[^>]*>/g, '').replace(/\s+/g, ' ').slice(0, 120)}`;
        console.log(`DIFF ${test.name}: Symfony=${describe(symfony)}; JavaScript=${describe(js)}`);
    }
}
context.fields = {amount: {type: 'number'}};
assert.throws(() => context.evaluateWithJavaScript('requireFieldLength(value, 1, "short")', {value: '\ud800'}),
    /valid Unicode text/, 'Unpaired surrogates must not be counted as valid characters.');
assert.throws(() => context.right(1, '\ud800'), /valid Unicode text/);
for (const count of [NaN, Infinity, -Infinity]) {
    assert.throws(() => context.left(count, 'abc'), /nonnegative whole-number count/);
}
for (const value of [Infinity, -Infinity, NaN]) {
    assert.equal(context.requireFieldMin(value, 0, 'invalid'), 'invalid');
    assert.equal(context.requireFieldRange(value, 0, 10, 'invalid'), 'invalid');
}
const originalValues = {amount: ' $1,200.50% '};
assert.equal(context.evaluateWithJavaScript('amount + 1', originalValues), 1201.5);
assert.equal(originalValues.amount, ' $1,200.50% ', 'Evaluation must not mutate the input snapshot.');
for (const value of ['9007199254740992', '9'.repeat(400)]) {
    assert.throws(() => context.evaluateWithJavaScript('amount', {amount: value}), /represented safely/);
}
context.fields = {amount: {value: '0'}, name: {value: 'Redwood'}};
assert.equal(context.evalExpressionsSync(null, 'test', 'Name: {name}.'), 'Name: Redwood.');
assert.equal(context.evalExpressionsSync(null, 'test', '{requireFieldMin(amount, 1, "Too low")}'), 'Too low');
const invalidSync = context.evalExpressionsSync(null, 'test', 'Bad: {unknown_field}.');
if (invalidSync === 'Bad: {unknown_field}.') {
    assert.equal(warnings.length, 1, 'An unresolved synchronous expression should be logged.');
    console.log('DIFF synchronous errors: unresolved expression remains in the displayed text');
}
(async () => {
    const rejected = server[cases.findIndex(test => test.name === 'unknown function')];
    assert.equal(rejected.success, false);
    context.callSymfonyProcessor = async () => {
        const error = new Error('Symfony rejected expression');
        error.authorFriendlyError = rejected.error;
        throw error;
    };
    const fallback = await context.evaluateExpression('notAFunction(1)', {});
    assert.equal(fallback.success, false, 'A Symfony expression rejection must not become a JavaScript success.');
    assert.equal(fallback.method, 'symfony-error');
    assert.equal(fallback.authorFriendlyError, rejected.error);
    console.log(`PASS ${cases.length} Symfony cases and synchronous consumers compared with production JavaScript; ${differences} direct differences reported`);
})().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
