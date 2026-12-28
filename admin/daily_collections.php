<?php
session_start();
require '../database/db.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header('Location: ../public/index.php');
    exit();
}

$today_start = date('Y-m-d 00:00:00');
$tomorrow_start = date('Y-m-d 00:00:00', strtotime('tomorrow'));
$collections = [];
$total_proxy = 0.0;
$load_error = '';

try {
    $daily_requests = $conn->prepare(
        "SELECT id, resident_name, resident_id, document_type, fee, request_date
         FROM document_requests
         WHERE status = 'Released'
           AND request_date >= ? AND request_date < ?
         ORDER BY request_date ASC, id ASC"
    );
    $daily_requests->bind_param('ss', $today_start, $tomorrow_start);
    $daily_requests->execute();
    $result = $daily_requests->get_result();
    while ($row = $result->fetch_assoc()) {
        $row['fee_amount'] = (float) preg_replace('/[^0-9.]/', '', (string) $row['fee']);
        $total_proxy += $row['fee_amount'];
        $collections[] = $row;
    }
} catch (Throwable $error) {
    error_log('Unable to load daily released requests: ' . $error->getMessage());
    http_response_code(500);
    $load_error = 'Today’s collection summary could not be loaded. Please try again or contact the system administrator.';
}

$escape = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daily Collections - E-Serbisyo Baybay</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #e8edf2; color: #172033; font: 14px Arial, sans-serif; }
        .page { width: min(100%, 210mm); min-height: 250mm; margin: 0 auto; padding: 18mm; background: #fff; }
        .toolbar { display: flex; justify-content: flex-end; gap: 8px; width: min(100%, 210mm); margin: 0 auto 14px; }
        .toolbar a, .toolbar button { padding: 9px 14px; border: 1px solid #cbd5e1; border-radius: 6px; background: #fff; color: #172033; font: inherit; text-decoration: none; cursor: pointer; }
        .letterhead { padding-bottom: 12px; border-bottom: 2px solid #172033; text-align: center; }
        .letterhead p { margin: 4px 0; }
        .letterhead .barangay { font-size: 18px; font-weight: 800; }
        h1 { margin: 22px 0 6px; font: 700 20px Georgia, serif; text-align: center; }
        .date { margin: 0 0 18px; color: #475569; text-align: center; }
        .notice { margin: 16px 0; padding: 10px; border: 1px solid #d6a64f; background: #fff8e6; font-size: 11px; line-height: 1.5; }
        .total { display: flex; justify-content: space-between; margin: 18px 0; padding: 14px; border: 1px solid #cbd5e1; font-weight: 700; }
        .total strong { font-size: 18px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 9px 8px; border: 1px solid #cbd5e1; text-align: left; }
        th { background: #f1f5f9; font-size: 10px; text-transform: uppercase; }
        td { font-size: 11px; }
        .amount { text-align: right; white-space: nowrap; }
        .empty { padding: 22px; border: 1px solid #cbd5e1; text-align: center; color: #475569; }
        .signature { width: 45%; margin: 56px 0 0 auto; padding-top: 7px; border-top: 1px solid #172033; text-align: center; font-size: 11px; }
        .signature strong { display: block; margin-bottom: 4px; font-size: 12px; text-transform: uppercase; }
        .error { width: min(100%, 210mm); margin: 0 auto; padding: 16px; background: #fee2e2; color: #991b1b; }
        @media print {
            @page { size: A4 portrait; margin: 12mm; }
            body { padding: 0; background: #fff; }
            .toolbar { display: none; }
            .page { width: auto; min-height: 0; margin: 0; padding: 0; }
            th, .notice { print-color-adjust: exact; -webkit-print-color-adjust: exact; }
            tr { page-break-inside: avoid; }
        }
    </style>
</head>
<body>
    <?php if ($load_error !== ''): ?>
        <p class="error" role="alert"><?php echo $escape($load_error); ?></p>
    <?php else: ?>
        <div class="toolbar">
            <button type="button" onclick="window.print()">Print summary</button>
            <a href="admin_dashboard.php">Back to dashboard</a>
        </div>
        <main class="page">
            <header class="letterhead">
                <p>REPUBLIC OF THE PHILIPPINES</p>
                <p>Province of ____________________ · Municipality / City of ____________________</p>
                <p class="barangay">BARANGAY BAYBAY</p>
                <p>DAILY COLLECTIONS SUMMARY</p>
            </header>
            <h1>Daily Released Requests and Fee Summary</h1>
            <p class="date"><?php echo date('l, F j, Y'); ?></p>
            <p class="notice"><strong>Provisional estimate only:</strong> This page lists requests marked Released today and totals their listed fees using the request date. The application does not record payment transactions, receipts, or payment dates, so this is not a verified statement of money actually collected.</p>
            <div class="total">
                <span>Released requests today: <?php echo count($collections); ?></span>
                <strong>₱<?php echo number_format($total_proxy, 2); ?></strong>
            </div>
            <?php if (!$collections): ?>
                <p class="empty">No requests were marked Released today.</p>
            <?php else: ?>
                <table>
                    <thead>
                        <tr>
                            <th>Reference</th>
                            <th>Resident</th>
                            <th>Resident ID</th>
                            <th>Document</th>
                            <th>Request submitted</th>
                            <th>Listed fee</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($collections as $collection): ?>
                            <tr>
                                <td>REQ-<?php echo (int) $collection['id']; ?></td>
                                <td><?php echo $escape($collection['resident_name']); ?></td>
                                <td><?php echo $escape($collection['resident_id']); ?></td>
                                <td><?php echo $escape($collection['document_type']); ?></td>
                                <td><?php echo $escape(date('g:i A', strtotime($collection['request_date']))); ?></td>
                                <td class="amount">₱<?php echo number_format($collection['fee_amount'], 2); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr>
                            <th colspan="5">Provisional fee total</th>
                            <th class="amount">₱<?php echo number_format($total_proxy, 2); ?></th>
                        </tr>
                    </tfoot>
                </table>
            <?php endif; ?>
            <div class="signature">
                <strong><?php echo $escape($_SESSION['full_name'] ?? ''); ?></strong>
                Prepared by / Barangay Administrator
            </div>
        </main>
    <?php endif; ?>
</body>
</html>
