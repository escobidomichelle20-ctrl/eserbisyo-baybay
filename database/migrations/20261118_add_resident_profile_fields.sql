ALTER TABLE users
    ADD COLUMN profile_full_name VARCHAR(100) NULL AFTER full_name,
    ADD COLUMN date_of_birth DATE NULL AFTER profile_full_name,
    ADD COLUMN civil_status VARCHAR(20) NULL AFTER date_of_birth,
    ADD COLUMN mobile_number VARCHAR(30) NULL AFTER civil_status,
    ADD COLUMN email VARCHAR(254) NULL AFTER mobile_number,
    ADD COLUMN profile_purok VARCHAR(30) NULL AFTER email,
    ADD COLUMN years_residency SMALLINT UNSIGNED NULL AFTER profile_purok,
    ADD COLUMN voter_status VARCHAR(30) NULL AFTER years_residency;
