-- Einmaliges Datenbank-Update für das Poolmodell.
-- Vorher eine Datenbanksicherung erstellen. Dieses Skript erhält vorhandene Dienstplandaten.
-- Für eine vollständig neue Datenbank sind die Ergänzungen bereits in schema.sql enthalten.

ALTER TABLE teams
    ADD COLUMN schedule_model VARCHAR(20) NOT NULL DEFAULT 'rotation'
    AFTER name;

ALTER TABLE teams
    ADD CONSTRAINT chk_teams_schedule_model CHECK (schedule_model IN ('rotation', 'pool'));

ALTER TABLE shifts
    ADD COLUMN is_pool_open TINYINT(1) NOT NULL DEFAULT 0
    AFTER employee_user_id;

-- Bestehende Teams bleiben beim bisherigen Rotationsmodell.
-- Ein neu angelegtes zweites Team kann später gezielt auf 'pool' gesetzt werden.
