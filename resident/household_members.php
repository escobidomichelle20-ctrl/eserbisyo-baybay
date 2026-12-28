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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input)) {
        $respond(400, 'The household member data is invalid.');
    }

    $csrf_token = (string) ($input['csrf_token'] ?? '');
    if (
        empty($_SESSION['resident_csrf_token'])
        || !hash_equals($_SESSION['resident_csrf_token'], $csrf_token)
    ) {
        $respond(403, 'Your session expired. Refresh the page and try again.');
    }

    $full_name = trim((string) ($input['full_name'] ?? ''));
    $relationship = trim((string) ($input['relationship'] ?? ''));
    if ($full_name === '' || strlen($full_name) > 100) {
        $respond(422, 'Enter a household member name of up to 100 characters.');
    }
    if ($relationship === '' || strlen($relationship) > 50) {
        $respond(422, 'Enter a relationship of up to 50 characters.');
    }

    $insert = $conn->prepare(
        'INSERT INTO household_members (resident_user_id, full_name, relationship)
         SELECT id, ?, ? FROM users WHERE id = ? AND role = \'resident\''
    );
    $insert->bind_param('ssi', $full_name, $relationship, $resident_user_id);
    $insert->execute();
    if ($insert->affected_rows !== 1) {
        $respond(404, 'Resident account not found.');
    }

    $respond(201, 'Household member saved.', [
        'member' => [
            'id' => (int) $conn->insert_id,
            'full_name' => $full_name,
            'relationship' => $relationship,
        ],
    ]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET, POST');
    $respond(405, 'Method not allowed.');
}

$members_query = $conn->prepare(
    'SELECT hm.id, hm.full_name, hm.relationship
     FROM household_members hm
     INNER JOIN users u ON u.id = hm.resident_user_id
     WHERE u.id = ? AND u.role = \'resident\'
     ORDER BY hm.id'
);
$members_query->bind_param('i', $resident_user_id);
$members_query->execute();
$result = $members_query->get_result();
$members = [];

while ($row = $result->fetch_assoc()) {
    $members[] = [
        'id' => (int) $row['id'],
        'full_name' => $row['full_name'],
        'relationship' => $row['relationship'],
    ];
}

$respond(200, 'Household members loaded.', ['members' => $members]);
