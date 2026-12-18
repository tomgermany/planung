-- ACHTUNG: Dieses Skript löscht Test- und Dienstplandaten unwiderruflich.
-- Es behält Benutzer, Teams, Mitgliedschaften/Rollen, Vertragssollstunden,
-- Abwesenheiten, Rotationsplätze und Teameinstellungen.
-- Benachrichtigungen und Audit-Ereignisse werden ebenfalls gelöscht.
-- Vor Ausführung eine Sicherung der SQLite-Datei anlegen.

PRAGMA foreign_keys = ON;
BEGIN IMMEDIATE;

DELETE FROM free_requests;
DELETE FROM shift_swap_offers;
DELETE FROM plan_backups;
DELETE FROM monthly_plan_statuses;
DELETE FROM ntfy_notifications;
DELETE FROM year_plan_runs;
DELETE FROM shifts;
DELETE FROM audit_events;

-- Nur Sequenzen der tatsächlich geleerten Tabellen zurücksetzen.
DELETE FROM sqlite_sequence
WHERE name IN (
    'free_requests',
    'shift_swap_offers',
    'ntfy_notifications',
    'year_plan_runs',
    'shifts',
    'audit_events'
);

COMMIT;
