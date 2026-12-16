-- =============================================================================
-- Schema Upgrades - Safe ALTER statements for existing deployments
-- Run by bin/install Step 1b. All statements are idempotent.
-- =============================================================================

-- Helper procedure: add column if it doesn't exist
DELIMITER //
DROP PROCEDURE IF EXISTS add_column_if_missing//
CREATE PROCEDURE add_column_if_missing(
    IN tbl VARCHAR(100),
    IN col VARCHAR(100),
    IN col_def VARCHAR(500)
)
BEGIN
    SET @db = DATABASE();
    SELECT COUNT(*) INTO @exists
    FROM information_schema.columns
    WHERE table_schema = @db AND table_name = tbl AND column_name = col;

    -- On a new site the table may not exist yet (its plugin installs later and
    -- creates it with the column): nothing to upgrade then.
    SELECT COUNT(*) INTO @tbl_exists
    FROM information_schema.tables
    WHERE table_schema = @db AND table_name = tbl;

    IF @tbl_exists = 1 AND @exists = 0 THEN
        SET @sql = CONCAT('ALTER TABLE `', tbl, '` ADD COLUMN `', col, '` ', col_def);
        PREPARE stmt FROM @sql;
        EXECUTE stmt;
        DEALLOCATE PREPARE stmt;
    END IF;
END//
DELIMITER ;

-- ─── ahg_dropdown: add taxonomy_section ──────────────────────────────
CALL add_column_if_missing('ahg_dropdown', 'taxonomy_section',
    "VARCHAR(50) NULL COMMENT 'UI section grouping' AFTER `is_active`");

-- Add index on taxonomy_section if not exists
SET @db = DATABASE();
SELECT COUNT(*) INTO @idx_exists
FROM information_schema.statistics
WHERE table_schema = @db AND table_name = 'ahg_dropdown' AND index_name = 'idx_section';
SELECT COUNT(*) INTO @tbl_exists FROM information_schema.tables WHERE table_schema = @db AND table_name = 'ahg_dropdown';

SET @sql = IF(@idx_exists = 0 AND @tbl_exists = 1,
    'ALTER TABLE `ahg_dropdown` ADD INDEX `idx_section` (`taxonomy_section`)',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- ahg_error_log: collapse repeats of the same fault into one counted row.
-- Without these three columns ErrorNotificationService keeps its previous
-- row-per-error behaviour, so this upgrade is additive and safe to skip.
CALL add_column_if_missing('ahg_error_log', 'signature', 'CHAR(32) NULL COMMENT ''md5(file:line:message) - groups repeats of one fault''');
CALL add_column_if_missing('ahg_error_log', 'occurrences', 'INT NOT NULL DEFAULT 1 COMMENT ''times this signature was seen in the window''');
CALL add_column_if_missing('ahg_error_log', 'last_seen_at', 'DATETIME NULL COMMENT ''most recent occurrence; NULL means it happened once, at created_at''');

-- Index the signature: every log write now looks up the most recent row for it.
SET @db = DATABASE();
SELECT COUNT(*) INTO @idx_exists
FROM information_schema.statistics
WHERE table_schema = @db AND table_name = 'ahg_error_log' AND index_name = 'idx_signature';
SELECT COUNT(*) INTO @tbl_exists FROM information_schema.tables WHERE table_schema = @db AND table_name = 'ahg_error_log';

SET @sql = IF(@idx_exists = 0 AND @tbl_exists = 1,
    'ALTER TABLE `ahg_error_log` ADD INDEX `idx_signature` (`signature`, `id`)',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- research_project_resource: uploaded documents alongside external links.
-- Additive; without these the plugin still stores links, it just cannot hold a file.
CALL add_column_if_missing('research_project_resource', 'file_path', 'VARCHAR(500) NULL COMMENT ''path under uploads/, set when resource_type = document''');
CALL add_column_if_missing('research_project_resource', 'file_name', 'VARCHAR(255) NULL COMMENT ''original filename, for display and download''');
CALL add_column_if_missing('research_project_resource', 'file_size', 'BIGINT NULL COMMENT ''bytes, as accepted''');
CALL add_column_if_missing('research_project_resource', 'mime_type', 'VARCHAR(127) NULL COMMENT ''detected from magic bytes, not the browser claim''');

-- Cleanup
DROP PROCEDURE IF EXISTS add_column_if_missing;
