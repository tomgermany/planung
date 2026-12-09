# Administrationshandbuch – Betrieb und technische Administration

**Geltungsbereich:** Branch `feintuning`, PHP/MySQL-Variante für Manitu Shared Hosting  
**Zielgruppe:** Personen, die Installation, Datenbank, Webspace und technische Wartung verantworten

Dieses Handbuch beschreibt die technische Administration der Anwendung. Die fachliche Bedienung durch Teamleitungen ist in [teamleitung.md](teamleitung.md) beschrieben.

## 1. Rollenverständnis

Die Anwendung kennt derzeit teambezogene Rollen:

- `employee`: Mitarbeiterfunktionen;
- `team_lead`: zusätzliche Planungs- und Verwaltungsfunktionen.

Ein Benutzer kann beide Rollen besitzen. Mehrere Teamleitungen pro Team sind möglich. Es gibt derzeit keine separate globale Superadmin-Rolle innerhalb der Anwendung.

Die technische Administration des Webspace und der Datenbank ist davon getrennt. Wer Zugriff auf Manitu-Kundenkonto, PHP-Dateien oder MySQL hat, besitzt weitreichende technische Macht und muss entsprechend geschützt werden.

## 2. Technische Voraussetzungen

- PHP 8.2 oder neuer (tatsächliche Kompatibilität beim Hoster prüfen);
- PDO und PDO-MySQL;
- MySQL 8.0 oder kompatibles MariaDB;
- Argon2id-Unterstützung in der PHP-FPM-Umgebung;
- HTTPS für die gesamte Domain;
- Webroot möglichst ausschließlich auf `public/`;
- SFTP/FTP und phpMyAdmin für die in dieser Anleitung beschriebenen manuellen Schritte.

Node.js ist auf dem Webserver nicht erforderlich. Das Frontend besteht aus nativen JavaScript-Modulen.

## 3. Verzeichnis- und Webroot-Konzept

Das Repository enthält unter anderem:

- `public/`: öffentlich erreichbare PHP-Einstiegsseiten, API und statische Assets;
- `src/`: PHP-Anwendungslogik;
- `database/`: Schema, Migrationen und bewusst destruktive Wartungsskripte;
- `docs/`: Dokumentation;
- `config.local.php`: lokale Geheimnisse, nur im Projektverzeichnis oberhalb von `public/`.

Der DocumentRoot der Domain soll auf `planung/public` zeigen. Dadurch sind Konfiguration, Quellcode, SQL-Dateien und Dokumentation nicht direkt per HTTP erreichbar.

Die Datei `config.local.php` darf weder in `public/` liegen noch in Git eingecheckt werden. Die Datei enthält mindestens Datenbankzugangsdaten und während der Ersteinrichtung zusätzlich den Installationsschlüssel.

## 4. Erstinstallation

Die vollständige Upload-Anleitung mit Bildschirmablauf befindet sich in [manitu-installation.md](manitu-installation.md). Kurzfassung:

1. Den freigegebenen Entwicklungsstand des Branches `feintuning` als ZIP beziehen und Verzeichnisstruktur erhalten.
2. Dateien per SFTP/FTP hochladen.
3. DocumentRoot auf `public/` setzen.
4. Eigene MySQL-Datenbank und Datenbankbenutzer anlegen.
5. `database/schema.sql` einmalig in phpMyAdmin importieren.
6. `config.local.php` aus der Vorlage erstellen und Zugangsdaten eintragen.
7. Einen zufälligen `installer_key` mit mindestens 64 Zeichen eintragen.
8. `/setup.php` ausschließlich über HTTPS aufrufen und erstes Teamleiterkonto anlegen.
9. Nach erfolgreicher Einrichtung den Eintrag `installer_key` aus `config.local.php` entfernen.
10. Mit dem eingerichteten Teamleiterkonto anmelden und Installation prüfen.

Die Installationsseite ist für die einmalige Ersteinrichtung gedacht. Sie verweigert eine weitere Einrichtung, sobald bereits ein Team oder Benutzerkonto vorhanden ist.

## 5. Updates und Datenbankmigrationen

Vor jedem Update:

1. Branch und Commit kontrollieren, der ausgerollt werden soll.
2. Aktuellen Stand von Dateien und Datenbank sichern.
3. Release-/Änderungshinweise und betroffene Migrationen lesen.
4. PHP-/JS-Dateien aktualisieren, ohne `config.local.php` zu überschreiben.
5. Nur die für die vorhandene Datenbank noch nicht ausgeführten Migrationen in der angegebenen Reihenfolge ausführen.
6. Anmeldung, Mitarbeiteransicht, Teamleitungsansicht und die geänderte Funktion testen.

Migrationen sind nicht beliebig wiederholbar. Nicht nochmals `database/schema.sql` über eine bestehende Datenbank importieren.

### Datenbankupdates im aktuellen Arbeitsmodell

Für eine neue, leere Datenbank wird ausschließlich das vollständige `database/schema.sql` importiert.

Für die bestehende Testdatenbank im Mehrteam-/Poolmodell werden – jeweils nach einer Sicherung und nur einmal – diese Dateien in der Reihenfolge ausgeführt:

| Datei | Zweck |
|---|---|
| `database/update-pool-model.sql` | Ergänzt Team-Dienstplanmodell und offene Pooldienste |
| `database/update-contract-hours.sql` | Legt die zentrale Historie der Vertragssollstunden an |
| `database/update-team-model-selection.sql` | Ermöglicht den zunächst offenen Modellstatus; die Teamleitung wählt Rotation oder Pool |

Die Dateien werden bei einer bestehenden Datenbank in dieser Reihenfolge jeweils einmal ausgeführt. Die letzte Migration lässt vorhandene Teams unverändert und setzt nur den Standard für künftig neu angelegte Teams auf `pending`. Neue Teams werden erst nach der Modellwahl durch ihre Teamleitung für die Dienstplanung freigeschaltet. Ein Wechsel ist serverseitig gesperrt, sobald mindestens ein Dienst im Team gespeichert wurde.

Für eine neue, leere Datenbank ist keine zusätzliche Migration erforderlich; alle Änderungen sind bereits in `schema.sql` enthalten.

Die früheren Einzelmigrationen 001 bis 006 sind im aktuellen Arbeitsmodell nicht mehr enthalten. `schema.sql` darf nicht über eine bestehende Datenbank importiert werden.
## 6. Konfiguration und Geheimnisse

Die lokale Konfiguration wird außerhalb des Webroots gespeichert. Sie darf nicht in GitHub, Tickets, Screenshots oder Chatnachrichten veröffentlicht werden.

Beispielstruktur:

```php
<?php
declare(strict_types=1);

return [
    'database' => [
        'host' => 'DB_HOST',
        'name' => 'DB_NAME',
        'user' => 'DB_USER',
        'password' => 'DB_PASSWORD',
    ],
    // Nur bis zum Abschluss der Ersteinrichtung vorhanden:
    'installer_key' => 'ZUFALLSWERT_MIT_MINDESTENS_64_ZEICHEN',
];
```

Der Schlüssel ist kein Ersatz für das Datenbankpasswort. Nach der Einrichtung den kompletten Eintrag `installer_key` entfernen. Das Datenbankpasswort bleibt bestehen.

## 7. Benutzer- und Teamverwaltung

Die alltägliche Verwaltung von Teamkonten erfolgt durch Teamleitungen in der Anwendung. Technische Administratoren sollen Konten nicht direkt per SQL bearbeiten, solange die Anwendung dafür eine Verwaltungsfunktion bereitstellt.

Mögliche Teamleitungsaktionen:
- Konto anlegen;
- zusätzliche Teamleiterrolle vergeben;
- Konto aktivieren/deaktivieren;
- temporäres Passwort setzen;
- Kalenderfarbe festlegen;
- Mitglied aus dem aktuell verwalteten Team entfernen. Das globale Benutzerkonto bleibt bestehen, solange es noch Mitgliedschaften in anderen Teams besitzt; erst ohne weitere Teammitgliedschaften wird das Konto vollständig entfernt.

Ein Initial- oder temporäres Passwort muss mindestens 14 Zeichen lang sein. Es ist über einen getrennten sicheren Kanal zu übermitteln. Beim ersten Login wird eine Änderung erzwungen.

Die letzte aktive Teamleitung kann innerhalb des betroffenen Teams nicht entfernt oder deaktiviert werden. Beim Entfernen eines Mitglieds wird nur die Mitgliedschaft im ausgewählten Team beendet; andere Teammitgliedschaften bleiben bestehen. Das eigene Teamleiterkonto kann sich nicht selbst aus dem Team entfernen.

## 8. Datenbank und Wartung

Die Datenbank enthält Konten, Rollen, Mitgliedschaften, Dienste, Frei-Anträge, Tauschangebote, Monatsstatus und Audit-Ereignisse.

Wartungsarbeiten nur mit einer aktuellen Sicherung durchführen. Insbesondere direkte SQL-Löschungen wirken unmittelbar und können nicht über die Oberfläche rückgängig gemacht werden.

### Vorhandene Reset-Skripte

- `database/reset-testdaten.sql`: löscht alle Dienstzeilen und Audit-Ereignisse. Konten, Teams und Mitgliedschaften bleiben bestehen.
- `database/reset-rotation-2027.sql`: löscht sämtliche Dienste im Kalenderjahr 2027 teamübergreifend. Konten, Mitgliedschaften, Farben und Audit-Ereignisse bleiben bestehen.

Diese Skripte sind destruktiv und nicht Teil des normalen Betriebs. Nicht ausführen, wenn die zu löschenden Daten nicht ausdrücklich als Testdaten freigegeben und gesichert sind.

## 9. Sicherung und Wiederherstellung

Vor produktivem Betrieb muss ein dokumentierter Sicherungsprozess eingerichtet werden. Mindestens erforderlich:

- regelmäßige Datenbanksicherung;
- getrennte, zugriffsgeschützte Ablage der Sicherungen;
- Schutz der Sicherungen mit Verschlüsselung;
- Sicherung der Anwendungsversion und der Konfiguration (ohne Geheimnisse in ungeschützten Ablagen);
- definierte Aufbewahrungsfristen;
- regelmäßiger Wiederherstellungstest.

Ein Backup ist erst dann verlässlich, wenn eine Wiederherstellung erfolgreich getestet wurde. Die Anwendung enthält derzeit keinen vollständig automatisierten Backup-/Restore-Workflow.

## 10. Protokollierung

Die Anwendung schreibt Audit-Ereignisse für wesentliche Aktionen, darunter Dienständerungen, Mitarbeiterverwaltung, Frei-Anträge, Entscheidungen, Rotationsgenerierung und Tauschumsetzung.

Audit-Einträge enthalten Identitäts-Schnappschüsse, damit sie nach dem Löschen eines Benutzerkontos weiterhin einer Person zugeordnet werden können.

**Einschränkung:** Die Audit-Tabelle ist derzeit nicht manipulationsgeschützt und wird nicht automatisch in ein unabhängiges externes System gespiegelt. Ein Datenbankadministrator mit ausreichenden Rechten kann Einträge verändern oder löschen. Das Protokoll ist daher aktuell ein Anwendungshistorien- und Nachvollziehbarkeitsmechanismus, kein revisionssicherer Nachweis.

## 11. Sicherheitsstatus und Produktivfreigabe

Der aktuelle Stand ist ein Entwicklungsprototyp. Insbesondere gilt:

- Dienstzeiten werden serverseitig in PHP verarbeitet und in MySQL gespeichert.
- Ende-zu-Ende-Verschlüsselung gegen den Hosting-Anbieter ist kein Projektziel. Manitu wird als vertraglich gebundener, vertrauenswürdiger Hosting-Anbieter betrachtet; AVV und TOM sind vor Produktivbetrieb zu prüfen.
- Gezielte Negativtests für zentrale Services und ausgewählte HTTP-API-Routen sind vorhanden. Eine systematische Prüfung sämtlicher Rollen- und Objektberechtigungen aller API-Aktionen bleibt offen.
- Login-Rate-Limiting ist implementiert und in der CI durch MySQL-Integrationstests eingebunden. Die automatisierten Berechtigungs- und Parallelzugriffstests sind vorhanden; eine vollständige unabhängige Sicherheitsabnahme steht weiterhin aus.
- Ein automatisierter sicherer Passwort-Reset-Versand fehlt.
- Audit-Protokolle sind nicht manipulationsgeschützt und nicht unabhängig gesichert.
- Dienstart-Vorlagen bleiben browserlokal; Vertragssollstunden werden zentral in MySQL gespeichert.
- Automatische E-Mail- oder Push-Benachrichtigungen sind noch nicht enthalten.
- Eine vollständige arbeitszeitrechtliche Prüfung ist nicht Bestandteil des aktuellen Systems.
- Native Android- und iOS-Apps sind spätere Clients derselben PHP-API. Eine Windows-EXE oder Desktopinstallation ist nicht geplant.

Bis zur Umsetzung und unabhängigen Prüfung der Sicherheitsmaßnahmen dürfen keine echten sensiblen Mitarbeiter- oder Dienstplandaten verarbeitet werden. HTTPS, Argon2id, CSRF-Schutz oder zentrale MySQL-Speicherung allein bedeuten keine Produktivfreigabe.

## 12. Update-Checkliste

- [ ] Richtigen Branch und Commit geprüft
- [ ] Backup von Datenbank und Anwendung erstellt
- [ ] `config.local.php` geschützt und nicht überschrieben
- [ ] Erforderliche Migrationen in korrekter Reihenfolge ausgeführt
- [ ] PHP- und JavaScript-Dateien aktualisiert
- [ ] Browsercache durch Versionsparameter aktualisiert bzw. neu geladen
- [ ] Anmeldung und Abmeldung geprüft
- [ ] Mitarbeiteransicht geprüft
- [ ] Teamleitungsansicht und Verwaltungsseite geprüft
- [ ] Geänderte Funktion mit Testdaten geprüft
- [ ] Wiederherstellbarkeit der Sicherung nicht ungeprüft vorausgesetzt


## Plattform- und Hostingentscheidung

Die Browseranwendung bleibt der vollständige, installationsfreie Zugang. Native Apps für Android und iOS sind als spätere Clients vorgesehen und greifen auf dieselbe PHP-API und dieselbe MySQL-Datenbank zu. Für Windows wird keine EXE und keine installierbare Desktop-Anwendung entwickelt; Windows-Nutzer verwenden den Browser. Fachlogik und Berechtigungen werden ausschließlich zentral im PHP-Backend durchgesetzt.

Manitu wird als vertrauenswürdiger, vertraglich gebundener Hosting-Anbieter betrachtet. Vor Produktivbetrieb sind AVV nach Art. 28 DSGVO, TOM, Hostingbedingungen sowie Speicher- und Backup-Regelungen zu prüfen. Eine Ende-zu-Ende-Verschlüsselung mit dem Ziel, den Hoster technisch vom Klartext auszuschließen, ist kein Projektziel. Das entbindet nicht von HTTPS, sicherer Speicherung, restriktiven Berechtigungen, Protokollierung und unabhängiger Sicherheitsprüfung.
