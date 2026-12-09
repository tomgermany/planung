# Technische Architektur – Dienstplanung

**Stand:** 08.12.2026  
**Entwicklungsbranch:** `feintuning`  
**Zielplattform:** Browseranwendung bei Manitu; native Smartphone-Apps für Android und iOS als spätere Clients

## 1. Verbindliche Architekturentscheidung

Die Anwendung besitzt eine gemeinsame serverseitige Geschäftslogik und eine zentrale Datenhaltung.

| Client | Ziel |
|---|---|
| Browser auf Desktop und Laptop | Vollständiger, installationsfreier Zugang; bleibt Hauptzugang |
| Browser auf Windows | Vollständiger Zugang über den Browser |
| Native Android-App | Spätere Smartphone-App mit gleichem Funktionsumfang |
| Native iOS-App | Spätere Smartphone-App mit gleichem Funktionsumfang |
| Windows-Desktop-Programm | Nicht vorgesehen; keine EXE und keine Installation |

Alle Clients greifen auf dieselbe PHP-API und dieselbe MySQL-Datenbank zu. Rollen, Teamzugehörigkeit, Objektberechtigungen und fachliche Regeln werden zentral im Backend durchgesetzt. Es gibt keine getrennte Geschäftslogik pro Client.

## 2. Hosting- und Vertrauensmodell

Manitu wird als vertrauenswürdiger, vertraglich gebundener Hosting-Anbieter betrachtet. Vor Produktivbetrieb sind AVV nach Art. 28 DSGVO, technische und organisatorische Maßnahmen (TOM), Hostingbedingungen, Speicherorte und Backup-Regelungen zu prüfen.

Eine Ende-zu-Ende-Verschlüsselung mit dem Ziel, Manitu technisch vom Klartext auszuschließen, ist nicht vorgesehen. Die serverseitige PHP-Anwendung muss fachliche Daten lesen können, um Dienstplanregeln und Berechtigungen zentral durchzusetzen.

Daraus folgt keine pauschale Datenschutzfreigabe: Transportverschlüsselung, Schutz der gespeicherten Daten, Berechtigungen, Protokollierung, Aufbewahrung und Löschung bleiben verbindliche Anforderungen.

## 3. Technische Schichten

| Ebene | Technologie | Aufgabe |
|---|---|---|
| Browseroberfläche | HTML5, CSS, JavaScript-ES-Module | Kalender, Formulare, Mitarbeiter- und Teamleitungsansichten |
| Smartphone-Clients | Native Android-/iOS-Technologie (später festzulegen) | Mobile Oberfläche und sichere API-Anbindung |
| API | PHP 8.2+, JSON | Anmeldung, Kontoverwaltung, Dienstzeiten, Anträge, Tausche, Monitoring |
| Datenbank | MySQL/MariaDB | Benutzer, Rollen, Mitgliedschaften, Dienste, Anträge, Audit-Ereignisse |
| Kommunikation | HTTPS, REST/JSON | Einheitliche Client-Server-Kommunikation |
| Passwortschutz | PHP `password_hash()` mit Argon2id | Passwort-Hashing |

Auf dem Manitu-Webserver ist kein Node.js erforderlich. Die Browseranwendung wird als JavaScript-Module und PHP-Seiten ausgeliefert.

## 4. Projektstruktur

```text
planung/
├── docs/
├── public/
│   ├── index.php
│   ├── verwaltung.php
│   ├── setup.php
│   ├── api/
│   └── assets/
├── src/
│   ├── Config/
│   ├── Security/
│   └── Services/
├── database/
├── tests/
└── README.md
```

Nur Dateien aus `public/` sollen direkt vom Webserver ausgeliefert werden. Konfiguration, Quellcode, SQL-Dateien und Dokumentation bleiben außerhalb des Webroots.

## 5. Backend und Persistenz

Das Backend verwendet PHP und PDO mit Prepared Statements. Geheimnisse liegen in einer lokalen Konfigurationsdatei außerhalb des Webroots oder in geeigneten Umgebungsvariablen.

Zentrale MySQL-Persistenz:
- Teams, globale Benutzerkonten, teambezogene Mitgliedschaften und Rollen;
- Dienstplaneinträge und Poolstatus;
- Frei-Anträge und Tauschangebote;
- Monatsstatus;
- Vertragliche Sollstunden mit Gültig-ab-Monat-Historie;
- mehrtägige Abwesenheiten;
- Audit-Ereignisse.

Dienstart-Vorlagen und individuelle Vorlageneinstellungen liegen derzeit lokal im Browser und werden nicht automatisch zwischen Geräten synchronisiert.

## 6. Fachliche Funktionen

Die Anwendung enthält unter anderem Monatskalender, Dienste über Mitternacht, Besetzungsprüfung, Monatsstatus Entwurf/Bearbeitung/Fertig, Teamverwaltung, Frei-Anträge, Diensttausch, Rotationsmodell, Poolmodell, Abwesenheiten, Druck/iCal und Jahresmonitoring.

Die feste Rotation 2027 ist in `docs/ROTATIONSPLAN-2027.md` beschrieben. Sie ist keine allgemeine, frei konfigurierbare Rotations-Engine.

## 7. API- und Berechtigungsregeln

- API-Basis: `/api/v1/`
- Datenformat: JSON in UTF-8
- Schreibende Aufrufe benötigen CSRF-Schutz bzw. für native Clients ein gleichwertiges Schutzverfahren.
- Identität, Sitzungsstatus, globale Kontosperre und Teammitgliedschaft werden serverseitig geprüft.
- Teamrollen gelten nur innerhalb des jeweiligen Teams.
- Objekt-IDs werden gegen Team und Eigentümer geprüft.
- Die Oberfläche und die App sind keine Sicherheitsgrenze.

Browser und Smartphone müssen dieselben fachlichen API-Endpunkte und Berechtigungsregeln verwenden. Für native Apps wird vor deren Implementierung das geeignete Authentifizierungs- und Token-Widerrufskonzept festgelegt.

## 8. Frontend- und Clientregeln

- JavaScript wird im Browser als native ES-Module organisiert.
- Fachliche Berechnungen sollen unabhängig von der Darstellung testbar sein.
- Benutzereingaben sind serverseitig zu validieren und korrekt auszugeben.
- Funktionen erhalten aussagekräftige deutsche Kommentare.
- Keine fremden Analyse- oder Werbeskripte ohne gesonderte Prüfung.
- Native Apps speichern Sitzungstokens nur in den geschützten Speichermechanismen des jeweiligen Betriebssystems.
- Abmelden und Geräteverlust müssen einen serverseitigen Sitzungswiderruf ermöglichen.

## 9. Sicherheit und Datenschutz

Vorhanden sind unter anderem Argon2id, serverseitige Sitzungen, CSRF-Schutz, Sicherheitsheader und Login-Rate-Limiting. Der aktuelle Entwicklungsstand enthält außerdem eine Korrektur der teambezogenen Mitgliedsaktivierung.

Offen sind die systematische Prüfung sämtlicher Objektberechtigungen, Integrationstests des Rate-Limiters, sichere Passwortwiederherstellung, unabhängige Audit-Sicherung, Wiederherstellungstests und ein unabhängiger Sicherheitsreview.

Details und Freigabekriterien stehen in [sicherheitsarchitektur.md](sicherheitsarchitektur.md).

## 10. Tests und Qualität

GitHub Actions führt automatisierte Syntax- und Projektprüfungen aus. Diese Prüfungen sind keine vollständige Sicherheits- oder fachliche Abnahme.

Vor Produktivfreigabe sind API- und Negativtests für alle Rollen, Teams und Objektzugriffe, Datenbank-Integrationstests für Login-Rate-Limiting, Tests für parallele Änderungen, Nachtdienste und Monatsgrenzen, Tests für Frei-Anträge und Tauschtransaktionen, Backup-/Restore-Tests und ein unabhängiger Sicherheitsreview erforderlich.

Tests müssen synthetische Daten verwenden.

## 11. Entwicklungsschritte

1. Serverseitige Rollen- und Objektberechtigungen vollständig prüfen und testen.
2. Login-Schutz und Sitzungsverwaltung einschließlich Datenbanktests abschließen.
3. Auditierung, Benachrichtigungen, Backup und Wiederherstellung absichern.
4. AVV/TOM und Datenschutzanforderungen für den Hostingbetrieb prüfen.
5. Browseranwendung als vollständigen, installationsfreien Client absichern und freigeben.
6. API-Authentifizierung und native Android-/iOS-Apps auf derselben Backend-Architektur aufbauen.

Eine Windows-EXE oder installierbare Desktop-Anwendung ist nicht Teil der Planung.
