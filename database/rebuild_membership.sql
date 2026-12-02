-- Destructive: rebuilds membership tables and removes their existing records.
-- Does not rebuild the application's core tables or tbl_regions.
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS membership_password_resets;
DROP TABLE IF EXISTS membership_licenses;
DROP TABLE IF EXISTS membership_payments;
DROP TABLE IF EXISTS membership_members;
DROP TABLE IF EXISTS membership_apps;
DROP TABLE IF EXISTS membership_plans;
DROP TABLE IF EXISTS membership_settings;

SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE membership_plans (
    id INT NOT NULL AUTO_INCREMENT,
    category ENUM('personal', 'institution') NOT NULL,
    name VARCHAR(120) NOT NULL,
    price DECIMAL(12,2) NOT NULL DEFAULT 0,
    expiry_mode ENUM('duration', 'fixed_date') NOT NULL DEFAULT 'duration',
    duration_days INT UNSIGNED NOT NULL DEFAULT 0,
    fixed_expires_on DATE DEFAULT NULL,
    payment_instructions TEXT NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_membership_plan_category (category)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE membership_members (
    id INT NOT NULL AUTO_INCREMENT,
    category ENUM('personal', 'institution') NOT NULL,
    full_name VARCHAR(180) NOT NULL,
    institution_name VARCHAR(180) DEFAULT NULL,
    email VARCHAR(190) NOT NULL,
    phone VARCHAR(32) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    status ENUM('pending', 'active', 'suspended') NOT NULL DEFAULT 'pending',
    expires_at DATETIME DEFAULT NULL,
    gender VARCHAR(30) DEFAULT NULL,
    occupation VARCHAR(120) DEFAULT NULL,
    institution_type VARCHAR(120) DEFAULT NULL,
    contact_position VARCHAR(120) DEFAULT NULL,
    address_line VARCHAR(500) DEFAULT NULL,
    region_code VARCHAR(20) DEFAULT NULL,
    postal_code VARCHAR(12) DEFAULT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_membership_member_email (email),
    KEY idx_membership_member_status_expiry (status, expires_at),
    KEY idx_membership_member_region (region_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE membership_payments (
    id INT NOT NULL AUTO_INCREMENT,
    member_id INT NOT NULL,
    plan_id INT DEFAULT NULL,
    plan_name VARCHAR(120) NOT NULL,
    amount DECIMAL(12,2) NOT NULL,
    expiry_mode ENUM('duration', 'fixed_date') NOT NULL DEFAULT 'duration',
    duration_days INT UNSIGNED NOT NULL,
    fixed_expires_on DATE DEFAULT NULL,
    proof_path VARCHAR(255) NOT NULL,
    status ENUM('submitted', 'approved', 'rejected') NOT NULL DEFAULT 'submitted',
    review_note VARCHAR(500) DEFAULT NULL,
    reviewed_by INT DEFAULT NULL,
    submitted_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    reviewed_at DATETIME DEFAULT NULL,
    PRIMARY KEY (id),
    KEY idx_membership_payment_member (member_id, submitted_at),
    KEY idx_membership_payment_status (status),
    CONSTRAINT fk_membership_payment_member
        FOREIGN KEY (member_id) REFERENCES membership_members (id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE membership_settings (
    setting_key VARCHAR(80) NOT NULL,
    setting_value TEXT NOT NULL,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE membership_apps (
    id INT NOT NULL AUTO_INCREMENT,
    name VARCHAR(150) NOT NULL,
    description VARCHAR(500) NOT NULL DEFAULT '',
    app_url VARCHAR(2048) NULL,
    file_path VARCHAR(255) NOT NULL,
    original_name VARCHAR(255) NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_membership_app_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE membership_licenses (
    id INT NOT NULL AUTO_INCREMENT,
    member_id INT NOT NULL,
    app_id INT NOT NULL,
    hardware_id_hash CHAR(64) NOT NULL,
    license_key VARCHAR(160) NOT NULL,
    expires_on CHAR(8) NOT NULL,
    generated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_membership_license_device (member_id, app_id, hardware_id_hash),
    KEY idx_membership_license_app (app_id),
    CONSTRAINT fk_membership_license_member
        FOREIGN KEY (member_id) REFERENCES membership_members (id)
        ON DELETE CASCADE,
    CONSTRAINT fk_membership_license_app
        FOREIGN KEY (app_id) REFERENCES membership_apps (id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE membership_password_resets (
    id INT NOT NULL AUTO_INCREMENT,
    member_id INT NOT NULL,
    token_hash CHAR(64) NOT NULL,
    expires_at DATETIME NOT NULL,
    used_at DATETIME DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_membership_password_reset_token (token_hash),
    KEY idx_membership_password_reset_member_created (member_id, created_at),
    CONSTRAINT fk_membership_password_reset_member
        FOREIGN KEY (member_id) REFERENCES membership_members (id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO membership_plans
    (category, name, price, duration_days, payment_instructions, is_active)
VALUES
    ('personal', 'Keanggotaan Pribadi', 0, 0, '', 0),
    ('institution', 'Keanggotaan Institusi', 0, 0, '', 0);
