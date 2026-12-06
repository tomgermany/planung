-- Monatsbezogener Freigabestatus des Dienstplans.
-- Fehlende Zeilen werden in der Anwendung als "entwurf" behandelt.
CREATE TABLE IF NOT EXISTS monthly_plan_statuses (
    team_id BIGINT UNSIGNED NOT NULL,
    month_key CHAR(7) NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'entwurf',
    updated_by BIGINT UNSIGNED NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (team_id, month_key),
    KEY idx_monthly_plan_status_updated_by (updated_by),
    CONSTRAINT chk_monthly_plan_status_value CHECK (status IN ('entwurf', 'bearbeitung', 'fertig')),
    CONSTRAINT fk_monthly_plan_status_team FOREIGN KEY (team_id) REFERENCES teams (id) ON DELETE CASCADE,
    CONSTRAINT fk_monthly_plan_status_user FOREIGN KEY (updated_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
