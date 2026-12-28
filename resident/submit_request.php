<?php
session_start();
require '../database/db.php';
require '../database/document_fee_helpers.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'resident') {
    http_response_code(401);
    exit('Please sign in as a resident to submit a document request.');
}

$is_json = stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== false;
$input = $is_json
    ? json_decode(file_get_contents('php://input'), true)
    : $_POST;

$respond = static function (int $status, string $message, ?int $request_id = null, ?string $fee = null) use ($is_json): void {
    if ($is_json) {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success' => $status < 400,
            'message' => $message,
            'request_id' => $request_id,
            'fee' => $fee,
        ]);
        exit();
    }

    $_SESSION[$status < 400 ? 'request_success' : 'request_error'] = $message;
    header('Location: request_document.php');
    exit();
};

if (!is_array($input)) {
    $respond(400, 'The request data is invalid.');
}

if (
    empty($_SESSION['resident_csrf_token'])
    || !isset($input['csrf_token'])
    || !hash_equals($_SESSION['resident_csrf_token'], (string) $input['csrf_token'])
) {
    $respond(403, 'Your session expired. Refresh the page and try again.');
}

$catalog = get_document_fee_catalog($conn);
$document_type = trim((string) ($input['document_type'] ?? ''));
$catalog_name = null;
foreach ($catalog as $name => $price) {
    if (strcasecmp($name, $document_type) === 0) {
        $catalog_name = $name;
        break;
    }
}

$copies = filter_var($input['copies'] ?? 1, FILTER_VALIDATE_INT);
$purok = trim((string) ($input['purok'] ?? $_SESSION['purok'] ?? ''));
$purpose = trim((string) ($input['purpose'] ?? ''));
$claim_date_value = (string) ($input['claim_date'] ?? '');
$claim_date = DateTime::createFromFormat('!Y-m-d', $claim_date_value);
$date_errors = DateTime::getLastErrors();

if ($catalog_name === null) {
    $respond(422, 'Select a valid document type.');
}
if ($copies === false || $copies < 1 || $copies > 10) {
    $respond(422, 'Choose between 1 and 10 copies.');
}
if (!preg_match('/^Purok [1-6](?: - Baybay)?$/i', $purok)) {
    $respond(422, 'Select a valid purok.');
}
if ($purpose === '' || strlen($purpose) > 255) {
    $respond(422, 'Enter a purpose of 1 to 255 characters.');
}
if (
    !$claim_date
    || ($date_errors !== false && ($date_errors['warning_count'] || $date_errors['error_count']))
    || $claim_date->format('Y-m-d') !== $claim_date_value
    || $claim_date_value < date('Y-m-d')
) {
    $respond(422, 'Choose a valid claim date that is today or later.');
}

$fee_per_copy_in_cents = (int) round((float) $catalog[$catalog_name] * 100);
$fee = number_format(($fee_per_copy_in_cents * $copies) / 100, 2, '.', '');
$resident_name = (string) $_SESSION['full_name'];
$resident_id = (string) $_SESSION['resident_id'];
$stmt = $conn->prepare(
    "INSERT INTO document_requests (resident_name, resident_id, purok, document_type, copies, purpose, fee, status, claim_date)
     VALUES (?, ?, ?, ?, ?, ?, ?, 'New', ?)"
);
$stmt->bind_param(
    'ssssisss',
    $resident_name,
    $resident_id,
    $purok,
    $catalog_name,
    $copies,
    $purpose,
    $fee,
    $claim_date_value
);
$stmt->execute();

$respond(201, 'Your document request was submitted successfully.', (int) $conn->insert_id, $fee);
