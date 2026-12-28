<?php
session_start();
require '../database/db.php';

header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'resident') {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Please sign in as a resident.']);
    exit();
}

$resident_id = (string) $_SESSION['resident_id'];
$requests_query = $conn->prepare(
    'SELECT r.id, r.document_type, r.purok, r.request_date, r.claim_date, r.fee, r.status,
            p.id AS payment_id, p.amount AS payment_amount, p.payment_method,
            p.payment_reference, p.status AS payment_status, p.submitted_at AS payment_submitted_at,
            p.reviewed_at AS payment_reviewed_at, p.rejection_reason
     FROM document_requests r
     LEFT JOIN payment_transactions p
       ON p.id = (
            SELECT MAX(latest_payment.id)
            FROM payment_transactions latest_payment
            WHERE latest_payment.request_id = r.id
       )
     WHERE r.resident_id = ?
     ORDER BY r.request_date DESC, r.id DESC'
);
$requests_query->bind_param('s', $resident_id);
$requests_query->execute();
$result = $requests_query->get_result();
$requests = [];

while ($row = $result->fetch_assoc()) {
    $payment_status = (string) ($row['payment_status'] ?? '');
    $requests[] = [
        'id' => (int) $row['id'],
        'ref' => 'REQ-' . (int) $row['id'],
        'doc' => $row['document_type'],
        'barangay' => $row['purok'],
        'filed' => $row['request_date'] ? date('Y-m-d', strtotime($row['request_date'])) : '',
        'claimDate' => $row['claim_date'] ?? '',
        'fee' => (float) preg_replace('/[^0-9.]/', '', (string) $row['fee']),
        'status' => $row['status'] ?: 'New',
        'paid' => $payment_status === 'Paid',
        'paymentId' => $row['payment_id'] !== null ? (int) $row['payment_id'] : null,
        'paymentStatus' => $payment_status !== '' ? $payment_status : 'Unpaid',
        'paymentAmount' => $row['payment_amount'] !== null ? (float) $row['payment_amount'] : null,
        'paymentMethod' => $row['payment_method'] ?? '',
        'paymentReference' => $row['payment_reference'] ?? '',
        'paymentSubmittedAt' => $row['payment_submitted_at'] ?? '',
        'paymentReviewedAt' => $row['payment_reviewed_at'] ?? '',
        'paymentRejectionReason' => $row['rejection_reason'] ?? '',
    ];
}

echo json_encode(['success' => true, 'requests' => $requests]);
