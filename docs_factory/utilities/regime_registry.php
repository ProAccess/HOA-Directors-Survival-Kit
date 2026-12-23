<?php

/**
 * Loads the declared jurisdiction regime registry and reports how the stored corpus lines
 * up against it.
 *
 * Why a declared registry rather than inference: counting distinct chapters in stored
 * citations cannot tell "this state has one unified act" apart from "we only ever collected
 * sources for one of its several acts". us/nv and us/az look identical by that measure —
 * both almost entirely single-regime — but Nevada's NRS 116 genuinely covers every
 * association type, while Arizona simply has zero condominium sources. One needs no
 * multiplication and the other has a silent coverage hole. Only a declaration separates them.
 *
 * Usage:
 *   php docs_factory/utilities/regime_registry.php --report
 *   php docs_factory/utilities/regime_registry.php --report --jurisdictions=us/az,us/va
 *   php docs_factory/utilities/regime_registry.php --validate
 */

require_once __DIR__ . '/legal_maint.php';
require_once __DIR__ . '/citation_regimes.php';

function regimeRegistryPath(): string
{
    return systemBase() . '/jurisdiction_regimes.json';
}

/** Words that mark a remark about the retrieval or the name, not part of an act's name. */
const REGIME_LABEL_COMMENTARY = '/\b(?:no (?:formal )?short title|short title|no formal|retrieved|chapter (?:heading|description|title|index)|publisher (?:gives|gave|shows|states)|secondary sources|label used|not (?:directly )?(?:found|shown|seen|retrieved|confirmed|visible|verified)|un(?:confirmed|verified)|\\bconfirmed\\b|was not|\\bI\\s+(?:did|saw|only|could|retrieved)|(?:pages?|code page)\b[^;,.]*\b(?:give|gives|gave|show|shows|did not))\b/i';

/**
 * An act's name without the model's remarks about how it found it.
 *
 * The bootstrap asks for the act's name as the statute states it, and the model sometimes adds what it could not find:
 * "Cooperative affordable housing corporations (Title 13, Chapter 85, Subchapter 2). The retrieved pages give no formal
 * short title." Twenty names in fourteen states carried such remarks (2026-10-12). The name is shown to administrators,
 * woven into sentences of the reports, and joined into the statutory framing of the AI search prompts, where a remark
 * about retrieval is noise at best. What is removed is returned as a note, so nothing is lost.
 *
 * Three shapes are removed: a sentence of remark after the name's closing parenthesis; a trailing ", which is …" or
 * "; …" clause outside parentheses; and a remark clause inside parentheses ("(D.C. Code Title 42, Chapter 19; the
 * chapter heading, no formal short title retrieved)" keeps "(D.C. Code Title 42, Chapter 19)"). A name with no remark
 * is returned exactly as given: "D.C. Code" and "Pa.C.S." contain periods that are not sentence ends.
 *
 * @return array{label:string,note:string}
 */
function regimeCleanActLabel(string $raw): array
{
    return regimeStripRemarks($raw, false);
}

/**
 * The shared work of regimeCleanActLabel() and regimeCleanCitationPrefix(). $sentenceAfterWord also accepts a remark
 * sentence that follows a word ("…is confirmed as part of the act. The first and last section numbers were not
 * retrieved."), which a citation range has and an act name does not: a name's periods are abbreviations ("D.C. Code").
 *
 * @return array{label:string,note:string}
 */
function regimeStripRemarks(string $raw, bool $sentenceAfterWord): array
{
    $original = trim((string)preg_replace('/\s+/', ' ', $raw));
    $label = $original;
    $notes = [];
    $isRemark = static fn(string $s): bool => preg_match(REGIME_LABEL_COMMENTARY, $s) === 1;

    // A sentence of remark after the closing parenthesis.
    $sentenceEnd = $sentenceAfterWord ? '(?:\)|[a-z]{3,})' : '\)';
    if (preg_match('/^(.*?' . $sentenceEnd . ')\.\s+((?:The|This|It|I|No|Nothing|Secondary|Not|Only)\b.*)$/s', $label, $m) && $isRemark($m[2])) {
        $notes[] = trim($m[2]);
        $label = $m[1];
    }

    // A trailing clause outside parentheses, cut from the right so that a clause which is itself part of the name survives.
    for ($guard = 0; $guard < 4; $guard++) {
        $cut = -1;
        $depth = 0;
        for ($i = 0, $n = strlen($label); $i < $n; $i++) {
            $c = $label[$i];
            if ($c === '(') $depth++;
            elseif ($c === ')') $depth = max(0, $depth - 1);
            elseif ($depth === 0 && ($c === ';' || strncasecmp(substr($label, $i), ', which ', 8) === 0)) $cut = $i;
        }
        if ($cut < 0 || !$isRemark(substr($label, $cut))) break;
        $notes[] = trim(ltrim(substr($label, $cut), ';, '));
        $label = rtrim(substr($label, 0, $cut));
    }

    // Remark clauses inside a parenthesis.
    $label = (string)preg_replace_callback('/\(([^()]*)\)/', static function (array $m) use ($isRemark, &$notes): string {
        $kept = [];
        foreach (explode(';', $m[1]) as $clause) {
            if ($isRemark($clause)) $notes[] = trim($clause);
            else $kept[] = trim($clause);
        }
        $kept = array_values(array_filter($kept, static fn($c) => $c !== ''));
        return $kept ? '(' . implode('; ', $kept) . ')' : '';
    }, $label);

    if (!$notes) return ['label' => $original, 'note' => ''];
    $label = trim((string)preg_replace('/\s+/', ' ', rtrim($label, " .;,")));
    // "et seq." ends with a period that belongs to it.
    if (preg_match('/\bet seq$/i', $label)) $label .= '.';
    if (mb_strlen($label) < 3) return ['label' => $original, 'note' => ''];
    return ['label' => $label, 'note' => mb_substr(implode(' ', $notes), 0, 500)];
}

/**
 * A citation range as people and AI prompts should see it, without the model's notes on what it could not retrieve:
 * "Title 13, §1742 to §1764 (Chapter 85, Subchapter 2). I did not retrieve the subchapter's first section, so the start
 * of the range is unconfirmed." shows as "Title 13, §1742 to §1764 (Chapter 85, Subchapter 2)". Display only: the stored
 * range is parsed to build matching rules (regimeParseCitationRange, regimeRuleFromSpan), so it is never rewritten.
 *
 * @return array{text:string,note:string}
 */
function regimeCleanCitationPrefix(string $raw): array
{
    $text = trim((string)preg_replace('/\s+/', ' ', $raw));
    $notes = [];
    // "47-04.1-01 to 47-04.1-[last section not retrieved]" is an open-ended range.
    if (preg_match('/\s+to\s+\S*?\[([^\]]*)\]/', $text, $m) && preg_match(REGIME_LABEL_COMMENTARY, $m[1])) {
        $notes[] = trim($m[1]);
        $text = (string)preg_replace('/\s+to\s+\S*?\[[^\]]*\]/', ' et seq.', $text, 1);
    }
    $stripped = regimeStripRemarks($text, true);
    if ($stripped['note'] !== '') {
        $notes[] = $stripped['note'];
        $text = $stripped['label'];
    }
    if (!$notes) return ['text' => trim((string)preg_replace('/\s+/', ' ', $raw)), 'note' => ''];
    return ['text' => $text, 'note' => mb_substr(implode(' ', $notes), 0, 500)];
}

function loadRegimeRegistry(): array
{
    // Decoding the registry (~870 KB) costs ~4 ms, and act matching calls this once per citation: a health check of
    // one state spent seconds here. Reading the file is ~0.04 ms, so the decoded copy is reused only while the text is
    // byte-for-byte the same; any writer, in this request or another, is seen at once.
    static $raw = null;
    static $decoded = [];
    $path = regimeRegistryPath();
    if (!is_file($path)) return [];
    $text = (string)file_get_contents($path);
    if ($text !== $raw) {
        $data = json_decode($text, true);
        $decoded = is_array($data['jurisdictions'] ?? null) ? $data['jurisdictions'] : [];
        $raw = $text;
    }
    return $decoded;
}

/**
 * Discovery passes for a jurisdiction: one per declared act when the entry is ratified and
 * declares more than one, otherwise a single unqualified pass.
 *
 * Shared by the batch queue and the interactive search so the two cannot drift. They did:
 * the queue was taught to expand per regime while the interactive button was not, and the
 * first real use returned an unqualified ORS ch. 94 source for a topic whose ch. 100
 * counterpart had just been deleted.
 *
 * @return array<int,array> a regime array per pass; a single empty array means unqualified
 */
function discoveryRegimePasses(string $jKey): array
{
    return regimeSearchPasses(loadRegimeRegistry()[$jKey] ?? []);
}

/**
 * Search passes for one registry entry. An act with no qualifier cannot be searched on its
 * own - its pass would repeat the ordinary search word for word - so unless every act has one,
 * the state gets a single ordinary pass rather than paying several times for the same answer.
 */
function regimeSearchPasses(array $entry): array
{
    if (empty($entry['verified'])) return [[]];

    $regimes = array_values(array_filter(
        (array)($entry['regimes'] ?? []),
        static fn($r): bool => is_array($r) && trim((string)($r['key'] ?? '')) !== ''
    ));
    if (count($regimes) < 2) return [[]];

    foreach ($regimes as $regime) {
        if (trim((string)($regime['qualifier'] ?? '')) === '') return [[]];
    }
    return $regimes;
}

/** Declared regimes for a jurisdiction, excluding overlays. */
function declaredRegimes(string $jKey): array
{
    $entry = loadRegimeRegistry()[$jKey] ?? [];
    return is_array($entry['regimes'] ?? null) ? $entry['regimes'] : [];
}

/**
 * Sources in use per recorded act: how many cite it at all, and which cite ONLY it. Only the
 * latter may be set aside when a person removes the act; a source citing another act as well
 * still carries that act's authority.
 *
 * @return array<string,array{any:int,only:int,only_indexes:int[]}>
 */
function actsReviewSourcesByAct(string $jKey): array
{
    $out = [];
    foreach ((array)(loadRulesJson($jKey, 'system')['sources'] ?? []) as $i => $source) {
        if (!is_array($source) || (string)($source['admission_status'] ?? '') === 'rejected') continue;
        $acts = matchDeclaredRegimes($jKey, (string)($source['citation'] ?? ''));
        foreach ($acts as $key) {
            $out[$key] ??= ['any' => 0, 'only' => 0, 'only_indexes' => []];
            $out[$key]['any']++;
            if (count($acts) === 1) {
                $out[$key]['only']++;
                $out[$key]['only_indexes'][] = (int)$i;
            }
        }
    }
    return $out;
}

/**
 * What is known about an act without reading any page. Pure.
 * person_confirmed | no_evidence | confirmed (its state was confirmed) | the last blocked result | unchecked
 */
function regimeActStoredStatus(array $entry, array $node): string
{
    if (!empty($node['person_confirmed'])) return 'person_confirmed';
    if (empty($node['evidence'])) return 'no_evidence';
    if (!empty($entry['verified'])) return 'confirmed';
    $last = (string)($entry['ratify_last']['acts'][(string)($node['key'] ?? '')] ?? '');
    return $last !== '' ? $last : 'unchecked';
}

/**
 * A state's recorded acts for display beside its sources. Reads the registry and the saved sources only:
 * no page fetches, so it is cheap enough to load with the source list.
 *
 * @return array{verified:bool,label:string,acts:array<int,array<string,mixed>>}
 */
function regimeActsSummary(string $jKey): array
{
    $entry = (array)(loadRegimeRegistry()[$jKey] ?? []);
    $citing = actsReviewSourcesByAct($jKey);
    $acts = [];
    foreach (['regimes' => 'act', 'overlays' => 'overlay'] as $bucket => $kind) {
        foreach ((array)($entry[$bucket] ?? []) as $node) {
            if (!is_array($node)) continue;
            $key = (string)($node['key'] ?? '');
            $evidence = array_values(array_map(static fn($r): array => [
                'authority' => (string)($r['authority'] ?? ''),
                'url' => (string)($r['url'] ?? ''),
                'quote' => (string)($r['quote'] ?? ''),
            ], array_filter((array)($node['evidence'] ?? []), 'is_array')));
            $acts[] = [
                'key' => $key,
                'kind' => $kind,
                'label' => (string)($node['label'] ?? $key),
                'citation' => regimeCleanCitationPrefix((string)($node['citation_prefix'] ?? ''))['text'],
                'applies_when' => (string)($node['applies_when'] ?? ''),
                'confidence' => array_key_exists('bootstrap_confidence', $node) ? (float)$node['bootstrap_confidence'] : null,
                'sources' => (int)($citing[$key]['any'] ?? 0),
                'sources_only' => (int)($citing[$key]['only'] ?? 0),
                'evidence' => $evidence,
                'has_passage' => (bool)array_filter($evidence, static fn(array $r): bool => trim($r['quote']) !== ''),
                'status' => regimeActStoredStatus($entry, $node),
                'person_confirmed' => is_array($node['person_confirmed'] ?? null) ? [
                    'by' => (string)($node['person_confirmed']['by'] ?? ''),
                    'on' => (string)($node['person_confirmed']['on'] ?? ''),
                ] : null,
                'text_pages' => array_values(array_filter((array)($node['text_pages'] ?? []), 'is_string')),
                'text_pages_by' => (string)($node['text_pages_by'] ?? ''),
            ];
        }
    }
    return ['verified' => !empty($entry['verified']), 'label' => (string)($entry['label'] ?? $jKey), 'acts' => $acts];
}

/** Raised when the targeted search improves, so acts it could not settle are searched again. */
// 4: falls back to a code publisher when no official page proves the act (us/co, 2026-09-27).
const REGIME_EVIDENCE_SEARCH_VERSION = 4;

/**
 * Declared acts and overlays still owing a targeted search: no usable evidence, or evidence whose
 * page the last confirmation could not read (us/ga's condominium proof sits on a publisher that
 * refuses automated reads, so re-reading it can never succeed).
 *
 * @return array<int,array{bucket:string,index:int,node:array,replace_unreadable:bool}>
 */
function regimeEvidenceSearchOwed(array $entry): array
{
    $owed = [];
    $lastActs = empty($entry['verified']) ? (array)($entry['ratify_last']['acts'] ?? []) : [];
    foreach (['regimes', 'overlays'] as $bucket) {
        foreach ((array)($entry[$bucket] ?? []) as $index => $node) {
            if (!is_array($node)) continue;
            // A record with no page or no quote proves nothing, as us/ak's UCIOA entry showed.
            $usable = array_filter((array)($node['evidence'] ?? []), static fn($r): bool =>
            is_array($r) && trim((string)($r['url'] ?? '')) !== '' && trim((string)($r['quote'] ?? '')) !== '');
            $unreadable = $usable && in_array((string)($lastActs[(string)($node['key'] ?? '')] ?? ''), ['unreachable', 'unreadable'], true);
            if ($usable && !$unreadable) continue;
            $attempt = (array)($node['evidence_search'] ?? []);
            if (!empty($attempt['attempted_on']) && (int)($attempt['version'] ?? 1) >= REGIME_EVIDENCE_SEARCH_VERSION) {
                // A page that did not answer, or an AI reply that could not be read, taught nothing: one more try.
                $retry = !empty($attempt['transient']) && (int)($attempt['retries'] ?? 0) < 1;
                if (!$retry && (!$unreadable || !empty($attempt['for_unreadable_proof']))) continue;
            }
            $owed[] = ['bucket' => $bucket, 'index' => (int)$index, 'node' => $node, 'replace_unreadable' => $unreadable];
        }
    }
    return $owed;
}

/**
 * Every declared regime a citation touches.
 *
 * Prefixes are tested longest-first, not in declaration order, because acts nest as strings:
 * "35-8A-315" starts with both "35-8A" and "35-8", and "38-33.3-308" starts with both
 * "38-33.3" and "38-33". Shortest-match-wins would file every Uniform Condominium Act
 * citation under the superseded act it replaced.
 *
 * Returns every match rather than the first, so a citation naming sections from two acts is
 * reported as ambiguous instead of being silently filed under whichever was declared first.
 * Virginia needs this: 55.1-1805 and 55.1-1959 are different acts in one title.
 *
 * @return string[] sorted, unique regime keys
 */
/**
 * Numeric span from a citation range, or null.
 *
 * Accepts either dash: models emit both "4000-6150" and "4000–6150", and
 * `citationSectionSignature()` treats them differently — the en-dash form splits into two
 * section tokens while the hyphen form becomes a single token that looks like a section
 * number. Neither is usable as a range, so it is parsed here instead.
 */
function regimeParseCitationRange(string $citation): ?array
{
    // A hyphenated section ("47-200") must never reach the numeric parser below, which reads
    // "Conn. Gen. Stat. §§ 47-200 to 47-295" as the range 47-200 and matched no CT citation.
    $section = '\d+[A-Za-z]?(?:[.\-]\d+[A-Za-z]?)*-\d+[A-Za-z]?';
    if (preg_match('/\b' . $section . '\b/u', $citation)) {
        if (!preg_match('/\b(' . $section . ')\b(?:\s+(?:to|through|thru)\s+|\s*[\x{2013}\x{2014}]\s*|\s+-\s+)(?:§+\s*)?(' . $section . ')\b/iu', $citation, $h)) return null;
        $range = ['min' => $h[1], 'max' => $h[2]];
        return regimeRangeIsValid($range) ? $range : null;
    }

    // The section symbol may be repeated on the upper bound ("Civil Code §4000-§4795"), and
    // requiring digits immediately after the dash silently fails to parse that form.
    // Whole numbers only: "317A.001 to 317A.909" once parsed as 1..317 (us/mn, 2026-10-01).
    if (!preg_match('/(?<![\w.\/])(\d+(?:\.\d+)?)(?![\w\/])\s*(?:[-\x{2010}-\x{2015}]|\s(?:to|through|thru)\s)\s*§?\s*(\d+(?:\.\d+)?)(?![\w.\/])/u', $citation, $m)) return null;

    $min = (float)$m[1];
    $max = (float)$m[2];
    return $min <= $max ? ['min' => $min, 'max' => $max] : null;
}

/**
 * A hyphenated section split into its chapter stem and final number: "27-31-100" becomes
 * stem "27-31", number 100. Null for flat or dotted numbers, which compare as plain numbers.
 */
function regimeSectionParts(string $section): ?array
{
    $bare = (string)preg_replace('/(?:\s*\([0-9a-zA-Z]{1,4}\))+$/', '', trim($section));
    // "11B-111.10" is a section inserted after 11B-111, so it compares as 111.
    if (!preg_match('/^(.+)-(\d+)(?:\.\d+)?([A-Za-z]?)$/', $bare, $m)) return null;
    return ['stem' => strtolower($m[1]), 'num' => (int)$m[2], 'suffix' => strtolower($m[3])];
}

function regimeRangeIsNumeric(array $range): bool
{
    return is_numeric($range['min'] ?? null) && is_numeric($range['max'] ?? null);
}

/** A range is either two plain numbers, or two hyphenated sections sharing one chapter stem. */
function regimeRangeIsValid(array $range): bool
{
    if (!isset($range['min'], $range['max'])) return false;
    if (regimeRangeIsNumeric($range)) return (float)$range['min'] <= (float)$range['max'];

    $lo = regimeSectionParts((string)$range['min']);
    $hi = regimeSectionParts((string)$range['max']);
    return $lo !== null && $hi !== null && $lo['stem'] === $hi['stem']
        && ([$lo['num'], $lo['suffix']] <=> [$hi['num'], $hi['suffix']]) <= 0;
}

/** Number of sections a range spans, for choosing the widest of several probe answers. */
function regimeRangeWidth(array $range): float
{
    if (!regimeRangeIsValid($range)) return 0.0;
    if (regimeRangeIsNumeric($range)) return (float)$range['max'] - (float)$range['min'];
    return (float)(regimeSectionParts((string)$range['max'])['num'] - regimeSectionParts((string)$range['min'])['num']);
}

/**
 * Whether two ranges share any section. Ranges in the same chapter that do not overlap are
 * different acts: Georgia's Condominium Act (44-3-70 to 117) and Property Owners' Association
 * Act (44-3-220 to 235) share a chapter stem and nothing else.
 */
function regimeRangesOverlap(array $a, array $b): bool
{
    if (!regimeRangeIsValid($a) || !regimeRangeIsValid($b)) return false;
    if (regimeRangeIsNumeric($a) !== regimeRangeIsNumeric($b)) return false;
    if (regimeRangeIsNumeric($a)) {
        return (float)$a['min'] <= (float)$b['max'] && (float)$b['min'] <= (float)$a['max'];
    }

    $aLo = regimeSectionParts((string)$a['min']);
    $aHi = regimeSectionParts((string)$a['max']);
    $bLo = regimeSectionParts((string)$b['min']);
    $bHi = regimeSectionParts((string)$b['max']);
    if ($aLo['stem'] !== $bLo['stem']) return false;
    return ([$aLo['num'], $aLo['suffix']] <=> [$bHi['num'], $bHi['suffix']]) <= 0
        && ([$bLo['num'], $bLo['suffix']] <=> [$aHi['num'], $aHi['suffix']]) <= 0;
}

/**
 * True when a section token falls inside a declared numeric range.
 *
 * Restricted to purely numeric tokens. Codes like North Carolina's "47F-3-102" carry meaning
 * in their segments, and reducing one to its leading number would place it in ranges it has
 * nothing to do with.
 */
function regimeSectionInRange(string $section, array $range): bool
{
    // citationSectionSignature() deliberately keeps trailing subsection markers on the
    // token (e.g. "4765(a)(4)", "5550(a)") for other consumers that need to distinguish
    // subsections. Those markers are not part of the section NUMBER and must not disqualify
    // an otherwise-numeric section from a range test - confirmed 2026-09-17: California
    // Civil Code §§ 4765(a)(4)-(5) and § 5550(a)-(b) both fall inside the state's declared
    // 4000-6150 range but were reported as matching no act because the untrimmed token
    // failed the purely-numeric check below. Multi-segment codes like "47F-3-102" have no
    // trailing "(...)" group, so they are unaffected and still correctly fail this check.
    $bare = (string)preg_replace('/(?:\s*\([0-9a-zA-Z]{1,4}\))+$/', '', $section);

    // Hyphenated ranges compare within one chapter stem, so "47F-3-102" can only ever fall
    // inside a "47F-3-..." range and never inside a numeric one.
    if (!regimeRangeIsNumeric($range)) {
        if (!regimeRangeIsValid($range)) return false;
        $parts = regimeSectionParts($bare);
        $lo = regimeSectionParts((string)$range['min']);
        $hi = regimeSectionParts((string)$range['max']);
        if ($parts === null || $parts['stem'] !== $lo['stem']) return false;
        $key = [$parts['num'], $parts['suffix']];
        return ($key <=> [$lo['num'], $lo['suffix']]) >= 0 && ($key <=> [$hi['num'], $hi['suffix']]) <= 0;
    }

    // A letter suffix marks an inserted section (MCL 559.184a sits between 559.184 and 559.185).
    if (!preg_match('/^(\d+(?:\.\d+)?)[A-Za-z]?$/', $bare, $m)) return false;

    $value = (float)$m[1];
    return $value >= (float)($range['min'] ?? 0) && $value <= (float)($range['max'] ?? 0);
}

/**
 * Whether an act's section numbers can be read in the code a section was cited in. An act that names its code
 * (match.code, a citation_profile code_names label) refuses a section cited in another code: California's
 * Corporations Code numbers sections inside the Civil Code's Davis-Stirling range. A citation naming no code
 * is not refused, as there is nothing to tell the two apart.
 */
function regimeCodeAdmits(array $regime, string $code): bool
{
    $own = trim((string)($regime['match']['code'] ?? ''));
    return $own === '' || $code === '' || strcasecmp($own, $code) === 0;
}

function matchDeclaredRegimes(string $jKey, string $citation): array
{
    return matchRegimesInEntry(loadRegimeRegistry()[$jKey] ?? [], $citation, $jKey);
}

/** matchDeclaredRegimes() against an entry that may not be saved yet, so a proposed rule can be tried first. */
function matchRegimesInEntry(array $entry, string $citation, string $jKey = ''): array
{
    // Overlays (a narrower import like an interested-director cross-reference, or ordinary
    // corporate law that applies simply because the association is itself incorporated
    // under that title) are a real, recorded act - just not one that should multiply the
    // number of per-act search passes discoveryRegimePasses() runs, which is the only
    // reason declaredRegimes() deliberately excludes them. Leaving them out here instead
    // reported a source citing a recorded overlay as citing an act "not recorded for this
    // state" - wrong, since it plainly was recorded, just in the other array.
    $overlays = is_array($entry['overlays'] ?? null) ? $entry['overlays'] : [];
    $regimes = array_merge(is_array($entry['regimes'] ?? null) ? $entry['regimes'] : [], $overlays);

    $prefixMap = [];
    foreach ($regimes as $regime) {
        foreach ((array)($regime['match']['section_prefixes'] ?? []) as $prefix) {
            $prefixMap[(string)$prefix][] = $regime;
        }
    }
    uksort($prefixMap, static fn($a, $b) => strlen((string)$b) <=> strlen((string)$a));

    $hits = [];
    $codes = citationSectionCodes($citation, $jKey);
    foreach (citationSectionSignature($citation, $jKey) as $section) {
        $code = $codes[$section] ?? '';
        foreach ($prefixMap as $prefix => $owners) {
            if (!str_starts_with($section, (string)$prefix)) continue;
            $owners = array_filter($owners, static fn(array $r): bool => regimeCodeAdmits($r, $code));
            if (!$owners) continue;
            foreach ($owners as $owner) $hits[(string)$owner['key']] = true;
            break;
        }

        // Flat-numbered codes have no shared prefix: California's Davis-Stirling Act spans
        // Civil Code 4000-6150, where 4200 and 6150 have no common leading string.
        foreach ($regimes as $regime) {
            if (!regimeCodeAdmits($regime, $code)) continue;
            foreach ((array)($regime['match']['section_ranges'] ?? []) as $range) {
                if (regimeSectionInRange($section, (array)$range)) $hits[(string)$regime['key']] = true;
            }
        }
    }

    $chapters = citationRegimeKeys($citation, $jKey);
    $acts = citationActs($citation, $jKey);
    foreach ($regimes as $regime) {
        // An act named by its own prefix (765 ILCS 160) is the surest match: no section number has to be guessed from.
        foreach ((array)($regime['match']['acts'] ?? []) as $act) {
            if (in_array(preg_replace('/\s+/', ' ', trim((string)$act)), $acts, true)) $hits[(string)$regime['key']] = true;
        }
        foreach ((array)($regime['match']['chapters'] ?? []) as $chapter) {
            if (in_array((string)$chapter, $chapters, true)) $hits[(string)$regime['key']] = true;
        }
        // Flat-numbered codes reuse section numbers across titles (13-B M.R.S. § 718, 33 M.R.S. § 576), so only the title or law name tells acts apart.
        foreach ((array)($regime['match']['citation_patterns'] ?? []) as $pattern) {
            if (@preg_match('/' . str_replace('/', '\/', (string)$pattern) . '/iu', $citation) === 1) $hits[(string)$regime['key']] = true;
        }
    }

    $hits = array_keys($hits);
    sort($hits);
    return $hits;
}

/** "§ X to § Y" in an act's recorded span, as [X, Y], or null. */
function regimeSpanEnds(string $citationPrefix): ?array
{
    $section = '\d+[A-Za-z]?(?:[.\-]\d+[A-Za-z]?)+';
    if (!preg_match('/(' . $section . ')\s*(?:to|through|thru|[\x{2013}\x{2014}])\s*§*\s*(' . $section . ')/iu', $citationPrefix, $m)) return null;
    return [$m[1], $m[2]];
}

/**
 * The chapter an act occupies, from the first section its span names, ending in its delimiter:
 * "18-13-101" gives "18-13-", "57-8a-101" gives "57-8a-". Nothing for a flat number (13-B § 101)
 * or a title-only stem ("5" of 5-201, "17" of 17-6001): us/me got '101' and us/md '5' that way,
 * each claiming a whole title (2026-10-01). No rule is better than a wrong one.
 */
function regimeChapterStemPrefixes(string $citationRange): array
{
    // The first section as written, not citationSectionSignature()'s sorted first: "IC 32-25.5 (Article 25.5 ...)" sorted to "25.5".
    if (!preg_match('/\d+[A-Za-z]?(?:[.\-]\d+[A-Za-z]?)+/', citationStripNonSectionNumbers($citationRange), $first)) return [];
    if (!preg_match('/^(.+)([.\-])\d+[A-Za-z]?$/', $first[0], $m) || $m[1] === '') return [];
    if ($m[2] === '-' && !preg_match('/[.\-]/', $m[1])) return [];
    return [$m[1] . $m[2]];
}

/**
 * Prefixes covering every section from $first to $last. Where the two first differ in a numbered
 * segment, one prefix per value of it ("36B-1-101" to "36B-4-120" gives 36B-1- to 36B-4-; "1601-101"
 * to "1604-118" gives 1601- to 1604-), which leaves the title's other chapters alone. Otherwise
 * their shared leading segments, unless that is only a title, as in regimeChapterStemPrefixes().
 */
function regimeSpanPrefixes(string $first, string $last): array
{
    $a = preg_split('/([.\-])/', $first, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
    $b = preg_split('/([.\-])/', $last, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
    if (count($a) < 3 || count($b) < 3) return [];

    $common = '';
    $i = 0;
    while ($i + 1 < count($a) - 1 && $i + 1 < count($b) - 1 && $a[$i] === $b[$i] && $a[$i + 1] === $b[$i + 1]) {
        $common .= $a[$i] . $a[$i + 1];
        $i += 2;
    }

    // The differing segment, enumerated, when it is a short run of numbers followed by a delimiter.
    if (
        $i + 1 < count($a) - 1 && $i + 1 < count($b) - 1 && $a[$i + 1] === $b[$i + 1]
        && ctype_digit($a[$i]) && ctype_digit($b[$i]) && strlen($a[$i]) === strlen($b[$i])
        && (int)$b[$i] > (int)$a[$i] && (int)$b[$i] - (int)$a[$i] <= 20
    ) {
        $out = [];
        for ($n = (int)$a[$i]; $n <= (int)$b[$i]; $n++) $out[] = $common . str_pad((string)$n, strlen($a[$i]), '0', STR_PAD_LEFT) . $a[$i + 1];
        return $out;
    }

    if ($common === '' || ($i === 2 && $a[1] === '-' && count($a) === 3)) return [];
    return [$common];
}

/**
 * The match rule an act's own recorded span implies, or [] when none can be derived safely.
 * Built from both ends of the span: a rule taken from the first section alone matched only the
 * first article of West Virginia's, Rhode Island's, Missouri's and Maine's acts (2026-10-01).
 */
/**
 * A pattern for citations whose section numbers carry their title and a colon ("12:226", "15A:6-8"). The section token
 * drops the title, so "226" and "6-8" alone cannot tell this act's sections from another title's.
 */
function regimeTitledPrefixPattern(string $prefix): string
{
    return '(?<![0-9A-Za-z.])' . preg_quote(rtrim($prefix), '/') . '\s*\d';
}

/** "12:201 to 12:269" as a pattern naming each whole section number in the span, or '' when it is not such a span. */
function regimeTitledSpanPattern(string $citationRange): string
{
    if (!preg_match('/\b(\d+[A-Za-z]?):\s*(\d+)\s*(?:to|through|thru|[\x{2013}\x{2014}-])\s*(?:§+\s*)?\1:\s*(\d+)(?![\dA-Za-z-])/iu', $citationRange, $m)) return '';
    $lo = (int)$m[2];
    $hi = (int)$m[3];
    if ($lo > $hi || $hi - $lo > 400) return '';
    return '(?<![0-9A-Za-z.])' . preg_quote($m[1], '/') . ':\s*(?:' . implode('|', range($lo, $hi)) . ')(?!\d)';
}

function regimeRuleFromSpan(string $citationPrefix): array
{
    $titled = regimeTitledSpanPattern($citationPrefix);
    if ($titled !== '') return ['citation_patterns' => [$titled]];
    $range = regimeParseCitationRange($citationPrefix);
    if ($range) return ['section_ranges' => [$range]];
    $ends = regimeSpanEnds($citationPrefix);
    $prefixes = $ends ? regimeSpanPrefixes($ends[0], $ends[1]) : [];
    if (!$prefixes) $prefixes = regimeChapterStemPrefixes($citationPrefix);
    return $prefixes ? ['section_prefixes' => $prefixes] : [];
}

/**
 * Citations an act must match: both ends of its recorded span, and for an act (not an overlay,
 * whose evidence may be the importing section in the association act, as ORS 94.640 is) its
 * evidence. Shared with audit_act_matching.php.
 *
 * @return array<int,array{0:string,1:string}> [kind, citation]
 */
function regimeOwnCitations(array $act, bool $isOverlay): array
{
    $out = [];
    if (!$isOverlay) {
        foreach ((array)($act['evidence'] ?? []) as $evidence) {
            $citation = trim((string)($evidence['authority'] ?? ''));
            if ($citation !== '') $out[] = ['evidence', $citation];
        }
    }
    $ends = regimeSpanEnds((string)($act['citation_prefix'] ?? ''));
    if ($ends) {
        $out[] = ['span start', '§ ' . $ends[0]];
        $out[] = ['span end', '§ ' . $ends[1]];
    }
    return $out;
}

/**
 * Corrects an entry's act-matching rules where it can prove the correction, and reports the rest.
 *
 *  - The same act recorded twice: two acts with identical rules can never be told apart (Vermont's
 *    27A was a condominium act and a planned-community act, both '1'), so they become one act.
 *  - A rule that misses its own span or evidence is replaced by the rule the span implies, but
 *    only if the new rule matches everything the old one missed and takes no stored citation
 *    away from another act. The old rule is kept on the act as match_replaced.
 *
 * Pure: $stored is every citation on file for the state. Returns the entry and what changed.
 *
 * @return array{entry:array,changes:string[],unresolved:string[]}
 */
function regimeRepairEntry(array $entry, array $stored): array
{
    $changes = [];
    $unresolved = [];
    $now = date('c');

    $regimes = array_values(is_array($entry['regimes'] ?? null) ? $entry['regimes'] : []);
    $byRule = [];
    foreach ($regimes as $i => $regime) {
        $rule = array_filter((array)($regime['match'] ?? []));
        if (!$rule) continue;
        ksort($rule);
        $byRule[json_encode($rule)][] = $i;
    }
    foreach ($byRule as $indexes) {
        if (count($indexes) < 2) continue;
        $keep = $indexes[0];
        foreach ($indexes as $i) {
            if ((string)($regimes[$i]['bootstrap_status'] ?? '') === 'verified') {
                $keep = $i;
                break;
            }
        }
        $merged = $regimes[$keep];
        $types = [];
        $evidence = [];
        $names = [];
        foreach ($indexes as $i) {
            $types = array_merge($types, (array)($regimes[$i]['covers_association_types'] ?? [$regimes[$i]['key'] ?? '']));
            foreach ((array)($regimes[$i]['evidence'] ?? []) as $e) $evidence[(string)($e['authority'] ?? '') . '|' . (string)($e['url'] ?? '')] = $e;
            $names[] = (string)($regimes[$i]['key'] ?? '?');
        }
        $merged['covers_association_types'] = array_values(array_unique(array_filter(array_map('strval', $types))));
        $merged['evidence'] = array_values($evidence);
        $existingKeys = array_map(static fn(array $r): string => (string)($r['key'] ?? ''), $regimes);
        if (count($merged['covers_association_types']) > 1 && !in_array('common_interest', $existingKeys, true)) $merged['key'] = 'common_interest';
        $merged['note'] = trim((string)($merged['note'] ?? '') . ' Recorded twice with the same rule (' . implode(', ', $names) . '); merged into one act on ' . substr($now, 0, 10) . '.');
        $regimes[$keep] = $merged;
        foreach ($indexes as $i) if ($i !== $keep) unset($regimes[$i]);
        $changes[] = 'The same act was recorded twice (' . implode(' and ', $names) . ', identical rules), so they were merged into one: ' . (string)($merged['label'] ?? $merged['key']) . '.';
    }
    $entry['regimes'] = array_values($regimes);

    foreach (['regimes' => false, 'overlays' => true] as $bucket => $isOverlay) {
        foreach ((array)($entry[$bucket] ?? []) as $i => $act) {
            if (!is_array($act)) continue;
            $key = (string)($act['key'] ?? '');
            // Evidence that names no section (us/ma "Section 2: Application of chapter") cannot be matched by any rule.
            $own = array_values(array_filter(regimeOwnCitations($act, $isOverlay), static fn(array $c): bool => citationSectionSignature($c[1]) !== []));
            $missed = array_values(array_filter($own, static fn(array $c): bool => !in_array($key, matchRegimesInEntry($entry, $c[1]), true)));
            if (!$missed) continue;

            $label = (string)($act['label'] ?? $key);
            $candidate = regimeRuleFromSpan((string)($act['citation_prefix'] ?? ''));
            if ($candidate && trim((string)($act['match']['code'] ?? '')) !== '') $candidate = ['code' => (string)$act['match']['code']] + $candidate;
            if (!$candidate || $candidate == array_filter((array)($act['match'] ?? []))) {
                $unresolved[] = $label . ': its rule does not match its own ' . $missed[0][0] . ' (' . $missed[0][1] . '), and no better rule can be derived from its recorded span.';
                continue;
            }
            $trial = $entry;
            $trial[$bucket][$i]['match'] = $candidate;
            $stillMissed = array_filter($own, static fn(array $c): bool => !in_array($key, matchRegimesInEntry($trial, $c[1]), true));
            $taken = [];
            foreach ($stored as $citation) {
                $before = matchRegimesInEntry($entry, (string)$citation);
                if (!$before || in_array($key, $before, true)) continue;
                if (in_array($key, matchRegimesInEntry($trial, (string)$citation), true)) $taken[] = (string)$citation;
            }
            if ($stillMissed || $taken) {
                $unresolved[] = $label . ': its rule misses its own ' . $missed[0][0] . ' (' . $missed[0][1] . '); the rule its span implies '
                    . ($taken ? 'would also claim citations of another act (' . mb_substr($taken[0], 0, 60) . ')' : 'still misses it') . ', so it was left for review.';
                continue;
            }
            $trial[$bucket][$i]['match_replaced'] = ['previous' => $act['match'] ?? [], 'at' => $now, 'reason' => 'Did not match its own ' . $missed[0][0] . ' (' . $missed[0][1] . ').'];
            $entry = $trial;
            $changes[] = $label . ': its rule missed its own ' . $missed[0][0] . ' (' . $missed[0][1] . '), so it was replaced by the rule its recorded span implies.';
        }
    }

    return ['entry' => $entry, 'changes' => $changes, 'unresolved' => $unresolved];
}

/**
 * Runs regimeRepairEntry() on one state and saves the result. Free: no AI and no network. The
 * registry is one file for every state, so the write holds a lock against parallel runs.
 *
 * @return array{changes:string[],unresolved:string[]}
 */
function regimeRepairMatchRules(string $jKey, string $layer, bool $apply): array
{
    $stored = [];
    foreach ((array)(loadRulesJson($jKey, $layer)['sources'] ?? []) as $source) {
        if (is_array($source) && trim((string)($source['citation'] ?? '')) !== '') $stored[] = (string)$source['citation'];
    }

    $path = regimeRegistryPath();
    $lock = @fopen(legalDataLockPath($path), 'c');
    if ($lock) flock($lock, LOCK_EX);
    try {
        $document = json_decode((string)@file_get_contents($path), true);
        if (!is_array($document['jurisdictions'][$jKey] ?? null)) return ['changes' => [], 'unresolved' => []];
        $result = regimeRepairEntry($document['jurisdictions'][$jKey], $stored);
        if ($apply && $result['changes']) {
            $document['jurisdictions'][$jKey] = $result['entry'];
            file_put_contents($path, json_encode($document, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        }
        return ['changes' => $result['changes'], 'unresolved' => $result['unresolved']];
    } finally {
        if ($lock) {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}

/**
 * Records, or withdraws, a person's confirmation of acts in one state's entry. Pure.
 *
 * A confirmed act needs no proof and cannot hold its state back. Withdrawing one leaves the state
 * unconfirmed until the checks say otherwise, and keeps the withdrawn confirmation on the act.
 *
 * @param string[] $actKeys
 * @return array{entry:array,changed:int}
 */
function regimeApplyActConfirmation(array $entry, array $actKeys, string $by, bool $withdraw, string $now): array
{
    $changed = 0;
    foreach (['regimes', 'overlays'] as $bucket) {
        foreach ((array)($entry[$bucket] ?? []) as $i => $node) {
            if (!is_array($node) || !in_array((string)($node['key'] ?? ''), $actKeys, true)) continue;
            if ($withdraw) {
                if (empty($node['person_confirmed'])) continue;
                $entry[$bucket][$i]['confirmation_withdrawn'][] = (array)$node['person_confirmed'] + ['withdrawn_by' => $by, 'withdrawn_on' => $now];
                unset($entry[$bucket][$i]['person_confirmed']);
            } else {
                if (!empty($node['person_confirmed'])) continue;
                $entry[$bucket][$i]['person_confirmed'] = ['by' => $by, 'on' => $now];
            }
            $changed++;
        }
    }
    if ($changed && $withdraw) {
        $entry['verified'] = false;
        unset($entry['verified_by'], $entry['verified_on']);
    }
    return ['entry' => $entry, 'changed' => $changed];
}

/** regimeApplyActConfirmation() on the saved registry, under its lock. @return array{ok:bool,message:string,changed:int} */
function regimeSaveActConfirmation(string $jKey, array $actKeys, string $by, bool $withdraw): array
{
    $path = regimeRegistryPath();
    $lock = @fopen(legalDataLockPath($path), 'c');
    if ($lock) flock($lock, LOCK_EX);
    try {
        $document = json_decode((string)@file_get_contents($path), true);
        if (!is_array($document['jurisdictions'][$jKey] ?? null)) return ['ok' => false, 'message' => 'No governing acts are recorded for this state.', 'changed' => 0];
        $result = regimeApplyActConfirmation($document['jurisdictions'][$jKey], $actKeys, $by, $withdraw, date('c'));
        if (!$result['changed']) {
            return ['ok' => false, 'message' => $withdraw ? 'You have not confirmed that act, so there is nothing to withdraw.' : 'That act is already confirmed, or is no longer recorded for this state.', 'changed' => 0];
        }
        $document['jurisdictions'][$jKey] = $result['entry'];
        if (@file_put_contents($path, json_encode($document, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) === false) {
            return ['ok' => false, 'message' => 'The change could not be saved.', 'changed' => 0];
        }
        return ['ok' => true, 'message' => '', 'changed' => $result['changed']];
    } finally {
        if ($lock) {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}

/**
 * The node a person's new act becomes, or the reason it cannot. Pure.
 *
 * Its match rule comes from the span it governs ("46:8B-1 to 46:8B-38"), or from the section prefixes the person gives
 * when the span cannot be worked out (a code whose sections carry a title and a colon, as New Jersey's do). Nothing is
 * guessed: no rule means no act, because a missing rule is reported and a wrong one silently admits or rejects sources.
 *
 * @param array{label?:string,citation?:string,applies_when?:string,overlay?:bool,prefixes?:string} $input
 * @return array{ok:bool,message?:string,bucket?:string,node?:array}
 */
function regimeBuildActNode(array $input, array $entry, string $who, string $now): array
{
    $clean = static fn($v): string => trim((string)preg_replace('/\s+/', ' ', (string)$v));
    $label = $clean($input['label'] ?? '');
    $citation = $clean($input['citation'] ?? '');
    if (mb_strlen($label) < 3 || mb_strlen($label) > 120) return ['ok' => false, 'message' => 'Give the act\'s name (3 to 120 characters).'];
    if ($citation === '' || mb_strlen($citation) > 200) return ['ok' => false, 'message' => 'Give the act\'s citation range, for example "N.J.S.A. 46:8B-1 to 46:8B-38".'];

    $prefixes = [];
    $titledPatterns = [];
    foreach (preg_split('/\s*,\s*/', trim((string)($input['prefixes'] ?? ''))) ?: [] as $prefix) {
        if ($prefix === '') continue;
        if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9.\-:]{0,19}$/', $prefix)) return ['ok' => false, 'message' => '"' . $prefix . '" cannot be used as the start of a section number. Use letters, digits, dots and dashes, such as "8B-".'];
        // A prefix ending in a colon is a title ("15A:"), which section tokens do not carry.
        if (str_ends_with($prefix, ':')) $titledPatterns[regimeTitledPrefixPattern($prefix)] = true;
        else $prefixes[$prefix] = true;
    }
    if ($prefixes || $titledPatterns) {
        $match = [];
        if ($prefixes) $match['section_prefixes'] = array_map('strval', array_keys($prefixes));
        if ($titledPatterns) $match['citation_patterns'] = array_map('strval', array_keys($titledPatterns));
    } else {
        $match = regimeRuleFromSpan($citation);
    }
    if (!$match) {
        return ['ok' => false, 'message' => 'The section numbers could not be worked out from that range. Fill in "Section numbers start with", for example "8B-", so this act\'s citations can be recognised.'];
    }

    $existing = array_merge(is_array($entry['regimes'] ?? null) ? $entry['regimes'] : [], is_array($entry['overlays'] ?? null) ? $entry['overlays'] : []);
    // A start that is the beginning of another act's own start would file that act's sections here too ("1" for
    // Massachusetts's chapter 157B also matches 183A, 180 and every other chapter beginning with 1).
    foreach ((array)($match['section_prefixes'] ?? []) as $mine) {
        foreach ($existing as $node) {
            foreach ((array)($node['match']['section_prefixes'] ?? []) as $theirs) {
                if ((string)$theirs !== (string)$mine && str_starts_with((string)$theirs, (string)$mine)) {
                    return ['ok' => false, 'message' => 'The start "' . $mine . '" would also match sections of the ' . (string)($node['label'] ?? $node['key'] ?? 'act') . ', whose sections start "' . $theirs . '". Use a longer start that only this act\'s sections begin with.'];
                }
            }
        }
    }
    $normalized = static function (array $m): string {
        foreach ($m as &$list) if (is_array($list) && array_is_list($list) && !is_array($list[0] ?? null)) sort($list);
        unset($list);
        ksort($m);
        return (string)json_encode($m);
    };
    $taken = [];
    foreach ($existing as $node) {
        if (!is_array($node)) continue;
        $taken[(string)($node['key'] ?? '')] = true;
        if (mb_strtolower($clean($node['label'] ?? '')) === mb_strtolower($label)) return ['ok' => false, 'message' => 'An act named "' . $label . '" is already recorded for this state.'];
        if ($normalized((array)($node['match'] ?? [])) === $normalized($match)) return ['ok' => false, 'message' => 'That range is already recorded as "' . (string)($node['label'] ?? $node['key'] ?? '') . '", so a second act would match the same citations.'];
    }

    $base = trim((string)preg_replace('/[^a-z0-9]+/', '_', strtolower($label)), '_');
    $base = substr($base !== '' ? $base : 'act', 0, 40);
    $key = $base;
    for ($n = 2; isset($taken[$key]); $n++) $key = $base . '_' . $n;

    return [
        'ok' => true,
        'bucket' => !empty($input['overlay']) ? 'overlays' : 'regimes',
        'node' => [
            'key' => $key,
            'label' => $label,
            'citation_prefix' => $citation,
            'match' => $match,
            'applies_when' => $clean($input['applies_when'] ?? ''),
            'qualifier' => '',
            'bootstrap_status' => 'person_added',
            'evidence' => [],
            'added_by' => $who,
            'added_on' => $now,
        ],
    ];
}

/** Adds an act a person entered to a state's registry entry, under the registry's lock. @return array{ok:bool,message:string} */
function regimeAddAct(string $jKey, array $input, string $who): array
{
    $path = regimeRegistryPath();
    $lock = @fopen(legalDataLockPath($path), 'c');
    if ($lock) flock($lock, LOCK_EX);
    try {
        $document = json_decode((string)@file_get_contents($path), true);
        $entry = $document['jurisdictions'][$jKey] ?? null;
        if (!is_array($entry)) return ['ok' => false, 'message' => 'No governing acts are recorded for this state yet.'];
        $built = regimeBuildActNode($input, $entry, $who, date('c'));
        if (empty($built['ok'])) return ['ok' => false, 'message' => (string)$built['message']];
        $entry[$built['bucket']][] = $built['node'];
        // The state is confirmed only while every act is, and this one is not yet.
        $entry['verified'] = false;
        unset($entry['verified_by'], $entry['verified_on']);
        $document['jurisdictions'][$jKey] = $entry;
        if (@file_put_contents($path, json_encode($document, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) === false) {
            return ['ok' => false, 'message' => 'The act could not be saved.'];
        }
        return ['ok' => true, 'message' => 'Added "' . $built['node']['label'] . '". It has no passage on file yet showing which associations it governs; citations to it are now recognised. It is unconfirmed until you confirm it or a passage is found.'];
    } finally {
        if ($lock) {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}

/**
 * Web addresses typed or pasted for an act's text pages: one per line, comma or space. Pure.
 *
 * @return array{ok:bool,urls:string[],message:string}
 */
function regimeParseTextPages(string $input): array
{
    $urls = [];
    foreach (preg_split('/[\s,]+/', trim($input)) ?: [] as $url) {
        if ($url === '') continue;
        $url = (string)preg_replace('/#.*$/', '', $url);
        if (!preg_match('~^https://[^/\s]+\.[^/\s]+(?:/\S*)?$~i', $url) || strlen($url) > 500) {
            return ['ok' => false, 'urls' => [], 'message' => '"' . mb_substr($url, 0, 80) . '" is not a secure web address. Addresses must start with https://.'];
        }
        $urls[$url] = true;
    }
    if (count($urls) > 5) return ['ok' => false, 'urls' => [], 'message' => 'Give at most five pages for one act.'];
    return ['ok' => true, 'urls' => array_keys($urls), 'message' => ''];
}

/** Pages recorded as carrying each act's sections. @return array<string,string[]> act key => addresses */
function regimeTextPages(string $jKey): array
{
    $entry = loadRegimeRegistry()[$jKey] ?? [];
    $out = [];
    foreach (['regimes', 'overlays'] as $bucket) {
        foreach ((array)($entry[$bucket] ?? []) as $node) {
            if (!is_array($node) || trim((string)($node['key'] ?? '')) === '') continue;
            $pages = array_values(array_filter((array)($node['text_pages'] ?? []), 'is_string'));
            if ($pages) $out[(string)$node['key']] = $pages;
        }
    }
    return $out;
}

/**
 * Records the pages that carry an act's sections (a chapter's contents list, or the whole act on one page), or that a
 * search for them was made and found none ($urls empty), so the same search is not repeated for a while. $by is
 * 'person:<id>' or 'auto'; an automatic result never replaces a person's. $probed marks that a paid search was made.
 *
 * @param string[] $urls
 * @return array{ok:bool,message:string}
 */
function regimeSetTextPages(string $jKey, string $actKey, array $urls, string $by, bool $probed = false, int $finder = 0): array
{
    $path = regimeRegistryPath();
    $lock = @fopen(legalDataLockPath($path), 'c');
    if ($lock) flock($lock, LOCK_EX);
    try {
        $document = json_decode((string)@file_get_contents($path), true);
        if (!is_array($document['jurisdictions'][$jKey] ?? null)) return ['ok' => false, 'message' => 'No governing acts are recorded for this state yet.'];
        foreach (['regimes', 'overlays'] as $bucket) {
            foreach ((array)($document['jurisdictions'][$jKey][$bucket] ?? []) as $i => $node) {
                if (!is_array($node) || (string)($node['key'] ?? '') !== $actKey) continue;
                $ref = &$document['jurisdictions'][$jKey][$bucket][$i];
                if ($by === 'auto' && str_starts_with((string)($ref['text_pages_by'] ?? ''), 'person:')) return ['ok' => true, 'message' => 'A person\'s pages are kept.'];
                if ($urls) {
                    $ref['text_pages'] = array_values($urls);
                    $ref['text_pages_by'] = $by;
                    $ref['text_pages_on'] = date('c');
                } elseif ($by !== 'auto') {
                    unset($ref['text_pages'], $ref['text_pages_by'], $ref['text_pages_on']);
                }
                if ($by === 'auto') $ref['text_pages_searched_on'] = date('c');
                if ($by === 'auto' && $finder > 0) $ref['text_pages_finder'] = $finder;
                if ($by === 'auto' && $probed) $ref['text_pages_probed_on'] = date('c');
                unset($ref);
                if (@file_put_contents($path, json_encode($document, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) === false) return ['ok' => false, 'message' => 'The pages could not be saved.'];
                return ['ok' => true, 'message' => $urls ? 'Saved. Searches will read ' . (count($urls) === 1 ? 'this page' : 'these pages') . ' to find sources for many subjects at once.' : 'Cleared.'];
            }
        }
        return ['ok' => false, 'message' => 'That act is no longer recorded for this state.'];
    } finally {
        if ($lock) {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}

/** Single regime for a citation, or '' when it matches none or several. */
function matchDeclaredRegime(string $jKey, string $citation): string
{
    $hits = matchDeclaredRegimes($jKey, $citation);
    return count($hits) === 1 ? $hits[0] : '';
}

/**
 * Every evidence record declared for a jurisdiction, from the jurisdiction itself and from
 * each regime and overlay, tagged with where it came from.
 */
function regimeEvidenceRecords(string $jKey): array
{
    $entry = loadRegimeRegistry()[$jKey] ?? [];
    if (!$entry) return [];

    // Adopted in memory so this read-only check sees the same evidence the admin screen does.
    // Without it the CLI reports a located act as unevidenced purely because nobody has
    // pressed the button that persists the adoption yet.
    $entry = regimeAdoptRecordedFindings($entry)['entry'];

    $out = [];
    foreach ((array)($entry['evidence'] ?? []) as $e) {
        $out[] = ['owner' => 'jurisdiction', 'evidence' => $e];
    }
    foreach (['regimes', 'overlays'] as $bucket) {
        foreach ((array)($entry[$bucket] ?? []) as $item) {
            foreach ((array)($item['evidence'] ?? []) as $e) {
                $out[] = ['owner' => rtrim($bucket, 's') . ':' . (string)($item['key'] ?? '?'), 'evidence' => $e];
            }
        }
    }

    return $out;
}

/** Claims that carry no evidence and therefore cannot be health-checked. */
function regimeUnevidencedClaims(string $jKey): array
{
    $entry = loadRegimeRegistry()[$jKey] ?? [];
    if ($entry) $entry = regimeAdoptRecordedFindings($entry)['entry'];
    $out = [];
    foreach (['regimes', 'overlays'] as $bucket) {
        foreach ((array)($entry[$bucket] ?? []) as $item) {
            if (empty($item['evidence'])) $out[] = rtrim($bucket, 's') . ':' . (string)($item['key'] ?? '?');
        }
    }
    return $out;
}

/** Quotes are compared after normalisation because statute sites vary in quoting and spacing. */
function regimeNormalizeForQuote(string $text): string
{
    $text = str_replace(["\u{2018}", "\u{2019}", "\u{201C}", "\u{201D}", "\u{2013}", "\u{2014}", "\u{00A0}"], ["'", "'", '"', '"', '-', '-', ' '], $text);
    return strtolower(trim((string)preg_replace('/\s+/', ' ', $text)));
}

/**
 * An act's name reduced to what identifies it. Probes decorate the same act differently -
 * "Common Interest Ownership Act" and "Common Interest Ownership Act (Connecticut General
 * Statutes Chapter 828)" - and comparing them verbatim wrote one act as two regimes.
 */
function regimeActNameKey(string $name, string $place = ''): string
{
    $key = regimeNormalizeForQuote((string)preg_replace('/\([^)]*\)/', ' ', $name));
    $place = regimeNormalizeForQuote($place);
    if ($place !== '') $key = (string)preg_replace('/^' . preg_quote($place, '/') . "(?:'s)?\s+/", '', $key);
    $key = (string)preg_replace('/^the\s+/', '', $key);
    return trim((string)preg_replace('/[\s,.;:]+/', ' ', $key));
}

/**
 * Section-symbol tolerance for hand-written evidence records.
 *
 * `verifyCandidateContainsSection()` returns nothing for "Ala. Code 35-20-1" but works for
 * "Ala. Code § 35-20-1". Evidence records are written by hand, the requirement is invisible,
 * and the failure presents as "the law has changed" rather than as a malformed citation.
 */
function regimeAuthorityVariants(string $authority): array
{
    $authority = trim($authority);
    if ($authority === '') return [];

    $variants = [$authority];
    if (!str_contains($authority, '§') && preg_match('/^(\D*?)(\d.*)$/u', $authority, $m)) {
        $variants[] = rtrim($m[1]) . ' § ' . $m[2];
    }

    return $variants;
}

/**
 * Drops empty query parameters from a URL.
 *
 * Models emit URLs like `...?lawCode=CIV&=&sectionNum=4200`; the stray `&=&` makes the page
 * unreadable, and the failure then presents as "the law may have changed" rather than as a
 * malformed link. Same tolerance rationale as the section symbol.
 */
function regimeNormalizeUrl(string $url): string
{
    $parts = parse_url($url);
    if (!$parts || empty($parts['query'])) return $url;

    // Operate on the raw query string: parse_str() silently discards an empty parameter, so
    // comparing parsed counts would report no change and hand back the broken URL.
    $segments = array_filter(explode('&', (string)$parts['query']), static fn($s) => $s !== '' && !str_starts_with($s, '='));
    $query = implode('&', $segments);
    if ($query === (string)$parts['query']) return $url;

    $rebuilt = (string)($parts['scheme'] ?? 'https') . '://' . (string)($parts['host'] ?? '') . (string)($parts['path'] ?? '');
    return $query === '' ? $rebuilt : $rebuilt . '?' . $query;
}

/** Shared fetch settings for every page this file reads. */
function regimeFetchContext()
{
    return stream_context_create([
        'http' => ['header' => "User-Agent: Mozilla/5.0\r\n", 'timeout' => 40],
        'ssl' => ['verify_peer' => false, 'verify_peer_name' => false],
    ]);
}

/**
 * Containment test tolerant of the spacing statute publishers actually use.
 *
 * Collapsing runs of whitespace is not enough, because the difference is a space that is
 * MISSING rather than doubled: le.utah.gov renders "(2)This chapter applies" while the
 * recorded quote reads "(2) This chapter applies". That one character was enough to report a
 * correctly-recorded Utah provision as unverifiable.
 */
function regimeQuoteAppearsIn(string $haystack, string $quote): bool
{
    $needle = regimeNormalizeForQuote($quote);
    if ($needle === '') return false;

    $hay = regimeNormalizeForQuote($haystack);
    if (str_contains($hay, $needle)) return true;

    $squash = static fn(string $s): string => (string)preg_replace('/\s+/', '', $s);
    return str_contains($squash($hay), $squash($needle));
}

/** Reads a PDF into text using the Ghostscript extractor the extraction pipeline already uses. */
function regimeFetchPdfText(string $url): string
{
    if (!function_exists('extractPdfTextFromBytes')) return '';
    $bytes = @file_get_contents($url, false, regimeFetchContext());
    if ($bytes === false || $bytes === '') return '';

    return (string)extractPdfTextFromBytes((string)$bytes);
}

/**
 * Finds the pages that may actually carry the statute when the cited URL is only a shell.
 *
 * Measured on le.utah.gov: `57-8a-S103.html` is a 3KB navigation shell holding no statute text,
 * while `C57-8a-S103_2026050620260506.html` beside it carries the section and verifies. Rather
 * than encode that publisher's naming, this follows same-directory pages whose filename repeats
 * the cited section's numbers in order. Several are returned because the first match is often a
 * related page rather than the text (Utah lists a `..._bills.html` first); a wrong guess costs
 * one fetch and is discarded, since the caller must still find the section in what comes back.
 *
 * @return string[]
 */
function regimeRecoverSectionPageUrls(string $url, string $rawHtml, string $authority): array
{
    if ($rawHtml === '' || !preg_match('/(\d[\w.\-]*\d)/', $authority, $m)) return [];

    preg_match_all('/\d+/', $m[1], $runs);
    $runs = $runs[0] ?? [];
    if (!$runs) return [];

    if (!preg_match_all('/["\']([A-Za-z0-9._\-]+\.html?)["\']/', $rawHtml, $hits)) return [];

    $base = (string)preg_replace('#[^/]*$#', '', $url);
    $current = basename((string)(parse_url($url, PHP_URL_PATH) ?: ''));
    $found = [];

    foreach (array_unique($hits[1]) as $candidate) {
        if ($candidate === $current) continue;
        $offset = 0;
        $ordered = true;
        foreach ($runs as $run) {
            $at = strpos($candidate, (string)$run, $offset);
            if ($at === false) {
                $ordered = false;
                break;
            }
            $offset = $at + strlen((string)$run);
        }
        if ($ordered) $found[] = $base . $candidate;
        if (count($found) >= 3) break;
    }

    return $found;
}

/**
 * Builds the address of a sibling chapter by reshaping one this jurisdiction already proves.
 *
 * Publishers whose section pages carry no text still publish readable chapter documents, but
 * their addresses embed a version token no one can guess — Utah's is `_1800010118000101`.
 * Rather than encode any publisher's scheme, this substitutes the title and chapter numbers
 * into a URL that has already been read successfully for the same jurisdiction, which is how
 * the Utah Revised Nonprofit Corporation Act was reached from a Title 57 chapter address.
 *
 * Guessing is safe here only because the caller must still find the cited section in whatever
 * comes back; a wrong address simply yields nothing.
 */
function regimeDeriveSiblingUrl(string $knownUrl, string $knownAuthority, string $wantedAuthority): string
{
    $parts = static function (string $authority): array {
        if (!preg_match('/(\d[\w.\-]*\d)/', $authority, $m)) return [];
        $bits = preg_split('/-/', $m[1]) ?: [];
        return array_slice(array_values(array_filter($bits, static fn($b) => $b !== '')), 0, 2);
    };

    $from = $parts($knownAuthority);
    $to = $parts($wantedAuthority);
    if (count($from) < 2 || count($to) < 2 || $from === $to) return '';

    $url = $knownUrl;
    foreach ([0, 1] as $i) {
        // Digits, not letters, are what must not be split: the number is normally glued to a
        // word ("Title57", "C57-8a"), so a letter boundary would refuse every real case, while
        // a digit boundary still protects the version token from being rewritten.
        $url = (string)preg_replace_callback(
            '/(?<!\d)' . preg_quote($from[$i], '/') . '(?!\d)/i',
            static fn(array $hit): string => ctype_upper(preg_replace('/[^A-Za-z]/', '', $hit[0]) ?: 'a')
                ? strtoupper($to[$i])
                : $to[$i],
            $url
        );
    }

    return $url === $knownUrl ? '' : $url;
}

/**
 * Finds the provision stating which bodies an act governs, by its operative language rather
 * than its heading.
 *
 * Heading keywords find the wrong section or none. Utah's is titled "Application to EXISTING
 * domestic nonprofit corporations -- Reports of domestic and foreign nonprofit corporation",
 * which reads as a transitional provision, yet it is the only place in all 402,000 characters
 * of that chapter that says "this chapter applies to". Scope is stated in the text, so the
 * text is what is searched.
 *
 * A carve-out is skipped: "this chapter does not apply to" states what an act does NOT reach
 * and would evidence the opposite of the claim.
 *
 * @return array{authority: string, quote: string}|array{}
 */
function regimeFindApplicabilitySection(string $chapterText, string $sectionStem): array
{
    $stem = trim($sectionStem, " \t-.");
    if ($stem === '') return [];

    $flat = (string)preg_replace('/\bPage \d+\s+[A-Z][A-Za-z ]{0,24}?Code\b/', ' ', $chapterText);
    $flat = (string)preg_replace('/\s+/', ' ', $flat);
    $quotedStem = preg_quote($stem, '/');

    foreach (['this chapter applies to', 'this act applies to', 'this chapter shall apply to', 'this article applies to', 'this part applies to'] as $phrase) {
        $from = 0;
        while (($at = stripos($flat, $phrase, $from)) !== false) {
            $from = $at + 1;

            $before = substr($flat, 0, $at);
            if (!preg_match_all('/(' . $quotedStem . '[\d.\-]*\d)/i', $before, $hits, PREG_OFFSET_CAPTURE)) continue;

            // Walk back to the nearest section HEADING. The nearest number is usually a
            // cross-reference instead - Utah's rule opens "Except as otherwise provided in
            // Section 16-6a-1704, this chapter applies to...", so taking the closest token
            // files the rule under the very section it is carving itself out of.
            $last = null;
            foreach (array_reverse($hits[1]) as $hit) {
                $lead = substr($before, max(0, (int)$hit[1] - 14), min(14, (int)$hit[1]));
                if (preg_match('/\b(?:sub)?sections?\s+$/i', $lead)) continue;
                $last = $hit;
                break;
            }
            if ($last === null) continue;

            $window = substr($flat, (int)$last[1], $at - (int)$last[1]);
            if (stripos($window, 'does not apply') !== false) continue;

            // Quoted from the start of its sentence so a qualifier such as "Except as
            // otherwise provided in Section 16-6a-1704" travels with the rule it limits.
            $sentenceStart = $at;
            if (preg_match_all('/\.\s+/', $window, $stops, PREG_OFFSET_CAPTURE)) {
                $lastStop = end($stops[0]);
                $sentenceStart = (int)$last[1] + (int)$lastStop[1] + strlen((string)$lastStop[0]);
            }

            $tail = substr($flat, $sentenceStart, 400);
            $cut = strcspn($tail, ':.');
            $quote = $cut > 0 && $cut < 400 ? substr($tail, 0, $cut) : rtrim(substr($tail, 0, 240));
            if (mb_strlen($quote) > 300) $quote = rtrim(mb_substr($quote, 0, mb_strrpos(mb_substr($quote, 0, 300), ' ') ?: 300));
            $quote = trim($quote);
            $authority = rtrim((string)$last[0], '.-');

            // Confirm the passage sits inside the section it will be filed under. Verification
            // alone cannot do this: against a whole-chapter document it only proves the words
            // appear SOMEWHERE in the chapter, which is how the cross-reference above passed.
            if (!regimeQuoteAppearsIn(regimeSliceSectionFromText($flat, $authority), $quote)) continue;

            return ['authority' => $authority, 'quote' => $quote];
        }
    }

    return [];
}

/** The citation stem an overlay's declared match rule points at, for example "16-6a". */
function regimeOverlaySectionStem(array $overlay): string
{
    foreach ([(array)($overlay['match']['section_prefixes'] ?? []), (array)($overlay['match']['chapters'] ?? [])] as $candidates) {
        foreach ($candidates as $candidate) {
            $candidate = trim((string)$candidate);
            // Texas records "BusOrgs|22"; the half before the bar names a code, not a section.
            if (str_contains($candidate, '|')) $candidate = trim(explode('|', $candidate)[1] ?? '');
            if ($candidate !== '' && preg_match('/\d/', $candidate)) return trim($candidate, " \t-.");
        }
    }

    return '';
}

/**
 * Proposes evidence for overlays that carry none, from the act's own applicability provision.
 *
 * Reaching the act is the hard part: an overlay names a chapter nobody has ever fetched, and
 * on publishers whose section pages are script shells its address cannot be constructed. So
 * the chapter is reached by reshaping an address this jurisdiction has already read.
 *
 * Nothing is proposed that does not verify through checkRegimeEvidence(), and the applicability
 * provision is preferred over any duty section on purpose: a duty presupposes that the act
 * applies, so it cannot evidence that it does, and it would go on verifying unchanged after a
 * legislature narrowed the act's reach. The scope provision is the one that fails loudly.
 *
 * @return list<array{overlay: string, authority: string, url: string, quote: string}>
 */
function regimeProposeOverlayEvidence(string $jKey, array $entry): array
{
    $readable = [];
    foreach (['regimes', 'overlays'] as $bucket) {
        foreach ((array)($entry[$bucket] ?? []) as $node) {
            foreach ((array)($node['evidence'] ?? []) as $record) {
                $url = trim((string)($record['url'] ?? ''));
                $authority = trim((string)($record['authority'] ?? ''));
                if ($url !== '' && $authority !== '') $readable[] = ['url' => $url, 'authority' => $authority];
            }
        }
    }
    if (!$readable) return [];

    $proposals = [];
    foreach ((array)($entry['overlays'] ?? []) as $overlay) {
        if (!empty($overlay['evidence'])) continue;

        $stem = regimeOverlaySectionStem((array)$overlay);
        if ($stem === '') continue;

        foreach ($readable as $known) {
            $url = regimeDeriveSiblingUrl($known['url'], $known['authority'], $stem . '-101');
            if ($url === '') continue;

            $text = preg_match('/\.pdf($|[?#])/i', $url) ? regimeFetchPdfText($url) : '';
            if ($text === '') continue;

            $found = regimeFindApplicabilitySection($text, $stem);
            if (!$found) continue;

            $candidate = [
                'claim' => (string)($overlay['label'] ?? $overlay['key'] ?? ''),
                'authority' => $found['authority'],
                'url' => $url,
                'quote' => $found['quote'],
                'checked_on' => date('Y-m-d'),
                'proposed_by' => 'regimeProposeOverlayEvidence()',
                'authority_tier' => sourceDiscoveryIsLikelyOfficialHost((string)(parse_url($url, PHP_URL_HOST) ?: '')) ? 'official' : 'secondary',
            ];
            if ((checkRegimeEvidence($candidate)['status'] ?? '') !== 'ok') continue;

            $proposals[] = [
                'overlay' => (string)($overlay['key'] ?? ''),
                'authority' => $found['authority'],
                'url' => $url,
                'quote' => $found['quote'],
                'record' => $candidate,
            ];
            break;
        }
    }

    return $proposals;
}

/**
 * Checks one evidence record against live statute text.
 *
 * Prefers the section-anchored excerpt over the whole page: on several statute sites a
 * chapter URL returns a table of contents rather than the text, and a raw-page search then
 * reports a confident false negative.
 */
function checkRegimeEvidence(array $evidence): array
{
    $url = trim((string)($evidence['url'] ?? ''));
    $quote = trim((string)($evidence['quote'] ?? ''));
    $authority = trim((string)($evidence['authority'] ?? ''));

    if ($url === '' || $quote === '') {
        return ['status' => 'incomplete', 'detail' => 'evidence record needs both url and quote'];
    }

    $normalizedUrl = regimeNormalizeUrl($url);
    $urlWasRepaired = $normalizedUrl !== $url;
    $url = $normalizedUrl;

    // Chapter PDFs are frequently the ONLY readable copy a legislature publishes — Utah's
    // per-section HTML is a script shell while its chapter PDF carries the full text — so a
    // PDF is read rather than refused.
    if (preg_match('/\.pdf($|[?#])/i', $url)) {
        $pdfText = regimeFetchPdfText($url);
        if ($pdfText === '') {
            return ['status' => 'unverifiable_format', 'detail' => 'proof points at a PDF whose text could not be extracted'];
        }
        return regimeQuoteAppearsIn($pdfText, $quote)
            ? ['status' => 'ok', 'detail' => 'quote present in PDF text']
            : ['status' => 'quote_missing', 'detail' => 'PDF read in full but the quote is absent; the law or the document may have changed'];
    }

    // The section-anchored excerpt is authoritative and is checked first. Preferring whichever
    // text is LONGER gets this backwards: on client-rendered sites the page shell is larger
    // than the excerpt while containing none of the statute, which reports a confident false
    // "law has changed".
    $excerpt = '';
    foreach (regimeAuthorityVariants($authority) as $variant) {
        $verify = verifyCandidateContainsSection($url, $variant);
        $candidate = (string)($verify['excerpt'] ?? '');
        if ($candidate === '') continue;
        $excerpt = $candidate;
        if (regimeQuoteAppearsIn($candidate, $quote)) {
            return ['status' => 'ok', 'detail' => 'quote present in section text' . ($urlWasRepaired ? ' (empty URL parameters dropped)' : '')];
        }
    }

    $raw = @file_get_contents($url, false, regimeFetchContext());
    if ($raw === false && $excerpt === '') {
        // A refusal repeats identically, so it is not "try again later": Justia answers 403 to every automated read, and
        // calling that unreachable offered the same button on New Jersey forever (2026-10-02).
        $status = (int)(fetchUrlDocument($url)['status'] ?? 0);
        if (regimeFetchStatusIsRefusal($status)) {
            return ['status' => 'text_unreadable', 'detail' => 'the site refuses automated reading (HTTP ' . $status . ')'];
        }
        return ['status' => 'unreachable', 'detail' => 'could not fetch ' . $url];
    }

    if (regimeQuoteAppearsIn(html_entity_decode(strip_tags((string)$raw), ENT_QUOTES | ENT_HTML5, 'UTF-8'), $quote)) {
        return ['status' => 'ok', 'detail' => 'quote present on page' . ($urlWasRepaired ? ' (empty URL parameters dropped)' : '')];
    }

    // The cited page may be only a shell around the statute. Following it costs one fetch and
    // settles which of two very different things is true: an unreadable publisher, or a quote
    // that is genuinely no longer in the law.
    if ($excerpt === '') {
        foreach (regimeRecoverSectionPageUrls($url, (string)$raw, $authority) as $recovered) {
            foreach (regimeAuthorityVariants($authority) as $variant) {
                $candidate = (string)(verifyCandidateContainsSection($recovered, $variant)['excerpt'] ?? '');
                if ($candidate === '') continue;
                $excerpt = $candidate;
                if (regimeQuoteAppearsIn($candidate, $quote)) {
                    return ['status' => 'ok', 'detail' => 'quote present in section text on ' . $recovered];
                }
                break 2;
            }
        }
    }

    $page = regimeNormalizeForQuote(html_entity_decode(strip_tags((string)$raw), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

    if ($excerpt !== '') {
        return ['status' => 'quote_missing', 'detail' => 'section text retrieved but quote absent; the law or the page may have changed'];
    }

    if (strlen($page) < 2000) {
        return ['status' => 'inconclusive', 'detail' => 'no section text and page only ' . strlen($page) . ' chars; likely a table of contents'];
    }

    // Distinct from quote_missing above: there the section text WAS read and the quote was
    // genuinely absent, which is a real signal the law changed. Here no section text could be
    // located in the page at all (client-rendered sites are the usual cause), so nothing has
    // been learned about the law and saying otherwise misreports a website limitation.
    return ['status' => 'text_unreadable', 'detail' => 'page fetched but no section text could be read from it; the site may render its text in the browser'];
}

/** Whether an HTTP status means the site will not serve software, as opposed to being down or slow. */
function regimeFetchStatusIsRefusal(int $status): bool
{
    return in_array($status, [401, 403, 451], true);
}

/**
 * Operator-facing sentence for a failed evidence re-check.
 *
 * Split by status rather than written once, because the failures mean different things and
 * call for different responses. It must not reassure: an earlier version told operators that
 * a failure was "a limitation of the website, not a problem with the act", which was measured
 * false on us/ut, where one recorded quote was superseded 2026 text and another was a sentence
 * appearing verbatim in BOTH of the state's acts. Where the page could not be read, the cause
 * is genuinely unknown and is described as unknown.
 */
function regimeEvidenceFailurePlain(string $status, string $name): string
{
    switch ($status) {
        case 'quote_missing':
            return 'The section was read, but the passage recorded as proof for ' . $name . ' is not in it. Either the law has been amended since it was recorded, or the passage was never quite right. Re-capturing it from the current text is the fix.';
        case 'text_unreadable':
            return $name . ' has a passage on file, but its page could not be read, so the passage could not be checked. Until it can be read, there is no way to tell whether the passage is still good, so this is not yet evidence either way.';
        case 'unverifiable_format':
            return $name . ' has a passage on file in a document whose text could not be extracted, so the passage could not be checked.';
        case 'unreachable':
            return $name . ' has a passage on file, but the page it cites did not respond, so the passage could not be checked.';
        case 'inconclusive':
            return $name . ' has a passage on file, but the page it cites returned a contents listing rather than the section, so the passage could not be checked.';
        case 'incomplete':
            return 'The proof recorded for ' . $name . ' is missing either its page address or its quoted passage.';
        default:
            return 'The passage recorded as proof for ' . $name . ' could not be checked against the page it cites.';
    }
}

/**
 * Re-verifies every evidence-backed claim against live statute text.
 *
 * Runnable on any jurisdiction at any time, including one with no registry entry, which is
 * reported as needing bootstrap rather than as an error. Statutes change, so a claim verified
 * once is not verified forever; this is the mechanism that notices.
 */
function regimeHealthCheck(array $only = []): int
{
    $registry = loadRegimeRegistry();
    $base = systemBase();

    $jurisdictions = $only;
    if (!$jurisdictions) {
        foreach (glob($base . '/jurisdictions/*/*/rules.json') as $p) {
            $j = dirname(substr($p, strlen($base . '/jurisdictions/')));
            if (!str_ends_with($j, '/default')) $jurisdictions[] = $j;
        }
        $jurisdictions = array_values(array_unique(array_merge($jurisdictions, array_keys($registry))));
        sort($jurisdictions);
    }

    $broken = 0;
    $unevidenced = 0;
    $needBootstrap = [];

    foreach ($jurisdictions as $jKey) {
        $entry = $registry[$jKey] ?? null;

        if (!$entry) {
            $needBootstrap[] = $jKey;
            printf("\n%-8s NO REGISTRY ENTRY — needs bootstrap\n", $jKey);
            continue;
        }

        printf("\n%-8s %s%s\n", $jKey, (string)($entry['label'] ?? ''), empty($entry['verified']) ? '  [UNVERIFIED]' : '  [verified]');

        $records = regimeEvidenceRecords($jKey);
        foreach ($records as $record) {
            $result = checkRegimeEvidence($record['evidence']);
            $mark = ['ok' => ' OK ', 'quote_missing' => 'FAIL', 'text_unreadable' => 'WARN', 'unverifiable_format' => 'WARN', 'unreachable' => 'WARN', 'inconclusive' => 'WARN', 'incomplete' => 'WARN'][$result['status']] ?? '????';
            if ($result['status'] === 'quote_missing') $broken++;
            printf("  [%s] %-24s %-14s %s\n", $mark, $record['owner'], (string)($record['evidence']['authority'] ?? ''), $result['detail']);
        }

        $missing = regimeUnevidencedClaims($jKey);
        if ($missing) {
            $unevidenced += count($missing);
            printf("  [ -- ] %d claim(s) with no evidence: %s\n", count($missing), implode(', ', $missing));
        }
        if (!$records && !$missing) echo "  no claims declared\n";
    }

    echo "\n" . str_repeat('-', 78) . "\n";
    printf("%d broken, %d unevidenced, %d needing bootstrap.\n", $broken, $unevidenced, count($needBootstrap));
    if ($needBootstrap) printf("Needs bootstrap: %s\n", implode(', ', $needBootstrap));
    if ($unevidenced) echo "Unevidenced claims are assertions nobody has checked. Attach an evidence block\n(authority + url + quote) so a law change is detected automatically.\n";

    return $broken ? 1 : 0;
}

/**
 * Structural validation of the registry, aimed at the mistakes a human editing it will
 * actually make. The expensive one is a match rule whose format is simply wrong: the first
 * draft of this registry used chapter keys for Arizona and North Carolina, which matched
 * nothing at all, and the registry still looked perfectly well-formed. Any rule that matches
 * zero stored sections is therefore reported as an error rather than assumed to be a gap in
 * the corpus.
 */
function validateRegimeRegistry(): int
{
    if (!loadRegimeRegistry()) {
        fwrite(STDERR, "No registry at " . regimeRegistryPath() . "\n");
        return 1;
    }
    $problems = regimeRegistryProblems();
    foreach ($problems['warnings'] as $w) echo "WARN   $w\n";
    foreach ($problems['errors'] as $e) echo "ERROR  $e\n";
    printf("\n%d error(s), %d warning(s) across %d jurisdiction(s).\n", count($problems['errors']), count($problems['warnings']), count(loadRegimeRegistry()));
    return $problems['errors'] ? 1 : 0;
}

/** @return array{errors:string[],warnings:string[]} each message begins "[us/xx]" */
function regimeRegistryProblems(): array
{
    $registry = loadRegimeRegistry();
    if (!$registry) return ['errors' => [], 'warnings' => []];

    $base = systemBase();
    $errors = [];
    $warnings = [];

    foreach ($registry as $jKey => $entry) {
        $where = "[$jKey]";

        $model = (string)($entry['model'] ?? '');
        if (!in_array($model, ['unified', 'parallel'], true)) {
            $errors[] = "$where model must be 'unified' or 'parallel', found '" . $model . "'";
        }
        if (!array_key_exists('verified', $entry)) {
            $errors[] = "$where missing 'verified' flag";
        } elseif (empty($entry['verified'])) {
            $warnings[] = "$where is UNVERIFIED — do not rediscover against it";
        }

        $rawProfile = (array)($entry['citation_profile'] ?? []);
        $profile = citationNormalizeProfile($rawProfile);
        if (trim((string)($rawProfile['act_prefix'] ?? '')) !== '' && $profile['act_prefix'] === '') {
            $errors[] = "$where citation_profile act_prefix is not a valid regular expression";
        }
        foreach ((array)($rawProfile['code_names'] ?? []) as $label => $pattern) {
            if (!isset($profile['code_names'][(string)$label])) $errors[] = "$where citation_profile code_names '$label' is not a valid regular expression";
        }
        if (!empty($rawProfile['chapter_scoped']) && !$profile['chapter_scoped']) {
            $errors[] = "$where citation_profile chapter_scoped needs a 'code' and a valid 'url_pattern' regular expression";
        }

        $path = $base . '/jurisdictions/' . $jKey . '/rules.json';
        $corpusSections = [];
        if (is_file($path)) {
            $rules = json_decode((string)file_get_contents($path), true) ?? [];
            foreach (($rules['sources'] ?? []) as $s) {
                if (!is_array($s)) continue;
                foreach (citationSectionSignature((string)($s['citation'] ?? '')) as $sec) {
                    $corpusSections[] = $sec;
                }
                foreach (citationRegimeKeys((string)($s['citation'] ?? '')) as $ch) {
                    $corpusChapters[$jKey][$ch] = true;
                }
            }
        }

        $seenKeys = [];
        $seenPrefixes = [];
        $prefixHits = [];
        $regimes = is_array($entry['regimes'] ?? null) ? $entry['regimes'] : [];
        if (!$regimes) $errors[] = "$where declares no regimes" . (!empty($entry['overlays']) ? ' (only additional acts)' : '');

        $regimeKeys = array_flip(array_map(static fn($r): string => (string)($r['key'] ?? ''), array_filter($regimes, 'is_array')));
        foreach ((array)($entry['section_parallels'] ?? []) as $n => $group) {
            $acts = (array)($group['acts'] ?? []);
            if (count($acts) < 2) $errors[] = "$where section_parallels[$n] names fewer than two acts";
            foreach ($acts as $act => $spec) {
                if (!isset($regimeKeys[(string)$act])) $errors[] = "$where section_parallels[$n] names '$act', which is not a recorded act";
                if (!is_int($spec) && !(is_string($spec) && $spec !== '')) $errors[] = "$where section_parallels[$n] entry for '$act' is neither a number offset nor a section prefix";
            }
            if (count(array_unique(array_map('gettype', $acts))) > 1) $errors[] = "$where section_parallels[$n] mixes number offsets and section prefixes";
        }

        foreach ($regimes as $regime) {
            $key = (string)($regime['key'] ?? '');
            if ($key === '') {
                $errors[] = "$where a regime has no key";
                continue;
            }
            if (isset($seenKeys[$key])) $errors[] = "$where duplicate regime key '$key'";
            $seenKeys[$key] = true;

            if (trim((string)($regime['label'] ?? '')) === '') $warnings[] = "$where/$key has no label";
            if (trim((string)($regime['applies_when'] ?? '')) === '') $warnings[] = "$where/$key has no applies_when";

            // Empty qualifier text means regime-qualified discovery cannot ask for this
            // regime, which silently reduces it to whatever the unqualified search drifts to.
            if (trim((string)($regime['qualifier'] ?? '')) === '') {
                $warnings[] = "$where/$key has no qualifier text — cannot be used for qualified discovery";
            }
            foreach ((array)($regime['text_pages'] ?? []) as $page) {
                if (!is_string($page) || !preg_match('~^https://\S+$~i', $page)) $errors[] = "$where/$key text_pages entry is not an https address";
            }

            $prefixes = (array)($regime['match']['section_prefixes'] ?? []);
            $chapters = (array)($regime['match']['chapters'] ?? []);
            $ranges = (array)($regime['match']['section_ranges'] ?? []);
            $patterns = (array)($regime['match']['citation_patterns'] ?? []);
            $actIds = (array)($regime['match']['acts'] ?? []);
            if (!$prefixes && !$chapters && !$ranges && !$patterns && !$actIds) {
                $errors[] = "$where/$key has no match rule (needs section_prefixes, section_ranges, chapters, citation_patterns or acts)";
            }
            if ($actIds && citationNormalizeProfile((array)($entry['citation_profile'] ?? []))['act_prefix'] === '') {
                $errors[] = "$where/$key matches by acts, but the state's citation_profile has no usable act_prefix to read them with";
            }
            $actCode = trim((string)($regime['match']['code'] ?? ''));
            if ($actCode !== '' && !isset($profile['code_names'][$actCode])) {
                $errors[] = "$where/$key match code '$actCode' is not one of the state's citation_profile code_names";
            }
            foreach ($patterns as $pattern) {
                if (@preg_match('/' . str_replace('/', '\/', (string)$pattern) . '/iu', '') === false) $errors[] = "$where/$key citation_pattern '$pattern' is not a valid regular expression";
            }

            foreach ($ranges as $range) {
                $range = (array)$range;
                if (!regimeRangeIsValid($range)) {
                    $errors[] = "$where/$key has a malformed section_range (needs min <= max, both numeric or both in one hyphenated chapter)";
                    continue;
                }
                if ($corpusSections) {
                    $hits = 0;
                    foreach ($corpusSections as $sec) {
                        if (regimeSectionInRange($sec, $range)) $hits++;
                    }
                    if ($hits === 0) {
                        $warnings[] = sprintf("$where/$key range %s-%s matches no stored section", (string)$range['min'], (string)$range['max']);
                    }
                }
            }

            foreach ($prefixes as $prefix) {
                $prefix = (string)$prefix;
                if (isset($seenPrefixes[$prefix])) {
                    $errors[] = "$where prefix '$prefix' claimed by both '{$seenPrefixes[$prefix]}' and '$key'";
                }
                $seenPrefixes[$prefix] = $key;

                if ($corpusSections) {
                    $hits = 0;
                    foreach ($corpusSections as $sec) {
                        if (str_starts_with($sec, $prefix)) $hits++;
                    }
                    $prefixHits[$prefix] = $hits;
                }
            }

            foreach ($chapters as $chapter) {
                if (!empty($corpusChapters[$jKey]) && !isset($corpusChapters[$jKey][(string)$chapter])) {
                    $warnings[] = "$where/$key chapter '$chapter' matches no stored citation";
                }
            }
        }

        foreach ((array)($entry['overlays'] ?? []) as $overlay) {
            $oKey = (string)($overlay['key'] ?? '');
            if ($oKey !== '' && isset($seenKeys[$oKey])) {
                $errors[] = "$where overlay '$oKey' collides with a regime key of the same name";
            }
        }

        foreach ((array)($entry['axes'] ?? []) as $axis) {
            if (!in_array((string)$axis, ['association_type', 'vintage', 'incorporation', 'num_homes', 'budget_annual'], true)) {
                $warnings[] = "$where unrecognised axis '" . (string)$axis . "'";
            }
        }

        // A prefix matching nothing is ambiguous on its own: it means either the match rule
        // is written in the wrong format, or the regime is simply not represented in the
        // corpus yet. Those are opposite problems and must not be conflated, which is the
        // whole reason this registry exists. When EVERY prefix in a jurisdiction matches
        // nothing the rules are mis-specified, so that is an error; when some match and
        // others do not, the others are coverage gaps and --report is where they belong.
        if ($prefixHits && max($prefixHits) === 0) {
            // Sources that all cite law applying alongside the acts (us/ny: nonprofit law only) mean the
            // acts have no sources yet, not that their rules are malformed.
            $overlayCovered = false;
            foreach ((array)(loadRulesJson($jKey, 'system')['sources'] ?? []) as $stored) {
                if (is_array($stored) && matchDeclaredRegimes($jKey, (string)($stored['citation'] ?? ''))) {
                    $overlayCovered = true;
                    break;
                }
            }
            if ($overlayCovered) {
                $warnings[] = "$where no stored source cites its declared acts yet; the sources on file cite only overlay law";
            } else {
                $errors[] = "$where NO declared prefix matches any stored section — match rules are probably in the wrong format (corpus sample: "
                    . implode(', ', array_slice(array_unique($corpusSections), 0, 3)) . ')';
            }
        } else {
            foreach ($prefixHits as $prefix => $hits) {
                if ($hits === 0) {
                    $warnings[] = "$where prefix '$prefix' matches no stored section — expected if that regime has no sources yet, see --report";
                }
            }
        }
    }

    return ['errors' => $errors, 'warnings' => $warnings];
}

/**
 * Decides whether a jurisdiction's regime structure can be ratified without a human.
 *
 * Deliberately ignores the model's self-reported confidence, which was measured against real
 * runs and found not to discriminate: one California run returned 0.90-0.92 on four citations
 * that were all unreachable, while the run that produced three good citations reported
 * 0.80-0.90. Confidence only carried signal at the low end, so a threshold on it would have
 * auto-approved the bad run.
 *
 * What is used instead is corroboration that can be re-checked at any time: every claim
 * carries evidence, every quote is present in the live statute right now, every citation is
 * on an official host, and the probes did not contradict each other about the act's extent.
 * Those are facts about the world rather than the model's opinion of itself.
 */
function regimeAutoRatifyPolicy(): array
{
    global $regime_auto_ratify;

    // No local default set: config.php owns and clamps these values, and a literal here
    // would silently apply a different threshold than the configured one.
    if (!is_array($regime_auto_ratify ?? null)) {
        throw new RuntimeException('Regime auto-ratify policy is unavailable because docs_factory/config.php was not loaded.');
    }

    return $regime_auto_ratify;
}

function regimeAutoRatifyAssessment(string $jKey, array $entry): array
{
    $policy = regimeAutoRatifyPolicy();
    $blockers = [];
    // Written beside each blocker rather than derived from it later: an operator-facing
    // sentence parsed back out of a diagnostic string drifts the moment either is reworded.
    $plain = [];
    $checked = 0;
    // Counted separately from $blockers because the two justify different actions. A claim
    // that never had evidence blocks PROMOTION but is not grounds for REVOKING a jurisdiction
    // that already corroborated - see regimeRatifyFromEvidence().
    $regressions = 0;
    // A page that did not answer says nothing about the act, so it calls for another try, not a person.
    $unreachable = 0;
    // Each act's own result, so a person reviewing the state sees which ones already hold up.
    $claimResults = [];

    $claims = [];
    foreach ((array)($entry['regimes'] ?? []) as $regime) {
        $claims[] = ['what' => 'regime:' . (string)($regime['key'] ?? '?'), 'node' => $regime, 'kind' => 'regime'];
    }
    foreach ((array)($entry['overlays'] ?? []) as $overlay) {
        $claims[] = ['what' => 'overlay:' . (string)($overlay['key'] ?? '?'), 'node' => $overlay, 'kind' => 'overlay'];
    }
    if (!$claims) {
        $blockers[] = 'declares no regimes';
        $plain[] = 'No governing acts are recorded for this state yet, so there is nothing to confirm.';
    }

    foreach ($claims as $claim) {
        $node = (array)$claim['node'];
        // A person's decision about an act stands in for its proof, so the act is neither re-checked nor blocking.
        if (!empty($node['person_confirmed'])) {
            $claimResults[(string)($node['key'] ?? '')] = ['status' => 'person_confirmed', 'plain' => []];
            continue;
        }
        $evidence = (array)($node['evidence'] ?? []);
        $name = trim((string)($node['label'] ?? '')) !== ''
            ? trim((string)$node['label'])
            : trim((string)($node['key'] ?? 'this act'));
        $plainBefore = count($plain);
        $status = 'confirmed';

        $failures = [];
        foreach ($evidence as $record) {
            $result = checkRegimeEvidence((array)$record);
            $checked++;
            if (($result['status'] ?? '') !== 'ok') $failures[] = (string)($result['status'] ?? '');
        }

        // Only AI-proposed claims carry a confidence; a hand-authored claim never had one and
        // is governed by corroboration alone rather than by a score it was never given. Proof
        // that verifies on the page outranks the model's opinion of it: us/sc's Homeowners
        // Association Act was quoted word-for-word from the official page at a stated 0.40.
        if (array_key_exists('bootstrap_confidence', $node) && !($evidence && !$failures)) {
            $confidence = (float)$node['bootstrap_confidence'];
            if ($confidence < (float)$policy['min_confidence']) {
                $blockers[] = sprintf('%s confidence %.2f is below the %.2f threshold', $claim['what'], $confidence, (float)$policy['min_confidence']);
                $plain[] = $name . ' was proposed with too little certainty to accept without a person looking at it.';
                $status = 'low_confidence';
            }
        }

        if (!$evidence) {
            if (!empty($policy['require_evidence'])) {
                $blockers[] = $claim['what'] . ' has no evidence';
                $plain[] = $claim['kind'] === 'overlay'
                    ? 'Nothing has been recorded showing that ' . $name . ' applies to associations in this state.'
                    : 'Nothing has been recorded showing where ' . $name . ' says which associations it governs.';
                if ($status === 'confirmed') $status = 'no_evidence';
            }
            $claimResults[(string)($node['key'] ?? '')] = ['status' => $status, 'plain' => array_slice($plain, $plainBefore)];
            continue;
        }
        if (!empty($node['range_disagreement']) && !empty($policy['block_on_range_disagreement'])) {
            $blockers[] = $claim['what'] . ' has an unresolved range disagreement';
            $plain[] = 'Searches disagreed about which sections ' . $name . ' covers, so someone needs to settle its boundaries.';
            if ($status === 'confirmed') $status = 'range_disagreement';
        }

        foreach ($failures as $failure) {
            $regressions++;
            $cannotReach = in_array($failure, ['unreachable', 'inconclusive'], true);
            if ($cannotReach) $unreachable++;
            $blockers[] = $claim['what'] . ' evidence does not currently verify (' . ($failure !== '' ? $failure : '?') . ')';
            $plain[] = regimeEvidenceFailurePlain($failure, $name);
            // Outranks low_confidence, which only applies because the proof failed.
            if ($status === 'confirmed' || $status === 'low_confidence') {
                $status = $cannotReach ? 'unreachable'
                    : (in_array($failure, ['text_unreadable', 'unverifiable_format'], true) ? 'unreadable' : 'not_verified');
            }
        }
        $claimResults[(string)($node['key'] ?? '')] = ['status' => $status, 'plain' => array_slice($plain, $plainBefore)];
    }

    return [
        'eligible' => !$blockers,
        'blockers' => $blockers,
        'blockers_plain' => $plain,
        'evidence_checked' => $checked,
        'regressions' => $regressions,
        'unreachable' => $unreachable,
        'claims' => $claimResults,
    ];
}

/**
 * Adopts passages a bootstrap already located onto regimes that carry no evidence.
 *
 * A run that found the act but could not re-read the publisher's page used to drop the passage
 * entirely, leaving `evidence: []` — indistinguishable from never having looked, and reported
 * to operators as "nothing has been recorded" about an act that had in fact been found
 * (us/ut). The passage survives in `bootstrap.findings`, so it is adopted here for free rather
 * than re-bought by another paid search.
 *
 * Adoption asserts nothing: regimeAutoRatifyAssessment() re-checks every record it adopts and
 * still blocks whatever does not verify. Matching is deliberately exact — attributing one
 * act's scope provision to a different act would be worse than leaving the gap.
 */
function regimeAdoptRecordedFindings(array $entry): array
{
    $usable = [];
    foreach ((array)($entry['bootstrap']['findings'] ?? []) as $f) {
        if (!is_array($f)) continue;
        if (trim((string)($f['scope_url'] ?? '')) === '') continue;
        if (trim((string)($f['scope_section'] ?? '')) === '') continue;
        if (trim((string)($f['claimed_quote'] ?? '')) === '') continue;
        $usable[] = $f;
    }
    if (!$usable) return ['entry' => $entry, 'adopted' => 0];

    $adopted = 0;
    foreach (['regimes', 'overlays'] as $bucket) {
        if (!is_array($entry[$bucket] ?? null)) continue;
        foreach ($entry[$bucket] as $i => $node) {
            if (!is_array($node) || !empty($node['evidence'])) continue;
            foreach ($usable as $f) {
                if (!regimeFindingMatchesNode($f, $node, $bucket)) continue;
                $entry[$bucket][$i]['evidence'] = [[
                    'claim' => (string)($f['act_name'] ?: ($f['type'] ?? '')),
                    'authority' => (string)$f['scope_section'],
                    'url' => (string)$f['scope_url'],
                    'quote' => (string)$f['claimed_quote'],
                    'checked_on' => (string)($f['checked_on'] ?? date('Y-m-d')),
                    'proposed_by' => 'bootstrap_jurisdiction_regimes.php',
                    'adopted_from' => 'bootstrap.findings',
                    // Recorded, not vetoed - same convention as discovered sources, so a
                    // secondary publisher stays visible rather than silently equivalent.
                    'authority_tier' => sourceDiscoveryIsLikelyOfficialHost(
                        (string)(parse_url((string)$f['scope_url'], PHP_URL_HOST) ?: '')
                    ) ? 'official' : 'secondary',
                ]];
                $adopted++;
                break;
            }
        }
    }

    return ['entry' => $entry, 'adopted' => $adopted];
}

/**
 * Exact-only match between a bootstrap finding and a declared regime/overlay.
 *
 * No prefix or range heuristics: us/ut's two acts differ by a single trailing letter
 * (57-8 vs 57-8a), so a "close enough" rule would file the Condominium Ownership Act's scope
 * provision under the Community Association Act.
 */
function regimeFindingMatchesNode(array $finding, array $node, string $bucket): bool
{
    $type = strtolower(trim((string)($finding['type'] ?? '')));

    if ($bucket === 'overlays') {
        // Neither probe names an act of its own: corporate_import evidences the provision that
        // imports nonprofit-corporation duties, and nonprofit_corporation evidences the act an
        // incorporated association is governed by. Both are what an overlay claims.
        if (!in_array($type, ['corporate_import', 'nonprofit_corporation'], true)) return false;
        $name = strtolower((string)($node['key'] ?? '') . ' ' . (string)($node['label'] ?? ''));
        return str_contains($name, 'nonprofit') || str_contains($name, 'corp');
    }

    if ($type !== '' && $type === strtolower(trim((string)($node['key'] ?? '')))) return true;

    // Cleaned both sides: a name the model padded with remarks and the same name without them are one act.
    $actName = regimeNormalizeForQuote(regimeCleanActLabel((string)($finding['act_name'] ?? ''))['label']);
    return $actName !== '' && $actName === regimeNormalizeForQuote(regimeCleanActLabel((string)($node['label'] ?? ''))['label']);
}

/**
 * Pulls the text of one cited section out of a larger body of statute text.
 *
 * Chapter PDFs carry every section at once, so the quote search would otherwise range over the
 * whole chapter and could match a neighbouring provision. Utah ends each section with its
 * enactment note, which is what bounds the slice here.
 */
function regimeSliceSectionFromText(string $text, string $authority): string
{
    if (!preg_match('/(\d[\w.\-]*\d)/', $authority, $m)) return '';

    // Running heads repeat on every page of a statute PDF and land mid-sentence once the
    // layout is flattened, so a quote taken from the raw text can begin "Page 127 Utah Code".
    $flat = (string)preg_replace('/\bPage \d+\s+[A-Z][A-Za-z ]{0,24}?Code\b/', ' ', $text);
    $flat = (string)preg_replace('/\s+/', ' ', $flat);
    $token = $m[1];

    // The heading occurrence is the one followed by the section's title, not the cross
    // references and contents entries that repeat the same number earlier in the document.
    // The title runs long where two subjects are joined: Utah's 16-6a-1701 heading is 111
    // characters, and a tighter cap silently skips exactly the sections that matter.
    if (!preg_match('/' . preg_quote($token, '/') . '\s+[A-Z][^.]{4,200}\./', $flat, $hit, PREG_OFFSET_CAPTURE)) {
        return '';
    }

    $slice = substr($flat, (int)$hit[0][1], 1400);
    if (preg_match('/\b(?:Amended|Enacted|Renumbered|Repealed) by\b/', $slice, $end, PREG_OFFSET_CAPTURE)) {
        $slice = substr($slice, 0, (int)$end[0][1]);
    }

    return trim($slice);
}

/**
 * Picks the sentence in a section that states who or what the act applies to.
 *
 * Any sentence from the right section would verify, so verification alone cannot keep the
 * recorded passage meaningful — the point of this evidence is to show scope, and an arbitrary
 * sentence would prove only that the section exists.
 */
function regimeProposeScopeQuote(string $sectionText): string
{
    if ($sectionText === '') return '';

    foreach (preg_split('/(?<=\.)\s+/', $sectionText) ?: [] as $sentence) {
        $sentence = trim((string)$sentence);
        if (mb_strlen($sentence) < 40) continue;
        if (!preg_match('/\b(applies|applicable|apply|governs|governed)\b/i', $sentence)) continue;
        if (mb_strlen($sentence) <= 240) return $sentence;

        // Cut on a word boundary: this passage is read by reviewers as statutory text, and a
        // quote ending mid-word reads as damaged rather than abbreviated.
        $clipped = mb_substr($sentence, 0, 240);
        $lastSpace = mb_strrpos($clipped, ' ');

        return rtrim($lastSpace !== false ? mb_substr($clipped, 0, $lastSpace) : $clipped, " ,;:");
    }

    return '';
}

/**
 * Re-reads the scope passage for evidence whose recorded quote is no longer in the section.
 *
 * Only ever runs for `quote_missing`, which means the section WAS read and the quote genuinely
 * is not in it — a stale record, not an unreadable site. The replacement must itself verify
 * before it is kept, and the passage it replaces is retained: an amendment that narrows or
 * widens an act's scope is exactly the kind of change a reviewer needs to see, so this
 * refreshes the record rather than quietly erasing the difference.
 */
function regimeRefreshStaleQuote(array $record): array
{
    $authority = trim((string)($record['authority'] ?? ''));
    $url = trim((string)($record['url'] ?? ''));
    if ($authority === '' || $url === '') return ['record' => $record, 'refreshed' => false];

    $body = '';
    if (preg_match('/\.pdf($|[?#])/i', $url)) {
        $body = regimeSliceSectionFromText(regimeFetchPdfText($url), $authority);
    } else {
        foreach (regimeAuthorityVariants($authority) as $variant) {
            $body = (string)(verifyCandidateContainsSection($url, $variant)['excerpt'] ?? '');
            if ($body !== '') break;
        }
    }

    $proposed = regimeProposeScopeQuote($body);
    if ($proposed === '' || regimeNormalizeForQuote($proposed) === regimeNormalizeForQuote((string)($record['quote'] ?? ''))) {
        return ['record' => $record, 'refreshed' => false];
    }

    $candidate = $record;
    $candidate['quote'] = $proposed;
    if ((checkRegimeEvidence($candidate)['status'] ?? '') !== 'ok') {
        return ['record' => $record, 'refreshed' => false];
    }

    $candidate['previous_quote'] = (string)($record['quote'] ?? '');
    $candidate['recaptured_on'] = date('Y-m-d');
    $candidate['recaptured_because'] = 'the recorded passage was no longer in the cited section';

    return ['record' => $candidate, 'refreshed' => true];
}

/**
 * Decides and records one jurisdiction's ratification from its evidence.
 *
 * One decision path for the estate sweep below and for the admin screen, so a button and a
 * command line cannot reach different conclusions about the same evidence.
 *
 * @return array{outcome:string,blockers:array,blockers_plain:array,evidence_checked:int}
 *         outcome: promoted | revoked | blocked | unchanged | unknown_jurisdiction
 */
function regimeRatifyFromEvidence(string $jKey, bool $apply = true): array
{
    $path = regimeRegistryPath();
    $document = json_decode((string)file_get_contents($path), true);
    $entry = (array)($document['jurisdictions'][$jKey] ?? []);
    if (!$entry) {
        return [
            'outcome' => 'unknown_jurisdiction',
            'blockers' => ['no registry entry'],
            'blockers_plain' => ['This state has no record of its governing acts yet.'],
            'evidence_checked' => 0,
        ];
    }

    $adoption = regimeAdoptRecordedFindings($entry);
    $entry = $adoption['entry'];

    $assessment = regimeAutoRatifyAssessment($jKey, $entry);

    // Attempted only after a real verification failure, and only when writing: the section has
    // already been read at this point, so the refresh costs nothing extra to decide and cannot
    // fire on a site that merely could not be read.
    $refreshed = 0;
    if ($apply && (int)($assessment['regressions'] ?? 0) > 0) {
        foreach (['regimes', 'overlays'] as $bucket) {
            foreach ((array)($entry[$bucket] ?? []) as $i => $node) {
                foreach ((array)($node['evidence'] ?? []) as $k => $record) {
                    if ((checkRegimeEvidence((array)$record)['status'] ?? '') !== 'quote_missing') continue;
                    $attempt = regimeRefreshStaleQuote((array)$record);
                    if (empty($attempt['refreshed'])) continue;
                    $entry[$bucket][$i]['evidence'][$k] = $attempt['record'];
                    $refreshed++;
                }
            }
        }
        if ($refreshed > 0) $assessment = regimeAutoRatifyAssessment($jKey, $entry);
    }

    $isVerified = !empty($entry['verified']);
    $verifiedBy = (string)($entry['verified_by'] ?? '');

    $outcome = 'unchanged';
    $change = null;
    if ($assessment['eligible'] && !$isVerified) {
        $outcome = 'promoted';
        $change = ['verified' => true, 'verified_by' => 'auto:corroborated'];
    } elseif (!$assessment['eligible'] && $isVerified && str_starts_with($verifiedBy, 'auto:') && (int)($assessment['regressions'] ?? 0) > 0) {
        // Revocation answers "did something that DID corroborate stop corroborating?", so it
        // needs a verification failure. Declaring a new claim with no evidence yet is an
        // expansion of scope, not a regression: revoking on it would have stripped us/ca's
        // verified status the moment an extra overlay was added, discarding a standing
        // result over a claim nobody had looked at. That still blocks promotion, above.
        $outcome = 'revoked';
        $change = ['verified' => false, 'verified_by' => 'auto:revoked'];
    } elseif (!$assessment['eligible'] && !$isVerified) {
        $outcome = 'blocked';
    }

    // Recorded so the next-step list can tell "try again" from "a person must decide" without re-reading pages.
    $last = $outcome === 'blocked' ? [
        'at' => date('c'),
        'transient' => (int)($assessment['unreachable'] ?? 0) > 0,
        'blockers_plain' => array_values((array)$assessment['blockers_plain']),
        'acts' => array_map(static fn(array $c): string => (string)$c['status'], (array)($assessment['claims'] ?? [])),
    ] : null;
    $lastChanged = $last !== null && (($entry['ratify_last']['transient'] ?? null) !== $last['transient']
        || ($entry['ratify_last']['blockers_plain'] ?? null) !== $last['blockers_plain']
        || ($entry['ratify_last']['acts'] ?? null) !== $last['acts']);
    if ($last !== null) $entry['ratify_last'] = $last;

    // Adopted evidence is persisted even when the outcome is `blocked`, which is the case that
    // needs it most: without the write, every future run would re-derive it and keep reporting
    // a located act as though nothing had ever been recorded for it.
    if ($apply && ($change !== null || $adoption['adopted'] > 0 || $lastChanged)) {
        $document['jurisdictions'][$jKey] = $change !== null
            ? array_merge($entry, $change, ['verified_on' => date('c')])
            : $entry;
        file_put_contents($path, json_encode($document, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    return [
        'outcome' => $outcome,
        'blockers' => $assessment['blockers'],
        'blockers_plain' => $assessment['blockers_plain'],
        'evidence_checked' => (int)$assessment['evidence_checked'],
        'evidence_adopted' => (int)$adoption['adopted'],
        'claims' => (array)($assessment['claims'] ?? []),
    ];
}

/**
 * Ratifies every jurisdiction that corroborates, and REVOKES any auto-ratified jurisdiction
 * that has since stopped corroborating.
 *
 * Revocation matters more than promotion: `verified` gates spending and gates qualifier text
 * reaching the model, so an auto decision has to be able to undo itself when the law moves
 * under it. A human ratification is never revoked automatically.
 */
function regimeAutoRatify(array $only, bool $apply): int
{
    $document = json_decode((string)file_get_contents(regimeRegistryPath()), true);
    $promoted = $revoked = $blocked = $untouched = 0;

    foreach (array_keys((array)($document['jurisdictions'] ?? [])) as $jKey) {
        if ($only && !in_array($jKey, $only, true)) continue;

        $result = regimeRatifyFromEvidence((string)$jKey, $apply);

        if ($result['outcome'] === 'promoted') {
            printf("PROMOTE  %-8s all %d evidence record(s) verify against official sources\n", $jKey, (int)$result['evidence_checked']);
            $promoted++;
            continue;
        }

        if ($result['outcome'] === 'revoked') {
            printf("REVOKE   %-8s no longer corroborates: %s\n", $jKey, implode('; ', array_slice($result['blockers'], 0, 2)));
            $revoked++;
            continue;
        }

        if ($result['outcome'] === 'blocked') {
            printf("BLOCKED  %-8s %s\n", $jKey, implode('; ', array_slice($result['blockers'], 0, 3)));
            $blocked++;
            continue;
        }

        $untouched++;
    }

    printf("\n%d promoted, %d revoked, %d blocked, %d unchanged.\n", $promoted, $revoked, $blocked, $untouched);

    if (!$apply) {
        echo "Dry run. Re-run with --apply to write these decisions.\n";
        return 0;
    }

    echo "Written. Human ratification (verified_by other than auto:*) is never overridden here.\n";
    return 0;
}

// Everything below is the command line interface. This file is also a library — legal_maint.php
// loads it for the qualified-discovery ratification gate — and without this guard the
// dispatcher runs on include and exits the host process mid-request.
if (PHP_SAPI !== 'cli' || !isset($argv[0]) || realpath($argv[0]) !== __FILE__) {
    return;
}

$args = array_slice($argv, 1);

$only = [];
foreach ($args as $arg) {
    if (str_starts_with($arg, '--jurisdictions=')) {
        $only = array_values(array_filter(array_map('trim', explode(',', substr($arg, 16)))));
    }
}

if (in_array('--auto-ratify', $args, true)) {
    exit(regimeAutoRatify($only, in_array('--apply', $args, true)));
}

if (in_array('--health', $args, true)) {
    exit(regimeHealthCheck($only));
}

if (in_array('--validate', $args, true)) {
    exit(validateRegimeRegistry());
}

if (!in_array('--report', $args, true)) {
    return;
}

$registry = loadRegimeRegistry();
if (!$registry) {
    fwrite(STDERR, "No registry at " . regimeRegistryPath() . "\n");
    exit(1);
}

$base = systemBase();
$unverified = [];
$totalGaps = 0;

foreach ($registry as $jKey => $entry) {
    if ($only && !in_array($jKey, $only, true)) continue;
    if (empty($entry['verified'])) $unverified[] = $jKey;

    $path = $base . '/jurisdictions/' . $jKey . '/rules.json';
    $rules = is_file($path) ? (json_decode((string)file_get_contents($path), true) ?? []) : [];
    $sources = is_array($rules['sources'] ?? null) ? $rules['sources'] : [];

    $perRegime = [];
    foreach (declaredRegimes($jKey) as $r) $perRegime[(string)$r['key']] = 0;
    $ambiguous = 0;
    $unmatched = 0;

    foreach ($sources as $s) {
        if (!is_array($s)) continue;
        $matched = matchDeclaredRegimes($jKey, (string)($s['citation'] ?? ''));

        if (count($matched) > 1) {
            // More than one declared act in one citation is the schema-pressure case: it
            // cannot be tagged to a single regime and must be rediscovered per regime.
            $ambiguous++;
        } elseif (count($matched) === 1) {
            $perRegime[$matched[0]]++;
        } else {
            $unmatched++;
        }
    }

    printf("\n%-8s %-38s model=%s%s\n", $jKey, (string)($entry['label'] ?? ''), (string)($entry['model'] ?? '?'), empty($entry['verified']) ? '  [UNVERIFIED]' : '');
    foreach (declaredRegimes($jKey) as $regime) {
        $key = (string)$regime['key'];
        $n = $perRegime[$key] ?? 0;
        $flag = $n === 0 ? '  <-- NO SOURCES' : '';
        if ($n === 0) $totalGaps++;
        printf("   %-22s %4d  %s%s\n", $key, $n, (string)($regime['citation_prefix'] ?? ''), $flag);
    }
    if ($ambiguous) printf("   %-22s %4d  spans several declared acts, needs per-regime rediscovery\n", '(ambiguous)', $ambiguous);
    if ($unmatched) printf("   %-22s %4d  matches no declared regime, check registry or citation\n", '(unmatched)', $unmatched);
}

echo "\n" . str_repeat('-', 78) . "\n";
printf("Declared regimes with zero sources: %d\n", $totalGaps);
if ($unverified) {
    printf("UNVERIFIED jurisdictions (%d): %s\n", count($unverified), implode(', ', $unverified));
    echo "Set \"verified\": true per jurisdiction once a qualified reviewer confirms the acts,\n";
    echo "effective dates and boundaries. Nothing should be rediscovered against an unverified entry.\n";
}
