<?php
session_start();
require '../database/db.php';

header('Content-Type: application/json; charset=utf-8');

$respond = static function (int $status, string $message, array $data = []): void {
    http_response_code($status);
    echo json_encode(['success' => $status < 400, 'message' => $message] + $data);
    exit();
};

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'resident') {
    $respond(401, 'Please sign in as a resident.');
}

$resident_user_id = (int) ($_SESSION['user_id'] ?? 0);
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    try {
        $slots_query = $conn->query(
            'SELECT slots_per_hour FROM appointment_settings WHERE id = 1'
        );
        $slot_settings = $slots_query->fetch_assoc();
        if (!$slot_settings) {
            $respond(500, 'Appointment slot settings are unavailable.');
        }
        $query = $conn->prepare(
            'SELECT id, appointment_ref, office, purpose, appointment_date,
                    appointment_time, status
             FROM appointments
             WHERE resident_user_id = ?
             ORDER BY appointment_date DESC, appointment_time DESC, id DESC'
        );
        $query->bind_param('i', $resident_user_id);
        $query->execute();
        $result = $query->get_result();
        $appointments = [];
        while ($row = $result->fetch_assoc()) {
            $appointments[] = [
                'id' => (int) $row['id'],
                'ref' => $row['appointment_ref'],
                'office' => $row['office'],
                'purpose' => $row['purpose'],
                'datetime' => date('Y-m-d · h:i A', strtotime($row['appointment_date'] . ' ' . $row['appointment_time'])),
                'status' => $row['status'],
            ];
        }
        $respond(200, 'Appointments loaded.', [
            'appointments' => $appointments,
            'slots_per_hour' => (int) $slot_settings['slots_per_hour'],
        ]);
    } catch (Throwable $error) {
        error_log('Unable to load resident appointments: ' . $error->getMessage());
        $respond(500, 'Appointments could not be loaded. Please try again.');
    }
}

if ($method !== 'POST') {
    header('Allow: GET, POST');
    $respond(405, 'Method not allowed.');
}

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    $respond(400, 'Appointment data is invalid.');
}

$csrf_token = (string) ($input['csrf_token'] ?? '');
if (
    empty($_SESSION['resident_csrf_token'])
    || !hash_equals($_SESSION['resident_csrf_token'], $csrf_token)
) {
    $respond(403, 'Your session expired. Refresh the page and try again.');
}

$action = (string) ($input['action'] ?? '');

if ($action === 'cancel') {
    $appointment_id = filter_var($input['appointment_id'] ?? null, FILTER_VALIDATE_INT);
    if (!$appointment_id || $appointment_id < 1) {
        $respond(422, 'Select a valid appointment to cancel.');
    }

    try {
        $cancel = $conn->prepare(
            "UPDATE appointments SET status = 'Cancelled'
             WHERE id = ? AND resident_user_id = ?
               AND status IN ('Pending Review', 'Confirmed')"
        );
        $cancel->bind_param('ii', $appointment_id, $resident_user_id);
        $cancel->execute();
        if ($cancel->affected_rows !== 1) {
            $respond(409, 'This appointment cannot be cancelled. Refresh and check its current status.');
        }
        $respond(200, 'Appointment cancelled.');
    } catch (Throwable $error) {
        error_log('Unable to cancel resident appointment: ' . $error->getMessage());
        $respond(500, 'The appointment could not be cancelled. Please try again.');
    }
}

if ($action !== 'book') {
    $respond(422, 'Select a valid appointment action.');
}

$office = trim((string) ($input['office'] ?? ''));
$purpose = trim((string) ($input['purpose'] ?? ''));
$date = trim((string) ($input['date'] ?? ''));
$time_input = trim((string) ($input['time'] ?? ''));
$valid_offices = [
    "Barangay Captain's Desk",
    'Barangay Secretary Office',
    'Barangay Treasurer Office',
    'Lupong Tagapamayapa Office',
];
$valid_times = ['09:00 AM', '10:30 AM', '01:30 PM', '03:00 PM'];

if (!in_array($office, $valid_offices, true)) {
    $respond(422, 'Select a valid barangay office.');
}
if ($purpose === '') {
    $purpose = 'Document Inquiry';
}
if (strlen($purpose) > 255) {
    $respond(422, 'Appointment purpose must be 255 characters or fewer.');
}
$appointment_date = DateTime::createFromFormat('!Y-m-d', $date);
$date_errors = DateTime::getLastErrors();
if (
    !$appointment_date
    || ($date_errors !== false && ($date_errors['warning_count'] || $date_errors['error_count']))
    || $appointment_date->format('Y-m-d') !== $date
    || $date < date('Y-m-d')
) {
    $respond(422, 'Choose a valid date today or later.');
}
if ((int) $appointment_date->format('N') > 5) {
    $respond(422, 'Appointments are available Monday through Friday.');
}
if (!in_array($time_input, $valid_times, true)) {
    $respond(422, 'Select a valid appointment time.');
}
$appointment_time = DateTime::createFromFormat('!h:i A', $time_input);
if (!$appointment_time) {
    $respond(422, 'Select a valid appointment time.');
}
$time = $appointment_time->format('H:i:s');

try {
    $conn->begin_transaction();
    $settings = $conn->query(
        'SELECT slots_per_hour FROM appointment_settings WHERE id = 1 FOR UPDATE'
    )->fetch_assoc();
    if (!$settings) {
        throw new RuntimeException('Appointment slot settings are missing.');
    }
    $slots_per_hour = (int) $settings['slots_per_hour'];

    $capacity_check = $conn->prepare(
        "SELECT COUNT(*) AS booked
         FROM appointments
         WHERE appointment_date = ?
           AND HOUR(appointment_time) = HOUR(?)
           AND status IN ('Pending Review', 'Confirmed')"
    );
    $capacity_check->bind_param('ss', $date, $time);
    $capacity_check->execute();
    $booked = (int) $capacity_check->get_result()->fetch_assoc()['booked'];
    if ($booked >= $slots_per_hour) {
        $conn->rollback();
        $respond(409, 'That hour is fully booked. Please choose another time.');
    }

    $insert = $conn->prepare(
        "INSERT INTO appointments (
            appointment_ref, resident_user_id, office, purpose,
            appointment_date, appointment_time, status
         ) SELECT '', id, ?, ?, ?, ?, 'Pending Review'
           FROM users WHERE id = ? AND role = 'resident'"
    );
    $insert->bind_param('ssssi', $office, $purpose, $date, $time, $resident_user_id);
    $insert->execute();
    if ($insert->affected_rows !== 1) {
        throw new RuntimeException('Resident account was not found for appointment booking.');
    }

    $appointment_id = (int) $conn->insert_id;
    $appointment_ref = 'APP-' . str_pad((string) $appointment_id, 6, '0', STR_PAD_LEFT);
    $update_ref = $conn->prepare('UPDATE appointments SET appointment_ref = ? WHERE id = ?');
    $update_ref->bind_param('si', $appointment_ref, $appointment_id);
    $update_ref->execute();
    $conn->commit();
    $respond(201, 'Appointment requested successfully.', ['appointment_ref' => $appointment_ref]);
} catch (Throwable $error) {
    $conn->rollback();
    error_log('Unable to create resident appointment: ' . $error->getMessage());
    $respond(500, 'The appointment could not be booked. Please try again.');
}
