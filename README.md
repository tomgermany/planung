# Dienstplanung

Responsive Dienstplan-Webanwendung mit PHP-Backend, MySQL und JavaScript. Der Browser bleibt der vollständige, installationsfreie Zugang. Native Apps für Android und iOS sind als spätere Clients vorgesehen.

**Entwicklungsbranch:** `sicherheit`  
**Produktivfreigabe:** nicht erteilt – bis zur formellen Freigabe ausschließlich synthetische Testdaten verwenden.

## Verbindliche Plattformentscheidung

- **Browser:** vollständige Anwendung ohne Installation; bleibt der primäre Zugang.
- **Android und iOS:** native Smartphone-Apps sind als spätere Clients vorgesehen.
- **Windows:** Nutzung über den Browser. Keine EXE und keine installierbare Desktop-Anwendung.
- Alle Clients verwenden dieselbe PHP-API, dieselben Benutzerkonten, Rollen und Berechtigungen sowie dieselbe MySQL-Datenbank.
- Fachlogik und Berechtigungsentscheidungen liegen zentral im PHP-Backend. Es gibt keine getrennte Fachlogik pro Client.

## Hosting- und Datenschutzmodell

Manitu wird als vertrauenswürdiger, vertraglich gebundener Hosting-Anbieter betrachtet. Vor Produktivbetrieb sind eine Vereinbarung zur Auftragsverarbeitung (AVV) nach Art. 28 DSGVO, die technischen und organisatorischen Maßnahmen (TOM), Hostingbedingungen, Speicherorte und Backup-Regelungen zu prüfen.

Eine Ende-zu-Ende-Verschlüsselung mit dem Ziel, den Hosting-Anbieter technisch vom Klartext auszuschließen, ist **kein Projektziel**. Die PHP-Anwendung verarbeitet fachliche Daten serverseitig, damit zentrale Berechtigungen und fachliche Prüfungen möglich sind. Das bedeutet nicht, dass Speicherschutz, Transportverschlüsselung und Zugriffsorganisation entfallen.

## Technische Grundlage

- JavaScript (native ES-Module) im Browser
- PHP 8.2 oder neuer
- MySQL 8.0 oder kompatibles MariaDB
- REST-API mit JSON über HTTPS
- Kein Node.js auf dem Webserver erforderlich
- Zielhosting: Manitu Shared Hosting
- Spätere native Smartphone-Clients für Android und iOS

## Aktueller Funktionsumfang

- Persönliche Anmeldung, Abmeldung, Profil- und Kontoeinstellungen
- Teambezogene Rollen und Mitgliedschaften; mehrere Teams je Benutzerkonto
- Rotationsmodell und Jahres-Poolplan
- Pool-Selbstplanung und Teamleiterzuweisung
- Zentrale Speicherung von Dienstzeiten, Poolstatus und Monatsstatus
- Monatskalender, Teamleitungsansicht und Mitarbeiteransicht
- Teammitgliedverwaltung; Aktivierung/Deaktivierung wirkt auf das jeweilige Team
- Globales Benutzerkonto und globales Passwort
- Vertragliche Sollstunden mit Gültig-ab-Monat-Historie
- Mehrtägige Abwesenheiten
- Besetzungsprüfung, Frei-Anträge und Diensttausch
- Druckansichten, iCalendar-Export und Jahresmonitoring

## Sicherheitsstatus und offene Arbeiten

Vorhanden sind unter anderem Argon2id-Passwort-Hashing, serverseitige Sitzungen, CSRF-Schutz, Sicherheitsheader und datenbankgestütztes Login-Rate-Limiting. Auf `sicherheit` wurde ein teamübergreifender Berechtigungsfehler behoben: Mitgliedsaktivierung und -deaktivierung betreffen nun die Mitgliedschaft im ausgewählten Team und nicht das globale Benutzerkonto.

Noch erforderlich sind insbesondere:
- systematische Prüfung und Negativtests sämtlicher Rollen-, Team- und Objektberechtigungen aller API-Aktionen;
- Datenbank-Integrationstests und Sicherheitsabnahme des Login-Rate-Limitings;
- sicherer Passwort-Reset und Sitzungswiderruf;
- unabhängige bzw. manipulationserschwerte Audit-Sicherung und Benachrichtigung bei sensiblen Zugriffen;
- dokumentierte Backups und erfolgreich getestete Wiederherstellung;
- Prüfung von AVV, TOM und Hostingbedingungen sowie unabhängiger Sicherheitsreview;
- spätere native Smartphone-Anbindung an dieselbe API.

Die vorhandene Rate-Limit-Implementierung und CI-Syntaxprüfungen sind keine vollständige Sicherheitsabnahme. Die Anwendung ist noch nicht produktiv freigegeben.

## Datenhaltung

MySQL speichert Konten, Teammitgliedschaften, Rollen, Dienstzeiten, Poolstatus, Abwesenheiten, Anträge, Tausche, Monatsstatus, Vertragssollstunden und Audit-Ereignisse. Dienstart-Vorlagen werden derzeit lokal im Browser verwaltet und nicht automatisch zwischen Geräten synchronisiert.

## Dokumentation

- [Dokumentationsübersicht](docs/README.md)
- [Benutzerhandbuch](docs/benutzer.md)
- [Teamleitungshandbuch](docs/teamleitung.md)
- [Administrationshandbuch](docs/admin.md)
- [Manitu-Installationsanleitung](docs/manitu-installation.md)
- [Rotationsplan 2027](docs/ROTATIONSPLAN-2027.md)
- [Fachliches Anforderungskonzept](docs/anforderungskonzept.md)
- [Technische Architektur](docs/technische-architektur.md)
- [Sicherheitsarchitektur](docs/sicherheitsarchitektur.md)
- [PHP-Backend und API](docs/backend-einstieg.md)

## Entwicklungsregeln

- Arbeiten erfolgen auf ausdrücklich benannten Feature-Branches; aktuell auf `sicherheit`.
- `main` bleibt bis zur ausdrücklichen Freigabe unverändert.
- PHP- und JavaScript-Funktionen erhalten aussagekräftige deutsche Kommentare.
- Serverseitige Berechtigungsprüfung ist verpflichtend; die Oberfläche ist keine Sicherheitsgrenze.
- Keine selbst entwickelten kryptografischen Verfahren.
- Keine echten Mitarbeiter- oder Dienstplandaten vor einer formellen Produktivfreigabe.
