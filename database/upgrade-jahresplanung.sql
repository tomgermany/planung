-- Upgrade für bestehende Datenbanken auf die Jahresplanung.
-- Einmalig in phpMyAdmin ausführen. Für eine NEUE Datenbank stattdessen schema.sql verwenden.
-- Die vorhandenen Abwesenheiten bleiben erhalten und gelten standardmäßig als fest / Sonstiges.

ALTER TABLE team_absences
    ADD COLUMN absence_category VARCHAR(30) NOT NULL DEFAULT 'sonstiges' AFTER absence_type,
    ADD COLUMN absence_status VARCHAR(20) NOT NULL DEFAULT 'fest' AFTER absence_category;

ALTER TABLE team_absences
    ADD CONSTRAINT chk_team_absences_category
        CHECK (absence_category IN ('urlaub','fortbildung','elternzeit','sonstiges')),
    ADD CONSTRAINT chk_team_absences_status
        CHECK (absence_status IN ('fest','vorlaeufig'));

CREATE TABLE rotation_slots (
    team_id BIGINT UNSIGNED NOT NULL,
    slot_no TINYINT UNSIGNED NOT NULL,
    employee_user_id BIGINT UNSIGNED NOT NULL,
    updated_by BIGINT UNSIGNED NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (team_id, slot_no),
    UNIQUE KEY uq_rotation_slot_employee (team_id, employee_user_id),
    CONSTRAINT chk_rotation_slot_no CHECK (slot_no BETWEEN 1 AND 6),
    CONSTRAINT fk_rotation_slot_team FOREIGN KEY (team_id) REFERENCES teams(id) ON DELETE CASCADE,
    CONSTRAINT fk_rotation_slot_employee FOREIGN KEY (employee_user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_rotation_slot_actor FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE year_plan_runs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    team_id BIGINT UNSIGNED NOT NULL,
    plan_year SMALLINT UNSIGNED NOT NULL,
    created_by BIGINT UNSIGNED NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'vorschau',
    options_json JSON NULL,
    report_json JSON NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_year_plan_runs_team_year (team_id, plan_year, created_at),
    CONSTRAINT chk_year_plan_runs_status CHECK (status IN ('vorschau','uebernommen','verworfen')),
    CONSTRAINT fk_year_plan_runs_team FOREIGN KEY (team_id) REFERENCES teams(id) ON DELETE CASCADE,
    CONSTRAINT fk_year_plan_runs_actor FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
