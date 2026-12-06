# Dokumentationsübersicht

Diese Dokumente gehören zum Branch `working-model-manitu` und beschreiben den Entwicklungsstand vom 06.12.2026.

## Handbücher

| Dokument | Zielgruppe | Inhalt |
|---|---|---|
| [benutzer.md](benutzer.md) | Mitarbeiter | Anmeldung, eigener Dienstplan, Frei-Antrag, Diensttausch, Drucken und iCal |
| [teamleitung.md](teamleitung.md) | Teamleitungen | Dienstplanung, Besetzungsprüfung, Monatsstatus, Anträge, Tausche, Rotation und Teamverwaltung |
| [admin.md](admin.md) | Technische Administration | Installation, Updates, Migrationen, Konfiguration, Datenbank, Sicherung und Sicherheitsstatus |

## Technische Dokumentation

- [manitu-installation.md](manitu-installation.md) – Installation und Update auf Manitu Shared Hosting
- [backend-einstieg.md](backend-einstieg.md) – PHP-Backend, Datenmodell und API-Endpunkte
- [technische-architektur.md](technische-architektur.md) – Aufbau und Datenhaltung
- [sicherheitsarchitektur.md](sicherheitsarchitektur.md) – Bedrohungsmodell, aktuelle Schutzmaßnahmen und offene Sicherheitsarbeiten
- [anforderungskonzept.md](anforderungskonzept.md) – fachliche Anforderungen mit Umsetzungsstatus
- [ROTATIONSPLAN-2027.md](ROTATIONSPLAN-2027.md) – verbindliche Sechs-Wochen-Matrix und Kontenzuordnung

## Versions- und Statushinweis

Die Dokumentation beschreibt den Code im Branch `working-model-manitu`. Der Funktionsumfang kann sich zwischen Commits ändern. Vor einer Installation oder einem Update deshalb Branch, Commit und Migrationshinweise kontrollieren.

Die Anwendung ist weiterhin ein Entwicklungsprototyp. Dienstzeiten werden derzeit serverseitig im Klartext verarbeitet; clientseitige Verschlüsselung, vollständige Berechtigungsprüfung aller fachlichen API-Aktionen, unabhängige Audit-Sicherung und weitere Produktivfreigabepunkte sind noch offen. Bis zu deren Umsetzung und Prüfung ausschließlich synthetische Testdaten verwenden.
