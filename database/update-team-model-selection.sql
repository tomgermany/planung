-- Einmaliges Datenbank-Update: Dienstplanmodell wird von der Teamleitung festgelegt.
-- Vorher eine Datenbanksicherung erstellen.
-- Bestehende Teams behalten ihr bisheriges Modell; nur neu angelegte Teams starten künftig mit 'pending'.
-- Danach können Teamleitungen das Modell ändern, solange im Team noch keine Dienste existieren.

ALTER TABLE teams
    DROP CONSTRAINT chk_teams_schedule_model;

ALTER TABLE teams
    ADD CONSTRAINT chk_teams_schedule_model
    CHECK (schedule_model IN ('pending', 'rotation', 'pool'));

ALTER TABLE teams
    ALTER COLUMN schedule_model SET DEFAULT 'pending';
