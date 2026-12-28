<?php
$host = 'localhost';
$user = 'root';
$pass = '';
$dbname = 'eserbisyo_db';

$conn = new mysqli($host, $user, $pass, $dbname);
$conn->set_charset('utf8mb4');

$conn->query(
    "CREATE TABLE IF NOT EXISTS users (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        full_name VARCHAR(150) NOT NULL,
        email VARCHAR(254) NULL UNIQUE,
        password VARCHAR(255) NULL,
        role VARCHAR(20) NOT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        resident_id VARCHAR(32) NULL UNIQUE,
        purok VARCHAR(30) NOT NULL DEFAULT 'Purok 1',
        last_login DATETIME NULL,
        mobile_number VARCHAR(30) NULL,
        profile_full_name VARCHAR(150) NULL,
        date_of_birth DATE NULL,
        civil_status VARCHAR(50) NULL,
        profile_purok VARCHAR(30) NULL,
        years_residency INT NULL,
        voter_status VARCHAR(30) NULL,
        profile_picture VARCHAR(255) NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
);

$profile_picture_column = $conn->query("SHOW COLUMNS FROM users LIKE 'profile_picture'");
if (!$profile_picture_column) {
    throw new RuntimeException('Unable to check the resident profile picture schema.');
}
if (
    $profile_picture_column->num_rows === 0
    && !$conn->query('ALTER TABLE users ADD COLUMN profile_picture VARCHAR(255) NULL AFTER voter_status')
) {
    throw new RuntimeException('Unable to add the resident profile picture column.');
}

$conn->query(
    "CREATE TABLE IF NOT EXISTS login_logs (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        user_name VARCHAR(100) NOT NULL,
        resident_id VARCHAR(254) NOT NULL,
        purok VARCHAR(30) NOT NULL,
        role VARCHAR(20) NOT NULL,
        login_time TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_login_logs_login_time (login_time)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
);

?>