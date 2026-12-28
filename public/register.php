<?php
session_start();
require __DIR__ . '/../database/db.php';

if (isset($_SESSION['role'])) {
    $dashboard = $_SESSION['role'] === 'admin'
        ? '../admin/admin_dashboard.php'
        : '../resident/dashboard.php';
    header('Location: ' . $dashboard);
    exit();
}

if (empty($_SESSION['auth_csrf_token'])) {
    $_SESSION['auth_csrf_token'] = bin2hex(random_bytes(32));
}

$error = '';
$account_type = (string) ($_GET['type'] ?? '');
$values = [
    'full_name' => '',
    'phone' => '',
    'house_code' => '',
];
$escape = static function (string $value): string {
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $account_type = (string) ($_POST['account_type'] ?? '');
}
if (!in_array($account_type, ['resident', 'admin'], true)) {
    $account_type = '';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $account_type === 'resident') {
    foreach (array_keys($values) as $field) {
        $values[$field] = trim((string) ($_POST[$field] ?? $values[$field]));
    }
    $values['house_code'] = strtoupper($values['house_code']);
    $household_password = trim((string) ($_POST['household_password'] ?? ''));
    $csrf_token = (string) ($_POST['csrf_token'] ?? '');

    if (
        empty($_SESSION['auth_csrf_token'])
        || !hash_equals($_SESSION['auth_csrf_token'], $csrf_token)
    ) {
        $error = 'Your session expired. Refresh the page and try again.';
    } elseif (
        $values['full_name'] === ''
        || strlen($values['full_name']) > 100
        || $values['phone'] === ''
        || strlen($values['phone']) > 30
    ) {
        $error = 'Enter a full name and phone number using the allowed length.';
    } elseif ($values['house_code'] === '' || strlen($values['house_code']) > 32) {
        $error = 'Enter a valid Household Code.';
    } elseif ($household_password === '' || strlen($household_password) > 64) {
        $error = 'Enter the Household Password provided by your admin.';
    } else {
        $transaction_started = false;

        try {
            $conn->begin_transaction();
            $transaction_started = true;

            $household_code_lookup = $conn->prepare(
                'SELECT id, household_id FROM household_codes WHERE house_code = ?'
            );
            $household_code_lookup->bind_param('s', $values['house_code']);
            $household_code_lookup->execute();
            $household_code_candidate = $household_code_lookup->get_result()->fetch_assoc();

            if (!$household_code_candidate) {
                $conn->rollback();
                $transaction_started = false;
                $error = 'Invalid Household Code. Please ask your Purok Leader or Admin for the correct code.';
            } else {
                $household_id = (int) $household_code_candidate['household_id'];
                $household_lock = $conn->prepare(
                    'SELECT id FROM households WHERE id = ? FOR UPDATE'
                );
                $household_lock->bind_param('i', $household_id);
                $household_lock->execute();

                if (!$household_lock->get_result()->fetch_assoc()) {
                    $conn->rollback();
                    $transaction_started = false;
                    $error = 'Invalid Household Code. Please ask your Purok Leader or Admin for the correct code.';
                } else {
                    $candidate_code_id = (int) $household_code_candidate['id'];
                    $code_lock = $conn->prepare(
                        'SELECT id, household_id, access_password
                         FROM household_codes
                         WHERE id = ? AND household_id = ? AND house_code = ?
                         FOR UPDATE'
                    );
                    $code_lock->bind_param(
                        'iis',
                        $candidate_code_id,
                        $household_id,
                        $values['house_code']
                    );
                    $code_lock->execute();
                    $household_code = $code_lock->get_result()->fetch_assoc();

                    if (!$household_code) {
                        $conn->rollback();
                        $transaction_started = false;
                        $error = 'Invalid Household Code. Please ask your Purok Leader or Admin for the correct code.';
                    } else {
                        $household_code_id = (int) $household_code['id'];
                        if (!hash_equals((string) $household_code['access_password'], $household_password)) {
                            $conn->rollback();
                            $transaction_started = false;
                            $error = 'Invalid Household Password. Please ask your Purok Leader or Admin for the correct password.';
                        } else {
                            $duplicate_name_lookup = $conn->prepare(
                                'SELECT id FROM users
                                 WHERE role = \'resident\' AND TRIM(full_name) = ?
                                 LIMIT 1 FOR UPDATE'
                            );
                            $duplicate_name_lookup->bind_param('s', $values['full_name']);
                            $duplicate_name_lookup->execute();
                            if ($duplicate_name_lookup->get_result()->fetch_assoc()) {
                                $conn->rollback();
                                $transaction_started = false;
                                $error = 'A resident account with this full name already exists. Enter the name registered to this resident.';
                            } else {
                                $resident_id = 'RES-' . strtoupper(bin2hex(random_bytes(6)));
                                $role = 'resident';
                                $registration_name_key = $values['full_name'];
                                $insert = $conn->prepare(
                                    'INSERT INTO users
                                        (full_name, email, password, role, resident_id, purok,
                                         mobile_number, profile_full_name, household_id, household_code_id,
                                         registration_name_key)
                                     VALUES (?, NULL, NULL, ?, ?, \'Purok 1\', ?, ?, ?, ?, ?)'
                                );
                                $insert->bind_param(
                                    'sssssiis',
                                    $values['full_name'],
                                    $role,
                                    $resident_id,
                                    $values['phone'],
                                    $values['full_name'],
                                    $household_id,
                                    $household_code_id,
                                    $registration_name_key
                                );
                                $insert->execute();
                                $conn->commit();
                                $transaction_started = false;

                                $_SESSION['registration_success'] = 'Account created successfully. Log in using your House Code, Household Password, and registered full name.';
                                header('Location: login.php');
                                exit();
                            }
                        }
                    }
                }
            }
        } catch (Throwable $exception) {
            if ($transaction_started) {
                $conn->rollback();
            }

            if (
                $exception instanceof mysqli_sql_exception
                && $exception->getCode() === 1062
                && strpos($exception->getMessage(), 'uq_users_registration_name_key') !== false
            ) {
                $error = 'A resident account with this full name already exists. Enter the name registered to this resident.';
            } else {
                error_log('Unable to create account: ' . $exception->getMessage());
                $error = 'We could not create your account right now. Please try again.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Create account | E-Serbisyo Baybay</title>
    <link rel="stylesheet" href="../assets/css/auth.css">
</head>
<body>
    <main class="auth-card">
        <div class="brand">
            <img class="brand-logo" src="../assets/img/barangay-baybay-seal.png" alt="E-Serbisyo Baybay logo">
            <div>
                <p class="brand-name">E - Serbisyo Baybay</p>
                <p class="brand-caption">E - Certificate Management System</p>
            </div>
        </div>

        <?php if ($account_type === ''): ?>
            <h1>Create your account</h1>
            <p class="intro">Choose the type of account you need.</p>
            <a class="submit-button role-choice" href="register.php?type=resident">Resident</a>
            <a class="submit-button role-choice secondary" href="register.php?type=admin">Admin</a>
            <p class="auth-footer">Already have an account? <a href="login.php">Log in</a></p>
        <?php elseif ($account_type === 'admin'): ?>
            <h1>Admin account</h1>
            <div class="alert" role="status">
                Admin accounts can only be created by an existing admin. Please ask an administrator to create your account.
            </div>
            <p class="auth-footer"><a href="login.php">Log in</a> or <a href="register.php">choose another account type</a>.</p>
        <?php else: ?>
            <h1>Create resident account</h1>
            <p class="intro">Enter your details and the Household Code and Password provided by your admin. Family members may share the same code; each resident must use a unique full name.</p>

            <?php if ($error !== ''): ?>
                <div class="alert" role="alert"><?php echo $escape($error); ?></div>
            <?php endif; ?>

            <form method="post" action="register.php?type=resident">
                <input type="hidden" name="account_type" value="resident">
                <input type="hidden" name="csrf_token" value="<?php echo $escape($_SESSION['auth_csrf_token']); ?>">

                <div class="form-group">
                    <label for="full_name">Full name</label>
                    <input id="full_name" name="full_name" type="text" autocomplete="name" maxlength="100" value="<?php echo $escape($values['full_name']); ?>" required>
                </div>

                <div class="form-group">
                    <label for="phone">Phone number</label>
                    <input id="phone" name="phone" type="tel" autocomplete="tel" maxlength="30" value="<?php echo $escape($values['phone']); ?>" required>
                </div>

                <div class="form-group">
                    <label for="house_code">House Code</label>
                    <input id="house_code" name="house_code" type="text" autocomplete="off" maxlength="32" placeholder="CDO-0001-001" value="<?php echo $escape($values['house_code']); ?>" required>
                </div>

                <div class="form-group">
                    <label for="household_password">Household Password</label>
                    <input id="household_password" name="household_password" type="password" autocomplete="off" maxlength="64" required>
                </div>

                <button class="submit-button" type="submit">Create account</button>
            </form>

            <p class="auth-footer"><a href="register.php">Choose another account type</a></p>
            <p class="auth-footer">Already have an account? <a href="login.php">Log in</a></p>
        <?php endif; ?>
    </main>
</body>
</html>
