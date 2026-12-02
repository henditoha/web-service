CREATE TABLE IF NOT EXISTS membership_password_resets (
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
