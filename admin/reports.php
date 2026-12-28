s<?php
session_start();
require '../database/db.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header('Location: ../public/index.php');
    exit();
}

$year = (int) date('Y');
$year_start = sprintf('%04d-01-01 00:00:00', $year);
$next_year_start = sprintf('%04d-01-01 00:00:00', $year + 1);
$month_labels = [];
$monthly_issuance = [];
$monthly_collections = [];
$year_to_date_issued = 0;
$year_to_date_collection_estimate = 0.0;
$average_turnaround_days = null;
$load_error = '';
$queue_rows = [];

for ($month = 1; $month <= 12; $month++) {
    $month_key = sprintf('%04d-%02d', $year, $month);
    $month_labels[$month_key] = date('F', strtotime($month_key . '-01'));
    $monthly_issuance[$month_key] = 0;
    $monthly_collections[$month_key] = [
        'requests' => 0,
        'estimated_fees' => 0.0,
    ];
}

try {
    $queue = $conn->prepare(
        "SELECT id, resident_name, resident_id, document_type, request_date, claim_date, fee, status
         FROM document_requests
         WHERE status NOT IN ('Released', 'Rejected')
         ORDER BY id DESC"
    );
    $queue->execute();
    $queue_result = $queue->get_result();
    while ($row = $queue_result->fetch_assoc()) {
        $queue_rows[] = $row;
    }

    $ytd = $conn->prepare(
        "SELECT
            SUM(CASE
                WHEN status = 'Released'
                 AND COALESCE(released_at, request_date) >= ?
                 AND COALESCE(released_at, request_date) < ?
                THEN 1 ELSE 0 END) AS documents_issued,
            COALESCE(SUM(CASE
                WHEN status = 'Released'
                 AND request_date >= ? AND request_date < ?
                THEN CAST(REPLACE(REPLACE(REPLACE(fee, '₱', ''), ',', ''), ' ', '') AS DECIMAL(10,2))
                ELSE 0 END), 0) AS collection_estimate,
            AVG(CASE
                WHEN status = 'Released'
                 AND released_at >= ? AND released_at < ?
                 AND released_at >= request_date
                THEN TIMESTAMPDIFF(SECOND, request_date, released_at) / 86400.0
                ELSE NULL END) AS average_turnaround_days
         FROM document_requests"
    );
    $ytd->bind_param(
        'ssssss',
        $year_start,
        $next_year_start,
        $year_start,
        $next_year_start,
        $year_start,
        $next_year_start
    );
    $ytd->execute();
    $ytd_values = $ytd->get_result()->fetch_assoc();
    $year_to_date_issued = (int) ($ytd_values['documents_issued'] ?? 0);
    $year_to_date_collection_estimate = (float) ($ytd_values['collection_estimate'] ?? 0);
    if ($ytd_values['average_turnaround_days'] !== null) {
        $average_turnaround_days = (float) $ytd_values['average_turnaround_days'];
    }

    $issuance = $conn->prepare(
        "SELECT DATE_FORMAT(COALESCE(released_at, request_date), '%Y-%m') AS month_key,
                COUNT(*) AS documents_issued
         FROM document_requests
         WHERE status = 'Released'
           AND COALESCE(released_at, request_date) >= ?
           AND COALESCE(released_at, request_date) < ?
         GROUP BY month_key"
    );
    $issuance->bind_param('ss', $year_start, $next_year_start);
    $issuance->execute();
    $issuance_result = $issuance->get_result();
    while ($row = $issuance_result->fetch_assoc()) {
        if (array_key_exists($row['month_key'], $monthly_issuance)) {
            $monthly_issuance[$row['month_key']] = (int) $row['documents_issued'];
        }
    }

    $collections = $conn->prepare(
        "SELECT DATE_FORMAT(request_date, '%Y-%m') AS month_key,
                COUNT(*) AS released_requests,
                COALESCE(SUM(
                    CAST(REPLACE(REPLACE(REPLACE(fee, '₱', ''), ',', ''), ' ', '') AS DECIMAL(10,2))
                ), 0) AS estimated_fees
         FROM document_requests
         WHERE status = 'Released'
           AND request_date >= ? AND request_date < ?
         GROUP BY month_key"
    );
    $collections->bind_param('ss', $year_start, $next_year_start);
    $collections->execute();
    $collection_result = $collections->get_result();
    while ($row = $collection_result->fetch_assoc()) {
        if (array_key_exists($row['month_key'], $monthly_collections)) {
            $monthly_collections[$row['month_key']] = [
                'requests' => (int) $row['released_requests'],
                'estimated_fees' => (float) $row['estimated_fees'],
            ];
        }
    }
} catch (Throwable $error) {
    error_log('Unable to generate admin reports: ' . $error->getMessage());
    http_response_code(500);
    $load_error = 'Reports could not be calculated. Ensure the document release timestamp migration has been applied, then try again.';
}

$escape = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Reports - E-Serbisyo Baybay</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #f0f9ff; color: #1f2937; font: 14px Arial, sans-serif; }
        main { max-width: 1180px; margin: 0 auto; }
        .page-header { display: flex; justify-content: space-between; align-items: center; gap: 14px; margin-bottom: 20px; }
        h1 { margin: 0; font-size: 25px; }
        .page-header p { margin: 5px 0 0; color: #64748b; }
        .page-header a { padding: 9px 13px; border: 1px solid #075985; border-radius: 7px; background: #0369a1; color: #fff; font-weight: 700; text-decoration: none; }
        .page-header a:hover { background: #075985; }
        .queue-panel { margin-bottom: 18px; padding: 18px; border: 1px solid #d5e0da; border-radius: 12px; background: #fff; box-shadow: 0 2px 8px #0000000a; }
        .queue-header { margin: -18px -18px 18px; padding: 18px; border-bottom: 1px solid #e5e7eb; }
        .queue-header h2 { margin: 0; }
        .queue-header p { margin: 5px 0 0; color: #64748b; }
        .queue-search { margin-bottom: 14px; }
        .queue-search input { width: 100%; max-width: 420px; padding: 10px 12px; border: 1px solid #cbd5e1; border-radius: 7px; color: #1f2937; font: inherit; }
        .queue-search input:focus { outline: 2px solid #0284c7; outline-offset: 1px; }
        .document-link { color: #075985; font-weight: 700; }
        .resident-id { display: block; margin-top: 3px; color: #64748b; font-size: 12px; }
        .status-pill { display: inline-block; padding: 5px 9px; border-radius: 999px; background: #e0f2fe; color: #075985; font-size: 11px; font-weight: 800; white-space: nowrap; }
        .empty-state { padding: 24px 8px; color: #64748b; text-align: center; }
        .cards { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 14px; margin-bottom: 18px; }
        .card, .panel { border: 1px solid #d5e0da; border-radius: 12px; background: #fff; box-shadow: 0 2px 8px #0000000a; }
        .card { padding: 18px; }
        .card-label { color: #64748b; font-size: 12px; font-weight: 700; text-transform: uppercase; }
        .card-value { margin-top: 9px; font-size: 28px; font-weight: 800; }
        .card-note { margin-top: 6px; color: #64748b; font-size: 12px; }
        .tables { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px; }
        .panel { padding: 18px; min-width: 0; }
        h2 { margin: 0 0 12px; font-size: 18px; }
        .table-scroll { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 10px 8px; border-bottom: 1px solid #e5e7eb; text-align: left; }
        th { color: #64748b; font-size: 11px; text-transform: uppercase; }
        td { font-size: 13px; }
        td.number, th.number { text-align: right; white-space: nowrap; }
        tfoot th { color: #1f2937; }
        .note { margin: 16px 0 0; padding: 12px; border: 1px solid #e7c779; border-radius: 7px; background: #fff8e6; color: #713f12; font-size: 12px; line-height: 1.5; }
        .error { padding: 14px; border: 1px solid #fca5a5; border-radius: 8px; background: #fff1f2; color: #991b1b; }
        @media (max-width: 760px) {
            body { padding: 14px; }
            .cards, .tables { grid-template-columns: 1fr; }
            .page-header { align-items: flex-start; }
        }
        @media print {
            body { padding: 0; background: #fff; }
            .page-header a { display: none; }
            .card, .panel { box-shadow: none; break-inside: avoid; }
        }
    </style>
</head>
<body>
<main>
    <header class="page-header">
        <div>
            <h1>Barangay Reports</h1>
            <p>Year-to-date report for <?php echo $year; ?> · Updated from current document request records</p>
        </div>
        <a href="admin_dashboard.php">Back to dashboard</a>
    </header>

    <?php if ($load_error !== ''): ?>
        <p class="error" role="alert"><?php echo $escape($load_error); ?></p>
    <?php else: ?>
        <section class="queue-panel" aria-labelledby="queue-title">
            <header class="queue-header">
                <h2 id="queue-title">Queue</h2>
                <p>Active document requests queue</p>
                <p id="api-queue-status" style="margin-top:7px;font-size:12px;color:#64748b;">Connecting to REST API...</p>
            </header>
            <div class="queue-search">
                <label for="queue-search-input">Search active requests</label>
                <input type="search" id="queue-search-input" placeholder="Search reference, resident, document, or status..." aria-controls="reports-queue-table">
            </div>
            <div class="table-scroll">
                <table id="reports-queue-table">
                    <thead>
                        <tr>
                            <th>Ref</th>
                            <th>Resident</th>
                            <th>Document</th>
                            <th>Filed</th>
                            <th>Claim date</th>
                            <th class="number">Fee</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!$queue_rows): ?>
                            <tr><td class="empty-state" colspan="7">No active document requests.</td></tr>
                        <?php else: ?>
                            <?php foreach ($queue_rows as $queue_row): ?>
                                <?php
                                $queue_request_date = !empty($queue_row['request_date'])
                                    ? date('Y-m-d', strtotime($queue_row['request_date']))
                                    : 'N/A';
                                $queue_claim_date = !empty($queue_row['claim_date'])
                                    ? date('Y-m-d', strtotime($queue_row['claim_date']))
                                    : 'Not selected';
                                $queue_fee = (float) preg_replace('/[^0-9.]/', '', (string) $queue_row['fee']);
                                ?>
                                <tr data-queue-request>
                                    <td><strong>REQ-<?php echo (int) $queue_row['id']; ?></strong></td>
                                    <td>
                                        <strong><?php echo $escape($queue_row['resident_name']); ?></strong>
                                        <small class="resident-id"><?php echo $escape($queue_row['resident_id']); ?></small>
                                    </td>
                                    <td><span class="document-link"><?php echo $escape($queue_row['document_type']); ?></span></td>
                                    <td><?php echo $escape($queue_request_date); ?></td>
                                    <td><?php echo $escape($queue_claim_date); ?></td>
                                    <td class="number">₱<?php echo number_format($queue_fee, 2); ?></td>
                                    <td><span class="status-pill"><?php echo $escape(strtoupper((string) $queue_row['status'])); ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                            <tr id="queue-no-results" hidden><td class="empty-state" colspan="7">No active requests match your search.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="cards" aria-label="Year-to-date metrics">
            <article class="card">
                <div class="card-label">Documents issued (YTD)</div>
                <div class="card-value"><?php echo number_format($year_to_date_issued); ?></div>
                <div class="card-note">Requests currently marked Released</div>
            </article>
            <article class="card">
                <div class="card-label">Collections (YTD)</div>
                <div class="card-value">₱<?php echo number_format($year_to_date_collection_estimate, 2); ?></div>
                <div class="card-note">Provisional released-request fee estimate</div>
            </article>
            <article class="card">
                <div class="card-label">Average turnaround</div>
                <div class="card-value">
                    <?php echo $average_turnaround_days === null
                        ? 'Not tracked'
                        : number_format($average_turnaround_days, 1) . ' days'; ?>
                </div>
                <div class="card-note">Based on requests with a recorded release timestamp</div>
            </article>
        </section>

        <div class="tables">
            <section class="panel">
                <h2>Monthly Issuance</h2>
                <div class="table-scroll">
                    <table>
                        <thead><tr><th>Month</th><th class="number">Documents issued</th></tr></thead>
                        <tbody>
                            <?php foreach ($month_labels as $month_key => $month_label): ?>
                                <tr>
                                    <td><?php echo $escape($month_label); ?></td>
                                    <td class="number"><?php echo number_format($monthly_issuance[$month_key]); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot><tr><th>YTD total</th><th class="number"><?php echo number_format($year_to_date_issued); ?></th></tr></tfoot>
                    </table>
                </div>
            </section>

            <section class="panel">
                <h2>Collections Summary</h2>
                <div class="table-scroll">
                    <table>
                        <thead><tr><th>Month</th><th class="number">Released requests</th><th class="number">Fee estimate</th></tr></thead>
                        <tbody>
                            <?php foreach ($month_labels as $month_key => $month_label): ?>
                                <tr>
                                    <td><?php echo $escape($month_label); ?></td>
                                    <td class="number"><?php echo number_format($monthly_collections[$month_key]['requests']); ?></td>
                                    <td class="number">₱<?php echo number_format($monthly_collections[$month_key]['estimated_fees'], 2); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot><tr>
                            <th>YTD estimate</th>
                            <th class="number"><?php echo number_format(array_sum(array_column($monthly_collections, 'requests'))); ?></th>
                            <th class="number">₱<?php echo number_format($year_to_date_collection_estimate, 2); ?></th>
                        </tr></tfoot>
                    </table>
                </div>
            </section>
        </div>

        <p class="note"><strong>Reporting note:</strong> The system does not have a payment ledger, so collections are an unverified estimate based on listed fees for requests marked Released and grouped by request date. For older released requests without a recorded release timestamp, issuance is grouped by request date; new releases use the recorded release date. Average turnaround only includes requests released after timestamp tracking became available.</p>
    <?php endif; ?>
</main>
<script src="../api/api-client.js"></script>
<script>
(function () {
    const searchInput = document.getElementById('queue-search-input');
    const queueRows = document.querySelectorAll('#reports-queue-table tbody tr[data-queue-request]');
    const noResults = document.getElementById('queue-no-results');

    if (searchInput && noResults) {
        searchInput.addEventListener('input', function () {
            const query = searchInput.value.trim().toLocaleLowerCase();
            let visibleRows = 0;

            queueRows.forEach(function (row) {
                const matches = row.textContent.toLocaleLowerCase().includes(query);
                row.hidden = !matches;
                if (matches) visibleRows++;
            });

            noResults.hidden = visibleRows > 0 || query === '';
        });
    }

    const statusElement = document.getElementById('api-queue-status');
    if (!window.eserbisyoApi || !statusElement) return;

    window.eserbisyoApi.get('/requests?limit=100')
        .then(function (response) {
            const activeCount = (response.requests || []).filter(function (request) {
                return request.status !== 'Released' && request.status !== 'Rejected';
            }).length;
            statusElement.textContent = 'Live API: ' + activeCount + ' active request(s) returned.';
        })
        .catch(function (error) {
            statusElement.textContent = 'Live API unavailable: ' + error.message;
        });
}());
</script>
</body>
</html>
