# Installation bei manitu (Shared Hosting)

**Ziel:** Den Entwicklungsstand im Branch `sicherheit` auf einem manitu-Webhosting-Paket betreiben, ohne Node.js auf dem Server.  
**Stand:** 07.12.2026  
**Wichtig:** Die Anwendung ist weiterhin ein Entwicklungsprototyp und nicht für echte Mitarbeiter- oder Dienstplandaten freigegeben.

## 1. Voraussetzungen

- Webhosting-Paket mit PHP und MySQL/MariaDB;
- eigene Datenbank und eigener Datenbankbenutzer;
- HTTPS für die Subdomain;
- SFTP/FTP-Zugang zum Webspace;
- PHP mit PDO-MySQL und Argon2id.

SSH ist für die hier beschriebene Ersteinrichtung nicht erforderlich. Der erste Teamleiter wird über die geschützte PHP-Installationsseite angelegt.

## 2. Branch herunterladen

Für diese Variante den Branch `sicherheit` verwenden:

https://github.com/tomgermany/planung/archive/refs/heads/sicherheit.zip

ZIP lokal entpacken und den Inhalt per SFTP/FTP auf den Webspace übertragen. Die Verzeichnisstruktur muss erhalten bleiben.

## 3. Webroot festlegen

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

## 4. Datenbank anlegen und Schema importieren

1. Im manitu-Kundenmenü eine eigene MySQL-Datenbank und einen eigenen Datenbankbenutzer anlegen.
2. Hostname, Datenbankname, Benutzername und Passwort notieren.
3. Das vollständige Schema aus `database/schema.sql` über phpMyAdmin in diese Datenbank importieren.
4. Keine Zugangsdaten in die SQL-Datei oder ins Git-Repository eintragen.

**Bei einer bereits eingerichteten Datenbank im aktuellen Arbeitsmodell:** Nach vollständiger Datenbanksicherung sind – jeweils genau einmal und nur wenn noch nicht angewendet – folgende datenerhaltende Updates in dieser Reihenfolge auszuführen:

1. `database/update-pool-model.sql` – ergänzt Team-Dienstplanmodell und offene Pooldienste.
2. `database/update-contract-hours.sql` – legt die zentrale Historie der vertraglichen Sollstunden an.
3. `database/update-team-model-selection.sql` – ermöglicht neu angelegten Teams, ihr Dienstplanmodell selbst festzulegen.
4. `database/update-team-absences.sql` – legt die Tabelle für mehrtägige Abwesenheiten an.

Die Updates erhalten bestehende Dienste und bestehende Teammodelle. Bei einer vollständig neuen, leeren Datenbank wird ausschließlich das aktuelle `database/schema.sql` importiert; zusätzliche Update-Skripte sind dann nicht erforderlich. Die früheren Einzelmigrationen 001 bis 006 sind im aktuellen Arbeitsmodell nicht mehr enthalten. Niemals das vollständige Schema über eine bestehende Datenbank importieren und keine Updates blind wiederholen.

Manitu stellt phpMyAdmin unter https://phpmyadmin.manitu.de/ bereit.

## 5. Lokale Datenbankkonfiguration einrichten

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

## 6. Erstes Teamleiterkonto über den Browser anlegen

1. Rufe `https://DEINE-DOMAIN/setup.php` auf.
2. Die Seite prüft die Datenbankverbindung und die Argon2id-Unterstützung der tatsächlich verwendeten PHP-FPM-Umgebung.
3. Trage den Installationsschlüssel aus `config.local.php` ein.
4. Trage Anzeigename, E-Mail-Adresse und Teamnamen ein.
5. Lege ein persönliches Passwort mit mindestens 14 Zeichen fest und bestätige es.
6. Starte die Einrichtung. Team, Benutzer, Mitgliedschaft und die Rollen `employee` und `team_lead` werden in einer Datenbanktransaktion angelegt.
7. Nach Erfolg entferne den Eintrag `installer_key` vollständig aus `config.local.php` und speichere die Datei.

Die Installationsseite akzeptiert ausschließlich HTTPS, prüft ein sitzungsgebundenes CSRF-Token und vergleicht den Installationsschlüssel mit konstanter Laufzeit. Ein MySQL-Advisory-Lock verhindert parallele Erstinstallationen. Wenn bereits ein Benutzerkonto oder ein Team vorhanden ist, wird der Vorgang verweigert. Es gibt keinen unsicheren Passwort-Hash-Fallback.

Das CLI-Skript `bin/create-first-team.php` bleibt als Alternative für Server mit SSH-/CLI-Zugang erhalten; es ist für die Browserinstallation nicht erforderlich.

## 7. Erster Aufruf und Funktionstest

1. Domain per HTTPS öffnen.
2. Mit dem soeben angelegten Teamleiterkonto anmelden.
3. Verwaltungsseite öffnen und ein Testkonto anlegen.
4. Mit dem Testkonto anmelden und den erzwungenen Passwortwechsel prüfen.
5. Einen Testdienst eintragen und kontrollieren, ob er nach erneutem Laden erscheint.
6. Frei-Antrag und Diensttausch mit zwei Testkonten durchspielen.
7. Druckfunktion und iCal-Export mit einem Testmonat prüfen.

Nur synthetische Testdaten verwenden.

## 8. Aktuelle Funktionen und Datenhaltung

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

## 9. Frei-Anträge

Mitarbeiter können im eigenen Dienstplan bei einem eigenen Dienst über **Antrag Frei** einen Antrag stellen. Der Antrag wird zentral gespeichert und erscheint bei der Teamleitung in einer Liste über alle Monate. Ein offener Antrag verändert den Dienstplan noch nicht.

Die Teamleitung kann genehmigen oder ablehnen:
- Bei Genehmigung wird der Dienst entfernt und der betroffene Monat auf **Bearbeitung** gesetzt.
- Bei Ablehnung bleibt der Dienst bestehen. Der Mitarbeiter sieht die Ablehnung in Kalender und Historie einschließlich Entscheidungszeitpunkt.
- Ein abgelehnter Antrag kann erneut gestellt werden; frühere Ablehnungen bleiben sichtbar.

Bei bestehenden Datenbanken ist Migration 004 Voraussetzung.

## 10. Diensttausch

Mitarbeiter A kann einen eigenen Dienst gegen einen konkreten Dienst von Mitarbeiter B anbieten. B nimmt an oder lehnt ab. Bei Ablehnung bleibt der Vorgang in der Historie sichtbar. Bei Annahme erscheint der Tausch für die Teamleitung zur administrativen Umsetzung.

Die Teamleitung genehmigt den Tausch nicht, sondern übernimmt ihn nach beidseitiger Zustimmung mit einem Klick in den Dienstplan. Vor der Umsetzung prüft das Backend die betroffenen Dienste und zeitliche Überschneidungen erneut. Die betroffenen Monatsstatus werden auf **Bearbeitung** gesetzt und die Umsetzung wird protokolliert.

Hinweise werden bei geöffneter Anwendung etwa alle 30 Sekunden aktualisiert. E-Mail- oder Push-Benachrichtigungen sind nicht enthalten. Bei bestehenden Datenbanken ist Migration 006 Voraussetzung.

## 11. Updates

Bei einem Update:
1. Branch und Commit kontrollieren.
2. Datenbank sichern.
3. Änderungen und Migrationshinweise lesen.
4. Nur die erforderlichen neuen Migrationen ausführen.
5. Geänderte Dateien hochladen; `config.local.php` nicht überschreiben.
6. Bei Änderungen an JavaScript/CSS die aktuellen Cache-Versionen aus den PHP-Einstiegsseiten mit hochladen.
7. Anmeldung, Mitarbeiteransicht, Teamleitungsansicht und die geänderte Funktion testen.

Eine Liste der aktuellen Migrationsdateien und Wartungshinweise steht in [admin.md](admin.md).

## 12. Grenzen und Sicherheitsstatus

Das Working Model ist nicht produktionsreif. Insbesondere fehlen weiterhin:

- Ende-zu-Ende-Verschlüsselung gegen den Hoster (nicht vorgesehen); serverseitige Datenverarbeitung ist Teil des gewählten Vertrauensmodells;
- systematische Prüfung und Negativtests sämtlicher serverseitiger Rollen- und Objektberechtigungen;
- Datenbank-Integrationstests und Sicherheitsabnahme des implementierten Login-Rate-Limitings;
- sicherer automatisierter Passwort-Reset-Versand;
- manipulationsgeschützte und unabhängig gesicherte Audit-Protokolle;
- automatisierte Backups und getestete Wiederherstellung;
- zentrale Speicherung von Dienstart-Vorlagen und monatlicher Sollstunden-Historie;
- vollständige arbeitszeitrechtliche Prüfungen.

HTTPS, Argon2id, CSRF-Schutz und zentrale Speicherung allein stellen keine Produktivfreigabe dar. Bis zur unabhängigen Sicherheitsprüfung keine echten Beschäftigten-, Abwesenheits- oder Dienstplandaten eintragen.


## Plattform- und Hostingentscheidung

Die Browseranwendung bleibt der vollständige, installationsfreie Zugang. Native Apps für Android und iOS sind als spätere Clients vorgesehen und greifen auf dieselbe PHP-API und dieselbe MySQL-Datenbank zu. Für Windows wird keine EXE und keine installierbare Desktop-Anwendung entwickelt; Windows-Nutzer verwenden den Browser. Fachlogik und Berechtigungen werden ausschließlich zentral im PHP-Backend durchgesetzt.

Manitu wird als vertrauenswürdiger, vertraglich gebundener Hosting-Anbieter betrachtet. Vor Produktivbetrieb sind AVV nach Art. 28 DSGVO, TOM, Hostingbedingungen sowie Speicher- und Backup-Regelungen zu prüfen. Eine Ende-zu-Ende-Verschlüsselung mit dem Ziel, den Hoster technisch vom Klartext auszuschließen, ist kein Projektziel. Das entbindet nicht von HTTPS, sicherer Speicherung, restriktiven Berechtigungen, Protokollierung und unabhängiger Sicherheitsprüfung.
