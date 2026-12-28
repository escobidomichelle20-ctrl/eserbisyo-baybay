CREATE TABLE IF NOT EXISTS household_members (
    id INT AUTO_INCREMENT PRIMARY KEY,
    resident_user_id INT NOT NULL,
    full_name VARCHAR(100) NOT NULL,
    relationship VARCHAR(50) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_household_members_resident (resident_user_id, id),
    CONSTRAINT fk_household_members_resident
        FOREIGN KEY (resident_user_id) REFERENCES users(id)
        ON DELETE CASCADE
);
