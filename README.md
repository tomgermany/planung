# Dienstplanung

Responsive Dienstplan-Webanwendung mit PHP-Backend, MySQL und JavaScript. Der Browser ist der vollständige, installationsfreie Zugang. Native Apps für Android und iOS sind als spätere Clients vorgesehen.

**Entwicklungsbranch:** `feintuning`  
**Produktivfreigabe:** nicht erteilt – bis zur formellen Freigabe ausschließlich synthetische Testdaten verwenden.

## Plattform und Hosting

- Browser auf Windows, macOS, Linux und Smartphones: vollständiger Zugang ohne Installation.
- Native Android- und iOS-Apps sind spätere Clients derselben Anwendung.
- Alle Clients verwenden dieselbe PHP-API, Benutzerkonten, Rollen, Berechtigungen und MySQL-Datenbank.
- Manitu wird als vertrauenswürdiger, vertraglich gebundener Hosting-Anbieter betrachtet. Vor Produktivbetrieb sind AVV nach Art. 28 DSGVO, TOM, Hostingbedingungen sowie Speicher- und Backup-Regelungen zu prüfen.
- Ende-zu-Ende-Verschlüsselung gegen den Hosting-Anbieter ist kein Projektziel. Fachliche Daten werden serverseitig verarbeitet; HTTPS, sicherer Speicherschutz, restriktive Berechtigungen und Protokollierung bleiben erforderlich.

## Technische Grundlage

- PHP 8.2 oder neuer, MySQL 8.0 oder kompatibles MariaDB
- JavaScript als native ES-Module
- REST-API mit JSON über HTTPS
- Kein Node.js auf dem Webserver erforderlich
- Zielhosting: Manitu Shared Hosting

## Aktueller Funktionsumfang

- Persönliche Anmeldung, Kontoeinstellungen und teambezogene Rollen/Mitgliedschaften
- Rotationsmodell mit Jahresplanung und Jahres-Poolplan
- Sechs-Wochen-Rotation mit Werktagsblöcken Montag–Donnerstag und Wochenendblöcken Freitag–Sonntag
- Vertragliche Sollstunden mit Gültig-ab-Monat-Historie
- Mehrtägige Abwesenheiten
- Besetzungsprüfung, Frei-Anträge und Diensttausch
- Monatskalender, Druckansichten, iCalendar-Export und Jahresmonitoring
- Teamverwaltung und Audit-Protokollierung

## Sicherheit und Freigabestatus

Vorhanden sind unter anderem Argon2id-Passwort-Hashing, serverseitige Sitzungen, CSRF-Schutz, Sicherheitsheader, Login-Rate-Limiting sowie teambezogene Berechtigungsprüfungen. Automatisierte CI-Prüfungen umfassen PHP-/JavaScript-Prüfungen, gezielte MySQL- und HTTP-Berechtigungstests sowie Parallelzugriffstests für Teamleitungsänderungen.

Diese Tests sind keine vollständige Sicherheitsabnahme. Vor Produktivbetrieb bleiben insbesondere unabhängige Audit-Sicherung und Benachrichtigung, sicherer Passwort-Reset und Sitzungswiderruf, nachgewiesene Backup-Wiederherstellung, Datenschutz-/Hostingprüfung und unabhängiger Sicherheitsreview zu erledigen.

## Datenhaltung

MySQL speichert Benutzerkonten, Teammitgliedschaften, Rollen, Dienstzeiten, Poolstatus, Abwesenheiten, Anträge, Tausche, Monatsstatus, Vertragssollstunden und Audit-Ereignisse. Dienstart-Vorlagen werden derzeit lokal im Browser verwaltet und nicht automatisch zwischen Geräten synchronisiert.

## Dokumentation

- [Dokumentationsübersicht](docs/README.md)
- [Mitarbeiterhandbuch](docs/benutzer.md)
- [Teamleitungshandbuch](docs/teamleitung.md)
- [Administrationshandbuch](docs/admin.md)
- [Manitu-Installationsanleitung](docs/manitu-installation.md)
- [Datenbankhinweise](database/README.md)
- [Jahresplanung und Berechnungslogik](docs/jahresplanung-berechnungslogik.md)
- [Fachliches Anforderungskonzept](docs/anforderungskonzept.md)
- [Technische Architektur](docs/technische-architektur.md)
- [Sicherheitsarchitektur](docs/sicherheitsarchitektur.md)
- [PHP-Backend und API](docs/backend-einstieg.md)

## Entwicklungsregeln

- Neue Arbeiten erfolgen auf dem ausdrücklich benannten Branch `feintuning`; `main` bleibt bis zu einer ausdrücklichen Merge-Freigabe unverändert.
- PHP- und JavaScript-Funktionen erhalten aussagekräftige deutsche Kommentare.
- Serverseitige Berechtigungsprüfung ist verpflichtend; die Oberfläche ist keine Sicherheitsgrenze.
- Keine selbst entwickelten kryptografischen Verfahren.
- Keine echten Mitarbeiter- oder Dienstplandaten vor einer formellen Produktivfreigabe.
