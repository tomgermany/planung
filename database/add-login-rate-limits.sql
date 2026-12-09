-- Einmalig auf einer bereits bestehenden Datenbank ausführen.
-- Neue Installationen erhalten diese Tabelle bereits über database/schema.sql.
CREATE TABLE IF NOT EXISTS login_rate_limits (
    bucket_type VARCHAR(16) NOT NULL,
    identifier_hash CHAR(64) NOT NULL,
    window_started_at DATETIME NOT NULL,
    attempt_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (bucket_type, identifier_hash),
    KEY idx_login_rate_limits_window (window_started_at),
    CONSTRAINT chk_login_rate_limits_bucket CHECK (bucket_type IN ('ip', 'account_ip'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
