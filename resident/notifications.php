<?php
session_start();
require '../database/db.php';

header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'resident') {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Please sign in as a resident.']);
    exit();
}

$resident_id = (string) $_SESSION['resident_id'];
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true);
    $csrf_token = is_array($input) ? (string) ($input['csrf_token'] ?? '') : '';

    if (
        empty($_SESSION['resident_csrf_token'])
        || !hash_equals($_SESSION['resident_csrf_token'], $csrf_token)
    ) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Your session expired. Refresh the page and try again.']);
        exit();
    }

    $mark_read = $conn->prepare(
        'UPDATE resident_notifications SET read_at = CURRENT_TIMESTAMP
         WHERE resident_id = ? AND read_at IS NULL'
    );
    $mark_read->bind_param('s', $resident_id);
    $mark_read->execute();
} elseif ($method !== 'GET') {
    http_response_code(405);
    header('Allow: GET, POST');
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit();
}

$notifications_query = $conn->prepare(
    'SELECT id, request_id, title, message, created_at, read_at
     FROM resident_notifications
     WHERE resident_id = ?
     ORDER BY created_at DESC, id DESC
     LIMIT 100'
);
$notifications_query->bind_param('s', $resident_id);
$notifications_query->execute();
$result = $notifications_query->get_result();
$notifications = [];

while ($row = $result->fetch_assoc()) {
    $notifications[] = [
        'id' => (int) $row['id'],
        'requestId' => (int) $row['request_id'],
        'title' => $row['title'],
        'desc' => $row['message'],
        'time' => date('M j, Y g:i A', strtotime($row['created_at'])),
        'read' => $row['read_at'] !== null,
    ];
}

echo json_encode(['success' => true, 'notifications' => $notifications]);
