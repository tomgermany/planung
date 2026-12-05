-- Verknüpft neue Dienste mit echten Benutzerkonten.
-- Bestehende Demo-Dienste bleiben unverändert und behalten employee_user_id = NULL.
-- Die Zuordnung alter Demo-Einträge muss später bewusst durch die Teamleitung erfolgen.

ALTER TABLE shifts
    ADD COLUMN employee_user_id BIGINT UNSIGNED NULL AFTER employee_id,
    ADD KEY idx_shifts_user_date (team_id, employee_user_id, date_value),
    ADD CONSTRAINT fk_shifts_employee_user
        FOREIGN KEY (employee_user_id) REFERENCES users (id);
