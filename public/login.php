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
$success = (string) ($_SESSION['registration_success'] ?? '');
unset($_SESSION['registration_success']);
$login_method = (string) ($_POST['login_method'] ?? 'household');
$user = null;
$password_matches = false;
$is_legacy_plaintext = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf_token = (string) ($_POST['csrf_token'] ?? '');

    if (
        empty($_SESSION['auth_csrf_token'])
        || !hash_equals($_SESSION['auth_csrf_token'], $csrf_token)
    ) {
        $error = 'Your session expired. Refresh the page and try again.';
    } elseif ($login_method === 'household') {
        $house_code = strtoupper(trim((string) ($_POST['house_code'] ?? '')));
        $household_password = trim((string) ($_POST['household_password'] ?? ''));
        $resident_name = trim((string) ($_POST['resident_name'] ?? ''));

        if (
            $house_code === ''
            || strlen($house_code) > 32
            || $household_password === ''
            || strlen($household_password) > 64
            || $resident_name === ''
            || strlen($resident_name) > 100
        ) {
            $error = 'Enter your House Code, Household Password, and registered full name.';
        } else {
            $lookup = $conn->prepare(
                'SELECT u.id, u.full_name, u.email, u.password, u.role, u.resident_id, u.purok,
                        hc.access_password
                 FROM household_codes hc
                 INNER JOIN users u ON u.household_code_id = hc.id
                 WHERE hc.house_code = ? AND u.role = \'resident\'
                   AND TRIM(u.full_name) = ?
                 LIMIT 2'
            );
            $lookup->bind_param('ss', $house_code, $resident_name);
            $lookup->execute();
            $lookup_result = $lookup->get_result();
            $user = $lookup_result->num_rows === 1
                ? $lookup_result->fetch_assoc()
                : null;
            $password_matches = $user
                && hash_equals((string) $user['access_password'], $household_password);
        }
    } elseif ($login_method === 'account') {
        $identifier = trim((string) ($_POST['identifier'] ?? ''));
        if (filter_var($identifier, FILTER_VALIDATE_EMAIL)) {
            $identifier = strtolower($identifier);
        }
        $password = (string) ($_POST['password'] ?? '');

        if ($identifier === '' || strlen($identifier) > 254 || $password === '') {
            $error = 'Enter your email or Resident ID and account password.';
        } else {
            $lookup = $conn->prepare(
                'SELECT id, full_name, email, password, role, resident_id, purok
                 FROM users
                 WHERE email = ? OR resident_id = ?
                 LIMIT 1'
            );
            $lookup->bind_param('ss', $identifier, $identifier);
            $lookup->execute();
            $user = $lookup->get_result()->fetch_assoc();

            $stored_password = (string) ($user['password'] ?? '');
            $is_legacy_plaintext = $user
                && password_get_info($stored_password)['algoName'] === 'unknown';
            $password_matches = $user && (
                $is_legacy_plaintext
                    ? hash_equals($stored_password, $password)
                    : password_verify($password, $stored_password)
            );
        }
    } else {
        $error = 'Select a valid login method.';
    }

    if ($error === '' && $user && in_array($user['role'], ['admin', 'resident'], true) && $password_matches) {
        $transaction_started = false;
        try {
            $conn->begin_transaction();
            $transaction_started = true;

            if ($is_legacy_plaintext) {
                $password_hash = password_hash($password, PASSWORD_DEFAULT);
                $upgrade_password = $conn->prepare(
                    'UPDATE users SET password = ? WHERE id = ? AND password = ?'
                );
                $upgrade_password->bind_param(
                    'sis',
                    $password_hash,
                    $user['id'],
                    $stored_password
                );
                $upgrade_password->execute();
            }

            $update_login = $conn->prepare('UPDATE users SET last_login = NOW() WHERE id = ?');
            $update_login->bind_param('i', $user['id']);
            $update_login->execute();

            $login_name = (string) $user['full_name'];
            $login_resident_id = trim((string) ($user['resident_id'] ?? ''));
            if ($login_resident_id === '') {
                $login_resident_id = (string) ($user['email'] ?? '');
            }
            $login_purok = trim((string) ($user['purok'] ?? ''));
            if ($login_purok === '') {
                $login_purok = 'Purok 1';
            }

            $log_login = $conn->prepare(
                'INSERT INTO login_logs (user_name, resident_id, purok, role)
                 VALUES (LEFT(?, 100), ?, ?, ?)'
            );
            $log_login->bind_param(
                'ssss',
                $login_name,
                $login_resident_id,
                $login_purok,
                $user['role']
            );
            $log_login->execute();
            $conn->commit();
            $transaction_started = false;

            session_regenerate_id(true);
            $_SESSION['user_id'] = (int) $user['id'];
            $_SESSION['full_name'] = $login_name;
            $_SESSION['email'] = (string) ($user['email'] ?? '');
            $_SESSION['resident_id'] = $login_resident_id;
            $_SESSION['purok'] = $login_purok;
            $_SESSION['role'] = (string) $user['role'];

            $dashboard = $user['role'] === 'admin'
                ? '../admin/admin_dashboard.php'
                : '../resident/dashboard.php';
            header('Location: ' . $dashboard);
            exit();
        } catch (mysqli_sql_exception $exception) {
            if ($transaction_started) {
                $conn->rollback();
            }
            error_log('Unable to record successful login: ' . $exception->getMessage());
            $error = 'We could not record your login right now. Please try again.';
        }
    }

    if ($error === '') {
        $error = $login_method === 'household'
            ? 'Invalid House Code, Household Password, or registered full name.'
            : 'Invalid email/Resident ID or account password.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Log in | E-Serbisyo Baybay</title>
    <link rel="stylesheet" href="../assets/css/auth.css">
</head>
<body class="login-page">
    <main class="auth-card login-card">
        <div class="brand">
            <img class="brand-logo" src="../assets/img/barangay-baybay-seal.png" alt="E-Serbisyo Baybay logo">
            <div>
                <p class="brand-name">E-Serbisyo Baybay</p>
                <p class="brand-caption">E Certificate Management System</p>
            </div>
        </div>

        <h1 id="sign-in-title">Welcome back</h1>
        <p class="intro">Log in to continue to your account.</p>

        <?php if ($success !== ''): ?>
            <div class="alert success" role="status"><?php echo htmlspecialchars($success, ENT_QUOTES, 'UTF-8'); ?></div>
        <?php endif; ?>
        <?php if ($error !== ''): ?>
            <div class="alert" role="alert"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
        <?php endif; ?>

        <form method="post" action="login.php">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['auth_csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">

            <div class="form-group">
                <label for="login_method">Sign in as</label>
                <select id="login_method" name="login_method">
                    <option value="household"<?php echo $login_method === 'household' ? ' selected' : ''; ?>>Resident: House Code</option>
                    <option value="account"<?php echo $login_method === 'account' ? ' selected' : ''; ?>>Admin or existing account</option>
                </select>
            </div>

            <div id="household-login-fields">
                <div class="form-group">
                    <label for="house_code">House Code</label>
                    <input id="house_code" name="house_code" type="text" autocomplete="username" maxlength="32" required>
                </div>

                <div class="form-group">
                    <label for="resident_name">Resident's registered full name</label>
                    <input id="resident_name" name="resident_name" type="text" autocomplete="name" maxlength="100" required>
                </div>

                <div class="form-group">
                    <label for="household_password">Household Password</label>
                    <input id="household_password" name="household_password" type="password" autocomplete="current-password" maxlength="64" required>
                </div>
            </div>

            <div id="account-login-fields" hidden>
                <div class="form-group">
                    <label for="identifier">Email or Resident ID</label>
                    <input id="identifier" name="identifier" type="text" autocomplete="username" maxlength="254">
                </div>

                <div class="form-group">
                    <label for="password">Account password</label>
                    <input id="password" name="password" type="password" autocomplete="current-password">
                </div>
            </div>

            <button class="submit-button" type="submit">Log in</button>
        </form>

        <p class="auth-footer">Don't have an account? <a href="register.php">Create an account</a></p>
        <p class="auth-footer"><a href="about-srcms.php">About SRCMS</a></p>
    </main>
    <script>
        const loginMethod = document.getElementById('login_method');
        const householdFields = document.getElementById('household-login-fields');
        const accountFields = document.getElementById('account-login-fields');

        function updateLoginFields() {
            const useHouseholdCredentials = loginMethod.value === 'household';
            householdFields.hidden = !useHouseholdCredentials;
            accountFields.hidden = useHouseholdCredentials;
            householdFields.querySelectorAll('input').forEach(input => {
                input.required = useHouseholdCredentials;
            });
            accountFields.querySelectorAll('input').forEach(input => {
                input.required = !useHouseholdCredentials;
            });
        }

        loginMethod.addEventListener('change', updateLoginFields);
        updateLoginFields();
    </script>
</body>
</html>
