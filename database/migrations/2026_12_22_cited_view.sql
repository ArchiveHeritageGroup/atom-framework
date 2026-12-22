-- #321: cite these results - a stored snapshot of a GLAM browse view or an assistant answer.
-- Parameters, date, count, versions and index generation only: never a record title.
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
