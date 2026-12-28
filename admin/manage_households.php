<?php
session_start();

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header('Location: ../public/index.php');
    exit();
}

require '../database/db.php';
require_once '../database/household_helpers.php';

if (empty($_SESSION['admin_csrf_token'])) {
    $_SESSION['admin_csrf_token'] = bin2hex(random_bytes(32));
}

$notice = (string) ($_SESSION['household_notice'] ?? '');
$notice_is_error = (bool) ($_SESSION['household_notice_is_error'] ?? false);
unset($_SESSION['household_notice'], $_SESSION['household_notice_is_error']);
$redirect_household_id = filter_var(
    $_POST['household_filter'] ?? $_GET['household'] ?? null,
    FILTER_VALIDATE_INT
);
if (!$redirect_household_id || $redirect_household_id < 0) {
    $redirect_household_id = 0;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    $csrf_token = (string) ($_POST['csrf_token'] ?? '');

    if (
        empty($_SESSION['admin_csrf_token'])
        || !hash_equals($_SESSION['admin_csrf_token'], $csrf_token)
    ) {
        $_SESSION['household_notice'] = 'Your session expired. Refresh the page and try again.';
        $_SESSION['household_notice_is_error'] = true;
    } else {
        $transaction_started = false;

        try {
            if ($action === 'create_household') {
                $household_name = trim((string) ($_POST['household_name'] ?? ''));
                $address = trim((string) ($_POST['address'] ?? ''));

                if (
                    $household_name === ''
                    || strlen($household_name) > 150
                    || $address === ''
                    || strlen($address) > 255
                ) {
                    throw new InvalidArgumentException('Enter a household name and address within the listed character limits.');
                }

                $create_lock_name = 'hh-create-' . substr(
                    hash('sha256', strtolower($household_name) . "\0" . strtolower($address)),
                    0,
                    48
                );
                $create_lock = $conn->prepare('SELECT GET_LOCK(?, 10) AS acquired');
                $create_lock->bind_param('s', $create_lock_name);
                $create_lock->execute();
                if ((int) $create_lock->get_result()->fetch_assoc()['acquired'] !== 1) {
                    throw new RuntimeException('Household creation is busy. Please try again.');
                }

                try {
                    $duplicate_lookup = $conn->prepare(
                        'SELECT h.id FROM households h
                         WHERE h.household_name = ? AND h.address = ?
                           AND (
                               EXISTS (
                                   SELECT 1 FROM household_codes hc WHERE hc.household_id = h.id
                               )
                               OR EXISTS (
                                   SELECT 1 FROM users u WHERE u.household_id = h.id
                               )
                           )
                         LIMIT 1'
                    );
                    $duplicate_lookup->bind_param('ss', $household_name, $address);
                    $duplicate_lookup->execute();
                    if ($duplicate_lookup->get_result()->fetch_assoc()) {
                        throw new InvalidArgumentException(
                            'A household with this name and address already exists. Its code remains in the list.'
                        );
                    }

                    $conn->begin_transaction();
                    $transaction_started = true;
                    $legacy_code = '';
                    $household_created = false;

                    for ($attempt = 0; $attempt < 5; $attempt++) {
                        $legacy_code = 'HH-' . strtoupper(bin2hex(random_bytes(5)));
                        try {
                            $create_household = $conn->prepare(
                                'INSERT INTO households
                                    (household_name, house_code, address, purok_zone)
                                 VALUES (?, ?, ?, \'Not specified\')'
                            );
                            $create_household->bind_param(
                                'sss',
                                $household_name,
                                $legacy_code,
                                $address
                            );
                            $create_household->execute();
                            $household_created = true;
                            break;
                        } catch (mysqli_sql_exception $error) {
                            if ($error->getCode() !== 1062) {
                                throw $error;
                            }
                        }
                    }

                    if (!$household_created) {
                        throw new RuntimeException('Unable to create the household record.');
                    }

                    $household_id = (int) $conn->insert_id;
                    create_household_code_batch(
                        $conn,
                        $household_id,
                        1,
                        HOUSEHOLD_CODES_PER_HOUSEHOLD
                    );
                    $conn->commit();
                    $transaction_started = false;
                    $_SESSION['household_notice'] = 'Household created with 1 shared code and password.';
                    $_SESSION['household_notice_is_error'] = false;
                    $redirect_household_id = 0;
                } finally {
                    $release_lock = $conn->prepare('SELECT RELEASE_LOCK(?)');
                    $release_lock->bind_param('s', $create_lock_name);
                    $release_lock->execute();
                }
            } elseif (in_array($action, ['update_household', 'delete_household'], true)) {
                $household_id = filter_var($_POST['household_id'] ?? null, FILTER_VALIDATE_INT);
                if (!$household_id || $household_id < 1) {
                    throw new InvalidArgumentException('Select a valid household.');
                }

                $household_name = trim((string) ($_POST['household_name'] ?? ''));
                $address = trim((string) ($_POST['address'] ?? ''));
                if (
                    $action === 'update_household'
                    && (
                        $household_name === ''
                        || strlen($household_name) > 150
                        || $address === ''
                        || strlen($address) > 255
                    )
                ) {
                    throw new InvalidArgumentException('Enter a household name and address within the listed character limits.');
                }

                $conn->begin_transaction();
                $transaction_started = true;
                $household_lock = $conn->prepare(
                    'SELECT id FROM households WHERE id = ? FOR UPDATE'
                );
                $household_lock->bind_param('i', $household_id);
                $household_lock->execute();
                if (!$household_lock->get_result()->fetch_assoc()) {
                    throw new RuntimeException('The household no longer exists.');
                }

                if ($action === 'update_household') {
                    $update_household = $conn->prepare(
                        'UPDATE households SET household_name = ?, address = ? WHERE id = ?'
                    );
                    $update_household->bind_param('ssi', $household_name, $address, $household_id);
                    $update_household->execute();
                    $_SESSION['household_notice'] = 'Household details updated.';
                } else {
                    $member_lookup = $conn->prepare(
                        'SELECT id FROM users
                         WHERE household_id = ?
                            OR household_code_id IN (
                                SELECT id FROM household_codes WHERE household_id = ?
                            )
                         LIMIT 1
                         FOR UPDATE'
                    );
                    $member_lookup->bind_param('ii', $household_id, $household_id);
                    $member_lookup->execute();
                    if ($member_lookup->get_result()->fetch_assoc()) {
                        throw new InvalidArgumentException(
                            'Reset every Used code to Available before deleting this household.'
                        );
                    }

                    $delete_household = $conn->prepare('DELETE FROM households WHERE id = ?');
                    $delete_household->bind_param('i', $household_id);
                    $delete_household->execute();
                    if ($delete_household->affected_rows !== 1) {
                        throw new RuntimeException('The household could not be deleted.');
                    }
                    $_SESSION['household_notice'] = 'Household and its Available codes deleted.';
                    $redirect_household_id = 0;
                }
                $_SESSION['household_notice_is_error'] = false;
                $conn->commit();
                $transaction_started = false;
                if ($action === 'update_household') {
                    $redirect_household_id = $household_id;
                }
            } elseif (in_array($action, ['reset_code', 'regenerate_password', 'delete_code'], true)) {
                $code_id = filter_var($_POST['code_id'] ?? null, FILTER_VALIDATE_INT);
                if (!$code_id || $code_id < 1) {
                    throw new InvalidArgumentException('Select a valid household code.');
                }
                if (
                    $action === 'delete_code'
                    && strtoupper(trim((string) ($_POST['confirm_delete'] ?? ''))) !== 'DELETE'
                ) {
                    throw new InvalidArgumentException('Type DELETE to confirm deleting this code.');
                }

                $household_lookup = $conn->prepare(
                    'SELECT household_id FROM household_codes WHERE id = ?'
                );
                $household_lookup->bind_param('i', $code_id);
                $household_lookup->execute();
                $code_household = $household_lookup->get_result()->fetch_assoc();
                if (!$code_household) {
                    throw new RuntimeException('The household code no longer exists.');
                }
                $household_id = (int) $code_household['household_id'];

                $conn->begin_transaction();
                $transaction_started = true;
                $household_lock = $conn->prepare(
                    'SELECT id FROM households WHERE id = ? FOR UPDATE'
                );
                $household_lock->bind_param('i', $household_id);
                $household_lock->execute();
                if (!$household_lock->get_result()->fetch_assoc()) {
                    throw new RuntimeException('The household no longer exists.');
                }

                $code_lock = $conn->prepare(
                    'SELECT id, code_number
                     FROM household_codes
                     WHERE id = ? AND household_id = ?
                     FOR UPDATE'
                );
                $code_lock->bind_param('ii', $code_id, $household_id);
                $code_lock->execute();
                $code = $code_lock->get_result()->fetch_assoc();
                if (!$code) {
                    throw new RuntimeException('The household code no longer exists.');
                }

                $household_deleted = false;
                if ($action === 'reset_code') {
                    $reset = $conn->prepare(
                        'UPDATE users
                         SET household_id = NULL, household_code_id = NULL
                         WHERE household_code_id = ?'
                    );
                    $reset->bind_param('i', $code_id);
                    $reset->execute();

                    if ($reset->affected_rows > 0) {
                        $_SESSION['household_notice'] = 'Code reset to Available. All resident accounts using it remain active but are no longer linked to this household.';
                    } else {
                        $_SESSION['household_notice'] = 'This code is already Available.';
                    }
                    $_SESSION['household_notice_is_error'] = false;
                } elseif ($action === 'regenerate_password') {
                    $access_password = generate_household_access_password();
                    $regenerate = $conn->prepare(
                        'UPDATE household_codes SET access_password = ? WHERE id = ?'
                    );
                    $regenerate->bind_param('si', $access_password, $code_id);
                    $regenerate->execute();
                    $_SESSION['household_notice'] = 'Household password regenerated.';
                    $_SESSION['household_notice_is_error'] = false;
                } else {
                    $used_by_query = $conn->prepare(
                        'SELECT id FROM users WHERE household_code_id = ? FOR UPDATE'
                    );
                    $used_by_query->bind_param('i', $code_id);
                    $used_by_query->execute();
                    if ($used_by_query->get_result()->fetch_assoc()) {
                        throw new InvalidArgumentException('Reset this In Use code to Available before deleting it.');
                    }

                    $delete_code = $conn->prepare(
                        'DELETE FROM household_codes WHERE id = ?'
                    );
                    $delete_code->bind_param('i', $code_id);
                    $delete_code->execute();
                    if ($delete_code->affected_rows !== 1) {
                        throw new RuntimeException('The household code could not be deleted.');
                    }

                    $remaining_codes_query = $conn->prepare(
                        'SELECT COUNT(*) AS remaining_codes
                         FROM household_codes
                         WHERE household_id = ?'
                    );
                    $remaining_codes_query->bind_param('i', $household_id);
                    $remaining_codes_query->execute();
                    $remaining_codes = (int) $remaining_codes_query
                        ->get_result()
                        ->fetch_assoc()['remaining_codes'];

                    if ($remaining_codes === 0) {
                        $member_lookup = $conn->prepare(
                            'SELECT id FROM users
                             WHERE household_id = ?
                                OR household_code_id IN (
                                    SELECT id FROM household_codes WHERE household_id = ?
                                )
                             LIMIT 1
                             FOR UPDATE'
                        );
                        $member_lookup->bind_param('ii', $household_id, $household_id);
                        $member_lookup->execute();
                        if ($member_lookup->get_result()->fetch_assoc()) {
                            throw new InvalidArgumentException(
                                'Reset or remove the household members before deleting its last code.'
                            );
                        }

                        $delete_household = $conn->prepare('DELETE FROM households WHERE id = ?');
                        $delete_household->bind_param('i', $household_id);
                        $delete_household->execute();
                        if ($delete_household->affected_rows !== 1) {
                            throw new RuntimeException('The empty household could not be deleted.');
                        }
                        $household_deleted = true;
                        $_SESSION['household_notice'] = 'Code and household deleted. The household was removed from the list.';
                    } else {
                        $_SESSION['household_notice'] = 'Code deleted.';
                    }
                    $_SESSION['household_notice_is_error'] = false;
                }

                $conn->commit();
                $transaction_started = false;
                $redirect_household_id = $household_deleted ? 0 : $household_id;
            } else {
                throw new InvalidArgumentException('Select a valid household action.');
            }
        } catch (Throwable $error) {
            if ($transaction_started) {
                $conn->rollback();
            }
            if ($error instanceof InvalidArgumentException) {
                $_SESSION['household_notice'] = $error->getMessage();
            } else {
                error_log('Unable to manage household codes: ' . $error->getMessage());
                $_SESSION['household_notice'] = 'The household change could not be completed. Please try again.';
            }
            $_SESSION['household_notice_is_error'] = true;
        }
    }

    $redirect = 'manage_households.php';
    if ($redirect_household_id > 0) {
        $redirect .= '?household=' . $redirect_household_id;
    }
    header('Location: ' . $redirect);
    exit();
}

ensure_household_code_batches($conn);

$households = [];
$households_result = $conn->query(
    'SELECT h.id, h.household_name, h.address, MIN(hc.house_code) AS house_code
     FROM households h
     INNER JOIN household_codes hc ON hc.household_id = h.id
     GROUP BY h.id, h.household_name, h.address
     ORDER BY h.household_name, h.id'
);
while ($row = $households_result->fetch_assoc()) {
    $households[] = $row;
}

$codes = [];
$codes_result = $conn->query(
    'SELECT h.id AS household_id, h.household_name, h.address,
            hc.id AS code_id, hc.code_number, hc.house_code, hc.access_password,
            COALESCE(m.member_count, 0) AS used_by_user_count,
            m.member_names AS used_by_names
     FROM households h
     INNER JOIN household_codes hc ON hc.household_id = h.id
     LEFT JOIN (
         SELECT household_code_id, COUNT(*) AS member_count,
                GROUP_CONCAT(full_name ORDER BY full_name SEPARATOR \', \') AS member_names
         FROM users
         WHERE household_code_id IS NOT NULL
         GROUP BY household_code_id
     ) m ON m.household_code_id = hc.id
     ORDER BY h.household_name, h.id, hc.code_number'
);
while ($row = $codes_result->fetch_assoc()) {
    $codes[] = $row;
}

$escape = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Manage Households - E-Serbisyo Baybay</title>
    <style>
        * { box-sizing: border-box; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        body { margin: 0; padding: 28px; background: #eff6ff; color: #172554; }
        main { width: min(1500px, 100%); margin: 0 auto; }
        .page-heading { display: flex; justify-content: space-between; align-items: center; gap: 16px; margin-bottom: 8px; }
        h1 { margin: 0; font-size: 28px; color: #1e3a8a; }
        h2 { margin: 0 0 12px; font-size: 19px; color: #1e3a8a; }
        .subtitle { margin: 0 0 20px; color: #475569; }
        .back-link { color: #1d4ed8; font-weight: 700; text-decoration: none; }
        .panel { margin-bottom: 18px; padding: 18px; background: #fff; border: 1px solid #bfdbfe; border-radius: 14px; box-shadow: 0 3px 12px rgba(30, 64, 175, 0.06); }
        .notice { margin: 0 0 18px; padding: 12px 14px; border-radius: 9px; font-weight: 700; }
        .notice.success { background: #dcfce7; color: #166534; }
        .notice.error { background: #fee2e2; color: #991b1b; }
        .toolbar { display: flex; flex-wrap: wrap; align-items: end; gap: 12px; }
        .field { display: grid; gap: 6px; min-width: 190px; color: #334155; font-size: 13px; font-weight: 700; }
        .field input, .field select { width: 100%; min-width: 0; height: 40px; padding: 8px 10px; border: 1px solid #bfdbfe; border-radius: 8px; background: #fff; color: #172554; font-size: 14px; }
        .search-field { flex: 1 1 260px; }
        button, .button, summary.button { display: inline-flex; align-items: center; justify-content: center; min-height: 38px; padding: 8px 13px; border: 1px solid #1d4ed8; border-radius: 8px; background: #2563eb; color: #fff; font-weight: 750; cursor: pointer; text-decoration: none; white-space: nowrap; }
        button:hover, .button:hover, summary.button:hover { background: #1d4ed8; }
        button:disabled { cursor: not-allowed; opacity: .48; }
        .button-light { border-color: #bfdbfe; background: #eff6ff; color: #1e40af; }
        .button-light:hover { background: #dbeafe; }
        .button-danger { border-color: #fecaca; background: #fff1f2; color: #b91c1c; }
        .button-danger:hover { background: #fee2e2; }
        .filter-buttons { display: flex; flex-wrap: wrap; gap: 6px; }
        .filter-buttons button { min-height: 36px; border-color: #bfdbfe; background: #fff; color: #1e40af; }
        .filter-buttons button[aria-pressed="true"] { border-color: #1d4ed8; background: #1d4ed8; color: #fff; }
        .create-details { position: relative; }
        .create-details summary { list-style: none; }
        .create-details summary::-webkit-details-marker { display: none; }
        .create-form { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; margin-top: 14px; padding: 16px; border: 1px solid #bfdbfe; border-radius: 10px; background: #f8fbff; }
        .create-form .field { min-width: 0; }
        .create-form .form-actions { display: flex; align-items: end; }
        .household-settings-form { grid-template-columns: 1fr; }
        .household-edit-form { display: grid; grid-column: 1 / -1; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; }
        .household-edit-form .field { min-width: 0; }
        .household-delete-form { display: flex; justify-content: flex-end; }
        .codes-summary { margin: 0 0 12px; color: #475569; font-size: 13px; }
        .table-wrap { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; text-align: left; }
        th, td { padding: 10px 9px; border-bottom: 1px solid #dbeafe; vertical-align: middle; }
        th { position: sticky; top: 0; z-index: 1; background: #dbeafe; color: #1e3a8a; font-size: 11px; text-transform: uppercase; letter-spacing: .04em; }
        td { color: #1e293b; font-size: 13px; }
        tbody tr:hover { background: #f8fbff; }
        code { color: #1d4ed8; font-size: 12px; font-weight: 800; white-space: nowrap; }
        .status { display: inline-block; padding: 4px 9px; border-radius: 999px; font-size: 11px; font-weight: 800; }
        .status.used { background: #dbeafe; color: #1e40af; }
        .status.available { background: #dcfce7; color: #166534; }
        .password-cell { min-width: 145px; font-family: Consolas, monospace; font-weight: 700; letter-spacing: .04em; }
        .password-clear[hidden] { display: none; }
        .actions { display: flex; flex-wrap: wrap; gap: 5px; min-width: 240px; }
        .actions button { min-height: 31px; padding: 5px 8px; font-size: 11px; }
        .muted { color: #64748b; }
        .empty-state { padding: 24px; text-align: center; color: #64748b; }
        @media (max-width: 760px) {
            body { padding: 16px 10px; }
            .page-heading { align-items: flex-start; flex-direction: column; }
            .panel { padding: 13px; }
            .toolbar { align-items: stretch; }
            .field { width: 100%; }
            .create-form { grid-template-columns: 1fr; }
            .household-edit-form { grid-template-columns: 1fr; }
            .codes-table thead { display: none; }
            .codes-table, .codes-table tbody, .codes-table tr, .codes-table td { display: block; width: 100%; }
            .codes-table tr { margin-bottom: 12px; padding: 8px; border: 1px solid #bfdbfe; border-radius: 10px; background: #fff; }
            .codes-table td { display: grid; grid-template-columns: minmax(100px, 36%) minmax(0, 1fr); gap: 8px; padding: 7px 4px; border-bottom: 1px solid #eff6ff; overflow-wrap: anywhere; }
            .codes-table td:last-child { border-bottom: 0; }
            .codes-table td::before { content: attr(data-label); color: #475569; font-size: 10px; font-weight: 800; text-transform: uppercase; }
            .actions { min-width: 0; }
        }
        @media print {
            body { padding: 0; background: #fff; color: #000; }
            main { width: 100%; }
            .back-link, .toolbar-panel, .create-details, .actions, .codes-summary { display: none !important; }
            .panel { padding: 0; border: 0; box-shadow: none; }
            h1 { margin-bottom: 12px; color: #000; }
            .table-wrap { overflow: visible; }
            .codes-table { display: table; width: 100%; font-size: 9px; }
            .codes-table thead { display: table-header-group; }
            .codes-table tbody { display: table-row-group; }
            .codes-table tr { display: table-row; page-break-inside: avoid; }
            .codes-table th, .codes-table td { display: table-cell; padding: 5px 4px; color: #000; }
            .codes-table td::before { display: none; }
            .password-mask { display: none !important; }
            .password-clear[hidden] { display: inline !important; }
            .status { border: 1px solid #777; background: #fff !important; color: #000 !important; }
        }
    </style>
</head>
<body>
    <main>
        <div class="page-heading">
            <h1>Manage Households</h1>
            <a class="back-link" href="admin_dashboard.php">Back to dashboard</a>
        </div>
        <p class="subtitle">Each household has a shared registration code and password. Family members can register with the same code; each resident needs a unique full name.</p>

        <?php if ($notice !== ''): ?>
            <p class="notice <?php echo $notice_is_error ? 'error' : 'success'; ?>" role="status"><?php echo $escape($notice); ?></p>
        <?php endif; ?>

        <section class="panel toolbar-panel">
            <div class="toolbar">
                <details class="create-details">
                    <summary class="button">Create New Household</summary>
                    <form class="create-form" method="post" action="manage_households.php">
                        <input type="hidden" name="csrf_token" value="<?php echo $escape($_SESSION['admin_csrf_token']); ?>">
                        <input type="hidden" name="action" value="create_household">
                        <label class="field">
                            Household Name
                            <input name="household_name" type="text" maxlength="150" placeholder="Dela Cruz Family" required>
                        </label>
                        <label class="field">
                            Address
                            <input name="address" type="text" maxlength="255" required>
                        </label>
                        <div class="form-actions">
                            <button type="submit">Generate Shared Code</button>
                        </div>
                    </form>
                </details>

                <details class="create-details" id="household-settings" hidden>
                    <summary class="button button-light">Household Settings</summary>
                    <div class="create-form household-settings-form">
                        <form class="household-edit-form" method="post" action="manage_households.php">
                            <input type="hidden" name="csrf_token" value="<?php echo $escape($_SESSION['admin_csrf_token']); ?>">
                            <input type="hidden" name="action" value="update_household">
                            <input type="hidden" name="household_id" value="">
                            <input type="hidden" name="household_filter" value="">
                            <label class="field">
                                Household Name
                                <input name="household_name" type="text" maxlength="150" required>
                            </label>
                            <label class="field">
                                Address
                                <input name="address" type="text" maxlength="255" required>
                            </label>
                            <div class="form-actions">
                                <button type="submit">Save Household Details</button>
                            </div>
                        </form>
                        <form class="household-delete-form" method="post" action="manage_households.php" onsubmit="return confirm('Delete this household and all its Available codes? Reset all Used codes first.');">
                            <input type="hidden" name="csrf_token" value="<?php echo $escape($_SESSION['admin_csrf_token']); ?>">
                            <input type="hidden" name="action" value="delete_household">
                            <input type="hidden" name="household_id" value="">
                            <input type="hidden" name="household_filter" value="">
                            <button class="button-danger" type="submit">Delete Household</button>
                        </form>
                    </div>
                </details>

                <label class="field">
                    Filter by Household
                    <select id="household-filter">
                        <option value="all">All Households</option>
                        <?php foreach ($households as $household): ?>
                            <option
                                value="<?php echo (int) $household['id']; ?>"
                                data-household-name="<?php echo $escape($household['household_name']); ?>"
                                data-address="<?php echo $escape($household['address']); ?>"
                                <?php echo $redirect_household_id === (int) $household['id'] ? 'selected' : ''; ?>
                            ><?php
                                $household_label = (string) $household['household_name'];
                                $household_label .= $household['house_code'] === null
                                    ? ' | No code'
                                    : ' | ' . (string) $household['house_code'];
                                echo $escape($household_label);
                            ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="field search-field">
                    Search code, password, or member
                    <input id="code-search" type="search" placeholder="Search household codes">
                </label>
                <div class="filter-buttons" role="group" aria-label="Filter codes by status">
                    <button type="button" class="status-filter" data-status="all" aria-pressed="true">All</button>
                    <button type="button" class="status-filter" data-status="available" aria-pressed="false">Available</button>
                    <button type="button" class="status-filter" data-status="used" aria-pressed="false">In Use</button>
                </div>
                <button type="button" class="button-light" id="toggle-passwords">Show Passwords</button>
                <button type="button" class="button-light" id="print-codes">Print Codes</button>
                <button type="button" class="button-light" id="download-codes">Download CSV</button>
            </div>
        </section>

        <section class="panel">
            <p class="codes-summary" id="visible-count"><?php echo count($codes); ?> codes</p>
            <?php if ($codes === []): ?>
                <p class="empty-state">No household codes to display. Create a new household to generate a code.</p>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="codes-table" id="codes-table">
                        <thead>
                            <tr>
                                <th>Household Name</th>
                                <th>House Code</th>
                                <th>Password</th>
                                <th>Status</th>
                                <th>Used By Member Name(s)</th>
                                <th>Address</th>
                                <th class="actions-heading">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($codes as $code): ?>
                                <?php
                                $is_used = (int) $code['used_by_user_count'] > 0;
                                $member_names = (string) ($code['used_by_names'] ?? '');
                                $status_name = $is_used ? 'In Use' : 'Available';
                                $search_text = strtolower(
                                    (string) $code['household_name'] . ' '
                                    . (string) $code['house_code'] . ' '
                                    . (string) $code['access_password'] . ' '
                                    . $member_names
                                );
                                ?>
                                <tr
                                    data-household-id="<?php echo (int) $code['household_id']; ?>"
                                    data-status="<?php echo $is_used ? 'used' : 'available'; ?>"
                                    data-search="<?php echo $escape($search_text); ?>"
                                    data-household-name="<?php echo $escape($code['household_name']); ?>"
                                    data-house-code="<?php echo $escape($code['house_code']); ?>"
                                    data-password="<?php echo $escape($code['access_password']); ?>"
                                    data-status-label="<?php echo $status_name; ?>"
                                    data-member-name="<?php echo $escape($member_names !== '' ? $member_names : '-'); ?>"
                                    data-address="<?php echo $escape($code['address']); ?>"
                                >
                                    <td data-label="Household Name"><?php echo $escape($code['household_name']); ?></td>
                                    <td data-label="House Code"><code><?php echo $escape($code['house_code']); ?></code></td>
                                    <td data-label="Password" class="password-cell">
                                        <span class="password-mask" aria-label="Password hidden">••••••••••••</span>
                                        <span class="password-clear" hidden><?php echo $escape($code['access_password']); ?></span>
                                    </td>
                                    <td data-label="Status"><span class="status <?php echo $is_used ? 'used' : 'available'; ?>"><?php echo $status_name; ?></span></td>
                                    <td data-label="Used By Member Name(s)"><?php echo $is_used ? $escape($member_names) : '-'; ?></td>
                                    <td data-label="Address"><?php echo $escape($code['address']); ?></td>
                                    <td data-label="Actions">
                                        <div class="actions">
                                            <form method="post" action="manage_households.php" onsubmit="return confirm('Reset this code and unlink every resident account using it?');">
                                                <input type="hidden" name="csrf_token" value="<?php echo $escape($_SESSION['admin_csrf_token']); ?>">
                                                <input type="hidden" name="action" value="reset_code">
                                                <input type="hidden" name="code_id" value="<?php echo (int) $code['code_id']; ?>">
                                                <input type="hidden" name="household_filter" value="<?php echo (int) $code['household_id']; ?>">
                                                <button class="button-light" type="submit"<?php echo $is_used ? '' : ' disabled'; ?>>Reset &amp; Unlink All</button>
                                            </form>
                                            <form method="post" action="manage_households.php">
                                                <input type="hidden" name="csrf_token" value="<?php echo $escape($_SESSION['admin_csrf_token']); ?>">
                                                <input type="hidden" name="action" value="regenerate_password">
                                                <input type="hidden" name="code_id" value="<?php echo (int) $code['code_id']; ?>">
                                                <input type="hidden" name="household_filter" value="<?php echo (int) $code['household_id']; ?>">
                                                <button class="button-light" type="submit">Regenerate Password</button>
                                            </form>
                                            <form method="post" action="manage_households.php" onsubmit="return confirmCodeDeletion(this);">
                                                <input type="hidden" name="csrf_token" value="<?php echo $escape($_SESSION['admin_csrf_token']); ?>">
                                                <input type="hidden" name="action" value="delete_code">
                                                <input type="hidden" name="code_id" value="<?php echo (int) $code['code_id']; ?>">
                                                <input type="hidden" name="household_filter" value="<?php echo (int) $code['household_id']; ?>">
                                                <input type="hidden" name="confirm_delete" value="">
                                                <button class="button-danger" type="submit"<?php echo $is_used ? ' disabled title="Reset the code first."' : ''; ?>>Delete Code</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <p class="empty-state" id="no-results" hidden>No codes match the selected filters.</p>
            <?php endif; ?>
        </section>
    </main>
    <script>
        function confirmCodeDeletion(form) {
            const confirmation = window.prompt('Type DELETE to permanently remove this code.');
            if (confirmation === null) return false;
            if (confirmation.trim().toUpperCase() !== 'DELETE') {
                window.alert('Code was not deleted. Type DELETE to confirm.');
                return false;
            }

            form.elements.confirm_delete.value = 'DELETE';
            return true;
        }

        const codeRows = Array.from(document.querySelectorAll('#codes-table tbody tr'));
        const householdFilter = document.getElementById('household-filter');
        const codeSearch = document.getElementById('code-search');
        const visibleCount = document.getElementById('visible-count');
        const noResults = document.getElementById('no-results');
        const householdSettings = document.getElementById('household-settings');
        let currentStatusFilter = 'all';
        let passwordsVisible = false;

        function applyCodeFilters() {
            const selectedHousehold = householdFilter ? householdFilter.value : 'all';
            const searchTerm = codeSearch ? codeSearch.value.trim().toLowerCase() : '';
            let visible = 0;

            codeRows.forEach(row => {
                const householdMatches = selectedHousehold === 'all' || row.dataset.householdId === selectedHousehold;
                const statusMatches = currentStatusFilter === 'all' || row.dataset.status === currentStatusFilter;
                const searchMatches = searchTerm === '' || row.dataset.search.includes(searchTerm);
                const isVisible = householdMatches && statusMatches && searchMatches;
                row.hidden = !isVisible;
                row.style.display = isVisible ? '' : 'none';
                if (isVisible) visible++;
            });

            if (visibleCount) visibleCount.textContent = `${visible} code${visible === 1 ? '' : 's'}`;
            if (noResults) noResults.hidden = visible !== 0;
        }

        document.querySelectorAll('.status-filter').forEach(button => {
            button.addEventListener('click', () => {
                currentStatusFilter = button.dataset.status;
                document.querySelectorAll('.status-filter').forEach(filterButton => {
                    filterButton.setAttribute('aria-pressed', String(filterButton === button));
                });
                applyCodeFilters();
            });
        });

        function updateHouseholdSettings() {
            if (!householdFilter || !householdSettings) return;
            const selectedHousehold = householdFilter.value;
            householdSettings.hidden = selectedHousehold === 'all';
            if (selectedHousehold === 'all') return;

            const option = householdFilter.options[householdFilter.selectedIndex];
            const editForm = householdSettings.querySelector('.household-edit-form');
            const deleteForm = householdSettings.querySelector('.household-delete-form');
            if (!option || !editForm || !deleteForm) return;

            editForm.elements.household_id.value = selectedHousehold;
            editForm.elements.household_filter.value = selectedHousehold;
            editForm.elements.household_name.value = option.dataset.householdName || '';
            editForm.elements.address.value = option.dataset.address || '';
            deleteForm.elements.household_id.value = selectedHousehold;
            deleteForm.elements.household_filter.value = selectedHousehold;
        }

        if (householdFilter) {
            householdFilter.addEventListener('change', () => {
                applyCodeFilters();
                updateHouseholdSettings();
            });
        }
        if (codeSearch) codeSearch.addEventListener('input', applyCodeFilters);

        const passwordToggle = document.getElementById('toggle-passwords');
        if (passwordToggle) {
            passwordToggle.addEventListener('click', () => {
                passwordsVisible = !passwordsVisible;
                document.querySelectorAll('.password-mask').forEach(mask => {
                    mask.hidden = passwordsVisible;
                });
                document.querySelectorAll('.password-clear').forEach(password => {
                    password.hidden = !passwordsVisible;
                });
                passwordToggle.textContent = passwordsVisible ? 'Hide Passwords' : 'Show Passwords';
            });
        }

        const printButton = document.getElementById('print-codes');
        if (printButton) printButton.addEventListener('click', () => window.print());

        function csvValue(value) {
            let safeValue = String(value).replace(/[\r\n]+/g, ' ');
            if (/^[\t ]*[=+\-@]/.test(safeValue)) safeValue = "'" + safeValue;
            return '"' + safeValue.replace(/"/g, '""') + '"';
        }

        const downloadButton = document.getElementById('download-codes');
        if (downloadButton) {
            downloadButton.addEventListener('click', () => {
                const headers = ['Household Name', 'House Code', 'Password', 'Status', 'Used By Member Names', 'Address'];
                const lines = [headers.map(csvValue).join(',')];
                codeRows.filter(row => !row.hidden).forEach(row => {
                    lines.push([
                        row.dataset.householdName,
                        row.dataset.houseCode,
                        row.dataset.password,
                        row.dataset.statusLabel,
                        row.dataset.memberName,
                        row.dataset.address
                    ].map(csvValue).join(','));
                });
                const blob = new Blob(['\uFEFF' + lines.join('\r\n')], { type: 'text/csv;charset=utf-8' });
                const link = document.createElement('a');
                const downloadUrl = URL.createObjectURL(blob);
                link.href = downloadUrl;
                link.download = 'household-codes.csv';
                link.click();
                window.setTimeout(() => URL.revokeObjectURL(downloadUrl), 1000);
            });
        }

        applyCodeFilters();
        updateHouseholdSettings();
    </script>
</body>
</html>
