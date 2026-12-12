# Dokumentationsübersicht

Die Dokumentation wird zusammen mit dem jeweiligen Entwicklungsbranch gepflegt. Die zusätzliche SQLite-Unterstützung entsteht ausschließlich im Branch `sqlite`; sie wird nicht automatisch nach `main` übernommen.

## Bedienung

| Dokument | Zielgruppe | Inhalt |
|---|---|---|
| [benutzer.md](benutzer.md) | Mitarbeiter | Anmeldung, eigener Dienstplan, Pooldienste, Frei-Antrag, Diensttausch, Drucken und iCal |
| [teamleitung.md](teamleitung.md) | Teamleitungen | Jahresplanung, Vertragssollstunden, Abwesenheiten, Dienstplanpflege, Frei-Anträge, Tausche, Monitoring und Teamverwaltung |

## Fachlichkeit und Technik

| Dokument | Inhalt |
|---|---|
| [fachkonzept.md](fachkonzept.md) | Anforderungen, 4-/3-Tage-Schichtblöcke, Belastungs- und Optimierungslogik, Ruhezeiten, Wochenenden und Rotationsmatrix 2027 |
| [technik.md](technik.md) | Gesamtarchitektur, Projektstruktur, PHP-Backend, API, Services und Tests |
| [sqlite.md](sqlite.md) | Datenbanktreiber, SQLite-Konfiguration, Schema, Dateischutz und aktueller Entwicklungsstatus |
| [sicherheitsarchitektur.md](sicherheitsarchitektur.md) | Vertrauensmodell, Schutzmaßnahmen, Berechtigungstests und offene Freigabepunkte |

## Betrieb

| Dokument | Inhalt |
|---|---|
| [betrieb.md](betrieb.md) | Administration, Installation und Updates auf Manitu, Datenbankschema, Wartung, Backups und Reset-Skripte |

## Pflege- und Freigabehinweise

- Fachliche Planungsregeln werden zentral in `fachkonzept.md` gepflegt. Das Teamleitungshandbuch erklärt die Bedienung und verweist bei Bedarf auf das Fachkonzept.
- Technische Architektur und Backendbeschreibung stehen gemeinsam in `technik.md`.
- Installation, Datenbank und Wartung stehen gemeinsam in `betrieb.md`.
- Sicherheitsanforderungen und Freigabekriterien stehen ausschließlich in `sicherheitsarchitektur.md`; andere Dokumente verweisen darauf.
- Vor jeder Installation oder Aktualisierung Branch und Commit kontrollieren und die Hinweise in `betrieb.md` beachten.
- Die Anwendung ist noch nicht produktiv freigegeben. Bis zum Abschluss der Sicherheits-, Datenschutz- und Wiederherstellungsprüfungen ausschließlich synthetische Testdaten verwenden.
