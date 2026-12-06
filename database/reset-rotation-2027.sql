-- Einmalige Bereinigung des fehlerhaften Rotationslaufs 2027.
-- ACHTUNG: Entfernt ALLE Dienste vom 01.01.2027 bis einschließlich 31.12.2027
-- aus der Tabelle shifts (über alle Teams). Benutzerkonten, Teamzuordnungen,
-- Farben und Audit-Einträge bleiben erhalten.
--
-- Vor dem Löschen wird die Anzahl der betroffenen Dienste angezeigt.

SELECT team_id, COUNT(*) AS dienste_2027
FROM shifts
WHERE date_value >= '2027-01-01'
  AND date_value < '2028-01-01'
GROUP BY team_id
ORDER BY team_id;

START TRANSACTION;

DELETE FROM shifts
WHERE date_value >= '2027-01-01'
  AND date_value < '2028-01-01';

COMMIT;

SELECT COUNT(*) AS verbleibende_dienste_2027
FROM shifts
WHERE date_value >= '2027-01-01'
  AND date_value < '2028-01-01';
