-- TEST-/ENTWICKLUNGSSKRIPT – NICHT für produktive Datenbanken verwenden!
-- Löscht sämtliche Dienste und Audit-Ereignisse aller Teams.
-- Benutzerkonten, Teams, Teammitgliedschaften, Rollen und Kalenderfarben bleiben erhalten.
--
-- Vor der Ausführung unbedingt prüfen, dass die richtige TEST-Datenbank ausgewählt ist.
-- Optional vorher ein Datenbank-Backup erstellen.
-- Die Löschung ist nach COMMIT nicht rückgängig zu machen.

START TRANSACTION;

DELETE FROM shifts;
DELETE FROM audit_events;

COMMIT;

-- Kontrolle: Beide Abfragen müssen jeweils 0 ergeben.
SELECT COUNT(*) AS verbleibende_dienste FROM shifts;
SELECT COUNT(*) AS verbleibende_audit_eintraege FROM audit_events;
