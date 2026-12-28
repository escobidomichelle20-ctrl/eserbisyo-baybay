<?php
session_start();
require '../database/db.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Administrator sign-in is required.']);
    exit();
}

$period = (string) ($_GET['period'] ?? 'weekly');
if (!in_array($period, ['weekly', 'monthly', 'yearly'], true)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Choose a weekly, monthly, or yearly reporting period.']);
    exit();
}

try {
    $today_result = $conn->query('SELECT CURDATE() AS today');
    $today_row = $today_result->fetch_assoc();
    if (!$today_row || empty($today_row['today'])) {
        throw new RuntimeException('Unable to determine the database date.');
    }

    $today = new DateTimeImmutable($today_row['today']);
    $date_value = trim((string) ($_GET['date'] ?? $today_row['today']));
    $selected_date = DateTimeImmutable::createFromFormat('!Y-m-d', $date_value);
    $date_errors = DateTimeImmutable::getLastErrors();
    if (
        !$selected_date
        || $selected_date->format('Y-m-d') !== $date_value
        || ($date_errors !== false && ($date_errors['warning_count'] || $date_errors['error_count']))
    ) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Choose a valid date for the selected reporting period.']);
        exit();
    }

    if ($period === 'weekly') {
        $start_date = $selected_date->modify('monday this week');
        $end_date = $start_date->modify('+7 days');
        $request_period = 'DATE(request_date)';
        $release_period = 'DATE(released_at)';
        $bucket_step = 'day';
    } elseif ($period === 'monthly') {
        $start_date = $selected_date->modify('first day of this month');
        $end_date = $start_date->modify('+1 month');
        $request_period = 'DATE(request_date)';
        $release_period = 'DATE(released_at)';
        $bucket_step = 'day';
    } else {
        $start_date = $selected_date->setDate((int) $selected_date->format('Y'), 1, 1);
        $end_date = $start_date->modify('+1 year');
        $request_period = "DATE_FORMAT(request_date, '%Y-%m')";
        $release_period = "DATE_FORMAT(released_at, '%Y-%m')";
        $bucket_step = 'month';
    }

    $range_start = $start_date->format('Y-m-d 00:00:00');
    $range_end = $end_date->format('Y-m-d 00:00:00');
    $requested_documents = [];
    $request_query = $conn->prepare(
        "SELECT {$request_period} AS period, COALESCE(SUM(copies), 0) AS total
         FROM document_requests
         WHERE request_date >= ? AND request_date < ?
         GROUP BY period
         ORDER BY period"
    );
    $request_query->bind_param('ss', $range_start, $range_end);
    $request_query->execute();
    $request_result = $request_query->get_result();
    while ($row = $request_result->fetch_assoc()) {
        $requested_documents[(string) $row['period']] = (int) $row['total'];
    }

    $released_documents = [];
    $release_query = $conn->prepare(
        "SELECT {$release_period} AS period, COALESCE(SUM(copies), 0) AS total
         FROM document_requests
         WHERE status = 'Released'
           AND released_at >= ? AND released_at < ?
         GROUP BY period
         ORDER BY period"
    );
    $release_query->bind_param('ss', $range_start, $range_end);
    $release_query->execute();
    $release_result = $release_query->get_result();
    while ($row = $release_result->fetch_assoc()) {
        $released_documents[(string) $row['period']] = (int) $row['total'];
    }

    $released_today_result = $conn->query(
        "SELECT COALESCE(SUM(copies), 0) AS total
         FROM document_requests
         WHERE status = 'Released'
           AND released_at >= CURDATE()
           AND released_at < CURDATE() + INTERVAL 1 DAY"
    );
    $released_today = (int) $released_today_result->fetch_assoc()['total'];

    $labels = [];
    $requested = [];
    $released = [];
    $cursor = $start_date;
    while ($cursor < $end_date) {
        $key = $bucket_step === 'day' ? $cursor->format('Y-m-d') : $cursor->format('Y-m');
        $labels[] = $key;
        $requested[] = $requested_documents[$key] ?? 0;
        $released[] = $released_documents[$key] ?? 0;
        $cursor = $bucket_step === 'day' ? $cursor->modify('+1 day') : $cursor->modify('+1 month');
    }

    echo json_encode([
        'success' => true,
        'period' => $period,
        'x_axis_title' => $period === 'yearly' ? 'Month' : 'Date',
        'labels' => $labels,
        'requested' => $requested,
        'collected' => $released,
        'released' => $released,
        'released_today' => $released_today,
    ]);
} catch (Throwable $error) {
    error_log('Unable to load admin document statistics: ' . $error->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Document statistics could not be loaded. Please try again.',
    ]);
}
