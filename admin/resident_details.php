<?php
session_start();
require '../database/db.php';

header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Administrator sign-in is required.']);
    exit();
}

$resident_user_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$resident_user_id || $_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code($_SERVER['REQUEST_METHOD'] === 'GET' ? 400 : 405);
    if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        header('Allow: GET');
    }
    echo json_encode(['success' => false, 'message' => 'A valid resident ID is required.']);
    exit();
}

$resident_query = $conn->prepare(
    'SELECT full_name, resident_id, purok, profile_full_name, date_of_birth,
            civil_status, mobile_number, email, profile_purok,
            years_residency, voter_status, last_login
     FROM users WHERE id = ? AND role = \'resident\''
);
$resident_query->bind_param('i', $resident_user_id);
$resident_query->execute();
$resident = $resident_query->get_result()->fetch_assoc();

if (!$resident) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Resident record not found.']);
    exit();
}

$members_query = $conn->prepare(
    'SELECT full_name, relationship
     FROM household_members
     WHERE resident_user_id = ?
     ORDER BY id'
);
$members_query->bind_param('i', $resident_user_id);
$members_query->execute();
$members_result = $members_query->get_result();
$household_members = [];
while ($member = $members_result->fetch_assoc()) {
    $household_members[] = [
        'full_name' => $member['full_name'],
        'relationship' => $member['relationship'],
    ];
}

echo json_encode([
    'success' => true,
    'resident' => [
        'full_name' => trim((string) ($resident['profile_full_name'] ?? '')) !== ''
            ? $resident['profile_full_name']
            : $resident['full_name'],
        'resident_id' => $resident['resident_id'],
        'email' => $resident['email'] ?? '',
        'mobile_number' => $resident['mobile_number'] ?? '',
        'date_of_birth' => $resident['date_of_birth'] ?? '',
        'civil_status' => $resident['civil_status'] ?? '',
        'purok' => trim((string) ($resident['profile_purok'] ?? '')) !== ''
            ? $resident['profile_purok']
            : $resident['purok'],
        'years_residency' => $resident['years_residency'],
        'voter_status' => $resident['voter_status'] ?? '',
        'last_login' => $resident['last_login'] ?? '',
        'household_members' => $household_members,
    ],
]);
