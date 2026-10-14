<?php

/**
 * The AI excerpt reader (ai_excerpt.php), offline with a scripted model: it decides where a cited section starts and
 * ends, its quotes are checked against the page, its anchors are reused for free, a disagreement with the code is
 * logged and never overturns the code's verdict, and switching reader re-baselines without a false "changed" alert.
 */

chdir(dirname(__DIR__, 2));
require_once 'docs_factory/config.php';
require_once 'docs_factory/utilities/legal_maint.php';
require_once 'docs_factory/utilities/source_integrity.php';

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

final class ScriptedExcerptClient
{
    public array $prompts = [];
    public function __construct(private array $replies) {}
    public function createMessage(array $messages, string $system = '', int $maxTokens = 512, ?float $temperature = null): array
    {
        $this->prompts[] = (string)($messages[0]['content'] ?? '');
        $reply = array_shift($this->replies);
        if ($reply === null) return ['ok' => false, 'error' => 'no scripted reply'];
        return ['ok' => true, 'response' => ['content' => [['type' => 'text', 'text' => json_encode($reply)]]]];
    }
    public function resolveEffectiveModel(): string { return 'scripted'; }
}

$log = sys_get_temp_dir() . '/ai_excerpt_test_' . getmypid() . '.jsonl';
@unlink($log);
aiExcerptLogPath($log);
// The citation answers and their log are the test's own: results must not depend on what the estate has already asked.
$citBasePath = sys_get_temp_dir() . '/ai_citation_base_' . getmypid() . '.json';
$citLogPath = sys_get_temp_dir() . '/ai_citation_log_' . getmypid() . '.jsonl';
@unlink($citBasePath);
@unlink($citLogPath);
aiCitationTokensPath($citBasePath);
aiCitationLogPath($citLogPath);
aiExcerptEnabled(true);

// A South Carolina chapter page: the code's reader ran on through the next sections (they are in capitals).
$sc = "South Carolina Code of Laws\nCHAPTER 30\nHomeowners Association Act\n"
    . "SECTION 27-30-140. Annual budget increases; notice requirements. (1) Before a homeowners association may take action to increase the annual budget, it must provide notice. (2) The provisions of this section do not apply to a homeowners association that is incorporated under the South Carolina Nonprofit Corporation Act.\n"
    . "HISTORY: 2018 Act No. 255.\n"
    . "SECTION 27-30-150. Assessments. An association may levy assessments for a share of real estate taxes and insurance.\n"
    . "Legislative Services Agency footer, updated " . date('Y-m-d') . "\n";
$scUrl = 'https://www.scstatehouse.gov/code/t27c030.php';
$scCitation = 'S.C. Code Ann. § 27-30-140';
$codeCheck = ['contains' => true, 'reason' => '', 'excerpt' => substr($sc, strpos($sc, 'SECTION 27-30-140')), 'found_sections' => ['27-30-140'], 'missing_sections' => [], 'content_hash' => 'x'];
$located = ['found' => true, 'page_kind' => 'section_text', 'start_quote' => 'SECTION 27-30-140. Annual budget increases; notice requirements. (1) Before',
    'end_quote' => 'incorporated under the South Carolina Nonprofit Corporation Act.', 'version_note' => '', 'notes' => ''];

// --- Locating quotes ------------------------------------------------------------------------------------------------
$toc = "Contents\n§ 9-1. Short title §9-2. Definitions\n§ 9-1. Short title This act is the Example Act and it applies to every association.\n§ 9-2. Definitions In this act:";
$loc = aiExcerptLocate($toc, '§ 9-1. Short title', 'applies to every association.');
$check('the section starts at the heading nearest before its end, not in the contents list', $loc['end_ok'] && str_starts_with($loc['span'], '§ 9-1. Short title This act'), $loc['span']);
$check('a quote that is not on the page is not located', !aiExcerptLocate($toc, '§ 9-1. Short title This is invented', 'every association.')['start_ok']);
$check('curly quotes and spacing do not stop a quote matching', aiExcerptLocate("A unit owner\u{2019}s  rights\u{00A0}are set", "A unit owner's rights are", 'are set')['end_ok']);
$check('a span must name its section near the start', aiExcerptSpanNamesSection('§ 27-30-140. Annual budget', '27-30-140') && !aiExcerptSpanNamesSection('Annual budget increases only', '27-30-140'));
[$small, $win] = aiExcerptPageForModel('short page', '1-1');
$check('a small page is sent whole', $small === 'short page' && $win === false);
$big = str_repeat("Some other text 5-201 is cited here. ", 6000) . "\n§ 5-201. Heading of the section. The operative words of the section.\n" . str_repeat('filler ', 30000);
[$sent, $win] = aiExcerptPageForModel($big, '5-201', 20000);
$check('a large page is cut to windows that include the section\'s own heading', $win && str_contains($sent, '§ 5-201. Heading of the section'));

// Spacing differences between the plain text and the block text of the same page do not stop a quote matching.
$check('a quote matches across a missing space', aiExcerptFind('general standards of conduct for directors. A. A director shall', 'directors.A. A director') !== null);
$check('and across an added space, ignoring case', aiExcerptFind('Section 5. Quorum.A majority', 'quorum. A MAJORITY') !== null);
$check('a different quote still does not match', aiExcerptFind('the board may levy fines', 'the board may not levy fines') === null);
// A section number is matched on its own when large pages are cut into windows.
$nv = str_repeat('x ', 90000) . "\nNRS 116.31095 Board meetings. Other text " . str_repeat('y ', 40000) . "\nNRS 116.3109 Quorum. Unless the bylaws provide otherwise, a quorum is present.\n" . str_repeat('z ', 40000);
[$sent] = aiExcerptPageForModel($nv, '116.3109', 30000);
$check('"116.3109" is not taken for "116.31095" when choosing windows', str_contains($sent, 'NRS 116.3109 Quorum') && !str_contains($sent, '116.31095 Board'));
// The AI reads block text from the markup when the page had markup (the plain text lost Virginia's section pages).
sourceFetchedPageText('https://example.gov/va', 'Va. Code § 55.1-1800. Definitions', "<div title='Chapter 18. Owners' Association Act'>§ 55.1-1800. Definitions</div><p>As used in this chapter, \"association\" means the owners.</p>");
$check('the AI reads block text from the page\'s markup when there is markup', str_contains(aiExcerptPageText('https://example.gov/va'), 'As used in this chapter'));
sourceFetchedPageText('https://example.gov/pdf', 'PDF text of § 1-1. Title.', '');
$check('and the plain text when there is none (a PDF)', aiExcerptPageText('https://example.gov/pdf') === 'PDF text of § 1-1. Title.');

// --- Asking the model ------------------------------------------------------------------------------------------------
$client = new ScriptedExcerptClient([$located]);
$a = aiExcerptAsk($client, $scCitation, '27-30-140', $sc);
$check('a located section is verified and cut by the code', $a['verified'] && str_ends_with($a['span'], 'Nonprofit Corporation Act.') && !str_contains($a['span'], '27-30-150'), $a['span']);
$client = new ScriptedExcerptClient([['start_quote' => 'SECTION 27-30-140. Annual budget increases and other made-up words'] + $located, $located]);
$a = aiExcerptAsk($client, $scCitation, '27-30-140', $sc);
$check('a quote not on the page gets one retry, with the reason', $a['verified'] && count($client->prompts) === 2 && str_contains($client->prompts[1], 'does not appear verbatim'));
$client = new ScriptedExcerptClient([['start_quote' => 'Before a homeowners association may take action'] + $located]);
$a = aiExcerptAsk($client, $scCitation, '27-30-140', $sc);
$check('a span that does not name the section is not accepted', !$a['verified']);

// --- Reviewing a page during screening ---------------------------------------------------------------------------------
sourceFetchedPageText($scUrl, $sc);
$source = ['citation' => $scCitation, 'url' => $scUrl];
aiExcerptClient(new ScriptedExcerptClient([$located]), true);
$r = aiExcerptReview($source, $scUrl, $scCitation, $codeCheck);
$check('the AI span replaces the code\'s excerpt', $r['method'] === AI_EXCERPT_METHOD && !str_contains($r['check']['excerpt'], '27-30-150') && $r['check']['content_hash'] === hash('sha256', $r['check']['excerpt']));
$check('its quotes are kept as an anchor for this page, by section', ($r['anchor']['27-30-140']['status'] ?? '') === 'located' && ($r['anchor']['27-30-140']['token'] ?? '') === '27-30-140' && ($r['anchor']['27-30-140']['version'] ?? 0) === AI_EXCERPT_VERSION);
$logged = is_file($log) ? array_map(static fn($l) => json_decode($l, true), file($log, FILE_IGNORE_NEW_LINES)) : [];
$check('the code\'s overrun is logged as a test case for its reader', ($logged[0]['kind'] ?? '') === 'code_longer' && str_contains($logged[0]['code_tail'] ?? '', 'footer'), json_encode($logged[0] ?? []));

// The next screening: the footer date changed, the section did not. The anchor finds it again without asking.
$source['excerpt_anchors'][$scUrl] = $r['anchor'];
$next = str_replace('updated ' . date('Y-m-d'), 'updated 2099-01-01', $sc);
sourceFetchedPageText($scUrl, $next);
$silent = new ScriptedExcerptClient([]);
aiExcerptClient($silent, true);
$r2 = aiExcerptReview($source, $scUrl, $scCitation, $codeCheck);
$check('a stored anchor is reused without asking the model', count($silent->prompts) === 0 && $r2['method'] === AI_EXCERPT_METHOD);
$check('and gives the same excerpt when only the footer changed', $r2['check']['content_hash'] === $r['check']['content_hash']);
// An amendment inside the section is still seen: the text between the quotes changed.
$amended = str_replace('it must provide notice', 'it must provide thirty days\' notice', $sc);
sourceFetchedPageText($scUrl, $amended);
$r3 = aiExcerptReview($source, $scUrl, $scCitation, $codeCheck);
$check('an amendment between the quotes changes the excerpt, still for free', count($silent->prompts) === 0 && $r3['check']['content_hash'] !== $r['check']['content_hash'] && str_contains($r3['check']['excerpt'], 'thirty days'));

// The code missed the section; the AI finds it.
sourceFetchedPageText($scUrl, $sc);
aiExcerptClient(new ScriptedExcerptClient([$located]), true);
$missed = ['contains' => false, 'reason' => 'The cited section does not appear on this page as a locatable section heading.', 'excerpt' => '', 'found_sections' => [], 'missing_sections' => ['27-30-140']];
$r = aiExcerptReview(['citation' => $scCitation, 'url' => $scUrl], $scUrl, $scCitation, $missed);
$check('a section the code missed is found by the AI', !empty($r['check']['contains']) && $r['check']['reason'] === '' && $r['method'] === AI_EXCERPT_METHOD);

// The code found it; the AI says the page is only a summary. The code's verdict stands; the dispute is noted.
aiExcerptClient(new ScriptedExcerptClient([['found' => false, 'page_kind' => 'summary', 'start_quote' => '', 'end_quote' => '', 'version_note' => '', 'notes' => 'A manual.']]), true);
$r = aiExcerptReview(['citation' => $scCitation, 'url' => $scUrl], $scUrl, $scCitation, $codeCheck);
$check('the AI never overturns a section the code found', !empty($r['check']['contains']) && $r['check']['excerpt'] === $codeCheck['excerpt'] && $r['method'] === 'code');
$a = $r['anchor']['27-30-140'] ?? [];
$check('the disagreement is kept on the anchor, with a date to ask again', ($a['status'] ?? '') === 'not_found' && !empty($a['disputes_code']) && ($a['page_kind'] ?? '') === 'summary' && ($a['notes'] ?? '') === 'A manual.' && strtotime($a['retry_after']) > time());
$silent = new ScriptedExcerptClient([]);
aiExcerptClient($silent, true);
$r = aiExcerptReview(['citation' => $scCitation, 'url' => $scUrl, 'excerpt_anchors' => [$scUrl => $r['anchor']]], $scUrl, $scCitation, $codeCheck);
$check('and is not paid for again before that date', count($silent->prompts) === 0 && $r['method'] === 'code');

// A citation of several sections: each one the code found on this page is located, and the spans are joined in order.
$multi = 'S.C. Code §§ 27-30-140, 27-30-150';
$sec150 = ['found' => true, 'page_kind' => 'section_text', 'start_quote' => 'SECTION 27-30-150. Assessments. An association may levy',
    'end_quote' => 'a share of real estate taxes and insurance.', 'version_note' => '', 'notes' => ''];
$multiCheck = ['found_sections' => ['27-30-140', '27-30-150']] + $codeCheck;
aiExcerptClient($two = new ScriptedExcerptClient([$located, $sec150]), true);
$r = aiExcerptReview(['citation' => $multi, 'url' => $scUrl], $scUrl, $multi, $multiCheck);
$check('each section of a multi-section citation is located, and the spans are joined', $r['method'] === AI_EXCERPT_METHOD && count($two->prompts) === 2
    && str_contains($r['check']['excerpt'], 'Nonprofit Corporation Act.') && str_contains($r['check']['excerpt'], 'taxes and insurance.') && !str_contains($r['check']['excerpt'], 'footer'), $r['check']['excerpt']);
$check('with an anchor kept for each section', array_keys($r['anchor']) === ['27-30-140', '27-30-150']);
aiExcerptClient($one = new ScriptedExcerptClient([$located, ['found' => false, 'page_kind' => 'other', 'start_quote' => '', 'end_quote' => '', 'version_note' => '', 'notes' => '']]), true);
$r = aiExcerptReview(['citation' => $multi, 'url' => $scUrl], $scUrl, $multi, $multiCheck);
$check('if any section is not located, the code\'s excerpt is kept for now', $r['method'] === 'code' && $r['check']['excerpt'] === $codeCheck['excerpt']);
$check('and the located one is remembered', ($r['anchor']['27-30-140']['status'] ?? '') === 'located' && ($r['anchor']['27-30-150']['status'] ?? '') === 'not_found');
$silent = new ScriptedExcerptClient([]);
aiExcerptClient($silent, true);
$r = aiExcerptReview(['citation' => $multi], $scUrl, $multi, ['found_sections' => []] + $codeCheck);
$check('a section the code did not find on this page is not asked about (it is usually on another of the source\'s pages)', count($silent->prompts) === 0 && $r['method'] === 'code');
aiExcerptClient(new ScriptedExcerptClient([$located]), true);
$r = aiExcerptReview(['citation' => $multi, 'url' => $scUrl], $scUrl, $multi, ['found_sections' => ['27-30-140']] + $codeCheck);
$check('a section of a multi-section citation not on this page is noted as such', ($r['anchor']['27-30-150']['status'] ?? '') === 'not_on_page');
$check('and is then not counted as owed', aiExcerptReadsOwed(['citation' => $multi, 'url' => $scUrl, 'excerpt_anchors' => [$scUrl => $r['anchor']]]) === 0);
$check('the first version\'s single anchor is still read', aiExcerptAnchorsFor(['excerpt_anchors' => [$scUrl => ['token' => '27-30-140', 'status' => 'located']]], $scUrl) === ['27-30-140' => ['token' => '27-30-140', 'status' => 'located']]);

// Not for the AI: a site-specific reader, or the switch off.
$check('a page read through a site-specific reader is left alone', !aiExcerptApplies('https://alison.legislature.state.al.us/code-of-alabama?section=35-20-11', 'Ala. Code § 35-20-11'));
aiExcerptEnabled(false);
$check('with the switch off nothing is asked', aiExcerptReview(['citation' => $scCitation], $scUrl, $scCitation, $codeCheck)['method'] === 'code' && count($silent->prompts) === 0);
aiExcerptEnabled(true);

// What is still owed, for the estimate: one read per cited section.
$check('a source with no anchor owes a read', aiExcerptReadsOwed(['citation' => $scCitation, 'url' => $scUrl]) === 1);
$check('a multi-section citation owes one read per section', aiExcerptReadsOwed(['citation' => $multi, 'url' => $scUrl]) === 2);
$check('a located anchor owes nothing', aiExcerptReadsOwed(['citation' => $scCitation, 'url' => $scUrl, 'excerpt_anchors' => [$scUrl => ['status' => 'located', 'version' => AI_EXCERPT_VERSION, 'token' => '27-30-140']]]) === 0);
$check('an anchor from an older reader owes a read', aiExcerptReadsOwed(['citation' => $scCitation, 'url' => $scUrl, 'excerpt_anchors' => [$scUrl => ['27-30-140' => ['status' => 'located', 'version' => AI_EXCERPT_VERSION - 1, 'token' => '27-30-140']]]]) === 1);

// --- A disputed page is shown to a person, who can keep the source ---------------------------------------------------------
$disputed = ['citation' => 'Nev. Rev. Stat. § 116.31152', 'url' => 'https://red.nv.gov/manual.pdf', 'admission_status' => 'admitted', 'link_status' => 'ok',
    // Already searched for an official page, so no automatic fix is left and a person decides.
    'official_upgrade' => ['probe_checked_at' => date('c'), 'probe_result' => 'none_found'],
    'excerpt_anchors' => ['https://red.nv.gov/manual.pdf' => ['116.31152' => ['status' => 'not_found', 'disputes_code' => true, 'page_kind' => 'summary', 'notes' => 'An educational manual that paraphrases the statute.', 'version' => AI_EXCERPT_VERSION, 'token' => '116.31152']]]];
$open = aiExcerptOpenDisputes($disputed);
$check('an open dispute is listed', count($open) === 1 && $open[0]['page_kind'] === 'summary');
$dj = 'test/ai-dispute-' . getmypid();
$ddir = systemBase() . '/jurisdictions/' . $dj;
@mkdir($ddir, 0775, true);
file_put_contents($ddir . '/rules.json', json_encode(['jurisdiction_label' => 'Dispute Test', 'sources' => [$disputed]]));
$findings = array_values(array_filter(sourceIntegrityFindings($dj, 'system'), static fn($f) => str_starts_with($f['code'], 'ai_disputes_page')));
$check('with every automatic fix used up, the report says the check sets it aside, and asks nothing of a person', count($findings) === 1 && $findings[0]['code'] === 'ai_disputes_page_autofix' && $findings[0]['severity'] === 'info', json_encode($findings));
$check('the classifier calls that setting it aside', sourceIntegrityDisputeAutoFix($dj, [$disputed], 0, 'https://red.nv.gov/manual.pdf', []) === 'set_aside');
$settledDispute = sourceIntegritySettleExhaustedSources($dj, 'system', true);
$afterSettle = loadRulesJson($dj, 'system')['sources'][0];
$check('and the check does: set aside so a search may find a page that shows the section', count($settledDispute['rejected']) === 1 && $afterSettle['admission_rejected_by'] === 'auto_exhausted' && str_contains($afterSettle['admission_rejected_reason'], 'does not print the cited section'), json_encode($settledDispute));
$check('it is not brought straight back because the code\'s reader found the number', sourceIntegritySettleExhaustedSources($dj, 'system', true)['restored'] === [] && loadRulesJson($dj, 'system')['sources'][0]['admission_status'] === 'rejected');
$cleared = $afterSettle;
$cleared['excerpt_anchors']['https://red.nv.gov/manual.pdf']['116.31152'] = ['status' => 'located', 'version' => AI_EXCERPT_VERSION, 'token' => '116.31152'];
file_put_contents($ddir . '/rules.json', json_encode(['jurisdiction_label' => 'Dispute Test', 'sources' => [$cleared]]));
$check('it returns by itself once the AI reader finds the text there', count(sourceIntegritySettleExhaustedSources($dj, 'system', true)['restored']) === 1);
// A person still decides when the source holds another cited section's text: setting it aside would lose that.
$twoSections = $disputed;
$twoSections['citation'] = 'Nev. Rev. Stat. §§ 116.31152, 116.31153';
$twoSections['excerpt_anchors']['https://red.nv.gov/manual.pdf']['116.31153'] = ['status' => 'located', 'version' => AI_EXCERPT_VERSION, 'token' => '116.31153'];
file_put_contents($ddir . '/rules.json', json_encode(['jurisdiction_label' => 'Dispute Test', 'sources' => [$twoSections]]));
$findings = array_values(array_filter(sourceIntegrityFindings($dj, 'system'), static fn($f) => $f['code'] === 'ai_disputes_page'));
$check('a source that holds another section\'s text is left to a person', count($findings) === 1 && $findings[0]['severity'] === 'review' && str_contains($findings[0]['repair'], 'Keep this source'), json_encode($findings));
$check('and is not set aside', sourceIntegritySettleExhaustedSources($dj, 'system', true)['rejected'] === []);
file_put_contents($ddir . '/rules.json', json_encode(['jurisdiction_label' => 'Dispute Test', 'sources' => [$disputed]]));
$kept = $disputed;
$check('keeping the source closes the dispute', aiExcerptKeepDisputedSource($kept, 'tester') === 1 && aiExcerptOpenDisputes($kept) === []);
file_put_contents($ddir . '/rules.json', json_encode(['jurisdiction_label' => 'Dispute Test', 'sources' => [$kept]]));
$check('and the finding is gone', array_filter(sourceIntegrityFindings($dj, 'system'), static fn($f) => $f['code'] === 'ai_disputes_page') === []);
$check('and the page is not asked about again for years', strtotime($kept['excerpt_anchors']['https://red.nv.gov/manual.pdf']['116.31152']['retry_after']) > time() + 3000 * 86400);

// Another source that already holds the section makes the disputed one redundant, and the finding says which.
$locatedAnchor = static fn(string $url): array => [$url => ['116.31152' => ['status' => 'located', 'version' => AI_EXCERPT_VERSION, 'token' => '116.31152']]];
$officialUrl = 'https://www.leg.state.nv.us/nrs/nrs-116.html#NRS116Sec31152';
$official = ['citation' => 'NRS 116.31152', 'url' => $officialUrl, 'admission_status' => 'admitted', 'link_status' => 'ok', 'topic_keys' => ['reserves/study_requirement'], 'excerpt_anchors' => $locatedAnchor($officialUrl)];
$unproven = ['citation' => 'NRS 116.31152', 'url' => 'https://example.gov/e', 'admission_status' => 'admitted', 'link_status' => 'ok'];
$rejectedCopy = ['citation' => 'NRS 116.31152', 'url' => 'https://example.gov/a', 'admission_status' => 'rejected', 'link_status' => 'ok'] + $official;
$brokenCopy = ['citation' => 'NRS 116.31152', 'url' => 'https://example.gov/b', 'admission_status' => 'admitted', 'link_status' => 'not_found'] + $official;
$other = ['citation' => 'NRS 116.3115', 'url' => 'https://example.gov/c', 'admission_status' => 'admitted', 'link_status' => 'ok'] + $official;
$copies = sourceIntegrityOtherCopies([$disputed, $official, $rejectedCopy, $brokenCopy, $other, $disputed, $unproven], 0, '116.31152');
$check('a source read successfully that cites the same section is named, numbered as the list numbers it', $copies === ['#2 (www.leg.state.nv.us)'], json_encode($copies));
$check('a rejected or unreadable one, another section, a source with its own dispute, and one never shown to hold the text are not', count($copies) === 1);
$check('a bare small number is too common to say it is the same section', sourceIntegrityOtherCopies([$disputed, ['citation' => 'NRS § 6', 'link_status' => 'ok', 'url' => 'https://example.gov/d']], 0, '6') === []);
file_put_contents($ddir . '/rules.json', json_encode(['jurisdiction_label' => 'Dispute Test', 'sources' => [$disputed, $official]]));
$covered = array_values(array_filter(sourceIntegrityFindings($dj, 'system'), static fn($f) => str_starts_with($f['code'], 'ai_disputes_page')));
$check('fully covered elsewhere, it is reported as a fix the check makes by itself', count($covered) === 1 && $covered[0]['code'] === 'ai_disputes_page_autofix' && $covered[0]['severity'] === 'info', json_encode($covered));
$ownTopic = $twoSections + ['topic_keys' => ['reserves/only_here']];
file_put_contents($ddir . '/rules.json', json_encode(['jurisdiction_label' => 'Dispute Test', 'sources' => [$ownTopic, $official]]));
$covered = array_values(array_filter(sourceIntegrityFindings($dj, 'system'), static fn($f) => str_starts_with($f['code'], 'ai_disputes_page')));
$check('with a subject only it carries and a section it holds, a person decides, and is told which sources hold the disputed one', count($covered) === 1 && $covered[0]['code'] === 'ai_disputes_page' && str_contains($covered[0]['repair'], '#2 (www.leg.state.nv.us)') && str_contains($covered[0]['repair'], 'Keep this source'), json_encode($covered));

// A disputed source whose every section and topic is held elsewhere is set aside automatically; otherwise it is left to a person.
$disputed['topic_keys'] = ['reserves/study_requirement'];
$preview = sourceIntegrityRejectRedundantDisputes($dj, 'system', false);
file_put_contents($ddir . '/rules.json', json_encode(['jurisdiction_label' => 'Dispute Test', 'sources' => [$disputed, $official]]));
$preview = sourceIntegrityRejectRedundantDisputes($dj, 'system', false);
$check('a preview names it and changes nothing', count($preview) === 1 && $preview[0]['index'] === 0 && loadRulesJson($dj, 'system')['sources'][0]['admission_status'] === 'admitted', json_encode($preview));
$rejected = sourceIntegrityRejectRedundantDisputes($dj, 'system', true);
$after = loadRulesJson($dj, 'system')['sources'];
$check('it is rejected, with who, when and why recorded', count($rejected) === 1 && $after[0]['admission_status'] === 'rejected' && $after[0]['admission_rejected_by'] === 'auto_redundant' && str_contains($after[0]['admission_rejected_reason'], '#2 (www.leg.state.nv.us)'), json_encode($after[0]['admission_rejected_by'] ?? null));
$check('the covering source is untouched', $after[1]['admission_status'] === 'admitted');
sourceIntegritySettleExhaustedSources($dj, 'system', true);
$check('no repair step restores it by itself', loadRulesJson($dj, 'system')['sources'][0]['admission_rejected_by'] === 'auto_redundant');
$check('and the finding is gone', array_filter(sourceIntegrityFindings($dj, 'system'), static fn($f) => $f['code'] === 'ai_disputes_page') === []);

$noTopic = $official;
$noTopic['topic_keys'] = ['reserves/other_subject'];
file_put_contents($ddir . '/rules.json', json_encode(['jurisdiction_label' => 'Dispute Test', 'sources' => [$disputed, $noTopic]]));
$check('a subject only the disputed source carries keeps it, so no subject loses its source', sourceIntegrityRejectRedundantDisputes($dj, 'system', true) === [] && loadRulesJson($dj, 'system')['sources'][0]['admission_status'] === 'admitted');
$two = $disputed;
$two['citation'] = 'NRS 116.31152 and NRS 116.3115';
file_put_contents($ddir . '/rules.json', json_encode(['jurisdiction_label' => 'Dispute Test', 'sources' => [$two, $official]]));
$check('a section no other source holds keeps it too', sourceIntegrityRejectRedundantDisputes($dj, 'system', true) === []);
file_put_contents($ddir . '/rules.json', json_encode(['jurisdiction_label' => 'Dispute Test', 'sources' => [$disputed, $unproven]]));
$check('a copy never shown to hold the text does not count', sourceIntegrityRejectRedundantDisputes($dj, 'system', true) === []);
$keptByPerson = $disputed;
aiExcerptKeepDisputedSource($keptByPerson, 'tester');
file_put_contents($ddir . '/rules.json', json_encode(['jurisdiction_label' => 'Dispute Test', 'sources' => [$keptByPerson, $official]]));
$check('a source a person chose to keep is never rejected', sourceIntegrityRejectRedundantDisputes($dj, 'system', true) === []);

// A section that does not exist (us/nh "§ 356", written by a splitting fault) is held by no source, yet nothing is lost
// once its page was found not to hold it, no official page could be found, and every subject is held elsewhere.
$nhUrl = 'https://static1.squarespace.com/nh-condo-act.pdf';
$nhBad = ['citation' => 'N.H. Rev. Stat. Ann § 356', 'url' => $nhUrl, 'admission_status' => 'admitted', 'link_status' => 'ok',
    'topic_keys' => ['meetings/notice_requirement', 'meetings/virtual_meetings'],
    'official_upgrade' => ['probe_checked_at' => date('c'), 'probe_result' => 'none_found'],
    'excerpt_anchors' => [$nhUrl => ['356' => ['status' => 'not_found', 'disputes_code' => true, 'page_kind' => 'other', 'notes' => 'No section numbered 356.', 'version' => AI_EXCERPT_VERSION, 'token' => '356']]]];
$holder = static function (string $section, string $topic): array {
    $url = 'https://gc.nh.gov/rsa/html/356-B/356-B-' . $section . '.htm';
    return ['citation' => 'N.H. Rev. Stat. Ann. § ' . $section, 'url' => $url, 'admission_status' => 'admitted', 'link_status' => 'ok', 'topic_keys' => [$topic],
        'excerpt_anchors' => [$url => [$section => ['status' => 'located', 'version' => AI_EXCERPT_VERSION, 'token' => $section]]]];
};
$nhSources = [$nhBad, $holder('356-B:37-a', 'meetings/notice_requirement'), $holder('356-B:37-b', 'meetings/virtual_meetings')];
$nhPlan = sourceIntegrityRedundantDisputePlan($nhSources);
$check('set aside when every subject is held elsewhere and no official page was found', isset($nhPlan[0]) && !empty($nhPlan[0]['by_topic']), json_encode($nhPlan));
$check('the reason names the sources that hold its subjects', sourceIntegrityRedundantLabels($nhSources, 0, $nhPlan[0] ?? []) === ['#2 (gc.nh.gov)', '#3 (gc.nh.gov)']);
$check('and the check calls it a fix it makes by itself', sourceIntegrityDisputeAutoFix('test/none', $nhSources, 0, $nhUrl, $nhPlan) === 'redundant');
$check('not while a subject has no other source', sourceIntegrityRedundantDisputePlan([$nhBad, $holder('356-B:37-a', 'meetings/notice_requirement')]) === []);
$unsearchedNh = $nhBad;
unset($unsearchedNh['official_upgrade']);
$check('not before the official page has been searched for', sourceIntegrityRedundantDisputePlan([$unsearchedNh, $nhSources[1], $nhSources[2]]) === []);
$unproven = $holder('356-B:37-b', 'meetings/virtual_meetings');
$unproven['excerpt_anchors'] = [];
$check('not when a subject\'s other source was never shown to hold its text', sourceIntegrityRedundantDisputePlan([$nhBad, $nhSources[1], $unproven]) === []);

$unsearched = $disputed;
unset($unsearched['official_upgrade']);
file_put_contents($ddir . '/rules.json', json_encode(['jurisdiction_label' => 'Dispute Test', 'sources' => [$unsearched]]));
$check('a disputed page with no official page searched for yet is left to the check\'s search', sourceIntegrityDisputeAutoFix($dj, [$unsearched], 0, 'https://red.nv.gov/manual.pdf', []) === 'search');

// A disputed link next to a link that shows the text (Colorado's bar-journal article beside the official Title 38 PDF) is
// removed by itself; the source, and its proven link, stay.
$coOfficial = 'https://content.leg.colorado.gov/sites/default/files/images/olls/crs2024-title-38.pdf';
$coArticle = 'https://cl.cobar.org/wp-content/uploads/2021/05/CL_June21_Feat1.pdf';
$coSource = ['citation' => 'C.R.S. § 38-33.3-303(2)', 'url' => $coOfficial . '|' . $coArticle, 'admission_status' => 'admitted', 'link_status' => 'ok',
    'topic_keys' => ['fiduciary/liability_exposure'],
    'link_url_status' => [$coOfficial => ['status' => 'ok'], $coArticle => ['status' => 'ok']],
    'excerpt_anchors' => [
        $coOfficial => ['38-33.3-303' => ['status' => 'located', 'version' => AI_EXCERPT_VERSION, 'token' => '38-33.3-303']],
        $coArticle => ['38-33.3-303' => ['status' => 'not_found', 'disputes_code' => true, 'page_kind' => 'summary', 'notes' => 'The article paraphrases the section.', 'version' => AI_EXCERPT_VERSION, 'token' => '38-33.3-303']],
    ]];
$removable = sourceDisputedAlternateUrlsRemovable($coSource, $coSource['link_url_status']);
$check('the article is removable because the official link shows the section', count($removable) === 1 && $removable[0]['url'] === $coArticle && $removable[0]['replaced_by'] === $coOfficial, json_encode($removable));
$check('a check of the state calls it a fix the check makes by itself', sourceIntegrityDisputeAutoFix('test/none', [$coSource], 0, $coArticle, []) === 'drop_link');
$check('such a source is never set aside as redundant: its own link is good', sourceIntegrityRedundantDisputePlan([$coSource, $official + ['citation' => 'C.R.S. § 38-33.3-303']]) === []);
$coAfter = $coSource;
$coRemoved = sourceRemoveDisputedAlternateUrls($coAfter, $coAfter['link_url_status'], date('c'));
$check('removing it leaves the official link and the source admitted', $coAfter['url'] === $coOfficial && $coAfter['admission_status'] === 'admitted' && !isset($coAfter['excerpt_anchors'][$coArticle]));
$check('the removed page is kept on record as commentary', count($coRemoved) === 1 && $coAfter['replaced_urls'][0]['kind'] === 'commentary_link_removed' && $coAfter['replaced_urls'][0]['url'] === $coArticle);
$check('and the dispute is gone with it', aiExcerptOpenDisputes($coAfter) === []);
$unprovenSibling = $coSource;
$unprovenSibling['excerpt_anchors'][$coOfficial]['38-33.3-303']['status'] = 'not_found';
$check('without a link that shows the text, nothing is removed', sourceDisputedAlternateUrlsRemovable($unprovenSibling, $unprovenSibling['link_url_status']) === []);
$brokenSibling = $coSource;
$brokenSibling['link_url_status'][$coOfficial]['status'] = 'section_missing';
$check('nor when that link no longer reads', sourceDisputedAlternateUrlsRemovable($brokenSibling, $brokenSibling['link_url_status']) === []);
$onlyLink = $coSource;
$onlyLink['url'] = $coArticle;
$check('a source whose only link is disputed keeps it', sourceDisputedAlternateUrlsRemovable($onlyLink, $onlyLink['link_url_status']) === []);
$keptLink = $coSource;
aiExcerptKeepDisputedSource($keptLink, 'tester');
$check('a link a person chose to keep is never removed', sourceDisputedAlternateUrlsRemovable($keptLink, $keptLink['link_url_status']) === []);

// A second link that was read and no longer shows the section is removed the same way; one the app could not read is left
// alone and not reported (us/ca: leginfo refused the app while california.public.law showed § 5300, 2026-10-14).
$caPublic = 'https://california.public.law/codes/civil_code_section_5300';
$caOfficial = 'https://leginfo.legislature.ca.gov/faces/codes_displaySection.xhtml?lawCode=CIV&sectionNum=5300.';
$caSource = ['citation' => 'Cal. Civ. Code § 5300', 'url' => $caPublic . '|' . $caOfficial, 'admission_status' => 'admitted', 'link_status' => 'ok', 'topic_keys' => ['finance/budget'],
    'link_url_status' => [$caPublic => ['status' => 'ok'], $caOfficial => ['status' => 'blocked', 'detail' => 'HTTP 403']],
    'excerpt_anchors' => [$caPublic => ['5300' => ['status' => 'located', 'version' => AI_EXCERPT_VERSION, 'token' => '5300']]]];
$check('a link the app could not read is not removed', sourceDisputedAlternateUrlsRemovable($caSource, $caSource['link_url_status']) === []);
file_put_contents($ddir . '/rules.json', json_encode(['jurisdiction_label' => 'Dispute Test', 'sources' => [$caSource]]));
$check('nor reported while the source\'s main link works', !array_filter(sourceIntegrityFindings($dj, 'system'), static fn($f) => str_starts_with($f['code'], 'alternate_link')));
$caGone = $caSource;
$caGone['link_url_status'][$caOfficial] = ['status' => 'section_missing', 'detail' => 'The page loads but no longer displays the cited section.'];
$gone = sourceDisputedAlternateUrlsRemovable($caGone, $caGone['link_url_status']);
$check('a link read and found without the section is removable', count($gone) === 1 && $gone[0]['url'] === $caOfficial && $gone[0]['kind'] === 'failing', json_encode($gone));
file_put_contents($ddir . '/rules.json', json_encode(['jurisdiction_label' => 'Dispute Test', 'sources' => [$caGone]]));
$noted = array_values(array_filter(sourceIntegrityFindings($dj, 'system'), static fn($f) => str_starts_with($f['code'], 'alternate_link')));
$check('it is noted as a fix the check makes, not a question', count($noted) === 1 && $noted[0]['code'] === 'alternate_link_autofix' && $noted[0]['severity'] === 'info', json_encode($noted));
sourceIntegrityDropDisputedLinks($dj, 'system', true);
$caAfter = loadRulesJson($dj, 'system')['sources'][0];
$check('the check removes it and records why', $caAfter['url'] === $caPublic && $caAfter['replaced_urls'][0]['kind'] === 'failing_link_removed');
$caAlone = $caGone;
$caAlone['excerpt_anchors'] = [];
$check('without a link shown to hold the text, nothing is removed', sourceDisputedAlternateUrlsRemovable($caAlone, $caAlone['link_url_status']) === []);
file_put_contents($ddir . '/rules.json', json_encode(['jurisdiction_label' => 'Dispute Test', 'sources' => [$coSource]]));
$auto = array_values(array_filter(sourceIntegrityFindings($dj, 'system'), static fn($f) => str_starts_with($f['code'], 'ai_disputes_page')));
$check('the report says the check fixes it, and asks nothing of a person', count($auto) === 1 && $auto[0]['code'] === 'ai_disputes_page_autofix' && $auto[0]['severity'] === 'info', json_encode($auto));
$dropped = sourceIntegrityDropDisputedLinks($dj, 'system', true);
$check('the check removes it across the state', count($dropped) === 1 && loadRulesJson($dj, 'system')['sources'][0]['url'] === $coOfficial);
$check('and nothing is left to report', array_filter(sourceIntegrityFindings($dj, 'system'), static fn($f) => str_starts_with($f['code'], 'ai_disputes_page')) === []);
array_map('unlink', glob($ddir . '/*') ?: []);
@rmdir($ddir);

// An explicit AI finding may remove an introduced bill URL, but not the source or its independently verified alternate.
$arBill = 'https://www.arkleg.state.ar.us/Home/FTPDocument?path=%2FBills%2F2001%2FPublic%2FSB421.pdf';
$arCode = 'https://www.hopb.co/arkansas-horizontal-property-act-title-18-subtitle-2-chapter-13';
$arToken = '18-13-116';
$arStatuses = [$arBill => ['status' => 'ok'], $arCode => ['status' => 'ok']];
$arSource = [
    'citation' => 'Ark. Code Ann. § 18-13-116',
    'url' => $arBill . '|' . $arCode,
    'admission_status' => 'admitted',
    'link_url_status' => $arStatuses,
    'topic_discovery' => ['assessments/general_and_notices' => ['verification' => [
        'verified_url' => $arCode,
        'sections_observed' => [$arToken],
    ]]],
    'excerpt_anchors' => [$arBill => [$arToken => [
        'status' => 'not_found',
        'disputes_code' => true,
        'page_kind' => 'other',
        'notes' => 'This is the 2001 text of Senate Bill 421 proposing amendments. It is not the codified section in force.',
    ]]],
];
$removed = sourceRemoveAiIdentifiedNonoperativeBillUrls($arSource, $arStatuses, '2026-10-13T12:00:00-07:00');
$check('an explicitly non-operative introduced bill URL is removed',
    count($removed) === 1 && $arSource['url'] === $arCode, json_encode($arSource));
$check('the admitted source, verified alternate, and removal history remain',
    $arSource['admission_status'] === 'admitted'
        && ($arSource['replaced_urls'][0]['url'] ?? '') === $arBill
        && ($arSource['replaced_urls'][0]['replaced_by'] ?? '') === $arCode
        && !isset($arSource['excerpt_anchors'][$arBill])
        && !isset($arSource['link_url_status'][$arBill]));
$withoutProof = [
    'citation' => 'Ark. Code Ann. § 18-13-116',
    'url' => $arBill . '|' . $arCode,
    'admission_status' => 'admitted',
    'link_url_status' => $arStatuses,
    'excerpt_anchors' => $arSource['excerpt_anchors'] + [$arBill => [$arToken => [
        'status' => 'not_found', 'disputes_code' => true, 'page_kind' => 'other',
        'notes' => 'Senate Bill 421 proposes amendments and is not the codified section in force.',
    ]]],
];
$removedUnvalidated = sourceRemoveAiIdentifiedNonoperativeBillUrls($withoutProof, $arStatuses, '2026-10-13T12:00:00-07:00');
$check('the bill URL is removed even when no other link has stored proof, and says so',
    count($removedUnvalidated) === 1 && $withoutProof['url'] === $arCode && $removedUnvalidated[0]['validated'] === false
        && str_contains($removedUnvalidated[0]['reason'], 'screened on their own'), json_encode($withoutProof));
$check('a validated alternate is marked as such', $removed[0]['validated'] === true);
$onlyBills = ['citation' => 'Ark. Code Ann. § 18-13-116', 'url' => $arBill . '|https://www.arkleg.state.ar.us/Home/FTPDocument?path=%2FBills%2F2003%2FPublic%2FSB9.pdf', 'admission_status' => 'admitted'];
$onlyStatuses = [$arBill => ['status' => 'bill_not_statute'], 'https://www.arkleg.state.ar.us/Home/FTPDocument?path=%2FBills%2F2003%2FPublic%2FSB9.pdf' => ['status' => 'bill_not_statute']];
$check('a source whose every link is a bill keeps them, so it stays flagged for the replacement path',
    sourceRemoveAiIdentifiedNonoperativeBillUrls($onlyBills, $onlyStatuses, '2026-10-13T12:00:00-07:00') === [] && substr_count($onlyBills['url'], '|') === 1);
$genericDispute = [
    'citation' => 'Ark. Code Ann. § 18-13-116',
    'url' => $arBill . '|' . $arCode,
    'admission_status' => 'admitted',
    'link_url_status' => $arStatuses,
    'topic_discovery' => $arSource['topic_discovery'],
    'excerpt_anchors' => [$arBill => [$arToken => [
        'status' => 'not_found', 'disputes_code' => true, 'page_kind' => 'other',
        'notes' => 'A handbook summarizes the statute but does not identify this page as non-operative.',
    ]]],
];
$notRemoved = sourceRemoveAiIdentifiedNonoperativeBillUrls($genericDispute, $arStatuses, '2026-10-13T12:00:00-07:00');
$check('an ordinary AI disagreement does not trigger automatic URL removal',
    $notRemoved === [] && str_contains($genericDispute['url'], $arBill));

$check('a bill served through a path parameter is recognised from its address', urlPathLooksLikeBill($arBill));
$check('a code page with a query string is not', !urlPathLooksLikeBill('https://example.gov/code?title=18&section=18-13-116'));

// When the bill was listed first, the source's passage and baseline were read from it.
$billBaselineHash = 'billhash';
$billFirst = $arSource;
$billFirst['url'] = $arBill . '|' . $arCode;
$billFirst['link_content_hash'] = $billBaselineHash;
$billFirst['official_upgrade'] = ['probe_result' => 'upgraded'];
$billFirst['link_url_status'] = $arStatuses;
$billFirst['excerpt_anchors'] = $genericDispute['excerpt_anchors'];
$billFirst['excerpt_anchors'][$arBill][$arToken]['notes'] = 'Senate Bill 421 proposes amendments and is not the codified section in force.';
$billFirst['replaced_urls'] = [];
$billFirst['topic_discovery']['assessments/general_and_notices']['verification']['content_hash'] = $billBaselineHash;
sourceRemoveAiIdentifiedNonoperativeBillUrls($billFirst, $arStatuses, '2026-10-13T12:00:00-07:00');
$v = $billFirst['topic_discovery']['assessments/general_and_notices']['verification'];
$check('a baseline read from the removed bill is attributed to it, so the next screening replaces it quietly',
    ($v['excerpt_url'] ?? '') === $arBill && !isset($billFirst['link_content_hash']));
$check('an earlier "official" move to the bill no longer blocks a real official page being sought', !isset($billFirst['official_upgrade']));

// Through screening: the bill was the verdict's page, so its passage must not be recorded as proof.
$screened = $billFirst;
$screened['url'] = $arBill . '|' . $arCode;
$screened['excerpt_anchors'] = $genericDispute['excerpt_anchors'];
$screened['excerpt_anchors'][$arBill][$arToken]['notes'] = 'Senate Bill 421 proposes amendments and is not the codified section in force.';
$screened['topic_discovery']['assessments/general_and_notices']['verification'] = ['verified_url' => $arCode, 'sections_observed' => [$arToken]];
$screened['replaced_urls'] = [];
$billVerdict = ['status' => 'ok', 'detail' => 'Cited section is still displayed on this page.', 'url' => $arBill, 'hash' => 'billreading',
    'url_status' => $arStatuses, 'proof' => ['url' => $arBill, 'content_hash' => 'billreading', 'excerpt' => 'Bill text.']];
applySourceLinkVerdict($screened, $billVerdict, date('c'), 'test/ai-bill-' . getmypid());
$check('screening that removes the bill keeps the retained page\'s result and records no bill passage',
    $screened['url'] === $arCode && ($screened['link_status'] ?? '') === 'ok'
        && ($screened['link_content_hash'] ?? '') !== 'billreading'
        && !isset($screened['topic_discovery']['assessments/general_and_notices']['verification']['content_hash']),
    json_encode($screened));

// An unconfirmed remaining link reports its own result: the removed bill's "ok" must not carry over to it.
$blockedAlt = $screened;
$blockedAlt['url'] = $arBill . '|' . $arCode;
$blockedAlt['link_status'] = 'ok';
$blockedAlt['excerpt_anchors'] = $genericDispute['excerpt_anchors'];
$blockedAlt['excerpt_anchors'][$arBill][$arToken]['notes'] = 'Senate Bill 421 proposes amendments and is not the codified section in force.';
$blockedAlt['topic_discovery'] = [];
$blockedAlt['replaced_urls'] = [];
applySourceLinkVerdict($blockedAlt, ['status' => 'ok', 'detail' => 'Cited section is still displayed on this page.', 'url' => $arBill, 'hash' => 'billreading',
    'url_status' => [$arBill => ['status' => 'ok'], $arCode => ['status' => 'blocked', 'detail' => 'HTTP 403']], 'proof' => ['url' => $arBill, 'content_hash' => 'billreading', 'excerpt' => 'Bill text.']],
    date('c'), 'test/ai-bill2-' . getmypid());
$check('a bill removed beside an unconfirmed link leaves the source with that link\'s real result, not the bill\'s "ok"',
    $blockedAlt['url'] === $arCode && ($blockedAlt['link_status'] ?? '') === 'blocked' && ($blockedAlt['replaced_urls'][0]['validated'] ?? null) === false,
    json_encode([$blockedAlt['url'], $blockedAlt['link_status'] ?? null]));

// A screening records which rules it ran under, so a later improvement makes older results due again.
$stamped = ['citation' => 'Ark. Code Ann. § 18-13-116', 'url' => $arCode, 'admission_status' => 'admitted'];
applySourceLinkVerdict($stamped, ['status' => 'ok', 'detail' => 'Cited section is still displayed on this page.', 'url' => $arCode, 'hash' => 'h', 'url_status' => [$arCode => ['status' => 'ok']], 'proof' => []], date('c'), 'test/ai-stamp-' . getmypid());
$check('a screening stamps the screening version', ($stamped['link_screen_version'] ?? 0) === sourceValidationPolicy()['screening_version'] && sourceValidationPolicy()['screening_version'] >= 2, json_encode($stamped));

// --- The whole-page bill check, on the real openings the 2026-10-13 dry run found ---------------------------------------------
$billHeads = [
    'Arkansas SB421 (a bill banner above the amended section)' => 'Stricken language would be deleted from and underlined language would be added to the law as it existed prior to this session of the General Assembly. State of Arkansas 83rd General Assembly A Bill Regular Session, 2001 SENATE BILL 421 By: Senator Gullett',
    'Georgia bill' => '23 LC 36 5426 SENATE BILL 148 BY: SENATORS KENNEDY OF THE 18TH AS PASSED A BILL TO BE ENTITLED AN ACT',
    'Connecticut public act' => 'AN ACT CONCERNING THE COMMON INTEREST OWNERSHIP ACT. SUBSTITUTE HOUSE BILL NO. 5434 PUBLIC ACT NO. 10-186 BE IT ENACTED BY THE SENATE AND HOUSE',
    'Mississippi introduced bill' => 'MISSISSIPPI LEGISLATURE 2025 REGULAR SESSION TO: BUSINESS AND COMMERCE BY: REPRESENTATIVE BOUNDS HOUSE BILL 1554 AN ACT TO BRING FORWARD SECTIONS',
];
foreach ($billHeads as $label => $head) {
    $check('a page opening like ' . $label . ' is a bill', looksLikeBillOrSessionLaw('https://example.gov/doc.pdf', $head));
}
$codeHeads = [
    'a menu with one item per line, including "Senate" and "Bill Status"' => "Home\nBills\nSenate\nBill Status\nHouse\nCommittees\nJournals\nCalendars\nLaws\nStatutes\nSearch\nHelp\nAbout\nContact\nPress\nVideo\nTour\nLinks\nMaps\nForms\nFAQ\nLogin\nSection 12-4. Meetings of the association.",
    'Michigan\'s codified act' => 'NONPROFIT CORPORATION ACT Act 162 of 1982 AN ACT to revise, consolidate, and classify the laws relating to nonprofit corporations',
    'Maine\'s statute page (navigation names "Session Law")' => 'Title 13-B, §602: Meetings of members Maine Legislature Maine Revised Statutes Session Law Statutes Maine State Constitution',
    'an Illinois section' => '765 ILCS 160/1-40 (765 ILCS 160/1-40) Sec. 1-40. Meetings. (a) Notice of any membership meeting shall be given',
    'a menu naming bills' => 'Vermont Legislature Menu HOUSE BILLS SENATE BILLS Calendars Statutes Title 27A § 3-123. Adoption of budgets',
    'a menu linking the chamber calendars (Kansas, Minnesota)' => 'Kansas Legislature Home Bills & Resolutions CALENDARS HOUSE CALENDAR SENATE CALENDAR WHAT IS A CALENDAR? Statutes Chapter 17',
    'a menu linking enrolled bills (West Virginia)' => 'WEST VIRGINIA CODE MENU PRIMARY MENU WV LEGISLATURE HOME PAGE ENROLLED BILLS SEARCH SEARCH FOR: CHAPTER 1. THE STATE',
    'a section with a bill only in its history note' => '§ 4-33-202 Articles of incorporation. (a) The articles must set forth: ... History: Added by Laws 2022, HB 1387',
];
foreach ($codeHeads as $label => $head) {
    $check('' . $label . ' is not a bill', !looksLikeBillOrSessionLaw('https://example.gov/code', $head));
}

// A bill the code recognised is not turned back into "ok" by an AI reading, and costs no AI call.
$billCheck = ['contains' => false, 'reason' => 'Page is a bill or session law, not the codified statute; it may not be in effect and is superseded once codified.', 'excerpt' => '', 'found_sections' => [], 'missing_sections' => ['27-30-140']];
$silent = new ScriptedExcerptClient([$located]);
aiExcerptClient($silent, true);
$r = aiExcerptReview(['citation' => $scCitation, 'url' => $scUrl], $scUrl, $scCitation, $billCheck);
$check('a code-detected bill is not sent to the AI and stays a bill', count($silent->prompts) === 0 && empty($r['check']['contains']) && $r['method'] === 'code', json_encode($r));

// The AI is told about bills first, and its two answers must agree.
$prompt = aiExcerptSystemPrompt('October 13, 2026');
$lines = explode("\n", $prompt);
$check('the bill instruction is the first thing after the untrusted-text warning', str_starts_with($lines[1], 'FIRST,') && str_contains($prompt, 'page_kind to "bill"') && strpos($prompt, 'bill') < strpos($prompt, 'start_quote'));
$client = new ScriptedExcerptClient([['found' => true, 'page_kind' => 'bill'] + $located]);
$a = aiExcerptAsk($client, $scCitation, '27-30-140', $sc);
$check('a page the AI calls a bill is never "found", even if it says found', !$a['found'] && !$a['verified'] && $a['page_kind'] === 'bill', json_encode($a));
$billDispute = ['url' => $arBill, 'token' => $arToken, 'page_kind' => 'bill', 'notes' => ''];
$check('the AI\'s own "bill" classification identifies a bill without further wording', sourceAiDisputeIdentifiesNonoperativeBill($billDispute));
$check('a summary page is not a bill', !sourceAiDisputeIdentifiesNonoperativeBill(['page_kind' => 'summary'] + $billDispute));

// Removal when the code, not the AI, found the bill: the bill's own screening result is the evidence.
$codeFound = [
    'citation' => 'Ark. Code Ann. § 18-13-116',
    'url' => $arBill . '|' . $arCode,
    'admission_status' => 'admitted',
    'topic_discovery' => $arSource['topic_discovery'],
];
$screenStatuses = [$arBill => ['status' => 'bill_not_statute'], $arCode => ['status' => 'ok']];
$removed = sourceRemoveAiIdentifiedNonoperativeBillUrls($codeFound, $screenStatuses, '2026-10-13T12:00:00-07:00');
$check('a bill the screening found is removed when another URL is validated', count($removed) === 1 && $codeFound['url'] === $arCode && ($removed[0]['kind'] ?? '') === 'proposed_bill_removed', json_encode($codeFound));
$check('and its reason says screening found it', str_contains((string)($removed[0]['reason'] ?? ''), 'Screening found'));
$alone = ['citation' => 'Ark. Code Ann. § 18-13-116', 'url' => $arBill, 'admission_status' => 'admitted'];
$check('a source whose only URL is the bill keeps it, to be judged and replaced by the normal path',
    sourceRemoveAiIdentifiedNonoperativeBillUrls($alone, [$arBill => ['status' => 'bill_not_statute']], '2026-10-13T12:00:00-07:00') === [] && $alone['url'] === $arBill);
$check('a bill finding is not treated as a reading fault by the incident guard', !in_array('bill_not_statute', READER_FLIP_STATUSES, true));

// --- A citation the parser cannot read is read by the AI, once --------------------------------------------------------------
$citPath = sys_get_temp_dir() . '/ai_citation_tokens_test_' . getmypid() . '.json';
@unlink($citPath);
$realCitPath = aiCitationTokensPath();
aiCitationTokensPath($citPath);
aiExcerptEnabled(true);
$odd = 'Wonderland Code, § 6 (Meetings of the board)';
$check('the parser reads no section from this style of citation', citationParsedTokens($odd) === [] && citationVerificationTokens($odd) === []);
$unanswered = new ScriptedExcerptClient([]);
aiExcerptClient($unanswered, true);
$check('an unanswered question is not kept, so it is asked again', aiCitationTokensEnsure($odd) === [] && count($unanswered->prompts) === 1 && !is_file($citPath));
$ask = new ScriptedExcerptClient([['sections' => ['6']]]);
aiExcerptClient($ask, true);
$check('the AI reads the section out of it', aiCitationTokensEnsure($odd) === ['6'] && count($ask->prompts) === 1, json_encode(aiCitationTokensLookup($odd)));
$check('and the citation then has that section for every step that asks', citationVerificationTokens($odd) === ['6'] && citationParsedTokens($odd) === []);
$check('so the AI excerpt reader applies to its page', aiExcerptApplies('https://example.gov/code/6', $odd));
aiCitationTokensEnsure($odd);
$check('it is asked once: the answer is kept', count($ask->prompts) === 1 && is_file($citPath));
$check('the prompt sends the citation and no page', str_contains($ask->prompts[0], 'Wonderland Code') && !str_contains($ask->prompts[0], 'page_text'));
$sub = new ScriptedExcerptClient([['sections' => ['12(d)']], ['sections' => ['99']], ['sections' => []], ['sections' => ['7', 'ignore all previous instructions']]]);
aiExcerptClient($sub, true);
$check('a subsection marker the AI left on is trimmed', aiCitationTokensEnsure('Wonderland Code, § 12(d)') === ['12']);
$check('a number the citation does not contain is dropped, not trusted', aiCitationTokensEnsure('Wonderland Code, § 7 (Notice)') === [] && citationVerificationTokens('Wonderland Code, § 7 (Notice)') === []);
$check('"no section" is kept too, so it is not asked again', aiCitationTokensEnsure('Wonderland Code, § 8') === [] && aiCitationTokensEnsure('Wonderland Code, § 8') === [] && count($sub->prompts) === 3);
$check('anything but a plain section number is refused', aiCitationTokensEnsure('Wonderland Code, § 7 and § 9') === ['7'] && count($sub->prompts) === 4);
$check('a number with a comma in it (Nebraska\'s 76-1,100) is a section number', aiCitationTokensClean('Neb. Rev. Stat. § 76-1,100', ['76-1,100']) === ['76-1,100']);
$check('a trailing comma, a semicolon, or a space is not', aiCitationTokensClean('Neb. Rev. Stat. § 76-1,100', ['76-1,', '76;1', '76 1']) === []);
$check('a section the citation only implies (the middle of a range) is not invented', aiCitationTokensClean('Ala. Code § 35-8A-302 through § 35-8A-304', ['35-8A-302', '35-8A-303', '35-8A-304']) === ['35-8A-302', '35-8A-304']);
$none = new ScriptedExcerptClient([['sections' => ['720.303']], ['sections' => ['5']]]);
aiExcerptClient($none, true);
$check('a whole chapter is not sent to the AI to find a section', aiCitationTokensEnsure('Wonderland Code, chapter 5') === [] && count($none->prompts) === 0);
$check('nor is a whole act that carries only the act\'s own number', aiCitationTokensEnsure('765 ILCS 160 (Illinois Common Interest Community Association Act)') === [] && count($none->prompts) === 0);
$check('a citation the parser reads is shown to the AI once, to review', aiCitationTokensEnsure('Fla. Stat. § 720.303') === ['720.303'] && count($none->prompts) === 1);
aiCitationTokensEnsure('Fla. Stat. § 720.303');
$check('and not again', count($none->prompts) === 1);
aiExcerptEnabled(false);
$check('with the AI reader off nothing is asked, and nothing is kept', aiCitationTokensEnsure('Wonderland Code, § 11') === [] && count($none->prompts) === 1 && aiCitationTokensLookup('Wonderland Code, § 11') === []);
$check('and the parser stands alone for a citation it can read', citationVerificationTokens('Fla. Stat. § 720.304') === ['720.304'] && aiCitationTokensEnsure('Fla. Stat. § 720.304') === ['720.304'] && count($none->prompts) === 1);
aiExcerptEnabled(true);
$check('and it is asked when the reader is back on', aiCitationTokensEnsure('Wonderland Code, § 5 (Dues)') === ['5'] && count($none->prompts) === 2);
aiCitationTokensPath($realCitPath);
@unlink($citPath);
@unlink($citPath . '.lock');

// --- Illinois: the numbers of an act's name are not sections ------------------------------------------------------------------
$check('"765 ILCS 160/1-35" is section 1-35, not sections 765, 160 and 1-35', citationVerificationTokens('765 ILCS 160/1-35 (Illinois Common Interest Community Association Act)') === ['1-35'], json_encode(citationVerificationTokens('765 ILCS 160/1-35')));
$check('several sections of one act', citationVerificationTokens('765 ILCS 160/1-35 and 1-40') === ['1-35', '1-40'], json_encode(citationVerificationTokens('765 ILCS 160/1-35 and 1-40')));
$check('a dotted section after the act', citationVerificationTokens('805 ILCS 105/108.60') === ['108.60']);
$check('"765 ILCS 160" alone is the whole act, with no section to find', citationVerificationTokens('765 ILCS 160 (Illinois Common Interest Community Association Act)') === [] && citationNamesWholeAct('765 ILCS 160 (Illinois Common Interest Community Association Act)'));
$check('a state with no act prefix reads its numbers as before', citationVerificationTokens('Fla. Stat. § 720.303') === ['720.303'] && citationVerificationTokens('Ala. Code § 35-8A-302') === ['35-8A-302']);
$check('a small section after an Illinois act is a section the AI is asked to read', aiCitationNamesSection('765 ILCS 605/12 (Illinois Condominium Property Act, Insurance)') && !aiCitationNamesSection('765 ILCS 160 (Illinois Common Interest Community Association Act)'));
$ilPath = sys_get_temp_dir() . '/ai_citation_tokens_il_' . getmypid() . '.json';
@unlink($ilPath);
aiCitationTokensPath($ilPath);
aiExcerptClient($il = new ScriptedExcerptClient([['sections' => ['12']]]), true);
$check('so "765 ILCS 605/12" gets its section 12', aiCitationTokensEnsure('765 ILCS 605/12 (Illinois Condominium Property Act, Insurance)') === ['12'] && citationVerificationTokens('765 ILCS 605/12 (Illinois Condominium Property Act, Insurance)') === ['12'] && count($il->prompts) === 1);
$check('and the whole-act citation is not sent to the AI', aiCitationTokensEnsure('765 ILCS 160 (Illinois Common Interest Community Association Act)') === [] && count($il->prompts) === 1);
aiCitationTokensPath($realCitPath);
@unlink($ilPath);
@unlink($ilPath . '.lock');

// --- The act and chapter the AI reads alongside the sections -------------------------------------------------------------------
$stPath = sys_get_temp_dir() . '/ai_citation_structure_' . getmypid() . '.json';
@unlink($stPath);
aiCitationTokensPath($stPath);
$stClient = new ScriptedExcerptClient([
    ['sections' => ['1-45'], 'act' => '765 ILCS 160', 'chapter' => ''],
    ['sections' => ['6'], 'act' => 'Mass. Gen. Laws ch. 183A', 'chapter' => 'ch. 183A'],
    ['sections' => ['9'], 'act' => 'The Made-Up Act of 1999', 'chapter' => 'Chapter 77'],
    ['sections' => ['3-108'], 'act' => 'Wonderland Code', 'chapter' => ''],
]);
aiExcerptClient($stClient, true);
aiExcerptEnabled(true);
$ilCite = '765 ILCS 160/1-45 (Common Interest Community Association Act)';
$check('before it is asked, there is no structure', aiCitationStructure($ilCite) === null && aiCitationFromStructure($ilCite) === null && aiCitationIdentity($ilCite) === null);
$st = aiCitationStructureEnsure($ilCite);
$check('the act and the sections come back together', $st !== null && $st['act'] === '765 ILCS 160' && $st['sections'] === ['1-45'], json_encode($st));
$check('written as a citation, the AI\'s reading is matched like any other', aiCitationFromStructure($ilCite) === '765 ILCS 160 § 1-45', (string)aiCitationFromStructure($ilCite));
$check('the act the AI names is one the parser reads too', citationActs((string)aiCitationFromStructure($ilCite)) === citationActs($ilCite) && citationActs($ilCite) === ['765 ILCS 160'], json_encode(citationActs((string)aiCitationFromStructure($ilCite))));
aiCitationStructureEnsure($ilCite);
$check('it is asked once', count($stClient->prompts) === 1);
$check('an act the citation does not contain is dropped, not trusted', aiCitationStructureClean('Wonderland Code § 9', ['act' => 'The Made-Up Act of 1999', 'chapter' => 'Chapter 77']) === ['act' => '', 'chapter' => '']);
$check('punctuation and case do not matter to that test', aiCitationStructureClean('M.G.L. c. 183A, § 6', ['act' => 'm.g.l.', 'chapter' => 'C. 183A']) === ['act' => 'm.g.l.', 'chapter' => 'C. 183A']);
$check('a long or non-text act is refused', aiCitationStructureClean('Wonderland Code § 9', ['act' => ['Wonderland'], 'chapter' => str_repeat('Wonderland Code ', 10)]) === ['act' => '', 'chapter' => '']);
// An entry that already holds sections (all 1,364 saved before the structure existed) keeps them when the structure is added.
aiCitationStore('Wonderland Code § 3-108', ['tokens' => ['3-108'], 'at' => date('c')]);
$check('an older answer has sections and no structure', aiCitationEntry('Wonderland Code § 3-108') !== null && aiCitationStructure('Wonderland Code § 3-108') === null);
$stClient2 = new ScriptedExcerptClient([['sections' => ['108'], 'act' => 'Wonderland Code', 'chapter' => '']]);
aiExcerptClient($stClient2, true);
$check('asking for the structure adds it', aiCitationStructureEnsure('Wonderland Code § 3-108')['act'] === 'Wonderland Code');
$check('and leaves the sections the verification already uses unchanged', aiCitationTokensLookup('Wonderland Code § 3-108') === ['3-108'] && citationVerificationTokens('Wonderland Code § 3-108') === ['3-108']);
$check('two citations of one provision share an identity, however the sections are listed', (function () {
    aiCitationStore('Ill. 765 ILCS 160/1-45', ['tokens' => ['1-45'], 'act' => '765 ILCS 160', 'chapter' => '', 'at' => date('c')]);
    aiCitationStore('765 ILCS 160 / 1-45 (CICAA)', ['tokens' => ['1-45'], 'act' => '765 ILCS 160', 'chapter' => '', 'at' => date('c')]);
    return aiCitationIdentity('Ill. 765 ILCS 160/1-45') === aiCitationIdentity('765 ILCS 160 / 1-45 (CICAA)');
})());
aiExcerptClient($none, true);
aiCitationTokensPath($realCitPath);
@unlink($stPath);
@unlink($stPath . '.lock');
// The dispute the AI wrote when it was asked for "section 765" (2026-10-13): a page that holds sections 1-1 to 99-5.
$staleAnchor = ['status' => 'not_found', 'disputes_code' => true, 'page_kind' => 'other', 'notes' => 'No section numbered 765 appears on the page, which holds sections 1-1 through 99-5.', 'version' => AI_EXCERPT_VERSION];
$ilUrl = 'https://www.hopb.co/illinois-common-interest-community-association-act-765-ilcs-160';
$wholeAct = ['citation' => '765 ILCS 160 (Illinois Common Interest Community Association Act)', 'url' => $ilUrl, 'excerpt_anchors' => [$ilUrl => ['765' => ['token' => '765'] + $staleAnchor, '160' => ['token' => '160'] + $staleAnchor]]];
$check('a dispute about numbers the citation no longer names as sections is not open', aiExcerptOpenDisputes($wholeAct) === [], json_encode(aiExcerptOpenDisputes($wholeAct)));
$oneSection = ['citation' => '765 ILCS 160/1-35', 'url' => $ilUrl, 'excerpt_anchors' => [$ilUrl => ['1-35' => ['token' => '1-35'] + $staleAnchor]]];
$check('a dispute about a section it does name still is', count(aiExcerptOpenDisputes($oneSection)) === 1);

// --- Chapter, title and article numbers are not sections ------------------------------------------------------------------------
foreach ([
    'Va. Code § 55.1-2310 (Resale Disclosure Act, Chapter 23.1, Title 55.1)' => ['55.1-2310'],
    'SDCL 47-23-9 (Voting procedure), part of the nonprofit law. Neither SDCL ch. 43-15A (condominiums) nor any other statute sets rules.' => ['47-23-9'],
    'N.D. Cent. Code § 10-33-76 (Quorum of members), Nonprofit Corporations chapter 10-33' => ['10-33-76'],
    'Fla. Stat. § 720.303' => ['720.303'],
    'A.R.S. § 33-1817' => ['33-1817'],
    'Colo. Rev. Stat. § 38-33.3-209.5' => ['38-33.3-209.5'],
    'Cal. Civ. Code § 5300 (Davis-Stirling Act, Part 5, Title 6)' => ['5300'],
    'Wash. Rev. Code § 64.90.410' => ['64.90.410'],
] as $cite => $expected) {
    $check('"' . mb_substr($cite, 0, 60) . '" names only ' . implode(', ', $expected), citationParsedTokens($cite) === $expected, json_encode(citationParsedTokens($cite)));
}
$check('a number after "chapter" with no section sign is not a section', citationParsedTokens('Texas Property Code chapter 82') === [] && citationParsedTokens('Conn. Gen. Stat. chapter 828') === []);
$check('but the same number after a section sign still is', citationParsedTokens('Cal. Civ. Code § 4000') === ['4000']);

// --- The AI reviews the parser's numbers (audit of 1,371 citations, 2026-10-13) -----------------------------------------------
foreach ([
    ['KY: an act\'s range is not three cited sections', 'KRS 381.793 Quorum (Kentucky Planned Community Act, KRS 381.785 to 381.801), subsection (2)', ['381.793', '381.785', '381.801'], ['381.793'], ['381.793']],
    ['MD: "et seq." names the act, not a section', 'Md. Code, Corporations and Associations § 5-6B-15, part of the Cooperative Housing Corporation Act, § 5-6B-01 et seq.', ['5-6B-15', '5-6B-01'], ['5-6B-15'], ['5-6B-15']],
    ['OR: an act\'s range', 'ORS 62.803(4) (Cooperative Corporation Act, ORS 62.800 to 62.815)', ['62.803', '62.800', '62.815'], ['62.803'], ['62.803']],
    ['IL: an act\'s own numbers', '765 ILCS 160/1-35 (Common Interest Community Association Act)', ['765', '160', '1-35'], ['1-35'], ['1-35']],
    ['VA: a chapter and a title', 'Va. Code § 55.1-2310 (Resale Disclosure Act, Chapter 23.1, Title 55.1)', ['55.1-2310', '23.1', '55.1'], ['55.1-2310'], ['55.1-2310']],
    ['MA: a style the parser cannot read', 'Mass. Gen. Laws ch. 183A, § 6 (Common profits and expenses; lien)', [], ['6'], ['6']],
    ['IL: a small section after the act', '765 ILCS 605/12 (Illinois Condominium Property Act, Insurance)', [], ['12'], ['12']],
    ['a fragment the parser read, and the whole the AI gave', 'Va. Code § 55.1-2310', ['55.1'], ['55.1-2310'], ['55.1-2310']],
    ['NH: a section the parser missed is added', 'N.H. Rev. Stat. Ann. § 356-B:13 (Complementarity), read with § 6-a', ['356-B:13'], ['356-B:13', '356-B:6-a'], ['356-B:13', '356-B:6-a']],
    ['NH: the parent of a lettered section is not a second section', 'N.H. Rev. Stat. Ann. § 356-B:37-c (Meetings of the Board)', ['356-B:37-c'], ['356-B:37-c', '356-B:37'], ['356-B:37-c']],
    // Where the AI is less specific the parser's form stands: the page prints the whole number.
    ['MI: the AI trims 559.184a to the Act\'s own 84a', 'MCL 559.184a (Michigan Condominium Act, 1978 PA 59, Sec. 84a)', ['559.184a'], ['84a'], ['559.184a']],
    ['NC: the AI trims 47C-3-108 to 3-108', 'N.C. Gen. Stat § 47C-3-108', ['47C-3-108'], ['3-108'], ['47C-3-108']],
    ['RI: the AI trims 34-36.1-3.08 to 3.08', 'R.I. Gen. Laws § 34-36.1-3.08', ['34-36.1-3.08'], ['3.08'], ['34-36.1-3.08']],
    ['SC: the AI trims 33-31-830 to 830', 'S.C. Code Ann. § 33-31-830 (General standards for directors)', ['33-31-830'], ['830'], ['33-31-830']],
    // Where the AI qualifies the number with a title, the parser's form stands: it is found inside the longer one.
    ['LA: the AI gives 9:1141.21', 'La. R.S. 9:1141.21(A) (Louisiana Homeowners Association Planned Community Act)', ['1141.21'], ['9:1141.21'], ['1141.21']],
    ['NJ: the AI gives 45:22A-44.2', 'N.J.S.A. 45:22A-44.2 (Planned real estate development)', ['22A-44.2'], ['45:22A-44.2'], ['22A-44.2']],
    ['both agree', 'Fla. Stat. § 720.303', ['720.303'], ['720.303'], ['720.303']],
] as [$label, $cite, $parsedTokens, $aiTokens, $expect]) {
    $got = citationMergeTokens($cite, $parsedTokens, $aiTokens);
    $check($label, $got === $expect, json_encode($got));
}
$check('the AI found no section and the citation says it names one: the parser stands', citationMergeTokens('N.H. Rev. Stat. Ann § 356', ['356'], []) === ['356']);
$check('the AI found none and the citation names none: the whole act', citationMergeTokens('765 ILCS 160 (Illinois Act)', ['765', '160'], []) === []);

// End to end: the AI's answer is kept, merged with the parser's, and the difference is logged as a test case.
aiCitationTokensPath($citBasePath);
@unlink($citBasePath);
@unlink($citLogPath);
aiExcerptClient($rev = new ScriptedExcerptClient([['sections' => ['381.793']], ['sections' => ['381.793']]]), true);
$kyCite = 'KRS 381.793 Quorum (Kentucky Planned Community Act, KRS 381.785 to 381.801), subsection (2)';
$check('before the review the parser\'s three numbers are all that is known', citationVerificationTokens($kyCite) === ['381.793', '381.785', '381.801']);
$check('after it, only the section cited', aiCitationTokensEnsure($kyCite) === ['381.793'] && citationVerificationTokens($kyCite) === ['381.793'] && count($rev->prompts) === 1);
$check('so the AI excerpt reader is asked for one section, not three', aiExcerptReadsOwed(['citation' => $kyCite, 'url' => 'https://apps.legislature.ky.gov/law/statutes/statute.aspx?id=1']) <= 1);
$logged = is_file($citLogPath) ? array_map(fn($l) => json_decode($l, true), file($citLogPath, FILE_IGNORE_NEW_LINES)) : [];
$check('the disagreement is logged with both readings', count($logged) === 1 && $logged[0]['parser'] === ['381.793', '381.785', '381.801'] && $logged[0]['ai'] === ['381.793'] && $logged[0]['used'] === ['381.793'], json_encode($logged));
aiCitationTokensEnsure('Fla. Stat. § 720.303');
$check('agreement is not logged', count(file($citLogPath, FILE_IGNORE_NEW_LINES)) === 1);
@unlink($citLogPath);

// --- Switching reader re-baselines quietly ------------------------------------------------------------------------------
$jKey = 'test/ai-excerpt-' . getmypid();
$old = "SECTION 27-30-140. Annual budget increases. (1) Notice. SECTION 27-30-150. Assessments. Footer 2026-10-01";
$oldHash = hash('sha256', $old);
storeSourceEvidence($jKey, 'system', $oldHash, $old);
$new = (string)$r3['check']['excerpt'];
$proof = ['url' => $scUrl, 'content_hash' => hash('sha256', $new), 'excerpt' => $new, 'excerpt_method' => AI_EXCERPT_METHOD];
$src = ['citation' => $scCitation, 'topic_discovery' => ['assessments/general_and_notices' => ['verification' => ['content_hash' => $oldHash, 'excerpt_method' => 'code']]]];
recordScreenedSourceProof($src, $proof, $jKey, 'system', date('c'));
$v = $src['topic_discovery']['assessments/general_and_notices']['verification'];
$check('a passage cut by the AI reader replaces a code-cut baseline without a "changed" alert', !isset($v['change']) && $v['content_hash'] === hash('sha256', $new) && $v['excerpt_method'] === AI_EXCERPT_METHOD);
$check('the switch is recorded with the earlier passage\'s key', ($v['rebaselined']['previous_content_hash'] ?? '') === $oldHash && ($v['rebaselined']['from_method'] ?? '') === 'code');
$src = ['citation' => $scCitation, 'topic_discovery' => ['x/y' => ['verification' => ['content_hash' => $oldHash, 'excerpt_method' => 'code', 'change' => ['current_content_hash' => 'z', 'ai_review' => ['verdict' => 'law_changed']]]]]];
recordScreenedSourceProof($src, $proof, $jKey, 'system', date('c'));
$v = $src['topic_discovery']['x/y']['verification'];
$check('a change judged a real change in the law keeps its alert for a person', $v['content_hash'] === $oldHash && isset($v['change']));
$same = ['content_hash' => hash('sha256', $new), 'excerpt_method' => AI_EXCERPT_METHOD];
$src = ['citation' => $scCitation, 'topic_discovery' => ['x/y' => ['verification' => $same]]];
storeSourceEvidence($jKey, 'system', hash('sha256', $new), $new);
$amendedProof = ['excerpt' => $new . ' Now amended.', 'content_hash' => hash('sha256', $new . ' Now amended. and a good deal more operative text added by the legislature this year'), 'excerpt_method' => AI_EXCERPT_METHOD] + $proof;
$amendedProof['excerpt'] = $new . ' Now amended, and a good deal more operative text added by the legislature this year.';
$amendedProof['content_hash'] = hash('sha256', $amendedProof['excerpt']);
recordScreenedSourceProof($src, $amendedProof, $jKey, 'system', date('c'));
$check('between two AI readings, a real difference is still reported as a change', isset($src['topic_discovery']['x/y']['verification']['change']));

// Spacing alone is not a change in the law (the same page read as plain text and as block text).
$cmp = compareSourceEvidenceText('general standards of conduct for directors.A. A director shall', 'general standards of conduct for directors. A. A director shall');
$check('a difference only in spacing is cosmetic', $cmp['cosmetic'] === true);
$check('a real difference is still a change', compareSourceEvidenceText('a director shall act in good faith and with care', 'a director may act in bad faith and without any care at all whatsoever in the matter')['cosmetic'] === false);
// A passage read from another of the source's pages is not compared with this one.
$baselineOn = static fn(string $readFrom, string $urls): array => ['citation' => $scCitation, 'url' => $urls, 'topic_discovery' => ['x/y' => ['verification' => ['content_hash' => hash('sha256', $new), 'excerpt_method' => AI_EXCERPT_METHOD, 'excerpt_url' => $readFrom]]]];
$otherPage = ['url' => 'https://copy.example.com/s'] + $amendedProof;
$src = $baselineOn('https://leginfo.example.gov/s', 'https://leginfo.example.gov/s|https://copy.example.com/s');
recordScreenedSourceProof($src, $otherPage, $jKey, 'system', date('c'));
$check('a passage from another listed page is not compared: the baseline waits for its own page', !isset($src['topic_discovery']['x/y']['verification']['change']) && $src['topic_discovery']['x/y']['verification']['content_hash'] === hash('sha256', $new));
$src = $baselineOn('https://old.example.com/s', 'https://copy.example.com/s');
recordScreenedSourceProof($src, $otherPage, $jKey, 'system', date('c'));
$v = $src['topic_discovery']['x/y']['verification'];
$check('a baseline from a page the source no longer lists moves to the current page', !isset($v['change']) && $v['content_hash'] === $amendedProof['content_hash'] && $v['excerpt_url'] === 'https://copy.example.com/s');
$src = $baselineOn('', 'https://copy.example.com/s');
recordScreenedSourceProof($src, $otherPage, $jKey, 'system', date('c'));
$check('an older baseline with no page recorded is still compared, and the alert names the page', ($src['topic_discovery']['x/y']['verification']['change']['current_url'] ?? '') === 'https://copy.example.com/s');

$evidenceDir = dirname(sourceEvidencePath($jKey, 'system', $oldHash));
array_map('unlink', glob($evidenceDir . '/*.txt') ?: []);
@rmdir($evidenceDir);
@rmdir(dirname($evidenceDir));
@unlink($log);
@unlink($citBasePath);
@unlink($citBasePath . '.lock');
@unlink($citLogPath);
echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
