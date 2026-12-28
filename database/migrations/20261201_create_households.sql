CREATE TABLE IF NOT EXISTS households (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    household_name VARCHAR(150) NOT NULL,
    house_code VARCHAR(13) NOT NULL,
    address VARCHAR(255) NOT NULL,
    purok_zone VARCHAR(30) NOT NULL,
    max_members SMALLINT UNSIGNED NOT NULL DEFAULT 10,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_households_house_code (house_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

ALTER TABLE users
    ADD COLUMN household_id INT UNSIGNED NULL,
    ADD INDEX idx_users_household_id (household_id),
    ADD CONSTRAINT fk_users_household
        FOREIGN KEY (household_id) REFERENCES households (id)
        ON DELETE RESTRICT;
