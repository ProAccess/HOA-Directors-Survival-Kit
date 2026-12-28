<?php

/**
 * Builds a state's advisory_statutes.json, the statute text the Report For Attorney compares with governing documents,
 * from the official sources already verified for that state's Adaptive Topics. Free: it reads web pages and calls no AI.
 *
 *   php docs_factory/utilities/build_statute_checks.php us/va [us/fl ...] | --all   [--write] [--out=FOLDER] [--pages=FOLDER]
 *
 * Only a section shown to be whole is used. A check against part of a statute reports conflicts that the missing part
 * would resolve, so a section that cannot be proven complete is left out and named in `omitted`.
 *
 * The file is written as `draft`, which the app does not offer to anyone. A state is released by hand once
 * advisory_trial.php has measured it. A released file is never replaced.
 */

require_once __DIR__ . '/legal_maint.php';
require_once __DIR__ . '/document_ingest.php';

const STATUTE_CHECK_LABELS = [
    'meetings' => 'Board meetings',
    'architectural' => 'Architectural review',
    'assessments' => 'Assessments, liens and foreclosure',
    'corp_structure' => 'Association structure and governing-document hierarchy',
    'disclosures' => 'Records, annual reports and sale documents',
    'election' => 'Elections and member voting',
    'enforcement' => 'Fines, hearings and dispute resolution',
    'fiduciary' => "Directors' duties and financial controls",
    'reserves' => 'Reserve funds and studies',
    'rules' => 'Operating rules',
];
/** Publishers that print the code word for word. Other sites, however accurate, may summarize it. */
const STATUTE_CHECK_CODE_COPIES = '/(?:^|\.)(?:public\.law|law\.justia\.com|law\.onecle\.com|law\.cornell\.edu)$/';
/** Longer than any one section in use; more than this is a page that was not divided into sections. */
const STATUTE_CHECK_MAX_CHARS = 120000;

/** Why a page cannot be quoted as current law, or ''. Its address is enough to tell. */
function statuteCheckUrlProblem(string $url): string
{
    $host = strtolower((string)parse_url($url, PHP_URL_HOST));
    if (!sourceDiscoveryIsLikelyOfficialHost($host) && !preg_match(STATUTE_CHECK_CODE_COPIES, $host)) return 'its page is not an official or word-for-word copy of the code';
    preg_match_all('/(?<![\d.\-])(?:19|20)\d\d(?!\d)/', (string)parse_url($url, PHP_URL_PATH), $m);
    return $m[0] && max(array_map('intval', $m[0])) < (int)date('Y') - 1 ? 'its page is an older edition of the code' : '';
}

/** The state's own current page for a section, where its address follows from the citation. */
function statuteCheckOfficialUrl(string $jKey, string $citation, string $token): string
{
    if ($jKey === 'us/md' && preg_match('/^\d+[A-Z]?-/', $token)) {
        $article = stripos($citation, 'Corporations') !== false ? 'gca' : (stripos($citation, 'Real Prop') !== false ? 'grp' : '');
        return $article === '' ? '' : "https://mgaleg.maryland.gov/mgawebsite/Laws/StatuteText?article={$article}&section={$token}&enactments=false";
    }
    if ($jKey === 'us/mt' && preg_match('/^(\d+)-(\d+)-(\d+)(\d\d)$/', $token, $m)) {
        [$title, $chapter, $part, $section] = array_map(static fn($n) => sprintf('%03d0', (int)$n), array_slice($m, 1));
        return "https://archive.legmt.gov/bills/mca/title_{$title}/chapter_{$chapter}/part_{$part}/section_{$section}/{$title}-{$chapter}-{$part}-{$section}.html";
    }
    if ($jKey === 'us/hi' && preg_match('/^(514B|421J|414D)-(\d+)$/', $token, $m)) {
        $volume = $m[1] === '514B' ? 'Vol12_Ch0501-0588' : 'Vol08_Ch0401-0429';
        return "https://data.capitol.hawaii.gov/hrscurrent/{$volume}/HRS0{$m[1]}/HRS_0{$m[1]}-" . sprintf('%04d', (int)$m[2]) . '.htm';
    }
    if ($jKey === 'us/de' && preg_match('/^81-([1-4])\d\d$/', $token, $m)) return "https://delcode.delaware.gov/title25/c081/sc0{$m[1]}/index.html";
    if ($jKey === 'us/ct' && preg_match('/^(47-2[0-9]\d|33-1\d{3})[a-z]*$/', $token, $m)) {
        return 'https://www.cga.ct.gov/current/pub/chap_' . ($m[1][0] === '4' ? '828' : '602') . '.htm';
    }
    return '';
}

/** Which association types an act covers, as words found in the profile's association type. [] = all of them. */
function statuteCheckAppliesTo(string $actKey): array
{
    return match (true) {
        str_contains($actKey, 'coop') => ['coop'],
        (bool)preg_match('/condo|horizontal|unit_owner/', $actKey) => ['condo'],
        (bool)preg_match('/^(hoa|poa|legacy_hoa)$|planned_community|community_association|real_estate_development/', $actKey) => ['homeowner'],
        default => [],
    };
}

/** An act that newer law replaced for most associations. Which one governs depends on dates the profile does not hold. */
function statuteCheckIsLegacyAct(string $actKey, array $actKeys): bool
{
    if (str_starts_with($actKey, 'legacy_')) return true;
    return in_array($actKey, ['unit_ownership', 'horizontal_property'], true) && count(array_diff($actKeys, [$actKey])) > 0;
}

/**
 * Each page's text in the forms worth dividing into sections, most faithful first, without the site's own menus and
 * footers: a line found on most of a site's pages is not part of any one section. $folder keeps what was read, so a
 * rerun does not ask the sites again.
 *
 * @param array<int,array{0:string,1:string}> $wanted url and citation
 * @return array<string,string[]> "url|citation" => texts
 */
function statuteCheckPages(array $wanted, string $folder = ''): array
{
    $keep = static function (string $key, callable $read) use ($folder): mixed {
        $file = $folder === '' ? '' : $folder . '/' . sha1($key) . '.json';
        if ($file !== '' && is_file($file)) return json_decode((string)file_get_contents($file), true);
        $value = $read();
        if ($file !== '' && $value) file_put_contents($file, json_encode($value, JSON_INVALID_UTF8_SUBSTITUTE));
        return $value;
    };
    [$pages, $special] = [[], []];
    foreach ($wanted as [$url, $citation]) {
        $address = preg_match('~^https?://statutes\.capitol\.texas\.gov/Docs/(.+)$~i', $url, $m) ? 'https://tcss.legis.texas.gov/resources/' . $m[1] : (string)strtok($url, '#');
        $pages[$url] ??= $keep($address, static function () use ($address): array {
            throttleHostRequest((string)parse_url($address, PHP_URL_HOST));
            $document = fetchUrlDocument($address, 40);
            $html = (string)($document['html'] ?? '');
            return array_values(array_filter([(string)($document['text'] ?? ''), $html === '' ? '' : documentIngestBlockText($html)],
                static fn($text) => trim($text) !== ''));
        });
        $special["{$url}|{$citation}"] = (string)$keep("special|{$url}|{$citation}", static fn() => fetchSpecializedSourceContent($url, $citation));
    }
    [$onPages, $pageCount, $counted] = [[], [], []];
    $lineKey = static fn(string $line): string => (string)preg_replace('/\s+/u', ' ', trim($line));
    foreach ($pages as $url => $texts) {
        if (!$texts) continue;
        $host = (string)parse_url($url, PHP_URL_HOST);
        if (isset($counted[$sum = sha1(implode("\n", $texts))])) continue; // The same page under another address.
        $counted[$sum] = true;
        $pageCount[$host] = ($pageCount[$host] ?? 0) + 1;
        $lines = array_unique(array_map($lineKey, array_merge(...array_map(static fn($t) => preg_split('/\R/u', $t) ?: [], $texts))));
        foreach ($lines as $line) if ($line !== '') $onPages[$host][$line] = ($onPages[$host][$line] ?? 0) + 1;
    }
    $clean = [];
    foreach ($wanted as [$url, $citation]) {
        $host = (string)parse_url($url, PHP_URL_HOST);
        $common = static fn(string $line): bool => !preg_match('/^\W*\(?\w{1,4}[.)]\W*$/u', trim($line)) && ($pageCount[$host] ?? 0) >= 6 && ($onPages[$host][$lineKey($line)] ?? 0) > $pageCount[$host] / 2;
        $texts = array_map(static fn($text) => implode("\n", array_filter(preg_split('/\R/u', $text) ?: [], static fn($line) => !$common($line))), $pages[$url]);
        $clean["{$url}|{$citation}"] = array_values(array_filter([...$texts, $special["{$url}|{$citation}"]]));
    }
    return $clean;
}

/**
 * One section's whole text, from its heading to the next section's heading, or to the end of a page that holds only it.
 *
 * @return array{text:string,problem:string}
 */
function statuteCheckSection(string $jKey, string $pageText, string $token): array
{
    $lines = preg_split('/\R/u', $pageText) ?: [];
    $headings = [];
    // Numbers of this section's own form ("356-B:45", "27-30-130") also mark headings; one that is only digits ("13") needs the word "Section".
    $form = (string)preg_replace(['/\d+/', '/(?<!\\\\)[a-z]+/i'], ['\d+', '[A-Za-z]+'], preg_quote((string)preg_replace('/(?<=\d)-?[a-z]$/i', '', $token), '/'));
    $form = strtr($form, ['\[A-Za-z]+' => '\d+']);
    $label = ctype_digit($token) ? 'Sec(?:tion|\.)\s*' : '(?:[A-Z][A-Za-z.§\s]{0,14}|§+\s*)?(?:\d+[A-Z]?:)?';
    $own = '/^' . $label . preg_quote($token, '/') . '(?![\w\-]|[.:]\d)/iu';
    $other = '/^' . $label . '(' . $form . ')(?:[A-Za-z]|-[a-z]\b)?[.:]?\s+(?:[A-Z“"(]|$)/u';
    foreach ($lines as $i => $line) {
        $line = trim($line);
        if (preg_match('/^Sec(?:tion)?\.?\s*\d{1,4}[a-z]?\.?$/i', $line) && preg_match('/\d[.\-]\d/', $token)) continue; // Michigan's number within the act
        $found = preg_match($own, $line) ? $token : (sectionHeadingTokenAt($line, $jKey) ?: (preg_match($other, $line, $m) ? $m[1] : ''));
        if ($found !== '') $headings[] = [$i, strtolower($found), documentIngestHeadingVersion($line)];
    }
    $best = ['text' => '', 'problem' => 'its heading was not found on the page'];
    foreach ($headings as $n => [$start, $found, $version]) {
        if ($found !== strtolower($token) || in_array($version, ['future', 'expired'], true)) continue;
        $end = count($lines);
        foreach (array_slice($headings, $n + 1) as [$line, $next, $nextVersion]) {
            if ($next !== $found || $nextVersion !== '') {
                $end = $line;
                break;
            }
        }
        // Pages repeat a section's name above it; the last one before any law is the heading, unless it is only a number.
        foreach (array_slice($headings, $n + 1) as [$line, $next]) {
            if ($line >= $end || $next !== $found || preg_match('/\b(?:shall|may|must|means)\b/i', implode(' ', array_slice($lines, $start, $line - $start)))) break;
            if (preg_match('/' . preg_quote($token, '/') . '[.:]?\s+[A-Z]/i', trim($lines[$line]))) $start = $line;
        }
        $text = statuteCheckTrim((string)preg_replace('/\s+/u', ' ', implode(' ', array_slice($lines, $start, $end - $start))));
        if (mb_strlen($text) > mb_strlen($best['text'])) $best = ['text' => $text, 'problem' => statuteCheckProblem($text)];
    }
    return $best;
}

/** The law alone: publishers follow a finished section with its history, cross-references and page links. */
function statuteCheckTrim(string $text): string
{
    $after = 'H(?:istory|ISTORY):|Cross References?\b|(?:Amended|Enacted|Renumbered(?: and Amended)?|Repealed and Re-enacted) by Chapter \d|Effective: [A-Z][a-z]+ \d|\d+ Del\. Laws, c\.'
        . '|\d+c\d+[a-z]?[vs]\b|Effect of Amendment|\[Previous\]|Return to (?:the )?Table|Legislative Hotline|Disclaimer:|Page \d+(?: of \d+)?$|(?:Sub|SUB)?(?:ARTICLE|CHAPTER|PART|article) [A-Z\d]+ [A-Z]';
    return trim((string)preg_replace('/(?<=[.)\]”"])\s*(?:' . $after . ').*$/su', '', trim((string)preg_replace('/(?<=\pL)\x{FFFD}(?=\pL)/u', '’', $text))));
}

/** Why a section's text cannot be shown to be whole, or ''. */
function statuteCheckProblem(string $text): string
{
    if (str_word_count($text) < 25 || !preg_match('/\b(?:shall|may|must|means?|is|are|has|have)\b/i', $text)) return 'only a heading was read';
    if (preg_match('/\b(?:effective|expires?|repealed effective|operative) (?:until|on|through)? ?((?:January|July) 1, 20\d\d)/i', mb_substr($text, 0, 400), $m)
        && strtotime($m[1]) > time() && strtotime($m[1]) < time() + 60 * 86400) return "this version ends {$m[1]}";
    if (preg_match('/privacy (?:policy|statement)|all rights reserved|javascript|toggle navigation|learning center|log ?in\b/i', $text)) return 'the page\'s menus could not be separated from the law';
    if (mb_strlen($text) > STATUTE_CHECK_MAX_CHARS) return 'the page was not divided into sections';
    if (!preg_match('/[.)\]”"\d]$/u', $text)) return 'the text stops in the middle of a sentence';
    // Its own subdivisions must run in order without a gap: (a), (b), (d) means (c) was lost. Those of other sections are set aside first.
    $own = (string)preg_replace('/(?:\d[\w.:\-]*(?<![.:])|\b(?:sub)?(?:section|division|paragraph|clause)s?)\s*(?:\(\w+\)(?:\s*(?:,|and|or|to|through)\s*)?)+/iu', ' ', $text);
    foreach (['/(?<![\w§.\-])\(([a-z])\)\s*(?=[A-Z“"\[(])/u' => 'a', '/(?<![\w§.\-])\(([1-9]\d?)\)\s*(?=[A-Z“"\[(])/u' => '1'] as $pattern => $first) {
        preg_match_all($pattern, $own, $m);
        $seen = array_unique($m[1]);
        if (count($seen) < 2) continue;
        if (!in_array($first, $seen, true)) return "it has a subdivision ({$seen[array_key_last($seen)]}) but no ({$first})";
        $values = array_map(static fn($v) => ctype_digit($v) ? (int)$v : ord($v), $seen);
        sort($values);
        foreach ($values as $k => $value) {
            if ($k && $value - $values[$k - 1] > 1 && $value < ord('i')) return 'a subdivision is missing before (' . (ctype_digit($first) ? $value : chr($value)) . ')';
        }
    }
    // "Except as provided by Subsection (c)" in a text that has no (c).
    if (preg_match_all('/\bsub(?:section|division)s?\s+\(([a-z]|\d)\)(?!\s*(?:\([^)]*\)\s*)*of\s+(?:Section|§|section|s\.))/iu', $text, $m)) {
        foreach (array_unique(array_map('strtolower', $m[1])) as $named) {
            if (!preg_match('/(?<!section |sections |division |divisions |paragraph )\(' . $named . '\)/iu', $text)) return "it refers to its own subdivision ({$named}), which is missing";
        }
    }
    return '';
}

/** @return array{law:array,omitted:array} */
function buildStatuteCheck(string $jKey, string $folder = ''): array
{
    $sources = array_filter((array)(loadRulesJson($jKey, 'system')['sources'] ?? []), static fn($s) => is_array($s)
        && ($s['admission_status'] ?? '') === 'admitted' && empty($s['folded_into']));
    $entry = loadRegimeRegistry()['jurisdictions'][$jKey] ?? [];
    $actKeys = array_column((array)($entry['regimes'] ?? []), 'key');
    [$sections, $omitted] = [[], []];
    $urls = static function (array $source) use ($jKey): array {
        $citation = normalizeSourceCitation((string)$source['citation']);
        $official = array_map(static fn($token) => statuteCheckOfficialUrl($jKey, $citation, $token), citationVerificationTokens($citation));
        return array_unique(array_filter(array_merge($official, array_map('trim', explode('|', (string)$source['url'])))));
    };
    $wanted = [];
    foreach ($sources as $source) foreach ($urls($source) as $url) if (statuteCheckUrlProblem($url) === '') $wanted[] = [$url, normalizeSourceCitation((string)$source['citation'])];
    $pages = statuteCheckPages($wanted, $folder);
    foreach ($sources as $source) {
        $citation = normalizeSourceCitation((string)$source['citation']);
        $acts = matchDeclaredRegimes($jKey, $citation);
        foreach (citationVerificationTokens($citation) as $token) {
            $act = (string)($acts[0] ?? '');
            $id = $act . '|' . strtolower($token);
            $topics = array_count_values(array_map(static fn($t) => explode('/', (string)$t)[0], (array)($source['topic_keys'] ?? [])));
            if (isset($sections[$id])) {
                foreach ($topics as $topic => $count) $sections[$id]['topics'][$topic] = ($sections[$id]['topics'][$topic] ?? 0) + $count;
                continue;
            }
            $label = trim((string)preg_replace('/\s*\(.*$|\s+—.*$/u', '', $citation));
            if ($act !== '' && statuteCheckIsLegacyAct($act, $actKeys)) {
                $omitted[$id] = ['citation' => $label, 'reason' => 'an older act; whether it applies depends on when the community was created'];
                continue;
            }
            $read = ['text' => '', 'problem' => 'no page could be read'];
            $from = '';
            foreach ($urls($source) as $url) {
                if (($unusable = statuteCheckUrlProblem($url)) !== '') {
                    if ($read['text'] === '') $read['problem'] = $unusable;
                    continue;
                }
                foreach ($pages["{$url}|{$citation}"] as $text) {
                    $try = statuteCheckSection($jKey, $text, $token);
                    if ($try['text'] === '' && $read['text'] !== '') continue;
                    if ($read['text'] === '' || ($read['problem'] !== '' && $try['problem'] === '')) [$read, $from] = [$try, $url];
                    if ($read['problem'] === '') break 2;
                }
            }
            if ($read['problem'] !== '') {
                $omitted[$id] = ['citation' => $label, 'reason' => $read['problem']];
                continue;
            }
            unset($omitted[$id]);
            $sections[$id] = ['topics' => $topics, 'section' => array_filter([
                'citation' => $label,
                'source_url' => $from,
                'source_checked' => date('Y-m-d'),
                'applies_to' => statuteCheckAppliesTo($act),
                'text' => $read['text'],
            ])];
        }
    }
    $groups = [];
    foreach ($sections as $found) {
        arsort($found['topics']);
        $topic = (string)array_key_first($found['topics']);
        if (!isset(STATUTE_CHECK_LABELS[$topic])) continue;
        $groups[$topic]['label'] = STATUTE_CHECK_LABELS[$topic];
        $groups[$topic]['sections'][] = $found['section'];
    }
    return ['law' => ['jurisdiction' => $jKey, 'status' => 'draft', 'groups' => array_intersect_key(array_replace(STATUTE_CHECK_LABELS, $groups), $groups)],
        'omitted' => array_values($omitted)];
}

if (PHP_SAPI !== 'cli' || realpath($argv[0] ?? '') !== __FILE__) return;

$states = preg_grep('~^us/[a-z]{2}$~D', $argv) ?: [];
if (in_array('--all', $argv, true)) {
    $states = array_map(static fn($path) => 'us/' . basename(dirname($path)), glob(systemBase() . '/jurisdictions/us/??/rules.json') ?: []);
}
if (!$states) {
    fwrite(STDERR, "Name one or more states, such as us/va, or --all.\n");
    exit(2);
}
[$out, $folder] = ['', ''];
foreach ($argv as $arg) {
    if (str_starts_with($arg, '--out=')) $out = rtrim(substr($arg, 6), '/');
    if (str_starts_with($arg, '--pages=')) $folder = rtrim(substr($arg, 8), '/');
}
foreach ($states as $jKey) {
    $path = systemBase() . "/jurisdictions/{$jKey}/advisory_statutes.json";
    $released = is_file($path) && (json_decode((string)file_get_contents($path), true)['status'] ?? '') === 'released';
    if ($released) {
        echo "{$jKey}: already released; not rebuilt.\n";
        continue;
    }
    ['law' => $law, 'omitted' => $omitted] = buildStatuteCheck($jKey, $folder);
    $count = array_sum(array_map(static fn($g) => count($g['sections']), $law['groups']));
    printf("%s: %d whole sections in %d groups, %d left out, %d characters\n", $jKey, $count, count($law['groups']), count($omitted),
        array_sum(array_map(static fn($g) => array_sum(array_map(static fn($s) => mb_strlen($s['text']), $g['sections'])), $law['groups'])));
    foreach ($omitted as $row) echo "    left out: {$row['citation']}: {$row['reason']}\n";
    $target = $out !== '' ? $out . '/' . str_replace('/', '_', $jKey) . '.json' : (in_array('--write', $argv, true) ? $path : '');
    if ($target !== '' && $count) {
        file_put_contents($target, json_encode($law + ['omitted' => $omitted], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n");
    }
}
