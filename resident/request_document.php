<?php
session_start();
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'resident') {
    header("Location: ../public/index.php");
    exit();
}

require '../database/db.php';
require '../database/document_fee_helpers.php';
$document_fees = get_document_fee_catalog($conn);
$document_processing_times = [
    'Barangay Clearance' => '1 - 2 days',
    'Certificate of Residency' => '1 day',
    'Certificate of Indigency' => '1 day',
    'Barangay Business Permit' => '3 - 5 days',
    'Certificate of Good Moral' => '2 days',
    'Community Tax Certificate (Cedula)' => 'Same day',
    'PhilHealth Certificate' => '1 - 2 days',
];
$document_options = [];
foreach ($document_processing_times as $document_type => $processing_time) {
    if (array_key_exists($document_type, $document_fees)) {
        $document_options[] = [
            'name' => $document_type,
            'fee' => $document_fees[$document_type],
            'processing_time' => $processing_time,
        ];
    }
}
if ($document_options === []) {
    throw new RuntimeException('No supported document fees are available.');
}
$default_document = $document_options[0];
$default_fee_label = (float) $default_document['fee'] === 0.0
    ? 'Free of charge'
    : '₱' . number_format((float) $default_document['fee'], 2);

if (empty($_SESSION['resident_csrf_token'])) {
    $_SESSION['resident_csrf_token'] = bin2hex(random_bytes(32));
}
$success = $_SESSION['request_success'] ?? '';
$error = $_SESSION['request_error'] ?? '';
unset($_SESSION['request_success'], $_SESSION['request_error']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Request Document - E-Serbisyo Baybay</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        body { background-color: #f0f9ff; display: flex; min-height: 100vh; color: #1a202c; }
        .sidebar { width: 250px; background-color: #dcfce7; border-right: 1px solid #bbf7d0; display: flex; flex-direction: column; justify-content: space-between; padding: 20px 0; }
        .sidebar-brand { display: flex; align-items: center; gap: 10px; padding: 0 20px 18px 20px; border-bottom: 1px solid #86efac; }
        .brand-logo { width: 42px; height: 42px; flex: 0 0 42px; border-radius: 50%; background: #fff; border: 1px solid #7dd3fc; object-fit: contain; }
        .brand-text h3 { font-size: 14px; font-weight: 800; }
        .brand-text span { font-size: 10px; color: #4a5568; }
        .nav-menu { list-style: none; padding: 15px 12px; display: flex; flex-direction: column; gap: 6px; }
        .nav-item { padding: 10px 14px; border-radius: 10px; font-size: 13.5px; font-weight: 700; color: #1a202c; cursor: pointer; text-decoration: none; display: block; }
        .nav-item:hover, .nav-item.active { background-color: #bae6fd; }
        
        .main-wrapper { flex: 1; padding: 30px; overflow-y: auto; }
        h1 { font-size: 28px; font-weight: 900; margin-bottom: 5px; }
        p.subtitle { color: #4a5568; font-size: 13px; margin-bottom: 25px; }
        
        .form-layout { display: grid; grid-template-columns: 2fr 1fr; gap: 20px; }
        .card { background: #fff; border: 1px solid #d1d5db; border-radius: 16px; padding: 22px; margin-bottom: 20px; box-shadow: 0 2px 5px rgba(0,0,0,0.02); }
        .card h3 { font-size: 15px; font-weight: 800; margin-bottom: 15px; }
        
        .doc-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
        .doc-option { border: 1px solid #cbd5e0; border-radius: 12px; padding: 14px; cursor: pointer; transition: 0.2s; }
        .doc-option.selected { border-color: #0369a1; background: #eff6ff; }
        .doc-option h4 { font-size: 14px; font-weight: 800; margin-bottom: 4px; }
        .doc-option span { font-size: 12px; color: #718096; }

        .input-group { margin-bottom: 15px; }
        .input-group label { display: block; font-size: 12px; font-weight: bold; margin-bottom: 5px; }
        .input-control { width: 100%; padding: 10px 14px; border: 1px solid #cbd5e0; border-radius: 10px; font-size: 13.5px; outline: none; background: #fff; }
        .input-control:focus { border-color: #0284c7; box-shadow: 0 0 0 3px rgba(2, 132, 199, .2); }

        .summary-box { background: #fff; border: 1px solid #d1d5db; border-radius: 16px; padding: 22px; box-shadow: 0 2px 5px rgba(0,0,0,0.02); height: fit-content; }
        .summary-row { display: flex; justify-content: space-between; font-size: 13.5px; margin-bottom: 12px; color: #4a5568; }
        .summary-total { display: flex; justify-content: space-between; font-size: 18px; font-weight: 900; margin: 18px 0; border-top: 1px solid #e2e8f0; padding-top: 12px; color: #000; }
        .submit-btn { width: 100%; background: #0369a1; border: 1px solid #075985; color: #fff; padding: 13px; border-radius: 24px; font-size: 15px; font-weight: bold; cursor: pointer; transition: 0.2s; }
        .submit-btn:hover { background: #075985; }
        
        .alert-success { background: #d1fae5; color: #065f46; padding: 12px; border-radius: 10px; margin-bottom: 20px; font-weight: bold; font-size: 13.5px; }
        .alert-error { background: #fee2e2; color: #991b1b; padding: 12px; border-radius: 10px; margin-bottom: 20px; font-weight: bold; font-size: 13.5px; }
    </style>
</head>
<body>

    <aside class="sidebar">
        <div>
            <div class="sidebar-brand">
                <img class="brand-logo" src="../assets/img/barangay-baybay-seal.png" alt="Barangay Baybay seal">
                <div class="brand-text">
                    <h3>E-Serbisyo Baybay</h3>
                    <span>E Certificate Management System</span>
                </div>
            </div>
            <ul class="nav-menu">
                <a href="dashboard.php" class="nav-item">Dashboard</a>
                <a href="request_document.php" class="nav-item active">Request Document</a>
                <a href="../public/logout.php" class="nav-item">Sign out</a>
            </ul>
        </div>
    </aside>

    <div class="main-wrapper">
        <h1>Request Document</h1>
        <p class="subtitle">Requests are routed to your barangay secretary for verification.</p>

        <?php if ($success): ?>
            <div class="alert-success"><?php echo htmlspecialchars($success); ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert-error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <form method="POST" action="submit_request.php">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['resident_csrf_token']); ?>">
            <input type="hidden" name="document_type" id="selectedDocInput" value="<?php echo htmlspecialchars($default_document['name'], ENT_QUOTES, 'UTF-8'); ?>">

            <div class="form-layout">
                <div>
                    <!-- 1. Choose Document Type -->
                    <div class="card">
                        <h3>1. Choose Document Type</h3>
                        <div class="doc-grid">
                                <?php foreach ($document_options as $index => $option): ?>
                                    <?php
                                    $option_fee_label = (float) $option['fee'] === 0.0
                                        ? 'Free of charge'
                                        : '₱' . number_format((float) $option['fee'], 2);
                                    ?>
                                    <div
                                        class="doc-option<?php echo $index === 0 ? ' selected' : ''; ?>"
                                        data-document-type="<?php echo htmlspecialchars($option['name'], ENT_QUOTES, 'UTF-8'); ?>"
                                        data-fee="<?php echo htmlspecialchars($option['fee'], ENT_QUOTES, 'UTF-8'); ?>"
                                        data-processing-time="<?php echo htmlspecialchars($option['processing_time'], ENT_QUOTES, 'UTF-8'); ?>"
                                    >
                                        <h4><?php echo htmlspecialchars($option['name'], ENT_QUOTES, 'UTF-8'); ?></h4>
                                        <span><?php echo htmlspecialchars($option_fee_label, ENT_QUOTES, 'UTF-8'); ?> • <?php echo htmlspecialchars($option['processing_time'], ENT_QUOTES, 'UTF-8'); ?></span>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>

                    <!-- 2. Request Details -->
                    <div class="card">
                        <h3>2. Request Details</h3>
                        <div class="input-group">
                            <label>Issuing Purok</label>
                            <input type="text" name="purok" class="input-control" value="<?php echo htmlspecialchars($_SESSION['purok']); ?>" readonly>
                        </div>
                        <div class="input-group">
                            <label>Number of Copies</label>
                            <input type="number" id="requestCopies" name="copies" class="input-control" value="1" min="1" max="10" required>
                        </div>
                        <div class="input-group">
                            <label>Planned Claim Date</label>
                            <input type="date" name="claim_date" class="input-control" min="<?php echo date('Y-m-d'); ?>" required>
                        </div>
                        <div class="input-group">
                            <label>Purpose of Request</label>
                            <input type="text" name="purpose" class="input-control" placeholder="e.g. Employment, Business requirement, Bank account opening" required>
                        </div>
                    </div>
                </div>

                <!-- Summary Panel -->
                <div class="summary-box">
                    <h3>Summary</h3>
                    <div class="summary-row">
                        <span>Document</span>
                        <b id="summaryDoc"><?php echo htmlspecialchars($default_document['name'], ENT_QUOTES, 'UTF-8'); ?></b>
                    </div>
                    <div class="summary-row">
                        <span>Processing</span>
                        <b id="summaryProcess"><?php echo htmlspecialchars($default_document['processing_time'], ENT_QUOTES, 'UTF-8'); ?></b>
                    </div>
                    <div class="summary-row">
                        <span>Fee per copy</span>
                        <b id="summaryFee"><?php echo htmlspecialchars($default_fee_label, ENT_QUOTES, 'UTF-8'); ?></b>
                    </div>
                    <div class="summary-total">
                        <span>Total Due</span>
                        <span id="summaryTotal"><?php echo htmlspecialchars($default_fee_label, ENT_QUOTES, 'UTF-8'); ?></span>
                    </div>
                    <button type="submit" class="submit-btn">Submit Request</button>
                    <p style="font-size: 11px; color: #718096; text-align: center; margin-top: 12px;">You may pay online after the barangay verifies your record.</p>
                </div>
            </div>
        </form>
    </div>

<script>
function formatFee(fee) {
    return fee === 0 ? 'Free of charge' : `₱${fee.toFixed(2)}`;
}

function selectDoc(element) {
    document.querySelectorAll('.doc-option').forEach(el => el.classList.remove('selected'));
    element.classList.add('selected');

    document.getElementById('selectedDocInput').value = element.dataset.documentType;
    document.getElementById('summaryDoc').innerText = element.dataset.documentType;
    document.getElementById('summaryProcess').innerText = element.dataset.processingTime;
    updateSummary();
}

function updateSummary() {
    const selectedOption = document.querySelector('.doc-option.selected');
    if (!selectedOption) return;
    const fee = Number(selectedOption.dataset.fee);
    const copies = Math.max(1, Math.min(10, Number(document.getElementById('requestCopies').value) || 1));
    document.getElementById('summaryFee').innerText = formatFee(fee);
    document.getElementById('summaryTotal').innerText = formatFee(fee * copies);
}

document.querySelectorAll('.doc-option').forEach(option => {
    option.addEventListener('click', () => selectDoc(option));
});
document.getElementById('requestCopies').addEventListener('input', updateSummary);
</script>

</body>
</html>