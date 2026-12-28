<?php
session_start();
require '../database/db.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    http_response_code(401);
    exit('Please sign in as an administrator.');
}

$redirect = static function (string $message): void {
    $_SESSION['payment_management_notice'] = $message;
    header('Location: admin_dashboard.php?view=paymentManagement');
    exit();
};

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Method not allowed.');
}

$csrf_token = (string) ($_POST['csrf_token'] ?? '');
$payment_id = filter_var($_POST['payment_id'] ?? null, FILTER_VALIDATE_INT);
$new_status = (string) ($_POST['status'] ?? '');
$rejection_reason = trim((string) ($_POST['rejection_reason'] ?? ''));

if (
    empty($_SESSION['admin_csrf_token'])
    || !hash_equals($_SESSION['admin_csrf_token'], $csrf_token)
    || !$payment_id
    || $payment_id < 1
    || !in_array($new_status, ['Paid', 'Rejected'], true)
) {
    $redirect('Unable to review this payment. Refresh the page and try again.');
}
if ($new_status === 'Rejected' && ($rejection_reason === '' || strlen($rejection_reason) > 255)) {
    $redirect('Enter a rejection reason of 1 to 255 characters.');
}

$transaction_started = false;
try {
    $conn->begin_transaction();
    $transaction_started = true;

    $payment_lookup = $conn->prepare(
        'SELECT status FROM payment_transactions WHERE id = ? FOR UPDATE'
    );
    $payment_lookup->bind_param('i', $payment_id);
    $payment_lookup->execute();
    $payment = $payment_lookup->get_result()->fetch_assoc();

    if (!$payment) {
        $conn->rollback();
        $redirect('The payment transaction could not be found.');
    }
    if ($payment['status'] !== 'Pending Verification') {
        $conn->rollback();
        $redirect('This payment has already been reviewed.');
    }

    $reviewed_by = substr((string) ($_SESSION['full_name'] ?? 'Administrator'), 0, 100);
    $saved_reason = $new_status === 'Rejected' ? $rejection_reason : null;
    $update_payment = $conn->prepare(
        'UPDATE payment_transactions
         SET status = ?, reviewed_at = CURRENT_TIMESTAMP, reviewed_by = ?, rejection_reason = ?
         WHERE id = ? AND status = \'Pending Verification\''
    );
    $update_payment->bind_param('sssi', $new_status, $reviewed_by, $saved_reason, $payment_id);
    $update_payment->execute();

    if ($update_payment->affected_rows !== 1) {
        $conn->rollback();
        $redirect('The payment could not be reviewed because its status changed.');
    }

    $conn->commit();
    $transaction_started = false;
    $redirect($new_status === 'Paid'
        ? 'Payment verified. The printable acknowledgment is now available.'
        : 'Payment submission rejected. The resident can review the reason and resubmit.');
} catch (Throwable $error) {
    if ($transaction_started) {
        $conn->rollback();
    }
    error_log('Unable to review payment transaction: ' . $error->getMessage());
    $redirect('The payment could not be reviewed. Please try again.');
}
