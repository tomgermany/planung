# Technische Architektur – Dienstplanung

**Status:** Beschreibung des aktuellen Entwicklungsstands und der noch offenen Zielarchitektur  
**Stand:** 07.12.2026  
**Zielplattform:** Shared Webhosting mit PHP und MySQL

## 1. Architektur

Die Anwendung ist eine klassische Webanwendung mit Trennung zwischen Browser und Server.

| Ebene | Technologie | Aktuelle Aufgabe |
|---|---|---|
| Oberfläche | HTML5, CSS, JavaScript-ES-Module | Kalender, Formulare, Mitarbeiter- und Teamleitungsansichten |
| API | PHP 8.2+, JSON | Anmeldung, Kontoverwaltung, Dienstzeiten, Anträge, Tausche und Monatsstatus |
| Datenbank | MySQL/MariaDB | Benutzer, Rollen, Mitgliedschaften, Dienste, Anträge, Tausche, Monatsstatus und Audit-Ereignisse |
| Kommunikation | HTTPS, JSON, REST | Browser-Server-Kommunikation |
| Kryptografie | PHP `password_hash()` mit Argon2id | Passwort-Hashing |

Die Web Crypto API ist als mögliche Grundlage einer späteren clientseitigen Datenverschlüsselung vorgesehen, aber im aktuellen Stand noch nicht für die Dienstplandaten implementiert. Auf dem Webserver ist kein Node.js erforderlich.

## 2. Projektstruktur

```text
planung/
├── docs/
│   ├── benutzer.md
│   ├── teamleitung.md
│   ├── admin.md
│   ├── manitu-installation.md
│   ├── anforderungskonzept.md
│   ├── sicherheitsarchitektur.md
│   └── technische-architektur.md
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
│   ├── schema.sql
│   └── migrations/
└── README.md
```

Nur Dateien aus `public/` sollen direkt vom Webserver ausgeliefert werden. Konfiguration, Quellcode, SQL-Dateien und Dokumentation bleiben außerhalb des Webroots.

## 3. Backend und Persistenz

Das Backend verwendet PHP und PDO mit Prepared Statements. Die Datenbankverbindung wird zentral konfiguriert. Geheimnisse liegen in einer lokalen Konfigurationsdatei außerhalb des Webroots oder in Umgebungsvariablen.

Zentrale MySQL-Persistenz:
- Teams, Benutzerkonten, Teammitgliedschaften und Rollen;
- Dienstplaneinträge mit Zuordnung zu echten Benutzerkonten;
- Frei-Anträge und Entscheidungsstatus;
- Tauschangebote und Umsetzungsstatus;
- Monatsstatus je Team;
- Audit-Ereignisse und Identitäts-Schnappschüsse.

Browserlokal:
- Dienstart-Vorlagen und individuelle Vorlageneinstellungen.

Zentral in MySQL:
- Vertragliche Sollstunden mit Gültig-ab-Monat-Historie, Wochenstunden- oder festem Monatssoll.

Dienstart-Vorlagen werden nicht automatisch zwischen Geräten synchronisiert. Vertragssollstunden und mehrtägige Abwesenheiten sind dagegen teamweit zentral verfügbar.

## 4. Fachliche Funktionen

- Monatskalender mit Monatsnavigation;
- Dienste mit Dienstartkürzel, Uhrzeiten und optionaler Notiz;
- Nachtdienste über Mitternacht mit Darstellung auf beiden Kalendertagen;
- Überschneidungsprüfung für Dienste;
- minutengenaue Besetzungsprüfung gegen mindestens eine Person;
- Monatsstatus Entwurf/Bearbeitung/Fertig;
- Teamkontenverwaltung und Kalenderfarben;
- Frei-Anträge mit Genehmigung/Ablehnung und Historie;
- Diensttausch mit Zustimmung beider Mitarbeiter und anschließender administrativer Umsetzung;
- teambezogene Auswahl zwischen Rotationsmodell und Poolmodell; neue Teams wählen das Modell vor dem ersten Dienst, nach Speicherung eines Dienstes ist ein Modellwechsel gesperrt;
- mehrtägige teambezogene Abwesenheiten mit frei wählbarem Grund, vertraulicher Teamleitungsnotiz und datenschutzreduzierter Kalenderdarstellung; Pool-Selbstübernahmen während einer Abwesenheit werden serverseitig verhindert;
- fest definierte Sechs-Wochen-Rotation 2027 für sechs konfigurierte Konten;
- Jahres-Poolplan mit offenen Früh-, Spät- und Nachtdiensten; Mitarbeiter-Selbstübernahme, direkte Teamleiterzuweisung und Freigabe bereits zugewiesener Dienste;
- Kalenderdruck und iCalendar-Monatsexport;
- Jahresmonitoring mit grafischen Übersichten und Quartals-/Jahresdetails: getrennte Zählung der Dienstbelastung, Wochenendbelastung einschließlich vollständig/teilweise freier Wochenenden sowie separates Planungs-Stundenkonto mit konfigurierter Nachtdienst-Anrechnung.

Die Rotation ist keine allgemeine, frei konfigurierbare Rotations-Engine. Sie ist eine konkrete serverseitige Umsetzung der in `docs/ROTATIONSPLAN-2027.md` dokumentierten Matrix und Kontenzuordnung.

## 5. API-Konventionen

- Basis: `/api/v1/`
- Datenformat: JSON in UTF-8
- Schreibende Aufrufe benötigen CSRF-Schutz.
- Sitzung und Benutzerstatus werden serverseitig geprüft.
- Teamleiteraktionen prüfen die Teamleiterrolle in der Datenbank.
- Berechtigungen müssen für jede Route und jedes betroffene Objekt serverseitig geprüft werden; die Oberfläche ist keine Sicherheitsgrenze.

Die vollständige aktuelle Routenübersicht steht in [backend-einstieg.md](backend-einstieg.md).

## 6. Frontend-Regeln

- JavaScript wird als native ES-Module organisiert.
- Fachliche Berechnungen sollen unabhängig von der Darstellung testbar sein.
- Benutzereingaben sind vor Ausgabe zu validieren und korrekt zu escapen.
- Funktionen erhalten deutsche JSDoc-Kommentare mit Zweck, Parametern, Rückgabewert und Seiteneffekten.
- Keine fremden Analyse- oder Werbeskripte ohne gesonderte Prüfung.

## 7. Tests und Qualität

GitHub Actions führt automatisierte Syntax- und Projektprüfungen aus. Der Umfang dieser Prüfungen ist nicht mit einer vollständigen Sicherheits- oder fachlichen Abnahme gleichzusetzen.

Vor Produktivfreigabe sind unter anderem erforderlich:
- API- und Berechtigungstests für alle Rollen und Objektzugriffe;
- Tests für Nachtdienste, Monatsgrenzen und parallele Änderungen;
- Tests für Frei-Anträge und Tauschtransaktionen;
- Tests für Datenbanksicherung und Wiederherstellung;
- unabhängiger Sicherheitsreview.

Tests müssen synthetische Daten verwenden.

## 8. Noch offene Zielarchitektur

Noch nicht umgesetzt sind insbesondere:
- clientseitige Verschlüsselung mit tragfähiger Schlüsselverteilung und Wiederherstellung;
- unabhängige, manipulationsgeschützte Audit-Ablage;
- Rate-Limiting;
- sicherer Passwort-Reset und E-Mail-/Push-Benachrichtigungen;
- zentrale Datenhaltung für Dienstart-Vorlagen und monatliche Sollstunden;
- ein Arbeitszeitkonto sowie Erfassung tatsächlicher Nachtbereitschaftseinsätze;
- Blocktageverwaltung;
- native Android- und iOS-Apps.

## 9. Hosting und Installation

Die Manitu-Installation verwendet `public/` als DocumentRoot, `config.local.php` außerhalb des Webroots und phpMyAdmin zum Import des Schemas bzw. der Migrationen. Details stehen in [manitu-installation.md](manitu-installation.md).

Ein produktiver Einsatz erfolgt erst nach Umsetzung und Prüfung der offenen Sicherheitsanforderungen.
