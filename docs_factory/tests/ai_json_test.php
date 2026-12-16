<?php

/**
 * Reading JSON out of AI replies. The cases are the shapes that lost paid answers: a web-search
 * reply split into text blocks inside a string, prose around the object, several objects, fences.
 */

chdir(dirname(__DIR__, 2));
require_once 'docs_factory/utilities/ai_json.php';

$pass = 0;
$fail = 0;
$check = function (string $label, bool $ok, string $got = '') use (&$pass, &$fail) {
    if ($ok) {
        $pass++;
        echo "  PASS  $label\n";
    } else {
        $fail++;
        echo "  FAIL  $label  -> $got\n";
    }
};

echo "A: text blocks are joined as written\n";
$response = ['content' => [
    ['type' => 'text', 'text' => '{"act_found":"yes","scope_quote":"applies to all '],
    ['type' => 'text', 'text' => 'condominiums created after 2008","citations":[]', 'citations' => [['url' => 'x']]],
    ['type' => 'text', 'text' => ',"confidence":0.8}'],
]];
$joined = aiResponseTextForJson($response);
$check('blocks joined without separators', str_contains($joined, 'all condominiums created'), $joined);
$check('the object reads', (aiExtractJsonObject($joined, ['act_found'])['confidence'] ?? null) === 0.8);

echo "\nB: shapes that used to fail\n";
$cases = [
    'raw line break inside a string' => "{\"act_found\":\"yes\",\"notes\":\"line one\nline two\"}",
    'prose before and after' => "Here is what I found.\n{\"act_found\":\"no\",\"notes\":\"none\"}\nLet me know {if} needed.",
    'markdown fence' => "```json\n{\"act_found\":\"uncertain\"}\n```",
    'brace inside a string' => '{"act_found":"yes","notes":"see § 1-101 { draft }"}',
];
foreach ($cases as $label => $text) {
    $check($label, is_array(aiExtractJsonObject($text, ['act_found'])), json_encode(aiExtractJsonObject($text, ['act_found'])));
}
$two = '{"draft":true} then the answer {"act_found":"yes"}';
$check('of two objects, the one with the required keys', (aiExtractJsonObject($two, ['act_found'])['act_found'] ?? '') === 'yes');
$check('no object at all gives null', aiExtractJsonObject('No JSON here.', ['act_found']) === null);
$check('an object missing a required key gives null', aiExtractJsonObject('{"other":1}', ['act_found']) === null);

echo "\nC: a failed read is repaired by one tool-free call\n";
$client = new class {
    public array $calls = [];
    public function createMessage(array $messages, string $system, int $max): array
    {
        $this->calls[] = $messages;
        return ['ok' => true, 'response' => ['content' => [['type' => 'text', 'text' => '{"act_found":"yes","act_name":"Condominium Act"}']]]];
    }
};
$fixed = aiJsonRepair($client, 'sys', 'question', 'I found the Condominium Act but forgot the format.', ['act_found', 'act_name']);
$check('repair returns the object', ($fixed['act_name'] ?? '') === 'Condominium Act', json_encode($fixed));
$check('repair shows the model its own reply', ($client->calls[0][1]['role'] ?? '') === 'assistant' && count($client->calls) === 1);

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
