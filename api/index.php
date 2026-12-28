<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../database/document_fee_helpers.php';

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$scriptBase = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
$scriptName = str_replace('\\', '/', (string) $_SERVER['SCRIPT_NAME']);
$requestUri = parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '';
$requestUri = str_replace('\\', '/', $requestUri);
$route = '';

if (str_starts_with($requestUri, $scriptName)) {
    $route = substr($requestUri, strlen($scriptName));
} elseif ($scriptBase !== '' && str_starts_with($requestUri, $scriptBase)) {
    $route = substr($requestUri, strlen($scriptBase));
} else {
    $route = $requestUri;
}
$route = '/' . trim((string) ($route ?: ($_GET['route'] ?? '')), '/');
if ($route === '/') {
    $route = '/' . trim((string) ($_GET['route'] ?? ''), '/');
}

$segments = array_values(array_filter(explode('/', trim($route, '/')), 'strlen'));
$resource = $segments[0] ?? '';
$id = isset($segments[1]) && ctype_digit($segments[1]) ? (int) $segments[1] : null;

if ($resource === 'auth' && ($segments[1] ?? '') === 'login' && $method === 'POST') {
    $input = apiReadJson();
    $identifier = trim((string) ($input['identifier'] ?? $input['email'] ?? ''));
    $password = (string) ($input['password'] ?? '');

    if ($identifier !== '' && $password !== '' && strlen($password) <= 255) {
        $lookup = $conn->prepare(
            'SELECT id, full_name, email, password, role, resident_id
             FROM users
             WHERE (email = ? OR resident_id = ?) AND role IN (\'admin\', \'resident\')
             LIMIT 1'
        );
        $lookup->bind_param('ss', $identifier, $identifier);
        $lookup->execute();
        $user = $lookup->get_result()->fetch_assoc();

        $storedPassword = (string) ($user['password'] ?? '');
        if (
            $user
            && (
                (password_get_info($storedPassword)['algoName'] !== 'unknown' && password_verify($password, $storedPassword))
                || (password_get_info($storedPassword)['algoName'] === 'unknown' && hash_equals($storedPassword, $password))
            )
        ) {
            apiRespond(200, 'Authentication successful.', [
                'token_type' => 'Bearer',
                'expires_in' => 3600,
                'access_token' => apiCreateToken($user),
                'user' => [
                    'id' => (int) $user['id'],
                    'name' => (string) $user['full_name'],
                    'role' => (string) $user['role'],
                ],
            ]);
        }
    }

    $houseCode = strtoupper(trim((string) ($input['house_code'] ?? '')));
    $housePassword = trim((string) ($input['household_password'] ?? ''));
    $residentName = trim((string) ($input['resident_name'] ?? ''));
    if ($houseCode !== '' && $housePassword !== '' && $residentName !== '') {
        $lookup = $conn->prepare(
            'SELECT u.id, u.full_name, u.email, u.password, u.role, u.resident_id, hc.access_password
             FROM household_codes hc
             INNER JOIN users u ON u.household_code_id = hc.id
             WHERE hc.house_code = ? AND u.role = \'resident\'
               AND TRIM(u.full_name) = ?
             LIMIT 2'
        );
        $lookup->bind_param('ss', $houseCode, $residentName);
        $lookup->execute();
        $result = $lookup->get_result();
        $user = $result->num_rows === 1 ? $result->fetch_assoc() : null;
        if ($user && hash_equals((string) $user['access_password'], $housePassword)) {
            apiRespond(200, 'Authentication successful.', [
                'token_type' => 'Bearer',
                'expires_in' => 3600,
                'access_token' => apiCreateToken($user),
                'user' => [
                    'id' => (int) $user['id'],
                    'name' => (string) $user['full_name'],
                    'role' => 'resident',
                ],
            ]);
        }
    }

    apiRespond(401, 'Invalid credentials.');
}

$auth = apiAuthenticate();

if ($resource === 'me' && $method === 'GET') {
    $lookup = $conn->prepare(
        'SELECT id, full_name, email, role, resident_id, purok, mobile_number
         FROM users WHERE id = ? LIMIT 1'
    );
    $lookup->bind_param('i', $auth['id']);
    $lookup->execute();
    $user = $lookup->get_result()->fetch_assoc();
    if (!$user) {
        apiRespond(404, 'Authenticated user was not found.');
    }

    apiRespond(200, 'Profile retrieved.', [
        'user' => [
            'id' => (int) $user['id'],
            'full_name' => (string) $user['full_name'],
            'role' => (string) $user['role'],
            'resident_id' => (string) ($user['resident_id'] ?? ''),
            'purok' => (string) $user['purok'],
        ],
    ]);
}

if ($resource === 'residents') {
    apiRequireRole($auth, ['admin']);

    if ($method === 'GET' && $id !== null) {
        $lookup = $conn->prepare(
            'SELECT id, full_name, resident_id, purok,
                    profile_purok, years_residency, voter_status
             FROM users WHERE id = ? AND role = \'resident\' LIMIT 1'
        );
        $lookup->bind_param('i', $id);
        $lookup->execute();
        $resident = $lookup->get_result()->fetch_assoc();
        if (!$resident) {
            apiRespond(404, 'Resident was not found.');
        }
        apiRespond(200, 'Resident retrieved.', ['resident' => $resident]);
    }

    if ($method === 'GET') {
        $search = trim((string) ($_GET['search'] ?? ''));
        $limit = filter_var($_GET['limit'] ?? 50, FILTER_VALIDATE_INT);
        $limit = $limit === false ? 50 : max(1, min($limit, 100));
        $offset = filter_var($_GET['offset'] ?? 0, FILTER_VALIDATE_INT);
        $offset = $offset === false ? 0 : max(0, $offset);

        if ($search !== '') {
            $like = '%' . $search . '%';
            $query = $conn->prepare(
                'SELECT id, full_name, resident_id, purok
                 FROM users
                 WHERE role = \'resident\' AND (full_name LIKE ? OR resident_id LIKE ?)
                 ORDER BY full_name ASC LIMIT ? OFFSET ?'
            );
            $query->bind_param('ssii', $like, $like, $limit, $offset);
        } else {
            $query = $conn->prepare(
                'SELECT id, full_name, resident_id, purok
                 FROM users WHERE role = \'resident\'
                 ORDER BY full_name ASC LIMIT ? OFFSET ?'
            );
            $query->bind_param('ii', $limit, $offset);
        }
        $query->execute();
        $result = $query->get_result();
        $residents = [];
        while ($row = $result->fetch_assoc()) {
            $residents[] = $row;
        }
        apiRespond(200, 'Residents retrieved.', ['count' => count($residents), 'residents' => $residents]);
    }
}

if ($resource === 'requests') {
    if ($method === 'GET' && $id !== null) {
        $query = $conn->prepare(
            'SELECT id, resident_name, resident_id, purok, document_type, copies, purpose,
                    fee, status, request_date, claim_date, released_at
             FROM document_requests WHERE id = ? LIMIT 1'
        );
        $query->bind_param('i', $id);
        $query->execute();
        $request = $query->get_result()->fetch_assoc();
        if (!$request) {
            apiRespond(404, 'Document request was not found.');
        }
        if ($auth['role'] !== 'admin' && (string) $request['resident_id'] !== $auth['resident_id']) {
            apiRespond(403, 'You are not authorized to view this document request.');
        }
        apiRespond(200, 'Document request retrieved.', ['request' => $request]);
    }

    if ($method === 'GET') {
        $status = trim((string) ($_GET['status'] ?? ''));
        $limit = filter_var($_GET['limit'] ?? 50, FILTER_VALIDATE_INT);
        $limit = $limit === false ? 50 : max(1, min($limit, 100));
        $offset = filter_var($_GET['offset'] ?? 0, FILTER_VALIDATE_INT);
        $offset = $offset === false ? 0 : max(0, $offset);

        if ($auth['role'] === 'resident') {
            if ($status !== '') {
                $query = $conn->prepare(
                    'SELECT id, resident_name, resident_id, purok, document_type, copies, purpose,
                            fee, status, request_date, claim_date, released_at
                     FROM document_requests
                     WHERE resident_id = ? AND status = ?
                     ORDER BY request_date DESC, id DESC LIMIT ? OFFSET ?'
                );
                $query->bind_param('ssii', $auth['resident_id'], $status, $limit, $offset);
            } else {
                $query = $conn->prepare(
                    'SELECT id, resident_name, resident_id, purok, document_type, copies, purpose,
                            fee, status, request_date, claim_date, released_at
                     FROM document_requests
                     WHERE resident_id = ?
                     ORDER BY request_date DESC, id DESC LIMIT ? OFFSET ?'
                );
                $query->bind_param('sii', $auth['resident_id'], $limit, $offset);
            }
        } elseif ($status !== '') {
            $query = $conn->prepare(
                'SELECT id, resident_name, resident_id, purok, document_type, copies, purpose,
                        fee, status, request_date, claim_date, released_at
                 FROM document_requests
                 WHERE status = ?
                 ORDER BY request_date DESC, id DESC LIMIT ? OFFSET ?'
            );
            $query->bind_param('sii', $status, $limit, $offset);
        } else {
            $query = $conn->prepare(
                'SELECT id, resident_name, resident_id, purok, document_type, copies, purpose,
                        fee, status, request_date, claim_date, released_at
                 FROM document_requests
                 ORDER BY request_date DESC, id DESC LIMIT ? OFFSET ?'
            );
            $query->bind_param('ii', $limit, $offset);
        }
        $query->execute();
        $result = $query->get_result();
        $requests = [];
        while ($row = $result->fetch_assoc()) {
            $requests[] = $row;
        }
        apiRespond(200, 'Document requests retrieved.', ['count' => count($requests), 'requests' => $requests]);
    }

    if ($method === 'POST') {
        apiRequireRole($auth, ['resident']);
        $input = apiReadJson();
        $documentType = trim((string) ($input['document_type'] ?? ''));
        $copies = filter_var($input['copies'] ?? 1, FILTER_VALIDATE_INT);
        $purok = trim((string) ($input['purok'] ?? ''));
        $purpose = trim((string) ($input['purpose'] ?? ''));
        $claimDateValue = trim((string) ($input['claim_date'] ?? ''));

        if ($copies === false || $copies < 1 || $copies > 10) {
            apiRespond(422, 'Copies must be between 1 and 10.');
        }
        if (!preg_match('/^Purok [1-6](?: - Baybay)?$/i', $purok)) {
            apiRespond(422, 'A valid Purok is required.');
        }
        if ($purpose === '' || strlen($purpose) > 255) {
            apiRespond(422, 'Purpose must be 1 to 255 characters.');
        }

        $claimDate = DateTime::createFromFormat('!Y-m-d', $claimDateValue);
        $dateErrors = DateTime::getLastErrors();
        if (
            !$claimDate
            || ($dateErrors !== false && ($dateErrors['warning_count'] || $dateErrors['error_count']))
            || $claimDate->format('Y-m-d') !== $claimDateValue
            || $claimDateValue < date('Y-m-d')
        ) {
            apiRespond(422, 'Claim date must be today or a future valid date.');
        }

        try {
            $catalog = get_document_fee_catalog($conn);
        } catch (Throwable $error) {
            error_log('Unable to load document fee catalog for API: ' . $error->getMessage());
            apiRespond(500, 'The document fee catalog is unavailable.');
        }
        $catalogName = null;
        foreach ($catalog as $name => $price) {
            if (strcasecmp($name, $documentType) === 0) {
                $catalogName = $name;
                break;
            }
        }
        if ($catalogName === null) {
            apiRespond(422, 'A valid document type is required.');
        }

        $residentLookup = $conn->prepare(
            'SELECT full_name, resident_id FROM users WHERE id = ? AND role = \'resident\' LIMIT 1'
        );
        $residentLookup->bind_param('i', $auth['id']);
        $residentLookup->execute();
        $resident = $residentLookup->get_result()->fetch_assoc();
        if (!$resident) {
            apiRespond(404, 'Resident account was not found.');
        }

        $feeCents = (int) round((float) $catalog[$catalogName] * 100);
        $fee = number_format(($feeCents * $copies) / 100, 2, '.', '');
        $insert = $conn->prepare(
            "INSERT INTO document_requests
                (resident_name, resident_id, purok, document_type, copies, purpose, fee, status, claim_date)
             VALUES (?, ?, ?, ?, ?, ?, ?, 'New', ?)"
        );
        $insert->bind_param(
            'ssssisss',
            $resident['full_name'],
            $resident['resident_id'],
            $purok,
            $catalogName,
            $copies,
            $purpose,
            $fee,
            $claimDateValue
        );
        $insert->execute();
        apiRespond(201, 'Document request submitted.', [
            'request_id' => (int) $conn->insert_id,
            'fee' => $fee,
        ]);
    }

    if (($method === 'PATCH' || $method === 'PUT') && $id !== null) {
        apiRequireRole($auth, ['admin']);
        $input = apiReadJson();
        $validStatuses = ['New', 'In Review', 'For Payment', 'Processing', 'Ready', 'Released', 'Rejected'];
        $status = trim((string) ($input['status'] ?? ''));
        if (!in_array($status, $validStatuses, true)) {
            apiRespond(422, 'A valid request status is required.');
        }

        $lookup = $conn->prepare(
            'SELECT resident_id, resident_name, document_type, status FROM document_requests WHERE id = ? FOR UPDATE'
        );
        $lookup->bind_param('i', $id);
        $conn->begin_transaction();
        $lookup->execute();
        $request = $lookup->get_result()->fetch_assoc();
        if (!$request) {
            $conn->rollback();
            apiRespond(404, 'Document request was not found.');
        }

        $update = $conn->prepare(
            "UPDATE document_requests
             SET status = ?,
                 released_at = CASE WHEN ? = 'Released' THEN COALESCE(released_at, CURRENT_TIMESTAMP) ELSE NULL END
             WHERE id = ?"
        );
        $update->bind_param('ssi', $status, $status, $id);
        $update->execute();
        $conn->commit();

        apiRespond(200, 'Document request status updated.', [
            'request_id' => $id,
            'status' => $status,
        ]);
    }
}

if ($resource === 'appointments') {
    if ($method === 'GET') {
        if ($auth['role'] === 'admin') {
            $query = $conn->query(
                'SELECT a.id, a.appointment_ref, a.office, a.purpose, a.appointment_date,
                        a.appointment_time, a.status, u.full_name, u.resident_id
                 FROM appointments a
                 INNER JOIN users u ON u.id = a.resident_user_id
                 ORDER BY a.appointment_date DESC, a.appointment_time DESC, a.id DESC
                 LIMIT 100'
            );
        } else {
            $query = $conn->prepare(
                'SELECT a.id, a.appointment_ref, a.office, a.purpose, a.appointment_date,
                        a.appointment_time, a.status
                 FROM appointments a
                 WHERE a.resident_user_id = ?
                 ORDER BY a.appointment_date DESC, a.appointment_time DESC, a.id DESC'
            );
            $query->bind_param('i', $auth['id']);
            $query->execute();
            $query = $query->get_result();
        }
        $appointments = [];
        while ($row = $query->fetch_assoc()) {
            $appointments[] = $row;
        }
        apiRespond(200, 'Appointments retrieved.', ['count' => count($appointments), 'appointments' => $appointments]);
    }
}

if ($resource === 'dashboard' && $method === 'GET') {
    apiRequireRole($auth, ['admin']);
    $summary = $conn->query(
        "SELECT
            (SELECT COUNT(*) FROM users WHERE role = 'resident') AS residents,
            (SELECT COUNT(*) FROM document_requests WHERE status IN ('New','In Review','For Payment','Processing','Ready','Pending')) AS pending_requests,
            (SELECT COUNT(*) FROM document_requests WHERE status = 'Ready') AS for_release,
            (SELECT COUNT(*) FROM document_requests WHERE status = 'Released') AS released_requests,
            (SELECT COUNT(*) FROM appointments WHERE status IN ('Pending Review','Confirmed')) AS active_appointments"
    )->fetch_assoc();
    apiRespond(200, 'Dashboard summary retrieved.', ['dashboard' => $summary]);
}

apiRespond(404, 'API endpoint was not found.');
