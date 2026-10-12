<?php

/**
 * The section index: what each section of an act's text says, judged once and remembered.
 *
 * Reading a statute document costs one AI judgment per section ("which subjects does this address?")
 * plus a confirmation per subject named. Those judgments used to be spent and then discarded: only
 * an admitted pairing survived, so a new subject, a second run or a refused admission paid to read the
 * same sections again. The index keeps them, per document and per section, against a hash of the
 * section's own text:
 *
 *   examined   subjects judged against this exact text; a subject examined and not in `topics` is not addressed
 *   topics     subjects the section was proposed for, each 'proposed' until confirmed, then 'yes' | 'no' | 'uncertain'
 *
 * A section whose text changes loses its judgments (the law changed; they no longer apply). A section
 * the document stops carrying is marked missing, not deleted. Section text is not stored: the index
 * is a record of judgments and is rebuilt from the source document, never read for its words.
 *
 * Stored at jurisdictions/<state>/section_index.json beside rules.json. It is derived data; losing it
 * costs only the AI reading it holds.
 */

require_once __DIR__ . '/legal_maint.php';

const SECTION_INDEX_VERSION = 1;
// Bumped when document reading learns a page shape it could not read, so "too few sections" verdicts are revisited once.
const SECTION_INDEX_READER_VERSION = 2;
// Stamped on each section's page-check verdict. Bumped when the check learns to find sections it reported as not on
// the page, so those refusals are made again once: Virginia's "(Effective until January 1, 2027)" headings (version 2,
// 2026-10-11) and onecle.com's "Georgia Code § 44-3-76 - Title" (version 3).
const SECTION_INDEX_PAGE_CHECK_VERSION = 3;
// Stamped on each section reading. Below 2, a reply cut short by its token limit was filed as "addresses nothing"
// (Pennsylvania's 68 Pa.C.S. § 5303, 2026-10-04), so such an empty reading of a section of any length is not trusted.
const SECTION_INDEX_JUDGE_VERSION = 2;
const SECTION_INDEX_RECHECK_MIN_WORDS = 100;
// A section the page check refused, or an admission that failed, is tried again only after this long.
const SECTION_INDEX_RETRY_DAYS = 30;

function sectionIndexRecently(string $when, int $days = SECTION_INDEX_RETRY_DAYS): bool
{
    $at = strtotime($when);
    return $at !== false && $at > time() - $days * 86400;
}

function sectionIndexPath(string $jKey, string $layer = 'system'): string
{
    $base = $layer === 'system' ? systemBase() : authorBase();
    return $base === '' ? '' : $base . '/jurisdictions/' . $jKey . '/section_index.json';
}

/** @return array{version:int,documents:array<string,array>} */
function sectionIndexLoad(string $jKey, string $layer = 'system'): array
{
    $path = sectionIndexPath($jKey, $layer);
    $data = $path !== '' && is_file($path) ? json_decode((string)file_get_contents($path), true) : null;
    $documents = is_array($data['documents'] ?? null) ? $data['documents'] : [];
    $out = ['version' => SECTION_INDEX_VERSION, 'documents' => $documents];
    // Parallel-section comparisons (section_parallels.php), keyed "topic|act|token".
    if (is_array($data['parallels'] ?? null) && $data['parallels']) $out['parallels'] = $data['parallels'];
    return $out;
}

/**
 * Loads the index as it is now, lets $mutate change it, and saves it, under a lock and atomically,
 * as updateRulesJson() does for rules. Returning false from $mutate skips the save.
 */
function sectionIndexUpdate(string $jKey, string $layer, callable $mutate): mixed
{
    $path = sectionIndexPath($jKey, $layer);
    if ($path === '') return false;
    $dir = dirname($path);
    if (!is_dir($dir)) @mkdir($dir, 0775, true);

    $lock = @fopen(legalDataLockPath($path), 'c');
    if ($lock) flock($lock, LOCK_EX);
    try {
        $index = sectionIndexLoad($jKey, $layer);
        $result = $mutate($index);
        if ($result === false) return false;
        $json = json_encode($index, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($json === false) return false;
        $tmp = $path . '.tmp' . getmypid();
        if (@file_put_contents($tmp, $json) === false) return false;
        if (!@rename($tmp, $path)) {
            @unlink($tmp);
            return false;
        }
        return $result;
    } finally {
        if ($lock) {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}

function sectionIndexTextHash(string $text): string
{
    return sha1((string)preg_replace('/\s+/', ' ', trim($text)));
}

/**
 * A document's record brought up to date with the sections it carries now. A section whose text is
 * unchanged keeps its judgments; one whose text changed starts over; one no longer carried is marked
 * missing. Pure.
 *
 * $keepOthers is for a contents-list document, where only some sections are ever fetched: one not in $sections this time
 * was not dropped by the page, so it is left as it was.
 *
 * @param array<string,string> $sections section number => text
 */
function sectionIndexMergeDocument(array $doc, array $sections, string $designation, string $now, bool $keepOthers = false): array
{
    $existing = is_array($doc['sections'] ?? null) ? $doc['sections'] : [];
    $merged = [];
    foreach ($sections as $token => $text) {
        $token = (string)$token;
        $hash = sectionIndexTextHash((string)$text);
        $prior = $existing[$token] ?? null;
        if (is_array($prior) && ($prior['text_hash'] ?? '') === $hash) {
            unset($prior['missing_since']);
            $merged[$token] = $prior;
            continue;
        }
        $record = [
            'heading' => mb_substr(trim((string)preg_replace('/\s+/', ' ', (string)$text)), 0, 140),
            'text_hash' => $hash,
            'words' => str_word_count((string)$text),
            'first_seen' => (string)($prior['first_seen'] ?? $now),
            'examined' => [],
            'topics' => [],
        ];
        if (is_array($prior)) {
            $record['changed_at'] = $now;
            $record['previous_hash'] = (string)($prior['text_hash'] ?? '');
        }
        $merged[$token] = $record;
    }
    foreach ($existing as $token => $prior) {
        if (isset($merged[$token]) || !is_array($prior)) continue;
        if (!$keepOthers) $prior['missing_since'] ??= $now;
        $merged[(string)$token] = $prior;
    }

    $doc['designation'] = $designation;
    $doc['read_at'] = $now;
    $doc['sections'] = $merged;
    // Reading is what the flag asked for; what it turned up and still owes shows in the sections themselves.
    // A page that now yields sections is no longer one that read as too few (Wyoming's PDF, found by a later reader).
    unset($doc['reread'], $doc['too_few']);
    return $doc;
}

/** Sections a document carries now, as opposed to ones it once carried. */
function sectionIndexLiveSections(array $doc): array
{
    return array_filter((array)($doc['sections'] ?? []), static fn($s): bool => is_array($s) && empty($s['missing_since']));
}

/**
 * Whether the page check's refusal of a section still stands, so the section is not fetched and checked again: it
 * refused it recently, and, for a section it could not locate, did so with the current check. A section reported as not
 * on the page by an older check (before it knew a heading shape) is looked for again once.
 */
function sectionIndexRefusalStands(array $section): bool
{
    $page = (array)($section['page'] ?? []);
    if (($page['contains'] ?? null) !== false || !sectionIndexRecently((string)($page['checked_at'] ?? ''))) return false;
    if (!str_contains((string)($page['reason'] ?? ''), 'locatable section heading')) return true;
    return (int)($page['v'] ?? 0) >= SECTION_INDEX_PAGE_CHECK_VERSION;
}

/** Subjects a section has been judged against, less an empty reading by an older reader that may have been cut short. */
function sectionIndexExamined(array $section): array
{
    if (empty($section['topics']) && (int)($section['read_by'] ?? 0) < SECTION_INDEX_JUDGE_VERSION
        && (int)($section['words'] ?? 0) >= SECTION_INDEX_RECHECK_MIN_WORDS) return [];
    return (array)($section['examined'] ?? []);
}

/**
 * Subjects each live section has not yet been judged against.
 *
 * @param string[] $topicKeys
 * @return array<string,string[]> section number => subjects
 */
function sectionIndexUnexamined(array $doc, array $topicKeys): array
{
    $out = [];
    foreach (sectionIndexLiveSections($doc) as $token => $section) {
        // Refused by the page check (repealed, heading only, not locatable): nothing to judge until the text changes or the refusal ages.
        if (sectionIndexRefusalStands($section)) continue;
        $need = array_values(array_diff($topicKeys, sectionIndexExamined($section)));
        if ($need) $out[(string)$token] = $need;
    }
    return $out;
}

/**
 * Confirmed pairings for subjects still wanted that no admission has settled: never tried, or tried
 * and failed long enough ago to try again.
 *
 * @return array<int,array{section:string,topic_key:string}>
 */
function sectionIndexAdmissionOwed(array $doc, array $wantedKeys): array
{
    $out = [];
    foreach (sectionIndexLiveSections($doc) as $token => $section) {
        foreach ((array)($section['topics'] ?? []) as $topicKey => $judgment) {
            if (($judgment['verdict'] ?? '') !== 'yes' || !in_array($topicKey, $wantedKeys, true)) continue;
            $tried = (array)($judgment['admission'] ?? []);
            if ($tried && (!empty($tried['ok']) || sectionIndexRecently((string)($tried['at'] ?? '')))) continue;
            $out[] = ['section' => (string)$token, 'topic_key' => (string)$topicKey];
        }
    }
    return $out;
}

/**
 * Sections of a document that another indexed document already judged against every subject. The same section
 * on a mirror or an older printing is not judged again; its answers are the section's. Matched by section number
 * alone, so two acts of one state sharing a section number would hide each other, which the states on file do not do.
 *
 * @return array<string,true> section number => true
 */
function sectionIndexJudgedElsewhere(array $index, string $exceptUrl, array $topicKeys): array
{
    $out = [];
    foreach ((array)($index['documents'] ?? []) as $url => $doc) {
        if ((string)$url === $exceptUrl) continue;
        foreach (sectionIndexLiveSections((array)$doc) as $token => $section) {
            if (!array_diff($topicKeys, sectionIndexExamined($section))) $out[(string)$token] = true;
        }
    }
    return $out;
}

/**
 * Proposed pairings not yet confirmed, limited to subjects someone still wants a source for.
 *
 * @param string[] $wantedKeys
 * @return array<int,array{section:string,topic_key:string}>
 */
function sectionIndexUnconfirmed(array $doc, array $wantedKeys): array
{
    $out = [];
    foreach (sectionIndexLiveSections($doc) as $token => $section) {
        foreach ((array)($section['topics'] ?? []) as $topicKey => $judgment) {
            if (($judgment['verdict'] ?? '') === 'proposed' && in_array($topicKey, $wantedKeys, true)) {
                $out[] = ['section' => (string)$token, 'topic_key' => (string)$topicKey];
            }
        }
    }
    return $out;
}

/**
 * Sections of a document that reading it would judge: those not yet judged against some subject. In a contents list
 * only sections whose titles suggest a wanted subject are ever fetched, so an old empty reading of any other section
 * (Massachusetts's Chapter 180) is not work the document can do; counting it kept the document owed forever.
 *
 * @return array<string,string[]> section number => subjects
 */
function sectionIndexOwedSections(array $doc, array $topicKeys, array $wantedKeys): array
{
    $unexamined = sectionIndexUnexamined($doc, $topicKeys);
    if (($doc['kind'] ?? '') !== 'contents') return $unexamined;
    return array_filter($unexamined, static fn($need, $token): bool => (bool)array_intersect((array)($doc['contents'][$token]['candidates'] ?? []), $wantedKeys), ARRAY_FILTER_USE_BOTH);
}

/**
 * Whether reading this document again would do anything: some section not yet judged against some
 * subject, a wanted pairing not yet confirmed, or a confirmed one not yet admitted. False means every
 * answer is already on file.
 */
function sectionIndexOwesWork(array $doc, array $topicKeys, array $wantedKeys): bool
{
    // Set when a record is known to need reading again whatever it holds (a list of headings whose section links lead to the text).
    if (!empty($doc['reread'])) return true;
    // A page judged too small by an older reader is read again once: Massachusetts's chapter pages (bare section numbers) were.
    // The record holds the count it found, and 0 is the commonest: a PDF that read as no text (Wyoming's, South Dakota's),
    // so the key's presence is what marks it, not a nonzero value.
    // A heading list keeps the judgments made of its real sections, so it is recognised by its flag; any other record
    // that holds sections was read successfully, whatever count an earlier reading left in it.
    $tooFew = array_key_exists('too_few', $doc) && (empty($doc['sections']) || !empty($doc['heading_only']));
    if ($tooFew && (int)($doc['reader'] ?? 0) < SECTION_INDEX_READER_VERSION) return true;
    // A page with too few sections to read whole is looked at again only after a while. One recorded before contents
    // lists could be read (no contents_checked) is looked at once more, since it may be one.
    if ($tooFew) return empty($doc['contents_checked']) || !sectionIndexRecently((string)($doc['read_at'] ?? ''), 365);
    $unexamined = sectionIndexOwedSections($doc, $topicKeys, $wantedKeys);
    if (($doc['kind'] ?? '') === 'contents' && sectionIndexContentsOwes($doc, $topicKeys, $wantedKeys)) return true;
    return $doc === []
        || $unexamined !== []
        || sectionIndexUnconfirmed($doc, $wantedKeys) !== []
        || sectionIndexAdmissionOwed($doc, $wantedKeys) !== [];
}

/**
 * Contents-list work still owed: a title not yet screened against some subject, or a section whose title made it a
 * candidate for a wanted subject that has not been fetched and judged.
 */
function sectionIndexContentsOwes(array $doc, array $topicKeys, array $wantedKeys): bool
{
    $sections = (array)($doc['sections'] ?? []);
    foreach ((array)($doc['contents'] ?? []) as $token => $entry) {
        if (array_diff($topicKeys, (array)($entry['screened'] ?? []))) return true;
        if (!array_intersect((array)($entry['candidates'] ?? []), $wantedKeys)) continue;
        $record = $sections[$token] ?? null;
        if (!is_array($record)) return true;
        // Refused by the page check recently: waits, as in sectionIndexUnexamined().
        if (sectionIndexRefusalStands($record)) continue;
    }
    return false;
}

/** A section number as (stem, number, letter) so "14-3-859" sorts after "14-3-851" and "81-308A" after "81-308". */
function sectionIndexNaturalKey(string $token): array
{
    return preg_match('/^(.*?)(\d+)([A-Za-z]?)$/', $token, $m) ? [$m[1], (int)$m[2], strtolower($m[3])] : [$token, 0, ''];
}

/**
 * Admission units for one subject: sections owed an admission, grouped into runs where they sit next to each other
 * among the document's sections (same chapter stem, no section between them that is not owed, numbers at most
 * $maxGap apart, so a range never names a section the document does not carry). A run of $minRun or more is one unit; anything shorter is one unit per section.
 *
 * @param string[] $allTokens every live section of the document
 * @param array<string,true> $owed sections owed for this subject
 * @return array<int,string[]> units, each a list of section numbers in order
 */
function sectionIndexRuns(array $allTokens, array $owed, int $minRun = 3, int $maxGap = 1): array
{
    usort($allTokens, static fn(string $a, string $b): int => sectionIndexNaturalKey($a) <=> sectionIndexNaturalKey($b));
    $units = [];
    $run = [];
    $flush = static function () use (&$units, &$run, $minRun): void {
        if (count($run) >= $minRun) $units[] = $run;
        else foreach ($run as $token) $units[] = [$token];
        $run = [];
    };
    foreach ($allTokens as $token) {
        if (!isset($owed[$token])) {
            $flush();
            continue;
        }
        if ($run) {
            [$stem, $number] = sectionIndexNaturalKey($token);
            [$lastStem, $lastNumber] = sectionIndexNaturalKey(end($run));
            if ($stem !== $lastStem || $number - $lastNumber > $maxGap) $flush();
        }
        $run[] = $token;
    }
    $flush();
    return $units;
}

/**
 * What the index knows about each subject: 'covered' (a confirmed section), 'pending' (proposed, not
 * yet confirmed), 'not_addressed' (every live section of every indexed document judged, none addresses
 * it, which says nothing about law outside those documents), or 'unexamined'.
 *
 * @param string[] $topicKeys
 * @return array<string,string> subject => state
 */
function sectionIndexCoverage(array $index, array $topicKeys): array
{
    $out = [];
    foreach ($topicKeys as $topicKey) {
        $states = ['covered' => false, 'pending' => false, 'unexamined' => false, 'any' => false];
        foreach ((array)($index['documents'] ?? []) as $doc) {
            // A contents list reads only the sections its titles pointed to, so it can show a subject covered but never that no section addresses it.
            $partial = (($doc['kind'] ?? '') === 'contents');
            foreach (sectionIndexLiveSections((array)$doc) as $section) {
                if (!$partial) $states['any'] = true;
                if (!$partial && !in_array($topicKey, sectionIndexExamined($section), true)) $states['unexamined'] = true;
                $verdict = (string)($section['topics'][$topicKey]['verdict'] ?? '');
                if ($verdict === 'yes') $states['covered'] = true;
                if ($verdict === 'proposed') $states['pending'] = true;
            }
        }
        $out[$topicKey] = match (true) {
            $states['covered'] => 'covered',
            $states['pending'] => 'pending',
            !$states['any'] || $states['unexamined'] => 'unexamined',
            default => 'not_addressed',
        };
    }
    return $out;
}
