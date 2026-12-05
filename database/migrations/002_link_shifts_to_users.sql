-- Verknüpft neue Dienste mit echten Benutzerkonten.
-- Bestehende Demo-Dienste bleiben zunächst unverändert und behalten employee_user_id = NULL.
-- Die Anwendung ordnet sie nach Migration 003 beim ersten Login der Teamleitung automatisch zu.

ALTER TABLE shifts
    ADD COLUMN employee_user_id BIGINT UNSIGNED NULL AFTER employee_id,
    ADD KEY idx_shifts_user_date (team_id, employee_user_id, date_value),
    ADD CONSTRAINT fk_shifts_employee_user
        FOREIGN KEY (employee_user_id) REFERENCES users (id);
