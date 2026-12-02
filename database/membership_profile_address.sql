ALTER TABLE membership_members
    ADD COLUMN gender VARCHAR(30) DEFAULT NULL,
    ADD COLUMN occupation VARCHAR(120) DEFAULT NULL,
    ADD COLUMN institution_type VARCHAR(120) DEFAULT NULL,
    ADD COLUMN contact_position VARCHAR(120) DEFAULT NULL,
    ADD COLUMN address_line VARCHAR(500) DEFAULT NULL,
    ADD COLUMN region_code VARCHAR(20) DEFAULT NULL,
    ADD COLUMN postal_code VARCHAR(12) DEFAULT NULL,
    ADD KEY idx_membership_member_region (region_code);
