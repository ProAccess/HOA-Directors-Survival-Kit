<?php

/**
 * Site reading rules — data, not code, that tells the reader how to get a section's text from one site.
 *
 * Why: every site-specific reader so far (Alabama's GraphQL service, Alaska's print call, Texas's resource host,
 * public.law's sidebar) is PHP, so when a site changes only a programmer can repair it. A rule expresses the same
 * knowledge as data a fixed interpreter applies: where to fetch (GET/POST, a URL and body built from the cited
 * section), where the text is in the answer (a JSON path, or an XPath in a page), and which lines to ignore. The
 * Reader Doctor's AI may propose a rule; it can never run code, only fill in these fields, and a rule is used only
 * after it has proved itself on live pages and a person has approved it (status 'active').
 *
 * An active rule is tried before the built-in readers, so it can route around one that broke.
 *
 * Schema (site_rules.json → rules → id → rule):
 *   id, jurisdiction, host, path_prefix | url_pattern, status (proposed|proven|active|disabled|suspended),
 *   per_section (bool: the answer holds one section, fetched per cited section),
 *   fetch: { method: GET|POST, url: template, headers: {name: value}, body_json: object (templated leaves),
 *            response: json|html },
 *   json: { content: dot.path, title: dot.path },             (response json)
 *   extract: { xpath: string, ignore_lines: [regex, …] },      (response html; ignore_lines for both)
 *   note, created_at, created_by, proof, history.
 * Templates may use {section}, {section_url} (URL-encoded), {url} (the source's own URL, encoded), and
 * {query.NAME} (a query parameter of the source's URL).
 */

const SITE_RULE_STATUSES = ['proposed', 'proven', 'active', 'disabled', 'suspended'];
const SITE_RULE_HEADER_ALLOWLIST = ['content-type', 'accept', 'accept-language', 'x-requested-with'];
const SITE_RULE_MAX_RESPONSE_BYTES = 4000000;
const SITE_RULE_MAX_PATTERN_LENGTH = 300;

/** Where rules are kept. Tests point it elsewhere with siteRulesPath($path). */
function siteRulesPath(?string $override = null): string
{
    static $path = null;
    if ($override !== null) {
        $path = $override;
        siteRulesGeneration(true);
    }
    return $path ?? (systemBase() . '/site_rules.json');
}

/**
 * A counter that changes whenever the rules in force change in this process (a save, a trial). Readers that cache
 * fetched text key their caches on it, so a rule under trial is never answered from text read without it.
 */
function siteRulesGeneration(bool $bump = false): int
{
    static $generation = 0;
    if ($bump) $generation++;
    return $generation;
}

/** Every rule, keyed by id. */
function siteRulesLoad(): array
{
    $raw = @file_get_contents(siteRulesPath());
    $data = is_string($raw) ? json_decode($raw, true) : null;
    return is_array($data['rules'] ?? null) ? $data['rules'] : [];
}

/** Loads, lets $mutate change the rules, and saves under one lock. Returns $mutate's result. */
function siteRulesUpdate(callable $mutate): mixed
{
    $path = siteRulesPath();
    $dir = dirname($path);
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    $lock = @fopen(legalDataLockPath($path), 'c');
    if ($lock) flock($lock, LOCK_EX);
    try {
        $rules = siteRulesLoad();
        $result = $mutate($rules);
        if ($result !== false) {
            $tmp = $path . '.tmp' . getmypid();
            if (@file_put_contents($tmp, json_encode(['rules' => $rules], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) !== false) {
                if (!@rename($tmp, $path)) @unlink($tmp);
            }
            siteRulesGeneration(true);
        }
        return $result;
    } finally {
        if ($lock) {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}

/**
 * A rule being proved, used in place of the stored ones while set. Passing null ends the trial.
 * The proof gate sets it, runs the ordinary page check, then clears it.
 */
function siteRuleTrial(?array $rule = null, bool $set = false): ?array
{
    static $trial = null;
    if ($set) {
        $trial = $rule;
        siteRulesGeneration(true);
    }
    return $trial;
}

/** The rule in force for $url: a rule under trial first, else the first active stored rule that matches. */
function siteRuleFor(string $url): ?array
{
    $trial = siteRuleTrial();
    if ($trial !== null) return siteRuleMatchesUrl($trial, $url) ? $trial : null;
    foreach (siteRulesLoad() as $rule) {
        if (is_array($rule) && (string)($rule['status'] ?? '') === 'active' && siteRuleMatchesUrl($rule, $url)) return $rule;
    }
    return null;
}

function siteRuleMatchesUrl(array $rule, string $url): bool
{
    $parsed = parse_url(trim($url));
    if (!is_array($parsed)) return false;
    $host = strtolower((string)($parsed['host'] ?? ''));
    if ($host === '' || $host !== strtolower((string)($rule['host'] ?? ''))) return false;
    $pattern = (string)($rule['url_pattern'] ?? '');
    if ($pattern !== '') return siteRuleSafeMatch($pattern, trim($url)) === 1;
    $prefix = rtrim((string)($rule['path_prefix'] ?? ''), '/');
    $path = rtrim((string)($parsed['path'] ?? ''), '/');
    return $prefix === '' || str_starts_with($path . '/', $prefix . '/');
}

/** preg_match with a delimiter added, a low backtracking budget, and errors read as "no match". */
function siteRuleSafeMatch(string $pattern, string $subject, ?array &$m = null): int
{
    $previous = ini_get('pcre.backtrack_limit');
    ini_set('pcre.backtrack_limit', '100000');
    try {
        $result = @preg_match('~' . str_replace('~', '\~', $pattern) . '~u', $subject, $m);
    } finally {
        ini_set('pcre.backtrack_limit', (string)$previous);
    }
    return $result === 1 ? 1 : 0;
}

/**
 * The base domain a rule may fetch from: the last two labels (texas.gov), or four under a US state zone
 * (legislature.state.al.us), or three under a two-letter second level (gov.uk style).
 */
function siteRuleBaseDomain(string $host): string
{
    $labels = explode('.', strtolower($host));
    $n = count($labels);
    if ($n >= 4 && $labels[$n - 1] === 'us' && $labels[$n - 3] === 'state') return implode('.', array_slice($labels, -4));
    if ($n >= 3 && strlen($labels[$n - 1]) === 2 && strlen($labels[$n - 2]) <= 3) return implode('.', array_slice($labels, -3));
    return implode('.', array_slice($labels, -2));
}

/** True when $host may be fetched for a rule on $ruleHost: the same site family, on a public address. */
function siteRuleFetchHostAllowed(string $host, string $ruleHost, bool $resolve = true): bool
{
    $host = strtolower($host);
    $base = siteRuleBaseDomain($ruleHost);
    if ($host === '' || ($host !== $base && !str_ends_with($host, '.' . $base))) return false;
    if (filter_var($host, FILTER_VALIDATE_IP)) return false;
    if (!$resolve) return true;
    $ips = @gethostbynamel($host) ?: [];
    if (!$ips) return false;
    foreach ($ips as $ip) {
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) return false;
    }
    return true;
}

/**
 * Checks a rule's shape and limits. Returns a list of problems; empty means it may be stored and tried.
 * Network checks (address resolution) are left to fetch time.
 */
function siteRuleValidate(array $rule): array
{
    $problems = [];
    $host = strtolower(trim((string)($rule['host'] ?? '')));
    if ($host === '' || !preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/', $host)) $problems[] = 'host must be a plain host name';
    if (!in_array((string)($rule['status'] ?? 'proposed'), SITE_RULE_STATUSES, true)) $problems[] = 'unknown status';
    foreach (['url_pattern'] as $field) {
        $p = (string)($rule[$field] ?? '');
        if ($p !== '' && (strlen($p) > SITE_RULE_MAX_PATTERN_LENGTH || @preg_match('~' . str_replace('~', '\~', $p) . '~u', '') === false)) $problems[] = $field . ' is not a valid pattern';
    }
    $fetch = (array)($rule['fetch'] ?? []);
    $method = strtoupper((string)($fetch['method'] ?? 'GET'));
    if (!in_array($method, ['GET', 'POST'], true)) $problems[] = 'fetch.method must be GET or POST';
    $response = (string)($fetch['response'] ?? 'html');
    if (!in_array($response, ['json', 'html'], true)) $problems[] = 'fetch.response must be json or html';
    $urlTemplate = (string)($fetch['url'] ?? '{url_raw}');
    if ($urlTemplate !== '{url_raw}') {
        $probe = siteRuleFillTemplate($urlTemplate, ['section' => '1-1', 'url' => 'https://' . $host . '/', 'query' => []], true);
        $probeHost = strtolower((string)(parse_url($probe, PHP_URL_HOST) ?: ''));
        if (!preg_match('~^https?://~i', $probe) || !siteRuleFetchHostAllowed($probeHost, $host, false)) $problems[] = 'fetch.url must be on the same site as the rule (' . siteRuleBaseDomain($host) . ')';
    }
    foreach (array_keys((array)($fetch['headers'] ?? [])) as $name) {
        if (!in_array(strtolower((string)$name), SITE_RULE_HEADER_ALLOWLIST, true)) $problems[] = 'header ' . $name . ' is not allowed';
    }
    if ($response === 'json' && trim((string)($rule['json']['content'] ?? '')) === '') $problems[] = 'json.content path is required for a json response';
    foreach (['content', 'title'] as $k) {
        $p = (string)($rule['json'][$k] ?? '');
        if ($p !== '' && !preg_match('/^[A-Za-z0-9_]+(?:\.[A-Za-z0-9_]+){0,12}$/', $p)) $problems[] = 'json.' . $k . ' must be a dot path';
    }
    $xpath = (string)($rule['extract']['xpath'] ?? '');
    if (strlen($xpath) > SITE_RULE_MAX_PATTERN_LENGTH) $problems[] = 'extract.xpath is too long';
    foreach ((array)($rule['extract']['ignore_lines'] ?? []) as $p) {
        if (!is_string($p) || strlen($p) > SITE_RULE_MAX_PATTERN_LENGTH || @preg_match('~' . str_replace('~', '\~', $p) . '~u', '') === false) $problems[] = 'extract.ignore_lines holds an invalid pattern';
    }
    if (count((array)($rule['extract']['ignore_lines'] ?? [])) > 10) $problems[] = 'at most 10 ignore_lines';
    return $problems;
}

/** Fills a template's placeholders. $encode URL-encodes the values (for URLs); JSON bodies take them raw. */
function siteRuleFillTemplate(string $template, array $vars, bool $encode): string
{
    $section = (string)($vars['section'] ?? '');
    $url = (string)($vars['url'] ?? '');
    $map = [
        '{section}' => $encode ? rawurlencode($section) : $section,
        '{section_url}' => rawurlencode($section),
        '{url}' => $encode ? rawurlencode($url) : $url,
        '{url_raw}' => $url,
    ];
    $out = strtr($template, $map);
    return (string)preg_replace_callback('/\{query\.([A-Za-z0-9_\-]+)\}/', static function ($m) use ($vars, $encode) {
        $v = (string)(((array)($vars['query'] ?? []))[$m[1]] ?? '');
        return $encode ? rawurlencode($v) : $v;
    }, $out);
}

/** Walks a decoded JSON value by a dot path ("data.items.0.content"). */
function siteRuleJsonPath(mixed $value, string $path): mixed
{
    foreach (explode('.', $path) as $key) {
        if (is_array($value) && array_key_exists($key, $value)) {
            $value = $value[$key];
        } elseif (is_array($value) && ctype_digit($key) && array_key_exists((int)$key, $value)) {
            $value = $value[(int)$key];
        } else {
            return null;
        }
    }
    return $value;
}

/** Plain text from an HTML fragment, one line per block element. */
function siteRuleHtmlToText(string $html): string
{
    $text = strip_tags((string)preg_replace('#</(?:p|div|li|h[1-6]|tr|section|article)>|<br\s*/?>#i', "\n", $html));
    $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = normalizeLegalTextWhitespace($text);
    $text = (string)preg_replace('/[ \t]+/', ' ', $text);
    return trim((string)preg_replace('/\s*\n\s*/', "\n", $text));
}

/** Removes the lines a rule says to ignore. */
function siteRuleDropIgnoredLines(string $text, array $patterns): string
{
    if (!$patterns) return $text;
    $kept = [];
    foreach (explode("\n", $text) as $line) {
        $drop = false;
        foreach ($patterns as $p) {
            if (is_string($p) && siteRuleSafeMatch($p, trim($line)) === 1) {
                $drop = true;
                break;
            }
        }
        if (!$drop) $kept[] = $line;
    }
    return implode("\n", $kept);
}

/**
 * Performs a rule's request. Returns ['ok', 'status', 'body', 'error']. Every request is checked against the rule's
 * site family and refused for private addresses; redirects are not followed, so a redirect cannot leave the site.
 */
function siteRuleRequest(array $rule, string $url, string $method, array $headers, ?string $body): array
{
    $host = strtolower((string)(parse_url($url, PHP_URL_HOST) ?: ''));
    if (!preg_match('~^https?://~i', $url) || !siteRuleFetchHostAllowed($host, (string)($rule['host'] ?? ''))) {
        return ['ok' => false, 'status' => 0, 'body' => '', 'error' => 'address not allowed for this rule'];
    }
    throttleHostRequest($host);
    $ch = curl_init($url);
    if ($ch === false) return ['ok' => false, 'status' => 0, 'body' => '', 'error' => 'could not start request'];
    $lines = ['User-Agent: HOA-Directors-Survival-Kit/1.0'];
    foreach ($headers as $name => $value) {
        if (in_array(strtolower((string)$name), SITE_RULE_HEADER_ALLOWLIST, true)) $lines[] = $name . ': ' . str_replace(["\r", "\n"], '', (string)$value);
    }
    $received = '';
    curl_setopt_array($ch, [
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_ENCODING => '',
        CURLOPT_HTTPHEADER => $lines,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
        CURLOPT_WRITEFUNCTION => static function ($ch, string $chunk) use (&$received): int {
            $received .= $chunk;
            return strlen($received) > SITE_RULE_MAX_RESPONSE_BYTES ? 0 : strlen($chunk);
        },
    ]);
    $bundle = tlsChainBundleForUrl($url);
    if ($bundle !== '') curl_setopt($ch, CURLOPT_CAINFO, $bundle);
    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, (string)$body);
    }
    curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_errno($ch) ? curl_error($ch) : '';
    curl_close($ch);
    return ['ok' => $status >= 200 && $status < 300 && $received !== '', 'status' => $status, 'body' => $received, 'error' => $error];
}

/**
 * The cited section's text by $rule for a source at $url, or '' when the rule yields none. Never throws.
 * $citation may be a full citation or "§ N" for one section of it.
 */
function siteRuleFetchText(array $rule, string $url, string $citation): string
{
    if (siteRuleValidate($rule)) return '';
    $section = sourceExtractPrimarySectionToken($citation);
    if ($section === '' && !empty($rule['per_section'])) return '';
    parse_str((string)(parse_url($url, PHP_URL_QUERY) ?: ''), $query);
    $vars = ['section' => $section, 'url' => $url, 'query' => $query];

    $fetch = (array)($rule['fetch'] ?? []);
    $method = strtoupper((string)($fetch['method'] ?? 'GET'));
    $target = siteRuleFillTemplate((string)($fetch['url'] ?? '{url_raw}'), $vars, true);
    $body = null;
    if ($method === 'POST' && isset($fetch['body_json'])) {
        $fill = static function ($v) use (&$fill, $vars) {
            if (is_array($v)) return array_map($fill, $v);
            return is_string($v) ? siteRuleFillTemplate($v, $vars, false) : $v;
        };
        $body = json_encode($fill($fetch['body_json']), JSON_UNESCAPED_SLASHES);
    }
    $answer = siteRuleRequest($rule, $target, $method, (array)($fetch['headers'] ?? []), $body);
    if (!$answer['ok']) return '';
    return siteRuleTextFromAnswer($rule, $answer['body'], $citation);
}

/** The cited section's text from a rule's answer body (JSON or a page), or ''. Separate from the request so it can be tested offline. */
function siteRuleTextFromAnswer(array $rule, string $body, string $citation): string
{
    $section = sourceExtractPrimarySectionToken($citation);
    $ignore = (array)($rule['extract']['ignore_lines'] ?? []);
    if ((string)($rule['fetch']['response'] ?? 'html') === 'json') {
        $decoded = json_decode($body, true);
        $content = siteRuleJsonPath($decoded, (string)($rule['json']['content'] ?? ''));
        if (!is_string($content) || trim($content) === '') return '';
        $text = siteRuleDropIgnoredLines(siteRuleHtmlToText($content), $ignore);
        $titlePath = (string)($rule['json']['title'] ?? '');
        $title = $titlePath !== '' ? siteRuleJsonPath($decoded, $titlePath) : null;
        return trim((is_string($title) && trim($title) !== '' ? trim($title) . "\n" : '') . $text);
    }

    // A page: the selected part (or all of it), ignored lines dropped, then cut to the cited section the usual way.
    $html = $body;
    $xpath = (string)($rule['extract']['xpath'] ?? '');
    if ($xpath !== '' && class_exists('DOMDocument')) {
        $previous = libxml_use_internal_errors(true);
        $doc = new DOMDocument();
        $loaded = $doc->loadHTML('<meta http-equiv="Content-Type" content="text/html; charset=utf-8">' . $html, LIBXML_NOWARNING | LIBXML_NOERROR);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if (!$loaded) return '';
        $nodes = @(new DOMXPath($doc))->query($xpath);
        if (!$nodes || !$nodes->length) return '';
        $html = '';
        foreach ($nodes as $node) $html .= $doc->saveHTML($node) . "\n";
    }
    $text = siteRuleDropIgnoredLines(siteRuleHtmlToText($html), $ignore);
    if ($section === '') return $text;
    $found = [];
    $excerpts = extractCitedSectionExcerpts('', $text, citationVerificationTokens($citation) ?: [$section], 6000, $found);
    return trim(implode("\n\n", $excerpts));
}
