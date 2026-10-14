<?php

/**
 * Readable copies: the same section on a page software can read, for a source whose own pages it cannot.
 *
 * A state's official site may refuse automated requests while people read it fine: California's leginfo answered the
 * app with HTTP 403 from 2026-10-13, and 17 California sources linked only there kept their last good readings with
 * nothing to check them against. The same sections were on california.public.law, which the app reads, and seven
 * California sources already listed that copy beside the official link and screened fine.
 *
 * So a source with no readable proven link gets a copy beside its official link, which stays first and remains the page
 * cited. The copy's address is learned from the state's own sources whose copy pages were proven, per publisher and per
 * code ("civil_code_section_5300" for Civ. Code § 5300): the section number is the only part that changes. A built page
 * is added only if it is shown to hold the section (verifyCandidateContainsSection()), and the source is then screened
 * again, so it reads from the copy while the official site refuses the app. Nothing is searched for and nothing is paid
 * for beyond the AI excerpt reader's first read of a new page.
 */

require_once __DIR__ . '/legal_maint.php';
require_once __DIR__ . '/citation_regimes.php';
require_once __DIR__ . '/reader_doctor.php';

/** Days before an address that did not show the section is built and fetched again. */
const READABLE_COPY_RETRY_DAYS = 30;

/**
 * Hosts in a jurisdiction with an open reading problem, with when it opened: their pages say nothing reliable until it is
 * settled, except a page that read correctly after it opened, which shows the site reads again.
 *
 * @return array<string,int> host => opened (unix time)
 */
function readableCopyIncidentHosts(string $jKey, string $layer): array
{
    $hosts = [];
    foreach (readerIncidentsOpen($jKey, $layer) as $incident) {
        $hosts[strtolower((string)($incident['host'] ?? ''))] = (int)(strtotime((string)($incident['opened_at'] ?? '')) ?: 0);
    }
    return $hosts;
}

/**
 * The code a citation is under ("Civ", "Corp"), by the state's citation profile, or by every profile for a state that has
 * none. Only compared between citations of one state, so either reading is consistent.
 */
function readableCopyCodeName(string $citation, string $jKey): string
{
    return citationCodeName($citation, $jKey) ?: citationCodeName($citation);
}

/** Whether one link of a source read correctly, and not only before its site's reading problem began. */
function readableCopyLinkReadsNow(string $url, array $result, array $incidentHosts): bool
{
    if ((string)($result['status'] ?? '') !== 'ok') return false;
    $host = strtolower((string)parse_url($url, PHP_URL_HOST));
    if (!isset($incidentHosts[$host])) return true;
    return (strtotime((string)($result['checked_at'] ?? '')) ?: 0) > $incidentHosts[$host];
}

/**
 * Address patterns for copies, learned from proven pages: [code name][host] => URL with "{section}" where the number was.
 * A page counts as proven when it screened ok and was shown to hold every section its source cites, on a host with no
 * open reading problem. A URL holding the number twice, or not at all (a copy of a neighbouring section), teaches nothing.
 *
 * @return array<string,array<string,string>>
 */
function readableCopyTemplates(string $jKey, array $sources, array $incidentHosts = []): array
{
    $templates = [];
    foreach ($sources as $source) {
        if (!is_array($source) || (string)($source['admission_status'] ?? '') === 'rejected') continue;
        $tokens = citationVerificationTokens((string)($source['citation'] ?? ''));
        if (count($tokens) !== 1) continue;
        $token = (string)$tokens[0];
        $code = readableCopyCodeName((string)($source['citation'] ?? ''), $jKey);
        if ($code === '') continue;
        foreach ((array)($source['link_url_status'] ?? []) as $url => $result) {
            $url = (string)$url;
            $host = strtolower((string)parse_url($url, PHP_URL_HOST));
            if ($host === '' || !readableCopyLinkReadsNow($url, (array)$result, $incidentHosts)) continue;
            if (!sourceUrlHasStoredCitationProof($source, $url, [$token])) continue;
            if (substr_count($url, $token) !== 1) continue;
            $templates[$code][$host] ??= str_replace($token, '{section}', $url);
        }
    }
    return $templates;
}

/**
 * Sources that have no readable proven page: a single-section citation whose every link is unreadable, on a site with an
 * open reading problem, or never shown to hold the section. By index.
 *
 * @return array<int,array>
 */
function readableCopyCandidates(string $jKey, array $sources, array $incidentHosts = []): array
{
    $out = [];
    foreach ($sources as $i => $source) {
        if (!is_array($source) || (string)($source['admission_status'] ?? '') === 'rejected') continue;
        $tokens = citationVerificationTokens((string)($source['citation'] ?? ''));
        if (count($tokens) !== 1) continue;
        $statuses = (array)($source['link_url_status'] ?? []);
        $heldSince = isset($source['link_suspect']) ? (int)(strtotime((string)($source['link_suspect']['at'] ?? '')) ?: PHP_INT_MAX) : 0;
        $readable = false;
        foreach (array_filter(array_map('trim', explode('|', (string)($source['url'] ?? '')))) as $url) {
            // A source held by a reading problem keeps its last good result, read before the problem began, which does not count.
            if (!readableCopyLinkReadsNow($url, (array)($statuses[$url] ?? []), $incidentHosts)) continue;
            if ($heldSince && (strtotime((string)($statuses[$url]['checked_at'] ?? '')) ?: 0) <= $heldSince) continue;
            if (sourceUrlHasStoredCitationProof($source, $url, $tokens) && !in_array($url, array_column(aiExcerptOpenDisputes($source), 'url'), true)) $readable = true;
        }
        if (!$readable) $out[(int)$i] = $source;
    }
    return $out;
}

/**
 * The copy page for one source, built from a learned pattern, or '' when none applies: a pattern for its code giving an
 * address it does not already link, and not one that failed to show the section in the past READABLE_COPY_RETRY_DAYS.
 */
function readableCopyUrlFor(string $jKey, array $source, array $templates, array $incidentHosts = []): string
{
    $tokens = citationVerificationTokens((string)($source['citation'] ?? ''));
    if (count($tokens) !== 1) return '';
    $code = readableCopyCodeName((string)($source['citation'] ?? ''), $jKey);
    $listed = array_filter(array_map('trim', explode('|', (string)($source['url'] ?? ''))));
    $failed = (array)($source['readable_copy_failed'] ?? []);
    $failedRecently = (strtotime((string)($failed['at'] ?? '')) ?: 0) > time() - READABLE_COPY_RETRY_DAYS * 86400;
    foreach ((array)($templates[$code] ?? []) as $host => $template) {
        $url = str_replace('{section}', (string)$tokens[0], $template);
        if ($failedRecently && (string)($failed['url'] ?? '') === $url) continue;
        if (!in_array($url, $listed, true)) return $url;
    }
    return '';
}

/**
 * Adds a readable copy to every source that needs one and can have one, then screens it again. $contains and $screen are
 * injectable for tests.
 *
 * @return array{added:array<int,array{citation:string,url:string,status:string}>,failed:array<int,array{citation:string,url:string,reason:string}>,candidates:int}
 */
function readableCopyAdd(string $jKey, string $layer, bool $apply = true, ?callable $contains = null, ?callable $screen = null): array
{
    $timeout = sourceValidationPolicy()['fetch_timeout_secs'];
    $contains ??= static fn(string $url, string $citation): array => verifyCandidateContainsSection($url, $citation, $timeout);
    $screen ??= static function (array $source) use ($timeout, $jKey, $layer): array {
        applySourceLinkVerdict($source, screenSourceLink($source, $timeout), date('c'), $jKey, $layer);
        return $source;
    };
    $sources = (array)(loadRulesJson($jKey, $layer)['sources'] ?? []);
    $incidentHosts = readableCopyIncidentHosts($jKey, $layer);
    $templates = readableCopyTemplates($jKey, $sources, $incidentHosts);
    $report = ['added' => [], 'failed' => [], 'candidates' => 0];
    foreach (readableCopyCandidates($jKey, $sources, $incidentHosts) as $index => $source) {
        $url = readableCopyUrlFor($jKey, $source, $templates, $incidentHosts);
        if ($url === '') continue;
        $report['candidates']++;
        $citation = (string)($source['citation'] ?? '');
        if (!$apply) {
            $report['added'][] = ['citation' => $citation, 'url' => $url, 'status' => 'not checked (preview)'];
            continue;
        }
        $check = $contains($url, $citation);
        if (empty($check['contains'])) {
            $reason = (string)($check['reason'] ?? 'the page does not show the section');
            $report['failed'][] = ['citation' => $citation, 'url' => $url, 'reason' => $reason];
            // Remembered, so the same address is not fetched on every check, and 'Next step' does not keep offering it.
            updateRulesJson($jKey, $layer, static function (array &$rules) use ($index, $citation, $url, $reason): bool {
                if ((string)($rules['sources'][$index]['citation'] ?? '') !== $citation) return false;
                $rules['sources'][$index]['readable_copy_failed'] = ['url' => $url, 'at' => date('c'), 'reason' => $reason];
                return true;
            });
            continue;
        }
        $before = (string)($source['url'] ?? '');
        $source['url'] = $before . ' | ' . $url;
        $source['readable_copy'] = ['url' => $url, 'added_at' => date('c'), 'reason' => 'The other pages of this source could not be read by the app, so the same section on a page it can read was added; the first page stays the one cited.'];
        $screened = $screen($source);
        $saved = updateRulesJson($jKey, $layer, static function (array &$rules) use ($index, $citation, $before, $screened): bool {
            $current = $rules['sources'][$index] ?? null;
            // Written only to the record it was built for, so a list changed meanwhile is not overwritten.
            if (!is_array($current) || (string)($current['citation'] ?? '') !== $citation || (string)($current['url'] ?? '') !== $before) return false;
            $rules['sources'][$index] = $screened;
            return true;
        });
        if ($saved === false) {
            $report['failed'][] = ['citation' => $citation, 'url' => $url, 'reason' => 'the source changed while its copy was checked; it is tried again next time'];
            continue;
        }
        $report['added'][] = ['citation' => $citation, 'url' => $url, 'status' => (string)($screened['link_status'] ?? '')];
    }
    if ($apply && $report['added']) {
        appendAuditLog('sourceReadableCopyAdded', ['jurisdiction' => $jKey, 'layer' => $layer, 'added' => $report['added'], 'failed' => $report['failed']]);
    }
    return $report;
}

/** How many sources a free, pattern-built readable copy could serve, for the report and 'Next step'. Nothing is fetched. */
function readableCopyOwed(string $jKey, string $layer): int
{
    $sources = (array)(loadRulesJson($jKey, $layer)['sources'] ?? []);
    $incidentHosts = readableCopyIncidentHosts($jKey, $layer);
    $templates = readableCopyTemplates($jKey, $sources, $incidentHosts);
    if (!$templates) return 0;
    $owed = 0;
    foreach (readableCopyCandidates($jKey, $sources, $incidentHosts) as $source) {
        if (readableCopyUrlFor($jKey, $source, $templates, $incidentHosts) !== '') $owed++;
    }
    return $owed;
}
