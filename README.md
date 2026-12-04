# Dienstplanung

Webanwendung zur teamweiten Dienstplanung mit späterer Unterstützung für Android und iOS.

## Technische Grundlage

- JavaScript (ES-Module) im Browser
- PHP 8.2 oder neuer als Backend
- MySQL 8.0 oder kompatibles MariaDB
- REST-API über HTTPS
- Web Crypto API für die geplante clientseitige Verschlüsselung
- Kein Node.js auf dem Webserver erforderlich

## Projektstatus

Das Projekt befindet sich im Architektur- und Prototyping-Stadium. Fachliches Anforderungskonzept, Sicherheitsarchitektur und technische Architektur liegen unter `docs/`.

Der aktuelle Arbeitsstand umfasst:
- eine responsive Dienstplan-Demo mit lokalen synthetischen Daten;
- Berechnung von Dienstdauern und Nachtdiensten;
- Prüfung der täglichen Mindestbesetzung;
- Erkennung zeitlicher Überschneidungen eines Mitarbeiters;
- PHP-API-Grundlage mit Anmeldung, Sitzung und CSRF-Schutz;
- MySQL-Schema für Teams, Benutzerkonten und mehrere Rollen pro Team;
- einmaliges CLI-Bootstrap für das erste Teamleiterkonto.

**Wichtig:** Die Anwendung ist noch nicht produktiv freigegeben. Bis zur vollständigen Umsetzung und Prüfung der Schlüsselverwaltung, Autorisierung, Protokollierung und verschlüsselten Datenspeicherung ausschließlich synthetische Testdaten verwenden.

## Entwicklungsgrundsätze

- `main` bleibt stabil; neue Arbeiten erfolgen in Branches und Pull Requests.
- Jede selbst entwickelte Funktion erhält einen ausführlichen deutschen Kommentar.
- Fachliche Berechnungen werden getrennt von der Darstellung implementiert und getestet.
- Keine selbst entwickelten kryptografischen Verfahren.
- Serverseitige Berechtigungsprüfung ist verpflichtend; die Oberfläche allein ist keine Zugriffskontrolle.

## Dokumentation

- [Fachliches Anforderungskonzept](docs/anforderungskonzept.md)
- [Sicherheitsarchitektur](docs/sicherheitsarchitektur.md)
- [Technische Architektur](docs/technische-architektur.md)
- [PHP-Backend und API-Einstieg](docs/backend-einstieg.md)
