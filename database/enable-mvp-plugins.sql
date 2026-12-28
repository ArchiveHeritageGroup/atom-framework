-- Register and switch on the MVP plugins. Run by bin/install (Step 6c) on every
-- install and re-run; ahgSettingsPlugin/testing/plugin-maturity-check.php
-- (CHECK_DB=<empty scratch DB>) runs the same file.
--
-- The caller sets @ahg_preview_plugins to a comma list of the plugins whose
-- extension.json says "maturity": "preview". For those:
--   - a NEW row is inserted with is_enabled = 0 (Preview is off on new installs);
--   - an EXISTING row keeps its is_enabled as it is (Preview never switches a
--     plugin off, and a re-run never switches it on either).
-- Every other plugin behaves as before: inserted as listed, switched on when the
-- row already exists. Deprecated plugins are treated as before.
SET @ahg_preview_plugins = IFNULL(@ahg_preview_plugins, '');

INSERT INTO atom_plugin (name, class_name, version, is_enabled, is_core, is_locked, load_order, category, description, created_at, updated_at) VALUES
('ahgCorePlugin', 'ahgCorePluginConfiguration', '1.0.0', FIND_IN_SET('ahgCorePlugin', @ahg_preview_plugins) = 0, 1, 1, 5, 'ahg', 'Core framework plugin', NOW(), NOW()),
('ahgThemeB5Plugin', 'ahgThemeB5PluginConfiguration', '1.2.0', 0, 1, 1, 10, 'theme', 'Bootstrap 5 theme', NOW(), NOW()),
('ahgSecurityClearancePlugin', 'ahgSecurityClearancePluginConfiguration', '1.0.0', FIND_IN_SET('ahgSecurityClearancePlugin', @ahg_preview_plugins) = 0, 1, 1, 20, 'ahg', 'Security classification system', NOW(), NOW()),
('ahgDisplayPlugin', 'ahgDisplayPluginConfiguration', '1.0.0', FIND_IN_SET('ahgDisplayPlugin', @ahg_preview_plugins) = 0, 1, 1, 30, 'ahg', 'GLAM browse and display profiles', NOW(), NOW()),
('ahgSettingsPlugin', 'ahgSettingsPluginConfiguration', '1.0.1', FIND_IN_SET('ahgSettingsPlugin', @ahg_preview_plugins) = 0, 1, 1, 15, 'admin', 'Admin settings and plugin management', NOW(), NOW()),
('ahgAuditTrailPlugin', 'ahgAuditTrailPluginConfiguration', '1.0.0', FIND_IN_SET('ahgAuditTrailPlugin', @ahg_preview_plugins) = 0, 0, 0, 40, 'ahg', 'Compliance audit trail', NOW(), NOW()),
('ahgBackupPlugin', 'ahgBackupPluginConfiguration', '1.0.0', FIND_IN_SET('ahgBackupPlugin', @ahg_preview_plugins) = 0, 0, 0, 50, 'ahg', 'Backup and restore', NOW(), NOW())
ON DUPLICATE KEY UPDATE
    -- Compared as bytes: the name column is utf8mb4_unicode_ci and the session
    -- variable takes the connection collation, which FIND_IN_SET refuses to mix.
    is_enabled = IF(FIND_IN_SET(CAST(name AS BINARY), CAST(@ahg_preview_plugins AS BINARY)) > 0, is_enabled, 1),
    version = VALUES(version),
    updated_at = NOW();
