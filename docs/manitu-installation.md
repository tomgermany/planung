# Installation bei manitu (Shared Hosting)

**Ziel:** Das Working Model auf einem manitu-Webhosting-Paket betreiben, ohne Node.js auf dem Server.

**Status:** Installationsanleitung für den Entwicklungsstand. Die Anwendung ist weiterhin nicht für echte Mitarbeiter- oder Dienstplandaten freigegeben.

## 1. Voraussetzungen

- Webhosting-Paket mit PHP und MySQL/MariaDB;
- Datenbank und Datenbankbenutzer aus dem manitu-Kundenmenü;
- HTTPS für die Domain;
- SFTP/FTP-Zugang zum Webspace;
- SSH-/CLI-Zugang für das einmalige Anlegen des ersten Teamleiterkontos.

Die manitu-PHP-Informationsseite weist PHP 8.3, 8.4 und 8.5 sowie PDO mit dem Treiber mysql aus. Welche PHP-Version im eigenen Paket verfügbar ist, muss im Kundenmenü geprüft werden. PHP 8.4 ist eine geeignete Wahl, sofern das Paket sie anbietet.

## 2. Branch herunterladen

Für diese Variante den Branch working-model-manitu verwenden:

https://github.com/tomgermany/planung/archive/refs/heads/working-model-manitu.zip

ZIP lokal entpacken und den Inhalt per SFTP/FTP auf den Webspace übertragen. Die Verzeichnisstruktur muss erhalten bleiben.

## 3. Webroot festlegen

**Empfohlen:** Im manitu-Kundenmenü den DocumentRoot/VHost auf das Verzeichnis planung/public setzen.

Beispielhafte Struktur; der tatsächliche Pfad hängt von der Domain-Konfiguration ab:

~~~text
planung/
├── config.local.php          # Zugangsdaten, nicht öffentlich
├── config.local.example.php  # Vorlage ohne echte Zugangsdaten
├── src/
├── database/
├── bin/
├── docs/
└── public/                    # DocumentRoot der Domain
    ├── index.php
    ├── api/
    └── assets/
~~~

Damit liegen Datenbankkonfiguration, Quellcode, SQL-Schema und CLI-Skripte außerhalb des öffentlich erreichbaren Verzeichnisses.

Falls das Paket keinen frei konfigurierbaren DocumentRoot erlaubt, kann die Repository-Wurzel nur als Ausweichlösung verwendet werden: Die mitgelieferte Apache-Konfiguration sperrt interne Verzeichnisse und die lokale Konfigurationsdatei. Diese Variante muss nach dem Upload ausdrücklich geprüft werden. Ein frei erreichbares Projektverzeichnis ohne funktionierende Apache-Regeln ist nicht akzeptabel.

## 4. Datenbank anlegen und Schema importieren

1. Im manitu-Kundenmenü eine MySQL-Datenbank und einen eigenen Datenbankbenutzer anlegen.
2. Hostname, Datenbankname, Benutzername und Passwort aus dem Kundenmenü notieren.
3. Das Schema aus database/schema.sql über phpMyAdmin importieren.
4. Keine Zugangsdaten in die SQL-Datei oder ins Git-Repository eintragen.

Manitu stellt phpMyAdmin unter https://phpmyadmin.manitu.de/ bereit.

## 5. Lokale Datenbankkonfiguration einrichten

Im Projektverzeichnis neben src/ und public/ die Datei config.local.php anlegen. Dazu config.local.example.php kopieren und die vier Datenbankwerte durch die Angaben aus dem Kundenmenü ersetzen.

Beispiel:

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
];
~~~

Die Datei muss außerhalb von public/ liegen und darf nicht in Git hochgeladen werden. Wenn SSH verfügbar ist, die Dateirechte auf den Eigentümer beschränken (zum Beispiel chmod 600 config.local.php). Die PHP-Anwendung läuft bei manitu unter PHP-FPM mit dem jeweiligen Benutzerkontext.

Die Anwendung kann alternativ weiterhin über die Umgebungsvariablen APP_DB_HOST, APP_DB_NAME, APP_DB_USER und APP_DB_PASSWORD konfiguriert werden. Die lokale Datei ist für Shared Hosting vorgesehen, bei dem solche Variablen nicht komfortabel für PHP-FPM gesetzt werden können.

## 6. PHP und Argon2id prüfen

Im Kundenmenü PHP 8.4 auswählen, sofern verfügbar. manitu betreibt PHP als FPM; PHP-Einstellungen gehören deshalb bei Bedarf in eine .user.ini, nicht in die .htaccess. Für die aktuelle Anwendung ist keine zusätzliche PHP-Einstellung in .user.ini erforderlich.

Vor dem Bootstrap muss Argon2id in der verwendeten PHP-CLI-Version verfügbar sein. Per SSH prüfen:

~~~sh
php8.4 -r 'var_dump(defined("PASSWORD_ARGON2ID"), password_algos());'
~~~

Wenn PASSWORD_ARGON2ID nicht verfügbar ist, das Bootstrap nicht ausführen. Es gibt absichtlich keinen unsicheren Passwort-Hash-Fallback.

Die manitu-Dokumentation beschreibt den Aufruf versionsgebundener PHP-CLI-Binaries im Format php[MAJORVERSION].[MINORVERSION], zum Beispiel php8.2. Für PHP 8.4 ist entsprechend php8.4 zu verwenden, sofern diese CLI-Version im Paket verfügbar ist.

## 7. Erstes Teamleiterkonto anlegen

Das Skript bin/create-first-team.php ist ausschließlich für die Kommandozeile bestimmt. Es legt nur dann ein erstes Teamleiterkonto an, wenn die Tabelle users noch leer ist.

Die Zugangsdaten werden als Umgebungsvariablen übergeben. Das Passwort nicht direkt in einen Shell-Befehl schreiben, da dieser in der Shell-Historie landen kann. Stattdessen in einer interaktiven SSH-Sitzung verdeckt einlesen:

~~~sh
read -r -p 'E-Mail: ' APP_BOOTSTRAP_EMAIL
read -r -p 'Anzeigename: ' APP_BOOTSTRAP_NAME
read -r -p 'Teamname: ' APP_BOOTSTRAP_TEAM
read -r -s -p 'Initialpasswort (mindestens 14 Zeichen): ' APP_BOOTSTRAP_PASSWORD
printf '\n'
export APP_BOOTSTRAP_EMAIL APP_BOOTSTRAP_NAME APP_BOOTSTRAP_TEAM APP_BOOTSTRAP_PASSWORD
php8.4 bin/create-first-team.php
unset APP_BOOTSTRAP_EMAIL APP_BOOTSTRAP_NAME APP_BOOTSTRAP_TEAM APP_BOOTSTRAP_PASSWORD
~~~

Wenn die Ausführung erfolgreich war, ist das erste Teamleiterkonto angelegt. Bei fehlendem SSH-/CLI-Zugang darf das Skript nicht als Webdatei hochgeladen oder durch einen öffentlich erreichbaren Installer ersetzt werden. In diesem Fall muss vor der Einrichtung ein sicherer, vom Hoster unterstützter CLI-Weg geklärt werden.

## 8. Erster Aufruf

1. Domain per HTTPS aufrufen.
2. Mit dem soeben angelegten Teamleiterkonto anmelden.
3. Prüfen, ob die Teamverwaltung erreichbar ist.
4. Ein Testkonto anlegen und dessen Passwortänderung prüfen.
5. Die Anwendung zunächst ausschließlich mit Testkonten und synthetischen Dienstplandaten verwenden.

## 9. Wichtige Grenzen dieses Stands

Der Manitu-Upload macht aus dem Working Model keine produktive Dienstplananwendung. Insbesondere fehlen weiterhin:

- serverseitige Speicherung und Synchronisierung der Dienstplandaten;
- vollständige serverseitige Berechtigungsprüfung für alle fachlichen Aktionen;
- Rate-Limiting und ein vollständiger Passwort-Reset-Prozess;
- die vorgesehene clientseitige Verschlüsselung mit tragfähiger Schlüsselverwaltung;
- manipulationsgeschützte und unabhängig gesicherte Audit-Protokolle;
- ein vollständiger Sicherheits- und Wiederherstellungstest.

Bis diese Punkte umgesetzt und geprüft sind, keine echten Beschäftigten-, Abwesenheits- oder Dienstplandaten eintragen.
