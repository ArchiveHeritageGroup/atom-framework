-- #233: deleted digital object files go to a trash folder first (restore, purge after the retention).
-- Same shape as Heratio's ahg_trash (heratio#1734).
CREATE TABLE IF NOT EXISTS ahg_trash (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    digital_object_id INT NOT NULL,
    information_object_id INT NULL COMMENT 'the record the file belonged to (description, actor or repository)',
    name VARCHAR(500) NULL,
    rows_json LONGTEXT NOT NULL COMMENT 'object, digital_object, property, property_i18n, slug rows as they were',
    files_json LONGTEXT NOT NULL COMMENT '[{digital_object_id, from, to, sha256}]',
    status VARCHAR(20) NOT NULL DEFAULT 'trashed' COMMENT 'trashed, restored, purged',
    deleted_by INT NULL,
    deleted_at DATETIME NOT NULL,
    purge_after DATETIME NOT NULL,
    restored_at DATETIME NULL,
    purged_at DATETIME NULL,
    INDEX idx_trash_status (status, purge_after),
    INDEX idx_trash_record (information_object_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
