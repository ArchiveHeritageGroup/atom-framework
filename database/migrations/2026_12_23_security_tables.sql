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
