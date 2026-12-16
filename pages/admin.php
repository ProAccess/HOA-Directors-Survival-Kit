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
require_once(__DIR__ . '/../docs_factory/utilities/server_ops.php');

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
$roleRow = $currentUid > 0 ? Db::fetchOne('SELECT user_type, is_suspended FROM users WHERE uid = ? LIMIT 1', [$currentUid]) : null;
$_SESSION['user_type'] = empty($roleRow['is_suspended']) ? (int)($roleRow['user_type'] ?? USER_TYPE_USER) : USER_TYPE_USER;
$_SESSION['is_admin'] = ($_SESSION['user_type'] === USER_TYPE_ADMIN) ? 1 : 0;

// Verify admin role
if (!isset($_SESSION['user_type']) || (int)$_SESSION['user_type'] !== USER_TYPE_ADMIN) {
    // Not an admin - redirect to main app
    header("Location: /pages/profiler_form.php");
    exit;
}

// At this point, user is verified admin
$is_admin = true;
if (empty($_SESSION['catalog_csrf'])) {
    $_SESSION['catalog_csrf'] = bin2hex(random_bytes(32));
}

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
$catalog_entries = catalogDashboardEntries($path_publications);
$catalog_retirements = Db::fetchAll('SELECT * FROM publication_retirements ORDER BY active DESC, id DESC LIMIT 200');
$catalog_revision = catalogDashboardRevision($catalog_entries);
$catalog_order_versions = [];
foreach (['publication', 'companion'] as $kind) {
    $catalog_order_versions[$kind] = catalogOrderVersion(array_values(array_filter(
        $catalog_entries, static fn(array $entry): bool => $entry['pub_kind'] === $kind
    )));
}

// Server operations (backups, restores, errors) run by the host job service; see server_ops.php
$ops_available = opsAvailable();
$ops_associations = $ops_available ? opsAssociations($path_userfiles) : [];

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

        .admin-container code {
            color: #4d4d4d;
        }

        .catalog-table {
            font-size: 0.85em;
        }

        .catalog-table .catalog-author {
            min-width: 100px;
        }

        .catalog-order-section .catalog-drag-handle,
        .catalog-order-section .catalog-move-up,
        .catalog-order-section .catalog-move-down {
            font-size: 0.6125rem;
            padding: 0.175rem 0.35rem;
        }

        .catalog-order-section tr.catalog-drop-before > td {
            box-shadow: inset 0 3px 0 #007bff;
        }

        .catalog-order-section tr.catalog-drop-after > td {
            box-shadow: inset 0 -3px 0 #007bff;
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

        .ops-job-details {
            display: inline;
            margin-left: 0.5rem;
        }

        .ops-job-details > summary,
        .ops-job-details > button {
            font-size: 0.75rem;
            padding: 0.05rem 0.3rem;
            line-height: 1.2;
            vertical-align: baseline;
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
        <div class="alert alert-info">
            <strong>AI usage and estimated cost:</strong>
            <a href="/pages/admin_ai_usage.php">View today, last 7 days, and current month; download detailed CSV</a>.
            Compare application records with provider usage and billing.
        </div>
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
             BACKUPS & SERVER HEALTH, RESTORE FILES, RECENT ERRORS
             Run by the server job service (scripts/vps_ops_agent.py) through
             docs_factory/utilities/admin_ops_actions.php.
             ================================================================ -->
        <div class="row mt-4">
            <div class="col-12">
                <div class="chart-section" id="opsHealth">
                    <h2><i class="fas fa-shield-alt"></i> Backups &amp; Server Health</h2>
                    <?php if (!$ops_available): ?>
                        <div class="alert alert-info" style="margin-bottom:0;">
                            These tools run on the production server and aren't set up on this one.
                            See the Administrators Guide, "Backups and Server Health".
                        </div>
                    <?php else: ?>
                        <div id="opsAlerts"></div>
                        <div class="row" id="opsCards">
                            <?php foreach ([
                                'site' => 'Website',
                                'backup' => 'Last off-site backup',
                                'storage' => 'Off-site storage',
                                'disk' => 'Free disk space',
                                'data' => 'Member data',
                            ] as $cardKey => $cardLabel): ?>
                                <div class="col mb-3">
                                    <div class="stat-card" style="padding:12px;">
                                        <div class="text-muted" style="font-size:0.8em;"><?php echo $cardLabel; ?></div>
                                        <div data-ops-card="<?php echo $cardKey; ?>" style="font-size:1.15em; font-weight:600;">&hellip;</div>
                                        <div data-ops-card-note="<?php echo $cardKey; ?>" class="text-muted" style="font-size:0.8em;"></div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <p class="text-muted" style="font-size:0.85em;">
                            Status as of <span id="opsGeneratedAt">&hellip;</span>.
                            Backups run automatically every night at 2:30 a.m., and before every update.
                        </p>
                        <div class="mb-3">
                            <button type="button" class="btn btn-sm btn-outline-primary ops-job" data-job="backup_now">Back up now</button>
                            <button type="button" class="btn btn-sm btn-outline-primary ops-job" data-job="verify">Test a restore</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary ops-job" data-job="test_alert">Send test alert</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary ops-job" data-job="refresh_status">Refresh status</button>
                        </div>
                        <div id="opsJobPanel" class="alert" style="display:none;">
                            <strong data-job-title></strong>
                            <div data-job-summary></div>
                            <details data-job-details style="display:none;">
                                <summary style="font-size:0.85em;">Details</summary>
                                <pre data-job-output style="max-height:250px; overflow:auto; font-size:0.8em; white-space:pre-wrap;"></pre>
                            </details>
                        </div>
                        <h5 style="font-size:1em; margin-top:1em;">Recent activity</h5>
                        <p class="text-muted" style="font-size:0.85em;">
                            View details to inspect or copy a recorded result. Viewing details does not rerun the operation.
                        </p>
                        <div class="table-responsive">
                            <table class="table table-sm" style="font-size:0.85em;">
                                <thead class="thead-light">
                                    <tr><th>When</th><th>Operation</th><th>Requested by</th><th>Result</th></tr>
                                </thead>
                                <tbody id="opsJobsTable"></tbody>
                            </table>
                        </div>
                        <details>
                            <summary style="font-size:0.9em;">Backups available</summary>
                            <div class="row mt-2" style="font-size:0.85em;">
                                <div class="col-md-6">
                                    <strong>Off-site (Backblaze)</strong> &mdash; can be restored below
                                    <ul id="opsOffsiteList"></ul>
                                </div>
                                <div class="col-md-6">
                                    <strong>On this server</strong> &mdash; taken before updates and restores
                                    <ul id="opsLocalList"></ul>
                                </div>
                            </div>
                        </details>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="row mt-4">
            <div class="col-12">
                <div class="chart-section" id="opsRestore">
                    <h2><i class="fas fa-history"></i> Restore Files</h2>
                    <p class="text-muted" style="font-size:0.88em">
                        Recover an association's files, or a single document, from an off-site backup. Restoring
                        <strong>beside</strong> the current files puts the copy in a dated &ldquo;Restored&rdquo; folder in
                        that association's documents and changes nothing else. <strong>Replacing</strong> the current files
                        saves them in a backup on this server first. The database is never changed here.
                    </p>
                    <?php if (!$ops_available): ?>
                        <div class="alert alert-info" style="margin-bottom:0;">Available on the production server.</div>
                    <?php else: ?>
                        <div class="form-row">
                            <div class="form-group col-md-5">
                                <label for="restoreAssn" style="font-size:0.85em; font-weight:600;">1. Association</label>
                                <select id="restoreAssn" class="form-control form-control-sm">
                                    <option value="">Choose&hellip;</option>
                                    <?php foreach ($ops_associations as $association): ?>
                                        <option value="<?php echo htmlspecialchars($association['id']); ?>">
                                            <?php echo htmlspecialchars(($association['name'] ?: 'Unnamed') . ' (' . $association['id'] . ')'); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group col-md-4">
                                <label for="restoreSnapshot" style="font-size:0.85em; font-weight:600;">2. Backup date</label>
                                <select id="restoreSnapshot" class="form-control form-control-sm"><option value="">Loading&hellip;</option></select>
                            </div>
                            <div class="form-group col-md-3 d-flex align-items-end">
                                <button type="button" id="restoreBrowse" class="btn btn-sm btn-outline-primary">Show files in this backup</button>
                            </div>
                        </div>
                        <div id="restorePicker" style="display:none;">
                            <label style="font-size:0.85em; font-weight:600;">3. What to restore</label>
                            <input type="text" id="restoreFilter" class="form-control form-control-sm mb-2" placeholder="Filter by name">
                            <div style="max-height:320px; overflow:auto; border:1px solid #dee2e6; border-radius:4px;">
                                <table class="table table-sm mb-0" style="font-size:0.85em;">
                                    <tbody id="restoreFiles"></tbody>
                                </table>
                            </div>
                            <div id="restoreTruncated" class="text-muted" style="font-size:0.8em; display:none;">
                                Showing the first matches; type in the filter to narrow the list.
                            </div>
                            <div class="mt-3" style="font-size:0.9em;">
                                <label style="font-size:0.85em; font-weight:600; display:block;">4. How to restore</label>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="restoreMode" id="restoreModeAlongside" value="alongside" checked>
                                    <label class="form-check-label" for="restoreModeAlongside">Beside the current files, in a dated &ldquo;Restored&rdquo; folder (recommended)</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="restoreMode" id="restoreModeReplace" value="replace">
                                    <label class="form-check-label" for="restoreModeReplace">Replace the current files (they are saved in a backup on this server first)</label>
                                </div>
                            </div>
                            <button type="button" id="restoreRun" class="btn btn-sm btn-primary mt-3">Restore</button>
                        </div>
                        <div id="restoreJobPanel" class="alert mt-3" style="display:none;">
                            <strong data-job-title></strong>
                            <div data-job-summary></div>
                            <details data-job-details style="display:none;">
                                <summary style="font-size:0.85em;">Details</summary>
                                <pre data-job-output style="max-height:250px; overflow:auto; font-size:0.8em; white-space:pre-wrap;"></pre>
                            </details>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="row mt-4">
            <div class="col-12">
                <div class="chart-section" id="opsErrorsSection">
                    <h2><i class="fas fa-exclamation-triangle"></i> Recent Errors</h2>
                    <p class="text-muted" style="font-size:0.88em">
                        Errors and warnings the app recorded in the last three days (or since it was last restarted or
                        cleared), oldest first. If something isn't working, copy these and send them to technical support.
                    </p>
                    <?php if (!$ops_available): ?>
                        <div class="alert alert-info" style="margin-bottom:0;">Available on the production server.</div>
                    <?php else: ?>
                        <div id="opsErrorsNote" class="text-muted" style="font-size:0.8em; display:none;"></div>
                        <pre id="opsErrors" style="max-height:300px; overflow:auto; font-size:0.78em; white-space:pre-wrap; background:#f8f9fa; padding:8px; border-radius:4px;">&hellip;</pre>
                        <button type="button" id="opsCopyErrors" class="btn btn-sm btn-outline-secondary">Copy to clipboard</button>
                        <button type="button" id="opsClearErrors" class="btn btn-sm btn-outline-secondary"
                            title="Hide the errors listed now; only new errors will appear">Clear</button>
                        <span class="text-muted" style="font-size:0.8em;">Updated hourly; use Refresh status above for the latest.</span>
                        <div id="opsErrorsJobPanel" class="alert mt-2" style="display:none;">
                            <strong data-job-title></strong>
                            <div data-job-summary></div>
                            <details data-job-details style="display:none;">
                                <summary style="font-size:0.85em;">Details</summary>
                                <pre data-job-output style="max-height:150px; overflow:auto; font-size:0.8em; white-space:pre-wrap;"></pre>
                            </details>
                        </div>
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
                    <div id="catalogActionAlerts" aria-live="polite"></div>
                    <div id="catalogRefreshNotice" class="alert alert-warning" role="status" hidden>
                        The catalog changed. Save or discard your pending edits and close any open dialogs;
                        the dashboard will refresh automatically when it is safe.
                    </div>
                    <div id="catalogCheckWarning" class="alert alert-warning" role="status" hidden>
                        Could not check for catalog changes. Refresh the dashboard after saving your work.
                    </div>
                    <p class="text-muted" style="font-size:0.88em">
                        Entries are created and updated when authors submit templates; titles, files, and type come
                        from the template and are refreshed on each submission. The settings here belong to
                        administrators and survive resubmission.<br>
                        <strong>Shown</strong> &mdash; Listed in Create Documents (unchecked hides the entry; nothing is deleted).
                        Shown and Featured changes save automatically.<br>
                        Drag the handle or use the arrow buttons to reorder entries within each section; changes save automatically.
                        New entries follow the custom order, alphabetically by title.
                        <strong>Featured</strong> adds a &#9733; badge independently of the custom order.
                        <br><strong>Retire package</strong> &mdash; Both choices affect ALL catalog entries sharing its folder.
                        Unpublish removes the distributed package now and preserves development files for resubmission.
                        Schedule permanent deletion freezes and unlists the folder, verifies a private archive, and warns the author:
                        downloads expire after 60 days; cleanup is due after 62 days, only after successful email submission.
                        User documents and publishing history are preserved.
                    </p>
                    <?php if (empty($catalog_entries)): ?>
                        <div class="alert alert-info" style="margin-bottom:0;">No templates have been submitted to the catalog yet.</div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-sm table-hover catalog-table">
                                <thead class="thead-light">
                                    <tr>
                                        <th>Order</th>
                                        <th>ID</th>
                                        <th>Publication</th>
                                        <th class="catalog-author">Author</th>
                                        <th>Template / entry file</th>
                                        <th class="text-center">Type</th>
                                        <th class="text-center">Uses</th>
                                        <th class="text-center">Shown</th>
                                        <th class="text-center">Featured</th>
                                        <th></th>
                                    </tr>
                                </thead>
                                <?php foreach (['publication' => 'Publications', 'companion' => 'Companion items'] as $kind => $sectionLabel): ?>
                                <tbody class="catalog-order-section" data-kind="<?php echo $kind; ?>" data-version="<?php echo $catalog_order_versions[$kind]; ?>">
                                    <tr><th colspan="10" scope="rowgroup"><?php echo $sectionLabel; ?></th></tr>
                                    <?php foreach ($catalog_entries as $entry): if ($entry['pub_kind'] !== $kind) continue; ?>
                                        <tr data-pub-id="<?php echo (int)$entry['pub_id']; ?>">
                                            <td class="text-nowrap">
                                                <button type="button" class="btn btn-sm btn-outline-secondary catalog-drag-handle" draggable="true" style="cursor:grab" aria-label="Drag to reorder <?php echo htmlspecialchars($entry['admin_presentation']['name'], ENT_QUOTES, 'UTF-8'); ?>" title="Drag to reorder">&#9776;</button>
                                                <button type="button" class="btn btn-sm btn-outline-secondary catalog-move-up" aria-label="Move <?php echo htmlspecialchars($entry['admin_presentation']['name'], ENT_QUOTES, 'UTF-8'); ?> up">&#8593;</button>
                                                <button type="button" class="btn btn-sm btn-outline-secondary catalog-move-down" aria-label="Move <?php echo htmlspecialchars($entry['admin_presentation']['name'], ENT_QUOTES, 'UTF-8'); ?> down">&#8595;</button>
                                            </td>
                                            <td><?php echo (int)$entry['pub_id']; ?></td>
                                            <td>
                                                <?php echo htmlspecialchars($entry['admin_presentation']['name']); ?>
                                                <?php if ($entry['admin_presentation']['subtitle'] !== ''): ?>
                                                    <div class="text-muted" style="font-size:0.85em;"><?php echo htmlspecialchars($entry['admin_presentation']['subtitle']); ?></div>
                                                <?php endif; ?>
                                            </td>
                                            <td class="catalog-author">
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
                                                <input type="checkbox" class="catalog-enabled" aria-label="Shown: <?php echo htmlspecialchars($entry['admin_presentation']['name'], ENT_QUOTES, 'UTF-8'); ?>" <?php echo (int)$entry['pub_enable'] === 1 ? 'checked' : ''; ?>>
                                                <small class="catalog-status-reason text-warning d-block" style="font-size:0.8em;" aria-live="polite"><?php echo ((int)$entry['pub_enable'] === 1 || !empty($entry['pub_author_withdrawn'])) && !$entry['status']['listed'] ? htmlspecialchars($entry['status']['reason']) : ''; ?></small>
                                            </td>
                                            <td class="text-center">
                                                <input type="checkbox" class="catalog-featured" aria-label="Featured: <?php echo htmlspecialchars($entry['admin_presentation']['name'], ENT_QUOTES, 'UTF-8'); ?>" <?php echo $entry['pub_pin_order'] === null ? '' : 'checked'; ?>>
                                            </td>
                                            <td>
                                                <button type="button" class="btn btn-sm btn-outline-danger catalog-action-delete">Retire package...</button>
                                                <small class="catalog-save-status d-block" role="status" aria-live="polite"></small>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                                <?php endforeach; ?>
                            </table>
                        </div>
                    <?php endif; ?>
                    <h3 class="mt-4">Publication retirements (UTC)</h3>
                    <p class="text-muted">Pending or failed retirements remain unlisted and frozen. Retry notification starts a new countdown only when accepted.
                        Cancellation restores the recorded visibility settings, not removed files. Cleanup failures retry during daily housekeeping.</p>
                    <div class="table-responsive">
                        <table class="table table-sm">
                            <thead><tr><th>Folder / operation</th><th>Status / administrator</th><th>Notification / deadlines</th><th>Failure / actions</th></tr></thead>
                            <tbody>
                            <?php foreach ($catalog_retirements as $retirement): ?>
                                <tr>
                                    <td><?php echo (int)$retirement['author_id'] . ' / ' . htmlspecialchars($retirement['template_folder']); ?><br><?php echo htmlspecialchars($retirement['operation']); ?></td>
                                    <td><?php echo htmlspecialchars($retirement['status']); ?><br>Requested by #<?php echo (int)$retirement['requested_by']; ?>
                                        at <?php echo gmdate('Y-m-d H:i:s', (int)$retirement['requested_at']); ?>
                                        <?php if ($retirement['canceled_by']): ?><br>Canceled by #<?php echo (int)$retirement['canceled_by']; ?><?php endif; ?>
                                        <?php if ($retirement['finished_at']): ?><br>Finished <?php echo gmdate('Y-m-d H:i:s', (int)$retirement['finished_at']); ?><?php endif; ?>
                                    </td>
                                    <td>
                                        <?php foreach (['notified_at' => 'Email accepted', 'download_until' => 'Download expires', 'cleanup_after' => 'Cleanup due', 'cleanup_started_at' => 'Cleanup started'] as $dateKey => $label): ?>
                                            <?php echo $label . ': ' . ($retirement[$dateKey] === null ? 'not started' : gmdate('Y-m-d H:i:s', (int)$retirement[$dateKey])); ?><br>
                                        <?php endforeach; ?>
                                        <?php echo htmlspecialchars((string)$retirement['notified_email']); ?>
                                    </td>
                                    <td><span class="text-danger"><?php echo htmlspecialchars((string)$retirement['last_error']); ?></span>
                                        <br>Failed attempts: <?php echo (int)$retirement['attempts']; ?>
                                        <?php if ($retirement['active'] && $retirement['operation'] === 'delete' && $retirement['cleanup_started_at'] === null): ?>
                                            <button type="button" class="btn btn-sm btn-outline-secondary catalog-retirement-action" data-action="cancel_retirement" data-id="<?php echo (int)$retirement['id']; ?>">Cancel retirement</button>
                                        <?php endif; ?>
                                        <?php if ($retirement['active'] && in_array($retirement['status'], ['preparing', 'notification_failed', 'unpublishing', 'cleanup_failed', 'cleaning'], true)): ?>
                                            <button type="button" class="btn btn-sm btn-outline-warning catalog-retirement-action" data-action="retry_retirement" data-id="<?php echo (int)$retirement['id']; ?>">Retry</button>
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

    <script>
        const adminDashboardActivity = (() => {
            const baseline = new WeakMap();
            let requests = 0;
            let dragging = false;
            let jobBusy = false;
            const controls = (root) => Array.from(root.querySelectorAll('input:not([type="hidden"]):not([type="button"]):not([type="submit"]), select, textarea'))
                .filter(el => !el.closest('.modal'));
            const value = (el) => el.type === 'checkbox' || el.type === 'radio'
                ? String(el.checked) : el.tagName === 'SELECT' && el.multiple
                    ? JSON.stringify(Array.from(el.selectedOptions, option => option.value)) : el.value;
            const capture = (root) => controls(root).map(el => [el, value(el)]);
            const markSaved = (snapshot) => snapshot.forEach(([el, saved]) => baseline.set(el, saved));
            markSaved(capture(document));
            document.addEventListener('focusin', (event) => {
                const el = event.target;
                if (el.matches('input, select, textarea') && !el.closest('.modal') && !baseline.has(el)) {
                    baseline.set(el, value(el));
                }
            });
            document.addEventListener('input', (event) => {
                const el = event.target;
                if (el.matches('input, select, textarea') && !el.closest('.modal') && !baseline.has(el)) {
                    baseline.set(el, null);
                }
            });
            return {
                capture,
                markSaved,
                setDragging: (value) => { dragging = value; },
                setJobBusy: (value) => { jobBusy = value; },
                fetch: (...args) => {
                    requests++;
                    return fetch(...args).finally(() => { requests--; });
                },
                safeToRefresh: () => !requests && !dragging && !jobBusy
                    && !document.querySelector('.modal.show')
                    && !document.activeElement?.matches('input:not([type="checkbox"]):not([type="radio"]), select, textarea')
                    && !controls(document).some(el => !baseline.has(el) || baseline.get(el) !== value(el))
            };
        })();
    </script>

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
                return adminDashboardActivity.fetch(ENDPOINT, {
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
                    const savedControls = adminDashboardActivity.capture(row);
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
                        if (res.success) adminDashboardActivity.markSaved(savedControls);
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

    <div class="modal fade" id="catalogDeleteModal" tabindex="-1" role="dialog" aria-labelledby="catalogDeleteTitle" aria-hidden="true">
        <div class="modal-dialog"><div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="catalogDeleteTitle">Retire publication package</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button>
            </div>
            <div class="modal-body">
                <p id="catalogDeleteName" class="font-weight-bold"></p>
                <label class="d-block"><input type="radio" name="catalogDeleteScope" value="unpublish" checked> Unpublish: remove distributed package and ALL related catalog rows now; keep development folder. Resubmission is allowed.</label>
                <label class="d-block"><input type="radio" name="catalogDeleteScope" value="delete" id="catalogDeletePackage"> Schedule permanent deletion: hide all entries now; archive, notify, freeze, then remove development folder and distributed package after 62 days.</label>
                <p>Distributed folder: <code id="catalogDeleteFolder"></code></p>
                <ul id="catalogDeleteEntries"></ul>
                <p class="alert alert-danger" id="catalogDeleteWarning"></p>
                <p>Members' existing documents and publishing history are preserved in both cases.
                    Only Unpublish preserves the development folder for resubmission. Scheduled permanent deletion removes that folder at cleanup; backup copies expire under normal retention.</p>
                <div id="catalogDeleteError" class="text-danger" role="alert"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal" id="catalogDeleteCancel">Cancel</button>
                <button type="button" class="btn btn-danger" id="catalogDeleteConfirm">Unpublish package</button>
            </div>
        </div></div>
    </div>

    <!-- Template Catalog actions (AJAX, same pattern as User Permissions) -->
    <script>
        (function() {
            const ENDPOINT = '/docs_factory/utilities/admin_catalog_actions.php';
            const csrf = <?php echo json_encode($_SESSION['catalog_csrf']); ?>;
            const initialRevision = <?php echo json_encode($catalog_revision); ?>;
            let deletion = null;
            let deleting = false;
            let checkingRevision = false;
            let checkFailed = false;
            const deleteModal = $('#catalogDeleteModal');
            async function checkCatalogRevision() {
                if (checkingRevision || document.hidden) return;
                checkingRevision = true;
                try {
                    const response = await fetch(ENDPOINT, {
                        method: 'POST',
                        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                        body: new URLSearchParams({action: 'catalog_revision', csrf}).toString()
                    });
                    const result = await response.json();
                    if (!response.ok || !result.success || typeof result.revision !== 'string') {
                        throw new Error(result.message || 'Invalid catalog revision response.');
                    }
                    if (checkFailed) {
                        document.getElementById('catalogCheckWarning').hidden = true;
                        checkFailed = false;
                    }
                    const changed = result.revision !== initialRevision;
                    document.getElementById('catalogRefreshNotice').hidden = !changed;
                    if (changed && adminDashboardActivity.safeToRefresh()) window.location.reload();
                } catch (error) {
                    console.error('Catalog refresh check failed:', error);
                    document.getElementById('catalogCheckWarning').hidden = false;
                    checkFailed = true;
                } finally {
                    checkingRevision = false;
                }
            }
            setInterval(checkCatalogRevision, 15000);
            window.addEventListener('focus', checkCatalogRevision);
            document.addEventListener('visibilitychange', () => {
                if (!document.hidden) checkCatalogRevision();
            });
            function deletionScope() {
                return document.querySelector('input[name="catalogDeleteScope"]:checked').value;
            }
            function updateDeleteWarning() {
                const packageSelected = deletionScope() === 'delete';
                document.getElementById('catalogDeleteWarning').textContent = packageSelected
                    ? 'ALL listed entries share one folder. Edits and resubmission freeze immediately. A verified private ZIP and accepted warning email are required before the 60-day download and 62-day cleanup countdown begins. Development and distributed folders are deleted at cleanup; user documents and history remain.'
                    : 'Remove ALL listed catalog entries for this publication and the entire distributed package now. Preserve the author development folder, user documents, and history. Authors may resubmit.';
                document.getElementById('catalogDeleteConfirm').textContent = packageSelected ? 'Schedule permanent deletion' : 'Unpublish package';
                document.getElementById('catalogDeleteConfirm').disabled = deleting || !deletion?.packageAllowed;
            }
            function deletionPost(payload) {
                return adminDashboardActivity.fetch(ENDPOINT, {
                    method: 'POST',
                    headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                    body: new URLSearchParams({...payload, csrf}).toString()
                }).then(async (response) => {
                    const result = await response.json();
                    if (!response.ok || !result.success) throw new Error(result.message || 'Catalog retirement request failed.');
                    return result;
                });
            }
            document.querySelectorAll('input[name="catalogDeleteScope"]').forEach((input) => input.addEventListener('change', updateDeleteWarning));
            deleteModal.on('hide.bs.modal', function(e) { if (deleting) e.preventDefault(); });
            deleteModal.on('shown.bs.modal', function() { document.getElementById('catalogDeleteCancel').focus(); });
            document.getElementById('catalogDeleteConfirm').addEventListener('click', async function() {
                if (!deletion || deleting) return;
                deleting = true;
                this.disabled = true;
                this.textContent = 'Processing retirement...';
                document.querySelectorAll('input[name="catalogDeleteScope"]').forEach((input) => { input.disabled = true; });
                document.getElementById('catalogDeleteCancel').disabled = true;
                document.getElementById('catalogDeleteError').textContent = '';
                try {
                    const result = await deletionPost({
                        action: 'retire_catalog_package', pub_id: deletion.id,
                        scope: deletionScope(), confirmation: deletion.confirmation
                    });
                    deleting = false;
                    deleteModal.modal('hide');
                    showCatalogAlert(result.message, 'success');
                    window.location.reload();
                } catch (error) {
                    document.getElementById('catalogDeleteError').textContent = error.message;
                } finally {
                    deleting = false;
                    this.disabled = false;
                    document.querySelector('input[name="catalogDeleteScope"][value="unpublish"]').disabled = !deletion.packageAllowed;
                    document.getElementById('catalogDeletePackage').disabled = !deletion.packageAllowed;
                    document.getElementById('catalogDeleteCancel').disabled = false;
                    updateDeleteWarning();
                }
            });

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

            document.querySelectorAll('.catalog-order-section').forEach((section) => {
                let dragged = null;
                let markedRow = null;
                let saving = false;
                let scrollFrame = null;
                let scrollSpeed = 0;
                let lastScrollTime = null;
                const rows = () => Array.from(section.querySelectorAll('tr[data-pub-id]'));
                function stopEdgeScroll() {
                    if (scrollFrame !== null) cancelAnimationFrame(scrollFrame);
                    scrollFrame = null;
                    scrollSpeed = 0;
                    lastScrollTime = null;
                }
                function scrollAtEdge(time) {
                    if (!dragged || !scrollSpeed) {
                        stopEdgeScroll();
                        return;
                    }
                    if (lastScrollTime !== null) {
                        window.scrollBy(0, scrollSpeed * Math.min(time - lastScrollTime, 50) / 1000);
                    }
                    lastScrollTime = time;
                    scrollFrame = requestAnimationFrame(scrollAtEdge);
                }
                function updateEdgeScroll(event) {
                    const edgeSize = Math.min(80, window.innerHeight / 4);
                    const topDistance = event.clientY;
                    const bottomDistance = window.innerHeight - event.clientY;
                    if (topDistance < 0 || bottomDistance < 0) {
                        stopEdgeScroll();
                        return;
                    }
                    scrollSpeed = topDistance < edgeSize
                        ? -600 * (edgeSize - topDistance) / edgeSize
                        : bottomDistance < edgeSize ? 600 * (edgeSize - bottomDistance) / edgeSize : 0;
                    if (!scrollSpeed) {
                        stopEdgeScroll();
                    } else if (scrollFrame === null) {
                        scrollFrame = requestAnimationFrame(scrollAtEdge);
                    }
                }
                function clearDropMarker() {
                    if (markedRow) {
                        markedRow.classList.remove('catalog-drop-before', 'catalog-drop-after');
                        markedRow = null;
                    }
                }
                function dropAfter(event, target) {
                    const bounds = target.getBoundingClientRect();
                    return event.clientY > bounds.top + bounds.height / 2;
                }
                async function saveOrder(before, focusButton = null) {
                    if (saving) return;
                    saving = true;
                    section.querySelectorAll('.catalog-drag-handle, .catalog-move-up, .catalog-move-down').forEach(el => { el.disabled = true; });
                    try {
                        const result = await deletionPost({
                            action: 'reorder_catalog',
                            kind: section.dataset.kind,
                            version: section.dataset.version,
                            ids: JSON.stringify(rows().map(row => Number(row.dataset.pubId)))
                        });
                        section.dataset.version = result.version;
                        showCatalogAlert(result.message, 'success');
                    } catch (error) {
                        before.forEach(row => section.appendChild(row));
                        console.error('Catalog reorder failed:', error);
                        showCatalogAlert('Could not save the catalog order: ' + error.message + ' Reload the dashboard before trying again.', 'danger');
                    } finally {
                        saving = false;
                        section.querySelectorAll('.catalog-drag-handle, .catalog-move-up, .catalog-move-down').forEach(el => { el.disabled = false; });
                        if (focusButton) focusButton.focus();
                    }
                }
                section.addEventListener('dragstart', (event) => {
                    const handle = event.target.closest('.catalog-drag-handle');
                    if (!handle || saving) { event.preventDefault(); return; }
                    dragged = handle.closest('tr');
                    adminDashboardActivity.setDragging(true);
                    event.dataTransfer.effectAllowed = 'move';
                    event.dataTransfer.setData('text/plain', dragged.dataset.pubId);
                });
                document.addEventListener('dragover', (event) => {
                    if (dragged) updateEdgeScroll(event);
                });
                document.addEventListener('dragleave', (event) => {
                    if (dragged && !event.relatedTarget) stopEdgeScroll();
                });
                section.addEventListener('dragover', (event) => {
                    const target = event.target.closest('tr[data-pub-id]');
                    if (!dragged || !target || target === dragged || saving) {
                        clearDropMarker();
                        return;
                    }
                    event.preventDefault();
                    const marker = dropAfter(event, target) ? 'catalog-drop-after' : 'catalog-drop-before';
                    if (markedRow !== target || !target.classList.contains(marker)) {
                        clearDropMarker();
                        markedRow = target;
                        target.classList.add(marker);
                    }
                });
                section.addEventListener('dragleave', (event) => {
                    if (!event.relatedTarget || !section.contains(event.relatedTarget)) clearDropMarker();
                });
                section.addEventListener('drop', (event) => {
                    const target = event.target.closest('tr[data-pub-id]');
                    clearDropMarker();
                    stopEdgeScroll();
                    if (!dragged || !target || target === dragged || saving) return;
                    event.preventDefault();
                    const before = rows();
                    const after = dropAfter(event, target);
                    section.insertBefore(dragged, after ? target.nextSibling : target);
                    dragged = null;
                    if (rows().some((row, i) => row !== before[i])) saveOrder(before);
                });
                section.addEventListener('dragend', () => {
                    dragged = null;
                    clearDropMarker();
                    stopEdgeScroll();
                    adminDashboardActivity.setDragging(false);
                });
                section.addEventListener('click', (event) => {
                    const button = event.target.closest('.catalog-move-up, .catalog-move-down');
                    if (!button || saving) return;
                    const before = rows();
                    const row = button.closest('tr');
                    const index = before.indexOf(row);
                    const up = button.classList.contains('catalog-move-up');
                    const target = before[index + (up ? -1 : 1)];
                    if (!target) return;
                    section.insertBefore(row, up ? target : target.nextSibling);
                    saveOrder(before, button);
                });
            });

            document.addEventListener('change', async function(e) {
                const checkbox = e.target.closest('.catalog-enabled, .catalog-featured');
                if (!checkbox) return;
                const row = checkbox.closest('tr');
                const inputs = row.querySelectorAll('.catalog-enabled, .catalog-featured');
                const previous = !checkbox.checked;
                const status = row.querySelector('.catalog-save-status');
                inputs.forEach(input => { input.disabled = true; });
                status.className = 'catalog-save-status d-block text-muted';
                status.textContent = 'Saving...';
                try {
                    const res = await deletionPost({
                        action: 'update_catalog_toggle',
                        pub_id: row.dataset.pubId,
                        setting: checkbox.classList.contains('catalog-enabled') ? 'shown' : 'featured',
                        value: checkbox.checked ? '1' : '0',
                        expected: previous ? '1' : '0'
                    });
                    adminDashboardActivity.markSaved([[checkbox, String(checkbox.checked)]]);
                    row.querySelector('.catalog-status-reason').textContent =
                        (String(res.enabled) === '1' || res.author_withdrawn) && !res.listed ? res.status : '';
                    status.className = 'catalog-save-status d-block text-success';
                    status.textContent = 'Saved';
                } catch (error) {
                    checkbox.checked = previous;
                    status.className = 'catalog-save-status d-block text-danger';
                    status.textContent = 'Not saved';
                    console.error('Catalog setting save failed:', error);
                    showCatalogAlert('Could not save this catalog setting: ' + error.message
                        + ' Reload the dashboard to confirm its current state.', 'danger');
                } finally {
                    inputs.forEach(input => { input.disabled = false; });
                }
            });

            document.addEventListener('click', function(e) {
                const retirementBtn = e.target.closest('.catalog-retirement-action');
                if (retirementBtn) {
                    if (!window.confirm(retirementBtn.dataset.action === 'cancel_retirement'
                        ? 'Cancel retirement and restore the recorded visibility settings?'
                        : 'Retry this retirement operation? Notification retry sends a new download link.')) return;
                    retirementBtn.disabled = true;
                    deletionPost({action: retirementBtn.dataset.action, retirement_id: retirementBtn.dataset.id})
                        .then(() => window.location.reload())
                        .catch((error) => { showCatalogAlert(error.message, 'danger'); retirementBtn.disabled = false; });
                    return;
                }
                const deleteBtn = e.target.closest('.catalog-action-delete');
                if (deleteBtn) {
                    if (deleting) return;
                    deleteBtn.disabled = true;
                    const id = deleteBtn.closest('tr').dataset.pubId;
                    deletionPost({action: 'preview_catalog_deletion', pub_id: id}).then((result) => {
                        deletion = {id, confirmation: result.confirmation, packageAllowed: result.package_allowed};
                        document.getElementById('catalogDeleteName').textContent = result.title;
                        document.getElementById('catalogDeleteFolder').textContent = result.folder;
                        document.querySelector('input[name="catalogDeleteScope"][value="unpublish"]').checked = true;
                        document.querySelector('input[name="catalogDeleteScope"][value="unpublish"]').disabled = !result.package_allowed;
                        document.getElementById('catalogDeletePackage').disabled = !result.package_allowed;
                        const entries = document.getElementById('catalogDeleteEntries');
                        entries.replaceChildren();
                        result.entries.forEach((entry) => {
                            const item = document.createElement('li');
                            item.textContent = '#' + entry.id + ': ' + entry.title + ' (' + entry.file + ')';
                            entries.appendChild(item);
                        });
                        document.getElementById('catalogDeleteError').textContent = '';
                        updateDeleteWarning();
                        deleteModal.modal('show');
                    }).catch((error) => showCatalogAlert(error.message, 'danger'))
                        .finally(() => { deleteBtn.disabled = false; });
                    return;
                }
            });
        })();
    </script>

    <!-- Backups & Server Health, Restore Files, Recent Errors -->
    <?php if ($ops_available): ?>
    <script>
        (function() {
            const ENDPOINT = '/docs_factory/utilities/admin_ops_actions.php';
            const JOB_LABELS = {
                refresh_status: 'Refresh status',
                backup_now: 'Back up now',
                verify: 'Test a restore',
                test_alert: 'Send test alert',
                list_files: 'Show files in a backup',
                restore: 'Restore files',
                housekeeping: 'Daily cleanup',
                clear_errors: 'Clear errors'
            };
            const $ = (id) => document.getElementById(id);
            let snapshots = [];
            let restoreEntries = [];
            let restoreChoice = null; // Path chosen in the restore list; '' means everything
            let busy = false;

            function post(payload) {
                return adminDashboardActivity.fetch(ENDPOINT, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded'
                    },
                    body: new URLSearchParams(payload).toString()
                }).then((r) => r.json());
            }

            function when(iso) {
                if (!iso) return '';
                const date = new Date(iso);
                return isNaN(date) ? iso : date.toLocaleString([], {
                    dateStyle: 'medium',
                    timeStyle: 'short'
                });
            }

            function bytes(value) {
                if (value === null || value === undefined) return '\u2014';
                const units = ['bytes', 'KB', 'MB', 'GB', 'TB'];
                let size = Number(value);
                let unit = 0;
                while (size >= 1024 && unit < units.length - 1) {
                    size /= 1024;
                    unit++;
                }
                return (unit === 0 ? size : size.toFixed(1)) + ' ' + units[unit];
            }

            function setCard(key, value, note, good) {
                const card = document.querySelector('[data-ops-card="' + key + '"]');
                card.textContent = value;
                card.style.color = good === false ? '#c0392b' : (good === true ? '#28a745' : '');
                document.querySelector('[data-ops-card-note="' + key + '"]').textContent = note || '';
            }

            function cell(row, text) {
                const td = document.createElement('td');
                td.textContent = text;
                row.appendChild(td);
                return td;
            }

            function renderJobDetails(result, job) {
                const label = JOB_LABELS[job.action] || job.action || 'Operation';
                const text = [
                    'Operation: ' + label,
                    'Job ID: ' + (job.id || 'Not recorded'),
                    'Status: ' + (job.state || 'Not recorded'),
                    'Requested by: ' + (job.requested_by || 'Not recorded'),
                    'Requested: ' + (when(job.requested_at) || 'Not recorded'),
                    'Started: ' + (when(job.started_at) || 'Not recorded'),
                    'Finished: ' + (when(job.finished_at) || 'Not recorded'),
                    'Result: ' + (job.summary || 'No summary recorded.'),
                    '',
                    'Recorded output (sensitive values redacted):',
                    job.output || 'No diagnostic output recorded.'
                ].join('\n');
                const details = document.createElement('details');
                details.className = 'ops-job-details';
                const summary = document.createElement('summary');
                summary.className = 'btn btn-sm btn-outline-secondary';
                summary.textContent = 'View details';
                summary.setAttribute('aria-label', 'View details for ' + label + ' ' + (job.id || ''));
                details.appendChild(summary);
                const output = document.createElement('pre');
                output.className = 'mt-2 mb-2';
                output.style.cssText = 'max-height:250px; overflow:auto; font-size:0.9em; white-space:pre-wrap; overflow-wrap:anywhere;';
                output.textContent = text;
                details.appendChild(output);
                const copy = document.createElement('button');
                copy.type = 'button';
                copy.className = 'btn btn-sm btn-outline-secondary';
                copy.textContent = 'Copy details';
                details.appendChild(copy);
                const feedback = document.createElement('span');
                feedback.className = 'ml-2';
                feedback.setAttribute('role', 'status');
                details.appendChild(feedback);
                copy.addEventListener('click', async () => {
                    copy.disabled = true;
                    try {
                        if (!navigator.clipboard || !navigator.clipboard.writeText) {
                            throw new Error('Clipboard access is unavailable.');
                        }
                        await navigator.clipboard.writeText(text);
                        feedback.textContent = 'Copied.';
                    } catch (error) {
                        console.error('Could not copy operation details:', error);
                        feedback.textContent = 'Copy failed; select and copy the details above instead.';
                    } finally {
                        copy.disabled = false;
                    }
                });
                result.appendChild(details);
            }

            function render(data) {
                const status = data.status || {};
                const offsite = status.offsite || {};
                $('opsGeneratedAt').textContent = status.generated_at ? when(status.generated_at) : 'not yet available';
                setCard('site', status.site_ok === undefined ? '\u2014' : (status.site_ok ? 'Responding' : 'Not responding'), '', status.site_ok);

                const last = offsite.last_result || '';
                const lastOk = / OK /.test(last);
                const lastWhen = last.match(/^(\S+ \S+)/);
                setCard('backup', !offsite.configured ? 'Not set up' : (last ? (lastOk ? 'OK' : 'FAILED') : 'None yet'),
                    lastWhen ? when(lastWhen[1].replace(' ', 'T')) : (offsite.error || ''), offsite.configured && last ? lastOk : undefined);
                snapshots = offsite.snapshots || [];
                setCard('storage', bytes(offsite.stored_bytes), snapshots.length + ' backup' + (snapshots.length === 1 ? '' : 's') + ' kept');
                const disk = status.disk || {};
                const freeShare = disk.total_bytes ? disk.free_bytes / disk.total_bytes : null;
                setCard('disk', bytes(disk.free_bytes), disk.total_bytes ? 'of ' + bytes(disk.total_bytes) : '', freeShare === null ? undefined : freeShare > 0.1);
                setCard('data', bytes(status.data_bytes), 'documents, templates, and files');

                const select = $('restoreSnapshot');
                const chosen = select.value;
                select.innerHTML = '';
                select.appendChild(new Option(snapshots.length ? 'Choose\u2026' : 'No off-site backups yet', ''));
                snapshots.forEach((snapshot) => select.appendChild(new Option(when(snapshot.time), snapshot.id)));
                select.value = chosen;

                const offsiteList = $('opsOffsiteList');
                offsiteList.innerHTML = '';
                snapshots.forEach((snapshot) => {
                    const li = document.createElement('li');
                    li.textContent = when(snapshot.time) + ' (' + snapshot.short_id + ')';
                    offsiteList.appendChild(li);
                });
                const localList = $('opsLocalList');
                localList.innerHTML = '';
                (status.local_backups || []).forEach((backup) => {
                    const li = document.createElement('li');
                    li.textContent = when(backup.time) + ' \u2014 ' + backup.reason.replace(/-/g, ' ');
                    localList.appendChild(li);
                });

                const table = $('opsJobsTable');
                table.innerHTML = '';
                (data.jobs || []).forEach((job) => {
                    const row = document.createElement('tr');
                    cell(row, when(job.finished_at || job.started_at));
                    cell(row, JOB_LABELS[job.action] || job.action);
                    cell(row, job.requested_by || '');
                    const result = cell(row, job.state === 'running' ? 'Running\u2026' : (job.summary || job.state));
                    result.style.color = job.state === 'failed' ? '#c0392b' : '';
                    renderJobDetails(result, job);
                    table.appendChild(row);
                });
                if (!table.children.length) {
                    const row = document.createElement('tr');
                    cell(row, 'No activity yet.').colSpan = 4;
                    table.appendChild(row);
                }

                const errors = data.errors || {};
                const clearedNote = errors.cleared_at ?
                    'Cleared ' + when(errors.cleared_at) + (errors.cleared_by ? ' by ' + errors.cleared_by : '') + '; showing errors since then.' : '';
                $('opsErrorsNote').textContent = clearedNote;
                $('opsErrorsNote').style.display = clearedNote ? '' : 'none';
                $('opsErrors').textContent = !errors.generated_at ? 'Not yet available.' :
                    (errors.lines && errors.lines.length ? errors.lines.join('\n') :
                        (errors.cleared_at ? 'No errors since the list was cleared.' : 'No errors recorded in the last three days.'));
            }

            function loadStatus() {
                return post({
                    action: 'status'
                }).then((data) => {
                    if (data.success) render(data);
                });
            }

            function showJob(panel, job) {
                const done = job.state === 'succeeded' || job.state === 'failed';
                panel.style.display = '';
                panel.className = 'alert ' + (job.state === 'failed' ? 'alert-danger' : (done ? 'alert-success' : 'alert-info'));
                panel.querySelector('[data-job-title]').textContent = (JOB_LABELS[job.action] || 'Operation') + ': ' +
                    (done ? (job.state === 'failed' ? 'failed' : 'done') : (job.state === 'running' ? 'running\u2026' : 'waiting to start\u2026'));
                panel.querySelector('[data-job-summary]').textContent = job.summary || '';
                const output = job.output || '';
                panel.querySelector('[data-job-details]').style.display = output ? '' : 'none';
                panel.querySelector('[data-job-output]').textContent = output;
            }

            function setBusy(state) {
                busy = state;
                adminDashboardActivity.setJobBusy(state);
                document.querySelectorAll('.ops-job, #restoreBrowse, #restoreRun, #opsClearErrors').forEach((button) => button.disabled = state);
            }

            // Queue a job, then follow it until it finishes.
            function runJob(job, params, panel) {
                if (busy) return Promise.resolve(null);
                setBusy(true);
                showJob(panel, {
                    action: job,
                    state: 'queued'
                });
                return post(Object.assign({
                    action: 'submit',
                    job: job
                }, params)).then((res) => {
                    if (!res.success) {
                        showJob(panel, {
                            action: job,
                            state: 'failed',
                            summary: res.message
                        });
                        setBusy(false);
                        return null;
                    }
                    return new Promise((resolve) => {
                        const poll = () => post({
                            action: 'job',
                            id: res.id
                        }).then((reply) => {
                            const current = Object.assign({
                                action: job
                            }, reply.job || {});
                            showJob(panel, current);
                            if (current.state === 'succeeded' || current.state === 'failed') {
                                setBusy(false);
                                loadStatus();
                                resolve(current);
                            } else {
                                setTimeout(poll, 2000);
                            }
                        }).catch(() => setTimeout(poll, 5000));
                        poll();
                    });
                }).catch(() => {
                    showJob(panel, {
                        action: job,
                        state: 'failed',
                        summary: 'Network error. Please try again.'
                    });
                    setBusy(false);
                    return null;
                });
            }

            document.querySelectorAll('.ops-job').forEach((button) => {
                button.addEventListener('click', () => runJob(button.dataset.job, {}, $('opsJobPanel')));
            });

            // --- Restore ---------------------------------------------------------------
            function renderFiles() {
                const filter = $('restoreFilter').value.trim().toLowerCase();
                const body = $('restoreFiles');
                body.innerHTML = '';
                const addRow = (path, label, detail, isFolder) => {
                    const row = document.createElement('tr');
                    const choose = document.createElement('td');
                    const radio = document.createElement('input');
                    radio.type = 'radio';
                    radio.name = 'restorePath';
                    radio.value = path;
                    radio.id = 'restorePath' + body.children.length;
                    radio.checked = path === restoreChoice;
                    radio.addEventListener('change', () => { restoreChoice = path; });
                    choose.appendChild(radio);
                    row.appendChild(choose);
                    const name = document.createElement('td');
                    const text = document.createElement('label');
                    text.htmlFor = radio.id;
                    text.style.marginBottom = '0';
                    text.textContent = (isFolder ? '\uD83D\uDCC1 ' : '\uD83D\uDCC4 ') + label;
                    name.appendChild(text);
                    row.appendChild(name);
                    cell(row, detail).className = 'text-muted';
                    body.appendChild(row);
                };
                addRow('', 'Everything for this association', 'all files and folders', true);
                const matches = restoreEntries.filter((entry) => !filter || entry.path.toLowerCase().includes(filter));
                matches.slice(0, 500).forEach((entry) => {
                    const folder = entry.type === 'dir';
                    addRow(entry.path, entry.path, folder ? 'folder' : bytes(entry.size) + ' \u00B7 ' + when(entry.mtime), folder);
                });
                $('restoreTruncated').style.display = matches.length > 500 ? '' : 'none';
            }

            $('restoreBrowse').addEventListener('click', () => {
                const assn = $('restoreAssn').value;
                const snapshot = $('restoreSnapshot').value;
                if (!assn || !snapshot) {
                    showJob($('restoreJobPanel'), {
                        action: 'list_files',
                        state: 'failed',
                        summary: 'Choose an association and a backup date first.'
                    });
                    return;
                }
                $('restorePicker').style.display = 'none';
                runJob('list_files', {
                    assn_id: assn,
                    snapshot: snapshot
                }, $('restoreJobPanel')).then((job) => {
                    if (!job || job.state !== 'succeeded') return;
                    restoreEntries = (job.result && job.result.entries) || [];
                    restoreChoice = null;
                    $('restoreFilter').value = '';
                    renderFiles();
                    $('restorePicker').style.display = '';
                });
            });
            $('restoreFilter').addEventListener('input', renderFiles);
            ['restoreAssn', 'restoreSnapshot'].forEach((id) => $(id).addEventListener('change', () => {
                $('restorePicker').style.display = 'none';
            }));

            $('restoreRun').addEventListener('click', () => {
                // Nothing is pre-selected: "Everything" must be a deliberate choice.
                if (restoreChoice === null) {
                    showJob($('restoreJobPanel'), {
                        action: 'restore',
                        state: 'failed',
                        summary: 'Choose a file or folder to restore first.'
                    });
                    return;
                }
                const mode = document.querySelector('input[name="restoreMode"]:checked').value;
                const what = restoreChoice || 'everything for this association';
                const backup = $('restoreSnapshot').selectedOptions[0].textContent;
                const params = {
                    assn_id: $('restoreAssn').value,
                    snapshot: $('restoreSnapshot').value,
                    path: restoreChoice,
                    mode: mode
                };
                if (mode === 'replace') {
                    if (!confirm('Replace ' + what + ' with the backup from ' + backup + '?\n\n' +
                            'Anything added or changed since then will be replaced. The current files are saved ' +
                            'in a backup on this server first, so this can be undone by technical support.')) return;
                    params.confirm_replace = '1';
                }
                runJob('restore', params, $('restoreJobPanel'));
            });

            $('opsClearErrors').addEventListener('click', () => {
                if (!confirm('Clear Recent Errors?\n\nThe errors listed now will be hidden here, and only errors from now on ' +
                        'will appear. The server keeps its full log for technical support.')) return;
                runJob('clear_errors', {}, $('opsErrorsJobPanel'));
            });

            $('opsCopyErrors').addEventListener('click', () => {
                navigator.clipboard.writeText($('opsErrors').textContent).then(
                    () => $('opsCopyErrors').textContent = 'Copied',
                    () => $('opsCopyErrors').textContent = 'Copy failed; select the text instead'
                );
            });

            loadStatus();
        })();
    </script>
    <?php endif; ?>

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