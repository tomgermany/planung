-- TEST-/ENTWICKLUNGSSKRIPT – NICHT für produktive Datenbanken verwenden!
-- Löscht sämtliche Dienste vom 01.01.2027 bis einschließlich 31.12.2027
-- aus der Tabelle shifts (über alle Teams). Benutzerkonten, Teamzuordnungen,
-- Farben und Audit-Einträge bleiben erhalten.
--
-- Vor der Ausführung unbedingt prüfen, dass die richtige TEST-Datenbank ausgewählt ist.
-- Die Anzahl der betroffenen Dienste wird vor dem Löschen angezeigt.
-- Optional vorher ein Datenbank-Backup erstellen.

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
