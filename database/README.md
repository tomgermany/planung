# Datenbankschemata und Wartungsskripte

Die SQL-Dateien sind nach Datenbankdialekt getrennt:

- `sqlite/`: SQLite-Schema und Reset-Skripte.
- `mysql-mariadb/`: MySQL-8-/MariaDB-Schema und Reset-Skripte.
- `sqlserver/`: Statushinweis; Microsoft SQL Server wird von der Anwendung derzeit nicht unterstützt.

## Schema

`schema.sql` legt eine vollständige Struktur in einer **neuen, leeren Datenbank** an. Es ist kein Upgrade-Skript für bestehende Datenbanken.

Der bisherige Pfad `database/schema.sql` bleibt vorerst als Kompatibilitätspfad für bestehende Tests und Installationshinweise erhalten. Für neue MySQL-/MariaDB-Installationen ist `database/mysql-mariadb/schema.sql` der vorgesehene Pfad. SQLite wird von der Anwendung unter `database/sqlite/schema.sql` geladen.

## Reset-Skripte

- `reset-all.sql`: löscht alle Datensätze, behält aber sämtliche Tabellen und deren Struktur.
- `reset-rosters.sql`: löscht Dienstplan- und Planungsdaten sowie ntfy-Benachrichtigungen und Audit-Ereignisse. Benutzer, Teams, Mitgliedschaften und Rollen, Vertragssollstunden, Abwesenheiten, Rotationsplätze und Teameinstellungen bleiben erhalten.

Beide Skripte sind destruktiv. Vor jeder Ausführung ist ein vollständiges Backup anzulegen. Sie werden **nicht** automatisch von der Anwendung ausgeführt. Nur manuell und auf dem bewusst ausgewählten Datenbanksystem ausführen.

Die Reset-Skripte verwenden explizite Löschreihenfolgen bei weiterhin aktiven Fremdschlüsseln. Sie löschen keine Tabellen.
