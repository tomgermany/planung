# Dienstplanung

Responsive Webanwendung zur teamweiten Dienstplanung mit PHP-Backend, MySQL-Datenbank und JavaScript-Oberfläche. Die Webanwendung ist der aktuelle Schwerpunkt; eine native Android- und iOS-App ist als spätere Ausbaustufe vorgesehen.

**Aktiver Entwicklungsstand:** Branch `abwesenheit`  
**Sicherungsstand:** Branch `checkpoint/poolmodell-2026-12-07`  
**Produktivfreigabe:** nicht erteilt – ausschließlich synthetische Testdaten verwenden.

## Technische Grundlage

- JavaScript (native ES-Module) im Browser
- PHP 8.2 oder neuer als Backend
- MySQL 8.0 oder kompatibles MariaDB
- REST-API über HTTPS
- Kein Node.js auf dem Webserver erforderlich
- Zielhosting: Manitu Shared Hosting mit PHP und MySQL

## Aktueller Funktionsumfang

- Persönliche Anmeldung, Abmeldung, Profil- und Kontoeinstellungen
- Teambezogene Rollen und Mitgliedschaften; mehrere Teams können dieselbe Anwendung und Datenbank nutzen
- Teamleitungen können Teams anlegen; das neue Team wählt sein Dienstplanmodell selbst
- Zwei Teammodelle:
  - **Rotationsmodell:** fest definierte Sechs-Wochen-Rotation für 2027
  - **Poolmodell:** Jahres-Poolplan mit offenen Früh-, Spät- und Nachtdiensten
- Pool-Selbstplanung: Mitarbeiter übernehmen offene Dienste selbst; die Teamleitung kann Dienste direkt zuweisen oder eine Übernahme wieder aufheben
- Zentrale Speicherung von Dienstzeiten, Poolstatus und Monatsstatus in MySQL
- Monatskalender mit Dienstarten, individuellen Uhrzeiten und Nachtdiensten über Mitternacht
- Teamleitungsansicht, persönliche Mitarbeiteransicht und separate serverseitig geschützte Verwaltungsseite
- Teammitgliedverwaltung einschließlich Aktivierung/Deaktivierung, temporärem Passwort, Kalenderfarben und Entfernen aus einem Team
- Vertragliche Sollstunden zentral in MySQL, mit Wochenstunden- oder festem Monatssoll und Gültig-ab-Monat-Historie
- Mehrtägige Abwesenheiten mit freiem Grund, interner Teamleitungsnotiz und Kalenderanzeige ohne Offenlegung des Grundes
- Minutengenaue Besetzungsprüfung und Kalender der offenen Zeiträume
- Frei-Anträge mit Genehmigung/Ablehnung und sichtbarer Ablehnungshistorie
- Diensttausch zwischen Mitarbeitern: Angebot, Annahme/Ablehnung und administrative Umsetzung durch Teamleitung
- Druckansichten und iCalendar-Export des aktuell ausgewählten Monats
- Automatisierte Syntax- und Projektprüfungen über GitHub Actions

## Datenhaltung

Zentrale MySQL-Datenhaltung umfasst unter anderem Konten, Teammitgliedschaften, Rollen, Dienstzeiten, Poolstatus, Abwesenheiten, Anträge, Tausche, Monatsstatus, Vertragssollstunden und Audit-Ereignisse.

Dienstart-Vorlagen werden weiterhin lokal im Browser verwaltet und sind nicht automatisch zwischen Geräten synchronisiert. Die Rotation 2027 ist eine feste, dokumentierte Matrix und keine frei konfigurierbare Rotations-Engine.

## Wichtige Einschränkungen und Sicherheitsstatus

Der Funktionsumfang ist ein Entwicklungsprototyp und nicht produktionsreif. Insbesondere:

- Dienstzeiten werden serverseitig verarbeitet und in MySQL im Klartext gespeichert; clientseitige Ende-zu-Ende-Verschlüsselung und Schlüsselverwaltung sind nicht implementiert.
- Vollständige serverseitige Rollen- und Objektberechtigungen für sämtliche fachlichen API-Aktionen müssen noch systematisch geprüft und vervollständigt werden.
- Rate-Limiting und Schutz gegen automatisierte Anmeldeversuche sind noch offen.
- Es gibt keinen automatisierten sicheren Passwort-Reset-Versand.
- Audit-Ereignisse liegen in derselben Datenbank, sind nicht manipulationsgeschützt und nicht unabhängig gesichert.
- Es gibt keine automatischen E-Mail- oder Push-Benachrichtigungen.
- Es gibt kein integriertes Arbeitszeitkonto und keine Erfassung tatsächlicher Einsätze während Nachtbereitschaften.
- Mehrtägige Abwesenheiten sind im Branch `abwesenheit` implementiert; Blocktage und eine Mitarbeiter-Selbstmeldung sind noch nicht umgesetzt.
- Eine native Android-/iOS-App ist noch nicht vorhanden.

HTTPS, Argon2id, CSRF-Schutz und zentrale Speicherung allein bedeuten keine Produktivfreigabe. Bis zur unabhängigen Sicherheitsprüfung ausschließlich synthetische Testdaten verwenden.

## Dokumentation

Die vollständige Übersicht steht in [docs/README.md](docs/README.md).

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

- Neue Arbeiten erfolgen auf `finetuning` bzw. auf davon abgeleiteten Feature-Branches.
- `main` bleibt unverändert, bis eine ausdrückliche Freigabe zum Zusammenführen erfolgt.
- Der getestete Stand vom 07.12.2026 ist zusätzlich unter `checkpoint/poolmodell-2026-12-07` gesichert.
- PHP- und JavaScript-Funktionen erhalten aussagekräftige deutsche Kommentare.
- Serverseitige Berechtigungsprüfung ist verpflichtend; die Oberfläche allein ist keine Zugriffskontrolle.
- Keine selbst entwickelten kryptografischen Verfahren.
- Keine echten Mitarbeiter- oder Dienstplandaten vor einer formellen Produktivfreigabe.
