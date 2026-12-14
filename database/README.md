# Datenbankschemata und Wartungsskripte

Die SQL-Dateien sind nach Datenbankdialekt getrennt:

- `mysql-mariadb/`: vollständiges MySQL-8-/MariaDB-Schema und Reset-Skripte; dies ist der Datenbanktyp der bestehenden Manitu-Working-Installation.
- `sqlite/`: vollständiges SQLite-Schema und Reset-Skripte.
- `sqlserver/`: Statushinweis; Microsoft SQL Server wird von der Anwendung derzeit nicht unterstützt.

## Vollständige Schemata

- MySQL/MariaDB: `database/mysql-mariadb/schema.sql`
- SQLite: `database/sqlite/schema.sql`

Ein vollständiges Schema ist ausschließlich für eine **neue, leere Datenbank** bestimmt. Es ist weder ein Upgrade-Skript noch eine Migration. Es darf nicht über eine bereits befüllte Datenbank importiert werden.

Der bisherige Pfad `database/schema.sql` bleibt vorerst als Kompatibilitätspfad für bestehende Tests erhalten. Für neue MySQL-/MariaDB-Installationen ist ausschließlich `database/mysql-mariadb/schema.sql` der vorgesehene Pfad.

## Reset-Skripte

Je Datenbanktyp gibt es zwei bewusst destruktive Wartungsskripte:

- `reset-all.sql`: löscht alle Datensätze, behält aber sämtliche Tabellen und deren Struktur.
- `reset-rosters.sql`: löscht Dienstplan- und Planungsdaten, Monatsstatus, Frei-Anträge, Tauschangebote, ntfy-Benachrichtigungen und Audit-Ereignisse. Benutzer, Teams, Rollen und Mitgliedschaften, Vertragssollstunden, Abwesenheiten, Rotationsplätze und Teameinstellungen bleiben erhalten.

Die Skripte löschen keine Tabellen und werden von der Anwendung niemals automatisch ausgeführt. Vor jeder Ausführung ist ein vollständiges Backup anzulegen, der Datenbanktyp und die konkrete Zieldatenbank sind zu kontrollieren und die Löschung muss ausdrücklich gewollt sein.

## Bestehende Manitu-Working-Datenbank

Auf Manitu existiert derzeit eine einzige Working-/Testdatenbank; es gibt keine getrennte Produktionsdatenbank. Diese Datenbank darf nicht durch einen erneuten Import des vollständigen Schemas ersetzt oder zurückgesetzt werden, nur weil Schema-Dateien im Repository aktualisiert wurden.

Für normale Code-Updates bleiben Datenbank und lokale Konfiguration unverändert. Die Erstveröffentlichung eines Monats wird über `monthly_plan_statuses.published_at` festgehalten. Für bestehende Datenbanken gibt es dafür die einmaligen Upgrade-Skripte `mysql-mariadb/upgrade-month-plan-published-at.sql` bzw. `sqlite/upgrade-month-plan-published-at.sql`. Sie ergänzen ausschließlich diese Spalte und rekonstruieren den Veröffentlichungszeitpunkt aus dem vorhandenen Audit-Protokoll. Es werden keine Tabellen für eine separate Dienstplanänderungshistorie angelegt: Die Änderungsübersicht wird aus `audit_events` abgeleitet; Frei-Anträge und Tauschvorgänge bleiben in `free_requests` bzw. `shift_swap_offers`. Für die native App-Anmeldung und die ergänzenden Sicherheitsfunktionen liegen die manuellen Erweiterungen unter:
- MySQL/MariaDB: `database/mysql-mariadb/upgrade-mobile-auth.sql` und `database/mysql-mariadb/upgrade-login-rate-limits.sql`
- SQLite: `database/sqlite/upgrade-mobile-auth.sql` und `database/sqlite/upgrade-login-rate-limits.sql`

Das Mobile-Auth-Upgrade ergänzt die Geräte-, Access- und Refresh-Token-Tabellen, teambezogene Geräteeinschränkungen, die Wartungssteuerung `app_maintenance_state` sowie den Index auf `mobile_refresh_tokens.family_expires_at`. Das Rate-Limit-Upgrade erweitert die zulässigen Zählertypen für die zusätzlichen Login-, Refresh- und aktuellen-Passwort-Limits (einschließlich der getrennten Konto- und Netz-Zähler). Beide Upgrade-Pfade müssen passend zum verwendeten Datenbanktyp ausgeführt werden. Sie ersetzen kein Backup. Auf Manitu ist ausschließlich die MySQL-/MariaDB-Variante für die bestehende Working-Datenbank vorgesehen. Vor Ausführung Backup erstellen und die Änderungen manuell und ausdrücklich freigeben; die Anwendung führt keine Schemaänderung automatisch aus.

## Native Token-Bereinigung

Die Bereinigung abgelaufener nativer Tokens wird automatisch durch reguläre API-Aufrufe angestoßen; ein Cronjob ist nicht erforderlich. Die Anwendung prüft anhand von `app_maintenance_state`, ob mindestens 24 Stunden seit der letzten erfolgreichen Bereinigung vergangen sind. Eine Datenbanksperre verhindert parallele Läufe. Pro fälligem Lauf werden höchstens zehn Pakete mit jeweils maximal 1.000 Datensätzen je Token-Tabelle verarbeitet. Refresh-Token-Datensätze bleiben bis `family_expires_at` erhalten, damit die Replay-Erkennung nicht durch vorzeitiges Löschen ausgehebelt wird. Access-Tokens werden nach ihrem eigenen Ablauf oder Widerruf entfernt. Geräte- und Audit-Daten bleiben unverändert.

Für spätere Schemaänderungen gilt weiterhin: eine eigene, ausdrücklich freigegebene Update-Anweisung erstellen. Reset-Skripte sind kein Ersatz für eine Migration.
