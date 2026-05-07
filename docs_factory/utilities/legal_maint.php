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
    $path = __DIR__ . '/../authorfiles/' . $uid . '/templates/legal_packages';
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
    return is_array($data) ? $data : [];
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
            jsonExit(['ok' => true, 'jurisdiction' => $jKey, 'layer' => $layer]);
        }

    default:
        jsonExit(['error' => 'Unknown action: ' . htmlspecialchars($action)], 400);
}
