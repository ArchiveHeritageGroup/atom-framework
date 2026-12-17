-- Migration: AI exclusion (catalogue#334, AI4LAM principle 4)
-- Date: 2026-12-17
--
-- An editor's rule on an archival description: keep AI tools away from it ("exclude")
-- or let them use it despite a higher level or an ICIP default ("allow"), with the
-- reason. Read by AtomFramework\Services\AI\AiExclusionService. Every change is kept
-- in ahg_ai_exclusion_history.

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
