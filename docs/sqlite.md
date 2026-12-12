# SQLite-Unterstützung

**Status:** SQLite-Unterstützung ist im Entwicklungsstand vorhanden und wird automatisiert geprüft; eine Produktivfreigabe ist damit nicht verbunden.

## Unterstützte Datenbanktypen

| Treiber in `config.local.php` | Status |
|---|---|
| `mysql` | Datenbanktyp der bestehenden Manitu-Working-Installation |
| `mariadb` | Wird über den PDO-MySQL-Treiber angesprochen |
| `sqlite` | Unterstützt im Entwicklungsstand; CI prüft Schema, Transaktionen, konkurrierende Schreibzugriffe, Login-Schutz, Service-Berechtigungen, HTTP-Authentifizierung/CSRF und Jahresplanungsvorschauen/-übernahmen |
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

Die SQLite-Variante ist technisch unterstützt, aber noch nicht für einen produktiven Einsatz freigegeben. Automatisiert geprüft werden unter anderem Schema und Dateirechte, Transaktionen, konkurrierende Schreibzugriffe, Login-Rate-Limit, zentrale Service-Berechtigungen sowie Vorschau und Übernahme der Jahresplanung. Die Jahresplanung umfasst vier Varianten (zwei Rotationsmodelle, Blockmodell und Poolmodell); jedes berechnete Modell kann ausgewählt und übernommen werden. Vor einer Produktivfreigabe müssen die vollständige fachliche API-Abdeckung, Auditierungs- und Benachrichtigungsabläufe sowie Sicherung und Wiederherstellung mit SQLite abschließend geprüft werden. Die bestehende Manitu-Working-Installation verwendet weiterhin MySQL/MariaDB; sie wird durch diese Dokumentation nicht umgestellt.
