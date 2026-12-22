<?php

require_once __DIR__ . '/utilities/request_context.php';
initializeHoaRequestContext();

$site_name = "Directors' Survival Kit"; // Name of site
define('OUR_AUTHOR_ID', '1');  // Our own author ID for published templates
$service_email = "service@hoakit.org"; // Service email
$noreply_email = "no-reply@hoakit.org"; // No reply email
$contact_attachment_max_bytes = 6000000; // Combined unencoded contact attachments (6 MB).
$contact_attachment_max_files = 4;
$admin_email = "service@hoakit.org"; // Legacy contact/admin email (no longer used for role authorization).

// Site globals used to set up the site and provide security.
$app_version = "1.0.0"; // Version of the site
$debug = false;   // Detailed technical debugging (Developer Mode)
$verbose = false; // User-friendly status messages

// Compose injects production settings; Apache must not read the root-owned .env.
// Local installations without an injected production environment still load it.
if (getenv('APP_ENV') !== 'production' && file_exists(__DIR__ . '/../.env')) {
    if (!is_readable(__DIR__ . '/../.env')) {
        throw new RuntimeException('Local environment configuration is not readable.');
    }
    $usesMampMysqlSocket = file_exists('/Applications/MAMP/tmp/mysql/mysql.sock');
    $lines = file(__DIR__ . '/../.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        throw new RuntimeException('Could not read local environment configuration.');
    }
    foreach ($lines as $line) {
        if (strpos(trim($line), '#') === 0) continue;  // Skip comments
        if (strpos($line, '=') === false) continue;
        [$key, $val] = explode('=', $line, 2);
        $key = trim($key);
        $val = trim($val);
        if ($usesMampMysqlSocket && str_starts_with($key, 'DB_')) continue;
        if ($key && !getenv($key)) {
            putenv("$key=$val");
        }
    }
}

// Set default timezone for application logging and report generation (defaults to America/Los_Angeles, env-overridable via APP_TIMEZONE or TZ).
$default_timezone = trim((string)(getenv('APP_TIMEZONE') ?: getenv('TZ') ?: 'America/Los_Angeles'));
if ($default_timezone !== '') {
    date_default_timezone_set($default_timezone);
}

// R refuses to run Pandoc without HOME, and Debian's Apache start-up script (envvars)
// unsets it, so web requests on the server have none. Programs PHP runs inherit this.
if ((string)getenv('HOME') === '') {
    putenv('HOME=' . sys_get_temp_dir());
}

// On macOS, rsvg-convert's text library (Pango) asks the CoreText font service by default.
// MAMP's Apache is launched as root outside the login session and gets only system fonts
// from that service, so every cover font in /Library/Fonts silently became Helvetica.
// The fontconfig backend reads the font files directly, as the Linux server does.
if (PHP_OS_FAMILY === 'Darwin' && (string)getenv('PANGOCAIRO_BACKEND') === '') {
    putenv('PANGOCAIRO_BACKEND=fc');
}

// --- External binary paths (env-overridable for production/Docker; MAMP/Homebrew paths as fallback) ---
// Resolution order: explicit env var -> PATH -> known install locations.
// Set R_BIN/PANDOC_BIN/RSVG_BIN/GS_BIN/PDFTOPPM_BIN/PHP_CLI_BIN in .env to override on hosts where none of this applies.
function findExternalBinaryOnPath(string $binaryName): string
{
    $path = getenv('PATH');
    if ($path === false) {
        return '';
    }
    foreach (explode(PATH_SEPARATOR, $path) as $directory) {
        $candidate = ($directory === '' ? '.' : $directory) . DIRECTORY_SEPARATOR . $binaryName;
        if (is_file($candidate) && is_executable($candidate)) {
            return $candidate;
        }
    }
    return '';
}

function resolveExternalBinary(string $envVar, string $binaryName, array $fallbackPaths): string
{
    $envVal = trim((string)(getenv($envVar) ?: ''));
    if ($envVal !== '' && is_executable($envVal)) {
        return $envVal;
    }
    $found = findExternalBinaryOnPath($binaryName);
    if ($found !== '') {
        return $found;
    }
    foreach ($fallbackPaths as $path) {
        if (is_executable($path)) {
            return $path;
        }
    }
    return $binaryName; // Last resort: rely on PATH at call time
}

if (!defined('R_BIN')) {
    define('R_BIN', resolveExternalBinary('R_BIN', 'R', ['/usr/local/bin/R', '/opt/homebrew/bin/R', '/usr/bin/R']));
}
if (!defined('PANDOC_BIN')) {
    define('PANDOC_BIN', resolveExternalBinary('PANDOC_BIN', 'pandoc', ['/usr/local/bin/pandoc', '/opt/homebrew/bin/pandoc', '/usr/bin/pandoc']));
}
if (!defined('PANDOC_DIR')) {
    define('PANDOC_DIR', dirname(PANDOC_BIN)); // Consumed via RSTUDIO_PANDOC env var by rmarkdown::render()
}
if (!defined('RSVG_BIN')) {
    define('RSVG_BIN', resolveExternalBinary('RSVG_BIN', 'rsvg-convert', ['/usr/local/bin/rsvg-convert', '/opt/homebrew/bin/rsvg-convert', '/usr/bin/rsvg-convert']));
}
if (!defined('GS_BIN')) {
    define('GS_BIN', resolveExternalBinary('GS_BIN', 'gs', ['/opt/homebrew/bin/gs', '/usr/local/bin/gs', '/usr/bin/gs']));
}
// poppler's pdftotext reads statute PDFs in reading order; Ghostscript's txtwrite emits positioned word fragments.
if (!defined('PDFTOTEXT_BIN')) {
    define('PDFTOTEXT_BIN', resolveExternalBinary('PDFTOTEXT_BIN', 'pdftotext', ['/opt/homebrew/bin/pdftotext', '/usr/local/bin/pdftotext', '/usr/bin/pdftotext']));
}
if (!defined('PDFTOPPM_BIN')) {
    define('PDFTOPPM_BIN', resolveExternalBinary('PDFTOPPM_BIN', 'pdftoppm', ['/opt/homebrew/bin/pdftoppm', '/usr/local/bin/pdftoppm', '/usr/bin/pdftoppm']));
}
// TeX for PDFs. TinyTeX comes first because it is what the server runs, pinned in
// Dockerfile.web, and developer machines should match it (an older MacTeX may also be
// installed). Set TEX_BIN_DIR in .env to choose another TeX's bin folder.
if (!defined('TEX_BIN_DIR')) {
    $texCandidates = [];
    if (($texEnv = trim((string)(getenv('TEX_BIN_DIR') ?: ''))) !== '') {
        $texCandidates[] = "$texEnv/pdflatex";
    }
    $texUserHome = function_exists('posix_getpwuid') ? (string)(posix_getpwuid(posix_geteuid())['dir'] ?? '') : '';
    foreach (['/opt/TinyTeX', $texUserHome . '/Library/TinyTeX', $texUserHome . '/.TinyTeX'] as $tinyTex) {
        $texCandidates = array_merge($texCandidates, glob($tinyTex . '/bin/*/pdflatex') ?: []);
    }
    $texCandidates[] = findExternalBinaryOnPath('pdflatex');
    $texCandidates[] = '/Library/TeX/texbin/pdflatex';
    $texBinDir = '';
    foreach ($texCandidates as $candidate) {
        if ($candidate !== '' && is_executable($candidate)) {
            $texBinDir = dirname($candidate);
            break;
        }
    }
    define('TEX_BIN_DIR', $texBinDir);
    unset($texCandidates, $texEnv, $texUserHome, $tinyTex, $candidate, $texBinDir);
}

/** Puts TEX_BIN_DIR first on PATH, so R, Pandoc, and tlmgr use the chosen TeX. */
function useConfiguredTex(): void
{
    if (TEX_BIN_DIR === '') {
        return;
    }
    $path = (string)(getenv('PATH') ?: '/usr/local/bin:/usr/bin:/bin');
    if (!str_starts_with($path, TEX_BIN_DIR . ':')) {
        putenv('PATH=' . TEX_BIN_DIR . ':' . $path);
    }
}
// PHP_BINARY points at the web server under Apache/FPM, so a command-line PHP has to be found
// the same way as any other external tool.
if (!defined('PHP_CLI_BIN')) {
    define('PHP_CLI_BIN', resolveExternalBinary('PHP_CLI_BIN', 'php', [
        '/Applications/MAMP/bin/php/php8.4.17/bin/php',
        '/usr/local/bin/php',
        '/opt/homebrew/bin/php',
        '/usr/bin/php',
    ]));
}

// --- Protocol/hostname resolution (env-overridable for production) ---
// Set APP_URL (e.g. https://example.com) in .env on the production host to force protocol
// unconditionally. APP_LOCAL_HTTPS_HOSTS (comma-separated substrings) preserves the local
// MAMP dev behavior of forcing HTTPS for the dev hostname without hardcoding it elsewhere.
if (!defined('APP_URL')) {
    define('APP_URL', rtrim((string)(getenv('APP_URL') ?: ''), '/'));
}
if (!defined('APP_LOCAL_HTTPS_HOSTS')) {
    define('APP_LOCAL_HTTPS_HOSTS', trim((string)(getenv('APP_LOCAL_HTTPS_HOSTS') ?: 'hoadirectorssurvivalkit')));
}
function resolveAppProtocol(?string $host): string
{
    $host = (string)$host; // Tolerate missing SERVER_NAME/HTTP_HOST under CLI, matching prior loose behavior
    if (APP_URL !== '') {
        $scheme = parse_url(APP_URL, PHP_URL_SCHEME);
        if ($scheme) {
            return $scheme;
        }
    }
    foreach (array_filter(array_map('trim', explode(',', APP_LOCAL_HTTPS_HOSTS))) as $localHost) {
        if (strpos($host, $localHost) !== false) {
            return 'https';
        }
    }
    return (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? 'https' : 'http';
}

// Cloudflare Turnstile (bot protection)
if (!defined('APP_ENV')) {
    define('APP_ENV', trim((string)(getenv('APP_ENV') ?: 'development')));
}
if (APP_ENV === 'development' && PHP_OS_FAMILY === 'Darwin'
    && function_exists('posix_geteuid') && posix_geteuid() !== 0
    && !is_dir((string)getenv('CATALOG_RETIREMENT_PRIVATE_DIR'))) {
    require_once __DIR__ . '/utilities/local_housekeeping.php';
    putenv('CATALOG_RETIREMENT_PRIVATE_DIR=' . LocalHousekeeping::defaultPrivateRoot());
}
if (!defined('TURNSTILE_SITE_KEY')) {
    define('TURNSTILE_SITE_KEY', trim((string)(getenv('TURNSTILE_SITE_KEY') ?: '')));
}
if (!defined('TURNSTILE_SECRET_KEY')) {
    define('TURNSTILE_SECRET_KEY', trim((string)(getenv('TURNSTILE_SECRET_KEY') ?: '')));
}
if (!defined('TURNSTILE_ENABLED')) {
    // Skipped entirely in development so local/test logins and registration never need a Turnstile token.
    define('TURNSTILE_ENABLED', APP_ENV !== 'development' && TURNSTILE_SITE_KEY !== '' && TURNSTILE_SECRET_KEY !== '');
}

if (!defined('SOURCE_SEARCH_TERM_BUDGET')) {
    // How many curated search terms reach a source-discovery query. Lives here because the
    // query builder and the guidance UI that reports the limit must never disagree.
    define('SOURCE_SEARCH_TERM_BUDGET', 16);
}
if (!defined('TURNSTILE_DEBUG')) {
    $turnstile_debug_raw = strtolower(trim((string)(getenv('TURNSTILE_DEBUG') ?: '0')));
    define('TURNSTILE_DEBUG', in_array($turnstile_debug_raw, ['1', 'true', 'yes', 'on'], true));
}
if (!defined('TURNSTILE_ALLOW_LOCAL_BYPASS')) {
    $turnstile_bypass_raw = strtolower(trim((string)(getenv('TURNSTILE_ALLOW_LOCAL_BYPASS') ?: '0')));
    define('TURNSTILE_ALLOW_LOCAL_BYPASS', in_array($turnstile_bypass_raw, ['1', 'true', 'yes', 'on'], true));
}
if (!defined('TURNSTILE_LOCAL_BYPASS_HOSTS')) {
    define('TURNSTILE_LOCAL_BYPASS_HOSTS', trim((string)(getenv('TURNSTILE_LOCAL_BYPASS_HOSTS') ?: 'localhost,127.0.0.1,::1,hoadirectorssurvivalkit')));
}

// User role codes (users.user_type)
if (!defined('USER_TYPE_USER')) define('USER_TYPE_USER', 0);
if (!defined('USER_TYPE_ADMIN')) define('USER_TYPE_ADMIN', 1);
if (!defined('USER_TYPE_MANAGER')) define('USER_TYPE_MANAGER', 2); // Reserved for future role expansion.

/**
 * Get a human-friendly label for a numeric user_type.
 *
 * @param mixed $userType Numeric role code from users.user_type
 * @return string Human-readable role label
 */
function getUserTypeLabel($userType)
{
    $roleCode = (int)$userType;

    switch ($roleCode) {
        case USER_TYPE_ADMIN:
            return 'Admin';
        case USER_TYPE_MANAGER:
            return 'Manager';
        case USER_TYPE_USER:
        default:
            return 'User';
    }
}

/**
 * Get admin-screen role options with labels and descriptions.
 *
 * @return array<int, array{label:string, description:string}>
 */
function getUserTypeRoleOptions(): array
{
    return [
        0 => [
            'label' => '0 - User',
            'description' => 'Standard account with normal app access.'
        ],
        1 => [
            'label' => '1 - Admin',
            'description' => 'Full site administration access.'
        ],
        2 => [
            'label' => '2 - Manager',
            'description' => 'Reserved for a future manager role.'
        ],
        3 => [
            'label' => '3 - Reserved',
            'description' => 'Available for future role expansion.'
        ],
        4 => [
            'label' => '4 - Reserved',
            'description' => 'Available for future role expansion.'
        ],
        5 => [
            'label' => '5 - Reserved',
            'description' => 'Available for future role expansion.'
        ],
        6 => [
            'label' => '6 - Reserved',
            'description' => 'Available for future role expansion.'
        ],
        7 => [
            'label' => '7 - Reserved',
            'description' => 'Available for future role expansion.'
        ],
        8 => [
            'label' => '8 - Reserved',
            'description' => 'Available for future role expansion.'
        ],
        9 => [
            'label' => '9 - Reserved',
            'description' => 'Available for future role expansion.'
        ],
    ];
}

$user_type_role_options = getUserTypeRoleOptions();

// -----------------------------------------------------------------------------
// AI verification (Phase 0 foundation)
// -----------------------------------------------------------------------------
$ai_provider = getenv('AI_PROVIDER') ?: "anthropic";
$ai_model = getenv('AI_MODEL') ?: "claude-sonnet-5";
$ai_legal_model = getenv('AI_LEGAL_MODEL') ?: "claude-opus-5";
// Retrieval-grounded source discovery is a search-and-verify task (formulate a
// query, read a page, report the citation it declares), not the kind of deep
// legal drafting $ai_legal_model is reserved for — and the deterministic
// section-containment test, not the model, is what actually verifies the result.
// Defaults to the standard model rather than the legal specialist so a 50-state
// sweep isn't paying Opus rates for what Sonnet/Haiku-tier reasoning already covers.
$ai_discovery_model = getenv('AI_DISCOVERY_MODEL') ?: $ai_model;
// Checks an association's whole CC&Rs and Bylaws against statute text for the Attorney Report. The standard model found
// 44 of 45 planted conflicts and the legal model 45, at under half the cost (docs_factory/utilities/advisory_trial.php).
$ai_advisory_model = getenv('AI_ADVISORY_MODEL') ?: $ai_model;
$governing_advisory_policy = [
    'timeout_secs' => 240,
    // Paid requests for one association in 24 hours. A full report is one request for each statute group (ten for
    // California), and results are saved, so this allows about three complete re-checks of changed documents a day.
    'daily_requests' => (int)(getenv('AI_ADVISORY_DAILY_REQUESTS') ?: 30),
];
$ai_model_strategy = strtolower(trim((string)(getenv('AI_MODEL_STRATEGY') ?: 'latest_family')));
if ($ai_model_strategy !== 'latest_family' && $ai_model_strategy !== 'configured') {
    $ai_model_strategy = 'configured';
}
$ai_prompt_version = getenv('AI_PROMPT_VERSION') ?: "1.0";
// Floor only. Actual budget and deadline are calibrated from measured behaviour by
// HOAKit\AI\AiCallCalibrator, so a new model re-learns instead of inheriting stale caps.
$ai_recommendation_max_tokens = (int)(getenv('AI_RECOMMENDATION_MAX_TOKENS') ?: 8000);
if ($ai_recommendation_max_tokens < 2000) {
    $ai_recommendation_max_tokens = 2000;
} elseif ($ai_recommendation_max_tokens > 32000) {
    $ai_recommendation_max_tokens = 32000;
}
$ai_soft_budget_alert_usd = (float)(getenv('AI_SOFT_BUDGET_ALERT_USD') ?: 10.0);
$ai_default_schedule = "annual_jan_1";

// Governing insert overlay refresh budget:
// 0  => cache-first (default, fastest)
// >0 => live-refresh first N adaptiveTopic() evaluations per run
// -1 => live-refresh all adaptiveTopic() evaluations per run
$overlay_refresh_budget_default = (int)(getenv('OVERLAY_REFRESH_BUDGET_DEFAULT') ?: 0);
if ($overlay_refresh_budget_default < -1) {
    $overlay_refresh_budget_default = -1;
}

// Generation report trace verbosity:
// false => attorney-focused reports (conflicts + key summaries, minimal debug noise)
// true  => include detailed development traces for AI/debug diagnostics
$generation_report_detailed_trace_enabled_raw = strtolower(trim((string)(getenv('GENERATION_REPORT_DETAILED_TRACE_ENABLED') ?: '0')));
$generation_report_detailed_trace_enabled = in_array(
    $generation_report_detailed_trace_enabled_raw,
    ['1', 'true', 'yes', 'on'],
    true
);

// Centralized thresholds for legal-check auto-apply behavior (Topics/Sources UI + stats).
$legal_check_auto_apply = [
    'min_confidence_default' => (float)(getenv('LEGAL_CHECK_AUTO_APPLY_MIN_CONFIDENCE') ?: 0.75),
    'max_change_chars_default' => (int)(getenv('LEGAL_CHECK_AUTO_APPLY_MAX_CHANGE_CHARS') ?: 100),
    'max_change_chars_limit' => (int)(getenv('LEGAL_CHECK_AUTO_APPLY_MAX_CHANGE_CHARS_LIMIT') ?: 5000),
    'previous_text_short_threshold' => (int)(getenv('LEGAL_CHECK_AUTO_APPLY_PREV_TEXT_SHORT_THRESHOLD') ?: 5),
];

// Below this AI rating, a source linked to a topic is a lead (typically a chapter landing page), not coverage,
// unless a person ticks it in the source's Review panel.
if (!defined('SOURCE_TOPIC_MIN_CONFIDENCE')) define('SOURCE_TOPIC_MIN_CONFIDENCE', 0.5);

// Source review scheduling policy:
// - Verification during the configured end-of-year window (default Oct 1 through
//   shortly after Jan 1) counts for the upcoming Jan 1 cycle.
// - Verification outside the window keeps the next upcoming Jan 1 due date.
// This helps prevent a mid-year verification from skipping the year-end legal
// update cycle.
$source_review_schedule = [
    'auto_set_next_review_due_on_verify' => strtolower(trim((string)(getenv('SOURCE_REVIEW_AUTO_SET_DUE_ON_VERIFY') ?: '1'))) !== '0',
    'anchor_month' => (int)(getenv('SOURCE_REVIEW_ANCHOR_MONTH') ?: 1),
    'anchor_day' => (int)(getenv('SOURCE_REVIEW_ANCHOR_DAY') ?: 1),
    'window_start_month' => (int)(getenv('SOURCE_REVIEW_WINDOW_START_MONTH') ?: 10),
    'window_start_day' => (int)(getenv('SOURCE_REVIEW_WINDOW_START_DAY') ?: 1),
    'post_anchor_grace_days' => (int)(getenv('SOURCE_REVIEW_POST_ANCHOR_GRACE_DAYS') ?: 45),
];

if ($source_review_schedule['anchor_month'] < 1 || $source_review_schedule['anchor_month'] > 12) {
    $source_review_schedule['anchor_month'] = 1;
}
if ($source_review_schedule['anchor_day'] < 1 || $source_review_schedule['anchor_day'] > 31) {
    $source_review_schedule['anchor_day'] = 1;
}
if ($source_review_schedule['window_start_month'] < 1 || $source_review_schedule['window_start_month'] > 12) {
    $source_review_schedule['window_start_month'] = 10;
}
if ($source_review_schedule['window_start_day'] < 1 || $source_review_schedule['window_start_day'] > 31) {
    $source_review_schedule['window_start_day'] = 1;
}
if ($source_review_schedule['post_anchor_grace_days'] < 0) {
    $source_review_schedule['post_anchor_grace_days'] = 0;
}

// AI source discovery admission policy.
//
// WHAT ACTUALLY GATES ADMISSION (verified against the live discovery loop, 2026-09-13):
//   1. The cited section must be present on the retrieved page. This is UNCONDITIONAL —
//      there is deliberately no switch for it. A candidate that fails is skipped, and the
//      next candidate is tried. It also subsumes reachability, since a page that cannot be
//      fetched cannot be shown to contain the section, and it rejects bills and session
//      laws, which are changes to the law rather than the law of record.
//   2. HTTPS, via 'require_https_url' below.
// 'verify_topic_match' is NOT a gate: it reads the fetched section text and flags a source
// whose text does not address the topic (coverage 'partial'), but never rejects it.
// Authority is NOT a global switch. Candidates are ordered official-host-first, so an
// official source is always tried before a commercial one (Justia, Cornell LII), and the
// tier that won is recorded as 'official' or 'secondary' so it stays visible downstream.
// To force a single jurisdiction onto non-official sources, set
// source_discovery.authority_preference = "secondary_only" in that jurisdiction's
// rules.json; see jurisdictionAuthorityPreference() in legal_maint.php.
//
// There is deliberately NO confidence threshold here. Self-reported confidence was measured
// on 2026-09-13 not to predict correctness: regime probes reported 0.90-0.92 on four citations
// that were all unreachable, and evidence-stage records only ever took two values (0.9 / 0.3).
// A floor on it was removed rather than lowered, so no setting can reintroduce a gate on a
// signal that does not discriminate. Rule 1 above replaced it: a fact about the page.
$source_discovery_policy = [
    'require_https_url' => strtolower(trim((string)(getenv('SOURCE_DISCOVERY_REQUIRE_HTTPS_URL') ?: '1'))) !== '0',
    // One extra small AI call per admitted source, reusing the page excerpt already fetched
    // for the containment test, to confirm the section actually addresses the topic.
    // Set to 0 to skip it and rely on the model's unread governs_topic self-report instead.
    'verify_topic_match' => strtolower(trim((string)(getenv('SOURCE_DISCOVERY_VERIFY_TOPIC_MATCH') ?: '1'))) !== '0',
    'request_timeout_secs' => (int)(getenv('SOURCE_DISCOVERY_REQUEST_TIMEOUT_SECS') ?: 20),
    // When a search would make no paid searches (everything covered or already answered),
    // the previous results are shown instead if that run covered the exact same
    // jurisdictions/topics within this many hours. 0 never shows them.
    'recent_search_reuse_window_hours' => (int)(getenv('SOURCE_DISCOVERY_RECENT_SEARCH_REUSE_WINDOW_HOURS') ?: 24),

    // Safety limits on reading whole documents (a state's chapters read section by section) during a source search.
    // They are guards against a runaway, not budgets: set far above normal use (the largest state's whole backlog was
    // 472 section readings on 2026-10-02), so reaching either is unusual. When a run does reach one, the results panel
    // says so in a red box naming the state and what was left, and the audit log records it. Raise a limit if that appears.
    // Section readings one run may make in one state; the rest waits for the next run.
    'document_read_sections_per_state' => (int)(getenv('SOURCE_DISCOVERY_DOCUMENT_SECTIONS_PER_STATE') ?: 2000),
    // Approximate dollars one run may spend reading documents across every state in it (estimated, not billed).
    'document_read_run_budget_usd' => (float)(getenv('SOURCE_DISCOVERY_DOCUMENT_RUN_BUDGET_USD') ?: 300),

    // Retrieval-grounded discovery: the model runs a real web search and each proposed
    // page must pass the deterministic cited-section containment test before it can be
    // admitted. web_search_20250305 = basic; web_search_20260209+ filters results before
    // they reach the context window, which is where most of the cost of this flow lives.
    'web_search_tool_version' => trim((string)(getenv('SOURCE_DISCOVERY_WEB_SEARCH_TOOL_VERSION') ?: 'web_search_20260209')),
    // Anthropic's own guidance: simple factual lookups typically need 1-3 searches.
    // A hard jurisdiction (no clean official section-level page) doesn't succeed with
    // more attempts either — it just spends more reading unhelpful pages into context,
    // which is the dominant cost driver, not the per-search fee. Confirmed empirically:
    // us/nv succeeded in 3; us/co exhausted 5 and still only found a bill, not the
    // codified statute — extra budget bought no better outcome there.
    'max_searches_per_topic' => (int)(getenv('SOURCE_DISCOVERY_MAX_SEARCHES_PER_TOPIC') ?: 3),
    // How many returned pages to fetch and section-test before giving up on a topic.
    // Raised from 5 to 8 on 2026-09-22. Unlike max_searches_per_topic above, these are
    // plain fetches, not AI turns: the extra attempts cost time and host pacing, not
    // tokens or search fees. Candidates are ordered official-first, so the extra slots
    // are spent on publisher mirrors after the official pages have had their turn.
    'max_candidates_per_topic' => (int)(getenv('SOURCE_DISCOVERY_MAX_CANDIDATES_PER_TOPIC') ?: 8),
    // One extra search per JURISDICTION (not per topic) when a topic cannot be verified,
    // asking whether any code publisher carries this state's law. Bounded by a recorded
    // outcome: success writes the gate, failure is recorded as settled and never retried.
    // Mirror URLs cannot be constructed instead - 7 hand-built candidates across two states
    // returned 0 hits on 2026-09-22.
    'publisher_fallback_enabled' => (getenv('SOURCE_DISCOVERY_PUBLISHER_FALLBACK') ?: '1') !== '0',
    // A search turn runs several provider-side searches and reads the results, so it
    // takes minutes, not the seconds the recall-based path needed.
    'web_search_timeout_secs' => (int)(getenv('SOURCE_DISCOVERY_WEB_SEARCH_TIMEOUT_SECS') ?: 300),
    // When a subject may be searched again after an answer only a change in the law can alter
    // ("no law governs this", "not governed here", "no section found addresses it"): the next of
    // these month-day dates. Most states' new laws take effect January 1 or July 1; Texas's
    // usual September 1 waits until January 1. Comma-separated MM-DD.
    'law_change_recheck_dates' => array_values(array_filter(
        array_map('trim', explode(
            ',',
            (string)(getenv('SOURCE_DISCOVERY_LAW_CHANGE_RECHECK_DATES') ?: '01-01,07-01')
        )),
        static fn(string $d): bool => (bool)preg_match('/^(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$/', $d)
    )),
];
if ($source_discovery_policy['web_search_timeout_secs'] < 60) {
    $source_discovery_policy['web_search_timeout_secs'] = 60;
}
if ($source_discovery_policy['max_searches_per_topic'] < 1) {
    $source_discovery_policy['max_searches_per_topic'] = 1;
} elseif ($source_discovery_policy['max_searches_per_topic'] > 10) {
    $source_discovery_policy['max_searches_per_topic'] = 10;
}
if ($source_discovery_policy['max_candidates_per_topic'] < 1) {
    $source_discovery_policy['max_candidates_per_topic'] = 1;
} elseif ($source_discovery_policy['max_candidates_per_topic'] > 20) {
    $source_discovery_policy['max_candidates_per_topic'] = 20;
}

// Reading and re-checking the pages behind saved sources. Free: no AI and no searches.
//
// 'fetch_timeout_secs' was an undocumented 12 buried in fetchUrlDocument(), and it caused a
// real false failure on 2026-09-20: Utah's 110KB chapter PDF overran it on the day's first,
// cold read while the next four sources on the SAME url passed in about a second each. The
// value now lives here, and a read that overruns is retried once at the larger budget below
// before anything is reported against the source.
//
// Change detection costs nothing extra because screening already fetches the page and
// extracts the cited section: the hash comparison is a step we simply were not taking.
// Whitespace and boilerplate churn constantly on legislature sites, so a differing hash is
// NOT reported on its own - the stored passage and the new one are compared as normalized
// text, and only a difference of at least 'change_min_word_delta' words is treated as the
// law having moved. Below that the baseline is refreshed silently, because reporting a
// reflowed line as a legal change teaches operators to ignore the alert that matters.
$source_validation_policy = [
    'fetch_timeout_secs' => (int)(getenv('SOURCE_VALIDATION_FETCH_TIMEOUT_SECS') ?: 20),
    'fetch_retry_timeout_secs' => (int)(getenv('SOURCE_VALIDATION_FETCH_RETRY_TIMEOUT_SECS') ?: 45),
    // Per URL, and across all of a source's URLs. The excerpt is the cited section, not the
    // whole page, so these bound what is stored as proof and what is sent to a model.
    'excerpt_chars_per_url' => (int)(getenv('SOURCE_VALIDATION_EXCERPT_CHARS_PER_URL') ?: 4000),
    'excerpt_chars_total' => (int)(getenv('SOURCE_VALIDATION_EXCERPT_CHARS_TOTAL') ?: 8000),
    // Seconds between requests to one host, enforced across every process.
    'host_pacing_secs' => (float)(getenv('SOURCE_VALIDATION_HOST_PACING_SECS') ?: 0.4),
    'change_detection_enabled' => strtolower(trim((string)(getenv('SOURCE_VALIDATION_CHANGE_DETECTION_ENABLED') ?: '1'))) !== '0',
    'change_min_word_delta' => (int)(getenv('SOURCE_VALIDATION_CHANGE_MIN_WORD_DELTA') ?: 3),
    // A site that does not answer says nothing about the law, so silence never overturns a
    // source whose page last proved out within this many days. After it, three unanswered
    // screenings in a row are also needed. A page that answers and lacks the section, or is
    // gone (404), is still reported at once: that is evidence, silence is not.
    'unanswered_grace_days' => (int)(getenv('SOURCE_VALIDATION_UNANSWERED_GRACE_DAYS') ?: 90),
    // 'Check Source Health' re-reads a page that last passed only after this many days, and
    // reuses the relevance result while no source or page text has changed since it ran.
    // Pages that never passed are always read. Statutes change on fixed effective dates, so a
    // monthly re-read still catches an amendment long before the year-end review.
    'rescreen_after_days' => (int)(getenv('SOURCE_VALIDATION_RESCREEN_AFTER_DAYS') ?: 30),
    // Stamped on a source each time its pages are screened. A page that passed under an older number is read again by
    // 'Check Source Health' whatever its age, so an improvement to screening reaches sources already marked ok instead of
    // waiting for them to fall due. Raise it whenever screening can judge a page differently than before; it is code, not
    // a setting, which is why it is not read from the environment.
    //   1  the original screening (sources never stamped count as 1)
    //   2  2026-10-13: bills and session laws recognised from the whole page, and by the AI reader's bill-first prompt
    'screening_version' => 2,
];
if ($source_validation_policy['fetch_timeout_secs'] < 5) {
    $source_validation_policy['fetch_timeout_secs'] = 5;
}
if ($source_validation_policy['fetch_retry_timeout_secs'] < $source_validation_policy['fetch_timeout_secs']) {
    $source_validation_policy['fetch_retry_timeout_secs'] = $source_validation_policy['fetch_timeout_secs'];
}
if ($source_validation_policy['excerpt_chars_per_url'] < 500) {
    $source_validation_policy['excerpt_chars_per_url'] = 500;
}
if ($source_validation_policy['excerpt_chars_total'] < $source_validation_policy['excerpt_chars_per_url']) {
    $source_validation_policy['excerpt_chars_total'] = $source_validation_policy['excerpt_chars_per_url'];
}
if ($source_validation_policy['host_pacing_secs'] < 0.0) {
    $source_validation_policy['host_pacing_secs'] = 0.0;
}
if ($source_validation_policy['change_min_word_delta'] < 1) {
    $source_validation_policy['change_min_word_delta'] = 1;
}
if ($source_validation_policy['unanswered_grace_days'] < 0) {
    $source_validation_policy['unanswered_grace_days'] = 0;
}
if ($source_validation_policy['rescreen_after_days'] < 0) {
    $source_validation_policy['rescreen_after_days'] = 0;
}

// Curated search-term list size. Separate from SOURCE_SEARCH_TERM_BUDGET above, which caps
// how many terms reach the query: a list may hold fewer than the budget, never more, so
// raising the budget alone does not lengthen lists.
if (!defined('SEED_MIN_TERMS')) {
    define('SEED_MIN_TERMS', max(1, (int)(getenv('SOURCE_SEARCH_TERM_MIN') ?: 4)));
}
if (!defined('SEED_MAX_TERMS')) {
    define('SEED_MAX_TERMS', min(SOURCE_SEARCH_TERM_BUDGET, max(SEED_MIN_TERMS, (int)(getenv('SOURCE_SEARCH_TERM_MAX') ?: 12))));
}


//
// Every rule below contributes to one accumulated blocker list; a jurisdiction is eligible
// only when that list is empty. No rule short-circuits, so none of them "fires first".
//
// 'min_confidence' applies ONLY to claims carrying a bootstrap_confidence, meaning claims an
// AI proposed, and only while their proof does not verify: a passage found word-for-word on
// the cited page outranks the model's opinion of it. A hand-authored claim never had a score
// and is judged on corroboration alone.
// The threshold is deliberately low. Measured against real California runs, self-reported
// confidence did not separate good answers from bad: one run reported 0.90-0.92 on four
// citations that were all unreachable, while the run that produced three sound citations
// reported 0.80-0.90. It discriminated only at the low end, on an honest 0.25 from a probe
// that found nothing, so the threshold is set to catch an admitted non-answer rather than to
// pretend 0.75-vs-0.85 means something.
//
// The rules that do the real work are corroboration: evidence must exist and its quotes must
// still verify against the live statute. Set min_confidence to 0 to rely on corroboration
// alone.
//
// There is deliberately no official-host requirement. Source discovery already settled that
// question the other way - authority is a PREFERENCE, official tried first, a secondary
// publisher accepted only when no official page proves out, and the winning tier recorded as
// `authority_tier`. A veto here contradicted that and made the states whose own legislatures
// publish unreadable pages (co, tx) permanently unratifiable even once their statutes were
// verified word-for-word on a readable mirror.
$regime_auto_ratify = [
    'min_confidence' => (float)(getenv('REGIME_AUTO_RATIFY_MIN_CONFIDENCE') ?: 0.5),
    'require_evidence' => strtolower(trim((string)(getenv('REGIME_AUTO_RATIFY_REQUIRE_EVIDENCE') ?: '1'))) !== '0',
    'block_on_range_disagreement' => strtolower(trim((string)(getenv('REGIME_AUTO_RATIFY_BLOCK_ON_RANGE_DISAGREEMENT') ?: '1'))) !== '0',
];
if ($regime_auto_ratify['min_confidence'] < 0.0) {
    $regime_auto_ratify['min_confidence'] = 0.0;
} elseif ($regime_auto_ratify['min_confidence'] > 1.0) {
    $regime_auto_ratify['min_confidence'] = 1.0;
}
if ($source_discovery_policy['request_timeout_secs'] < 5) {
    $source_discovery_policy['request_timeout_secs'] = 5;
}
if ($source_discovery_policy['recent_search_reuse_window_hours'] < 0) {
    $source_discovery_policy['recent_search_reuse_window_hours'] = 0;
}

// Rates used to show an approximate running cost during long operations.
// THESE ARE ESTIMATES ONLY and must be checked against current published provider
// pricing — they are not billing figures and will drift as rates change. Displayed
// costs are always labelled as approximate for this reason.
//
// Rates are per model tier because a single flat rate misreports badly once one
// operation runs on a different model than another: discovery defaults to the
// standard model while synthesis uses the legal specialist, and they differ by an
// order of magnitude. Tiers are matched by substring against the model id, so dated
// variants ("claude-haiku-5-0-20260115") resolve to the same row as the family.
//
// Checked against the published pricing table on 2026-10-02. The first matching tier wins, so a narrower name must
// come before the family it belongs to: Sonnet 5 and 5.5 ($2/$10) before Sonnet 4.x ($3/$15), Opus 5.5 ($4/$20)
// before the other current Opus models ($5/$25). Until then Sonnet 5.5 was costed at the 4.x rate, 50% too high.
$ai_cost_estimates = [
    'tiers' => [
        'opus-5-5' => ['per_million_input_usd' => 4.0, 'per_million_output_usd' => 20.0],
        'opus' => ['per_million_input_usd' => 5.0, 'per_million_output_usd' => 25.0],
        'sonnet-5' => ['per_million_input_usd' => 2.0, 'per_million_output_usd' => 10.0],
        'sonnet' => ['per_million_input_usd' => 3.0, 'per_million_output_usd' => 15.0],
        'haiku' => ['per_million_input_usd' => 1.0, 'per_million_output_usd' => 5.0],
    ],
    // Used when the model is unknown or unrecognised. Deliberately the most expensive
    // tier: an over-estimate prompts a check, an under-estimate invites a surprise bill.
    'default' => [
        'per_million_input_usd' => (float)(getenv('AI_COST_PER_MILLION_INPUT_USD') ?: 15.0),
        'per_million_output_usd' => (float)(getenv('AI_COST_PER_MILLION_OUTPUT_USD') ?: 75.0),
    ],
    'per_web_search_usd' => (float)(getenv('AI_COST_PER_WEB_SEARCH_USD') ?: 0.01),
];

// Spending limit for one 'Process Selected Jurisdictions' batch run, in approximate US dollars.
//
// A batch can carry many jurisdictions through several paid steps (searching for sources, reading documents already
// on file, comparing matching sections, the automatic fixes, drafting Adaptive Topics), one request per state and
// step, so no single step can see what the whole run has cost. Every AI call the batch makes is counted against this
// limit, estimated at the rates in $ai_cost_estimates above: an estimate, not a bill.
//
// When the estimate reaches the limit, the batch stops sending AI requests. Steps under way stop cleanly, as they do
// for Stop, so nothing refused is recorded as an answer, and everything found so far is kept. The page then asks how
// much more to allow, offering this amount (the admin may type another, up to BATCH_SPEND_STEP_MAX_USD below); Cancel
// leaves the run paused, and 'Resume' asks the same question. The state that was interrupted is picked up again from
// its start; its finished steps are skipped or cheap the second time. A call already under way when the limit is
// reached completes, so a run can end slightly above it.
//
// Searches and drafting started outside a batch are not counted here. 0 turns the limit off (spending is still counted).
$max_batch_dollar_limit = max(0.0, (float)(getenv('MAX_BATCH_DOLLAR_LIMIT') !== false ? getenv('MAX_BATCH_DOLLAR_LIMIT') : 200));
// When a run reaches its limit, the admin may type how much more to allow (offered as $max_batch_dollar_limit). This
// caps one such entry, so a mistyped extra zero cannot authorise a fortune; a larger total is reached by continuing again.
if (!defined('BATCH_SPEND_STEP_MAX_USD')) define('BATCH_SPEND_STEP_MAX_USD', (float)(getenv('BATCH_SPEND_STEP_MAX_USD') ?: 1000));

// Automatic follow-up: when the Jurisdiction Sources table has worked out each state's 'Next step', states whose step the
// software can do itself are run without a click, one at a time, in the same run as 'Run Next Steps for Selected'
// (progress, Pause and Stop in 'Setup & Maintenance'). A step that needs a person is never started, and Adaptive Topics
// are never drafted. Each state is run once for the same set of reasons: if the step is still owed afterwards it stays
// listed for a person instead of being run again on every page load. Accepts on/off, true/false, yes/no, 1/0.
//   health_checks            'Run Check Source Health' (and the screening it needs) starts by itself
//   missing_source_searches  'Search for missing sources' also runs, in states whose sources are settled; usually the
//                            largest spend, so it has its own switch
//   spend_limit_usd          what one page load's automatic run may spend in all, across states; 0 stops automatic runs
//   once_daily               at most one automatic run per calendar day, shared by all admins (server timezone)
//   jurisdictions            which jurisdictions it may run in, by key prefix ('us' covers us/ca, us/tx...); a comma list,
//                            e.g. AUTO_FOLLOW_UP_JURISDICTIONS=us,ca. Others keep their 'Next step' button for a person.
// A jurisdiction with no sources on file is never run automatically: its step is setting the jurisdiction up (paid searches
// for its governing acts), not following up on work already done.
$auto_follow_up_policy = [
    'health_checks' => filter_var(getenv('AUTO_FOLLOW_UP_HEALTH_CHECKS') ?: 'on', FILTER_VALIDATE_BOOLEAN),
    'missing_source_searches' => filter_var(getenv('AUTO_FOLLOW_UP_MISSING_SOURCE_SEARCHES') ?: 'on', FILTER_VALIDATE_BOOLEAN),
    'once_daily' => filter_var(getenv('AUTO_FOLLOW_UP_ONCE_DAILY') !== false ? getenv('AUTO_FOLLOW_UP_ONCE_DAILY') : 'on', FILTER_VALIDATE_BOOLEAN),
    'spend_limit_usd' => max(0.0, (float)(getenv('AUTO_FOLLOW_UP_SPEND_LIMIT_USD') !== false ? getenv('AUTO_FOLLOW_UP_SPEND_LIMIT_USD') : 10)),
    'jurisdictions' => array_values(array_filter(array_map(
        static fn(string $p): string => strtolower(trim($p, " \t/")),
        explode(',', (string)(getenv('AUTO_FOLLOW_UP_JURISDICTIONS') ?: 'us'))
    ))),
];
if ($max_batch_dollar_limit > 0 && $auto_follow_up_policy['spend_limit_usd'] > $max_batch_dollar_limit) {
    $auto_follow_up_policy['spend_limit_usd'] = $max_batch_dollar_limit;
}

// Reader problems (reader_doctor.php) can be sent to GitHub as an issue, for a developer or a coding agent to fix. Off
// unless READER_GITHUB_ISSUES=on in .env: with it off the "Open a GitHub issue" button is not shown and nothing is sent,
// even when GITHUB_ISSUE_TOKEN and GITHUB_ISSUE_REPO are set. Everything else about reader problems works either way,
// including "Download report", which gives the same report as a file. Accepts on/off, true/false, yes/no, 1/0.
if (!defined('READER_GITHUB_ISSUES_ENABLED')) {
    define('READER_GITHUB_ISSUES_ENABLED', filter_var(getenv('READER_GITHUB_ISSUES') ?: 'off', FILTER_VALIDATE_BOOLEAN));
}

// The AI excerpt reader (ai_excerpt.php) decides where a cited section starts and ends on a source page, after the
// code's own reader has found it. On by default: a pilot found the code's excerpt wrong on about a third of sources,
// and the AI right on every page tested, for about 2 cents a source, paid once (its quotes are kept and found again for
// free). Set AI_EXCERPT_READER=off to use the code's excerpts only. AI_EXCERPT_MODEL picks the model.
if (!defined('AI_EXCERPT_READER_ENABLED')) {
    define('AI_EXCERPT_READER_ENABLED', filter_var(getenv('AI_EXCERPT_READER') ?: 'on', FILTER_VALIDATE_BOOLEAN));
}
if (!defined('AI_EXCERPT_MODEL')) {
    define('AI_EXCERPT_MODEL', trim((string)(getenv('AI_EXCERPT_MODEL') ?: 'claude-haiku-5')));
}

// Jurisdiction table indicator thresholds: whether source coverage (Src) is substantial
// enough to generate a jurisdiction-aligned document version, and the matched-source
// share at which the Authority gauge turns green (below it stays neutral gray).
$jurisdiction_alignment_indicator = [
    'green_min_ratio' => (float)(getenv('JURISDICTION_ALIGNMENT_GREEN_MIN_RATIO') ?: 0.40),
    'dark_gray_below_ratio' => (float)(getenv('JURISDICTION_ALIGNMENT_DARK_GRAY_BELOW_RATIO') ?: 0.40),
    'light_gray_below_ratio' => (float)(getenv('JURISDICTION_ALIGNMENT_LIGHT_GRAY_BELOW_RATIO') ?: 0.20),
    'very_light_gray_below_ratio' => (float)(getenv('JURISDICTION_ALIGNMENT_VERY_LIGHT_GRAY_BELOW_RATIO') ?: 0.10),
    'authority_green_min_ratio' => (float)(getenv('JURISDICTION_AUTHORITY_GREEN_MIN_RATIO') ?: 0.67),
];
foreach ($jurisdiction_alignment_indicator as $alignmentKey => $alignmentValue) {
    if ($alignmentValue < 0.0) {
        $jurisdiction_alignment_indicator[$alignmentKey] = 0.0;
    } elseif ($alignmentValue > 1.0) {
        $jurisdiction_alignment_indicator[$alignmentKey] = 1.0;
    }
}

if ($legal_check_auto_apply['min_confidence_default'] < 0) {
    $legal_check_auto_apply['min_confidence_default'] = 0.0;
} elseif ($legal_check_auto_apply['min_confidence_default'] > 1) {
    $legal_check_auto_apply['min_confidence_default'] = 1.0;
}
if ($legal_check_auto_apply['max_change_chars_default'] < 0) {
    $legal_check_auto_apply['max_change_chars_default'] = 0;
}
if ($legal_check_auto_apply['max_change_chars_limit'] < 100) {
    $legal_check_auto_apply['max_change_chars_limit'] = 100;
}
if ($legal_check_auto_apply['max_change_chars_default'] > $legal_check_auto_apply['max_change_chars_limit']) {
    $legal_check_auto_apply['max_change_chars_default'] = $legal_check_auto_apply['max_change_chars_limit'];
}
if ($legal_check_auto_apply['previous_text_short_threshold'] < 0) {
    $legal_check_auto_apply['previous_text_short_threshold'] = 0;
}

// Legal synthesis cache reuse policy. Normal Generate should preserve small human edits;
// Force regenerate remains the explicit override for a new AI draft.
$legal_check_cache_policy = [
    'minor_edit_similarity_threshold' => (float)(getenv('LEGAL_CHECK_MINOR_EDIT_SIMILARITY_THRESHOLD') ?: 0.95),
    'word_count_tolerance' => (float)(getenv('LEGAL_CHECK_WORD_COUNT_TOLERANCE') ?: 0.10),
    // Minimum scoreInventoryItemAgainstSource() score (see legal_maint.php) for a source with
    // no explicit topic_keys tag to be marked relevant to a topic during evidence checks. A
    // matching cited section number alone is worth 4; each other shared content word is worth 1.
    'evidence_fuzzy_relevance_min_score' => (int)(getenv('LEGAL_CHECK_EVIDENCE_FUZZY_RELEVANCE_MIN_SCORE') ?: 3),
];
if ($legal_check_cache_policy['minor_edit_similarity_threshold'] < 0.80) {
    $legal_check_cache_policy['minor_edit_similarity_threshold'] = 0.80;
} elseif ($legal_check_cache_policy['minor_edit_similarity_threshold'] > 1.0) {
    $legal_check_cache_policy['minor_edit_similarity_threshold'] = 1.0;
}
if ($legal_check_cache_policy['word_count_tolerance'] < 0.0) {
    $legal_check_cache_policy['word_count_tolerance'] = 0.0;
} elseif ($legal_check_cache_policy['word_count_tolerance'] > 0.50) {
    $legal_check_cache_policy['word_count_tolerance'] = 0.50;
}
if ($legal_check_cache_policy['evidence_fuzzy_relevance_min_score'] < 1) {
    $legal_check_cache_policy['evidence_fuzzy_relevance_min_score'] = 1;
} elseif ($legal_check_cache_policy['evidence_fuzzy_relevance_min_score'] > 9) {
    // Must stay below the explicit topic_keys-tag match sentinel (10) or that path would
    // stop counting as relevant too.
    $legal_check_cache_policy['evidence_fuzzy_relevance_min_score'] = 9;
}

// Legal content alias enforcement (pre-release default is strict fail-fast).
// Allowed values: "error" (block legacy aliases), "warn" (allow + deprecation warning)
$legal_alias_mode = strtolower(trim((string)(getenv('LEGAL_ALIAS_MODE') ?: 'error')));
if ($legal_alias_mode !== 'warn' && $legal_alias_mode !== 'error') {
    $legal_alias_mode = 'error';
}

// -----------------------------------------------------------------------------
// Composition tier — adjacency analysis for adaptiveTopic() entries
// -----------------------------------------------------------------------------
// WHAT THIS DOES
//   Library Adaptive Topics are written to stand alone, so when several land close
//   together in one document they can restate the same rule or cite the same statute
//   twice. The composition tier records where every entry actually landed
//   ("prescan"), groups near-neighbours into "windows", then scores each window for
//   overlap ("screening"). When AI Enhance is on, flagged windows are sent to the
//   AI to be recomposed as one continuous passage: redundancy removed, repeated
//   citations reduced, and awkward seams between entries smoothed.
//
// HOW TO USE IT
//   1. Set 'prescan_enabled' => true.
//   2. Create a document. Two artifacts appear under:
//        userfiles/{assn_id}/documents/{doc_folder}/.composition/
//      and a readable summary lands in that document's reports/ folder.
//   3. Read the summary. Too many windows flagged? Raise 'similarity_threshold' or
//      lower 'adjacency_char_gap'. Real redundancy missed? Do the opposite.
//   4. Change ONE value, regenerate, compare. Every report echoes the settings that
//      produced it, so a report can always be matched back to its tuning.
//   5. Rewrite stage is gated by Create-page AI Enhance + 'rewrite_enabled' and
//      suppressed when 'dry_run' is true.
//
// TUNING QUICK REFERENCE
//   adjacency_char_gap       higher => more entries counted as neighbours
//   window_max_entries       higher => larger windows (costlier in later phases)
//   similarity_threshold     higher => fewer windows flagged
//   sentence_dup_threshold   higher => only near-identical sentences flagged
//   flag_repeated_citations  true   => flag when 2+ entries cite the same statute
//   flag_same_heading_proximity true => flag neighbours under one heading even when
//                                    wording does not overlap (catches awkward seams,
//                                    which the lexical signals cannot see)
//   same_heading_gap_chars   higher => more of those neighbours flagged
//
// SAFETY
//   'prescan_enabled' => false disables the whole tier, including sentinels.
//   'dry_run' => true keeps harmonization diagnostics-only (no content rewrite).
$composition_tuning = [
    'prescan_enabled'        => in_array(strtolower(trim((string)(getenv('COMPOSITION_PRESCAN_ENABLED') ?: '0'))), ['1', 'true', 'yes', 'on'], true),
    'rewrite_enabled'        => in_array(strtolower(trim((string)(getenv('COMPOSITION_REWRITE_ENABLED') ?: '1'))), ['1', 'true', 'yes', 'on'], true),
    'dry_run'                => in_array(strtolower(trim((string)(getenv('COMPOSITION_DRY_RUN') ?: '0'))), ['1', 'true', 'yes', 'on'], true),
    'harmonize_same_category_only' => !in_array(strtolower(trim((string)(getenv('COMPOSITION_HARMONIZE_SAME_CATEGORY_ONLY') ?: '1'))), ['0', 'false', 'no', 'off'], true),
    'harmonize_timeout_secs' => (int)(getenv('COMPOSITION_HARMONIZE_TIMEOUT_SECS') ?: 90),
    'adjacency_char_gap'     => (int)(getenv('COMPOSITION_ADJACENCY_CHAR_GAP') ?: 1200),
    'window_max_entries'     => (int)(getenv('COMPOSITION_WINDOW_MAX_ENTRIES') ?: 4),
    'window_max_chars'       => (int)(getenv('COMPOSITION_WINDOW_MAX_CHARS') ?: 8000),
    'similarity_threshold'   => (float)(getenv('COMPOSITION_SIMILARITY_THRESHOLD') ?: 0.12),
    'sentence_dup_threshold' => (float)(getenv('COMPOSITION_SENTENCE_DUP_THRESHOLD') ?: 0.60),
    'flag_repeated_citations' => !in_array(strtolower(trim((string)(getenv('COMPOSITION_FLAG_REPEATED_CITATIONS') ?: '1'))), ['0', 'false', 'no', 'off'], true),
    'flag_same_heading_proximity' => !in_array(strtolower(trim((string)(getenv('COMPOSITION_FLAG_SAME_HEADING_PROXIMITY') ?: '1'))), ['0', 'false', 'no', 'off'], true),
    'same_heading_gap_chars' => (int)(getenv('COMPOSITION_SAME_HEADING_GAP_CHARS') ?: 600),
];

if ($composition_tuning['adjacency_char_gap'] < 0) {
    $composition_tuning['adjacency_char_gap'] = 0;
}
if ($composition_tuning['window_max_entries'] < 2) {
    $composition_tuning['window_max_entries'] = 2;
}
if ($composition_tuning['same_heading_gap_chars'] < 0) {
    $composition_tuning['same_heading_gap_chars'] = 0;
}
if ($composition_tuning['window_max_chars'] < 1000) {
    $composition_tuning['window_max_chars'] = 1000;
}
foreach (['similarity_threshold', 'sentence_dup_threshold'] as $compositionRatioKey) {
    if ($composition_tuning[$compositionRatioKey] < 0) {
        $composition_tuning[$compositionRatioKey] = 0.0;
    } elseif ($composition_tuning[$compositionRatioKey] > 1) {
        $composition_tuning[$compositionRatioKey] = 1.0;
    }
}

// Derived so any tuning change invalidates downstream caches without manual edits.
$composition_tuning['thresholds_version'] = 'thr-' . substr(hash('sha256', json_encode([
    $composition_tuning['adjacency_char_gap'],
    $composition_tuning['window_max_entries'],
    $composition_tuning['window_max_chars'],
    $composition_tuning['similarity_threshold'],
    $composition_tuning['sentence_dup_threshold'],
    $composition_tuning['flag_repeated_citations'],
    $composition_tuning['flag_same_heading_proximity'],
    $composition_tuning['same_heading_gap_chars'],
])), 0, 10);

// How long each publish's composition files are kept (in days; 0 keeps them forever).
// Every publish deletes expired files in its own document folder:
//   working_files_days  the .composition/ working files (prescan, screening, settled
//                       markdown, ...); only the run that wrote them reads them.
//   reports_days        the Report_Composition*.md diagnostics in the folder's reports/,
//                       which members can see. Older copies remain in off-site backups.
$composition_retention = [
    'working_files_days' => getenv('COMPOSITION_WORKING_FILES_DAYS') !== false ? (int)getenv('COMPOSITION_WORKING_FILES_DAYS') : 30,
    'reports_days'       => getenv('COMPOSITION_REPORTS_DAYS') !== false ? (int)getenv('COMPOSITION_REPORTS_DAYS') : 90,
];

// Secrets must come from environment variables, not source-controlled files.
$ai_api_key = (string)getenv('AI_API_KEY');  // Required for AI features; set via .env or platform secrets
$ai_api_base = getenv('AI_API_BASE') ?: "https://api.anthropic.com/v1";
$ai_timeout_secs = (int)(getenv('AI_TIMEOUT_SECS') ?: 45);

// Optional debug artifact: save raw AI extraction responses to
// Govdoc_Modified/[topic].analysis.txt for inspection.
$save_govdoc_analysis_raw = strtolower(trim((string)(getenv('SAVE_GOVDOC_ANALYSIS') ?: '0')));
$save_govdoc_analysis = in_array($save_govdoc_analysis_raw, ['1', 'true', 'yes', 'on'], true);

// Keep only the most recent N extraction run-history files per association.
$govdoc_run_history_limit = (int)(getenv('GOVDOC_RUN_HISTORY_LIMIT') ?: 100);
if ($govdoc_run_history_limit < 1) {
    $govdoc_run_history_limit = 1;
}

// Optional governing-document conflict patterns used by govdoc extraction to
// catch recurring defects even when AI output is incomplete.
// Disabled by default until a truly jurisdiction-safe pattern set exists.
$govdoc_conflict_patterns = [];
$govdocConflictPatternsPath = __DIR__ . '/src/govdoc_conflict_patterns.json';
if (is_file($govdocConflictPatternsPath)) {
    $rawGovdocConflictPatterns = json_decode((string)@file_get_contents($govdocConflictPatternsPath), true);
    if (is_array($rawGovdocConflictPatterns)) {
        $govdoc_conflict_patterns = $rawGovdocConflictPatterns;
    }
}

// Provider client loader.
$providerClientClass = '\\HOAKit\\AI\\ProviderAiClient';
if (!class_exists($providerClientClass)) {
    $aiDependencyFiles = [
        __DIR__ . '/src/AI/AiClientInterface.php',
        __DIR__ . '/src/AI/AbstractAiClient.php',
    ];
    foreach ($aiDependencyFiles as $depPath) {
        if (file_exists($depPath)) {
            require_once $depPath;
        }
    }

    $providerClientFallbacks = [
        __DIR__ . '/src/AI/ProviderAiClient.php',
    ];
    foreach ($providerClientFallbacks as $fallbackPath) {
        if (file_exists($fallbackPath)) {
            require_once $fallbackPath;
            if (class_exists($providerClientClass)) {
                break;
            }
        }
    }
}

/**
 * Return the configured AI provider key used throughout the application.
 */
function getConfiguredAiProvider(): string
{
    global $ai_provider;

    $provider = strtolower(trim((string)($ai_provider ?? 'anthropic')));
    if ($provider !== '') {
        return $provider;
    }

    $configs = getAiProviderRuntimeConfigs();
    $firstProvider = array_key_first($configs);
    return is_string($firstProvider) && $firstProvider !== '' ? $firstProvider : 'anthropic';
}

/**
 * Runtime AI provider configuration keyed by provider name.
 * Add new providers here so credential/base URL selection stays centralized.
 */
function getAiProviderRuntimeConfigs(): array
{
    global $ai_api_key, $ai_api_base, $ai_timeout_secs;

    return [
        'anthropic' => [
            'client_class' => \HOAKit\AI\ProviderAiClient::class,
            'api_key' => (string)$ai_api_key,
            'base_url' => (string)$ai_api_base,
            'timeout_secs' => (int)$ai_timeout_secs,
        ],
    ];
}

/**
 * Provider-specific runtime settings for the active configured AI provider.
 */
function getConfiguredAiProviderConfig(?string $providerOverride = null): array
{
    $provider = strtolower(trim((string)($providerOverride ?? getConfiguredAiProvider())));
    $configs = getAiProviderRuntimeConfigs();

    if (isset($configs[$provider]) && is_array($configs[$provider])) {
        return $configs[$provider];
    }

    $fallback = reset($configs);
    if (!empty($fallback)) {
        return $fallback;
    }

    return [
        'client_class' => '',
        'api_key' => '',
        'base_url' => '',
        'timeout_secs' => 30,
    ];
}

/**
 * Build the currently configured AI client using centralized provider config.
 * Optional model override lets callers switch between default and legal models
 * without hard-coding provider selection logic at the call site.
 */
function makeConfiguredAiClient(?string $modelOverride = null, ?int $timeoutOverride = null): \HOAKit\AI\AiClientInterface
{
    global $ai_model, $ai_model_strategy;

    $provider = getConfiguredAiProvider();
    // Callers pass '' to mean "no override"; treating it as a model name left the client unconfigured.
    $model = trim((string)($modelOverride ?? ''));
    if ($model === '') $model = trim((string)($ai_model ?? ''));
    $providerConfig = getConfiguredAiProviderConfig($provider);

    if ($timeoutOverride !== null && $timeoutOverride > 0) {
        $providerConfig['timeout_secs'] = max((int)($providerConfig['timeout_secs'] ?? 30), $timeoutOverride);
    }

    return \HOAKit\AI\AiClientFactory::makeFromConfig(
        $provider,
        $providerConfig,
        $model,
        (string)$ai_model_strategy
    );
}

$educational_organizations = [
    'null' => [],
    'cai' => [
        'edu_org' => 'Community Associations Institute',
        'edu_org_abbrev' => 'CAI',
        'edu_org_logo' => 'logo-cai.png',
    ],
    'cai_bay' => [
        'edu_org' => 'Community Associations Institute, Bay Area/Central California Chapter',
        'edu_org_abbrev' => 'CAI-BayCen',
        'edu_org_logo' => 'logo-cai-bay.png',
    ],
    'echo' => [
        'edu_org' => 'Educational Community for HOA Homeowners',
        'edu_org_abbrev' => 'ECHO',
        'edu_org_logo' => 'logo-echo.png',
    ],
];
$default_edu_id = 'cai';

$session_timeout = 2 * 60 * 60; // Logout timeout duration in seconds (2 hours)
$timeout_duration = $session_timeout; // Legacy alias
$min_password_length = 8; // Minimum password length
$dlg_width_normal = "560px";    // For nominal messaging
$fix_validation_debounce_ms = 500; // Debounce for live fix validation (ms)
$enable_live_fix_validation = true; // Enable live validation while editing expressions
$refresh_badges_on_apply_fix = true; // Refresh validation badges only after Apply Fix succeeds

// Reference preview scroll anchoring (px from top of preview pane)
// Used by Jurisdiction Context Engine Preview Prev/Next navigation.
$reference_preview_target_anchor_px = (int)(getenv('REFERENCE_PREVIEW_TARGET_ANCHOR_PX') ?: 300);
if ($reference_preview_target_anchor_px < 0) {
    $reference_preview_target_anchor_px = 0;
} elseif ($reference_preview_target_anchor_px > 1000) {
    $reference_preview_target_anchor_px = 1000;
}

// Side-by-side editor/preview slows performance on large files; limit size for side-by-side
$side_by_side_size_limit = 50; // Max file size in KB for side-by-side editor/preview;
$search_highlight_limit = 100; // Max file size in KB for search highlighting; (larger files may be slow)
define('MAX_FILE_SIZE_MB', 5); // Maximum file size in bytes (5 MB)
$max_file_size_bytes = constant('MAX_FILE_SIZE_MB') * 1024 * 1024; // Maximum file size in bytes (5 MB)
$max_expression_size = 1000; // Maximum size of expressions in characters
$max_doc_eval_time_secs = 240; // Maximum time to evaluate document expressions in seconds (4 minutes)
$auto_save_interval_mins = 0; // Auto-save interval in minutes; 0 to disable

// Governing-document AI-assisted field completion (AI-only; regex extraction retired)
$governing_suggestions_config = [
    // Minimum AI confidence required to auto-complete an EMPTY field.
    // The AI is instructed to omit unknowns, so anything it returns is a real
    // reading; this floor simply guards against low-confidence guesses. Empty
    // is safer than wrong — a field below this floor is left blank for the user.
    'min_confidence' => 0.5,
    // Prominent banner shown above the form once one or more empty fields have
    // been completed from an AI analysis of the user's uploaded documents.
    'banner_message' => 'Some fields below may have been completed from an AI analysis of your uploaded documents. AI can make mistakes so please review each completed field and make corrections as needed. Then proceed to complete the remaining fields. You may click the "Save Profile" button at any time to save your entries.',
    // Uploaded governing docs retention window in months.
    // 0 disables automatic deletion.
    'retention_months' => 12,
    // User-facing warning shown when previously uploaded governing docs were
    // removed by retention and must be uploaded again.
    'retention_warning_message' => 'Your previously uploaded CC&Rs/Bylaws files were removed after the retention period. Please upload them again if you want AI-assisted profile completion from governing documents.',
];

$template_hoainfo_simple = "{formal_name}; {assn_type} association with {num_homes} {dwelling_type}s; {num_directors} directors";
$template_hoainfo = "{formal_name}{incorporated ? ', a ' + state + ' corporation' : ''}; {assn_type} association with {num_homes} {dwelling_type}s; {num_directors} directors";


$untitledName = "untitled.md"; // Default name for new document
$miscArea = "miscFiles/"; // Name of folder for user to create/edit files not established by publications
$customYAMLfileEnding = "_YAML.yaml"; // Name of custom YAML file (new default)

// Activity configuration - single source of truth
// Enhanced structure with enabling conditions and mode-specific rules
$app_activities = [
    "profile" => [
        "id" => "profile",
        "position" => 0,
        "enabled" => [
            "normal" => true,    // Always enabled in normal mode
            "author" => true     // Always enabled in author mode
        ]
    ],
    "create" => [
        "id" => "create",
        "position" => 1,
        "enabled" => [
            "normal" => true,    // Always enabled in normal mode (Create Documents)
            "author" => true     // Always enabled in author mode (Create Templates)
        ]
    ],
    "edit" => [
        "id" => "edit",
        "position" => 2,
        "enabled" => [
            "normal" => true,    // Always enabled in normal mode (Edit Documents)
            "author" => true     // Always enabled in author mode (Test & Publish)
        ]
    ],
    "publish" => [
        "id" => "publish",
        "position" => 3,
        "enabled" => [
            "normal" => true,    // Always enabled in normal mode (Publish Documents)
            "author" => "conditional"  // Conditional in author mode (Package & Publish Templates)
        ],
        "enable_condition" => [
            "author" => "hasValidPackageForCurrentTemplate"  // Function name to check
        ]
    ],
    "package-publish" => [
        "id" => "package-publish",
        "position" => 4,
        "enabled" => [
            "normal" => false,   // Not used in normal mode
            "author" => "conditional"  // Conditional in author mode
        ],
        "enable_condition" => [
            "author" => "hasValidPackageForCurrentTemplate"  // Function name to check
        ]
    ]
];

// Backward compatibility: Extract simple array for existing code
$app_activities_simple = ["profile", "create", "edit", "publish", "package-publish"];

define('APP_ROOT', dirname(__DIR__)); // This is app root, one level up from docs_factory
// Other paths based on APP_ROOT
$docs_factory_segment = "docs_factory/";
$userfiles_segment = $docs_factory_segment . "userfiles/";
$documents_area_segment = "documents/";
$templates_area_segment = "templates/";
$utilities_segment = $docs_factory_segment . "utilities/";
$kit_images_segment = $docs_factory_segment . "images/";
$publications_segment = $docs_factory_segment . "publications/";
$pub_authors_segment = $publications_segment . "authors/";  // Contains author templates approved for sharing
$authorfiles_segment = $docs_factory_segment . "authorfiles/";  // Contains author templates in ddevelopment
$gendocs_segment = $docs_factory_segment . "gendocs/";
$cover_templates_segment = $publications_segment . "cover_templates/"; // Global cover templates
$css_folder_segment = $gendocs_segment . "css-md/"; // CSS folder
$pub_images_common_segment = $publications_segment . "images-common/";
$utilities_file = "file_functions.php"; // Name of utilities file

// Absolute file system paths
$path_userfiles = APP_ROOT . '/' . $userfiles_segment;
$path_utilities = APP_ROOT . '/' . $utilities_segment;
$path_kit_images = APP_ROOT . '/' . $kit_images_segment;
$path_publications = APP_ROOT . '/' . $publications_segment;
$path_pub_authors = APP_ROOT . '/' . $pub_authors_segment;
$path_authorfiles = APP_ROOT . '/' . $authorfiles_segment;
$path_pub_images_common = APP_ROOT . '/' . $pub_images_common_segment;
$path_gendocs_abs = APP_ROOT . '/' . $gendocs_segment; // For server-side use
$path_cover_templates_global = APP_ROOT . '/' . $cover_templates_segment;
$path_css_folder_abs = APP_ROOT . '/' . $css_folder_segment; // CSS folder absolute path

$path_file_utils = $path_utilities . $utilities_file; // This is an ABSOLUTE file system path

// URL paths (relative to web root, or absolute if you have a base URL defined)
// Use protocol-relative or absolute URLs for HTTPS compatibility
$host = $_SERVER['HTTP_HOST'] ?? 'hoadirectorssurvivalkit:8890';
$protocol = resolveAppProtocol($host);
$url_base = $protocol . '://' . $host . '/'; // Full absolute URL with protocol
$url_publications = $url_base . $publications_segment; // Base URL for publications
$url_utilities_relative = $utilities_segment; // Relative to web root
$url_kit_images_relative = $kit_images_segment;

$url_path_file_utils = $url_base . $url_utilities_relative . $utilities_file;
$url_path_kit_images = $url_base . $url_kit_images_relative; // Used by publications.php
$url_cover_templates_global = $url_base . $cover_templates_segment;
$convert_util = $url_base . $url_utilities_relative . "convert_md.php";
$url_load_json_profile = $url_base . $url_utilities_relative . "load_json_profile.php";
$url_save_json_profile = $url_base . $url_utilities_relative . "save_json_profile.php";
$url_symfony_processor = $url_base . $url_utilities_relative . "symfony_expression_processor.php"; // Symfony expression processor

// PUBLICATIONS author path helper functions
// These functions create paths for published templates in /publications/authors/[author_ID]/
// (Renamed from getAuthor* functions to clarify they're for publications, not authorfiles)
function getPubAuthorBasePath($author_id)
{
    global $path_pub_authors;
    return $path_pub_authors . $author_id . '/';
}

function getPubAuthorTemplatesPath($author_id)
{
    global $templates_area_segment;
    return getPubAuthorBasePath($author_id) . $templates_area_segment;
}

function getPubAuthorTemplatePath($author_id, $template_name)
{
    return getPubAuthorTemplatesPath($author_id) . $template_name . '/';
}

function getPubAuthorTemplateUrl($author_id, $template_name)
{
    global $url_base, $pub_authors_segment, $templates_area_segment;
    return $url_base . $pub_authors_segment . $author_id . '/' . $templates_area_segment . $template_name . '/';
}

// AUTHORFILES template path functions for Author mode
// These functions create paths for templates under development in /authorfiles/[author_ID]/
function getAuthorfilesTemplatesPath($author_id)
{
    global $path_authorfiles, $templates_area_segment;
    return $path_authorfiles . $author_id . '/' . $templates_area_segment;
}

/**
 * Author-level legal packages directory.
 * Located at /authorfiles/{author_id}/legal_packages/ (sibling to /templates/, not nested
 * inside it) because legal packages are an author-level resource, not a template artifact.
 */
function getAuthorfilesLegalPackagesPath($author_id)
{
    global $path_authorfiles;
    return $path_authorfiles . $author_id . '/legal_packages/';
}

function getAuthorfilesTemplateBasePath($author_id, $template_name)
{
    return getAuthorfilesTemplatesPath($author_id) . $template_name . '/';
}

function getAuthorfilesTemplateBaseUrl($author_id, $template_name)
{
    global $url_base, $authorfiles_segment, $templates_area_segment;
    return $url_base . $authorfiles_segment . $author_id . '/' . $templates_area_segment . $template_name . '/';
}

// Publication path resolution with Author Mode support  
function resolvePublicationPathFromDB($conn, $pub_id)
{
    // Defensive: config.php loads in some minimal CLI contexts where Composer's
    // autoloader may not be required yet, so fall back to raw mysqli if unavailable.
    if (class_exists(\HOAKit\Db::class)) {
        $row = \HOAKit\Db::fetchOne('SELECT pub_filename, pub_author_ID FROM publications WHERE pub_id = ?', [$pub_id]);
    } else {
        $query = "SELECT pub_filename, pub_author_ID FROM publications WHERE pub_id = ?";
        $stmt = mysqli_prepare($conn, $query);
        mysqli_stmt_bind_param($stmt, "s", $pub_id);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $row = mysqli_fetch_assoc($result) ?: null;
    }

    if ($row) {
        // Extract folder name from pub_filename: remove .md extension, then replace spaces with underscores
        $folder_name = !empty($row['pub_filename'])
            ? str_replace(' ', '_', pathinfo($row['pub_filename'], PATHINFO_FILENAME))
            : 'untitled';

        // Check if we're in Author Mode and have a pub_author_ID
        if (
            hoaIsAuthorMode() && !empty($row['pub_author_ID'])
        ) {
            // Use authorfiles template structure when in Author Mode
            return getAuthorfilesTemplateBasePath($row['pub_author_ID'], $folder_name);
        } else {
            // Use publications template structure when in Normal Mode
            return getPubAuthorTemplatePath($row['pub_author_ID'] ?? OUR_AUTHOR_ID, $folder_name);
        }
    }

    return null; // Publication not found
}

$imageFormats = ["jpg", "jpeg", "gif", "png", "webp", "pdf", "svg", "bmp", "tiff", "ico"]; // Image formats
$editableFormats = ["md", "txt", "rmd"]; // Formats that can be edited in the editor

$publish_config = [
    'feature_flags' => [
        // Global kill-switch for experimental document indexing.
        // Keep false until auto-index workflow and UX are finalized.
        'index_enabled' => false
    ],
    'supported_formats' => [
        'docx' => [
            'engine' => 'rmarkdown',
            'format' => 'word_document',
            'ext' => 'docx',
            'display_name' => 'Word (.docx)'
        ],
        'html' => [
            'engine' => 'rmarkdown',
            'format' => 'html_document',
            'ext' => 'html',
            'display_name' => 'Web (.html)'
        ],
        'pdf' => [
            'engine' => 'rmarkdown',
            'format' => 'pdf_document',
            'ext' => 'pdf',
            'display_name' => 'PDF (.pdf)'
        ],
        'latex' => [
            'engine' => 'rmarkdown',
            'format' => 'latex_document',
            'ext' => 'tex',
            'display_name' => 'LaTeX (.tex)'
        ]
    ],
    'file_extensions' => [
        'markdown' => '.md',
        'rmarkdown' => '.rmd'
    ],
    'temp_patterns' => [
        // File suffixes for temporary files
        'generated' => '.Rmd',  // Use .Rmd for generated files
        'temp_edited' => '_TEMP_EDITED.Rmd',
        // File/folder prefixes for temporary items
        'temp_prefix' => 'temp_',  // Files/folders beginning with 'temp_'
        'temp_suffix' => '_temp',  // Files/folders ending with '_temp'  
        'test_files' => 'test_',   // Files/folders containing 'test_' prefix  
        'template_test' => 'template_test.md', // Template testing file
        'debug_files' => 'debug_', // Files/folders containing 'debug_' prefix
        'customized' => 'Customized_', // Files/folders containing 'customized_' prefix
        // R/RMarkdown generated files and folders
        'rmd_temp_files' => '_files',  // Companion folders for HTML output (e.g., document_files/)
        'rmd_cache' => '_cache'        // RMarkdown cache folders
    ],
    'packaging_rules' => [
        // Selective inclusion approach - only include specified files/folders (Author mode)
        'method' => 'selective_inclusion',  // Use selective inclusion instead of exclusion
        'include_root_files' => [          // File types to include from template root
            'md' => 'all',                 // ALL .md files (templates may use include() function)
            'yaml' => '_YAML.yaml'         // YAML configuration files ending in _YAML.yaml
        ],
        'include_folders' => [             // Specific folders to include entirely
            'images-md',                   // Include entire images-md/ folder and contents
            'css-md'                       // Include entire css-md/ folder and contents
        ],
        'examples_folder' => [             // Files to move into examples/ folder
            'folder_name' => 'examples',   // Target folder name
            'source_extensions' => ['pdf'],  // PDF examples to copy from the template root
            'purpose' => 'Allow normal users to view example document outputs'
        ],
        'scan_method' => 'non_recursive',  // Scan only root level to avoid package recursion
        'benefits' => [
            'Prevents recursive package inclusion',
            'Ensures clean, predictable package contents',
            'Eliminates need for complex exclusion patterns'
        ]
    ],
    'cleanup_config' => [
        // Daily housekeeping on the production server (docs_factory/utilities/housekeeping.php,
        // scheduled by ./server-ops.sh setup). Developer machines (APP_ENV other than
        // 'production' in .env) keep test-publish output indefinitely.
        'test_output_days' => APP_ENV === 'production' ? 60 : 0, // Days to keep test-publish output (0 = forever)
        'test_output_extensions' => ['html', 'pdf', 'docx', 'tex'], // Output files at the top of a template folder, plus its *_files/ assets
        'temp_file_max_age' => 60 * 60 * 24,  // Seconds to keep HTML download packages (documents/temp/html_pkg_*)
        'test_debug_file_max_age' => 60 * 30, // Seconds to keep *_pre-optimized.md debug snapshots
        'auto_cleanup_enabled' => true,     // Remove conversion intermediates (temporary input, .tex) after each conversion
        'preserve_debug_files' => false,     // Keep conversion intermediates when $debug = true
    ],
    'timeout_config' => [
        // Document conversion timeouts (in seconds)
        'pdf_conversion_timeout' => 180,     // 3 minutes for PDF conversion
        'template_conversion_timeout' => 90, // 90 seconds for template processing conversions
        'standard_conversion_timeout' => 30, // 30 seconds for other formats

        // File system stability delays (in microseconds) 
        'file_stability_delay_pre' => 500000,  // 0.5 seconds before conversion
        'file_stability_delay_post' => 1000000, // 1 second after conversion
        'file_settle_delay' => 500000,         // 0.5 seconds for file settling

        // HTTP request timeouts (in milliseconds)
        'ajax_request_timeout' => 2000,      // 2 seconds for AJAX requests
        'retry_delay_base' => 2000,          // Base retry delay for failed operations
        'retry_delay_latex' => 1000,         // Shorter delay for LaTeX error recovery
        'retry_delay_race' => 4000,          // Longer delay for race condition recovery
        'validation_retry_delay' => 250,     // Quick retry for validation requests

        // Session and authentication timeouts (in seconds)
        'session_timeout' => $session_timeout            // Single source of truth for session timeout
    ],
    'yaml_defaults' => [
        'title' => '',
        'subtitle' => '',
        'author' => '',
        'date' => '',
        'accent_color' => '#1e3a5f',
        'titlepage' => 'yes',
        'toc' => '',
        'toc_depth' => '',
        'toc_float' => '',
        'toc_separate' => '',
        'sectionator' => [
            'hdg_label_size' => 'normal',
            'hdg_sep' => '\_--\_',
            'numbering' => false
        ],
        'imageplacement' => [
            'cap_label' => 'Figure',
            'cap_text_style' => 'italic',
            'pdf:h_padding' => '.2in',
            'pdf:cap_text_size' => 'small'
        ],
        'geometry' => [
            'left' => '1in',
            'right' => '1in',
            'top' => '1in',
            'bottom' => '1in',
            'footskip' => '1cm'
        ]
    ],

    'output_formats' => [
        'word_document',
        'html_document',
        'pdf_document'
    ],
    'field_conditions' => [
        'toc_float' => [
            'enabled_when' => ['format' => ['html']],  // Only enabled for HTML format AND when TOC is enabled
            'label' => 'Floating TOC',
            'type' => 'checkbox',
            'description' => 'Make table of contents float on the side (HTML only, requires TOC to be enabled)'
        ],
        'titlepage' => [
            'enabled_when' => ['format' => ['pdf']],  // Only enabled for pdf format
            'label' => 'Title Page',
            'type' => 'checkbox',
            'description' => 'Create separate title page (pdf only)'
        ],
        'toc_separate' => [
            'enabled_when' => ['toc' => true],  // Only enabled when TOC is enabled
            'label' => 'Separate Page',
            'type' => 'checkbox',
            'description' => 'Put table of contents on its own page'
        ]
    ],

    'messages' => [
        'no_publications' => 'Please select at least one publication to publish.',
        'loading_properties' => '', // Empty - no message for normal operation
        'saving_properties' => '',  // Empty - no message for normal operation
        'processing_items' => '',   // Empty - no message for normal operation
        'publish_complete' => '',   // Empty - no message for successful completion
        'publish_with_errors' => 'Publishing process completed with one or more errors.'
    ]
];

// APP_ENV=production always forces safe error handling regardless of $debug, since $debug
// is a hardcoded source flag rather than an environment/deployment switch.
if (APP_ENV === 'production' || $debug) {
    error_reporting(E_ALL);
    ini_set('display_errors', 0);  // Don't display errors in output (breaks JavaScript)
    ini_set('log_errors', 1);      // Log errors to PHP error log instead
} else {
    error_reporting(0);
    ini_set('display_errors', 0);
}

// Check if the user is logged in
if (isset($_SESSION['user_email'])) {
    // Check if the last activity time is set
    if (isset($_SESSION['last_activity'])) {
        // Calculate the inactivity duration
        $inactivity_duration = time() - $_SESSION['last_activity'];

        // If the inactivity duration exceeds the timeout duration, log out the user
        if ($inactivity_duration > $session_timeout) {
            // Destroy the session
            session_unset();
            session_destroy();
            header("Location: /pages/login.php");  // Redirect to the login page or home page
            exit();
        }
    }

    // Update the last activity time
    $_SESSION['last_activity'] = time();
}

if (!isset($_SESSION['homepage'])) { // If homepage not yet determined
    $host = $_SERVER['SERVER_NAME'] ?? 'localhost';
    $protocol = resolveAppProtocol($host);
    $serverPort = (string)($_SERVER['SERVER_PORT'] ?? '80'); // Unset when run from the command line
    $port = ($serverPort != '80' && $serverPort != '443') ? ':' . $serverPort : '';
    $_SESSION['homepage'] = $protocol . '://' . $host . $port . '/pages/profiler_form.php'; // Get home page url
}


// ==============================
// HSB-BASED COLOR THEMING SYSTEM
// ==============================

// DOCUMENT THEME COLOR DEFINITIONS
/* $accent_darkest_brightness = 0.3; // Darkest brightness for accent colors
$accent_darker_brightness = 0.5; // Darker brightness for accent colors
$accent_dark_brightness = 0.7;   // Dark brightness for accent colors
$accent_medium_brightness = 0.8;  // Base brightness for accent colors
$accent_light_brightness = 0.9;  // Light brightness for accent colors
$accent_lighter_brightness = 0.95; // Lighter brightness for accent
$accent_lightest_brightness = 1; // Lightest brightness for accent colors

$accent_darkest_brightness_dev = 0.2; // Darkest brightness for dev accent colors
$accent_darker_saturation = 0.7; // Darker brightness for accent colors
$accent_dark_saturation = 0.7;   // Dark saturation for accent colors
$accent_medium_saturation = 0.7;  // Base saturation for accent colors
$accent_light_saturation = 0.5;  // Light saturation for accent colors
$accent_lighter_saturation = 0.2; // Lighter saturation for accent colors
$accent_lightest_saturation = 0.1; // Lightest saturation for accent colors
 */
$accent_darkest_brightness = 0.3; // Darkest brightness for accent colors
$accent_darker_brightness = 0.45; // Darker brightness for accent colors
$accent_dark_brightness = 0.6;   // Dark brightness for accent colors
$accent_medium_brightness = 0.7;  // Base brightness for accent colors
$accent_light_brightness = 0.85;  // Light brightness for accent colors
$accent_lighter_brightness = 0.95; // Lighter brightness for accent
$accent_lightest_brightness = 1; // Lightest brightness for accent colors

$accent_darkest_brightness_dev = 0.2; // Darkest brightness for dev accent colors
$accent_darker_saturation = 0.7; // Darker brightness for accent colors
$accent_dark_saturation = 0.7;   // Dark saturation for accent colors
$accent_medium_saturation = 0.7;  // Base saturation for accent colors
$accent_light_saturation = 0.4;  // Light saturation for accent colors
$accent_lighter_saturation = 0.15; // Lighter saturation for accent colors
$accent_lightest_saturation = 0.1; // Lightest saturation for accent colors

// SCREEN THEME COLORS
$color_inactive = "#999"; // Color for inactive files
$color_dev = "#884f00"; // Color indicating development-related files

// Normal mode colors (blue theme) - HSB: 210°, 68%, 37% base
$color_dark_norm = "hsl(214, 67%, 35%)";      // HSB: 210°, 68%, 37% - Dark blue for headers, primary elements (restored to original dark version)
$color_medium_norm = "#3a7adbff";    // HSB: 210°, 72%, 63% - Medium blue for secondary elements  
$color_light_norm = "#7fbbffff";     // HSB: 210°, 67%, 89% - Light blue for accents, highlights
$color_lightest_norm = "#e8f2ff";  // HSB: 210°, 10%, 100% - Very light blue background for black text

// Dev mode colors (brown-orange theme) - HSB: 30°, 85%, 53% base (coordinated with existing $color_dev)
$color_dark_dev = "#884f00";       // HSB: 30°, 100%, 53% - Your existing dev color (darker brown-orange)
$color_medium_dev = "#b66417ff";     // HSB: 30°, 87%, 63% - Medium dev color for secondary elements
$color_light_dev = "#dd945cff";      // HSB: 30°, 77%, 72% - Lighter complementary dev color
$color_lightest_dev = "#fdf5e8";   // HSB: 30°, 10%, 99% - Very light orange-brown background for black text

// Color transformation constants for CSS filters
$hue_shift_blue_to_orange = 45;    // Degrees to shift blue (210°) to orange (30°): 210° - 30° = 180°, but 45° works better visually
$saturation_boost_dev = 1.2;       // Boost saturation for dev mode
$brightness_boost_dev = 1.1;       // Slight brightness increase for dev mode

// Universal colors (used in both modes)
$color_success = "#2ecc71";        // HSB: 145°, 79%, 80% - Green for success states
$color_warning = "#f39c12";        // HSB: 35°, 92%, 95% - Orange for warnings
$color_error = "#e74c3c";          // HSB: 6°, 74%, 91% - Red for errors
$color_info = "#3498db";           // HSB: 204°, 76%, 86% - Blue for information
$color_neutral = "#95a5a6";        // HSB: 184°, 12%, 65% - Gray for neutral states

// Background and text colors
$color_bg_light = "#ffffff";       // HSB: 0°, 0%, 100% - White background
$color_bg_medium = "#f8f9fa";      // HSB: 210°, 3%, 98% - Light gray background
$color_bg_dark = "#343a40";        // HSB: 210°, 17%, 25% - Dark background
$color_text_primary = "#212529";   // HSB: 210°, 16%, 16% - Primary text color
$color_text_secondary = "#6c757d"; // HSB: 210°, 14%, 49% - Secondary text color
$color_text_light = "#ffffff";     // HSB: 0°, 0%, 100% - Light text for dark backgrounds

// Border and accent colors
$color_border_light = "#dee2e6";   // HSB: 210°, 5%, 90% - Light borders
$color_border_medium = "#adb5bd";  // HSB: 210°, 9%, 74% - Medium borders
$color_border_dark = "#495057";    // HSB: 210°, 15%, 34% - Dark borders

// Legacy color mappings for backward compatibility
$color_primary = $color_medium_norm;      // Primary color in normal mode
$color_primary_dev = $color_medium_dev;   // Primary color in dev mode

// ==============================
// THEME HELPER FUNCTIONS
// ==============================

/**
 * Get the current theme mode class for body element
 * @return string 'author-mode' or 'normal-mode'
 */
function getThemeClass()
{
    return (hoaIsAuthorMode()) ? 'author-mode' : 'normal-mode';
}

/**
 * Get theme-appropriate color for a given type
 * @param string $type Color type: 'primary', 'secondary', 'light', 'dark'
 * @return string Hex color value
 */
function getThemeColor($type)
{
    global $color_primary, $color_primary_dev, $color_light_norm, $color_light_dev,
        $color_dark_norm, $color_dark_dev, $color_medium_norm, $color_medium_dev,
        $color_lightest_norm, $color_lightest_dev;

    // Check for author mode using the same session checking as other parts of the system
    $is_author = hoaIsAuthorMode();

    switch ($type) {
        case 'primary':
            return $is_author ? $color_primary_dev : $color_primary;
        case 'secondary':
        case 'medium':
            return $is_author ? $color_medium_dev : $color_medium_norm;
        case 'light':
            return $is_author ? $color_light_dev : $color_light_norm;
        case 'lightest':
            return $is_author ? $color_lightest_dev : $color_lightest_norm;
        case 'dark':
            return $is_author ? $color_dark_dev : $color_dark_norm;
        default:
            return $is_author ? $color_primary_dev : $color_primary;
    }
}

/**
 * Generate CSS custom properties for current theme
 * @return string CSS custom property declarations
 */
function generateThemeCSS()
{
    // Check for author mode using the same session checking as other parts of the system
    $is_author = hoaIsAuthorMode();
    return "
        :root {
            --theme-primary: " . getThemeColor('primary') . ";
            --theme-secondary: " . getThemeColor('secondary') . ";
            --theme-light: " . getThemeColor('light') . ";
            --theme-dark: " . getThemeColor('dark') . ";
        }
    ";
}

/**
 * Get the appropriate area segment based on current mode
 * @return string "templates/" for Author mode, "documents/" for Normal mode
 */
function getAreaSegment()
{
    global $documents_area_segment, $templates_area_segment;

    // Check for author mode using the same session checking as other parts of the system
    $is_author = hoaIsAuthorMode();

    return $is_author ? $templates_area_segment : $documents_area_segment;
}

/**
 * Get the appropriate base path for file operations based on current mode
 * @param string $user_id The user/association ID or author ID
 * @return string Full path to the appropriate base directory
 */
function getFileOperationBasePath($user_id)
{
    global $path_userfiles, $path_authorfiles;

    // Check for author mode using the same session checking as other parts of the system
    $is_author = hoaIsAuthorMode();

    if ($is_author) {
        // For author mode, use authorfiles with the author_id
        $author_id = isset($_SESSION['author_id']) ? $_SESSION['author_id'] : $user_id;
        return getAuthorfilesTemplatesPath($author_id);
    } else {
        // For normal mode, use userfiles with the assn_id
        return $path_userfiles . $user_id . '/' . getAreaSegment();
    }
}

/**
 * Storage for governing-document inputs and derived test-publish data.
 */
function getGoverningDataRoot(string $assnId): string
{
    global $path_userfiles, $path_authorfiles;

    if (!hoaIsAuthorMode()) {
        return rtrim((string)$path_userfiles, '/') . '/' . $assnId;
    }

    if (!preg_match('/^[A-Za-z0-9]{14,128}$/D', $assnId) || empty($_SESSION['author_id'])) {
        throw new InvalidArgumentException('A saved test profile with a valid association ID is required.');
    }
    return rtrim((string)$path_authorfiles, '/') . '/' . $_SESSION['author_id'] . '/test_profile_inputs/' . $assnId;
}

// For testing pre-publish validation checks. Normally false (0); set to true to force a fresh validation run on every request.
$validation_timing_enabled_raw = strtolower(trim((string)(getenv('VALIDATION_TIMING_ENABLED') ?: '0')));
$validation_timing_enabled = $debug || in_array($validation_timing_enabled_raw, ['1', 'true', 'yes', 'on'], true);
$validation_force_fresh_enabled_raw = strtolower(trim((string)(getenv('VALIDATION_FORCE_FRESH') ?: '0')));
$validation_force_fresh_enabled = in_array($validation_force_fresh_enabled_raw, ['1', 'true', 'yes', 'on'], true);
$validation_detailed_include_checks_raw = strtolower(trim((string)(getenv('VALIDATION_DETAILED_INCLUDE_CHECKS') ?: '0')));
$validation_detailed_include_checks = in_array($validation_detailed_include_checks_raw, ['1', 'true', 'yes', 'on'], true);
$validation_expression_cap = (int)(getenv('VALIDATION_EXPRESSION_CAP') ?: 400);
if ($validation_expression_cap < 50) {
    $validation_expression_cap = 50;
} elseif ($validation_expression_cap > 5000) {
    $validation_expression_cap = 5000;
}

// Batched expression evaluation sends many template expressions per request instead of
// one HTTP round-trip each. Any error inside a batch falls back to per-expression
// evaluation so author-facing diagnostics and auto-fix suggestions stay precise.
$batch_expression_evaluation_raw = strtolower(trim((string)(getenv('BATCH_EXPRESSION_EVALUATION') ?: '1')));
$batch_expression_evaluation = in_array($batch_expression_evaluation_raw, ['1', 'true', 'yes', 'on'], true);
$expression_batch_size = (int)(getenv('EXPRESSION_BATCH_SIZE') ?: 50);
if ($expression_batch_size < 2) {
    $expression_batch_size = 2;
} elseif ($expression_batch_size > 250) {
    $expression_batch_size = 250;
}

// ==============================
// TEMPLATE INCLUDE SYSTEM
// ==============================

/**
 * Get search paths for template include files based on current mode
 * Normal mode: /publications/authors/[author_ID]/templates/[document_id]/
 * Author mode: /authorfiles/[author_ID]/templates/[document_id]/
 * 
 * @return array Array of absolute directory paths to search for include files
 */
function getIncludeFileSearchPaths(): array
{
    global $path_publications;

    $searchPaths = [];

    // Check if we're in Author mode
    if (
        hoaIsAuthorMode()
    ) {

        // Author mode: /authorfiles/[author_ID]/templates/[document_id]/
        // SECURITY: Only use session author_id, but gracefully handle missing session data
        $authorId = $_SESSION['author_id'] ?? null;
        if (!$authorId) {
            // SECURITY: Log the issue but don't grant access to developer directory
            error_log("Include paths: No author_id in session during author mode - returning limited search paths");
            // Fall through to return only the generic publications directory as fallback
        } else {
            $authorTemplatesBase = getAuthorfilesTemplatesPath($authorId);

            // Get all template directories for this author
            if (is_dir($authorTemplatesBase)) {
                $templateDirs = array_filter(glob($authorTemplatesBase . '*'), 'is_dir');
                foreach ($templateDirs as $templateDir) {
                    // The shared content library is never searched directly: templates use their
                    // own common/ copies, so author testing resolves includes as published packages do.
                    if (strcasecmp(basename($templateDir), 'common_content') === 0) continue;
                    $searchPaths[] = $templateDir . '/';
                }
            }
        }
    } else {
        // Normal mode: /publications/authors/[author_ID]/templates/[document_id]/
        $authorId = OUR_AUTHOR_ID;
        $publicationsTemplatesBase = APP_ROOT . '/docs_factory/publications/authors/' . $authorId . '/templates/';

        // Get all published template directories for this author  
        if (is_dir($publicationsTemplatesBase)) {
            $templateDirs = array_filter(glob($publicationsTemplatesBase . '*'), 'is_dir');
            foreach ($templateDirs as $templateDir) {
                $searchPaths[] = $templateDir . '/';
            }
        }
    }

    // Add generic publications directory as final fallback
    $searchPaths[] = APP_ROOT . '/docs_factory/publications/';

    return $searchPaths;
}

/**
 * Find and return the content of an include file
 * Supports both relative paths (../OtherTemplate/file.md) and simple filenames (file.md)
 * 
 * @param string $filename The filename to include (can include relative path like ../Dir/file.md)
 * @param string $currentTemplateDir The directory of the template file doing the include (optional)
 * @return array Array with 'found' (bool), 'content' (string), 'path' (string), 'error' (string)
 */
function findIncludeFile(string $filename, string $currentTemplateDir = ''): array
{
    // If we have a current template directory and filename contains path separators, resolve relative path
    if ($currentTemplateDir && (strpos($filename, '/') !== false || strpos($filename, '\\') !== false)) {
        // Resolve relative path from current template directory
        $resolvedPath = realpath($currentTemplateDir . '/' . $filename);

        if ($resolvedPath && is_file($resolvedPath) && is_readable($resolvedPath)) {
            // Security check: ensure resolved path is within allowed directories
            $authorfilesBase = APP_ROOT . '/docs_factory/authorfiles/';
            $publicationsBase = APP_ROOT . '/docs_factory/publications/';

            if (str_starts_with($resolvedPath, $authorfilesBase) || str_starts_with($resolvedPath, $publicationsBase)) {
                $content = file_get_contents($resolvedPath);
                if ($content !== false) {
                    error_log("✅ Include found via relative path: {$resolvedPath}");
                    return [
                        'found' => true,
                        'content' => $content,
                        'path' => $resolvedPath,
                        'error' => null
                    ];
                }
            } else {
                error_log("🚨 Security violation: Include path outside allowed directories: {$resolvedPath}");
                return [
                    'found' => false,
                    'content' => '',
                    'path' => '',
                    'error' => "Security violation: File path outside allowed directories"
                ];
            }
        }
    }

    // Fallback to simple filename search (no path traversal allowed)
    $filename = basename($filename);

    $searchPaths = getIncludeFileSearchPaths();

    // Try each search path
    foreach ($searchPaths as $basePath) {
        $filePath = $basePath . $filename;

        // Security check: ensure the resolved path is within allowed directories
        $realBasePath = realpath($basePath);
        if (!$realBasePath) {
            continue; // Skip if base path doesn't exist
        }

        $realFilePath = realpath($filePath);
        if (!$realFilePath) {
            continue; // File doesn't exist in this path
        }

        // Ensure file is within the base path (security check)
        if (!str_starts_with($realFilePath, $realBasePath)) {
            continue; // Security violation - skip
        }

        // Check if file exists and is readable
        if (is_readable($filePath)) {
            $content = file_get_contents($filePath);
            if ($content !== false) {
                return [
                    'found' => true,
                    'content' => $content,
                    'path' => $realFilePath,
                    'error' => null
                ];
            }
        }
    }

    // File not found in any search path
    return [
        'found' => false,
        'content' => '',
        'path' => '',
        'error' => "File '{$filename}' not found in any template directory"
    ];
}

/**
 * UNIFIED TEMPLATE FUNCTION DEFINITIONS - SINGLE SOURCE OF TRUTH
 * ============================================================================
 * This array defines ALL template functions once, generating:
 * 1. Clickable menu entries (_functions array)
 * 2. JavaScript function signatures for fallback evaluation
 * 3. Symfony ExpressionLanguage function registrations
 * 
 * Each function definition includes:
 * - name: Function name
 * - signature: Function call syntax with parameter names
 * - description: User-friendly description for tooltips
 * - example: Usage example for documentation
 * - parameters: Array of parameter definitions
 * - phpImplementation: PHP class method name (in TemplateExpressionHandler)
 * - jsImplementation: JavaScript function body for fallback
 * ============================================================================
 */
function getUnifiedTemplateFunctions(): array
{
    $functions = [
        'conditional' => [
            'name' => 'conditional',
            'signature' => 'expression ? "Text_if_true" : "Text_if_false"',
            'description' => 'Conditional text. If expression evaluates to true, returns first text; if false, returns second text.',
            'example' => '{state_abbr = "CA" ? "the Davis-Stirling Act" : "our state regulations"}',
            'parameters' => [
                ['name' => 'expression', 'type' => 'boolean', 'description' => 'Condition to evaluate'],
                ['name' => 'true_text', 'type' => 'string', 'description' => 'Text to return if true'],
                ['name' => 'false_text', 'type' => 'string', 'description' => 'Text to return if false']
            ],
            'phpImplementation' => null, // Built into Symfony ExpressionLanguage
            'jsImplementation' => null   // Built into JavaScript ternary operator
        ],

        'include' => [
            'name' => 'include',
            'signature' => 'include("filename")',
            'description' => 'Includes the contents of a file at this location.',
            'example' => 'include("myfile.md")',
            'parameters' => [
                ['name' => 'filename', 'type' => 'string', 'description' => 'Name of file to include']
            ],
            'phpImplementation' => 'includeFile',
            'jsImplementation' => 'return "[JavaScript include() not implemented - use full template processing]";'
        ],

        'valueExists' => [
            'name' => 'valueExists',
            'signature' => 'valueExists(variable_name)',
            'description' => 'Returns true if a field has a legitimate value. Pass the field value directly (no quotes).',
            'example' => 'valueExists(phone_number)',
            'parameters' => [
                ['name' => 'value', 'type' => 'any', 'description' => 'Value to check for existence']
            ],
            'phpImplementation' => 'valueExists',
            'jsImplementation' => 'return !!value;'
        ],

        'lengthOf' => [
            'name' => 'lengthOf',
            'signature' => 'lengthOf(variable_name)',
            'description' => 'Returns the length of a field\'s value. Pass the field value directly (no quotes).',
            'example' => 'lengthOf(address1)',
            'parameters' => [
                ['name' => 'value', 'type' => 'string', 'description' => 'Value to measure length of']
            ],
            'phpImplementation' => 'lengthOf',
            'jsImplementation' => 'return String(value).length;'
        ],

        'hasText' => [
            'name' => 'hasText',
            'signature' => 'hasText(haystack, "needle")',
            'description' => 'Returns true if a field contains a specific string. Pass the field value directly as first parameter.',
            'example' => 'hasText(address1, "My Street")',
            'parameters' => [
                ['name' => 'haystack', 'type' => 'string', 'description' => 'Text to search in'],
                ['name' => 'needle', 'type' => 'string', 'description' => 'Text to search for']
            ],
            'phpImplementation' => 'hasText',
            'jsImplementation' => 'return String(haystack).indexOf(needle) !== -1;'
        ],

        'pluralize' => [
            'name' => 'pluralize',
            'signature' => 'pluralize(number, "word")',
            'description' => 'If number is 1, returns "word". If not, returns "words".',
            'example' => 'pluralize(tennis_courts, "tennis court")',
            'parameters' => [
                ['name' => 'number', 'type' => 'number', 'description' => 'Count to check'],
                ['name' => 'word', 'type' => 'string', 'description' => 'Word to pluralize']
            ],
            'phpImplementation' => 'pluralize',
            'jsImplementation' => 'return Number(number) === 1 ? word : word + "s";'
        ],

        'conditionalPlural' => [
            'name' => 'conditionalPlural',
            'signature' => 'conditionalPlural(fieldname, format, "word", "post")',
            'description' => 'Advanced pluralization with number formatting and post-text.',
            'example' => 'conditionalPlural("num_homes", 2, "home", ". ")',
            'parameters' => [
                ['name' => 'fieldname', 'type' => 'string', 'description' => 'Field containing count'],
                ['name' => 'format', 'type' => 'number', 'description' => 'Format: 0=no number, 1=number, 2=spelled out'],
                ['name' => 'word', 'type' => 'string', 'description' => 'Word to pluralize'],
                ['name' => 'post', 'type' => 'string', 'description' => 'Text to append']
            ],
            'phpImplementation' => 'conditionalPlural',
            'jsImplementation' => 'return "[conditionalPlural requires full template processing]";'
        ],

        'upperCase' => [
            'name' => 'upperCase',
            'signature' => 'upperCase("text")',
            'description' => 'Converts text to uppercase letters.',
            'example' => 'upperCase("hello world") // returns "HELLO WORLD"',
            'parameters' => [
                ['name' => 'text', 'type' => 'string', 'description' => 'Text to convert to uppercase']
            ],
            'phpImplementation' => 'upperCase',
            'jsImplementation' => 'return String(text).toUpperCase();'
        ],

        'lowerCase' => [
            'name' => 'lowerCase',
            'signature' => 'lowerCase("text")',
            'description' => 'Converts text to lowercase letters.',
            'example' => 'lowerCase("HELLO WORLD") // returns "hello world"',
            'parameters' => [
                ['name' => 'text', 'type' => 'string', 'description' => 'Text to convert to lowercase']
            ],
            'phpImplementation' => 'lowerCase',
            'jsImplementation' => 'return String(text).toLowerCase();'
        ],

        'titleCase' => [
            'name' => 'titleCase',
            'signature' => 'titleCase("text")',
            'description' => 'Converts text to title case (first letter of each word capitalized).',
            'example' => 'titleCase("hello world") // returns "Hello World"',
            'parameters' => [
                ['name' => 'text', 'type' => 'string', 'description' => 'Text to convert to title case']
            ],
            'phpImplementation' => 'titleCase',
            'jsImplementation' => 'return String(text).replace(/\\w\\S*/g, (txt) => txt.charAt(0).toUpperCase() + txt.substr(1).toLowerCase());'
        ],

        'yearsSince' => [
            'name' => 'yearsSince',
            'signature' => 'yearsSince(year)',
            'description' => 'Returns the number of years between the year specified and the present.',
            'example' => 'yearsSince("yr_assn") // if association created 15 years ago, returns 15',
            'parameters' => [
                ['name' => 'year', 'type' => 'number', 'description' => 'Starting year or field containing year']
            ],
            'phpImplementation' => 'yearsSince',
            'jsImplementation' => 'return new Date().getFullYear() - Number(year);'
        ],

        'numberToWords' => [
            'name' => 'numberToWords',
            'signature' => 'numberToWords(num)',
            'description' => 'Returns the specified number spelled-out.',
            'example' => 'numberToWords(15) // returns "fifteen"',
            'parameters' => [
                ['name' => 'num', 'type' => 'number', 'description' => 'Number to convert to words']
            ],
            'phpImplementation' => 'numberToWords',
            'jsImplementation' => 'return "[numberToWords requires full template processing]";'
        ],

        'firstMatch' => [
            'name' => 'firstMatch',
            'signature' => 'firstMatch(cond1, value1, cond2, value2, ..., fallback)',
            'description' => 'Tests condition/value pairs from left to right and returns the first matching value. Put specific conditions first. Returns the optional final fallback, or empty text if omitted. Prefer ifThen() for a single condition.',
            'example' => 'firstMatch(zip > 94000, "Northern CA", zip > 90000, "Central CA", "Southern CA")',
            'parameters' => [
                ['name' => 'cond1', 'type' => 'boolean', 'description' => 'First condition'],
                ['name' => 'value1', 'type' => 'any', 'description' => 'Returned when first condition is true'],
                ['name' => 'cond2', 'type' => 'boolean', 'description' => 'Optional second condition'],
                ['name' => 'value2', 'type' => 'any', 'description' => 'Returned when second condition is true'],
                ['name' => 'elseValue', 'type' => 'any', 'description' => 'Optional fallback when no conditions match']
            ],
            'phpImplementation' => 'firstMatch',
            'jsImplementation' => 'if (arguments.length < 2) return ""; const args = Array.from(arguments); const hasElse = args.length % 2 === 1; const pairLimit = hasElse ? args.length - 1 : args.length; for (let i = 0; i < pairLimit; i += 2) { if (args[i]) return args[i + 1]; } return hasElse ? args[args.length - 1] : "";'
        ]
    ];
    foreach (['left' => 'first', 'right' => 'last'] as $name => $direction) {
        $functions[$name] = [
            'name' => $name,
            'signature' => "$name(count, text)",
            'description' => "Returns the $direction count Unicode characters, preserving spaces. Count comes first and must be a nonnegative whole number. Zero returns empty text; oversized counts return all text.",
            'example' => $name === 'left' ? 'left(3, "Redwood")' : 'right(2, "00" + (new Date().getFullYear() - 1))',
            'parameters' => [
                ['name' => 'count', 'type' => 'number', 'description' => 'Nonnegative whole-number character count'],
                ['name' => 'text', 'type' => 'string', 'description' => 'Text from which to take characters']
            ],
            'phpImplementation' => $name,
            'jsImplementation' => "return templateTextEdge(count, text, '$name');"
        ];
    }
    $functions['ifThenElse'] = array_replace($functions['firstMatch'], [
        'name' => 'ifThenElse',
        'signature' => 'ifThenElse(cond1, value1, cond2, value2, ..., elseValue)',
        'description' => 'Backward-compatible alias of firstMatch(), with identical arguments and results. Existing templates do not need changes; prefer firstMatch() for new expressions.',
        'example' => 'ifThenElse(zip > 94000, "Northern CA", zip > 90000, "Central CA", "Southern CA")',
        'phpImplementation' => 'ifThenElse'
    ]);
    return $functions;
}

/**
 * Generate clickable menu entries for template helper dialog
 */
function generateClickableFunctions(): array
{
    $functions = getUnifiedTemplateFunctions();
    $clickableArray = [];

    foreach ($functions as $func) {
        $signature = $func['signature'];
        $description = $func['description'];

        // Add example to description if available
        if (!empty($func['example'])) {
            $description .= " E.g., " . $func['example'];
        }

        $clickableArray[] = ['{' . $signature . '}', $description];
    }

    return $clickableArray;
}

/**
 * Generate JavaScript function definitions for fallback evaluation
 */
function generateJavaScriptFunctions(): string
{
    $functions = getUnifiedTemplateFunctions();
    $jsCode = "// AUTO-GENERATED JavaScript Template Functions - DO NOT EDIT MANUALLY\n";
    $jsCode .= "// Edit getUnifiedTemplateFunctions() in config.php instead\n\n";

    foreach ($functions as $func) {
        if (!empty($func['jsImplementation'])) {
            $name = $func['name'];
            $params = array_map(function ($p) {
                return $p['name'];
            }, $func['parameters']);
            $paramList = implode(', ', $params);

            $jsCode .= "function {$name}({$paramList}) {\n";
            $jsCode .= "    try {\n";
            $jsCode .= "        {$func['jsImplementation']}\n";
            $jsCode .= "    } catch (e) {\n";
            $jsCode .= "        return \"[Error in {$name}: \" + e.message + \"]\";   }\n";
            $jsCode .= "}\n\n";
        }
    }

    return $jsCode;
}

// Configuration complete - all legacy aliases removed for crystal-clear architecture
