ALTER TABLE membership_apps
    ADD COLUMN app_url VARCHAR(2048) NULL AFTER description;
