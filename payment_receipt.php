<?php
session_start();
require 'database/db.php';

if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], ['admin', 'resident'], true)) {
    http_response_code(401);
    exit('Please sign in to view this payment acknowledgment.');
}

$payment_id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
if (!$payment_id || $payment_id < 1) {
    http_response_code(404);
    exit('Payment acknowledgment not found.');
}

$sql = 'SELECT p.id, p.request_id, p.resident_id, p.resident_name, p.amount,
               p.payment_method, p.payment_reference, p.submitted_at, p.reviewed_at, p.reviewed_by,
               r.document_type, r.copies
        FROM payment_transactions p
        INNER JOIN document_requests r ON r.id = p.request_id
        WHERE p.id = ? AND p.status = \'Paid\'';
if ($_SESSION['role'] === 'resident') {
    $sql .= ' AND p.resident_id = ?';
}

$receipt_query = $conn->prepare($sql);
if ($_SESSION['role'] === 'resident') {
    $resident_id = (string) $_SESSION['resident_id'];
    $receipt_query->bind_param('is', $payment_id, $resident_id);
} else {
    $receipt_query->bind_param('i', $payment_id);
}
$receipt_query->execute();
$receipt = $receipt_query->get_result()->fetch_assoc();

if (!$receipt) {
    http_response_code(404);
    exit('Payment acknowledgment not found.');
}

$escape = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
};
$receipt_number = 'PAY-' . str_pad((string) $receipt['id'], 6, '0', STR_PAD_LEFT);
$back_url = $_SESSION['role'] === 'admin'
    ? 'admin/admin_dashboard.php?view=paymentManagement'
    : 'resident/dashboard.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Payment Acknowledgment <?php echo $escape($receipt_number); ?> - E-Serbisyo Baybay</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 28px; background: #e2e8f0; color: #172033; font: 15px Arial, sans-serif; }
        .toolbar { display: flex; justify-content: flex-end; gap: 10px; max-width: 760px; margin: 0 auto 16px; }
        .toolbar a, .toolbar button { padding: 10px 15px; border: 1px solid #075985; border-radius: 6px; background: #0369a1; color: #fff; font: inherit; font-weight: 700; text-decoration: none; cursor: pointer; }
        .receipt { max-width: 760px; margin: 0 auto; padding: 42px; border: 1px solid #cbd5e1; background: #fff; }
        .heading { padding-bottom: 20px; border-bottom: 2px solid #123b4a; text-align: center; }
        .heading h1 { margin: 0 0 7px; font-size: 24px; }
        .heading p { margin: 3px 0; color: #475569; }
        .receipt-number { margin: 24px 0; padding: 12px; background: #dcfce7; color: #123b4a; font-weight: 800; text-align: center; }
        .paid-status { display: inline-block; padding: 5px 12px; border-radius: 999px; background: #dcfce7; color: #166534; font-size: 12px; font-weight: 800; }
        .details { width: 100%; border-collapse: collapse; }
        .details th, .details td { padding: 12px 8px; border-bottom: 1px solid #e2e8f0; text-align: left; vertical-align: top; }
        .details th { width: 38%; color: #475569; font-size: 12px; text-transform: uppercase; }
        .amount { font-size: 20px; font-weight: 800; }
        .disclaimer { margin: 26px 0 0; padding-top: 15px; border-top: 1px solid #cbd5e1; color: #64748b; font-size: 12px; line-height: 1.6; }
        @media print {
            body { padding: 0; background: #fff; }
            .toolbar { display: none; }
            .receipt { max-width: none; border: 0; padding: 20mm; }
        }
        @media (max-width: 600px) {
            body { padding: 12px; }
            .receipt { padding: 22px; }
            .details th, .details td { padding: 9px 5px; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <a href="<?php echo $escape($back_url); ?>">Back</a>
        <button type="button" onclick="window.print()">Print / Save as PDF</button>
    </div>
    <main class="receipt">
        <header class="heading">
            <h1>PAYMENT ACKNOWLEDGMENT</h1>
            <p>Barangay Baybay</p>
            <p>Burgos, Surigao del Norte</p>
        </header>
        <div class="receipt-number">
            <?php echo $escape($receipt_number); ?>
            <span class="paid-status">PAID · VERIFIED</span>
        </div>
        <table class="details">
            <tbody>
                <tr><th>Resident</th><td><?php echo $escape($receipt['resident_name']); ?></td></tr>
                <tr><th>Resident ID</th><td><?php echo $escape($receipt['resident_id']); ?></td></tr>
                <tr><th>Request</th><td>REQ-<?php echo (int) $receipt['request_id']; ?> · <?php echo $escape($receipt['document_type']); ?> (<?php echo (int) $receipt['copies']; ?> cop(ies))</td></tr>
                <tr><th>Payment method</th><td><?php echo $escape($receipt['payment_method']); ?></td></tr>
                <tr><th>Provider reference</th><td><?php echo $escape($receipt['payment_reference'] ?: 'Not applicable'); ?></td></tr>
                <tr><th>Amount paid</th><td class="amount">₱<?php echo number_format((float) $receipt['amount'], 2); ?></td></tr>
                <tr><th>Submitted</th><td><?php echo $escape(date('F j, Y g:i A', strtotime($receipt['submitted_at']))); ?></td></tr>
                <tr><th>Verified</th><td><?php echo $escape(date('F j, Y g:i A', strtotime($receipt['reviewed_at']))); ?> by <?php echo $escape($receipt['reviewed_by']); ?></td></tr>
            </tbody>
        </table>
        <p class="disclaimer">This system-generated acknowledgment confirms a payment recorded and verified by Barangay Baybay. It is not a BIR Official Receipt or a municipal Community Tax Certificate.</p>
    </main>
</body>
</html>
