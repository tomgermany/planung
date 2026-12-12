# Betrieb – Manitu, Datenbank und Wartung

Dieses Dokument beschreibt den Betrieb des aktuellen Entwicklungs- und Working-Modells. Die Anwendung ist noch nicht produktiv freigegeben; bis zur ausdrücklichen Freigabe ausschließlich synthetische Testdaten verwenden.

## 1. Aktuelle Betriebsumgebung

Die bestehende Working-Installation läuft auf Manitu Shared Hosting mit PHP und MySQL/MariaDB. Es existiert derzeit **eine einzige Datenbank**, die für das Working-Modell und dessen Testdaten verwendet wird. Es gibt keine getrennte Produktionsdatenbank.

Die Anwendung benötigt auf dem Webserver kein Node.js. Das Frontend wird als native JavaScript-Module ausgeliefert.

Voraussetzungen:

- PHP 8.2 oder neuer;
- PDO und PDO-MySQL;
- MySQL 8.0 oder kompatibles MariaDB;
- Argon2id-Unterstützung in der PHP-FPM-Umgebung;
- HTTPS;
- SFTP/FTP und phpMyAdmin für die manuelle Verwaltung.

SQLite wird zusätzlich unterstützt und automatisiert geprüft, ist aber nicht die Datenbank der bestehenden Manitu-Installation. Microsoft SQL Server wird nicht unterstützt.

## 2. Rollen und technische Administration

Die Anwendung verwendet teambezogene Rollen:

- `employee`: Mitarbeiterfunktionen;
- `team_lead`: zusätzliche Planungs- und Verwaltungsfunktionen.

Ein Benutzer kann beide Rollen besitzen. Mehrere Teamleitungen pro Team sind möglich. Eine separate globale Superadmin-Rolle innerhalb der Anwendung gibt es nicht.

Der Zugriff auf Manitu, PHP-Dateien, Konfiguration und Datenbank ist von den Teamrollen getrennt. Wer technische Administrationsrechte besitzt, hat weitreichende Zugriffsmöglichkeiten und muss diese entsprechend schützen.

## 3. Verzeichnis- und Webroot-Konzept

Das DocumentRoot soll möglichst ausschließlich auf `public/` zeigen.

- `public/`: öffentlich erreichbare PHP-Einstiegsseiten, API und statische Assets;
- `src/`: PHP-Anwendungslogik;
- `database/`: vollständige Datenbankschemata und manuelle Reset-Skripte;
- `docs/`: technische und fachliche Dokumentation;
- `bin/`: interne Wartungs- und CLI-Skripte;
- `config.local.php`: lokale Geheimnisse außerhalb von `public/`.

Die lokale Konfigurationsdatei darf weder öffentlich erreichbar sein noch in Git eingecheckt oder veröffentlicht werden. Sie enthält Datenbankzugangsdaten und bei einer Neuinstallation vorübergehend den Installationsschlüssel.

## 4. Neue Installation

Dieser Abschnitt gilt ausschließlich für die Einrichtung einer **neuen, leeren Instanz**. Er ist keine Anleitung zum Neuaufsetzen der bestehenden Manitu-Working-Installation.

1. Anwendung mit vollständiger Verzeichnisstruktur auf den Webspace übertragen.
2. DocumentRoot auf `public/` setzen.
3. Eine neue, leere MySQL-/MariaDB-Datenbank und einen eigenen Datenbankbenutzer anlegen.
4. Das vollständige Schema `database/mysql-mariadb/schema.sql` einmalig in diese leere Datenbank importieren.
5. `config.local.php` anhand von `config.local.example.php` außerhalb des Webroots anlegen und die Zugangsdaten eintragen.
6. Einen zufälligen `installer_key` mit mindestens 64 Zeichen eintragen.
7. `/setup.php` ausschließlich über HTTPS aufrufen und das erste Teamleiterkonto anlegen.
8. Nach erfolgreicher Einrichtung den Eintrag `installer_key` aus `config.local.php` entfernen.
9. Anmeldung, Mitarbeiteransicht, Teamleitungsansicht und grundlegende Planungsfunktionen mit synthetischen Testdaten prüfen.

Die Installationsseite ist nur für die Ersteinrichtung vorgesehen. Sie legt Team, Benutzerkonto, Mitgliedschaft und die Rollen `employee` und `team_lead` an. Wenn bereits ein Team oder Benutzerkonto vorhanden ist, wird eine erneute Einrichtung verweigert.

Für eine neue SQLite-Instanz gelten die Hinweise in [sqlite.md](sqlite.md). Das SQLite-Schema liegt unter `database/sqlite/schema.sql`.

## 5. Updates der bestehenden Manitu-Working-Installation

Ein normales Code-Update darf die bestehende Datenbank nicht verändern.

Vor jedem Update:

1. Repository, Zielstand und Commit prüfen.
2. Eine aktuelle Sicherung der bestehenden Manitu-Datenbank erstellen.
3. Die vorhandenen Anwendungsdateien sichern.
4. Geänderte PHP-, JavaScript-, CSS- und sonstige Anwendungsdateien hochladen.
5. Die vorhandene `config.local.php` unverändert erhalten und keinesfalls durch die Beispielkonfiguration ersetzen.
6. Anwendung mit synthetischen Testkonten prüfen.

**Wichtig für den aktuellen Stand:** Es gibt keine getrennte Produktionsdatenbank und die vorhandene Manitu-Datenbank ist die einzige Working-Datenbank. Das vollständige Schema darf nicht erneut importiert werden. Reset-Skripte dürfen nicht im Rahmen eines normalen Updates ausgeführt werden. Alte Einzel-Upgrade-Skripte sind keine allgemeine Update-Anleitung.

Falls eine zukünftige Codeänderung tatsächlich eine Schemaänderung erfordert, muss dafür zuerst eine konkrete, zum vorhandenen Datenbankstand passende Update-Anweisung erstellt und geprüft werden. Erst nach Backup und ausdrücklicher Freigabe darf diese Anweisung auf Manitu ausgeführt werden. Ein vollständiger Schemaimport oder Reset ist dafür kein Ersatz.

## 6. Datenbankschemata

Die vollständigen Schemata sind nach Datenbanktyp getrennt:

| Datenbank | Schema | Hinweis |
|---|---|---|
| MySQL/MariaDB | `database/mysql-mariadb/schema.sql` | Für neue, leere Datenbanken; bestehende Manitu-Datenbank nicht erneut importieren |
| SQLite | `database/sqlite/schema.sql` | Für neue SQLite-Datenbanken; automatische Initialisierung nur bei einer noch leeren Datenbank |
| SQL Server | nicht vorhanden | Nicht unterstützt |

Der frühere Pfad `database/schema.sql` bleibt vorerst als Kompatibilitätspfad für bestehende Tests erhalten. Für neue MySQL-/MariaDB-Installationen ist der dialektspezifische Pfad zu verwenden.

Weitere Einzelheiten stehen in [database/README.md](../database/README.md) und [sqlite.md](sqlite.md).

## 7. Reset-Skripte

Die Reset-Skripte sind ausschließlich manuelle, destruktive Werkzeuge für ausdrücklich freigegebene Testdaten. Sie werden von der Anwendung nicht automatisch ausgeführt.

Je Datenbanktyp gibt es:

- `reset-all.sql`: löscht alle Datensätze, behält die Tabellenstruktur;
- `reset-rosters.sql`: löscht Dienstplan- und Planungsdaten, Monatsstatus, Frei-Anträge, Tauschangebote, ntfy-Benachrichtigungen und Audit-Ereignisse. Benutzer, Teams, Rollen und Mitgliedschaften, Vertragssollstunden, Abwesenheiten, Rotationsplätze und Teameinstellungen bleiben bestehen.

Vor einer Ausführung sind zwingend:

1. ein vollständiges Backup anzulegen;
2. Datenbanktyp und konkrete Zieldatenbank zu kontrollieren;
3. die erwarteten Löschwirkungen anhand des Skripts zu prüfen;
4. sicherzustellen, dass die zu löschenden Daten ausdrücklich als entbehrliche Testdaten freigegeben sind.

**Diese Skripte dürfen nicht auf der bestehenden Manitu-Working-Datenbank ausgeführt werden, nur um eine Aktualisierung einzuspielen oder alte SQL-Dateien zu ersetzen.**

## 8. Konfiguration und Geheimnisse

Die lokale Konfiguration liegt außerhalb des Webroots. Die Datenbankverbindung kann über die Umgebungsvariablen `APP_DB_HOST`, `APP_DB_NAME`, `APP_DB_USER`, `APP_DB_PASSWORD` und optional `APP_DB_PORT` oder über den Abschnitt `database` in `config.local.php` eingerichtet werden.

Die Datei `config.local.example.php` ist nur eine Vorlage. Sie enthält keine echten Zugangsdaten und darf nicht anstelle der bestehenden lokalen Konfiguration hochgeladen werden.

Der Installationsschlüssel ist nur während der Ersteinrichtung erforderlich. Nach erfolgreicher Einrichtung muss `installer_key` aus der lokalen Konfiguration entfernt werden. Das Datenbankpasswort bleibt erhalten.

## 9. Team- und Benutzerverwaltung

Konten und Teammitgliedschaften sollen über die vorgesehenen Funktionen der Anwendung verwaltet werden, nicht durch direkte SQL-Manipulation.

- Rollen und Mitgliedschaften sind teambezogen.
- Ein Benutzerkonto kann Mitglied in mehreren Teams sein.
- Aktivieren oder Deaktivieren betrifft die Mitgliedschaft im ausgewählten Team.
- Das Entfernen aus einem Team beendet diese Mitgliedschaft; andere Teammitgliedschaften bleiben bestehen.
- Mehrere Teamleitungen pro Team sind möglich.
- Die letzte aktive Teamleitung eines Teams darf nicht entfernt oder deaktiviert werden.

Initial- und temporäre Passwörter müssen mindestens 14 Zeichen lang sein und über einen getrennten sicheren Kanal übermittelt werden. Beim nächsten Login wird ein Passwortwechsel erzwungen.

## 10. Sicherung und Wiederherstellung

Vor jeder Datenbank- oder Dateiänderung ist eine Sicherung anzulegen. Für einen späteren Produktivbetrieb sind mindestens erforderlich:

- regelmäßige Datenbanksicherungen;
- getrennte und zugriffsgeschützte Ablage;
- angemessener Schutz bzw. Verschlüsselung der Sicherungen;
- Sicherung der Anwendungsversion und der lokalen Konfiguration in geschützter Form;
- definierte Aufbewahrungsfristen;
- dokumentierte und regelmäßig erfolgreich getestete Wiederherstellung.

Ein Backup gilt erst dann als belastbar, wenn die Wiederherstellung praktisch getestet wurde. Die Anwendung stellt derzeit keinen vollständigen automatisierten Backup-/Restore-Workflow bereit.

Bei SQLite sind zusätzlich WAL-/SHM-Dateien und das vorgesehene SQLite-Backup-Verfahren zu beachten; siehe [sqlite.md](sqlite.md).

## 11. Audit und Benachrichtigungen

Wesentliche Anwendungsaktionen werden in Audit-Ereignissen protokolliert. Das Audit-Protokoll liegt in derselben Anwendungsdatenbank und ist nicht manipulationsgeschützt. Ein Datenbankadministrator kann Einträge verändern oder löschen. Es handelt sich deshalb um eine Anwendungshistorie, nicht um einen revisionssicheren Nachweis.

Optionale Push-Benachrichtigungen werden über ntfy unterstützt und serverseitig je Team konfiguriert. Topic und Zugriffstoken gehören ausschließlich in die lokale Serverkonfiguration. Ohne aktivierte und korrekt konfigurierte ntfy-Einstellungen ist der Push-Dienst nicht aktiv. Eine unabhängige Audit-Sicherung oder ein vollständiger externer Benachrichtigungskanal ist damit nicht automatisch gegeben.

## 12. Sicherheits- und Freigabestatus

Vorhanden sind unter anderem Argon2id-Passwort-Hashing, serverseitige Sitzungen, CSRF-Schutz, Sicherheitsheader, Login-Rate-Limiting sowie teambezogene Rollen- und Berechtigungsprüfungen. Automatisierte Tests prüfen ausgewählte Service-, API-, Datenbank- und Parallelzugriffsszenarien.

Vor einer Produktivfreigabe sind insbesondere erforderlich:

- vollständige Prüfung aller Rollen-, Team- und Objektberechtigungen;
- Prüfung der Sicherheitsfunktionen auf der konkreten Manitu-/MariaDB-Umgebung;
- sicherer Passwort-Wiederherstellungs- und Sitzungswiderrufsprozess;
- unabhängige bzw. manipulationserschwerte Audit-Sicherung;
- nachgewiesene Backup- und Wiederherstellungsfähigkeit;
- Prüfung von AVV, TOM, Hostingbedingungen und Datenschutzpflichten;
- unabhängiger Sicherheitsreview.

Manitu wird als vertrauenswürdiger, vertraglich gebundener Hosting-Anbieter betrachtet. Eine Ende-zu-Ende-Verschlüsselung mit dem Ziel, den Hoster technisch vom Klartext auszuschließen, ist kein Projektziel. HTTPS, restriktive Berechtigungen, Schutz gespeicherter Daten und Backups sowie Protokollierung bleiben erforderlich.

## 13. Update-Checkliste

- [ ] Zielrepository, Branch/Release und Commit geprüft
- [ ] Datenbank-Backup erstellt
- [ ] Anwendungsdateien gesichert
- [ ] `config.local.php` unverändert geschützt
- [ ] Keine Schema- oder Reset-Datei ungeprüft ausgeführt
- [ ] Geänderte Anwendungsdateien hochgeladen
- [ ] Anmeldung und Abmeldung geprüft
- [ ] Mitarbeiteransicht geprüft
- [ ] Teamleitungsansicht und Verwaltung geprüft
- [ ] Geänderte Planungsfunktion mit synthetischen Testdaten geprüft
- [ ] Datenbank und Monatspläne stichprobenartig kontrolliert
- [ ] Wiederherstellbarkeit nicht ungeprüft vorausgesetzt
