<?php
/* ========================================================================
   ADMIN.PHP - SITE ADMINISTRATION DASHBOARD
   ========================================================================
   
    SECURITY:
    - Admin-only access (verified via users.user_type role code)
   - Session-based authentication required
   - Standalone page (not included in profiler_form.php)
   
   SECTIONS:
   1. Dashboard - Key statistics and metrics using `published` and `associations` tables
   2. [Future] Directory Browser - Admin file access for support
   
   Author: HOA Directors' Survival Kit Team
   Created: November 2025
   ======================================================================== */

// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Start session (hoa_kit_db.php also has session_start, but uses @ suppression)
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Load Composer autoloader (needed for the HOAKit\Db centralized data-access wrapper)
require_once(__DIR__ . '/../vendor/autoload.php');

use HOAKit\Db;

include_once("../docs_factory/config.php");
include_once("../hoa_kit_db.php");
require_once(__DIR__ . '/../docs_factory/utilities/publication_catalog.php');

// ============================================================================
// SECURITY: Admin-only access control
// ============================================================================

// Check if user is logged in
if (!isset($_SESSION['login']) || !$_SESSION['login']) {
    $_SESSION['intended_url'] = $_SERVER['REQUEST_URI'];
    header("Location: /pages/login.php");
    exit;
}

// Refresh role from database to avoid stale-session admin access.
$currentUid = (int)($_SESSION['uid'] ?? 0);
if ($currentUid > 0) {
    $roleRow = Db::fetchOne('SELECT user_type FROM users WHERE uid = ? LIMIT 1', [$currentUid]);
    if ($roleRow !== null) {
        $_SESSION['user_type'] = (int)($roleRow['user_type'] ?? USER_TYPE_USER);
        $_SESSION['is_admin'] = ($_SESSION['user_type'] === USER_TYPE_ADMIN) ? 1 : 0;
    }
}

// Verify admin role
if (!isset($_SESSION['user_type']) || (int)$_SESSION['user_type'] !== USER_TYPE_ADMIN) {
    // Not an admin - redirect to main app
    header("Location: /pages/profiler_form.php");
    exit;
}

// At this point, user is verified admin
$is_admin = true;

// ============================================================================
// ADMIN DASHBOARD DATA PROVIDER CLASS
// ============================================================================

class AdminDashboard
{
    private $conn;

    public function __construct($db_connection)
    {
        $this->conn = $db_connection;
    }

    /**
     * Get all dashboard statistics
     */
    public function getStatistics()
    {
        return [
            'associations' => $this->getAssociationStats(),
            'users' => $this->getUserStats(),
            'authors' => $this->getAuthorStats(),
            'templates' => $this->getTemplateStats(),
            'documents' => $this->getDocumentStats(),
            'trends' => $this->getTrendData()
        ];
    }

    /**
     * Get association statistics from `associations` table
     */
    private function getAssociationStats()
    {
        $stats = [
            'total' => 0,
            'active_30_days' => 0,
            'active_90_days' => 0,
            'avg_documents' => 0
        ];

        // Total associations
        $result = $this->conn->query("SELECT COUNT(*) as total FROM associations");
        if ($result && $row = $result->fetch_assoc()) {
            $stats['total'] = (int)$row['total'];
        }

        // Active in last 30 days
        $result = $this->conn->query("
            SELECT COUNT(*) as total 
            FROM associations 
            WHERE last_activity >= DATE_SUB(NOW(), INTERVAL 30 DAY)
        ");
        if ($result && $row = $result->fetch_assoc()) {
            $stats['active_30_days'] = (int)$row['total'];
        }

        // Active in last 90 days
        $result = $this->conn->query("
            SELECT COUNT(*) as total 
            FROM associations 
            WHERE last_activity >= DATE_SUB(NOW(), INTERVAL 90 DAY)
        ");
        if ($result && $row = $result->fetch_assoc()) {
            $stats['active_90_days'] = (int)$row['total'];
        }

        // Average documents per association
        if ($stats['total'] > 0) {
            $result = $this->conn->query("SELECT AVG(total_downloads) as avg_docs FROM associations");
            if ($result && $row = $result->fetch_assoc()) {
                $stats['avg_documents'] = round($row['avg_docs'], 1);
            }
        }

        return $stats;
    }

    /**
     * Get user statistics
     */
    private function getUserStats()
    {
        $stats = [
            'total' => 0,
            'new_this_month' => 0,
            'new_this_quarter' => 0,
            'with_profiles' => 0
        ];

        // Total registered users
        $result = $this->conn->query("SELECT COUNT(*) as total FROM users");
        if ($result && $row = $result->fetch_assoc()) {
            $stats['total'] = (int)$row['total'];
        }

        // Users with at least one download
        $result = $this->conn->query("
            SELECT COUNT(DISTINCT user_id) as with_profiles 
            FROM published
        ");
        if ($result && $row = $result->fetch_assoc()) {
            $stats['with_profiles'] = (int)$row['with_profiles'];
        }

        // Note: User creation date tracking requires adding date_created field to users table
        $stats['new_this_month'] = 0;
        $stats['new_this_quarter'] = 0;

        return $stats;
    }

    /**
     * Get author statistics
     */
    private function getAuthorStats()
    {
        $stats = [
            'total' => 0,
            'with_published_templates' => 0,
            'avg_templates_per_author' => 0
        ];

        // Count users with author mode enabled
        $result = $this->conn->query("
            SELECT COUNT(*) as total 
            FROM user_info 
            WHERE enable_author_mode = 1
        ");
        if ($result && $row = $result->fetch_assoc()) {
            $stats['total'] = (int)$row['total'];
        }

        // Count authors with published templates
        $result = $this->conn->query("
            SELECT COUNT(DISTINCT pub_author_ID) as with_templates 
            FROM publications 
            WHERE pub_author_ID IS NOT NULL
        ");
        if ($result && $row = $result->fetch_assoc()) {
            $stats['with_published_templates'] = (int)$row['with_templates'];
        }

        // Average templates per author
        if ($stats['with_published_templates'] > 0) {
            $result = $this->conn->query("SELECT COUNT(*) as total_templates FROM publications");
            if ($result && $row = $result->fetch_assoc()) {
                $stats['avg_templates_per_author'] = round($row['total_templates'] / $stats['with_published_templates'], 1);
            }
        }

        return $stats;
    }

    /**
     * Get template statistics from publications table
     */
    private function getTemplateStats()
    {
        $stats = [
            'total_published' => 0,
            'by_category' => [],
            'top_10_by_usage' => [],
            'total_categories' => 0
        ];

        // Count total published templates
        $result = $this->conn->query("SELECT COUNT(*) as total FROM publications");
        if ($result && $row = $result->fetch_assoc()) {
            $stats['total_published'] = (int)$row['total'];
        }

        // Templates by category (from published downloads, not publications table)
        $result = $this->conn->query("
            SELECT pub_category, COUNT(DISTINCT pub_id) as count 
            FROM published 
            WHERE pub_category IS NOT NULL AND pub_category != ''
            GROUP BY pub_category 
            ORDER BY count DESC
        ");
        if ($result) {
            while ($row = $result->fetch_assoc()) {
                $stats['by_category'][] = [
                    'name' => $row['pub_category'],
                    'count' => (int)$row['count']
                ];
            }
        }
        $stats['total_categories'] = count($stats['by_category']);

        // Top 10 templates by actual usage (from published table)
        $result = $this->conn->query("
            SELECT 
                p.pub_title,
                d.pub_category,
                COUNT(d.id) as downloads
            FROM publications p
            LEFT JOIN published d ON p.pub_id = d.pub_id
            GROUP BY p.pub_id, d.pub_category
            ORDER BY downloads DESC
            LIMIT 10
        ");
        if ($result) {
            while ($row = $result->fetch_assoc()) {
                $stats['top_10_by_usage'][] = [
                    'title' => $row['pub_title'],
                    'category' => $row['pub_category'] ?: 'Uncategorized',
                    'downloads' => (int)$row['downloads']
                ];
            }
        }

        return $stats;
    }

    /**
     * Get document statistics from published table
     */
    private function getDocumentStats()
    {
        $stats = [
            'total_generated' => 0,
            'this_month' => 0,
            'this_week' => 0,
            'by_origin' => ['user' => 0, 'author' => 0],
            'by_format' => []
        ];

        // Total documents published/downloaded
        $result = $this->conn->query("SELECT COUNT(*) as total FROM published");
        if ($result && $row = $result->fetch_assoc()) {
            $stats['total_generated'] = (int)$row['total'];
        }

        // Documents this month
        $result = $this->conn->query("
            SELECT COUNT(*) as total 
            FROM published 
            WHERE download_date >= DATE_SUB(NOW(), INTERVAL 30 DAY)
        ");
        if ($result && $row = $result->fetch_assoc()) {
            $stats['this_month'] = (int)$row['total'];
        }

        // Documents this week
        $result = $this->conn->query("
            SELECT COUNT(*) as total 
            FROM published 
            WHERE download_date >= DATE_SUB(NOW(), INTERVAL 7 DAY)
        ");
        if ($result && $row = $result->fetch_assoc()) {
            $stats['this_week'] = (int)$row['total'];
        }

        // By origin (user vs author)
        $result = $this->conn->query("
            SELECT origin, COUNT(*) as count 
            FROM published 
            GROUP BY origin
        ");
        if ($result) {
            while ($row = $result->fetch_assoc()) {
                $stats['by_origin'][$row['origin']] = (int)$row['count'];
            }
        }

        // By output format
        $result = $this->conn->query("
            SELECT output_format, COUNT(*) as count 
            FROM published 
            WHERE output_format IS NOT NULL
            GROUP BY output_format 
            ORDER BY count DESC
        ");
        if ($result) {
            while ($row = $result->fetch_assoc()) {
                $stats['by_format'][] = [
                    'format' => $row['output_format'],
                    'count' => (int)$row['count']
                ];
            }
        }

        return $stats;
    }

    /**
     * Get trend data for charts
     */
    private function getTrendData()
    {
        $trends = [
            'document_downloads' => $this->getDocumentDownloadTrend(),
            'template_popularity' => $this->getTemplatePopularityTrend()
        ];

        return $trends;
    }

    /**
     * Get document download trend (last 12 months)
     */
    private function getDocumentDownloadTrend()
    {
        $trend = [];

        $result = $this->conn->query("
            SELECT 
                DATE_FORMAT(download_date, '%Y-%m') as month,
                COUNT(*) as downloads
            FROM published
            WHERE download_date >= DATE_SUB(NOW(), INTERVAL 12 MONTH)
            GROUP BY DATE_FORMAT(download_date, '%Y-%m')
            ORDER BY month ASC
        ");

        if ($result) {
            while ($row = $result->fetch_assoc()) {
                $trend[] = [
                    'month' => $row['month'],
                    'count' => (int)$row['downloads']
                ];
            }
        }

        return $trend;
    }

    /**
     * Get template popularity trend (top 5 templates over last 6 months)
     */
    private function getTemplatePopularityTrend()
    {
        $trend = [];

        $result = $this->conn->query("
            SELECT 
                pub_title,
                COUNT(*) as downloads
            FROM published
            WHERE download_date >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
            AND pub_title IS NOT NULL
            GROUP BY pub_title
            ORDER BY downloads DESC
            LIMIT 5
        ");

        if ($result) {
            while ($row = $result->fetch_assoc()) {
                $trend[] = [
                    'title' => $row['pub_title'],
                    'downloads' => (int)$row['downloads']
                ];
            }
        }

        return $trend;
    }
}

// ============================================================================
// USER PERMISSIONS / SUSPEND / DELETE: all handled via AJAX now
// (docs_factory/utilities/admin_user_actions.php) so the admin doesn't lose
// their scroll position in the table after every action. This page only
// renders the initial table state below.
// ============================================================================

// ============================================================================
// DATABASE MIGRATIONS: read-only status (applying is a deliberate CLI action -
// see /migrate.php - never triggered from this web dashboard).
// ============================================================================
$migration_files = glob(__DIR__ . '/../migrations/*.sql') ?: [];
sort($migration_files);
$migration_applied = [];
$migrationsTableCheck = Db::fetchAll("SHOW TABLES LIKE 'schema_migrations'");
if (!empty($migrationsTableCheck)) {
    foreach (Db::fetchAll('SELECT filename, applied_at FROM schema_migrations') as $row) {
        $migration_applied[$row['filename']] = $row['applied_at'];
    }
}
$migration_pending = [];
foreach ($migration_files as $migrationFile) {
    $migrationName = basename($migrationFile);
    if (!isset($migration_applied[$migrationName])) {
        $migration_pending[] = $migrationName;
    }
}

// Load all users for permissions table
$users_for_perms = Db::fetchAll(
    'SELECT u.uid, u.login_email, ui.name_first, ui.name_last, ui.organization,
            IFNULL(u.user_type, 0) AS user_type,
            IFNULL(u.is_suspended, 0) AS is_suspended,
            IFNULL(ui.enable_author_mode, 0) AS enable_author_mode,
            IFNULL(ui.enable_legal_maint, 0) AS enable_legal_maint,
            IFNULL(ui.enable_system_legal_maint, 0) AS enable_system_legal_maint
     FROM users u LEFT JOIN user_info ui ON u.uid=ui.uid
    ORDER BY u.uid ASC'
);

// Template catalog: what Create Documents lists, and administrator settings for each entry
$catalog_entries = fetchCatalogEntriesForAdmin();
foreach ($catalog_entries as &$catalog_entry) {
    $catalog_entry['status'] = catalogEntryStatus($catalog_entry, $path_publications);
}
unset($catalog_entry);

// Initialize dashboard
$dashboard = new AdminDashboard($conn);
$stats = $dashboard->getStatistics();

?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Site Administration - HOA Directors' Survival Kit</title>

    <!-- Bootstrap CSS -->
    <link href="/css/bootstrap.min.css" rel="stylesheet">
    <link href="/css/style_sheet.css" rel="stylesheet">

    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">

    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>

    <style>
        .admin-container {
            padding: 20px;
            max-width: 1400px;
            margin: 0 auto;
        }

        .admin-header {
            background: linear-gradient(135deg, #1e3a5f 0%, #2c5282 100%);
            color: white;
            padding: 30px;
            border-radius: 8px;
            margin-bottom: 30px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
        }

        .admin-header h1 {
            margin: 0;
            font-size: 2em;
            font-weight: 300;
        }

        .admin-header .subtitle {
            margin-top: 10px;
            opacity: 0.9;
            font-size: 1.1em;
        }

        .admin-header .last-updated {
            margin-top: 15px;
            font-size: 0.9em;
            opacity: 0.8;
        }

        .stats-overview {
            margin-bottom: 30px;
        }

        .stat-card {
            background: white;
            border-radius: 8px;
            padding: 25px;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
            height: 100%;
            transition: transform 0.2s, box-shadow 0.2s;
        }

        .stat-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.15);
        }

        .stat-card .icon {
            font-size: 2.5em;
            margin-bottom: 15px;
        }

        .stat-card h3 {
            font-size: 2.2em;
            font-weight: bold;
            margin: 10px 0;
            color: #2c3e50;
        }

        .stat-card p {
            color: #7f8c8d;
            margin: 0;
            font-size: 1em;
        }

        .stat-card .trend {
            display: inline-block;
            margin-top: 10px;
            padding: 5px 10px;
            border-radius: 4px;
            font-size: 0.85em;
            font-weight: 500;
        }

        .trend.positive {
            background: #d4edda;
            color: #155724;
        }

        .trend.neutral {
            background: #e7f3ff;
            color: #004085;
        }

        .chart-section {
            background: white;
            border-radius: 8px;
            padding: 25px;
            margin-bottom: 20px;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
        }

        .chart-section h2 {
            font-size: 1.3em;
            margin-bottom: 20px;
            color: #2c3e50;
            font-weight: 500;
        }

        .chart-section canvas {
            max-height: 250px;
            height: 250px !important;
        }

        .top-templates-list {
            list-style: none;
            padding: 0;
        }

        .top-templates-list li {
            padding: 12px;
            margin-bottom: 8px;
            background: #f8f9fa;
            border-radius: 4px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .top-templates-list li:hover {
            background: #e9ecef;
        }

        .template-rank {
            font-weight: bold;
            color: #6c757d;
            margin-right: 10px;
        }

        .template-title {
            flex-grow: 1;
        }

        .template-downloads {
            background: #007bff;
            color: white;
            padding: 4px 12px;
            border-radius: 12px;
            font-size: 0.9em;
            font-weight: 500;
        }

        /* Icon colors */
        .icon-blue {
            color: #3498db;
        }

        .icon-green {
            color: #28a745;
        }

        .icon-orange {
            color: #fd7e14;
        }

        .icon-purple {
            color: #6f42c1;
        }
    </style>
</head>

<body>
    <?php include_once("nav_header.php"); ?>

    <div class="admin-container">
        <!-- Dashboard Header -->
        <div class="admin-header">
            <h1><i class="fas fa-tachometer-alt"></i> Site Administration Dashboard</h1>
            <div class="subtitle">Comprehensive analytics and site management</div>
            <div class="last-updated">
                Last updated: <?php echo date('F j, Y g:i A'); ?>
            </div>
        </div>

        <!-- Quick Stats Cards -->
        <div class="row stats-overview">
            <!-- Total Users -->
            <div class="col-lg-3 col-md-6 mb-4">
                <div class="stat-card">
                    <div class="icon icon-blue">
                        <i class="fas fa-users"></i>
                    </div>
                    <h3><?php echo number_format($stats['users']['total']); ?></h3>
                    <p>Total Users</p>
                    <?php if ($stats['users']['with_profiles'] > 0): ?>
                        <span class="trend neutral">
                            <?php echo $stats['users']['with_profiles']; ?> active
                        </span>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Total Associations -->
            <div class="col-lg-3 col-md-6 mb-4">
                <div class="stat-card">
                    <div class="icon icon-green">
                        <i class="fas fa-building"></i>
                    </div>
                    <h3><?php echo number_format($stats['associations']['total']); ?></h3>
                    <p>Associations</p>
                    <span class="trend neutral">
                        <?php echo $stats['associations']['active_30_days']; ?> active this month
                    </span>
                </div>
            </div>

            <!-- Total Authors -->
            <div class="col-lg-3 col-md-6 mb-4">
                <div class="stat-card">
                    <div class="icon icon-purple">
                        <i class="fas fa-user-edit"></i>
                    </div>
                    <h3><?php echo number_format($stats['authors']['total']); ?></h3>
                    <p>Template Authors</p>
                    <span class="trend neutral">
                        <?php echo $stats['authors']['with_published_templates']; ?> published
                    </span>
                </div>
            </div>

            <!-- Total Documents -->
            <div class="col-lg-3 col-md-6 mb-4">
                <div class="stat-card">
                    <div class="icon icon-orange">
                        <i class="fas fa-file-download"></i>
                    </div>
                    <h3><?php echo number_format($stats['documents']['total_generated']); ?></h3>
                    <p>Documents Downloaded</p>
                    <?php if ($stats['documents']['this_month'] > 0): ?>
                        <span class="trend positive">
                            +<?php echo $stats['documents']['this_month']; ?> this month
                        </span>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Charts Row -->
        <div class="row">
            <!-- Document Downloads Trend -->
            <div class="col-lg-6 mb-4">
                <div class="chart-section">
                    <h2><i class="fas fa-chart-line"></i> Document Downloads (Last 12 Months)</h2>
                    <canvas id="downloadsChart" height="250"></canvas>
                </div>
            </div>

            <!-- Top Templates -->
            <div class="col-lg-6 mb-4">
                <div class="chart-section">
                    <h2><i class="fas fa-trophy"></i> Top Templates (Last 6 Months)</h2>
                    <?php if (count($stats['trends']['template_popularity']) > 0): ?>
                        <ul class="top-templates-list">
                            <?php foreach ($stats['trends']['template_popularity'] as $index => $template): ?>
                                <li>
                                    <span class="template-rank">#<?php echo $index + 1; ?></span>
                                    <span class="template-title"><?php echo htmlspecialchars($template['title']); ?></span>
                                    <span class="template-downloads"><?php echo number_format($template['downloads']); ?> downloads</span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php else: ?>
                        <p class="text-muted">No download data available yet.</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- ================================================================
             DATABASE MIGRATIONS SECTION (read-only status)
             ================================================================ -->
        <div class="row mt-4">
            <div class="col-12">
                <div class="chart-section">
                    <h2><i class="fas fa-database"></i> Database Migrations</h2>
                    <p class="text-muted" style="font-size:0.88em">
                        Status only - applying a migration is a deliberate command-line step
                        (<code>php migrate.php apply</code>) run by a developer on each environment,
                        never triggered from this page. See <code>Server_Deployment_Technical_Reference.md</code>
                        "Ongoing Schema Changes" for the full workflow.
                    </p>
                    <?php if (empty($migration_pending)): ?>
                        <div class="alert alert-success" style="margin-bottom:0;">
                            This environment's database is up to date -
                            <?php echo count($migration_applied); ?> migration(s) applied, none pending.
                        </div>
                    <?php else: ?>
                        <div class="alert alert-warning" style="margin-bottom:0;">
                            <?php echo count($migration_pending); ?> migration(s) pending on this environment:
                            <ul style="margin:6px 0 0 0;">
                                <?php foreach ($migration_pending as $pendingFile): ?>
                                    <li><code><?php echo htmlspecialchars($pendingFile); ?></code></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- ================================================================
             USER PERMISSIONS SECTION
             ================================================================ -->
        <div class="row mt-4">
            <div class="col-12">
                <div class="chart-section">
                    <h2><i class="fas fa-user-shield"></i> User Permissions</h2>
                    <div id="userActionAlerts"></div>
                    <p class="text-muted" style="font-size:0.88em">
                        <strong>Role (user_type)</strong> &mdash; Account-level access code stored in <code>users.user_type</code>.<br>
                        <strong>Author Mode</strong> &mdash; User can create and test templates.<br>
                        <strong>Legal Maint</strong> &mdash; Author can create/edit files in their own jurisdiction legal packages (attorney permission).<br>
                        <strong>System Legal Maint</strong> &mdash; User can also edit the system-base legal package layer (kit maintainer only).
                    </p>
                    <div class="table-responsive">
                        <table class="table table-sm table-hover" style="font-size:0.9em">
                            <thead class="thead-light">
                                <tr>
                                    <th>User ID</th>
                                    <th>Name</th>
                                    <th>Email</th>
                                    <th>Organization</th>
                                    <th class="text-center">Status</th>
                                    <th class="text-center">Role<br>(0-9)</th>
                                    <th class="text-center">Author<br>Mode</th>
                                    <th class="text-center">Legal<br>Maint</th>
                                    <th class="text-center">System Legal<br>Maint</th>
                                    <th></th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php $roleOptions = $user_type_role_options ?? []; ?>
                                <?php foreach ($users_for_perms as $u): ?>
                                    <?php $isSelfRow = ((int)$u['uid'] === (int)($_SESSION['uid'] ?? 0)); ?>
                                    <?php $isSuspended = !empty($u['is_suspended']); ?>
                                    <tr id="user-row-<?php echo (int)$u['uid']; ?>" data-uid="<?php echo (int)$u['uid']; ?>">
                                        <td><?php echo (int)$u['uid']; ?></td>
                                        <td><?php echo htmlspecialchars(trim($u['name_first'] . ' ' . $u['name_last'])); ?></td>
                                        <td><?php echo htmlspecialchars($u['login_email']); ?></td>
                                        <td><?php echo htmlspecialchars($u['organization'] ?? '&mdash;'); ?></td>
                                        <td class="text-center user-status-cell">
                                            <span class="badge <?php echo $isSuspended ? 'badge-warning' : 'badge-success'; ?>">
                                                <?php echo $isSuspended ? 'Suspended' : 'Active'; ?>
                                            </span>
                                        </td>
                                        <td class="text-center">
                                            <select class="user-type-select form-control form-control-sm" style="min-width: 180px; display: inline-block;" <?php echo $isSelfRow ? 'disabled' : ''; ?>>
                                                <?php foreach ($roleOptions as $roleValue => $roleInfo): ?>
                                                    <option value="<?php echo (int)$roleValue; ?>" <?php echo ((int)$u['user_type'] === (int)$roleValue) ? 'selected' : ''; ?> title="<?php echo htmlspecialchars($roleInfo['description']); ?>">
                                                        <?php echo htmlspecialchars($roleInfo['label']); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                            <?php if ($isSelfRow): ?>
                                                <div class="text-muted" style="font-size:0.75em;">locked (you)</div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-center">
                                            <input type="checkbox" class="user-enable-author-mode" <?php echo $u['enable_author_mode'] ? 'checked' : ''; ?>>
                                        </td>
                                        <td class="text-center">
                                            <input type="checkbox" class="user-enable-legal-maint" <?php echo $u['enable_legal_maint'] ? 'checked' : ''; ?>>
                                        </td>
                                        <td class="text-center">
                                            <input type="checkbox" class="user-enable-system-legal-maint" <?php echo $u['enable_system_legal_maint'] ? 'checked' : ''; ?>>
                                        </td>
                                        <td>
                                            <button type="button" class="btn btn-sm btn-outline-primary user-action-save">Save</button>
                                        </td>
                                        <td>
                                            <?php if ($isSelfRow): ?>
                                                <span class="text-muted" style="font-size:0.8em;">&mdash;</span>
                                            <?php else: ?>
                                                <button type="button" class="btn btn-sm user-action-suspend <?php echo $isSuspended ? 'btn-outline-success' : 'btn-outline-warning'; ?>"
                                                    data-suspended="<?php echo $isSuspended ? '1' : '0'; ?>">
                                                    <?php echo $isSuspended ? 'Reactivate' : 'Suspend'; ?>
                                                </button>
                                                <button type="button" class="btn btn-sm btn-outline-danger user-action-delete">
                                                    Delete
                                                </button>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- ================================================================
             TEMPLATE CATALOG SECTION
             ================================================================ -->
        <div class="row mt-4">
            <div class="col-12">
                <div class="chart-section">
                    <h2><i class="fas fa-book"></i> Template Catalog</h2>
                    <div id="catalogActionAlerts"></div>
                    <p class="text-muted" style="font-size:0.88em">
                        Entries are created and updated when authors submit templates; titles, files, and type come
                        from the template and are refreshed on each submission. The settings here belong to
                        administrators and survive resubmission.<br>
                        <strong>Shown</strong> &mdash; Listed in Create Documents (unchecked hides the entry; nothing is deleted).<br>
                        <strong>Featured</strong> &mdash; Position at the top of its section (1 = first) with a &#9733; Featured badge; blank = not featured.
                        Other entries follow alphabetically by title.
                    </p>
                    <?php if (empty($catalog_entries)): ?>
                        <div class="alert alert-info" style="margin-bottom:0;">No templates have been submitted to the catalog yet.</div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-sm table-hover" style="font-size:0.9em">
                                <thead class="thead-light">
                                    <tr>
                                        <th>ID</th>
                                        <th>Title</th>
                                        <th>Author</th>
                                        <th>Template / entry file</th>
                                        <th class="text-center">Type</th>
                                        <th class="text-center">Uses</th>
                                        <th class="text-center">Shown</th>
                                        <th class="text-center">Featured<br>(1-999)</th>
                                        <th>Status</th>
                                        <th></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($catalog_entries as $entry): ?>
                                        <tr data-pub-id="<?php echo (int)$entry['pub_id']; ?>">
                                            <td><?php echo (int)$entry['pub_id']; ?></td>
                                            <td>
                                                <?php echo htmlspecialchars((string)$entry['pub_title']); ?>
                                                <?php if (!empty($entry['pub_subtitle'])): ?>
                                                    <div class="text-muted" style="font-size:0.85em;"><?php echo htmlspecialchars((string)$entry['pub_subtitle']); ?></div>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php echo htmlspecialchars(trim(($entry['name_first'] ?? '') . ' ' . ($entry['name_last'] ?? '')) ?: ('Author #' . (int)$entry['pub_author_ID'])); ?>
                                                <?php if (!empty($entry['organization'])): ?>
                                                    <div class="text-muted" style="font-size:0.85em;"><?php echo htmlspecialchars((string)$entry['organization']); ?></div>
                                                <?php endif; ?>
                                            </td>
                                            <td style="font-size:0.85em;">
                                                <?php echo htmlspecialchars((string)($entry['pub_template_folder'] ?? '')); ?><br>
                                                <code><?php echo htmlspecialchars((string)$entry['pub_filename']); ?></code>
                                            </td>
                                            <td class="text-center"><?php echo $entry['pub_kind'] === 'companion' ? 'Companion' : 'Publication'; ?></td>
                                            <td class="text-center"><?php echo number_format((int)$entry['uses']); ?></td>
                                            <td class="text-center">
                                                <input type="checkbox" class="catalog-enabled" <?php echo (int)$entry['pub_enable'] === 1 ? 'checked' : ''; ?>>
                                            </td>
                                            <td class="text-center">
                                                <input type="number" min="1" max="999" step="1" class="catalog-pin-order form-control form-control-sm" style="width:80px; display:inline-block;"
                                                    value="<?php echo $entry['pub_pin_order'] === null ? '' : (int)$entry['pub_pin_order']; ?>">
                                            </td>
                                            <td class="catalog-status" style="font-size:0.85em;">
                                                <span class="badge <?php echo $entry['status']['listed'] ? 'badge-success' : 'badge-secondary'; ?>"><?php echo $entry['status']['listed'] ? 'Listed' : 'Not listed'; ?></span>
                                                <div class="catalog-status-reason text-muted"><?php echo htmlspecialchars($entry['status']['reason']); ?></div>
                                            </td>
                                            <td>
                                                <button type="button" class="btn btn-sm btn-outline-primary catalog-action-save">Save</button>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Legal Packages admin moved to nav dropdown (accessible to legal-maint users, not just admin) -->

        <!-- Additional Stats Row -->
        <div class="row">
            <!-- Templates by Category -->
            <div class="col-lg-6 mb-4">
                <div class="chart-section">
                    <h2><i class="fas fa-folder-open"></i> Templates by Category</h2>
                    <canvas id="categoryChart" height="250"></canvas>
                </div>
            </div>

            <!-- Output Format Preferences -->
            <div class="col-lg-6 mb-4">
                <div class="chart-section">
                    <h2><i class="fas fa-file-alt"></i> Output Format Preferences</h2>
                    <canvas id="formatChart" height="250"></canvas>
                </div>
            </div>
        </div>
    </div>

    <!-- jQuery and Bootstrap JS (required for nav dropdowns) -->
    <script src="../js/jquery-3.5.1.min.js"></script>
    <script src="../js/popper.min.js"></script>
    <script src="../js/bootstrap-4.4.1.js"></script>

    <!-- User Permissions table actions (AJAX - keeps scroll position after Save/Suspend/Delete) -->
    <script>
        (function() {
            const ENDPOINT = '/docs_factory/utilities/admin_user_actions.php';
            const ADMIN_ROLE_VALUE = <?php echo (int)USER_TYPE_ADMIN; ?>;

            function showAlert(message, type) {
                const container = document.getElementById('userActionAlerts');
                if (!container) return;
                const div = document.createElement('div');
                div.className = 'alert alert-' + type + ' alert-dismissible';
                const text = document.createTextNode(message);
                div.appendChild(text);
                const closeBtn = document.createElement('button');
                closeBtn.type = 'button';
                closeBtn.className = 'close';
                closeBtn.setAttribute('data-dismiss', 'alert');
                closeBtn.innerHTML = '&times;';
                div.appendChild(closeBtn);
                container.prepend(div);
            }

            function postAction(payload) {
                return fetch(ENDPOINT, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded'
                    },
                    body: new URLSearchParams(payload).toString()
                }).then((r) => r.json());
            }

            document.addEventListener('click', function(e) {
                const saveBtn = e.target.closest('.user-action-save');
                const suspendBtn = e.target.closest('.user-action-suspend');
                const deleteBtn = e.target.closest('.user-action-delete');

                if (saveBtn) {
                    const row = saveBtn.closest('tr');
                    const uid = row.dataset.uid;
                    const select = row.querySelector('.user-type-select');
                    const payload = {
                        action: 'update_user_perms',
                        uid: uid,
                        user_type: select.disabled ? ADMIN_ROLE_VALUE : select.value
                    };
                    if (row.querySelector('.user-enable-author-mode').checked) payload.enable_author_mode = '1';
                    if (row.querySelector('.user-enable-legal-maint').checked) payload.enable_legal_maint = '1';
                    if (row.querySelector('.user-enable-system-legal-maint').checked) payload.enable_system_legal_maint = '1';

                    saveBtn.disabled = true;
                    postAction(payload).then((res) => {
                        saveBtn.disabled = false;
                        showAlert(res.message, res.success ? 'success' : 'danger');
                    }).catch(() => {
                        saveBtn.disabled = false;
                        showAlert('Network error saving permissions.', 'danger');
                    });
                } else if (suspendBtn) {
                    const row = suspendBtn.closest('tr');
                    const uid = row.dataset.uid;
                    const currentlySuspended = suspendBtn.dataset.suspended === '1';
                    const confirmMsg = currentlySuspended ?
                        'Reactivate this user\u2019s account so they can log in again?' :
                        'Suspend this user\u2019s account? They will not be able to log in until reactivated.';
                    if (!confirm(confirmMsg)) return;

                    suspendBtn.disabled = true;
                    postAction({
                        action: 'toggle_suspend_user',
                        uid: uid,
                        new_suspended: currentlySuspended ? '0' : '1'
                    }).then((res) => {
                        suspendBtn.disabled = false;
                        showAlert(res.message, res.success ? 'warning' : 'danger');
                        if (res.success) {
                            const isSuspendedNow = String(res.is_suspended) === '1';
                            const badge = row.querySelector('.user-status-cell .badge');
                            badge.textContent = isSuspendedNow ? 'Suspended' : 'Active';
                            badge.classList.toggle('badge-warning', isSuspendedNow);
                            badge.classList.toggle('badge-success', !isSuspendedNow);
                            suspendBtn.textContent = isSuspendedNow ? 'Reactivate' : 'Suspend';
                            suspendBtn.classList.toggle('btn-outline-warning', !isSuspendedNow);
                            suspendBtn.classList.toggle('btn-outline-success', isSuspendedNow);
                            suspendBtn.dataset.suspended = isSuspendedNow ? '1' : '0';
                        }
                    }).catch(() => {
                        suspendBtn.disabled = false;
                        showAlert('Network error updating suspension status.', 'danger');
                    });
                } else if (deleteBtn) {
                    const row = deleteBtn.closest('tr');
                    const uid = row.dataset.uid;
                    if (!confirm('Permanently delete this user account? This cannot be undone.')) return;

                    deleteBtn.disabled = true;
                    postAction({
                        action: 'delete_user',
                        uid: uid
                    }).then((res) => {
                        showAlert(res.message, res.success ? 'success' : 'danger');
                        if (res.success) {
                            row.style.transition = 'opacity 0.3s';
                            row.style.opacity = '0';
                            setTimeout(() => row.remove(), 300);
                        } else {
                            deleteBtn.disabled = false;
                        }
                    }).catch(() => {
                        deleteBtn.disabled = false;
                        showAlert('Network error deleting user.', 'danger');
                    });
                }
            });
        })();
    </script>

    <!-- Template Catalog actions (AJAX, same pattern as User Permissions) -->
    <script>
        (function() {
            const ENDPOINT = '/docs_factory/utilities/admin_catalog_actions.php';

            function showCatalogAlert(message, type) {
                const container = document.getElementById('catalogActionAlerts');
                if (!container) return;
                const div = document.createElement('div');
                div.className = 'alert alert-' + type + ' alert-dismissible';
                div.appendChild(document.createTextNode(message));
                const closeBtn = document.createElement('button');
                closeBtn.type = 'button';
                closeBtn.className = 'close';
                closeBtn.setAttribute('data-dismiss', 'alert');
                closeBtn.innerHTML = '&times;';
                div.appendChild(closeBtn);
                container.prepend(div);
            }

            document.addEventListener('click', function(e) {
                const saveBtn = e.target.closest('.catalog-action-save');
                if (!saveBtn) return;
                const row = saveBtn.closest('tr');
                const payload = {
                    action: 'update_catalog_entry',
                    pub_id: row.dataset.pubId,
                    enabled: row.querySelector('.catalog-enabled').checked ? '1' : '0',
                    pin_order: row.querySelector('.catalog-pin-order').value.trim()
                };
                saveBtn.disabled = true;
                fetch(ENDPOINT, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded'
                    },
                    body: new URLSearchParams(payload).toString()
                }).then((r) => r.json()).then((res) => {
                    saveBtn.disabled = false;
                    showCatalogAlert(res.message, res.success ? 'success' : 'danger');
                    if (!res.success) return;
                    row.querySelector('.catalog-enabled').checked = String(res.enabled) === '1';
                    row.querySelector('.catalog-pin-order').value = res.pin_order === null ? '' : res.pin_order;
                    const badge = row.querySelector('.catalog-status .badge');
                    badge.textContent = res.listed ? 'Listed' : 'Not listed';
                    badge.classList.toggle('badge-success', res.listed);
                    badge.classList.toggle('badge-secondary', !res.listed);
                    row.querySelector('.catalog-status-reason').textContent = res.status;
                }).catch(() => {
                    saveBtn.disabled = false;
                    showCatalogAlert('Network error saving the catalog entry.', 'danger');
                });
            });
        })();
    </script>

    <!-- Chart.js Configuration -->
    <script>
        // Wait for DOM to be fully loaded
        document.addEventListener('DOMContentLoaded', function() {
            // Check if Chart.js is loaded
            if (typeof Chart === 'undefined') {
                console.error('Chart.js not loaded');
                return;
            }

            // Downloads Trend Chart
            const downloadsCanvas = document.getElementById('downloadsChart');
            if (downloadsCanvas) {
                const downloadsCtx = downloadsCanvas.getContext('2d');
                const downloadsData = <?php echo json_encode($stats['trends']['document_downloads']); ?>;

                new Chart(downloadsCtx, {
                    type: 'line',
                    data: {
                        labels: downloadsData.map(d => d.month),
                        datasets: [{
                            label: 'Downloads',
                            data: downloadsData.map(d => d.count),
                            borderColor: '#3498db',
                            backgroundColor: 'rgba(52, 152, 219, 0.1)',
                            tension: 0.4,
                            fill: true
                        }]
                    },
                    options: {
                        responsive: false,
                        maintainAspectRatio: true,
                        animation: false,
                        plugins: {
                            legend: {
                                display: false
                            }
                        },
                        scales: {
                            y: {
                                beginAtZero: true,
                                ticks: {
                                    precision: 0
                                }
                            }
                        }
                    }
                });
            }

            // Category Chart
            const categoryCanvas = document.getElementById('categoryChart');
            if (categoryCanvas) {
                const categoryCtx = categoryCanvas.getContext('2d');
                const categoryData = <?php echo json_encode($stats['templates']['by_category']); ?>;

                new Chart(categoryCtx, {
                    type: 'bar',
                    data: {
                        labels: categoryData.map(c => c.name),
                        datasets: [{
                            label: 'Templates',
                            data: categoryData.map(c => c.count),
                            backgroundColor: ['#3498db', '#2ecc71', '#e74c3c', '#f39c12', '#9b59b6', '#1abc9c']
                        }]
                    },
                    options: {
                        responsive: false,
                        maintainAspectRatio: true,
                        animation: false,
                        plugins: {
                            legend: {
                                display: false
                            }
                        },
                        scales: {
                            y: {
                                beginAtZero: true,
                                ticks: {
                                    precision: 0
                                }
                            }
                        }
                    }
                });
            }

            // Format Chart
            const formatCanvas = document.getElementById('formatChart');
            if (formatCanvas) {
                const formatCtx = formatCanvas.getContext('2d');
                const formatData = <?php echo json_encode($stats['documents']['by_format']); ?>;

                new Chart(formatCtx, {
                    type: 'doughnut',
                    data: {
                        labels: formatData.map(f => f.format?.toUpperCase() || 'Unknown'),
                        datasets: [{
                            data: formatData.map(f => f.count),
                            backgroundColor: ['#3498db', '#2ecc71', '#e74c3c', '#f39c12', '#9b59b6']
                        }]
                    },
                    options: {
                        responsive: false,
                        maintainAspectRatio: true,
                        animation: false
                    }
                });
            }
        });
    </script>
</body>

</html>