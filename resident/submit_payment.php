<?php
session_start();
require '../database/db.php';

header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'resident') {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Please sign in as a resident.']);
    exit();
}

$input = json_decode(file_get_contents('php://input'), true);
$respond = static function (int $status, string $message, ?int $transaction_id = null, ?string $amount = null): void {
    http_response_code($status);
    echo json_encode([
        'success' => $status >= 200 && $status < 300,
        'message' => $message,
        'transaction_id' => $transaction_id,
        'amount' => $amount,
    ]);
    exit();
};

if (!is_array($input)) {
    $respond(400, 'The payment submission is invalid.');
}

if (
    empty($_SESSION['resident_csrf_token'])
    || !isset($input['csrf_token'])
    || !hash_equals($_SESSION['resident_csrf_token'], (string) $input['csrf_token'])
) {
    $respond(403, 'Your session expired. Refresh the page and try again.');
}

$request_id = filter_var($input['request_id'] ?? null, FILTER_VALIDATE_INT);
$payment_method = trim((string) ($input['payment_method'] ?? ''));
$payment_reference = trim((string) ($input['payment_reference'] ?? ''));
$resident_id = (string) $_SESSION['resident_id'];
$valid_methods = ['GCash', 'PayMaya', 'Landbank', 'Over-the-counter/Personal Cash'];
$online_methods = ['GCash', 'PayMaya', 'Landbank'];

if (!$request_id || $request_id < 1 || !in_array($payment_method, $valid_methods, true)) {
    $respond(422, 'Select a valid request and payment method.');
}
if (strlen($payment_reference) > 100) {
    $respond(422, 'Payment references must be 100 characters or fewer.');
}
if (in_array($payment_method, $online_methods, true) && $payment_reference === '') {
    $respond(422, 'Enter the transaction reference from your payment provider.');
}

$transaction_started = false;
try {
    $conn->begin_transaction();
    $transaction_started = true;

    $request_query = $conn->prepare(
        'SELECT resident_name, resident_id, status, fee
         FROM document_requests
         WHERE id = ? AND resident_id = ?
         FOR UPDATE'
    );
    $request_query->bind_param('is', $request_id, $resident_id);
    $request_query->execute();
    $request = $request_query->get_result()->fetch_assoc();

    if (!$request) {
        $conn->rollback();
        $respond(404, 'The document request could not be found.');
    }
    if (in_array((string) $request['status'], ['Rejected', 'Released'], true)) {
        $conn->rollback();
        $respond(409, 'Payment cannot be submitted for a rejected or released request.');
    }

    $amount_value = preg_replace('/[^0-9.]/', '', (string) $request['fee']);
    if (!is_string($amount_value) || !preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D', $amount_value)) {
        $conn->rollback();
        $respond(422, 'The request fee is invalid. Contact the barangay office for help.');
    }
    $amount_cents = (int) round((float) $amount_value * 100);
    if ($amount_cents < 1) {
        $conn->rollback();
        $respond(422, 'No payment is due for this request.');
    }
    $amount = number_format($amount_cents / 100, 2, '.', '');

    $active_payment_query = $conn->prepare(
        "SELECT id, status
         FROM payment_transactions
         WHERE request_id = ? AND status IN ('Pending Verification', 'Paid')
         ORDER BY id DESC
         LIMIT 1
         FOR UPDATE"
    );
    $active_payment_query->bind_param('i', $request_id);
    $active_payment_query->execute();
    $active_payment = $active_payment_query->get_result()->fetch_assoc();
    if ($active_payment) {
        $conn->rollback();
        $message = $active_payment['status'] === 'Paid'
            ? 'This request already has a verified payment.'
            : 'A payment for this request is already awaiting admin verification.';
        $respond(409, $message);
    }

    if (in_array($payment_method, $online_methods, true)) {
        $duplicate_reference_query = $conn->prepare(
            'SELECT id FROM payment_transactions
             WHERE payment_method = ? AND payment_reference = ?
             LIMIT 1'
        );
        $duplicate_reference_query->bind_param('ss', $payment_method, $payment_reference);
        $duplicate_reference_query->execute();
        if ($duplicate_reference_query->get_result()->fetch_assoc()) {
            $conn->rollback();
            $respond(409, 'That payment reference has already been submitted.');
        }
    } else {
        $payment_reference = '';
    }

    $insert_payment = $conn->prepare(
        "INSERT INTO payment_transactions
            (request_id, resident_id, resident_name, amount, payment_method, payment_reference)
         VALUES (?, ?, ?, ?, ?, NULLIF(?, ''))"
    );
    $payment_resident_name = (string) $request['resident_name'];
    $insert_payment->bind_param(
        'isssss',
        $request_id,
        $resident_id,
        $payment_resident_name,
        $amount,
        $payment_method,
        $payment_reference
    );
    $insert_payment->execute();
    $transaction_id = (int) $conn->insert_id;
    $conn->commit();
    $transaction_started = false;

    $respond(201, 'Payment submitted. It will be marked paid after an admin verifies receipt of the funds.', $transaction_id, $amount);
} catch (mysqli_sql_exception $error) {
    if ($transaction_started) {
        $conn->rollback();
    }
    if ((int) $error->getCode() === 1062) {
        $respond(409, 'That payment reference has already been submitted.');
    }
    error_log('Unable to record resident payment submission: ' . $error->getMessage());
    $respond(500, 'The payment could not be submitted. Please try again.');
} catch (Throwable $error) {
    if ($transaction_started) {
        $conn->rollback();
    }
    error_log('Unable to record resident payment submission: ' . $error->getMessage());
    $respond(500, 'The payment could not be submitted. Please try again.');
}
