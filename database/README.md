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

Für normale Code-Updates bleiben Datenbank und lokale Konfiguration unverändert. Die vollständigen Schemata enthalten bereits alle aktuell benötigten Tabellen, Spalten, Indizes und Constraints – einschließlich der nativen Geräte-/Tokenverwaltung, der Rate-Limit-Zählertypen, der Wartungssteuerung `app_maintenance_state`, der Abwesenheitskategorien und `monthly_plan_statuses.published_at`.

Die früheren Schema-Upgrade-Skripte für Mobile-Auth und Rate-Limits sind deshalb entfallen: Ihre strukturellen Änderungen sind vollständig in `mysql-mariadb/schema.sql` und `sqlite/schema.sql` enthalten. Auch `database/schema.sql` ist inhaltlich mit dem MySQL-/MariaDB-Schema synchron.

Gezielte Datenmigrationen bleiben vorerst erhalten, weil ihre Wirkung nicht allein durch ein Schema für eine neue, leere Datenbank abgedeckt werden kann:

- `mysql-mariadb/upgrade-absence-categories.sql`: überführt vorhandene Abwesenheitseinträge mit der früheren Kategorie `elternzeit` nach `sonstiges` und setzt anschließend die bereits im vollständigen Schema definierte Kategorienprüfung.
- `mysql-mariadb/upgrade-month-plan-published-at.sql` und `sqlite/upgrade-month-plan-published-at.sql`: ergänzen bei älteren Bestandsdatenbanken die bereits im Schema enthaltene Spalte `published_at` und rekonstruieren den ersten Veröffentlichungszeitpunkt aus dem vorhandenen Audit-Protokoll.
- `mysql-mariadb/upgrade-plan-backups.sql`: legt in der bestehenden MySQL-/MariaDB-Datenbank die neue Tabelle für unveränderliche Dienstplan-Sicherungsversionen an. Dieses Skript ist einmalig auf der bestehenden Working-Datenbank auszuführen und nach erfolgreicher Kontrolle wieder aus dem Repository zu entfernen.

Diese Skripte sind ausschließlich für passende ältere Bestandsdatenbanken vorgesehen. Sie dürfen nicht auf eine neue Datenbank angewendet werden, deren Struktur bereits mit dem vollständigen Schema angelegt wurde. Auf Manitu ist ausschließlich die MySQL-/MariaDB-Variante relevant. Vor einer manuellen Datenmigration ist ein vollständiges Backup anzulegen; die Anwendung führt keine Schema- oder Datenmigration automatisch aus.
## Native Token-Bereinigung

Die Bereinigung abgelaufener nativer Tokens wird automatisch durch reguläre API-Aufrufe angestoßen; ein Cronjob ist nicht erforderlich. Die Anwendung prüft anhand von `app_maintenance_state`, ob mindestens 24 Stunden seit der letzten erfolgreichen Bereinigung vergangen sind. Eine Datenbanksperre verhindert parallele Läufe. Pro fälligem Lauf werden höchstens zehn Pakete mit jeweils maximal 1.000 Datensätzen je Token-Tabelle verarbeitet. Refresh-Token-Datensätze bleiben bis `family_expires_at` erhalten, damit die Replay-Erkennung nicht durch vorzeitiges Löschen ausgehebelt wird. Access-Tokens werden nach ihrem eigenen Ablauf oder Widerruf entfernt. Geräte- und Audit-Daten bleiben unverändert.

Für spätere Änderungen an einer bestehenden Datenbank wird bei Bedarf ein einmaliges Anpassungsskript erstellt. Nach erfolgreicher Ausführung und Kontrolle auf der Working-Datenbank wird es wieder aus dem Repository entfernt. Die resultierende Struktur muss im vollständigen Schema enthalten sein; erforderliche Datenänderungen müssen bereits in der Working-Datenbank durchgeführt sein. Reset-Skripte sind kein Ersatz für eine Migration.
