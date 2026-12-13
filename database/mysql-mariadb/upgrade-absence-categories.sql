-- Erweitert die erlaubten Abwesenheitsarten um "Freizeit".
-- Bestehende Elternzeit-Einträge werden unter "Sonstiges" weitergeführt.
-- Frühere Freitextangaben bleiben als Altbestand in der Datenbank, werden aber
-- von der Anwendung nicht mehr geladen oder angezeigt.

ALTER TABLE team_absences
    DROP CONSTRAINT chk_team_absences_category;

UPDATE team_absences
SET absence_category = 'sonstiges'
WHERE absence_category = 'elternzeit';

ALTER TABLE team_absences
    ADD CONSTRAINT chk_team_absences_category
    CHECK (absence_category IN ('urlaub', 'fortbildung', 'freizeit', 'sonstiges'));
