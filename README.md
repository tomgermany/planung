# Dienstplanung

Responsive Dienstplan-Webanwendung mit PHP-Backend, MySQL-Datenbank und JavaScript-Oberfläche. Der Browser bleibt der vollständige, installationsfreie Zugang. Native Apps für Android und iOS sind als spätere Clients vorgesehen.

**Aktueller Entwicklungsbranch:** `sicherheit`  
**Basis:** aktueller Entwicklungsstand aus `main`  
**Produktivfreigabe:** nicht erteilt – bis zur formellen Freigabe ausschließlich synthetische Testdaten verwenden.

## Verbindliche Plattformentscheidung

- **Browser:** vollständige Anwendung ohne Installation; dies bleibt der primäre und gleichberechtigte Zugang.
- **Android und iOS:** native Smartphone-Apps sind vorgesehen und verwenden dieselbe PHP-API wie der Browser.
- **Windows:** keine installierbare EXE und keine Desktop-Anwendung. Windows-Nutzer verwenden den Browser.
- **Gemeinsame Plattform:** eine Geschäftslogik, ein Benutzerkonto- und Berechtigungsmodell, eine API und eine zentrale MySQL-Datenbank.
- **Keine doppelte Fachlogik:** Dienstplanung, Rollen, Berechtigungen und Validierungen werden zentral im PHP-Backend umgesetzt.

## Technische Grundlage

- JavaScript (native ES-Module) im Browser
- PHP 8.2 oder neuer als Backend
- MySQL 8.0 oder kompatibles MariaDB
- REST-API mit JSON über HTTPS
- Kein Node.js auf dem Webserver erforderlich
- Zielhosting: Manitu Shared Hosting mit PHP und MySQL
- Spätere native Smartphone-Clients für Android und iOS; keine Windows-Installation

## Hosting- und Datenschutzmodell

Manitu wird als vertraglich gebundener und vertrauenswürdiger Hosting-Anbieter betrachtet. Voraussetzung für den produktiven Einsatz sind eine passende Vereinbarung zur Auftragsverarbeitung (AVV) nach Art. 28 DSGVO sowie die Prüfung der technischen und organisatorischen Maßnahmen (TOM), des Hosting-Vertrags, der Speicherorte und der Backup-Regelungen.

Eine Ende-zu-Ende-Verschlüsselung mit dem Ziel, den Hosting-Anbieter technisch vom Klartext auszuschließen, ist **kein Projektziel**. Die Anwendung verarbeitet fachliche Daten serverseitig, damit die PHP-API zentrale Berechtigungen und fachliche Prüfungen durchsetzen kann. Das bedeutet ausdrücklich nicht, dass normale Datenbank- oder Transportverschlüsselung bereits vollständig umgesetzt oder geprüft wäre.

## Aktueller Funktionsumfang

- Persönliche Anmeldung, Abmeldung, Profil- und Kontoeinstellungen
- Teambezogene Rollen und Mitgliedschaften; mehrere Teams können dieselbe Anwendung und Datenbank nutzen
- Zwei Teammodelle: feste Sechs-Wochen-Rotation und Jahres-Poolplan
- Pool-Selbstplanung, direkte Teamleiterzuweisung und Rücknahme von Zuordnungen
- Zentrale Speicherung von Dienstzeiten, Poolstatus und Monatsstatus in MySQL
- Monatskalender mit Dienstarten, individuellen Uhrzeiten und Nachtdiensten über Mitternacht
- Teamleitungsansicht, persönliche Mitarbeiteransicht und serverseitig geschützte Verwaltung
- Teammitgliedverwaltung einschließlich teambezogener Aktivierung/Deaktivierung
- Globales Benutzerkonto und globales Passwort; Teammitgliedschaften und Rollen bleiben teambezogen
- Vertragliche Sollstunden zentral in MySQL mit Gültig-ab-Monat-Historie
- Mehrtägige Abwesenheiten mit Kalenderanzeige ohne Offenlegung des Grundes
- Besetzungsprüfung, Frei-Anträge und Diensttausch
- Druckansichten und iCalendar-Export
- Jahresmonitoring mit Dienst-, Nacht-, Wochenendbelastung und separatem Planungs-Stundenkonto

## Sicherheitsstatus und offene Arbeiten

Bereits vorhanden sind unter anderem Argon2id-Passwort-Hashing, serverseitige Sitzungen, CSRF-Schutz, Sicherheitsheader und datenbankgestütztes Login-Rate-Limiting. Auf dem Branch `sicherheit` wurde außerdem ein teamübergreifender Berechtigungsfehler bei der Mitgliedsaktivierung behoben: Die Aktivierung/Deaktivierung betrifft nun die Mitgliedschaft im ausgewählten Team, nicht das globale Benutzerkonto.

Noch erforderlich sind insbesondere:
- systematische Prüfung und Negativtests sämtlicher Rollen-, Team- und Objektberechtigungen aller API-Aktionen;
- Prüfung und Härtung der Login-Rate-Limit-Implementierung einschließlich Datenbanktests;
- sicherer Passwort-Reset-Prozess und weitere Kontoschutzmaßnahmen;
- unabhängige bzw. manipulationserschwerte Audit-Sicherung und Benachrichtigung bei sensiblen Zugriffen;
- dokumentierte Backups und erfolgreich getestete Wiederherstellung;
- Prüfung der Hosting- und Datenschutzunterlagen sowie unabhängiger Sicherheitsreview;
- vollständige API-Dokumentation und später die native Smartphone-Anbindung.

Die vorhandene Rate-Limit-Implementierung und Syntax-/CI-Prüfungen sind kein Ersatz für Integrationstests oder einen Sicherheitsreview. Die Anwendung ist noch nicht produktiv freigegeben.

## Datenhaltung

Zentrale MySQL-Datenhaltung umfasst Konten, Teammitgliedschaften, Rollen, Dienstzeiten, Poolstatus, Abwesenheiten, Anträge, Tausche, Monatsstatus, Vertragssollstunden und Audit-Ereignisse. Dienstart-Vorlagen werden derzeit lokal im Browser verwaltet und nicht automatisch zwischen Geräten synchronisiert.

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
- `main` bleibt unverändert, bis eine ausdrückliche Freigabe zum Zusammenführen erfolgt.
- PHP- und JavaScript-Funktionen erhalten aussagekräftige deutsche Kommentare.
- Serverseitige Berechtigungsprüfung ist verpflichtend; die Oberfläche allein ist keine Zugriffskontrolle.
- Keine selbst entwickelten kryptografischen Verfahren.
- Keine echten Mitarbeiter- oder Dienstplandaten vor einer formellen Produktivfreigabe.
- Browser und spätere Smartphone-Apps verwenden dieselbe API und dieselben serverseitigen Regeln.
