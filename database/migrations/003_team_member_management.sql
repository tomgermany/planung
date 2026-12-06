-- Mitarbeiterverwaltung: Passwortwechsel, Kalenderfarben und revisionsfähige Audit-Schnappschüsse.
-- Vor dem Ausführen eine Datenbanksicherung erstellen. Diese Migration einmalig ausführen.

ALTER TABLE users
    ADD COLUMN must_change_password TINYINT(1) NOT NULL DEFAULT 0 AFTER is_active;

ALTER TABLE team_memberships
    ADD COLUMN calendar_color CHAR(7) NOT NULL DEFAULT '#3971B9' AFTER is_active;

-- Bestehende Konten erhalten automatisch unterschiedliche, gut unterscheidbare Farben.
UPDATE team_memberships
SET calendar_color = CASE MOD(user_id, 8)
    WHEN 0 THEN '#3971B9'
    WHEN 1 THEN '#26856B'
    WHEN 2 THEN '#9A6B18'
    WHEN 3 THEN '#8055A3'
    WHEN 4 THEN '#B65C32'
    WHEN 5 THEN '#547A34'
    WHEN 6 THEN '#A04468'
    ELSE '#4D697D'
END;

ALTER TABLE audit_events
    ADD COLUMN actor_display_name VARCHAR(120) NULL AFTER actor_user_id,
    ADD COLUMN actor_email VARCHAR(254) NULL AFTER actor_display_name,
    ADD COLUMN subject_display_name VARCHAR(120) NULL AFTER object_id,
    ADD COLUMN subject_email VARCHAR(254) NULL AFTER subject_display_name;

-- Bestehende Audit-Einträge erhalten den damals noch vorhandenen Kontonamen und die E-Mail-Adresse.
UPDATE audit_events a
LEFT JOIN users u ON u.id = a.actor_user_id
SET a.actor_display_name = u.display_name,
    a.actor_email = u.email
WHERE a.actor_display_name IS NULL;

UPDATE audit_events a
LEFT JOIN users u
    ON a.object_type = 'user'
   AND a.object_id REGEXP '^[0-9]+$'
   AND u.id = CAST(a.object_id AS UNSIGNED)
SET a.subject_display_name = u.display_name,
    a.subject_email = u.email
WHERE a.subject_display_name IS NULL;

ALTER TABLE team_memberships DROP FOREIGN KEY fk_membership_user;
ALTER TABLE team_memberships
    ADD CONSTRAINT fk_membership_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE;

-- Audit-Einträge dürfen nicht an die Lebensdauer des Benutzerkontos gekoppelt sein.
ALTER TABLE audit_events DROP FOREIGN KEY fk_audit_actor;

-- Beim Löschen eines Kontos bleiben von ihm angelegte Dienste erhalten; nur die
-- Referenz auf das nicht mehr vorhandene Erstellerkonto wird auf NULL gesetzt.
ALTER TABLE shifts DROP FOREIGN KEY fk_shifts_creator;
ALTER TABLE shifts
    MODIFY created_by BIGINT UNSIGNED NULL,
    ADD CONSTRAINT fk_shifts_creator
        FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL;
