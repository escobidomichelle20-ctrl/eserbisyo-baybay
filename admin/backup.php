<?php
session_start();

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header('Location: ../public/index.php');
    exit();
}

session_write_close();
require __DIR__ . '/../database/db.php';
require_once __DIR__ . '/database_backup_helpers.php';

$backup = null;
try {
    $backup = databaseBackupCreateFile($conn);
    $filename = 'E-Serbisyo-Baybay-Database-Backup-' . date('Y-m-d-H-i-s') . '.sql';
    $file_size = filesize($backup['path']);
    if ($file_size === false || !is_readable($backup['path'])) {
        throw new RuntimeException('The database backup file could not be read.');
    }

    header('Content-Type: application/sql; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . $file_size);
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('Pragma: no-cache');
    header('X-Content-Type-Options: nosniff');
    readfile($backup['path']);
} catch (Throwable $error) {
    error_log('E-Serbisyo database backup failed: ' . $error->getMessage());
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/plain; charset=utf-8');
    }
    echo 'The database backup could not be created. Please contact the system administrator.';
} finally {
    if ($backup && is_file($backup['path'])) {
        unlink($backup['path']);
    }
}
