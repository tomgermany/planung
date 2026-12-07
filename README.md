# Dienstplanung

Responsive Webanwendung zur teamweiten Dienstplanung mit PHP-Backend, MySQL-Datenbank und JavaScript-Oberfläche. Eine spätere Android- und iOS-App ist vorgesehen; aktuell wird die Webanwendung weiterentwickelt.

## Technische Grundlage

- JavaScript (ES-Module) im Browser
- PHP 8.2 oder neuer als Backend
- MySQL 8.0 oder kompatibles MariaDB
- REST-API über HTTPS
- Kein Node.js auf dem Webserver erforderlich
- Projektvariante für Manitu Shared Hosting im Branch `working-model-manitu`

## Aktueller Funktionsumfang

Im Branch `working-model-manitu` sind unter anderem umgesetzt:

- Anmeldung, Abmeldung und Kontoeinstellungen;
- Passwortspeicherung mit Argon2id sowie erzwungener Passwortwechsel nach Initial- oder Reset-Passwort;
- Mehrere Teams mit getrenntem Dienstplanmodell (feste Rotation oder Poolmodell), teambezogene Mitgliedschaften und Teamleitungen;
- Poolmodell mit offenen Diensten, Selbstbelegung durch Mitarbeiter und transaktionaler Überschneidungsprüfung;
- zentrale Speicherung der Dienstzeiten in MySQL;
- Monatskalender mit Dienstarten, individuellen Uhrzeiten und Nachtdiensten über Mitternacht;
- persönliche Mitarbeiteransicht und separate, serverseitig geschützte Verwaltungsseite;
- Teammitgliedverwaltung einschließlich Aktivierung, Deaktivierung, Passwort-Reset, Kalenderfarben und Löschung;
- Monatsstatus je Team (Entwurf, Bearbeitung, Fertig);
- minutengenaue Besetzungsprüfung und Kalender der offenen Zeiträume;
- Frei-Anträge mit Genehmigung/Ablehnung und sichtbarer Ablehnungshistorie;
- Diensttausch zwischen zwei Mitarbeitern: Angebot, Annahme/Ablehnung und administrative Umsetzung durch Teamleitung;
- definierte Sechs-Wochen-Rotation für 2027;
- Druckansicht der angezeigten Kalender;
- iCalendar-Export (`.ics`) des aktuell ausgewählten Monats;
- automatisierte Prüfungen über GitHub Actions.

## Wichtige Einschränkungen

Der Funktionsumfang ist noch nicht produktionsreif. Insbesondere:

- Dienstzeiten werden derzeit serverseitig verarbeitet und in MySQL im Klartext gespeichert; clientseitige Ende-zu-Ende-Verschlüsselung ist nicht implementiert.
- Vollständige serverseitige Rollen- und Objektberechtigungen für sämtliche fachlichen API-Aktionen müssen noch geprüft und vervollständigt werden.
- Dienstart-Vorlagen liegen weiterhin lokal im Browser. Vertragliche Sollstunden werden zentral in MySQL gespeichert; Wochenstunden werden als Hundertstelstunden geführt und erst bei der Monatsberechnung mit 52/12 umgerechnet.
- Es gibt kein integriertes Arbeitszeitkonto und keine Erfassung tatsächlicher Einsätze während Nachtbereitschaften.
- Urlaub, Fortbildung und Blocktage sind noch nicht umgesetzt.
- Audit-Ereignisse sind nicht manipulationsgeschützt und nicht unabhängig gesichert.
- Rate-Limiting, automatisierter Passwort-Reset-Versand sowie E-Mail-/Push-Benachrichtigungen fehlen.
- Eine native Android-/iOS-App ist noch nicht vorhanden.

Bis zur Umsetzung und unabhängigen Prüfung der Sicherheits- und Betriebsanforderungen ausschließlich synthetische Testdaten verwenden. Die erfolgreiche Anmeldung oder zentrale Speicherung ist keine Produktivfreigabe.

## Dokumentation

Die Dokumentation liegt im Ordner [docs/](docs/README.md).

- [Benutzerhandbuch](docs/benutzer.md) – Mitarbeiterfunktionen
- [Teamleitungshandbuch](docs/teamleitung.md) – Dienstplanung und Teamverwaltung
- [Administrationshandbuch](docs/admin.md) – Installation, Updates, Datenbank und Sicherheit
- [Manitu-Installationsanleitung](docs/manitu-installation.md)
- [Rotationsplan 2027](docs/ROTATIONSPLAN-2027.md)
- [Fachliches Anforderungskonzept](docs/anforderungskonzept.md)
- [Technische Architektur](docs/technische-architektur.md)
- [Sicherheitsarchitektur](docs/sicherheitsarchitektur.md)
- [PHP-Backend und API](docs/backend-einstieg.md)

## Entwicklung

- Neue Arbeiten erfolgen auf Feature-Branches; `main` bleibt unangetastet, solange keine ausdrückliche Freigabe erfolgt.
- PHP- und JavaScript-Funktionen erhalten aussagekräftige deutsche Kommentare.
- Serverseitige Berechtigungsprüfung ist verpflichtend; die Oberfläche allein ist keine Zugriffskontrolle.
- Keine selbst entwickelten kryptografischen Verfahren.
- Keine echten Mitarbeiter- oder Dienstplandaten vor einer formellen Produktivfreigabe.
