CREATE TABLE IF NOT EXISTS document_template_branding (
    id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
    barangay_logo_path VARCHAR(255) NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT IGNORE INTO document_template_branding (id, barangay_logo_path)
VALUES (1, NULL);

CREATE TABLE IF NOT EXISTS document_template_officials (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    official_name VARCHAR(150) NOT NULL,
    role_title VARCHAR(100) NOT NULL,
    sort_order SMALLINT UNSIGNED NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_document_template_officials_sort (sort_order),
    INDEX idx_document_template_officials_active_order (is_active, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT IGNORE INTO document_template_officials (official_name, role_title, sort_order) VALUES
    ('HON. JOSE B. GOÑA JR.', 'Punong Barangay', 1),
    ('HON. RUTHLYN E. LUSPE', 'SBM · Education', 2),
    ('HON. SOSITA F. DELOS SANTOS', 'SBM · Women, Family & VAWC', 3),
    ('HON. QUILIANO D. ESPENIDO', 'SBM · Appropriation', 4),
    ('HON. GEMMA A. DOTILLOS', 'SBM · Infrastructure', 5),
    ('HON. ALMER N. GUBATON', 'SBM · Agriculture & Environment', 6),
    ('HON. SAMSON C. ESPENIDO JR.', 'SBM · Health, Sanitation & BDRRM', 7),
    ('HON. JEFFREY C. PLATIL', 'SBM · Peace and Order', 8),
    ('HON. ARGEN E. GOÑA', 'SK Chairperson · Sports', 9),
    ('MARIA DALLY P. ESPENIDO', 'Barangay Secretary', 10),
    ('RODITA M. SARAGOZA', 'Barangay Treasurer', 11);
