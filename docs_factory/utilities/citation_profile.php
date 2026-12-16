<?php

/**
 * Per-state citation profile, and the one parser that reads a citation by it.
 *
 * Every state cites differently: Illinois "765 ILCS 160/1-35" puts a chapter and an act before the
 * section, Indiana's pages head each section "IC 32-25.5-3-3", Texas numbers chapters 22 and 82 in
 * different codes. Each of those facts used to be a hardcoded exception in a shared function
 * (a heading-prefix list, an ILCS strip), found one failing state at a time. A state now declares
 * them once, as `citation_profile` on its entry in jurisdiction_regimes.json:
 *
 *   heading_prefixes          what the state's own pages print before a section number ("IC", "NRS")
 *   act_prefix                regex (one or more capture groups) for the act a section sits under
 *                             ("765 ILCS 160/"); the matched text, trimmed, is the act's identity
 *   act_prefix_replacement    what stands in for the act prefix when section numbers are read
 *   code_names                label => regex, to tell same-numbered chapters of different codes apart
 *   chapter_scoped            {code, url_pattern} for a state that numbers sections within a chapter (Massachusetts
 *                             "M.G.L. c. 157B, § 5"): the section is the small number, the chapter is its scope
 *
 * Functions take an optional jurisdiction key. Without one they use every state's profile together,
 * which is what callers that only hold a bare citation or a fetched page have always needed.
 */

// Massachusetts's "M.G.L. c. 157B, § 5", also written "G.L. c. 157B, § 5", "Mass. Gen. Laws ch. 157B, § 5" (Bluebook), "Mass. Gen. Laws
// Ann." and "Massachusetts General Laws, chapter 157B, section 5". A state with another habit gives its own citation_pattern
// (chapter, then section). The AI that writes a source's citation uses whichever of these it likes, so all are read.
const CITATION_CHAPTER_SCOPED_DEFAULT_PATTERN = '\b(?:M\.?\s?G\.?\s?L\.?|G\.?\s?L\.?|Mass(?:achusetts)?\.?\s+Gen(?:eral)?\.?\s+Laws(?:\s+Ann(?:otated)?\.?)?)\s*,?\s*(?:c\.|ch\.|chapter)\s*(\d+[A-Za-z]?)\s*,?\s*(?:§+|sec(?:tion)?s?\.?)\s*(\d+[A-Za-z]?)(?![\d.\-A-Za-z])';

/**
 * Normalized profiles by jurisdiction key. Re-read when the registry file changes, so a long
 * running worker sees an edit.
 *
 * @return array<string,array{heading_prefixes:string[],act_prefix:string,act_prefix_replacement:string,code_names:array<string,string>}>
 */
function citationProfiles(): array
{
    static $cache = null;
    static $stamp = '';

    require_once __DIR__ . '/regime_registry.php';
    $path = regimeRegistryPath();
    clearstatcache(true, $path);
    $now = is_file($path) ? filemtime($path) . '-' . filesize($path) : '';
    if ($cache !== null && $now === $stamp) return $cache;

    $cache = [];
    foreach (loadRegimeRegistry() as $jKey => $entry) {
        if (is_array($entry['citation_profile'] ?? null)) $cache[(string)$jKey] = citationNormalizeProfile($entry['citation_profile']);
    }
    $stamp = $now;
    return $cache;
}

/** A profile as recorded, reduced to the fields this parser reads; a pattern that does not compile is dropped. */
function citationNormalizeProfile(array $raw): array
{
    $valid = static fn(string $pattern): bool => $pattern !== '' && @preg_match(citationProfileDelimited($pattern), '') !== false;

    $prefixes = [];
    foreach ((array)($raw['heading_prefixes'] ?? []) as $prefix) {
        $prefix = trim((string)$prefix);
        if ($prefix !== '') $prefixes[$prefix] = true;
    }

    $actPrefix = trim((string)($raw['act_prefix'] ?? ''));
    $codeNames = [];
    foreach ((array)($raw['code_names'] ?? []) as $label => $pattern) {
        if ($valid((string)$pattern)) $codeNames[(string)$label] = (string)$pattern;
    }

    $scoped = is_array($raw['chapter_scoped'] ?? null) ? $raw['chapter_scoped'] : [];
    $scopedCode = trim((string)($scoped['code'] ?? ''));
    $scopedUrl = trim((string)($scoped['url_pattern'] ?? ''));
    $scopedCite = trim((string)($scoped['citation_pattern'] ?? ''));
    if ($scopedCite === '') $scopedCite = CITATION_CHAPTER_SCOPED_DEFAULT_PATTERN;
    $chapterScoped = ($scopedCode !== '' && $valid($scopedUrl) && $valid($scopedCite)) ? [
        'code' => $scopedCode,
        'url_pattern' => $scopedUrl,
        'citation_pattern' => $scopedCite,
        'designation' => trim((string)($scoped['designation'] ?? '')) ?: '{code} c. {chapter}',
        'token' => trim((string)($scoped['token'] ?? '')) ?: '{section}',
    ] : [];

    return [
        'heading_prefixes' => array_map('strval', array_keys($prefixes)),
        'act_prefix' => $valid($actPrefix) ? $actPrefix : '',
        'act_prefix_replacement' => (string)($raw['act_prefix_replacement'] ?? ' '),
        'code_names' => $codeNames,
        'chapter_scoped' => $chapterScoped,
    ];
}

function citationProfileDelimited(string $pattern): string
{
    return '~' . str_replace('~', '\~', $pattern) . '~iu';
}

/** The profile for one state, or every state's when no key is given. */
function citationApplicableProfiles(string $jKey = ''): array
{
    $profiles = citationProfiles();
    if ($jKey === '') return array_values($profiles);
    return isset($profiles[$jKey]) ? [$profiles[$jKey]] : [];
}

/** Regex alternation of the heading prefixes, each followed by '|', or '' when there are none. */
function citationHeadingPrefixAlternation(string $jKey = ''): string
{
    $prefixes = [];
    foreach (citationApplicableProfiles($jKey) as $profile) {
        foreach ($profile['heading_prefixes'] as $prefix) $prefixes[$prefix] = true;
    }
    $prefixes = array_map('strval', array_keys($prefixes));
    usort($prefixes, static fn(string $a, string $b): int => strlen($b) <=> strlen($a) ?: strcmp($a, $b));
    return $prefixes ? implode('|', array_map(static fn(string $p): string => preg_quote($p, '/'), $prefixes)) . '|' : '';
}

/** Code-name label of the code a citation names (Prop, BusOrgs, ...), or '' for none. */
function citationCodeNameFor(string $text, string $jKey = ''): string
{
    foreach (citationApplicableProfiles($jKey) as $profile) {
        foreach ($profile['code_names'] as $label => $pattern) {
            if (preg_match(citationProfileDelimited($pattern), $text)) return $label;
        }
    }
    return '';
}

/** Code-name label of the code named last in $text, so the one nearest whatever follows it, or '' for none. */
function citationLastCodeNameIn(string $text, string $jKey = ''): string
{
    $best = '';
    $at = -1;
    foreach (citationApplicableProfiles($jKey) as $profile) {
        foreach ($profile['code_names'] as $label => $pattern) {
            if (!preg_match_all(citationProfileDelimited($pattern), $text, $m, PREG_OFFSET_CAPTURE)) continue;
            $offset = (int)end($m[0])[1];
            if ($offset > $at) [$best, $at] = [(string)$label, $offset];
        }
    }
    return $best;
}

/**
 * Every act prefix in a citation, in order: its text, its identity and where it sits.
 *
 * @return array<int,array{act:string,offset:int,length:int,replacement:string}>
 */
function citationActPrefixMatches(string $citation, string $jKey = ''): array
{
    $found = [];
    foreach (citationApplicableProfiles($jKey) as $profile) {
        if ($profile['act_prefix'] === '') continue;
        if (!preg_match_all(citationProfileDelimited($profile['act_prefix']), $citation, $m, PREG_OFFSET_CAPTURE)) continue;
        foreach ($m[0] as [$text, $offset]) {
            $found[] = [
                'act' => (string)preg_replace('/\s+/', ' ', trim((string)$text, " \t/")),
                'offset' => (int)$offset,
                'length' => strlen((string)$text),
                'replacement' => $profile['act_prefix_replacement'],
            ];
        }
    }
    usort($found, static fn(array $a, array $b): int => $a['offset'] <=> $b['offset']);
    return $found;
}

/** A citation with its act prefixes replaced, so the numbers in them are not read as sections. */
function citationWithoutActPrefixes(string $citation, string $jKey = ''): string
{
    $out = '';
    $at = 0;
    foreach (citationActPrefixMatches($citation, $jKey) as $match) {
        if ($match['offset'] < $at) continue;
        $out .= substr($citation, $at, $match['offset'] - $at) . $match['replacement'];
        $at = $match['offset'] + $match['length'];
    }
    return $out . substr($citation, $at);
}

/**
 * A citation as (act, section) pairs: the act each section sits under, where the state's profile
 * names one, and the section with its subsection markers. An act cited without a section
 * ("765 ILCS 160") comes back as a pair with an empty section; sections with no named act, under act ''.
 *
 * @return array<int,array{act:string,section:string}>
 */
function citationParts(string $citation, string $jKey = ''): array
{
    $segments = [['act' => '', 'text' => '']];
    $at = 0;
    foreach (citationActPrefixMatches($citation, $jKey) as $match) {
        if ($match['offset'] < $at) continue;
        $segments[count($segments) - 1]['text'] .= substr($citation, $at, $match['offset'] - $at);
        $segments[] = ['act' => $match['act'], 'text' => ''];
        $at = $match['offset'] + $match['length'];
    }
    $segments[count($segments) - 1]['text'] .= substr($citation, $at);

    $parts = [];
    foreach ($segments as $segment) {
        $sections = citationSectionSignature($segment['text'], $jKey);
        foreach ($sections as $section) $parts[] = ['act' => $segment['act'], 'section' => $section];
        if (!$sections && $segment['act'] !== '') $parts[] = ['act' => $segment['act'], 'section' => ''];
    }
    return $parts;
}

/** Acts a citation names under the state's profile, sorted and unique. */
function citationActs(string $citation, string $jKey = ''): array
{
    $acts = [];
    foreach (citationParts($citation, $jKey) as $part) {
        if ($part['act'] !== '') $acts[$part['act']] = true;
    }
    $acts = array_map('strval', array_keys($acts));
    sort($acts);
    return $acts;
}

/** True when the state (or, with no key, any state) numbers its sections within a chapter. */
function citationIsChapterScoped(string $jKey = ''): bool
{
    foreach (citationApplicableProfiles($jKey) as $profile) {
        if (!empty($profile['chapter_scoped'])) return true;
    }
    return false;
}

/**
 * The chapter and section of each "c. 157B, § 5" (Massachusetts) or "356-B:45" (New Hampshire) in a citation, for a
 * chapter-scoped state; [] elsewhere. `token` is how the state's own pages head the section: "5" or "356-B:45".
 * Each state's pattern names its own code, so the union of states read without a key cannot misread another's cites.
 *
 * @return array<int,array{chapter:string,section:string,token:string}>
 */
function citationChapterSections(string $citation, string $jKey = ''): array
{
    $out = [];
    foreach (citationApplicableProfiles($jKey) as $profile) {
        $scoped = (array)($profile['chapter_scoped'] ?? []);
        if (!$scoped || !preg_match_all(citationProfileDelimited((string)$scoped['citation_pattern']), $citation, $m, PREG_SET_ORDER)) continue;
        foreach ($m as $row) {
            $token = strtr((string)$scoped['token'], ['{chapter}' => $row[1], '{section}' => $row[2]]);
            $out[strtolower($token)] = ['chapter' => (string)$row[1], 'section' => (string)$row[2], 'token' => $token];
        }
    }
    return array_values($out);
}

/** The designation ("M.G.L. c. 157B", "N.H. Rev. Stat. Ann. § 356-B:") an address's chapter gives, or '' when it names none. */
function citationChapterDesignation(string $url, string $jKey): string
{
    $scoped = citationChapterFromUrl($url, $jKey);
    return $scoped ? strtr($scoped['designation'], ['{code}' => $scoped['code'], '{chapter}' => $scoped['chapter']]) : '';
}

/** The code and chapter an address names, for a chapter-scoped state ("M.G.L." and "157B"), or null. */
function citationChapterFromUrl(string $url, string $jKey): ?array
{
    foreach (citationApplicableProfiles($jKey) as $profile) {
        $scoped = (array)($profile['chapter_scoped'] ?? []);
        if (!$scoped || !preg_match(citationProfileDelimited((string)$scoped['url_pattern']), $url, $m)) continue;
        return ['code' => (string)$scoped['code'], 'chapter' => (string)$m[1], 'designation' => (string)$scoped['designation']];
    }
    return null;
}
