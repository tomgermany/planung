-- Vereinfacht die mehrtägigen Abwesenheiten auf vier feste Kategorien.
-- Vorhandene Elternzeit-Einträge werden unter Sonstiges weitergeführt.
-- Frühere Freitextgründe und interne Notizen werden aus den Test-/Bestandsdaten entfernt.

ALTER TABLE team_absences
    DROP CONSTRAINT chk_team_absences_category;

UPDATE team_absences
SET absence_category = 'sonstiges'
WHERE absence_category = 'elternzeit';

UPDATE team_absences
SET absence_type = absence_category,
    internal_note = NULL;

ALTER TABLE team_absences
    ADD CONSTRAINT chk_team_absences_category
    CHECK (absence_category IN ('urlaub', 'fortbildung', 'freizeit', 'sonstiges'));
