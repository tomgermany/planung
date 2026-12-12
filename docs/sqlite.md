# SQLite-Unterstützung

**Status:** Entwicklungsarbeit im Branch `sqlite`; noch keine Produktivfreigabe.

## Unterstützte Datenbanktypen

| Treiber in `config.local.php` | Status |
|---|---|
| `mysql` | Bestehender Betriebsstandard |
| `mariadb` | Wird über den PDO-MySQL-Treiber angesprochen |
| `sqlite` | In Entwicklung; CI prüft Schema, Transaktionen, konkurrierende Schreibzugriffe, Login-Schutz, Service-Berechtigungen, HTTP-Authentifizierung/CSRF und Jahresplanungsvorschauen/-übernahmen |
| SQL Server | Nicht implementiert |

## Lokale Konfiguration

Die Auswahl erfolgt ausschließlich im Abschnitt `database` der lokalen, nicht versionierten `config.local.php`.

Für MySQL/MariaDB bleibt die bisherige Konfiguration gültig. Für SQLite wird beispielsweise Folgendes verwendet:

```php
'database' => [
    'driver' => 'sqlite',
    'path' => __DIR__ . '/data/planung.sqlite',
],
```

Der Pfad sollte absolut sein und auf ein Verzeichnis außerhalb von `public/` zeigen. Der PHP-Prozess benötigt Schreibrechte auf das Verzeichnis und die Datenbankdatei. Die PHP-Erweiterung `pdo_sqlite` muss verfügbar sein.

## Schema und Initialisierung

Für eine neue, leere SQLite-Datenbank liegt das Schema in `database/sqlite/schema.sql`. Beim ersten Verbindungsaufbau wird dieses Schema automatisch eingespielt, wenn die Datenbank noch keine Anwendungstabellen enthält.

Eine vorhandene SQLite-Datenbank wird nicht automatisch migriert oder überschrieben. Das MySQL-/MariaDB-Schema `database/mysql-mariadb/schema.sql` und das SQLite-Schema sind getrennte Dateien und müssen bei Schemaänderungen gemeinsam gepflegt werden. `database/schema.sql` bleibt vorerst als Kompatibilitätspfad für bestehende Tests und Installationshinweise erhalten.

## Parallelzugriffe und Sicherungen

SQLite serialisiert Schreibzugriffe. Die Anwendung verwendet eine kurze Wartezeit und für kritische Schreibtransaktionen eine unmittelbare Schreibtransaktion. Das ersetzt keine Tests unter realistischen parallelen Zugriffen.

Bei aktivem WAL-Modus können neben der Datenbankdatei auch `-wal`- und `-shm`-Dateien vorhanden sein. Eine laufende Datenbank sollte nicht einfach durch Kopieren nur der Hauptdatei gesichert werden. Für Sicherungen ist das SQLite-Backup-Verfahren zu verwenden.

## Wichtig

Die SQLite-Variante ist noch nicht produktiv freigegeben. Bereits automatisiert geprüft werden Schema und Dateirechte, Transaktionen, konkurrierende Schreibzugriffe, Login-Rate-Limit, zentrale Service-Berechtigungen sowie Vorschau und Übernahme der Jahresplanung für Rotation, Block und Pool. Vor einer Produktivfreigabe müssen zusätzlich sämtliche fachlichen API-Endpunkte, beide Rotations-Ruhezeitvarianten, vollständige Auditierungs- und Benachrichtigungsabläufe sowie Sicherung und Wiederherstellung mit SQLite geprüft werden. Die bestehende Manitu-Installation bleibt bis dahin auf MySQL/MariaDB.
