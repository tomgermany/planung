# Dokumentationsübersicht

Diese Dokumente beschreiben den Entwicklungsstand des Branches `finetuning`, zuletzt fachlich aktualisiert am 07.12.2026. Der Sicherungsstand `checkpoint/poolmodell-2026-12-07` enthält den am selben Tag getesteten Pool-Selbstplanungsablauf. `main` ist davon getrennt und wird nicht automatisch aktualisiert.

## Handbücher

| Dokument | Zielgruppe | Inhalt |
|---|---|---|
| [benutzer.md](benutzer.md) | Mitarbeiter | Anmeldung, eigener Dienstplan, offene Pooldienste übernehmen, Frei-Antrag, Diensttausch, Drucken und iCal |
| [teamleitung.md](teamleitung.md) | Teamleitungen | Team- und Modellwahl, Dienstplanung, Poolverwaltung, Besetzungsprüfung, Sollstunden, Anträge, Tausche und Teamverwaltung |
| [admin.md](admin.md) | Technische Administration | Installation, Updates, Datenbankschema, Konfiguration, Wartung, Sicherung und Sicherheitsstatus |

## Technische Dokumentation

- [manitu-installation.md](manitu-installation.md) – Installation und Update auf Manitu Shared Hosting
- [backend-einstieg.md](backend-einstieg.md) – PHP-Backend, Datenmodell und API-Endpunkte
- [technische-architektur.md](technische-architektur.md) – Aufbau, Datenhaltung und Teammodelle
- [sicherheitsarchitektur.md](sicherheitsarchitektur.md) – Bedrohungsmodell, aktuelle Schutzmaßnahmen und offene Sicherheitsarbeiten
- [anforderungskonzept.md](anforderungskonzept.md) – fachliche Anforderungen mit Umsetzungsstatus
- [ROTATIONSPLAN-2027.md](ROTATIONSPLAN-2027.md) – Sechs-Wochen-Matrix und Kontenzuordnung des Rotationsmodells

## Versions- und Statushinweis

Die Dokumentation bezieht sich auf den Branch `finetuning`. Vor jeder Installation oder Aktualisierung Branch und Commit kontrollieren und die Hinweise in `admin.md` sowie `manitu-installation.md` beachten. Der Branch `checkpoint/poolmodell-2026-12-07` ist ein Rücksprungpunkt, kein eigener Entwicklungszweig.

Die Anwendung ist weiterhin ein Entwicklungsprototyp. Dienstzeiten werden serverseitig im Klartext verarbeitet; clientseitige Verschlüsselung, vollständige Berechtigungsprüfung aller fachlichen API-Aktionen, unabhängige Audit-Sicherung und weitere Produktivfreigabepunkte sind noch offen. Bis zu deren Umsetzung und Prüfung ausschließlich synthetische Testdaten verwenden.
