# Installation bei manitu (Shared Hosting)

**Ziel:** Das Working Model auf einem manitu-Webhosting-Paket betreiben, ohne Node.js auf dem Server.

**Status:** Installationsanleitung für den Entwicklungsstand. Die Anwendung ist weiterhin nicht für echte Mitarbeiter- oder Dienstplandaten freigegeben.

## 1. Voraussetzungen

- Webhosting-Paket mit PHP und MySQL/MariaDB;
- eigene Datenbank und eigener Datenbankbenutzer;
- HTTPS für die Subdomain;
- SFTP/FTP-Zugang zum Webspace;
- PHP-FPM mit PDO-MySQL und Argon2id.

SSH ist für die hier beschriebene Ersteinrichtung nicht erforderlich. Der erste Teamleiter wird über die geschützte PHP-Installationsseite angelegt.

## 2. Branch herunterladen

Für diese Variante den Branch working-model-manitu verwenden:

https://github.com/tomgermany/planung/archive/refs/heads/working-model-manitu.zip

ZIP lokal entpacken und den Inhalt per SFTP/FTP auf den Webspace übertragen. Die Verzeichnisstruktur muss erhalten bleiben.

## 3. Webroot festlegen

**Empfohlen:** Im manitu-Kundenmenü den DocumentRoot/VHost auf das Verzeichnis planung/public setzen.

Beispielhafte Struktur; der tatsächliche Pfad hängt von der Domain-Konfiguration ab:

~~~text
planung/
├── config.local.php          # Datenbankzugang und Installationsschlüssel, nicht öffentlich
├── config.local.example.php  # Vorlage ohne echte Zugangsdaten
├── src/
├── database/
├── bin/
├── docs/
└── public/                    # DocumentRoot der Domain
    ├── index.php
    ├── setup.php              # geschützte einmalige Ersteinrichtung
    ├── api/
    └── assets/
~~~

Damit liegen Datenbankkonfiguration, Quellcode, SQL-Schema und CLI-Skripte außerhalb des öffentlich erreichbaren Verzeichnisses.

Falls das Paket keinen frei konfigurierbaren DocumentRoot erlaubt, kann die Repository-Wurzel nur als Ausweichlösung verwendet werden: Die mitgelieferte Apache-Konfiguration sperrt interne Verzeichnisse und die lokale Konfigurationsdatei. Diese Variante muss nach dem Upload ausdrücklich geprüft werden. Ein frei erreichbares Projektverzeichnis ohne funktionierende Apache-Regeln ist nicht akzeptabel.

## 4. Datenbank anlegen und Schema importieren

1. Im manitu-Kundenmenü eine eigene MySQL-Datenbank und einen eigenen Datenbankbenutzer anlegen.
2. Hostname, Datenbankname, Benutzername und Passwort aus dem Kundenmenü notieren.
3. Das Schema aus database/schema.sql über phpMyAdmin in diese Datenbank importieren.
4. Keine Zugangsdaten in die SQL-Datei oder ins Git-Repository eintragen.

**Bei einer bereits eingerichteten Datenbank:** Die Migrationen in dieser Reihenfolge jeweils einmalig in phpMyAdmin ausführen:

1. `database/migrations/001_create_shifts.sql` – ergänzt die Tabelle `shifts`.
2. `database/migrations/002_link_shifts_to_users.sql` – ergänzt die Verknüpfung eines Dienstes mit einem echten Benutzerkonto.
3. `database/migrations/003_team_member_management.sql` – ergänzt Aktivierungsstatus, Passwortwechselpflicht, Kalenderfarben und Audit-Schnappschüsse; erhält Audit-Einträge auch nach Kontolöschung.
4. `database/migrations/004_create_free_requests.sql` – ergänzt die zentrale Speicherung offener Frei-Anträge einschließlich Mitarbeiter- und Dienst-Schnappschuss.
5. `database/migrations/005_create_monthly_plan_statuses.sql` – ergänzt den Status je Teammonat (Entwurf, Bearbeitung, Fertig); wird auch benötigt, damit eine genehmigte Frei-Anfrage den betroffenen Monat automatisch auf Bearbeitung setzen kann.
6. `database/migrations/006_create_shift_swap_offers.sql` – ergänzt die zentrale Speicherung von Tauschangeboten und deren Status.

Bei einer vollständig neuen Datenbank sind alle sechs Strukturen bereits in `database/schema.sql` enthalten. Die Migrationen dürfen dann nicht zusätzlich ausgeführt werden. Migration 002 verändert vorhandene Dienste nicht: bisherige Demo-Einträge bleiben zunächst unverknüpft. Neue Dienste werden dagegen einem tatsächlichen Teamkonto zugeordnet. Migration 003 ist Voraussetzung für die neue Mitarbeiterverwaltung und vergibt unterschiedliche Startfarben für bestehende Mitglieder. Migration 004 ist Voraussetzung für die Beantragung von Frei und die teamweite Liste offener Anträge. Migration 005 kann bei bereits vorhandener Tabelle gefahrlos ausgeführt werden, da sie `CREATE TABLE IF NOT EXISTS` verwendet. Migration 006 ist Voraussetzung für den Diensttausch.

Manitu stellt phpMyAdmin unter https://phpmyadmin.manitu.de/ bereit.

## 5. Lokale Datenbankkonfiguration einrichten

Im Projektverzeichnis neben src/ und public/ die Datei config.local.php anlegen. Dazu config.local.example.php kopieren und die vier Datenbankwerte durch die Angaben aus dem Kundenmenü ersetzen.

Ergänze in derselben Datei einen zufälligen Installationsschlüssel:

~~~php
<?php
declare(strict_types=1);

return [
    'database' => [
        'host' => 'HOST_AUS_DEM_MANITU_KUNDENMENUE',
        'name' => 'DATENBANKNAME',
        'user' => 'DATENBANKBENUTZER',
        'password' => 'EIGENES_DATENBANKPASSWORT',
    ],
    'installer_key' => 'HIER_EINEN_ZUFAELLIGEN_SCHLUESSEL_MIT_MINDESTENS_64_ZEICHEN_EINTRAGEN',
];
~~~

Erzeuge den Installationsschlüssel mit einem Passwortmanager als zufälligen Wert mit mindestens 64 Zeichen. Verwende dafür kein selbst gewähltes Passwort. Der Schlüssel ist ein zusätzliches Geheimnis und darf nicht in GitHub oder in dieses Chatfenster kopiert werden.

Die Datei muss außerhalb von public/ liegen und darf nicht in Git hochgeladen werden. Wenn SSH verfügbar ist, die Dateirechte auf den Eigentümer beschränken (zum Beispiel chmod 600 config.local.php). Die PHP-Anwendung läuft bei manitu unter PHP-FPM mit dem jeweiligen Benutzerkontext.

Die Anwendung kann alternativ weiterhin über die Umgebungsvariablen APP_DB_HOST, APP_DB_NAME, APP_DB_USER und APP_DB_PASSWORD konfiguriert werden. Die lokale Datei ist für Shared Hosting vorgesehen, bei dem solche Variablen nicht komfortabel für PHP-FPM gesetzt werden können.

## 6. Erstes Teamleiterkonto über den Browser anlegen

Die Datei public/setup.php ist Bestandteil des Repositorys. Sie ist nur für die einmalige Ersteinrichtung gedacht und setzt voraus, dass die lokale config.local.php außerhalb des Webroots liegt.

1. Rufe https://planung.MeinName.eu/setup.php auf.
2. Die Seite prüft die Datenbankverbindung und die Argon2id-Unterstützung der tatsächlich verwendeten PHP-FPM-Umgebung.
3. Trage den Installationsschlüssel aus config.local.php ein.
4. Trage Namen, E-Mail-Adresse und Teamnamen ein.
5. Lege ein persönliches Passwort mit mindestens 14 Zeichen fest und bestätige es.
6. Starte die Einrichtung. Team, Benutzerkonto, Mitgliedschaft und beide Rollen (employee und team_lead) werden in einer Datenbanktransaktion angelegt.
7. Nach Erfolg entferne die Zeile installer_key vollständig aus config.local.php. Die Datei anschließend speichern.

Die Installationsseite akzeptiert ausschließlich HTTPS, prüft ein sitzungsgebundenes CSRF-Token und vergleicht den Installationsschlüssel mit konstanter Laufzeit. Ein MySQL-Advisory-Lock verhindert parallele Erstinstallationen. Wenn bereits ein Benutzerkonto oder ein Team vorhanden ist, wird der Vorgang verweigert. Es gibt keinen unsicheren Passwort-Hash-Fallback.

Die Installationsseite wird nicht automatisch gelöscht, bleibt aber nach erfolgreicher Einrichtung gesperrt. Durch das Entfernen des Installationsschlüssels aus config.local.php wird eine erneute Freigabe zusätzlich verhindert. Die Datei setup.php kann danach auf dem Webspace verbleiben, da sie ohne gültigen Schlüssel und bei vorhandenem Benutzerkonto keine weitere Einrichtung zulässt.

Das CLI-Skript bin/create-first-team.php bleibt als alternative Möglichkeit für Server mit SSH-/CLI-Zugang erhalten. Es ist nicht erforderlich, wenn die browserbasierte Einrichtung verwendet wird.

## 7. Erster Aufruf

1. Rufe die Domain per HTTPS auf.
2. Melde dich mit der soeben angelegten E-Mail-Adresse und dem persönlichen Passwort an.
3. Prüfe, ob die Teamverwaltung erreichbar ist.
4. Lege bei Bedarf ein Testkonto an und prüfe dessen Passwortänderung.
5. Verwende zunächst ausschließlich Testkonten und synthetische Dienstplandaten.

Die Mitarbeiterverwaltung unterstützt Aktivieren/Deaktivieren, Passwort-Reset mit erzwungener Änderung beim nächsten Login, individuelle Kalenderfarben und endgültiges Löschen. Bereits vorhandene, noch nicht zugeordnete Demo-Dienste werden beim ersten Login der Teamleitung nach der Migration einmalig und möglichst gleichmäßig auf aktive Konten verteilt. Bei einer endgültigen Kontolöschung bleiben Audit-Einträge mit den gespeicherten Personen-Schnappschüssen erhalten.

## 8. Frei-Anträge

Mitarbeiter können im eigenen Dienstplan bei einem eigenen Dienst über „Antrag Frei“ einen Antrag stellen. Der Antrag wird zentral gespeichert und erscheint bei der Teamleitung in einer Liste über alle Monate. Ein offener Antrag verändert den Dienstplan noch nicht. Die Teamleitung kann genehmigen oder ablehnen. Bei Genehmigung wird der Dienst gelöscht und der betroffene Monat auf „Bearbeitung“ gesetzt. Bei Ablehnung bleibt der Dienst bestehen; der Mitarbeiter sieht die Ablehnung im Kalender und in einer eigenen Antragsübersicht einschließlich Entscheidungszeitpunkt. Ein abgelehnter Antrag kann erneut gestellt werden. Frühere Ablehnungen bleiben als Historie erhalten; gleichzeitig kann je Dienst nur ein offener Antrag bestehen.

Bei einer bestehenden Datenbank muss dafür einmalig Migration 004 ausgeführt werden. Für die Entscheidungsanzeige wird der bereits vorhandene Zeitstempel `updated_at` verwendet; eine weitere Datenbankmigration ist nicht erforderlich.

## 9. Diensttausch

Mitarbeiter können einen eigenen Dienst auswählen und ihn einem konkreten Dienst eines Kollegen zum Tausch anbieten. Der Kollege sieht das Angebot in seiner persönlichen Tauschübersicht und kann annehmen oder ablehnen. Bei Ablehnung bleibt der Vorgang in der Historie beider Beteiligten sichtbar. Bei Annahme wird der Tausch der Teamleitung als Hinweis innerhalb der Anwendung angezeigt. Die Hinweise werden bei geöffneter Sitzung etwa alle 30 Sekunden aktualisiert; E-Mail- oder Push-Benachrichtigungen sind in diesem Stand nicht enthalten. Erst wenn die Teamleitung auf „In Dienstplan übernehmen“ klickt, werden beide Dienste in einer Datenbanktransaktion den jeweils anderen Mitarbeitern zugeordnet. Vor Annahme und Umsetzung prüft das Backend erneut, ob beide Dienste unverändert vorhanden sind und ob durch den Tausch zeitliche Überschneidungen entstehen. Die Teamleitung genehmigt den Tausch nicht, sondern dokumentiert nur dessen administrative Umsetzung.

Bei einer bestehenden Datenbank muss dafür einmalig Migration 006 ausgeführt werden. Neue Datenbanken enthalten die Tabelle bereits in `database/schema.sql`.

## 10. Wichtige Grenzen dieses Stands

Der Manitu-Upload macht aus dem Working Model keine produktive Dienstplananwendung. Insbesondere fehlen weiterhin:

- zentrale Speicherung der Dienstart-Vorlagen und monatlichen Sollstunden;
- vollständige serverseitige Berechtigungsprüfung für alle weiteren fachlichen Aktionen;
- Rate-Limiting und ein sicherer, automatisierter Passwort-Reset-Versand;
- die vorgesehene clientseitige Verschlüsselung mit tragfähiger Schlüsselverwaltung (Dienstzeiten werden derzeit serverseitig im Klartext verarbeitet);
- manipulationsgeschützte und unabhängig gesicherte Audit-Protokolle;
- ein vollständiger Sicherheits- und Wiederherstellungstest.

Bis diese Punkte umgesetzt und geprüft sind, keine echten Beschäftigten-, Abwesenheits- oder Dienstplandaten eintragen.