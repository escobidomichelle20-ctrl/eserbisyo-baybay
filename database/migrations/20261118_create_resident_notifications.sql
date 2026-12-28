CREATE TABLE IF NOT EXISTS resident_notifications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    resident_id VARCHAR(50) NOT NULL,
    request_id INT NOT NULL,
    title VARCHAR(150) NOT NULL,
    message VARCHAR(500) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    read_at TIMESTAMP NULL DEFAULT NULL,
    INDEX idx_resident_notifications_inbox (resident_id, read_at, created_at),
    INDEX idx_resident_notifications_request (request_id)
);
