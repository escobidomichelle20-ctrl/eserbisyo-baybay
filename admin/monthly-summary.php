<?php
session_start();
require '../database/db.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header('Location: ../public/index.php');
    exit();
}

$selected_month = trim((string) ($_GET['month'] ?? date('Y-m')));
$load_error = '';
$requests = [];
$total_fee_estimate = 0.0;
$total_copies = 0;

if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $selected_month)) {
    http_response_code(400);
    $load_error = 'Choose a valid month to generate the report.';
} else {
    $month_start = DateTimeImmutable::createFromFormat('!Y-m-d', $selected_month . '-01');
    if (!$month_start) {
        http_response_code(400);
        $load_error = 'Choose a valid month to generate the report.';
    } else {
        $month_end = $month_start->modify('+1 month');
        $range_start = $month_start->format('Y-m-d 00:00:00');
        $range_end = $month_end->format('Y-m-d 00:00:00');

        try {
            $query = $conn->prepare(
                "SELECT id, resident_name, resident_id, document_type, copies, fee,
                        request_date, released_at
                 FROM document_requests
                 WHERE status = 'Released'
                   AND COALESCE(released_at, request_date) >= ?
                   AND COALESCE(released_at, request_date) < ?
                 ORDER BY COALESCE(released_at, request_date) ASC, id ASC"
            );
            $query->bind_param('ss', $range_start, $range_end);
            $query->execute();
            $result = $query->get_result();

            while ($row = $result->fetch_assoc()) {
                $row['copies'] = max(0, (int) ($row['copies'] ?? 0));
                $row['fee_amount'] = (float) preg_replace('/[^0-9.]/', '', (string) $row['fee']);
                $row['release_date'] = $row['released_at'] ?: $row['request_date'];
                $total_copies += $row['copies'];
                $total_fee_estimate += $row['fee_amount'];
                $requests[] = $row;
            }
        } catch (Throwable $error) {
            error_log('Unable to load monthly report: ' . $error->getMessage());
            http_response_code(500);
            $load_error = 'The monthly report could not be loaded. Please try again or contact the system administrator.';
        }
    }
}

$escape = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
};
$month_label = isset($month_start) ? $month_start->format('F Y') : $selected_month;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Monthly Summary - E-Serbisyo Baybay</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #e8edf2; color: #172033; font: 14px Arial, sans-serif; }
        .toolbar { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 12px; width: min(100%, 210mm); margin: 0 auto 14px; }
        .toolbar form { display: flex; flex-wrap: wrap; align-items: end; gap: 8px; }
        .toolbar label { display: grid; gap: 5px; color: #475569; font-size: 12px; font-weight: 700; }
        .toolbar input, .toolbar button, .toolbar a { min-height: 38px; padding: 8px 12px; border: 1px solid #cbd5e1; border-radius: 6px; background: #fff; color: #172033; font: inherit; text-decoration: none; cursor: pointer; }
        .toolbar button { background: #0369a1; border-color: #0369a1; color: #fff; font-weight: 700; }
        .page { width: min(100%, 210mm); min-height: 250mm; margin: 0 auto; padding: 18mm; background: #fff; }
        .letterhead { position: relative; min-height: 96px; padding: 9px 68px 14px; border-bottom: 3px double #172033; text-align: center; }
        .letterhead-seal { position: absolute; top: 50%; left: 0; width: 58px; height: 58px; transform: translateY(-50%); object-fit: contain; }
        .letterhead-seal-right { right: 0; left: auto; }
        .letterhead p { margin: 3px 0; }
        .letterhead .republic { color: #475569; font-size: 10px; font-weight: 700; letter-spacing: 1.3px; }
        .letterhead .location { color: #475569; font-size: 11px; }
        .letterhead .barangay { margin-top: 5px; font-size: 20px; font-weight: 800; letter-spacing: .5px; }
        .letterhead .report-label { margin-top: 5px; color: #0369a1; font-size: 10px; font-weight: 800; letter-spacing: 1.8px; text-transform: uppercase; }
        h1 { margin: 22px 0 6px; font: 700 20px Georgia, serif; text-align: center; }
        .date { margin: 0 0 18px; color: #475569; text-align: center; }
        .notice { margin: 16px 0; padding: 10px; border: 1px solid #d6a64f; background: #fff8e6; font-size: 11px; line-height: 1.5; }
        .totals { display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; margin: 18px 0; }
        .total { padding: 12px; border: 1px solid #cbd5e1; }
        .total span { display: block; color: #475569; font-size: 11px; }
        .total strong { display: block; margin-top: 5px; font-size: 17px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 9px 7px; border: 1px solid #cbd5e1; text-align: left; }
        th { background: #f1f5f9; font-size: 10px; text-transform: uppercase; }
        td { font-size: 11px; }
        .amount, .number { text-align: right; white-space: nowrap; }
        .empty { padding: 22px; border: 1px solid #cbd5e1; text-align: center; color: #475569; }
        .signature { width: 45%; margin: 56px 0 0 auto; padding-top: 7px; border-top: 1px solid #172033; text-align: center; font-size: 11px; }
        .signature strong { display: block; margin-bottom: 4px; font-size: 12px; text-transform: uppercase; }
        .error { width: min(100%, 210mm); margin: 0 auto; padding: 16px; background: #fee2e2; color: #991b1b; }
        @media (max-width: 640px) {
            body { padding: 12px; }
            .page { padding: 18px; }
            .letterhead { min-height: 88px; padding: 8px 48px 12px; }
            .letterhead-seal { width: 40px; height: 40px; }
            .letterhead .republic { font-size: 8px; letter-spacing: .8px; }
            .letterhead .location { font-size: 9px; }
            .letterhead .barangay { font-size: 16px; }
            .letterhead .report-label { font-size: 9px; letter-spacing: 1.2px; }
            .totals { grid-template-columns: 1fr; }
            .table-scroll { overflow-x: auto; }
            table { min-width: 680px; }
        }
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
        <div class="toolbar"><a href="admin_dashboard.php">Back to dashboard</a></div>
    <?php else: ?>
        <div class="toolbar">
            <form method="get" action="monthly-summary.php">
                <label for="report-month">Report month
                    <input id="report-month" name="month" type="month" value="<?php echo $escape($selected_month); ?>" required>
                </label>
                <button type="submit">Generate report</button>
            </form>
            <div>
                <button type="button" onclick="window.print()">Print summary</button>
                <a href="admin_dashboard.php">Back to dashboard</a>
            </div>
        </div>
        <main class="page">
            <header class="letterhead">
                <img class="letterhead-seal" src="../assets/img/barangay-baybay-seal.png" alt="Barangay Baybay seal">
                <img class="letterhead-seal letterhead-seal-right" src="../assets/img/burgos-seal.png" alt="Burgos municipal seal">
                <p class="republic">REPUBLIC OF THE PHILIPPINES</p>
                <p class="location">Province of ____________________ · Municipality / City of ____________________</p>
                <p class="barangay">BARANGAY BAYBAY</p>
                <p class="report-label">Monthly Summary</p>
            </header>
            <h1>Released Document Requests and Fee Summary</h1>
            <p class="date"><?php echo $escape($month_label); ?></p>
            <p class="notice"><strong>Provisional estimate only:</strong> This report counts requests marked Released during the selected month and totals their listed fees. The application does not record verified payment transactions or payment dates. For older released requests without a release timestamp, the request date is used.</p>
            <section class="totals" aria-label="Monthly totals">
                <div class="total"><span>Released requests</span><strong><?php echo number_format(count($requests)); ?></strong></div>
                <div class="total"><span>Document copies</span><strong><?php echo number_format($total_copies); ?></strong></div>
                <div class="total"><span>Listed-fee estimate</span><strong>₱<?php echo number_format($total_fee_estimate, 2); ?></strong></div>
            </section>
            <?php if (!$requests): ?>
                <p class="empty">No requests were marked Released during <?php echo $escape($month_label); ?>.</p>
            <?php else: ?>
                <div class="table-scroll">
                    <table>
                        <thead>
                            <tr>
                                <th>Reference</th>
                                <th>Resident</th>
                                <th>Resident ID</th>
                                <th>Document</th>
                                <th class="number">Copies</th>
                                <th>Released</th>
                                <th class="amount">Listed fee</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($requests as $request): ?>
                                <tr>
                                    <td>REQ-<?php echo (int) $request['id']; ?></td>
                                    <td><?php echo $escape($request['resident_name']); ?></td>
                                    <td><?php echo $escape($request['resident_id']); ?></td>
                                    <td><?php echo $escape($request['document_type']); ?></td>
                                    <td class="number"><?php echo number_format($request['copies']); ?></td>
                                    <td><?php echo $escape(date('M j, Y', strtotime($request['release_date']))); ?></td>
                                    <td class="amount">₱<?php echo number_format($request['fee_amount'], 2); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                            <tr>
                                <th colspan="4">Monthly total</th>
                                <th class="number"><?php echo number_format($total_copies); ?></th>
                                <th></th>
                                <th class="amount">₱<?php echo number_format($total_fee_estimate, 2); ?></th>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            <?php endif; ?>
            <div class="signature">
                <strong><?php echo $escape($_SESSION['full_name'] ?? ''); ?></strong>
                Prepared by / Barangay Administrator
            </div>
        </main>
    <?php endif; ?>
</body>
</html>