<?php

/**
 * Reader Doctor diagnosis loop (reader_doctor.php), offline with a scripted AI client. The proof gate's network checks
 * are avoided by an incident with no sources, so a rule can never pass here; what is tested is what the loop does
 * with each kind of answer, and that the AI cannot choose a rule's site, state, status or identity.
 */

chdir(dirname(__DIR__, 2));
require_once 'docs_factory/config.php';
require_once 'docs_factory/utilities/legal_maint.php';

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

final class ScriptedAiClient
{
    public array $prompts = [];
    public function __construct(private array $replies) {}
    public function createMessage(array $messages, string $system = '', int $maxTokens = 512, ?float $temperature = null): array
    {
        $this->prompts[] = (string)($messages[0]['content'] ?? '');
        $reply = array_shift($this->replies);
        if ($reply === null) return ['ok' => false];
        return ['ok' => true, 'response' => ['content' => [['type' => 'text', 'text' => is_string($reply) ? $reply : json_encode($reply)]]]];
    }
    public function resolveEffectiveModel(): string { return 'scripted'; }
}

$incident = ['id' => 'inc1', 'jurisdiction' => 'test/none', 'layer' => 'system', 'host' => 'code.example.gov', 'samples' => []];
$packet = ['incident' => $incident, 'samples' => [], 'comparison' => null, 'adapter' => null, 'code_context' => ['f' => 'function f() {}'], 'har' => []];

// The AI may not choose where a rule fetches from, which state it is for, or that it is already active.
$rule = readerNormalizeProposedRule(['host' => 'evil.example.com', 'jurisdiction' => 'us/xx', 'status' => 'active', 'id' => 'mine', 'per_section' => 1, 'fetch' => ['method' => 'GET'], 'shell' => 'rm -rf /'], $incident);
$check('a proposed rule takes the incident\'s site', $rule['host'] === 'code.example.gov');
$check('a proposed rule takes the incident\'s state', $rule['jurisdiction'] === 'test/none');
$check('a proposed rule is only proposed', $rule['status'] === 'proposed');
$check('a proposed rule gets its own id', $rule['id'] !== 'mine' && str_starts_with($rule['id'], 'r'));
$check('fields outside the schema are dropped', !isset($rule['shell']));

// A site problem: every attempt proposes a rule; none can be proved, so each failure goes back to the AI.
$siteAnswer = ['classification' => 'site_changed', 'explanation' => 'The site now loads its text from a data service.', 'proposed_rule' => ['path_prefix' => '/code', 'per_section' => true, 'fetch' => ['method' => 'GET', 'response' => 'html']], 'developer_report' => null];
$client = new ScriptedAiClient([$siteAnswer, $siteAnswer, $siteAnswer, $siteAnswer]);
$d = readerDiagnose($incident, $packet, $client);
$check('an unproved rule is tried at most three times', $d['attempts'] === READER_MAX_ATTEMPTS && count($client->prompts) === READER_MAX_ATTEMPTS, (string)$d['attempts']);
$check('each retry tells the AI why the last rule failed', str_contains($client->prompts[1], 'previous_attempts') && str_contains($client->prompts[1], 'no failing sources'));
$check('the first prompt carries no feedback', !str_contains($client->prompts[0], 'previous_attempts'));
$check('an unproved rule is reported as not passed', $d['ok'] && $d['classification'] === 'site_changed' && empty($d['proof']['passed']));

// Our own bug: no rule; the developer report is kept and nothing is retried.
$client = new ScriptedAiClient([['classification' => 'our_bug', 'explanation' => 'The reader stops at a label line.', 'proposed_rule' => null, 'developer_report' => "## Summary\nlooksLikeDifferentSectionHeading stops at \"Sec. 106.\""]]);
$d = readerDiagnose($incident, $packet, $client);
$check('a code problem asks once', $d['attempts'] === 1 && count($client->prompts) === 1);
$check('a code problem keeps the developer report', str_contains($d['developer_report'], 'looksLikeDifferentSectionHeading'));
$check('a code problem proposes no rule', $d['rule'] === null);

// An answer that is not JSON is retried; an unknown classification is treated as ours.
$client = new ScriptedAiClient(['Sorry, I cannot help.', ['classification' => 'aliens', 'explanation' => 'x', 'proposed_rule' => null]]);
$d = readerDiagnose($incident, $packet, $client);
$check('an unreadable answer is retried', $d['attempts'] === 2 && $d['ok']);
$check('an unknown classification counts as a code problem', $d['classification'] === 'our_bug');

// The prompt is told the packet is untrusted.
$check('the instructions treat the packet as untrusted data', str_contains(readerDiagnosisSystemPrompt(), 'UNTRUSTED DATA'));

// The developer report stands on its own: what happened, evidence, how to reproduce, the analysis, the rule tried.
$reported = [
    'id' => 'inc2', 'jurisdiction' => 'us/mi', 'host' => 'www.legislature.mi.gov',
    'samples' => [['citation' => 'MCL § 559.206', 'url' => 'https://www.legislature.mi.gov/Laws/MCL?objectName=mcl-559-206']],
    'evidence_summary' => [['citation' => 'MCL § 559.206', 'url' => 'https://www.legislature.mi.gov/Laws/MCL?objectName=mcl-559-206', 'live' => '200 text/html, 3424 chars', 'ours' => 'Page shows the section heading but no statutory text']],
    'history' => [['at' => '2026-10-12T08:00:00-07:00', 'event' => 'opened', 'detail' => '3 of 4 sources changed to "heading_only".']],
    'diagnosis' => ['classification' => 'our_bug', 'explanation' => 'The reader stops at the Act\'s own section label.', 'developer_report' => "## Root cause\nlooksLikeDifferentSectionHeading", 'last_rule_tried' => ['id' => 'r1', 'host' => 'www.legislature.mi.gov', 'extract' => ['ignore_lines' => ['^Sec\. \d+\.$']]], 'proof' => ['problems' => ['1 of 3 held sources still do not read']]],
];
$md = readerDeveloperReportMarkdown($reported);
$check('the report names the site and the state', str_contains($md, '# Reading problem on www.legislature.mi.gov (us/mi)'));
$check('the report gives the plain diagnosis', str_contains($md, 'stops at the Act\'s own section label'));
$check('the report gives commands that reproduce it', str_contains($md, 'reader_doctor_cli.php --url=') && str_contains($md, 'verifyCandidateContainsSection('));
$check('the report includes the analysis and the last rule tried with why it failed', str_contains($md, 'looksLikeDifferentSectionHeading') && str_contains($md, 'ignore_lines') && str_contains($md, 'still do not read'));
putenv('GITHUB_ISSUE_TOKEN');
$check('without GitHub settings no issue is attempted', readerGithubConfigured() === false && readerOpenGithubIssue('inc2')['ok'] === false);
putenv('GITHUB_ISSUE_TOKEN=x');
putenv('GITHUB_ISSUE_REPO=not a repo');
$check('a malformed repository name is not used', readerGithubConfigured() === false);
putenv('GITHUB_ISSUE_TOKEN=x');
putenv('GITHUB_ISSUE_REPO=ProAccess/HOA-Directors-Survival-Kit');
$check('with the settings present, the button follows the READER_GITHUB_ISSUES switch', defined('READER_GITHUB_ISSUES_ENABLED') && readerGithubConfigured() === READER_GITHUB_ISSUES_ENABLED);
if (!READER_GITHUB_ISSUES_ENABLED) $check('switched off, no issue is opened even with a token', readerOpenGithubIssue('inc2')['ok'] === false && str_contains(readerOpenGithubIssue('inc2')['error'], 'switched off'));
$check('the switch reads on/off words', filter_var('off', FILTER_VALIDATE_BOOLEAN) === false && filter_var('on', FILTER_VALIDATE_BOOLEAN) === true && filter_var('', FILTER_VALIDATE_BOOLEAN) === false);
putenv('GITHUB_ISSUE_TOKEN');
putenv('GITHUB_ISSUE_REPO');

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
