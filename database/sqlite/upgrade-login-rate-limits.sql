-- SQLite-Upgrade für bestehende Datenbanken mit älteren Rate-Limit-Bucket-Typen.
-- Vorher ein vollständiges Backup erstellen. Bestehende Zähler bleiben erhalten.
-- Das Skript kann mehrfach ausgeführt werden.

PRAGMA foreign_keys = OFF;

DROP TABLE IF EXISTS login_rate_limits_upgrade;
ALTER TABLE login_rate_limits RENAME TO login_rate_limits_upgrade;

CREATE TABLE login_rate_limits (
    bucket_type TEXT NOT NULL,
    identifier_hash TEXT NOT NULL,
    window_started_at TEXT NOT NULL,
    attempt_count INTEGER NOT NULL DEFAULT 0,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (bucket_type, identifier_hash),
    CONSTRAINT chk_login_rate_limits_bucket CHECK (
        bucket_type IN (
            'ip',
            'account_ip',
            'account',
            'refresh_ip',
            'refresh_token',
            'password_account',
            'password_ip'
        )
    )
);

INSERT INTO login_rate_limits (
    bucket_type,
    identifier_hash,
    window_started_at,
    attempt_count,
    updated_at
)
SELECT
    bucket_type,
    identifier_hash,
    window_started_at,
    attempt_count,
    updated_at
FROM login_rate_limits_upgrade;

DROP TABLE login_rate_limits_upgrade;

CREATE INDEX IF NOT EXISTS idx_login_rate_limits_window
    ON login_rate_limits (window_started_at);

DROP TRIGGER IF EXISTS trg_login_rate_limits_updated_at;
CREATE TRIGGER trg_login_rate_limits_updated_at
AFTER UPDATE ON login_rate_limits
FOR EACH ROW
WHEN NEW.updated_at = OLD.updated_at
BEGIN
    UPDATE login_rate_limits SET updated_at = CURRENT_TIMESTAMP WHERE rowid = NEW.rowid;
END;

PRAGMA foreign_keys = ON;
