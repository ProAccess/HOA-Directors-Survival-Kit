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
 *   getFile           – read a snippet/section file
 *   saveFile          – write to author layer (or system base if permitted)
 *   deleteFile        – delete from author layer (or system base)
 *   getRulesJson      – read rules.json for a jurisdiction
 *   saveRulesJson     – write rules.json
 *   listJurisdictions – all known jurisdictions
 *   listCacheEntries  – AI cache summary
 *   clearCache        – delete AI cache entries
 *   syncManifest      – compare manifest.json to disk; return delta
 *   getManifest       – return full manifest.json
 *   createJurisdiction      – create a new jurisdiction (optionally seeded from another)
 *
 *   --- Admin dashboard (Phase 1) ---
 *   getReviewStatus         – per-jurisdiction last_verified / next_review_due summary
 *   getCoverageMatrix       – topic_key × jurisdiction matrix of snippet/section presence
 *   markSourceVerified      – stamp one source's last_verified date
 *   markJurisdictionVerified – stamp top-level last_verified, bump version
 *   recordAttorneyReview    – append attorney-review event to audit log
 *   getAuditLog             – read recent audit log entries
 *   getCacheStats           – cache file count / total bytes / oldest&newest mtime
 */

session_start();
error_reporting(0);
ini_set('display_errors', 0);

include_once('../config.php');
require_once __DIR__ . '/../../vendor/autoload.php';

require_once __DIR__ . '/../src/LegalPackageResolver.php';

use HOAKit\LegalPackageResolver;

header('Content-Type: application/json; charset=utf-8');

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

    // One-time migration: if legacy path exists and new path doesn't, move it.
    $legacy = __DIR__ . '/../authorfiles/' . $uid . '/templates/legal_packages';
    if (!is_dir($path) && is_dir($legacy)) {
        @rename($legacy, $path);
    }

    if (!is_dir($path)) {
        mkdir($path, 0775, true);
    }
    return realpath($path) ?: $path;
}

/**
 * Resolve a relative topic path (e.g. "jurisdictions/us/ca/fiduciary/standard_of_care.snippet.md")
 * against a layer base and verify it stays within that base.
 */
function safePath(string $base, string $relative): string|false
{
    // Strip traversal characters
    $relative = str_replace('..', '', $relative);
    $relative = ltrim($relative, '/');
    $full = $base . '/' . $relative;
    $real = realpath($full);
    // For files that don't exist yet, check the directory is safe
    if ($real === false) {
        $dir = realpath(dirname($full));
        if ($dir === false) return false;
        $real = $dir . '/' . basename($full);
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

function loadRulesJson(string $jKey, string $layer): array
{
    $base = $layer === 'system' ? systemBase() : authorBase();
    $path = $base . '/jurisdictions/' . $jKey . '/rules.json';
    if (!file_exists($path)) return [];
    $data = json_decode(file_get_contents($path), true);
    if (!is_array($data)) return [];

    // Normalize sources to a uniform object shape so consumers can rely on it.
    // Backward-compatible: legacy rules.json files use an array of citation strings;
    // newer files use an array of { citation, url, last_verified, last_change_check,
    // content_hash, notes } objects. Either is accepted on read.
    if (isset($data['sources']) && is_array($data['sources'])) {
        $data['sources'] = array_map(function ($s) {
            if (is_string($s)) {
                return [
                    'citation'          => $s,
                    'url'               => '',
                    'last_verified'     => '',
                    'last_change_check' => '',
                    'content_hash'      => '',
                    'notes'             => '',
                ];
            }
            if (is_array($s)) {
                return [
                    'citation'          => (string)($s['citation'] ?? ''),
                    'url'               => (string)($s['url'] ?? ''),
                    'last_verified'     => (string)($s['last_verified'] ?? ''),
                    'last_change_check' => (string)($s['last_change_check'] ?? ''),
                    'content_hash'      => (string)($s['content_hash'] ?? ''),
                    'notes'             => (string)($s['notes'] ?? ''),
                ];
            }
            return ['citation' => '', 'url' => '', 'last_verified' => '', 'last_change_check' => '', 'content_hash' => '', 'notes' => ''];
        }, $data['sources']);
    }

    return $data;
}

/** Return list of all known jurisdiction keys from manifest + authorfiles on disk */
function allJurisdictions(): array
{
    $manifest = loadManifest();
    $known = array_keys($manifest['supported_jurisdictions'] ?? []);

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
        $result[] = [
            'key'   => $jKey,
            'label' => $labels[$jKey] ?? $jKey,
        ];
    }

    // Sort: 'global/default' first, then any '*/default' fallbacks (alphabetized
    // by country), then specific jurisdictions alphabetized by display label.
    // This puts the broadest/most-frequently-used items at the top of dropdowns
    // and tables instead of forcing the user to scroll past every state.
    usort($result, function ($a, $b) {
        $rank = function ($k) {
            if ($k === 'global/default') return 0;
            if (str_ends_with($k, '/default')) return 1;
            return 2;
        };
        $ra = $rank($a['key']);
        $rb = $rank($b['key']);
        if ($ra !== $rb) return $ra <=> $rb;
        // Tie-break: alphabetical by jurisdiction key for default tier,
        // alphabetical by label for specific jurisdictions.
        if ($ra === 1) return strcasecmp($a['key'], $b['key']);
        return strcasecmp($a['label'], $b['label']);
    });

    return $result;
}

/** Derive the user's "own" jurisdiction from their profile state */
function ownJurisdiction(array $params = []): string
{
    // 1. state_abbr passed directly from JS (most reliable — profile already loaded client-side).
    $stateAbbr = trim((string)($params['state_abbr'] ?? ''));
    if ($stateAbbr !== '') {
        $jKey = LegalPackageResolver::jurisdictionKey($stateAbbr);
        $_SESSION['own_jurisdiction'] = $jKey;
        return $jKey;
    }

    // 2. Cached in session from a previous save or call.
    if (!empty($_SESSION['own_jurisdiction'])) {
        return $_SESSION['own_jurisdiction'];
    }

    // 3. state_abbr already in session (set by convert_md.php or save_json_profile.php).
    if (!empty($_SESSION['state_abbr'])) {
        $jKey = LegalPackageResolver::jurisdictionKey($_SESSION['state_abbr']);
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
function buildContentInventory(string $jKey, string $suffix): array
{
    $manifest  = loadManifest();
    $categories = $manifest['topic_categories'] ?? [];
    $sBase = systemBase() . '/jurisdictions';
    $aBase = authorBase() . '/jurisdictions';

    // Resolution chain (author preferred)
    // country/region e.g. us/ca → country/default e.g. us/default → global/default
    [$country, $region] = explode('/', $jKey . '/') + ['', ''];
    $chain = [
        'author:'   . $jKey                            => $aBase . '/' . $jKey,
        'author:'   . ($country ? $country . '/default' : '') => $aBase . '/' . ($country ? $country . '/default' : ''),
        'author:global/default'                        => $aBase . '/global/default',
        'system:'   . $jKey                            => $sBase . '/' . $jKey,
        'system:'   . ($country ? $country . '/default' : '') => $sBase . '/' . ($country ? $country . '/default' : ''),
        'system:global/default'                        => $sBase . '/global/default',
    ];

    $inventory = [];
    foreach ($categories as $cat => $catData) {
        $keys = array_keys($catData['topic_keys'] ?? []);
        foreach ($keys as $sub) {
            $topicKey = $cat . '/' . $sub;
            $filename = $sub . $suffix;
            $found    = null;
            $tier     = null;
            foreach ($chain as $tierLabel => $dir) {
                if (!$dir) continue;
                $candidate = $dir . '/' . $cat . '/' . $filename;
                if (file_exists($candidate)) {
                    $found = $candidate;
                    $tier  = $tierLabel;
                    break;
                }
            }
            $inventory[] = [
                'topic_key'   => $topicKey,
                'category'    => $cat,
                'sub_key'     => $sub,
                'description' => $catData['topic_keys'][$sub] ?? '',
                'found'       => $found !== null,
                'tier'        => $tier,          // e.g. "author:us/ca" or "system:global/default"
                'full_path'   => $found,         // absolute path on server (not sent to client)
                'has_author'  => file_exists($aBase . '/' . $jKey . '/' . $cat . '/' . $filename),
            ];
        }
    }
    return $inventory;
}

// ============================================================================
// REQUEST ROUTING
// ============================================================================

$raw    = file_get_contents('php://input');
$params = json_decode($raw, true);
if (!is_array($params)) $params = [];

// Merge GET params too (for simple tests)
$params = array_merge($_GET, $_POST, $params);

$action = $params['action'] ?? '';

switch ($action) {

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

    case 'listContent': {
            requireLegalMaint();
            $jKey  = preg_replace('/[^a-z0-9_\-\/]/', '', $params['jurisdiction'] ?? 'us/default');
            $type  = ($params['type'] ?? 'snippet') === 'section' ? '.section.md' : '.snippet.md';
            $items = buildContentInventory($jKey, $type);
            // Strip server-side full_path before sending to client
            $safe = array_map(function ($item) {
                unset($item['full_path']);
                return $item;
            }, $items);
            jsonExit(['items' => $safe, 'jurisdiction' => $jKey]);
        }

    case 'getFile': {
            requireLegalMaint();
            $jKey    = preg_replace('/[^a-z0-9_\-\/]/', '', $params['jurisdiction'] ?? '');
            $topicKey = $params['topic_key'] ?? '';       // e.g. fiduciary/standard_of_care
            $suffix  = ($params['type'] ?? 'snippet') === 'section' ? '.section.md' : '.snippet.md';
            $layer   = ($params['layer'] ?? 'author') === 'system' ? 'system' : 'author';

            if ($layer === 'system' && empty($_SESSION['enable_system_legal_maint']) && empty($_SESSION['enable_legal_maint'])) {
                jsonExit(['error' => 'Permission denied.'], 403);
            }

            $base  = $layer === 'system' ? systemBase() : authorBase();
            $parts = explode('/', $topicKey);
            if (count($parts) !== 2) jsonExit(['error' => 'Invalid topic_key format.'], 400);
            [$cat, $sub] = $parts;
            $rel   = 'jurisdictions/' . $jKey . '/' . $cat . '/' . $sub . $suffix;
            $full  = safePath($base, $rel);

            if ($full === false || !file_exists($full)) {
                jsonExit(['content' => '', 'exists' => false]);
            }
            jsonExit(['content' => file_get_contents($full), 'exists' => true, 'layer' => $layer]);
        }

    case 'getRulesJson': {
            requireLegalMaint();
            $jKey  = preg_replace('/[^a-z0-9_\-\/]/', '', $params['jurisdiction'] ?? '');
            $layer = ($params['layer'] ?? 'system') === 'author' ? 'author' : 'system';
            jsonExit(['rules' => loadRulesJson($jKey, $layer), 'jurisdiction' => $jKey, 'layer' => $layer]);
        }

        // ── WRITE ACTIONS (require legal_maint, system writes require system flag) ─

    case 'saveFile': {
            requireLegalMaint();
            $jKey     = preg_replace('/[^a-z0-9_\-\/]/', '', $params['jurisdiction'] ?? '');
            $topicKey = $params['topic_key'] ?? '';
            $suffix   = ($params['type'] ?? 'snippet') === 'section' ? '.section.md' : '.snippet.md';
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
            $rel   = 'jurisdictions/' . $jKey . '/' . $cat . '/' . $sub . $suffix;
            $full  = safePath($base, $rel);
            if ($full === false) jsonExit(['error' => 'Invalid path.'], 400);

            if (file_put_contents($full, $content) === false) {
                jsonExit(['error' => 'Write failed. Check directory permissions.'], 500);
            }
            jsonExit(['ok' => true, 'layer' => $layer, 'path' => $rel]);
        }

    case 'deleteFile': {
            requireLegalMaint();
            $jKey     = preg_replace('/[^a-z0-9_\-\/]/', '', $params['jurisdiction'] ?? '');
            $topicKey = $params['topic_key'] ?? '';
            $suffix   = ($params['type'] ?? 'snippet') === 'section' ? '.section.md' : '.snippet.md';
            $layer    = ($params['layer'] ?? 'author') === 'system' ? 'system' : 'author';

            if ($layer === 'system') requireSystemLegalMaint();

            $parts = explode('/', $topicKey);
            if (count($parts) !== 2) jsonExit(['error' => 'Invalid topic_key format.'], 400);
            [$cat, $sub] = $parts;

            $base = $layer === 'system' ? systemBase() : authorBase();
            $rel  = 'jurisdictions/' . $jKey . '/' . $cat . '/' . $sub . $suffix;
            $full = safePath($base, $rel);
            if ($full === false || !file_exists($full)) jsonExit(['error' => 'File not found.'], 404);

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
            foreach ($allowed as $k) {
                if (array_key_exists($k, $rules)) $existing[$k] = $rules[$k];
            }
            file_put_contents($path, json_encode($existing, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            jsonExit(['ok' => true, 'rules' => $existing]);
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
                foreach (glob($base . '/*/*/*.{snippet,section}.md', GLOB_BRACE) as $file) {
                    $rel   = str_replace($base . '/', '', $file);
                    // rel = jurisdiction/cat/sub.snippet.md  or country/region/cat/sub.section.md
                    $parts = explode('/', $rel);
                    if (count($parts) >= 4) {
                        $cat = $parts[count($parts) - 2];
                        $sub = preg_replace('/\.(snippet|section)\.md$/', '', $parts[count($parts) - 1]);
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
            file_put_contents($dir . '/rules.json', json_encode($rules, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            // Optionally seed by copying from us/default (system layer only) when requested.
            $seedFrom = preg_replace('/[^a-z0-9_\-\/]/', '', $params['seed_from'] ?? '');
            if ($seedFrom) {
                $sBase = systemBase() . '/jurisdictions/' . $seedFrom;
                if (is_dir($sBase)) {
                    foreach (glob($sBase . '/*/*.{snippet,section}.md', GLOB_BRACE) as $src) {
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

        // ── ADMIN DASHBOARD ACTIONS (Phase 1: coverage, sources, audit, cache stats)

    case 'getReviewStatus': {
            requireLegalMaint();
            $today = new DateTimeImmutable('today');
            $rows  = [];
            foreach (allJurisdictions() as $j) {
                $jKey = $j['key'];
                $sys  = loadRulesJson($jKey, 'system');
                $auth = loadRulesJson($jKey, 'author');
                foreach (['system' => $sys, 'author' => $auth] as $layer => $rules) {
                    if (!$rules) continue;
                    $due = $rules['next_review_due'] ?? '';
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
                    $rows[] = [
                        'jurisdiction'        => $jKey,
                        'jurisdiction_label'  => $rules['jurisdiction_label'] ?? $j['label'],
                        'layer'               => $layer,
                        'version'             => $rules['version'] ?? '',
                        'last_verified'       => $rules['last_verified'] ?? '',
                        'next_review_due'     => $due,
                        'days_until_due'      => $daysUntilDue,
                        'status'              => $status,
                        'source_count'        => is_array($rules['sources'] ?? null) ? count($rules['sources']) : 0,
                    ];
                }
            }
            // Sort: overdue first, then due_soon, upcoming, current; within
            // each status, defaults (global/default, */default) before specific
            // jurisdictions; ties by jurisdiction label.
            $statusRank = ['overdue' => 0, 'due_soon' => 1, 'upcoming' => 2, 'current' => 3, 'unknown' => 4];
            $jurisRank  = function ($k) {
                if ($k === 'global/default') return 0;
                if (str_ends_with($k, '/default')) return 1;
                return 2;
            };
            usort($rows, function ($a, $b) use ($statusRank, $jurisRank) {
                $r = ($statusRank[$a['status']] ?? 9) <=> ($statusRank[$b['status']] ?? 9);
                if ($r !== 0) return $r;
                $jr = $jurisRank($a['jurisdiction']) <=> $jurisRank($b['jurisdiction']);
                if ($jr !== 0) return $jr;
                return strcasecmp($a['jurisdiction_label'], $b['jurisdiction_label']);
            });
            jsonExit(['rows' => $rows, 'as_of' => $today->format('Y-m-d')]);
        }

    case 'getCoverageMatrix': {
            requireLegalMaint();
            // Build a topic_key × jurisdiction matrix showing where each cell is found.
            $manifest   = loadManifest();
            $categories = $manifest['topic_categories'] ?? [];
            $topicKeys  = [];
            foreach ($categories as $cat => $catData) {
                foreach (($catData['topic_keys'] ?? []) as $sub => $desc) {
                    $topicKeys[] = ['key' => $cat . '/' . $sub, 'category' => $cat, 'sub' => $sub, 'description' => $desc];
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
                    $cell = ['snippet' => null, 'section' => null];
                    foreach (['author' => $aBase, 'system' => $sBase] as $layer => $base) {
                        foreach (['snippet', 'section'] as $kind) {
                            if ($cell[$kind] !== null) continue;          // first hit wins
                            $f = $base . '/' . $jKey . '/' . $t['category'] . '/' . $t['sub'] . '.' . $kind . '.md';
                            if (file_exists($f)) {
                                $cell[$kind] = $layer;
                            }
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
            if ($layer === 'system') requireSystemLegalMaint();
            if (!$jKey || $idx < 0) jsonExit(['error' => 'Missing jurisdiction or source_index.'], 400);

            $base = $layer === 'system' ? systemBase() : authorBase();
            $path = $base . '/jurisdictions/' . $jKey . '/rules.json';
            if (!file_exists($path)) jsonExit(['error' => 'rules.json not found.'], 404);

            $existing = json_decode(file_get_contents($path), true) ?? [];
            $sources  = $existing['sources'] ?? [];
            if (!isset($sources[$idx])) jsonExit(['error' => 'Source index out of range.'], 400);

            // If legacy string source, promote to object first.
            if (is_string($sources[$idx])) {
                $sources[$idx] = ['citation' => $sources[$idx], 'url' => '', 'last_verified' => '', 'last_change_check' => '', 'content_hash' => '', 'notes' => ''];
            }
            $sources[$idx]['last_verified'] = date('Y-m-d');
            $existing['sources'] = $sources;
            file_put_contents($path, json_encode($existing, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            appendAuditLog('markSourceVerified', [
                'jurisdiction' => $jKey,
                'layer'        => $layer,
                'source_index' => $idx,
                'citation'     => $sources[$idx]['citation'] ?? '',
            ]);
            jsonExit(['ok' => true, 'last_verified' => $sources[$idx]['last_verified']]);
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
            $existing['last_verified'] = date('Y-m-d');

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
            file_put_contents($path, json_encode($existing, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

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

    default:
        jsonExit(['error' => 'Unknown action: ' . htmlspecialchars($action)], 400);
}

// ============================================================================
// AUDIT LOG (append-only JSONL files, one per month)
// ============================================================================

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
}

/**
 * Read recent audit entries (most recent first), optionally filtered by jurisdiction.
 * Walks back through monthly files until $limit entries are gathered or files run out.
 */
function readAuditLog(int $limit, string $jurisdictionFilter = ''): array
{
    $dir = systemBase() . '/cache/audit';
    if (!is_dir($dir)) return [];
    $files = glob($dir . '/*.jsonl');
    if (!$files) return [];
    rsort($files);  // most recent month first

    $out = [];
    foreach ($files as $f) {
        $lines = @file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (!$lines) continue;
        // Read this file's lines newest-first
        for ($i = count($lines) - 1; $i >= 0; $i--) {
            $obj = json_decode($lines[$i], true);
            if (!is_array($obj)) continue;
            if ($jurisdictionFilter !== '') {
                $j = $obj['details']['jurisdiction'] ?? '';
                if ($j !== $jurisdictionFilter) continue;
            }
            $out[] = $obj;
            if (count($out) >= $limit) return $out;
        }
    }
    return $out;
}
