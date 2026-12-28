<?php
session_start();

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header('Location: ../public/index.php');
    exit();
}

require '../database/db.php';
require '../database/document_fee_helpers.php';

if (empty($_SESSION['admin_csrf_token'])) {
    $_SESSION['admin_csrf_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf_token = (string) ($_POST['csrf_token'] ?? '');
    $document_type = trim((string) ($_POST['document_type'] ?? ''));
    $fee_value = trim((string) ($_POST['fee'] ?? ''));
    $catalog = get_document_fee_catalog($conn);

    if (
        empty($_SESSION['admin_csrf_token'])
        || !hash_equals($_SESSION['admin_csrf_token'], $csrf_token)
    ) {
        $_SESSION['document_fee_notice'] = 'Your session expired. Refresh the page and try again.';
        $_SESSION['document_fee_notice_is_error'] = true;
    } elseif (!array_key_exists($document_type, $catalog)) {
        $_SESSION['document_fee_notice'] = 'Select a valid document type.';
        $_SESSION['document_fee_notice_is_error'] = true;
    } elseif (!preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D', $fee_value)) {
        $_SESSION['document_fee_notice'] = 'Enter a fee from 0.00 to 99,999,999.99 with up to two decimal places.';
        $_SESSION['document_fee_notice_is_error'] = true;
    } else {
        try {
            $fee = number_format((float) $fee_value, 2, '.', '');
            $update_fee = $conn->prepare(
                'UPDATE document_fees SET fee = ? WHERE document_type = ?'
            );
            $update_fee->bind_param('ss', $fee, $document_type);
            $update_fee->execute();
            $_SESSION['document_fee_notice'] = $document_type . ' fee updated.';
            $_SESSION['document_fee_notice_is_error'] = false;
        } catch (Throwable $error) {
            error_log('Unable to update document fee: ' . $error->getMessage());
            $_SESSION['document_fee_notice'] = 'The document fee could not be updated. Please try again.';
            $_SESSION['document_fee_notice_is_error'] = true;
        }
    }

    header('Location: document_fees.php');
    exit();
}

$catalog = get_document_fee_catalog($conn);
$notice = (string) ($_SESSION['document_fee_notice'] ?? '');
$notice_is_error = (bool) ($_SESSION['document_fee_notice_is_error'] ?? false);
unset($_SESSION['document_fee_notice'], $_SESSION['document_fee_notice_is_error']);
$escape = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Document Fees - E-Serbisyo Baybay</title>
    <style>
        * { box-sizing: border-box; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        body { margin: 0; padding: 32px; background: #f0f9ff; color: #1a202c; }
        main { width: min(900px, 100%); margin: 0 auto; }
        .page-heading { display: flex; justify-content: space-between; align-items: center; gap: 16px; margin-bottom: 20px; }
        h1 { margin: 0; font-size: 28px; }
        .back-link { color: #0369a1; font-weight: 700; text-decoration: none; }
        .panel { overflow: hidden; background: #fff; border: 1px solid #d1d5db; border-radius: 16px; }
        .intro { padding: 18px 22px; border-bottom: 1px solid #e2e8f0; color: #4a5568; }
        .notice { margin: 18px 22px 0; padding: 12px 14px; border-radius: 10px; font-weight: 700; }
        .notice.success { background: #d1fae5; color: #065f46; }
        .notice.error { background: #fee2e2; color: #991b1b; }
        .fee-row { display: grid; grid-template-columns: minmax(0, 1fr) minmax(220px, 0.8fr); gap: 20px; align-items: center; padding: 18px 22px; border-bottom: 1px solid #edf2f7; }
        .fee-row:last-child { border-bottom: 0; }
        .fee-name { font-weight: 800; }
        .fee-updated { display: block; margin-top: 4px; color: #718096; font-size: 12px; }
        .fee-form { display: flex; align-items: center; gap: 10px; }
        .fee-form label { font-weight: 700; }
        .fee-form input { width: 100%; min-width: 0; padding: 9px 10px; border: 1px solid #cbd5e0; border-radius: 8px; font-size: 14px; }
        .fee-form button { padding: 10px 16px; border: 1px solid #075985; border-radius: 22px; background: #0369a1; color: #fff; font-weight: 800; cursor: pointer; }
        .fee-form button:hover { background: #075985; }
        @media (max-width: 600px) {
            body { padding: 18px 12px; }
            .page-heading, .fee-row { align-items: flex-start; grid-template-columns: 1fr; }
            .page-heading { flex-direction: column; }
        }
    </style>
</head>
<body>
    <main>
        <div class="page-heading">
            <h1>Manage Document Fees</h1>
            <a class="back-link" href="admin_dashboard.php">Back to dashboard</a>
        </div>
        <section class="panel">
            <div class="intro">Update the fee per copy. Residents will see the saved fee when they open either request portal; new requests use the current database fee.</div>
            <?php if ($notice !== ''): ?>
                <p class="notice <?php echo $notice_is_error ? 'error' : 'success'; ?>" role="status"><?php echo $escape($notice); ?></p>
            <?php endif; ?>
            <?php $row_number = 0; ?>
            <?php foreach ($catalog as $document_type => $current_fee): ?>
                <div class="fee-row">
                    <div class="fee-name">
                        <?php echo $escape($document_type); ?>
                        <span class="fee-updated">Current fee: ₱<?php echo number_format((float) $current_fee, 2); ?> per copy</span>
                    </div>
                    <form class="fee-form" method="post" action="document_fees.php">
                        <input type="hidden" name="csrf_token" value="<?php echo $escape($_SESSION['admin_csrf_token']); ?>">
                        <input type="hidden" name="document_type" value="<?php echo $escape($document_type); ?>">
                        <label for="fee-<?php echo $row_number; ?>">₱</label>
                        <input
                            id="fee-<?php echo $row_number; ?>"
                            name="fee"
                            type="number"
                            min="0"
                            max="99999999.99"
                            step="0.01"
                            value="<?php echo $escape(number_format((float) $current_fee, 2, '.', '')); ?>"
                            required
                        >
                        <button type="submit">Save</button>
                    </form>
                </div>
                <?php $row_number++; ?>
            <?php endforeach; ?>
        </section>
    </main>
</body>
</html>
