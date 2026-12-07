-- Einmaliges Datenbank-Update für die zentrale Speicherung der Vertragssollstunden.
-- Vorher eine Datenbanksicherung erstellen. Bestehende Dienste und Teamdaten bleiben unverändert.
-- Nur einmal ausführen, sofern die Tabelle noch nicht existiert.

CREATE TABLE employee_contract_hours (
    team_id BIGINT UNSIGNED NOT NULL,
    employee_user_id BIGINT UNSIGNED NOT NULL,
    effective_month CHAR(7) NOT NULL,
    weekly_hundredths INT UNSIGNED NULL,
    monthly_hundredths INT UNSIGNED NULL,
    updated_by BIGINT UNSIGNED NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (team_id, employee_user_id, effective_month),
    KEY idx_contract_hours_effective (team_id, effective_month),
    CONSTRAINT chk_contract_hours_one_basis CHECK (
        (weekly_hundredths IS NOT NULL AND monthly_hundredths IS NULL)
        OR (weekly_hundredths IS NULL AND monthly_hundredths IS NOT NULL)
    ),
    CONSTRAINT chk_contract_hours_weekly CHECK (weekly_hundredths IS NULL OR weekly_hundredths BETWEEN 1 AND 10000),
    CONSTRAINT chk_contract_hours_monthly CHECK (monthly_hundredths IS NULL OR monthly_hundredths BETWEEN 1 AND 30000),
    CONSTRAINT fk_contract_hours_team FOREIGN KEY (team_id) REFERENCES teams (id) ON DELETE CASCADE,
    CONSTRAINT fk_contract_hours_employee FOREIGN KEY (employee_user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_contract_hours_updated_by FOREIGN KEY (updated_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
