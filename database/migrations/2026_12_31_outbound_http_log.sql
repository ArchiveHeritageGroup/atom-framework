-- Outbound HTTP policy (#294): one row per outside call or redirect hop.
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
