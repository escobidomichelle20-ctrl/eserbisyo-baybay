<?php
session_start();

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header('Location: ../public/index.php');
    exit();
}

require __DIR__ . '/../database/db.php';
require_once __DIR__ . '/database_backup_helpers.php';

if (empty($_SESSION['database_restore_csrf_token'])) {
    $_SESSION['database_restore_csrf_token'] = bin2hex(random_bytes(32));
}

$restore_error = '';
$notice = $_SESSION['database_restore_notice'] ?? null;
unset($_SESSION['database_restore_notice']);

$getSafetyBackupPath = static function (): ?string {
    $safety_backup = $_SESSION['database_safety_backup'] ?? null;
    if (
        !is_array($safety_backup)
        || !isset($safety_backup['filename'])
        || !is_string($safety_backup['filename'])
        || basename($safety_backup['filename']) !== $safety_backup['filename']
        || strpos($safety_backup['filename'], 'esb-backup-') !== 0
        || substr($safety_backup['filename'], -4) !== '.sql'
    ) {
        return null;
    }

    return sys_get_temp_dir() . DIRECTORY_SEPARATOR . $safety_backup['filename'];
};

if (isset($_GET['download_safety'])) {
    $safety_backup = $_SESSION['database_safety_backup'] ?? null;
    $safety_path = $getSafetyBackupPath();
    if (
        !$safety_path
        || !is_file($safety_path)
        || !is_readable($safety_path)
        || !is_array($safety_backup)
        || empty($safety_backup['generated_at'])
    ) {
        http_response_code(404);
        exit('The pre-restore safety backup is not available.');
    }

    $timestamp = preg_replace('/[^0-9]/', '', (string) $safety_backup['generated_at']);
    $filename = 'E-Serbisyo-Baybay-Pre-Restore-Safety-' . $timestamp . '.sql';
    header('Content-Type: application/sql; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . filesize($safety_path));
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('Pragma: no-cache');
    header('X-Content-Type-Options: nosniff');
    readfile($safety_path);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf_token = (string) ($_POST['csrf_token'] ?? '');
    if (
        empty($_SESSION['database_restore_csrf_token'])
        || !hash_equals($_SESSION['database_restore_csrf_token'], $csrf_token)
    ) {
        http_response_code(400);
        $restore_error = 'Your session expired. Refresh the page and try again.';
    } elseif (($_POST['confirm_restore'] ?? '') !== 'yes') {
        http_response_code(400);
        $restore_error = 'Confirm that you understand the restore will replace the current database.';
    } elseif (
        !isset($_FILES['backup_file'])
        || !is_array($_FILES['backup_file'])
        || (int) ($_FILES['backup_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
    ) {
        http_response_code(400);
        $upload_error = (int) ($_FILES['backup_file']['error'] ?? UPLOAD_ERR_NO_FILE);
        $restore_error = $upload_error === UPLOAD_ERR_INI_SIZE || $upload_error === UPLOAD_ERR_FORM_SIZE
            ? 'The uploaded SQL backup exceeds the server upload size limit.'
            : 'Select a valid SQL backup file to restore.';
    } elseif (
        strtolower(pathinfo((string) $_FILES['backup_file']['name'], PATHINFO_EXTENSION)) !== 'sql'
        || !is_uploaded_file((string) $_FILES['backup_file']['tmp_name'])
    ) {
        http_response_code(400);
        $restore_error = 'Upload an SQL file downloaded from the E-Serbisyo database backup feature.';
    } else {
        $safety_backup = null;
        try {
            $restore_sql = databaseBackupReadSignedFile((string) $_FILES['backup_file']['tmp_name']);
            $safety_backup = databaseBackupCreateFile($conn);
            $safety_sql = databaseBackupReadSignedFile($safety_backup['path']);

            $previous_safety_path = $getSafetyBackupPath();
            if ($previous_safety_path && is_file($previous_safety_path)) {
                unlink($previous_safety_path);
            }
            $_SESSION['database_safety_backup'] = [
                'filename' => basename($safety_backup['path']),
                'generated_at' => $safety_backup['generated_at'],
            ];

            try {
                databaseBackupDropTables($conn);
                databaseBackupImportSql($conn, $restore_sql);
                $conn->query('SET FOREIGN_KEY_CHECKS = 1');
            } catch (Throwable $restore_failure) {
                error_log('E-Serbisyo database restore failed: ' . $restore_failure->getMessage());
                try {
                    $conn->close();
                    $conn = new mysqli($host, $user, $pass, $dbname);
                    $conn->set_charset('utf8mb4');
                    databaseBackupDropTables($conn);
                    databaseBackupImportSql($conn, $safety_sql);
                    $conn->query('SET FOREIGN_KEY_CHECKS = 1');
                    $restore_error = 'Restore failed. The original database was restored from the safety backup.';
                } catch (Throwable $rollback_failure) {
                    error_log('E-Serbisyo automatic database rollback failed: ' . $rollback_failure->getMessage());
                    $restore_error = 'Restore and automatic rollback failed. The safety backup is retained; download it and contact the system administrator.';
                }
                http_response_code(500);
            }

            if ($restore_error === '') {
                $_SESSION['database_restore_notice'] = [
                    'type' => 'success',
                    'message' => 'Database restore completed. A pre-restore safety backup is available below.',
                ];
                header('Location: restore_database.php');
                exit();
            }
        } catch (InvalidArgumentException $error) {
            http_response_code(422);
            $restore_error = $error->getMessage();
        } catch (Throwable $error) {
            error_log('Unable to prepare E-Serbisyo database restore: ' . $error->getMessage());
            http_response_code(500);
            $restore_error = 'The restore could not be prepared. The current database was not changed.';
        }

        if ($safety_backup && $restore_error !== '') {
            $previous_safety_path = $getSafetyBackupPath();
            if (!$previous_safety_path || !is_file($previous_safety_path)) {
                $_SESSION['database_safety_backup'] = [
                    'filename' => basename($safety_backup['path']),
                    'generated_at' => $safety_backup['generated_at'],
                ];
            }
        }
    }
}

$safety_path = $getSafetyBackupPath();
$safety_available = $safety_path && is_file($safety_path);
$escape = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Restore Database - E-Serbisyo Baybay</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #f0f9ff; color: #1a202c; font: 14px Arial, sans-serif; }
        main { width: min(100%, 820px); margin: 0 auto; }
        .page-header { display: flex; justify-content: space-between; align-items: center; gap: 12px; margin-bottom: 18px; }
        h1 { margin: 0; font-size: 25px; }
        .page-header p { margin-top: 5px; color: #64748b; }
        .page-header a, button {
            display: inline-block;
            padding: 10px 14px;
            border: 1px solid #075985;
            border-radius: 8px;
            background: #0369a1;
            color: #fff;
            font: inherit;
            font-weight: 700;
            text-decoration: none;
            cursor: pointer;
        }
        .card { padding: 22px; border: 1px solid #d1d5db; border-radius: 16px; background: #fff; box-shadow: 0 8px 22px rgba(15, 118, 110, .08); }
        .warning { margin: 0 0 18px; padding: 14px; border: 1px solid #f59e0b; border-radius: 9px; background: #fffbeb; color: #78350f; line-height: 1.5; }
        .field { display: flex; flex-direction: column; gap: 8px; margin: 18px 0; }
        .field label { font-weight: 700; }
        input[type=file] { width: 100%; padding: 11px; border: 1px solid #cbd5e1; border-radius: 8px; background: #f8fafc; }
        .help { color: #64748b; font-size: 12px; }
        .confirmation { display: flex; align-items: flex-start; gap: 9px; margin: 20px 0; line-height: 1.5; }
        .confirmation input { margin-top: 3px; }
        .restore-button { border-color: #b91c1c; background: #b91c1c; }
        .restore-button:hover { background: #991b1b; }
        .notice { margin-bottom: 16px; padding: 13px 15px; border: 1px solid #86efac; border-radius: 8px; background: #f0fdf4; color: #166534; line-height: 1.5; }
        .notice.error { border-color: #fca5a5; background: #fff1f2; color: #991b1b; }
        .safety-link { display: inline-block; margin-top: 8px; color: #075985; font-weight: 700; }
        .card-actions { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; }
        .card-actions .secondary { border-color: #cbd5e1; background: #fff; color: #1a202c; }
        @media (max-width: 600px) {
            body { padding: 14px; }
            .page-header { align-items: flex-start; flex-direction: column; }
            .card { padding: 17px; }
        }
    </style>
</head>
<body>
    <main>
        <header class="page-header">
            <div>
                <h1>Restore Database</h1>
                <p>E-Serbisyo Baybay · Administrator tools</p>
            </div>
            <a href="admin_dashboard.php">Back to dashboard</a>
        </header>

        <?php if (is_array($notice) && !empty($notice['message'])): ?>
            <div class="notice" role="status"><?php echo $escape($notice['message']); ?></div>
        <?php endif; ?>
        <?php if ($restore_error !== ''): ?>
            <div class="notice error" role="alert"><?php echo $escape($restore_error); ?></div>
        <?php endif; ?>
        <?php if ($safety_available): ?>
            <div class="notice" role="status">
                A pre-restore safety backup is stored outside the website directory.
                <a class="safety-link" href="restore_database.php?download_safety=1">Download safety backup</a>
            </div>
        <?php endif; ?>

        <section class="card">
            <p class="warning">
                <strong>Warning:</strong> Restoring replaces the current database tables and records with the contents of the uploaded backup.
                Any changes made after that backup will be overwritten. The system creates a safety backup before importing.
            </p>
            <form id="restore-database-form" method="post" action="restore_database.php" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?php echo $escape($_SESSION['database_restore_csrf_token']); ?>">
                <div class="field">
                    <label for="database-backup-file">Previously downloaded SQL database backup</label>
                    <input id="database-backup-file" name="backup_file" type="file" accept=".sql,application/sql,text/plain" required>
                    <span class="help">Only an unmodified SQL backup downloaded from this system is accepted.</span>
                </div>
                <label class="confirmation">
                    <input type="checkbox" name="confirm_restore" value="yes" required>
                    <span>I understand that restoring this backup overwrites current database data.</span>
                </label>
                <div class="card-actions">
                    <button class="restore-button" type="submit">Restore Database</button>
                    <a class="page-header-link" href="backup.php" style="color:#075985;font-weight:700;">Download Database Backup</a>
                </div>
            </form>
        </section>
    </main>
    <script>
        document.getElementById('restore-database-form').addEventListener('submit', function(event) {
            if (!window.confirm('This will overwrite the current database. Continue with the restore?')) {
                event.preventDefault();
            }
        });
    </script>
</body>
</html>
