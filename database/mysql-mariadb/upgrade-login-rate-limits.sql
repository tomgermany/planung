-- Einmaliges Upgrade für bestehende MySQL-/MariaDB-Datenbanken.
-- Erweitert die erlaubten Buckets des Login-/Refresh-Rate-Limiters.
-- Vorher ein vollständiges Backup erstellen.

ALTER TABLE login_rate_limits
    DROP CONSTRAINT chk_login_rate_limits_bucket,
    ADD CONSTRAINT chk_login_rate_limits_bucket
        CHECK (bucket_type IN ('ip', 'account_ip', 'account', 'refresh_ip', 'refresh_token', 'password_account', 'password_ip'));
