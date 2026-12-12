# Dienstplanung

Responsive, browserbasierte Dienstplan-Webanwendung für Teams mit Schicht- und Bereitschaftsdiensten. Das Repository enthält zwei technisch eigenständige Ausführungen: die bestehende PHP-Anwendung für Manitu und eine zusätzliche ASP.NET-Web-Forms-Anwendung für eine noch zu bestätigende Windows-/IIS-Umgebung.

Die Browseranwendung ist der vollständige Zugang auf Desktop, Tablet und Smartphone. Native Apps für Android und iOS sind als mögliche spätere Clients vorgesehen.

**Projektstatus:** Entwicklungs- und Working-Modell. Bis zu einer ausdrücklichen Produktivfreigabe ausschließlich synthetische Testdaten verwenden.

## Zwei eigenständige Ausführungen

| Ausführung | Technologie | Zielumgebung | Status |
|---|---|---|---|
| PHP | PHP 8.2+, JavaScript, PDO | Manitu Shared Hosting | Bestehendes Working-Modell |
| ASP.NET | Klassisches ASP.NET Web Forms, zunächst .NET Framework 4.8 | Windows Server mit IIS | Projektgerüst; Zielversion muss am vorhandenen Server bestätigt werden |

Die ASP.NET-Ausführung liegt getrennt unter [aspnet-webforms/](aspnet-webforms/). Sie ist kein PHP-Add-on und wird nicht auf dem Manitu-PHP-Webspace ausgeführt. Die Wahl von Web Forms berücksichtigt, dass im vorgesehenen Umfeld bereits .aspx-Seiten verwendet werden. Ob diese tatsächlich ASP.NET Web Forms sind und welche IIS-/Framework-Version installiert ist, muss noch geprüft werden. ASP.NET Core kann klassische Web-Forms-Seiten nicht direkt ausführen.

Beide Anwendungen sollen dieselben fachlichen Regeln und Ergebnisse abbilden. Die PHP-Ausführung bleibt die bestehende Referenz, bis die ASP.NET-Version ihre fachliche Parität durch gemeinsame Testfälle nachgewiesen hat. Eine gemeinsame Datenbank wird nicht vorausgesetzt.

## Funktionen der PHP-Referenzanwendung

### Dienstplanung

- Monatskalender mit Tages-, Spät- und Nachtdiensten sowie Diensten über Mitternacht
- Vier auswählbare bzw. berechenbare Dienstplanvarianten: zwei Rotationsmodelle, ein Blockmodell und ein Poolmodell
- Berechnung der Dienstplanmodelle mit Vorschau und Bewertung; jedes berechnete Modell kann ausgewählt und in den Dienstplan übernommen werden
- Sechs Rotationsplätze und konfigurierbare Rotationszuordnung
- Berücksichtigung von Beschäftigungsumfang, Vertragssollstunden und mehrtägigen Abwesenheiten in der Jahresplanung
- Besetzungs- und Ruhezeitprüfung; erkannte Konflikte werden ausgewiesen und nicht stillschweigend übergangen
- Offene Pooldienste, die Mitarbeitende selbst übernehmen können; Teamleitungen können Dienste zuweisen und Zuordnungen aufheben
- Monatsstatus: Entwurf, Bearbeitung und Fertig
- Druckansichten und iCalendar-Export

### Mitarbeitende und Teamleitung

- Benutzerkonten mit teambezogenen Rollen und Mitgliedschaften
- Verwaltung mehrerer Teams und Auswahl des Dienstplanmodells je Team
- Vertragliche Sollstunden mit Gültig-ab-Monat-Historie
- Mehrtägige Abwesenheiten mit Kategorie und Status
- Frei-Anträge mit Genehmigung oder Ablehnung durch die Teamleitung
- Diensttausch zwischen Mitarbeitenden mit beidseitiger Zustimmung und anschließender Umsetzung durch die Teamleitung
- Jahresmonitoring und Auswertung der Dienste
- Audit-Protokollierung wesentlicher Änderungen und Teamleitungsaktionen

### Benachrichtigungen

Optionale Push-Benachrichtigungen werden über [ntfy](https://ntfy.sh) unterstützt. Die Konfiguration erfolgt serverseitig je Team mit eigenem Topic und optionalem Zugriffstoken. Zugangsdaten gehören ausschließlich in die lokale Serverkonfiguration und nicht ins Repository. ntfy kann deaktiviert bleiben; ohne aktivierte Konfiguration ist der Benachrichtigungsdienst nicht in Betrieb.

## Technische Grundlage

- PHP 8.2 oder neuer
- JavaScript als native ES-Module
- REST-API mit JSON über HTTPS
- PDO als Datenbankzugriff
- MySQL 8.0 oder kompatibles MariaDB
- SQLite über PDO_SQLite
- Kein Node.js auf dem Webserver erforderlich
- Zielhosting für den MySQL-Betrieb: Manitu Shared Hosting

MySQL/MariaDB und SQLite verwenden jeweils ein eigenes vollständiges Datenbankschema. Der verwendete Datenbanktreiber und die Verbindungsdaten werden lokal auf dem Server konfiguriert. SQL Server wird derzeit nicht unterstützt.

## Datenbank und Konfiguration

Die vollständigen Schemata und Wartungsskripte sind nach Datenbanktyp getrennt:

| Datenbank | Schema | Reset-Skripte |
|---|---|---|
| MySQL / MariaDB | `database/mysql-mariadb/schema.sql` | `database/mysql-mariadb/reset-all.sql`, `reset-rosters.sql` |
| SQLite | `database/sqlite/schema.sql` | `database/sqlite/reset-all.sql`, `reset-rosters.sql` |

- `reset-all.sql` löscht sämtliche Datensätze, lässt die Tabellenstruktur aber bestehen.
- `reset-rosters.sql` löscht Dienstplan- und Planungsdaten, Monatsstatus, Frei-Anträge, Tauschangebote, ntfy-Benachrichtigungen und Audit-Ereignisse. Benutzer, Teams, Rollen und Mitgliedschaften, Vertragssollstunden, Abwesenheiten, Rotationsplätze und Teameinstellungen bleiben erhalten.
- Reset-Skripte sind destruktive Wartungswerkzeuge für ausdrücklich freigegebene Testdaten. Vor ihrer Ausführung ist eine Sicherung anzulegen und die ausgewählte Datenbank zu kontrollieren.
- Die Anwendung führt Reset-Skripte nicht automatisch aus.

Die lokale Datei `config.local.php` enthält Datenbankzugangsdaten, den Installationsschlüssel für die Ersteinrichtung und bei Bedarf die ntfy-Konfiguration. Sie muss außerhalb des öffentlichen Webroots liegen und darf nicht in Git eingecheckt oder veröffentlicht werden. Eine Vorlage ohne echte Zugangsdaten liegt in `config.local.example.php`.

Für eine neue, leere Datenbank wird ausschließlich das vollständige Schema des gewählten Datenbanktyps importiert. Ein Schema-Import ist nicht dafür bestimmt, über eine bereits befüllte Datenbank ausgeführt zu werden.

## Installation

Eine ausführliche Anleitung für Einrichtung und Betrieb auf Manitu Shared Hosting steht in [docs/betrieb.md](docs/betrieb.md).

Kurzüberblick:

1. PHP-Webanwendung auf den Webspace übertragen.
2. Den Webroot möglichst auf das Verzeichnis `public/` setzen.
3. Eine leere MySQL-/MariaDB-Datenbank anlegen und `database/mysql-mariadb/schema.sql` importieren – oder SQLite mit PDO_SQLite und einem Datenbankpfad außerhalb von `public/` konfigurieren.
4. `config.local.php` anhand von `config.local.example.php` lokal auf dem Server einrichten.
5. Die geschützte Ersteinrichtung über `public/setup.php` aufrufen und das erste Teamleiterkonto anlegen.
6. Den Installationsschlüssel nach erfolgreicher Einrichtung aus der lokalen Konfiguration entfernen.

Die echte Konfigurationsdatei darf nicht überschrieben werden, wenn Anwendungscode aktualisiert wird.

## Sicherheit und Freigabestatus

Bereits umgesetzt sind unter anderem:

- Argon2id-Passwort-Hashing
- serverseitige Sitzungen und CSRF-Schutz
- Sicherheitsheader
- Login-Rate-Limiting
- teambezogene Rollen- und Berechtigungsprüfungen
- serverseitige Validierung und Datenbanktransaktionen
- Audit-Ereignisse für wesentliche Änderungen

Automatisierte Prüfungen decken unter anderem PHP- und JavaScript-Prüfungen sowie ausgewählte Datenbank-, API-Berechtigungs- und Parallelzugriffsszenarien ab. Solche Tests ersetzen keine vollständige Sicherheitsabnahme.

Vor einem Produktiveinsatz sind insbesondere ein unabhängiger Sicherheitsreview, die vollständige Prüfung aller Rollen- und Objektberechtigungen, ein sicherer Passwort-Wiederherstellungs- und Sitzungswiderrufsprozess, unabhängige Audit-Sicherung, nachgewiesene Backup-Wiederherstellung sowie die Prüfung von Datenschutz, AVV und Hostingbedingungen erforderlich.

Die Anwendung verarbeitet fachliche Daten serverseitig. Eine Ende-zu-Ende-Verschlüsselung mit dem Ziel, den Hosting-Anbieter vom Klartext auszuschließen, ist nicht vorgesehen. HTTPS, sicherer Schutz gespeicherter Daten, restriktive Berechtigungen und ein angemessener Umgang mit Sicherungen bleiben erforderlich.

## Dokumentation

- [Dokumentationsübersicht](docs/README.md)
- [Mitarbeiterhandbuch](docs/benutzer.md)
- [Teamleitungshandbuch](docs/teamleitung.md)
- [Fachkonzept und Jahresrotation](docs/fachkonzept.md)
- [Technik: Architektur, PHP-Backend und API](docs/technik.md)
- [Betrieb: Installation, Administration und Datenbank](docs/betrieb.md)
- [SQLite-Hinweise](docs/sqlite.md)
- [Sicherheitsarchitektur](docs/sicherheitsarchitektur.md)
- [ASP.NET-Web-Forms-Projekt und offene Serverfragen](aspnet-webforms/README.md)

## Lizenz

Der eigene Quellcode dieses Projekts steht unter der Apache License 2.0 mit der Commons Clause License Condition v1.0. Nutzung, Veränderung und kostenlose Weitergabe sind im Rahmen dieser Bedingungen erlaubt; der Verkauf der Software sowie kostenpflichtige Angebote, deren Wert ganz oder wesentlich aus ihrer Funktionalität stammt, sind untersagt. Die vollständigen Lizenzhinweise stehen in [`LICENSE`](LICENSE). Drittanbieter-Komponenten und eingebundene Ressourcen können abweichenden eigenen Lizenzbedingungen unterliegen.

## Entwicklungs- und Qualitätsregeln

- PHP- und JavaScript-Funktionen erhalten aussagekräftige Kommentare.
- Fachliche Regeln und Berechtigungen werden serverseitig durchgesetzt; die Oberfläche ist keine Sicherheitsgrenze.
- Keine selbst entwickelten kryptografischen Verfahren.
- Keine echten Mitarbeiter- oder Dienstplandaten vor einer formellen Produktivfreigabe.
- Änderungen an Datenbankschemata müssen die MySQL-/MariaDB- und SQLite-Variante berücksichtigen.
