-- Einmaliges Upgrade für bestehende MySQL-/MariaDB-Datenbanken.
-- Legt die unveränderlichen Monatsplan-Sicherungen an.
-- Die Tabelle kann nach dem Upgrade bestehen bleiben; sie wird nicht bei jedem Deploy benötigt.

CREATE TABLE IF NOT EXISTS plan_backups (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    team_id BIGINT UNSIGNED NOT NULL,
    month_key CHAR(7) NOT NULL,
    version_no INT UNSIGNED NOT NULL,
    snapshot_json LONGTEXT NOT NULL,
    snapshot_sha256 CHAR(64) NOT NULL,
    created_by BIGINT UNSIGNED NULL,
    actor_display_name VARCHAR(120) NOT NULL,
    actor_email VARCHAR(254) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_plan_backups_version (team_id, month_key, version_no),
    KEY idx_plan_backups_team_month (team_id, month_key, created_at),
    CONSTRAINT fk_plan_backups_team FOREIGN KEY (team_id) REFERENCES teams (id) ON DELETE CASCADE,
    CONSTRAINT fk_plan_backups_actor FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
