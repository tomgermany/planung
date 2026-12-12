-- Upgrade für bestehende Datenbanken: ntfy-Versandstatus und manueller Wiederholungsversand.
-- Dieses Skript einmalig in phpMyAdmin auf der bestehenden Anwendungsdatenbank ausführen.
CREATE TABLE IF NOT EXISTS ntfy_notifications (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    team_id BIGINT UNSIGNED NOT NULL,
    notification_type VARCHAR(30) NOT NULL,
    message TEXT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'ausstehend',
    attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    last_error VARCHAR(120) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    sent_at TIMESTAMP NULL,
    PRIMARY KEY (id),
    KEY idx_ntfy_team_status_created (team_id, status, created_at),
    CONSTRAINT chk_ntfy_status CHECK (status IN ('ausstehend','fehlgeschlagen','versendet')),
    CONSTRAINT fk_ntfy_team FOREIGN KEY (team_id) REFERENCES teams(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
