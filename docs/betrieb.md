# Betrieb und Administration

**Zielgruppe:** Personen, die Installation, Datenbank, Webspace und technische Wartung verantworten. Die fachliche Bedienung steht im [Handbuch](Handbuch.md), Architektur und Sicherheitskonzept in [Architektur-und-Sicherheit.md](Architektur-und-Sicherheit.md).
**Stand:** 20.12.2026
**Freigabestatus:** Entwicklungsstand; nur synthetische Testdaten.

## 1. Voraussetzungen

- PHP 8.2 oder neuer mit PDO, Argon2id-Unterstützung (in der tatsächlich verwendeten PHP-Umgebung prüfen) und `pdo_mysql` bzw. `pdo_sqlite`; empfohlen cURL (für ntfy)
- MySQL 8.0 oder kompatibles MariaDB (Zielhosting: Manitu Shared Hosting) oder SQLite; Microsoft SQL Server wird nicht unterstützt
- HTTPS für die gesamte Domain
- SFTP/FTP und phpMyAdmin (oder gleichwertig) für die manuellen Schritte

Node.js ist auf dem Server nicht nötig. Es wird nur zum Bauen der Smartphone-App auf dem Entwicklungsrechner gebraucht (siehe [mobile/README.md](../mobile/README.md)).

**Rollen:** `employee` und `team_lead` gelten je Team; es gibt keine globale Admin-Rolle in der Anwendung. Wer Zugriff auf Hosting-Konto, Dateien oder Datenbank hat, besitzt weitreichende technische Macht und muss entsprechend geschützt werden. Konten nicht per SQL bearbeiten, solange die Anwendung eine Verwaltungsfunktion bietet.

## 2. Verzeichnisse und Webroot

```text
planung/
├── config.local.php          # lokale Geheimnisse, nicht öffentlich, nicht in Git
├── config.local.example.php  # Vorlage ohne Zugangsdaten
├── src/  database/  bin/  docs/  tests/  mobile/
└── public/                   # DocumentRoot der Domain
```

Der DocumentRoot soll auf `planung/public` zeigen. Nur wenn der Hoster das nicht erlaubt, ist die Repository-Wurzel eine Ausweichlösung; dann sperrt die mitgelieferte `.htaccess` interne Verzeichnisse und `config.local.php`. Diese Variante nach dem Upload ausdrücklich testen – ein frei erreichbares Projektverzeichnis ohne funktionierende Sperre ist nicht akzeptabel.

## 3. Erstinstallation

1. Freigegebenen Versionsstand beziehen, per SFTP/FTP hochladen und den DocumentRoot auf `public/` setzen.
2. Leere Datenbank und eigenen Datenbankbenutzer anlegen; Zugangsdaten nirgends in Git oder SQL-Dateien eintragen.
3. Das vollständige Schema **einmalig in die leere Datenbank** importieren: `database/mysql-mariadb/schema.sql` (MySQL/MariaDB) bzw. `database/sqlite/schema.sql` (SQLite).
4. `config.local.example.php` nach `config.local.php` kopieren (außerhalb von `public/`), Datenbankwerte eintragen und einen zufälligen `installer_key` mit mindestens 64 Zeichen setzen (Passwortmanager verwenden).
5. `https://DEINE-DOMAIN/setup.php` aufrufen. Die Seite prüft Datenbankverbindung und Argon2id, verlangt den Installationsschlüssel und legt Team, erstes Teamleiterkonto und Rollen in einer Transaktion an (Passwort mindestens 14 Zeichen). Sie akzeptiert nur HTTPS, verweigert die Einrichtung, sobald ein Benutzer oder Team existiert, und verhindert parallele Installationen. Mit SSH-Zugang gibt es alternativ `bin/create-first-team.php`.
6. `installer_key` danach vollständig aus `config.local.php` entfernen.
7. Mit dem Teamleiterkonto anmelden und mit Testdaten prüfen: Testkonto anlegen, Passwortwechsel beim ersten Login, Testdienst, Frei-Antrag und Tausch mit zwei Konten, Druck und iCal.

## 4. Konfiguration

Maßgeblich ist die kommentierte Vorlage [`config.local.example.php`](../config.local.example.php). Die Datei enthält:

| Schlüssel | Zweck |
|---|---|
| `database` | `driver` (`mysql` oder `sqlite`), Host, Name, Benutzer, Passwort, optional Port bzw. SQLite-`path` außerhalb von `public/` |
| `installer_key` | nur bis zum Abschluss der Ersteinrichtung |
| `mobile.allowed_origins` | zulässige native Ursprünge (`https://localhost`, `capacitor://localhost`); für lokale Entwicklung z. B. `http://localhost:5173` ergänzen |
| `mobile.trusted_proxies` | einzelne IPs oder CIDR-Netze bestätigter Reverse Proxies; standardmäßig leer, niemals pauschale Netze wie `0.0.0.0/0` |
| `ntfy` | optionale Benachrichtigungen (siehe unten) |

Die Datei liegt außerhalb von `public/`, steht in `.gitignore` und darf nicht in GitHub, Tickets, Screenshots oder Chats landen (Dateirechte nach Möglichkeit `chmod 600`). Alternativ gelten die Umgebungsvariablen `APP_DB_DRIVER`, `APP_DB_PATH`, `APP_DB_HOST`, `APP_DB_NAME`, `APP_DB_USER`, `APP_DB_PASSWORD`, `APP_DB_PORT`; sie haben Vorrang vor der Datei.

**ntfy einrichten**

1. Pro Team einen eigenen, schwer erratbaren Topic anlegen (`A–Z a–z 0–9 _ -`, höchstens 128 Zeichen); Schlüssel ist die **Team-ID**.
2. Bei geschützten Topics einen Zugriffstoken eintragen.
3. `base_url` muss mit `https://` beginnen (Standard `https://ntfy.sh`, eigener Server möglich).
4. `'enabled' => true` setzen; Teammitglieder abonnieren den Topic in der ntfy-App.

Versendet wird per cURL mit aktiver Zertifikatsprüfung, ersatzweise über PHP-Streams. Nachrichten enthalten nur Vornamen, Datum und Ereignisart. Wer den Topic kennt, kann mitlesen – behandle ihn wie ein Geheimnis. Ohne Konfiguration werden Nachrichten als „Nicht konfiguriert“ markiert; die Anwendung funktioniert unverändert weiter.

## 5. Updates und Datenbankänderungen

**Vor jedem Update:** freigegebenen Versionsstand und Änderungshinweise prüfen, Dateien und Datenbank sichern.

1. Geänderte PHP-, JS- und CSS-Dateien hochladen, **ohne `config.local.php` zu überschreiben**. Die Einstiegsseiten enthalten Versionsparameter für den Browser-Cache und müssen mitkommen.
2. Datenbank und lokale Konfiguration bleiben bei normalen Code-Updates unverändert.
3. Eine Datenbankanpassung nur ausführen, wenn sie ausdrücklich vorgesehen ist – nach Backup und Prüfung des tatsächlichen Datenbankstands.
4. Anmeldung, Mitarbeiter- und Teamleitungsansicht sowie die geänderte Funktion mit Testdaten prüfen; Browser-Cache neu laden.

**Grundregel:** Die vollständigen Schemata sind ausschließlich für **neue, leere** Datenbanken bestimmt – niemals über eine bestehende Datenbank importieren. Sie enthalten den aktuellen Stand aller Tabellen, Spalten, Indizes und Constraints (auch Mobile-Auth, Rate-Limits, Plansicherung). Auf Manitu gibt es nur eine Working-/Testdatenbank. Erforderliche Änderungen daran werden als einmalige Skripte bereitgestellt, die nach erfolgreicher Ausführung und Kontrolle aus dem Repository entfernt werden. Aktuell liegt noch `database/mysql-mariadb/upgrade-plan-backups.sql` bereit (legt die Tabelle `plan_backups` an, nur für die bestehende Manitu-Datenbank). Der Pfad `database/schema.sql` ist ein Kompatibilitätspfad für die CI-Tests; für Neuinstallationen gilt `database/mysql-mariadb/schema.sql`.

## 6. Benutzer- und Teamverwaltung

Den Alltag erledigen die Teamleitungen in der Anwendung (Handbuch B6). Serverseitig erzwungen werden: Passwörter mit mindestens 14 Zeichen und erzwungener Wechsel beim ersten Login; die letzte aktive Teamleitung kann nicht entfernt oder deaktiviert werden (Teamzeile wird dabei gesperrt); ein Passwort-Reset betrifft das globale Konto, wird protokolliert und widerruft alle nativen App-Tokens des Kontos.

## 7. Wartung und Reset-Skripte (nur Testdaten)

Wartung nur mit aktueller Sicherung. Die Skripte liegen je Datenbanktyp in `database/mysql-mariadb/` bzw. `database/sqlite/`, sind **destruktiv** und werden von der Anwendung nie automatisch ausgeführt. Vorher Datenbanktyp und Zieldatenbank kontrollieren.

| Datei | Wirkung |
|---|---|
| `reset-all.sql` | löscht alle Datensätze, lässt die Tabellenstruktur bestehen |
| `reset-rosters.sql` | löscht Dienstplan- und Planungsdaten, Monatsstatus, Frei-Anträge, Tauschangebote, ntfy-Benachrichtigungen und Audit-Ereignisse; Benutzer, Teams, Rollen, Mitgliedschaften, Sollstunden, Abwesenheiten, Rotationsplätze und Teameinstellungen bleiben erhalten |

Nach `reset-rosters.sql` ist ein Team ohne Dienste und kann in der Jahresplanung wieder auf ein anderes Modell umgestellt werden.

## 8. Sicherung und Wiederherstellung

- **In der Anwendung:** Die Teamleitung kann fertige Monatspläne versioniert sichern und wiederherstellen (Handbuch B4). Das sichert nur Dienstpläne, nicht Konten, Abwesenheiten oder Konfiguration.
- **Auf Infrastrukturebene:** Die Anwendung enthält keinen automatisierten Datenbank-Backup-/Restore-Ablauf. Vor produktivem Betrieb ist ein dokumentierter Prozess nötig: regelmäßige Datenbanksicherung, getrennte und zugriffsgeschützte Ablage, verschlüsselte Sicherungen, Sicherung von Anwendungsversion und Konfiguration, definierte Aufbewahrungsfristen und regelmäßige Wiederherstellungstests. Eine Sicherung gilt erst nach erfolgreich getesteter Wiederherstellung als verlässlich.

## 9. Protokollierung und Wartungsaufgaben

Audit-Ereignisse (`audit_events`) gibt es u. a. für Dienständerungen, Mitarbeiterverwaltung, Frei-Anträge, Tauschumsetzung, Rotationsplätze, Jahresplan-Übernahmen (zusätzlich `year_plan_runs`), Modellwechsel, Plansicherungen und -wiederherstellungen sowie Geräte- und Tokenereignisse. Einträge enthalten Identitäts-Schnappschüsse. Die Tabelle liegt in derselben Datenbank, ist nicht manipulationsgeschützt und ein Nachvollziehbarkeitsmechanismus, kein revisionssicherer Nachweis. ntfy-Fehler schreiben zusätzlich eine Zeile ins PHP-Fehlerprotokoll (ohne Zugangsdaten).

Abgelaufene native Tokens werden ohne Cronjob durch reguläre API-Aufrufe höchstens einmal täglich in begrenzten Paketen bereinigt (`app_maintenance_state`); Fehler dabei blockieren keine Anfrage.

## 10. Tests

GitHub Actions (`.github/workflows/tests.yml`) führt JavaScript-Syntaxprüfung, Mobile-Build und -Tests, PHP-Syntaxprüfung, PHP-Regressionstests sowie MySQL-8-Integrationstests aus. Lokal:

| Befehl | Prüft |
|---|---|
| `npm test` | JavaScript-Domänenlogik, Export-Formate |
| `php tests/year-planning-rules.php`, `block-planning-rules.php`, `block-roster-generator.php` | Rotationsmatrix, Blockregeln, Generator, Ruhetage je Modell |
| `php tests/authorization.php` | zentrale Rollenentscheidung (SQLite) |
| `php tests/authorization-mysql.php`, `api-authorization.php`, `concurrency-team-membership.php` | Berechtigungen, HTTP-API, Parallelzugriff |
| `php tests/mobile-auth-service.php`, `login-rate-limiter.php` | native Tokens, Rotation, Replay, Rate-Limits |
| `php tests/plan-backup-service.php` | Plansicherung und Wiederherstellung |
| `php tests/sqlite-schema.php`, `sqlite-concurrency.php` | SQLite-Schema und Parallelzugriff |
| `php tests/year-planning-models.php` | Jahresplanung inkl. Modellwechsel (legt eigene Teams an, läuft zuletzt) |

Die MySQL-Tests brauchen eine Test-Datenbank mit frischem Schema und die Variablen `PLANUNG_TEST_DSN`, `PLANUNG_TEST_DB_USER`, `PLANUNG_TEST_DB_PASSWORD`. **Niemals gegen eine Produktivdatenbank ausführen.** Die Tests sind gezielte Szenarien und ersetzen weder eine vollständige Sicherheitsabnahme noch einen Test auf der konkreten Hosting-/MariaDB-Version.

## 11. Sicherheitsstatus

Entwicklungsprototyp: Freigabekriterien und offene Punkte stehen in [Architektur-und-Sicherheit.md](Architektur-und-Sicherheit.md), Abschnitt 7. HTTPS, Argon2id, CSRF-Schutz oder zentrale Speicherung allein bedeuten keine Produktivfreigabe.
