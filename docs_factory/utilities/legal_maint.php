<?php

/**
 * legal_maint.php  —  Legal Package Maintenance AJAX Endpoint
 *
 * All read actions require: session login + is_author + enable_legal_maint
 * All write actions require: the above + target layer ownership
 *   Author layer writes: enable_legal_maint
 *   System base writes:  enable_system_legal_maint
 *
 * Supported actions (POST JSON body: { "action": "...", ... }):
 *   listContent       – inventory of all topic keys for a jurisdiction
 *   getFile           – read a Adaptive Topic file
 *   saveFile          – write to author layer (or system base if permitted)
 *   deleteFile        – delete from author layer (or system base)
 *   getRulesJson      – read rules.json for a jurisdiction
 *   saveRulesJson     – write rules.json
 *   listJurisdictions – all known jurisdictions
 *   listCacheEntries  – AI cache summary
 *   clearCache        – delete AI cache entries
 *   syncManifest      – compare manifest.json to disk; return delta
 *   getManifest       – return full manifest.json
 *   getAdaptiveTopicCatalogGuidance – return defaults/category-default guidance catalog (editable fields only)
 *   saveAdaptiveTopicCatalogDefaults – save global guidance defaults (editable fields only)
 *   saveAdaptiveTopicCatalogCategoryDefaults – save one category guidance defaults entry
 *   getDependencyIndex – bidirectional mapping: document->resources and resource->documents
 *   getTemplateReferencePreview – read-only contextual preview lines for a template file/line
 *   createJurisdiction      – create a new jurisdiction (optionally seeded from another)
 *   createTopicSubtopic     – add a new manifest topic/subtopic and optional catalog guidance
 *
 *   --- Admin dashboard (Phase 1) ---
 *   getReviewStatus         – per-jurisdiction last_verified / next_review_due summary
 *   getCoverageMatrix       – topic_key × jurisdiction matrix of Adaptive Topic presence
 *   markSourceVerified      – stamp one source's last_verified date
 *   markJurisdictionVerified – stamp top-level last_verified, bump version
 *   recordAttorneyReview    – append attorney-review event to audit log
 *   getAuditLog             – read recent audit log entries
 *   getCacheStats           – cache file count / total bytes / oldest&newest mtime
 *
 *   --- AI verification (Phase 0 foundations) ---
 *   getAIPhase0Status       – non-secret runtime AI config status
 *   testAIPhase0Connection  – run a minimal AI provider connectivity check
 *
 *   --- AI verification (Phase 1 skeleton) ---
 *   runSourceValidityCheck  – create a placeholder check run + records for one category
 *   getCheckResults         – fetch persisted check run records for a jurisdiction
 *   dismissCheckResult      – mark one record as dismissed (decision=rejected)
 *   updateCheckResultDecision – save operator review decision/text for one check record
 *   saveAdaptiveTopicParameters – save optional generation-parameter overrides for one topic/subtopic
 *
 *   --- Rollout maintenance (Phase 2) ---
 *   regenerateRolloutArtifacts – rebuild jurisdiction_research_scope.csv, ai_research_queue.csv, ai_research_batch_manifest.csv
 *   buildSourceResearchBatches – generate us_source_research_queue.csv and batch slice files from ai_research_queue.csv
 *   previewSourceLibraryBootstrap – dry-run source library import plan from rollout research CSV
 *   applySourceLibraryBootstrap – apply source library import plan to selected jurisdictions
 */

// Guarded so CLI workers and tests can include this file purely for its functions.
if (PHP_SAPI !== 'cli') {
    session_start();
}
error_reporting(0);
ini_set('display_errors', 0);
@set_time_limit(0);

// Absolute, so a CLI include does not depend on the caller's working directory.
include_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../../vendor/autoload.php';

require_once __DIR__ . '/../src/LegalPackageResolver.php';
require_once __DIR__ . '/ai_json.php';
require_once __DIR__ . '/citation_regimes.php';
require_once __DIR__ . '/reader_doctor.php';
require_once __DIR__ . '/site_rules.php';
require_once __DIR__ . '/ai_excerpt.php';

use HOAKit\LegalPackageResolver;
use HOAKit\Jurisdictions;
use HOAKit\JurisdictionSync;
use HOAKit\OccurrenceCache;
use HOAKit\TemplateExpressionHandler;

if (PHP_SAPI !== 'cli') {
    header('Content-Type: application/json; charset=utf-8');
}

// ============================================================================
// AUTH GUARDS
// ============================================================================

function requireLogin(): void
{
    if (empty($_SESSION['login']) || empty($_SESSION['uid'])) {
        jsonExit(['error' => 'Not authenticated.'], 401);
    }
}

function requireLegalMaint(): void
{
    requireLogin();
    if (empty($_SESSION['enable_legal_maint'])) {
        jsonExit(['error' => 'Legal maintenance permission required.'], 403);
    }
}

function requireSystemLegalMaint(): void
{
    requireLogin();
    if (empty($_SESSION['enable_system_legal_maint'])) {
        jsonExit(['error' => 'System legal maintenance permission required.'], 403);
    }
}

function jsonExit(array $data, int $status = 200): never
{
    // Every response carries it, so the page shows the notice as soon as the account fails and drops it once a call succeeds.
    if (class_exists(\HOAKit\AI\AiAccountStatus::class)) {
        $problem = \HOAKit\AI\AiAccountStatus::current((float)($_SERVER['REQUEST_TIME_FLOAT'] ?? microtime(true)));
        if ($problem !== null) $data['ai_account_problem'] = $problem;
    }
    // A batch run's requests also say how much of its spending limit is used, so the page can pause it at the limit.
    if (class_exists(\HOAKit\AI\AiSpendLedger::class)) {
        $spend = \HOAKit\AI\AiSpendLedger::summary();
        if ($spend !== null) $data['spend_ledger'] = $spend;
    }
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    exit;
}

// ============================================================================
// PATH HELPERS
// ============================================================================

/** Absolute path to system-base legal packages */
function systemBase(): string
{
    return realpath(__DIR__ . '/../gendocs/legal_packages') ?: '';
}

/** Absolute path to this author's legal packages layer */
function authorBase(): string
{
    $uid = (int)($_SESSION['uid'] ?? 0);
    if ($uid <= 0) return '';
    // Legal packages live at /authorfiles/{uid}/legal_packages/ (sibling to /templates/),
    // because they are an author-level resource, not a template artifact.
    $path = __DIR__ . '/../authorfiles/' . $uid . '/legal_packages';

    if (!is_dir($path)) {
        mkdir($path, 0775, true);
    }
    return realpath($path) ?: $path;
}

/** Absolute path to a specific author's legal packages layer (read-only helper). */
function authorBaseForUid(int $uid): string
{
    if ($uid <= 0) return '';
    $path = __DIR__ . '/../authorfiles/' . $uid . '/legal_packages';
    if (!is_dir($path)) return '';
    return realpath($path) ?: $path;
}

/**
 * Resolve a relative topic path (e.g. "jurisdictions/us/ca/fiduciary/standard_of_care.md")
 * against a layer base and verify it stays within that base.
 */
function safePath(string $base, string $relative): string|false
{
    // Strip traversal characters
    $relative = str_replace('..', '', $relative);
    $relative = ltrim($relative, '/');
    $full = $base . '/' . $relative;
    $real = realpath($full);
    // For files whose directory tree doesn't exist yet (e.g. first Adaptive Topic ever
    // written for a jurisdiction/category pair), walk up to the nearest existing ancestor
    // instead of requiring the immediate parent to already exist.
    if ($real === false) {
        $dir = dirname($full);
        $tailParts = [basename($full)];
        while (($existingDir = realpath($dir)) === false) {
            $parent = dirname($dir);
            if ($parent === $dir) return false; // reached filesystem root without an existing ancestor
            $tailParts[] = basename($dir);
            $dir = $parent;
        }
        $real = $existingDir . '/' . implode('/', array_reverse($tailParts));
    }
    // Must start with base
    $realBase = realpath($base);
    if ($realBase === false || strpos($real, $realBase) !== 0) return false;
    return $real;
}

// ============================================================================
// MANIFEST & JURISDICTION HELPERS
// ============================================================================

function loadManifest(): array
{
    $path = systemBase() . '/manifest.json';
    if (!file_exists($path)) return [];
    $data = json_decode(file_get_contents($path), true);
    return is_array($data) ? $data : [];
}

function saveManifest(array $manifest): bool
{
    $path = systemBase() . '/manifest.json';
    $json = json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    if (!is_string($json) || $json === '') {
        return false;
    }
    return @file_put_contents($path, $json . "\n") !== false;
}

function ensureCatalogCategoryDefaults(string $categoryKey, string $categoryDescription = '', string $seedCategoryKey = ''): bool
{
    $catalogPath = __DIR__ . '/../gendocs/legal_packages/adaptive_topic_catalog.json';
    $raw = @file_get_contents($catalogPath);
    $catalog = is_string($raw) ? json_decode($raw, true) : null;
    if (!is_array($catalog)) {
        return false;
    }

    if (!is_array($catalog['defaults'] ?? null)) {
        $catalog['defaults'] = [];
    }
    if (!is_array($catalog['category_defaults'] ?? null)) {
        $catalog['category_defaults'] = [];
    }

    if (!isset($catalog['category_defaults'][$categoryKey]) || !is_array($catalog['category_defaults'][$categoryKey])) {
        $seed = [];
        if ($seedCategoryKey !== '' && isset($catalog['category_defaults'][$seedCategoryKey]) && is_array($catalog['category_defaults'][$seedCategoryKey])) {
            $seed = $catalog['category_defaults'][$seedCategoryKey];
        }

        $entry = array_merge($catalog['defaults'], $seed);
        if ($categoryDescription !== '' && empty($entry['entry_purpose'])) {
            $entry['entry_purpose'] = $categoryDescription;
        }
        $catalog['category_defaults'][$categoryKey] = $entry;
    }

    $encoded = json_encode($catalog, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    if (!is_string($encoded) || $encoded === '') {
        return false;
    }
    return @file_put_contents($catalogPath, $encoded . "\n") !== false;
}

function performRolloutArtifactRegeneration(int $batchSize = 150): array
{
    $base = systemBase();
    $docsFactoryBase = realpath(__DIR__ . '/..') ?: '';
    $registryPath = $base . '/jurisdictions/registry.json';
    $manifestPath = $base . '/manifest.json';
    $catalogPath = $base . '/adaptive_topic_catalog.json';
    $docDir = $docsFactoryBase . '/Documentation/AI_Jurisdiction_Context_Engine_Rollout';
    $scopePath = $docDir . '/jurisdiction_research_scope.csv';
    $queuePath = $docDir . '/ai_research_queue.csv';
    $batchManifestPath = $docDir . '/ai_research_batch_manifest.csv';

    if ($base === '' || $docsFactoryBase === '') {
        return ['error' => 'Unable to resolve legal package base paths'];
    }

    if (!is_dir($docDir) && !mkdir($docDir, 0775, true)) {
        return ['error' => 'Unable to create output directory'];
    }

    $registryRaw = @file_get_contents($registryPath);
    $registry = is_string($registryRaw) ? json_decode($registryRaw, true) : null;
    $countries = is_array($registry['countries'] ?? null) ? $registry['countries'] : [];

    // Build scope rows
    $scopeCountries = [
        'us' => 'United States',
        'ca' => 'Canada',
        'za' => 'South Africa',
        'au' => 'Australia',
        'ae' => 'United Arab Emirates',
        'es' => 'Spain',
        'gb' => 'United Kingdom',
    ];

    $scopeRows = [
        [
            'jurisdiction_key',
            'country_code',
            'region_code',
            'country_label',
            'region_label',
            'in_registry',
            'source_research_status',
            'fallback_policy',
            'notes'
        ]
    ];
    $scopeRows[] = [
        'global/default',
        'global',
        'default',
        'Global',
        'Default',
        'yes',
        'best_practice',
        'n/a',
        'Global best-practice fallback'
    ];
    $scopeRows[] = [
        'us/default',
        'us',
        'default',
        'United States',
        'Default',
        'yes',
        'federal_or_us_wide_only',
        'fallback_to_global_default_when_blank',
        'Middle fallback layer for US'
    ];

    foreach ($scopeCountries as $countryCode => $countryLabel) {
        if ($countryCode === 'us') {
            continue;
        } elseif (!isset($countries[$countryCode])) {
            $scopeRows[] = [
                $countryCode . '/default',
                $countryCode,
                'default',
                $countryLabel,
                'Default',
                'no',
                'pending_registry_setup',
                'fallback_to_global_default_when_blank',
                'Country requested but not present in registry'
            ];
            continue;
        }

        $resolvedCountryLabel = (string)($countries[$countryCode]['label'] ?? $countryLabel);
        $scopeRows[] = [
            $countryCode . '/default',
            $countryCode,
            'default',
            $resolvedCountryLabel,
            'Default',
            'yes',
            'country_default_review',
            'fallback_to_global_default_when_blank',
            'Country-level fallback row'
        ];

        $subdivisions = $countries[$countryCode]['subdivisions'] ?? [];
        if (!is_array($subdivisions)) {
            continue;
        }
        ksort($subdivisions);

        foreach ($subdivisions as $subCode => $entry) {
            $regionLabel = (string)($entry['label'] ?? $subCode);
            $status = $countryCode === 'us' ? 'research_required' : 'research_optional_by_priority';
            $notes = $countryCode === 'us'
                ? 'Include state even when no authority found; rely on fallbacks if blank'
                : 'Include because country is in CAI scope list';

            $scopeRows[] = [
                $countryCode . '/' . $subCode,
                $countryCode,
                (string)$subCode,
                (string)($countries[$countryCode]['label'] ?? $countryLabel),
                $regionLabel,
                'yes',
                $status,
                'local_blank_falls_to_country_default_then_global_default',
                $notes,
            ];
        }
    }

    $scopeFile = @fopen($scopePath, 'w');
    if (!$scopeFile) {
        return ['error' => 'Unable to write scope file'];
    }
    foreach ($scopeRows as $row) {
        fputcsv($scopeFile, $row, ',', '"', '');
    }
    fclose($scopeFile);

    // Load manifest and catalog
    $manifestRaw = @file_get_contents($manifestPath);
    $manifest = is_string($manifestRaw) ? json_decode($manifestRaw, true) : null;
    $topicCategories = is_array($manifest['topic_categories'] ?? null) ? $manifest['topic_categories'] : [];

    // Ensure every Topic/Subtopic has at least one canonical Adaptive Topic file.
    // If a topic key has no canonical "sub.md" file anywhere in system jurisdictions,
    // create an empty scaffold at system global/default so synthesis has a resolvable
    // file target and operators can review generated language.
    $scaffoldCreated = 0;
    $scaffoldExisting = 0;
    $scaffoldErrors = [];
    $existingCanonicalTopics = [];
    foreach (glob($base . '/jurisdictions/*/*/*/*.md') ?: [] as $file) {
        $rel = str_replace($base . '/jurisdictions/', '', (string)$file);
        $parts = explode('/', $rel);
        if (count($parts) < 4) {
            continue;
        }
        $category = (string)$parts[2];
        $name = (string)$parts[3];
        if (!str_ends_with($name, '.md')) {
            continue;
        }
        $sub = preg_replace('/\.md$/', '', $name);
        if ($category !== '' && $sub !== '') {
            $existingCanonicalTopics[$category . '/' . $sub] = true;
        }
    }

    $globalDefaultBase = $base . '/jurisdictions/global/default';
    if (!is_dir($globalDefaultBase) && !@mkdir($globalDefaultBase, 0775, true)) {
        return ['error' => 'Unable to create global/default scaffold directory'];
    }

    foreach ($topicCategories as $category => $categoryData) {
        $topicKeys = is_array($categoryData['topic_keys'] ?? null) ? $categoryData['topic_keys'] : [];
        foreach ($topicKeys as $subKey => $_description) {
            $topicKey = (string)$category . '/' . (string)$subKey;
            if (isset($existingCanonicalTopics[$topicKey])) {
                $scaffoldExisting++;
                continue;
            }

            $topicDir = $globalDefaultBase . '/' . $category;
            if (!is_dir($topicDir) && !@mkdir($topicDir, 0775, true)) {
                $scaffoldErrors[] = 'mkdir failed: ' . $topicDir;
                continue;
            }

            $targetFile = $topicDir . '/' . $subKey . '.md';
            if (file_exists($targetFile)) {
                $scaffoldExisting++;
                $existingCanonicalTopics[$topicKey] = true;
                continue;
            }

            $stub = "<!-- Adaptive Topic scaffold created by Update System Records\n"
                . "Topic/Subtopic: " . $topicKey . "\n"
                . "Created: " . date('Y-m-d') . "\n"
                . "Replace this placeholder with finalized language.\n"
                . "-->\n";

            if (@file_put_contents($targetFile, $stub) === false) {
                $scaffoldErrors[] = 'write failed: ' . $targetFile;
                continue;
            }

            $scaffoldCreated++;
            $existingCanonicalTopics[$topicKey] = true;
        }
    }

    $catalogRaw = @file_get_contents($catalogPath);
    $catalog = is_string($catalogRaw) ? json_decode($catalogRaw, true) : null;
    $catalogDefaults = is_array($catalog['defaults'] ?? null) ? $catalog['defaults'] : [];
    $catalogCategoryDefaults = is_array($catalog['category_defaults'] ?? null) ? $catalog['category_defaults'] : [];
    $catalogTopicOverrides = is_array($catalog['topic_overrides'] ?? null) ? $catalog['topic_overrides'] : [];

    $resolveParams = static function (string $topicKey, string $category) use ($catalogDefaults, $catalogCategoryDefaults, $catalogTopicOverrides): array {
        $params = $catalogDefaults;
        if (isset($catalogCategoryDefaults[$category]) && is_array($catalogCategoryDefaults[$category])) {
            $params = array_merge($params, $catalogCategoryDefaults[$category]);
        }
        if (isset($catalogTopicOverrides[$topicKey]) && is_array($catalogTopicOverrides[$topicKey])) {
            $params = array_merge($params, $catalogTopicOverrides[$topicKey]);
        }
        $mustInclude = implode('; ', array_values(array_filter(array_map('strval', is_array($params['must_include'] ?? null) ? $params['must_include'] : []), static function ($v) {
            return trim((string)$v) !== '';
        })));
        $mustAvoid = implode('; ', array_values(array_filter(array_map('strval', is_array($params['must_avoid'] ?? null) ? $params['must_avoid'] : []), static function ($v) {
            return trim((string)$v) !== '';
        })));
        $varFocus = implode('; ', array_values(array_filter(array_map('strval', is_array($params['variable_focus'] ?? null) ? $params['variable_focus'] : []), static function ($v) {
            return trim((string)$v) !== '';
        })));
        $searchTerms = implode('; ', array_values(array_filter(array_map('strval', is_array($params['search_terms'] ?? null) ? $params['search_terms'] : []), static function ($v) {
            return trim((string)$v) !== '';
        })));

        return [
            'entry_purpose' => (string)($params['entry_purpose'] ?? ''),
            'placement_mode' => (string)($params['placement_mode'] ?? ''),
            'target_length_words_min' => (string)((int)($params['target_length_words_min'] ?? 0)),
            'target_length_words_max' => (string)((int)($params['target_length_words_max'] ?? 0)),
            'structure_hint' => (string)($params['structure_hint'] ?? ''),
            'must_include' => $mustInclude,
            'must_avoid' => $mustAvoid,
            'allow_conditionals' => isset($params['allow_conditionals']) ? (!empty($params['allow_conditionals']) ? 'yes' : 'no') : '',
            'conditional_max_per_entry' => (string)((int)($params['conditional_max_per_entry'] ?? 0)),
            'require_branch_self_check' => isset($params['require_branch_self_check']) ? (!empty($params['require_branch_self_check']) ? 'yes' : 'no') : '',
            'variable_focus' => $varFocus,
            'search_terms' => $searchTerms,
        ];
    };

    $topics = [];
    foreach ($topicCategories as $category => $categoryData) {
        $topicKeys = is_array($categoryData['topic_keys'] ?? null) ? $categoryData['topic_keys'] : [];
        foreach ($topicKeys as $subKey => $description) {
            $topics[] = [
                'topic_key' => $category . '/' . $subKey,
                'category' => (string)$category,
                'topic_description' => (string)$description,
                'category_description' => (string)($categoryData['description'] ?? ''),
                'context_params' => $resolveParams($category . '/' . $subKey, (string)$category),
            ];
        }
    }

    $queueHeader = [
        'jurisdiction_key',
        'country_code',
        'region_code',
        'country_label',
        'region_label',
        'in_registry',
        'topic_key',
        'category',
        'topic_description',
        'category_description',
        'entry_purpose',
        'placement_mode',
        'target_length_words_min',
        'target_length_words_max',
        'structure_hint',
        'must_include',
        'must_avoid',
        'allow_conditionals',
        'conditional_max_per_entry',
        'require_branch_self_check',
        'variable_focus',
        'ai_research_status',
        'ai_research_priority',
        'authority_type_expected',
        'source_found',
        'source_citation',
        'source_url',
        'source_notes',
        'draft_adaptive_topic_status',
        'target_layer',
        'fallback_policy',
        'review_status',
        'owner',
        'last_updated'
    ];

    $today = date('Y-m-d');
    $queueRows = [];

    foreach (array_slice($scopeRows, 1) as $scopeRow) {
        $scopeRecord = array_combine($scopeRows[0], $scopeRow);
        if (!is_array($scopeRecord)) {
            continue;
        }

        $jKey = (string)$scopeRecord['jurisdiction_key'];
        $countryCode = (string)$scopeRecord['country_code'];
        $regionCode = (string)$scopeRecord['region_code'];
        if ($jKey === '' || $jKey === 'global/default') {
            continue;
        }

        $targetLayer = 'local';
        $expectedAuthority = 'local_or_subnational';
        $priority = 'medium';

        if ($jKey === 'us/default') {
            $targetLayer = 'us_default';
            $expectedAuthority = 'us_federal_or_us_wide';
            $priority = 'high';
        } elseif ($regionCode === 'default') {
            $targetLayer = 'country_default';
            $expectedAuthority = 'country_wide_or_best_practice';
        } elseif ($countryCode === 'us') {
            $targetLayer = 'local';
            $expectedAuthority = 'state_or_local';
            $priority = 'high';
        }

        foreach ($topics as $topic) {
            $queueRows[] = [
                $jKey,
                $countryCode,
                $regionCode,
                (string)$scopeRecord['country_label'],
                (string)$scopeRecord['region_label'],
                (string)$scopeRecord['in_registry'],
                $topic['topic_key'],
                $topic['category'],
                $topic['topic_description'],
                $topic['category_description'],
                (string)($topic['context_params']['entry_purpose'] ?? ''),
                (string)($topic['context_params']['placement_mode'] ?? ''),
                (string)($topic['context_params']['target_length_words_min'] ?? ''),
                (string)($topic['context_params']['target_length_words_max'] ?? ''),
                (string)($topic['context_params']['structure_hint'] ?? ''),
                (string)($topic['context_params']['must_include'] ?? ''),
                (string)($topic['context_params']['must_avoid'] ?? ''),
                (string)($topic['context_params']['allow_conditionals'] ?? ''),
                (string)($topic['context_params']['conditional_max_per_entry'] ?? ''),
                (string)($topic['context_params']['require_branch_self_check'] ?? ''),
                (string)($topic['context_params']['variable_focus'] ?? ''),
                'ready_for_ai_research',
                $priority,
                $expectedAuthority,
                '',
                '',
                '',
                '',
                'pending',
                $targetLayer,
                (string)$scopeRecord['fallback_policy'],
                'pending_human_review',
                '',
                $today,
            ];
        }
    }

    $queueFile = @fopen($queuePath, 'w');
    if (!$queueFile) {
        return ['error' => 'Unable to write queue file'];
    }
    fputcsv($queueFile, $queueHeader, ',', '"', '');
    foreach ($queueRows as $row) {
        fputcsv($queueFile, $row, ',', '"', '');
    }
    fclose($queueFile);

    // Sort and batch
    $priorityOrder = ['high' => 1, 'medium' => 2, 'low' => 3];
    usort($queueRows, static function (array $a, array $b) use ($priorityOrder): int {
        $pa = $priorityOrder[$a[22] ?? ''] ?? 9;
        $pb = $priorityOrder[$b[22] ?? ''] ?? 9;
        if ($pa !== $pb) return $pa <=> $pb;
        if (($a[0] ?? '') !== ($b[0] ?? '')) return strcmp((string)($a[0] ?? ''), (string)($b[0] ?? ''));
        return strcmp((string)($a[6] ?? ''), (string)($b[6] ?? ''));
    });

    $batches = [];
    foreach ($queueRows as $index => $row) {
        $batchNumber = intdiv($index, $batchSize) + 1;
        if (!isset($batches[$batchNumber])) {
            $batches[$batchNumber] = [];
        }
        $batches[$batchNumber][] = $row;
    }

    $batchManifestRows = [
        ['batch_id', 'batch_number', 'row_count', 'jurisdictions', 'topics', 'start_priority', 'end_priority']
    ];
    foreach ($batches as $batchNum => $batchRows) {
        $jurisdictions = array_unique(array_map(static fn($r) => $r[0], $batchRows));
        $topicKeys = array_unique(array_map(static fn($r) => $r[6], $batchRows));
        $priorities = array_unique(array_map(static fn($r) => $r[22], $batchRows));
        $batchManifestRows[] = [
            'batch_' . str_pad((string)$batchNum, 3, '0', STR_PAD_LEFT),
            (string)$batchNum,
            (string)count($batchRows),
            (string)count($jurisdictions),
            (string)count($topicKeys),
            (string)(min($priorities) ?? 'unknown'),
            (string)(max($priorities) ?? 'unknown'),
        ];
    }

    $batchManifestFile = @fopen($batchManifestPath, 'w');
    if (!$batchManifestFile) {
        return ['error' => 'Unable to write batch manifest'];
    }
    foreach ($batchManifestRows as $row) {
        fputcsv($batchManifestFile, $row, ',', '"', '');
    }
    fclose($batchManifestFile);

    return [
        'ok' => true,
        'scope_rows' => count($scopeRows) - 1,
        'queue_rows' => count($queueRows),
        'batches_created' => count($batches),
        'scaffold_created' => $scaffoldCreated,
        'scaffold_existing' => $scaffoldExisting,
        'scaffold_error_count' => count($scaffoldErrors),
        'scaffold_errors' => $scaffoldErrors,
        'artifacts' => [
            'jurisdiction_research_scope.csv',
            'ai_research_queue.csv',
            'ai_research_batch_manifest.csv'
        ]
    ];
}

function sourceBootstrapRolloutDir(): string
{
    $docsFactoryBase = realpath(__DIR__ . '/..') ?: '';
    return $docsFactoryBase !== '' ? ($docsFactoryBase . '/Documentation/AI_Jurisdiction_Context_Engine_Rollout') : '';
}

function normalizeSourceTopicKey(string $topicKey): string
{
    $value = strtolower(trim($topicKey));
    return preg_match('/^[a-z0-9_\-]+\/[a-z0-9_\-]+$/', $value) ? $value : '';
}

function sourceFieldTruthy(string $value): bool
{
    $v = strtolower(trim($value));
    return in_array($v, ['1', 'true', 'yes', 'y'], true);
}

function normalizeSourceCitation(string $value): string
{
    return trim(preg_replace('/\s+/', ' ', $value));
}

function normalizeSourceUrlList(string $value): string
{
    $parts = preg_split('/\s*\|\s*/', trim($value)) ?: [];
    $clean = [];
    foreach ($parts as $part) {
        $u = trim((string)$part);
        if ($u === '') continue;
        if (!in_array($u, $clean, true)) {
            $clean[] = $u;
        }
    }
    return implode(' | ', $clean);
}

function normalizeSourceIdentityKey(string $citation, string $url): string
{
    $c = strtolower(normalizeSourceCitation($citation));
    $u = strtolower(normalizeSourceUrlList($url));
    return hash('sha256', $c . '|' . $u);
}

function sourceCanonicalLocationKey(string $url): string
{
    $parts = preg_split('/\s*\|\s*/', normalizeSourceUrlList($url)) ?: [];
    if (count($parts) !== 1) return '';

    $parsed = parse_url((string)$parts[0]);
    if (!is_array($parsed)) return '';

    $scheme = strtolower((string)($parsed['scheme'] ?? ''));
    $host = strtolower((string)($parsed['host'] ?? ''));
    $path = (string)($parsed['path'] ?? '');
    $query = (string)($parsed['query'] ?? '');
    // Parameters are sorted because the same page is reachable with them in any order:
    // leginfo serves identical content for '?sectionNum=4765&lawCode=CIV' and
    // '?lawCode=CIV&sectionNum=4765', and different runs emit different orders. Comparing
    // the raw string made one page look like two, which defeats duplicate detection and
    // makes cached evidence look unrelated to the source it actually came from.
    if ($query !== '') {
        parse_str($query, $params);
        ksort($params);
        $query = http_build_query($params);
    }
    // A fragment identifies a distinct passage on the same page, so it stays part of the key.
    $fragment = strtolower(trim((string)($parsed['fragment'] ?? '')));
    if ($scheme === '' || $host === '') return '';

    return $scheme . '://' . $host . $path
        . ($query !== '' ? '?' . $query : '')
        . ($fragment !== '' ? '#' . $fragment : '');
}

function sourceDuplicateGroupKey(array $source): string
{
    $location = sourceCanonicalLocationKey((string)($source['url'] ?? ''));
    if ($location !== '') {
        // A shared URL is not proof of duplication by itself: many official sites (e.g. a
        // state legislature's "Code of Alabama" landing page) return the SAME generic URL
        // for many genuinely different statutory sections, since they don't support
        // section-specific deep links. Requiring the primary citation to also agree avoids
        // treating unrelated citations that merely share a broad reference URL as duplicates,
        // while still catching the real case: the same citation added twice with a different
        // URL/notes variant.
        return 'location:' . $location . '|' . sourceCitationSignature((string)($source['citation'] ?? ''));
    }

    return 'exact:' . normalizeSourceIdentityKey(
        (string)($source['citation'] ?? ''),
        (string)($source['url'] ?? '')
    );
}

/**
 * The consolidation preview groups records for the same primary statutory provision even when their URLs differ.
 * Keep the authority label and subsection in the key: § 302(a)(1) and § 302(a)(11) are different provisions, and
 * section numbers can repeat in different codes. Sources without an explicit authority or section retain the older,
 * stricter identity rule.
 */
function sourceDuplicateConsolidationKey(array $source): string
{
    $citation = normalizeSourceCitation((string)($source['citation'] ?? ''));
    $parts = preg_split('/§+/u', $citation, 2);
    $authority = trim((string)($parts[0] ?? ''));
    // With no section sign ("RCW 64.90.405", "C.R.S. 7-128-401 — General standards...") the whole citation was the authority, so the
    // same provision cited with and without its title was never grouped: the authority is what comes before the section number.
    if (count($parts) < 2) {
        $token = sourceExtractPrimarySectionToken($citation);
        $at = $token === '' ? false : mb_stripos($citation, $token);
        if ($at !== false && $at > 0) $authority = trim(mb_substr($citation, 0, $at));
    }
    $signature = sourceCitationSignature((string)($source['citation'] ?? ''));
    if ($authority !== '' && $signature !== '') {
        $authority = mb_strtolower((string)preg_replace('/[^\p{L}\p{N}]+/u', '', $authority));
        return 'citation:' . $authority . '|' . $signature;
    }

    return sourceDuplicateGroupKey($source);
}

/** The primary statutory reference a citation is about, for duplicate-detection purposes only. */
function sourceCitationSignature(string $citation): string
{
    $token = sourceExtractPrimarySectionToken($citation);
    if ($token !== '') {
        // Subsections are different provisions: us/fl § 720.306(9) (director elections) and
        // 720.306(8) (remote voting) were offered as duplicates when only the section was compared.
        $primary = preg_split('/;\s*see also/i', normalizeSourceCitation($citation))[0] ?? '';
        // "§§ 14-3-851 to 14-3-859" is a different source from "§ 14-3-851", or folding a run would merge it back into its first member.
        if (preg_match('/' . preg_quote($token, '/') . '\s+(?:to|through|thru)\s+(?:§+\s*)?(\d[0-9A-Za-z.\-]*)/iu', $primary, $r)) return strtolower($token . '..' . rtrim($r[1], '.'));
        $sub = preg_match('/' . preg_quote($token, '/') . '((?:\s*\([0-9a-zA-Z]{1,4}\))*)/', $primary, $m) ? preg_replace('/\s+/', '', $m[1]) : '';
        return strtolower($token . $sub);
    }

    $normalized = normalizeSourceCitation($citation);
    if ($normalized === '') return '';
    $primary = preg_split('/;\s*see also/i', $normalized)[0] ?? $normalized;
    return strtolower(trim($primary));
}

/**
 * The first section-like token (e.g. "35-20-12", "10A-3-2.41") a citation is primarily
 * about, in its original case. Shared by duplicate detection and URL specialization so both
 * agree on what a citation's "primary section" is. Secondary/"see also" references are
 * skipped since they do not identify what the citation is primarily about.
 */
function sourceExtractPrimarySectionToken(string $citation): string
{
    $normalized = normalizeSourceCitation($citation);
    if ($normalized === '') return '';
    $primary = preg_split('/;\s*see also/i', $normalized)[0] ?? $normalized;
    // A chapter-scoped state's section is how its own pages head it ("5", "356-B:45"), not the chapter before it.
    $scoped = citationChapterSections($primary);
    if ($scoped) return $scoped[0]['token'];
    if (preg_match('/§\s*([0-9][0-9A-Za-z.\-]*)/u', $primary, $m)) {
        return trim($m[1]);
    }
    // Not every jurisdiction marks its section number with "§" - Alaska Statutes citations
    // read "AS 34.08.470", no section sign at all. Confirmed 2026-09-17: a citation whose
    // *second* clause used "see also" fetched correctly, but its sibling using a plain ";"
    // separator and no "§" returned '' here and fell straight to the generic scrape, which
    // Alaska's client-rendered page can never satisfy (see sourceContentFetchers()). Same
    // numeric pattern extractCitedSectionTokens() already uses, so both agree on what a
    // "section number" looks like.
    // "Michigan Condominium Act, 1978 PA 59, MCL 559.157" names a year before its section; the cited-section reader skips years.
    // The same reviewed tokens screening uses, so the URL builders never read an act's number ("765 ILCS 160/1-45") as the section.
    $cited = citationVerificationTokens($primary);
    if ($cited) return trim((string)$cited[0]);
    if (preg_match('/\b\d+[A-Za-z]?(?:[.\-]\d+[A-Za-z]?)+\b|\b\d{3,6}[A-Za-z]?\b/', citationWithoutActPrefixes($primary), $m)) {
        return trim($m[0]);
    }
    return '';
}

/**
 * True when a link points at a code's contents or landing page rather than the section the
 * citation names. This is why such a source can look as though it "covers" several acts at
 * once: the contents page shows the entire code, so the breadth is the LINK's fault, not the
 * citation's.
 *
 * Detected offline, and deliberately conservative: only a URL that identifies no section at
 * all qualifies. A site that identifies sections by an opaque id, or that carries a year or
 * title number in the path, is left alone rather than risk condemning a good deep link.
 */
function sourceUrlIsContentsPage(string $url, string $citation): bool
{
    $section = sourceExtractPrimarySectionToken($citation);
    if ($section === '' || trim($url) === '') return false;

    $parsed = parse_url(trim($url));
    if (!is_array($parsed)) return false;

    // The fragment counts. A server never receives one, but this check is about what a PERSON
    // clicking the stored link sees, and a site's own script can resolve the hash: akleg.gov's
    // statutes.js turns "statutes.asp#34.08.590" into that section, while bare "statutes.asp"
    // leaves them on an empty shell. Judging this server-side condemns the working link and
    // the useless one alike - see sourceContentFetchers() for the same distinction.
    $tail = (string)($parsed['path'] ?? '') . ' ' . (string)($parsed['query'] ?? '') . ' ' . (string)($parsed['fragment'] ?? '');

    // Compare with separators removed so "35-20-12", "35.20.12" and "352012" all match.
    $squash = static fn(string $s): string => strtolower((string)preg_replace('/[^a-z0-9]/i', '', $s));
    if (str_contains($squash($tail), $squash($section))) return false;

    return !preg_match('/\d/', $tail);
}

// ============================================================================
// SOURCE URL SPECIALIZERS (jurisdiction-specific link quirks — keep ALL of them here)
// ============================================================================
// An AI-recalled or previously-saved source URL is sometimes only a site's generic
// landing page, even though that site accepts a deep-link query/path this system can
// build deterministically from the citation. Add one entry per site here whenever
// that's discovered — do NOT scatter one-off host checks elsewhere in this file, so
// the full list of jurisdiction link quirks stays in one place as the jurisdiction
// library grows.
//
// Each entry matches by exact host + path (case-sensitive path, no existing query
// string), and `build($citation)` must return either the URL suffix to append or ''
// if it cannot build one (falls back to the original URL unchanged).
//
// NOTE: a match here is NOT proof the resulting URL is correct — only that the
// site's URL PATTERN is known. Some sites return HTTP 200 for any deep-link value,
// real or not, so the reachability check cannot validate section correctness; a
// human still must confirm the final content is right.
//
// CAVEAT: official sites redesign over time — a host/path/query pattern recorded here
// can go stale (moved, renamed, or replaced) without warning. If "Open source" starts
// landing on a broken or generic page for a jurisdiction listed below, check whether
// the site has changed before assuming the citation itself is wrong, and revise or
// remove that entry.
function sourceDiscoveryUrlSpecializers(): array
{
    return [
        // Alabama — Code of Alabama viewer (alison.legislature.state.al.us). Added
        // 2026-09-06: sources for us/al only ever carried the generic landing page,
        // even though the site accepts a "?section=<citation number>" deep link.
        [
            'jurisdiction' => 'us/al',
            'host' => 'alison.legislature.state.al.us',
            'path' => '/code-of-alabama',
            'build' => static function (string $citation): string {
                $section = sourceExtractPrimarySectionToken($citation);
                return $section !== '' ? ('?section=' . rawurlencode($section)) : '';
            },
        ],
        // Alaska — akleg.gov statutes viewer. Added 2026-09-20: sources for us/ak were saved
        // with the bare viewer URL, which strands a reader on an empty shell. The section is
        // carried in the FRAGMENT: the site's own /scripts/statutes.js reads it with
        // `askedForSec = window.location.hash.substring(1)` (verified against the live file),
        // so "#34.08.590" is a real deep link even though no server ever sees it. See
        // sourceContentFetchers() for how screening reads the same sections server-side.
        [
            'jurisdiction' => 'us/ak',
            'host' => 'www.akleg.gov',
            'path' => '/basis/statutes.asp',
            'build' => static function (string $citation): string {
                $section = sourceExtractPrimarySectionToken($citation);
                return $section !== '' ? ('#' . $section) : '';
            },
        ],
    ];
}

/**
 * Builds the OFFICIAL publisher's URL for a citation, from the citation alone.
 *
 * Different in kind from sourceDiscoveryUrlSpecializers() above, which repairs a URL you
 * already hold. This needs no URL at all, which is the point: candidate ranking can only
 * reorder what a web search happened to return, so when the search never surfaces the
 * legislature's own page the mirror wins by being the only thing present. Measured
 * 2026-09-21: 13 sources across us/ca, us/co and us/nv rested on public.law mirrors whose
 * official equivalents resolved and verified on the first attempt.
 *
 * A builder returns '' whenever it cannot be confident, and nothing here is trusted on its
 * own - the URL it produces still has to pass verifyCandidateContainsSection() like any
 * other candidate. The builder proposes; the gate disposes.
 *
 * Add a jurisdiction here only after fetching one real section from the pattern and READING
 * it. A site that answers 200 for any section number is not evidence the pattern is right.
 */
function sourceOfficialUrlBuilders(): array
{
    return [
        // California — leginfo section viewer, the shape already backing 18 us/ca sources.
        'us/ca' => static function (string $citation, string $section): string {
            $isCorp = (bool)preg_match('/\bcorp(?:oration)?s?\.?\s+code\b/i', $citation);
            $isCivil = (bool)preg_match('/\bciv(?:il)?\.?\s+code\b/i', $citation);
            // Other California codes exist; building one as CIV would be a guess.
            if (!$isCorp && !$isCivil) return '';
            return 'https://leginfo.legislature.ca.gov/faces/codes_displaySection.xhtml?lawCode='
                . ($isCorp ? 'CORP' : 'CIV')
                . '&sectionNum=' . rawurlencode(rtrim($section, '.') . '.');
        },
        // Colorado — the state publishes whole TITLES as PDF, not sections as HTML, so the
        // official link is necessarily coarser to read than a mirror's section page. That is
        // why repointing keeps the mirror as an alternate rather than discarding it.
        'us/co' => static function (string $citation, string $section): string {
            if (!preg_match('/^(\d{1,2})-/', $section, $m)) return '';
            return 'https://content.leg.colorado.gov/sites/default/files/images/olls/crs2024-title-'
                . str_pad($m[1], 2, '0', STR_PAD_LEFT) . '.pdf';
        },
        // Nevada — NRS chapter page, section carried in the fragment the site's own anchors use.
        'us/nv' => static function (string $citation, string $section): string {
            if (!preg_match('/\b(?:NRS|Nev\.\s*Rev\.\s*Stat\.)/i', $citation)) return '';
            if (!preg_match('/^(\d{1,3})\.(\d+[A-Za-z]?)$/', $section, $m)) return '';
            return 'https://www.leg.state.nv.us/NRS/NRS-' . $m[1] . '.html#NRS' . $m[1] . 'Sec' . $m[2];
        },
        // District of Columbia — the Council's per-section page. Added 2026-10-12: 24 of 27 DC sources pointed at a law
        // firm's Condominium Act PDFs, and the firm took six of them down (HTTP 404). §§ 42-1903.03, .08 and .12 each
        // answered here with their own text; three DC sources already used this shape.
        'us/dc' => static function (string $citation, string $section): string {
            if (!preg_match('/\bD\.?\s*C\.?\s+(?:Official\s+)?Code\b/i', $citation)) return '';
            if (!preg_match('/^\d{1,2}[A-Za-z]?-\d{3,4}(?:\.\d{1,3}[A-Za-z]?)?$/', $section)) return '';
            return 'https://code.dccouncil.gov/us/dc/council/code/sections/' . $section;
        },
        // North Carolina — per-section HTML. The chapter page all 9 stored sources point at is
        // a table of section headings, which is why 8 of them screen as a citation list. Use
        // the HTML form, not the PDF: the PDF of the same section carries the heading and no
        // statutory text, and is correctly refused by the heading-only rule.
        'us/nc' => static function (string $citation, string $section): string {
            if (!preg_match('/^(\d{1,3}[A-Za-z]?)-/', $section, $m)) return '';
            return 'https://www.ncleg.gov/EnactedLegislation/Statutes/HTML/BySection/Chapter_'
                . $m[1] . '/GS_' . $section . '.html';
        },
        // Oklahoma — the legislature publishes each TITLE as one PDF (its statutes page is an iframe over a static index of
        // those links), with sections headed "§60-855.". Read 2026-10-04: os60.pdf, 334 pages, §§ 60-501 and 60-851 found.
        'us/ok' => static function (string $citation, string $section): string {
            if (
                !preg_match('/\b(\d{1,3}[A-Z]?)\s*O\.?\s*S\.?(?![A-Za-z])/i', $citation, $m)
                && !preg_match('/\btit(?:le|\.)?\s*(\d{1,3}[A-Z]?)\b/i', $citation, $m)
            ) return '';
            return 'https://www.oklegislature.gov/OK_Statutes/CompleteTitles/os' . strtoupper($m[1]) . '.pdf';
        },
        // Massachusetts — per-section page; the site fills in the part and title from the chapter. Read 2026-10-08:
        // c. 183A § 5 and c. 157B § 5 each answered with their own section text.
        'us/ma' => static function (string $citation, string $section): string {
            $scoped = citationChapterSections($citation, 'us/ma');
            foreach ($scoped as $pair) {
                if (strcasecmp($pair['token'], $section) === 0) return 'https://malegislature.gov/Laws/GeneralLaws/Chapter' . $pair['chapter'] . '/Section' . $pair['section'];
            }
            return '';
        },
        // New Hampshire — per-section page, which needs the chapter's title numeral. Read 2026-10-08: 356-B:45 and 356-B:40-c
        // (title XXXI) and 301-A:5, 292:6 (title XXVII) answered with their own text; a wrong title is a 404.
        'us/nh' => static function (string $citation, string $section): string {
            $titles = ['356-B' => 'XXXI', '301-A' => 'XXVII', '292' => 'XXVII'];
            foreach (citationChapterSections($citation, 'us/nh') as $pair) {
                $title = $titles[strtoupper($pair['chapter'])] ?? '';
                if ($title !== '' && strcasecmp($pair['token'], $section) === 0) return 'https://gc.nh.gov/rsa/html/' . $title . '/' . $pair['chapter'] . '/' . $pair['chapter'] . '-' . $pair['section'] . '.htm';
            }
            return '';
        },
        // Ohio — per-section page. The chapter page holds the whole chapter (210 KB for ch. 1702) and opens at its
        // contents, so a reader is left to scroll for the section. Read 2026-10-03: §§ 5311.05 and 1702.30 shown with
        // their text.
        'us/oh' => static function (string $citation, string $section): string {
            if (!preg_match('/^\d{3,4}\.\d+$/', $section)) return '';
            return 'https://codes.ohio.gov/ohio-revised-code/section-' . $section;
        },
        // Texas — chapter page, which carries every section's text. The two-letter code in the
        // path differs per code, so only codes read from a real page are built. Property Code
        // added 2026-09-22 (3 of 3 sections verified); Business Organizations Code 2026-09-25
        // (§§ 22.153 and 22.201 found on BO.22.htm, a made-up § 22.999 not found).
        'us/tx' => static function (string $citation, string $section): string {
            if (preg_match('/\bbus(?:iness)?\.?\s*org(?:anization)?s?\.?\s*code\b/i', $citation)) {
                $code = 'BO';
            } elseif (preg_match('/\bprop(?:erty)?\.?\s+code\b/i', $citation)) {
                $code = 'PR';
            } else {
                return '';
            }
            if (!preg_match('/^(\d{1,3})\./', $section, $m)) return '';
            return 'https://statutes.capitol.texas.gov/Docs/' . $code . '/htm/' . $code . '.' . $m[1] . '.htm';
        },
        // Virginia — per-section page. The chapter pages sources were linked to are tables of
        // contents. Read 2026-09-26: §§ 55.1-1815, 55.1-1941, 55.1-2106, 54.1-2354.4 and 55.1-1977
        // shown with their text; a made-up § 55.1-1899 not found.
        'us/va' => static function (string $citation, string $section): string {
            if (!preg_match('/^\d{1,3}(?:\.\d+)?-\d+(?:\.\d+)?$/', $section)) return '';
            return 'https://law.lis.virginia.gov/vacode/' . $section . '/';
        },
    ];
}

/**
 * Official chapter indexes: the page listing every section a chapter contains. It is the
 * second of two signals that a cited section does not exist, so add a jurisdiction only after
 * reading one of its index pages, exactly as for the URL builders above.
 */
function sourceOfficialChapterIndexBuilders(): array
{
    return [
        'us/nc' => static function (string $chapter): string {
            return preg_match('/^\d{1,3}[A-Za-z]?$/', $chapter)
                ? 'https://www.ncleg.gov/Laws/GeneralStatuteSections/Chapter' . $chapter
                : '';
        },
    ];
}

/** The chapter a section belongs to: "47F-3-107.2" is in 47F, "116.3102" in 116. */
function sourceSectionChapter(string $section): string
{
    return preg_match('/^(\d{1,3}[A-Za-z]?)[.\-]\d/', trim($section), $m) ? $m[1] : '';
}

/** True when a section's official URL is its whole chapter, which then lists every section. */
function sourceOfficialUrlIsChapterWide(string $url, string $section): bool
{
    $page = (string)preg_replace('/#.*$/', '', $url);
    $squashed = (string)preg_replace('/[^0-9A-Za-z]/', '', $section);
    return $page !== '' && !str_contains($page, $section) && ($squashed === '' || !str_contains($page, $squashed));
}

/**
 * Sections a chapter index lists, keyed by lower-cased section, true when the entry itself
 * says repealed or reserved. Empty when too few are found to trust the reading.
 */
function sourceParseChapterIndexSections(string $text, string $chapter, bool $markRepealed = true): array
{
    if ($chapter === '') return [];
    $text = normalizeLegalTextWhitespace($text);
    $q = preg_quote($chapter, '/');
    if (!preg_match_all('/\b(' . $q . '[.\-]\d+[A-Za-z]?(?:[.\-]\d+[A-Za-z]?)*)\b((?:(?!\b' . $q . '[.\-]\d).){0,160})/s', $text, $m, PREG_SET_ORDER)) {
        return [];
    }

    $sections = [];
    foreach ($m as $row) {
        $key = strtolower($row[1]);
        $sections[$key] = !empty($sections[$key]) || ($markRepealed && (bool)preg_match('/\b(?:repealed|reserved)\b/i', $row[2]));
    }
    return count($sections) >= 5 ? $sections : [];
}

/** 'exists', 'repealed', 'absent', or 'unknown' when the index could not be read. */
function sourceSectionExistenceInIndex(array $index, string $section): string
{
    if (!$index) return 'unknown';
    $key = strtolower((string)preg_replace('/(?:\s*\([0-9a-zA-Z]{1,4}\))+$/', '', trim($section)));
    if (!array_key_exists($key, $index)) return 'absent';
    return $index[$key] ? 'repealed' : 'exists';
}

/**
 * Orders two section numbers. Hyphen-separated parts compare as whole numbers (47F-3-10 after
 * 47F-3-9); after a part's first dot the rest is a decimal fraction, which is how NRS 116.3102
 * falls before 116.795 and AS 34.08.800 after 34.08.010.
 */
function sourceSectionCompare(string $a, string $b): int
{
    $parts = static function (string $s): array {
        $out = [];
        foreach (explode('-', strtolower(trim($s))) as $segment) {
            $dot = explode('.', $segment);
            preg_match('/^(\d*)([a-z]*)$/', array_shift($dot), $m);
            $out[] = [(int)($m[1] ?? 0), (string)($m[2] ?? '')];
            foreach ($dot as $fraction) {
                preg_match('/^(\d*)([a-z]*)$/', $fraction, $f);
                $out[] = [(float)('0.' . (($f[1] ?? '') === '' ? '0' : $f[1])), (string)($f[2] ?? '')];
            }
        }
        return $out;
    };
    return $parts($a) <=> $parts($b);
}

/** The section's enclosing unit: everything before its last hyphen, or else its last dot. */
function sourceSectionParent(string $section): string
{
    $bare = (string)preg_replace('/(?:\s*\([0-9a-zA-Z]{1,4}\))+$/', '', trim($section));
    $cut = str_contains($bare, '-') ? strrpos($bare, '-') : strrpos($bare, '.');
    return $cut === false ? '' : strtolower(substr($bare, 0, $cut));
}

/**
 * Whether a section falls between the first and last listed sections of its own enclosing
 * unit. A listing that only spans part of a title proves nothing outside that span:
 * Connecticut's chapter 828 page lists 47-200 to 47-295, which says nothing about 47-68a.
 */
function sourceSectionWithinListedRange(array $index, string $section): bool
{
    $parent = sourceSectionParent($section);
    $peers = array_values(array_filter(array_keys($index), static fn($k): bool => sourceSectionParent((string)$k) === $parent));
    if (!$peers) return false;
    usort($peers, 'sourceSectionCompare');
    $bare = strtolower((string)preg_replace('/(?:\s*\([0-9a-zA-Z]{1,4}\))+$/', '', trim($section)));
    return sourceSectionCompare($bare, (string)$peers[0]) >= 0 && sourceSectionCompare($bare, (string)end($peers)) <= 0;
}

/** Chapter index URL from a learned or proposed template, or ''. */
function sourceRenderChapterIndexTemplate(string $template, string $section): string
{
    $chapter = sourceSectionChapter($section);
    if (trim($template) === '' || $chapter === '') return '';
    $url = strtr($template, [
        '{chapter}' => $chapter,
        '{chapter_padded3}' => str_pad($chapter, 3, '0', STR_PAD_LEFT),
        '{parent}' => sourceSectionParent($section),
    ]);
    return !str_contains($url, '{') && filter_var($url, FILTER_VALIDATE_URL) ? $url : '';
}

/**
 * How a learned or AI-proposed pattern may be used to judge existence: 'index', 'page' or
 * 'none'. Only a pattern that passed the full proof counts, and only for a chapter it was
 * proven on unless it was proven across two or more.
 */
function sourcePatternExistenceMode(array $entry, string $section): string
{
    $proof = is_array($entry['proof'] ?? null) ? $entry['proof'] : [];
    if (empty($proof['passed'])) return 'none';
    $proven = array_map('strtolower', (array)($proof['proven_chapters'] ?? []));
    if (count($proven) < 2 && !in_array(strtolower(sourceSectionChapter($section)), $proven, true)) return 'none';
    if (trim((string)($entry['index_template'] ?? '')) !== '' && !empty($proof['index_passed'])) return 'index';
    return !empty($proof['chapter_wide']) ? 'page' : 'none';
}

/**
 * Whether a section exists in the official code: read from a hand-written chapter index,
 * otherwise from a hand-written builder's whole-chapter page (Nevada, Colorado), otherwise
 * from a learned or AI-proposed pattern that passed the full proof in url_pattern_learning.php.
 * On a full-text page "repealed" near a number is ordinary prose, so it is ignored.
 */
function sourceCitedSectionExistence(string $jKey, string $section, string $citation = ''): string
{
    static $indexes = [];

    $jKey = strtolower(trim($jKey));
    $chapter = sourceSectionChapter($section);
    if ($chapter === '') return 'unknown';

    $builder = sourceOfficialChapterIndexBuilders()[$jKey] ?? null;
    $url = is_callable($builder) ? (string)$builder($chapter) : '';
    $markRepealed = true;
    $guarded = false;
    if ($url === '' && !isset(sourceOfficialUrlBuilders()[$jKey])) {
        // A learned or AI-proposed pattern, trusted only once proven; its listings get the range guard.
        $entry = loadSourceInferredUrlPatterns()[$jKey] ?? [];
        $mode = sourcePatternExistenceMode(is_array($entry) ? $entry : [], $section);
        if ($mode === 'none') return 'unknown';
        $guarded = true;
        // A learned index may be full statute text, where "repealed" is ordinary prose.
        $markRepealed = false;
        if ($mode === 'index') {
            $url = sourceRenderChapterIndexTemplate((string)$entry['index_template'], $section);
        } else {
            $page = sourceOfficialUrlForSection($jKey, $citation !== '' ? $citation : ('§ ' . $section), $section);
            if ($page === '' || !sourceOfficialUrlIsChapterWide($page, $section)) return 'unknown';
            $url = (string)preg_replace('/#.*$/', '', $page);
        }
        if ($url === '') return 'unknown';
    } elseif ($url === '') {
        $page = sourceOfficialUrlForSection($jKey, $citation !== '' ? $citation : ('§ ' . $section), $section);
        if ($page === '' || !sourceOfficialUrlIsChapterWide($page, $section)) return 'unknown';
        $url = (string)preg_replace('/#.*$/', '', $page);
        $markRepealed = false;
    }

    $cacheKey = $url . '|' . $chapter . '|' . ($markRepealed ? 'index' : 'text');
    if (!array_key_exists($cacheKey, $indexes)) {
        throttleHostRequest((string)(parse_url($url, PHP_URL_HOST) ?: ''));
        $document = fetchUrlDocument($url, sourceValidationPolicy()['fetch_retry_timeout_secs']);
        $indexes[$cacheKey] = !empty($document['ok'])
            ? sourceParseChapterIndexSections((string)($document['text'] ?? ''), $chapter, $markRepealed)
            : [];
    }
    $state = sourceSectionExistenceInIndex($indexes[$cacheKey], $section);
    if ($guarded && $state === 'absent' && !sourceSectionWithinListedRange($indexes[$cacheKey], $section)) return 'unknown';
    return $state;
}

/** The citation with one section removed, or unchanged when it cannot be removed cleanly. */
function sourceCitationWithoutSection(string $citation, string $section): string
{
    $q = preg_quote($section, '/');
    $out = (string)preg_replace('/,\s*' . $q . '(?![0-9A-Za-z.\-])|(?<![0-9A-Za-z.\-])' . $q . '\s*,\s*/', '', $citation, 1);
    if ($out === $citation || in_array($section, extractCitedSectionTokens($out), true)) return $citation;
    if (count(extractCitedSectionTokens($out)) === 1) $out = (string)preg_replace('/§§\s*/u', '§ ', $out, 1);
    return $out;
}

/**
 * Removes from a screened source any secondary section the official code does not contain.
 * Two signals are required, because a missing page alone is also what an outage or a
 * renumbering looks like: the section's own page returned 404 while another page on the same
 * host screened ok, and the chapter index omits the section or marks it repealed. Where the
 * section's page is its whole chapter, reading that page completely is the first signal. A
 * primary or sole section is never removed; it is recorded in nonexistent_sections for repair.
 *
 * @return array<int,array{section:string,existence:string}> the sections removed
 */
function sourceCorrectNonexistentCitedSections(array &$source, string $jKey, string $at, ?callable $existence = null): array
{
    $existence ??= 'sourceCitedSectionExistence';
    $original = trim((string)($source['citation'] ?? ''));
    $perUrl = is_array($source['link_url_status'] ?? null) ? $source['link_url_status'] : [];
    $tokens = extractCitedSectionTokens($original);
    if (!$tokens || !$perUrl) return [];

    $okHosts = [];
    foreach ($perUrl as $u => $st) {
        if ((string)($st['status'] ?? '') === 'ok') $okHosts[strtolower((string)(parse_url((string)$u, PHP_URL_HOST) ?: ''))] = true;
    }

    $primary = sourceExtractPrimarySectionToken($original);
    $citation = $original;
    $urls = array_values(array_filter(array_map('trim', explode('|', (string)($source['url'] ?? '')))));
    $removed = [];
    $flagged = [];

    foreach ($tokens as $token) {
        $token = (string)$token;
        $url = sourceOfficialUrlForSection($jKey, $original, $token);
        if ($url === '') continue;
        $chapterWide = sourceOfficialUrlIsChapterWide($url, $token);
        if (!$chapterWide) {
            if ((string)($perUrl[$url]['status'] ?? '') !== 'not_found') continue;
            if (!isset($okHosts[strtolower((string)(parse_url($url, PHP_URL_HOST) ?: ''))])) continue;
        }
        $state = (string)$existence($jKey, $token, $original);
        if ($state !== 'absent' && $state !== 'repealed') continue;

        if (strcasecmp($token, $primary) === 0 || count($tokens) - count($removed) <= 1) {
            $flagged[] = $token;
            continue;
        }
        $next = sourceCitationWithoutSection($citation, $token);
        if ($next === $citation) {
            $flagged[] = $token;
            continue;
        }
        $citation = $next;
        $urls = array_values(array_filter($urls, static fn(string $u): bool => $u !== $url || $chapterWide));
        if (!$chapterWide) unset($perUrl[$url]);
        $removed[] = ['section' => $token, 'existence' => $state];
    }

    $source['nonexistent_sections'] = $flagged;
    if (!$removed) return [];

    $corrections = is_array($source['citation_corrections'] ?? null) ? $source['citation_corrections'] : [];
    $corrections[] = [
        'at' => $at,
        'before' => $original,
        'after' => $citation,
        'removed' => array_column($removed, 'section'),
        'reason' => 'The removed section(s) are not in the official code: each page returned HTTP 404 while another page on the same site screened ok, and the official chapter index '
            . (in_array('repealed', array_column($removed, 'existence'), true) ? 'omits them or lists them as repealed or reserved.' : 'omits them.'),
    ];
    $source['citation_corrections'] = $corrections;
    $source['citation'] = $citation;
    $source['url'] = implode('|', $urls);
    $source['link_url_status'] = $perUrl;
    return $removed;
}

/**
 * The pieces of a citation a publisher might put in a URL.
 *
 * Deliberately more than just the section number: Colorado files by TITLE (38-33.3-302 lives
 * in title 38, and 7-128-401 in a zero-padded "07"), Nevada splits chapter from section
 * (116.31152 becomes NRS-116 plus Sec31152), and California keys the code itself into the
 * query (CIV vs CORP). A pattern learner that only knew the whole section token would find no
 * match in any of those.
 *
 * Values are deduplicated by preference order, so where two names carry the same string the
 * more general one wins. That is what lets Colorado's "38" and "07" produce ONE template
 * rather than two: both resolve to head_padded.
 */
/**
 * The code title a citation names outright ("13-B M.R.S.", "Tit. 13-B", "25 Del. C.", "68 Pa.C.S."), upper-cased, or ''.
 * Only an explicit title counts; a title that is merely the head of the section number (Ala. Code § 10A-3-2.06) is not one.
 */
function sourceCitationTitle(string $citation): string
{
    if (preg_match('/\b(?:tit\.?|title)\s*(\d+[A-Z]?(?:-[A-Z])?)\b/i', $citation, $m)
        || preg_match('/\b(\d+[A-Z]?(?:-[A-Z])?)\s+(?:M\.?\s?R\.?\s?S\.?\s?A?\.?|Del\.?\s*C\.|Pa\.?\s*C\.?\s*S\.?)(?=\W|$)/i', $citation, $m)) {
        return strtoupper($m[1]);
    }
    return '';
}

function sourceCitationUrlTokens(string $citation, bool $forRendering = false): array
{
    $section = sourceExtractPrimarySectionToken($citation);
    if ($section === '') return [];

    $tokens = ['section' => $section];
    $tokens['section_squashed'] = (string)preg_replace('/[^0-9A-Za-z]/', '', $section);

    if (preg_match('/^(\d+)[-.]/', $section, $m)) {
        $tokens['head_padded'] = str_pad($m[1], 2, '0', STR_PAD_LEFT);
        $tokens['head'] = $m[1];
    }
    if (preg_match('/^(\d+)\.(.+)$/', $section, $m)) {
        $tokens['chapter'] = $m[1];
        // Oregon files chapter 94 as ors094.html, so an unpadded chapter builds the wrong page.
        $tokens['chapter_padded3'] = str_pad($m[1], 3, '0', STR_PAD_LEFT);
        $tokens['tail_squashed'] = (string)preg_replace('/[^0-9A-Za-z]/', '', $m[2]);
        $tokens['tail'] = $m[2];
    }
    // California keys the code into the URL, so the code name is part of the address.
    if (preg_match('/\b(civ(?:il)?|corp(?:orations?)?|gov(?:ernment)?|educ?|penal|prob(?:ate)?|veh(?:icle)?)\b/i', $citation, $m)) {
        $word = strtolower($m[1]);
        $tokens['code'] = str_starts_with($word, 'civ') ? 'CIV'
            : (str_starts_with($word, 'corp') ? 'CORP' : strtoupper(substr($word, 0, 4)));
    }

    // Maine files Title 13-B and Title 33 in different folders (statutes/13-B/title13-Bsec602.html), so a pattern learned
    // only from Title 33 links built every Title 13-B link to the Title 33 section of the same number.
    $title = sourceCitationTitle($citation);
    if ($title !== '') $tokens['title'] = $title;

    $preference = ['section', 'section_squashed', 'tail_squashed', 'tail', 'chapter', 'chapter_padded3', 'head_padded', 'head', 'code', 'title'];
    $seen = [];
    $out = [];
    foreach ($preference as $name) {
        $value = (string)($tokens[$name] ?? '');
        // One-character values match far too much to be safe to substitute.
        if ($value === '' || strlen($value) < 2) continue;
        // Deduplicate only for learning: a template may name either of two equal pieces, as
        // {chapter_padded3} and {chapter} are both "100", and filling it needs both.
        if (!$forRendering && isset($seen[$value])) continue;
        $seen[$value] = true;
        $out[$name] = $value;
    }
    return $out;
}

/**
 * Learns a URL template from citation/URL pairs a jurisdiction ALREADY has on file.
 *
 * The pattern usually does not need researching: a state normally accumulates official links
 * before it picks up a stray mirror, so the answer is already in rules.json. California had 18
 * leginfo URLs sitting beside the 7 mirrors the whole time.
 *
 * Substitution runs longest value first so a short token cannot eat part of a longer one, and
 * only the path/query/fragment is rewritten - rewriting the host would turn an accident of
 * numbering into a different website.
 *
 * @param array<int,array{citation:string,url:string}> $pairs
 * @return array{template:string,support:int,groups:array<string,int>}
 */
function sourceInferUrlTemplateFromPairs(array $pairs): array
{
    $groups = [];
    foreach ($pairs as $pair) {
        $url = trim((string)($pair['url'] ?? ''));
        $tokens = sourceCitationUrlTokens((string)($pair['citation'] ?? ''));
        if ($url === '' || empty($tokens)) continue;

        $parsed = parse_url($url);
        if (!is_array($parsed) || empty($parsed['host'])) continue;

        $prefix = (string)($parsed['scheme'] ?? 'https') . '://' . (string)$parsed['host'];
        $tail = (string)($parsed['path'] ?? '');
        if (isset($parsed['query'])) $tail .= '?' . $parsed['query'];
        if (isset($parsed['fragment'])) $tail .= '#' . $parsed['fragment'];

        uasort($tokens, static fn(string $a, string $b): int => strlen($b) <=> strlen($a));

        $replaced = 0;
        foreach ($tokens as $name => $value) {
            if (!str_contains($tail, $value)) continue;
            $tail = str_replace($value, '{' . $name . '}', $tail);
            $replaced++;
        }
        if ($replaced === 0) continue;

        $template = $prefix . $tail;
        $groups[$template] = ($groups[$template] ?? 0) + 1;
    }

    if (empty($groups)) return ['template' => '', 'support' => 0, 'groups' => []];

    // The most common shape can still be wrong: Oregon's chapter-94 links make ors0{chapter}
    // look right, which builds ors0100.html for chapter 100. Choose the template that rebuilds
    // the most stored links exactly, and report that count as its support.
    $normalize = static fn(string $u): string => strtolower(rtrim(trim($u), '/'));
    $best = '';
    $bestScore = -1;
    foreach ($groups as $candidate => $count) {
        $score = 0;
        foreach ($pairs as $pair) {
            $rebuilt = sourceRenderOfficialUrlTemplate((string)$candidate, (string)($pair['citation'] ?? ''));
            if ($rebuilt !== '' && $normalize($rebuilt) === $normalize((string)($pair['url'] ?? ''))) $score++;
        }
        if ($score > $bestScore || ($score === $bestScore && $count > ($groups[$best] ?? 0))) {
            $best = (string)$candidate;
            $bestScore = $score;
        }
    }
    return ['template' => $best, 'support' => $bestScore, 'groups' => $groups];
}

/** Fills a learned template for one citation, or '' if the citation lacks a needed piece. */
function sourceRenderOfficialUrlTemplate(string $template, string $citation): string
{
    if (trim($template) === '') return '';
    $tokens = sourceCitationUrlTokens($citation, true);

    $url = (string)preg_replace_callback('/\{([a-z0-9_]+)\}/', static function (array $m) use ($tokens): string {
        return (string)($tokens[$m[1]] ?? "\0");
    }, $template);

    // A template asked for a piece this citation does not have; guessing would invent a link.
    if (str_contains($url, "\0")) return '';

    return filter_var($url, FILTER_VALIDATE_URL) ? $url : '';
}

function sourceInferredUrlPatternsPath(): string
{
    $base = systemBase();
    return $base === '' ? '' : $base . '/official_url_patterns.json';
}

function loadSourceInferredUrlPatterns(): array
{
    $path = sourceInferredUrlPatternsPath();
    if ($path === '' || !is_file($path)) return [];
    $data = json_decode((string)@file_get_contents($path), true);
    return is_array($data) ? $data : [];
}

function saveSourceInferredUrlPatterns(array $patterns): bool
{
    $path = sourceInferredUrlPatternsPath();
    if ($path === '') return false;
    return @file_put_contents($path, json_encode($patterns, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) !== false;
}

/**
 * Whether a learned template can build a link for a citation's title. A pattern learned from one title's links carries
 * that title as fixed text, and a citation of another title would get the page of the same section number in the wrong
 * title, which matches the section number and so passes the code's containment check (2026-10-13: 33 M.R.S. §602 served
 * as 13-B M.R.S. §602). Only a pattern with a number in its fixed path can be carrying a title; Alabama's
 * "?section={section}" is not, and a title that heads the section number (Ala. Code § 10A-3-2.06) is in the link anyway.
 */
function sourceLearnedTemplateFitsTitle(string $template, string $citation, string $section): bool
{
    $title = sourceCitationTitle($citation);
    if ($title === '' || str_contains($template, '{title}') || str_starts_with(strtoupper($section), $title)) return true;
    $fixedPath = (string)preg_replace('/\{[a-z0-9_]+\}/', '', (string)preg_replace('~^[a-z]+://[^/]+~i', '', $template));
    return !preg_match('/\d/', $fixedPath) || str_contains(strtoupper($fixedPath), $title);
}

/** The official URL for this citation, or '' when this jurisdiction has no known pattern. */
function sourceOfficialUrlForCitation(string $jKey, string $citation): string
{
    return sourceOfficialUrlForSection($jKey, $citation, sourceExtractPrimarySectionToken($citation));
}

/** The official URL for one section named in a citation, which may name several. */
function sourceOfficialUrlForSection(string $jKey, string $citation, string $section): string
{
    $jKey = strtolower(trim($jKey));
    $section = trim($section);
    if ($section === '') return '';

    $builder = sourceOfficialUrlBuilders()[$jKey] ?? null;
    if (is_callable($builder)) {
        $url = trim((string)$builder($citation, $section));
        return filter_var($url, FILTER_VALIDATE_URL) ? $url : '';
    }

    // Hand-written builders win: they were confirmed by a person reading a real section.
    $template = (string)(loadSourceInferredUrlPatterns()[$jKey]['template'] ?? '');
    if ($template === '') return '';
    if (!sourceLearnedTemplateFitsTitle($template, $citation, $section)) return '';
    $primary = sourceExtractPrimarySectionToken($citation);
    if ($primary === '') return '';
    return sourceRenderOfficialUrlTemplate($template, str_replace($primary, $section, $citation));
}

/**
 * Applies the first matching entry from sourceDiscoveryUrlSpecializers() to $url, or
 * returns $url unchanged if no specializer matches (the common case for every
 * jurisdiction that has no known link quirk).
 */
function sourceDiscoverySpecializeUrl(string $url, string $citation): string
{
    $url = trim($url);
    if ($url === '') return $url;

    $parsed = parse_url($url);
    if (!is_array($parsed)) return $url;
    if (!empty($parsed['query'])) return $url;

    $host = strtolower((string)($parsed['host'] ?? ''));
    $path = rtrim((string)($parsed['path'] ?? ''), '/');

    foreach (sourceDiscoveryUrlSpecializers() as $specializer) {
        if ($host !== strtolower((string)($specializer['host'] ?? ''))) continue;
        if ($path !== rtrim((string)($specializer['path'] ?? ''), '/')) continue;
        $build = $specializer['build'] ?? null;
        if (!is_callable($build)) continue;
        $suffix = (string)$build($citation);
        if ($suffix !== '') return $url . $suffix;
    }

    return $url;
}

function sourceDiscoveryProgressPath(string $progressId, ?int $uidOverride = null): string
{
    $cleanId = preg_replace('/[^a-zA-Z0-9_\-]/', '', $progressId);
    if ($cleanId === '') return '';
    $cacheDir = systemBase() . '/cache/source_discovery_progress';
    if (!is_dir($cacheDir)) @mkdir($cacheDir, 0775, true);
    // A CLI subprocess (e.g. bootstrap_jurisdiction_regimes.php run via shell_exec) has no
    // HTTP session, so $_SESSION['uid'] there is always 0 - silently writing to a different
    // file than the browser's own polling request reads, which would make progress updates
    // never appear despite everything else working. Callers without a session pass the uid
    // they already know some other way (e.g. --uid= on the command line).
    $uid = $uidOverride ?? (int)($_SESSION['uid'] ?? 0);
    return $cacheDir . '/uid_' . $uid . '_' . $cleanId . '.json';
}

function saveSourceDiscoveryProgress(string $progressId, array $progress, ?int $uidOverride = null): void
{
    $path = sourceDiscoveryProgressPath($progressId, $uidOverride);
    if ($path === '') return;
    $progress['updated_at'] = date('c');
    @file_put_contents($path, json_encode($progress, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
}

function loadSourceDiscoveryProgress(string $progressId): array
{
    $path = sourceDiscoveryProgressPath($progressId);
    if ($path === '' || !is_file($path)) return [];
    $data = json_decode((string)@file_get_contents($path), true);
    return is_array($data) ? $data : [];
}

/**
 * Stop requests use their own sentinel file rather than a flag inside the progress
 * file, because the running loop rewrites progress each iteration and would
 * otherwise overwrite a stop that arrived mid-iteration.
 */
function sourceDiscoveryCancelPath(string $progressId): string
{
    $path = sourceDiscoveryProgressPath($progressId);
    return $path === '' ? '' : $path . '.cancel';
}

function requestSourceDiscoveryCancel(string $progressId): bool
{
    $path = sourceDiscoveryCancelPath($progressId);
    if ($path === '') return false;
    return @file_put_contents($path, date('c')) !== false;
}

function sourceDiscoveryCancelRequested(string $progressId): bool
{
    $path = sourceDiscoveryCancelPath($progressId);
    return $path !== '' && is_file($path);
}

function clearSourceDiscoveryCancel(string $progressId): void
{
    $path = sourceDiscoveryCancelPath($progressId);
    if ($path !== '' && is_file($path)) @unlink($path);
}

/**
 * Topic coverage for one jurisdiction, keyed strictly on each source's explicit
 * topic_keys[]. The relevance-scoring path used by Verify Source can associate a
 * source with extra topics, but that is not deterministic enough to tell an
 * operator "this topic has no source", so it is deliberately not used here.
 */
function sourceCoveredTopicKeys(array $rules): array
{
    $covered = [];
    foreach ((array)($rules['sources'] ?? []) as $source) {
        if (!is_array($source)) continue;
        foreach ((array)($source['topic_keys'] ?? []) as $topicKey) {
            $normalized = normalizeSourceTopicKey((string)$topicKey);
            if ($normalized !== '') $covered[$normalized] = true;
        }
    }
    return $covered;
}

/**
 * Resolve gap presets to concrete jurisdiction and topic selections.
 * Each preset reports the jurisdiction and topic sides of the pairs it matched;
 * a run covers the cross-product, which is a superset of those pairs.
 */
function sourceCoverageGapPresets(string $layer): array
{
    $policy = sourceDiscoveryPolicy();
    $allTopics = [];
    foreach (sourceDiscoveryTopicDefinitions([]) as $topic) {
        $allTopics[] = (string)$topic['topic_key'];
    }

    $presets = [
        'never_searched' => ['label' => 'No source linked yet', 'j' => [], 't' => [], 'pairs' => 0],
        'review_overdue' => ['label' => 'Review overdue or due soon', 'j' => [], 't' => [], 'pairs' => 0],
        'unverified_sources' => ['label' => 'Sources never verified', 'j' => [], 't' => [], 'pairs' => 0],
    ];
    $add = function (string $preset, string $jKey, array $topicKeys) use (&$presets) {
        if (empty($topicKeys)) return;
        $presets[$preset]['j'][$jKey] = true;
        foreach ($topicKeys as $topicKey) {
            $presets[$preset]['t'][$topicKey] = true;
        }
        $presets[$preset]['pairs'] += count($topicKeys);
    };

    $today = new DateTimeImmutable('today');
    $jurisdictionCount = 0;

    foreach (allJurisdictions() as $jurisdiction) {
        $jKey = (string)($jurisdiction['key'] ?? '');
        if ($jKey === '') continue;
        $jurisdictionCount++;

        $rules = loadRulesJson($jKey, $layer);
        $covered = sourceCoveredTopicKeys($rules);

        $missing = array_values(array_filter($allTopics, static fn(string $t): bool => !isset($covered[$t])));
        $add('never_searched', $jKey, $missing);

        if (empty($rules)) continue;
        $coveredList = array_keys($covered);

        $due = trim((string)($rules['next_review_due'] ?? ''));
        if ($due === '') {
            $lastVerified = effectiveRulesLastVerified($rules);
            if ($lastVerified !== '' && !empty($covered)) {
                try {
                    $due = computeNextReviewDueDateFromVerification(new DateTimeImmutable($lastVerified));
                } catch (\Exception $e) {
                    $due = '';
                }
            }
        }
        if ($due !== '') {
            try {
                $daysUntilDue = (int)$today->diff(new DateTimeImmutable($due))->format('%r%a');
                if ($daysUntilDue <= 30) $add('review_overdue', $jKey, $coveredList);
            } catch (\Exception $e) {
                // Unparseable due date is not treated as overdue.
            }
        }

        $unverifiedTopics = [];
        foreach ((array)($rules['sources'] ?? []) as $source) {
            if (!is_array($source)) continue;
            $sourceTopics = [];
            foreach ((array)($source['topic_keys'] ?? []) as $topicKey) {
                $normalized = normalizeSourceTopicKey((string)$topicKey);
                if ($normalized !== '') $sourceTopics[] = $normalized;
            }
            if (empty($sourceTopics)) continue;

            if (trim((string)($source['last_verified'] ?? '')) === '') {
                $unverifiedTopics = array_merge($unverifiedTopics, $sourceTopics);
            }
        }
        $add('unverified_sources', $jKey, array_values(array_unique($unverifiedTopics)));
    }

    $out = [];
    foreach ($presets as $key => $preset) {
        $jurisdictions = array_keys($preset['j']);
        $topics = array_keys($preset['t']);
        sort($jurisdictions);
        sort($topics);
        $out[$key] = [
            'label' => $preset['label'],
            'jurisdictions' => $jurisdictions,
            'topics' => $topics,
            'pair_count' => (int)$preset['pairs'],
        ];
    }

    return [
        'presets' => $out,
        'jurisdictions_total' => $jurisdictionCount,
        'topics_total' => count($allTopics),
    ];
}

function discoveryScopeDir(): string
{
    $base = systemBase();
    if ($base === '') return '';
    $dir = $base . '/discovery_scopes';
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    return is_dir($dir) ? $dir : '';
}

function listDiscoveryScopes(): array
{
    $dir = discoveryScopeDir();
    if ($dir === '') return [];
    $scopes = [];
    foreach (glob($dir . '/*.json') ?: [] as $path) {
        $data = json_decode((string)@file_get_contents($path), true);
        if (!is_array($data) || empty($data['id'])) continue;
        $scopes[] = [
            'id' => (string)$data['id'],
            'name' => (string)($data['name'] ?? ''),
            'jurisdictions' => array_values((array)($data['jurisdictions'] ?? [])),
            'topics' => array_values((array)($data['topics'] ?? [])),
            'owner_uid' => (int)($data['owner_uid'] ?? 0),
            'owner_label' => (string)($data['owner_label'] ?? ''),
            'updated_at' => (string)($data['updated_at'] ?? ''),
            'updated_by_label' => (string)($data['updated_by_label'] ?? ''),
        ];
    }
    usort($scopes, static fn(array $a, array $b): int => strcmp($b['updated_at'], $a['updated_at']));
    return $scopes;
}

function saveDiscoveryScope(string $id, string $name, array $jurisdictions, array $topics): array
{
    $dir = discoveryScopeDir();
    if ($dir === '') return ['ok' => false, 'error' => 'Saved-scope storage is unavailable.'];

    $name = trim(preg_replace('/\s+/', ' ', $name));
    if ($name === '') return ['ok' => false, 'error' => 'Give the saved scope a name.'];

    $cleanId = preg_replace('/[^a-z0-9_\-]/', '', strtolower($id));
    $uid = (int)($_SESSION['uid'] ?? 0);
    $label = trim((string)($_SESSION['user_email'] ?? '')) ?: ('uid ' . $uid);
    $now = date('c');

    $existing = [];
    if ($cleanId !== '' && is_file($dir . '/' . $cleanId . '.json')) {
        $decoded = json_decode((string)@file_get_contents($dir . '/' . $cleanId . '.json'), true);
        if (is_array($decoded)) $existing = $decoded;
    }
    if ($cleanId === '') {
        $cleanId = 'scope_' . date('Ymd_His') . '_' . substr(bin2hex(random_bytes(4)), 0, 8);
    }

    $record = [
        'id' => $cleanId,
        'name' => $name,
        'jurisdictions' => array_values(array_unique(array_map('strval', $jurisdictions))),
        'topics' => array_values(array_unique(array_map('strval', $topics))),
        'owner_uid' => (int)($existing['owner_uid'] ?? $uid),
        'owner_label' => (string)($existing['owner_label'] ?? $label),
        'created_at' => (string)($existing['created_at'] ?? $now),
        'updated_at' => $now,
        'updated_by_label' => $label,
    ];
    if (@file_put_contents($dir . '/' . $cleanId . '.json', json_encode($record, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) === false) {
        return ['ok' => false, 'error' => 'Unable to save the scope.'];
    }
    return ['ok' => true, 'scope' => $record];
}

function deleteDiscoveryScope(string $id): bool
{
    $dir = discoveryScopeDir();
    $cleanId = preg_replace('/[^a-z0-9_\-]/', '', strtolower($id));
    if ($dir === '' || $cleanId === '') return false;
    $path = $dir . '/' . $cleanId . '.json';
    return is_file($path) ? @unlink($path) : false;
}

/**
 * Generic per-admin preference store (server-side counterpart to the browser's
 * localStorage admin prefs). Keyed by uid + name so any admin screen can persist
 * a small piece of draft state that should survive a device change, not just a
 * browser cache clear.
 */
function adminPrefDir(int $uid): string
{
    if ($uid <= 0) return '';
    $base = systemBase();
    if ($base === '') return '';
    $dir = $base . '/admin_prefs/' . $uid;
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    return is_dir($dir) ? $dir : '';
}

function adminPrefPath(int $uid, string $name): string
{
    $dir = adminPrefDir($uid);
    $cleanName = preg_replace('/[^a-zA-Z0-9_\-]/', '', $name);
    return ($dir === '' || $cleanName === '') ? '' : $dir . '/' . $cleanName . '.json';
}

function loadAdminPref(int $uid, string $name)
{
    $path = adminPrefPath($uid, $name);
    if ($path === '' || !is_file($path)) return null;
    $data = json_decode((string)@file_get_contents($path), true);
    return is_array($data) && array_key_exists('value', $data) ? $data['value'] : null;
}

function saveAdminPref(int $uid, string $name, $value): bool
{
    $path = adminPrefPath($uid, $name);
    if ($path === '') return false;
    return @file_put_contents($path, json_encode([
        'value' => $value,
        'updated_at' => date('c'),
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) !== false;
}

/** Hours a claim by an automatic follow-up run holds a state before another page may run it (a paused run's states return). */
const AUTO_FOLLOW_UP_CLAIM_HOURS = 6;

/** Where automatic follow-up remembers each state's last step and reasons, shared by every page and admin. Tests point it elsewhere. */
function autoFollowUpMemoryPath(?string $override = null): string
{
    static $path = null;
    if ($override !== null) $path = $override;
    return $path ?? (systemBase() . '/cache/auto_follow_up.json');
}

/**
 * Claims states for an automatic run ($state 'claimed'), or records them finished ('done'), under one lock. A state is
 * not claimed when it was finished for the same reasons, or claimed for them within AUTO_FOLLOW_UP_CLAIM_HOURS: the same
 * step for the same reasons is not paid for twice, by any page or admin. Returns the states claimed or recorded.
 * With once_daily enabled, a nonempty claim also reserves today's run for the whole system under this same lock.
 *
 * @param array<string,string> $reasons jurisdiction => its step and reasons
 * @return array<int,string>
 */
function autoFollowUpMemoryUpdate(array $reasons, string $state, ?int $now = null): array
{
    global $auto_follow_up_policy;
    $path = autoFollowUpMemoryPath();
    $dir = dirname($path);
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
        throw new RuntimeException('Unable to create automatic follow-up storage.');
    }
    $lock = @fopen($path . '.lock', 'c');
    if (!$lock) throw new RuntimeException('Unable to open the automatic follow-up lock.');
    $taken = [];
    try {
        if (!flock($lock, LOCK_EX)) throw new RuntimeException('Unable to lock automatic follow-up storage.');
        $memory = [];
        if (is_file($path)) {
            $raw = file_get_contents($path);
            if ($raw === false) throw new RuntimeException('Unable to read automatic follow-up storage.');
            $memory = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($memory)) throw new RuntimeException('Invalid automatic follow-up storage.');
        }
        $now ??= time();
        $today = date('Y-m-d', $now);
        $onceDaily = !empty($auto_follow_up_policy['once_daily']);
        if ($state === 'claimed' && $onceDaily && ($memory['_daily_run']['date'] ?? '') === $today) return [];
        foreach ($reasons as $jKey => $reason) {
            $held = is_array($memory[$jKey] ?? null) ? $memory[$jKey] : [];
            if ($state === 'claimed' && (string)($held['reason'] ?? '') === $reason) {
                if (($held['state'] ?? '') === 'done') continue;
                if ((strtotime((string)($held['at'] ?? '')) ?: 0) > $now - AUTO_FOLLOW_UP_CLAIM_HOURS * 3600) continue;
            }
            $memory[$jKey] = ['reason' => $reason, 'state' => $state, 'at' => date('c', $now)];
            $taken[] = (string)$jKey;
        }
        if ($taken) {
            // Reserve the day before work starts, including runs interrupted by closing the page.
            if ($state === 'claimed' && $onceDaily) {
                $memory['_daily_run'] = ['date' => $today, 'at' => date('c', $now)];
            }
            $tmp = $path . '.tmp' . getmypid();
            try {
                $json = json_encode($memory, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                if (file_put_contents($tmp, $json) === false || !rename($tmp, $path)) {
                    throw new RuntimeException('Unable to save the automatic follow-up claim; no run was started.');
                }
            } finally {
                if (is_file($tmp)) unlink($tmp);
            }
        }
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
    return $taken;
}

function initialSourceRulesJson(string $jKey): array
{
    $label = $jKey;
    foreach (allJurisdictions() as $jurisdiction) {
        if ((string)($jurisdiction['key'] ?? '') === $jKey) {
            $label = (string)($jurisdiction['label'] ?? $jKey);
            break;
        }
    }

    return [
        'jurisdiction' => $jKey,
        'jurisdiction_label' => $label,
        'version' => '0.1',
        'effective_date' => '',
        'last_verified' => '',
        'next_review_due' => '',
        'sources' => [],
    ];
}

function sourceDuplicateConsolidationPlan(string $jKey, string $layer): array
{
    $rules = loadRulesJson($jKey, $layer);
    $sources = is_array($rules['sources'] ?? null) ? $rules['sources'] : [];
    $groups = [];
    foreach ($sources as $index => $source) {
        if (!is_array($source)) continue;
        // A rejected source is a settled decision, not a copy to fold into a live one.
        $key = (string)($source['admission_status'] ?? '') === 'rejected' ? 'rejected:' . $index : sourceDuplicateConsolidationKey($source);
        $groups[$key][] = (int)$index;
    }

    $duplicates = [];
    foreach ($groups as $key => $indices) {
        if (count($indices) < 2) continue;
        $keepIndex = $indices[0];
        $duplicates[] = [
            'key' => $key,
            'keep_index' => $keepIndex,
            'remove_indices' => array_values(array_slice($indices, 1)),
            'citation' => (string)($sources[$keepIndex]['citation'] ?? ''),
            'url' => (string)($sources[$keepIndex]['url'] ?? ''),
            'records' => array_map(static function ($index) use ($sources, $keepIndex): array {
                return [
                    'index' => (int)$index,
                    'role' => (int)$index === (int)$keepIndex ? 'keep' : 'merge',
                    'citation' => (string)($sources[$index]['citation'] ?? ''),
                    'url' => (string)($sources[$index]['url'] ?? ''),
                    'urls' => array_values(array_filter(array_map('trim', explode('|', (string)($sources[$index]['url'] ?? ''))))),
                    'last_verified' => (string)($sources[$index]['last_verified'] ?? ''),
                    'topic_keys' => is_array($sources[$index]['topic_keys'] ?? null) ? array_values($sources[$index]['topic_keys']) : [],
                ];
            }, $indices),
            'record_count' => count($indices),
            'topic_keys' => array_values(array_unique(array_merge(...array_map(static function ($index) use ($sources) {
                return is_array($sources[$index]['topic_keys'] ?? null) ? $sources[$index]['topic_keys'] : [];
            }, $indices)))),
        ];
    }

    return [
        'rules' => $rules,
        'source_count' => count($sources),
        'duplicate_groups' => $duplicates,
        'records_to_remove' => array_sum(array_map(static fn(array $group): int => count($group['remove_indices']), $duplicates)),
    ];
}

function applySourceDuplicateConsolidation(string $jKey, string $layer): array
{
    $plan = sourceDuplicateConsolidationPlan($jKey, $layer);
    $rules = $plan['rules'] ?? [];
    $sources = is_array($rules['sources'] ?? null) ? $rules['sources'] : [];
    if (empty($plan['duplicate_groups'])) {
        return ['ok' => true, 'source_count_before' => count($sources), 'source_count_after' => count($sources), 'records_removed' => 0, 'groups_merged' => 0];
    }

    $groups = [];
    foreach ($sources as $index => $source) {
        if (!is_array($source)) continue;
        $key = (string)($source['admission_status'] ?? '') === 'rejected' ? 'rejected:' . $index : sourceDuplicateConsolidationKey($source);
        $groups[$key][] = ['index' => (int)$index, 'source' => $source];
    }

    $consolidated = [];
    $positions = [];
    foreach ($groups as $group) {
        $keeper = $group[0]['source'];
        foreach ($group as $item) $positions[$item['index']] = count($consolidated);
        if (count($group) === 1) {
            $consolidated[] = $keeper;
            continue;
        }

        $topics = [];
        $citations = [];
        $notes = [];
        $urls = [];
        foreach ($group as $item) {
            foreach ((array)($item['source']['topic_keys'] ?? []) as $topicKey) {
                $normalized = normalizeSourceTopicKey((string)$topicKey);
                if ($normalized !== '') $topics[$normalized] = true;
            }
            foreach (array_filter(array_map('trim', explode('|', (string)($item['source']['url'] ?? '')))) as $url) {
                $urls[$url] = true;
            }
            $citation = normalizeSourceCitation((string)($item['source']['citation'] ?? ''));
            if ($citation !== '') $citations[$citation] = true;
            $note = trim((string)($item['source']['notes'] ?? ''));
            if ($note !== '') $notes[$note] = true;
        }
        $keeper['url'] = implode('|', array_keys($urls));
        // Per-URL health is meaningful only for the URLs it names; retain those records along with the links.
        $perUrlStatus = [];
        foreach ($group as $item) {
            foreach ((array)($item['source']['link_url_status'] ?? []) as $url => $status) {
                if (isset($urls[(string)$url])) $perUrlStatus[(string)$url] = $status;
            }
        }
        if ($perUrlStatus) $keeper['link_url_status'] = $perUrlStatus;
        $keeper['topic_keys'] = array_keys($topics);
        sort($keeper['topic_keys']);
        $keeper['consolidated_citations'] = array_keys($citations);
        $keeper['consolidated_notes'] = array_keys($notes);
        $keeper['consolidated_at'] = date('c');
        $consolidated[] = $keeper;
    }

    $rules['sources'] = $consolidated;
    if (!saveRulesJson($jKey, $layer, $rules)) {
        return ['ok' => false, 'error' => 'Unable to save consolidated sources.'];
    }
    renumberCheckRunSourcePositions($jKey, $layer, $positions);

    return [
        'ok' => true,
        'source_count_before' => count($sources),
        'source_count_after' => count($consolidated),
        'records_removed' => count($sources) - count($consolidated),
        'groups_merged' => count($plan['duplicate_groups']),
    ];
}

/**
 * Check-run records point at sources by position, so removing or merging sources must move them
 * too, or badges, "Show me" and evidence attach to the wrong source. $map gives each old position
 * its new one, or null when the source is gone; evidence about a removed source is dropped.
 */
function renumberCheckRunSourcePositions(string $jKey, string $layer, array $map): void
{
    $runPath = aiChecksFile($jKey, $layer);
    $run = is_file($runPath) ? json_decode((string)file_get_contents($runPath), true) : null;
    if (!is_array($run)) return;
    $move = static fn(int $old) => array_key_exists($old, $map) ? $map[$old] : $old;

    $kept = [];
    foreach ((array)($run['records'] ?? []) as $record) {
        $idx = isset($record['source_index']) && is_numeric($record['source_index']) ? (int)$record['source_index'] : null;
        if ($idx !== null) {
            $new = $move($idx);
            if ($new === null && (string)($record['record_stage'] ?? '') === 'evidence') continue;
            $record['source_index'] = $new;
        }
        if (is_array($record['sources_consulted'] ?? null)) {
            $consulted = [];
            foreach ($record['sources_consulted'] as $c) {
                $ci = isset($c['source_index']) && is_numeric($c['source_index']) ? (int)$c['source_index'] : null;
                if ($ci !== null) {
                    $new = $move($ci);
                    if ($new === null) continue;
                    $c['source_index'] = $new;
                }
                $consulted[] = $c;
            }
            $record['sources_consulted'] = $consulted;
        }
        $kept[] = $record;
    }
    $run['records'] = $kept;
    $run['record_count'] = count($kept);
    foreach (['source_index', 'last_source_index'] as $key) {
        if (isset($run[$key]) && is_numeric($run[$key])) $run[$key] = $move((int)$run[$key]);
    }
    @file_put_contents($runPath, json_encode($run, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
}

function sourceDiscoveryPolicy(): array
{
    global $source_discovery_policy;

    // config.php owns these values and already clamps them; duplicating defaults here
    // would let a stale literal silently override the configured policy.
    if (!is_array($source_discovery_policy)) {
        throw new RuntimeException('Source discovery policy is unavailable because docs_factory/config.php was not loaded.');
    }

    return [
        'require_https_url' => (bool)$source_discovery_policy['require_https_url'],
        'verify_topic_match' => (bool)$source_discovery_policy['verify_topic_match'],
        'request_timeout_secs' => (int)$source_discovery_policy['request_timeout_secs'],
        'web_search_tool_version' => (string)$source_discovery_policy['web_search_tool_version'],
        'max_searches_per_topic' => (int)$source_discovery_policy['max_searches_per_topic'],
        'max_candidates_per_topic' => (int)$source_discovery_policy['max_candidates_per_topic'],
        'publisher_fallback_enabled' => !empty($source_discovery_policy['publisher_fallback_enabled']),
        'document_read_sections_per_state' => max(1, (int)($source_discovery_policy['document_read_sections_per_state'] ?? 2000)),
        'document_read_run_budget_usd' => max(1.0, (float)($source_discovery_policy['document_read_run_budget_usd'] ?? 300)),
        'web_search_timeout_secs' => (int)$source_discovery_policy['web_search_timeout_secs'],
        'law_change_recheck_dates' => (array)($source_discovery_policy['law_change_recheck_dates'] ?? ['01-01', '07-01']),
    ];
}

/**
 * The next configured law-change date after $from, as ISO 8601. Answers that only an amendment
 * can change wait for the dates new laws usually take effect, not for a count of days.
 */
function nextLawChangeRecheck(int $from): string
{
    $dates = sourceDiscoveryPolicy()['law_change_recheck_dates'] ?: ['01-01', '07-01'];
    $year = (int)date('Y', $from);
    $best = null;
    foreach ([$year, $year + 1] as $y) {
        foreach ($dates as $md) {
            $t = strtotime($y . '-' . $md . ' 00:00:00');
            if ($t !== false && $t > $from && ($best === null || $t < $best)) $best = $t;
        }
    }
    return date('c', $best ?? ($from + 365 * 86400));
}

function sourceValidationPolicy(): array
{
    global $source_validation_policy;

    // config.php owns these values and already clamps them; duplicating defaults here
    // would let a stale literal silently override the configured policy.
    if (!is_array($source_validation_policy)) {
        throw new RuntimeException('Source validation policy is unavailable because docs_factory/config.php was not loaded.');
    }

    return [
        'fetch_timeout_secs' => (int)$source_validation_policy['fetch_timeout_secs'],
        'fetch_retry_timeout_secs' => (int)$source_validation_policy['fetch_retry_timeout_secs'],
        'excerpt_chars_per_url' => (int)$source_validation_policy['excerpt_chars_per_url'],
        'excerpt_chars_total' => (int)$source_validation_policy['excerpt_chars_total'],
        'host_pacing_secs' => (float)$source_validation_policy['host_pacing_secs'],
        'change_detection_enabled' => (bool)$source_validation_policy['change_detection_enabled'],
        'change_min_word_delta' => (int)$source_validation_policy['change_min_word_delta'],
        'unanswered_grace_days' => (int)($source_validation_policy['unanswered_grace_days'] ?? 90),
        'rescreen_after_days' => (int)($source_validation_policy['rescreen_after_days'] ?? 30),
        'screening_version' => (int)($source_validation_policy['screening_version'] ?? 1),
    ];
}

/**
 * Removes a session token from a URL, leaving the stable address underneath.
 *
 * A token like ASP.NET's cookieless "/(S(abc))/" works today and expires later, so a source
 * stored with one breaks at a future screening. Measured on us/mi MCL 559.206: stripping it
 * gave the same PDF with the same statutory text. "sid" is deliberately not treated as a
 * session key because some code sites use it for a section id.
 */
function sourceUrlStripSessionToken(string $url): string
{
    $clean = (string)preg_replace('~/(?:\([A-Za-z]\([^()]*\)\))+(?=/|$)~', '', $url);
    $clean = (string)preg_replace('~;jsessionid=[^?#]*~i', '', $clean);

    $query = (string)(parse_url($clean, PHP_URL_QUERY) ?? '');
    if ($query !== '') {
        $kept = array_filter(explode('&', $query), static fn(string $pair): bool =>
        !preg_match('~^(?:phpsessid|jsessionid|sessionid|aspsessionid[a-z]*)=~i', $pair));
        $rebuilt = implode('&', $kept);
        if ($rebuilt !== $query) {
            $clean = (string)preg_replace('~\?' . preg_quote($query, '~') . '~', $rebuilt === '' ? '' : '?' . $rebuilt, $clean, 1);
        }
    }

    return $clean;
}

/** 'official' or 'secondary' from a source's primary URL; '' when it has none. */
function sourceAuthorityTierForUrl(string $url): string
{
    $primary = trim(explode('|', $url)[0]);
    $host = (string)(parse_url($primary, PHP_URL_HOST) ?: '');
    if ($host === '') return '';
    return sourceDiscoveryIsLikelyOfficialHost($host) ? 'official' : 'secondary';
}

function sourceDiscoveryIsLikelyOfficialHost(string $host): bool
{
    $host = strtolower(trim($host));
    if ($host === '') return false;

    return str_ends_with($host, '.gov') ||
        str_ends_with($host, '.gov.uk') ||
        str_ends_with($host, '.gc.ca') ||
        str_ends_with($host, '.gov.au') ||
        str_ends_with($host, '.gov.za') ||
        str_ends_with($host, '.gov.ae') ||
        str_contains($host, 'legislature') ||
        str_contains($host, 'leg.state.') ||
        // A state's own domain under .us (Pennsylvania's legis.state.pa.us, and its palegis.us).
        preg_match('/\.state\.[a-z]{2}\.us$/', $host) === 1 ||
        preg_match('/^(?:www\.)?[a-z]{2}legis\.us$/', $host) === 1 ||
        str_contains($host, 'parliament');
}

function sourceDiscoveryCheckUrl(string $url, int $timeoutSecs): array
{
    $url = trim($url);
    if (!filter_var($url, FILTER_VALIDATE_URL)) {
        return ['valid' => false, 'reachable' => false, 'http_status' => 0, 'host' => '', 'reason' => 'Invalid web address.'];
    }

    $parts = parse_url($url);
    $host = strtolower((string)($parts['host'] ?? ''));
    $scheme = strtolower((string)($parts['scheme'] ?? ''));
    if (!in_array($scheme, ['http', 'https'], true)) {
        return ['valid' => false, 'reachable' => false, 'http_status' => 0, 'host' => $host, 'reason' => 'Web address must use HTTP or HTTPS.'];
    }

    $ch = curl_init($url);
    if ($ch === false) {
        return ['valid' => true, 'reachable' => false, 'http_status' => 0, 'host' => $host, 'reason' => 'Unable to check web address.'];
    }

    curl_setopt_array($ch, [
        CURLOPT_NOBODY => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => $timeoutSecs,
        CURLOPT_USERAGENT => 'HOA-Directors-Survival-Kit/1.0',
    ]);
    curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);

    // Some servers never answer HEAD (www.oregonlegislature.gov hangs for the full timeout)
    // while serving GET normally, so a silent HEAD is not evidence the page is down.
    if ($status === 0) {
        $ch = curl_init($url);
        if ($ch !== false) {
            curl_setopt_array($ch, [
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => $timeoutSecs,
                CURLOPT_RANGE => '0-1023',
                CURLOPT_USERAGENT => 'HOA-Directors-Survival-Kit/1.0',
            ]);
            curl_exec($ch);
            $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $error = curl_error($ch);
            curl_close($ch);
            // A ranged GET answered 206 is the page being there.
            if ($status === 206) $status = 200;
        }
    }

    return [
        'valid' => true,
        'reachable' => $status >= 200 && $status < 400,
        'http_status' => $status,
        'host' => $host,
        'reason' => $status >= 200 && $status < 400 ? '' : ($error !== '' ? $error : ('HTTP ' . $status)),
    ];
}

/**
 * Asks the AI whether text fetched from a known structured-content API (see
 * sourceContentFetchers()) genuinely addresses the claimed topic. Advisory only:
 * any failure/malformed response is treated as "uncertain" rather than blocking
 * admission, since this check exists to catch clear mismatches, not to add a new
 * hard requirement.
 */
function verifyFetchedContentMatchesTopic($client, array $topic, string $citation, string $fetchedText, int $maxChars = 1200): array
{
    $system = implode("\n", [
        'You verify whether a fetched official legal section genuinely addresses a specific homeowners association governance topic.',
        'Return one compact JSON object only. Do not include markdown fences, analysis, or any other text.',
        'Use exactly these keys: matches, reason.',
        'matches must be exactly "yes", "no", or "uncertain".',
        'Example: {"matches":"no","reason":"The fetched section is about shares and dividends, not director duties."}',
    ]);
    $user = json_encode([
        'topic_key' => (string)($topic['topic_key'] ?? ''),
        'topic_description' => (string)($topic['description'] ?? ''),
        'claimed_citation' => $citation,
        'fetched_section_text' => mb_substr($fetchedText, 0, max(200, $maxChars)),
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    // Shares the 'source_discovery' calibration bucket with the other discovery calls
    // (initial search, parse retry, URL correction) rather than a fixed literal — output
    // here is the same small fixed-shape JSON, so a static number would go stale the same
    // way the original 900/1400 literals did (see ai-call-calibrator.md).
    $calibrator = \HOAKit\AI\AiCallCalibrator::forFlow('source_discovery', $client->resolveEffectiveModel());
    $baseChars = mb_strlen((string)$user);
    $budget = $calibrator->maxTokens($baseChars, 1.0, 300, 800);

    $startedAt = microtime(true);
    try {
        $result = $client->createMessage([
            ['role' => 'user', 'content' => (string)$user],
        ], $system, $budget);
    } catch (Throwable $e) {
        return ['matches' => 'uncertain', 'reason' => '', 'failed' => true];
    }
    $calibrator->record($baseChars, $result, $startedAt, 1);

    // 'failed' separates "the AI could not be asked" from "the AI was unsure": only the latter is an answer.
    if (empty($result['ok'])) {
        return ['matches' => 'uncertain', 'reason' => '', 'failed' => true];
    }

    $text = \HOAKit\AI\AbstractAiClient::extractTextFromResponse($result['response'] ?? null);
    $decoded = aiExtractJsonObject($text, ['matches']);
    if (!is_array($decoded)) {
        return ['matches' => 'uncertain', 'reason' => '', 'usage' => aiResultUsage($result)];
    }

    $matches = strtolower(trim((string)($decoded['matches'] ?? 'uncertain')));
    if (!in_array($matches, ['yes', 'no', 'uncertain'], true)) $matches = 'uncertain';

    return ['matches' => $matches, 'reason' => trim((string)($decoded['reason'] ?? '')), 'usage' => aiResultUsage($result)];
}

// ============================================================================
// RETRIEVAL-GROUNDED SOURCE DISCOVERY
// ============================================================================
// Recall-based discovery (ask the model for a citation + URL it remembers) produced
// landing pages, chapter indexes, and wrong-chapter URLs, because a remembered URL
// cannot be falsified by the model that remembered it. Here the model instead runs a
// real web search restricted to the jurisdiction's own official domains, and every
// page it proposes must survive a deterministic test — fetch it, and locate the cited
// section as a heading with body text beneath it — before it can be admitted.
//
// The search narrows; the section test decides.

/**
 * Curated official hosts to restrict a search to, or an empty list meaning
 * "search unrestricted".
 *
 * Deliberately NOT derived from the URLs already on record: those are exactly the
 * landing pages and chapter indexes this pipeline exists to replace, so seeding the
 * allowlist from them would restrict the search to known-bad hosts and guarantee it
 * rediscovers the same defect (confirmed with us/co, whose only stored host was the
 * statute landing page). Candidate ranking and the section containment test do the
 * filtering instead; an explicit `official_domains` list in rules.json is an opt-in
 * override for jurisdictions where an unrestricted search proves noisy.
 */
/**
 * Hosts the search is restricted to for a jurisdiction, or [] for an open search.
 *
 * `source_discovery.search_domains` wins over `official_domains` because the most
 * reliable host is not always an official one: Colorado's official pages cannot be
 * verified and the commercial reproductions that could stand in for them (Justia,
 * FindLaw) refuse automated requests, leaving a free mirror as the only host that
 * both serves the statute and answers a fetch.
 */
function jurisdictionSearchDomains(string $jKey, array $rules): array
{
    $domains = [];

    $configured = $rules['source_discovery']['search_domains'] ?? null;
    if (!is_array($configured) || empty($configured)) {
        $configured = $rules['official_domains'] ?? [];
    }

    foreach ($configured as $domain) {
        $domain = strtolower(trim((string)$domain));
        $domain = (string)preg_replace('~^https?://~', '', $domain);
        $domain = trim($domain, '/');
        if ($domain !== '') $domains[$domain] = true;
    }

    return array_values(array_keys($domains));
}

/**
 * Search terms for a topic. Authors tune these per subtopic in the Adaptive Topic
 * guidance catalog (`search_terms`); the fallback derives readable terms from the
 * topic key and its manifest description so an untuned topic still searches sensibly.
 */
/**
 * Search terms for a topic, in priority order:
 *   1. `search_terms`           — operator override from the guidance UI
 *   2. `search_terms_reference` — curated baseline, not editable through the UI
 *   3. category + subtopic labels + description words
 *
 * Effective legal search wording is specialised (statutes say "ordinarily prudent
 * person", never "fiduciary"), so the curated baseline is kept as a permanent
 * fallback: clearing an override in the UI restores it rather than dropping to the
 * generic label-derived terms.
 *
 * An override REPLACES rather than extends, because the point of curating terms is
 * to suppress auto-derived wording that misleads the search. The jurisdiction and
 * statutory framing are added separately by buildSourceSearchQuery(), so a curated
 * list never loses its anchor.
 */
function sourceDiscoverySearchTerms(string $topicKey, string $description = ''): array
{
    $catalog = loadAdaptiveTopicCatalog();
    $overrides = $catalog['topic_overrides'][$topicKey] ?? null;
    $terms = [];

    foreach (['search_terms', 'search_terms_reference'] as $sourceKey) {
        if (!is_array($overrides) || !is_array($overrides[$sourceKey] ?? null)) continue;
        foreach ($overrides[$sourceKey] as $term) {
            $term = trim((string)$term);
            if ($term !== '') $terms[] = $term;
        }
        if (!empty($terms)) break;
    }

    if (empty($terms)) {
        [$category, $subKey] = array_pad(explode('/', $topicKey, 2), 2, '');
        $categoryLabel = trim(str_replace('_', ' ', (string)$category));
        if ($categoryLabel !== '') $terms[] = $categoryLabel;
        $subLabel = trim(str_replace('_', ' ', (string)$subKey));
        if ($subLabel !== '') $terms[] = $subLabel;
        // A description is prose, so without this the query carried words like "must" and
        // "carry" that match any statute and narrow nothing.
        $skip = array_flip(['must', 'shall', 'that', 'this', 'with', 'from', 'they', 'their', 'when', 'which', 'each', 'such', 'have', 'been', 'were', 'will', 'into', 'upon', 'also', 'than', 'then', 'them', 'these', 'those', 'association', 'associations']);
        foreach (preg_split('/[^a-z0-9]+/i', $description) ?: [] as $word) {
            $word = strtolower($word);
            if (mb_strlen($word) >= 4 && !isset($skip[$word])) $terms[] = $word;
        }
    }

    return array_values(array_unique(array_filter($terms)));
}

/**
 * Fallback when no statutory_framing is configured and the registry cannot supply one.
 *
 * Deliberately names no association type. The previous wording led with "homeowners
 * association", which biased every condominium and cooperative search in any state
 * without its own entry toward the wrong body of law.
 */
const DEFAULT_STATUTORY_FRAMING = 'community association condominium or cooperative statute';

/**
 * Name the body of law a topic should be searched in, most specific scope first:
 * jurisdiction+category, jurisdiction, country+category, country, then the
 * category/global catalog defaults.
 *
 * Which statute governs a topic is a property of the jurisdiction, not just the
 * topic: director duties sit in the nonprofit corporation code in some US states
 * but in the common-interest act itself in others (California's Davis-Stirling),
 * and outside the US the whole vocabulary changes (strata, condominium, sectional
 * title). A single global phrase would send those searches to the wrong statute.
 */
function resolveStatutoryFraming(string $jurisdictionKey, string $topicKey, string $category): string
{
    $catalog = loadAdaptiveTopicCatalog();
    $map = is_array($catalog['jurisdiction_framing'] ?? null) ? $catalog['jurisdiction_framing'] : [];

    $jKey = strtolower(trim($jurisdictionKey));
    $country = (string)(explode('/', $jKey)[0] ?? '');

    foreach ([$jKey, $country] as $scope) {
        if ($scope === '' || !is_array($map[$scope] ?? null)) continue;
        $byCategory = is_array($map[$scope]['categories'] ?? null) ? $map[$scope]['categories'] : [];
        if ($category !== '' && trim((string)($byCategory[$category] ?? '')) !== '') {
            return trim((string)$byCategory[$category]);
        }
        if (trim((string)($map[$scope]['default'] ?? '')) !== '') {
            return trim((string)$map[$scope]['default']);
        }
    }

    // A category framing is a legal fact about the TOPIC (director duties sit in the
    // nonprofit corporation act), so it outranks the registry, which knows only the place.
    $categoryFraming = '';
    if ($category !== '') {
        $byCategory = is_array($catalog['category_defaults'][$category] ?? null) ? $catalog['category_defaults'][$category] : [];
        $categoryFraming = trim((string)($byCategory['statutory_framing'] ?? ''));
    }
    if ($categoryFraming !== '') return $categoryFraming;

    $fromRegistry = registryDerivedStatutoryFraming($jKey);
    if ($fromRegistry !== '') return $fromRegistry;

    $resolved = resolveAdaptiveTopicParameters($topicKey, $category);
    $framing = trim((string)($resolved['statutory_framing'] ?? ''));

    return $framing !== '' ? $framing : DEFAULT_STATUTORY_FRAMING;
}

/**
 * Names a state's acts from the regime registry when no framing is written by hand.
 *
 * The registry already records every act governing a jurisdiction, so a hand-written
 * framing entry duplicates a fact the estate holds - and eleven states had no entry at
 * all, falling back to a default naming HOMEOWNERS ASSOCIATION law. A condominium pass
 * in those states therefore carried a qualifier naming the condominium act against a
 * framing naming HOA law, the contradiction measured on us/ut.
 *
 * Only ratified entries are used, matching the gate discoverSourceForTopic() already
 * applies to the per-act qualifier: an unconfirmed act name reaching the model verbatim
 * would produce confidently wrong law rather than a visible error. Unratified states get
 * the neutral default instead, which at least does not favour one association type.
 *
 * Every declared act is named, never one of them. Narrowing to a single act is the
 * qualifier's job; this is the broad anchor, and the catalog's own rule for this field is
 * to name the body of law only.
 */
function registryDerivedStatutoryFraming(string $jKey): string
{
    // regime_registry.php requires this file, so a top-level include would be circular.
    require_once __DIR__ . '/regime_registry.php';

    $entry = loadRegimeRegistry()[$jKey] ?? [];
    if (empty($entry['verified'])) return '';

    $labels = [];
    foreach (declaredRegimes($jKey) as $regime) {
        $label = trim((string)($regime['label'] ?? ''));
        if ($label !== '') $labels[$label] = true;
    }
    if (!$labels) return '';

    return implode(' or ', array_keys($labels));
}

/**
 * Declared variant axis for a topic in one jurisdiction: { axis, variants, scope }.
 *
 * Some jurisdictions govern one topic under entirely different chapters depending on
 * a property of the ASSOCIATION, not the jurisdiction — Florida cites Chapter 718
 * (condominiums) or Chapter 720 (homeowners' associations) for nearly every topic,
 * confirmed empirically: 18 of 32 stored us/fl sources already cite both chapters in
 * one citation string, which is the single-source-per-topic model failing to hold two
 * genuinely different bodies of law. This is a distinct axis from a profile TEMPLATE
 * VARIABLE (which has a value, not a body of law) — the axis says *which profile field
 * decides*, and each variant supplies the framing that applies when the profile matches.
 *
 * Declarations live under jurisdiction_framing[<scope>].topic_variants and resolve
 * down the same '{country}/{region}' then '{country}' chain as the framing itself:
 * both the axis and its citations are legal facts about a place, so a topic-level
 * (place-agnostic) declaration would hand Florida chapter numbers to every other
 * state. Which field decides is also per-place — FL splits a topic on assn_type
 * where NC splits the same topic on yr_assn.
 *
 * Read-only for now: nothing in discovery, verification, or content storage consults
 * this yet. It exists so the resolution logic and its display can be built and
 * checked before any generation-path behavior changes.
 */
function resolveTopicVariantAxis(string $jurisdictionKey, string $topicKey): array
{
    $catalog = loadAdaptiveTopicCatalog();
    $map = is_array($catalog['jurisdiction_framing'] ?? null) ? $catalog['jurisdiction_framing'] : [];

    $jKey = strtolower(trim($jurisdictionKey));
    $country = (string)(explode('/', $jKey)[0] ?? '');

    foreach ([$jKey, $country] as $scope) {
        if ($scope === '' || !is_array($map[$scope] ?? null)) continue;
        $declared = $map[$scope]['topic_variants'][$topicKey] ?? null;
        if (!is_array($declared)) continue;

        $axis = trim((string)($declared['axis'] ?? ''));
        $variants = is_array($declared['variants'] ?? null) ? $declared['variants'] : [];
        if ($axis === '' || empty($variants)) continue;

        return ['axis' => $axis, 'variants' => $variants, 'scope' => $scope];
    }

    return ['axis' => '', 'variants' => [], 'scope' => ''];
}

/**
 * Which declared variant a profile resolves to for one topic, or 'default' when the
 * axis isn't declared, the profile value is missing, or nothing matches.
 *
 * yr_assn variants are ranges (min_year/max_year, either end optional) because the
 * discriminating fact is usually "before/after a recodification date," not an exact
 * year match. Every other axis is resolved by exact value against the variant's
 * declared 'values' list, so one variant can legitimately answer to several raw
 * profile values (e.g. assn_type variants some jurisdictions treat identically).
 */
function resolveTopicVariantKey(string $jurisdictionKey, string $topicKey, array $profileValues): string
{
    $declared = resolveTopicVariantAxis($jurisdictionKey, $topicKey);
    if ($declared['axis'] === '') {
        return 'default';
    }

    $raw = $profileValues[$declared['axis']] ?? null;
    if ($raw === null || $raw === '') {
        return 'default';
    }

    if ($declared['axis'] === 'yr_assn') {
        $year = (int)$raw;
        foreach ($declared['variants'] as $key => $variant) {
            if ($key === 'default' || !is_array($variant)) continue;
            $min = isset($variant['min_year']) ? (int)$variant['min_year'] : null;
            $max = isset($variant['max_year']) ? (int)$variant['max_year'] : null;
            if ($min !== null && $year < $min) continue;
            if ($max !== null && $year > $max) continue;
            return (string)$key;
        }
        return 'default';
    }

    $normalized = strtolower(trim((string)$raw));
    foreach ($declared['variants'] as $key => $variant) {
        if ($key === 'default' || !is_array($variant)) continue;
        $values = array_map(static fn($v) => strtolower(trim((string)$v)), (array)($variant['values'] ?? [$key]));
        if (in_array($normalized, $values, true)) {
            return (string)$key;
        }
    }

    return 'default';
}

/**
 * Statutory framing for display given a resolved profile, preferring a matched
 * variant's framing over the jurisdiction-only resolution.
 *
 * Additive only: resolveStatutoryFraming() (used by live discovery) is untouched, so
 * this has zero effect on any existing discovery, verification, or generation
 * behavior. It exists solely for the read-only editor display while the variant
 * mechanism is being proven out.
 */
function resolveStatutoryFramingForProfile(string $jurisdictionKey, string $topicKey, string $category, array $profileValues = []): array
{
    $base = resolveStatutoryFraming($jurisdictionKey, $topicKey, $category);
    $declared = resolveTopicVariantAxis($jurisdictionKey, $topicKey);

    if ($declared['axis'] === '') {
        return ['framing' => $base, 'axis' => '', 'variant_key' => '', 'variants' => [], 'scope' => ''];
    }

    $variantKey = resolveTopicVariantKey($jurisdictionKey, $topicKey, $profileValues);
    $variant = is_array($declared['variants'][$variantKey] ?? null) ? $declared['variants'][$variantKey] : [];
    $variantFraming = trim((string)($variant['statutory_framing'] ?? ''));

    return [
        'framing' => $variantFraming !== '' ? $variantFraming : $base,
        'axis' => $declared['axis'],
        'variant_key' => $variantKey,
        'variants' => $declared['variants'],
        'scope' => $declared['scope'],
    ];
}

/** Search phrase: jurisdiction + statutory framing + topic-specific terms. */
function buildSourceSearchQuery(array $jurisdiction, array $topic): string
{
    $label = trim((string)($jurisdiction['label'] ?? $jurisdiction['key'] ?? ''));
    // Strip the "Country — Region" decoration so the query carries the place name only.
    $parts = preg_split('/\s+[—-]\s+/u', $label) ?: [$label];
    $place = trim((string)(count($parts) > 1 ? $parts[1] : $parts[0]));
    if ($place === '' || strcasecmp($place, 'default') === 0 || strcasecmp($place, 'General') === 0) {
        $place = trim((string)($parts[0] ?? $label));
    }

    $topicKey = (string)($topic['topic_key'] ?? '');
    $terms = sourceDiscoverySearchTerms($topicKey, (string)($topic['description'] ?? ''));

    $category = (string)($topic['category'] ?? (explode('/', $topicKey)[0] ?? ''));
    $framing = resolveStatutoryFraming((string)($jurisdiction['key'] ?? ''), $topicKey, $category);

    // A framing usually names the place itself ("Utah Code Title 57..."), which produced
    // queries opening "Utah Utah Code Title 57".
    $anchor = ($place !== '' && stripos($framing, $place) !== false) ? $framing : trim($place . ' ' . $framing);

    return trim($anchor . ' ' . implode(' ', array_slice($terms, 0, SOURCE_SEARCH_TERM_BUDGET)));
}

/** Prompt pair for a retrieval-grounded search. */
function retrievalSourceSearchPrompt(array $jurisdiction, array $topic, string $query, array $domains, string $authorityPreference = 'official_first'): array
{
    // A gated jurisdiction's official site cannot be retrieved at all - a portal page, text
    // rendered client-side, or a refused fetch. Telling it "official sources only" while
    // handing it publisher domains spent its searches on pages the gate then discarded.
    $sourcing = $authorityPreference === 'secondary_only'
        ? [
            'This jurisdiction publishes its code on a site that cannot be retrieved programmatically, so an official-site URL is not usable here.',
            'Search the code-publisher domains given below and report the codified text as published there.',
            'Do not report a law-firm article, association newsletter, or other commentary. A code publisher reproduces the statute text itself.',
        ]
        : [
            'Search official government, legislative, and code-publisher sources only.',
            'Prefer the official government or legislative site. Where a page there cannot be retrieved, a code publisher reproducing the same section is acceptable.',
        ];

    $system = implode("\n", array_merge([
        'You locate the governing statute or regulation for a specific homeowners association governance topic in a specific jurisdiction.',
        'Use the web search tool.',
    ], $sourcing, [
        'Report only what the pages you actually retrieved say. Never supply a citation or URL from memory.',
        'Prefer a URL that displays the specific cited section rather than a chapter index, table of contents, or landing page.',
        'Report the codified statute or regulation as it currently stands. Do not report a bill, enrolled bill, or session law as the source, even when it amends the section — those are changes to the law, not the law of record.',
        'If several sections apply, report the single most directly applicable one.',
        'Return one compact JSON object only, with no markdown fences and no commentary.',
        'Use exactly these keys: source_found, citation, url, alternate_urls, section_number, governs_topic, confidence, notes.',
        'source_found must be exactly "yes", "no", or "uncertain".',
        // One URL per topic is how sources ended up on mirrors: the mirror was not preferred,
        // it was the only address anyone had. Alternates cost no extra searches.
        'alternate_urls must be a JSON array of any OTHER pages you retrieved that display the same cited section, for example the same section on a different publisher. Use an empty array if there are none. Never include a page you did not retrieve.',
        'section_number must be the bare section number as printed on the page, for example "4040" or "47F-3-102".',
        'governs_topic must be exactly "yes", "no", or "partial". Answer "no" when this jurisdiction imposes no requirement of the kind the topic describes, even if you are reporting the closest related provision — for example when the duty exists only for a different association type. Answer "partial" when the provision addresses only part of the topic.',
        'governs_topic is a separate judgement from confidence: confidence is about whether the citation and page are correct, governs_topic is about whether this jurisdiction actually imposes the duty the topic describes.',
        'confidence is a number from 0 to 1 reflecting how certain you are that this section governs the topic in this jurisdiction.',
        'If no authority governs this topic in this jurisdiction, set source_found to "no" and leave citation, url, and section_number empty.',
    ], !empty($topic['set_aside_citations']) ? [
        'set_aside_citations lists citations already reviewed for this topic in this jurisdiction and set aside because their text does not address it. Do not report any of them, or the same section reworded. Report a different section that does address the topic, or set source_found to "no".',
    ] : []));

    $user = json_encode([
        'jurisdiction' => (string)($jurisdiction['label'] ?? $jurisdiction['key'] ?? ''),
        'topic_key' => (string)($topic['topic_key'] ?? ''),
        'topic_description' => (string)($topic['description'] ?? ''),
        'suggested_search_query' => $query,
        'official_domains' => $domains,
    ] + (!empty($topic['set_aside_citations']) ? ['set_aside_citations' => array_values((array)$topic['set_aside_citations'])] : []), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    return [$system, (string)$user];
}

/**
 * How a jurisdiction's candidate pages should be prioritised.
 *
 * Returns 'official_first' (the default) or 'secondary_only'.
 *
 * Some jurisdictions build statute links dynamically — the address that a search
 * returns does not render the cited section on arrival, so verification fails no
 * matter which model or search terms produced it. Because candidates are tried
 * official-host-first under a fixed attempt budget, those failures consume every
 * attempt and the reliable commercial reproductions (Justia, Cornell LII) further
 * down the list are never reached. Marking such a jurisdiction 'secondary_only'
 * skips the official hosts that cannot work and spends the budget where a page
 * will actually verify.
 *
 * This is a per-jurisdiction escape hatch, not a general relaxation: every other
 * jurisdiction still tries official sources first and accepts a commercial one
 * only when no official page proves out.
 */
function jurisdictionAuthorityPreference(string $jurisdictionKey, array $rules): string
{
    $preference = strtolower(trim((string)($rules['source_discovery']['authority_preference'] ?? '')));

    return $preference === 'secondary_only' ? 'secondary_only' : 'official_first';
}

/**
 * Runs one retrieval-grounded search. Returns the model's proposal plus every page
 * the search actually retrieved, so the caller can fall back through the other
 * results when the model's own pick fails the section test.
 */
function runRetrievalSourceSearch($client, array $jurisdiction, array $topic, array $domains, string $authorityPreference = 'official_first'): array
{
    $policy = sourceDiscoveryPolicy();
    $query = buildSourceSearchQuery($jurisdiction, $topic);
    [$system, $user] = retrievalSourceSearchPrompt($jurisdiction, $topic, $query, $domains, $authorityPreference);

    $tool = [
        'type' => (string)$policy['web_search_tool_version'],
        'name' => 'web_search',
        'max_uses' => (int)$policy['max_searches_per_topic'],
        // Smaller models reject the tool outright unless direct invocation is stated.
        'allowed_callers' => ['direct'],
    ];
    if (!empty($domains)) {
        $tool['allowed_domains'] = array_values($domains);
    }

    $calibrator = \HOAKit\AI\AiCallCalibrator::forFlow('source_search', $client->resolveEffectiveModel());
    $baseChars = mb_strlen($user);
    $budget = $calibrator->maxTokens($baseChars, 2.0, 1500, 4000);

    $startedAt = microtime(true);
    $result = $client->createMessageWithTools(
        [['role' => 'user', 'content' => $user]],
        $system,
        $budget,
        [$tool]
    );
    $calibrator->record($baseChars, $result, $startedAt, 1);

    if (empty($result['ok'])) {
        return ['error' => (string)($result['error'] ?? 'Search request failed.'), 'query' => $query];
    }

    $searchError = \HOAKit\AI\AbstractAiClient::extractWebSearchError($result['response'] ?? null);
    $retrieved = \HOAKit\AI\AbstractAiClient::extractWebSearchResults($result['response'] ?? null);
    $cited = \HOAKit\AI\AbstractAiClient::extractWebSearchCitations($result['response'] ?? null);

    $text = aiResponseTextForJson($result['response'] ?? null);
    $proposal = sourceDiscoveryParseProposal($text);
    if (!empty($proposal['error'])) {
        // The search was paid for and its findings are in the reply; ask once for just the object.
        $repaired = aiJsonRepair($client, $system, (string)$user, $text, ['source_found', 'source_citation', 'source_url', 'confidence', 'notes']);
        if ($repaired !== null) $proposal = sourceDiscoveryParseProposal((string)json_encode($repaired));
    }

    // Model's own pick first, then pages it cited, then anything else the search
    // returned — so a failed pick falls through to the next best real page instead
    // of abandoning the topic.
    $candidates = [];
    $add = static function (string $url, string $why) use (&$candidates): void {
        $url = trim($url);
        if ($url === '' || isset($candidates[$url])) return;
        $candidates[$url] = ['url' => $url, 'origin' => $why];
    };
    if (empty($proposal['error'])) {
        $add((string)($proposal['url'] ?? ''), 'model_choice');
        // Same section on another publisher. Without these the pool is whatever the search
        // engine happened to surface, which is how a mirror wins by being the only address.
        foreach ((array)($proposal['alternate_urls'] ?? []) as $alternate) {
            $add((string)$alternate, 'model_alternate');
        }
    }
    foreach ($cited as $citation) {
        $add((string)$citation['url'], 'cited');
    }
    foreach ($retrieved as $page) {
        $add((string)$page['url'], 'search_result');
    }

    $pageAges = [];
    foreach ($retrieved as $page) {
        if ($page['page_age'] !== '') $pageAges[$page['url']] = $page['page_age'];
    }

    // With no allowlist in play, official hosts still go first so a law-firm summary
    // is never fetched ahead of the statute itself. A bill or session law goes last wherever it is hosted: it can
    // never be admitted, and eight of them used up New Jersey's whole attempt budget before the publisher page the
    // model had actually chosen was tried (2026-10-02).
    $ordered = array_values($candidates);
    $rank = static fn(array $c): int => urlPathLooksLikeBill((string)$c['url']) ? 2
        : (sourceDiscoveryIsLikelyOfficialHost((string)(parse_url($c['url'], PHP_URL_HOST) ?: '')) ? 0 : 1);
    usort($ordered, static fn(array $a, array $b): int => $rank($a) <=> $rank($b));

    return [
        'error' => $searchError !== '' ? ('Web search error: ' . $searchError) : '',
        'query' => $query,
        'proposal' => empty($proposal['error']) ? $proposal : [],
        'parse_error' => (string)($proposal['error'] ?? ''),
        'candidates' => $ordered,
        'page_ages' => $pageAges,
        'search_requests' => (int)($result['web_search_requests'] ?? 0),
        'search_queries' => \HOAKit\AI\AbstractAiClient::extractWebSearchQueries($result['response'] ?? null),
        'legs' => (int)($result['legs'] ?? 0),
        // The provider can answer with a different model than the one requested.
        'model' => (string)($result['model'] ?? ''),
        'input_tokens' => (int)($result['input_tokens'] ?? 0),
        'output_tokens' => (int)($result['output_tokens'] ?? 0),
        'retrieved_count' => count($retrieved),
    ];
}

/** Whether an address itself says it is a bill or session law, before anything is fetched. */
function urlPathLooksLikeBill(string $url): bool
{
    $path = strtolower((string)(parse_url($url, PHP_URL_PATH) ?: ''));
    foreach (['/bills/', '/bill/', '/sessionlaws/', '/session-laws/', '_enr.', '_signed.', '_act.'] as $marker) {
        if (str_contains($path, $marker)) return true;
    }
    // Some legislatures serve documents through a script that takes the file path as a parameter: Arkansas's
    // FTPDocument?path=%2FBills%2F2001%2FPublic%2FSB421.pdf was admitted as § 18-13-116 (2026-10-13).
    $query = strtolower(rawurldecode(rawurldecode((string)(parse_url($url, PHP_URL_QUERY) ?: ''))));
    foreach (['/bills/', '/bill/', '/sessionlaws/', '/session-laws/'] as $marker) {
        if (str_contains($query, $marker)) return true;
    }
    return false;
}

/**
 * True when a page is a bill or session law rather than codified law.
 *
 * A bill reproduces the section heading and body of every section it amends, so it
 * passes the cited-section containment test while being the wrong authority: it is
 * a proposed or enacted CHANGE, may not be in effect, and is superseded the moment
 * it is codified. (Confirmed with us/co, where a search for the reserve-study
 * statute accepted an enrolled bill PDF that amends § 38-33.3-209.5.)
 *
 * Only the head of the document is examined, because codified sections routinely
 * carry bill references in their trailing history notes ("Added by Laws 2022, HB
 * 1387") and those must not be mistaken for the document being a bill.
 *
 * This is the free first screen and deliberately short: it covers the common banners. The AI excerpt reader
 * (ai_excerpt.php) is the thorough one, and told to classify a bill before anything else; in a 2026-10-13 trial it
 * recognised all 10 known bills and one this list missed (Rhode Island's session law, whose "AN ACT" is printed
 * "A N A C T"). Special cases here for single pages (a calendar, one state's session-law line, word-per-line PDFs)
 * were tried and dropped for that reason.
 */
function looksLikeBillOrSessionLaw(string $url, string $text): bool
{
    if (urlPathLooksLikeBill($url)) return true;

    // Ohio's section pages name the enacting bill under the heading ("Latest Legislation:") and, on short sections, in a footer.
    $head = (string)preg_replace('/(?:Latest Legislation|Available versions of this section):?\s*[^\n]*/i', ' ', mb_substr(ltrim($text), 0, 2000));
    $head = strtoupper($head);
    // A site's menu ("HOUSE BILLS / SENATE BILLS", Vermont's) is not a bill; a bill's own heading is singular.
    $head = (string)preg_replace('/\b(HOUSE|SENATE|ASSEMBLY) BILLS\b/', '$1 MEASURES', $head);
    // "AN ACT" alone is deliberately not a marker: Michigan's codified chapters open "NONPROFIT CORPORATION ACT Act 162 of
    // 1982 AN ACT to revise, consolidate...". Nor is "SESSION LAW" (Maine's navigation, every statute page), "ENROLLED
    // BILL(S)" (West Virginia's menu), or a calendar (Kansas and Minnesota menus link "House Calendar").
    foreach (
        [
            'HOUSE BILL',
            'SENATE BILL',
            'ASSEMBLY BILL',
            'A BILL FOR AN ACT',
            'A BILL TO BE ENTITLED',
            'BE IT ENACTED',
            'AN ACT CONCERNING',
            'AN ACT RELATING TO',
            'APPROVED BY THE GOVERNOR',
            'THIS BILL HAS BEEN PREPARED FOR THE SIGNATURES',
        ] as $marker
    ) {
        if (str_contains($head, $marker)) return true;
    }

    return false;
}

// How the page check words a refusal for a page that names a section but carries no law; stored with each section's verdict.
const PAGE_CHECK_HEADING_ONLY_REASON = 'Page shows the section heading but no statutory text';

/** Whether a stored page-check verdict refused a section for carrying only its heading. */
function pageVerdictIsHeadingOnly(array $page): bool
{
    return ($page['contains'] ?? null) === false && str_starts_with((string)($page['reason'] ?? ''), PAGE_CHECK_HEADING_ONLY_REASON);
}

/**
 * The deterministic gate. Fetches a candidate page and requires the cited section to
 * be present as a locatable heading with body text — the test that landing pages,
 * chapter indexes, and wrong-chapter URLs all fail.
 */
function verifyCandidateContainsSection(string $url, string $citation, int $timeoutSecs = 0): array
{
    $policy = sourceValidationPolicy();
    if ($timeoutSecs <= 0) $timeoutSecs = $policy['fetch_timeout_secs'];

    // The AI reviews each citation once (which numbers are sections, which an act's number or range), so a style the parser
    // does not know, or a number it reads wrongly, does not wait for the parser to be patched for that state.
    aiCitationTokensEnsure($citation);
    $tokens = citationVerificationTokens($citation);
    $source = ['citation' => $citation, 'url' => $url];

    $unreachable = [];
    $unanchored = [];
    $excerpt = fetchSourceExcerptForRecommendation($source, $policy['excerpt_chars_per_url'], $policy['excerpt_chars_total'], $unreachable, $unanchored, $timeoutSecs);

    if (!empty($unreachable)) {
        if (sourceFetchTlsFailed($url)) {
            return ['contains' => false, 'reason' => 'The site\'s security certificate could not be verified, even after completing its certificate chain.', 'excerpt' => '', 'found_sections' => [], 'missing_sections' => $tokens];
        }
        return ['contains' => false, 'reason' => 'Page could not be retrieved.', 'excerpt' => '', 'found_sections' => [], 'missing_sections' => $tokens];
    }
    if (empty($tokens)) {
        return ['contains' => false, 'reason' => 'Citation carries no section number to verify.', 'excerpt' => '', 'found_sections' => [], 'missing_sections' => []];
    }

    $missing = array_values(array_intersect($tokens, $unanchored));
    $found = array_values(array_diff($tokens, $missing));

    if (empty($found) || trim($excerpt) === '') {
        return ['contains' => false, 'reason' => 'The cited section does not appear on this page as a locatable section heading.', 'excerpt' => '', 'found_sections' => [], 'missing_sections' => $tokens];
    }

    // The excerpt starts at the section's heading, below any bill banner, so the page's own opening is read as well
    // (Arkansas's SB421.pdf passed the excerpt test for years). Pages read through a site's own API record no page text.
    if (looksLikeBillOrSessionLaw($url, $excerpt) || looksLikeBillOrSessionLaw($url, sourceFetchedPageText($url))) {
        return [
            'contains' => false,
            'reason' => 'Page is a bill or session law, not the codified statute; it may not be in effect and is superseded once codified.',
            'excerpt' => '',
            'found_sections' => [],
            'missing_sections' => $tokens,
        ];
    }

    // A heading like "§ 55.1-1808. Repealed" names the section, so it counted as present: Virginia's
    // resale provisions moved to chapter 23 and were still being cited as current law (2026-09-26).
    $primary = sourceExtractPrimarySectionToken($citation);
    $repealed = excerptRepealedSections($excerpt, $found);
    if ($repealed && (in_array($primary, $repealed, true) || count($repealed) === count($found))) {
        return [
            'contains' => false,
            'reason' => 'The official page shows this section as repealed, so it is no longer the law (' . implode(', ', $repealed) . ').',
            'excerpt' => '',
            'found_sections' => [],
            'missing_sections' => $tokens,
            'repealed_sections' => $repealed,
        ];
    }

    // The section is named but the page carries no law, so there is nothing here to rely on
    // or to notice a later amendment in.
    if (excerptLooksHeadingOnly($excerpt)) {
        return [
            'contains' => false,
            'reason' => PAGE_CHECK_HEADING_ONLY_REASON . ', so there is nothing to rely on or to detect a later change in.',
            'excerpt' => '',
            'found_sections' => [],
            'missing_sections' => $tokens,
        ];
    }

    // The section number is present because the page is CITING the law, not stating it.
    if (excerptLooksLikeCitationList($excerpt)) {
        return [
            'contains' => false,
            'reason' => 'Page shows a list of citations rather than statutory text, so the section number found here is a reference to the law and not the law itself.',
            'excerpt' => '',
            'found_sections' => [],
            'missing_sections' => $tokens,
        ];
    }

    if (excerptLooksLikeContentsListing($excerpt)) {
        return [
            'contains' => false,
            'reason' => 'Page shows a table of contents listing section titles rather than statutory text.',
            'excerpt' => '',
            'found_sections' => [],
            'missing_sections' => $tokens,
        ];
    }

    return [
        'contains' => true,
        'reason' => '',
        'excerpt' => $excerpt,
        'found_sections' => $found,
        'missing_sections' => $missing,
        'content_hash' => hash('sha256', $excerpt),
    ];
}

/**
 * Finds same-site links for a cited section on a table-of-contents page.
 *
 * The TOC is only a locator: callers must still pass every returned URL through
 * verifyCandidateContainsSection() before accepting it as evidence.
 */
function sourceDiscoveryExtractSectionLinks(string $html, string $baseUrl, string $sectionToken): array
{
    if (trim($html) === '' || trim($sectionToken) === '' || !class_exists('DOMDocument')) return [];

    $previousErrorState = libxml_use_internal_errors(true);
    $doc = new DOMDocument();
    $loaded = $doc->loadHTML(
        '<meta http-equiv="Content-Type" content="text/html; charset=utf-8">' . $html,
        LIBXML_NOWARNING | LIBXML_NOERROR
    );
    libxml_clear_errors();
    libxml_use_internal_errors($previousErrorState);
    if (!$loaded) return [];

    $base = parse_url($baseUrl);
    $baseHost = strtolower((string)($base['host'] ?? ''));
    $basePath = (string)($base['path'] ?? '/');
    $baseDir = rtrim(str_replace('\\', '/', dirname($basePath)), '/');
    $token = normalizeLegalTextWhitespace(trim($sectionToken));
    $tokenPattern = preg_quote($token, '/');
    $links = [];

    foreach ($doc->getElementsByTagName('a') as $anchor) {
        $href = trim((string)$anchor->getAttribute('href'));
        if ($href === '' || str_starts_with($href, '#') || preg_match('/^(?:mailto|javascript):/i', $href)) continue;

        $label = normalizeLegalTextWhitespace(domNodePlainText($anchor));
        $hrefWithoutFragment = preg_replace('/#.*/', '', $href) ?: $href;
        if (!preg_match('/(?:^|[^0-9A-Za-z])' . $tokenPattern . '(?:[^0-9A-Za-z]|$)/i', $label . ' ' . $href)) continue;

        if (preg_match('~^https?://~i', $hrefWithoutFragment)) {
            $resolved = $hrefWithoutFragment;
            if (strtolower((string)(parse_url($resolved, PHP_URL_HOST) ?: '')) !== $baseHost) continue;
        } else {
            $resolvedPath = str_starts_with($hrefWithoutFragment, '/')
                ? $hrefWithoutFragment
                : $baseDir . '/' . $hrefWithoutFragment;
            $parts = [];
            foreach (explode('/', $resolvedPath) as $part) {
                if ($part === '' || $part === '.') continue;
                if ($part === '..') {
                    array_pop($parts);
                    continue;
                }
                $parts[] = $part;
            }
            $resolved = (string)($base['scheme'] ?? 'https') . '://' . $baseHost . '/' . implode('/', $parts);
        }

        if ($resolved !== '' && strcasecmp($resolved, $baseUrl) !== 0) $links[$resolved] = true;
    }

    return array_keys($links);
}

/** Returns section links discovered from a live TOC page, without accepting the TOC itself. */
function sourceDiscoveryTocSectionLinks(string $url, string $sectionToken, int $timeoutSecs = 0): array
{
    if ($timeoutSecs <= 0) $timeoutSecs = sourceValidationPolicy()['fetch_timeout_secs'];
    $document = fetchUrlDocument($url, $timeoutSecs);
    if (empty($document['ok'])) return [];
    return sourceDiscoveryExtractSectionLinks((string)($document['html'] ?? ''), $url, $sectionToken);
}

/**
 * Is this excerpt a section HEADING with no law under it?
 *
 * Containment proves the cited section number appears on the page. It does not prove the page
 * shows the statute. Alaska's cross-reference endpoint answered every request with a heading,
 * a history note and a site disclaimer - 595 characters, no operative text - and screening
 * called it `ok` for months. A keyword check would have passed too: for AS 34.08.800 the
 * heading is literally "Obligation of good faith".
 *
 * Measured before choosing the threshold: that failing response leaves 4 words once the
 * heading and the site's own apparatus are stripped, while Alaska's SHORTEST real statute - a
 * single sentence - leaves 23 and a long one leaves 68. It flags none of the estate's 78
 * stored passages, so the bar sits in open space rather than up against real law.
 *
 * The apparatus patterns are case-sensitive and anchored to exact wording deliberately. A
 * first attempt stripped from "notice" case-insensitively and deleted the operative text of
 * five sound sources - "notice" being among the commonest words in association statutes.
 */
function excerptLooksHeadingOnly(string $excerpt): bool
{
    $text = trim((string)preg_replace('/\s+/', ' ', $excerpt));
    if ($text === '') return false;   // emptiness is a fetch failure, reported separately

    $text = (string)preg_replace('/^(Sec\.|Section|§)\s*[\d.\-A-Za-z()]+\.?\s*/i', '', $text);
    $text = (string)preg_replace('/HistoryHistory\..*$/s', '', $text);
    $text = (string)preg_replace('/NOTICE: This online infobase.*$/s', '', $text);
    $text = (string)preg_replace('/\bReferences(?=[A-Z0-9])/', ' ', $text);

    $words = str_word_count(trim($text));
    // A long section title from a table of contents has no finished sentence, while law always
    // does: Virginia's 25-word titles passed as text (2026-09-26). Flags only those 3 of 260 stored passages.
    return $words < 8 || ($words < 60 && !preg_match('/[a-z)\]]\.(\s|$)/', $text));
}

/**
 * Is this excerpt a LIST of citations rather than the law it cites?
 *
 * The third door into the same failure. Containment proves the section number is on the page;
 * excerptLooksHeadingOnly() then proves the page carries SOME text. Neither asks what that
 * text is. Arkansas's stored proof was the footnote block of a 2009 charity guide - forty-odd
 * references in a row, "10 Ark. Code Ann. § 4-33-203. 11 Ark. Code Ann. §§ 4-33-701, 820." -
 * and it passed both, because a footnote block is long and wordy. A citation check was
 * satisfied by a citation.
 *
 * Measured over all 90 passages on file 2026-09-21, two signals and both required:
 *
 *   citation markers per 100 words  failing block 9.34 | highest sound passage 2.50 | next 0.96
 *   share of words left as prose    failing block 0.36 | lowest sound passage  0.81 | rest >0.90
 *
 * The bars at 4.0 and 0.60 sit in the open space between those columns rather than against
 * real law, and flag nothing in the estate except the two Arkansas blocks. Requiring BOTH is
 * what keeps a genuine cross-referencing statute safe: a definitions section quotes other
 * sections heavily, but it still reads as sentences, so its prose share stays high.
 *
 * The floor of eight markers is there so a short passage cannot qualify on density alone -
 * two citations in twenty words is 10 per 100 and is simply a statute pointing elsewhere.
 */
function excerptLooksLikeCitationList(string $excerpt): bool
{
    $text = trim((string)preg_replace('/\s+/', ' ', $excerpt));
    if ($text === '') return false;   // emptiness is a fetch failure, reported separately

    $words = str_word_count($text);
    if ($words === 0) return false;

    $citations = (int)preg_match_all('/§+\s*\d|\b(?:Code\s+Ann\.|Rev\.\s*Stat\.|Stat\.)\s*§?\s*\d/u', $text);
    if ($citations < 8) return false;
    if ($citations * 100.0 / $words < 4.0) return false;

    $prose = $text;
    foreach (
        [
            '/\b\d+\s+[A-Z][A-Za-z.]*(?:\s*\d?d)?\s+\d+(?:\s*\(\d{4}\))?/',                            // reporter cites
            '/\b(?:[A-Z][A-Za-z]{0,9}\.?\s+){1,4}(?:Code\s+Ann\.?|Rev\.\s*Stat\.?|Code|Stat\.)/',      // code names
            '/§+\s*[\d][\d A-Za-z.\x{2013}\x{2014}\-]*(?:\([0-9A-Za-z]+\))*(?:\s*,\s*[\d][\d A-Za-z.\-]*(?:\([0-9A-Za-z]+\))*)*/u',
            '/\((?:West|LexisNexis|Supp\.)[^)]*\)/',
            '/\bId\.\s*/',
            '/(?<=\s)\d{1,3}(?=\s)/',                                                                  // footnote markers
        ] as $pattern
    ) {
        $stripped = preg_replace($pattern, ' ', $prose);
        // A pattern that fails to run must never be the reason a sound source is condemned.
        if ($stripped === null) return false;
        $prose = $stripped;
    }

    return str_word_count(trim((string)preg_replace('/\s+/', ' ', $prose))) < $words * 0.60;
}

/**
 * Cited sections whose own heading on the page marks them repealed or expired, e.g.
 * "§ 55.1-1808. Repealed". Only a heading counts: "repealed" elsewhere is ordinary prose.
 */
function excerptRepealedSections(string $excerpt, array $sections): array
{
    return array_values(array_filter($sections, static fn($t): bool => (bool)preg_match(
        '/' . preg_quote((string)$t, '/') . '\.?\s*[\[(]?\s*(?:repealed|expired)\b/i',
        $excerpt
    )));
}

/**
 * Is this excerpt a table of contents, a run of "18-13-102 Definitions." headings?
 *
 * The citation-list rule misses these because the entries carry no section signs. Measured
 * over all 128 stored passages on 2026-09-23: the known-bad hopb.co listing for Ark. Code
 * 18-13-101 has 19 such headings (14.4 per 100 words), while the most any sound passage has
 * is 5 (0.9 per 100). Both bars are required, because density alone condemns a one-sentence
 * statute (a 9-word Michigan section scores 11.1 on one heading).
 */
function excerptLooksLikeContentsListing(string $excerpt): bool
{
    $text = (string)preg_replace('/\s+/', ' ', $excerpt);
    $words = str_word_count($text);
    if ($words === 0) return false;

    $headings = (int)preg_match_all('/\b\d{1,3}[A-Za-z]?[-.]\d+(?:[-.]\d+)*[A-Za-z]?\.?\s+[A-Z][A-Za-z,;\' -]{2,70}\./', $text);
    return $headings >= 8 && ($headings * 100.0 / $words) >= 5.0;
}

/** Verdict precedence when a source lists several URLs: best wins, 'ok' short-circuits. */
const SOURCE_LINK_STATUS_RANK = [
    'ok' => 0,
    // Ranked just below 'ok': the page is live and names the right section, so it is a better
    // link than one that has lost the section entirely - it just is not showing the law.
    'heading_only' => 1,
    // Ranked beside 'heading_only' for the same reason, and above 'section_missing' because
    // the document does discuss the cited section; the read landed on its apparatus.
    'citation_list' => 2,
    'contents_listing' => 3,
    'section_missing' => 4,
    // The law it cites is gone. Ranked after 'section_missing' so, across several links, the plain
    // "this page shows the section repealed" is the verdict reported.
    'repealed' => 5,
    'bill_not_statute' => 6,
    // Ranked below 'blocked': the page is served, it just could not be turned into text.
    'unreadable_content' => 7,
    'blocked' => 8,
    // A certificate problem on the site's side: permanent until they fix it, unlike a timeout.
    'tls_untrusted' => 9,
    'not_found' => 10,
    'unreachable' => 11,
    'no_section_token' => 12,
    'no_url' => 13,
];

/**
 * Verdicts on a link that are evidence about the page itself: it was read and does not show the section, or it is gone.
 * Unlike 'blocked', 'unreachable', 'unreadable_content' and 'tls_untrusted', which say only that it could not be read.
 */
const SOURCE_LINK_WRONG_PAGE_STATUSES = ['section_missing', 'heading_only', 'contents_listing', 'citation_list', 'repealed', 'not_found'];

/** Verdicts that say only that a link could not be read, nothing about what the page holds. */
const SOURCE_LINK_UNREAD_STATUSES = ['blocked', 'unreachable', 'unreadable_content', 'tls_untrusted'];

/**
 * Screens one existing source the way discovery screens a new candidate: the page must
 * still display the cited section. Shared by the checkSourceLinks HTTP action and the
 * screen_source_links CLI so the two cannot report different verdicts for the same page.
 *
 * @return array{status:string,detail:string,url:string,hash:string,proof:array}
 */
function screenSourceLink(array $source, int $timeout): array
{
    $citation = (string)($source['citation'] ?? '');
    $urls = array_values(array_filter(array_map('trim', explode('|', (string)($source['url'] ?? '')))));

    if (empty($urls)) {
        return ['status' => 'no_url', 'detail' => 'No web address recorded, so nothing can be screened.', 'url' => '', 'hash' => ''];
    }

    $best = null;
    // A source may list several URLs, one per cited chapter. Screening used to stop at the
    // first that passed, which left 115 alternates across the estate never fetched even
    // once while link_status said "ok" for the whole source. An alternate is only screened
    // when it has NO result on file, so every URL is validated once and the extra work
    // converges to nothing rather than repeating on every run.
    $previousPerUrl = is_array($source['link_url_status'] ?? null) ? $source['link_url_status'] : [];
    // Results recorded under older screening rules are not trusted for the links after the first: a bill listed second
    // or third (Alabama's, Connecticut's) kept its old "ok" for as long as an earlier link passed.
    $resultsCurrent = (int)($source['link_screen_version'] ?? 0) >= sourceValidationPolicy()['screening_version'];
    $perUrl = [];
    $rewrites = [];
    $anchors = [];

    foreach ($urls as $url) {
        // Screen the stable address when it holds up, so the stored link stops depending on a token.
        $clean = sourceUrlStripSessionToken($url);
        if ($clean !== $url && !empty(verifyCandidateContainsSection($clean, $citation, $timeout)['contains'])) {
            $rewrites[$url] = $clean;
            $url = $clean;
        }

        if ($resultsCurrent && $best !== null && $best['status'] === 'ok' && !empty($previousPerUrl[$url]['status'])) {
            $perUrl[$url] = $previousPerUrl[$url];
            continue;
        }

        $check = verifyCandidateContainsSection($url, $citation, $timeout);
        $probeStatus = 0;

        if (empty($check['contains']) && str_contains((string)$check['reason'], 'could not be retrieved')) {
            // Containment gives one verdict for every fetch failure; a cheap status probe
            // distinguishes "deleted" from "refuses robots", which call for different
            // operator action.
            $probe = sourceDiscoveryCheckUrl($url, $timeout);
            $probeStatus = (int)($probe['http_status'] ?? 0);

            // The server answered, so the document is there and the read ran out of time
            // rather than failing. Measured on Utah's 110KB chapter PDF: the first, cold
            // read of the day overran while the next four sources on the SAME url passed
            // in about a second each, leaving one source flagged for an operator to
            // investigate a link that opens perfectly well. One retry with room settles
            // it without anyone being asked.
            if ($probeStatus >= 200 && $probeStatus < 300) {
                $check = verifyCandidateContainsSection($url, $citation, sourceValidationPolicy()['fetch_retry_timeout_secs']);
            }
        }

        // Where the cited section starts and ends is decided by the AI reader when it applies (ai_excerpt.php).
        $review = aiExcerptReview($source, $url, $citation, $check);
        $check = $review['check'];
        if ($review['anchor'] !== null) $anchors[$url] = $review['anchor'];

        if (!empty($check['contains'])) {
            $verdict = 'ok';
            $detail = 'Cited section is still displayed on this page.';
        } elseif (str_contains((string)$check['reason'], 'security certificate')) {
            $verdict = 'tls_untrusted';
            $detail = 'The site\'s security certificate could not be verified, even after fetching its missing chain certificate. This will not fix itself: the site\'s operator has to correct the certificate, or a different publisher is needed.';
        } elseif (str_contains((string)$check['reason'], 'could not be retrieved')) {
            $status = $probeStatus;
            if (in_array($status, [404, 410], true)) {
                $verdict = 'not_found';
                $detail = 'HTTP ' . $status . ' — the page is gone.';
            } elseif (in_array($status, [401, 403, 405, 429], true)) {
                $verdict = 'blocked';
                $detail = 'HTTP ' . $status . ' — the site refuses automated requests, so this source cannot be screened automatically.';
            } elseif ($status >= 200 && $status < 300) {
                // Never "unreachable" here: the server answered normally, so the old
                // wording ("HTTP 200 — the page could not be read") contradicted itself
                // and sent the operator to check a link that works.
                $verdict = 'unreadable_content';
                $detail = 'The page is online and answers normally, but no text could be extracted from it, even on a second attempt with more time.';
            } else {
                $verdict = 'unreachable';
                $detail = $status > 0 ? ('HTTP ' . $status . ' — the page could not be read.') : 'The page could not be reached.';
            }
        } elseif (str_contains((string)$check['reason'], 'bill or session law')) {
            $verdict = 'bill_not_statute';
            $detail = (string)$check['reason'];
        } elseif (str_contains((string)$check['reason'], 'as repealed')) {
            $verdict = 'repealed';
            $detail = (string)$check['reason'];
        } elseif (str_contains((string)$check['reason'], 'no statutory text')) {
            // Distinct from section_missing on purpose: the link is not wrong, the page just
            // is not serving the law - usually the site changed shape, which is a different
            // repair from finding a new citation.
            $verdict = 'heading_only';
            $detail = (string)$check['reason'];
        } elseif (str_contains((string)$check['reason'], 'list of citations')) {
            $verdict = 'citation_list';
            $detail = (string)$check['reason'];
        } elseif (str_contains((string)$check['reason'], 'table of contents')) {
            $verdict = 'contents_listing';
            $detail = (string)$check['reason'];
        } elseif (str_contains((string)$check['reason'], 'no section number')) {
            if (citationNamesWholeAct($citation)) {
                // The page was fetched and read; a whole chapter has no one section to look for.
                $verdict = 'ok';
                $detail = 'This cites a whole chapter or act, so the page is checked only for loading.';
            } else {
                $verdict = 'no_section_token';
                $detail = 'This citation carries no section number, so the page cannot be screened automatically.';
            }
        } else {
            $verdict = 'section_missing';
            $detail = 'The page loads but no longer displays the cited section.';
        }

        if ($best === null || SOURCE_LINK_STATUS_RANK[$verdict] < SOURCE_LINK_STATUS_RANK[$best['status']]) {
            $best = [
                'status' => $verdict,
                'detail' => $detail,
                'url' => $url,
                'hash' => (string)($check['content_hash'] ?? ''),
                // The page had to be fetched to reach this verdict, so the passage that
                // proves it is already in hand. Discarding it here is what left sources
                // with no proof on file and an operator being asked to supply it by hand.
                'proof' => ($verdict === 'ok' && !empty($check['excerpt'])) ? [
                    'url' => $url,
                    'content_hash' => (string)($check['content_hash'] ?? ''),
                    'excerpt' => (string)($check['excerpt'] ?? ''),
                    'found_sections' => (array)($check['found_sections'] ?? []),
                    'missing_sections' => (array)($check['missing_sections'] ?? []),
                    'citation_claimed' => $citation,
                    'method' => 'page_screening',
                    'excerpt_method' => $review['method'],
                    'authority_tier' => sourceDiscoveryIsLikelyOfficialHost((string)(parse_url($url, PHP_URL_HOST) ?: '')) ? 'official' : 'secondary',
                ] : [],
            ];
        }
        $perUrl[$url] = ['status' => $verdict, 'detail' => $detail, 'checked_at' => date('c')];
    }

    if ($best !== null) {
        $best['url_status'] = $perUrl;
        $best['url_rewrites'] = $rewrites;
        $best['excerpt_anchors'] = $anchors;
    }

    return $best;
}

/** Unanswered screenings in a row needed, once the grace period has passed, before a passing source is reported. */
const SOURCE_LINK_UNANSWERED_TOLERANCE = 3;

/**
 * Applies a screening verdict to a source record in place.
 *
 * A failed screen also clears last_verified/last_verified_method: a relevance claim
 * computed from page text this screening just proved unavailable or stale is not
 * trustworthy and must be recomputed.
 */
function applySourceLinkVerdict(array &$source, array $verdict, string $checkedAt, string $jKey, string $layer = 'system'): void
{
    // A page naming the section without its text (a contents page, a bare heading) is replaced by
    // the section's own official page when that page shows the text: Virginia's split pieces kept
    // their originals' chapter links and could not be read (2026-09-26).
    if (in_array((string)($verdict['status'] ?? ''), ['heading_only', 'contents_listing', 'citation_list', 'bill_not_statute', 'section_missing'], true)) {
        $citation = (string)($source['citation'] ?? '');
        $official = sourceOfficialUrlForCitation($jKey, $citation);
        $current = array_values(array_filter(array_map('trim', explode('|', (string)($source['url'] ?? '')))));
        if ($official !== '' && !in_array($official, $current, true)) {
            $check = verifyCandidateContainsSection($official, $citation);
            if (!empty($check['contains'])) {
                $failing = (string)($verdict['url'] ?? '');
                $source['url'] = implode(' | ', array_values(array_unique(array_map(static fn(string $u): string => $u === $failing ? $official : $u, $current ?: [$official]))));
                $source['url_rewritten_at'] = $checkedAt;
                $source['url_rewritten_reason'] = 'The link showed only the section\'s heading or a contents listing; it was replaced with the section\'s own official page, which was verified to show its text.';
                // The old passage was a heading, not law, so a fresh baseline is recorded rather than a change reported.
                foreach ((array)($source['topic_discovery'] ?? []) as $topicKey => $entry) {
                    if (is_array($entry)) unset($source['topic_discovery'][$topicKey]['verification']);
                }
                $verdict = [
                    'status' => 'ok',
                    'detail' => 'Cited section is displayed on its own official page.',
                    'url' => $official,
                    'hash' => (string)($check['content_hash'] ?? ''),
                    'url_status' => [$official => ['status' => 'ok', 'detail' => 'Cited section is displayed on its own official page.', 'checked_at' => $checkedAt]],
                    'proof' => [
                        'url' => $official,
                        'content_hash' => (string)($check['content_hash'] ?? ''),
                        'excerpt' => (string)($check['excerpt'] ?? ''),
                        'found_sections' => (array)($check['found_sections'] ?? []),
                        'missing_sections' => (array)($check['missing_sections'] ?? []),
                        'citation_claimed' => $citation,
                        'method' => 'page_screening',
                        'authority_tier' => 'official',
                    ],
                ];
                appendAuditLog('sourceLinkRepointed', ['jurisdiction' => $jKey, 'layer' => $layer, 'citation' => $citation, 'from' => $failing, 'to' => $official]);
            }
        }
    }

    // The AI reader's quotes for each page, so the next screening finds the section again for free.
    foreach ((array)($verdict['excerpt_anchors'] ?? []) as $anchorUrl => $anchor) {
        if (is_array($anchor)) $source['excerpt_anchors'][(string)$anchorUrl] = $anchor;
    }

    $rewrites = (array)($verdict['url_rewrites'] ?? []);
    if ($rewrites) {
        $urls = array_map('trim', explode('|', (string)($source['url'] ?? '')));
        $source['url'] = implode('|', array_values(array_unique(array_map(static fn(string $u): string => $rewrites[$u] ?? $u, $urls))));
        $source['url_rewritten_at'] = $checkedAt;
        $source['url_rewritten_reason'] = 'A session token was removed from the stored address; the stable address was verified to show the same section.';
    }

    $urlStatuses = array_replace((array)($source['link_url_status'] ?? []), (array)($verdict['url_status'] ?? []));
    $removedBillUrls = sourceRemoveAiIdentifiedNonoperativeBillUrls($source, $urlStatuses, $checkedAt);
    $removedCommentaryUrls = sourceRemoveDisputedAlternateUrls($source, $urlStatuses, $checkedAt);
    $removedUrls = array_merge($removedBillUrls, $removedCommentaryUrls);
    if ($removedUrls) {
        $removedSet = array_fill_keys(array_column($removedUrls, 'url'), true);
        $verdict['url_status'] = array_diff_key($urlStatuses, $removedSet);
        // The verdict may have been read from a removed page itself (it was listed first and passed the code's check). Its
        // passage must not become proof, so this screening reports the best result among the links that remain and
        // records no passage; the next screening reads the retained page first.
        if (isset($removedSet[(string)($verdict['url'] ?? '')])) {
            $best = null;
            foreach ((array)$verdict['url_status'] as $keptUrl => $keptStatus) {
                $rank = SOURCE_LINK_STATUS_RANK[(string)($keptStatus['status'] ?? '')] ?? null;
                if ($rank !== null && ($best === null || $rank < $best[0])) $best = [$rank, (string)$keptUrl, $keptStatus];
            }
            $verdict['url'] = $best[1] ?? (string)$removedUrls[0]['replaced_by'];
            // Not 'section_missing': that condemns a source. With no result for any remaining link (not expected, since
            // screening records one per link) the outage tolerance below keeps the last good result and nothing is decided.
            $verdict['status'] = (string)($best[2]['status'] ?? 'unreachable');
            $verdict['detail'] = (string)($best[2]['detail'] ?? 'The remaining links have not been screened since a page was removed.');
            $verdict['hash'] = '';
            $verdict['proof'] = [];
        }
    }
    if ($removedBillUrls) {
        appendAuditLog('sourceNonoperativeBillUrlRemoved', [
            'jurisdiction' => $jKey,
            'layer' => $layer,
            'citation' => (string)($source['citation'] ?? ''),
            'removed' => $removedBillUrls,
        ]);
    }
    if ($removedCommentaryUrls) {
        appendAuditLog('sourceCommentaryUrlRemoved', [
            'jurisdiction' => $jKey,
            'layer' => $layer,
            'citation' => (string)($source['citation'] ?? ''),
            'removed' => $removedCommentaryUrls,
        ]);
    }

    // A site that did not answer says nothing about the law. akleg.gov stalled on most requests
    // for an afternoon (2026-09-27) and every verified Alaska source was reported unusable. A page
    // that last proved out keeps that result until silence is both long (unanswered_grace_days
    // since the last good read) and repeated; either alone is not evidence.
    if ((string)($verdict['status'] ?? '') === 'unreachable' && (string)($source['link_status'] ?? '') === 'ok') {
        $misses = (int)($source['link_unanswered_count'] ?? 0) + 1;
        $lastGood = strtotime((string)($source['link_checked_at'] ?? '')) ?: 0;
        $withinGrace = $lastGood > 0 && (strtotime($checkedAt) - $lastGood) < sourceValidationPolicy()['unanswered_grace_days'] * 86400;
        if ($withinGrace || $misses < SOURCE_LINK_UNANSWERED_TOLERANCE) {
            $source['link_unanswered_count'] = $misses;
            $source['link_unanswered_at'] = $checkedAt;
            return;
        }
    }
    unset($source['link_unanswered_count'], $source['link_unanswered_at']);

    // Kept so the reader guard can put this source back if the failure proves to be one of many on its site.
    readerSnapshotBeforeFlip($source, $verdict, $checkedAt);

    $source['link_status'] = $verdict['status'];
    $source['link_status_detail'] = $verdict['detail'];
    $source['link_checked_at'] = $checkedAt;
    $source['link_screen_version'] = sourceValidationPolicy()['screening_version'];
    if (is_array($verdict['url_status'] ?? null)) $source['link_url_status'] = $verdict['url_status'];
    if (($verdict['hash'] ?? '') !== '') $source['link_content_hash'] = $verdict['hash'];

    $before = (string)($source['citation'] ?? '');
    $corrected = sourceCorrectNonexistentCitedSections($source, $jKey, $checkedAt);
    if ($corrected) {
        appendAuditLog('sourceCitationCorrected', [
            'jurisdiction' => $jKey,
            'layer' => $layer,
            'before' => $before,
            'after' => (string)($source['citation'] ?? ''),
            'removed' => array_column($corrected, 'section'),
        ]);
    }

    if ($verdict['status'] !== 'ok') {
        unset($source['last_verified']);
        unset($source['last_verified_method']);
        return;
    }

    recordScreenedSourceProof($source, (array)($verdict['proof'] ?? []), $jKey, $layer, $checkedAt);
}

/**
 * Removes a proposed bill from a source's links whenever the source has at least one other link. A bill is never evidence
 * of the law, so it is not kept on the chance that the other links prove no better; those are screened on their own and
 * fail honestly if they do. A source whose only links are bills is left alone: with no link at all the app would call it
 * a general reference with nothing to screen (`no_url`) and stop reporting it, skipping the official-page repair, the
 * replacement search and the automatic rejection that a bill-only source takes.
 *
 * A bill is recognised by the code's own check (a screening verdict of bill_not_statute for that URL) or by the AI
 * excerpt reader rejecting every cited section on it as non-operative. The source record itself remains admitted; the
 * removed address and the reason are retained. `validated` says whether the link it was replaced by had already
 * screened ok with stored proof for every cited section.
 *
 * @return array<int,array{url:string,replaced_by:string,validated:bool,at:string,reason:string,kind:string}>
 */
function sourceRemoveAiIdentifiedNonoperativeBillUrls(array &$source, array $urlStatuses, string $at): array
{
    if ((string)($source['admission_status'] ?? '') === 'rejected') return [];

    $tokens = array_values(array_map('strval', citationVerificationTokens((string)($source['citation'] ?? ''))));
    if (!$tokens) return [];

    $urls = array_values(array_filter(array_map('trim', explode('|', (string)($source['url'] ?? '')))));
    $disputes = [];
    foreach (aiExcerptOpenDisputes($source) as $dispute) {
        $url = (string)$dispute['url'];
        if (!in_array($url, $urls, true) || !sourceAiDisputeIdentifiesNonoperativeBill($dispute)) continue;
        $disputes[$url][(string)$dispute['token']] = $dispute;
    }

    $candidates = [];
    foreach ($disputes as $url => $byToken) {
        if (count(array_intersect($tokens, array_keys($byToken))) === count($tokens)) $candidates[$url] = $byToken;
    }
    foreach ($urls as $url) {
        if (strtolower((string)($urlStatuses[$url]['status'] ?? '')) === 'bill_not_statute') $candidates[$url] ??= [];
    }
    if (!$candidates) return [];

    // Another link is needed to remove a bill; a validated one is named in preference to the first that is left.
    $others = array_values(array_filter($urls, static fn(string $u): bool => !isset($candidates[$u])));
    if (!$others) return [];
    $replacement = $others[0];
    $validated = false;
    foreach ($others as $alternate) {
        if (strtolower((string)($urlStatuses[$alternate]['status'] ?? '')) === 'ok' && sourceUrlHasStoredCitationProof($source, $alternate, $tokens)) {
            $replacement = $alternate;
            $validated = true;
            break;
        }
    }
    $why = $validated
        ? 'the URL was removed because another validated URL in this source carries the cited section.'
        : 'the URL was removed; this source\'s remaining links are screened on their own.';

    $removed = [];
    foreach ($candidates as $url => $byToken) {
        if ($byToken === []) {
            $reason = 'Screening found that this page is a bill, session law or other legislative paper, not the codified statute; ' . $why;
        } else {
            $notes = implode(' ', array_filter(array_map(
                static fn(array $d): string => trim((string)($d['notes'] ?? '')),
                array_values($byToken)
            )));
            $reason = 'The AI excerpt review identified this bill document as proposed, non-operative text; ' . $why
                . ($notes !== '' ? ' AI note: ' . $notes : '');
        }
        $removed[] = ['url' => $url, 'replaced_by' => $replacement, 'validated' => $validated, 'at' => $at, 'reason' => $reason, 'kind' => 'proposed_bill_removed'];
    }

    if (!$removed) return [];

    sourceApplyUrlRemovals($source, $urls, $removed, $at, 'A proposed bill or other legislative paper was removed from this source\'s links; validated alternate URLs and the admitted source record were kept.');
    return $removed;
}

/**
 * Links of a source that add nothing, where another link of the same source was shown to hold every cited section: a page
 * the AI reader judged not to hold the law's own words (a bar-journal article, a handbook, a table: `commentary`), and a
 * page screening read and found without the section, or found gone (`failing`). Bills are left to
 * sourceRemoveAiIdentifiedNonoperativeBillUrls(), which removes them even without a proven alternative. A page that could
 * not be read at all (blocked, unreachable) says nothing about the page and is never listed. A link a person chose to keep
 * has no open dispute and is never listed for that reason.
 *
 * @return array<int,array{url:string,replaced_by:string,note:string,kind:string}>
 */
function sourceDisputedAlternateUrlsRemovable(array $source, array $urlStatuses): array
{
    if ((string)($source['admission_status'] ?? '') === 'rejected') return [];
    $tokens = array_values(array_map('strval', citationVerificationTokens((string)($source['citation'] ?? ''))));
    $urls = array_values(array_filter(array_map('trim', explode('|', (string)($source['url'] ?? '')))));
    if (!$tokens || count($urls) < 2) return [];

    $disputed = [];
    foreach (aiExcerptOpenDisputes($source) as $dispute) {
        if (sourceAiDisputeIdentifiesNonoperativeBill($dispute)) continue;
        $disputed[(string)$dispute['url']][] = trim((string)($dispute['notes'] ?? ''));
    }
    $failing = [];
    foreach ($urls as $url) {
        $status = strtolower((string)($urlStatuses[$url]['status'] ?? ''));
        if (in_array($status, SOURCE_LINK_WRONG_PAGE_STATUSES, true)) $failing[$url] = trim((string)($urlStatuses[$url]['detail'] ?? ''));
    }
    $proven = '';
    foreach ($urls as $url) {
        if (isset($disputed[$url]) || isset($failing[$url])) continue;
        if (strtolower((string)($urlStatuses[$url]['status'] ?? '')) !== 'ok') continue;
        if (!sourceUrlHasStoredCitationProof($source, $url, $tokens)) continue;
        $proven = $url;
        break;
    }
    if ($proven === '') return [];

    $out = [];
    foreach ($disputed as $url => $notes) {
        if (!in_array($url, $urls, true)) continue;
        $out[$url] = ['url' => $url, 'replaced_by' => $proven, 'note' => implode(' ', array_filter($notes)), 'kind' => 'commentary'];
    }
    foreach ($failing as $url => $detail) {
        $out[$url] ??= ['url' => $url, 'replaced_by' => $proven, 'note' => $detail, 'kind' => 'failing'];
    }
    return array_values($out);
}

/**
 * Removes the links sourceDisputedAlternateUrlsRemovable() lists, recording each in `replaced_urls` (kind
 * `commentary_link_removed` or `failing_link_removed`) so the page is not lost: commentary is not authority, but a person
 * may still want to read it.
 *
 * @return array<int,array{url:string,replaced_by:string,validated:bool,at:string,reason:string,kind:string}>
 */
function sourceRemoveDisputedAlternateUrls(array &$source, array $urlStatuses, string $at): array
{
    $removable = sourceDisputedAlternateUrlsRemovable($source, $urlStatuses);
    if (!$removable) return [];
    $urls = array_values(array_filter(array_map('trim', explode('|', (string)($source['url'] ?? '')))));
    $removed = [];
    foreach ($removable as $item) {
        $commentary = $item['kind'] === 'commentary';
        $removed[] = [
            'url' => $item['url'],
            'replaced_by' => $item['replaced_by'],
            'validated' => true,
            'at' => $at,
            'reason' => ($commentary
                ? 'This page explains or discusses the law but does not print it, and another link of this source shows the section\'s own text.'
                : 'This page no longer shows the cited section, or is gone, and another link of this source shows the section\'s own text.')
                . ($item['note'] !== '' ? ($commentary ? ' AI note: ' : ' Screening: ') . $item['note'] : ''),
            'kind' => $commentary ? 'commentary_link_removed' : 'failing_link_removed',
        ];
    }
    sourceApplyUrlRemovals($source, $urls, $removed, $at, 'A link that does not show the section\'s text was removed; the link that shows it was kept.');
    return $removed;
}

/**
 * Takes removed links off a source, keeping the record of each. When the removed page was listed first, the passages
 * stored from it are attributed to it, so the next screening of the page that remains replaces them quietly
 * (recordScreenedSourceProof) instead of reporting different wording as a change in the law.
 */
function sourceApplyUrlRemovals(array &$source, array $urls, array $removed, string $at, string $rewriteReason): void
{
    $removedSet = array_fill_keys(array_column($removed, 'url'), true);
    $primary = $urls[0] ?? '';
    if (isset($removedSet[$primary])) {
        $oldHash = trim((string)($source['link_content_hash'] ?? ''));
        foreach ((array)($source['topic_discovery'] ?? []) as $topicKey => $entry) {
            $verification = is_array($entry['verification'] ?? null) ? $entry['verification'] : null;
            if ($verification === null || $oldHash === '' || trim((string)($verification['excerpt_url'] ?? '')) !== '') continue;
            if (trim((string)($verification['content_hash'] ?? '')) !== $oldHash) continue;
            $source['topic_discovery'][$topicKey]['verification']['excerpt_url'] = $primary;
        }
        if ($oldHash !== '') unset($source['link_content_hash']);
        // An earlier move "to the official page" chose the removed page; that result must not stop a real official page being sought.
        unset($source['official_upgrade']);
    }
    $source['url'] = implode('|', array_values(array_filter($urls, static fn(string $url): bool => !isset($removedSet[$url]))));
    foreach (array_keys($removedSet) as $url) {
        unset($source['excerpt_anchors'][$url], $source['link_url_status'][$url]);
    }
    $source['replaced_urls'] = array_merge((array)($source['replaced_urls'] ?? []), $removed);
    $source['url_rewritten_at'] = $at;
    $source['url_rewritten_reason'] = $rewriteReason;
    $source['authority_tier'] = sourceAuthorityTierForUrl((string)$source['url']);
}

/**
 * Whether the AI reader's rejection of a page identifies a bill rather than disagreeing about something else. Its own
 * "bill" classification is enough; the older "other" needs a bill-looking address and an explicit statement that the
 * text is proposed, not codified or not in force.
 */
function sourceAiDisputeIdentifiesNonoperativeBill(array $dispute): bool
{
    if (($dispute['page_kind'] ?? '') === 'bill') return true;
    if (($dispute['page_kind'] ?? '') !== 'other') return false;
    if (!urlPathLooksLikeBill((string)($dispute['url'] ?? ''))) return false;

    $evidence = (string)($dispute['notes'] ?? '') . ' ' . (string)($dispute['version_note'] ?? '');
    $identifiesBill = preg_match('/\b(?:bill|session law)\b/i', $evidence) === 1;
    $identifiesNonoperative = preg_match('/\b(?:proposed amendment|proposes? amendments?|not (?:the )?(?:codified|operative)|not (?:the )?section(?:\'s|’s) own operative text|not .* in force|does not qualify as the section)\b/i', $evidence) === 1;
    return $identifiesBill && $identifiesNonoperative;
}

/** A passing URL is an alternate only when saved verification or AI evidence names every cited section on it. */
function sourceUrlHasStoredCitationProof(array $source, string $url, array $tokens): bool
{
    $target = sourceUrlStripSessionToken($url);
    foreach ((array)($source['topic_discovery'] ?? []) as $entry) {
        $verification = (array)($entry['verification'] ?? []);
        if (sourceUrlStripSessionToken(trim((string)($verification['verified_url'] ?? ''))) !== $target) continue;
        $observed = array_map('strval', (array)($verification['sections_observed'] ?? []));
        if (count(array_intersect($tokens, $observed)) === count($tokens)) return true;
    }

    $anchors = aiExcerptAnchorsFor($source, $url);
    foreach ($tokens as $token) {
        if ((string)($anchors[$token]['status'] ?? '') !== 'located') return false;
    }
    return true;
}

/**
 * Keeps the passage a successful screening just read, and compares it with the passage
 * already on file.
 *
 * Measured 2026-09-20: all 28 sources across the estate reporting "no record was kept" had
 * screened 'ok', meaning the page had been read and the passage thrown away. Asking a person
 * to supply by hand what the machine already held was the defect, not the missing record.
 *
 * Where proof is ABSENT it is recorded. Where proof EXISTS it is never overwritten - it is
 * the baseline a change is measured against, and rewriting it with today's text is exactly
 * how a page that has moved goes unnoticed. Instead the two passages are compared, and a
 * substantive difference is recorded on the block for the integrity check to report.
 *
 * Topics with no discovery entry are skipped: inventing one would make this source look
 * searched for a subject no search ever covered.
 */
function recordScreenedSourceProof(array &$source, array $proof, string $jKey, string $layer, string $recordedAt): void
{
    if ($jKey === '' || trim((string)($proof['excerpt'] ?? '')) === '') return;

    $topicDiscovery = is_array($source['topic_discovery'] ?? null) ? $source['topic_discovery'] : [];
    $changeDetection = sourceValidationPolicy()['change_detection_enabled'];
    $currentExcerpt = (string)($proof['excerpt'] ?? '');
    $currentHash = trim((string)($proof['content_hash'] ?? ''));

    $touched = false;
    foreach ($topicDiscovery as $topicKey => $entry) {
        if (!is_array($entry)) continue;

        if (empty($entry['verification'])) {
            $topicDiscovery[$topicKey]['verification'] = buildSourceVerificationRecord(
                $jKey,
                $layer,
                $proof,
                (string)($proof['url'] ?? ''),
                (string)($source['citation'] ?? ''),
                $recordedAt
            );
            $touched = true;
            continue;
        }

        if (!$changeDetection || $currentHash === '') continue;

        $baseline = $topicDiscovery[$topicKey]['verification'];
        $baselineHash = trim((string)($baseline['content_hash'] ?? $source['content_hash'] ?? ''));
        // Every check below needs the stored passage, so a baseline whose evidence file is
        // gone cannot be compared. Saying nothing is right: claiming "unchanged" would be a
        // guess, and claiming "changed" would be an alarm about our own missing file.
        $storedExcerpt = $baselineHash !== '' ? loadSourceEvidence($jKey, $layer, $baselineHash) : '';
        if ($storedExcerpt === '') continue;

        $topicDiscovery[$topicKey]['verification']['last_change_check'] = $recordedAt;
        $touched = true;

        // A passage read from another of the source's pages is not the same passage. California's official site refused
        // requests (2026-10-13) and screening read the source's public.law copy instead; comparing that with the leginfo
        // baseline reported layout differences as changes in the law. While the baseline's page is still one of the
        // source's pages, the comparison waits for it. A page no longer listed (repointed to an official page, or a link
        // replaced) will never be read again, so the current reading becomes the baseline.
        $proofUrl = sourceUrlStripSessionToken(trim((string)($proof['url'] ?? '')));
        // A baseline recorded before passages noted their page was read from the page listed first (us/ca: leginfo, read in
        // 2026-09, compared with a public.law copy added on 2026-10-14 and reported as three changes in the law).
        $listedFirst = sourceUrlStripSessionToken(trim((string)explode('|', (string)($source['url'] ?? ''))[0]));
        $baselineReadFrom = sourceUrlStripSessionToken(trim((string)($baseline['excerpt_url'] ?? ''))) ?: $listedFirst;
        if ($proofUrl !== '' && $baselineReadFrom !== '' && $baselineReadFrom !== $proofUrl) {
            $listed = array_map(static fn($u) => sourceUrlStripSessionToken(trim($u)), explode('|', (string)($source['url'] ?? '')));
            if (in_array($baselineReadFrom, $listed, true)) continue;
            storeSourceEvidence($jKey, $layer, $currentHash, $currentExcerpt);
            $topicDiscovery[$topicKey]['verification']['content_hash'] = $currentHash;
            $topicDiscovery[$topicKey]['verification']['excerpt_url'] = $proofUrl;
            $topicDiscovery[$topicKey]['verification']['excerpt_method'] = (string)($proof['excerpt_method'] ?? 'code');
            $topicDiscovery[$topicKey]['verification']['excerpt_chars'] = mb_strlen($currentExcerpt);
            $topicDiscovery[$topicKey]['verification']['excerpt_opening'] = mb_substr(trim((string)preg_replace('/\s+/', ' ', $currentExcerpt)), 0, 400);
            $topicDiscovery[$topicKey]['verification']['rebaselined'] = ['at' => $recordedAt, 'from_url' => $baselineReadFrom, 'to_url' => $proofUrl, 'previous_content_hash' => $baselineHash];
            unset($topicDiscovery[$topicKey]['verification']['change']);
            continue;
        }

        // A passage cut by a different reader is not a change in the law. The AI reader stops where the section ends,
        // where the code's reader often ran on into the next sections or the page footer, so the first AI reading of
        // every source would otherwise be reported as "changed". The new reading becomes the baseline quietly, except
        // where a pending change was judged a real or uncertain change in the law: that alert stays for a person.
        $currentMethod = (string)($proof['excerpt_method'] ?? 'code');
        $baselineMethod = (string)($baseline['excerpt_method'] ?? 'code');
        $pendingVerdict = (string)($baseline['change']['ai_review']['verdict'] ?? '');
        if ($currentMethod !== $baselineMethod && !in_array($pendingVerdict, ['law_changed', 'uncertain'], true)) {
            storeSourceEvidence($jKey, $layer, $currentHash, $currentExcerpt);
            $topicDiscovery[$topicKey]['verification']['content_hash'] = $currentHash;
            $topicDiscovery[$topicKey]['verification']['excerpt_method'] = $currentMethod;
            if ($proofUrl !== '') $topicDiscovery[$topicKey]['verification']['excerpt_url'] = $proofUrl;
            $topicDiscovery[$topicKey]['verification']['excerpt_chars'] = mb_strlen($currentExcerpt);
            $topicDiscovery[$topicKey]['verification']['excerpt_opening'] = mb_substr(trim((string)preg_replace('/\s+/', ' ', $currentExcerpt)), 0, 400);
            $topicDiscovery[$topicKey]['verification']['rebaselined'] = ['at' => $recordedAt, 'from_method' => $baselineMethod, 'to_method' => $currentMethod, 'previous_content_hash' => $baselineHash];
            unset($topicDiscovery[$topicKey]['verification']['change']);
            continue;
        }

        if ($baselineHash === $currentHash) {
            if ($proofUrl !== '') $topicDiscovery[$topicKey]['verification']['excerpt_url'] = $proofUrl;
            unset($topicDiscovery[$topicKey]['verification']['change']);
            continue;
        }

        $diff = compareSourceEvidenceText($storedExcerpt, $currentExcerpt);
        if (!$diff['comparable'] || !$diff['changed'] || $diff['cosmetic']) {
            // Reflowed whitespace or a rotated footer. Rebaselining silently is the point:
            // an alert here would fire constantly and train the operator to dismiss it.
            $topicDiscovery[$topicKey]['verification']['content_hash'] = $currentHash;
            if ($proofUrl !== '') $topicDiscovery[$topicKey]['verification']['excerpt_url'] = $proofUrl;
            unset($topicDiscovery[$topicKey]['verification']['change']);
            storeSourceEvidence($jKey, $layer, $currentHash, $currentExcerpt);
            continue;
        }

        // The baseline is left in place so the comparison stays against the text that was
        // actually reviewed, not against whatever the page said the last time anyone looked.
        storeSourceEvidence($jKey, $layer, $currentHash, $currentExcerpt);
        $topicDiscovery[$topicKey]['verification']['change'] = [
            'detected_at' => $recordedAt,
            'baseline_content_hash' => $baselineHash,
            'current_content_hash' => $currentHash,
            'current_url' => $proofUrl,
            'words_added' => $diff['words_added'],
            'words_removed' => $diff['words_removed'],
            'current_excerpt_opening' => mb_substr(trim((string)preg_replace('/\s+/', ' ', $currentExcerpt)), 0, 400),
        ];
    }
    if (!$touched) return;

    $source['topic_discovery'] = $topicDiscovery;
    $source['last_change_check'] = $recordedAt;
    if (trim((string)($source['content_hash'] ?? '')) === '' && $currentHash !== '') {
        $source['content_hash'] = $currentHash;
    }
}

/**
 * Moves the change-detection baseline onto the text a reviewer has just accepted.
 *
 * The baseline is deliberately immovable by any automated path, so this is the only way a
 * detected change clears: someone read the current section and said it is the law now.
 *
 * @return int Topics whose baseline moved.
 */
function acceptSourceTextChanges(array &$source, string $jKey, string $layer, string $acceptedAt): int
{
    $topicDiscovery = is_array($source['topic_discovery'] ?? null) ? $source['topic_discovery'] : [];
    $accepted = 0;

    foreach ($topicDiscovery as $topicKey => $entry) {
        $change = (array)($entry['verification']['change'] ?? []);
        $newHash = trim((string)($change['current_content_hash'] ?? ''));
        if ($newHash === '') continue;

        $topicDiscovery[$topicKey]['verification']['content_hash'] = $newHash;
        if (trim((string)($change['current_url'] ?? '')) !== '') $topicDiscovery[$topicKey]['verification']['excerpt_url'] = (string)$change['current_url'];
        $topicDiscovery[$topicKey]['verification']['verified_at'] = $acceptedAt;
        $topicDiscovery[$topicKey]['verification']['last_change_check'] = $acceptedAt;
        $topicDiscovery[$topicKey]['verification']['excerpt_opening'] = (string)($change['current_excerpt_opening'] ?? ($entry['verification']['excerpt_opening'] ?? ''));
        $topicDiscovery[$topicKey]['verification']['baseline_accepted_from'] = (string)($change['baseline_content_hash'] ?? '');
        unset($topicDiscovery[$topicKey]['verification']['change']);
        $accepted++;
    }

    if ($accepted === 0) return 0;

    $source['topic_discovery'] = $topicDiscovery;
    return $accepted;
}

// Bumped when the comparison prompt gains a verdict, so results reached under the old prompt are judged again once.
const SOURCE_CHANGE_REVIEW_VERSION = 2;

function sourceChangeReviewIsCurrent(array $change): bool
{
    $pair = (string)($change['baseline_content_hash'] ?? '') . '|' . (string)($change['current_content_hash'] ?? '');
    $review = (array)($change['ai_review'] ?? []);
    return (string)($review['pair'] ?? '') === $pair && (int)($review['version'] ?? 1) >= SOURCE_CHANGE_REVIEW_VERSION;
}

/**
 * Asks whether two readings of one section differ in the law or only in how the page was read.
 *
 * Measured 2026-09-28: every one of the 11 open "law changes" across us/co, us/al, us/mi and
 * us/ak was a reading artifact - a passage cut at 4,000 characters instead of 8,000, the same
 * paragraphs in another order, a footer's "rendered on" date. Word counts cannot tell those
 * from an amendment; reading both passages can.
 *
 * @return array{verdict:string,summary:string,failed?:bool}
 */
function sourceTextChangeAdjudicate($client, string $citation, string $before, string $after): array
{
    $system = implode("\n", [
        'You compare two readings of the same statute section, taken on different dates from the same web page.',
        'Decide whether the wording of the LAW changed, or whether the readings differ only in how the page was captured:',
        'one reading stops earlier or later than the other, paragraphs appear in a different order, page headers or footers',
        '(print or "rendered" dates, "complete through" notices, page numbers), history notes, whitespace, or hyphenation.',
        'Answer "not_a_law_change" only when every difference is of that capture kind. A single changed, added or removed',
        'operative word, number, deadline, amount or condition in text present in both readings is "law_changed".',
        'Answer "earlier_not_the_section" when the earlier reading never held the cited section\'s own text (for example only a',
        'table of contents, an index, a neighbouring section or a different page) AND the later reading does hold that section\'s text.',
        'There is then nothing to compare, and the later reading is simply the first good capture.',
        'Return one compact JSON object only, with exactly these keys: verdict, summary.',
        'verdict must be exactly "law_changed", "not_a_law_change", "earlier_not_the_section" or "uncertain".',
        'summary: one or two plain sentences. For law_changed, say what the law now says differently; otherwise say why the readings differ.',
    ]);
    $user = json_encode([
        'citation' => $citation,
        'earlier_reading' => mb_substr($before, 0, 8000),
        'later_reading' => mb_substr($after, 0, 8000),
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    $calibrator = \HOAKit\AI\AiCallCalibrator::forFlow('source_discovery', $client->resolveEffectiveModel());
    $baseChars = mb_strlen((string)$user);
    $decoded = null;
    // A scrambled reading makes the model explain at length, and a reply cut off mid-JSON answered nothing:
    // the second attempt has room, and a verdict that did arrive is kept even when its summary was cut.
    foreach ([[1.0, 600, 1200], [2.5, 1200, 2400]] as [$scale, $floor, $ceiling]) {
        $startedAt = microtime(true);
        try {
            $result = $client->createMessage([['role' => 'user', 'content' => (string)$user]], $system, $calibrator->maxTokens($baseChars, $scale, $floor, $ceiling));
        } catch (Throwable $e) {
            return ['verdict' => 'uncertain', 'summary' => '', 'failed' => true];
        }
        $calibrator->record($baseChars, $result, $startedAt, 1);
        if (empty($result['ok'])) return ['verdict' => 'uncertain', 'summary' => '', 'failed' => true];

        $text = trim((string)preg_replace('/^```(?:json)?\s*|\s*```$/i', '', trim(\HOAKit\AI\AbstractAiClient::extractTextFromResponse($result['response'] ?? null))));
        $decoded = preg_match('/\{.*\}/s', $text, $m) ? json_decode($m[0], true) : null;
        if (is_array($decoded)) break;
        if (preg_match('/"verdict"\s*:\s*"(law_changed|not_a_law_change|earlier_not_the_section|uncertain)"/', $text, $v)) {
            $decoded = ['verdict' => $v[1], 'summary' => preg_match('/"summary"\s*:\s*"((?:[^"\\\\]|\\\\.)*)/s', $text, $sm) ? stripcslashes($sm[1]) : ''];
            break;
        }
        if (!\HOAKit\AI\AiCallCalibrator::wasTruncated($result['response'] ?? null)) break;
    }
    // An unreadable reply answered nothing, so it is retried next time rather than recorded.
    if (!is_array($decoded)) return ['verdict' => 'uncertain', 'summary' => '', 'failed' => true];
    $verdict = (string)($decoded['verdict'] ?? '');
    if (!in_array($verdict, ['law_changed', 'not_a_law_change', 'earlier_not_the_section', 'uncertain'], true)) $verdict = 'uncertain';

    return ['verdict' => $verdict, 'summary' => mb_substr(trim((string)($decoded['summary'] ?? '')), 0, 600)];
}

/**
 * Settles each open law change the AI can judge. A reading artifact moves the baseline to the
 * current reading with the reason kept; a real or uncertain change stays for a person, now with
 * a plain summary of what differs. Each pair of readings is judged once, never re-paid.
 *
 * @return array{judged:int,not_law:int,law_changed:int,uncertain:int,failed:int,items:array}
 */
function sourceReviewTextChanges($client, string $jKey, string $layer): array
{
    $out = ['judged' => 0, 'not_law' => 0, 'law_changed' => 0, 'uncertain' => 0, 'failed' => 0, 'items' => []];
    $rules = loadRulesJson($jKey, $layer);
    $sources = is_array($rules['sources'] ?? null) ? $rules['sources'] : [];
    $now = date('c');
    $verdicts = [];
    $touched = false;

    foreach ($sources as $i => $source) {
        if (!is_array($source) || (string)($source['admission_status'] ?? '') === 'rejected') continue;
        foreach ((array)($source['topic_discovery'] ?? []) as $topicKey => $entry) {
            $change = (array)($entry['verification']['change'] ?? []);
            $from = trim((string)($change['baseline_content_hash'] ?? ''));
            $to = trim((string)($change['current_content_hash'] ?? ''));
            if ($from === '' || $to === '') continue;
            $pair = $from . '|' . $to;
            if (sourceChangeReviewIsCurrent($change)) continue;

            if (!isset($verdicts[$pair])) {
                $before = loadSourceEvidence($jKey, $layer, $from);
                $after = loadSourceEvidence($jKey, $layer, $to);
                if ($before === '' || $after === '') continue;
                $verdicts[$pair] = sourceTextChangeAdjudicate($client, (string)($source['citation'] ?? ''), $before, $after);
                if (empty($verdicts[$pair]['failed'])) $out['judged']++;
            }
            $v = $verdicts[$pair];
            if (!empty($v['failed'])) {
                $out['failed']++;
                // Remembered so the Next step can say why this is still owed instead of repeating itself.
                $sources[$i]['topic_discovery'][$topicKey]['verification']['change']['ai_review_failed_at'] = $now;
                $touched = true;
                continue;
            }

            $verification = &$sources[$i]['topic_discovery'][$topicKey]['verification'];
            unset($verification['change']['ai_review_failed_at']);
            if ($v['verdict'] === 'not_a_law_change' || $v['verdict'] === 'earlier_not_the_section') {
                $verification['content_hash'] = $to;
                if (trim((string)($change['current_url'] ?? '')) !== '') $verification['excerpt_url'] = (string)$change['current_url'];
                $verification['last_change_check'] = $now;
                $verification['baseline_accepted_from'] = $from;
                $verification['baseline_auto_accepted'] = ['at' => $now, 'by' => 'ai_comparison', 'reason' => $v['summary']];
                unset($verification['change']);
                $out['not_law']++;
            } else {
                $verification['change']['ai_review'] = ['pair' => $pair, 'verdict' => $v['verdict'], 'summary' => $v['summary'], 'at' => $now, 'version' => SOURCE_CHANGE_REVIEW_VERSION];
                $out[$v['verdict'] === 'law_changed' ? 'law_changed' : 'uncertain']++;
            }
            unset($verification);
            $touched = true;
            $out['items'][] = ['index' => (int)$i, 'citation' => (string)($source['citation'] ?? ''), 'topic_key' => (string)$topicKey, 'verdict' => $v['verdict'], 'summary' => $v['summary']];
        }
    }

    if ($touched) {
        $rules['sources'] = $sources;
        saveRulesJson($jKey, $layer, $rules);
    }
    return $out;
}

/**
 * Paces requests to one host across EVERY process, not just this one.
 *
 * The previous pacing lived in a `static` inside the excerpt fetcher, so it was
 * per-process: running several discovery workers in parallel would have hit a single
 * legislature site simultaneously with no spacing at all. The wait happens while
 * holding an exclusive lock on the host's stamp file, which serializes all workers
 * against that host — the lock IS the queue.
 *
 * @return float Seconds actually waited, for progress reporting.
 */
function throttleHostRequest(string $host, float $minIntervalSecs = 0.0): float
{
    $host = strtolower(trim($host));
    if ($minIntervalSecs <= 0) $minIntervalSecs = sourceValidationPolicy()['host_pacing_secs'];
    if ($host === '' || $minIntervalSecs <= 0) return 0.0;

    $dir = sys_get_temp_dir() . '/hoakit_host_pacing';
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) return 0.0;

    $path = $dir . '/' . sha1($host) . '.stamp';
    $handle = @fopen($path, 'c+');
    if ($handle === false) return 0.0;

    $waited = 0.0;
    try {
        if (!flock($handle, LOCK_EX)) return 0.0;

        $last = (float)trim((string)stream_get_contents($handle));
        $now = microtime(true);
        $elapsed = $now - $last;
        if ($last > 0 && $elapsed < $minIntervalSecs) {
            $waited = $minIntervalSecs - $elapsed;
            usleep((int)round($waited * 1_000_000));
        }

        rewind($handle);
        ftruncate($handle, 0);
        fwrite($handle, (string)microtime(true));
        fflush($handle);
        flock($handle, LOCK_UN);
    } finally {
        fclose($handle);
    }

    return $waited;
}

/**
 * The trusted root store this PHP build actually uses for TLS.
 */
function tlsRootStorePath(): string
{
    $configured = trim((string)ini_get('curl.cainfo'));
    if ($configured !== '' && is_file($configured)) return $configured;
    $default = (string)(openssl_get_cert_locations()['default_cert_file'] ?? '');
    return is_file($default) ? $default : '';
}

function tlsBundleCacheDir(): string
{
    $dir = sys_get_temp_dir() . '/hoakit_tls_chain';
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) return '';
    return $dir;
}

/**
 * Path to an already-repaired chain bundle for this URL's host, or '' if none is cached.
 */
function tlsChainBundleForUrl(string $url): string
{
    $host = strtolower((string)(parse_url($url, PHP_URL_HOST) ?: ''));
    if ($host === '') return '';
    $dir = tlsBundleCacheDir();
    if ($dir === '') return '';
    $path = $dir . '/' . sha1($host) . '.pem';
    return is_file($path) ? $path : '';
}

/**
 * Supplies an intermediate CA that a server failed to send, so its chain can be completed.
 *
 * Some official hosts present only their leaf certificate (Michigan's legislature is one),
 * which browsers and macOS curl hide by fetching the missing intermediate from the leaf's
 * Authority Information Access extension. PHP's curl+OpenSSL does not, so those sites read
 * as unreachable here and discovery silently falls through to commercial republishers.
 *
 * Verification is never weakened. The peer certificate is read WITHOUT verification purely
 * to learn the CA Issuers URL it advertises; nothing from that connection is used as page
 * content. The downloaded intermediate is then verified against the real root store, and is
 * cached only if OpenSSL — not this code — confirms it chains to a trusted root. A forged
 * intermediate fails that check and is discarded, so the retry cannot trust anything the
 * normal request would have rejected.
 *
 * @return string Path to a bundle of root store + verified intermediate, or '' if unavailable.
 */
function repairTlsChainForUrl(string $url): string
{
    static $attempted = [];

    $host = strtolower((string)(parse_url($url, PHP_URL_HOST) ?: ''));
    $port = (int)(parse_url($url, PHP_URL_PORT) ?: 443);
    if ($host === '') return '';

    $roots = tlsRootStorePath();
    $dir = tlsBundleCacheDir();
    if ($roots === '' || $dir === '') return '';

    $bundlePath = $dir . '/' . sha1($host) . '.pem';
    if (is_file($bundlePath)) return $bundlePath;
    if (isset($attempted[$host])) return '';
    $attempted[$host] = true;

    $ctx = stream_context_create(['ssl' => [
        'verify_peer' => false,
        'verify_peer_name' => false,
        'capture_peer_cert' => true,
        'SNI_enabled' => true,
        'peer_name' => $host,
    ]]);
    $client = @stream_socket_client(
        'ssl://' . $host . ':' . $port,
        $errno,
        $errstr,
        (float)max(5, sourceValidationPolicy()['fetch_timeout_secs']),
        STREAM_CLIENT_CONNECT,
        $ctx
    );
    if ($client === false) return '';
    $params = stream_context_get_params($client);
    fclose($client);

    $leaf = $params['options']['ssl']['peer_certificate'] ?? null;
    if ($leaf === null) return '';
    $parsed = @openssl_x509_parse($leaf);
    $aia = (string)($parsed['extensions']['authorityInfoAccess'] ?? '');
    if ($aia === '' || !preg_match('~CA Issuers\s*-\s*URI:\s*(\S+)~i', $aia, $m)) return '';

    $issuerUrl = trim($m[1]);
    if (!preg_match('~^https?://~i', $issuerUrl)) return '';

    $ch = curl_init($issuerUrl);
    if ($ch === false) return '';
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 3,
        CURLOPT_TIMEOUT => max(5, (int)sourceValidationPolicy()['fetch_timeout_secs']),
        CURLOPT_USERAGENT => 'HOA-Directors-Survival-Kit/1.0',
    ]);
    $raw = curl_exec($ch);
    $ok = curl_errno($ch) === 0 && (int)curl_getinfo($ch, CURLINFO_HTTP_CODE) === 200;
    curl_close($ch);
    if (!$ok || !is_string($raw) || $raw === '') return '';

    // CA Issuers is normally DER; accept PEM too since a few CAs serve it that way.
    $pem = '';
    if (str_contains($raw, '-----BEGIN CERTIFICATE-----')) {
        $pem = $raw;
    } else {
        $encoded = chunk_split(base64_encode($raw), 64, "\n");
        $candidate = "-----BEGIN CERTIFICATE-----\n" . $encoded . "-----END CERTIFICATE-----\n";
        if (@openssl_x509_read($candidate) !== false) $pem = $candidate;
    }
    if ($pem === '' || @openssl_x509_read($pem) === false) return '';

    if (openssl_x509_checkpurpose($pem, X509_PURPOSE_ANY, [$roots]) !== true) return '';

    $rootsPem = (string)@file_get_contents($roots);
    if ($rootsPem === '') return '';
    $tmp = $bundlePath . '.' . getmypid() . '.tmp';
    if (@file_put_contents($tmp, $rootsPem . "\n" . $pem) === false) return '';
    if (!@rename($tmp, $bundlePath)) {
        @unlink($tmp);
        return '';
    }

    return $bundlePath;
}

/**
 * Makes subjects that lost their last active source link to a person's edit (deleting or rejecting a source, or
 * unticking a topic in its Review panel) due for a fresh search, whatever their settled window says: removing a
 * source is how an operator asks for a replacement. Subjects another active source still links are left alone.
 *
 * @return string[] the subjects reopened
 */
function sourceDiscoveryReopenAfterRemoval(array $before, array $after, array &$topicStatus): array
{
    $linked = static function (array $sources): array {
        $topics = [];
        foreach ($sources as $s) {
            if (!is_array($s) || (string)($s['admission_status'] ?? '') === 'rejected') continue;
            foreach ((array)($s['topic_keys'] ?? []) as $t) $topics[(string)$t] = true;
        }
        return $topics;
    };
    $linkedAfter = $linked($after);

    $reopened = [];
    foreach (array_keys($linked($before)) as $t) {
        $t = (string)$t;
        if (isset($linkedAfter[$t]) || !is_array($topicStatus[$t] ?? null)) continue;
        $topicStatus[$t]['recheck_after'] = date('c', time() - 1);
        $reopened[] = $t;
    }
    return $reopened;
}

/**
 * Records what happened for a jurisdiction/topic pair even when NO source resulted.
 *
 * A timed-out search, an unreadable reply, or a citation no page could prove leaves
 * nothing in `sources[]`, so without this the fact is lost the moment the run ends and
 * the next run pays to rediscover it. `recheck_after` keeps a settled negative
 * ("no authority governs this topic here") from being re-searched every cycle, while
 * transient failures come back up for retry quickly.
 *
 * `acts_searched` accumulates and is never reset, because it answers a different question
 * from the rest of the record: not "what did the last attempt find" but "has this act ever
 * been looked in at all". Without it an act nobody has searched is indistinguishable from
 * one searched to exhaustion, and the source check reported both as a fault.
 */
/**
 * Whether this subject's answer is still settled for this act, and why.
 *
 * Reads the window recordTopicDiscoveryStatus() already writes. Returns null - meaning ask
 * again - when the window has passed, when nothing was ever recorded, or when this act has
 * never been searched for this subject, since a new place to look is exactly the input change
 * that can produce a different answer.
 *
 * @return array{asked_on:string,explanation:string}|null
 */
function sourceDiscoverySettledAnswer(string $jKey, string $layer, string $topicKey, string $regimeKey = ''): ?array
{
    $rules = loadRulesJson($jKey, $layer);
    $entry = $rules['topic_status'][$topicKey] ?? null;
    if (!is_array($entry)) return null;
    // A search that failed to run answered nothing.
    if (in_array((string)($entry['reason_code'] ?? ''), ['search_failed', 'unreadable_response', 'write_failed'], true)) return null;

    $recheckAfter = strtotime((string)($entry['recheck_after'] ?? ''));
    if (!$recheckAfter || $recheckAfter <= time()) return null;

    // "A source was accepted" stops being an answer once that source is gone: a split, narrowing
    // or rejection can leave the subject uncovered well inside its recheck window.
    if (
        (string)($entry['reason_code'] ?? '') === 'admitted'
        && empty(sourceDiscoveryExistingRegistration($jKey, $layer, $topicKey)['registered_reliable'])
    ) {
        return null;
    }

    $regimeKey = trim($regimeKey);
    if ($regimeKey !== '') {
        $searched = array_map('strval', (array)($entry['acts_searched'] ?? []));
        if (!in_array($regimeKey, $searched, true)) return null;
    }

    $askedOn = (string)($entry['checked_at'] ?? '');
    $askedOnText = $askedOn !== '' ? date('M j, Y', strtotime($askedOn)) : 'an earlier run';
    $dueText = date('M j, Y', $recheckAfter);

    // Phrased by what was actually concluded, because "already searched" reads as an excuse
    // while the finding itself reads as an answer.
    $explanation = match ((string)($entry['reason_code'] ?? '')) {
        'topic_not_governed' => 'This jurisdiction imposes no requirement of this kind — settled on ' . $askedOnText . '. Due to be re-checked ' . $dueText . '.',
        'no_authority_found' => 'No official source governs this subject here — searched ' . $askedOnText . '. Due to be re-checked ' . $dueText . '.',
        'no_verifiable_page' => 'A citation was found but no page displayed it — searched ' . $askedOnText . '. Due to be re-checked ' . $dueText . '.',
        'citation_set_aside' => 'The search found only a citation already set aside for this subject — searched ' . $askedOnText . '. Due to be re-checked ' . $dueText . '.',
        'admitted' => 'A source was accepted for this subject on ' . $askedOnText . '. Due to be re-checked ' . $dueText . '.',
        'no_relevant_section' => 'A source was found for this subject, but reading its sections showed none addresses it — checked ' . $askedOnText . '. Due to be re-checked ' . $dueText . '.',
        default => 'Already answered on ' . $askedOnText . '. Due to be re-checked ' . $dueText . '.',
    };

    return ['asked_on' => $askedOnText, 'explanation' => $explanation . ' Tick \'Also search subjects that already have a source, or that were searched in the last 30 days\' to ask again now.'];
}

/**
 * Citations this jurisdiction has already rejected, normalized for comparison.
 *
 * Without this a rejected source makes its subject look uncovered, the next search proposes
 * the same citation, and it is admitted, screened, and rejected again - a loop that automatic
 * rejection makes reachable rather than preventing.
 */
function sourceDiscoveryRejectedCitations(string $jKey, string $layer, bool $includeAutoExhausted = true): array
{
    $out = [];
    foreach ((array)(loadRulesJson($jKey, $layer)['sources'] ?? []) as $source) {
        if (!is_array($source)) continue;
        if ((string)($source['admission_status'] ?? '') !== 'rejected') continue;
        if (!$includeAutoExhausted && (string)($source['admission_rejected_by'] ?? '') === 'auto_exhausted') continue;
        $key = strtolower(preg_replace('/[^a-z0-9]+/i', '', (string)($source['citation'] ?? '')));
        if ($key !== '') $out[$key] = (string)($source['citation'] ?? '');
    }
    return $out;
}

/**
 * Citations set aside for this subject, which its search is told not to propose again. Without
 * this the model re-proposes the very section a split or reviewer set aside (us/pa § 5314 for
 * special assessments, 2026-10-10), the gate refuses it, and the subject stays uncovered.
 * Pages that failed to show the section ('auto_exhausted') are left out: those may be proposed again.
 *
 * @return string[]
 */
function sourceDiscoverySetAsideForTopic(string $jKey, string $layer, string $topicKey): array
{
    $out = [];
    foreach ((array)(loadRulesJson($jKey, $layer)['sources'] ?? []) as $source) {
        if (!is_array($source) || (string)($source['admission_status'] ?? '') !== 'rejected') continue;
        if ((string)($source['admission_rejected_by'] ?? '') === 'auto_exhausted') continue;
        if (!in_array($topicKey, array_map('strval', (array)($source['topic_keys'] ?? [])), true)) continue;
        $citation = trim((string)($source['citation'] ?? ''));
        if ($citation !== '') $out[] = $citation;
    }
    return array_slice(array_values(array_unique($out)), 0, 10);
}

function recordTopicDiscoveryStatus(string $jKey, string $layer, string $topicKey, array $outcome, string $regimeKey = ''): bool
{
    $rules = loadRulesJson($jKey, $layer);
    if (empty($rules) || !is_array($rules)) {
        $rules = initialSourceRulesJson($jKey);
    }

    $reasonCode = (string)($outcome['reason_code'] ?? '');
    $now = time();
    // Transient infrastructure failures are worth retrying soon; a finding that no authority
    // exists can only change with the law, so it waits for the next law-change date.
    $retryDays = match ($reasonCode) {
        'search_failed', 'unreadable_response', 'write_failed' => 1,
        'no_verifiable_page' => 30,
        'no_authority_found', 'topic_not_governed' => null,
        default => 30,
    };

    $statuses = is_array($rules['topic_status'] ?? null) ? $rules['topic_status'] : [];
    $previous = is_array($statuses[$topicKey] ?? null) ? $statuses[$topicKey] : [];

    $regimeKey = trim($regimeKey);
    // A search that never ran has not searched the act; counting it settled the act as "searched, nothing found".
    $transient = in_array($reasonCode, ['search_failed', 'unreadable_response', 'write_failed'], true);
    $actsSearched = array_values(array_unique(array_filter(array_merge(
        array_map('strval', (array)($previous['acts_searched'] ?? [])),
        $transient ? [] : [$regimeKey]
    ))));
    sort($actsSearched);

    $statuses[$topicKey] = [
        'status' => (string)($outcome['status'] ?? ''),
        'reason_code' => $reasonCode,
        'detail' => trim(implode(' ', array_map('strval', (array)($outcome['reasons'] ?? [])))),
        'citation_proposed' => (string)($outcome['citation'] ?? ''),
        'authority_tier' => (string)($outcome['authority_tier'] ?? ''),
        'fallback_recommendation' => (string)($outcome['fallback_recommendation'] ?? ''),
        'candidates_tried' => count((array)($outcome['candidates_tried'] ?? [])),
        // Which act this attempt searched; empty means the search was not act-qualified.
        'regime' => $regimeKey,
        'acts_searched' => $actsSearched,
        'checked_at' => date('c', $now),
        'recheck_after' => $retryDays === null ? nextLawChangeRecheck($now) : date('c', $now + ($retryDays * 86400)),
        'attempts' => (int)($previous['attempts'] ?? 0) + 1,
    ];
    // A failure must not erase an earlier real answer; it is noted beside it instead.
    $previousCode = (string)($previous['reason_code'] ?? '');
    if ($transient && $previousCode !== '' && !in_array($previousCode, ['search_failed', 'unreadable_response', 'write_failed'], true)) {
        $statuses[$topicKey] = array_merge($previous, [
            'last_failed_at' => date('c', $now),
            'last_failure' => $statuses[$topicKey]['detail'],
        ]);
    }
    ksort($statuses);
    $rules['topic_status'] = $statuses;

    $base = $layer === 'system' ? systemBase() : authorBase();
    if ($base === '') return false;
    $dir = $base . '/jurisdictions/' . $jKey;
    if (!is_dir($dir) && !@mkdir($dir, 0775, true)) return false;

    return saveRulesJson($jKey, $layer, $rules);
}

/**
 * Rough running-cost estimate for a long operation.
 *
 * Approximate by design: rates are operator-maintained in config and drift as provider
 * pricing changes, so this is a spend signal for deciding whether to keep going, never
 * a billing figure. Always presented to the user as approximate.
 *
 * Pass the model that produced the usage — tiers differ by an order of magnitude, and
 * an unrecognised model falls back to the most expensive tier rather than the cheapest.
 */
function estimateAiSpendUsd(int $inputTokens, int $outputTokens, int $webSearches, string $model = ''): float
{
    // One estimate for the whole app: the batch spending limit (AiSpendLedger) must cost calls exactly as reports do.
    return \HOAKit\AI\AiSpendLedger::estimateUsd($inputTokens, $outputTokens, $webSearches, $model);
}

/**
 * Whether this request belongs to a batch run that has reached its spending limit. Long loops check it beside their
 * Cancel checks, so they stop cleanly: a refused AI call recorded as an answer would read as "nothing found".
 */
function aiSpendLimitReached(): bool
{
    return \HOAKit\AI\AiSpendLedger::exhausted();
}

/**
 * Tokens a call used, from either shape of client result (tool calls report totals; plain calls carry the provider's usage).
 *
 * input_tokens is what the input COST, in ordinary input tokens: prompt-cache writes count 1.25x and reads 0.1x, because
 * the provider's own input_tokens leaves cached tokens out and a cost taken from it alone would undercount every call
 * that used the cache. The raw cache counts are kept beside it.
 */
function aiResultUsage(array $result): array
{
    $usage = (array)($result['response']['usage'] ?? []);
    $read = (int)($usage['cache_read_input_tokens'] ?? 0);
    $write = (int)($usage['cache_creation_input_tokens'] ?? 0);
    return [
        'input_tokens' => (int)($result['input_tokens'] ?? $usage['input_tokens'] ?? 0) + (int)round($write * 1.25 + $read * 0.1),
        'output_tokens' => (int)($result['output_tokens'] ?? $usage['output_tokens'] ?? 0),
        'cache_read_tokens' => $read,
        'cache_write_tokens' => $write,
    ];
}

function formatApproxSpend(float $usd): string
{
    return $usd < 0.01 ? 'under $0.01' : ('about $' . number_format($usd, 2));
}

function formatDuration(int $secs): string
{
    if ($secs < 60) return $secs . 's';
    if ($secs < 3600) return intdiv($secs, 60) . 'm ' . ($secs % 60) . 's';
    return intdiv($secs, 3600) . 'h ' . intdiv($secs % 3600, 60) . 'm';
}

/**
 * Whether a URL points at an uncodified session law, enrolled bill or slip law.
 *
 * The discovery prompt already asks for codified law only, and asking is not enough: a us/or
 * run returned ORS 94.580 cited to `.../lawsstatutes/2003orLaw0569ses.html`, a 2003 session
 * law, and it was admitted because the section string does appear on that page. Session laws
 * show the text as enacted in one year, so they neither reflect later amendments nor stop
 * verifying — the check passes forever while the law moves on beneath it.
 *
 * Deliberately narrow. Oregon publishes CODIFIED statute under /bills_laws/ors/ too, so
 * anything matching on 'bills_laws' alone would reject the correct pages along with the wrong
 * ones.
 */
function sourceDiscoveryIsUncodifiedLawUrl(string $url): bool
{
    $patterns = [
        // No \b before orLaw: the real URL reads 2003orLaw0569ses.html and digit-to-letter
        // is not a word boundary, so an anchored pattern silently matches nothing.
        '~orlaw\d+~i',              // Oregon session law file name
        '~/lawsstatutes/~i',        // Oregon session law archive; codified ORS is /bills_laws/ors/
        '~/bills?/~i',              // note: does NOT match Oregon's /bills_laws/ path segment
        '~\benrolled\b~i',
        '~session[-_]?laws?~i',
        '~slip[-_]?law~i',
        '~bill[-_]?text~i',
        '~\bchaptered\b~i',
    ];
    foreach ($patterns as $pattern) {
        if (preg_match($pattern, $url)) return true;
    }
    return false;
}

/**
 * One topic, end to end: search, then fetch and section-test each returned page until
 * one proves out. Returns a structured outcome (never throws) so a batch run can
 * aggregate results across jurisdictions without special-casing failures.
 *
 * `reason_code` is the machine-readable outcome used for run reporting:
 *   admitted             a page proved to contain the cited section
 *   search_failed        the search call itself failed
 *   unreadable_response  the model's reply could not be parsed
 *   no_authority_found   the model reports no governing authority exists
 *   topic_not_governed   authority exists nearby but this jurisdiction imposes no such duty
 *   no_verifiable_page   a citation was proposed but no candidate page proved it
 *   citation_set_aside   the only citation proposed had already been set aside here
 *   regime_unverified    a regime was requested but its registry entry is not ratified
 *
 * Passing a `$regime` from the registry restricts the search to one act. Without it the
 * search is unqualified, which in a parallel-regime state silently returns whichever act the
 * model favours: measured on us/or, the unqualified leg returned ORS ch. 94 for 3 topics of 3,
 * presenting planned-community law as the state's answer for condominium associations too.
 */
function discoverSourceForTopic($client, array $jurisdiction, array $topic, string $jKey, string $layer, array $rules, array $regime = []): array
{
    $policy = sourceDiscoveryPolicy();
    $topicKey = (string)($topic['topic_key'] ?? '');
    $domains = jurisdictionSearchDomains($jKey, $rules);
    $regimeKey = trim((string)($regime['key'] ?? ''));

    $base = [
        'jurisdiction' => $jKey,
        'topic_key' => $topicKey,
        'regime' => $regimeKey,
        'candidates_tried' => [],
        'search_requests' => 0,
        'input_tokens' => 0,
        'output_tokens' => 0,
    ];

    if ($regimeKey !== '') {
        // Required here rather than at the top of the file: regime_registry.php requires
        // legal_maint.php, so a top-level include would be circular. Only a qualified run
        // needs it, and a caller cannot reach this branch without asking for a regime.
        require_once __DIR__ . '/regime_registry.php';

        // The qualifier reaches the model verbatim, so an unratified act name would produce
        // confidently wrong law rather than a visible error.
        $entry = loadRegimeRegistry()[$jKey] ?? [];
        if (empty($entry['verified'])) {
            return $base + ['status' => 'blocked', 'reason_code' => 'regime_unverified', 'reasons' => ['regime ' . $regimeKey . ' is declared for ' . $jKey . ' but the registry entry is not ratified']];
        }
        $qualifier = trim((string)($regime['qualifier'] ?? ''));
        if ($qualifier !== '') {
            // Rides on the description because that is what reaches both the search-query
            // builder and the prompt's topic_description, so the whole pipeline is qualified
            // rather than only the final answer step.
            $topic['description'] = trim(trim((string)($topic['description'] ?? '')) . ' ' . $qualifier);
        }
    }

    $topic['set_aside_citations'] = sourceDiscoverySetAsideForTopic($jKey, $layer, $topicKey);
    $search = runRetrievalSourceSearch($client, $jurisdiction, $topic, $domains, jurisdictionAuthorityPreference($jKey, $rules));
    $base['query'] = (string)($search['query'] ?? '');
    $base['search_requests'] = (int)($search['search_requests'] ?? 0);
    $base['search_queries'] = (array)($search['search_queries'] ?? []);
    $base['legs'] = (int)($search['legs'] ?? 0);
    $base['model'] = (string)($search['model'] ?? '');
    $base['input_tokens'] = (int)($search['input_tokens'] ?? 0);
    $base['output_tokens'] = (int)($search['output_tokens'] ?? 0);

    if (!empty($search['error'])) {
        return $base + ['status' => 'blocked', 'reason_code' => 'search_failed', 'reasons' => [(string)$search['error']]];
    }
    if (!empty($search['parse_error']) && empty($search['proposal'])) {
        return $base + ['status' => 'blocked', 'reason_code' => 'unreadable_response', 'reasons' => [(string)$search['parse_error']]];
    }

    $proposal = (array)($search['proposal'] ?? []);
    $claimedCitation = trim((string)($proposal['citation'] ?? ''));
    $governsTopic = (string)($proposal['governs_topic'] ?? '');

    if (($proposal['source_found'] ?? '') === 'no' || $claimedCitation === '') {
        return $base + [
            'status' => 'no_authority_found',
            'reason_code' => 'no_authority_found',
            'fallback_recommendation' => (string)($proposal['fallback_recommendation'] ?? ''),
            'reasons' => [(string)($proposal['notes'] ?? 'No governing authority identified for this topic.')],
        ];
    }

    // A model will name the closest related provision with high confidence while its own
    // notes say the jurisdiction imposes no such duty at all — Fla. Stat. ch. 720 has no
    // reserve-study mandate, that being ch. 718 and condominiums only, yet 720.303(6) came
    // back at confidence 0.85-0.92 on every profile tested. Confidence cannot catch this
    // because it grades whether the CITATION is right, not whether the DUTY exists, so the
    // model is asked that question directly. The finding is recorded rather than discarded:
    // "this jurisdiction imposes no such requirement" is itself useful to a board, and
    // recording it stops the topic being re-searched at cost on every future sweep.
    if ($governsTopic === 'no') {
        return $base + [
            'status' => 'no_authority_found',
            'reason_code' => 'topic_not_governed',
            'citation' => $claimedCitation,
            'governs_topic' => $governsTopic,
            'fallback_recommendation' => (string)($proposal['fallback_recommendation'] ?? ''),
            'reasons' => [
                trim((string)($proposal['notes'] ?? '')) !== ''
                    ? (string)$proposal['notes']
                    : 'This jurisdiction imposes no requirement of this kind. The citation recorded above is the closest related provision, not the governing authority for this topic.',
            ],
        ];
    }

    $tried = 0;
    $sectionDisplayed = false;
    $setAsideRefused = false;
    $candidates = (array)($search['candidates'] ?? []);
    $authorityPreference = jurisdictionAuthorityPreference($jKey, $rules);
    $base['authority_preference'] = $authorityPreference;

    if ($authorityPreference === 'secondary_only') {
        $candidates = array_values(array_filter($candidates, static function (array $candidate): bool {
            $host = (string)(parse_url((string)$candidate['url'], PHP_URL_HOST) ?: '');
            return !sourceDiscoveryIsLikelyOfficialHost($host);
        }));

        if (empty($candidates)) {
            return $base + [
                'status' => 'no_authority_found',
                'reason_code' => 'no_secondary_candidate',
                'citation' => $claimedCitation,
                'reasons' => ['This jurisdiction is set to use non-official sources, but the search returned no non-official page for the cited section.'],
            ];
        }
    }

    // Ordering can only prefer an official page the search actually returned. Where the
    // publisher's URL is derivable from the citation, try it ahead of everything else so a
    // mirror cannot win simply by being the only result.
    if ($authorityPreference !== 'secondary_only') {
        $officialUrl = sourceOfficialUrlForCitation($jKey, $claimedCitation);
        if ($officialUrl !== '') {
            $already = false;
            foreach ($candidates as $candidate) {
                if (strcasecmp(trim((string)($candidate['url'] ?? '')), $officialUrl) === 0) {
                    $already = true;
                    break;
                }
            }
            if (!$already) {
                array_unshift($candidates, ['url' => $officialUrl, 'origin' => 'official_pattern']);
            }
        }
    }

    for ($candidateIndex = 0; $candidateIndex < count($candidates); $candidateIndex++) {
        $candidate = $candidates[$candidateIndex];
        if ($tried >= (int)$policy['max_candidates_per_topic']) break;
        // Only the stable address is tried; if it fails, the next candidate is, rather than
        // storing a session-bound link that works today and expires later.
        $url = sourceUrlStripSessionToken((string)$candidate['url']);

        // Candidates are already ordered official-host-first, so an official source
        // always gets tried before a commercial one. A commercial publisher (Justia,
        // Cornell LII and the like) is accepted only when no official page proves out,
        // and is recorded as 'secondary' so the tier is visible downstream rather than
        // silently equivalent to the statute site.
        $host = (string)(parse_url($url, PHP_URL_HOST) ?: '');
        $authorityTier = sourceDiscoveryIsLikelyOfficialHost($host) ? 'official' : 'secondary';

        if (!empty($policy['require_https_url']) && stripos($url, 'https://') !== 0) {
            $base['candidates_tried'][] = [
                'url' => $url,
                'origin' => (string)$candidate['origin'],
                'passed' => false,
                'reason' => 'Source address is not secure (HTTPS required).',
            ];
            continue;
        }

        if (sourceDiscoveryIsUncodifiedLawUrl($url)) {
            $base['candidates_tried'][] = [
                'url' => $url,
                'origin' => (string)$candidate['origin'],
                'passed' => false,
                'reason' => 'Page is a session law, enrolled bill or slip law rather than codified law in force.',
            ];
            continue;
        }

        $tried++;
        $check = verifyCandidateContainsSection($url, $claimedCitation);
        $base['candidates_tried'][] = [
            'url' => $url,
            'origin' => (string)$candidate['origin'],
            'authority_tier' => $authorityTier,
            'passed' => !empty($check['contains']),
            'reason' => (string)($check['reason'] ?? ''),
        ];

        if (empty($check['contains'])) {
            // A chapter index can be the only reachable page. Use it as a locator for the
            // section page, but never admit the index itself: the linked page must pass the
            // same deterministic containment test below.
            if (str_contains((string)($check['reason'] ?? ''), 'table of contents')) {
                $sectionTokens = extractCitedSectionTokens($claimedCitation);
                if (count($sectionTokens) === 1) {
                    $tocLinks = sourceDiscoveryTocSectionLinks($url, (string)$sectionTokens[0]);
                    foreach (array_reverse($tocLinks) as $tocLink) {
                        array_splice($candidates, $candidateIndex + 1, 0, [[
                            'url' => $tocLink,
                            'origin' => 'toc_section_link',
                        ]]);
                    }
                }
            }
            continue;
        }
        $sectionDisplayed = true;

        // A citation this jurisdiction already rejected is not re-admitted. Rejection makes
        // the subject look uncovered, so without this the next search proposes the same
        // citation, admits it, screens it, and rejects it again on a loop. The exception is a
        // rejection for "page did not show the section": a page shown to display it now is
        // exactly what reverses that, and admission below restores the record rather than
        // duplicating it (us/ak § 34.08.190 was rejected during the akleg.gov outage).
        $rejectedKey = strtolower(preg_replace('/[^a-z0-9]+/i', '', $claimedCitation));
        $candidateIdentity = sourceDuplicateGroupKey(['citation' => $claimedCitation, 'url' => $url]);
        // Also by identity: a reworded citation of the same section on the same page would otherwise
        // slip past. Not when a record in use shares it (a split's piece), since the admission merges there.
        $identityRejected = false;
        $identityInUse = false;
        foreach ((array)(loadRulesJson($jKey, $layer)['sources'] ?? []) as $existing) {
            if (!is_array($existing) || !hash_equals($candidateIdentity, sourceDuplicateGroupKey($existing))) continue;
            if ((string)($existing['admission_status'] ?? '') !== 'rejected') {
                $identityInUse = true;
            } elseif ((string)($existing['admission_rejected_by'] ?? '') !== 'auto_exhausted') {
                $identityRejected = true;
            }
        }
        if (($identityRejected && !$identityInUse) || ($rejectedKey !== '' && isset(sourceDiscoveryRejectedCitations($jKey, $layer, false)[$rejectedKey]))) {
            $base['candidates_tried'][count($base['candidates_tried']) - 1]['passed'] = false;
            $base['candidates_tried'][count($base['candidates_tried']) - 1]['reason'] =
                'This citation was already set aside for this jurisdiction, so it was not accepted again.';
            $setAsideRefused = true;
            continue;
        }

        // Containment passes when ANY cited section is on the page, which is how citations
        // naming sections that do not exist were admitted (us/nc 47F-4-109 and 47F-3-107.2).
        $claimedPrimary = sourceExtractPrimarySectionToken($claimedCitation);
        $primaryMissing = false;
        foreach (extractCitedSectionTokens($claimedCitation) as $claimedToken) {
            if (!in_array(sourceCitedSectionExistence($jKey, (string)$claimedToken, $claimedCitation), ['absent', 'repealed'], true)) continue;
            if (strcasecmp((string)$claimedToken, $claimedPrimary) === 0) {
                $primaryMissing = true;
                break;
            }
            $claimedCitation = sourceCitationWithoutSection($claimedCitation, (string)$claimedToken);
        }
        if ($primaryMissing) {
            $base['candidates_tried'][count($base['candidates_tried']) - 1]['passed'] = false;
            $base['candidates_tried'][count($base['candidates_tried']) - 1]['reason'] =
                'The section this citation is chiefly about is not in the official code, according to its official chapter index.';
            continue;
        }

        // Containment proves the section is ON the page, not that it ADDRESSES this topic.
        // The excerpt is already in hand from that fetch, so one small call replaces the
        // model's unread self-report (governs_topic) with a reading of the real text.
        // A mismatch flags for review rather than rejecting: this catches clear errors,
        // it is not a second hard gate.
        $topicMatch = ['matches' => 'skipped', 'reason' => ''];
        if (!empty($policy['verify_topic_match']) && trim((string)($check['excerpt'] ?? '')) !== '') {
            $topicMatch = verifyFetchedContentMatchesTopic($client, $topic, $claimedCitation, (string)$check['excerpt']);
        }
        $topicMismatch = ((string)($topicMatch['matches'] ?? '') === 'no');

        $isPartial = ($governsTopic === 'partial');
        $coverage = ($isPartial || $topicMismatch) ? 'partial' : 'full';
        // Must name the tier actually fetched: a record claiming "official page" while its own
        // verification block says secondary defeats the review it exists to support.
        $reasons = [$authorityTier === 'official'
            ? 'Cited section located on the retrieved official page.'
            : 'No official page could be retrieved for this citation; the cited section was located on a secondary publisher of the statute (' . $host . '), which is admitted as a fallback and can be upgraded when an official page becomes reachable.'];
        if ($isPartial) {
            $reasons[] = 'Model reports this provision covers only part of the topic, so it is admitted but flagged for review rather than treated as complete.';
        }
        if ($topicMismatch) {
            $reasons[] = 'The section text on the page does not appear to address this topic'
                . (trim((string)($topicMatch['reason'] ?? '')) !== '' ? (': ' . trim((string)$topicMatch['reason'])) : '.');
        }
        $assessment = [
            'citation' => $claimedCitation,
            'url' => $url,
            'confidence' => (float)($proposal['confidence'] ?? 0),
            'coverage' => $coverage,
            'reasons' => $reasons,
        ];
        $verification = $check + [
            'url' => $url,
            'citation_claimed' => $claimedCitation,
            'authority_tier' => $authorityTier,
            'page_age' => (string)($search['page_ages'][$url] ?? ''),
            'topic_match' => (string)($topicMatch['matches'] ?? ''),
            'topic_match_reason' => (string)($topicMatch['reason'] ?? ''),
        ];

        $write = addAdmittedDiscoveredSource($jKey, $layer, $proposal, $assessment, $topicKey, $verification, $regimeKey, (array)($base['candidates_tried'] ?? []));
        if (empty($write['ok'])) {
            return $base + ['status' => 'blocked', 'reason_code' => 'write_failed', 'reasons' => [(string)($write['error'] ?? 'Unable to save source.')]];
        }

        // A citation bundling several acts is split on arrival, so a search cannot store one again.
        require_once __DIR__ . '/source_split.php';
        if (sourceSplitPieces($jKey, $claimedCitation)) {
            $identity = sourceDuplicateGroupKey(['citation' => $claimedCitation, 'url' => $url]);
            foreach ((array)(loadRulesJson($jKey, $layer)['sources'] ?? []) as $storedIndex => $stored) {
                if (!is_array($stored) || !hash_equals($identity, sourceDuplicateGroupKey($stored))) continue;
                $split = sourceSplitBundledSource($client, $jKey, $layer, (int)$storedIndex, true);
                if (!empty($split['split']) && !$split['added']) {
                    return $base + [
                        'status' => 'no_authority_found',
                        'reason_code' => 'no_relevant_section',
                        'citation' => $claimedCitation,
                        'reasons' => ['The citation found bundled several acts, and none of its sections, read on its own page, addresses this subject.']
                    ];
                }
                if (!empty($split['split'])) $claimedCitation = implode('; ', $split['added']);
                break;
            }
        }

        // The same provision in a sibling act with parallel numbering (68 Pa.C.S. § 3303 and § 5303) is admitted with it.
        require_once __DIR__ . '/section_parallels.php';
        $parallels = $client !== null ? sectionParallelSweep($client, $jKey, $layer, [$topicKey]) : ['admitted' => []];

        return $base + [
            'status' => 'admitted',
            'reason_code' => 'admitted',
            'citation' => $claimedCitation,
            'url' => $url,
            'authority_tier' => $authorityTier,
            'confidence' => (float)($proposal['confidence'] ?? 0),
            'governs_topic' => $governsTopic,
            'topic_match' => (string)($topicMatch['matches'] ?? ''),
            'coverage' => $coverage,
            'sections_observed' => (array)$check['found_sections'],
            'content_hash' => (string)($check['content_hash'] ?? ''),
            'notes' => (string)($proposal['notes'] ?? ''),
            'reasons' => $topicMismatch ? array_slice($reasons, -1) : [],
            'parallels_admitted' => array_column($parallels['admitted'], 'citation'),
        ];
    }

    // A page did display the section, so the site is reachable: saying none did misleads, and
    // would spend this state's one publisher probe on a problem it does not have.
    if ($setAsideRefused) {
        return $base + [
            'status' => 'no_authority_found',
            'reason_code' => 'citation_set_aside',
            'citation' => $claimedCitation,
            'fallback_recommendation' => (string)($proposal['fallback_recommendation'] ?? ''),
            'reasons' => ['The search proposed ' . $claimedCitation . ', which was set aside earlier for this jurisdiction, so it was not accepted again. No other section was proposed.'],
        ];
    }

    // A citation with no page to prove it is exactly the class that used to reach a
    // reviewer as "needs review"; it is rejected here instead.
    //
    // Before giving up on the state as a whole, spend one search finding out whether ANY
    // publisher carries this code. Capped at one attempt per jurisdiction, recorded either
    // way, so the question costs a single search however many topics go on to fail.
    $probeNote = [];
    if (!$sectionDisplayed && sourceDiscoveryPublisherProbeAllowed($jKey, $rules)) {
        $probe = sourceDiscoveryProbePublisherGate($client, $jKey, $layer, $jurisdiction, $topic, $claimedCitation);
        sourceDiscoveryRecordPublisherProbe($jKey, $layer, $probe);
        $probeNote = [!empty($probe['ok'])
            ? 'This state\'s official site could not be verified. ' . (string)$probe['host']
            . ' was found to carry the code and has been recorded, so searching again will use it.'
            : 'No code publisher carrying this state\'s code could be found either, so this was recorded and will not be retried.'];
    }

    return $base + [
        'status' => 'no_authority_found',
        'reason_code' => 'no_verifiable_page',
        'citation' => $claimedCitation,
        'fallback_recommendation' => (string)($proposal['fallback_recommendation'] ?? ''),
        'reasons' => array_merge(
            ['A citation was proposed but no retrieved page displayed that section, so it could not be verified.'],
            $probeNote
        ),
    ];
}
/**
 * One search, per jurisdiction, to find a publisher that reproduces this state's code when
 * the official site cannot be verified.
 *
 * Constructing a mirror URL does not work and the guessing was measured rather than assumed:
 * 7 hand-built candidates across us/ga and us/sc on 2026-09-22 produced 0 hits. public.law
 * does not exist for every state, and where it does the slug grammar differs per state. So
 * this asks the search engine to find the page instead of inventing its address.
 *
 * Deliberately NOT domain-restricted: restricting to a guessed domain reproduces the same
 * error one layer up. The gated prompt asks for a code publisher and forbids commentary, and
 * every candidate still has to display the cited section.
 *
 * The outcome is recorded either way. A success writes the gate this state needs, which is
 * the diagnosis an operator previously had to make by hand for Colorado and Texas. A failure
 * is recorded as settled so no later run pays for the same question twice.
 */
function sourceDiscoveryProbePublisherGate($client, string $jKey, string $layer, array $jurisdiction, array $topic, string $citation): array
{
    $search = runRetrievalSourceSearch($client, $jurisdiction, $topic, [], 'secondary_only');
    if (!empty($search['error'])) {
        return ['ok' => false, 'reason' => 'Search failed: ' . (string)$search['error'], 'host' => ''];
    }

    $timeout = sourceValidationPolicy()['fetch_timeout_secs'];
    $probeCitation = trim((string)($search['proposal']['citation'] ?? '')) ?: $citation;
    $budget = (int)sourceDiscoveryPolicy()['max_candidates_per_topic'];
    $tried = 0;

    foreach ((array)($search['candidates'] ?? []) as $candidate) {
        if ($tried >= $budget) break;
        $url = trim((string)($candidate['url'] ?? ''));
        $host = strtolower((string)(parse_url($url, PHP_URL_HOST) ?: ''));
        if ($url === '' || $host === '') continue;
        // An official host proving out here would mean the wall was never the problem.
        if (sourceDiscoveryIsLikelyOfficialHost($host)) continue;
        if (sourceDiscoveryIsUncodifiedLawUrl($url)) continue;

        $tried++;
        $check = verifyCandidateContainsSection($url, $probeCitation, $timeout);
        if (empty($check['contains'])) continue;

        return ['ok' => true, 'host' => $host, 'url' => $url, 'citation' => $probeCitation, 'reason' => ''];
    }

    return [
        'ok' => false,
        'host' => '',
        'reason' => $tried === 0
            ? 'The search returned no code-publisher page to test.'
            : 'No code publisher displayed the cited section (' . $tried . ' tried).',
    ];
}

/** Whether this jurisdiction still has a publisher probe owing. */
function sourceDiscoveryPublisherProbeAllowed(string $jKey, array $rules): bool
{
    if (empty(sourceDiscoveryPolicy()['publisher_fallback_enabled'])) return false;
    if (jurisdictionAuthorityPreference($jKey, $rules) === 'secondary_only') return false;

    // Settled either way: a recorded gate needs no probe, and a recorded failure must not be
    // paid for again on every future run.
    return trim((string)($rules['source_discovery']['publisher_probe']['attempted_on'] ?? '')) === '';
}

/** Records the probe outcome, and the gate itself when one was found. */
function sourceDiscoveryRecordPublisherProbe(string $jKey, string $layer, array $result): bool
{
    $base = $layer === 'system' ? systemBase() : authorBase();
    if ($base === '') return false;
    $path = $base . '/jurisdictions/' . $jKey . '/rules.json';

    $rules = loadRulesJson($jKey, $layer);
    $discovery = is_array($rules['source_discovery'] ?? null) ? $rules['source_discovery'] : [];

    $discovery['publisher_probe'] = [
        'attempted_on' => date('Y-m-d'),
        'found' => !empty($result['ok']),
        'host' => (string)($result['host'] ?? ''),
        'reason' => (string)($result['reason'] ?? ''),
    ];

    if (!empty($result['ok'])) {
        $discovery['authority_preference'] = 'secondary_only';
        $discovery['search_domains'] = [(string)$result['host']];
        $discovery['reason'] = 'The official site could not be verified for this state. '
            . (string)$result['host'] . ' displayed the cited section and was recorded automatically.';
        $discovery['recorded_on'] = date('Y-m-d');
        $discovery['learned'] = true;
    }

    $rules['source_discovery'] = $discovery;
    return saveRulesJson($jKey, $layer, $rules);
}

/** Official sources reading correctly that prove a state's official site is readable after all. */
const LEARNED_GATE_LIFT_MIN_OFFICIAL_OK = 2;

/**
 * Lifts a LEARNED "secondary only" gate once the state's official site proves readable: at least two active sources
 * on official hosts screen ok. The gate was learned from one failed attempt (ten states on 2026-09-29/30) and nothing
 * revisited it, so the official upgrade stayed blocked and every search was confined to one law-firm or publisher
 * site — District of Columbia's searched only a firm whose Condominium Act PDFs then went dead (2026-10-12), while
 * code.dccouncil.gov read fine. The publisher is kept as a fallback; a gate a person set (no `learned`) is never
 * touched. Free. Returns the reason when it lifted the gate, else ''.
 */
function sourceDiscoveryRevisitLearnedGate(string $jKey, string $layer, bool $dryRun = false): string
{
    $rules = loadRulesJson($jKey, $layer);
    $discovery = is_array($rules['source_discovery'] ?? null) ? $rules['source_discovery'] : [];
    if (jurisdictionAuthorityPreference($jKey, $rules) !== 'secondary_only' || empty($discovery['learned'])) return '';

    $officialOk = [];
    foreach ((array)($rules['sources'] ?? []) as $s) {
        if (!is_array($s) || (string)($s['admission_status'] ?? '') === 'rejected' || (string)($s['link_status'] ?? '') !== 'ok') continue;
        $host = strtolower((string)(parse_url(trim((string)(explode('|', (string)($s['url'] ?? ''))[0] ?? '')), PHP_URL_HOST) ?: ''));
        if ($host !== '' && sourceDiscoveryIsLikelyOfficialHost($host)) $officialOk[$host] = ($officialOk[$host] ?? 0) + 1;
    }
    $count = array_sum($officialOk);
    if ($count < LEARNED_GATE_LIFT_MIN_OFFICIAL_OK) return '';

    $reason = $count . ' source(s) on the official site (' . implode(', ', array_keys($officialOk)) . ') read correctly, so it can be read by software after all.';
    if ($dryRun) return $reason;
    $lifted = updateRulesJson($jKey, $layer, static function (array &$rules) use ($reason) {
        $d = (array)($rules['source_discovery'] ?? []);
        if (($d['authority_preference'] ?? '') !== 'secondary_only' || empty($d['learned'])) return false;
        $d['publisher_fallback'] = ['hosts' => array_values((array)($d['search_domains'] ?? [])), 'recorded_on' => (string)($d['recorded_on'] ?? '')];
        $d['gate_lifted'] = ['on' => date('Y-m-d'), 'reason' => $reason, 'previous_reason' => (string)($d['reason'] ?? '')];
        $d['authority_preference'] = 'official_first';
        unset($d['search_domains']);
        $d['reason'] = 'Official pages first. ' . $reason;
        $rules['source_discovery'] = $d;
        return true;
    });
    if (!$lifted) return '';
    if (!str_starts_with($jKey, 'test/')) appendAuditLog('learnedGateLifted', ['jurisdiction' => $jKey, 'layer' => $layer, 'reason' => $reason]);
    return $reason;
}

function sourceDiscoveryTopicDefinitions(array $requestedTopicKeys = []): array
{
    $requested = [];
    foreach ($requestedTopicKeys as $topicKey) {
        $normalized = normalizeSourceTopicKey((string)$topicKey);
        if ($normalized !== '') $requested[$normalized] = true;
    }

    $manifest = loadManifest();
    $categories = is_array($manifest['topic_categories'] ?? null) ? $manifest['topic_categories'] : [];
    $topics = [];
    foreach ($categories as $category => $categoryData) {
        $topicKeys = is_array($categoryData['topic_keys'] ?? null) ? $categoryData['topic_keys'] : [];
        foreach ($topicKeys as $subKey => $description) {
            $topicKey = normalizeSourceTopicKey((string)$category . '/' . (string)$subKey);
            if ($topicKey === '' || (!empty($requested) && !isset($requested[$topicKey]))) continue;
            $topics[] = [
                'topic_key' => $topicKey,
                'description' => topicDescriptionWithFallback($topicKey, (string)$description),
                'category_description' => trim((string)($categoryData['description'] ?? '')),
            ];
        }
    }

    return $topics;
}

function sourceDiscoveryParseProposal(string $text): array
{
    $decoded = aiExtractJsonObject($text);
    if (!is_array($decoded)) {
        return ['error' => 'AI response did not include a readable source proposal.'];
    }

    $found = strtolower(trim((string)($decoded['source_found'] ?? $decoded['found'] ?? '')));
    if ($found === '' && (!empty($decoded['source_citation']) || !empty($decoded['citation']) || !empty($decoded['source_url']) || !empty($decoded['url']))) {
        $found = 'yes';
    }
    if (!in_array($found, ['yes', 'no', 'uncertain'], true)) {
        return ['error' => 'AI response did not identify whether a source was found.'];
    }

    return [
        'source_found' => $found,
        'citation' => normalizeSourceCitation((string)($decoded['source_citation'] ?? $decoded['citation'] ?? '')),
        'url' => normalizeSourceUrlList((string)($decoded['source_url'] ?? $decoded['url'] ?? '')),
        // Other pages showing the same section. Ranking cannot prefer an official page that
        // was never offered, so these are added to the candidate pool.
        'alternate_urls' => array_values(array_filter(array_map(
            static fn($u) => trim((string)$u),
            (array)($decoded['alternate_urls'] ?? [])
        ), static fn(string $u) => $u !== '' && filter_var($u, FILTER_VALIDATE_URL) !== false)),
        'notes' => trim((string)($decoded['source_notes'] ?? $decoded['notes'] ?? '')),
        'confidence' => max(0.0, min(1.0, (float)($decoded['confidence'] ?? 0))),
        'fallback_recommendation' => trim((string)($decoded['fallback_recommendation'] ?? '')),
        // Retrieval-grounded search only: the section number as printed on the page.
        'section_number' => trim((string)($decoded['section_number'] ?? '')),
        // Whether the jurisdiction imposes the duty at all, as opposed to whether the
        // citation is correct. A model will report the closest related provision with high
        // confidence while its own notes say the duty does not exist for this association
        // type, so confidence alone cannot catch that case. Captured for measurement only —
        // nothing gates on it yet.
        'governs_topic' => strtolower(trim((string)($decoded['governs_topic'] ?? ''))),
    ];
}

function sourceDiscoveryPrompt(array $jurisdiction, array $topic): array
{
    $system = implode("\n", [
        'You identify official legal authority for a homeowners association governance topic.',
        'Return one compact JSON object only. Do not include markdown fences, analysis, citations outside JSON, or any other text.',
        'Never invent citations, section numbers, URLs, or legal requirements.',
        'Prefer statutes, regulations, court opinions, and official government guidance over commentary.',
        'If you cannot identify a reliable source, set source_found to "no" and leave citation and URL empty.',
        'confidence must be a number from 0 to 1. Use exactly these keys: source_found, source_citation, source_url, source_notes, confidence, fallback_recommendation.',
        'Example: {"source_found":"yes","source_citation":"Nev. Rev. Stat. § 116.31031","source_url":"https://example.gov/statute","source_notes":"Short applicability note.","confidence":0.85,"fallback_recommendation":"use_local"}',
    ]);
    $request = [
        'jurisdiction_key' => (string)($jurisdiction['key'] ?? ''),
        'jurisdiction_name' => (string)($jurisdiction['label'] ?? ''),
        'topic_key' => (string)($topic['topic_key'] ?? ''),
        'topic_description' => (string)($topic['description'] ?? ''),
        'category_description' => (string)($topic['category_description'] ?? ''),
        'output_shape' => [
            'source_found' => 'yes, no, or uncertain',
            'source_citation' => 'citation text or empty',
            'source_url' => 'official HTTPS web address or empty',
            'source_notes' => 'short reason this authority applies',
            'confidence' => 'number from 0 to 1',
            'fallback_recommendation' => 'use_local, use_us_default, use_country_default, use_global_default, or manual_review_required',
        ],
    ];

    return [$system, json_encode($request, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)];
}

function sourceDiscoveryRetryPrompt(string $userPrompt): string
{
    return $userPrompt . "\n\nYour prior response could not be read. Return only this one-line JSON object, using every key exactly as shown: " .
        '{"source_found":"yes|no|uncertain","source_citation":"","source_url":"","source_notes":"","confidence":0.0,"fallback_recommendation":"manual_review_required"}';
}

// Training-knowledge citations can go stale (statute renumbering, site redesigns, moved
// pages) well before confidence reflects it, so a URL that fails the automated
// reachability check deserves one explicit follow-up asking for a CURRENT source before
// the candidate is kept (in perpetual needs_review limbo) or discarded.
function sourceDiscoveryUrlCorrectionPrompt(array $jurisdiction, array $topic, string $citation, string $badUrl): array
{
    $system = implode("\n", [
        'You identify official legal authority for a homeowners association governance topic.',
        'A previously proposed source for this exact topic had a web address that could not be reached — it may be outdated, moved, or the statute may have been renumbered.',
        'Return one compact JSON object only. Do not include markdown fences, analysis, citations outside JSON, or any other text.',
        'Never invent citations, section numbers, URLs, or legal requirements.',
        'Try to identify the CURRENT official citation and web address for this same legal topic. Correct the citation itself if it appears to have been renumbered or superseded, not just the web address.',
        'If you cannot confirm a current, reachable official source, set source_found to "no" and leave citation and URL empty — do not repeat a URL you are not confident is currently live.',
        'confidence must be a number from 0 to 1. Use exactly these keys: source_found, source_citation, source_url, source_notes, confidence, fallback_recommendation.',
        'Example: {"source_found":"yes","source_citation":"Nev. Rev. Stat. § 116.31031","source_url":"https://example.gov/statute","source_notes":"Short applicability note.","confidence":0.85,"fallback_recommendation":"use_local"}',
    ]);
    $request = [
        'jurisdiction_key' => (string)($jurisdiction['key'] ?? ''),
        'jurisdiction_name' => (string)($jurisdiction['label'] ?? ''),
        'topic_key' => (string)($topic['topic_key'] ?? ''),
        'topic_description' => (string)($topic['description'] ?? ''),
        'category_description' => (string)($topic['category_description'] ?? ''),
        'previously_proposed_citation' => $citation,
        'unreachable_url' => $badUrl,
        'output_shape' => [
            'source_found' => 'yes, no, or uncertain',
            'source_citation' => 'current citation text or empty',
            'source_url' => 'official HTTPS web address you are confident is currently live, or empty',
            'source_notes' => 'short reason this authority applies, noting any renumbering',
            'confidence' => 'number from 0 to 1',
            'fallback_recommendation' => 'use_local, use_us_default, use_country_default, use_global_default, or manual_review_required',
        ],
    ];

    return [$system, json_encode($request, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)];
}

/**
 * Verified section text lives outside rules.json: a full excerpt runs to several KB
 * per source, which would bloat a file that is read constantly and reviewed by hand.
 * rules.json keeps the hash and a short opening snippet; the full text is retrievable
 * here by hash for synthesis grounding and for the annual change-detection diff.
 */
function sourceEvidencePath(string $jKey, string $layer, string $contentHash): string
{
    $base = $layer === 'system' ? systemBase() : authorBase();
    $hash = preg_replace('/[^a-f0-9]/i', '', $contentHash);
    if ($base === '' || $hash === '') return '';

    $dir = $base . '/cache/source_evidence/' . preg_replace('/[^a-z0-9_\-]/', '_', strtolower($jKey));
    if (!is_dir($dir) && !@mkdir($dir, 0775, true)) return '';

    return $dir . '/' . $hash . '.txt';
}

function storeSourceEvidence(string $jKey, string $layer, string $contentHash, string $excerpt): bool
{
    $path = sourceEvidencePath($jKey, $layer, $contentHash);
    if ($path === '' || $excerpt === '') return false;

    return @file_put_contents($path, $excerpt) !== false;
}

function loadSourceEvidence(string $jKey, string $layer, string $contentHash): string
{
    $path = sourceEvidencePath($jKey, $layer, $contentHash);
    return ($path !== '' && is_file($path)) ? (string)@file_get_contents($path) : '';
}

/**
 * Compares a passage kept as proof against the same passage read today.
 *
 * Hashes alone are too sensitive to be an alert: legislature sites reflow whitespace and
 * rotate boilerplate constantly, so a differing hash usually means nothing changed in the
 * law. The texts are compared as normalized words, and a difference under the configured
 * threshold is reported as cosmetic so the baseline can be refreshed without telling anyone
 * the statute moved.
 *
 * @return array{changed:bool,cosmetic:bool,words_added:int,words_removed:int,comparable:bool}
 */
function compareSourceEvidenceText(string $storedExcerpt, string $currentExcerpt): array
{
    $result = ['changed' => false, 'cosmetic' => false, 'words_added' => 0, 'words_removed' => 0, 'comparable' => false];

    $words = static function (string $text): array {
        $text = mb_strtolower(trim((string)preg_replace('/\s+/u', ' ', $text)));
        return array_values(array_filter(preg_split('/[^\p{L}\p{N}§\-\.]+/u', $text) ?: []));
    };

    $stored = $words($storedExcerpt);
    $current = $words($currentExcerpt);
    if (!$stored || !$current) return $result;

    $result['comparable'] = true;
    if ($stored === $current) return $result;
    // The same characters with spaces in other places ("directors.A. A director" read as plain text, "directors. A. A
    // director" read as block text) split into different words, but nothing in the law differs.
    if (implode('', $stored) === implode('', $current)) {
        $result['changed'] = true;
        $result['cosmetic'] = true;
        return $result;
    }

    // Multiset difference, not array_diff: a word repeated a different number of times is a
    // real edit, and array_diff would report nothing because the value still appears.
    $tally = static function (array $list): array {
        $counts = [];
        foreach ($list as $w) $counts[$w] = ($counts[$w] ?? 0) + 1;
        return $counts;
    };
    $a = $tally($stored);
    $b = $tally($current);
    foreach ($b as $w => $n) $result['words_added'] += max(0, $n - ($a[$w] ?? 0));
    foreach ($a as $w => $n) $result['words_removed'] += max(0, $n - ($b[$w] ?? 0));

    $delta = $result['words_added'] + $result['words_removed'];
    if ($delta === 0) return $result;

    $result['changed'] = true;
    $result['cosmetic'] = $delta < sourceValidationPolicy()['change_min_word_delta'];

    return $result;
}

/**
 * The proof block kept against a topic: what was found on the page when the source was
 * accepted, plus the sections observed, so a later check can tell whether the text moved.
 *
 * Shared by admission and by page screening. Two copies of this shape would drift, and
 * change detection compares one against the other.
 */
function buildSourceVerificationRecord(string $jKey, string $layer, array $verification, string $fallbackUrl, string $fallbackCitation, string $recordedAt): array
{
    $excerpt = (string)($verification['excerpt'] ?? '');
    $contentHash = trim((string)($verification['content_hash'] ?? ''));
    if ($contentHash !== '' && $excerpt !== '') {
        storeSourceEvidence($jKey, $layer, $contentHash, $excerpt);
    }

    return [
        'verified_at' => $recordedAt,
        'verified_url' => (string)($verification['url'] ?? $fallbackUrl),
        // The key to the stored evidence file. Without it the passage was written to disk
        // and then unreachable, which is why loadSourceEvidence() had no callers and no
        // change could ever be detected.
        'content_hash' => $contentHash,
        // The page the stored passage was read from. verified_url is where the source was proven at admission and is not
        // moved by a re-baseline, so it cannot say which page the current baseline came from.
        'excerpt_url' => (string)($verification['url'] ?? $fallbackUrl),
        'method' => (string)($verification['method'] ?? 'section_containment'),
        // Which reader cut the stored passage: 'code', or the AI excerpt reader (AI_EXCERPT_METHOD).
        'excerpt_method' => (string)($verification['excerpt_method'] ?? 'code'),
        // 'official' = government/legislative site; 'secondary' = commercial or
        // academic publisher accepted only because no official page proved out.
        'authority_tier' => (string)($verification['authority_tier'] ?? 'official'),
        'citation_claimed' => (string)($verification['citation_claimed'] ?? $fallbackCitation),
        'sections_observed' => array_values((array)($verification['found_sections'] ?? [])),
        'sections_not_on_page' => array_values((array)($verification['missing_sections'] ?? [])),
        'page_age' => (string)($verification['page_age'] ?? ''),
        'excerpt_chars' => mb_strlen($excerpt),
        'excerpt_opening' => mb_substr(trim((string)preg_replace('/\s+/', ' ', $excerpt)), 0, 400),
        // Whether the page text addresses this subject, from the check made at admission.
        'topic_match' => (string)($verification['topic_match'] ?? ''),
        'topic_match_reason' => mb_substr(trim((string)($verification['topic_match_reason'] ?? '')), 0, 300),
    ];
}

function addAdmittedDiscoveredSource(string $jKey, string $layer, array $proposal, array $assessment, string $topicKey, array $verification = [], string $regimeKey = '', array $candidatesTried = [], ?int $neverMergeIndex = null): array
{
    $rules = loadRulesJson($jKey, $layer);
    if (empty($rules) || !is_array($rules)) {
        $rules = initialSourceRulesJson($jKey);
    }

    $sources = is_array($rules['sources'] ?? null) ? $rules['sources'] : [];
    $identity = sourceDuplicateGroupKey([
        'citation' => (string)$assessment['citation'],
        'url' => (string)$assessment['url'],
    ]);
    $now = date('c');
    $merged = false;
    // Per-topic confidence/reasons/status/date — a source can gain more topics over
    // time via later merges, and each topic's own AI assessment is genuinely different
    // (the same citation can fit one topic strongly and another only loosely). Flat
    // discovery_confidence/admission_status/discovered_at are kept too, updated to
    // whichever topic touched the record most recently, purely as a quick-glance
    // fallback for sources saved before topic_discovery existed.
    $topicEntry = [
        'confidence' => (float)$assessment['confidence'],
        'reasons' => array_values(array_filter(array_map('strval', (array)($assessment['reasons'] ?? [])))),
        'admission_status' => 'admitted',
        'discovered_at' => $now,
        'coverage' => in_array((string)($assessment['coverage'] ?? ''), ['full', 'partial'], true) ? (string)$assessment['coverage'] : 'full',
        // Kept per topic rather than per source: the same statute can govern one topic and
        // merely mention another. "partial" means the provision addresses only part of it.
        // Recorded because it answers a question confidence cannot — whether the duty exists
        // here at all — and because a value generated then discarded cannot be measured later.
        'governs_topic' => in_array(strtolower(trim((string)($proposal['governs_topic'] ?? ''))), ['yes', 'no', 'partial'], true)
            ? strtolower(trim((string)$proposal['governs_topic']))
            : '',
    ];

    // What the search actually offered, kept because the run report is transient. Without it
    // there is no way to tell afterwards whether a topic landed on a mirror because no
    // official page was ever offered (a supply problem) or because the official page was
    // offered and failed (a fetching problem). Host only - full URLs would bloat every record.
    $candidateSummary = [];
    foreach ($candidatesTried as $candidate) {
        if (!is_array($candidate)) continue;
        $candidateSummary[] = [
            'host' => strtolower((string)(parse_url((string)($candidate['url'] ?? ''), PHP_URL_HOST) ?: '')),
            'origin' => (string)($candidate['origin'] ?? ''),
            'tier' => (string)($candidate['authority_tier'] ?? ''),
            'passed' => !empty($candidate['passed']),
            'reason' => mb_strimwidth((string)($candidate['reason'] ?? ''), 0, 80, '..'),
        ];
    }
    if ($candidateSummary) $topicEntry['candidates'] = $candidateSummary;

    // Present only on qualified runs. Its absence means the source was found without being
    // told which act to search, so in a parallel-regime state it may be the wrong one.
    if ($regimeKey !== '') $topicEntry['regime'] = $regimeKey;

    // Proof of grounding, recorded at admission: what was actually found on the page,
    // a hash for annual change detection, and the model's claimed citation alongside
    // the sections the page itself declares (their disagreement is a quality signal).
    $contentHash = trim((string)($verification['content_hash'] ?? ''));
    if (!empty($verification)) {
        $topicEntry['verification'] = buildSourceVerificationRecord(
            $jKey,
            $layer,
            $verification,
            (string)$assessment['url'],
            (string)$assessment['citation'],
            $now
        );
    }

    foreach ($sources as $index => $source) {
        if (!is_array($source)) continue;
        // A split piece shares its original's page and primary section, so it would merge back into
        // the record being retired (us/tx lost § 82.109 for quorum that way on 2026-09-25).
        if ($neverMergeIndex !== null && (int)$index === $neverMergeIndex) continue;
        $existingIdentity = sourceDuplicateGroupKey($source);
        if (!hash_equals($identity, $existingIdentity)) continue;
        // Only a rejection for "page did not show the section" is reversed by this admission's
        // proof of the opposite. A person's rejection, or an original replaced by a split, stays.
        $wasRejected = (string)($source['admission_status'] ?? '') === 'rejected';
        if ($wasRejected && ((string)($source['admission_rejected_by'] ?? '') !== 'auto_exhausted' || empty($verification['contains']))) continue;

        $topics = array_values(array_unique(array_merge((array)($source['topic_keys'] ?? []), [$topicKey])));
        sort($topics);
        $sources[$index]['topic_keys'] = $topics;
        $sources[$index]['admission_status'] = 'admitted';
        $sources[$index]['discovery_confidence'] = (float)$assessment['confidence'];
        $sources[$index]['discovered_at'] = $now;
        $sources[$index]['authority_tier'] = sourceAuthorityTierForUrl((string)($sources[$index]['url'] ?? ''));
        if ($contentHash !== '') {
            $sources[$index]['content_hash'] = $contentHash;
            $sources[$index]['last_change_check'] = $now;
        }
        $topicDiscovery = is_array($sources[$index]['topic_discovery'] ?? null) ? $sources[$index]['topic_discovery'] : [];
        $topicDiscovery[$topicKey] = $topicEntry;
        $sources[$index]['topic_discovery'] = $topicDiscovery;
        // A fresh read of the page outranks an older failed screening of it.
        $sources[$index] = sourceRecordAdmissionScreening($sources[$index], $verification, $now);
        if ($wasRejected && (string)($sources[$index]['link_status'] ?? '') === 'ok') {
            unset($sources[$index]['admission_rejected_reason'], $sources[$index]['admission_rejected_at'], $sources[$index]['admission_rejected_by']);
            $sources[$index]['admission_restored_at'] = $now;
            $sources[$index]['admission_restored_reason'] = 'A new search found the cited section displayed on its page, so the reason for rejecting it no longer holds.';
        }
        $merged = true;
        break;
    }

    if (!$merged) {
        $sources[] = sourceRecordAdmissionScreening([
            'citation' => (string)$assessment['citation'],
            'url' => (string)$assessment['url'],
            'last_verified' => $contentHash !== '' ? $now : '',
            'last_change_check' => $contentHash !== '' ? $now : '',
            'content_hash' => $contentHash,
            'notes' => (string)($proposal['notes'] ?? ''),
            'topic_keys' => [$topicKey],
            'admission_status' => 'admitted',
            'discovery_confidence' => (float)$assessment['confidence'],
            'discovered_at' => $now,
            'authority_tier' => sourceAuthorityTierForUrl((string)$assessment['url']),
            'topic_discovery' => [$topicKey => $topicEntry],
        ], $verification, $now);
    }
    $rules['sources'] = $sources;
    // Admitting a source means its cited section was just confirmed present on the live
    // official page, so the jurisdiction has been verified today whatever else is stale.
    // Deliberately not touching 'version' (ruleset content did not change) or
    // 'next_review_due' (a section-presence check is not an annual legal review, and
    // advancing it would let a discovery run skip a year-end cycle).
    $rules['last_verified'] = date('c');
    $base = $layer === 'system' ? systemBase() : authorBase();
    if ($base === '') {
        return ['ok' => false, 'error' => 'Unable to resolve legal package storage path.'];
    }
    $dir = $base . '/jurisdictions/' . $jKey;
    if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
        return ['ok' => false, 'error' => 'Unable to create jurisdiction source directory.'];
    }
    $path = $dir . '/rules.json';
    if (!saveRulesJson($jKey, $layer, $rules)) {
        return ['ok' => false, 'error' => 'Unable to save admitted source.'];
    }

    return ['ok' => true, 'created' => !$merged, 'merged' => $merged];
}

/**
 * Admission ran the same containment test page screening runs, so its pass is recorded as a
 * screening pass. Otherwise every newly admitted source reads "never screened" and keeps the
 * Health column off green until someone screens a page that was checked minutes earlier.
 */
function sourceRecordAdmissionScreening(array $source, array $verification, string $checkedAt): array
{
    $url = trim((string)($verification['url'] ?? ''));
    if ($url === '' || empty($verification['contains'])) return $source;
    $detail = 'Cited section is still displayed on this page.';
    $source['link_status'] = 'ok';
    $source['link_status_detail'] = $detail;
    $source['link_checked_at'] = $checkedAt;
    $perUrl = is_array($source['link_url_status'] ?? null) ? $source['link_url_status'] : [];
    $perUrl[$url] = ['status' => 'ok', 'detail' => $detail, 'checked_at' => $checkedAt];
    $source['link_url_status'] = $perUrl;
    $hash = trim((string)($verification['content_hash'] ?? ''));
    if ($hash !== '') $source['link_content_hash'] = $hash;
    return $source;
}

/**
 * Independent of whatever this discovery run's AI outcome is (needs_review, blocked,
 * etc.), tells the caller whether the topic ALREADY has an official source on record —
 * e.g. from a prior manual "Add Source" review action. The auto-admit path already
 * self-detects duplicates via addAdmittedDiscoveredSource(), but that check only ever
 * runs for outcomes that reach 'admitted' status; a manually-added source whose AI
 * confidence stays below the auto-admit threshold on every later search was otherwise
 * never cross-checked, so it kept reappearing as "Needs review" with no indication it
 * was already in the register.
 */
/**
 * Distinguishes sources this app can vouch for from ones it merely inherited.
 *
 * Measured 2026-09-15: 86 of 240 stored sources (36%) carry neither `discovered_at` nor
 * `topic_discovery` - they predate the methods that now check a citation before admitting
 * it. Most still check out (65 of the 86 hold a current `link_status: ok`), so deleting them
 * would discard more good citations than bad ones. But their ORIGIN is unverifiable, which
 * is a different fact from their current link health, so they must not be treated as equal
 * to a provenance-backed source when deciding whether a topic still needs a fresh search.
 */
function sourceHasReliableProvenance(array $source): bool
{
    return trim((string)($source['discovered_at'] ?? '')) !== '' || !empty($source['topic_discovery']);
}

/**
 * False only when discovery recorded how well this source covers this subject and rated it low. A source with no
 * per-subject record keeps its tag: subjects admitted from a whole-document read have none. A person's
 * confirmation (the Review panel's 'Confirm this source covers this subtopic') overrides a low rating.
 */
function sourceCoversTopicAdequately(array $source, string $topicKey): bool
{
    $found = $source['topic_discovery'][$topicKey] ?? null;
    if (!is_array($found) || !isset($found['confidence'])) return true;
    if (!empty($found['confirmed_by_person'])) return true;
    return (float)$found['confidence'] >= SOURCE_TOPIC_MIN_CONFIDENCE;
}

/** Whether a source still in use covers this subject under this particular act. */
function sourceDiscoveryTopicHasActSource(string $jKey, string $layer, string $topicKey, string $regimeKey): bool
{
    if ($regimeKey === '') return true;
    require_once __DIR__ . '/regime_registry.php';
    foreach ((array)(loadRulesJson($jKey, $layer)['sources'] ?? []) as $source) {
        if (!is_array($source) || (string)($source['admission_status'] ?? '') === 'rejected') continue;
        if (!in_array($topicKey, (array)($source['topic_keys'] ?? []), true)) continue;
        if ((string)($source['topic_discovery'][$topicKey]['regime'] ?? '') === $regimeKey) return true;
        if (in_array($regimeKey, matchDeclaredRegimes($jKey, (string)($source['citation'] ?? '')), true)) return true;
    }
    return false;
}

/**
 * $requireAdequate adds the AI-rating test (sourceCoversTopicAdequately). Only a search an operator starts by hand
 * sets it: the automatic health counts and next steps must not offer paid searches for topics that have always
 * had a weakly rated source.
 */
function sourceDiscoveryExistingRegistration(string $jKey, string $layer, string $topicKey, bool $requireAdequate = false): array
{
    $rules = loadRulesJson($jKey, $layer);
    $found = null;
    foreach ((array)($rules['sources'] ?? []) as $source) {
        if (!is_array($source) || !in_array($topicKey, (array)($source['topic_keys'] ?? []), true)) continue;
        // A source the reviewer soft-rejected (admission_status set via the accepted-source
        // Review panel) stays on file for its audit trail but must not be reported back as
        // "already registered" — that would keep masking the topic as covered when the
        // reviewer explicitly decided it wasn't suitable.
        if ((string)($source['admission_status'] ?? '') === 'rejected') continue;
        // Still reported as registered, so the operator can see what is on file, but never as
        // RELIABLE: a page that no longer shows the cited section does not cover the topic,
        // whatever an earlier relevance check concluded. Only 'reliable' suppresses a search,
        // so this is what lets the replacement the integrity check asks for actually run.
        $linkStatus = trim((string)($source['link_status'] ?? ''));
        $linkUsable = $linkStatus === '' || $linkStatus === 'ok' || $linkStatus === 'no_url';
        $entry = [
            'registered' => true,
            'registered_reliable' => $linkUsable && sourceHasReliableProvenance($source) && (!$requireAdequate || sourceCoversTopicAdequately($source, $topicKey)),
            'registered_citation' => (string)($source['citation'] ?? ''),
            'registered_url' => (string)($source['url'] ?? ''),
        ];
        // Every source counts, not just the first: an old imported source listed first hid
        // searched ones behind it, re-offering paid searches for covered us/va subjects.
        if ($entry['registered_reliable']) return $entry;
        $found ??= $entry;
    }
    return $found ?? ['registered' => false, 'registered_reliable' => false];
}

function loadSourceBootstrapRows(string $dataset, ?string &$error = null): array
{
    $dir = sourceBootstrapRolloutDir();
    if ($dir === '') {
        $error = 'Unable to resolve rollout documentation directory.';
        return [];
    }

    $fileByDataset = [
        'all_queue' => $dir . '/ai_research_queue.csv',
        'us_queue' => $dir . '/us_source_research_queue.csv',
    ];
    $key = isset($fileByDataset[$dataset]) ? $dataset : 'all_queue';
    $path = $fileByDataset[$key];

    if (!is_file($path)) {
        $error = 'Dataset file not found: ' . basename($path) . '. Build/update rollout artifacts first.';
        return [];
    }

    $h = @fopen($path, 'r');
    if (!$h) {
        $error = 'Unable to read dataset file: ' . basename($path);
        return [];
    }

    $header = @fgetcsv($h, 0, ',', '"', '');
    if (!is_array($header) || empty($header)) {
        @fclose($h);
        $error = 'Invalid CSV header in ' . basename($path);
        return [];
    }

    $rows = [];
    while (($row = @fgetcsv($h, 0, ',', '"', '')) !== false) {
        if (!is_array($row)) continue;
        if (count($row) < count($header)) {
            $row = array_pad($row, count($header), '');
        }
        $rec = @array_combine($header, $row);
        if (!is_array($rec)) continue;
        $rows[] = $rec;
    }
    @fclose($h);

    return $rows;
}

function buildSourceLibraryBootstrapPlan(string $layer, string $scopeMode, string $countryCode, array $selectedJurisdictions, string $dataset): array
{
    $error = null;
    $rows = loadSourceBootstrapRows($dataset, $error);
    if ($error !== null) {
        return ['error' => $error];
    }

    $selectedSet = [];
    foreach ($selectedJurisdictions as $j) {
        $clean = preg_replace('/[^a-z0-9_\-\/]/', '', strtolower(trim((string)$j)));
        if ($clean !== '') $selectedSet[$clean] = true;
    }

    $mode = strtolower(trim($scopeMode));
    if (!in_array($mode, ['all', 'country', 'selected', 'missing_only'], true)) {
        $mode = 'all';
    }
    $country = preg_replace('/[^a-z]/', '', strtolower(trim($countryCode)));
    if ($mode === 'country' && $country === '') {
        return ['error' => 'country_code is required when scope_mode is country.'];
    }
    if ($mode === 'selected' && count($selectedSet) === 0) {
        return ['error' => 'At least one jurisdiction key is required when scope_mode is selected.'];
    }

    $stats = [
        'dataset_rows' => count($rows),
        'considered_rows' => 0,
        'scope_filtered_out' => 0,
        'missing_source_data' => 0,
        'invalid_topic_key' => 0,
        'invalid_jurisdiction' => 0,
    ];

    $missingOnlyCache = [];
    $planned = [];

    foreach ($rows as $row) {
        $jKey = preg_replace('/[^a-z0-9_\-\/]/', '', strtolower(trim((string)($row['jurisdiction_key'] ?? ''))));
        if ($jKey === '' || substr_count($jKey, '/') !== 1) {
            $stats['invalid_jurisdiction']++;
            continue;
        }

        $rowCountry = preg_replace('/[^a-z]/', '', strtolower(trim((string)($row['country_code'] ?? ''))));
        $inScope = true;
        if ($mode === 'country') {
            $inScope = ($country !== '' && $rowCountry === $country);
        } elseif ($mode === 'selected') {
            $inScope = isset($selectedSet[$jKey]);
        } elseif ($mode === 'missing_only') {
            if (!array_key_exists($jKey, $missingOnlyCache)) {
                $rules = loadRulesJson($jKey, $layer);
                $sourceCount = is_array($rules['sources'] ?? null) ? count($rules['sources']) : 0;
                $missingOnlyCache[$jKey] = ($sourceCount === 0);
            }
            $inScope = (bool)$missingOnlyCache[$jKey];
        }
        if (!$inScope) {
            $stats['scope_filtered_out']++;
            continue;
        }

        $stats['considered_rows']++;

        $citation = normalizeSourceCitation((string)($row['source_citation'] ?? ''));
        $url = normalizeSourceUrlList((string)($row['source_url'] ?? ''));
        $notes = trim((string)($row['source_notes'] ?? ''));
        $sourceFound = sourceFieldTruthy((string)($row['source_found'] ?? ''));
        $topicKey = normalizeSourceTopicKey((string)($row['topic_key'] ?? ''));

        if ($topicKey === '') {
            $stats['invalid_topic_key']++;
            continue;
        }

        if ($citation === '' && $url === '') {
            if (!$sourceFound) {
                $stats['missing_source_data']++;
                continue;
            }
            $stats['missing_source_data']++;
            continue;
        }

        $identity = normalizeSourceIdentityKey($citation, $url);
        if (!isset($planned[$jKey])) {
            $planned[$jKey] = [];
        }
        if (!isset($planned[$jKey][$identity])) {
            $planned[$jKey][$identity] = [
                'citation' => $citation,
                'url' => $url,
                'notes' => $notes,
                'topic_keys' => [],
                'row_count' => 0,
            ];
        }

        $planned[$jKey][$identity]['topic_keys'][$topicKey] = true;
        $planned[$jKey][$identity]['row_count']++;
        if ($notes !== '') {
            $existingNotes = trim((string)$planned[$jKey][$identity]['notes']);
            if ($existingNotes === '') {
                $planned[$jKey][$identity]['notes'] = $notes;
            } elseif (!str_contains($existingNotes, $notes)) {
                $planned[$jKey][$identity]['notes'] = $existingNotes . ' | ' . $notes;
            }
        }
    }

    $summary = [
        'jurisdictions_considered' => 0,
        'jurisdictions_missing_rules' => 0,
        'planned_sources_total' => 0,
        'would_add_sources' => 0,
        'would_merge_sources' => 0,
        'unchanged_sources' => 0,
    ];
    $jurisdictionSummaries = [];
    $plan = [];

    foreach ($planned as $jKey => $sourceMap) {
        $rules = loadRulesJson($jKey, $layer);
        $hasRules = !empty($rules) && is_array($rules);
        $summary['jurisdictions_considered']++;
        if (!$hasRules) {
            $summary['jurisdictions_missing_rules']++;
            $plan[$jKey] = [
                'has_rules' => false,
                'actions' => [],
                'counts' => ['add' => 0, 'merge' => 0, 'unchanged' => 0],
            ];
            $jurisdictionSummaries[] = [
                'jurisdiction' => $jKey,
                'has_rules' => false,
                'add' => 0,
                'merge' => 0,
                'unchanged' => 0,
                'planned' => 0,
            ];
            continue;
        }

        $existingSources = is_array($rules['sources'] ?? null) ? $rules['sources'] : [];
        $existingByKey = [];
        foreach ($existingSources as $idx => $src) {
            if (!is_array($src)) continue;
            $existingByKey[normalizeSourceIdentityKey((string)($src['citation'] ?? ''), (string)($src['url'] ?? ''))] = (int)$idx;
        }

        $actions = [];
        $counts = ['add' => 0, 'merge' => 0, 'unchanged' => 0];
        foreach ($sourceMap as $identity => $candidate) {
            $topicKeys = array_values(array_keys($candidate['topic_keys'] ?? []));
            sort($topicKeys);
            $candidate['topic_keys'] = $topicKeys;
            $summary['planned_sources_total']++;

            if (!array_key_exists($identity, $existingByKey)) {
                $counts['add']++;
                $summary['would_add_sources']++;
                $actions[] = [
                    'op' => 'add',
                    'source_key' => $identity,
                    'existing_index' => null,
                    'candidate' => $candidate,
                ];
                continue;
            }

            $existingIndex = $existingByKey[$identity];
            $existing = is_array($existingSources[$existingIndex] ?? null) ? $existingSources[$existingIndex] : [];
            $existingTopics = [];
            foreach ((array)($existing['topic_keys'] ?? []) as $tk) {
                $nt = normalizeSourceTopicKey((string)$tk);
                if ($nt !== '') $existingTopics[$nt] = true;
            }
            $newTopics = array_values(array_filter($candidate['topic_keys'], static function ($tk) use ($existingTopics) {
                return !isset($existingTopics[$tk]);
            }));

            $existingNotes = trim((string)($existing['notes'] ?? ''));
            $incomingNotes = trim((string)($candidate['notes'] ?? ''));
            $notesWillChange = ($incomingNotes !== '' && ($existingNotes === '' || !str_contains($existingNotes, $incomingNotes)));

            if (count($newTopics) === 0 && !$notesWillChange) {
                $counts['unchanged']++;
                $summary['unchanged_sources']++;
                $actions[] = [
                    'op' => 'unchanged',
                    'source_key' => $identity,
                    'existing_index' => $existingIndex,
                    'candidate' => $candidate,
                ];
                continue;
            }

            $counts['merge']++;
            $summary['would_merge_sources']++;
            $actions[] = [
                'op' => 'merge',
                'source_key' => $identity,
                'existing_index' => $existingIndex,
                'new_topic_keys' => $newTopics,
                'notes_append' => $notesWillChange ? $incomingNotes : '',
                'candidate' => $candidate,
            ];
        }

        $plan[$jKey] = [
            'has_rules' => true,
            'actions' => $actions,
            'counts' => $counts,
        ];
        $jurisdictionSummaries[] = [
            'jurisdiction' => $jKey,
            'has_rules' => true,
            'add' => (int)$counts['add'],
            'merge' => (int)$counts['merge'],
            'unchanged' => (int)$counts['unchanged'],
            'planned' => (int)($counts['add'] + $counts['merge'] + $counts['unchanged']),
        ];
    }

    usort($jurisdictionSummaries, static function (array $a, array $b): int {
        $scoreA = (int)($a['add'] ?? 0) * 1000 + (int)($a['merge'] ?? 0) * 100 + (int)($a['planned'] ?? 0);
        $scoreB = (int)($b['add'] ?? 0) * 1000 + (int)($b['merge'] ?? 0) * 100 + (int)($b['planned'] ?? 0);
        if ($scoreA !== $scoreB) return $scoreB <=> $scoreA;
        return strcmp((string)($a['jurisdiction'] ?? ''), (string)($b['jurisdiction'] ?? ''));
    });

    return [
        'ok' => true,
        'stats' => $stats,
        'summary' => $summary,
        'jurisdiction_summaries' => $jurisdictionSummaries,
        'plan' => $plan,
    ];
}

function applySourceLibraryBootstrapPlan(array $planData, string $layer, bool $dryRun): array
{
    if (!empty($planData['error'])) {
        return ['error' => (string)$planData['error']];
    }

    $base = $layer === 'system' ? systemBase() : authorBase();
    $plan = is_array($planData['plan'] ?? null) ? $planData['plan'] : [];
    $result = [
        'jurisdictions_touched' => 0,
        'sources_added' => 0,
        'sources_merged' => 0,
        'sources_unchanged' => 0,
        'jurisdictions_missing_rules' => 0,
        'write_errors' => [],
        'by_jurisdiction' => [],
    ];

    foreach ($plan as $jKey => $entry) {
        $hasRules = !empty($entry['has_rules']);
        if (!$hasRules) {
            $result['jurisdictions_missing_rules']++;
            $result['by_jurisdiction'][$jKey] = [
                'status' => 'missing_rules',
                'added' => 0,
                'merged' => 0,
                'unchanged' => 0,
            ];
            continue;
        }

        $actions = is_array($entry['actions'] ?? null) ? $entry['actions'] : [];
        if (empty($actions)) continue;

        $rules = loadRulesJson((string)$jKey, $layer);
        if (empty($rules) || !is_array($rules)) {
            $result['jurisdictions_missing_rules']++;
            $result['by_jurisdiction'][$jKey] = [
                'status' => 'missing_rules',
                'added' => 0,
                'merged' => 0,
                'unchanged' => 0,
            ];
            continue;
        }

        $sources = is_array($rules['sources'] ?? null) ? $rules['sources'] : [];
        $changed = false;
        $added = 0;
        $merged = 0;
        $unchanged = 0;

        foreach ($actions as $action) {
            $op = (string)($action['op'] ?? '');
            if ($op === 'unchanged') {
                $unchanged++;
                $result['sources_unchanged']++;
                continue;
            }

            $candidate = is_array($action['candidate'] ?? null) ? $action['candidate'] : [];
            $citation = normalizeSourceCitation((string)($candidate['citation'] ?? ''));
            $url = normalizeSourceUrlList((string)($candidate['url'] ?? ''));
            $notes = trim((string)($candidate['notes'] ?? ''));
            $topicKeys = array_values(array_filter(array_map(static function ($tk) {
                return normalizeSourceTopicKey((string)$tk);
            }, (array)($candidate['topic_keys'] ?? [])), static function ($tk) {
                return $tk !== '';
            }));
            $topicKeys = array_values(array_unique($topicKeys));
            sort($topicKeys);

            if ($op === 'add') {
                $sources[] = [
                    'citation' => $citation,
                    'url' => $url,
                    'last_verified' => '',
                    'last_change_check' => '',
                    'content_hash' => '',
                    'notes' => $notes,
                    'topic_keys' => $topicKeys,
                ];
                $added++;
                $result['sources_added']++;
                $changed = true;
                continue;
            }

            if ($op === 'merge') {
                $idx = isset($action['existing_index']) ? (int)$action['existing_index'] : -1;
                if ($idx < 0 || !isset($sources[$idx]) || !is_array($sources[$idx])) {
                    continue;
                }
                $src = $sources[$idx];
                $existingTopics = array_values(array_filter(array_map(static function ($tk) {
                    return normalizeSourceTopicKey((string)$tk);
                }, (array)($src['topic_keys'] ?? [])), static function ($tk) {
                    return $tk !== '';
                }));

                $mergedTopics = array_values(array_unique(array_merge($existingTopics, $topicKeys)));
                sort($mergedTopics);
                $src['topic_keys'] = $mergedTopics;

                if (trim((string)($src['notes'] ?? '')) === '' && $notes !== '') {
                    $src['notes'] = $notes;
                } elseif ($notes !== '' && !str_contains((string)$src['notes'], $notes)) {
                    $src['notes'] = trim((string)$src['notes']) . ' | ' . $notes;
                }

                if (trim((string)($src['citation'] ?? '')) === '' && $citation !== '') {
                    $src['citation'] = $citation;
                }
                if (trim((string)($src['url'] ?? '')) === '' && $url !== '') {
                    $src['url'] = $url;
                }

                $sources[$idx] = $src;
                $merged++;
                $result['sources_merged']++;
                $changed = true;
            }
        }

        $result['by_jurisdiction'][$jKey] = [
            'status' => $changed ? ($dryRun ? 'dry_run_changes' : 'updated') : 'no_change',
            'added' => $added,
            'merged' => $merged,
            'unchanged' => $unchanged,
        ];

        if (!$changed) continue;
        $result['jurisdictions_touched']++;

        if ($dryRun) {
            continue;
        }

        $rules['sources'] = $sources;
        $path = $base . '/jurisdictions/' . $jKey . '/rules.json';
        $ok = saveRulesJson((string)$jKey, $layer, $rules);
        if ($ok === false) {
            $result['write_errors'][] = [
                'jurisdiction' => $jKey,
                'error' => 'Write failed for rules.json',
            ];
            $result['by_jurisdiction'][$jKey]['status'] = 'write_error';
        }
    }

    return $result;
}

/**
 * Human-friendly labels for a jurisdiction key.
 * Returns [country_label, region_label, title_label].
 */
function jurisdictionDisplayParts(string $jKey): array
{
    $parts = explode('/', strtolower(trim($jKey)), 2);
    $country = $parts[0] ?? '';
    $region = $parts[1] ?? '';

    if ($country === 'global' && $region === 'default') {
        return ['Global', 'All jurisdictions', 'Global — all jurisdictions'];
    }

    $countryLabel = Jurisdictions::countryLabel($country);
    if ($countryLabel === '') {
        $countryLabel = strtoupper($country ?: 'unknown');
    }
    if ($country === 'us') {
        $countryLabel = 'United States';
    }

    if ($region === 'default') {
        $regionLabel = 'General';
        return [$countryLabel, $regionLabel, $countryLabel . ' — ' . $regionLabel];
    }

    $regionLabel = Jurisdictions::subdivisionLabel($country, $region);
    if ($regionLabel === '') {
        $regionLabel = strtoupper($region ?: 'default');
    }

    return [$countryLabel, $regionLabel, $countryLabel . ' — ' . $regionLabel];
}

function loadRulesJson(string $jKey, string $layer): array
{
    $base = $layer === 'system' ? systemBase() : authorBase();
    return loadRulesJsonFromBase($jKey, $base);
}

function rulesJsonPath(string $jKey, string $layer): string
{
    $base = $layer === 'system' ? systemBase() : authorBase();
    return $base === '' ? '' : $base . '/jurisdictions/' . $jKey . '/rules.json';
}

/** Lock file for a data file, kept in the cache so data folders hold only data. */
function legalDataLockPath(string $dataPath): string
{
    $dir = systemBase() . '/cache/locks';
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    return $dir . '/' . sha1($dataPath) . '.lock';
}

/**
 * Runs $work while holding this state's rules lock. Re-entrant within one process, because flock on
 * a second handle to the same file blocks even its own process.
 */
function withRulesJsonLock(string $jKey, string $layer, callable $work): mixed
{
    static $held = [];
    $path = rulesJsonPath($jKey, $layer);
    if ($path === '' || isset($held[$path])) return $work();
    $dir = dirname($path);
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    $lock = @fopen(legalDataLockPath($path), 'c');
    if ($lock) flock($lock, LOCK_EX);
    $held[$path] = true;
    try {
        return $work();
    } finally {
        unset($held[$path]);
        if ($lock) {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}

/**
 * The one way a state's rules file is written: under its lock, and atomically, so a reader never
 * sees half a file and two writers never interleave. Prefer updateRulesJson() when the change is
 * small, since it applies the change to the file as it is now rather than to an older copy.
 */
function saveRulesJson(string $jKey, string $layer, array $rules): bool
{
    $path = rulesJsonPath($jKey, $layer);
    if ($path === '') return false;
    // Many sources on one site failing the same way at once is a reading fault, not the law: keep their last good
    // results (reader_doctor.php). Every write passes through here, so no path can skip the check.
    readerIncidentGuardRules($jKey, $layer, $rules);
    return (bool)withRulesJsonLock($jKey, $layer, static function () use ($path, $rules): bool {
        $json = json_encode($rules, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($json === false) return false;
        $tmp = $path . '.tmp' . getmypid();
        if (@file_put_contents($tmp, $json) === false) return false;
        if (!@rename($tmp, $path)) {
            @unlink($tmp);
            return false;
        }
        return true;
    });
}

/**
 * Loads the rules as they are now, lets $mutate change them, and saves, all under the lock, so a
 * search or check that ran for minutes cannot overwrite what another wrote meanwhile. $mutate
 * receives the rules by reference; returning false skips the save. Returns $mutate's result.
 */
function updateRulesJson(string $jKey, string $layer, callable $mutate): mixed
{
    return withRulesJsonLock($jKey, $layer, static function () use ($jKey, $layer, $mutate) {
        $rules = loadRulesJson($jKey, $layer);
        if (!$rules) $rules = initialSourceRulesJson($jKey);
        $result = $mutate($rules);
        if ($result !== false && !saveRulesJson($jKey, $layer, $rules)) return false;
        return $result;
    });
}

/** Load and normalize rules.json from an explicit base path. */
function loadRulesJsonFromBase(string $jKey, string $base): array
{
    if ($base === '') return [];
    $path = $base . '/jurisdictions/' . $jKey . '/rules.json';
    if (!file_exists($path)) return [];
    $data = json_decode(file_get_contents($path), true);
    if (!is_array($data)) return [];

    // Normalize sources to the canonical object schema.
    // Source entries are object-only: { citation, url, last_verified,
    // last_change_check, last_verified_method, content_hash, notes, topic_keys[],
    // admission_status, discovery_confidence, discovered_at, topic_discovery{} }.
    // The last four are written by AI source discovery (addAdmittedDiscoveredSource())
    // and the accepted-source Review panel. They MUST be preserved here — this function
    // silently dropped them for a while (an easy mistake: it looks like a places-to-add-
    // a-field list, not a whitelist), which meant admission_status/discovery data was
    // readable immediately after a save (client still had the save response in memory)
    // but vanished on the next reload, since every read passes through here.
    if (isset($data['sources']) && is_array($data['sources'])) {
        $data['sources'] = array_map(function ($s) {
            if (is_array($s)) {
                $topicKeys = [];
                if (isset($s['topic_keys']) && is_array($s['topic_keys'])) {
                    $topicKeys = array_values(array_filter(array_map(static function ($key) {
                        return trim((string)$key);
                    }, $s['topic_keys']), static function ($key) {
                        return $key !== '';
                    }));
                }
                $topicDiscovery = [];
                if (isset($s['topic_discovery']) && is_array($s['topic_discovery'])) {
                    foreach ($s['topic_discovery'] as $tk => $entry) {
                        if (!is_array($entry)) continue;
                        $topicDiscovery[(string)$tk] = [
                            'confidence' => isset($entry['confidence']) ? (float)$entry['confidence'] : null,
                            'reasons' => array_values(array_filter(array_map('strval', (array)($entry['reasons'] ?? [])))),
                            'admission_status' => (string)($entry['admission_status'] ?? ''),
                            'discovered_at' => (string)($entry['discovered_at'] ?? ''),
                            // 'partial' means the model reported the provision covers only
                            // part of the topic, so it is admitted but must not be relied on
                            // as complete.
                            'coverage' => in_array((string)($entry['coverage'] ?? ''), ['full', 'partial'], true) ? (string)$entry['coverage'] : 'full',
                            // Same preservation risk as 'verification' below: this is a
                            // whitelist, so a field absent here is discarded on every read.
                            'governs_topic' => in_array((string)($entry['governs_topic'] ?? ''), ['yes', 'no', 'partial'], true) ? (string)$entry['governs_topic'] : '',
                            // Which act the search was restricted to. Empty means the source
                            // was found unqualified, so in a parallel-regime state it may be
                            // the wrong act — that distinction has to survive a read.
                            'regime' => (string)($entry['regime'] ?? ''),
                            // Admission-time proof of grounding written by
                            // addAdmittedDiscoveredSource(). Omitting it here silently threw
                            // that provenance away on every read.
                            'verification' => is_array($entry['verification'] ?? null) ? $entry['verification'] : [],
                            // Which candidates the search offered and why each failed. A
                            // whitelist, so omitting it here would discard the evidence on
                            // the first read and leave only guesswork about why a topic
                            // landed where it did.
                            'candidates' => is_array($entry['candidates'] ?? null) ? $entry['candidates'] : [],
                        ] + $entry;
                    }
                }
                // Known fields are typed and defaulted; any other field is kept as written. Dropping unknown
                // fields deleted data written by six features before each was added to this list.
                return [
                    'citation'          => (string)($s['citation'] ?? ''),
                    'url'               => (string)($s['url'] ?? ''),
                    'last_verified'     => (string)($s['last_verified'] ?? ''),
                    'last_change_check' => (string)($s['last_change_check'] ?? ''),
                    'last_verified_method' => in_array((string)($s['last_verified_method'] ?? ''), ['manual', 'ai'], true) ? (string)$s['last_verified_method'] : '',
                    'content_hash'      => (string)($s['content_hash'] ?? ''),
                    'notes'             => (string)($s['notes'] ?? ''),
                    'topic_keys'        => $topicKeys,
                    'admission_status'  => (string)($s['admission_status'] ?? ''),
                    'discovery_confidence' => isset($s['discovery_confidence']) ? (float)$s['discovery_confidence'] : null,
                    'discovered_at'     => (string)($s['discovered_at'] ?? ''),
                    'topic_discovery'   => $topicDiscovery,
                    // Written by checkSourceLinks() (page-integrity screening). Same
                    // preservation risk as the four fields above: dropping these here
                    // makes screening results vanish on the very next read.
                    'link_status'         => (string)($s['link_status'] ?? ''),
                    'link_status_detail'  => (string)($s['link_status_detail'] ?? ''),
                    'link_checked_at'     => (string)($s['link_checked_at'] ?? ''),
                    // Which screening rules the last screening ran under (config.php 'screening_version'); 0 = before stamping.
                    'link_screen_version' => (int)($s['link_screen_version'] ?? 0),
                    'link_content_hash'   => (string)($s['link_content_hash'] ?? ''),
                    // Per-URL screening results for sources listing several pages. Absent
                    // here would mean every alternate looked unscreened again on each read,
                    // so they would be re-fetched forever instead of once.
                    'link_url_status'     => is_array($s['link_url_status'] ?? null) ? $s['link_url_status'] : [],
                    // Outage tolerance (applySourceLinkVerdict()); dropped here, every outage would count as the first.
                    'link_unanswered_count' => (int)($s['link_unanswered_count'] ?? 0),
                    'link_unanswered_at'  => (string)($s['link_unanswered_at'] ?? ''),
                    // Why an automatic rejection happened, so a reviewer deciding whether to
                    // restore it is not left guessing. Same preservation risk as the fields
                    // above: absent here means discarded on every read.
                    'admission_rejected_reason' => (string)($s['admission_rejected_reason'] ?? ''),
                    'admission_rejected_at'     => (string)($s['admission_rejected_at'] ?? ''),
                    // Distinguishes an automatic rejection from a person's decision. Only the
                    // automatic kind is reversed automatically, so losing this on a read would
                    // let a background job overturn a reviewer.
                    'admission_rejected_by'     => (string)($s['admission_rejected_by'] ?? ''),
                    'admission_restored_at'     => (string)($s['admission_restored_at'] ?? ''),
                    'admission_restored_reason' => (string)($s['admission_restored_reason'] ?? ''),
                    // Says a passage was re-recorded because the SOURCE changed, not the law,
                    // and that nobody has read the new wording. Dropping it here would leave a
                    // re-recorded passage looking exactly like a reviewed one - the false
                    // provenance the rebaseline utility exists to avoid.
                    'baseline_rebased_at'     => (string)($s['baseline_rebased_at'] ?? ''),
                    'baseline_rebased_reason' => (string)($s['baseline_rebased_reason'] ?? ''),
                    // Which citations were folded into this record when duplicates were merged.
                    // This is the only record that the merged ones ever existed, so dropping it
                    // here loses the history entirely on the next save.
                    'consolidated_citations' => is_array($s['consolidated_citations'] ?? null) ? $s['consolidated_citations'] : [],
                    'consolidated_notes'     => is_array($s['consolidated_notes'] ?? null) ? $s['consolidated_notes'] : [],
                    'consolidated_at'        => (string)($s['consolidated_at'] ?? ''),
                    'url_rewritten_at'       => (string)($s['url_rewritten_at'] ?? ''),
                    'url_rewritten_reason'   => (string)($s['url_rewritten_reason'] ?? ''),
                    // The only record of what a citation said before a section was removed from it.
                    'citation_corrections'   => is_array($s['citation_corrections'] ?? null) ? $s['citation_corrections'] : [],
                    'nonexistent_sections'   => is_array($s['nonexistent_sections'] ?? null) ? $s['nonexistent_sections'] : [],
                    // Whether this bundled citation was already split or tried, so a paid split is never repeated.
                    'split_checked'          => is_array($s['split_checked'] ?? null) ? $s['split_checked'] : [],
                    // A repair whose replacements shared the fault, so it is not offered again.
                    'repair_checked'         => is_array($s['repair_checked'] ?? null) ? $s['repair_checked'] : [],
                    // Whether an automatic rejection was replaced; null on older records. Only an unreplaced one may be restored.
                    'admission_replaced'     => isset($s['admission_replaced']) ? (bool)$s['admission_replaced'] : null,
                    // The record this one's subjects were moved to, so it is never restored beside it.
                    'folded_into'            => isset($s['folded_into']) ? (int)$s['folded_into'] : null,
                    // Always derived: a stored value goes stale whenever any path rewrites the URL.
                    'authority_tier'         => sourceAuthorityTierForUrl((string)($s['url'] ?? '')),
                ] + $s;
            }
            return ['citation' => '', 'url' => '', 'last_verified' => '', 'last_change_check' => '', 'last_verified_method' => '', 'content_hash' => '', 'notes' => '', 'topic_keys' => [], 'admission_status' => '', 'discovery_confidence' => null, 'discovered_at' => '', 'topic_discovery' => [], 'link_status' => '', 'link_status_detail' => '', 'link_checked_at' => '', 'link_screen_version' => 0, 'link_content_hash' => '', 'link_url_status' => [], 'link_unanswered_count' => 0, 'link_unanswered_at' => '', 'admission_rejected_reason' => '', 'admission_rejected_at' => '', 'admission_rejected_by' => '', 'admission_restored_at' => '', 'admission_restored_reason' => '', 'baseline_rebased_at' => '', 'baseline_rebased_reason' => '', 'consolidated_citations' => [], 'consolidated_notes' => [], 'consolidated_at' => '', 'url_rewritten_at' => '', 'url_rewritten_reason' => '', 'citation_corrections' => [], 'nonexistent_sections' => [], 'split_checked' => [], 'repair_checked' => [], 'admission_replaced' => null, 'folded_into' => null, 'authority_tier' => '', 'replaced_urls' => []];
        }, $data['sources']);
    }

    return $data;
}

/** Return list of all known jurisdiction keys from manifest + authorfiles on disk */
function allJurisdictions(): array
{
    $manifest = loadManifest();
    $known = array_keys($manifest['supported_jurisdictions'] ?? []);

    // The manifest only describes package readiness. For admin visibility,
    // also include the registry-backed jurisdiction universe so newly added
    // states/provinces appear immediately even before their package folders
    // are populated.
    foreach (Jurisdictions::countries() as $countryCode => $countryLabel) {
        $known[] = $countryCode . '/default';
        foreach (array_keys(Jurisdictions::subdivisions($countryCode)) as $subCode) {
            $known[] = $countryCode . '/' . $subCode;
        }
    }

    // Also scan author layer for any additional jurisdictions the author has
    $aBase = authorBase();
    if ($aBase && is_dir($aBase . '/jurisdictions')) {
        foreach (glob($aBase . '/jurisdictions/*/*', GLOB_ONLYDIR) as $dir) {
            $parts = array_slice(explode('/', str_replace($aBase . '/jurisdictions/', '', $dir)), 0, 2);
            if (count($parts) === 2) {
                $jKey = $parts[0] . '/' . $parts[1];
                if (!in_array($jKey, $known)) $known[] = $jKey;
            }
        }
    }

    $result = [];
    $labels = $manifest['supported_jurisdictions'] ?? [];
    foreach ($known as $jKey) {
        [$countryLabel, $regionLabel, $titleLabel] = jurisdictionDisplayParts($jKey);
        $manifestLabel = trim((string)($labels[$jKey] ?? ''));
        $useCanonical = ($manifestLabel === '' || $manifestLabel === $jKey || strpos($manifestLabel, '/') !== false);

        $result[] = [
            'key'   => $jKey,
            'label' => $useCanonical ? $titleLabel : $manifestLabel,
        ];
    }

    // Sort: 'global/default' first, then any '*/default' fallbacks (alphabetized
    // by country), then specific jurisdictions alphabetized by display label.
    // New ordering:
    //   global/default
    //   us/default
    //   us/{states}
    //   {nation}/default
    //   {nation}/{states/provinces}
    // This keeps US jurisdictions near the top while still grouping all other
    // nations consistently for easy filtering and review.
    usort($result, function ($a, $b) {
        $rank = function ($k) {
            $parts = explode('/', strtolower((string)$k), 2);
            $country = $parts[0] ?? '';
            $region = $parts[1] ?? '';

            if ($country === 'global' && $region === 'default') return [0, '', 0, ''];
            if ($country === 'us' && $region === 'default') return [1, 'us', 0, ''];
            if ($country === 'us' && $region !== 'default') return [1, 'us', 1, $region];
            if ($region === 'default') return [2, $country, 0, ''];
            return [2, $country, 1, $region];
        };
        $ra = $rank($a['key']);
        $rb = $rank($b['key']);
        for ($i = 0; $i < 4; $i++) {
            if ($ra[$i] === $rb[$i]) continue;
            return strcasecmp((string)$ra[$i], (string)$rb[$i]);
        }

        // Tie-break: keep the canonical key order stable for identical ranks.
        return strcasecmp($a['key'], $b['key']);
    });

    // Remove duplicate jurisdiction keys while preserving the first sorted row.
    $unique = [];
    $seen = [];
    foreach ($result as $row) {
        if (isset($seen[$row['key']])) continue;
        $seen[$row['key']] = true;
        $unique[] = $row;
    }

    return $unique;
}

/** Derive the user's "own" jurisdiction from their profile state */
function ownJurisdiction(array $params = []): string
{
    // 1. state_abbr passed directly from JS (most reliable — profile already loaded client-side).
    $stateAbbr = trim((string)($params['state_abbr'] ?? $params['state_abr'] ?? ''));
    if ($stateAbbr !== '') {
        $jKey = LegalPackageResolver::jurisdictionKey($stateAbbr);
        $_SESSION['state_abbr'] = strtolower($stateAbbr);
        $_SESSION['state_abr'] = strtolower($stateAbbr);
        $_SESSION['own_jurisdiction'] = $jKey;
        return $jKey;
    }

    // 2. Cached in session from a previous save or call.
    if (!empty($_SESSION['own_jurisdiction'])) {
        return $_SESSION['own_jurisdiction'];
    }

    // 3. state_abbr already in session (set by convert_md.php or save_json_profile.php).
    $sessionStateAbbr = trim((string)($_SESSION['state_abbr'] ?? $_SESSION['state_abr'] ?? ''));
    if ($sessionStateAbbr !== '') {
        $jKey = LegalPackageResolver::jurisdictionKey($sessionStateAbbr);
        $_SESSION['state_abbr'] = strtolower($sessionStateAbbr);
        $_SESSION['state_abr'] = strtolower($sessionStateAbbr);
        $_SESSION['own_jurisdiction'] = $jKey;
        return $jKey;
    }

    // 4. No jurisdiction data available — default.
    return 'us/default';
}

// ============================================================================
// CONTENT INVENTORY
// ============================================================================

/**
 * For a given jurisdiction key, return the full inventory of all topic keys
 * defined in the manifest, annotated with which tier provides the winning file.
 */
function buildContentInventory(string $jKey, bool $includeFallback = true): array
{
    $manifest  = loadManifest();
    $categories = $manifest['topic_categories'] ?? [];
    $sBase = systemBase() . '/jurisdictions';
    $aBase = authorBase() . '/jurisdictions';

    // Resolution chain (author preferred). For exact matrix views, callers can
    // disable fallback so only the explicit jurisdiction key is considered.
    [$country, $region] = explode('/', $jKey . '/') + ['', ''];
    if ($includeFallback) {
        $chain = [
            'author:'   . $jKey                            => $aBase . '/' . $jKey,
            'author:'   . ($country ? $country . '/default' : '') => $aBase . '/' . ($country ? $country . '/default' : ''),
            'author:global/default'                        => $aBase . '/global/default',
            'system:'   . $jKey                            => $sBase . '/' . $jKey,
            'system:'   . ($country ? $country . '/default' : '') => $sBase . '/' . ($country ? $country . '/default' : ''),
            'system:global/default'                        => $sBase . '/global/default',
        ];
    } else {
        $chain = [
            'author:' . $jKey => $aBase . '/' . $jKey,
            'system:' . $jKey => $sBase . '/' . $jKey,
        ];
    }

    // Adaptive Topic storage is canonical {sub_key}.md.
    $inventory = [];
    foreach ($categories as $cat => $catData) {
        $keys = array_keys($catData['topic_keys'] ?? []);
        foreach ($keys as $sub) {
            $topicKey = $cat . '/' . $sub;
            $found    = null;
            $tier     = null;
            foreach ($chain as $tierLabel => $dir) {
                if (!$dir) continue;
                $baseCandidate = $dir . '/' . $cat . '/' . $sub . '.md';
                if (file_exists($baseCandidate)) {
                    $found = $baseCandidate;
                    $tier  = $tierLabel;
                    break;
                }
            }
            $inventory[] = [
                'topic_key'   => $topicKey,
                'category'    => $cat,
                'sub_key'     => $sub,
                'description' => topicDescriptionWithFallback($topicKey, (string)($catData['topic_keys'][$sub] ?? '')),
                'found'       => $found !== null,
                'tier'        => $tier,          // e.g. "author:us/ca" or "system:global/default"
                'full_path'   => $found,         // absolute path on server (not sent to client)
                'has_author'  => file_exists($aBase . '/' . $jKey . '/' . $cat . '/' . $sub . '.md'),
            ];
        }
    }
    return $inventory;
}

function manifestTopicKeys(): array
{
    $manifest = loadManifest();
    $categories = is_array($manifest['topic_categories'] ?? null) ? $manifest['topic_categories'] : [];
    $topicKeys = [];
    foreach ($categories as $cat => $catData) {
        foreach ((array)($catData['topic_keys'] ?? []) as $sub => $_desc) {
            $topicKeys[] = (string)$cat . '/' . (string)$sub;
        }
    }
    return $topicKeys;
}

/**
 * Subjects an active source is on file for, unless the source's own record says it does not govern the subject. This is
 * what "has an authoritative source" means everywhere (the readiness counts and the Topics tab's badge); a relevance
 * check flag alone is not, since it marks few sourced subjects relevant.
 *
 * @return array<string,true>
 */
function sourceLinkedTopics(array $rules): array
{
    $topics = [];
    foreach ((array)($rules['sources'] ?? []) as $source) {
        if (!is_array($source) || (string)($source['admission_status'] ?? '') === 'rejected') continue;
        foreach ((array)($source['topic_keys'] ?? []) as $key) {
            if (($source['topic_discovery'][$key]['governs_topic'] ?? '') === 'no') continue;
            $topics[(string)$key] = true;
        }
    }
    return $topics;
}

/**
 * Per-jurisdiction/layer readiness summary for the Sources & Review table.
 *
 * 'Authority' = how many manifest topics have at least one source the AI evidence
 * pass affirmatively matched (source_evidence.is_relevant) - low authority is
 * expected/legitimate for jurisdictions that rely on nation/global fallback text,
 * not a defect to fix.
 *
 * 'Readiness' buckets each manifest topic into exactly one state:
 *   green  = this jurisdiction's own Adaptive Topic file exists and is not older
 *            than the newest source verification (or overall last_verified) -
 *            i.e. generated, activated (written to disk), and current.
 *   amber  = file exists but predates the newest source verification AND the
 *            package's own annual review status is 'overdue' - a rescan ahead
 *            of the review cycle should not itself raise an alarm.
 *   blue   = no file yet, but a synthesis record was accepted and is only waiting
 *            to be written to disk (accepted != applied - see applyAcceptedChanges).
 *   inherit= no file here, but a parent tier (nation, then global) has one, so
 *            LegalPackageResolver already serves this topic correctly. This is a
 *            legitimate finished state, not a gap: writing a local copy would
 *            permanently shadow the parent tier and block every later improvement
 *            to it from reaching this jurisdiction.
 *   gray   = nothing generated for this topic at any tier.
 *
 * Freshness never compares file text against the AI's canonical/accepted text -
 * an author manually tweaking generated language is presumed to be an
 * improvement, not something to flag. The "confirmed at" timestamp used to
 * beat $sourceWatermark is the later of the file's own mtime (covers manual
 * edits) or the most recent accepted/accepted_with_edits synthesis check for
 * that topic (covers the AI re-checking against newer sources and, because a
 * change-detection gate found nothing substantive to rewrite, leaving the file
 * untouched on disk).
 */

function jurisdictionReadinessSummary(string $jKey, string $layer, array $topicKeys, array $rules, string $effectiveLastVerified, string $reviewStatus): array
{
    $total = count($topicKeys);
    $base = $layer === 'system' ? systemBase() : authorBase();
    if ($base === '' || $total === 0) {
        return [
            'authority_count' => 0,
            'ready_green' => 0,
            'ready_amber' => 0,
            'ready_blue' => 0,
            'ready_inherited' => 0,
            'ready_gray' => $total,
            'ready_pending' => 0,
            'review_pending' => 0,
        ];
    }

    // Newest known source-verification signal for this jurisdiction: the latest
    // per-source last_verified stamp, falling back to the jurisdiction-level
    // last_verified when no per-source dates exist.
    $sourceWatermark = 0;
    foreach ((array)($rules['sources'] ?? []) as $source) {
        if (!is_array($source)) continue;
        $stamp = trim((string)($source['last_verified'] ?? ''));
        if ($stamp === '') continue;
        $ts = strtotime($stamp);
        if ($ts !== false && $ts > $sourceWatermark) $sourceWatermark = $ts;
    }
    if ($sourceWatermark === 0 && $effectiveLastVerified !== '') {
        $ts = strtotime($effectiveLastVerified);
        if ($ts !== false) $sourceWatermark = $ts;
    }

    $run = loadCheckRun($jKey, $layer);
    $records = is_array($run['records'] ?? null) ? $run['records'] : [];
    $authorityTopics = [];
    $acceptedNotApplied = [];
    $pendingReview = [];
    $pendingAnyDraft = [];
    $topicConfirmedAt = [];
    foreach ($records as $record) {
        if (!is_array($record)) continue;
        $topicKey = trim((string)($record['entity']['topic_key'] ?? ''));
        if ($topicKey === '') continue;
        $stage = strtolower(trim((string)($record['record_stage'] ?? 'synthesis')));
        // Evidence records never confer authority: a keyword match can flag a subject no source is filed under, and
        // generation drafts only subjects with a tagged source, so counting the flag left subjects nothing could draft.
        if ($stage === 'evidence') continue;
        $decision = (string)($record['decision'] ?? '');
        // A draft for a subject that has lost its last source can never be written (applying it is refused), so it is
        // no work for anyone: counting it left 'Write 1 accepted topic' and 'Review 1 drafted topic' on the table for good.
        $unwritable = !str_ends_with($jKey, '/default') && jurisdictionTopicLostItsSource($rules, $topicKey);
        // Every draft the Topics review panel lists as pending, whether or not the topic already has a
        // written file (a regenerated topic does): that is the count a reviewer faces.
        if ($decision === 'deferred' && !$unwritable) {
            $pendingAnyDraft[$topicKey] = true;
        }
        // A drafted-but-undecided record is generated work, not "not started" - distinct
        // from acceptedNotApplied below, which counts only decided-and-accepted drafts.
        if ($decision === 'deferred' && !$unwritable && trim((string)($record['recommended_text'] ?? '')) !== '') {
            $pendingReview[$topicKey] = true;
        }
        if ($decision !== 'accepted' && $decision !== 'accepted_with_edits') continue;
        if (empty($record['auto_applied']) && !$unwritable) {
            $acceptedNotApplied[$topicKey] = true;
        }
        // Newest of when the AI checked and when the decision was recorded -
        // whichever is later is the last time this topic was confirmed fine.
        $checkedTs = strtotime((string)($record['checked_at'] ?? '')) ?: 0;
        $reviewedTs = strtotime((string)($record['reviewed_at'] ?? '')) ?: 0;
        $confirmedTs = max($checkedTs, $reviewedTs);
        if ($confirmedTs > ($topicConfirmedAt[$topicKey] ?? 0)) {
            $topicConfirmedAt[$topicKey] = $confirmedTs;
        }
    }

    // A subject an admitted source is on file for has authority even if no check has run since: a whole-act reading
    // admits sources without one, and Indiana (12 sourced subjects) and Tennessee (16) read 0 until it was counted here.
    $authorityTopics += sourceLinkedTopics($rules);

    $owedTopics = [];
    $green = 0;
    $amber = 0;
    $blue = 0;
    $inherited = 0;
    $gray = 0;
    $pending = 0;
    $canFlagStale = ($reviewStatus === 'overdue');

    // Same order LegalPackageResolver::fallbackChain() walks, so "inherited" here means
    // exactly what the resolver will actually serve at generation time.
    [$country, $region] = array_pad(explode('/', $jKey, 2), 2, 'default');
    $parentKeys = [];
    if ($region !== 'default') $parentKeys[] = $country . '/default';
    if ($jKey !== 'global/default') $parentKeys[] = 'global/default';

    foreach ($topicKeys as $topicKey) {
        if (!str_contains($topicKey, '/')) {
            $gray++;
            continue;
        }
        [$cat, $sub] = explode('/', $topicKey, 2);
        $full = $base . '/jurisdictions/' . $jKey . '/' . $cat . '/' . $sub . '.md';
        if (is_file($full)) {
            // Out of date by the same rule drafting applies (topicTextStaleReason()), so the step's count is what a click drafts.
            if (topicTextStaleReason($rules, $topicKey, (string)@file_get_contents($full)) !== '') {
                $amber++;
                $owedTopics[] = $topicKey;
            } else {
                $green++;
            }
        } elseif (!empty($acceptedNotApplied[$topicKey])) {
            $blue++;
        } elseif (!empty($pendingReview[$topicKey])) {
            $pending++;
        } else {
            $servedByParent = false;
            foreach ($parentKeys as $parentKey) {
                if (is_file($base . '/jurisdictions/' . $parentKey . '/' . $cat . '/' . $sub . '.md')) {
                    $servedByParent = true;
                    break;
                }
            }
            // Parent text is a finished answer only where this state has no law of its own to
            // apply. With a source of its own on file, it is general guidance standing in for
            // text not written yet (us/tx: 22 sourced subjects, none written, read "Up to date").
            if ($servedByParent && empty($authorityTopics[$topicKey])) {
                $inherited++;
            } else {
                $gray++;
                $owedTopics[] = $topicKey;
            }
        }
    }

    return [
        'authority_count' => count(array_intersect_key($authorityTopics, array_flip($topicKeys))),
        // Overlaps the buckets above: ready_pending only holds topics with no written file.
        'review_pending' => count(array_intersect_key($pendingAnyDraft, array_flip($topicKeys))),
        'ready_green' => $green,
        'ready_amber' => $amber,
        'ready_blue' => $blue,
        'ready_inherited' => $inherited,
        'ready_gray' => $gray,
        // The subjects behind 'not started' and 'stale', so a person can see what the step would draft.
        'owed_topics' => $owedTopics,
        'ready_pending' => $pending,
    ];
}

/**
 * Build exactly one canonical Adaptive Topic per topic key for a jurisdiction.
 */
function buildUnifiedCanonicalInventory(string $jKey, bool $includeFallback = true): array
{
    $manifest  = loadManifest();
    $categories = $manifest['topic_categories'] ?? [];
    $sBase = systemBase() . '/jurisdictions';
    $aBase = authorBase() . '/jurisdictions';

    [$country] = explode('/', $jKey . '/') + [''];
    if ($includeFallback) {
        $chain = [
            'author:'   . $jKey                            => $aBase . '/' . $jKey,
            'author:'   . ($country ? $country . '/default' : '') => $aBase . '/' . ($country ? $country . '/default' : ''),
            'author:global/default'                        => $aBase . '/global/default',
            'system:'   . $jKey                            => $sBase . '/' . $jKey,
            'system:'   . ($country ? $country . '/default' : '') => $sBase . '/' . ($country ? $country . '/default' : ''),
            'system:global/default'                        => $sBase . '/global/default',
        ];
    } else {
        $chain = [
            'author:' . $jKey => $aBase . '/' . $jKey,
            'system:' . $jKey => $sBase . '/' . $jKey,
        ];
    }

    $inventory = [];
    foreach ($categories as $cat => $catData) {
        $keys = array_keys($catData['topic_keys'] ?? []);
        foreach ($keys as $sub) {
            $topicKey = $cat . '/' . $sub;
            $found  = null;
            $tier   = null;

            foreach ($chain as $tierLabel => $dir) {
                if (!$dir) continue;
                $baseCandidate = $dir . '/' . $cat . '/' . $sub . '.md';
                if (file_exists($baseCandidate)) {
                    $found = $baseCandidate;
                    $tier  = $tierLabel;
                    break;
                }
            }

            $inventory[] = [
                'topic_key'   => $topicKey,
                'category'    => $cat,
                'sub_key'     => $sub,
                'description' => topicDescriptionWithFallback($topicKey, (string)($catData['topic_keys'][$sub] ?? '')),
                'found'       => $found !== null,
                'tier'        => $tier,
                'full_path'   => $found,
                'type'        => $found !== null ? 'adaptive_topic' : null,
                'has_author'  => file_exists($aBase . '/' . $jKey . '/' . $cat . '/' . $sub . '.md'),
            ];
        }
    }
    return $inventory;
}

function legalCanonicalFilename(string $sub, string $contextKey = ''): string
{
    // Canonical current model: single Adaptive Topic file per topic key.
    return $sub . '.md';
}

function resolveLegalFilePath(string $base, string $jKey, string $topicKey, string $contextKey = ''): array
{
    $parts = explode('/', $topicKey);
    if (count($parts) !== 2) {
        return ['error' => 'Invalid topic_key format.'];
    }

    [$cat, $sub] = $parts;

    $canonicalRel = 'jurisdictions/' . $jKey . '/' . $cat . '/' . legalCanonicalFilename($sub, '');
    $canonicalFull = safePath($base, $canonicalRel);
    if ($canonicalFull !== false && file_exists($canonicalFull)) {
        return ['full' => $canonicalFull, 'rel' => $canonicalRel, 'cat' => $cat, 'sub' => $sub, 'isCanonical' => true, 'context_key' => ''];
    }

    return ['full' => null, 'rel' => $canonicalRel, 'cat' => $cat, 'sub' => $sub, 'isCanonical' => true, 'context_key' => ''];
}

/** Return template roots to scan for insert usage. */
function dependencyTemplateRoots(): array
{
    $roots = [];

    $uid = (int)($_SESSION['uid'] ?? 0);
    if ($uid > 0) {
        $authorTemplates = __DIR__ . '/../authorfiles/' . $uid . '/templates';
        if (is_dir($authorTemplates)) {
            $roots[] = ['scope' => 'author', 'path' => realpath($authorTemplates) ?: $authorTemplates];
        }
    }

    $systemTemplates = __DIR__ . '/../publications/authors/' . OUR_AUTHOR_ID . '/templates';
    if (is_dir($systemTemplates)) {
        $roots[] = ['scope' => 'system', 'path' => realpath($systemTemplates) ?: $systemTemplates];
    }

    return $roots;
}

/** Parse legal content references from markdown-like content. */
function parseLegalReferences(string $content): array
{
    $refs = [];
    $lines = preg_split('/\r\n|\n|\r/', $content);
    foreach ($lines as $idx => $line) {
        // Context-topic references.
        if (preg_match_all('/\{adaptiveTopic\("([^"]+)"\)\}/', $line, $mInsert, PREG_SET_ORDER)) {
            foreach ($mInsert as $hit) {
                $refs[] = [
                    // Keep stable field names used by reporting records.
                    'kind' => 'snippet',
                    'topic_key' => (string)$hit[1],
                    'line' => $idx + 1,
                    'variant' => 'insert',
                    'fallback_key' => '',
                    'context_key' => '',
                ];
            }
        }
    }
    return $refs;
}

/** Parse legal content references from a single line of template text. */
function parseLegalReferencesFromLine(string $line, string $topicKeyFilter = ''): array
{
    $refs = [];
    if (preg_match_all('/\{adaptiveTopic\("([^"]+)"\)\}/', $line, $mInsert, PREG_SET_ORDER)) {
        foreach ($mInsert as $hit) {
            $hitTopic = (string)($hit[1] ?? '');
            if ($topicKeyFilter !== '' && $hitTopic !== $topicKeyFilter) {
                continue;
            }
            $refs[] = [
                // Keep stable field names used by reporting records.
                'kind' => 'snippet',
                'topic_key' => $hitTopic,
                'expression' => (string)($hit[0] ?? ''),
                'variant' => 'insert',
                'fallback_key' => '',
                'context_key' => '',
            ];
        }
    }

    return $refs;
}

/** Parse legal references from one line and attach a stable occurrence key. */
function parseLegalReferencesFromLineWithOccurrence(string $line, string $documentId, int $lineNumber, string $jurisdiction = '', string $topicKeyFilter = ''): array
{
    $refs = parseLegalReferencesFromLine($line, $topicKeyFilter);
    foreach ($refs as &$ref) {
        $topic = (string)($ref['topic_key'] ?? '');
        $contextKey = normalizeContextKey((string)($ref['context_key'] ?? ''));
        $ref['occurrence_key'] = buildInsertOccurrenceKey($documentId, $lineNumber, $topic, $contextKey, $jurisdiction);
    }
    unset($ref);
    return $refs;
}

/** Build resolved legal content previews for references embedded in preview lines. */
function buildResolvedLegalPreviews(array $rows, string $topicKeyFilter = '', string $forcedJurisdiction = '', string $documentId = 'preview:unknown', string $templatePath = ''): array
{
    $author = authorBase();
    $system = systemBase();
    if ($author === '' && $system === '') {
        return $rows;
    }

    $resolver = new LegalPackageResolver($author, $system);
    $forcedJKey = preg_replace('/[^a-z0-9_\-\/]/', '', strtolower(trim($forcedJurisdiction)));
    $jKey = $forcedJKey !== '' ? $forcedJKey : ownJurisdiction();

    foreach ($rows as &$row) {
        $lineText = (string)($row['text'] ?? '');
        $lineNo = (int)($row['line'] ?? 0);
        $refs = parseLegalReferencesFromLineWithOccurrence($lineText, $documentId, $lineNo, $jKey, $topicKeyFilter);
        if (empty($refs)) {
            $row['resolved_refs'] = [];
            continue;
        }

        $resolved = [];
        foreach ($refs as $ref) {
            $kind = (string)($ref['kind'] ?? 'snippet');
            $hitTopic = (string)($ref['topic_key'] ?? '');
            $occurrenceKey = (string)($ref['occurrence_key'] ?? '');
            $refContextKey = normalizeContextKey((string)($ref['context_key'] ?? ''));
            $fallbackKey = (string)($ref['fallback_key'] ?? '');
            $resolvedMeta = null;
            if ($refContextKey === 'occurrence') {
                $resolvedMeta = $resolver->contentWithMeta($hitTopic, $jKey, $fallbackKey);
            }
            $currentVersion = ($resolvedMeta !== null)
                ? (string)($resolvedMeta['version'] ?? $resolver->version($hitTopic, $jKey))
                : $resolver->version($hitTopic, $jKey);
            $currentSourceHash = ($resolvedMeta !== null)
                ? (string)($resolvedMeta['source_hash'] ?? '')
                : '';

            $cacheHit = false;
            $cached = [];
            if ($refContextKey === 'occurrence' && $occurrenceKey !== '') {
                $cached = loadOccurrenceCache($occurrenceKey);
                $cacheHit = isOccurrenceCacheUsable($cached, [
                    'topic_key' => $hitTopic,
                    'jurisdiction' => $jKey,
                    'line_hash' => hash('sha256', $lineText),
                    'template_path' => $templatePath,
                    'context_key' => 'occurrence',
                    'version' => $currentVersion,
                    'source_hash' => $currentSourceHash,
                ]);
            }

            if ($cacheHit) {
                $content = (string)($cached['resolved_content'] ?? '');
                $version = (string)($cached['version'] ?? $currentVersion);
            } else {
                if ($resolvedMeta !== null) {
                    $content = (string)($resolvedMeta['content'] ?? '');
                    $version = $currentVersion;
                } else {
                    $content = $resolver->content($hitTopic, $jKey);
                    $version = $currentVersion;
                }

                if ($refContextKey === 'occurrence' && $occurrenceKey !== '') {
                    saveOccurrenceCache($occurrenceKey, [
                        'occurrence_key' => $occurrenceKey,
                        'document_id' => $documentId,
                        'template_path' => $templatePath,
                        'line' => $lineNo,
                        'line_hash' => hash('sha256', $lineText),
                        'topic_key' => $hitTopic,
                        'context_key' => 'occurrence',
                        'jurisdiction' => $jKey,
                        'resolved_content' => (string)$content,
                        'resolved_content_hash' => hash('sha256', (string)$content),
                        'version' => (string)$version,
                        'source_hash' => $currentSourceHash,
                        'resolved_path' => (string)($resolvedMeta['resolved_path'] ?? ''),
                        'generated_at' => date('c'),
                        'generator' => 'resolver-fallback',
                        'cache_schema' => 'occ-v1',
                    ]);
                }
            }

            // Derive actual resolved jurisdiction from version label when available,
            // e.g. "us.default v1.0 eff.2025-01-01" -> "us/default".
            $resolvedJurisdiction = $jKey;
            if (preg_match('/^([a-z0-9]+)\.([a-z0-9_\-]+)\s+v/i', (string)$version, $vm)) {
                $resolvedJurisdiction = strtolower($vm[1] . '/' . $vm[2]);
            }

            $resolved[] = [
                'kind' => $kind,
                'topic_key' => $hitTopic,
                'expression' => (string)($ref['expression'] ?? ''),
                'occurrence_key' => (string)($ref['occurrence_key'] ?? ''),
                'resolved_content' => (string)$content,
                'resolved' => trim((string)$content) !== '',
                'cache_hit' => $cacheHit,
                'jurisdiction' => $jKey,
                'resolved_jurisdiction' => $resolvedJurisdiction,
                'version' => $version,
            ];
        }
        $row['resolved_refs'] = $resolved;
    }
    unset($row);

    return $rows;
}

/** Build bidirectional dependency index for templates and legal resources. */
function buildDependencyIndex(string $jurisdiction = ''): array
{
    $documents = [];
    $resources = []; // topic_key => aggregate

    $author = authorBase();
    $system = systemBase();
    $activeJKey = preg_replace('/[^a-z0-9_\-\/]/', '', strtolower(trim($jurisdiction)));
    if ($activeJKey === '') {
        $activeJKey = ownJurisdiction();
    }

    $fallbackChainFor = static function (string $jKey): array {
        $jKey = strtolower(trim($jKey));
        if ($jKey === '') $jKey = 'global/default';
        $chain = [$jKey];
        $parts = explode('/', $jKey, 2);
        $country = $parts[0] ?? 'global';
        $region = $parts[1] ?? 'default';
        if ($region !== 'default') {
            $chain[] = $country . '/default';
        }
        if (!in_array('global/default', $chain, true)) {
            $chain[] = 'global/default';
        }
        return array_values(array_unique($chain));
    };

    $resolveReferenceJurisdiction = static function (string $topicKey, string $jKey) use ($author, $system, $fallbackChainFor): string {
        // Resolve by jurisdiction tier only.
        $cleanTopic = preg_replace('/[^a-zA-Z0-9_\-\/]/', '', (string)$topicKey);
        if ($cleanTopic === '' || str_contains($cleanTopic, '..') || str_starts_with($cleanTopic, '/')) {
            return $jKey;
        }

        $suffixes = [
            ['topic' => $cleanTopic, 'suffix' => '.md'],
        ];

        $layers = [];
        if ($author !== '') $layers[] = rtrim($author, '/');
        if ($system !== '') $layers[] = rtrim($system, '/');
        if (empty($layers)) return $jKey;

        foreach ($layers as $base) {
            foreach ($fallbackChainFor($jKey) as $fKey) {
                $dir = $base . '/jurisdictions/' . $fKey . '/';
                foreach ($suffixes as $def) {
                    $path = $dir . $def['topic'] . $def['suffix'];
                    if (is_readable($path)) {
                        return $fKey;
                    }
                }
            }
        }

        return $jKey;
    };

    foreach (dependencyTemplateRoots() as $rootInfo) {
        $scope = $rootInfo['scope'];
        $root = $rootInfo['path'];
        if (!is_dir($root)) continue;

        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)
        );

        foreach ($it as $file) {
            if (!$file->isFile()) continue;
            $ext = strtolower(pathinfo($file->getFilename(), PATHINFO_EXTENSION));
            if (!in_array($ext, ['md', 'rmd'], true)) continue;

            $base = $file->getBasename();
            if (preg_match('/copy|exper/i', $base)) continue;

            $fullPath = $file->getPathname();
            $content = @file_get_contents($fullPath);
            if ($content === false || $content === '') continue;

            $refs = parseLegalReferences($content);
            if (count($refs) === 0) continue;

            $rel = ltrim(str_replace($root, '', $fullPath), '/');
            $docId = $scope . ':' . str_replace('\\', '/', $rel);

            $linesByNumber = preg_split('/\r\n|\n|\r/', $content);
            if (!is_array($linesByNumber)) {
                $linesByNumber = [];
            }

            $refCount = 0;
            $references = [];
            $topics = [];
            $topicsMeta = [];
            foreach ($refs as $r) {
                $resolvedJurisdiction = $resolveReferenceJurisdiction((string)($r['topic_key'] ?? ''), $activeJKey);

                $refCount++;
                $topics[$r['topic_key']] = true;

                $references[] = [
                    'topic_key' => $r['topic_key'],
                    'kind' => $r['kind'],
                    'line' => (int)($r['line'] ?? 0),
                    'context_key' => normalizeContextKey((string)($r['context_key'] ?? '')),
                    'occurrence_key' => buildInsertOccurrenceKey(
                        $docId,
                        (int)($r['line'] ?? 0),
                        (string)($r['topic_key'] ?? ''),
                        normalizeContextKey((string)($r['context_key'] ?? '')),
                        $activeJKey
                    ),
                    'resolved_jurisdiction' => $resolvedJurisdiction,
                ];

                if (!isset($topicsMeta[$r['topic_key']])) {
                    $topicsMeta[$r['topic_key']] = [
                        'topic_key' => $r['topic_key'],
                        'lines' => [],
                        'refs' => 0,
                    ];
                }
                $topicsMeta[$r['topic_key']]['lines'][] = (int)($r['line'] ?? 0);
                $topicsMeta[$r['topic_key']]['refs']++;

                if (!isset($resources[$r['topic_key']])) {
                    $resources[$r['topic_key']] = [
                        'topic_key' => $r['topic_key'],
                        'docs' => [],
                        'ref_count' => 0,
                        'refs' => 0,
                    ];
                }
                $resources[$r['topic_key']]['ref_count']++;
                $resources[$r['topic_key']]['refs']++;

                if (!isset($resources[$r['topic_key']]['docs'][$docId])) {
                    $resources[$r['topic_key']]['docs'][$docId] = [
                        'document_id' => $docId,
                        'scope' => $scope,
                        'path' => str_replace('\\', '/', $rel),
                        'lines' => [],
                        'references' => [],
                        'ref_count' => 0,
                        'refs' => 0,
                    ];
                }
                $resources[$r['topic_key']]['docs'][$docId]['lines'][] = (int)($r['line'] ?? 0);
                $resources[$r['topic_key']]['docs'][$docId]['references'][] = [
                    'topic_key' => $r['topic_key'],
                    'kind' => $r['kind'],
                    'line' => (int)($r['line'] ?? 0),
                    'context_key' => normalizeContextKey((string)($r['context_key'] ?? '')),
                    'occurrence_key' => buildInsertOccurrenceKey(
                        $docId,
                        (int)($r['line'] ?? 0),
                        (string)($r['topic_key'] ?? ''),
                        normalizeContextKey((string)($r['context_key'] ?? '')),
                        $activeJKey
                    ),
                    'resolved_jurisdiction' => $resolvedJurisdiction,
                ];
                $resources[$r['topic_key']]['docs'][$docId]['ref_count']++;
                $resources[$r['topic_key']]['docs'][$docId]['refs']++;
            }

            foreach ($topicsMeta as &$tm) {
                $tm['lines'] = array_values(array_unique(array_filter($tm['lines'])));
                sort($tm['lines'], SORT_NUMERIC);
            }
            unset($tm);

            usort($references, function ($a, $b) {
                $r = ($a['line'] ?? 0) <=> ($b['line'] ?? 0);
                if ($r !== 0) return $r;
                return strcasecmp($a['topic_key'] ?? '', $b['topic_key'] ?? '');
            });

            $topicSummaries = array_values($topicsMeta);
            usort($topicSummaries, function ($a, $b) {
                return strcasecmp($a['topic_key'] ?? '', $b['topic_key'] ?? '');
            });

            $documents[] = [
                'document_id' => $docId,
                'scope' => $scope,
                'path' => str_replace('\\', '/', $rel),
                'reference_count' => count($refs),
                'refs' => $refCount,
                'unique_topics_count' => count($topics),
                'topics' => array_values(array_keys($topics)),
                'references' => $references,
                'topics_summary' => $topicSummaries,
            ];
        }
    }

    // Normalize resources docs set into sorted arrays and add docs_count.
    $resourceRows = [];
    foreach ($resources as $r) {
        $docs = array_values($r['docs']);
        foreach ($docs as &$doc) {
            $doc['lines'] = array_values(array_unique(array_filter($doc['lines'] ?? [])));
            sort($doc['lines'], SORT_NUMERIC);
            if (!empty($doc['references']) && is_array($doc['references'])) {
                usort($doc['references'], static function ($a, $b) {
                    $r = ((int)($a['line'] ?? 0)) <=> ((int)($b['line'] ?? 0));
                    if ($r !== 0) return $r;
                    return strcasecmp((string)($a['topic_key'] ?? ''), (string)($b['topic_key'] ?? ''));
                });
            }
        }
        unset($doc);

        usort($docs, function ($a, $b) {
            return strcasecmp($a['document_id'] ?? '', $b['document_id'] ?? '');
        });

        $r['documents'] = $docs;
        $r['document_ids'] = array_values(array_map(function ($d) {
            return (string)($d['document_id'] ?? '');
        }, $docs));
        $r['docs_count'] = count($docs);
        unset($r['docs']);
        $resourceRows[] = $r;
    }

    usort($documents, function ($a, $b) {
        $r = ($b['reference_count'] ?? 0) <=> ($a['reference_count'] ?? 0);
        if ($r !== 0) return $r;
        return strcasecmp($a['document_id'] ?? '', $b['document_id'] ?? '');
    });

    usort($resourceRows, function ($a, $b) {
        $r = ($b['docs_count'] ?? 0) <=> ($a['docs_count'] ?? 0);
        if ($r !== 0) return $r;
        return strcasecmp($a['topic_key'] ?? '', $b['topic_key'] ?? '');
    });

    return [
        'documents' => $documents,
        'resources' => $resourceRows,
        'summary' => [
            'documents_count' => count($documents),
            'resources_count' => count($resourceRows),
        ],
    ];
}

/** Return dependency index with lightweight file cache to avoid repeated full scans. */
function getDependencyIndexCached(bool $force = false, string $jurisdiction = ''): array
{
    $cacheDir = systemBase() . '/cache';
    if (!is_dir($cacheDir)) {
        @mkdir($cacheDir, 0775, true);
    }

    $uid = (int)($_SESSION['uid'] ?? 0);
    $jKey = preg_replace('/[^a-z0-9_\-\/]/', '', strtolower(trim($jurisdiction)));
    if ($jKey === '') {
        $jKey = ownJurisdiction();
    }
    $cacheFile = $cacheDir . '/dependency_index_uid_' . $uid . '_j_' . str_replace('/', '__', $jKey) . '.json';
    $ttlSeconds = 300; // 5 minutes

    if (!$force && is_file($cacheFile)) {
        $age = time() - (int)@filemtime($cacheFile);
        if ($age >= 0 && $age <= $ttlSeconds) {
            $raw = @file_get_contents($cacheFile);
            if ($raw !== false) {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    return $decoded;
                }
            }
        }
    }

    $data = buildDependencyIndex($jKey);
    @file_put_contents($cacheFile, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    return $data;
}

function getDependencyScopeRoot(string $scope): string
{
    foreach (dependencyTemplateRoots() as $rootInfo) {
        if (($rootInfo['scope'] ?? '') === $scope) {
            return (string)($rootInfo['path'] ?? '');
        }
    }
    return '';
}

function getTemplateReferencePreview(string $scope, string $relPath, int $line, string $topicKey = '', int $radius = 8, string $jurisdiction = ''): array
{
    $scope = ($scope === 'system') ? 'system' : 'author';

    $cleanRel = ltrim(str_replace('..', '', str_replace('\\', '/', $relPath)), '/');

    // Tolerate document_id-shaped input like "author:path/to/file.md".
    if (preg_match('/^(author|system):(.*)$/i', $cleanRel, $m)) {
        $cleanRel = ltrim((string)($m[2] ?? ''), '/');
    }

    // Tolerate callers that include "templates/" prefix.
    if (str_starts_with($cleanRel, 'templates/')) {
        $cleanRel = ltrim(substr($cleanRel, strlen('templates/')), '/');
    }

    if ($cleanRel === '') {
        return ['error' => 'Invalid template path.'];
    }

    $ext = strtolower(pathinfo($cleanRel, PATHINFO_EXTENSION));
    if (!in_array($ext, ['md', 'rmd'], true)) {
        error_log('legal_maint preview rejected non-markdown path: ' . $cleanRel);
        return ['error' => 'Only markdown templates can be previewed.'];
    }

    // Resolve requested scope first, then alternate scope, then all known
    // template roots. This avoids stale link/session-root mismatches while
    // preserving strict path containment checks.
    $realPath = false;
    $resolvedScope = $scope;

    $candidateRoots = [];
    $seenRoots = [];

    $appendRoot = static function (string $rootPath, string $rootScope) use (&$candidateRoots, &$seenRoots): void {
        $realRoot = realpath($rootPath);
        if ($realRoot === false || !is_dir($realRoot)) {
            return;
        }
        if (isset($seenRoots[$realRoot])) {
            return;
        }
        $seenRoots[$realRoot] = true;
        $candidateRoots[] = ['scope' => $rootScope, 'root' => $realRoot];
    };

    $primaryRoot = getDependencyScopeRoot($scope);
    if ($primaryRoot !== '') {
        $appendRoot($primaryRoot, $scope);
    }

    $altScope = $scope === 'author' ? 'system' : 'author';
    $altRoot = getDependencyScopeRoot($altScope);
    if ($altRoot !== '') {
        $appendRoot($altRoot, $altScope);
    }

    // Session-independent discovery for robustness in admin flows.
    foreach (glob(__DIR__ . '/../authorfiles/*/templates', GLOB_ONLYDIR) ?: [] as $root) {
        $appendRoot($root, 'author');
    }
    foreach (glob(__DIR__ . '/../publications/authors/*/templates', GLOB_ONLYDIR) ?: [] as $root) {
        $appendRoot($root, 'system');
    }

    foreach ($candidateRoots as $entry) {
        $root = (string)($entry['root'] ?? '');
        if ($root === '') {
            continue;
        }
        $candidate = $root . '/' . $cleanRel;
        $candidateRealPath = realpath($candidate);
        if ($candidateRealPath !== false && strpos($candidateRealPath, $root) === 0 && is_file($candidateRealPath)) {
            $realPath = $candidateRealPath;
            $resolvedScope = (string)($entry['scope'] ?? $scope);
            break;
        }
    }

    if ($realPath === false) {
        error_log('legal_maint preview file not found: scope=' . $scope . ', relPath=' . $relPath . ', normalized=' . $cleanRel);
        return ['error' => 'Template file not found.'];
    }

    $content = @file_get_contents($realPath);
    if ($content === false) {
        return ['error' => 'Unable to read template file.'];
    }

    $rows = preg_split('/\r\n|\n|\r/', $content);
    $total = count($rows);
    $line = max(1, min(max(1, $total), $line));
    $radius = max(2, min(60, $radius));
    $start = max(1, $line - $radius);
    $end = min($total, $line + $radius);

    $lines = [];
    for ($n = $start; $n <= $end; $n++) {
        $text = (string)($rows[$n - 1] ?? '');
        $isTarget = ($n === $line);
        $hasTopicRef = false;
        if ($topicKey !== '') {
            $hasTopicRef = (bool)preg_match(
                '/\{(?:legal(?:Snippet|Section)\("' . preg_quote($topicKey, '/') . '"\)|adaptiveTopic\("' . preg_quote($topicKey, '/') . '"(?:\s*,\s*"[^"]+")?(?:\s*,\s*"[^"]+")?\))\}/',
                $text
            );
        }
        $lines[] = [
            'line' => $n,
            'text' => $text,
            'is_target' => $isTarget,
            'has_topic_ref' => $hasTopicRef,
        ];
    }

    $previewDocId = $resolvedScope . ':' . str_replace('\\', '/', $cleanRel);
    $lines = buildResolvedLegalPreviews($lines, $topicKey, $jurisdiction, $previewDocId, str_replace('\\', '/', $cleanRel));

    return [
        'ok' => true,
        'scope' => $resolvedScope,
        'path' => str_replace('\\', '/', $cleanRel),
        'topic_key' => $topicKey,
        'jurisdiction' => $jurisdiction !== '' ? strtolower($jurisdiction) : ownJurisdiction(),
        'line' => $line,
        'start_line' => $start,
        'end_line' => $end,
        'total_lines' => $total,
        'lines' => $lines,
    ];
}

// ============================================================================
// AI CHECK RUN STORAGE (Phase 1 skeleton)
// ============================================================================

function aiChecksDir(): string
{
    $dir = systemBase() . '/cache/ai_checks';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    return $dir;
}

function aiChecksFile(string $jKey, string $layer): string
{
    $safeJ = str_replace('/', '__', $jKey);
    $safeL = $layer === 'author' ? 'author' : 'system';
    return aiChecksDir() . '/' . $safeJ . '__' . $safeL . '.json';
}

// ============================================================================
// LAST-SAVED TIMESTAMP TRACKING
//
// Tracks when a Adaptive Topic file was last written, by ANY means (a direct
// manual Save in the editor, or Accepted/Accepted with Edits in the Review
// dialog) — clicking Save in either place is, in effect, approving that text,
// so there is one single "last saved" fact per topic/jurisdiction/layer/
// context, always overwritten by whichever save happened most recently.
// Independent of the AI check-run history so it works even for files that
// were never run through AI synthesis at all.
// ============================================================================

function lastSavedFile(string $jKey, string $layer): string
{
    $dir = systemBase() . '/cache/last_saved';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $safeJ = str_replace('/', '__', $jKey);
    $safeL = $layer === 'author' ? 'author' : 'system';
    return $dir . '/' . $safeJ . '__' . $safeL . '.json';
}

function lastSavedKey(string $topicKey, string $contextKey): string
{
    $ctx = normalizeContextKey($contextKey);
    return $ctx === '' ? $topicKey : ($topicKey . '|' . $ctx);
}

function recordLastSaved(string $jKey, string $layer, string $topicKey, string $contextKey): void
{
    $path = lastSavedFile($jKey, $layer);
    $map = [];
    if (is_file($path)) {
        $decoded = json_decode((string)@file_get_contents($path), true);
        if (is_array($decoded)) {
            $map = $decoded;
        }
    }
    $map[lastSavedKey($topicKey, $contextKey)] = date('c');
    @file_put_contents($path, json_encode($map, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
}

function getLastSaved(string $jKey, string $layer, string $topicKey, string $contextKey): string
{
    $path = lastSavedFile($jKey, $layer);
    if (is_file($path)) {
        $decoded = json_decode((string)@file_get_contents($path), true);
        $found = is_array($decoded) ? (string)($decoded[lastSavedKey($topicKey, $contextKey)] ?? '') : '';
        if ($found !== '') {
            return $found;
        }
    }

    // Fall back to the AI check-run history for accepts/activations that happened before this
    // sidecar existed, or for any run this function was never wired into. applied_at (when the
    // text was actually written to disk) is preferred over reviewed_at (when it was decided).
    $run = loadCheckRun($jKey, $layer);
    if (!empty($run) && is_array($run['records'] ?? null)) {
        $wantContext = normalizeContextKey($contextKey);
        foreach ($run['records'] as $record) {
            if (strtolower(trim((string)($record['record_stage'] ?? 'synthesis'))) === 'evidence') continue;
            $dec = (string)($record['decision'] ?? '');
            if ($dec !== 'accepted' && $dec !== 'accepted_with_edits') continue;
            if ((string)($record['entity']['topic_key'] ?? '') !== $topicKey) continue;
            if (normalizeContextKey((string)($record['context_key'] ?? '')) !== $wantContext) continue;
            return (string)($record['applied_at'] ?? $record['reviewed_at'] ?? '');
        }
    }

    return '';
}

/**
 * The source identities a jurisdiction currently has, for deciding whether a cached check
 * record still describes something real.
 */
function checkRunLiveSourceIdentities(string $jKey, string $layer): array
{
    static $cache = [];
    $cacheKey = $jKey . '|' . $layer;
    if (isset($cache[$cacheKey])) return $cache[$cacheKey];

    $base = $layer === 'system' ? systemBase() : authorBase();
    $rules = $base !== '' ? loadRulesJsonFromBase($jKey, $base) : [];

    $identities = ['groups' => [], 'signatures' => []];
    foreach ((array)($rules['sources'] ?? []) as $source) {
        if (!is_array($source)) continue;
        $identities['groups'][sourceDuplicateGroupKey($source)] = true;
        $signature = sourceCitationSignature((string)($source['citation'] ?? ''));
        if ($signature !== '') $identities['signatures'][$signature] = true;
    }

    return $cache[$cacheKey] = $identities;
}

/**
 * Whether a cached check record still refers to a source the jurisdiction actually has.
 *
 * Deliberately generous: an exact location+citation match OR the same primary statutory
 * reference is enough. A source whose URL was repaired, or whose citation was reformatted,
 * is still the same law, and discarding expensive synthesis over a cosmetic edit would be
 * worse than showing it.
 */
function checkRecordHasLiveSource(array $record, array $identities): bool
{
    $citation = (string)($record['source_evidence']['citation'] ?? '');
    $url = (string)($record['source_evidence']['url'] ?? '');
    if ($citation === '' && $url === '') return true; // Not source-scoped; nothing to orphan.

    if (isset($identities['groups'][sourceDuplicateGroupKey(['citation' => $citation, 'url' => $url])])) {
        return true;
    }

    $signature = sourceCitationSignature($citation);
    return $signature !== '' && isset($identities['signatures'][$signature]);
}

/** Splits records into those whose source still exists and those whose source is gone. */
function partitionCheckRecordsByLiveSource(string $jKey, string $layer, array $records): array
{
    if (!$records) return [[], []];

    $identities = checkRunLiveSourceIdentities($jKey, $layer);
    $live = $retired = [];
    foreach ($records as $record) {
        if (is_array($record) && !checkRecordHasLiveSource($record, $identities)) {
            $retired[] = $record;
            continue;
        }
        $live[] = $record;
    }

    return [$live, $retired];
}

function loadCheckRun(string $jKey, string $layer): array
{
    $path = aiChecksFile($jKey, $layer);
    if (!file_exists($path)) return [];
    $data = json_decode(file_get_contents($path), true);
    if (!is_array($data)) return [];

    // Sources can be replaced or cleared without anything telling this cache, which left it
    // describing a corpus that no longer existed — a jurisdiction with zero sources still
    // reported a full set of prior results. Retired records are set aside rather than
    // deleted, so paid synthesis survives and returns if its source does.
    [$live, $retired] = partitionCheckRecordsByLiveSource($jKey, $layer, (array)($data['records'] ?? []));
    if ($retired) {
        $data['records'] = $live;
        $data['retired_records'] = array_merge((array)($data['retired_records'] ?? []), $retired);

        // The run header describes a corpus that has since changed, so "completed" and its
        // timestamp would claim a verification that never covered the sources now on file.
        // 'last_source_index' is the dangerous one: it is a resume position into the old
        // source list and would resume at the wrong source. Kept under 'superseded_run'
        // for provenance; the UI falls back to "no run yet", which is the honest state.
        $superseded = [];
        foreach (['run_id', 'checked_at', 'updated_at', 'status', 'record_count', 'completed_count', 'total_count', 'last_source_index'] as $runField) {
            if (array_key_exists($runField, $data)) {
                $superseded[$runField] = $data[$runField];
                unset($data[$runField]);
            }
        }
        if ($superseded) {
            $superseded['superseded_because'] = 'sources changed after this run';
            $data['superseded_run'] = $superseded;
        }
    }

    // Marker debris from a generation that stopped mid-marker (a trailing "---", or a lone
    // "-") makes complete text read as truncated and blocks acceptance. Cleaned on load so
    // records already written to disk recover without a paid regeneration, and so the
    // reviewer never sees the stray character in the editor either.
    foreach ((array)($data['records'] ?? []) as $i => $record) {
        if (!is_array($record)) continue;

        foreach (['recommended_text', 'accepted_text'] as $field) {
            $value = (string)($record[$field] ?? '');
            if ($value === '') continue;
            $cleaned = \HOAKit\AI\AbstractAiClient::stripTrailingMarkerDebris($value);
            if ($cleaned !== $value) $data['records'][$i][$field] = $cleaned;
        }

        // The cap the debris caused outlives it too, so the draft is scored again by the rule it was drafted under.
        $rescored = checkRunRescoreRepairedDraft($data['records'][$i]);
        if ($rescored !== null) {
            $data['records'][$i]['confidence'] = $rescored;
            $data['records'][$i]['decision_notes'] = trim((string)($data['records'][$i]['decision_notes'] ?? '') . ' ' . CHECK_RUN_RESCORED_NOTE);
        }

        // The warning outlives the defect it describes: once the debris is gone the text is
        // complete, and leaving the sentence in place reports a problem that no longer exists.
        $notes = (string)($data['records'][$i]['decision_notes'] ?? '');
        if ($notes === '') continue;
        $subject = (string)($data['records'][$i]['accepted_text'] ?? '') !== ''
            ? (string)$data['records'][$i]['accepted_text']
            : (string)($data['records'][$i]['recommended_text'] ?? '');
        if ($subject === '' || \HOAKit\AI\AbstractAiClient::looksTruncated($subject)) continue;
        $cleanNotes = trim((string)preg_replace(
            '/\s*WARNING: the (?:generated|current) text (?:still )?appears truncated[^.]*\./i',
            '',
            $notes
        ));
        if ($cleanNotes !== $notes) $data['records'][$i]['decision_notes'] = $cleanNotes;
    }

    return $data;
}

const CHECK_RUN_RESCORED_NOTE = 'Confidence recalculated: a stray "---" left at the end of this draft made it read as cut off, which capped it at 0.3; the text is complete.';

/**
 * The confidence a draft awaiting review should carry once stray marker debris is gone, or null when it needs none.
 *
 * Drafting caps text that reads as cut off at 0.3. Until 2026-10-10 the model's own "---" above its confidence marker
 * was left on the draft, so complete drafts were capped (us/pa: 18 awaiting review), and loading later removed the
 * debris and its warning but kept the cap. Only an undecided draft at exactly 0.3 whose text is now complete is
 * re-scored, by AbstractAiClient::draftConfidence() with the source caps its notes record; a decided draft keeps the
 * score its reviewer saw. A draft written after the fix is never at 0.3 for this reason, and one already re-scored
 * carries the note, so this changes nothing on a second load.
 */
function checkRunRescoreRepairedDraft(array $record): ?float
{
    if (strtolower((string)($record['record_stage'] ?? 'synthesis')) !== 'synthesis') return null;
    if ((string)($record['decision'] ?? '') !== 'deferred') return null;
    if (abs((float)($record['confidence'] ?? -1) - 0.3) > 1e-9) return null;
    // Drafts from before the self-assessment existed were scored by older rules; their 0.3 cannot be read back.
    if (!array_key_exists('ai_self_confidence', $record)) return null;
    $notes = (string)($record['decision_notes'] ?? '');
    if (str_contains($notes, CHECK_RUN_RESCORED_NOTE)) return null;
    $text = (string)($record['recommended_text'] ?? '');
    if ($text === '' || \HOAKit\AI\AbstractAiClient::looksTruncated($text)) return null;

    $self = $record['ai_self_confidence'] === null ? null : (float)$record['ai_self_confidence'];
    $params = (array)($record['adaptive_topic_parameters'] ?? []);
    $confidence = \HOAKit\AI\AbstractAiClient::draftConfidence($text, $self, (int)($params['target_length_words_min'] ?? 0), (int)($params['target_length_words_max'] ?? 0));
    // The source caps buildRecommendationWithClaudeFallback() applies, read back from the warnings it wrote.
    if (empty($record['grounding_overridden'])) {
        if (str_contains($notes, 'could not fetch full text')) $confidence = min($confidence, 0.3);
        if (str_contains($notes, 'could not be matched to section')) $confidence = min($confidence, 0.6);
    }
    return abs($confidence - 0.3) > 1e-9 ? $confidence : null;
}
// per-source screening (link_checked_at) and the relevance run (checkRun.checked_at). The
// structural check (part of "Check Source Health") has no run date of its own to
// include - it is stateless, recomputed fresh from what is on file every time - so this is
// the most recent of its two sub-checks, which is what the Review table's "Health Check"
// column actually shows.
function jurisdictionLastHealthCheckAt(string $jKey, string $layer, array $rules): string
{
    $dates = [];
    foreach ((array)($rules['sources'] ?? []) as $source) {
        $at = trim((string)($source['link_checked_at'] ?? ''));
        if ($at !== '') $dates[] = $at;
    }
    $checkedAt = trim((string)(loadCheckRun($jKey, $layer)['checked_at'] ?? ''));
    if ($checkedAt !== '') $dates[] = $checkedAt;
    if (!$dates) return '';
    sort($dates);
    return (string)end($dates);
}

function saveCheckRun(string $jKey, string $layer, array $run): void
{
    $path = aiChecksFile($jKey, $layer);

    // Several callers build a fresh run array rather than passing the loaded one through, so
    // the retired set is derived here instead of relying on each call site. Copying it from
    // disk is not enough: retirement happens in memory at load time, so the first save after
    // a load would otherwise be what destroys the records.
    if (!isset($run['retired_records']) && file_exists($path)) {
        $existing = json_decode((string)file_get_contents($path), true);
        if (is_array($existing)) {
            [, $retired] = partitionCheckRecordsByLiveSource($jKey, $layer, (array)($existing['records'] ?? []));
            $carried = array_merge((array)($existing['retired_records'] ?? []), $retired);
            if ($carried) $run['retired_records'] = $carried;
        }
    }

    @file_put_contents($path, json_encode($run, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
}

function checkRunIsSameDay(array $run): bool
{
    $checkedAt = trim((string)($run['checked_at'] ?? ''));
    if ($checkedAt === '') return false;

    try {
        $runDate = new DateTimeImmutable($checkedAt);
        return $runDate->format('Y-m-d') === (new DateTimeImmutable('now'))->format('Y-m-d');
    } catch (Exception $e) {
        return false;
    }
}

function buildCheckRecordKey(array $item, string $type, ?int $sourceIndex = null, string $contextKey = '', string $recordStage = 'synthesis'): string
{
    $key = (string)($item['topic_key'] ?? '') . '|' . $type;
    $key .= '|ctx:' . normalizeContextKey($contextKey);
    $stage = strtolower(trim($recordStage));
    if ($stage !== 'evidence') {
        $stage = 'synthesis';
    }
    $key .= '|stage:' . $stage;
    if ($sourceIndex !== null) {
        $key .= '|src:' . $sourceIndex;
    }
    return $key;
}

function normalizeContextKey(string $contextKey): string
{
    $clean = strtolower(trim($contextKey));
    if ($clean === '') return '';
    $clean = preg_replace('/[^a-z0-9._\-]/', '', $clean);
    if ($clean === '' || $clean === '.' || $clean === '-') {
        return '';
    }
    return $clean;
}

function contextKeySlug(string $contextKey): string
{
    $normalized = normalizeContextKey($contextKey);
    $slug = preg_replace('/[^a-z0-9]+/', '-', $normalized);
    $slug = trim((string)$slug, '-');
    return $slug === '' ? 'general-standard' : $slug;
}

/** Build a stable occurrence key for an insert reference location. */
function buildInsertOccurrenceKey(string $documentId, int $lineNumber, string $topicKey, string $contextKey = '', string $jurisdiction = ''): string
{
    $jKey = strtolower(trim($jurisdiction));
    if ($jKey === '') {
        $jKey = ownJurisdiction();
    }
    return OccurrenceCache::buildOccurrenceKey($documentId, $lineNumber, $topicKey, $contextKey, $jKey, $jKey);
}

function occurrenceCacheDir(): string
{
    return OccurrenceCache::cacheDir(systemBase());
}

function occurrenceCacheFile(string $occurrenceKey): string
{
    return OccurrenceCache::cacheFile(systemBase(), $occurrenceKey);
}

/** Read a cached occurrence-scoped composition record. */
function loadOccurrenceCache(string $occurrenceKey): array
{
    return OccurrenceCache::load(systemBase(), $occurrenceKey);
}

/** Validate occurrence cache record against current reference context. */
function isOccurrenceCacheUsable(array $cached, array $expected): bool
{
    return OccurrenceCache::isUsable($cached, $expected);
}

/** Persist a cached occurrence-scoped composition record. */
function saveOccurrenceCache(string $occurrenceKey, array $record): void
{
    OccurrenceCache::save(systemBase(), $occurrenceKey, $record);
}

/** List occurrence-cache records with optional filters. */
function listOccurrenceCacheRecords(array $filters = []): array
{
    $dir = occurrenceCacheDir();
    if (!is_dir($dir)) {
        return [];
    }

    $templatePathFilter = trim((string)($filters['template_path'] ?? ''));
    $jurisdictionFilter = strtolower(trim((string)($filters['jurisdiction'] ?? '')));
    $topicKeyFilter = strtolower(trim((string)($filters['topic_key'] ?? '')));
    $limit = (int)($filters['limit'] ?? 0);
    if ($limit < 0) $limit = 0;

    $rows = [];
    $files = glob($dir . '/*.json') ?: [];
    foreach ($files as $file) {
        $raw = @file_get_contents($file);
        $row = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($row)) continue;

        $tpl = (string)($row['template_path'] ?? '');
        $jKey = strtolower((string)($row['jurisdiction'] ?? ''));
        $topic = strtolower((string)($row['topic_key'] ?? ''));

        if ($templatePathFilter !== '' && stripos($tpl, $templatePathFilter) === false) continue;
        if ($jurisdictionFilter !== '' && $jKey !== $jurisdictionFilter) continue;
        if ($topicKeyFilter !== '' && $topic !== $topicKeyFilter) continue;

        $rows[] = [
            'occurrence_key' => (string)($row['occurrence_key'] ?? basename($file, '.json')),
            'template_path' => $tpl,
            'line' => (int)($row['line'] ?? 0),
            'topic_key' => (string)($row['topic_key'] ?? ''),
            'jurisdiction' => (string)($row['jurisdiction'] ?? ''),
            'context_key' => (string)($row['context_key'] ?? ''),
            'version' => (string)($row['version'] ?? ''),
            'source_hash' => (string)($row['source_hash'] ?? ''),
            'generated_at' => (string)($row['generated_at'] ?? ''),
            'cache_schema' => (string)($row['cache_schema'] ?? ''),
            'file' => basename($file),
        ];
    }

    usort($rows, static function ($a, $b) {
        return strcmp((string)($b['generated_at'] ?? ''), (string)($a['generated_at'] ?? ''));
    });

    if ($limit > 0 && count($rows) > $limit) {
        $rows = array_slice($rows, 0, $limit);
    }

    return $rows;
}

/** Delete occurrence-cache records by optional filters. */
function clearOccurrenceCacheRecords(array $filters = [], bool $dryRun = false): array
{
    $dir = occurrenceCacheDir();
    if (!is_dir($dir)) {
        return ['matched' => 0, 'deleted' => 0, 'files' => []];
    }

    $templatePathFilter = trim((string)($filters['template_path'] ?? ''));
    $jurisdictionFilter = strtolower(trim((string)($filters['jurisdiction'] ?? '')));
    $topicKeyFilter = strtolower(trim((string)($filters['topic_key'] ?? '')));

    $matched = 0;
    $deleted = 0;
    $deletedFiles = [];

    $files = glob($dir . '/*.json') ?: [];
    foreach ($files as $file) {
        $raw = @file_get_contents($file);
        $row = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($row)) continue;

        $tpl = (string)($row['template_path'] ?? '');
        $jKey = strtolower((string)($row['jurisdiction'] ?? ''));
        $topic = strtolower((string)($row['topic_key'] ?? ''));

        if ($templatePathFilter !== '' && stripos($tpl, $templatePathFilter) === false) continue;
        if ($jurisdictionFilter !== '' && $jKey !== $jurisdictionFilter) continue;
        if ($topicKeyFilter !== '' && $topic !== $topicKeyFilter) continue;

        $matched++;
        if (!$dryRun && @unlink($file)) {
            $deleted++;
            $deletedFiles[] = basename($file);
        }
        if ($dryRun) {
            $deletedFiles[] = basename($file);
        }
    }

    return ['matched' => $matched, 'deleted' => $deleted, 'files' => $deletedFiles];
}

/**
 * Collapse check records to at most one per topic key (+ source index) under
 * the unified Adaptive Topic model. Legacy runs generated before this model
 * (when 'snippet' and 'section' variants were tracked as separate records)
 * may still contain duplicates for the same topic key; this keeps only the
 * most recently reviewed/checked record for each, so the review UI always
 * shows exactly one entry per topic key regardless of when the run was
 * originally created.
 */
function dedupeCheckRecordsByTopicKey(array $records): array
{
    $bestByKey = [];
    $order = [];
    foreach ($records as $record) {
        if (!is_array($record)) continue;
        $topicKey = (string)($record['entity']['topic_key'] ?? '');
        if ($topicKey === '') continue;
        $sourceIndex = isset($record['source_index']) && is_numeric($record['source_index']) ? (int)$record['source_index'] : null;
        $contextKey = normalizeContextKey((string)($record['context_key'] ?? ''));
        $recordStage = strtolower(trim((string)($record['record_stage'] ?? 'synthesis')));
        if ($recordStage !== 'evidence') {
            $recordStage = 'synthesis';
        }
        $dedupeKey = $topicKey . '|' . $contextKey . '|' . $recordStage . '|' . ($sourceIndex ?? '');

        if (!isset($bestByKey[$dedupeKey])) {
            $bestByKey[$dedupeKey] = $record;
            $order[] = $dedupeKey;
            continue;
        }

        $currentTs = strtotime((string)($record['reviewed_at'] ?? $record['checked_at'] ?? '')) ?: 0;
        $bestTs = strtotime((string)($bestByKey[$dedupeKey]['reviewed_at'] ?? $bestByKey[$dedupeKey]['checked_at'] ?? '')) ?: 0;
        if ($currentTs > $bestTs) {
            $bestByKey[$dedupeKey] = $record;
        }
    }

    $out = [];
    foreach ($order as $dedupeKey) {
        $out[] = $bestByKey[$dedupeKey];
    }
    return $out;
}

function sourcePriorityMap(array $rules): array
{
    $sources = normalizeSourcesForCheck($rules);
    $priority = [];
    foreach ($sources as $idx => $source) {
        $priority[(int)$idx] = (int)$idx;
    }
    return $priority;
}

function parseTimestampForSort(mixed $value): int
{
    $ts = strtotime((string)$value);
    return $ts === false ? 0 : $ts;
}

function compareAcceptedCandidates(array $a, array $b, array $sourcePriority): int
{
    $aRec = $a['record'] ?? [];
    $bRec = $b['record'] ?? [];

    $aEdited = ((string)($aRec['decision'] ?? '') === 'accepted_with_edits') ? 1 : 0;
    $bEdited = ((string)($bRec['decision'] ?? '') === 'accepted_with_edits') ? 1 : 0;
    if ($aEdited !== $bEdited) return $bEdited <=> $aEdited;

    $aPriority = PHP_INT_MAX;
    $bPriority = PHP_INT_MAX;
    if (isset($aRec['source_index']) && is_numeric($aRec['source_index'])) {
        $idx = (int)$aRec['source_index'];
        $aPriority = $sourcePriority[$idx] ?? $idx;
    }
    if (isset($bRec['source_index']) && is_numeric($bRec['source_index'])) {
        $idx = (int)$bRec['source_index'];
        $bPriority = $sourcePriority[$idx] ?? $idx;
    }
    if ($aPriority !== $bPriority) return $aPriority <=> $bPriority;

    $aConf = (float)($aRec['confidence'] ?? 0);
    $bConf = (float)($bRec['confidence'] ?? 0);
    if ($aConf !== $bConf) return $bConf <=> $aConf;

    $aTs = max(parseTimestampForSort($aRec['reviewed_at'] ?? ''), parseTimestampForSort($aRec['checked_at'] ?? ''));
    $bTs = max(parseTimestampForSort($bRec['reviewed_at'] ?? ''), parseTimestampForSort($bRec['checked_at'] ?? ''));
    if ($aTs !== $bTs) return $bTs <=> $aTs;

    return strcmp((string)($aRec['record_id'] ?? ''), (string)($bRec['record_id'] ?? ''));
}

function pickPilotCategory(array $manifest, string $requested = ''): string
{
    $cats = array_keys($manifest['topic_categories'] ?? []);
    if ($requested !== '' && in_array($requested, $cats, true)) {
        return $requested;
    }
    return $cats[0] ?? 'fiduciary';
}

function normalizeSourceContextText(array $source): string
{
    $parts = [];
    foreach (['citation', 'notes', 'url'] as $key) {
        $value = trim((string)($source[$key] ?? ''));
        if ($value !== '') {
            $parts[] = $value;
        }
    }
    $text = strtolower(trim(implode(' ', $parts)));
    $text = preg_replace('/\s+/', ' ', $text);
    return trim((string)$text);
}

function sourceTopicKeysForSource(array $source): array
{
    $keys = $source['topic_keys'] ?? [];
    if (!is_array($keys) || empty($keys)) {
        return [];
    }

    $clean = [];
    foreach ($keys as $key) {
        $value = preg_replace('/[^a-z0-9_\-\/]/i', '', strtolower(trim((string)$key)));
        if ($value !== '') {
            $clean[] = $value;
        }
    }

    return array_values(array_unique($clean));
}

// A synthesis call for one topic previously received EVERY configured source for the
// whole jurisdiction (e.g. all 25 for us/or), burying the 1-2 actually-relevant
// citations in noise and multiplying excerpt-fetch cost ~25x. Narrow to sources
// explicitly tagged for this topic_key; untagged catalogs (e.g. global/default,
// where topic_keys is always []) fall back to the full list so nothing regresses.
function filterSourcesConsultedForTopic(array $sourcesConsulted, string $topicKey): array
{
    // A rejected source is not authority; passing it on let split-away bundles shape topic text.
    $sourcesConsulted = array_values(array_filter($sourcesConsulted, static fn($s): bool => !is_array($s) || empty($s['rejected'])));
    $topicKey = strtolower(trim($topicKey));
    if ($topicKey === '') {
        return $sourcesConsulted;
    }

    $matched = [];
    foreach ($sourcesConsulted as $source) {
        if (!is_array($source)) continue;
        if (in_array($topicKey, sourceTopicKeysForSource($source), true)) {
            $matched[] = $source;
        }
    }

    return !empty($matched) ? $matched : $sourcesConsulted;
}

/**
 * Fingerprint of the sources a topic's text is based on: the sections its tagged sources cite. Recorded when accepted text is
 * applied and compared by "Only missing or out of date", so a new, split, narrowed or rejected source marks the topic out of
 * date. Wording does not: a citation reworded, a duplicate of the same section, or a link swapped for the official page cites
 * the same law (Michigan, 2026-10-09: 19 of 30 topics were redrafted for such changes under the earlier citation-text signature).
 */
function topicSourceBasisSignature(array $sourcesConsulted, string $topicKey): string
{
    $topicKey = strtolower(trim($topicKey));
    $sections = [];
    foreach ($sourcesConsulted as $source) {
        if (!is_array($source) || !empty($source['rejected']) || !in_array($topicKey, sourceTopicKeysForSource($source), true)) continue;
        $sig = sourceCitationSignature((string)($source['citation'] ?? ''));
        if ($sig !== '') $sections[$sig] = true;
    }
    $sections = array_keys($sections);
    sort($sections);
    return $sections === [] ? 'none' : 'v2:' . hash('sha256', implode('|', $sections));
}

/** The earlier signature, over the citations' text, which bases recorded before 'v2:' were made with. */
function topicSourceBasisSignatureLegacy(array $sourcesConsulted, string $topicKey): string
{
    $topicKey = strtolower(trim($topicKey));
    $tagged = array_filter($sourcesConsulted, static fn($s): bool => is_array($s) && empty($s['rejected']) && in_array($topicKey, sourceTopicKeysForSource($s), true));
    return sourcesSignatureForOverride(array_values($tagged)) ?: 'none';
}

/** Records the source basis of a topic's accepted text on the jurisdiction's rules file. */
function recordTopicSourceBases(string $jKey, string $layer, array $bases): void
{
    if (!$bases) return;
    $rules = loadRulesJson($jKey, $layer);
    if (!$rules) return;
    foreach ($bases as $topicKey => $signature) {
        $rules['topic_basis'][strtolower((string)$topicKey)] = ['sources_signature' => $signature, 'recorded_at' => date('c')];
    }
    saveRulesJson($jKey, $layer, $rules);
}

/** Whether a subject is supported by a source of this jurisdiction's own that is still in use. */
function jurisdictionTopicHasOwnSource(array $rules, string $topicKey): bool
{
    $topicKey = strtolower(trim($topicKey));
    foreach ((array)($rules['sources'] ?? []) as $s) {
        if (!is_array($s) || (string)($s['admission_status'] ?? '') === 'rejected') continue;
        if (in_array($topicKey, array_map(static fn($t): string => strtolower(trim((string)$t)), (array)($s['topic_keys'] ?? [])), true)) return true;
    }
    return false;
}

/** A subject once covered by a source of this jurisdiction's own, now set aside, with none still in use. */
function jurisdictionTopicLostItsSource(array $rules, string $topicKey): bool
{
    if (jurisdictionTopicHasOwnSource($rules, $topicKey)) return false;
    $topicKey = strtolower(trim($topicKey));
    foreach ((array)($rules['sources'] ?? []) as $s) {
        if (!is_array($s) || (string)($s['admission_status'] ?? '') !== 'rejected') continue;
        if (in_array($topicKey, array_map(static fn($t): string => strtolower(trim((string)$t)), (array)($s['topic_keys'] ?? [])), true)) return true;
    }
    return false;
}

/**
 * Takes a jurisdiction's own text for a subject out of use once the subject has lost its last
 * source: a source of its own once covered it and has been set aside (split away, repaired or
 * rejected), and none still does. A local file shadows every parent tier, so text written from
 * such sources would otherwise stand as local law indefinitely (four us/or subjects after the
 * 2026-09-25 split). A subject that never had a source is left alone: its text was written as
 * best practice, not from sources that later failed. Archived under cache/retired_topics,
 * outside the folders scanned for topics, and only when general guidance exists to fall back on.
 *
 * @return array<int,array{topic_key:string,file:string,fallback:string}>
 */
function retireUnsupportedTopicFiles(string $jKey, string $layer, bool $apply): array
{
    if ($jKey === '' || str_ends_with($jKey, '/default')) return [];
    $base = $layer === 'system' ? systemBase() : authorBase();
    if ($base === '') return [];
    $rules = loadRulesJson($jKey, $layer);
    if (!$rules) return [];
    $country = explode('/', $jKey)[0];

    $retired = [];
    foreach (glob($base . '/jurisdictions/' . $jKey . '/*/*.md') ?: [] as $file) {
        $category = basename(dirname($file));
        $topicKey = strtolower($category . '/' . basename($file, '.md'));
        if (!jurisdictionTopicLostItsSource($rules, $topicKey)) continue;
        $fallback = '';
        foreach ([$country . '/default', 'global/default'] as $tier) {
            if (is_file(systemBase() . '/jurisdictions/' . $tier . '/' . $category . '/' . basename($file))) {
                $fallback = $tier;
                break;
            }
        }
        if ($fallback === '') continue;
        $entry = ['topic_key' => $topicKey, 'file' => 'jurisdictions/' . $jKey . '/' . $category . '/' . basename($file), 'fallback' => $fallback];
        if ($apply) {
            $archiveDir = $base . '/cache/retired_topics/' . preg_replace('/[^a-z0-9_\-]/', '_', $jKey) . '/' . $category;
            if (!is_dir($archiveDir)) @mkdir($archiveDir, 0775, true);
            if (!@rename($file, $archiveDir . '/' . date('Ymd-His') . '-' . basename($file))) continue;
            unset($rules['topic_basis'][$topicKey]);
        }
        $retired[] = $entry;
    }

    if ($apply && $retired) {
        saveRulesJson($jKey, $layer, $rules);
        appendAuditLog('topicTextRetired', [
            'jurisdiction' => $jKey,
            'layer' => $layer,
            'retired' => $retired,
            'reason' => 'The subject lost its last source of this jurisdiction\'s own; general guidance applies.',
        ]);
    }
    return $retired;
}

// Pulls statute/code section identifiers (94.630, 100.405, 33-1817, 4765, ...) out of
// a citation string so fetchSourceExcerptForRecommendation() can locate each section's
// actual heading in a fetched chapter/index page instead of blindly excerpting from
// the top of the page (which for large chapter pages never reaches the cited text).
function extractCitedSectionTokens(string $citation): array
{
    // Section numbers routinely embed a letter inside the number itself (NC "47F-3-102",
    // AL "10A-3-2.41"), so each dot/hyphen-delimited segment allows one trailing letter.
    // Without it the leading segment is skipped and only the tail ("3-102") is captured,
    // which then anchors to the wrong section — or to nothing at all — on the source page.
    // "§ 339-f" (New York) is a section whose number ends in a lettered suffix; only after a section sign or "Section", so "Title 13-B" stays a title.
    if (!preg_match_all('/(?:§+\s*|\bSection\s+|\b(?:to|through|thru|and)\s+(?:§+\s*)?)\K\d{1,4}-[A-Za-z]{1,3}\b|\b\d+[A-Za-z]?(?:[.\-]\d+[A-Za-z]?)+\b|\b\d{3,6}[A-Za-z]?\b/u', $citation, $m, PREG_PATTERN_ORDER | PREG_OFFSET_CAPTURE)) {
        return [];
    }

    $tokens = [];
    foreach ($m[0] as [$token, $offset]) {
        // The year in an act's name is not a section. Measured 2026-09-20 on us/ar: two
        // sources citing "Ark. Code Ann. § 4-33-830 (Arkansas Nonprofit Corporation Act of
        // 1993)" were admitted and screened 'ok' because "1993" appears in the document,
        // while the cited section was recorded as not on the page at all. A bare number is
        // only treated as a year when nothing marks it as a section, so genuinely four-digit
        // sections (Cal. Civ. Code § 4000, § 1812) still qualify.
        $bare = !preg_match('/[.\-]/', $token);
        // "Chapter 5311", "Chapter 23.1", "Title 55.1" and "ch. 43-15A" name a chapter, title, part or article; the number
        // is not a section of it. Dotted and hyphenated numbers were once let through ("23.1" and "55.1" were searched for
        // as sections of Va. Code § 55.1-2310), and only a section sign or "section" marks a number as one.
        if (preg_match('/\b(?:chapters?|ch\.|title|part|article|art\.|subtitle|division)\s*$/i', substr($citation, max(0, $offset - 12), min(12, $offset)))) continue;
        $yearLike = $bare && preg_match('/^(?:1[7-9]\d\d|20\d\d|21\d\d)$/', $token);
        if ($yearLike) {
            $before = substr($citation, max(0, $offset - 14), min(14, $offset));
            if (!preg_match('/(§|\bsec(?:tion|s)?\b\.?|\bart(?:icle)?\b\.?|\brule\b|\bno\b\.?)\s*$/i', $before)) {
                continue;
            }
        }
        $tokens[] = $token;
    }

    return array_values(array_unique($tokens));
}

/**
 * The section numbers a page must show for a citation to be verified. Normally the cited sections; for a chapter-scoped
 * state (Massachusetts "c. 157B, § 5") the section is the small number, since the number extractCitedSectionTokens() finds
 * there is the chapter, and a chapter's page would pass for any section of it.
 */
function citationVerificationTokens(string $citation): array
{
    $parsed = citationParsedTokens($citation);
    // The AI's review of the citation, once it has been made (aiCitationTokensEnsure()), corrects the parser both ways.
    $entry = aiCitationEntry($citation);
    return $entry === null ? $parsed : citationMergeTokens($citation, $parsed, array_map('strval', (array)$entry['tokens']));
}

/** What the code's own parser reads from a citation, without the AI's answers for citations it cannot read. */
function citationParsedTokens(string $citation): array
{
    $scoped = citationChapterSections($citation);
    if ($scoped) return array_values(array_unique(array_column($scoped, 'token')));
    // The numbers of an act's own name are not sections: "765 ILCS 160/1-35" is section 1-35 of act 160, and "765 ILCS 160"
    // alone is the whole act. Read as sections, 765 and 160 sent the page looking for "section 765" and "section 160", and
    // the AI, asked the same, said the Illinois act's page had no such section (2026-10-13).
    return extractCitedSectionTokens(citationWithoutActPrefixes($citation));
}

/** True when a citation names a whole chapter, title, article, part or act rather than a section. */
function citationNamesWholeAct(string $citation): bool
{
    return !preg_match('/§|\bsections?\b/i', $citation) && preg_match('/\b(?:chapter|ch\.|title|article|act|part)\b/i', $citation) === 1;
}

function normalizeSourceSignalText(array $source): string
{
    $parts = [];
    foreach (['citation', 'url'] as $key) {
        $value = trim((string)($source[$key] ?? ''));
        if ($value !== '') {
            $parts[] = $value;
        }
    }
    $text = strtolower(trim(implode(' ', $parts)));
    $text = preg_replace('/\s+/', ' ', $text);
    return trim((string)$text);
}

function tokenizeSourceContext(string $text): array
{
    $tokens = preg_split('/[^a-z0-9]+/', strtolower($text), -1, PREG_SPLIT_NO_EMPTY);
    if (!is_array($tokens)) return [];
    $stop = array_flip(['and', 'or', 'the', 'of', 'for', 'with', 'common', 'interest', 'development', 'act', 'code', 'civil', 'section', 'se', 'seq', 'law']);
    $filtered = [];
    foreach ($tokens as $token) {
        if (strlen($token) < 3) continue;
        if (isset($stop[$token])) continue;
        $filtered[] = $token;
    }
    return array_values(array_unique($filtered));
}

function inferCategoryForSourceContext(array $manifest, string $sourceContext, string $fallbackCategory = ''): string
{
    $categories = $manifest['topic_categories'] ?? [];
    if (empty($categories)) {
        return $fallbackCategory !== '' ? $fallbackCategory : '';
    }

    $context = strtolower($sourceContext);
    $tokens = tokenizeSourceContext($context);
    $section = '';
    if (preg_match('/§\s*([0-9]{3,5}[a-z]?)/i', $sourceContext, $m)) {
        $section = strtolower((string)$m[1]);
    }

    $bestCategory = $fallbackCategory;
    $bestScore = -1;

    foreach ($categories as $cat => $catData) {
        $score = 0;
        $catLabel = strtolower((string)($catData['label'] ?? $cat));
        if ($catLabel !== '' && str_contains($context, $catLabel)) {
            $score += 3;
        }

        foreach (($catData['topic_keys'] ?? []) as $subKey => $desc) {
            $haystack = strtolower($cat . ' ' . $subKey . ' ' . (string)$desc);
            if ($section !== '' && preg_match('/\b' . preg_quote($section, '/') . '\b/', $haystack)) {
                $score += 4;
            }
            foreach ($tokens as $token) {
                if (str_contains($haystack, $token)) {
                    $score++;
                }
            }
        }

        if ($score > $bestScore) {
            $bestScore = $score;
            $bestCategory = (string)$cat;
        }
    }

    return $bestScore > 0 ? $bestCategory : ($fallbackCategory !== '' ? $fallbackCategory : pickPilotCategory($manifest));
}

function scoreInventoryItemAgainstSource(array $item, array $tokens, string $context): int
{
    $haystack = strtolower(trim((string)($item['topic_key'] ?? '') . ' ' . (string)($item['sub_key'] ?? '') . ' ' . (string)($item['description'] ?? '')));
    $score = 0;

    if ($haystack === '') {
        return 0;
    }

    if (preg_match('/§\s*([0-9]{3,5}[a-z]?)/i', $context, $m)) {
        $section = strtolower((string)$m[1]);
        if ($section !== '' && str_contains($context, $section) && str_contains($haystack, $section)) {
            $score += 4;
        }
    }

    foreach ($tokens as $token) {
        if (str_contains($haystack, $token)) {
            $score++;
        }
    }

    return $score;
}

function filterInventoryForSourceContext(array $inventory, string $sourceContext, string $fallbackCategory = ''): array
{
    $context = normalizeSourceContextText(['citation' => $sourceContext]);
    $tokens = tokenizeSourceContext($context);
    if ($context === '' || empty($tokens)) {
        return $inventory;
    }

    $scored = [];
    foreach ($inventory as $item) {
        $score = scoreInventoryItemAgainstSource($item, $tokens, $context);
        if ($fallbackCategory !== '' && (string)($item['category'] ?? '') !== $fallbackCategory) {
            continue;
        }
        if ($score > 0) {
            $item['source_match_score'] = $score;
            $scored[] = $item;
        }
    }

    if (!empty($scored)) {
        usort($scored, function ($a, $b) {
            $r = ((int)($b['source_match_score'] ?? 0)) <=> ((int)($a['source_match_score'] ?? 0));
            if ($r !== 0) return $r;
            return strcasecmp((string)($a['topic_key'] ?? ''), (string)($b['topic_key'] ?? ''));
        });
        return $scored;
    }

    if ($fallbackCategory !== '') {
        $categoryOnly = array_values(array_filter($inventory, static function ($item) use ($fallbackCategory) {
            return (string)($item['category'] ?? '') === $fallbackCategory;
        }));
        if (!empty($categoryOnly)) {
            return $categoryOnly;
        }
    }

    return $inventory;
}

function normalizeSourcesForCheck(array $rules): array
{
    $sources = $rules['sources'] ?? [];
    if (!is_array($sources) || empty($sources)) {
        return [[
            'citation' => 'No source listed',
            'consulted_at' => date('c'),
            'notes' => 'Placeholder source for Phase 1 skeleton run.'
        ]];
    }

    $normalized = [];
    foreach ($sources as $sourceIndex => $s) {
        $entry = [
            'citation' => (string)($s['citation'] ?? ''),
            'consulted_at' => date('c'),
            'source_index' => is_numeric($sourceIndex) ? (int)$sourceIndex : null,
        ];
        // Kept in place, because callers look sources up by position; excluded where a topic's sources are chosen.
        if (is_array($s) && (string)($s['admission_status'] ?? '') === 'rejected') $entry['rejected'] = true;
        if (!empty($s['url'])) $entry['url'] = (string)$s['url'];
        if (!empty($rules['effective_date'])) $entry['change_effective_date'] = (string)$rules['effective_date'];
        if (!empty($s['content_hash'])) $entry['snapshot_hash'] = (string)$s['content_hash'];
        if (!empty($s['notes'])) $entry['notes'] = (string)$s['notes'];
        if (!empty($s['topic_keys']) && is_array($s['topic_keys'])) {
            $entry['topic_keys'] = array_values(array_filter(array_map(static function ($key) {
                return trim((string)$key);
            }, $s['topic_keys']), static function ($key) {
                return $key !== '';
            }));
        }
        $normalized[] = $entry;
    }

    return $normalized;
}

function enrichSourcesForCheck(string $jKey, string $layer, array $sources): array
{
    if ($jKey === '' || empty($sources)) {
        return $sources;
    }

    // Author layer often has citation-only placeholders. Borrow system URLs for
    // matching citations so AI can perform a real source-grounded comparison.
    if ($layer !== 'author') {
        return $sources;
    }

    $systemRules = loadRulesJson($jKey, 'system');
    $systemSources = is_array($systemRules['sources'] ?? null) ? $systemRules['sources'] : [];
    if (empty($systemSources)) {
        return $sources;
    }

    $normalizeCitation = static function (string $citation): string {
        $c = strtolower(trim($citation));
        $c = preg_replace('/\([^)]*\)/', '', $c);
        $c = preg_replace('/\s+/', ' ', (string)$c);
        return trim((string)$c);
    };

    $extractSection = static function (string $citation): string {
        if (preg_match('/§\s*([0-9][0-9a-z\-]*)/i', $citation, $m)) {
            return strtolower((string)$m[1]);
        }
        return '';
    };

    $byCitation = [];
    $bySection = [];
    foreach ($systemSources as $sys) {
        if (!is_array($sys)) continue;
        $sysCitation = (string)($sys['citation'] ?? '');
        $sysUrl = trim((string)($sys['url'] ?? ''));
        if ($sysCitation === '' || $sysUrl === '') continue;

        $norm = $normalizeCitation($sysCitation);
        if ($norm !== '' && !isset($byCitation[$norm])) {
            $byCitation[$norm] = $sys;
        }

        $sec = $extractSection($sysCitation);
        if ($sec !== '' && !isset($bySection[$sec])) {
            $bySection[$sec] = $sys;
        }
    }

    foreach ($sources as &$src) {
        if (!is_array($src)) continue;
        $url = trim((string)($src['url'] ?? ''));
        if ($url !== '') continue;

        $citation = (string)($src['citation'] ?? '');
        $match = null;

        $norm = $normalizeCitation($citation);
        if ($norm !== '' && isset($byCitation[$norm])) {
            $match = $byCitation[$norm];
        }

        if ($match === null) {
            $sec = $extractSection($citation);
            if ($sec !== '' && isset($bySection[$sec])) {
                $match = $bySection[$sec];
            }
        }

        if ($match !== null) {
            $src['url'] = (string)($match['url'] ?? '');
            if (empty($src['notes'])) {
                $src['notes'] = 'URL inherited from system source for AI authority comparison.';
            }
        }
    }
    unset($src);

    return $sources;
}

/**
 * Stamp source-level verification fields in rules.json.
 *
 * - verifyAll=true stamps all sources
 * - otherwise stamps sourceIndex when provided
 * - when sourceIndex is null and verifyAll=false, stamps all sources
 *   (safe default for jurisdiction-wide checks)
 */
function stampRulesSourceVerificationDates(string $jKey, string $layer, ?int $sourceIndex = null, bool $verifyAll = false): int
{
    if ($jKey === '') return 0;
    $basePath = $layer === 'system' ? systemBase() : authorBase();
    $rulesPath = $basePath . '/jurisdictions/' . $jKey . '/rules.json';
    if (!is_file($rulesPath)) return 0;

    $rulesDoc = json_decode((string)@file_get_contents($rulesPath), true);
    if (!is_array($rulesDoc) || !is_array($rulesDoc['sources'] ?? null)) {
        return 0;
    }

    $timestamp = date('c');
    $updated = 0;
    foreach ($rulesDoc['sources'] as $idx => &$src) {
        if (!is_array($src)) continue;
        $shouldStamp = $verifyAll || $sourceIndex === null || $idx === $sourceIndex;
        if (!$shouldStamp) continue;
        // A relevance claim cannot outrank the page itself. applySourceLinkVerdict() clears
        // last_verified when screening finds the cited section absent; stamping every source
        // here put it straight back. Measured on us/ar 2026-09-20: screened section_missing
        // at 16:41:21, re-stamped verified at 16:41:35, after which a replacement search
        // skipped the topic as already covered - the very topic needing replacement.
        $linkStatus = trim((string)($src['link_status'] ?? ''));
        if ($linkStatus !== '' && $linkStatus !== 'ok' && $linkStatus !== 'no_url') continue;
        $src['last_change_check'] = $timestamp;
        $src['last_verified'] = $timestamp;
        $src['last_verified_method'] = 'ai';
        $updated++;
    }
    unset($src);

    if (shouldAutoSetNextReviewDueOnVerify()) {
        $rulesDoc['next_review_due'] = computeNextReviewDueDateFromVerification(new DateTimeImmutable($timestamp));
    }

    saveRulesJson($jKey, $layer, $rulesDoc);
    return $updated;
}

function shouldAutoSetNextReviewDueOnVerify(): bool
{
    global $source_review_schedule;
    if (!is_array($source_review_schedule)) return true;
    return !empty($source_review_schedule['auto_set_next_review_due_on_verify']);
}

function sourceReviewScheduleConfig(): array
{
    global $source_review_schedule;

    $cfg = is_array($source_review_schedule) ? $source_review_schedule : [];
    $anchorMonth = (int)($cfg['anchor_month'] ?? 1);
    $anchorDay = (int)($cfg['anchor_day'] ?? 1);
    $windowStartMonth = (int)($cfg['window_start_month'] ?? 10);
    $windowStartDay = (int)($cfg['window_start_day'] ?? 1);
    $graceDays = (int)($cfg['post_anchor_grace_days'] ?? 45);

    if ($anchorMonth < 1 || $anchorMonth > 12) $anchorMonth = 1;
    if ($anchorDay < 1 || $anchorDay > 31) $anchorDay = 1;
    if ($windowStartMonth < 1 || $windowStartMonth > 12) $windowStartMonth = 10;
    if ($windowStartDay < 1 || $windowStartDay > 31) $windowStartDay = 1;
    if ($graceDays < 0) $graceDays = 0;

    return [
        'anchor_month' => $anchorMonth,
        'anchor_day' => $anchorDay,
        'window_start_month' => $windowStartMonth,
        'window_start_day' => $windowStartDay,
        'post_anchor_grace_days' => $graceDays,
    ];
}

function createSafeDate(int $year, int $month, int $day): DateTimeImmutable
{
    $month = max(1, min(12, $month));
    $lastDay = cal_days_in_month(CAL_GREGORIAN, $month, $year);
    $day = max(1, min($lastDay, $day));
    return new DateTimeImmutable(sprintf('%04d-%02d-%02d', $year, $month, $day));
}

function computeNextReviewDueDateFromVerification(?DateTimeImmutable $verifiedAt = null): string
{
    $verifiedAt = $verifiedAt ?: new DateTimeImmutable('now');
    $cfg = sourceReviewScheduleConfig();

    $year = (int)$verifiedAt->format('Y');
    $anchorThisYear = createSafeDate($year, $cfg['anchor_month'], $cfg['anchor_day']);
    $anchorNextYear = createSafeDate($year + 1, $cfg['anchor_month'], $cfg['anchor_day']);

    $windowForThisYearStart = createSafeDate($year - 1, $cfg['window_start_month'], $cfg['window_start_day']);
    $windowForThisYearEnd = $anchorThisYear->modify('+' . $cfg['post_anchor_grace_days'] . ' days');
    $windowForNextYearStart = createSafeDate($year, $cfg['window_start_month'], $cfg['window_start_day']);
    $windowForNextYearEnd = $anchorNextYear->modify('+' . $cfg['post_anchor_grace_days'] . ' days');

    $countsForAnchorYear = null;
    if ($verifiedAt >= $windowForThisYearStart && $verifiedAt <= $windowForThisYearEnd) {
        $countsForAnchorYear = $year;
    } elseif ($verifiedAt >= $windowForNextYearStart && $verifiedAt <= $windowForNextYearEnd) {
        $countsForAnchorYear = $year + 1;
    }

    if ($countsForAnchorYear !== null) {
        return createSafeDate($countsForAnchorYear + 1, $cfg['anchor_month'], $cfg['anchor_day'])->format('Y-m-d');
    }

    // Outside the configured verification window, keep next review due at the
    // next upcoming cycle anchor.
    $nextAnchor = ($verifiedAt <= $anchorThisYear) ? $anchorThisYear : $anchorNextYear;
    return $nextAnchor->format('Y-m-d');
}

function effectiveRulesLastVerified(array $rules): string
{
    $direct = trim((string)($rules['last_verified'] ?? ''));
    if ($direct !== '') {
        return $direct;
    }

    $latestTs = 0;
    if (!is_array($rules['sources'] ?? null)) {
        return '';
    }

    foreach ($rules['sources'] as $src) {
        if (!is_array($src)) continue;
        $value = trim((string)($src['last_verified'] ?? ''));
        if ($value === '') continue;
        $ts = strtotime($value);
        if ($ts === false) continue;
        if ($ts > $latestTs) {
            $latestTs = $ts;
        }
    }

    return $latestTs > 0 ? date('c', $latestTs) : '';
}

// Advisory lock so two browser tabs (or two admins) can't run conflicting write operations
// against the same jurisdiction's files at once - the real risk two tabs batching OVERLAPPING
// states introduced. Atomic create ('x' mode fails if the file already exists) avoids a
// check-then-write race between two requests arriving at the same instant. A lock older than
// LOCK_STALE_SECS is presumed abandoned (a crashed tab, or a PHP process killed mid-request
// before its shutdown function could run) and is cleared so a stuck lock can't wedge a
// jurisdiction forever. register_shutdown_function releases it on every exit path -
// jsonExit()'s exit, a thrown exception, or a fatal error - without needing a release call at
// every return site.
// Must exceed the longest legitimate single request: the client aborts a synthesis run at 90 minutes
// (absoluteTimeoutMs in _runSynthesisPass), so a shorter window would let a second tab reclaim a working run's lock.
const JURISDICTION_RUN_LOCK_STALE_SECS = 6300;

function jurisdictionRunLockDir(): string
{
    $dir = __DIR__ . '/../gendocs/legal_packages/cache/locks';
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    return $dir;
}

function acquireJurisdictionRunLock(string $jKey, string $layer): array
{
    $staleSecs = JURISDICTION_RUN_LOCK_STALE_SECS;
    $safeKey = preg_replace('/[^a-z0-9_\-]/', '_', strtolower($jKey . '__' . $layer));
    $path = jurisdictionRunLockDir() . '/' . $safeKey . '.lock';

    if (is_file($path)) {
        $raw = @file_get_contents($path);
        $info = is_string($raw) ? json_decode($raw, true) : null;
        $age = is_array($info) ? (time() - (int)($info['started_at'] ?? 0)) : PHP_INT_MAX;
        if ($age >= $staleSecs) {
            @unlink($path);
        }
    }

    $handle = @fopen($path, 'x');
    if ($handle === false) {
        $raw = @file_get_contents($path);
        $info = is_string($raw) ? json_decode($raw, true) : null;
        return ['ok' => false, 'held_since' => is_array($info) ? (string)($info['started_at_iso'] ?? '') : '', 'action' => is_array($info) ? (string)($info['action'] ?? '') : ''];
    }
    fwrite($handle, json_encode([
        'started_at' => time(),
        'started_at_iso' => date('c'),
        'pid' => getmypid(),
        // What holds it and for whom, so the page can say what is running instead of only refusing.
        'jurisdiction' => $jKey,
        'layer' => $layer,
        'action' => (string)($GLOBALS['action'] ?? ''),
        'started_by' => (string)($_SESSION['user_email'] ?? ''),
    ], JSON_UNESCAPED_SLASHES));
    fclose($handle);
    register_shutdown_function(static function () use ($path) {
        @unlink($path);
    });
    return ['ok' => true];
}

/** The plain name of a locked process, as the page shows it. */
function jurisdictionRunLockLabel(string $action): string
{
    return [
        'runSourceValidityCheck' => 'Generating Adaptive Topics or checking sources',
        'runAiSourceDiscovery' => 'Searching for sources',
        'checkSourceLinks' => 'Screening source pages',
        'sourceIntegrityCheck' => 'Checking source health',
        'sourceIntegrityRepair' => 'Repairing sources',
        'sourceIntegrityFixContentsLinks' => 'Fixing contents-page links',
        'sourceSplitBundled' => 'Splitting bundled sources',
        'sourceReadDocument' => 'Reading a statute document',
        'upgradeToOfficial' => 'Moving sources to official pages',
        'sourceReviewTextChanges' => 'Reviewing changes in the law',
        'confirmJurisdictionActs' => 'Confirming governing acts',
        'applyAcceptedDecisions' => 'Writing accepted topics to file',
    ][$action] ?? 'Another task';
}

/**
 * The state locks held now, newest first. A stale lock (a crashed run) is left out, as acquiring would clear it.
 * Read-only: the page uses it to grey out what would be refused.
 *
 * @return array<int,array{jurisdiction:string,layer:string,action:string,label:string,started_at_iso:string,started_by:string}>
 */
function jurisdictionRunLocksHeld(): array
{
    $out = [];
    foreach (glob(jurisdictionRunLockDir() . '/*__*.lock') ?: [] as $path) {
        $info = json_decode((string)@file_get_contents($path), true);
        if (!is_array($info) || empty($info['started_at'])) continue;
        if (time() - (int)$info['started_at'] >= JURISDICTION_RUN_LOCK_STALE_SECS) continue;
        // Locks written before the lock recorded its state are named by it: "us_ny__system.lock".
        $jKey = (string)($info['jurisdiction'] ?? '');
        $layer = (string)($info['layer'] ?? '');
        if ($jKey === '' && preg_match('/^([a-z]+)_([a-z0-9_\-]+)__(system|author)\.lock$/', basename($path), $m)) {
            $jKey = $m[1] . '/' . $m[2];
            $layer = $m[3];
        }
        if ($jKey === '') continue;
        $action = (string)($info['action'] ?? '');
        $out[] = [
            'jurisdiction' => $jKey,
            'layer' => $layer,
            'action' => $action,
            'label' => jurisdictionRunLockLabel($action),
            'started_at_iso' => (string)($info['started_at_iso'] ?? ''),
            'started_by' => (string)($info['started_by'] ?? ''),
        ];
    }
    usort($out, static fn(array $a, array $b): int => strcmp($b['started_at_iso'], $a['started_at_iso']));
    return $out;
}

function checkRunCancelPath(string $jKey, string $layer): string
{
    $dir = __DIR__ . '/../gendocs/legal_packages/cache/locks';
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    return $dir . '/' . preg_replace('/[^a-z0-9_\-]/', '_', strtolower($jKey . '__' . $layer)) . '.cancel';
}

function requestCheckRunCancel(string $jKey, string $layer): bool
{
    return @file_put_contents(checkRunCancelPath($jKey, $layer), date('c')) !== false;
}

function checkRunCancelRequested(string $jKey, string $layer): bool
{
    return is_file(checkRunCancelPath($jKey, $layer));
}

function clearCheckRunCancel(string $jKey, string $layer): void
{
    $path = checkRunCancelPath($jKey, $layer);
    if (is_file($path)) @unlink($path);
}

// Every write-side action for one jurisdiction calls this right after auth/param validation.
// $jKeys may be one key or several (runAiSourceDiscovery can search multiple jurisdictions in
// one request); locking every requested key up front means a conflict is reported before any
// work starts, not partway through.
function requireJurisdictionRunLock(array|string $jKeys, string $layer): void
{
    foreach ((array)$jKeys as $jKey) {
        $lock = acquireJurisdictionRunLock((string)$jKey, $layer);
        if (!$lock['ok']) {
            $what = $lock['action'] !== '' ? jurisdictionRunLockLabel($lock['action']) : '';
            jsonExit([
                'error' => ($what !== '' ? $what . ' is' : 'Another task is') . ' already running for ' . (string)$jKey .
                    ($lock['held_since'] !== '' ? ' (since ' . date('g:i A', strtotime($lock['held_since']) ?: time()) . ')' : '') .
                    ', in this tab, another tab, or by another admin. This will be available when it finishes.',
                'code' => 'jurisdiction_locked',
                'jurisdiction' => $jKey,
            ], 409);
        }
    }
}

// Same due-date/status determination getReviewStatus uses for its rows, factored out so
// a lightweight per-jurisdiction refresh (getTopicReadiness) doesn't need its own copy.
function reviewStatusForRules(array $rules, DateTimeImmutable $today): string
{
    $hasRules = !empty($rules);
    $effectiveLastVerified = effectiveRulesLastVerified($rules);
    $due = $rules['next_review_due'] ?? '';
    if ($hasRules && !$due) {
        $sourceCount = is_array($rules['sources'] ?? null) ? count($rules['sources']) : 0;
        if ($effectiveLastVerified !== '' && $sourceCount > 0) {
            try {
                $due = computeNextReviewDueDateFromVerification(new DateTimeImmutable($effectiveLastVerified));
            } catch (\Exception $e) {
                // Keep due empty if effective last_verified is malformed.
            }
        }
    }
    if (!$hasRules || !$due) return 'unknown';
    try {
        $daysUntilDue = (int)$today->diff(new DateTimeImmutable($due))->format('%r%a');
        if ($daysUntilDue < 0) return 'overdue';
        if ($daysUntilDue <= 30) return 'due_soon';
        if ($daysUntilDue <= 90) return 'upcoming';
        return 'current';
    } catch (\Exception $e) {
        return 'unknown';
    }
}

// ============================================================================
// SOURCE CONTENT FETCHERS (jurisdiction-specific structured-content APIs — keep
// ALL of them here; see also SOURCE URL SPECIALIZERS near sourceDuplicateGroupKey()
// for the related but distinct concern of building a section-specific link)
// ============================================================================
// ============================================================================
// READERS INDEX - every way this file turns a source URL into statute text.
// Format readers apply to EVERY jurisdiction; only host adapters are per-site.
//   1. Format readers (generic)
//        fetchUrlDocument()              HTML -> text + DOM; hands PDFs to the reader below
//        extractPdfTextFromBytes()       PDF -> text: poppler pdftotext, else Ghostscript
//   2. Section locators (generic; run on whatever a reader returned)
//        extractSectionExcerptsByDom() / extractSectionExcerptsByTextScan()
//        citedSectionHeadingRegex() / looksLikeDifferentSectionHeading()
//   3. Host adapters (per site, ONLY where the page is not readable by a plain fetch)
//        sourceContentFetchers()         below: Alabama, Alaska, Texas
//   4. Link builders (build a section-specific URL; they read nothing)
//        sourceOfficialUrlBuilders(), sourceDiscoveryUrlSpecializers()
// Before adding a host adapter, check whether a generic reader already covers the site:
// 23 states already store PDF sources through reader 1.
// ============================================================================
// Some official sites render their actual statute text client-side via a JSON/GraphQL
// API rather than serving it in the page HTML a plain HTTP fetch receives — for those
// sites, the generic scrape-and-anchor logic in fetchSourceExcerptForRecommendation()
// can never anchor a citation to real content (every citation "succeeds" at fetching
// the same generic page shell, never the actual section). When a site's underlying
// data API is known, call it directly instead for a genuine, fully-anchored excerpt.
// Add one entry per site here whenever this is discovered — do NOT scatter one-off
// host checks elsewhere in this file.
//
// Each entry matches by host + path prefix (case-sensitive path, no existing query
// string on the source's URL), and `fetch($citation, $url): string` must return the
// section's plain-text content, or '' if it cannot (falls back to the generic
// HTML-scrape-and-anchor path unchanged). $url is the original stored URL, for a
// fetcher (like Texas's) that needs to rewrite it rather than build a fixed API call.
//
// CAVEAT: like URL specializers, these are tied to a specific site's current API
// shape (endpoint, query, field names) and can go stale if the site redeploys with a
// different schema. If excerpts for a listed jurisdiction stop appearing, check
// whether the site changed before assuming the citations themselves are wrong.
function sourceContentFetchers(): array
{
    return [
        // Alabama — Code of Alabama GraphQL API. Added 2026-09-06: the rendered page
        // is a client-side SPA (see sourceDiscoveryUrlSpecializers()); the real section
        // text comes from https://alison.legislature.state.al.us/graphql's
        // codeOfAlabamaSection query, found by inspecting the site's own JS bundle.
        // Confirmed working without authentication via a plain server-to-server POST.
        [
            'jurisdiction' => 'us/al',
            'host' => 'alison.legislature.state.al.us',
            'path' => '/code-of-alabama',
            'per_section' => true,
            'fetch' => static function (string $citation, string $url = ''): string {
                $section = sourceExtractPrimarySectionToken($citation);
                return $section !== '' ? fetchAlabamaCodeOfAlabamaSectionText($section) : '';
            },
        ],
        // Alaska — akleg.gov statutes viewer. Added 2026-09-17: the citation-facing URL
        // uses a URL FRAGMENT ("statutes.asp#34.08.590"), which is never sent to the
        // server at all, so a plain fetch of that URL always returns the same empty
        // #content shell regardless of which section was cited - confirmed false
        // "section missing" screening failures on genuinely correct citations. The
        // page's own /scripts/statutes.js populates #content client-side via
        // statutes.asp?type=xRef&sec=<section>, which returns the section's HTML
        // directly over a plain GET; found by reading that script.
        [
            'jurisdiction' => 'us/ak',
            'host' => 'www.akleg.gov',
            'path' => '/basis/statutes.asp',
            'per_section' => true,
            'fetch' => static function (string $citation, string $url = ''): string {
                $section = sourceExtractPrimarySectionToken($citation);
                return $section !== '' ? fetchAlaskaStatutesSectionText($section) : '';
            },
        ],
        // New Jersey — the Legislature's own daily plain-text file of the whole code. Added 2026-10-02: every public page
        // showing N.J.S.A. text refuses software (Justia answers 403), so a link a person can open is verified against the
        // official text instead. See statutes_nj.php.
        // Matched by address, not host: any publisher's New Jersey page a search returns is read the same way.
        [
            'jurisdiction' => 'us/nj',
            'url_pattern' => '~^https?://(?:law\.justia\.com/codes/new-jersey|codes\.findlaw\.com/nj/|(?:www\.)?casetext\.com/statute/new-jersey|(?:www\.)?public\.law/new_jersey|pub\.njleg\.gov/statutes)~i',
            'per_section' => true,
            'fetch' => static function (string $citation, string $url = ''): string {
                require_once __DIR__ . '/statutes_nj.php';
                return statutesNjFetchSectionText($citation);
            },
        ],
        // Texas — statutes.capitol.texas.gov. Added 2026-09-17: the site was rebuilt as a
        // client-side Angular app; every /Docs/... citation URL now returns the same empty
        // app shell to a plain fetch regardless of chapter, confirmed false "unreachable"
        // screening failures on genuinely correct citations. Found by recording the app's own
        // network calls in a real browser: it resolves the visible URL via
        // tcss.legis.texas.gov/api/QuickSearch/GetDocLink/..., then fetches the raw legacy
        // chapter HTML from tcss.legis.texas.gov/resources/{same path}, a separate
        // non-Angular host that answers a plain GET with the real statute text.
        [
            'jurisdiction' => 'us/tx',
            'host' => 'statutes.capitol.texas.gov',
            'path' => '/Docs/',
            'fetch' => static function (string $citation, string $url = ''): string {
                return fetchTexasStatutesSectionText($url, $citation);
            },
        ],
    ];
}

/**
 * True when $url is served by a specialized content fetcher rather than being read
 * directly. This matters because a 'link_status: ok' produced through one of these proves
 * only that the side-channel (e.g. an API keyed on the citation) returned the right text -
 * it proves nothing about what the STORED LINK ITSELF shows a person who clicks it. For
 * Alabama specifically, the stored link is the site's Table of Contents shell; the real text
 * comes from a GraphQL call that never touches that URL. Treating 'ok' as evidence the link
 * is fine, for a host on this list, would be trusting a fact this mechanism cannot establish.
 */
function sourceUrlUsesSpecializedContentFetcher(string $url, bool $perSectionOnly = false): bool
{
    $rule = siteRuleFor($url);
    if ($rule !== null && ($perSectionOnly ? !empty($rule['per_section']) : (string)($rule['fetch']['url'] ?? '{url_raw}') !== '{url_raw}')) return true;

    $parsed = parse_url(trim($url));
    if (!is_array($parsed)) return false;
    $host = strtolower((string)($parsed['host'] ?? ''));
    $path = rtrim((string)($parsed['path'] ?? ''), '/');

    foreach (sourceContentFetchers() as $fetcher) {
        if ($perSectionOnly && empty($fetcher['per_section'])) continue;
        if (isset($fetcher['url_pattern'])) {
            if (preg_match((string)$fetcher['url_pattern'], trim($url)) === 1) return true;
            continue;
        }
        if ($host !== strtolower((string)($fetcher['host'] ?? ''))) continue;
        // Prefix, not exact match: Alabama/Alaska each have one fixed page (so a prefix
        // reduces to the same exact match), but Texas has one distinct path per chapter
        // under /Docs/, and a single entry needs to cover all of them.
        if (str_starts_with($path . '/', rtrim((string)($fetcher['path'] ?? ''), '/') . '/')) {
            return true;
        }
    }
    return false;
}

/** Applies the first matching content fetcher for $url, or '' if none matches/succeeds. */
function fetchSpecializedSourceContent(string $url, string $citation): string
{
    // A site reading rule (site_rules.php) comes first: it is how a reader that broke is repaired without code.
    $rule = siteRuleFor($url);
    if ($rule !== null) {
        $text = siteRuleFetchText($rule, $url, $citation);
        // A rule under trial is proved alone: falling back to another reader would let a broken rule pass.
        if ($text !== '' || siteRuleTrial() !== null) return $text;
    }

    $parsed = parse_url(trim($url));
    if (!is_array($parsed)) return '';

    $host = strtolower((string)($parsed['host'] ?? ''));
    $path = rtrim((string)($parsed['path'] ?? ''), '/');

    foreach (sourceContentFetchers() as $fetcher) {
        if (isset($fetcher['url_pattern'])) {
            if (preg_match((string)$fetcher['url_pattern'], trim($url)) !== 1) continue;
        } else {
            if ($host !== strtolower((string)($fetcher['host'] ?? ''))) continue;
            if (!str_starts_with($path . '/', rtrim((string)($fetcher['path'] ?? ''), '/') . '/')) continue;
        }
        $fn = $fetcher['fetch'] ?? null;
        if (!is_callable($fn)) continue;
        $text = trim((string)$fn($citation, $url));
        if ($text !== '') return $text;
    }


    return '';
}

function fetchAlabamaCodeOfAlabamaSectionText(string $displayId): string
{
    // No version argument: the site's own page asks the same way and is given the section in force. An argument it was
    // once asked with was removed from the schema, and every request then failed (2026-10-12).
    $query = 'query codeOfAlabamaSection($displayId: String!) { '
        . 'codesOfAlabama(where: { type: { eq: Section }, displayId: { eq: $displayId } }) { '
        . 'data { codeId displayId title content history effectiveDate } } }';
    $payload = json_encode(['operationName' => 'codeOfAlabamaSection', 'query' => $query, 'variables' => ['displayId' => $displayId]], JSON_UNESCAPED_SLASHES);
    if (!is_string($payload)) return '';

    $context = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/json\r\nUser-Agent: HOA-Directors-Survival-Kit/1.0\r\n",
            'content' => $payload,
            'timeout' => 8,
            'ignore_errors' => true,
        ],
    ]);

    $raw = @file_get_contents('https://alison.legislature.state.al.us/graphql', false, $context);
    if ($raw === false || trim((string)$raw) === '') return '';

    return alabamaSectionTextFromResponse((string)$raw);
}

/** The section's title and plain text from an ALISON GraphQL answer, or '' when it carries none (an error, or no such section). */
function alabamaSectionTextFromResponse(string $raw): string
{
    $decoded = json_decode($raw, true);
    $entries = is_array($decoded) ? ($decoded['data']['codesOfAlabama']['data'] ?? null) : null;
    if (!is_array($entries) || empty($entries[0]) || !is_array($entries[0])) return '';

    $title = trim((string)($entries[0]['title'] ?? ''));
    $contentHtml = (string)($entries[0]['content'] ?? '');
    if ($contentHtml === '') return '';

    // Paragraphs are separate lines; stripping tags alone ran "(a) …" and "(b) …" together.
    $text = strip_tags((string)preg_replace('#</(?:p|div|li|h[1-6])>|<br\s*/?>#i', "\n", $contentHtml));
    $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = preg_replace('/[ \t]+/', ' ', $text);
    $text = trim((string)preg_replace('/\s*\n\s*/', "\n", (string)$text));

    return $title !== '' ? ($title . "\n" . $text) : $text;
}

/**
 * Alaska Statutes viewer's own print call (statutes.asp?media=print&secStart=&secEnd=),
 * reverse-engineered from /scripts/statutes.js fetchData(). This is the call that returns
 * OPERATIVE TEXT.
 *
 * The obvious-looking endpoint, type=xRef&sec=, is what the page uses to fill its
 * cross-reference panel: it answers with the section heading, a history note and a site
 * disclaimer, and nothing else. Measured 2026-09-20 on AS 34.08.800: the whole xRef response
 * was 808 bytes and contained no statutory language, yet screening passed it because the
 * heading repeats the citation - "Obligation of good faith" even satisfies a keyword check
 * for "good faith". Every Alaska source verified through that endpoint was verified against
 * a title. The print call returns the real sentence.
 */
function fetchAlaskaStatutesSectionText(string $section): string
{
    $section = trim($section);
    if ($section === '') return '';

    // secStart and secEnd are inclusive; naming the same section for both returns just it.
    $url = 'https://www.akleg.gov/basis/statutes.asp?media=print'
        . '&secStart=' . rawurlencode($section)
        . '&secEnd=' . rawurlencode($section);
    $context = stream_context_create([
        'http' => [
            'method' => 'GET',
            'header' => "User-Agent: HOA-Directors-Survival-Kit/1.0\r\n",
            'timeout' => 5,
            'ignore_errors' => true,
        ],
    ]);

    // Measured 2026-09-27: 4 of 10 identical requests stalled with no answer, while the rest
    // answered in under half a second. One long wait failed the source; several short tries do not.
    $raw = false;
    for ($attempt = 0; $attempt < 4 && ($raw === false || trim((string)$raw) === ''); $attempt++) {
        throttleHostRequest('www.akleg.gov');
        $raw = @file_get_contents($url, false, $context);
    }
    if ($raw === false || trim((string)$raw) === '') return '';

    $text = strip_tags($raw);
    $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = preg_replace('/[ \t]+/', ' ', $text);
    $text = trim((string)preg_replace('/\s*\n\s*/', "\n", (string)$text));

    return $text;
}

/**
 * Texas's statutes.capitol.texas.gov serves its citation-facing /Docs/{code}/htm/{file}.htm
 * URL as an Angular app shell with no statute text anywhere in the plain HTML, regardless of
 * chapter - the app fetches the real text client-side from a completely different host.
 * Found by recording the app's own network calls in a real browser: it resolves the visible
 * URL via tcss.legis.texas.gov/api/QuickSearch/GetDocLink/..., then fetches the raw legacy
 * chapter HTML from tcss.legis.texas.gov/resources/{same path} - a separate, non-Angular host
 * that answers a plain GET with the real statute text. That resource is a whole CHAPTER (every
 * section in it), so this narrows to just the cited section(s) with the same DOM/text
 * extraction the generic path uses, rather than handing the AI an entire chapter as "the"
 * excerpt.
 */
function fetchTexasStatutesSectionText(string $url, string $citation): string
{
    $parsed = parse_url(trim($url));
    if (!is_array($parsed) || empty($parsed['path'])) return '';
    if (!preg_match('#^/Docs/(.+)$#i', (string)$parsed['path'], $m)) return '';

    $document = fetchUrlDocument('https://tcss.legis.texas.gov/resources/' . $m[1], 12);
    if (empty($document['ok']) || trim((string)($document['text'] ?? '')) === '') return '';

    $tokens = extractCitedSectionTokens($citation);
    if (empty($tokens)) return (string)$document['text'];

    $foundTokens = [];
    $excerpts = extractCitedSectionExcerpts((string)($document['html'] ?? ''), (string)$document['text'], $tokens, 4000, $foundTokens);
    return $excerpts ? implode("\n\n", $excerpts) : (string)$document['text'];
}

// ============================================================================
// CITED-SECTION EXTRACTION (platform-family, not per-site)
// ============================================================================
// The excerpt sent to the AI must be the CITED SECTION, not whatever happens to
// sit at the top of a whole-chapter page. Rather than registering one scraper per
// website, extraction works off structural signals shared by whole families of
// legal-publishing platforms (state legislature chapter pages, Justia, eCode360,
// Municode, American Legal, and most CMS-rendered code viewers all mark a section
// as a heading node followed by body nodes). Two strategies are tried in order:
//
//   1. DOM: locate the element whose text begins with the cited section heading and
//      take that element's own body, or the siblings that follow it, up to the next
//      section heading. Works across platforms because it keys on document
//      structure rather than site-specific classes or URL shapes.
//   2. Flat text: the original line-anchored heading scan, kept as the fallback for
//      pages whose markup will not parse or that carry no usable element structure.
//
// If neither locates the section, NO excerpt is produced for that URL and the token
// is reported as unanchored. Excerpting from the start of the page instead (the
// previous behavior) silently fed chapter preambles to the AI as though they were
// the cited provision — the single largest source of weak, "the topic is only
// mentioned in passing" entries.

/**
 * Extracts text from a PDF.
 *
 * Official statute text is published as PDF in several jurisdictions (Colorado
 * among them), so an HTML-only fetcher silently treats those authorities as
 * unreachable. poppler's pdftotext is preferred because it reads in reading order;
 * Ghostscript's txtwrite emits positioned word fragments, which scrambles the
 * sentences the anchoring and relevance steps depend on (measured on Indiana's
 * Article 25.5 PDF, 2026-10-01). Ghostscript remains the fallback for hosts without
 * poppler. PDF_TEXT_READER=poppler|ghostscript forces one, for measuring.
 * Returns '' when extraction is unavailable or yields nothing usable.
 */
function extractPdfTextFromBytes(string $pdfBytes): string
{
    if ($pdfBytes === '') return '';
    $mode = strtolower(trim((string)(getenv('PDF_TEXT_READER') ?: 'auto')));
    if ($mode !== 'ghostscript') {
        $text = extractPdfTextWithPoppler($pdfBytes);
        if ($text !== '' || $mode === 'poppler') return $text;
    }
    return extractPdfTextWithGhostscript($pdfBytes);
}

function extractPdfTextWithPoppler(string $pdfBytes): string
{
    if (!defined('PDFTOTEXT_BIN') || !is_executable((string)PDFTOTEXT_BIN)) return '';

    $tmpPdf = tempnam(sys_get_temp_dir(), 'lm_pdf_');
    if ($tmpPdf === false) return '';

    $text = '';
    try {
        if (@file_put_contents($tmpPdf, $pdfBytes) === false) return '';
        $output = @shell_exec(escapeshellarg((string)PDFTOTEXT_BIN) . ' -enc UTF-8 ' . escapeshellarg($tmpPdf) . ' - 2>/dev/null');
        $text = is_string($output) ? str_replace("\f", "\n", $output) : '';
    } finally {
        @unlink($tmpPdf);
    }

    return trim($text);
}

function extractPdfTextWithGhostscript(string $pdfBytes): string
{
    if ($pdfBytes === '' || !defined('GS_BIN')) return '';

    $tmpPdf = tempnam(sys_get_temp_dir(), 'lm_pdf_');
    if ($tmpPdf === false) return '';

    $text = '';
    try {
        if (@file_put_contents($tmpPdf, $pdfBytes) === false) return '';

        $command = escapeshellarg((string)GS_BIN)
            . ' -q -dNOPAUSE -dBATCH -dSAFER -sDEVICE=txtwrite -sOutputFile=- '
            . escapeshellarg($tmpPdf)
            . ' 2>/dev/null';
        $output = @shell_exec($command);
        $text = is_string($output) ? $output : '';
    } finally {
        @unlink($tmpPdf);
    }

    if (trim($text) === '') return '';

    if (!mb_check_encoding($text, 'UTF-8')) {
        $converted = @mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
        $text = ($converted !== false && $converted !== '') ? $converted : '';
    }

    return trim((string)$text);
}

/**
 * Retrieves one URL and returns its markup and plain text.
 *
 * Uses cURL rather than file_get_contents so redirects, timeouts, the HTTP status,
 * and the content type are all visible — the status in particular distinguishes a
 * site that refuses automated access (403) from a dead link, which are different
 * facts about a source. The request identifies this application honestly and does
 * not attempt to work around any site's access controls: a refusal is recorded and
 * the candidate is skipped.
 *
 * @return array{ok:bool,status:int,content_type:string,html:string,text:string}
 */
/**
 * The statute text of a public.law section page, headed as a citation reads ("§ 717. Duty of directors..."), or ''.
 * The page prints the code and section number, then the title (California's is blank), then the text, and ends it at
 * "Source:". The heading is found by the section number in the page's own address ("civil_code_section_5300",
 * "crs_38-33.3-302"): "the first line ending in Section N" matched a cross-reference ("prepared pursuant to Section
 * 5565") once California's heading became "Civil Code section 5300" with no title (2026-10-13), and every section
 * that cites another read as missing.
 */
function publicLawSectionBlock(string $host, string $text, string $url = ''): string
{
    if (!preg_match('/(?:^|\.)public\.law$/i', $host)) return '';
    $path = (string)(parse_url($url, PHP_URL_PATH) ?: '');
    $wanted = preg_match('/_([0-9][\w.\-]*)\/?$/', $path, $pm) ? $pm[1] : '';
    $headingPattern = $wanted !== ''
        ? '/\bSection\s+(' . preg_quote($wanted, '/') . ')$/iu'
        : '/\bSection\s+(\d[\w.\-\x{2010}\x{2011}]*)$/u';
    $lines = array_map('trim', explode("\n", str_replace(["\u{2010}", "\u{2011}"], '-', $text)));
    foreach ($lines as $i => $line) {
        if ($i > 150) return '';
        if (!preg_match($headingPattern, $line, $m) || !isset($lines[$i + 1])) continue;
        // No title: the next line is already the text, opening with a subdivision ("(a)", "1.").
        $title = preg_match('/^(?:\([a-z0-9]{1,4}\)|\d{1,3}\.)/i', $lines[$i + 1]) ? '' : $lines[$i + 1];
        $body = [];
        for ($k = $title === '' ? $i + 1 : $i + 2; $k < count($lines); $k++) {
            if (preg_match('/^Source:?$/i', $lines[$k])) break;
            if ($lines[$k] !== '') $body[] = $lines[$k];
        }
        $text = implode("\n", $body);
        if (strlen($text) < 40 || $k >= count($lines)) return '';
        return '§ ' . $m[1] . ($title !== '' ? '. ' . $title : '') . "\n" . $text;
    }
    return '';
}

/**
 * Whether the last fetch of $url failed certificate verification even after chain repair.
 *
 * Kept apart from ordinary fetch failures because it is permanent until the site's operator
 * fixes their certificate; reporting it as "could not be retrieved" made it read as a network
 * blip, which is how Michigan quietly fell back to law-firm sources for a whole run.
 */
function sourceFetchTlsFailed(string $url, ?bool $failed = null): bool
{
    static $failures = [];
    if ($failed !== null) $failures[$url] = $failed;
    return !empty($failures[$url]);
}

function fetchUrlDocument(string $url, int $timeoutSecs = 0): array
{
    if ($timeoutSecs <= 0) $timeoutSecs = sourceValidationPolicy()['fetch_timeout_secs'];
    $failure = ['ok' => false, 'status' => 0, 'content_type' => '', 'html' => '', 'text' => ''];

    $attempt = static function (string $url, int $timeoutSecs, string $caBundle): array {
        $ch = curl_init($url);
        if ($ch === false) return ['body' => false, 'status' => 0, 'content_type' => '', 'errno' => 0];

        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_TIMEOUT => max(5, $timeoutSecs),
            CURLOPT_USERAGENT => 'HOA-Directors-Survival-Kit/1.0',
            CURLOPT_ENCODING => '',
            CURLOPT_HTTPHEADER => ['Accept: text/html,application/xhtml+xml,application/pdf;q=0.9,*/*;q=0.8'],
        ];
        if ($caBundle !== '') $opts[CURLOPT_CAINFO] = $caBundle;
        curl_setopt_array($ch, $opts);

        $body = curl_exec($ch);
        $out = [
            'body' => $body,
            'status' => (int)curl_getinfo($ch, CURLINFO_HTTP_CODE),
            'content_type' => strtolower((string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE)),
            'errno' => curl_errno($ch),
        ];
        curl_close($ch);
        return $out;
    };

    $result = $attempt($url, $timeoutSecs, tlsChainBundleForUrl($url));

    // 60/51 are curl's peer-verification failures across versions; CURLE_PEER_FAILED_VERIFICATION
    // is not defined in every PHP build, so the numbers are used rather than the constant.
    // A server that omits its intermediate is indistinguishable from a dead host here;
    // complete the chain (still fully verified) and retry once before reporting failure.
    if (in_array($result['errno'], [60, 51], true)) {
        $bundle = repairTlsChainForUrl($url);
        if ($bundle !== '') {
            $result = $attempt($url, $timeoutSecs, $bundle);
        }
    }
    sourceFetchTlsFailed($url, in_array($result['errno'], [60, 51], true));

    $body = $result['body'];
    $status = $result['status'];
    $contentType = $result['content_type'];

    if ($body === false || $status < 200 || $status >= 400 || trim((string)$body) === '') {
        $failure['status'] = $status;
        $failure['content_type'] = $contentType;
        return $failure;
    }

    $body = (string)$body;

    if (str_contains($contentType, 'pdf') || str_starts_with($body, '%PDF-')) {
        $text = extractPdfTextFromBytes($body);
        $text = normalizeLegalTextWhitespace($text);
        $text = trim((string)preg_replace('/[ \t]+/', ' ', $text));
        $text = trim((string)preg_replace('/\s*\n\s*/', "\n", $text));
        // No markup, so the DOM strategy is skipped and the flat-text scan applies.
        return ['ok' => $text !== '', 'status' => $status, 'content_type' => $contentType, 'html' => '', 'text' => $text];
    }

    if ($contentType !== '' && !str_contains($contentType, 'html') && !str_contains($contentType, 'xml') && !str_contains($contentType, 'text/plain')) {
        $failure['status'] = $status;
        $failure['content_type'] = $contentType;
        return $failure;
    }

    $html = $body;
    // Several state legislature sites serve legacy Windows-1252 HTML without a
    // UTF-8-safe non-breaking space; left as-is, the raw high-bit byte is invalid
    // UTF-8 and silently breaks every /u regex run against the resulting text.
    if (!mb_check_encoding($html, 'UTF-8')) {
        $converted = @mb_convert_encoding($html, 'UTF-8', 'Windows-1252');
        if ($converted !== false && $converted !== '') {
            $html = $converted;
        }
    }
    // strip_tags() removes tags but NOT the text content of <script>/<style> blocks,
    // so without this the excerpt budget is spent on raw CSS/JS before any real text.
    $html = (string)preg_replace('/<script\b[^>]*>.*?<\/script>/is', ' ', $html);
    $html = (string)preg_replace('/<style\b[^>]*>.*?<\/style>/is', ' ', $html);
    $html = (string)preg_replace('/<!--.*?-->/s', ' ', $html);

    $text = strip_tags($html);
    $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = normalizeLegalTextWhitespace($text);
    $text = (string)preg_replace('/[ \t]+/', ' ', $text);
    $text = (string)preg_replace('/\s*\n\s*/', "\n", $text);
    $text = trim($text);

    // public.law prints a section's text under an unnumbered title and puts the numbered heading in a sidebar, so the
    // heading-anchored excerpt read the sidebar. Read the statute block itself, headed as a citation reads.
    $block = publicLawSectionBlock((string)(parse_url($url, PHP_URL_HOST) ?: ''), $text, $url);
    if ($block !== '') return ['ok' => true, 'status' => $status, 'content_type' => $contentType, 'html' => '', 'text' => $block];

    return ['ok' => $text !== '', 'status' => $status, 'content_type' => $contentType, 'html' => $html, 'text' => $text];
}

/**
 * What may follow a section number for the line to open that section: a capitalised title, a pipe and title, a short
 * subdivision marker "(a)", an effective-date note ("(Effective until January 1, 2027)", Virginia prints a changing
 * section twice), or the end of the line. The one definition, for finding the cited section's heading and for telling
 * which section a heading opens; they drifted apart once and a section printed with a date note read as absent.
 */
function sectionHeadingTailPattern(): string
{
    // A spaced dash then a capital is how some publishers join the number to the title ("§ 44-3-76 - Compliance With…");
    // the title's capital is what keeps a lowercase continuation ("§ 44-3-76 - see also") from reading as a heading.
    return '(?:\s+[A-Z]|\s+[-–—]\s+[A-Z]|\s*\|\s*[A-Z]|\s*\([a-z0-9]{1,3}\)|\s*\(Effective\b[^)]{0,80}\)|\s*(?:\r?\n|$))';
}

/**
 * What a code publisher may print before the section sign: the state and "Code" ("Georgia Code § 44-3-76"), as
 * onecle.com does. Two capitalised words at most, so a sentence that happens to contain "Code §" is not one.
 */
function sectionHeadingPublisherPrefixPattern(): string
{
    return '(?:[A-Z][a-z]+\s+){1,2}Code\s+§';
}

/**
 * Matches a line/element that opens the cited section.
 *
 * Three shapes of section opening occur across publishers, and all three must be
 * recognized or whole jurisdictions silently fail to anchor:
 *   "94.630 Powers"   number then a title           (OR, NV, NC, most states)
 *   "4040.  (a) (1) " number then a subdivision       (CA — its sections have no titles)
 *   "4040."           number alone in a heading node  (CA's <h6> before the body <p>)
 *
 * The Sec/Section prefix is matched case-insensitively because South Carolina prints
 * "SECTION 27-30-130." in capitals, and with a case-sensitive prefix every section on
 * scstatehouse.gov failed to anchor while the number sat plainly on the page. The
 * insensitivity is scoped to that one alternative: the trailing [A-Z] must still be a real
 * capital, which is what keeps a mid-sentence cross-reference from anchoring.
 */
function citedSectionHeadingRegex(string $token, bool $lineAnchored, string $jKey = ''): string
{
    $escaped = preg_quote($token, '/');
    // New York cites "339-f" where its pages print "339-F".
    if (preg_match('/^\d+-[A-Za-z]+$/', $token)) $escaped = '(?i:' . $escaped . ')';
    $prefix = $lineAnchored ? '(?:^|\n)' : '^';
    // Pure ASCII, no /u modifier: callers rely on byte offsets, and a /u pattern fails
    // to match anywhere in a subject containing any invalid UTF-8 byte.
    // The code prefixes a state's pages print (IC, NRS, ...) come from its citation profile.
    return '/' . $prefix . '(?:(?:' . citationHeadingPrefixAlternation($jKey) . '(?i:Sec(?:tion)?)\.?|§|' . sectionHeadingPublisherPrefixPattern() . ')\s*)?'
        . $escaped . '[.:]?' . sectionHeadingTailPattern() . '/';
}

/**
 * True when text opens a section heading for some section OTHER than $token.
 *
 * Kept case-SENSITIVE on purpose, unlike citedSectionHeadingRegex() above. This decides
 * where an excerpt STOPS, so loosening it truncated three Alaska sources to nothing on
 * 2026-09-22 (measured: estate ok went 244 -> 241). Anchoring the start of the right section
 * and deciding the next one has begun are different jobs with different failure costs.
 */
function looksLikeDifferentSectionHeading(string $text, string $token, string $jKey = ''): bool
{
    $opened = sectionHeadingTokenAt($text, $jKey);
    // Michigan prints "559.206 Default by co-owner; relief." and then, alone on its own line, "Sec. 106." (the section's
    // number within the Act). In a code numbered like "559.206" a bare "Sec. 106." is that label, not the next section;
    // read as one, it ended the excerpt at the heading and the page looked like it carried no law.
    if (preg_match('/^\s*Sec(?:tion)?\.?\s*\d{1,4}[A-Za-z]?\.?\s*$/i', $text) && preg_match('/\d[.\-]\d/', $token)) return false;
    return $opened !== '' && $opened !== $token;
}

/** The section number a heading at the start of $text opens, or '' when it opens none. */
function sectionHeadingTokenAt(string $text, string $jKey = ''): string
{
    $probe = ltrim($text);
    if ($probe === '') return '';
    if (!preg_match('/^(?:(?:' . citationHeadingPrefixAlternation($jKey) . 'Sec(?:tion)?\.?|§|' . sectionHeadingPublisherPrefixPattern() . ')\s*)?(\d+[A-Za-z]?(?:[.\-]\d+[A-Za-z]?)+|\d{3,6}[A-Za-z]?)[.:]?' . sectionHeadingTailPattern() . '/', $probe, $m)) {
        return '';
    }
    // A page footer like "Generated 10.20.2025" is a date, not the next section. poppler reads it
    // straight after the heading and it ended Maine's excerpts at 88 characters (2026-10-01).
    if (preg_match('/^(?:0?[1-9]|1[0-2])[.\-](?:0?[1-9]|[12]\d|3[01])[.\-](?:19|20)\d\d$/', (string)$m[1])) {
        return '';
    }
    return (string)$m[1];
}

/**
 * Folds the typographic whitespace and dash variants legal publishers use into their
 * ASCII equivalents. Statute pages are full of these — Nevada separates the citation
 * from the section number with an EN SPACE (U+2002), North Carolina pads titles with
 * &nbsp;, and several publishers use non-breaking or figure dashes inside section
 * numbers. PHP's non-Unicode \s and a literal ASCII "-" match none of them, so heading
 * detection silently fails on those sites unless the text is folded first.
 */
function normalizeLegalTextWhitespace(string $text): string
{
    static $map = [
        "\xC2\xA0" => ' ',      // no-break space
        "\xE2\x80\x80" => ' ',  // en quad
        "\xE2\x80\x81" => ' ',  // em quad
        "\xE2\x80\x82" => ' ',  // en space
        "\xE2\x80\x83" => ' ',  // em space
        "\xE2\x80\x84" => ' ',  // three-per-em space
        "\xE2\x80\x85" => ' ',  // four-per-em space
        "\xE2\x80\x86" => ' ',  // six-per-em space
        "\xE2\x80\x87" => ' ',  // figure space
        "\xE2\x80\x88" => ' ',  // punctuation space
        "\xE2\x80\x89" => ' ',  // thin space
        "\xE2\x80\x8A" => ' ',  // hair space
        "\xE2\x80\xAF" => ' ',  // narrow no-break space
        "\xE3\x80\x80" => ' ',  // ideographic space
        "\xE2\x80\x90" => '-',  // hyphen
        "\xE2\x80\x91" => '-',  // non-breaking hyphen
        "\xE2\x80\x92" => '-',  // figure dash
        "\xE2\x80\x93" => '-',  // en dash
        "\xE2\x80\x94" => '-',  // em dash
        "\xE2\x88\x92" => '-',  // minus sign
    ];
    return strtr($text, $map);
}

/** Collapses an element's text to single-spaced plain text. */
function domNodePlainText(DOMNode $node): string
{
    $text = html_entity_decode((string)$node->textContent, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = normalizeLegalTextWhitespace($text);
    return trim((string)preg_replace('/\s+/', ' ', $text));
}

/**
 * Structural extraction. Returns one excerpt per located section token; tokens that
 * cannot be located are simply absent (the caller reports them as unanchored).
 */
function extractSectionExcerptsByDom(string $html, array $sectionTokens, int $maxCharsPerSection, array &$foundTokens): array
{
    if (trim($html) === '' || empty($sectionTokens)) return [];
    if (!class_exists('DOMDocument')) return [];

    $previousErrorState = libxml_use_internal_errors(true);
    $doc = new DOMDocument();
    $loaded = $doc->loadHTML(
        '<meta http-equiv="Content-Type" content="text/html; charset=utf-8">' . $html,
        LIBXML_NOWARNING | LIBXML_NOERROR
    );
    libxml_clear_errors();
    libxml_use_internal_errors($previousErrorState);
    if (!$loaded) return [];

    $xpath = new DOMXPath($doc);
    $nodes = $xpath->query('//h1|//h2|//h3|//h4|//h5|//h6|//p|//div|//section|//article|//li|//td|//dt|//dd|//span|//b|//strong');
    if ($nodes === false) return [];

    $excerpts = [];
    foreach ($sectionTokens as $token) {
        $pattern = citedSectionHeadingRegex((string)$token, false);
        $best = null;
        $bestLength = -1;

        foreach ($nodes as $node) {
            if (!($node instanceof DOMElement)) continue;

            // A table-of-contents entry is a link to the section, not the section
            // itself, and always precedes the real text on chapter-wide pages.
            $inAnchor = false;
            for ($ancestor = $node->parentNode; $ancestor instanceof DOMElement; $ancestor = $ancestor->parentNode) {
                if (strtolower($ancestor->nodeName) === 'a') {
                    $inAnchor = true;
                    break;
                }
            }
            if ($inAnchor || strtolower($node->nodeName) === 'a') continue;

            $text = domNodePlainText($node);
            if ($text === '' || !preg_match($pattern, $text)) continue;

            // Some publishers render a chapter navigator as a large non-anchor
            // container. It can contain the requested citation and be longer than
            // the real section, especially for short provisions such as a title.
            // Treat that container as navigation and keep looking for the operative
            // text later in the document.
            if (excerptLooksLikeContentsListing($text)) continue;

            // Longest match wins so a platform that wraps the whole section in one
            // container yields the entire section; >= keeps the LAST equally-sized
            // match, which on chapter pages is the real text rather than an index row.
            $length = strlen($text);
            if ($length >= $bestLength) {
                $bestLength = $length;
                $best = $node;
            }
        }

        if ($best === null) continue;

        $collected = domNodePlainText($best);
        $headingOnlyLimit = 400;

        // A bare heading element means the body lives in the nodes that follow it.
        if (strlen($collected) < $headingOnlyLimit) {
            $cursor = $best;
            while (strlen($collected) < $maxCharsPerSection) {
                while ($cursor !== null && $cursor->nextSibling === null) {
                    $cursor = $cursor->parentNode;
                    if (!($cursor instanceof DOMElement)) {
                        $cursor = null;
                        break;
                    }
                }
                if ($cursor === null) break;
                $cursor = $cursor->nextSibling;
                if (!($cursor instanceof DOMNode)) break;

                $siblingText = domNodePlainText($cursor);
                if ($siblingText === '') continue;
                if (looksLikeDifferentSectionHeading($siblingText, (string)$token)) break;
                $collected .= "\n" . $siblingText;
            }
        }

        $collected = trim($collected);
        if ($collected === '') continue;

        $foundTokens[(string)$token] = true;
        $excerpts[] = substr($collected, 0, $maxCharsPerSection);
    }

    return $excerpts;
}

/**
 * Flat-text fallback: the original line-anchored heading scan, used when the markup
 * will not parse or carries no element structure to work with.
 */
function extractSectionExcerptsByTextScan(string $text, array $sectionTokens, int $maxCharsPerSection, array &$foundTokens): array
{
    if (trim($text) === '' || empty($sectionTokens)) return [];

    $starts = [];
    foreach ($sectionTokens as $token) {
        $pattern = citedSectionHeadingRegex((string)$token, true);
        if (preg_match_all($pattern, $text, $mm, PREG_OFFSET_CAPTURE) > 0) {
            // A table-of-contents listing matches this same pattern and always
            // precedes the real definition, so the LAST match wins - among matches that carry a
            // body. A PDF repeats the heading as a running page header, and the last of those
            // is followed only by a footer ("Generated 10.20.2025"), which cut Maine's excerpts to
            // 88 characters once poppler read the text in order (2026-10-01). Falls back to the
            // plain last match when none has a body, so a genuinely short section still anchors.
            $last = end($mm[0]);
            foreach (array_reverse($mm[0]) as $candidate) {
                $body = substr($text, (int)$candidate[1], 600);
                if (str_word_count($body) >= 40) {
                    $last = $candidate;
                    break;
                }
            }
            $start = (int)$last[1];
            if (isset($text[$start]) && $text[$start] === "\n") {
                $start++;
            }
            $starts[] = $start;
            $foundTokens[(string)$token] = true;
        }
    }
    sort($starts);

    $excerpts = [];
    foreach ($starts as $start) {
        // Byte-based substr, matching the byte offsets PREG_OFFSET_CAPTURE returned
        // above — mb_substr would misalign on any multi-byte character (§, em dash,
        // curly quotes) appearing before the anchor.
        $excerpt = substr($text, $start, $maxCharsPerSection);
        if (trim($excerpt) === '') continue;
        $excerpts[] = $excerpt;
    }

    return $excerpts;
}

/** Runs the extraction strategies in order and returns whichever first locates the section. */
function extractCitedSectionExcerpts(string $html, string $plainText, array $sectionTokens, int $maxCharsPerSection, array &$foundTokens): array
{
    $excerpts = extractSectionExcerptsByDom($html, $sectionTokens, $maxCharsPerSection, $foundTokens);
    if (!empty($excerpts)) return $excerpts;

    return extractSectionExcerptsByTextScan($plainText, $sectionTokens, $maxCharsPerSection, $foundTokens);
}

function fetchSourceExcerptForRecommendation(array $source, int $maxCharsPerUrl = 4000, int $maxTotalChars = 8000, ?array &$unreachableUrls = null, ?array &$unanchoredTokens = null, int $timeoutSecs = 0): string
{
    if ($timeoutSecs <= 0) $timeoutSecs = sourceValidationPolicy()['fetch_timeout_secs'];
    // Persists only for this PHP process's lifetime (one verify-all/synthesis batch
    // request handles every topic in a single long-running call), so the same
    // chapter-wide URL shared by many sources (e.g. OR's ors094.html) is fetched
    // once instead of once per topic.
    static $urlTextCache = [];
    // Cleaned markup for the same URLs, kept because the DOM extraction strategy needs
    // element structure that the flattened text has already thrown away.
    static $urlHtmlCache = [];
    static $urlFetchOkCache = [];
    // Keyed by url|citation (not just url) because a specialized content fetcher can
    // return DIFFERENT content per citation even for the same shared generic URL
    // (e.g. Alabama: every citation shares one landing-page URL, but each fetches a
    // different section via the GraphQL API). The generic $urlTextCache above is
    // keyed by url alone and is unsuitable for that case.
    static $specializedTextCache = [];
    // Request pacing per host now lives in throttleHostRequest(), which coordinates
    // across processes so parallel workers cannot bypass it the way a per-process
    // static could. It paces OUR OWN request rate; it does not disguise automated
    // traffic or bypass any site's access controls (the User-Agent openly identifies
    // this app).

    $rawUrl = trim((string)($source['url'] ?? ''));
    if ($rawUrl === '') {
        return '';
    }

    $urlCandidates = array_values(array_filter(array_map(static function ($u) {
        return trim((string)$u);
    }, preg_split('/\s*\|\s*/', $rawUrl) ?: []), static function ($u) {
        return $u !== '' && preg_match('~^https?://~i', $u);
    }));

    if (empty($urlCandidates) && preg_match('~^https?://~i', $rawUrl)) {
        $urlCandidates = [$rawUrl];
    }

    if (empty($urlCandidates)) {
        return '';
    }

    $sectionTokens = citationVerificationTokens((string)($source['citation'] ?? ''));
    $maxCharsPerUrl = max(200, $maxCharsPerUrl);
    $maxTotalChars = max($maxCharsPerUrl, $maxTotalChars);

    $blocks = [];
    $usedChars = 0;
    // A token belongs to whichever chapter/URL actually defines it (e.g. a citation
    // spanning two chapter URLs has some tokens only in the first, some only in
    // the second) — track success across ALL of this source's URLs before
    // deciding a token is genuinely unanchored, or a token found in URL #2 would
    // be wrongly reported as missing while scanning URL #1.
    $foundTokens = [];
    // A citation with multiple pipe-separated URLs (one per cited chapter/section)
    // previously stopped at the first URL that fetched successfully, silently
    // dropping every other cited section. Fetch and use all of them.
    foreach ($urlCandidates as $url) {
        if ($usedChars >= $maxTotalChars) break;

        // Prefer a known structured-content API over the generic scrape below: it is
        // already exactly and reliably anchored to the cited section, so the heading-
        // search heuristic that follows is unnecessary (and, for a client-rendered SPA
        // like Alabama's, would never find anything anyway).
        $specializedCacheKey = siteRulesGeneration() . '|' . $url . '|' . (string)($source['citation'] ?? '');
        if (!array_key_exists($specializedCacheKey, $specializedTextCache)) {
            $specializedTextCache[$specializedCacheKey] = fetchSpecializedSourceContent($url, (string)($source['citation'] ?? ''));
        }
        $specializedText = $specializedTextCache[$specializedCacheKey];
        if ($specializedText !== '') {
            $take = min($maxCharsPerUrl, $maxTotalChars - $usedChars);
            $excerpt = mb_substr($specializedText, 0, $take);
            if (trim($excerpt) !== '') {
                $blocks[] = $excerpt;
                $usedChars += strlen($excerpt);
                foreach ($sectionTokens as $token) {
                    if (stripos($specializedText, $token) !== false) {
                        $foundTokens[$token] = true;
                    }
                }
            }
            // A section-keyed reader returns only the citation's first section, so every
            // "see also" section went unread and was reported as unmatched (us/al, 2026-09-24).
            if (sourceUrlUsesSpecializedContentFetcher($url, true)) {
                $pending = array_values(array_filter($sectionTokens, static fn($t): bool => !isset($foundTokens[$t])));
                foreach ($pending as $n => $token) {
                    if ($usedChars >= $maxTotalChars) break;
                    $sectionKey = siteRulesGeneration() . '|' . strtolower((string)parse_url($url, PHP_URL_HOST)) . '|' . $token;
                    if (!array_key_exists($sectionKey, $specializedTextCache)) {
                        $specializedTextCache[$sectionKey] = fetchSpecializedSourceContent($url, '§ ' . $token);
                    }
                    $sectionText = $specializedTextCache[$sectionKey];
                    if ($sectionText === '' || stripos($sectionText, $token) === false) continue;
                    $share = max(600, intdiv($maxTotalChars - $usedChars, count($pending) - $n));
                    $excerpt = mb_substr($sectionText, 0, min($maxCharsPerUrl, $share, $maxTotalChars - $usedChars));
                    $blocks[] = $excerpt;
                    $usedChars += strlen($excerpt);
                    $foundTokens[$token] = true;
                }
            }
            continue;
        }

        // A section-keyed reader that got no answer means the site did not respond. Scraping the
        // viewer shell instead can only report "section not shown" about a correct link (us/ak).
        // A rule under trial that read nothing has failed its proof; the page is not read another way.
        if (sourceUrlUsesSpecializedContentFetcher($url, true) || (siteRuleTrial() !== null && siteRuleFor($url) !== null)) {
            if ($unreachableUrls !== null) $unreachableUrls[] = $url;
            continue;
        }

        if (!array_key_exists($url, $urlTextCache)) {
            $host = (string)(parse_url($url, PHP_URL_HOST) ?: '');
            throttleHostRequest($host);
            $document = fetchUrlDocument($url, $timeoutSecs);
            // A timeout leaves no status at all, and is transient - a large statute PDF
            // regularly overruns a cold-start budget and then reads in about a second.
            // Caching that marked the URL dead for the rest of the process, so every
            // later source sharing it inherited a failure that was never real.
            $decided = !empty($document['ok']) || (int)($document['status'] ?? 0) > 0;
            if ($decided) {
                $urlFetchOkCache[$url] = !empty($document['ok']);
                $urlTextCache[$url] = (string)$document['text'];
                $urlHtmlCache[$url] = (string)$document['html'];
            }
        }

        $text = (string)($urlTextCache[$url] ?? '');
        // The AI excerpt reader reads the same page, without a second request. Recorded on every use, not only at the
        // fetch, because many sources share one cached chapter page.
        if ($text !== '') sourceFetchedPageText($url, $text, (string)($urlHtmlCache[$url] ?? ''));
        if ($text === '') {
            // Distinguishes a genuinely unreachable/blocked URL (network error, bot-
            // blocking WAF, dead link) from a source that simply has no URL at all,
            // so the reviewer sees why a citation has no grounding text instead of
            // the recommendation silently reading as generic with no explanation.
            if ($unreachableUrls !== null && !($urlFetchOkCache[$url] ?? false)) {
                $unreachableUrls[] = $url;
            }
            continue;
        }

        // Locate each cited section's actual text rather than assuming it falls within
        // the page's first N characters, which for a whole-chapter page it usually does
        // not. Strategy order and rationale live on extractCitedSectionExcerpts().
        //
        // IMPORTANT CAVEAT (confirmed by direct testing): some legislature sites
        // (Nevada verified) return DIFFERENT raw HTML for the same URL across
        // successive requests — the same section sometimes renders as a clean
        // heading and sometimes only as a line-wrapped mid-paragraph cross-
        // reference. No extraction strategy can guarantee a match on every run
        // against such a site; $unanchoredTokens exists precisely so that a miss is
        // visible to a reviewer instead of silently shipping unrelated page content
        // as if it were the located section.
        $sectionExcerpts = extractCitedSectionExcerpts(
            (string)($urlHtmlCache[$url] ?? ''),
            $text,
            $sectionTokens,
            $maxCharsPerUrl,
            $foundTokens
        );

        if (empty($sectionExcerpts) && empty($sectionTokens)) {
            // A citation carrying no section number at all (e.g. a named regulation or
            // guidance document) has nothing to anchor to, so the page itself IS the
            // cited material. This is the only remaining case where page-start content
            // is legitimate; a citation WITH section numbers that could not be located
            // now yields no excerpt instead of chapter preamble masquerading as the
            // cited provision.
            $sectionExcerpts = [substr($text, 0, $maxCharsPerUrl)];
        }

        foreach ($sectionExcerpts as $excerpt) {
            if ($usedChars >= $maxTotalChars) break;
            $excerpt = substr($excerpt, 0, max(0, $maxTotalChars - $usedChars));
            if (trim($excerpt) === '') continue;
            $blocks[] = $excerpt;
            $usedChars += strlen($excerpt);
        }
    }

    if ($unanchoredTokens !== null) {
        foreach ($sectionTokens as $token) {
            if (!isset($foundTokens[$token])) {
                $unanchoredTokens[] = $token;
            }
        }
    }

    return trim(implode("\n\n", $blocks));
}

function loadTemplateVariableCatalogForAIContext(): array
{
    static $catalog = null;
    if ($catalog !== null) {
        return $catalog;
    }

    $catalog = [];
    $path = __DIR__ . '/../formfields.json';
    if (!is_file($path)) {
        return $catalog;
    }

    $json = @file_get_contents($path);
    $data = json_decode((string)$json, true);
    if (!is_array($data)) {
        return $catalog;
    }

    foreach ($data as $sectionKey => $sectionDef) {
        if ((string)$sectionKey === 'setup') {
            // Ignore app setup/config section for template-brief synthesis context.
            continue;
        }
        if (!is_array($sectionDef)) continue;

        foreach ($sectionDef as $fieldKey => $fieldDef) {
            if (!is_string($fieldKey) || !is_array($fieldDef)) continue;
            if ($fieldKey === 'setup' || str_starts_with($fieldKey, 'section_') || str_starts_with($fieldKey, '_')) continue;
            if (!array_key_exists('type', $fieldDef)) continue;

            if (isset($catalog[$fieldKey])) continue;

            $label = trim((string)($fieldDef['label'] ?? $fieldKey));
            $help = trim((string)($fieldDef['hlpMsg'] ?? $fieldDef['helpMsg'] ?? $fieldDef['description'] ?? ''));
            $type = trim((string)($fieldDef['type'] ?? ''));

            if ($help !== '' && function_exists('mb_substr') && mb_strlen($help) > 300) {
                $help = mb_substr($help, 0, 300) . '...';
            } elseif ($help !== '' && strlen($help) > 300) {
                $help = substr($help, 0, 300) . '...';
            }

            $catalog[$fieldKey] = [
                'label' => $label,
                'description' => $help,
                'type' => $type,
            ];
        }
    }

    ksort($catalog);

    return $catalog;
}

function loadTemplateFunctionCatalogForAIContext(): array
{
    static $catalog = null;
    if ($catalog !== null) {
        return $catalog;
    }

    $catalog = [];
    try {
        $handler = new TemplateExpressionHandler();
        $functions = array_values(array_unique(array_filter(array_map('strval', $handler->getAvailableFunctions()), static function ($name) {
            return trim((string)$name) !== '';
        })));
        sort($functions, SORT_NATURAL | SORT_FLAG_CASE);
        $catalog = $functions;
    } catch (\Throwable $e) {
        // Keep recommendation context resilient even if function catalog discovery fails.
        $catalog = [];
    }

    return $catalog;
}

function topicContextFieldMap(): array
{
    // Legacy fallback map retained for safety if catalog parameters are missing.
    return [
        'assessments' => ['annual_budget', 'dues_monthly', 'dues_frequency', 'num_homes'],
        'reserves' => ['reserve_amount', 'annual_budget', 'num_homes'],
        'election' => ['num_directors', 'quorum', 'num_homes', 'board_elections'],
        'meetings' => ['meeting_frequency', 'board_meeting_schedule', 'num_directors'],
        'architectural' => ['assn_type', 'dwelling_type', 'num_homes'],
        'enforcement' => ['assn_type', 'num_homes'],
        'disclosures' => ['assn_type', 'state_abbr', 'num_homes'],
        'corp_structure' => ['assn_type', 'incorporated', 'num_directors'],
        'fiduciary' => ['assn_type', 'num_directors'],
        'rules' => ['assn_type', 'num_homes'],
    ];
}

function loadAdaptiveTopicCatalog(): array
{
    static $catalog = null;
    if ($catalog !== null) {
        return $catalog;
    }

    $catalogPath = __DIR__ . '/../gendocs/legal_packages/adaptive_topic_catalog.json';
    if (!is_file($catalogPath)) {
        $catalog = [];
        return $catalog;
    }

    $raw = @file_get_contents($catalogPath);
    $data = is_string($raw) ? json_decode($raw, true) : null;
    $catalog = is_array($data) ? $data : [];
    return $catalog;
}

function loadContextKeyCatalog(): array
{
    $defaultProfiles = [];

    $path = __DIR__ . '/../gendocs/legal_packages/context_key_catalog.json';
    if (!is_file($path)) {
        return $defaultProfiles;
    }

    $raw = @file_get_contents($path);
    $decoded = is_string($raw) ? json_decode($raw, true) : null;
    $profiles = is_array($decoded['profiles'] ?? null) ? $decoded['profiles'] : [];
    if (empty($profiles)) {
        return $defaultProfiles;
    }

    $out = [];
    foreach ($profiles as $profile) {
        if (!is_array($profile)) continue;
        $key = normalizeContextKey((string)($profile['key'] ?? ''));
        if ($key === '') continue;
        $out[] = [
            'key' => $key,
            'label' => trim((string)($profile['label'] ?? $key)),
            'description' => trim((string)($profile['description'] ?? '')),
        ];
    }

    if (empty($out)) {
        return $defaultProfiles;
    }

    return $out;
}

function mergeAdaptiveTopicParams(array $base, array $overlay): array
{
    foreach ($overlay as $k => $v) {
        $base[$k] = $v;
    }
    return $base;
}

function resolveAdaptiveTopicParameters(string $topicKey, string $category): array
{
    $catalog = loadAdaptiveTopicCatalog();
    $defaults = is_array($catalog['defaults'] ?? null) ? $catalog['defaults'] : [];
    $categoryDefaults = is_array($catalog['category_defaults'][$category] ?? null) ? $catalog['category_defaults'][$category] : [];
    $topicOverrides = is_array($catalog['topic_overrides'][$topicKey] ?? null) ? $catalog['topic_overrides'][$topicKey] : [];

    $resolved = mergeAdaptiveTopicParams($defaults, $categoryDefaults);
    $resolved = mergeAdaptiveTopicParams($resolved, $topicOverrides);

    // Normalize expected field types for downstream UI/editor behavior.
    $resolved['entry_purpose'] = trim((string)($resolved['entry_purpose'] ?? ''));
    $resolved['placement_mode'] = trim((string)($resolved['placement_mode'] ?? ''));
    $resolved['target_length_words_min'] = (int)($resolved['target_length_words_min'] ?? 0);
    $resolved['target_length_words_max'] = (int)($resolved['target_length_words_max'] ?? 0);
    $resolved['structure_hint'] = trim((string)($resolved['structure_hint'] ?? ''));
    $resolved['must_include'] = array_values(array_filter(array_map('strval', is_array($resolved['must_include'] ?? null) ? $resolved['must_include'] : []), static function ($v) {
        return trim((string)$v) !== '';
    }));
    $resolved['must_avoid'] = array_values(array_filter(array_map('strval', is_array($resolved['must_avoid'] ?? null) ? $resolved['must_avoid'] : []), static function ($v) {
        return trim((string)$v) !== '';
    }));
    $resolved['allow_conditionals'] = !empty($resolved['allow_conditionals']);
    $resolved['conditional_max_per_entry'] = (int)($resolved['conditional_max_per_entry'] ?? 0);
    $resolved['require_branch_self_check'] = !empty($resolved['require_branch_self_check']);
    $resolved['variable_focus'] = array_values(array_filter(array_map('strval', is_array($resolved['variable_focus'] ?? null) ? $resolved['variable_focus'] : []), static function ($v) {
        return trim((string)$v) !== '';
    }));
    $resolved['search_terms'] = array_values(array_filter(array_map('strval', is_array($resolved['search_terms'] ?? null) ? $resolved['search_terms'] : []), static function ($v) {
        return trim((string)$v) !== '';
    }));
    $resolved['search_terms_reference'] = array_values(array_filter(array_map('strval', is_array($resolved['search_terms_reference'] ?? null) ? $resolved['search_terms_reference'] : []), static function ($v) {
        return trim((string)$v) !== '';
    }));
    $resolved['statutory_framing'] = trim((string)($resolved['statutory_framing'] ?? ''));

    return $resolved;
}

/**
 * Catalog fields the review UI may display but must never write.
 *
 * search_terms_reference is a curated legal-search baseline; an operator editing
 * the ordinary search_terms field should not be able to destroy it, so saves
 * carry it through untouched.
 *
 * statutory_framing names the body of law to search. It resolves per jurisdiction
 * (see resolveStatutoryFraming), so editing it here would silently retune every
 * jurisdiction at once — display it for diagnosis, but do not invite edits.
 */
function protectedAdaptiveTopicParamKeys(): array
{
    return ['search_terms_reference', 'statutory_framing', 'topic_description_reference'];
}

/**
 * A topic's description, falling back to the protected curated original when the
 * live manifest text is missing.
 *
 * manifest.json's topic_description is normally required and edited in place, but a
 * topic added or edited outside the admin form (direct manifest edit, merge conflict,
 * partial write) can leave it blank. topic_description_reference is a protected
 * snapshot in adaptive_topic_catalog.json's topic_overrides — never touched by the
 * manifest-editing save action — so it survives exactly the kind of accidental loss
 * this guards against.
 */
function topicDescriptionWithFallback(string $topicKey, string $manifestDescription): string
{
    $manifestDescription = trim($manifestDescription);
    if ($manifestDescription !== '') {
        return $manifestDescription;
    }

    $catalog = loadAdaptiveTopicCatalog();
    $override = is_array($catalog['topic_overrides'][$topicKey] ?? null) ? $catalog['topic_overrides'][$topicKey] : [];

    return trim((string)($override['topic_description_reference'] ?? ''));
}

/**
 * Resolved parameters for display alongside a specific jurisdiction.
 *
 * resolveAdaptiveTopicParameters() has no jurisdiction scope, so on its own it
 * would show a category-level framing while discovery actually searched a
 * jurisdiction-specific one — wrong precisely when an operator is checking why a
 * topic found nothing.
 */
function resolveAdaptiveTopicParametersForJurisdiction(string $topicKey, string $category, string $jurisdictionKey): array
{
    $resolved = resolveAdaptiveTopicParameters($topicKey, $category);
    $resolved['statutory_framing'] = resolveStatutoryFraming($jurisdictionKey, $topicKey, $category);

    return $resolved;
}

/**
 * Fields the operator can edit through the review UI. allow_conditionals,
 * conditional_max_per_entry, and require_branch_self_check are intentionally
 * excluded: they are internal AI safety guardrails, not user-facing authoring
 * decisions, so the UI never collects or overwrites them.
 */
function userEditableAdaptiveTopicParamKeys(): array
{
    return [
        'entry_purpose',
        'placement_mode',
        'target_length_words_min',
        'target_length_words_max',
        'structure_hint',
        'must_include',
        'must_avoid',
        'variable_focus',
        'search_terms',
    ];
}

function filterUserEditableAdaptiveTopicParams(array $params): array
{
    $out = [];
    foreach (userEditableAdaptiveTopicParamKeys() as $key) {
        if (!array_key_exists($key, $params)) continue;
        $out[$key] = $params[$key];
    }
    if (isset($out['target_length_words_min'])) {
        $out['target_length_words_min'] = (int)$out['target_length_words_min'];
    }
    if (isset($out['target_length_words_max'])) {
        $out['target_length_words_max'] = (int)$out['target_length_words_max'];
    }
    foreach (['must_include', 'must_avoid', 'variable_focus', 'search_terms'] as $listKey) {
        if (!isset($out[$listKey])) continue;
        $out[$listKey] = array_values(array_filter(array_map(static function ($v) {
            return trim((string)$v);
        }, is_array($out[$listKey]) ? $out[$listKey] : []), static function ($v) {
            return $v !== '';
        }));
    }
    if (isset($out['entry_purpose'])) {
        $out['entry_purpose'] = trim((string)$out['entry_purpose']);
    }
    if (isset($out['placement_mode'])) {
        $out['placement_mode'] = trim((string)$out['placement_mode']);
    }
    if (isset($out['structure_hint'])) {
        $out['structure_hint'] = trim((string)$out['structure_hint']);
    }
    return $out;
}

/**
 * Return only meaningful user-editable topic-guidance values.
 *
 * This is the backend counterpart to the dialogs' sparse submit behavior: if a
 * field is left blank/unset, it should not become an explicit topic override.
 * Keeping this logic here gives Add Topic/Subtopic creation and later topic
 * override editing a single source of truth for what counts as a real value.
 */
function sparseUserEditableAdaptiveTopicParams(array $params): array
{
    $out = filterUserEditableAdaptiveTopicParams($params);

    foreach (['entry_purpose', 'placement_mode', 'structure_hint'] as $textKey) {
        if (isset($out[$textKey]) && trim((string)$out[$textKey]) === '') {
            unset($out[$textKey]);
        }
    }

    foreach (['target_length_words_min', 'target_length_words_max'] as $numKey) {
        if (isset($out[$numKey]) && (int)$out[$numKey] <= 0) {
            unset($out[$numKey]);
        }
    }

    foreach (['must_include', 'must_avoid', 'variable_focus', 'search_terms'] as $listKey) {
        if (isset($out[$listKey]) && (!is_array($out[$listKey]) || count($out[$listKey]) === 0)) {
            unset($out[$listKey]);
        }
    }

    return $out;
}

function validateAndNormalizeCatalogGuidanceParams(array $params, ?string &$error = null): array
{
    $error = null;
    $editable = sparseUserEditableAdaptiveTopicParams($params);

    if (isset($editable['placement_mode'])) {
        $allowedPlacement = ['inline', 'standalone', 'flexible'];
        if (!in_array((string)$editable['placement_mode'], $allowedPlacement, true)) {
            $error = 'placement_mode must be one of: inline, standalone, flexible.';
            return [];
        }
    }

    if (isset($editable['structure_hint'])) {
        $allowedStructure = ['single_sentence', 'single_paragraph', 'multi_paragraph', 'list', 'mixed'];
        if (!in_array((string)$editable['structure_hint'], $allowedStructure, true)) {
            $error = 'structure_hint must be one of: single_sentence, single_paragraph, multi_paragraph, list, mixed.';
            return [];
        }
    }

    $minWords = isset($editable['target_length_words_min']) ? (int)$editable['target_length_words_min'] : 0;
    $maxWords = isset($editable['target_length_words_max']) ? (int)$editable['target_length_words_max'] : 0;
    if ($minWords > 0 && $maxWords > 0 && $minWords > $maxWords) {
        $error = 'target_length_words_min cannot exceed target_length_words_max.';
        return [];
    }

    foreach (['entry_purpose', 'structure_hint'] as $textKey) {
        if (!isset($editable[$textKey])) continue;
        if (strlen((string)$editable[$textKey]) > 2000) {
            $error = $textKey . ' is too long (max 2000 characters).';
            return [];
        }
    }

    foreach (['must_include', 'must_avoid', 'variable_focus', 'search_terms'] as $listKey) {
        if (!isset($editable[$listKey])) continue;
        $items = is_array($editable[$listKey]) ? $editable[$listKey] : [];
        if (count($items) > 100) {
            $error = $listKey . ' has too many entries (max 100).';
            return [];
        }
        foreach ($items as $item) {
            if (strlen((string)$item) > 500) {
                $error = $listKey . ' contains an entry longer than 500 characters.';
                return [];
            }
        }
    }

    return $editable;
}

function normalizeAdaptiveTopicParametersForStorage(array $params): array
{
    return [
        'entry_purpose' => trim((string)($params['entry_purpose'] ?? '')),
        'placement_mode' => trim((string)($params['placement_mode'] ?? '')),
        'target_length_words_min' => (int)($params['target_length_words_min'] ?? 0),
        'target_length_words_max' => (int)($params['target_length_words_max'] ?? 0),
        'structure_hint' => trim((string)($params['structure_hint'] ?? '')),
        'must_include' => array_values(array_filter(array_map(static function ($v) {
            return trim((string)$v);
        }, is_array($params['must_include'] ?? null) ? $params['must_include'] : []), static function ($v) {
            return $v !== '';
        })),
        'must_avoid' => array_values(array_filter(array_map(static function ($v) {
            return trim((string)$v);
        }, is_array($params['must_avoid'] ?? null) ? $params['must_avoid'] : []), static function ($v) {
            return $v !== '';
        })),
        'allow_conditionals' => !empty($params['allow_conditionals']),
        'conditional_max_per_entry' => (int)($params['conditional_max_per_entry'] ?? 0),
        'require_branch_self_check' => !empty($params['require_branch_self_check']),
        'variable_focus' => array_values(array_filter(array_map(static function ($v) {
            return trim((string)$v);
        }, is_array($params['variable_focus'] ?? null) ? $params['variable_focus'] : []), static function ($v) {
            return $v !== '';
        })),
        'search_terms' => array_values(array_filter(array_map(static function ($v) {
            return trim((string)$v);
        }, is_array($params['search_terms'] ?? null) ? $params['search_terms'] : []), static function ($v) {
            return $v !== '';
        })),
        'statutory_framing' => trim((string)($params['statutory_framing'] ?? '')),
    ];
}

/**
 * Merge only user-editable fields into the topic's catalog override. Internal
 * AI safety guardrail fields (allow_conditionals, conditional_max_per_entry,
 * require_branch_self_check) are never written here, so they always continue
 * to resolve from category/global defaults (or whatever an architect has set
 * directly in the catalog file) regardless of what the review UI submits.
 */
function saveAdaptiveTopicCatalogTopicOverride(string $topicKey, array $editableParams): bool
{
    $catalogPath = __DIR__ . '/../gendocs/legal_packages/adaptive_topic_catalog.json';
    $raw = @file_get_contents($catalogPath);
    $catalog = is_string($raw) ? json_decode($raw, true) : null;
    if (!is_array($catalog)) {
        $catalog = [
            'schema_version' => '1.0',
            'defaults' => [],
            'category_defaults' => [],
            'topic_overrides' => [],
        ];
    }
    if (!is_array($catalog['topic_overrides'] ?? null)) {
        $catalog['topic_overrides'] = [];
    }

    // Replace (not merge) the stored override with exactly what was
    // submitted. The Optional Parameters dialog always loads and edits the
    // complete override state for a topic, so a field the operator leaves
    // blank/unset means "no override for this field" and must actually be
    // removed here, not silently preserved from a prior save.
    $editable = sparseUserEditableAdaptiveTopicParams($editableParams);

    // Protected keys are exempt from that replace: they are never presented as
    // editable, so a submit that omits them means "unchanged", not "cleared".
    $existing = is_array($catalog['topic_overrides'][$topicKey] ?? null) ? $catalog['topic_overrides'][$topicKey] : [];
    foreach (protectedAdaptiveTopicParamKeys() as $protectedKey) {
        if (array_key_exists($protectedKey, $existing)) {
            $editable[$protectedKey] = $existing[$protectedKey];
        }
    }

    $catalog['topic_overrides'][$topicKey] = $editable;

    $encoded = json_encode($catalog, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    if (!is_string($encoded) || $encoded === '') {
        return false;
    }
    return @file_put_contents($catalogPath, $encoded . "\n") !== false;
}

function saveAdaptiveTopicCatalog(array $catalog): bool
{
    $catalogPath = __DIR__ . '/../gendocs/legal_packages/adaptive_topic_catalog.json';
    $encoded = json_encode($catalog, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    if (!is_string($encoded) || $encoded === '') {
        return false;
    }
    return @file_put_contents($catalogPath, $encoded . "\n") !== false;
}


function loadFormfieldDescriptionsForKeys(array $keys): array
{
    $catalog = loadTemplateVariableCatalogForAIContext();

    $result = [];
    foreach ($keys as $key) {
        if (!isset($catalog[$key])) continue;
        $result[$key] = $catalog[$key];
    }

    return $result;
}

function buildRecommendationContext(array $item, array $rules, string $jKey, string $layer): array
{
    $category = (string)($item['category'] ?? '');
    $topicKey = (string)($item['topic_key'] ?? '');
    $resolvedParameters = resolveAdaptiveTopicParameters($topicKey, $category);

    // AI-facing parameters are intentionally NOT the fully-resolved
    // defaults/category_defaults/topic_overrides merge. The AI client's
    // system prompt treats a non-empty "Adaptive Topic Parameters" block as an
    // overriding instruction that supersedes its own general length/style
    // guidance (instruction 1). If we always sent the resolved merge, the
    // catalog's global defaults or category defaults would silently override
    // that guidance for every topic, even ones with no explicit operator
    // override. So only forward the raw, explicit topic_overrides entry (if
    // any) to the AI. defaults/category_defaults remain available via
    // resolveAdaptiveTopicParameters() for review-UI display and queue
    // generation, but are not sent to the model as overrides.
    $entryCatalog = loadAdaptiveTopicCatalog();
    $topicOverridesMap = is_array($entryCatalog['topic_overrides'] ?? null) ? $entryCatalog['topic_overrides'] : [];
    $explicitOverride = is_array($topicOverridesMap[$topicKey] ?? null) ? $topicOverridesMap[$topicKey] : [];

    $catalog = loadTemplateVariableCatalogForAIContext();
    $allFieldDescriptions = $catalog;

    $priorityKeys = [
        'assn_ID',
        'assn_name',
        'formal_name',
        'assn_type',
        'dwelling_type',
        'num_homes',
        'num_directors',
        'state_abbr',
        'country',
        'incorporated',
    ];

    $topicMap = topicContextFieldMap();
    $topicKeys = $resolvedParameters['variable_focus'] ?? [];
    if (!is_array($topicKeys) || empty($topicKeys)) {
        $topicKeys = $topicMap[$category] ?? [];
    }

    $priorityFieldDescriptions = loadFormfieldDescriptionsForKeys(array_values(array_unique(array_merge($priorityKeys, $topicKeys))));
    $topicFieldDescriptions = loadFormfieldDescriptionsForKeys($topicKeys);

    return [
        'jurisdiction' => $jKey,
        'layer' => $layer,
        'category' => $category,
        'topic_key' => $topicKey,
        'function_catalog' => loadTemplateFunctionCatalogForAIContext(),
        'priority_field_descriptions' => $priorityFieldDescriptions,
        'topic_field_descriptions' => $topicFieldDescriptions,
        'field_descriptions' => $allFieldDescriptions,
        'profile_values_included' => false,
        'ignore_sections' => ['setup'],
        'rules_effective_date' => (string)($rules['effective_date'] ?? ''),
        'topic_description' => (string)($item['description'] ?? ''),
        'adaptive_topic_parameters' => $explicitOverride,
    ];
}

function stripAuthorityUpdateGuidanceNotesFromEntry(string $content): string
{
    $text = str_replace(["\r\n", "\r"], "\n", (string)$content);
    $text = preg_replace('/^\s*_?Suggested authority update for this\s+(?:adaptive_topic|snippet):\s*review against[^\n]*\._?\s*$/imu', '', $text);
    $text = preg_replace('/\n{3,}/', "\n\n", (string)$text);
    return trim((string)$text);
}

function normalizeAdaptiveTopicTextForSimilarity(string $text): string
{
    $text = stripAuthorityUpdateGuidanceNotesFromEntry($text);
    $text = function_exists('mb_strtolower') ? mb_strtolower($text, 'UTF-8') : strtolower($text);
    $text = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', (string)$text);
    $text = preg_replace('/\s+/u', ' ', (string)$text);
    return trim((string)$text);
}

function adaptiveTopicTextMeetsDeterministicParameters(string $text, array $params): bool
{
    global $legal_check_cache_policy;

    $trimmed = trim($text);
    if ($trimmed === '' || \HOAKit\AI\AbstractAiClient::looksTruncated($trimmed)) {
        return false;
    }

    $wordCountTolerance = is_array($legal_check_cache_policy ?? null)
        ? (float)($legal_check_cache_policy['word_count_tolerance'] ?? 0.10)
        : 0.10;
    $wordCountTolerance = max(0.0, min(0.50, $wordCountTolerance));
    $wordCount = \HOAKit\AI\AbstractAiClient::countWords($trimmed);
    $minWords = (int)($params['target_length_words_min'] ?? 0);
    $maxWords = (int)($params['target_length_words_max'] ?? 0);
    if ($minWords > 0 && $wordCount < (int)floor($minWords * (1 - $wordCountTolerance))) {
        return false;
    }
    if ($maxWords > 0 && $wordCount > (int)ceil($maxWords * (1 + $wordCountTolerance))) {
        return false;
    }

    $normalized = normalizeAdaptiveTopicTextForSimilarity($trimmed);
    foreach (array_values(is_array($params['must_include'] ?? null) ? $params['must_include'] : []) as $term) {
        $needle = normalizeAdaptiveTopicTextForSimilarity((string)$term);
        if ($needle !== '' && strpos($normalized, $needle) === false) {
            return false;
        }
    }
    foreach (array_values(is_array($params['must_avoid'] ?? null) ? $params['must_avoid'] : []) as $term) {
        $needle = normalizeAdaptiveTopicTextForSimilarity((string)$term);
        if ($needle !== '' && strpos($normalized, $needle) !== false) {
            return false;
        }
    }

    return true;
}

function adaptiveTopicTextIsMinorEditOf(string $current, string $baseline, array $params): bool
{
    global $legal_check_cache_policy;

    if (!adaptiveTopicTextMeetsDeterministicParameters($current, $params)) {
        return false;
    }
    $currentNorm = normalizeAdaptiveTopicTextForSimilarity($current);
    $baselineNorm = normalizeAdaptiveTopicTextForSimilarity($baseline);
    if ($currentNorm === '' || $baselineNorm === '') {
        return false;
    }
    if ($currentNorm === $baselineNorm) {
        return true;
    }
    $maxLen = max(strlen($currentNorm), strlen($baselineNorm));
    if ($maxLen === 0) {
        return false;
    }

    $distance = levenshtein($currentNorm, $baselineNorm);
    $similarity = 1 - ($distance / $maxLen);
    $threshold = is_array($legal_check_cache_policy ?? null)
        ? (float)($legal_check_cache_policy['minor_edit_similarity_threshold'] ?? 0.95)
        : 0.95;
    $threshold = max(0.80, min(1.0, $threshold));
    return $similarity >= $threshold;
}

function buildDeterministicRecommendation(string $previousText, array $item, array $sourcesConsulted, array $rules): array
{
    // Deterministic logic cannot complete a cut-off entry, so it must not report a
    // clean "no change needed" that hides one.
    $truncationWarning = \HOAKit\AI\AbstractAiClient::looksTruncated($previousText)
        ? ' WARNING: the current text appears truncated and requires AI regeneration before acceptance.'
        : '';
    $text = stripAuthorityUpdateGuidanceNotesFromEntry($previousText);
    $trimmed = trim($text);
    $citations = [];
    foreach ($sourcesConsulted as $source) {
        if (!is_array($source)) continue;
        $citation = trim((string)($source['citation'] ?? ''));
        if ($citation !== '' && $citation !== 'No source listed') {
            $citations[] = preg_replace('/\s+/', ' ', $citation);
        }
    }
    $citations = array_values(array_unique(array_filter($citations, static function ($value) {
        return trim((string)$value) !== '';
    })));

    $effectiveDate = trim((string)($rules['effective_date'] ?? ''));
    if ($effectiveDate === '') {
        foreach ($sourcesConsulted as $source) {
            if (!is_array($source)) continue;
            $sourceDate = trim((string)($source['change_effective_date'] ?? ''));
            if ($sourceDate !== '') {
                $effectiveDate = $sourceDate;
                break;
            }
        }
    }
    $type = (string)($item['type'] ?? 'content');

    if ($trimmed === '' || empty($citations)) {
        return [
            'text' => $previousText,
            'changed' => false,
            'confidence' => 0.35,
            'risk' => 'low_risk',
            'notes' => 'No deterministic change generated because source citation or content was unavailable.' . $truncationWarning,
        ];
    }

    $missingCitations = array_values(array_filter($citations, static function ($citation) use ($trimmed) {
        return stripos($trimmed, $citation) === false;
    }));

    if (empty($missingCitations)) {
        return [
            'text' => $previousText,
            'changed' => false,
            'confidence' => 0.45,
            'risk' => 'low_risk',
            'notes' => 'No deterministic change generated because the current text already appears to reference the consulted source citations.' . $truncationWarning,
        ];
    }

    return [
        'text' => $text,
        'changed' => false,
        'confidence' => 0.62,
        'risk' => 'low_risk',
        'notes' => 'Deterministic fallback kept text unchanged; consulted source citations were not explicitly present in the current text and should be reviewed in the Sources workflow.' . $truncationWarning,
    ];
}

// ============================================================================
// GROUNDING OVERRIDES (human-confirmed despite an unreachable/unanchored source)
// ============================================================================
// When a source can't be automatically verified (dead link, or a page that loaded
// but couldn't be matched to the cited section — e.g. a JS-rendered site), synthesis
// confidence is mechanically capped so it can never be bulk-approved by Auto-apply.
// If a human then reviews and accepts that exact recommendation anyway, that
// judgment should count for something on the NEXT regeneration of the same topic —
// otherwise every regeneration re-fails the same automated check and resets to the
// same capped confidence forever, even though a person already vetted it.
//
// An override is scoped to (jurisdiction, layer, topic_key) and stamped with a
// signature over the exact source citations consulted at approval time, so it
// automatically stops applying the moment that topic's source set actually changes
// — it never silently carries forward stale trust onto a different, unreviewed set
// of sources.
function groundingOverridesPath(string $jKey, string $layer): string
{
    $base = $layer === 'system' ? systemBase() : authorBase();
    if ($base === '') return '';
    $dir = $base . '/cache/grounding_overrides';
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    $safe = preg_replace('/[^a-z0-9_\-]/', '_', strtolower($jKey));
    return is_dir($dir) ? ($dir . '/' . $safe . '.json') : '';
}

function loadGroundingOverrides(string $jKey, string $layer): array
{
    $path = groundingOverridesPath($jKey, $layer);
    if ($path === '' || !is_file($path)) return [];
    $data = json_decode((string)@file_get_contents($path), true);
    return is_array($data) ? $data : [];
}

function saveGroundingOverrides(string $jKey, string $layer, array $overrides): bool
{
    $path = groundingOverridesPath($jKey, $layer);
    if ($path === '') return false;
    return @file_put_contents($path, json_encode($overrides, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) !== false;
}

/** Stable signature over a topic's currently-consulted source citations. */
function sourcesSignatureForOverride(array $sourcesConsulted): string
{
    $citations = [];
    foreach ($sourcesConsulted as $source) {
        if (!is_array($source)) continue;
        $citation = trim((string)($source['citation'] ?? ''));
        if ($citation !== '') $citations[] = strtolower($citation);
    }
    sort($citations);
    return $citations === [] ? '' : hash('sha256', implode('|', $citations));
}

/** Records that a human accepted this topic's recommendation despite a source-grounding gap. */
function recordGroundingOverride(string $jKey, string $layer, string $topicKey, string $sourcesSignature, array $reviewer, string $note = ''): void
{
    if ($jKey === '' || $topicKey === '' || $sourcesSignature === '') return;
    $overrides = loadGroundingOverrides($jKey, $layer);
    $overrides[$topicKey] = [
        'sources_signature' => $sourcesSignature,
        'approved_at' => date('c'),
        'approved_by' => $reviewer,
        'note' => $note,
    ];
    saveGroundingOverrides($jKey, $layer, $overrides);
}

/** True only if a human previously approved this exact topic against this exact source set. */
function hasActiveGroundingOverride(string $jKey, string $layer, string $topicKey, string $sourcesSignature): bool
{
    if ($sourcesSignature === '') return false;
    $entry = loadGroundingOverrides($jKey, $layer)[$topicKey] ?? null;
    return is_array($entry) && (string)($entry['sources_signature'] ?? '') === $sourcesSignature;
}

function buildRecommendationWithClaudeFallback(string $previousText, array $item, array $sourcesConsulted, array $rules, array $recommendationContext = [], string $jKey = '', string $layer = 'system'): array
{
    global $ai_provider, $ai_api_key, $ai_model, $ai_legal_model, $ai_model_strategy, $ai_api_base, $ai_timeout_secs;

    $fallbackReason = '';

    $modelForLegal = trim((string)($ai_legal_model ?? ''));
    if ($modelForLegal === '') {
        $modelForLegal = (string)$ai_model;
    }

    if (!empty($ai_api_key) && !empty($modelForLegal)) {
        try {
            $recommendationCalibrator = \HOAKit\AI\AiCallCalibrator::forFlow('recommendation', (string)$modelForLegal);
            $client = makeConfiguredAiClient((string)$modelForLegal, $recommendationCalibrator->timeoutSecs(1));

            $preparedSources = [];
            $unreachableUrls = [];
            $unanchoredTokens = [];
            $excerptPolicy = sourceValidationPolicy();
            foreach ($sourcesConsulted as $source) {
                if (!is_array($source)) continue;
                $candidate = $source;
                $sourceExcerpt = fetchSourceExcerptForRecommendation($candidate, $excerptPolicy['excerpt_chars_per_url'], $excerptPolicy['excerpt_chars_total'], $unreachableUrls, $unanchoredTokens, $excerptPolicy['fetch_timeout_secs']);
                if ($sourceExcerpt !== '') {
                    $candidate['source_excerpt'] = $sourceExcerpt;
                }
                $preparedSources[] = $candidate;
            }
            $unreachableUrls = array_values(array_unique($unreachableUrls));
            $unanchoredTokens = array_values(array_unique($unanchoredTokens));

            if (empty($preparedSources)) {
                $preparedSources = [['citation' => 'No source listed']];
            }

            $topicType = (string)($item['type'] ?? 'content');
            $recommendationBudget = (int)($GLOBALS['ai_recommendation_max_tokens'] ?? 8000);
            $claudeResult = $client->generateRecommendation($previousText, $preparedSources, $topicType, $recommendationBudget, $recommendationContext);

            // A cut-off entry is a defect, not a state a reviewer should be asked to accept,
            // so "no change needed" is not an allowed outcome while the source is truncated.
            $sourceTruncated = \HOAKit\AI\AbstractAiClient::looksTruncated($previousText);
            if ($sourceTruncated && !empty($claudeResult['ok']) && (string)$claudeResult['suggested_text'] === $previousText) {
                $retryBudget = $recommendationCalibrator->maxTokens(mb_strlen($previousText), 2.5, $recommendationBudget);
                $retryClient = makeConfiguredAiClient((string)$modelForLegal, $recommendationCalibrator->timeoutSecs(2));
                $retry = $retryClient->generateRecommendation($previousText, $preparedSources, $topicType, $retryBudget, $recommendationContext);
                if (!empty($retry['ok']) && (string)$retry['suggested_text'] !== $previousText) {
                    $claudeResult = $retry;
                }
            }

            if ($claudeResult['ok']) {
                $notes = 'Claude-generated recommendation based on consulted source authority.';
                if (!empty($unreachableUrls)) {
                    $notes .= ' WARNING: could not fetch full text for ' . count($unreachableUrls) . ' consulted source URL(s) (network error or the site blocks automated access) — this recommendation may rely on the citation label alone for those authorities: ' . implode(', ', array_slice($unreachableUrls, 0, 3)) . (count($unreachableUrls) > 3 ? ', ...' : '') . '.';
                }
                if (!empty($unanchoredTokens)) {
                    $notes .= ' WARNING: the fetched source page(s) could not be matched to section(s) ' . implode(', ', array_slice($unanchoredTokens, 0, 6)) . (count($unanchoredTokens) > 6 ? ', ...' : '') . ' — the excerpt sent to the AI may be generic page content rather than the cited provision(s); verify against the official source before accepting.';
                }
                if ($sourceTruncated) {
                    $notes .= ' Current text was detected as truncated, so completion was required.';
                }
                if (!empty($claudeResult['still_truncated'])) {
                    $notes .= ' WARNING: the generated text still appears truncated and needs review before acceptance.';
                }
                if ($sourceTruncated && (string)$claudeResult['suggested_text'] === $previousText) {
                    $notes .= ' WARNING: regeneration did not complete the truncated text.';
                }

                // The AI's self-reported confidence reflects "is this well-written HOA
                // guidance," not "is this actually grounded in the cited authority" — it
                // has no way to know an excerpt was silently missing/unlocatable (that's
                // exactly how a 0.75-confidence, zero-grounding record made it look fine).
                // Mechanically discounting confidence here — rather than only noting the
                // gap in decision_notes a reviewer could skim past — keeps it below any
                // reasonable auto-apply threshold (default 0.75) so an ungrounded draft
                // can never be bulk-approved by confidence alone; it still requires a
                // human to read the warning and decide.
                //
                // The two gap types are NOT equally severe: a dead link means zero
                // evidence exists at all, while "loaded but couldn't be matched to the
                // cited section" (e.g. a JS-rendered site — see AL) is a limitation of
                // OUR anchor-matching heuristic, not proof the citation is wrong. Only the
                // harder cap applies when a URL is truly unreachable.
                $topicKeyForOverride = (string)($item['topic_key'] ?? '');
                $sourcesSignature = sourcesSignatureForOverride($sourcesConsulted);
                $groundingOverridden = hasActiveGroundingOverride($jKey, $layer, $topicKeyForOverride, $sourcesSignature);

                $confidence = (float)$claudeResult['confidence'];
                if (!$groundingOverridden) {
                    if (!empty($unreachableUrls)) {
                        $confidence = min($confidence, 0.3);
                    }
                    if (!empty($unanchoredTokens)) {
                        $confidence = min($confidence, 0.6);
                    }
                } elseif (!empty($unreachableUrls) || !empty($unanchoredTokens)) {
                    $notes .= ' A reviewer previously accepted this topic against this exact set of sources despite the gap(s) above, so the automatic confidence penalty is not reapplied here.';
                }

                return [
                    'text' => $claudeResult['suggested_text'],
                    'changed' => ($claudeResult['suggested_text'] !== $previousText),
                    'confidence' => $confidence,
                    'ai_self_confidence' => $claudeResult['ai_self_confidence'] ?? null,
                    'ai_self_confidence_reason' => (string)($claudeResult['ai_self_confidence_reason'] ?? ''),
                    'sources_signature' => $sourcesSignature,
                    'grounding_overridden' => $groundingOverridden,
                    'risk' => 'substantive',
                    'notes' => $notes,
                    'source' => 'claude',
                    'source_text_truncated' => $sourceTruncated,
                    'still_truncated' => !empty($claudeResult['still_truncated']),
                    'provider' => $claudeResult['provider'] ?? (string)$ai_provider,
                    'request_id' => $claudeResult['request_id'] ?? '',
                ];
            }
            $fallbackReason = trim((string)($claudeResult['error'] ?? ''));
        } catch (Exception $e) {
            $fallbackReason = trim((string)$e->getMessage());
        }
    } else {
        $missing = [];
        if (empty($ai_api_key)) $missing[] = 'AI API key';
        if (empty($modelForLegal)) $missing[] = 'legal AI model';
        $fallbackReason = 'AI generation is not configured for this request (missing ' . implode(' and ', $missing) . ').';
    }

    $deterministic = buildDeterministicRecommendation($previousText, $item, $sourcesConsulted, $rules);
    $deterministic['source'] = 'deterministic';
    if ($fallbackReason !== '') {
        $deterministic['notes'] = trim((string)($deterministic['notes'] ?? '')) . ' Fallback reason: Claude comparison unavailable (' . $fallbackReason . ').';
    }
    return $deterministic;
}

/**
 * Which sources a run could draw on: citation, page, subjects and status of each. Screening
 * results are left out, so re-screening alone does not invalidate a completed run.
 */
function checkRunSourcesFingerprint(array $rules): string
{
    $rows = [];
    foreach ((array)($rules['sources'] ?? []) as $s) {
        if (!is_array($s)) continue;
        $topics = array_map('strval', (array)($s['topic_keys'] ?? []));
        sort($topics);
        $rows[] = [trim((string)($s['citation'] ?? '')), trim((string)($s['url'] ?? '')), $topics, (string)($s['admission_status'] ?? '')];
    }
    sort($rows);
    return hash('sha256', (string)json_encode($rows));
}

/**
 * A completed run may be replayed while the Adaptive Topic still matches either the
 * source text reviewed by the run, the accepted text that run already activated,
 * or a minor editorial variation that still satisfies deterministic catalog guardrails.
 */
function checkRunMatchesCurrentEntryText(array $run, string $topicKeyFilter = '', string $categoryFilter = ''): bool
{
    // A run whose in-scope records are ALL evidence-stage (e.g. leftover from a Verify-All
    // pass, preserved across scopes by runSourceValidityCheck's record-preservation) has
    // nothing here to compare, so the loop below would never find a mismatch and this would
    // vacuously return true — reporting "cached, nothing to do" even though NO synthesis has
    // ever actually run for this scope. $checkedAny guards against that.
    $checkedAny = false;
    $topicOverrides = (array)(loadAdaptiveTopicCatalog()['topic_overrides'] ?? []);
    $canonicalize = static function ($value) use (&$canonicalize) {
        if (!is_array($value)) return $value;
        if (!array_is_list($value)) ksort($value);
        return array_map($canonicalize, $value);
    };
    foreach (($run['records'] ?? []) as $record) {
        if (!is_array($record)) continue;
        if (strtolower(trim((string)($record['record_stage'] ?? 'synthesis'))) !== 'synthesis') continue;
        $topicKey = trim((string)($record['entity']['topic_key'] ?? ''));
        if (!topicKeyMatchesScope($topicKey, $topicKeyFilter, $categoryFilter)) continue;
        if (!array_key_exists('canonical_text', $record)) continue;
        $path = (string)($record['entity']['path'] ?? '');
        if ($path === '') continue;
        $current = stripAuthorityUpdateGuidanceNotesFromEntry(is_file($path) ? (string)@file_get_contents($path) : '');
        $canonicalText = stripAuthorityUpdateGuidanceNotesFromEntry((string)$record['canonical_text']);
        $acceptedText = stripAuthorityUpdateGuidanceNotesFromEntry((string)($record['accepted_text'] ?? ''));
        $acceptedApplied = !empty($record['auto_applied'])
            && in_array((string)($record['decision'] ?? ''), ['accepted', 'accepted_with_edits'], true)
            && $acceptedText !== '';
        $params = is_array($record['adaptive_topic_parameters'] ?? null) ? $record['adaptive_topic_parameters'] : [];
        // The draft was written to the guidance in force then; replaying it after the guidance
        // changed silently ignored the change (us/al: a 300-word limit saved after a 395-word draft).
        $currentGuidance = is_array($topicOverrides[$topicKey] ?? null) ? $topicOverrides[$topicKey] : [];
        if (json_encode($canonicalize($params)) !== json_encode($canonicalize($currentGuidance))) {
            return false;
        }
        $matchesCanonical = $current === $canonicalText || adaptiveTopicTextIsMinorEditOf($current, $canonicalText, $params);
        $matchesAccepted = $acceptedApplied && ($current === $acceptedText || adaptiveTopicTextIsMinorEditOf($current, $acceptedText, $params));
        $checkedAny = true;
        if (!$matchesCanonical && !$matchesAccepted) {
            return false;
        }
    }
    return $checkedAny;
}

/**
 * Subjects this jurisdiction has a source for but no text of its own and no draft in the run: sources admitted after
 * the run was made (a whole-document read, a search) never reach it, and a replayed run drafts nothing new. Only
 * subjects that general guidance already covers qualify, since those are the ones generation can draft.
 *
 * @return string[]
 */
function checkRunUndraftedTopics(string $jKey, string $layer, array $rules, array $run, string $topicKeyFilter = '', string $categoryFilter = ''): array
{
    $base = $layer === 'system' ? systemBase() : authorBase();
    if ($base === '') return [];

    $drafted = [];
    foreach ((array)($run['records'] ?? []) as $record) {
        if (!is_array($record) || strtolower(trim((string)($record['record_stage'] ?? 'synthesis'))) !== 'synthesis') continue;
        // A draft accepted and written to file counts only while that file is there. Text retired when the subject lost its
        // last source is not a draft for the source admitted since: us/ct's architectural approval text was retired on
        // 2026-10-13 (its only source was a bill), § 47-230 was admitted, and the run kept being replayed while 'Next step'
        // asked for the topic to be drafted (2026-10-14). The file check below decides, since this loop knows no path.
        $written = !empty($record['auto_applied']) && in_array((string)($record['decision'] ?? ''), ['accepted', 'accepted_with_edits'], true);
        if ($written) continue;
        $drafted[strtolower(trim((string)($record['entity']['topic_key'] ?? '')))] = true;
    }

    [$country, $region] = array_pad(explode('/', $jKey, 2), 2, 'default');
    $general = [];
    if ($region !== 'default') $general[] = $country . '/default';
    if ($jKey !== 'global/default') $general[] = 'global/default';

    $known = array_flip(array_column(sourceDiscoveryTopicDefinitions([]), 'topic_key'));
    $awaiting = [];
    foreach (array_keys(array_intersect_key(sourceLinkedTopics($rules), $known)) as $topicKey) {
        if (!topicKeyMatchesScope($topicKey, $topicKeyFilter, $categoryFilter) || isset($drafted[strtolower($topicKey)])) continue;
        if (resolveLegalFilePath($base, $jKey, $topicKey)['full'] !== null) continue;
        foreach ($general as $parentKey) {
            if (resolveLegalFilePath($base, $parentKey, $topicKey)['full'] !== null) {
                $awaiting[] = $topicKey;
                break;
            }
        }
    }
    return $awaiting;
}

/**
 * True if a topic key falls within the given scope filters (empty filters match
 * everything). Shared by the record-preservation logic in `runSourceValidityCheck`
 * and the progress-count helpers below, so "in scope" means the same thing in both
 * places.
 */
function topicKeyMatchesScope(string $topicKey, string $topicKeyFilter, string $categoryFilter): bool
{
    if ($topicKeyFilter !== '') {
        return $topicKey === $topicKeyFilter;
    }
    if ($categoryFilter !== '' && $categoryFilter !== 'all') {
        return str_starts_with($topicKey, $categoryFilter . '/');
    }
    return true;
}

/**
 * Count distinct topic keys that have a synthesis-stage record. This is the
 * meaningful "completed" unit for progress reporting: a 'verify all' run can
 * accumulate far more total records than topics (one evidence record per
 * consulted source, per topic, plus one synthesis record per topic), so
 * count($records) is NOT a valid "completed" number against total topic
 * count and can exceed it (e.g. "234/38"). Distinct synthesized topics is
 * always <= the total topic count.
 *
 * $records may include topics preserved from OTHER scopes (categories/topic_keys)
 * carried forward from a prior run — see runSourceValidityCheck's record
 * preservation — so $topicKeyFilter/$categoryFilter restrict the count to the
 * current request's scope, or progress would show e.g. "8 of 2 synthesized".
 */
function countDistinctSynthesizedTopics(array $records, string $topicKeyFilter = '', string $categoryFilter = ''): int
{
    $topics = [];
    foreach ($records as $r) {
        if (!is_array($r)) continue;
        $stage = strtolower(trim((string)($r['record_stage'] ?? 'synthesis')));
        if ($stage !== 'synthesis') continue;
        $topicKey = trim((string)($r['entity']['topic_key'] ?? ''));
        if ($topicKey === '') continue;
        if (!topicKeyMatchesScope($topicKey, $topicKeyFilter, $categoryFilter)) continue;
        $topics[$topicKey] = true;
    }
    return count($topics);
}

/**
 * Re-derives a saved run's completed_count from its records. Discarding drafts left it at the figure from when the
 * run finished, so a later cached run reported drafts that no longer existed.
 */
function checkRunRefreshCompletedCount(array &$run): void
{
    $records = (array)($run['records'] ?? []);
    $topicKey = (string)($run['topic_key'] ?? '');
    $category = (string)($run['category'] ?? 'all');
    $run['completed_count'] = (string)($run['run_mode'] ?? '') === 'evidence_only'
        ? countDistinctTopicsWithEvidence($records, $topicKey, $category)
        : countDistinctSynthesizedTopics($records, $topicKey, $category);
}

/**
 * Topics this request drafted: distinct topics with a synthesis record that was not in the run before it. Records kept
 * from an earlier run (activated, accepted or awaiting review) are not new, however many the run now holds.
 */
function countNewlyDraftedTopics(array $records, array $previousRecords, string $topicKeyFilter = '', string $categoryFilter = ''): int
{
    $before = [];
    foreach ($previousRecords as $r) {
        if (is_array($r) && !empty($r['record_id'])) $before[(string)$r['record_id']] = true;
    }
    $topics = [];
    foreach ($records as $r) {
        if (!is_array($r) || strtolower(trim((string)($r['record_stage'] ?? 'synthesis'))) !== 'synthesis') continue;
        if (isset($before[(string)($r['record_id'] ?? '')])) continue;
        $topicKey = trim((string)($r['entity']['topic_key'] ?? ''));
        if ($topicKey === '' || !topicKeyMatchesScope($topicKey, $topicKeyFilter, $categoryFilter)) continue;
        $topics[$topicKey] = true;
    }
    return count($topics);
}

/**
 * Count distinct topic keys that have at least one evidence-stage record.
 * Used as the "completed" number for evidence_only (source relevance check)
 * runs, which deliberately never create synthesis records. See
 * countDistinctSynthesizedTopics() for why the scope filters matter.
 */
function countDistinctTopicsWithEvidence(array $records, string $topicKeyFilter = '', string $categoryFilter = ''): int
{
    $topics = [];
    foreach ($records as $r) {
        if (!is_array($r)) continue;
        $stage = strtolower(trim((string)($r['record_stage'] ?? 'synthesis')));
        if ($stage !== 'evidence') continue;
        $topicKey = trim((string)($r['entity']['topic_key'] ?? ''));
        if ($topicKey === '') continue;
        if (!topicKeyMatchesScope($topicKey, $topicKeyFilter, $categoryFilter)) continue;
        $topics[$topicKey] = true;
    }
    return count($topics);
}

/**
 * The records a new check run starts from: everything from the previous run except the synthesis records this run
 * is about to regenerate. A relevance check (evidence_only) regenerates none, so it keeps every synthesis record;
 * dropping them deleted drafts awaiting review and accepted text not yet written to file. Force runs hand the
 * replaced records back as `superseded`, so their text can be shown as the previous text. `replaced` is every
 * synthesis record dropped, so checkRunKeepSkippedRecords() can give back those whose topic the run then skipped.
 *
 * @return array{records:array,superseded:array,replaced:array}
 */
function checkRunSeedRecords(array $previousRecords, string $contextKey, string $topicKey, string $scopeCategory, bool $verifyAll, ?int $sourceIndex, string $runMode, bool $forceRun): array
{
    $records = [];
    $superseded = [];
    $replaced = [];
    foreach ($previousRecords as $existingRecord) {
        if (!is_array($existingRecord)) continue;
        $existingStage = strtolower(trim((string)($existingRecord['record_stage'] ?? 'synthesis')));
        $existingTopicKey = trim((string)($existingRecord['entity']['topic_key'] ?? ''));
        $existingContextKey = normalizeContextKey((string)($existingRecord['context_key'] ?? ''));
        $existingRecordSourceIndex = isset($existingRecord['source_index']) && is_numeric($existingRecord['source_index']) ? (int)$existingRecord['source_index'] : null;
        $isInCurrentScope = $runMode !== 'evidence_only'
            && $existingStage === 'synthesis'
            && $existingContextKey === $contextKey
            && ($topicKey === '' || $existingTopicKey === $topicKey)
            && ($scopeCategory === 'all' || str_starts_with($existingTopicKey, $scopeCategory . '/'))
            && (!(!$verifyAll && $sourceIndex !== null) || $existingRecordSourceIndex === $sourceIndex);

        if ($isInCurrentScope) {
            $replaced[] = $existingRecord;
            if ($forceRun) $superseded[] = $existingRecord;
            continue;
        }
        $records[] = $existingRecord;
    }
    return ['records' => $records, 'superseded' => $superseded, 'replaced' => $replaced];
}

/**
 * Gives back the synthesis records a run dropped for topics it then skipped as 'not_missing_or_stale': that topic's
 * text is current, so a draft awaiting review or accepted text not yet written to file is still the live one. A topic
 * the run did regenerate keeps its new record only. Skips for other reasons (no source of its own any more) stay dropped.
 */
function checkRunKeepSkippedRecords(array $replaced, array $records, array $skippedTopics): array
{
    $skipped = [];
    foreach ($skippedTopics as $topic) {
        if (is_array($topic) && (string)($topic['reason_code'] ?? '') === 'not_missing_or_stale') $skipped[(string)($topic['topic_key'] ?? '')] = true;
    }
    if (!$skipped) return $records;

    $have = [];
    foreach ($records as $record) {
        if (is_array($record) && strtolower(trim((string)($record['record_stage'] ?? 'synthesis'))) === 'synthesis') {
            $have[trim((string)($record['entity']['topic_key'] ?? '')) . '|' . normalizeContextKey((string)($record['context_key'] ?? ''))] = true;
        }
    }
    foreach ($replaced as $record) {
        $topic = trim((string)($record['entity']['topic_key'] ?? ''));
        $key = $topic . '|' . normalizeContextKey((string)($record['context_key'] ?? ''));
        if (!isset($skipped[$topic]) || isset($have[$key])) continue;
        $records[] = $record;
        $have[$key] = true;
    }
    return $records;
}

/**
 * Topics this jurisdiction has authority of its own for. Soft-rejected records are excluded so an
 * unlinked source cannot keep a topic looking grounded.
 */
function topicsWithLocalAuthority(array $rules): array
{
    // The same subjects the Review table counts as this state's own (sourceLinkedTopics()), so a topic the table calls
    // inherited is never drafted from a source judged not to govern it, and one it calls not started always is.
    return array_change_key_case(sourceLinkedTopics($rules), CASE_LOWER);
}

/**
 * Why a synthesis run leaves this inventory topic undrafted, as a skipped_topics entry, or null when it should be
 * drafted. The single decision behind both the drafting loop and synthesisDraftPlan()'s up-front count.
 */
function synthesisTopicSkip(array $item, string $jKey, array $rules, array $topicsWithLocalAuthority, bool $onlyMissingOrStale): ?array
{
    $itemTopicKey = strtolower(trim((string)($item['topic_key'] ?? '')));

    // This topic resolved to a PARENT tier's file and this jurisdiction has no source of
    // its own for it, so there is nothing local to say. Synthesizing here would paraphrase
    // the parent text into a local file, and because LegalPackageResolver returns the first
    // tier with a file, that copy would permanently shadow the parent - blocking every
    // later improvement to the shared guidance from ever reaching this jurisdiction, while
    // presenting general guidance as though it were local law. Inheriting is the correct
    // finished state (see the 'inherited' bucket in jurisdictionReadinessSummary), so skip
    // it and leave the resolver to do its job. A jurisdiction that later gains a source for
    // this topic passes this gate and gets its own entry then.
    $resolvedFromParentTier = !str_contains((string)($item['full_path'] ?? ''), '/jurisdictions/' . $jKey . '/');
    $hasLocalAuthority = isset($topicsWithLocalAuthority[$itemTopicKey]);
    // A local file whose sources were since split away or rejected has nothing local to rest
    // on either: drafting it fed the AI every source in the state (us/or, 2026-09-25). Fallback
    // jurisdictions are exempt, since general guidance is what they hold.
    $isFallbackJurisdiction = str_ends_with($jKey, '/default');
    if (!$hasLocalAuthority && ($resolvedFromParentTier || !$isFallbackJurisdiction)) {
        $topicStatus = is_array($rules['topic_status'][$itemTopicKey] ?? null) ? $rules['topic_status'][$itemTopicKey] : [];
        $statusCode = (string)($topicStatus['status'] ?? '');
        return [
            'topic_key' => (string)($item['topic_key'] ?? ''),
            'reason_code' => in_array($statusCode, ['no_authority_found', 'topic_not_governed'], true) ? $statusCode : 'no_local_source',
            'detail' => $resolvedFromParentTier
                ? (string)($topicStatus['detail'] ?? '')
                : 'This jurisdiction has its own text for this subject, but no source of its own supports it any more, so it was not redrafted.',
            'checked_at' => (string)($topicStatus['checked_at'] ?? ''),
        ];
    }

    // 'Missing' = no local file yet (resolved from a parent tier despite having its
    // own sources). 'Stale' = topicTextStaleReason(): the law's text changed, or the text
    // rests on something found not to be law. The same rule the Review table counts.
    if ($onlyMissingOrStale && !$resolvedFromParentTier) {
        $ownText = is_file((string)($item['full_path'] ?? '')) ? (string)@file_get_contents((string)$item['full_path']) : '';
        if (topicTextStaleReason($rules, $itemTopicKey, $ownText) === '') {
            return [
                'topic_key' => (string)($item['topic_key'] ?? ''),
                'reason_code' => 'not_missing_or_stale',
                'detail' => 'This jurisdiction\'s text already exists, the law it rests on has not changed, and it cites nothing found not to be law.',
                'checked_at' => '',
            ];
        }
    }
    return null;
}

/**
 * Why a jurisdiction's own text for a topic must be redrafted, or '' when it still holds:
 *   law_changed   the cited text of a source still in use for the topic changed since it was read
 *   cites_non_law the text cites a section the official code was shown not to contain (`nonexistent_sections`) that no
 *                 source in use cites
 * A source added or dropped, merged, split or moved to another page, or a text accepted before its sources were recorded,
 * is not a reason: the law the text states is the same. Redrafting on any change in the source list asked for about 220
 * of the estate's topics on 2026-10-14 with no evidence that one was wrong. Nor is a section whose only source was set aside
 * because its link was a bill: a bill usually amends sections already in force (us/ms HB 1554 amends §§ 79-11-267, -283 and
 * -287, all current law), so counting them as "not law" redrafted texts that cited them correctly, and the redrafts cited
 * them again. Shared by drafting (synthesisTopicSkip()) and the Review table (jurisdictionReadinessSummary()).
 */
function topicTextStaleReason(array $rules, string $topicKey, string $text): string
{
    $topicKey = strtolower(trim($topicKey));
    $notLaw = [];
    $inUse = [];
    foreach ((array)($rules['sources'] ?? []) as $source) {
        if (!is_array($source)) continue;
        $rejected = (string)($source['admission_status'] ?? '') === 'rejected';
        $onTopic = in_array($topicKey, array_map(static fn($t): string => strtolower((string)$t), (array)($source['topic_keys'] ?? [])), true);
        if (!$rejected && $onTopic && !empty($source['topic_discovery'][$topicKey]['verification']['change'])) return 'law_changed';
        foreach ((array)($source['nonexistent_sections'] ?? []) as $missing) $notLaw[strtolower((string)$missing)] = true;
        if ($rejected) continue;
        foreach (citationVerificationTokens((string)($source['citation'] ?? '')) as $token) $inUse[strtolower((string)$token)] = true;
    }
    if ($text === '') return '';
    foreach (array_keys($notLaw) as $section) {
        // A bare small number ("5") would match anywhere; a section another source in use cites is law after all.
        if (strlen($section) < 4 || isset($inUse[$section])) continue;
        if (preg_match('/(?<![0-9A-Za-z.\-:])' . preg_quote($section, '/') . '(?![0-9A-Za-z.\-:])/i', $text)) return 'cites_non_law';
    }
    return '';
}

/**
 * A synthesis run's drafting workload, counted before any AI request: topics it will draft ('planned'), and those it
 * passes over because their text is current ('skipped_current') or they have no source of their own
 * ('skipped_no_source'). 'drafted' counts up as the run goes. Topics already done in this run are not counted.
 */
function synthesisDraftPlan(array $inv, string $jKey, array $rules, string $topicKeyFilter, string $categoryScope, bool $onlyMissingOrStale, array $processed = [], string $contextKey = '', ?int $sourceIndex = null): array
{
    $plan = ['planned' => 0, 'skipped_current' => 0, 'skipped_no_source' => 0, 'drafted' => 0, 'only_missing' => $onlyMissingOrStale];
    $topicsWithLocalAuthority = topicsWithLocalAuthority($rules);
    foreach ($inv as $item) {
        if (!is_array($item) || empty($item['found']) || empty($item['full_path'])) continue;
        $topicKey = (string)($item['topic_key'] ?? '');
        if ($topicKeyFilter !== '' && $topicKey !== $topicKeyFilter) continue;
        if ($categoryScope !== 'all' && $categoryScope !== '' && (string)($item['category'] ?? '') !== $categoryScope) continue;
        if (isset($processed[buildCheckRecordKey($item, 'adaptive_topic', $sourceIndex, $contextKey, 'synthesis')])) continue;
        $skip = synthesisTopicSkip($item, $jKey, $rules, $topicsWithLocalAuthority, $onlyMissingOrStale);
        if ($skip === null) {
            $plan['planned']++;
        } elseif ($skip['reason_code'] === 'not_missing_or_stale') {
            $plan['skipped_current']++;
        } else {
            $plan['skipped_no_source']++;
        }
    }
    return $plan;
}

function buildPlaceholderCheckRecords(string $jKey, string $layer, string $category, array $rules, array $manifest, string $topicKeyFilter = '', array $existingRun = [], ?int $sourceIndex = null, string $sourceContext = '', bool $strictSourceMatch = false, string $contextKey = '', string $runMode = 'full', array $supersededRecords = [], ?string $progressCategoryFilter = null, bool $onlyMissingOrStale = false): array
{
    // A "verify all" request calls this function once PER CATEGORY, with $category set to
    // that single category each time. Progress markers must scope to the request's OVERALL
    // category filter ('all' for verify-all), not the current iteration's single category, or
    // progress would reset toward 0 every time processing moves to the next category even
    // though earlier categories' completed topics are still done.
    $progressCategory = $progressCategoryFilter ?? $category;
    global $ai_provider, $ai_model, $ai_legal_model, $ai_prompt_version, $legal_check_cache_policy;

    $modelForLegal = trim((string)($ai_legal_model ?? ''));
    if ($modelForLegal === '') {
        $modelForLegal = (string)$ai_model;
    }

    // Unified Adaptive Topic model: exactly one record per topic key per
    // jurisdiction.
    $inv = buildUnifiedCanonicalInventory($jKey);

    $sourcesConsulted = normalizeSourcesForCheck($rules);
    $sourcesConsulted = enrichSourcesForCheck($jKey, $layer, $sourcesConsulted);
    $sourceTopicKeys = [];
    if ($sourceIndex !== null && array_key_exists($sourceIndex, $sourcesConsulted)) {
        $selectedSource = $sourcesConsulted[$sourceIndex];
        $sourcesConsulted = [$selectedSource];
        $sourceTopicKeys = sourceTopicKeysForSource(is_array($selectedSource) ? $selectedSource : []);
    }

    if (!empty($sourceTopicKeys)) {
        $allowedTopics = array_fill_keys($sourceTopicKeys, true);
        $inv = array_values(array_filter($inv, static function ($item) use ($allowedTopics) {
            $topicKey = strtolower(trim((string)($item['topic_key'] ?? '')));
            return $topicKey !== '' && isset($allowedTopics[$topicKey]);
        }));
    } elseif ($sourceContext !== '') {
        $inv = filterInventoryForSourceContext($inv, $sourceContext, $category);
        if ($strictSourceMatch) {
            $inv = array_values(array_filter($inv, static function ($item) {
                return ((int)($item['source_match_score'] ?? 0)) > 0;
            }));
        }
    }

    $contextKey = normalizeContextKey($contextKey);
    $occurrenceContext = ($contextKey === 'occurrence');
    $records = [];
    $runMode = strtolower(trim($runMode));
    $runMode = in_array($runMode, ['full', 'synthesis_only', 'evidence_only'], true) ? $runMode : 'full';
    $processed = [];
    $supersededByKey = [];
    foreach ($supersededRecords as $supersededRecord) {
        if (!is_array($supersededRecord)) continue;
        if (strtolower(trim((string)($supersededRecord['record_stage'] ?? 'synthesis'))) !== 'synthesis') continue;
        $supersededTopic = trim((string)($supersededRecord['entity']['topic_key'] ?? ''));
        if ($supersededTopic === '') continue;
        $supersededContext = normalizeContextKey((string)($supersededRecord['context_key'] ?? ''));
        $supersededByKey[$supersededTopic . '|' . $supersededContext] = $supersededRecord;
    }
    if (!empty($existingRun['records']) && is_array($existingRun['records'])) {
        // Keep the most recently reviewed/checked record per topic key + source index.
        $deduped = dedupeCheckRecordsByTopicKey($existingRun['records']);

        foreach ($deduped as $existingRecord) {
            $existingType = (string)($existingRecord['entity']['type'] ?? 'snippet');
            $existingTopic = (string)($existingRecord['entity']['topic_key'] ?? '');
            $existingSourceIndex = isset($existingRecord['source_index']) && is_numeric($existingRecord['source_index']) ? (int)$existingRecord['source_index'] : null;
            $existingContextKey = normalizeContextKey((string)($existingRecord['context_key'] ?? ''));
            $existingStage = strtolower(trim((string)($existingRecord['record_stage'] ?? 'synthesis')));
            if ($existingStage !== 'evidence') {
                $existingStage = 'synthesis';
            }
            // Evidence checks are cheap/no-AI, so an explicit (re-)verification pass covering
            // this exact scope (mode, source, context, category) must recompute evidence fresh
            // instead of silently keeping a stale record with a stale checked_at and a
            // relevance score computed under old scoring rules - that's why re-running "Verify
            // Source Relevance" for an already-checked source never changed its Evidence
            // Review "Checked" date. Only skip pre-seeding (letting the loop below recreate
            // it) when THIS call is guaranteed to reprocess that topic; evidence outside this
            // scope is still carried forward untouched below.
            $inThisEvidenceScope = $existingStage === 'evidence'
                && in_array($runMode, ['full', 'evidence_only'], true)
                && ($sourceIndex === null || $existingSourceIndex === $sourceIndex)
                && $existingContextKey === normalizeContextKey($contextKey)
                && str_starts_with($existingTopic, $category . '/');
            if ($inThisEvidenceScope) {
                continue;
            }
            $existingKey = buildCheckRecordKey(['topic_key' => $existingTopic], $existingType, $existingSourceIndex, $existingContextKey, $existingStage);
            if ($existingKey !== '|') {
                $processed[$existingKey] = true;
                $records[] = $existingRecord;
            }
        }
    }

    $aborted = false;
    $eligibleTotal = 0;
    $skippedTopics = [];
    $topicsWithLocalAuthority = topicsWithLocalAuthority($rules);

    // How many topics this run will actually draft, counted before the first slow AI request, so progress can
    // read "drafting 3 of 12" instead of counting every topic in the inventory, skipped ones included.
    // Counted once per run; the caller carries it across the per-category calls.
    if ($runMode !== 'evidence_only' && !is_array($existingRun['draft_plan'] ?? null)) {
        $existingRun['draft_plan'] = synthesisDraftPlan($inv, $jKey, $rules, $topicKeyFilter, $progressCategory, $onlyMissingOrStale, $processed, $occurrenceContext ? 'occurrence' : $contextKey, $sourceIndex);
    }

    foreach ($inv as $item) {
        if (($item['category'] ?? '') === $category && !empty($item['found']) && !empty($item['full_path'])) {
            if ($topicKeyFilter === '' || (($item['topic_key'] ?? '') === $topicKeyFilter)) {
                $eligibleTotal++;
            }
        }

        // A batch run at its spending limit stops here too: drafting on would record a refused call as a placeholder draft.
        if ((function_exists('connection_aborted') && connection_aborted()) || checkRunCancelRequested($jKey, $layer) || aiSpendLimitReached()) {
            $aborted = true;
            break;
        }
        if (($item['category'] ?? '') !== $category || empty($item['found']) || empty($item['full_path'])) {
            continue;
        }
        if ($topicKeyFilter !== '' && (($item['topic_key'] ?? '') !== $topicKeyFilter)) {
            continue;
        }

        $type = 'adaptive_topic';
        // Keep explicit occurrence-scoped mode on records. Canonical file writes are
        // blocked for occurrence-scoped results at apply time.
        $effectiveContextKey = $occurrenceContext
            ? 'occurrence'
            : $contextKey;
        $synthesisSourceIndex = $sourceIndex;
        $recordKey = buildCheckRecordKey($item, $type, $synthesisSourceIndex, $effectiveContextKey, 'synthesis');
        if (isset($processed[$recordKey])) {
            continue;
        }
        $previousText = @file_get_contents($item['full_path']);
        if ($previousText === false) $previousText = '';
        $previousText = stripAuthorityUpdateGuidanceNotesFromEntry((string)$previousText);
        $item['type'] = $type;

        // Announce exactly which topic is currently being worked on BEFORE
        // doing any (possibly slow) work for it, so a concurrent status poll
        // during the run sees real, specific progress instead of a frozen or
        // meaningless counter.
        $activityRun = $existingRun;
        $activityRun['jurisdiction'] = $jKey;
        $activityRun['level'] = $layer;
        $activityRun['category'] = $category;
        $activityRun['status'] = 'running';
        $activityRun['records'] = $records;
        $activityRun['record_count'] = count($records);
        $activityRun['completed_count'] = countDistinctSynthesizedTopics($records, $topicKeyFilter, $progressCategory);
        $activityRun['total_count'] = count($inv);
        $activityRun['current_activity'] = [
            'stage' => 'evidence',
            'topic_key' => (string)$item['topic_key'],
            'category' => $category,
        ];
        $activityRun['updated_at'] = date('c');
        saveCheckRun($jKey, $layer, $activityRun);

        if ($runMode !== 'synthesis_only') {
            foreach ($sourcesConsulted as $consultedSource) {
                if (!is_array($consultedSource) || !empty($consultedSource['rejected'])) continue;
                $consultedSourceIndex = isset($consultedSource['source_index']) && is_numeric($consultedSource['source_index']) ? (int)$consultedSource['source_index'] : $sourceIndex;
                if ($consultedSourceIndex === null) continue;

                $evidenceKey = buildCheckRecordKey($item, $type, $consultedSourceIndex, $effectiveContextKey, 'evidence');
                if (isset($processed[$evidenceKey])) {
                    continue;
                }

                $sourceTopicKeys = sourceTopicKeysForSource($consultedSource);
                $topicKeyLower = strtolower(trim((string)($item['topic_key'] ?? '')));
                $signalContext = normalizeSourceContextText($consultedSource);
                $signalTokens = tokenizeSourceContext($signalContext);
                $matchScore = 0;
                if (!empty($sourceTopicKeys)) {
                    $matchScore = in_array($topicKeyLower, $sourceTopicKeys, true) ? 10 : 0;
                } elseif (!empty($signalTokens)) {
                    $matchScore = scoreInventoryItemAgainstSource($item, $signalTokens, $signalContext);
                }
                // A single incidental word overlap (score 1) was passing far too many unrelated
                // sources; a cited section number matching the topic (worth +4 alone) or several
                // distinct content-word overlaps is a meaningfully stronger signal.
                $isRelevant = $matchScore >= (int)($legal_check_cache_policy['evidence_fuzzy_relevance_min_score'] ?? 3);

                $evidenceCheckedAt = date('c');
                $evidenceRecordId = 'chk_' . substr(hash('sha256', $jKey . '|' . $layer . '|evidence|' . $item['topic_key'] . '|' . $consultedSourceIndex . '|' . microtime(true)), 0, 20);
                $records[] = [
                    'record_id' => $evidenceRecordId,
                    'record_stage' => 'evidence',
                    'source_index' => $consultedSourceIndex,
                    'context_key' => $effectiveContextKey,
                    'checked_at' => $evidenceCheckedAt,
                    'jurisdiction' => $jKey,
                    'level' => $layer,
                    'entity' => [
                        'type' => $type,
                        'topic_key' => (string)$item['topic_key'],
                        'path' => (string)$item['full_path'],
                    ],
                    'source_evidence' => [
                        'citation' => (string)($consultedSource['citation'] ?? ''),
                        'url' => (string)($consultedSource['url'] ?? ''),
                        'topic_keys' => $sourceTopicKeys,
                        'relevance_score' => $matchScore,
                        'is_relevant' => $isRelevant,
                    ],
                    'sources_consulted' => [$consultedSource],
                    'previous_text' => $previousText,
                    'recommended_text' => $previousText,
                    'accepted_text' => $previousText,
                    'adaptive_topic_parameters' => [],
                    'risk_classification' => 'low_risk',
                    'confidence' => $isRelevant ? 0.9 : 0.3,
                    'decision' => 'deferred',
                    'decision_notes' => $isRelevant
                        ? 'Evidence relevance identified for this topic/source pair.'
                        : 'Evidence relevance uncertain; source did not clearly map to this topic.',
                    'reviewed_by' => [
                        'uid' => (int)($_SESSION['uid'] ?? 0),
                        'email' => (string)($_SESSION['user_email'] ?? ''),
                        'role' => 'system',
                    ],
                    'reviewed_at' => $evidenceCheckedAt,
                    'provider' => (string)$ai_provider,
                    'model' => (string)$modelForLegal,
                    'prompt_version' => (string)$ai_prompt_version,
                    'token_usage' => [
                        'input_tokens' => 0,
                        'output_tokens' => 0,
                        'estimated_cost_usd' => 0,
                    ],
                    'auto_applied' => false,
                    'evidence' => [[
                        'type' => 'source',
                        'path_or_url' => (string)($consultedSource['url'] ?? ''),
                        'notes' => 'Evidence relevance scoring record generated during source verification.',
                    ]],
                ];
                $processed[$evidenceKey] = true;
            }
        }

        if ($runMode === 'evidence_only') {
            // Source verification is a distinct concern from language
            // synthesis: this is a fast, no-AI relevance-checking pass only.
            // Persist progress and move on without generating any recommended
            // text or creating a synthesis record for this topic.
            $evidenceOnlyRun = $existingRun;
            $evidenceOnlyRun['jurisdiction'] = $jKey;
            $evidenceOnlyRun['level'] = $layer;
            $evidenceOnlyRun['category'] = $category;
            $evidenceOnlyRun['status'] = 'running';
            $evidenceOnlyRun['records'] = $records;
            $evidenceOnlyRun['record_count'] = count($records);
            $evidenceOnlyRun['completed_count'] = countDistinctTopicsWithEvidence($records, $topicKeyFilter, $progressCategory);
            $evidenceOnlyRun['total_count'] = count($inv);
            $evidenceOnlyRun['current_activity'] = [
                'stage' => 'evidence',
                'topic_key' => (string)$item['topic_key'],
                'category' => $category,
                'completed_at' => date('c'),
            ];
            $evidenceOnlyRun['updated_at'] = date('c');
            saveCheckRun($jKey, $layer, $evidenceOnlyRun);
            continue;
        }

        $skip = synthesisTopicSkip($item, $jKey, $rules, $topicsWithLocalAuthority, $onlyMissingOrStale);
        if ($skip !== null) {
            $skippedTopics[] = $skip;
            continue;
        }

        $recommendationContext = buildRecommendationContext($item, $rules, $jKey, $layer);
        // This is the slow step (one AI request per topic). Save a marker
        // naming the exact topic being synthesized right now so polling
        // during the wait shows specific, real progress rather than a vague
        // "still working" message.
        $synthesizingRun = $existingRun;
        $synthesizingRun['jurisdiction'] = $jKey;
        $synthesizingRun['level'] = $layer;
        $synthesizingRun['category'] = $category;
        $synthesizingRun['status'] = 'running';
        $synthesizingRun['records'] = $records;
        $synthesizingRun['record_count'] = count($records);
        $synthesizingRun['completed_count'] = countDistinctSynthesizedTopics($records, $topicKeyFilter, $progressCategory);
        $synthesizingRun['total_count'] = count($inv);
        $synthesizingRun['current_activity'] = [
            'stage' => 'synthesis',
            'topic_key' => (string)$item['topic_key'],
            'category' => $category,
        ];
        $synthesizingRun['updated_at'] = date('c');
        saveCheckRun($jKey, $layer, $synthesizingRun);

        // Only sources explicitly tagged for THIS topic go to the AI (and are recorded
        // as consulted) — sending all of the jurisdiction's sources for every topic
        // buried the relevant citation in noise and made every excerpt fetch ~25x
        // more expensive than necessary. See filterSourcesConsultedForTopic().
        $sourcesForRecommendation = filterSourcesConsultedForTopic($sourcesConsulted, (string)($item['topic_key'] ?? ''));
        $recommendation = buildRecommendationWithClaudeFallback($previousText, $item, $sourcesForRecommendation, $rules, $recommendationContext, $jKey, $layer);
        $recommendedTextClean = stripAuthorityUpdateGuidanceNotesFromEntry((string)($recommendation['text'] ?? ''));
        $supersededRecord = $supersededByKey[(string)$item['topic_key'] . '|' . $effectiveContextKey] ?? null;
        $supersededText = is_array($supersededRecord) ? trim((string)($supersededRecord['recommended_text'] ?? '')) : '';
        $reviewPreviousText = $supersededText !== '' ? $supersededText : $previousText;

        $checkedAt = date('c');
        $recordId = 'chk_' . substr(hash('sha256', $jKey . '|' . $layer . '|' . $item['topic_key'] . '|' . $type . '|' . microtime(true)), 0, 20);
        $records[] = [
            'record_id' => $recordId,
            'record_stage' => 'synthesis',
            'source_index' => $synthesisSourceIndex,
            'context_key' => $effectiveContextKey,
            'checked_at' => $checkedAt,
            'jurisdiction' => $jKey,
            'level' => $layer,
            'entity' => [
                'type' => $type,
                'topic_key' => (string)$item['topic_key'],
                'path' => (string)$item['full_path'],
            ],
            'sources_consulted' => $sourcesForRecommendation,
            'previous_text' => $reviewPreviousText,
            'canonical_text' => $previousText,
            'superseded_record_id' => is_array($supersededRecord) ? (string)($supersededRecord['record_id'] ?? '') : '',
            'recommended_text' => $recommendedTextClean,
            'accepted_text' => $recommendedTextClean,
            'adaptive_topic_parameters' => (array)($recommendationContext['adaptive_topic_parameters'] ?? []),
            'risk_classification' => $recommendation['risk'],
            'confidence' => $recommendation['confidence'],
            'ai_self_confidence' => $recommendation['ai_self_confidence'] ?? null,
            'ai_self_confidence_reason' => (string)($recommendation['ai_self_confidence_reason'] ?? ''),
            'grounding_overridden' => !empty($recommendation['grounding_overridden']),
            'decision' => 'deferred',
            'decision_notes' => $recommendation['notes'],
            'reviewed_by' => [
                'uid' => (int)($_SESSION['uid'] ?? 0),
                'email' => (string)($_SESSION['user_email'] ?? ''),
                'role' => 'system',
            ],
            'reviewed_at' => $checkedAt,
            'provider' => (string)$ai_provider,
            'model' => (string)$modelForLegal,
            'prompt_version' => (string)$ai_prompt_version,
            'token_usage' => [
                'input_tokens' => 0,
                'output_tokens' => 0,
                'estimated_cost_usd' => 0,
            ],
            'auto_applied' => false,
            'evidence' => [[
                'type' => 'other',
                'path_or_url' => 'phase1-skeleton://placeholder',
                'notes' => 'No external fetch performed in Phase 1 skeleton mode.'
            ]],
        ];

        $processed[$recordKey] = true;
        if (is_array($existingRun['draft_plan'] ?? null)) {
            $existingRun['draft_plan']['drafted'] = (int)($existingRun['draft_plan']['drafted'] ?? 0) + 1;
        }
        $currentRun = $existingRun;
        $currentRun['run_id'] = (string)($currentRun['run_id'] ?? '');
        $currentRun['checked_at'] = (string)($currentRun['checked_at'] ?? date('c'));
        $currentRun['jurisdiction'] = $jKey;
        $currentRun['level'] = $layer;
        $currentRun['category'] = $category;
        $currentRun['topic_key'] = $topicKeyFilter;
        $currentRun['source_index'] = $existingRun['source_index'] ?? null;
        $currentRun['context_key'] = $contextKey;
        $currentRun['status'] = 'running';
        $currentRun['records'] = $records;
        $currentRun['record_count'] = count($records);
        $currentRun['completed_count'] = countDistinctSynthesizedTopics($records, $topicKeyFilter, $progressCategory);
        $currentRun['total_count'] = count($inv);
        $currentRun['current_activity'] = [
            'stage' => 'synthesis',
            'topic_key' => (string)$item['topic_key'],
            'category' => $category,
            'completed_at' => date('c'),
        ];
        $currentRun['updated_at'] = date('c');
        saveCheckRun($jKey, $layer, $currentRun);
    }

    return [
        'records' => $records,
        'aborted' => $aborted,
        'processed_count' => count($records),
        'total_count' => $eligibleTotal,
        'skipped_topics' => $skippedTopics,
        'draft_plan' => is_array($existingRun['draft_plan'] ?? null) ? $existingRun['draft_plan'] : null,
    ];
}

function tkmParseTopicKey(string $raw): array
{
    $key = strtolower(trim($raw));
    if (!preg_match('/^[a-z0-9_\-]+\/[a-z0-9_\-]+$/', $key)) {
        return ['ok' => false, 'error' => 'Invalid topic_key format. Expected category/subtopic.'];
    }
    [$category, $subKey] = explode('/', $key, 2);
    return [
        'ok' => true,
        'topic_key' => $key,
        'category' => $category,
        'sub_key' => $subKey,
    ];
}

function tkmParseTopicCategory(string $raw): array
{
    $category = strtolower(trim($raw));
    if (!preg_match('/^[a-z0-9_\-]+$/', $category)) {
        return ['ok' => false, 'error' => 'Invalid topic format. Expected a single topic/category key.'];
    }
    return [
        'ok' => true,
        'category' => $category,
        'topic_key' => $category,
    ];
}

function tkmCategoryFiles(string $base, string $jKey, string $category): array
{
    $dir = rtrim($base, '/') . '/jurisdictions/' . $jKey . '/' . $category;
    if (!is_dir($dir)) return [];

    $files = [];
    foreach (scandir($dir) ?: [] as $name) {
        if ($name === '.' || $name === '..') continue;
        $full = $dir . '/' . $name;
        if (!is_file($full)) continue;
        $files[] = [
            'full_path' => $full,
            'rel_path' => 'jurisdictions/' . $jKey . '/' . $category . '/' . $name,
            'name' => $name,
            'jurisdiction' => $jKey,
            'category' => $category,
        ];
    }

    usort($files, static function ($a, $b) {
        return strcmp((string)$a['name'], (string)$b['name']);
    });

    return $files;
}

function tkmRewriteRulesTopicPrefix(string $base, string $oldPrefix, ?string $newPrefix, bool $apply): array
{
    $result = [
        'files_touched' => 0,
        'references_changed' => 0,
        'files' => [],
        'errors' => [],
    ];

    $oldPrefix = strtolower(trim($oldPrefix));
    $newPrefix = $newPrefix === null ? null : strtolower(trim($newPrefix));
    if ($oldPrefix === '') return $result;

    foreach (tkmJurisdictionsForBase($base) as $jKey) {
        $path = rtrim($base, '/') . '/jurisdictions/' . $jKey . '/rules.json';
        if (!is_file($path)) continue;

        $raw = @file_get_contents($path);
        $rules = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($rules)) continue;
        if (!is_array($rules['sources'] ?? null)) continue;

        $changed = false;
        $localRefs = 0;

        foreach ($rules['sources'] as $idx => $src) {
            $keys = is_array($src['topic_keys'] ?? null) ? $src['topic_keys'] : [];
            if (empty($keys)) continue;

            $next = [];
            foreach ($keys as $k) {
                $kn = strtolower(trim((string)$k));
                if ($kn === '') continue;
                $replace = false;
                $suffix = '';
                if ($kn === $oldPrefix) {
                    $replace = true;
                } elseif (str_starts_with($kn, $oldPrefix . '/')) {
                    $replace = true;
                    $suffix = substr($kn, strlen($oldPrefix));
                }

                if ($replace) {
                    $localRefs++;
                    $changed = true;
                    if ($newPrefix !== null) {
                        $next[] = $newPrefix . $suffix;
                    }
                } else {
                    $next[] = $kn;
                }
            }

            $next = array_values(array_unique(array_filter(array_map(static function ($v) {
                return trim((string)$v);
            }, $next), static function ($v) {
                return $v !== '';
            })));
            $rules['sources'][$idx]['topic_keys'] = $next;
        }

        if (!$changed) continue;

        $result['files_touched']++;
        $result['references_changed'] += $localRefs;
        $result['files'][] = $path;

        if ($apply) {
            $encoded = json_encode($rules, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
            if (!is_string($encoded) || $encoded === '' || @file_put_contents($path, $encoded . "\n") === false) {
                $result['errors'][] = 'Failed writing rules.json for ' . $jKey;
            }
        }
    }

    return $result;
}

function tkmMoveCategoryFiles(string $base, string $jKey, string $fromCategory, string $toCategory, bool $allowOverwriteFiles): array
{
    $result = [
        'files_copied' => 0,
        'files_deleted' => 0,
        'file_skips' => [],
        'files' => [],
    ];

    $fromDir = rtrim($base, '/') . '/jurisdictions/' . $jKey . '/' . $fromCategory;
    $toDir = rtrim($base, '/') . '/jurisdictions/' . $jKey . '/' . $toCategory;
    if (!is_dir($fromDir)) {
        return $result;
    }
    if (!is_dir($toDir)) {
        @mkdir($toDir, 0775, true);
    }

    foreach (tkmCategoryFiles($base, $jKey, $fromCategory) as $file) {
        $src = (string)($file['full_path'] ?? '');
        $name = (string)($file['name'] ?? '');
        $dst = $toDir . '/' . $name;
        if ($src === '' || $name === '') continue;

        $result['files'][] = ['src' => $src, 'dst' => $dst];
        if (is_file($dst) && !$allowOverwriteFiles) {
            $result['file_skips'][] = ['src' => $src, 'dst' => $dst, 'reason' => 'exists'];
            continue;
        }
        if (is_file($dst) && $allowOverwriteFiles) {
            @unlink($dst);
        }
        if (@copy($src, $dst)) {
            $result['files_copied']++;
            if (@unlink($src)) {
                $result['files_deleted']++;
            }
        } else {
            $result['file_skips'][] = ['src' => $src, 'dst' => $dst, 'reason' => 'copy_failed'];
        }
    }

    if (@is_dir($fromDir)) {
        $remaining = array_diff(scandir($fromDir) ?: [], ['.', '..']);
        if (empty($remaining)) {
            @rmdir($fromDir);
        }
    }

    return $result;
}

function tkmDeleteCategoryFiles(string $base, string $jKey, string $category): array
{
    $result = [
        'files_deleted' => 0,
        'files' => [],
    ];

    foreach (tkmCategoryFiles($base, $jKey, $category) as $file) {
        $src = (string)($file['full_path'] ?? '');
        if ($src === '') continue;
        $result['files'][] = $src;
        if (@unlink($src)) {
            $result['files_deleted']++;
        }
    }

    $dir = rtrim($base, '/') . '/jurisdictions/' . $jKey . '/' . $category;
    if (@is_dir($dir)) {
        $remaining = array_diff(scandir($dir) ?: [], ['.', '..']);
        if (empty($remaining)) {
            @rmdir($dir);
        }
    }

    return $result;
}

function tkmFlag(array $params, string $key, bool $default = false): bool
{
    if (!array_key_exists($key, $params)) {
        return $default;
    }
    $v = $params[$key];
    if (is_bool($v)) return $v;
    if (is_numeric($v)) return ((int)$v) !== 0;
    $s = strtolower(trim((string)$v));
    if ($s === '') return $default;
    return in_array($s, ['1', 'true', 'yes', 'on', 'y'], true);
}

function tkmLayerBases(string $layer): array
{
    $resolved = ($layer === 'system') ? 'system' : 'author';
    $writeBase = ($resolved === 'system') ? systemBase() : authorBase();
    $readBases = [];

    if ($resolved === 'author') {
        if ($writeBase !== '') $readBases[] = $writeBase;
        $sys = systemBase();
        if ($sys !== '') $readBases[] = $sys;
    } else {
        if ($writeBase !== '') $readBases[] = $writeBase;
    }

    return [
        'layer' => $resolved,
        'write_base' => $writeBase,
        'read_bases' => array_values(array_unique($readBases)),
        'ok' => $writeBase !== '',
        'error' => $writeBase !== '' ? '' : 'Layer base path is unavailable.',
    ];
}

function tkmJurisdictionsForBase(string $base): array
{
    $root = rtrim($base, '/') . '/jurisdictions';
    if (!is_dir($root)) return [];

    $rows = [];
    foreach (glob($root . '/*/*', GLOB_ONLYDIR) ?: [] as $path) {
        $rel = str_replace($root . '/', '', $path);
        $parts = explode('/', $rel, 3);
        if (count($parts) !== 2) continue;
        [$country, $region] = $parts;
        if (!preg_match('/^[a-z0-9_\-]+$/', $country)) continue;
        if (!preg_match('/^[a-z0-9_\-]+$/', $region)) continue;
        $rows[] = $country . '/' . $region;
    }

    $rows = array_values(array_unique($rows));
    sort($rows, SORT_STRING);
    return $rows;
}

function tkmTopicFiles(string $base, string $jKey, string $topicKey): array
{
    $parsed = tkmParseTopicKey($topicKey);
    if (empty($parsed['ok'])) return [];

    $dir = rtrim($base, '/') . '/jurisdictions/' . $jKey . '/' . $parsed['category'];
    if (!is_dir($dir)) return [];

    $sub = $parsed['sub_key'];
    $files = [];
    foreach (scandir($dir) ?: [] as $name) {
        if ($name === '.' || $name === '..') continue;
        if (!preg_match('/^' . preg_quote($sub, '/') . '\.md$/', $name)) {
            continue;
        }
        $full = $dir . '/' . $name;
        if (!is_file($full)) continue;
        $files[] = [
            'full_path' => $full,
            'rel_path' => 'jurisdictions/' . $jKey . '/' . $parsed['category'] . '/' . $name,
            'name' => $name,
            'jurisdiction' => $jKey,
            'category' => $parsed['category'],
        ];
    }

    usort($files, static function ($a, $b) {
        return strcmp((string)$a['name'], (string)$b['name']);
    });

    return $files;
}

function tkmMutateRulesForBase(string $base, string $oldTopicKey, ?string $newTopicKey, bool $apply): array
{
    $result = [
        'files_touched' => 0,
        'references_changed' => 0,
        'files' => [],
        'errors' => [],
    ];

    foreach (tkmJurisdictionsForBase($base) as $jKey) {
        $path = rtrim($base, '/') . '/jurisdictions/' . $jKey . '/rules.json';
        if (!is_file($path)) continue;

        $raw = @file_get_contents($path);
        $rules = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($rules)) continue;
        if (!is_array($rules['sources'] ?? null)) continue;

        $changed = false;
        $localRefs = 0;

        foreach ($rules['sources'] as $idx => $src) {
            $keys = is_array($src['topic_keys'] ?? null) ? $src['topic_keys'] : [];
            if (empty($keys)) continue;

            $next = [];
            foreach ($keys as $k) {
                $kn = strtolower(trim((string)$k));
                if ($kn === $oldTopicKey) {
                    $localRefs++;
                    $changed = true;
                    if ($newTopicKey !== null) {
                        $next[] = $newTopicKey;
                    }
                } else {
                    $next[] = (string)$k;
                }
            }
            $next = array_values(array_unique(array_filter(array_map(static function ($v) {
                return trim((string)$v);
            }, $next), static function ($v) {
                return $v !== '';
            })));
            $rules['sources'][$idx]['topic_keys'] = $next;
        }

        if (!$changed) continue;

        $result['files_touched']++;
        $result['references_changed'] += $localRefs;
        $result['files'][] = $path;

        if ($apply) {
            $encoded = json_encode($rules, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
            if (!is_string($encoded) || $encoded === '' || @file_put_contents($path, $encoded . "\n") === false) {
                $result['errors'][] = 'Failed writing rules.json for ' . $jKey;
            }
        }
    }

    return $result;
}

function tkmDependencySummary(string $topicKey, string $jurisdiction = ''): array
{
    $jKey = strtolower(trim($jurisdiction));
    if ($jKey === '') $jKey = ownJurisdiction();
    $dep = getDependencyIndexCached(false, $jKey);
    $resources = is_array($dep['resources'] ?? null) ? $dep['resources'] : [];

    foreach ($resources as $res) {
        if ((string)($res['topic_key'] ?? '') !== $topicKey) continue;
        return [
            'topic_key' => $topicKey,
            'refs' => (int)($res['ref_count'] ?? 0),
            'docs_count' => (int)($res['docs_count'] ?? 0),
        ];
    }

    return [
        'topic_key' => $topicKey,
        'refs' => 0,
        'docs_count' => 0,
    ];
}

function tkmPreviewMutation(array $params, string $operation): array
{
    $operation = ($operation === 'retire') ? 'retire' : 'rename';
    $scope = (strtolower(trim((string)($params['mutation_scope'] ?? 'subtopic'))) === 'topic') ? 'topic' : 'subtopic';

    $from = null;
    $fromCategory = null;
    if ($scope === 'topic') {
        $fromCategory = tkmParseTopicCategory((string)($params['from_topic_key'] ?? $params['topic_key'] ?? ''));
        if (empty($fromCategory['ok'])) return ['ok' => false, 'error' => $fromCategory['error'] ?? 'Invalid source topic key'];
        $from = $fromCategory;
    } else {
        $from = tkmParseTopicKey((string)($params['from_topic_key'] ?? $params['topic_key'] ?? ''));
        if (empty($from['ok'])) return ['ok' => false, 'error' => $from['error'] ?? 'Invalid source topic key'];
    }

    $to = null;
    $toCategory = null;
    if ($operation === 'rename') {
        if ($scope === 'subtopic') {
            $to = tkmParseTopicKey((string)($params['to_topic_key'] ?? ''));
            if (empty($to['ok'])) return ['ok' => false, 'error' => $to['error'] ?? 'Invalid destination topic key'];
        } else {
            $toCategory = tkmParseTopicCategory((string)($params['to_topic_key'] ?? ''));
            if (empty($toCategory['ok'])) return ['ok' => false, 'error' => $toCategory['error'] ?? 'Invalid destination topic key'];
        }
    }

    $allowManifest = tkmFlag($params, 'allow_overwrite_manifest', false);
    $allowCatalog = tkmFlag($params, 'allow_overwrite_catalog', false);
    $allowFiles = tkmFlag($params, 'allow_overwrite_files', false);
    $deleteFiles = tkmFlag($params, 'delete_files', false);

    $manifest = loadManifest();
    $topicCategories = is_array($manifest['topic_categories'] ?? null) ? $manifest['topic_categories'] : [];
    if ($scope === 'topic') {
        $oldExists = isset($topicCategories[$from['category']]);
        if (!$oldExists) {
            return ['ok' => false, 'error' => 'Source topic not found in manifest: ' . $from['category']];
        }
    } else {
        $oldExists = isset($topicCategories[$from['category']]['topic_keys'][$from['sub_key']]);
        if (!$oldExists) {
            return ['ok' => false, 'error' => 'Source topic key not found in manifest: ' . $from['topic_key']];
        }
    }

    $newExists = false;
    if ($operation === 'rename' && $scope === 'subtopic' && $to !== null) {
        $newExists = isset($topicCategories[$to['category']]['topic_keys'][$to['sub_key']]);
    }
    if ($operation === 'rename' && $scope === 'topic' && $toCategory !== null) {
        $newExists = isset($topicCategories[$toCategory['category']]);
    }

    $catalog = loadAdaptiveTopicCatalog();
    $topicOverrides = is_array($catalog['topic_overrides'] ?? null) ? $catalog['topic_overrides'] : [];
    $catalogCollision = $operation === 'rename' && $scope === 'subtopic' && $to !== null && isset($topicOverrides[$to['topic_key']]) && isset($topicOverrides[$from['topic_key']]) && !$allowCatalog;
    if ($operation === 'rename' && $scope === 'topic' && $toCategory !== null && isset($topicOverrides[$toCategory['topic_key']]) && isset($topicOverrides[$from['category'] . '/' . $from['sub_key']]) && !$allowCatalog) {
        $catalogCollision = true;
    }

    $layerInfo = tkmLayerBases((string)($params['layer'] ?? 'author'));
    if (empty($layerInfo['ok'])) return ['ok' => false, 'error' => $layerInfo['error'] ?? 'Invalid layer'];

    $jurisdictions = tkmJurisdictionsForBase((string)$layerInfo['write_base']);
    $filePlan = [];
    $fileCollisions = [];
    if ($operation === 'rename' && $scope === 'subtopic' && $to !== null) {
        foreach ($jurisdictions as $jKey) {
            foreach (tkmTopicFiles((string)$layerInfo['write_base'], $jKey, $from['topic_key']) as $row) {
                $suffix = substr((string)$row['name'], strlen($from['sub_key']));
                $dstName = $to['sub_key'] . $suffix;
                $dstDir = rtrim((string)$layerInfo['write_base'], '/') . '/jurisdictions/' . $jKey . '/' . $to['category'];
                $dst = $dstDir . '/' . $dstName;
                $exists = is_file($dst);
                $filePlan[] = [
                    'layer' => $layerInfo['layer'],
                    'jurisdiction' => $jKey,
                    'src' => $row['full_path'],
                    'dst' => $dst,
                    'dst_exists' => $exists,
                ];
                if ($exists && !$allowFiles) {
                    $fileCollisions[] = $dst;
                }
            }
        }
    } elseif ($operation === 'rename' && $scope === 'topic' && $toCategory !== null) {
        foreach ($jurisdictions as $jKey) {
            foreach (tkmCategoryFiles((string)$layerInfo['write_base'], $jKey, $from['category']) as $row) {
                $dstDir = rtrim((string)$layerInfo['write_base'], '/') . '/jurisdictions/' . $jKey . '/' . $toCategory['category'];
                $dst = $dstDir . '/' . (string)$row['name'];
                $exists = is_file($dst);
                $filePlan[] = [
                    'layer' => $layerInfo['layer'],
                    'jurisdiction' => $jKey,
                    'src' => $row['full_path'],
                    'dst' => $dst,
                    'dst_exists' => $exists,
                ];
                if ($exists && !$allowFiles) {
                    $fileCollisions[] = $dst;
                }
            }
        }
    }

    $blockers = [];
    if ($operation === 'rename' && $scope === 'subtopic' && $newExists && !$allowManifest) {
        $blockers[] = 'Target topic exists in manifest and allow_overwrite_manifest is false.';
    }
    if ($operation === 'rename' && $scope === 'topic' && $newExists && !$allowManifest) {
        $blockers[] = 'Target topic exists in manifest and allow_overwrite_manifest is false.';
    }
    if ($catalogCollision) {
        $blockers[] = 'Target topic override exists in catalog and allow_overwrite_catalog is false.';
    }
    if (!empty($fileCollisions)) {
        $blockers[] = 'Target files exist and allow_overwrite_files is false.';
    }

    $rulesPlan = tkmMutateRulesForBase(
        (string)$layerInfo['write_base'],
        ($scope === 'topic') ? (string)$from['category'] : $from['topic_key'],
        ($operation === 'rename' && $scope === 'subtopic' && $to !== null) ? $to['topic_key'] : null,
        false
    );
    if ($operation === 'rename' && $scope === 'topic' && $toCategory !== null) {
        $rulesPlan = tkmRewriteRulesTopicPrefix((string)$layerInfo['write_base'], $from['category'], $toCategory['category'], false);
    } elseif ($operation === 'retire' && $scope === 'topic') {
        $rulesPlan = tkmRewriteRulesTopicPrefix((string)$layerInfo['write_base'], $from['category'], null, false);
    }

    return [
        'ok' => empty($blockers),
        'can_apply' => empty($blockers),
        'operation' => $operation,
        'mutation_scope' => $scope,
        'from_topic_key' => $from['topic_key'],
        'to_topic_key' => ($operation === 'rename' && $scope === 'subtopic' && $to !== null) ? $to['topic_key'] : (($operation === 'rename' && $scope === 'topic' && $toCategory !== null) ? $toCategory['topic_key'] : null),
        'flags' => [
            'allow_overwrite_manifest' => $allowManifest,
            'allow_overwrite_catalog' => $allowCatalog,
            'allow_overwrite_files' => $allowFiles,
            'delete_files' => $deleteFiles,
        ],
        'blockers' => $blockers,
        'manifest' => [
            'old_exists' => $oldExists,
            'new_exists' => $newExists,
        ],
        'catalog' => [
            'old_override_exists' => isset($topicOverrides[$from['topic_key']]),
            'new_override_exists' => ($operation === 'rename' && $scope === 'subtopic' && $to !== null) ? isset($topicOverrides[$to['topic_key']]) : (($operation === 'rename' && $scope === 'topic' && $toCategory !== null) ? isset($topicOverrides[$toCategory['topic_key']]) : false),
        ],
        'file_plan' => $filePlan,
        'rules_plan' => $rulesPlan,
        'dependency' => [
            'from' => tkmDependencySummary(($scope === 'topic') ? $from['category'] : $from['topic_key'], (string)($params['jurisdiction'] ?? '')),
            'to' => ($operation === 'rename' && $scope === 'subtopic' && $to !== null) ? tkmDependencySummary($to['topic_key'], (string)($params['jurisdiction'] ?? '')) : (($operation === 'rename' && $scope === 'topic' && $toCategory !== null) ? tkmDependencySummary($toCategory['topic_key'], (string)($params['jurisdiction'] ?? '')) : null),
        ],
    ];
}

function tkmApplyMutation(array $params, string $operation): array
{
    $preview = tkmPreviewMutation($params, $operation);
    if (empty($preview['ok']) || empty($preview['can_apply'])) {
        return [
            'ok' => false,
            'error' => 'Mutation blocked by preview checks.',
            'preview' => $preview,
        ];
    }

    $operation = $preview['operation'];
    $scope = (string)($preview['mutation_scope'] ?? 'subtopic');
    $fromKey = (string)$preview['from_topic_key'];
    $toKey = (string)($preview['to_topic_key'] ?? '');
    $deleteFiles = !empty($preview['flags']['delete_files']);
    $allowFiles = !empty($preview['flags']['allow_overwrite_files']);

    $from = ($scope === 'topic') ? tkmParseTopicCategory($fromKey) : tkmParseTopicKey($fromKey);
    $to = ($operation === 'rename' && $scope === 'subtopic') ? tkmParseTopicKey($toKey) : ['ok' => false];
    $toCategory = ($operation === 'rename' && $scope === 'topic') ? tkmParseTopicCategory($toKey) : ['ok' => false];

    $manifest = loadManifest();
    $cats = is_array($manifest['topic_categories'] ?? null) ? $manifest['topic_categories'] : [];
    $oldDesc = ($scope === 'topic')
        ? (string)($cats[$from['category']]['description'] ?? '')
        : (string)($cats[$from['category']]['topic_keys'][$from['sub_key']] ?? '');

    if ($operation === 'rename' && $scope === 'subtopic' && !empty($to['ok'])) {
        if (!isset($cats[$to['category']]) || !is_array($cats[$to['category']])) {
            $targetCategoryDescription = trim((string)($params['target_category_description'] ?? ''));
            $fallbackDescription = (string)($cats[$from['category']]['description'] ?? '');
            $cats[$to['category']] = [
                'description' => $targetCategoryDescription !== '' ? $targetCategoryDescription : $fallbackDescription,
                'topic_keys' => [],
            ];
        }
        if (!is_array($cats[$to['category']]['topic_keys'] ?? null)) {
            $cats[$to['category']]['topic_keys'] = [];
        }
        $cats[$to['category']]['topic_keys'][$to['sub_key']] = $oldDesc;
    }
    if ($operation === 'rename' && $scope === 'topic' && !empty($toCategory['ok'])) {
        if (!isset($cats[$toCategory['category']]) || !is_array($cats[$toCategory['category']])) {
            $cats[$toCategory['category']] = [
                'description' => (string)($cats[$from['category']]['description'] ?? ''),
                'topic_keys' => [],
            ];
        }
        if (!is_array($cats[$toCategory['category']]['topic_keys'] ?? null)) {
            $cats[$toCategory['category']]['topic_keys'] = [];
        }
        foreach (($cats[$from['category']]['topic_keys'] ?? []) as $subKey => $desc) {
            $cats[$toCategory['category']]['topic_keys'][$subKey] = $desc;
        }
        $cats[$toCategory['category']]['description'] = (string)($cats[$from['category']]['description'] ?? '');
    }
    if ($scope === 'topic') {
        unset($cats[$from['category']]);
    } else {
        unset($cats[$from['category']]['topic_keys'][$from['sub_key']]);
    }

    if ($scope === 'subtopic' && is_array($cats[$from['category']]['topic_keys'] ?? null)) {
        ksort($cats[$from['category']]['topic_keys']);
    }
    if ($operation === 'rename' && $scope === 'subtopic' && !empty($to['ok']) && is_array($cats[$to['category']]['topic_keys'] ?? null)) {
        ksort($cats[$to['category']]['topic_keys']);
    }
    ksort($cats);
    $manifest['topic_categories'] = $cats;

    if (!saveManifest($manifest)) {
        return ['ok' => false, 'error' => 'Failed to save manifest.json'];
    }

    $catalogPath = __DIR__ . '/../gendocs/legal_packages/adaptive_topic_catalog.json';
    $catalog = loadAdaptiveTopicCatalog();
    if (!is_array($catalog)) {
        $catalog = ['schema_version' => '1.0', 'defaults' => [], 'category_defaults' => [], 'topic_overrides' => []];
    }
    if (!is_array($catalog['topic_overrides'] ?? null)) {
        $catalog['topic_overrides'] = [];
    }
    if (!is_array($catalog['category_defaults'] ?? null)) {
        $catalog['category_defaults'] = [];
    }

    if ($scope === 'topic') {
        if ($operation === 'rename' && !empty($toCategory['ok'])) {
            if (isset($catalog['category_defaults'][$from['category']])) {
                $catalog['category_defaults'][$toCategory['category']] = $catalog['category_defaults'][$from['category']];
                unset($catalog['category_defaults'][$from['category']]);
            }

            $nextOverrides = [];
            foreach ($catalog['topic_overrides'] as $topicKey => $override) {
                $parsedTopic = tkmParseTopicKey((string)$topicKey);
                if (empty($parsedTopic['ok']) || $parsedTopic['category'] !== $from['category']) {
                    $nextOverrides[$topicKey] = $override;
                    continue;
                }
                $nextOverrides[$toCategory['category'] . '/' . $parsedTopic['sub_key']] = $override;
            }
            $catalog['topic_overrides'] = $nextOverrides;
        } elseif ($operation === 'retire') {
            unset($catalog['category_defaults'][$from['category']]);
            foreach (array_keys($catalog['topic_overrides']) as $topicKey) {
                $parsedTopic = tkmParseTopicKey((string)$topicKey);
                if (!empty($parsedTopic['ok']) && $parsedTopic['category'] === $from['category']) {
                    unset($catalog['topic_overrides'][$topicKey]);
                }
            }
        }
    }

    if ($operation === 'rename' && $scope === 'subtopic' && !empty($to['ok']) && isset($catalog['topic_overrides'][$fromKey])) {
        $catalog['topic_overrides'][$toKey] = $catalog['topic_overrides'][$fromKey];
    }
    unset($catalog['topic_overrides'][$fromKey]);

    $encodedCatalog = json_encode($catalog, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    if (!is_string($encodedCatalog) || $encodedCatalog === '' || @file_put_contents($catalogPath, $encodedCatalog . "\n") === false) {
        return ['ok' => false, 'error' => 'Failed to save adaptive_topic_catalog.json'];
    }

    $layerInfo = tkmLayerBases((string)($params['layer'] ?? 'author'));
    $base = (string)$layerInfo['write_base'];
    $filesCopied = 0;
    $filesDeleted = 0;
    $fileSkips = [];

    if ($operation === 'rename' && $scope === 'subtopic' && !empty($to['ok'])) {
        foreach ((array)$preview['file_plan'] as $f) {
            $src = (string)($f['src'] ?? '');
            $dst = (string)($f['dst'] ?? '');
            if ($src === '' || $dst === '' || !is_file($src)) continue;
            $dstDir = dirname($dst);
            if (!is_dir($dstDir)) {
                @mkdir($dstDir, 0775, true);
            }
            if (is_file($dst) && !$allowFiles) {
                $fileSkips[] = ['src' => $src, 'dst' => $dst, 'reason' => 'exists'];
                continue;
            }
            if (is_file($dst) && $allowFiles) {
                @unlink($dst);
            }
            if (@copy($src, $dst)) {
                $filesCopied++;
            } else {
                $fileSkips[] = ['src' => $src, 'dst' => $dst, 'reason' => 'copy_failed'];
            }
        }
    } elseif ($operation === 'rename' && $scope === 'topic' && !empty($toCategory['ok'])) {
        foreach ((array)$preview['file_plan'] as $f) {
            $src = (string)($f['src'] ?? '');
            $dst = (string)($f['dst'] ?? '');
            if ($src === '' || $dst === '' || !is_file($src)) continue;
            $dstDir = dirname($dst);
            if (!is_dir($dstDir)) {
                @mkdir($dstDir, 0775, true);
            }
            if (is_file($dst) && !$allowFiles) {
                $fileSkips[] = ['src' => $src, 'dst' => $dst, 'reason' => 'exists'];
                continue;
            }
            if (is_file($dst) && $allowFiles) {
                @unlink($dst);
            }
            if (@copy($src, $dst)) {
                $filesCopied++;
                if (@unlink($src)) {
                    $filesDeleted++;
                }
            } else {
                $fileSkips[] = ['src' => $src, 'dst' => $dst, 'reason' => 'copy_failed'];
            }
        }
    } elseif ($deleteFiles) {
        foreach (tkmJurisdictionsForBase($base) as $jKey) {
            if ($scope === 'topic') {
                $deleted = tkmDeleteCategoryFiles($base, $jKey, $from['category']);
                $filesDeleted += (int)($deleted['files_deleted'] ?? 0);
            } else {
                foreach (tkmTopicFiles($base, $jKey, $fromKey) as $f) {
                    if (@unlink((string)$f['full_path'])) {
                        $filesDeleted++;
                    }
                }
            }
        }
    }

    $rulesApplied = tkmMutateRulesForBase($base, ($scope === 'topic') ? $from['category'] : $fromKey, ($operation === 'rename' && $scope === 'subtopic' && !empty($to['ok'])) ? $toKey : null, true);
    if ($operation === 'rename' && $scope === 'topic' && !empty($toCategory['ok'])) {
        $rulesApplied = tkmRewriteRulesTopicPrefix($base, $from['category'], $toCategory['category'], true);
    } elseif ($operation === 'retire' && $scope === 'topic') {
        $rulesApplied = tkmRewriteRulesTopicPrefix($base, $from['category'], null, true);
    }
    if (!empty($rulesApplied['errors'])) {
        return [
            'ok' => false,
            'error' => 'Rules update failed.',
            'rules_errors' => $rulesApplied['errors'],
        ];
    }

    $cacheClear = clearOccurrenceCacheRecords(['topic_key' => $fromKey], false);

    appendAuditLog('topicMutationApply', [
        'operation' => $operation,
        'mutation_scope' => $scope,
        'from_topic_key' => $fromKey,
        'to_topic_key' => ($operation === 'rename' && $scope === 'subtopic') ? $toKey : (($operation === 'rename' && $scope === 'topic') ? $toCategory['topic_key'] : null),
        'files_copied' => $filesCopied,
        'files_deleted' => $filesDeleted,
        'rules_files_touched' => (int)($rulesApplied['files_touched'] ?? 0),
        'rules_refs_changed' => (int)($rulesApplied['references_changed'] ?? 0),
        'cache_matched' => (int)($cacheClear['matched'] ?? 0),
        'cache_deleted' => (int)($cacheClear['deleted'] ?? 0),
    ]);

    return [
        'ok' => true,
        'operation' => $operation,
        'mutation_scope' => $scope,
        'from_topic_key' => $fromKey,
        'to_topic_key' => ($operation === 'rename' && $scope === 'subtopic') ? $toKey : (($operation === 'rename' && $scope === 'topic') ? $toCategory['topic_key'] : null),
        'files_copied' => $filesCopied,
        'files_deleted' => $filesDeleted,
        'file_skips' => $fileSkips,
        'rules' => $rulesApplied,
        'cache_clear' => $cacheClear,
        'preview' => $preview,
    ];
}

// ============================================================================
// REQUEST ROUTING
// ============================================================================

// Included as a function library by CLI workers and diagnostics, which have no HTTP
// request to route. PHP binds unconditional top-level function declarations at compile
// time, so returning here still leaves every function in this file available to the
// including script.
if (PHP_SAPI === 'cli') {
    return;
}

$raw    = file_get_contents('php://input');
$params = json_decode($raw, true);
if (!is_array($params)) $params = [];

// Merge GET params too (for simple tests)
$params = array_merge($_GET, $_POST, $params);

$action = $params['action'] ?? '';

// A request made for a batch run counts its AI calls against that run's spending ledger (AiSpendLedger).
\HOAKit\AI\AiSpendLedger::useScope((string)($params['spend_scope'] ?? ''));

// The session file lock serializes every request from this browser, so one state's long run
// would stall another's. Only listJurisdictions persists session data (ownJurisdiction()).
if ($action !== 'listJurisdictions' && session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

switch ($action) {

    // ── READER DOCTOR (reader_doctor.php, site_rules.php) ────────────────────
    // Reading problems the guard noticed, their diagnosis, and the site reading rules that repair them.

    case 'readerIncidents': {
            requireLegalMaint();
            $jKey = preg_replace('/[^a-z0-9_\-\/]/', '', (string)($params['jurisdiction'] ?? ''));
            $incidents = array_values(array_filter(readerIncidentsLoad(), static fn($i) => is_array($i) && ($jKey === '' || (string)($i['jurisdiction'] ?? '') === $jKey)));
            usort($incidents, static function (array $a, array $b): int {
                $openA = in_array((string)($a['status'] ?? ''), READER_INCIDENT_OPEN_STATES, true);
                $openB = in_array((string)($b['status'] ?? ''), READER_INCIDENT_OPEN_STATES, true);
                return $openA !== $openB ? ($openA ? -1 : 1) : strcmp((string)($b['opened_at'] ?? ''), (string)($a['opened_at'] ?? ''));
            });
            $rules = array_values(array_filter(siteRulesLoad(), static fn($r) => is_array($r) && ($jKey === '' || (string)($r['jurisdiction'] ?? '') === $jKey)));
            $incidents = array_map(static function (array $incident): array {
                $displayDiagnosis = readerIncidentDisplayDiagnosis($incident);
                if ($displayDiagnosis !== null) $incident['display_diagnosis'] = $displayDiagnosis;
                return $incident;
            }, $incidents);
            jsonExit(['ok' => true, 'incidents' => array_slice($incidents, 0, 40), 'rules' => $rules, 'open_states' => READER_INCIDENT_OPEN_STATES, 'github_configured' => readerGithubConfigured()]);
        }

    case 'readerDiagnose': {
            requireLegalMaint();
            requireSystemLegalMaint();
            @set_time_limit(900);
            $id = preg_replace('/[^a-f0-9]/', '', (string)($params['id'] ?? ''));
            $har = (string)($params['har'] ?? '');
            if (strlen($har) > 30000000) jsonExit(['ok' => false, 'error' => 'That HAR file is too large (30 MB at most).'], 400);
            $result = readerDiagnoseIncident($id, $har);
            jsonExit($result + ['incident' => readerIncidentsLoad()[$id] ?? null]);
        }

    case 'readerApproveRule': {
            requireLegalMaint();
            requireSystemLegalMaint();
            @set_time_limit(900);
            $ruleId = preg_replace('/[^a-z0-9]/', '', (string)($params['rule_id'] ?? ''));
            jsonExit(readerApproveRule($ruleId, (string)($_SESSION['user_email'] ?? 'admin')));
        }

    case 'readerDisableRule': {
            requireLegalMaint();
            requireSystemLegalMaint();
            $ruleId = preg_replace('/[^a-z0-9]/', '', (string)($params['rule_id'] ?? ''));
            jsonExit(readerDisableRule($ruleId, (string)($_SESSION['user_email'] ?? 'admin')));
        }

    case 'readerReleaseHeld': {
            requireLegalMaint();
            requireSystemLegalMaint();
            $id = preg_replace('/[^a-f0-9]/', '', (string)($params['id'] ?? ''));
            jsonExit(readerReleaseHeld($id, (string)($_SESSION['user_email'] ?? 'admin')));
        }

    // A person's decision that a page the AI excerpt reader disputed does hold the section's own words.
    case 'aiExcerptKeepSource': {
            requireLegalMaint();
            $jKey  = preg_replace('/[^a-z0-9_\-\/]/', '', $params['jurisdiction'] ?? '');
            $layer = ($params['layer'] ?? 'system') === 'author' ? 'author' : 'system';
            if ($layer === 'system') requireSystemLegalMaint();
            $index = (int)($params['source_index'] ?? -1);
            if (!$jKey || $index < 0) jsonExit(['error' => 'Missing jurisdiction or source.'], 400);
            $by = (string)($_SESSION['user_email'] ?? 'admin');
            $kept = updateRulesJson($jKey, $layer, static function (array &$rules) use ($index, $by) {
                if (!is_array($rules['sources'][$index] ?? null)) return false;
                return aiExcerptKeepDisputedSource($rules['sources'][$index], $by);
            });
            appendAuditLog('aiExcerptKeepSource', ['jurisdiction' => $jKey, 'layer' => $layer, 'source_index' => $index, 'kept' => (int)$kept, 'by' => $by]);
            jsonExit(['ok' => (int)$kept > 0, 'kept' => (int)$kept]);
        }

    case 'readerDismiss': {
            requireLegalMaint();
            requireSystemLegalMaint();
            $id = preg_replace('/[^a-f0-9]/', '', (string)($params['id'] ?? ''));
            jsonExit(readerDismissIncident($id, (string)($_SESSION['user_email'] ?? 'admin')));
        }

    case 'readerReport': {
            requireLegalMaint();
            $id = preg_replace('/[^a-f0-9]/', '', (string)($params['id'] ?? ''));
            $incident = readerIncidentsLoad()[$id] ?? null;
            if (!is_array($incident)) jsonExit(['ok' => false, 'error' => 'No such incident.'], 404);
            jsonExit(['ok' => true, 'markdown' => readerDeveloperReportMarkdown($incident), 'filename' => 'reader-problem-' . str_replace('/', '-', (string)$incident['jurisdiction']) . '-' . $incident['host'] . '.md']);
        }

    case 'readerOpenIssue': {
            requireLegalMaint();
            requireSystemLegalMaint();
            $id = preg_replace('/[^a-f0-9]/', '', (string)($params['id'] ?? ''));
            jsonExit(readerOpenGithubIssue($id));
        }

    // ── BATCH SPENDING LIMIT ($max_batch_dollar_limit, config.php) ──────────

    case 'openSpendLedger': {
            requireLegalMaint();
            // The limit field on the page asks for a lower figure for this run; config.php stays the ceiling.
            $default = (float)($GLOBALS['max_batch_dollar_limit'] ?? 0);
            $limit = round(\HOAKit\AI\AiSpendLedger::limitForRun($default, $params['limit_usd'] ?? null), 2);
            $ledger = \HOAKit\AI\AiSpendLedger::open($limit, mb_substr(trim((string)($params['label'] ?? '')), 0, 200));
            jsonExit([
                'ok' => true,
                'ledger' => $ledger,
                'step_usd' => $limit > 0 ? $limit : $default,
                'default_limit_usd' => $default,
                'limit_capped' => $default > 0 && is_numeric($params['limit_usd'] ?? null) && (float)$params['limit_usd'] > $default,
            ]);
        }

    case 'getSpendLedger': {
            requireLegalMaint();
            $ledger = \HOAKit\AI\AiSpendLedger::get((string)($params['scope'] ?? ''));
            jsonExit(['ok' => $ledger !== null, 'ledger' => $ledger, 'step_usd' => (float)(($ledger['first_limit_usd'] ?? 0) > 0 ? $ledger['first_limit_usd'] : ($GLOBALS['max_batch_dollar_limit'] ?? 0))]);
        }

    // Continuing past the limit adds the amount the admin entered (the page offers the run's own limit as the default).
    // A typo must not authorise a fortune, so one step is capped at BATCH_SPEND_STEP_MAX_USD.
    case 'raiseSpendLedger': {
            requireLegalMaint();
            $scope = (string)($params['scope'] ?? '');
            $held = \HOAKit\AI\AiSpendLedger::get($scope);
            $step = (float)(($held['first_limit_usd'] ?? 0) > 0 ? $held['first_limit_usd'] : ($GLOBALS['max_batch_dollar_limit'] ?? 0));
            $add = (float)($params['add_usd'] ?? $step);
            if (!is_finite($add) || $add <= 0) jsonExit(['error' => 'Enter a dollar amount above zero.'], 400);
            if ($add > BATCH_SPEND_STEP_MAX_USD) jsonExit(['error' => 'At most $' . number_format(BATCH_SPEND_STEP_MAX_USD) . ' can be added at a time. Enter a smaller amount; you will be asked again if the run reaches the new limit.'], 400);
            $ledger = \HOAKit\AI\AiSpendLedger::raise($scope, round($add, 2));
            if ($ledger === null) jsonExit(['error' => 'That run\'s spending record was not found.'], 404);
            appendAuditLog('batchSpendLimitRaised', ['scope' => $scope, 'added_usd' => round($add, 2), 'limit_usd' => $ledger['limit_usd'], 'spent_usd' => $ledger['spent_usd']]);
            jsonExit(['ok' => true, 'ledger' => $ledger, 'step_usd' => $step]);
        }
    // ── READ ACTIONS (require legal_maint) ───────────────────────────────────

    case 'listJurisdictions':
        requireLegalMaint();
        jsonExit([
            'jurisdictions' => allJurisdictions(),
            'own'           => ownJurisdiction($params),
        ]);

    case 'getManifest':
        requireLegalMaint();
        jsonExit(['manifest' => loadManifest()]);

    case 'getAdaptiveTopicCatalogGuidance': {
            requireLegalMaint();

            $catalog = loadAdaptiveTopicCatalog();
            if (!is_array($catalog)) {
                $catalog = [];
            }

            $defaults = filterUserEditableAdaptiveTopicParams(is_array($catalog['defaults'] ?? null) ? $catalog['defaults'] : []);
            $categoryDefaultsRaw = is_array($catalog['category_defaults'] ?? null) ? $catalog['category_defaults'] : [];
            $categoryDefaults = [];
            foreach ($categoryDefaultsRaw as $categoryKey => $params) {
                if (!preg_match('/^[a-z0-9_\-]+$/', (string)$categoryKey)) continue;
                if (!is_array($params)) continue;
                $categoryDefaults[(string)$categoryKey] = filterUserEditableAdaptiveTopicParams($params);
            }
            ksort($categoryDefaults);

            $topicOverridesRaw = is_array($catalog['topic_overrides'] ?? null) ? $catalog['topic_overrides'] : [];
            $topicOverrides = [];
            $topicReferences = [];
            foreach ($topicOverridesRaw as $topicKey => $params) {
                if (!preg_match('/^[a-z0-9_\-]+\/[a-z0-9_\-]+$/', (string)$topicKey)) continue;
                if (!is_array($params)) continue;
                $topicOverrides[(string)$topicKey] = filterUserEditableAdaptiveTopicParams($params);
                $reference = [];
                foreach (protectedAdaptiveTopicParamKeys() as $protectedKey) {
                    if (array_key_exists($protectedKey, $params)) {
                        $reference[$protectedKey] = $params[$protectedKey];
                    }
                }
                if (!empty($reference)) {
                    $topicReferences[(string)$topicKey] = $reference;
                }
            }
            ksort($topicOverrides);
            ksort($topicReferences);

            $manifest = loadManifest();
            $manifestCategories = array_values(array_filter(array_map('strval', array_keys((array)($manifest['topic_categories'] ?? []))), static function ($k) {
                return preg_match('/^[a-z0-9_\-]+$/', $k) === 1;
            }));
            sort($manifestCategories, SORT_STRING);

            jsonExit([
                'ok' => true,
                'defaults' => $defaults,
                'category_defaults' => $categoryDefaults,
                'topic_overrides' => $topicOverrides,
                'topic_references' => $topicReferences,
                'manifest_categories' => $manifestCategories,
                'user_editable_keys' => userEditableAdaptiveTopicParamKeys(),
                'protected_keys' => protectedAdaptiveTopicParamKeys(),
            ]);
        }

    case 'getContextKeyCatalog':
        requireLegalMaint();
        jsonExit(['profiles' => loadContextKeyCatalog()]);

    case 'getDependencyIndex': {
            requireLegalMaint();
            $force = !empty($params['force']) && (string)$params['force'] !== '0';
            $jurisdiction = preg_replace('/[^a-z0-9_\-\/]/', '', strtolower(trim((string)($params['jurisdiction'] ?? ''))));
            jsonExit(getDependencyIndexCached($force, $jurisdiction));
        }

    case 'getTemplateReferencePreview': {
            requireLegalMaint();
            $scope = (($params['scope'] ?? '') === 'system') ? 'system' : 'author';
            $path = (string)($params['path'] ?? '');
            $line = (int)($params['line'] ?? 1);
            $topicKey = trim((string)($params['topic_key'] ?? ''));
            $radius = (int)($params['radius'] ?? 10);
            $jurisdiction = preg_replace('/[^a-z0-9_\-\/]/', '', strtolower(trim((string)($params['jurisdiction'] ?? ''))));

            $preview = getTemplateReferencePreview($scope, $path, $line, $topicKey, $radius, $jurisdiction);
            if (!empty($preview['error'])) {
                jsonExit(['error' => $preview['error']], 400);
            }
            jsonExit($preview);
        }

    case 'getAIPhase0Status': {
            requireLegalMaint();
            global $ai_provider, $ai_model, $ai_prompt_version,
                $ai_default_schedule, $ai_legal_model, $ai_model_strategy, $ai_api_key, $ai_api_base, $ai_timeout_secs;

            $modelForLegal = trim((string)$ai_legal_model);
            if ($modelForLegal === '') {
                $modelForLegal = (string)$ai_model;
            }

            $defaultClient = makeConfiguredAiClient((string)$ai_model);
            $effectiveDefaultModel = $defaultClient->resolveEffectiveModel();

            $legalClient = makeConfiguredAiClient((string)$modelForLegal);
            $effectiveLegalModel = $legalClient->resolveEffectiveModel();

            jsonExit([
                'provider' => (string)$ai_provider,
                'model' => (string)$ai_model,
                'legal_model' => (string)$ai_legal_model,
                'model_strategy' => (string)$ai_model_strategy,
                'effective_model' => $effectiveDefaultModel,
                'effective_legal_model' => $effectiveLegalModel,
                'prompt_version' => (string)$ai_prompt_version,
                'default_schedule' => (string)$ai_default_schedule,
                'configured' => !empty($ai_api_key),
                'api_base' => (string)$ai_api_base,
                'timeout_secs' => (int)$ai_timeout_secs,
            ]);
        }

    case 'testAIPhase0Connection': {
            // Restricted to system legal maintainers because this validates privileged infrastructure.
            requireSystemLegalMaint();
            global $ai_api_key, $ai_model, $ai_api_base, $ai_timeout_secs,
                $ai_provider, $ai_prompt_version, $ai_model_strategy;

            $client = makeConfiguredAiClient((string)$ai_model);

            $result = $client->testConnection();
            $result['configured_model'] = (string)$ai_model;
            appendAuditLog('aiPhase0ConnectionTest', [
                'provider' => (string)$ai_provider,
                'model' => (string)$ai_model,
                'prompt_version' => (string)$ai_prompt_version,
                'ok' => !empty($result['ok']),
                'http_status' => (int)($result['http_status'] ?? 0),
                'request_id' => (string)($result['request_id'] ?? ''),
                'error' => (string)($result['error'] ?? ''),
            ]);

            jsonExit($result, !empty($result['ok']) ? 200 : 502);
        }

    case 'runSourceValidityCheck': {
            requireLegalMaint();
            $jKey  = preg_replace('/[^a-z0-9_\-\/]/', '', $params['jurisdiction'] ?? '');
            $layer = ($params['layer'] ?? 'system') === 'author' ? 'author' : 'system';
            $requestedCategory = preg_replace('/[^a-z0-9_\-]/', '', (string)($params['category'] ?? ''));
            $topicKey = preg_replace('/[^a-z0-9_\-\/]/', '', (string)($params['topic_key'] ?? ''));
            $sourceIndexRaw = $params['source_index'] ?? null;
            $sourceIndex = is_numeric($sourceIndexRaw) ? (int)$sourceIndexRaw : null;
            $contextKey = normalizeContextKey((string)($params['context_key'] ?? ''));
            $runMode = strtolower(trim((string)($params['run_mode'] ?? 'full')));
            if (!in_array($runMode, ['full', 'synthesis_only', 'evidence_only'], true)) {
                $runMode = 'full';
            }
            $forceRun = !empty($params['force']);
            $requireAi = !empty($params['require_ai']);
            $verifyAllRequested = !empty($params['verify_all']);
            $onlyMissingOrStale = !empty($params['only_missing_or_stale']);

            if ($layer === 'system') requireSystemLegalMaint();
            if ($jKey === '') jsonExit(['error' => 'Missing jurisdiction.'], 400);
            requireJurisdictionRunLock($jKey, $layer);
            // A Stop pressed before this run started belongs to an earlier one.
            clearCheckRunCancel($jKey, $layer);
            if ($requireAi && empty($ai_api_key)) {
                jsonExit(['error' => 'Force regeneration requires AI_API_KEY to be configured for this web request.'], 503);
            }
            if ($topicKey !== '' && !preg_match('/^[a-z0-9_-]+\/[a-z0-9_-]+$/', $topicKey)) {
                jsonExit(['error' => 'Invalid topic_key format.'], 400);
            }

            $manifest = loadManifest();
            $category = pickPilotCategory($manifest, $requestedCategory);
            if ($topicKey !== '') {
                [$catFromTopic] = explode('/', $topicKey, 2);
                if ($catFromTopic !== '') $category = $catFromTopic;
            }
            $rules = loadRulesJson($jKey, $layer);

            // One screening pass up front, before any topic's staleness is judged - so
            // "out of date" reflects each source's CURRENT text rather than whatever a
            // separate, possibly stale, prior check last recorded. Free (page fetches
            // only, no AI) and reuses the same per-host pacing as discovery.
            if ($onlyMissingOrStale) {
                $screenTimeout = max(5, (int)(sourceDiscoveryPolicy()['request_timeout_secs'] ?? 15));
                $screenedAt = date('c');
                $sourcesToScreen = is_array($rules['sources'] ?? null) ? $rules['sources'] : [];
                foreach ($sourcesToScreen as $screenIdx => $sourceToScreen) {
                    if (!is_array($sourceToScreen) || (string)($sourceToScreen['admission_status'] ?? '') === 'rejected') continue;
                    if (trim((string)($sourceToScreen['url'] ?? '')) === '') continue;
                    $verdict = screenSourceLink($sourceToScreen, $screenTimeout);
                    applySourceLinkVerdict($sourcesToScreen[$screenIdx], $verdict, $screenedAt, $jKey, $layer);
                }
                $rules['sources'] = $sourcesToScreen;
                saveRulesJson($jKey, $layer, $rules);
            }

            $sourcesForRequest = normalizeSourcesForCheck($rules);
            $sourcesForRequest = enrichSourcesForCheck($jKey, $layer, $sourcesForRequest);
            $sourceContext = '';
            if ($sourceIndex !== null && array_key_exists($sourceIndex, $sourcesForRequest) && is_array($sourcesForRequest[$sourceIndex])) {
                $sourceContext = normalizeSourceContextText($sourcesForRequest[$sourceIndex]);
                if ($sourceContext !== '') {
                    $category = inferCategoryForSourceContext($manifest, $sourceContext, $category);
                }
            }

            // If no explicit scope is provided (no source_index/topic/category), treat as Verify All.
            // This keeps behavior correct even if a stale frontend omits verify_all.
            $hasExplicitScope = !($sourceIndex === null && $topicKey === '' && $requestedCategory === '');
            $verifyAll = !$hasExplicitScope || ($verifyAllRequested && !$hasExplicitScope);

            // Fast-fail for empty jurisdictions: verify-all requires at least one source.
            if ($verifyAll && count($sourcesForRequest) === 0) {
                jsonExit(['error' => 'No sources are configured for this jurisdiction and level. Add at least one source before running verification.'], 400);
            }

            $runSingleSourceFullCoverage = !$verifyAll && $sourceIndex !== null && $topicKey === '';
            $strictSourceMatch = $runSingleSourceFullCoverage;

            $categoriesToRun = [];
            if ($verifyAll || $runSingleSourceFullCoverage) {
                $categoriesToRun = array_keys($manifest['topic_categories'] ?? []);
            }
            if (empty($categoriesToRun)) {
                $categoriesToRun = [$category];
            }

            $sourceIndexesToRun = [$sourceIndex];
            $sourceContextsByIndex = [$sourceIndex => $sourceContext];
            if ($verifyAll && count($sourcesForRequest) > 0) {
                // Aggregate synthesis mode for Verify All: build one topic-level
                // recommendation per context key using all consulted sources.
                $sourceIndexesToRun = [null];
                $sourceContextsByIndex = [null => ''];
            }

            $scopeCategory = ($verifyAll || $runSingleSourceFullCoverage) ? 'all' : $category;
            $existingRun = loadCheckRun($jKey, $layer);
            $previousRunSnapshot = $existingRun;
            $existingIsFresh = !empty($existingRun) && checkRunIsSameDay($existingRun);
            $existingSourceIndex = (isset($existingRun['source_index']) && is_numeric($existingRun['source_index'])) ? (int)$existingRun['source_index'] : null;
            $sameRunScope = !empty($existingRun)
                && ((string)($existingRun['category'] ?? '') === $scopeCategory)
                && ((string)($existingRun['topic_key'] ?? '') === $topicKey)
                && (normalizeContextKey((string)($existingRun['context_key'] ?? '')) === $contextKey)
                && ($existingSourceIndex === $sourceIndex);
            $resuming = !$forceRun && $sameRunScope && (($existingRun['status'] ?? '') !== 'completed') && $existingIsFresh;

            // Scoped to synthesis-stage records actually in THIS request's scope — total
            // record_count would count leftover evidence-stage records from other passes and
            // could be nonzero even when zero synthesis has ever run for this scope, which
            // previously made checkRunMatchesCurrentEntryText() vacuously return true (nothing
            // to compare) and falsely report "cached, nothing to do".
            $existingSynthesisCount = countDistinctSynthesizedTopics($existingRun['records'] ?? [], $topicKey, $scopeCategory);
            // Drafts written from sources since split, narrowed or replaced must not be handed back as current.
            $runSourcesFingerprint = checkRunSourcesFingerprint($rules);
            $sourcesUnchanged = (string)($existingRun['sources_fingerprint'] ?? '') === $runSourcesFingerprint;
            // Relevance is computed from the sources and the text of their pages; while neither has
            // moved, re-running it only reproduces the same records.
            $evidenceFingerprint = hash('sha256', $runSourcesFingerprint . '|' . json_encode(array_map(
                static fn($s): array => is_array($s) ? [(string)($s['link_status'] ?? ''), (string)($s['link_content_hash'] ?? '')] : [],
                (array)($rules['sources'] ?? [])
            )));
            $reuseWindow = sourceValidationPolicy()['rescreen_after_days'] * 86400;
            if (
                !$forceRun && $runMode === 'evidence_only' && $sameRunScope
                && ($existingRun['status'] ?? '') === 'completed'
                && (string)($existingRun['run_mode'] ?? '') === 'evidence_only'
                && (string)($existingRun['evidence_fingerprint'] ?? '') === $evidenceFingerprint
                && (time() - (strtotime((string)($existingRun['checked_at'] ?? '')) ?: 0)) < $reuseWindow
            ) {
                jsonExit([
                    'ok' => true,
                    'run_id' => $existingRun['run_id'] ?? '',
                    'checked_at' => $existingRun['checked_at'] ?? '',
                    'status' => 'completed',
                    'jurisdiction' => $jKey,
                    'level' => $layer,
                    'category' => $existingRun['category'] ?? $scopeCategory,
                    'record_count' => (int)($existingRun['record_count'] ?? 0),
                    'processed_count' => (int)($existingRun['completed_count'] ?? 0),
                    'distinct_topic_count' => countDistinctTopicsWithEvidence((array)($existingRun['records'] ?? []), $topicKey, $scopeCategory),
                    'total_count' => (int)($existingRun['total_count'] ?? 0),
                    'resumed' => false,
                    'cached' => true,
                ]);
            }
            if (
                !$forceRun && $sameRunScope && ($existingRun['status'] ?? '') === 'completed' && $existingSynthesisCount > 0 && $sourcesUnchanged && checkRunMatchesCurrentEntryText($existingRun, $topicKey, $scopeCategory)
                && !($onlyMissingOrStale && checkRunUndraftedTopics($jKey, $layer, $rules, $existingRun, $topicKey, $scopeCategory))
                // Nor while the drafting decision itself has a topic to draft: a text out of date by topicTextStaleReason()
                // matches its record, so the checks above replayed it (us/ms, four texts citing bill sections, 2026-10-14:
                // 'Generate Adaptive Topics (4 stale)' answered 'Nothing new was generated').
                && !($onlyMissingOrStale && synthesisDraftPlan(buildUnifiedCanonicalInventory($jKey), $jKey, $rules, $topicKey, $scopeCategory, true)['planned'] > 0)
            ) {
                $stamped = stampRulesSourceVerificationDates($jKey, $layer, $sourceIndex, $verifyAll);
                jsonExit([
                    'ok' => true,
                    'run_id' => $existingRun['run_id'] ?? '',
                    'checked_at' => $existingRun['checked_at'] ?? '',
                    'status' => 'completed',
                    'jurisdiction' => $jKey,
                    'level' => $layer,
                    'category' => $existingRun['category'] ?? $scopeCategory,
                    'topic_key' => $existingRun['topic_key'] ?? $topicKey,
                    'source_index' => $existingRun['source_index'] ?? $sourceIndex,
                    'context_key' => $existingRun['context_key'] ?? $contextKey,
                    'record_count' => (int)($existingRun['record_count'] ?? 0),
                    'processed_count' => (int)($existingRun['completed_count'] ?? $existingRun['record_count'] ?? 0),
                    'distinct_topic_count' => $existingSynthesisCount,
                    'generated_count' => 0,
                    'total_count' => (int)($existingRun['total_count'] ?? $existingRun['record_count'] ?? 0),
                    'resumed' => false,
                    'cached' => true,
                    'fresh' => $existingIsFresh,
                    'stamped_sources' => $stamped,
                ]);
            }

            if (!$resuming) {
                $existingRun = [
                    'run_id' => 'run_' . substr(hash('sha256', $jKey . '|' . $layer . '|' . microtime(true)), 0, 16),
                    'checked_at' => date('c'),
                    'jurisdiction' => $jKey,
                    'level' => $layer,
                    'category' => $scopeCategory,
                    'topic_key' => $topicKey,
                    'source_index' => $sourceIndex,
                    'context_key' => $contextKey,
                    'record_count' => 0,
                    'completed_count' => 0,
                    'total_count' => 0,
                    'status' => 'running',
                    'run_mode' => $runMode,
                    'records' => [],
                ];
            } else {
                $existingRun['status'] = 'running';
                $existingRun['run_mode'] = $runMode;
                $existingRun['category'] = $scopeCategory;
                $existingRun['topic_key'] = $topicKey;
                $existingRun['source_index'] = $sourceIndex;
                $existingRun['context_key'] = $contextKey;
                $existingRun['updated_at'] = date('c');
                unset($existingRun['draft_plan']);
            }

            saveCheckRun($jKey, $layer, $existingRun);

            appendAuditLog('aiCheckStarted', [
                'jurisdiction' => $jKey,
                'layer' => $layer,
                'category' => $scopeCategory,
                'topic_key' => $topicKey,
                'source_index' => $sourceIndex,
                'context_key' => $contextKey,
                'force' => $forceRun,
                'verify_all' => $verifyAll,
                'run_mode' => $runMode,
            ]);

            // Release the PHP session write-lock before starting the (potentially
            // many-minutes-long) verification loop below. PHP's default session
            // handler holds an exclusive file lock for the entire request; without
            // closing it here, any concurrent request from the same browser
            // session (e.g. the frontend's getCheckResults progress-polling calls)
            // would block until this request finishes, making real-time progress
            // polling silently useless. No further $_SESSION writes occur below in
            // this action, so it is safe to close here. $_SESSION remains readable
            // for the rest of this request; it just stops being persisted/locked.
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }

            // Always carry forward records outside THIS run's scope, not just for force/
            // single-source runs — otherwise a normal Generate for one category silently wipes
            // out records from a prior category (e.g. sequential multi-select Generate calls,
            // which reuse the same jurisdiction+layer check-run file one category at a time).
            $seeded = checkRunSeedRecords(
                (array)($previousRunSnapshot['records'] ?? []),
                (string)$contextKey,
                (string)$topicKey,
                (string)$scopeCategory,
                (bool)$verifyAll,
                $sourceIndex !== null ? (int)$sourceIndex : null,
                (string)$runMode,
                (bool)$forceRun
            );
            $records = $seeded['records'];
            $supersededRecords = $seeded['superseded'];
            $totalCount = 0;
            $aborted = false;
            $skippedTopicsAll = [];
            $runSeed = $existingRun;
            $runSeed['records'] = $records;
            // A plan left by an earlier run that stopped mid-way describes that run's workload, not this one's.
            unset($runSeed['draft_plan']);
            foreach ($sourceIndexesToRun as $sourceIndexToRun) {
                $sourceContextToRun = (string)($sourceContextsByIndex[$sourceIndexToRun] ?? '');
                foreach ($categoriesToRun as $catToRun) {
                    $runSeed['records'] = $records;
                    $result = buildPlaceholderCheckRecords(
                        $jKey,
                        $layer,
                        (string)$catToRun,
                        $rules,
                        $manifest,
                        $topicKey,
                        $runSeed,
                        is_int($sourceIndexToRun) ? $sourceIndexToRun : null,
                        $sourceContextToRun,
                        $strictSourceMatch,
                        $contextKey,
                        $runMode,
                        $supersededRecords,
                        $scopeCategory,
                        $onlyMissingOrStale
                    );
                    $records = $result['records'] ?? $records;
                    if (is_array($result['draft_plan'] ?? null)) $runSeed['draft_plan'] = $result['draft_plan'];
                    $totalCount += (int)($result['total_count'] ?? 0);
                    foreach ((array)($result['skipped_topics'] ?? []) as $skippedTopic) {
                        $skippedTopicsAll[] = $skippedTopic;
                    }
                    if (!empty($result['aborted'])) {
                        $aborted = true;
                        break 2;
                    }
                }
            }

            // A topic this run skipped as already current keeps the draft or accepted text it had.
            $records = checkRunKeepSkippedRecords($seeded['replaced'], $records, $skippedTopicsAll);

            $run = $existingRun;
            $run['record_count'] = count($records);
            $run['completed_count'] = ($runMode === 'evidence_only')
                ? countDistinctTopicsWithEvidence($records, $topicKey, $scopeCategory)
                : countDistinctSynthesizedTopics($records, $topicKey, $scopeCategory);
            $run['total_count'] = $totalCount > 0 ? $totalCount : count($records);
            $run['records'] = $records;
            unset($run['current_activity']);
            if (is_array($runSeed['draft_plan'] ?? null)) {
                $run['draft_plan'] = $runSeed['draft_plan'];
            } else {
                unset($run['draft_plan']);
            }
            if (!$verifyAll && !empty($records) && array_filter($records, static function ($record) {
                return isset($record['source_index']) && $record['source_index'] !== null;
            })) {
                $run['source_index'] = null;
                $run['last_source_index'] = $sourceIndex;
            }
            $run['status'] = $aborted ? 'canceled' : 'completed';
            $run['updated_at'] = date('c');
            $run['sources_fingerprint'] = $runSourcesFingerprint;
            $run['evidence_fingerprint'] = $evidenceFingerprint;
            if ($aborted) {
                $run['canceled_at'] = date('c');
            }

            $preservedPreviousRun = false;
            if (!$verifyAll && $sourceIndex !== null && count($records) === 0) {
                if (!empty($previousRunSnapshot['records']) && is_array($previousRunSnapshot['records']) && count($previousRunSnapshot['records']) > 0) {
                    $run = $previousRunSnapshot;
                    $run['updated_at'] = date('c');
                    $run['last_zero_source_check'] = [
                        'checked_at' => date('c'),
                        'source_index' => $sourceIndex,
                        'context_key' => $contextKey,
                        'category' => $scopeCategory,
                        'topic_key' => $topicKey,
                    ];
                    $preservedPreviousRun = true;
                }
            }
            saveCheckRun($jKey, $layer, $run);

            // Stamp source-level verification metadata so source boxes reflect recent checks.
            // For Verify All, stamp all sources; for Verify Source, stamp only that source index.
            $stamped = 0;
            if (!$preservedPreviousRun && $run['status'] === 'completed') {
                $stamped = stampRulesSourceVerificationDates($jKey, $layer, $sourceIndex, $verifyAll);
            }

            appendAuditLog('aiCheckCompleted', [
                'jurisdiction' => $jKey,
                'layer' => $layer,
                'category' => $scopeCategory,
                'topic_key' => $topicKey,
                'source_index' => $sourceIndex,
                'context_key' => $contextKey,
                'record_count' => count($records),
                'status' => $run['status'],
                'force' => $forceRun,
                'verify_all' => $verifyAll,
                'run_mode' => $runMode,
            ]);

            $sourceRecordCount = count($records);
            if (!$verifyAll && $sourceIndex !== null) {
                $sourceRecordCount = count(array_filter($records, static function ($record) use ($sourceIndex) {
                    return isset($record['source_index']) && is_numeric($record['source_index']) && (int)$record['source_index'] === $sourceIndex;
                }));
            }

            $distinctTopicCount = $runMode === 'evidence_only'
                ? countDistinctTopicsWithEvidence($records, $topicKey, $scopeCategory)
                : countDistinctSynthesizedTopics($records, $topicKey, $scopeCategory);

            jsonExit([
                'ok' => true,
                'run_id' => $run['run_id'],
                'checked_at' => $run['checked_at'],
                'status' => $run['status'],
                'jurisdiction' => $jKey,
                'level' => $layer,
                'category' => $scopeCategory,
                'topic_key' => $topicKey,
                'source_index' => $sourceIndex,
                'context_key' => $contextKey,
                'record_count' => $sourceRecordCount,
                'source_record_count' => $sourceRecordCount,
                'processed_count' => $sourceRecordCount,
                'distinct_topic_count' => $distinctTopicCount,
                'generated_count' => $runMode === 'evidence_only' ? 0 : countNewlyDraftedTopics($records, (array)($previousRunSnapshot['records'] ?? []), $topicKey, $scopeCategory),
                'total_count' => $sourceRecordCount,
                'resumed' => $resuming,
                'stamped_sources' => $stamped,
                'skipped_topics' => $skippedTopicsAll,
            ]);
        }

    case 'getRunLocks': {
            requireLegalMaint();
            jsonExit(['ok' => true, 'locks' => jurisdictionRunLocksHeld()]);
        }

    case 'cancelCheckRun': {
            requireLegalMaint();
            $jKey  = preg_replace('/[^a-z0-9_\-\/]/', '', (string)($params['jurisdiction'] ?? ''));
            $layer = ($params['layer'] ?? 'system') === 'author' ? 'author' : 'system';
            if ($jKey === '') jsonExit(['error' => 'Missing jurisdiction.'], 400);
            if ($layer === 'system') requireSystemLegalMaint();
            // The browser dropping the connection is not seen by a script that sends nothing back until it finishes,
            // so Stop leaves this note, which the generating loop reads between topics.
            jsonExit(['ok' => requestCheckRunCancel($jKey, $layer)]);
        }

    case 'getCheckResults': {
            requireLegalMaint();
            $jKey  = preg_replace('/[^a-z0-9_\-\/]/', '', $params['jurisdiction'] ?? '');
            $layer = ($params['layer'] ?? 'system') === 'author' ? 'author' : 'system';
            $decisionFilter = trim((string)($params['decision'] ?? ''));
            $contextKey = normalizeContextKey((string)($params['context_key'] ?? ''));
            // Only caps supplementary evidence-stage records (see below) — synthesis-stage
            // records, the actionable review content, are never truncated by this value.
            $limit = max(1, min(5000, (int)($params['limit'] ?? 300)));

            if ($jKey === '') jsonExit(['error' => 'Missing jurisdiction.'], 400);

            $run = loadCheckRun($jKey, $layer);
            if (!empty($run)) {
                $runContextKey = normalizeContextKey((string)($run['context_key'] ?? ''));
                if ($runContextKey !== $contextKey) {
                    jsonExit([
                        'exists' => false,
                        'jurisdiction' => $jKey,
                        'level' => $layer,
                        'records' => [],
                        'count' => 0,
                        'context_key' => $contextKey,
                    ]);
                }
            }
            if (empty($run)) {
                jsonExit([
                    'exists' => false,
                    'jurisdiction' => $jKey,
                    'level' => $layer,
                    'records' => [],
                    'count' => 0,
                    'context_key' => $contextKey,
                ]);
            }

            // Accuracy guard: if a run has been "running" without updates for too long,
            // mark it failed so the UI does not present a stale in-progress status.
            if (($run['status'] ?? '') === 'running') {
                $lastTouch = strtotime((string)($run['updated_at'] ?? $run['checked_at'] ?? ''));
                if ($lastTouch !== false && (time() - $lastTouch) > 600) {
                    $run['status'] = 'failed';
                    $run['error'] = 'stale_run_timeout';
                    $run['updated_at'] = date('c');
                    saveCheckRun($jKey, $layer, $run);
                }
            }

            $records = dedupeCheckRecordsByTopicKey($run['records'] ?? []);
            foreach ($records as &$record) {
                $record['context_key'] = normalizeContextKey((string)($record['context_key'] ?? ''));
                $recordStage = strtolower(trim((string)($record['record_stage'] ?? 'synthesis')));
                $record['record_stage'] = ($recordStage === 'evidence') ? 'evidence' : 'synthesis';
                // The page reads an evidence record's source and relevance only; the topic text and prompt context it
                // carries are copies of every other record's, and made a 945-record state a 12 MB response.
                if ($record['record_stage'] === 'evidence') {
                    unset($record['previous_text'], $record['recommended_text'], $record['accepted_text'], $record['canonical_text'], $record['sources_consulted'], $record['adaptive_topic_parameters'], $record['evidence']);
                    continue;
                }
                $hasParams = is_array($record['adaptive_topic_parameters'] ?? null) && !empty($record['adaptive_topic_parameters']);
                if ($hasParams) continue;
                $topicKey = (string)($record['entity']['topic_key'] ?? '');
                if ($topicKey === '' || !str_contains($topicKey, '/')) continue;
                $categoryFromTopic = explode('/', $topicKey, 2)[0];
                $record['adaptive_topic_parameters'] = resolveAdaptiveTopicParametersForJurisdiction($topicKey, $categoryFromTopic, $jKey);
            }
            unset($record);

            $stageCounts = [
                'evidence' => 0,
                'synthesis' => 0,
            ];
            foreach ($records as $record) {
                $stage = strtolower(trim((string)($record['record_stage'] ?? 'synthesis')));
                if ($stage === 'evidence') {
                    $stageCounts['evidence']++;
                } else {
                    $stageCounts['synthesis']++;
                }
            }

            if ($decisionFilter !== '') {
                $records = array_values(array_filter($records, function ($r) use ($decisionFilter) {
                    return (($r['decision'] ?? '') === $decisionFilter);
                }));
            }
            // Synthesis records are the actionable review content and must NEVER be silently
            // truncated — a jurisdiction with many local subdivisions/topics can legitimately
            // have far more than any fixed page size, and an operator who generated text has no
            // way to know it was hidden unless told. Evidence records are supplementary
            // read-only reference data (collapsed by default in the UI) and CAN be capped
            // safely; only they are subject to $limit. Split first, so an evidence backlog never
            // even has the chance to crowd out synthesis records the way a single combined
            // array_slice() used to.
            $synthesisRecords = array_values(array_filter($records, static function ($r) {
                return strtolower(trim((string)($r['record_stage'] ?? 'synthesis'))) !== 'evidence';
            }));
            $evidenceRecords = array_values(array_filter($records, static function ($r) {
                return strtolower(trim((string)($r['record_stage'] ?? 'synthesis'))) === 'evidence';
            }));
            $evidenceTotal = count($evidenceRecords);
            // One fact per topic for the Topics tab's badge: the same meaning as the readiness counts.
            $confirmedTopics = [];
            foreach (array_keys(sourceLinkedTopics(loadRulesJson($jKey, $layer))) as $linked) {
                $confirmedTopics[trim((string)$linked)] = true;
            }
            $evidenceTruncated = $evidenceTotal > $limit;
            if ($evidenceTruncated) {
                $evidenceRecords = array_slice($evidenceRecords, 0, $limit);
            }
            $records = array_merge($synthesisRecords, $evidenceRecords);

            jsonExit([
                'exists' => true,
                'run_id' => $run['run_id'] ?? '',
                'confirmed_topics' => array_values(array_filter(array_keys($confirmedTopics), 'strlen')),
                'checked_at' => $run['checked_at'] ?? '',
                'updated_at' => $run['updated_at'] ?? ($run['checked_at'] ?? ''),
                'status' => $run['status'] ?? 'completed',
                'record_count' => (int)($run['record_count'] ?? count($records)),
                'processed_count' => (int)($run['completed_count'] ?? count($records)),
                'total_count' => (int)($run['total_count'] ?? count($records)),
                'evidence_truncated' => $evidenceTruncated,
                'evidence_total' => $evidenceTotal,
                'evidence_returned' => count($evidenceRecords),
                'jurisdiction' => $jKey,
                'level' => $layer,
                'category' => $run['category'] ?? '',
                'topic_key' => $run['topic_key'] ?? '',
                'source_index' => $run['source_index'] ?? null,
                'context_key' => $run['context_key'] ?? '',
                'records' => $records,
                'count' => count($records),
                'stage_counts' => $stageCounts,
                'current_activity' => (is_array($run['current_activity'] ?? null)) ? $run['current_activity'] : null,
                'draft_plan' => (is_array($run['draft_plan'] ?? null)) ? $run['draft_plan'] : null,
            ]);
        }

    case 'dismissCheckResult': {
            requireLegalMaint();
            $jKey  = preg_replace('/[^a-z0-9_\-\/]/', '', $params['jurisdiction'] ?? '');
            $layer = ($params['layer'] ?? 'system') === 'author' ? 'author' : 'system';
            $recordId = trim((string)($params['record_id'] ?? ''));
            $note = trim((string)($params['note'] ?? 'Dismissed by operator.'));

            if ($layer === 'system') requireSystemLegalMaint();
            if ($jKey === '' || $recordId === '') jsonExit(['error' => 'Missing jurisdiction or record_id.'], 400);

            $run = loadCheckRun($jKey, $layer);
            if (empty($run) || !is_array($run['records'] ?? null)) {
                jsonExit(['error' => 'No check results found for this jurisdiction.'], 404);
            }

            $found = false;
            foreach ($run['records'] as &$record) {
                if (($record['record_id'] ?? '') !== $recordId) continue;

                $recordStage = strtolower(trim((string)($record['record_stage'] ?? 'synthesis')));
                if ($recordStage === 'evidence') {
                    jsonExit(['error' => 'Evidence-stage records are read-only in this workflow.'], 400);
                }

                $record['decision'] = 'rejected';
                $record['decision_notes'] = $note;
                $record['reviewed_by'] = [
                    'uid' => (int)($_SESSION['uid'] ?? 0),
                    'email' => (string)($_SESSION['user_email'] ?? ''),
                    'role' => 'author',
                ];
                $record['reviewed_at'] = date('c');
                $found = true;
                break;
            }
            unset($record);

            if (!$found) jsonExit(['error' => 'record_id not found.'], 404);

            saveCheckRun($jKey, $layer, $run);
            appendAuditLog('aiCheckRecordDismissed', [
                'jurisdiction' => $jKey,
                'layer' => $layer,
                'record_id' => $recordId,
            ]);

            jsonExit(['ok' => true, 'record_id' => $recordId]);
        }

    case 'discardCheckResult': {
            requireLegalMaint();
            $jKey  = preg_replace('/[^a-z0-9_\-\/]/', '', $params['jurisdiction'] ?? '');
            $layer = ($params['layer'] ?? 'system') === 'author' ? 'author' : 'system';
            $recordId = trim((string)($params['record_id'] ?? ''));

            if ($layer === 'system') requireSystemLegalMaint();
            if ($jKey === '' || $recordId === '') jsonExit(['error' => 'Missing jurisdiction or record_id.'], 400);

            $run = loadCheckRun($jKey, $layer);
            if (empty($run) || !is_array($run['records'] ?? null)) {
                jsonExit(['error' => 'No check results found for this jurisdiction.'], 404);
            }

            $originalCount = count($run['records']);
            $run['records'] = array_values(array_filter($run['records'], static function ($record) use ($recordId) {
                if (($record['record_id'] ?? '') === $recordId) {
                    $recordStage = strtolower(trim((string)($record['record_stage'] ?? 'synthesis')));
                    if ($recordStage === 'evidence') {
                        return true;
                    }
                    return false;
                }
                return true;
            }));

            if (count($run['records']) === $originalCount) {
                jsonExit(['error' => 'record_id not found or is read-only evidence.'], 404);
            }

            $run['record_count'] = count($run['records']);
            checkRunRefreshCompletedCount($run);
            $run['updated_at'] = date('c');

            saveCheckRun($jKey, $layer, $run);
            appendAuditLog('aiCheckRecordDiscarded', [
                'jurisdiction' => $jKey,
                'layer' => $layer,
                'record_id' => $recordId,
            ]);

            jsonExit(['ok' => true, 'record_id' => $recordId]);
        }

    case 'updateCheckResultDecision': {
            requireLegalMaint();
            $jKey  = preg_replace('/[^a-z0-9_\-\/]/', '', $params['jurisdiction'] ?? '');
            $layer = ($params['layer'] ?? 'system') === 'author' ? 'author' : 'system';
            $recordId = trim((string)($params['record_id'] ?? ''));
            $decision = trim((string)($params['decision'] ?? ''));
            $acceptedText = (string)($params['accepted_text'] ?? '');
            $decisionNotes = trim((string)($params['decision_notes'] ?? ''));
            $adaptiveTopicParams = $params['adaptive_topic_parameters'] ?? null;
            $contextKey = normalizeContextKey((string)($params['context_key'] ?? ''));

            if ($layer === 'system') requireSystemLegalMaint();
            if ($jKey === '' || $recordId === '') jsonExit(['error' => 'Missing jurisdiction or record_id.'], 400);
            if (!in_array($decision, ['accepted', 'accepted_with_edits', 'rejected', 'deferred'], true)) {
                jsonExit(['error' => 'Invalid decision.'], 400);
            }

            $run = loadCheckRun($jKey, $layer);
            if (empty($run) || !is_array($run['records'] ?? null)) {
                jsonExit(['error' => 'No check results found for this jurisdiction.'], 404);
            }

            $found = false;
            foreach ($run['records'] as &$record) {
                if (($record['record_id'] ?? '') !== $recordId) continue;

                $recordStage = strtolower(trim((string)($record['record_stage'] ?? 'synthesis')));
                if ($recordStage === 'evidence') {
                    jsonExit(['error' => 'Evidence-stage records are read-only in this workflow.'], 400);
                }

                $recommendedText = (string)($record['recommended_text'] ?? '');
                if ($decision === 'accepted' && trim($acceptedText) === '') {
                    $acceptedText = $recommendedText;
                }
                if (($decision === 'accepted' || $decision === 'accepted_with_edits') && trim($acceptedText) === '') {
                    jsonExit(['error' => 'accepted_text is required for accepted decisions.'], 400);
                }
                // Truncated legal text reads as authoritative but stops mid-thought, so it must
                // never enter the library regardless of how the reviewer got here.
                if (($decision === 'accepted' || $decision === 'accepted_with_edits')
                    && \HOAKit\AI\AbstractAiClient::looksTruncated($acceptedText)
                ) {
                    jsonExit([
                        'error' => 'This text appears truncated: it does not end with complete punctuation, or an emphasis marker is left unclosed. Regenerate the entry before accepting it.',
                        'truncated' => true,
                        'record_id' => $recordId,
                        'text_ends_with' => mb_substr(rtrim($acceptedText), -60),
                    ], 422);
                }
                if ($decision === 'accepted' && trim($acceptedText) !== trim($recommendedText)) {
                    $decision = 'accepted_with_edits';
                }

                $record['decision'] = $decision;
                $record['accepted_text'] = $acceptedText;
                $record['decision_notes'] = $decisionNotes;
                $record['context_key'] = $contextKey;
                // Preserve the already-applied state for records that were accepted and
                // written to disk earlier; otherwise a later review save on another record
                // makes the panel incorrectly flip these back to "Change recommended".
                if (($decision === 'rejected' || $decision === 'deferred')) {
                    $record['auto_applied'] = false;
                }
                if (is_array($adaptiveTopicParams)) {
                    // The review UI only submits user-editable fields (purpose,
                    // placement, length, structure, must-include/avoid, variable
                    // focus). Internal AI safety guardrails (allow_conditionals,
                    // conditional_max_per_entry, require_branch_self_check) are
                    // resolved from the catalog baseline and never taken from
                    // the client, so a form that no longer collects them can't
                    // zero them out.
                    $topicForOverride = (string)($record['entity']['topic_key'] ?? '');
                    $categoryForOverride = ($topicForOverride !== '' && str_contains($topicForOverride, '/'))
                        ? explode('/', $topicForOverride, 2)[0]
                        : '';
                    $baseline = resolveAdaptiveTopicParameters($topicForOverride, $categoryForOverride);
                    $editable = filterUserEditableAdaptiveTopicParams($adaptiveTopicParams);
                    $merged = array_merge($baseline, $editable);
                    $record['adaptive_topic_parameters'] = normalizeAdaptiveTopicParametersForStorage($merged);
                    if ($topicForOverride !== '') {
                        saveAdaptiveTopicCatalogTopicOverride($topicForOverride, $editable);
                    }
                }
                $record['reviewed_by'] = [
                    'uid' => (int)($_SESSION['uid'] ?? 0),
                    'email' => (string)($_SESSION['user_email'] ?? ''),
                    'role' => 'author',
                ];
                $record['reviewed_at'] = date('c');
                // Clicking Accepted/Accepted with Edits here is, in effect, approving this
                // text — same "last saved" fact as a direct manual edit, so it must overwrite
                // whatever was recorded there before.
                if ($decision === 'accepted' || $decision === 'accepted_with_edits') {
                    recordLastSaved($jKey, $layer, (string)($record['entity']['topic_key'] ?? ''), $contextKey);

                    // A human accepting this recommendation despite a known source-grounding
                    // gap (unreachable/unanchored) is a real trust signal that should count on
                    // future regenerations of the same topic against this same source set —
                    // otherwise every regeneration re-fails the same automated check and
                    // resets to the same capped confidence forever, even though a person
                    // already vetted it. Harmless to record when there was no gap: the
                    // override is only ever consulted when a future run actually hits one.
                    $groundingTopicKey = (string)($record['entity']['topic_key'] ?? '');
                    $groundingSourcesSignature = sourcesSignatureForOverride((array)($record['sources_consulted'] ?? []));
                    if ($groundingTopicKey !== '' && $groundingSourcesSignature !== '') {
                        recordGroundingOverride($jKey, $layer, $groundingTopicKey, $groundingSourcesSignature, [
                            'uid' => (int)($_SESSION['uid'] ?? 0),
                            'email' => (string)($_SESSION['user_email'] ?? ''),
                            'role' => 'author',
                        ], 'Accepted via review despite any source-grounding warning(s) present.');
                    }
                }
                $found = true;
                break;
            }
            unset($record);

            if (!$found) jsonExit(['error' => 'record_id not found.'], 404);

            saveCheckRun($jKey, $layer, $run);

            $event = match ($decision) {
                'accepted' => 'aiCheckRecordAccepted',
                'accepted_with_edits' => 'aiCheckRecordAcceptedWithEdits',
                'rejected' => 'aiCheckRecordRejected',
                default => 'aiCheckRecordDeferred',
            };

            appendAuditLog($event, [
                'jurisdiction' => $jKey,
                'layer' => $layer,
                'record_id' => $recordId,
                'decision' => $decision,
            ]);

            jsonExit(['ok' => true, 'record_id' => $recordId, 'decision' => $decision]);
        }

    case 'saveAdaptiveTopicParameters': {
            requireLegalMaint();
            $jKey = preg_replace('/[^a-z0-9_\-\/]/', '', $params['jurisdiction'] ?? '');
            $layer = ($params['layer'] ?? 'system') === 'author' ? 'author' : 'system';
            $topicKey = trim((string)($params['topic_key'] ?? ''));
            $contextKey = normalizeContextKey((string)($params['context_key'] ?? ''));
            $adaptiveTopicParams = $params['adaptive_topic_parameters'] ?? null;

            if ($layer === 'system') requireSystemLegalMaint();
            if ($jKey === '') jsonExit(['error' => 'Missing jurisdiction.'], 400);
            if (!preg_match('/^[a-z0-9_\-]+\/[a-z0-9_\-]+$/', $topicKey)) {
                jsonExit(['error' => 'Invalid topic_key format. Expected category/subtopic.'], 400);
            }
            if (!is_array($adaptiveTopicParams)) {
                jsonExit(['error' => 'adaptive_topic_parameters must be an object.'], 400);
            }

            $editable = filterUserEditableAdaptiveTopicParams($adaptiveTopicParams);
            if (!saveAdaptiveTopicCatalogTopicOverride($topicKey, $editable)) {
                jsonExit(['error' => 'Failed to save adaptive topic parameters.'], 500);
            }

            [$category] = explode('/', $topicKey, 2);
            $resolved = resolveAdaptiveTopicParametersForJurisdiction($topicKey, $category, $jKey);

            appendAuditLog('saveAdaptiveTopicParameters', [
                'jurisdiction' => $jKey,
                'layer' => $layer,
                'topic_key' => $topicKey,
                'context_key' => $contextKey,
            ]);

            jsonExit([
                'ok' => true,
                'topic_key' => $topicKey,
                'context_key' => $contextKey,
                'adaptive_topic_parameters' => $resolved,
            ]);
        }

    case 'saveAdaptiveTopicCatalogDefaults': {
            requireSystemLegalMaint();

            $defaults = $params['defaults'] ?? null;
            if (!is_array($defaults)) {
                jsonExit(['error' => 'defaults must be an object.'], 400);
            }

            $error = null;
            $normalized = validateAndNormalizeCatalogGuidanceParams($defaults, $error);
            if ($error !== null) {
                jsonExit(['error' => $error], 400);
            }

            $catalog = loadAdaptiveTopicCatalog();
            if (!is_array($catalog)) {
                $catalog = [
                    'schema_version' => '1.0',
                    'defaults' => [],
                    'category_defaults' => [],
                    'topic_overrides' => [],
                ];
            }
            if (!is_array($catalog['category_defaults'] ?? null)) {
                $catalog['category_defaults'] = [];
            }
            if (!is_array($catalog['topic_overrides'] ?? null)) {
                $catalog['topic_overrides'] = [];
            }

            $catalog['defaults'] = $normalized;
            if (!saveAdaptiveTopicCatalog($catalog)) {
                jsonExit(['error' => 'Failed to save adaptive_topic_catalog defaults.'], 500);
            }

            appendAuditLog('saveAdaptiveTopicCatalogDefaults', [
                'updated_fields' => array_values(array_keys($normalized)),
            ]);

            jsonExit([
                'ok' => true,
                'defaults' => $normalized,
            ]);
        }

    case 'saveAdaptiveTopicCatalogCategoryDefaults': {
            requireSystemLegalMaint();

            $categoryKey = strtolower(trim((string)($params['category_key'] ?? '')));
            $defaults = $params['defaults'] ?? null;

            if (!preg_match('/^[a-z0-9_\-]+$/', $categoryKey)) {
                jsonExit(['error' => 'category_key is required and must be lowercase letters/numbers/_/-.'], 400);
            }
            if (!is_array($defaults)) {
                jsonExit(['error' => 'defaults must be an object.'], 400);
            }

            $manifest = loadManifest();
            $topicCategories = is_array($manifest['topic_categories'] ?? null) ? $manifest['topic_categories'] : [];
            if (!isset($topicCategories[$categoryKey])) {
                jsonExit(['error' => 'Category not found in manifest: ' . $categoryKey], 404);
            }

            $error = null;
            $normalized = validateAndNormalizeCatalogGuidanceParams($defaults, $error);
            if ($error !== null) {
                jsonExit(['error' => $error], 400);
            }

            $catalog = loadAdaptiveTopicCatalog();
            if (!is_array($catalog)) {
                $catalog = [
                    'schema_version' => '1.0',
                    'defaults' => [],
                    'category_defaults' => [],
                    'topic_overrides' => [],
                ];
            }
            if (!is_array($catalog['defaults'] ?? null)) {
                $catalog['defaults'] = [];
            }
            if (!is_array($catalog['category_defaults'] ?? null)) {
                $catalog['category_defaults'] = [];
            }
            if (!is_array($catalog['topic_overrides'] ?? null)) {
                $catalog['topic_overrides'] = [];
            }

            $catalog['category_defaults'][$categoryKey] = $normalized;
            ksort($catalog['category_defaults']);

            if (!saveAdaptiveTopicCatalog($catalog)) {
                jsonExit(['error' => 'Failed to save adaptive_topic_catalog category defaults.'], 500);
            }

            appendAuditLog('saveAdaptiveTopicCatalogCategoryDefaults', [
                'category_key' => $categoryKey,
                'updated_fields' => array_values(array_keys($normalized)),
            ]);

            jsonExit([
                'ok' => true,
                'category_key' => $categoryKey,
                'defaults' => $normalized,
            ]);
        }

    case 'getAdaptiveTopicParameters': {
            requireLegalMaint();
            $jKey = preg_replace('/[^a-z0-9_\-\/]/', '', $params['jurisdiction'] ?? '');
            $layer = ($params['layer'] ?? 'system') === 'author' ? 'author' : 'system';
            $topicKey = trim((string)($params['topic_key'] ?? ''));
            $contextKey = normalizeContextKey((string)($params['context_key'] ?? ''));

            if ($layer === 'system') requireSystemLegalMaint();
            if ($jKey === '') jsonExit(['error' => 'Missing jurisdiction.'], 400);
            if (!preg_match('/^[a-z0-9_\-]+\/[a-z0-9_\-]+$/', $topicKey)) {
                jsonExit(['error' => 'Invalid topic_key format. Expected category/subtopic.'], 400);
            }

            [$category] = explode('/', $topicKey, 2);
            [, $subKey] = explode('/', $topicKey, 2);
            $resolved = resolveAdaptiveTopicParametersForJurisdiction($topicKey, $category, $jKey);
            $catalog = loadAdaptiveTopicCatalog();
            $topicOverrides = is_array($catalog['topic_overrides'] ?? null) ? $catalog['topic_overrides'] : [];
            $explicitOverride = is_array($topicOverrides[$topicKey] ?? null) ? $topicOverrides[$topicKey] : [];

            $manifest = loadManifest();
            $topicCategories = is_array($manifest['topic_categories'] ?? null) ? $manifest['topic_categories'] : [];
            $categoryData = is_array($topicCategories[$category] ?? null) ? $topicCategories[$category] : [];
            $topicKeys = is_array($categoryData['topic_keys'] ?? null) ? $categoryData['topic_keys'] : [];
            $topicDescription = trim((string)($topicKeys[$subKey] ?? ''));
            $categoryDescription = trim((string)($categoryData['description'] ?? ''));

            $curatedSearchTerms = [];
            if (!empty($explicitOverride['search_terms_reference']) && is_array($explicitOverride['search_terms_reference'])) {
                $curatedSearchTerms = array_values(array_filter(array_map('strval', $explicitOverride['search_terms_reference']), static function ($v) {
                    return trim($v) !== '';
                }));
            }

            // No profile exists in the admin context, so report the whole declared axis
            // rather than one resolved variant.
            $variantAxis = resolveTopicVariantAxis($jKey, $topicKey);

            jsonExit([
                'ok' => true,
                'topic_key' => $topicKey,
                'context_key' => $contextKey,
                'topic_description' => $topicDescription,
                'category_description' => $categoryDescription,
                'adaptive_topic_parameters' => $resolved,
                'topic_override' => $explicitOverride,
                'has_topic_override_values' => !empty($explicitOverride),
                'curated_search_terms' => $curatedSearchTerms,
                'variant_axis' => $variantAxis['axis'],
                'variant_scope' => $variantAxis['scope'],
                'variants' => $variantAxis['variants'],
            ]);
        }

    case 'applyAcceptedDecisions': {
            requireLegalMaint();
            $jKey  = preg_replace('/[^a-z0-9_\-\/]/', '', $params['jurisdiction'] ?? '');
            $layer = ($params['layer'] ?? 'system') === 'author' ? 'author' : 'system';
            $dryRun = !empty($params['dry_run']);

            if ($layer === 'system') requireSystemLegalMaint();
            if ($jKey === '') jsonExit(['error' => 'Missing jurisdiction.'], 400);
            // A preview writes nothing; writing topic files would collide with a run drafting them.
            if (!$dryRun) requireJurisdictionRunLock($jKey, $layer);

            $run = loadCheckRun($jKey, $layer);
            if (empty($run) || !is_array($run['records'] ?? null)) {
                jsonExit(['error' => 'No check results found for this jurisdiction.'], 404);
            }

            $base    = $layer === 'system' ? systemBase() : authorBase();
            $rules   = loadRulesJson($jKey, $layer);
            $sourcePriority = sourcePriorityMap($rules);
            $applied = [];
            $skipped = [];
            $errors  = [];
            $topicBases = [];
            $markedCurrent = 0;

            $acceptedCandidates = [];
            foreach ($run['records'] as $idx => $record) {
                $recordStage = strtolower(trim((string)($record['record_stage'] ?? 'synthesis')));
                if ($recordStage !== 'synthesis') continue;
                $decision = (string)($record['decision'] ?? '');
                if ($decision !== 'accepted' && $decision !== 'accepted_with_edits') continue;
                $topicKey = (string)($record['entity']['topic_key'] ?? '');
                $contextKey = normalizeContextKey((string)($record['context_key'] ?? ''));
                if ($topicKey === '') continue;
                $groupKey = $topicKey . '|' . $contextKey;
                if (!isset($acceptedCandidates[$groupKey])) {
                    $acceptedCandidates[$groupKey] = [];
                }
                $acceptedCandidates[$groupKey][] = [
                    'index' => $idx,
                    'record' => $record,
                ];
            }

            $winningIndexes = [];
            foreach ($acceptedCandidates as $groupKey => $candidates) {
                usort($candidates, static function ($a, $b) use ($sourcePriority) {
                    return compareAcceptedCandidates($a, $b, $sourcePriority);
                });
                $winner = $candidates[0] ?? null;
                if ($winner !== null) {
                    $winningIndexes[(int)$winner['index']] = true;
                }

                if (count($candidates) > 1) {
                    foreach (array_slice($candidates, 1) as $loser) {
                        $loserRecord = $loser['record'] ?? [];
                        $skipped[] = [
                            'topic_key' => (string)($loserRecord['entity']['topic_key'] ?? ''),
                            'context_key' => normalizeContextKey((string)($loserRecord['context_key'] ?? '')),
                            'record_id' => (string)($loserRecord['record_id'] ?? ''),
                            'reason' => 'Superseded by higher-priority accepted record for the same topic/context key.',
                        ];
                    }
                }
            }

            foreach ($run['records'] as $idx => &$record) {
                $recordStage = strtolower(trim((string)($record['record_stage'] ?? 'synthesis')));
                if ($recordStage !== 'synthesis') continue;
                $decision = (string)($record['decision'] ?? '');
                if ($decision !== 'accepted' && $decision !== 'accepted_with_edits') continue;
                if (empty($winningIndexes[$idx])) continue;

                $topicKey     = (string)($record['entity']['topic_key'] ?? '');
                $type         = (string)($record['entity']['type'] ?? '');
                $acceptedText = (string)($record['accepted_text'] ?? '');
                $contextKey   = normalizeContextKey((string)($record['context_key'] ?? ''));

                if ($topicKey === '' || $type === '' || $acceptedText === '') {
                    $skipped[] = ['topic_key' => $topicKey, 'context_key' => $contextKey, 'reason' => 'Missing entity or accepted text.'];
                    continue;
                }

                // Phase 1 architecture rule: do not persist occurrence-scoped
                // output into canonical adaptive topic files by default.
                if ($contextKey === 'occurrence') {
                    $skipped[] = [
                        'topic_key' => $topicKey,
                        'context_key' => $contextKey,
                        'record_id' => (string)($record['record_id'] ?? ''),
                        'reason' => 'Occurrence-scoped results are not written to canonical files by default.',
                    ];
                    continue;
                }

                $parts = explode('/', $topicKey);
                if (count($parts) !== 2) {
                    $skipped[] = ['topic_key' => $topicKey, 'context_key' => $contextKey, 'reason' => 'Invalid topic_key format.'];
                    continue;
                }
                [$cat, $sub] = $parts;
                $rel    = 'jurisdictions/' . $jKey . '/' . $cat . '/' . legalCanonicalFilename($sub, $contextKey);
                $full   = safePath($base, $rel);

                if ($full === false) {
                    $errors[] = ['topic_key' => $topicKey, 'context_key' => $contextKey, 'reason' => 'Path validation failed.'];
                    continue;
                }

                $previousContent = file_exists($full) ? (string)file_get_contents($full) : '';

                // Accepting would bring back text the jurisdiction no longer has a source for.
                if (!str_ends_with($jKey, '/default') && jurisdictionTopicLostItsSource($rules, $topicKey)) {
                    $skipped[] = ['topic_key' => $topicKey, 'context_key' => $contextKey, 'reason' => 'This subject has lost its last source here, so general guidance applies. Discard this draft, or find a new source first.'];
                    continue;
                }

                if ($previousContent === $acceptedText) {
                    // Already on disk, so the text now rests on the sources it was generated from.
                    if (!$dryRun) $topicBases[$topicKey] = topicSourceBasisSignature((array)($record['sources_consulted'] ?? []), $topicKey);
                    // Accepting a draft that keeps the text unchanged leaves nothing to write, but it is in effect: recorded as activated.
                    $newlyCurrent = empty($record['auto_applied']);
                    if (!$dryRun && $newlyCurrent) {
                        $record['auto_applied'] = true;
                        $record['applied_at'] = date('c');
                        $record['applied_by'] = ['uid' => (int)($_SESSION['uid'] ?? 0), 'email' => (string)($_SESSION['user_email'] ?? '')];
                        $record['applied_unchanged'] = true;
                        $markedCurrent++;
                    }
                    $skipped[] = ['topic_key' => $topicKey, 'context_key' => $contextKey, 'code' => 'already_current', 'newly_current' => $newlyCurrent, 'reason' => 'Content already matches accepted text.'];
                    continue;
                }

                if (\HOAKit\AI\AbstractAiClient::looksTruncated($acceptedText)) {
                    $errors[] = [
                        'topic_key' => $topicKey,
                        'context_key' => $contextKey,
                        'record_id' => (string)($record['record_id'] ?? ''),
                        'reason' => 'Accepted text appears truncated; refused to write. Regenerate the entry.',
                        'text_ends_with' => mb_substr(rtrim($acceptedText), -60),
                    ];
                    continue;
                }

                $previousWords = trim($previousContent) !== '' ? count(preg_split('/\s+/', trim($previousContent))) : 0;
                $acceptedWords = trim($acceptedText) !== '' ? count(preg_split('/\s+/', trim($acceptedText))) : 0;

                $entry = [
                    'topic_key'       => $topicKey,
                    'type'            => $type,
                    'context_key'     => $contextKey,
                    'file'            => $rel,
                    'previous_length' => strlen($previousContent),
                    'accepted_length' => strlen($acceptedText),
                    'delta'           => strlen($acceptedText) - strlen($previousContent),
                    'previous_words'  => $previousWords,
                    'accepted_words'  => $acceptedWords,
                    'delta_words'     => $acceptedWords - $previousWords,
                    'previous_hash'   => hash('sha256', $previousContent),
                    'accepted_hash'   => hash('sha256', $acceptedText),
                    'record_id'       => (string)($record['record_id'] ?? ''),
                ];

                if (!$dryRun) {
                    $dir = dirname($full);
                    if (!is_dir($dir)) mkdir($dir, 0775, true);

                    if (file_put_contents($full, $acceptedText) === false) {
                        $errors[] = array_merge($entry, ['reason' => 'Write failed.']);
                        continue;
                    }

                    $record['auto_applied'] = true;
                    $record['applied_at']   = date('c');
                    $record['applied_by']   = [
                        'uid'   => (int)($_SESSION['uid'] ?? 0),
                        'email' => (string)($_SESSION['user_email'] ?? ''),
                    ];
                    // Writing accepted text to disk here is also, in effect, a save.
                    recordLastSaved($jKey, $layer, $topicKey, $contextKey);
                    $topicBases[$topicKey] = topicSourceBasisSignature((array)($record['sources_consulted'] ?? []), $topicKey);
                }

                $applied[] = $entry;
            }
            unset($record);
            if (!$dryRun) recordTopicSourceBases($jKey, $layer, $topicBases);
            if (!$dryRun && count($applied) === 0 && $markedCurrent > 0) saveCheckRun($jKey, $layer, $run);

            if (!$dryRun && count($applied) > 0) {
                // Bump rules.json minor version
                $rules = loadRulesJson($jKey, $layer);
                if ($rules) {
                    $verParts = explode('.', (string)($rules['version'] ?? '1.0'));
                    $verParts[count($verParts) - 1] = (int)($verParts[count($verParts) - 1]) + 1;
                    $rules['version'] = implode('.', $verParts);
                    $rules['last_verified'] = date('c');
                    saveRulesJson($jKey, $layer, $rules);
                }

                saveCheckRun($jKey, $layer, $run);

                appendAuditLog('aiChangesApplied', [
                    'jurisdiction'  => $jKey,
                    'layer'         => $layer,
                    'applied_count' => count($applied),
                    'skipped_count' => count($skipped),
                    'error_count'   => count($errors),
                    'files'         => array_column($applied, 'file'),
                ]);
            }

            jsonExit([
                'ok'            => count($errors) === 0,
                'dry_run'       => $dryRun,
                'applied_count' => count($applied),
                'skipped_count' => count($skipped),
                'error_count'   => count($errors),
                'applied'       => $applied,
                'skipped'       => $skipped,
                'errors'        => $errors,
                'marked_current' => $markedCurrent,
            ]);
        }

    case 'bulkUpdateCheckResultDecisions': {
            requireLegalMaint();
            $jKey  = preg_replace('/[^a-z0-9_\-\/]/', '', $params['jurisdiction'] ?? '');
            $layer = ($params['layer'] ?? 'system') === 'author' ? 'author' : 'system';
            $decision = trim((string)($params['decision'] ?? ''));
            $recordIds = (array)($params['record_ids'] ?? []);

            if ($layer === 'system') requireSystemLegalMaint();
            if ($jKey === '' || !in_array($decision, ['accepted', 'accepted_with_edits', 'rejected', 'deferred'], true)) {
                jsonExit(['error' => 'Missing jurisdiction or invalid decision.'], 400);
            }
            if (empty($recordIds)) jsonExit(['error' => 'No record_ids provided.'], 400);

            $run = loadCheckRun($jKey, $layer);
            if (empty($run) || !is_array($run['records'] ?? null)) {
                jsonExit(['error' => 'No check results found for this jurisdiction.'], 404);
            }

            $updated = 0;
            $blockedTruncated = [];
            foreach ($run['records'] as &$record) {
                $rId = (string)($record['record_id'] ?? '');
                if (!in_array($rId, $recordIds)) continue;

                $recordStage = strtolower(trim((string)($record['record_stage'] ?? 'synthesis')));
                if ($recordStage === 'evidence') {
                    continue;
                }

                if ($decision === 'accepted' || $decision === 'accepted_with_edits') {
                    $candidateText = trim((string)($record['accepted_text'] ?? '')) !== ''
                        ? (string)$record['accepted_text']
                        : (string)($record['recommended_text'] ?? '');
                    if (\HOAKit\AI\AbstractAiClient::looksTruncated($candidateText)) {
                        $blockedTruncated[] = [
                            'record_id' => $rId,
                            'topic_key' => (string)($record['entity']['topic_key'] ?? ''),
                            'text_ends_with' => mb_substr(rtrim($candidateText), -60),
                        ];
                        continue;
                    }
                }

                $record['decision'] = $decision;
                // Preserve the already-applied flag for records that were already accepted and
                // written to canonical files, even when a different record is reviewed later.
                if (($decision === 'rejected' || $decision === 'deferred')) {
                    $record['auto_applied'] = false;
                }
                $record['reviewed_by'] = [
                    'uid' => (int)($_SESSION['uid'] ?? 0),
                    'email' => (string)($_SESSION['user_email'] ?? ''),
                    'role' => 'author',
                ];
                $record['reviewed_at'] = date('c');
                if ($decision === 'accepted' || $decision === 'accepted_with_edits') {
                    recordLastSaved($jKey, $layer, (string)($record['entity']['topic_key'] ?? ''), (string)($record['context_key'] ?? ''));
                }
                $updated++;
            }
            unset($record);

            if ($updated > 0) {
                saveCheckRun($jKey, $layer, $run);
                appendAuditLog('aiCheckBulkUpdate', [
                    'jurisdiction' => $jKey,
                    'layer' => $layer,
                    'decision' => $decision,
                    'record_count' => $updated,
                    'blocked_truncated_count' => count($blockedTruncated),
                ]);
            }

            jsonExit([
                'ok' => true,
                'updated_count' => $updated,
                'blocked_truncated_count' => count($blockedTruncated),
                'blocked_truncated' => $blockedTruncated,
            ]);
        }

    case 'bulkDiscardCheckResults': {
            requireLegalMaint();
            $jKey  = preg_replace('/[^a-z0-9_\-\/]/', '', $params['jurisdiction'] ?? '');
            $layer = ($params['layer'] ?? 'system') === 'author' ? 'author' : 'system';
            $recordIds = (array)($params['record_ids'] ?? []);

            if ($layer === 'system') requireSystemLegalMaint();
            if ($jKey === '' || empty($recordIds)) jsonExit(['error' => 'Missing jurisdiction or record_ids.'], 400);

            $run = loadCheckRun($jKey, $layer);
            if (empty($run) || !is_array($run['records'] ?? null)) {
                jsonExit(['error' => 'No check results found for this jurisdiction.'], 404);
            }

            $idSet = array_flip(array_map('strval', $recordIds));
            $discardedCount = 0;
            $run['records'] = array_values(array_filter($run['records'], static function ($record) use ($idSet, &$discardedCount) {
                $recId = (string)($record['record_id'] ?? '');
                if (isset($idSet[$recId])) {
                    $recordStage = strtolower(trim((string)($record['record_stage'] ?? 'synthesis')));
                    if ($recordStage !== 'evidence') {
                        $discardedCount++;
                        return false;
                    }
                }
                return true;
            }));

            $run['record_count'] = count($run['records']);
            checkRunRefreshCompletedCount($run);
            $run['updated_at'] = date('c');

            saveCheckRun($jKey, $layer, $run);
            appendAuditLog('aiCheckRecordsBulkDiscarded', [
                'jurisdiction' => $jKey,
                'layer' => $layer,
                'count' => $discardedCount,
            ]);

            jsonExit(['ok' => true, 'discarded_count' => $discardedCount]);
        }

    case 'getCheckStatistics': {
            requireLegalMaint();
            $jKey  = preg_replace('/[^a-z0-9_\-\/]/', '', $params['jurisdiction'] ?? '');
            $layer = ($params['layer'] ?? 'system') === 'author' ? 'author' : 'system';
            global $legal_check_auto_apply;
            $autoMinConf = (float)($legal_check_auto_apply['min_confidence_default'] ?? 0.7);
            $autoMaxDelta = (int)($legal_check_auto_apply['max_change_chars_default'] ?? 2000);
            $autoPrevShortThreshold = (int)($legal_check_auto_apply['previous_text_short_threshold'] ?? 5);

            if ($jKey === '') jsonExit(['error' => 'Missing jurisdiction.'], 400);

            $run = loadCheckRun($jKey, $layer);
            if (empty($run)) {
                jsonExit([
                    'exists' => false,
                    'statistics' => [
                        'total' => 0,
                        'by_decision' => [],
                        'confidence_stats' => ['min' => 0, 'max' => 0, 'avg' => 0],
                        'change_distribution' => ['changed' => 0, 'unchanged' => 0],
                        'auto_applicable_count' => 0,
                    ]
                ]);
            }

            $records = $run['records'] ?? [];
            $total = count($records);
            $byDecision = [];
            $confidences = [];
            $changed = 0;
            $unchanged = 0;
            $autoApplicable = 0;

            foreach ($records as $r) {
                $dec = (string)($r['decision'] ?? 'deferred');
                $byDecision[$dec] = ($byDecision[$dec] ?? 0) + 1;

                $conf = (float)($r['confidence'] ?? 0);
                $confidences[] = $conf;

                $prevText = (string)($r['previous_text'] ?? '');
                $recText = (string)($r['recommended_text'] ?? '');
                if ($prevText !== $recText) {
                    $changed++;
                    $delta = strlen($recText) - strlen($prevText);
                    $applyDeltaGate = strlen($prevText) <= $autoPrevShortThreshold;
                    if ($dec === 'deferred' && $conf >= $autoMinConf && (!$applyDeltaGate || abs($delta) <= $autoMaxDelta)) {
                        $autoApplicable++;
                    }
                } else {
                    $unchanged++;
                }
            }

            $confStats = [
                'min' => min($confidences) ?? 0,
                'max' => max($confidences) ?? 0,
                'avg' => count($confidences) > 0 ? array_sum($confidences) / count($confidences) : 0,
            ];

            jsonExit([
                'exists' => true,
                'statistics' => [
                    'total' => $total,
                    'by_decision' => $byDecision,
                    'confidence_stats' => $confStats,
                    'change_distribution' => ['changed' => $changed, 'unchanged' => $unchanged],
                    'auto_applicable_count' => $autoApplicable,
                ],
                'jurisdiction' => $jKey,
                'layer' => $layer,
            ]);
        }

    case 'listContent': {
            requireLegalMaint();
            $jKey  = preg_replace('/[^a-z0-9_\-\/]/', '', $params['jurisdiction'] ?? 'us/default');
            $exact = !empty($params['exact']) && (string)$params['exact'] !== '0';
            $items = buildContentInventory($jKey, !$exact);
            // Strip server-side full_path before sending to client
            $safe = array_map(function ($item) {
                unset($item['full_path']);
                return $item;
            }, $items);
            jsonExit(['items' => $safe, 'jurisdiction' => $jKey]);
        }

    case 'previewSourceDuplicateConsolidation': {
            requireLegalMaint();
            $jKey = preg_replace('/[^a-z0-9_\-\/]/', '', $params['jurisdiction'] ?? '');
            $layer = ($params['layer'] ?? 'system') === 'author' ? 'author' : 'system';
            if ($jKey === '') jsonExit(['error' => 'Missing jurisdiction.'], 400);

            $plan = sourceDuplicateConsolidationPlan($jKey, $layer);
            jsonExit([
                'ok' => true,
                'jurisdiction' => $jKey,
                'layer' => $layer,
                'source_count' => $plan['source_count'],
                'duplicate_groups' => $plan['duplicate_groups'],
                'records_to_remove' => $plan['records_to_remove'],
            ]);
        }

    case 'applySourceDuplicateConsolidation': {
            requireLegalMaint();
            $jKey = preg_replace('/[^a-z0-9_\-\/]/', '', $params['jurisdiction'] ?? '');
            $layer = ($params['layer'] ?? 'system') === 'author' ? 'author' : 'system';
            if ($layer === 'system') requireSystemLegalMaint();
            if ($jKey === '') jsonExit(['error' => 'Missing jurisdiction.'], 400);

            $result = applySourceDuplicateConsolidation($jKey, $layer);
            if (empty($result['ok'])) jsonExit(['error' => (string)($result['error'] ?? 'Unable to consolidate duplicate sources.')], 500);
            appendAuditLog('sourceDuplicateConsolidation', array_merge([
                'jurisdiction' => $jKey,
                'layer' => $layer,
            ], $result));
            jsonExit($result);
        }

    case 'getSourceDiscoveryProgress': {
            requireLegalMaint();
            $progressId = (string)($params['progress_id'] ?? '');
            jsonExit(['ok' => true, 'progress' => loadSourceDiscoveryProgress($progressId)]);
        }

    case 'cancelSourceDiscovery': {
            requireLegalMaint();
            $progressId = (string)($params['progress_id'] ?? '');
            if ($progressId === '' || !requestSourceDiscoveryCancel($progressId)) {
                jsonExit(['error' => 'Unable to request a stop for this source search.'], 400);
            }
            jsonExit(['ok' => true, 'cancel_requested' => true]);
        }

    case 'getSourceCoverageGaps': {
            requireLegalMaint();
            $layer = ($params['layer'] ?? 'system') === 'author' ? 'author' : 'system';
            $gaps = sourceCoverageGapPresets($layer);
            jsonExit(array_merge(['ok' => true, 'layer' => $layer], $gaps));
        }

    case 'listDiscoveryScopes': {
            requireLegalMaint();
            jsonExit(['ok' => true, 'scopes' => listDiscoveryScopes()]);
        }

    case 'saveDiscoveryScope': {
            requireLegalMaint();
            $result = saveDiscoveryScope(
                (string)($params['id'] ?? ''),
                (string)($params['name'] ?? ''),
                is_array($params['jurisdictions'] ?? null) ? $params['jurisdictions'] : [],
                is_array($params['topics'] ?? null) ? $params['topics'] : []
            );
            if (empty($result['ok'])) jsonExit(['error' => (string)($result['error'] ?? 'Unable to save the scope.')], 400);
            appendAuditLog('saveDiscoveryScope', [
                'scope_id' => $result['scope']['id'],
                'name' => $result['scope']['name'],
                'jurisdiction_count' => count($result['scope']['jurisdictions']),
                'topic_count' => count($result['scope']['topics']),
            ]);
            jsonExit(['ok' => true, 'scope' => $result['scope'], 'scopes' => listDiscoveryScopes()]);
        }

    case 'deleteDiscoveryScope': {
            requireLegalMaint();
            $id = (string)($params['id'] ?? '');
            if (!deleteDiscoveryScope($id)) {
                jsonExit(['error' => 'That saved scope could not be found.'], 404);
            }
            appendAuditLog('deleteDiscoveryScope', ['scope_id' => $id]);
            jsonExit(['ok' => true, 'scopes' => listDiscoveryScopes()]);
        }

    case 'saveAdminPref': {
            requireLegalMaint();
            $name = (string)($params['name'] ?? '');
            if ($name === '' || !in_array($name, ['sourceDiscoveryScope', 'sourceDiscoveryLastResult', 'sourceDiscoveryRejected'], true)) {
                jsonExit(['error' => 'Unknown preference name.'], 400);
            }
            $uid = (int)($_SESSION['uid'] ?? 0);
            $value = $params['value'] ?? null;
            if (!saveAdminPref($uid, $name, $value)) {
                jsonExit(['error' => 'Unable to save preference.'], 500);
            }
            // getReviewStatus polls admin_prefs on every load; derive a small sidecar for the
            // (potentially large) search-results payload so that poll never has to carry it.
            if ($name === 'sourceDiscoveryLastResult' && is_array($value)) {
                $resultData = is_array($value['data'] ?? null) ? $value['data'] : [];
                saveAdminPref($uid, 'sourceDiscoveryLastResultMeta', [
                    'saved_at' => (string)($value['saved_at'] ?? ''),
                    'jurisdiction_count' => count((array)($value['jurisdictions'] ?? [])),
                    'topic_count' => count((array)($value['topic_keys'] ?? [])),
                    'summary' => is_array($resultData['summary'] ?? null) ? $resultData['summary'] : [],
                ]);
            }
            jsonExit(['ok' => true]);
        }

    case 'getAdminPref': {
            requireLegalMaint();
            $name = (string)($params['name'] ?? '');
            // Only the large, infrequently-needed payload is fetched this way; small prefs
            // ride along on getReviewStatus instead (see admin_prefs there).
            if ($name === '' || !in_array($name, ['sourceDiscoveryLastResult'], true)) {
                jsonExit(['error' => 'Unknown preference name.'], 400);
            }
            jsonExit(['ok' => true, 'value' => loadAdminPref((int)($_SESSION['uid'] ?? 0), $name)]);
        }

    case 'getFile': {
            requireLegalMaint();
            $jKey    = preg_replace('/[^a-z0-9_\-\/]/', '', $params['jurisdiction'] ?? '');
            $topicKey = $params['topic_key'] ?? '';       // e.g. fiduciary/standard_of_care
            $contextKey = '';
            $layer   = ($params['layer'] ?? 'author') === 'system' ? 'system' : 'author';

            if ($layer === 'system' && empty($_SESSION['enable_system_legal_maint']) && empty($_SESSION['enable_legal_maint'])) {
                jsonExit(['error' => 'Permission denied.'], 403);
            }

            $base  = $layer === 'system' ? systemBase() : authorBase();
            $resolved = resolveLegalFilePath($base, $jKey, $topicKey, $contextKey);
            if (!empty($resolved['error'])) {
                jsonExit(['error' => $resolved['error']], 400);
            }

            $full = $resolved['full'];
            if ($full === null) {
                jsonExit(['content' => '', 'exists' => false]);
            }
            $lastSavedAt = getLastSaved($jKey, $layer, $topicKey, (string)($resolved['context_key'] ?? ''));
            if ($lastSavedAt === '') {
                // No sidecar entry and no matching AI check-run record (e.g. this Context
                // Entry was hand-authored and never went through Accept/Activate at all) —
                // the filesystem's own mtime is the best remaining signal of "last modified".
                $mtime = @filemtime($full);
                if ($mtime !== false) {
                    $lastSavedAt = date('c', $mtime);
                }
            }
            jsonExit([
                'content' => file_get_contents($full),
                'exists' => true,
                'layer' => $layer,
                'isCanonical' => (bool)($resolved['isCanonical'] ?? false),
                'context_key' => (string)($resolved['context_key'] ?? ''),
                'last_saved_at' => $lastSavedAt,
            ]);
        }

    case 'getRulesJson': {
            requireLegalMaint();
            $jKey  = preg_replace('/[^a-z0-9_\-\/]/', '', $params['jurisdiction'] ?? '');
            $layer = ($params['layer'] ?? 'system') === 'author' ? 'author' : 'system';
            $out = ['rules' => loadRulesJson($jKey, $layer), 'jurisdiction' => $jKey, 'layer' => $layer];
            // Lets a reviewer add a subject a source covers that the AI did not list.
            $out['topic_catalog'] = array_map(static fn(array $t): array => ['topic_key' => $t['topic_key'], 'description' => $t['description']], sourceDiscoveryTopicDefinitions([]));
            // Acts are recorded once per state, in the system registry; an author layer has none of its own.
            if ($layer === 'system' && $jKey !== '') {
                require_once __DIR__ . '/regime_registry.php';
                $out['acts_summary'] = regimeActsSummary($jKey);
            }
            jsonExit($out);
        }

        // ── WRITE ACTIONS (require legal_maint, system writes require system flag) ─

    case 'saveFile': {
            requireLegalMaint();
            $jKey     = preg_replace('/[^a-z0-9_\-\/]/', '', $params['jurisdiction'] ?? '');
            $topicKey = $params['topic_key'] ?? '';
            $contextKey = '';
            $layer    = ($params['layer'] ?? 'author') === 'system' ? 'system' : 'author';
            $content  = $params['content'] ?? '';

            if ($layer === 'system') requireSystemLegalMaint();

            if (!$jKey || !$topicKey) jsonExit(['error' => 'Missing jurisdiction or topic_key.'], 400);
            $parts = explode('/', $topicKey);
            if (count($parts) !== 2) jsonExit(['error' => 'Invalid topic_key format.'], 400);
            [$cat, $sub] = $parts;

            $base  = $layer === 'system' ? systemBase() : authorBase();
            $dir   = $base . '/jurisdictions/' . $jKey . '/' . $cat;
            if (!is_dir($dir)) mkdir($dir, 0775, true);
            $rel   = 'jurisdictions/' . $jKey . '/' . $cat . '/' . legalCanonicalFilename($sub, $contextKey);
            $full  = safePath($base, $rel);
            if ($full === false) jsonExit(['error' => 'Invalid path.'], 400);

            if (file_put_contents($full, $content) === false) {
                jsonExit(['error' => 'Write failed. Check directory permissions.'], 500);
            }

            // Clicking Save here is, in effect, approving this text — record it as the latest
            // save for this exact topic/jurisdiction/layer, overwriting whatever was there.
            recordLastSaved($jKey, $layer, $topicKey, $contextKey);

            jsonExit(['ok' => true, 'layer' => $layer, 'path' => $rel, 'context_key' => $contextKey]);
        }

    case 'deleteFile': {
            requireLegalMaint();
            $jKey     = preg_replace('/[^a-z0-9_\-\/]/', '', $params['jurisdiction'] ?? '');
            $topicKey = $params['topic_key'] ?? '';
            $contextKey = '';
            $layer    = ($params['layer'] ?? 'author') === 'system' ? 'system' : 'author';

            if ($layer === 'system') requireSystemLegalMaint();

            $base = $layer === 'system' ? systemBase() : authorBase();
            $resolved = resolveLegalFilePath($base, $jKey, $topicKey, $contextKey);
            if (!empty($resolved['error'])) {
                jsonExit(['error' => $resolved['error']], 400);
            }
            $full = $resolved['full'];
            if ($full === null || !file_exists($full)) jsonExit(['error' => 'File not found.'], 404);

            unlink($full);
            jsonExit(['ok' => true]);
        }

    case 'saveRulesJson': {
            requireLegalMaint();
            $jKey  = preg_replace('/[^a-z0-9_\-\/]/', '', $params['jurisdiction'] ?? '');
            $layer = ($params['layer'] ?? 'system') === 'author' ? 'author' : 'system';
            $rules = $params['rules'] ?? null;

            if ($layer === 'system') requireSystemLegalMaint();

            if (!$jKey || !is_array($rules)) jsonExit(['error' => 'Missing jurisdiction or rules.'], 400);
            require_once __DIR__ . '/source_integrity.php';

            // Whitelist which fields the UI can update (prevents overwriting arbitrary JSON)
            $allowed = [
                'version',
                'effective_date',
                'last_verified',
                'next_review_due',
                'notes',
                'sources',
                'jurisdiction',
                'jurisdiction_label'
            ];
            $base    = $layer === 'system' ? systemBase() : authorBase();
            $dir     = $base . '/jurisdictions/' . $jKey;
            if (!is_dir($dir)) mkdir($dir, 0775, true);
            $path    = $dir . '/rules.json';

            // Merge with existing (preserve fields we don't expose)
            $existing = file_exists($path) ? (json_decode(file_get_contents($path), true) ?? []) : [];
            $sourcesBefore = (array)($existing['sources'] ?? []);
            $sourcesAfter = is_array($rules['sources'] ?? null) ? $rules['sources'] : [];
            $manualRestoreIndexes = [];
            foreach ((array)($params['manual_restore_indexes'] ?? []) as $requestedIndex) {
                if (!is_int($requestedIndex) && !(is_string($requestedIndex) && ctype_digit($requestedIndex))) continue;
                $manualRestoreIndexes[(int)$requestedIndex] = (int)$requestedIndex;
            }
            foreach ($manualRestoreIndexes as $i) {
                $before = $sourcesBefore[$i] ?? null;
                $after = $sourcesAfter[$i] ?? null;
                if (!is_array($before) || !is_array($after)) continue;
                $sourcesAfter[$i] = sourceIntegrityRecordManualRestore($before, $after);
            }
            if (array_key_exists('sources', $rules)) $rules['sources'] = $sourcesAfter;
            foreach ($allowed as $k) {
                if (array_key_exists($k, $rules)) $existing[$k] = $rules[$k];
            }
            if (is_array($existing['topic_status'] ?? null)) {
                sourceDiscoveryReopenAfterRemoval($sourcesBefore, (array)($existing['sources'] ?? []), $existing['topic_status']);
            }
            saveRulesJson($jKey, $layer, $existing);
            // A manual rejection can take away a subject's last source just as a split can.
            $retiredTopics = retireUnsupportedTopicFiles($jKey, $layer, true);
            jsonExit(['ok' => true, 'rules' => $retiredTopics ? loadRulesJson($jKey, $layer) : $existing, 'retired_topics' => $retiredTopics]);
        }

        // ── AI CACHE ─────────────────────────────────────────────────────────────

    case 'listCacheEntries': {
            requireLegalMaint();
            $cacheDir = systemBase() . '/cache';
            $entries  = [];
            $today    = date('Y-m-d');
            if (is_dir($cacheDir)) {
                foreach (glob($cacheDir . '/*.meta.json') as $metaFile) {
                    $meta = json_decode(file_get_contents($metaFile), true) ?? [];
                    $entries[] = [
                        'key'          => basename($metaFile, '.meta.json'),
                        'jurisdiction' => $meta['jurisdiction'] ?? '?',
                        'topic_hint'   => $meta['topic_hint']   ?? '?',
                        'created'      => $meta['created']      ?? '',
                        'review_due'   => $meta['next_review_due'] ?? '',
                        'overdue'      => isset($meta['next_review_due']) && $meta['next_review_due'] < $today,
                    ];
                }
            }
            jsonExit(['entries' => $entries, 'count' => count($entries)]);
        }

    case 'clearCache': {
            requireLegalMaint();
            $jKeyFilter = $params['jurisdiction'] ?? null;
            if ($jKeyFilter) $jKeyFilter = preg_replace('/[^a-z0-9_\-\/]/', '', $jKeyFilter);
            $cacheDir = systemBase() . '/cache';
            $deleted  = 0;
            if (is_dir($cacheDir)) {
                foreach (glob($cacheDir . '/*.meta.json') as $metaFile) {
                    if ($jKeyFilter) {
                        $meta = json_decode(file_get_contents($metaFile), true) ?? [];
                        if (($meta['jurisdiction'] ?? '') !== $jKeyFilter) continue;
                    }
                    $sha = basename($metaFile, '.meta.json');
                    foreach ([$cacheDir . '/' . $sha . '.md', $metaFile] as $f) {
                        if (file_exists($f)) {
                            unlink($f);
                            $deleted++;
                        }
                    }
                }
            }
            jsonExit(['ok' => true, 'deleted_files' => $deleted]);
        }

    case 'listAutoInferOccurrenceCache':
    case 'listOccurrenceCache': {
            requireLegalMaint();
            $filters = [
                'template_path' => (string)($params['template_path'] ?? ''),
                'jurisdiction' => (string)($params['jurisdiction'] ?? ''),
                'topic_key' => (string)($params['topic_key'] ?? ''),
                'limit' => (int)($params['limit'] ?? 0),
            ];
            $rows = listOccurrenceCacheRecords($filters);
            jsonExit([
                'entries' => $rows,
                'count' => count($rows),
                'filters' => $filters,
            ]);
        }

    case 'clearAutoInferOccurrenceCache':
    case 'clearOccurrenceCache': {
            requireLegalMaint();
            $filters = [
                'template_path' => (string)($params['template_path'] ?? ''),
                'jurisdiction' => (string)($params['jurisdiction'] ?? ''),
                'topic_key' => (string)($params['topic_key'] ?? ''),
            ];
            $dryRun = !empty($params['dry_run']) && (string)$params['dry_run'] !== '0';
            $result = clearOccurrenceCacheRecords($filters, $dryRun);
            jsonExit([
                'ok' => true,
                'dry_run' => $dryRun,
                'matched' => (int)($result['matched'] ?? 0),
                'deleted' => (int)($result['deleted'] ?? 0),
                'files' => (array)($result['files'] ?? []),
                'filters' => $filters,
            ]);
        }

        // ── MANIFEST SYNC ─────────────────────────────────────────────────────────

    case 'syncManifest': {
            requireLegalMaint();
            $manifest   = loadManifest();
            $categories = $manifest['topic_categories'] ?? [];
            $sBase = systemBase() . '/jurisdictions';
            $aBase = authorBase() . '/jurisdictions';

            // Keys in manifest
            $manifestKeys = [];
            foreach ($categories as $cat => $catData) {
                foreach (array_keys($catData['topic_keys'] ?? []) as $sub) {
                    $manifestKeys[] = $cat . '/' . $sub;
                }
            }

            // Keys found on disk (any jurisdiction, either layer)
            $diskKeys = [];
            foreach ([$sBase, $aBase] as $base) {
                if (!is_dir($base)) continue;
                $candidates = glob($base . '/*/*/*.md') ?: [];
                foreach ($candidates as $file) {
                    $rel   = str_replace($base . '/', '', $file);
                    if (str_ends_with($rel, '/rules.json')) continue;
                    // rel = jurisdiction/cat/sub.md or country/region/cat/sub.md
                    $parts = explode('/', $rel);
                    if (count($parts) >= 4) {
                        $cat = $parts[count($parts) - 2];
                        $sub = preg_replace('/\.md$/', '', $parts[count($parts) - 1]);
                        $k   = $cat . '/' . $sub;
                        if (!in_array($k, $diskKeys)) $diskKeys[] = $k;
                    }
                }
            }

            $onDiskNotInManifest  = array_values(array_diff($diskKeys, $manifestKeys));
            $inManifestNotOnDisk  = array_values(array_diff($manifestKeys, $diskKeys));

            jsonExit([
                'on_disk_not_in_manifest' => $onDiskNotInManifest,
                'in_manifest_not_on_disk' => $inManifestNotOnDisk,
                'manifest_count'          => count($manifestKeys),
                'disk_count'              => count($diskKeys),
            ]);
        }

    case 'createJurisdiction': {
            requireLegalMaint();
            $jKey  = preg_replace('/[^a-z0-9_\-\/]/', '', $params['jurisdiction'] ?? '');
            $layer = ($params['layer'] ?? 'author') === 'system' ? 'system' : 'author';
            if ($layer === 'system') requireSystemLegalMaint();

            if (!$jKey || substr_count($jKey, '/') !== 1) {
                jsonExit(['error' => 'jurisdiction must be in format country/region (e.g. us/tx)'], 400);
            }

            // Registry validation: the key must reference either
            //   - a registered country + subdivision (the normal case), OR
            //   - a fallback bucket: "{country}/default" or "global/default".
            // This prevents orphaned content folders for jurisdictions the profile
            // form can never request. Use registerJurisdiction first if you need
            // a brand-new subdivision.
            [$cc, $sub] = explode('/', $jKey, 2);
            $isFallbackBucket = ($sub === 'default') || ($cc === 'global');
            if (!$isFallbackBucket && !Jurisdictions::isKnownSubdivision($cc, $sub)) {
                jsonExit([
                    'error' => "Jurisdiction '$jKey' is not in the registry. "
                        . "Add it via the 'Add new…' option in the country/region dropdowns, "
                        . "or use the registerJurisdiction endpoint first.",
                    'code'  => 'jurisdiction_not_registered',
                ], 400);
            }

            $base = $layer === 'system' ? systemBase() : authorBase();
            $dir  = $base . '/jurisdictions/' . $jKey;
            if (is_dir($dir)) jsonExit(['error' => 'Jurisdiction already exists.'], 409);

            mkdir($dir, 0775, true);
            $rules = [
                'jurisdiction'       => $jKey,
                'jurisdiction_label' => $params['label'] ?? $jKey,
                'version'            => '1.0',
                'effective_date'     => date('Y-01-01'),
                'last_verified'      => date('Y-m-d'),
                'next_review_due'    => (date('Y') + 1) . '-01-01',
                'sources'            => [],
                'notes'              => 'Created ' . date('Y-m-d'),
            ];
            saveRulesJson($jKey, $layer, $rules);

            // Optionally seed by copying from us/default (system layer only) when requested.
            $seedFrom = preg_replace('/[^a-z0-9_\-\/]/', '', $params['seed_from'] ?? '');
            if ($seedFrom) {
                $sBase = systemBase() . '/jurisdictions/' . $seedFrom;
                if (is_dir($sBase)) {
                    $seedFiles = glob($sBase . '/*/*.md') ?: [];
                    foreach ($seedFiles as $src) {
                        $rel = str_replace($sBase . '/', '', $src);
                        $dst = $dir . '/' . $rel;
                        if (!is_dir(dirname($dst))) mkdir(dirname($dst), 0775, true);
                        copy($src, $dst);
                    }
                }
            }

            appendAuditLog('createJurisdiction', [
                'jurisdiction' => $jKey,
                'layer'        => $layer,
                'seed_from'    => $seedFrom ?: null,
            ]);
            jsonExit(['ok' => true, 'jurisdiction' => $jKey, 'layer' => $layer]);
        }

    case 'createTopicSubtopic': {
            requireSystemLegalMaint();

            $categoryKey = strtolower(trim((string)($params['category_key'] ?? '')));
            $subKey = strtolower(trim((string)($params['sub_key'] ?? '')));
            $topicDescription = trim((string)($params['topic_description'] ?? ''));
            $categoryDescription = trim((string)($params['category_description'] ?? ''));
            $seedCategoryKey = strtolower(trim((string)($params['seed_category_key'] ?? '')));

            if (!preg_match('/^[a-z0-9_\-]+$/', $categoryKey)) {
                jsonExit(['error' => 'category_key is required and must be lowercase letters/numbers/_/-.'], 400);
            }
            if (!preg_match('/^[a-z0-9_\-]+$/', $subKey)) {
                jsonExit(['error' => 'sub_key is required and must be lowercase letters/numbers/_/-.'], 400);
            }
            if ($topicDescription === '') {
                jsonExit(['error' => 'topic_description is required.'], 400);
            }

            $manifest = loadManifest();
            if (!is_array($manifest) || !is_array($manifest['topic_categories'] ?? null)) {
                jsonExit(['error' => 'manifest.json could not be loaded.'], 500);
            }

            $topicCategories = $manifest['topic_categories'];
            $isNewCategory = !isset($topicCategories[$categoryKey]);
            if ($isNewCategory && $categoryDescription === '') {
                jsonExit(['error' => 'category_description is required when creating a new category.'], 400);
            }

            if ($isNewCategory) {
                $topicCategories[$categoryKey] = [
                    'description' => $categoryDescription,
                    'topic_keys' => [],
                ];
            }

            if (!is_array($topicCategories[$categoryKey]['topic_keys'] ?? null)) {
                $topicCategories[$categoryKey]['topic_keys'] = [];
            }

            if (isset($topicCategories[$categoryKey]['topic_keys'][$subKey])) {
                jsonExit(['error' => 'topic key already exists: ' . $categoryKey . '/' . $subKey], 409);
            }

            $topicCategories[$categoryKey]['topic_keys'][$subKey] = $topicDescription;

            // Keep deterministic order for cleaner diffs.
            ksort($topicCategories);
            foreach ($topicCategories as &$catData) {
                if (is_array($catData['topic_keys'] ?? null)) {
                    ksort($catData['topic_keys']);
                }
            }
            unset($catData);

            $manifest['topic_categories'] = $topicCategories;
            if (!saveManifest($manifest)) {
                jsonExit(['error' => 'Failed to save manifest.json'], 500);
            }

            // Ensure category defaults exist in catalog for new categories.
            if (!ensureCatalogCategoryDefaults($categoryKey, $categoryDescription, $seedCategoryKey)) {
                jsonExit(['error' => 'Topic was added to manifest, but catalog defaults update failed.'], 500);
            }

            $topicKey = $categoryKey . '/' . $subKey;
            $topicOverride = sparseUserEditableAdaptiveTopicParams($params);

            if (!empty($topicOverride)) {
                if (!saveAdaptiveTopicCatalogTopicOverride($topicKey, $topicOverride)) {
                    jsonExit(['error' => 'Topic was added to manifest, but topic override update failed.'], 500);
                }
            }

            // Without this a new topic searches on its own filing label plus words lifted
            // from its description, which is not how statutes are worded and finds little.
            // Typed terms ARE the curated baseline for a topic that has none yet, so they go
            // to the protected field rather than the override, leaving Reset meaningful.
            $seeded = ['status' => 'none', 'terms' => [], 'note' => ''];
            $typedTerms = array_values(array_filter(array_map(
                static fn($t) => trim((string)$t),
                is_array($params['search_terms'] ?? null) ? $params['search_terms'] : []
            ), static fn($t) => $t !== ''));

            require_once __DIR__ . '/search_terms_seed.php';

            if ($typedTerms) {
                $seeded = saveSearchTermsReference($topicKey, $typedTerms)
                    ? ['status' => 'typed', 'terms' => $typedTerms, 'note' => '']
                    : ['status' => 'failed', 'terms' => [], 'note' => 'The terms you entered could not be saved.'];
            } else {
                $siblings = [];
                foreach (sourceDiscoveryTopicDefinitions([]) as $definition) {
                    $siblingKey = (string)($definition['topic_key'] ?? '');
                    if ($siblingKey === '' || !str_starts_with($siblingKey, $categoryKey . '/')) continue;
                    $catalogNow = loadAdaptiveTopicCatalog();
                    $siblings[] = [
                        'topic_key' => $siblingKey,
                        'description' => (string)($definition['description'] ?? ''),
                        'existing_terms' => (array)($catalogNow['topic_overrides'][$siblingKey]['search_terms_reference'] ?? []),
                    ];
                }

                $policy = sourceDiscoveryPolicy();
                $draft = draftSearchTermsReference(
                    makeConfiguredAiClient('', (int)$policy['web_search_timeout_secs']),
                    $categoryKey,
                    $categoryDescription,
                    $siblings,
                    [$topicKey]
                );

                $check = $draft['drafts'][$topicKey] ?? ['ok' => false, 'terms' => [], 'why' => (string)$draft['error']];
                if (!empty($check['ok']) && saveSearchTermsReference($topicKey, $check['terms'])) {
                    $seeded = ['status' => 'drafted', 'terms' => $check['terms'], 'note' => ''];
                } else {
                    // Left for the operator rather than stored: a bad list silently degrades
                    // every future search for this topic.
                    $seeded = ['status' => 'failed', 'terms' => [], 'note' => 'Search terms could not be drafted (' . (string)($check['why'] ?: $draft['error']) . '). Add them by hand, or run seed_search_terms_reference.php.'];
                }
            }

            appendAuditLog('createTopicSubtopic', [
                'topic_key' => $topicKey,
                'category_key' => $categoryKey,
                'sub_key' => $subKey,
                'category_created' => $isNewCategory,
                'seed_category_key' => $seedCategoryKey !== '' ? $seedCategoryKey : null,
                'search_terms' => $seeded['status'],
            ]);

            jsonExit([
                'ok' => true,
                'topic_key' => $topicKey,
                'category_created' => $isNewCategory,
                'search_terms_status' => $seeded['status'],
                'search_terms' => $seeded['terms'],
                'search_terms_note' => $seeded['note'],
            ]);
        }

    case 'updateTopicSubtopicDescriptions': {
            requireSystemLegalMaint();

            $topicKey = trim((string)($params['topic_key'] ?? ''));
            $topicDescription = trim((string)($params['topic_description'] ?? ''));
            $categoryDescription = trim((string)($params['category_description'] ?? ''));

            if (!preg_match('/^[a-z0-9_\-]+\/[a-z0-9_\-]+$/', $topicKey)) {
                jsonExit(['error' => 'Invalid topic_key format. Expected category/subtopic.'], 400);
            }
            // A blank submission is allowed here, not treated as an error, when a protected
            // topic_description_reference exists to fall back to (see
            // topicDescriptionWithFallback()) — clearing the field is then a supported way
            // to revert to the curated original, same as clearing search_terms reverts to
            // search_terms_reference. Only reject blank when there is nothing to fall back
            // to, which would otherwise leave the topic with no description anywhere.
            if ($topicDescription === '' && topicDescriptionWithFallback($topicKey, '') === '') {
                jsonExit(['error' => 'topic_description is required (no curated reference exists to fall back to for this topic).'], 400);
            }
            if ($categoryDescription === '') {
                jsonExit(['error' => 'category_description is required.'], 400);
            }

            [$categoryKey, $subKey] = explode('/', $topicKey, 2);
            $manifest = loadManifest();
            if (!is_array($manifest) || !is_array($manifest['topic_categories'] ?? null)) {
                jsonExit(['error' => 'manifest.json could not be loaded.'], 500);
            }

            $topicCategories = $manifest['topic_categories'];
            if (!isset($topicCategories[$categoryKey]) || !is_array($topicCategories[$categoryKey])) {
                jsonExit(['error' => 'Category not found in manifest: ' . $categoryKey], 404);
            }
            if (!is_array($topicCategories[$categoryKey]['topic_keys'] ?? null) || !array_key_exists($subKey, $topicCategories[$categoryKey]['topic_keys'])) {
                jsonExit(['error' => 'Topic key not found in manifest: ' . $topicKey], 404);
            }

            $topicCategories[$categoryKey]['description'] = $categoryDescription;
            $topicCategories[$categoryKey]['topic_keys'][$subKey] = $topicDescription;

            ksort($topicCategories);
            foreach ($topicCategories as &$catData) {
                if (is_array($catData['topic_keys'] ?? null)) {
                    ksort($catData['topic_keys']);
                }
            }
            unset($catData);

            $manifest['topic_categories'] = $topicCategories;
            if (!saveManifest($manifest)) {
                jsonExit(['error' => 'Failed to save manifest.json'], 500);
            }

            appendAuditLog('updateTopicSubtopicDescriptions', [
                'topic_key' => $topicKey,
                'category_key' => $categoryKey,
                'sub_key' => $subKey,
            ]);

            jsonExit([
                'ok' => true,
                'topic_key' => $topicKey,
                'topic_description' => $topicDescription,
                'category_description' => $categoryDescription,
            ]);
        }

    case 'renameTopicSubtopicPreview': {
            requireSystemLegalMaint();
            $params['operation'] = 'rename';
            $out = tkmPreviewMutation($params, 'rename');
            if (empty($out['ok'])) {
                jsonExit($out, 400);
            }
            jsonExit($out);
        }

    case 'renameTopicSubtopicApply': {
            requireSystemLegalMaint();
            $params['operation'] = 'rename';
            $out = tkmApplyMutation($params, 'rename');
            if (empty($out['ok'])) {
                $status = 400;
                if (!empty($out['preview']) && empty($out['preview']['can_apply'])) {
                    $status = 409;
                } elseif (!empty($out['rules_errors'])) {
                    $status = 500;
                }
                jsonExit($out, $status);
            }
            jsonExit($out);
        }

    case 'retireTopicSubtopicPreview': {
            requireSystemLegalMaint();
            $params['operation'] = 'retire';
            $out = tkmPreviewMutation($params, 'retire');
            if (empty($out['ok'])) {
                jsonExit($out, 400);
            }
            jsonExit($out);
        }

    case 'retireTopicSubtopicApply': {
            requireSystemLegalMaint();
            $params['operation'] = 'retire';
            $out = tkmApplyMutation($params, 'retire');
            if (empty($out['ok'])) {
                $status = 400;
                if (!empty($out['preview']) && empty($out['preview']['can_apply'])) {
                    $status = 409;
                } elseif (!empty($out['rules_errors'])) {
                    $status = 500;
                }
                jsonExit($out, $status);
            }
            jsonExit($out);
        }

    case 'listRegistry': {
            // Read-only view of the jurisdiction registry. Used by the admin UI
            // to populate cascading country/subdivision dropdowns.
            requireLegalMaint();

            $countries = [];
            foreach (Jurisdictions::countries() as $cc => $cLabel) {
                $subs = [];
                foreach (Jurisdictions::subdivisions($cc) as $sCode => $sLabel) {
                    $subs[] = [
                        'code'  => $sCode,
                        'label' => $sLabel,
                    ];
                }
                $countries[] = [
                    'code'         => $cc,
                    'label'        => $cLabel,
                    'subdivisions' => $subs,
                ];
            }
            jsonExit(['countries' => $countries]);
        }

    case 'registerJurisdiction': {
            // Add a new country and/or subdivision to docs_factory/jurisdictions/
            // registry.json. After a successful write, the dropdown option files
            // (docs_factory/jurisdictions/generated/) and formfields.json are
            // regenerated so the new entry appears in the profile form immediately.
            //
            // Modifying the registry is a system-wide change, hence requires
            // enable_system_legal_maint.
            //
            // Params:
            //   country_code         Required. ISO 3166-1 alpha-2 (e.g. "it").
            //   country_label        Required iff the country is new.
            //   subdivision_code     Optional. If present, also adds a subdivision.
            //   subdivision_label    Required iff subdivision_code is present.
            //   iso_3166_2           Optional. e.g. "IT-LZ". Stored for reference.
            //
            // Idempotent: re-registering an existing country with no subdivision
            // is a no-op (returns ok=true, registered=false).
            requireSystemLegalMaint();

            $countryCode  = trim((string)($params['country_code']  ?? ''));
            $countryLabel = trim((string)($params['country_label'] ?? ''));
            $subCode      = trim((string)($params['subdivision_code']  ?? ''));
            $subLabel     = trim((string)($params['subdivision_label'] ?? ''));
            $iso          = trim((string)($params['iso_3166_2'] ?? ''));

            if ($countryCode === '') {
                jsonExit(['error' => 'country_code is required.'], 400);
            }

            $changes      = [];
            $countryAdded = false;
            $subAdded     = false;
            try {
                // Add country if it is new.
                if (!Jurisdictions::isKnownCountry($countryCode)) {
                    if ($countryLabel === '') {
                        jsonExit([
                            'error' => "Country '$countryCode' is new — country_label is required.",
                        ], 400);
                    }
                    Jurisdictions::addCountry($countryCode, $countryLabel);
                    $countryAdded = true;
                    $changes[] = "added country '$countryCode'";
                }

                // Add subdivision if requested.
                if ($subCode !== '') {
                    if ($subLabel === '') {
                        jsonExit([
                            'error' => 'subdivision_label is required when subdivision_code is given.',
                        ], 400);
                    }
                    if (Jurisdictions::isKnownSubdivision($countryCode, $subCode)) {
                        jsonExit([
                            'error' => "Subdivision '$countryCode/$subCode' is already registered.",
                            'code'  => 'subdivision_exists',
                        ], 409);
                    }
                    Jurisdictions::addSubdivision($countryCode, $subCode, $subLabel, $iso);
                    $subAdded = true;
                    $changes[] = "added subdivision '$countryCode/$subCode'";
                }

                // If nothing changed (country already existed, no subdivision requested),
                // this is a benign no-op. Still report ok.
                $registered = $countryAdded || $subAdded;

                // Auto-sync: regenerate option files + splice into formfields.json so the
                // profile form picks up the change without a separate manual step.
                $syncReport = null;
                if ($registered) {
                    $syncReport = JurisdictionSync::syncAll();
                }

                appendAuditLog('registerJurisdiction', [
                    'country_code'     => strtolower($countryCode),
                    'country_label'    => $countryAdded ? $countryLabel : null,
                    'subdivision_code' => $subCode !== '' ? strtolower($subCode) : null,
                    'subdivision_label' => $subAdded ? $subLabel : null,
                    'iso_3166_2'       => $subAdded && $iso !== '' ? $iso : null,
                    'country_added'    => $countryAdded,
                    'subdivision_added' => $subAdded,
                ]);

                jsonExit([
                    'ok'             => true,
                    'registered'     => $registered,
                    'changes'        => $changes,
                    'country_added'  => $countryAdded,
                    'subdivision_added' => $subAdded,
                    'sync'           => $syncReport ? [
                        'generated_count' => count($syncReport['generated_files']),
                        'formfields_backup' => basename($syncReport['formfields']['backup']),
                    ] : null,
                ]);
            } catch (\InvalidArgumentException $e) {
                jsonExit(['error' => $e->getMessage(), 'code' => 'invalid_input'], 400);
            } catch (\RuntimeException $e) {
                jsonExit(['error' => $e->getMessage(), 'code' => 'registry_write_failed'], 500);
            }
        }

    case 'syncJurisdictionOptions': {
            // Re-run the registry → option files → formfields.json pipeline.
            // Useful for manual recovery if registry.json was hand-edited or if
            // formfields.json got out of sync. System-layer change.
            requireSystemLegalMaint();
            try {
                $report = JurisdictionSync::syncAll();
                appendAuditLog('syncJurisdictionOptions', [
                    'generated_count'   => count($report['generated_files']),
                    'formfields_backup' => basename($report['formfields']['backup']),
                ]);
                jsonExit([
                    'ok'                => true,
                    'generated_count'   => count($report['generated_files']),
                    'formfields_backup' => basename($report['formfields']['backup']),
                ]);
            } catch (\RuntimeException $e) {
                jsonExit(['error' => $e->getMessage(), 'code' => 'sync_failed'], 500);
            }
        }

        // ── ADMIN DASHBOARD ACTIONS (Phase 1: coverage, sources, audit, cache stats)

    case 'getReviewStatus': {
            requireLegalMaint();
            $today = new DateTimeImmutable('today');
            $rows  = [];
            $reviewLayer = strtolower(trim((string)($params['review_layer'] ?? 'system')));
            $includeSystem = ($reviewLayer !== 'author');
            $includeAuthor = ($reviewLayer === 'author');
            $selectedAuthorUid = isset($params['author_uid']) && is_numeric($params['author_uid'])
                ? (int)$params['author_uid']
                : (int)($_SESSION['uid'] ?? 0);
            if ($selectedAuthorUid <= 0) {
                $selectedAuthorUid = (int)($_SESSION['uid'] ?? 0);
            }
            $selectedAuthorBase = authorBaseForUid($selectedAuthorUid);
            $topicKeys = manifestTopicKeys();
            $topicCount = count($topicKeys);
            foreach (allJurisdictions() as $j) {
                $jKey = $j['key'];
                [$countryLabel, $regionLabel, $titleLabel] = jurisdictionDisplayParts($jKey);
                $sys  = loadRulesJson($jKey, 'system');

                // Include system rows when Sources & Review is in system level.
                foreach ($includeSystem ? ['system' => $sys] : [] as $layer => $rules) {
                    $hasRules = is_array($rules) && !empty($rules);
                    $effectiveLastVerified = $hasRules ? effectiveRulesLastVerified($rules) : '';
                    $due = $rules['next_review_due'] ?? '';
                    if ($hasRules && !$due) {
                        $sourceCount = is_array($rules['sources'] ?? null) ? count($rules['sources']) : 0;
                        if ($effectiveLastVerified !== '' && $sourceCount > 0) {
                            try {
                                $due = computeNextReviewDueDateFromVerification(new DateTimeImmutable($effectiveLastVerified));
                            } catch (\Exception $e) {
                                // Keep due empty if effective last_verified is malformed.
                            }
                        }
                    }
                    $daysUntilDue = null;
                    $status = 'unknown';
                    if ($hasRules && $due) {
                        try {
                            $dueDate      = new DateTimeImmutable($due);
                            $daysUntilDue = (int)$today->diff($dueDate)->format('%r%a');
                            if ($daysUntilDue < 0)         $status = 'overdue';
                            else if ($daysUntilDue <= 30)  $status = 'due_soon';
                            else if ($daysUntilDue <= 90)  $status = 'upcoming';
                            else                            $status = 'current';
                        } catch (\Exception $e) {
                            // leave defaults
                        }
                    }
                    $readiness = jurisdictionReadinessSummary($jKey, $layer, $topicKeys, is_array($rules) ? $rules : [], $effectiveLastVerified, $status);
                    $rows[] = array_merge([
                        'jurisdiction'        => $jKey,
                        'jurisdiction_label'  => $rules['jurisdiction_label'] ?? $j['label'],
                        'country_label'       => $countryLabel,
                        'region_label'        => $regionLabel,
                        'jurisdiction_title'  => $titleLabel,
                        'layer'               => $layer,
                        'version'             => $rules['version'] ?? '',
                        'last_verified'       => $effectiveLastVerified,
                        'next_review_due'     => $due,
                        'days_until_due'      => $daysUntilDue,
                        'status'              => $status,
                        'source_count'        => is_array($rules['sources'] ?? null) ? count($rules['sources']) : 0,
                        'topic_count'         => $topicCount,
                        'author_uid'          => null,
                        'last_health_check_at' => $hasRules ? jurisdictionLastHealthCheckAt($jKey, $layer, $rules) : '',
                    ], $readiness);
                }

                // Optional overlay: only show author rows when explicitly
                // requested and only for jurisdictions with actual overrides.
                if ($includeAuthor && $selectedAuthorBase !== '') {
                    $auth = loadRulesJsonFromBase($jKey, $selectedAuthorBase);
                    if (!empty($auth)) {
                        $effectiveLastVerified = effectiveRulesLastVerified($auth);
                        $due = $auth['next_review_due'] ?? '';
                        if (!$due) {
                            $sourceCount = is_array($auth['sources'] ?? null) ? count($auth['sources']) : 0;
                            if ($effectiveLastVerified !== '' && $sourceCount > 0) {
                                try {
                                    $due = computeNextReviewDueDateFromVerification(new DateTimeImmutable($effectiveLastVerified));
                                } catch (\Exception $e) {
                                    // Keep due empty if effective last_verified is malformed.
                                }
                            }
                        }
                        $daysUntilDue = null;
                        $status = 'unknown';
                        if ($due) {
                            try {
                                $dueDate      = new DateTimeImmutable($due);
                                $daysUntilDue = (int)$today->diff($dueDate)->format('%r%a');
                                if ($daysUntilDue < 0)         $status = 'overdue';
                                else if ($daysUntilDue <= 30)  $status = 'due_soon';
                                else if ($daysUntilDue <= 90)  $status = 'upcoming';
                                else                            $status = 'current';
                            } catch (\Exception $e) {
                                // leave defaults
                            }
                        }
                        $readiness = jurisdictionReadinessSummary($jKey, 'author', $topicKeys, $auth, $effectiveLastVerified, $status);
                        $rows[] = array_merge([
                            'jurisdiction'        => $jKey,
                            'jurisdiction_label'  => $auth['jurisdiction_label'] ?? $j['label'],
                            'country_label'       => $countryLabel,
                            'region_label'        => $regionLabel,
                            'jurisdiction_title'  => $titleLabel,
                            'layer'               => 'author',
                            'version'             => $auth['version'] ?? '',
                            'last_verified'       => $effectiveLastVerified,
                            'next_review_due'     => $due,
                            'days_until_due'      => $daysUntilDue,
                            'status'              => $status,
                            'source_count'        => is_array($auth['sources'] ?? null) ? count($auth['sources']) : 0,
                            'topic_count'         => $topicCount,
                            'author_uid'          => $selectedAuthorUid,
                            'last_health_check_at' => jurisdictionLastHealthCheckAt($jKey, 'author', $auth),
                        ], $readiness);
                    }
                }
            }
            // Sort: jurisdiction-first so country/region ordering remains stable.
            // Defaults (global/default, */default) come before specific jurisdictions.
            // Status is used only as a late tie-breaker.
            $statusRank = ['overdue' => 0, 'due_soon' => 1, 'upcoming' => 2, 'current' => 3, 'unknown' => 4];
            $jurisRank  = function ($k) {
                $parts = explode('/', strtolower((string)$k), 2);
                $country = $parts[0] ?? '';
                $region = $parts[1] ?? '';

                if ($country === 'global' && $region === 'default') return [0, '', 0, ''];
                if ($country === 'us' && $region === 'default') return [1, 'us', 0, ''];
                if ($country === 'us' && $region !== 'default') return [1, 'us', 1, ''];
                if ($region === 'default') return [2, $country, 0, ''];
                return [2, $country, 1, ''];
            };
            usort($rows, function ($a, $b) use ($statusRank, $jurisRank) {
                $ra = $jurisRank($a['jurisdiction']);
                $rb = $jurisRank($b['jurisdiction']);
                for ($i = 0; $i < 4; $i++) {
                    if ($ra[$i] === $rb[$i]) continue;
                    return strcasecmp((string)$ra[$i], (string)$rb[$i]);
                }
                $aTitle = (string)($a['jurisdiction_title'] ?? $a['jurisdiction_label'] ?? $a['jurisdiction'] ?? '');
                $bTitle = (string)($b['jurisdiction_title'] ?? $b['jurisdiction_label'] ?? $b['jurisdiction'] ?? '');
                $titleCmp = strcasecmp($aTitle, $bTitle);
                if ($titleCmp !== 0) return $titleCmp;

                $statusCmp = ($statusRank[$a['status']] ?? 9) <=> ($statusRank[$b['status']] ?? 9);
                if ($statusCmp !== 0) return $statusCmp;

                return strcasecmp((string)($a['layer'] ?? ''), (string)($b['layer'] ?? ''));
            });
            jsonExit([
                'rows' => $rows,
                'as_of' => $today->format('Y-m-d'),
                // Folded into this already-frequent call so restoring discovery state costs no
                // extra round trip. sourceDiscoveryScope/Rejected are small (key lists), so the
                // full value is fine here; the search-results payload can be large (one entry
                // per jurisdiction x topic), so only a small sidecar summary rides along and the
                // full payload is fetched on demand via getAdminPref when actually needed.
                'admin_prefs' => [
                    'sourceDiscoveryScope' => loadAdminPref((int)($_SESSION['uid'] ?? 0), 'sourceDiscoveryScope'),
                    'sourceDiscoveryLastResultMeta' => loadAdminPref((int)($_SESSION['uid'] ?? 0), 'sourceDiscoveryLastResultMeta'),
                    'sourceDiscoveryRejected' => loadAdminPref((int)($_SESSION['uid'] ?? 0), 'sourceDiscoveryRejected'),
                ],
            ]);
        }

    case 'getCoverageMatrix': {
            requireLegalMaint();
            // Build a topic_key × jurisdiction matrix showing Adaptive Topic presence.
            $manifest   = loadManifest();
            $categories = $manifest['topic_categories'] ?? [];
            $topicKeys  = [];
            foreach ($categories as $cat => $catData) {
                foreach (($catData['topic_keys'] ?? []) as $sub => $desc) {
                    $topicKey = $cat . '/' . $sub;
                    $topicKeys[] = ['key' => $topicKey, 'category' => $cat, 'sub' => $sub, 'description' => topicDescriptionWithFallback($topicKey, (string)$desc)];
                }
            }

            $jurisdictions = allJurisdictions();

            $sBase = systemBase() . '/jurisdictions';
            $aBase = authorBase() . '/jurisdictions';

            $matrix = [];
            foreach ($topicKeys as $t) {
                $row = ['topic_key' => $t['key'], 'category' => $t['category'], 'sub' => $t['sub'], 'description' => $t['description'], 'cells' => []];
                foreach ($jurisdictions as $j) {
                    $jKey = $j['key'];
                    $cell = ['tier' => null];
                    foreach (['author' => $aBase, 'system' => $sBase] as $layer => $base) {
                        if ($cell['tier'] !== null) continue;          // first hit wins
                        $f = $base . '/' . $jKey . '/' . $t['category'] . '/' . $t['sub'] . '.md';
                        if (file_exists($f)) {
                            $cell['tier'] = $layer;
                        }
                    }
                    $row['cells'][$jKey] = $cell;
                }
                $matrix[] = $row;
            }
            jsonExit(['jurisdictions' => $jurisdictions, 'matrix' => $matrix]);
        }

    case 'markSourceVerified': {
            requireLegalMaint();
            $jKey  = preg_replace('/[^a-z0-9_\-\/]/', '', $params['jurisdiction'] ?? '');
            $layer = ($params['layer'] ?? 'system') === 'author' ? 'author' : 'system';
            $idx   = (int)($params['source_index'] ?? -1);
            $method = ((string)($params['verification_method'] ?? 'manual') === 'ai') ? 'ai' : 'manual';
            if ($layer === 'system') requireSystemLegalMaint();
            if (!$jKey || $idx < 0) jsonExit(['error' => 'Missing jurisdiction or source_index.'], 400);

            $base = $layer === 'system' ? systemBase() : authorBase();
            $path = $base . '/jurisdictions/' . $jKey . '/rules.json';
            if (!file_exists($path)) jsonExit(['error' => 'rules.json not found.'], 404);

            $existing = json_decode(file_get_contents($path), true) ?? [];
            $sources  = $existing['sources'] ?? [];
            if (!isset($sources[$idx])) jsonExit(['error' => 'Source index out of range.'], 400);

            if (!is_array($sources[$idx])) {
                jsonExit(['error' => 'Source entry must be an object.'], 400);
            }
            $timestamp = date('c');
            $sources[$idx]['last_verified'] = $timestamp;
            $sources[$idx]['last_change_check'] = $timestamp;
            $sources[$idx]['last_verified_method'] = $method;
            // A person confirming the source IS the acceptance step for a detected text
            // change, so this doubles as the way to clear it. Only a manual mark counts:
            // an automated one has read nothing and cannot accept new statutory wording.
            $acceptedChanges = 0;
            if ($method === 'manual') {
                $acceptedChanges = acceptSourceTextChanges($sources[$idx], $jKey, $layer, $timestamp);
            }
            if (shouldAutoSetNextReviewDueOnVerify()) {
                $existing['next_review_due'] = computeNextReviewDueDateFromVerification(new DateTimeImmutable($timestamp));
            }
            $existing['sources'] = $sources;
            saveRulesJson($jKey, $layer, $existing);

            appendAuditLog('markSourceVerified', [
                'jurisdiction' => $jKey,
                'layer'        => $layer,
                'source_index' => $idx,
                'citation'     => $sources[$idx]['citation'] ?? '',
                'verification_method' => $method,
                'text_changes_accepted' => $acceptedChanges,
            ]);
            jsonExit([
                'ok' => true,
                'last_verified' => $sources[$idx]['last_verified'],
                'last_change_check' => $sources[$idx]['last_change_check'] ?? '',
                'last_verified_method' => $sources[$idx]['last_verified_method'] ?? '',
                'text_changes_accepted' => $acceptedChanges,
            ]);
        }

        // Read-only and free: inspects what is already stored, with no page fetches and no AI, so
        // unlike checkSourceLinks below it needs no chunking and returns in one request.
        // Read-only: reopens the report without the settling and merging a real check does.
    case 'sourceIntegrityReport': {
            requireLegalMaint();
            $jKey  = preg_replace('/[^a-z0-9_\-\/]/', '', $params['jurisdiction'] ?? '');
            $layer = ($params['layer'] ?? 'system') === 'author' ? 'author' : 'system';
            if ($layer === 'system') requireSystemLegalMaint();
            if (!$jKey) jsonExit(['error' => 'Missing jurisdiction.'], 400);

            require_once __DIR__ . '/source_integrity.php';
            $last = (array)(loadRulesJson($jKey, $layer)['integrity_last_check'] ?? []);
            jsonExit(array_merge([
                'ok' => true,
                'jurisdiction' => $jKey,
                'checked_at' => (string)($last['checked_at'] ?? ''),
                'reopened' => true,
                'search_passes' => count(discoveryRegimePasses($jKey)),
            ], sourceIntegrityGroupedReport($jKey, $layer)));
        }

    case 'sourceIntegrityCheck': {
            requireLegalMaint();
            $jKey  = preg_replace('/[^a-z0-9_\-\/]/', '', $params['jurisdiction'] ?? '');
            $layer = ($params['layer'] ?? 'system') === 'author' ? 'author' : 'system';
            if ($layer === 'system') requireSystemLegalMaint();
            if (!$jKey) jsonExit(['error' => 'Missing jurisdiction.'], 400);
            requireJurisdictionRunLock($jKey, $layer);

            require_once __DIR__ . '/source_integrity.php';
            // Act rules first: a corrected rule is what lets the restore below bring sources back.
            require_once __DIR__ . '/regime_registry.php';
            $actRules = regimeRepairMatchRules($jKey, $layer, true);
            $actRestored = sourceIntegrityRestoreActMatched($jKey, $layer, true);
            if ($actRules['changes'] || $actRestored['restored'] || $actRestored['folded']) {
                appendAuditLog('sourceIntegrityActRules', [
                    'jurisdiction' => $jKey,
                    'rule_changes' => $actRules['changes'],
                    'restored' => array_column($actRestored['restored'], 'citation'),
                    'folded' => array_column($actRestored['folded'], 'citation'),
                ]);
            }
            // Settled before reporting, so the report never lists a defect that no action can
            // clear. Free and deterministic, and it restores as well as rejects.
            $settled = sourceIntegritySettleExhaustedSources($jKey, $layer, true);
            if ($settled['rejected'] || $settled['restored']) {
                appendAuditLog('sourceIntegrityAutoSettle', [
                    'jurisdiction' => $jKey,
                    'rejected' => array_column($settled['rejected'], 'citation'),
                    'restored' => array_column($settled['restored'], 'citation'),
                ]);
            }
            $purged = sourceSplitPurgeReplacedOriginals($jKey, $layer, true);
            // A disputed link whose source has another link showing the text is removed first (the gentler fix), then a
            // disputed source whose every section and topic another source already holds is set aside.
            $droppedLinks = sourceIntegrityDropDisputedLinks($jKey, $layer, true);
            $redundant = sourceIntegrityRejectRedundantDisputes($jKey, $layer, true);
            if ($redundant) {
                appendAuditLog('sourceRedundantDisputeRejected', ['jurisdiction' => $jKey, 'layer' => $layer, 'rejected' => $redundant]);
            }
            $superseded = sourceIntegrityPurgeSupersededRepairs($jKey, $layer, true);
            if ($superseded) {
                appendAuditLog('sourceSupersededRepairsPurged', ['jurisdiction' => $jKey, 'layer' => $layer, 'deleted' => array_column($superseded, 'citation')]);
                $purged = array_merge($purged, $superseded);
            }
            $retiredTopics = retireUnsupportedTopicFiles($jKey, $layer, true);
            // The same section on the same page, recorded more than once (us/va § 55.1-1819 three times
            // from a bulk import). Subsections and rejected sources are already kept apart.
            $merged = ['groups_merged' => 0, 'records_removed' => 0];
            if (!empty(sourceDuplicateConsolidationPlan($jKey, $layer)['duplicate_groups'])) {
                $merged = applySourceDuplicateConsolidation($jKey, $layer);
                if (!empty($merged['ok']) && !empty($merged['records_removed'])) {
                    appendAuditLog('sourceDuplicatesAutoMerged', ['jurisdiction' => $jKey, 'layer' => $layer, 'groups' => (int)$merged['groups_merged'], 'removed' => (int)$merged['records_removed']]);
                }
            }
            $report = sourceIntegrityGroupedReport($jKey, $layer);
            // Kept with the rules so the status line can still say when it last ran, and how, after a reload.
            $checkedRules = loadRulesJson($jKey, $layer);
            if ($checkedRules) {
                $checkedRules['integrity_last_check'] = [
                    'checked_at' => date('c'),
                    'healthy' => ((int)($report['counts']['blocking'] ?? 0) + (int)($report['counts']['review'] ?? 0)) === 0,
                ];
                saveRulesJson($jKey, $layer, $checkedRules);
            }

            jsonExit(array_merge([
                'ok' => true,
                'jurisdiction' => $jKey,
                'checked_at' => date('c'),
                // Automatic must not mean invisible: the operator is told what was set aside
                // and what came back, with the citations, not left to notice a changed count.
                'auto_rejected' => $settled['rejected'],
                'auto_redundant' => $redundant,
                'auto_links_dropped' => $droppedLinks,
                'auto_restored' => $settled['restored'],
                'auto_purged' => $purged,
                'auto_retired_topics' => $retiredTopics,
                'auto_merged' => (int)($merged['records_removed'] ?? 0),
                'auto_act_rule_changes' => $actRules['changes'],
                'act_rules_unresolved' => $actRules['unresolved'],
                'auto_act_restored' => $actRestored['restored'],
                'auto_act_folded' => $actRestored['folded'],
                // A repair searches once per governing act, so this is what turns a count of
                // subjects into the number of searches the operator is about to pay for.
                'search_passes' => count(discoveryRegimePasses($jKey)),
            ], $report));
        }

        // Confirms a state's governing acts without a person having to know what that means.
        //
        // The free half runs first and often finishes the job: confirmation is decided by
        // re-reading the passage recorded for each act on its official page, which costs
        // nothing. Only when nothing has been recorded yet does the paid half run, and only
        // when the caller asked for it.
        //
        // The search half runs the bootstrap utility as a command rather than reimplementing
        // it: that utility is the tested path for spending money on this question, and it
        // writes its own results, so a request that dies mid-search still keeps what was found.
        // A state's recorded acts, as stored: no page is read, so it is cheap enough to refresh after every decision.
    case 'getActsSummary': {
            requireLegalMaint();
            requireSystemLegalMaint();
            $jKey = preg_replace('/[^a-z0-9_\-\/]/', '', $params['jurisdiction'] ?? '');
            if (!$jKey) jsonExit(['error' => 'Missing jurisdiction.'], 400);
            require_once __DIR__ . '/regime_registry.php';
            jsonExit(['ok' => true, 'jurisdiction' => $jKey] + regimeActsSummary($jKey));
        }

        // Re-reads one act's recorded passage on its official page (free, no AI), so a person looking at the act
        // sees whether it holds up today.
    case 'checkActEvidence': {
            requireLegalMaint();
            requireSystemLegalMaint();
            $jKey = preg_replace('/[^a-z0-9_\-\/]/', '', $params['jurisdiction'] ?? '');
            $actKey = preg_replace('/[^a-z0-9_\-]/', '', (string)($params['act_key'] ?? ''));
            if (!$jKey || $actKey === '') jsonExit(['error' => 'Missing jurisdiction or act.'], 400);
            require_once __DIR__ . '/regime_registry.php';
            $entry = (array)(loadRegimeRegistry()[$jKey] ?? []);
            $only = ['regimes' => [], 'overlays' => []];
            foreach (['regimes', 'overlays'] as $bucket) {
                foreach ((array)($entry[$bucket] ?? []) as $node) {
                    if (is_array($node) && (string)($node['key'] ?? '') === $actKey) $only[$bucket][] = $node;
                }
            }
            if (!$only['regimes'] && !$only['overlays']) jsonExit(['error' => 'That act is no longer recorded for this state.'], 404);
            if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
            $claim = (array)(regimeAutoRatifyAssessment($jKey, $only)['claims'][$actKey] ?? []);
            jsonExit([
                'ok' => true,
                'status' => (string)($claim['status'] ?? ''),
                'plain' => array_values((array)($claim['plain'] ?? [])),
                'checked_at' => date('c'),
            ]);
        }

        // A person's decision about a state's acts. Never overridden by the automatic checks.
    case 'reviewActsDecision': {
            requireLegalMaint();
            requireSystemLegalMaint();
            $jKey = preg_replace('/[^a-z0-9_\-\/]/', '', $params['jurisdiction'] ?? '');
            $decision = (string)($params['decision'] ?? '');
            if (!$jKey || !in_array($decision, ['accept', 'confirm_act', 'withdraw_act', 'remove_act', 'add_act', 'set_text_pages'], true)) jsonExit(['error' => 'Missing jurisdiction or decision.'], 400);
            require_once __DIR__ . '/regime_registry.php';

            if ($decision === 'set_text_pages') {
                require_once __DIR__ . '/document_ingest.php';
                $actKey = preg_replace('/[^a-z0-9_\-]/', '', (string)($params['act_key'] ?? ''));
                $parsed = regimeParseTextPages((string)($params['text_pages'] ?? ''));
                if ($actKey === '' || empty($parsed['ok'])) jsonExit(['error' => $actKey === '' ? 'Missing act.' : $parsed['message']], 422);
                foreach ($parsed['urls'] as $pageUrl) {
                    if (!documentIngestUrlAllowed($pageUrl)) jsonExit(['error' => '"' . mb_substr($pageUrl, 0, 80) . '" is not a public web page this site can read.'], 422);
                }
                $who = 'person:' . (int)($_SESSION['uid'] ?? 0);
                $saved = regimeSetTextPages($jKey, $actKey, $parsed['urls'], $who);
                if (empty($saved['ok'])) jsonExit(['error' => $saved['message']], 422);
                appendAuditLog('regimeTextPagesSetByPerson', ['jurisdiction' => $jKey, 'act' => $actKey, 'by' => $who, 'pages' => $parsed['urls']]);
                jsonExit($saved);
            }
            if ($decision === 'add_act') {
                $who = 'person:' . (int)($_SESSION['uid'] ?? 0);
                $added = regimeAddAct($jKey, [
                    'label' => (string)($params['label'] ?? ''),
                    'citation' => (string)($params['citation'] ?? ''),
                    'applies_when' => (string)($params['applies_when'] ?? ''),
                    'overlay' => !empty($params['overlay']),
                    'prefixes' => (string)($params['prefixes'] ?? ''),
                ], $who);
                if (empty($added['ok'])) jsonExit(['error' => $added['message']], 422);
                appendAuditLog('regimeActAddedByPerson', ['jurisdiction' => $jKey, 'by' => $who, 'label' => trim((string)($params['label'] ?? '')), 'citation' => trim((string)($params['citation'] ?? ''))]);
                jsonExit($added);
            }

            if (in_array($decision, ['confirm_act', 'withdraw_act', 'accept'], true)) {
                $who = 'person:' . (int)($_SESSION['uid'] ?? 0);
                $withdraw = $decision === 'withdraw_act';
                if ($decision === 'accept') {
                    // Every act the page checks have not already settled; the others need nothing from a person.
                    $claims = (array)(regimeRatifyFromEvidence($jKey, true)['claims'] ?? []);
                    $actKeys = array_keys(array_filter($claims, static fn($c): bool => !in_array((string)($c['status'] ?? ''), ['confirmed', 'person_confirmed'], true)));
                    if (!$claims) jsonExit(['error' => 'No acts are recorded for this state, so there is nothing to confirm. Add an act first.'], 409);
                    if (!$actKeys) jsonExit(['ok' => true, 'message' => 'Every act is already confirmed.']);
                } else {
                    $actKey = preg_replace('/[^a-z0-9_\-]/', '', (string)($params['act_key'] ?? ''));
                    if ($actKey === '') jsonExit(['error' => 'Missing act.'], 400);
                    $actKeys = [$actKey];
                }
                $saved = regimeSaveActConfirmation($jKey, $actKeys, $who, $withdraw);
                if (empty($saved['ok'])) jsonExit(['error' => $saved['message']], 409);
                appendAuditLog($withdraw ? 'regimeActConfirmationWithdrawn' : 'regimeActsConfirmedByPerson', ['jurisdiction' => $jKey, 'acts' => $actKeys, 'by' => $who]);
                // Free: re-checks the state, which is confirmed once every act is.
                regimeRatifyFromEvidence($jKey, true);
                $stateConfirmed = !empty(loadRegimeRegistry()[$jKey]['verified']);
                $count = (int)$saved['changed'];
                jsonExit([
                    'ok' => true,
                    'confirmed' => $stateConfirmed,
                    'message' => ($withdraw ? 'Your confirmation was withdrawn.' : ($count === 1 ? 'Confirmed.' : 'Confirmed ' . $count . ' acts.'))
                        . ($stateConfirmed ? ' This state\'s governing acts are all confirmed.' : ' This state\'s governing acts are not all confirmed yet.'),
                ]);
            }

            $path = regimeRegistryPath();
            $document = json_decode((string)file_get_contents($path), true);
            if (!is_array($document['jurisdictions'][$jKey] ?? null)) jsonExit(['error' => 'No governing acts are recorded for this state.'], 404);
            $who = 'person:' . (int)($_SESSION['uid'] ?? 0);

            $actKey = preg_replace('/[^a-z0-9_\-]/', '', (string)($params['act_key'] ?? ''));
            if ($actKey === '') jsonExit(['error' => 'Missing act.'], 400);
            // Worked out before the act is removed: afterwards the citations no longer match it.
            $onlyThisAct = actsReviewSourcesByAct($jKey)[$actKey]['only_indexes'] ?? [];

            $removed = null;
            foreach (['regimes', 'overlays'] as $bucket) {
                foreach ((array)($document['jurisdictions'][$jKey][$bucket] ?? []) as $i => $node) {
                    if ((string)($node['key'] ?? '') !== $actKey) continue;
                    $removed = $node + ['removed_from' => $bucket, 'removed_by' => $who, 'removed_on' => date('c')];
                    array_splice($document['jurisdictions'][$jKey][$bucket], $i, 1);
                    break 2;
                }
            }
            if ($removed === null) jsonExit(['error' => 'That act is no longer recorded for this state.'], 404);
            // Kept, not discarded, so the decision can be reviewed or undone by hand.
            $document['jurisdictions'][$jKey]['removed_acts'][] = $removed;
            file_put_contents($path, json_encode($document, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

            $setAside = [];
            if (!empty($params['set_aside_sources']) && $onlyThisAct) {
                $rules = loadRulesJson($jKey, 'system');
                foreach ($onlyThisAct as $idx) {
                    if (!is_array($rules['sources'][$idx] ?? null) || (string)($rules['sources'][$idx]['admission_status'] ?? '') === 'rejected') continue;
                    $rules['sources'][$idx]['admission_status'] = 'rejected';
                    $rules['sources'][$idx]['admission_rejected_at'] = date('c');
                    $rules['sources'][$idx]['admission_rejected_by'] = 'person_act_removed';
                    $rules['sources'][$idx]['admission_rejected_reason'] = 'A person decided that the ' . (string)($removed['label'] ?? $actKey)
                        . ' does not apply to associations in this state, and this source cites only that act. Nothing was deleted; it can be restored.';
                    $setAside[] = (string)($rules['sources'][$idx]['citation'] ?? '');
                }
                if ($setAside) saveRulesJson($jKey, 'system', $rules);
            }
            appendAuditLog('regimeActRemovedByPerson', ['jurisdiction' => $jKey, 'act' => $actKey, 'by' => $who, 'sources_set_aside' => $setAside]);
            // The removed act may have been the only thing holding the rest back, so they are re-checked now (free).
            $ratify = regimeRatifyFromEvidence($jKey, true);
            $nowConfirmed = ($ratify['outcome'] ?? '') === 'promoted';
            jsonExit([
                'ok' => true,
                'set_aside' => $setAside,
                'confirmed' => $nowConfirmed,
                'message' => 'Removed the ' . (string)($removed['label'] ?? $actKey) . ' from this state\'s acts.'
                    . ($setAside ? ' ' . count($setAside) . ' source(s) citing only that act were set aside; they stay on file and can be restored.' : '')
                    . ($nowConfirmed ? ' Every remaining act checks out against its official page, so this state\'s governing acts are now confirmed.' : ''),
            ]);
        }

    case 'confirmJurisdictionActs': {
            requireLegalMaint();
            requireSystemLegalMaint();
            $jKey = preg_replace('/[^a-z0-9_\-\/]/', '', $params['jurisdiction'] ?? '');
            if (!$jKey) jsonExit(['error' => 'Missing jurisdiction.'], 400);
            requireJurisdictionRunLock($jKey, 'system');
            $allowSearch = !empty($params['search']);
            // Automatic runs (from the health check) never repeat the general search once it has run.
            $automatic = !empty($params['auto']);
            $progressId = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string)($params['progress_id'] ?? ''));

            require_once __DIR__ . '/regime_registry.php';

            $result = regimeRatifyFromEvidence($jKey, true);
            $searched = false;
            $searchLog = '';

            // 'unknown_jurisdiction' belongs here as much as 'blocked'. A state with no acts
            // on file is the case that most obviously needs the search, and gating on 'blocked'
            // alone made the button unreachable for it: us/ar was clicked twice on 2026-09-17
            // and logged searched=false both times, because ratification cannot confirm acts
            // that were never declared.
            if (in_array($result['outcome'], ['blocked', 'unknown_jurisdiction'], true) && $allowSearch) {
                // Matches the interactive source search's own pattern: without this, the
                // session lock held for the whole (multi-minute) shell_exec below would make
                // the browser's own progress-poll requests queue behind this one instead of
                // running concurrently, defeating the point of polling.
                if ($progressId !== '' && session_status() === PHP_SESSION_ACTIVE) {
                    session_write_close();
                }

                // A declared act the bootstrap would never ask about gets its own search first.
                require_once __DIR__ . '/regime_evidence_search.php';
                $bootstrapRanBefore = !empty(loadRegimeRegistry()[$jKey]['bootstrap']['generated_on'] ?? '');
                $targeted = ['searched' => 0, 'log' => []];
                if ($result['outcome'] === 'blocked' && regimeEvidenceSearchOwed((array)(loadRegimeRegistry()[$jKey] ?? []))) {
                    global $ai_discovery_model;
                    $evidenceClient = makeConfiguredAiClient($ai_discovery_model ?? null, (int)sourceDiscoveryPolicy()['web_search_timeout_secs']);
                    if ($evidenceClient->isConfigured()) {
                        $targeted = regimeSearchMissingEvidence($evidenceClient, $jKey, true, static function (string $activity) use ($progressId): void {
                            if ($progressId !== '') saveSourceDiscoveryProgress($progressId, ['status' => 'running', 'activity' => $activity]);
                        });
                        $searched = $targeted['searched'] > 0;
                        $searchLog = implode("\n", $targeted['log']);
                        $result = regimeRatifyFromEvidence($jKey, true);
                    }
                }

                // The general search only when the targeted one has not settled it, and not again
                // in the same click once it has already run for this state.
                $stillBlocked = in_array($result['outcome'], ['blocked', 'unknown_jurisdiction'], true);
                if ($stillBlocked && !($targeted['searched'] > 0 && $bootstrapRanBefore) && !($automatic && $bootstrapRanBefore) && !\HOAKit\AI\AiSpendLedger::exhausted()) {
                    $spendScope = \HOAKit\AI\AiSpendLedger::currentScope();
                    $command = escapeshellarg((string)PHP_CLI_BIN)
                        . ' ' . escapeshellarg(__DIR__ . '/bootstrap_jurisdiction_regimes.php')
                        . ' ' . escapeshellarg('--jurisdiction=' . $jKey)
                        . ' --apply'
                        . ($progressId !== '' ? ' ' . escapeshellarg('--progress-id=' . $progressId) . ' ' . escapeshellarg('--uid=' . (int)($_SESSION['uid'] ?? 0)) : '')
                        // Its AI calls are this run's: without the scope they were spent outside the run's limit (2026-10-14).
                        . ($spendScope !== '' ? ' ' . escapeshellarg('--spend-scope=' . $spendScope) : '')
                        . ' 2>&1';
                    $searchLog = trim($searchLog . "\n\n" . (string)@shell_exec($command));
                    $searched = true;
                    $result = regimeRatifyFromEvidence($jKey, true);
                }
            }

            $confirmed = !empty(loadRegimeRegistry()[$jKey]['verified']);

            if ($confirmed) {
                $message = 'The acts governing this state are confirmed. Every recorded passage was found on the official page it cites'
                    . ($searched ? ', after searching official sources for the missing ones.' : '.');
            } elseif (in_array($result['outcome'], ['blocked', 'unknown_jurisdiction'], true) && !$allowSearch) {
                // The panel this renders into already states when the last search ran and that
                // repeating it is unlikely to help, so saying it again here produced the same
                // sentence twice on one screen. The cost warning is NOT duplicated: the panel
                // says nothing at all when no search has run yet, which is exactly when an
                // operator needs telling that the next button spends money.
                $lastSearch = (string)(loadRegimeRegistry()[$jKey]['bootstrap']['generated_on'] ?? '');
                $owedActs = array_map(static fn(array $o): string => (string)($o['node']['label'] ?? $o['node']['key'] ?? ''), regimeEvidenceSearchOwed((array)(loadRegimeRegistry()[$jKey] ?? [])));
                $message = ($result['outcome'] === 'unknown_jurisdiction'
                    ? 'No governing acts are recorded for this state yet, so there is nothing to confirm.'
                    : 'The acts could not be confirmed from the proof already on file.')
                    . ($owedActs
                        ? ' No search has yet looked for where the ' . implode(' and the ', $owedActs) . ' says what it governs. Searching official sources for it is the next step, and it uses paid searches.'
                        : ($lastSearch === ''
                            ? ' Searching official sources for the missing proof is the next step, and it uses paid searches.'
                            : ''));
            } else {
                // Says "scope passages for the acts" rather than a bare passage count: the
                // count sits directly above the source-problem groups, and a bare number there
                // was read as meaning those groups had been dealt with. This step only ever
                // concerns which acts govern the state - it repairs no sources.
                $message = ($searched
                    ? 'Automated search checked the scope passages for this state\'s governing acts ('
                    . (int)$result['evidence_checked'] . ' checked) and still could not confirm which acts govern associations here.'
                    : 'The proof already on file does not confirm which acts govern associations here ('
                    . (int)$result['evidence_checked'] . ' scope passage(s) checked).')
                    . ' This step only identifies the acts - it has not repaired any of the source problems listed below.'
                    . ' See what the search found below for which acts are still unproven.'
                    . ' Because the acts cannot be told apart, repair-by-search stays unavailable for this state\'s sources.';
            }

            appendAuditLog('confirmJurisdictionActs', [
                'jurisdiction' => $jKey,
                'outcome' => (string)$result['outcome'],
                'confirmed' => $confirmed,
                'searched' => $searched,
            ]);

            jsonExit([
                'ok' => true,
                'jurisdiction' => $jKey,
                'confirmed' => $confirmed,
                'outcome' => (string)$result['outcome'],
                'searched' => $searched,
                'message' => $message,
                'reasons' => array_values(array_unique((array)$result['blockers_plain'])),
                'evidence_checked' => (int)$result['evidence_checked'],
                'search_log' => $searched ? mb_substr(trim($searchLog), -4000) : '',
            ]);
        }

        // Repairs ONE subject per request so the caller can show progress and so a long run cannot
        // exceed the request limit. Spends money: one search per governing act.
        // Free counterpart to sourceIntegrityRepair: rebuilds contents-page links from the
        // citation using known per-site URL patterns. No AI, no network, no spend.
    case 'sourceIntegrityFixContentsLinks': {
            requireLegalMaint();
            $jKey  = preg_replace('/[^a-z0-9_\-\/]/', '', $params['jurisdiction'] ?? '');
            $layer = ($params['layer'] ?? 'system') === 'author' ? 'author' : 'system';
            if ($layer === 'system') requireSystemLegalMaint();
            if (!$jKey) jsonExit(['error' => 'Missing jurisdiction.'], 400);
            requireJurisdictionRunLock($jKey, $layer);

            require_once __DIR__ . '/source_integrity.php';
            $contents = sourceIntegrityRebuildContentsPageLinks($jKey, $layer);
            $alternates = sourceIntegrityRebuildFailedAlternateLinks($jKey, $layer);
            $result = [
                'fixed' => array_merge($contents['fixed'], $alternates['fixed']),
                'unfixable' => (int)$contents['unfixable'] + (int)$alternates['unfixable'],
            ];

            // Screened here rather than left for the operator: a rebuilt link is only a proposal
            // until its page is shown to display the cited section.
            $screened = ['ok' => 0, 'failed' => 0];
            if ($result['fixed']) {
                if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
                $rules = loadRulesJson($jKey, $layer);
                $sources = is_array($rules['sources'] ?? null) ? $rules['sources'] : [];
                $timeout = max(5, (int)(sourceDiscoveryPolicy()['request_timeout_secs'] ?? 15));
                $checkedAt = date('c');
                foreach (array_unique(array_column($result['fixed'], 'index')) as $idx) {
                    if (!is_array($sources[$idx] ?? null)) continue;
                    $verdict = screenSourceLink($sources[$idx], $timeout);
                    applySourceLinkVerdict($sources[$idx], $verdict, $checkedAt, $jKey, $layer);
                    $screened[$verdict['status'] === 'ok' ? 'ok' : 'failed']++;
                }
                $rules['sources'] = $sources;
                saveRulesJson($jKey, $layer, $rules);
            }

            appendAuditLog('sourceIntegrityFixContentsLinks', [
                'jurisdiction' => $jKey,
                'layer' => $layer,
                'fixed' => count($result['fixed']),
                'unfixable' => (int)$result['unfixable'],
                'screened' => $screened,
            ]);

            $fixedCount = count($result['fixed']);
            jsonExit([
                'ok' => true,
                'jurisdiction' => $jKey,
                'fixed' => $result['fixed'],
                'unfixable' => (int)$result['unfixable'],
                'screened' => $screened,
                'message' => $fixedCount
                    ? ($fixedCount . ' source(s) now link to the official page of each cited section, and their pages were screened: '
                        . $screened['ok'] . ' confirmed' . ($screened['failed'] ? ', ' . $screened['failed'] . ' still failing' : '') . '.'
                        . ((int)$result['unfixable'] > 0 ? ' ' . (int)$result['unfixable'] . ' could not be rebuilt automatically: no link pattern is on record for every section they cite.' : ''))
                    : 'No links could be rebuilt automatically: no link pattern is on record for these sites. They need a fresh search instead.',
            ]);
        }

    case 'sourceIntegrityRepair': {
            requireLegalMaint();
            $jKey  = preg_replace('/[^a-z0-9_\-\/]/', '', $params['jurisdiction'] ?? '');
            $layer = ($params['layer'] ?? 'system') === 'author' ? 'author' : 'system';
            if ($layer === 'system') requireSystemLegalMaint();
            $topicKey = trim((string)($params['topic_key'] ?? ''));
            if (!$jKey || $topicKey === '') jsonExit(['error' => 'Missing jurisdiction or subject.'], 400);
            requireJurisdictionRunLock($jKey, $layer);

            require_once __DIR__ . '/source_integrity.php';

            $policy = sourceDiscoveryPolicy();
            $client = makeConfiguredAiClient('', (int)$policy['web_search_timeout_secs']);
            $result = sourceIntegrityRepairTopic($client, $jKey, $layer, $topicKey, true);

            appendAuditLog('sourceIntegrityRepair', [
                'jurisdiction' => $jKey,
                'layer' => $layer,
                'topic_key' => $topicKey,
                'repaired' => (bool)$result['repaired'],
                'added' => $result['added'],
                'rejected' => $result['rejected'] ?? [],
            ]);

            jsonExit([
                'ok' => true,
                'jurisdiction' => $jKey,
                'topic_key' => $topicKey,
                'repaired' => (bool)$result['repaired'],
                'added' => $result['added'],
                'rejected' => $result['rejected'] ?? [],
                'detail' => (string)$result['detail'],
            ]);
        }

        // One source per request: each split is a handful of page fetches and small AI checks,
        // and a whole state in one request would risk timing out with nothing recorded.
    case 'sourceSplitBundled': {
            requireLegalMaint();
            $jKey  = preg_replace('/[^a-z0-9_\-\/]/', '', $params['jurisdiction'] ?? '');
            $layer = ($params['layer'] ?? 'system') === 'author' ? 'author' : 'system';
            if ($layer === 'system') requireSystemLegalMaint();
            $index = is_numeric($params['source_index'] ?? null) ? (int)$params['source_index'] : -1;
            if (!$jKey || $index < 0) jsonExit(['error' => 'Missing jurisdiction or source.'], 400);
            requireJurisdictionRunLock($jKey, $layer);

            require_once __DIR__ . '/source_split.php';
            $client = makeConfiguredAiClient('', (int)(sourceDiscoveryPolicy()['request_timeout_secs'] ?? 15));
            $result = sourceSplitBundledSource($client, $jKey, $layer, $index, true);

            jsonExit(['ok' => true, 'jurisdiction' => $jKey, 'source_index' => $index] + $result);
        }

        // Free: documents already on file that could be read whole (a PDF, or a page several sources share).
    case 'sourceReadDocumentCandidates': {
            requireLegalMaint();
            $jKey  = preg_replace('/[^a-z0-9_\-\/]/', '', $params['jurisdiction'] ?? '');
            $layer = ($params['layer'] ?? 'system') === 'author' ? 'author' : 'system';
            if ($layer === 'system') requireSystemLegalMaint();
            if (!$jKey) jsonExit(['error' => 'Missing jurisdiction.'], 400);
            require_once __DIR__ . '/document_ingest.php';
            jsonExit(['ok' => true, 'jurisdiction' => $jKey, 'candidates' => documentIngestCandidates($jKey, $layer)]);
        }

        // Paid: one AI reading per section of the document, plus a confirmation per subject it names.
    case 'sourceReadDocument': {
            requireLegalMaint();
            $jKey  = preg_replace('/[^a-z0-9_\-\/]/', '', $params['jurisdiction'] ?? '');
            $layer = ($params['layer'] ?? 'system') === 'author' ? 'author' : 'system';
            if ($layer === 'system') requireSystemLegalMaint();
            $url = trim((string)($params['url'] ?? ''));
            if (!$jKey || $url === '') jsonExit(['error' => 'Missing jurisdiction or document address.'], 400);
            require_once __DIR__ . '/document_ingest.php';
            $onFile = in_array($url, array_column(documentIngestCandidates($jKey, $layer), 'url'), true);
            if (!$onFile && !documentIngestUrlAllowed($url)) jsonExit(['error' => 'That address cannot be read. Use a public http or https address.'], 400);
            requireJurisdictionRunLock($jKey, $layer);
            if (session_status() === PHP_SESSION_ACTIVE) session_write_close();

            $progressId = (string)($params['progress_id'] ?? '');
            $client = makeConfiguredAiClient('', (int)(sourceDiscoveryPolicy()['request_timeout_secs'] ?? 15));
            $report = documentIngestRead($client, $jKey, $layer, $url, true, !empty($params['all_topics']), static function (string $activity, int $done, int $total) use ($progressId, $jKey): void {
                if ($progressId === '') return;
                saveSourceDiscoveryProgress($progressId, ['status' => 'running', 'jurisdiction' => $jKey, 'topic_key' => 'document', 'processed' => $done, 'total' => $total, 'activity' => $activity]);
            });
            appendAuditLog('sourceReadDocument', ['jurisdiction' => $jKey, 'layer' => $layer, 'url' => $url, 'admitted' => count($report['admitted']), 'sections_read' => $report['sections_read']]);
            jsonExit(['ok' => !empty($report['ok']), 'jurisdiction' => $jKey] + $report);
        }

        // Free unless $params['search'] is set: moves sources on a secondary site to the state's own page where one proves out.
        // A readable copy beside the official link for each source whose own pages the app cannot read (source_mirror.php).
        // Free: the copy's address is built from the state's proven copies, and only checked, never searched for.
    case 'addReadableCopies': {
            requireLegalMaint();
            $jKey  = preg_replace('/[^a-z0-9_\-\/]/', '', $params['jurisdiction'] ?? '');
            $layer = ($params['layer'] ?? 'system') === 'author' ? 'author' : 'system';
            if ($layer === 'system') requireSystemLegalMaint();
            if (!$jKey) jsonExit(['error' => 'Missing jurisdiction.'], 400);
            require_once __DIR__ . '/source_mirror.php';
            requireJurisdictionRunLock($jKey, $layer);
            if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
            jsonExit(['ok' => true, 'jurisdiction' => $jKey] + readableCopyAdd($jKey, $layer, true));
        }

    case 'upgradeToOfficial': {
            requireLegalMaint();
            $jKey  = preg_replace('/[^a-z0-9_\-\/]/', '', $params['jurisdiction'] ?? '');
            $layer = ($params['layer'] ?? 'system') === 'author' ? 'author' : 'system';
            if ($layer === 'system') requireSystemLegalMaint();
            if (!$jKey) jsonExit(['error' => 'Missing jurisdiction.'], 400);
            require_once __DIR__ . '/official_upgrade.php';
            requireJurisdictionRunLock($jKey, $layer);
            if (session_status() === PHP_SESSION_ACTIVE) session_write_close();

            $search = !empty($params['search']);
            // The health check searches only for sources whose main page the AI reader disputes, so a person is not asked.
            $searchDisputed = !$search && !empty($params['search_disputed']);
            $client = ($search || $searchDisputed) ? makeConfiguredAiClient('', (int)(sourceDiscoveryPolicy()['request_timeout_secs'] ?? 15)) : null;
            $report = officialUpgradeJurisdiction($client, $jKey, $layer, true, ($search || $searchDisputed) ? OFFICIAL_UPGRADE_PROBES_PER_RUN : 0, null, $searchDisputed);
            jsonExit(['ok' => true, 'jurisdiction' => $jKey] + $report);
        }

        // One small AI comparison per open law change, each pair of readings judged once.
    case 'sourceReviewTextChanges': {
            requireLegalMaint();
            $jKey  = preg_replace('/[^a-z0-9_\-\/]/', '', $params['jurisdiction'] ?? '');
            $layer = ($params['layer'] ?? 'system') === 'author' ? 'author' : 'system';
            if ($layer === 'system') requireSystemLegalMaint();
            if (!$jKey) jsonExit(['error' => 'Missing jurisdiction.'], 400);
            requireJurisdictionRunLock($jKey, $layer);
            if (session_status() === PHP_SESSION_ACTIVE) session_write_close();

            $client = makeConfiguredAiClient('', (int)(sourceDiscoveryPolicy()['request_timeout_secs'] ?? 15));
            $result = sourceReviewTextChanges($client, $jKey, $layer);
            appendAuditLog('sourceReviewTextChanges', ['jurisdiction' => $jKey, 'layer' => $layer] + array_diff_key($result, ['items' => true]));
            jsonExit(['ok' => true, 'jurisdiction' => $jKey] + $result);
        }

        // Free, read-only: reports whatever the three per-source checks have already
        // recorded, and runs none of them. Feeds the Health column on the Review Status
        // table, which is a passive snapshot, not a check in itself.
        // The batch runner's outcome for one state, kept on the server so a skipped step can be explained after the page is gone.
    case 'recordEstateStateOutcome': {
            requireLegalMaint();
            $jKey = preg_replace('/[^a-z0-9_\-\/]/', '', (string)($params['jurisdiction'] ?? ''));
            if ($jKey === '') jsonExit(['error' => 'Missing jurisdiction.'], 400);
            $outcome = array_slice(array_map(static fn($p): string => mb_substr((string)$p, 0, 300), (array)($params['parts'] ?? [])), 0, 20);
            $checks = array_intersect_key((array)($params['checks'] ?? []), array_flip(['integrity', 'links', 'relevance', 'autoFixes', 'searchMissing', 'searchFillActs', 'generateTopics', 'topicsFresh', 'topicsOnlyMissing', 'acceptDrafts', 'writeAccepted', 'acceptMinConf', 'acceptMaxDelta']));
            appendAuditLog('estateRunState', [
                'jurisdiction' => $jKey,
                'origin' => mb_substr((string)($params['origin'] ?? ''), 0, 80),
                'checks' => array_map(static fn($v) => is_numeric($v) ? $v + 0 : (bool)$v, $checks),
                'outcome' => $outcome,
            ]);
            jsonExit(['ok' => true]);
        }

        // Automatic follow-up (admin page, _autoFollowUp()): which states it may run now, claimed under one lock so two
        // open pages never run a state together, and recorded when a state finishes so the same step for the same reasons
        // is not run again by any page or admin.
    case 'claimAutoFollowUp':
    case 'recordAutoFollowUp': {
            requireLegalMaint();
            requireSystemLegalMaint();
            $candidates = [];
            if ($action === 'claimAutoFollowUp') {
                foreach ((array)($params['candidates'] ?? []) as $jKey => $reason) {
                    $jKey = preg_replace('/[^a-z0-9_\-\/]/', '', (string)$jKey);
                    if ($jKey !== '') $candidates[$jKey] = mb_substr((string)$reason, 0, 2000);
                }
            } else {
                $jKey = preg_replace('/[^a-z0-9_\-\/]/', '', (string)($params['jurisdiction'] ?? ''));
                if ($jKey === '') jsonExit(['error' => 'Missing jurisdiction.'], 400);
                $candidates[$jKey] = mb_substr((string)($params['reason'] ?? ''), 0, 2000);
            }
            try {
                $claimed = autoFollowUpMemoryUpdate($candidates, $action === 'claimAutoFollowUp' ? 'claimed' : 'done');
            } catch (RuntimeException | JsonException $e) {
                error_log('Automatic follow-up claim failed: ' . $e->getMessage());
                jsonExit(['error' => $e->getMessage()], 500);
            }
            jsonExit(['ok' => true, 'claimed' => $claimed]);
        }

        // Free, no AI or fetching. Runs the estate-wide checks when the last report is over 20 hours old.
    case 'runEstateCheck': {
            requireLegalMaint();
            requireSystemLegalMaint();
            require_once __DIR__ . '/estate_check.php';
            $last = estateCheckLastReport();
            $age = isset($last['checked_at']) ? time() - (int)strtotime((string)$last['checked_at']) : PHP_INT_MAX;
            if (empty($params['force']) && $age < ESTATE_CHECK_MAX_AGE_SECS) jsonExit(['ok' => true, 'ran' => false] + $last);
            if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
            jsonExit(['ok' => true, 'ran' => true] + estateCheckRun(true));
        }

    case 'getJurisdictionHealth': {
            requireLegalMaint();
            $layer = ($params['layer'] ?? 'system') === 'author' ? 'author' : 'system';
            if ($layer === 'system') requireSystemLegalMaint();
            $requested = array_values(array_filter(array_map(
                static fn($k): string => preg_replace('/[^a-z0-9_\-\/]/', '', (string)$k),
                (array)($params['jurisdictions'] ?? [])
            )));
            if (!$requested) jsonExit(['error' => 'Missing jurisdictions.'], 400);

            require_once __DIR__ . '/source_health.php';

            $health = [];
            foreach ($requested as $jKey) {
                $health[$jKey] = sourceHealthSummary($jKey, $layer);
            }

            jsonExit(['ok' => true, 'layer' => $layer, 'health' => $health]);
        }

        // Free, read-only: how settled each jurisdiction's sources are, for the Review Status table.
    case 'getSourceReadiness': {
            requireLegalMaint();
            $layer = ($params['layer'] ?? 'system') === 'author' ? 'author' : 'system';
            if ($layer === 'system') requireSystemLegalMaint();
            $requested = array_values(array_filter(array_map(
                static fn($k): string => preg_replace('/[^a-z0-9_\-\/]/', '', (string)$k),
                (array)($params['jurisdictions'] ?? [])
            )));
            if (!$requested) jsonExit(['error' => 'Missing jurisdictions.'], 400);

            require_once __DIR__ . '/source_integrity.php';
            $readiness = [];
            foreach ($requested as $jKey) {
                if (str_ends_with($jKey, '/default')) continue;
                $readiness[$jKey] = sourceReadinessSummary($jKey, $layer);
            }
            jsonExit(['ok' => true, 'layer' => $layer, 'readiness' => $readiness]);
        }

        // Free, read-only: same per-topic figures getReviewStatus computes into each row
        // (ready_green/amber/blue/inherited/gray/pending, topic_count, authority_count), scoped
        // to a handful of jurisdictions. Lets the batch runner refresh a state's Topics/Next
        // step columns after generating for it without reloading the whole review table.
    case 'getTopicReadiness': {
            requireLegalMaint();
            $layer = ($params['layer'] ?? 'system') === 'author' ? 'author' : 'system';
            if ($layer === 'system') requireSystemLegalMaint();
            $requested = array_values(array_filter(array_map(
                static fn($k): string => preg_replace('/[^a-z0-9_\-\/]/', '', (string)$k),
                (array)($params['jurisdictions'] ?? [])
            )));
            if (!$requested) jsonExit(['error' => 'Missing jurisdictions.'], 400);

            $today = new DateTimeImmutable('today');
            $topicKeys = manifestTopicKeys();
            $topicCount = count($topicKeys);
            $authorUid = isset($params['author_uid']) && is_numeric($params['author_uid']) ? (int)$params['author_uid'] : (int)($_SESSION['uid'] ?? 0);
            $readiness = [];
            foreach ($requested as $jKey) {
                if (str_ends_with($jKey, '/default')) continue;
                $rules = $layer === 'author' ? loadRulesJsonFromBase($jKey, authorBaseForUid($authorUid)) : loadRulesJson($jKey, 'system');
                $rules = is_array($rules) ? $rules : [];
                $effectiveLastVerified = effectiveRulesLastVerified($rules);
                $status = reviewStatusForRules($rules, $today);
                $summary = jurisdictionReadinessSummary($jKey, $layer, $topicKeys, $rules, $effectiveLastVerified, $status);
                $readiness[$jKey] = array_merge(['topic_count' => $topicCount], $summary);
            }
            jsonExit(['ok' => true, 'layer' => $layer, 'readiness' => $readiness]);
        }

    case 'checkSourceLinks': {
            requireLegalMaint();
            $jKey  = preg_replace('/[^a-z0-9_\-\/]/', '', $params['jurisdiction'] ?? '');
            $layer = ($params['layer'] ?? 'system') === 'author' ? 'author' : 'system';
            if ($layer === 'system') requireSystemLegalMaint();
            if (!$jKey) jsonExit(['error' => 'Missing jurisdiction.'], 400);
            requireJurisdictionRunLock($jKey, $layer);

            $base = $layer === 'system' ? systemBase() : authorBase();
            $path = $base . '/jurisdictions/' . $jKey . '/rules.json';
            if (!file_exists($path)) jsonExit(['error' => 'rules.json not found.'], 404);

            $existing = json_decode(file_get_contents($path), true) ?? [];
            $sources  = is_array($existing['sources'] ?? null) ? $existing['sources'] : [];
            $timeout  = max(5, (int)(sourceDiscoveryPolicy()['request_timeout_secs'] ?? 15));
            $checkedAt = date('c');

            // Screening a slice at a time lets the caller report progress; screening every
            // page in one request would leave the operator staring at a spinner for minutes
            // with no indication of how far along it is.
            $onlyIndexes = $params['source_indexes'] ?? null;
            $onlyIndexes = is_array($onlyIndexes) ? array_map('intval', $onlyIndexes) : null;

            $summary = [];
            $results = [];

            foreach ($sources as $idx => $source) {
                if (!is_array($source)) continue;
                if ($onlyIndexes !== null && !in_array((int)$idx, $onlyIndexes, true)) continue;

                $best = screenSourceLink($source, $timeout);
                applySourceLinkVerdict($sources[$idx], $best, $checkedAt, $jKey, $layer);
                // Reports what was recorded: a kept result through an outage is not a failure.
                $kept = !empty($sources[$idx]['link_unanswered_count']) && (string)($sources[$idx]['link_status'] ?? '') === 'ok';
                $status = $kept ? 'ok' : $best['status'];
                $detail = $kept
                    ? 'The site did not answer this time. That says nothing about the law, so the last successful screening (' . substr((string)($sources[$idx]['link_checked_at'] ?? ''), 0, 10) . ') is kept.'
                    : $best['detail'];

                $summary[$status] = (int)($summary[$status] ?? 0) + 1;
                $results[] = ['index' => $idx, 'status' => $status, 'detail' => $detail, 'url' => $best['url']];
            }

            $existing['sources'] = $sources;
            saveRulesJson($jKey, $layer, $existing);

            appendAuditLog('checkSourceLinks', [
                'jurisdiction' => $jKey,
                'layer' => $layer,
                'summary' => $summary,
            ]);

            jsonExit(['ok' => true, 'checked_at' => $checkedAt, 'summary' => $summary, 'results' => $results, 'rules' => $existing]);
        }

    case 'markJurisdictionVerified': {
            requireLegalMaint();
            $jKey       = preg_replace('/[^a-z0-9_\-\/]/', '', $params['jurisdiction'] ?? '');
            $layer      = ($params['layer'] ?? 'system') === 'author' ? 'author' : 'system';
            $bumpMajor  = !empty($params['bump_major']);
            if ($layer === 'system') requireSystemLegalMaint();
            if (!$jKey) jsonExit(['error' => 'Missing jurisdiction.'], 400);

            $base = $layer === 'system' ? systemBase() : authorBase();
            $path = $base . '/jurisdictions/' . $jKey . '/rules.json';
            if (!file_exists($path)) jsonExit(['error' => 'rules.json not found.'], 404);

            $existing = json_decode(file_get_contents($path), true) ?? [];
            $existing['last_verified'] = date('c');

            // Bump version: 1.1 → 1.2 (minor) or 1.x → 2.0 (major)
            $cur = (string)($existing['version'] ?? '1.0');
            if (preg_match('/^(\d+)\.(\d+)/', $cur, $m)) {
                $major = (int)$m[1];
                $minor = (int)$m[2];
                if ($bumpMajor) {
                    $major++;
                    $minor = 0;
                } else {
                    $minor++;
                }
                $existing['version'] = $major . '.' . $minor;
            }
            saveRulesJson($jKey, $layer, $existing);

            appendAuditLog('markJurisdictionVerified', [
                'jurisdiction' => $jKey,
                'layer'        => $layer,
                'new_version'  => $existing['version'],
            ]);
            jsonExit(['ok' => true, 'version' => $existing['version'], 'last_verified' => $existing['last_verified']]);
        }

    case 'recordAttorneyReview': {
            requireLegalMaint();
            $jKey       = preg_replace('/[^a-z0-9_\-\/]/', '', $params['jurisdiction'] ?? '');
            $layer      = ($params['layer'] ?? 'system') === 'author' ? 'author' : 'system';
            $name       = trim((string)($params['attorney_name'] ?? ''));
            $bar        = trim((string)($params['attorney_bar'] ?? ''));
            $note       = trim((string)($params['note'] ?? ''));
            if ($layer === 'system') requireSystemLegalMaint();
            if (!$jKey || $name === '') {
                jsonExit(['error' => 'jurisdiction and attorney_name are required.'], 400);
            }

            appendAuditLog('attorneyReview', [
                'jurisdiction'  => $jKey,
                'layer'         => $layer,
                'attorney_name' => $name,
                'attorney_bar'  => $bar,
                'note'          => $note,
            ]);
            jsonExit(['ok' => true]);
        }

    case 'getAuditLog': {
            requireLegalMaint();
            $limit = max(1, min(500, (int)($params['limit'] ?? 100)));
            $jKey  = trim((string)($params['jurisdiction'] ?? ''));
            $entries = readAuditLog($limit, $jKey);
            jsonExit(['entries' => $entries, 'count' => count($entries)]);
        }

    case 'getAuditStorageStats': {
            requireLegalMaint();

            maintainAuditLogArchives();

            $auditDir = systemBase() . '/cache/audit';
            $archiveDir = $auditDir . '/archive';

            $activeFiles = 0;
            $activeBytes = 0;
            $activeOldest = null;
            $activeNewest = null;

            if (is_dir($auditDir)) {
                foreach (glob($auditDir . '/*.jsonl') ?: [] as $f) {
                    if (!preg_match('/\d{4}-\d{2}\.jsonl$/', basename($f))) continue;
                    $activeFiles++;
                    $sz = @filesize($f) ?: 0;
                    $activeBytes += $sz;
                    $mt = @filemtime($f);
                    if ($mt) {
                        if ($activeOldest === null || $mt < $activeOldest) $activeOldest = $mt;
                        if ($activeNewest === null || $mt > $activeNewest) $activeNewest = $mt;
                    }
                }
            }

            $archivedFiles = 0;
            $archivedBytes = 0;
            $archivedOldest = null;
            $archivedNewest = null;
            $archivedYears = [];

            if (is_dir($archiveDir)) {
                foreach (glob($archiveDir . '/audit-*.jsonl*') ?: [] as $f) {
                    $archivedFiles++;
                    $sz = @filesize($f) ?: 0;
                    $archivedBytes += $sz;
                    $mt = @filemtime($f);
                    if ($mt) {
                        if ($archivedOldest === null || $mt < $archivedOldest) $archivedOldest = $mt;
                        if ($archivedNewest === null || $mt > $archivedNewest) $archivedNewest = $mt;
                    }
                    if (preg_match('/audit-(\d{4})\.jsonl(?:\.gz)?$/', basename($f), $m)) {
                        $archivedYears[] = (int)$m[1];
                    }
                }
            }

            $archivedYears = array_values(array_unique($archivedYears));
            sort($archivedYears);

            jsonExit([
                'active_files' => $activeFiles,
                'active_bytes' => $activeBytes,
                'active_oldest' => $activeOldest ? date('c', $activeOldest) : '',
                'active_newest' => $activeNewest ? date('c', $activeNewest) : '',
                'archived_files' => $archivedFiles,
                'archived_bytes' => $archivedBytes,
                'archived_oldest' => $archivedOldest ? date('c', $archivedOldest) : '',
                'archived_newest' => $archivedNewest ? date('c', $archivedNewest) : '',
                'archived_years' => $archivedYears,
                'total_files' => $activeFiles + $archivedFiles,
                'total_bytes' => $activeBytes + $archivedBytes,
            ]);
        }

    case 'getCacheStats': {
            requireLegalMaint();
            $cacheDir = systemBase() . '/cache';
            $count    = 0;
            $bytes    = 0;
            $oldest   = null;
            $newest   = null;
            if (is_dir($cacheDir)) {
                foreach (glob($cacheDir . '/*.{md,meta.json}', GLOB_BRACE) as $f) {
                    $count++;
                    $bytes += @filesize($f) ?: 0;
                    $mt = @filemtime($f);
                    if ($mt) {
                        if ($oldest === null || $mt < $oldest) $oldest = $mt;
                        if ($newest === null || $mt > $newest) $newest = $mt;
                    }
                }
            }
            jsonExit([
                'count'  => $count,
                'bytes'  => $bytes,
                'oldest' => $oldest ? date('Y-m-d H:i', $oldest) : '',
                'newest' => $newest ? date('Y-m-d H:i', $newest) : '',
            ]);
        }

        // ── ROLLOUT MAINTENANCE (Phase 2) ────────────────────────────────────────

    case 'regenerateRolloutArtifacts': {
            requireSystemLegalMaint();
            $batchSize = isset($params['batch_size']) && is_numeric($params['batch_size'])
                ? max(25, (int)$params['batch_size'])
                : 150;

            $result = performRolloutArtifactRegeneration($batchSize);
            if (!empty($result['error'])) {
                jsonExit(['error' => $result['error']], 500);
            }

            appendAuditLog('regenerateRolloutArtifacts', [
                'batch_size' => $batchSize,
                'scope_rows' => $result['scope_rows'] ?? 0,
                'queue_rows' => $result['queue_rows'] ?? 0,
                'batches_created' => $result['batches_created'] ?? 0,
                'scaffold_created' => $result['scaffold_created'] ?? 0,
                'scaffold_existing' => $result['scaffold_existing'] ?? 0,
                'scaffold_error_count' => $result['scaffold_error_count'] ?? 0,
                'artifacts_updated' => $result['artifacts'] ?? [],
            ]);

            jsonExit([
                'ok' => true,
                'batch_size' => $batchSize,
                'scope_rows' => (int)($result['scope_rows'] ?? 0),
                'queue_rows' => (int)($result['queue_rows'] ?? 0),
                'batches_created' => (int)($result['batches_created'] ?? 0),
                'scaffold_created' => (int)($result['scaffold_created'] ?? 0),
                'scaffold_existing' => (int)($result['scaffold_existing'] ?? 0),
                'scaffold_error_count' => (int)($result['scaffold_error_count'] ?? 0),
            ]);
        }

    case 'buildSourceResearchBatches': {
            requireSystemLegalMaint();
            $batchSize = isset($params['batch_size']) && is_numeric($params['batch_size'])
                ? max(25, (int)$params['batch_size'])
                : 150;

            $docsFactoryBase = realpath(__DIR__ . '/..') ?: '';
            if ($docsFactoryBase === '') {
                jsonExit(['error' => 'Unable to resolve docs_factory base path.'], 500);
            }
            $docDir = $docsFactoryBase . '/Documentation/AI_Jurisdiction_Context_Engine_Rollout';
            $inQueue = $docDir . '/ai_research_queue.csv';
            if (!file_exists($inQueue)) {
                jsonExit(['error' => 'ai_research_queue.csv not found. Regenerate rollout artifacts first.'], 404);
            }

            // Read main queue, filter US rows, batch them
            $h = @fopen($inQueue, 'r');
            if (!$h) {
                jsonExit(['error' => 'Unable to read ai_research_queue.csv'], 500);
            }

            $header = @fgetcsv($h, 0, ',', '"', '');
            if (!is_array($header)) {
                @fclose($h);
                jsonExit(['error' => 'Invalid CSV header in ai_research_queue.csv'], 400);
            }

            $rows = [];
            while (($row = @fgetcsv($h, 0, ',', '"', '')) !== false) {
                if (!is_array($row)) continue;
                $rec = @array_combine($header, $row);
                if (!is_array($rec)) continue;
                if (($rec['country_code'] ?? '') !== 'us') continue;

                $rec['draft_adaptive_topic_status'] = 'pending';
                $rec['review_status'] = 'pending_human_review';
                $rec['ai_research_status'] = 'ready_for_ai_research';
                $rows[] = $rec;
            }
            @fclose($h);

            // Sort by priority
            $priorityOrder = ['high' => 1, 'medium' => 2, 'low' => 3];
            usort($rows, static function (array $a, array $b) use ($priorityOrder): int {
                $pa = $priorityOrder[$a['ai_research_priority'] ?? ''] ?? 9;
                $pb = $priorityOrder[$b['ai_research_priority'] ?? ''] ?? 9;
                if ($pa !== $pb) return $pa <=> $pb;
                if (($a['jurisdiction_key'] ?? '') !== ($b['jurisdiction_key'] ?? '')) {
                    return strcmp((string)($a['jurisdiction_key'] ?? ''), (string)($b['jurisdiction_key'] ?? ''));
                }
                return strcmp((string)($a['topic_key'] ?? ''), (string)($b['topic_key'] ?? ''));
            });

            // Write US source research queue
            $outQueue = $docDir . '/us_source_research_queue.csv';
            $out = @fopen($outQueue, 'w');
            if (!$out) {
                jsonExit(['error' => 'Unable to write us_source_research_queue.csv'], 500);
            }
            @fputcsv($out, $header, ',', '"', '');
            foreach ($rows as $rec) {
                $outRow = [];
                foreach ($header as $col) {
                    $outRow[] = $rec[$col] ?? '';
                }
                @fputcsv($out, $outRow, ',', '"', '');
            }
            @fclose($out);

            // Write batch slices
            $outManifest = $docDir . '/us_source_research_batch_manifest.csv';
            $batchManifestRows = [
                ['batch_id', 'batch_number', 'row_count', 'jurisdictions', 'topics', 'start_priority', 'end_priority']
            ];

            $batches = [];
            foreach ($rows as $index => $row) {
                $batchNumber = intdiv($index, $batchSize) + 1;
                if (!isset($batches[$batchNumber])) {
                    $batches[$batchNumber] = [];
                }
                $batches[$batchNumber][] = $row;
            }

            foreach ($batches as $batchNum => $batchRows) {
                $batchFileName = 'us_source_research_batch_' . str_pad((string)$batchNum, 3, '0', STR_PAD_LEFT) . '.csv';
                $batchPath = $docDir . '/' . $batchFileName;
                $batchFile = @fopen($batchPath, 'w');
                if (!$batchFile) {
                    jsonExit(['error' => "Unable to write batch file: $batchFileName"], 500);
                }
                @fputcsv($batchFile, $header, ',', '"', '');
                foreach ($batchRows as $rec) {
                    $outRow = [];
                    foreach ($header as $col) {
                        $outRow[] = $rec[$col] ?? '';
                    }
                    @fputcsv($batchFile, $outRow, ',', '"', '');
                }
                @fclose($batchFile);

                $jurisdictions = count(array_unique(array_map(static fn($r) => $r['jurisdiction_key'] ?? '', $batchRows)));
                $topics = count(array_unique(array_map(static fn($r) => $r['topic_key'] ?? '', $batchRows)));
                $priorities = array_map(static fn($r) => $r['ai_research_priority'] ?? '', $batchRows);
                $batchManifestRows[] = [
                    'batch_' . str_pad((string)$batchNum, 3, '0', STR_PAD_LEFT),
                    (string)$batchNum,
                    (string)count($batchRows),
                    (string)$jurisdictions,
                    (string)$topics,
                    (string)(min($priorities) ?? 'unknown'),
                    (string)(max($priorities) ?? 'unknown'),
                ];
            }

            $manifestFile = @fopen($outManifest, 'w');
            if (!$manifestFile) {
                jsonExit(['error' => 'Unable to write us_source_research_batch_manifest.csv'], 500);
            }
            foreach ($batchManifestRows as $row) {
                @fputcsv($manifestFile, $row, ',', '"', '');
            }
            @fclose($manifestFile);

            $batchFilesList = [];
            for ($i = 1; $i <= count($batches); $i++) {
                $batchFilesList[] = 'us_source_research_batch_' . str_pad((string)$i, 3, '0', STR_PAD_LEFT) . '.csv';
            }

            appendAuditLog('buildSourceResearchBatches', [
                'batch_size' => $batchSize,
                'us_rows_processed' => count($rows),
                'batches_generated' => count($batches),
            ]);

            jsonExit([
                'ok' => true,
                'timestamp' => date('Y-m-d H:i:s'),
                'batch_size' => $batchSize,
                'us_rows_total' => count($rows),
                'batches_generated' => count($batches),
                'artifacts_updated' => array_merge([
                    'us_source_research_queue.csv',
                    'us_source_research_batch_manifest.csv'
                ], $batchFilesList),
            ]);
        }

        // Free and read-only: what "New Search for Official Sources" would do with this selection,
        // decided by the same two skip checks the search makes, in the same order, so the preview
        // and the run cannot disagree about what is paid for.
    case 'previewSourceDiscovery': {
            requireLegalMaint();
            $layer = ($params['layer'] ?? 'system') === 'author' ? 'author' : 'system';
            if ($layer === 'system') requireSystemLegalMaint();
            require_once __DIR__ . '/regime_registry.php';
            $forceResearch = !empty($params['force_research']);
            $fillActs = !empty($params['fill_missing_acts']);
            $strictCoverage = !empty($params['strict_coverage']);
            $known = array_flip(array_map(static fn($j): string => (string)($j['key'] ?? ''), allJurisdictions()));
            $topics = array_column(sourceDiscoveryTopicDefinitions(is_array($params['topic_keys'] ?? null) ? $params['topic_keys'] : []), 'topic_key');

            $rows = [];
            $totals = ['searches' => 0, 'searches_if_forced' => 0, 'searches_if_fill' => 0, 'skipped_covered' => 0, 'skipped_answered' => 0];
            foreach (array_unique(array_map('strval', is_array($params['jurisdictions'] ?? null) ? $params['jurisdictions'] : [])) as $jKey) {
                $jKey = preg_replace('/[^a-z0-9_\-\/]/', '', $jKey);
                if ($jKey === '' || !isset($known[$jKey]) || !$topics) continue;
                $passes = discoveryRegimePasses($jKey);
                $row = ['jurisdiction' => $jKey, 'subjects' => count($topics), 'passes' => count($passes), 'covered' => [], 'answered' => [], 'to_search' => [], 'searches' => 0];
                foreach ($topics as $topicKey) {
                    $covered = !empty(sourceDiscoveryExistingRegistration($jKey, $layer, $topicKey, $strictCoverage)['registered_reliable']);
                    $searchesHere = 0;
                    $fillHere = 0;
                    $answeredHere = false;
                    foreach ($passes as $regime) {
                        $regimeKey = (string)($regime['key'] ?? '');
                        if ($forceResearch) {
                            $searchesHere++;
                            continue;
                        }
                        $actMissing = $covered && !sourceDiscoveryTopicHasActSource($jKey, $layer, $topicKey, $regimeKey);
                        if ($covered && !$actMissing) continue;
                        if (sourceDiscoverySettledAnswer($jKey, $layer, $topicKey, $regimeKey) !== null) {
                            $answeredHere = true;
                            continue;
                        }
                        if ($actMissing) {
                            $fillHere++;
                            if (!$fillActs) continue;
                        }
                        $searchesHere++;
                    }
                    if ($searchesHere) $row['to_search'][] = $topicKey;
                    elseif ($covered) $row['covered'][] = $topicKey;
                    elseif ($answeredHere) $row['answered'][] = $topicKey;
                    $row['searches'] += $searchesHere;
                    $totals['searches_if_fill'] += $fillActs ? 0 : $fillHere;
                }
                $totals['searches'] += $row['searches'];
                // Whole documents on file still owing a reading are work a run does before any search.
                require_once __DIR__ . '/document_ingest.php';
                $docIndex = sectionIndexLoad($jKey, $layer);
                $docWanted = array_values(array_filter($topics, static fn(string $t): bool => empty(sourceDiscoveryExistingRegistration($jKey, $layer, $t)['registered_reliable'])));
                $row['documents'] = 0;
                foreach (documentIngestCandidates($jKey, $layer) as $candidate) {
                    if (sectionIndexOwesWork((array)($docIndex['documents'][$candidate['url']] ?? []), $topics, $docWanted)) $row['documents']++;
                }
                $totals['documents'] = ($totals['documents'] ?? 0) + $row['documents'];
                // Matching sections of sibling acts owed a comparison, each one small AI check done before any search.
                require_once __DIR__ . '/section_parallels.php';
                $row['parallels'] = count(sectionParallelPlan($jKey, loadRulesJson($jKey, $layer), [], (array)($docIndex['parallels'] ?? [])));
                $totals['parallels'] = ($totals['parallels'] ?? 0) + $row['parallels'];
                $totals['searches_if_forced'] += count($topics) * count($passes);
                $totals['skipped_covered'] += count($row['covered']);
                $totals['skipped_answered'] += count($row['answered']);
                $rows[] = $row;
            }

            jsonExit(['ok' => true, 'force_research' => $forceResearch, 'jurisdictions' => $rows, 'totals' => $totals]);
        }

    case 'runAiSourceDiscovery': {
            requireLegalMaint();
            $layer = ($params['layer'] ?? 'system') === 'author' ? 'author' : 'system';
            if ($layer === 'system') requireSystemLegalMaint();
            $progressId = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string)($params['progress_id'] ?? ''));
            // Default skips a topic already covered by a provenance-backed source, since that
            // is the common case and searching it again only spends money to relearn what is
            // already known. Legacy sources (see sourceHasReliableProvenance) are NOT enough to
            // skip on: their origin was never checked, so leaving them unexamined would let
            // suspect citations sit unexamined forever. Set true to re-search everything anyway.
            $forceResearch = !empty($params['force_research']);
            // Also look in an act with no source yet for a subject another act already covers.
            $fillMissingActs = !empty($params['fill_missing_acts']);
            // Set only by the manual search: topics whose sources the AI rated low are searched too.
            $strictCoverage = !empty($params['strict_coverage']);

            $requestedJurisdictions = is_array($params['jurisdictions'] ?? null) ? $params['jurisdictions'] : [];
            $requestedTopics = is_array($params['topic_keys'] ?? null) ? $params['topic_keys'] : [];

            $knownJurisdictions = [];
            foreach (allJurisdictions() as $jurisdiction) {
                $key = (string)($jurisdiction['key'] ?? '');
                if ($key !== '') $knownJurisdictions[$key] = $jurisdiction;
            }

            // Unknown keys must fail before any AI call: an unrecognized key would otherwise
            // run a full paid search against a jurisdiction that does not exist.
            $jurisdictionKeys = [];
            $unknownJurisdictions = [];
            foreach ($requestedJurisdictions as $jKey) {
                $raw = trim((string)$jKey);
                if ($raw === '') continue;
                $normalized = preg_replace('/[^a-z0-9_\-\/]/', '', strtolower($raw));
                if ($normalized !== '' && isset($knownJurisdictions[$normalized])) {
                    $jurisdictionKeys[$normalized] = true;
                } else {
                    $unknownJurisdictions[$raw] = true;
                }
            }
            if (count($unknownJurisdictions) > 0) {
                $names = array_slice(array_keys($unknownJurisdictions), 0, 10);
                jsonExit(['error' => 'These jurisdictions were not recognized: ' . implode(', ', $names)
                    . '. Use the exact jurisdiction key shown in the Working jurisdiction list, for example "us/ca". '
                    . 'A country prefix on its own, such as "us/", does not select every jurisdiction in that country.'], 400);
            }
            if (count($jurisdictionKeys) === 0) {
                jsonExit(['error' => 'Select at least one jurisdiction before finding sources.'], 400);
            }
            requireJurisdictionRunLock(array_keys($jurisdictionKeys), $layer);

            $policy = sourceDiscoveryPolicy();
            $availableTopics = sourceDiscoveryTopicDefinitions($requestedTopics);

            // Requested topic keys that match nothing are dropped silently by the filter above,
            // which would quietly narrow the run instead of telling the operator about a typo.
            $matchedTopicKeys = [];
            foreach ($availableTopics as $availableTopic) {
                $matchedTopicKeys[(string)$availableTopic['topic_key']] = true;
            }
            $unknownTopics = [];
            foreach ($requestedTopics as $topicKey) {
                $raw = trim((string)$topicKey);
                if ($raw === '') continue;
                $normalized = normalizeSourceTopicKey($raw);
                if ($normalized === '' || !isset($matchedTopicKeys[$normalized])) {
                    $unknownTopics[$raw] = true;
                }
            }
            if (count($unknownTopics) > 0) {
                $names = array_slice(array_keys($unknownTopics), 0, 10);
                jsonExit(['error' => 'These Topic/Subtopics were not recognized: ' . implode(', ', $names)
                    . '. Use the exact topic key shown in the Topics tab, for example "election/quorum".'], 400);
            }

            $topics = $availableTopics;
            if (count($topics) === 0) {
                jsonExit(['error' => 'No valid Topic/Subtopics were selected.'], 400);
            }

            try {
                global $ai_discovery_model;
                $client = makeConfiguredAiClient($ai_discovery_model ?? null, (int)$policy['web_search_timeout_secs']);
            } catch (Throwable $e) {
                jsonExit(['error' => 'Unable to prepare the AI source search: ' . $e->getMessage()], 500);
            }
            if (!$client->isConfigured()) {
                jsonExit(['error' => 'AI source search is not configured. Add the AI service settings to enable source search.'], 503);
            }

            // Output is always a small, fixed-shape JSON object, so budgets self-tune from
            // observed tokens-per-char instead of the fixed 900/1400 guesses this flow used before.
            $discoveryCalibrator = \HOAKit\AI\AiCallCalibrator::forFlow('source_discovery', $client->resolveEffectiveModel());

            $summary = [
                'requested' => count($jurisdictionKeys) * count($topics),
                'admitted' => 0,
                'needs_review' => 0,
                'blocked' => 0,
                'no_authority_found' => 0,
                'request_errors' => 0,
                'skipped_already_reliable' => 0,
                'skipped_recently_searched' => 0,
            ];
            $outcomes = [];
            $parseRetries = 0;
            $unreadableResponses = 0;
            $processed = 0;
            $canceled = false;
            $urlRetries = 0;
            $lastActivity = '';
            $spentInputTokens = 0;
            $spentOutputTokens = 0;
            $spentSearches = 0;
            $savedSources = 0;
            // Loaded here rather than at the top of the file: regime_registry.php requires
            // legal_maint.php, so a top-level include would be circular.
            require_once __DIR__ . '/regime_registry.php';

            // Counts passes, not topics: a ratified parallel jurisdiction searches once per
            // declared act, so counting topics alone would report progress past 100%.
            $totalRequested = 0;
            foreach (array_keys($jurisdictionKeys) as $countKey) {
                $totalRequested += count($topics) * count(discoveryRegimePasses((string)$countKey));
            }
            $jurisdictionTotal = count($jurisdictionKeys);
            $jurisdictionPosition = 0;
            $ingestSpentUsd = 0.0;
            // Every limit a run hit, so a person is told when work was left undone for want of room, not for want of law.
            $capsReached = [];
            // What documents on file and sibling-act comparisons admitted, itemised for the results panel; the summary
            // counts them but a count alone says nothing about which sections were added.
            $documentAdmissions = [];
            $topicIndex = 0;
            if ($progressId !== '' && session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }

            // $jKey/$topic are captured by reference so the reported jurisdiction/topic always
            // matches whichever iteration is currently running. $activity, when given, becomes
            // the new persistent "last significant event" line - callers that just want to
            // refresh processed/jurisdiction/topic (e.g. at the top of each iteration) pass none,
            // so the previous topic's outcome stays visible until something new happens.
            $lastReading = null;
            $reportDiscoveryProgress = function (?string $activity = null, ?array $reading = null) use (
                $progressId,
                &$processed,
                $totalRequested,
                &$jKey,
                &$topic,
                &$parseRetries,
                &$urlRetries,
                &$lastActivity,
                &$spentInputTokens,
                &$spentOutputTokens,
                &$spentSearches,
                &$savedSources,
                &$lastResult,
                &$lastReading,
                $layer
            ): void {
                if ($activity !== null) {
                    $lastActivity = $activity;
                }
                // Where the reading of documents stands, in sections weighted across them, so a bar can show real
                // work: a one-section document and a 183-section one are not each half of the job.
                if ($reading !== null) {
                    $lastReading = $reading;
                }
                saveSourceDiscoveryProgress($progressId, [
                    'reading' => $lastReading,
                    'status' => 'running',
                    // $processed only advances once an item finishes, so while this closure
                    // fires the item named by $topic/$jKey is always the NEXT one, not the
                    // $processed'th. Reporting $processed+1 here keeps this figure and the
                    // "topic N of M" text built from $topicIndex in sync — they showed
                    // "(5 of 35)" beside "topic 6 of 35" for the same in-progress item before.
                    'processed' => min($totalRequested, $processed + 1),
                    'total' => $totalRequested,
                    'jurisdiction' => $jKey,
                    'topic_key' => (string)(is_array($topic ?? null) ? ($topic['topic_key'] ?? '') : ''),
                    'activity' => $lastActivity,
                    'last_result' => (array)($lastResult ?? []),
                    'saved_so_far' => $savedSources,
                    // So a caller can say "found N new (M on file)" without a second request.
                    'sources_on_file' => count(array_filter((array)(loadRulesJson((string)$jKey, $layer)['sources'] ?? []), static fn($s): bool => is_array($s) && (string)($s['admission_status'] ?? '') !== 'rejected')),
                    // Shown continuously so a slow run reads as deliberate courtesy rather
                    // than as the system having stalled.
                    'pacing_note' => 'Requests to each government website are deliberately spaced out so this search does not slow the site down for anyone else. This makes the run take longer on purpose.',
                    'approx_cost' => formatApproxSpend(\HOAKit\AI\AiSpendLedger::requestSpentUsd()),
                    'approx_cost_note' => 'Approximate running cost, counted call by call as the AI service answers. Not a bill.',
                    'parse_retries' => $parseRetries,
                    'url_retries' => $urlRetries,
                ]);
            };

            foreach (array_keys($jurisdictionKeys) as $jKey) {
                $jurisdiction = $knownJurisdictions[$jKey] ?? ['key' => $jKey, 'label' => $jKey];
                $jurisdictionPosition++;

                // A learned "secondary only" gate confines every search to one publisher; it is lifted first when the
                // official site has since proved readable, so this run searches official pages (free).
                sourceDiscoveryRevisitLearnedGate((string)$jKey, $layer);

                // Known material before paid searching: a whole act already on file covers many subjects in one
                // reading, and a subject it covers is then skipped below as already covered.
                require_once __DIR__ . '/document_ingest.php';
                // Reading stops for the rest of the run once its own spend reaches the ceiling; what is left stays owed for the next run.
                if ($ingestSpentUsd < (float)$policy['document_read_run_budget_usd']) {
                    // Reading a large chapter takes minutes, so Stop is checked inside it, not only between subjects.
                    documentIngestStopRequested(static fn(): bool => sourceDiscoveryCancelRequested($progressId) || (function_exists('connection_aborted') && connection_aborted()) || aiSpendLimitReached());
                    foreach (
                        documentIngestReadPending($client, $jKey, $layer, static function (string $activity, $meta = null) use ($reportDiscoveryProgress): void {
                            $reportDiscoveryProgress('Reading a document already on file before searching: ' . $activity, is_array($meta) ? $meta : null);
                        }) as $docReport
                    ) {
                        $savedSources += count((array)($docReport['admitted'] ?? []));
                        foreach ((array)($docReport['admitted'] ?? []) as $admittedHere) {
                            $documentAdmissions[] = ['jurisdiction' => (string)$jKey, 'citation' => (string)($admittedHere['citation'] ?? ''), 'topic_key' => (string)($admittedHere['topic_key'] ?? ''), 'how' => 'document', 'from' => ''];
                        }
                        $spentInputTokens += (int)($docReport['usage']['input_tokens'] ?? 0);
                        $spentOutputTokens += (int)($docReport['usage']['output_tokens'] ?? 0);
                        $spentSearches += (int)($docReport['usage']['search_requests'] ?? 0);
                        $ingestSpentUsd += estimateAiSpendUsd((int)($docReport['usage']['input_tokens'] ?? 0), (int)($docReport['usage']['output_tokens'] ?? 0), (int)($docReport['usage']['search_requests'] ?? 0), (string)$client->resolveEffectiveModel());
                        if (!empty($docReport['admitted'])) $reportDiscoveryProgress((string)$docReport['message']);
                        if ((int)($docReport['deferred'] ?? 0) > 0 || !empty($docReport['cap'])) {
                            $capsReached[] = ['jurisdiction' => (string)$jKey, 'limit' => 'sections_per_state', 'detail' => !empty($docReport['cap']) ? (string)$docReport['cap'] : ((int)$docReport['deferred'] . ' section(s) of a document were left unread because this run reached its limit of ' . (int)$policy['document_read_sections_per_state'] . ' section readings for one state.')];
                        }
                    }
                    // The same provision in a sibling act (Pennsylvania's § 3311 / § 4311 / § 5311): a counterpart of a
                    // source already on file not yet compared is owed, and one small check is far cheaper than a search
                    // that often misses it. Shares the reading ceiling and Stop; what is not reached stays owed.
                    require_once __DIR__ . '/section_parallels.php';
                    if (sectionParallelGroups($jKey) && !documentIngestStopRequested() && $ingestSpentUsd < (float)$policy['document_read_run_budget_usd']) {
                        $parallels = sectionParallelSweep($client, $jKey, $layer, [], static function (string $activity) use ($reportDiscoveryProgress): void {
                            $reportDiscoveryProgress('Comparing a matching section of a sibling act already on file: ' . $activity);
                        });
                        $savedSources += count($parallels['admitted']);
                        foreach ($parallels['admitted'] as $admittedHere) {
                            $documentAdmissions[] = ['jurisdiction' => (string)$jKey, 'citation' => (string)($admittedHere['citation'] ?? ''), 'topic_key' => (string)($admittedHere['topic_key'] ?? ''), 'how' => 'sibling', 'from' => (string)($admittedHere['from'] ?? '')];
                        }
                        $spentInputTokens += (int)$parallels['usage']['input_tokens'];
                        $spentOutputTokens += (int)$parallels['usage']['output_tokens'];
                        $ingestSpentUsd += estimateAiSpendUsd((int)$parallels['usage']['input_tokens'], (int)$parallels['usage']['output_tokens'], 0, (string)$client->resolveEffectiveModel());
                        if ($parallels['admitted']) {
                            $reportDiscoveryProgress(count($parallels['admitted']) . ' matching section(s) of a sibling act admitted: ' . implode(', ', array_map(static fn(array $a): string => $a['citation'] . ' (' . $a['topic_key'] . ')', $parallels['admitted'])) . '.');
                        }
                    }
                    documentIngestStopRequested(null, true);
                } else {
                    $capsReached[] = ['jurisdiction' => (string)$jKey, 'limit' => 'run_spending', 'detail' => 'Reading documents on file was skipped for this state because this run had already spent about $' . number_format($ingestSpentUsd, 2) . ' reading documents, which is its ceiling of $' . number_format((float)$policy['document_read_run_budget_usd'], 0) . '.'];
                }

                foreach ($topics as $topicIndex => $topic) {
                    // Sources admitted so far are already saved, so stopping here loses no work. A batch run at its
                    // spending limit stops the same way; its searches would only be refused and filed as failures.
                    if (
                        sourceDiscoveryCancelRequested($progressId) ||
                        (function_exists('connection_aborted') && connection_aborted()) ||
                        aiSpendLimitReached()
                    ) {
                        $canceled = true;
                        break 2;
                    }
                    $topicLabel = (string)$topic['topic_key'];
                    // Reading documents is over; the subjects' own count takes the bar from here.
                    $lastReading = null;
                    $reportDiscoveryProgress();

                    // Retrieval-grounded discovery: search official sources, then admit only
                    // a page that demonstrably contains the cited section. One pass per
                    // declared act, so a parallel-regime state gets a source for each.
                    $regimePasses = discoveryRegimePasses($jKey);
                    foreach ($regimePasses as $regimeIndex => $regime) {
                        $regimeKey = (string)($regime['key'] ?? '');
                        // The act's name, not its key: "[legacy_condominium]" read as law no longer in force.
                        $regimeNote = $regimeKey === '' ? '' : ' [' . (trim((string)($regime['label'] ?? '')) ?: $regimeKey) . ']';
                        $baseOutcome = [
                            'jurisdiction' => $jKey,
                            'topic_key' => $topicLabel,
                        ] + sourceDiscoveryExistingRegistration($jKey, $layer, $topicLabel, $strictCoverage);

                        // Names the act pass too: the overall count is subjects x acts, so "topic 18 of 35" alone did not match "36 of 70".
                        $position = 'Jurisdiction ' . $jurisdictionPosition . ' of ' . $jurisdictionTotal
                            . ' (' . (string)($jurisdiction['label'] ?? $jKey) . '), subject '
                            . ($topicIndex + 1) . ' of ' . count($topics) . ' — ' . $topicLabel
                            . (count($regimePasses) > 1
                                ? ', act ' . ($regimeIndex + 1) . ' of ' . count($regimePasses) . ' (' . (trim((string)($regime['label'] ?? '')) ?: $regimeKey) . ')'
                                : $regimeNote);

                        // A provenance-backed source already covers this topic: searching again
                        // would only spend money to relearn what is already known. A LEGACY
                        // source (registered_reliable false) does NOT qualify - its origin was
                        // never checked, so it still needs the same scrutiny as an uncovered
                        // topic. force_research overrides this for an operator who deliberately
                        // wants a second opinion even on a reliable source.
                        if (
                            !$forceResearch && !empty($baseOutcome['registered']) && !empty($baseOutcome['registered_reliable'])
                            && !($fillMissingActs && !sourceDiscoveryTopicHasActSource($jKey, $layer, $topicLabel, $regimeKey))
                        ) {
                            $summary['skipped_already_reliable']++;
                            $lastResult = ['jurisdiction' => $jKey, 'topic_key' => $topicLabel . $regimeNote, 'outcome' => 'skipped', 'text' => 'Already covered by a verified source'];
                            $reportDiscoveryProgress('Already covered by a verified source — not searched again. ' . $position . '.');
                            $outcomes[] = array_merge($baseOutcome, [
                                'status' => 'skipped_already_reliable',
                                'reason_code' => 'already_reliable',
                                'reasons' => ['A verified source already covers this subject, so it was not searched again.'],
                                'candidates_tried' => [],
                                'search_requests' => 0,
                                'input_tokens' => 0,
                                'output_tokens' => 0,
                                'regime' => $regimeKey,
                            ]);
                            $processed++;
                            continue;
                        }

                        // A settled answer is not re-bought. recordTopicDiscoveryStatus() has
                        // always computed recheck_after - 1 day for a failure that never
                        // completed, 30 for a citation nothing displayed, a year for "no such
                        // duty exists here" - but nothing ever read it, so every run paid to
                        // re-ask questions already answered. Measured 2026-09-20: 182 of 186
                        // recorded answers were still inside their own window, and all 35
                        // Arkansas subjects had been searched more than once.
                        //
                        // An act this subject has never been searched in is NOT settled, whatever
                        // the window says: that is a new place to look, which is the one thing
                        // that can change the answer. acts_searched exists to tell those apart.
                        $settled = $forceResearch ? null : sourceDiscoverySettledAnswer($jKey, $layer, $topicLabel, $regimeKey);
                        if ($settled !== null) {
                            $summary['skipped_recently_searched'] = ($summary['skipped_recently_searched'] ?? 0) + 1;
                            $lastResult = ['jurisdiction' => $jKey, 'topic_key' => $topicLabel . $regimeNote, 'outcome' => 'skipped', 'text' => 'Already answered on ' . $settled['asked_on']];
                            $reportDiscoveryProgress('Already answered on ' . $settled['asked_on'] . ' — not asked again. ' . $position . '.');
                            $outcomes[] = array_merge($baseOutcome, [
                                'status' => 'skipped_recently_searched',
                                'reason_code' => 'already_answered',
                                'reasons' => [$settled['explanation']],
                                'candidates_tried' => [],
                                'search_requests' => 0,
                                'input_tokens' => 0,
                                'output_tokens' => 0,
                                'regime' => $regimeKey,
                            ]);
                            $processed++;
                            continue;
                        }

                        $reportDiscoveryProgress('Searching official sources. ' . $position . '.');
                        $found = discoverSourceForTopic(
                            $client,
                            $jurisdiction,
                            $topic,
                            $jKey,
                            $layer,
                            loadRulesJson($jKey, $layer),
                            $regime
                        );

                        $status = (string)$found['status'];
                        $spentInputTokens += (int)($found['input_tokens'] ?? 0);
                        $spentOutputTokens += (int)($found['output_tokens'] ?? 0);
                        $spentSearches += (int)($found['search_requests'] ?? 0);
                        $spendText = ' Cost so far: ' . formatApproxSpend(\HOAKit\AI\AiSpendLedger::requestSpentUsd()) . '.';
                        if ($status === 'admitted') {
                            $summary['admitted']++;
                            $savedSources++;
                            $reportDiscoveryProgress('Verified ' . (string)$found['citation'] . '. ' . $position . '.' . $spendText);
                        } elseif ($status === 'no_authority_found') {
                            $summary['no_authority_found']++;
                            $reportDiscoveryProgress(
                                match ((string)$found['reason_code']) {
                                    'no_verifiable_page' => 'Proposed citation could not be verified on any retrieved page — recorded and using fallback guidance. ',
                                    'citation_set_aside' => 'The only citation found had already been set aside for this subject — recorded and using fallback guidance. ',
                                    'topic_not_governed' => 'This jurisdiction imposes no requirement of this kind — recorded as a finding so it is not searched again. ',
                                    default => 'No official source governs this topic here — recorded and using fallback guidance. ',
                                }
                                    . $position . '.' . $spendText
                            );
                        } else {
                            $summary['blocked']++;
                            if ((string)$found['reason_code'] === 'search_failed') $summary['request_errors']++;
                            if ((string)$found['reason_code'] === 'unreadable_response') $unreadableResponses++;
                            $reportDiscoveryProgress('Search could not complete — recorded for retry. ' . $position . '.' . $spendText);
                        }

                        // Recorded for EVERY outcome, so a timeout or an unverifiable
                        // citation survives the run instead of vanishing with the response.
                        recordTopicDiscoveryStatus($jKey, $layer, $topicLabel, $found, $regimeKey);

                        $lastResult = [
                            'jurisdiction' => $jKey,
                            'topic_key' => $topicLabel . $regimeNote,
                            'outcome' => $status === 'admitted' ? 'admitted' : ($status === 'no_authority_found' ? 'none' : 'failed'),
                            'text' => match (true) {
                                $status === 'admitted' => 'Verified ' . (string)$found['citation']
                                    . ' (' . ((string)($found['authority_tier'] ?? '') === 'secondary' ? 'secondary source' : 'official') . ')',
                                (string)($found['reason_code'] ?? '') === 'topic_not_governed' => 'No such requirement in this jurisdiction',
                                (string)($found['reason_code'] ?? '') === 'no_verifiable_page' => 'Citation found but no page verified it',
                                (string)($found['reason_code'] ?? '') === 'citation_set_aside' => 'Only an already set-aside citation was found',
                                $status === 'no_authority_found' => 'No governing authority found',
                                default => 'Search could not complete (will retry)',
                            },
                            'candidates' => count((array)($found['candidates_tried'] ?? [])),
                        ];

                        $outcomes[] = array_merge($baseOutcome, $found);
                        $processed++;
                    }
                }
            }

            // Once a state has official links, its link pattern can be learned and proven, which
            // is what lets later searches build the official page and existence checks run.
            $urlPatterns = [];
            if (!$canceled) {
                require_once __DIR__ . '/url_pattern_learning.php';
                foreach (array_keys($jurisdictionKeys) as $patternKey) {
                    $reportDiscoveryProgress('Learning how the official site links to each section, and checking the pattern. This makes no change to any source.');
                    $pattern = urlPatternEnsure($client, (string)$patternKey, $layer, true, true);
                    $spentInputTokens += (int)($pattern['usage']['input_tokens'] ?? 0);
                    $spentOutputTokens += (int)($pattern['usage']['output_tokens'] ?? 0);
                    $spentSearches += (int)($pattern['usage']['search_requests'] ?? 0);
                    $urlPatterns[(string)$patternKey] = ['status' => $pattern['status'], 'detail' => $pattern['detail']];

                    // A secondary source is a fallback until an official page is proven: free where the pattern allows,
                    // otherwise a few bounded searches per source per year.
                    require_once __DIR__ . '/official_upgrade.php';
                    $upgrade = officialUpgradeJurisdiction($client, (string)$patternKey, $layer, true, OFFICIAL_UPGRADE_PROBES_PER_RUN, static function (string $activity) use ($reportDiscoveryProgress): void {
                        $reportDiscoveryProgress($activity);
                    });
                    $spentInputTokens += (int)$upgrade['usage']['input_tokens'];
                    $spentOutputTokens += (int)$upgrade['usage']['output_tokens'];
                    $spentSearches += (int)$upgrade['usage']['search_requests'];
                    if ($upgrade['upgraded']) $reportDiscoveryProgress((string)$upgrade['message']);
                }
            }

            clearSourceDiscoveryCancel($progressId);
            saveSourceDiscoveryProgress($progressId, [
                'status' => $canceled ? 'canceled' : 'completed',
                'processed' => $processed,
                'total' => $totalRequested,
                'jurisdiction' => '',
                'topic_key' => '',
                'activity' => '',
                'saved_so_far' => $savedSources,
                'parse_retries' => $parseRetries,
                'url_retries' => $urlRetries,
            ]);

            appendAuditLog('aiSourceDiscovery', [
                'layer' => $layer,
                'jurisdictions' => array_keys($jurisdictionKeys),
                'jurisdiction_count' => count($jurisdictionKeys),
                'topic_count' => count($topics),
                'run_status' => $canceled ? 'canceled' : 'completed',
                'processed' => $processed,
                'total_requested' => $totalRequested,
                'summary' => $summary,
                'caps_reached' => $capsReached,
                'parse_retries' => $parseRetries,
                'unreadable_responses' => $unreadableResponses,
                'url_retries' => $urlRetries,
                'provider' => $client->getProviderName(),
                'model' => $client->resolveEffectiveModel(),
            ]);

            jsonExit([
                'ok' => true,
                'layer' => $layer,
                'run_status' => $canceled ? 'canceled' : 'completed',
                'processed' => $processed,
                'total_requested' => $totalRequested,
                'topics_used' => count($topics),
                'topics_available' => count($availableTopics),
                'topics_truncated' => max(0, count($availableTopics) - count($topics)),
                'summary' => $summary,
                'sources_saved' => $savedSources,
                'caps_reached' => $capsReached,
                'document_admissions' => $documentAdmissions,
                'outcomes' => $outcomes,
                'url_patterns' => $urlPatterns,
            ]);
        }

    case 'previewSourceLibraryBootstrap': {
            requireLegalMaint();
            $layer = ($params['layer'] ?? 'system') === 'author' ? 'author' : 'system';
            $scopeMode = (string)($params['scope_mode'] ?? 'all');
            $countryCode = (string)($params['country_code'] ?? '');
            $selected = is_array($params['jurisdictions'] ?? null) ? $params['jurisdictions'] : [];
            $dataset = (string)($params['dataset'] ?? 'all_queue');

            $plan = buildSourceLibraryBootstrapPlan($layer, $scopeMode, $countryCode, $selected, $dataset);
            if (!empty($plan['error'])) {
                jsonExit(['error' => $plan['error']], 400);
            }

            jsonExit([
                'ok' => true,
                'preview' => true,
                'layer' => $layer,
                'scope_mode' => $scopeMode,
                'dataset' => $dataset,
                'stats' => $plan['stats'] ?? [],
                'summary' => $plan['summary'] ?? [],
                'jurisdiction_summaries' => $plan['jurisdiction_summaries'] ?? [],
                'plan' => $plan['plan'] ?? [],
            ]);
        }

    case 'applySourceLibraryBootstrap': {
            requireLegalMaint();
            $layer = ($params['layer'] ?? 'system') === 'author' ? 'author' : 'system';
            if ($layer === 'system') requireSystemLegalMaint();

            $scopeMode = (string)($params['scope_mode'] ?? 'all');
            $countryCode = (string)($params['country_code'] ?? '');
            $selected = is_array($params['jurisdictions'] ?? null) ? $params['jurisdictions'] : [];
            $dataset = (string)($params['dataset'] ?? 'all_queue');
            $dryRun = !empty($params['dry_run']) && (string)$params['dry_run'] !== '0';

            $plan = buildSourceLibraryBootstrapPlan($layer, $scopeMode, $countryCode, $selected, $dataset);
            if (!empty($plan['error'])) {
                jsonExit(['error' => $plan['error']], 400);
            }

            $apply = applySourceLibraryBootstrapPlan($plan, $layer, $dryRun);
            if (!empty($apply['error'])) {
                jsonExit(['error' => $apply['error']], 500);
            }

            appendAuditLog('sourceLibraryBootstrap' . ($dryRun ? 'PreviewApply' : 'Apply'), [
                'layer' => $layer,
                'scope_mode' => $scopeMode,
                'dataset' => $dataset,
                'dry_run' => $dryRun,
                'jurisdictions_touched' => (int)($apply['jurisdictions_touched'] ?? 0),
                'sources_added' => (int)($apply['sources_added'] ?? 0),
                'sources_merged' => (int)($apply['sources_merged'] ?? 0),
                'write_error_count' => count((array)($apply['write_errors'] ?? [])),
            ]);

            jsonExit([
                'ok' => true,
                'dry_run' => $dryRun,
                'layer' => $layer,
                'scope_mode' => $scopeMode,
                'dataset' => $dataset,
                'stats' => $plan['stats'] ?? [],
                'summary' => $plan['summary'] ?? [],
                'jurisdiction_summaries' => $plan['jurisdiction_summaries'] ?? [],
                'result' => $apply,
            ]);
        }

    default:
        jsonExit(['error' => 'Unknown action: ' . htmlspecialchars($action)], 400);
}

// ============================================================================
// AUDIT LOG (append-only JSONL files, one per month)
// ============================================================================

/**
 * Consolidate completed years of monthly audit logs into yearly archives.
 *
 * Active logs stay as monthly JSONL for the current year.
 * Prior years are appended into /cache/audit/archive/audit-YYYY.jsonl.gz
 * (or .jsonl when zlib is unavailable), then source monthly files are removed.
 */
function maintainAuditLogArchives(): void
{
    $dir = systemBase() . '/cache/audit';
    if (!is_dir($dir)) return;

    $monthlyFiles = glob($dir . '/*.jsonl');
    if (!$monthlyFiles) return;

    $currentYear = (int)date('Y');
    $byYear = [];
    foreach ($monthlyFiles as $f) {
        $base = basename($f);
        if (!preg_match('/^(\d{4})-\d{2}\.jsonl$/', $base, $m)) continue;
        $year = (int)$m[1];
        if ($year >= $currentYear) continue;
        $byYear[$year][] = $f;
    }
    if (empty($byYear)) return;

    $archiveDir = $dir . '/archive';
    if (!is_dir($archiveDir)) {
        @mkdir($archiveDir, 0775, true);
    }

    ksort($byYear);
    foreach ($byYear as $year => $files) {
        sort($files);
        $ok = true;

        if (function_exists('gzopen')) {
            $archivePath = $archiveDir . '/audit-' . $year . '.jsonl.gz';
            $gz = @gzopen($archivePath, 'ab9');
            if ($gz === false) {
                continue;
            }

            foreach ($files as $src) {
                $in = @fopen($src, 'rb');
                if ($in === false) {
                    $ok = false;
                    break;
                }
                while (!feof($in)) {
                    $chunk = fgets($in);
                    if ($chunk === false) break;
                    if (@gzwrite($gz, $chunk) === false) {
                        $ok = false;
                        break;
                    }
                }
                @fclose($in);
                if (!$ok) break;
            }
            @gzclose($gz);
        } else {
            $archivePath = $archiveDir . '/audit-' . $year . '.jsonl';
            $out = @fopen($archivePath, 'ab');
            if ($out === false) {
                continue;
            }

            foreach ($files as $src) {
                $in = @fopen($src, 'rb');
                if ($in === false) {
                    $ok = false;
                    break;
                }
                while (!feof($in)) {
                    $chunk = fgets($in);
                    if ($chunk === false) break;
                    if (@fwrite($out, $chunk) === false) {
                        $ok = false;
                        break;
                    }
                }
                @fclose($in);
                if (!$ok) break;
            }
            @fclose($out);
        }

        if (!$ok) continue;

        foreach ($files as $src) {
            @unlink($src);
        }
    }
}

/**
 * Read a single audit log file newest-first and append matching entries to $out.
 */
function readAuditFileNewestFirst(string $path, bool $isGzip, string $jurisdictionFilter, int $limit, array &$out): void
{
    if (count($out) >= $limit) return;

    $lines = [];
    if ($isGzip) {
        if (!function_exists('gzfile')) return;
        $tmp = @gzfile($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (is_array($tmp)) $lines = $tmp;
    } else {
        $tmp = @file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (is_array($tmp)) $lines = $tmp;
    }
    if (empty($lines)) return;

    for ($i = count($lines) - 1; $i >= 0; $i--) {
        $obj = json_decode($lines[$i], true);
        if (!is_array($obj)) continue;
        if ($jurisdictionFilter !== '') {
            $j = $obj['details']['jurisdiction'] ?? '';
            if ($j !== $jurisdictionFilter) continue;
        }
        $out[] = $obj;
        if (count($out) >= $limit) return;
    }
}

/** Append a single audit entry. Best-effort; never throws on failure. */
function appendAuditLog(string $event, array $details): void
{
    $dir = systemBase() . '/cache/audit';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $path = $dir . '/' . date('Y-m') . '.jsonl';
    $entry = [
        'ts'      => date('c'),
        'uid'     => (int)($_SESSION['uid'] ?? 0),
        'email'   => (string)($_SESSION['user_email'] ?? ''),
        'event'   => $event,
        'details' => $details,
    ];
    @file_put_contents($path, json_encode($entry, JSON_UNESCAPED_SLASHES) . "\n", FILE_APPEND | LOCK_EX);

    // Keep audit storage bounded by consolidating completed years.
    maintainAuditLogArchives();
}

/**
 * Read recent audit entries (most recent first), optionally filtered by jurisdiction.
 * Walks back through monthly files until $limit entries are gathered or files run out.
 */
function readAuditLog(int $limit, string $jurisdictionFilter = ''): array
{
    $dir = systemBase() . '/cache/audit';
    if (!is_dir($dir)) return [];

    maintainAuditLogArchives();

    $files = glob($dir . '/*.jsonl') ?: [];
    rsort($files);  // most recent month first

    $out = [];
    foreach ($files as $f) {
        readAuditFileNewestFirst($f, false, $jurisdictionFilter, $limit, $out);
        if (count($out) >= $limit) return $out;
    }

    // If recent monthly files do not satisfy the limit, continue into yearly archives.
    $archiveDir = $dir . '/archive';
    if (is_dir($archiveDir)) {
        $archives = glob($archiveDir . '/audit-*.jsonl*') ?: [];
        rsort($archives); // newest year first
        foreach ($archives as $a) {
            $isGzip = str_ends_with($a, '.gz');
            readAuditFileNewestFirst($a, $isGzip, $jurisdictionFilter, $limit, $out);
            if (count($out) >= $limit) return $out;
        }
    }

    return $out;
}
