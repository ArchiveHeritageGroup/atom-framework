-- =============================================================================
-- AtoM Framework + AHG Plugins - Complete Schema
-- Generated: 2025-12-29 14:22:32
-- Custom tables: 295
-- =============================================================================

SET FOREIGN_KEY_CHECKS=0;
SET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';
-- Table: atom_extension
CREATE TABLE IF NOT EXISTS `atom_extension` (
  `id` int NOT NULL AUTO_INCREMENT,
  `machine_name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `display_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `version` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `author` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `license` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT 'GPL-3.0',
  `status` VARCHAR(57) COLLATE utf8mb4_unicode_ci DEFAULT 'installed' COMMENT 'installed, enabled, disabled, pending_removal',
  `protection_level` VARCHAR(42) COLLATE utf8mb4_unicode_ci DEFAULT 'extension' COMMENT 'core, system, theme, extension',
  `theme_support` json DEFAULT NULL,
  `requires_framework` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `requires_atom` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `requires_php` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dependencies` json DEFAULT NULL,
  `optional_dependencies` json DEFAULT NULL,
  `tables_created` json DEFAULT NULL,
  `shared_tables` json DEFAULT NULL,
  `helpers` json DEFAULT NULL,
  `install_task` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `uninstall_task` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `config_path` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `installed_at` datetime DEFAULT NULL,
  `enabled_at` datetime DEFAULT NULL,
  `disabled_at` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_machine_name` (`machine_name`),
  KEY `idx_status` (`status`)
) ENGINE=InnoDB AUTO_INCREMENT=13 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- Table: atom_extension_admin
CREATE TABLE IF NOT EXISTS `atom_extension_admin` (
  `id` int NOT NULL AUTO_INCREMENT,
  `extension_id` int NOT NULL,
  `admin_key` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `section` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `title` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `icon` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `route` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `route_params` json DEFAULT NULL,
  `permissions` json DEFAULT NULL,
  `badge_callback` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sort_order` int DEFAULT '100',
  `is_enabled` tinyint(1) DEFAULT '1',
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_admin_key` (`admin_key`),
  KEY `fk_admin_extension` (`extension_id`),
  CONSTRAINT `fk_admin_extension` FOREIGN KEY (`extension_id`) REFERENCES `atom_extension` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- Table: atom_extension_audit
CREATE TABLE IF NOT EXISTS `atom_extension_audit` (
  `id` int NOT NULL AUTO_INCREMENT,
  `extension_id` int DEFAULT NULL,
  `extension_name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `action` VARCHAR(157) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'discovered, installed, enabled, disabled, uninstalled, upgraded, downgraded, backup_created, backup_restored, data_deleted, config_changed, error',
  `performed_by` int DEFAULT NULL,
  `details` json DEFAULT NULL,
  `ip_address` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_extension_name` (`extension_name`),
  KEY `idx_action` (`action`),
  KEY `idx_created` (`created_at`)
) ENGINE=InnoDB AUTO_INCREMENT=22 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- Table: atom_extension_menu
CREATE TABLE IF NOT EXISTS `atom_extension_menu` (
  `id` int NOT NULL AUTO_INCREMENT,
  `extension_id` int NOT NULL,
  `menu_key` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `parent_key` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `menu_location` VARCHAR(45) COLLATE utf8mb4_unicode_ci DEFAULT 'main' COMMENT 'main, admin, user, footer, mobile',
  `title` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `title_i18n` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `icon` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `route` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `route_params` json DEFAULT NULL,
  `badge_callback` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `badge_cache_ttl` int DEFAULT '60',
  `visibility_callback` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `permissions` json DEFAULT NULL,
  `context` json DEFAULT NULL,
  `sort_order` int DEFAULT '100',
  `is_enabled` tinyint(1) DEFAULT '1',
  `is_separator` tinyint(1) DEFAULT '0',
  `css_class` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `target` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_menu_key` (`menu_key`),
  KEY `fk_menu_extension` (`extension_id`),
  CONSTRAINT `fk_menu_extension` FOREIGN KEY (`extension_id`) REFERENCES `atom_extension` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- Table: atom_extension_pending_deletion
CREATE TABLE IF NOT EXISTS `atom_extension_pending_deletion` (
  `id` int NOT NULL AUTO_INCREMENT,
  `extension_name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `table_name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `record_count` int DEFAULT '0',
  `backup_path` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `backup_size` bigint DEFAULT NULL,
  `delete_after` datetime NOT NULL,
  `status` VARCHAR(69) COLLATE utf8mb4_unicode_ci DEFAULT 'pending' COMMENT 'pending, processing, deleted, restored, cancelled, failed',
  `error_message` text COLLATE utf8mb4_unicode_ci,
  `processed_at` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_extension_name` (`extension_name`),
  KEY `idx_status` (`status`),
  KEY `idx_delete_after` (`delete_after`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- Table: atom_extension_setting
CREATE TABLE IF NOT EXISTS `atom_extension_setting` (
  `id` int NOT NULL AUTO_INCREMENT,
  `extension_id` int DEFAULT NULL,
  `setting_key` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `setting_value` text COLLATE utf8mb4_unicode_ci,
  `setting_type` VARCHAR(49) COLLATE utf8mb4_unicode_ci DEFAULT 'string' COMMENT 'string, integer, boolean, json, array',
  `description` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_system` tinyint(1) DEFAULT '0',
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_extension_setting` (`extension_id`,`setting_key`),
  CONSTRAINT `fk_setting_extension` FOREIGN KEY (`extension_id`) REFERENCES `atom_extension` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- Table: atom_extension_widget
CREATE TABLE IF NOT EXISTS `atom_extension_widget` (
  `id` int NOT NULL AUTO_INCREMENT,
  `extension_id` int NOT NULL,
  `widget_key` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `widget_type` VARCHAR(55) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'stat_card, chart, list, table, html, custom',
  `title` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `icon` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `data_callback` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `template` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dashboard` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT 'central',
  `section` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cache_ttl` int DEFAULT '300',
  `sort_order` int DEFAULT '100',
  `is_enabled` tinyint(1) DEFAULT '1',
  `config` json DEFAULT NULL,
  `permissions` json DEFAULT NULL,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_widget_key` (`widget_key`),
  KEY `fk_widget_extension` (`extension_id`),
  CONSTRAINT `fk_widget_extension` FOREIGN KEY (`extension_id`) REFERENCES `atom_extension` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- Table: atom_framework_migrations
CREATE TABLE IF NOT EXISTS `atom_framework_migrations` (
  `id` int NOT NULL AUTO_INCREMENT,
  `migration` varchar(255) NOT NULL,
  `executed_at` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `migration` (`migration`)
) ENGINE=InnoDB AUTO_INCREMENT=13 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
-- Table: atom_migrations
CREATE TABLE IF NOT EXISTS `atom_migrations` (
  `id` int NOT NULL AUTO_INCREMENT,
  `migration` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `batch` int NOT NULL,
  `executed_at` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `migration` (`migration`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- Table: atom_plugin
CREATE TABLE IF NOT EXISTS `atom_plugin` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `class_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `version` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `author` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `category` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT 'ahg',
  `is_enabled` tinyint(1) DEFAULT '0',
  `is_core` tinyint(1) DEFAULT '0',
  `is_locked` tinyint(1) DEFAULT '0',
  `status` VARCHAR(57) DEFAULT 'enabled' COMMENT 'installed, enabled, disabled, pending_removal',
  `load_order` int DEFAULT '100',
  `plugin_path` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `settings` json DEFAULT NULL,
  `record_check_query` text COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'SQL query to check if plugin has associated records',
  `enabled_at` timestamp NULL DEFAULT NULL,
  `disabled_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`),
  KEY `idx_is_enabled` (`is_enabled`),
  KEY `idx_category` (`category`),
  KEY `idx_load_order` (`load_order`)
) ENGINE=InnoDB AUTO_INCREMENT=83 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- Table: atom_plugin_audit
CREATE TABLE IF NOT EXISTS `atom_plugin_audit` (
  `id` int NOT NULL AUTO_INCREMENT,
  `plugin_name` varchar(255) NOT NULL,
  `action` varchar(50) NOT NULL,
  `previous_state` varchar(50) DEFAULT NULL,
  `new_state` varchar(50) DEFAULT NULL,
  `reason` text,
  `user_id` int DEFAULT NULL,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_plugin` (`plugin_name`),
  KEY `idx_created` (`created_at`)
) ENGINE=InnoDB AUTO_INCREMENT=30 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
-- Table: atom_plugin_dependency
CREATE TABLE IF NOT EXISTS `atom_plugin_dependency` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `plugin_id` bigint unsigned NOT NULL,
  `requires_plugin` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `min_version` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `max_version` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_optional` tinyint(1) DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_plugin_dependency` (`plugin_id`,`requires_plugin`),
  KEY `idx_requires_plugin` (`requires_plugin`),
  CONSTRAINT `atom_plugin_dependency_ibfk_1` FOREIGN KEY (`plugin_id`) REFERENCES `atom_plugin` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- Table: atom_plugin_hook
CREATE TABLE IF NOT EXISTS `atom_plugin_hook` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `plugin_id` bigint unsigned NOT NULL,
  `event_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `listener_class` varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL,
  `listener_method` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `priority` int DEFAULT '0',
  `is_active` tinyint(1) DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `plugin_id` (`plugin_id`),
  KEY `idx_event_name` (`event_name`),
  KEY `idx_event_active` (`event_name`,`is_active`),
  CONSTRAINT `atom_plugin_hook_ibfk_1` FOREIGN KEY (`plugin_id`) REFERENCES `atom_plugin` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- Table: information_object_physical_location
CREATE TABLE IF NOT EXISTS `information_object_physical_location` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `information_object_id` int NOT NULL,
  `physical_object_id` int DEFAULT NULL COMMENT 'Link to physical_object container',
  `shelf` varchar(50) DEFAULT NULL,
  `row` varchar(50) DEFAULT NULL,
  `position` varchar(50) DEFAULT NULL,
  `box_number` varchar(50) DEFAULT NULL,
  `folder_number` varchar(50) DEFAULT NULL,
  `item_number` varchar(50) DEFAULT NULL,
  `barcode` varchar(100) DEFAULT NULL,
  `extent_value` decimal(10,2) DEFAULT NULL,
  `extent_unit` varchar(50) DEFAULT NULL COMMENT 'items, pages, cm, etc',
  `condition_status` VARCHAR(49) DEFAULT NULL COMMENT 'excellent, good, fair, poor, critical',
  `condition_notes` text,
  `access_status` VARCHAR(59) DEFAULT 'available' COMMENT 'available, in_use, restricted, offsite, missing',
  `last_accessed_at` datetime DEFAULT NULL,
  `accessed_by` varchar(255) DEFAULT NULL,
  `notes` text,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_info_object` (`information_object_id`),
  KEY `idx_physical_object` (`physical_object_id`),
  KEY `idx_barcode` (`barcode`),
  KEY `idx_access_status` (`access_status`)
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
-- Table: level_of_description_sector
CREATE TABLE IF NOT EXISTS `level_of_description_sector` (
  `id` int NOT NULL AUTO_INCREMENT,
  `term_id` int NOT NULL,
  `sector` varchar(50) NOT NULL,
  `display_order` int DEFAULT '0',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_term_sector` (`term_id`,`sector`),
  KEY `idx_sector` (`sector`),
  KEY `idx_term` (`term_id`)
) ENGINE=InnoDB AUTO_INCREMENT=65 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
-- =====================================================
-- Default Level of Description Sector Mappings
-- Uses name lookup to handle different term IDs across installations
-- =====================================================
-- Archive sector (ISAD standard levels)
INSERT IGNORE INTO level_of_description_sector (term_id, sector, display_order, created_at)
SELECT t.id, 'archive', 10, NOW() FROM term t JOIN term_i18n ti ON t.id = ti.id AND ti.culture = 'en' WHERE t.taxonomy_id = 34 AND ti.name = 'Record group';
INSERT IGNORE INTO level_of_description_sector (term_id, sector, display_order, created_at)
SELECT t.id, 'archive', 20, NOW() FROM term t JOIN term_i18n ti ON t.id = ti.id AND ti.culture = 'en' WHERE t.taxonomy_id = 34 AND ti.name = 'Fonds';
INSERT IGNORE INTO level_of_description_sector (term_id, sector, display_order, created_at)
SELECT t.id, 'archive', 30, NOW() FROM term t JOIN term_i18n ti ON t.id = ti.id AND ti.culture = 'en' WHERE t.taxonomy_id = 34 AND ti.name = 'Subfonds';
INSERT IGNORE INTO level_of_description_sector (term_id, sector, display_order, created_at)
SELECT t.id, 'archive', 40, NOW() FROM term t JOIN term_i18n ti ON t.id = ti.id AND ti.culture = 'en' WHERE t.taxonomy_id = 34 AND ti.name = 'Collection';
INSERT IGNORE INTO level_of_description_sector (term_id, sector, display_order, created_at)
SELECT t.id, 'archive', 50, NOW() FROM term t JOIN term_i18n ti ON t.id = ti.id AND ti.culture = 'en' WHERE t.taxonomy_id = 34 AND ti.name = 'Series';
INSERT IGNORE INTO level_of_description_sector (term_id, sector, display_order, created_at)
SELECT t.id, 'archive', 60, NOW() FROM term t JOIN term_i18n ti ON t.id = ti.id AND ti.culture = 'en' WHERE t.taxonomy_id = 34 AND ti.name = 'Subseries';
INSERT IGNORE INTO level_of_description_sector (term_id, sector, display_order, created_at)
SELECT t.id, 'archive', 70, NOW() FROM term t JOIN term_i18n ti ON t.id = ti.id AND ti.culture = 'en' WHERE t.taxonomy_id = 34 AND ti.name = 'File';
INSERT IGNORE INTO level_of_description_sector (term_id, sector, display_order, created_at)
SELECT t.id, 'archive', 80, NOW() FROM term t JOIN term_i18n ti ON t.id = ti.id AND ti.culture = 'en' WHERE t.taxonomy_id = 34 AND ti.name = 'Item';
INSERT IGNORE INTO level_of_description_sector (term_id, sector, display_order, created_at)
SELECT t.id, 'archive', 90, NOW() FROM term t JOIN term_i18n ti ON t.id = ti.id AND ti.culture = 'en' WHERE t.taxonomy_id = 34 AND ti.name = 'Part';
-- Museum sector
INSERT IGNORE INTO level_of_description_sector (term_id, sector, display_order, created_at)
SELECT t.id, 'museum', 10, NOW() FROM term t JOIN term_i18n ti ON t.id = ti.id AND ti.culture = 'en' WHERE t.taxonomy_id = 34 AND ti.name = '3D Model';
INSERT IGNORE INTO level_of_description_sector (term_id, sector, display_order, created_at)
SELECT t.id, 'museum', 20, NOW() FROM term t JOIN term_i18n ti ON t.id = ti.id AND ti.culture = 'en' WHERE t.taxonomy_id = 34 AND ti.name = 'Artifact';
INSERT IGNORE INTO level_of_description_sector (term_id, sector, display_order, created_at)
SELECT t.id, 'museum', 30, NOW() FROM term t JOIN term_i18n ti ON t.id = ti.id AND ti.culture = 'en' WHERE t.taxonomy_id = 34 AND ti.name = 'Artwork';
INSERT IGNORE INTO level_of_description_sector (term_id, sector, display_order, created_at)
SELECT t.id, 'museum', 40, NOW() FROM term t JOIN term_i18n ti ON t.id = ti.id AND ti.culture = 'en' WHERE t.taxonomy_id = 34 AND ti.name = 'Installation';
INSERT IGNORE INTO level_of_description_sector (term_id, sector, display_order, created_at)
SELECT t.id, 'museum', 50, NOW() FROM term t JOIN term_i18n ti ON t.id = ti.id AND ti.culture = 'en' WHERE t.taxonomy_id = 34 AND ti.name = 'Object';
INSERT IGNORE INTO level_of_description_sector (term_id, sector, display_order, created_at)
SELECT t.id, 'museum', 60, NOW() FROM term t JOIN term_i18n ti ON t.id = ti.id AND ti.culture = 'en' WHERE t.taxonomy_id = 34 AND ti.name = 'Specimen';
-- Library sector
INSERT IGNORE INTO level_of_description_sector (term_id, sector, display_order, created_at)
SELECT t.id, 'library', 10, NOW() FROM term t JOIN term_i18n ti ON t.id = ti.id AND ti.culture = 'en' WHERE t.taxonomy_id = 34 AND ti.name = 'Book';
INSERT IGNORE INTO level_of_description_sector (term_id, sector, display_order, created_at)
SELECT t.id, 'library', 20, NOW() FROM term t JOIN term_i18n ti ON t.id = ti.id AND ti.culture = 'en' WHERE t.taxonomy_id = 34 AND ti.name = 'Monograph';
INSERT IGNORE INTO level_of_description_sector (term_id, sector, display_order, created_at)
SELECT t.id, 'library', 30, NOW() FROM term t JOIN term_i18n ti ON t.id = ti.id AND ti.culture = 'en' WHERE t.taxonomy_id = 34 AND ti.name = 'Periodical';
INSERT IGNORE INTO level_of_description_sector (term_id, sector, display_order, created_at)
SELECT t.id, 'library', 40, NOW() FROM term t JOIN term_i18n ti ON t.id = ti.id AND ti.culture = 'en' WHERE t.taxonomy_id = 34 AND ti.name = 'Journal';
INSERT IGNORE INTO level_of_description_sector (term_id, sector, display_order, created_at)
SELECT t.id, 'library', 45, NOW() FROM term t JOIN term_i18n ti ON t.id = ti.id AND ti.culture = 'en' WHERE t.taxonomy_id = 34 AND ti.name = 'Article';
INSERT IGNORE INTO level_of_description_sector (term_id, sector, display_order, created_at)
SELECT t.id, 'library', 50, NOW() FROM term t JOIN term_i18n ti ON t.id = ti.id AND ti.culture = 'en' WHERE t.taxonomy_id = 34 AND ti.name = 'Manuscript';
INSERT IGNORE INTO level_of_description_sector (term_id, sector, display_order, created_at)
SELECT t.id, 'library', 60, NOW() FROM term t JOIN term_i18n ti ON t.id = ti.id AND ti.culture = 'en' WHERE t.taxonomy_id = 34 AND ti.name = 'Document';
-- Gallery sector
INSERT IGNORE INTO level_of_description_sector (term_id, sector, display_order, created_at)
SELECT t.id, 'gallery', 10, NOW() FROM term t JOIN term_i18n ti ON t.id = ti.id AND ti.culture = 'en' WHERE t.taxonomy_id = 34 AND ti.name = 'Artwork';
INSERT IGNORE INTO level_of_description_sector (term_id, sector, display_order, created_at)
SELECT t.id, 'gallery', 20, NOW() FROM term t JOIN term_i18n ti ON t.id = ti.id AND ti.culture = 'en' WHERE t.taxonomy_id = 34 AND ti.name = 'Photograph';
INSERT IGNORE INTO level_of_description_sector (term_id, sector, display_order, created_at)
SELECT t.id, 'gallery', 40, NOW() FROM term t JOIN term_i18n ti ON t.id = ti.id AND ti.culture = 'en' WHERE t.taxonomy_id = 34 AND ti.name = 'Installation';
-- DAM sector
INSERT IGNORE INTO level_of_description_sector (term_id, sector, display_order, created_at)
SELECT t.id, 'dam', 10, NOW() FROM term t JOIN term_i18n ti ON t.id = ti.id AND ti.culture = 'en' WHERE t.taxonomy_id = 34 AND ti.name = 'Photograph';
INSERT IGNORE INTO level_of_description_sector (term_id, sector, display_order, created_at)
SELECT t.id, 'dam', 20, NOW() FROM term t JOIN term_i18n ti ON t.id = ti.id AND ti.culture = 'en' WHERE t.taxonomy_id = 34 AND ti.name = 'Audio';
INSERT IGNORE INTO level_of_description_sector (term_id, sector, display_order, created_at)
SELECT t.id, 'dam', 30, NOW() FROM term t JOIN term_i18n ti ON t.id = ti.id AND ti.culture = 'en' WHERE t.taxonomy_id = 34 AND ti.name = 'Video';
INSERT IGNORE INTO level_of_description_sector (term_id, sector, display_order, created_at)
SELECT t.id, 'dam', 40, NOW() FROM term t JOIN term_i18n ti ON t.id = ti.id AND ti.culture = 'en' WHERE t.taxonomy_id = 34 AND ti.name = 'Image';
INSERT IGNORE INTO level_of_description_sector (term_id, sector, display_order, created_at)
SELECT t.id, 'dam', 50, NOW() FROM term t JOIN term_i18n ti ON t.id = ti.id AND ti.culture = 'en' WHERE t.taxonomy_id = 34 AND ti.name = 'Document';
INSERT IGNORE INTO level_of_description_sector (term_id, sector, display_order, created_at)
SELECT t.id, 'dam', 60, NOW() FROM term t JOIN term_i18n ti ON t.id = ti.id AND ti.culture = 'en' WHERE t.taxonomy_id = 34 AND ti.name = '3D Model';
INSERT IGNORE INTO level_of_description_sector (term_id, sector, display_order, created_at)
SELECT t.id, 'dam', 70, NOW() FROM term t JOIN term_i18n ti ON t.id = ti.id AND ti.culture = 'en' WHERE t.taxonomy_id = 34 AND ti.name = 'Dataset';
-- Table: workflow_history
CREATE TABLE IF NOT EXISTS `workflow_history` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `workflow_instance_id` bigint unsigned NOT NULL,
  `from_state` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `to_state` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `transition` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `user_id` int unsigned NOT NULL,
  `comment` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_wh_instance` (`workflow_instance_id`),
  KEY `idx_wh_created` (`created_at`),
  CONSTRAINT `workflow_history_workflow_instance_id_foreign` FOREIGN KEY (`workflow_instance_id`) REFERENCES `workflow_instance` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- Table: workflow_instance
CREATE TABLE IF NOT EXISTS `workflow_instance` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `workflow_id` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `entity_type` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `entity_id` int unsigned NOT NULL,
  `current_state` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `is_complete` tinyint(1) NOT NULL DEFAULT '0',
  `metadata` json DEFAULT NULL,
  `created_by` int unsigned NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `completed_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_wi_workflow` (`workflow_id`),
  KEY `idx_wi_entity` (`entity_type`,`entity_id`),
  KEY `idx_wi_state` (`current_state`),
  KEY `idx_wi_complete` (`is_complete`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS=1;
-- Migration tracking table
CREATE TABLE IF NOT EXISTS atom_migration (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  migration VARCHAR(255) NOT NULL UNIQUE,
  batch INT NOT NULL DEFAULT 1,
  executed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- =============================================================================
-- SEED DATA: Required AHG Plugins (DO NOT REMOVE)
-- =============================================================================
-- Required plugins into atom_plugin (for Symfony/AtoM loading)
INSERT INTO atom_plugin (name, class_name, is_enabled, is_core, is_locked, load_order, category, created_at, updated_at)
VALUES
('ahgCorePlugin', 'ahgCorePluginConfiguration', 1, 1, 1, 5, 'ahg', NOW(), NOW()),
('ahgThemeB5Plugin', 'ahgThemeB5PluginConfiguration', 0, 1, 1, 10, 'theme', NOW(), NOW()),
('ahgSecurityClearancePlugin', 'ahgSecurityClearancePluginConfiguration', 1, 1, 1, 20, 'ahg', NOW(), NOW()),
('ahgDisplayPlugin', 'ahgDisplayPluginConfiguration', 1, 1, 1, 30, 'ahg', NOW(), NOW())
ON DUPLICATE KEY UPDATE is_core = 1, is_locked = 1;
-- Required plugins into atom_extension (for extension manager)
INSERT INTO atom_extension (machine_name, display_name, version, description, status, protection_level, installed_at, enabled_at, created_at)
VALUES
('ahgCorePlugin', 'AHG Core', '1.0.0', 'Core framework components required by all AHG plugins', 'enabled', 'system', NOW(), NOW(), NOW()),
('ahgThemeB5Plugin', 'AHG Bootstrap 5 Theme', '1.0.0', 'AHG Bootstrap 5 theme with enhanced UI', 'enabled', 'system', NOW(), NOW(), NOW()),
('ahgSecurityClearancePlugin', 'Security Clearance', '1.0.0', 'Security classification system for records', 'enabled', 'system', NOW(), NOW(), NOW()),
('ahgDisplayPlugin', 'Display Mode Manager', '1.0.0', 'Display mode switching for GLAM sectors', 'enabled', 'system', NOW(), NOW(), NOW())
ON DUPLICATE KEY UPDATE protection_level = 'system';

-- ahg_settings is the AHG-wide settings store, read by AhgSettingsService. Fifteen
-- framework files and thirty-five plugins depend on it, so it belongs here and not
-- to any one plugin. It was briefly assigned to ahgMultiTenantPlugin when the
-- installer was split per plugin, which left it uncreated on a fresh install -
-- ahgMultiTenantPlugin ships disabled.
CREATE TABLE IF NOT EXISTS ahg_settings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    setting_key VARCHAR(100) NOT NULL UNIQUE,
    setting_value TEXT,
    setting_type VARCHAR(49) COMMENT 'string, integer, boolean, json, float' DEFAULT 'string',
    setting_group VARCHAR(50) NOT NULL DEFAULT 'general',
    description VARCHAR(500),
    is_sensitive TINYINT(1) DEFAULT 0,
    updated_by INT,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_setting_group (setting_group),
    FOREIGN KEY (updated_by) REFERENCES user(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Which rows in AtoM's `menu` table a plugin created.
--
-- Without this, removal has to be re-derived from whatever the manifest currently
-- declares - so dropping an entry from a manifest, or renaming one, leaves the old
-- row behind for good. Ownership is recorded when the row is created, so disabling
-- a plugin removes exactly what it added regardless of what the manifest says now.
--
-- created_by_plugin separates the two ways a plugin comes to own a row. It may have
-- created it, in which case removing it on disable is right. Or the row already
-- existed and was adopted so that re-enabling would not duplicate it - and adopting
-- is not authorship. Base AtoM's own entries match plugin manifests on name and
-- path often enough that treating adoption as ownership deleted the browse and add
-- menus wholesale on a live instance.
--
-- Deliberately not atom_extension_menu: that is an unused parallel menu design with
-- its own routes and permissions, keyed to atom_extension, and a plugin enabled
-- through atom_plugin alone has no row there to reference.
CREATE TABLE IF NOT EXISTS `atom_plugin_menu` (
  `id` int NOT NULL AUTO_INCREMENT,
  `plugin_name` varchar(255) NOT NULL,
  `menu_id` int NOT NULL COMMENT 'menu.id of the row this plugin created or adopted',
  `menu_name` varchar(255) NOT NULL COMMENT 'the name it was created with',
  `menu_path` varchar(255) NOT NULL COMMENT 'the path it was created with',
  `created_by_plugin` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = this plugin created the row and may delete it; 0 = adopted, never delete',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_plugin_menu` (`plugin_name`, `menu_id`),
  KEY `idx_plugin` (`plugin_name`),
  KEY `idx_menu` (`menu_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ahg_password_reset: outstanding password-reset tokens, one per user.
-- The reset code used to write user.reset_token / reset_token_expiry, columns base
-- AtoM's user table does not have: the write failed into the log, the email went
-- out anyway, and the link in it crashed. Base tables are not altered, so the
-- token lives here. Only a SHA-256 hash is stored; the token exists in the email.
CREATE TABLE IF NOT EXISTS ahg_password_reset (
    user_id INT NOT NULL COMMENT 'user.id - one outstanding reset per user',
    token_hash CHAR(64) NOT NULL COMMENT 'sha256 of the emailed token',
    expires_at DATETIME NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id),
    UNIQUE KEY uniq_token_hash (token_hash),
    CONSTRAINT fk_ahg_password_reset_user FOREIGN KEY (user_id) REFERENCES user (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ahg_dropdown_column_map: which table column takes its values from which
-- ahg_dropdown list (read by DropdownService). It existed only as the migration
-- 2026_03_08_dropdown_column_map.sql, which a new installation never runs, so
-- ahgLibraryPlugin's install stopped at its column mappings on a new site.
CREATE TABLE IF NOT EXISTS ahg_dropdown_column_map (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    table_name VARCHAR(100) NOT NULL,
    column_name VARCHAR(100) NOT NULL,
    taxonomy VARCHAR(100) NOT NULL COMMENT 'FK to ahg_dropdown.taxonomy',
    is_strict TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1=only dropdown values allowed, 0=freetext also allowed',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_table_column (table_name, column_name),
    KEY idx_taxonomy (taxonomy)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- AI exclusion (catalogue#334); same as database/migrations/2026_12_17_ai_exclusion.sql
CREATE TABLE IF NOT EXISTS ahg_ai_exclusion (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    object_id INT NOT NULL COMMENT 'information_object.id',
    mode VARCHAR(10) NOT NULL DEFAULT 'exclude' COMMENT 'exclude, allow',
    include_descendants TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1 = also covers the record''s lower levels',
    reason TEXT NOT NULL,
    set_by INT NULL COMMENT 'user.id',
    set_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_ai_exclusion_object (object_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ahg_ai_exclusion_history (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    object_id INT NOT NULL,
    action VARCHAR(10) NOT NULL COMMENT 'set, cleared',
    mode VARCHAR(10) NOT NULL COMMENT 'exclude, allow',
    include_descendants TINYINT(1) NOT NULL DEFAULT 1,
    reason TEXT NOT NULL,
    set_by INT NULL,
    set_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_ai_exclusion_history_object (object_id, set_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tables that were only in encryption_tables.sql and migrations/, so new sites never got them:
-- encryption, the job queue and the deleted files trash (#233).
CREATE TABLE IF NOT EXISTS `ahg_encrypted_fields` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `table_name` VARCHAR(100) NOT NULL,
    `column_name` VARCHAR(100) NOT NULL,
    `category` VARCHAR(50) NOT NULL,
    `is_encrypted` TINYINT(1) DEFAULT 0,
    `encrypted_at` DATETIME NULL,
    `algorithm` VARCHAR(50) DEFAULT 'aes-256-gcm',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `idx_table_column` (`table_name`, `column_name`),
    KEY `idx_category` (`category`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ahg_encryption_audit` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `action` VARCHAR(45) COMMENT 'encrypt, decrypt, rotate, migrate' NOT NULL,
    `target_type` VARCHAR(23) COMMENT 'file, field' NOT NULL,
    `target_id` VARCHAR(255) DEFAULT NULL,
    `target_table` VARCHAR(100) DEFAULT NULL,
    `target_column` VARCHAR(100) DEFAULT NULL,
    `user_id` INT DEFAULT NULL,
    `status` VARCHAR(28) COMMENT 'success, failure' DEFAULT 'success',
    `error_message` TEXT DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY `idx_action` (`action`),
    KEY `idx_target` (`target_type`, `target_id`(191))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ahg_queue_batch (
    id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(255) NOT NULL,
    queue       VARCHAR(100) NOT NULL DEFAULT 'default',
    status      VARCHAR(20)  NOT NULL DEFAULT 'pending' COMMENT 'pending, running, paused, completed, failed, cancelled',
    total_jobs      INT UNSIGNED NOT NULL DEFAULT 0,
    completed_jobs  INT UNSIGNED NOT NULL DEFAULT 0,
    failed_jobs     INT UNSIGNED NOT NULL DEFAULT 0,
    progress_percent DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    max_concurrent  INT UNSIGNED NOT NULL DEFAULT 5,
    delay_between_ms INT UNSIGNED NOT NULL DEFAULT 0,
    max_retries     INT UNSIGNED NOT NULL DEFAULT 3,
    options         JSON NULL,
    on_complete_callback VARCHAR(255) NULL,
    user_id     INT NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    started_at  DATETIME NULL,
    completed_at DATETIME NULL,
    updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_batch_status (status),
    INDEX idx_batch_queue (queue),
    INDEX idx_batch_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ahg_queue_job (
    id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    queue       VARCHAR(100) NOT NULL DEFAULT 'default',
    job_type    VARCHAR(255) NOT NULL COMMENT 'Handler identifier, e.g. ingest:commit',
    payload     JSON NULL,
    status      VARCHAR(20)  NOT NULL DEFAULT 'pending' COMMENT 'pending, reserved, running, completed, failed, cancelled',
    priority    TINYINT UNSIGNED NOT NULL DEFAULT 5 COMMENT '1=highest, 9=lowest',
    batch_id    BIGINT UNSIGNED NULL,
    chain_id    BIGINT UNSIGNED NULL,
    chain_order INT NULL,
    attempt_count   INT UNSIGNED NOT NULL DEFAULT 0,
    max_attempts    INT UNSIGNED NOT NULL DEFAULT 3,
    delay_seconds   INT UNSIGNED NOT NULL DEFAULT 0,
    backoff_strategy VARCHAR(20) NOT NULL DEFAULT 'exponential' COMMENT 'none, linear, exponential',
    available_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reserved_at     DATETIME NULL,
    started_at      DATETIME NULL,
    completed_at    DATETIME NULL,
    processing_time_ms INT UNSIGNED NULL,
    result_data     JSON NULL,
    error_message   TEXT NULL,
    error_code      VARCHAR(100) NULL,
    error_trace     TEXT NULL,
    worker_id       VARCHAR(100) NULL,
    user_id         INT NULL,
    progress_current INT UNSIGNED NOT NULL DEFAULT 0,
    progress_total   INT UNSIGNED NOT NULL DEFAULT 0,
    progress_message VARCHAR(500) NULL,
    rate_limit_group VARCHAR(100) NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_job_dispatch (queue, status, priority, available_at),
    INDEX idx_job_batch (batch_id),
    INDEX idx_job_chain (chain_id, chain_order),
    INDEX idx_job_worker (worker_id),
    INDEX idx_job_status (status),
    INDEX idx_job_user (user_id),
    INDEX idx_job_type (job_type),
    CONSTRAINT fk_job_batch FOREIGN KEY (batch_id) REFERENCES ahg_queue_batch(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ahg_queue_failed (
    id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    queue       VARCHAR(100) NOT NULL,
    job_type    VARCHAR(255) NOT NULL,
    payload     JSON NULL,
    error_message TEXT NULL,
    error_trace TEXT NULL,
    original_job_id BIGINT UNSIGNED NULL,
    batch_id    BIGINT UNSIGNED NULL,
    user_id     INT NULL,
    attempt_count INT UNSIGNED NOT NULL DEFAULT 0,
    failed_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_failed_queue (queue),
    INDEX idx_failed_job_type (job_type),
    INDEX idx_failed_original (original_job_id),
    INDEX idx_failed_at (failed_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ahg_queue_log (
    id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    job_id      BIGINT UNSIGNED NULL,
    batch_id    BIGINT UNSIGNED NULL,
    event_type  VARCHAR(50) NOT NULL COMMENT 'dispatched, reserved, started, completed, failed, retried, cancelled',
    message     VARCHAR(500) NULL,
    details     JSON NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_log_job (job_id),
    INDEX idx_log_batch (batch_id),
    INDEX idx_log_event (event_type),
    INDEX idx_log_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ahg_queue_rate_limit (
    id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    group_name  VARCHAR(100) NOT NULL,
    max_per_minute INT UNSIGNED NOT NULL DEFAULT 60,
    window_start DATETIME NULL,
    request_count INT UNSIGNED NOT NULL DEFAULT 0,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE INDEX idx_rate_group (group_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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

-- Cite these results (catalogue#321); same as database/migrations/2026_12_22_cited_view.sql
CREATE TABLE IF NOT EXISTS ahg_cited_view (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code CHAR(8) NOT NULL,
    kind VARCHAR(20) NOT NULL COMMENT 'browse, answer',
    params JSON NULL COMMENT 'browse parameters that decide the result set',
    query_text VARCHAR(500) NULL,
    result_count INT UNSIGNED NULL,
    viewer_scope VARCHAR(10) NOT NULL COMMENT 'public, staff: whose view was counted',
    software_version VARCHAR(100) NOT NULL,
    index_generation VARCHAR(64) NULL COMMENT 'Elasticsearch index uuid at the time',
    ai_model VARCHAR(128) NULL,
    ai_receipt CHAR(36) NULL COMMENT 'ahg_ai_inference.uuid of the answer',
    ai_receipt_hash CHAR(64) NULL,
    record_ids JSON NULL COMMENT 'AI answer: the records it rested on (ids only, never titles)',
    source_id BIGINT UNSIGNED NULL COMMENT 'ahg_ai_chatbot_message.id for an answer',
    created_by INT NULL,
    created_at DATETIME NOT NULL,
    UNIQUE KEY uq_cited_view_code (code),
    KEY idx_cited_view_source (kind, source_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Security tables (23 Dec 2026): failed-login lockout, two-factor login, display preference audit.
-- Same as database/migrations/2026_12_23_security_tables.sql, which brings existing sites up to date.
CREATE TABLE IF NOT EXISTS login_attempt (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    identifier VARCHAR(255) NOT NULL COMMENT 'email or username tried',
    ip_address VARCHAR(45) NOT NULL,
    success TINYINT(1) NOT NULL DEFAULT 0,
    attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_login_attempt_identifier (identifier, attempted_at),
    INDEX idx_login_attempt_ip (ip_address, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Login attempts for the failed-login lockout (LoginSecurityService)';

CREATE TABLE IF NOT EXISTS user_totp_secret (
    user_id INT NOT NULL PRIMARY KEY,
    secret VARCHAR(64) NOT NULL,
    verified TINYINT(1) NOT NULL DEFAULT 0,
    email_code VARCHAR(255) NULL,
    email_code_expires DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    enabled_at TIMESTAMP NULL,
    last_used_at TIMESTAMP NULL,
    recovery_codes_generated_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_totp_verified (verified),
    INDEX idx_enabled_at (enabled_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Authenticator app secrets and email codes for two-factor login (TotpService)';

CREATE TABLE IF NOT EXISTS display_mode_audit (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT NULL,
    module VARCHAR(100) NOT NULL,
    action VARCHAR(50) NOT NULL,
    old_value JSON NULL,
    new_value JSON NULL,
    scope VARCHAR(50) NULL DEFAULT 'user' COMMENT 'user, global',
    changed_by INT NULL,
    ip_address VARCHAR(45) NULL,
    user_agent VARCHAR(500) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_user (user_id),
    INDEX idx_module (module),
    INDEX idx_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='Changes to display preferences (DisplayPreferenceRepository, GlobalDisplaySettingsRepository)';

-- Outbound HTTP policy (#294). Same as database/migrations/2026_12_31_outbound_http_log.sql, which brings existing sites up to date.
CREATE TABLE IF NOT EXISTS outbound_http_log (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    created_at DATETIME NOT NULL,
    caller VARCHAR(255) NOT NULL COMMENT 'Class::method that made the call',
    method VARCHAR(10) NOT NULL,
    scheme VARCHAR(10) NOT NULL,
    host VARCHAR(255) NOT NULL,
    port INT NULL,
    path VARCHAR(500) NULL COMMENT 'no query string: queries can carry keys',
    resolved_ip VARCHAR(45) NULL,
    decision VARCHAR(20) NOT NULL COMMENT 'allowed, unlisted (monitor mode, let through), refused',
    reason VARCHAR(255) NULL,
    status_code SMALLINT NULL,
    error VARCHAR(255) NULL,
    duration_ms INT NULL,
    INDEX idx_outbound_created (created_at),
    INDEX idx_outbound_host (host, created_at),
    INDEX idx_outbound_decision (decision, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Outbound HTTP calls (OutboundPolicy)';
