ALTER TABLE users
    DROP INDEX uq_users_household_code_id,
    ADD INDEX idx_users_household_code_id (household_code_id),
    ADD COLUMN registration_name_key VARCHAR(100)
        CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL
        AFTER household_code_id,
    ADD UNIQUE KEY uq_users_registration_name_key (registration_name_key);
