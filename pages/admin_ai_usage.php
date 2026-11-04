<?php

// Standalone, read-only admin page: no shared application JavaScript or provider calls.
ini_set('display_errors', '0');
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../docs_factory/config.php';

use HOAKit\AI\AiUsageAdminAccess;
use HOAKit\AI\AiUsageAudit;

header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
try {
    if (!AiUsageAdminAccess::allowed($_SESSION)) {
        http_response_code(403);
        exit('Site administrator access required.');
    }
    session_write_close();
    $periods = AiUsageAudit::periods();
    $coverage = AiUsageAudit::coverage();
    if (isset($_GET['csv'])) {
        $period = (string)($_GET['period'] ?? 'month');
        $since = $period === 'year'
            ? (new DateTimeImmutable('now', new DateTimeZone('UTC')))->modify('-1 year')->format('Y-m-d H:i:s')
            : ($periods[$period] ?? null);
        if ($since === null) {
            http_response_code(400);
            exit('Invalid reporting period.');
        }
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="app-ai-usage-' . $period . '-utc.csv"');
        $stream = fopen('php://output', 'w');
        AiUsageAudit::exportCsv($stream, $since);
        fclose($stream);
        exit;
    }
    $summaries = [];
    foreach ($periods as $key => $since) $summaries[$key] = AiUsageAudit::summary($since);
} catch (Throwable $e) {
    http_response_code(503);
    exit('AI usage audit is unavailable. Check database connectivity and audit migrations; no zero-usage report is being substituted.');
}
$escape = static fn($value) => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$labels = ['today' => 'Today', '7days' => 'Last 7 days', 'month' => 'Current month'];
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>App AI Usage and Estimated Cost - Site Administration</title>
    <link href="/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background: #f4f6f8; color: #20334a; }
        main { max-width: 1200px; margin: 2rem auto; padding: 0 1rem; }
        .usage-cost { font-size: 2rem; font-weight: bold; }
        .usage-card { height: 100%; }
        dt { margin-top: .6rem; }
    </style>
</head>
<body>
<main>
    <a href="/pages/admin.php">← Site Administration</a>
    <h1 class="mt-3">App AI usage and estimated cost</h1>
    <p>Compare requests recorded by this application with your provider's usage and billing records.
        This is not a theft detector or proof that every recorded request was authorized.
        Requests made outside this application are not recorded here.</p>
    <div class="alert alert-info">
        <strong>Coverage begins <?= $escape($coverage) ?> UTC.</strong>
        There is no historical backfill. Records are retained for one calendar year and removed by daily housekeeping.
        All timestamps and reporting boundaries use UTC. Last 7 days includes today and the preceding six calendar days.
    </div>
    <div class="row">
        <?php foreach ($labels as $key => $label): $s = $summaries[$key]; ?>
        <section class="col-md-4 mb-3" aria-label="<?= $escape($label) ?>">
            <div class="card usage-card"><div class="card-body">
                <h2 class="h4"><?= $escape($label) ?></h2>
                <div class="usage-cost">
                    <?= (int)$s['calls'] > 0 && (int)$s['unknown_cost'] === (int)$s['calls']
                        ? 'Unknown' : '$' . number_format((float)$s['estimated_usd'], 4) ?>
                </div>
                <p>Estimated USD<?= (int)$s['unknown_cost'] > 0 ? ' — known-cost subtotal only' : '' ?></p>
                <dl>
                    <dt>Provider attempt records</dt><dd><?= number_format((int)$s['calls']) ?></dd>
                    <dt>Measured tokens (including cache)</dt><dd><?= number_format((int)$s['measured_tokens']) ?></dd>
                    <dt>Failed / pending requests</dt><dd><?= (int)$s['failures'] ?> / <?= (int)$s['pending'] ?></dd>
                    <dt>Unknown usage / unknown cost</dt><dd><?= (int)$s['unknown_usage'] ?> / <?= (int)$s['unknown_cost'] ?></dd>
                </dl>
                <small>Period starts <?= $escape($periods[$key]) ?> UTC.</small>
            </div></div>
        </section>
        <?php endforeach; ?>
    </div>
    <p><strong>Estimates are not Anthropic's actual billing.</strong> They use configured model rates,
        cache writes weighted at 1.25× input, cache reads at 0.1× input, and recorded server web-search usage.
        Token counts above are unweighted measured tokens. Missing usage or rates means unknown cost, not $0.
        Catalog and availability probes are included as calls but have no billable token usage.</p>
    <p>Each model fallback, retry, and tool continuation is a separate record. A start record is saved before sending;
        pending records may indicate a crash or interrupted request and do not prove that the provider received it.
        Failed requests without measured usage may still incur provider charges. Request IDs are included when available.
        No keys, prompts, response content, raw errors, or URLs are stored in this audit.</p>
    <section class="card"><div class="card-body">
        <h2 class="h4">Download detailed CSV</h2>
        <p>Includes UTC start/finish times, model, outcome, request ID, safe source/feature/user ID,
            measured usage, and per-call estimated USD. Empty usage/cost cells mean unknown;
            <code>not_applicable</code> means a catalog/probe request.</p>
        <form method="get" id="ai-usage-export">
            <input type="hidden" name="csv" value="1">
            <label for="ai-usage-period">Reporting period</label>
            <select name="period" id="ai-usage-period" class="custom-select w-auto">
                <option value="today">Today</option>
                <option value="7days">Last 7 days</option>
                <option value="month" selected>Current month</option>
                <option value="year">Retained year</option>
            </select>
            <button type="submit" class="btn btn-primary">Download CSV</button>
        </form>
        <p id="ai-usage-export-description" class="mt-2 mb-0">Current month, UTC. Read-only, administrator-only export.</p>
    </div></section>
</main>
<script>
(() => {
    'use strict';
    const period = document.getElementById('ai-usage-period');
    const description = document.getElementById('ai-usage-export-description');
    period.addEventListener('change', () => {
        description.textContent = period.options[period.selectedIndex].text + ', UTC. Read-only, administrator-only export.';
    });
})();
</script>
</body>
</html>
