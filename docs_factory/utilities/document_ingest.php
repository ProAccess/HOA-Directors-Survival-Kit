<?php

/**
 * Reads a whole statute document (an act's PDF, a chapter page) section by section and admits
 * each section whose own text addresses a subject.
 *
 * Discovery is topic-first: it searches per subject, then needs a fetchable page for the cited
 * section. Indiana's homeowners act is one PDF on a secondary host; 26 of its 35 subjects ended
 * "no verifiable page" although every section was in a document already on file (2026-10-01).
 * This reads the document instead: segment it, ask which subjects each section addresses, confirm
 * each pairing with the same per-section relevance check admission uses, then admit through the
 * ordinary path so every gate (repealed, heading-only, citation list, contents page) still applies.
 *
 *   php docs_factory/utilities/document_ingest.php --jurisdiction=us/in                (free: list documents)
 *   php docs_factory/utilities/document_ingest.php --jurisdiction=us/in --url=URL      (paid: report only)
 *   php docs_factory/utilities/document_ingest.php --jurisdiction=us/in --url=URL --apply
 */

require_once __DIR__ . '/legal_maint.php';
require_once __DIR__ . '/regime_registry.php';
require_once __DIR__ . '/section_index.php';

const DOCUMENT_INGEST_MAX_SECTIONS = 150;
// Below this a document is a single section's page, which topic-first discovery already handles.
const DOCUMENT_INGEST_MIN_SECTIONS = 5;
// The limits on reading documents in one run are in config.php ($source_discovery_policy), not here.
// Adjacent sections confirmed for one subject are admitted as a single range citation from this many up.
const DOCUMENT_INGEST_MIN_RUN = 3;
// A whole chapter on one page can take over half a minute to arrive (Florida's chapter 718: 38 s measured 2026-10-03); the ordinary page timeout returned nothing.
const DOCUMENT_INGEST_FETCH_TIMEOUT_SECS = 90;
// An act with no text page found is searched for again only after this long.
const DOCUMENT_INGEST_TEXT_PAGE_RECHECK_DAYS = 90;
// Paid searches for an act's text page in one state in one call; each act is searched at most once a year.
const DOCUMENT_INGEST_TEXT_PAGE_PROBES_PER_STATE = 4;

/** Lets the caller's stop request reach the long reading loops below; set once per run, read by each loop. */
function documentIngestStopRequested(?callable $set = null, bool $clear = false): bool
{
    static $check = null;
    if ($clear) $check = null;
    if ($set !== null) $check = $set;
    return $check !== null && (bool)$check();
}

/**
 * The code designation this state's own sources cite with ("Ind. Code"), preferring sources on
 * the same document. Citations are built by documentIngestCitation() so they match the rest.
 */
function documentIngestDesignation(string $jKey, string $layer, string $url, ?string $text = null): string
{
    // A chapter's own address names the chapter, which sources citing the page can mislabel (c. 157B's page read as c. 183A).
    $scoped = citationChapterDesignation($url, $jKey);
    if ($scoped !== '') return $scoped;

    // public.law titles its pages with the code ("N.Y. Real Property Law Article 9-B - Condominium Act"); in a state with several
    // codes the sources already on file may all cite another one.
    if (
        $text !== null && preg_match('/(?:^|\.)public\.law$/i', (string)(parse_url($url, PHP_URL_HOST) ?: ''))
        && preg_match('/^\s*(\S.{2,60}?\b(?:Law|Laws|Code|Statutes))\s+(?:Article|Section|Chapter|Title|Part)\b/u', $text, $title)
    ) {
        return trim($title[1]);
    }

    // A document that names its own act ("(765 ILCS 605/9.1)") says which act it is; sources citing the page can be wrong about that.
    if ($text !== null) {
        $named = [];
        foreach (citationActPrefixMatches($text, $jKey) as $match) $named[$match['act']] = ($named[$match['act']] ?? 0) + 1;
        arsort($named);
        $top = array_key_first($named);
        if ($top !== null && $named[$top] >= 2 && $named[$top] > (array_values($named)[1] ?? 0) && matchDeclaredRegimes($jKey, $top)) return $top . '/';
    }

    // Where several titles or codes share a state (Maine's Title 33 and Title 13-B), the designation whose sources
    // cite sections this document actually carries is the document's own.
    $present = [];
    if ($text !== null) {
        foreach (preg_split('/\n/', $text) ?: [] as $line) {
            $token = sectionHeadingTokenAt(trim($line), $jKey);
            if ($token !== '') $present[$token] = true;
        }
    }
    $fits = [];
    $counts = [];
    foreach ((array)(loadRulesJson($jKey, $layer)['sources'] ?? []) as $source) {
        if (!is_array($source)) continue;
        $citation = (string)($source['citation'] ?? '');
        $weight = str_contains((string)($source['url'] ?? ''), $url) ? 10 : 1;
        // A state that cites by act ("765 ILCS 160/1-35") has no section sign; its designation is the act, ending in '/'.
        $acts = citationActs($citation, $jKey);
        if ($acts && matchDeclaredRegimes($jKey, $citation)) {
            $counts[$acts[0] . '/'] = ($counts[$acts[0] . '/'] ?? 0) + $weight;
            continue;
        }
        if (!matchDeclaredRegimes($jKey, $citation)) continue;
        // A citation with no section sign ("K.S.A. 58-3124") is designated by what precedes its first section number.
        if (!str_contains($citation, '§') && preg_match('/\b\d+[A-Za-z]?(?:[.\-]\d+[A-Za-z]?)+\b|\b\d{3,6}[A-Za-z]?\b/', $citation, $first, PREG_OFFSET_CAPTURE)) {
            $bare = trim(substr($citation, 0, (int)$first[0][1]), " ,");
            if ($bare !== '' && preg_match_all('/[A-Za-z]/', $bare) >= 2 && strlen($bare) <= 40) {
                $counts[$bare] = ($counts[$bare] ?? 0) + $weight;
                continue;
            }
        }
        if (!str_contains($citation, '§')) continue;
        $designation = trim((string)strstr($citation, '§', true), " ,");
        if ($designation === '' || preg_match_all('/[A-Za-z]/', $designation) < 2) continue;
        $counts[$designation] = ($counts[$designation] ?? 0) + $weight;
        $cited = array_intersect(extractCitedSectionTokens((string)substr($citation, (int)strpos($citation, '§'))), array_keys($present));
        $fits[$designation] = ($fits[$designation] ?? 0) + count($cited);
    }
    uksort($counts, static fn(string $a, string $b): int => [$fits[$b] ?? 0, $counts[$b]] <=> [$fits[$a] ?? 0, $counts[$a]]);
    $chosen = (string)(array_key_first($counts) ?? '');

    // A page recorded as an act's own text page belongs to that act, but nothing may cite it yet: Pennsylvania's
    // nonprofit Chapter 55 page (15 Pa.C.S.) took the state's most-cited code, 68 Pa.C.S., and read as no sections at
    // all (2026-10-10). The act's own code is used when it reads more of the page than the guess does.
    $own = documentIngestTextPageDesignation($jKey, $url);
    if ($own !== '' && $own !== $chosen && $text !== null
        && count(documentIngestSegment($jKey, $text, $own)) > count(documentIngestSegment($jKey, $text, $chosen))) {
        return $own;
    }
    return $chosen;
}

/** The code designation ("15 Pa.C.S.") of the act whose own text page $url is, from its recorded citation; '' when none or ambiguous. */
function documentIngestTextPageDesignation(string $jKey, string $url): string
{
    $key = strtolower((string)preg_replace('/#.*$/', '', trim($url)));
    $found = [];
    $entry = loadRegimeRegistry()[$jKey] ?? [];
    foreach (['regimes', 'overlays'] as $bucket) {
        foreach ((array)($entry[$bucket] ?? []) as $node) {
            if (!is_array($node)) continue;
            $pages = array_map(static fn($p): string => strtolower((string)preg_replace('/#.*$/', '', trim((string)$p))), (array)($node['text_pages'] ?? []));
            if (!in_array($key, $pages, true)) continue;
            $prefix = (string)($node['citation_prefix'] ?? '');
            if (!str_contains($prefix, '§')) continue;
            $designation = trim((string)strstr($prefix, '§', true), " ,");
            if ($designation !== '' && preg_match_all('/[A-Za-z]/', $designation) >= 2) $found[$designation] = true;
        }
    }
    return count($found) === 1 ? (string)array_key_first($found) : '';
}

/** One citation for a run of adjacent sections: "O.C.G.A. §§ 14-3-851 to 14-3-859", or "765 ILCS 160/1-30 to 1-35" where the designation names an act. */
function documentIngestRunCitation(string $designation, string $first, string $last): string
{
    if (str_ends_with($designation, '/')) return $designation . $first . ' to ' . $last;
    return trim($designation . (documentIngestDesignationIsChapter($designation) ? ', ' : ' ') . '§§ ' . $first . ' to ' . $last);
}

/** A chapter-scoped designation ("M.G.L. c. 157B") takes its section after a comma. */
function documentIngestDesignationIsChapter(string $designation): bool
{
    return preg_match('/\bc\. \d+[A-Za-z]?$/', $designation) === 1;
}

/** A section's citation in the state's own form: "765 ILCS 160/1-35" when the designation names an act, else "Ind. Code § 32-25.5-3-3". */
function documentIngestCitation(string $designation, string $token): string
{
    if (str_ends_with($designation, '/')) return $designation . $token;
    return trim($designation . (documentIngestDesignationIsChapter($designation) ? ', ' : ' ') . '§ ' . $token);
}

/**
 * Whether a heading line names a version of its section that is in force today: Virginia prints a section changing on
 * 1 January 2027 twice, "§ 13.1-870. (Effective until January 1, 2027) …" and "§ 13.1-870. (Effective January 1,
 * 2027) …". 'current' for an undated heading, an "Effective until" date still ahead, or an "Effective" date reached;
 * 'future' for an "Effective" date ahead; 'expired' for an "Effective until" date passed. '' when the heading is undated.
 */
function documentIngestHeadingVersion(string $line, ?int $today = null): string
{
    if (!preg_match('/\(Effective\s+(until\s+)?([A-Z][a-z]+\.?\s+\d{1,2},?\s+\d{4})[^)]*\)/', $line, $m)) return '';
    $date = strtotime($m[2]);
    if ($date === false) return '';
    $today ??= time();
    if ($m[1] !== '') return $date > $today ? 'current' : 'expired';
    return $date <= $today ? 'current' : 'future';
}

/**
 * Sections the document heads, in order, each with its own text up to the next heading.
 *
 * A section number appears several times in a statute document: in the contents list, as a
 * running page header, and once as the real heading. The occurrence kept is the one with the
 * longest body: a contents entry has none, and a cross-reference wrapped onto its own line
 * ("IC 32-25.5-3-10. (4) A violation of...") is a fragment. Bodies under 12 words are not sections. Only sections under one
 * of the state's recorded acts are returned; cross-references to other law are not sections here.
 * A section printed in two dated versions is read as the version in force today, and each version's text ends where
 * the next dated heading of the same number begins, so the two are never joined.
 *
 * @return array<string,string> section number => section text
 */
function documentIngestSegment(string $jKey, string $text, string $designation): array
{
    $lines = preg_split('/\n/', $text) ?: [];
    $headings = [];
    foreach ($lines as $i => $line) {
        $token = sectionHeadingTokenAt(trim($line), $jKey);
        if ($token === '') continue;
        if (!matchDeclaredRegimes($jKey, documentIngestCitation($designation, $token))) continue;
        $headings[] = ['line' => $i, 'token' => $token, 'version' => documentIngestHeadingVersion($line)];
    }

    $sections = [];
    $versionOf = [];
    foreach ($headings as $n => $heading) {
        $end = count($lines);
        for ($k = $n + 1; $k < count($headings); $k++) {
            if ($headings[$k]['token'] !== $heading['token'] || ($heading['version'] !== '' && $headings[$k]['version'] !== '')) {
                $end = $headings[$k]['line'];
                break;
            }
        }
        $body = trim(implode("\n", array_slice($lines, $heading['line'], $end - $heading['line'])));
        $words = str_word_count($body);
        if ($words < 12) continue;
        $token = $heading['token'];
        $kept = isset($sections[$token]);
        // The version in force today wins over an expired or a coming one, whatever their lengths; otherwise the longest body.
        $isCurrent = $heading['version'] === '' || $heading['version'] === 'current';
        $keptCurrent = !$kept || ($versionOf[$token] === '' || $versionOf[$token] === 'current');
        if ($kept && $isCurrent === $keptCurrent && $words <= str_word_count($sections[$token])) continue;
        if ($kept && !$isCurrent && $keptCurrent) continue;
        $sections[$token] = $body;
        $versionOf[$token] = $heading['version'];
    }
    return $sections;
}

/**
 * Page text with a line break at every block element, for pages whose ordinary text runs sections together
 * ("718.112 Bylaws.718.1124 Failure to fill..."): fetchUrlDocument() drops tags without leaving a break, and a
 * heading is only recognized at the start of a line. Used only to segment a page that segments no other way,
 * since the ordinary text is what hashes and change checks are made against.
 */
function documentIngestBlockText(string $html): string
{
    $html = (string)preg_replace('~<\s*/?\s*(?:p|div|li|tr|td|th|h[1-6]|br|section|article|table|ul|ol|dd|dt)\b[^>]*>~i', "\n", $html);
    // Not strip_tags(): it tracks quotes inside a tag, so one apostrophe in an attribute (Virginia's
    // title='Chapter 18. Property Owners' Association Act') swallows the rest of the page.
    $html = (string)preg_replace(['~<!--.*?-->~s', '~<\s*(script|style)\b[^>]*>.*?<\s*/\s*\1\s*>~is', '~</?[a-z][^>]*>~i'], '', $html);
    $text = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = normalizeLegalTextWhitespace($text);
    $text = (string)preg_replace('/[ \t]+/', ' ', $text);
    return trim((string)preg_replace('/\s*\n\s*/', "\n", $text));
}

/** An absolute address for $href as found on the page at $base, or '' when it is not a web address. */
function documentIngestResolveUrl(string $base, string $href): string
{
    $href = (string)preg_replace('/#.*$/', '', trim($href));
    if ($href === '') return '';
    if (preg_match('~^https?://~i', $href)) return $href;
    $p = parse_url($base);
    if (!isset($p['scheme'], $p['host'])) return '';
    $origin = $p['scheme'] . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '');
    if (str_starts_with($href, '//')) return $p['scheme'] . ':' . $href;
    if ($href[0] === '/') return $origin . $href;
    if ($href[0] === '?') return $origin . ($p['path'] ?? '/') . $href;
    if (preg_match('~^[a-z][a-z0-9+.\-]*:~i', $href)) return '';

    [$path, $query] = array_pad(explode('?', (string)preg_replace('~[^/]*$~', '', $p['path'] ?? '/') . $href, 2), 2, null);
    $parts = [];
    foreach (explode('/', $path) as $segment) {
        if ($segment === '.') continue;
        if ($segment === '..') {
            if (count($parts) > 1) array_pop($parts);
            continue;
        }
        $parts[] = $segment;
    }
    return $origin . implode('/', $parts) . ($query !== null ? '?' . $query : '');
}

/** The section number and title in a contents entry's label ("Section 5311.081 | Powers and duties"), or ['', ''] when it opens no section. */
function documentIngestEntryParts(string $jKey, string $label): array
{
    $label = trim(normalizeLegalTextWhitespace(str_replace(["\u{2010}", "\u{2011}"], '-', $label)));
    // A lettered suffix (New York's "339-D Short title") belongs to the number, or the title would start "D"; "356-B:1" is New Hampshire's.
    if (preg_match('/^(?:(?:Sec(?:tion)?\.?:?|§)\s*)?(\d{1,4}-[A-Za-z]{1,3})(?![A-Za-z0-9:])[.:]?\s*(?:[|\-:]\s*)?(.*)$/isu', $label, $lm)) {
        return [strtolower((string)$lm[1]), trim((string)$lm[2], " \t.|-:;")];
    }
    // Within a chapter the numbers are small ("Section 5"), so only a labelled one is a section; some states print the chapter too ("Section: 356-B:45").
    if (citationIsChapterScoped($jKey) && preg_match('/^(?:Sec(?:tion)?\.?:?|§)\s*(\d+(?:-[A-Za-z])?:\d+[A-Za-z]?(?:-[A-Za-z]+)?|\d{1,3}[A-Za-z]?)(?![\d.\-:])[.:]?\s*(?:[|\-:]\s*)?(.*)$/isu', $label, $m)) {
        return [(string)$m[1], trim((string)$m[2], " \t.|-:;")];
    }
    if (!preg_match('/^(?:(?:' . citationHeadingPrefixAlternation($jKey) . 'Sec(?:tion)?\.?|§)\s*)?(\d+[A-Za-z]?(?:[.\-]\d+[A-Za-z]?)+|\d{3,6}[A-Za-z]?)(?!\d)[.:]?\s*(?:[|\-:]\s*)?(.*)$/su', $label, $m)) return ['', ''];
    if (preg_match('/^(?:0?[1-9]|1[0-2])[.\-](?:0?[1-9]|[12]\d|3[01])[.\-](?:19|20)\d\d$/', (string)$m[1])) return ['', ''];
    return [(string)$m[1], trim((string)$m[2], " \t.|-:;")];
}

/**
 * The sections a contents list names, each with the title it is listed under and the page that holds its text.
 *
 * Many state sites publish a chapter as a list of section links and put each section's text on its own page
 * (Ohio's codes.ohio.gov, and the contents pages of Washington, Florida, Arizona and others); a page of that kind has no
 * section bodies to read, so documentIngestSegment() finds nothing in it. A link counts when it stays on the page's own
 * host, its label opens a section under one of the state's recorded acts, and it carries a title, either in the link or
 * in the table row or list item around it. A section number cited in running text has neither, so it is not an entry.
 *
 * @return array<string,array{title:string,url:string}> section number => entry
 */
function documentIngestContentsEntries(string $jKey, string $url, string $html, string $designation): array
{
    if (trim($html) === '' || !class_exists('DOMDocument')) return [];
    $host = strtolower((string)(parse_url($url, PHP_URL_HOST) ?: ''));
    if ($host === '') return [];

    $previous = libxml_use_internal_errors(true);
    $dom = new DOMDocument();
    $loaded = $dom->loadHTML('<meta http-equiv="Content-Type" content="text/html; charset=utf-8">' . $html, LIBXML_NOWARNING | LIBXML_NOERROR);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    if (!$loaded) return [];

    $self = (string)preg_replace('/#.*$/', '', $url);
    // Some chapter pages list ".785 Definitions" under a heading naming the chapter (Kentucky: "Chapter 381"); the section is 381.785.
    $pageChapter = preg_match('/<title[^>]*>[^<]*\bChapter\s+(\d+[A-Za-z]?)\b/i', $html, $cm) ? $cm[1] : '';
    $withChapter = static fn(string $label): string => ($pageChapter !== '' && preg_match('/^\s*\.\d/', $label)) ? $pageChapter . ltrim($label) : $label;
    $xpath = new DOMXPath($dom);
    $out = [];
    foreach ($dom->getElementsByTagName('a') as $a) {
        $href = trim($a->getAttribute('href'));
        if ($href === '' || $href[0] === '#' || preg_match('~^(?:mailto|javascript|tel|data):~i', $href)) continue;
        $target = documentIngestResolveUrl($url, $href);
        // A viewer link (/viewdocument/?docName=https://same.host/ars/33/01241.htm) is the page it wraps.
        parse_str((string)parse_url($target, PHP_URL_QUERY), $query);
        foreach ($query as $value) {
            if (is_string($value) && preg_match('~^https?://~i', $value) && strtolower((string)parse_url($value, PHP_URL_HOST)) === $host) {
                $target = (string)preg_replace('/#.*$/', '', $value);
                break;
            }
        }
        if ($target === '' || $target === $self || strtolower((string)parse_url($target, PHP_URL_HOST)) !== $host) continue;

        [$token, $title] = documentIngestEntryParts($jKey, $withChapter(domNodePlainText($a)));
        // The number may sit beside the link rather than in it (Kansas: <li>58-4602 <a>Definitions.</a></li>); the link is then the title.
        if ($token === '' && $a->parentNode instanceof DOMElement) {
            $beside = (string)preg_replace('/\s+/', ' ', html_entity_decode((string)$a->parentNode->textContent, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $label = trim((string)preg_replace('/\s+/', ' ', domNodePlainText($a)));
            if ($label !== '' && strlen($beside) <= 300 && str_ends_with(rtrim($beside, " \t.|-:;"), rtrim($label, " \t.|-:;"))) {
                [$besideToken] = documentIngestEntryParts($jKey, $beside);
                if ($besideToken !== '') [$token, $title] = [$besideToken, trim($label, " \t.|-:;")];
            }
        }
        if ($token === '' || isset($out[$token])) continue;
        if (!matchDeclaredRegimes($jKey, documentIngestCitation($designation, $token))) continue;
        // The title may sit in a neighbouring cell or item: Arizona lists the number and the title in two <li> of one <ul>.
        // Each ancestor is tried in turn, nearest first, and one holding much more than an entry is where it stops.
        for ($row = $a->parentNode, $depth = 0; $title === '' && $row instanceof DOMElement && $depth < 4; $row = $row->parentNode, $depth++) {
            // Cells are joined with a space; their own text runs together ("5311.22Voting").
            $cells = [];
            foreach ($xpath->query('.//text()', $row) ?: [] as $node) $cells[] = (string)$node->nodeValue;
            $rowText = (string)preg_replace('/\s+/', ' ', html_entity_decode(implode(' ', $cells), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if (strlen($rowText) > 300) break;
            [$rowToken, $rowTitle] = documentIngestEntryParts($jKey, $withChapter($rowText));
            if ($rowToken === $token) $title = $rowTitle;
        }
        if ($title === '' || strlen($title) > 200 || str_word_count($title) < 1) continue;
        $out[$token] = ['title' => $title, 'url' => $target];
    }
    return $out;
}

/**
 * Which subjects each section's TITLE suggests it may address, from the contents list alone. Titles are weak evidence, so
 * this only chooses which sections are worth fetching; a section is admitted only after its own text is read and confirmed.
 * Sections go in batches; one the service did not answer for is left out of `screened`, so it is asked again next time.
 *
 * @param array<string,string> $titles section number => title
 * @param array<int,array{topic_key:string,description:string}> $topics
 * @return array{candidates:array<string,string[]>,screened:string[],failed:bool,unavailable:bool,usage:array}
 */
function documentIngestScreenTitles($client, array $titles, array $topics): array
{
    $out = ['candidates' => [], 'screened' => [], 'failed' => false, 'unavailable' => false, 'usage' => ['input_tokens' => 0, 'output_tokens' => 0, 'cache_read_tokens' => 0, 'cache_write_tokens' => 0]];
    $system = implode("\n", [
        'You see section numbers and titles from the contents list of a statute chapter, and a list of homeowners association governance subjects.',
        'For each section, decide which subjects its TITLE suggests it may state a rule on. Titles are weak evidence and each chosen section\'s text will be read afterwards,',
        'so include a section when its title plausibly covers a subject, and leave it out when the title plainly concerns something else. Never invent.',
        'Return one compact JSON object only, with no markdown fences: {"sections":[{"section":"...","topics":["topic_key", ...]}]}.',
        'List only sections with at least one subject. Use only section numbers and topic_key values from the lists given.',
    ]);
    $subjects = (string)json_encode(array_map(static fn(array $t): array => ['topic_key' => $t['topic_key'], 'description' => $t['description']], $topics), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $known = array_flip(array_map(static fn(array $t): string => (string)$t['topic_key'], $topics));
    $calibrator = \HOAKit\AI\AiCallCalibrator::forFlow('source_discovery', $client->resolveEffectiveModel());

    foreach (array_chunk($titles, 40, true) as $n => $chunk) {
        $list = (string)json_encode(array_map(static fn($token, $title): array => ['section' => (string)$token, 'title' => (string)$title], array_keys($chunk), $chunk), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $messages = [['role' => 'user', 'content' => [
            ['type' => 'text', 'text' => "Subjects:\n" . $subjects, 'cache_control' => ['type' => 'ephemeral']],
            ['type' => 'text', 'text' => "Sections:\n" . $list],
        ]]];
        $baseChars = mb_strlen($subjects) + mb_strlen($list);
        $startedAt = microtime(true);
        try {
            $result = $client->createMessage($messages, $system, $calibrator->maxTokens($baseChars, 1.0, 800, 4000));
        } catch (Throwable $e) {
            $result = ['ok' => false];
        }
        if (empty($result['ok'])) {
            // A refusal on the first batch means the service is down; every later one would fail too.
            $out['failed'] = true;
            if ($n === 0) $out['unavailable'] = true;
            break;
        }
        $calibrator->record($baseChars, $result, $startedAt, 1);
        $usage = aiResultUsage($result);
        foreach (['input_tokens', 'output_tokens', 'cache_read_tokens', 'cache_write_tokens'] as $k) $out['usage'][$k] += (int)($usage[$k] ?? 0);

        $decoded = aiExtractJsonObject(\HOAKit\AI\AbstractAiClient::extractTextFromResponse($result['response'] ?? null), ['sections']);
        if (!is_array($decoded)) {
            $out['failed'] = true;
            continue;
        }
        $chosen = [];
        foreach ((array)$decoded['sections'] as $row) {
            $token = (string)($row['section'] ?? '');
            if (!isset($chunk[$token])) continue;
            foreach ((array)($row['topics'] ?? []) as $key) {
                $key = normalizeSourceTopicKey((string)$key);
                if (isset($known[$key])) $chosen[$token][$key] = true;
            }
        }
        foreach (array_keys($chunk) as $token) {
            $out['candidates'][(string)$token] = array_keys($chosen[(string)$token] ?? []);
            $out['screened'][] = (string)$token;
        }
    }
    return $out;
}

/**
 * Turns a contents list into section text the ordinary judging can read: screens the titles (once per title and
 * subject, remembered in the index), then fetches the page of each section a title made a candidate for a wanted subject.
 * A page the check refuses (repealed, heading only) is kept with its title so the refusal is recorded and not retried
 * for a while. At most $maxFetch pages are fetched in a run; the rest wait for the next.
 *
 * @param array<string,array{title:string,url:string}> $entries
 * @param array<string,array> $definitions topic key => definition
 * @param string[] $wanted subjects still wanting a source
 * @param string[] $skip sections not to fetch (a person rejected them)
 * @return array{sections:array<string,string>,urls:array<string,string>,checks:array<string,array>,usage:array,unavailable:bool,deferred:int,candidates:int,screened:int}
 */
function documentIngestPrepareContents($client, string $jKey, string $layer, string $url, array $entries, string $designation, array $definitions, array $wanted, array $skip, int $maxFetch, ?callable $progress = null, ?callable $screen = null, ?callable $check = null): array
{
    $screen ??= static fn(array $titles, array $topics): array => documentIngestScreenTitles($client, $titles, $topics);
    $check ??= static fn(string $pageUrl, string $citation): array => verifyCandidateContainsSection($pageUrl, $citation);
    $out = ['sections' => [], 'urls' => [], 'checks' => [], 'usage' => ['input_tokens' => 0, 'output_tokens' => 0, 'cache_read_tokens' => 0, 'cache_write_tokens' => 0], 'unavailable' => false, 'deferred' => 0, 'candidates' => 0, 'screened' => 0];

    $prior = (array)(sectionIndexLoad($jKey, $layer)['documents'][$url] ?? []);
    $priorContents = (array)($prior['contents'] ?? []);
    $topicKeys = array_keys($definitions);

    // A title that changed starts over; one that did not keeps what was judged of it.
    $record = [];
    $missing = [];
    foreach ($entries as $token => $entry) {
        $hash = sha1($entry['title']);
        $kept = (is_array($priorContents[$token] ?? null) && ($priorContents[$token]['title_hash'] ?? '') === $hash) ? $priorContents[$token] : [];
        $record[$token] = ['title' => $entry['title'], 'title_hash' => $hash, 'url' => $entry['url'], 'screened' => (array)($kept['screened'] ?? []), 'candidates' => (array)($kept['candidates'] ?? [])];
        foreach (array_diff($topicKeys, $record[$token]['screened']) as $key) $missing[$key] = true;
    }

    $toScreen = array_filter($entries, static fn(string $token): bool => (bool)array_diff($topicKeys, $record[$token]['screened']), ARRAY_FILTER_USE_KEY);
    if ($toScreen) {
        if ($progress) $progress('Reading the section titles (' . count($toScreen) . ')…', 0, 1);
        $asked = array_values(array_intersect_key($definitions, $missing));
        $askedKeys = array_keys($missing);
        $result = $screen(array_map(static fn(array $e): string => $e['title'], $toScreen), $asked);
        foreach (['input_tokens', 'output_tokens', 'cache_read_tokens', 'cache_write_tokens'] as $k) $out['usage'][$k] += (int)($result['usage'][$k] ?? 0);
        if (!empty($result['unavailable'])) {
            $out['unavailable'] = true;
            return $out;
        }
        foreach ((array)($result['screened'] ?? []) as $token) {
            $record[$token]['screened'] = array_values(array_unique(array_merge($record[$token]['screened'], $askedKeys)));
            $record[$token]['candidates'] = array_values(array_unique(array_merge($record[$token]['candidates'], (array)($result['candidates'][$token] ?? []))));
        }
    }

    $now = date('c');
    sectionIndexUpdate($jKey, $layer, static function (array &$index) use ($url, $record, $designation, $now): bool {
        $doc = (array)($index['documents'][$url] ?? []);
        unset($doc['too_few'], $doc['reread']);
        $index['documents'][$url] = ['kind' => 'contents', 'designation' => $designation, 'read_at' => $now, 'contents' => $record] + $doc;
        return true;
    });
    $out['screened'] = count(array_filter($record, static fn(array $r): bool => !array_diff($topicKeys, $r['screened'])));

    $docNow = ['sections' => (array)($prior['sections'] ?? [])];
    $needText = array_fill_keys(array_keys(sectionIndexUnexamined($docNow, $topicKeys)), true);
    foreach (sectionIndexUnconfirmed($docNow, $wanted) as $pair) $needText[$pair['section']] = true;

    $fetched = 0;
    foreach ($record as $token => $entry) {
        if (documentIngestStopRequested()) break;
        $out['urls'][(string)$token] = $entry['url'];
        if (in_array((string)$token, $skip, true) || !array_intersect($entry['candidates'], $wanted)) continue;
        $out['candidates']++;
        if (isset($docNow['sections'][$token]) && empty($needText[$token])) continue;
        if ($fetched >= $maxFetch) {
            $out['deferred']++;
            continue;
        }
        $fetched++;
        $citation = documentIngestCitation($designation, (string)$token);
        if ($progress) $progress('Reading ' . $citation . '\'s own page (' . $fetched . ')…', $fetched, max($fetched, $out['candidates']));
        $verdict = $check($entry['url'], $citation);
        $out['checks'][$citation] = $verdict;
        $excerpt = trim((string)($verdict['excerpt'] ?? ''));
        $out['sections'][(string)$token] = (!empty($verdict['contains']) && $excerpt !== '') ? $excerpt : $entry['title'];
    }
    return $out;
}

/**
 * Subjects a section's own text addresses, as topic key => reason. One call reads the section
 * against every candidate subject; documentIngestRead() confirms each answer separately.
 *
 * @return array{topics: array<string,string>, failed: bool}
 */
/**
 * The request for one section. The subjects come first and are the same for every section of a run, so they carry the
 * prompt-cache marker and each later section pays a tenth of the price for them (measured 2026-10-02: 1,681 tokens
 * written once, then read for every following section). Put the section first and nothing would ever be shared. The
 * marker goes on the last block that stays identical, not on the section: top-level automatic caching marks the last
 * block, which here changes every call, and would charge a 25% write premium each time and never read.
 */
function documentIngestClassifyMessages(string $citation, string $text, array $topics): array
{
    $subjects = (string)json_encode(array_map(static fn(array $t): array => ['topic_key' => $t['topic_key'], 'description' => $t['description']], $topics), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $section = (string)json_encode(['citation' => $citation, 'section_text' => mb_substr($text, 0, 4000)], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    return [['role' => 'user', 'content' => [
        ['type' => 'text', 'text' => "Subjects to consider:\n" . $subjects, 'cache_control' => ['type' => 'ephemeral']],
        ['type' => 'text', 'text' => "Section to read:\n" . $section],
    ]]];
}

function documentIngestClassify($client, string $citation, string $text, array $topics): array
{
    $system = implode("\n", [
        'You read one section of a statute and decide which homeowners association governance subjects its own text addresses.',
        'A section addresses a subject only when its text states a rule, duty, right, procedure, deadline or limit on that subject.',
        'A passing mention, a definition used elsewhere, or a cross-reference to another section does not count.',
        'Return one compact JSON object only, with no markdown fences: {"topics":[{"topic_key":"...","reason":"..."}]}.',
        'Use only topic_key values from the list given. reason is one short sentence naming what the section requires.',
        'Return {"topics":[]} when the section addresses none of them.',
    ]);
    $messages = documentIngestClassifyMessages($citation, $text, $topics);

    // The reply names each subject the section addresses, so its size follows the subject count, not the section's
    // length; a ratio learned from the section would cut a section addressing many subjects short.
    $calibrator = \HOAKit\AI\AiCallCalibrator::forFlow('section_classify', $client->resolveEffectiveModel());
    $baseChars = mb_strlen((string)$messages[0]['content'][0]['text']) + mb_strlen((string)$messages[0]['content'][1]['text']);
    $startedAt = microtime(true);
    try {
        $result = $client->createMessage($messages, $system, $calibrator->maxTokens($baseChars, 1.0, 200 + 60 * count($topics), 4000));
    } catch (Throwable $e) {
        return ['topics' => [], 'failed' => true];
    }
    $calibrator->record($baseChars, $result, $startedAt, 1);
    if (empty($result['ok'])) return ['topics' => [], 'failed' => true];

    // A reply cut short or unreadable is no answer, not "addresses nothing": the section stays unread and is read again.
    $reply = \HOAKit\AI\AbstractAiClient::extractTextFromResponse($result['response'] ?? null);
    $decoded = \HOAKit\AI\AiCallCalibrator::wasTruncated(is_array($result['response'] ?? null) ? $result['response'] : null) ? null : aiExtractJsonObject($reply, ['topics']);
    if (!is_array($decoded)) return ['topics' => [], 'failed' => true, 'unreadable' => true, 'usage' => aiResultUsage($result)];

    $known = array_flip(array_map(static fn(array $t): string => (string)$t['topic_key'], $topics));
    $out = [];
    foreach ((array)($decoded['topics'] ?? []) as $row) {
        $key = normalizeSourceTopicKey((string)($row['topic_key'] ?? ''));
        if (isset($known[$key])) $out[$key] = trim((string)($row['reason'] ?? ''));
    }
    return ['topics' => $out, 'failed' => false, 'usage' => aiResultUsage($result)];
}

/**
 * Whether a typed-in URL may be fetched by the server: http(s) to a host whose every address is
 * public. Documents already on file are trusted as they are; this guards the free-text box.
 */
function documentIngestUrlAllowed(string $url): bool
{
    $parts = parse_url($url);
    if (!is_array($parts) || !in_array(strtolower((string)($parts['scheme'] ?? '')), ['http', 'https'], true)) return false;
    $host = (string)($parts['host'] ?? '');
    if ($host === '') return false;
    $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);
    if (!$ips) return false;
    foreach ($ips as $ip) {
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) return false;
    }
    return true;
}

/**
 * Documents on file worth reading whole: a PDF, or a page that two or more sources share.
 * Free; nothing is fetched.
 *
 * A link to a spot within a page (#NRS116Sec3103) is the page itself: counted once, and read once, not once per
 * section anchor (Nevada's chapter 116 was on file under ten of them). An archived edition is not current law and
 * is never read as if it were: an address under /archive/ (or one that is plainly a bill) is skipped, as is a rejected source, and of the same page under several years
 * (crs2015-title-07.pdf, crs2024-title-07.pdf) only the newest is read.
 *
 * The pages recorded as carrying an act's sections (the registry's `text_pages`, found automatically or entered by a
 * person) are candidates too, whether or not any source cites them. $textPages replaces that list, for testing.
 *
 * @param string[]|null $textPages
 * @return array<int,array{url:string,sources:int}>
 */
function documentIngestCandidates(string $jKey, string $layer, ?array $textPages = null): array
{
    // Grouped by address ignoring case and the year of an edition; the newest edition of a page stands for the group.
    $groups = [];
    foreach ((array)(loadRulesJson($jKey, $layer)['sources'] ?? []) as $i => $source) {
        if (!is_array($source) || (string)($source['admission_status'] ?? '') === 'rejected') continue;
        // A source that cites a whole chapter or act, not a section, points at a page worth reading for its sections.
        $citation = (string)($source['citation'] ?? '');
        $wholeAct = citationNamesWholeAct($citation);
        foreach (array_filter(array_map('trim', explode('|', (string)($source['url'] ?? '')))) as $url) {
            $url = (string)preg_replace('/#.*$/', '', $url);
            if ($url === '' || preg_match('~/archive/~i', $url) || urlPathLooksLikeBill($url)) continue;
            $key = (string)preg_replace('/(?:19|20)\d\d/', 'YYYY', strtolower($url));
            $year = preg_match_all('/(?:19|20)\d\d/', $url, $m) ? (int)max($m[0]) : 0;
            $groups[$key]['citing'][$i] = true;
            if ($wholeAct) $groups[$key]['whole_act'] = true;
            if (!isset($groups[$key]['url']) || $year > $groups[$key]['year']) {
                $groups[$key]['url'] = $url;
                $groups[$key]['year'] = $year;
            }
        }
    }
    $textPages ??= array_merge([], ...array_values(regimeTextPages($jKey)));
    foreach ($textPages as $url) {
        $url = (string)preg_replace('/#.*$/', '', trim((string)$url));
        if ($url === '' || preg_match('~/archive/~i', $url) || urlPathLooksLikeBill($url)) continue;
        $key = (string)preg_replace('/(?:19|20)\d\d/', 'YYYY', strtolower($url));
        $year = preg_match_all('/(?:19|20)\d\d/', $url, $m) ? (int)max($m[0]) : 0;
        $groups[$key]['citing'] ??= [];
        $groups[$key]['whole_act'] = true;
        if (!isset($groups[$key]['url']) || $year > $groups[$key]['year']) {
            $groups[$key]['url'] = $url;
            $groups[$key]['year'] = $year;
        }
    }
    $out = [];
    foreach ($groups as $group) {
        $isPdf = (bool)preg_match('/\.pdf(?:$|[?#])/i', $group['url']);
        if ($isPdf || count($group['citing']) >= 2 || !empty($group['whole_act'])) $out[] = ['url' => $group['url'], 'sources' => count($group['citing'])];
    }
    // A page recorded as a list of headings stands for the page that holds its text; one text page reached by two lists is read once.
    $documents = (array)(sectionIndexLoad($jKey, $layer)['documents'] ?? []);
    $merged = [];
    foreach ($out as $row) {
        $row['url'] = (string)($documents[$row['url']]['full_text_url'] ?? '') ?: $row['url'];
        if (isset($merged[$row['url']])) $merged[$row['url']]['sources'] += $row['sources'];
        else $merged[$row['url']] = $row;
    }
    $out = array_values($merged);
    usort($out, static fn(array $a, array $b): int => $b['sources'] <=> $a['sources']);
    return $out;
}

/**
 * Judges a document's sections against subjects, recording every answer in $doc (the section index).
 *
 * Each live section is read once per subject: one reading proposes which subjects it addresses, and a
 * second check per proposal confirms it, but only for subjects still wanted (someone lacks a reliable
 * source for them). A section the page check refuses (repealed, heading only, not locatable) is noted
 * and not read. $persist receives the document after each section, so a stopped run loses nothing.
 * At most $maxSections are read in one run; the rest wait for the next.
 *
 * @param array<string,string> $sections section number => current text
 * @param array<string,array>  $definitions topic key => definition, every subject to judge
 * @param string[]             $wantedKeys subjects still wanting a source
 * @return array{doc:array,sections_read:int,confirmed:int,not_on_page:string[],ai_failures:int,deferred:int,unavailable:bool}
 */
function documentIngestJudge(array $doc, array $sections, array $definitions, array $wantedKeys, string $designation, callable $classify, callable $confirm, callable $contains, ?callable $progress = null, ?callable $persist = null, int $maxSections = DOCUMENT_INGEST_MAX_SECTIONS): array
{
    $out = ['doc' => $doc, 'sections_read' => 0, 'confirmed' => 0, 'not_on_page' => [], 'ai_failures' => 0, 'deferred' => 0, 'unavailable' => false, 'usage' => ['input_tokens' => 0, 'output_tokens' => 0, 'cache_read_tokens' => 0, 'cache_write_tokens' => 0]];
    $need = sectionIndexUnexamined($doc, array_keys($definitions));
    $unconfirmed = [];
    foreach (sectionIndexUnconfirmed($doc, $wantedKeys) as $pair) $unconfirmed[$pair['section']][] = $pair['topic_key'];

    $tokens = array_values(array_filter(array_unique(array_merge(array_keys($need), array_keys($unconfirmed))), static fn($t): bool => isset($sections[$t])));
    $attempts = 0;
    $done = 0;
    foreach ($tokens as $token) {
        if (documentIngestStopRequested()) break;
        $done++;
        $text = (string)$sections[$token];
        $citation = documentIngestCitation($designation, $token);
        if ($progress) $progress('Reading ' . $citation . ' (' . $done . ' of ' . count($tokens) . ')…', $done, count($tokens));
        $record = $out['doc']['sections'][$token];

        if (isset($need[$token])) {
            if ($out['sections_read'] >= $maxSections) {
                $out['deferred']++;
                continue;
            }
            $check = $contains($citation);
            $record['page'] = ['contains' => !empty($check['contains']), 'reason' => (string)($check['reason'] ?? ''), 'checked_at' => date('c'), 'v' => SECTION_INDEX_PAGE_CHECK_VERSION];
            if (empty($check['contains'])) {
                $out['not_on_page'][] = $citation . ': ' . (string)($check['reason'] ?? '');
                $out['doc']['sections'][$token] = $record;
                if ($persist) $persist($out['doc']);
                continue;
            }

            $attempts++;
            $proposed = $classify($citation, $text, array_values(array_intersect_key($definitions, array_flip($need[$token]))));
            if (!empty($proposed['failed'])) {
                $out['ai_failures']++;
                foreach (['input_tokens', 'output_tokens', 'cache_read_tokens', 'cache_write_tokens'] as $k) $out['usage'][$k] += (int)($proposed['usage'][$k] ?? 0);
                // A refusal on the first reading means the service is down; every later one would fail too. An unreadable reply does not.
                if ($attempts === 1 && empty($proposed['unreadable'])) {
                    $out['unavailable'] = true;
                    return $out;
                }
                continue;
            }
            $out['sections_read']++;
            foreach (['input_tokens', 'output_tokens', 'cache_read_tokens', 'cache_write_tokens'] as $k) $out['usage'][$k] += (int)($proposed['usage'][$k] ?? 0);
            $record['examined'] = array_values(array_unique(array_merge((array)($record['examined'] ?? []), $need[$token])));
            $record['read_by'] = SECTION_INDEX_JUDGE_VERSION;
            foreach ((array)($proposed['topics'] ?? []) as $topicKey => $reason) {
                // Only subjects this reading was asked about; an answer already on file is not overwritten.
                if (!in_array($topicKey, $need[$token], true)) continue;
                $record['topics'][$topicKey] = ['verdict' => 'proposed', 'reason' => (string)$reason, 'at' => date('c')];
            }
        }

        foreach ((array)($record['topics'] ?? []) as $topicKey => $judgment) {
            if (($judgment['verdict'] ?? '') !== 'proposed' || !in_array($topicKey, $wantedKeys, true) || !isset($definitions[$topicKey])) continue;
            $verdict = $confirm($definitions[$topicKey], $citation, $text);
            foreach (['input_tokens', 'output_tokens', 'cache_read_tokens', 'cache_write_tokens'] as $k) $out['usage'][$k] += (int)($verdict['usage'][$k] ?? 0);
            if (!empty($verdict['failed'])) {
                $out['ai_failures']++;
                continue;
            }
            $answer = in_array((string)($verdict['matches'] ?? ''), ['yes', 'no', 'uncertain'], true) ? (string)$verdict['matches'] : 'uncertain';
            $record['topics'][$topicKey] = ['verdict' => $answer, 'reason' => trim((string)($verdict['reason'] ?? '')) ?: (string)($judgment['reason'] ?? ''), 'at' => date('c')];
            if ($answer === 'yes') $out['confirmed']++;
        }

        $out['doc']['sections'][$token] = $record;
        if ($persist) $persist($out['doc']);
    }
    return $out;
}

/** Saves one document's index record. */
function documentIngestSaveIndex(string $jKey, string $layer, string $url, array $doc): void
{
    sectionIndexUpdate($jKey, $layer, static function (array &$index) use ($url, $doc): bool {
        $index['documents'][$url] = $doc;
        return true;
    });
}

/**
 * Reads the document at $url into the section index and admits what it shows.
 *
 * Every subject is judged against every section, once; the judgments are kept, so a later run, or a
 * subject added later, pays only for what is new. The index is saved whether or not $apply is set,
 * because it holds judgments, not sources: with $apply false nothing is admitted, and the same
 * answers admit for free later. $allTopics also confirms and admits subjects that already have a
 * reliable source. $classify and $confirm are injectable for testing.
 */
function documentIngestRead($client, string $jKey, string $layer, string $url, bool $apply, bool $allTopics = false, ?callable $onProgress = null, ?callable $classify = null, ?callable $confirm = null, ?int $maxSections = null, ?callable $screen = null, array $via = []): array
{
    $classify ??= static fn(string $citation, string $text, array $topics): array => documentIngestClassify($client, $citation, $text, $topics);
    $confirm ??= static fn(array $topic, string $citation, string $text): array => verifyFetchedContentMatchesTopic($client, $topic, $citation, $text, 4000);
    $progress = static function (string $activity, int $done, int $total) use ($onProgress): void {
        if ($onProgress) $onProgress($activity, $done, $total);
    };

    $report = ['ok' => false, 'url' => $url, 'sections_found' => 0, 'sections_read' => 0, 'deferred' => 0, 'admitted' => [], 'not_on_page' => [], 'ai_failures' => 0, 'usage' => ['input_tokens' => 0, 'output_tokens' => 0, 'cache_read_tokens' => 0, 'cache_write_tokens' => 0], 'message' => ''];

    $progress('Reading the document…', 0, 1);
    $document = fetchUrlDocument($url, DOCUMENT_INGEST_FETCH_TIMEOUT_SECS);
    if (empty($document['ok'])) return ['message' => 'The document could not be retrieved.'] + $report;

    $designation = documentIngestDesignation($jKey, $layer, $url, (string)$document['text']);
    $sections = documentIngestSegment($jKey, (string)$document['text'], $designation);
    // Some pages run every section together in one line of text; their markup still separates them.
    if (count($sections) < DOCUMENT_INGEST_MIN_SECTIONS && trim((string)($document['html'] ?? '')) !== '') {
        $byBlock = documentIngestSegment($jKey, documentIngestBlockText((string)$document['html']), $designation);
        if (count($byBlock) >= DOCUMENT_INGEST_MIN_SECTIONS) $sections = $byBlock;
    }
    $report['sections_found'] = count($sections);
    // A page of section links with no section text (a chapter's contents list) is read through the pages it links to.
    $entries = [];
    // A contents list that quotes a few sections in running text (Kansas's chapter index) has more entries than section bodies.
    $listed = trim((string)($document['html'] ?? '')) !== '' && count($sections) < 40 ? documentIngestContentsEntries($jKey, $url, (string)$document['html'], $designation) : [];
    if (count($listed) >= DOCUMENT_INGEST_MIN_SECTIONS && count($listed) > count($sections) * 3) {
        $entries = $listed;
        $sections = [];
        $report['sections_found'] = count($entries);
    } elseif (count($sections) < DOCUMENT_INGEST_MIN_SECTIONS) {
        $entries = documentIngestContentsEntries($jKey, $url, (string)($document['html'] ?? ''), $designation);
        if (count($entries) < DOCUMENT_INGEST_MIN_SECTIONS) {
            // Recorded so a discovery run does not fetch the same page again; sectionIndexOwesWork() lets it expire.
            documentIngestSaveIndex($jKey, $layer, $url, ['read_at' => date('c'), 'designation' => $designation, 'sections' => [], 'too_few' => count($sections), 'contents_checked' => true, 'reader' => SECTION_INDEX_READER_VERSION]);
            return ['message' => count($sections) . ' section(s) of this state\'s recorded acts were found in the document, too few to be a whole act, and it is not a contents list of section pages. Single sections are found by the ordinary search.'] + $report;
        }
        $report['sections_found'] = count($entries);
    }

    // Headings with no law under them are not read as sections: each would be refused by the page check, and the page
    // would be recorded as sections that were never judged. Its text is read from the page its link names as the whole
    // chapter or, failing that, from the pages its section links lead to; with neither it is recorded as a list.
    if (!$entries && documentIngestPageIsHeadingList($sections)) {
        $route = documentIngestHeadingListRoute($jKey, $url, (string)($document['html'] ?? ''), $designation);
        if (count($route['entries']) >= DOCUMENT_INGEST_MIN_SECTIONS) {
            $entries = $route['entries'];
            $sections = [];
            $report['sections_found'] = count($entries);
        } else {
            documentIngestRecordHeadingList($jKey, $layer, $url, $route['full'], $designation, count($sections));
            if ($route['full'] !== '' && !in_array($route['full'], $via, true) && count($via) < 2) {
                $followed = documentIngestRead($client, $jKey, $layer, $route['full'], $apply, $allTopics, $onProgress, $classify, $confirm, $maxSections, $screen, array_merge($via, [$url]));
                $followed['followed_from'] = $url;
                return $followed;
            }
            return ['message' => 'The page lists ' . count($sections) . ' section headings with no statutory text, and links to no page that has it.'] + $report;
        }
    }

    $definitions = [];
    $wanted = [];
    foreach (sourceDiscoveryTopicDefinitions() as $topic) {
        $definitions[$topic['topic_key']] = $topic;
        if ($allTopics || empty(sourceDiscoveryExistingRegistration($jKey, $layer, $topic['topic_key'])['registered_reliable'])) $wanted[] = $topic['topic_key'];
    }

    // A section a person rejected stays rejected; reading it again is not new evidence.
    $personRejected = [];
    foreach ((array)(loadRulesJson($jKey, $layer)['sources'] ?? []) as $source) {
        if (!is_array($source) || (string)($source['admission_status'] ?? '') !== 'rejected') continue;
        if (str_starts_with((string)($source['admission_rejected_by'] ?? ''), 'auto')) continue;
        $personRejected[sourceExtractPrimarySectionToken((string)($source['citation'] ?? ''))] = true;
    }
    $readable = array_diff_key($sections, $personRejected);
    // A section another document already judged is not judged again; only ones this document already holds stay.
    $own = (array)(sectionIndexLoad($jKey, $layer)['documents'][$url]['sections'] ?? []);
    $elsewhere = array_diff_key(sectionIndexJudgedElsewhere(sectionIndexLoad($jKey, $layer), $url, array_keys($definitions)), $own);
    $readable = array_diff_key($readable, $elsewhere);
    $report['covered_elsewhere'] = count($sections) - count($readable) - count($personRejected);

    // Each section of a contents list is judged from its own official page, so a copy another document judged does not stand in for it.
    $sectionUrls = [];
    $contentsChecks = [];
    if ($entries) {
        $prepared = documentIngestPrepareContents($client, $jKey, $layer, $url, $entries, $designation, $definitions, $wanted, array_map('strval', array_keys($personRejected)), $maxSections ?? DOCUMENT_INGEST_MAX_SECTIONS, $progress, $screen);
        foreach (['input_tokens', 'output_tokens', 'cache_read_tokens', 'cache_write_tokens'] as $k) $report['usage'][$k] += (int)$prepared['usage'][$k];
        if ($prepared['unavailable']) return ['message' => 'The AI service could not be reached, so nothing was read.'] + $report;
        $readable = $prepared['sections'];
        $sectionUrls = $prepared['urls'];
        $contentsChecks = $prepared['checks'];
        $report['contents'] = ['entries' => count($entries), 'titles_screened' => $prepared['screened'], 'candidates' => $prepared['candidates'], 'pages_read' => count($prepared['checks']), 'deferred' => $prepared['deferred']];
    }

    $now = date('c');
    $doc = sectionIndexUpdate($jKey, $layer, static function (array &$index) use ($url, $readable, $designation, $now, $entries): array {
        $index['documents'][$url] = sectionIndexMergeDocument((array)($index['documents'][$url] ?? []), $readable, $designation, $now, (bool)$entries);
        return $index['documents'][$url];
    });
    if (!is_array($doc)) return ['message' => 'The section index could not be saved.'] + $report;

    $tier = sourceAuthorityTierForUrl($url);
    $host = (string)(parse_url($url, PHP_URL_HOST) ?: $url);
    $judged = documentIngestJudge(
        $doc,
        $readable,
        $definitions,
        $wanted,
        $designation,
        $classify,
        $confirm,
        $entries
            ? static fn(string $citation): array => $contentsChecks[$citation] ?? ['contains' => false, 'reason' => 'This section\'s page was not read in this run.']
            : static fn(string $citation): array => verifyCandidateContainsSection($url, $citation),
        $progress,
        static function (array $updated) use ($jKey, $layer, $url): void {
            documentIngestSaveIndex($jKey, $layer, $url, $updated);
        },
        $maxSections ?? DOCUMENT_INGEST_MAX_SECTIONS
    );
    $doc = $judged['doc'];
    $report = array_merge($report, array_intersect_key($judged, array_flip(['sections_read', 'deferred', 'not_on_page', 'ai_failures'])));
    foreach (['input_tokens', 'output_tokens', 'cache_read_tokens', 'cache_write_tokens'] as $k) $report['usage'][$k] += (int)$judged['usage'][$k];
    if (!empty($report['contents'])) $report['deferred'] += $report['contents']['deferred'];
    if ($judged['unavailable']) return ['message' => 'The AI service could not be reached, so nothing was read.'] + $report;

    // Sections next to each other that all address one subject are admitted as one source ("§§ 14-3-851 to 14-3-859").
    $owedByTopic = [];
    foreach (sectionIndexAdmissionOwed($doc, $wanted) as $pair) $owedByTopic[$pair['topic_key']][$pair['section']] = true;
    $units = [];
    foreach ($owedByTopic as $topicKey => $set) {
        // A contents list's sections each live on a page of their own, so a run across pages cannot be one source.
        foreach (sectionIndexRuns(array_keys(sectionIndexLiveSections($doc)), $set, $entries ? PHP_INT_MAX : DOCUMENT_INGEST_MIN_RUN) as $tokens) $units[] = ['topic_key' => (string)$topicKey, 'tokens' => $tokens];
    }

    foreach ($units as $unit) {
        if (documentIngestStopRequested()) break;
        $tokens = $unit['tokens'];
        $topicKey = $unit['topic_key'];
        $citation = count($tokens) > 1
            ? documentIngestRunCitation($designation, $tokens[0], (string)end($tokens))
            : documentIngestCitation($designation, $tokens[0]);
        $why = (string)($doc['sections'][$tokens[0]]['topics'][$topicKey]['reason'] ?? '');
        if (count($tokens) > 1) $why = 'Each of ' . count($tokens) . ' adjacent sections addresses the subject. ' . $why;
        if (!$apply) {
            $report['admitted'][] = ['citation' => $citation, 'topic_key' => $topicKey, 'reason' => $why];
            continue;
        }

        $unitUrl = (string)($sectionUrls[(string)$tokens[0]] ?? $url);
        $unitTier = $unitUrl === $url ? $tier : sourceAuthorityTierForUrl($unitUrl);
        $how = $sectionUrls ? 'from the contents list at ' . $host . ', then the section\'s own page' : 'by reading the whole document at ' . $host;
        $check = verifyCandidateContainsSection($unitUrl, $citation);
        $ok = false;
        if (!empty($check['contains'])) {
            $write = addAdmittedDiscoveredSource($jKey, $layer, [
                'confidence' => 0.8,
                'governs_topic' => 'yes',
                'notes' => 'Found ' . $how . '.',
            ], [
                'citation' => $citation,
                'url' => $unitUrl,
                'confidence' => 0.8,
                'coverage' => 'full',
                'reasons' => ['Read section by section ' . ($sectionUrls ? 'from its own page' : 'from the whole document') . '; the section\'s own text addresses the subject: ' . $why],
            ], $topicKey, $check + [
                'url' => $unitUrl,
                'citation_claimed' => $citation,
                'authority_tier' => $unitTier,
                'topic_match' => 'yes',
                'topic_match_reason' => $why,
                'method' => 'document_read',
            ]);
            $ok = !empty($write['ok']);
            if ($ok) {
                recordTopicDiscoveryStatus($jKey, $layer, $topicKey, [
                    'status' => 'admitted',
                    'reason_code' => 'admitted',
                    'citation' => $citation,
                    'authority_tier' => $unitTier,
                    'reasons' => ['Found ' . $how . '.'],
                ]);
                $report['admitted'][] = ['citation' => $citation, 'topic_key' => $topicKey, 'reason' => $why];
            }
        }
        foreach ($tokens as $token) {
            $doc['sections'][$token]['topics'][$topicKey]['admission'] = ['ok' => $ok, 'at' => date('c'), 'reason' => $ok ? '' : (string)($check['reason'] ?? 'Not admitted.')]
                + (count($tokens) > 1 ? ['consolidated_into' => $citation] : []);
        }
    }
    if ($apply) {
        documentIngestSaveIndex($jKey, $layer, $url, $doc);
        if ($report['admitted']) {
            require_once __DIR__ . '/section_parallels.php';
            $parallels = sectionParallelSweep($client, $jKey, $layer, array_values(array_unique(array_column($report['admitted'], 'topic_key'))), static fn(string $activity) => $progress($activity, 0, 1));
            $report['parallels_admitted'] = $parallels['admitted'];
        }
    }

    $subjects = count(array_unique(array_column($report['admitted'], 'topic_key')));
    $report['ok'] = true;
    $report['message'] = sprintf(
        '%d section(s) of %d read%s; %d subject(s) %s by %d section(s).',
        $report['sections_read'],
        $report['sections_found'],
        $report['deferred'] ? ', ' . $report['deferred'] . ' left for the next run' : '',
        $subjects,
        $apply ? 'now covered' : 'would be covered (nothing admitted; the readings are kept)',
        count(array_unique(array_column($report['admitted'], 'citation')))
    );
    return $report;
}

/**
 * Links on a section's page that lead to a wider page of the same site (its chapter, title, part or whole act), best
 * first. Free: reads only the page it is given. A link whose label opens a section is not one.
 *
 * @return string[] addresses
 */
function documentIngestIndexLinks(string $jKey, string $pageUrl, string $html, int $limit = 4): array
{
    if (trim($html) === '' || !class_exists('DOMDocument')) return [];
    $host = strtolower((string)(parse_url($pageUrl, PHP_URL_HOST) ?: ''));
    $previous = libxml_use_internal_errors(true);
    $dom = new DOMDocument();
    $loaded = $dom->loadHTML('<meta http-equiv="Content-Type" content="text/html; charset=utf-8">' . $html, LIBXML_NOWARNING | LIBXML_NOERROR);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    if (!$loaded || $host === '') return [];

    $self = (string)preg_replace('/#.*$/', '', $pageUrl);
    $scored = [];
    foreach ($dom->getElementsByTagName('a') as $a) {
        $href = trim($a->getAttribute('href'));
        if ($href === '' || $href[0] === '#' || preg_match('~^(?:mailto|javascript|tel|data):~i', $href)) continue;
        $target = documentIngestResolveUrl($pageUrl, $href);
        if ($target === '' || $target === $self || strtolower((string)parse_url($target, PHP_URL_HOST)) !== $host || !str_starts_with(strtolower($target), 'https://')) continue;
        $label = domNodePlainText($a);
        if ($label === '' || sectionHeadingTokenAt($label, $jKey) !== '') continue;
        $path = (string)parse_url($target, PHP_URL_PATH) . '?' . (string)parse_url($target, PHP_URL_QUERY);
        $score = 0;
        if (preg_match('/^\s*(?:chapter|title|part|article)\b/i', $label)) $score += 3;
        if (preg_match('/\b(?:chapter|title|part|article|act|contents|index)\b/i', $label . ' ' . $path)) $score += 1;
        if (preg_match('~/all(?:[/?]|$)~i', $path)) $score += 2;
        if ($score > 0) $scored[$target] = max($scored[$target] ?? 0, $score);
    }
    arsort($scored);
    return array_slice(array_keys($scored), 0, $limit);
}

// The share of a page's sections that must show no law, by the page check's own test, for the page to count as a list of headings.
const DOCUMENT_INGEST_HEADING_LIST_SHARE = 0.75;

/**
 * A page's sections as the reader cuts them: from its text, or from its markup when the text runs them together.
 *
 * @return array<string,string> section number => text
 */
function documentIngestPageSections(string $jKey, array $document, string $designation): array
{
    $sections = documentIngestSegment($jKey, (string)($document['text'] ?? ''), $designation);
    if (count($sections) < DOCUMENT_INGEST_MIN_SECTIONS && trim((string)($document['html'] ?? '')) !== '') {
        $byBlock = documentIngestSegment($jKey, documentIngestBlockText((string)$document['html']), $designation);
        if (count($byBlock) >= DOCUMENT_INGEST_MIN_SECTIONS) $sections = $byBlock;
    }
    return $sections;
}

/**
 * Whether a page is a list of section headings with no law under them (Virginia's /vacode/ chapter pages, Minnesota's
 * /statutes/cite/ pages), not a page of text. Judged by the test the page check applies to each section, so the two
 * cannot disagree: a list's sections all fail it, a text page's all pass. Measured 2026-10-11 on 12 live pages: lists
 * scored 0.80 to 0.99 and pages of text 0.00. Sections short enough to be headings are not enough: Florida's chapter 617
 * and Rhode Island's index pages have them and carry their text.
 *
 * @param array<string,string> $sections section number => text
 */
function documentIngestPageIsHeadingList(array $sections): bool
{
    if (count($sections) < DOCUMENT_INGEST_MIN_SECTIONS) return false;
    $headings = count(array_filter($sections, static fn($text): bool => excerptLooksHeadingOnly((string)$text)));
    return $headings / count($sections) >= DOCUMENT_INGEST_HEADING_LIST_SHARE;
}

/**
 * The page that holds a list's text, from the list's own link to it ("Read Chapter", "Full Chapter Text", "Download
 * Entire Chapter"): on the same site, and named for the same chapter or act, so a menu's "Read Chapter 5" cannot lead
 * elsewhere. A page of text is preferred to a PDF of it. '' when the page offers none.
 */
function documentIngestFullTextLink(string $url, string $html): string
{
    if (trim($html) === '' || !class_exists('DOMDocument')) return '';
    $host = strtolower((string)(parse_url($url, PHP_URL_HOST) ?: ''));
    $name = strtolower((string)preg_replace('/\.[a-z]{2,4}$/i', '', basename(rtrim((string)parse_url($url, PHP_URL_PATH), '/'))));
    // A last segment with no number ("index") says nothing about which chapter this is.
    if ($host === '' || strlen($name) < 3 || !preg_match('/\d/', $name)) return '';

    $previous = libxml_use_internal_errors(true);
    $dom = new DOMDocument();
    $loaded = $dom->loadHTML('<meta http-equiv="Content-Type" content="text/html; charset=utf-8">' . $html, LIBXML_NOWARNING | LIBXML_NOERROR);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    if (!$loaded) return '';

    $self = (string)preg_replace('/#.*$/', '', $url);
    $page = '';
    $pdf = '';
    foreach ($dom->getElementsByTagName('a') as $a) {
        $label = trim((string)preg_replace('/\s+/', ' ', domNodePlainText($a)));
        if (!preg_match('/\b(?:read|view|full|entire|whole|complete)\s+(?:the\s+)?(?:(?:full|entire|whole|complete)\s+)?(?:chapter|act|title)\b/i', $label)) continue;
        $href = trim($a->getAttribute('href'));
        if ($href === '' || $href[0] === '#' || preg_match('~^(?:mailto|javascript|tel|data):~i', $href)) continue;
        $target = (string)preg_replace('/#.*$/', '', documentIngestResolveUrl($url, $href));
        if ($target === '' || $target === $self || strtolower((string)(parse_url($target, PHP_URL_HOST) ?: '')) !== $host) continue;
        if (!str_contains(strtolower((string)parse_url($target, PHP_URL_PATH)), $name)) continue;
        if (preg_match('/\.pdf(?:$|[?#])/i', $target)) $pdf = $pdf ?: $target;
        else $page = $page ?: $target;
    }
    return $page ?: $pdf;
}

/**
 * Where to read a heading list's text: the page its link names as the whole chapter, or failing that the pages its
 * section links lead to (the contents-list reader, which fetches only sections whose titles suggest a wanted subject).
 *
 * @return array{full:string,entries:array<string,array{title:string,url:string}>}
 */
function documentIngestHeadingListRoute(string $jKey, string $url, string $html, string $designation): array
{
    $full = documentIngestFullTextLink($url, $html);
    return ['full' => $full, 'entries' => $full === '' ? documentIngestContentsEntries($jKey, $url, $html, $designation) : []];
}

/** Sections whose text has been judged, as opposed to headings the page check refused: the part of a list's record worth keeping. */
function documentIngestJudgedSections(array $sections): array
{
    return array_filter($sections, static fn($s): bool => is_array($s) && !empty($s['examined']) && !pageVerdictIsHeadingOnly((array)($s['page'] ?? [])));
}

/**
 * Records a page found to be a list of headings, so its headings are not catalogued as sections and are not read again
 * for a year, and remembers where its text is ($full, '' when it links to none). Judgments already made of its
 * sections are kept: they are of real text, and the full-text page reuses them.
 */
function documentIngestRecordHeadingList(string $jKey, string $layer, string $url, string $full, string $designation, int $headings): void
{
    sectionIndexUpdate($jKey, $layer, static function (array &$index) use ($url, $designation, $headings, $full): bool {
        $index['documents'][$url] = [
            'read_at' => date('c'),
            'designation' => $designation,
            'sections' => documentIngestJudgedSections((array)($index['documents'][$url]['sections'] ?? [])),
            'too_few' => $headings,
            'contents_checked' => true,
            'reader' => SECTION_INDEX_READER_VERSION,
            'heading_only' => true,
            'full_text_url' => $full,
        ];
        return true;
    });
}

/**
 * A recorded page found to be a list whose section links lead to the text: its refused headings are dropped, its
 * judgments kept, and it is marked to be read again, through the contents-list reader, at the next reading.
 */
function documentIngestQueueContentsRead(string $jKey, string $layer, string $url): void
{
    sectionIndexUpdate($jKey, $layer, static function (array &$index) use ($url): bool {
        $doc = (array)($index['documents'][$url] ?? []);
        $doc['sections'] = documentIngestJudgedSections((array)($doc['sections'] ?? []));
        $doc['reread'] = true;
        unset($doc['heading_list_checked']);
        $index['documents'][$url] = $doc;
        return true;
    });
}

/**
 * Pages recorded before heading lists were recognised hold their headings as sections, each refused by the page check.
 * Looks again (fetching only, free) at the ones where most sections were refused; those that are lists are recorded as
 * lists, and the rest are marked looked-at so they are not fetched on every run.
 *
 * @param array<int,array{url:string}> $candidates
 * @return int pages recorded as lists
 */
function documentIngestRetireHeadingLists(string $jKey, string $layer, array $candidates): int
{
    $index = sectionIndexLoad($jKey, $layer);
    $recorded = 0;
    foreach ($candidates as $candidate) {
        $url = (string)$candidate['url'];
        $doc = (array)($index['documents'][$url] ?? []);
        if (!documentIngestMayBeHeadingList($doc)) continue;
        $document = fetchUrlDocument($url, DOCUMENT_INGEST_FETCH_TIMEOUT_SECS);
        if (empty($document['ok'])) continue;
        $designation = documentIngestDesignation($jKey, $layer, $url, (string)$document['text']);
        $sections = documentIngestPageSections($jKey, $document, $designation);
        if (documentIngestPageIsHeadingList($sections)) {
            $html = (string)($document['html'] ?? '');
            $route = documentIngestHeadingListRoute($jKey, $url, $html, $designation);
            if (count($route['entries']) >= DOCUMENT_INGEST_MIN_SECTIONS) documentIngestQueueContentsRead($jKey, $layer, $url);
            else documentIngestRecordHeadingList($jKey, $layer, $url, $route['full'], $designation, count($sections));
            $recorded++;
            continue;
        }
        sectionIndexUpdate($jKey, $layer, static function (array &$idx) use ($url): bool {
            if (!isset($idx['documents'][$url])) return false;
            $idx['documents'][$url]['heading_list_checked'] = date('c');
            return true;
        });
    }
    return $recorded;
}

/** Whether a recorded document is worth looking at again as a possible list of headings: most of its sections were refused. */
function documentIngestMayBeHeadingList(array $doc): bool
{
    if (!empty($doc['heading_only']) || !empty($doc['too_few']) || ($doc['kind'] ?? '') === 'contents') return false;
    if (sectionIndexRecently((string)($doc['heading_list_checked'] ?? ''), 90)) return false;
    $live = sectionIndexLiveSections($doc);
    if (count($live) < DOCUMENT_INGEST_MIN_SECTIONS) return false;
    $refused = count(array_filter($live, static fn($s): bool => (($s['page']['contains'] ?? null) === false)));
    return $refused / count($live) >= DOCUMENT_INGEST_HEADING_LIST_SHARE;
}

/**
 * Whether the page lists or contains at least DOCUMENT_INGEST_MIN_SECTIONS sections under this act. Read from the page
 * itself, so a wrong guess is never recorded. Free: fetching only.
 */
function documentIngestPageCarriesAct(string $jKey, string $layer, string $actKey, string $url, callable $fetch, ?array &$tokensOut = null, ?string &$fullTextOut = null): bool
{
    $fullTextOut = '';
    $document = $fetch($url);
    if (empty($document['ok'])) return false;
    // A bill reproduces the sections it amends, so it would otherwise pass for the act's own text.
    if (looksLikeBillOrSessionLaw($url, (string)$document['text'])) return false;
    $designation = documentIngestDesignation($jKey, $layer, $url, (string)$document['text']);
    $sections = documentIngestPageSections($jKey, $document, $designation);
    $tokens = array_keys($sections);
    $isContentsList = false;
    if (count($tokens) < DOCUMENT_INGEST_MIN_SECTIONS) {
        $tokens = array_keys(documentIngestContentsEntries($jKey, $url, (string)($document['html'] ?? ''), $designation));
        $isContentsList = true;
    } elseif (count($tokens) < 40 && trim((string)($document['html'] ?? '')) !== '') {
        // Same rule as documentIngestRead(): a list that names far more sections than were found quoted is a contents list.
        $listed = array_keys(documentIngestContentsEntries($jKey, $url, (string)$document['html'], $designation));
        if (count($listed) >= DOCUMENT_INGEST_MIN_SECTIONS && count($listed) > count($tokens) * 3) {
            $tokens = $listed;
            $isContentsList = true;
        }
    }
    // Headings with no law under them are not the act's text, however many sections they name. The page its link
    // offers ("Read Chapter") may be, so the caller is told where it is. A list whose section links lead to the text
    // is still a page worth reading, through the contents-list reader.
    if (!$isContentsList && documentIngestPageIsHeadingList($sections)) {
        $route = documentIngestHeadingListRoute($jKey, $url, (string)($document['html'] ?? ''), $designation);
        if (count($route['entries']) >= DOCUMENT_INGEST_MIN_SECTIONS) {
            $tokens = array_keys($route['entries']);
        } else {
            $fullTextOut = $route['full'];
            return false;
        }
    }
    $ofThisAct = array_filter($tokens, static fn($token): bool => in_array($actKey, matchDeclaredRegimes($jKey, documentIngestCitation($designation, (string)$token)), true));
    $tokensOut = array_map('strval', array_values($ofThisAct));
    return count($ofThisAct) >= DOCUMENT_INGEST_MIN_SECTIONS;
}

/** The first of $urls, in order, that carries this act's sections, or ''. @param string[] $urls */
function documentIngestVerifiedTextPage(string $jKey, string $layer, string $actKey, array $urls, callable $fetch): string
{
    foreach ($urls as $url) {
        if (!documentIngestTextPageUrlAcceptable((string)$url)) continue;
        if (documentIngestPageCarriesAct($jKey, $layer, $actKey, (string)$url, $fetch)) return (string)$url;
    }
    return '';
}

// A search made before this date ran with a weaker finder, so it is repeated once whatever its age; raise it when the finder improves.
const DOCUMENT_INGEST_TEXT_PAGE_FINDER_SINCE = '2026-10-09T20:55:00-07:00';
// Code publishers that list every state page they carry, read once a week: hopb.co puts a state's HOA statutes, act by act, on pages named for the state.
const DOCUMENT_INGEST_PUBLISHER_SITEMAPS = ['https://www.hopb.co/sitemap.xml'];

/**
 * A publisher's pages for one state, from its sitemap: the addresses whose path starts with the state's name. Guides and
 * the state's own index are left out; whether a page carries an act is still read from the page itself.
 *
 * @return string[]
 */
function documentIngestPublisherPages(string $jKey): array
{
    $region = strtolower(trim((string)(jurisdictionDisplayParts($jKey)[1] ?? '')));
    if ($region === '' || $region === 'general') return [];
    $slug = (string)preg_replace('/[^a-z0-9]+/', '-', $region);
    $dir = systemBase() . '/cache/publisher_sitemaps';
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    $out = [];
    foreach (DOCUMENT_INGEST_PUBLISHER_SITEMAPS as $sitemap) {
        $path = $dir . '/' . sha1($sitemap) . '.xml';
        if (!is_file($path) || filemtime($path) < time() - 7 * 86400) {
            $doc = fetchUrlDocument($sitemap, 30);
            $xml = (string)($doc['html'] ?? '') !== '' ? (string)$doc['html'] : (string)($doc['text'] ?? '');
            if (str_contains($xml, '<loc>')) @file_put_contents($path, $xml);
        }
        if (!preg_match_all('~<loc>\s*([^<\s]+)\s*</loc>~i', (string)@file_get_contents($path), $m)) continue;
        foreach ($m[1] as $loc) {
            $p = strtolower((string)parse_url($loc, PHP_URL_PATH));
            if (!str_starts_with($p, '/' . $slug . '-') || preg_match('~-(?:hoa-law-guide|law-guide)$~', $p)) continue;
            $out[] = html_entity_decode($loc);
        }
    }
    return array_values(array_unique($out));
}
// Pages recorded for one act: enough for a four-chapter act, few enough that a wrong sibling cannot flood the reading.
const DOCUMENT_INGEST_TEXT_PAGES_PER_ACT = 6;

// Bumped when the finder learns to find more (here: several pages per act), so pages it recorded earlier are looked for again once.
const DOCUMENT_INGEST_TEXT_PAGE_FINDER_VERSION = 8;

/** Whether a node's pages were found automatically by an older finder; a person's pages are never outdated. */
function documentIngestTextPagesOutdated(array $node): bool
{
    return (string)($node['text_pages_by'] ?? '') === 'auto' && (int)($node['text_pages_finder'] ?? 0) < DOCUMENT_INGEST_TEXT_PAGE_FINDER_VERSION;
}

/** Whether an act's page search is due: never made, made by an older finder, or older than $days. */
function documentIngestTextPageSearchDue(string $stamp, int $days): bool
{
    $at = strtotime($stamp);
    return !$at || $at < strtotime(DOCUMENT_INGEST_TEXT_PAGE_FINDER_SINCE) || !sectionIndexRecently($stamp, $days);
}

/**
 * The page, among those a section's page links to, that carries this act's sections: one that lists or contains at least
 * DOCUMENT_INGEST_MIN_SECTIONS sections under the act. Checked by reading the page, so a wrong guess is never recorded.
 * Free: fetching only. $fetch is injectable for testing.
 *
 * @param string[] $seedUrls pages known to hold one of the act's sections
 */
function documentIngestFindTextPage(string $jKey, string $layer, string $actKey, array $seedUrls, ?callable $fetch = null): string
{
    return documentIngestFindTextPages($jKey, $layer, $actKey, $seedUrls, $fetch, 1)[0] ?? '';
}

/**
 * Whether an address may be recorded as an act's text page: a state's own site or a known code publisher (a law firm's page
 * of statutes is neither), and not a bill, session law or public law, which are changes to the law rather than the code.
 */
function documentIngestTextPageUrlAcceptable(string $url): bool
{
    $host = strtolower((string)(parse_url($url, PHP_URL_HOST) ?: ''));
    if ($host === '') return false;
    $official = sourceDiscoveryIsLikelyOfficialHost($host) || preg_match('/\.state\.[a-z]{2}\.us$/', $host);
    $publisher = (bool)preg_match('/(?:^|\.)(?:hopb\.co|onecle\.com|public\.law|justia\.com|findlaw\.com|cornell\.edu|casetext\.com)$/', $host);
    if (!$official && !$publisher) return false;
    if (sourceDiscoveryIsUncodifiedLawUrl($url)) return false;
    // An archived edition is not the law now: Kansas keeps whole past bienniums online ("/li_2016/b2015_16/").
    if (preg_match('~/li_20\d\d/~i', $url) || (preg_match('~/b20\d\d_(\d\d)/~i', $url, $b) && 2000 + (int)$b[1] < (int)date('Y') - 1)) return false;
    return !preg_match('~/(?:PublicLaws|SessionLaws|lgi)/|/LI/US/|/laws/\d{4}/|/(?:ssb|hsb|sf|hf|hb|sb)\d{2,5}\b~i', $url);
}

/**
 * Every page that carries this act's sections, up to $max, official sites before other publishers. An act can span
 * several chapters (Vermont's 27A has four) or articles, each on a page of its own, so one page is not the act.
 * Candidates are the links of a section's page, the folders' indexes above it, the seed pages themselves, and the
 * sibling chapters of any page found (a link differing only in its numbers). Free: fetching only.
 *
 * @param string[] $seedUrls pages known to hold one of the act's sections
 * @return string[]
 */
function documentIngestFindTextPages(string $jKey, string $layer, string $actKey, array $seedUrls, ?callable $fetch = null, int $max = DOCUMENT_INGEST_TEXT_PAGES_PER_ACT): array
{
    $fetch ??= static fn(string $url): array => fetchUrlDocument($url, DOCUMENT_INGEST_FETCH_TIMEOUT_SECS);
    $tried = [];
    $found = [];
    $carries = function (string $url) use (&$tried, &$found, &$carries, $jKey, $layer, $actKey, $fetch, $max): bool {
        // The same page under another spelling (INDEX.htm / index.htm, chapter / fullchapter, 27A / 27a) is tried once.
        $key = strtolower((string)preg_replace('~/fullchapter/~i', '/chapter/', $url));
        if (count($found) >= $max || isset($tried[$key])) return false;
        $tried[$key] = true;
        if (!documentIngestTextPageUrlAcceptable($url)) return false;
        $tokens = [];
        $fullText = '';
        if (!documentIngestPageCarriesAct($jKey, $layer, $actKey, $url, $fetch, $tokens, $fullText)) {
            // A list of headings (Virginia's /vacode/ chapter) is not the text; the page it links to as the whole chapter may be.
            return $fullText !== '' && $carries($fullText);
        }
        // A page whose own address names one of the sections it lists is that section's page, with its neighbours in a menu.
        $squash = static fn(string $s): string => strtolower((string)preg_replace('/[^a-z0-9]/i', '', $s));
        $path = $squash((string)parse_url($url, PHP_URL_PATH));
        foreach ($tokens as $token) {
            if (strlen($squash($token)) >= 5 && str_contains($path, $squash($token))) return false;
        }
        // Or an address shaped like one section's own ("section_603", "crs_38-33-101") when the listed ones do not include it.
        $last = basename((string)parse_url($url, PHP_URL_PATH));
        if (preg_match('~(?:section|sec|sect)[_-]?\d~i', $last) || preg_match('~[_=]\d{1,3}[A-Za-z]?[-.]\d+(?:\.\d+)?[A-Za-z]?[-.]\d+(?:\.\w+)?$~', $last)) return false;
        $found[$url] = true;
        return true;
    };
    $seeds = array_slice(array_values(array_unique(array_map('strval', $seedUrls))), 0, $max === 1 ? 2 : 4);

    foreach ($seeds as $seed) {
        $page = $fetch($seed);
        if (empty($page['ok'])) continue;
        foreach (documentIngestIndexLinks($jKey, $seed, (string)($page['html'] ?? '')) as $candidate) {
            if ($carries($candidate) && $max === 1) return array_keys($found);
        }
    }
    // A section's page may link nowhere (Rhode Island's), while its folders hold an index (.../34-36.1/INDEX.htm).
    foreach ($seeds as $seed) {
        $parts = parse_url($seed);
        $dirs = explode('/', trim((string)($parts['path'] ?? ''), '/'));
        if (empty($parts['host']) || preg_match('/\.pdf$/i', (string)end($dirs)) || count($dirs) < 3) continue;
        for ($up = 1; $up <= 2 && count($dirs) - $up >= 2; $up++) {
            foreach (['INDEX.htm', 'index.htm'] as $name) {
                $guess = ($parts['scheme'] ?? 'https') . '://' . $parts['host'] . '/' . implode('/', array_slice($dirs, 0, count($dirs) - $up)) . '/' . $name;
                if ($carries($guess)) {
                    if ($max === 1) return array_keys($found);
                    break;
                }
            }
        }
    }
    // A source may already cite the whole-chapter page itself (Vermont's fullchapter/27A/003); used only when nothing wider was found,
    // since a section's page that lists its neighbours would otherwise be recorded as a text page.
    if (!$found) {
        foreach (array_slice($seedUrls, 0, 6) as $seed) {
            if (preg_match('/\.pdf(?:$|[?#])/i', (string)$seed)) continue;
            if ($carries((string)$seed) && $max === 1) return array_keys($found);
        }
    }

    // The act's other chapters: links from a page found that name the same place with other numbers.
    foreach (array_keys($found) as $page) {
        if (count($found) >= $max) break;
        $document = $fetch($page);
        if (empty($document['ok'])) continue;
        $path = (string)parse_url($page, PHP_URL_PATH);
        $shape = '~^' . preg_replace('/\d+/', '\d+', preg_quote($path, '~')) . '$~i';
        foreach (documentIngestIndexLinks($jKey, $page, (string)($document['html'] ?? ''), 40) as $link) {
            if (preg_match($shape, (string)parse_url($link, PHP_URL_PATH))) $carries($link);
        }
    }

    $official = array_filter(array_keys($found), static fn(string $u): bool => sourceDiscoveryIsLikelyOfficialHost((string)(parse_url($u, PHP_URL_HOST) ?: '')));
    return array_values($official ?: array_keys($found));
}

/** Pages a search returned, the state's own official sites first and any other publisher after them. @param string[] $urls @return string[] */
function documentIngestOrderProbeUrls(array $urls): array
{
    $official = [];
    $other = [];
    foreach (array_unique(array_map('trim', $urls)) as $url) {
        if (!preg_match('~^https://[^/\s]+~i', $url)) continue;
        $url = (string)preg_replace('/#.*$/', '', $url);
        if (sourceDiscoveryIsLikelyOfficialHost((string)(parse_url($url, PHP_URL_HOST) ?: ''))) $official[$url] = true;
        else $other[$url] = true;
    }
    return array_slice(array_merge(array_keys($official), array_keys($other)), 0, 6);
}

/**
 * One bounded web search for the page that lists, or contains, every section of one act (a chapter's or title's contents
 * list, or the act's whole text), for acts whose pages link nowhere useful. Whether a page really carries the act is
 * decided by reading it, not by the model.
 *
 * @return array{urls:string[],usage:array{input_tokens:int,output_tokens:int,search_requests:int},error:string}
 */
function documentIngestTextPageProbe($client, string $jurisdictionLabel, string $actLabel, string $citationRange, string $knownUrl): array
{
    $usage = ['input_tokens' => 0, 'output_tokens' => 0, 'search_requests' => 0];
    $system = implode("\n", [
        'You find the web page that lists or contains all the sections of one named act of a state\'s statutes.',
        'Use the web search tool. Prefer the state legislature\'s or state government\'s own website; use a code publisher only when no official page can be retrieved.',
        'Wanted: a page for the whole chapter, title, article or act, either a contents list of links to its sections or the full text of all of them.',
        'Not wanted: one section on its own, a bill or session law, or a site\'s home or search page.',
        'Report only pages you actually retrieved. Never supply a URL from memory.',
        'Return one compact JSON object only, with no markdown fences: {"pages":["..."],"notes":"..."}.',
        'Use an empty list when no such page could be retrieved.',
    ]);
    $user = (string)json_encode(['jurisdiction' => $jurisdictionLabel, 'act' => $actLabel, 'citation_range' => $citationRange, 'one_known_section_page' => $knownUrl], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    $policy = sourceDiscoveryPolicy();
    $tool = ['type' => (string)$policy['web_search_tool_version'], 'name' => 'web_search', 'max_uses' => 2, 'allowed_callers' => ['direct']];
    $calibrator = \HOAKit\AI\AiCallCalibrator::forFlow('source_search', $client->resolveEffectiveModel());
    $baseChars = mb_strlen($user);
    $startedAt = microtime(true);
    try {
        $result = $client->createMessageWithTools([['role' => 'user', 'content' => $user]], $system, $calibrator->maxTokens($baseChars, 2.0, 1500, 4000), [$tool]);
    } catch (Throwable $e) {
        return ['urls' => [], 'usage' => $usage, 'error' => 'The AI request failed: ' . $e->getMessage()];
    }
    $calibrator->record($baseChars, $result, $startedAt, 1);
    $usage = [
        'input_tokens' => (int)($result['input_tokens'] ?? 0),
        'output_tokens' => (int)($result['output_tokens'] ?? 0),
        'search_requests' => (int)($result['web_search_requests'] ?? 0),
    ];
    if (empty($result['ok'])) return ['urls' => [], 'usage' => $usage, 'error' => (string)($result['error'] ?? 'Search request failed.')];

    $urls = [];
    $decoded = aiExtractJsonObject(aiResponseTextForJson($result['response'] ?? null), ['pages']);
    foreach ((array)($decoded['pages'] ?? []) as $url) $urls[] = (string)$url;
    foreach (\HOAKit\AI\AbstractAiClient::extractWebSearchCitations($result['response'] ?? null) as $cited) $urls[] = (string)($cited['url'] ?? '');
    foreach (\HOAKit\AI\AbstractAiClient::extractWebSearchResults($result['response'] ?? null) as $page) $urls[] = (string)($page['url'] ?? '');
    return ['urls' => documentIngestOrderProbeUrls($urls), 'usage' => $usage, 'error' => ''];
}

/**
 * Finds and records the text page of each of a state's acts that has none, so a chapter's sections need not be searched
 * for one subject at a time. Two steps, cheapest first:
 *
 *   free   follows links from a section page already on file (documentIngestFindTextPage); repeated only after
 *          DOCUMENT_INGEST_TEXT_PAGE_RECHECK_DAYS.
 *   probe  when that finds nothing and $client is given, one bounded web search per act, at most once a year and at most
 *          DOCUMENT_INGEST_TEXT_PAGE_PROBES_PER_STATE per call. Pages it returns are read, official sites first, and one
 *          is recorded only if it carries at least DOCUMENT_INGEST_MIN_SECTIONS sections of the act.
 *
 * A person's entry is never replaced. A search that could not reach the AI service is not recorded, so it is retried.
 *
 * @return array{recorded:array<string,string>,probed:int,usage:array{input_tokens:int,output_tokens:int,search_requests:int}}
 */
function documentIngestDiscoverTextPages(string $jKey, string $layer, ?callable $onProgress = null, $client = null): array
{
    $report = ['recorded' => [], 'probed' => 0, 'usage' => ['input_tokens' => 0, 'output_tokens' => 0, 'search_requests' => 0]];
    $entry = loadRegimeRegistry()[$jKey] ?? [];
    $stateLabel = (string)($entry['label'] ?? $jKey);
    $sources = null;
    // Each publisher page is fetched once for all of the state's acts.
    $fetched = [];
    $publisherFetch = static function (string $url) use (&$fetched): array {
        return $fetched[$url] ??= fetchUrlDocument($url, DOCUMENT_INGEST_FETCH_TIMEOUT_SECS);
    };
    foreach (['regimes', 'overlays'] as $bucket) {
        foreach ((array)($entry[$bucket] ?? []) as $node) {
            $actKey = is_array($node) ? (string)($node['key'] ?? '') : '';
            if ($actKey === '' || (!empty($node['text_pages']) && !documentIngestTextPagesOutdated($node))) continue;
            $actLabel = (string)($node['label'] ?? $actKey);
            $freeDue = documentIngestTextPagesOutdated($node) || documentIngestTextPageSearchDue((string)($node['text_pages_searched_on'] ?? ''), DOCUMENT_INGEST_TEXT_PAGE_RECHECK_DAYS);
            $probeDue = $client !== null && $report['probed'] < DOCUMENT_INGEST_TEXT_PAGE_PROBES_PER_STATE
                && documentIngestTextPageSearchDue((string)($node['text_pages_probed_on'] ?? ''), 365);
            if (!$freeDue && !$probeDue) continue;

            $seeds = [];
            foreach ((array)($node['evidence'] ?? []) as $evidence) {
                if (is_array($evidence) && preg_match('~^https://~i', (string)($evidence['url'] ?? ''))) $seeds[(string)preg_replace('/#.*$/', '', (string)$evidence['url'])] = true;
            }
            $sources ??= (array)(loadRulesJson($jKey, $layer)['sources'] ?? []);
            foreach ($sources as $source) {
                if (!is_array($source) || (string)($source['admission_status'] ?? '') === 'rejected') continue;
                if (!in_array($actKey, matchDeclaredRegimes($jKey, (string)($source['citation'] ?? '')), true)) continue;
                // Every page a source cites, not only its first: Colorado's first is a title-wide PDF, its others are readable.
                $urls = array_values(array_filter(array_map('trim', explode('|', (string)($source['url'] ?? '')))));
                usort($urls, static fn(string $a, string $b): int => (int)preg_match('/\.pdf(?:$|[?#])/i', $a) <=> (int)preg_match('/\.pdf(?:$|[?#])/i', $b));
                foreach (array_slice($urls, 0, 3) as $first) {
                    if (preg_match('~^https://~i', $first) && !preg_match('/\.pdf(?:$|[?#])/i', $first)) $seeds[(string)preg_replace('/#.*$/', '', $first)] = true;
                }
            }

            $pages = [];
            if ($freeDue && $seeds) {
                if ($onProgress) $onProgress('Looking for the page that lists ' . $actLabel . '\'s sections…');
                $pages = documentIngestFindTextPages($jKey, $layer, $actKey, array_keys($seeds));
            }
            // A code publisher lists its state pages; one that carries this act's sections serves when the state's own does not.
            if ($pages === [] && $freeDue) {
                if ($onProgress) $onProgress('Looking for ' . $actLabel . ' on a code publisher\'s pages…');
                foreach (documentIngestPublisherPages($jKey) as $candidate) {
                    if (documentIngestTextPageUrlAcceptable($candidate) && documentIngestPageCarriesAct($jKey, $layer, $actKey, $candidate, $publisherFetch)) {
                        $pages[] = $candidate;
                        if (count($pages) >= DOCUMENT_INGEST_TEXT_PAGES_PER_ACT) break;
                    }
                }
            }

            $probed = false;
            if ($pages === [] && $probeDue) {
                if ($onProgress) $onProgress('Searching for the page that lists ' . $actLabel . '\'s sections…');
                $probe = documentIngestTextPageProbe($client, $stateLabel, $actLabel, regimeCleanCitationPrefix((string)($node['citation_prefix'] ?? ''))['text'], (string)array_key_first($seeds));
                foreach ($probe['usage'] as $k => $v) $report['usage'][$k] += $v;
                if ($probe['error'] !== '') break 2;
                $probed = true;
                $report['probed']++;
                $verified = documentIngestVerifiedTextPage($jKey, $layer, $actKey, $probe['urls'], static fn(string $url): array => fetchUrlDocument($url, DOCUMENT_INGEST_FETCH_TIMEOUT_SECS));
                if ($verified !== '') $pages = documentIngestFindTextPages($jKey, $layer, $actKey, [$verified]) ?: [$verified];
            }

            if (!$freeDue && !$probed) continue;
            $saved = regimeSetTextPages($jKey, $actKey, $pages, 'auto', $probed, DOCUMENT_INGEST_TEXT_PAGE_FINDER_VERSION);
            if ($pages !== [] && !empty($saved['ok'])) $report['recorded'][$actKey] = implode(' ', $pages);
        }
    }
    return $report;
}

/**
 * Reads every document on file that still owes work, before a search pays to look for the same law
 * subject by subject. A document that is fully indexed owes nothing, so this costs nothing until a
 * subject is added, a section's text changes, or an admission is outstanding.
 *
 * @return array<int,array> one documentIngestRead() report per document read
 */
function documentIngestReadPending($client, string $jKey, string $layer, ?callable $onProgress = null, int $budget = 0): array
{
    if ($budget <= 0) $budget = (int)sourceDiscoveryPolicy()['document_read_sections_per_state'];
    $limit = $budget;
    // An act's own text page makes its chapter readable at once; finding it is free except for one bounded search per act per year.
    $textPages = documentIngestDiscoverTextPages($jKey, $layer, $onProgress, $client);
    $reports = [];
    if ($textPages['probed'] > 0) {
        // Carries the search's cost to the caller's running total.
        $reports[] = [
            'ok' => true,
            'url' => '',
            'sections_found' => 0,
            'sections_read' => 0,
            'deferred' => 0,
            'admitted' => [],
            'not_on_page' => [],
            'ai_failures' => 0,
            'usage' => $textPages['usage'] + ['cache_read_tokens' => 0, 'cache_write_tokens' => 0],
            'message' => 'Searched for the page that lists ' . $textPages['probed'] . ' act(s) sections; found ' . count($textPages['recorded']) . '.'
        ];
    }
    // Pages recorded before headings were told from text are looked at again (fetching only), so a list is replaced
    // by the page that holds its text before anything is read.
    documentIngestRetireHeadingLists($jKey, $layer, documentIngestCandidates($jKey, $layer));
    $index = sectionIndexLoad($jKey, $layer);
    $topicKeys = [];
    $wanted = [];
    foreach (sourceDiscoveryTopicDefinitions() as $topic) {
        $topicKeys[] = $topic['topic_key'];
        if (empty(sourceDiscoveryExistingRegistration($jKey, $layer, $topic['topic_key'])['registered_reliable'])) $wanted[] = $topic['topic_key'];
    }

    $pending = array_values(array_filter(documentIngestCandidates($jKey, $layer), static fn(array $c): bool => sectionIndexOwesWork((array)($index['documents'][$c['url']] ?? []), $topicKeys, $wanted)));
    if ($onProgress && $pending) {
        $resume = documentIngestResumeNote($index, $pending, $topicKeys, $wanted);
        if ($resume !== '') $onProgress($resume);
    }
    // Reading one document can settle another (the same chapter under two addresses shares its judged sections), so each
    // is checked again before it is read, and the count shown falls with the documents that no longer need reading.
    // A bar weighs each document by the sections it owes, so a one-section page and a 183-section chapter are not each half.
    $weights = [];
    $totalWeight = 0;
    foreach ($pending as $candidate) {
        $weights[$candidate['url']] = max(1, count(sectionIndexOwedSections((array)($index['documents'][$candidate['url']] ?? []), $topicKeys, $wanted)));
        $totalWeight += $weights[$candidate['url']];
    }
    $total = count($pending);
    $number = 0;
    $before = 0;
    foreach ($pending as $candidate) {
        if (documentIngestStopRequested()) break;
        $meta = ['before' => $before, 'weight' => $weights[$candidate['url']], 'total' => $totalWeight];
        $before += $weights[$candidate['url']];
        $current = (array)(sectionIndexLoad($jKey, $layer)['documents'][$candidate['url']] ?? []);
        if (!sectionIndexOwesWork($current, $topicKeys, $wanted)) {
            $total--;
            continue;
        }
        $number++;
        $position = $number;
        // Names the document as well as the section, since the section count restarts with each document.
        $docProgress = ($onProgress && $total > 1)
            ? static fn(string $activity) => $onProgress('Document ' . $position . ' of ' . $total . ' · ' . $activity, $meta)
            : $onProgress;
        $report = documentIngestRead($client, $jKey, $layer, $candidate['url'], true, false, $docProgress, null, null, $budget);
        $reports[] = $report;
        if (str_contains((string)$report['message'], 'AI service could not be reached')) break;
        $budget -= (int)$report['sections_read'];
        if ($budget <= 0) {
            $reports[count($reports) - 1]['cap'] = 'Reading stopped for this state at its limit of ' . $limit . ' section readings in one run; documents still owing work were not started.';
            break;
        }
    }
    return $reports;
}

/**
 * The line shown when reading resumes part-way through documents: sections judged earlier are not paid for again.
 * Free: counted from the section index. Empty when nothing was judged before, so a first run says nothing.
 *
 * @param array<int,array{url:string}> $pending documents still owing work
 * @param string[] $topicKeys
 */
function documentIngestResumeNote(array $index, array $pending, array $topicKeys, array $wantedKeys): string
{
    $judged = 0;
    $owed = 0;
    foreach ($pending as $candidate) {
        $doc = (array)($index['documents'][$candidate['url']] ?? []);
        $need = sectionIndexOwedSections($doc, $topicKeys, $wantedKeys);
        $judged += max(0, count(sectionIndexLiveSections($doc)) - count(sectionIndexUnexamined($doc, $topicKeys)));
        $owed += count($need);
    }
    if ($judged <= 0) return '';
    $documents = count($pending);
    return 'Continuing: ' . $judged . ' section' . ($judged === 1 ? '' : 's') . ' already judged ' . ($judged === 1 ? 'is' : 'are') . ' skipped; '
        . $owed . ' left to read in ' . $documents . ' document' . ($documents === 1 ? '' : 's') . '.';
}

/**
 * What reading every document on file would cost, without paying it: each document is fetched and cut into
 * sections (free), and sections not yet judged against every subject are counted. An upper bound: the page check
 * that refuses repealed or heading-only sections runs only when a section is read.
 *
 * @return array<int,array{url:string,sources:int,sections:int,unjudged:int,note:string}>
 */
function documentIngestPlan(string $jKey, string $layer): array
{
    $index = sectionIndexLoad($jKey, $layer);
    $topicKeys = array_column(sourceDiscoveryTopicDefinitions(), 'topic_key');
    $out = [];
    foreach (documentIngestCandidates($jKey, $layer) as $candidate) {
        $row = ['url' => $candidate['url'], 'sources' => $candidate['sources'], 'sections' => 0, 'unjudged' => 0, 'note' => ''];
        $document = fetchUrlDocument($candidate['url'], DOCUMENT_INGEST_FETCH_TIMEOUT_SECS);
        if (empty($document['ok'])) {
            $out[] = ['note' => 'could not be retrieved'] + $row;
            continue;
        }
        $designation = documentIngestDesignation($jKey, $layer, $candidate['url'], (string)$document['text']);
        $sections = documentIngestSegment($jKey, (string)$document['text'], $designation);
        if (count($sections) < DOCUMENT_INGEST_MIN_SECTIONS && trim((string)($document['html'] ?? '')) !== '') {
            $byBlock = documentIngestSegment($jKey, documentIngestBlockText((string)$document['html']), $designation);
            if (count($byBlock) >= DOCUMENT_INGEST_MIN_SECTIONS) $sections = $byBlock;
        }
        $row['sections'] = count($sections);
        $listedPlan = (count($sections) < 40 && trim((string)($document['html'] ?? '')) !== '') ? documentIngestContentsEntries($jKey, $candidate['url'], (string)$document['html'], $designation) : [];
        if (count($listedPlan) >= DOCUMENT_INGEST_MIN_SECTIONS && count($listedPlan) > count($sections) * 3) $sections = [];
        if ($sections && documentIngestPageIsHeadingList($sections)) {
            $out[] = ['note' => 'a list of section headings with no text; the page holding its text is read instead, if it links to one', 'unjudged' => 0] + $row;
            continue;
        }
        if (count($sections) < DOCUMENT_INGEST_MIN_SECTIONS) {
            $entries = documentIngestContentsEntries($jKey, $candidate['url'], (string)($document['html'] ?? ''), $designation);
            if (count($entries) >= DOCUMENT_INGEST_MIN_SECTIONS) {
                $record = (array)($index['documents'][$candidate['url']]['contents'] ?? []);
                $row['sections'] = count($entries);
                $row['unjudged'] = count(array_filter($entries, static fn(array $e, $token): bool => (bool)array_diff($topicKeys, (array)($record[$token]['screened'] ?? [])), ARRAY_FILTER_USE_BOTH));
                $out[] = ['note' => 'contents list: titles are screened by one small AI call, then only likely sections are read (the count is entries with titles not yet screened)'] + $row;
                continue;
            }
            $out[] = ['note' => 'too few sections to read whole'] + $row;
            continue;
        }
        $own = (array)($index['documents'][$candidate['url']]['sections'] ?? []);
        $sections = array_diff_key($sections, array_diff_key(sectionIndexJudgedElsewhere($index, $candidate['url'], $topicKeys), $own));
        $doc = sectionIndexMergeDocument((array)($index['documents'][$candidate['url']] ?? []), $sections, $designation, date('c'));
        $row['unjudged'] = count(sectionIndexUnexamined($doc, $topicKeys));
        $out[] = $row;
    }
    return $out;
}

/**
 * Acts and overlays with no recorded text page, with when each was last looked for. Free; reads only the registry.
 * A discovery run looks for a missing page itself (free from known sources; one bounded paid search per act per year),
 * so "never looked" is work the next run does, and "looked, found nothing" is the list for a person or a new idea.
 *
 * @return array<int,array{jurisdiction:string,act:string,label:string,searched_on:string,probed_on:string,sources:int,status:string}>
 */
function documentIngestMissingTextPages(string $layer = 'system', string $prefix = 'us/'): array
{
    $out = [];
    foreach (loadRegimeRegistry() as $jKey => $entry) {
        if (!str_starts_with((string)$jKey, $prefix) || !is_array($entry)) continue;
        foreach (['regimes', 'overlays'] as $bucket) {
            foreach ((array)($entry[$bucket] ?? []) as $node) {
                if (!is_array($node) || (string)($node['key'] ?? '') === '' || !empty($node['text_pages'])) continue;
                $act = (string)$node['key'];
                $cited = 0;
                foreach ((array)(loadRulesJson((string)$jKey, $layer)['sources'] ?? []) as $source) {
                    if (is_array($source) && (string)($source['admission_status'] ?? '') !== 'rejected' && in_array($act, matchDeclaredRegimes((string)$jKey, (string)($source['citation'] ?? '')), true)) $cited++;
                }
                $searched = (string)($node['text_pages_searched_on'] ?? '');
                $probed = (string)($node['text_pages_probed_on'] ?? '');
                $out[] = [
                    'jurisdiction' => (string)$jKey,
                    'act' => $act,
                    'label' => (string)($node['label'] ?? $act),
                    'searched_on' => $searched,
                    'probed_on' => $probed,
                    'sources' => $cited,
                    'status' => ($searched === '' && $probed === '') ? 'never looked for' : ($probed !== '' ? 'searched, none found' : 'looked for in known sources only'),
                ];
            }
        }
    }
    usort($out, static fn(array $a, array $b): int => [$a['status'] === 'never looked for' ? 0 : 1, $a['jurisdiction'], $a['act']] <=> [$b['status'] === 'never looked for' ? 0 : 1, $b['jurisdiction'], $b['act']]);
    return $out;
}

if (PHP_SAPI === 'cli' && isset($argv[0]) && realpath($argv[0]) === __FILE__) {
    if (in_array('--missing-text-pages', array_slice($argv, 1), true)) {
        $rows = documentIngestMissingTextPages();
        foreach ($rows as $row) printf("%-7s %-26s %-34s %2d source(s)  %s%s\n", $row['jurisdiction'], $row['act'], $row['status'], $row['sources'], substr($row['probed_on'] ?: $row['searched_on'], 0, 10), '');
        printf("%d act(s) have no text page recorded.\n", count($rows));
        exit(0);
    }
}

if (PHP_SAPI === 'cli' && isset($argv[0]) && realpath($argv[0]) === __FILE__) {
    $options = ['jurisdiction' => '', 'url' => '', 'apply' => false, 'all' => false, 'coverage' => false, 'plan' => false, 'text_pages' => false, 'probe' => false, 'layer' => 'system'];
    foreach (array_slice($argv, 1) as $arg) {
        if (str_starts_with($arg, '--jurisdiction=')) $options['jurisdiction'] = trim(substr($arg, 15));
        if (str_starts_with($arg, '--url=')) $options['url'] = trim(substr($arg, 6));
        if ($arg === '--apply') $options['apply'] = true;
        if ($arg === '--all-topics') $options['all'] = true;
        if ($arg === '--coverage') $options['coverage'] = true;
        if ($arg === '--plan') $options['plan'] = true;
        if ($arg === '--text-pages') $options['text_pages'] = true;
        if ($arg === '--probe') $options['probe'] = true;
    }
    if ($options['jurisdiction'] === '') {
        fwrite(STDERR, "Usage: --jurisdiction=us/xx [--coverage] [--plan] [--url=URL [--apply] [--all-topics]]\nWithout --url, lists documents on file (free); --coverage reports what the section index knows (free); --plan fetches each document and counts the sections still to judge (free). With --url, COSTS MONEY for anything not yet judged.\n");
        exit(1);
    }
    if ($options['text_pages']) {
        // Free unless --probe, which adds one bounded web search per act still without a page (at most once a year each).
        $client = $options['probe'] ? makeConfiguredAiClient('', (int)(sourceDiscoveryPolicy()['request_timeout_secs'] ?? 15)) : null;
        $found = documentIngestDiscoverTextPages($options['jurisdiction'], $options['layer'], static function (string $activity): void {
            fwrite(STDERR, $activity . "\n");
        }, $client);
        foreach ($found['recorded'] as $act => $page) printf("  %-28s %s\n", $act, $page);
        foreach (regimeTextPages($options['jurisdiction']) as $act => $pages) if (!isset($found['recorded'][$act])) printf("  %-28s %s (already recorded)\n", $act, implode(' ', $pages));
        printf("%d act page(s) found this run; %d paid search(es), %d search request(s).\n", count($found['recorded']), $found['probed'], $found['usage']['search_requests']);
        exit(0);
    }
    if ($options['plan']) {
        $total = 0;
        foreach (documentIngestPlan($options['jurisdiction'], $options['layer']) as $row) {
            $total += $row['unjudged'];
            printf("%4d section(s)  %4d to judge  %2d source(s)  %s%s\n", $row['sections'], $row['unjudged'], $row['sources'], $row['url'], $row['note'] !== '' ? '  [' . $row['note'] . ']' : '');
        }
        printf("%d section reading(s) would be paid for, at most; a discovery run reads up to %d per state, and stops reading at about $%d for the whole run.\n", $total, (int)sourceDiscoveryPolicy()['document_read_sections_per_state'], (int)sourceDiscoveryPolicy()['document_read_run_budget_usd']);
        exit(0);
    }
    if ($options['coverage']) {
        $index = sectionIndexLoad($options['jurisdiction'], $options['layer']);
        $keys = array_column(sourceDiscoveryTopicDefinitions(), 'topic_key');
        foreach ((array)$index['documents'] as $url => $doc) printf("%3d section(s)  %s\n", count(sectionIndexLiveSections((array)$doc)), $url);
        foreach (sectionIndexCoverage($index, $keys) as $topicKey => $state) printf("  %-14s %s\n", $state, $topicKey);
        exit(0);
    }
    if ($options['url'] === '') {
        foreach (documentIngestCandidates($options['jurisdiction'], $options['layer']) as $c) printf("%3d source(s)  %s\n", $c['sources'], $c['url']);
        exit(0);
    }

    $client = makeConfiguredAiClient('', (int)(sourceDiscoveryPolicy()['request_timeout_secs'] ?? 15));
    $report = documentIngestRead($client, $options['jurisdiction'], $options['layer'], $options['url'], $options['apply'], $options['all'], static function (string $activity): void {
        fwrite(STDERR, "\r" . str_pad(mb_substr($activity, 0, 90), 90));
    });
    fwrite(STDERR, "\n");
    echo $report['message'], "\n";
    foreach ($report['admitted'] as $row) printf("  %-28s %-40s %s\n", $row['citation'], $row['topic_key'], mb_substr($row['reason'], 0, 90));
    if ($report['not_on_page']) echo "Not usable on the page:\n  ", implode("\n  ", array_slice($report['not_on_page'], 0, 20)), "\n";
    if ($report['ai_failures']) echo $report['ai_failures'], " AI request(s) failed.\n";
    $usage = (array)($report['usage'] ?? []);
    if (!empty($usage['input_tokens'])) {
        $sections = max(1, (int)$report['sections_read']);
        $usd = estimateAiSpendUsd((int)$usage['input_tokens'], (int)$usage['output_tokens'], 0, (string)$client->resolveEffectiveModel());
        printf("Used %d input and %d output tokens, %s (%s per section read).\n", $usage['input_tokens'], $usage['output_tokens'], formatApproxSpend($usd), '$' . number_format($usd / $sections, 4));
    }
    exit($report['ok'] ? 0 : 1);
}
