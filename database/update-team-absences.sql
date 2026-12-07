-- Einmaliges Update für eine bereits bestehende Testdatenbank.
-- Nicht zusätzlich importieren, wenn team_absences bereits vorhanden ist.
-- Bei einer neuen, leeren Datenbank stattdessen ausschließlich schema.sql verwenden.

CREATE TABLE team_absences (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    team_id BIGINT UNSIGNED NOT NULL,
    employee_user_id BIGINT UNSIGNED NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    absence_type VARCHAR(120) NOT NULL,
    internal_note VARCHAR(500) NULL,
    created_by BIGINT UNSIGNED NULL,
    updated_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_team_absences_period (team_id, start_date, end_date),
    KEY idx_team_absences_employee_period (team_id, employee_user_id, start_date, end_date),
    CONSTRAINT chk_team_absences_period CHECK (end_date >= start_date),
    CONSTRAINT fk_team_absences_team FOREIGN KEY (team_id) REFERENCES teams (id) ON DELETE CASCADE,
    CONSTRAINT fk_team_absences_employee FOREIGN KEY (employee_user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_team_absences_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT fk_team_absences_updater FOREIGN KEY (updated_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
