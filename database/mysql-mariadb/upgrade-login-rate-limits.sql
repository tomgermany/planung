-- Upgrade für bestehende MySQL-8-/MariaDB-Datenbanken.
-- Vorher ein vollständiges Backup erstellen. Bestehende Rate-Limit-Zähler bleiben erhalten.
-- Die Check-Constraint wird auf die aktuellen Bucket-Typen erweitert.
-- Das Skript kann mehrfach ausgeführt werden.

ALTER TABLE login_rate_limits
    DROP CHECK chk_login_rate_limits_bucket,
    ADD CONSTRAINT chk_login_rate_limits_bucket
        CHECK (bucket_type IN (
            'ip',
            'account_ip',
            'account',
            'refresh_ip',
            'refresh_token',
            'password_account',
            'password_ip'
        ));
