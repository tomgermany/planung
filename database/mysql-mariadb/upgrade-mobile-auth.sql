-- Upgrade für bestehende MySQL-/MariaDB-Datenbanken.
-- Vorher ein vollständiges Backup erstellen. Dieses Skript ergänzt ausschließlich
-- die Tabellen für native App-Anmeldungen und verändert keine bestehenden Daten.
-- Es ist idempotent und kann bei Bedarf erneut ausgeführt werden.

-- Native App-Anmeldungen: Eine Zeile je App-Installation.
-- Die Installationskennung dient nur zur Wiedererkennung, niemals als Authentifizierungsnachweis.
CREATE TABLE IF NOT EXISTS mobile_devices (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NOT NULL,
    installation_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    platform VARCHAR(10) NOT NULL,
    device_name VARCHAR(80) NOT NULL DEFAULT 'Unbekanntes Gerät',
    app_version VARCHAR(30) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_seen_at DATETIME NULL,
    revoked_at DATETIME NULL,
    revoked_reason VARCHAR(40) NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_mobile_devices_installation (user_id, installation_id),
    KEY idx_mobile_devices_user_status (user_id, revoked_at, last_seen_at),
    CONSTRAINT chk_mobile_devices_platform CHECK (platform IN ('android', 'ios')),
    CONSTRAINT fk_mobile_devices_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Refresh-Tokens werden gehasht gespeichert. Verbrauchte Datensätze bleiben bis zum
-- Ablauf der Token-Familie erhalten, damit Replay-Versuche erkannt werden können.
CREATE TABLE IF NOT EXISTS mobile_refresh_tokens (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    device_id BIGINT UNSIGNED NOT NULL,
    token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    token_family CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expires_at DATETIME NOT NULL,
    family_expires_at DATETIME NOT NULL,
    used_at DATETIME NULL,
    revoked_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_mobile_refresh_token_hash (token_hash),
    KEY idx_mobile_refresh_device_family (device_id, token_family),
    KEY idx_mobile_refresh_expiry (expires_at),
    KEY idx_mobile_refresh_family_expiry (family_expires_at),
    CONSTRAINT fk_mobile_refresh_device FOREIGN KEY (device_id) REFERENCES mobile_devices (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Auch bei bereits vorhandener Token-Tabelle den Index ergänzen.
-- Die Prüfung über information_schema hält das Upgrade wiederholt ausführbar.
SET @mobile_refresh_family_index_exists = (
    SELECT COUNT(*)
    FROM information_schema.statistics
    WHERE table_schema = DATABASE()
      AND table_name = 'mobile_refresh_tokens'
      AND index_name = 'idx_mobile_refresh_family_expiry'
);
SET @mobile_refresh_family_index_sql = IF(
    @mobile_refresh_family_index_exists = 0,
    'CREATE INDEX idx_mobile_refresh_family_expiry ON mobile_refresh_tokens (family_expires_at)',
    'SELECT 1'
);
PREPARE mobile_refresh_family_index_stmt FROM @mobile_refresh_family_index_sql;
EXECUTE mobile_refresh_family_index_stmt;
DEALLOCATE PREPARE mobile_refresh_family_index_stmt;

-- Kurzlebige Zugriffstokens werden ebenfalls nur gehasht gespeichert.
-- Die Familienkennung erlaubt es, bei Refresh-Replay alle Tokens einer Anmeldung zu sperren.
CREATE TABLE IF NOT EXISTS mobile_access_tokens (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    device_id BIGINT UNSIGNED NOT NULL,
    token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    token_family CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expires_at DATETIME NOT NULL,
    revoked_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_mobile_access_token_hash (token_hash),
    KEY idx_mobile_access_device_family (device_id, token_family),
    KEY idx_mobile_access_expiry (expires_at),
    CONSTRAINT fk_mobile_access_device FOREIGN KEY (device_id) REFERENCES mobile_devices (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Intervallsteuerung für request-basierte Wartungsaufgaben.
CREATE TABLE IF NOT EXISTS app_maintenance_state (
    task_key VARCHAR(100) NOT NULL,
    last_run_at DATETIME NULL,
    PRIMARY KEY (task_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT IGNORE INTO app_maintenance_state (task_key, last_run_at)
VALUES ('mobile_token_cleanup', NULL);


-- Teambezogene Sperren für registrierte App-Geräte.
-- Ein Widerruf durch die Teamleitung gilt nur für dieses Team; die Audit-Historie
-- wird unabhängig davon in audit_events dauerhaft nachvollziehbar gehalten.
CREATE TABLE IF NOT EXISTS mobile_device_team_restrictions (
    team_id BIGINT UNSIGNED NOT NULL,
    device_id BIGINT UNSIGNED NOT NULL,
    status VARCHAR(12) NOT NULL,
    created_by BIGINT UNSIGNED NULL,
    updated_by BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (team_id, device_id),
    KEY idx_mobile_device_team_status (team_id, status),
    CONSTRAINT chk_mobile_device_team_status CHECK (status IN ('blocked','revoked')),
    CONSTRAINT fk_mobile_device_team_team FOREIGN KEY (team_id) REFERENCES teams(id) ON DELETE CASCADE,
    CONSTRAINT fk_mobile_device_team_device FOREIGN KEY (device_id) REFERENCES mobile_devices(id) ON DELETE CASCADE,
    CONSTRAINT fk_mobile_device_team_created_by FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_mobile_device_team_updated_by FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
