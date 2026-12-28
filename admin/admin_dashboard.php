<?php
session_start();
require '../database/db.php';

// Only authenticated barangay administrators may access this page.
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../public/index.php");
    exit();
}

if (empty($_SESSION['admin_csrf_token'])) {
    $_SESSION['admin_csrf_token'] = bin2hex(random_bytes(32));
}

$payment_management_notice = (string) ($_SESSION['payment_management_notice'] ?? '');
unset($_SESSION['payment_management_notice']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_appointment_status') {
    $appointment_id = filter_var($_POST['appointment_id'] ?? null, FILTER_VALIDATE_INT);
    $new_status = (string) ($_POST['status'] ?? '');
    $csrf_token = (string) ($_POST['csrf_token'] ?? '');
    $valid_appointment_statuses = ['Pending Review', 'Confirmed', 'Completed', 'No-show', 'Cancelled'];

    if (
        empty($_SESSION['admin_csrf_token'])
        || !hash_equals($_SESSION['admin_csrf_token'], $csrf_token)
        || !$appointment_id
        || !in_array($new_status, $valid_appointment_statuses, true)
    ) {
        $_SESSION['appointment_management_notice'] = 'Unable to update the appointment. Refresh and try again.';
    } else {
        try {
            $update_appointment = $conn->prepare(
                'UPDATE appointments SET status = ? WHERE id = ? AND status <> ?'
            );
            $released_status = 'Cancelled';
            $update_appointment->bind_param('sis', $new_status, $appointment_id, $released_status);
            $update_appointment->execute();
            $_SESSION['appointment_management_notice'] = $update_appointment->affected_rows === 1
                ? 'Appointment status updated.'
                : 'No appointment was changed. It may already have that status or no longer exist.';
        } catch (Throwable $error) {
            error_log('Unable to update appointment status: ' . $error->getMessage());
            $_SESSION['appointment_management_notice'] = 'The appointment status could not be updated. Please try again.';
        }
    }

    header('Location: admin_dashboard.php?view=appointmentManagement');
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_request_status') {
    $valid_statuses = ['New', 'In Review', 'For Payment', 'Processing', 'Ready', 'Released', 'Rejected'];
    $request_id = filter_var($_POST['request_id'] ?? null, FILTER_VALIDATE_INT);
    $new_status = (string) ($_POST['status'] ?? '');
    $csrf_token = (string) ($_POST['csrf_token'] ?? '');

    if (
        empty($_SESSION['admin_csrf_token'])
        || !hash_equals($_SESSION['admin_csrf_token'], $csrf_token)
        || !$request_id
        || !in_array($new_status, $valid_statuses, true)
    ) {
        $_SESSION['request_management_notice'] = 'Unable to update the request. Refresh and try again.';
    } else {
        try {
            $conn->begin_transaction();
            $request_lookup = $conn->prepare(
                'SELECT resident_id, resident_name, document_type, status, claim_date
                 FROM document_requests WHERE id = ? FOR UPDATE'
            );
            $request_lookup->bind_param('i', $request_id);
            $request_lookup->execute();
            $request_result = $request_lookup->get_result();
            $request = $request_result->fetch_assoc();

            if (!$request) {
                $conn->rollback();
                $_SESSION['request_management_notice'] = 'No matching request was found.';
            } elseif ($request['status'] === $new_status) {
                $conn->commit();
                $_SESSION['request_management_notice'] = 'The request already has that status.';
            } else {
                $update_request = $conn->prepare(
                    "UPDATE document_requests
                     SET status = ?,
                         released_at = CASE
                             WHEN ? = 'Released' THEN COALESCE(released_at, CURRENT_TIMESTAMP)
                             ELSE NULL
                         END
                     WHERE id = ?"
                );
                $update_request->bind_param('ssi', $new_status, $new_status, $request_id);
                $update_request->execute();

                $request_ref = 'REQ-' . $request_id;
                $claim_date_message = !empty($request['claim_date'])
                    ? ' Planned claim date: ' . date('M j, Y', strtotime($request['claim_date'])) . '.'
                    : '';
                $notification_title = $request['document_type'] . ' request ' . $new_status;
                $notification_message = sprintf(
                    'The status of %s (%s) was updated from %s to %s by the barangay admin.%s',
                    $request_ref,
                    $request['document_type'],
                    $request['status'],
                    $new_status,
                    $claim_date_message
                );
                $notification = $conn->prepare(
                    'INSERT INTO resident_notifications (resident_id, request_id, title, message)
                     VALUES (?, ?, ?, ?)'
                );
                $notification->bind_param(
                    'siss',
                    $request['resident_id'],
                    $request_id,
                    $notification_title,
                    $notification_message
                );
                $notification->execute();
                $conn->commit();
                $_SESSION['request_management_notice'] = 'Request status updated and resident notified.';
            }
        } catch (Throwable $error) {
            $conn->rollback();
            error_log('Unable to update document request or notify resident: ' . $error->getMessage());
            $_SESSION['request_management_notice'] = 'The request could not be updated. Please try again.';
        }
    }

    $return_view = ($_POST['return_view'] ?? '') === 'documentProcessing'
        ? 'documentProcessing'
        : 'requestManagement';
    header('Location: admin_dashboard.php?view=' . $return_view);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create_resident_record') {
    $csrf_token = (string) ($_POST['csrf_token'] ?? '');
    $full_name = trim((string) ($_POST['full_name'] ?? ''));
    $date_of_birth = trim((string) ($_POST['date_of_birth'] ?? ''));
    $civil_status = trim((string) ($_POST['civil_status'] ?? ''));
    $mobile_number = trim((string) ($_POST['mobile_number'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));
    $purok = trim((string) ($_POST['purok'] ?? ''));
    $years_residency = trim((string) ($_POST['years_residency'] ?? ''));
    $voter_status = trim((string) ($_POST['voter_status'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $valid_civil_statuses = ['', 'Single', 'Married', 'Widowed', 'Separated'];
    $valid_voter_statuses = ['', 'Registered', 'Not registered', 'Not sure'];
    $resident_record_error = '';

    if (
        empty($_SESSION['admin_csrf_token'])
        || !hash_equals($_SESSION['admin_csrf_token'], $csrf_token)
    ) {
        $resident_record_error = 'Your session expired. Refresh and try again.';
    } elseif ($full_name === '' || strlen($full_name) > 100) {
        $resident_record_error = 'Enter a full name of up to 100 characters.';
    } elseif (!preg_match('/^Purok [1-6]$/', $purok)) {
        $resident_record_error = 'Select a valid purok.';
    } elseif (!in_array($civil_status, $valid_civil_statuses, true)) {
        $resident_record_error = 'Select a valid civil status.';
    } elseif (!in_array($voter_status, $valid_voter_statuses, true)) {
        $resident_record_error = 'Select a valid voter status.';
    } elseif (
        $date_of_birth !== ''
        && (
            !($birth_date = DateTime::createFromFormat('!Y-m-d', $date_of_birth))
            || (DateTime::getLastErrors() !== false && (
                DateTime::getLastErrors()['warning_count'] || DateTime::getLastErrors()['error_count']
            ))
            || $birth_date->format('Y-m-d') !== $date_of_birth
            || $date_of_birth > date('Y-m-d')
        )
    ) {
        $resident_record_error = 'Enter a valid date of birth.';
    } elseif (
        $mobile_number !== ''
        && (strlen($mobile_number) > 30 || !preg_match('/^[0-9+().\-\s]+$/', $mobile_number))
    ) {
        $resident_record_error = 'Enter a valid mobile number or leave it blank.';
    } elseif ($email !== '' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254)) {
        $resident_record_error = 'Enter a valid email address or leave it blank.';
    } elseif (
        $years_residency !== ''
        && (!ctype_digit($years_residency) || (int) $years_residency > 150)
    ) {
        $resident_record_error = 'Years of residency must be a number from 0 to 150.';
    } elseif (strlen($password) < 8 || strlen($password) > 255) {
        $resident_record_error = 'Set an initial password between 8 and 255 characters.';
    }

    if ($resident_record_error !== '') {
        $_SESSION['resident_management_notice'] = $resident_record_error;
        $_SESSION['resident_management_notice_is_error'] = true;
        header('Location: admin_dashboard.php?view=residentManagement&addResident=1');
        exit();
    }

    $resident_id = 'WALKIN-' . strtoupper(bin2hex(random_bytes(6)));
    try {
        $insert_resident = $conn->prepare(
            'INSERT INTO users (
                full_name, profile_full_name, date_of_birth, civil_status,
                mobile_number, email, profile_purok, years_residency, voter_status,
                resident_id, password, purok, role
             ) VALUES (?, ?, NULLIF(?, \'\'), NULLIF(?, \'\'), NULLIF(?, \'\'),
                       NULLIF(?, \'\'), ?, NULLIF(?, \'\'), NULLIF(?, \'\'),
                       ?, ?, ?, \'resident\')'
        );
        $insert_resident->bind_param(
            'ssssssssssss',
            $full_name,
            $full_name,
            $date_of_birth,
            $civil_status,
            $mobile_number,
            $email,
            $purok,
            $years_residency,
            $voter_status,
            $resident_id,
            $password,
            $purok
        );
        $insert_resident->execute();
        $_SESSION['resident_management_notice'] = 'Resident record added. Resident ID: ' . $resident_id;
        $_SESSION['resident_management_notice_is_error'] = false;
    } catch (Throwable $error) {
        error_log('Unable to create resident record: ' . $error->getMessage());
        $_SESSION['resident_management_notice'] = 'The resident record could not be saved. Please try again.';
        $_SESSION['resident_management_notice_is_error'] = true;
        header('Location: admin_dashboard.php?view=residentManagement&addResident=1');
        exit();
    }

    header('Location: admin_dashboard.php?view=residentManagement');
    exit();
}

$total_logins = 0;
$total_residents = 0;
$pending_requests = 0;
$collection_today = null;
$unpaid_fees_estimate = null;
$remittance_fees_estimate = null;
$payment_metrics_available = false;
$request_status_counts = [];
$document_workload = [
    'Barangay Clearance' => ['requested_residents' => 0, 'requests' => 0, 'claimed_residents' => 0, 'claimed_requests' => 0],
    'Certificate of Residency' => ['requested_residents' => 0, 'requests' => 0, 'claimed_residents' => 0, 'claimed_requests' => 0],
    'Certificate of Indigency' => ['requested_residents' => 0, 'requests' => 0, 'claimed_residents' => 0, 'claimed_requests' => 0],
    'Barangay Business Permit' => ['requested_residents' => 0, 'requests' => 0, 'claimed_residents' => 0, 'claimed_requests' => 0],
    'Certificate of Good Moral' => ['requested_residents' => 0, 'requests' => 0, 'claimed_residents' => 0, 'claimed_requests' => 0],
    'Community Tax Certificate (Cedula)' => ['requested_residents' => 0, 'requests' => 0, 'claimed_residents' => 0, 'claimed_requests' => 0],
    'PhilHealth Certificate' => ['requested_residents' => 0, 'requests' => 0, 'claimed_residents' => 0, 'claimed_requests' => 0],
];
$logs = false;
$residents_list = false;
$requests_query = false;
$processing_requests_query = false;
$appointments_query = false;
$appointment_metrics_available = false;
$appointments_booked_today = null;
$appointments_no_shows_week = null;
$appointment_slots_per_hour = null;

function safeQuery($conn, $sql) {
    try {
        return $conn->query($sql);
    } catch (Throwable $error) {
        return false;
    }
}

$login_count = safeQuery($conn, "SELECT COUNT(*) AS total FROM login_logs");
if ($login_count) {
    $row = $login_count->fetch_assoc();
    $total_logins = (int) ($row['total'] ?? 0);
}

$resident_count = safeQuery($conn, "SELECT COUNT(*) AS total FROM users WHERE role = 'resident'");
if ($resident_count) {
    $row = $resident_count->fetch_assoc();
    $total_residents = (int) ($row['total'] ?? 0);
}

$pending_count = safeQuery($conn, "SELECT COUNT(*) AS total FROM document_requests WHERE status IN ('New', 'Processing', 'Pending', 'In Review')");
if ($pending_count) {
    $row = $pending_count->fetch_assoc();
    $pending_requests = (int) ($row['total'] ?? 0);
}

try {
    $payment_metrics_result = $conn->query(
        "SELECT
            COALESCE(SUM(CASE
                WHEN status = 'Released' AND DATE(request_date) = CURDATE()
                THEN CAST(REPLACE(REPLACE(REPLACE(fee, '₱', ''), ',', ''), ' ', '') AS DECIMAL(10,2))
                ELSE 0 END), 0) AS released_fees_today,
            COALESCE(SUM(CASE
                WHEN status IN ('New', 'In Review', 'For Payment', 'Processing', 'Ready', 'Pending')
                THEN CAST(REPLACE(REPLACE(REPLACE(fee, '₱', ''), ',', ''), ' ', '') AS DECIMAL(10,2))
                ELSE 0 END), 0) AS outstanding_fee_estimate,
            COALESCE(SUM(CASE
                WHEN status = 'Released'
                    AND request_date >= DATE_FORMAT(CURDATE(), '%Y-%m-01')
                    AND request_date < DATE_FORMAT(CURDATE() + INTERVAL 1 MONTH, '%Y-%m-01')
                THEN CAST(REPLACE(REPLACE(REPLACE(fee, '₱', ''), ',', ''), ' ', '') AS DECIMAL(10,2))
                ELSE 0 END), 0) AS released_fees_this_month
         FROM document_requests"
    );
    $payment_metrics = $payment_metrics_result->fetch_assoc();
    $collection_today = (float) $payment_metrics['released_fees_today'];
    $unpaid_fees_estimate = (float) $payment_metrics['outstanding_fee_estimate'];
    $remittance_fees_estimate = (float) $payment_metrics['released_fees_this_month'];
    $payment_metrics_available = true;
} catch (Throwable $error) {
    error_log('Unable to calculate payment dashboard estimates: ' . $error->getMessage());
}

$payment_transactions_query = null;
$payment_records_available = false;
$verified_payment_metrics = [
    'verified_today' => 0,
    'pending_count' => 0,
    'online_month' => 0,
    'cash_month' => 0,
];
try {
    $payment_summary_result = $conn->query(
        "SELECT
            COALESCE(SUM(CASE
                WHEN status = 'Paid' AND DATE(reviewed_at) = CURDATE()
                THEN amount ELSE 0 END), 0) AS verified_today,
            COALESCE(SUM(CASE
                WHEN status = 'Pending Verification' THEN 1 ELSE 0 END), 0) AS pending_count,
            COALESCE(SUM(CASE
                WHEN status = 'Paid'
                    AND payment_method IN ('GCash', 'PayMaya', 'Landbank')
                    AND reviewed_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')
                    AND reviewed_at < DATE_FORMAT(CURDATE() + INTERVAL 1 MONTH, '%Y-%m-01')
                THEN amount ELSE 0 END), 0) AS online_month,
            COALESCE(SUM(CASE
                WHEN status = 'Paid'
                    AND payment_method = 'Over-the-counter/Personal Cash'
                    AND reviewed_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')
                    AND reviewed_at < DATE_FORMAT(CURDATE() + INTERVAL 1 MONTH, '%Y-%m-01')
                THEN amount ELSE 0 END), 0) AS cash_month
         FROM payment_transactions"
    );
    $verified_payment_metrics = $payment_summary_result->fetch_assoc();
    $payment_transactions_query = $conn->query(
        'SELECT p.id, p.request_id, p.resident_id, p.resident_name, p.amount,
                p.payment_method, p.payment_reference, p.status, p.submitted_at,
                p.reviewed_at, p.reviewed_by, p.rejection_reason,
                r.document_type, r.copies
         FROM payment_transactions p
         INNER JOIN document_requests r ON r.id = p.request_id
         ORDER BY p.submitted_at DESC, p.id DESC
         LIMIT 200'
    );
    $payment_records_available = true;
} catch (Throwable $error) {
    error_log('Unable to load payment management records: ' . $error->getMessage());
}

$logs = safeQuery($conn, "SELECT resident_id, user_name, purok, role, login_time FROM login_logs ORDER BY login_time DESC LIMIT 10");
$residents_list = safeQuery(
    $conn,
    "SELECT id, full_name, resident_id, purok, profile_full_name, date_of_birth, civil_status,
            mobile_number, email, profile_purok, years_residency, voter_status
     FROM users WHERE role = 'resident' ORDER BY full_name ASC"
);
$requests_query = safeQuery($conn, "SELECT id, resident_name, resident_id, document_type, request_date, claim_date, fee, status FROM document_requests ORDER BY id DESC");
$processing_requests_query = safeQuery(
    $conn,
    "SELECT id, resident_name, resident_id, purok, document_type, copies, purpose,
            request_date, claim_date, fee, status
     FROM document_requests
     ORDER BY request_date DESC, id DESC"
);
$appointments_query = safeQuery(
    $conn,
    "SELECT a.id, a.appointment_ref, a.office, a.purpose, a.appointment_date,
            a.appointment_time, a.status, u.full_name, u.resident_id
     FROM appointments a
     INNER JOIN users u ON u.id = a.resident_user_id
     ORDER BY a.appointment_date DESC, a.appointment_time DESC, a.id DESC
     LIMIT 100"
);
try {
    $appointment_counts = $conn->query(
        "SELECT
            SUM(appointment_date = CURDATE() AND status IN ('Pending Review', 'Confirmed')) AS booked_today,
            SUM(appointment_date >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
                AND appointment_date <= CURDATE() AND status = 'No-show') AS no_shows_week
         FROM appointments"
    )->fetch_assoc();
    $slot_settings = $conn->query(
        'SELECT slots_per_hour FROM appointment_settings WHERE id = 1'
    )->fetch_assoc();
    if ($slot_settings) {
        $appointments_booked_today = (int) ($appointment_counts['booked_today'] ?? 0);
        $appointments_no_shows_week = (int) ($appointment_counts['no_shows_week'] ?? 0);
        $appointment_slots_per_hour = (int) $slot_settings['slots_per_hour'];
        $appointment_metrics_available = true;
    }
} catch (Throwable $error) {
    error_log('Unable to calculate admin appointment metrics: ' . $error->getMessage());
}
$appointment_notice = $_SESSION['appointment_management_notice'] ?? '';
unset($_SESSION['appointment_management_notice']);
$request_statuses = safeQuery($conn, "SELECT status, COUNT(*) AS total FROM document_requests GROUP BY status");
if ($request_statuses) {
    while ($status_row = $request_statuses->fetch_assoc()) {
        $request_status_counts[$status_row['status']] = (int) $status_row['total'];
    }
}
$workload_query = safeQuery(
    $conn,
    "SELECT document_type,
            COUNT(*) AS requests,
            COUNT(DISTINCT resident_id) AS requested_residents,
            SUM(CASE WHEN status = 'Released' THEN 1 ELSE 0 END) AS claimed_requests,
            COUNT(DISTINCT CASE WHEN status = 'Released' THEN resident_id END) AS claimed_residents
     FROM document_requests
     GROUP BY document_type
     ORDER BY document_type ASC"
);
if ($workload_query) {
    while ($workload_row = $workload_query->fetch_assoc()) {
        $document_type = (string) $workload_row['document_type'];
        $document_workload[$document_type] = [
            'requested_residents' => (int) $workload_row['requested_residents'],
            'requests' => (int) $workload_row['requests'],
            'claimed_residents' => (int) $workload_row['claimed_residents'],
            'claimed_requests' => (int) $workload_row['claimed_requests'],
        ];
    }
}
$request_notice = $_SESSION['request_management_notice'] ?? '';
unset($_SESSION['request_management_notice']);
$resident_management_notice = $_SESSION['resident_management_notice'] ?? '';
$resident_management_notice_is_error = $_SESSION['resident_management_notice_is_error'] ?? false;
unset($_SESSION['resident_management_notice'], $_SESSION['resident_management_notice_is_error']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Barangay Dashboard - E-Serbisyo Baybay</title>
    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        body {
            background-color: #f0f9ff;
            display: flex;
            min-height: 100vh;
            color: #1a202c;
            transition: background 0.3s, color 0.3s;
        }
        body.dark-mode {
            background-color: #1a202c;
            color: #f7fafc;
        }

        /* --- SIDEBAR --- */
        .sidebar {
            width: 250px;
            background-color: #dcfce7;
            border-right: 1px solid #bbf7d0;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            padding: 20px 0;
            flex-shrink: 0;
        }
        body.dark-mode .sidebar {
            background-color: #102a43;
            border-color: #1e3a5f;
        }
        .sidebar-brand {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 0 20px 18px 20px;
            border-bottom: 1px solid #bbf7d0;
        }
        body.dark-mode .sidebar-brand,
        body.dark-mode .sidebar-footer { border-color: #1e3a5f; }
        .brand-logo {
            width: 42px;
            height: 42px;
            flex: 0 0 42px;
            border-radius: 50%;
            background: #ffffff;
            border: 1px solid #7dd3fc;
            object-fit: contain;
        }
        .brand-text h3 {
            font-size: 14px;
            font-weight: 800;
            color: #1a202c;
        }
        body.dark-mode .brand-text h3 { color: #fff; }
        .brand-text span {
            font-size: 10px;
            color: #4a5568;
            display: block;
        }
        body.dark-mode .brand-text span { color: #cbd5e0; }

        .nav-menu {
            list-style: none;
            padding: 15px 12px;
            display: flex;
            flex-direction: column;
            gap: 6px;
        }
        .nav-item {
            padding: 10px 14px;
            border-radius: 10px;
            font-size: 13.5px;
            font-weight: 700;
            color: #1a202c;
            cursor: pointer;
            transition: background 0.2s;
        }
        body.dark-mode .nav-item { color: #edf2f7; }
        .nav-item:hover, .nav-item.active {
            background-color: #bae6fd;
            color: #0c4a6e;
        }
        body.dark-mode .nav-item:hover,
        body.dark-mode .nav-item.active { color: #0c4a6e; }

        .sidebar-footer {
            padding: 15px 20px 5px 20px;
            border-top: 1px solid #bbf7d0;
            display: flex;
            flex-direction: column;
            gap: 12px;
        }
        .footer-action {
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 14px;
            font-weight: 700;
            color: #1a202c;
            text-decoration: none;
            cursor: pointer;
            padding: 6px 8px;
            border-radius: 8px;
        }
        body.dark-mode .footer-action { color: #edf2f7; }
        .footer-action:hover {
            background-color: #bae6fd;
            color: #0c4a6e;
        }
        body.dark-mode .footer-action:hover { color: #0c4a6e; }

        /* --- MAIN AREA --- */
        .main-wrapper {
            flex: 1;
            display: flex;
            flex-direction: column;
        }
        .topbar {
            background-color: #ffffff;
            border-bottom: 1px solid #e2e8f0;
            padding: 14px 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        body.dark-mode .topbar {
            background-color: #2d3748;
            border-color: #4a5568;
        }
        .topbar-left small {
            font-family: 'Georgia', serif;
            font-size: 13px;
            color: #4a5568;
        }
        body.dark-mode .topbar-left small { color: #cbd5e0; }
        .topbar-left h2 {
            font-size: 18px;
            font-weight: 800;
        }
        .topbar-right {
            display: flex;
            align-items: center;
            gap: 14px;
            text-align: right;
        }
        .backup-btn {
            background-color: #0369a1;
            border: 1px solid #075985;
            padding: 10px 16px;
            border-radius: 24px;
            font-size: 13px;
            font-weight: 800;
            color: #ffffff;
            text-decoration: none;
            white-space: nowrap;
        }
        .backup-btn:hover { background-color: #075985; }
        .admin-info h4 {
            font-size: 15px;
            font-weight: 800;
        }
        .admin-info span {
            font-family: 'Georgia', serif;
            font-size: 12px;
            color: #4a5568;
        }
        body.dark-mode .admin-info span { color: #cbd5e0; }
        .avatar-circle {
            width: 46px;
            height: 46px;
            border-radius: 50%;
            background-color: #d1d5db;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 20px;
            font-weight: bold;
            color: #374151;
        }

        /* --- VIEWS CONTAINER --- */
        .dashboard-content {
            padding: 28px 32px;
        }
        .view-section {
            display: none;
        }
        .view-section.active-view {
            display: block;
        }

        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 24px;
        }
        .page-header h1 {
            font-size: 30px;
            font-weight: 900;
            letter-spacing: -0.5px;
        }
        .queue-btn {
            background-color: #0369a1;
            border: 1px solid #075985;
            padding: 11px 22px;
            border-radius: 24px;
            font-size: 14px;
            font-weight: 800;
            color: #ffffff;
            cursor: pointer;
            box-shadow: 0 2px 5px rgba(0,0,0,0.04);
        }
        .queue-btn:hover { background-color: #075985; }

        /* Stat Cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 18px;
            margin-bottom: 24px;
        }
        .stat-card {
            background: #ffffff;
            border: 1px solid #d1d5db;
            border-radius: 22px;
            padding: 18px 20px;
            min-height: 115px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            box-shadow: 0 2px 6px rgba(0,0,0,0.02);
        }
        body.dark-mode .stat-card {
            background: #2d3748;
            border-color: #4a5568;
        }
        .stat-title {
            font-family: 'Georgia', serif;
            font-size: 12px;
            color: #718096;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .stat-value {
            font-size: 28px;
            font-weight: 900;
            margin-top: 8px;
        }
        .stat-sub {
            font-size: 11px;
            color: #718096;
        }

        .document-chart-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 18px;
            margin-bottom: 24px;
        }
        .document-chart-card {
            min-width: 0;
            padding: 20px;
            border: 1px solid rgba(20, 184, 166, 0.24);
            border-radius: 20px;
            background: linear-gradient(135deg, rgba(255, 255, 255, 0.94), rgba(236, 253, 245, 0.82));
            box-shadow: 0 14px 32px rgba(15, 118, 110, 0.09);
            backdrop-filter: blur(14px);
        }
        body.dark-mode .document-chart-card {
            border-color: rgba(45, 212, 191, 0.3);
            background: linear-gradient(135deg, rgba(45, 55, 72, 0.96), rgba(26, 54, 60, 0.9));
        }
        .document-chart-heading {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 6px;
        }
        .document-chart-heading h3 {
            font-size: 16px;
            font-weight: 850;
        }
        .document-chart-heading p {
            margin-top: 5px;
            color: #64748b;
            font-size: 12px;
        }
        body.dark-mode .document-chart-heading p { color: #cbd5e0; }
        .document-chart-controls {
            display: flex;
            align-items: flex-end;
            gap: 8px;
            flex-wrap: wrap;
        }
        .document-chart-controls label {
            display: flex;
            flex-direction: column;
            gap: 4px;
            color: #64748b;
            font-size: 10px;
            font-weight: 700;
        }
        body.dark-mode .document-chart-controls label { color: #cbd5e0; }
        .document-chart-filter,
        .document-chart-date {
            flex: 0 0 auto;
            padding: 8px 10px;
            border: 1px solid #a7f3d0;
            border-radius: 10px;
            background: rgba(255, 255, 255, 0.8);
            color: #14532d;
            font: inherit;
            font-size: 12px;
            font-weight: 700;
        }
        body.dark-mode .document-chart-filter,
        body.dark-mode .document-chart-date {
            border-color: #2dd4bf;
            background: #1a202c;
            color: #ccfbf1;
        }
        .document-chart-summary {
            margin: 14px 0 4px;
            color: #047857;
            font-size: 12px;
            font-weight: 800;
        }
        body.dark-mode .document-chart-summary { color: #6ee7b7; }
        .document-chart-canvas { position: relative; height: 260px; }
        .document-chart-message {
            min-height: 18px;
            margin-top: 8px;
            color: #b91c1c;
            font-size: 12px;
        }
        @media (max-width: 900px) {
            .document-chart-grid { grid-template-columns: 1fr; }
        }

        /* Bottom 3 Panels */
        .bottom-grid {
            display: grid;
            grid-template-columns: 1.5fr 1fr 1fr;
            gap: 18px;
        }
        .panel-card {
            background: #ffffff;
            border: 1px solid #d1d5db;
            border-radius: 16px;
            overflow: hidden;
            box-shadow: 0 2px 6px rgba(0,0,0,0.02);
        }
        body.dark-mode .panel-card {
            background: #2d3748;
            border-color: #4a5568;
        }
        .panel-header {
            padding: 14px 18px;
            border-bottom: 1px solid #e2e8f0;
        }
        .panel-header h3 {
            font-size: 14.5px;
            font-weight: 800;
        }
        .panel-header small {
            font-family: 'Georgia', serif;
            font-size: 11px;
            color: #718096;
        }
        .request-filter-row {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            flex-wrap: wrap;
            gap: 10px;
            padding: 10px 18px;
            border-bottom: 1px solid #e2e8f0;
        }
        .request-filter-row label {
            color: #4a5568;
            font-size: 12px;
            font-weight: 700;
        }
        .request-filter-row select {
            border: 1px solid #cbd5e0;
            border-radius: 8px;
            padding: 8px 10px;
            background: #fff;
            color: #1a202c;
            font-size: 13px;
        }
        body.dark-mode .request-filter-row {
            border-color: #4a5568;
        }
        body.dark-mode .request-filter-row label {
            color: #edf2f7;
        }
        body.dark-mode .request-filter-row select {
            border-color: #4a5568;
            background: #2d3748;
            color: #edf2f7;
        }

        /* Tables */
        table {
            width: 100%;
            border-collapse: collapse;
        }
        th {
            background-color: #e5e7eb;
            color: #4a5568;
            font-family: 'Georgia', serif;
            font-size: 11px;
            font-weight: normal;
            text-align: left;
            padding: 8px 14px;
        }
        body.dark-mode th {
            background-color: #4a5568;
            color: #edf2f7;
        }
        td {
            padding: 10px 14px;
            border-bottom: 1px solid #edf2f7;
            font-size: 12.5px;
        }
        body.dark-mode td { border-color: #4a5568; }
        .status-pill {
            background: #e0f2fe;
            color: #075985;
            padding: 3px 9px;
            border-radius: 12px;
            font-size: 11px;
            font-weight: 700;
        }

        /* Workload List */
        .workload-item {
            padding: 18px 18px;
            border-bottom: 1px solid #e2e8f0;
            font-size: 13.5px;
            font-weight: 700;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        body.dark-mode .workload-item { border-color: #4a5568; }
        .workload-item:last-child { border-bottom: none; }
        .workload-counts {
            display: flex;
            flex-direction: column;
            gap: 4px;
            color: #718096;
            font-size: 11px;
            font-weight: 600;
            text-align: right;
        }
        @media (max-width: 700px) {
            .workload-item {
                align-items: flex-start;
                flex-direction: column;
                gap: 8px;
            }
            .workload-counts { text-align: left; }
        }

        /* Quick Actions */
        .quick-actions-body {
            padding: 18px;
            display: flex;
            flex-direction: column;
            gap: 14px;
        }
        .brand-action-btn {
            background-color: #0369a1;
            border: 1px solid #075985;
            padding: 12px 16px;
            border-radius: 6px;
            font-size: 13px;
            font-weight: 800;
            color: #ffffff;
            cursor: pointer;
            text-align: center;
            transition: background 0.2s;
        }
        .brand-action-btn:hover { background-color: #075985; }

        .search-box {
            background: #e5e7eb;
            border: none;
            padding: 8px 14px;
            border-radius: 16px;
            font-size: 12px;
            outline: none;
            width: 220px;
        }
        body.dark-mode .search-box { background: #4a5568; color: #fff; }
        .resident-name-button {
            padding: 0;
            border: 0;
            background: none;
            color: #0369a1;
            font-weight: 800;
            text-align: left;
            text-decoration: underline;
            cursor: pointer;
        }
        .resident-details-backdrop[hidden] { display: none; }
        .resident-details-backdrop {
            position: fixed;
            inset: 0;
            z-index: 1000;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            background: rgba(15, 23, 42, .6);
        }
        .resident-details-card {
            width: min(760px, 100%);
            max-height: 90vh;
            overflow-y: auto;
            padding: 24px;
            border-radius: 18px;
            background: #fff;
            color: #1a202c;
        }
        body.dark-mode .resident-details-card { background: #2d3748; color: #edf2f7; }
        .resident-details-heading {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 20px;
        }
        .resident-details-heading h2 { font-size: 20px; font-weight: 800; }
        .resident-details-close {
            border: 0;
            background: transparent;
            color: inherit;
            font-size: 28px;
            cursor: pointer;
        }
        .resident-detail-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 12px;
        }
        .resident-detail-item {
            padding: 12px;
            border-radius: 10px;
            background: #f3f4f6;
            overflow-wrap: anywhere;
        }
        body.dark-mode .resident-detail-item { background: #1a202c; }
        .resident-detail-label {
            display: block;
            margin-bottom: 4px;
            color: #718096;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
        }
        .resident-household-list { margin: 8px 0 0; padding-left: 20px; line-height: 1.8; }
        .resident-details-message { margin-bottom: 12px; color: #b91c1c; font-weight: 700; }

        /* Document Processing Styles */
        .doc-proc-card {
            background: #e2e8f0;
            border-radius: 30px;
            padding: 18px 25px;
            margin-bottom: 16px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: 0 2px 6px rgba(0,0,0,0.03);
        }
        @media (max-width: 760px) {
            .doc-proc-card { align-items: flex-start; flex-direction: column; gap: 14px; }
            .doc-proc-actions { flex-wrap: wrap; }
        }
        body.dark-mode .doc-proc-card { background: #4a5568; }
        .doc-proc-info h3 { font-size: 16px; font-weight: 800; margin-bottom: 4px; }
        .doc-proc-info p { font-size: 13.5px; color: #4a5568; font-family: 'Georgia', serif; }
        body.dark-mode .doc-proc-info p { color: #cbd5e0; }
        .doc-proc-actions { display: flex; gap: 10px; align-items: center; }
        .pill-tag {
            padding: 6px 14px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
        }
        .pill-ready { background: #dcfce7; color: #166534; }
        .pill-processing { background: #dbeafe; color: #1e40af; }
        .pill-review { background: #fed7aa; color: #7c2d12; }
        .action-pill-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: #e0f2fe;
            border: none;
            padding: 6px 16px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
            cursor: pointer;
            color: #1a202c;
            text-decoration: none;
        }
        .action-pill-btn:hover { background: #bae6fd; }
        .request-action-form {
            display: flex;
            align-items: center;
            gap: 6px;
            min-width: 190px;
        }
        .request-actions {
            display: flex;
            align-items: center;
            gap: 6px;
            flex-wrap: wrap;
        }
        .print-request-btn { flex: 0 0 auto; }
        .request-action-form select {
            max-width: 120px;
            padding: 6px 8px;
            border: 1px solid #cbd5e0;
            border-radius: 12px;
            background: #fff;
            font-size: 11px;
        }
        .request-notice {
            margin-top: 16px;
            padding: 12px 16px;
            border-radius: 10px;
            background: #d1fae5;
            color: #065f46;
            font-weight: 700;
        }
        .request-notice.error {
            background: #fee2e2;
            color: #991b1b;
        }
        .resident-form-card { margin: 0 0 20px; padding: 20px; }
        .resident-form-card[hidden] { display: none; }
        .resident-form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
            gap: 14px;
            margin-top: 16px;
        }
        .resident-form-field { display: flex; flex-direction: column; gap: 6px; }
        .resident-form-field label { font-size: 12px; font-weight: 700; }
        .resident-form-field input,
        .resident-form-field select {
            width: 100%;
            padding: 10px 12px;
            border: 1px solid #cbd5e0;
            border-radius: 9px;
            background: #fff;
            color: #1a202c;
            font: inherit;
        }
        body.dark-mode .resident-form-field input,
        body.dark-mode .resident-form-field select {
            background: #1a202c;
            border-color: #4a5568;
            color: #edf2f7;
        }
        .resident-form-help { margin-top: 12px; color: #718096; font-size: 12px; }
        .resident-form-actions { display: flex; gap: 10px; margin-top: 18px; }
        .resident-form-actions button { min-width: 130px; }

        /* Payment Management Styles */
        .payment-stats-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 18px;
            margin-bottom: 24px;
        }
        .payment-stat-card {
            background: #e2e8f0;
            border-radius: 20px;
            padding: 20px;
            min-height: 120px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            box-shadow: 0 2px 5px rgba(0,0,0,0.03);
        }
        body.dark-mode .payment-stat-card { background: #4a5568; }
        .payment-stat-title { font-size: 13.5px; font-weight: 800; color: #1a202c; }
        body.dark-mode .payment-stat-title { color: #fff; }
        .payment-stat-value { font-size: 26px; font-weight: 900; }
        .payment-stat-sub { font-size: 12px; color: #4a5568; font-family: 'Georgia', serif; }
        body.dark-mode .payment-stat-sub { color: #cbd5e0; }

        .payment-panel {
            background: #e0f2fe;
            border-radius: 24px;
            padding: 24px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.04);
        }
        body.dark-mode .payment-panel { background: #17304a; }
        .payment-panel h3 { font-size: 18px; font-weight: 800; margin-bottom: 18px; }
        .payment-table-wrap { overflow-x: auto; border-radius: 12px; }
        .payment-table { width: 100%; min-width: 1120px; border-collapse: collapse; background: #fff; color: #1f2937; font-size: 12px; }
        .payment-table th, .payment-table td { padding: 11px 10px; border-bottom: 1px solid #e2e8f0; text-align: left; vertical-align: top; }
        .payment-table th { background: #f1f5f9; color: #475569; font-size: 10px; letter-spacing: .4px; text-transform: uppercase; }
        body.dark-mode .payment-table { background: #1e293b; color: #edf2f7; }
        body.dark-mode .payment-table th { background: #334155; color: #e2e8f0; }
        body.dark-mode .payment-table td { border-color: #475569; }
        .payment-subtext { display: block; margin-top: 4px; color: #64748b; font-size: 10px; overflow-wrap: anywhere; }
        body.dark-mode .payment-subtext { color: #cbd5e1; }
        .payment-status-badge { display: inline-block; padding: 4px 8px; border-radius: 999px; font-size: 10px; font-weight: 800; white-space: nowrap; }
        .payment-status-pending { background: #fef3c7; color: #92400e; }
        .payment-status-paid { background: #dcfce7; color: #166534; }
        .payment-status-rejected { background: #fee2e2; color: #991b1b; }
        .payment-review-actions { display: flex; flex-direction: column; gap: 7px; min-width: 150px; }
        .payment-review-actions form { display: flex; flex-direction: column; gap: 5px; }
        .payment-review-actions input { min-width: 135px; padding: 6px; border: 1px solid #cbd5e1; border-radius: 5px; font-size: 11px; }
        .payment-review-button, .payment-receipt-link { display: inline-block; padding: 6px 9px; border: 0; border-radius: 5px; background: #0369a1; color: #fff; font-size: 11px; font-weight: 700; text-align: center; text-decoration: none; cursor: pointer; }
        .payment-reject-button { background: #b91c1c; }
        .payment-receipt-link:hover, .payment-review-button:hover { background: #075985; }

        /* Appointment Management Styles */
        .appt-stats-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 18px;
            margin-bottom: 24px;
        }
        .appt-stat-card {
            background: #e2e8f0;
            border-radius: 20px;
            padding: 22px;
            min-height: 120px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            box-shadow: 0 2px 5px rgba(0,0,0,0.03);
        }
        body.dark-mode .appt-stat-card { background: #4a5568; }
        .appt-stat-title { font-size: 14px; font-weight: 800; color: #1a202c; margin-bottom: 8px; }
        body.dark-mode .appt-stat-title { color: #fff; }
        .appt-stat-value { font-size: 28px; font-weight: 900; }

        .appt-bottom-grid {
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 20px;
        }
        .appt-confirm-panel {
            background: #dcfce7;
            border-radius: 24px;
            padding: 24px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.04);
        }
        body.dark-mode .appt-confirm-panel { background: #123b4a; }
        .appt-confirm-panel h3 { font-size: 18px; font-weight: 800; margin-bottom: 18px; }

        .appt-slots-card {
            background: #e2e8f0;
            border-radius: 24px;
            padding: 24px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.03);
            display: flex;
            flex-direction: column;
            justify-content: center;
        }
        body.dark-mode .appt-slots-card { background: #4a5568; }
        .appt-slots-title { font-size: 14px; font-weight: 800; color: #1a202c; margin-bottom: 12px; }
        body.dark-mode .appt-slots-title { color: #fff; }
        .appt-slots-date { font-size: 24px; font-weight: 900; }

        /* Reports Styles */
        .reports-stats-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 20px;
            margin-bottom: 25px;
        }
        .report-stat-card {
            background: #e2e8f0;
            border-radius: 35px;
            padding: 25px 30px;
            min-height: 130px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            box-shadow: 0 2px 6px rgba(0,0,0,0.03);
        }
        body.dark-mode .report-stat-card { background: #4a5568; }
        .report-stat-title { font-size: 15px; font-weight: 800; color: #1a202c; line-height: 1.3; }
        body.dark-mode .report-stat-title { color: #fff; }
        .report-stat-value { font-size: 30px; font-weight: 900; margin-top: 6px; }

        .reports-bottom-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
        }
        .report-panel {
            background: #fef3c7;
            border-radius: 30px;
            padding: 25px;
            min-height: 250px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.04);
        }
        body.dark-mode .report-panel { background: #3a3418; }
        .report-panel h3 { font-size: 18px; font-weight: 800; margin-bottom: 18px; }
    </style>
</head>
<body>

    <!-- Left sidebar -->
    <aside class="sidebar">
        <div>
            <div class="sidebar-brand">
            <img class="brand-logo" src="../assets/img/barangay-baybay-seal.png" alt="E-Serbisyo Baybay logo">
                <div class="brand-text">
                <h3>E - Serbisyo Baybay</h3>
                <span>E - Certificate Management System</span>
                </div>
            </div>

            <ul class="nav-menu">
                <li class="nav-item active" onclick="switchView('dashboard', this)">Dashboard</li>
                <li class="nav-item" onclick="switchView('residentManagement', this)">Resident Management</li>
                <li class="nav-item" onclick="switchView('requestManagement', this)">Request Management</li>
                <li class="nav-item" onclick="switchView('documentProcessing', this)">Document Processing</li>
                <li class="nav-item" onclick="switchView('paymentManagement', this)">Payment Management</li>
                <li class="nav-item" onclick="switchView('appointmentManagement', this)">Appointment Management</li>
                <li class="nav-item" onclick="window.location.href='manage_households.php'">Manage Households</li>
                <li class="nav-item" onclick="window.location.href='document_templates.php'">Document Templates</li>
                <li class="nav-item" onclick="window.location.href='reports.php'">Reports</li>
            </ul>
        </div>

        <div class="sidebar-footer">
            <div class="footer-action" onclick="document.body.classList.toggle('dark-mode')">
                <span>🌓</span> Appearance
            </div>
            <a href="../public/logout.php" class="footer-action">
                <span>🚪</span> Sign out
            </a>
        </div>
    </aside>

    <!-- Main Right Content -->
    <div class="main-wrapper">
        <!-- Top Header -->
        <header class="topbar">
            <div class="topbar-left">
                <small>Barangay Baybay</small>
                <h2>Barangay Admin Portal</h2>
            </div>
            <div class="topbar-right">
                <a class="backup-btn" href="create_admin.php">Create Admin Account</a>
                <a class="backup-btn" href="backup.php" title="Downloads a database-only SQL backup.">Download Database Backup</a>
                <a class="backup-btn" href="restore_database.php">Restore Database</a>
                <div class="admin-info">
                    <h4><?php echo htmlspecialchars($_SESSION['full_name']); ?></h4>
                    <span><?php echo htmlspecialchars($_SESSION['purok']); ?> - Baybay</span>
                </div>
                <div class="avatar-circle">👤</div>
            </div>
        </header>

        <!-- Dynamic Content Views -->
        <main class="dashboard-content">

            <!-- ================= VIEW 1: DASHBOARD ================= -->
            <div id="dashboard" class="view-section active-view">
                <div class="page-header">
                    <h1>Barangay Dashboard</h1>
                    <button class="queue-btn" onclick="switchView('requestManagement', document.querySelectorAll('.nav-item')[2])">Open request Queue</button>
                </div>

                <div class="stats-grid">
                    <div class="stat-card">
                        <div class="stat-title">PENDING REQUESTS</div>
                        <div class="stat-value"><?php echo $pending_requests; ?></div>
                        <div class="stat-sub">Awaiting action</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-title">FOR RELEASE TODAY</div>
                        <div class="stat-value">0</div>
                        <div class="stat-sub">Ready for pickup</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-title">RELEASED FEES TODAY</div>
                        <div class="stat-value">₱<?php echo number_format($collection_today, 2); ?></div>
                        <div class="stat-sub">Provisional proxy; payment not verified</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-title">REGISTERED RESIDENTS</div>
                        <div class="stat-value"><?php echo $total_residents; ?></div>
                        <div class="stat-sub">Connected in database</div>
                    </div>
                </div>

                <section class="document-chart-grid" aria-label="Document statistics">
                    <article class="document-chart-card">
                        <div class="document-chart-heading">
                            <div>
                                <h3>Document Collection Statistics</h3>
                                <p>Requests compared with documents marked Released (claimed).</p>
                            </div>
                            <div class="document-chart-controls">
                                <label for="collection-chart-period">
                                    Period
                                    <select class="document-chart-filter" id="collection-chart-period">
                                        <option value="weekly">Weekly</option>
                                        <option value="monthly">Monthly</option>
                                        <option value="yearly">Yearly</option>
                                    </select>
                                </label>
                                <label for="collection-chart-date">
                                    Date in period
                                    <input class="document-chart-date" id="collection-chart-date" type="date" value="<?php echo date('Y-m-d'); ?>" required>
                                </label>
                            </div>
                        </div>
                        <div class="document-chart-canvas">
                            <canvas id="collection-chart" role="img" aria-label="Line chart of requested and collected documents"></canvas>
                        </div>
                        <p class="document-chart-message" id="collection-chart-message" role="status" aria-live="polite"></p>
                    </article>

                    <article class="document-chart-card">
                        <div class="document-chart-heading">
                            <div>
                                <h3>Released Documents Statistics</h3>
                                <p>Documents released per day or month, based on release records.</p>
                            </div>
                            <div class="document-chart-controls">
                                <label for="release-chart-period">
                                    Period
                                    <select class="document-chart-filter" id="release-chart-period">
                                        <option value="weekly">Weekly</option>
                                        <option value="monthly">Monthly</option>
                                        <option value="yearly">Yearly</option>
                                    </select>
                                </label>
                                <label for="release-chart-date">
                                    Date in period
                                    <input class="document-chart-date" id="release-chart-date" type="date" value="<?php echo date('Y-m-d'); ?>" required>
                                </label>
                            </div>
                        </div>
                        <p class="document-chart-summary" id="released-today-summary">Released today: loading…</p>
                        <div class="document-chart-canvas">
                            <canvas id="release-chart" role="img" aria-label="Line chart of released documents"></canvas>
                        </div>
                        <p class="document-chart-message" id="release-chart-message" role="status" aria-live="polite"></p>
                    </article>
                </section>

                <div class="bottom-grid">
                    <div class="panel-card">
                        <div class="panel-header">
                            <h3>Incoming Request & Resident Logins</h3>
                            <small>Latest submissions & sign-ins to your barangay</small>
                        </div>
                        <table>
                            <thead>
                                <tr>
                                    <th>Ref / ID</th>
                                    <th>Resident</th>
                                    <th>Purok</th>
                                    <th>Time</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($logs && $logs->num_rows > 0): ?>
                                    <?php while($row = $logs->fetch_assoc()): ?>
                                    <tr>
                                        <td><b><?php echo htmlspecialchars($row['resident_id']); ?></b></td>
                                        <td><?php echo htmlspecialchars($row['user_name']); ?></td>
                                        <td><?php echo htmlspecialchars($row['purok']); ?></td>
                                        <td><?php echo date("h:i A", strtotime($row['login_time'])); ?></td>
                                        <td><span class="status-pill"><?php echo strtoupper($row['role']); ?></span></td>
                                    </tr>
                                    <?php endwhile; ?>
                                <?php else: ?>
                                    <tr><td colspan="5" style="text-align:center; color:#718096; padding:20px;">Wala pang residenteng nag-sign in.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="panel-card">
                        <div class="panel-header">
                            <h3>Workload by Document</h3>
                            <small>Resident and request totals; Released requests count as claimed.</small>
                        </div>
                        <?php foreach ($document_workload as $document_type => $workload): ?>
                            <div class="workload-item">
                                <span><?php echo htmlspecialchars($document_type); ?></span>
                                <span class="workload-counts">
                                    <span>Requested: <?php echo $workload['requested_residents']; ?> residents (<?php echo $workload['requests']; ?> requests)</span>
                                    <span>Claimed: <?php echo $workload['claimed_residents']; ?> residents (<?php echo $workload['claimed_requests']; ?> requests)</span>
                                </span>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="panel-card">
                        <div class="panel-header"><h3>Quick Actions</h3></div>
                        <div class="quick-actions-body">
                            <button class="brand-action-btn" type="button" onclick="openResidentRecordForm()">Add resident record</button>
                            <a class="brand-action-btn" href="print_pending_documents.php" target="_blank" rel="noopener">Print pending documents</a>
                            <a class="brand-action-btn" href="monthly-summary.php" target="_blank" rel="noopener">Generate monthly report</a>
                            <a class="brand-action-btn" href="daily_collections.php">View Daily Collections</a>
                            <a class="brand-action-btn" href="document_fees.php">Manage Document Fees</a>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ================= VIEW 2: RESIDENT MANAGEMENT ================= -->
            <div id="residentManagement" class="view-section">
                <div class="page-header">
                    <h1>Resident Management</h1>
                    <button class="queue-btn" type="button" onclick="openResidentRecordForm()">Add Resident</button>
                </div>

                <?php if ($resident_management_notice !== ''): ?>
                    <p class="request-notice<?php echo $resident_management_notice_is_error ? ' error' : ''; ?>" role="status"><?php echo htmlspecialchars($resident_management_notice); ?></p>
                <?php endif; ?>

                <div id="add-resident-form-card" class="panel-card resident-form-card" hidden>
                    <div class="panel-header">
                        <h3>Add Resident Record</h3>
                        <small>For walk-in residents. A mobile number and email address are optional.</small>
                    </div>
                    <form method="post" action="admin_dashboard.php">
                        <input type="hidden" name="action" value="create_resident_record">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['admin_csrf_token']); ?>">
                        <div class="resident-form-grid">
                            <div class="resident-form-field">
                                <label for="new-resident-name">Full name *</label>
                                <input id="new-resident-name" name="full_name" type="text" maxlength="100" required>
                            </div>
                            <div class="resident-form-field">
                                <label for="new-resident-dob">Date of birth</label>
                                <input id="new-resident-dob" name="date_of_birth" type="date" max="<?php echo date('Y-m-d'); ?>">
                            </div>
                            <div class="resident-form-field">
                                <label for="new-resident-civil">Civil status</label>
                                <select id="new-resident-civil" name="civil_status">
                                    <option value="">Not provided</option>
                                    <option value="Single">Single</option>
                                    <option value="Married">Married</option>
                                    <option value="Widowed">Widowed</option>
                                    <option value="Separated">Separated</option>
                                </select>
                            </div>
                            <div class="resident-form-field">
                                <label for="new-resident-mobile">Mobile number</label>
                                <input id="new-resident-mobile" name="mobile_number" type="tel" maxlength="30">
                            </div>
                            <div class="resident-form-field">
                                <label for="new-resident-email">Email address</label>
                                <input id="new-resident-email" name="email" type="email" maxlength="254">
                            </div>
                            <div class="resident-form-field">
                                <label for="new-resident-purok">Purok *</label>
                                <select id="new-resident-purok" name="purok" required>
                                    <option value="">Select purok</option>
                                    <?php for ($purok_number = 1; $purok_number <= 6; $purok_number++): ?>
                                        <option value="Purok <?php echo $purok_number; ?>">Purok <?php echo $purok_number; ?></option>
                                    <?php endfor; ?>
                                </select>
                            </div>
                            <div class="resident-form-field">
                                <label for="new-resident-years">Years of residency</label>
                                <input id="new-resident-years" name="years_residency" type="number" min="0" max="150">
                            </div>
                            <div class="resident-form-field">
                                <label for="new-resident-voter">Voter status</label>
                                <select id="new-resident-voter" name="voter_status">
                                    <option value="">Not provided</option>
                                    <option value="Registered">Registered</option>
                                    <option value="Not registered">Not registered</option>
                                    <option value="Not sure">Not sure</option>
                                </select>
                            </div>
                            <div class="resident-form-field">
                                <label for="new-resident-password">Initial password *</label>
                                <input id="new-resident-password" name="password" type="password" minlength="8" maxlength="255" autocomplete="new-password" required>
                            </div>
                        </div>
                        <p class="resident-form-help">The system generates a Resident ID after saving. Give the initial password directly to the resident if they need online access.</p>
                        <div class="resident-form-actions">
                            <button class="queue-btn" type="submit">Save resident</button>
                            <button class="queue-btn" type="button" onclick="closeResidentRecordForm()">Cancel</button>
                        </div>
                    </form>
                </div>

                <div class="stats-grid">
                    <div class="stat-card">
                        <div class="stat-title">PENDING REQUESTS</div>
                        <div class="stat-value">3</div>
                        <div class="stat-sub">1 ready for claiming</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-title">FOR RELEASE TODAY</div>
                        <div class="stat-value">0</div>
                        <div class="stat-sub">Ready for pickup</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-title">COLLECTION TODAY</div>
                        <div class="stat-value">₱425</div>
                        <div class="stat-sub">Business permit</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-title">APPOINTMENTS</div>
                        <div class="stat-value">2</div>
                        <div class="stat-sub">Next: Aug 18</div>
                    </div>
                </div>

                <div class="panel-card" style="margin-top: 20px;">
                    <div class="panel-header" style="display: flex; justify-content: space-between; align-items: center;">
                        <h3>Resident Records</h3>
                        <input type="search" id="resident-search" class="search-box" placeholder="Search name, ID, email, mobile, or purok..." aria-label="Search resident records">
                    </div>
                    <div style="overflow-x: auto;">
                    <table>
                        <thead>
                            <tr>
                                <th>Name</th>
                                <th>Resident ID</th>
                                <th>Email</th>
                                <th>Mobile</th>
                                <th>Date of Birth</th>
                                <th>Civil Status</th>
                                <th>Purok</th>
                                <th>Years in Purok</th>
                                <th>Voter Status</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($residents_list && $residents_list->num_rows > 0): ?>
                                <?php while($res = $residents_list->fetch_assoc()): ?>
                                <?php
                                    $resident_display_name = trim((string) ($res['profile_full_name'] ?? '')) !== ''
                                        ? $res['profile_full_name']
                                        : $res['full_name'];
                                    $resident_display_purok = trim((string) ($res['profile_purok'] ?? '')) !== ''
                                        ? $res['profile_purok']
                                        : $res['purok'];
                                ?>
                                <tr class="resident-record-row">
                                    <td><button type="button" class="resident-name-button" onclick="showResidentDetails(<?php echo (int) $res['id']; ?>)"><?php echo htmlspecialchars($resident_display_name); ?></button></td>
                                    <td><?php echo htmlspecialchars($res['resident_id']); ?></td>
                                    <td><?php echo htmlspecialchars((string) ($res['email'] ?? '')) ?: '—'; ?></td>
                                    <td><?php echo htmlspecialchars((string) ($res['mobile_number'] ?? '')) ?: '—'; ?></td>
                                    <td><?php echo htmlspecialchars((string) ($res['date_of_birth'] ?? '')) ?: '—'; ?></td>
                                    <td><?php echo htmlspecialchars((string) ($res['civil_status'] ?? '')) ?: '—'; ?></td>
                                    <td><?php echo htmlspecialchars($resident_display_purok); ?></td>
                                    <td><?php echo $res['years_residency'] === null ? '—' : (int) $res['years_residency']; ?></td>
                                    <td><?php echo htmlspecialchars((string) ($res['voter_status'] ?? '')) ?: '—'; ?></td>
                                    <td><span class="status-pill" style="background:#34d399; color:#fff;">ACTIVE</span></td>
                                </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr><td colspan="10" style="text-align:center; padding:20px;">Wala pang nakarehistrong residente.</td></tr>
                            <?php endif; ?>
                            <tr id="resident-no-results" hidden><td colspan="10" style="text-align:center; padding:20px;">No residents match your search.</td></tr>
                        </tbody>
                    </table>
                    </div>
                </div>

                <div id="resident-details-modal" class="resident-details-backdrop" hidden role="dialog" aria-modal="true" aria-labelledby="resident-details-title">
                    <div class="resident-details-card">
                        <div class="resident-details-heading">
                            <h2 id="resident-details-title">Resident Details</h2>
                            <button type="button" class="resident-details-close" onclick="closeResidentDetails()" aria-label="Close resident details">×</button>
                        </div>
                        <p id="resident-details-message" class="resident-details-message" role="status"></p>
                        <div id="resident-details-content"></div>
                    </div>
                </div>
            </div>

            <!-- ================= VIEW 3: REQUEST MANAGEMENT ================= -->
            <div id="requestManagement" class="view-section">
                <div class="page-header">
                    <h1>Request Management</h1>
                </div>

                <div class="stats-grid">
                    <div class="stat-card">
                        <div class="stat-title">New</div>
                        <div class="stat-value"><?php echo $request_status_counts['New'] ?? 0; ?></div>
                        <div class="stat-sub">Incoming requests</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-title">In review</div>
                        <div class="stat-value"><?php echo $request_status_counts['In Review'] ?? 0; ?></div>
                        <div class="stat-sub">Being processed</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-title">For payment</div>
                        <div class="stat-value"><?php echo $request_status_counts['For Payment'] ?? 0; ?></div>
                        <div class="stat-sub">Waiting for fee</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-title">Rejected</div>
                        <div class="stat-value"><?php echo $request_status_counts['Rejected'] ?? 0; ?></div>
                        <div class="stat-sub">Declined requests</div>
                    </div>
                </div>

                <?php if ($request_notice !== ''): ?>
                    <p class="request-notice" role="status"><?php echo htmlspecialchars($request_notice); ?></p>
                <?php endif; ?>

                <div class="panel-card" style="margin-top: 20px;">
                    <div class="panel-header">
                        <h3>Queue</h3>
                        <small>Active document requests queue</small>
                    </div>
                    <div class="request-filter-row">
                        <label for="request-status-filter">Filter by status</label>
                        <select id="request-status-filter">
                            <option value="all">All requests</option>
                            <?php foreach (['New', 'In Review', 'For Payment', 'Processing', 'Ready', 'Released', 'Rejected'] as $filter_status): ?>
                                <option value="<?php echo htmlspecialchars($filter_status); ?>"><?php echo htmlspecialchars($filter_status); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <table id="request-queue-table">
                        <thead>
                            <tr>
                                <th>Ref</th>
                                <th>Resident</th>
                                <th>Document</th>
                                <th>Filed</th>
                                <th>Claim date</th>
                                <th>Fee</th>
                                <th>STATUS</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($requests_query && $requests_query->num_rows > 0): ?>
                                <?php while ($req = $requests_query->fetch_assoc()):
                                    $request_date = !empty($req['request_date']) ? date("Y-m-d", strtotime($req['request_date'])) : "N/A";
                                    $claim_date = !empty($req['claim_date']) ? date("Y-m-d", strtotime($req['claim_date'])) : "Not selected";
                                    $fee_amount = (float) preg_replace('/[^0-9.]/', '', (string) $req['fee']);
                                ?>
                            <tr data-request-status="<?php echo htmlspecialchars((string) $req['status'], ENT_QUOTES, 'UTF-8'); ?>">
                                <td><b>REQ-<?php echo $req['id']; ?></b></td>
                                <td>
                                    <strong><?php echo htmlspecialchars($req['resident_name']); ?></strong>
                                    <small style="display:block; color:#718096;"><?php echo htmlspecialchars($req['resident_id']); ?></small>
                                </td>
                                <td><?php echo htmlspecialchars($req['document_type']); ?></td>
                                <td><?php echo $request_date; ?></td>
                                <td><?php echo htmlspecialchars($claim_date); ?></td>
                                <td>₱<?php echo number_format($fee_amount, 2); ?></td>
                                <td><span class="status-pill"><?php echo strtoupper((string) $req['status']); ?></span></td>
                                <td>
                                    <div class="request-actions">
                                        <form method="post" action="admin_dashboard.php" class="request-action-form">
                                            <input type="hidden" name="action" value="update_request_status">
                                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['admin_csrf_token']); ?>">
                                            <input type="hidden" name="request_id" value="<?php echo (int) $req['id']; ?>">
                                            <select name="status" aria-label="Status for request REQ-<?php echo (int) $req['id']; ?>">
                                                <?php foreach (['New', 'In Review', 'For Payment', 'Processing', 'Ready', 'Released', 'Rejected'] as $status_option): ?>
                                                    <option value="<?php echo htmlspecialchars($status_option); ?>" <?php echo $req['status'] === $status_option ? 'selected' : ''; ?>>
                                                        <?php echo htmlspecialchars($status_option); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                            <button type="submit" class="action-pill-btn">Update</button>
                                        </form>
                                        <a
                                            class="action-pill-btn print-request-btn"
                                            href="print_pending_documents.php?request_id=<?php echo (int) $req['id']; ?>"
                                            target="_blank"
                                            rel="noopener"
                                        >Print</a>
                                    </div>
                                </td>
                            </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                            <tr>
                                <td colspan="8" style="text-align:center; padding:25px; color:#718096;">
                                    Wala pang isinumiteng request sa ngayon.
                                </td>
                            </tr>
                            <?php endif; ?>
                            <tr id="request-no-results" hidden>
                                <td colspan="8" style="text-align:center; padding:25px; color:#718096;">
                                    No requests match this status.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- ================= VIEW 4: DOCUMENT PROCESSING ================= -->
            <div id="documentProcessing" class="view-section">
                <div class="page-header">
                    <h1>Document Processing</h1>
                </div>
                <?php if ($request_notice !== ''): ?>
                    <p class="request-notice" role="status"><?php echo htmlspecialchars($request_notice); ?></p>
                <?php endif; ?>
                <?php if ($processing_requests_query && $processing_requests_query->num_rows > 0): ?>
                    <?php while ($processing_request = $processing_requests_query->fetch_assoc()): ?>
                        <?php
                            $processing_status = (string) $processing_request['status'];
                            $processing_status_class = match ($processing_status) {
                                'Ready' => 'pill-ready',
                                'Processing' => 'pill-processing',
                                'In Review' => 'pill-review',
                                default => '',
                            };
                        ?>
                        <article class="doc-proc-card">
                            <div class="doc-proc-info">
                                <h3><?php echo htmlspecialchars($processing_request['document_type']); ?></h3>
                                <p>
                                    REQ-<?php echo (int) $processing_request['id']; ?>
                                    · <?php echo htmlspecialchars($processing_request['resident_name']); ?>
                                    · <?php echo htmlspecialchars($processing_request['resident_id']); ?>
                                    · <?php echo htmlspecialchars($processing_request['purok']); ?>
                                </p>
                                <p>
                                    Requested <?php echo !empty($processing_request['request_date']) ? date('M j, Y', strtotime($processing_request['request_date'])) : 'date unavailable'; ?>
                                    · <?php echo (int) $processing_request['copies']; ?> cop(ies)
                                    <?php if (!empty($processing_request['claim_date'])): ?>
                                        · Claim date <?php echo htmlspecialchars(date('M j, Y', strtotime($processing_request['claim_date']))); ?>
                                    <?php endif; ?>
                                </p>
                            </div>
                            <div class="doc-proc-actions">
                                <span class="pill-tag <?php echo $processing_status_class; ?>"><?php echo htmlspecialchars($processing_status); ?></span>
                                <a class="action-pill-btn" href="print_pending_documents.php?request_id=<?php echo (int) $processing_request['id']; ?>" target="_blank" rel="noopener">Print</a>
                                <?php if ($processing_status !== 'Released'): ?>
                                    <form method="post" action="admin_dashboard.php" class="request-action-form">
                                        <input type="hidden" name="action" value="update_request_status">
                                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['admin_csrf_token']); ?>">
                                        <input type="hidden" name="request_id" value="<?php echo (int) $processing_request['id']; ?>">
                                        <input type="hidden" name="status" value="Released">
                                        <input type="hidden" name="return_view" value="documentProcessing">
                                        <button type="submit" class="action-pill-btn">Release</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </article>
                    <?php endwhile; ?>
                <?php elseif (!$processing_requests_query): ?>
                    <p class="request-notice error" role="alert">Document requests could not be loaded. Please refresh the page or contact the system administrator.</p>
                <?php else: ?>
                    <div class="panel-card" style="padding: 24px; text-align: center; color: #718096;">
                        No document requests have been submitted.
                    </div>
                <?php endif; ?>
            </div>

            <!-- ================= VIEW 5: PAYMENT MANAGEMENT ================= -->
            <div id="paymentManagement" class="view-section">
                <div class="page-header" style="margin-bottom: 12px;">
                    <h1>Payment Management</h1>
                </div>
                <p style="font-family: 'Georgia', serif; font-size: 13.5px; color: #4a5568; margin-bottom: 20px;">
                    GCash, PayMaya, and Landbank transfers appear here for verification. Confirm payments only after checking funds; in-person cash should be recorded after it is received.
                </p>

                <?php if ($payment_management_notice !== ''): ?>
                    <p class="request-notice" role="status"><?php echo htmlspecialchars($payment_management_notice, ENT_QUOTES, 'UTF-8'); ?></p>
                <?php endif; ?>

                <div class="payment-stats-grid">
                    <div class="payment-stat-card">
                        <div class="payment-stat-title">Verified today</div>
                        <div class="payment-stat-value"><?php echo $payment_records_available ? '₱' . number_format((float) $verified_payment_metrics['verified_today'], 2) : 'Unavailable'; ?></div>
                        <div class="payment-stat-sub">Confirmed payment transactions</div>
                    </div>
                    <div class="payment-stat-card">
                        <div class="payment-stat-title">Pending verification</div>
                        <div class="payment-stat-value"><?php echo $payment_records_available ? number_format((int) $verified_payment_metrics['pending_count']) : 'Unavailable'; ?></div>
                        <div class="payment-stat-sub">Transfer and cash claims awaiting admin review</div>
                    </div>
                    <div class="payment-stat-card">
                        <div class="payment-stat-title">Online verified this month</div>
                        <div class="payment-stat-value"><?php echo $payment_records_available ? '₱' . number_format((float) $verified_payment_metrics['online_month'], 2) : 'Unavailable'; ?></div>
                        <div class="payment-stat-sub">GCash, PayMaya, and Landbank</div>
                    </div>
                    <div class="payment-stat-card">
                        <div class="payment-stat-title">Cash verified this month</div>
                        <div class="payment-stat-value"><?php echo $payment_records_available ? '₱' . number_format((float) $verified_payment_metrics['cash_month'], 2) : 'Unavailable'; ?></div>
                        <div class="payment-stat-sub">Over-the-counter / personal cash</div>
                    </div>
                </div>

                <div class="payment-panel">
                    <h3>Payment transactions</h3>
                    <div class="payment-table-wrap">
                        <table class="payment-table">
                            <thead>
                                <tr>
                                    <th>Resident</th>
                                    <th>Payment</th>
                                    <th>Request</th>
                                    <th>Method / Reference</th>
                                    <th>Amount</th>
                                    <th>Submitted</th>
                                    <th>Status</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!$payment_records_available): ?>
                                    <tr><td colspan="8">Payment records are unavailable. Apply the payment transactions migration and refresh this page.</td></tr>
                                <?php elseif (!$payment_transactions_query || $payment_transactions_query->num_rows === 0): ?>
                                    <tr><td colspan="8" style="text-align:center; padding:35px;">No payment submissions have been recorded.</td></tr>
                                <?php else: ?>
                                    <?php while ($payment_transaction = $payment_transactions_query->fetch_assoc()): ?>
                                        <?php
                                            $payment_status = (string) $payment_transaction['status'];
                                            $payment_status_class = $payment_status === 'Paid'
                                                ? 'payment-status-paid'
                                                : ($payment_status === 'Rejected' ? 'payment-status-rejected' : 'payment-status-pending');
                                        ?>
                                        <tr>
                                            <td>
                                                <strong><?php echo htmlspecialchars($payment_transaction['resident_name'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                                <span class="payment-subtext"><?php echo htmlspecialchars($payment_transaction['resident_id'], ENT_QUOTES, 'UTF-8'); ?></span>
                                            </td>
                                            <td>PAY-<?php echo str_pad((string) $payment_transaction['id'], 6, '0', STR_PAD_LEFT); ?></td>
                                            <td>
                                                REQ-<?php echo (int) $payment_transaction['request_id']; ?>
                                                <span class="payment-subtext"><?php echo htmlspecialchars($payment_transaction['document_type'], ENT_QUOTES, 'UTF-8'); ?> · <?php echo (int) $payment_transaction['copies']; ?> cop(ies)</span>
                                            </td>
                                            <td>
                                                <?php echo htmlspecialchars($payment_transaction['payment_method'], ENT_QUOTES, 'UTF-8'); ?>
                                                <span class="payment-subtext"><?php echo htmlspecialchars($payment_transaction['payment_reference'] ?: 'No provider reference', ENT_QUOTES, 'UTF-8'); ?></span>
                                            </td>
                                            <td>₱<?php echo number_format((float) $payment_transaction['amount'], 2); ?></td>
                                            <td><?php echo htmlspecialchars(date('M j, Y g:i A', strtotime($payment_transaction['submitted_at'])), ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td>
                                                <span class="payment-status-badge <?php echo $payment_status_class; ?>"><?php echo htmlspecialchars($payment_status, ENT_QUOTES, 'UTF-8'); ?></span>
                                                <?php if ($payment_status === 'Rejected' && $payment_transaction['rejection_reason']): ?>
                                                    <span class="payment-subtext"><?php echo htmlspecialchars($payment_transaction['rejection_reason'], ENT_QUOTES, 'UTF-8'); ?></span>
                                                <?php elseif ($payment_status === 'Paid' && $payment_transaction['reviewed_by']): ?>
                                                    <span class="payment-subtext">Verified by <?php echo htmlspecialchars($payment_transaction['reviewed_by'], ENT_QUOTES, 'UTF-8'); ?></span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <div class="payment-review-actions">
                                                    <?php if ($payment_status === 'Pending Verification'): ?>
                                                        <form method="post" action="review_payment.php">
                                                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['admin_csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                                                            <input type="hidden" name="payment_id" value="<?php echo (int) $payment_transaction['id']; ?>">
                                                            <input type="hidden" name="status" value="Paid">
                                                            <button class="payment-review-button" type="submit">Confirm received</button>
                                                        </form>
                                                        <form method="post" action="review_payment.php">
                                                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['admin_csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                                                            <input type="hidden" name="payment_id" value="<?php echo (int) $payment_transaction['id']; ?>">
                                                            <input type="hidden" name="status" value="Rejected">
                                                            <input type="text" name="rejection_reason" maxlength="255" required placeholder="Reason for rejection">
                                                            <button class="payment-review-button payment-reject-button" type="submit">Reject submission</button>
                                                        </form>
                                                    <?php elseif ($payment_status === 'Paid'): ?>
                                                        <a class="payment-receipt-link" href="../payment_receipt.php?id=<?php echo (int) $payment_transaction['id']; ?>" target="_blank" rel="noopener">Print receipt</a>
                                                    <?php else: ?>
                                                        <span class="payment-subtext">No receipt until payment is verified.</span>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- ================= VIEW 6: APPOINTMENT MANAGEMENT ================= -->
            <div id="appointmentManagement" class="view-section">
                <div class="page-header" style="margin-bottom: 8px;">
                    <h1>Appointment Management</h1>
                </div>
                <p style="font-family: 'Georgia', serif; font-size: 13.5px; color: #4a5568; margin-bottom: 20px;">
                    Baybay Barangay Hall • Mon–Fri, 8:00 AM – 5:00 PM
                </p>

                <?php if ($appointment_notice !== ''): ?>
                    <p class="request-notice" role="status"><?php echo htmlspecialchars($appointment_notice); ?></p>
                <?php endif; ?>

                <div class="appt-stats-grid">
                    <div class="appt-stat-card">
                        <div class="appt-stat-title">Booked today</div>
                        <div class="appt-stat-value"><?php echo $appointment_metrics_available ? number_format($appointments_booked_today) : 'Unavailable'; ?></div>
                    </div>
                    <div class="appt-stat-card">
                        <div class="appt-stat-title">No-shows (last 7 days)</div>
                        <div class="appt-stat-value"><?php echo $appointment_metrics_available ? number_format($appointments_no_shows_week) : 'Unavailable'; ?></div>
                    </div>
                    <div class="appt-stat-card">
                        <div class="appt-stat-title">Slots per hour</div>
                        <div class="appt-stat-value"><?php echo $appointment_metrics_available ? number_format($appointment_slots_per_hour) : 'Unavailable'; ?></div>
                    </div>
                </div>

                <div class="appt-bottom-grid">
                    <div class="appt-confirm-panel">
                        <h3>Requests for confirmation</h3>
                        <table>
                            <thead>
                                <tr>
                                    <th>Appointment / resident</th>
                                    <th>Office / purpose</th>
                                    <th>Date</th>
                                    <th>Time</th>
                                    <th>Status</th>
                                    <th>Update status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($appointments_query && $appointments_query->num_rows > 0): ?>
                                    <?php while ($appointment = $appointments_query->fetch_assoc()): ?>
                                        <tr>
                                            <td>
                                                <strong><?php echo htmlspecialchars($appointment['appointment_ref']); ?></strong>
                                                <small style="display:block;color:#718096;"><?php echo htmlspecialchars($appointment['full_name']); ?> · <?php echo htmlspecialchars($appointment['resident_id']); ?></small>
                                            </td>
                                            <td>
                                                <?php echo htmlspecialchars($appointment['office']); ?>
                                                <small style="display:block;color:#718096;"><?php echo htmlspecialchars($appointment['purpose']); ?></small>
                                            </td>
                                            <td><?php echo htmlspecialchars(date('M j, Y', strtotime($appointment['appointment_date']))); ?></td>
                                            <td><?php echo htmlspecialchars(date('g:i A', strtotime($appointment['appointment_time']))); ?></td>
                                            <td><span class="status-pill"><?php echo htmlspecialchars($appointment['status']); ?></span></td>
                                            <td>
                                                <?php if ($appointment['status'] !== 'Cancelled'): ?>
                                                    <form method="post" action="admin_dashboard.php" class="request-action-form">
                                                        <input type="hidden" name="action" value="update_appointment_status">
                                                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['admin_csrf_token']); ?>">
                                                        <input type="hidden" name="appointment_id" value="<?php echo (int) $appointment['id']; ?>">
                                                        <select name="status" aria-label="Status for <?php echo htmlspecialchars($appointment['appointment_ref']); ?>">
                                                            <?php foreach (['Pending Review', 'Confirmed', 'Completed', 'No-show', 'Cancelled'] as $appointment_status): ?>
                                                                <option value="<?php echo htmlspecialchars($appointment_status); ?>" <?php echo $appointment['status'] === $appointment_status ? 'selected' : ''; ?>><?php echo htmlspecialchars($appointment_status); ?></option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                        <button type="submit" class="action-pill-btn">Save</button>
                                                    </form>
                                                <?php else: ?>
                                                    Cancelled
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                <?php elseif (!$appointments_query): ?>
                                    <tr><td colspan="6" style="text-align:center;padding:30px;color:#991b1b;">Appointments could not be loaded.</td></tr>
                                <?php else: ?>
                                    <tr><td colspan="6" style="text-align:center;padding:30px;color:#555;">No appointment records have been booked.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="appt-slots-card">
                        <div class="appt-slots-title">Today's schedule</div>
                        <div class="appt-slots-date"><?php echo date('M j, Y'); ?></div>
                        <p style="margin-top:10px;color:#718096;">
                            <?php echo $appointment_metrics_available
                                ? number_format($appointments_booked_today) . ' active bookings · ' . number_format($appointment_slots_per_hour) . ' slots per hour'
                                : 'Appointment schedule is unavailable.'; ?>
                        </p>
                    </div>
                </div>
            </div>

            <!-- ================= VIEW 7: DOCUMENT TEMPLATES ================= -->
            <div id="documentTemplates" class="view-section">
                <div class="page-header" style="margin-bottom: 4px;">
                    <h1>Document Templates</h1>
                </div>
                <p style="font-family: 'Georgia', serif; font-size: 13.5px; color: #4a5568; margin-bottom: 12px;">
                    Create and edit certificate wording with resident merge fields. Saved templates inherit the municipal letterhead and are used for printed drafts.
                </p>
                <div class="panel-card">
                    <p>Manage templates, insert merge fields, and preview the municipal letterhead on the dedicated template page.</p>
                    <a class="brand-action-btn" href="document_templates.php">Open Document Template Manager</a>
                </div>
            </div>

            <!-- ================= VIEW 8: REPORTS ================= -->
            <div id="reports" class="view-section">
                <div class="page-header" style="margin-bottom: 6px;">
                    <h1>Reports</h1>
                </div>
                <p style="font-family: 'Georgia', serif; font-size: 14px; color: #4a5568; margin-bottom: 24px; font-weight: bold;">
                    View year-to-date document issuance, estimated collections, and release turnaround.
                </p>
                <div class="panel-card">
                    <a class="brand-action-btn" href="reports.php">Open real-time Reports</a>
                </div>
            </div>

        </main>
    </div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
<script>
function switchView(viewId, element) {
    document.querySelectorAll('.view-section').forEach(el => {
        el.classList.remove('active-view');
    });
    document.getElementById(viewId).classList.add('active-view');

    document.querySelectorAll('.nav-item').forEach(el => {
        el.classList.remove('active');
    });
    
    if(element) {
        element.classList.add('active');
    } else {
        const navItems = document.querySelectorAll('.nav-item');
        if(viewId === 'dashboard') navItems[0].classList.add('active');
        if(viewId === 'residentManagement') navItems[1].classList.add('active');
        if(viewId === 'requestManagement') navItems[2].classList.add('active');
        if(viewId === 'documentProcessing') navItems[3].classList.add('active');
        if(viewId === 'paymentManagement') navItems[4].classList.add('active');
        if(viewId === 'appointmentManagement') navItems[5].classList.add('active');
        if(viewId === 'documentTemplates') navItems[7].classList.add('active');
        if(viewId === 'reports') navItems[8].classList.add('active');
    }
}

document.querySelectorAll('.nav-item').forEach((item, index) => {
    item.addEventListener('click', function() {
        if(index === 0) switchView('dashboard', this);
        if(index === 1) switchView('residentManagement', this);
        if(index === 2) switchView('requestManagement', this);
        if(index === 3) switchView('documentProcessing', this);
        if(index === 4) switchView('paymentManagement', this);
        if(index === 5) switchView('appointmentManagement', this);
        if(index === 6) {
            window.location.href = 'manage_households.php';
            return;
        }
        if(index === 7) {
            window.location.href = 'document_templates.php';
            return;
        }
        if(index === 8) {
            window.location.href = 'reports.php';
            return;
        }
    });
});

const residentSearch = document.getElementById('resident-search');
residentSearch.addEventListener('input', function() {
    const query = this.value.trim().toLocaleLowerCase();
    const rows = document.querySelectorAll('.resident-record-row');
    let visibleRows = 0;

    rows.forEach(row => {
        const matches = row.textContent.toLocaleLowerCase().includes(query);
        row.hidden = !matches;
        if (matches) visibleRows++;
    });

    document.getElementById('resident-no-results').hidden = visibleRows > 0 || query === '';
});

const requestStatusFilter = document.getElementById('request-status-filter');
requestStatusFilter.addEventListener('change', function() {
    const selectedStatus = this.value;
    const rows = document.querySelectorAll('#request-queue-table tbody tr[data-request-status]');
    let visibleRows = 0;

    rows.forEach(row => {
        const matches = selectedStatus === 'all' || row.dataset.requestStatus === selectedStatus;
        row.hidden = !matches;
        if (matches) visibleRows++;
    });

    document.getElementById('request-no-results').hidden = visibleRows > 0;
});

async function showResidentDetails(residentId) {
    const modal = document.getElementById('resident-details-modal');
    const message = document.getElementById('resident-details-message');
    const content = document.getElementById('resident-details-content');
    modal.hidden = false;
    message.textContent = '';
    content.textContent = 'Loading resident information...';

    try {
        const response = await fetch(`resident_details.php?id=${encodeURIComponent(residentId)}`, {
            headers: { 'Accept': 'application/json' }
        });
        const result = await response.json();
        if (!response.ok || !result.success) {
            throw new Error(result.message || 'Unable to load resident details.');
        }

        const resident = result.resident;
        content.replaceChildren();
        const details = [
            ['Full name', resident.full_name],
            ['Resident ID', resident.resident_id],
            ['Email', resident.email],
            ['Mobile number', resident.mobile_number],
            ['Date of birth', resident.date_of_birth],
            ['Civil status', resident.civil_status],
            ['Purok', resident.purok],
            ['Years of residency', resident.years_residency === null ? '' : `${resident.years_residency} years`],
            ['Voter status', resident.voter_status],
            ['Last login', resident.last_login]
        ];
        const detailGrid = document.createElement('div');
        detailGrid.className = 'resident-detail-grid';
        details.forEach(([label, value]) => {
            const item = document.createElement('div');
            item.className = 'resident-detail-item';
            const caption = document.createElement('span');
            caption.className = 'resident-detail-label';
            caption.textContent = label;
            const text = document.createElement('strong');
            text.textContent = value || 'Not provided';
            item.append(caption, text);
            detailGrid.appendChild(item);
        });
        content.appendChild(detailGrid);

        const householdHeading = document.createElement('h3');
        householdHeading.textContent = `Household members (${resident.household_members.length})`;
        householdHeading.style.marginTop = '22px';
        householdHeading.style.fontWeight = '800';
        content.appendChild(householdHeading);

        if (resident.household_members.length === 0) {
            const emptyMessage = document.createElement('p');
            emptyMessage.textContent = 'No household members have been added.';
            emptyMessage.style.marginTop = '8px';
            content.appendChild(emptyMessage);
        } else {
            const list = document.createElement('ul');
            list.className = 'resident-household-list';
            resident.household_members.forEach(member => {
                const item = document.createElement('li');
                item.textContent = `${member.full_name} — ${member.relationship}`;
                list.appendChild(item);
            });
            content.appendChild(list);
        }
    } catch (error) {
        content.textContent = '';
        message.textContent = error.message || 'Unable to load resident details.';
    }
}

function closeResidentDetails() {
    document.getElementById('resident-details-modal').hidden = true;
}

function openResidentRecordForm() {
    switchView('residentManagement', document.querySelectorAll('.nav-item')[1]);
    const formCard = document.getElementById('add-resident-form-card');
    formCard.hidden = false;
    formCard.scrollIntoView({ behavior: 'smooth', block: 'start' });
    document.getElementById('new-resident-name').focus();
}

function closeResidentRecordForm() {
    document.getElementById('add-resident-form-card').hidden = true;
}

document.getElementById('resident-details-modal').addEventListener('click', function(event) {
    if (event.target === this) closeResidentDetails();
});

document.addEventListener('keydown', function(event) {
    if (event.key === 'Escape') closeResidentDetails();
});

const collectionChartState = {
    chart: null,
    period: document.getElementById('collection-chart-period'),
    date: document.getElementById('collection-chart-date'),
    canvas: document.getElementById('collection-chart'),
    message: document.getElementById('collection-chart-message')
};
const releaseChartState = {
    chart: null,
    period: document.getElementById('release-chart-period'),
    date: document.getElementById('release-chart-date'),
    canvas: document.getElementById('release-chart'),
    message: document.getElementById('release-chart-message')
};
const releasedTodaySummary = document.getElementById('released-today-summary');

function createDocumentLineChart(canvas, labels, datasets, xAxisTitle) {
    return new Chart(canvas, {
        type: 'line',
        data: { labels, datasets },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            interaction: { intersect: false, mode: 'index' },
            plugins: {
                legend: { display: true, position: 'bottom', labels: { usePointStyle: true, padding: 18 } },
                tooltip: {
                    callbacks: {
                        title(items) {
                            if (!items.length) return '';
                            const value = items[0].label;
                            const isMonth = value.length === 7;
                            const date = new Date(`${value}${isMonth ? '-01' : ''}T00:00:00`);
                            return Number.isNaN(date.getTime())
                                ? value
                                : date.toLocaleDateString(undefined, { year: 'numeric', month: 'short', day: isMonth ? undefined : 'numeric' });
                        },
                        label(context) {
                            return `${context.dataset.label}: ${context.parsed.y.toLocaleString()} documents`;
                        }
                    }
                }
            },
            scales: {
                x: {
                    title: { display: true, text: xAxisTitle },
                    grid: { display: false }
                },
                y: {
                    beginAtZero: true,
                    ticks: { precision: 0 },
                    title: { display: true, text: 'Number of Documents' }
                }
            }
        }
    });
}

async function loadDocumentChart(state, type) {
    state.message.textContent = '';
    try {
        const parameters = new URLSearchParams({
            period: state.period.value,
            date: state.date.value
        });
        const response = await fetch(`document_statistics.php?${parameters.toString()}`, {
            headers: { 'Accept': 'application/json' },
            cache: 'no-store'
        });
        const result = await response.json();
        if (!response.ok || !result.success) {
            throw new Error(result.message || 'Document statistics could not be loaded.');
        }

        if (type === 'collection') {
            const datasets = [
                {
                    label: 'Documents Requested',
                    data: result.requested,
                    borderColor: '#84cc16',
                    backgroundColor: 'rgba(132, 204, 22, 0.12)',
                    pointBackgroundColor: '#65a30d',
                    fill: true,
                    tension: 0.35
                },
                {
                    label: 'Documents Collected / Claimed',
                    data: result.collected,
                    borderColor: '#14b8a6',
                    backgroundColor: 'rgba(20, 184, 166, 0.08)',
                    pointBackgroundColor: '#0f766e',
                    fill: true,
                    tension: 0.35
                }
            ];
            if (state.chart) {
                state.chart.data.labels = result.labels;
                state.chart.data.datasets.forEach((dataset, index) => {
                    dataset.data = datasets[index].data;
                });
                state.chart.options.scales.x.title.text = result.x_axis_title;
                state.chart.update();
            } else {
                state.chart = createDocumentLineChart(state.canvas, result.labels, datasets, result.x_axis_title);
            }
        } else {
            const datasets = [{
                label: 'Documents Released',
                data: result.released,
                borderColor: '#22c55e',
                backgroundColor: 'rgba(34, 197, 94, 0.14)',
                pointBackgroundColor: '#0d9488',
                fill: true,
                tension: 0.35
            }];
            if (state.chart) {
                state.chart.data.labels = result.labels;
                state.chart.data.datasets[0].data = datasets[0].data;
                state.chart.options.scales.x.title.text = result.x_axis_title;
                state.chart.update();
            } else {
                state.chart = createDocumentLineChart(state.canvas, result.labels, datasets, result.x_axis_title);
            }
            releasedTodaySummary.textContent = `Released today: ${Number(result.released_today).toLocaleString()} documents`;
        }
    } catch (error) {
        state.message.textContent = error.message || 'Document statistics could not be loaded. Please try again.';
        if (type === 'release') {
            releasedTodaySummary.textContent = 'Released today: unavailable';
        }
    }
}

if (typeof Chart === 'undefined') {
    collectionChartState.message.textContent = 'Charts could not load. Check the Chart.js network connection and refresh.';
    releaseChartState.message.textContent = 'Charts could not load. Check the Chart.js network connection and refresh.';
    releasedTodaySummary.textContent = 'Released today: unavailable';
} else {
    collectionChartState.period.addEventListener('change', () => loadDocumentChart(collectionChartState, 'collection'));
    collectionChartState.date.addEventListener('change', () => loadDocumentChart(collectionChartState, 'collection'));
    releaseChartState.period.addEventListener('change', () => loadDocumentChart(releaseChartState, 'release'));
    releaseChartState.date.addEventListener('change', () => loadDocumentChart(releaseChartState, 'release'));
    loadDocumentChart(collectionChartState, 'collection');
    loadDocumentChart(releaseChartState, 'release');
}

const initialView = new URLSearchParams(window.location.search).get('view');
if (initialView === 'requestManagement') {
    switchView(initialView);
} else if (initialView === 'residentManagement') {
    switchView(initialView, document.querySelectorAll('.nav-item')[1]);
    if (new URLSearchParams(window.location.search).get('addResident') === '1') {
        openResidentRecordForm();
    }
} else if (initialView === 'documentProcessing') {
    switchView(initialView, document.querySelectorAll('.nav-item')[3]);
}
</script>

</body>
</html>