<?php
/* ========================================================================
   ADMIN_LEGAL_PACKAGES.PHP — LEGAL PACKAGE ADMINISTRATION
   ========================================================================

   Phase 1 dashboard (linked from admin.php below the User Permissions section).
   Provides:
     • Annual review banner (overdue / due-soon jurisdictions)
     • Coverage matrix (topic × jurisdiction)
     • Source links editor with per-source "verified now" stamping
     • Cache statistics + clear button
     • Audit log viewer
     • Jurisdiction-level "verified now" / "verified by attorney" actions
     • New-jurisdiction wizard (optional seeding from us/default)

   All operations route through /docs_factory/utilities/legal_maint.php which
   already enforces $_SESSION['enable_legal_maint'] and (for system-tier writes)
   $_SESSION['enable_system_legal_maint'].

    This page is admin-gated by users.user_type role code (same as admin.php).
   ======================================================================== */

error_reporting(E_ALL);
ini_set('display_errors', 1);

if (session_status() === PHP_SESSION_NONE) session_start();

include_once("../docs_factory/config.php");
include_once("../hoa_kit_db.php");
require_once("../vendor/autoload.php");

// These values are normally supplied by config.php; initialize local fallbacks so
// static analysis and partially configured CLI/page loads have a defined value.
$source_review_schedule = isset($source_review_schedule) && is_array($source_review_schedule)
    ? $source_review_schedule
    : [];
$url_path_kit_images = isset($url_path_kit_images) ? (string)$url_path_kit_images : '';

use HOAKit\Db;

// ---- Auth: admin role, OR any user with legal-maint or system-legal-maint ----
// NOTE: admin.php (user management, site stats) remains admin-role-only.
// This page is a content-editing tool, not a site-admin tool.
if (!isset($_SESSION['login']) || !$_SESSION['login']) {
    $_SESSION['intended_url'] = $_SERVER['REQUEST_URI'];
    header("Location: /pages/login.php");
    exit;
}
$_is_admin_role   = isset($_SESSION['user_type']) && (int)$_SESSION['user_type'] === USER_TYPE_ADMIN;
$_has_legal_maint = !empty($_SESSION['enable_legal_maint']) || !empty($_SESSION['enable_system_legal_maint']);
if (!$_is_admin_role && !$_has_legal_maint) {
    header("Location: /pages/profiler_form.php");
    exit;
}

// Admin gets both flags automatically; legal-maint users keep their own flags.
if ($_is_admin_role) {
    $_SESSION['enable_legal_maint']        = 1;
    $_SESSION['enable_system_legal_maint'] = 1;
}

$has_system_legal_maint = !empty($_SESSION['enable_system_legal_maint']);

$current_user_state_abbr = strtolower(trim((string)($_SESSION['state_abbr'] ?? $_SESSION['state_abr'] ?? '')));
if ($current_user_state_abbr === '' && !empty($_SESSION['uid'])) {
    $stateRow = Db::fetchOne('SELECT state_abr FROM user_info WHERE uid = ? LIMIT 1', [(int)$_SESSION['uid']]);
    if ($stateRow !== null) {
        $current_user_state_abbr = strtolower(trim((string)($stateRow['state_abr'] ?? '')));
        if ($current_user_state_abbr !== '') {
            $_SESSION['state_abbr'] = $current_user_state_abbr;
            $_SESSION['state_abr'] = $current_user_state_abbr;
        }
    }
}

// SOFT DEPRECATION FLAG: Coverage Matrix tab button is hidden by default while
// Edit Content parity is validated in production workflows.
// Keep this pane/functions intact for now; full removal should happen only after
// the checklist notes near the Coverage pane + tab wiring are completed.
$show_coverage_matrix_tab = false;

$source_review_schedule_cfg = $source_review_schedule;
$srAnchorMonth = (int)($source_review_schedule_cfg['anchor_month'] ?? 1);
$srAnchorDay = (int)($source_review_schedule_cfg['anchor_day'] ?? 1);
$srWindowStartMonth = (int)($source_review_schedule_cfg['window_start_month'] ?? 10);
$srWindowStartDay = (int)($source_review_schedule_cfg['window_start_day'] ?? 1);
$srPostAnchorGraceDays = max(0, (int)($source_review_schedule_cfg['post_anchor_grace_days'] ?? 45));

if ($srAnchorMonth < 1 || $srAnchorMonth > 12) $srAnchorMonth = 1;
if ($srWindowStartMonth < 1 || $srWindowStartMonth > 12) $srWindowStartMonth = 10;
$srAnchorDay = max(1, min($srAnchorDay, cal_days_in_month(CAL_GREGORIAN, $srAnchorMonth, 2001)));
$srWindowStartDay = max(1, min($srWindowStartDay, cal_days_in_month(CAL_GREGORIAN, $srWindowStartMonth, 2001)));

$srAnchorBase = DateTimeImmutable::createFromFormat('Y-n-j', '2001-' . $srAnchorMonth . '-' . $srAnchorDay) ?: new DateTimeImmutable('2001-01-01');
$srWindowStartBase = DateTimeImmutable::createFromFormat('Y-n-j', '2001-' . $srWindowStartMonth . '-' . $srWindowStartDay) ?: new DateTimeImmutable('2001-10-01');
$srWindowEndBase = $srAnchorBase->modify('+' . $srPostAnchorGraceDays . ' days');
$srVerificationWindowText = $srWindowStartBase->format('M j') . ' to ' . $srWindowEndBase->format('M j');

$endpoint = '/docs_factory/utilities/legal_maint.php';
$depRepoRoot = realpath(__DIR__ . '/..') ?: '';
$depPathRoots = [
    'author' => $depRepoRoot . '/docs_factory/authorfiles/' . (int)($_SESSION['uid'] ?? 0) . '/templates',
    'system' => $depRepoRoot . '/docs_factory/publications/authors/' . OUR_AUTHOR_ID . '/templates',
];

/**
 * Build authoritative template-variable groups from docs_factory/formfields.json.
 * These are the same profile field keys authors use in template expressions.
 */
function buildAuthoritativeVariableGroups(string $formfieldsPath): array
{
    if (!is_file($formfieldsPath)) return [];
    $raw = @file_get_contents($formfieldsPath);
    if ($raw === false) return [];
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) return [];

    $groups = [];
    foreach ($decoded as $sectionKey => $sectionDef) {
        if (!is_array($sectionDef)) continue;
        if (strcasecmp((string)$sectionKey, 'setup') === 0) continue;
        $label = trim((string)($sectionDef['section_descrip'] ?? $sectionDef['section_name'] ?? $sectionKey));
        if (strcasecmp($label, 'setup') === 0) continue;
        if ($label === '') $label = (string)$sectionKey;

        $varsByValue = [];
        foreach ($sectionDef as $fieldKey => $fieldDef) {
            if (!is_string($fieldKey) || !is_array($fieldDef)) continue;
            if (!array_key_exists('type', $fieldDef)) continue;
            if (str_starts_with($fieldKey, 'section_') || str_starts_with($fieldKey, '_')) continue;
            $value = '{' . $fieldKey . '}';
            $description = trim((string)($fieldDef['hlpMsg'] ?? $fieldDef['helpMsg'] ?? ''));
            $example = '';
            if (array_key_exists('default_value', $fieldDef) && is_scalar($fieldDef['default_value'])) {
                $example = trim((string)$fieldDef['default_value']);
            }
            $varsByValue[$value] = [
                'value' => $value,
                'description' => $description,
                'example' => $example,
            ];
        }

        $vars = array_values($varsByValue);
        usort($vars, function ($a, $b) {
            return strnatcasecmp((string)($a['value'] ?? ''), (string)($b['value'] ?? ''));
        });
        if (!empty($vars)) {
            $groups[] = [
                'label' => $label,
                'options' => $vars,
            ];
        }
    }

    return $groups;
}

$ecVariableGroups = buildAuthoritativeVariableGroups($depRepoRoot . '/docs_factory/formfields.json');
$ecVariableGroupsJson = json_encode($ecVariableGroups, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
if ($ecVariableGroupsJson === false) $ecVariableGroupsJson = '[]';
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <title>Jurisdiction Context Engine — Admin</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="stylesheet" href="../css/bootstrap-4.4.1.css">
    <link rel="stylesheet" href="https://use.fontawesome.com/releases/v5.15.4/css/all.css">
    <style>
        body {
            font-size: 14px;
            padding-bottom: 60px;
        }

        /* Force upright (non-italic) for all tables on this admin page,
           overriding any italic table styling inherited from the site stylesheet. */
        table,
        table th,
        table td,
        table thead,
        table tbody,
        table tr {
            font-style: normal;
        }

        .lp-page-head {
            background: #2c3e50;
            color: #fff;
            padding: 18px 24px;
            margin-bottom: 18px;
        }

        .lp-page-head h1 {
            margin: 0;
            font-size: 1.5rem;
        }

        .lp-page-head a {
            color: #aed6f1;
        }

        .lp-banner {
            padding: 10px 16px;
            border-radius: 6px;
            margin-bottom: 16px;
        }

        .lp-banner.overdue {
            background: #fdecea;
            border: 1px solid #f5b7b1;
            color: #922b21;
        }

        .lp-banner.due_soon {
            background: #fef9e7;
            border: 1px solid #f9e79f;
            color: #7d6608;
        }

        .lp-banner.upcoming {
            background: #ebf5fb;
            border: 1px solid #aed6f1;
            color: #1b4f72;
        }

        .lp-banner.current {
            background: #eafaf1;
            border: 1px solid #a9dfbf;
            color: #186a3b;
        }

        .lp-status-pill {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            height: 22px;
            padding: 2px 8px;
            border-radius: 10px;
            font-size: 0.78em;
            font-weight: 600;
            line-height: 1;
            vertical-align: middle;
            text-transform: uppercase;
        }

        /* Bootstrap's .text-warning (#ffc107) is too light to read as body text on a
           white background. Use this for warning messages meant to be read, not just
           decorative icons/badges. */
        .text-warning-readable {
            color: #725b00 !important;
        }

        .lp-status-overdue {
            background: #c0392b;
            color: #fff;
        }

        .lp-status-due_soon {
            background: #d4ac0d;
            color: #fff;
        }

        .lp-status-upcoming {
            background: #2980b9;
            color: #fff;
        }

        .lp-status-current {
            background: #27ae60;
            color: #fff;
        }

        .lp-status-unknown {
            background: #95a5a6;
            color: #fff;
        }

        /* Health is a separate fact from Review (the review schedule): whether the sources
           already on file have a known problem. Fixed pill width regardless of digit count,
           unlike Review's text label, so the column does not jump around as counts change.
           OK deliberately has NO pill background (just a bare green checkmark)
           so the problem pills are what draws the eye. */
        .lp-health-ok {
            color: #27ae60;
            font-size: 1.05em;
        }

        .lp-health-empty {
            color: #adb5bd;
            font-size: 1.05em;
        }

        .lp-health-pill {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 4px;
            min-width: 40px;
            height: 22px;
            padding: 2px 6px;
            border-radius: 10px;
            font-size: 0.78em;
            font-weight: 600;
            line-height: 1;
            vertical-align: middle;
        }

        .lp-health-pill-blocking {
            background: #c0392b;
            color: #fff;
        }

        .lp-health-pill-review {
            background: #d4ac0d;
            color: #fff;
        }

        .lp-health-pill-info {
            background: #eef1f3;
            color: #495057;
            border: 1px solid #dee2e6;
        }

        .lp-health-pill-ok {
            background: #d5f5e3;
            color: #1d6f42;
        }

        .lp-health-pill-unloaded {
            background: #f1f3f5;
            color: #adb5bd;
            border: 1px solid #e9ecef;
        }

        .lp-alignment-pill {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 34px;
            height: 22px;
            padding: 2px 8px;
            border-radius: 999px;
            color: #fff;
            font-size: 0.82em;
            font-weight: 700;
            line-height: 1;
            vertical-align: middle;
        }

        .lp-alignment-green {
            background: #27ae60;
        }

        .lp-alignment-mid {
            background: #adb5bd;
        }

        .lp-alignment-dark {
            /* background: #6c757d; */
            background: #87929b;
        }

        .lp-alignment-light {
            background: #ced4da;
        }

        .lp-alignment-very-light {
            background: #dee2e6;
        }

        /* Semicircular 0-100% gauge (design reference: docs_factory/images/gauge.svg).
           Gray by default, never a warning color: a low value is not a defect. */
        .lp-gauge {
            display: inline-block;
            width: 48px;
            height: 24px;
            vertical-align: middle;
            fill: currentColor;
            color: #6c757d;
        }

        .lp-gauge-track {
            opacity: .2;
        }

        .lp-gauge-band {
            opacity: .4;
        }

        .lp-gauge-green {
            color: #27ae60;
        }

        .lp-gauge-tick {
            stroke: #fff;
            stroke-width: 16;
        }

        .lp-gauge-hub {
            fill: #fff;
        }

        .lp-gauge-base {
            stroke: currentColor;
            stroke-width: 16;
        }

        /* SVG user units (viewBox is ~8.5 units per rendered px), not screen px. */
        .lp-gauge-value {
            fill: #343a40;
            font-size: 84px;
            font-weight: 700;
        }

        /* Readiness = per-topic Adaptive Topic lifecycle, shown as counts so the states
           that need action stay legible. A 60px stacked bar could not render one topic
           out of 35 (1.71px), which is exactly the case an operator must act on. */
        .lp-readiness-wrap {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            white-space: nowrap;
        }

        .lp-ready-tag {
            font-size: 0.76em;
            font-weight: 600;
            padding: 1px 6px;
            border-radius: 999px;
            border: 1px solid transparent;
        }

        .lp-ready-tag-amber {
            background: #fdf3e0;
            color: #8a6116;
            border-color: #f0d9ad;
        }

        .lp-ready-tag-blue {
            background: #e8f1fc;
            color: #1f5c9e;
            border-color: #c3d9f2;
        }

        .lp-ready-tag-gray {
            background: #f1f3f5;
            color: #6c757d;
            border-color: #dee2e6;
        }

        .lp-cell {
            width: 18px;
            height: 18px;
            display: inline-block;
            border-radius: 4px;
            margin-right: 0;
            vertical-align: middle;
        }

        .lp-cell-button {
            border: 0;
            padding: 0;
            background: transparent;
            cursor: pointer;
            position: relative;
        }

        .lp-cell-button:focus {
            outline: 2px solid #5dade2;
            outline-offset: 2px;
        }

        /* Flags an existing Adaptive Topic whose topic has no AI/manually confirmed source. */
        .lp-cell-button.no-source-confirmed::after {
            content: '';
            position: absolute;
            top: -2px;
            right: -2px;
            width: 7px;
            height: 7px;
            border-radius: 50%;
            background: #dc3545;
            border: 1px solid #fff;
        }

        .lp-cell.level-local {
            background: <?php echo $color_dark_norm; ?>;
        }

        .lp-cell.level-us-default {
            background: <?php echo $color_medium_norm; ?>;
        }

        .lp-cell.level-global-default {
            background: <?php echo substr($color_light_norm, 0, 7); ?>;
        }

        .lp-cell.empty {
            background: #ecf0f1;
            border: 1px solid #d6dbdf;
        }

        .cep-level-btn {
            color: #fff;
            border: 1px solid transparent;
            opacity: 0.72;
        }

        .cep-level-btn.active {
            opacity: 1;
            box-shadow: 0 0 0 2px #5dade2;
        }

        .cep-level-btn.level-local {
            background: <?php echo $color_dark_norm; ?>;
        }

        .cep-level-btn.level-us-default {
            background: <?php echo $color_medium_norm; ?>;
        }

        .cep-level-btn.level-global-default {
            background: <?php echo substr($color_light_norm, 0, 7); ?>;
        }

        .cep-level-btn.na {
            background: #ecf0f1;
            color: #6c757d;
            border: 1px solid #d6dbdf;
            opacity: 1;
        }

        /* Stacked Language Review sections, one per jurisdiction level. */
        .ec-review-level {
            border: 1px solid <?php echo $color_border_dark; ?>;
            border-left: 6px solid #d6dbdf;
            border-radius: 4px;
            margin-top: 12px;
            background: #fff;
        }

        .ec-review-level.level-local {
            border-left-color: <?php echo $color_dark_norm; ?>;
        }

        .ec-review-level.level-us-default {
            border-left-color: <?php echo $color_medium_norm; ?>;
        }

        .ec-review-level.level-global-default {
            border-left-color: <?php echo substr($color_light_norm, 0, 7); ?>;
        }

        .ec-review-level-head {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 8px;
            padding: 6px 10px;
            background: #f6f8f9;
            border-bottom: 1px solid <?php echo $color_border_dark; ?>;
            font-size: 0.88em;
            cursor: pointer;
        }

        .ec-review-level-caret {
            font-size: 1.4em;
            width: 1em;
            text-align: center;
            color: #8b5e3c;
        }

        .ec-review-level-summary {
            margin-left: auto;
            font-size: 0.95em;
            font-weight: 700;
            border-radius: 4px;
            padding: 3px 8px;
            background: #eceff0;
            color: #495057;
            border: 1px solid #d6dbdf;
        }

        .ec-review-level-summary.cached {
            background: #e8f2ff;
            color: <?php echo $color_dark_norm; ?>;
            border-color: <?php echo $color_medium_norm; ?>;
        }

        .ec-review-level-summary.action-needed {
            background: #fff8e8;
            color: #8b5e3c;
            border-color: #d29a52;
        }

        .ec-review-level-summary.error {
            background: #fff2f3;
            color: #721c24;
            border-color: #dc3545;
        }

        .ec-review-level-summary.complete {
            background: #eefaf3;
            color: #1d6b3a;
            border-color: #2ecc71;
        }

        .ec-review-level-outcome {
            border: 1px solid #ffe0a3;
            border-left: 5px solid #f0ad4e;
            border-radius: 4px;
            background: #fff8e8;
            color: #5f4712;
            padding: 8px 10px;
            margin: 8px 0;
            font-size: 0.9em;
        }

        .ec-review-level-outcome.error {
            border-color: #f5c6cb;
            border-left-color: #dc3545;
            background: #fff2f3;
            color: #721c24;
        }

        .ec-review-level-outcome.info {
            border-color: #d6e9f8;
            border-left-color: #5bc0de;
            background: #f2f9fc;
            color: #245269;
        }

        .ec-review-level-chip {
            width: 14px;
            height: 14px;
            border-radius: 3px;
            display: inline-block;
        }

        .ec-review-level-chip.level-local {
            background: <?php echo $color_dark_norm; ?>;
        }

        .ec-review-level-chip.level-us-default {
            background: <?php echo $color_medium_norm; ?>;
        }

        .ec-review-level-chip.level-global-default {
            background: <?php echo substr($color_light_norm, 0, 7); ?>;
        }

        .ec-review-level-tier {
            font-weight: 700;
        }

        .ec-review-level-key {
            font-family: monospace;
            font-size: 0.9em;
            color: #6c757d;
            background: #eceff0;
            border-radius: 3px;
            padding: 1px 5px;
        }

        .ec-review-level-body {
            padding: 4px 10px 10px 10px;
        }

        .lp-legend {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 14px;
        }

        .lp-legend-item {
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }

        .dep-link-specific {
            color: <?php echo $color_dark_norm; ?> !important;
            font-weight: 600;
        }

        .dep-link-us-default {
            color: <?php echo $color_medium_norm; ?> !important;
            font-weight: 600;
        }

        .dep-link-global-default {
            color: <?php echo substr($color_light_norm, 0, 7); ?> !important;
            font-weight: 600;
        }

        /* Keep topic/subtopic keys neutral in Dependencies tables. */
        #tab-deps code {
            color: #212529;
            background: transparent;
            padding: 0;
        }

        .dep-link-active {
            text-decoration: underline;
            text-underline-offset: 2px;
            font-weight: 700 !important;
        }

        .dep-entry-line {
            display: block;
            padding: 2px 4px;
            border: 1px solid transparent;
            border-radius: 4px;
            margin: 1px 0;
        }

        .dep-entry-active {
            background: #fff7d6;
            border-color: #e6cc7a;
        }

        #ecGridWrap tr.ec-topic-row-active>td {
            background: #fff7d6 !important;
            border-top: 1px solid #e6cc7a;
            border-bottom: 1px solid #e6cc7a;
        }

        #ecGridWrap tr.ec-topic-row-active>td:first-child {
            border-left: 3px solid #e6cc7a;
        }

        #ecGridWrap tr.ec-topic-row-active>td:last-child {
            border-right: 3px solid #e6cc7a;
        }

        .lp-cell.dep-level-specific {
            background: <?php echo $color_dark_norm; ?>;
        }

        .lp-cell.dep-level-us-default {
            background: <?php echo $color_medium_norm; ?>;
        }

        .lp-cell.dep-level-global-default {
            background: <?php echo substr($color_light_norm, 0, 7); ?>;
        }

        .lp-coverage-table th {
            font-size: 12px;
            font-style: normal;
            vertical-align: middle;
            text-align: center;
            white-space: normal;
        }

        .lp-coverage-table th.jurisdiction-col {
            width: 150px;
            max-width: 150px;
        }

        .lp-coverage-table th.ec-jurisdiction-group-head {
            font-size: calc(12px + 2pt);
        }

        .lp-coverage-table th.sub-col,
        .lp-coverage-table td.sub-col {
            width: 40px;
            min-width: 40px;
            max-width: 40px;
            padding: 3px;
        }

        .lp-coverage-table th.sub-col {
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 0.2px;
        }

        /* Visual separators between jurisdiction groups */
        .lp-coverage-table .jurisdiction-divider {
            border-right: 2px solid #bfc6ce;
        }

        .lp-coverage-table .group-end {
            border-right: 2px solid #c8ced6;
        }

        .lp-coverage-table td {
            text-align: left;
            padding: 4px;
        }

        .lp-coverage-table th.ec-box-head,
        .lp-coverage-table td.ec-box-cell {
            text-align: center;
        }

        .lp-coverage-table th.ec-metric-col,
        .lp-coverage-table td.ec-metric-col {
            text-align: center;
        }

        .lp-coverage-table .topic-cell {
            text-align: left;
            font-size: 15px;
            font-weight: 600;
            line-height: 1.25;
        }

        .lp-coverage-table .topic-cell code {
            color: #000;
            font-style: normal;
            background: transparent;
            padding: 0;
            font-family: inherit;
            font-size: inherit;
            font-weight: inherit;
        }

        /* Non-coverage tab tables (Review Status, Cache): left-align all text */
        .lp-admin-table th,
        .lp-admin-table td {
            text-align: left;
        }

        .lp-admin-table th.dep-metric-col,
        .lp-admin-table td.dep-metric-col {
            text-align: center;
        }

        .lp-admin-table tr.nation-boundary td {
            border-top: 2pt solid #000 !important;
        }

        .lp-admin-table .ec-level-sep {
            border-left: 1pt solid #cccccc !important;
        }

        .lp-admin-table th.ec-box-head,
        .lp-admin-table td.ec-box-cell {
            text-align: center;
        }

        .lp-admin-table th.ec-level-group-head {
            text-align: center;
        }

        .check-bulk-btn:disabled {
            cursor: not-allowed !important;
            pointer-events: none;
            opacity: 0.65;
        }

        .lp-source-card {
            background: #f8f9fa;
            border-left: 4px solid #3498db;
            padding: 10px 14px;
            margin-bottom: 8px;
            border-radius: 0 4px 4px 0;
            text-align: left;
        }

        /* THE spinner scale for this page. Four tiers, one place, so "make it bigger" is a
           single number rather than a hunt for ad-hoc fa-2x/fa-3x sprinkled through markup.
           Pick by how long the operation runs and how much of the screen it owns:
             sm  inline in small print          md  inside a button
             lg  a status line beside text      xl  a paid, multi-minute run */
        :root {
            --lp-spin-sm: 1.2;
            --lp-spin-md: 1.5;
            --lp-spin-lg: 2.2;
            --lp-spin-xl: 3.6;
        }

        .fa-spinner.fa-spin {
            transform: scale(var(--lp-spin-sm));
            transform-origin: center center;
            display: inline-block;
        }

        .verify-spinner.fa-spinner.fa-spin {
            transform: scale(var(--lp-spin-md));
        }

        .lp-status-spinner.fa-spinner.fa-spin {
            transform: scale(var(--lp-spin-lg));
            margin-right: 10px;
            color: #1a5fb4;
        }

        /* For a paid, multi-minute operation specifically - bigger still than the standard
           status spinner, so a slow run reads as "working", not "stuck". */
        .lp-status-spinner-xl.fa-spinner.fa-spin {
            transform: scale(var(--lp-spin-xl));
            margin-right: 18px;
            margin-left: 4px;
            color: #1a5fb4;
        }

        .lp-long-op-status {
            font-weight: 700;
            font-size: 1.15em;
            color: #154f8f;
        }

        .source-discovery-progress {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            padding: 8px 12px;
            border: 1px solid #8ec5ff;
            border-left: 5px solid #2e86de;
            border-radius: 6px;
            background: #eef7ff;
            color: #154f8f;
            font-size: 0.95rem;
            font-weight: 700;
            box-shadow: 0 0 0 3px rgba(46, 134, 222, 0.10);
            /* alternate + half-length keyframes: the fade out retraces the fade in exactly,
               rather than easing twice within one pass. */
            animation: sourceSearchPulse 0.8s ease-in-out infinite alternate;
            will-change: background-color, box-shadow;
        }

        .source-discovery-progress img {
            width: 34px;
            height: 34px;
            flex: 0 0 auto;
        }

        .source-discovery-progress-detail {
            display: block;
            margin-top: 2px;
            color: #2d638d;
            font-size: 0.82rem;
            font-weight: 600;
        }

        .source-discovery-progress-activity {
            display: block;
            margin-top: 2px;
            color: #2d638d;
            font-size: 0.78rem;
            font-weight: 500;
            font-style: italic;
        }

        .source-discovery-progress-retries {
            display: block;
            margin-top: 2px;
            font-size: 0.76rem;
            font-weight: 500;
        }

        .source-discovery-progress-bar {
            width: 170px;
            height: 5px;
            margin-top: 5px;
            overflow: hidden;
            border-radius: 999px;
            background: rgba(46, 134, 222, 0.16);
        }

        .source-discovery-progress-bar>span {
            display: block;
            height: 100%;
            min-width: 18%;
            border-radius: inherit;
            background: linear-gradient(90deg, #2e86de, #17a2b8);
            transition: width 0.35s ease;
        }

        @keyframes sourceSearchPulse {

            from {
                background-color: #eef7ff;
                box-shadow: 0 0 0 2px rgba(46, 134, 222, 0.10);
            }

            to {
                background-color: #dff0ff;
                box-shadow: 0 0 0 6px rgba(46, 134, 222, 0.16);
            }
        }

        .lp-source-card.verify-active {
            border: 2px solid #2e86de;
            box-shadow: 0 0 0 2px rgba(46, 134, 222, 0.2);
            background: #eef6ff;
            animation: verifyPulse 1.8s ease-in-out infinite;
            will-change: background-color, box-shadow;
        }

        @keyframes verifyPulse {
            0% {
                background-color: #eef6ff;
                box-shadow: 0 0 0 0 rgba(46, 134, 222, 0.20);
            }

            50% {
                background-color: #dcecff;
                box-shadow: 0 0 0 4px rgba(46, 134, 222, 0.14);
            }

            100% {
                background-color: #eef6ff;
                box-shadow: 0 0 0 0 rgba(46, 134, 222, 0.20);
            }
        }

        .lp-source-card .citation {
            font-weight: 600;
        }

        /* The same yellow as an active topic row or dependency entry: one colour means "this
           is the item you asked for" everywhere on this screen. */
        .lp-source-card.lp-jump-highlight {
            background: #fff7d6 !important;
            border-color: #e6cc7a !important;
            border-left-color: #e6cc7a !important;
        }

        .lp-source-card .url {
            font-size: 0.85em;
            color: #2980b9;
            word-break: break-all;
        }

        .lp-source-card .meta {
            font-size: 0.82em;
            color: #6c757d;
            margin-top: 4px;
        }

        .lp-source-toggle {
            border-radius: 4px;
            padding: 2px 4px;
            transition: background-color 120ms ease-in-out;
        }

        .lp-source-toggle:hover,
        .lp-source-toggle:focus {
            background: rgba(0, 0, 0, 0.06);
        }

        .lp-source-toggle .source-caret {
            color: #000;
            min-width: 10px;
            transition: transform 0.18s ease;
            transform-origin: center;
        }

        .lp-source-card.source-open .source-caret {
            transform: rotate(90deg);
        }

        .lp-source-provenance {
            display: inline-block;
            margin-left: 6px;
            padding: 1px 7px;
            border-radius: 10px;
            font-size: 0.76em;
            font-weight: 600;
            border: 1px solid #d6eaf8;
            color: #1f618d;
            background: #ebf5fb;
            vertical-align: middle;
        }

        .lp-source-provenance.manual {
            border-color: #d5f5e3;
            color: #196f3d;
            background: #eafaf1;
        }

        .lp-source-provenance.ai {
            border-color: #d6eaf8;
            color: #1f618d;
            background: #ebf5fb;
        }

        .lp-source-status-badge {
            display: inline-block;
            margin-left: 6px;
            padding: 1px 7px;
            border-radius: 10px;
            font-size: 0.76em;
            font-weight: 600;
            vertical-align: middle;
            border: 1px solid #d6dbdf;
            color: #566573;
            background: #f8f9f9;
        }

        .lp-source-status-badge.not-verified {
            border-color: #d6eaf8;
            color: #1f618d;
            background: #ebf5fb;
        }

        .lp-source-status-badge.timestamp-only {
            border-color: #d6eaf8;
            color: #1f618d;
            background: #ebf5fb;
        }

        .lp-source-status-badge.verified {
            border-color: #d5f5e3;
            color: #196f3d;
            background: #eafaf1;
        }

        .lp-source-status-badge.stale {
            border-color: #f9e79f;
            color: #7d6608;
            background: #fef9e7;
        }

        .lp-source-status-badge.overdue {
            border-color: #f5b7b1;
            color: #922b21;
            background: #fdecea;
        }

        .lp-source-card.stale {
            border-left-color: #d4ac0d;
        }

        .lp-source-card.overdue {
            border-left-color: #c0392b;
        }

        /* Link health is independent of review status: a source can be reviewed and
           approved while its page has since stopped showing the cited section. */
        .lp-source-link-badge {
            display: inline-block;
            margin-left: 8px;
            padding: 2px 8px;
            border-radius: 10px;
            font-size: 0.78em;
            font-weight: 700;
        }

        .lp-source-link-badge.not_found,
        .lp-source-link-badge.unreachable,
        .lp-source-link-badge.section_missing,
        .lp-source-link-badge.repealed {
            background: #c0392b;
            color: #fff;
        }

        .lp-source-link-badge.blocked,
        .lp-source-link-badge.tls_untrusted,
        .lp-source-link-badge.unreadable_content,
        .lp-source-link-badge.heading_only,
        .lp-source-link-badge.citation_list,
        .lp-source-link-badge.contents_listing,
        .lp-source-link-badge.bill_not_statute {
            background: #e67e22;
            color: #fff;
        }

        .lp-source-link-badge.no_url,
        .lp-source-link-badge.no_section_token {
            background: #7f8c8d;
            color: #fff;
        }

        .lp-source-link-badge.ok {
            background: #d5f5e3;
            color: #1d6f42;
        }

        .lp-source-card.link-bad {
            border-left-color: #c0392b;
            background: #fdf3f2;
        }

        .lp-bulk-bar {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 8px;
            padding: 8px 10px;
            margin-bottom: 10px;
            border: 1px solid #e0d6c8;
            border-radius: 6px;
            background: #faf7f2;
        }

        .lp-src-select {
            transform: scale(1.2);
            cursor: pointer;
        }

        .lp-source-card.verified {
            border-left-color: #27ae60;
        }

        .lp-audit-row {
            font-family: monospace;
            font-size: 12px;
            padding: 4px 8px;
            border-bottom: 1px solid #eee;
            text-align: left;
        }

        .lp-audit-row .ts {
            color: #6c757d;
        }

        .lp-audit-row .event {
            color: #1f4e79;
            font-weight: 600;
        }

        .nav-tabs {
            border-bottom-color: #495057;
        }

        .nav-tabs .nav-link {
            font-size: 0.95em;
            border-color: #999;
        }

        .nav-tabs .nav-link.active,
        .nav-tabs .nav-item.show .nav-link {
            border-color: #495057 #495057 #fff;
            border-width: 2px;
        }

        /* Left-align text on tabbed pages by default */
        .tab-content .tab-pane {
            text-align: left;
        }

        .lp-jurisdiction-block {
            background: #fff;
            border: 1px solid #dee2e6;
            border-radius: 6px;
            padding: 14px 18px;
            margin-bottom: 14px;
            text-align: left;
        }

        .lp-jurisdiction-block h4 {
            margin: 0 0 10px 0;
            font-size: 1.1rem;
        }

        .lp-loading {
            color: #6c757d;
            padding: 20px;
            text-align: left;
            font-style: italic;
        }

        .lp-loading-spinner {
            font-size: 1.8em;
            vertical-align: middle;
            margin-right: 10px;
        }

        #ecJurisdiction optgroup {
            color: #1f2d3d;
            font-weight: 700;
        }

        #ecJurisdiction option {
            color: #111;
        }

        /* Right slide-in reference preview pane */
        .lp-ref-preview-overlay {
            position: fixed;
            inset: 0;
            background: rgba(0, 0, 0, 0.22);
            z-index: 1190;
            display: none;
        }

        .lp-ref-preview-overlay.show {
            display: block;
        }

        .lp-ref-preview-pane {
            position: fixed;
            top: 0;
            right: -64vw;
            width: 64vw;
            max-width: 1180px;
            min-width: 520px;
            height: 100vh;
            background: #fff;
            border-left: 1px solid #dfe4ea;
            box-shadow: -10px 0 24px rgba(0, 0, 0, 0.24);
            z-index: 1200;
            transition: right 0.26s ease;
            display: flex;
            flex-direction: column;
        }

        .lp-ref-preview-pane.show {
            right: 0;
        }

        .lp-ref-preview-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            padding: 10px 14px;
            border-bottom: 1px solid #e8ecef;
            background: #f8fafb;
        }

        .lp-ref-preview-title {
            font-weight: 700;
            font-size: 0.98rem;
            margin: 0 0 2px 0;
            color: #2c3e50;
        }

        .lp-ref-preview-meta {
            font-size: 0.84em;
            color: #60707b;
        }

        .lp-ref-preview-body {
            flex: 1;
            overflow: auto;
            padding: 8px 0;
        }

        .lp-ref-line {
            display: grid;
            grid-template-columns: 72px 1fr;
            gap: 10px;
            padding: 2px 14px;
            font-family: Menlo, Monaco, Consolas, "Liberation Mono", monospace;
            font-size: 12px;
            line-height: 1.5;
            white-space: pre-wrap;
            word-break: break-word;
        }

        .lp-ref-line .num {
            color: #6b7780;
            text-align: right;
            user-select: none;
        }

        .lp-ref-line.target {
            background: #fff7d6;
            border-left: 4px solid #f1c40f;
            padding-left: 10px;
        }

        .lp-ref-line-main {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 10px;
        }

        .lp-ref-line-main .text {
            flex: 1;
            min-width: 0;
            white-space: pre-wrap;
            word-break: break-word;
        }

        .lp-ref-topic-nav {
            display: inline-flex;
            gap: 4px;
            align-items: center;
            flex-shrink: 0;
        }

        .lp-ref-topic-nav-btn {
            border: 1px solid #7a7f86;
            background: #fff;
            color: #2b3137;
            border-radius: 12px;
            padding: 1px 8px;
            font-size: 11px;
            line-height: 1.3;
        }

        .lp-ref-topic-nav-btn:disabled {
            opacity: 0.45;
            cursor: not-allowed;
        }

        .lp-ref-line.topic {
            background: #ecf5ff;
        }

        .lp-ref-resolved {
            display: grid;
            grid-template-columns: 72px 1fr;
            gap: 10px;
            padding: 4px 14px 8px 14px;
            font-family: Menlo, Monaco, Consolas, "Liberation Mono", monospace;
            font-size: 12px;
            line-height: 1.5;
            white-space: pre-wrap;
            word-break: break-word;
        }

        .lp-ref-resolved .num {
            color: #6b7780;
            text-align: right;
            user-select: none;
        }

        .lp-ref-resolved .content {
            border-left: 4px solid #6fa8dc;
            background: #eef6ff;
            padding: 8px 10px;
            border-radius: 4px;
        }

        .lp-ref-resolved.missing .content {
            border-left-color: #d4ac0d;
            background: #fff8e1;
        }

        .lp-ref-resolved .meta {
            font-size: 11px;
            color: #4d5964;
            margin-bottom: 4px;
        }

        .lp-ref-resolved .body {
            color: #23313d;
        }

        .lp-ref-level-switch {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 0;
            margin: 8px 14px 10px 86px;
            border: 1px solid #cfd8e3;
            border-radius: 6px;
            overflow: hidden;
        }

        .lp-ref-level-card {
            background: #eef4fb;
            border-right: 1px solid #d8e1ea;
            padding: 6px 8px 8px 8px;
            text-align: center;
        }

        .lp-ref-level-card.active-level {
            box-shadow:
                inset 0 0 0 4px #ffffff,
                inset 0 0 0 7px rgba(255, 255, 255, 0.45);
            position: relative;
            z-index: 1;
        }

        .lp-ref-level-card:last-child {
            border-right: none;
        }

        .lp-ref-level-card.local {
            background: #2f5fa5;
            color: #fff;
        }

        .lp-ref-level-card.us-default {
            background: #4a80d8;
            color: #fff;
        }

        .lp-ref-level-card.global-default {
            background: #7fb2f0;
            color: #fff;
        }

        .lp-ref-level-card .title {
            font-weight: 700;
            font-size: 0.9rem;
            margin-bottom: 6px;
        }

        .lp-ref-level-card.active-level .title {
            text-decoration: underline;
            text-underline-offset: 2px;
        }

        .lp-ref-level-card .actions {
            display: flex;
            gap: 0;
            justify-content: center;
        }

        .lp-ref-level-btn {
            border: 1px solid #343a40;
            background: #fff;
            color: #111;
            padding: 2px 10px;
            font-size: 0.84rem;
            line-height: 1.2;
            min-width: 68px;
        }

        .lp-ref-level-btn:first-child {
            border-top-left-radius: 12px;
            border-bottom-left-radius: 12px;
        }

        .lp-ref-level-btn:last-child {
            border-top-right-radius: 12px;
            border-bottom-right-radius: 12px;
            border-left: none;
        }

        .lp-ref-level-btn.active {
            box-shadow: inset 0 0 0 2px rgba(23, 99, 212, 0.22);
            font-weight: 700;
        }

        .lp-ref-level-btn.disabled,
        .lp-ref-level-btn:disabled {
            opacity: 0.45;
            cursor: not-allowed;
        }

        .lp-ref-preview-footer {
            border-top: 1px solid #e8ecef;
            background: #f8fafb;
            padding: 10px 14px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            flex-wrap: wrap;
        }

        #btnRefPreviewClose,
        #btnRefPreviewClose:hover,
        #btnRefPreviewClose:focus,
        #btnRefPreviewClose:active {
            border: none !important;
            outline: none !important;
            box-shadow: none !important;
            background: transparent !important;
        }

        #btnRefPreviewClose {
            color: #5f6a75;
            padding: 0 2px;
            font-size: 1.35rem;
            line-height: 1;
        }

        @media (max-width: 900px) {
            .lp-ref-preview-pane {
                width: 100vw;
                min-width: 0;
                max-width: none;
                right: -100vw;
            }
        }

        /* Sources tab accordion */
        .lp-accordion-item {
            background: #fff;
            border: 1px solid #dee2e6;
            border-radius: 6px;
            margin-bottom: 8px;
            overflow: hidden;
        }

        .lp-accordion-item.nation-boundary {
            margin-top: 2pt;
            border-top: 2pt solid #000;
        }

        .lp-accordion-item.nation-boundary .lp-accordion-head {
            border-top: 2pt solid #000;
        }

        .lp-accordion-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 10px 14px;
            cursor: pointer;
            background: #f8f9fa;
            border-bottom: 1px solid transparent;
            user-select: none;
        }

        .lp-accordion-item.open .lp-accordion-head {
            border-bottom-color: #dee2e6;
        }

        .lp-accordion-head:hover {
            background: #eef2f6;
        }

        .lp-accordion-head .caret {
            transition: transform 0.15s ease;
            color: #6c757d;
            margin-right: 8px;
        }

        .lp-accordion-item.open .lp-accordion-head .caret {
            transform: rotate(90deg);
        }

        .lp-accordion-head .juris-label {
            font-weight: 600;
        }

        .lp-accordion-head .juris-meta {
            font-size: 0.8em;
            color: #6c757d;
            margin-left: 10px;
        }

        .lp-accordion-body {
            padding: 12px 16px;
            display: none;
        }

        .lp-accordion-item.open .lp-accordion-body {
            display: block;
        }

        /* Wider, easier-to-read tab tooltips for paragraph-style guidance */
        .tooltip.lpkg-tab-tooltip .tooltip-inner {
            max-width: 420px;
            text-align: left;
            line-height: 1.35;
            font-size: 0.9rem;
        }

        /* Collapsible Language Synthesis Guidance inside the review modal */
        .cr-guidance-collapse {
            margin-top: 8px;
            border: 1px solid #d6dde5;
            border-radius: 6px;
            background: #f8f9fb;
        }

        .cr-guidance-body {
            padding: 10px 12px;
            max-height: 34vh;
            overflow: auto;
            font-size: 0.88em;
        }

        .cr-guidance-body dt {
            font-size: 0.78em;
            text-transform: uppercase;
            letter-spacing: 0.03em;
            color: #6c757d;
        }

        .cr-guidance-body dd {
            margin: 2px 0 0;
            white-space: pre-wrap;
        }

        .cr-guidance-item {
            break-inside: avoid;
            margin-bottom: 10px;
        }

        .cr-guidance-body .cr-guidance-override {
            font-size: 0.9em;
            color: #0b6b3a;
            font-weight: 700;
            margin-left: 6px;
        }

        .cr-guidance-body .cr-guidance-empty {
            color: #adb5bd;
            font-style: italic;
        }
    </style>
</head>

<body>
    <div class="lp-page-head">
        <div class="container-fluid d-flex justify-content-between align-items-center">
            <h1><i class="fa fa-balance-scale"></i> Jurisdiction Context Engine — Administration</h1>
            <div>
                <a href="admin.php"><i class="fa fa-arrow-left"></i> Admin Dashboard</a>
                &nbsp;|&nbsp;
                <a href="profiler_form.php">Main App</a>
            </div>
        </div>
    </div>

    <div class="container-fluid">

        <!-- ANNUAL REVIEW BANNER (filled by JS) -->
        <div id="reviewBanner"></div>
        <div id="initializedJurisdictionIndicator" class="alert alert-light py-2 px-3 mb-2" style="display:none"></div>

        <!-- TAB NAV -->
        <ul class="nav nav-tabs" id="lpTabs" role="tablist">
            <li class="nav-item">
                <a class="nav-link active" data-toggle="tab" href="#tab-review" role="tab"
                    title="See which jurisdictions are current, due soon, or overdue, then record author or attorney review decisions. Maintain jurisdiction source lists, run source verification, and review suggested legal content updates.">
                    <i class="fa fa-calendar-check"></i> Sources
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link" data-toggle="tab" href="#tab-edit-content" role="tab"
                    title="Open legal topic content by jurisdiction tier and edit or create Adaptive Topic content directly.">
                    <i class="fa fa-edit"></i> Topics
                </a>
            </li>
            <?php if ($show_coverage_matrix_tab): ?>
                <li class="nav-item">
                    <a class="nav-link" data-toggle="tab" href="#tab-coverage" role="tab"
                        title="Compare which Adaptive Topic files exist across jurisdictions so you can spot missing coverage and author overrides.">
                        <i class="fa fa-th"></i> Coverage Matrix
                    </a>
                </li>
            <?php endif; ?>
            <li class="nav-item">
                <a class="nav-link" data-toggle="tab" href="#tab-deps" role="tab"
                    title="Trace where legal topics are referenced in documents and templates before changing source content that may affect downstream files.">
                    <i class="fa fa-project-diagram"></i> Edit by Dependencies
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link" data-toggle="tab" href="#tab-cache" role="tab"
                    title="Inspect cached legal-maintenance artifacts and clear them when you need a clean rerun without changing content files.">
                    <i class="fa fa-database"></i> Cache
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link" data-toggle="tab" href="#tab-audit" role="tab"
                    title="Review the timestamped history of legal-maintenance actions to confirm who changed what and when.">
                    <i class="fa fa-history"></i> Audit Log
                </a>
            </li>
            <li class="nav-item ml-auto">
                <div class="d-flex" style="gap:6px; margin-top:8px;">
                    <button class="btn btn-sm btn-success" data-toggle="modal" data-target="#addJurisdictionModal" title="Open the jurisdiction setup wizard to add a new country or subdivision and optionally seed it from fallback content.">
                        <i class="fa fa-plus"></i> Add Jurisdiction
                    </button>
                </div>
            </li>
            <!-- Hidden tab link for old Sources accordion (accessed via jurisdiction click) -->
            <a class="nav-link" data-toggle="tab" href="#tab-sources" role="tab" style="display:none"></a>
        </ul>

        <div class="tab-content py-3">

            <!-- ====== REVIEW STATUS TAB ====== -->
            <div class="tab-pane fade show active" id="tab-review" role="tabpanel">
                <div style="border-style:solid; border-width:.5px; padding: 10px 10px 0px 10px;; margin-bottom:10px">
                    <p class="text-muted">
                        <em>Sources</em> are records of the statutes, regulations, court decisions, and official guidance used to customize generated text to applicable governing authority. Each source record includes a citation and may include one or more links to the official material.
                        Select a jurisdiction below to view and verify its sources. Verification can be conducted at any time but should be conducted <em>at least</em> once annually so changes in laws can be applied.<br><br>
                        <strong>Stamp Author Reviewed</strong> and <strong>Stamp Attorney Reviewed</strong> stamps are provided as an administrative aid although lack of a stamp does not imply that jurisdiction is unverified and will not prevent generation of documents. <strong>Stamp Author Reviewed</strong> is intended for after an internal review, applies jurisdiction-wide, and <em>does not</em> indicate legal approval; this updates the <em>last-verified</em> date and bumps the package version. Use <strong>Stamp Attorney Reviewed</strong> after an external attorney review; this records an audit event but does <em>not</em> bump the version.
                        <button type="button" id="btnShowSourceSetup" class="btn btn-link btn-sm p-0 ml-1 align-baseline" title="Open the Setup Source Library section at the top of this tab.">
                            Show Setup
                        </button>
                    </p>
                </div>
                <div id="sourcesSetupSection" class="border rounded mb-3" style="background:#f8fbff;border:3px solid #2f4f71;box-shadow:inset 0 0 0 1px #7f9fbe;margin-top:20px">
                    <div class="d-flex align-items-center px-3 py-2" style="cursor:pointer;border-bottom:2px solid #6f90b2;gap:10px" onclick="_toggleSourcesSetupSection()">
                        <i class="fa fa-caret-down" id="sourcesSetupCaret" style="font-size:1.35em;color:#1f5d8f;background:#e7f1fb;border:1px solid #9fc3e6;border-radius:4px;padding:2px 8px;line-height:1"></i>
                        <div style="flex:1">
                            <strong id="sourcesSetupHeading" title="Set up the source library in this section. You can collapse it after setup is complete."><i class="fa fa-cogs"></i> Setup</strong>
                            <small class="text-muted d-block mt-1">Set up and maintain jurisdiction source information.</small>
                        </div>
                    </div>
                    <div id="sourcesSetupBody" style="padding:10px 10px 0 10px;display:block">
                        <div id="sourcesManagementSections" style="display:block">
                            <div class="border rounded p-2 mb-3" style="background:#ffffff;border-color:#c7d8ea">
                                <div style="font-size:0.9em;line-height:1.45">
                                    <strong>Choose a source-research path:</strong>
                                    <div class="mt-2" style="gap:10px" id="sourceResearchPathChooser">
                                        <label class="d-block mb-2" style="cursor:pointer">
                                            <input type="radio" name="sourceResearchPath" value="search" id="pathRadioSearch" checked>
                                            <strong>Search for Official Sources</strong>
                                            <span class="text-muted"> — what you will normally use. Asks AI to locate likely statutes, regulations, court decisions, or official guidance. Qualified results are saved automatically; reviewable results open a prefilled source form for your decision.</span>
                                        </label>
                                        <label class="d-block mb-0" style="cursor:pointer">
                                            <input type="radio" name="sourceResearchPath" value="manual" id="pathRadioManual">
                                            <strong>Create Manual Research List</strong>
                                            <span class="text-muted"> — optional. Creates blank jurisdiction/topic tasks for research done outside this page, then imported with Import Worksheet Sources.</span>
                                        </label>
                                    </div>
                                </div>
                                <div id="rolloutResultWrap" class="text-muted" style="font-size:0.85em; display:none; margin-top:10px"></div>
                            </div>

                            <div id="pathSearchPanel">
                                <div class="border rounded p-2 mb-3" style="background:#f4fbf7;border-color:#b8dbc8">
                                    <div class="d-flex align-items-center" style="gap:8px">
                                        <i class="fa fa-search" style="color:#1f6d45"></i>
                                        <strong id="findSourcesHeading" title="Ask AI to locate likely official legal sources for selected jurisdictions and topics. Qualified results are saved automatically; reviewable results need your decision.">Search for Official Sources</strong>
                                    </div>
                                    <small class="text-muted d-block mt-1">Use this to find jurisdiction statutes, regulations, court decisions, or official guidance for topics, enabling jurisdiction-aligned customization.</small>
                                    <div class="d-flex flex-wrap align-items-start mt-2" style="gap:8px">
                                        <div style="min-width:0;flex:0 1 auto">
                                            <label class="mb-1"><strong>Jurisdictions:</strong></label>
                                            <div>
                                                <button type="button" class="btn btn-sm btn-outline-primary" id="btnSelectDiscoveryJurisdictions" title="Choose jurisdictions from a checklist grouped by country.">
                                                    <i class="fa fa-globe"></i> Select Jurisdictions…
                                                </button>
                                            </div>
                                            <div id="discoveryJurisdictionSummary" class="mt-1" style="font-size:0.85em"></div>
                                        </div>
                                        <div style="min-width:0;flex:0 1 auto">
                                            <label class="mb-1"><strong>Topic/Subtopics:</strong></label>
                                            <div>
                                                <button type="button" class="btn btn-sm btn-outline-primary" id="btnSelectDiscoveryTopics" title="Choose Topic/Subtopics from a checklist grouped by topic.">
                                                    <i class="fa fa-list-ul"></i> Select Topic/Subtopics…
                                                </button>
                                            </div>
                                            <div id="discoveryTopicSummary" class="mt-1" style="font-size:0.85em"></div>
                                        </div>
                                    </div>
                                    <div id="discoveryScopeEstimate" class="mt-2" style="font-size:0.85em"></div>
                                    <div class="d-flex flex-wrap align-items-center mt-2" style="gap:6px">
                                        <span class="text-muted" style="font-size:0.85em">Quick picks:</span>
                                        <span id="discoveryPresetButtons" style="font-size:0.85em"></span>
                                    </div>
                                    <div class="d-flex flex-wrap align-items-center mt-2" style="gap:6px">
                                        <span class="text-muted" style="font-size:0.85em">Saved scopes:</span>
                                        <select id="discoveryScopeSelect" class="form-control form-control-sm" style="max-width:280px">
                                            <option value="">— none —</option>
                                        </select>
                                        <button type="button" class="btn btn-sm btn-outline-secondary" id="btnLoadDiscoveryScope" title="Replace the current selection with this saved scope.">Load</button>
                                        <button type="button" class="btn btn-sm btn-outline-secondary" id="btnSaveDiscoveryScope" title="Save the current selection on the server so other admins can use it.">Save as…</button>
                                        <button type="button" class="btn btn-sm btn-outline-danger" id="btnDeleteDiscoveryScope" title="Delete the selected saved scope.">Delete</button>
                                        <span id="discoveryScopeMeta" class="text-muted" style="font-size:0.8em"></span>
                                    </div>
                                    <details class="mt-2">
                                        <summary style="font-size:0.85em;cursor:pointer">Advanced: type keys manually</summary>
                                        <div class="d-flex flex-wrap align-items-end mt-2" style="gap:12px">
                                            <div style="min-width:320px;flex:1">
                                                <label for="sourceDiscoveryJurisdictions" class="mb-1">Jurisdiction keys</label>
                                                <textarea id="sourceDiscoveryJurisdictions" class="form-control form-control-sm" rows="2" placeholder="For example: us/ca, us/nv, us/tx"></textarea>
                                                <small class="text-muted">Use commas, spaces, or new lines between jurisdiction keys.</small>
                                            </div>
                                            <div style="min-width:280px;flex:1">
                                                <label for="sourceDiscoveryTopics" class="mb-1">Topic/Subtopic keys <span class="text-muted">(blank = all topics)</span></label>
                                                <textarea id="sourceDiscoveryTopics" class="form-control form-control-sm" rows="2" placeholder="For example: election/quorum. Leave blank for all topics"></textarea>
                                                <small class="text-muted">Use topic/subtopic names, such as meetings/notice_requirement.</small>
                                            </div>
                                        </div>
                                    </details>
                                    <label class="d-flex align-items-center mt-2 mb-0" style="gap:6px;font-size:0.85em;cursor:pointer">
                                        <input type="checkbox" id="sourceDiscoveryForceResearch" onchange="_discoveryRefreshPreview()">
                                        <span class="text-muted">Also re-search topics that already have a verified source (normally skipped to save cost). A source verified before the origin-checking methods now in use existed does not count as verified here, and is always re-searched.</span>
                                    </label>
                                    <div class="d-flex flex-wrap align-items-center mt-2" style="gap:8px">
                                        <button type="button" class="btn btn-sm btn-success" id="btnFindProposedSources" title="Ask AI to find likely official sources for the selected jurisdictions and topics.">
                                            <i class="fa fa-search"></i> New Search for Official Sources
                                        </button>
                                        <button type="button" id="btnRestoreSourceDiscoveryResult" class="btn btn-sm btn-primary" style="display:none" title="Reopen the most recent official-source search results saved in this browser.">
                                            Show Last Source Search
                                        </button>
                                        <span id="sourceDiscoveryStatus" class="text-muted" style="font-size:0.84em"></span>
                                    </div>
                                    <div id="sourceDiscoveryPreview" class="mt-2" style="font-size:0.85em"></div>
                                    <div id="sourceDiscoveryResultWrap" style="display:none;margin-top:8px"></div>
                                </div>
                            </div>

                            <div class="border rounded p-2 mb-3" style="background:#fbf7f2;border-color:#ddc9ae">
                                <div class="d-flex align-items-center" style="gap:8px">
                                    <i class="fa fa-stethoscope" style="color:#8a5a1e"></i>
                                    <strong id="estateHealthHeading" title="Runs the same three checks available in the Sources tab, across every jurisdiction selected above, instead of opening each one in turn.">Check Selected Sources</strong>
                                </div>
                                <small class="text-muted d-block mt-1">Uses the <strong>Jurisdictions</strong> selected above. Each check always covers a jurisdiction's whole source library — the <strong>Topic/Subtopics</strong> selection above does not narrow these checks (it only scopes Search for Official Sources); narrowing would let a jurisdiction with real problems outside the selected topics look clean.</small>
                                <div class="mt-2" style="font-size:0.9em">
                                    <label class="d-block mb-1" style="cursor:pointer">
                                        <input type="checkbox" id="estateCheckIntegrity" checked>
                                        <strong>Check saved sources for problems</strong>
                                        <span class="text-muted"> — instant, free, no network. Flags broken links already on record, citations spanning more than one governing act, and similar structural issues.</span>
                                    </label>
                                    <label class="d-block mb-1" style="cursor:pointer">
                                        <input type="checkbox" id="estateCheckLinks" checked>
                                        <strong>Screen source pages</strong>
                                        <span class="text-muted"> — free, and faster than it sounds: it fetches every saved source's web page, but that averages about a second each, so a jurisdiction of 20 sources finishes in well under a minute.</span>
                                    </label>
                                    <label class="d-block mb-0" style="cursor:pointer">
                                        <input type="checkbox" id="estateCheckRelevance">
                                        <strong>Verify All Source Relevance</strong>
                                        <span class="text-muted"> — free, no AI, but the slowest of the three (roughly 30 seconds to 2 minutes per jurisdiction).</span>
                                    </label>
                                </div>
                                <div id="estateHealthEstimate" class="mt-2" style="font-size:0.85em"></div>
                                <div id="estateHealthResumeWrap" class="mt-2" style="font-size:0.85em;display:none"></div>
                                <div class="d-flex flex-wrap align-items-center mt-2" style="gap:8px">
                                    <button type="button" class="btn btn-sm btn-outline-primary" id="btnEstateHealthStart" title="Run the checked boxes above for every jurisdiction currently selected.">
                                        <i class="fa fa-stethoscope"></i> Check Selected Sources
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-secondary" id="btnEstateHealthPause" style="display:none" title="Finish the jurisdiction in progress, then stop. Resume later to continue from here.">
                                        <i class="fa fa-pause"></i> Pause
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-danger" id="btnEstateHealthStop" style="display:none" title="Stop immediately, without finishing the jurisdiction in progress.">
                                        <i class="fa fa-stop"></i> Stop
                                    </button>
                                    <span id="estateHealthStatus" class="text-muted" style="font-size:0.84em"></span>
                                </div>
                                <div id="estateHealthLog" style="font-size:0.84em;margin-top:8px;max-height:220px;overflow-y:auto"></div>
                            </div>

                            <div id="pathManualPanel" style="display:none">
                                <div class="border rounded p-2 mb-3" style="background:#f7fbff;border-color:#bdd2e8">
                                    <div class="d-flex flex-wrap align-items-center" style="gap:10px">
                                        <button type="button" class="btn btn-sm btn-outline-primary" id="btnRunGuidedSetup" title="Create a blank source-research task list for all registered jurisdictions and current topics. Use this only when research will be completed outside this page.">
                                            <i class="fa fa-list"></i> Create Manual Research List
                                        </button>
                                        <span id="setupQuickStatus" class="text-muted" style="font-size:0.84em"></span>
                                    </div>
                                    <div class="text-muted" style="font-size:0.82em;margin-top:6px">Optional: use this only to assign or complete research outside this page. It does not search for sources or change source records.</div>
                                </div>

                                <div id="setupAdvancedBody" style="display:none">
                                    <div class="border rounded p-2 mb-3" style="background:#f0f8ff">
                                        <div class="d-flex flex-wrap align-items-start justify-content-between mb-2" style="gap:12px">
                                            <div style="flex:1">
                                                <strong id="setupRefreshHeading" title="Refresh setup lists after topic or jurisdiction changes so this page uses your latest structure."><span class="badge badge-primary mr-1">Step 1</span><i class="fa fa-cogs"></i> Refresh Setup Lists</strong>
                                                <small class="text-muted d-block mt-1">Run this after adding or renaming topics or jurisdictions so this page uses the latest lists.</small>
                                            </div>
                                        </div>
                                        <div id="rolloutStatusWrap" class="d-flex flex-wrap align-items-end" style="gap:12px; margin-bottom:12px">
                                            <div>
                                                <label for="rolloutBatchProfile" class="mb-1"><strong>Worksheet Group Size:</strong></label>
                                                <select id="rolloutBatchProfile" class="form-control form-control-sm" style="width:200px">
                                                    <option value="75">Small (75 items/group) — easier review</option>
                                                    <option value="150" selected>Standard (150 items/group) — balanced</option>
                                                    <option value="250">Large (250 items/group) — faster processing</option>
                                                </select>
                                                <small class="text-muted d-block mt-1">Choose a size or enter a custom number:</small>
                                                <input type="number" id="rolloutBatchCustom" class="form-control form-control-sm mt-1" placeholder="Custom size (25-5000)" min="25" max="5000" style="width:160px">
                                            </div>
                                            <div>
                                                <button class="btn btn-sm btn-outline-primary" id="btnRegenerateRollout" title="Refresh setup lists using the latest topics and jurisdictions. Requires system permission.">
                                                    <i class="fa fa-refresh"></i> Refresh Setup Lists
                                                </button>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="border rounded p-2 mb-3" style="background:#f8fcff">
                                        <div class="d-flex flex-wrap align-items-start justify-content-between mb-2" style="gap:12px">
                                            <div style="flex:1">
                                                <strong title="Optional. Create smaller worksheet groups when one or more people will research sources outside this page."><span class="badge badge-primary mr-1">Step 2 (Optional)</span><i class="fa fa-cubes"></i> Prepare Research Worksheets</strong>
                                                <small class="text-muted d-block mt-1">Use only when assigning source research to people outside this page.</small>
                                            </div>
                                        </div>
                                        <div class="d-flex flex-wrap align-items-center" style="gap:10px">
                                            <button class="btn btn-sm btn-outline-info" id="btnBuildSourceBatches" title="Optional. Create US research worksheets from the main research list when one or more people will gather sources outside this page.">
                                                <i class="fa fa-cubes"></i> Prepare Research Worksheets
                                            </button>
                                        </div>
                                        <div class="text-muted" style="font-size:0.82em;margin-top:8px">
                                            Worksheets are smaller grouped lists for assignment. Use this only when assigning research to others.
                                        </div>
                                    </div>
                                    <div class="border rounded p-2 mb-3" style="background:#f8f9fb">
                                        <div class="d-flex align-items-center" style="gap:10px;cursor:pointer" onclick="_toggleSourceBootstrapSetup()">
                                            <i class="fa fa-caret-down" id="sourceBootstrapCaret" style="font-size:1.2em;color:#1f5d8f;background:#eef5fc;border:1px solid #c4d9ee;border-radius:4px;padding:2px 7px;line-height:1"></i>
                                            <div style="flex:1">
                                                <strong id="setupLoadSourcesHeading" title="Preview and import source details entered in a manual research worksheet."><i class="fa fa-wrench"></i> Import Worksheet Sources</strong>
                                                <small class="text-muted d-block mt-1">Use only after someone has entered citations and links in a manual research worksheet. Preview the imports, then save the approved updates.</small>
                                            </div>
                                        </div>
                                        <div id="sourceBootstrapBody" style="margin-top:10px">
                                            <div class="d-flex flex-wrap align-items-end" style="gap:12px">
                                                <div>
                                                    <label for="srcBootstrapScopeMode" class="mb-1"><strong>Where To Apply:</strong></label>
                                                    <select id="srcBootstrapScopeMode" class="form-control form-control-sm" style="width:220px">
                                                        <option value="all" selected>All jurisdictions in list</option>
                                                        <option value="country">One country</option>
                                                        <option value="selected">Selected jurisdictions</option>
                                                        <option value="missing_only">Only jurisdictions with no sources yet</option>
                                                    </select>
                                                </div>
                                                <div id="srcBootstrapCountryWrap" style="display:none">
                                                    <label for="srcBootstrapCountry" class="mb-1"><strong>Country:</strong></label>
                                                    <input id="srcBootstrapCountry" class="form-control form-control-sm" style="width:120px" placeholder="us, ca, au">
                                                </div>
                                                <div style="min-width:360px;max-width:100%">
                                                    <label for="srcBootstrapDataset" class="mb-1"><strong>Research List:</strong></label>
                                                    <select id="srcBootstrapDataset" class="form-control form-control-sm" style="width:100%;max-width:440px">
                                                        <option value="all_queue" selected>All jurisdictions list (ai_research_queue.csv)</option>
                                                        <option value="us_queue">US-only list (us_source_research_queue.csv)</option>
                                                    </select>
                                                </div>
                                            </div>
                                            <small class="text-muted d-block mt-1">The selected list contains one jurisdiction/topic task per row, with fields for a source citation and source web address.</small>
                                            <div id="srcBootstrapSelectedWrap" style="display:none;margin-top:10px">
                                                <label for="srcBootstrapJurisdictions" class="mb-1"><strong>Jurisdictions:</strong></label>
                                                <textarea id="srcBootstrapJurisdictions" class="form-control form-control-sm" rows="2" placeholder="us/ca, us/nv, us/fl"></textarea>
                                                <small class="text-muted">Use commas, spaces, or new lines between jurisdiction keys.</small>
                                            </div>
                                            <div class="d-flex flex-wrap align-items-center" style="gap:8px;margin-top:10px">
                                                <button type="button" class="btn btn-sm btn-outline-primary" id="btnPreviewSourceBootstrap" title="Preview source details supplied in the selected research worksheet before saving.">
                                                    <i class="fa fa-search"></i> Preview Worksheet Imports
                                                </button>
                                                <button type="button" class="btn btn-sm btn-primary" id="btnApplySourceBootstrap" title="Save the previewed source changes for the selected jurisdictions." disabled>
                                                    <i class="fa fa-download"></i> Apply Changes
                                                </button>
                                                <span id="srcBootstrapStatus" class="text-muted" style="font-size:0.84em"></span>
                                            </div>
                                            <small class="text-muted d-block mt-2">This imports source details entered in research worksheets. Sources added automatically by <strong>Find Proposed Sources</strong> are already saved and do not appear here.</small>
                                            <div id="srcBootstrapResultWrap" class="text-muted" style="font-size:0.85em;margin-top:8px;display:none"></div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div id="sourceUpdateNormalHost"></div>

                            <div class="border rounded p-2 mb-3" style="background:#f8f9fb">
                                <div class="d-flex flex-wrap align-items-center justify-content-between" style="gap:8px">
                                    <div>
                                        <strong id="setupAiStatusHeading" title="Check whether AI settings are configured and whether the connection test succeeds.">AI Connection Status</strong>
                                        <small class="text-muted ml-2">Current AI settings and quick connection check</small>
                                    </div>
                                    <div class="d-flex" style="gap:6px">
                                        <button class="btn btn-sm btn-outline-secondary" id="btnAIRefreshStatus">
                                            <i class="fa fa-sync"></i> Refresh Status
                                        </button>
                                        <button class="btn btn-sm btn-outline-primary" id="btnAITestConnection">
                                            <i class="fa fa-plug"></i> Test Connection
                                        </button>
                                    </div>
                                </div>
                                <div id="aiPhase0StatusWrap" class="text-muted mt-2" style="font-size:0.9em">Not loaded.</div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="d-flex flex-wrap align-items-end mb-3" style="gap:12px">
                    <div>
                        <label for="reviewLayer" class="mb-1"><strong>Level:</strong></label>
                        <select id="reviewLayer" class="form-control form-control-sm" style="width:170px">
                            <option value="system">System base</option>
                            <option value="author">Author override</option>
                        </select>
                    </div>
                    <div style="min-width:120px;max-width:180px;flex:1">
                        <label for="reviewJurisdictionFilter" class="mb-1"><strong>Filter jurisdictions:</strong></label>
                        <input id="reviewJurisdictionFilter" class="form-control form-control-sm" placeholder="e.g. us, california, canada">
                    </div>
                    <div style="min-width:140px;max-width:180px">
                        <label for="reviewAuthorUid" class="mb-1"><strong>Author user_ID:</strong></label>
                        <input type="number" min="1" step="1" id="reviewAuthorUid" class="form-control form-control-sm" style="width:96px" value="<?php echo (int)($_SESSION['uid'] ?? 0); ?>" disabled>
                    </div>
                    <div>
                        <button class="btn btn-sm btn-outline-secondary" id="btnReviewRefreshFilters" title="Refresh review table with current layer filters.">
                            <i class="fa fa-sync"></i> Apply Filters
                        </button>
                    </div>
                    <div id="reviewRefreshStatus" class="text-muted" style="font-size:0.82em;min-height:1.2em;align-self:center">
                        Last refreshed: pending
                    </div>
                </div>
                <div id="reviewTableWrap" class="lp-loading"><i class="fa fa-spinner fa-spin lp-loading-spinner"></i>Loading…</div>
            </div>

            <!-- ====== COVERAGE MATRIX TAB ======
                      SOFT-HIDDEN: the nav button is controlled by $show_coverage_matrix_tab.
                      Keep this pane as fallback until Edit Content parity is confirmed.

                      SAFE REMOVAL CHECKLIST (when ready):
                      1) Confirm Edit Content replaces needed comparison/coverage workflows.
                      2) Remove this pane markup and its controls (coverageMode, coverageJurisdiction,
                          coverageJurisdictions, coverageCategoryFilter, coverageTopicFilter, coverageWrap,
                          coverageSummary) in the same commit.
                      3) Remove JS functions together: loadCoverage, initCoverageControls,
                          getFilteredCoverageData, renderCoverageSummary, refreshCoverageView,
                          renderCoverage.
                      4) Remove coverage event listeners and the '#tab-coverage' branch in tab wiring.
                -->
            <div class="tab-pane fade" id="tab-coverage" role="tabpanel">
                <div class="d-flex flex-wrap align-items-end mb-3" style="gap:12px">
                    <div>
                        <label for="coverageMode" class="mb-1"><strong>View mode:</strong></label>
                        <select id="coverageMode" class="form-control form-control-sm" style="width:180px">
                            <option value="single" selected>Single jurisdiction</option>
                            <option value="compare">Compare (up to 5)</option>
                        </select>
                    </div>
                    <div id="coverageSingleWrap" style="min-width:260px;max-width:360px">
                        <label for="coverageJurisdiction" class="mb-1"><strong>Jurisdiction:</strong></label>
                        <select id="coverageJurisdiction" class="form-control form-control-sm" style="width:100%"></select>
                    </div>
                    <div id="coverageCompareWrap" style="min-width:260px;max-width:420px;display:none">
                        <label for="coverageJurisdictions" class="mb-1"><strong>Compare jurisdictions:</strong></label>
                        <select id="coverageJurisdictions" class="form-control form-control-sm" style="width:100%" multiple size="4"></select>
                        <small class="text-muted">Tip: hold Cmd/Ctrl to select multiple (max 5).</small>
                    </div>
                    <div>
                        <label for="coverageCategoryFilter" class="mb-1"><strong>Topic:</strong></label>
                        <select id="coverageCategoryFilter" class="form-control form-control-sm" style="width:170px">
                            <option value="">All topics</option>
                        </select>
                    </div>
                    <div style="min-width:220px;max-width:320px;flex:1">
                        <label for="coverageTopicFilter" class="mb-1"><strong>Topic filter:</strong></label>
                        <input id="coverageTopicFilter" class="form-control form-control-sm" placeholder="e.g. fiduciary, notice, disclosure">
                    </div>
                </div>
                <div id="coverageSummary" class="d-flex flex-wrap mb-3" style="gap:10px"></div>
                <div class="text-muted lp-legend">
                    Each cell shows what's available for a topic in a jurisdiction:
                    <span class="lp-legend-item"><span class="lp-cell level-local"></span><span>local jurisdiction</span></span>
                    <span class="lp-legend-item"><span class="lp-cell level-us-default"></span><span>nation/default fallback</span></span>
                    <span class="lp-legend-item"><span class="lp-cell level-global-default"></span><span>global/default fallback</span></span>
                    <span class="lp-legend-item"><span class="lp-cell empty"></span><span>none.</span></span>
                </div>
                <div id="coverageWrap" class="lp-loading"><i class="fa fa-spinner fa-spin lp-loading-spinner"></i>Loading…</div>
            </div>

            <!-- ====== EDIT CONTENT TAB ====== -->
            <div class="tab-pane fade" id="tab-edit-content" role="tabpanel">
                <div class="d-flex flex-wrap align-items-end mb-3" style="gap:12px">
                    <div style="min-width:130px;max-width:180px;flex:1">
                        <label for="ecJurisdiction" class="mb-1"><strong>Working jurisdiction:</strong></label>
                        <select id="ecJurisdiction" class="form-control form-control-sm" style="width:100%"></select>
                    </div>
                </div>

                <div class="rounded mb-3" id="ecLangSynthesisSection" style="background:#fff7ec;border:1.5px solid #d29a52">
                    <div class="d-flex flex-wrap align-items-center p-2" style="gap:10px;cursor:pointer" onclick="_ecToggleLangSynthesisCollapse()">
                        <i class="fa fa-caret-right" id="ecLangSynthesisCaret" style="font-size:1.4em;width:1em;text-align:center;color:#8b5e3c"></i>
                        <strong><i class="fa fa-magic"></i> Language Synthesis</strong>
                        <small class="text-muted">Generate AI-drafted Adaptive Topic text for a jurisdiction's topics using verified, currently configured sources, then review and approve results.</small>
                    </div>
                    <div id="ecLangSynthesisBody" style="display:none;padding:0 8px 8px 8px">
                        <div class="d-flex flex-wrap align-items-center justify-content-end" style="gap:12px">
                            <div class="d-flex" style="gap:6px">
                                <select id="ecSynthesisScope" class="form-control form-control-sm" style="width:190px">
                                    <option value="all">All</option>
                                    <option value="topic">Topic</option>
                                    <option value="topic_key">Topic/Subtopic</option>
                                </select>
                                <select id="ecSynthesisTarget" class="form-control form-control-sm" style="width:280px;display:none" multiple size="4" title="Hold Cmd (Mac) or Ctrl (Windows) and click to select multiple, or Shift-click for a range.">
                                    <option value="">Select…</option>
                                </select>
                                <div class="d-flex align-items-center border rounded" style="gap:8px;padding:4px 8px;background:#fff" title="Choose which jurisdiction level(s) to generate text for. Defaults are based on the 'Working jurisdiction:' selection above.">
                                    <label class="form-check mb-0 d-flex align-items-center" for="ecSynthLevelSpecific" style="gap:3px">
                                        <input class="form-check-input position-static m-0" type="checkbox" id="ecSynthLevelSpecific">
                                        <span class="small" id="ecSynthLevelSpecificLabel">Local jurisdiction</span>
                                    </label>
                                    <label class="form-check mb-0 d-flex align-items-center" for="ecSynthLevelUsDefault" style="gap:3px">
                                        <input class="form-check-input position-static m-0" type="checkbox" id="ecSynthLevelUsDefault">
                                        <span class="small" id="ecSynthLevelUsDefaultLabel">Nation default</span>
                                    </label>
                                    <label class="form-check mb-0 d-flex align-items-center" for="ecSynthLevelGlobalDefault" style="gap:3px">
                                        <input class="form-check-input position-static m-0" type="checkbox" id="ecSynthLevelGlobalDefault">
                                        <span class="small" id="ecSynthLevelGlobalDefaultLabel">Global default</span>
                                    </label>
                                </div>
                                <label class="form-check mb-0 d-flex align-items-center" for="ecForceSynthesis" style="gap:4px" title="Force AI regeneration of text using guidance editable by clicking subtopic in first column.">
                                    <input class="form-check-input position-static m-0" type="checkbox" id="ecForceSynthesis" title="Force AI regeneration of text using guidance editable by clicking subtopic in first column.">
                                    <span class="small">Force regenerate</span>
                                </label>
                                <label class="form-check mb-0 d-flex align-items-center" for="ecOnlyMissingOrStale" style="gap:4px" title="Generate only topics with no local text yet, or whose linked source text changed since this text was accepted. Screens all active sources once before generating, so this check reflects each source's current page.">
                                    <input class="form-check-input position-static m-0" type="checkbox" id="ecOnlyMissingOrStale" title="Generate only topics with no local text yet, or whose linked source text changed since this text was accepted. Screens all active sources once before generating, so this check reflects each source's current page.">
                                    <span class="small">Only missing or out of date</span>
                                </label>
                                <button class="btn btn-sm btn-outline-primary" id="ecBtnGenerateLanguage" title="Generate text for selected jurisdiction's topic(s), unless current text substantially meets previously specified guidance. Guidance can be edited by clicking subtopic in first column." onclick="_ecRunSynthesisForCurrentJurisdiction()">
                                    <i class="fa fa-magic"></i> Generate Jurisdiction-aligned Language
                                </button>
                                <button class="btn btn-sm btn-outline-secondary" id="ecBtnToggleLanguageReview" title="Show or hide the review panel with recommended text, decisions, and apply controls for this jurisdiction." onclick="_ecToggleLanguageReview()">
                                    <i class="fa fa-list"></i> View Language Review
                                </button>
                                <button class="btn btn-sm btn-outline-secondary" id="ecBtnViewSynthesisAuditLog" title="Open the Audit Log tab filtered to this jurisdiction to see every Generate request and its result, including runs whose records are not currently visible in the review panel." onclick="_ecViewAuditLogForJurisdiction()">
                                    <i class="fa fa-history"></i> View Audit Log
                                </button>
                            </div>
                        </div>
                        <div id="ecSynthesisScopeSummary" class="text-muted mt-2" style="font-size:0.85em">Scope: All (0 Topic/Subtopics)</div>
                        <div id="ecLangStatus" style="font-size:0.85em;margin-top:6px"></div>
                        <div id="ecLangLoadNote" class="text-muted" style="font-size:0.82em;margin-top:2px"></div>
                        <div id="ecLangReviewTargetNote" class="text-muted" style="font-size:0.82em;margin-top:2px;font-weight:600"></div>
                        <div id="ecLangCheckPanelHostWrap" style="margin-top:8px"></div>
                    </div>
                </div>

                <div class="d-flex flex-wrap align-items-end mb-3" style="gap:12px">
                    <div>
                        <label for="ecCategoryFilter" class="mb-1"><strong>Topic:</strong></label>
                        <select id="ecCategoryFilter" class="form-control form-control-sm" style="width:170px">
                            <option value="">All topics</option>
                        </select>
                    </div>
                    <div style="min-width:220px;max-width:320px;flex:1">
                        <label for="ecTopicFilter" class="mb-1"><strong>Topic filter:</strong></label>
                        <input id="ecTopicFilter" class="form-control form-control-sm" placeholder="e.g. fiduciary, notice, disclosure">
                    </div>
                    <div class="ml-auto d-flex" style="gap:6px">
                        <button class="btn btn-sm btn-outline-primary" data-toggle="modal" data-target="#addTopicSubtopicModal" title="Add a new Topic/Subtopic identifier to the Jurisdiction Context Engine taxonomy and seed optional composition guidance.">
                            <i class="fa fa-plus"></i> Add Topic/Subtopic
                        </button>
                        <button class="btn btn-sm" style="background:transparent;border-color:#8b5e3c;color:#8b5e3c" data-toggle="modal" data-target="#topicMutationModal" id="btnOpenRenameTopicSubtopic" title="Rename an existing Topic/Subtopic identifier with previewed impact checks before applying changes.">
                            <i class="fa fa-edit"></i> Rename Topic/Subtopic
                        </button>
                        <button class="btn btn-sm btn-outline-danger" data-toggle="modal" data-target="#topicMutationModal" id="btnOpenRetireTopicSubtopic" title="Retire an existing Topic/Subtopic identifier with previewed impact checks before applying changes.">
                            <i class="fa fa-archive"></i> Retire Topic/Subtopic
                        </button>
                        <button class="btn btn-sm btn-outline-secondary" id="btnUpdateAfterTopicChange" title="Run after topic or jurisdiction changes so setup lists reflect your latest updates.">
                            <i class="fa fa-refresh"></i> Refresh Setup Lists
                        </button>
                    </div>
                    <div id="updateSystemRecordsInlineStatus" class="text-muted" style="width:100%;font-size:0.85em;display:none;"></div>
                </div>

                <div class="d-flex flex-wrap align-items-stretch mb-3" style="gap:12px">
                    <div class="border rounded p-2" style="background:#f8f9fb; min-width:200px; flex:1">
                        <div><strong>Display:</strong></div>
                        <label class="mb-0 d-flex align-items-center" for="ecDisplayAllEntries" style="gap:8px;cursor:pointer">
                            <input type="radio" name="ecDisplayMode" id="ecDisplayAllEntries" value="all" checked>
                            <span>All Entries</span>
                        </label>
                        <label class="mb-0 d-flex align-items-center" for="ecDisplayTemplateEntries" style="gap:8px;cursor:pointer">
                            <input type="radio" name="ecDisplayMode" id="ecDisplayTemplateEntries" value="template">
                            <span id="ecDisplayTemplateEntriesLabel">All Entries in Template</span>
                        </label>
                        <div class="mt-1">
                            <label for="ecTemplateSelect" class="mb-1" style="font-size:0.85em;color:#495057"><strong>Template:</strong></label>
                            <select id="ecTemplateSelect" class="form-control form-control-sm">
                                <option value="">Auto (inferred from current context)</option>
                            </select>
                        </div>
                    </div>

                    <div class="border rounded p-2" style="background:#f8f9fb; width:200px; flex-shrink:0">
                        <div><strong>Sort:</strong></div>
                        <label class="mb-0 d-flex align-items-center" for="ecSortByTopic" style="gap:8px;cursor:pointer">
                            <input type="radio" name="ecSortMode" id="ecSortByTopic" value="topic" checked>
                            <span>By Topic</span>
                        </label>
                        <label class="mb-0 d-flex align-items-center" for="ecSortInTemplateOrder" style="gap:8px;cursor:pointer">
                            <input type="radio" name="ecSortMode" id="ecSortInTemplateOrder" value="template">
                            <span>In Template Order</span>
                        </label>
                    </div>

                    <div class="border rounded p-2" style="background:#f8f9fb; flex:1">
                        <div><strong>Display Jurisdiction Levels:</strong></div>
                        <div class="text-muted" style="font-weight:600;">Legend:</div>
                        <label class="mb-0" for="ecLevelSpecific">
                            <input type="checkbox" id="ecLevelSpecific" checked>
                            <span id="ecLevelSpecificLabel">Local jurisdiction</span>
                        </label>
                        <label class="mb-0" for="ecLevelUsDefault">
                            <input type="checkbox" id="ecLevelUsDefault" checked>
                            <span id="ecLevelUsDefaultLabel">Nation default</span>
                        </label>
                        <label class="mb-0" for="ecLevelGlobalDefault">
                            <input type="checkbox" id="ecLevelGlobalDefault" checked>
                            <span>Global default</span>
                        </label>
                        <div id="ecTemplateContextStatus" class="text-muted mt-1" style="font-size:0.82em"></div>
                    </div>
                </div>

                <!-- Mode controls bar -->
                <div class="border rounded p-2 mb-3" style="background:#f8f9fb">
                    <div class="d-flex flex-wrap align-items-center" style="gap:18px">
                        <div class="form-check" title="Unchecked means edits apply directly to the shared system base and require system permission. Checked means edits create or update only your author-layer override.">
                            <input class="form-check-input" type="checkbox" id="ecEditAuthorLevel">
                            <label class="form-check-label" for="ecEditAuthorLevel">
                                <strong>Edit Author Override</strong>
                                <span id="ecEditAuthorLevelHint" class="text-muted" style="font-size:0.85em">(unchecked = edit System base)</span>
                            </label>
                        </div>
                        <div class="form-check" title="When enabled, clicking a cell opens an AI Review and Edit workflow before manual editing begins. This preference is remembered between sessions.">
                            <input class="form-check-input" type="checkbox" id="ecAIReview">
                            <label class="form-check-label" for="ecAIReview">
                                <strong>Precede Edits with AI Review</strong>
                                <span class="text-muted" style="font-size:0.85em">(slower)</span>
                            </label>
                        </div>
                        <div class="ml-auto">
                            <span class="badge badge-info" id="ecModeBadge" style="font-size:0.9em;padding:6px 10px">Mode: System &middot; Direct Edit</span>
                        </div>
                    </div>
                </div>

                <div id="ecSummary" class="d-flex flex-wrap mb-2" style="gap:10px"></div>

                <div class="text-muted lp-legend mb-2">
                    <span style="font-weight:600; color:#495057; margin-right:4px;">Legend:</span>
                    <span class="lp-legend-item"><span class="lp-cell level-local"></span><span>local jurisdiction</span></span>
                    <span class="lp-legend-item"><span class="lp-cell level-us-default"></span><span>nation/default fallback</span></span>
                    <span class="lp-legend-item"><span class="lp-cell level-global-default"></span><span>global/default fallback</span></span>
                    <span class="lp-legend-item"><span class="lp-cell empty"></span><span>none</span></span>
                </div>

                <div id="ecGridWrap" class="lp-loading" style="margin-left:-999px; margin-right:-999px; padding-left:999px; padding-right:999px;">Select a jurisdiction to load content.</div>
            </div>

            <!-- ====== SOURCES TAB ====== -->
            <div class="tab-pane fade" id="tab-sources" role="tabpanel">
                <div style="border-style:solid; border-width:.5px; padding: 10px 10px 0px 10px;   margin-bottom:10px">
                    <div style="line-height:1.5;">
                        <p class="text-muted">
                            <em>Sources</em> are records of the statutes, regulations, court decisions, and official guidance used to customize generated text to applicable governing authority. <em>Verification</em> confirms sources are current and relevant to topics and subtopics. It can be conducted at any time but should be conducted at least once annually near year-end (configured review window: <?php echo htmlspecialchars($srVerificationWindowText, ENT_QUOTES, 'UTF-8'); ?>) so legal updates can be captured before drafting.
                            (Review and approval happen in the <strong>Topics</strong> tab, where the system generates and edits jurisdiction-aligned language. Language is not approved as legally accurate until a qualified attorney has reviewed and approved it.)
                        </p>
                        <button type="button" class="btn btn-sm btn-outline-secondary mb-2" title="Return to the Sources jurisdiction list." onclick="return _returnToJurisdictionReviewList()">
                            <i class="fa fa-arrow-left"></i> Back to jurisdictions
                        </button>
                    </div>
                </div>

                <div class="d-flex flex-wrap align-items-end mb-3" style="gap:14px">
                    <div>
                        <label for="sourcesLayer" class="mb-1"><strong>Level:</strong></label>
                        <select id="sourcesLayer" class="form-control form-control-sm" style="width:170px">
                            <option value="system">System base</option>
                            <option value="author">Author override</option>
                        </select>
                    </div>
                    <div style="flex:1;min-width:120px;max-width:180px">
                        <label for="sourcesFilter" class="mb-1"><strong>Filter jurisdictions:</strong></label>
                        <input type="text" id="sourcesFilter" class="form-control form-control-sm"
                            placeholder="Type to filter (e.g., us, global, ca)…">
                    </div>
                </div>
                <div id="sourceDiscoveryReviewPanel" style="display:none"></div>
                <div id="sourcesWrap" class="lp-loading"><i class="fa fa-spinner fa-spin lp-loading-spinner"></i>Loading…</div>
            </div>

            <!-- ====== CACHE TAB ====== -->
            <div class="tab-pane fade" id="tab-cache" role="tabpanel">
                <div id="cacheStatsWrap" class="lp-loading"><i class="fa fa-spinner fa-spin lp-loading-spinner"></i>Loading…</div>
                <div class="mt-3">
                    <button class="btn btn-warning btn-sm" id="btnClearCache">
                        <i class="fa fa-trash"></i> Clear All Cache Entries
                    </button>
                    <span class="text-muted ml-2" style="font-size:0.85em">
                        Removes AI zone cache only. Adaptive Topic files are not affected.
                    </span>
                </div>

                <hr>
                <div class="d-flex flex-wrap align-items-end" style="gap:10px">
                    <div style="min-width:220px">
                        <label for="occCacheTemplateFilter" class="mb-1"><strong>Template path contains:</strong></label>
                        <input type="text" id="occCacheTemplateFilter" class="form-control form-control-sm" placeholder="Directors_Handbook/core.md">
                    </div>
                    <div style="min-width:160px">
                        <label for="occCacheJurisdictionFilter" class="mb-1"><strong>Jurisdiction:</strong></label>
                        <input type="text" id="occCacheJurisdictionFilter" class="form-control form-control-sm" placeholder="us/ca">
                    </div>
                    <div style="min-width:180px">
                        <label for="occCacheTopicFilter" class="mb-1"><strong>Topic/Subtopic:</strong></label>
                        <input type="text" id="occCacheTopicFilter" class="form-control form-control-sm" placeholder="disclosure/annual_disclosure">
                    </div>
                    <div style="min-width:90px">
                        <label for="occCacheLimit" class="mb-1"><strong>Limit:</strong></label>
                        <input type="number" id="occCacheLimit" class="form-control form-control-sm" value="200" min="1" step="1">
                    </div>
                    <div>
                        <button class="btn btn-info btn-sm" id="btnListOccurrenceCache">
                            <i class="fa fa-list"></i> List Occurrence Cache
                        </button>
                    </div>
                    <div>
                        <button class="btn btn-outline-primary btn-sm" id="btnUsePreviewOccurrenceCache">
                            <i class="fa fa-bullseye"></i> Use Current Preview
                        </button>
                    </div>
                    <div>
                        <button class="btn btn-outline-danger btn-sm" id="btnClearOccurrenceCache">
                            <i class="fa fa-trash"></i> Clear Filtered
                        </button>
                    </div>
                    <div class="form-check mb-1">
                        <input class="form-check-input" type="checkbox" id="occCacheDryRun" checked>
                        <label class="form-check-label" for="occCacheDryRun" style="font-size:0.9em">Dry run</label>
                    </div>
                </div>
                <div id="occurrenceCacheWrap" class="lp-loading mt-2">Not loaded.</div>
            </div>

            <!-- ====== AUDIT LOG TAB ====== -->
            <div class="tab-pane fade" id="tab-audit" role="tabpanel">
                <div id="auditStorageStatsWrap" class="mb-3 lp-loading"><i class="fa fa-spinner fa-spin lp-loading-spinner"></i>Loading audit storage stats…</div>
                <div class="d-flex flex-wrap align-items-end mb-3" style="gap:10px">
                    <div style="min-width:260px;max-width:340px">
                        <label for="auditJurisdiction" class="mb-1">
                            <strong>Filter by jurisdiction</strong> <small class="text-muted">(optional)</small>:
                        </label>
                        <select id="auditJurisdiction" class="form-control" style="width:100%">
                            <option value="">— All —</option>
                        </select>
                    </div>
                    <div style="width:90px">
                        <label for="auditLimit" class="mb-1"><strong>Limit:</strong></label>
                        <select id="auditLimit" class="form-control" style="width:100%">
                            <option>50</option>
                            <option selected>100</option>
                            <option>250</option>
                            <option>500</option>
                        </select>
                    </div>
                    <div>
                        <button class="btn btn-primary btn-sm" id="btnRefreshAudit">Refresh</button>
                    </div>
                </div>
                <div id="auditWrap" class="lp-loading"><i class="fa fa-spinner fa-spin lp-loading-spinner"></i>Loading…</div>
            </div>

            <!-- ====== DEPENDENCIES TAB ====== -->
            <div class="tab-pane fade" id="tab-deps" role="tabpanel">
                <p class="text-muted">
                    Bidirectional mapping of legal-resource usage:
                    <strong>Document → Resources</strong> and <strong>Resource → Documents</strong>.
                </p>
                <div class="d-flex flex-wrap align-items-end mb-3" style="gap:10px">
                    <div style="min-width:280px;max-width:420px;flex:1">
                        <label for="depsDocFilter" class="mb-1"><strong>Filter documents/resources:</strong></label>
                        <input id="depsDocFilter" class="form-control form-control-sm" placeholder="e.g. Directors_Handbook, fiduciary, open_meeting">
                    </div>
                    <div class="form-check mb-0" style="padding-left:1.5rem;min-width:180px">
                        <input class="form-check-input" type="checkbox" id="depsSortByTopic" checked>
                        <label class="form-check-label" for="depsSortByTopic">
                            Sorted by Topic
                        </label>
                    </div>
                    <div>
                        <button class="btn btn-sm btn-primary" id="btnRefreshDeps">
                            <i class="fa fa-sync"></i> Refresh
                        </button>
                    </div>
                    <div>
                        <button class="btn btn-sm btn-outline-secondary" id="btnExportDepsDocsCsv">
                            <i class="fa fa-download"></i> Export Docs CSV
                        </button>
                    </div>
                    <div>
                        <button class="btn btn-sm btn-outline-secondary" id="btnExportDepsResCsv">
                            <i class="fa fa-download"></i> Export Resources CSV
                        </button>
                    </div>
                </div>
                <div id="depsSummary" class="text-muted mb-2"></div>
                <div class="mb-3">
                    <h5 class="mb-2">Document → Resources</h5>
                    <div class="border rounded p-2 mb-2" style="background:#f8f9fb">
                        <div style="font-weight:600;margin-bottom:4px">Line Link Level Legend</div>
                        <div class="lp-legend">
                            <span class="lp-legend-item"><span class="lp-cell dep-level-specific"></span><span>working jurisdiction</span></span>
                            <span class="lp-legend-item"><span class="lp-cell dep-level-us-default"></span><span>nation/default fallback</span></span>
                            <span class="lp-legend-item"><span class="lp-cell dep-level-global-default"></span><span>global/default fallback</span></span>
                        </div>
                    </div>
                    <div id="depsDocWrap" class="lp-loading"><i class="fa fa-spinner fa-spin lp-loading-spinner"></i>Loading…</div>
                </div>
                <div>
                    <h5 class="mb-2">Resource → Documents</h5>
                    <div id="depsResWrap" class="lp-loading"><i class="fa fa-spinner fa-spin lp-loading-spinner"></i>Loading…</div>
                </div>
            </div>
        </div>
    </div>

    <div id="refPreviewOverlay" class="lp-ref-preview-overlay" onclick="closeReferencePreview()"></div>
    <aside id="refPreviewPane" class="lp-ref-preview-pane" aria-hidden="true">
        <div class="lp-ref-preview-header">
            <div>
                <h5 class="lp-ref-preview-title">Template Reference Preview</h5>
                <div id="refPreviewMeta" class="lp-ref-preview-meta">Click a line marker to preview context.</div>
            </div>
            <button class="btn btn-sm" id="btnRefPreviewClose" onclick="closeReferencePreview()" aria-label="Close preview" title="Close this reference preview and return to the dependency view without leaving the current page."><i class="fa fa-times"></i></button>
        </div>
        <div id="refPreviewBody" class="lp-ref-preview-body">
            <div class="text-muted px-3">No reference selected.</div>
        </div>
        <div class="lp-ref-preview-footer">
            <div class="d-flex ml-auto" style="gap:8px;justify-content:flex-end">
                <button class="btn btn-sm btn-outline-secondary" id="btnRefCancel" onclick="closeReferencePreview()">Cancel</button>
                <button class="btn btn-sm btn-outline-primary" id="btnRefCopyLocator" onclick="copyReferenceLocator()">Copy Locator</button>
                <button class="btn btn-sm btn-success" id="btnRefOpenEditor" onclick="openReferenceInEditor()">Edit Template</button>
            </div>
        </div>
    </aside>

    <!-- ============ ADD TOPIC/SUBTOPIC MODAL ============ -->
    <div class="modal fade" id="addTopicSubtopicModal" tabindex="-1" role="dialog">
        <div class="modal-dialog modal-lg" role="document" style="max-width:800px">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Add Topic/Subtopic</h5>
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                </div>
                <div class="modal-body">
                    <small class="text-muted d-block mb-2">
                        Adds a new Topic/Subtopic identifier to <code>manifest.json</code> and optional
                        composition guidance to <code>adaptive_topic_catalog.json</code>.
                    </small>
                    <div class="form-row">
                        <div class="form-group col-6">
                            <label>Topic <span class="text-danger">*</span></label>
                            <input type="text" id="newTopicCategory" class="form-control" placeholder="open_meeting" style="text-transform:lowercase">
                            <small class="text-muted">lowercase letters, numbers, underscore, hyphen</small>
                        </div>
                        <div class="form-group col-6">
                            <label>Subtopic <span class="text-danger">*</span></label>
                            <input type="text" id="newTopicSubKey" class="form-control" placeholder="notice_requirement" style="text-transform:lowercase">
                            <small class="text-muted">lowercase letters, numbers, underscore, hyphen</small>
                        </div>
                    </div>

                    <div class="form-group">
                        <label>Topic description <small class="text-muted">(required for a new topic)</small></label>
                        <textarea id="newTopicCategoryDescription" class="form-control" rows="2" placeholder="e.g., Board meeting transparency, notice, executive session rules"></textarea>
                    </div>

                    <div class="form-group">
                        <label>Subtopic description <span class="text-danger">*</span></label>
                        <textarea id="newTopicDescription" class="form-control" rows="2" placeholder="e.g., Required advance notice period and delivery method for board meetings"></textarea>
                    </div>

                    <div class="form-group">
                        <label>Curated Source Search Terms <small class="text-muted" title="Search terms used by the AI during source discovery to find relevant statutes for this topic."><i class="fa fa-info-circle"></i> (optional)</small></label>
                        <textarea id="newTopicSearchTerms" class="form-control" rows="2" placeholder="e.g., notice&#10;board meeting&#10;agenda&#10;advance notice"></textarea>
                        <small class="text-muted">One term per line, using the wording statutes use. <strong>Leave empty and terms will be drafted for you</strong> (one AI call), so the topic is not left searching on its own name.</small>
                    </div>

                    <div class="form-group">
                        <label>Seed topic defaults from <small class="text-muted">(optional)</small></label>
                        <input type="text" id="newTopicSeedCategory" class="form-control" placeholder="e.g. open_meeting">
                    </div>

                    <div class="border rounded p-2" style="background:#f8f9fb">
                        <div class="mb-2"><strong>Optional Topic Guidance</strong></div>
                        <p class="mb-2 text-muted" style="font-size:0.9em">These optional settings influence future generated recommendations for this Topic/Subtopic. They do not regenerate the current recommendation automatically.</p>
                        <div class="form-group mb-2">
                            <label>Entry purpose</label>
                            <textarea id="newTopicEntryPurpose" class="form-control" rows="2" placeholder="e.g., Explain board meeting notice, agenda, and open meeting transparency obligations."></textarea>
                        </div>
                        <div class="form-row">
                            <div class="form-group col-4 mb-2">
                                <label>Placement mode</label>
                                <select id="newTopicPlacementMode" class="form-control">
                                    <option value="">(inherit defaults)</option>
                                    <option value="inline">inline</option>
                                    <option value="standalone">standalone</option>
                                    <option value="flexible">flexible</option>
                                </select>
                            </div>
                            <div class="form-group col-4 mb-2">
                                <label>Min words</label>
                                <input type="number" min="0" id="newTopicMinWords" class="form-control" placeholder="100">
                            </div>
                            <div class="form-group col-4 mb-2">
                                <label>Max words</label>
                                <input type="number" min="0" id="newTopicMaxWords" class="form-control" placeholder="250">
                            </div>
                        </div>
                        <div class="form-group mb-2">
                            <label>Structure hint</label>
                            <select id="newTopicStructureHint" class="form-control">
                                <option value="">(inherit defaults)</option>
                                <option value="single_sentence">single_sentence</option>
                                <option value="single_paragraph">single_paragraph</option>
                                <option value="multi_paragraph">multi_paragraph</option>
                                <option value="list">list</option>
                                <option value="mixed">mixed</option>
                            </select>
                        </div>
                        <div class="form-group mb-2">
                            <label>Must include <small class="text-muted">(one per line)</small></label>
                            <textarea id="newTopicMustInclude" class="form-control" rows="4" placeholder="e.g., Notice deadline (e.g., 7 days before meeting)&#10;Delivery method (email, mail, or hand delivery)&#10;Public access details"></textarea>
                        </div>
                        <div class="form-group mb-0">
                            <label>Must avoid <small class="text-muted">(one per line)</small></label>
                            <textarea id="newTopicMustAvoid" class="form-control" rows="4" placeholder="e.g., Vague language like 'may' or 'should'&#10;Contradicting state law requirements&#10;Assuming knowledge of internal procedures"></textarea>
                        </div>
                        <div class="form-group mb-0 mt-2">
                            <label>Variable focus <small class="text-muted">(one per line — profile fields the AI should treat as most relevant to this entry)</small></label>
                            <textarea id="newTopicVariableFocus" class="form-control" rows="4" placeholder="e.g., &#10;state&#10;assn_name&#10;num_directors"></textarea>
                        </div>
                    </div>
                    <div class="form-group mb-0 mt-2">
                        <small class="text-muted">Resolved Topic/Subtopic: <code id="newTopicKeyPreview">—</code></small>
                    </div>
                </div>
                <div class="modal-footer">
                    <button class="btn btn-secondary" data-dismiss="modal">Cancel</button>
                    <button class="btn btn-primary" id="btnCreateTopicSubtopic">
                        <i class="fa fa-plus"></i> Create
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- ============ TOPIC RENAME/RETIRE MODAL ============ -->
    <div class="modal fade" id="topicMutationModal" tabindex="-1" role="dialog">
        <div class="modal-dialog modal-lg" role="document" style="max-width:900px">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="tmModalTitle">Topic/Subtopic Mutation</h5>
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-danger py-2 px-3 mb-2" role="alert" style="font-weight:600">
                        WARNING: Any templates that rely upon a Topic or Subtopic that has been renamed, moved or retired will be invalidated and no longer work.
                    </div>
                    <p class="text-muted mb-2" style="font-size:0.9em">Apply runs validation checks automatically before any mutation is written.</p>
                    <div class="border rounded p-2 mb-2" style="background:#fff">
                        <div class="mb-2"><strong>Operate on:</strong></div>
                        <div class="d-flex flex-wrap align-items-center" style="gap:16px">
                            <label class="mb-0 d-flex align-items-center" for="tmScopeSubtopic" style="gap:8px;cursor:pointer">
                                <input type="radio" name="tmMutationScope" id="tmScopeSubtopic" value="subtopic" checked>
                                <span>Subtopic</span>
                            </label>
                            <label class="mb-0 d-flex align-items-center" for="tmScopeTopic" style="gap:8px;cursor:pointer">
                                <input type="radio" name="tmMutationScope" id="tmScopeTopic" value="topic">
                                <span>Topic</span>
                            </label>
                        </div>
                        <div id="tmScopeWarning" class="text-danger mt-2" style="display:none;font-weight:600">WARNING: Any subtopics under this topic will be affected.</div>
                    </div>
                    <div class="form-row align-items-end">
                        <div class="form-group col-md-3" style="max-width:100px;flex:0 0 100px">
                            <label><strong>Operation</strong></label>
                            <input id="tmOperationDisplay" class="form-control" readonly>
                            <input id="tmOperation" type="hidden" value="rename">
                        </div>
                        <div class="form-group col-md-4">
                            <label><strong>Source topic</strong></label>
                            <select id="tmFromTopicKey" class="form-control">
                                <option value="">Select a subtopic…</option>
                            </select>
                        </div>
                        <div class="form-group col-md-2" id="tmToTopicCategoryWrap" style="min-width:200px;max-width:200px;flex:0 0 200px">
                            <label><strong>Topic</strong></label>
                            <input id="tmNewDestinationCategory" class="form-control" readonly>
                        </div>
                        <div class="form-group col-md-3" id="tmToTopicSubKeyWrap">
                            <label><strong>Destination subtopic</strong></label>
                            <input id="tmToTopicKey" class="form-control" style="text-transform:lowercase;width:200px;max-width:200px;">
                        </div>
                    </div>

                    <div id="tmMoveCategoryRow" class="form-row align-items-center mb-2">
                        <div class="form-group col-md-3 mb-0" style="max-width:100px;flex:0 0 100px"></div>
                        <div class="form-group col-md-4 mb-0"></div>
                        <div class="form-group col-md-2 mb-0" style="min-width:200px;max-width:200px;flex:0 0 200px">
                            <div class="form-check mb-0" id="tmMoveCategoryWrap">
                                <input class="form-check-input" type="checkbox" id="tmMoveCategory">
                                <label class="form-check-label" for="tmMoveCategory" style="white-space:nowrap">Move to different topic</label>
                            </div>
                        </div>
                        <div class="form-group col-md-3 mb-0">
                            <select id="tmTargetCategory" class="form-control form-control-sm" style="display:none;width:200px;max-width:200px">
                                <option value="">Select target topic…</option>
                            </select>
                        </div>
                    </div>

                    <small id="tmScopeHelper" class="text-muted d-block mb-2">Subtopic is locked to the source by default. Enable move only when changing topics.</small>

                    <div class="border rounded p-2 mb-2" style="background:#f8f9fb">
                        <div class="mb-1"><strong>Safety Options</strong></div>
                        <div class="form-row mb-0">
                            <div class="form-group col-md-3 mb-0">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" id="tmAllowOverwriteManifest">
                                    <label class="form-check-label" for="tmAllowOverwriteManifest">Allow manifest overwrite</label>
                                </div>
                            </div>
                            <div class="form-group col-md-3 mb-0">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" id="tmAllowOverwriteCatalog">
                                    <label class="form-check-label" for="tmAllowOverwriteCatalog">Allow catalog overwrite</label>
                                </div>
                            </div>
                            <div class="form-group col-md-3 mb-0">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" id="tmAllowOverwriteFiles">
                                    <label class="form-check-label" for="tmAllowOverwriteFiles">Allow file overwrite</label>
                                </div>
                            </div>
                            <div class="form-group col-md-3 mb-0" id="tmDeleteFilesWrap" style="display:none">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" id="tmDeleteFiles">
                                    <label class="form-check-label" for="tmDeleteFiles">Delete files on retire</label>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div id="tmStatusWrap" style="display:none" class="mt-2">
                        <div id="tmStatusAnnouncement" class="alert py-2 px-3 mb-2" role="status" aria-live="polite"></div>
                        <pre id="tmStatusDetails" class="border rounded p-2" style="display:none;background:#111;color:#e8e8e8;max-height:300px;overflow:auto;font-size:12px"></pre>
                    </div>
                </div>
                <div class="modal-footer d-flex justify-content-between flex-wrap" style="gap:8px">
                    <div class="text-muted" style="font-size:0.85em">Apply first validates blockers/collisions, then performs the mutation when safe.</div>
                    <div class="d-flex flex-wrap" style="gap:6px">
                        <button class="btn btn-secondary" data-dismiss="modal">Close</button>
                        <button class="btn btn-primary" id="btnApplyTopicMutation"><i class="fa fa-check"></i> Apply</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- ============ ADD JURISDICTION MODAL ============ -->
    <!--
        This modal does double duty:
        1. The Country / Region dropdowns are populated live from the
           jurisdiction registry (docs_factory/jurisdictions/registry.json) via
           the listRegistry endpoint.
        2. If the user picks "+ Add new …" from either dropdown, the
           corresponding hidden mini-form appears. On Create, the modal first
           calls registerJurisdiction (writing to the registry + auto-syncing
           profile form dropdowns) and only then calls createJurisdiction to
           create the content folder.
        This keeps the registry and the legal-package content folders in sync —
        no orphaned folders for jurisdictions the profile form cannot select.
    -->
    <div class="modal fade" id="discoveryScopePickerModal" tabindex="-1" role="dialog">
        <div class="modal-dialog modal-lg" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="discoveryPickerTitle">Select</h5>
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                </div>
                <div class="modal-body">
                    <div class="d-flex flex-wrap align-items-center mb-2" style="gap:8px">
                        <input type="text" id="discoveryPickerFilter" class="form-control form-control-sm" style="max-width:260px" placeholder="Filter by name or key…">
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="discoveryPickerSelectAll">Select all shown</button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="discoveryPickerClearAll">Clear all</button>
                        <span id="discoveryPickerCount" class="text-muted ml-auto" style="font-size:0.85em"></span>
                    </div>
                    <div id="discoveryPickerBody" style="max-height:60vh;overflow:auto"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" id="discoveryPickerApply">Use selection</button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="addJurisdictionModal" tabindex="-1" role="dialog">
        <div class="modal-dialog" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Add Jurisdiction</h5>
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                </div>
                <div class="modal-body">
                    <!-- COUNTRY -->
                    <div class="form-group">
                        <label>Country</label>
                        <select id="newJCountrySelect" class="form-control">
                            <option value="">— Loading registry —</option>
                        </select>
                    </div>

                    <!-- New-country inline form (hidden until "+ Add new country" is picked) -->
                    <div id="newJCountryNewForm" class="form-group p-2" style="display:none; border: 1px dashed #6c757d; background: #f8f9fa;">
                        <small class="text-muted d-block mb-2">
                            <strong>Registering a new country.</strong> This adds an entry to the
                            jurisdiction registry and is visible to all profile forms.
                        </small>
                        <div class="form-row">
                            <div class="col-3">
                                <label class="small mb-1">Code <small class="text-muted">(ISO 3166-1 alpha-2)</small></label>
                                <input type="text" id="newJCountryNewCode" class="form-control" placeholder="it" maxlength="2" style="text-transform:lowercase">
                            </div>
                            <div class="col-9">
                                <label class="small mb-1">Country name</label>
                                <input type="text" id="newJCountryNewLabel" class="form-control" placeholder="Italy">
                            </div>
                        </div>
                    </div>

                    <!-- REGION -->
                    <div class="form-group" id="newJSubdivisionGroup">
                        <label>Region / State / Province</label>
                        <select id="newJSubdivisionSelect" class="form-control">
                            <option value="">— Select a country first —</option>
                        </select>
                    </div>

                    <!-- New-subdivision inline form (hidden until "+ Add new region" is picked) -->
                    <div id="newJSubdivisionNewForm" class="form-group p-2" style="display:none; border: 1px dashed #6c757d; background: #f8f9fa;">
                        <small class="text-muted d-block mb-2">
                            <strong>Registering a new region.</strong> This adds a subdivision under
                            the selected country.
                        </small>
                        <div class="form-row">
                            <div class="col-3">
                                <label class="small mb-1">Code</label>
                                <input type="text" id="newJSubdivisionNewCode" class="form-control" placeholder="lz" maxlength="4" style="text-transform:lowercase">
                            </div>
                            <div class="col-6">
                                <label class="small mb-1">Region name</label>
                                <input type="text" id="newJSubdivisionNewLabel" class="form-control" placeholder="Lazio">
                            </div>
                            <div class="col-3">
                                <label class="small mb-1">ISO 3166-2 <small class="text-muted">(opt.)</small></label>
                                <input type="text" id="newJSubdivisionNewIso" class="form-control" placeholder="IT-LZ" maxlength="6" style="text-transform:uppercase">
                            </div>
                        </div>
                    </div>

                    <!-- DISPLAY LABEL -->
                    <div class="form-group">
                        <label>Display label <small class="text-muted">(shown in admin dashboards)</small></label>
                        <input type="text" id="newJLabel" class="form-control" placeholder="Auto-filled from selection">
                    </div>

                    <!-- LAYER -->
                    <div class="form-group">
                        <label>Layer</label>
                        <select id="newJLayer" class="form-control">
                            <option value="system">System base (kit-wide)</option>
                            <option value="author">Author layer (just for me)</option>
                        </select>
                    </div>

                    <!-- SEED -->
                    <div class="form-group">
                        <label>Seed content from <small class="text-muted">(optional)</small></label>
                        <select id="newJSeed" class="form-control">
                            <option value="">— Start empty —</option>
                            <option value="global/default">global/default (generic principles)</option>
                        </select>
                        <small class="form-text text-muted">
                            If selected, copies all Adaptive Topic files from the chosen jurisdiction
                            as a starting point for the new one. Edit them to add jurisdiction-specific
                            statute citations.
                        </small>
                    </div>

                    <!-- Resolved key preview -->
                    <div class="form-group mb-0">
                        <small class="text-muted">Resolved jurisdiction key:
                            <code id="newJKeyPreview">—</code>
                        </small>
                    </div>
                </div>
                <div class="modal-footer">
                    <button class="btn btn-secondary" data-dismiss="modal">Cancel</button>
                    <button class="btn btn-success" id="btnCreateJurisdiction">
                        <i class="fa fa-plus"></i> Create
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- ============ ATTORNEY REVIEW MODAL ============ -->
    <div class="modal fade" id="attorneyReviewModal" tabindex="-1" role="dialog">
        <div class="modal-dialog" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Stamp Attorney Reviewed</h5>
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                </div>
                <div class="modal-body">
                    <p class="text-muted">
                        Stamps an attorney's external review of this jurisdiction's package
                        in the audit log. Does not modify package files or bump the version.
                    </p>
                    <input type="hidden" id="arJurisdiction">
                    <input type="hidden" id="arLayer">
                    <p><strong>Jurisdiction:</strong> <span id="arJDisplay"></span></p>
                    <div class="form-group">
                        <label>Attorney name <span class="text-danger">*</span></label>
                        <input type="text" id="arName" class="form-control">
                    </div>
                    <div class="form-group">
                        <label>Bar number <small class="text-muted">(optional)</small></label>
                        <input type="text" id="arBar" class="form-control">
                    </div>
                    <div class="form-group">
                        <label>Notes <small class="text-muted">(optional)</small></label>
                        <textarea id="arNote" class="form-control" rows="3"
                            placeholder="Scope of review, conditions, follow-ups…"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button class="btn btn-secondary" data-dismiss="modal">Cancel</button>
                    <button class="btn btn-primary" id="btnSubmitAttorneyReview">Stamp</button>
                </div>
            </div>
        </div>
    </div>

    <!-- ============ AI CHECK REVIEW MODAL ============ -->
    <div class="modal fade" id="checkReviewModal" tabindex="-1" role="dialog">
        <div class="modal-dialog modal-xl" role="document" style="max-width:90vw;width:90vw;">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Review Suggested Update</h5>
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="crJurisdiction">
                    <input type="hidden" id="crRecordId">
                    <p class="mb-2"><strong>Topic:</strong> <span id="crTopicDisplay"></span></p>
                    <div class="form-row">
                        <div class="form-group col-md-6">
                            <label><strong>Context Key</strong> <small class="text-muted">(variant scope)</small></label>
                            <input type="text" id="crContextKey" list="crContextKeyList" class="form-control" placeholder="(optional)">
                            <datalist id="crContextKeyList"></datalist>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group col-md-4">
                            <label id="crPreviousLabel"><strong>Previous Text</strong></label>
                            <textarea id="crPreviousText" class="form-control" rows="12" readonly></textarea>
                            <div class="text-muted" id="crPreviousCounts" aria-live="polite" style="font-size:0.85em"></div>
                        </div>
                        <div class="form-group col-md-4">
                            <label><strong>Recommended Text</strong></label>
                            <textarea id="crRecommendedText" class="form-control" rows="12" readonly></textarea>
                            <div class="text-muted" id="crRecommendedCounts" aria-live="polite" style="font-size:0.85em"></div>
                        </div>
                        <div class="form-group col-md-4">
                            <label id="crAcceptedLabel"><strong>Accepted Text</strong></label>
                            <textarea id="crAcceptedText" class="form-control" rows="12"></textarea>
                            <div class="text-muted" id="crAcceptedCounts" aria-live="polite" style="font-size:0.85em"></div>
                        </div>
                    </div>
                    <div class="mb-2 d-flex flex-wrap align-items-center" style="gap:8px">
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="btnCRGuidance"
                            aria-expanded="false" aria-controls="crGuidanceCollapse"
                            title="Show the Language Synthesis Guidance for this topic/subtopic so you can compare the synthesized text against it.">
                            <i class="fa fa-info-circle"></i> <span id="btnCRGuidanceLabel">See Guidance</span>
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-primary" id="btnCREditGuidance" style="display:none"
                            title="Open the Language Synthesis Guidance editor for this topic/subtopic. Saved changes refresh the panel below.">
                            <i class="fa fa-edit"></i> Edit Guidance
                        </button>
                        <span id="crAuthorityBadge" class="ml-auto"></span>
                        <div class="cr-guidance-collapse w-100" id="crGuidanceCollapse" style="display:none">
                            <div class="cr-guidance-body" id="crGuidanceBody"></div>
                        </div>
                    </div>
                    <div class="form-group mb-0">
                        <label><strong>Review Notes</strong> <small class="text-muted">(optional)</small></label>
                        <textarea id="crDecisionNotes" class="form-control" rows="2" placeholder="Reason for acceptance, edits, rejection, or pending review…"></textarea>
                    </div>
                </div>
                <div class="modal-footer d-flex justify-content-between flex-wrap" style="gap:8px">
                    <div class="text-muted" style="font-size:0.85em">Accepted text may match the recommendation or include operator edits.</div>
                    <div class="d-flex flex-wrap" style="gap:6px">
                        <button class="btn btn-secondary" data-dismiss="modal">Done</button>
                        <button class="btn btn-outline-secondary" id="btnCRDefer">Defer</button>
                        <button class="btn btn-outline-danger" id="btnCRReject">Reject</button>
                        <button class="btn btn-outline-success" id="btnCRAccept">Accept</button>
                        <button class="btn btn-success" id="btnCRAcceptEdits">Accept With Edits</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- ============ OPTIONAL GENERATED LANGUAGE PARAMETERS MODAL ============ -->
    <div class="modal fade" id="adaptiveTopicParamsModal" tabindex="-1" role="dialog">
        <div class="modal-dialog modal-lg modal-dialog-scrollable" role="document" style="max-width:min(1150px, 96vw)">
            <div class="modal-content">
                <div class="modal-header flex-wrap" style="row-gap:6px">
                    <h5 class="modal-title">Topic — Language Synthesis Guidance</h5>
                    <div class="d-flex flex-wrap align-items-center" style="gap:6px;margin-left:auto;margin-right:12px">
                        <button class="btn btn-sm btn-secondary" data-dismiss="modal">Done</button>
                        <button class="btn btn-sm btn-primary" id="btnSaveAdaptiveTopicParamsHeader" disabled>Save Parameters</button>
                    </div>
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                    <div class="d-flex flex-wrap align-items-center justify-content-between w-100" style="gap:8px">
                        <p class="mb-0"><strong>Topic/Subtopic:</strong> <span id="cepTopicDisplay"></span></p>
                        <div class="d-flex" style="gap:6px">
                            <button type="button" class="btn btn-sm btn-outline-secondary" id="btnCepPrev" disabled>&lt; Previous</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary" id="btnCepNext" disabled>Next &gt;</button>
                        </div>
                    </div>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="cepJurisdiction">
                    <input type="hidden" id="cepLayer">
                    <input type="hidden" id="cepTopicKey">
                    <input type="hidden" id="cepContextKey">

                    <div class="border rounded p-2 mb-3" style="background:#f8f9fb">
                        <div class="mb-2"><strong>Topic Baseline Context</strong></div>
                        <div class="text-muted mb-2" style="font-size:0.85em">These values come from manifest taxonomy and always apply to this topic/subtopic. Left column is reference-only and protected from editing.</div>
                        <div class="row" style="font-size:0.82em;color:#6c757d;margin-bottom:4px">
                            <div class="col-md-6"><strong>Reference (protected)</strong></div>
                            <div class="col-md-6"><strong>Override (Optional)</strong></div>
                        </div>
                        <div class="form-row">
                            <div class="form-group col-md-6 mb-2">
                                <label><strong>Topic Description</strong></label>
                                <textarea id="cepEffectiveCategoryDescription" class="form-control" rows="2" readonly></textarea>
                            </div>
                            <div class="form-group col-md-6 mb-2">
                                <label><strong>Topic Description</strong> <button type="button" class="btn btn-link btn-sm p-0 ml-1 cepResetBtn" data-reset="cepEditCategoryDescription" title="Reset to reference"><i class="fa fa-undo"></i> Reset</button></label>
                                <textarea id="cepEditCategoryDescription" class="form-control" rows="2"></textarea>
                                <div id="cepTopicImpactWarning" class="text-danger mt-1" style="display:none;font-weight:600;">WARNING: All subtopics under this topic will be affected</div>
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="form-group col-md-6 mb-2">
                                <label><strong>Subtopic Description</strong></label>
                                <textarea id="cepEffectiveTopicDescription" class="form-control" rows="2" readonly></textarea>
                            </div>
                            <div class="form-group col-md-6 mb-2">
                                <label><strong>Subtopic Description</strong> <button type="button" class="btn btn-link btn-sm p-0 ml-1 cepResetBtn" data-reset="cepEditTopicDescription" title="Reset to reference"><i class="fa fa-undo"></i> Reset</button></label>
                                <textarea id="cepEditTopicDescription" class="form-control" rows="2"></textarea>
                            </div>
                        </div>
                        <div class="form-row mb-0">
                            <div class="form-group col-md-6 mb-0">
                                <label><strong>Curated Source Search Terms</strong> <small class="text-muted" title="These search terms are used by the AI during source discovery. Use extreme care when  editing. If issues are encountered in locating jurisdiction sources, reset to revert to the curated reference in first column."><i class="fa fa-info-circle"></i></small></label>
                                <textarea id="cepEffectiveSearchTerms" class="form-control" rows="4" readonly></textarea>
                            </div>
                            <div class="form-group col-md-6 mb-0">
                                <label><strong>Curated Source Search Terms</strong> <button type="button" class="btn btn-link btn-sm p-0 ml-1 cepResetBtn" data-reset="cepEditSearchTerms" title="Reset to curated reference"><i class="fa fa-undo"></i> Reset</button></label>
                                <textarea id="cepEditSearchTerms" class="form-control" rows="4" oninput="_cepUpdateTermBudget()"></textarea>
                                <small class="text-muted d-block mt-1">Leave blank to use the curated reference (one term per line)</small>
                                <small id="cepTermBudget" class="d-block"></small>
                            </div>
                        </div>
                        <div class="d-flex justify-content-end mt-2">
                            <button class="btn btn-sm btn-outline-primary" id="btnSaveTopicCategoryDescriptions" title="Save edited topic/subtopic descriptions back to manifest taxonomy." disabled>
                                <i class="fa fa-save"></i> Save Topic/Subtopic Descriptions
                            </button>
                        </div>
                    </div>

                    <div class="border rounded p-2" style="background:#fff">
                        <div class="d-flex flex-wrap align-items-center justify-content-between mb-2" style="gap:8px">
                            <div style="font-size:calc(1em + 1pt)"><strong>Optional Language Synthesis Guidance</strong></div>
                            <div class="text-muted" style="font-size:0.82em">Left: effective value currently in force. Right: explicit override for this topic/subtopic.</div>
                        </div>

                        <div class="row" style="font-size:0.82em;color:#6c757d;margin-bottom:4px">
                            <div class="col-md-6"><strong>Effective (Inherited + Override)</strong></div>
                            <div class="col-md-6"><strong>Override (Optional)</strong></div>
                        </div>

                        <div class="form-row">
                            <div class="form-group col-md-6">
                                <label><strong>Entry Purpose</strong></label>
                                <textarea id="cepEffectivePurpose" class="form-control" rows="2" readonly></textarea>
                            </div>
                            <div class="form-group col-md-6">
                                <label><strong>Entry Purpose</strong></label>
                                <textarea id="cepParamPurpose" class="form-control" rows="2"></textarea>
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="form-group col-md-6">
                                <label><strong>Placement Mode</strong></label>
                                <input id="cepEffectivePlacement" type="text" class="form-control" readonly>
                            </div>
                            <div class="form-group col-md-6">
                                <label><strong>Placement Mode</strong></label>
                                <select id="cepParamPlacement" class="form-control">
                                    <option value="">(no override)</option>
                                    <option value="inline">inline</option>
                                    <option value="standalone">standalone</option>
                                    <option value="flexible">flexible</option>
                                </select>
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="form-group col-md-6">
                                <label><strong>Length Min (words)</strong></label>
                                <input id="cepEffectiveMinWords" type="number" class="form-control" readonly>
                            </div>
                            <div class="form-group col-md-6">
                                <label><strong>Length Min (words)</strong></label>
                                <input id="cepParamMinWords" type="number" min="0" class="form-control">
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="form-group col-md-6">
                                <label><strong>Length Max (words)</strong></label>
                                <input id="cepEffectiveMaxWords" type="number" class="form-control" readonly>
                            </div>
                            <div class="form-group col-md-6">
                                <label><strong>Length Max (words)</strong></label>
                                <input id="cepParamMaxWords" type="number" min="0" class="form-control">
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="form-group col-md-6">
                                <label><strong>Structure Hint</strong></label>
                                <input id="cepEffectiveStructure" type="text" class="form-control" readonly>
                            </div>
                            <div class="form-group col-md-6">
                                <label><strong>Structure Hint</strong></label>
                                <select id="cepParamStructure" class="form-control">
                                    <option value="">(no override)</option>
                                    <option value="single_sentence">single_sentence</option>
                                    <option value="single_paragraph">single_paragraph</option>
                                    <option value="multi_paragraph">multi_paragraph</option>
                                    <option value="list">list</option>
                                    <option value="mixed">mixed</option>
                                </select>
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="form-group col-md-6">
                                <label><strong>Must Include</strong> <small class="text-muted">(one per line)</small></label>
                                <textarea id="cepEffectiveMustInclude" class="form-control" rows="4" readonly></textarea>
                            </div>
                            <div class="form-group col-md-6">
                                <label><strong>Must Include</strong> <small class="text-muted">(one per line)</small></label>
                                <textarea id="cepParamMustInclude" class="form-control" rows="4"></textarea>
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="form-group col-md-6">
                                <label><strong>Must Avoid</strong> <small class="text-muted">(one per line)</small></label>
                                <textarea id="cepEffectiveMustAvoid" class="form-control" rows="4" readonly></textarea>
                            </div>
                            <div class="form-group col-md-6">
                                <label><strong>Must Avoid</strong> <small class="text-muted">(one per line)</small></label>
                                <textarea id="cepParamMustAvoid" class="form-control" rows="4"></textarea>
                            </div>
                        </div>

                        <div class="form-row mb-0">
                            <div class="form-group col-md-6 mb-0">
                                <label><strong>Variable Focus</strong> <small class="text-muted">(one per line — profile fields the AI should treat as most relevant to this topic/subtopic)</small></label>
                                <textarea id="cepEffectiveVariableFocus" class="form-control" rows="4" readonly></textarea>
                            </div>
                            <div class="form-group col-md-6 mb-0">
                                <label><strong>Variable Focus</strong> <small class="text-muted">(one per line — profile fields the AI should treat as most relevant to this topic/subtopic)</small></label>
                                <textarea id="cepParamVariableFocus" class="form-control" rows="4"></textarea>
                            </div>
                        </div>
                    </div>

                    <hr class="my-3">

                    <div class="border rounded p-2" style="background:#fff">
                        <div class="mb-2"><strong>Current Adaptive Topic Text by Jurisdiction Level</strong></div>
                        <div id="cepLevelButtonsWrap" class="d-flex flex-wrap mb-2" style="gap:6px"></div>
                        <textarea id="cepLevelText" class="form-control" rows="8" readonly style="font-family:monospace;white-space:pre-wrap;background:#fafafa;overflow-y:hidden;resize:none"></textarea>
                        <div class="text-muted mt-1" style="font-size:0.85em"><span id="cepLevelCounts"></span></div>
                    </div>
                </div>
                <div class="modal-footer d-flex justify-content-between flex-wrap" style="gap:8px">
                    <div class="text-muted" style="font-size:0.85em">Parameters are saved per topic/subtopic override for future generation runs.</div>
                    <div class="d-flex flex-wrap" style="gap:6px">
                        <button class="btn btn-secondary" data-dismiss="modal">Done</button>
                        <button class="btn btn-primary" id="btnSaveAdaptiveTopicParams" disabled>Save Parameters</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="../js/jquery-3.5.1.min.js"></script>
    <script src="../js/popper.min.js"></script>
    <script src="../js/bootstrap-4.4.1.js"></script>
    <script>
        // ===========================================================================
        // Legal Packages Admin — client logic
        // ===========================================================================
        const ENDPOINT = <?php echo json_encode($endpoint); ?>;
        const CURRENT_ADMIN_UID = <?php echo (int)($_SESSION['uid'] ?? 0); ?>;
        const CURRENT_USER_STATE_ABBR = <?php echo json_encode($current_user_state_abbr); ?>;
        const DEP_PATH_ROOTS = <?php echo json_encode($depPathRoots, JSON_UNESCAPED_SLASHES); ?>;
        const LEGAL_CHECK_AUTO_APPLY_MIN_CONFIDENCE_DEFAULT = <?php echo json_encode((float)($legal_check_auto_apply['min_confidence_default'] ?? 0.7)); ?>;
        const LEGAL_CHECK_AUTO_APPLY_MAX_CHANGE_CHARS_DEFAULT = <?php echo json_encode((int)($legal_check_auto_apply['max_change_chars_default'] ?? 2000)); ?>;
        const LEGAL_CHECK_AUTO_APPLY_MAX_CHANGE_CHARS_LIMIT = <?php echo json_encode((int)($legal_check_auto_apply['max_change_chars_limit'] ?? 5000)); ?>;
        const LEGAL_CHECK_AUTO_APPLY_PREV_TEXT_SHORT_THRESHOLD = <?php echo json_encode((int)($legal_check_auto_apply['previous_text_short_threshold'] ?? 5)); ?>;
        const JURISDICTION_ALIGNMENT_THRESHOLDS = <?php echo json_encode($jurisdiction_alignment_indicator ?? [], JSON_UNESCAPED_SLASHES); ?>;
        const REFERENCE_PREVIEW_TARGET_ANCHOR_PX = <?php echo json_encode((int)($reference_preview_target_anchor_px ?? 200)); ?>;
        const SOURCE_DISCOVERY_RECENT_SEARCH_REUSE_WINDOW_HOURS = <?php echo json_encode((int)($source_discovery_policy['recent_search_reuse_window_hours'] ?? 24)); ?>;
        let _activeReferencePreview = null;
        let _activeDependencyLinkKey = '';
        let _previewJurisdiction = '';
        // The jurisdiction whose sources the Sources tab is showing; '' when it shows the list.
        let _srcDetailJurisdiction = '';
        // Chosen in Sources, applied to Topics when that tab is next shown.
        let _ecPendingJurisdiction = '';
        // Set when the user picks a jurisdiction in Topics, so Sources follows on return.
        let _ecJurisdictionPickedInTopics = false;
        let _activeAdaptiveTopicParamsEditor = null;
        const _previewLevelExistsCache = new Map();
        const PREVIEW_LEVEL_EXISTS_TTL_MS = 5000;
        let _pendingPreviewReturnAfterSourceReview = null;
        const _defaultContextKeyProfiles = [];
        let _contextKeyProfiles = _defaultContextKeyProfiles.slice();
        let _contextKeyCatalogLoaded = false;

        async function call(action, params = {}, options = {}) {
            const body = Object.assign({
                action
            }, params);
            const resp = await fetch(ENDPOINT, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify(body),
                signal: options.signal || undefined
            });
            const text = await resp.text();
            let data;
            try {
                data = JSON.parse(text);
            } catch (e) {
                throw new Error('Bad JSON from server: ' + text.substring(0, 200));
            }
            if (!resp.ok) throw new Error(data.error || ('HTTP ' + resp.status));
            return data;
        }

        function escapeHtml(s) {
            return String(s == null ? '' : s)
                .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
        }

        function fmtDate(s) {
            if (!s) return '<span class="text-muted">—</span>';
            const raw = String(s).trim();
            if (!raw) return '<span class="text-muted">—</span>';

            // Preserve plain YYYY-MM-DD values as-is to avoid timezone date shifts.
            if (/^\d{4}-\d{2}-\d{2}$/.test(raw)) {
                return escapeHtml(raw);
            }

            // For full timestamps (ISO/other parseable formats), show local time.
            const dt = new Date(raw);
            if (!Number.isNaN(dt.getTime())) {
                const localText = dt.toLocaleString(undefined, {
                    year: 'numeric',
                    month: '2-digit',
                    day: '2-digit',
                    hour: '2-digit',
                    minute: '2-digit',
                    second: '2-digit',
                    hour12: false,
                    timeZoneName: 'short'
                });
                return escapeHtml(localText);
            }

            return escapeHtml(raw);
        }

        function fmtDateText(s) {
            if (!s) return '—';
            const raw = String(s).trim();
            if (!raw) return '—';
            if (/^\d{4}-\d{2}-\d{2}$/.test(raw)) return raw;
            const dt = new Date(raw);
            if (!Number.isNaN(dt.getTime())) {
                return dt.toLocaleString(undefined, {
                    year: 'numeric',
                    month: '2-digit',
                    day: '2-digit',
                    hour: '2-digit',
                    minute: '2-digit',
                    second: '2-digit',
                    hour12: false,
                    timeZoneName: 'short'
                });
            }
            return raw;
        }

        function getCurrentUserStateAbbr() {
            const fromFields = (window.fields && window.fields.state_abbr) ?
                String(window.fields.state_abbr.value ?? window.fields.state_abbr).trim() : '';
            if (fromFields) return fromFields;
            return String(CURRENT_USER_STATE_ABBR || '').trim();
        }

        function _jurisdictionLabelFromList(list, jKey) {
            const key = String(jKey || '').toLowerCase();
            const match = (list || []).find(j => String(j?.key || '').toLowerCase() === key);
            if (!match) return String(jKey || '');
            return String(match.label || match.key || jKey || '');
        }

        function renderInitializedJurisdictionIndicator(jKey, list = []) {
            const el = document.getElementById('initializedJurisdictionIndicator');
            if (!el) return;

            const key = String(jKey || '').trim();
            if (!key) {
                el.className = 'alert alert-warning py-2 px-3 mb-2';
                el.innerHTML = '<strong>Initialized jurisdiction:</strong> unavailable (using server fallback).';
                el.style.display = '';
                return;
            }

            const label = _jurisdictionLabelFromList(list, key);
            const loweredKey = key.toLowerCase();
            const isGlobalDefault = loweredKey === 'global/default';
            const isCountryDefault = !isGlobalDefault && loweredKey.endsWith('/default');
            const isFallback = isGlobalDefault || isCountryDefault;

            el.className = 'alert ' + (isFallback ? 'alert-warning' : 'alert-success') + ' py-2 px-3 mb-2';
            el.innerHTML = '<strong>Initialized jurisdiction:</strong> ' +
                escapeHtml(label) + ' ' +
                '<span class="text-muted">(' + escapeHtml(key) + ')</span>' +
                (isFallback ? ' <span class="ml-2"><strong>Fallback</strong></span>' : ' <span class="ml-2"><strong>Specific</strong></span>');
            el.style.display = '';
        }

        function _normalizeTooltipText(text) {
            return String(text || '').replace(/\s+/g, ' ').trim();
        }

        const _controlTooltipOverrides = {
            coverageMode: 'Pick whether you want to look at one jurisdiction or compare several at once.',
            coverageJurisdiction: 'Choose the single jurisdiction to inspect in coverage mode.',
            coverageJurisdictions: 'Choose up to five jurisdictions to compare side by side.',
            coverageCategoryFilter: 'Narrow the coverage matrix to one topic.',
            coverageTopicFilter: 'Search the coverage matrix by Topic/Subtopic, description, or keyword.',
            ecJurisdiction: 'Choose which working jurisdiction appears in the Edit by Topic grid when the Working jurisdiction level is enabled.',
            ecCategoryFilter: 'Limit the Edit by Topic grid to one topic so you can work through a narrower slice of content.',
            ecTopicFilter: 'Filter the Edit by Topic grid by Topic/Subtopic, description, or keyword to jump straight to the legal content you want to inspect.',
            ecLevelSpecific: 'Show or hide the column group for the currently selected working jurisdiction.',
            ecLevelUsDefault: 'Show or hide the nation-level default fallback for the selected jurisdiction (for example us/default or ca/default).',
            ecLevelGlobalDefault: 'Show or hide the fallback content from global/default so you can compare jurisdiction-specific text against the global baseline.',
            ecEditAuthorLevel: 'Toggle between editing the shared system baseline and creating or updating your personal author-layer override.',
            ecAIReview: 'When enabled, opening a content cell starts with an AI review before you edit. Normally, this is unnecessary if you already have generated jurisdiction-aligned language for that topic/subtopic.',
            ecSynthesisScope: 'Choose whether to generate language for all Topic/Subtopics, one Topic, or one specific Topic/Subtopic.',
            ecSynthesisTarget: 'Select one or more Topics or Topic/Subtopics to generate when scope is not All. Hold Cmd (Mac) or Ctrl (Windows) and click to select multiple, or Shift-click for a range.',
            btnAIRefreshStatus: 'Reload the AI provider and connection status.',
            btnAITestConnection: 'Run a live connection test against the AI provider.',
            sourcesLayer: 'Choose whether you are viewing the system base or the author override layer.',
            sourcesFilter: 'Filter the Sources accordion by jurisdiction name or code.',
            reviewLayer: 'Choose whether Sources & Review shows system base rows or author override rows.',
            reviewJurisdictionFilter: 'Filter the Sources & Review table by jurisdiction name or code.',
            reviewAuthorUid: 'When Level is Author override, enter the author user_ID whose override layer you want to inspect.',
            btnClearCache: 'Clear AI cache entries without touching the legal content files.',
            occCacheTemplateFilter: 'Filter occurrence-cache entries by template path substring.',
            occCacheJurisdictionFilter: 'Filter occurrence-cache entries by jurisdiction key (for example us/ca).',
            occCacheTopicFilter: 'Filter occurrence-cache entries by exact Topic/Subtopic.',
            occCacheLimit: 'Maximum number of occurrence-cache rows to load.',
            btnListOccurrenceCache: 'Load occurrence-scoped cache entries using the current filters.',
            btnUsePreviewOccurrenceCache: 'Populate occurrence-cache filters from the active dependency preview context, then load matching rows.',
            btnClearOccurrenceCache: 'Delete occurrence-cache entries matching current filters. Use dry run first to preview.',
            occCacheDryRun: 'When enabled, shows what would be deleted without deleting files.',
            sourcesSetupHeading: 'Set up source information for jurisdictions in this section.',
            setupRefreshHeading: 'Refresh setup lists after topic or jurisdiction changes.',
            setupLoadSourcesHeading: 'Preview and import source details entered in a manual research worksheet.',
            setupAiStatusHeading: 'Check current AI connection status and run a connection test.',
            findSourcesHeading: 'Ask AI to locate likely official legal sources for selected jurisdictions and topics. Qualified results are saved automatically; reviewable results need your decision.',
            rolloutBatchProfile: 'Select how many items to place in each worksheet group. Picking a profile clears any custom value.',
            rolloutBatchCustom: 'Enter a custom size (25 to 5000 items per group). Entering a value clears the selected profile.',
            btnRunGuidedSetup: 'Create a blank source-research task list for all registered jurisdictions and current topics. Use this only when research will be completed outside this page.',
            btnToggleSetupAdvanced: 'Show or hide detailed setup controls used less often.',
            btnRegenerateRollout: 'Required after adding, renaming, retiring, or moving Topic/Subtopic identifiers (or adding jurisdictions). This updates system records and research lists so your change is recognized everywhere.',
            btnUpdateAfterTopicChange: 'Required after adding, renaming, retiring, or moving Topic/Subtopic identifiers (or adding jurisdictions). This updates system records and research lists so your change is recognized everywhere.',
            btnBuildSourceBatches: 'Optional. Create smaller US research worksheet groups from the US research list when one or more people will gather sources outside this page.',
            auditJurisdiction: 'Filter the audit log down to one jurisdiction.',
            auditLimit: 'Choose how many audit log entries to show at once.',
            btnRefreshAudit: 'Reload the audit log using the current filters.',
            depsDocFilter: 'Filter both dependency tables by document name, Topic/Subtopic, or keyword so you can focus on a smaller set of references.',
            depsSortByTopic: 'Re-group the Document → Resources table by topic instead of keeping references in document line order.',
            btnRefreshDeps: 'Rebuild the dependency view from the current files so recent template or legal-content changes are reflected here.',
            btnExportDepsDocsCsv: 'Download the current Document → Resources dependency table as a CSV file for review or spreadsheet analysis.',
            btnExportDepsResCsv: 'Download the current Resource → Documents dependency table as a CSV file for review or spreadsheet analysis.',
            btnRefCancel: 'Close the reference preview and return to the dependency tables without opening any editor or changing tabs.',
            btnRefCopyLocator: 'Copy the current file-and-line locator so you can paste it into notes, chat, or another review workflow.',
            btnRefEditLegal: 'Open the matching Adaptive Topic in Edit by Topic so you can modify the resolved legal content behind this reference.',
            btnRefOpenEditor: 'Open the referenced template file in the editor at the relevant location so you can inspect or edit the calling template.',
            btnRefPreviewClose: 'Close the side preview pane and return to the dependency view without navigating away from this page.',
            newJCountrySelect: 'Choose an existing country or start adding a new one.',
            newJCountryNewCode: 'Enter a two-letter ISO 3166-1 country code.',
            newJCountryNewLabel: 'Enter the display name for the new country.',
            newJSubdivisionSelect: 'Choose an existing region or start adding a new one.',
            newJSubdivisionNewCode: 'Enter a short region or state code.',
            newJSubdivisionNewLabel: 'Enter the display name for the new region.',
            newJSubdivisionNewIso: 'Enter the ISO 3166-2 subdivision code if you have one.',
            newJLabel: 'Review or edit the display label for this new jurisdiction.',
            newJLayer: 'Choose whether this jurisdiction belongs in the system base or your author layer.',
            newJSeed: 'Optionally seed the new jurisdiction from an existing fallback jurisdiction.',
            btnCreateJurisdiction: 'Create the jurisdiction entry and its content folder.',
            arJurisdiction: 'Hidden jurisdiction key for the attorney review stamp.',
            arLayer: 'Hidden layer value for the attorney review stamp.',
            arJDisplay: 'Shown jurisdiction name for the attorney review stamp.',
            arName: 'Enter the attorney name for this review stamp.',
            arBar: 'Enter the bar number for this attorney, if available.',
            arNote: 'Add optional notes describing the attorney review.',
            btnSubmitAttorneyReview: 'Record the attorney review in the audit log.',
            crJurisdiction: 'Hidden jurisdiction key for the suggested-update review.',
            crRecordId: 'Hidden record ID for the suggested-update review.',
            crPreviousText: 'Original text before the suggested change.',
            crRecommendedText: 'Text recommended by the AI review.',
            crAcceptedText: 'Edit the text to accept it, or keep the recommendation as-is.',
            crDecisionNotes: 'Add notes explaining why you accepted, edited, deferred, or rejected the suggestion.',
            btnCRDefer: 'Leave this suggestion pending for later review. Use this when you need more research or want to revisit the recommendation later.',
            btnCRReject: 'Reject this suggested update and record that the recommendation should not be applied in its current form.',
            btnCRAccept: 'Accept the suggested update exactly as recommended and mark the record as settled for this review cycle.',
            btnCRAcceptEdits: 'Accept this suggestion with operator edits. Use this when the recommendation is directionally correct but needs wording changes before approval.',
            btnSaveTopicCategoryDescriptions: 'Save edited topic and subtopic descriptions to manifest taxonomy.',
            btnOpenRenameTopicSubtopic: 'Open the rename workflow for an existing Topic/Subtopic with preview checks.',
            btnOpenRetireTopicSubtopic: 'Open the retire workflow for an existing Topic/Subtopic with preview checks.',
            tmOperation: 'Choose whether to rename a Topic/Subtopic or retire it.',
            tmFromTopicKey: 'Enter the existing Topic/Subtopic in topic/subtopic format.',
            tmToTopicKey: 'Enter the replacement subtopic (topic is inherited from Source topic unless Move to different topic is enabled).',
            tmAllowOverwriteManifest: 'Replace an existing destination Topic/Subtopic in the master taxonomy if it already exists.',
            tmAllowOverwriteCatalog: 'Replace existing destination guidance settings if they already exist.',
            tmAllowOverwriteFiles: 'Replace existing destination content files during rename or move.',
            tmDeleteFiles: 'Also delete related content files from storage when retiring this Topic/Subtopic.',
            btnPreviewTopicMutation: 'Preview blockers, collisions, and impact before applying a mutation.',
            btnApplyTopicMutation: 'Apply the currently previewed mutation if no blockers remain.',
        };

        function applyControlTooltips(root = document) {
            const scope = root && root.querySelectorAll ? root : document;
            scope.querySelectorAll('button, input, select, textarea').forEach(el => {
                if (!el || el.type === 'hidden') return;

                let tip = '';
                if (el.id && _controlTooltipOverrides[el.id]) {
                    tip = _controlTooltipOverrides[el.id];
                }

                // Preserve authored explanatory titles unless an explicit override exists.
                if (!tip && el.getAttribute('title')) {
                    tip = el.getAttribute('title');
                }

                if (!tip && el.getAttribute('aria-label')) {
                    tip = el.getAttribute('aria-label');
                }

                if (!tip && el.id) {
                    const byFor = document.querySelector('label[for="' + el.id.replace(/"/g, '\\"') + '"]');
                    if (byFor) tip = byFor.textContent || '';
                }

                if (!tip) {
                    const parentLabel = el.closest('label');
                    if (parentLabel) tip = parentLabel.textContent || '';
                }

                if (!tip && el.tagName === 'BUTTON') {
                    tip = el.textContent || '';
                }

                if (!tip && el.placeholder) {
                    tip = el.placeholder;
                }

                tip = _normalizeTooltipText(tip);
                if (tip) el.title = tip;
            });
        }

        function _friendlyActionError(context, rawMessage = '') {
            const msg = String(rawMessage || '').toLowerCase();
            if (msg.includes('permission required') || msg.includes('permission denied') || msg.includes('403')) {
                return 'You do not currently have access to perform this action.';
            }
            if (msg.includes('not authenticated') || msg.includes('401')) {
                return 'Your session may have expired. Please sign in again.';
            }
            if (msg.includes('timeout') || msg.includes('network') || msg.includes('failed to fetch')) {
                return 'The request timed out or could not reach the server. Please try again.';
            }
            switch (context) {
                case 'review_status':
                    return 'Unable to load review status right now.';
                case 'coverage':
                    return 'Unable to load coverage details right now.';
                case 'sources_load':
                    return 'Unable to load sources for this jurisdiction right now.';
                case 'source_save':
                    return 'Unable to save source changes right now.';
                case 'source_stamp':
                    return 'Unable to stamp source review right now.';
                case 'check_run':
                    return rawMessage ? ('Unable to run source verification right now.\n\nDetails: ' + rawMessage) : 'Unable to run source verification right now.';
                case 'check_results':
                    return rawMessage ?
                        ('Unable to load verification results right now.\n\nDetails: ' + rawMessage) :
                        'Unable to load verification results right now.';
                case 'check_dismiss':
                    return 'Unable to dismiss this result right now.';
                case 'check_discard':
                    return 'Unable to discard draft recommendation(s) right now.';
                case 'check_review':
                    if (msg.includes('truncated') || msg.includes('regenerate')) {
                        return 'This recommendation appears truncated or incomplete. Please regenerate it or complete the text before accepting it.';
                    }
                    return 'Unable to save your review decision right now.';
                case 'author_stamp':
                    return 'Unable to stamp author review right now.';
                case 'attorney_stamp':
                    return 'Unable to stamp attorney review right now.';
                case 'cache_stats':
                    return 'Unable to load cache status right now.';
                case 'cache_clear':
                    return 'Unable to clear cache right now.';
                case 'audit_load':
                    return 'Unable to load audit history right now.';
                case 'create_jurisdiction':
                    return 'Unable to create this jurisdiction right now.';
                case 'apply_changes':
                    return 'Unable to apply accepted changes to legal content files right now.';
                case 'dependency_index':
                    return 'Unable to load dependency index right now.';
                case 'template_preview':
                    return 'Unable to load template preview right now.';
                case 'save_topic_descriptions':
                    return 'Unable to save topic/subtopic descriptions right now.';
                case 'topic_mutation_preview':
                    return rawMessage ? ('Unable to preview topic mutation right now.\n\nDetails: ' + rawMessage) : 'Unable to preview topic mutation right now.';
                case 'topic_mutation_apply':
                    return rawMessage ? ('Unable to apply topic mutation right now.\n\nDetails: ' + rawMessage) : 'Unable to apply topic mutation right now.';
                case 'check_source_links':
                    return rawMessage ? ('Unable to check source links right now.\n\nDetails: ' + rawMessage) : 'Unable to check source links right now.';
                default:
                    return 'Something went wrong. Please try again.';
            }
        }

        // Size a <select> to fit its longest option text (bounded by min/max px).
        function autoSizeSelectByOptions(selectEl, minPx = 180, maxPx = 520, extraPx = 44) {
            if (!selectEl) return;
            const cs = window.getComputedStyle(selectEl);
            const font = `${cs.fontStyle} ${cs.fontWeight} ${cs.fontSize} ${cs.fontFamily}`;
            const canvas = document.createElement('canvas');
            const ctx = canvas.getContext('2d');
            ctx.font = font;

            let widest = 0;
            for (const opt of selectEl.options) {
                const w = ctx.measureText(opt.text || '').width;
                if (w > widest) widest = w;
            }
            const target = Math.max(minPx, Math.min(maxPx, Math.ceil(widest + extraPx)));
            selectEl.style.width = target + 'px';
            selectEl.style.maxWidth = target + 'px';
        }

        // -- ANNUAL REVIEW BANNER + TABLE -----------------------------------------
        let _reviewRows = [];
        let _coverageData = null;
        // Keyed by jurisdiction key. Loaded AFTER the table paints (see loadReviewStatus),
        // so a slow or failed health fetch never delays or breaks the main table.
        let _reviewHealth = {};

        // Shared by the table cell and the live patch that follows a health fetch, so both
        // read the same pill for the same data. Undefined means "not loaded yet", distinct
        // from an empty problems list, which means "checked, nothing wrong", which is in turn
        // distinct from 'empty' (no sources on file at all - not yet checkable, not healthy).
        function healthPillHtml(health) {
            if (!health) {
                return '<span class="lp-health-pill lp-health-pill-unloaded" title="Loading…">…</span>';
            }
            if (health.worst === 'empty') {
                return '<span class="lp-health-empty" title="No sources are on file for this jurisdiction yet, so health cannot be assessed. This is not the same as OK.">' +
                    '<i class="fa fa-minus-circle"></i></span>';
            }
            const problems = Array.isArray(health.problems) ? health.problems : [];
            if (!problems.length) {
                return '<span class="lp-health-ok" title="No problems found among this jurisdiction\'s saved sources.">' +
                    '<i class="fa fa-check-circle"></i></span>';
            }
            const worst = String(health.worst || 'info');
            const cls = worst === 'blocking' ? 'lp-health-pill-blocking' : (worst === 'review' ? 'lp-health-pill-review' : 'lp-health-pill-info');
            const icon = worst === 'blocking' ? 'fa-triangle-exclamation' : (worst === 'review' ? 'fa-circle-exclamation' : 'fa-circle-info');
            const title = problems.map(p => String(p.text || '') + ' ' + String(p.action || '')).join(' ');
            // The number shown is affected SOURCES for the worst-severity problem, not how
            // many kinds of problem exist — a count of categories previously showed "1" for a
            // jurisdiction where 17 sources needed a look, which read as far less serious than
            // it was. A "+" marks additional, lesser-severity findings the tooltip covers.
            const worstProblems = problems.filter(p => String(p.severity || '') === worst);
            const primaryCount = worstProblems.reduce((sum, p) => sum + (Number(p.count) || 0), 0) || problems.length;
            const hasMore = worstProblems.length < problems.length;
            return '<span class="lp-health-pill ' + cls + '" title="' + escapeHtml(title) + '">' +
                '<i class="fa ' + icon + '"></i> ' + primaryCount + (hasMore ? '+' : '') + '</span>';
        }

        // Prefers the live health snapshot's date over the row's original load-time value, so
        // this cell updates the same way the Health pill does the moment a check finishes -
        // without this, the column only ever reflected what was on file at the last full table
        // load, never a check just run from the Sources tab.
        function healthCheckDateHtml(rowDate, health) {
            const at = (health && health.last_health_check_at) ? health.last_health_check_at : rowDate;
            return at ? fmtDate(at) : '<span class="text-muted">—</span>';
        }

        // Fetches the passive health snapshot for every row currently on screen, then patches
        // each Health cell in place — never a full table re-render, so an in-progress filter,
        // scroll position, or open tooltip is undone by a slow or failed fetch.
        async function _loadJurisdictionHealth(rows) {
            const layer = String(document.getElementById('reviewLayer')?.value || 'system');
            const jurisdictions = Array.from(new Set((rows || []).map(r => String(r.jurisdiction || '')).filter(Boolean)));
            if (!jurisdictions.length) return;
            try {
                const data = await call('getJurisdictionHealth', {
                    jurisdictions,
                    layer
                });
                Object.assign(_reviewHealth, data.health || {});
            } catch (_) {
                // Best-effort: the table already shows "…" pills, which simply stay that way.
                return;
            }
            for (const jKey of jurisdictions) {
                const cell = document.getElementById('health-cell-' + _safeId(jKey) + '-' + layer);
                if (cell) cell.innerHTML = healthPillHtml(_reviewHealth[jKey]);
                const checkCell = document.getElementById('healthcheck-cell-' + _safeId(jKey) + '-' + layer);
                if (checkCell) checkCell.innerHTML = healthCheckDateHtml('', _reviewHealth[jKey]);
            }
        }


        function _reviewStatusFilterParams() {
            const layer = String(document.getElementById('reviewLayer')?.value || 'system');
            const uidRaw = String(document.getElementById('reviewAuthorUid')?.value || '').trim();
            const uid = uidRaw === '' ? CURRENT_ADMIN_UID : parseInt(uidRaw, 10);
            return {
                review_layer: (layer === 'author') ? 'author' : 'system',
                author_uid: Number.isFinite(uid) && uid > 0 ? uid : CURRENT_ADMIN_UID,
            };
        }

        // Server-side per-admin preferences, delivered piggybacked on getReviewStatus
        // so restoring a draft costs no extra round trip. See saveAdminPref action.
        let _serverAdminPrefs = {};

        async function _saveServerAdminPref(name, value) {
            try {
                await call('saveAdminPref', {
                    name,
                    value
                });
                return true;
            } catch (_) {
                // Best-effort for most prefs: a failed save just means the draft won't survive
                // a reload. Callers that need to know (e.g. search results) check the return value.
                return false;
            }
        }

        async function loadReviewStatus() {
            const refreshStatus = document.getElementById('reviewRefreshStatus');
            if (refreshStatus) {
                refreshStatus.classList.remove('text-danger');
                refreshStatus.classList.add('text-muted');
                refreshStatus.textContent = 'Refreshing review status…';
            }
            try {
                const data = await call('getReviewStatus', _reviewStatusFilterParams());
                _reviewRows = data.rows || [];
                _serverAdminPrefs = data.admin_prefs || {};
                renderReviewBanner(data.rows);
                renderReviewTable(data.rows);
                populateJurisdictionDropdowns(data.rows);
                applyControlTooltips(document.getElementById('tab-review'));
                _loadJurisdictionHealth(data.rows);
                if (refreshStatus) {
                    const stamp = new Date().toLocaleTimeString([], {
                        hour: '2-digit',
                        minute: '2-digit',
                        second: '2-digit'
                    });
                    refreshStatus.textContent = 'Last refreshed: ' + stamp;
                }
            } catch (e) {
                document.getElementById('reviewTableWrap').innerHTML =
                    '<div class="alert alert-danger">' + escapeHtml(_friendlyActionError('review_status', e.message)) + '</div>';
                if (refreshStatus) {
                    const stamp = new Date().toLocaleTimeString([], {
                        hour: '2-digit',
                        minute: '2-digit',
                        second: '2-digit'
                    });
                    refreshStatus.classList.remove('text-muted');
                    refreshStatus.classList.add('text-danger');
                    refreshStatus.textContent = 'Refresh failed at ' + stamp;
                }
            }
        }

        async function initPreviewJurisdiction() {
            try {
                const stateAbbr = getCurrentUserStateAbbr();
                const data = await call('listJurisdictions', {
                    state_abbr: stateAbbr
                });
                const list = (data.jurisdictions || []).slice();
                const own = data.own ? String(data.own) : '';
                const picked = _ecPickSpecificJurisdiction(list, own);
                if (picked) {
                    _previewJurisdiction = picked;
                    renderInitializedJurisdictionIndicator(picked, list);
                    depsLoaded = false;
                    _depsLastLoadedAt = 0;
                } else {
                    renderInitializedJurisdictionIndicator('', list);
                }
            } catch (e) {
                // Non-fatal: backend will fall back to ownJurisdiction() when needed.
                renderInitializedJurisdictionIndicator('', []);
            }
        }

        let _unknownReviewListExpanded = false;

        function _toggleUnknownReviewList() {
            _unknownReviewListExpanded = !_unknownReviewListExpanded;
            const body = document.getElementById('unknown-review-list-body');
            const btn = document.getElementById('unknown-review-list-toggle');
            if (body) {
                body.style.display = _unknownReviewListExpanded ? 'block' : 'none';
            }
            if (btn) {
                btn.setAttribute('aria-expanded', _unknownReviewListExpanded ? 'true' : 'false');
                btn.innerHTML = _unknownReviewListExpanded ?
                    '<i class="fa fa-caret-down"></i> Hide list' :
                    '<i class="fa fa-caret-right"></i> Show list';
            }
        }

        function renderReviewBanner(rows) {
            const overdue = rows.filter(r => r.status === 'overdue');
            const dueSoon = rows.filter(r => r.status === 'due_soon');
            const unknown = rows.filter(r => r.status === 'unknown');
            const banner = document.getElementById('reviewBanner');
            if (overdue.length === 0 && dueSoon.length === 0 && unknown.length === 0) {
                banner.innerHTML = '<div class="lp-banner current"><i class="fa fa-check-circle"></i> ' +
                    'All jurisdictions are current.</div>';
                return;
            }
            let html = '';
            if (overdue.length) {
                html += '<div class="lp-banner overdue"><strong><i class="fa fa-exclamation-triangle"></i> ' +
                    overdue.length + ' jurisdiction(s) overdue for review:</strong> ' +
                    overdue.map(r => escapeHtml(r.jurisdiction_label) + ' (' + r.layer + ')').join(', ') +
                    '</div>';
            }
            if (dueSoon.length) {
                html += '<div class="lp-banner due_soon"><strong><i class="fa fa-clock"></i> ' +
                    dueSoon.length + ' jurisdiction(s) due within 30 days:</strong> ' +
                    dueSoon.map(r => escapeHtml(r.jurisdiction_label) + ' (' + r.layer + ')').join(', ') +
                    '</div>';
            }
            if (unknown.length) {
                const unknownList = unknown.map(r => escapeHtml(r.jurisdiction_label) + ' (' + r.layer + ')').join(', ');
                html += '<div class="lp-banner upcoming"><strong><i class="fa fa-question-circle"></i> ' +
                    unknown.length + ' jurisdiction(s) have no review record yet.</strong> ' +
                    '<button id="unknown-review-list-toggle" class="btn btn-link btn-sm p-0 ml-1 align-baseline" ' +
                    'type="button" aria-expanded="' + (_unknownReviewListExpanded ? 'true' : 'false') + '" ' +
                    'onclick="_toggleUnknownReviewList()">' +
                    (_unknownReviewListExpanded ? '<i class="fa fa-caret-down"></i> Hide list' : '<i class="fa fa-caret-right"></i> Show list') +
                    '</button>' +
                    '<div id="unknown-review-list-body" style="display:' + (_unknownReviewListExpanded ? 'block' : 'none') + ';margin-top:6px">' +
                    unknownList +
                    '</div>' +
                    '</div>';
            }
            banner.innerHTML = html;
        }

        function renderReviewTable(rows) {
            const filterText = String(document.getElementById('reviewJurisdictionFilter')?.value || '').trim().toLowerCase();
            let filteredRows = rows;
            if (filterText) {
                filteredRows = rows.filter(r => {
                    const haystack = [
                        r.jurisdiction,
                        r.jurisdiction_label,
                        r.jurisdiction_title,
                        r.country_label,
                        r.region_label,
                    ].map(v => String(v || '').toLowerCase()).join(' ');
                    return haystack.includes(filterText);
                });
            }

            if (!filteredRows.length) {
                document.getElementById('reviewTableWrap').innerHTML =
                    '<p class="text-muted">No jurisdictions found for current filter.</p>';
                return;
            }

            function rowTooltip(r) {
                const layerText = r.layer === 'system' ?
                    'System layer (kit-wide baseline).' :
                    'Author layer (your overrides on top of system baseline).';

                const countryRegion = (r.jurisdiction_title && String(r.jurisdiction_title).trim()) ?
                    String(r.jurisdiction_title).trim() :
                    String(r.jurisdiction_label || r.jurisdiction || '').trim();

                const dayText = r.days_until_due === null ?
                    'Next review date not set.' :
                    (r.days_until_due < 0 ?
                        'Overdue by ' + Math.abs(r.days_until_due) + ' day(s).' :
                        'Due in ' + r.days_until_due + ' day(s).');

                let statusText = '';
                switch (r.status) {
                    case 'overdue':
                        statusText = 'Status: Overdue. Immediate legal source review is recommended.';
                        break;
                    case 'due_soon':
                        statusText = 'Status: Due soon (within 30 days). Plan source review now.';
                        break;
                    case 'upcoming':
                        statusText = 'Status: Upcoming review window (31-90 days).';
                        break;
                    case 'current':
                        statusText = 'Status: Current. No immediate review required.';
                        break;
                    default:
                        statusText = 'Status: Unknown. Check rules.json review dates.';
                }

                return [
                    countryRegion + ' (' + r.jurisdiction + ')',
                    layerText,
                    'Version ' + (r.version || 'n/a') + '.',
                    dayText,
                    statusText,
                    'Sources registered: ' + (r.source_count ?? 0) + '.',
                    _readinessTooltipText(r)
                ].join(' ');
            }

            // Shared by the row title attribute and the Readiness bar's own title, so the
            // breakdown reads identically whichever way an operator finds it.
            function _readinessTooltipText(r) {
                const total = Number(r.topic_count || 0);
                if (!Number.isFinite(total) || total <= 0) return '';
                const green = Number(r.ready_green || 0);
                const amber = Number(r.ready_amber || 0);
                const blue = Number(r.ready_blue || 0);
                const inherited = Number(r.ready_inherited || 0);
                const gray = Number(r.ready_gray || 0);
                return 'Topics: ' + green + ' of ' + total + ' written for this jurisdiction' +
                    (inherited ? ', ' + inherited + ' correctly inherited from the nation or global guidance (complete - no local copy needed, and writing one would block later improvements to that guidance from reaching here)' : '') +
                    (amber ? ', ' + amber + ' activated but stale - the package review is overdue and a source was reverified since generation (regenerate recommended)' : '') +
                    (blue ? ', ' + blue + ' accepted but not yet activated' : '') +
                    (gray ? ', ' + gray + ' not yet generated at any level' : '') + '.';
            }

            function alignmentIndicatorHtml(r) {
                if (!['current', 'upcoming'].includes(String(r.status || ''))) return '';
                const count = Number(r.source_count || 0);
                const total = Number(r.topic_count || 0);
                if (!Number.isFinite(count) || !Number.isFinite(total) || total <= 0) return '';
                const ratio = count / total;
                const cfg = JURISDICTION_ALIGNMENT_THRESHOLDS || {};
                const greenMin = Number(cfg.green_min_ratio ?? 0.40);
                const darkBelow = Number(cfg.dark_gray_below_ratio ?? 0.40);
                const lightBelow = Number(cfg.light_gray_below_ratio ?? 0.20);
                const veryLightBelow = Number(cfg.very_light_gray_below_ratio ?? 0.10);
                let cls = 'lp-alignment-dark';
                if (ratio >= greenMin) cls = 'lp-alignment-green';
                else if (ratio < veryLightBelow) cls = 'lp-alignment-very-light';
                else if (ratio < lightBelow) cls = 'lp-alignment-light';
                else if (ratio < darkBelow) cls = 'lp-alignment-dark';
                const pct = Math.round(ratio * 100);
                return '<span class="lp-alignment-pill ' + cls + '" title="' +
                    escapeHtml(count + ' source(s) for this jurisdiction level, out of ' + total + ' Topic/Subtopics (' + pct + '%).') +
                    '">' + escapeHtml(String(count)) + '</span>';
            }

            function _authorityGreenMinRatio() {
                return Number((JURISDICTION_ALIGNMENT_THRESHOLDS || {}).authority_green_min_ratio ?? 0.67);
            }

            // Value half-disc starts below the viewBox (hidden) and rotates up; 180deg = 100%.
            // Optional bandRatio (>= ratio) draws a lighter secondary fill beyond the main one.
            function gaugeSvgHtml(ratio, title, extraClass, bandRatio) {
                const clamp = v => Math.max(0, Math.min(1, Number(v) || 0));
                const r = clamp(ratio);
                const pct = Math.round(r * 100);
                const halfDisc = deg => '<path d="M0.8,204.7a204,204 0 0 0 408,0z" transform="rotate(' + deg.toFixed(1) + ' 204.8 204.7)"';
                return '<svg class="lp-gauge' + (extraClass ? ' ' + extraClass : '') + '" viewBox="0 0 409.3 204.7" role="img" aria-label="' + pct + '%">' +
                    (title ? '<title>' + escapeHtml(title) + '</title>' : '') +
                    '<circle class="lp-gauge-track" cx="204.8" cy="204.7" r="204"/>' +
                    (bandRatio !== undefined && clamp(bandRatio) > r ? halfDisc(clamp(bandRatio) * 180) + ' class="lp-gauge-band"/>' : '') +
                    halfDisc(r * 180) + '/>' + [45, 90, 135].map(deg => '<line class="lp-gauge-tick" x1="0.8" y1="204.7" x2="45" y2="204.7" transform="rotate(' + deg + ' 204.8 204.7)"/>').join('') +
                    '<path class="lp-gauge-hub" d="M92.8,204.7a112,112 0 0 1 224,0z"/>' +
                    // Stroke is centred on y, so inset by half the width to keep it inside the viewBox.
                    '<line class="lp-gauge-base" x1="0.8" y1="196.7" x2="408.8" y2="196.7"/>' +
                    '<text class="lp-gauge-value" x="204.8" y="180" text-anchor="middle">' + pct + '</text>' +
                    '</svg>';
            }

            // Authority: share of manifest topics with at least one source matched to them.
            // Matching is scoreInventoryItemAgainstSource() - deterministic keyword/tag
            // scoring, NOT a model - and carries no human review, so the copy must not
            // imply either. Green above the config threshold; below it stays neutral gray, never
            // a warning - low authority usually means this jurisdiction relies on nation/global
            // fallback text, not that setup is missing.
            // Shown for every review status - it's a coverage fact, not a review-cycle one.
            function authorityIndicatorHtml(r) {
                const total = Number(r.topic_count || 0);
                const authority = Number(r.authority_count || 0);
                if (!Number.isFinite(total) || total <= 0) return '';
                const ratio = authority / total;
                const greenMin = _authorityGreenMinRatio();
                return gaugeSvgHtml(ratio, Math.round(ratio * 100) + '%: ' + authority + ' of ' + total + ' Topic/Subtopics have a source matched to them (green from ' + Math.round(greenMin * 100) + '%). Matching is automatic and not yet reviewed by a person. A low share usually means this jurisdiction relies on nation/global fallback guidance rather than jurisdiction-specific authority.', ratio >= greenMin ? 'lp-gauge-green' : '');
            }

            // Readiness: per-topic Adaptive Topic lifecycle as a stacked bar, so proportion
            // Readiness: per-topic Adaptive Topic lifecycle as counts rather than a bar.
            // A stacked bar gave 35 topics 1.71px each, so the two states that need action -
            // accepted-but-not-applied and stale - were literally sub-pixel, and a green-only
            // percentage read identically for "3 waiting to apply" and "nothing pending".
            // Amber only appears when Status is 'overdue' (see jurisdictionReadinessSummary()
            // in legal_maint.php), so this must render for every status or it is never seen.
            function readinessIndicatorHtml(r) {
                const total = Number(r.topic_count || 0);
                if (!Number.isFinite(total) || total <= 0) return '';
                const green = Number(r.ready_green || 0);
                const amber = Number(r.ready_amber || 0);
                const blue = Number(r.ready_blue || 0);
                const inherited = Number(r.ready_inherited || 0);
                const gray = Math.max(0, total - green - amber - blue - inherited);
                const tooltip = _readinessTooltipText(r);
                const title = escapeHtml(tooltip);

                // Number/solid fill = written here; lighter band = also served by the parent tier.
                // Inherited is a finished state, but counting it in the number made nearly every
                // row read 100 because global/default covers almost every topic.
                const gauge = gaugeSvgHtml(green / total, tooltip, green === total ? 'lp-gauge-green' : '', (green + inherited) / total);

                const parts = [];
                if (amber) parts.push('<span class="lp-ready-tag lp-ready-tag-amber">' + amber + ' stale</span>');
                if (blue) parts.push('<span class="lp-ready-tag lp-ready-tag-blue">' + blue + ' to apply</span>');
                // Only worth stating when something else competes for the remainder; otherwise
                // the gauge already shows it, and most jurisdictions have nothing started.
                if (gray && (amber || blue)) parts.push('<span class="lp-ready-tag lp-ready-tag-gray">' + gray + ' not started</span>');

                return '<span class="lp-readiness-wrap" title="' + title + '">' +
                    gauge + parts.join('') + '</span>';
            }

            let h = '<table class="table table-sm table-hover lp-admin-table"><thead class="thead-light">' +
                '<tr>' +
                '<th>Jurisdiction</th><th>Layer</th><th>Version</th><th>Last verified</th>' +
                '<th>Next review</th><th>Days</th><th style="text-align:center">Review <i class="fa fa-info-circle text-muted" title="Review may be inferred from Last verified when Next review is blank. Author/Attorney stamps are optional and not required for Current."></i></th>' +
                '<th style="width:1%;text-align:center" title="Source count. Shown only for current or upcoming jurisdictions.">Src</th><th style="width:1%;text-align:center" title="Share of Topic/Subtopics with a source matched to them. Turns green at ' + Math.round(_authorityGreenMinRatio() * 100) + '% or more. Matching is automatic and not yet reviewed by a person. Low authority is expected for jurisdictions relying on nation/global fallback guidance.">Authority</th><th title="Per-topic Adaptive Topic status. The gauge\'s number and solid fill show the share of topics written for this jurisdiction; it turns green when every topic is. The lighter band beyond it shows topics inherited from the nation or global guidance. Inherited topics are complete too: that guidance already serves them, and writing a local copy would permanently shadow it. Tags show topics that need action: stale (only flagged once Review is Overdue), accepted but not yet written to file, and not generated at any level.">Topics</th>' +
                '<th style="text-align:center">Health <i class="fa fa-info-circle text-muted" title="Health reports problems already found among this jurisdiction\'s saved sources: broken or unreachable links, un-screened pages, source relevance never verified, or citations spanning more than one governing act. The number is how many sources are affected by the most serious problem found, not how many kinds of problem exist; a + means other, less serious problems exist too (hover the pill for all of them). A checkmark means checked with nothing wrong; a dash means no sources are on file yet, which is not the same thing. It is a snapshot of what the source checks have already recorded, not a live check — use the checker above the table, or the Sources tab, to run them."></i></th>' +
                '<th style="text-align:center" title="Most recent date \'Check saved sources for problems\' or one of its sub-checks (Screen source pages, Verify All Source Relevance) actually ran for this jurisdiction.">Health Check</th>' +
                '<th colspan="2" style="text-align:center">Verified By&hellip;</th></tr></thead><tbody>';
            for (const r of filteredRows) {
                const rowAuthorUid = Number.isFinite(parseInt(r.author_uid, 10)) ? parseInt(r.author_uid, 10) : null;
                const nonSelfAuthorRow = r.layer === 'author' && rowAuthorUid !== null && rowAuthorUid !== CURRENT_ADMIN_UID;
                const disabledAttr = nonSelfAuthorRow ? ' disabled' : '';
                const actionTitle = nonSelfAuthorRow ?
                    ('Read-only while viewing author ' + rowAuthorUid + ' overrides. Switch Author user_ID to your own (' + CURRENT_ADMIN_UID + ') to apply stamps.') :
                    'Record that you have personally reviewed this jurisdiction package today. This updates the package review date and bumps its version.';
                const countryLabel = String(r.country_label || '').trim();
                const regionLabel = String(r.region_label || '').trim();
                const primaryLine = (countryLabel && regionLabel) ? (countryLabel + ' — ' + regionLabel) : String(r.jurisdiction_label || r.jurisdiction || '');
                const isNationBoundary = r.jurisdiction !== 'global/default' && /\/default$/.test(String(r.jurisdiction || ''));
                h += '<tr class="' + (isNationBoundary ? 'nation-boundary' : '') + '" title="' + escapeHtml(rowTooltip(r)) + '">' +
                    '<td style="cursor:pointer" onclick="openJurisdictionInSources(\'' + r.jurisdiction + '\')">' +
                    '<strong style="color:#007bff">' + escapeHtml(primaryLine) + '</strong><br>' +
                    '<small class="text-muted">' + escapeHtml(r.jurisdiction) + '</small></td>' +
                    '<td>' + escapeHtml(r.layer) + (rowAuthorUid ? (' <small class="text-muted">uid ' + rowAuthorUid + '</small>') : '') + '</td>' +
                    '<td>' + escapeHtml(r.version) + '</td>' +
                    '<td>' + fmtDate(r.last_verified) + '</td>' +
                    '<td>' + fmtDate(r.next_review_due) + '</td>' +
                    '<td>' + (r.days_until_due === null ? '—' : r.days_until_due) + '</td>' +
                    '<td style="text-align:center"><span class="lp-status-pill lp-status-' + r.status + '">' +
                    r.status.replace('_', ' ') + '</span></td>' +
                    '<td style="text-align:center">' + alignmentIndicatorHtml(r) + '</td>' +
                    '<td style="text-align:center">' + authorityIndicatorHtml(r) + '</td>' +
                    '<td>' + readinessIndicatorHtml(r) + '</td>' +
                    '<td style="text-align:center" id="health-cell-' + _safeId(r.jurisdiction) + '-' + escapeHtml(r.layer) + '">' + healthPillHtml(_reviewHealth[r.jurisdiction]) + '</td>' +
                    '<td style="text-align:center" id="healthcheck-cell-' + _safeId(r.jurisdiction) + '-' + escapeHtml(r.layer) + '">' + healthCheckDateHtml(r.last_health_check_at, _reviewHealth[r.jurisdiction]) + '</td>' +
                    '<td style="white-space:nowrap">' +
                    '<button class="btn btn-sm btn-outline-success" ' +
                    'title="' + escapeHtml(actionTitle) + '" ' + disabledAttr + ' ' +
                    'onclick="markVerified(\'' + r.jurisdiction + '\',\'' + r.layer + '\')">' +
                    '<i class="fa fa-stamp"></i> Author</button></td>' +
                    '<td style="white-space:nowrap">' +
                    '<button class="btn btn-sm btn-outline-primary" ' +
                    'title="' + escapeHtml(nonSelfAuthorRow ? ('Read-only while viewing author ' + rowAuthorUid + ' overrides.') : 'Record an attorney review event in the audit log without changing package files or bumping the package version.') + '" ' + disabledAttr + ' ' +
                    'onclick="openAttorneyReview(\'' + r.jurisdiction + '\',\'' + r.layer +
                    '\',\'' + escapeHtml(r.jurisdiction_label).replace(/'/g, "\\'") + '\')">' +
                    '<i class="fa fa-stamp"></i> Attorney</button>' +
                    '</td></tr>';
            }
            h += '</tbody></table>';
            document.getElementById('reviewTableWrap').innerHTML = h;
            applyControlTooltips(document.getElementById('tab-review'));
        }

        function showSourcesDetailPane() {
            const reviewPane = document.getElementById('tab-review');
            const sourcesPane = document.getElementById('tab-sources');
            if (reviewPane) {
                reviewPane.classList.remove('show', 'active');
            }
            if (sourcesPane) {
                sourcesPane.classList.add('show', 'active');
            }

            // Keep the visible "Sources" tab highlighted while showing source details.
            const reviewTabLink = document.querySelector('#lpTabs a[data-toggle="tab"][href="#tab-review"]');
            if (reviewTabLink) {
                document.querySelectorAll('#lpTabs a[data-toggle="tab"]').forEach(link => {
                    link.classList.remove('active');
                    link.setAttribute('aria-selected', 'false');
                });
                reviewTabLink.classList.add('active');
                reviewTabLink.setAttribute('aria-selected', 'true');
            }
        }

        function _returnToJurisdictionReviewList() {
            _srcDetailJurisdiction = '';
            const reviewPane = document.getElementById('tab-review');
            const sourcesPane = document.getElementById('tab-sources');
            if (sourcesPane) {
                sourcesPane.classList.remove('show', 'active');
            }
            if (reviewPane) {
                reviewPane.classList.add('show', 'active');
                reviewPane.scrollIntoView({
                    behavior: 'smooth',
                    block: 'start'
                });
            }
            return false;
        }

        function openJurisdictionInSources(jKey) {
            _srcDetailJurisdiction = String(jKey || '');
            _ecPendingJurisdiction = _srcDetailJurisdiction;
            if (_srcDetailJurisdiction) _setAdminPref('ecJurisdiction', _srcDetailJurisdiction);
            showSourcesDetailPane();
            setTimeout(() => {
                document.getElementById('sourcesFilter').value = jKey;
                renderSourcesAccordion();
                _loadJurisdictionSources(jKey);
                const acc = document.getElementById(_safeId(jKey));
                if (acc) acc.scrollIntoView({
                    behavior: 'smooth',
                    block: 'start'
                });
            }, 80);
        }

        async function markVerified(jKey, layer) {
            if (!confirm('Stamp Author Reviewed for ' + jKey + ' (' + layer + ')?\n\n' +
                    'This stamps last_verified to today and bumps the version (1.x → 1.x+1).')) return;
            try {
                const r = await call('markJurisdictionVerified', {
                    jurisdiction: jKey,
                    layer
                });
                alert('Stamped Author Reviewed. New version: ' + r.version);
                loadReviewStatus();
            } catch (e) {
                alert(_friendlyActionError('author_stamp', e.message));
            }
        }

        function openAttorneyReview(jKey, layer, label) {
            document.getElementById('arJurisdiction').value = jKey;
            document.getElementById('arLayer').value = layer;
            document.getElementById('arJDisplay').textContent = label + ' (' + layer + ')';
            document.getElementById('arName').value = '';
            document.getElementById('arBar').value = '';
            document.getElementById('arNote').value = '';
            $('#attorneyReviewModal').modal('show');
        }

        document.getElementById('btnSubmitAttorneyReview').addEventListener('click', async () => {
            const name = document.getElementById('arName').value.trim();
            if (!name) {
                alert('Attorney name is required.');
                return;
            }
            try {
                await call('recordAttorneyReview', {
                    jurisdiction: document.getElementById('arJurisdiction').value,
                    layer: document.getElementById('arLayer').value,
                    attorney_name: name,
                    attorney_bar: document.getElementById('arBar').value.trim(),
                    note: document.getElementById('arNote').value.trim()
                });
                $('#attorneyReviewModal').modal('hide');
                alert('Stamped Attorney Reviewed in audit log.');
            } catch (e) {
                alert(_friendlyActionError('attorney_stamp', e.message));
            }
        });

        document.getElementById('reviewLayer').addEventListener('change', () => {
            const enabled = document.getElementById('reviewLayer').value === 'author';
            const authorInput = document.getElementById('reviewAuthorUid');
            authorInput.disabled = !enabled;
            if (!enabled) authorInput.value = String(CURRENT_ADMIN_UID || '');
            loadReviewStatus();
        });

        document.getElementById('btnReviewRefreshFilters').addEventListener('click', () => {
            loadReviewStatus();
        });

        document.getElementById('reviewAuthorUid').addEventListener('keydown', (e) => {
            if (e.key === 'Enter') {
                e.preventDefault();
                loadReviewStatus();
            }
        });

        document.getElementById('reviewJurisdictionFilter').addEventListener('input', () => {
            renderReviewTable(_reviewRows || []);
        });

        // -- COVERAGE MATRIX -------------------------------------------------------
        let coverageLoaded = false;
        async function loadCoverage() {
            if (coverageLoaded) return;
            try {
                const data = await call('getCoverageMatrix');
                _coverageData = data;
                initCoverageControls(data);
                refreshCoverageView();
                coverageLoaded = true;
            } catch (e) {
                document.getElementById('coverageWrap').innerHTML =
                    '<div class="alert alert-danger">' + escapeHtml(_friendlyActionError('coverage', e.message)) + '</div>';
            }
        }

        function _preferredCoverageJurisdiction(jurisdictions) {
            const validKeys = new Set((jurisdictions || []).map(j => j.key));

            const fromSourcesFilter = (document.getElementById('sourcesFilter')?.value || '').trim();
            if (fromSourcesFilter && validKeys.has(fromSourcesFilter)) return fromSourcesFilter;

            // Prefer first non-default jurisdiction as a practical "current" working context.
            const firstSpecific = (jurisdictions || []).find(j => {
                const key = String(j.key || '');
                return key && !key.endsWith('/default');
            });
            if (firstSpecific) return firstSpecific.key;

            return (jurisdictions && jurisdictions.length) ? jurisdictions[0].key : '';
        }

        function _nationDefaultForJurisdiction(jKey, jurisdictions = []) {
            const key = String(jKey || '').toLowerCase();
            const country = (key.split('/')[0] || 'us').trim();
            const candidate = (country || 'us') + '/default';
            const hasCandidate = (jurisdictions || []).some(j => String(j.key || '').toLowerCase() === candidate);
            if (hasCandidate) return candidate;
            return 'us/default';
        }

        function initCoverageControls({
            jurisdictions,
            matrix
        }) {
            const modeSel = document.getElementById('coverageMode');
            const single = document.getElementById('coverageJurisdiction');
            const multi = document.getElementById('coverageJurisdictions');
            const category = document.getElementById('coverageCategoryFilter');

            single.innerHTML = '';
            multi.innerHTML = '';
            for (const j of jurisdictions) {
                const o1 = document.createElement('option');
                o1.value = j.key;
                o1.textContent = j.label + ' (' + j.key + ')';
                single.appendChild(o1);

                const o2 = document.createElement('option');
                o2.value = j.key;
                o2.textContent = j.label + ' (' + j.key + ')';
                multi.appendChild(o2);
            }

            const currentKey = _preferredCoverageJurisdiction(jurisdictions);
            const storedSingle = String(_getAdminPref('coverageJurisdiction', '') || '').trim();
            const storedMode = String(_getAdminPref('coverageMode', '') || '').trim();
            const storedMulti = Array.isArray(_getAdminPref('coverageJurisdictions', [])) ? _getAdminPref('coverageJurisdictions', []) : [];
            const storedCategory = String(_getAdminPref('coverageCategoryFilter', '') || '').trim();

            if (storedSingle && jurisdictions.some(j => String(j.key || '') === storedSingle)) {
                single.value = storedSingle;
            } else if (currentKey) {
                single.value = currentKey;
            }

            // Default to compare mode using: current jurisdiction, nation default, Global default.
            if (modeSel) modeSel.value = (storedMode === 'single' || storedMode === 'compare') ? storedMode : 'compare';
            const defaults = [currentKey, _nationDefaultForJurisdiction(currentKey, jurisdictions), 'global/default']
                .filter((k, idx, arr) => k && arr.indexOf(k) === idx);
            const desiredMulti = storedMulti
                .map(v => String(v || '').trim())
                .filter(v => v && jurisdictions.some(j => String(j.key || '') === v))
                .slice(0, 5);
            for (const opt of multi.options) {
                opt.selected = (desiredMulti.length ? desiredMulti : defaults).includes(opt.value);
            }

            const cats = Array.from(new Set((matrix || []).map(r => r.category))).sort();
            category.innerHTML = '<option value="">All topics</option>';
            for (const c of cats) {
                const o = document.createElement('option');
                o.value = c;
                o.textContent = c;
                category.appendChild(o);
            }
            if (storedCategory && cats.includes(storedCategory)) {
                category.value = storedCategory;
            }
            applyControlTooltips(document.getElementById('tab-coverage'));
        }

        function getFilteredCoverageData({
            jurisdictions,
            matrix
        }) {
            const mode = (document.getElementById('coverageMode').value || 'single');
            const singleKey = document.getElementById('coverageJurisdiction').value || '';
            const selectedMulti = Array.from(document.getElementById('coverageJurisdictions').selectedOptions || []).map(o => o.value).slice(0, 5);
            const category = (document.getElementById('coverageCategoryFilter').value || '').trim();
            const topicFilter = (document.getElementById('coverageTopicFilter').value || '').trim().toLowerCase();

            const selectedKeys = mode === 'single' ?
                (singleKey ? [singleKey] : []) :
                (selectedMulti.length ? selectedMulti : jurisdictions.slice(0, 2).map(j => j.key));

            const selectedJurisdictions = jurisdictions.filter(j => selectedKeys.includes(j.key));
            const filteredMatrix = (matrix || []).filter(row => {
                if (category && row.category !== category) return false;
                if (!topicFilter) return true;
                const hay = (row.topic_key + ' ' + row.sub + ' ' + (row.description || '')).toLowerCase();
                return hay.includes(topicFilter);
            });

            return {
                jurisdictions: selectedJurisdictions,
                matrix: filteredMatrix,
            };
        }

        function _coverageHasAnyAdaptiveTopic(cellPayload) {
            return !!(cellPayload && cellPayload.tier);
        }

        function renderCoverageSummary({
            jurisdictions,
            matrix
        }) {
            let missingEntries = 0;

            for (const row of matrix) {
                for (const j of jurisdictions) {
                    const cellPayload = row.cells[j.key] || {
                        tier: null
                    };
                    if (!_coverageHasAnyAdaptiveTopic(cellPayload)) missingEntries++;
                }
            }

            const totalCells = matrix.length * jurisdictions.length;
            const summary = document.getElementById('coverageSummary');
            summary.innerHTML =
                '<div class="border rounded p-2" style="background:#f8f9fb;min-width:180px"><strong>Jurisdictions:</strong> ' + jurisdictions.length + '</div>' +
                '<div class="border rounded p-2" style="background:#f8f9fb;min-width:180px"><strong>Topics:</strong> ' + matrix.length + '</div>' +
                '<div class="border rounded p-2" style="background:#f8f9fb;min-width:220px"><strong>Missing Adaptive Topics:</strong> ' + missingEntries + '</div>' +
                '<div class="border rounded p-2" style="background:#f8f9fb;min-width:210px"><strong>Total cells:</strong> ' + totalCells + '</div>';
        }

        function refreshCoverageView() {
            if (!_coverageData) return;
            const mode = document.getElementById('coverageMode').value || 'single';
            document.getElementById('coverageSingleWrap').style.display = mode === 'single' ? 'block' : 'none';
            document.getElementById('coverageCompareWrap').style.display = mode === 'compare' ? 'block' : 'none';

            const filtered = getFilteredCoverageData(_coverageData);
            renderCoverageSummary(filtered);
            renderCoverage(filtered);
        }

        function renderCoverage({
            jurisdictions,
            matrix
        }) {
            if (!jurisdictions || jurisdictions.length === 0) {
                document.getElementById('coverageWrap').innerHTML = '<p class="text-muted">Select at least one jurisdiction.</p>';
                return;
            }
            if (!matrix.length) {
                document.getElementById('coverageWrap').innerHTML = '<p class="text-muted">No topics in manifest.</p>';
                return;
            }

            let h = '<div class="table-responsive"><table class="table table-sm lp-coverage-table"><thead>' +
                '<tr><th class="topic-cell" rowspan="2">Topic</th>';
            for (let i = 0; i < jurisdictions.length; i++) {
                const j = jurisdictions[i];
                const dividerClass = i < jurisdictions.length - 1 ? ' jurisdiction-divider' : '';
                h += '<th class="jurisdiction-col' + dividerClass + '" colspan="1">' + escapeHtml(j.label) + '</th>';
            }
            h += '</tr></thead><tbody>';
            let lastCat = null;
            for (const row of matrix) {
                if (row.category !== lastCat) {
                    h += '<tr style="background:#ecf0f1"><td class="topic-cell" colspan="' + (jurisdictions.length + 1) +
                        '"><strong>' + escapeHtml(row.category) + '</strong></td></tr>';
                    lastCat = row.category;
                }
                h += '<tr><td class="topic-cell" title="' + escapeHtml(row.description) + '">' +
                    '<code>' + escapeHtml(row.sub) + '</code></td>';
                for (let i = 0; i < jurisdictions.length; i++) {
                    const j = jurisdictions[i];
                    const cellPayload = row.cells[j.key] || {
                        tier: null
                    };
                    const hasContent = _coverageHasAnyAdaptiveTopic(cellPayload);
                    const tierClass = (() => {
                        const key = String(j.key || '').toLowerCase().trim();
                        if (key === 'global/default') return 'level-global-default';
                        if (key.endsWith('/default')) return 'level-us-default';
                        return 'level-local';
                    })();

                    h += '<td class="sub-col' + (i < jurisdictions.length - 1 ? ' group-end' : '') + '">' +
                        '<span class="lp-cell ' + (hasContent ? tierClass : 'empty') + '" title="' + escapeHtml(j.label + ' ' + (hasContent ? 'Adaptive Topic exists for this topic.' : 'has no Adaptive Topic for this topic.')) + '"></span>' +
                        '</td>';
                }
                h += '</tr>';
            }
            h += '</tbody></table></div>';
            document.getElementById('coverageWrap').innerHTML = h;
            applyControlTooltips(document.getElementById('tab-coverage'));
        }

        // -- SOURCES (rules.json editor) -------------------------------------------
        // Custom jurisdiction sort: global/default first, us/default second,
        // us states next, then other nations' defaults and subdivisions.
        // This mirrors the shared backend order used by Sources & Review.
        function _jurisdictionSortBucket(jKey) {
            const parts = String(jKey || '').toLowerCase().split('/', 2);
            const country = parts[0] || '';
            const region = parts[1] || '';
            if (country === 'global' && region === 'default') return [0, '', 0, ''];
            if (country === 'us' && region === 'default') return [1, 'us', 0, ''];
            if (country === 'us' && region !== 'default') return [1, 'us', 1, ''];
            if (region === 'default') return [2, country, 0, ''];
            return [2, country, 1, ''];
        }

        function _sortJurisdictionsForSources(list, titleMap = null) {
            return (list || []).slice().sort((a, b) => {
                const ra = _jurisdictionSortBucket(a);
                const rb = _jurisdictionSortBucket(b);
                for (let i = 0; i < ra.length; i++) {
                    if (ra[i] === rb[i]) continue;
                    return String(ra[i]).localeCompare(String(rb[i]));
                }

                const map = titleMap && typeof titleMap.get === 'function' ? titleMap : null;
                const ta = map ? String(map.get(String(a || '')) || '') : '';
                const tb = map ? String(map.get(String(b || '')) || '') : '';
                if (ta || tb) {
                    const cmp = ta.localeCompare(tb);
                    if (cmp !== 0) return cmp;
                }

                return String(a || '').localeCompare(String(b || ''));
            });
        }

        // Populate audit-tab dropdown only; Sources tab uses an accordion now.
        function populateJurisdictionDropdowns(reviewRows) {
            const list = Array.from(new Set(reviewRows.map(r => r.jurisdiction)));
            const titleMap = new Map();
            (reviewRows || []).forEach(r => {
                const key = String((r && r.jurisdiction) || '');
                if (!key || titleMap.has(key)) return;
                const title = String((r && (r.jurisdiction_title || r.jurisdiction_label || r.jurisdiction)) || key);
                titleMap.set(key, title);
            });
            _allJurisdictions = _sortJurisdictionsForSources(list, titleMap);

            // Audit tab dropdown still uses a select.
            const aJ = document.getElementById('auditJurisdiction');
            aJ.innerHTML = '<option value="">— All —</option>';
            for (const j of _allJurisdictions) {
                const opt = document.createElement('option');
                opt.value = j;
                opt.textContent = j;
                aJ.appendChild(opt);
            }
            _restoreValuePref('auditJurisdiction');
            autoSizeSelectByOptions(aJ, 220, 520, 48);

            // Sources tab: render accordion.
            renderSourcesAccordion();

            if (!_discoveryScopeInitialized) {
                _discoveryScopeInitialized = true;
                _discoveryWireScopeControls();
                _discoveryRestoreSelection();
                _restoreSourceDiscoveryRejectedKeys();
                _syncSourceDiscoveryRestoreButton();
                // Needed so the "all topics" estimate can show a real count before the picker is opened.
                _discoveryLoadTopicCatalog().then(_discoveryRenderSummary).catch(() => {});
                _discoveryLoadPresets();
                _discoveryLoadScopes();
            } else {
                _discoveryRenderSummary();
            }
        }

        let _discoveryScopeInitialized = false;

        let _allJurisdictions = [];
        // Per-jurisdiction state: { rules, sources, openInDOM } keyed by jurisdiction
        let _srcAccordionState = {};
        let _sourceSetupAutoCollapsed = false;
        let _aiPhase0Loaded = false;
        let _activeCheckReview = null;
        // Multi-level generation is a sequential batch of per-jurisdiction requests, each with
        // its own per-topic counter; this carries the batch position for the status ticker.
        let _ecSynthesisBatch = null;
        const _checkProgressIntervals = {};
        const _checkAbortControllers = {};
        const _linkCheckAbortControllers = {};
        // Which source card is currently framed from a "Show me" jump, if any. Persisted
        // (not timed) so it survives a re-render, e.g. a check run finishing; cleared by
        // _srcClearJumpHighlight() rather than a timeout, per our highlighting convention
        // elsewhere (compare _ecState.selectedTopicKey), which stays until focus moves on.
        let _srcActiveJumpTarget = null;

        function _safeStorageGet(key) {
            try {
                return window.localStorage ? localStorage.getItem(key) : null;
            } catch (e) {
                return null;
            }
        }

        function _safeStorageSet(key, value) {
            try {
                if (window.localStorage) localStorage.setItem(key, value);
            } catch (e) {
                // Ignore storage failures (private mode, blocked storage, etc.)
            }
        }

        const _adminPrefsPrefix = 'legalPackagesAdminPrefs:v1:' + String(CURRENT_ADMIN_UID || 0) + ':';

        function _adminPrefKey(name) {
            return _adminPrefsPrefix + String(name || '').trim();
        }

        function _getAdminPref(name, fallback = null) {
            const raw = _safeStorageGet(_adminPrefKey(name));
            if (raw === null || raw === undefined || raw === '') return fallback;
            try {
                return JSON.parse(raw);
            } catch (e) {
                return raw;
            }
        }

        function _setAdminPref(name, value) {
            _safeStorageSet(_adminPrefKey(name), JSON.stringify(value));
        }

        function _restoreValuePref(id, prefName = id) {
            const el = document.getElementById(id);
            if (!el) return;
            const stored = _getAdminPref(prefName, null);
            if (stored === null || stored === undefined) return;
            el.value = String(stored);
        }

        function _restoreCheckboxPref(id, prefName = id) {
            const el = document.getElementById(id);
            if (!el) return;
            const stored = _getAdminPref(prefName, null);
            if (stored === null || stored === undefined) return;
            el.checked = !!stored;
        }

        function _restoreRadioPref(groupName, prefName = groupName) {
            const stored = String(_getAdminPref(prefName, '') || '').trim();
            if (!stored) return;
            const radios = Array.from(document.querySelectorAll('input[name="' + groupName + '"]'));
            const hit = radios.find(r => String(r.value || '') === stored);
            if (hit) hit.checked = true;
        }

        function _restoreMultiSelectPref(id, prefName = id, maxItems = 0) {
            const el = document.getElementById(id);
            if (!el) return;
            const stored = _getAdminPref(prefName, []);
            if (!Array.isArray(stored)) return;
            const wanted = maxItems > 0 ? stored.slice(0, maxItems) : stored;
            const allowed = new Set(Array.from(el.options || []).map(opt => String(opt.value || '')));
            const selected = new Set(wanted.map(v => String(v || '')).filter(v => allowed.has(v)));
            Array.from(el.options || []).forEach(opt => {
                opt.selected = selected.has(String(opt.value || ''));
            });
        }

        function _bindValuePref(id, prefName = id, eventName = 'change') {
            const el = document.getElementById(id);
            if (!el) return;
            el.addEventListener(eventName, () => _setAdminPref(prefName, el.value));
        }

        function _bindCheckboxPref(id, prefName = id) {
            const el = document.getElementById(id);
            if (!el) return;
            el.addEventListener('change', () => _setAdminPref(prefName, !!el.checked));
        }

        function _bindRadioPref(groupName, prefName = groupName) {
            Array.from(document.querySelectorAll('input[name="' + groupName + '"]')).forEach(el => {
                el.addEventListener('change', () => {
                    if (el.checked) _setAdminPref(prefName, el.value);
                });
            });
        }

        function _bindMultiSelectPref(id, prefName = id, maxItems = 0) {
            const el = document.getElementById(id);
            if (!el) return;
            el.addEventListener('change', () => {
                const values = Array.from(el.selectedOptions || []).map(opt => String(opt.value || ''));
                _setAdminPref(prefName, maxItems > 0 ? values.slice(0, maxItems) : values);
            });
        }

        function _restoreAdminUiPrefs() {
            _restoreValuePref('coverageMode');
            _restoreValuePref('coverageTopicFilter');
            _restoreValuePref('ecTopicFilter');
            _restoreRadioPref('ecDisplayMode');
            _restoreRadioPref('ecSortMode');
            _restoreCheckboxPref('ecLevelSpecific');
            _restoreCheckboxPref('ecLevelUsDefault');
            _restoreCheckboxPref('ecLevelGlobalDefault');
            _ecToggleLangSynthesisCollapse(!!_getAdminPref('ecLangSynthesisExpanded', false));
            _restoreValuePref('ecSynthesisScope');
            _restoreValuePref('sourcesLayer');
            _restoreValuePref('sourcesFilter');
            _restoreValuePref('occCacheTemplateFilter');
            _restoreValuePref('occCacheJurisdictionFilter');
            _restoreValuePref('occCacheTopicFilter');
            _restoreValuePref('occCacheLimit');
            _restoreCheckboxPref('occCacheDryRun');
            _restoreValuePref('auditLimit');
            _restoreValuePref('depsDocFilter');
        }

        function _bindAdminUiPrefs() {
            _bindValuePref('coverageMode');
            _bindValuePref('coverageJurisdiction');
            _bindMultiSelectPref('coverageJurisdictions', 'coverageJurisdictions', 5);
            _bindValuePref('coverageCategoryFilter');
            _bindValuePref('coverageTopicFilter', 'coverageTopicFilter', 'input');
            _bindValuePref('ecJurisdiction');
            _bindValuePref('ecCategoryFilter');
            _bindValuePref('ecTopicFilter', 'ecTopicFilter', 'input');
            _bindRadioPref('ecDisplayMode');
            _bindValuePref('ecTemplateSelect');
            _bindRadioPref('ecSortMode');
            _bindCheckboxPref('ecLevelSpecific');
            _bindCheckboxPref('ecLevelUsDefault');
            _bindCheckboxPref('ecLevelGlobalDefault');
            // Restored inside _ecSyncSynthesisLevelCheckboxes (runs on jurisdiction load/change),
            // not via _restoreCheckboxPref, since that sync also owns the N/A-disable logic.
            _bindCheckboxPref('ecSynthLevelSpecific');
            _bindCheckboxPref('ecSynthLevelUsDefault');
            _bindCheckboxPref('ecSynthLevelGlobalDefault');
            _bindValuePref('ecSynthesisScope');
            _bindMultiSelectPref('ecSynthesisTarget');
            _bindValuePref('sourcesLayer');
            _bindValuePref('sourcesFilter', 'sourcesFilter', 'input');
            _bindValuePref('occCacheTemplateFilter', 'occCacheTemplateFilter', 'input');
            _bindValuePref('occCacheJurisdictionFilter', 'occCacheJurisdictionFilter', 'input');
            _bindValuePref('occCacheTopicFilter', 'occCacheTopicFilter', 'input');
            _bindValuePref('occCacheLimit', 'occCacheLimit', 'input');
            _bindCheckboxPref('occCacheDryRun');
            _bindValuePref('auditJurisdiction');
            _bindValuePref('auditLimit');
            _bindValuePref('depsDocFilter', 'depsDocFilter', 'input');
        }

        function _showVerificationWarningDialog(opts) {
            const options = opts || {};
            const title = String(options.title || 'Verification Warning');
            const message = String(options.message || 'This operation may take a while.');
            const showCheckbox = !!options.showCheckbox;
            const checkboxLabel = String(options.checkboxLabel || "Don't show in the future.");
            const suppressKey = String(options.suppressKey || '');

            if (showCheckbox && suppressKey && _safeStorageGet(suppressKey) === '1') {
                return Promise.resolve(true);
            }

            return new Promise(resolve => {
                const modalId = 'lpVerifyWarningModal-' + Date.now() + '-' + Math.random().toString(36).slice(2, 8);
                const checkboxHtml = showCheckbox ?
                    '<div class="form-check mt-2">' +
                    '<input class="form-check-input" type="checkbox" id="' + modalId + '-dontshow">' +
                    '<label class="form-check-label" for="' + modalId + '-dontshow">' + escapeHtml(checkboxLabel) + '</label>' +
                    '</div>' : '';

                const html =
                    '<div class="modal fade" id="' + modalId + '" tabindex="-1" role="dialog" aria-hidden="true">' +
                    '<div class="modal-dialog modal-dialog-centered" role="document">' +
                    '<div class="modal-content">' +
                    '<div class="modal-header">' +
                    '<h5 class="modal-title">' + escapeHtml(title) + '</h5>' +
                    '<button type="button" class="close" data-dismiss="modal" aria-label="Close">' +
                    '<span aria-hidden="true">&times;</span></button></div>' +
                    '<div class="modal-body">' +
                    '<p class="mb-2">' + escapeHtml(message) + '</p>' +
                    checkboxHtml +
                    '</div>' +
                    '<div class="modal-footer">' +
                    '<button type="button" class="btn btn-secondary" data-role="cancel">Cancel</button>' +
                    '<button type="button" class="btn btn-primary" data-role="continue">Continue</button>' +
                    '</div></div></div></div>';

                const wrapper = document.createElement('div');
                wrapper.innerHTML = html;
                const modalEl = wrapper.firstChild;
                document.body.appendChild(modalEl);

                let resolved = false;
                const done = proceed => {
                    if (resolved) return;
                    resolved = true;
                    if (proceed && showCheckbox && suppressKey) {
                        const cb = document.getElementById(modalId + '-dontshow');
                        if (cb && cb.checked) _safeStorageSet(suppressKey, '1');
                    }
                    $('#' + modalId).modal('hide');
                    resolve(!!proceed);
                };

                modalEl.querySelector('[data-role="cancel"]').addEventListener('click', () => done(false));
                modalEl.querySelector('[data-role="continue"]').addEventListener('click', () => done(true));

                $('#' + modalId).on('hidden.bs.modal', function() {
                    if (!resolved) resolve(false);
                    $(this).remove();
                });

                $('#' + modalId).modal({
                    backdrop: 'static',
                    keyboard: false,
                    show: true
                });
            });
        }

        function _showSourceReverifyDialog() {
            return new Promise(resolve => {
                const modalId = 'lpSourceReverifyModal-' + Date.now() + '-' + Math.random().toString(36).slice(2, 8);
                const html =
                    '<div class="modal fade" id="' + modalId + '" tabindex="-1" role="dialog" aria-hidden="true">' +
                    '<div class="modal-dialog modal-dialog-centered" role="document">' +
                    '<div class="modal-content">' +
                    '<div class="modal-header">' +
                    '<h5 class="modal-title">Verify Source Again?</h5>' +
                    '<button type="button" class="close" data-dismiss="modal" aria-label="Close">' +
                    '<span aria-hidden="true">&times;</span></button></div>' +
                    '<div class="modal-body">' +
                    '<p class="mb-2">Existing source verification results from today are already available for this source. Verify again?</p>' +
                    '<p class="mb-0 text-muted" style="font-size:0.9em">Choose <strong>No</strong> to reopen existing results without rerunning.</p>' +
                    '</div>' +
                    '<div class="modal-footer">' +
                    '<button type="button" class="btn btn-secondary" data-role="cancel">Cancel</button>' +
                    '<button type="button" class="btn btn-outline-primary" data-role="no">No</button>' +
                    '<button type="button" class="btn btn-primary" data-role="yes">Yes</button>' +
                    '</div></div></div></div>';

                const wrapper = document.createElement('div');
                wrapper.innerHTML = html;
                const modalEl = wrapper.firstChild;
                document.body.appendChild(modalEl);

                let resolved = false;
                const done = choice => {
                    if (resolved) return;
                    resolved = true;
                    $('#' + modalId).modal('hide');
                    resolve(choice);
                };

                modalEl.querySelector('[data-role="cancel"]').addEventListener('click', () => done('cancel'));
                modalEl.querySelector('[data-role="no"]').addEventListener('click', () => done('no'));
                modalEl.querySelector('[data-role="yes"]').addEventListener('click', () => done('yes'));

                $('#' + modalId).on('hidden.bs.modal', function() {
                    if (!resolved) resolve('cancel');
                    $(this).remove();
                });

                $('#' + modalId).modal({
                    backdrop: 'static',
                    keyboard: false,
                    show: true
                });
            });
        }

        function _showVerifyAllResumeDialog(runInfo = {}) {
            return new Promise(resolve => {
                const modalId = 'lpVerifyAllResumeModal-' + Date.now() + '-' + Math.random().toString(36).slice(2, 8);
                const checkedAtText = runInfo && runInfo.checked_at ? fmtDate(runInfo.checked_at) : 'today';
                const statusText = runInfo && runInfo.status ? String(runInfo.status) : 'incomplete';
                const recordCount = Number(runInfo && runInfo.record_count || 0);
                const html =
                    '<div class="modal fade" id="' + modalId + '" tabindex="-1" role="dialog" aria-hidden="true">' +
                    '<div class="modal-dialog modal-dialog-centered" role="document">' +
                    '<div class="modal-content">' +
                    '<div class="modal-header">' +
                    '<h5 class="modal-title">Resume Verify All?</h5>' +
                    '<button type="button" class="close" data-dismiss="modal" aria-label="Close">' +
                    '<span aria-hidden="true">&times;</span></button></div>' +
                    '<div class="modal-body">' +
                    '<p class="mb-2">An unfinished Verify All run was found for this same scope.</p>' +
                    '<p class="mb-2 text-muted" style="font-size:0.9em">Status: <strong>' + escapeHtml(statusText) + '</strong> &middot; Checked: <strong>' + escapeHtml(checkedAtText) + '</strong> &middot; Saved records: <strong>' + escapeHtml(String(recordCount)) + '</strong></p>' +
                    '<p class="mb-0">Choose <strong>Resume</strong> to continue from saved progress, or <strong>Restart</strong> to discard this run and start over.</p>' +
                    '</div>' +
                    '<div class="modal-footer">' +
                    '<button type="button" class="btn btn-secondary" data-role="cancel">Cancel</button>' +
                    '<button type="button" class="btn btn-outline-primary" data-role="restart">Restart</button>' +
                    '<button type="button" class="btn btn-primary" data-role="resume">Resume</button>' +
                    '</div></div></div></div>';

                const wrapper = document.createElement('div');
                wrapper.innerHTML = html;
                const modalEl = wrapper.firstChild;
                document.body.appendChild(modalEl);

                let resolved = false;
                const done = choice => {
                    if (resolved) return;
                    resolved = true;
                    $('#' + modalId).modal('hide');
                    resolve(choice);
                };

                modalEl.querySelector('[data-role="cancel"]').addEventListener('click', () => done('cancel'));
                modalEl.querySelector('[data-role="restart"]').addEventListener('click', () => done('restart'));
                modalEl.querySelector('[data-role="resume"]').addEventListener('click', () => done('resume'));

                $('#' + modalId).on('hidden.bs.modal', function() {
                    if (!resolved) resolve('cancel');
                    $(this).remove();
                });

                $('#' + modalId).modal({
                    backdrop: 'static',
                    keyboard: false,
                    show: true
                });
            });
        }

        // Counts existing evidence-stage records in scope for a verify run, so the
        // confirmation dialog can warn how many will be recomputed (source=null means "any").
        function _existingEvidenceCountForScope(jKey, sourceIndex = null) {
            const state = _srcAccordionState[jKey] || {};
            const records = Array.isArray(state.checkRun && state.checkRun.records) ? state.checkRun.records : [];
            return records.filter(r => {
                if (String(r?.record_stage || 'synthesis') !== 'evidence') return false;
                if (sourceIndex === null) return true;
                return Number.isInteger(r?.source_index) && r.source_index === sourceIndex;
            }).length;
        }

        async function _confirmVerifyRun(jKey, mode, sourceIndex = null) {
            if (mode === 'source') {
                const existingCount = _existingEvidenceCountForScope(jKey, sourceIndex);
                const refreshNote = existingCount > 0 ?
                    (' ' + existingCount + ' existing evidence record' + (existingCount === 1 ? '' : 's') + ' for this source will be recomputed with current data.') : '';
                return _showVerificationWarningDialog({
                    title: 'Verify Source',
                    message: 'This checks how this source relates to each topic (fast, no AI, no generated text).' + refreshNote + ' Use "Generate Jurisdiction-aligned Language" afterward to synthesize Adaptive Topic text with AI.',
                    showCheckbox: true,
                    checkboxLabel: "Don't show in the future.",
                    suppressKey: 'lp_verify_source_warning_suppress',
                });
            }

            const existingCount = _existingEvidenceCountForScope(jKey, null);
            const refreshNote = existingCount > 0 ?
                (' ' + existingCount + ' existing evidence record' + (existingCount === 1 ? '' : 's') + ' will be recomputed with current data.') : '';
            return _showVerificationWarningDialog({
                title: 'Verify All Sources',
                message: 'This checks how each source relates to every topic (fast, no AI, no generated text).' + refreshNote + ' Use "Generate Jurisdiction-aligned Language" afterward to synthesize Adaptive Topic text with AI.',
                showCheckbox: false,
            });
        }

        function _formatElapsed(ms) {
            const totalSec = Math.max(0, Math.floor(ms / 1000));
            const min = Math.floor(totalSec / 60);
            const sec = totalSec % 60;
            return String(min).padStart(2, '0') + ':' + String(sec).padStart(2, '0');
        }

        function _formatRelativeAge(ms) {
            if (!Number.isFinite(ms) || ms < 0) return 'unknown';
            if (ms < 1000) return 'just now';
            if (ms < 60000) return Math.max(1, Math.floor(ms / 1000)) + 's ago';
            if (ms < 3600000) return Math.max(1, Math.floor(ms / 60000)) + 'm ago';
            return Math.max(1, Math.floor(ms / 3600000)) + 'h ago';
        }

        function _currentActivityLabel(activity) {
            if (!activity || typeof activity !== 'object') return '';
            const topicKey = String(activity.topic_key || '').trim();
            if (!topicKey) return '';
            const stage = String(activity.stage || '').trim();
            if (stage === 'synthesis') {
                return 'Currently synthesizing: ' + topicKey;
            }
            if (stage === 'evidence') {
                return 'Currently checking sources for: ' + topicKey;
            }
            return 'Currently working on: ' + topicKey;
        }

        function _progressBadgeForSnapshot(snapshot) {
            if (!snapshot) return '';
            const processed = Number(snapshot.processed_count || 0);
            const total = Number(snapshot.total_count || 0);
            const stageCounts = snapshot.stage_counts || {};
            const pieces = [];
            if (Number.isFinite(processed) && Number.isFinite(total) && total > 0) {
                pieces.push(processed + ' of ' + total + ' topics synthesized');
            } else if (Number.isFinite(processed) && processed > 0) {
                pieces.push(processed + ' topics synthesized');
            }
            const activityLabel = _currentActivityLabel(snapshot.current_activity);
            if (activityLabel) {
                pieces.push(activityLabel);
            }
            if (pieces.length === 0) return '';
            return '<span class="text-muted" style="margin-left:6px">' + escapeHtml(pieces.join(' · ')) + '</span>';
        }

        function _synthesisProgressLabel(processed, total, scopeMeta = null) {
            const expected = Number(scopeMeta && scopeMeta.expected_total || 0);
            const effectiveTotal = expected > 0 ? expected : total;
            const itemLabel = (scopeMeta && scopeMeta.scope === 'topic_key') ? 'Topic/Subtopic synthesized' : 'Topic/Subtopics synthesized';

            if (Number.isFinite(processed) && Number.isFinite(effectiveTotal) && effectiveTotal > 0) {
                return processed + ' of ' + effectiveTotal + ' ' + itemLabel;
            }
            if (Number.isFinite(processed) && processed > 0) {
                return processed + ' ' + itemLabel;
            }
            if (Number.isFinite(effectiveTotal) && effectiveTotal > 0) {
                return '0 of ' + effectiveTotal + ' ' + itemLabel;
            }
            return '';
        }

        // 0..1 fraction of the CURRENT category/topic_key run only (not the whole
        // multi-level/multi-topic batch); NaN/±Infinity/out-of-range are clamped to 0.
        function _synthesisProgressFraction(processed, total, scopeMeta = null) {
            const expected = Number(scopeMeta && scopeMeta.expected_total || 0);
            const effectiveTotal = expected > 0 ? expected : total;
            if (!Number.isFinite(processed) || !Number.isFinite(effectiveTotal) || effectiveTotal <= 0) return 0;
            return Math.max(0, Math.min(1, processed / effectiveTotal));
        }

        // Thin inline progress bar; no new CSS classes needed since it is fully inline-styled
        // to match the ticker's ad hoc markup elsewhere in this file.
        function _renderProgressBar(fraction, color = '#8b5e3c') {
            const pct = Math.round(Math.max(0, Math.min(1, Number(fraction) || 0)) * 100);
            return '<div style="background:#e9e2d8;border-radius:3px;height:6px;overflow:hidden;margin-top:3px">' +
                '<div style="background:' + color + ';height:100%;width:' + pct + '%;transition:width 0.3s ease"></div>' +
                '</div>';
        }

        function _phaseLabelFromActivity(mode, progress, sourceLabel) {
            const activity = progress && progress.current_activity;
            const topicKey = (activity && typeof activity === 'object') ? String(activity.topic_key || '').trim() : '';
            const stage = (activity && typeof activity === 'object') ? String(activity.stage || '').trim() : '';

            if (topicKey) {
                if (stage === 'synthesis') {
                    return 'Synthesizing topic: ' + topicKey;
                }
                if (stage === 'evidence') {
                    return 'Checking topic against sources: ' + topicKey;
                }
                return 'Processing topic: ' + topicKey;
            }

            // No real per-topic activity has been observed yet (e.g. the very
            // first second or two of the run). Do not guess a fake phase from
            // elapsed time; a short, honest placeholder is more accurate.
            return mode === 'all' ?
                'Starting verification of all sources\u2026' :
                ('Starting verification of ' + sourceLabel + '\u2026');
        }

        function _runningNarrativeForTicker(mode, phase, elapsed, progress, sourceLabel, opLabel = null, scopeMeta = null) {
            const lines = [];
            const lead = opLabel || (mode === 'all' ?
                'Verifying all sources' :
                ('Verifying ' + sourceLabel));
            // Language Synthesis (opLabel is only ever passed for that flow) uses the same
            // processing.gif indicator as the rest of the app (generate.php, edit.php, etc.)
            // instead of the CSS fa-spinner icon, in its own <img> so it can be sized freely
            // without being constrained by the surrounding text's font-size. Sources-tab verify
            // tickers keep the existing fa-spinner treatment.
            const spinnerHtml = opLabel ?
                '<img src="<?php echo $url_path_kit_images; ?>processing.gif" width="28" height="28" style="vertical-align:middle;margin-right:12px">' :
                '<i class="fa fa-spinner fa-spin verify-spinner" style="margin-right:10px"></i>';
            lines.push(spinnerHtml + '<strong>' + escapeHtml(lead) + '</strong>');
            const phaseText = (opLabel && String(phase || '').toLowerCase().startsWith('starting verification')) ?
                'Starting synthesis…' : phase;
            lines.push(escapeHtml(phaseText) + ' · ' + _formatElapsed(elapsed) + ' elapsed');

            // Overall batch progress bar: how far through the whole multi-level/multi-topic
            // Generate run we are, counting the current run's own internal progress as a
            // fractional contribution so the bar advances smoothly instead of jumping once per
            // level/topic. Only shown when there is actually more than one run in the batch.
            const batch = opLabel ? _ecSynthesisBatch : null;
            if (batch && Number(batch.runTotal) > 1) {
                const currentRunFraction = progress ?
                    _synthesisProgressFraction(Number(progress.processed_count || 0), Number(progress.total_count || 0), scopeMeta) :
                    0;
                const batchFraction = ((Number(batch.runIndex) - 1) + currentRunFraction) / Number(batch.runTotal);
                lines.push('<span class="text-muted">Overall: run ' + batch.runIndex + ' of ' + batch.runTotal + '</span>' +
                    _renderProgressBar(batchFraction, '#d29a52'));
            }

            if (progress) {
                const processed = Number(progress.processed_count || 0);
                const total = Number(progress.total_count || 0);

                const progressLine = _synthesisProgressLabel(processed, total, scopeMeta);

                const meta = [];
                if (progressLine) meta.push(progressLine);
                if (meta.length) {
                    lines.push('<span class="text-muted">' + escapeHtml(meta.join(' · ')) + '</span>' +
                        (progressLine ? _renderProgressBar(_synthesisProgressFraction(processed, total, scopeMeta)) : ''));
                }
            }

            return '<div style="text-align:left;line-height:1.25">' + lines.join('<br>') + '</div>';
        }

        function _resolveRunningSourceLabel(jKey, sourceIndex) {
            const state = _srcAccordionState[jKey] || {};
            const src = Array.isArray(state.sources) ? state.sources[sourceIndex] : null;
            if (src && src.citation) {
                return String(src.citation);
            }
            return 'selected source';
        }

        function _clearSourceActiveFrame(jKey) {
            const safeId = _safeId(jKey);
            document.querySelectorAll('[id^="source-card-' + safeId + '-"]').forEach(el => {
                el.classList.remove('verify-active');
            });
        }

        function _setSourceActiveFrame(jKey, sourceIndex) {
            const safeId = _safeId(jKey);
            _clearSourceActiveFrame(jKey);
            if (sourceIndex === null || sourceIndex === undefined) return;
            const card = document.getElementById('source-card-' + safeId + '-' + sourceIndex);
            if (card) {
                card.classList.add('verify-active');
            }
        }

        // Takes the operator from a line in the problem report to the source card it describes.
        // Highlighted yellow, like any other item picked out on this screen (the topics table's
        // row-selection highlight uses the same convention: persistent, not timed). It stays
        // framed until _srcClearJumpHighlight() runs — a different "Show me" click, closing or
        // switching this jurisdiction's accordion, or leaving the Sources tab.
        function _srcJumpToSource(jKey, sourceIndex) {
            const safeId = _safeId(jKey);
            const state = _srcAccordionState[jKey] || {};
            if (!document.getElementById('source-card-' + safeId + '-' + sourceIndex) &&
                String((((state.sources || [])[sourceIndex]) || {}).admission_status || '') === 'rejected') {
                state.showRejected = true;
                _renderJurisdictionBody(jKey);
            }
            const card = document.getElementById('source-card-' + safeId + '-' + sourceIndex);
            if (!card) return;
            card.scrollIntoView({
                behavior: 'smooth',
                block: 'center'
            });
            document.querySelectorAll('.lp-source-card.lp-jump-highlight').forEach(el => el.classList.remove('lp-jump-highlight'));
            card.classList.add('lp-jump-highlight');
            _srcActiveJumpTarget = {
                jKey,
                sourceIndex
            };
        }

        // The one place that ends a jump-highlight: a fresh render already re-applies it (see
        // the source-card template), so anything that should END focus must call this instead
        // of just re-rendering.
        function _srcClearJumpHighlight() {
            if (!_srcActiveJumpTarget) return;
            document.querySelectorAll('.lp-source-card.lp-jump-highlight').forEach(el => el.classList.remove('lp-jump-highlight'));
            _srcActiveJumpTarget = null;
        }

        function _setCheckStatusTicker(jKey, running, mode = 'all', sourceIndex = null, opts = null) {
            const safeId = _safeId(jKey);
            const ids = (opts && opts.ids) ? opts.ids : {
                status: 'verify-status-' + safeId,
                allHead: 'verify-all-status-head-' + safeId,
                allPane: 'verify-all-status-pane-' + safeId,
            };
            const opLabel = (opts && opts.opLabel) ? opts.opLabel : null;
            const status = document.getElementById(ids.status);
            const allHeadStatus = ids.allHead ? document.getElementById(ids.allHead) : null;
            const allPaneStatus = ids.allPane ? document.getElementById(ids.allPane) : null;
            const key = String(jKey || '');

            if (_checkProgressIntervals[key]) {
                clearInterval(_checkProgressIntervals[key]);
                delete _checkProgressIntervals[key];
            }

            if (!status) return;
            if (!running) {
                status.innerHTML = '';
                if (allHeadStatus) allHeadStatus.innerHTML = '';
                if (allPaneStatus) allPaneStatus.innerHTML = '';
                _clearSourceActiveFrame(jKey);
                // Clear any per-source inline activity labels.
                document.querySelectorAll('[id^="verify-source-status-' + safeId + '-"]').forEach(el => {
                    el.innerHTML = '';
                });
                return;
            }

            const startedAt = Date.now();
            const sourceLabel = mode === 'source' ? _resolveRunningSourceLabel(jKey, sourceIndex) : '';

            const render = () => {
                const elapsed = Date.now() - startedAt;
                const state = _srcAccordionState[jKey] || {};
                const progress = state.checkRunProgress || null;
                const scopeMeta = state.synthesisScopeMeta || null;
                // Phase text is derived entirely from the real per-topic activity
                // reported by the backend (which topic, evidence vs synthesis),
                // not from an elapsed-time guess. Evidence-checking and synthesis
                // happen interleaved per topic (repeated once per topic), not as
                // one global "review all sources" pass followed by a separate
                // synthesis phase, so an elapsed-time-based two-phase narrative
                // would misrepresent what is actually happening.
                const phase = _phaseLabelFromActivity(mode, progress, sourceLabel);
                const where = mode === 'all' ?
                    'all sources in ' + escapeHtml(jKey) :
                    'source: ' + escapeHtml(sourceLabel);
                const cancelBtn = '<button type="button" class="btn btn-sm btn-outline-danger" onclick="_cancelCheckRun(\'' + jKey + '\')">Cancel</button>';

                let progressBadge = _progressBadgeForSnapshot(progress);
                if (progress) {
                    const processed = Number(progress.processed_count || 0);
                    const total = Number(progress.total_count || 0);
                    const scopedLine = _synthesisProgressLabel(processed, total, scopeMeta);
                    if (scopedLine) {
                        progressBadge = '<span class="text-muted" style="margin-left:6px">' + escapeHtml(scopedLine) + '</span>';
                    }
                }
                const runSummary = progress ? ('<span class="text-muted">' + escapeHtml(where) + progressBadge + '</span>') : '';
                const progressDetail = _runningNarrativeForTicker(
                    mode,
                    phase,
                    elapsed,
                    progress,
                    sourceLabel,
                    opLabel,
                    scopeMeta
                );

                // Status text should read like a live progress report, not just a spinner.
                status.innerHTML = progressDetail + '<div style="text-align:left;margin-top:6px">' + cancelBtn + '</div>';

                if (mode === 'all') {
                    // There is no discrete "currently checking source N" step in
                    // 'verify all' mode: each topic is checked against every
                    // configured source in one fast local pass, then that topic
                    // is synthesized. No single source card reflects "current"
                    // work, so don't highlight one.
                    _clearSourceActiveFrame(jKey);

                    const allMsg = '<span class="text-info"><i class="fa fa-spinner fa-spin verify-spinner lp-status-spinner"></i> ' + escapeHtml(phase) + ' · ' + _formatElapsed(elapsed) + '</span>';
                    if (allHeadStatus) allHeadStatus.innerHTML = allMsg + progressBadge;
                    if (allPaneStatus) allPaneStatus.innerHTML = allMsg + progressBadge;

                    document.querySelectorAll('[id^="verify-source-status-' + safeId + '-"]').forEach(el => {
                        el.innerHTML = '';
                    });
                }

                // If running a single source, also show concise activity beside that source's button.
                if (mode === 'source' && sourceIndex !== null) {
                    _setSourceActiveFrame(jKey, sourceIndex);
                    const srcStatus = document.getElementById('verify-source-status-' + safeId + '-' + sourceIndex);
                    if (srcStatus) {
                        srcStatus.innerHTML = '<span class="text-info"><i class="fa fa-spinner fa-spin verify-spinner lp-status-spinner"></i> ' +
                            phase + ' · ' + _formatElapsed(elapsed) + '</span>' + progressBadge;
                    }
                }

                if (status && runSummary) {
                    status.insertAdjacentHTML('beforeend', '<div class="text-muted" style="font-size:0.82em;text-align:right;margin-top:4px">' + runSummary + '</div>');
                }
            };

            render();
            _checkProgressIntervals[key] = setInterval(render, 1000);
        }

        function _isCheckRunning(jKey) {
            return !!(_srcAccordionState[jKey] && _srcAccordionState[jKey].checkRunning);
        }

        function _isSameDayIso(dateText) {
            const text = String(dateText || '').trim();
            if (text === '') return false;
            const dt = new Date(text);
            if (Number.isNaN(dt.getTime())) return false;
            const now = new Date();
            return dt.getFullYear() === now.getFullYear() &&
                dt.getMonth() === now.getMonth() &&
                dt.getDate() === now.getDate();
        }

        function _hasFreshSourceScopedResults(jKey, sourceIndex) {
            const state = _srcAccordionState[jKey] || {};
            const run = state.checkRun || null;
            if (!run || String(run.status || '') !== 'completed') return false;

            const records = Array.isArray(run.records) ? run.records : [];
            if (records.length === 0) return false;

            const scoped = records.filter(r => Number.isInteger(r && r.source_index) && r.source_index === sourceIndex);
            if (scoped.length === 0) {
                return Number.isInteger(run.source_index) && run.source_index === sourceIndex && _isSameDayIso(run.checked_at);
            }

            return scoped.some(r => _isSameDayIso(r && r.checked_at)) || _isSameDayIso(run.checked_at);
        }

        function _isCheckRunningAll(jKey) {
            return !!(
                _srcAccordionState[jKey] &&
                _srcAccordionState[jKey].checkRunning &&
                _srcAccordionState[jKey].checkRunMode === 'all'
            );
        }

        function _setCheckRunning(jKey, running, mode = 'all', sourceIndex = null, opts = null) {
            _srcAccordionState[jKey] = _srcAccordionState[jKey] || {};
            _srcAccordionState[jKey].checkRunning = !!running;
            _srcAccordionState[jKey].checkRunMode = running ? mode : '';
            _srcAccordionState[jKey].checkRunSourceIndex = running ? sourceIndex : null;

            const safeId = _safeId(jKey);

            if (!(opts && opts.skipVerifyButtons)) {
                const headBtn = document.getElementById('verify-all-head-' + safeId);
                const paneBtn = document.getElementById('verify-all-' + safeId);
                const srcBtns = document.querySelectorAll('[data-verify-source-j="' + safeId + '"]');

                const runAll = !!running && mode === 'all';
                const runSource = !!running && mode === 'source';

                const allLabel = runAll ? '<i class="fa fa-spinner fa-spin verify-spinner"></i> Running…' : '<i class="fa fa-search"></i> Verify All Source Relevance';
                if (headBtn) {
                    headBtn.disabled = runAll;
                    headBtn.innerHTML = allLabel;
                }
                if (paneBtn) {
                    paneBtn.disabled = runAll;
                    paneBtn.innerHTML = allLabel;
                }
                srcBtns.forEach(btn => {
                    const btnIndex = parseInt(btn.getAttribute('data-verify-source-i'), 10);
                    const thisSourceRunning = runSource && btnIndex === sourceIndex;
                    // This runs after the post-run re-render, so it must reproduce that render's
                    // verified-today state rather than reset every button to the generic label —
                    // otherwise finishing a run re-enables sources it just verified.
                    const btnSources = Array.isArray((_srcAccordionState[jKey] || {}).sources) ? _srcAccordionState[jKey].sources : [];
                    const btnSource = btnSources[btnIndex] || null;
                    const btnVerifiedToday = !runAll && !thisSourceRunning && !!btnSource && _isSameDayIso(btnSource.last_verified);
                    btn.disabled = runAll || thisSourceRunning || btnVerifiedToday;
                    btn.innerHTML = thisSourceRunning ?
                        '<i class="fa fa-spinner fa-spin verify-spinner"></i> Running…' :
                        (btnVerifiedToday ?
                            '<i class="fa fa-check-circle"></i> Verified today' :
                            '<i class="fa fa-search"></i> Verify source relevance');
                });

                // A relevance run's own reload (_loadJurisdictionSources -> _renderJurisdictionBody)
                // fires before this function clears checkRunning, so that intermediate render bakes
                // "disabled" onto the link-check button. Nothing else corrects it afterward, so this
                // function must also own the link-check button rather than leaving it stuck disabled.
                const linkBtn = document.getElementById('link-check-' + safeId);
                if (linkBtn) {
                    const linkState = _srcAccordionState[jKey] || {};
                    const sourceCount = Array.isArray(linkState.sources) ? linkState.sources.length : 0;
                    linkBtn.disabled = !!running || !!linkState.linkCheckRunning || sourceCount === 0;
                }
            }

            _setCheckStatusTicker(jKey, !!running, mode, sourceIndex, opts ? {
                ids: opts.tickerIds || null,
                opLabel: opts.tickerOpLabel || null,
            } : null);
        }

        function _setSynthesisRunning(jKey, running, scopeLabel = '') {
            // Language synthesis is a distinct operation from source relevance
            // checking (Verify Source / Verify All Source Relevance). It must not disable
            // or relabel the Sources tab's Verify buttons, and it renders its own
            // status in the Topics tab rather than the Sources tab's ticker
            // elements.
            const batch = _ecSynthesisBatch;
            const batchParts = [];
            if (batch && Number(batch.levelTotal) > 1) {
                batchParts.push('Level ' + batch.levelIndex + ' of ' + batch.levelTotal + ' (' + (batch.levelLabel || jKey) + ')');
            }
            if (batch && Number(batch.targetTotal) > 1) {
                batchParts.push('Item ' + batch.targetIndex + ' of ' + batch.targetTotal);
            }
            const batchText = batchParts.length ? (' \u2014 ' + batchParts.join(' \u00b7 ')) : '';
            const opLabel = (scopeLabel ? ('Generating jurisdiction-aligned language (' + scopeLabel + ')') : 'Generating jurisdiction-aligned language') + batchText;
            _setCheckRunning(jKey, running, 'all', null, {
                skipVerifyButtons: true,
                tickerIds: {
                    status: 'ecLangStatus',
                    allHead: null,
                    allPane: null,
                },
                tickerOpLabel: opLabel,
            });

            // The panel is collapsed by default; expand it while running so the spinner/status
            // is actually visible instead of running silently behind the caret.
            if (running) {
                _ecToggleLangSynthesisCollapse(true);
            }

            if (String((_ecState && _ecState.jurisdiction) || '') === String(jKey || '')) {
                const btn = document.getElementById('ecBtnGenerateLanguage');
                if (btn) {
                    btn.disabled = !!running;
                    btn.innerHTML = running ?
                        '<i class="fa fa-spinner fa-spin verify-spinner"></i> Generating…' :
                        '<i class="fa fa-magic"></i> Generate Jurisdiction-aligned Language';
                }
            }
        }

        function _cancelCheckRun(jKey) {
            const controller = _checkAbortControllers[jKey];
            if (controller) {
                controller.abort();
            }
        }

        function renderAIPhase0Status(data) {
            const wrap = document.getElementById('aiPhase0StatusWrap');
            const configured = data.configured ?
                '<span class="badge badge-success">Configured</span>' :
                '<span class="badge badge-warning">Missing API key</span>';
            wrap.innerHTML =
                configured +
                ' <strong class="ml-2">AI service:</strong> ' + escapeHtml(data.provider || '—') +
                ' <strong class="ml-2">Selected model:</strong> ' + escapeHtml(data.model || '—') +
                ' <strong class="ml-2">Model in use:</strong> ' + escapeHtml(data.effective_model || data.model || '—') +
                ' <strong class="ml-2">Legal model in use:</strong> ' + escapeHtml(data.effective_legal_model || data.legal_model || data.model || '—') +
                '<br><span class="text-muted">Connection endpoint: ' + escapeHtml(data.api_base || '—') +
                ' · timeout: ' + escapeHtml(String(data.timeout_secs ?? '—')) + 's' +
                ' · review timing policy: ' + escapeHtml(data.default_schedule || '—') + '</span>';
        }

        function _friendlyAIError(context, rawMessage = '') {
            const msg = String(rawMessage || '').toLowerCase();
            if (msg.includes('permission required') || msg.includes('permission denied') || msg.includes('403')) {
                return context === 'test' ?
                    'You do not currently have access to run the connection test.' :
                    'AI status is not available for this account.';
            }
            if (context === 'test') {
                return 'Connection test failed. Please check API settings and network, then try again.';
            }
            return 'Unable to load AI status right now. Please try again.';
        }

        async function loadAIPhase0Status(force = false) {
            if (_aiPhase0Loaded && !force) return;
            const wrap = document.getElementById('aiPhase0StatusWrap');
            wrap.innerHTML = '<span class="lp-loading" style="padding:0"><i class="fa fa-spinner fa-spin lp-loading-spinner"></i>Loading AI status…</span>';
            try {
                const data = await call('getAIPhase0Status');
                renderAIPhase0Status(data);
                _aiPhase0Loaded = true;
            } catch (e) {
                wrap.innerHTML = '<span class="text-danger">' +
                    escapeHtml(_friendlyAIError('status', e.message)) +
                    '</span>';
            }
        }

        async function testAIPhase0Connection() {
            const wrap = document.getElementById('aiPhase0StatusWrap');
            const prev = wrap.innerHTML;
            wrap.textContent = 'Testing connection...';
            try {
                const data = await call('testAIPhase0Connection');
                const statusBadge = data.ok ?
                    '<span class="badge badge-success">Connection OK</span>' :
                    '<span class="badge badge-danger">Connection failed</span>';
                wrap.innerHTML =
                    statusBadge +
                    ' <strong class="ml-2">HTTP:</strong> ' + escapeHtml(String(data.http_status || 0)) +
                    ' <strong class="ml-2">Configured model:</strong> ' + escapeHtml(String(data.configured_model || '—')) +
                    ' <strong class="ml-2">Effective model:</strong> ' + escapeHtml(String(data.model || '—')) +
                    (data.request_id ? ' <strong class="ml-2">Request ID:</strong> ' + escapeHtml(data.request_id) : '') +
                    (data.error ? '<br><span class="text-danger">Connection test failed.</span>' : '');
            } catch (e) {
                wrap.innerHTML = prev + '<br><span class="text-danger">' +
                    escapeHtml(_friendlyAIError('test', e.message)) +
                    '</span>';
            }
        }

        function renderSourcesAccordion() {
            const wrap = document.getElementById('sourcesWrap');
            const filterInput = document.getElementById('sourcesFilter');
            const filter = (filterInput ? (filterInput.value || '') : '').trim().toLowerCase();
            const mgmtSections = document.querySelector('#tab-sources #sourcesManagementSections');

            _syncSourceBootstrapAutoCollapse();

            // Hide management sections when a jurisdiction filter is applied
            if (mgmtSections) {
                mgmtSections.style.display = filter ? 'none' : 'block';
            }

            const visible = filter ?
                _allJurisdictions.filter(j => {
                    const jLower = j.toLowerCase();
                    // Exact match or prefix match (e.g., "us/" to get all US jurisdictions)
                    return jLower === filter || jLower.startsWith(filter + '/');
                }) :
                _allJurisdictions.slice();

            if (visible.length === 0) {
                wrap.innerHTML = '<p class="text-muted">No jurisdictions match the filter.</p>';
                return;
            }

            let h = '';
            for (const j of visible) {
                const safeId = 'lp-acc-' + j.replace(/[^a-z0-9]/gi, '-');
                const isRunningAll = _isCheckRunningAll(j);
                h += '<div id="' + safeId + '" data-jurisdiction="' + escapeHtml(j) + '" style="margin-bottom:16px">' +
                    '<div id="' + safeId + '-body">' +
                    '<div class="lp-loading"><i class="fa fa-spinner fa-spin lp-loading-spinner"></i>Loading…</div>' +
                    '</div></div>';
            }
            wrap.innerHTML = h;
            applyControlTooltips(document.getElementById('tab-sources'));

            // Load sources for all visible jurisdictions
            for (const j of visible) {
                _loadJurisdictionSources(j);
            }
        }

        function _hasAnyConfiguredSourcesInAccordionState() {
            for (const jKey of Object.keys(_srcAccordionState || {})) {
                const state = _srcAccordionState[jKey] || {};
                const sources = Array.isArray(state.sources) ? state.sources : [];
                if (sources.length > 0) return true;
            }
            return false;
        }

        function _syncSourceBootstrapAutoCollapse() {
            const hasPref = _getAdminPref('sourceBootstrapExpanded', null) !== null;
            if (hasPref || _sourceSetupAutoCollapsed) return;
            if (_hasAnyConfiguredSourcesInAccordionState()) {
                _toggleSourceBootstrapSetup(false, true);
                _sourceSetupAutoCollapsed = true;
            }
        }

        function _toggleJurisdiction(jKey) {
            const safeId = 'lp-acc-' + jKey.replace(/[^a-z0-9]/gi, '-');
            const el = document.getElementById(safeId);
            if (!el) return;
            const isOpen = el.classList.toggle('open');
            _srcAccordionState[jKey] = _srcAccordionState[jKey] || {};
            _srcAccordionState[jKey].open = isOpen;
            // Leaving this jurisdiction's level, either by closing it or by opening a
            // different one while a source elsewhere is still framed.
            if (_srcActiveJumpTarget && _srcActiveJumpTarget.jKey !== jKey) _srcClearJumpHighlight();
            if (!isOpen && _srcActiveJumpTarget && _srcActiveJumpTarget.jKey === jKey) _srcClearJumpHighlight();
            if (isOpen) {
                _srcDetailJurisdiction = jKey;
                _ecPendingJurisdiction = jKey;
                _setAdminPref('ecJurisdiction', jKey);
                _loadJurisdictionSources(jKey);
            }
        }

        async function _loadJurisdictionSources(jKey) {
            const layer = document.getElementById('sourcesLayer').value;
            const safeId = 'lp-acc-' + jKey.replace(/[^a-z0-9]/gi, '-');
            const body = document.getElementById(safeId + '-body');
            if (!body) return;
            body.innerHTML = '<div class="lp-loading"><i class="fa fa-spinner fa-spin lp-loading-spinner"></i>Loading…</div>';
            try {
                const data = await call('getRulesJson', {
                    jurisdiction: jKey,
                    layer
                });
                const rules = data.rules || {};
                _srcAccordionState[jKey] = _srcAccordionState[jKey] || {};
                _srcAccordionState[jKey].rules = rules;
                _srcAccordionState[jKey].sources = Array.isArray(rules.sources) ?
                    rules.sources.map(s => Object.assign({
                        citation: '',
                        url: '',
                        notes: '',
                        last_verified: '',
                        last_change_check: '',
                        last_verified_method: ''
                    }, s)) : [];
                _renderJurisdictionBody(jKey);
                await _loadCheckResults(jKey, false);
            } catch (e) {
                body.innerHTML = '<div class="alert alert-danger">' + escapeHtml(_friendlyActionError('sources_load', e.message)) + '</div>';
            }
        }

        function _renderJurisdictionBody(jKey) {
            const layer = document.getElementById('sourcesLayer').value;
            const safeId = 'lp-acc-' + jKey.replace(/[^a-z0-9]/gi, '-');
            const body = document.getElementById(safeId + '-body');
            const meta = document.getElementById(safeId + '-meta');
            const state = _srcAccordionState[jKey] || {};
            const rules = state.rules || {};
            const sources = state.sources || [];
            const duplicatePlan = state.duplicatePlan || null;
            const isRunning = _isCheckRunning(jKey);
            const runMode = state.checkRunMode || '';
            const runSourceIndex = state.checkRunSourceIndex;
            const isRunningAll = isRunning && runMode === 'all';
            if (!body) return;

            if (meta) {
                meta.textContent = (rules.jurisdiction_label ? rules.jurisdiction_label + ' · ' : '') +
                    'v' + (rules.version || '?') + ' · ' +
                    'verified: ' + fmtDateText(rules.last_verified) + ' · ' +
                    sources.length + ' source' + (sources.length === 1 ? '' : 's');
            }

            if (!rules.jurisdiction && sources.length === 0) {
                body.innerHTML = '<div class="alert alert-warning mb-0">' +
                    'No <code>rules.json</code> found for ' + escapeHtml(jKey) + ' in ' + escapeHtml(layer) + ' level.</div>';
                return;
            }

            let h = '<div class="lp-jurisdiction-block">' +
                '<p class="text-muted mb-1">' +
                '<strong>Version:</strong> ' + escapeHtml(rules.version || '') + '  &middot;  ' +
                '<strong>Last verified:</strong> ' + fmtDate(rules.last_verified) + '  &middot;  ' +
                '<strong>Next review:</strong> ' + fmtDate(rules.next_review_due) +
                '</p>';
            if (rules.notes) h += '<p class="mb-0">' + escapeHtml(rules.notes) + '</p>';
            h += '</div>';

            const checkRun = state.checkRun || null;
            const checkedAt = checkRun ? (checkRun.checked_at || '') : '';
            const checkRunRecords = checkRun && Array.isArray(checkRun.records) ? checkRun.records : [];
            const hasAnyCheckEvidence = checkRunRecords.length > 0;
            const checkRunSourceIndex = (checkRun && Number.isInteger(checkRun.source_index)) ? checkRun.source_index : null;
            const recordsCarrySourceIndex = hasAnyCheckEvidence && checkRunRecords.some(r => Number.isInteger(r && r.source_index));
            const pendingCount = checkRun && Array.isArray(checkRun.records) ?
                checkRun.records.filter(r => (r.decision || '') === 'deferred').length :
                0;
            const totalCount = checkRun && Array.isArray(checkRun.records) ? checkRun.records.length : 0;
            const runStatus = checkRun && checkRun.status ? String(checkRun.status) : '';
            const matchedCategory = checkRun && checkRun.category ? String(checkRun.category) : '';
            const hasResumableRun = !!(checkRun && ['running', 'canceled', 'failed'].includes(runStatus) && _isSameDayIso(checkedAt) && totalCount > 0 && matchedCategory === 'all');
            const canVerifyAll = sources.length > 0;
            const resumableHint = hasResumableRun ? '<span class="badge badge-info ml-2">Resume available</span>' : '';
            const isLinkChecking = !!state.linkCheckRunning;
            // Counts only what is still outstanding. A rejected source is a closed decision, not
            // work waiting to be done, and 'no_url' is a general reference with nothing to screen -
            // counting either as "failed screening" left the banner demanding action on sources the
            // system had already settled.
            const flaggedCount = sources.filter(s => {
                const st = String((s && s.link_status) || '');
                if (String((s && s.admission_status) || '') === 'rejected') return false;
                return st && st !== 'ok' && st !== 'no_url';
            }).length;
            const lastScreened = sources.map(s => String((s && s.link_checked_at) || '')).filter(Boolean).sort().pop() || '';
            const linkCheckTitle = canVerifyAll ?
                'Fetch every source page and confirm it still displays its cited section. This is the same screening a newly discovered source must pass, so a page that loads but no longer shows the section is caught.' :
                'No sources are configured for this jurisdiction in the selected level. Add a source first.';
            const canResumeLinkCheck = !isLinkChecking && Number.isInteger(state.linkCheckPausedAt) && state.linkCheckPausedAt > 0 && state.linkCheckPausedAt < sources.length;
            const verifyAllTitle = canVerifyAll ?
                'Run a fast, no-AI relevance check for every source under this level, matching each source to the topics it likely applies to. This does not generate any Adaptive Topic text or approval decision. Review and approval begins under the Topics tab, where you can generate jurisdiction-aligned language and then accept or reject the recommendations.' :
                'No sources are configured for this jurisdiction in the selected level. Add a source first.';

            // Problems in the stored records themselves are free to find — no page fetches and no
            // AI — so this sits above the screening steps, which cost time and network.
            const integrityResult = state.integrityResult || null;
            const integrityRunning = !!state.integrityRunning;
            const integrityCounts = (integrityResult && integrityResult.counts) || {};
            // Only blocking/review findings make this "Not Healthy" — info-only findings (an
            // acceptable multi-act citation, etc.) never do, so they can't masquerade as a
            // problem just by existing. They're still reachable via Details, never hidden.
            const integrityActionable = Number(integrityCounts.blocking || 0) + Number(integrityCounts.review || 0);
            // A deferred finding is one with no automated next step - NOT one that stopped
            // being true. Leaving it out of the badge entirely let a state show a clean bill of
            // health while three of its sources may cite the wrong body of law, which is the
            // same dishonesty as crying wolf, pointed the other way.
            const integrityDeferred = ((integrityResult && integrityResult.deferred_groups) || [])
                .filter(g => ['blocking', 'review'].includes(String(g && g.severity || '')))
                .reduce((n, g) => n + Number(g.count || 0), 0);
            const integrityHasDetail = !!integrityResult;
            const integrityOpenByDefault = integrityActionable > 0 || integrityDeferred > 0 ||
                // Pending steps are next actions, and their buttons live inside the details.
                ((integrityResult && integrityResult.split_candidates) || []).length > 0 ||
                !!(integrityResult && integrityResult.acts_confirmed === false) ||
                !!state.integrityRepairSummaryHtml;
            const fullCheckRunning = !!state.fullCheckRunning;
            // Inferred from whichever sub-check is actually in flight rather than a separately
            // tracked counter, so the label can't drift out of sync with what is really running.
            const fullCheckStepLabel = isLinkChecking ? 'Step 1 of 3: screening source pages…' :
                isRunningAll ? 'Step 2 of 3: verifying source relevance…' :
                integrityRunning ? 'Step 3 of 3: checking stored records…' :
                state.autoStepText ? 'Fixing what can be fixed automatically…' :
                'Starting…';
            h += '<div class="border rounded p-2 mb-2" style="background:#fbf9f4">' +
                '<div class="d-flex align-items-center flex-wrap" style="gap:8px">' +
                '<button class="btn btn-sm btn-outline-dark" id="integrity-check-' + safeId + '" ' + (fullCheckRunning ? 'disabled ' : '') +
                'title="Screens each source\'s live page, verifies topic relevance and checks the stored records, then does on its own what the report would otherwise ask you to click: confirming the governing acts and splitting bundled sources. Paid steps run at most once per item and are recorded, so they are never repeated. Nothing is deleted." ' +
                'onclick="_runFullSourceHealthCheck(\'' + jKey + '\')">' +
                (fullCheckRunning ? '<i class="fa fa-spinner fa-spin verify-spinner"></i> ' + escapeHtml(fullCheckStepLabel) : '<i class="fa fa-clipboard-list"></i> Check saved sources for problems') + '</button>' +
                (!fullCheckRunning ? '<span style="font-size:0.82em">' + (integrityResult ? _srcHealthBadge(integrityActionable === 0, integrityDeferred) : '<span class="text-muted">not checked yet</span>') + '</span>' : '') +
                (!fullCheckRunning && integrityHasDetail ? _srcDetailToggleLink('integrity-result-' + safeId, integrityOpenByDefault) : '') +
                '<span class="text-muted" style="font-size:0.82em">Checks every source, then does what it safely can on its own. Any paid step runs at most once per item; nothing is deleted.</span>' +
                '</div>' +
                '<div id="full-check-status-' + safeId + '" style="font-size:0.82em;margin-top:4px"></div>' +
                '<div id="integrity-result-' + safeId + '" style="display:' + (integrityOpenByDefault || !integrityHasDetail ? '' : 'none') + '">' + _srcIntegrityHtml(integrityResult, jKey, safeId) + '</div>' +
                '</div>';

            h += '<div class="mb-2">' +
                '<a href="javascript:void(0)" style="font-size:0.85em" onclick="_srcToggleDetail(\'advanced-checks-' + safeId + '\')">' +
                '<i class="fa fa-caret-down" id="advanced-checks-' + safeId + '-caret"></i> Run individual checks</a>' +
                '</div>' +
                '<div id="advanced-checks-' + safeId + '" style="display:none">' +
                '<div class="border rounded p-2 mb-2" style="background:#f8f9fb">' +
                '<div class="text-muted mb-2" style="font-size:0.82em">Surgical re-runs of a single step. "Check saved sources for problems" above already runs all three, in the right order, and reports one result — use these only when you want to redo just one step (for example, re-screening after fixing a flagged link).</div>' +

                // Step 0 — structural check alone.
                '<div class="d-flex align-items-center flex-wrap" style="gap:8px;margin-bottom:10px">' +
                '<span class="badge badge-secondary">&#8226;</span>' +
                '<button class="btn btn-sm btn-outline-dark" title="Just the free, offline structural read — no page fetches. Same result shown above." ' +
                (integrityRunning ? 'disabled ' : '') + 'onclick="_runSourceIntegrityCheck(\'' + jKey + '\')">' +
                (integrityRunning ? '<i class="fa fa-spinner fa-spin verify-spinner"></i> Checking…' : '<i class="fa fa-clipboard-list"></i> Check saved sources for problems (structural only)') + '</button>' +
                '</div>' +

                // Step 1 — integrity.
                '<div class="d-flex align-items-center flex-wrap" style="gap:8px">' +
                '<span class="badge badge-secondary">1</span>' +
                '<button class="btn btn-sm btn-outline-info" title="' + escapeHtml(linkCheckTitle) + '" id="link-check-' + safeId + '" ' + ((isLinkChecking || isRunningAll || !canVerifyAll) ? 'disabled ' : '') +
                (canResumeLinkCheck ? 'onclick="_runCheckSourceLinks(\'' + jKey + '\', {resumeFrom: ' + state.linkCheckPausedAt + '})">' : 'onclick="_runCheckSourceLinks(\'' + jKey + '\')">') +
                (isLinkChecking ? '<i class="fa fa-spinner fa-spin verify-spinner"></i> Screening…' :
                    (canResumeLinkCheck ? '<i class="fa fa-play"></i> Resume screening (' + state.linkCheckPausedAt + ' of ' + sources.length + ')' : '<i class="fa fa-link"></i> Screen source pages')) + '</button>' +
                '<button class="btn btn-sm btn-outline-secondary" id="link-check-pause-' + safeId + '" title="Finish the source currently being checked, then stop. You can resume from here later." ' +
                'style="display:' + (isLinkChecking ? '' : 'none') + '" onclick="_pauseCheckSourceLinks(\'' + jKey + '\')"><i class="fa fa-pause"></i> Pause</button>' +
                '<button class="btn btn-sm btn-outline-danger" id="link-check-stop-' + safeId + '" title="Stop immediately, without waiting for the source currently being checked. You can resume from here later." ' +
                'style="display:' + (isLinkChecking ? '' : 'none') + '" onclick="_stopCheckSourceLinks(\'' + jKey + '\')"><i class="fa fa-stop"></i> Stop</button>' +
                (canResumeLinkCheck ? '<button class="btn btn-sm btn-link p-0" style="font-size:0.82em" title="Discard the resume point and screen all sources from the start." onclick="_srcRestartLinkCheck(\'' + jKey + '\')">Start over</button>' : '') +
                '<span style="font-size:0.82em">' + (lastScreened ? _srcHealthBadge(flaggedCount === 0) : '<span class="text-muted">not screened yet</span>') + '</span>' +
                (lastScreened ? '<span class="text-muted" style="font-size:0.82em">' +
                    (flaggedCount ? flaggedCount + ' failed screening &middot; ' : '') +
                    'last screened ' + escapeHtml(fmtDateText(lastScreened) || '') +
                    '</span>' : '') +
                '</div>' +
                '<div id="link-check-status-' + safeId + '" style="font-size:0.82em;margin-top:4px">' +
                (canResumeLinkCheck ? '<span class="text-warning"><i class="fa fa-pause-circle"></i> Paused after ' + state.linkCheckPausedAt + ' of ' + sources.length + '. Resume to continue from here.</span>' : '') +
                '</div>' +

                // Step 2 — relevance, which depends on step 1 having produced usable pages.
                '<div class="d-flex align-items-center flex-wrap" style="gap:8px;margin-top:10px">' +
                '<span class="badge badge-secondary">2</span>' +
                '<button class="btn btn-sm btn-outline-info" title="' + escapeHtml(verifyAllTitle) + '" id="verify-all-' + safeId + '" ' + ((isRunningAll || isLinkChecking || !canVerifyAll) ? 'disabled ' : '') + 'onclick="_runJurisdictionCheck(\'' + jKey + '\')">' +
                (isRunningAll ? '<i class="fa fa-spinner fa-spin verify-spinner"></i> Running…' : '<i class="fa fa-search"></i> Verify All Source Relevance') + '</button>' +
                '<span id="verify-all-status-pane-' + safeId + '" style="font-size:0.82em;text-align:left">' +
                (isRunningAll ? '<span class="text-info"><i class="fa fa-spinner fa-spin verify-spinner lp-status-spinner"></i> Starting…</span>' : '') +
                '</span>' +
                '<span style="font-size:0.82em">' + (checkedAt ? _srcHealthBadge(flaggedCount === 0) : '<span class="text-muted">no run yet</span>') + '</span>' +
                (checkedAt ? '<span class="text-muted" style="font-size:0.82em">' +
                    (flaggedCount ? flaggedCount + ' failed screening — resolve before relying on this &middot; ' : '') +
                    'last run ' + fmtDate(checkedAt) +
                    (runStatus ? (' &middot; status: ' + escapeHtml(runStatus)) : '') +
                    (matchedCategory ? (' &middot; matched category: ' + escapeHtml(matchedCategory)) : '') +
                    (totalCount ? (' &middot; ' + pendingCount + ' pending of ' + totalCount) : '') +
                    resumableHint +
                    '</span>' : '') +
                '</div>' +

                '<div class="text-muted" style="font-size:0.82em;margin-top:6px">Reviewing and approving AI-generated language now happens in the <strong>Topics</strong> tab. Use "Generate Jurisdiction-aligned Language" there once relevant sources are identified here.</div>' +
                '</div>' +
                '<div id="verify-status-' + safeId + '" style="font-size:0.85em;margin-top:4px">' + (isRunningAll ? '<span class="text-info"><i class="fa fa-spinner fa-spin verify-spinner lp-status-spinner"></i> Verification in progress…</span>' : '') + '</div>' +
                '</div>';

            // Derived live from current sources, not a frozen snapshot from when screening
            // finished — otherwise deleting or editing a flagged source afterward leaves this
            // banner showing counts that no longer match what's actually on the page.
            if (flaggedCount > 0 && !state.linkCheckAlertDismissed) {
                const liveBadTally = {};
                sources.forEach(s => {
                    const st = String((s && s.link_status) || '');
                    if (String((s && s.admission_status) || '') === 'rejected') return;
                    if (st && st !== 'ok' && st !== 'no_url') liveBadTally[st] = (liveBadTally[st] || 0) + 1;
                });
                h += '<div class="alert alert-danger py-2 px-3 mb-2">' +
                    '<i class="fa fa-exclamation-triangle"></i> <strong>' + flaggedCount + ' source' + (flaggedCount === 1 ? '' : 's') + ' need' + (flaggedCount === 1 ? 's' : '') + ' attention:</strong> ' +
                    Object.keys(liveBadTally).map(k => liveBadTally[k] + ' ' + _srcLinkStatusLabel(k).toLowerCase()).join(', ') + '. ' +
                    'Flagged sources are marked below — review each one and update or remove it.' +
                    '<button type="button" class="btn btn-sm btn-outline-secondary float-right" onclick="_srcDismissLinkAlert(\'' + jKey + '\')">Dismiss</button>' +
                    '</div>';
            }

            h += '<div class="d-flex align-items-center mb-2" style="gap:8px">' +
                '<h5 class="mb-0">Sources (' + sources.length + ')</h5>' +
                '<button class="btn btn-sm btn-outline-success" title="Add a new citation source entry for this jurisdiction so it can be reviewed and verified later." onclick="_srcAddNew(\'' + jKey + '\')">' +
                '<i class="fa fa-plus"></i> Add Source</button>' +
                '<button class="btn btn-sm btn-outline-secondary" title="Find records that share the same exact official source location and the same primary citation. This does not change any records." onclick="_srcPreviewDuplicateConsolidation(\'' + jKey + '\')">' +
                '<i class="fa fa-clone"></i> Find duplicate sources</button>' +
                '</div>';

            if (sources.length > 0) {
                const rejectedCount = sources.filter(s => String((s && s.admission_status) || '') === 'rejected').length;
                h += '<div class="lp-bulk-bar">' +
                    '<label class="mb-0" style="font-size:0.82em;cursor:pointer">' +
                    '<input type="checkbox" class="lp-src-select" id="src-select-all-' + safeId + '" onchange="_srcToggleSelectAll(\'' + jKey + '\', this.checked)"> Select all</label>' +
                    (rejectedCount ?
                        '<label class="mb-0 ml-2" style="font-size:0.82em;cursor:pointer" title="Rejected sources are not used as authority. They include originals replaced by narrower sources, and each can be restored.">' +
                        '<input type="checkbox" ' + (state.showRejected ? 'checked ' : '') + 'onchange="_srcToggleShowRejected(\'' + jKey + '\', this.checked)"> Show rejected (' + rejectedCount + ')</label>' : '') +
                    (flaggedCount ?
                        '<button class="btn btn-sm btn-outline-warning" title="Tick every source that failed screening, so they can be removed together." ' +
                        'onclick="_srcSelectFlagged(\'' + jKey + '\')"><i class="fa fa-exclamation-triangle"></i> Select failed (' + flaggedCount + ')</button>' : '') +
                    '<button class="btn btn-sm btn-danger" id="src-delete-selected-' + safeId + '" disabled ' +
                    'title="Permanently remove every ticked source from this jurisdiction\'s rules file." ' +
                    'onclick="_srcDeleteSelected(\'' + jKey + '\')"><i class="fa fa-trash"></i> Delete selected</button>' +
                    '</div>';
            }

            if (duplicatePlan) {
                const groups = Array.isArray(duplicatePlan.duplicate_groups) ? duplicatePlan.duplicate_groups : [];
                if (groups.length === 0) {
                    h += '<div class="alert alert-success py-2 px-3 mb-2">No duplicate sources found using the exact official source-location and primary-citation rule.</div>';
                } else {
                    h += '<div class="alert alert-warning py-2 px-3 mb-2">' +
                        '<strong>Duplicate-source preview:</strong> ' + groups.length + ' group' + (groups.length === 1 ? '' : 's') +
                        ' would merge ' + Number(duplicatePlan.records_to_remove || 0) + ' record' + (Number(duplicatePlan.records_to_remove || 0) === 1 ? '' : 's') +
                        ', reducing this register from ' + Number(duplicatePlan.source_count || sources.length) + ' to ' +
                        (Number(duplicatePlan.source_count || sources.length) - Number(duplicatePlan.records_to_remove || 0)) + '. ' +
                        'The first record in each group is retained; topic links and prior citation/note variants are preserved.' +
                        '<div class="mt-2 d-flex flex-wrap" style="gap:8px">' +
                        '<button class="btn btn-sm btn-warning" onclick="_srcApplyDuplicateConsolidation(\'' + jKey + '\')"><i class="fa fa-compress"></i> Merge duplicate sources</button>' +
                        '<button class="btn btn-sm btn-outline-secondary" onclick="_srcClearDuplicatePreview(\'' + jKey + '\')">Dismiss preview</button>' +
                        '</div></div>';
                    h += '<div class="border rounded p-2 mb-2" style="font-size:0.84em;max-height:320px;overflow:auto">';
                    groups.slice(0, 20).forEach(group => {
                        const records = Array.isArray(group.records) ? group.records : [];
                        h += '<div class="mb-3">' +
                            '<div class="text-muted" style="word-break:break-all">Same official location: ' + escapeHtml(String(group.url || '')) + '</div>';
                        records.forEach(record => {
                            const isKeep = String(record.role || '') === 'keep';
                            const topics = (record.topic_keys || []).join(', ');
                            h += '<div class="mt-1" style="padding-left:10px;border-left:3px solid ' + (isKeep ? '#2ecc71' : '#f39c12') + '">' +
                                '<span class="badge badge-' + (isKeep ? 'success' : 'warning') + '">' + (isKeep ? 'Keep' : 'Merge into keeper') + '</span> ' +
                                '<strong>' + escapeHtml(String(record.citation || '(no citation)')) + '</strong>' +
                                '<div class="text-muted">Record #' + (Number(record.index || 0) + 1) +
                                ' · verified: ' + escapeHtml(fmtDateText(record.last_verified || '') || '—') +
                                ' · topics: ' + escapeHtml(topics || 'none') + '</div>' +
                                '</div>';
                        });
                        h += '</div>';
                    });
                    if (groups.length > 20) h += '<div class="text-muted">Showing the first 20 groups.</div>';
                    h += '</div>';
                }
            }

            if (sources.length === 0) {
                h += '<p class="text-muted">No sources registered. Use <em>Add Source</em> to add one.</p>';
            }

            sources.forEach((s, i) => {
                // Not rendered at all, so "Select all" can never tick a hidden source for deletion.
                if (!state.showRejected && String((s && s.admission_status) || '') === 'rejected') return;
                const st = staleness(s.last_verified);
                const hasVerifiedDate = !!String(s.last_verified || '').trim();
                const sourceTopicKeys = Array.isArray(s.topic_keys) ? s.topic_keys.filter(Boolean) : [];
                const sourcePanelOpen = state.activeSourcePanel === i;
                const sessionVerified = !!((state.sessionVerifiedSources || {})[String(i)]);
                const sessionVerifyMode = _sessionVerifiedSourceMode(jKey, i);
                const storedVerifyMethod = String(s.last_verified_method || '').trim();
                const manuallyReviewed = (sessionVerified && sessionVerifyMode !== 'ai') || storedVerifyMethod === 'manual';
                const sourceHasCheckEvidence = (() => {
                    if (!hasAnyCheckEvidence) return false;

                    if (recordsCarrySourceIndex) {
                        return checkRunRecords.some(r => Number.isInteger(r && r.source_index) && r.source_index === i);
                    }

                    if (Number.isInteger(checkRunSourceIndex)) {
                        return checkRunSourceIndex === i;
                    }

                    return true;
                })();

                let stateKey = st || 'not-verified';
                // Proof recorded when the source was admitted (page confirmed, and for splits and repairs
                // each subject checked against the text) is verification; a relevance run is not required.
                const admissionProven = sourceTopicKeys.length > 0 && sourceTopicKeys.every(t => {
                    const v = (((s.topic_discovery || {})[t] || {}).verification) || {};
                    return !!String(v.verified_at || '').trim() && String(v.topic_match || '') !== 'no';
                });
                if (stateKey === 'verified' && hasVerifiedDate && !sourceHasCheckEvidence && !manuallyReviewed && !admissionProven) {
                    stateKey = 'timestamp-only';
                }
                const formId = 'src-' + safeId + '-' + i;
                const thisSourceRunning = isRunning && runMode === 'source' && runSourceIndex === i;
                const verifyModeLabel = sessionVerifyMode === 'ai' ? 'Auto-matched (not reviewed)' : 'Reviewed manually';
                const provenanceTitle = sessionVerifyMode === 'ai' ?
                    'A fast, deterministic keyword/topic match to likely-relevant topics — not an AI model, and not yet reviewed by a human.' :
                    'Manually reviewed and marked by a person.';
                const verifiedToday = _isSameDayIso(s.last_verified);
                // A card saying "Needs verification" must offer the verification, whatever its date stamp says.
                const verifyBlockedToday = verifiedToday && stateKey !== 'timestamp-only';
                const verificationStateLabel = stateKey === 'overdue' ? 'Overdue' :
                    (stateKey === 'stale' ? 'Due soon' :
                        (stateKey === 'verified' ? 'Current' :
                            (stateKey === 'timestamp-only' ? 'Needs verification' : 'Not verified yet')));
                const verificationStateBadge = '<span class="lp-source-status-badge ' + stateKey + '">' +
                    escapeHtml(verificationStateLabel) +
                    '</span>';
                const provenanceBadge = sessionVerified ?
                    '<span class="lp-source-provenance ' + (sessionVerifyMode === 'ai' ? 'ai' : 'manual') + '" title="' + escapeHtml(provenanceTitle) + '">' +
                    escapeHtml(verifyModeLabel) +
                    '</span>' :
                    (storedVerifyMethod === 'manual' && stateKey === 'verified' ?
                        '<span class="lp-source-provenance manual" title="Manually reviewed and marked by a person.">Reviewed manually</span>' :
                        (storedVerifyMethod === 'ai' && stateKey === 'verified' ? '<span class="lp-source-provenance ai" title="A fast, deterministic keyword/topic match to likely-relevant topics — not an AI model, and not yet reviewed by a human.">Auto-matched (not reviewed)</span>' :
                            (admissionProven && stateKey === 'verified' ? '<span class="lp-source-provenance ai" title="When this source was added, its cited section was found on the linked page and its text was checked against each subject it is filed under. Not yet reviewed by a person.">Checked on its page</span>' : '')));
                const linkStatus = String(s.link_status || '').trim();
                // The alarm styling says "act on this". Once a source is rejected the failure is the
                // recorded REASON it was set aside, not an open task, so the card stops shouting.
                const linkIsBad = linkStatus !== '' && linkStatus !== 'ok' && linkStatus !== 'no_url' &&
                    String(s.admission_status || '') !== 'rejected';
                const linkStatusBadge = '<span id="link-badge-' + safeId + '-' + i + '">' + _srcLinkBadgeInnerHtml(s) + '</span>';
                const disableVerifySourceButton = isRunningAll || isLinkChecking || thisSourceRunning || verifyBlockedToday;
                const verifySourceButtonTitle = verifyBlockedToday ?
                    'This source was already verified today. Edit the source to clear verification stamps before running another relevance check.' :
                    'Run a fast, no-AI relevance check for only this source, matching it to the topics it likely applies to.';
                const disableMarkReviewedButton = sessionVerified || verifyBlockedToday;
                const verifySourceLabel = disableMarkReviewedButton ? 'Marked reviewed' : 'Mark reviewed (manual)';
                const verifySourceTitle = disableMarkReviewedButton ?
                    'This source is already marked reviewed for today. Edit the source to re-enable manual marking.' :
                    'Mark this source as manually reviewed without running AI relevance checking. Use this only after you personally verify the source.';
                const isJumpHighlighted = !!_srcActiveJumpTarget && _srcActiveJumpTarget.jKey === jKey && _srcActiveJumpTarget.sourceIndex === i;
                h += '<div id="source-card-' + safeId + '-' + i + '" class="lp-source-card ' + stateKey + (linkIsBad ? ' link-bad' : '') + (sourcePanelOpen ? ' source-open' : '') + (isJumpHighlighted ? ' lp-jump-highlight' : '') + '">' +
                    '<div class="d-flex align-items-center justify-content-between mb-1" style="gap:8px">' +
                    '<input type="checkbox" class="lp-src-select src-select-' + safeId + '" value="' + i + '" ' +
                    'title="Tick this source for bulk deletion." onchange="_srcUpdateBulkState(\'' + jKey + '\')">' +
                    '<div class="d-flex align-items-center lp-source-toggle" style="gap:8px;flex:1;cursor:pointer" title="Show or hide this source\'s verification results." onclick="_toggleSourceResults(\'' + jKey + '\',' + i + ', true)">' +
                    '<i class="fa source-caret fa-caret-right"></i>' +
                    '<strong>' + escapeHtml(s.citation) + '</strong>' +
                    _srcRejectedBadgeHtml(s) +
                    '</div>' +
                    '</div>' +
                    '<div id="' + formId + '-view">' +
                    '<div class="d-flex justify-content-between align-items-start" style="gap:12px;flex-wrap:wrap;align-items:flex-start">' +
                    '<div style="flex:1;min-width:300px">' +
                    '';
                if (s.url) {
                    const urlParts = String(s.url || '')
                        .split(/\s*\|\s*/)
                        .map(u => String(u || '').trim())
                        .filter(Boolean);
                    const urlLinks = (urlParts.length ? urlParts : [String(s.url || '').trim()])
                        .filter(Boolean)
                        .map(u => '<a href="' + escapeHtml(u) + '" target="_blank" rel="noopener">' +
                            escapeHtml(u) + ' <i class="fa fa-external-link-alt" style="font-size:0.8em"></i></a>')
                        .join('<span class="text-muted"> | </span>');
                    h += '<div class="url">' + urlLinks + '</div>';
                }
                h += '<div class="meta">verified: ' + fmtDate(s.last_verified) +
                    ' &middot; last change-check: ' + fmtDate(s.last_change_check);
                if (s.notes) h += ' &middot; ' + escapeHtml(s.notes);
                h += _srcLinkFailureDetailHtml(s);
                if (sourceTopicKeys.length) h += ' &middot; Expected topics: ' + sourceTopicKeys.map(t => '<code>' + escapeHtml(t) + '</code>').join(', ');
                h += verificationStateBadge + provenanceBadge + linkStatusBadge + '</div></div>' +
                    '<div class="d-flex align-items-center flex-wrap" style="gap:6px;width:100%;justify-content:flex-end">' +
                    '<span id="verify-source-status-' + safeId + '-' + i + '" style="font-size:0.82em;min-width:260px;text-align:right">' +
                    (thisSourceRunning ? '<span class="text-info"><i class="fa fa-spinner fa-spin verify-spinner lp-status-spinner"></i> Starting…</span>' : '') +
                    '</span>' +
                    '<button type="button" class="btn btn-sm btn-outline-info" data-verify-source-j="' + safeId + '" data-verify-source-i="' + i + '" ' + (disableVerifySourceButton ? 'disabled ' : '') + 'title="' + escapeHtml(verifySourceButtonTitle) + '" ' +
                    'onclick="_runSourceCheck(\'' + jKey + '\',' + i + ')">' +
                    (thisSourceRunning ? '<i class="fa fa-spinner fa-spin verify-spinner"></i> Running…' : (verifyBlockedToday ? '<i class="fa fa-check-circle"></i> Verified today' : '<i class="fa fa-search"></i> Verify source relevance')) + '</button>' +
                    '<button type="button" class="btn btn-sm btn-outline-success" ' + (disableMarkReviewedButton ? 'disabled ' : '') + 'title="' + verifySourceTitle + '" ' +
                    'onclick="_srcMarkVerified(\'' + jKey + '\',' + i + ')"><i class="fa fa-check"></i> ' + verifySourceLabel + '</button>' +
                    '<button type="button" class="btn btn-sm btn-outline-primary" title="Review this source\'s citation, URL, notes, and discovery details; reject part or all of it if no longer suitable." ' +
                    'onclick="_openAcceptedSourceReview(\'' + jKey + '\',' + i + ')"><i class="fa fa-search"></i> Review</button>' +
                    '<button type="button" class="btn btn-sm btn-outline-primary" title="Edit this source citation, URL, or notes. Saving changes will re-enable manual verification for this source in the current session." ' +
                    'onclick="_srcStartEdit(\'' + jKey + '\',' + i + ')"><i class="fa fa-edit"></i> Edit</button>' +
                    '<button type="button" class="btn btn-sm btn-outline-danger" title="Delete this source from this jurisdiction\'s rules file. This cannot be undone from the current screen." ' +
                    'onclick="_srcDelete(\'' + jKey + '\',' + i + ')"><i class="fa fa-trash"></i></button>' +
                    '</div></div></div>' +
                    '<div id="' + formId + '-edit" style="display:none;margin-top:8px">' +
                    '<div class="form-group mb-2">' +
                    '<label style="font-size:0.82em;font-weight:600">Citation <span class="text-danger">*</span></label>' +
                    '<input type="text" class="form-control form-control-sm" id="' + formId + '-citation" value="' +
                    escapeHtml(s.citation) + '" placeholder="Full citation text">' +
                    '</div>' +
                    '<div class="form-group mb-2">' +
                    '<label style="font-size:0.82em;font-weight:600">URL <small class="text-muted">(optional)</small></label>' +
                    '<input type="url" class="form-control form-control-sm" id="' + formId + '-url" value="' +
                    escapeHtml(s.url || '') + '" placeholder="https://…">' +
                    '</div>' +
                    '<div class="form-group mb-2">' +
                    '<label style="font-size:0.82em;font-weight:600">Notes <small class="text-muted">(optional)</small></label>' +
                    '<input type="text" class="form-control form-control-sm" id="' + formId + '-notes" value="' +
                    escapeHtml(s.notes || '') + '" placeholder="Scope, conditions…">' +
                    '</div>' +
                    '<div class="d-flex" style="gap:6px">' +
                    '<button type="button" class="btn btn-sm btn-secondary" onclick="_srcCancelEdit(\'' + jKey + '\',' + i + ')">' +
                    'Cancel</button>' +
                    '<button type="button" class="btn btn-sm btn-primary" onclick="_srcSaveEdit(\'' + jKey + '\',' + i + ')">' +
                    '<i class="fa fa-save"></i> Save</button>' +
                    '</div></div>' +
                    '<div id="' + formId + '-results" style="display:none;margin-top:8px;margin-left:10pt;padding-left:10pt;padding-bottom:8px;border-bottom:1px solid #000"></div>' +
                    '</div>';
            });

            h += '<div id="check-panel-' + safeId + '" style="display:none;margin-top:8px"></div>';

            // New-source form (hidden until + Add Source clicked)
            h += '<div id="src-new-' + safeId + '" style="display:none;margin-top:12px" class="lp-source-card">' +
                '<strong style="font-size:0.9em">New Source</strong>' +
                '<div class="form-group mt-2 mb-2">' +
                '<label style="font-size:0.82em;font-weight:600">Citation <span class="text-danger">*</span></label>' +
                '<input type="text" class="form-control form-control-sm" id="src-new-' + safeId + '-citation" placeholder="Full citation text">' +
                '</div>' +
                '<div class="form-group mb-2">' +
                '<label style="font-size:0.82em;font-weight:600">URL <small class="text-muted">(optional)</small></label>' +
                '<input type="url" class="form-control form-control-sm" id="src-new-' + safeId + '-url" placeholder="https://…">' +
                '</div>' +
                '<div class="form-group mb-2">' +
                '<label style="font-size:0.82em;font-weight:600">Notes <small class="text-muted">(optional)</small></label>' +
                '<input type="text" class="form-control form-control-sm" id="src-new-' + safeId + '-notes" placeholder="Scope, conditions…">' +
                '</div>' +
                '<div class="d-flex" style="gap:6px">' +
                '<button type="button" class="btn btn-sm btn-success" onclick="_srcSaveNew(\'' + jKey + '\')"><i class="fa fa-plus"></i> Add Source</button>' +
                '<button type="button" class="btn btn-sm btn-secondary" onclick="_srcCancelNew(\'' + jKey + '\')">Cancel</button>' +
                '</div></div>';

            body.innerHTML = h;
            const stateAfter = _srcAccordionState[jKey] || {};
            if (stateAfter.activeSourcePanel !== undefined && stateAfter.activeSourcePanel !== null) {
                _moveCheckPanelToHost(jKey, stateAfter.activeSourcePanel);
            } else {
                _moveCheckPanelToHost(jKey, null);
            }
            applyControlTooltips(document.getElementById('tab-sources'));
        }

        function staleness(s) {
            if (!s) return '';
            const d = new Date(s);
            if (isNaN(d)) return '';
            const days = (Date.now() - d) / 86400000;
            if (days > 365) return 'overdue';
            if (days > 180) return 'stale';
            return 'verified';
        }

        // -- per-source actions -----------------------------------------------------
        function _safeId(jKey) {
            return 'lp-acc-' + jKey.replace(/[^a-z0-9]/gi, '-');
        }

        function _normalizeContextKey(raw) {
            const value = String(raw || '').trim().toLowerCase();
            const cleaned = value.replace(/[^a-z0-9._-]/g, '');
            if (!cleaned || cleaned === '.' || cleaned === '-') return '';
            return cleaned;
        }

        function _contextKeyProfilesNormalized() {
            const seen = new Set();
            const out = [];
            const source = Array.isArray(_contextKeyProfiles) && _contextKeyProfiles.length ? _contextKeyProfiles : _defaultContextKeyProfiles;
            source.forEach(p => {
                const key = _normalizeContextKey(p && p.key ? p.key : '');
                if (!key || seen.has(key)) return;
                seen.add(key);
                out.push({
                    key,
                    label: String((p && p.label) || key),
                    description: String((p && p.description) || '')
                });
            });
            return out;
        }

        function _contextKeyDatalistOptionsHtml(extraValue = '') {
            const options = _contextKeyProfilesNormalized();
            const extra = _normalizeContextKey(extraValue);
            if (extra && !options.some(o => o.key === extra)) {
                options.push({
                    key: extra,
                    label: extra,
                    description: ''
                });
            }
            return options.map(o => {
                const label = o.description ? (o.label + ' — ' + o.description) : o.label;
                return '<option value="' + escapeHtml(o.key) + '" label="' + escapeHtml(label) + '"></option>';
            }).join('');
        }

        function _renderModalContextKeyDatalist(extraValue = '') {
            const el = document.getElementById('crContextKeyList');
            if (!el) return;
            el.innerHTML = _contextKeyDatalistOptionsHtml(extraValue);
        }

        async function _loadContextKeyCatalog(force = false) {
            if (_contextKeyCatalogLoaded && !force) return _contextKeyProfiles;
            try {
                const data = await call('getContextKeyCatalog', {});
                const profiles = Array.isArray(data && data.profiles) ? data.profiles : [];
                if (profiles.length) {
                    _contextKeyProfiles = profiles;
                }
                _contextKeyCatalogLoaded = true;
            } catch (e) {
                _contextKeyProfiles = _defaultContextKeyProfiles.slice();
            }
            _renderModalContextKeyDatalist();
            return _contextKeyProfiles;
        }

        function _getCheckContextKey(jKey) {
            const state = _srcAccordionState[jKey] || (_srcAccordionState[jKey] = {});
            const safeId = _safeId(jKey);
            const input = document.getElementById('check-context-' + safeId);
            const preferred = input ? input.value : (state.checkContext || state.checkRun?.context_key || '');
            const normalized = _normalizeContextKey(preferred);
            state.checkContext = normalized;
            if (input) input.value = normalized;
            return normalized;
        }

        function _getSessionVerifiedSources(jKey) {
            _srcAccordionState[jKey] = _srcAccordionState[jKey] || {};
            _srcAccordionState[jKey].sessionVerifiedSources = _srcAccordionState[jKey].sessionVerifiedSources || {};
            return _srcAccordionState[jKey].sessionVerifiedSources;
        }

        function _getSessionVerifiedSourceModes(jKey) {
            _srcAccordionState[jKey] = _srcAccordionState[jKey] || {};
            _srcAccordionState[jKey].sessionVerifiedSourceModes = _srcAccordionState[jKey].sessionVerifiedSourceModes || {};
            return _srcAccordionState[jKey].sessionVerifiedSourceModes;
        }

        function _markSessionVerifiedSources(jKey, indexes = [], mode = 'manual') {
            const map = _getSessionVerifiedSources(jKey);
            const modeMap = _getSessionVerifiedSourceModes(jKey);
            const verifiedMode = mode === 'ai' ? 'ai' : 'manual';
            indexes.forEach(idx => {
                map[String(idx)] = true;
                modeMap[String(idx)] = verifiedMode;
            });
        }

        function _sessionVerifiedSourceMode(jKey, index) {
            const modeMap = _getSessionVerifiedSourceModes(jKey);
            return String(modeMap[String(index)] || '').trim();
        }

        function _clearSessionVerifiedSource(jKey, index) {
            const map = _getSessionVerifiedSources(jKey);
            const modeMap = _getSessionVerifiedSourceModes(jKey);
            delete map[String(index)];
            delete modeMap[String(index)];
        }

        function _isRecordSettledForSession(record) {
            if (!record || !record.decision) return false;
            if (!['accepted', 'accepted_with_edits', 'rejected'].includes(String(record.decision))) return false;
            const reviewedAt = String(record.reviewed_at || '').trim();
            const checkedAt = String(record.checked_at || '').trim();
            if (!reviewedAt) return false;
            if (!checkedAt) return true;
            const reviewedTs = Date.parse(reviewedAt);
            const checkedTs = Date.parse(checkedAt);
            if (Number.isNaN(reviewedTs) || Number.isNaN(checkedTs)) return true;
            return reviewedTs >= checkedTs;
        }

        function _setCheckReviewActionState(record) {
            const settled = _isRecordSettledForSession(record);
            const accepted = record && ['accepted', 'accepted_with_edits'].includes(String(record.decision || ''));
            const acceptedLabel = document.getElementById('crAcceptedLabel');
            const acceptedText = document.getElementById('crAcceptedText');
            const btnDefer = document.getElementById('btnCRDefer');
            const btnReject = document.getElementById('btnCRReject');
            const btnAccept = document.getElementById('btnCRAccept');
            const btnAcceptEdits = document.getElementById('btnCRAcceptEdits');
            const defaultTitles = {
                btnCRDefer: 'Leave this suggestion pending for later review. Use this when you need more research or want to revisit the recommendation later.',
                btnCRReject: 'Reject this suggested update and record that the recommendation should not be applied in its current form.',
                btnCRAccept: 'Accept the suggested update exactly as recommended and mark the record as settled for this review cycle.',
                btnCRAcceptEdits: 'Accept this suggestion with operator edits. Use this when the recommendation is directionally correct but needs wording changes before approval.'
            };

            if (acceptedLabel) {
                acceptedLabel.innerHTML = accepted ?
                    '<span class="text-success mr-2" style="font-size:1.35em;font-weight:700;vertical-align:-1px">✓</span><strong>Accepted Text</strong>' :
                    '<strong>Accepted Text</strong>';
            }

            if (acceptedText) {
                acceptedText.readOnly = !!settled;
            }

            [btnDefer, btnReject, btnAccept, btnAcceptEdits].forEach(btn => {
                if (!btn) return;
                btn.disabled = !!settled;
                btn.title = settled ? 'This review result is already settled for the current session because no newer verification has changed it.' : (defaultTitles[btn.id] || '');
            });
        }

        function _srcAddNew(jKey) {
            const safeId = _safeId(jKey);
            const f = document.getElementById('src-new-' + safeId);
            if (f) {
                f.style.display = 'block';
                document.getElementById('src-new-' + safeId + '-citation').focus();
            }
        }

        function _srcCancelNew(jKey) {
            const safeId = _safeId(jKey);
            const f = document.getElementById('src-new-' + safeId);
            if (f) {
                f.style.display = 'none';
                ['citation', 'url', 'notes'].forEach(field => {
                    const el = document.getElementById('src-new-' + safeId + '-' + field);
                    if (el) el.value = '';
                });
            }
        }

        async function _srcSaveNew(jKey) {
            const safeId = _safeId(jKey);
            const citation = (document.getElementById('src-new-' + safeId + '-citation').value || '').trim();
            if (!citation) {
                alert('Citation is required.');
                return;
            }
            const state = _srcAccordionState[jKey];
            state.sources.push({
                citation,
                url: (document.getElementById('src-new-' + safeId + '-url').value || '').trim(),
                notes: (document.getElementById('src-new-' + safeId + '-notes').value || '').trim(),
                last_verified: '',
                last_change_check: '',
                last_verified_method: ''
            });
            await _srcPersist(jKey);
        }

        function _openAcceptedSourceReview(jKey, index) {
            const state = _srcAccordionState[jKey];
            const s = state && Array.isArray(state.sources) ? state.sources[index] : null;
            if (!s) return false;
            const topicKeys = Array.isArray(s.topic_keys) ? s.topic_keys.filter(Boolean) : [];
            _activeSourceDiscoveryProposal = {
                mode: 'accepted',
                jurisdiction: jKey,
                layer: document.getElementById('sourcesLayer')?.value === 'author' ? 'author' : 'system',
                sourceIndex: index,
                topicKeys,
                topicDiscovery: (s.topic_discovery && typeof s.topic_discovery === 'object') ? s.topic_discovery : {},
                citation: String(s.citation || ''),
                url: String(s.url || ''),
                notes: String(s.notes || ''),
                // Record-level fallback only — used when a topic has no entry in
                // topicDiscovery (sources saved before that per-topic tracking existed).
                confidence: s.discovery_confidence !== undefined && s.discovery_confidence !== '' ? Number(s.discovery_confidence) : null,
                admissionStatus: String(s.admission_status || ''),
                discoveredAt: String(s.discovered_at || ''),
            };
            _sourceDiscoveryActiveRowKey = '';
            document.getElementById('sourcesWrap').style.display = 'none';
            _renderSourceDiscoveryReviewPanel(_activeSourceDiscoveryProposal);
            return false;
        }

        // Closes the shared review panel. Proposal-mode review is opened from the discovery
        // results table (a different tab pane), so closing it switches back there; accepted-
        // mode review is opened from right here in the Sources tab, so closing it should NOT
        // change tabs — it should just re-show the accordion underneath.
        function _returnFromSourceReview() {
            const proposal = _activeSourceDiscoveryProposal;
            if (proposal && proposal.mode === 'accepted') {
                document.getElementById('sourceDiscoveryReviewPanel').style.display = 'none';
                document.getElementById('sourcesWrap').style.display = '';
                return false;
            }
            return _returnToSourceDiscoveryResults();
        }

        async function _rejectAcceptedSourceTopic() {
            const proposal = _activeSourceDiscoveryProposal;
            if (!proposal || proposal.mode !== 'accepted') return false;
            const select = document.getElementById('sourceDiscoveryReviewTopicSelect');
            const targetTopic = select ? select.value : (proposal.topicKeys || [])[0];
            if (!targetTopic) return false;
            if (!confirm('Unlink topic "' + targetTopic + '" from this source?\nThe source stays registered for any other topics it covers.')) return false;
            const state = _srcAccordionState[proposal.jurisdiction];
            const source = state && Array.isArray(state.sources) ? state.sources[proposal.sourceIndex] : null;
            if (!source) return false;
            const remaining = (Array.isArray(source.topic_keys) ? source.topic_keys : []).filter(t => t !== targetTopic);
            if (remaining.length === 0) {
                // No topics left on this record — remove it entirely rather than leave an orphan.
                state.sources.splice(proposal.sourceIndex, 1);
            } else {
                source.topic_keys = remaining;
                if (source.topic_discovery && typeof source.topic_discovery === 'object') {
                    delete source.topic_discovery[targetTopic];
                }
            }
            await _srcPersist(proposal.jurisdiction);
            _returnFromSourceReview();
            return false;
        }

        async function _rejectAcceptedSourceWhole() {
            const proposal = _activeSourceDiscoveryProposal;
            if (!proposal || proposal.mode !== 'accepted') return false;
            if (!confirm('Reject this entire source?\nIt stays on file but is treated as not in effect; you can restore it later.')) return false;
            const state = _srcAccordionState[proposal.jurisdiction];
            const source = state && Array.isArray(state.sources) ? state.sources[proposal.sourceIndex] : null;
            if (!source) return false;
            source.admission_status = 'rejected';
            await _srcPersist(proposal.jurisdiction);
            _returnFromSourceReview();
            return false;
        }

        async function _restoreAcceptedSource() {
            const proposal = _activeSourceDiscoveryProposal;
            if (!proposal || proposal.mode !== 'accepted') return false;
            const state = _srcAccordionState[proposal.jurisdiction];
            const source = state && Array.isArray(state.sources) ? state.sources[proposal.sourceIndex] : null;
            if (!source) return false;
            source.admission_status = 'admitted';
            await _srcPersist(proposal.jurisdiction);
            _returnFromSourceReview();
            return false;
        }

        // Same one-click restore as _restoreAcceptedSource(), reachable from the "Check saved
        // sources for problems" panel directly instead of requiring the operator to already
        // know that opening Review on that specific source card reveals a Restore button.
        async function _srcRestoreRejected(jKey, index) {
            const state = _srcAccordionState[jKey];
            const source = state && Array.isArray(state.sources) ? state.sources[index] : null;
            if (!source) return;
            source.admission_status = 'admitted';
            await _srcPersist(jKey);
        }

        async function _saveAcceptedSourceReview() {
            const proposal = _activeSourceDiscoveryProposal;
            if (!proposal || proposal.mode !== 'accepted') return false;
            const citation = String(document.getElementById('sourceDiscoveryReviewCitation')?.value || '').trim();
            if (!citation) {
                alert('A source citation is required.');
                return false;
            }
            const state = _srcAccordionState[proposal.jurisdiction];
            const prior = state && Array.isArray(state.sources) ? state.sources[proposal.sourceIndex] : null;
            if (!prior) return false;
            const updatedUrl = String(document.getElementById('sourceDiscoveryReviewUrl')?.value || '').trim();
            const updatedNotes = String(document.getElementById('sourceDiscoveryReviewNotes')?.value || '').trim();
            const sourceChanged =
                String(prior.citation || '').trim() !== citation ||
                String(prior.url || '').trim() !== updatedUrl ||
                String(prior.notes || '').trim() !== updatedNotes;
            state.sources[proposal.sourceIndex] = Object.assign({}, prior, {
                citation,
                url: updatedUrl,
                notes: updatedNotes,
                last_verified: sourceChanged ? '' : (prior.last_verified || ''),
                last_change_check: sourceChanged ? '' : (prior.last_change_check || ''),
            });
            _clearSessionVerifiedSource(proposal.jurisdiction, proposal.sourceIndex);
            await _srcPersist(proposal.jurisdiction);
            _returnFromSourceReview();
            return false;
        }

        async function _srcDelete(jKey, i) {
            const state = _srcAccordionState[jKey];
            const s = state.sources[i];
            if (!confirm('Delete source "' + (s.citation || '(unnamed)') + '"?\nThis cannot be undone.')) return;
            state.sources.splice(i, 1);
            state.sessionVerifiedSources = {};
            state.sessionVerifiedSourceModes = {};
            await _srcPersist(jKey);
        }

        function _srcStartEdit(jKey, i) {
            const formId = 'src-' + _safeId(jKey) + '-' + i;
            document.getElementById(formId + '-view').style.display = 'none';
            document.getElementById(formId + '-edit').style.display = 'block';
            document.getElementById(formId + '-citation').focus();
        }

        function _srcCancelEdit(jKey, i) {
            const formId = 'src-' + _safeId(jKey) + '-' + i;
            document.getElementById(formId + '-edit').style.display = 'none';
            document.getElementById(formId + '-view').style.display = 'block';
        }

        async function _srcSaveEdit(jKey, i) {
            const formId = 'src-' + _safeId(jKey) + '-' + i;
            const citation = (document.getElementById(formId + '-citation').value || '').trim();
            if (!citation) {
                alert('Citation is required.');
                return;
            }
            const state = _srcAccordionState[jKey];
            const prior = Object.assign({}, state.sources[i] || {});
            const updatedUrl = (document.getElementById(formId + '-url').value || '').trim();
            const updatedNotes = (document.getElementById(formId + '-notes').value || '').trim();
            const sourceChanged =
                String(prior.citation || '').trim() !== citation ||
                String(prior.url || '').trim() !== updatedUrl ||
                String(prior.notes || '').trim() !== updatedNotes;
            state.sources[i] = Object.assign({}, state.sources[i], {
                citation,
                url: updatedUrl,
                notes: updatedNotes,
                // Source edits invalidate prior verification stamps and should
                // re-enable verify/review actions immediately.
                last_verified: sourceChanged ? '' : (state.sources[i].last_verified || ''),
                last_change_check: sourceChanged ? '' : (state.sources[i].last_change_check || ''),
            });
            _clearSessionVerifiedSource(jKey, i);
            await _srcPersist(jKey);
        }

        // -- bulk source selection --------------------------------------------------
        function _srcSelectedIndexes(jKey) {
            const safeId = _safeId(jKey);
            return Array.from(document.querySelectorAll('.src-select-' + safeId))
                .filter(cb => cb.checked)
                .map(cb => parseInt(cb.value, 10))
                .filter(n => Number.isInteger(n));
        }

        function _srcUpdateBulkState(jKey) {
            const safeId = _safeId(jKey);
            const count = _srcSelectedIndexes(jKey).length;
            const btn = document.getElementById('src-delete-selected-' + safeId);
            if (btn) {
                btn.disabled = count === 0;
                btn.innerHTML = '<i class="fa fa-trash"></i> Delete selected' + (count ? ' (' + count + ')' : '');
            }
        }

        function _srcToggleShowRejected(jKey, show) {
            const state = _srcAccordionState[jKey] || (_srcAccordionState[jKey] = {});
            state.showRejected = !!show;
            _renderJurisdictionBody(jKey);
        }

        function _srcToggleSelectAll(jKey, checked) {
            const safeId = _safeId(jKey);
            document.querySelectorAll('.src-select-' + safeId).forEach(cb => {
                cb.checked = !!checked;
            });
            _srcUpdateBulkState(jKey);
        }

        function _srcSelectFlagged(jKey) {
            const safeId = _safeId(jKey);
            const sources = (_srcAccordionState[jKey] || {}).sources || [];
            document.querySelectorAll('.src-select-' + safeId).forEach(cb => {
                const s = sources[parseInt(cb.value, 10)] || {};
                const st = String(s.link_status || '');
                // Must match the flaggedCount rule above, or this ticks sources the banner did
                // not count - and this selection feeds a permanent Delete.
                cb.checked = !!st && st !== 'ok' && st !== 'no_url' && String(s.admission_status || '') !== 'rejected';
            });
            _srcUpdateBulkState(jKey);
        }

        async function _srcDeleteSelected(jKey) {
            const state = _srcAccordionState[jKey] || {};
            const indexes = _srcSelectedIndexes(jKey);
            if (!indexes.length) return;

            const names = indexes.map(i => '  • ' + ((state.sources[i] || {}).citation || '(unnamed)')).join('\n');
            if (!confirm('Delete ' + indexes.length + ' source' + (indexes.length === 1 ? '' : 's') + '?\n\n' + names + '\n\nThis cannot be undone.')) return;

            // Descending so each splice cannot shift an index still to be removed.
            indexes.sort((a, b) => b - a).forEach(i => state.sources.splice(i, 1));
            state.sessionVerifiedSources = {};
            state.sessionVerifiedSourceModes = {};
            await _srcPersist(jKey);
        }

        // Accepts a detected statutory change from the report itself. Deliberately reuses the
        // manual-verify path rather than a new "clear the flag" action: accepting new statutory
        // wording IS a person saying they have read it, and only a manual mark is allowed to do
        // that - an automated one has read nothing.
        async function _srcAcceptChangedText(jKey, sourceIndex, btn) {
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Accepting…';
            }
            try {
                await call('markSourceVerified', {
                    jurisdiction: jKey,
                    layer: document.getElementById('sourcesLayer').value,
                    source_index: sourceIndex,
                    verification_method: 'manual'
                });
                _markSessionVerifiedSources(jKey, [sourceIndex], 'manual');
                await _loadJurisdictionSources(jKey);
                // Re-runs the free check so the accepted source leaves the list it is sitting in,
                // rather than lingering until the operator thinks to press the button again.
                await _runSourceIntegrityCheck(jKey);
            } catch (e) {
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = '<i class="fa fa-check"></i> Accept new text';
                }
                alert(_friendlyActionError('source_stamp', e.message));
            }
        }

        async function _srcMarkVerified(jKey, i) {
            const layer = document.getElementById('sourcesLayer').value;
            const yBefore = window.scrollY || 0;
            try {
                const marked = await call('markSourceVerified', {
                    jurisdiction: jKey,
                    layer,
                    source_index: i,
                    verification_method: 'manual'
                });
                _markSessionVerifiedSources(jKey, [i], 'manual');
                const state = _srcAccordionState[jKey] || (_srcAccordionState[jKey] = {});
                if (Array.isArray(state.sources) && state.sources[i] && typeof state.sources[i] === 'object') {
                    state.sources[i].last_verified = String(marked && marked.last_verified || state.sources[i].last_verified || '');
                    state.sources[i].last_change_check = String(marked && marked.last_change_check || state.sources[i].last_change_check || '');
                    state.sources[i].last_verified_method = String(marked && marked.last_verified_method || 'manual');
                }
                await _loadJurisdictionSources(jKey);
                window.scrollTo(0, yBefore);
                // last_verified/version changes affect the Review tab's status columns.
                await loadReviewStatus();
            } catch (e) {
                alert(_friendlyActionError('source_stamp', e.message));
            }
        }

        async function _srcPersist(jKey) {
            const layer = document.getElementById('sourcesLayer').value;
            const state = _srcAccordionState[jKey];
            try {
                const updated = await call('saveRulesJson', {
                    jurisdiction: jKey,
                    layer,
                    rules: Object.assign({}, state.rules, {
                        sources: state.sources
                    })
                });
                state.rules = updated.rules;
                state.sources = Array.isArray(updated.rules.sources) ? updated.rules.sources : state.sources;
                _renderJurisdictionBody(jKey);
                // Source count/readiness/status in the Review tab are stale until refreshed.
                await loadReviewStatus();
            } catch (e) {
                alert(_friendlyActionError('source_save', e.message));
            }
        }

        async function _srcPreviewDuplicateConsolidation(jKey) {
            const layer = document.getElementById('sourcesLayer').value;
            try {
                const plan = await call('previewSourceDuplicateConsolidation', {
                    jurisdiction: jKey,
                    layer
                });
                const state = _srcAccordionState[jKey] || (_srcAccordionState[jKey] = {});
                state.duplicatePlan = plan;
                _renderJurisdictionBody(jKey);
            } catch (e) {
                alert(_friendlyActionError('sources_load', e.message));
            }
        }

        function _srcClearDuplicatePreview(jKey) {
            const state = _srcAccordionState[jKey] || (_srcAccordionState[jKey] = {});
            state.duplicatePlan = null;
            _renderJurisdictionBody(jKey);
        }

        async function _srcApplyDuplicateConsolidation(jKey) {
            const state = _srcAccordionState[jKey] || {};
            const plan = state.duplicatePlan || {};
            const count = Number(plan.records_to_remove || 0);
            if (count === 0) return;
            const groups = Array.isArray(plan.duplicate_groups) ? plan.duplicate_groups : [];
            let detail = '';
            groups.slice(0, 10).forEach(group => {
                const records = Array.isArray(group.records) ? group.records : [];
                const keeper = records.find(r => String(r.role || '') === 'keep');
                const merged = records.filter(r => String(r.role || '') !== 'keep');
                detail += '\n\nKEEP  #' + (Number(keeper?.index ?? 0) + 1) + ': ' + String(keeper?.citation || '(no citation)');
                merged.forEach(r => {
                    detail += '\nMERGE #' + (Number(r.index || 0) + 1) + ': ' + String(r.citation || '(no citation)');
                });
            });
            if (groups.length > 10) detail += '\n\n…and ' + (groups.length - 10) + ' more group(s).';
            if (!confirm('Merge ' + count + ' duplicate source record' + (count === 1 ? '' : 's') + ' for ' + jKey + '?' + detail + '\n\nTopic links and prior citation/note variants are retained on the kept record.')) return;
            try {
                const result = await call('applySourceDuplicateConsolidation', {
                    jurisdiction: jKey,
                    layer: document.getElementById('sourcesLayer').value
                });
                alert('Merged ' + Number(result.records_removed || 0) + ' duplicate source record' + (Number(result.records_removed || 0) === 1 ? '' : 's') + '.');
                state.duplicatePlan = null; // Stale plan would otherwise keep offering an already-completed merge.
                await _loadJurisdictionSources(jKey);
                await loadReviewStatus();
            } catch (e) {
                alert(_friendlyActionError('source_save', e.message));
            }
        }

        function _renderCheckPanelContent(jKey) {
            const safeId = _safeId(jKey);
            const panel = document.getElementById('check-panel-' + safeId);
            if (!panel) return;
            const hostId = String((panel.parentElement && panel.parentElement.id) || '');
            const isSourcesHost = /^src-.*-results$/.test(hostId);
            const state = _srcAccordionState[jKey] || {};
            const run = state.checkRun || null;
            if (!run || !Array.isArray(run.records) || run.records.length === 0) {
                panel.innerHTML = '<div class="text-muted" style="font-size:0.9em">No verification results yet.</div>';
                return;
            }

            const filterVal = state.checkFilter || '';
            const stageFilter = (state.checkStageFilter === 'evidence' || state.checkStageFilter === 'synthesis') ? state.checkStageFilter : 'all';
            const displayMode = (state.checkDisplayMode === 'source') ? 'source' : 'canonical';
            const panelRecords = Array.isArray(state.checkPanelRecords) ? state.checkPanelRecords : run.records;
            const stageFilteredPanelRecords = stageFilter === 'all' ? panelRecords : panelRecords.filter(r => String(r && r.record_stage || 'synthesis') === stageFilter);
            const synthesisRecordsAll = stageFilteredPanelRecords.filter(r => String(r && r.record_stage || 'synthesis') !== 'evidence');
            const evidenceRecordsAll = stageFilteredPanelRecords.filter(r => String(r && r.record_stage || 'synthesis') === 'evidence');
            const activeSourceIndex = Number.isInteger(state.activeSourcePanel) ? state.activeSourcePanel : null;
            const canFilterBySource = panelRecords.some(r => Number.isInteger(r && r.source_index));
            const filteredRecords = (activeSourceIndex !== null && canFilterBySource) ?
                synthesisRecordsAll.filter(r => Number.isInteger(r && r.source_index) && r.source_index === activeSourceIndex) :
                synthesisRecordsAll;
            const filteredEvidenceRecords = (activeSourceIndex !== null && canFilterBySource) ?
                evidenceRecordsAll.filter(r => Number.isInteger(r && r.source_index) && r.source_index === activeSourceIndex) :
                evidenceRecordsAll;
            const relevantEvidenceCount = filteredEvidenceRecords.filter(r => !!(r?.source_evidence?.is_relevant)).length;

            const groupKeyForRecord = r => {
                const topic = String(r?.entity?.topic_key || '').trim() || '(unknown topic)';
                const contextKey = _normalizeContextKey(String(r?.context_key || ''));
                return topic + '|ctx:' + contextKey;
            };

            const decisionRank = decision => {
                const d = String(decision || '').trim();
                if (d === 'accepted_with_edits') return 4;
                if (d === 'accepted') return 3;
                if (d === 'deferred') return 2;
                if (d === 'rejected') return 1;
                return 0;
            };

            const canonicalRecordSort = (a, b) => {
                const rankDiff = decisionRank(b?.decision) - decisionRank(a?.decision);
                if (rankDiff !== 0) return rankDiff;

                const confDiff = Number(b?.confidence || 0) - Number(a?.confidence || 0);
                if (confDiff !== 0) return confDiff;

                const bTs = Math.max(Date.parse(String(b?.reviewed_at || '')) || 0, Date.parse(String(b?.checked_at || '')) || 0);
                const aTs = Math.max(Date.parse(String(a?.reviewed_at || '')) || 0, Date.parse(String(a?.checked_at || '')) || 0);
                if (bTs !== aTs) return bTs - aTs;

                const aSrc = Number.isInteger(a?.source_index) ? a.source_index : Number.MAX_SAFE_INTEGER;
                const bSrc = Number.isInteger(b?.source_index) ? b.source_index : Number.MAX_SAFE_INTEGER;
                if (aSrc !== bSrc) return aSrc - bSrc;

                return String(a?.record_id || '').localeCompare(String(b?.record_id || ''));
            };

            const groups = [];
            const groupMap = new Map();
            for (const r of filteredRecords) {
                const topic = String(r?.entity?.topic_key || '').trim() || '(unknown topic)';
                const contextKey = _normalizeContextKey(String(r?.context_key || ''));
                const key = groupKeyForRecord(r);
                if (!groupMap.has(key)) {
                    const group = {
                        topic,
                        contextKey,
                        key,
                        records: []
                    };
                    groupMap.set(key, group);
                    groups.push(group);
                }
                groupMap.get(key).records.push(r);
            }

            const tableRows = [];
            if (displayMode === 'canonical') {
                for (const g of groups) {
                    const sorted = g.records.slice().sort(canonicalRecordSort);
                    const representative = sorted[0];
                    if (!representative) continue;
                    representative._canonical_source_count = g.records.length;
                    representative._canonical_context_key = g.contextKey;
                    representative._canonical_group_key = g.key;
                    tableRows.push(representative);
                }
            } else {
                tableRows.push(...filteredRecords);
            }

            const records = tableRows.slice(0, 100);
            const decisionStats = {
                deferred: records.filter(r => (r.decision || '') === 'deferred').length,
                accepted: records.filter(r => (r.decision || '') === 'accepted').length,
                accepted_with_edits: records.filter(r => (r.decision || '') === 'accepted_with_edits').length,
                rejected: records.filter(r => (r.decision || '') === 'rejected').length,
            };
            const autoApplicableCount = records.filter(r => {
                const conf = Number(r.confidence || 0);
                const prevLen = String(r.previous_text || '').length;
                const recLen = String(r.recommended_text || '').length;
                const delta = Math.abs(recLen - prevLen);
                const applyDeltaGate = prevLen <= LEGAL_CHECK_AUTO_APPLY_PREV_TEXT_SHORT_THRESHOLD;
                return conf >= LEGAL_CHECK_AUTO_APPLY_MIN_CONFIDENCE_DEFAULT && (!applyDeltaGate || delta <= LEGAL_CHECK_AUTO_APPLY_MAX_CHANGE_CHARS_DEFAULT);
            }).length;

            const grouped = [];
            const groupedMap = new Map();
            for (const r of records) {
                const topic = String(r?.entity?.topic_key || '').trim() || '(unknown topic)';
                const contextKey = _normalizeContextKey(String((r?._canonical_context_key || r?.context_key || '')));
                const key = topic + '|ctx:' + contextKey;
                if (!groupedMap.has(key)) {
                    const group = {
                        topic,
                        contextKey,
                        key,
                        records: []
                    };
                    groupedMap.set(key, group);
                    grouped.push(group);
                }
                groupedMap.get(key).records.push(r);
            }

            const sourceLabelForRecord = (r) => {
                const state = _srcAccordionState[jKey] || {};
                const idx = Number.isInteger(r && r.source_index) ? r.source_index : null;
                if (idx !== null && Array.isArray(state.sources) && state.sources[idx] && state.sources[idx].citation) {
                    return state.sources[idx].citation;
                }
                return idx !== null ? ('Source #' + (idx + 1)) : 'Source';
            };

            const evidenceByTopic = new Map();
            for (const ev of filteredEvidenceRecords) {
                const topic = String(ev?.entity?.topic_key || '').trim() || '(unknown topic)';
                if (!evidenceByTopic.has(topic)) {
                    evidenceByTopic.set(topic, []);
                }
                evidenceByTopic.get(topic).push(ev);
            }

            // Dashboard summary with statistics
            let h = '<div class="border rounded p-2 mb-2" style="background:#f9f9f9;font-size:0.85em">' +
                '<div class="font-weight-bold mb-2">Summary</div>' +
                '<div class="mb-2">' +
                '<strong>Matched category:</strong> ' + escapeHtml(String(run.category || 'n/a')) +
                '</div>' +
                (activeSourceIndex !== null ? '<div class="mb-2"><strong>Source scope:</strong> ' + escapeHtml(String((state.sources && state.sources[activeSourceIndex] && state.sources[activeSourceIndex].citation) ? state.sources[activeSourceIndex].citation : ('Source #' + (activeSourceIndex + 1)))) + '</div>' : '') +
                '<div class="mb-2"><strong>View:</strong> ' + (displayMode === 'canonical' ? 'Canonical (one per topic/context)' : 'Source records (all)') + '</div>' +
                '<div class="d-flex flex-wrap" style="gap:16px">' +
                '<div><strong>Recommendations in view:</strong> ' + (records.length || 0) + '</div>' +
                '<div><strong>Evidence:</strong> ' + filteredEvidenceRecords.length + ' (' + relevantEvidenceCount + ' relevant)</div>' +
                '<div><strong>Current-run synthesis:</strong> ' + synthesisRecordsAll.length + '</div>' +
                '<div><strong>Current-run pending:</strong> <span id="stat-deferred-' + safeId + '">—</span></div>' +
                '<div><strong>Current-run accepted:</strong> <span id="stat-accepted-' + safeId + '">—</span></div>' +
                '<div><strong>Current-run accepted w/ edits:</strong> <span id="stat-edited-' + safeId + '">—</span></div>' +
                '<div><strong>Current-run rejected:</strong> <span id="stat-rejected-' + safeId + '">—</span></div>' +
                '</div>' +
                '</div>';

            // Evidence Review section (collapsible, default collapsed)
            const relevantEvidenceRecords = filteredEvidenceRecords.filter(ev => !!(ev?.source_evidence?.is_relevant));
            const relevantSourcesCount = relevantEvidenceRecords.length;
            // Only evidence records (supplementary, read-only) can ever be capped by the server;
            // synthesis records — the actionable review content — are never truncated. Surface it
            // plainly rather than silently dropping records the operator has no way to notice.
            const evidenceTruncatedNote = run.evidence_truncated ?
                ('<div class="text-warning-readable" style="font-size:0.82em;margin-top:4px"><i class="fa fa-exclamation-triangle"></i> Showing ' +
                    Number(run.evidence_returned || 0) + ' of ' + Number(run.evidence_total || 0) +
                    ' evidence records (server display limit). Synthesis/review records above are never limited.</div>') : '';
            h += '<div class="border rounded p-2 mb-2" style="background:#fff7ec">' +
                '<div style="cursor:pointer;user-select:none" onclick="const evt = document.getElementById(\'evidence-' + safeId + '\'); evt.style.display = evt.style.display === \'none\' ? \'block\' : \'none\'; const caret = event.currentTarget.querySelector(\'i.fa\'); if (caret) caret.classList.toggle(\'fa-caret-right\'); caret.classList.toggle(\'fa-caret-down\');">' +
                '<i class="fa fa-caret-right" style="margin-right:6px"></i><span class="font-weight-bold">Evidence Review</span> <span class="text-muted" style="font-size:0.9em">[' + relevantSourcesCount + ' relevant sources]</span>' +
                '</div>' +
                evidenceTruncatedNote +
                '<div id="evidence-' + safeId + '" style="display:none;margin-top:8px">' +
                '<div class="text-muted" style="font-size:0.82em;margin-bottom:6px">Source relevance records are read-only evidence traces. For each topic, each source was checked for relevance. They are not written back to Adaptive Topic files.</div>';

            if (relevantEvidenceRecords.length === 0) {
                h += '<div class="text-muted" style="font-size:0.85em">No relevant evidence records in this view.</div>';
            } else {
                h += '<div class="table-responsive"><table class="table table-sm table-bordered mb-0" style="font-size:0.84em">' +
                    '<thead class="thead-light"><tr><th>Topic</th><th>Source</th><th style="text-align:center">Relevance</th><th>Checked</th></tr></thead><tbody>';
                for (const ev of relevantEvidenceRecords.slice(0, 200)) {
                    const topic = String(ev?.entity?.topic_key || '(unknown topic)');
                    const citation = String(ev?.source_evidence?.citation || (sourceLabelForRecord(ev) || 'Source'));
                    const score = Number(ev?.source_evidence?.relevance_score || 0);
                    // Backend uses 10 as a fixed sentinel for an explicit topic_keys tag match
                    // (binary, not a scale) - show a checkmark there instead of a fake "10/10".
                    // Any other positive score is a real keyword-overlap count (fuzzy match,
                    // no fixed max), so that number is meaningful and stays as-is.
                    const relevanceCell = score === 10 ?
                        '<span class="text-success" title="Explicitly tagged as relevant to this topic on the source record.">&#10003;</span>' :
                        '<span title="Keyword-overlap match score (no fixed maximum).">' + escapeHtml(String(score)) + '</span>';
                    h += '<tr>' +
                        '<td><code>' + escapeHtml(topic) + '</code></td>' +
                        '<td>' + escapeHtml(citation) + '</td>' +
                        '<td style="text-align:center">' + relevanceCell + '</td>' +
                        '<td>' + fmtDate(ev?.checked_at || '') + '</td>' +
                        '</tr>';
                }
                h += '</tbody></table></div>';
            }
            h += '</div></div>';

            h += '<div class="font-weight-bold mb-1" style="font-size:0.95em">Draft Recommendation Review</div>';
            if (isSourcesHost) {
                h += '<div class="text-muted mb-2" style="font-size:0.85em">Review and approval controls are available in the <strong>Topics</strong> tab.</div>';
            }

            // Filter controls precede the actions that operate on the filtered set.
            h += '<div class="d-flex flex-wrap align-items-center mb-2" style="gap:8px">' +
                '<div class="text-muted" style="font-size:0.85em">Showing ' + records.length + ' result(s)' + (activeSourceIndex !== null && canFilterBySource ? ' for the selected source' : '') + '</div>' +
                '<div class="d-flex align-items-center" style="gap:6px">' +
                '<label class="mb-0" for="check-view-' + safeId + '" style="font-size:0.85em">Rows:</label>' +
                '<select id="check-view-' + safeId + '" class="form-control form-control-sm" style="width:220px" onchange="_setCheckDisplayMode(\'' + jKey + '\', this.value)">' +
                '<option value="canonical"' + (displayMode === 'canonical' ? ' selected' : '') + '>Canonical (1 per topic/context)</option>' +
                '<option value="source"' + (displayMode === 'source' ? ' selected' : '') + '>Source records (all)</option>' +
                '</select>' +
                '<label class="mb-0" for="check-context-' + safeId + '" style="font-size:0.85em">Context:</label>' +
                '<input id="check-context-' + safeId + '" list="check-context-list-' + safeId + '" class="form-control form-control-sm" style="width:180px" value="' + escapeHtml(_normalizeContextKey(String(state.checkContext || run.context_key || ''))) + '" onchange="_setCheckContext(\'' + jKey + '\', this.value)" />' +
                '<datalist id="check-context-list-' + safeId + '">' + _contextKeyDatalistOptionsHtml(String(state.checkContext || run.context_key || '')) + '</datalist>' +
                '<label class="mb-0" for="check-filter-' + safeId + '" style="font-size:0.85em">Decision:</label>' +
                '<select id="check-filter-' + safeId + '" class="form-control form-control-sm" style="width:160px" onchange="_setCheckFilter(\'' + jKey + '\', this.value)">' +
                '<option value=""' + (filterVal === '' ? ' selected' : '') + '>All</option>' +
                '<option value="deferred"' + (filterVal === 'deferred' ? ' selected' : '') + '>Pending</option>' +
                '<option value="accepted"' + (filterVal === 'accepted' ? ' selected' : '') + '>Accepted</option>' +
                '<option value="accepted_with_edits"' + (filterVal === 'accepted_with_edits' ? ' selected' : '') + '>Accepted w/ edits</option>' +
                '<option value="rejected"' + (filterVal === 'rejected' ? ' selected' : '') + '>Rejected</option>' +
                '</select>' +
                '<label class="mb-0" for="check-stage-' + safeId + '" style="font-size:0.85em">Stage:</label>' +
                '<select id="check-stage-' + safeId + '" class="form-control form-control-sm" style="width:160px" onchange="_setCheckStageFilter(\'' + jKey + '\', this.value)">' +
                '<option value="all"' + (stageFilter === 'all' ? ' selected' : '') + '>All stages</option>' +
                '<option value="evidence"' + (stageFilter === 'evidence' ? ' selected' : '') + '>Evidence only</option>' +
                '<option value="synthesis"' + (stageFilter === 'synthesis' ? ' selected' : '') + '>Synthesis only</option>' +
                '</select>' +
                '</div>' +
                '</div>';

            if (!isSourcesHost) {
                // Auto-apply rules panel, with the count it drives shown alongside its thresholds.
                h += '<div class="border rounded p-2 mb-2" style="background:#f0f8ff">' +
                    '<div class="font-weight-bold mb-1">Auto-apply Rules</div>' +
                    '<div class="d-flex flex-wrap align-items-center" style="gap:12px;font-size:0.9em">' +
                    '<div>' +
                    '<label>Min confidence: <input type="number" id="auto-conf-' + safeId + '" class="form-control-sm" style="width:80px" min="0" max="1" step="0.05" value="' + escapeHtml(String(LEGAL_CHECK_AUTO_APPLY_MIN_CONFIDENCE_DEFAULT)) + '" /></label>' +
                    '</div>' +
                    '<div>' +
                    '<label>Max change size: <input type="number" id="auto-delta-' + safeId + '" class="form-control-sm" style="width:100px" min="0" max="' + escapeHtml(String(LEGAL_CHECK_AUTO_APPLY_MAX_CHANGE_CHARS_LIMIT)) + '" step="50" value="' + escapeHtml(String(LEGAL_CHECK_AUTO_APPLY_MAX_CHANGE_CHARS_DEFAULT)) + '" /> chars</label>' +
                    '</div>' +
                    '<button class="btn btn-sm btn-primary" title="Automatically mark matching pending records as accepted using the confidence and max-change-size thresholds shown above." onclick="_autoApplyMatching(\'' + jKey + '\', \'' + safeId + '\')">Auto-apply matching records</button>' +
                    '</div>' +
                    '<div style="margin-top:6px;border-top:1px solid #ddd;padding-top:6px;font-size:0.9em">' +
                    '<strong>Auto-applicable (conf ≥ ' + escapeHtml(String(LEGAL_CHECK_AUTO_APPLY_MIN_CONFIDENCE_DEFAULT)) + '; if previous text ≤ ' + escapeHtml(String(LEGAL_CHECK_AUTO_APPLY_PREV_TEXT_SHORT_THRESHOLD)) + ' chars, delta ≤ ' + escapeHtml(String(LEGAL_CHECK_AUTO_APPLY_MAX_CHANGE_CHARS_DEFAULT)) + '):</strong> <span id="stat-auto-' + safeId + '">Loading…</span>' +
                    '</div>' +
                    '</div>';
            }

            if (!isSourcesHost) {
                // Bulk action buttons
                const showBulkActions = records.length > 1;
                h += '<div id="bulk-actions-' + safeId + '" class="d-flex flex-wrap mb-2" style="gap:6px;' + (showBulkActions ? '' : 'display:none;') + '">' +
                    '<label style="font-size:0.85em;margin-right:12px"><input type="checkbox" id="check-select-all-' + safeId + '" onchange="_toggleSelectAll(\'' + jKey + '\')" /> Select all in view</label>' +
                    '<button class="btn btn-sm btn-outline-secondary check-bulk-btn" data-safeid="' + safeId + '" disabled onclick="_bulkUpdateDecision(\'' + jKey + '\', \'deferred\')">Return Selected to Pending</button>' +
                    '<button class="btn btn-sm btn-outline-danger check-bulk-btn" data-safeid="' + safeId + '" disabled onclick="_bulkUpdateDecision(\'' + jKey + '\', \'rejected\')">Reject Selected</button>' +
                    '<button class="btn btn-sm btn-outline-success check-bulk-btn" data-safeid="' + safeId + '" disabled onclick="_bulkUpdateDecision(\'' + jKey + '\', \'accepted\')">Accept Selected</button>' +
                    '<button class="btn btn-sm btn-outline-danger check-bulk-btn ml-auto" data-safeid="' + safeId + '" disabled onclick="_bulkDiscardCheckRecords(\'' + jKey + '\')" title="Completely remove selected draft recommendations from the review panel.">Discard Selected Drafts</button>' +
                    '</div>';
            }

            h += '<div class="table-responsive"><table class="table table-sm table-bordered mb-0" style="font-size:0.88em">' +
                '<thead class="thead-light"><tr>' +
                '<th style="width:1%"></th><th>Topic / Source</th><th>Recommendation</th><th>Decision</th><th>Confidence</th><th>Checked</th><th>Action</th>' +
                '</tr></thead><tbody>';
            for (const group of grouped) {
                const topic = group.topic;
                const contextSuffix = group.contextKey ? (' · context: ' + group.contextKey) : '';
                const sourceCount = group.records.reduce((sum, r) => sum + Number(r?._canonical_source_count || 1), 0);
                const topicAuthorityHtml = _authorityBadgeHtml(_topicSourceConfirmed(jKey, topic), true);
                const headerDetail = (displayMode === 'canonical') ?
                    ('1 canonical row from ' + sourceCount + ' source record' + (sourceCount === 1 ? '' : 's')) :
                    (group.records.length + ' review record' + (group.records.length === 1 ? '' : 's'));
                if (displayMode === 'source') {
                    h += '<tr class="table-active">' +
                        '<td colspan="7" style="font-weight:700;font-size:1.04em;color:#111;">' +
                        '<span>' + escapeHtml(topic) + '</span>' +
                        '<span class="ml-2 text-muted" style="font-weight:500;font-size:0.96em;">' + escapeHtml(contextSuffix) + '</span>' +
                        '<span class="ml-2 text-muted" style="font-weight:500;font-size:0.96em;">(' + escapeHtml(headerDetail) + ')</span>' +
                        '</td></tr>';
                }

                group.records.forEach((r, idx) => {
                    const dec = r.decision || '';
                    const isAcceptedDecision = dec === 'accepted' || dec === 'accepted_with_edits';
                    const isActivatedDecision = !!r.auto_applied && isAcceptedDecision;
                    const decLabel = dec === 'deferred' ? 'Pending' :
                        dec === 'accepted' ? (isActivatedDecision ? 'Activated' : 'Accepted') :
                        dec === 'accepted_with_edits' ? (isActivatedDecision ? 'Activated with edits' : 'Accepted with edits') :
                        dec === 'rejected' ? 'Rejected' :
                        dec.replace(/_/g, ' ');
                    const stage = String(r.record_stage || 'synthesis');
                    const isEvidence = stage === 'evidence';
                    const changed = (r.previous_text || '') !== (r.recommended_text || '');
                    const showDecisionCheck = changed && isAcceptedDecision;
                    const decisionDisplay = (showDecisionCheck ? '<span class="text-success mr-1" title="Text changed">✓</span>' : '') + escapeHtml(decLabel);
                    const changeBadge = changed ?
                        (isActivatedDecision ? '<span class="badge badge-success border">Activated</span>' :
                            (isAcceptedDecision ? '<span class="badge badge-light border">Accepted</span>' :
                                (dec === 'rejected' ? '<span class="badge badge-light border text-muted">Rejected</span>' : '<span class="badge badge-warning">Change recommended</span>'))) :
                        '<span class="badge badge-secondary">Unchanged</span>';
                    const recordId = r.record_id || '';
                    const sourceLabel = sourceLabelForRecord(r);
                    const contextKey = String(r.context_key || '');
                    const contextLabel = contextKey ? (' · context: ' + contextKey) : '';
                    const stageLabel = isEvidence ? ' · stage: evidence' : ' · stage: synthesis';
                    const canonicalSourceCount = Number(r._canonical_source_count || 0);
                    const sourceMeta = (displayMode === 'canonical' && canonicalSourceCount > 1) ? (' · representing ' + canonicalSourceCount + ' sources') : '';
                    const topicLabel = '<strong>' + escapeHtml(topic) + '</strong>' + (topicAuthorityHtml ? ' ' + topicAuthorityHtml : '');
                    h += '<tr data-record-id="' + escapeHtml(recordId) + '">' +
                        '<td>' + (isSourcesHost ? '' : '<input type="checkbox" class="check-row-cb" data-record-id="' + escapeHtml(recordId) + '" />') + '</td>' +
                        '<td><div>' + topicLabel + '</div>' +
                        '<div class="text-muted" style="font-size:0.85em">' + escapeHtml(sourceLabel + contextLabel + stageLabel + sourceMeta) + '</div></td>' +
                        '<td>' + changeBadge + '</td>' +
                        '<td>' + decisionDisplay + '</td>' +
                        '<td>' + escapeHtml(String(r.confidence ?? '')) + '</td>' +
                        '<td>' + fmtDate(r.checked_at || '') + '</td>' +
                        '<td>';
                    if (isEvidence) {
                        h += '<span class="text-muted" style="font-size:0.85em">Read-only evidence</span>';
                    } else if (isSourcesHost) {
                        h += '<span class="text-muted" style="font-size:0.85em">Review in Topics tab</span>';
                    } else {
                        h += '<button class="btn btn-sm btn-outline-primary mr-1" title="Open the full review dialog for this topic to compare previous vs recommended text, adjust accepted text, and set decision notes." ' +
                            'onclick="_openCheckReview(\'' + jKey + '\',\'' + recordId + '\')">Review</button>';
                    }
                    if (!isEvidence && !isSourcesHost) {
                        if (dec === 'deferred') {
                            h += '<button class="btn btn-sm btn-outline-secondary mr-1" title="Dismiss this recommendation without applying changes (marks decision as rejected)." ' +
                                'onclick="_dismissCheckRecord(\'' + jKey + '\',\'' + recordId + '\')">Dismiss</button>';
                        } else {
                            h += '<button class="btn btn-sm btn-outline-secondary mr-1" title="Cancel review decision and return record to pending status." ' +
                                'onclick="_setCheckDecision(\'' + jKey + '\',\'' + recordId + '\',\'deferred\')">Cancel Review</button>';
                        }
                        h += '<button class="btn btn-sm btn-outline-danger" title="Discard this generated draft recommendation completely so it is removed from the review panel." ' +
                            'onclick="_discardCheckRecord(\'' + jKey + '\',\'' + recordId + '\')">Discard Draft</button>';
                    }
                    h += '</td></tr>';
                });
            }
            h += '</tbody></table></div>';

            // Terminal, least-reversible action: placed after the review work it commits.
            // Enabled only when at least one non-evidence record in the FULL run (not just the
            // paginated/filtered view) has an accepted decision ready to write to disk. The
            // decision field is never cleared once applied, so already-applied records must be
            // excluded via auto_applied (set server-side by applyAcceptedDecisions) or the
            // button would stay enabled forever after the first activation.
            if (!isSourcesHost) {
                const hasApprovedLanguage = run.records.some(r => {
                    const stage = String(r && r.record_stage || 'synthesis');
                    const dec = String(r && r.decision || '');
                    return stage !== 'evidence' && !r?.auto_applied && (dec === 'accepted' || dec === 'accepted_with_edits');
                });
                const applyBtnTitle = hasApprovedLanguage ?
                    'Write accepted text back to canonical Adaptive Topic files, bump the package version, and mark applied records in this check run.' :
                    'No approved (accepted) language is ready to activate yet.';
                h += '<div class="border rounded p-2 mt-2 d-flex align-items-center justify-content-end flex-wrap" style="background:#f9f9f9;gap:12px">' +
                    '<span id="synthesis-status-' + safeId + '" style="font-size:0.82em;text-align:right"></span>' +
                    '<button class="btn btn-sm btn-primary" id="btn-apply-' + safeId + '" title="' + escapeHtml(applyBtnTitle) + '"' +
                    (hasApprovedLanguage ? '' : ' disabled') +
                    ' onclick="_applyAcceptedDecisions(\'' + jKey + '\')">' +
                    '<i class="fa fa-check-double"></i> Activate Approved Language</button>' +
                    '</div>';
            }

            panel.innerHTML = h;

            document.getElementById('stat-deferred-' + safeId).textContent = decisionStats.deferred;
            document.getElementById('stat-accepted-' + safeId).textContent = decisionStats.accepted;
            document.getElementById('stat-edited-' + safeId).textContent = decisionStats.accepted_with_edits;
            document.getElementById('stat-rejected-' + safeId).textContent = decisionStats.rejected;
            const autoStat = document.getElementById('stat-auto-' + safeId);
            if (autoStat) autoStat.textContent = autoApplicableCount + ' record(s)';

            // Wire up select-all checkbox
            const selectAllCb = document.getElementById('check-select-all-' + safeId);
            if (selectAllCb) {
                selectAllCb.addEventListener('change', function() {
                    const checks = panel.querySelectorAll('.check-row-cb');
                    checks.forEach(cb => cb.checked = selectAllCb.checked);
                    _updateCheckBulkActionState(safeId);
                });
            }

            // Wire up individual checkboxes to update select-all state
            panel.querySelectorAll('.check-row-cb').forEach(cb => {
                cb.addEventListener('change', function() {
                    const all = panel.querySelectorAll('.check-row-cb').length;
                    const checked = panel.querySelectorAll('.check-row-cb:checked').length;
                    if (selectAllCb) {
                        selectAllCb.checked = (all > 0 && checked === all);
                        selectAllCb.indeterminate = (checked > 0 && checked < all);
                    }
                    _updateCheckBulkActionState(safeId);
                });
            });

            _updateCheckBulkActionState(safeId);
        }

        function _updateCheckBulkActionState(safeId) {
            const panel = document.getElementById('check-panel-' + safeId);
            if (!panel) return;
            const checked = panel.querySelectorAll('.check-row-cb:checked').length;
            panel.querySelectorAll('.check-bulk-btn[data-safeid="' + safeId + '"]').forEach(btn => {
                btn.disabled = checked === 0;
            });
        }

        function _toggleSelectAll(jKey) {
            // This is wired via the HTML event handler
        }

        async function _setCheckDecision(jKey, recordId, decision) {
            const layer = document.getElementById('sourcesLayer').value;
            try {
                await call('updateCheckResultDecision', {
                    jurisdiction: jKey,
                    layer,
                    record_id: recordId,
                    decision: decision
                });
                await _loadCheckResults(jKey, true);
            } catch (e) {
                alert(_friendlyActionError('check_review', e.message));
            }
        }

        async function _discardCheckRecord(jKey, recordId) {
            const layer = document.getElementById('sourcesLayer').value;
            if (!recordId) return;
            if (!confirm('Discard this draft recommendation? The unwanted AI draft will be removed from the review panel.')) {
                return;
            }
            try {
                await call('discardCheckResult', {
                    jurisdiction: jKey,
                    layer,
                    record_id: recordId
                });
                await _loadCheckResults(jKey, true);
            } catch (e) {
                alert(_friendlyActionError('check_discard', e.message));
            }
        }

        async function _bulkDiscardCheckRecords(jKey) {
            const safeId = _safeId(jKey);
            const panel = document.getElementById('check-panel-' + safeId);
            if (!panel) return;

            const checkboxes = panel.querySelectorAll('.check-row-cb:checked');
            if (checkboxes.length === 0) {
                alert('No records selected.');
                return;
            }

            const recordIds = Array.from(checkboxes).map(cb => cb.getAttribute('data-record-id')).filter(Boolean);
            const layer = document.getElementById('sourcesLayer').value;

            if (!confirm('Discard ' + recordIds.length + ' selected draft recommendation(s)? They will be removed from the review panel.')) {
                return;
            }

            try {
                await call('bulkDiscardCheckResults', {
                    jurisdiction: jKey,
                    layer,
                    record_ids: recordIds
                });
                await _loadCheckResults(jKey, true);
            } catch (e) {
                alert(_friendlyActionError('check_discard', e.message));
            }
        }

        async function _bulkUpdateDecision(jKey, decision) {
            const safeId = _safeId(jKey);
            const panel = document.getElementById('check-panel-' + safeId);
            if (!panel) return;

            const checkboxes = panel.querySelectorAll('.check-row-cb:checked');
            if (checkboxes.length === 0) {
                alert('No records selected.');
                return;
            }

            const recordIds = Array.from(checkboxes).map(cb => cb.getAttribute('data-record-id')).filter(Boolean);
            const layer = document.getElementById('sourcesLayer').value;

            if (!confirm('Apply "' + decision + '" decision to ' + recordIds.length + ' selected record(s)?')) {
                return;
            }

            try {
                await call('bulkUpdateCheckResultDecisions', {
                    jurisdiction: jKey,
                    layer,
                    decision,
                    record_ids: recordIds
                });
                await _loadCheckResults(jKey, true);
            } catch (e) {
                alert(_friendlyActionError('check_review', e.message));
            }
        }

        async function _autoApplyMatching(jKey, safeId) {
            const state = _srcAccordionState[jKey] || {};
            const run = state.checkRun || {};
            const allRecords = run.records || [];

            // Get thresholds from UI
            const confInput = document.getElementById('auto-conf-' + safeId);
            const deltaInput = document.getElementById('auto-delta-' + safeId);
            const minConf = parseFloat(confInput.value) || LEGAL_CHECK_AUTO_APPLY_MIN_CONFIDENCE_DEFAULT;
            const maxDelta = parseInt(deltaInput.value, 10) || LEGAL_CHECK_AUTO_APPLY_MAX_CHANGE_CHARS_DEFAULT;

            // Find eligible records: deferred, meets confidence, change size within limit
            const eligible = [];
            for (const r of allRecords) {
                if (String(r.record_stage || 'synthesis') === 'evidence') continue;
                if ((r.decision || '') !== 'deferred') continue;
                if ((r.confidence || 0) < minConf) continue;

                const prevLen = ((r.previous_text || '') || '').length;
                const recLen = ((r.recommended_text || '') || '').length;
                const delta = Math.abs(recLen - prevLen);
                const applyDeltaGate = prevLen <= LEGAL_CHECK_AUTO_APPLY_PREV_TEXT_SHORT_THRESHOLD;

                if (!applyDeltaGate || delta <= maxDelta) {
                    eligible.push(r.record_id);
                }
            }

            if (eligible.length === 0) {
                alert('No records match the auto-apply criteria (confidence ≥ ' + minConf + '; if previous text ≤ ' + LEGAL_CHECK_AUTO_APPLY_PREV_TEXT_SHORT_THRESHOLD + ' chars, delta ≤ ' + maxDelta + ' chars).');
                return;
            }

            if (!confirm('Auto-apply "accepted" decision to ' + eligible.length + ' matching record(s)?\n\nCriteria:\n- Decision: deferred\n- Confidence ≥ ' + minConf + '\n- If previous text length ≤ ' + LEGAL_CHECK_AUTO_APPLY_PREV_TEXT_SHORT_THRESHOLD + ' chars, change size ≤ ' + maxDelta + ' chars')) {
                return;
            }

            const layer = document.getElementById('sourcesLayer').value;
            try {
                await call('bulkUpdateCheckResultDecisions', {
                    jurisdiction: jKey,
                    layer,
                    decision: 'accepted',
                    record_ids: eligible
                });
                alert('Applied "accepted" decision to ' + eligible.length + ' record(s).');
                await _loadCheckResults(jKey, true);
            } catch (e) {
                alert(_friendlyActionError('check_review', e.message));
            }
        }

        async function _applyAcceptedDecisions(jKey) {
            const layer = document.getElementById('sourcesLayer').value;

            // Dry run first to show preview
            let preview;
            try {
                preview = await call('applyAcceptedDecisions', {
                    jurisdiction: jKey,
                    layer,
                    dry_run: true,
                });
            } catch (e) {
                alert(_friendlyActionError('apply_changes', e.message));
                return;
            }

            if (preview.applied_count === 0) {
                const skippedMsg = preview.skipped_count > 0 ?
                    '\n\n' + preview.skipped_count + ' record(s) skipped: ' +
                    preview.skipped.map(s => s.topic_key + ' — ' + s.reason).join('; ') :
                    '';
                const errorMsg = preview.error_count > 0 ?
                    '\n\n' + preview.error_count + ' record(s) failed: ' +
                    preview.errors.map(e => e.topic_key + ' — ' + e.reason).join('; ') :
                    '';
                alert('No accepted records are ready to apply.' + skippedMsg + errorMsg);
                return;
            }

            // Build confirmation with file list and delta summary
            let msg = 'Apply accepted text to ' + preview.applied_count + ' file(s)?\n\n';
            for (const f of preview.applied) {
                const deltaChars = f.delta >= 0 ? ('+' + f.delta) : String(f.delta);
                const deltaWordsNum = typeof f.delta_words === 'number' ? f.delta_words : null;
                const deltaWords = deltaWordsNum !== null ? (deltaWordsNum >= 0 ? ('+' + deltaWordsNum) : String(deltaWordsNum)) : null;
                const wordInfo = deltaWords !== null ? (deltaWords + ' words, ') : '';
                const ck = String(f.context_key || '');
                msg += '• ' + f.topic_key + ' [' + ck + ']  [' + wordInfo + deltaChars + ' chars]\n';
            }
            if (preview.skipped_count > 0) {
                msg += '\n' + preview.skipped_count + ' record(s) will be skipped (already current or missing text).';
            }
            msg += '\n\nThis will overwrite the canonical Adaptive Topic files on disk and bump the version in rules.json.';

            if (!confirm(msg)) return;

            // Real apply
            let result;
            try {
                result = await call('applyAcceptedDecisions', {
                    jurisdiction: jKey,
                    layer,
                    dry_run: false,
                });
            } catch (e) {
                const details = String(e && e.message ? e.message : '').trim();
                alert(details ? ('Unable to apply accepted changes to legal content files right now.\n\nDetails: ' + details) : _friendlyActionError('apply_changes', e.message));
                return;
            }

            let summary = result.applied_count + ' file(s) updated.';
            if (result.skipped_count) summary += '  ' + result.skipped_count + ' skipped.';
            if (result.error_count) summary += '  ⚠ ' + result.error_count + ' error(s).';
            if (result.errors && result.errors.length) {
                summary += '\n\nErrors:\n' + result.errors.map(e => e.topic_key + ': ' + e.reason).join('\n');
            }
            if (result.error_count) {
                alert(summary);
            }

            // Reload check results and jurisdiction body to reflect version bump, and refresh
            // the Jurisdiction Adaptive Topics grid so the newly-activated file's content
            // indicator appears without requiring a manual reload of the Topics tab.
            // Keep this separate so a refresh issue does not masquerade as apply failure.
            try {
                await _loadCheckResults(jKey, true);
                await _loadJurisdictionSources(jKey);
                const gridJKey = String(_ecState.jurisdiction || jKey || '').trim();
                if (gridJKey) await ecLoadContentGrid(gridJKey);
            } catch (refreshErr) {
                const details = String(refreshErr && refreshErr.message ? refreshErr.message : '').trim();
                alert('Accepted changes were applied, but the Sources view did not refresh automatically.\n\n' +
                    'Please reopen this jurisdiction in Sources to refresh the UI.' +
                    (details ? ('\n\nDetails: ' + details) : ''));
            }

            // Shown inline next to the (now re-rendered, likely disabled) button instead of an
            // alert() the operator must dismiss — set after reload since re-rendering the panel
            // recreates this span.
            const statusEl = document.getElementById('synthesis-status-' + _safeId(jKey));
            if (statusEl) statusEl.textContent = summary;
        }

        function _findCheckRecord(jKey, recordId) {
            const state = _srcAccordionState[jKey] || {};
            const runRecords = Array.isArray(state.checkRun && state.checkRun.records) ? state.checkRun.records : [];
            return runRecords.find(r => (r.record_id || '') === recordId) || null;
        }

        function _splitLinesToList(text) {
            return String(text || '').split(/\r?\n/).map(s => s.trim()).filter(Boolean);
        }

        // Shared field mapping for topic-guidance parameters across dialogs.
        // This keeps Add Topic/Subtopic and Optional parameters in sync.
        const _topicGuidanceFieldIds = Object.freeze({
            addTopic: Object.freeze({
                purpose: 'newTopicEntryPurpose',
                placement: 'newTopicPlacementMode',
                minWords: 'newTopicMinWords',
                maxWords: 'newTopicMaxWords',
                structure: 'newTopicStructureHint',
                mustInclude: 'newTopicMustInclude',
                mustAvoid: 'newTopicMustAvoid',
                variableFocus: 'newTopicVariableFocus',
            }),
            adaptiveTopic: Object.freeze({
                purpose: 'cepParamPurpose',
                placement: 'cepParamPlacement',
                minWords: 'cepParamMinWords',
                maxWords: 'cepParamMaxWords',
                structure: 'cepParamStructure',
                mustInclude: 'cepParamMustInclude',
                mustAvoid: 'cepParamMustAvoid',
                variableFocus: 'cepParamVariableFocus',
            }),
            adaptiveTopicEffective: Object.freeze({
                purpose: 'cepEffectivePurpose',
                placement: 'cepEffectivePlacement',
                minWords: 'cepEffectiveMinWords',
                maxWords: 'cepEffectiveMaxWords',
                structure: 'cepEffectiveStructure',
                mustInclude: 'cepEffectiveMustInclude',
                mustAvoid: 'cepEffectiveMustAvoid',
                variableFocus: 'cepEffectiveVariableFocus',
            }),
        });

        function _setTopicGuidanceParamsInForm(params, fieldIds) {
            const p = params || {};
            const ids = fieldIds || _topicGuidanceFieldIds.adaptiveTopic;
            const setValue = (id, value) => {
                const el = document.getElementById(id);
                if (!el) return;
                el.value = String(value || '');
            };
            const setLines = (id, value) => {
                const lines = Array.isArray(value) ? value.join('\n') : String(value || '');
                setValue(id, lines);
            };

            setValue(ids.purpose, p.entry_purpose || '');
            setValue(ids.placement, p.placement_mode || '');
            setValue(ids.minWords, p.target_length_words_min || '');
            setValue(ids.maxWords, p.target_length_words_max || '');
            setValue(ids.structure, p.structure_hint || '');
            setLines(ids.mustInclude, p.must_include);
            setLines(ids.mustAvoid, p.must_avoid);
            setLines(ids.variableFocus, p.variable_focus);
        }

        function _getTopicGuidanceParamsFromForm(fieldIds) {
            const ids = fieldIds || _topicGuidanceFieldIds.adaptiveTopic;
            const out = {};
            const getEl = id => document.getElementById(id);
            const getTrimmed = id => {
                const el = getEl(id);
                return el ? String(el.value || '').trim() : '';
            };
            const getNumber = id => {
                const el = getEl(id);
                if (!el) return 0;
                return Number(el.value || 0);
            };

            const purpose = getTrimmed(ids.purpose);
            if (purpose) out.entry_purpose = purpose;

            const placement = getTrimmed(ids.placement);
            if (placement) out.placement_mode = placement;

            const minWords = getNumber(ids.minWords);
            if (minWords > 0) out.target_length_words_min = minWords;

            const maxWords = getNumber(ids.maxWords);
            if (maxWords > 0) out.target_length_words_max = maxWords;

            const structure = getTrimmed(ids.structure);
            if (structure) out.structure_hint = structure;

            const mustInclude = _splitLinesToList(getEl(ids.mustInclude)?.value || '');
            if (mustInclude.length) out.must_include = mustInclude;

            const mustAvoid = _splitLinesToList(getEl(ids.mustAvoid)?.value || '');
            if (mustAvoid.length) out.must_avoid = mustAvoid;

            const variableFocus = _splitLinesToList(getEl(ids.variableFocus)?.value || '');
            if (variableFocus.length) out.variable_focus = variableFocus;

            return out;
        }

        function _setAdaptiveTopicParamsInForm(params) {
            _setTopicGuidanceParamsInForm(params, _topicGuidanceFieldIds.adaptiveTopic);
        }

        function _setAdaptiveTopicEffectiveInForm(effective) {
            _setTopicGuidanceParamsInForm(effective || {}, _topicGuidanceFieldIds.adaptiveTopicEffective);
        }

        // Note: allow_conditionals, conditional_max_per_entry, and
        // require_branch_self_check are internal AI safety guardrails, not
        // user-facing authoring decisions. They are intentionally not
        // collected here; the server resolves them from the catalog baseline
        // (adaptive_topic_catalog.json) and preserves them regardless of what
        // this form submits.
        // Build a sparse override object containing only fields the operator
        // actually set. Empty/unset fields are omitted entirely rather than
        // submitted with placeholder defaults (e.g. 'flexible', 0 words),
        // so saving does not silently populate every topic with default-like
        // override values. The save handler replaces (not merges) the stored
        // override with exactly this object, so clearing a field and saving
        // again truly removes that override.
        function _getAdaptiveTopicParamsFromForm() {
            return _getTopicGuidanceParamsFromForm(_topicGuidanceFieldIds.adaptiveTopic);
        }

        let _adaptiveTopicParamsBaselineSig = '';

        function _stableSerialize(value) {
            if (Array.isArray(value)) {
                return value.map(_stableSerialize);
            }
            if (value && typeof value === 'object') {
                const out = {};
                Object.keys(value).sort().forEach(k => {
                    out[k] = _stableSerialize(value[k]);
                });
                return out;
            }
            return value;
        }

        function _adaptiveTopicParamsSignature() {
            const current = _getAdaptiveTopicParamsFromForm();
            return JSON.stringify(_stableSerialize(current || {}));
        }

        function _adaptiveTopicParamsChanged() {
            if (_adaptiveTopicParamsBaselineSig === '') return false;
            return _adaptiveTopicParamsSignature() !== _adaptiveTopicParamsBaselineSig;
        }

        function _setAdaptiveTopicParamsBaseline() {
            _adaptiveTopicParamsBaselineSig = _adaptiveTopicParamsSignature();
        }

        function _updateAdaptiveTopicParamsSaveButtonState() {
            const btn = document.getElementById('btnSaveAdaptiveTopicParams');
            const headerBtn = document.getElementById('btnSaveAdaptiveTopicParamsHeader');
            const paramsChanged = _adaptiveTopicParamsChanged();
            const descriptionsChanged = _topicCategoryDescriptionsChanged();
            const disabled = !(paramsChanged || descriptionsChanged);
            if (btn) btn.disabled = disabled;
            if (headerBtn) headerBtn.disabled = disabled;
        }

        function _adaptiveTopicDialogTopics() {
            const rows = _ecSortRowsForDisplay(_ecFilteredRows());
            const keys = [];
            const seen = new Set();
            for (const row of rows) {
                const key = String(row?.topic_key || '').trim();
                if (!key || seen.has(key)) continue;
                seen.add(key);
                keys.push(key);
            }
            return keys;
        }

        function _updateAdaptiveTopicNavButtons() {
            const prevBtn = document.getElementById('btnCepPrev');
            const nextBtn = document.getElementById('btnCepNext');
            if (!prevBtn || !nextBtn) return;
            const topicKey = String(document.getElementById('cepTopicKey')?.value || '').trim();
            const list = _adaptiveTopicDialogTopics();
            const idx = list.indexOf(topicKey);
            prevBtn.disabled = (idx <= 0);
            nextBtn.disabled = (idx < 0 || idx >= (list.length - 1));
        }

        function _showAdaptiveTopicNavigateConfirmDialog(title = 'Keep Changes Before Navigating?') {
            return new Promise(resolve => {
                const modalId = 'lpAdaptiveTopicNavigateModal-' + Date.now() + '-' + Math.random().toString(36).slice(2, 8);
                const html =
                    '<div class="modal fade" id="' + modalId + '" tabindex="-1" role="dialog" aria-hidden="true">' +
                    '<div class="modal-dialog modal-dialog-centered" role="document">' +
                    '<div class="modal-content">' +
                    '<div class="modal-header">' +
                    '<h5 class="modal-title">' + escapeHtml(title) + '</h5>' +
                    '<button type="button" class="close" data-dismiss="modal" aria-label="Close">' +
                    '<span aria-hidden="true">&times;</span></button></div>' +
                    '<div class="modal-body">' +
                    '<p class="mb-2">You have unsaved Language Synthesis Guidance changes for this Topic/Subtopic.</p>' +
                    '<p class="mb-0 text-muted" style="font-size:0.9em">Choose <strong>Save Changes</strong> to keep your edits before moving, or <strong>Discard Changes</strong> to continue without saving.</p>' +
                    '</div>' +
                    '<div class="modal-footer">' +
                    '<button type="button" class="btn btn-secondary" data-role="cancel">Cancel</button>' +
                    '<button type="button" class="btn btn-outline-danger" data-role="discard">Discard Changes</button>' +
                    '<button type="button" class="btn btn-primary" data-role="save">Save Changes</button>' +
                    '</div></div></div></div>';

                const wrapper = document.createElement('div');
                wrapper.innerHTML = html;
                const modalEl = wrapper.firstChild;
                document.body.appendChild(modalEl);

                let resolved = false;
                const done = choice => {
                    if (resolved) return;
                    resolved = true;
                    $('#' + modalId).modal('hide');
                    resolve(choice);
                };

                modalEl.querySelector('[data-role="cancel"]').addEventListener('click', () => done('cancel'));
                modalEl.querySelector('[data-role="discard"]').addEventListener('click', () => done('discard'));
                modalEl.querySelector('[data-role="save"]').addEventListener('click', () => done('save'));

                $('#' + modalId).on('hidden.bs.modal', function() {
                    if (!resolved) resolve('cancel');
                    $(this).remove();
                });

                $('#' + modalId).modal({
                    backdrop: 'static',
                    keyboard: false,
                    show: true
                });
            });
        }

        async function _adaptiveTopicNavigate(offset) {
            const topicKey = String(document.getElementById('cepTopicKey')?.value || '').trim();
            if (!topicKey) return;
            const list = _adaptiveTopicDialogTopics();
            const idx = list.indexOf(topicKey);
            if (idx < 0) return;
            const nextIdx = idx + Number(offset || 0);
            if (nextIdx < 0 || nextIdx >= list.length) return;

            const hasUnsavedChanges = _adaptiveTopicParamsChanged() || _topicCategoryDescriptionsChanged();
            if (hasUnsavedChanges) {
                const navChoice = await _showAdaptiveTopicNavigateConfirmDialog();
                if (navChoice === 'cancel') return;
                if (navChoice === 'save') {
                    await _saveAdaptiveTopicParamsFromDialog();
                    if (_adaptiveTopicParamsChanged() || _topicCategoryDescriptionsChanged()) {
                        return;
                    }
                }
            }

            await _openAdaptiveTopicParamsForTopic(list[nextIdx], '');
        }

        function _topicCategoryDescriptionsChanged() {
            const baselineTopic = String(_activeAdaptiveTopicParamsEditor?.topicDescriptionBaseline || '').trim();
            const baselineCategory = String(_activeAdaptiveTopicParamsEditor?.categoryDescriptionBaseline || '').trim();
            const topicNow = String(document.getElementById('cepEditTopicDescription')?.value || '').trim();
            const categoryNow = String(document.getElementById('cepEditCategoryDescription')?.value || '').trim();
            return topicNow !== baselineTopic || categoryNow !== baselineCategory;
        }

        function _updateTopicCategorySaveButtonState() {
            const btn = document.getElementById('btnSaveTopicCategoryDescriptions');
            if (!btn) return;
            btn.disabled = !_topicCategoryDescriptionsChanged();

            const baselineCategory = String(_activeAdaptiveTopicParamsEditor?.categoryDescriptionBaseline || '').trim();
            const categoryNow = String(document.getElementById('cepEditCategoryDescription')?.value || '').trim();
            const topicChanged = categoryNow !== baselineCategory;
            const warningEl = document.getElementById('cepTopicImpactWarning');
            if (warningEl) {
                warningEl.style.display = topicChanged ? '' : 'none';
            }
        }

        function _openAdaptiveTopicParamsDialog(jKey, topicKey, contextKey, payload) {
            const layer = document.getElementById('sourcesLayer').value;
            _activeAdaptiveTopicParamsEditor = {
                jurisdiction: jKey,
                layer,
                topicKey,
                contextKey: _normalizeContextKey(contextKey || ''),
            };

            const data = payload && typeof payload === 'object' ? payload : {};
            const overrideParams = (data.topicOverride && typeof data.topicOverride === 'object') ? data.topicOverride : {};
            const effectiveParams = (data.effectiveParams && typeof data.effectiveParams === 'object') ? data.effectiveParams : {};
            const topicDescription = String(data.topicDescription || '');
            const categoryDescription = String(data.categoryDescription || '');
            const curatedSearchTerms = Array.isArray(data.curatedSearchTerms) ? data.curatedSearchTerms : [];

            document.getElementById('cepJurisdiction').value = jKey;
            document.getElementById('cepLayer').value = layer;
            document.getElementById('cepTopicKey').value = String(topicKey || '');
            document.getElementById('cepContextKey').value = _activeAdaptiveTopicParamsEditor.contextKey;
            document.getElementById('cepTopicDisplay').textContent = String(topicKey || '(unknown topic)') +
                (_activeAdaptiveTopicParamsEditor.contextKey ? ('  [context: ' + _activeAdaptiveTopicParamsEditor.contextKey + ']') : '');

            const topicDescEl = document.getElementById('cepEffectiveTopicDescription');
            if (topicDescEl) topicDescEl.value = topicDescription;
            const categoryDescEl = document.getElementById('cepEffectiveCategoryDescription');
            if (categoryDescEl) categoryDescEl.value = categoryDescription;
            const topicEditEl = document.getElementById('cepEditTopicDescription');
            if (topicEditEl) topicEditEl.value = topicDescription;
            const categoryEditEl = document.getElementById('cepEditCategoryDescription');
            if (categoryEditEl) categoryEditEl.value = categoryDescription;

            const searchTermsRefEl = document.getElementById('cepEffectiveSearchTerms');
            const searchTermsEditEl = document.getElementById('cepEditSearchTerms');
            const searchTermsStr = curatedSearchTerms.join('\n');
            if (searchTermsRefEl) searchTermsRefEl.value = searchTermsStr;
            if (searchTermsEditEl) searchTermsEditEl.value = searchTermsStr;

            _activeAdaptiveTopicParamsEditor.topicDescriptionBaseline = topicDescription;
            _activeAdaptiveTopicParamsEditor.categoryDescriptionBaseline = categoryDescription;
            _activeAdaptiveTopicParamsEditor.searchTermsBaseline = searchTermsStr;

            _cepUpdateTermBudget();
            _setAdaptiveTopicEffectiveInForm(effectiveParams);
            _setAdaptiveTopicParamsInForm(overrideParams);
            _updateTopicCategorySaveButtonState();
            _setAdaptiveTopicParamsBaseline();
            _updateAdaptiveTopicParamsSaveButtonState();
            _updateAdaptiveTopicNavButtons();
            _cepRenderLevelPreview(jKey, String(topicKey || ''), layer);
            $('#adaptiveTopicParamsModal').modal('show');
        }

        // Terms past the budget never reach a query, which previously made list order
        // silently decide what was used.
        const CEP_TERM_BUDGET = <?php echo (int)SOURCE_SEARCH_TERM_BUDGET; ?>;

        function _cepUpdateTermBudget() {
            const box = document.getElementById('cepEditSearchTerms');
            const out = document.getElementById('cepTermBudget');
            if (!box || !out) return;
            const n = String(box.value || '').split('\n').map(s => s.trim()).filter(Boolean).length;
            if (n > CEP_TERM_BUDGET) {
                out.className = 'd-block text-danger';
                out.textContent = n + ' terms — only the first ' + CEP_TERM_BUDGET +
                    ' are used in searches. The last ' + (n - CEP_TERM_BUDGET) + ' will be ignored.';
            } else {
                out.className = 'd-block text-muted';
                out.textContent = n + ' of ' + CEP_TERM_BUDGET + ' terms used in searches.';
            }
        }

        async function _saveTopicCategoryDescriptionsFromDialog() {
            const topicKey = String(document.getElementById('cepTopicKey').value || '').trim();
            if (!topicKey) {
                alert('Missing Topic/Subtopic.');
                return;
            }

            let topicDescription = String(document.getElementById('cepEditTopicDescription')?.value || '').trim();
            let categoryDescription = String(document.getElementById('cepEditCategoryDescription')?.value || '').trim();

            // Use reference values as fallback if edit fields are empty
            if (!topicDescription) {
                topicDescription = String(document.getElementById('cepEffectiveTopicDescription')?.value || '').trim();
            }
            if (!categoryDescription) {
                categoryDescription = String(document.getElementById('cepEffectiveCategoryDescription')?.value || '').trim();
            }

            if (!topicDescription) {
                alert('Topic description is required.');
                return;
            }
            if (!categoryDescription) {
                alert('Topic description is required.');
                return;
            }

            const btn = document.getElementById('btnSaveTopicCategoryDescriptions');
            const prev = btn ? btn.innerHTML : '';
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Saving…';
            }

            try {
                const result = await call('updateTopicSubtopicDescriptions', {
                    topic_key: topicKey,
                    topic_description: topicDescription,
                    category_description: categoryDescription,
                });

                const nextTopicDescription = String(result && result.topic_description ? result.topic_description : topicDescription);
                const nextCategoryDescription = String(result && result.category_description ? result.category_description : categoryDescription);

                const topicEffectiveEl = document.getElementById('cepEffectiveTopicDescription');
                if (topicEffectiveEl) topicEffectiveEl.value = nextTopicDescription;
                const categoryEffectiveEl = document.getElementById('cepEffectiveCategoryDescription');
                if (categoryEffectiveEl) categoryEffectiveEl.value = nextCategoryDescription;

                if (_activeAdaptiveTopicParamsEditor) {
                    _activeAdaptiveTopicParamsEditor.topicDescriptionBaseline = nextTopicDescription;
                    _activeAdaptiveTopicParamsEditor.categoryDescriptionBaseline = nextCategoryDescription;
                }

                ecLoadContentGrid(_ecState.jurisdiction || _previewJurisdiction || '');
                alert('Topic/Subtopic descriptions saved.');
            } catch (e) {
                alert(_friendlyActionError('save_topic_descriptions', e.message));
            } finally {
                if (btn) {
                    btn.innerHTML = prev || '<i class="fa fa-save"></i> Save Topic/Subtopic Descriptions';
                }
                _updateTopicCategorySaveButtonState();
                _updateAdaptiveTopicParamsSaveButtonState();
            }
        }

        async function _saveAdaptiveTopicParamsFromDialog() {
            if (!_activeAdaptiveTopicParamsEditor) return;
            const jKey = String(document.getElementById('cepJurisdiction').value || '').trim();
            const layer = String(document.getElementById('cepLayer').value || document.getElementById('sourcesLayer').value || 'system').trim();
            const topicKey = String(document.getElementById('cepTopicKey').value || '').trim();
            const contextKey = _normalizeContextKey(String(document.getElementById('cepContextKey').value || ''));
            if (!jKey || !topicKey) {
                alert('Missing jurisdiction or Topic/Subtopic.');
                return;
            }

            const paramsChanged = _adaptiveTopicParamsChanged();
            const descriptionsChanged = _topicCategoryDescriptionsChanged();
            if (!paramsChanged && !descriptionsChanged) {
                _updateAdaptiveTopicParamsSaveButtonState();
                return;
            }

            const adaptiveTopicParams = _getAdaptiveTopicParamsFromForm();
            try {
                if (descriptionsChanged) {
                    let topicDescription = String(document.getElementById('cepEditTopicDescription')?.value || '').trim();
                    let categoryDescription = String(document.getElementById('cepEditCategoryDescription')?.value || '').trim();

                    // Use reference values as fallback if edit fields are empty
                    if (!topicDescription) {
                        topicDescription = String(document.getElementById('cepEffectiveTopicDescription')?.value || '').trim();
                    }
                    if (!categoryDescription) {
                        categoryDescription = String(document.getElementById('cepEffectiveCategoryDescription')?.value || '').trim();
                    }

                    if (!topicDescription || !categoryDescription) {
                        alert('Both Subtopic Description and Topic Description are required.');
                        return;
                    }
                    const descResult = await call('updateTopicSubtopicDescriptions', {
                        topic_key: topicKey,
                        topic_description: topicDescription,
                        category_description: categoryDescription,
                    });

                    const nextTopicDescription = String(descResult && descResult.topic_description ? descResult.topic_description : topicDescription);
                    const nextCategoryDescription = String(descResult && descResult.category_description ? descResult.category_description : categoryDescription);

                    const topicEffectiveEl = document.getElementById('cepEffectiveTopicDescription');
                    if (topicEffectiveEl) topicEffectiveEl.value = nextTopicDescription;
                    const categoryEffectiveEl = document.getElementById('cepEffectiveCategoryDescription');
                    if (categoryEffectiveEl) categoryEffectiveEl.value = nextCategoryDescription;

                    if (_activeAdaptiveTopicParamsEditor) {
                        _activeAdaptiveTopicParamsEditor.topicDescriptionBaseline = nextTopicDescription;
                        _activeAdaptiveTopicParamsEditor.categoryDescriptionBaseline = nextCategoryDescription;
                    }
                }

                let result = {};
                if (paramsChanged) {
                    result = await call('saveAdaptiveTopicParameters', {
                        jurisdiction: jKey,
                        layer,
                        topic_key: topicKey,
                        context_key: contextKey,
                        adaptive_topic_parameters: adaptiveTopicParams,
                    });
                }

                const updated = result.adaptive_topic_parameters || adaptiveTopicParams;
                const state = _srcAccordionState[jKey] || {};
                const targetContext = _normalizeContextKey(contextKey);
                const updateRecords = (records) => {
                    if (!Array.isArray(records)) return;
                    records.forEach(r => {
                        const rk = String((r?.entity?.topic_key || '')).trim();
                        const rc = _normalizeContextKey(String(r?.context_key || ''));
                        if (rk === topicKey && rc === targetContext) {
                            if (paramsChanged) {
                                r.adaptive_topic_parameters = updated;
                            }
                        }
                    });
                };
                updateRecords(state.checkRun && state.checkRun.records);
                updateRecords(state.checkPanelRecords);

                _setAdaptiveTopicParamsBaseline();
                _updateAdaptiveTopicParamsSaveButtonState();
                _updateTopicCategorySaveButtonState();

                ecLoadContentGrid(_ecState.jurisdiction || jKey);
            } catch (e) {
                alert(_friendlyActionError('save_adaptive_topic_params', e.message));
            }
        }

        function _crCountsFor(text) {
            const value = String(text || '');
            const trimmed = value.trim();
            const words = trimmed ? trimmed.split(/\s+/).length : 0;
            return words + ' words · ' + value.length + ' characters';
        }

        // Clicking Save in any dialog (direct manual edit, or Accepted/Accepted with Edits in
        // the Review Suggested Update dialog) is, in effect, approving that text — there is
        // one shared "last saved" fact per topic/jurisdiction/layer/context, always overwritten
        // by whichever save happened most recently (see recordLastSaved() in legal_maint.php).
        // getFile() already returns it directly, so no separate lookup/fetch is needed here.
        function _lastSavedText(lastSavedAt) {
            return lastSavedAt ? ('Saved: ' + fmtDateText(lastSavedAt)) : '';
        }

        // "Authoritative source" status for one topic/subtopic at one jurisdiction: true if at
        // least one linked source has an evidence-stage check record confirming relevance
        // (mirrors the per-jurisdiction authority_count computation in legal_maint.php). Returns
        // null when the data needed to answer isn't loaded yet — callers should await
        // _ensureAuthorityDataLoaded() first.
        function _topicSourceConfirmed(jKey, topicKey) {
            const state = _srcAccordionState[jKey] || {};
            const records = Array.isArray(state.checkRun && state.checkRun.records) ? state.checkRun.records : null;
            if (!records) return null;
            const sources = Array.isArray(state.sources) ? state.sources : null;
            const topic = String(topicKey || '').trim();
            if (!topic) return null;
            // Full list from the server, unaffected by the cap on evidence records sent to the page.
            if (Array.isArray(state.checkRun && state.checkRun.confirmed_topics)) {
                return state.checkRun.confirmed_topics.includes(topic);
            }
            return records.some(r => {
                if (String(r?.record_stage || 'synthesis') !== 'evidence') return false;
                if (String(r?.entity?.topic_key || '').trim() !== topic) return false;
                if (!r?.source_evidence?.is_relevant) return false;
                const idx = Number.isInteger(r?.source_index) ? r.source_index : null;
                if (idx === null) return false;
                if (sources && (idx < 0 || idx >= sources.length)) return false;
                return true;
            });
        }

        // Lightweight, side-effect-free loader for the two datasets _topicSourceConfirmed()
        // needs, safe to call from any dialog regardless of whether that jurisdiction's
        // accordion row is expanded. No-ops once already cached in _srcAccordionState.
        async function _ensureAuthorityDataLoaded(jKey) {
            if (!jKey) return;
            const state = _srcAccordionState[jKey] || (_srcAccordionState[jKey] = {});
            const layer = document.getElementById('sourcesLayer')?.value || 'system';
            const tasks = [];
            if (!Array.isArray(state.sources)) {
                tasks.push(call('getRulesJson', {
                    jurisdiction: jKey,
                    layer
                }).then(data => {
                    state.rules = (data && data.rules) || {};
                    state.sources = Array.isArray(state.rules.sources) ? state.rules.sources : [];
                }).catch(() => {
                    state.sources = state.sources || [];
                }));
            }
            if (!Array.isArray(state.checkRun && state.checkRun.records)) {
                tasks.push(call('getCheckResults', {
                    jurisdiction: jKey,
                    layer,
                    limit: 1000
                }).then(data => {
                    state.checkRun = (data && data.exists) ? data : {
                        exists: false,
                        records: []
                    };
                }).catch(() => {
                    state.checkRun = state.checkRun || {
                        exists: false,
                        records: []
                    };
                }));
            }
            if (tasks.length) await Promise.all(tasks);
        }

        function _authorityStatusText(status) {
            if (status === true) return 'Authoritative source verified';
            if (status === false) return 'No authoritative source found and confirmed';
            return '';
        }

        function _authorityBadgeHtml(status, compact = false) {
            if (status === true) {
                return '<span class="badge badge-success" style="font-weight:600' + (compact ? ';font-size:0.72em' : '') + '" title="At least one linked source has been confirmed relevant to this topic/subtopic.">' +
                    (compact ? 'Source verified' : 'Authoritative source verified') + '</span>';
            }
            if (status === false) {
                return '<span class="badge badge-danger" style="font-weight:600' + (compact ? ';font-size:0.72em' : '') + '" title="No linked source has been confirmed relevant to this topic/subtopic yet. Verify or add a source before relying on this text.">' +
                    (compact ? 'No source confirmed' : 'No authoritative source found and confirmed') + '</span>';
            }
            return '';
        }

        // Fills in a badge placeholder element once source-confirmation data is loaded.
        // Safe to call without awaiting - shows a transient "Checking..." state first.
        async function _renderAuthorityBadge(elId, jKey, topicKey) {
            const el = document.getElementById(elId);
            if (!el) return;
            el.innerHTML = '<span class="text-muted" style="font-size:0.82em">Checking source status&hellip;</span>';
            await _ensureAuthorityDataLoaded(jKey);
            const currentEl = document.getElementById(elId);
            if (!currentEl) return;
            currentEl.innerHTML = _authorityBadgeHtml(_topicSourceConfirmed(jKey, topicKey));
        }

        // Statutory Framing is resolved per jurisdiction+topic (see resolveStatutoryFraming()
        // in legal_maint.php) — the body of law AI source discovery searches for this topic in
        // this jurisdiction, e.g. Davis-Stirling for CA vs. the nonprofit corporation code
        // elsewhere. Shown read-only in the Adaptive Topic editor so an operator can see why a
        // topic's sources landed where they did without leaving this dialog.
        //
        // Where the jurisdiction declares a variant axis, no single framing is the answer: the
        // governing chapter depends on a property of the association (FL Ch. 718 condo vs 720
        // HOA), which is only known at document generation. All variants are listed so the
        // operator sees every body of law in play.
        const _EC_VARIANT_AXIS_LABELS = {
            assn_type: 'association type',
            yr_assn: 'year the association was formed',
            incorporated: 'incorporated status',
            num_homes: 'number of homes',
            budget_annual: 'annual budget',
            dwelling_type: 'dwelling type',
        };

        function _ecVariantRangeText(variant) {
            const min = variant.min_year;
            const max = variant.max_year;
            if (min && max) return String(min) + '–' + String(max);
            if (min) return String(min) + ' or later';
            if (max) return 'through ' + String(max);
            return '';
        }

        function _ecRenderFramingVariants(axis, variants) {
            const axisLabel = _EC_VARIANT_AXIS_LABELS[axis] || axis;
            const keys = Object.keys(variants).filter(k => k !== 'default').concat(
                Object.prototype.hasOwnProperty.call(variants, 'default') ? ['default'] : []
            );

            const rows = keys.map(key => {
                const variant = (variants[key] && typeof variants[key] === 'object') ? variants[key] : {};
                const framing = String(variant.statutory_framing || '').trim() || '(none)';
                let when;
                if (key === 'default') {
                    when = 'all others';
                } else if (Array.isArray(variant.values) && variant.values.length) {
                    when = variant.values.join(', ');
                } else {
                    when = _ecVariantRangeText(variant) || key;
                }
                const unverified = String(variant.verification_status || '') === 'unverified' ?
                    ' <span class="text-warning" title="Names the right chapter, but its section-level citations are not yet confirmed against a verified source">&#9888; unverified</span>' : '';
                return '<span style="display:block;margin-left:12px">&bull; <em>' + escapeHtml(when) + '</em> &rarr; ' +
                    escapeHtml(framing) + unverified + '</span>';
            }).join('');

            return 'varies by ' + escapeHtml(axisLabel) + rows;
        }

        async function _ecRenderEditorFraming(jKey, topicKey, layer) {
            const el = document.getElementById('ecEditorFramingLabel');
            if (!el) return;
            el.textContent = '…';
            try {
                const result = await call('getAdaptiveTopicParameters', {
                    jurisdiction: jKey,
                    layer: layer || 'system',
                    topic_key: topicKey,
                });
                const framing = String(result?.adaptive_topic_parameters?.statutory_framing || '').trim();
                const axis = String(result?.variant_axis || '').trim();
                const variants = (result && typeof result.variants === 'object' && result.variants) ? result.variants : {};
                const currentEl = document.getElementById('ecEditorFramingLabel');
                if (!currentEl) return;
                if (axis && Object.keys(variants).length) {
                    currentEl.innerHTML = _ecRenderFramingVariants(axis, variants);
                } else {
                    currentEl.textContent = framing || '(none)';
                }
            } catch (e) {
                const currentEl = document.getElementById('ecEditorFramingLabel');
                if (currentEl) currentEl.textContent = '(unavailable)';
            }
        }

        function _crUpdateReviewCounts(record = null) {
            [
                ['crPreviousText', 'crPreviousCounts', null],
                ['crRecommendedText', 'crRecommendedCounts', record && record.checked_at ? ('Generated: ' + fmtDateText(record.checked_at)) : null],
                ['crAcceptedText', 'crAcceptedCounts', (record && (record.decision === 'accepted' || record.decision === 'accepted_with_edits') && record.reviewed_at) ? ('Saved: ' + fmtDateText(record.reviewed_at)) : null],
            ].forEach(([taId, outId, dateLine]) => {
                const ta = document.getElementById(taId);
                const out = document.getElementById(outId);
                if (!ta || !out) return;
                out.textContent = _crCountsFor(ta.value) + (dateLine ? ' · ' + dateLine : '');
            });
        }

        let _crGuidanceLoadedFor = null;
        let _cepOpenedFromReview = false;

        function _crGuidanceLayer() {
            const sel = document.getElementById('sourcesLayer');
            return (sel && sel.value === 'system') ? 'system' : 'author';
        }

        function _crCloseGuidancePanel() {
            const box = document.getElementById('crGuidanceCollapse');
            const btn = document.getElementById('btnCRGuidance');
            const label = document.getElementById('btnCRGuidanceLabel');
            const editBtn = document.getElementById('btnCREditGuidance');
            if (box) box.style.display = 'none';
            if (btn) btn.setAttribute('aria-expanded', 'false');
            if (label) label.textContent = 'See Guidance';
            if (editBtn) editBtn.style.display = 'none';
        }

        async function _crLoadGuidanceBody(force) {
            const body = document.getElementById('crGuidanceBody');
            if (!body) return;

            const jKey = String(document.getElementById('crJurisdiction')?.value || '').trim();
            const topicKey = String(document.getElementById('crTopicDisplay')?.textContent || '').trim();
            if (!jKey || !topicKey) return;

            const cacheKey = jKey + '|' + topicKey;
            if (!force && _crGuidanceLoadedFor === cacheKey) return;

            body.innerHTML = '<div class="lp-loading"><i class="fa fa-spinner fa-spin lp-loading-spinner"></i>Loading guidance…</div>';
            try {
                const result = await call('getAdaptiveTopicParameters', {
                    jurisdiction: jKey,
                    layer: _crGuidanceLayer(),
                    topic_key: topicKey,
                    context_key: '',
                });
                body.innerHTML = _crRenderGuidance(result);
                _crGuidanceLoadedFor = cacheKey;
            } catch (e) {
                body.innerHTML = '<div class="text-danger">Failed to load guidance: ' + escapeHtml(e.message || String(e)) + '</div>';
                _crGuidanceLoadedFor = null;
            }
        }

        async function _crOpenGuidanceEditor() {
            const jKey = String(document.getElementById('crJurisdiction')?.value || '').trim();
            const topicKey = String(document.getElementById('crTopicDisplay')?.textContent || '').trim();
            if (!jKey || !topicKey) return;

            try {
                const result = await call('getAdaptiveTopicParameters', {
                    jurisdiction: jKey,
                    layer: _crGuidanceLayer(),
                    topic_key: topicKey,
                    context_key: '',
                });
                _cepOpenedFromReview = true;
                _openAdaptiveTopicParamsDialog(jKey, topicKey, '', {
                    topicOverride: (result && result.topic_override) || {},
                    effectiveParams: (result && result.adaptive_topic_parameters) || {},
                    topicDescription: String(result && result.topic_description ? result.topic_description : ''),
                    categoryDescription: String(result && result.category_description ? result.category_description : ''),
                });
                // Prev/Next walk the Topics grid, which is not the context we came from.
                ['btnCepPrev', 'btnCepNext'].forEach(id => {
                    const b = document.getElementById(id);
                    if (b) b.disabled = true;
                });
            } catch (e) {
                _cepOpenedFromReview = false;
                alert(_friendlyActionError('load_adaptive_topic_params', e.message));
            }
        }

        function _crRenderGuidance(result) {
            const effective = (result && typeof result.adaptive_topic_parameters === 'object' && result.adaptive_topic_parameters) ? result.adaptive_topic_parameters : {};
            const override = (result && typeof result.topic_override === 'object' && result.topic_override) ? result.topic_override : {};

            const empty = '<span class="cr-guidance-empty">(not set)</span>';
            const asText = (v) => {
                if (Array.isArray(v)) return v.length ? escapeHtml(v.join('\n')) : empty;
                if (v === null || v === undefined || String(v).trim() === '') return empty;
                return escapeHtml(String(v));
            };
            const badge = (key) => (Object.prototype.hasOwnProperty.call(override, key) && override[key] !== null && override[key] !== '') ?
                '<span class="cr-guidance-override" title="Explicit override for this topic/subtopic">&#9679;</span>' : '';

            const lengthText = (effective.target_length_words_min || effective.target_length_words_max) ?
                String(effective.target_length_words_min ?? '?') + ' – ' + String(effective.target_length_words_max ?? '?') :
                '';

            const items = [
                ['Topic Description', asText(result && result.category_description), ''],
                ['Subtopic Description', asText(result && result.topic_description), ''],
                ['Entry Purpose', asText(effective.entry_purpose), badge('entry_purpose')],
                ['Placement Mode', asText(effective.placement_mode), badge('placement_mode')],
                ['Target Length (words)', asText(lengthText), badge('target_length_words_min') || badge('target_length_words_max')],
                ['Structure Hint', asText(effective.structure_hint), badge('structure_hint')],
                ['Must Include', asText(effective.must_include), badge('must_include')],
                ['Must Avoid', asText(effective.must_avoid), badge('must_avoid')],
                ['Variable Focus', asText(effective.variable_focus), badge('variable_focus')],
            ];

            return '<div class="text-muted mb-2" style="font-size:0.9em"><strong>Topic:</strong> ' +
                escapeHtml(String(result && result.topic_key ? result.topic_key : '')) +
                ' &middot; <span class="cr-guidance-override">&#9679;</span> marks an explicit override</div>' +
                '<div class="row no-gutters">' +
                items.map(([label, value, mark]) =>
                    '<div class="col-lg-4 col-md-6 pr-3"><dl class="cr-guidance-item mb-0">' +
                    '<dt>' + escapeHtml(label) + mark + '</dt><dd>' + value + '</dd></dl></div>'
                ).join('') +
                '</div>';
        }

        async function _crToggleGuidancePanel() {
            const box = document.getElementById('crGuidanceCollapse');
            const btn = document.getElementById('btnCRGuidance');
            const label = document.getElementById('btnCRGuidanceLabel');
            const editBtn = document.getElementById('btnCREditGuidance');
            if (!box) return;

            if (box.style.display !== 'none') {
                _crCloseGuidancePanel();
                return;
            }

            const jKey = String(document.getElementById('crJurisdiction')?.value || '').trim();
            const topicKey = String(document.getElementById('crTopicDisplay')?.textContent || '').trim();
            if (!jKey || !topicKey) {
                alert('No topic is loaded for guidance.');
                return;
            }

            box.style.display = 'block';
            if (btn) btn.setAttribute('aria-expanded', 'true');
            if (label) label.textContent = 'Hide Guidance';
            if (editBtn) editBtn.style.display = '';

            await _crLoadGuidanceBody(false);
        }

        function _crWireGuidancePanel() {
            const btn = document.getElementById('btnCRGuidance');
            if (btn) btn.addEventListener('click', _crToggleGuidancePanel);

            const editBtn = document.getElementById('btnCREditGuidance');
            if (editBtn) editBtn.addEventListener('click', _crOpenGuidanceEditor);

            const accepted = document.getElementById('crAcceptedText');
            if (accepted) accepted.addEventListener('input', _crUpdateReviewCounts);
        }

        function _openCheckReview(jKey, recordId) {
            const record = _findCheckRecord(jKey, recordId);
            if (!record) {
                alert('Unable to load that result for review.');
                return;
            }
            _activeCheckReview = {
                jurisdiction: jKey,
                recordId,
            };

            document.getElementById('crJurisdiction').value = jKey;
            document.getElementById('crRecordId').value = recordId;
            // entity.type is an internal file-mechanics
            // detail, not a user-facing distinction under the unified Context
            // Entry model, so it is intentionally not shown here.
            document.getElementById('crTopicDisplay').textContent =
                (record.entity && record.entity.topic_key) ? record.entity.topic_key : '';
            const acceptedBaseline = record.accepted_text || record.recommended_text || record.previous_text || '';
            const previousForDisplay = (record.decision === 'accepted' || record.decision === 'accepted_with_edits') ? acceptedBaseline : (record.previous_text || '');
            const previousLabel = document.getElementById('crPreviousLabel');
            if (previousLabel) {
                previousLabel.innerHTML = record.superseded_record_id ?
                    '<strong>Previous Text</strong> <small class="text-muted">(prior generated draft)</small>' :
                    '<strong>Previous Text</strong>';
            }
            document.getElementById('crPreviousText').value = previousForDisplay;
            document.getElementById('crRecommendedText').value = record.recommended_text || '';
            document.getElementById('crAcceptedText').value = record.accepted_text || record.recommended_text || '';
            document.getElementById('crDecisionNotes').value = record.decision_notes || '';
            const recordContextKey = _normalizeContextKey(record.context_key || '');
            _renderModalContextKeyDatalist(recordContextKey);
            document.getElementById('crContextKey').value = recordContextKey;
            _setCheckReviewActionState(record);
            _crUpdateReviewCounts(record);
            _crGuidanceLoadedFor = null;
            _crCloseGuidancePanel();
            _renderAuthorityBadge('crAuthorityBadge', jKey, (record.entity && record.entity.topic_key) || '');
            $('#checkReviewModal').modal('show');
        }

        async function _openAdaptiveTopicParamsForTopic(topicKey, subKey) {
            const topic = String(topicKey || '').trim();
            if (!topic) return;
            _ecState.selectedTopicKey = topic;
            _renderEcGrid();
            const layer = _ecCurrentLayer();
            const jKey = String(_ecState.jurisdiction || _previewJurisdiction || '').trim();
            const contextKey = '';

            try {
                const result = await call('getAdaptiveTopicParameters', {
                    jurisdiction: jKey,
                    layer,
                    topic_key: topic,
                    context_key: contextKey,
                });
                const explicitOverride = (result && typeof result === 'object' && result.topic_override && typeof result.topic_override === 'object') ?
                    result.topic_override : {};
                const effectiveParams = (result && typeof result === 'object' && result.adaptive_topic_parameters && typeof result.adaptive_topic_parameters === 'object') ?
                    result.adaptive_topic_parameters : {};
                const curatedSearchTerms = Array.isArray(result && result.curated_search_terms) ? result.curated_search_terms : [];
                _openAdaptiveTopicParamsDialog(jKey, topic, contextKey, {
                    topicOverride: explicitOverride,
                    effectiveParams,
                    topicDescription: String(result && result.topic_description ? result.topic_description : ''),
                    categoryDescription: String(result && result.category_description ? result.category_description : ''),
                    curatedSearchTerms,
                });
                const display = document.getElementById('cepTopicDisplay');
                if (display) {
                    display.textContent = topic;
                }
            } catch (e) {
                alert(_friendlyActionError('load_adaptive_topic_params', e.message));
            }
        }

        async function _saveCheckReview(decision) {
            if (!_activeCheckReview) return;
            const jKey = document.getElementById('crJurisdiction').value;
            const recordId = document.getElementById('crRecordId').value;
            const layer = document.getElementById('sourcesLayer').value;
            const acceptedText = document.getElementById('crAcceptedText').value;
            const decisionNotes = document.getElementById('crDecisionNotes').value;
            const contextKey = _normalizeContextKey(document.getElementById('crContextKey').value);

            if ((decision === 'accepted' || decision === 'accepted_with_edits') && !acceptedText.trim()) {
                alert('Accepted text is required for accepted decisions.');
                return;
            }

            try {
                await call('updateCheckResultDecision', {
                    jurisdiction: jKey,
                    layer,
                    record_id: recordId,
                    decision,
                    accepted_text: acceptedText,
                    decision_notes: decisionNotes,
                    context_key: contextKey,
                });
                $('#checkReviewModal').modal('hide');
                await _loadCheckResults(jKey, true);
            } catch (e) {
                alert(_friendlyActionError('check_review', e.message));
            }
        }

        function _moveCheckPanelToHost(jKey, sourceIndex = null) {
            const safeId = _safeId(jKey);
            const panel = document.getElementById('check-panel-' + safeId);
            if (!panel) return null;

            const hostId = sourceIndex === null ?
                'check-panel-host-' + safeId :
                ('src-' + safeId + '-' + sourceIndex + '-results');
            const host = document.getElementById(hostId);
            if (!host) return panel;
            if (panel.parentElement !== host) {
                host.appendChild(panel);
            }
            return panel;
        }

        function _hideAllSourceResultHosts(jKey) {
            const safeId = _safeId(jKey);
            const hosts = document.querySelectorAll('[id^="src-' + safeId + '-"][id$="-results"]');
            hosts.forEach(h => {
                h.style.display = 'none';
            });
            const cards = document.querySelectorAll('[id^="source-card-' + safeId + '-"]');
            cards.forEach(card => {
                card.classList.remove('source-open');
            });
        }

        function _setSourceCaretState(jKey, sourceIndex, isOpen) {
            const safeId = _safeId(jKey);
            const card = document.getElementById('source-card-' + safeId + '-' + sourceIndex);
            if (!card) return;
            if (isOpen) {
                card.classList.add('source-open');
            } else {
                card.classList.remove('source-open');
            }
        }

        function _toggleSourceResults(jKey, sourceIndex, scrollToPanel = false) {
            const state = _srcAccordionState[jKey] || (_srcAccordionState[jKey] = {});
            const safeId = _safeId(jKey);
            const host = document.getElementById('src-' + safeId + '-' + sourceIndex + '-results');
            const panel = _moveCheckPanelToHost(jKey, sourceIndex);
            if (!host || !panel) return;

            const isOpen = host.style.display !== 'none' && panel.style.display !== 'none' && state.activeSourcePanel === sourceIndex;
            if (isOpen) {
                host.style.display = 'none';
                panel.style.display = 'none';
                state.activeSourcePanel = null;
                _setSourceCaretState(jKey, sourceIndex, false);
                return;
            }

            _hideAllSourceResultHosts(jKey);
            state.activeSourcePanel = sourceIndex;
            host.style.display = 'block';
            panel.style.display = 'block';
            _setSourceCaretState(jKey, sourceIndex, true);
            _refreshCheckPanel(jKey);
            if (scrollToPanel) {
                host.scrollIntoView({
                    behavior: 'smooth',
                    block: 'nearest'
                });
            }
        }

        function _showSourceResults(jKey, sourceIndex, scrollToPanel = false) {
            const state = _srcAccordionState[jKey] || (_srcAccordionState[jKey] = {});
            const safeId = _safeId(jKey);
            const host = document.getElementById('src-' + safeId + '-' + sourceIndex + '-results');
            const panel = _moveCheckPanelToHost(jKey, sourceIndex);
            if (!host || !panel) return;

            _hideAllSourceResultHosts(jKey);
            state.activeSourcePanel = sourceIndex;
            host.style.display = 'block';
            panel.style.display = 'block';
            _setSourceCaretState(jKey, sourceIndex, true);
            _refreshCheckPanel(jKey);

            if (scrollToPanel) {
                host.scrollIntoView({
                    behavior: 'smooth',
                    block: 'nearest'
                });
            }
        }

        function _toggleCheckPanel(jKey, scrollToPanel = false) {
            const safeId = _safeId(jKey);
            const state = _srcAccordionState[jKey] || (_srcAccordionState[jKey] = {});
            const panel = _moveCheckPanelToHost(jKey, null);
            if (!panel) return;

            _hideAllSourceResultHosts(jKey);
            state.activeSourcePanel = null;

            const show = panel.style.display === 'none';
            panel.style.display = show ? 'block' : 'none';
            if (show) {
                _refreshCheckPanel(jKey);
                if (scrollToPanel) {
                    panel.scrollIntoView({
                        behavior: 'smooth',
                        block: 'nearest'
                    });
                }
            }
        }

        function _showCheckPanel(jKey, scrollToPanel = false) {
            const state = _srcAccordionState[jKey] || (_srcAccordionState[jKey] = {});
            const panel = _moveCheckPanelToHost(jKey, null);
            if (!panel) return Promise.resolve();

            _hideAllSourceResultHosts(jKey);
            state.activeSourcePanel = null;
            panel.style.display = 'block';
            const refreshed = _refreshCheckPanel(jKey);

            if (scrollToPanel) {
                panel.scrollIntoView({
                    behavior: 'smooth',
                    block: 'nearest'
                });
            }
            return refreshed;
        }

        async function _refreshCheckPanel(jKey) {
            const layer = document.getElementById('sourcesLayer').value;
            const state = _srcAccordionState[jKey] || (_srcAccordionState[jKey] = {});
            const decision = state.checkFilter || '';
            try {
                const data = await call('getCheckResults', {
                    jurisdiction: jKey,
                    layer,
                    context_key: _getCheckContextKey(jKey),
                    decision,
                    limit: 1000
                });
                // _renderCheckPanelContent() gates on state.checkRun (not checkPanelRecords) to
                // decide whether there is anything to show, so it must be kept in sync here too —
                // otherwise a jurisdiction only ever opened via this path (e.g. the Topics tab's
                // review levels) always renders "No verification results yet." even though the
                // heading badge (which reads checkPanelRecords) correctly shows pending counts.
                state.checkRun = data.exists ? data : {
                    exists: false,
                    run_id: '',
                    checked_at: '',
                    records: []
                };
                state.checkPanelRecords = data.records || [];
                _renderCheckPanelContent(jKey);
                // Refresh the heading badge only; collapsing here would close a section the
                // operator is actively reviewing.
                _ecUpdateReviewLevelSummary(jKey);
            } catch (e) {
                alert(_friendlyActionError('check_results', e.message));
            }
        }

        function _setCheckFilter(jKey, value) {
            _srcAccordionState[jKey] = _srcAccordionState[jKey] || {};
            _srcAccordionState[jKey].checkFilter = value || '';
            _refreshCheckPanel(jKey);
        }

        function _setCheckDisplayMode(jKey, value) {
            _srcAccordionState[jKey] = _srcAccordionState[jKey] || {};
            _srcAccordionState[jKey].checkDisplayMode = (value === 'source') ? 'source' : 'canonical';
            _refreshCheckPanel(jKey);
        }

        function _setCheckStageFilter(jKey, value) {
            _srcAccordionState[jKey] = _srcAccordionState[jKey] || {};
            const v = String(value || '').toLowerCase();
            _srcAccordionState[jKey].checkStageFilter = (v === 'evidence' || v === 'synthesis') ? v : 'all';
            _refreshCheckPanel(jKey);
        }

        function _setCheckContext(jKey, value) {
            _srcAccordionState[jKey] = _srcAccordionState[jKey] || {};
            _srcAccordionState[jKey].checkContext = _normalizeContextKey(value);
            _refreshCheckPanel(jKey);
        }

        const _LP_LINK_STATUS_LABELS = {
            ok: 'Section confirmed',
            section_missing: 'Section not shown',
            // Distinct from "Section not shown" on purpose: the page names the right section,
            // it just is not displaying the law, which usually means the link or the way the
            // site is read needs attention rather than the citation being wrong.
            heading_only: 'Heading only, no text',
            // The page discusses the cited section but what was read is a reference to it -
            // a footnote block or bibliography - so it proves nothing about what the law says.
            citation_list: 'Citations only, no text',
            contents_listing: 'Table of contents, no text',
            repealed: 'Section repealed',
            not_found: 'Page not found',
            unreachable: 'Unreachable',
            unreadable_content: 'Text not readable',
            blocked: 'Blocked by site',
            tls_untrusted: 'Certificate not trusted',
            bill_not_statute: 'Bill, not statute',
            no_section_token: 'No section number',
            no_url: 'No web address',
        };

        function _srcLinkStatusLabel(status) {
            return _LP_LINK_STATUS_LABELS[status] || status;
        }

        function _srcLinkSummaryText(summary) {
            const keys = Object.keys(summary || {}).filter(k => summary[k] > 0);
            if (!keys.length) return '';
            keys.sort((a, b) => (a === 'ok' ? -1 : b === 'ok' ? 1 : 0));
            return keys.map(k => summary[k] + ' ' + _srcLinkStatusLabel(k).toLowerCase()).join(', ');
        }

        function _srcDismissLinkAlert(jKey) {
            const state = _srcAccordionState[jKey];
            if (!state) return;
            state.linkCheckAlertDismissed = true;
            _renderJurisdictionBody(jKey);
        }

        function _srcTruncate(text, maxLen) {
            const t = String(text || '');
            return t.length > maxLen ? t.slice(0, maxLen - 1) + '…' : t;
        }

        // Shared by the initial row render and by the live per-source patch during a run, so
        // the badge never has two divergent markup sources to keep in sync.
        function _srcLinkBadgeInnerHtml(s) {
            const linkStatus = String(s.link_status || '').trim();
            if (linkStatus === '') return '';
            return '<span class="lp-source-link-badge ' + escapeHtml(linkStatus) + '" title="' + escapeHtml(String(s.link_status_detail || '')) + (s.link_checked_at ? ' — checked ' + escapeHtml(fmtDateText(s.link_checked_at)) : '') + '">' +
                escapeHtml(_srcLinkStatusLabel(linkStatus)) +
                '</span>';
        }

        // The badge names the status; this line carries the WHY, which is often the more
        // actionable part (e.g. which URL 404'd, or that the section text no longer matches).
        function _srcLinkFailureDetailHtml(s) {
            const linkStatus = String(s.link_status || '').trim();
            if (linkStatus === '' || linkStatus === 'ok' || !s.link_status_detail) return '';
            return '<div class="text-danger" style="font-weight:600;margin-top:2px">' + escapeHtml(String(s.link_status_detail)) + '</div>';
        }

        // Updates one source's badge and card highlighting in place, without a full body
        // re-render, so a long run doesn't collapse any expanded verification-result panels.
        function _srcPatchSourceLinkBadge(jKey, index, source) {
            const safeId = _safeId(jKey);
            const badgeEl = document.getElementById('link-badge-' + safeId + '-' + index);
            if (badgeEl) badgeEl.innerHTML = _srcLinkBadgeInnerHtml(source);
            const cardEl = document.getElementById('source-card-' + safeId + '-' + index);
            if (cardEl) {
                const status = String(source.link_status || '').trim();
                cardEl.classList.toggle('link-bad', status !== '' && status !== 'ok');
            }
        }

        // Fetches each source's web address and confirms the cited section still appears
        // (verifyCandidateContainsSection — the same check discovery runs on a new candidate).
        // One source per request, not a batch: each request can take up to the full fetch
        // timeout, so per-source calls are what let progress update after every single source
        // rather than going silent for a whole batch at a time. Pause finishes the in-flight
        // request then stops (graceful checkpoint); Stop aborts it immediately. Both leave
        // linkCheckPausedAt set so the same "Resume" affordance covers either case.
        // Single, unambiguous answer every health-check button gives immediately: green
        // "Healthy" or red "Not Healthy". Informational notes that don't require action (an
        // acceptable citation spanning two acts, a run's timestamp, etc.) are never allowed to
        // compete with that answer — they live behind the "Details" toggle below instead.
        // Three states, not two: "nothing wrong", "something wrong you can act on", and
        // "something unresolved with no step available". Collapsing the third into either of
        // the others either nags about the unfixable or claims soundness that is not there.
        function _srcHealthBadge(healthy, unresolved = 0) {
            if (!healthy) return '<span class="text-danger"><strong>&#10007;</strong> Not Healthy</span>';
            if (unresolved > 0) {
                return '<span class="text-warning" title="' + unresolved + ' finding(s) are still unresolved, but no automated step is available for them right now. Open Details to see them.">' +
                    '<strong>!</strong> ' + unresolved + ' unresolved</span>';
            }
            return '<span class="text-success"><strong>&#10003;</strong> Healthy</span>';
        }

        // Shows/hides a details region and flips its caret. Used by every check button so
        // "how do I see more" works the same way everywhere.
        function _srcToggleDetail(id) {
            const el = document.getElementById(id);
            if (!el) return;
            const caret = document.getElementById(id + '-caret');
            const showing = el.style.display === 'none';
            el.style.display = showing ? '' : 'none';
            if (caret) caret.className = 'fa ' + (showing ? 'fa-caret-up' : 'fa-caret-down');
        }

        // A link/caret next to the badge that reveals further-detail markup already rendered
        // (but hidden) in the page — nothing is fetched on click.
        function _srcDetailToggleLink(targetId, openByDefault) {
            return '<a href="javascript:void(0)" style="font-size:0.82em" onclick="_srcToggleDetail(\'' + targetId + '\')">' +
                '<i class="fa ' + (openByDefault ? 'fa-caret-up' : 'fa-caret-down') + '" id="' + targetId + '-caret"></i> Details</a>';
        }

        // Reports what this run settled by itself. Read from the server response rather than
        // the cached source list, which is still the pre-check copy at this point.
        function _srcAutoSettleHtml(result) {
            const rejected = (result && result.auto_rejected) || [];
            const restored = (result && result.auto_restored) || [];
            const purged = (result && result.auto_purged) || [];
            const retiredTopics = (result && result.auto_retired_topics) || [];
            if (!rejected.length && !restored.length && !purged.length && !retiredTopics.length) return '';

            let html = '';
            if (retiredTopics.length) {
                html += '<div class="mt-2 mb-1 text-muted"><span class="badge badge-secondary">General guidance</span> ' +
                    retiredTopics.length + ' subject(s) lost their last source here, so this state\'s own text for them was taken out of use (kept in an archive) and the general guidance now applies: ' +
                    escapeHtml(retiredTopics.map(t => String(t.topic_key || '')).join(', ')) + '.</div>';
            }
            if (purged.length) {
                html += '<div class="mt-2 mb-1 text-muted"><span class="badge badge-secondary">Cleaned up</span> ' +
                    purged.length + ' replaced original(s) deleted. Each was replaced by narrower sources more than 30 days ago, every one of those is still in use, and the audit log keeps what each original was and what replaced it.</div>';
            }
            if (rejected.length) {
                html += '<div class="mt-2 mb-1"><span class="badge badge-secondary">Settled</span> <strong>' +
                    rejected.length + ' source(s) set aside automatically.</strong> ' +
                    '<span class="text-muted">Their pages were read and did not contain the cited section, and a replacement search had already found nothing. ' +
                    'Nothing was deleted, general guidance now covers their subjects, and each returns by itself if its page displays the section again.</span>' +
                    rejected.map(function(r) {
                        return '<div class="text-muted" style="font-size:0.95em">• ' + escapeHtml(_srcTruncate(String((r && r.citation) || ''), 90)) + '</div>';
                    }).join('') + '</div>';
            }
            if (restored.length) {
                html += '<div class="mt-2 mb-1"><span class="badge badge-success">Restored</span> <strong>' +
                    restored.length + ' source(s) came back.</strong> ' +
                    '<span class="text-muted">Their pages display the cited section again, so the reason for setting them aside no longer holds.</span>' +
                    restored.map(function(r) {
                        return '<div class="text-muted" style="font-size:0.95em">• ' + escapeHtml(_srcTruncate(String((r && r.citation) || ''), 90)) + '</div>';
                    }).join('') + '</div>';
            }
            return html;
        }

        // Carries the recorded reason in the tooltip. Without it the badge states a conclusion
        // and hides the evidence for it, which for an automatic rejection is the only place the
        // operator can see what was actually tried.
        function _srcRejectedReasonText(s) {
            const reason = String((s && s.admission_rejected_reason) || '').trim();
            const at = String((s && s.admission_rejected_at) || '').trim();
            const auto = String((s && s.admission_rejected_by) || '') === 'auto_exhausted';
            const when = at ? fmtDateText(at) : '';
            return (auto ? 'Set aside automatically' : 'Rejected by a reviewer') +
                (when ? ' on ' + when : '') + '.' +
                (reason ? '\n\n' + reason : '') +
                '\n\nNothing was deleted. Use Review on this card to restore it.';
        }

        function _srcRejectedBadgeHtml(s) {
            if (String((s && s.admission_status) || '') !== 'rejected') return '';
            return ' <span class="badge badge-danger" style="cursor:help" title="' + escapeHtml(_srcRejectedReasonText(s)) + '">Rejected</span>';
        }

        // Renders the saved-source problem report. Kept separate from the button markup so the
        // result pane can be refreshed on its own without re-rendering the whole jurisdiction.
        function _srcIntegrityHtml(result, jKey, safeId) {
            if (!result) return '';
            const counts = result.counts || {};
            const groups = result.groups || [];
            const deferredGroups = result.deferred_groups || [];
            // A rejected source is a resolved decision, not a live integrity finding, so it
            // never appears in groups/deferredGroups above - but that also meant there was no
            // way to see or undo one from this panel at all. "You can restore it at any time"
            // (below) was true only if the operator already knew to open Review on that exact
            // source card; this makes it reachable from the button that surfaced the problem.
            const allRejected = (((_srcAccordionState[jKey] || {}).sources) || [])
                .map((s, i) => ({
                    s,
                    i
                }))
                .filter(x => String((x.s || {}).admission_status || '') === 'rejected');
            // A split original was replaced, not found wanting, so it is not listed as a rejection.
            const rejectedEntries = allRejected.filter(x => String((x.s || {}).admission_rejected_by || '') !== 'auto_split');
            const splitEntries = allRejected.filter(x => String((x.s || {}).admission_rejected_by || '') === 'auto_split');
            const entryHtml = x => '<div class="text-muted" style="font-size:0.95em">• <span style="cursor:help" title="' + escapeHtml(_srcRejectedReasonText(x.s)) + '">' + escapeHtml(_srcTruncate(String(x.s.citation || ''), 90)) + '</span>' +
                ' <button type="button" class="btn btn-link p-0 align-baseline" style="font-size:1em" onclick="_srcJumpToSource(\'' + jKey + '\', ' + x.i + ')">Show me</button>' +
                ' <button type="button" class="btn btn-sm btn-outline-success py-0 px-1 ml-1" style="font-size:0.85em" onclick="_srcRestoreRejected(\'' + jKey + '\', ' + x.i + ')"><i class="fa fa-undo"></i> Restore</button>' +
                '</div>';
            const rejectedHtml = (rejectedEntries.length ? ('<div class="mt-2 mb-1">' +
                    '<span class="badge badge-danger">Rejected</span> <strong>' + rejectedEntries.length + ' source(s)</strong> currently rejected - not used as authority, kept on file, restorable in one click.' +
                    rejectedEntries.map(entryHtml).join('') +
                    '</div>') : '') +
                (splitEntries.length ? ('<details class="mt-2 mb-1 text-muted"><summary style="cursor:pointer">' + splitEntries.length +
                    ' source(s) were replaced by narrower ones, one section each, kept only for the subjects its own text addresses. The originals are kept on file.</summary>' +
                    splitEntries.map(entryHtml).join('') + '</details>') : '');
            const repairSummary = String((_srcAccordionState[jKey] || {}).integrityRepairSummaryHtml || '');
            const repairSummaryHtml = repairSummary ? '<div class="mt-2" style="font-size:0.85em">' + repairSummary + '</div>' : '';
            if (!groups.length && !deferredGroups.length) {
                return repairSummaryHtml + '<div class="mt-2 text-success" style="font-size:0.85em"><strong>✓</strong> No problems found in the saved sources.</div>' + rejectedHtml +
                    '<div style="font-size:0.85em">' + _srcAutoSettleHtml(result) + '</div>';
            }

            let out = repairSummaryHtml + '<div class="mt-2" style="font-size:0.85em">';
            // Informational groups are not problems and must not be counted as such - doing so
            // reported "3 kinds of problem" for a state whose only real issues were two.
            // A law change is excluded for a different reason: the statute moving is the watch
            // doing its job, and nothing on file is defective.
            const problemKinds = groups.filter(g => !['info', 'changed'].includes(String(g.severity || ''))).length;
            // Counted separately so the headline can say "nothing to fix" without also saying
            // "nothing is wrong" when something is.
            const unresolvedKinds = deferredGroups.filter(g => ['blocking', 'review'].includes(String(g.severity || ''))).length;
            // "No problems" beside a pending step read as "nothing to do" while buttons below said otherwise.
            const workRemains = result.acts_confirmed === false || (result.split_candidates || []).length > 0;
            out += '<div class="mb-1">' +
                (problemKinds > 0 ?
                    '<strong>' + problemKinds + ' kind(s) of problem found.</strong> ' :
                    (unresolvedKinds > 0 ?
                        '<strong>No problem has an automated fix available.</strong> ' :
                        (workRemains ?
                            '<strong>Nothing on file is wrong, but work remains below.</strong> ' :
                            '<strong class="text-success">\u2713 No problems found in the saved sources.</strong> '))) +
                ((counts.blocking || 0) > 0 ? '<span class="text-danger">' + counts.blocking + ' should not be relied on yet.</span> ' : '') +
                ((counts.review || 0) > 0 ? '<span class="text-warning">' + counts.review + ' need a look.</span> ' : '') +
                ((counts.changed || 0) > 0 ? '<span class="text-info">' + counts.changed + ' law change(s) to confirm.</span> ' : '') +
                ((counts.info || 0) > 0 ? '<span class="text-muted">' + counts.info + ' noted for information.</span>' : '') +
                '</div>' + rejectedHtml + _srcAutoSettleHtml(result);

            // An unconfirmed state can repair nothing, so the report would otherwise be a list
            // of problems with no action attached to any of them.
            if (result.acts_confirmed === false && jKey) {
                // Never the red health badge: unconfirmed acts are work not yet finished, not a
                // defect in anything on file. It was previously tied to problemKinds, so an
                // unrelated source finding elsewhere in the report decided whether this line
                // accused the state of being unhealthy.
                // Without this, the panel invites the same paid search again immediately after
                // it already ran and failed - measured on us/al, where the last attempt is on
                // record from earlier the same day but nothing here disclosed it.
                const lastSearch = result.acts_last_search ? fmtDateText(result.acts_last_search) : '';
                out += '<div class="border-left pl-2 mb-2" style="border-left-width:3px !important;border-left-color:#999 !important">' +
                    '<div><span class="badge badge-secondary">Not yet confirmed</span> <strong>This state\'s governing acts have not been confirmed yet.</strong></div>' +
                    '<div class="text-muted">Until they are, a search cannot tell one act from another, so the repairs below stay unavailable.</div>' +
                    (lastSearch ?
                        '<div class="text-muted" style="font-size:0.95em">A search already ran on ' + escapeHtml(lastSearch) + ' and could not confirm the acts. Running it again is unlikely to find something new unless the source material has changed.</div>' : '') +
                    '<div class="mt-1">' +
                    '<button type="button" class="btn btn-sm btn-outline-primary" id="confirm-acts-' + safeId + '" ' +
                    'title="Re-reads the passage recorded for each act on its official page. Costs nothing. If no passage is on file, you are then offered a paid search for one." ' +
                    'onclick="_runConfirmJurisdictionActs(\'' + jKey + '\')">' +
                    '<i class="fa fa-magnifying-glass"></i> Confirm this state\'s governing acts</button>' +
                    '</div>' +
                    '<div id="confirm-acts-status-' + safeId + '" class="mt-1"></div>' +
                    '</div>';
            }

            groups.forEach(function(g, gi) {
                const tone = g.severity === 'blocking' ? 'danger' : (g.severity === 'review' ? 'warning' : (g.severity === 'changed' ? 'info' : 'secondary'));
                const groupTopics = Array.isArray(g.topics) ? g.topics : [];
                // A finding with no source_index describes the state as a whole, not a stored
                // source, so counting it as "1 source(s)" pointed the operator at a record
                // that does not exist.
                const aboutSources = (g.examples || []).some(ex => ex && typeof ex === 'object' && Number.isInteger(ex.source_index) && ex.source_index >= 0);
                // Findings are per SUBJECT, so a source covering three subjects raises three.
                // Reporting the finding count as a source count overstated how many records
                // need attention - 9 for 8 on us/ak.
                const shownCount = aboutSources ? (g.source_count || 0) : (g.count || 0);
                // One source can serve several subjects, so the repair button's count differs
                // from the source count; saying both here stops that reading as a contradiction.
                const coverage = (aboutSources && groupTopics.length && groupTopics.length !== shownCount) ?
                    ', covering ' + groupTopics.length + ' subject(s)' : '';
                out += '<div class="border-left pl-2 mb-2" style="border-left-width:3px !important;border-left-color:var(--' + tone + ',#999) !important">' +
                    '<div><span class="badge badge-' + tone + '">' + escapeHtml(g.label || '') + '</span> ' +
                    '<strong>' + shownCount + (aboutSources ? ' source(s)' : ' finding(s)') + coverage + '</strong></div>' +
                    '<div class="text-muted">' + escapeHtml(g.detail || '') + '</div>' +
                    '<div><em>What to do:</em> ' + escapeHtml(g.repair || '') + '</div>';
                (g.examples || []).forEach(function(ex) {
                    const exText = (ex && typeof ex === 'object') ? String(ex.text || '') : String(ex || '');
                    const exIndex = (ex && typeof ex === 'object' && Number.isInteger(ex.source_index) && ex.source_index >= 0) ? ex.source_index : null;
                    out += '<div class="text-muted" style="font-size:0.95em">• ' + escapeHtml(_srcTruncate(exText, 90)) +
                        (exIndex === null ? '' :
                            ' <button type="button" class="btn btn-link p-0 align-baseline" style="font-size:1em" ' +
                            'title="Go to this source in the list below and highlight it." ' +
                            'onclick="_srcJumpToSource(\'' + jKey + '\', ' + exIndex + ')">Show me</button>') +
                        // Stating a remedy without offering it sent the operator hunting through the
                        // source list for a button this panel could simply provide.
                        ((g.code === 'source_text_changed' && exIndex !== null) ?
                            ' <button type="button" class="btn btn-sm btn-outline-info py-0 px-1 ml-1" style="font-size:0.85em" ' +
                            'title="Record that you have read the current wording and accept it as the passage this source is measured against from now on. This does not change the citation or the link." ' +
                            'onclick="_srcAcceptChangedText(\'' + jKey + '\', ' + exIndex + ', this)"><i class="fa fa-check"></i> Accept new text</button>' : '') +
                        '</div>';
                });
                // Offered before the paid repair below, because it costs nothing and fixes
                // the common case where only the link, not the citation, was wrong.
                if ((g.code === 'url_is_contents_page' || g.code === 'alternate_link_failed') && jKey) {
                    out += '<div class="mt-1">' +
                        '<button class="btn btn-sm btn-outline-success" id="integrity-fixlinks-' + safeId + '-' + gi + '" ' +
                        'title="Rebuilds each link from its citation using the link pattern already on record for that site, pointing it at the official page of every section it cites. Free: no AI and no searches. The rebuilt pages are screened straight away to confirm each one shows its section." ' +
                        'onclick="_runFixContentsLinks(\'' + jKey + '\', ' + gi + ')">' +
                        '<i class="fa fa-link"></i> Rebuild these links from the citations (free)</button>' +
                        '<span id="integrity-fixlinks-status-' + safeId + '-' + gi + '" class="text-muted ml-2" style="font-size:0.95em"></span>' +
                        '</div>';
                }
                if (g.repairable && groupTopics.length && jKey) {
                    out += '<div class="mt-1">' +
                        '<button class="btn btn-sm btn-outline-primary" id="integrity-repair-' + safeId + '-' + gi + '" ' +
                        'title="AI searches official sources again for each affected subject, once for each governing act. If a replacement is confirmed on an official page, it is added. If nothing is confirmed and the source\'s own citation could not be validated, that source is rejected rather than left standing as authority — it stays on file, marked Rejected, and can be restored. Uses paid searches." ' +
                        'onclick="_runSourceIntegrityRepair(\'' + jKey + '\', ' + gi + ')">' +
                        '<i class="fa fa-search"></i> Repair these ' + groupTopics.length + ' subject(s) using AI</button>' +
                        '<span id="integrity-repair-status-' + safeId + '-' + gi + '" class="text-muted ml-2" style="font-size:0.95em"></span>' +
                        '</div>';
                }
                const splitCount = Array.isArray(result.split_candidates) ? result.split_candidates.length : 0;
                const firstCheckGroup = groups.findIndex(x => ['citation_spans_acts', 'subjects_unverified'].includes(x.code));
                if (gi === firstCheckGroup && splitCount && jKey) {
                    out += '<div class="mt-1">' +
                        '<button class="btn btn-sm btn-outline-primary" id="integrity-split-' + safeId + '" ' +
                        'title="Reads each cited section on its own official page and keeps it only for the subjects its own text addresses. Uses one small AI check per section and subject; no web searches. The original stays on file, marked Rejected, and can be restored." ' +
                        'onclick="_runSourceSplit(\'' + jKey + '\')">' +
                        '<i class="fa fa-code-branch"></i> Check ' + splitCount + ' source(s) against their subjects using AI</button>' +
                        '<span id="integrity-split-status-' + safeId + '" class="d-block mt-2" style="font-size:0.95em"></span>' +
                        '</div>';
                }
                out += '</div>';
            });

            // Not counted as "problems" and not badge-styled with urgency: these findings are
            // real, but confirming the acts already failed once today, so there is currently
            // no automated next step to point at. Listing them the same way as an actionable
            // problem would misrepresent what the app can do about them right now - this is
            // the quieter, out-of-the-way place for "known, currently unsolvable" instead.
            if (deferredGroups.length) {
                const deferredCount = deferredGroups.reduce((sum, g) => sum + (g.count || 0), 0);
                out += '<details class="mt-2 mb-2" style="color:#6c757d">' +
                    '<summary style="cursor:pointer">' + deferredCount + ' other finding(s) \u2014 not actionable right now</summary>' +
                    '<div class="mt-1 pl-2" style="border-left:3px solid #ced4da">';
                deferredGroups.forEach(function(g) {
                    const groupTopics = Array.isArray(g.topics) ? g.topics : [];
                    const shownCount = (g.source_count || 0) || (g.count || 0);
                    const coverage = (groupTopics.length && groupTopics.length !== shownCount) ?
                        ', covering ' + groupTopics.length + ' subject(s)' : '';
                    out += '<div class="mb-2">' +
                        '<div><span class="badge badge-secondary">Not actionable right now</span> ' +
                        '<strong>' + shownCount + ' source(s)' + coverage + '</strong></div>' +
                        '<div>' + escapeHtml(g.detail || '') + '</div>' +
                        '<div><em>Why nothing is offered:</em> ' + escapeHtml(g.repair || '') + '</div>';
                    (g.examples || []).forEach(function(ex) {
                        const exText = (ex && typeof ex === 'object') ? String(ex.text || '') : String(ex || '');
                        const exIndex = (ex && typeof ex === 'object' && Number.isInteger(ex.source_index) && ex.source_index >= 0) ? ex.source_index : null;
                        out += '<div style="font-size:0.95em">• ' + escapeHtml(_srcTruncate(exText, 90)) +
                            (exIndex === null ? '' :
                                ' <button type="button" class="btn btn-link p-0 align-baseline" style="font-size:1em" ' +
                                'title="Go to this source in the list below and highlight it." ' +
                                'onclick="_srcJumpToSource(\'' + jKey + '\', ' + exIndex + ')">Show me</button>') +
                            '</div>';
                    });
                    out += '</div>';
                });
                out += '</div></details>';
            }

            out += '<div class="text-muted">Nothing is ever deleted. A source whose own citation cannot be validated, after a replacement search has been tried and confirmed nothing, is marked Rejected and stops being used as authority — general guidance is used for its subjects instead, and you can restore it at any time. Presenting a citation that may be the wrong body of law is worse than saying plainly that no local authority is on file.</div>';
            return out + '</div>';
        }

        // Free and offline, so it runs without the cost confirmation the AI repair needs.
        async function _runFixContentsLinks(jKey, groupIndex) {
            const layer = document.getElementById('sourcesLayer').value;
            const safeId = _safeId(jKey);
            const btn = document.getElementById('integrity-fixlinks-' + safeId + '-' + groupIndex);
            const status = document.getElementById('integrity-fixlinks-status-' + safeId + '-' + groupIndex);
            if (btn) btn.disabled = true;
            if (status) status.innerHTML = '<i class="fa fa-spinner fa-spin lp-status-spinner"></i> Rebuilding…';

            try {
                const r = await call('sourceIntegrityFixContentsLinks', {
                    jurisdiction: jKey,
                    layer
                });
                const fixed = Array.isArray(r && r.fixed) ? r.fixed.length : 0;
                if (status) {
                    status.innerHTML = '<span class="' + (fixed ? 'text-success' : 'text-muted') + '">' +
                        escapeHtml(String((r && r.message) || '')) + '</span>';
                }
                if (fixed) {
                    await _loadJurisdictionSources(jKey);
                    _runSourceIntegrityCheck(jKey);
                }
            } catch (e) {
                if (status) {
                    status.innerHTML = '<span class="text-danger">' +
                        escapeHtml(_friendlyActionError('source_save', e && e.message ? e.message : String(e))) + '</span>';
                }
            } finally {
                if (btn) btn.disabled = false;
            }
        }

        // Repairs one subject per request: a group can be dozens of paid searches, and a single
        // long request would risk timing out with no feedback and no record of what was done.
        async function _runSourceIntegrityRepair(jKey, groupIndex) {
            _discoveryFollowJurisdiction(jKey);
            const layer = document.getElementById('sourcesLayer').value;
            const safeId = _safeId(jKey);
            const state = _srcAccordionState[jKey] || (_srcAccordionState[jKey] = {});
            const group = ((state.integrityResult || {}).groups || [])[groupIndex];
            const status = document.getElementById('integrity-repair-status-' + safeId + '-' + groupIndex);
            // A lookup miss previously returned here with zero feedback - indistinguishable
            // from the button doing nothing at all. Report it instead of failing silently.
            if (!group || !Array.isArray(group.topics) || !group.topics.length) {
                if (status) status.innerHTML = '<span class="text-danger">This group is no longer current - run "Check saved sources for problems" again and retry from the fresh result.</span>';
                return;
            }
            if (state.integrityRepairRunning) return;

            const topics = group.topics;

            // The number that matters is searches, not subjects: each subject is searched once
            // per governing act, so a modest-looking list can be three times the spend.
            const passes = Math.max(1, Number((state.integrityResult || {}).search_passes) || 1);
            const place = String(((state.rules || {}).jurisdiction_label) || jKey);
            const scale = passes > 1 ?
                'once for each of the ' + passes + ' acts governing ' + place + ' — about ' + (topics.length * passes) + ' searches' :
                'about ' + topics.length + ' searches';

            // A native confirm() here previously failed silently in embedded/webview browser
            // contexts that block synchronous dialogs - exactly the app's own custom modal
            // (already used by Verify All Sources) exists to avoid.
            const proceed = await _showVerificationWarningDialog({
                title: 'Repair ' + topics.length + ' Subject(s) Using AI',
                message: 'AI will search official sources again for each subject for ' + place + ', ' + scale + '. They are paid searches and this takes a while.\n\n' +
                    'If a replacement is confirmed on an official page, it is added. If nothing is confirmed and a source\'s own citation could not be validated, that source is rejected rather than left standing as authority.\n\n' +
                    'Nothing is deleted: a rejected source stays on file, marked Rejected, and can be restored.',
            });
            if (!proceed) return;

            state.integrityRepairRunning = true;
            const btn = document.getElementById('integrity-repair-' + safeId + '-' + groupIndex);
            if (btn) btn.disabled = true;

            let replaced = 0;
            let unchanged = 0;
            let rejectedCount = 0;
            // Each pass returns its own explanation of what it found. Discarding them was why a
            // finished run looked identical to one that never started: the counts alone cannot
            // say whether nothing was found, nothing was needed, or the search could not run.
            const outcomes = [];
            const startedAt = Date.now();
            try {
                for (let i = 0; i < topics.length; i++) {
                    _srcRenderRepairProgress(status, {
                        index: i,
                        total: topics.length,
                        topic: String(topics[i]),
                        place: place,
                        passes: passes,
                        replaced: replaced,
                        rejected: rejectedCount,
                        startedAt: startedAt,
                    });
                    try {
                        const r = await call('sourceIntegrityRepair', {
                            jurisdiction: jKey,
                            layer,
                            topic_key: topics[i]
                        });
                        if (r && r.repaired) replaced++;
                        else unchanged++;
                        rejectedCount += Array.isArray(r && r.rejected) ? r.rejected.length : 0;
                        outcomes.push({
                            topic: String(topics[i]),
                            repaired: !!(r && r.repaired),
                            added: Array.isArray(r && r.added) ? r.added : [],
                            rejected: Array.isArray(r && r.rejected) ? r.rejected : [],
                            detail: String((r && r.detail) || ''),
                        });
                    } catch (e) {
                        unchanged++;
                        outcomes.push({
                            topic: String(topics[i]),
                            repaired: false,
                            added: [],
                            rejected: [],
                            detail: _friendlyActionError('source_save', e && e.message ? e.message : String(e)),
                        });
                    }
                }
                // Held in state and drawn at the top of the report: the refresh below removes this
                // group's own status line, which erased the summary and repainted the stale report.
                state.integrityRepairSummaryHtml = _srcRepairSummaryHtml({
                    replaced: replaced,
                    unchanged: unchanged,
                    rejected: rejectedCount,
                    outcomes: outcomes,
                    place: place,
                    passes: passes,
                    code: String((group && group.code) || ''),
                    seconds: Math.round((Date.now() - startedAt) / 1000),
                });
                if (replaced || rejectedCount) await _loadJurisdictionSources(jKey);
                state.integrityRepairRunning = false;
                await _runSourceIntegrityCheck(jKey, true);
                // The check repaints only its own pane; the health badge beside the button needs the full redraw.
                _renderJurisdictionBody(jKey);
            } finally {
                state.integrityRepairRunning = false;
                if (btn) btn.disabled = false;
            }
        }

        // One source per request: each split reads several pages and makes several small AI checks.
        async function _runSourceSplit(jKey, opts = {}) {
            _discoveryFollowJurisdiction(jKey);
            const layer = document.getElementById('sourcesLayer').value;
            const safeId = _safeId(jKey);
            const state = _srcAccordionState[jKey] || (_srcAccordionState[jKey] = {});
            const indexes = ((state.integrityResult || {}).split_candidates || []).slice();
            const auto = !!opts.auto;
            const status = document.getElementById('integrity-split-status-' + safeId);
            if (!indexes.length || (!auto && state.integrityRepairRunning)) return '';

            if (!auto) {
                const proceed = await _showVerificationWarningDialog({
                    title: 'Split ' + indexes.length + ' Bundled Source(s) Using AI',
                    message: 'Each cited section is read on its own official page and checked against the subjects its source was filed under, using one small AI check per section and subject. No web searches are made.\n\n' +
                        'A section is kept, as its own source, only for the subjects its text addresses. A subject no section addresses is no longer claimed by that source, and general guidance is used there until a better source is found.\n\n' +
                        'Nothing is deleted: each original stays on file, marked Rejected, and can be restored.',
                });
                if (!proceed) return '';
            }

            state.integrityRepairRunning = true;
            const btn = document.getElementById('integrity-split-' + safeId);
            if (btn) btn.disabled = true;
            const sources = state.sources || [];
            const outcomes = [];
            const startedAt = Date.now();
            try {
                for (let i = 0; i < indexes.length; i++) {
                    const citation = String((sources[indexes[i]] || {}).citation || ('source ' + indexes[i]));
                    const progressText = 'Checking source ' + (i + 1) + ' of ' + indexes.length + ' against its subjects: ' + _srcTruncate(citation, 80);
                    if (auto && typeof opts.onProgress === 'function') opts.onProgress(progressText, i / indexes.length);
                    if (!auto && status) {
                        status.innerHTML = '<span class="text-info"><i class="fa fa-spinner fa-spin verify-spinner lp-status-spinner"></i> ' +
                            escapeHtml(progressText) +
                            ' \u00b7 ' + Math.round((Date.now() - startedAt) / 1000) + 's elapsed \u00b7 leave this tab open</span>' +
                            _renderProgressBar(i / indexes.length);
                    }
                    try {
                        const r = await call('sourceSplitBundled', {
                            jurisdiction: jKey,
                            layer,
                            source_index: indexes[i]
                        });
                        outcomes.push({
                            citation,
                            r: r || {}
                        });
                    } catch (e) {
                        outcomes.push({
                            citation,
                            r: {
                                split: false,
                                detail: _friendlyActionError('source_save', e && e.message ? e.message : String(e))
                            }
                        });
                    }
                }

                const done = outcomes.filter(o => o.r.split);
                const added = [].concat(...done.map(o => o.r.added || []));
                let html = '<div><strong>Checked ' + outcomes.length + ' source(s) against their subjects.</strong> ' +
                    (done.length ? done.length + ' were replaced by ' + added.length + ' narrower source(s), one section each, kept only for the subjects its own text addresses; the originals are kept on file. ' :
                        'Every subject held up, so nothing was changed. ') +
                    '<span class="text-muted">(' + Math.round((Date.now() - startedAt) / 1000) + 's)</span></div>' +
                    '<details class="mt-1"><summary style="cursor:pointer">What happened to each source</summary><div class="mt-1 pl-2" style="border-left:3px solid rgba(0,0,0,.15)">';
                outcomes.forEach(function(o) {
                    html += '<div class="mb-2"><div><strong>' + escapeHtml(_srcTruncate(o.citation, 120)) + '</strong></div>';
                    if (o.r.split) {
                        html += '<div style="font-size:0.95em">' + ((o.r.added || []).length ? 'Kept as: ' + escapeHtml((o.r.added || []).join('; ')) : 'No section addresses its subjects, so it is no longer used as authority for them.') + '</div>';
                        if ((o.r.uncovered || []).length) html += '<div class="text-muted" style="font-size:0.9em">No section addresses: ' + escapeHtml(o.r.uncovered.join(', ')) + '</div>';
                    } else {
                        html += '<div class="text-muted" style="font-size:0.95em">Left as it was. ' + escapeHtml(String(o.r.detail || '')) + '</div>';
                    }
                    html += '</div>';
                });
                html += '</div></details>';
                if (auto) return html;
                state.integrityRepairSummaryHtml = '<div class="alert ' + (done.length ? 'alert-success' : 'alert-secondary') + ' mb-0 py-2 px-3">' + html +
                    '<div class="mt-2 text-muted" style="font-size:0.95em">The report below has been refreshed to reflect this split.</div></div>';

                if (done.length) await _loadJurisdictionSources(jKey);
                state.integrityRepairRunning = false;
                await _runSourceIntegrityCheck(jKey, true);
                _renderJurisdictionBody(jKey);
                return html;
            } finally {
                state.integrityRepairRunning = false;
                if (btn) btn.disabled = false;
            }
        }

        /** Progress for a run of paid searches, sized to be noticed while it is happening. */
        function _srcRenderRepairProgress(status, p) {
            if (!status) return;
            const done = p.index;
            const pct = p.total ? Math.round((done / p.total) * 100) : 0;
            const elapsed = Math.max(0, Math.round((Date.now() - p.startedAt) / 1000));
            const perItem = done > 0 ? elapsed / done : 0;
            const remaining = done > 0 ? Math.round(perItem * (p.total - done)) : 0;

            const tally = [];
            if (p.replaced) tally.push(p.replaced + ' replaced so far');
            if (p.rejected) tally.push(p.rejected + ' rejected so far');

            status.className = 'd-block mt-2';
            status.innerHTML =
                '<div class="alert alert-info mb-0 py-2 px-3" style="border-left:5px solid #17a2b8">' +
                '<div class="d-flex align-items-center">' +
                '<i class="fa fa-spinner fa-spin lp-status-spinner-xl" style="color:#17a2b8"></i>' +
                '<div style="flex:1">' +
                '<div><strong>Searching ' + (done + 1) + ' of ' + p.total + '</strong>' +
                (p.passes > 1 ? ' <span class="text-muted">· ' + p.passes + ' acts per subject, so about ' +
                    (p.total * p.passes) + ' searches for ' + escapeHtml(p.place) + '</span>' : '') +
                '</div>' +
                '<div style="font-size:0.95em">Now searching: <strong>' + escapeHtml(_srcTruncate(p.topic, 60)) + '</strong></div>' +
                '<div class="progress mt-1" style="height:8px">' +
                '<div class="progress-bar progress-bar-striped progress-bar-animated" role="progressbar" style="width:' + pct + '%"></div>' +
                '</div>' +
                '<div class="text-muted mt-1" style="font-size:0.9em">' +
                elapsed + 's elapsed' +
                (remaining ? ' · roughly ' + remaining + 's left' : '') +
                (tally.length ? ' · ' + tally.join(' · ') : '') +
                ' · leave this tab open' +
                '</div>' +
                '</div></div></div>';
        }

        /**
         * What the run actually did, including the reasons.
         *
         * A repair that confirms nothing is a normal, common result, so it is reported as an
         * outcome rather than left to look like a failure. The per-subject reasons are grouped
         * because they repeat: twenty subjects usually share one explanation.
         */
        function _srcRepairSummaryHtml(s) {
            const tone = s.replaced ? 'alert-success' : (s.rejected ? 'alert-warning' : 'alert-secondary');
            const parts = [s.replaced + ' replaced', s.unchanged + ' left as they were'];
            if (s.rejected) parts.push(s.rejected + ' source(s) rejected as unvalidated');

            const reasons = {};
            (s.outcomes || []).forEach(function(o) {
                const key = o.detail || 'No explanation was returned.';
                (reasons[key] = reasons[key] || []).push(o.topic);
            });

            let body = '<div class="alert ' + tone + ' mb-0 py-2 px-3">' +
                '<div><strong>Repair finished.</strong> ' + escapeHtml(parts.join(', ')) + '.' +
                ' <span class="text-muted">(' + s.seconds + 's)</span></div>';

            if (!s.replaced && !s.rejected) {
                body += '<div class="mt-1" style="font-size:0.95em">Nothing was changed. That usually means no replacement could be confirmed on an official page, ' +
                    'so the sources already on file were kept rather than swapped for something unverified.</div>';
            }

            // This count does not fall when the repair succeeds, and an operator who is not
            // told that will keep paying for the same run. The finding belongs to the ORIGINAL
            // record, which a repair deliberately leaves in place; a newly added source carries
            // its act, but the older one still does not, so it keeps reporting.
            if (s.code === 'act_not_recorded' && !s.rejected) {
                body += '<div class="mt-2" style="font-size:0.95em"><strong>Expect this count to stay the same.</strong> ' +
                    'It counts the original records, which are kept on file rather than replaced. ' +
                    'Any source added above is recorded against its act; the earlier record still is not, and it keeps reporting until someone reviews or rejects it. ' +
                    'Running this again will not lower the number.</div>';
            }

            body += '<details class="mt-2"><summary style="cursor:pointer">Why, subject by subject</summary><div class="mt-1 pl-2" style="border-left:3px solid rgba(0,0,0,.15)">';
            Object.keys(reasons).forEach(function(reason) {
                const list = reasons[reason];
                body += '<div class="mb-2"><div><strong>' + list.length + ' subject(s)</strong></div>' +
                    '<div style="font-size:0.95em">' + escapeHtml(reason) + '</div>' +
                    '<div class="text-muted" style="font-size:0.9em">' +
                    escapeHtml(list.slice(0, 8).join(', ')) + (list.length > 8 ? ', …' : '') + '</div></div>';
            });
            body += '</div></details>';

            const added = [];
            (s.outcomes || []).forEach(function(o) {
                (o.added || []).forEach(function(c) {
                    if (c) added.push(c);
                });
            });
            if (added.length) {
                body += '<div class="mt-2"><strong>Sources added:</strong><div style="font-size:0.95em">' +
                    added.slice(0, 12).map(function(c) {
                        return '• ' + escapeHtml(String(c));
                    }).join('<br>') +
                    (added.length > 12 ? '<br><span class="text-muted">…and ' + (added.length - 12) + ' more</span>' : '') +
                    '</div></div>';
            }

            body += '<div class="mt-2 text-muted" style="font-size:0.95em">The report below has been refreshed to reflect this repair.</div>' +
                '</div>';
            return body;
        }

        // Free first, paid only on a second press. Re-reading the proof already on file costs
        // nothing and finishes the job for any state that has some, so spending is never the
        // opening move, and the cost is stated before it is authorised.
        async function _runConfirmJurisdictionActs(jKey, withSearch = false) {
            _discoveryFollowJurisdiction(jKey);
            const safeId = _safeId(jKey);
            const state = _srcAccordionState[jKey] || (_srcAccordionState[jKey] = {});
            if (state.confirmActsRunning) return;

            if (withSearch && !confirm('This will search official sources for the passage in each act that says which associations it governs, using paid searches.\n\nNothing is deleted, and the acts on record are not changed.\n\nContinue?')) return;

            state.confirmActsRunning = true;
            const btn = document.getElementById('confirm-acts-' + safeId);
            const status = document.getElementById('confirm-acts-status-' + safeId);
            if (btn) btn.disabled = true;

            // Reuses the same progress file the interactive source search already polls, so
            // a multi-minute run reads as "here is what it is doing right now", not a static
            // message the whole time.
            const progressId = withSearch ? ('rac_' + Date.now().toString(36) + '_' + Math.random().toString(36).slice(2, 8)) : '';
            let progressTimer = null;
            // clearInterval() stops FUTURE polls but cannot cancel one already awaiting a
            // response. Without this flag that in-flight poll resolves after the final result
            // is painted and overwrites it with a spinner nothing ever clears again.
            let progressStopped = false;
            if (status) {
                status.innerHTML = withSearch ?
                    ('<img src="<?php echo $url_path_kit_images; ?>processing.gif" width="32" height="32" alt="" style="vertical-align:middle;margin-right:12px"> <span class="lp-long-op-status">Searching official sources\u2026</span>') :
                    ('<i class="fa fa-spinner fa-spin lp-status-spinner"></i> Checking the proof already on file…');
            }
            if (progressId) {
                progressTimer = setInterval(async () => {
                    try {
                        const progressData = await call('getSourceDiscoveryProgress', {
                            progress_id: progressId
                        });
                        if (progressStopped) return;
                        const progress = progressData && progressData.progress ? progressData.progress : {};
                        if (!status || !progress.activity) return;
                        const total = Number(progress.total || 0);
                        const processed = Number(progress.processed || 0);
                        const countText = total > 0 ? (' (' + processed + ' of ' + total + ')') : '';
                        status.innerHTML = '<img src="<?php echo $url_path_kit_images; ?>processing.gif" width="32" height="32" alt="" style="vertical-align:middle;margin-right:12px"> ' +
                            '<span class="lp-long-op-status">' + escapeHtml(String(progress.activity)) + countText + '</span>';
                    } catch (_) {}
                }, 1200);
            }

            try {
                const r = await call('confirmJurisdictionActs', {
                    jurisdiction: jKey,
                    search: withSearch ? 1 : 0,
                    progress_id: progressId
                });
                const confirmed = !!(r && r.confirmed);
                // The enclosing card already carries a "Not yet confirmed" badge and the date of
                // the last search, so repeating both here put the same fact on screen twice in
                // two different date formats. Only success adds a badge, because only success
                // changes what the card above it says.
                let html = confirmed ?
                    '<div>' + _srcHealthBadge(true) + ' ' + escapeHtml(String((r && r.message) || '')) + '</div>' :
                    '<div>' + escapeHtml(String((r && r.message) || '')) + '</div>';
                ((r && r.reasons) || []).forEach(function(reason) {
                    html += '<div class="text-muted" style="font-size:0.95em">• ' + escapeHtml(String(reason)) + '</div>';
                });
                // The search's own output was previously captured but never shown - the
                // literal cause of "no indication of what was done".
                if (r && r.search_log) {
                    html += '<details class="mt-1"><summary style="cursor:pointer">What the search found</summary>' +
                        '<pre style="white-space:pre-wrap;font-size:0.82em;background:#f8f9fa;border:1px solid #e2e2e2;border-radius:4px;padding:8px;margin-top:4px;max-height:320px;overflow:auto">' +
                        escapeHtml(String(r.search_log)) + '</pre></details>';
                }
                if (!confirmed && !withSearch) {
                    html += '<div class="mt-1"><button type="button" class="btn btn-sm btn-outline-primary" ' +
                        'onclick="_runConfirmJurisdictionActs(\'' + jKey + '\', true)">' +
                        '<i class="fa fa-search"></i> Search official sources for the missing proof</button></div>';
                } else if (!confirmed && withSearch) {
                    // The honest answer is "nothing left to click," not silence — silence reads
                    // as a bug, an explicit dead end reads as a completed diagnosis.
                    html += '<div class="text-muted mt-1" style="font-size:0.95em">No further automated step is available right now. This will only change if the underlying source material changes — revisit later if the law is amended.</div>';
                }
                if (status) status.innerHTML = html;
                if (r && r.confirmed) _runSourceIntegrityCheck(jKey);
            } catch (e) {
                if (status) {
                    status.innerHTML = '<div>' + _srcHealthBadge(false) + ' The acts could not be confirmed: ' +
                        escapeHtml(String((e && e.message) || e)) + '</div>';
                }
            } finally {
                progressStopped = true;
                if (progressTimer) clearInterval(progressTimer);
                state.confirmActsRunning = false;
                if (btn) btn.disabled = false;
            }
        }

        async function _runSourceIntegrityCheck(jKey, keepRepairSummary = false) {
            const layer = document.getElementById('sourcesLayer').value;
            const safeId = _safeId(jKey);
            const state = _srcAccordionState[jKey] || (_srcAccordionState[jKey] = {});
            if (state.integrityRunning) return;
            state.integrityRunning = true;
            if (!keepRepairSummary) delete state.integrityRepairSummaryHtml;

            const btn = document.getElementById('integrity-check-' + safeId);
            const pane = document.getElementById('integrity-result-' + safeId);
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<i class="fa fa-spinner fa-spin verify-spinner"></i> Checking…';
            }

            try {
                const r = await call('sourceIntegrityCheck', {
                    jurisdiction: jKey,
                    layer
                });
                state.integrityResult = r || null;
                if (pane) pane.innerHTML = _srcIntegrityHtml(state.integrityResult, jKey, safeId);
            } catch (e) {
                if (pane) pane.innerHTML = '<div class="mt-2 text-danger" style="font-size:0.85em">The check could not be completed: ' + escapeHtml(String((e && e.message) || e)) + '</div>';
            } finally {
                state.integrityRunning = false;
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = '<i class="fa fa-clipboard-list"></i> Check saved sources for problems';
                }
                // Without this, the Review Status table's Health pill for this jurisdiction
                // keeps showing whatever it said before this check ran, since that table is a
                // separate view with its own cached snapshot — it never watches this accordion.
                _loadJurisdictionHealth([{
                    jurisdiction: jKey
                }]);
            }
            return state.integrityResult || null;
        }

        // The single "Check saved sources for problems" button an admin actually clicks: runs
        // all three free checks in the order each one needs fresh data from the last (screen
        // pages, then judge relevance from that page text, then read the stored records last so
        // its report reflects what the first two steps just found) and ends in one verdict,
        // instead of three separately-timestamped partial answers.
        async function _runFullSourceHealthCheck(jKey) {
            _discoveryFollowJurisdiction(jKey);
            const safeId = _safeId(jKey);
            const state = _srcAccordionState[jKey] || (_srcAccordionState[jKey] = {});
            if (state.fullCheckRunning) return;
            if (!Array.isArray(state.sources) || !state.sources.length) {
                await _loadJurisdictionSources(jKey);
            }
            if (!Array.isArray(state.sources) || !state.sources.length) {
                alert('No sources are configured for ' + jKey + ' in this level. Add at least one source before running a health check.');
                return;
            }
            state.fullCheckRunning = true;
            _renderJurisdictionBody(jKey);

            // The three sub-checks already write their own rich, live progress into their
            // (now-collapsed) advanced-section status elements — mirroring that text here
            // instead of recomputing it keeps this line accurate for free and avoids two
            // progress-reporting code paths drifting apart.
            const mirrorStatus = () => {
                const target = document.getElementById('full-check-status-' + safeId);
                if (!target) return;
                if (state.autoStepText) {
                    target.innerHTML = '<span class="text-info"><i class="fa fa-spinner fa-spin verify-spinner lp-status-spinner"></i> ' + escapeHtml(state.autoStepText) +
                        ' \u00b7 leave this tab open</span>' + (state.autoStepFraction !== null ? _renderProgressBar(state.autoStepFraction) : '');
                } else if (state.linkCheckRunning) {
                    const src = document.getElementById('link-check-status-' + safeId);
                    target.innerHTML = (src && src.innerHTML.trim()) ? src.innerHTML :
                        '<span class="text-info"><i class="fa fa-spinner fa-spin verify-spinner lp-status-spinner"></i> Screening source pages…</span>';
                } else if (_isCheckRunningAll(jKey)) {
                    const src = document.getElementById('verify-status-' + safeId) || document.getElementById('verify-all-status-pane-' + safeId);
                    target.innerHTML = (src && src.innerHTML.trim()) ? src.innerHTML :
                        '<span class="text-info"><i class="fa fa-spinner fa-spin verify-spinner lp-status-spinner"></i> Verifying source relevance…</span>';
                } else if (state.integrityRunning) {
                    target.innerHTML = '<span class="text-info"><i class="fa fa-spinner fa-spin verify-spinner lp-status-spinner"></i> Reading the stored records…</span>';
                } else {
                    target.innerHTML = '<span class="text-info"><i class="fa fa-spinner fa-spin verify-spinner lp-status-spinner"></i> Starting…</span>';
                }
            };
            mirrorStatus();
            const mirrorTimer = setInterval(mirrorStatus, 400);

            try {
                await _runCheckSourceLinks(jKey);
                await _runJurisdictionCheck(jKey, {
                    skipConfirm: true,
                    suppressAlert: true
                });
                await _runSourceIntegrityCheck(jKey);
                await _srcRunAutomaticFixes(jKey);
            } catch (e) {
                const btn = document.getElementById('integrity-check-' + safeId);
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = '<i class="fa fa-clipboard-list"></i> Check saved sources for problems';
                }
                alert('The combined health check could not finish: ' + escapeHtml(String((e && e.message) || e)));
            } finally {
                clearInterval(mirrorTimer);
                state.autoStepText = '';
                state.fullCheckRunning = false;
                _renderJurisdictionBody(jKey);
            }
        }

        /**
         * The steps the report would otherwise ask a person to click, run as part of the check.
         * Each paid step is recorded server-side and never repeated for unchanged inputs: the
         * acts search runs once per act (and the general search once per state), and each
         * bundled source is split at most once.
         */
        async function _srcRunAutomaticFixes(jKey) {
            const state = _srcAccordionState[jKey] || (_srcAccordionState[jKey] = {});
            const done = [];
            const setStep = (text, fraction = null) => {
                state.autoStepText = text;
                state.autoStepFraction = fraction;
            };

            if ((state.integrityResult || {}).acts_confirmed === false) {
                setStep('Confirming this state\'s governing acts\u2026');
                const progressId = 'rac_' + Date.now().toString(36) + '_' + Math.random().toString(36).slice(2, 8);
                let polling = true;
                const poll = setInterval(async () => {
                    try {
                        const p = ((await call('getSourceDiscoveryProgress', {
                            progress_id: progressId
                        })) || {}).progress || {};
                        if (polling && p.activity) setStep('Confirming this state\'s governing acts: ' + String(p.activity));
                    } catch (_) {}
                }, 1500);
                try {
                    const r = await call('confirmJurisdictionActs', {
                        jurisdiction: jKey,
                        search: 1,
                        auto: 1,
                        progress_id: progressId
                    });
                    let line = '<div>' + (r && r.confirmed ? '<strong>Governing acts confirmed.</strong> ' : '<strong>Governing acts: not yet confirmed.</strong> ') +
                        escapeHtml(String((r && r.message) || '')) + '</div>';
                    if (r && r.search_log) {
                        line += '<details class="mt-1"><summary style="cursor:pointer">What the search found</summary>' +
                            '<pre style="white-space:pre-wrap;font-size:0.82em;background:#f8f9fa;border:1px solid #e2e2e2;border-radius:4px;padding:8px;margin-top:4px;max-height:320px;overflow:auto">' +
                            escapeHtml(String(r.search_log)) + '</pre></details>';
                    }
                    done.push(line);
                } catch (e) {
                    done.push('<div class="text-danger">Confirming the governing acts could not finish: ' + escapeHtml(String((e && e.message) || e)) + '</div>');
                } finally {
                    polling = false;
                    clearInterval(poll);
                }
                await _runSourceIntegrityCheck(jKey, true);
            }

            if (((state.integrityResult || {}).split_candidates || []).length) {
                const html = await _runSourceSplit(jKey, {
                    auto: true,
                    onProgress: setStep
                });
                if (html) done.push(html);
            }

            setStep('');
            if (!done.length) return;
            state.integrityRepairSummaryHtml = '<div class="alert alert-info mb-0 py-2 px-3"><div class="mb-1"><strong>Done automatically as part of this check:</strong></div>' +
                done.map(h => '<div class="mb-2">' + h + '</div>').join('') + '</div>';
            await _loadJurisdictionSources(jKey);
            await _runSourceIntegrityCheck(jKey, true);
        }


        async function _runCheckSourceLinks(jKey, options = {}) {
            const layer = document.getElementById('sourcesLayer').value;
            const safeId = _safeId(jKey);
            const state = _srcAccordionState[jKey] || (_srcAccordionState[jKey] = {});
            const sources = Array.isArray(state.sources) ? state.sources : [];
            if (!sources.length || state.linkCheckRunning) return;

            const startIndex = Number.isInteger(options.resumeFrom) ? options.resumeFrom : 0;
            state.linkCheckRunning = true;
            state.linkCheckPauseRequested = false;
            const controller = new AbortController();
            _linkCheckAbortControllers[jKey] = controller;
            const btn = document.getElementById('link-check-' + safeId);
            const status = document.getElementById('link-check-status-' + safeId);
            const pauseBtn = document.getElementById('link-check-pause-' + safeId);
            const stopBtn = document.getElementById('link-check-stop-' + safeId);
            const yBefore = window.scrollY || 0;
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<i class="fa fa-spinner fa-spin verify-spinner"></i> Screening…';
            }
            if (pauseBtn) {
                pauseBtn.style.display = '';
                pauseBtn.disabled = false;
                pauseBtn.innerHTML = '<i class="fa fa-pause"></i> Pause';
            }
            if (stopBtn) stopBtn.style.display = '';

            const total = sources.length;
            const summary = (startIndex > 0 && state.linkCheckSummary) ? Object.assign({}, state.linkCheckSummary) : {};
            const started = Date.now();
            let checkedAt = state.linkCheckAt || '';
            let stoppedAt = null;
            let stopReason = '';

            try {
                for (let i = startIndex; i < total; i++) {
                    if (state.linkCheckPauseRequested) {
                        stoppedAt = i;
                        stopReason = 'paused';
                        break;
                    }

                    const citation = _srcTruncate(sources[i] && sources[i].citation, 60) || ('source ' + (i + 1));
                    const elapsed = _formatElapsed(Date.now() - started);
                    if (status) {
                        status.innerHTML = '<span class="text-info"><i class="fa fa-spinner fa-spin verify-spinner lp-status-spinner"></i> Screening ' +
                            (i + 1) + ' of ' + total + ': ' + escapeHtml(citation) + '… <span class="text-muted">' + escapeHtml(elapsed) + '</span></span>' +
                            _renderProgressBar(i / total);
                    }

                    let r;
                    try {
                        r = await call('checkSourceLinks', {
                            jurisdiction: jKey,
                            layer,
                            source_indexes: [i],
                        }, {
                            signal: controller.signal
                        });
                    } catch (e) {
                        if (String(e && e.name || '') === 'AbortError') {
                            stoppedAt = i;
                            stopReason = 'stopped';
                            break;
                        }
                        throw e;
                    }
                    checkedAt = r.checked_at || checkedAt;

                    const res = (r.results || [])[0];
                    if (res && sources[i]) {
                        sources[i].link_status = res.status;
                        sources[i].link_status_detail = res.detail;
                        sources[i].link_checked_at = checkedAt;
                        // Mirrors checkSourceLinks() on the backend: a failed screening
                        // invalidates any prior relevance stamp, since that stamp was
                        // computed from page text this screening just proved unavailable
                        // or stale. Without this, "Verified Today"/"Current" stayed stuck
                        // on a source this same run just flagged as broken.
                        if (res.status !== 'ok') {
                            delete sources[i].last_verified;
                            delete sources[i].last_verified_method;
                            _clearSessionVerifiedSource(jKey, i);
                        }
                        summary[res.status] = (summary[res.status] || 0) + 1;
                        _srcPatchSourceLinkBadge(jKey, i, sources[i]);
                    }

                    if (status) {
                        const tally = _srcLinkSummaryText(summary);
                        status.innerHTML = '<span class="text-info"><i class="fa fa-spinner fa-spin verify-spinner lp-status-spinner"></i> Screened ' +
                            (i + 1) + ' of ' + total + (tally ? ' — ' + escapeHtml(tally) : '') + '</span>' +
                            _renderProgressBar((i + 1) / total);
                    }
                }

                state.linkCheckSummary = summary;
                if (stoppedAt !== null) {
                    state.linkCheckPausedAt = stoppedAt;
                    state.linkCheckAt = checkedAt || state.linkCheckAt || '';
                    if (status) {
                        status.innerHTML = '<span class="text-warning"><i class="fa fa-pause-circle"></i> ' +
                            (stopReason === 'paused' ? 'Paused' : 'Stopped') + ' after ' + stoppedAt + ' of ' + total +
                            '. Resume to continue from here.</span>';
                    }
                } else {
                    state.linkCheckPausedAt = null;
                    state.linkCheckAt = checkedAt || new Date().toISOString();
                    // A fresh run's own findings should surface even if a stale alert was
                    // dismissed earlier this session; the banner itself is now always derived
                    // live from current sources (see _renderJurisdictionBody), not from this run.
                    state.linkCheckAlertDismissed = false;
                }
                window.scrollTo(0, yBefore);
            } catch (e) {
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = '<i class="fa fa-link"></i> Screen source pages';
                }
                if (status) status.innerHTML = '<span class="text-danger">' + escapeHtml(_friendlyActionError('check_source_links', e.message)) + '</span>';
            } finally {
                state.linkCheckRunning = false;
                state.linkCheckPauseRequested = false;
                delete _linkCheckAbortControllers[jKey];
                _renderJurisdictionBody(jKey);
                _loadJurisdictionHealth([{
                    jurisdiction: jKey
                }]);
            }
        }

        // Pause finishes whatever request is already in flight, then stops before the next one.
        function _pauseCheckSourceLinks(jKey) {
            const state = _srcAccordionState[jKey];
            if (!state || !state.linkCheckRunning) return;
            state.linkCheckPauseRequested = true;
            const pauseBtn = document.getElementById('link-check-pause-' + _safeId(jKey));
            if (pauseBtn) {
                pauseBtn.disabled = true;
                pauseBtn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Pausing…';
            }
        }

        // Stop aborts the in-flight request immediately, unlike Pause which lets it finish.
        function _stopCheckSourceLinks(jKey) {
            const controller = _linkCheckAbortControllers[jKey];
            if (controller) controller.abort();
        }

        function _srcRestartLinkCheck(jKey) {
            const state = _srcAccordionState[jKey];
            if (!state) return;
            state.linkCheckPausedAt = null;
            state.linkCheckSummary = null;
            _renderJurisdictionBody(jKey);
        }

        async function _loadCheckResults(jKey, openPanel = false) {
            const layer = document.getElementById('sourcesLayer').value;
            const state = _srcAccordionState[jKey] || (_srcAccordionState[jKey] = {});
            try {
                const requestedContextKey = _getCheckContextKey(jKey);
                let loadedFallbackContextKey = '';
                let data = await call('getCheckResults', {
                    jurisdiction: jKey,
                    layer,
                    context_key: requestedContextKey,
                    limit: 1000
                });

                // If no results are found for the current context key (common after
                // app restart when prior runs were saved under a different context),
                // probe common alternatives and adopt the first that exists.
                if (!data.exists) {
                    // No fallback probing: the selected context should remain explicit.
                }

                state.checkRun = data.exists ? data : {
                    exists: false,
                    run_id: '',
                    checked_at: '',
                    records: []
                };

                const langLoadNote = document.getElementById('ecLangLoadNote');
                if (langLoadNote) {
                    langLoadNote.textContent = loadedFallbackContextKey ?
                        ('Loaded saved review results from context: ' + loadedFallbackContextKey) :
                        '';
                }

                _renderJurisdictionBody(jKey);
                if (openPanel) {
                    const stateAfter = _srcAccordionState[jKey] || {};
                    if (stateAfter.activeSourcePanel !== undefined && stateAfter.activeSourcePanel !== null) {
                        _showSourceResults(jKey, stateAfter.activeSourcePanel, true);
                    } else {
                        _showCheckPanel(jKey, true);
                    }
                }
            } catch (e) {
                alert(_friendlyActionError('check_results', e.message));
            }
        }

        async function _runJurisdictionCheck(jKey, options = {}) {
            const skipConfirm = !!(options && options.skipConfirm);
            const suppressAlert = !!(options && options.suppressAlert);
            if (_isCheckRunning(jKey)) return;
            if (!_srcAccordionState[jKey] || !Array.isArray(_srcAccordionState[jKey].sources)) {
                await _loadJurisdictionSources(jKey);
            }
            const preState = _srcAccordionState[jKey] || {};
            const preSources = Array.isArray(preState.sources) ? preState.sources : [];
            if (preSources.length === 0) {
                alert('No sources are configured for ' + jKey + ' in this level. Add at least one source before running verification.');
                return;
            }
            if (!skipConfirm) {
                const proceed = await _confirmVerifyRun(jKey, 'all');
                if (!proceed) return;
            }
            const layer = document.getElementById('sourcesLayer').value;
            const currentContextKey = _getCheckContextKey(jKey);

            let forceRun = true;
            try {
                const existing = await call('getCheckResults', {
                    jurisdiction: jKey,
                    layer,
                    context_key: currentContextKey,
                    limit: 1
                });
                const hasResumableRun = !!(existing && existing.exists &&
                    existing.status && existing.status !== 'completed' &&
                    String(existing.category || '') === 'all');
                if (hasResumableRun) {
                    const resumeChoice = await _showVerifyAllResumeDialog(existing);
                    if (resumeChoice === 'cancel') return;
                    forceRun = resumeChoice === 'restart';
                }
            } catch (e) {
                // If preflight fails, fall back to restart behavior.
                forceRun = true;
            }

            const controller = new AbortController();
            let timedOut = false;
            let timeoutReason = '';
            const startedAt = Date.now();
            const idleTimeoutMs = 25 * 60 * 1000; // no progress for 25 minutes
            const absoluteTimeoutMs = 90 * 60 * 1000; // hard cap 90 minutes
            const pollIntervalMs = 8000;
            let lastProgressAt = Date.now();
            let lastProcessed = -1;
            let lastUpdatedAt = '';
            let pollInFlight = false;
            const progressWatchdogId = setInterval(async () => {
                if (pollInFlight || timedOut) return;
                pollInFlight = true;
                try {
                    const snapshot = await call('getCheckResults', {
                        jurisdiction: jKey,
                        layer,
                        context_key: currentContextKey,
                        limit: 1
                    });
                    const processed = Number(snapshot && snapshot.processed_count || 0);
                    const updatedAt = String(snapshot && snapshot.updated_at || '');
                    const state = _srcAccordionState[jKey] || (_srcAccordionState[jKey] = {});
                    state.checkRunProgress = {
                        processed_count: processed,
                        total_count: Number(snapshot && snapshot.total_count || 0),
                        updated_at: updatedAt,
                        stage_counts: snapshot && snapshot.stage_counts ? snapshot.stage_counts : {},
                        checked_at: String(snapshot && snapshot.checked_at || ''),
                        status: String(snapshot && snapshot.status || ''),
                        current_activity: (snapshot && snapshot.current_activity && typeof snapshot.current_activity === 'object') ? snapshot.current_activity : null,
                    };
                    if (processed > lastProcessed || (updatedAt !== '' && updatedAt !== lastUpdatedAt)) {
                        lastProgressAt = Date.now();
                    }
                    if (processed > lastProcessed) {
                        lastProcessed = processed;
                    }
                    if (updatedAt !== '') {
                        lastUpdatedAt = updatedAt;
                    }
                } catch (ignore) {
                    // Non-fatal: watchdog should not fail run on transient read errors.
                } finally {
                    pollInFlight = false;
                }

                const now = Date.now();
                const elapsed = now - startedAt;
                if (elapsed >= absoluteTimeoutMs) {
                    timedOut = true;
                    timeoutReason = 'absolute';
                    controller.abort();
                    return;
                }

                const idleFor = now - lastProgressAt;
                if (idleFor >= idleTimeoutMs) {
                    timedOut = true;
                    timeoutReason = 'idle';
                    controller.abort();
                }
            }, pollIntervalMs);
            _checkAbortControllers[jKey] = controller;
            _setCheckRunning(jKey, true, 'all', null);
            let postRunMessage = '';
            try {
                // Source verification is a distinct concern from language
                // synthesis: this checks source relevance only (fast, no AI
                // calls, no generated text). Use "Generate Jurisdiction-aligned
                // Language" to synthesize Adaptive Topic text once relevance has
                // been checked.
                const r = await call('runSourceValidityCheck', {
                    jurisdiction: jKey,
                    layer,
                    context_key: currentContextKey,
                    force: forceRun,
                    run_mode: 'evidence_only',
                    verify_all: true
                }, {
                    signal: controller.signal
                });
                const count = (r.record_count || 0);
                if (count > 0) {
                    const stateBeforeReload = _srcAccordionState[jKey] || {};
                    const sourceCount = Array.isArray(stateBeforeReload.sources) ? stateBeforeReload.sources.length : 0;
                    _markSessionVerifiedSources(jKey, Array.from({
                        length: sourceCount
                    }, (_, idx) => idx), 'ai');
                    // Stamp all source timestamps in parallel, then reload UI.
                    await Promise.all([
                        _stampVerifiedDatesAfterRun(jKey, 'all', null),
                        _loadJurisdictionSources(jKey).then(() => _loadCheckResults(jKey, true)),
                    ]);
                } else {
                    await _loadJurisdictionSources(jKey);
                    await _loadCheckResults(jKey, true);
                }
                if (count === 0) {
                    postRunMessage = 'Relevance check completed but found 0 matches.\n\nNo sources were auto-marked verified in this run. Use Mark reviewed (manual) only after manual source review.';
                } else {
                    postRunMessage = 'Relevance check complete. ' + count + ' source-topic matches were recorded. Next: open the Topics tab, run Generate Jurisdiction-aligned Language, then review and approve drafts there.';
                }
            } catch (e) {
                if (String(e && e.name || '') === 'AbortError') {
                    if (timedOut) {
                        if (timeoutReason === 'idle') {
                            postRunMessage = 'Verification paused after no detected progress for 25 minutes. Your saved progress is preserved; choose Resume on the next run to continue from where it left off.';
                        } else {
                            postRunMessage = 'Verification reached the 90-minute safety cap and was paused. Your saved progress is preserved; choose Resume on the next run to continue.';
                        }
                    }
                } else {
                    postRunMessage = _friendlyActionError('check_run', e.message);
                }
            } finally {
                clearInterval(progressWatchdogId);
                delete _checkAbortControllers[jKey];
                _setCheckRunning(jKey, false);
                _loadJurisdictionHealth([{
                    jurisdiction: jKey
                }]);
                if (postRunMessage && !suppressAlert) {
                    alert(postRunMessage);
                }
            }
        }

        async function _runSynthesisPass(jKey, synthesisScope = 'all', synthesisTarget = '', forceRegenerate = false, skipConfirm = false, suppressAlert = false, onlyMissingOrStale = false) {
            _discoveryFollowJurisdiction(jKey);
            const bail = (reasonCode, message, severity = 'warning') => {
                console.warn('[synthesis] bailed for', jKey, '->', message);
                _ecSetSynthesisOutcome(jKey, {
                    ok: false,
                    generatedCount: 0,
                    reasonCode,
                    severity,
                    message,
                });
                if (message && !suppressAlert) alert(message);
                return _ecSynthesisOutcome(jKey);
            };

            if (_isCheckRunning(jKey)) {
                return bail('already_running', 'A check is already running for ' + jKey + '; this level was skipped.');
            }
            if (!_srcAccordionState[jKey] || !Array.isArray(_srcAccordionState[jKey].sources)) {
                await _loadJurisdictionSources(jKey);
            }
            _srcAccordionState[jKey] = _srcAccordionState[jKey] || {};
            const state = _srcAccordionState[jKey] || {};
            const sources = Array.isArray(state.sources) ? state.sources : [];
            if (sources.length === 0) {
                return bail('no_sources', 'No sources are configured for ' + jKey + ' in this level. Add at least one source before running synthesis.');
            }

            if (forceRegenerate) {
                try {
                    const aiStatus = await call('getAIPhase0Status');
                    if (!aiStatus || !aiStatus.configured) {
                        return bail('ai_not_configured', 'Force regeneration requires a configured AI provider, but no AI API key is available to this web request. Configure AI_API_KEY in the MAMP/web-server environment, then try again.', 'error');
                    }
                } catch (e) {
                    return bail('ai_status_check_failed', 'Unable to verify AI configuration before force regeneration: ' + (e.message || String(e)), 'error');
                }
            }

            const scopeSummary = _ecSynthesisScopeLabel(synthesisScope, synthesisTarget);

            const rows = _ecSortRowsForDisplay(_ecFilteredRows());
            let expectedTotal = rows.length;
            if (synthesisScope === 'topic') {
                expectedTotal = rows.filter(r => String(r?.category || '').trim() === String(synthesisTarget || '').trim()).length;
            } else if (synthesisScope === 'topic_key') {
                expectedTotal = synthesisTarget ? 1 : 0;
            }
            _srcAccordionState[jKey].synthesisScopeMeta = {
                scope: synthesisScope,
                target: synthesisTarget,
                scopeSummary,
                expected_total: expectedTotal,
            };

            const confirmationText = forceRegenerate ?
                'Force regeneration replaces the existing Language Review result for this scope.\n\nScope: ' + scopeSummary + '\n\nThe prior recommended draft will appear as Previous Text in the new review record. Unrelated review records are retained. This makes a new AI request using the guidance currently in effect. Continue?' :
                'Run synthesis pass now?\n\nScope: ' + scopeSummary + '\n\nThis generates draft topic/subtopic language from verified sources in the currently consulted source set.';
            if (!skipConfirm && !confirm(confirmationText)) {
                console.log('[synthesis] cancelled at confirm() for', jKey);
                return bail('operator_cancelled', 'Synthesis was cancelled before this level ran.', 'info');
            }
            console.log('[synthesis] starting pass for', jKey, {
                scope: synthesisScope,
                target: synthesisTarget,
                forceRegenerate,
                skipConfirm,
                suppressAlert
            });

            const layer = document.getElementById('sourcesLayer').value;
            const currentContextKey = _getCheckContextKey(jKey);
            const controller = new AbortController();
            let timedOut = false;
            let timeoutReason = '';
            const startedAt = Date.now();
            const idleTimeoutMs = 25 * 60 * 1000;
            const absoluteTimeoutMs = 90 * 60 * 1000;
            const fastPollMs = 5000;
            const slowPollMs = 9000;
            const recentProgressWindowMs = 20000;
            let lastProgressAt = Date.now();
            let lastProcessed = -1;
            let lastUpdatedAt = '';
            let pollInFlight = false;
            let pollTimerId = null;

            const clearPollTimer = () => {
                if (pollTimerId) {
                    clearTimeout(pollTimerId);
                    pollTimerId = null;
                }
            };

            const scheduleNextPoll = (delayMs) => {
                clearPollTimer();
                if (timedOut) return;
                pollTimerId = setTimeout(runProgressPoll, delayMs);
            };

            const runProgressPoll = async () => {
                if (pollInFlight || timedOut) {
                    scheduleNextPoll(slowPollMs);
                    return;
                }
                pollInFlight = true;
                try {
                    const snapshot = await call('getCheckResults', {
                        jurisdiction: jKey,
                        layer,
                        context_key: currentContextKey,
                        limit: 1
                    });
                    const processed = Number(snapshot && snapshot.processed_count || 0);
                    const updatedAt = String(snapshot && snapshot.updated_at || '');
                    const state = _srcAccordionState[jKey] || (_srcAccordionState[jKey] = {});
                    state.checkRunProgress = {
                        processed_count: processed,
                        total_count: Number(snapshot && snapshot.total_count || 0),
                        updated_at: updatedAt,
                        stage_counts: snapshot && snapshot.stage_counts ? snapshot.stage_counts : {},
                        checked_at: String(snapshot && snapshot.checked_at || ''),
                        status: String(snapshot && snapshot.status || ''),
                        current_activity: (snapshot && snapshot.current_activity && typeof snapshot.current_activity === 'object') ? snapshot.current_activity : null,
                    };
                    if (processed > lastProcessed || (updatedAt !== '' && updatedAt !== lastUpdatedAt)) {
                        lastProgressAt = Date.now();
                    }
                    if (processed > lastProcessed) {
                        lastProcessed = processed;
                    }
                    if (updatedAt !== '') {
                        lastUpdatedAt = updatedAt;
                    }
                } catch (ignore) {
                    // Keep run alive on transient polling failures.
                } finally {
                    pollInFlight = false;
                }

                const now = Date.now();
                const elapsed = now - startedAt;
                if (elapsed >= absoluteTimeoutMs) {
                    timedOut = true;
                    timeoutReason = 'absolute';
                    controller.abort();
                    return;
                }

                const idleFor = now - lastProgressAt;
                if (idleFor >= idleTimeoutMs) {
                    timedOut = true;
                    timeoutReason = 'idle';
                    controller.abort();
                    return;
                }

                const nextDelay = idleFor <= recentProgressWindowMs ? fastPollMs : slowPollMs;
                scheduleNextPoll(nextDelay);
            };

            scheduleNextPoll(fastPollMs);

            _checkAbortControllers[jKey] = controller;
            _setSynthesisRunning(jKey, true, scopeSummary);
            let postRunMessage = '';
            try {
                const payload = {
                    jurisdiction: jKey,
                    layer,
                    context_key: currentContextKey,
                    force: forceRegenerate,
                    require_ai: forceRegenerate,
                    run_mode: 'synthesis_only',
                    verify_all: synthesisScope === 'all',
                    only_missing_or_stale: onlyMissingOrStale
                };
                if (synthesisScope === 'topic' && synthesisTarget) {
                    payload.category = synthesisTarget;
                } else if (synthesisScope === 'topic_key' && synthesisTarget) {
                    payload.topic_key = synthesisTarget;
                }

                console.log('[synthesis] sending runSourceValidityCheck payload for', jKey, payload);
                const r = await call('runSourceValidityCheck', payload, {
                    signal: controller.signal
                });
                // processed_count is the run's total record count, including preserved
                // evidence/synthesis records carried over from OTHER scopes/passes - it is
                // NOT how many records this request actually produced. distinct_topic_count is
                // the scoped count for THIS request's category/topic_key filter and is the only
                // one safe to show. Using `||` here previously treated a real "0 generated" as
                // falsy and silently substituted the unrelated total (once producing a message
                // claiming "560 ready for review" for a request that generated nothing) -
                // checking for undefined/null instead lets 0 mean exactly what it says.
                const rawCount = Number(r && r.processed_count || 0);
                const hasScopedCount = !!(r && r.distinct_topic_count !== undefined && r.distinct_topic_count !== null);
                const distinctCount = hasScopedCount ? Number(r.distinct_topic_count) : rawCount;
                const count = distinctCount;
                console.log('[synthesis] response for', jKey, '-> processed_count:', rawCount, 'distinct_topic_count:', distinctCount, 'raw:', r);
                const safeId = _safeId(jKey);
                const statusEl = document.getElementById('synthesis-status-' + safeId);
                if (statusEl) statusEl.innerHTML = '<span class="text-muted">Saving results…</span>';
                await Promise.all([
                    _loadJurisdictionSources(jKey).then(() => _loadCheckResults(jKey, false)),
                ]);
                if (statusEl) statusEl.innerHTML = '';
                const skippedTopics = Array.isArray(r && r.skipped_topics) ? r.skipped_topics : [];
                const noAuthorityTopics = skippedTopics.filter(t => t && (t.reason_code === 'no_authority_found' || t.reason_code === 'topic_not_governed'));
                const noSourceTopics = skippedTopics.filter(t => t && t.reason_code === 'no_local_source');
                const notStaleTopics = skippedTopics.filter(t => t && t.reason_code === 'not_missing_or_stale');
                if (count > 0) {
                    postRunMessage = 'Synthesis pass complete for ' + scopeSummary + '. ' + count + ' topic-level synthesis record(s) ready for review.';
                } else if (noAuthorityTopics.length > 0 || noSourceTopics.length > 0 || notStaleTopics.length > 0) {
                    const parts = [];
                    if (noAuthorityTopics.length > 0) {
                        parts.push('No synthesis record(s) were generated for the following ' + noAuthorityTopics.length + ' topic(s) because no state-level law on this for ' + jKey + ' was found: ' +
                            noAuthorityTopics.map(t => t.topic_key).join(', ') + '. General/default guidance for these topics will be used instead.');
                    }
                    if (noSourceTopics.length > 0) {
                        parts.push('No synthesis record(s) were generated for the following ' + noSourceTopics.length + ' topic(s) because no source has been registered yet: ' +
                            noSourceTopics.map(t => t.topic_key).join(', ') + '. Run "Search for Official Sources" for these topics, then generate again.');
                    }
                    if (notStaleTopics.length > 0) {
                        parts.push(notStaleTopics.length + ' topic(s) already have local text with no source change detected, so "Only missing or out of date" skipped them: ' +
                            notStaleTopics.map(t => t.topic_key).join(', ') + '.');
                    }
                    postRunMessage = parts.join('\n\n');
                } else {
                    postRunMessage = 'Synthesis pass finished for ' + scopeSummary + ', but created no synthesis record(s) - nothing was generated. Open "View Language Review" or the Audit Log for this jurisdiction to see why (for example: text already meets guidance, or a source is missing or unverified for this topic).';
                }
                _ecSetSynthesisOutcome(jKey, {
                    ok: count > 0,
                    generatedCount: count,
                    reasonCode: r && r.cached ? 'cached_result' : (count === 0 ? 'no_records_created' : 'generated'),
                    severity: count === 0 ? 'warning' : 'info',
                    message: postRunMessage,
                });

                // One-time operator note: if an update recently scaffolded missing
                // Adaptive Topic files, surface that here so users understand why
                // a rerun may now succeed for previously missing topic keys.
                if (_lastSystemRecordsUpdateSummary && !_lastSystemRecordsUpdateSummary.notedInSynthesisAlert) {
                    const stamp = String(_lastSystemRecordsUpdateSummary.completed_at || '').trim();
                    const stampText = stamp ? (' at ' + stamp) : '';
                    const created = Number(_lastSystemRecordsUpdateSummary.scaffold_created || 0);
                    postRunMessage += '\n\nUpdate note: Update System Records completed' + stampText +
                        ' and created ' + created + ' Adaptive Topic scaffold file(s).';
                    _lastSystemRecordsUpdateSummary.notedInSynthesisAlert = true;
                }
            } catch (e) {
                if (String(e && e.name || '') === 'AbortError') {
                    if (timedOut) {
                        if (timeoutReason === 'idle') {
                            postRunMessage = 'Synthesis pass for ' + scopeSummary + ' paused after no detected progress for 25 minutes. Saved progress is preserved; rerun synthesis pass to continue.';
                        } else {
                            postRunMessage = 'Synthesis pass for ' + scopeSummary + ' reached the 90-minute safety cap and was paused. Saved progress is preserved; rerun synthesis pass to continue.';
                        }
                        _ecSetSynthesisOutcome(jKey, {
                            ok: false,
                            generatedCount: 0,
                            reasonCode: timeoutReason === 'idle' ? 'idle_timeout' : 'absolute_timeout',
                            severity: 'error',
                            message: postRunMessage,
                        });
                    }
                } else {
                    postRunMessage = _friendlyActionError('check_run', e.message);
                    _ecSetSynthesisOutcome(jKey, {
                        ok: false,
                        generatedCount: 0,
                        reasonCode: 'request_failed',
                        severity: 'error',
                        message: postRunMessage,
                    });
                }
            } finally {
                clearPollTimer();
                delete _checkAbortControllers[jKey];
                _setSynthesisRunning(jKey, false);
                console.log('[synthesis] finished pass for', jKey, '-> postRunMessage:', postRunMessage, 'suppressAlert:', suppressAlert);
                if (postRunMessage && !suppressAlert) {
                    alert(postRunMessage);
                }
            }
            return _ecSynthesisOutcome(jKey) || {
                ok: false,
                generatedCount: 0,
                reasonCode: 'unknown',
                severity: 'warning',
                message: postRunMessage || 'No synthesis result was returned for this level.',
            };
        }

        async function _runSourceCheck(jKey, sourceIndex) {
            if (_isCheckRunning(jKey)) return;
            if (_hasFreshSourceScopedResults(jKey, sourceIndex)) {
                const reverifyChoice = await _showSourceReverifyDialog();
                if (reverifyChoice === 'cancel') {
                    return;
                }
                if (reverifyChoice === 'no') {
                    _showSourceResults(jKey, sourceIndex, true);
                    return;
                }
            }
            const proceed = await _confirmVerifyRun(jKey, 'source', sourceIndex);
            if (!proceed) return;
            const layer = document.getElementById('sourcesLayer').value;
            _srcAccordionState[jKey] = _srcAccordionState[jKey] || {};
            const priorState = _srcAccordionState[jKey];
            const priorCheckRun = priorState.checkRun ? JSON.parse(JSON.stringify(priorState.checkRun)) : null;
            const priorCheckPanelRecords = Array.isArray(priorState.checkPanelRecords) ? JSON.parse(JSON.stringify(priorState.checkPanelRecords)) : null;
            _srcAccordionState[jKey].activeSourcePanel = sourceIndex;
            const controller = new AbortController();
            let timedOut = false;
            const timeoutMs = 180000; // 3 minutes for single-source verify
            const timeoutId = setTimeout(() => {
                timedOut = true;
                controller.abort();
            }, timeoutMs);
            _checkAbortControllers[jKey] = controller;
            _setCheckRunning(jKey, true, 'source', sourceIndex);
            let postRunMessage = '';
            try {
                // Fast, no-AI relevance check for this one source only. Text
                // generation is a separate action ("Generate Jurisdiction-
                // aligned Language").
                const r = await call('runSourceValidityCheck', {
                    jurisdiction: jKey,
                    layer,
                    context_key: _getCheckContextKey(jKey),
                    source_index: sourceIndex,
                    run_mode: 'evidence_only'
                }, {
                    signal: controller.signal
                });
                const count = (r.record_count || 0);
                if (count > 0) {
                    await _stampVerifiedDatesAfterRun(jKey, 'source', sourceIndex);
                    _markSessionVerifiedSources(jKey, [sourceIndex], 'ai');
                }
                if (count === 0) {
                    const state = _srcAccordionState[jKey] || {};
                    let restored = false;

                    const preservedRun = priorCheckRun && Array.isArray(priorCheckRun.records) && priorCheckRun.records.length > 0 ? priorCheckRun : null;
                    if (preservedRun) {
                        state.checkRun = preservedRun;
                        state.checkPanelRecords = priorCheckPanelRecords && priorCheckPanelRecords.length > 0 ? priorCheckPanelRecords : preservedRun.records;
                        restored = true;
                    } else {
                        try {
                            const existing = await call('getCheckResults', {
                                jurisdiction: jKey,
                                layer,
                                context_key: _getCheckContextKey(jKey),
                                limit: 1000
                            });
                            if (existing && existing.exists && Array.isArray(existing.records) && existing.records.length > 0) {
                                state.checkRun = existing;
                                state.checkPanelRecords = existing.records;
                                restored = true;
                            }
                        } catch (ignore) {
                            // Fall through to neutral no-records notice.
                        }
                    }

                    state.checkFilter = state.checkFilter || '';
                    state.activeSourcePanel = sourceIndex;
                    _renderJurisdictionBody(jKey);

                    if (restored) {
                        _toggleSourceResults(jKey, sourceIndex, true);
                        postRunMessage = 'Relevance check completed with 0 new matches. Showing existing topic/subtopic results for this source where available.';
                    } else {
                        postRunMessage = 'Relevance check completed with 0 new matches.\n\nThis source currently did not map to any Topic/Subtopic identifiers, and there are no existing records stored for this source yet.';
                    }
                } else {
                    await _loadJurisdictionSources(jKey);
                    await _loadCheckResults(jKey, true);
                    postRunMessage = 'Relevance check complete. ' + count + ' source-topic matches were recorded. Next: open the Topics tab, run Generate Jurisdiction-aligned Language, then review and approve drafts there.';
                }
            } catch (e) {
                if (String(e && e.name || '') === 'AbortError') {
                    if (timedOut) {
                        postRunMessage = 'Source verification timed out after 3 minutes. The request was canceled so the UI does not remain stuck. Please retry or use Verify All for a full pass.';
                    }
                } else {
                    postRunMessage = _friendlyActionError('check_run', e.message);
                }
            } finally {
                clearTimeout(timeoutId);
                delete _checkAbortControllers[jKey];
                _setCheckRunning(jKey, false);
                if (postRunMessage) {
                    alert(postRunMessage);
                }
            }
        }

        async function _stampVerifiedDatesAfterRun(jKey, mode = 'all', sourceIndex = null) {
            const layer = document.getElementById('sourcesLayer').value;
            const state = _srcAccordionState[jKey] || {};
            const sources = Array.isArray(state.sources) ? state.sources : [];

            const indexes = [];
            if (mode === 'source' && Number.isInteger(sourceIndex)) {
                indexes.push(sourceIndex);
            } else {
                for (let i = 0; i < sources.length; i++) indexes.push(i);
            }

            // Stamp all sources in parallel to avoid sequential round-trips.
            const results = await Promise.allSettled(
                indexes.map(idx => call('markSourceVerified', {
                    jurisdiction: jKey,
                    layer,
                    source_index: idx,
                    verification_method: 'ai'
                }))
            );

            const stamped = results.filter(r => r.status === 'fulfilled').length;
            const failed = results.filter(r => r.status === 'rejected').length;

            return {
                attempted: indexes.length,
                stamped,
                failed,
            };
        }

        async function _dismissCheckRecord(jKey, recordId) {
            const layer = document.getElementById('sourcesLayer').value;
            if (!recordId) return;
            try {
                await call('dismissCheckResult', {
                    jurisdiction: jKey,
                    layer,
                    record_id: recordId,
                    note: 'Dismissed by operator from Sources tab.'
                });
                await _loadCheckResults(jKey, true);
            } catch (e) {
                alert(_friendlyActionError('check_dismiss', e.message));
            }
        }

        // -- Level dropdown + filter wiring ----------------------------------------
        document.getElementById('sourcesLayer').addEventListener('change', () => {
            // Re-load any open jurisdictions under the new level.
            for (const j of Object.keys(_srcAccordionState)) {
                if (_srcAccordionState[j].open) _loadJurisdictionSources(j);
            }
        });
        document.getElementById('sourcesFilter').addEventListener('input', () => {
            const typed = String(document.getElementById('sourcesFilter').value || '').trim().toLowerCase();
            _srcDetailJurisdiction = _allJurisdictions.some(j => String(j).toLowerCase() === typed) ? typed : '';
            if (_srcDetailJurisdiction) {
                _ecPendingJurisdiction = _srcDetailJurisdiction;
                _setAdminPref('ecJurisdiction', _srcDetailJurisdiction);
            }
            renderSourcesAccordion();
        });
        document.getElementById('btnAIRefreshStatus').addEventListener('click', () => loadAIPhase0Status(true));
        document.getElementById('btnAITestConnection').addEventListener('click', testAIPhase0Connection);
        document.getElementById('coverageMode').addEventListener('change', refreshCoverageView);
        document.getElementById('coverageJurisdiction').addEventListener('change', refreshCoverageView);
        document.getElementById('coverageJurisdictions').addEventListener('change', refreshCoverageView);
        document.getElementById('coverageCategoryFilter').addEventListener('change', refreshCoverageView);
        document.getElementById('coverageTopicFilter').addEventListener('input', refreshCoverageView);
        document.getElementById('ecJurisdiction').addEventListener('change', (e) => {
            _ecPendingJurisdiction = '';
            if (_ecSelectJurisdiction(e.target.value)) _ecJurisdictionPickedInTopics = true;
            _discoveryFollowJurisdiction(e.target.value);
        });
        document.getElementById('ecCategoryFilter').addEventListener('change', _renderEcGrid);
        document.getElementById('ecTopicFilter').addEventListener('input', _renderEcGrid);
        document.getElementById('ecSynthesisScope').addEventListener('change', _ecRefreshSynthesisScopeControls);
        document.getElementById('ecSynthesisTarget').addEventListener('change', () => {
            // Keep tooltip/title text current after selection changes.
            applyControlTooltips(document.getElementById('tab-edit-content'));
        });
        document.getElementById('ecDisplayAllEntries').addEventListener('change', _renderEcGrid);
        document.getElementById('ecDisplayTemplateEntries').addEventListener('change', _renderEcGrid);
        document.getElementById('ecTemplateSelect').addEventListener('change', () => {
            const hasManual = !!_ecManualTemplatePath();
            if (hasManual) {
                const rb = document.getElementById('ecDisplayTemplateEntries');
                if (rb) rb.checked = true;
            }
            _renderEcGrid();
        });
        document.getElementById('ecSortByTopic').addEventListener('change', _renderEcGrid);
        document.getElementById('ecSortInTemplateOrder').addEventListener('change', _renderEcGrid);
        document.getElementById('ecLevelSpecific').addEventListener('change', _renderEcGrid);
        document.getElementById('ecLevelUsDefault').addEventListener('change', _renderEcGrid);
        document.getElementById('ecLevelGlobalDefault').addEventListener('change', _renderEcGrid);
        document.getElementById('btnCRAccept').addEventListener('click', () => _saveCheckReview('accepted'));
        document.getElementById('btnCRAcceptEdits').addEventListener('click', () => _saveCheckReview('accepted_with_edits'));
        document.getElementById('btnCRReject').addEventListener('click', () => _saveCheckReview('rejected'));
        document.getElementById('btnCRDefer').addEventListener('click', () => _saveCheckReview('deferred'));
        document.getElementById('btnSaveAdaptiveTopicParams').addEventListener('click', _saveAdaptiveTopicParamsFromDialog);
        document.getElementById('btnSaveAdaptiveTopicParamsHeader').addEventListener('click', _saveAdaptiveTopicParamsFromDialog);
        document.getElementById('btnCepPrev').addEventListener('click', () => _adaptiveTopicNavigate(-1));
        document.getElementById('btnCepNext').addEventListener('click', () => _adaptiveTopicNavigate(1));
        document.getElementById('btnSaveTopicCategoryDescriptions').addEventListener('click', _saveTopicCategoryDescriptionsFromDialog);
        document.getElementById('cepEditTopicDescription').addEventListener('input', () => {
            _updateTopicCategorySaveButtonState();
            _updateAdaptiveTopicParamsSaveButtonState();
        });
        document.getElementById('cepEditCategoryDescription').addEventListener('input', () => {
            _updateTopicCategorySaveButtonState();
            _updateAdaptiveTopicParamsSaveButtonState();
        });
        // Wire reset buttons in Topic Baseline Context section (copy reference to edit fields)
        document.querySelectorAll('.cepResetBtn').forEach(btn => {
            btn.addEventListener('click', function(e) {
                e.preventDefault();
                const targetFieldId = this.dataset.reset;
                if (!targetFieldId) return;
                const refFieldId = targetFieldId.replace('cepEdit', 'cepEffective');
                const refField = document.getElementById(refFieldId);
                const editField = document.getElementById(targetFieldId);
                if (refField && editField) {
                    editField.value = refField.value;
                    editField.dispatchEvent(new Event('input', {
                        bubbles: true
                    }));
                }
            });
        });
        [
            'cepParamPurpose',
            'cepParamPlacement',
            'cepParamMinWords',
            'cepParamMaxWords',
            'cepParamStructure',
            'cepParamMustInclude',
            'cepParamMustAvoid',
            'cepParamVariableFocus',
        ].forEach(id => {
            const el = document.getElementById(id);
            if (!el) return;
            el.addEventListener('input', _updateAdaptiveTopicParamsSaveButtonState);
            el.addEventListener('change', _updateAdaptiveTopicParamsSaveButtonState);
        });

        _crWireGuidancePanel();

        $('#checkReviewModal').on('hidden.bs.modal', function() {
            _crCloseGuidancePanel();
            const rtn = _pendingPreviewReturnAfterSourceReview;
            if (!rtn || !rtn.path) return;
            _pendingPreviewReturnAfterSourceReview = null;
            setTimeout(() => {
                openReferencePreview(
                    rtn.scope || 'author',
                    rtn.path || '',
                    parseInt(rtn.line || 1, 10) || 1,
                    rtn.topic_key || '',
                    rtn.source_tab || 'deps',
                    rtn.jurisdiction || '',
                    rtn.base_jurisdiction || ''
                );
            }, 80);
        });

        // Guidance editor can open on top of the review modal; Bootstrap 4 does not stack z-indexes itself.
        $('#adaptiveTopicParamsModal').on('shown.bs.modal', function() {
            // scrollHeight is unreliable while the modal is display:none, so the level-text
            // textarea can only be auto-sized correctly once it is actually visible.
            const levelText = document.getElementById('cepLevelText');
            if (levelText) {
                levelText.style.height = 'auto';
                levelText.style.height = levelText.scrollHeight + 'px';
                const modalBody = levelText.closest('.modal-body');
                if (modalBody) modalBody.scrollTop = modalBody.scrollHeight;
            }
            if (!_cepOpenedFromReview) return;
            this.style.zIndex = '1060';
            const backdrops = document.querySelectorAll('.modal-backdrop');
            const last = backdrops[backdrops.length - 1];
            if (last) last.style.zIndex = '1055';
        });

        // Done, the close button, Escape and a backdrop click all used to discard edits silently, so a
        // length limit typed but never saved was simply absent from the next generation run.
        let _cepCloseConfirmed = false;
        $('#adaptiveTopicParamsModal').on('hide.bs.modal', function(e) {
            if (e.target !== this) return;
            if (_cepCloseConfirmed) {
                _cepCloseConfirmed = false;
                return;
            }
            if (!_activeAdaptiveTopicParamsEditor || !(_adaptiveTopicParamsChanged() || _topicCategoryDescriptionsChanged())) return;
            e.preventDefault();
            const modalEl = this;
            _showAdaptiveTopicNavigateConfirmDialog('Keep Changes Before Closing?').then(async choice => {
                if (choice === 'cancel') return;
                if (choice === 'save') {
                    await _saveAdaptiveTopicParamsFromDialog();
                    if (_adaptiveTopicParamsChanged() || _topicCategoryDescriptionsChanged()) return;
                }
                _cepCloseConfirmed = true;
                $(modalEl).modal('hide');
            });
        });

        $('#adaptiveTopicParamsModal').on('hidden.bs.modal', function() {
            _activeAdaptiveTopicParamsEditor = null;
            _adaptiveTopicParamsBaselineSig = '';
            _updateAdaptiveTopicParamsSaveButtonState();
            _updateTopicCategorySaveButtonState();

            if (!_cepOpenedFromReview) return;
            _cepOpenedFromReview = false;
            this.style.zIndex = '';
            // Closing the stacked modal strips modal-open, which would unlock scrolling on the review modal.
            if ($('#checkReviewModal').hasClass('show')) {
                document.body.classList.add('modal-open');
            }
            const box = document.getElementById('crGuidanceCollapse');
            if (box && box.style.display !== 'none') {
                _crLoadGuidanceBody(true);
            } else {
                _crGuidanceLoadedFor = null;
            }
        });

        // -- CACHE -----------------------------------------------------------------
        let cacheLoaded = false;
        let occurrenceCacheLoaded = false;
        async function loadCacheStats() {
            try {
                const data = await call('getCacheStats');
                document.getElementById('cacheStatsWrap').innerHTML =
                    '<table class="table table-sm lp-admin-table" style="max-width:500px"><tbody>' +
                    '<tr><th>Files</th><td>' + data.count + '</td></tr>' +
                    '<tr><th>Total size</th><td>' + (data.bytes / 1024).toFixed(1) + ' KB</td></tr>' +
                    '<tr><th>Oldest entry</th><td>' + fmtDate(data.oldest) + '</td></tr>' +
                    '<tr><th>Newest entry</th><td>' + fmtDate(data.newest) + '</td></tr>' +
                    '</tbody></table>';
                cacheLoaded = true;
            } catch (e) {
                document.getElementById('cacheStatsWrap').innerHTML =
                    '<div class="alert alert-danger">' + escapeHtml(_friendlyActionError('cache_stats', e.message)) + '</div>';
            }
        }

        document.getElementById('btnClearCache').addEventListener('click', async () => {
            if (!confirm('Clear ALL AI zone cache entries? Adaptive Topic files are NOT affected.')) return;
            try {
                const r = await call('clearCache');
                alert('Cleared ' + r.deleted_files + ' cache file(s).');
                loadCacheStats();
            } catch (e) {
                alert(_friendlyActionError('cache_clear', e.message));
            }
        });

        function _occCacheFilterParams() {
            return {
                template_path: (document.getElementById('occCacheTemplateFilter')?.value || '').trim(),
                jurisdiction: (document.getElementById('occCacheJurisdictionFilter')?.value || '').trim(),
                topic_key: (document.getElementById('occCacheTopicFilter')?.value || '').trim(),
                limit: parseInt(document.getElementById('occCacheLimit')?.value || '0', 10) || 0,
            };
        }

        function _applyActivePreviewToOccurrenceCacheFilters() {
            const ap = _activeReferencePreview;
            if (!ap) return false;

            const selectedRef = ap.selected_ref || _findActivePreviewRef() || null;
            const templatePath = String(ap.path || '').trim();
            const topicKey = String((selectedRef && selectedRef.topic_key) || ap.topic_key || '').trim();
            const jurisdiction = String((selectedRef && selectedRef.resolved_jurisdiction) || ap.jurisdiction || _previewJurisdiction || '').trim().toLowerCase();

            if (!templatePath && !topicKey && !jurisdiction) {
                return false;
            }

            const templateInput = document.getElementById('occCacheTemplateFilter');
            const topicInput = document.getElementById('occCacheTopicFilter');
            const jurisdictionInput = document.getElementById('occCacheJurisdictionFilter');
            if (templateInput && templatePath) templateInput.value = templatePath;
            if (topicInput && topicKey) topicInput.value = topicKey;
            if (jurisdictionInput && jurisdiction) jurisdictionInput.value = jurisdiction;

            return true;
        }

        function _renderOccurrenceCacheRows(entries) {
            if (!Array.isArray(entries) || entries.length === 0) {
                return '<div class="text-muted">No occurrence-cache entries matched current filters.</div>';
            }
            const rows = entries.map(row => {
                const tpl = escapeHtml(String(row.template_path || ''));
                const topic = escapeHtml(String(row.topic_key || ''));
                const j = escapeHtml(String(row.jurisdiction || ''));
                const ver = escapeHtml(String(row.version || ''));
                const ts = fmtDate(String(row.generated_at || ''));
                const line = Number(row.line || 0);
                const key = escapeHtml(String(row.occurrence_key || ''));
                return '<tr>' +
                    '<td><code>' + key + '</code></td>' +
                    '<td><code>' + topic + '</code></td>' +
                    '<td><code>' + j + '</code></td>' +
                    '<td><code>' + tpl + '</code>' + (line > 0 ? ' <span class="text-muted">#L' + line + '</span>' : '') + '</td>' +
                    '<td><code>' + ver + '</code></td>' +
                    '<td>' + ts + '</td>' +
                    '</tr>';
            }).join('');

            return '<div class="table-responsive"><table class="table table-sm lp-admin-table">' +
                '<thead><tr><th>Occurrence</th><th>Topic</th><th>Jurisdiction</th><th>Template</th><th>Version</th><th>Generated</th></tr></thead>' +
                '<tbody>' + rows + '</tbody></table></div>';
        }

        async function loadOccurrenceCacheList() {
            const wrap = document.getElementById('occurrenceCacheWrap');
            if (!wrap) return;
            wrap.innerHTML = '<div class="lp-loading"><i class="fa fa-spinner fa-spin lp-loading-spinner"></i>Loading occurrence-cache entries…</div>';
            try {
                const params = _occCacheFilterParams();
                const data = await call('listOccurrenceCache', params);
                wrap.innerHTML = '<div class="mb-2 text-muted">Matches: ' + escapeHtml(String(data.count || 0)) + '</div>' +
                    _renderOccurrenceCacheRows(data.entries || []);
                occurrenceCacheLoaded = true;
            } catch (e) {
                wrap.innerHTML = '<div class="alert alert-danger">' + escapeHtml(e.message || 'Failed to load occurrence cache.') + '</div>';
            }
        }

        document.getElementById('btnListOccurrenceCache').addEventListener('click', async () => {
            await loadOccurrenceCacheList();
        });

        document.getElementById('btnUsePreviewOccurrenceCache').addEventListener('click', async () => {
            const applied = _applyActivePreviewToOccurrenceCacheFilters();
            if (!applied) {
                alert('No active preview context found. Open a dependency reference preview first.');
                return;
            }
            await loadOccurrenceCacheList();
        });

        document.getElementById('btnClearOccurrenceCache').addEventListener('click', async () => {
            const params = _occCacheFilterParams();
            const dryRun = !!document.getElementById('occCacheDryRun')?.checked;
            if (!dryRun && !confirm('Delete occurrence-cache entries matching current filters?')) return;
            try {
                const result = await call('clearOccurrenceCache', Object.assign({}, params, {
                    dry_run: dryRun ? 1 : 0,
                }));
                const msg = dryRun ?
                    ('Dry run: matched ' + (result.matched || 0) + ' file(s).') :
                    ('Deleted ' + (result.deleted || 0) + ' of ' + (result.matched || 0) + ' matched file(s).');
                alert(msg);
                await loadOccurrenceCacheList();
            } catch (e) {
                alert(escapeHtml(e.message || 'Failed to clear occurrence cache.'));
            }
        });

        // -- AUDIT LOG -------------------------------------------------------------
        function _formatBytes(bytes) {
            const n = Number(bytes || 0);
            if (!Number.isFinite(n) || n <= 0) return '0 B';
            const units = ['B', 'KB', 'MB', 'GB', 'TB'];
            let v = n;
            let i = 0;
            while (v >= 1024 && i < units.length - 1) {
                v /= 1024;
                i++;
            }
            return (i === 0 ? String(Math.round(v)) : v.toFixed(1)) + ' ' + units[i];
        }

        async function loadAuditStorageStats() {
            const wrap = document.getElementById('auditStorageStatsWrap');
            if (!wrap) return;
            wrap.innerHTML = '<div class="lp-loading"><i class="fa fa-spinner fa-spin lp-loading-spinner"></i>Loading audit storage stats…</div>';
            try {
                const data = await call('getAuditStorageStats');
                const years = Array.isArray(data.archived_years) && data.archived_years.length ?
                    data.archived_years.join(', ') : 'none';

                wrap.innerHTML =
                    '<div class="border rounded p-2" style="background:#f8f9fb">' +
                    '<div class="font-weight-bold mb-2">Audit Storage</div>' +
                    '<div class="d-flex flex-wrap" style="gap:18px;font-size:0.9em">' +
                    '<div><strong>Active monthly files:</strong> ' + escapeHtml(String(data.active_files || 0)) + '</div>' +
                    '<div><strong>Active size:</strong> ' + escapeHtml(_formatBytes(data.active_bytes || 0)) + '</div>' +
                    '<div><strong>Archived yearly files:</strong> ' + escapeHtml(String(data.archived_files || 0)) + '</div>' +
                    '<div><strong>Archive size:</strong> ' + escapeHtml(_formatBytes(data.archived_bytes || 0)) + '</div>' +
                    '<div><strong>Total:</strong> ' + escapeHtml(_formatBytes(data.total_bytes || 0)) + '</div>' +
                    '</div>' +
                    '<div class="text-muted mt-1" style="font-size:0.84em">' +
                    'Active range: ' + fmtDate(data.active_oldest || '') + ' to ' + fmtDate(data.active_newest || '') +
                    ' · Archived years: ' + escapeHtml(years) +
                    '</div>' +
                    '</div>';
            } catch (e) {
                wrap.innerHTML = '<div class="alert alert-danger">' + escapeHtml(_friendlyActionError('audit_load', e.message)) + '</div>';
            }
        }

        // aiCheckStarted/aiCheckCompleted are emitted for three functionally
        // different operations (fast no-AI relevance check, full legacy pass,
        // and AI language synthesis) that otherwise look identical in the raw
        // event name. Translate the run_mode captured in details into a clear
        // label so the audit trail distinguishes them at a glance.
        function _auditRunModeLabel(runMode) {
            const mode = String(runMode || '').trim();
            if (mode === 'evidence_only') return 'Source Relevance Check';
            if (mode === 'synthesis_only') return 'Language Synthesis';
            if (mode === 'full') return 'Full Check (legacy)';
            return '';
        }

        async function loadAudit() {
            const limit = parseInt(document.getElementById('auditLimit').value, 10) || 100;
            const jKey = document.getElementById('auditJurisdiction').value;
            const wrap = document.getElementById('auditWrap');
            wrap.innerHTML = '<div class="lp-loading"><i class="fa fa-spinner fa-spin lp-loading-spinner"></i>Loading…</div>';
            loadAuditStorageStats();
            try {
                const data = await call('getAuditLog', {
                    limit,
                    jurisdiction: jKey
                });
                if (!data.entries.length) {
                    wrap.innerHTML = '<p class="text-muted">No audit entries' +
                        (jKey ? ' for ' + escapeHtml(jKey) : '') + '.</p>';
                    return;
                }
                let h = '<div style="max-height:60vh; overflow-y:auto; border:1px solid #dee2e6; border-radius:4px">';
                for (const e of data.entries) {
                    const isCheckEvent = e.event === 'aiCheckStarted' || e.event === 'aiCheckCompleted';
                    const modeLabel = isCheckEvent ? _auditRunModeLabel(e.details && e.details.run_mode) : '';
                    const modeBadge = modeLabel ? ' <span class="badge badge-light border">' + escapeHtml(modeLabel) + '</span>' : '';
                    h += '<div class="lp-audit-row">' +
                        '<span class="ts">' + fmtDate(e.ts) + '</span> ' +
                        '<span class="event">' + escapeHtml(e.event) + '</span>' + modeBadge + ' ' +
                        '<span>by uid=' + e.uid + ' (' + escapeHtml(e.email) + ')</span><br>' +
                        '<span style="color:#666">' + escapeHtml(JSON.stringify(e.details)) + '</span>' +
                        '</div>';
                }
                h += '</div><p class="text-muted mt-2">Showing ' + data.entries.length + ' entries.</p>';
                wrap.innerHTML = h;
            } catch (e) {
                wrap.innerHTML = '<div class="alert alert-danger">' + escapeHtml(_friendlyActionError('audit_load', e.message)) + '</div>';
            }
        }
        document.getElementById('btnRefreshAudit').addEventListener('click', loadAudit);

        // -- ROLLOUT ARTIFACTS ----────────────────────────────────────────────
        let _lastSystemRecordsUpdateSummary = null;

        document.getElementById('rolloutBatchProfile').addEventListener('change', function() {
            document.getElementById('rolloutBatchCustom').value = '';
        });
        document.getElementById('rolloutBatchCustom').addEventListener('input', function() {
            document.getElementById('rolloutBatchProfile').value = '';
        });

        async function runRolloutArtifactsUpdate(buttonEl) {
            const profileVal = document.getElementById('rolloutBatchProfile').value;
            const customVal = document.getElementById('rolloutBatchCustom').value.trim();
            let batchSize = 150;
            if (customVal && /^\d+$/.test(customVal)) {
                batchSize = Math.max(25, Math.min(5000, parseInt(customVal, 10)));
            } else if (profileVal) {
                batchSize = parseInt(profileVal, 10);
            }

            const resultWrap = document.getElementById('rolloutResultWrap');
            const inlineStatus = document.getElementById('updateSystemRecordsInlineStatus');
            const btn = buttonEl || document.getElementById('btnRegenerateRollout');
            const btnSources = document.getElementById('btnRegenerateRollout');
            const btnTopics = document.getElementById('btnUpdateAfterTopicChange');
            const updateButtons = [btnSources, btnTopics].filter(Boolean);
            const prevStates = updateButtons.map(b => ({
                el: b,
                html: b.innerHTML,
                disabled: b.disabled
            }));

            updateButtons.forEach(b => {
                b.disabled = true;
                b.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Refreshing…';
            });

            if (inlineStatus) {
                inlineStatus.className = 'text-info';
                inlineStatus.style.display = 'block';
                inlineStatus.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Refreshing setup lists…';
            }
            resultWrap.textContent = '';
            resultWrap.style.display = 'none';

            try {
                const result = await call('regenerateRolloutArtifacts', {
                    batch_size: batchSize
                });
                let msg = `<strong>✓ Refresh complete</strong><br>`;
                msg += `The source-update list is ready for ${Number(result.scope_rows || 0)} jurisdictions and ${Number(result.queue_rows || 0)} research tasks.<br>`;
                if (typeof result.scaffold_created !== 'undefined') {
                    const created = Number(result.scaffold_created || 0);
                    const issues = Number(result.scaffold_error_count || 0);
                    if (created > 0) {
                        msg += `${created} missing topic record(s) were added so each topic can be updated.<br>`;
                    }
                    if (issues > 0) {
                        msg += `<span class="text-warning-readable">${issues} topic record(s) could not be prepared.</span><br>`;
                    }
                }
                msg += `<span class="text-muted">Next: have a researcher enter citations and links in the worksheet, then use Import Worksheet Sources to preview and save them.</span>`;
                resultWrap.innerHTML = msg;
                resultWrap.style.display = 'block';
                resultWrap.className = 'text-success';

                const now = new Date();
                const hh = String(now.getHours()).padStart(2, '0');
                const mm = String(now.getMinutes()).padStart(2, '0');
                _lastSystemRecordsUpdateSummary = {
                    scaffold_created: Number(result.scaffold_created || 0),
                    scaffold_existing: Number(result.scaffold_existing || 0),
                    scaffold_error_count: Number(result.scaffold_error_count || 0),
                    completed_at: now.toISOString().slice(0, 10) + ' ' + hh + ':' + mm,
                    notedInSynthesisAlert: false,
                };

                if (inlineStatus) {
                    const scaffoldSummary = (typeof result.scaffold_created !== 'undefined') ?
                        (', Missing topic records created: ' + Number(result.scaffold_created || 0)) :
                        '';
                    inlineStatus.className = 'text-success';
                    inlineStatus.style.display = 'block';
                    inlineStatus.innerHTML = '<i class="fa fa-check-circle"></i> Setup lists refreshed. Jurisdictions listed: ' +
                        Number(result.scope_rows || 0) + ', Research tasks: ' + Number(result.queue_rows || 0) +
                        ', Worksheet groups: ' + Number(result.batches_created || 0) + scaffoldSummary + '.';
                }

                // Refresh Topics table so newly scaffolded default files are
                // visible immediately without a manual page/table refresh.
                try {
                    // Template-mode display relies on dependency index metadata.
                    // Force-refresh that cache first so newly added/renamed keys
                    // can appear in template-filtered Topics views immediately.
                    try {
                        await loadDependencyIndex(true);
                    } catch (_) {}

                    if (_ecState && _ecState.initialised) {
                        const topicJ = String((_ecState && _ecState.jurisdiction) || _previewJurisdiction || '').trim();
                        if (topicJ) {
                            await ecLoadContentGrid(topicJ);
                        } else {
                            await ecLoadJurisdictions();
                        }
                    }
                } catch (_) {}
                return result;
            } catch (e) {
                resultWrap.innerHTML = `<strong style="color:#dc3545">✗ Error:</strong> ${escapeHtml(e.message)}`;
                resultWrap.style.display = 'block';
                resultWrap.className = 'text-danger';

                if (inlineStatus) {
                    inlineStatus.className = 'text-danger';
                    inlineStatus.style.display = 'block';
                    inlineStatus.innerHTML = '<i class="fa fa-exclamation-triangle"></i> Refresh failed: ' + escapeHtml(e.message || 'Unknown error');
                }
            } finally {
                prevStates.forEach(s => {
                    s.el.disabled = s.disabled;
                    s.el.innerHTML = '<i class="fa fa-refresh"></i> Refresh Setup Lists';
                });
            }
        }

        function _showPostChangeUpdatePrompt(operationLabel) {
            const op = String(operationLabel || 'Operation').trim() || 'Operation';
            return new Promise((resolve) => {
                _ecShowDialog({
                    title: 'Refresh Setup Lists Required',
                    width: 'min(92vw, 700px)',
                    bodyHtml: '<p class="mb-2"><strong>' + escapeHtml(op) + ' successful.</strong></p>' +
                        '<p class="mb-2">You must now refresh setup lists so this page can use your latest changes.</p>' +
                        '<p class="mb-0 text-muted" style="font-size:0.9em">If you skip this step, some selections and research lists may be out of date.</p>',
                    buttons: [{
                            text: 'Cancel',
                            class: 'btn btn-outline-secondary',
                            onClick: () => {
                                const proceedWithoutUpdate = confirm(
                                    'Warning: this change may not be fully recognized until setup lists are refreshed.\n\nContinue without refreshing now?'
                                );
                                if (!proceedWithoutUpdate) return;
                                _ecDismissDialogOverlayOnly();
                                resolve(false);
                            },
                        },
                        {
                            text: 'Refresh now',
                            class: 'btn btn-primary',
                            default: true,
                            onClick: async () => {
                                _ecDismissDialogOverlayOnly();
                                try {
                                    const sourcesTab = document.querySelector('#lpTabs a[href="#tab-sources"]');
                                    if (sourcesTab && window.jQuery) {
                                        window.jQuery(sourcesTab).tab('show');
                                    }
                                    await runRolloutArtifactsUpdate(document.getElementById('btnRegenerateRollout'));
                                    resolve(true);
                                } catch (e) {
                                    alert('Update failed: ' + (e && e.message ? e.message : String(e)));
                                    resolve(false);
                                }
                            },
                        },
                    ],
                });
            });
        }

        document.getElementById('btnRegenerateRollout').addEventListener('click', async (evt) => {
            await runRolloutArtifactsUpdate(evt.currentTarget);
        });

        const btnUpdateAfterTopicChange = document.getElementById('btnUpdateAfterTopicChange');
        if (btnUpdateAfterTopicChange) {
            btnUpdateAfterTopicChange.addEventListener('click', async (evt) => {
                await runRolloutArtifactsUpdate(evt.currentTarget);
            });
        }

        async function runPrepareResearchWorksheets(buttonEl = null, options = {}) {
            const profileVal = document.getElementById('rolloutBatchProfile').value;
            const customVal = document.getElementById('rolloutBatchCustom').value.trim();
            let batchSize = 150;
            if (customVal && /^\d+$/.test(customVal)) {
                batchSize = Math.max(25, Math.min(5000, parseInt(customVal, 10)));
            } else if (profileVal) {
                batchSize = parseInt(profileVal, 10);
            }

            const resultWrap = document.getElementById('rolloutResultWrap');
            const btn = buttonEl || document.getElementById('btnBuildSourceBatches');
            btn.disabled = true;
            btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Preparing…';
            resultWrap.textContent = '';
            resultWrap.style.display = 'none';

            try {
                const result = await call('buildSourceResearchBatches', {
                    batch_size: batchSize
                });
                let msg = `<strong>✓ Research worksheets prepared</strong><br>`;
                msg += `Items per group: ${result.batch_size}<br>`;
                msg += `US research tasks: ${result.us_rows_total} | Worksheet groups: ${result.batches_generated}<br>`;
                msg += `Updated worksheet lists: ${(result.artifacts_updated || []).join(', ')}<br>`;
                msg += `<span class="text-muted">Next: complete source citation and source URL columns in the US research list, then use <strong>Import Worksheet Sources</strong> to preview and save them.</span><br>`;
                resultWrap.innerHTML = msg;
                resultWrap.style.display = 'block';
                resultWrap.className = 'text-success';
                return result;
            } catch (e) {
                resultWrap.innerHTML = `<strong style="color:#dc3545">✗ Error:</strong> ${escapeHtml(e.message)}`;
                resultWrap.style.display = 'block';
                resultWrap.className = 'text-danger';
                throw e;
            } finally {
                btn.disabled = false;
                btn.innerHTML = '<i class="fa fa-cubes"></i> Create Research Worksheets';
            }
        }

        document.getElementById('btnBuildSourceBatches').addEventListener('click', async (evt) => {
            await runPrepareResearchWorksheets(evt.currentTarget);
        });

        async function runGuidedSetup() {
            const btn = document.getElementById('btnRunGuidedSetup');
            const statusEl = document.getElementById('setupQuickStatus');
            const originalHtml = btn ? btn.innerHTML : '';

            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Running…';
            }
            if (statusEl) {
                statusEl.className = 'text-info';
                statusEl.style.color = '';
                statusEl.style.fontWeight = '';
                statusEl.textContent = 'Preparing source list for all registered jurisdictions…';
            }

            try {
                const result = await runRolloutArtifactsUpdate(document.getElementById('btnRegenerateRollout'));
                const taskCount = Number(result && result.queue_rows || 0);
                if (taskCount <= 0) {
                    if (statusEl) {
                        statusEl.className = '';
                        statusEl.style.color = '#725b00';
                        statusEl.style.fontWeight = '600';
                        statusEl.textContent = 'No manual research tasks were created, so worksheet import controls remain hidden.';
                    }
                    return;
                }
                if (statusEl) {
                    statusEl.className = 'text-success';
                    statusEl.style.color = '';
                    statusEl.style.fontWeight = '';
                    statusEl.innerHTML = 'Manual research list created with ' + taskCount + ' blank task' + (taskCount === 1 ? '' : 's') + '. After citations and links are entered, use <em>Import Worksheet Sources</em> to preview and save them.';
                }
                _toggleSetupAdvanced(true);
                _toggleSourceBootstrapSetup(true);
                setTimeout(() => document.getElementById('setupAdvancedBody')?.scrollIntoView({
                    behavior: 'smooth',
                    block: 'start'
                }), 80);
            } catch (e) {
                if (statusEl) {
                    statusEl.className = 'text-danger';
                    statusEl.textContent = 'Guided setup stopped: ' + (e && e.message ? e.message : 'Unknown error');
                }
            } finally {
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = originalHtml || '<i class="fa fa-list"></i> Create Manual Research List';
                }
            }
        }

        const btnRunGuidedSetup = document.getElementById('btnRunGuidedSetup');
        if (btnRunGuidedSetup) {
            btnRunGuidedSetup.addEventListener('click', runGuidedSetup);
        }

        // -- SOURCE LIBRARY BOOTSTRAP --------------------------------------------
        let _srcBootstrapLastPreview = null;

        function _syncSourceSetupQuickToggleLabel() {
            const body = document.getElementById('sourcesSetupBody');
            const btn = document.getElementById('btnShowSourceSetup');
            if (!body || !btn) return;
            const open = body.style.display !== 'none';
            btn.textContent = open ? 'Hide Setup' : 'Show Setup';
        }

        function _hasHiddenAncestor(el) {
            let node = el && el.parentElement;
            while (node) {
                if (getComputedStyle(node).display === 'none') return true;
                node = node.parentElement;
            }
            return false;
        }

        function _slideSetupPanel(body, expand, duration = 250) {
            if (!body) return;

            // scrollHeight reads 0 while an ancestor panel is hidden (for example the research
            // path this panel belongs to is not the selected one), which would set an inline
            // height of 0px with no property change to end the transition — leaving the panel
            // stuck collapsed even after the ancestor becomes visible. Skip the animation and
            // let it size naturally once that happens.
            if (_hasHiddenAncestor(body)) {
                body.style.transition = '';
                body.style.overflow = '';
                body.style.height = '';
                body.style.display = expand ? 'block' : 'none';
                return;
            }

            body.style.transition = 'none';
            body.style.overflow = 'hidden';

            if (expand) {
                body.style.display = 'block';
                const targetHeight = body.scrollHeight;
                body.style.height = '0px';
                requestAnimationFrame(() => {
                    body.style.transition = 'height ' + duration + 'ms ease';
                    body.style.height = targetHeight + 'px';
                });
            } else {
                body.style.height = body.scrollHeight + 'px';
                requestAnimationFrame(() => {
                    body.style.transition = 'height ' + duration + 'ms ease';
                    body.style.height = '0px';
                });
            }

            const finish = () => {
                body.style.transition = '';
                body.style.overflow = '';
                body.style.height = '';
                if (!expand) body.style.display = 'none';
                body.removeEventListener('transitionend', finish);
            };
            body.addEventListener('transitionend', finish);
        }

        function _toggleSourcesSetupSection(forceExpanded = null, skipPersist = false) {
            const body = document.getElementById('sourcesSetupBody');
            const caret = document.getElementById('sourcesSetupCaret');
            if (!body || !caret) return;
            const expand = (typeof forceExpanded === 'boolean') ? forceExpanded : (body.style.display === 'none');
            _slideSetupPanel(body, expand);
            caret.classList.toggle('fa-caret-down', expand);
            caret.classList.toggle('fa-caret-right', !expand);
            if (!skipPersist) {
                _setAdminPref('sourcesSetupExpanded', !!expand);
            }
            _syncSourceSetupQuickToggleLabel();
        }

        function _toggleSetupAdvanced(forceExpanded = null, skipPersist = false) {
            const body = document.getElementById('setupAdvancedBody');
            const btn = document.getElementById('btnToggleSetupAdvanced');
            if (!body) return false;
            const expand = (typeof forceExpanded === 'boolean') ? forceExpanded : (body.style.display === 'none');
            _slideSetupPanel(body, expand);
            if (btn) {
                btn.innerHTML = '<i class="fa ' + (expand ? 'fa-caret-down' : 'fa-caret-right') + '" id="setupAdvancedCaret"></i> ' +
                    (expand ? 'Hide advanced setup tools' : 'Show advanced setup tools');
            }
            if (!skipPersist) {
                _setAdminPref('setupAdvancedExpanded', !!expand);
            }
            return true;
        }

        function _moveSourceUpdatesOutOfAdvanced() {
            const host = document.getElementById('sourceUpdateNormalHost');
            const heading = document.getElementById('setupLoadSourcesHeading');
            const panel = heading ? heading.closest('.border.rounded') : null;
            if (host && panel && panel.parentElement !== host) {
                host.appendChild(panel);
            }
        }

        function _openSourceBootstrapSetupFromIntro() {
            const setupBody = document.getElementById('sourcesSetupBody');
            const isOpen = !!setupBody && setupBody.style.display !== 'none';
            _toggleSourcesSetupSection(!isOpen);
            // Import Worksheet Sources lives under the manual research path.
            const manualRadio = document.getElementById('pathRadioManual');
            if (manualRadio && !manualRadio.checked) {
                manualRadio.checked = true;
                _applySourceResearchPath('manual', true);
            }
            if (!isOpen) {
                _toggleSetupAdvanced(true);
                _toggleSourceBootstrapSetup(true);
            }
            const setupSection = document.getElementById('sourcesManagementSections');
            if (setupSection) {
                setupSection.scrollIntoView({
                    behavior: 'smooth',
                    block: 'start'
                });
            }
        }

        function _toggleSourceBootstrapSetup(forceExpanded = null, skipPersist = false) {
            const body = document.getElementById('sourceBootstrapBody');
            const caret = document.getElementById('sourceBootstrapCaret');
            if (!body || !caret) return;
            const expand = (typeof forceExpanded === 'boolean') ? forceExpanded : (body.style.display === 'none');
            _slideSetupPanel(body, expand);
            caret.classList.toggle('fa-caret-down', expand);
            caret.classList.toggle('fa-caret-right', !expand);
            if (!skipPersist) {
                _setAdminPref('sourceBootstrapExpanded', !!expand);
            }
            _syncSourceSetupQuickToggleLabel();
        }

        // Only one research path's tools are shown at a time; the other animates
        // closed so its controls do not clutter the page while unused.
        function _applySourceResearchPath(path, skipPersist = false) {
            const isManual = path === 'manual';
            const searchPanel = document.getElementById('pathSearchPanel');
            const manualPanel = document.getElementById('pathManualPanel');
            if (searchPanel) _slideSetupPanel(searchPanel, !isManual);
            if (manualPanel) _slideSetupPanel(manualPanel, isManual);
            if (!skipPersist) _setAdminPref('sourceResearchPath', path);
        }

        document.querySelectorAll('input[name="sourceResearchPath"]').forEach(el => {
            el.addEventListener('change', () => _applySourceResearchPath(el.value));
        });
        (function _restoreSourceResearchPath() {
            const stored = _getAdminPref('sourceResearchPath', 'search');
            const path = stored === 'manual' ? 'manual' : 'search';
            const radio = document.getElementById(path === 'manual' ? 'pathRadioManual' : 'pathRadioSearch');
            if (radio) radio.checked = true;
            // No animation on initial load; jump straight to the persisted state.
            const searchPanel = document.getElementById('pathSearchPanel');
            const manualPanel = document.getElementById('pathManualPanel');
            if (searchPanel) searchPanel.style.display = path === 'manual' ? 'none' : 'block';
            if (manualPanel) manualPanel.style.display = path === 'manual' ? 'block' : 'none';
        })();

        function _sourceBootstrapScopePayload() {
            const scopeMode = String(document.getElementById('srcBootstrapScopeMode')?.value || 'all').trim();
            const countryCode = String(document.getElementById('srcBootstrapCountry')?.value || '').trim().toLowerCase();
            const rawJurisdictions = String(document.getElementById('srcBootstrapJurisdictions')?.value || '');
            const jurisdictions = Array.from(new Set(
                rawJurisdictions
                .split(/[\s,]+/)
                .map(v => String(v || '').trim().toLowerCase())
                .filter(Boolean)
            ));
            const dataset = String(document.getElementById('srcBootstrapDataset')?.value || 'all_queue').trim();
            const layer = String(document.getElementById('sourcesLayer')?.value || 'system').trim() === 'author' ? 'author' : 'system';
            return {
                layer,
                scope_mode: scopeMode,
                country_code: countryCode,
                jurisdictions,
                dataset,
            };
        }

        function _syncSourceBootstrapScopeUi() {
            const mode = String(document.getElementById('srcBootstrapScopeMode')?.value || 'all').trim();
            const countryWrap = document.getElementById('srcBootstrapCountryWrap');
            const selectedWrap = document.getElementById('srcBootstrapSelectedWrap');
            if (countryWrap) countryWrap.style.display = mode === 'country' ? 'block' : 'none';
            if (selectedWrap) selectedWrap.style.display = mode === 'selected' ? 'block' : 'none';
        }

        function _renderSourceBootstrapSummary(data, isApplied = false) {
            const wrap = document.getElementById('srcBootstrapResultWrap');
            if (!wrap) return;
            const stats = data && data.stats ? data.stats : {};
            const summary = data && data.summary ? data.summary : {};
            const jurisdictionSummaries = Array.isArray(data && data.jurisdiction_summaries ? data.jurisdiction_summaries : []) ? data.jurisdiction_summaries : [];
            const result = data && data.result ? data.result : null;
            let html = '';

            html += '<div><strong>' + (isApplied ? 'Apply Summary' : 'Preview Summary') + '</strong></div>';
            html += '<div style="margin-top:4px">' +
                'Rows in research list: ' + Number(stats.dataset_rows || 0) +
                ' | Rows considered: ' + Number(stats.considered_rows || 0) +
                ' | Outside selected scope: ' + Number(stats.scope_filtered_out || 0) +
                ' | Rows missing source details: ' + Number(stats.missing_source_data || 0) +
                '</div>';
            html += '<div>' +
                'Jurisdictions included: ' + Number(summary.jurisdictions_considered || 0) +
                ' | Jurisdictions not yet set up: ' + Number(summary.jurisdictions_missing_rules || 0) +
                ' | Planned source entries: ' + Number(summary.planned_sources_total || 0) +
                '</div>';
            html += '<div>' +
                'Would add new: ' + Number(summary.would_add_sources || 0) +
                ' | Would update existing: ' + Number(summary.would_merge_sources || 0) +
                ' | No change: ' + Number(summary.unchanged_sources || 0) +
                '</div>';

            const proposedChanges = Number(summary.would_add_sources || 0) + Number(summary.would_merge_sources || 0);
            if (!isApplied && proposedChanges === 0) {
                html += '<div style="margin-top:6px;color:#725b00;font-weight:600"><strong>No source updates are ready to apply.</strong> The selected research list does not contain new source citations or source web addresses for this scope.</div>';
            }

            if (result) {
                html += '<div style="margin-top:6px;border-top:1px solid #dfe3e8;padding-top:6px">' +
                    'Jurisdictions updated: ' + Number(result.jurisdictions_touched || 0) +
                    ' | Added: ' + Number(result.sources_added || 0) +
                    ' | Merged: ' + Number(result.sources_merged || 0) +
                    ' | Unchanged: ' + Number(result.sources_unchanged || 0) +
                    ' | Save errors: ' + Number((result.write_errors || []).length || 0) +
                    '</div>';
            }

            if (jurisdictionSummaries.length) {
                const top = jurisdictionSummaries.slice(0, 10);
                html += '<div style="margin-top:8px"><strong>Most affected jurisdictions:</strong></div>';
                html += '<div class="text-muted" style="font-size:0.82em">Showing first ' + top.length + ' of ' + jurisdictionSummaries.length + '.</div>';
                html += '<div style="max-height:180px;overflow:auto;border:1px solid #dfe3e8;border-radius:4px;padding:6px;margin-top:4px">';
                top.forEach(j => {
                    html += '<div>' +
                        '<strong>' + escapeHtml(String(j.jurisdiction || '')) + '</strong>' +
                        ' — add ' + Number(j.add || 0) +
                        ', merge ' + Number(j.merge || 0) +
                        ', unchanged ' + Number(j.unchanged || 0) +
                        (j.has_rules ? '' : ' <span class="text-warning-readable">(missing rules)</span>') +
                        '</div>';
                });
                html += '</div>';
            }

            wrap.innerHTML = html;
            wrap.style.display = 'block';
            wrap.className = isApplied ? 'text-success' : 'text-muted';
        }

        document.getElementById('srcBootstrapScopeMode').addEventListener('change', _syncSourceBootstrapScopeUi);
        _syncSourceBootstrapScopeUi();
        (function _restoreSourcesSetupVisibility() {
            _toggleSourcesSetupSection(false, true);
        })();
        (function _restoreSetupAdvancedVisibility() {
            _toggleSetupAdvanced(false, true);
        })();
        (function _restoreSourceBootstrapVisibility() {
            const stored = _getAdminPref('sourceBootstrapExpanded', null);
            if (stored === null || stored === undefined) {
                _toggleSourceBootstrapSetup(false, true);
                return;
            }
            _toggleSourceBootstrapSetup(!!stored, true);
        })();
        _syncSourceSetupQuickToggleLabel();

        const btnShowSourceSetup = document.getElementById('btnShowSourceSetup');
        if (btnShowSourceSetup) {
            btnShowSourceSetup.addEventListener('click', _openSourceBootstrapSetupFromIntro);
        }
        const btnToggleSetupAdvanced = document.getElementById('btnToggleSetupAdvanced');
        if (btnToggleSetupAdvanced) {
            btnToggleSetupAdvanced.addEventListener('click', () => _toggleSetupAdvanced());
        }

        function _splitDiscoveryInput(id) {
            return Array.from(new Set(String(document.getElementById(id)?.value || '')
                .split(/[\s,]+/)
                .map(value => value.trim().toLowerCase())
                .filter(Boolean)));
        }

        function _returnToSourceDiscoveryResults() {
            const reviewPane = document.getElementById('tab-review');
            const sourcesPane = document.getElementById('tab-sources');
            document.getElementById('sourceDiscoveryReviewPanel').style.display = 'none';
            document.getElementById('sourcesWrap').style.display = '';
            if (sourcesPane) sourcesPane.classList.remove('show', 'active');
            if (reviewPane) reviewPane.classList.add('show', 'active');
            document.querySelector('#lpTabs a[data-toggle="tab"][href="#tab-review"]')?.click();
            _toggleSourcesSetupSection(true);
            setTimeout(() => {
                // Prefer the row just reviewed (still highlighted) over the top of the whole
                // results wrap, so returning from Review doesn't lose your place in the table.
                const activeRow = _sourceDiscoveryActiveRowKey ? document.getElementById(_sourceDiscoveryActiveRowKey) : null;
                (activeRow || document.getElementById('sourceDiscoveryResultWrap'))?.scrollIntoView({
                    behavior: 'smooth',
                    block: 'center'
                });
            }, 80);
            return false;
        }

        let _sourceDiscoveryProposals = [];
        let _activeSourceDiscoveryProposal = null;
        let _sourceDiscoveryActiveRowKey = '';
        // Reject/Add need to re-render the results table so the row reflects the new state
        // immediately; without this, returning from Review just re-shows the stale HTML from
        // the last search or restore.
        let _sourceDiscoveryCurrentData = null;
        const _sourceDiscoveryLastResultPref = 'sourceDiscoveryLastResult';

        // Manual rejections are a UI-only decision (nothing is written to rules.json), so they
        // are tracked separately from the search results and keyed on jurisdiction/topic/citation
        // rather than row position, so they still match after a re-search or a page reload.
        // Server-side (small array of strings) so they survive a browser cache clear.
        const _sourceDiscoveryRejectedPref = 'sourceDiscoveryRejected';
        let _sourceDiscoveryRejectedKeys = new Set();
        let _sourceDiscoveryRejectedKeysLoaded = false;

        function _restoreSourceDiscoveryRejectedKeys() {
            if (_sourceDiscoveryRejectedKeysLoaded) return;
            _sourceDiscoveryRejectedKeysLoaded = true;
            const stored = _serverAdminPrefs && _serverAdminPrefs.sourceDiscoveryRejected;
            if (Array.isArray(stored)) _sourceDiscoveryRejectedKeys = new Set(stored);
        }

        function _sourceDiscoveryOutcomeKey(jurisdiction, topicKey) {
            // Keyed on jurisdiction+topic only (not citation text): each search proposes
            // exactly one candidate per topic, and the AI can phrase/re-word the same
            // underlying citation slightly differently between runs, which silently broke
            // this match (and with it, the Rejected/Added status) on an identical re-search.
            return [jurisdiction, topicKey].map(v => String(v || '').trim().toLowerCase()).join('||');
        }

        // How recent a prior identical search has to be before we offer to reuse it instead
        // of re-running (paid, per-topic) AI calls for the exact same selection. Configured
        // via SOURCE_DISCOVERY_RECENT_SEARCH_REUSE_WINDOW_HOURS in docs_factory/config.php
        // (0 disables the reuse offer entirely).
        const SOURCE_DISCOVERY_RECENT_SEARCH_MS = SOURCE_DISCOVERY_RECENT_SEARCH_REUSE_WINDOW_HOURS * 60 * 60 * 1000;

        function _sourceDiscoverySelectionFingerprint(jurisdictions, topicKeys) {
            const norm = list => (Array.isArray(list) ? list : []).map(v => String(v || '').trim().toLowerCase()).sort().join(',');
            return norm(jurisdictions) + '||' + norm(topicKeys);
        }

        // Returns the previous stored result if it matches this exact selection and is recent
        // enough to be worth offering as a reuse option, otherwise null.
        async function _sourceDiscoveryRecentDuplicateSearch(jurisdictions, topicKeys) {
            if (SOURCE_DISCOVERY_RECENT_SEARCH_MS <= 0) return null;
            const meta = _sourceDiscoveryLastResultMeta();
            if (!meta || !meta.saved_at) return null;
            const savedAt = new Date(meta.saved_at).getTime();
            if (!savedAt || (Date.now() - savedAt) > SOURCE_DISCOVERY_RECENT_SEARCH_MS) return null;
            let stored;
            try {
                stored = await _sourceDiscoveryLastResult();
            } catch (_) {
                return null;
            }
            if (!stored) return null;
            const sameSelection = _sourceDiscoverySelectionFingerprint(jurisdictions, topicKeys) ===
                _sourceDiscoverySelectionFingerprint(stored.jurisdictions, stored.topic_keys);
            return sameSelection ? stored : null;
        }

        function _saveSourceDiscoveryRejectedKeys() {
            _saveServerAdminPref(_sourceDiscoveryRejectedPref, Array.from(_sourceDiscoveryRejectedKeys));
        }

        // Builds the confidence/reasons/status/discovered-at block for ONE specific topic.
        // Proposal mode always has exactly one topic in play. Accepted mode looks up
        // proposal.topicDiscovery[topicKey] (present for sources saved after this feature
        // shipped); sources saved before it existed fall back to the record's flat fields,
        // clearly labeled as not tracked per subtopic since that fallback is really "whichever
        // topic most recently touched this record," not necessarily the one being viewed.
        function _sourceDiscoveryReviewMetaHtml(proposal, topicKey) {
            const isAccepted = proposal.mode === 'accepted';
            let confidence = proposal.confidence;
            let reasons = Array.isArray(proposal.reasons) ? proposal.reasons : [];
            let admissionStatus = proposal.admissionStatus || '';
            let discoveredAt = proposal.discoveredAt || '';
            let perTopicTracked = !isAccepted;
            if (isAccepted) {
                const entry = (proposal.topicDiscovery || {})[topicKey];
                if (entry) {
                    confidence = entry.confidence;
                    reasons = Array.isArray(entry.reasons) ? entry.reasons : [];
                    admissionStatus = entry.admission_status || '';
                    discoveredAt = entry.discovered_at || '';
                    perTopicTracked = true;
                }
            }
            const hasConfidence = confidence !== null && confidence !== undefined && !isNaN(confidence);
            const confidencePct = hasConfidence ? Math.round(Number(confidence) * 100) : 0;
            const confidenceColor = confidencePct >= 80 ? '#1e7e34' : (confidencePct >= 50 ? '#725b00' : '#a5231a');
            let html = '';
            if (hasConfidence || admissionStatus || discoveredAt) {
                html += '<div class="mt-1" style="font-size:0.85em">' +
                    (hasConfidence ? '<strong>AI confidence' + (isAccepted ? ' for this topic' : '') + ':</strong> <span style="color:' + confidenceColor + ';font-weight:600">' + confidencePct + '%</span> ' : '') +
                    (admissionStatus ? '&middot; Status: ' + escapeHtml(admissionStatus) + ' ' : '') +
                    (discoveredAt ? '&middot; Discovered: ' + escapeHtml(fmtDateText(discoveredAt)) : '') +
                    (isAccepted && !perTopicTracked ? ' <span class="text-muted">(not tracked per subtopic for this source)</span>' : '') +
                    '</div>';
            }
            if (reasons.length) {
                html += '<div class="text-muted mt-1" style="font-size:0.82em"><strong>Why:</strong> ' + escapeHtml(reasons.join(' ')) + '</div>';
            }
            return html;
        }

        // Re-renders just the meta block when the topic dropdown changes, leaving any
        // in-progress citation/URL/notes edits untouched.
        function _updateSourceDiscoveryReviewMeta() {
            const proposal = _activeSourceDiscoveryProposal;
            if (!proposal) return false;
            const select = document.getElementById('sourceDiscoveryReviewTopicSelect');
            const topicKey = select ? select.value : (Array.isArray(proposal.topicKeys) ? proposal.topicKeys[0] : proposal.topicKey);
            const metaDiv = document.getElementById('sourceDiscoveryReviewMeta');
            if (metaDiv) metaDiv.innerHTML = _sourceDiscoveryReviewMetaHtml(proposal, topicKey);
            return false;
        }

        function _renderSourceDiscoveryReviewPanel(proposal) {
            const panel = document.getElementById('sourceDiscoveryReviewPanel');
            if (!panel) return;
            const isAccepted = proposal.mode === 'accepted';
            const topicKeys = Array.isArray(proposal.topicKeys) ? proposal.topicKeys : [];
            const defaultTopicKey = isAccepted ? (topicKeys[0] || '') : proposal.topicKey;
            const topicsLine = isAccepted ?
                (topicKeys.length ? topicKeys.map(t => '<code>' + escapeHtml(t) + '</code>').join(', ') : '<span class="text-muted">none</span>') :
                escapeHtml(proposal.topicKey);
            const isRejectedWhole = isAccepted && proposal.admissionStatus === 'rejected';
            // Doubles as both "which topic's details am I viewing" and "which topic would
            // 'this subtopic only' reject" — one selector, no need to make the reviewer
            // reconcile two separate topic pickers that could disagree.
            const topicPicker = (isAccepted && topicKeys.length > 1) ?
                '<div class="form-group mb-2"><label><strong>Topic:</strong> <small class="text-muted">(shows that topic\'s details below; also targets "this subtopic only" reject)</small></label>' +
                '<select class="form-control form-control-sm" id="sourceDiscoveryReviewTopicSelect" style="max-width:280px" onchange="return _updateSourceDiscoveryReviewMeta()">' +
                topicKeys.map(t => '<option value="' + escapeHtml(t) + '">' + escapeHtml(t) + '</option>').join('') +
                '</select></div>' : '';
            panel.innerHTML = '<div class="border rounded p-3 mb-3" style="background:#f4fbf7;border-color:#b8dbc8">' +
                '<div class="d-flex flex-wrap align-items-center justify-content-between" style="gap:8px">' +
                '<strong><i class="fa fa-search"></i> ' + (isAccepted ? 'Review Source' : 'Review Proposed Source') + '</strong>' +
                (isRejectedWhole ? '<span class="badge badge-danger">Rejected</span>' : '') +
                '</div>' +
                '<div class="text-muted mt-2" style="font-size:0.85em">' + (isAccepted ? 'Changes save directly to this jurisdiction\'s source register.' : 'Review the citation and link below. Add it only when it is suitable for this jurisdiction and topic.') + '</div>' +
                '<div class="mt-2"><strong>Jurisdiction:</strong> ' + escapeHtml(proposal.jurisdiction) + ' &middot; <strong>Topic' + (isAccepted && topicKeys.length !== 1 ? 's' : '') + ':</strong> ' + topicsLine + '</div>' +
                topicPicker +
                '<div id="sourceDiscoveryReviewMeta">' + _sourceDiscoveryReviewMetaHtml(proposal, defaultTopicKey) + '</div>' +
                '<div class="form-group mt-3 mb-2"><label>Source citation <span class="text-danger">*</span></label><input type="text" class="form-control form-control-sm" id="sourceDiscoveryReviewCitation" value="' + escapeHtml(proposal.citation) + '"></div>' +
                '<div class="form-group mb-2"><label>Source URL <small class="text-muted">(optional)</small> <button type="button" class="btn btn-sm btn-outline-primary py-0 ml-2" onclick="return _openSourceDiscoveryReviewLink()"><i class="fa fa-external-link-alt"></i> Link</button></label><input type="url" class="form-control form-control-sm" id="sourceDiscoveryReviewUrl" value="' + escapeHtml(proposal.url) + '"></div>' +
                '<div class="form-group mb-3"><label>Notes <small class="text-muted">(optional)</small></label><textarea class="form-control form-control-sm" id="sourceDiscoveryReviewNotes" rows="4">' + escapeHtml(proposal.notes) + '</textarea></div>' +
                '<button type="button" class="btn btn-sm btn-outline-secondary mr-2" title="Return without further changes." onclick="return _returnFromSourceReview()"><i class="fa fa-arrow-left"></i> Done</button>' +
                (isAccepted && topicKeys.length > 0 ? '<button type="button" class="btn btn-sm btn-outline-warning mr-2" title="Unlink only the selected topic from this source; the source stays registered for any other topics it covers. If this is the only topic, the source is removed entirely." onclick="return _rejectAcceptedSourceTopic()"><i class="fa fa-unlink"></i> Reject Source for This Subtopic Only</button>' : '') +
                (isRejectedWhole ?
                    '<button type="button" class="btn btn-sm btn-outline-success mr-2" title="Restore this source to active status." onclick="return _restoreAcceptedSource()"><i class="fa fa-undo"></i> Restore</button>' :
                    '<button type="button" class="btn btn-sm btn-outline-danger mr-2" title="' + (isAccepted ? 'Mark this entire source as rejected. It stays on file but is treated as not in effect; you can restore it later.' : 'Do not add this source. This is remembered so it stays marked Rejected in the results list.') + '" onclick="return ' + (isAccepted ? '_rejectAcceptedSourceWhole()' : '_rejectSourceDiscoveryProposal()') + '"><i class="fa fa-ban"></i> Reject Source</button>') +
                (isAccepted ?
                    '<button type="button" class="btn btn-sm btn-success" onclick="return _saveAcceptedSourceReview()"><i class="fa fa-save"></i> Save Changes</button>' :
                    '<button type="button" class="btn btn-sm btn-success" onclick="return _saveSourceDiscoveryProposal()"><i class="fa fa-plus"></i> Add Source</button>') +
                '</div>';
            panel.style.display = 'block';
        }

        function _rejectSourceDiscoveryProposal() {
            const proposal = _activeSourceDiscoveryProposal;
            if (!proposal) return false;
            const key = _sourceDiscoveryOutcomeKey(proposal.jurisdiction, proposal.topicKey);
            _sourceDiscoveryRejectedKeys.add(key);
            _saveSourceDiscoveryRejectedKeys();
            // Re-render so the results table reflects the rejection immediately; otherwise
            // returning to it just re-shows the stale HTML from the last search or restore.
            if (_sourceDiscoveryCurrentData) {
                _renderSourceDiscoveryResults(_sourceDiscoveryCurrentData);
                _renderSourceDiscoveryDuplicatePlans();
            }
            _returnToSourceDiscoveryResults();
            return false;
        }

        async function _saveSourceDiscoveryProposal() {
            const proposal = _activeSourceDiscoveryProposal;
            if (!proposal) return false;
            const citation = String(document.getElementById('sourceDiscoveryReviewCitation')?.value || '').trim();
            if (!citation) {
                alert('A source citation is required.');
                return false;
            }
            try {
                const data = await call('getRulesJson', {
                    jurisdiction: proposal.jurisdiction,
                    layer: proposal.layer
                });
                const rules = data.rules || {};
                const sources = Array.isArray(rules.sources) ? rules.sources.slice() : [];
                const nowIso = new Date().toISOString();
                sources.push({
                    citation,
                    url: String(document.getElementById('sourceDiscoveryReviewUrl')?.value || '').trim(),
                    notes: String(document.getElementById('sourceDiscoveryReviewNotes')?.value || '').trim(),
                    topic_keys: [proposal.topicKey],
                    last_verified: '',
                    last_change_check: '',
                    last_verified_method: '',
                    admission_status: 'admitted',
                    discovery_confidence: proposal.confidence !== null && proposal.confidence !== undefined ? proposal.confidence : null,
                    discovered_at: nowIso,
                    topic_discovery: {
                        [proposal.topicKey]: {
                            confidence: proposal.confidence !== null && proposal.confidence !== undefined ? proposal.confidence : null,
                            reasons: Array.isArray(proposal.reasons) ? proposal.reasons : [],
                            admission_status: 'admitted',
                            discovered_at: nowIso
                        }
                    }
                });
                await call('saveRulesJson', {
                    jurisdiction: proposal.jurisdiction,
                    layer: proposal.layer,
                    rules: Object.assign({}, rules, {
                        sources
                    })
                });
                // No confirmation dialog needed — the "Added" status is visible in the
                // results table as soon as we return to it.
                // Clear a prior rejection so it does not stay marked Rejected after being added.
                const proposalKey = _sourceDiscoveryOutcomeKey(proposal.jurisdiction, proposal.topicKey);
                _sourceDiscoveryRejectedKeys.delete(proposalKey);
                _saveSourceDiscoveryRejectedKeys();
                // Reflect the save in the results table immediately; the outcome came from the
                // AI search response and is otherwise never told a manual add happened.
                const outcomes = _sourceDiscoveryCurrentData && Array.isArray(_sourceDiscoveryCurrentData.outcomes) ?
                    _sourceDiscoveryCurrentData.outcomes : [];
                const matchedOutcome = outcomes.find(item => _sourceDiscoveryOutcomeKey(item.jurisdiction, item.topic_key) === proposalKey);
                if (matchedOutcome) {
                    matchedOutcome.status = 'admitted';
                    matchedOutcome.write_result = 'added';
                }
                if (_sourceDiscoveryCurrentData) {
                    _renderSourceDiscoveryResults(_sourceDiscoveryCurrentData);
                    // Without this, the "Added" mark only lives in memory — a reload restores
                    // the original search outcome and the indicator silently disappears.
                    await _saveSourceDiscoveryResult(_sourceDiscoveryCurrentData, _discoverySelection.jurisdictions, _discoverySelection.topics);
                }
                await loadReviewStatus();
                _returnToSourceDiscoveryResults();
            } catch (e) {
                alert(_friendlyActionError('source_save', e.message));
            }
            return false;
        }

        function _openSourceDiscoveryReviewLink() {
            const url = String(document.getElementById('sourceDiscoveryReviewUrl')?.value || '').trim().split(/\s*\|\s*/)[0] || '';
            if (!url) return false;
            window.open(url, '_blank', 'noopener');
            return false;
        }

        function _openSourceDiscoveryReview(proposalIndex) {
            const proposal = _sourceDiscoveryProposals[Number(proposalIndex)];
            if (!proposal) return false;
            _activeSourceDiscoveryProposal = proposal;
            _sourceDiscoveryActiveRowKey = proposal.rowKey || '';
            if (_sourceDiscoveryActiveRowKey) {
                document.querySelectorAll('.source-discovery-row-active').forEach(row => row.classList.remove('source-discovery-row-active', 'table-warning'));
                document.getElementById(_sourceDiscoveryActiveRowKey)?.classList.add('source-discovery-row-active', 'table-warning');
            }
            const layerSelect = document.getElementById('sourcesLayer');
            if (layerSelect && ['system', 'author'].includes(String(proposal.layer))) {
                layerSelect.value = proposal.layer;
            }
            // This view hides the jurisdiction list, so returning here must not reopen it.
            _srcDetailJurisdiction = '';
            showSourcesDetailPane();
            document.getElementById('sourcesWrap').style.display = 'none';
            _renderSourceDiscoveryReviewPanel(proposal);
            return false;
        }

        function _renderSourceDiscoveryResults(data) {
            const wrap = document.getElementById('sourceDiscoveryResultWrap');
            if (!wrap) return;
            _sourceDiscoveryCurrentData = data;
            _sourceDiscoveryProposals = [];
            const summary = data && data.summary ? data.summary : {};
            const outcomes = Array.isArray(data && data.outcomes ? data.outcomes : []) ? data.outcomes : [];

            let html = '<div class="border rounded p-2" style="background:#fff">' +
                '<strong>Source Search Results</strong>' +
                '<div class="mt-1">Added automatically: <strong class="text-success" title="The cited section was found displayed on the retrieved page, so the source was saved or matched to an existing source.">' + Number(summary.admitted || 0) + '</strong>' +
                ' | Needs review: <strong style="color:#725b00" title="A possible source was found, but a person should inspect it before adding it.">' + Number(summary.needs_review || 0) + '</strong>' +
                ' | Cannot use: <strong class="text-danger" title="The result failed source requirements, such as a missing citation, invalid link, or unusable response.">' + Number(summary.blocked || 0) + '</strong>' +
                ' | Use fallback: <strong class="text-muted" title="No suitable local authority was identified, so the applicable fallback text remains the working source.">' + Number(summary.no_authority_found || 0) + '</strong>' +
                (Number(summary.skipped_already_reliable || 0) > 0 ?
                    ' | Skipped (already verified): <strong style="color:#1e7e34" title="Already covered by a source with a checked origin, so it was not searched again. Tick \'Also re-search topics that already have a verified source\' to override.">' + Number(summary.skipped_already_reliable || 0) + '</strong>' : '') +
                (Number(summary.skipped_recently_searched || 0) > 0 ?
                    ' | Already answered: <strong style="color:#1e7e34" title="These subjects were searched recently enough that the answer still stands, so no search was bought. Each result below says what was concluded and when it is due to be asked again.">' + Number(summary.skipped_recently_searched || 0) + '</strong>' : '') +
                '</div>' +
                '<div class="text-muted" style="font-size:0.84em;margin-top:3px">A source is added automatically when the page actually displays the cited section and its address is secure (HTTPS). Official sources are tried first; a commercial publisher is used only when no official page shows the section, and is then recorded as a secondary source.</div>';

            if (outcomes.length) {
                html += '<div class="mt-2" style="font-size:0.9em"><strong>Located sources and search results</strong></div>' +
                    '<div style="max-height:330px;overflow:auto;margin-top:4px"><table class="table table-sm table-bordered mb-0" style="font-size:0.84em"><thead class="thead-light"><tr><th>Jurisdiction</th><th>Topic</th><th>Status <i class="fa fa-info-circle text-muted" title="Source status shows whether the proposed authority was added, needs human review, cannot be used, was rejected by the reviewer, or should fall back to broader guidance."></i></th><th>Proposed source</th><th>Reason</th><th style="width:88px;white-space:nowrap">Review</th></tr></thead><tbody>';
                outcomes.forEach((item, rowIndex) => {
                    const status = String(item.status || '');
                    const writeResult = String(item.write_result || '');
                    // True whenever this topic already has an official source on record, even if
                    // THIS run's own AI confidence landed on needs_review/blocked/etc. — e.g. a
                    // source added manually in an earlier search, whose confidence never reaches
                    // the auto-admit threshold on any given run. Independent of write_result,
                    // which only reflects this run's own auto-admit path.
                    const alreadyRegistered = status === 'admitted' || !!item.registered;
                    const isSkippedReliable = status === 'skipped_already_reliable' || status === 'skipped_recently_searched';
                    // A source recorded before this app checked a citation's origin (no
                    // discovered_at, no topic_discovery — see sourceHasReliableProvenance) is
                    // NOT the same fact as a source this app has actually vetted. Saying
                    // "Already listed" for both would tell the operator a suspect record is
                    // fine, which is exactly backwards.
                    const registeredReliable = !!item.registered_reliable;
                    const savedLabel = !alreadyRegistered ? 'Saved' :
                        (writeResult === 'merged' || (status !== 'admitted' && item.registered)) ?
                        (registeredReliable ? 'Already listed' : 'Listed (unverified origin)') :
                        (writeResult === 'added' ? 'Added' : 'Saved');
                    const isAddedSource = status === 'admitted' && writeResult === 'added';
                    const isSavedOrListedSource = alreadyRegistered;
                    const citation = String(item.citation || '').trim();
                    const url = String(item.url || '').trim();
                    const hasProposal = citation !== '' || url !== '';
                    const fallbackRecommendation = String(item.fallback_recommendation || '').trim();
                    const outcomeKey = _sourceDiscoveryOutcomeKey(item.jurisdiction, item.topic_key);
                    // NOT gated on !item.registered: a topic can already have some other
                    // source on file AND have this particular newly-proposed candidate
                    // separately rejected by the reviewer — those are independent facts, and
                    // hiding "Rejected" whenever any source was already registered wrongly
                    // suppressed the reviewer's own decision on this specific proposal.
                    const isRejected = status !== 'admitted' && _sourceDiscoveryRejectedKeys.has(outcomeKey);
                    // Distinct from "we found nothing": the state genuinely imposes no such
                    // duty, which is a finding a board can rely on rather than a gap to fill.
                    const notGoverned = String(item.reason_code || '') === 'topic_not_governed';
                    const label = isRejected ? 'Rejected' : (alreadyRegistered ? savedLabel : (notGoverned ? 'Not required here' : (status === 'needs_review' ? 'Needs review' : (status === 'blocked' ? 'Cannot use' : 'Use fallback'))));
                    const color = isRejected ? '#a5231a' : (alreadyRegistered ? (registeredReliable ? '#1e7e34' : '#8a6116') : (notGoverned ? '#1f6f8b' : (status === 'needs_review' ? '#725b00' : (status === 'blocked' ? '#a5231a' : '#5d6870'))));
                    const statusTitle = isRejected ?
                        'Reviewer rejected this proposed source. Use applicable fallback language unless a better official source is added manually.' :
                        (isSkippedReliable ?
                            'Already covered by a source whose origin this app has checked, so it was not searched again this run. Tick "Also re-search topics that already have a verified source" to override.' :
                            (alreadyRegistered ? (registeredReliable ?
                                    'This topic already has a source on record whose origin this app has checked (added automatically or by a reviewer), matched independent of this search\'s own result.' :
                                    'This topic has a source on record, but it predates the methods this app now uses to check a citation\'s origin before admitting it. It was searched again anyway, and the result of that fresh attempt is shown here — the existing source is kept either way.') :
                                (notGoverned ? 'This state imposes no requirement of this kind on associations like this one. That is a finding, not a missing source: nothing needs to be added, and this topic will not be searched again for a year.' :
                                    (status === 'needs_review' ? 'A possible source was found, but a person should inspect it before adding it.' :
                                        (status === 'blocked' ? 'The result failed source requirements, such as a missing citation, invalid link, or unusable response.' :
                                            'No suitable local authority was identified, so the applicable fallback text remains the working source.')))));
                    const noProposalMessage = notGoverned ?
                        'This state imposes no requirement of this kind. No source is needed for this topic.' :
                        (status === 'no_authority_found' ?
                            'No suitable local authority was identified. Use the applicable fallback or add a known official source manually.' :
                            'No usable source was returned. Use a known official source manually or rely on the applicable fallback.');
                    const reasons = Array.isArray(item.reasons) ? item.reasons.slice() : [];
                    if (status === 'no_authority_found' && fallbackRecommendation) {
                        reasons.push('Recommended fallback: ' + fallbackRecommendation);
                    }
                    const rowKey = 'source-discovery-row-' + rowIndex;
                    const proposalIndex = hasProposal ? _sourceDiscoveryProposals.push({
                        mode: 'proposal',
                        jurisdiction: String(item.jurisdiction || ''),
                        layer: String(data.layer || 'system'),
                        topicKey: String(item.topic_key || ''),
                        rowKey,
                        citation,
                        url,
                        notes: String(item.notes || ''),
                        confidence: item.confidence !== undefined ? Number(item.confidence) : null,
                        reasons: Array.isArray(item.reasons) ? item.reasons.slice() : []
                    }) - 1 : -1;
                    const proposal = hasProposal ?
                        '<div>' + escapeHtml(citation || 'Citation not supplied') + '</div>' +
                        (item.confidence !== undefined ? '<div class="text-muted">AI confidence: ' + Math.round(Number(item.confidence || 0) * 100) + '%' + (status === 'admitted' && writeResult === 'merged' ? ' · matched existing source record' : '') + (status === 'admitted' && writeResult === 'added' ? ' · added new source record' : '') + (url ? ' · <a href="' + escapeHtml(url.split(/\s*\|\s*/)[0]) + '" target="_blank" rel="noopener noreferrer">Open source</a>' : '') + '</div>' : (url ? '<div><a href="' + escapeHtml(url.split(/\s*\|\s*/)[0]) + '" target="_blank" rel="noopener noreferrer">Open source</a></div>' : '')) :
                        '<span class="text-muted">' + escapeHtml(noProposalMessage) + '</span>';
                    const registeredNote = (status !== 'admitted' && item.registered) ?
                        '<div class="text-muted mt-1" style="font-size:0.85em">Already on record: ' + escapeHtml(String(item.registered_citation || '(no citation)')) + '</div>' : '';
                    // "blocked" is always a hard failure here (missing/invalid/unreachable source,
                    // or the AI request itself failed) — never a legitimate candidate to review,
                    // so no Review button is offered for it or for no_authority_found.
                    const isHardFailure = status === 'blocked' || status === 'no_authority_found';
                    const reviewButton = (!isHardFailure && hasProposal) ?
                        '<button type="button" class="btn btn-sm ' + (isSavedOrListedSource ? 'btn-outline-dark' : 'btn-outline-primary') + ' py-0 px-2" style="white-space:nowrap" title="' + (status === 'admitted' ? 'Reopen this source review in case the reviewer changes their mind.' : 'Review this proposed source before adding it.') + '" onclick="return _openSourceDiscoveryReview(' + proposalIndex + ')"><i class="fa fa-search"></i> Review</button>' :
                        '';
                    const reviewerOutcome = isAddedSource ?
                        '<div class="text-dark mt-1" style="font-size:0.85em" title="Reviewer added this source."><i class="fa fa-check-circle"></i> Added</div>' :
                        (isRejected ? '<div class="text-danger mt-1" style="font-size:0.85em" title="Reviewer rejected this proposed source."><i class="fa fa-ban"></i> Rejected</div>' :
                            // Local caption matching the button's black/blue color, so it reads
                            // clearly without cross-referencing the Status column two cells over.
                            (isSavedOrListedSource ?
                                '<div class="text-dark mt-1" style="font-size:0.85em" title="This topic already has an official source on record.">On file</div>' :
                                '<div class="text-primary mt-1" style="font-size:0.85em" title="Not yet on record for this topic — review before adding.">New</div>'));
                    const reviewAction = reviewButton ? '<div style="white-space:nowrap;text-align:center">' + reviewButton + reviewerOutcome + '</div>' : '';
                    html += '<tr id="' + rowKey + '" class="' + (_sourceDiscoveryActiveRowKey === rowKey ? 'table-warning source-discovery-row-active' : '') + '"><td>' + escapeHtml(String(item.jurisdiction || '')) + '</td>' +
                        '<td>' + escapeHtml(String(item.topic_key || '')) + '</td>' +
                        '<td style="font-weight:600;color:' + color + '" title="' + escapeHtml(statusTitle) + '">' + escapeHtml(label) + (isRejected ? '<div class="text-muted" style="font-size:0.85em;font-weight:400" title="This rejected proposal will not be added; continue using fallback guidance for this topic.">Fallback</div>' : '') + '</td>' +
                        '<td>' + proposal + registeredNote + '</td>' +
                        '<td>' + escapeHtml(reasons.join(' ')) + '</td>' +
                        '<td>' + reviewAction + '</td></tr>';
                });
                html += '</tbody></table></div>';
            }
            html += '</div>';
            wrap.innerHTML = html;
            wrap.style.display = 'block';
        }

        async function _saveSourceDiscoveryResult(data, jurisdictions, topicKeys) {
            const stored = {
                saved_at: new Date().toISOString(),
                data,
                jurisdictions: Array.isArray(jurisdictions) ? jurisdictions : [],
                topic_keys: Array.isArray(topicKeys) ? topicKeys : []
            };
            // The full payload can be large (one row per jurisdiction x topic), so it is not
            // part of the frequently-polled getReviewStatus response; only a small sidecar
            // summary is (see server-side saveAdminPref). Update that sidecar locally too, so
            // the restore button reflects this save immediately rather than on the next poll.
            //
            // Awaited (not fire-and-forget): a caller that reloads the page right after the
            // search finishes must not be able to race ahead of this save and abort it.
            const saved = await _saveServerAdminPref(_sourceDiscoveryLastResultPref, stored);
            if (saved) {
                _serverAdminPrefs.sourceDiscoveryLastResultMeta = {
                    saved_at: stored.saved_at,
                    jurisdiction_count: stored.jurisdictions.length,
                    topic_count: stored.topic_keys.length,
                    summary: (data && data.summary) || {}
                };
                _syncSourceDiscoveryRestoreButton();
            }
            return saved;
        }

        function _sourceDiscoveryLastResultMeta() {
            const meta = _serverAdminPrefs && _serverAdminPrefs.sourceDiscoveryLastResultMeta;
            return (meta && meta.saved_at) ? meta : null;
        }

        async function _sourceDiscoveryLastResult() {
            const data = await call('getAdminPref', {
                name: _sourceDiscoveryLastResultPref
            });
            const stored = data && data.value;
            if (!stored || !stored.data || !stored.data.summary) return null;
            return stored;
        }

        function _syncSourceDiscoveryRestoreButton() {
            const btn = document.getElementById('btnRestoreSourceDiscoveryResult');
            if (!btn) return;
            const meta = _sourceDiscoveryLastResultMeta();
            if (!meta) {
                btn.style.display = 'none';
                return;
            }
            btn.style.display = '';
            btn.title = 'Reopen official-source search results from ' + fmtDateText(meta.saved_at || '') + '.';
        }

        async function _restoreSourceDiscoveryResult() {
            const btn = document.getElementById('btnRestoreSourceDiscoveryResult');
            const originalHtml = btn ? btn.innerHTML : '';
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Loading…';
            }
            let stored;
            try {
                stored = await _sourceDiscoveryLastResult();
            } catch (e) {
                alert('Unable to load the last search results: ' + (e && e.message ? e.message : String(e)));
                return false;
            } finally {
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = originalHtml;
                }
            }
            if (!stored) return false;
            _toggleSourcesSetupSection(true);
            _discoveryApplySelection(stored.jurisdictions || [], stored.topic_keys || []);
            _renderSourceDiscoveryResults(stored.data);
            await _screenSourceDiscoveryDuplicates(stored.jurisdictions || [], stored.data.layer || 'system');
            setTimeout(() => document.getElementById('sourceDiscoveryResultWrap')?.scrollIntoView({
                behavior: 'smooth',
                block: 'center'
            }), 80);
            return false;
        }

        async function _screenSourceDiscoveryDuplicates(jurisdictions, layer) {
            const wrap = document.getElementById('sourceDiscoveryResultWrap');
            if (!wrap) return;
            _sourceDiscoveryDuplicateScreenComplete = false;
            const plans = await Promise.all((jurisdictions || []).map(async jurisdiction => {
                try {
                    return await call('previewSourceDuplicateConsolidation', {
                        jurisdiction,
                        layer
                    });
                } catch (_) {
                    return null;
                }
            }));
            const duplicates = plans.filter(plan => plan && Number(plan.records_to_remove || 0) > 0);
            _sourceDiscoveryDuplicatePlans = duplicates;
            _sourceDiscoveryDuplicateScreenComplete = true;
            _renderSourceDiscoveryDuplicatePlans();
        }

        function _renderSourceDiscoveryDuplicatePlans() {
            const wrap = document.getElementById('sourceDiscoveryResultWrap');
            if (!wrap) return;
            document.getElementById('sourceDiscoveryDuplicates')?.remove();
            document.getElementById('sourceDiscoveryDuplicateStatus')?.remove();
            const duplicates = Array.isArray(_sourceDiscoveryDuplicatePlans) ? _sourceDiscoveryDuplicatePlans : [];
            if (!duplicates.length) {
                if (_sourceDiscoveryDuplicateScreenComplete) {
                    wrap.insertAdjacentHTML('beforeend', '<div class="text-success mt-2" id="sourceDiscoveryDuplicateStatus" style="font-size:0.85em"><i class="fa fa-check-circle"></i> Duplicate screen complete: no mergeable source records found.</div>');
                }
                return;
            }
            let html = '<div class="alert alert-warning py-2 px-3 mt-2 mb-0" id="sourceDiscoveryDuplicates">' +
                '<strong>Duplicate sources found</strong><div class="text-muted mt-1" style="font-size:0.85em">These records share the same official source location AND the same primary citation. Merging retains the first record, all topic links, and citation/note variants.</div>';
            duplicates.forEach((plan, index) => {
                const groupCount = Array.isArray(plan.duplicate_groups) ? plan.duplicate_groups.length : 0;
                const recordCount = Array.isArray(plan.duplicate_groups) ? plan.duplicate_groups.reduce((sum, group) => sum + (Array.isArray(group.records) ? group.records.length : 0), 0) : 0;
                html += '<div class="d-flex flex-wrap align-items-center justify-content-between mt-2" style="gap:8px">' +
                    '<span><strong>' + escapeHtml(String(plan.jurisdiction || '')) + '</strong>: ' + groupCount + ' group' + (groupCount === 1 ? '' : 's') + ' (' + recordCount + ' record' + (recordCount === 1 ? '' : 's') + ' total), ' + Number(plan.records_to_remove || 0) + ' will merge into the kept record' + (Number(plan.records_to_remove || 0) === 1 ? '' : 's') + '.</span>' +
                    '<button type="button" class="btn btn-sm btn-warning" onclick="return _mergeSourceDiscoveryDuplicates(' + index + ')"><i class="fa fa-compress"></i> Merge duplicates</button>' +
                    '</div>';
                (plan.duplicate_groups || []).slice(0, 10).forEach(group => {
                    (Array.isArray(group.records) ? group.records : []).forEach(record => {
                        const isKeep = String(record.role || '') === 'keep';
                        html += '<div class="text-muted" style="font-size:0.82em;padding-left:12px">' +
                            (isKeep ? 'Keep' : 'Merge') + ' #' + (Number(record.index || 0) + 1) + ': ' +
                            escapeHtml(String(record.citation || '(no citation)')) + '</div>';
                    });
                });
            });
            html += '</div>';
            wrap.insertAdjacentHTML('beforeend', html);
        }

        let _sourceDiscoveryDuplicatePlans = [];
        let _sourceDiscoveryDuplicateScreenComplete = false;

        async function _mergeSourceDiscoveryDuplicates(planIndex) {
            const plan = _sourceDiscoveryDuplicatePlans[Number(planIndex)];
            if (!plan) return false;
            const jurisdiction = String(plan.jurisdiction || '');
            const layer = String(plan.layer || 'system');
            const count = Number(plan.records_to_remove || 0);
            let detail = '';
            (plan.duplicate_groups || []).slice(0, 10).forEach(group => {
                (Array.isArray(group.records) ? group.records : []).forEach(record => {
                    const isKeep = String(record.role || '') === 'keep';
                    detail += '\n' + (isKeep ? 'KEEP  ' : 'MERGE ') + '#' + (Number(record.index || 0) + 1) + ': ' + String(record.citation || '(no citation)');
                });
                detail += '\n';
            });
            if (count === 0 || !confirm('Merge ' + count + ' duplicate source record' + (count === 1 ? '' : 's') + ' for ' + jurisdiction + '?\n' + detail + '\nThe retained record will keep all topic links and source-history details.')) return false;
            try {
                const result = await call('applySourceDuplicateConsolidation', {
                    jurisdiction,
                    layer
                });
                alert('Merged ' + Number(result.records_removed || 0) + ' duplicate source record' + (Number(result.records_removed || 0) === 1 ? '' : 's') + ' for ' + jurisdiction + '.');
                _sourceDiscoveryDuplicatePlans = [];
                document.getElementById('sourceDiscoveryDuplicates')?.remove();
                await loadReviewStatus();
            } catch (e) {
                alert(_friendlyActionError('source_save', e.message));
            }
            return false;
        }

        let _sourceDiscoveryActiveProgressId = '';
        let _sourceDiscoveryStopRequested = false;

        async function _stopSourceDiscovery() {
            if (!_sourceDiscoveryActiveProgressId || _sourceDiscoveryStopRequested) return false;
            if (!confirm('Stop this source search?\n\nSources already found have been saved and will be kept. Topics not yet searched will be skipped.')) return false;
            _sourceDiscoveryStopRequested = true;
            const stopBtn = document.getElementById('btnStopSourceDiscovery');
            if (stopBtn) {
                stopBtn.disabled = true;
                stopBtn.textContent = 'Stopping…';
            }
            try {
                await call('cancelSourceDiscovery', {
                    progress_id: _sourceDiscoveryActiveProgressId
                });
            } catch (e) {
                _sourceDiscoveryStopRequested = false;
                if (stopBtn) {
                    stopBtn.disabled = false;
                    stopBtn.textContent = 'Stop';
                }
                alert('Unable to stop the search: ' + (e && e.message ? e.message : String(e)));
            }
            return false;
        }

        function _sourceDiscoveryProgressHtml(progress) {
            const hasProgress = !!(progress && progress.topic_key);
            const processed = Number(progress && progress.processed || 0);
            const total = Number(progress && progress.total || 0);
            const pct = total > 0 ? Math.max(5, Math.min(100, Math.round((processed / total) * 100))) : 28;
            const detail = hasProgress ?
                escapeHtml(String(progress.jurisdiction || '')) + ' / ' + escapeHtml(String(progress.topic_key || '')) +
                ' (' + processed + ' of ' + total + ')' : 'Preparing search…';
            const activity = String((progress && progress.activity) || '').trim();
            const parseRetries = Number(progress && progress.parse_retries || 0);
            const urlRetries = Number(progress && progress.url_retries || 0);
            const retryBits = [];
            if (parseRetries > 0) retryBits.push(parseRetries + ' unclear response' + (parseRetries === 1 ? '' : 's') + ' retried');
            if (urlRetries > 0) retryBits.push(urlRetries + ' stale URL' + (urlRetries === 1 ? '' : 's') + ' re-checked');
            const activityLine = activity ?
                '<span class="source-discovery-progress-activity">' + escapeHtml(activity) + '</span>' : '';
            const retryLine = retryBits.length ?
                '<span class="source-discovery-progress-retries text-muted">' + escapeHtml(retryBits.join(' · ')) + '</span>' : '';
            const stopLabel = _sourceDiscoveryStopRequested ? 'Stopping…' : 'Stop';
            const last = (progress && progress.last_result && typeof progress.last_result === 'object') ? progress.last_result : null;
            const lastStyle = {
                admitted: ['#1e7e34', '✓'],
                none: ['#725b00', '–'],
                failed: ['#a5231a', '✗'],
                skipped: ['#5d6870', '↷'],
            } [String(last && last.outcome || '')] || ['#5d6870', '•'];
            const lastLine = (last && last.text) ?
                '<span class="source-discovery-progress-last" style="display:block;margin-top:2px;font-size:0.82rem;font-weight:600;color:' + lastStyle[0] + '">' +
                'Previous: ' + escapeHtml(String(last.topic_key || '')) + ' — ' + lastStyle[1] + ' ' + escapeHtml(String(last.text)) +
                (Number(last.candidates || 0) > 0 ? ' <span style="font-weight:500;opacity:0.8">(' + Number(last.candidates) + ' page' + (Number(last.candidates) === 1 ? '' : 's') + ' tried)</span>' : '') +
                ' <span style="font-weight:500;opacity:0.8">Saved so far: ' + Number(progress && progress.saved_so_far || 0) + '</span>' +
                '</span>' : '';
            return '<span class="source-discovery-progress" role="status" aria-live="polite">' +
                '<img src="<?php echo $url_path_kit_images; ?>processing.gif" alt="">' +
                '<span><span>Searching for proposed sources</span>' +
                lastLine +
                '<span class="source-discovery-progress-detail">' + detail + '</span>' +
                activityLine + retryLine +
                '<span class="source-discovery-progress-bar" aria-hidden="true"><span style="width:' + pct + '%"></span></span></span>' +
                '<button type="button" class="btn btn-sm btn-outline-danger ml-2" id="btnStopSourceDiscovery"' +
                (_sourceDiscoveryStopRequested ? ' disabled' : '') +
                ' title="Stop after the current topic. Sources already found are kept."' +
                ' onclick="return _stopSourceDiscovery()">' + stopLabel + '</button></span>';
        }

        // Repaints the progress box WITHOUT replacing the animated wrapper. The poll runs every
        // 1200ms against a 1600ms pulse, so rebuilding the wrapper restarted the animation
        // before it could fade back and the fade-out read as a hard cut rather than a pulse.
        function _sourceDiscoveryProgressPaint(statusEl, progress) {
            if (!statusEl) return;
            const html = _sourceDiscoveryProgressHtml(progress);
            const live = statusEl.querySelector('.source-discovery-progress');
            if (!live) {
                statusEl.innerHTML = html;
                return;
            }
            const staged = document.createElement('div');
            staged.innerHTML = html;
            const fresh = staged.querySelector('.source-discovery-progress');
            if (!fresh) {
                statusEl.innerHTML = html;
                return;
            }
            live.innerHTML = fresh.innerHTML;
        }

        // ---- Source-discovery scope pickers -------------------------------------
        // Selection is the single source of truth; the Advanced textareas are kept in
        // sync both ways so a saved scope can never disagree with what the run uses.
        let _discoverySelection = {
            jurisdictions: [],
            topics: []
        };
        let _discoveryTopicCatalog = null;
        let _discoveryPickerMode = '';
        let _discoveryPickerDraft = new Set();

        function _discoveryJurisdictionCatalog() {
            // Built from the review rows already loaded for the Sources/Review tabs, so the
            // picker shows the same jurisdictions (and status) without another round trip.
            const seen = new Set();
            return (Array.isArray(_reviewRows) ? _reviewRows : []).reduce((acc, r) => {
                const key = String(r.jurisdiction || '').trim();
                if (!key || seen.has(key)) return acc;
                seen.add(key);
                acc.push({
                    key,
                    group: String(r.country_label || '').trim() || (key.split('/')[0] || 'Other').toUpperCase(),
                    label: String(r.region_label || r.jurisdiction_label || key).trim(),
                    status: String(r.status || '').trim(),
                    sourceCount: Number(r.source_count || 0),
                    lastVerified: r.last_verified || '',
                });
                return acc;
            }, []);
        }

        async function _discoveryLoadTopicCatalog() {
            if (_discoveryTopicCatalog) return _discoveryTopicCatalog;
            const data = await call('getCoverageMatrix');
            const seen = new Set();
            _discoveryTopicCatalog = (data && Array.isArray(data.matrix) ? data.matrix : [])
                .map(row => ({
                    key: String(row.topic_key || '').trim(),
                    category: String(row.category || '').trim(),
                    sub: String(row.sub || '').trim(),
                    description: String(row.description || '').trim(),
                }))
                .filter(t => {
                    if (!t.key || seen.has(t.key)) return false;
                    seen.add(t.key);
                    return true;
                });
            return _discoveryTopicCatalog;
        }

        function _discoverySaveSelection() {
            // Server-side so setup can span devices and sessions; see _serverAdminPrefs.
            _saveServerAdminPref('sourceDiscoveryScope', {
                jurisdictions: _discoverySelection.jurisdictions,
                topics: _discoverySelection.topics,
            });
        }

        function _discoverySyncAdvancedFields() {
            const jEl = document.getElementById('sourceDiscoveryJurisdictions');
            const tEl = document.getElementById('sourceDiscoveryTopics');
            if (jEl) jEl.value = _discoverySelection.jurisdictions.join(', ');
            if (tEl) tEl.value = _discoverySelection.topics.join(', ');
        }

        function _discoveryRenderSummary() {
            const jWrap = document.getElementById('discoveryJurisdictionSummary');
            const tWrap = document.getElementById('discoveryTopicSummary');
            const estWrap = document.getElementById('discoveryScopeEstimate');
            const jCount = _discoverySelection.jurisdictions.length;
            const tCount = _discoverySelection.topics.length;

            if (jWrap) {
                jWrap.innerHTML = jCount === 0 ?
                    '<span class="text-danger">None selected — choose at least one.</span>' :
                    '<span class="text-dark">' + jCount + ' selected:</span> <span class="text-muted">' +
                    escapeHtml(_discoverySelection.jurisdictions.slice(0, 6).join(', ')) +
                    (jCount > 6 ? ', +' + (jCount - 6) + ' more' : '') + '</span>';
            }
            if (tWrap) {
                tWrap.innerHTML = tCount === 0 ?
                    '<span class="text-muted">All Topic/Subtopics.</span>' :
                    '<span class="text-dark">' + tCount + ' selected:</span> <span class="text-muted">' +
                    escapeHtml(_discoverySelection.topics.slice(0, 4).join(', ')) +
                    (tCount > 4 ? ', +' + (tCount - 4) + ' more' : '') + '</span>';
            }
            if (estWrap) {
                const topicsPerRun = tCount > 0 ? tCount :
                    (_discoveryTopicCatalog ? _discoveryTopicCatalog.length : 0);
                if (jCount === 0 || topicsPerRun === 0) {
                    estWrap.innerHTML = '';
                } else {
                    const searches = jCount * topicsPerRun;
                    // Rough planning figure only; actual pace depends on provider latency.
                    const mins = Math.max(1, Math.round(searches * 8 / 60));
                    const heavy = searches > 200;
                    // Bootstrap's .text-warning is too light to read as body text; use the
                    // same darker amber already used elsewhere on this page for warnings.
                    estWrap.innerHTML = '<span style="' + (heavy ? 'color:#725b00;font-weight:600' : 'color:#6c757d') + '">' +
                        '<i class="fa fa-calculator"></i> ' + jCount + ' jurisdiction' + (jCount === 1 ? '' : 's') +
                        ' × ' + topicsPerRun + ' topic' + (topicsPerRun === 1 ? '' : 's') +
                        ' = <strong>' + searches + '</strong> searches (roughly ' + mins + ' min)' +
                        (heavy ? '. That is a long run — you can safely stop it partway and keep what was found.' : '') +
                        '</span>';
                }
            }
            _estateHealthRenderEstimate();
        }

        function _discoveryApplySelection(jurisdictions, topics, options = {}) {
            _discoverySelection.jurisdictions = Array.from(new Set(jurisdictions.filter(Boolean)));
            _discoverySelection.topics = Array.from(new Set(topics.filter(Boolean)));
            _discoverySyncAdvancedFields();
            _discoveryRenderSummary();
            if (options.save !== false) _discoverySaveSelection();
            _discoveryRefreshPreview();
        }

        // The search setup follows the state last worked on; a remembered selection once sent a
        // Florida search to Oregon. Fallback levels are skipped: generation touches them in passing.
        function _discoveryFollowJurisdiction(jKey) {
            jKey = String(jKey || '').trim();
            if (!jKey || jKey.endsWith('/default')) return;
            const current = _discoverySelection.jurisdictions || [];
            if (current.length === 1 && current[0] === jKey) return;
            _discoveryApplySelection([jKey], _discoverySelection.topics || []);
            const status = document.getElementById('sourceDiscoveryStatus');
            if (status) {
                status.className = 'text-muted';
                status.textContent = 'Search setup now targets ' + jKey + ', the jurisdiction you last worked on. Use Select Jurisdictions… to change it.';
            }
        }

        // Says what the next search will do before anything is paid for. Free: it counts what is on
        // file using the same skip rules the search applies.
        let _discoveryPreviewTimer = null;
        let _discoveryPreviewSeq = 0;

        function _discoveryRefreshPreview() {
            clearTimeout(_discoveryPreviewTimer);
            _discoveryPreviewTimer = setTimeout(async () => {
                const wrap = document.getElementById('sourceDiscoveryPreview');
                if (!wrap) return;
                const jurisdictions = _discoverySelection.jurisdictions.slice();
                const topics = _discoverySelection.topics.slice();
                if (!jurisdictions.length || !topics.length) {
                    wrap.innerHTML = '';
                    return;
                }
                const seq = ++_discoveryPreviewSeq;
                const force = !!document.getElementById('sourceDiscoveryForceResearch')?.checked;
                wrap.innerHTML = '<span class="text-muted"><i class="fa fa-spinner fa-spin"></i> Working out what this search would do\u2026</span>';
                try {
                    const r = await call('previewSourceDiscovery', {
                        jurisdictions,
                        topic_keys: topics,
                        force_research: force ? 1 : 0,
                        layer: document.getElementById('sourcesLayer')?.value === 'author' ? 'author' : 'system'
                    });
                    if (seq !== _discoveryPreviewSeq) return;
                    wrap.innerHTML = _discoveryPreviewHtml(r || {}, force);
                } catch (e) {
                    if (seq === _discoveryPreviewSeq) wrap.innerHTML = '<span class="text-muted">Preview unavailable: ' + escapeHtml(String((e && e.message) || e)) + '</span>';
                }
            }, 300);
        }

        function _discoveryPreviewHtml(r, force) {
            const rows = r.jurisdictions || [];
            const t = r.totals || {};
            const searches = Number(t.searches || 0);
            let html = '<div class="border rounded px-2 py-1" style="background:#f8f9fb">' +
                '<div><strong>' + (searches ? 'This search would make about ' + searches + ' paid search(es).' : 'Nothing to search: every selected subject is already covered or answered.') + '</strong>' +
                (!force && Number(t.searches_if_forced || 0) > searches ?
                    ' <span class="text-muted">Ticking "Also re-search" would raise it to about ' + Number(t.searches_if_forced) + '.</span>' : '') + '</div>';
            rows.forEach(function(row) {
                const parts = [row.subjects + ' subject(s) selected'];
                if ((row.covered || []).length) parts.push(row.covered.length + ' already have a verified source and will be skipped');
                if ((row.answered || []).length) parts.push(row.answered.length + ' were already answered recently and will be skipped');
                parts.push((row.to_search || []).length + ' will be searched' + (Number(row.passes) > 1 ? ', once for each of its ' + row.passes + ' acts' : ''));
                html += '<div class="mt-1"><strong>' + escapeHtml(String(row.jurisdiction)) + ':</strong> ' + escapeHtml(parts.join('; ')) + '.';
                if ((row.to_search || []).length) {
                    html += ' <details style="display:inline"><summary style="cursor:pointer;display:inline" class="text-primary">Which subjects</summary>' +
                        '<div class="text-muted pl-2">' + row.to_search.map(k => escapeHtml(String(k))).join(', ') + '</div></details>';
                }
                html += '</div>';
            });
            return html + '</div>';
        }

        // ---- Estate-wide health checker ------------------------------------------
        // Runs the same three per-jurisdiction checks the Sources tab already offers, across
        // every jurisdiction in _discoverySelection, so an operator does not have to open each
        // one. Deliberately whole-jurisdiction only for all three checks (see the panel's own
        // explanatory text) — the Topic/Subtopics selection has no effect here.
        let _estateHealthRun = null;

        function _estateHealthStorageKey() {
            return 'lp_estate_health_run';
        }

        function _estateHealthSaveProgress(run) {
            _safeStorageSet(_estateHealthStorageKey(), JSON.stringify({
                jurisdictions: run.jurisdictions,
                layer: run.layer,
                checks: run.checks,
                index: run.index,
                total: run.jurisdictions.length,
                savedAt: new Date().toISOString(),
            }));
        }

        function _estateHealthClearProgress() {
            _safeStorageSet(_estateHealthStorageKey(), '');
        }

        function _estateHealthLoadSavedProgress() {
            const raw = _safeStorageGet(_estateHealthStorageKey());
            if (!raw) return null;
            try {
                const parsed = JSON.parse(raw);
                if (parsed && Array.isArray(parsed.jurisdictions) && parsed.index < parsed.total) return parsed;
            } catch (_) {
                // Fall through to null below.
            }
            return null;
        }

        function _estateHealthShowResumeBanner() {
            const wrap = document.getElementById('estateHealthResumeWrap');
            if (!wrap) return;
            const saved = _estateHealthLoadSavedProgress();
            if (!saved) {
                wrap.style.display = 'none';
                wrap.innerHTML = '';
                return;
            }
            wrap.style.display = '';
            wrap.innerHTML = '<span class="text-muted">An earlier check stopped at jurisdiction ' +
                (saved.index + 1) + ' of ' + saved.total + '.</span> ' +
                '<button type="button" class="btn btn-sm btn-outline-secondary ml-1" onclick="_resumeEstateHealthRun()">Resume</button> ' +
                '<button type="button" class="btn btn-sm btn-link text-muted" onclick="_estateHealthClearProgress();_estateHealthShowResumeBanner();">Dismiss</button>';
        }

        function _resumeEstateHealthRun() {
            const saved = _estateHealthLoadSavedProgress();
            if (saved) _runEstateSourceChecks({
                resumeFrom: saved
            });
        }

        // Rough planning figures only; actual pace depends on host and network latency.
        // Flat per-jurisdiction, since all three checks are always whole-jurisdiction now.
        function _estateHealthEstimateSeconds() {
            const jurisdictions = _discoverySelection.jurisdictions;
            const jCount = jurisdictions.length;
            if (!jCount) return 0;
            const byKey = new Map((_reviewRows || []).map(r => [r.jurisdiction, r]));
            let seconds = 0;
            if (document.getElementById('estateCheckIntegrity')?.checked) seconds += jCount * 1;
            if (document.getElementById('estateCheckLinks')?.checked) {
                let totalSources = 0;
                for (const jKey of jurisdictions) totalSources += Number((byKey.get(jKey) || {}).source_count || 0);
                seconds += totalSources * 8;
            }
            if (document.getElementById('estateCheckRelevance')?.checked) seconds += jCount * 60;
            return seconds;
        }

        function _estateHealthRenderEstimate() {
            const wrap = document.getElementById('estateHealthEstimate');
            if (!wrap) return;
            const jCount = _discoverySelection.jurisdictions.length;
            if (jCount === 0) {
                wrap.innerHTML = '<span class="text-danger">No jurisdictions selected above.</span>';
                return;
            }
            const seconds = _estateHealthEstimateSeconds();
            const mins = Math.max(1, Math.round(seconds / 60));
            const heavy = seconds > 600;
            wrap.innerHTML = '<span style="' + (heavy ? 'color:#725b00;font-weight:600' : 'color:#6c757d') + '">' +
                '<i class="fa fa-calculator"></i> ' + jCount + ' jurisdiction' + (jCount === 1 ? '' : 's') +
                ' — estimated ' + (mins <= 1 ? 'about a minute' : ('roughly ' + mins + ' min')) +
                '. <i class="fa fa-shield-alt ml-1"></i> No AI used — all three checks are free.' +
                (heavy ? ' You can pause or stop partway and keep what was found.' : '') +
                '</span>';
        }

        function _pauseEstateHealthRun() {
            if (!_estateHealthRun || !_estateHealthRun.running) return;
            _estateHealthRun.pauseRequested = true;
            const pauseBtn = document.getElementById('btnEstateHealthPause');
            if (pauseBtn) {
                pauseBtn.disabled = true;
                pauseBtn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Pausing…';
            }
        }

        // Stop aborts the in-flight request immediately, unlike Pause which lets it finish.
        function _stopEstateHealthRun() {
            if (!_estateHealthRun) return;
            _estateHealthRun.pauseRequested = true;
            _estateHealthRun.stopped = true;
            if (_estateHealthRun.controller) _estateHealthRun.controller.abort();
        }

        async function _runEstateSourceChecks(options = {}) {
            if (_estateHealthRun && _estateHealthRun.running) return;

            const resume = options.resumeFrom || null;
            const jurisdictions = resume ? resume.jurisdictions.slice() : _discoverySelection.jurisdictions.slice();
            if (!jurisdictions.length) {
                alert('Select at least one jurisdiction above first.');
                return;
            }
            const layer = resume ? resume.layer : (document.getElementById('sourcesLayer')?.value === 'author' ? 'author' : 'system');
            const checks = resume ? resume.checks : {
                integrity: !!document.getElementById('estateCheckIntegrity')?.checked,
                links: !!document.getElementById('estateCheckLinks')?.checked,
                relevance: !!document.getElementById('estateCheckRelevance')?.checked,
            };
            if (!checks.integrity && !checks.links && !checks.relevance) {
                alert('Choose at least one check to run.');
                return;
            }

            const run = {
                jurisdictions,
                layer,
                checks,
                index: resume ? resume.index : 0,
                running: true,
                pauseRequested: false,
                stopped: false,
                controller: new AbortController(),
            };
            _estateHealthRun = run;

            const startBtn = document.getElementById('btnEstateHealthStart');
            const pauseBtn = document.getElementById('btnEstateHealthPause');
            const stopBtn = document.getElementById('btnEstateHealthStop');
            const statusEl = document.getElementById('estateHealthStatus');
            const logEl = document.getElementById('estateHealthLog');
            const resumeWrap = document.getElementById('estateHealthResumeWrap');
            if (resumeWrap) resumeWrap.style.display = 'none';
            if (startBtn) {
                startBtn.disabled = true;
                startBtn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Checking…';
            }
            if (pauseBtn) {
                pauseBtn.style.display = '';
                pauseBtn.disabled = false;
                pauseBtn.innerHTML = '<i class="fa fa-pause"></i> Pause';
            }
            if (stopBtn) stopBtn.style.display = '';
            if (!resume && logEl) logEl.innerHTML = '';

            const total = jurisdictions.length;
            const started = Date.now();

            for (let i = run.index; i < total; i++) {
                if (run.pauseRequested) {
                    run.index = i;
                    break;
                }

                const jKey = jurisdictions[i];
                const elapsed = _formatElapsed(Date.now() - started);
                if (statusEl) {
                    statusEl.innerHTML = '<span class="text-info"><i class="fa fa-spinner fa-spin verify-spinner lp-status-spinner"></i> Checking ' +
                        escapeHtml(jKey) + ' (' + (i + 1) + ' of ' + total + ')… <span class="text-muted">' + escapeHtml(elapsed) + '</span></span>' +
                        _renderProgressBar(i / total);
                }

                const parts = [];
                let aborted = false;
                try {
                    if (checks.integrity) {
                        const r = await call('sourceIntegrityCheck', {
                            jurisdiction: jKey,
                            layer
                        }, {
                            signal: run.controller.signal
                        });
                        const counts = r.counts || {};
                        // Informational notes are not issues; counting them here reported a
                        // state as having problems when every finding said "no action needed".
                        const found = (counts.blocking || 0) + (counts.review || 0);
                        const noted = counts.info || 0;
                        parts.push(found ? (found + ' integrity issue(s)') : ('integrity ok' + (noted ? ' (' + noted + ' noted)' : '')));
                    }

                    if (checks.links) {
                        if (!_srcAccordionState[jKey] || !Array.isArray(_srcAccordionState[jKey].sources)) {
                            await _loadJurisdictionSources(jKey);
                        }
                        const sources = (_srcAccordionState[jKey] || {}).sources || [];
                        let bad = 0;
                        for (let s = 0; s < sources.length; s++) {
                            if (run.pauseRequested) {
                                run.index = i;
                                aborted = true;
                                break;
                            }
                            if (statusEl) {
                                statusEl.innerHTML = '<span class="text-info"><i class="fa fa-spinner fa-spin verify-spinner lp-status-spinner"></i> ' +
                                    escapeHtml(jKey) + ': screening source ' + (s + 1) + ' of ' + sources.length +
                                    ' (jurisdiction ' + (i + 1) + ' of ' + total + ')…</span>' + _renderProgressBar(i / total);
                            }
                            const res = await call('checkSourceLinks', {
                                jurisdiction: jKey,
                                layer,
                                source_indexes: [s]
                            }, {
                                signal: run.controller.signal
                            });
                            const one = (res.results || [])[0];
                            if (one && sources[s]) {
                                sources[s].link_status = one.status;
                                sources[s].link_status_detail = one.detail;
                                if (one.status !== 'ok') bad++;
                            }
                        }
                        if (aborted) break;
                        parts.push(bad ? (bad + ' link problem(s)') : (sources.length ? 'links ok' : 'no sources'));
                    }

                    if (checks.relevance) {
                        const r = await call('runSourceValidityCheck', {
                            jurisdiction: jKey,
                            layer,
                            context_key: _getCheckContextKey(jKey),
                            force: false,
                            run_mode: 'evidence_only',
                            verify_all: true,
                        }, {
                            signal: run.controller.signal
                        });
                        parts.push('relevance checked (' + (r.record_count || 0) + ' record(s))');
                    }
                } catch (e) {
                    if (String(e && e.name || '') === 'AbortError') {
                        run.index = i;
                        break;
                    }
                    parts.push('error: ' + (e && e.message ? e.message : String(e)));
                }

                if (logEl) {
                    const line = '<strong>' + escapeHtml(jKey) + '</strong>: ' + escapeHtml(parts.join(', ') || 'nothing selected') +
                        ' <button type="button" class="btn btn-link btn-sm p-0 align-baseline" onclick="openJurisdictionInSources(\'' + jKey + '\')">View</button>';
                    logEl.insertAdjacentHTML('afterbegin', '<div>' + line + '</div>');
                }

                // Refreshes this jurisdiction's Health cell from what is now on disk. This is
                // how the run's findings reach the table — it always reads the whole
                // jurisdiction (see source_health.php), matching what was just checked.
                _loadJurisdictionHealth([{
                    jurisdiction: jKey
                }]);

                run.index = i + 1;
            }

            const finishedAll = run.index >= total && !run.pauseRequested;
            run.running = false;
            if (startBtn) {
                startBtn.disabled = false;
                startBtn.innerHTML = '<i class="fa fa-stethoscope"></i> Check Selected Sources';
            }
            if (pauseBtn) pauseBtn.style.display = 'none';
            if (stopBtn) stopBtn.style.display = 'none';
            if (statusEl) {
                statusEl.innerHTML = finishedAll ?
                    ('<span class="text-success"><i class="fa fa-check-circle"></i> Checked ' + total + ' jurisdiction(s).</span>') :
                    ('<span class="text-warning"><i class="fa fa-pause-circle"></i> Stopped after ' + run.index + ' of ' + total + '. Resume to continue.</span>');
            }
            if (finishedAll) {
                _estateHealthClearProgress();
            } else {
                _estateHealthSaveProgress(run);
            }
            _estateHealthShowResumeBanner();
        }

        async function _discoveryRestoreSelection() {
            const stored = _serverAdminPrefs && _serverAdminPrefs.sourceDiscoveryScope;
            if (!stored || typeof stored !== 'object') {
                _discoveryRenderSummary();
                return;
            }
            const savedJ = Array.isArray(stored.jurisdictions) ? stored.jurisdictions.map(String) : [];
            const savedT = Array.isArray(stored.topics) ? stored.topics.map(String) : [];

            const knownJ = new Set(_discoveryJurisdictionCatalog().map(j => String(j.key)));
            let knownT = null;
            if (savedT.length) {
                try {
                    knownT = new Set((await _discoveryLoadTopicCatalog()).map(t => t.key));
                } catch (_) {
                    knownT = null; // Leave topics untouched if the catalog cannot be read.
                }
            }

            const keptJ = knownJ.size ? savedJ.filter(k => knownJ.has(k)) : savedJ;
            const keptT = knownT ? savedT.filter(k => knownT.has(k)) : savedT;
            const dropped = (savedJ.length - keptJ.length) + (savedT.length - keptT.length);

            _discoveryApplySelection(keptJ, keptT, {
                save: dropped > 0
            });
            if (dropped > 0) {
                const status = document.getElementById('sourceDiscoveryStatus');
                if (status) {
                    status.className = 'text-warning-readable';
                    status.textContent = dropped + ' saved selection' + (dropped === 1 ? '' : 's') +
                        ' no longer exist and were removed from your saved scope.';
                }
            }
        }

        function _discoveryPickerRows() {
            if (_discoveryPickerMode === 'jurisdictions') {
                return _discoveryJurisdictionCatalog().map(j => ({
                    key: j.key,
                    group: j.group,
                    label: j.label,
                    note: (j.sourceCount ? j.sourceCount + ' source' + (j.sourceCount === 1 ? '' : 's') : 'no sources yet') +
                        (j.status ? ' · ' + j.status.replace(/_/g, ' ') : ''),
                }));
            }
            return (_discoveryTopicCatalog || []).map(t => ({
                key: t.key,
                group: t.category || 'Other',
                label: t.sub || t.key,
                note: t.description || '',
            }));
        }

        function _discoveryPickerRender() {
            const body = document.getElementById('discoveryPickerBody');
            const countEl = document.getElementById('discoveryPickerCount');
            const filter = (document.getElementById('discoveryPickerFilter').value || '').trim().toLowerCase();
            if (!body) return;

            const groups = new Map();
            _discoveryPickerRows().forEach(row => {
                if (filter && !(row.key + ' ' + row.label + ' ' + (row.note || '')).toLowerCase().includes(filter)) return;
                if (!groups.has(row.group)) groups.set(row.group, []);
                groups.get(row.group).push(row);
            });

            if (groups.size === 0) {
                body.innerHTML = '<div class="text-muted">Nothing matches that filter.</div>';
            } else {
                let h = '';
                groups.forEach((rows, group) => {
                    const groupId = 'dpg-' + group.replace(/[^a-z0-9]/gi, '-');
                    h += '<div class="mb-3">' +
                        '<label class="mb-1" style="font-weight:600">' +
                        '<input type="checkbox" class="dp-group" data-group="' + escapeHtml(group) + '" id="' + groupId + '"> ' +
                        escapeHtml(group) + ' <span class="text-muted" style="font-weight:400">(' + rows.length + ')</span>' +
                        '</label><div style="padding-left:18px">';
                    rows.forEach(row => {
                        h += '<div><label class="mb-1" style="font-weight:400">' +
                            '<input type="checkbox" class="dp-item" data-group="' + escapeHtml(group) + '" value="' + escapeHtml(row.key) + '"' +
                            (_discoveryPickerDraft.has(row.key) ? ' checked' : '') + '> ' +
                            escapeHtml(row.label) + ' <code class="text-muted">' + escapeHtml(row.key) + '</code>' +
                            (row.note ? ' <span class="text-muted">— ' + escapeHtml(row.note) + '</span>' : '') +
                            '</label></div>';
                    });
                    h += '</div></div>';
                });
                body.innerHTML = h;
            }

            body.querySelectorAll('.dp-item').forEach(el => {
                el.addEventListener('change', () => {
                    if (el.checked) _discoveryPickerDraft.add(el.value);
                    else _discoveryPickerDraft.delete(el.value);
                    _discoveryPickerRefreshGroupStates();
                    _discoveryPickerUpdateCount();
                });
            });
            body.querySelectorAll('.dp-group').forEach(el => {
                el.addEventListener('change', () => {
                    body.querySelectorAll('.dp-item[data-group="' + CSS.escape(el.dataset.group) + '"]').forEach(item => {
                        item.checked = el.checked;
                        if (el.checked) _discoveryPickerDraft.add(item.value);
                        else _discoveryPickerDraft.delete(item.value);
                    });
                    _discoveryPickerRefreshGroupStates();
                    _discoveryPickerUpdateCount();
                });
            });

            _discoveryPickerRefreshGroupStates();
            _discoveryPickerUpdateCount();
            if (countEl) countEl.title = 'Selection is kept when you close and reopen this page.';
        }

        function _discoveryPickerRefreshGroupStates() {
            const body = document.getElementById('discoveryPickerBody');
            if (!body) return;
            body.querySelectorAll('.dp-group').forEach(groupEl => {
                const items = Array.from(body.querySelectorAll('.dp-item[data-group="' + CSS.escape(groupEl.dataset.group) + '"]'));
                const checked = items.filter(i => i.checked).length;
                groupEl.checked = items.length > 0 && checked === items.length;
                groupEl.indeterminate = checked > 0 && checked < items.length;
            });
        }

        function _discoveryPickerUpdateCount() {
            const countEl = document.getElementById('discoveryPickerCount');
            if (!countEl) return;
            const n = _discoveryPickerDraft.size;
            countEl.textContent = n === 0 ?
                (_discoveryPickerMode === 'topics' ? 'None selected — the run will cover all Topic/Subtopics.' : 'None selected') :
                n + ' selected';
        }

        async function _discoveryOpenPicker(mode) {
            _discoveryPickerMode = mode;
            const title = document.getElementById('discoveryPickerTitle');
            const filterEl = document.getElementById('discoveryPickerFilter');
            if (filterEl) filterEl.value = '';

            if (mode === 'topics') {
                if (title) title.textContent = 'Select Topic/Subtopics';
                try {
                    await _discoveryLoadTopicCatalog();
                } catch (e) {
                    alert('Unable to load the Topic/Subtopic list: ' + (e && e.message ? e.message : String(e)));
                    return;
                }
                _discoveryPickerDraft = new Set(_discoverySelection.topics);
            } else {
                if (title) title.textContent = 'Select Jurisdictions';
                if (_discoveryJurisdictionCatalog().length === 0) {
                    alert('The jurisdiction list is still loading. Try again in a moment.');
                    return;
                }
                _discoveryPickerDraft = new Set(_discoverySelection.jurisdictions);
            }

            _discoveryPickerRender();
            $('#discoveryScopePickerModal').modal('show');
        }

        let _discoveryGapPresets = null;
        let _discoveryScopes = [];

        async function _discoveryLoadPresets(force = false) {
            const wrap = document.getElementById('discoveryPresetButtons');
            if (!wrap) return;
            if (_discoveryGapPresets && !force) return _discoveryRenderPresets();
            wrap.innerHTML = '<span class="text-muted"><i class="fa fa-spinner fa-spin"></i> loading…</span>';
            try {
                const data = await call('getSourceCoverageGaps', {
                    layer: document.getElementById('sourcesLayer')?.value === 'author' ? 'author' : 'system'
                });
                _discoveryGapPresets = data && data.presets ? data.presets : {};
                _discoveryRenderPresets();
            } catch (e) {
                wrap.innerHTML = '<span class="text-danger">Quick picks unavailable: ' +
                    escapeHtml(e && e.message ? e.message : String(e)) + '</span>';
            }
        }

        function _discoveryRenderPresets() {
            const wrap = document.getElementById('discoveryPresetButtons');
            if (!wrap || !_discoveryGapPresets) return;
            const keys = Object.keys(_discoveryGapPresets);
            if (!keys.length) {
                wrap.innerHTML = '<span class="text-muted">none available</span>';
                return;
            }
            wrap.innerHTML = keys.map(key => {
                const p = _discoveryGapPresets[key];
                const pairs = Number(p.pair_count || 0);
                const disabled = pairs === 0 ? ' disabled' : '';
                const title = pairs === 0 ? 'Nothing currently matches this.' :
                    'Selects ' + (p.jurisdictions || []).length + ' jurisdiction(s) and ' +
                    (p.topics || []).length + ' topic(s), covering ' + pairs + ' gap(s).';
                return '<button type="button" class="btn btn-sm btn-outline-info mr-1 mb-1"' + disabled +
                    ' title="' + escapeHtml(title) + '" onclick="return _discoveryApplyPreset(\'' + key + '\')">' +
                    escapeHtml(String(p.label || key)) + ' <span class="badge badge-light">' + pairs + '</span></button>';
            }).join('');
        }

        function _discoveryApplyPreset(key) {
            const preset = _discoveryGapPresets && _discoveryGapPresets[key];
            if (!preset) return false;
            _discoveryApplySelection(preset.jurisdictions || [], preset.topics || []);
            const status = document.getElementById('sourceDiscoveryStatus');
            if (status) {
                status.className = 'text-muted';
                status.textContent = 'Selected "' + String(preset.label || key) + '". A run covers every selected ' +
                    'jurisdiction against every selected topic, so it may include some pairs that already have a source.';
            }
            return false;
        }

        function _discoveryRenderScopeList() {
            const sel = document.getElementById('discoveryScopeSelect');
            if (!sel) return;
            const current = sel.value;
            sel.innerHTML = '<option value="">— none —</option>' + _discoveryScopes.map(s =>
                '<option value="' + escapeHtml(s.id) + '">' + escapeHtml(s.name) + '</option>').join('');
            if (current && _discoveryScopes.some(s => s.id === current)) sel.value = current;
            _discoveryRenderScopeMeta();
        }

        function _discoveryRenderScopeMeta() {
            const sel = document.getElementById('discoveryScopeSelect');
            const meta = document.getElementById('discoveryScopeMeta');
            if (!sel || !meta) return;
            const scope = _discoveryScopes.find(s => s.id === sel.value);
            meta.textContent = scope ?
                (scope.jurisdictions.length + ' jurisdictions, ' + scope.topics.length + ' topics · last saved ' +
                    (fmtDateText(scope.updated_at) || '—') + ' by ' + (scope.updated_by_label || 'unknown')) : '';
        }

        async function _discoveryLoadScopes() {
            try {
                const data = await call('listDiscoveryScopes');
                _discoveryScopes = Array.isArray(data.scopes) ? data.scopes : [];
                _discoveryRenderScopeList();
            } catch (_) {
                // Saved scopes are optional; the picker still works without them.
            }
        }

        function _discoveryWireScopeControls() {
            document.getElementById('btnSelectDiscoveryJurisdictions')
                ?.addEventListener('click', () => _discoveryOpenPicker('jurisdictions'));
            document.getElementById('btnSelectDiscoveryTopics')
                ?.addEventListener('click', () => _discoveryOpenPicker('topics'));
            document.getElementById('discoveryScopeSelect')
                ?.addEventListener('change', _discoveryRenderScopeMeta);
            document.getElementById('btnLoadDiscoveryScope')?.addEventListener('click', () => {
                const sel = document.getElementById('discoveryScopeSelect');
                const scope = _discoveryScopes.find(s => s.id === (sel && sel.value));
                if (!scope) return;
                _discoveryApplySelection(scope.jurisdictions || [], scope.topics || []);
            });
            document.getElementById('btnSaveDiscoveryScope')?.addEventListener('click', async () => {
                if (!_discoverySelection.jurisdictions.length && !_discoverySelection.topics.length) {
                    alert('Select something before saving a scope.');
                    return;
                }
                const sel = document.getElementById('discoveryScopeSelect');
                const existing = _discoveryScopes.find(s => s.id === (sel && sel.value));
                const name = prompt('Name for this saved scope:', existing ? existing.name : '');
                if (name === null || !name.trim()) return;
                // Reuse the id only when the name is unchanged, so renaming creates a new scope
                // instead of silently overwriting a colleague's saved selection.
                const reuseId = existing && existing.name === name.trim() ? existing.id : '';
                try {
                    const data = await call('saveDiscoveryScope', {
                        id: reuseId,
                        name: name.trim(),
                        jurisdictions: _discoverySelection.jurisdictions,
                        topics: _discoverySelection.topics,
                    });
                    _discoveryScopes = Array.isArray(data.scopes) ? data.scopes : _discoveryScopes;
                    _discoveryRenderScopeList();
                    if (sel && data.scope) sel.value = data.scope.id;
                    _discoveryRenderScopeMeta();
                } catch (e) {
                    alert('Unable to save the scope: ' + (e && e.message ? e.message : String(e)));
                }
            });
            document.getElementById('btnDeleteDiscoveryScope')?.addEventListener('click', async () => {
                const sel = document.getElementById('discoveryScopeSelect');
                const scope = _discoveryScopes.find(s => s.id === (sel && sel.value));
                if (!scope) return;
                if (!confirm('Delete the saved scope "' + scope.name + '"?\n\nOther admins share these saved scopes.')) return;
                try {
                    const data = await call('deleteDiscoveryScope', {
                        id: scope.id
                    });
                    _discoveryScopes = Array.isArray(data.scopes) ? data.scopes : [];
                    _discoveryRenderScopeList();
                } catch (e) {
                    alert('Unable to delete the scope: ' + (e && e.message ? e.message : String(e)));
                }
            });
            document.getElementById('discoveryPickerFilter')
                ?.addEventListener('input', _discoveryPickerRender);
            document.getElementById('discoveryPickerSelectAll')?.addEventListener('click', () => {
                document.querySelectorAll('#discoveryPickerBody .dp-item').forEach(el => {
                    el.checked = true;
                    _discoveryPickerDraft.add(el.value);
                });
                _discoveryPickerRefreshGroupStates();
                _discoveryPickerUpdateCount();
            });
            document.getElementById('discoveryPickerClearAll')?.addEventListener('click', () => {
                _discoveryPickerDraft.clear();
                _discoveryPickerRender();
            });
            document.getElementById('discoveryPickerApply')?.addEventListener('click', () => {
                const picked = Array.from(_discoveryPickerDraft).sort();
                if (_discoveryPickerMode === 'topics') {
                    _discoveryApplySelection(_discoverySelection.jurisdictions, picked);
                } else {
                    _discoveryApplySelection(picked, _discoverySelection.topics);
                }
                $('#discoveryScopePickerModal').modal('hide');
            });

            // Manual edits in the Advanced fields become the selection, so the two never diverge.
            ['sourceDiscoveryJurisdictions', 'sourceDiscoveryTopics'].forEach(id => {
                document.getElementById(id)?.addEventListener('change', () => {
                    _discoveryApplySelection(
                        _splitDiscoveryInput('sourceDiscoveryJurisdictions'),
                        _splitDiscoveryInput('sourceDiscoveryTopics')
                    );
                });
            });

            document.getElementById('btnEstateHealthStart')?.addEventListener('click', () => _runEstateSourceChecks());
            document.getElementById('btnEstateHealthPause')?.addEventListener('click', _pauseEstateHealthRun);
            document.getElementById('btnEstateHealthStop')?.addEventListener('click', _stopEstateHealthRun);
            ['estateCheckIntegrity', 'estateCheckLinks', 'estateCheckRelevance'].forEach(id => {
                document.getElementById(id)?.addEventListener('change', _estateHealthRenderEstimate);
            });
            _estateHealthRenderEstimate();
            _estateHealthShowResumeBanner();
        }

        const btnFindProposedSources = document.getElementById('btnFindProposedSources');
        if (btnFindProposedSources) {
            btnFindProposedSources.addEventListener('click', async () => {
                const jurisdictions = _discoverySelection.jurisdictions.slice();
                const topicKeys = _discoverySelection.topics.slice();
                const status = document.getElementById('sourceDiscoveryStatus');
                const resultWrap = document.getElementById('sourceDiscoveryResultWrap');
                const progressId = 'sd_' + Date.now().toString(36) + '_' + Math.random().toString(36).slice(2, 8);
                let progressTimer = null;
                if (!jurisdictions.length) {
                    if (status) {
                        status.className = 'text-danger';
                        status.textContent = 'Choose at least one jurisdiction before searching.';
                    }
                    return;
                }

                const recentDuplicate = await _sourceDiscoveryRecentDuplicateSearch(jurisdictions, topicKeys);
                if (recentDuplicate) {
                    const ago = fmtDateText(recentDuplicate.saved_at || '');
                    const reuse = confirm(
                        'These exact jurisdictions and topics were already searched ' + ago + '.\n\n' +
                        'Click OK to view those results instead (no new search).\n' +
                        'Click Cancel to search again anyway (this makes new AI requests).'
                    );
                    if (reuse) {
                        _toggleSourcesSetupSection(true);
                        _discoveryApplySelection(recentDuplicate.jurisdictions || [], recentDuplicate.topic_keys || []);
                        _renderSourceDiscoveryResults(recentDuplicate.data);
                        await _screenSourceDiscoveryDuplicates(recentDuplicate.jurisdictions || [], recentDuplicate.data.layer || 'system');
                        setTimeout(() => document.getElementById('sourceDiscoveryResultWrap')?.scrollIntoView({
                            behavior: 'smooth',
                            block: 'center'
                        }), 80);
                        return;
                    }
                }

                _sourceDiscoveryActiveProgressId = progressId;
                _sourceDiscoveryStopRequested = false;
                const originalHtml = btnFindProposedSources.innerHTML;
                btnFindProposedSources.disabled = true;
                if (status) {
                    status.className = 'text-info';
                    status.innerHTML = _sourceDiscoveryProgressHtml(null);
                }
                if (resultWrap) resultWrap.style.display = 'none';
                progressTimer = setInterval(async () => {
                    try {
                        const progressData = await call('getSourceDiscoveryProgress', {
                            progress_id: progressId
                        });
                        // Same in-flight-poll race as the confirm-acts status above: without
                        // this the last progress frame repaints over the finished result.
                        if (_sourceDiscoveryActiveProgressId !== progressId) return;
                        const progress = progressData && progressData.progress ? progressData.progress : {};
                        if (!status || !progress.topic_key) return;
                        status.className = 'text-info';
                        _sourceDiscoveryProgressPaint(status, progress);
                    } catch (_) {}
                }, 1200);

                try {
                    const data = await call('runAiSourceDiscovery', {
                        layer: document.getElementById('sourcesLayer')?.value === 'author' ? 'author' : 'system',
                        jurisdictions,
                        topic_keys: topicKeys,
                        progress_id: progressId,
                        force_research: !!document.getElementById('sourceDiscoveryForceResearch')?.checked,
                    });
                    _renderSourceDiscoveryResults(data);
                    // Awaited so a reload right after the search finishes cannot abort this
                    // save mid-flight; results must be durable before the run is reported done.
                    const resultsSaved = await _saveSourceDiscoveryResult(data, jurisdictions, topicKeys);
                    await _screenSourceDiscoveryDuplicates(jurisdictions, data.layer || 'system');
                    // Free and read-only, so newly saved sources never need a separate manual health check.
                    let healthNeedsLook = 0;
                    let healthChecked = 0;
                    for (const j of jurisdictions) {
                        const health = await _runSourceIntegrityCheck(j);
                        if (!health) continue;
                        healthChecked++;
                        healthNeedsLook += Number((health.counts || {}).blocking || 0) + Number((health.counts || {}).review || 0);
                    }
                    if (status) {
                        const wasCanceled = String(data.run_status || '') === 'canceled';
                        const truncated = Number(data.topics_truncated || 0);
                        let msg = wasCanceled ?
                            'Source search stopped after ' + Number(data.processed || 0) + ' of ' + Number(data.total_requested || 0) + ' searches. Sources found so far were saved.' :
                            'Source search complete.';
                        if (truncated > 0) {
                            msg += ' Note: ' + truncated + ' of ' + Number(data.topics_available || 0) +
                                ' Topic/Subtopics were not searched because of the per-run topic limit.';
                        }
                        if (healthChecked > 0) {
                            msg += healthNeedsLook > 0 ?
                                ' Saved sources were checked automatically: ' + healthNeedsLook + ' item(s) need a look. See "Check saved sources for problems" in the Sources tab.' :
                                ' Saved sources were checked automatically: no problems found.';
                        }
                        if (!resultsSaved) {
                            msg += ' Warning: these results could not be saved for later restore — reloading this page now will lose them.';
                        }
                        status.className = (!resultsSaved || wasCanceled || truncated > 0 || healthNeedsLook > 0) ? 'text-warning-readable' : 'text-success';
                        status.textContent = msg;
                    }
                    await loadReviewStatus();
                } catch (e) {
                    if (status) {
                        status.className = 'text-danger';
                        status.textContent = 'Source search failed: ' + (e.message || String(e));
                    }
                } finally {
                    if (progressTimer) clearInterval(progressTimer);
                    _sourceDiscoveryActiveProgressId = '';
                    _sourceDiscoveryStopRequested = false;
                    btnFindProposedSources.disabled = false;
                    btnFindProposedSources.innerHTML = originalHtml;
                    _discoveryLoadPresets(true); // Coverage changed, so the gap counts are now stale.
                    _discoveryRefreshPreview();
                }
            });
        }

        const btnRestoreSourceDiscoveryResult = document.getElementById('btnRestoreSourceDiscoveryResult');
        if (btnRestoreSourceDiscoveryResult) {
            btnRestoreSourceDiscoveryResult.addEventListener('click', _restoreSourceDiscoveryResult);
        }
        _syncSourceDiscoveryRestoreButton();

        document.getElementById('btnPreviewSourceBootstrap').addEventListener('click', async () => {
            const btn = document.getElementById('btnPreviewSourceBootstrap');
            const applyBtn = document.getElementById('btnApplySourceBootstrap');
            const status = document.getElementById('srcBootstrapStatus');
            const payload = _sourceBootstrapScopePayload();
            const originalHtml = btn.innerHTML;

            btn.disabled = true;
            btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Previewing…';
            if (status) status.textContent = 'Preparing preview…';
            if (applyBtn) applyBtn.disabled = true;
            _srcBootstrapLastPreview = null;

            try {
                const data = await call('previewSourceLibraryBootstrap', payload);
                _srcBootstrapLastPreview = {
                    payload,
                    summary: data.summary || {},
                    stats: data.stats || {},
                    jurisdiction_summaries: data.jurisdiction_summaries || [],
                };
                _renderSourceBootstrapSummary(data, false);
                const summary = data.summary || {};
                const proposedChanges = Number(summary.would_add_sources || 0) + Number(summary.would_merge_sources || 0);
                if (status) status.textContent = proposedChanges > 0 ? 'Preview ready. Review the proposed updates below.' : 'No source updates are ready to apply for this selection.';
                if (applyBtn) applyBtn.disabled = proposedChanges === 0;
            } catch (e) {
                if (status) status.textContent = 'Preview failed: ' + (e.message || String(e));
                const wrap = document.getElementById('srcBootstrapResultWrap');
                if (wrap) {
                    wrap.innerHTML = '<strong style="color:#dc3545">Preview failed:</strong> ' + escapeHtml(e.message || String(e));
                    wrap.style.display = 'block';
                    wrap.className = 'text-danger';
                }
            } finally {
                btn.disabled = false;
                btn.innerHTML = originalHtml;
            }
        });

        document.getElementById('btnApplySourceBootstrap').addEventListener('click', async () => {
            const btn = document.getElementById('btnApplySourceBootstrap');
            const status = document.getElementById('srcBootstrapStatus');
            if (!_srcBootstrapLastPreview || !_srcBootstrapLastPreview.payload) {
                alert('Run Preview Changes first.');
                return;
            }

            const payload = Object.assign({}, _srcBootstrapLastPreview.payload, {
                dry_run: false,
            });

            const summary = _srcBootstrapLastPreview.summary || {};
            if (!confirm('Apply these source updates now?\n\nPlanned new sources: ' + Number(summary.would_add_sources || 0) +
                    '\nPlanned source updates: ' + Number(summary.would_merge_sources || 0) +
                    '\nLayer: ' + payload.layer + '\nScope: ' + payload.scope_mode)) {
                return;
            }

            const originalHtml = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Applying…';
            if (status) status.textContent = 'Saving source updates…';

            try {
                const data = await call('applySourceLibraryBootstrap', payload);
                _renderSourceBootstrapSummary(data, true);
                if (status) status.textContent = 'Changes applied.';
                await loadReviewStatus();
            } catch (e) {
                if (status) status.textContent = 'Apply failed: ' + (e.message || String(e));
                const wrap = document.getElementById('srcBootstrapResultWrap');
                if (wrap) {
                    wrap.innerHTML = '<strong style="color:#dc3545">Apply failed:</strong> ' + escapeHtml(e.message || String(e));
                    wrap.style.display = 'block';
                    wrap.className = 'text-danger';
                }
            } finally {
                btn.disabled = false;
                btn.innerHTML = originalHtml;
            }
        });

        // -- DEPENDENCY INDEX -----------------------------------------------------
        let depsLoaded = false;
        let _depsData = null;
        let _depsLastLoadedAt = 0;
        let _depsLoadInFlight = false;

        function _depsTimedCall(force, timeoutMs = 12000) {
            const depsJurisdiction = (_ecState && _ecState.jurisdiction) ? _ecState.jurisdiction : (_previewJurisdiction || '');
            return Promise.race([
                call('getDependencyIndex', {
                    force: force ? 1 : 0,
                    jurisdiction: depsJurisdiction,
                }),
                new Promise((_, reject) => {
                    setTimeout(() => reject(new Error('Dependency index request timed out.')), timeoutMs);
                })
            ]);
        }

        function _getFilteredDepsData() {
            const filter = (document.getElementById('depsDocFilter').value || '').trim().toLowerCase();
            const docs = (_depsData && _depsData.documents ? _depsData.documents : []).filter(d => {
                if (!filter) return true;
                const topics = (d.topics || []).join(' ');
                const refs = (d.references || []).map(r => (r.topic_key || '') + ' L' + String(r.line || '')).join(' ');
                const hay = ((d.document_id || '') + ' ' + (d.path || '') + ' ' + topics + ' ' + refs).toLowerCase();
                return hay.includes(filter);
            });

            const resources = (_depsData && _depsData.resources ? _depsData.resources : []).filter(r => {
                if (!filter) return true;
                const docs = (r.documents || []).map(d => (d.document_id || '') + ' ' + (d.path || '') + ' L' + (d.lines || []).join('|')).join(' ');
                const hay = ((r.topic_key || '') + ' ' + docs).toLowerCase();
                return hay.includes(filter);
            });
            return {
                filter,
                docs,
                resources,
            };
        }

        function _sortedUniquePositiveLines(values) {
            const out = [];
            const seen = new Set();
            (Array.isArray(values) ? values : []).forEach(v => {
                const n = Number(v || 0);
                if (!Number.isFinite(n) || n <= 0) return;
                if (seen.has(n)) return;
                seen.add(n);
                out.push(n);
            });
            out.sort((a, b) => a - b);
            return out;
        }

        function _normalizeDependencyResources(resources) {
            const list = Array.isArray(resources) ? resources : [];
            return list.map(resource => {
                const docs = Array.isArray(resource?.documents) ? resource.documents : [];
                const byDoc = new Map();

                docs.forEach(doc => {
                    const scope = String(doc?.scope || 'author');
                    const path = String(doc?.path || doc?.document_id || '').trim();
                    const documentId = String(doc?.document_id || path || '').trim();
                    const key = [scope, path, documentId].join('|');

                    if (!byDoc.has(key)) {
                        byDoc.set(key, {
                            scope,
                            path,
                            document_id: documentId,
                            linesSet: new Set(),
                            referencesMap: new Map(),
                            refs: 0,
                        });
                    }

                    const entry = byDoc.get(key);
                    _sortedUniquePositiveLines(doc?.lines || []).forEach(line => entry.linesSet.add(line));

                    const refs = Array.isArray(doc?.references) ? doc.references : [];
                    refs.forEach(ref => {
                        const line = Number(ref?.line || 0);
                        if (!Number.isFinite(line) || line <= 0) return;
                        entry.linesSet.add(line);
                        const refKey = [
                            String(ref?.topic_key || ''),
                            String(ref?.kind || ''),
                            line,
                            String(ref?.resolved_jurisdiction || ''),
                        ].join('|');
                        if (!entry.referencesMap.has(refKey)) {
                            entry.referencesMap.set(refKey, {
                                topic_key: String(ref?.topic_key || ''),
                                kind: String(ref?.kind || ''),
                                line,
                                resolved_jurisdiction: String(ref?.resolved_jurisdiction || ''),
                            });
                        }
                    });

                    entry.refs = Math.max(entry.refs, Number(doc?.refs || 0));
                });

                const mergedDocs = Array.from(byDoc.values()).map(entry => {
                    const lines = Array.from(entry.linesSet).sort((a, b) => a - b);
                    const references = Array.from(entry.referencesMap.values()).sort((a, b) => {
                        const lineDiff = Number(a?.line || 0) - Number(b?.line || 0);
                        if (lineDiff !== 0) return lineDiff;
                        return String(a?.topic_key || '').localeCompare(String(b?.topic_key || ''));
                    });
                    return {
                        scope: entry.scope,
                        path: entry.path,
                        document_id: entry.document_id,
                        lines,
                        references,
                        refs: entry.refs,
                    };
                });

                const normalized = {
                    ...(resource || {}),
                    documents: mergedDocs,
                };

                normalized.docs_count = mergedDocs.length;
                normalized.ref_count = mergedDocs.reduce((sum, doc) => sum + ((doc?.lines || []).length), 0);
                normalized.refs = mergedDocs.reduce((sum, doc) => sum + Number(doc?.refs || 0), 0);

                return normalized;
            });
        }

        function _normalizeDependencyIndexData(data) {
            if (!data || typeof data !== 'object') return data;
            return {
                ...data,
                resources: _normalizeDependencyResources(data.resources || []),
            };
        }

        function _csvEscape(v) {
            const s = String(v == null ? '' : v);
            if (/[",\n]/.test(s)) return '"' + s.replace(/"/g, '""') + '"';
            return s;
        }

        function _downloadCsv(filename, headers, rows) {
            const lines = [headers.map(_csvEscape).join(',')];
            for (const row of rows) {
                lines.push(row.map(_csvEscape).join(','));
            }
            const blob = new Blob([lines.join('\n')], {
                type: 'text/csv;charset=utf-8;'
            });
            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = filename;
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            URL.revokeObjectURL(url);
        }

        function _joinPath(root, rel) {
            const r = String(root || '').replace(/\/+$/, '');
            const p = String(rel || '').replace(/^\/+/, '');
            return r + '/' + p;
        }

        function _depRefKey(scope, relPath, line, topicKey) {
            return btoa(encodeURIComponent([scope || 'author', relPath || '', line || 1, topicKey || ''].join('|'))).replace(/[^a-zA-Z0-9]/g, '_');
        }

        function _setActiveDependencyLink(depKey) {
            document.querySelectorAll('.dep-link-active').forEach(el => el.classList.remove('dep-link-active'));
            document.querySelectorAll('.dep-entry-active').forEach(el => el.classList.remove('dep-entry-active'));
            const nextKey = String(depKey || '').trim();
            _activeDependencyLinkKey = nextKey;
            if (!nextKey) return;
            document.querySelectorAll('a[data-dep-key="' + nextKey + '"]').forEach(el => el.classList.add('dep-link-active'));
            document.querySelectorAll('[data-dep-row-key="' + nextKey + '"]').forEach(el => el.classList.add('dep-entry-active'));
        }

        function _dependencyLineLink(scope, relPath, line, topicKey = '', label = '', sourceTab = 'deps', jurisdictionKey = '') {
            if (!relPath || !line) return '';
            const text = label || ('L' + line);
            const escScope = encodeURIComponent(String(scope || 'author'));
            const escPath = encodeURIComponent(String(relPath || ''));
            const escTopic = encodeURIComponent(String(topicKey || ''));
            const escSourceTab = encodeURIComponent(String(sourceTab || 'deps'));
            const escJurisdiction = encodeURIComponent(String(jurisdictionKey || ''));
            const lineNum = parseInt(line, 10) || 1;
            const depKey = _depRefKey(scope || 'author', relPath, lineNum, topicKey || '');
            const linkId = _depLinkId(scope || 'author', relPath, lineNum, topicKey || '', sourceTab || 'deps');
            const escDepKey = encodeURIComponent(depKey);
            const jKey = String(jurisdictionKey || '').toLowerCase().trim();
            const levelClass = (jKey.endsWith('/default') && jKey !== 'global/default') ? 'dep-link-us-default' : (jKey === 'global/default' ? 'dep-link-global-default' : 'dep-link-specific');
            const activeClass = (_activeDependencyLinkKey && _activeDependencyLinkKey === depKey) ? ' dep-link-active' : '';
            return '<a id="' + linkId + '" data-dep-key="' + depKey + '" class="' + levelClass + activeClass + '" href="#" onclick="return openReferencePreviewFromLink(\'' + escScope + '\',\'' + escPath + '\',' + lineNum + ',\'' + escTopic + '\',\'' + escSourceTab + '\',\'' + escJurisdiction + '\',\'' + escDepKey + '\');">' + escapeHtml(text) + '</a>';
        }

        // Generate a stable DOM id for a dependency link so we can return to it.
        function _depLinkId(scope, relPath, line, topicKey, sourceTag = '') {
            const base = _depRefKey(scope, relPath, line, topicKey);
            const suffix = String(sourceTag || '').replace(/[^a-zA-Z0-9_-]/g, '_');
            return 'deplink_' + base + (suffix ? '_' + suffix : '');
        }

        function _previewLevelDefs(baseJKey) {
            const preferredBase = String(baseJKey || '').trim().toLowerCase();
            const fallbackBase = String(_ecState.jurisdiction || _previewJurisdiction || '').trim().toLowerCase();
            let keyText = preferredBase;
            // If caller passed only a fallback-resolved key (often global/default),
            // preserve the operator's working jurisdiction for Local/Nation cards.
            if (!keyText || keyText === 'global/default') {
                if (fallbackBase && fallbackBase !== 'global/default') {
                    keyText = fallbackBase;
                }
            }
            if (!keyText) keyText = 'us/default';

            const parts = keyText.split('/');
            const country = parts[0] || 'us';
            const region = parts[1] || 'default';
            const nationKey = (country === 'global') ? 'us/default' : (region === 'default' ? keyText : (country + '/default'));
            return [{
                    id: 'local',
                    key: keyText,
                    title: 'Local',
                    cardClass: 'local',
                },
                {
                    id: 'us_default',
                    key: nationKey,
                    title: 'Nation',
                    cardClass: 'us-default',
                },
                {
                    id: 'global_default',
                    key: 'global/default',
                    title: 'Global',
                    cardClass: 'global-default',
                },
            ].filter(item => !!item.key);
        }

        async function _previewLevelExists(topicKey, levelKey) {
            const cacheKey = `${levelKey}|${topicKey}`;
            if (_previewLevelExistsCache.has(cacheKey)) {
                const cached = _previewLevelExistsCache.get(cacheKey);
                const validUntil = Number(cached?.expiresAt || 0);
                if (validUntil > Date.now()) {
                    return !!cached.value;
                }
                _previewLevelExistsCache.delete(cacheKey);
            }

            try {
                const result = await call('listContent', {
                    jurisdiction: levelKey,
                    exact: 1,
                });
                const exists = Array.isArray(result?.items) && result.items.some(item => String(item.topic_key || '') === String(topicKey || '') && !!item.found);
                _previewLevelExistsCache.set(cacheKey, {
                    value: exists,
                    expiresAt: Date.now() + PREVIEW_LEVEL_EXISTS_TTL_MS,
                });
                return exists;
            } catch (e) {
                _previewLevelExistsCache.set(cacheKey, {
                    value: false,
                    expiresAt: Date.now() + PREVIEW_LEVEL_EXISTS_TTL_MS,
                });
                return false;
            }
        }

        async function showReferencePreviewLevel(levelKey) {
            const ap = _activeReferencePreview;
            if (!ap || !ap.path) return false;
            await openReferencePreview(
                ap.scope || 'author',
                ap.path || '',
                parseInt(ap.line || 1, 10) || 1,
                ap.topic_key || '',
                ap.source_tab || 'deps',
                levelKey || '',
                ap.base_jurisdiction || ap.jurisdiction || _previewJurisdiction || ''
            );
            return false;
        }

        function _previewTopicSequenceForTemplate(relPath, preferredScope = '') {
            const targetPath = _ecNormalizeTemplatePath(relPath || '');
            if (!targetPath || !_depsData || !Array.isArray(_depsData.docs)) return [];

            const wantedScope = String(preferredScope || '').trim();
            const docs = (wantedScope && _depsData.docs.some(doc => String(doc?.scope || 'author') === wantedScope)) ?
                _depsData.docs.filter(doc => String(doc?.scope || 'author') === wantedScope) :
                _depsData.docs;

            const byTopic = new Map();
            for (const doc of docs) {
                const docPath = _ecNormalizeTemplatePath(doc?.path || doc?.document_id || '');
                if (docPath !== targetPath) continue;
                const refs = Array.isArray(doc?.references) ? doc.references : [];
                for (const ref of refs) {
                    const tk = String(ref?.topic_key || '').trim();
                    const ln = Number(ref?.line || 0);
                    if (!tk || !Number.isFinite(ln) || ln <= 0) continue;
                    if (!byTopic.has(tk) || ln < byTopic.get(tk)) byTopic.set(tk, ln);
                }
            }

            return Array.from(byTopic.entries())
                .map(([topic_key, line]) => ({
                    topic_key,
                    line
                }))
                .sort((a, b) => (a.line - b.line) || String(a.topic_key || '').localeCompare(String(b.topic_key || '')));
        }

        function _previewTopicSequenceForEditContent(relPath, preferredScope = '') {
            const targetPath = _ecNormalizeTemplatePath(relPath || '');
            if (!targetPath) return [];

            const wantedScope = String(preferredScope || '').trim();

            const rows = _ecSortRowsForDisplay(_ecFilteredRows());
            const sequence = [];
            for (const row of rows) {
                const dep = _ecDependencyForTopic(row.topic_key);
                const depDocs = dep && Array.isArray(dep.documents) ? dep.documents : [];
                const docs = (wantedScope && depDocs.some(doc => String(doc?.scope || 'author') === wantedScope)) ?
                    depDocs.filter(doc => String(doc?.scope || 'author') === wantedScope) :
                    depDocs;
                let bestLine = null;

                for (const doc of docs) {
                    const docPath = _ecNormalizeTemplatePath(doc?.path || doc?.document_id || '');
                    if (docPath !== targetPath) continue;
                    const lines = Array.isArray(doc?.lines) ? doc.lines : [];
                    for (const line of lines) {
                        const numericLine = Number(line || 0);
                        if (!Number.isFinite(numericLine) || numericLine <= 0) continue;
                        bestLine = bestLine === null ? numericLine : Math.min(bestLine, numericLine);
                    }
                }

                if (bestLine !== null) {
                    sequence.push({
                        topic_key: String(row.topic_key || ''),
                        line: bestLine,
                    });
                }
            }

            return sequence;
        }

        function _previewTopicSequenceFromLines(lines) {
            const byTopic = new Map();
            const rows = Array.isArray(lines) ? lines : [];
            for (const row of rows) {
                const refs = _parseLegalRefsInLine(String(row?.text || ''), '');
                for (const ref of refs) {
                    const tk = String(ref?.topic_key || '').trim();
                    const ln = Number(row?.line || 0);
                    if (!tk || !Number.isFinite(ln) || ln <= 0) continue;
                    if (!byTopic.has(tk) || ln < byTopic.get(tk)) byTopic.set(tk, ln);
                }
            }
            return Array.from(byTopic.entries())
                .map(([topic_key, line]) => ({
                    topic_key,
                    line
                }))
                .sort((a, b) => (a.line - b.line) || String(a.topic_key || '').localeCompare(String(b.topic_key || '')));
        }

        async function _getFreshDependencyIndexForPreview(jKey = '', force = false) {
            try {
                const data = await call('getDependencyIndex', {
                    jurisdiction: jKey || _previewJurisdiction || '',
                    force: force ? 1 : 0,
                });
                const normalized = _normalizeDependencyIndexData(data);
                if (normalized && Array.isArray(normalized.docs)) {
                    _depsData = normalized;
                }
                return normalized;
            } catch (e) {
                return null;
            }
        }

        function _findTemplateTopicLineInDeps(depData, relPath, topicKey, preferredLine = 0, preferredScope = '') {
            const docs = depData && Array.isArray(depData.docs) ? depData.docs : [];
            const targetPath = _ecNormalizeTemplatePath(relPath || '');
            const desiredTopic = String(topicKey || '').trim();
            const preferred = Number(preferredLine || 0);
            const wantedScope = String(preferredScope || '').trim();
            if (!targetPath || !desiredTopic) return null;

            let bestLine = null;
            let bestDist = Number.MAX_SAFE_INTEGER;

            const candidateDocs = (wantedScope && docs.some(doc => String(doc?.scope || 'author') === wantedScope)) ?
                docs.filter(doc => String(doc?.scope || 'author') === wantedScope) :
                docs;

            for (const doc of candidateDocs) {
                const docPath = _ecNormalizeTemplatePath(doc?.path || doc?.document_id || '');
                if (docPath !== targetPath) continue;
                const refs = Array.isArray(doc?.references) ? doc.references : [];
                for (const ref of refs) {
                    if (String(ref?.topic_key || '') !== desiredTopic) continue;
                    const ln = Number(ref?.line || 0);
                    if (!Number.isFinite(ln) || ln <= 0) continue;
                    const dist = preferred > 0 ? Math.abs(ln - preferred) : ln;
                    if (dist < bestDist) {
                        bestDist = dist;
                        bestLine = ln;
                    }
                }
            }

            return bestLine;
        }

        function _previewTargetHasTopicRef(row, topicKey) {
            if (!row) return false;
            const desiredTopic = String(topicKey || '').trim();
            if (!desiredTopic) return true;

            const resolvedRefs = Array.isArray(row.resolved_refs) ? row.resolved_refs : [];
            if (resolvedRefs.some(ref => String(ref?.topic_key || '') === desiredTopic)) return true;

            const parsed = _parseLegalRefsInLine(String(row.text || ''), desiredTopic);
            return parsed.length > 0;
        }

        function _findTopicLineInPreviewLines(lines, topicKey, preferredLine = 0) {
            const desiredTopic = String(topicKey || '').trim();
            const rows = Array.isArray(lines) ? lines : [];
            const preferred = Number(preferredLine || 0);
            if (!desiredTopic || !rows.length) return null;

            let bestLine = null;
            let bestDist = Number.MAX_SAFE_INTEGER;

            const checkRow = row => {
                const lineNo = Number(row?.line || 0);
                if (!Number.isFinite(lineNo) || lineNo <= 0) return;

                const resolvedRefs = Array.isArray(row?.resolved_refs) ? row.resolved_refs : [];
                const hasResolved = resolvedRefs.some(ref => String(ref?.topic_key || '') === desiredTopic);
                const hasParsed = !hasResolved && _parseLegalRefsInLine(String(row?.text || ''), desiredTopic).length > 0;
                if (!hasResolved && !hasParsed) return;

                const dist = preferred > 0 ? Math.abs(lineNo - preferred) : lineNo;
                if (dist < bestDist) {
                    bestDist = dist;
                    bestLine = lineNo;
                }
            };

            rows.forEach(checkRow);
            return bestLine;
        }

        async function previewNavigateTopic(offset) {
            const ap = _activeReferencePreview;
            if (!ap || !Array.isArray(ap.topic_sequence) || !ap.topic_sequence.length) return false;
            const cur = Number(ap.topic_index || 0);
            const next = cur + Number(offset || 0);
            if (next < 0 || next >= ap.topic_sequence.length) return false;
            const item = ap.topic_sequence[next];
            if (!item) return false;

            await openReferencePreview(
                ap.scope || 'author',
                ap.path || '',
                parseInt(item.line || ap.line || 1, 10) || 1,
                item.topic_key || '',
                ap.source_tab || 'deps',
                ap.jurisdiction || '',
                ap.base_jurisdiction || ap.jurisdiction || _previewJurisdiction || ''
            );
            return false;
        }

        async function openSourceReviewForPreviewLevel(levelKey) {
            const ap = _activeReferencePreview;
            const ref = _findActivePreviewRef();
            const topicKey = String((ref && ref.topic_key) || ap?.topic_key || '').trim();
            const jKey = String(levelKey || ap?.jurisdiction || '').trim().toLowerCase();

            if (!ap || !jKey) {
                alert('No preview context is currently active.');
                return false;
            }
            if (!topicKey) {
                alert('Unable to determine Topic/Subtopic for this preview line.');
                return false;
            }

            _srcDetailJurisdiction = '';
            showSourcesDetailPane();

            const layerSel = document.getElementById('sourcesLayer');
            if (layerSel) {
                const desiredLayer = _ecCurrentLayer();
                if (desiredLayer && layerSel.value !== desiredLayer) {
                    layerSel.value = desiredLayer;
                }
            }

            const filterInput = document.getElementById('sourcesFilter');
            if (filterInput) {
                filterInput.value = jKey;
            }
            renderSourcesAccordion();

            _srcAccordionState[jKey] = _srcAccordionState[jKey] || {};
            _srcAccordionState[jKey].open = true;

            await _loadJurisdictionSources(jKey);
            await _loadCheckResults(jKey, true);

            const state = _srcAccordionState[jKey] || {};
            const records = Array.isArray(state.checkRun?.records) ? state.checkRun.records : [];
            const topicRecords = records.filter(r => String(r?.entity?.topic_key || '') === topicKey);

            if (!topicRecords.length) {
                _toggleCheckPanel(jKey, true);
                alert('No review records found for topic "' + topicKey + '" at ' + jKey + '. Run source verification first, then review results.');
                return false;
            }

            const preferred = topicRecords.find(r => String(r?.decision || '') === 'deferred') || topicRecords[0];
            const sourceIndex = Number.isInteger(preferred?.source_index) ? preferred.source_index : null;
            if (sourceIndex !== null) {
                _showSourceResults(jKey, sourceIndex, true);
            } else {
                _toggleCheckPanel(jKey, true);
            }

            _pendingPreviewReturnAfterSourceReview = {
                scope: ap.scope || 'author',
                path: ap.path || '',
                line: parseInt(ap.line || 1, 10) || 1,
                topic_key: ap.topic_key || topicKey,
                source_tab: ap.source_tab || 'deps',
                jurisdiction: jKey,
                base_jurisdiction: ap.base_jurisdiction || ap.jurisdiction || '',
            };

            // Close preview pane first so Bootstrap review modal is not
            // visually blocked behind the custom preview overlay/pane.
            closeReferencePreview();
            _openCheckReview(jKey, String(preferred.record_id || ''));
            return false;
        }

        async function editReferencePreviewLevel(levelKey) {
            const ap = _activeReferencePreview;
            const ref = _findActivePreviewRef();
            if (!ap) {
                alert('No reference preview is currently active.');
                return false;
            }

            const topicKey = String((ref && ref.topic_key) || ap.topic_key || '').trim();
            if (!topicKey) {
                alert('Unable to determine Topic/Subtopic for this reference.');
                return false;
            }

            const editTabLink = document.querySelector('#lpTabs a[href="#tab-edit-content"]');
            if (editTabLink) {
                $(editTabLink).tab('show');
            }

            ecInitTab();
            if (!_ecState.jurisdiction) {
                await ecLoadJurisdictions();
            }

            const selectedPreviewJurisdiction = String(levelKey || ap.jurisdiction || '').trim().toLowerCase();

            _ecState.returnToPreviewOnCancel = {
                scope: ap.scope || 'author',
                path: ap.path || '',
                line: parseInt(ap.line || 1, 10) || 1,
                topic_key: ap.topic_key || topicKey,
                source_tab: ap.source_tab || 'deps',
                jurisdiction: selectedPreviewJurisdiction,
                base_jurisdiction: ap.base_jurisdiction || ap.jurisdiction || '',
            };

            await _ecOpenCell(topicKey, levelKey || _ecState.jurisdiction || _previewJurisdiction || '');
            return false;
        }

        function closeReferencePreview() {
            const pane = document.getElementById('refPreviewPane');
            const overlay = document.getElementById('refPreviewOverlay');
            pane.classList.remove('show');
            overlay.classList.remove('show');
            pane.setAttribute('aria-hidden', 'true');
            _syncPreviewEditButton();
        }

        function _parseLegalRefsInLine(text, topicKeyFilter = '') {
            const refs = [];
            const line = String(text || '');
            const regex = /\{adaptiveTopic\("([^"]+)"\)\}/g;
            let m;
            while ((m = regex.exec(line)) !== null) {
                const topicKey = String(m[1] || '');
                if (topicKeyFilter && topicKey !== topicKeyFilter) continue;
                refs.push({
                    kind: 'snippet',
                    topic_key: topicKey,
                    expression: String(m[0] || ''),
                });
            }
            return refs;
        }

        function _findActivePreviewRef() {
            const ap = _activeReferencePreview;
            if (!ap || !Array.isArray(ap.lines)) return null;
            const topicFilter = String(ap.topic_key || '');

            // Prefer the exact resolved reference captured for the clicked target line.
            if (ap.selected_ref && (!topicFilter || String(ap.selected_ref.topic_key || '') === topicFilter)) {
                return ap.selected_ref;
            }

            // Prefer backend-resolved metadata so Edit can target the actual
            // source tier/jurisdiction that provided preview content.
            const pickResolved = row => {
                if (!row || !Array.isArray(row.resolved_refs)) return null;
                const items = row.resolved_refs.filter(r => {
                    if (!r) return false;
                    if (topicFilter && String(r.topic_key || '') !== topicFilter) return false;
                    return true;
                });
                if (!items.length) return null;
                return items[0];
            };

            const targetLine = ap.lines.find(r => Number(r.line) === Number(ap.line));
            if (targetLine) {
                const resolvedRef = pickResolved(targetLine);
                if (resolvedRef) return resolvedRef;
                const refs = _parseLegalRefsInLine(targetLine.text || '', topicFilter);
                if (refs.length) return refs[0];
            }

            for (const row of ap.lines) {
                const resolvedRef = pickResolved(row);
                if (resolvedRef) return resolvedRef;
                const refs = _parseLegalRefsInLine(row.text || '', topicFilter);
                if (refs.length) return refs[0];
            }

            return null;
        }

        function _syncPreviewEditButton() {
            const btn = document.getElementById('btnRefEditLegal');
            if (!btn) return;
            const ref = _findActivePreviewRef();
            if (!ref) {
                btn.disabled = true;
                btn.textContent = 'Edit';
                btn.title = 'No insert expression found in current preview selection.';
                return;
            }
            btn.disabled = false;
            btn.textContent = 'Edit Adaptive Topic';
            const kindLabel = 'Adaptive Topic';
            btn.title = 'Open ' + kindLabel + ' editor for ' + ref.topic_key;
        }

        async function openReferenceEditFromPreview() {
            const ap = _activeReferencePreview;
            const ref = _findActivePreviewRef();
            if (!ap || !ref) {
                alert('No editable legal reference was found in the current preview context.');
                return;
            }

            const topicKey = String(ref.topic_key || '').trim();
            if (!topicKey) {
                alert('Unable to determine Topic/Subtopic for this reference.');
                return;
            }

            const editTabLink = document.querySelector('#lpTabs a[href="#tab-edit-content"]');
            if (editTabLink) {
                $(editTabLink).tab('show');
            }

            ecInitTab();
            if (!_ecState.jurisdiction) {
                await ecLoadJurisdictions();
            }
            if (!_ecState.jurisdiction) {
                alert('No jurisdiction is selected for Edit Content.');
                return;
            }

            _ecState.returnToPreviewOnCancel = {
                scope: ap.scope || 'author',
                path: ap.path || '',
                line: parseInt(ap.line || 1, 10) || 1,
                topic_key: ap.topic_key || topicKey,
                source_tab: ap.source_tab || 'deps',
                jurisdiction: String(ap.jurisdiction || '').trim().toLowerCase(),
            };

            const resolvedJKey = String(ref.resolved_jurisdiction || '').trim();
            const preferredJKey = _ecState.jurisdiction || _previewJurisdiction || '';
            const targetJKey = preferredJKey || resolvedJKey;

            await _ecOpenCell(topicKey, targetJKey);
        }

        function openReferencePreviewFromLink(scopeEnc, pathEnc, line, topicEnc, sourceTabEnc, jurisdictionEnc = '', depKeyEnc = '') {
            const scope = decodeURIComponent(scopeEnc || 'author');
            const relPath = decodeURIComponent(pathEnc || '');
            const topicKey = decodeURIComponent(topicEnc || '');
            const sourceTab = decodeURIComponent(sourceTabEnc || 'deps');
            const jurisdiction = decodeURIComponent(jurisdictionEnc || '');
            const depKey = decodeURIComponent(depKeyEnc || '');
            const baseJurisdiction = String(_ecState.jurisdiction || _previewJurisdiction || '').trim().toLowerCase();
            _setActiveDependencyLink(depKey);
            openReferencePreview(scope, relPath, line, topicKey, sourceTab, jurisdiction, baseJurisdiction);
            return false;
        }

        async function openReferencePreview(scope, relPath, line, topicKey = '', sourceTab = 'deps', jurisdiction = '', baseJurisdiction = '', allowRelocate = true, anchorStatusHint = '') {
            const pane = document.getElementById('refPreviewPane');
            const overlay = document.getElementById('refPreviewOverlay');
            const body = document.getElementById('refPreviewBody');
            const meta = document.getElementById('refPreviewMeta');

            // Always recompute level availability from fresh server checks when
            // opening preview to avoid stale Local/Nation/Global "Show" state.
            _previewLevelExistsCache.clear();

            body.innerHTML = '<div class="lp-loading px-3"><i class="fa fa-spinner fa-spin lp-loading-spinner"></i>Loading reference preview…</div>';
            pane.classList.add('show');
            overlay.classList.add('show');
            pane.setAttribute('aria-hidden', 'false');

            try {
                const data = await call('getTemplateReferencePreview', {
                    scope,
                    path: relPath,
                    line,
                    topic_key: topicKey,
                    radius: 12,
                    jurisdiction: jurisdiction || _previewJurisdiction || '',
                });

                const effectiveJurisdiction = String(data.jurisdiction || jurisdiction || '').trim();

                _activeReferencePreview = {
                    scope,
                    path: relPath,
                    line: data.line || line,
                    topic_key: topicKey || data.topic_key || '',
                    source_tab: sourceTab || 'deps',
                    jurisdiction: effectiveJurisdiction,
                    base_jurisdiction: String(baseJurisdiction || jurisdiction || _previewJurisdiction || _ecState.jurisdiction || effectiveJurisdiction || '').trim().toLowerCase(),
                    selected_ref: null,
                    anchor_status: 'valid',
                    lines: Array.isArray(data.lines) ? data.lines : [],
                };

                // Keep parent-table row highlighting synchronized even when
                // preview navigation occurs entirely inside this dialog.
                const previewDepKey = _depRefKey(
                    _activeReferencePreview.scope || 'author',
                    _activeReferencePreview.path || '',
                    parseInt(_activeReferencePreview.line || line || 1, 10) || 1,
                    _activeReferencePreview.topic_key || ''
                );
                _setActiveDependencyLink(previewDepKey);

                const targetRow = _activeReferencePreview.lines.find(r => Number(r.line) === Number(_activeReferencePreview.line));
                if (targetRow && Array.isArray(targetRow.resolved_refs) && targetRow.resolved_refs.length) {
                    const selected = targetRow.resolved_refs.find(r => !topicKey || String(r.topic_key || '') === String(topicKey)) || targetRow.resolved_refs[0];
                    if (selected) {
                        _activeReferencePreview.selected_ref = selected;
                    }
                }

                const expectedTopic = String(topicKey || data.topic_key || '').trim();
                const targetHasExpectedRef = _previewTargetHasTopicRef(targetRow, expectedTopic);
                if (expectedTopic && !targetHasExpectedRef && allowRelocate) {
                    // First, relocate using current preview payload so template edits
                    // are reflected immediately without waiting on dependency refresh.
                    const payloadRelocatedLine = _findTopicLineInPreviewLines(
                        data.lines,
                        expectedTopic,
                        Number(data.line || line || 0)
                    );
                    if (payloadRelocatedLine && Number(payloadRelocatedLine) !== Number(data.line || line || 0)) {
                        return await openReferencePreview(
                            scope,
                            relPath,
                            payloadRelocatedLine,
                            expectedTopic,
                            sourceTab,
                            jurisdiction,
                            baseJurisdiction,
                            false,
                            'moved'
                        );
                    }

                    const freshDeps = await _getFreshDependencyIndexForPreview(jurisdiction || _previewJurisdiction || '', true);
                    const relocatedLine = _findTemplateTopicLineInDeps(
                        freshDeps,
                        relPath,
                        expectedTopic,
                        Number(data.line || line || 0),
                        scope || 'author'
                    );
                    if (relocatedLine && Number(relocatedLine) !== Number(data.line || line || 0)) {
                        return await openReferencePreview(
                            scope,
                            relPath,
                            relocatedLine,
                            expectedTopic,
                            sourceTab,
                            jurisdiction,
                            baseJurisdiction,
                            false,
                            'moved'
                        );
                    }
                    _activeReferencePreview.anchor_status = 'missing';
                } else if (anchorStatusHint === 'moved') {
                    _activeReferencePreview.anchor_status = 'moved';
                } else {
                    _activeReferencePreview.anchor_status = 'valid';
                }

                const anchorStatus = String(_activeReferencePreview.anchor_status || 'valid');
                let anchorBadgeHtml = '';
                if (anchorStatus === 'moved') {
                    anchorBadgeHtml = ' <span class="ml-2 badge badge-warning" title="This reference moved since it was last opened.">Reference moved — re-anchored</span>';
                } else if (anchorStatus === 'missing') {
                    anchorBadgeHtml = ' <span class="ml-2 badge badge-danger" title="The expected topic insert is no longer on this line or in this template.">Reference missing</span>';
                }

                meta.innerHTML =
                    '<strong>' + escapeHtml(relPath) + '</strong>' +
                    (effectiveJurisdiction ? ' <span class="ml-2 badge badge-info" title="Jurisdiction key used for preview insert resolution">Resolved jurisdiction: ' + escapeHtml(effectiveJurisdiction) + '</span>' : '') +
                    ' <span class="ml-2">Target line: ' + escapeHtml(String(data.line || line)) + '</span>' +
                    anchorBadgeHtml;

                if (!Array.isArray(data.lines) || !data.lines.length) {
                    body.innerHTML = '<div class="text-muted px-3">No preview lines available.</div>';
                    return;
                }

                const selectedRefForControls = _activeReferencePreview.selected_ref || null;
                const topicKeyForControls = String((selectedRefForControls && selectedRefForControls.topic_key) || _activeReferencePreview.topic_key || '').trim();
                const anchorMissing = String(_activeReferencePreview.anchor_status || '') === 'missing';
                const levelDefs = _previewLevelDefs(_activeReferencePreview.base_jurisdiction || effectiveJurisdiction || _previewJurisdiction || _ecState.jurisdiction || '');
                const isEditContentSource = String(sourceTab || 'deps') === 'edit-content';
                let topicSequence = isEditContentSource ?
                    _previewTopicSequenceForEditContent(relPath, scope || 'author') :
                    _previewTopicSequenceForTemplate(relPath, scope || 'author');
                if (isEditContentSource && topicSequence.length < 2) {
                    // If Edit By Topic view context cannot provide a usable
                    // sequence, fall back to template-wide dependency order.
                    topicSequence = _previewTopicSequenceForTemplate(relPath, scope || 'author');
                }
                if (!topicSequence.length) {
                    topicSequence = _previewTopicSequenceFromLines(data.lines || []);
                }
                let topicIndex = topicSequence.findIndex(t => String(t.topic_key || '') === topicKeyForControls);
                if (topicIndex < 0 && topicSequence.length) {
                    let bestIdx = 0;
                    let bestDist = Number.MAX_SAFE_INTEGER;
                    const targetLineNo = Number(_activeReferencePreview.line || line || 1);
                    topicSequence.forEach((t, idx) => {
                        const dist = Math.abs(Number(t.line || 0) - targetLineNo);
                        if (dist < bestDist) {
                            bestDist = dist;
                            bestIdx = idx;
                        }
                    });
                    topicIndex = bestIdx;
                }
                _activeReferencePreview.topic_sequence = topicSequence;
                _activeReferencePreview.topic_index = topicIndex;
                const activeLevelId = (() => {
                    // Highlight the tier that actually resolved the content,
                    // not merely the requested preview jurisdiction.
                    const resolvedKey = String((selectedRefForControls && selectedRefForControls.resolved_jurisdiction) || '').trim().toLowerCase();
                    const preferredKey = resolvedKey || String(effectiveJurisdiction || '').trim().toLowerCase();
                    const exact = levelDefs.find(level => String(level.key || '').trim().toLowerCase() === preferredKey);
                    return exact ? exact.id : (levelDefs[0] ? levelDefs[0].id : '');
                })();
                const levelExistence = {};
                if (topicKeyForControls) {
                    await Promise.all(levelDefs.map(async level => {
                        levelExistence[level.key] = await _previewLevelExists(topicKeyForControls, level.key);
                    }));
                }

                const renderResolvedRefs = refs => {
                    const items = Array.isArray(refs) ? refs : [];
                    if (!items.length) return '';
                    let resolvedHtml = '';
                    for (const ref of items) {
                        const resolved = !!ref.resolved;
                        const kindLabel = 'Adaptive Topic';
                        const classes = ['lp-ref-resolved'];
                        if (!resolved) classes.push('missing');
                        const version = String(ref.version || '').trim();
                        const jurisdiction = String(ref.jurisdiction || '').trim();
                        const metaBits = [
                            'Resolved ' + kindLabel,
                            ref.topic_key ? ('topic ' + ref.topic_key) : '',
                            jurisdiction,
                            version,
                        ].filter(Boolean);
                        const bodyText = resolved ? String(ref.resolved_content || '') : 'No resolved legal content found for this expression in the current jurisdiction chain.';
                        resolvedHtml += '<div class="' + classes.join(' ') + '">' +
                            '<div class="num">↳</div>' +
                            '<div class="content">' +
                            '<div class="meta">' + escapeHtml(metaBits.join(' • ')) + '</div>' +
                            '<div class="body">' + escapeHtml(bodyText) + '</div>' +
                            '</div>' +
                            '</div>';
                    }
                    return resolvedHtml;
                };

                let html = '';
                for (const row of data.lines) {
                    const classes = ['lp-ref-line'];
                    if (row.is_target) classes.push('target');
                    if (row.has_topic_ref) classes.push('topic');
                    let navHtml = '';
                    if (row.is_target && Array.isArray(topicSequence) && topicSequence.length > 1) {
                        const prevDisabled = (anchorMissing || topicIndex <= 0) ? ' disabled' : '';
                        const nextDisabled = (anchorMissing || topicIndex >= (topicSequence.length - 1)) ? ' disabled' : '';
                        navHtml = '<span class="lp-ref-topic-nav">' +
                            '<button type="button" class="lp-ref-topic-nav-btn"' + prevDisabled + ' onclick="event.stopPropagation(); return previewNavigateTopic(-1)" ondblclick="event.stopPropagation(); return false;">\u2190 Prev</button>' +
                            '<button type="button" class="lp-ref-topic-nav-btn"' + nextDisabled + ' onclick="event.stopPropagation(); return previewNavigateTopic(1)" ondblclick="event.stopPropagation(); return false;">Next \u2192</button>' +
                            '</span>';
                    }
                    html += '<div class="' + classes.join(' ') + '" ondblclick="openReferenceInEditorAtLine(' + escapeHtml(String(row.line)) + ')" title="Double-click to open the template editor at this exact line so you can inspect or revise the reference in context.">' +
                        '<div class="num">L' + escapeHtml(String(row.line)) + '</div>' +
                        '<div class="lp-ref-line-main"><span class="text">' + escapeHtml(String(row.text || '')) + '</span>' + navHtml + '</div>' +
                        '</div>';
                    if (row.is_target && topicKeyForControls && levelDefs.length) {
                        const stripHtml = levelDefs.map(level => {
                            const exists = !!levelExistence[level.key];
                            const isActiveLevel = String(level.id) === String(activeLevelId);
                            const showDisabled = (anchorMissing || !exists) ? ' disabled' : '';
                            const showClass = 'lp-ref-level-btn' + (isActiveLevel ? ' active' : '') + ((anchorMissing || !exists) ? ' disabled' : '');
                            const editClass = 'lp-ref-level-btn';
                            const sourceClass = 'lp-ref-level-btn';
                            const showHandler = 'return showReferencePreviewLevel(' + JSON.stringify(level.key) + ')';
                            const sourceHandler = 'return openSourceReviewForPreviewLevel(' + JSON.stringify(level.key) + ')';
                            const editHandler = 'return editReferencePreviewLevel(' + JSON.stringify(level.key) + ')';
                            const sourceDisabled = anchorMissing ? ' disabled' : '';
                            const editDisabled = anchorMissing ? ' disabled' : '';
                            return '<div class="lp-ref-level-card ' + escapeHtml(level.cardClass) + (isActiveLevel ? ' active-level' : '') + '">' +
                                '<div class="title">' + escapeHtml(level.title) + '</div>' +
                                '<div class="actions">' +
                                '<button type="button" class="' + showClass + '" title="' + escapeHtml(anchorMissing ? 'Reference is stale. Re-open from a valid insert line.' : (exists ? ('Show the ' + level.title + ' preview for this topic.') : ('No ' + level.title + ' Adaptive Topic exists for this topic.'))) + '"' + showDisabled + ' onclick=\'' + showHandler + '\'>Show</button>' +
                                '<button type="button" class="' + sourceClass + '" title="' + escapeHtml(anchorMissing ? 'Reference is stale. Re-open from a valid insert line.' : ('Open Sources review for this topic at ' + level.key + '.')) + '"' + sourceDisabled + ' onclick=\'' + sourceHandler + '\'>Source</button>' +
                                '<button type="button" class="' + editClass + '" title="' + escapeHtml(anchorMissing ? 'Reference is stale. Re-open from a valid insert line.' : (exists ? ('Edit the ' + level.title + ' Adaptive Topic for this topic.') : ('No ' + level.title + ' Adaptive Topic exists. Click to create one for this level.'))) + '"' + editDisabled + ' onclick=\'' + editHandler + '\'>Edit</button>' +
                                '</div>' +
                                '</div>';
                        }).join('');
                        html += '<div class="lp-ref-level-switch">' + stripHtml + '</div>';
                    }
                    html += renderResolvedRefs(row.resolved_refs || []);
                }
                body.innerHTML = html;
                _anchorReferencePreviewTarget(body);
                requestAnimationFrame(() => {
                    _anchorReferencePreviewTarget(body);
                });
                _syncPreviewEditButton();
            } catch (e) {
                body.innerHTML = '<div class="alert alert-danger mx-3">' + escapeHtml(_friendlyActionError('template_preview', e.message)) + '</div>';
                _syncPreviewEditButton();
            }
        }

        function _anchorReferencePreviewTarget(bodyEl) {
            const body = bodyEl || document.getElementById('refPreviewBody');
            if (!body) return;

            const target = body.querySelector('.lp-ref-line.target');
            if (!target) return;

            // Keep target line at a stable viewport position for rapid Prev/Next review.
            // "line 10" equivalent in this pane is approximated as a fixed top offset.
            const anchorPx = Number.isFinite(Number(REFERENCE_PREVIEW_TARGET_ANCHOR_PX)) ? Number(REFERENCE_PREVIEW_TARGET_ANCHOR_PX) : 200;
            const desiredScrollTop = Math.max(0, target.offsetTop - anchorPx);
            const maxScrollTop = Math.max(0, body.scrollHeight - body.clientHeight);
            body.scrollTop = Math.min(desiredScrollTop, maxScrollTop);
        }

        async function copyReferenceLocator() {
            if (!_activeReferencePreview) {
                alert('No reference preview is currently active.');
                return;
            }
            const loc = (_activeReferencePreview.path || '') + ':' + (_activeReferencePreview.line || 1);
            try {
                await navigator.clipboard.writeText(loc);
                alert('Copied locator: ' + loc);
            } catch (e) {
                alert('Unable to copy locator right now.');
            }
        }

        async function _resolveAuthorEditorLine(relPath, topicKey, currentLine, jurisdiction = '') {
            const cleanPath = String(relPath || '').replace(/^\/+/, '');
            const desiredTopic = String(topicKey || '').trim();
            const fallbackLine = parseInt(currentLine || 1, 10) || 1;

            if (!cleanPath || !desiredTopic) {
                return fallbackLine;
            }

            try {
                // First, use a fresh full-file dependency index (author scope preferred)
                // so jumps are based on complete template references, not windowed previews.
                const freshDeps = await _getFreshDependencyIndexForPreview(jurisdiction || _previewJurisdiction || '', true);
                const depLine = _findTemplateTopicLineInDeps(
                    freshDeps,
                    cleanPath,
                    desiredTopic,
                    fallbackLine,
                    'author'
                );
                if (depLine && Number.isFinite(Number(depLine)) && Number(depLine) > 0) {
                    return parseInt(depLine, 10);
                }

                const preview = await call('getTemplateReferencePreview', {
                    scope: 'author',
                    path: cleanPath,
                    line: fallbackLine,
                    topic_key: desiredTopic,
                    radius: 60,
                    jurisdiction: jurisdiction || _previewJurisdiction || '',
                });

                const previewLine = parseInt(preview?.line || fallbackLine, 10) || fallbackLine;
                const relocated = _findTopicLineInPreviewLines(preview?.lines || [], desiredTopic, previewLine);
                return parseInt(relocated || previewLine, 10) || fallbackLine;
            } catch (e) {
                return fallbackLine;
            }
        }

        async function openReferenceInEditor() {
            if (!_activeReferencePreview) {
                alert('No reference preview is currently active.');
                return;
            }

            // Even when previewing a system-scoped dependency, attempt to open the
            // corresponding author template path in the editor workflow. This keeps
            // "Edit Template" usable after preview relocation across scopes.

            const relPath = String(_activeReferencePreview.path || '').replace(/^\/+/, '');
            const fullPath = 'templates/' + relPath;
            const currentLine = parseInt(_activeReferencePreview.line || 1, 10) || 1;
            const topicKey = String(_activeReferencePreview.topic_key || '').trim();
            const targetLine = await _resolveAuthorEditorLine(
                relPath,
                topicKey,
                currentLine,
                String(_activeReferencePreview.jurisdiction || '').trim().toLowerCase()
            );

            const request = {
                id: 'req_' + Date.now() + '_' + Math.random().toString(36).slice(2, 8),
                pathFile: fullPath,
                line: targetLine,
                scope: 'author',
                source: 'legal_packages_dependencies',
                ts: Date.now()
            };

            localStorage.setItem('isAuthorMode', 'true');
            localStorage.setItem('editorOpenRequest', JSON.stringify(request));

            // Store return context so the editor can show a "Return to Legal Packages" button.
            _storeReturnContext(targetLine);

            // Navigate in-app so the editor can prompt save/discard/cancel when needed.
            _lpNavigatingAway = true; // suppress the back-nav guard for this intentional navigation
            window.location.href = 'profiler_form.php';
        }

        // Store the context so the editor can show a "Return to Legal Packages" button.
        function _storeReturnContext(overrideLine = null) {
            if (!_activeReferencePreview) return;
            const {
                scope,
                path,
                line,
                topic_key,
                source_tab
            } = _activeReferencePreview;
            const returnLine = parseInt(overrideLine || line || 1, 10) || 1;
            const linkId = _depLinkId(scope || 'author', path || '', line || 1, topic_key || '', source_tab || 'deps');
            const depKey = _depRefKey(scope || 'author', path || '', line || 1, topic_key || '');
            const ctx = {
                returnUrl: '/pages/admin_legal_packages.php',
                tab: (source_tab === 'edit-content') ? 'edit-content' : 'deps',
                linkId,
                depKey,
                label: (path || '') + ':' + returnLine,
                previewContext: {
                    // After "Edit Template", return preview should prefer author scope
                    // so newly edited template content is reflected immediately.
                    scope: 'author',
                    path: path || '',
                    line: returnLine,
                    topic_key: topic_key || '',
                    source_tab: source_tab || 'deps',
                    jurisdiction: String(_activeReferencePreview.jurisdiction || '').trim().toLowerCase(),
                    base_jurisdiction: _activeReferencePreview.base_jurisdiction || _activeReferencePreview.jurisdiction || '',
                },
            };
            if (ctx.tab === 'edit-content') {
                const editorContext = _ecCaptureReturnEditorContext();
                if (editorContext) {
                    ctx.editorContext = editorContext;
                }
            }
            localStorage.setItem('legalPackagesReturnContext', JSON.stringify(ctx));
        }

        function openReferenceInEditorAtLine(line) {
            if (!_activeReferencePreview) return;
            _activeReferencePreview.line = parseInt(line, 10) || _activeReferencePreview.line || 1;
            openReferenceInEditor();
        }

        function _renderDepsTables() {
            const docWrap = document.getElementById('depsDocWrap');
            const resWrap = document.getElementById('depsResWrap');
            const summary = document.getElementById('depsSummary');
            if (!_depsData) {
                docWrap.innerHTML = '<p class="text-muted">No dependency data loaded.</p>';
                resWrap.innerHTML = '<p class="text-muted">No dependency data loaded.</p>';
                summary.textContent = '';
                return;
            }

            const {
                docs,
                resources
            } = _getFilteredDepsData();
            const sortByTopic = !!document.getElementById('depsSortByTopic')?.checked;
            const displayResources = resources.slice().sort((a, b) => {
                const aKey = String(a.topic_key || '');
                const bKey = String(b.topic_key || '');
                const aCat = aKey.split('/')[0] || '';
                const bCat = bKey.split('/')[0] || '';
                const catCmp = aCat.localeCompare(bCat);
                if (catCmp !== 0) return catCmp;
                const topicCmp = aKey.localeCompare(bKey);
                if (topicCmp !== 0) return topicCmp;
                return (b.docs_count || 0) - (a.docs_count || 0);
            });

            summary.innerHTML =
                '<strong>Documents:</strong> ' + docs.length +
                ' <span class="ml-3"><strong>Resources:</strong> ' + resources.length + '</span>';

            if (!docs.length) {
                docWrap.innerHTML = '<p class="text-muted">No matching documents.</p>';
            } else {
                const resolvedJForDocLine = (doc, topicKey, lineNum) => {
                    const refs = Array.isArray(doc?.references) ? doc.references : [];
                    const hit = refs.find(r => String(r.topic_key || '') === String(topicKey || '') && Number(r.line || 0) === Number(lineNum || 0));
                    return String(hit?.resolved_jurisdiction || '').trim();
                };

                let h = '<div class="table-responsive"><table class="table table-sm table-hover lp-admin-table"><thead class="thead-light"><tr>' +
                    '<th>Document</th><th class="dep-metric-col">Refs</th><th class="dep-metric-col">Adaptive Topics</th><th>Topics (with lines)</th></tr></thead><tbody>';
                for (const d of docs) {
                    const topicLinesHtml = sortByTopic ?
                        (d.topics_summary || []).map(t => {
                            return (t.lines || []).map(line => {
                                const resolvedJ = resolvedJForDocLine(d, t.topic_key || '', line);
                                const depKey = _depRefKey(d.scope || 'author', d.path || '', line, t.topic_key || '');
                                const link = _dependencyLineLink(d.scope || '', d.path || '', line, t.topic_key || '', 'L' + line, 'deps', resolvedJ || _previewJurisdiction || '');
                                const activeClass = (_activeDependencyLinkKey && _activeDependencyLinkKey === depKey) ? ' dep-entry-active' : '';
                                return '<div class="dep-entry-line' + activeClass + '" data-dep-row-key="' + depKey + '"><code>' + escapeHtml(t.topic_key || '') + '</code>@' + (link || escapeHtml('L' + line)) + '</div>';
                            }).join('');
                        }).join('') :
                        (d.references || []).map(ref => {
                            const topicKey = ref.topic_key || '';
                            const line = parseInt(ref.line || 0, 10) || 0;
                            const resolvedJ = String(ref.resolved_jurisdiction || '').trim();
                            const link = line ? _dependencyLineLink(d.scope || '', d.path || '', line, topicKey, 'L' + line, 'deps', resolvedJ || _previewJurisdiction || '') : '';
                            const depKey = _depRefKey(d.scope || 'author', d.path || '', line, topicKey || '');
                            const activeClass = (_activeDependencyLinkKey && _activeDependencyLinkKey === depKey) ? ' dep-entry-active' : '';
                            return '<div class="dep-entry-line' + activeClass + '" data-dep-row-key="' + depKey + '"><code>' + escapeHtml(topicKey) + '</code>@' + (link || escapeHtml('L' + line)) + '</div>';
                        }).join('');
                    h += '<tr>' +
                        '<td>' + escapeHtml(d.path || d.document_id || '') + '</td>' +
                        '<td class="dep-metric-col">' + escapeHtml(String(d.reference_count || 0)) + '</td>' +
                        '<td class="dep-metric-col">' + escapeHtml(String(d.refs || 0)) + '</td>' +
                        '<td style="font-size:0.85em">' + topicLinesHtml + '</td>' +
                        '</tr>';
                }
                h += '</tbody></table></div>';
                docWrap.innerHTML = h;
                applyControlTooltips(document.getElementById('tab-deps'));
            }

            if (!displayResources.length) {
                resWrap.innerHTML = '<p class="text-muted">No matching resources.</p>';
            } else {
                let h = '<div class="table-responsive"><table class="table table-sm table-hover lp-admin-table"><thead class="thead-light"><tr>' +
                    '<th>Topic/Subtopic</th><th class="dep-metric-col">Docs</th><th class="dep-metric-col">Refs</th><th class="dep-metric-col">Adaptive Topics</th><th>Documents</th></tr></thead><tbody>';
                let lastCategory = null;
                for (const r of displayResources) {
                    const topicKey = String(r.topic_key || '');
                    const category = topicKey.split('/')[0] || '';
                    if (category !== lastCategory) {
                        h += '<tr style="background:#ecf0f1"><td colspan="5"><strong>' + escapeHtml(category || 'Uncategorized') + '</strong></td></tr>';
                        lastCategory = category;
                    }
                    const docLinesHtml = (r.documents || []).map(d => {
                        return (d.lines || []).map(line => {
                            const refs = Array.isArray(d?.references) ? d.references : [];
                            const hit = refs.find(ref => String(ref.topic_key || '') === String(r.topic_key || '') && Number(ref.line || 0) === Number(line || 0));
                            const resolvedJ = String(hit?.resolved_jurisdiction || '').trim();
                            const depKey = _depRefKey(d.scope || 'author', d.path || '', line, r.topic_key || '');
                            const link = _dependencyLineLink(d.scope || '', d.path || '', line, r.topic_key || '', 'L' + line, 'deps', resolvedJ || _previewJurisdiction || '');
                            const activeClass = (_activeDependencyLinkKey && _activeDependencyLinkKey === depKey) ? ' dep-entry-active' : '';
                            return '<div class="dep-entry-line' + activeClass + '" data-dep-row-key="' + depKey + '">' + escapeHtml(d.path || d.document_id || '') + '@' + (link || escapeHtml('L' + line)) + '</div>';
                        }).join('');
                    }).join('');
                    h += '<tr>' +
                        '<td><code>' + escapeHtml(r.topic_key || '') + '</code></td>' +
                        '<td class="dep-metric-col">' + escapeHtml(String(r.docs_count || 0)) + '</td>' +
                        '<td class="dep-metric-col">' + escapeHtml(String(r.ref_count || 0)) + '</td>' +
                        '<td class="dep-metric-col">' + escapeHtml(String(r.refs || 0)) + '</td>' +
                        '<td style="font-size:0.85em">' + docLinesHtml + '</td>' +
                        '</tr>';
                }
                h += '</tbody></table></div>';
                resWrap.innerHTML = h;
                applyControlTooltips(document.getElementById('tab-deps'));
            }
        }

        async function loadDependencyIndex(force = false) {
            const maxAgeMs = 3 * 60 * 1000;
            if (depsLoaded && !force && _depsLastLoadedAt > 0 && (Date.now() - _depsLastLoadedAt) <= maxAgeMs) return;
            if (depsLoaded && !force && _depsLastLoadedAt > 0 && (Date.now() - _depsLastLoadedAt) > maxAgeMs) {
                force = true;
            }
            if (_depsLoadInFlight) return;

            _depsLoadInFlight = true;
            const docWrap = document.getElementById('depsDocWrap');
            const resWrap = document.getElementById('depsResWrap');
            docWrap.innerHTML = '<div class="lp-loading"><i class="fa fa-spinner fa-spin lp-loading-spinner"></i>Loading…</div>';
            resWrap.innerHTML = '<div class="lp-loading"><i class="fa fa-spinner fa-spin lp-loading-spinner"></i>Loading…</div>';
            try {
                try {
                    _depsData = _normalizeDependencyIndexData(await _depsTimedCall(force));
                } catch (firstErr) {
                    // Automatic self-heal path: if the first attempt stalls/fails,
                    // retry once with a forced rebuild so users are not stuck.
                    _depsData = _normalizeDependencyIndexData(await _depsTimedCall(true));
                }
                depsLoaded = true;
                _depsLastLoadedAt = Date.now();
                _renderDepsTables();
            } catch (e) {
                const msg = '<div class="alert alert-danger">' + escapeHtml(_friendlyActionError('dependency_index', e.message)) + '</div>';
                docWrap.innerHTML = msg;
                resWrap.innerHTML = msg;
            } finally {
                _depsLoadInFlight = false;
            }
        }

        const _depsSortPrefKey = 'legalPackagesDepsSortByTopic';
        const _depsSortCheckbox = document.getElementById('depsSortByTopic');
        try {
            const storedDepsSort = localStorage.getItem(_depsSortPrefKey);
            if (storedDepsSort === '0' || storedDepsSort === '1') {
                _depsSortCheckbox.checked = storedDepsSort === '1';
            }
        } catch (e) {
            // localStorage unavailable; keep default checkbox state.
        }

        document.getElementById('btnRefreshDeps').addEventListener('click', () => loadDependencyIndex(true));
        document.getElementById('depsDocFilter').addEventListener('input', _renderDepsTables);
        document.getElementById('depsSortByTopic').addEventListener('change', () => {
            try {
                localStorage.setItem(_depsSortPrefKey, _depsSortCheckbox.checked ? '1' : '0');
            } catch (e) {
                // localStorage unavailable; ignore.
            }
            _renderDepsTables();
        });
        document.getElementById('btnExportDepsDocsCsv').addEventListener('click', () => {
            if (!_depsData) {
                alert('Dependency data is not loaded yet.');
                return;
            }
            const {
                docs
            } = _getFilteredDepsData();
            const rows = docs.map(d => [
                d.document_id || '',
                d.scope || '',
                d.path || '',
                d.reference_count || 0,
                d.refs || 0,
                d.unique_topics_count || 0,
                (d.topics_summary || []).map(t => t.topic_key + '@L' + (t.lines || []).join('|')).join('; '),
            ]);
            _downloadCsv('dependency_document_to_resources.csv', [
                'document_id', 'scope', 'path', 'reference_count', 'adaptive_topic_refs', 'unique_topics_count', 'topics_with_lines'
            ], rows);
        });
        document.getElementById('btnExportDepsResCsv').addEventListener('click', () => {
            if (!_depsData) {
                alert('Dependency data is not loaded yet.');
                return;
            }
            const {
                resources
            } = _getFilteredDepsData();
            const rows = resources.map(r => [
                r.topic_key || '',
                r.docs_count || 0,
                r.ref_count || 0,
                r.refs || 0,
                (r.documents || []).map(d => (d.document_id || '') + '@L' + (d.lines || []).join('|')).join('; '),
            ]);
            _downloadCsv('dependency_resource_to_documents.csv', [
                'topic_key', 'docs_count', 'ref_count', 'adaptive_topic_refs', 'documents_with_lines'
            ], rows);
        });

        // Recompute widths on viewport/font changes.
        window.addEventListener('resize', function() {
            autoSizeSelectByOptions(document.getElementById('auditJurisdiction'), 220, 520, 48);
        });

        // -- CREATE JURISDICTION -----------------------------------------------
        //
        // Modal flow:
        //   1. On modal show, load the jurisdiction registry into the country
        //      dropdown. Selecting a country populates the subdivision dropdown
        //      from the same registry payload (no second round-trip).
        //   2. Selecting "+ Add new country" or "+ Add new region" reveals an
        //      inline mini-form. Inputs there flow into registerJurisdiction.
        //   3. On Create:
        //        a. If anything new was entered, call registerJurisdiction first
        //           (which auto-syncs the profile form's dropdowns).
        //        b. Then call createJurisdiction with the resolved key (which
        //           validates against the now-current registry).
        //
        // The legal-package content folder and the registry stay in sync — a
        // jurisdiction can never have content without also being selectable in
        // the profile form, and vice versa.

        const SENTINEL_NEW = '__new__';
        let _registryCache = null; // { countries: [{code, label, subdivisions: [{code,label}]}, ...] }

        function _countryLabelFromRegistry(countryCode) {
            const code = String(countryCode || '').toLowerCase();
            const countries = (_registryCache && Array.isArray(_registryCache.countries)) ? _registryCache.countries : [];
            const hit = countries.find(c => String(c.code || '').toLowerCase() === code);
            if (hit && hit.label) return String(hit.label);
            if (code === 'us') return 'United States';
            if (code === 'ca') return 'Canada';
            if (code === 'au') return 'Australia';
            if (code === 'uk') return 'United Kingdom';
            return code ? code.toUpperCase() : 'Selected country';
        }

        function _setNewJSeedOptions(countryCode) {
            const sel = document.getElementById('newJSeed');
            if (!sel) return;

            const code = String(countryCode || '').toLowerCase();
            const nationDefault = code ? (code + '/default') : '';
            const nationLabel = _countryLabelFromRegistry(code);

            let html = '<option value="">— Start empty —</option>';
            if (nationDefault && code !== 'global') {
                html += '<option value="' + nationDefault + '">' + nationDefault + ' (' + nationLabel + ' general fallback)</option>';
            }
            html += '<option value="global/default">global/default (generic principles)</option>';
            sel.innerHTML = html;

            if (nationDefault && code !== 'global') {
                sel.value = nationDefault;
            } else {
                sel.value = 'global/default';
            }
        }

        async function loadRegistryIntoModal() {
            const csel = document.getElementById('newJCountrySelect');
            csel.innerHTML = '<option value="">— Loading registry —</option>';
            try {
                _registryCache = await call('listRegistry', {});
            } catch (e) {
                csel.innerHTML = '<option value="">— Could not load registry —</option>';
                console.warn('listRegistry failed:', e);
                return;
            }
            const countries = _registryCache.countries || [];
            const opts = ['<option value="">— Select a country —</option>'];
            for (const c of countries) {
                opts.push(`<option value="${c.code}">${c.label} (${c.code})</option>`);
            }
            opts.push(`<option value="${SENTINEL_NEW}">+ Add new country…</option>`);
            csel.innerHTML = opts.join('');
            // Reset state
            document.getElementById('newJCountryNewForm').style.display = 'none';
            document.getElementById('newJCountryNewCode').value = '';
            document.getElementById('newJCountryNewLabel').value = '';
            document.getElementById('newJSubdivisionSelect').innerHTML =
                '<option value="">— Select a country first —</option>';
            document.getElementById('newJSubdivisionNewForm').style.display = 'none';
            document.getElementById('newJSubdivisionNewCode').value = '';
            document.getElementById('newJSubdivisionNewLabel').value = '';
            document.getElementById('newJSubdivisionNewIso').value = '';
            document.getElementById('newJLabel').value = '';
            document.getElementById('newJKeyPreview').textContent = '—';
            _setNewJSeedOptions('us');
        }

        function onCountryChange() {
            const csel = document.getElementById('newJCountrySelect');
            const code = csel.value;
            const newForm = document.getElementById('newJCountryNewForm');
            const subSel = document.getElementById('newJSubdivisionSelect');
            const subNewForm = document.getElementById('newJSubdivisionNewForm');

            // Reset subdivision UI
            subNewForm.style.display = 'none';

            if (code === SENTINEL_NEW) {
                newForm.style.display = 'block';
                // For a brand-new country there are no existing subdivisions.
                // Allow the user to add the first one directly or pick country-level default.
                subSel.innerHTML =
                    '<option value="default">Country-level fallback (no specific region)</option>' +
                    `<option value="${SENTINEL_NEW}">+ Add new region…</option>`;
                document.getElementById('newJCountryNewCode').focus();
                _setNewJSeedOptions('');
            } else {
                newForm.style.display = 'none';
                if (!code) {
                    subSel.innerHTML = '<option value="">— Select a country first —</option>';
                    _setNewJSeedOptions('');
                } else {
                    const country = (_registryCache?.countries || []).find(c => c.code === code);
                    const subs = country ? (country.subdivisions || []) : [];
                    const opts = [
                        '<option value="">— Select a region —</option>',
                        '<option value="default">Country-level fallback (no specific region)</option>',
                    ];
                    for (const s of subs) {
                        opts.push(`<option value="${s.code}">${s.label} (${s.code})</option>`);
                    }
                    opts.push(`<option value="${SENTINEL_NEW}">+ Add new region…</option>`);
                    subSel.innerHTML = opts.join('');
                    _setNewJSeedOptions(code);
                }
            }
            updateKeyPreview();
        }

        function onSubdivisionChange() {
            const subSel = document.getElementById('newJSubdivisionSelect');
            const newForm = document.getElementById('newJSubdivisionNewForm');
            const labelInput = document.getElementById('newJLabel');

            if (subSel.value === SENTINEL_NEW) {
                newForm.style.display = 'block';
                document.getElementById('newJSubdivisionNewCode').focus();
            } else {
                newForm.style.display = 'none';
                // Auto-fill display label from the picked subdivision label
                const selectedText = subSel.options[subSel.selectedIndex]?.text || '';
                if (!labelInput.value && selectedText && !selectedText.startsWith('—')) {
                    // Strip the trailing " (code)" suffix for a cleaner default.
                    labelInput.value = selectedText.replace(/\s*\([^)]+\)\s*$/, '');
                }
            }
            updateKeyPreview();
        }

        function updateKeyPreview() {
            const cVal = document.getElementById('newJCountrySelect').value;
            const sVal = document.getElementById('newJSubdivisionSelect').value;
            const cNew = document.getElementById('newJCountryNewCode').value.trim().toLowerCase();
            const sNew = document.getElementById('newJSubdivisionNewCode').value.trim().toLowerCase();

            const country = cVal === SENTINEL_NEW ? cNew : cVal;
            const region = sVal === SENTINEL_NEW ? sNew : sVal;
            const key = (country && region) ? `${country}/${region}` : '—';
            document.getElementById('newJKeyPreview').textContent = key;
        }

        function updateTopicKeyPreview() {
            const category = String(document.getElementById('newTopicCategory')?.value || '').trim().toLowerCase();
            const sub = String(document.getElementById('newTopicSubKey')?.value || '').trim().toLowerCase();
            const key = (category && sub) ? `${category}/${sub}` : '—';
            const el = document.getElementById('newTopicKeyPreview');
            if (el) el.textContent = key;
        }

        function _tmTopicCatalogRows() {
            return Array.isArray(_ecState?.contentRows) ? _ecState.contentRows.slice() : [];
        }

        function _tmBuildTopicOptions(selectedValue = '') {
            const rows = _tmTopicCatalogRows();
            const cats = new Map();
            for (const row of rows) {
                const category = String(row?.category || '').trim();
                const topicKey = String(row?.topic_key || '').trim();
                const subKey = String(row?.sub_key || '').trim();
                if (!category || !topicKey || !subKey) continue;
                if (!cats.has(category)) cats.set(category, []);
                cats.get(category).push({
                    topic_key: topicKey,
                    sub_key: subKey,
                    label: String(row?.description || subKey)
                });
            }

            const sortedCats = Array.from(cats.keys()).sort((a, b) => a.localeCompare(b));
            let html = '<option value="">Select a subtopic…</option>';
            for (const category of sortedCats) {
                const items = cats.get(category).slice().sort((a, b) => a.sub_key.localeCompare(b.sub_key));
                html += '<optgroup label="' + escapeHtml(category) + '">';
                for (const item of items) {
                    html += '<option value="' + escapeHtml(item.topic_key) + '">' + escapeHtml(item.topic_key) + '</option>';
                }
                html += '</optgroup>';
            }
            return html;
        }

        function _tmBuildTopicCategoryOptions(selectedValue = '') {
            const rows = _tmTopicCatalogRows();
            const cats = new Map();
            for (const row of rows) {
                const category = String(row?.category || '').trim();
                if (!category) continue;
                if (!cats.has(category)) cats.set(category, true);
            }

            const sortedCats = Array.from(cats.keys()).sort((a, b) => a.localeCompare(b));
            const selected = String(selectedValue || '').trim().toLowerCase();
            let html = '<option value="">Select a topic…</option>';
            for (const category of sortedCats) {
                const sel = (category === selected) ? ' selected' : '';
                html += '<option value="' + escapeHtml(category) + '"' + sel + '>' + escapeHtml(category) + '</option>';
            }
            return html;
        }

        function _tmSourceCategoryFromKey(topicKey) {
            const key = String(topicKey || '').trim().toLowerCase();
            return key.includes('/') ? key.split('/')[0] : key;
        }

        function _tmBuildCategoryOptions(sourceCategory = '', selectedCategory = '') {
            const source = String(sourceCategory || '').trim().toLowerCase();
            const selected = String(selectedCategory || '').trim().toLowerCase();
            const set = new Set();
            for (const row of _tmTopicCatalogRows()) {
                const c = String(row?.category || '').trim().toLowerCase();
                if (c) set.add(c);
            }
            const cats = Array.from(set).sort((a, b) => a.localeCompare(b));
            let html = '<option value="">Select target topic…</option>';
            for (const c of cats) {
                if (c === source) continue;
                const sel = (c === selected) ? ' selected' : '';
                html += '<option value="' + escapeHtml(c) + '"' + sel + '>' + escapeHtml(c) + '</option>';
            }
            return html;
        }

        let _topicMutationPreviewState = null;

        function _topicMutationCurrentOperation() {
            return String(document.getElementById('tmOperation')?.value || 'rename').trim().toLowerCase() === 'retire' ? 'retire' : 'rename';
        }

        function _topicMutationCurrentScope() {
            return String(document.querySelector('input[name="tmMutationScope"]:checked')?.value || 'subtopic').trim().toLowerCase() === 'topic' ? 'topic' : 'subtopic';
        }

        function _topicMutationSourceLabel() {
            return _topicMutationCurrentScope() === 'topic' ? 'Source topic' : 'Source subtopic';
        }

        function _topicMutationToggleModeUI() {
            const op = _topicMutationCurrentOperation();
            const scope = _topicMutationCurrentScope();
            const toCatWrap = document.getElementById('tmToTopicCategoryWrap');
            const toSubWrap = document.getElementById('tmToTopicSubKeyWrap');
            const moveRow = document.getElementById('tmMoveCategoryRow');
            if (scope === 'topic') {
                if (toCatWrap) toCatWrap.style.display = 'none';
                if (toSubWrap) {
                    toSubWrap.style.display = (op === 'rename') ? '' : 'none';
                    const label = toSubWrap.querySelector('label strong');
                    if (label) label.textContent = 'Destination topic';
                }
                if (moveRow) moveRow.style.display = 'none';
            } else {
                if (toCatWrap) toCatWrap.style.display = (op === 'rename') ? '' : 'none';
                if (toSubWrap) {
                    toSubWrap.style.display = (op === 'rename') ? '' : 'none';
                    const label = toSubWrap.querySelector('label strong');
                    if (label) label.textContent = 'Destination subtopic';
                }
                if (moveRow) moveRow.style.display = (op === 'rename') ? '' : 'none';
            }
            const delWrap = document.getElementById('tmDeleteFilesWrap');
            if (delWrap) delWrap.style.display = (op === 'retire') ? '' : 'none';

            const sourceSelect = document.getElementById('tmFromTopicKey');
            const sourceLabel = sourceSelect ? sourceSelect.closest('.form-group')?.querySelector('label strong') : null;
            if (sourceLabel) sourceLabel.textContent = _topicMutationSourceLabel();

            const toInput = document.getElementById('tmToTopicKey');
            if (toInput) {
                toInput.placeholder = '';
            }

            const scopeWarning = document.getElementById('tmScopeWarning');
            if (scopeWarning) scopeWarning.style.display = (scope === 'topic') ? '' : 'none';

            const scopeHelper = document.getElementById('tmScopeHelper');
            if (scopeHelper) {
                scopeHelper.textContent = (scope === 'topic') ?
                    'Changing the topic affects all subtopics under it.' :
                    'Subtopic is locked to the source by default. Enable move only when changing topics.';
            }

            const sourceKey = String(document.getElementById('tmFromTopicKey')?.value || '').trim().toLowerCase();
            const categoryEl = document.getElementById('tmNewDestinationCategory');
            if (categoryEl) {
                categoryEl.value = _tmSourceCategoryFromKey(sourceKey);
            }

            const moveWrap = document.getElementById('tmMoveCategoryWrap');
            const moveChk = document.getElementById('tmMoveCategory');
            const targetSel = document.getElementById('tmTargetCategory');
            if (moveWrap && moveChk && targetSel) {
                const showMove = (op === 'rename');
                moveWrap.style.display = showMove ? '' : 'none';
                if (!showMove) {
                    moveChk.checked = false;
                    targetSel.style.display = 'none';
                    targetSel.value = '';
                } else {
                    targetSel.style.display = moveChk.checked ? '' : 'none';
                }
            }
        }

        function _topicMutationReset(initialOp = 'rename') {
            const op = String(initialOp || 'rename').trim().toLowerCase() === 'retire' ? 'retire' : 'rename';
            const scopeElSub = document.getElementById('tmScopeSubtopic');
            const scopeElTopic = document.getElementById('tmScopeTopic');
            if (scopeElSub) scopeElSub.checked = true;
            if (scopeElTopic) scopeElTopic.checked = false;
            const opSel = document.getElementById('tmOperation');
            if (opSel) opSel.value = op;
            const opDisplay = document.getElementById('tmOperationDisplay');
            if (opDisplay) opDisplay.value = op;
            const titleEl = document.getElementById('tmModalTitle');
            if (titleEl) {
                titleEl.textContent = (op === 'retire') ? 'Delete Topic/Subtopic' : 'Rename Topic/Subtopic';
            }

            const fromEl = document.getElementById('tmFromTopicKey');
            if (fromEl) fromEl.value = '';
            const scopeWarning = document.getElementById('tmScopeWarning');
            if (scopeWarning) scopeWarning.style.display = 'none';
            const toEl = document.getElementById('tmToTopicKey');
            if (toEl) {
                toEl.value = '';
                toEl.style.display = '';
                toEl.placeholder = '';
            }
            const newCategoryEl = document.getElementById('tmNewDestinationCategory');
            if (newCategoryEl) newCategoryEl.value = '';
            const moveChk = document.getElementById('tmMoveCategory');
            const targetSel = document.getElementById('tmTargetCategory');
            if (moveChk) moveChk.checked = false;
            if (targetSel) {
                targetSel.value = '';
                targetSel.style.display = 'none';
            }
            ['tmAllowOverwriteManifest', 'tmAllowOverwriteCatalog', 'tmAllowOverwriteFiles', 'tmDeleteFiles'].forEach(id => {
                const el = document.getElementById(id);
                if (el) el.checked = false;
            });

            _topicMutationPreviewState = null;
            const statusWrap = document.getElementById('tmStatusWrap');
            const statusAnn = document.getElementById('tmStatusAnnouncement');
            const statusDetails = document.getElementById('tmStatusDetails');
            if (statusWrap) statusWrap.style.display = 'none';
            if (statusAnn) {
                statusAnn.className = 'alert py-2 px-3 mb-2';
                statusAnn.textContent = '';
            }
            if (statusDetails) {
                statusDetails.style.display = 'none';
                statusDetails.textContent = '';
            }
            const applyBtn = document.getElementById('btnApplyTopicMutation');
            if (applyBtn) applyBtn.disabled = false;

            _topicMutationToggleModeUI();
        }

        function _topicMutationPayload() {
            const op = _topicMutationCurrentOperation();
            const scope = _topicMutationCurrentScope();
            const payload = {
                from_topic_key: String(document.getElementById('tmFromTopicKey')?.value || '').trim().toLowerCase(),
                mutation_scope: scope,
                allow_overwrite_manifest: !!document.getElementById('tmAllowOverwriteManifest')?.checked,
                allow_overwrite_catalog: !!document.getElementById('tmAllowOverwriteCatalog')?.checked,
                allow_overwrite_files: !!document.getElementById('tmAllowOverwriteFiles')?.checked,
                delete_files: !!document.getElementById('tmDeleteFiles')?.checked,
                layer: _ecCurrentLayer(),
                jurisdiction: String(_ecState?.jurisdiction || _previewJurisdiction || '').trim(),
            };
            if (op === 'rename') {
                const customTarget = String(document.getElementById('tmToTopicKey')?.value || '').trim().toLowerCase();
                const sourceCategory = _tmSourceCategoryFromKey(payload.from_topic_key);
                const moveCategory = !!document.getElementById('tmMoveCategory')?.checked;
                if (scope === 'topic') {
                    payload.to_topic_key = customTarget || '';
                } else {
                    const targetCategory = moveCategory ? String(document.getElementById('tmTargetCategory')?.value || '').trim().toLowerCase() : sourceCategory;
                    payload.to_topic_key = (targetCategory && customTarget) ? `${targetCategory}/${customTarget}` : '';
                }
            }
            return payload;
        }

        function _topicMutationActionName(kind = 'preview') {
            const op = _topicMutationCurrentOperation();
            if (op === 'retire') {
                return kind === 'apply' ? 'retireTopicSubtopicApply' : 'retireTopicSubtopicPreview';
            }
            return kind === 'apply' ? 'renameTopicSubtopicApply' : 'renameTopicSubtopicPreview';
        }

        function _topicMutationRenderPreview(data) {
            _topicMutationPreviewState = data;
        }

        function _topicMutationSetStatus(kind = 'info', message = '', detailsObj = null) {
            const wrap = document.getElementById('tmStatusWrap');
            const ann = document.getElementById('tmStatusAnnouncement');
            const details = document.getElementById('tmStatusDetails');
            if (!wrap || !ann || !details) return;

            wrap.style.display = '';
            ann.className = 'alert py-2 px-3 mb-2 ' +
                (kind === 'success' ? 'alert-success' : kind === 'error' ? 'alert-danger' : kind === 'warning' ? 'alert-warning' : 'alert-info');
            ann.textContent = String(message || '').trim();

            if (detailsObj) {
                details.style.display = '';
                details.textContent = JSON.stringify(detailsObj, null, 2);
            } else {
                details.style.display = 'none';
                details.textContent = '';
            }
        }

        function _topicMutationRefreshOptions() {
            const fromSel = document.getElementById('tmFromTopicKey');
            const categoryEl = document.getElementById('tmNewDestinationCategory');
            const targetSel = document.getElementById('tmTargetCategory');
            const scope = _topicMutationCurrentScope();
            if (fromSel) {
                const currentFrom = String(fromSel.value || '');
                fromSel.innerHTML = (scope === 'topic') ? _tmBuildTopicCategoryOptions(currentFrom) : _tmBuildTopicOptions(currentFrom);
                if (currentFrom) fromSel.value = currentFrom;
            }
            if (categoryEl) {
                categoryEl.value = _tmSourceCategoryFromKey(String(fromSel?.value || ''));
            }
            if (targetSel) {
                const sourceCategory = _tmSourceCategoryFromKey(String(fromSel?.value || ''));
                const currentTarget = String(targetSel.value || '').trim().toLowerCase();
                targetSel.innerHTML = _tmBuildCategoryOptions(sourceCategory, currentTarget);
                if (currentTarget) targetSel.value = currentTarget;
            }
        }

        async function _topicMutationPreviewRequest(payloadArg = null, silent = false) {
            const action = _topicMutationActionName('preview');
            const payload = payloadArg || _topicMutationPayload();
            const scope = _topicMutationCurrentScope();
            if (!payload.from_topic_key) {
                if (!silent) _topicMutationSetStatus('error', 'Source topic is required.');
                return null;
            }
            if (_topicMutationCurrentOperation() === 'rename' && !payload.to_topic_key) {
                if (!silent) {
                    _topicMutationSetStatus('error', scope === 'topic' ? 'Destination topic is required for rename.' : 'Destination subtopic is required for rename.');
                }
                return null;
            }

            try {
                const res = await call(action, payload);
                _topicMutationRenderPreview(res);
                return res;
            } catch (e) {
                if (!silent) _topicMutationSetStatus('error', _friendlyActionError('topic_mutation_preview', e.message));
                return null;
            }
        }

        async function _topicMutationApplyRequest() {
            const payload = _topicMutationPayload();
            const preview = await _topicMutationPreviewRequest(payload, true);
            if (!preview) {
                _topicMutationSetStatus('error', 'Could not run validation checks. Please verify your inputs.');
                return;
            }
            if (!preview.can_apply) {
                _topicMutationSetStatus('warning', 'Cannot apply due to blockers. Review details below.', preview);
                return;
            }

            const action = _topicMutationActionName('apply');

            const op = _topicMutationCurrentOperation();
            const scope = _topicMutationCurrentScope();
            const fromKey = String(payload.from_topic_key || '');
            const toKey = String(payload.to_topic_key || '');
            const confirmMsg = op === 'rename' ?
                (scope === 'topic' ? `Apply topic rename ${fromKey} -> ${toKey}?` : `Apply rename ${fromKey} -> ${toKey}?`) :
                (scope === 'topic' ? `Apply topic retire for ${fromKey}?` : `Apply retire for ${fromKey}?`);
            if (!confirm(confirmMsg)) return;

            const btn = document.getElementById('btnApplyTopicMutation');
            const prev = btn ? btn.innerHTML : '';
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Applying…';
            }

            try {
                const res = await call(action, payload);
                _topicMutationRenderPreview(res.preview || _topicMutationPreviewState);
                _topicMutationSetStatus('success', 'Successful: topic/subtopic mutation applied.', null);

                // Close dialog on successful apply (rename/retire).
                $('#topicMutationModal').modal('hide');

                coverageLoaded = false;
                try {
                    if (document.querySelector('#tab-coverage.active, #tab-coverage.show')) {
                        await loadCoverage();
                    }
                } catch (_) {}

                // Force-refresh Topics table data and UI after mutation.
                try {
                    if (_ecState) {
                        _ecState.initialised = false;
                    }
                    const topicJ = String((_ecState && _ecState.jurisdiction) || _previewJurisdiction || '').trim();
                    if (topicJ) {
                        await ecLoadContentGrid(topicJ);
                    } else {
                        await ecLoadJurisdictions();
                    }
                    _topicMutationRefreshOptions();
                    if (typeof _renderEcGrid === 'function') {
                        _renderEcGrid();
                    }
                } catch (refreshErr) {
                    _topicMutationSetStatus(
                        'warning',
                        'Mutation applied, but Topics table refresh did not complete. Please refresh the Topics tab.', {
                            error: String(refreshErr && (refreshErr.message || refreshErr) || 'Unknown refresh error')
                        }
                    );
                }

                const opLabel = (op === 'retire') ?
                    (scope === 'topic' ? 'Retire Topic' : 'Retire Topic/Subtopic') :
                    (scope === 'topic' ? 'Rename Topic' : 'Rename Topic/Subtopic');
                await _showPostChangeUpdatePrompt(opLabel);
            } catch (e) {
                _topicMutationSetStatus('error', _friendlyActionError('topic_mutation_apply', e.message));
            } finally {
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = prev || '<i class="fa fa-check"></i> Apply';
                }
            }
        }

        function _splitNewTopicLines(text) {
            return _splitLinesToList(text);
        }

        // Wire up dropdown events
        document.getElementById('newJCountrySelect').addEventListener('change', onCountryChange);
        document.getElementById('newJSubdivisionSelect').addEventListener('change', onSubdivisionChange);
        ['newJCountryNewCode', 'newJSubdivisionNewCode']
        .forEach(id => document.getElementById(id).addEventListener('input', updateKeyPreview));
        document.getElementById('newJCountryNewCode').addEventListener('input', () => {
            const cSel = document.getElementById('newJCountrySelect').value;
            if (cSel === SENTINEL_NEW) {
                const cNew = document.getElementById('newJCountryNewCode').value.trim().toLowerCase();
                _setNewJSeedOptions(cNew);
            }
        });
        $('#addJurisdictionModal').on('show.bs.modal', loadRegistryIntoModal);

        ['newTopicCategory', 'newTopicSubKey'].forEach(id => {
            const el = document.getElementById(id);
            if (el) {
                el.addEventListener('input', () => {
                    el.value = el.value.toLowerCase();
                    updateTopicKeyPreview();
                });
            }
        });
        $('#addTopicSubtopicModal').on('show.bs.modal', () => {
            updateTopicKeyPreview();
        });

        document.getElementById('btnOpenRenameTopicSubtopic').addEventListener('click', () => {
            _topicMutationReset('rename');
            _topicMutationRefreshOptions();
        });
        document.getElementById('btnOpenRetireTopicSubtopic').addEventListener('click', () => {
            _topicMutationReset('retire');
            _topicMutationRefreshOptions();
        });
        const tmFromTopicKey = document.getElementById('tmFromTopicKey');
        if (tmFromTopicKey) {
            tmFromTopicKey.addEventListener('change', () => {
                _topicMutationRefreshOptions();
                _topicMutationToggleModeUI();
                _topicMutationPreviewState = null;
            });
        }
        document.querySelectorAll('input[name="tmMutationScope"]').forEach(el => {
            el.addEventListener('change', () => {
                _topicMutationRefreshOptions();
                _topicMutationToggleModeUI();
                _topicMutationPreviewState = null;
            });
        });
        const tmMoveCategory = document.getElementById('tmMoveCategory');
        if (tmMoveCategory) {
            tmMoveCategory.addEventListener('change', () => {
                const targetSel = document.getElementById('tmTargetCategory');
                if (targetSel) {
                    targetSel.style.display = tmMoveCategory.checked ? '' : 'none';
                    if (!tmMoveCategory.checked) targetSel.value = '';
                }
                _topicMutationPreviewState = null;
            });
        }
        const tmTargetCategory = document.getElementById('tmTargetCategory');
        if (tmTargetCategory) {
            tmTargetCategory.addEventListener('change', () => {
                _topicMutationPreviewState = null;
            });
        }
        ['tmFromTopicKey', 'tmToTopicKey'].forEach(id => {
            const el = document.getElementById(id);
            if (!el) return;
            el.addEventListener('input', () => {
                el.value = String(el.value || '').toLowerCase();
                _topicMutationPreviewState = null;
            });
        });
        const tmNewDestinationCategory = document.getElementById('tmNewDestinationCategory');
        if (tmNewDestinationCategory) {
            tmNewDestinationCategory.addEventListener('focus', () => tmNewDestinationCategory.blur());
        }
        document.getElementById('btnApplyTopicMutation').addEventListener('click', _topicMutationApplyRequest);
        $('#topicMutationModal').on('hidden.bs.modal', function() {
            _topicMutationReset('rename');
        });

        document.getElementById('btnCreateTopicSubtopic').addEventListener('click', async () => {
            const categoryKey = document.getElementById('newTopicCategory').value.trim().toLowerCase();
            const subKey = document.getElementById('newTopicSubKey').value.trim().toLowerCase();
            const topicDescription = document.getElementById('newTopicDescription').value.trim();
            const categoryDescription = document.getElementById('newTopicCategoryDescription').value.trim();
            const seedCategoryKey = document.getElementById('newTopicSeedCategory').value.trim().toLowerCase();
            const searchTermsText = document.getElementById('newTopicSearchTerms')?.value || '';
            const topicGuidance = _getTopicGuidanceParamsFromForm(_topicGuidanceFieldIds.addTopic);

            if (!/^[a-z0-9_-]+$/.test(categoryKey)) {
                alert('Category key is required and must use lowercase letters, numbers, underscore, or hyphen.');
                return;
            }
            if (!/^[a-z0-9_-]+$/.test(subKey)) {
                alert('Subtopic is required and must use lowercase letters, numbers, underscore, or hyphen.');
                return;
            }
            if (!topicDescription) {
                alert('Topic description is required.');
                return;
            }
            const minWords = Number(topicGuidance.target_length_words_min || 0);
            const maxWords = Number(topicGuidance.target_length_words_max || 0);
            if (minWords > 0 && maxWords > 0 && minWords > maxWords) {
                alert('Min words cannot be greater than max words.');
                return;
            }

            const topicKey = `${categoryKey}/${subKey}`;
            const ok = confirm(
                `Create new Topic/Subtopic ${topicKey}?\n\n` +
                `This updates manifest taxonomy (system-wide) and may update adaptive topic catalog guidance.`
            );
            if (!ok) return;

            const btn = document.getElementById('btnCreateTopicSubtopic');
            btn.disabled = true;
            btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Working…';

            try {
                const payload = {
                    category_key: categoryKey,
                    sub_key: subKey,
                    topic_description: topicDescription,
                    category_description: categoryDescription,
                    seed_category_key: seedCategoryKey,
                };
                // Add curated search terms if provided
                if (searchTermsText.trim()) {
                    const searchTerms = _splitLinesToList(searchTermsText);
                    if (searchTerms.length) payload.search_terms = searchTerms;
                }
                Object.assign(payload, topicGuidance);

                const created = await call('createTopicSubtopic', payload);
                $('#addTopicSubtopicModal').modal('hide');

                // A topic with no curated terms searches on its own name, so a failure to draft
                // them has to be said out loud rather than left for discovery to run into.
                const termsStatus = String(created?.search_terms_status || '');
                if (termsStatus === 'failed') {
                    alert('Topic created, but its search terms were not saved.\n\n' +
                        String(created?.search_terms_note || '') +
                        '\n\nUntil terms are added, source discovery for this topic will search on its name and description.');
                } else if (termsStatus === 'drafted') {
                    const drafted = Array.isArray(created?.search_terms) ? created.search_terms : [];
                    alert('Topic created. ' + drafted.length + ' search terms were drafted for it:\n\n' +
                        drafted.map(t => '  • ' + t).join('\n') +
                        '\n\nReview them in Language Synthesis Guidance for this topic.');
                }

                // Refresh active views that depend on manifest taxonomy.
                coverageLoaded = false;
                try {
                    if (document.querySelector('#tab-coverage.active, #tab-coverage.show')) {
                        await loadCoverage();
                    }
                } catch (_) {}

                // Force-refresh Topics table data and option lists after add.
                try {
                    if (_ecState) {
                        _ecState.initialised = false;
                    }
                    const topicJ = String((_ecState && _ecState.jurisdiction) || _previewJurisdiction || '').trim();
                    if (topicJ) {
                        await ecLoadContentGrid(topicJ);
                    } else {
                        await ecLoadJurisdictions();
                    }
                    _topicMutationRefreshOptions();
                    if (typeof _renderEcGrid === 'function') {
                        _renderEcGrid();
                    }
                } catch (_) {}

                await _showPostChangeUpdatePrompt('Add Topic/Subtopic');
            } catch (e) {
                alert(_friendlyActionError('create_topic_subtopic', e.message));
            } finally {
                btn.disabled = false;
                btn.innerHTML = '<i class="fa fa-plus"></i> Create';
            }
        });

        document.getElementById('btnCreateJurisdiction').addEventListener('click', async () => {
            const cSel = document.getElementById('newJCountrySelect').value;
            const sSel = document.getElementById('newJSubdivisionSelect').value;
            const cNewCode = document.getElementById('newJCountryNewCode').value.trim().toLowerCase();
            const cNewLabel = document.getElementById('newJCountryNewLabel').value.trim();
            const sNewCode = document.getElementById('newJSubdivisionNewCode').value.trim().toLowerCase();
            const sNewLabel = document.getElementById('newJSubdivisionNewLabel').value.trim();
            const sNewIso = document.getElementById('newJSubdivisionNewIso').value.trim().toUpperCase();
            const label = document.getElementById('newJLabel').value.trim();
            const layer = document.getElementById('newJLayer').value;
            const seed = document.getElementById('newJSeed').value;

            // Resolve final country/region codes
            const countryCode = (cSel === SENTINEL_NEW) ? cNewCode : cSel;
            const regionCode = (sSel === SENTINEL_NEW) ? sNewCode : sSel;

            // ---- Validation ----
            if (!countryCode) {
                alert('Please select a country (or add a new one).');
                return;
            }
            if (cSel === SENTINEL_NEW) {
                if (!/^[a-z]{2}$/.test(countryCode)) {
                    alert('New country code must be exactly 2 letters (ISO 3166-1 alpha-2), e.g. "it".');
                    return;
                }
                if (!cNewLabel) {
                    alert('Please provide the new country\'s display name.');
                    return;
                }
            }
            if (!regionCode) {
                alert('Please select a region (or choose "Country-level fallback").');
                return;
            }
            if (sSel === SENTINEL_NEW) {
                if (!/^[a-z0-9]{1,4}$/.test(regionCode)) {
                    alert('New region code must be 1–4 letters or digits, e.g. "lz".');
                    return;
                }
                if (!sNewLabel) {
                    alert('Please provide the new region\'s display name.');
                    return;
                }
                if (sNewIso && !/^[A-Z]{2}-[A-Z0-9]{1,4}$/.test(sNewIso)) {
                    alert('ISO 3166-2 must look like "US-CA" or "SA-01". Leave blank to skip.');
                    return;
                }
            }

            // ---- Confirm registry changes (country additions are kit-wide) ----
            const willAddCountry = (cSel === SENTINEL_NEW);
            const willAddSub = (sSel === SENTINEL_NEW);
            if (willAddCountry) {
                const ok = confirm(
                    `Add new country "${cNewLabel}" (${countryCode}) to the registry?\n\n` +
                    `This change is system-wide and visible to every user. It will be audit-logged.`
                );
                if (!ok) return;
            }

            const jKey = `${countryCode}/${regionCode}`;
            const btn = document.getElementById('btnCreateJurisdiction');
            btn.disabled = true;
            btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Working…';

            try {
                // Step 1: register (if needed). Auto-syncs profile form dropdowns.
                if (willAddCountry || willAddSub) {
                    await call('registerJurisdiction', {
                        country_code: countryCode,
                        country_label: willAddCountry ? cNewLabel : '',
                        subdivision_code: willAddSub ? regionCode : '',
                        subdivision_label: willAddSub ? sNewLabel : '',
                        iso_3166_2: willAddSub ? sNewIso : '',
                    });
                }

                // Step 2: create the legal-package content folder.
                await call('createJurisdiction', {
                    jurisdiction: jKey,
                    label,
                    layer,
                    seed_from: seed,
                });

                $('#addJurisdictionModal').modal('hide');
                coverageLoaded = false;
                loadReviewStatus();
                const sourcesTab = document.querySelector('#lpTabs a[href="#tab-review"]');
                if (sourcesTab && window.jQuery) {
                    window.jQuery(sourcesTab).tab('show');
                }
                await runRolloutArtifactsUpdate(document.getElementById('btnRegenerateRollout'));
            } catch (e) {
                alert(_friendlyActionError('create_jurisdiction', e.message));
            } finally {
                btn.disabled = false;
                btn.innerHTML = '<i class="fa fa-plus"></i> Create';
            }
        });

        // -- TAB CHANGE WIRING -----------------------------------------------------
        $('#lpTabs a[data-toggle="tab"][title]').tooltip({
            container: 'body',
            trigger: 'hover focus',
            placement: 'bottom',
            delay: {
                show: 350,
                hide: 120
            },
            template: '<div class="tooltip lpkg-tab-tooltip" role="tooltip"><div class="arrow"></div><div class="tooltip-inner"></div></div>'
        });

        // NOTE: keep '#tab-coverage' loader branch until Coverage Matrix is fully removed.
        // The tab button may be hidden via $show_coverage_matrix_tab, but this branch and
        // related functions remain intentionally for soft-deprecation rollback safety.
        $('#lpTabs a[data-toggle="tab"]').on('shown.bs.tab', function(e) {
            const target = e.target.getAttribute('href');
            if (target) {
                _setAdminPref('lpActiveTab', target);
            }
            // A framed source is a Sources-tab concept; leaving it is "another level".
            if (target !== '#tab-sources') _srcClearJumpHighlight();
            if (target === '#tab-coverage') loadCoverage();
            else if (target === '#tab-review') {
                loadAIPhase0Status();
                loadReviewStatus();
                const pickedInTopics = _ecJurisdictionPickedInTopics ? String(_ecState.jurisdiction || '') : '';
                _ecJurisdictionPickedInTopics = false;
                const resume = pickedInTopics || _srcDetailJurisdiction;
                if (resume) openJurisdictionInSources(resume);
            } else if (target === '#tab-edit-content') {
                ecInitTab();
                if (_ecPendingJurisdiction && _ecSelectJurisdiction(_ecPendingJurisdiction)) _ecPendingJurisdiction = '';
            } else if (target === '#tab-cache') {
                if (!cacheLoaded) loadCacheStats();
                if (!occurrenceCacheLoaded) loadOccurrenceCacheList();
            } else if (target === '#tab-audit') loadAudit();
            else if (target === '#tab-sources') loadAIPhase0Status();
            else if (target === '#tab-deps') loadDependencyIndex();
        });

        // Initialize Topics tab since it's active on page load
        // (moved after _ecState declaration below)

        // =====================================================================
        // EDIT CONTENT TAB — mode controls + grid (Steps 1+; see SKILL plan)
        // =====================================================================
        const HAS_SYSTEM_LEGAL = <?php echo $has_system_legal_maint ? 'true' : 'false'; ?>;
        const _ecAuthoritativeVariableGroups = <?php echo $ecVariableGroupsJson; ?>;
        const _ecState = {
            initialised: false,
            jurisdictions: [],
            jurisdiction: '',
            contentRows: [],
            contentCategories: [],
            contentByLevel: {},
            selectedTopicKey: '',
            depByTopic: new Map(),
            pendingCreate: null,
            pendingFallbackCreate: null,
            editor: null,
            returnToPreviewOnCancel: null,
            suppressReturnOnClose: false,
        };

        // Initialize Topics tab now that _ecState is declared
        ecInitTab();

        function ecUpdateModeBadge() {
            const authorLevel = document.getElementById('ecEditAuthorLevel').checked;
            const aiReview = document.getElementById('ecAIReview').checked;
            const layerLabel = authorLevel ? 'Author Override' : 'System';
            const flowLabel = aiReview ? 'AI Review &amp; Edit' : 'Direct Edit';
            const badge = document.getElementById('ecModeBadge');
            badge.innerHTML = 'Mode: ' + layerLabel + ' &middot; ' + flowLabel;
            badge.className = 'badge ' + (authorLevel ? 'badge-warning' : 'badge-info');
            badge.style.fontSize = '0.9em';
            badge.style.padding = '6px 10px';

            const hint = document.getElementById('ecEditAuthorLevelHint');
            if (hint) hint.textContent = authorLevel ?
                '(checked = edit Author overrides only)' :
                '(unchecked = edit System base)';
        }

        function ecInitTab() {
            if (_ecState.initialised) {
                _ecUpdateTemplateLabels();
                _renderEcGrid();
                return;
            }
            _ecState.initialised = true;

            // Restore sticky preferences.
            const aiReviewPref = _getAdminPref('ecAIReview', null);
            if (aiReviewPref !== null) {
                document.getElementById('ecAIReview').checked = !!aiReviewPref;
            } else {
                try {
                    const legacy = localStorage.getItem('ecAIReview');
                    if (legacy === '1') document.getElementById('ecAIReview').checked = true;
                } catch (e) {
                    /* localStorage unavailable — ignore */
                }
            }

            const authorLevelPref = _getAdminPref('ecEditAuthorLevel', null);
            if (authorLevelPref !== null) {
                document.getElementById('ecEditAuthorLevel').checked = !!authorLevelPref;
            }

            // If the user lacks system-legal permission, force Author-level on
            // and disable the toggle.
            if (!HAS_SYSTEM_LEGAL) {
                const cb = document.getElementById('ecEditAuthorLevel');
                cb.checked = true;
                cb.disabled = true;
                cb.parentElement.setAttribute(
                    'title',
                    'You have author-level permission only. System editing requires additional access.'
                );
            }

            // Wire mode controls.
            document.getElementById('ecEditAuthorLevel').addEventListener('change', function(e) {
                const goingToAuthor = e.target.checked;
                const msg = goingToAuthor ?
                    'Switch to Author Override mode?\n\n' +
                    'Edits will create or modify author-layer overrides only and will not affect ' +
                    'system base content.' :
                    'Switch to System mode?\n\n' +
                    'Edits will modify system base content directly. This requires system ' +
                    'maintenance permission and is visible to all users.';
                if (!confirm(msg)) {
                    // Revert without re-firing change.
                    e.target.checked = !goingToAuthor;
                    return;
                }
                if (!goingToAuthor && !HAS_SYSTEM_LEGAL) {
                    alert('You do not have system maintenance permission. Staying in Author Override mode.');
                    e.target.checked = true;
                }
                _setAdminPref('ecEditAuthorLevel', !!e.target.checked);
                ecUpdateModeBadge();
            });
            document.getElementById('ecAIReview').addEventListener('change', function(e) {
                _setAdminPref('ecAIReview', !!e.target.checked);
                try {
                    localStorage.setItem('ecAIReview', e.target.checked ? '1' : '0');
                } catch (err) {}
                ecUpdateModeBadge();
            });

            ecUpdateModeBadge();
            applyControlTooltips(document.getElementById('tab-edit-content'));

            // Initialize jurisdiction context for level display.
            ecLoadJurisdictions();
        }

        function _ecPickSpecificJurisdiction(list, ownKey) {
            const validKeys = new Set((list || []).map(j => j && j.key).filter(Boolean));
            if (ownKey && validKeys.has(ownKey) && !String(ownKey).endsWith('/default')) {
                return ownKey;
            }

            const firstSpecific = (list || []).find(j => {
                const key = j && j.key ? String(j.key) : '';
                return key && !key.endsWith('/default');
            });
            if (firstSpecific && firstSpecific.key) return String(firstSpecific.key);

            return (list && list.length && list[0].key) ? String(list[0].key) : '';
        }

        // Applies a jurisdiction to the Topics tab. False when Topics has not loaded its list yet
        // or the key is not in it; ecLoadJurisdictions() then picks it up from the saved preference.
        function _ecSelectJurisdiction(jKey) {
            const next = String(jKey || '').trim();
            if (!next) return false;
            if (next === _ecState.jurisdiction) return true;
            if (!(_ecState.jurisdictions || []).some(j => String(j && j.key || '') === next)) return false;
            _ecState.jurisdiction = next;
            _previewJurisdiction = next;
            _setAdminPref('ecJurisdiction', next);
            _ecSyncLevelLabels(next);
            _ecSyncSynthesisLevelCheckboxes(next);
            ecLoadContentGrid(next);
            _ecRenderLanguageSynthesisHost();
            return true;
        }

        async function ecLoadJurisdictions() {
            try {
                const stateAbbr = getCurrentUserStateAbbr();
                const data = await call('listJurisdictions', {
                    state_abbr: stateAbbr
                });
                const list = (data.jurisdictions || []).slice();
                _ecState.jurisdictions = list;
                if (list.length) {
                    const storedJurisdiction = String(_getAdminPref('ecJurisdiction', '') || '').trim();
                    const validStored = storedJurisdiction && list.some(j => String(j?.key || '') === storedJurisdiction && !String(j?.key || '').endsWith('/default'));
                    _ecState.jurisdiction = validStored ? storedJurisdiction : _ecPickSpecificJurisdiction(list, data.own ? String(data.own) : '');
                    _previewJurisdiction = _ecState.jurisdiction || _previewJurisdiction;
                    renderInitializedJurisdictionIndicator(_previewJurisdiction, list);
                    _ecPopulateJurisdictionSelector();
                    _ecSyncLevelLabels(_ecState.jurisdiction);
                    _ecSyncSynthesisLevelCheckboxes(_ecState.jurisdiction);
                    ecLoadContentGrid(_ecState.jurisdiction);
                    _ecRenderLanguageSynthesisHost();
                }
            } catch (e) {
                document.getElementById('ecGridWrap').innerHTML =
                    '<div class="alert alert-danger">Failed to load jurisdictions: ' + escapeHtml(e.message || String(e)) + '</div>';
            }
        }

        // -- Language Synthesis (Topics tab) ---------------------------------------
        // Generating AI-drafted Adaptive Topic text and reviewing/approving it are
        // distinct concerns from checking source relevance (Sources tab, fast,
        // no AI). This section wires the Topics tab's "Generate Jurisdiction-
        // aligned Language" / "View Language Review" controls to the existing,
        // jurisdiction-keyed synthesis + review machinery (_runSynthesisPass,
        // _toggleCheckPanel, _renderCheckPanelContent), reusing it rather than
        // duplicating it.
        function _ecCurrentSynthesisJurisdiction() {
            return String((_ecState && _ecState.jurisdiction) || _previewJurisdiction || '').trim();
        }

        // Collapsed by default so this panel (a distinct AI-generation concern) never visually
        // separates the table's own display/filter selectors from the table itself.
        function _ecToggleLangSynthesisCollapse(forceExpanded) {
            const body = document.getElementById('ecLangSynthesisBody');
            const caret = document.getElementById('ecLangSynthesisCaret');
            if (!body || !caret) return;
            const expand = typeof forceExpanded === 'boolean' ? forceExpanded : (body.style.display === 'none');
            body.style.display = expand ? 'block' : 'none';
            caret.classList.toggle('fa-caret-right', !expand);
            caret.classList.toggle('fa-caret-down', expand);
            _setAdminPref('ecLangSynthesisExpanded', expand);
        }

        // The applicable jurisdiction levels for the selected "Working jurisdiction", with
        // N/A sentinels and duplicate keys removed. Each level keeps its own records file, so
        // the review panel renders one section per level rather than one jurisdiction at a time.
        function _ecReviewLevelDefs(onlyKeys = null) {
            const specificJKey = _ecCurrentSynthesisJurisdiction();
            if (!specificJKey) return [];
            const allowed = Array.isArray(onlyKeys) ? new Set(onlyKeys.map(key => String(key || '').trim()).filter(Boolean)) : null;
            const seen = new Set();
            return _ecAllLevelDefs(specificJKey).filter(level => {
                const key = String(level.key || '').trim();
                if (!key || key === 'none/none' || seen.has(key)) return false;
                if (allowed && !allowed.has(key)) return false;
                seen.add(key);
                return true;
            });
        }

        function _ecRenderLanguageSynthesisHost(onlyKeys = null, source = 'review') {
            const hostWrap = document.getElementById('ecLangCheckPanelHostWrap');
            if (!hostWrap) return [];
            const noteEl = document.getElementById('ecLangReviewTargetNote');
            const levels = _ecReviewLevelDefs(onlyKeys);
            if (!levels.length) {
                hostWrap.innerHTML = '';
                hostWrap.dataset.levelSignature = '';
                if (noteEl) noteEl.textContent = '';
                return [];
            }
            if (noteEl) {
                const subject = source === 'generate' ?
                    ('Showing results for ' + levels.length + ' selected jurisdiction level' + (levels.length === 1 ? '' : 's') + '.') :
                    ('Reviewing all ' + levels.length + ' jurisdiction levels, most local first.');
                noteEl.textContent = subject + ' Each section below is a separate record set; accepting a draft writes to that level\u2019s Adaptive Topic file. ' +
                    'Sections needing action open automatically; click a heading to expand or collapse it.';
            }

            // Same tier names and colors as the Coverage legend and the Adaptive Topic level
            // preview buttons, so a stacked section is identifiable at a glance.
            const tierNameById = {
                specific: 'Local jurisdiction',
                us_default: 'Nation default',
                global_default: 'Global default',
            };
            const colorClassById = {
                specific: 'level-local',
                us_default: 'level-us-default',
                global_default: 'level-global-default',
            };

            // Rebuilding orphans panels already moved into these hosts, so only rebuild when
            // the set of levels actually changes.
            const signature = source + '|' + levels.map(level => level.key).join('|');
            if (hostWrap.dataset.levelSignature !== signature) {
                hostWrap.innerHTML = levels.map(level => {
                    const safeId = _safeId(level.key);
                    const colorClass = colorClassById[level.id] || 'level-local';
                    const tierName = tierNameById[level.id] || level.id;
                    const placeName = String(level.label || '').trim();
                    const placeHtml = (placeName && placeName !== tierName) ?
                        ('<span>' + escapeHtml(placeName) + '</span>') : '';
                    return '<div class="ec-review-level ' + colorClass + '">' +
                        '<div class="ec-review-level-head" onclick="_ecToggleReviewLevel(\'' + level.key + '\')">' +
                        '<i class="fa fa-caret-right ec-review-level-caret" id="ec-review-caret-' + safeId + '"></i>' +
                        '<span class="ec-review-level-chip ' + colorClass + '"></span>' +
                        '<span class="ec-review-level-tier">' + escapeHtml(tierName) + '</span>' +
                        placeHtml +
                        '<span class="ec-review-level-key">' + escapeHtml(level.key) + '</span>' +
                        '<span class="ec-review-level-summary text-muted" id="ec-review-summary-' + safeId + '"></span>' +
                        '</div>' +
                        '<div class="ec-review-level-body" id="ec-review-body-' + safeId + '" style="display:none">' +
                        '<div id="ec-review-outcome-' + safeId + '"></div>' +
                        '<div id="check-panel-host-' + safeId + '"></div></div>' +
                        '</div>';
                }).join('');
                hostWrap.dataset.levelSignature = signature;
            }
            return levels;
        }

        // Clicking a section header only toggles CSS display — it must also make sure that
        // level's panel content has actually been loaded at least once, since a level the
        // operator never opened via "View Language Review" or "Generate" this session has an
        // empty, never-populated panel underneath (expanding it would otherwise reveal nothing).
        async function _ecToggleReviewLevel(jKey, forceExpanded) {
            const safeId = _safeId(jKey);
            const body = document.getElementById('ec-review-body-' + safeId);
            const caret = document.getElementById('ec-review-caret-' + safeId);
            if (!body || !caret) return;
            const expand = typeof forceExpanded === 'boolean' ? forceExpanded : (body.style.display === 'none');
            body.style.display = expand ? 'block' : 'none';
            caret.classList.toggle('fa-caret-right', !expand);
            caret.classList.toggle('fa-caret-down', expand);
            if (expand) {
                const state = _srcAccordionState[jKey] || (_srcAccordionState[jKey] = {});
                if (!state.checkRun) {
                    await _ecEnsureLanguageSynthesisScaffolding(jKey);
                    await _showCheckPanel(jKey, false);
                    _ecUpdateReviewLevelSummary(jKey);
                }
            }
        }

        function _ecSetSynthesisOutcome(jKey, outcome) {
            const state = _srcAccordionState[jKey] || (_srcAccordionState[jKey] = {});
            state.synthesisOutcome = Object.assign({
                jurisdiction: jKey,
                ok: false,
                generatedCount: 0,
                reasonCode: 'unknown',
                severity: 'warning',
                message: '',
                updatedAt: new Date().toISOString(),
            }, outcome || {});
            _ecUpdateReviewLevelSummary(jKey);
            return state.synthesisOutcome;
        }

        function _ecSynthesisOutcome(jKey) {
            return (_srcAccordionState[jKey] || {}).synthesisOutcome || null;
        }

        function _ecSynthesisOutcomeTitle(outcome) {
            const code = String(outcome && outcome.reasonCode || 'unknown');
            const titles = {
                already_running: 'Skipped: another check is already running',
                no_sources: 'No review item generated: no sources configured',
                ai_not_configured: 'No review item generated: AI is not configured',
                ai_status_check_failed: 'No review item generated: AI configuration could not be verified',
                operator_cancelled: 'Generation cancelled',
                cached_result: 'No new AI request: existing result reused',
                no_records_created: 'No review item generated',
                idle_timeout: 'Generation paused: no progress detected',
                absolute_timeout: 'Generation paused: time limit reached',
                request_failed: 'No review item generated: request failed',
                unknown: 'No synthesis result was returned',
            };
            return titles[code] || titles.unknown;
        }

        function _ecSynthesisOutcomeDetail(outcome) {
            if (!outcome) return '';
            const code = String(outcome.reasonCode || 'unknown');
            if (code === 'no_records_created') {
                return 'The server completed the run but created no Language Review record for this level. Most often this means there is no resolvable Adaptive Topic file for the selected scope, or the selected topic was filtered out before synthesis.';
            }
            if (code === 'cached_result') {
                return 'The app reused an existing result for this level because the current Adaptive Topic still matches the text reviewed or activated by that run. Use Force regenerate if you need a fresh draft from the current sources and guidance.';
            }
            return String(outcome.message || '').trim();
        }

        function _ecRenderReviewLevelOutcome(jKey, info) {
            const outcomeEl = document.getElementById('ec-review-outcome-' + _safeId(jKey));
            if (!outcomeEl) return;
            const outcome = _ecSynthesisOutcome(jKey);
            const hasRecords = info && Number(info.total || 0) > 0;
            if (!outcome && hasRecords) {
                outcomeEl.innerHTML = '';
                return;
            }
            if (!outcome && !hasRecords) {
                outcomeEl.innerHTML = '<div class="ec-review-level-outcome">' +
                    '<strong>No review records found for this level.</strong><br>' +
                    'Run Generate Jurisdiction-aligned Language for this scope, or check that the level has configured sources and a resolvable Adaptive Topic file.' +
                    '</div>';
                return;
            }
            const generatedCount = Number(outcome.generatedCount || 0);
            const showNotice = !outcome.ok || generatedCount === 0 || outcome.reasonCode === 'cached_result';
            if (!showNotice) {
                outcomeEl.innerHTML = '';
                return;
            }
            const severity = String(outcome.severity || 'warning') === 'error' ? 'error' : (String(outcome.severity || '') === 'info' ? 'info' : '');
            const detail = _ecSynthesisOutcomeDetail(outcome);
            outcomeEl.innerHTML = '<div class="ec-review-level-outcome ' + severity + '">' +
                '<strong>' + escapeHtml(_ecSynthesisOutcomeTitle(outcome)) + '</strong>' +
                (detail ? '<br>' + escapeHtml(detail) : '') +
                '</div>';
        }

        // A level still needs the operator while any synthesis record is pending review, or is
        // approved but not yet written to the canonical file (accepted && !auto_applied).
        function _ecReviewLevelAttention(jKey) {
            const records = (_srcAccordionState[jKey] || {}).checkPanelRecords || [];
            const counts = {
                pending: 0,
                readyToActivate: 0,
                activated: 0,
                rejected: 0,
            };
            records.forEach(record => {
                if (String(record && record.record_stage || 'synthesis') === 'evidence') return;
                const decision = String(record && record.decision || '');
                const accepted = decision === 'accepted' || decision === 'accepted_with_edits';
                if (decision === 'deferred') counts.pending++;
                else if (accepted && !record.auto_applied) counts.readyToActivate++;
                else if (accepted) counts.activated++;
                else if (decision === 'rejected') counts.rejected++;
            });
            counts.total = counts.pending + counts.readyToActivate + counts.activated + counts.rejected;
            const outcome = _ecSynthesisOutcome(jKey);
            counts.needsAttention = (counts.pending + counts.readyToActivate) > 0 ||
                (!!outcome && !outcome.ok && Number(outcome.generatedCount || 0) === 0);
            return counts;
        }

        function _ecUpdateReviewLevelSummary(jKey, source = null) {
            const state = _srcAccordionState[jKey] || (_srcAccordionState[jKey] = {});
            const summaryMode = source || state.reviewSummaryMode || 'review';
            const info = _ecReviewLevelAttention(jKey);
            const summaryEl = document.getElementById('ec-review-summary-' + _safeId(jKey));
            if (summaryEl) {
                const parts = [];
                const outcome = _ecSynthesisOutcome(jKey);
                const cachedGenerateResult = summaryMode === 'generate' && outcome && outcome.reasonCode === 'cached_result';
                if (outcome && (!outcome.ok || outcome.reasonCode === 'cached_result')) {
                    parts.push(_ecSynthesisOutcomeTitle(outcome));
                }
                if (!cachedGenerateResult) {
                    if (info.pending) parts.push(info.pending + ' pending review');
                    if (info.readyToActivate) parts.push(info.readyToActivate + ' approved, not yet activated');
                    if (info.activated) parts.push(info.activated + ' activated');
                    if (info.rejected) parts.push(info.rejected + ' rejected');
                }
                summaryEl.textContent = info.total === 0 ? (parts[0] || 'No review records') : parts.join('  \u00b7  ');
                let summaryState = 'complete';
                if (outcome && String(outcome.severity || '') === 'error') {
                    summaryState = 'error';
                } else if (cachedGenerateResult) {
                    summaryState = 'cached';
                } else if (info.needsAttention) {
                    summaryState = 'action-needed';
                } else if (outcome && outcome.reasonCode === 'cached_result') {
                    summaryState = 'cached';
                }
                summaryEl.className = 'ec-review-level-summary ' + summaryState;
            }
            _ecRenderReviewLevelOutcome(jKey, info);
            return info;
        }

        function _ecApplyReviewLevelAttention(jKey) {
            const info = _ecUpdateReviewLevelSummary(jKey);
            _ecToggleReviewLevel(jKey, info.needsAttention);
            return info;
        }

        // Sequential, not parallel: _ecEnsureLanguageSynthesisScaffolding re-renders the shared
        // Sources accordion, so each level's panel must be moved into its host before the next
        // level's scaffolding pass runs.
        async function _ecShowAllReviewLevels(scrollToFirst = false, onlyKeys = null, source = 'review') {
            const levels = _ecRenderLanguageSynthesisHost(onlyKeys, source);
            let scrollTarget = null;
            let anyNeedsAttention = false;
            for (const level of levels) {
                const state = _srcAccordionState[level.key] || (_srcAccordionState[level.key] = {});
                state.reviewSummaryMode = source;
                // A cached ("no new AI request") outcome means nothing changed on THIS call, but
                // an already-accepted record from a prior run may still be sitting there unread
                // and not yet activated. Always load/scaffold the panel so that record is visible
                // and actionable; only the auto-open/summary noise is suppressed for cache hits.
                await _ecEnsureLanguageSynthesisScaffolding(level.key);
                await _showCheckPanel(level.key, false);
                const info = _ecUpdateReviewLevelSummary(level.key, source);
                const shouldOpen = info.needsAttention;
                _ecToggleReviewLevel(level.key, shouldOpen);
                if (shouldOpen) {
                    anyNeedsAttention = true;
                    if (!scrollTarget) {
                        scrollTarget = document.getElementById('ec-review-body-' + _safeId(level.key));
                    }
                }
            }
            // Nothing outstanding anywhere would otherwise leave every section collapsed,
            // making the button look inert.
            if (!anyNeedsAttention && source !== 'generate') {
                levels.forEach(level => _ecToggleReviewLevel(level.key, true));
            }
            if (scrollToFirst && scrollTarget) {
                scrollTarget.scrollIntoView({
                    behavior: 'smooth',
                    block: 'nearest'
                });
            }
        }

        function _ecReviewLevelBodies() {
            const hostWrap = document.getElementById('ecLangCheckPanelHostWrap');
            if (!hostWrap) return [];
            return Array.from(hostWrap.querySelectorAll('.ec-review-level-body'));
        }

        // The synthesis/review machinery (_renderCheckPanelContent,
        // _toggleCheckPanel) relies on a hidden panel element and per-source
        // result hosts that are normally created when a jurisdiction's Sources
        // accordion entry is rendered. Ensure that scaffolding exists for this
        // jurisdiction even if the user has never opened it in the Sources tab.
        async function _ecEnsureLanguageSynthesisScaffolding(jKey) {
            const safeId = _safeId(jKey);
            // The panel element can also be missing after the review host was rebuilt, even
            // though the accordion body still exists.
            if (!document.getElementById(safeId + '-body') || !document.getElementById('check-panel-' + safeId)) {
                const filterInput = document.getElementById('sourcesFilter');
                const previousFilter = filterInput ? filterInput.value : '';
                if (filterInput) filterInput.value = jKey;
                renderSourcesAccordion();
                if (filterInput) filterInput.value = previousFilter;
            }
            if (!_srcAccordionState[jKey] || !Array.isArray(_srcAccordionState[jKey].sources)) {
                await _loadJurisdictionSources(jKey);
            }
        }

        function _ecCurrentSynthesisScope() {
            return String(document.getElementById('ecSynthesisScope')?.value || 'all').trim();
        }

        // Multi-select: the operator can Cmd/Ctrl-click (or Shift-click for a range) to pick
        // several Topics or Topic/Subtopics at once instead of running Generate once per item.
        function _ecCurrentSynthesisTargets() {
            const el = document.getElementById('ecSynthesisTarget');
            if (!el) return [];
            return Array.from(el.selectedOptions || [])
                .map(o => String(o.value || '').trim())
                .filter(Boolean);
        }

        function _ecSynthesisScopeLabel(scope, targets) {
            const s = String(scope || 'all').trim();
            const list = Array.isArray(targets) ? targets.filter(Boolean) : (String(targets || '').trim() ? [String(targets).trim()] : []);
            if (s === 'topic') {
                if (list.length === 0) return 'Topic';
                if (list.length === 1) return 'Topic: ' + list[0];
                return list.length + ' Topics: ' + list.join(', ');
            }
            if (s === 'topic_key') {
                if (list.length === 0) return 'Topic/Subtopic';
                if (list.length === 1) return 'Topic/Subtopic: ' + list[0];
                return list.length + ' Topic/Subtopics: ' + list.join(', ');
            }
            return 'All Topic/Subtopics';
        }

        function _ecRefreshSynthesisScopeControls() {
            const scopeSel = document.getElementById('ecSynthesisScope');
            const targetSel = document.getElementById('ecSynthesisTarget');
            const summaryEl = document.getElementById('ecSynthesisScopeSummary');
            if (!scopeSel || !targetSel) return;

            const scope = _ecCurrentSynthesisScope();
            const rows = _ecSortRowsForDisplay(_ecFilteredRows());
            const total = rows.length;

            const setSummary = (text) => {
                if (summaryEl) summaryEl.textContent = text;
            };

            if (scope === 'all') {
                targetSel.style.display = 'none';
                targetSel.innerHTML = '<option value="">Select…</option>';
                setSummary('Scope: All (' + total + ' Topic/Subtopics)');
                return;
            }

            targetSel.style.display = '';
            const currentSelected = _ecCurrentSynthesisTargets();
            const storedTargets = Array.isArray(_getAdminPref('ecSynthesisTarget', null)) ? _getAdminPref('ecSynthesisTarget', []) : [];
            const wanted = new Set((currentSelected.length ? currentSelected : storedTargets).map(v => String(v || '')));

            if (scope === 'topic') {
                const topics = Array.from(new Set(rows.map(r => String(r?.category || '').trim()).filter(Boolean))).sort((a, b) => a.localeCompare(b));
                let html = '';
                for (const t of topics) {
                    html += '<option value="' + escapeHtml(t) + '"' + (wanted.has(t) ? ' selected' : '') + '>' + escapeHtml(t) + '</option>';
                }
                targetSel.innerHTML = html;
                const selectedTopics = _ecCurrentSynthesisTargets();
                if (selectedTopics.length === 0) {
                    setSummary('Scope: Topic (select one or more topics)');
                } else {
                    const topicCount = rows.filter(r => selectedTopics.includes(String(r?.category || '').trim())).length;
                    setSummary('Scope: ' + _ecSynthesisScopeLabel('topic', selectedTopics) + ' (' + topicCount + ' Topic/Subtopics)');
                }
                return;
            }

            let html = '';
            for (const row of rows) {
                const key = String(row?.topic_key || '').trim();
                if (!key) continue;
                html += '<option value="' + escapeHtml(key) + '"' + (wanted.has(key) ? ' selected' : '') + '>' + escapeHtml(key) + '</option>';
            }
            targetSel.innerHTML = html;
            const selectedKeys = _ecCurrentSynthesisTargets();
            if (selectedKeys.length === 0) {
                setSummary('Scope: Topic/Subtopic (select one or more)');
            } else {
                setSummary('Scope: ' + _ecSynthesisScopeLabel('topic_key', selectedKeys));
            }
        }

        async function _sourceVerificationGapsForSynthesis(levelKeys) {
            const layer = document.getElementById('sourcesLayer')?.value === 'author' ? 'author' : 'system';
            const gaps = [];

            for (const levelKey of levelKeys) {
                let sources = [];
                try {
                    const rulesData = await call('getRulesJson', {
                        jurisdiction: levelKey,
                        layer
                    });
                    const rules = rulesData && rulesData.rules ? rulesData.rules : {};
                    sources = Array.isArray(rules.sources) ? rules.sources : [];
                } catch (_) {
                    continue;
                }

                if (sources.length === 0) continue;

                const evidenceSourceIndexes = new Set();
                try {
                    const checkData = await call('getCheckResults', {
                        jurisdiction: levelKey,
                        layer,
                        context_key: _getCheckContextKey(levelKey),
                        limit: 1000
                    });
                    const records = checkData && Array.isArray(checkData.records) ? checkData.records : [];
                    records.forEach(record => {
                        if (String(record && record.record_stage || '') !== 'evidence') return;
                        if (Number.isInteger(record.source_index)) evidenceSourceIndexes.add(record.source_index);
                    });
                } catch (_) {}

                const missingIndexes = [];
                sources.forEach((source, index) => {
                    const method = String(source && source.last_verified_method || '').trim();
                    if (method === 'ai' || evidenceSourceIndexes.has(index)) return;
                    missingIndexes.push(index);
                });

                if (missingIndexes.length > 0) {
                    gaps.push({
                        jurisdiction: levelKey,
                        missing: missingIndexes.length,
                        total: sources.length
                    });
                }
            }

            return gaps;
        }

        async function _offerSourceVerificationBeforeSynthesis(levelKeys) {
            const gaps = await _sourceVerificationGapsForSynthesis(levelKeys);
            const missingTotal = gaps.reduce((sum, gap) => sum + Number(gap.missing || 0), 0);
            if (missingTotal === 0) return true;

            const detail = gaps.slice(0, 8).map(gap =>
                gap.jurisdiction + ': ' + gap.missing + ' of ' + gap.total + ' source(s) need relevance verification'
            ).join('\n');
            const more = gaps.length > 8 ? '\n…and ' + (gaps.length - 8) + ' more level(s)' : '';
            const runVerification = confirm(
                'Some selected jurisdiction levels have sources that have not run Verify Source Relevance.\n\n' +
                detail + more +
                '\n\nRun Verify All Source Relevance now instead of generating language?\n\n' +
                'OK: run source relevance verification now.\nCancel: continue to the normal Generate confirmation.'
            );

            if (!runVerification) return true;

            for (const gap of gaps) {
                await _ecEnsureLanguageSynthesisScaffolding(gap.jurisdiction);
                await _runJurisdictionCheck(gap.jurisdiction, {
                    skipConfirm: true,
                    suppressAlert: true
                });
            }
            alert('Source relevance verification has finished. Review any results, then run Generate Jurisdiction-aligned Language again.');
            return false;
        }

        async function _ecRunSynthesisForCurrentJurisdiction() {
            const jKey = _ecCurrentSynthesisJurisdiction();
            if (!jKey) {
                alert('Select a jurisdiction first.');
                return;
            }

            const scope = _ecCurrentSynthesisScope();
            // 'all' has no target list; a single empty-string target keeps the loop below uniform.
            const targets = scope === 'all' ? [''] : _ecCurrentSynthesisTargets();
            if (scope !== 'all' && targets.length === 0) {
                alert(scope === 'topic' ? 'Select one or more Topics for synthesis.' : 'Select one or more Topic/Subtopics for synthesis.');
                return;
            }

            const levelKeys = _ecSynthesisLevelKeysToGenerate(jKey);
            if (levelKeys.length === 0) {
                alert('Select at least one jurisdiction level to generate for.');
                return;
            }

            const sourceVerificationReady = await _offerSourceVerificationBeforeSynthesis(levelKeys);
            if (!sourceVerificationReady) return;

            const forceRegenerate = !!document.getElementById('ecForceSynthesis')?.checked;
            const onlyMissingOrStale = !!document.getElementById('ecOnlyMissingOrStale')?.checked;
            const scopeSummary = _ecSynthesisScopeLabel(scope, targets);
            const levelLabels = _ecAllLevelDefs(jKey)
                .filter(level => levelKeys.includes(level.key))
                .map(level => level.label || level.key);
            const runCount = levelKeys.length * targets.length;
            const confirmationText = (forceRegenerate ?
                    'Force regeneration replaces the existing Language Review result for this scope.\n\nScope: ' + scopeSummary + '\n\nThe prior recommended draft will appear as Previous Text in the new review record. Unrelated review records are retained. This makes a new AI request using the guidance currently in effect.' :
                    'Run synthesis pass now?\n\nScope: ' + scopeSummary + '\n\nThis generates draft topic/subtopic language from verified sources in the currently consulted source set.') +
                '\n\nJurisdiction level(s): ' + levelLabels.join(', ') +
                (runCount > 1 ? '\n\nThis runs ' + runCount + ' separate request(s) (one per level per selected item); this confirms all of them at once.' : '') +
                '\n\nContinue?';
            if (!confirm(confirmationText)) {
                console.log('[synthesis] operator cancelled the upfront confirmation for', jKey, levelKeys, targets);
                return;
            }
            console.log('[synthesis] proceeding for jurisdiction', jKey, 'levels:', levelKeys, 'scope:', scope, 'targets:', targets);

            // Runs are per-jurisdiction/per-target; sequential so progress for each is clear, but
            // confirmed once upfront above rather than once per run. suppressAlert=true on every
            // call, since the per-run "Synthesis pass complete" alert would otherwise block the
            // loop (alert() is synchronous) once per checked level/target; the messages are
            // collected and shown as a single summary once everything has run.
            const levelMessages = [];
            const levelLabelByKey = {};
            _ecAllLevelDefs(jKey).forEach(level => {
                levelLabelByKey[level.key] = level.label || level.key;
            });
            try {
                let runIndex = 0;
                let levelIndex = 0;
                for (const levelKey of levelKeys) {
                    levelIndex++;
                    await _ecEnsureLanguageSynthesisScaffolding(levelKey);
                    let targetIndex = 0;
                    for (const target of targets) {
                        targetIndex++;
                        runIndex++;
                        _ecSynthesisBatch = {
                            runIndex,
                            runTotal: runCount,
                            levelIndex,
                            levelTotal: levelKeys.length,
                            levelLabel: levelLabelByKey[levelKey] || levelKey,
                            targetIndex,
                            targetTotal: targets.length,
                        };
                        const tag = levelKey + (target ? ' · ' + target : '');
                        console.log('[synthesis] --- run start ---', tag, runIndex + '/' + runCount);
                        // Each run is isolated: a failure on one must not abandon the runs after it.
                        try {
                            const outcome = await _runSynthesisPass(levelKey, scope, target, forceRegenerate, true, true, onlyMissingOrStale);
                            const message = outcome && outcome.message ? outcome.message : 'No result message returned.';
                            console.log('[synthesis] --- run done ---', tag, '-> outcome:', outcome);
                            levelMessages.push('[' + tag + '] ' + message);
                        } catch (e) {
                            console.error('[synthesis] --- run FAILED ---', tag, e);
                            const message = 'Failed: ' + (e && e.message ? e.message : String(e));
                            _ecSetSynthesisOutcome(levelKey, {
                                ok: false,
                                generatedCount: 0,
                                reasonCode: 'request_failed',
                                severity: 'error',
                                message,
                            });
                            levelMessages.push('[' + tag + '] ' + message);
                        }
                    }
                }
            } finally {
                _ecSynthesisBatch = null;
            }
            console.log('[synthesis] all runs complete. Messages:', levelMessages);
            if (levelMessages.length) {
                alert(levelMessages.join('\n\n'));
            }

            // Open the review panel automatically so results are visible without an extra click.
            await _ecShowAllReviewLevels(true, levelKeys, 'generate');
        }

        async function _ecToggleLanguageReview() {
            if (!_ecCurrentSynthesisJurisdiction()) {
                alert('Select a jurisdiction first.');
                return;
            }
            const bodies = _ecReviewLevelBodies();
            if (bodies.length && bodies.some(body => body.style.display !== 'none')) {
                _ecReviewLevelDefs().forEach(level => _ecToggleReviewLevel(level.key, false));
                return;
            }
            await _ecShowAllReviewLevels(true, null, 'review');
        }

        // Every Generate request (aiCheckStarted/aiCheckCompleted) is recorded in the audit
        // log regardless of whether its records are currently visible in the review panel
        // (e.g. truncated out by the record display limit) — the audit log is the durable
        // record of what was actually produced, for exactly this kind of debugging.
        function _ecViewAuditLogForJurisdiction() {
            const jKey = _ecCurrentSynthesisJurisdiction();
            if (!jKey) {
                alert('Select a jurisdiction first.');
                return;
            }
            const jSel = document.getElementById('auditJurisdiction');
            if (jSel) {
                const hasOption = Array.from(jSel.options || []).some(opt => opt.value === jKey);
                if (hasOption) jSel.value = jKey;
            }
            const tabLink = document.querySelector('#lpTabs a[href="#tab-audit"]');
            if (tabLink) {
                $(tabLink).tab('show');
            }
            loadAudit();
        }

        function _ecPopulateJurisdictionSelector() {
            const sel = document.getElementById('ecJurisdiction');
            if (!sel) return;

            const jurisdictionMap = new Map(((_ecState.jurisdictions || [])
                .filter(j => j && j.key)
                .map(j => [String(j.key), j])));

            const countryNameFromLabel = (labelText, countryCode) => {
                const label = String(labelText || '').trim();
                if (!label) return '';
                const parts = label.split(/\s+[—-]\s+/);
                if (parts.length > 1) {
                    const first = String(parts[0] || '').trim();
                    if (first && first.toLowerCase() !== String(countryCode || '').toLowerCase()) {
                        return first;
                    }
                }
                return '';
            };

            const countryNameForCode = (countryCode) => {
                const code = String(countryCode || '').toLowerCase();
                if (code === 'global') return 'Global';

                const defaultEntry = jurisdictionMap.get(code + '/default');
                const fromDefault = countryNameFromLabel(defaultEntry && defaultEntry.label, code);
                if (fromDefault) return fromDefault;

                for (const [jKey, entry] of jurisdictionMap.entries()) {
                    if (!jKey.startsWith(code + '/')) continue;
                    const fromEntry = countryNameFromLabel(entry && entry.label, code);
                    if (fromEntry) return fromEntry;
                }

                const fallbackMap = {
                    us: 'United States',
                    ca: 'Canada',
                    au: 'Australia',
                    uk: 'United Kingdom'
                };
                if (fallbackMap[code]) return fallbackMap[code];

                // Prefer full country names from ISO code when available.
                try {
                    if (typeof Intl !== 'undefined' && typeof Intl.DisplayNames === 'function') {
                        const regionCode = code === 'uk' ? 'GB' : code.toUpperCase();
                        const display = new Intl.DisplayNames(['en'], {
                            type: 'region'
                        }).of(regionCode);
                        if (display && display !== regionCode) {
                            return display;
                        }
                    }
                } catch (e) {
                    // Ignore and fall back.
                }

                // Last-resort fallback: title-case the code instead of raw uppercase.
                return code ? (code.charAt(0).toUpperCase() + code.slice(1).toLowerCase()) : 'Unknown';
            };

            const optionLabelForKey = (key) => {
                const textKey = String(key || '');
                const usStateMatch = textKey.match(/^us\/([a-z]{2})$/i);
                if (usStateMatch) {
                    return String(usStateMatch[1] || '').toUpperCase();
                }

                if (/\/default$/i.test(textKey)) {
                    return 'Default';
                }

                let label = _ecJurisdictionLabel(textKey) || textKey;
                const parts = String(label).split(/\s+[—-]\s+/);
                if (parts.length > 1) {
                    label = String(parts[parts.length - 1] || label).trim() || label;
                }
                return label;
            };

            const sortedKeys = _sortJurisdictionsForSources((_ecState.jurisdictions || []).map(j => j && j.key).filter(Boolean));
            sel.innerHTML = '';

            const groups = new Map();
            sortedKeys.forEach(key => {
                const countryCode = String(key || '').split('/')[0] || 'unknown';
                if (!groups.has(countryCode)) {
                    const group = document.createElement('optgroup');
                    group.label = countryNameForCode(countryCode);
                    groups.set(countryCode, group);
                }

                const opt = document.createElement('option');
                opt.value = key;
                const label = optionLabelForKey(key);
                opt.textContent = label + ' (' + key + ')';
                groups.get(countryCode).appendChild(opt);
            });

            groups.forEach(group => sel.appendChild(group));

            if (_ecState.jurisdiction) {
                sel.value = _ecState.jurisdiction;
            }
        }

        function _mergeEcInventory(items) {
            const rowsByKey = new Map();
            (items || []).forEach(item => {
                if (!item || !item.topic_key) return;
                rowsByKey.set(item.topic_key, {
                    topic_key: item.topic_key,
                    category: item.category || '',
                    sub_key: item.sub_key || '',
                    description: item.description || '',
                    entry: {
                        found: !!item.found,
                        tier: item.tier || '',
                        has_author: !!item.has_author,
                    },
                });
            });

            return Array.from(rowsByKey.values()).sort((a, b) => {
                const catCmp = String(a.category || '').localeCompare(String(b.category || ''));
                if (catCmp !== 0) return catCmp;
                return String(a.sub_key || '').localeCompare(String(b.sub_key || ''));
            });
        }

        function _ecJurisdictionLevelClass(jKey) {
            const key = String(jKey || '').toLowerCase().trim();
            if (!key) return 'empty';
            if (key === 'global/default') return 'level-global-default';
            if (key.endsWith('/default')) return 'level-us-default';
            return 'level-local';
        }

        function _ecCellTitle(cell, levelDef) {
            if (!cell || !cell.found) return 'No Adaptive Topic found';
            return String(levelDef?.label || levelDef?.key || 'Jurisdiction') + ' Adaptive Topic';
        }

        function _ecCurrentLayer() {
            return document.getElementById('ecEditAuthorLevel').checked ? 'author' : 'system';
        }

        function _ecJurisdictionLabel(jKey) {
            const match = (_ecState.jurisdictions || []).find(j => (j && j.key) === jKey);
            if (match && match.label) return String(match.label);
            return jKey || '';
        }

        function _ecDisplayNameForJKey(jKey) {
            const key = String(jKey || '').trim().toLowerCase();
            const parts = key.split('/');
            const country = String(parts[0] || 'global');
            const region = String(parts[1] || 'default');
            const countryCode = country === 'global' ? 'GLOBAL' : country.toUpperCase();

            const countryNames = {
                us: 'United States',
                au: 'Australia',
                ca: 'Canada',
                uk: 'United Kingdom'
            };

            const usStateNames = {
                al: 'Alabama',
                ak: 'Alaska',
                az: 'Arizona',
                ar: 'Arkansas',
                ca: 'California',
                co: 'Colorado',
                ct: 'Connecticut',
                de: 'Delaware',
                fl: 'Florida',
                ga: 'Georgia',
                hi: 'Hawaii',
                id: 'Idaho',
                il: 'Illinois',
                in: 'Indiana',
                ia: 'Iowa',
                ks: 'Kansas',
                ky: 'Kentucky',
                la: 'Louisiana',
                me: 'Maine',
                md: 'Maryland',
                ma: 'Massachusetts',
                mi: 'Michigan',
                mn: 'Minnesota',
                ms: 'Mississippi',
                mo: 'Missouri',
                mt: 'Montana',
                ne: 'Nebraska',
                nv: 'Nevada',
                nh: 'New Hampshire',
                nj: 'New Jersey',
                nm: 'New Mexico',
                ny: 'New York',
                nc: 'North Carolina',
                nd: 'North Dakota',
                oh: 'Ohio',
                ok: 'Oklahoma',
                or: 'Oregon',
                pa: 'Pennsylvania',
                ri: 'Rhode Island',
                sc: 'South Carolina',
                sd: 'South Dakota',
                tn: 'Tennessee',
                tx: 'Texas',
                ut: 'Utah',
                vt: 'Vermont',
                va: 'Virginia',
                wa: 'Washington',
                wv: 'West Virginia',
                wi: 'Wisconsin',
                wy: 'Wyoming',
                dc: 'District of Columbia'
            };

            const auSubdivisionNames = {
                nsw: 'New South Wales',
                vic: 'Victoria',
                qld: 'Queensland',
                sa: 'South Australia',
                wa: 'Western Australia',
                tas: 'Tasmania',
                nt: 'Northern Territory',
                act: 'Australian Capital Territory'
            };

            const caSubdivisionNames = {
                ab: 'Alberta',
                bc: 'British Columbia',
                mb: 'Manitoba',
                nb: 'New Brunswick',
                nl: 'Newfoundland and Labrador',
                ns: 'Nova Scotia',
                nt: 'Northwest Territories',
                nu: 'Nunavut',
                on: 'Ontario',
                pe: 'Prince Edward Island',
                qc: 'Quebec',
                sk: 'Saskatchewan',
                yt: 'Yukon'
            };

            const subdivisionMaps = {
                us: usStateNames,
                au: auSubdivisionNames,
                ca: caSubdivisionNames
            };

            const countryName = country === 'global' ? 'Global' : (countryNames[country] || country.toUpperCase());

            if (country === 'global' && region === 'default') {
                return 'Global default (' + countryCode + ')';
            }

            if (region === 'default') {
                return countryName + ' default (' + countryCode + ')';
            }

            const subdivisionName = subdivisionMaps[country] && subdivisionMaps[country][region] ? subdivisionMaps[country][region] : '';
            if (subdivisionName) {
                return subdivisionName + ' (' + countryCode + ')';
            }

            const rawLabel = _ecJurisdictionLabel(key) || key;
            const partsLabel = String(rawLabel).split(/\s+[—-]\s+/);
            const normalized = partsLabel.length > 1 ? String(partsLabel[partsLabel.length - 1] || '').trim() : String(rawLabel).trim();
            if (normalized && normalized.toLowerCase() !== key) {
                return normalized + ' (' + countryCode + ')';
            }

            return region.toUpperCase() + ' (' + countryCode + ')';
        }

        function _ecAllLevelDefs(selectedJKey) {
            const keyText = String(selectedJKey || '');
            const keyParts = keyText.split('/');
            const countryCode = (keyParts[0] || 'us').toLowerCase();
            const regionCode = (keyParts[1] || '').toLowerCase();
            const nationDefaultKey = countryCode + '/default';
            // Global/default has no "local" or "nation default" tier beneath it — both would
            // otherwise resolve to the same key as the Global default column, making all three
            // columns identical. Keep the column labels fixed and give those two tiers a
            // sentinel key that never matches real content, so only Global default lights up.
            const isGlobalSelection = countryCode === 'global';
            // Likewise, selecting a nation's own default (e.g. us/default) as the specific
            // jurisdiction means there is no sub-national tier beneath it: the picked
            // jurisdiction itself IS the nation default, so real content belongs in the
            // Nation default column, and Local jurisdiction becomes N/A (sentinel).
            const isNationDefaultSelection = !isGlobalSelection && regionCode === 'default';

            return [{
                    id: 'specific',
                    key: (isGlobalSelection || isNationDefaultSelection) ? 'none/none' : selectedJKey,
                    label: (isGlobalSelection || isNationDefaultSelection) ? 'Local jurisdiction' : (_ecDisplayNameForJKey(selectedJKey) || 'Working jurisdiction'),
                    checkboxId: 'ecLevelSpecific',
                },
                {
                    id: 'us_default',
                    key: isGlobalSelection ? 'none/none' : (isNationDefaultSelection ? selectedJKey : nationDefaultKey),
                    label: isGlobalSelection ? 'Nation default' : _ecDisplayNameForJKey(isNationDefaultSelection ? selectedJKey : nationDefaultKey),
                    checkboxId: 'ecLevelUsDefault',
                },
                {
                    id: 'global_default',
                    key: 'global/default',
                    label: _ecDisplayNameForJKey('global/default'),
                    checkboxId: 'ecLevelGlobalDefault',
                },
            ];
        }

        function _ecSelectedLevelDefs(selectedJKey) {
            return _ecAllLevelDefs(selectedJKey).filter(level => {
                const cb = document.getElementById(level.checkboxId);
                return !!(cb && cb.checked);
            });
        }

        function _ecSyncLevelLabels(selectedJKey) {
            const specificLabel = document.getElementById('ecLevelSpecificLabel');
            if (specificLabel) {
                const specific = _ecAllLevelDefs(selectedJKey).find(level => level.id === 'specific');
                const lbl = (specific && specific.label) || 'Local jurisdiction';
                specificLabel.textContent = lbl.startsWith('Local') ? lbl : ('Local: ' + lbl);
            }

            const nationDefaultLabel = document.getElementById('ecLevelUsDefaultLabel');
            if (nationDefaultLabel) {
                const nation = _ecAllLevelDefs(selectedJKey).find(level => level.id === 'us_default');
                if (nation) {
                    nationDefaultLabel.textContent = nation.label;
                }
            }
        }

        // Labels/defaults for the "which jurisdiction level(s) to generate for" checkboxes in
        // the Language Synthesis panel — same labels and N/A logic as the Current Adaptive Topic
        // Text by Jurisdiction Level buttons (_cepRenderLevelPreview), so a level that's not
        // applicable (resolves to the same jurisdiction as another level) is unchecked/disabled.
        function _ecSyncSynthesisLevelCheckboxes(selectedJKey) {
            const checkboxIdByLevelId = {
                specific: 'ecSynthLevelSpecific',
                us_default: 'ecSynthLevelUsDefault',
                global_default: 'ecSynthLevelGlobalDefault',
            };
            const levels = _ecAllLevelDefs(selectedJKey);
            levels.forEach(level => {
                const checkboxId = checkboxIdByLevelId[level.id];
                if (!checkboxId) return;
                const cb = document.getElementById(checkboxId);
                if (!cb) return;
                const isNotApplicable = level.key === 'none/none';
                if (isNotApplicable) {
                    cb.checked = false;
                } else {
                    // Preserve the user's last-checked choice per level; default checked when never set.
                    const storedChecked = _getAdminPref(checkboxId, null);
                    cb.checked = (storedChecked === null || storedChecked === undefined) ? true : !!storedChecked;
                }
                cb.disabled = isNotApplicable;
                cb.dataset.levelKey = level.key;

                const labelSpan = document.getElementById(checkboxId + 'Label');
                if (labelSpan) {
                    labelSpan.textContent = level.label || level.key || '';
                }
            });
        }

        // Resolved from _ecAllLevelDefs at call time rather than from a dataset attribute
        // written during the last sync, so a stale/never-synced checkbox can't drop a level.
        function _ecSynthesisLevelKeysToGenerate(selectedJKey) {
            const checkboxIdByLevelId = {
                specific: 'ecSynthLevelSpecific',
                us_default: 'ecSynthLevelUsDefault',
                global_default: 'ecSynthLevelGlobalDefault',
            };
            const jKey = String(selectedJKey || _ecCurrentSynthesisJurisdiction() || '').trim();
            if (!jKey) return [];
            const seen = new Set();
            return _ecAllLevelDefs(jKey)
                .filter(level => {
                    const key = String(level.key || '').trim();
                    if (!key || key === 'none/none' || seen.has(key)) return false;
                    const cb = document.getElementById(checkboxIdByLevelId[level.id]);
                    if (!cb || !cb.checked) return false;
                    seen.add(key);
                    return true;
                })
                .map(level => String(level.key).trim());
        }

        function _ecCloseDialog() {
            const existing = document.getElementById('ecDialogOverlay');
            if (existing) existing.remove();
            _ecState.pendingCreate = null;
            _ecState.pendingFallbackCreate = null;

            const rtnOnCancel = _ecState.returnToPreviewOnCancel;
            const suppress = !!_ecState.suppressReturnOnClose;
            _ecState.returnToPreviewOnCancel = null;
            _ecState.suppressReturnOnClose = false;

            if (!suppress && rtnOnCancel && rtnOnCancel.path) {
                const tabTarget = (rtnOnCancel.source_tab === 'edit-content') ? '#tab-edit-content' : '#tab-deps';
                const tabLink = document.querySelector('#lpTabs a[href="' + tabTarget + '"]');
                if (tabLink) {
                    $(tabLink).tab('show');
                }
                setTimeout(() => {
                    openReferencePreview(
                        rtnOnCancel.scope || 'author',
                        rtnOnCancel.path || '',
                        parseInt(rtnOnCancel.line || 1, 10) || 1,
                        rtnOnCancel.topic_key || '',
                        rtnOnCancel.source_tab || 'deps',
                        rtnOnCancel.jurisdiction || '',
                        rtnOnCancel.base_jurisdiction || ''
                    );
                }, 140);
            }
        }

        function _ecDismissDialogOverlayOnly() {
            const existing = document.getElementById('ecDialogOverlay');
            if (existing) existing.remove();
        }

        function _ecShowDialog({
            title,
            bodyHtml,
            buttons,
            footerLeftHtml = '',
            width = 'min(96vw, 1100px)'
        }) {
            // Replace any currently-open dialog frame without triggering
            // cancel-flow side effects or clearing pending create state.
            _ecDismissDialogOverlayOnly();

            const overlay = document.createElement('div');
            overlay.id = 'ecDialogOverlay';
            overlay.style.position = 'fixed';
            overlay.style.inset = '0';
            overlay.style.zIndex = '3000';
            overlay.style.background = 'rgba(0, 0, 0, 0.45)';
            overlay.style.display = 'flex';
            overlay.style.alignItems = 'center';
            overlay.style.justifyContent = 'center';
            overlay.style.padding = '24px';

            const panel = document.createElement('div');
            panel.style.background = '#fff';
            panel.style.borderRadius = '8px';
            panel.style.boxShadow = '0 12px 40px rgba(0,0,0,0.28)';
            panel.style.width = width;
            panel.style.maxHeight = '92vh';
            panel.style.display = 'flex';
            panel.style.flexDirection = 'column';
            panel.style.overflow = 'hidden';

            const header = document.createElement('div');
            header.style.display = 'flex';
            header.style.alignItems = 'center';
            header.style.justifyContent = 'space-between';
            header.style.padding = '12px 16px';
            header.style.borderBottom = '1px solid #dee2e6';

            const titleEl = document.createElement('h4');
            titleEl.className = 'modal-title';
            titleEl.style.margin = '0';
            titleEl.textContent = title;

            const closeBtn = document.createElement('button');
            closeBtn.type = 'button';
            closeBtn.className = 'close';
            closeBtn.innerHTML = '&times;';
            closeBtn.addEventListener('click', _ecCloseDialog);

            header.appendChild(titleEl);
            header.appendChild(closeBtn);

            const body = document.createElement('div');
            body.style.padding = '16px';
            body.style.overflow = 'auto';
            body.innerHTML = bodyHtml;

            const footer = document.createElement('div');
            footer.style.display = 'flex';
            footer.style.justifyContent = footerLeftHtml ? 'space-between' : 'flex-end';
            footer.style.alignItems = 'center';
            footer.style.gap = '8px';
            footer.style.padding = '12px 16px';
            footer.style.borderTop = '1px solid #dee2e6';
            if (footerLeftHtml) {
                const footerLeft = document.createElement('div');
                footerLeft.innerHTML = footerLeftHtml;
                footer.appendChild(footerLeft);
            }
            const footerButtons = document.createElement('div');
            footerButtons.style.display = 'flex';
            footerButtons.style.justifyContent = 'flex-end';
            footerButtons.style.gap = '8px';
            let defaultBtn = null;
            (buttons || []).forEach(button => {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = button.class || 'btn btn-secondary';
                btn.textContent = button.text || 'OK';
                if (button.title) btn.title = String(button.title);
                if (button.ariaLabel) btn.setAttribute('aria-label', String(button.ariaLabel));
                btn.addEventListener('click', button.onClick);
                footerButtons.appendChild(btn);
                if (!defaultBtn && button.default) {
                    defaultBtn = btn;
                }
            });
            footer.appendChild(footerButtons);

            panel.appendChild(header);
            panel.appendChild(body);
            panel.appendChild(footer);
            overlay.appendChild(panel);
            overlay.addEventListener('click', event => {
                if (event.target === overlay) _ecCloseDialog();
            });
            document.body.appendChild(overlay);
            if (defaultBtn) {
                setTimeout(() => defaultBtn.focus(), 0);
            }
            return overlay;
        }

        function _ecUpdateEditorCounts() {
            const textarea = document.getElementById('ecCellEditorText');
            const counter = document.getElementById('ecEditorCounts');
            if (!textarea || !counter) return false;
            const text = textarea.value;
            const trimmed = text.trim();
            const words = trimmed ? trimmed.split(/\s+/).length : 0;
            const ctx = _ecState.editor || {};
            const savedLine = _lastSavedText(ctx.lastSavedAt);
            counter.textContent = words + ' words · ' + text.length + ' characters' + (savedLine ? ' · ' + savedLine : '');
            return true;
        }

        function _ecFindRow(topicKey) {
            return (_ecState.contentRows || []).find(row => row.topic_key === topicKey) || null;
        }

        function _ecNormalizeTemplatePath(pathValue) {
            return String(pathValue || '')
                .replace(/^\/+/, '')
                .replace(/^(author|system):/i, '')
                .replace(/^templates\//, '')
                .trim();
        }

        function _ecManualTemplatePath() {
            const sel = document.getElementById('ecTemplateSelect');
            if (!sel) return '';
            return _ecNormalizeTemplatePath(sel.value || '');
        }

        function _ecAvailableTemplatePaths() {
            const set = new Set();

            if (_depsData && Array.isArray(_depsData.docs)) {
                for (const doc of _depsData.docs) {
                    const path = _ecNormalizeTemplatePath(doc?.path || doc?.document_id || '');
                    if (path) set.add(path);
                }
            }

            if (_ecState.depByTopic && typeof _ecState.depByTopic.values === 'function') {
                for (const res of _ecState.depByTopic.values()) {
                    const docs = Array.isArray(res?.documents) ? res.documents : [];
                    for (const doc of docs) {
                        const path = _ecNormalizeTemplatePath(doc?.path || doc?.document_id || '');
                        if (path) set.add(path);
                    }
                }
            }

            return Array.from(set).sort((a, b) => a.localeCompare(b));
        }

        function _ecPopulateTemplateSelect() {
            const sel = document.getElementById('ecTemplateSelect');
            if (!sel) return;

            const current = _ecNormalizeTemplatePath(sel.value || '');
            const options = _ecAvailableTemplatePaths();

            sel.innerHTML = '<option value="">Auto (inferred from current context)</option>' +
                options.map(path => '<option value="' + escapeHtml(path) + '">' + escapeHtml(path) + '</option>').join('');

            if (current && options.includes(current)) {
                sel.value = current;
                return;
            }

            const stored = _ecNormalizeTemplatePath(_getAdminPref('ecTemplateSelect', '') || '');
            if (stored && options.includes(stored)) {
                sel.value = stored;
            }
        }

        function _ecInferredTemplatePath() {
            // Primary source: first document currently shown in
            // Edit By Dependencies table 1 (Document -> Resources).
            try {
                if (typeof _getFilteredDepsData === 'function') {
                    const filtered = _getFilteredDepsData();
                    const docs = filtered && Array.isArray(filtered.docs) ? filtered.docs : [];
                    if (docs.length) {
                        const fromDeps = _ecNormalizeTemplatePath(docs[0].path || docs[0].document_id || '');
                        if (fromDeps) return fromDeps;
                    }
                }
            } catch (e) {}

            const candidates = [];
            try {
                const requestRaw = localStorage.getItem('editorOpenRequest');
                if (requestRaw) {
                    const request = JSON.parse(requestRaw);
                    if (request && request.pathFile) candidates.push(request.pathFile);
                }
            } catch (e) {}

            try {
                const returnRaw = localStorage.getItem('legalPackagesReturnContext');
                if (returnRaw) {
                    const ctx = JSON.parse(returnRaw);
                    const preview = ctx && ctx.previewContext ? ctx.previewContext : null;
                    if (preview && preview.path) candidates.push(preview.path);
                    if (ctx && ctx.editorContext && ctx.editorContext.pathFile) candidates.push(ctx.editorContext.pathFile);
                }
            } catch (e) {}

            const normalized = candidates.map(_ecNormalizeTemplatePath).filter(Boolean);
            return normalized[0] || '';
        }

        function _ecCurrentTemplatePath() {
            const manual = _ecManualTemplatePath();
            if (manual) return manual;
            return _ecInferredTemplatePath();
        }

        function _ecCurrentTemplateLabel() {
            const path = _ecCurrentTemplatePath();
            if (!path) return 'current template';
            return path;
        }

        // Topics whose dependency documents include the currently-edited template path.
        function _ecComputeTemplateTopicSet(templatePath) {
            const set = new Set();
            if (!templatePath) return set;
            for (const row of (_ecState.contentRows || [])) {
                const dep = _ecDependencyForTopic(row.topic_key);
                const docs = dep && Array.isArray(dep.documents) ? dep.documents : [];
                const matched = docs.some(doc => _ecNormalizeTemplatePath(doc.path || doc.document_id || '') === templatePath);
                if (matched) set.add(row.topic_key);
            }
            return set;
        }

        function _ecTemplateEntryOrderMap() {
            const templatePath = _ecCurrentTemplatePath();
            const orderMap = new Map();
            if (!templatePath || !_ecState.depByTopic || typeof _ecState.depByTopic.get !== 'function') {
                return orderMap;
            }

            for (const row of (_ecState.contentRows || [])) {
                const dep = _ecDependencyForTopic(row.topic_key);
                const docs = dep && Array.isArray(dep.documents) ? dep.documents : [];
                let bestLine = null;

                for (const doc of docs) {
                    const docPath = _ecNormalizeTemplatePath(doc.path || doc.document_id || '');
                    if (docPath !== templatePath) continue;
                    const lines = Array.isArray(doc.lines) ? doc.lines : [];
                    for (const line of lines) {
                        const numericLine = Number(line || 0);
                        if (!Number.isFinite(numericLine) || numericLine <= 0) continue;
                        bestLine = bestLine === null ? numericLine : Math.min(bestLine, numericLine);
                    }
                }

                if (bestLine !== null) {
                    orderMap.set(row.topic_key, bestLine);
                }
            }

            return orderMap;
        }

        function _ecDisplayMode() {
            return (document.querySelector('input[name="ecDisplayMode"]:checked')?.value || 'all');
        }

        function _ecSortMode() {
            return (document.querySelector('input[name="ecSortMode"]:checked')?.value || 'topic');
        }

        function _ecUpdateTemplateLabels() {
            const label = document.getElementById('ecDisplayTemplateEntriesLabel');
            if (!label) return;
            const templatePath = _ecCurrentTemplatePath();
            const manualPath = _ecManualTemplatePath();
            label.textContent = 'All Entries in Template';

            const status = document.getElementById('ecTemplateContextStatus');
            if (status) {
                if (templatePath) {
                    status.textContent = 'Template context: ' + templatePath + (manualPath ? ' (manual)' : ' (auto)');
                    status.className = 'text-muted mt-1';
                } else {
                    status.textContent = 'No current template context detected. Template-only display/sort uses the editor return path when available.';
                    status.className = 'text-warning-readable mt-1';
                }
            }
        }

        function _ecSortRowsForDisplay(rows) {
            const mode = _ecSortMode();
            const copy = Array.isArray(rows) ? rows.slice() : [];
            if (mode !== 'template') {
                return copy.sort((a, b) => {
                    const catCmp = String(a.category || '').localeCompare(String(b.category || ''));
                    if (catCmp !== 0) return catCmp;
                    return String(a.sub_key || '').localeCompare(String(b.sub_key || ''));
                });
            }

            const orderMap = _ecTemplateEntryOrderMap();
            return copy.sort((a, b) => {
                const aHas = orderMap.has(a.topic_key);
                const bHas = orderMap.has(b.topic_key);
                if (aHas !== bHas) return aHas ? -1 : 1;

                if (aHas && bHas) {
                    const aLine = orderMap.get(a.topic_key);
                    const bLine = orderMap.get(b.topic_key);
                    if (aLine !== bLine) return aLine - bLine;
                }

                const catCmp = String(a.category || '').localeCompare(String(b.category || ''));
                if (catCmp !== 0) return catCmp;
                return String(a.sub_key || '').localeCompare(String(b.sub_key || ''));
            });
        }

        async function _ecLoadCellFile(topicKey, layer, jKey) {
            const data = await call('getFile', {
                jurisdiction: jKey,
                topic_key: topicKey,
                layer,
            });
            return {
                exists: !!data.exists,
                content: String(data.content || ''),
                lastSavedAt: String(data.last_saved_at || ''),
            };
        }

        // Renders the 3 jurisdiction-level buttons in the Language Synthesis Guidance dialog
        // and shows the current Adaptive Topic text + word/char count for whichever is active.
        // Default selection is the most local applicable level (leftmost non-N/A button).
        async function _cepRenderLevelPreview(jKey, topicKey, layer) {
            const wrap = document.getElementById('cepLevelButtonsWrap');
            const textArea = document.getElementById('cepLevelText');
            const counts = document.getElementById('cepLevelCounts');
            if (!wrap || !textArea || !counts) return;

            const colorClassById = {
                specific: 'level-local',
                us_default: 'level-us-default',
                global_default: 'level-global-default',
            };
            const levels = _ecAllLevelDefs(jKey);

            const autoSizeTextarea = () => {
                textArea.style.height = 'auto';
                textArea.style.height = textArea.scrollHeight + 'px';
                // Resizing shifts everything below it, which reads as the dialog "jumping".
                // .modal-dialog-scrollable makes .modal-body the scroll container (header/
                // footer stay pinned), so that's the only element that needs scrolling.
                const modalBody = wrap.closest('.modal-body');
                if (modalBody) modalBody.scrollTop = modalBody.scrollHeight;
            };

            const loadLevel = async (level) => {
                if (!level || level.key === 'none/none') {
                    textArea.value = '';
                    counts.textContent = 'Not applicable at this jurisdiction level.';
                    autoSizeTextarea();
                    return;
                }
                textArea.value = 'Loading…';
                counts.textContent = '';
                autoSizeTextarea();
                try {
                    const loaded = await _ecLoadCellFile(topicKey, layer, level.key);
                    textArea.value = loaded.exists ? loaded.content : '(no Adaptive Topic found at this jurisdiction level)';
                    const trimmed = loaded.content.trim();
                    const words = trimmed ? trimmed.split(/\s+/).length : 0;
                    const savedLine = _lastSavedText(loaded.lastSavedAt);
                    await _ensureAuthorityDataLoaded(level.key);
                    const authorityLine = _authorityStatusText(_topicSourceConfirmed(level.key, topicKey));
                    counts.textContent = words + ' words · ' + loaded.content.length + ' characters' +
                        (authorityLine ? ' · ' + authorityLine : '') +
                        (savedLine ? ' · ' + savedLine : '');
                } catch (e) {
                    textArea.value = '';
                    counts.textContent = 'Failed to load: ' + (e.message || String(e));
                }
                autoSizeTextarea();
            };

            wrap.innerHTML = levels.map((level, idx) => {
                const isNotApplicable = level.key === 'none/none';
                const colorClass = isNotApplicable ? 'na' : (colorClassById[level.id] || '');
                return '<button type="button" class="btn btn-sm cep-level-btn ' + colorClass + (idx === 0 ? ' active' : '') +
                    '" data-level-idx="' + idx + '"' + (isNotApplicable ? ' disabled title="Not applicable: this tier resolves to the same jurisdiction as another column."' : '') + '>' +
                    escapeHtml(level.label || level.key) + '</button>';
            }).join('');

            wrap.querySelectorAll('.cep-level-btn').forEach(btn => {
                btn.addEventListener('click', () => {
                    wrap.querySelectorAll('.cep-level-btn').forEach(b => b.classList.remove('active'));
                    btn.classList.add('active');
                    const idx = parseInt(btn.getAttribute('data-level-idx'), 10);
                    loadLevel(levels[idx]);
                });
            });

            const defaultLevel = levels.find(l => l.key !== 'none/none') || levels[0];
            await loadLevel(defaultLevel);
        }

        function _ecDependencyForTopic(topicKey) {
            if (!_ecState.depByTopic || typeof _ecState.depByTopic.get !== 'function') return null;
            return _ecState.depByTopic.get(topicKey) || null;
        }

        function _ecDependencyEntriesForTopic(topicKey) {
            const dep = _ecDependencyForTopic(topicKey);
            const allDocs = (dep && Array.isArray(dep.documents)) ? dep.documents : [];
            const displayMode = _ecDisplayMode();
            const templatePath = _ecCurrentTemplatePath();

            const docsPreScope = (displayMode === 'template' && templatePath) ?
                allDocs.filter(d => _ecNormalizeTemplatePath(d?.path || d?.document_id || '') === templatePath) :
                allDocs;

            // "Templates for author <uid>" should not combine author + system lines.
            // Prefer author-scope references, and only fall back to non-author when
            // no author docs are available for this topic/template.
            const authorDocs = docsPreScope.filter(d => String(d?.scope || 'author') === 'author');
            const docs = authorDocs.length ? authorDocs : docsPreScope;

            const byPathLine = new Map();

            docs.forEach(d => {
                const scope = String(d?.scope || 'author');
                const path = String(d?.path || d?.document_id || '').trim();
                const refs = Array.isArray(d?.references) ? d.references : [];
                const marker = (Number(d?.refs || 0) > 0);

                (Array.isArray(d?.lines) ? d.lines : []).forEach(lineRaw => {
                    const line = Number(lineRaw || 0);
                    if (!Number.isFinite(line) || line <= 0) return;

                    const hit = refs.find(ref => String(ref.topic_key || '') === String(topicKey || '') && Number(ref.line || 0) === line);
                    const resolvedJ = String(hit?.resolved_jurisdiction || '').trim();

                    const normalizedPath = _ecNormalizeTemplatePath(path);
                    const key = [normalizedPath, line].join('|');
                    const existing = byPathLine.get(key);
                    if (!existing) {
                        byPathLine.set(key, {
                            scope,
                            path,
                            normalized_path: normalizedPath,
                            line,
                            resolved_jurisdiction: resolvedJ,
                            has_adaptive_topic: marker,
                        });
                        return;
                    }

                    // Merge duplicate path+line entries from different source variants.
                    // Prefer author scope, non-empty resolved jurisdiction, and keep
                    // Adaptive Topic marker if any duplicate has it.
                    existing.has_adaptive_topic = !!(existing.has_adaptive_topic || marker);
                    if (!existing.resolved_jurisdiction && resolvedJ) {
                        existing.resolved_jurisdiction = resolvedJ;
                    }
                    if (existing.scope !== 'author' && scope === 'author') {
                        existing.scope = scope;
                        existing.path = path || existing.path;
                    }
                });
            });

            const out = Array.from(byPathLine.values());
            out.sort((a, b) => {
                const pathCmp = String(a.path || '').localeCompare(String(b.path || ''));
                if (pathCmp !== 0) return pathCmp;
                return Number(a.line || 0) - Number(b.line || 0);
            });

            return out;
        }

        function _ecDependencyMetrics(topicKey) {
            const entries = _ecDependencyEntriesForTopic(topicKey);
            const docSet = new Set(entries.map(e => _ecNormalizeTemplatePath(e.path || '')));
            const adaptiveTopicRefs = entries.filter(e => !!e.has_adaptive_topic).length;
            return {
                entries,
                docs_count: docSet.size,
                ref_count: entries.length,
                adaptive_topic_refs: adaptiveTopicRefs,
            };
        }

        function _ecDependencyDocsHtml(topicKey) {
            const entries = _ecDependencyEntriesForTopic(topicKey);
            if (!entries.length) return '<span class="text-muted">—</span>';

            return entries.map(item => {
                const link = _dependencyLineLink(
                    item.scope || '',
                    item.path || '',
                    item.line,
                    topicKey,
                    'L' + item.line,
                    'edit-content',
                    item.resolved_jurisdiction || _ecState.jurisdiction || _previewJurisdiction || ''
                );
                const depKey = _depRefKey(item.scope || 'author', item.path || '', item.line, topicKey || '');
                const activeClass = (depKey && _activeDependencyLinkKey && _activeDependencyLinkKey === depKey) ? ' dep-entry-active' : '';
                const marker = item.has_adaptive_topic ? '<span class="badge badge-light border mr-1">Adaptive Topic</span> ' : '';

                return '<div class="dep-entry-line' + activeClass + '" data-dep-row-key="' + depKey + '" style="margin:1px 0">' +
                    escapeHtml(item.path || '') + ' ' + marker + '@' + (link || escapeHtml('L' + item.line)) +
                    '</div>';
            }).join('');
        }

        function _ecEscapeHtml(text) {
            return String(text || '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;');
        }

        function _ecInsertAtCursor(textarea, textToInsert) {
            if (!textarea) return;
            const start = textarea.selectionStart ?? textarea.value.length;
            const end = textarea.selectionEnd ?? textarea.value.length;
            const before = textarea.value.substring(0, start);
            const after = textarea.value.substring(end);
            textarea.value = before + textToInsert + after;
            const nextPos = start + textToInsert.length;
            textarea.selectionStart = nextPos;
            textarea.selectionEnd = nextPos;
            textarea.focus();
        }

        function _ecCaptureReturnEditorContext() {
            if (!_ecState || !_ecState.editor) return null;
            const ta = document.getElementById('ecCellEditorText');
            return {
                ..._ecState.editor,
                content: ta ? ta.value : String(_ecState.editor.content || ''),
            };
        }

        function _ecGetVariableInsertGroups() {
            try {
                if (typeof getProfileVariables === 'function') {
                    const sections = getProfileVariables();
                    const groups = [];
                    (sections || []).forEach(section => {
                        const sectionKey = String(section && (section.key || section.id || section.section_key || section.sectionName) || '').trim();
                        const label = String(section && (section.title || section.name || section.section_descrip || section.sectionName) || 'Variables').trim();
                        if (sectionKey.toLowerCase() === 'setup' || label.toLowerCase() === 'setup') return;
                        const varsByValue = new Map();
                        (section.variables || []).forEach(v => {
                            const key = String(v && v.key ? v.key : '').trim();
                            if (!key) return;
                            const normalized = key.startsWith('{') ? key : '{' + key.replace(/^\{/, '').replace(/\}$/, '') + '}';
                            const desc = String(v && (v.helpMsg || v.hlpMsg || v.description) ? (v.helpMsg || v.hlpMsg || v.description) : '').trim();
                            let example = '';
                            if (v && Object.prototype.hasOwnProperty.call(v, 'value')) {
                                example = String(v.value == null ? '' : v.value).trim();
                            }
                            varsByValue.set(normalized, {
                                value: normalized,
                                description: desc,
                                example,
                            });
                        });
                        const uniq = Array.from(varsByValue.values()).sort((a, b) => String(a.value || '').localeCompare(String(b.value || '')));
                        if (uniq.length) groups.push({
                            label,
                            options: uniq,
                        });
                    });
                    if (groups.length) return groups;
                }
            } catch (e) {
                // Fall through to authoritative server-provided groups.
            }

            if (Array.isArray(_ecAuthoritativeVariableGroups) && _ecAuthoritativeVariableGroups.length) {
                return _ecAuthoritativeVariableGroups;
            }

            return [];
        }

        function _ecGetFunctionInsertGroups(topicKey) {
            const tk = String(topicKey || 'topic/subtopic').trim() || 'topic/subtopic';
            const fn = (value, description, example = '') => ({
                value,
                description,
                example,
            });
            return [{
                    label: 'Text',
                    options: [
                        fn('{upperCase("text")}', 'Convert text to uppercase.', 'Example: {upperCase("annual meeting")}'),
                        fn('{lowerCase("TEXT")}', 'Convert text to lowercase.', 'Example: {lowerCase("BOARD")}'),
                        fn('{titleCase("sample title")}', 'Convert text to title case.', 'Example: {titleCase("annual budget committee")}'),
                        fn('{contains("text","term")}', 'Case-insensitive alias for hasText().', 'Example: {contains(notes, "quorum")}'),
                        fn('{hasText("text","term")}', 'Return true when a value contains the target text.', 'Example: {ifThen(hasText(city_name, "San"), "Yes", "No")}'),
                        fn('{lengthOf(variable)}', 'Return character length of a value.', 'Example: {lengthOf(assn_name)}'),
                        fn('{valueExists(variable)}', 'Return true when value is present/non-empty.', 'Example: {ifThen(valueExists(manager_email), manager_email, "TBD")}'),
                    ],
                },
                {
                    label: 'Logic & Grammar',
                    options: [
                        fn('{ifThen(condition, "yes", "no")}', 'Readable conditional helper.', 'Example: {ifThen(num_directors > 4, "Large board", "Small board")}'),
                        fn('{(condition ? "value_if_true" : "value_if_false")}', 'Ternary conditional expression.', 'Example: {(state_abbr == "CA" ? "California" : "Other state")}'),
                        fn('{pluralize(count, "item", "items")}', 'Choose singular/plural term from count.', 'Example: {num_homes} {pluralize(num_homes, "home", "homes")}'),
                        fn('{conditionalPlural(count, "withNumber", "home")}', 'Advanced plural formatting with optional number display.', 'Example: {conditionalPlural(num_homes, "withNumber", "home")}'),
                        fn('{objJoined(options, ", ")}', 'Join selected checklist options with a delimiter.', 'Example: {objJoined(amenities, ", ")}'),
                        fn('{let("varName", value)}', 'Store an intermediate value for reuse in later expressions.', 'Example: {let("deadline", annual_meeting_month)}'),
                        fn('{typeOf(value)}', 'Return runtime type (string, number, boolean, etc.).', 'Example: {typeOf(num_homes)}'),
                    ],
                },
                {
                    label: 'Numbers & Dates',
                    options: [
                        fn('{number(value)}', 'Convert value to numeric form.', 'Example: {number(num_homes)}'),
                        fn('{commafy(number)}', 'Format integer with thousands separators.', 'Example: {commafy(num_homes)}'),
                        fn('{numberToWords(number)}', 'Convert number to words.', 'Example: {numberToWords(12)}'),
                        fn('{yearsSince(year)}', 'Compute elapsed years from a given year.', 'Example: {yearsSince(1998)}'),
                        fn('{monthify(month_num, true)}', 'Convert month number to month name.', 'Example: {monthify(3, true)}'),
                        fn('{monthNum("January")}', 'Convert month name to 1-12.', 'Example: {monthNum("October")}'),
                        fn('{round(number, 2)}', 'Round to a precision.', 'Example: {round(assessment_amount, 2)}'),
                        fn('{floor(number)}', 'Round down.', 'Example: {floor(3.9)}'),
                        fn('{ceil(number)}', 'Round up.', 'Example: {ceil(3.1)}'),
                        fn('{abs(number)}', 'Absolute value.', 'Example: {abs(balance_delta)}'),
                        fn('{min(a, b)}', 'Smaller of two values.', 'Example: {min(num_directors, 7)}'),
                        fn('{max(a, b)}', 'Larger of two values.', 'Example: {max(num_directors, 3)}'),
                    ],
                },
                {
                    label: 'Validation',
                    options: [
                        fn('{requireFieldLength(value, 2, "Too short")}', 'Emit message when text is shorter than required.', 'Example: {requireFieldLength(city_name, 2, "Please enter city")}'),
                        fn('{requireFieldMin(value, 1, "Below minimum")}', 'Emit message when value is below minimum.', 'Example: {requireFieldMin(num_directors, 3, "Need at least 3 directors")}'),
                        fn('{requireFieldRange(value, 1, 100, "Out of range")}', 'Emit message when value is outside range.', 'Example: {requireFieldRange(quorum_pct, 1, 100, "Enter 1-100")}'),
                    ],
                },
                {
                    label: 'Includes',
                    options: [
                        fn('{adaptiveTopic("' + tk + '")}', 'Insert a Adaptive Topic resolved by topic/subtopic. Single parameter only.', 'Example: {adaptiveTopic("' + tk + '")}'),
                        fn('{include("path/to/file.md")}', 'Include file contents by relative path.', 'Example: {include("shared/disclaimer.md")}'),
                        fn('{includeOnce("path/to/file.md")}', 'Include once; silently skip duplicates/missing.', 'Example: {includeOnce("shared/definitions.md")}'),
                        fn('{require("path/to/file.md")}', 'Include file; treat missing file as error.', 'Example: {require("shared/required_clause.md")}'),
                        fn('{requireOnce("path/to/file.md")}', 'Require file once; missing file is error.', 'Example: {requireOnce("shared/required_clause.md")}'),
                    ],
                },
            ];
        }

        function _ecPopulateGroupedSelect(selectEl, placeholder, groups) {
            if (!selectEl) return;
            let html = '<option value="">' + _ecEscapeHtml(placeholder) + '</option>';
            (groups || []).forEach(group => {
                const label = String(group && group.label ? group.label : '').trim() || 'Options';
                const rawOptions = Array.isArray(group && group.options) ? group.options : [];
                const optionByValue = new Map();
                rawOptions.forEach(opt => {
                    if (typeof opt === 'string') {
                        const val = String(opt).trim();
                        if (!val) return;
                        optionByValue.set(val, {
                            value: val,
                            description: '',
                            example: '',
                            label: val,
                        });
                        return;
                    }
                    const val = String(opt && opt.value ? opt.value : '').trim();
                    if (!val) return;
                    optionByValue.set(val, {
                        value: val,
                        description: String(opt && opt.description ? opt.description : ''),
                        example: String(opt && opt.example ? opt.example : ''),
                        label: String(opt && opt.label ? opt.label : val),
                    });
                });
                const options = Array.from(optionByValue.values());
                if (!options.length) return;
                html += '<optgroup label="' + _ecEscapeHtml(label) + '">';
                html += options.map(opt =>
                    '<option value="' + _ecEscapeHtml(opt.value) + '" data-desc="' + _ecEscapeHtml(opt.description) + '" data-example="' + _ecEscapeHtml(opt.example) + '" title="' + _ecEscapeHtml((opt.description || '').trim() + (((opt.description || '').trim() && (opt.example || '').trim()) ? ' | ' : '') + ((opt.example || '').trim() || opt.label)) + '">' + _ecEscapeHtml(opt.label) + '</option>'
                ).join('');
                html += '</optgroup>';
            });
            selectEl.innerHTML = html;
        }

        function _ecFilterGroups(groups, query) {
            const q = String(query || '').trim().toLowerCase();
            if (!q) return groups || [];
            return (groups || []).map(group => {
                const options = (group.options || []).filter(opt => {
                    if (typeof opt === 'string') {
                        return String(opt || '').toLowerCase().includes(q);
                    }
                    const value = String(opt && opt.value ? opt.value : '').toLowerCase();
                    const desc = String(opt && opt.description ? opt.description : '').toLowerCase();
                    const example = String(opt && opt.example ? opt.example : '').toLowerCase();
                    return value.includes(q) || desc.includes(q) || example.includes(q);
                });
                return {
                    label: group.label,
                    options,
                };
            }).filter(group => (group.options || []).length > 0);
        }

        function _ecUpdateInsertHelp(selectEl, helpEl, emptyHint) {
            if (!selectEl || !helpEl) return;
            const opt = selectEl.options[selectEl.selectedIndex];
            const value = selectEl.value;
            if (!value || !opt) {
                helpEl.innerHTML = '<span class="text-muted">' + _ecEscapeHtml(emptyHint) + '</span>';
                return;
            }

            const desc = String(opt.getAttribute('data-desc') || '').trim();
            const example = String(opt.getAttribute('data-example') || '').trim();
            let html = '<div><strong>' + _ecEscapeHtml(value) + '</strong></div>';
            if (desc) html += '<div class="text-muted">' + _ecEscapeHtml(desc) + '</div>';
            if (value.startsWith('{adaptiveTopic(')) {
                html += '<div style="margin-top:6px"><strong>Parameter meanings:</strong></div>';
                html += '<div class="text-muted">1) <code>topic/subtopic</code> = the Adaptive Topic key to resolve.</div>';
            }
            if (example) html += '<div style="margin-top:4px"><span class="text-muted">Example:</span> <code>' + _ecEscapeHtml(example) + '</code></div>';
            helpEl.innerHTML = html;
        }

        function _ecWireInsertToolbar(ctx) {
            const ta = document.getElementById('ecCellEditorText');
            const fnSel = document.getElementById('ecInsertFunctionSelect');
            const varSel = document.getElementById('ecInsertVariableSelect');
            const fnFilter = document.getElementById('ecInsertFunctionFilter');
            const varFilter = document.getElementById('ecInsertVariableFilter');
            const fnHelp = document.getElementById('ecFunctionHelp');
            const varHelp = document.getElementById('ecVariableHelp');
            const fnBtn = document.getElementById('ecInsertFunctionBtn');
            const varBtn = document.getElementById('ecInsertVariableBtn');
            if (!ta || !fnSel || !varSel || !fnBtn || !varBtn || !fnFilter || !varFilter || !fnHelp || !varHelp) return;

            const fnGroups = _ecGetFunctionInsertGroups(ctx.topicKey);
            const varGroups = _ecGetVariableInsertGroups();

            const renderFnOptions = () => {
                _ecPopulateGroupedSelect(fnSel, 'Insert function…', _ecFilterGroups(fnGroups, fnFilter.value));
                _ecUpdateInsertHelp(fnSel, fnHelp, 'Select a function to see guidance and an example.');
            };

            const renderVarOptions = () => {
                const filtered = _ecFilterGroups(varGroups, varFilter.value);
                _ecPopulateGroupedSelect(varSel, 'Insert Profile variable…', filtered);
                if (!filtered.length) {
                    varSel.innerHTML = '<option value="">No variables available</option>';
                }
                _ecUpdateInsertHelp(varSel, varHelp, 'Select a profile variable to see helpful context.');
            };

            renderFnOptions();
            renderVarOptions();

            fnFilter.addEventListener('input', renderFnOptions);
            varFilter.addEventListener('input', renderVarOptions);
            fnSel.addEventListener('change', () => _ecUpdateInsertHelp(fnSel, fnHelp, 'Select a function to see guidance and an example.'));
            varSel.addEventListener('change', () => _ecUpdateInsertHelp(varSel, varHelp, 'Select a profile variable to see helpful context.'));

            fnBtn.addEventListener('click', () => {
                if (!fnSel.value) return;
                _ecInsertAtCursor(ta, fnSel.value);
                fnSel.value = '';
            });

            varBtn.addEventListener('click', () => {
                if (!varSel.value) return;
                _ecInsertAtCursor(ta, varSel.value);
                varSel.value = '';
            });
        }

        function _ecFilteredRows() {
            const category = (document.getElementById('ecCategoryFilter')?.value || '').trim();
            const topicFilter = (document.getElementById('ecTopicFilter')?.value || '').trim().toLowerCase();
            const displayMode = _ecDisplayMode();
            const templatePath = _ecCurrentTemplatePath();
            const templateTopicSet = displayMode === 'template' ? _ecComputeTemplateTopicSet(templatePath) : new Set();

            return (_ecState.contentRows || []).filter(row => {
                if (category && row.category !== category) return false;
                if (displayMode === 'template') {
                    if (!templatePath) return false;
                    if (!templateTopicSet.has(row.topic_key)) return false;
                }
                if (!topicFilter) return true;
                const hay = (row.topic_key + ' ' + row.sub_key + ' ' + (row.description || '')).toLowerCase();
                return hay.includes(topicFilter);
            });
        }

        function _renderEcSummary(rows, selectedLevels) {
            const summary = document.getElementById('ecSummary');
            if (!summary) return;

            const levels = Array.isArray(selectedLevels) ? selectedLevels : [];
            const topicRows = Array.isArray(rows) ? rows : [];

            let missingAdaptiveTopic = 0;
            let authorOverrides = 0;

            for (const row of topicRows) {
                for (const level of levels) {
                    const byLevel = _ecState.contentByLevel[level.id] || {};
                    const levelMap = byLevel.map || new Map();
                    const levelRow = levelMap.get(row.topic_key) || {
                        entry: {
                            found: false,
                            tier: ''
                        },
                    };
                    const entry = levelRow.entry || {
                        found: false,
                        tier: ''
                    };

                    const hasAdaptiveTopic = !!entry.found;
                    if (!hasAdaptiveTopic) missingAdaptiveTopic++;

                    const hasAuthorOverride = entry.found && String(entry.tier || '').indexOf('author:') === 0;
                    if (hasAuthorOverride) authorOverrides++;
                }
            }

            const totalCells = topicRows.length * levels.length;

            summary.innerHTML =
                '<div class="border rounded p-2" style="background:#f8f9fb;min-width:170px"><strong>Jurisdiction levels:</strong> ' + levels.length + '</div>' +
                '<div class="border rounded p-2" style="background:#f8f9fb;min-width:150px"><strong>Topics:</strong> ' + topicRows.length + '</div>' +
                '<div class="border rounded p-2" style="background:#f8f9fb;min-width:220px"><strong>Missing Adaptive Topic:</strong> ' + missingAdaptiveTopic + '</div>' +
                '<div class="border rounded p-2" style="background:#f8f9fb;min-width:180px"><strong>Author overrides:</strong> ' + authorOverrides + '</div>' +
                '<div class="border rounded p-2" style="background:#f8f9fb;min-width:170px"><strong>Total cells:</strong> ' + totalCells + '</div>';
        }

        function _renderEcGrid() {
            const wrap = document.getElementById('ecGridWrap');
            _ecUpdateTemplateLabels();
            if (!_ecState.jurisdiction) {
                _renderEcSummary([], []);
                wrap.innerHTML = '<p class="text-muted">Select a jurisdiction to load content.</p>';
                _ecRefreshSynthesisScopeControls();
                return;
            }

            // Column headers show the resolved jurisdiction name (e.g. "California (US)") so
            // authors can see at a glance which jurisdiction backs each column. The only
            // constraint: a "Global default"-style label must never appear in the Local
            // jurisdiction or Nation default columns — _ecAllLevelDefs() already overrides
            // level.label to a fixed role name ("Local jurisdiction"/"Nation default") for the
            // degenerate cases where those tiers would otherwise resolve to Global default.
            const _ecFormatLevelHeader = (level) => (level && level.label) || '';

            const selectedLevels = _ecSelectedLevelDefs(_ecState.jurisdiction);
            const rows = _ecSortRowsForDisplay(_ecFilteredRows());
            _renderEcSummary(rows, selectedLevels);
            const currentTemplatePath = _ecCurrentTemplatePath();
            const templateTopicSet = _ecComputeTemplateTopicSet(currentTemplatePath);

            if (!selectedLevels.length) {
                wrap.innerHTML = '<p class="text-muted">Select at least one jurisdiction level.</p>';
                _ecRefreshSynthesisScopeControls();
                return;
            }

            if (!rows.length) {
                if (_ecDisplayMode() === 'template' && !_ecCurrentTemplatePath()) {
                    wrap.innerHTML = '<p class="text-muted">No template context available for template-only display. Open a template from Dependencies first, or switch Display to All Entries.</p>';
                } else {
                    wrap.innerHTML = '<p class="text-muted">No matching content items found.</p>';
                }
                _ecRefreshSynthesisScopeControls();
                return;
            }

            const templateColumnLabel = 'Templates for author <?php echo (int)($_SESSION['uid'] ?? 0); ?>';

            let h = '<div class="table-responsive"><table class="table table-sm lp-coverage-table"><thead class="thead-light"><tr>' +
                '<th class="topic-cell" rowspan="2">Topic</th>' +
                '<th class="ec-metric-col" rowspan="2">Docs</th><th class="ec-metric-col" rowspan="2">Refs</th><th class="ec-metric-col" rowspan="2">Adaptive Topics</th><th rowspan="2">' + escapeHtml(templateColumnLabel) + '</th>';
            h += '<th class="jurisdiction-col ec-jurisdiction-group-head" colspan="' + String(selectedLevels.length) + '">Jurisdiction Adaptive Topics</th>';
            h += '</tr><tr>';
            selectedLevels.forEach((level, idx) => {
                const dividerClass = idx < selectedLevels.length - 1 ? ' jurisdiction-divider' : '';
                const displayLabel = _ecFormatLevelHeader(level);
                const titleLabel = String(level.key || displayLabel);
                h += '<th class="jurisdiction-col' + dividerClass + '" title="' + escapeHtml(titleLabel) + '">' + escapeHtml(displayLabel) + '</th>';
            });
            h += '</tr></thead><tbody>';

            let lastCat = null;
            for (const row of rows) {
                if (row.category !== lastCat) {
                    h += '<tr style="background:#ecf0f1"><td colspan="' + String(5 + selectedLevels.length) + '"><strong>' + escapeHtml(row.category || '') + '</strong></td></tr>';
                    lastCat = row.category;
                }

                const depMetrics = _ecDependencyMetrics(row.topic_key);
                const depDocs = depMetrics.docs_count || 0;
                const depRefs = depMetrics.ref_count || 0;
                const depAdaptiveTopic = depMetrics.adaptive_topic_refs || 0;
                const subtopicClick = ' onclick="_openAdaptiveTopicParamsForTopic(\'' + escapeHtml(row.topic_key).replace(/'/g, "\\'") + '\',\'' + escapeHtml(row.sub_key || '').replace(/'/g, "\\'") + '\')"';
                const activeRowClass = _ecState.selectedTopicKey === row.topic_key ? ' ec-topic-row-active' : '';
                const notInTemplate = !!currentTemplatePath && !templateTopicSet.has(row.topic_key);

                h += '<tr class="' + activeRowClass.trim() + '">' +
                    '<td class="topic-cell" title="' + escapeHtml(row.description || 'Click the subtopic to edit optional generated-language parameters.') + '"><code style="color:#007bff;cursor:pointer"' + subtopicClick + '>' + escapeHtml(row.sub_key || '') + '</code>' +
                    (notInTemplate ? '<span class="text-muted" title="Not included in template being edited">*</span>' : '') +
                    '</td>' +
                    '<td class="ec-metric-col">' + escapeHtml(String(depDocs)) + '</td>' +
                    '<td class="ec-metric-col">' + escapeHtml(String(depRefs)) + '</td>' +
                    '<td class="ec-metric-col">' + escapeHtml(String(depAdaptiveTopic)) + '</td>' +
                    '<td style="font-size:0.85em">' + _ecDependencyDocsHtml(row.topic_key) + '</td>';

                selectedLevels.forEach((level, idx) => {
                    const byLevel = _ecState.contentByLevel[level.id] || {};
                    const levelMap = byLevel.map || new Map();
                    const levelRow = levelMap.get(row.topic_key) || {
                        topic_key: row.topic_key,
                        sub_key: row.sub_key,
                        category: row.category,
                        description: row.description,
                        entry: {
                            found: false,
                            tier: ''
                        },
                    };
                    const entry = levelRow.entry || {
                        found: false,
                        tier: ''
                    };
                    const isExisting = !!entry.found;
                    const levelClass = isExisting ? _ecJurisdictionLevelClass(level.key) : 'empty';
                    const authorityStatus = _topicSourceConfirmed(level.key, row.topic_key);
                    const authorityStatusText = _authorityStatusText(authorityStatus);
                    const noSourceClass = (isExisting && authorityStatus === false) ? ' no-source-confirmed' : '';
                    const label = isExisting ? 'Edit Adaptive Topic' : 'Create Adaptive Topic';
                    const isNotApplicableLevel = level.key === 'none/none';
                    const handler = '_ecOpenCell(' + JSON.stringify(row.topic_key) + ',' + JSON.stringify(level.key) + ')';
                    const cellTitle = label + ' for ' + (row.sub_key || row.topic_key || 'topic') + ' in ' + (level.label || level.key) + (authorityStatusText ? ' · ' + authorityStatusText : '');
                    h += '<td class="sub-col ec-box-cell' + (idx < selectedLevels.length - 1 ? ' group-end' : '') + '">' +
                        (isNotApplicableLevel ?
                            '<button type="button" class="lp-cell lp-cell-button empty" disabled title="' + escapeHtml(level.label + ' does not apply when the working jurisdiction is Global/default.') + '"></button>' :
                            '<button type="button" class="lp-cell lp-cell-button ' + levelClass + noSourceClass + '" title="' + escapeHtml(cellTitle) + '" aria-label="' + escapeHtml(cellTitle) + '" onclick=\'' + handler + '\'></button>') +
                        '</td>';
                });

                h += '</tr>';
            }
            h += '</tbody></table></div>';
            if (currentTemplatePath) {
                h += '<div class="text-muted small mt-1">* Not included in template being edited</div>';
            }
            wrap.innerHTML = h;
            _ecRefreshSynthesisScopeControls();
            _ecPrefetchGridAuthority(selectedLevels);
        }

        // Loads source-confirmation data for any selected level not already cached, then
        // re-renders once so cell tooltips/badges pick it up (no-op if already loaded).
        async function _ecPrefetchGridAuthority(selectedLevels) {
            const needsLoad = (selectedLevels || []).filter(level => {
                if (!level || level.key === 'none/none') return false;
                const state = _srcAccordionState[level.key] || {};
                return !(Array.isArray(state.sources) && Array.isArray(state.checkRun && state.checkRun.records));
            });
            if (!needsLoad.length) return;
            await Promise.all(needsLoad.map(level => _ensureAuthorityDataLoaded(level.key)));
            if (_ecState.jurisdiction) _renderEcGrid();
        }

        async function _ecOpenCell(topicKey, targetJKey) {
            _ecState.selectedTopicKey = String(topicKey || '').trim();
            _renderEcGrid();
            const jKey = targetJKey || _ecState.jurisdiction;
            const layer = _ecCurrentLayer();
            const label = 'Adaptive Topic';

            const fallbackTargets = (() => {
                const parts = String(jKey || '').split('/');
                const country = parts[0] || 'us';
                const region = parts[1] || 'default';
                const list = [];
                if (region !== 'default') list.push(country + '/default');
                if ((country + '/default') !== 'global/default') list.push('global/default');
                return list;
            })();

            try {
                const current = await _ecLoadCellFile(topicKey, layer, jKey);
                const content = current.content;

                if (!current.exists) {
                    _ecState.pendingCreate = {
                        topicKey,
                        jurisdiction: jKey,
                        layer,
                    };

                    let fallbackSeed = null;
                    for (const fbJKey of fallbackTargets) {
                        const fb = await _ecLoadCellFile(topicKey, layer, fbJKey);
                        if (fb.exists) {
                            fallbackSeed = {
                                sourceJurisdiction: fbJKey,
                                content: fb.content || '',
                            };
                            break;
                        }
                    }

                    if (fallbackSeed) {
                        _ecState.pendingFallbackCreate = {
                            topicKey,
                            jurisdiction: jKey,
                            layer,
                            sourceJurisdiction: fallbackSeed.sourceJurisdiction,
                            content: fallbackSeed.content,
                        };
                    } else {
                        _ecState.pendingFallbackCreate = null;
                    }

                    const createButtons = [{
                        text: 'Cancel',
                        class: 'btn btn-secondary',
                        onClick: _ecCloseDialog,
                    }];

                    if (_ecState.pendingFallbackCreate) {
                        createButtons.push({
                            text: 'Create Blank',
                            class: 'btn btn-outline-secondary',
                            onClick: _ecBeginCellEdit,
                        });
                        createButtons.push({
                            text: 'Create from Fallback',
                            class: 'btn btn-primary',
                            onClick: _ecBeginCellCreateFromFallback,
                            default: true,
                        });
                    } else {
                        createButtons.push({
                            text: 'Create Blank',
                            class: 'btn btn-primary',
                            onClick: _ecBeginCellEdit,
                            default: true,
                        });
                    }

                    _ecShowDialog({
                        title: 'Create ' + label + ' Insert?',
                        bodyHtml: '<p>No <strong>' + escapeHtml(label) + '</strong> Insert exists for <strong>' + escapeHtml(topicKey) + '</strong> in <strong>' + escapeHtml(jKey) + '</strong> (' + escapeHtml(layer) + ' layer).</p>' +
                            (_ecState.pendingFallbackCreate ?
                                '<p class="mb-0">A fallback <strong>' + escapeHtml(label) + '</strong> Insert is available in <strong>' + escapeHtml(_ecState.pendingFallbackCreate.sourceJurisdiction) + '</strong>.</p>' :
                                '<p class="mb-0">Create one now?</p>'),
                        buttons: createButtons
                    });
                    return;
                }

                _ecLaunchEditor({
                    topicKey,
                    jurisdiction: jKey,
                    layer,
                    content,
                    lastSavedAt: current.lastSavedAt || '',
                    isNew: false,
                });
            } catch (e) {
                alert('Failed to load ' + label + ' Insert: ' + (e.message || String(e)));
            }
        }

        function _ecBeginCellEdit() {
            const pending = _ecState.pendingCreate ? Object.assign({}, _ecState.pendingCreate) : null;
            _ecState.suppressReturnOnClose = true;
            _ecCloseDialog();
            if (!pending) return;
            _ecLaunchEditor({
                topicKey: pending.topicKey,
                jurisdiction: pending.jurisdiction,
                layer: pending.layer,
                content: '',
                isNew: true,
            });
        }

        function _ecBeginCellCreateFromFallback() {
            const pending = _ecState.pendingFallbackCreate ? Object.assign({}, _ecState.pendingFallbackCreate) : null;
            _ecState.suppressReturnOnClose = true;
            _ecCloseDialog();
            if (!pending) return;
            _ecLaunchEditor({
                topicKey: pending.topicKey,
                jurisdiction: pending.jurisdiction,
                layer: pending.layer,
                content: pending.content || '',
                isNew: true,
            });
        }

        function _ecLaunchEditor(ctx) {
            _ecState.editor = ctx;
            const label = 'Adaptive Topic';
            const title = (ctx.isNew ? 'Create ' : 'Edit ') + label + ' Insert • ' + ctx.topicKey;
            const levels = _ecAllLevelDefs(_ecState.jurisdiction).filter(level => level.key !== 'none/none');
            const levelOptions = levels.map(level => {
                const selected = String(level.key || '') === String(ctx.jurisdiction || '') ? ' selected' : '';
                return '<option value="' + escapeHtml(level.key || '') + '"' + selected + '>' + escapeHtml(level.label || level.key || '') + '</option>';
            }).join('');
            const dialogMsg =
                '<div class="mb-2 d-flex flex-wrap align-items-center" style="gap:8px">' +
                '<label for="ecEditorJurisdictionSelect" class="mb-0" style="font-weight:600">Edit level:</label>' +
                '<select id="ecEditorJurisdictionSelect" class="form-control form-control-sm" style="max-width:420px">' + levelOptions + '</select>' +
                '<span id="ecEditorJurisdictionStatus" class="text-muted" style="font-size:0.85em"></span>' +
                '</div>' +
                '<div class="mb-2 text-muted">' +
                '<strong>Jurisdiction:</strong> <span id="ecEditorJurisdictionLabel">' + escapeHtml(ctx.jurisdiction || _ecState.jurisdiction) + '</span> &middot; ' +
                '<strong>Layer:</strong> ' + escapeHtml(ctx.layer) + ' &middot; ' +
                '<strong>Topic:</strong> ' + escapeHtml(ctx.topicKey) + ' &middot; ' +
                '<strong>Statutory Framing:</strong> <span id="ecEditorFramingLabel" class="text-muted">&hellip;</span>' +
                '</div>' +
                '<div class="mb-2 d-flex flex-wrap" style="gap:8px;align-items:center">' +
                '<div style="width:360px;max-width:100%">' +
                '<input id="ecInsertVariableFilter" class="form-control form-control-sm" placeholder="Filter variables..." style="margin-bottom:4px">' +
                '<div class="input-group input-group-sm">' +
                '<select id="ecInsertVariableSelect" class="custom-select"></select>' +
                '<div class="input-group-append"><button type="button" class="btn btn-outline-secondary" id="ecInsertVariableBtn">Insert</button></div>' +
                '</div>' +
                '<div id="ecVariableHelp" class="small border rounded p-2 mt-1" style="background:#fafafa;min-height:56px"></div>' +
                '</div>' +
                '<div style="width:420px;max-width:100%">' +
                '<input id="ecInsertFunctionFilter" class="form-control form-control-sm" placeholder="Filter functions..." style="margin-bottom:4px">' +
                '<div class="input-group input-group-sm">' +
                '<select id="ecInsertFunctionSelect" class="custom-select"></select>' +
                '<div class="input-group-append"><button type="button" class="btn btn-outline-secondary" id="ecInsertFunctionBtn">Insert</button></div>' +
                '</div>' +
                '<div id="ecFunctionHelp" class="small border rounded p-2 mt-1" style="background:#fafafa;min-height:56px"></div>' +
                '</div>' +
                '</div>' +
                '<textarea id="ecCellEditorText" class="form-control" style="min-height:55vh;font-family:monospace;white-space:pre-wrap;">' +
                '</textarea>';

            _ecShowDialog({
                title,
                bodyHtml: dialogMsg,
                width: 'min(96vw, 1100px)',
                footerLeftHtml: '<div>' +
                    '<span id="ecEditorCounts" class="text-muted" aria-live="polite"></span>' +
                    '<span id="ecSaveStatus" class="text-success ml-2" style="font-weight:600" aria-live="polite"></span>' +
                    '<div id="ecAuthorityBadge" style="font-size:0.85em;margin-top:2px"></div>' +
                    '</div>',
                buttons: [{
                        text: 'Done',
                        class: 'btn btn-secondary',
                        onClick: _ecCloseDialog,
                    },
                    {
                        text: 'Save',
                        class: 'btn btn-primary',
                        onClick: _ecSaveCurrentCell,
                    },
                ]
            });

            setTimeout(() => {
                const ta = document.getElementById('ecCellEditorText');
                const sel = document.getElementById('ecEditorJurisdictionSelect');
                const status = document.getElementById('ecEditorJurisdictionStatus');
                const lbl = document.getElementById('ecEditorJurisdictionLabel');
                if (ta) {
                    ta.value = ctx.content || '';
                    _ecUpdateEditorCounts();
                    ta.addEventListener('input', _ecUpdateEditorCounts);
                    const countInterval = setInterval(() => {
                        if (!_ecUpdateEditorCounts()) clearInterval(countInterval);
                    }, 5000);
                    _ecWireInsertToolbar(ctx);
                    const updateMeta = (exists) => {
                        if (lbl) lbl.textContent = String(ctx.jurisdiction || _ecState.jurisdiction || '');
                        _renderAuthorityBadge('ecAuthorityBadge', String(ctx.jurisdiction || _ecState.jurisdiction || ''), ctx.topicKey);
                        _ecRenderEditorFraming(String(ctx.jurisdiction || _ecState.jurisdiction || ''), ctx.topicKey, ctx.layer);
                        if (status) {
                            status.textContent = exists ? '' : 'No existing Adaptive Topic at this level; saving will create one.';
                        }
                    };

                    updateMeta(!ctx.isNew);

                    if (sel) {
                        sel.value = String(ctx.jurisdiction || _ecState.jurisdiction || '');
                        sel.addEventListener('change', async () => {
                            const nextJKey = String(sel.value || '').trim();
                            const currentJKey = String(ctx.jurisdiction || _ecState.jurisdiction || '').trim();
                            if (!nextJKey || nextJKey === currentJKey) return;

                            const hasUnsaved = ta.value !== String(ctx.content || '');
                            if (hasUnsaved) {
                                const ok = confirm('Switch edit level and discard unsaved changes in this dialog?');
                                if (!ok) {
                                    sel.value = currentJKey;
                                    return;
                                }
                            }

                            sel.disabled = true;
                            try {
                                const loaded = await _ecLoadCellFile(ctx.topicKey, ctx.layer, nextJKey);
                                ctx.jurisdiction = nextJKey;
                                ctx.content = loaded.content || '';
                                ctx.isNew = !loaded.exists;
                                ta.value = ctx.content;
                                _ecUpdateEditorCounts();
                                updateMeta(loaded.exists);
                            } catch (e) {
                                alert('Failed to switch level: ' + (e.message || String(e)));
                                sel.value = currentJKey;
                            } finally {
                                sel.disabled = false;
                                ta.focus();
                            }
                        });
                    }
                    ta.focus();
                }
            }, 0);
        }

        async function _ecSaveCurrentCell() {
            const ctx = _ecState.editor;
            const ta = document.getElementById('ecCellEditorText');
            if (!ctx || !ta) return;

            try {
                await call('saveFile', {
                    jurisdiction: ctx.jurisdiction || _ecState.jurisdiction,
                    topic_key: ctx.topicKey,
                    layer: ctx.layer,
                    content: ta.value,
                });
                ctx.content = ta.value;
                ctx.isNew = false;
                ctx.lastSavedAt = new Date().toISOString();
                ecLoadContentGrid(_ecState.jurisdiction);
                _ecUpdateEditorCounts();

                const statusEl = document.getElementById('ecSaveStatus');
                if (statusEl) {
                    statusEl.textContent = '\u2713 Saved';
                    clearTimeout(_ecState.saveStatusTimeout);
                    _ecState.saveStatusTimeout = setTimeout(() => {
                        if (statusEl) statusEl.textContent = '';
                    }, 2500);
                }
            } catch (e) {
                alert('Save failed: ' + (e.message || String(e)));
            }
        }

        async function ecLoadContentGrid(jKey) {
            const wrap = document.getElementById('ecGridWrap');
            if (!jKey) {
                wrap.innerHTML = '<p class="text-muted">Select a jurisdiction to load content.</p>';
                return;
            }

            const jSel = document.getElementById('ecJurisdiction');
            if (jSel && jSel.value !== jKey) {
                jSel.value = jKey;
            }

            wrap.innerHTML = '<div class="lp-loading"><i class="fa fa-spinner fa-spin lp-loading-spinner"></i>Loading content inventory…</div>';
            try {
                const levels = _ecAllLevelDefs(jKey);
                const levelResults = await Promise.all(levels.map(async level => {
                    const data = await call('listContent', {
                        jurisdiction: level.key,
                        exact: 1
                    });
                    const rows = _mergeEcInventory(data.items || []);
                    const map = new Map(rows.map(r => [r.topic_key, r]));
                    return {
                        id: level.id,
                        rows,
                        map,
                    };
                }));

                _ecState.contentByLevel = {};
                levelResults.forEach(levelData => {
                    _ecState.contentByLevel[levelData.id] = levelData;
                });

                _ecState.contentRows = (levelResults.find(r => r.id === 'specific') || levelResults[0] || {
                    rows: []
                }).rows;
                _ecState.contentCategories = Array.from(new Set(_ecState.contentRows.map(row => row.category).filter(Boolean)));

                if (!_depsData) {
                    try {
                        const depsRaw = await call('getDependencyIndex', {
                            jurisdiction: _ecState.jurisdiction || _previewJurisdiction || ''
                        });
                        _depsData = _normalizeDependencyIndexData(depsRaw);
                        depsLoaded = true;
                    } catch (err) {
                        _depsData = null;
                    }
                }
                _ecState.depByTopic = new Map(((_depsData && _depsData.resources) ? _depsData.resources : []).map(r => [r.topic_key, r]));
                _ecPopulateTemplateSelect();

                const categorySel = document.getElementById('ecCategoryFilter');
                const currentCategory = (categorySel.value || '').trim();
                const storedCategory = String(_getAdminPref('ecCategoryFilter', '') || '').trim();
                categorySel.innerHTML = '<option value="">All topics</option>' +
                    _ecState.contentCategories.map(cat => '<option value="' + escapeHtml(cat) + '">' + escapeHtml(cat) + '</option>').join('');
                if (currentCategory && _ecState.contentCategories.includes(currentCategory)) {
                    categorySel.value = currentCategory;
                } else if (storedCategory && _ecState.contentCategories.includes(storedCategory)) {
                    categorySel.value = storedCategory;
                }

                _renderEcGrid();
                _ecRefreshSynthesisScopeControls();
                applyControlTooltips(document.getElementById('tab-edit-content'));
            } catch (e) {
                wrap.innerHTML = '<div class="alert alert-danger">Failed to load content inventory: ' + escapeHtml(e.message || String(e)) + '</div>';
            }
        }

        // Initial load
        applyControlTooltips(document);
        _restoreAdminUiPrefs();
        _bindAdminUiPrefs();
        _loadContextKeyCatalog();
        initPreviewJurisdiction();
        loadReviewStatus();
        let _restoredReturnContextTab = false;

        // -- BACK-NAVIGATION GUARD -------------------------------------------
        // Fires only when the user might lose real work (an AI check in flight,
        // an open modal, or rules.json edits). Pure read-only browsing leaves
        // silently. Intentional programmatic navigations set _lpNavigatingAway
        // before changing location, bypassing the guard.
        let _lpNavigatingAway = false;

        function _lpDirty() {
            // 1. Any AI source-check in flight?
            for (const jKey in _srcAccordionState) {
                if (_srcAccordionState[jKey] && _srcAccordionState[jKey].checkRunning) return true;
            }
            // 2. Any Bootstrap modal currently visible?
            if (document.querySelector('.modal.show, .modal[style*="display: block"]')) return true;
            return false;
        }

        window.addEventListener('beforeunload', function(e) {
            if (_lpNavigatingAway) return; // intentional — let it through
            if (!_lpDirty()) return; // nothing to lose — let it through
            // Modern browsers ignore the custom message and show their own.
            e.preventDefault();
            e.returnValue = '';
        });

        // -- RETURN FROM EDITOR RESTORE -------------------------------------------
        // When the user clicks "Return to Legal Packages" in the editor, we stored
        // the active tab and link id before navigating.  Restore that state now.
        (function restoreReturnContext() {
            const raw = localStorage.getItem('legalPackagesReturnContext');
            if (!raw) return;
            try {
                const ctx = JSON.parse(raw);
                localStorage.removeItem('legalPackagesReturnContext');
                if (!ctx || (ctx.tab !== 'deps' && ctx.tab !== 'edit-content')) return;

                // Activate the recorded tab.
                const tabTarget = ctx.tab === 'edit-content' ? '#tab-edit-content' : '#tab-deps';
                const tabLink = document.querySelector('#lpTabs a[href="' + tabTarget + '"]');
                if (tabLink) {
                    $(tabLink).tab('show');
                    _restoredReturnContextTab = true;
                }

                // After the tab is shown and dependency data is loaded, scroll to and
                // highlight the originating link.
                const linkId = ctx.linkId || '';
                const depKey = ctx.depKey || '';

                function _findReturnLinkEl() {
                    if (linkId) {
                        const byId = document.getElementById(linkId);
                        if (byId) return byId;
                    }
                    if (depKey) {
                        const byKey = document.querySelector('a[data-dep-key="' + String(depKey).replace(/"/g, '\\"') + '"]');
                        if (byKey) return byKey;
                    }
                    return null;
                }

                function scrollToLink() {
                    const el = _findReturnLinkEl();
                    if (!el) return;
                    _setActiveDependencyLink(depKey || (el.getAttribute('data-dep-key') || ''));
                    el.scrollIntoView({
                        behavior: 'smooth',
                        block: 'center'
                    });
                    // Briefly highlight the link so the user can see where they were.
                    el.style.transition = 'background 0.3s';
                    el.style.background = '#fff3cd';
                    el.style.borderRadius = '3px';
                    el.style.padding = '1px 3px';
                    setTimeout(() => {
                        el.style.background = '';
                        el.style.padding = '';
                    }, 2500);
                }

                function restoreEditContentEditor() {
                    if (ctx.tab !== 'edit-content' || !ctx.editorContext) return false;
                    if (document.getElementById('ecCellEditorText')) return true;
                    _ecLaunchEditor(ctx.editorContext);
                    return true;
                }

                function restoreReferencePreview() {
                    const preview = ctx.previewContext;
                    if (!preview || !preview.path) return false;
                    if (_activeReferencePreview &&
                        _activeReferencePreview.path === preview.path &&
                        String(_activeReferencePreview.line || '') === String(preview.line || '') &&
                        (_activeReferencePreview.topic_key || '') === (preview.topic_key || '')) {
                        return true;
                    }
                    openReferencePreview(
                        preview.scope || 'author',
                        preview.path || '',
                        parseInt(preview.line || 1, 10) || 1,
                        preview.topic_key || '',
                        preview.source_tab || ctx.tab || 'deps',
                        preview.jurisdiction || '',
                        preview.base_jurisdiction || ''
                    );
                    return true;
                }

                if (!linkId && !depKey && ctx.tab !== 'edit-content') return;

                // Deps data may still be loading; poll briefly until the link appears.
                let attempts = 0;
                const poll = setInterval(() => {
                    attempts++;
                    const editorRestored = restoreEditContentEditor();
                    const previewRestored = restoreReferencePreview();
                    if (_findReturnLinkEl()) {
                        clearInterval(poll);
                        scrollToLink();
                    } else if ((editorRestored || previewRestored) && !linkId && !depKey) {
                        clearInterval(poll);
                    } else if (attempts > 40) {
                        clearInterval(poll);
                        restoreEditContentEditor();
                        restoreReferencePreview();
                    }
                }, 150);

            } catch (e) {
                /* malformed context — ignore */
            }
        })();

        // Persisted dashboard tab state (per admin user). Return-from-editor context
        // intentionally wins when present, so we only restore this when no return
        // context tab was applied.
        (function restoreLastSelectedDashboardTab() {
            if (_restoredReturnContextTab) return;
            const target = String(_getAdminPref('lpActiveTab', '') || '').trim();
            if (!target) return;
            const tabLink = document.querySelector('#lpTabs a[data-toggle="tab"][href="' + target + '"]');
            if (!tabLink) return;
            if (tabLink.classList.contains('active')) return;
            try {
                $(tabLink).tab('show');
            } catch (e) {
                // If Bootstrap tab state is not ready, keep default active tab.
            }
        })();
    </script>
</body>

</html>