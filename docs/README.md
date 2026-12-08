# Dokumentationsübersicht

Diese Dokumente beschreiben den Entwicklungsstand des Branches `feintuning-2`. Die Dokumentation wird mit dem Entwicklungsstand aktualisiert. `main` ist davon getrennt und wird nicht automatisch aktualisiert.

## Handbücher

| Dokument | Zielgruppe | Inhalt |
|---|---|---|
| [benutzer.md](benutzer.md) | Mitarbeiter | Anmeldung, eigener Dienstplan, offene Pooldienste übernehmen, Frei-Antrag, Diensttausch, Drucken und iCal |
| [teamleitung.md](teamleitung.md) | Teamleitungen | Planungsmodus und Betriebsmodus, Vorbereitung der Jahresplanung, Vertragsstunden, bekannte Abwesenheiten, Jahresvorschau, laufende Abwesenheiten, Frei-Anträge, Diensttausche, detailliertes Belastungs- und Stundenmonitoring sowie Teamverwaltung |
| [admin.md](admin.md) | Technische Administration | Installation, Updates, Datenbankschema, Konfiguration, Wartung, Sicherung und Sicherheitsstatus |

## Technische Dokumentation

- [manitu-installation.md](manitu-installation.md) – Installation und Update auf Manitu Shared Hosting
- [backend-einstieg.md](backend-einstieg.md) – PHP-Backend, Datenmodell und API-Endpunkte
- [technische-architektur.md](technische-architektur.md) – Aufbau, Datenhaltung und Teammodelle
- [sicherheitsarchitektur.md](sicherheitsarchitektur.md) – Bedrohungsmodell, aktuelle Schutzmaßnahmen und offene Sicherheitsarbeiten
- [anforderungskonzept.md](anforderungskonzept.md) – fachliche Anforderungen mit Umsetzungsstatus
- [ROTATIONSPLAN-2027.md](ROTATIONSPLAN-2027.md) – Sechs-Wochen-Matrix und Kontenzuordnung des Rotationsmodells

## Versions- und Statushinweis

Die Dokumentation bezieht sich auf den Entwicklungszweig `feintuning-2`. Vor jeder Installation oder Aktualisierung Branch und Commit kontrollieren und die Hinweise in `admin.md` sowie `manitu-installation.md` beachten. Änderungen in diesem Entwicklungszweig werden nicht automatisch nach `main` übernommen.

Die Anwendung ist weiterhin ein Entwicklungsprototyp. Vor einer Produktivfreigabe müssen die offenen Sicherheits- und Datenschutzarbeiten abgeschlossen und geprüft werden. Bis dahin ausschließlich synthetische Testdaten verwenden.
