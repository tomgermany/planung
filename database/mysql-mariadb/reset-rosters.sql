-- ACHTUNG: Unwiderrufliche Löschung der Dienstplan-/Testdaten.
-- Benutzer, Teams, Mitgliedschaften/Rollen, Vertragssollstunden, Abwesenheiten,
-- Rotationsplätze und Teameinstellungen bleiben erhalten.
-- ntfy-Benachrichtigungen und Audit-Ereignisse werden ebenfalls gelöscht.
-- Vor Ausführung ein Datenbank-Backup erstellen.
-- MySQL 8.0+ / MariaDB mit InnoDB.

START TRANSACTION;

DELETE FROM free_requests;
DELETE FROM shift_swap_offers;
DELETE FROM plan_backups;
DELETE FROM monthly_plan_statuses;
DELETE FROM ntfy_notifications;
DELETE FROM year_plan_runs;
DELETE FROM shifts;
DELETE FROM audit_events;

COMMIT;
