CREATE TABLE IF NOT EXISTS appointment_settings (
    id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
    slots_per_hour SMALLINT UNSIGNED NOT NULL DEFAULT 4,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT IGNORE INTO appointment_settings (id, slots_per_hour)
VALUES (1, 4);

CREATE TABLE IF NOT EXISTS appointments (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    appointment_ref VARCHAR(20) NOT NULL UNIQUE,
    resident_user_id INT NOT NULL,
    office VARCHAR(100) NOT NULL,
    purpose VARCHAR(255) NOT NULL,
    appointment_date DATE NOT NULL,
    appointment_time TIME NOT NULL,
    status VARCHAR(30) NOT NULL DEFAULT 'Pending Review',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_appointments_resident
        FOREIGN KEY (resident_user_id) REFERENCES users (id)
        ON DELETE CASCADE,
    INDEX idx_appointments_date_status (appointment_date, status),
    INDEX idx_appointments_resident (resident_user_id, appointment_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
