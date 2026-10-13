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
    'excerpt_anchors' => ['https://red.nv.gov/manual.pdf' => ['116.31152' => ['status' => 'not_found', 'disputes_code' => true, 'page_kind' => 'summary', 'notes' => 'An educational manual that paraphrases the statute.', 'version' => AI_EXCERPT_VERSION, 'token' => '116.31152']]]];
$open = aiExcerptOpenDisputes($disputed);
$check('an open dispute is listed', count($open) === 1 && $open[0]['page_kind'] === 'summary');
$dj = 'test/ai-dispute-' . getmypid();
$ddir = systemBase() . '/jurisdictions/' . $dj;
@mkdir($ddir, 0775, true);
file_put_contents($ddir . '/rules.json', json_encode(['jurisdiction_label' => 'Dispute Test', 'sources' => [$disputed]]));
$findings = array_values(array_filter(sourceIntegrityFindings($dj, 'system'), static fn($f) => $f['code'] === 'ai_disputes_page'));
$check('the health report asks a person to look at it', count($findings) === 1 && $findings[0]['severity'] === 'review' && str_contains($findings[0]['detail'], 'a summary or explanation of the law') && str_contains($findings[0]['repair'], 'Keep this source'), json_encode($findings));
$kept = $disputed;
$check('keeping the source closes the dispute', aiExcerptKeepDisputedSource($kept, 'tester') === 1 && aiExcerptOpenDisputes($kept) === []);
file_put_contents($ddir . '/rules.json', json_encode(['jurisdiction_label' => 'Dispute Test', 'sources' => [$kept]]));
$check('and the finding is gone', array_filter(sourceIntegrityFindings($dj, 'system'), static fn($f) => $f['code'] === 'ai_disputes_page') === []);
$check('and the page is not asked about again for years', strtotime($kept['excerpt_anchors']['https://red.nv.gov/manual.pdf']['116.31152']['retry_after']) > time() + 3000 * 86400);
array_map('unlink', glob($ddir . '/*') ?: []);
@rmdir($ddir);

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
echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
