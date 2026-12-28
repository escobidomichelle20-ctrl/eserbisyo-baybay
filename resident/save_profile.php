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
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    $respond(405, 'Method not allowed.');
}

$content_type = (string) ($_SERVER['CONTENT_TYPE'] ?? '');
if (stripos($content_type, 'multipart/form-data') === 0) {
    $input = $_POST;
} else {
    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input)) {
        $respond(400, 'The profile data is invalid.');
    }
}

$csrf_token = (string) ($input['csrf_token'] ?? '');
if (
    empty($_SESSION['resident_csrf_token'])
    || !hash_equals($_SESSION['resident_csrf_token'], $csrf_token)
) {
    $respond(403, 'Your session expired. Refresh the page and try again.');
}

if (isset($_FILES['profile_picture'])) {
    $upload = $_FILES['profile_picture'];
    if ($upload['error'] !== UPLOAD_ERR_OK) {
        $respond(422, 'The profile picture could not be uploaded. Please try again.');
    }
    if ($upload['size'] < 1 || $upload['size'] > 5 * 1024 * 1024) {
        $respond(422, 'Choose an image up to 5 MB.');
    }

    $image_info = @getimagesize($upload['tmp_name']);
    $mime_extensions = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];
    $image_mime = is_array($image_info) ? (string) ($image_info['mime'] ?? '') : '';
    if (
        !isset($mime_extensions[$image_mime])
        || $image_info[0] > 6000
        || $image_info[1] > 6000
    ) {
        $respond(422, 'Choose a valid JPG, PNG, or WebP image no larger than 6000 x 6000 pixels.');
    }

    $user_id = (int) ($_SESSION['user_id'] ?? 0);
    $upload_dir = __DIR__ . '/../assets/uploads/resident_profiles';
    $new_picture_path = '';
    try {
        $current_picture = $conn->prepare(
            'SELECT profile_picture FROM users WHERE id = ? AND role = \'resident\''
        );
        $current_picture->bind_param('i', $user_id);
        $current_picture->execute();
        $current_user = $current_picture->get_result()->fetch_assoc();
        if (!$current_user) {
            $respond(404, 'Resident account not found.');
        }

        if (!is_dir($upload_dir) && !mkdir($upload_dir, 0755, true) && !is_dir($upload_dir)) {
            throw new RuntimeException('Unable to create the resident profile image directory.');
        }

        $filename = bin2hex(random_bytes(16)) . '.' . $mime_extensions[$image_mime];
        $new_picture_path = 'assets/uploads/resident_profiles/' . $filename;
        if (!move_uploaded_file($upload['tmp_name'], $upload_dir . DIRECTORY_SEPARATOR . $filename)) {
            throw new RuntimeException('Unable to move the uploaded resident profile image.');
        }

        $update_picture = $conn->prepare(
            'UPDATE users SET profile_picture = ? WHERE id = ? AND role = \'resident\''
        );
        $update_picture->bind_param('si', $new_picture_path, $user_id);
        $update_picture->execute();

        $old_picture_path = (string) ($current_user['profile_picture'] ?? '');
        $old_picture_prefix = 'assets/uploads/resident_profiles/';
        if (
            strpos($old_picture_path, $old_picture_prefix) === 0
            && basename($old_picture_path) === substr($old_picture_path, strlen($old_picture_prefix))
        ) {
            $old_file = __DIR__ . '/../' . $old_picture_path;
            if (is_file($old_file)) {
                unlink($old_file);
            }
        }
    } catch (Throwable $error) {
        if ($new_picture_path !== '') {
            $new_file = __DIR__ . '/../' . $new_picture_path;
            if (is_file($new_file)) {
                unlink($new_file);
            }
        }
        error_log('Unable to save resident profile picture: ' . $error->getMessage());
        $respond(500, 'Your profile picture could not be saved. Please try again.');
    }

    $respond(200, 'Your profile picture has been updated.', [
        'profile_picture' => '../' . $new_picture_path,
    ]);
}

$full_name = trim((string) ($input['full_name'] ?? ''));
$date_of_birth = trim((string) ($input['date_of_birth'] ?? ''));
$civil_status = trim((string) ($input['civil_status'] ?? ''));
$mobile_number = trim((string) ($input['mobile_number'] ?? ''));
$email = trim((string) ($input['email'] ?? ''));
$purok = trim((string) ($input['purok'] ?? ''));
$years_residency_input = trim((string) ($input['years_residency'] ?? ''));
$voter_status = trim((string) ($input['voter_status'] ?? ''));
$valid_civil_statuses = ['', 'Single', 'Married', 'Widowed', 'Separated'];
$valid_voter_statuses = ['', 'Registered', 'Not registered', 'Not sure'];

if ($full_name === '' || strlen($full_name) > 100) {
    $respond(422, 'Enter a full name of up to 100 characters.');
}
if (!preg_match('/^Purok [1-6]$/', $purok)) {
    $respond(422, 'Select a valid purok.');
}
if (!in_array($civil_status, $valid_civil_statuses, true)) {
    $respond(422, 'Select a valid civil status.');
}
if (!in_array($voter_status, $valid_voter_statuses, true)) {
    $respond(422, 'Select a valid voter status.');
}
if ($date_of_birth !== '') {
    $birth_date = DateTime::createFromFormat('!Y-m-d', $date_of_birth);
    $date_errors = DateTime::getLastErrors();
    if (
        !$birth_date
        || ($date_errors !== false && ($date_errors['warning_count'] || $date_errors['error_count']))
        || $birth_date->format('Y-m-d') !== $date_of_birth
        || $date_of_birth > date('Y-m-d')
    ) {
        $respond(422, 'Enter a valid date of birth.');
    }
}
if ($mobile_number !== '' && (strlen($mobile_number) > 30 || !preg_match('/^[0-9+().\-\s]+$/', $mobile_number))) {
    $respond(422, 'Enter a valid mobile number.');
}
if ($email !== '' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254)) {
    $respond(422, 'Enter a valid email address.');
}
if ($years_residency_input === '') {
    $years_residency = null;
} elseif (
    !ctype_digit($years_residency_input)
    || (int) $years_residency_input > 150
) {
    $respond(422, 'Years of residency must be a number from 0 to 150.');
} else {
    $years_residency = (int) $years_residency_input;
}

$user_id = (int) ($_SESSION['user_id'] ?? 0);
try {
    $current_account_query = $conn->prepare(
        'SELECT full_name, registration_name_key
         FROM users
         WHERE id = ? AND role = \'resident\''
    );
    $current_account_query->bind_param('i', $user_id);
    $current_account_query->execute();
    $current_account = $current_account_query->get_result()->fetch_assoc();
    if (!$current_account) {
        $respond(404, 'Resident account not found.');
    }

    $current_full_name = trim((string) $current_account['full_name']);
    $registration_name_key = $current_account['registration_name_key'];
    if ($full_name !== $current_full_name) {
        $duplicate_name_query = $conn->prepare(
            'SELECT id FROM users
             WHERE role = \'resident\' AND id <> ? AND TRIM(full_name) = ?
             LIMIT 1'
        );
        $duplicate_name_query->bind_param('is', $user_id, $full_name);
        $duplicate_name_query->execute();
        if ($duplicate_name_query->get_result()->fetch_assoc()) {
            $respond(409, 'A resident account with this full name already exists.');
        }
        $registration_name_key = $full_name;
    }

    $update = $conn->prepare(
        'UPDATE users
         SET full_name = ?, registration_name_key = ?, profile_full_name = ?,
             date_of_birth = NULLIF(?, \'\'),
             civil_status = NULLIF(?, \'\'), mobile_number = NULLIF(?, \'\'),
             email = NULLIF(?, \'\'), purok = ?, profile_purok = ?,
             years_residency = ?, voter_status = NULLIF(?, \'\')
         WHERE id = ? AND role = \'resident\''
    );
    $update->bind_param(
        'sssssssssisi',
        $full_name,
        $registration_name_key,
        $full_name,
        $date_of_birth,
        $civil_status,
        $mobile_number,
        $email,
        $purok,
        $purok,
        $years_residency,
        $voter_status,
        $user_id
    );
    $update->execute();

    if ($update->affected_rows === 0) {
        $exists = $conn->prepare('SELECT id FROM users WHERE id = ? AND role = \'resident\'');
        $exists->bind_param('i', $user_id);
        $exists->execute();
        $exists->store_result();
        if ($exists->num_rows === 0) {
            $respond(404, 'Resident account not found.');
        }
    }
} catch (Throwable $error) {
    if (
        $error instanceof mysqli_sql_exception
        && $error->getCode() === 1062
        && strpos($error->getMessage(), 'uq_users_registration_name_key') !== false
    ) {
        $respond(409, 'A resident account with this full name already exists.');
    }
    error_log('Unable to save resident profile: ' . $error->getMessage());
    $respond(500, 'Your profile could not be saved. Please try again.');
}

$_SESSION['full_name'] = $full_name;
$_SESSION['purok'] = $purok;
$respond(200, 'Your profile changes have been saved.', [
    'full_name' => $full_name,
    'purok' => $purok,
]);
