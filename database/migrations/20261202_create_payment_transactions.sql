CREATE TABLE IF NOT EXISTS payment_transactions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    request_id INT(11) NOT NULL,
    resident_id VARCHAR(50) NOT NULL,
    resident_name VARCHAR(100) NOT NULL,
    amount DECIMAL(10,2) UNSIGNED NOT NULL,
    payment_method VARCHAR(50) NOT NULL,
    payment_reference VARCHAR(100) NULL,
    status VARCHAR(24) NOT NULL DEFAULT 'Pending Verification',
    submitted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reviewed_at DATETIME NULL,
    reviewed_by VARCHAR(100) NULL,
    rejection_reason VARCHAR(255) NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_payment_method_reference (payment_method, payment_reference),
    KEY idx_payment_transactions_request (request_id, status),
    KEY idx_payment_transactions_resident (resident_id, submitted_at),
    KEY idx_payment_transactions_status (status, submitted_at),
    CONSTRAINT fk_payment_transactions_request
        FOREIGN KEY (request_id) REFERENCES document_requests (id)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
