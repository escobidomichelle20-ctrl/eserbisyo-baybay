CREATE TABLE IF NOT EXISTS document_fees (
    document_type VARCHAR(100) NOT NULL PRIMARY KEY,
    fee DECIMAL(10,2) UNSIGNED NOT NULL DEFAULT 0.00,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT IGNORE INTO document_fees (document_type, fee) VALUES
    ('Barangay Clearance', 50.00),
    ('Certificate of Residency', 50.00),
    ('Certificate of Indigency', 0.00),
    ('Barangay Business Permit', 300.00),
    ('Certificate of Good Moral', 75.00),
    ('Community Tax Certificate (Cedula)', 130.00);
