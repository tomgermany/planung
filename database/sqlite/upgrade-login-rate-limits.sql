-- Einmaliges Upgrade für bestehende SQLite-Datenbanken.
-- Erweitert die erlaubten Buckets des Login-/Refresh-Rate-Limiters.
-- Vorher ein vollständiges Backup erstellen.

PRAGMA foreign_keys = OFF;

CREATE TABLE login_rate_limits_new (
    bucket_type TEXT NOT NULL,
    identifier_hash TEXT NOT NULL,
    window_started_at TEXT NOT NULL,
    attempt_count INTEGER NOT NULL DEFAULT 0,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (bucket_type, identifier_hash),
    CONSTRAINT chk_login_rate_limits_bucket CHECK (
        bucket_type IN ('ip', 'account_ip', 'account', 'refresh_ip', 'refresh_token', 'password_account', 'password_ip')
    )
);

INSERT INTO login_rate_limits_new
    (bucket_type, identifier_hash, window_started_at, attempt_count, updated_at)
SELECT bucket_type, identifier_hash, window_started_at, attempt_count, updated_at
FROM login_rate_limits;

DROP TABLE login_rate_limits;
ALTER TABLE login_rate_limits_new RENAME TO login_rate_limits;
CREATE INDEX IF NOT EXISTS idx_login_rate_limits_window
    ON login_rate_limits (window_started_at);

PRAGMA foreign_keys = ON;
