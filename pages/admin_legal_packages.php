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

   This page is admin-gated by $admin_email match (same as admin.php).
   ======================================================================== */

error_reporting(E_ALL);
ini_set('display_errors', 1);

if (session_status() === PHP_SESSION_NONE) session_start();

include_once("../docs_factory/config.php");
include_once("../Connections/hoa_kit_db.php");

// ---- Auth: admin email, OR any user with legal-maint or system-legal-maint ----
// NOTE: admin.php (user management, site stats) remains admin-email-only.
// This page is a content-editing tool, not a site-admin tool.
if (!isset($_SESSION['login']) || !$_SESSION['login']) {
    $_SESSION['intended_url'] = $_SERVER['REQUEST_URI'];
    header("Location: /pages/login.php");
    exit;
}
$_is_admin_email  = isset($_SESSION['user_email']) && $_SESSION['user_email'] === $admin_email;
$_has_legal_maint = !empty($_SESSION['enable_legal_maint']) || !empty($_SESSION['enable_system_legal_maint']);
if (!$_is_admin_email && !$_has_legal_maint) {
    header("Location: /pages/profiler_form.php");
    exit;
}

// Admin gets both flags automatically; legal-maint users keep their own flags.
if ($_is_admin_email) {
    $_SESSION['enable_legal_maint']        = 1;
    $_SESSION['enable_system_legal_maint'] = 1;
}

$endpoint = '/docs_factory/utilities/legal_maint.php';
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <title>Legal Packages — Admin</title>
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
            display: inline-block;
            padding: 2px 8px;
            border-radius: 10px;
            font-size: 0.78em;
            font-weight: 600;
            text-transform: uppercase;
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

        .lp-cell {
            width: 18px;
            height: 18px;
            display: inline-block;
            border-radius: 4px;
            margin-right: 0;
            vertical-align: middle;
        }

        .lp-cell.snippet-system {
            background: <?php echo substr($color_light_norm, 0, 7); ?>;
            /* $color_light_norm */
        }

        .lp-cell.section-system {
            background: <?php echo $color_medium_norm; ?>;
            /* $color_medium_norm */
        }

        .lp-cell.snippet-author {
            background: <?php echo substr($color_light_dev, 0, 7); ?>;
            /* $color_light_dev */
        }

        .lp-cell.section-author {
            background: <?php echo $color_dark_dev; ?>;
            /* $color_dark_dev */
        }

        .lp-cell.empty {
            background: #ecf0f1;
            border: 1px solid #d6dbdf;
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

        .lp-coverage-table .topic-cell {
            text-align: left;
            font-size: 12px;
        }

        .lp-coverage-table .topic-cell code {
            color: #000;
            font-style: normal;
            background: transparent;
            padding: 0;
        }

        /* Non-coverage tab tables (Review Status, Cache): left-align all text */
        .lp-admin-table th,
        .lp-admin-table td {
            text-align: left;
        }

        .lp-source-card {
            background: #f8f9fa;
            border-left: 4px solid #3498db;
            padding: 10px 14px;
            margin-bottom: 8px;
            border-radius: 0 4px 4px 0;
            text-align: left;
        }

        .lp-source-card .citation {
            font-weight: 600;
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

        .lp-source-card.stale {
            border-left-color: #d4ac0d;
        }

        .lp-source-card.overdue {
            border-left-color: #c0392b;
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

        .nav-tabs .nav-link {
            font-size: 0.95em;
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
    </style>
</head>

<body>
    <div class="lp-page-head">
        <div class="container-fluid d-flex justify-content-between align-items-center">
            <h1><i class="fa fa-balance-scale"></i> Legal Packages — Administration</h1>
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

        <!-- TAB NAV -->
        <ul class="nav nav-tabs" id="lpTabs" role="tablist">
            <li class="nav-item">
                <a class="nav-link active" data-toggle="tab" href="#tab-review" role="tab">
                    <i class="fa fa-calendar-check"></i> Review Status
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link" data-toggle="tab" href="#tab-coverage" role="tab">
                    <i class="fa fa-th"></i> Coverage Matrix
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link" data-toggle="tab" href="#tab-sources" role="tab">
                    <i class="fa fa-link"></i> Sources
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link" data-toggle="tab" href="#tab-cache" role="tab">
                    <i class="fa fa-database"></i> Cache
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link" data-toggle="tab" href="#tab-audit" role="tab">
                    <i class="fa fa-history"></i> Audit Log
                </a>
            </li>
            <li class="nav-item ml-auto">
                <button class="btn btn-sm btn-success mt-2" data-toggle="modal" data-target="#addJurisdictionModal">
                    <i class="fa fa-plus"></i> Add Jurisdiction
                </button>
            </li>
        </ul>

        <div class="tab-content py-3">

            <!-- ====== REVIEW STATUS TAB ====== -->
            <div class="tab-pane fade show active" id="tab-review" role="tabpanel">
                <p class="text-muted">
                    Review-due dates per jurisdiction. <strong>Mark verified now</strong> stamps the
                    top-level <code>last_verified</code> and bumps the package version. Use
                    <strong>Mark verified by attorney</strong> after an external attorney review;
                    this records an audit event but does <em>not</em> bump the version.
                </p>
                <div id="reviewTableWrap" class="lp-loading">Loading…</div>
            </div>

            <!-- ====== COVERAGE MATRIX TAB ====== -->
            <div class="tab-pane fade" id="tab-coverage" role="tabpanel">
                <div class="text-muted lp-legend">
                    Each cell shows what's available for a topic in a jurisdiction:
                    <span class="lp-legend-item"><span class="lp-cell snippet-system"></span><span>system snippet</span></span>
                    <span class="lp-legend-item"><span class="lp-cell section-system"></span><span>system section</span></span>
                    <span class="lp-legend-item"><span class="lp-cell snippet-author"></span><span>author snippet</span></span>
                    <span class="lp-legend-item"><span class="lp-cell section-author"></span><span>author section</span></span>
                    <span class="lp-legend-item"><span class="lp-cell empty"></span><span>none.</span></span>
                </div>
                <div id="coverageWrap" class="lp-loading">Loading…</div>
            </div>

            <!-- ====== SOURCES TAB ====== -->
            <div class="tab-pane fade" id="tab-sources" role="tabpanel">
                <div class="form-row align-items-center mb-3">
                    <div class="col-md-6">
                        <label for="sourcesJurisdiction" class="mb-1"><strong>Jurisdiction:</strong></label>
                        <select id="sourcesJurisdiction" class="form-control"></select>
                    </div>
                    <div class="col-md-3">
                        <label for="sourcesLayer" class="mb-1"><strong>Layer:</strong></label>
                        <select id="sourcesLayer" class="form-control">
                            <option value="system">System base</option>
                            <option value="author">Author override</option>
                        </select>
                    </div>
                </div>
                <div id="sourcesWrap" class="lp-loading">Select a jurisdiction.</div>
            </div>

            <!-- ====== CACHE TAB ====== -->
            <div class="tab-pane fade" id="tab-cache" role="tabpanel">
                <div id="cacheStatsWrap" class="lp-loading">Loading…</div>
                <div class="mt-3">
                    <button class="btn btn-warning btn-sm" id="btnClearCache">
                        <i class="fa fa-trash"></i> Clear All Cache Entries
                    </button>
                    <span class="text-muted ml-2" style="font-size:0.85em">
                        Removes AI zone cache only. Snippet/section files are not affected.
                    </span>
                </div>
            </div>

            <!-- ====== AUDIT LOG TAB ====== -->
            <div class="tab-pane fade" id="tab-audit" role="tabpanel">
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
                <div id="auditWrap" class="lp-loading">Loading…</div>
            </div>
        </div>
    </div>

    <!-- ============ ADD JURISDICTION MODAL ============ -->
    <div class="modal fade" id="addJurisdictionModal" tabindex="-1" role="dialog">
        <div class="modal-dialog" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Add Jurisdiction</h5>
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                </div>
                <div class="modal-body">
                    <div class="form-group">
                        <label>Jurisdiction key <small class="text-muted">(format: country/region, e.g. <code>us/tx</code>)</small></label>
                        <input type="text" id="newJKey" class="form-control" placeholder="us/tx">
                    </div>
                    <div class="form-group">
                        <label>Display label</label>
                        <input type="text" id="newJLabel" class="form-control" placeholder="Texas">
                    </div>
                    <div class="form-group">
                        <label>Layer</label>
                        <select id="newJLayer" class="form-control">
                            <option value="system">System base (kit-wide)</option>
                            <option value="author">Author layer (just for me)</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Seed content from <small class="text-muted">(optional)</small></label>
                        <select id="newJSeed" class="form-control">
                            <option value="">— Start empty —</option>
                            <option value="us/default">us/default (US-general fallback)</option>
                            <option value="global/default">global/default (generic principles)</option>
                        </select>
                        <small class="form-text text-muted">
                            If selected, copies all snippet/section files from the chosen jurisdiction
                            as a starting point for the new one. Edit them to add jurisdiction-specific
                            statute citations.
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
                    <h5 class="modal-title">Record Attorney Review</h5>
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                </div>
                <div class="modal-body">
                    <p class="text-muted">
                        Records an attorney's external review of this jurisdiction's package
                        in the audit log. Does not modify the package files or bump the version.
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
                    <button class="btn btn-primary" id="btnSubmitAttorneyReview">Record</button>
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

        async function call(action, params = {}) {
            const body = Object.assign({
                action
            }, params);
            const resp = await fetch(ENDPOINT, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify(body)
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
            return s ? escapeHtml(s) : '<span class="text-muted">—</span>';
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
        async function loadReviewStatus() {
            try {
                const data = await call('getReviewStatus');
                renderReviewBanner(data.rows);
                renderReviewTable(data.rows);
                populateJurisdictionDropdowns(data.rows);
            } catch (e) {
                document.getElementById('reviewTableWrap').innerHTML =
                    '<div class="alert alert-danger">Error loading review status: ' + escapeHtml(e.message) + '</div>';
            }
        }

        function renderReviewBanner(rows) {
            const overdue = rows.filter(r => r.status === 'overdue');
            const dueSoon = rows.filter(r => r.status === 'due_soon');
            const banner = document.getElementById('reviewBanner');
            if (overdue.length === 0 && dueSoon.length === 0) {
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
            banner.innerHTML = html;
        }

        function renderReviewTable(rows) {
            if (!rows.length) {
                document.getElementById('reviewTableWrap').innerHTML =
                    '<p class="text-muted">No jurisdictions found.</p>';
                return;
            }
            let h = '<table class="table table-sm table-hover lp-admin-table"><thead class="thead-light"><tr>' +
                '<th>Jurisdiction</th><th>Layer</th><th>Version</th><th>Last verified</th>' +
                '<th>Next review</th><th>Days</th><th>Status</th><th>Sources</th><th></th></tr></thead><tbody>';
            for (const r of rows) {
                h += '<tr>' +
                    '<td><strong>' + escapeHtml(r.jurisdiction_label) + '</strong> ' +
                    '<small class="text-muted">' + escapeHtml(r.jurisdiction) + '</small></td>' +
                    '<td>' + escapeHtml(r.layer) + '</td>' +
                    '<td>' + escapeHtml(r.version) + '</td>' +
                    '<td>' + fmtDate(r.last_verified) + '</td>' +
                    '<td>' + fmtDate(r.next_review_due) + '</td>' +
                    '<td>' + (r.days_until_due === null ? '—' : r.days_until_due) + '</td>' +
                    '<td><span class="lp-status-pill lp-status-' + r.status + '">' +
                    r.status.replace('_', ' ') + '</span></td>' +
                    '<td>' + r.source_count + '</td>' +
                    '<td>' +
                    '<button class="btn btn-sm btn-outline-success mr-1" ' +
                    'title="Click to mark this as having been reviewed and approved by the author." ' +
                    'onclick="markVerified(\'' + r.jurisdiction + '\',\'' + r.layer + '\')">' +
                    '<i class="fa fa-check"></i> Author Reviewed</button>' +
                    '<button class="btn btn-sm btn-outline-primary" ' +
                    'title="Click to mark this as having been reviewed and approved by an attorney." ' +
                    'onclick="openAttorneyReview(\'' + r.jurisdiction + '\',\'' + r.layer +
                    '\',\'' + escapeHtml(r.jurisdiction_label).replace(/'/g, "\\'") + '\')">' +
                    '<i class="fa fa-gavel"></i> Attorney Reviewed</button>' +
                    '</td></tr>';
            }
            h += '</tbody></table>';
            document.getElementById('reviewTableWrap').innerHTML = h;
        }

        async function markVerified(jKey, layer) {
            if (!confirm('Mark ' + jKey + ' (' + layer + ') as verified now?\n\n' +
                    'This stamps last_verified to today and bumps the version (1.x → 1.x+1).')) return;
            try {
                const r = await call('markJurisdictionVerified', {
                    jurisdiction: jKey,
                    layer
                });
                alert('Marked verified. New version: ' + r.version);
                loadReviewStatus();
            } catch (e) {
                alert('Error: ' + e.message);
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
                alert('Attorney review recorded in audit log.');
            } catch (e) {
                alert('Error: ' + e.message);
            }
        });

        // -- COVERAGE MATRIX -------------------------------------------------------
        let coverageLoaded = false;
        async function loadCoverage() {
            if (coverageLoaded) return;
            try {
                const data = await call('getCoverageMatrix');
                renderCoverage(data);
                coverageLoaded = true;
            } catch (e) {
                document.getElementById('coverageWrap').innerHTML =
                    '<div class="alert alert-danger">Error loading coverage: ' + escapeHtml(e.message) + '</div>';
            }
        }

        function renderCoverage({
            jurisdictions,
            matrix
        }) {
            if (!matrix.length) {
                document.getElementById('coverageWrap').innerHTML = '<p class="text-muted">No topics in manifest.</p>';
                return;
            }
            const subCols = [{
                    key: 'sys_snippet',
                    label: 'S-Sn'
                },
                {
                    key: 'sys_section',
                    label: 'S-Sec'
                },
                {
                    key: 'auth_snippet',
                    label: 'A-Sn'
                },
                {
                    key: 'auth_section',
                    label: 'A-Sec'
                }
            ];

            let h = '<div class="table-responsive"><table class="table table-sm lp-coverage-table"><thead>' +
                '<tr><th class="topic-cell" rowspan="2">Topic</th>';
            for (let i = 0; i < jurisdictions.length; i++) {
                const j = jurisdictions[i];
                const dividerClass = i < jurisdictions.length - 1 ? ' jurisdiction-divider' : '';
                h += '<th class="jurisdiction-col' + dividerClass + '" colspan="4">' + escapeHtml(j.label) + '</th>';
            }
            h += '</tr><tr>';
            for (let i = 0; i < jurisdictions.length; i++) {
                for (let si = 0; si < subCols.length; si++) {
                    const s = subCols[si];
                    const dividerClass = (si === subCols.length - 1 && i < jurisdictions.length - 1) ? ' group-end' : '';
                    h += '<th class="sub-col' + dividerClass + '" title="' + escapeHtml(s.label) + '">' + escapeHtml(s.label) + '</th>';
                }
            }
            h += '</tr></thead><tbody>';
            let lastCat = null;
            for (const row of matrix) {
                if (row.category !== lastCat) {
                    h += '<tr style="background:#ecf0f1"><td class="topic-cell" colspan="' + (jurisdictions.length * 4 + 1) +
                        '"><strong>' + escapeHtml(row.category) + '</strong></td></tr>';
                    lastCat = row.category;
                }
                h += '<tr><td class="topic-cell" title="' + escapeHtml(row.description) + '">' +
                    '<code>' + escapeHtml(row.sub) + '</code></td>';
                for (let i = 0; i < jurisdictions.length; i++) {
                    const j = jurisdictions[i];
                    const cell = row.cells[j.key] || {
                        snippet: null,
                        section: null
                    };
                    const hasSysSnippet = cell.snippet === 'system';
                    const hasSysSection = cell.section === 'system';
                    const hasAuthSnippet = cell.snippet === 'author';
                    const hasAuthSection = cell.section === 'author';

                    h += '<td class="sub-col">' +
                        '<span class="lp-cell ' + (hasSysSnippet ? 'snippet-system' : 'empty') + '" title="system snippet"></span>' +
                        '</td>';
                    h += '<td class="sub-col">' +
                        '<span class="lp-cell ' + (hasSysSection ? 'section-system' : 'empty') + '" title="system section"></span>' +
                        '</td>';
                    h += '<td class="sub-col">' +
                        '<span class="lp-cell ' + (hasAuthSnippet ? 'snippet-author' : 'empty') + '" title="author snippet"></span>' +
                        '</td>';
                    h += '<td class="sub-col' + (i < jurisdictions.length - 1 ? ' group-end' : '') + '">' +
                        '<span class="lp-cell ' + (hasAuthSection ? 'section-author' : 'empty') + '" title="author section"></span>' +
                        '</td>';
                }
                h += '</tr>';
            }
            h += '</tbody></table></div>';
            document.getElementById('coverageWrap').innerHTML = h;
        }

        // -- SOURCES (rules.json editor) -------------------------------------------
        function populateJurisdictionDropdowns(reviewRows) {
            const seen = new Set();
            const items = [];
            for (const r of reviewRows) {
                const key = r.jurisdiction + '|' + r.layer;
                if (seen.has(key)) continue;
                seen.add(key);
                items.push({
                    jurisdiction: r.jurisdiction,
                    layer: r.layer,
                    label: r.jurisdiction_label + ' (' + r.layer + ')'
                });
            }
            // Populate sources tab dropdown (keyed by jurisdiction; layer is its own dropdown)
            const sJ = document.getElementById('sourcesJurisdiction');
            sJ.innerHTML = '<option value="">— Choose —</option>';
            const uniqueJurisdictions = Array.from(new Set(items.map(i => i.jurisdiction)));
            for (const j of uniqueJurisdictions) {
                const opt = document.createElement('option');
                opt.value = j;
                opt.textContent = j;
                sJ.appendChild(opt);
            }
            autoSizeSelectByOptions(sJ, 220, 520, 48);

            // Populate audit tab dropdown
            const aJ = document.getElementById('auditJurisdiction');
            aJ.innerHTML = '<option value="">— All —</option>';
            for (const j of uniqueJurisdictions) {
                const opt = document.createElement('option');
                opt.value = j;
                opt.textContent = j;
                aJ.appendChild(opt);
            }
            autoSizeSelectByOptions(aJ, 220, 520, 48);
        }

        async function loadSources() {
            const jKey = document.getElementById('sourcesJurisdiction').value;
            const layer = document.getElementById('sourcesLayer').value;
            const wrap = document.getElementById('sourcesWrap');
            if (!jKey) {
                wrap.innerHTML = '<p class="text-muted">Select a jurisdiction to view its sources.</p>';
                return;
            }
            wrap.innerHTML = '<div class="lp-loading">Loading…</div>';
            try {
                const data = await call('getRulesJson', {
                    jurisdiction: jKey,
                    layer
                });
                renderSources(jKey, layer, data.rules || {});
            } catch (e) {
                wrap.innerHTML = '<div class="alert alert-danger">Error: ' + escapeHtml(e.message) + '</div>';
            }
        }
        document.getElementById('sourcesJurisdiction').addEventListener('change', function() {
            autoSizeSelectByOptions(this, 220, 520, 48);
            loadSources();
        });
        document.getElementById('sourcesLayer').addEventListener('change', loadSources);

        // Holds the in-memory working copy of sources while editing on the Sources tab.
        let _srcState = {
            jKey: '',
            layer: '',
            rules: {},
            sources: []
        };

        function staleness(s) {
            if (!s) return 'overdue';
            const d = new Date(s);
            if (isNaN(d)) return 'overdue';
            const days = (Date.now() - d) / 86400000;
            if (days > 365) return 'overdue';
            if (days > 180) return 'stale';
            return '';
        }

        function renderSources(jKey, layer, rules) {
            _srcState = {
                jKey,
                layer,
                rules,
                sources: Array.isArray(rules.sources) ? rules.sources.map(s =>
                    Object.assign({
                        citation: '',
                        url: '',
                        notes: '',
                        last_verified: '',
                        last_change_check: ''
                    }, s)
                ) : []
            };

            const wrap = document.getElementById('sourcesWrap');
            if (!rules.jurisdiction && _srcState.sources.length === 0) {
                wrap.innerHTML = '<div class="alert alert-warning">' +
                    'No <code>rules.json</code> found for ' + escapeHtml(jKey) + ' in ' + escapeHtml(layer) + ' level.</div>';
                return;
            }
            _renderSourcesList();
        }

        function _renderSourcesList() {
            const {
                jKey,
                layer,
                rules,
                sources
            } = _srcState;
            const wrap = document.getElementById('sourcesWrap');

            let h = '<div class="lp-jurisdiction-block">' +
                '<h4>' + escapeHtml(rules.jurisdiction_label || jKey) +
                ' <small class="text-muted">' + escapeHtml(jKey) + ' / ' + escapeHtml(layer) + ' level</small></h4>' +
                '<p class="text-muted mb-2">' +
                '<strong>Version:</strong> ' + escapeHtml(rules.version || '') + '  &middot;  ' +
                '<strong>Last verified:</strong> ' + fmtDate(rules.last_verified) + '  &middot;  ' +
                '<strong>Next review:</strong> ' + fmtDate(rules.next_review_due) +
                '</p>';
            if (rules.notes) h += '<p>' + escapeHtml(rules.notes) + '</p>';
            h += '</div>';

            h += '<div class="d-flex align-items-center mb-2" style="gap:8px">' +
                '<h5 class="mb-0">Sources (' + sources.length + ')</h5>' +
                '<button class="btn btn-sm btn-outline-success" onclick="_srcAddNew()">' +
                '<i class="fa fa-plus"></i> Add Source</button>' +
                '</div>';

            if (sources.length === 0) {
                h += '<p class="text-muted">No sources registered. Use <em>Add Source</em> to add one.</p>';
            }

            sources.forEach((s, i) => {
                const st = staleness(s.last_verified);
                const cardId = 'src-card-' + i;
                const formId = 'src-form-' + i;
                h += `<div class="lp-source-card ${st}" id="${cardId}">` +
                    // ── View mode ──
                    `<div id="${formId}-view">` +
                    `<div class="d-flex justify-content-between align-items-start">` +
                    `<div style="flex:1">` +
                    `<div class="citation">${escapeHtml(s.citation)}</div>`;
                if (s.url) h += `<div class="url"><a href="${escapeHtml(s.url)}" target="_blank" rel="noopener">${escapeHtml(s.url)} <i class="fa fa-external-link-alt" style="font-size:0.8em"></i></a></div>`;
                h += `<div class="meta">verified: ${fmtDate(s.last_verified)} &middot; last change-check: ${fmtDate(s.last_change_check)}`;
                if (s.notes) h += ` &middot; ${escapeHtml(s.notes)}`;
                h += `</div></div>` +
                    `<div class="ml-2 d-flex" style="gap:4px">` +
                    `<button class="btn btn-sm btn-outline-success" title="Mark as verified today" onclick="_srcMarkVerified(${i})"><i class="fa fa-check"></i> Verified now</button>` +
                    `<button class="btn btn-sm btn-outline-primary" title="Edit this source" onclick="_srcStartEdit(${i})"><i class="fa fa-edit"></i> Edit</button>` +
                    `<button class="btn btn-sm btn-outline-danger" title="Delete this source" onclick="_srcDelete(${i})"><i class="fa fa-trash"></i></button>` +
                    `</div></div></div>` +
                    // ── Edit mode (hidden initially) ──
                    `<div id="${formId}-edit" style="display:none;margin-top:8px">` +
                    `<div class="form-group mb-2">` +
                    `<label style="font-size:0.82em;font-weight:600">Citation <span class="text-danger">*</span></label>` +
                    `<input type="text" class="form-control form-control-sm" id="${formId}-citation" value="${escapeHtml(s.citation)}" placeholder="Full citation text">` +
                    `</div>` +
                    `<div class="form-group mb-2">` +
                    `<label style="font-size:0.82em;font-weight:600">URL <small class="text-muted">(optional)</small></label>` +
                    `<input type="url" class="form-control form-control-sm" id="${formId}-url" value="${escapeHtml(s.url || '')}" placeholder="https://…">` +
                    `</div>` +
                    `<div class="form-group mb-2">` +
                    `<label style="font-size:0.82em;font-weight:600">Notes <small class="text-muted">(optional)</small></label>` +
                    `<input type="text" class="form-control form-control-sm" id="${formId}-notes" value="${escapeHtml(s.notes || '')}" placeholder="Scope, conditions…">` +
                    `</div>` +
                    `<div class="d-flex" style="gap:6px">` +
                    `<button class="btn btn-sm btn-primary" onclick="_srcSaveEdit(${i})"><i class="fa fa-save"></i> Save</button>` +
                    `<button class="btn btn-sm btn-secondary" onclick="_srcCancelEdit(${i})">Cancel</button>` +
                    `</div></div>` +
                    `</div>`;
            });

            // + Add New source form (hidden, appended at bottom)
            h += `<div id="src-new-form" style="display:none;margin-top:12px" class="lp-source-card">` +
                `<strong style="font-size:0.9em">New Source</strong>` +
                `<div class="form-group mt-2 mb-2">` +
                `<label style="font-size:0.82em;font-weight:600">Citation <span class="text-danger">*</span></label>` +
                `<input type="text" class="form-control form-control-sm" id="src-new-citation" placeholder="Full citation text">` +
                `</div>` +
                `<div class="form-group mb-2">` +
                `<label style="font-size:0.82em;font-weight:600">URL <small class="text-muted">(optional)</small></label>` +
                `<input type="url" class="form-control form-control-sm" id="src-new-url" placeholder="https://…">` +
                `</div>` +
                `<div class="form-group mb-2">` +
                `<label style="font-size:0.82em;font-weight:600">Notes <small class="text-muted">(optional)</small></label>` +
                `<input type="text" class="form-control form-control-sm" id="src-new-notes" placeholder="Scope, conditions…">` +
                `</div>` +
                `<div class="d-flex" style="gap:6px">` +
                `<button class="btn btn-sm btn-success" onclick="_srcSaveNew()"><i class="fa fa-plus"></i> Add Source</button>` +
                `<button class="btn btn-sm btn-secondary" onclick="_srcCancelNew()">Cancel</button>` +
                `</div></div>`;

            wrap.innerHTML = h;
        }

        function _srcAddNew() {
            const f = document.getElementById('src-new-form');
            if (f) {
                f.style.display = 'block';
                document.getElementById('src-new-citation').focus();
            }
        }

        function _srcCancelNew() {
            const f = document.getElementById('src-new-form');
            if (f) {
                f.style.display = 'none';
                ['src-new-citation', 'src-new-url', 'src-new-notes'].forEach(id => {
                    const el = document.getElementById(id);
                    if (el) el.value = '';
                });
            }
        }
        async function _srcSaveNew() {
            const citation = (document.getElementById('src-new-citation').value || '').trim();
            if (!citation) {
                alert('Citation is required.');
                return;
            }
            _srcState.sources.push({
                citation,
                url: (document.getElementById('src-new-url').value || '').trim(),
                notes: (document.getElementById('src-new-notes').value || '').trim(),
                last_verified: '',
                last_change_check: ''
            });
            await _srcPersist();
        }

        function _srcStartEdit(i) {
            document.getElementById('src-form-' + i + '-view').style.display = 'none';
            document.getElementById('src-form-' + i + '-edit').style.display = 'block';
            document.getElementById('src-form-' + i + '-citation').focus();
        }

        function _srcCancelEdit(i) {
            document.getElementById('src-form-' + i + '-edit').style.display = 'none';
            document.getElementById('src-form-' + i + '-view').style.display = 'block';
        }
        async function _srcSaveEdit(i) {
            const citation = (document.getElementById('src-form-' + i + '-citation').value || '').trim();
            if (!citation) {
                alert('Citation is required.');
                return;
            }
            _srcState.sources[i] = Object.assign({}, _srcState.sources[i], {
                citation,
                url: (document.getElementById('src-form-' + i + '-url').value || '').trim(),
                notes: (document.getElementById('src-form-' + i + '-notes').value || '').trim(),
            });
            await _srcPersist();
        }
        async function _srcDelete(i) {
            const s = _srcState.sources[i];
            if (!confirm('Delete source "' + (s.citation || '(unnamed)') + '"?\nThis cannot be undone.')) return;
            _srcState.sources.splice(i, 1);
            await _srcPersist();
        }

        async function _srcPersist() {
            const {
                jKey,
                layer,
                rules,
                sources
            } = _srcState;
            try {
                const updated = await call('saveRulesJson', {
                    jurisdiction: jKey,
                    layer,
                    rules: Object.assign({}, rules, {
                        sources
                    })
                });
                _srcState.rules = updated.rules;
                _srcState.sources = Array.isArray(updated.rules.sources) ? updated.rules.sources : sources;
                _renderSourcesList();
            } catch (e) {
                alert('Error saving sources: ' + e.message);
            }
        }

        async function markSourceVerified(jKey, layer, idx) {
            try {
                await call('markSourceVerified', {
                    jurisdiction: jKey,
                    layer,
                    source_index: idx
                });
                loadSources();
            } catch (e) {
                alert('Error: ' + e.message);
            }
        }

        // -- CACHE -----------------------------------------------------------------
        let cacheLoaded = false;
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
                    '<div class="alert alert-danger">Error: ' + escapeHtml(e.message) + '</div>';
            }
        }

        document.getElementById('btnClearCache').addEventListener('click', async () => {
            if (!confirm('Clear ALL AI zone cache entries? Snippet/section files are NOT affected.')) return;
            try {
                const r = await call('clearCache');
                alert('Cleared ' + r.deleted_files + ' cache file(s).');
                loadCacheStats();
            } catch (e) {
                alert('Error: ' + e.message);
            }
        });

        // -- AUDIT LOG -------------------------------------------------------------
        async function loadAudit() {
            const limit = parseInt(document.getElementById('auditLimit').value, 10) || 100;
            const jKey = document.getElementById('auditJurisdiction').value;
            const wrap = document.getElementById('auditWrap');
            wrap.innerHTML = '<div class="lp-loading">Loading…</div>';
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
                    h += '<div class="lp-audit-row">' +
                        '<span class="ts">' + escapeHtml(e.ts) + '</span> ' +
                        '<span class="event">' + escapeHtml(e.event) + '</span> ' +
                        '<span>by uid=' + e.uid + ' (' + escapeHtml(e.email) + ')</span><br>' +
                        '<span style="color:#666">' + escapeHtml(JSON.stringify(e.details)) + '</span>' +
                        '</div>';
                }
                h += '</div><p class="text-muted mt-2">Showing ' + data.entries.length + ' entries.</p>';
                wrap.innerHTML = h;
            } catch (e) {
                wrap.innerHTML = '<div class="alert alert-danger">Error: ' + escapeHtml(e.message) + '</div>';
            }
        }
        document.getElementById('btnRefreshAudit').addEventListener('click', loadAudit);

        // Recompute widths on viewport/font changes.
        window.addEventListener('resize', function() {
            autoSizeSelectByOptions(document.getElementById('sourcesJurisdiction'), 220, 520, 48);
            autoSizeSelectByOptions(document.getElementById('auditJurisdiction'), 220, 520, 48);
        });

        // -- CREATE JURISDICTION ---------------------------------------------------
        document.getElementById('btnCreateJurisdiction').addEventListener('click', async () => {
            const jKey = document.getElementById('newJKey').value.trim();
            const label = document.getElementById('newJLabel').value.trim();
            const layer = document.getElementById('newJLayer').value;
            const seed = document.getElementById('newJSeed').value;
            if (!/^[a-z]+\/[a-z0-9_-]+$/i.test(jKey)) {
                alert('Jurisdiction key must be in format country/region (e.g. us/tx).');
                return;
            }
            try {
                await call('createJurisdiction', {
                    jurisdiction: jKey,
                    label,
                    layer,
                    seed_from: seed
                });
                $('#addJurisdictionModal').modal('hide');
                alert('Created ' + jKey + ' (' + layer + ').');
                coverageLoaded = false;
                loadReviewStatus();
            } catch (e) {
                alert('Error: ' + e.message);
            }
        });

        // -- TAB CHANGE WIRING -----------------------------------------------------
        $('#lpTabs a[data-toggle="tab"]').on('shown.bs.tab', function(e) {
            const target = e.target.getAttribute('href');
            if (target === '#tab-coverage') loadCoverage();
            else if (target === '#tab-cache' && !cacheLoaded) loadCacheStats();
            else if (target === '#tab-audit') loadAudit();
        });

        // Initial load
        loadReviewStatus();
    </script>
</body>

</html>