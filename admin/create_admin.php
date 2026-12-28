<?php
session_start();
require '../database/db.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header('Location: ../public/index.php');
    exit();
}

if (empty($_SESSION['admin_csrf_token'])) {
    $_SESSION['admin_csrf_token'] = bin2hex(random_bytes(32));
}

$notice = (string) ($_SESSION['admin_create_notice'] ?? '');
unset($_SESSION['admin_create_notice']);
$error = '';
$values = [
    'full_name' => '',
    'email' => '',
];
$escape = static function (string $value): string {
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $values['full_name'] = trim((string) ($_POST['full_name'] ?? ''));
    $values['email'] = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');
    $confirm_password = (string) ($_POST['confirm_password'] ?? '');
    $csrf_token = (string) ($_POST['csrf_token'] ?? '');

    if (
        empty($_SESSION['admin_csrf_token'])
        || !hash_equals($_SESSION['admin_csrf_token'], $csrf_token)
    ) {
        $error = 'Your session expired. Refresh the page and try again.';
    } elseif (
        $values['full_name'] === ''
        || strlen($values['full_name']) > 100
    ) {
        $error = 'Enter a full name of no more than 100 characters.';
    } elseif (!filter_var($values['email'], FILTER_VALIDATE_EMAIL) || strlen($values['email']) > 254) {
        $error = 'Enter a valid email address.';
    } elseif (strlen($password) < 8 || strlen($password) > 255) {
        $error = 'Set a password between 8 and 255 characters.';
    } elseif (!hash_equals($password, $confirm_password)) {
        $error = 'The passwords do not match.';
    } else {
        try {
            $existing = $conn->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
            $existing->bind_param('s', $values['email']);
            $existing->execute();

            if ($existing->get_result()->num_rows > 0) {
                $error = 'An account with that email already exists.';
            } else {
                $role = 'admin';
                $resident_id = 'ADM-' . strtoupper(bin2hex(random_bytes(6)));
                $purok = 'Purok 1';
                $password_hash = password_hash($password, PASSWORD_DEFAULT);
                $insert = $conn->prepare(
                    'INSERT INTO users (full_name, email, password, role, resident_id, purok)
                     VALUES (?, ?, ?, ?, ?, ?)'
                );
                $insert->bind_param(
                    'ssssss',
                    $values['full_name'],
                    $values['email'],
                    $password_hash,
                    $role,
                    $resident_id,
                    $purok
                );
                $insert->execute();

                $_SESSION['admin_create_notice'] = 'Admin account created. It can log in with its email or Admin ID and password.';
                header('Location: create_admin.php');
                exit();
            }
        } catch (mysqli_sql_exception $exception) {
            error_log('Unable to create admin account: ' . $exception->getMessage());
            $error = $exception->getCode() === 1062
                ? 'An account with that email or ID already exists.'
                : 'The admin account could not be created. Please try again.';
        } catch (Throwable $exception) {
            error_log('Unable to create admin account: ' . $exception->getMessage());
            $error = 'The admin account could not be created. Please try again.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Create Admin Account | E-Serbisyo Baybay</title>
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

        <h1>Create Admin Account</h1>
        <p class="intro">Only signed-in administrators can create another admin account.</p>

        <?php if ($notice !== ''): ?>
            <div class="alert success" role="status"><?php echo $escape($notice); ?></div>
        <?php endif; ?>
        <?php if ($error !== ''): ?>
            <div class="alert" role="alert"><?php echo $escape($error); ?></div>
        <?php endif; ?>

        <form method="post" action="create_admin.php">
            <input type="hidden" name="csrf_token" value="<?php echo $escape($_SESSION['admin_csrf_token']); ?>">

            <div class="form-group">
                <label for="full_name">Full name</label>
                <input id="full_name" name="full_name" type="text" autocomplete="name" maxlength="100" value="<?php echo $escape($values['full_name']); ?>" required>
            </div>

            <div class="form-group">
                <label for="email">Admin email</label>
                <input id="email" name="email" type="email" autocomplete="email" maxlength="254" value="<?php echo $escape($values['email']); ?>" required>
            </div>

            <div class="form-group">
                <label for="password">Account password</label>
                <input id="password" name="password" type="password" autocomplete="new-password" minlength="8" maxlength="255" required>
            </div>

            <div class="form-group">
                <label for="confirm_password">Confirm password</label>
                <input id="confirm_password" name="confirm_password" type="password" autocomplete="new-password" minlength="8" maxlength="255" required>
            </div>

            <button class="submit-button" type="submit">Create Admin Account</button>
        </form>

        <p class="auth-footer"><a href="admin_dashboard.php">Back to dashboard</a></p>
    </main>
</body>
</html>
