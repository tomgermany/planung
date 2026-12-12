# Betrieb – Administration, Manitu-Installation und Datenbank

Dieses Dokument bündelt die technische Administration, die konkrete Installation auf Manitu und die Datenbankhinweise. Die Abschnitte dienen unterschiedlichen Arbeitssituationen; für die erstmalige Einrichtung ist die Installationsanleitung maßgeblich. Datenbank-Reset-Skripte sind ausschließlich für Test- und Entwicklungsdaten bestimmt.

## Administrationshandbuch

**Geltungsbereich:** Branch `feintuning`, PHP/MySQL-Variante für Manitu Shared Hosting  
**Zielgruppe:** Personen, die Installation, Datenbank, Webspace und technische Wartung verantworten

Dieses Handbuch beschreibt die technische Administration der Anwendung. Die fachliche Bedienung durch Teamleitungen ist in [teamleitung.md](teamleitung.md) beschrieben.

### 1. Rollenverständnis

Die Anwendung kennt derzeit teambezogene Rollen:

- `employee`: Mitarbeiterfunktionen;
- `team_lead`: zusätzliche Planungs- und Verwaltungsfunktionen.

Ein Benutzer kann beide Rollen besitzen. Mehrere Teamleitungen pro Team sind möglich. Es gibt derzeit keine separate globale Superadmin-Rolle innerhalb der Anwendung.

Die technische Administration des Webspace und der Datenbank ist davon getrennt. Wer Zugriff auf Manitu-Kundenkonto, PHP-Dateien oder MySQL hat, besitzt weitreichende technische Macht und muss entsprechend geschützt werden.

### 2. Technische Voraussetzungen

- PHP 8.2 oder neuer (tatsächliche Kompatibilität beim Hoster prüfen);
- PDO und PDO-MySQL;
- MySQL 8.0 oder kompatibles MariaDB;
- Argon2id-Unterstützung in der PHP-FPM-Umgebung;
- HTTPS für die gesamte Domain;
- Webroot möglichst ausschließlich auf `public/`;
- SFTP/FTP und phpMyAdmin für die in dieser Anleitung beschriebenen manuellen Schritte.

Node.js ist auf dem Webserver nicht erforderlich. Das Frontend besteht aus nativen JavaScript-Modulen.

### 3. Verzeichnis- und Webroot-Konzept

Das Repository enthält unter anderem:

- `public/`: öffentlich erreichbare PHP-Einstiegsseiten, API und statische Assets;
- `src/`: PHP-Anwendungslogik;
- `database/`: Schema, Migrationen und bewusst destruktive Wartungsskripte;
- `docs/`: Dokumentation;
- `config.local.php`: lokale Geheimnisse, nur im Projektverzeichnis oberhalb von `public/`.

Der DocumentRoot der Domain soll auf `planung/public` zeigen. Dadurch sind Konfiguration, Quellcode, SQL-Dateien und Dokumentation nicht direkt per HTTP erreichbar.

Die Datei `config.local.php` darf weder in `public/` liegen noch in Git eingecheckt werden. Die Datei enthält mindestens Datenbankzugangsdaten und während der Ersteinrichtung zusätzlich den Installationsschlüssel.

### 4. Erstinstallation

Die vollständige Upload-Anleitung mit Bildschirmablauf befindet sich in [Abschnitt „Installation und Aktualisierung auf Manitu Shared Hosting“](#installation-und-aktualisierung-auf-manitu-shared-hosting). Kurzfassung:

1. Den freigegebenen Entwicklungsstand des Branches `feintuning` als ZIP beziehen und Verzeichnisstruktur erhalten.
2. Dateien per SFTP/FTP hochladen.
3. DocumentRoot auf `public/` setzen.
4. Eigene MySQL-Datenbank und Datenbankbenutzer anlegen.
5. `database/mysql-mariadb/schema.sql` einmalig in phpMyAdmin importieren.
6. `config.local.php` aus der Vorlage erstellen und Zugangsdaten eintragen.
7. Einen zufälligen `installer_key` mit mindestens 64 Zeichen eintragen.
8. `/setup.php` ausschließlich über HTTPS aufrufen und erstes Teamleiterkonto anlegen.
9. Nach erfolgreicher Einrichtung den Eintrag `installer_key` aus `config.local.php` entfernen.
10. Mit dem eingerichteten Teamleiterkonto anmelden und Installation prüfen.

Die Installationsseite ist für die einmalige Ersteinrichtung gedacht. Sie verweigert eine weitere Einrichtung, sobald bereits ein Team oder Benutzerkonto vorhanden ist.

### 5. Updates und Datenbankmigrationen

Vor jedem Update:

1. Branch und Commit kontrollieren, der ausgerollt werden soll.
2. Aktuellen Stand von Dateien und Datenbank sichern.
3. Release-/Änderungshinweise und betroffene Migrationen lesen.
4. PHP-/JS-Dateien aktualisieren, ohne `config.local.php` zu überschreiben.
5. Nur die für die vorhandene Datenbank noch nicht ausgeführten Migrationen in der angegebenen Reihenfolge ausführen.
6. Anmeldung, Mitarbeiteransicht, Teamleitungsansicht und die geänderte Funktion testen.

Migrationen sind nicht beliebig wiederholbar. Nicht nochmals `database/mysql-mariadb/schema.sql` über eine bestehende Datenbank importieren.

#### Datenbankupdates im aktuellen Arbeitsmodell

Für eine neue, leere Datenbank wird ausschließlich das vollständige `database/mysql-mariadb/schema.sql` importiert.

Für die bestehende Testdatenbank im Mehrteam-/Poolmodell werden – jeweils nach einer Sicherung und nur einmal – diese Dateien in der Reihenfolge ausgeführt:

| Datei | Zweck |
|---|---|
| `database/update-pool-model.sql` | Ergänzt Team-Dienstplanmodell und offene Pooldienste |
| `database/update-contract-hours.sql` | Legt die zentrale Historie der Vertragssollstunden an |
| `database/update-team-model-selection.sql` | Ermöglicht den zunächst offenen Modellstatus; die Teamleitung wählt Rotation oder Pool |

Die Dateien werden bei einer bestehenden Datenbank in dieser Reihenfolge jeweils einmal ausgeführt. Die letzte Migration lässt vorhandene Teams unverändert und setzt nur den Standard für künftig neu angelegte Teams auf `pending`. Neue Teams werden erst nach der Modellwahl durch ihre Teamleitung für die Dienstplanung freigeschaltet. Ein Wechsel ist serverseitig gesperrt, sobald mindestens ein Dienst im Team gespeichert wurde.

Für eine neue, leere Datenbank ist keine zusätzliche Migration erforderlich; alle Änderungen sind bereits in `schema.sql` enthalten.

Die früheren Einzelmigrationen 001 bis 006 sind im aktuellen Arbeitsmodell nicht mehr enthalten. `schema.sql` darf nicht über eine bestehende Datenbank importiert werden.
### 6. Konfiguration und Geheimnisse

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

### 7. Benutzer- und Teamverwaltung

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

### 8. Datenbank und Wartung

Die Datenbank enthält Konten, Rollen, Mitgliedschaften, Dienste, Frei-Anträge, Tauschangebote, Monatsstatus und Audit-Ereignisse.

Wartungsarbeiten nur mit einer aktuellen Sicherung durchführen. Insbesondere direkte SQL-Löschungen wirken unmittelbar und können nicht über die Oberfläche rückgängig gemacht werden.

#### Vorhandene Reset-Skripte

- `database/reset-testdaten.sql`: löscht alle Dienstzeilen und Audit-Ereignisse. Konten, Teams und Mitgliedschaften bleiben bestehen.
- `database/reset-rotation-2027.sql`: löscht sämtliche Dienste im Kalenderjahr 2027 teamübergreifend. Konten, Mitgliedschaften, Farben und Audit-Ereignisse bleiben bestehen.

Diese Skripte sind destruktiv und nicht Teil des normalen Betriebs. Nicht ausführen, wenn die zu löschenden Daten nicht ausdrücklich als Testdaten freigegeben und gesichert sind.

### 9. Sicherung und Wiederherstellung

Vor produktivem Betrieb muss ein dokumentierter Sicherungsprozess eingerichtet werden. Mindestens erforderlich:

- regelmäßige Datenbanksicherung;
- getrennte, zugriffsgeschützte Ablage der Sicherungen;
- Schutz der Sicherungen mit Verschlüsselung;
- Sicherung der Anwendungsversion und der Konfiguration (ohne Geheimnisse in ungeschützten Ablagen);
- definierte Aufbewahrungsfristen;
- regelmäßiger Wiederherstellungstest.

Ein Backup ist erst dann verlässlich, wenn eine Wiederherstellung erfolgreich getestet wurde. Die Anwendung enthält derzeit keinen vollständig automatisierten Backup-/Restore-Workflow.

### 10. Protokollierung

Die Anwendung schreibt Audit-Ereignisse für wesentliche Aktionen, darunter Dienständerungen, Mitarbeiterverwaltung, Frei-Anträge, Entscheidungen, Rotationsgenerierung und Tauschumsetzung.

Audit-Einträge enthalten Identitäts-Schnappschüsse, damit sie nach dem Löschen eines Benutzerkontos weiterhin einer Person zugeordnet werden können.

**Einschränkung:** Die Audit-Tabelle ist derzeit nicht manipulationsgeschützt und wird nicht automatisch in ein unabhängiges externes System gespiegelt. Ein Datenbankadministrator mit ausreichenden Rechten kann Einträge verändern oder löschen. Das Protokoll ist daher aktuell ein Anwendungshistorien- und Nachvollziehbarkeitsmechanismus, kein revisionssicherer Nachweis.

### 11. Sicherheitsstatus und Produktivfreigabe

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

### 12. Update-Checkliste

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


### Plattform- und Hostingentscheidung

Die Browseranwendung bleibt der vollständige, installationsfreie Zugang. Native Apps für Android und iOS sind als spätere Clients vorgesehen und greifen auf dieselbe PHP-API und dieselbe MySQL-Datenbank zu. Für Windows wird keine EXE und keine installierbare Desktop-Anwendung entwickelt; Windows-Nutzer verwenden den Browser. Fachlogik und Berechtigungen werden ausschließlich zentral im PHP-Backend durchgesetzt.

Manitu wird als vertrauenswürdiger, vertraglich gebundener Hosting-Anbieter betrachtet. Vor Produktivbetrieb sind AVV nach Art. 28 DSGVO, TOM, Hostingbedingungen sowie Speicher- und Backup-Regelungen zu prüfen. Eine Ende-zu-Ende-Verschlüsselung mit dem Ziel, den Hoster technisch vom Klartext auszuschließen, ist kein Projektziel. Das entbindet nicht von HTTPS, sicherer Speicherung, restriktiven Berechtigungen, Protokollierung und unabhängiger Sicherheitsprüfung.

---

## Installation und Aktualisierung auf Manitu Shared Hosting

**Ziel:** Den Entwicklungsstand im Branch `feintuning` auf einem Manitu-Webhosting-Paket betreiben, ohne Node.js auf dem Server.  
**Stand:** 08.12.2026  
**Wichtig:** Die Anwendung ist weiterhin ein Entwicklungsprototyp und nicht für echte Mitarbeiter- oder Dienstplandaten freigegeben.

### 1. Voraussetzungen

- Webhosting-Paket mit PHP und MySQL/MariaDB;
- eigene Datenbank und eigener Datenbankbenutzer;
- HTTPS für die Subdomain;
- SFTP/FTP-Zugang zum Webspace;
- PHP mit PDO-MySQL und Argon2id.

SSH ist für die hier beschriebene Ersteinrichtung nicht erforderlich. Der erste Teamleiter wird über die geschützte PHP-Installationsseite angelegt.

### 2. Branch herunterladen

Für diese Variante den Branch `feintuning` verwenden:

https://github.com/tomgermany/planung/archive/refs/heads/sicherheit.zip

ZIP lokal entpacken und den Inhalt per SFTP/FTP auf den Webspace übertragen. Die Verzeichnisstruktur muss erhalten bleiben.

### 3. Webroot festlegen

**Empfohlen:** Im manitu-Kundenmenü den DocumentRoot/VHost auf das Verzeichnis `planung/public` setzen.

Beispielhafte Struktur:

```text
planung/
├── config.local.php          # Datenbankzugang und Installationsschlüssel, nicht öffentlich
├── config.local.example.php  # Vorlage ohne echte Zugangsdaten
├── src/
├── database/
├── bin/
├── docs/
└── public/                    # DocumentRoot der Domain
    ├── index.php
    ├── verwaltung.php
    ├── setup.php
    ├── api/
    └── assets/
```

Damit liegen Datenbankkonfiguration, Quellcode, SQL-Schema und interne Skripte außerhalb des öffentlich erreichbaren Verzeichnisses.

Falls das Paket keinen frei konfigurierbaren DocumentRoot erlaubt, kann die Repository-Wurzel nur als Ausweichlösung verwendet werden: Die mitgelieferte Apache-Konfiguration sperrt interne Verzeichnisse und die lokale Konfigurationsdatei. Diese Variante muss nach dem Upload ausdrücklich geprüft werden. Ein frei erreichbares Projektverzeichnis ohne funktionierende Apache-Regeln ist nicht akzeptabel.

### 4. Datenbank anlegen und Schema importieren

1. Im manitu-Kundenmenü eine eigene MySQL-Datenbank und einen eigenen Datenbankbenutzer anlegen.
2. Hostname, Datenbankname, Benutzername und Passwort notieren.
3. Das vollständige Schema aus `database/mysql-mariadb/schema.sql` über phpMyAdmin in diese Datenbank importieren.
4. Keine Zugangsdaten in die SQL-Datei oder ins Git-Repository eintragen.

**Bei einer bereits eingerichteten Datenbank im aktuellen Arbeitsmodell:** Nach vollständiger Datenbanksicherung sind – jeweils genau einmal und nur wenn noch nicht angewendet – folgende datenerhaltende Updates in dieser Reihenfolge auszuführen:

1. `database/update-pool-model.sql` – ergänzt Team-Dienstplanmodell und offene Pooldienste.
2. `database/update-contract-hours.sql` – legt die zentrale Historie der vertraglichen Sollstunden an.
3. `database/update-team-model-selection.sql` – ermöglicht neu angelegten Teams, ihr Dienstplanmodell selbst festzulegen.
4. `database/update-team-absences.sql` – legt die Tabelle für mehrtägige Abwesenheiten an.
5. `database/add-login-rate-limits.sql` – ergänzt die Tabelle für Login-Rate-Limiting.

Die Updates erhalten bestehende Dienste und bestehende Teammodelle. Bei einer vollständig neuen, leeren Datenbank wird ausschließlich das aktuelle `database/mysql-mariadb/schema.sql` importiert; zusätzliche Update-Skripte sind dann nicht erforderlich. Die früheren Einzelmigrationen 001 bis 006 sind im aktuellen Arbeitsmodell nicht mehr enthalten. Niemals das vollständige Schema über eine bestehende Datenbank importieren und keine Updates blind wiederholen.

Manitu stellt phpMyAdmin unter https://phpmyadmin.manitu.de/ bereit.

### 5. Lokale Datenbankkonfiguration einrichten

Im Projektverzeichnis neben `src/` und `public/` die Datei `config.local.php` anlegen. Dazu `config.local.example.php` kopieren und die vier Datenbankwerte ersetzen.

```php
<?php
declare(strict_types=1);

return [
    'database' => [
        'host' => 'HOST_AUS_DEM_MANITU_KUNDENMENUE',
        'name' => 'DATENBANKNAME',
        'user' => 'DATENBANKBENUTZER',
        'password' => 'EIGENES_DATENBANKPASSWORT',
    ],
    'installer_key' => 'ZUFALLSWERT_MIT_MINDESTENS_64_ZEICHEN',
];
```

Erzeuge den Installationsschlüssel mit einem Passwortmanager als zufälligen Wert mit mindestens 64 Zeichen. Verwende dafür kein selbst gewähltes Passwort. Der Schlüssel darf nicht in GitHub oder in Chatnachrichten kopiert werden.

Die Datei muss außerhalb von `public/` liegen und darf nicht in Git hochgeladen werden. Wenn SSH verfügbar ist, Dateirechte auf den Eigentümer beschränken (zum Beispiel `chmod 600 config.local.php`).

Alternativ unterstützt die Anwendung die Umgebungsvariablen `APP_DB_HOST`, `APP_DB_NAME`, `APP_DB_USER` und `APP_DB_PASSWORD` (optional `APP_DB_PORT`). Umgebungsvariablen haben Vorrang vor den Werten der lokalen Datei.

### 6. Erstes Teamleiterkonto über den Browser anlegen

1. Rufe `https://DEINE-DOMAIN/setup.php` auf.
2. Die Seite prüft die Datenbankverbindung und die Argon2id-Unterstützung der tatsächlich verwendeten PHP-FPM-Umgebung.
3. Trage den Installationsschlüssel aus `config.local.php` ein.
4. Trage Anzeigename, E-Mail-Adresse und Teamnamen ein.
5. Lege ein persönliches Passwort mit mindestens 14 Zeichen fest und bestätige es.
6. Starte die Einrichtung. Team, Benutzer, Mitgliedschaft und die Rollen `employee` und `team_lead` werden in einer Datenbanktransaktion angelegt.
7. Nach Erfolg entferne den Eintrag `installer_key` vollständig aus `config.local.php` und speichere die Datei.

Die Installationsseite akzeptiert ausschließlich HTTPS, prüft ein sitzungsgebundenes CSRF-Token und vergleicht den Installationsschlüssel mit konstanter Laufzeit. Ein MySQL-Advisory-Lock verhindert parallele Erstinstallationen. Wenn bereits ein Benutzerkonto oder ein Team vorhanden ist, wird der Vorgang verweigert. Es gibt keinen unsicheren Passwort-Hash-Fallback.

Das CLI-Skript `bin/create-first-team.php` bleibt als Alternative für Server mit SSH-/CLI-Zugang erhalten; es ist für die Browserinstallation nicht erforderlich.

### 7. Erster Aufruf und Funktionstest

1. Domain per HTTPS öffnen.
2. Mit dem soeben angelegten Teamleiterkonto anmelden.
3. Verwaltungsseite öffnen und ein Testkonto anlegen.
4. Mit dem Testkonto anmelden und den erzwungenen Passwortwechsel prüfen.
5. Einen Testdienst eintragen und kontrollieren, ob er nach erneutem Laden erscheint.
6. Frei-Antrag und Diensttausch mit zwei Testkonten durchspielen.
7. Druckfunktion und iCal-Export mit einem Testmonat prüfen.

Nur synthetische Testdaten verwenden.

### 8. Aktuelle Funktionen und Datenhaltung

- Dienstzeiten werden zentral in MySQL gespeichert und sind auf angemeldeten Geräten teamweit verfügbar.
- Monatsstatus wird je Team und Monat in MySQL gespeichert.
- Frei-Anträge und Tauschangebote werden zentral gespeichert und protokolliert.
- Teamkonten, Rollen, Aktivierungsstatus und Kalenderfarben liegen in MySQL.
- Teamleitungen können Teams anlegen; die Teamleitung des neuen Teams wählt zwischen Rotations- und Poolmodell. Nach dem ersten gespeicherten Dienst ist der Modellwechsel gesperrt.
- Im Rotationsmodell kann die festgelegte Sechs-Wochen-Rotation 2027 erzeugt werden.
- Im Poolmodell kann ein vollständiger Jahresplan mit offenen Früh-, Spät- und Nachtdiensten erzeugt werden. Mitarbeiter können offene Dienste selbst übernehmen; die Teamleitung kann Dienste zuweisen und Zuordnungen wieder aufheben.
- Teamleitungen können Mitglieder aus dem ausgewählten Team entfernen. Weitere Teammitgliedschaften desselben Benutzerkontos bleiben bestehen.
- Vertragliche Sollstunden werden zentral in MySQL geführt; Wochenstunden oder feste Monatssollwerte können mit Gültig-ab-Monat gepflegt werden.
- Kalender können gedruckt und als iCalendar-Datei exportiert werden.

**Weiterhin browserlokal:** Dienstart-Vorlagen und individuelle Vorlageneinstellungen werden im Browser gespeichert und nicht automatisch zwischen Geräten synchronisiert.

### 9. Frei-Anträge

Mitarbeiter können im eigenen Dienstplan bei einem eigenen Dienst über **Antrag Frei** einen Antrag stellen. Der Antrag wird zentral gespeichert und erscheint bei der Teamleitung in einer Liste über alle Monate. Ein offener Antrag verändert den Dienstplan noch nicht.

Die Teamleitung kann genehmigen oder ablehnen:
- Bei Genehmigung wird der Dienst entfernt und der betroffene Monat auf **Bearbeitung** gesetzt.
- Bei Ablehnung bleibt der Dienst bestehen. Der Mitarbeiter sieht die Ablehnung in Kalender und Historie einschließlich Entscheidungszeitpunkt.
- Ein abgelehnter Antrag kann erneut gestellt werden; frühere Ablehnungen bleiben sichtbar.

Bei bestehenden Datenbanken ist Migration 004 Voraussetzung.

### 10. Diensttausch

Mitarbeiter A kann einen eigenen Dienst gegen einen konkreten Dienst von Mitarbeiter B anbieten. B nimmt an oder lehnt ab. Bei Ablehnung bleibt der Vorgang in der Historie sichtbar. Bei Annahme erscheint der Tausch für die Teamleitung zur administrativen Umsetzung.

Die Teamleitung genehmigt den Tausch nicht, sondern übernimmt ihn nach beidseitiger Zustimmung mit einem Klick in den Dienstplan. Vor der Umsetzung prüft das Backend die betroffenen Dienste und zeitliche Überschneidungen erneut. Die betroffenen Monatsstatus werden auf **Bearbeitung** gesetzt und die Umsetzung wird protokolliert.

Hinweise werden bei geöffneter Anwendung etwa alle 30 Sekunden aktualisiert. E-Mail- oder Push-Benachrichtigungen sind nicht enthalten. Bei bestehenden Datenbanken ist Migration 006 Voraussetzung.

### 11. Updates

Bei einem Update:
1. Branch und Commit kontrollieren.
2. Datenbank sichern.
3. Änderungen und Migrationshinweise lesen.
4. Nur die erforderlichen neuen Migrationen ausführen.
5. Geänderte Dateien hochladen; `config.local.php` nicht überschreiben.
6. Bei Änderungen an JavaScript/CSS die aktuellen Cache-Versionen aus den PHP-Einstiegsseiten mit hochladen.
7. Anmeldung, Mitarbeiteransicht, Teamleitungsansicht und die geänderte Funktion testen.

Eine Liste der aktuellen Migrationsdateien und Wartungshinweise steht in [Abschnitt „Administrationshandbuch“](#administrationshandbuch).

### 12. Grenzen und Sicherheitsstatus

Das Working Model ist nicht produktionsreif. Im Branch `feintuning` sind Login-Rate-Limiting, teambezogene Berechtigungsprüfungen sowie automatisierte MySQL-, HTTP- und Parallelzugriffstests umgesetzt. Diese gezielten Tests sind keine vollständige Sicherheitsabnahme; ein unabhängiger Sicherheitsreview und weitere Freigabepunkte bleiben erforderlich.

Weitere offene Punkte sind:
- sicherer Passwort-Reset- und Sitzungswiderrufsprozess;
- unabhängige bzw. manipulationserschwerte Audit-Protokolle und vorgesehene Benachrichtigungen;
- automatisierte Backups und erfolgreich getestete Wiederherstellung;
- Prüfung der AVV, TOM und Hostingbedingungen;
- vollständige arbeitszeitrechtliche Prüfungen und unabhängiger Sicherheitsreview.

Eine Ende-zu-Ende-Verschlüsselung gegen den Hosting-Anbieter ist kein Projektziel. Manitu wird als vertrauenswürdiger, vertraglich gebundener Hosting-Anbieter betrachtet. Die serverseitige Verarbeitung fachlicher Daten ist Teil der Architektur. HTTPS, sicherer Speicherschutz, restriktive Berechtigungen, Protokollierung und Datenschutzmaßnahmen bleiben erforderlich.

Vor Produktivbetrieb sind AVV nach Art. 28 DSGVO, TOM, Hostingbedingungen sowie Speicher- und Backup-Regelungen zu prüfen. Bis zur formellen Produktivfreigabe keine echten Beschäftigten-, Abwesenheits- oder Dienstplandaten eintragen.

---

## Datenbank, Schema und Reset-Skripte

### Neue Datenbank einrichten

Für eine neue, leere Datenbank ist ausschließlich `schema.sql` vorgesehen.

1. In phpMyAdmin die neu angelegte, leere Datenbank auswählen.
2. Die Datei `schema.sql` über **Importieren** ausführen.
3. Anschließend die Anwendung wie in der Installationsdokumentation beschrieben einrichten.

`schema.sql` enthält den vollständigen aktuellen Tabellenstand. Es werden keine Migrationsdateien benötigt. Das Skript ist nicht dafür gedacht, eine bereits befüllte oder ältere Datenbank zu aktualisieren.

### Testdaten zurücksetzen

Die folgenden Dateien sind ausschließlich für die Entwicklung und das Working-Modell vorgesehen:

- **reset-testdaten.sql:** Löscht sämtliche Dienste und Audit-Ereignisse aller Teams. Benutzerkonten, Teams, Teammitgliedschaften, Rollen und Kalenderfarben bleiben erhalten.
- **reset-rotation-2027.sql:** Löscht sämtliche Dienste des Kalenderjahres 2027 aus allen Teams. Andere Daten bleiben erhalten.
- **preview-reset-rotation.sql:** Rein lesende Vorschau der Rotationsteams und der betroffenen Datensatzanzahlen.
- **reset-rotation-all.sql:** Vollständiger Reset aller Dienstplandaten ausschließlich für Teams mit `schedule_model = 'rotation'`. Entfernt Dienste, Frei-Anträge, Tauschangebote, Monatsstatus und zugehörige Dienstplan-Audit-Ereignisse aus `audit_events`. Benutzer, Teams, Rollen, Mitgliedschaften, Kalenderfarben, Sollstunden, Abwesenheiten, Teameinstellungen und sämtliche Pool-Team-Daten bleiben erhalten.

#### Vollständiger Reset des Rotationsdienstplans

1. In phpMyAdmin die Datenbank des Working-Modells auswählen.
2. Zuerst den Inhalt von `preview-reset-rotation.sql` im SQL-Reiter ausführen. Dieses Skript löscht nichts.
3. Die angezeigten Team-IDs und Datensatzanzahlen prüfen.
4. Nur wenn die Vorschau stimmt, den Inhalt von `reset-rotation-all.sql` im SQL-Reiter ausführen.
5. In der abschließenden Ergebnistabelle müssen alle fünf Restzähler je Rotationsteam den Wert 0 anzeigen.

Das Löschskript entfernt alle Zeiträume, nicht nur das Kalenderjahr 2027. Poolteams werden anhand von `teams.schedule_model` ausdrücklich ausgeschlossen. Abwesenheits- und sonstige Audit-Einträge bleiben erhalten.

**Achtung:** Diese Skripte sind destruktive Testwerkzeuge und nicht für produktive Datenbanken bestimmt. Vor der Ausführung immer die ausgewählte Datenbank und die angezeigten Team-IDs prüfen.

### Mehrtägige Abwesenheiten

Die Tabelle `team_absences` ist Bestandteil des vollständigen `schema.sql`. Bei einer neu angelegten Testdatenbank genügt der Import des vollständigen Schemas. Für eine bereits bestehende Datenbank muss `update-team-absences.sql` einmalig importiert werden. Das Skript nicht erneut ausführen, wenn die Tabelle bereits existiert. Das vollständige Schema darf nicht über eine bestehende Datenbank importiert werden.


### Jahresplanung für Rotationsteams

Das vollständige `schema.sql` enthält zusätzlich:

- `rotation_slots`: die sechs konfigurierbaren Rotationsplätze je Rotationsteam.
- `team_absences.absence_category`: Urlaub, Fortbildung, Elternzeit oder Sonstiges.
- `team_absences.absence_status`: fest oder vorläufig.
- `year_plan_runs`: Protokoll der ausdrücklich übernommenen Jahrespläne.

#### Bestehende Datenbank aktualisieren

Bei einer bereits eingerichteten Datenbank **nicht** erneut `schema.sql` importieren. Stattdessen:

1. Vorher in phpMyAdmin ein Datenbank-Backup erstellen.
2. Falls die ältere Datenbank die Tabelle `team_absences` noch nicht enthält, zuerst `update-team-absences.sql` einmalig ausführen.
3. Danach `upgrade-jahresplanung.sql` einmalig im SQL-Reiter der bestehenden Working-Datenbank ausführen.
4. Anschließend die Jahresplanung öffnen und die sechs Rotationsplätze dem Rotationsteam zuordnen.

Vorhandene Abwesenheiten bleiben erhalten. Sie erhalten beim Upgrade automatisch die Vorgaben `Sonstiges` und `Fest`. Poolteams werden von der Jahresplanung nicht verändert.

#### Ablauf der Jahresplanung

1. Die Teamleitung öffnet `/jahresplanung.php`.
2. Für das ausgewählte Rotationsteam werden sechs aktive Mitarbeiter den sechs Rotationsplätzen zugeordnet.
3. Die Vorschau berechnet sechs mögliche Startphasen der Sechs-Wochen-Matrix und wählt die nach proportionaler Belastung, Abwesenheiten, Ruhezeiten, Wochenendverteilung, Dienstarten und Stundenkonto günstigste Variante.
4. Die Vorschau speichert keine Dienste. Feste Abwesenheiten werden ausgeschlossen; vorläufige Abwesenheiten können wahlweise als Ausschluss behandelt werden oder als Warnung in die Vorschau eingehen.
5. Die Übernahme ist nur bei vollständiger Besetzung, vorhandenen Wochenstunden ab Januar für alle sechs Mitarbeiter und unveränderter Vorschau möglich. Bereits vorhandene Dienste im Zieljahr werden niemals überschrieben.
6. Die Seite kann außerdem bestehende Jahresdienste auf Abwesenheits- und Ruhezeitkonflikte prüfen und konfliktfreie Ersatzpersonen vorschlagen. Ersatzzuweisungen werden nicht automatisch vorgenommen.

**Schichtblöcke im aktuellen Rotationsmodell:** FD, SD und ND laufen jeweils Montag bis Donnerstag (vier aufeinanderfolgende Dienste). FD-WE, SD-WE und ND-WE laufen jeweils Freitag bis Sonntag (drei aufeinanderfolgende Dienste). Der ND-WE umfasst die Nächte Freitag auf Samstag, Samstag auf Sonntag und Sonntag auf Montag; die letzte Nacht endet Montag um 06:00 Uhr. Wochenendblöcke werden nicht geteilt. Nach einem abgeschlossenen Nachtdienstblock sind mindestens zwei vollständige Kalendertage ohne Dienst vorgesehen. Die Nachtanrechnung gemäß Team-Einstellung beeinflusst nur das Planungs-Stundenkonto; für Belastung, Abdeckung und Ruhezeiten zählt der Nachtdienst als voller Dienst mit seiner tatsächlichen Zeitspanne.

**Hinweis zur Stundenbewertung:** Die Jahres-Sollzeit wird aus den hinterlegten Wochenstunden und deren Gültigkeitsmonaten abgeleitet. Eine abschließende rechtliche Bewertung der Sollstunden-Gutschrift bei Urlaub, Fortbildung und Elternzeit ist damit noch nicht festgelegt und muss vor dem produktiven Einsatz gesondert abgestimmt werden.
