-- Einmalige Bereinigung der bisherigen synthetischen Testdaten.
-- Ausführung: phpMyAdmin in der Datenbank der Dienstplan-App.
--
-- Entfernt:
--   - sämtliche gespeicherten Dienste aller Teams
--   - sämtliche Audit-Ereignisse aller Teams
--
-- Erhalten bleiben:
--   - Teams
--   - Benutzerkonten und Passworthashes
--   - Teammitgliedschaften und Rollen
--   - Kalenderfarben und Kontoeinstellungen
--
-- Vorher bei Bedarf ein Datenbank-Backup erstellen.
-- Die Löschung ist nach COMMIT nicht rückgängig zu machen.

START TRANSACTION;

DELETE FROM shifts;
DELETE FROM audit_events;

COMMIT;

-- Kontrolle: Beide Abfragen müssen jeweils 0 ergeben.
SELECT COUNT(*) AS verbleibende_dienste FROM shifts;
SELECT COUNT(*) AS verbleibende_audit_eintraege FROM audit_events;
