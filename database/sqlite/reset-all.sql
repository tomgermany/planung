-- ACHTUNG: Dieses Skript löscht ausnahmslos ALLE Daten.
-- Die Tabellenstruktur bleibt erhalten. Vor Ausführung SQLite-Datei sichern.

PRAGMA foreign_keys = ON;
BEGIN IMMEDIATE;

-- Zuerst abhängige Tabellen, danach Stammdaten.
DELETE FROM user_roles;
DELETE FROM free_requests;
DELETE FROM shift_swap_offers;
DELETE FROM plan_backups;
DELETE FROM monthly_plan_statuses;
DELETE FROM ntfy_notifications;
DELETE FROM year_plan_runs;
DELETE FROM shifts;
DELETE FROM team_absences;
DELETE FROM rotation_slots;
DELETE FROM employee_contract_hours;
DELETE FROM audit_events;
DELETE FROM team_settings;
DELETE FROM team_memberships;
DELETE FROM login_rate_limits;
DELETE FROM users;
DELETE FROM teams;

DELETE FROM sqlite_sequence;

COMMIT;
