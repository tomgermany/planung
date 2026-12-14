-- Upgrade für eine bestehende SQLite-Datenbank.
-- Vorher ein vollständiges Backup erstellen. Dieses Skript ergänzt ausschließlich
-- die Tabellen für native App-Anmeldungen und verändert keine bestehenden Daten.
-- Es ist idempotent und kann bei Bedarf erneut ausgeführt werden.

-- Native App-Anmeldungen: Eine Zeile je App-Installation.
-- Die Installationskennung dient nur zur Wiedererkennung, niemals als Authentifizierungsnachweis.
CREATE TABLE IF NOT EXISTS mobile_devices (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    installation_id TEXT NOT NULL,
    platform TEXT NOT NULL,
    device_name TEXT NOT NULL DEFAULT 'Unbekanntes Gerät',
    app_version TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_seen_at TEXT NULL,
    revoked_at TEXT NULL,
    revoked_reason TEXT NULL,
    CONSTRAINT uq_mobile_devices_installation UNIQUE (user_id, installation_id),
    CONSTRAINT chk_mobile_devices_platform CHECK (platform IN ('android', 'ios')),
    CONSTRAINT fk_mobile_devices_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS mobile_refresh_tokens (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    device_id INTEGER NOT NULL,
    token_hash TEXT NOT NULL,
    token_family TEXT NOT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expires_at TEXT NOT NULL,
    family_expires_at TEXT NOT NULL,
    used_at TEXT NULL,
    revoked_at TEXT NULL,
    CONSTRAINT uq_mobile_refresh_token_hash UNIQUE (token_hash),
    CONSTRAINT fk_mobile_refresh_device FOREIGN KEY (device_id) REFERENCES mobile_devices (id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS mobile_access_tokens (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    device_id INTEGER NOT NULL,
    token_hash TEXT NOT NULL,
    token_family TEXT NOT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expires_at TEXT NOT NULL,
    revoked_at TEXT NULL,
    CONSTRAINT uq_mobile_access_token_hash UNIQUE (token_hash),
    CONSTRAINT fk_mobile_access_device FOREIGN KEY (device_id) REFERENCES mobile_devices (id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_mobile_devices_user_status
    ON mobile_devices (user_id, revoked_at, last_seen_at);
CREATE INDEX IF NOT EXISTS idx_mobile_refresh_device_family
    ON mobile_refresh_tokens (device_id, token_family);
CREATE INDEX IF NOT EXISTS idx_mobile_refresh_expiry
    ON mobile_refresh_tokens (expires_at);
CREATE INDEX IF NOT EXISTS idx_mobile_refresh_family_expiry
    ON mobile_refresh_tokens (family_expires_at);
CREATE INDEX IF NOT EXISTS idx_mobile_access_device_family
    ON mobile_access_tokens (device_id, token_family);
CREATE INDEX IF NOT EXISTS idx_mobile_access_expiry
    ON mobile_access_tokens (expires_at);


-- Intervallsteuerung für request-basierte Wartungsaufgaben.
CREATE TABLE IF NOT EXISTS app_maintenance_state (
    task_key TEXT PRIMARY KEY,
    last_run_at TEXT NULL
);
INSERT OR IGNORE INTO app_maintenance_state (task_key, last_run_at)
VALUES ('mobile_token_cleanup', NULL);


-- Teambezogene Gerätesperren; Audit-Historie wird in audit_events gespeichert.
CREATE TABLE IF NOT EXISTS mobile_device_team_restrictions (
    team_id INTEGER NOT NULL,
    device_id INTEGER NOT NULL,
    status TEXT NOT NULL CHECK (status IN ('blocked','revoked')),
    created_by INTEGER NULL,
    updated_by INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (team_id, device_id),
    FOREIGN KEY (team_id) REFERENCES teams(id) ON DELETE CASCADE,
    FOREIGN KEY (device_id) REFERENCES mobile_devices(id) ON DELETE CASCADE,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS idx_mobile_device_team_status
    ON mobile_device_team_restrictions(team_id, status);
