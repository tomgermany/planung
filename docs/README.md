# Dokumentationsübersicht

Die Dokumentation beschreibt den aktuellen Entwicklungsstand des Branches `feintuning`. Änderungen auf diesem Branch werden nicht automatisch nach `main` übernommen.

## Bedienung

| Dokument | Zielgruppe | Inhalt |
|---|---|---|
| [benutzer.md](benutzer.md) | Mitarbeiter | Anmeldung, eigener Dienstplan, Pooldienste, Frei-Antrag, Diensttausch, Drucken und iCal |
| [teamleitung.md](teamleitung.md) | Teamleitungen | Jahresplanung, Vertragssollstunden, Abwesenheiten, Dienstplanpflege, Frei-Anträge, Tausche, Monitoring und Teamverwaltung |

## Betrieb und Technik

| Dokument | Inhalt |
|---|---|
| [admin.md](admin.md) | Technische Administration, Updates, Datenbank, Wartung, Backups und Freigabestatus |
| [manitu-installation.md](manitu-installation.md) | Installation und Aktualisierung auf Manitu Shared Hosting |
| [../database/README.md](../database/README.md) | Schema, Datenbankupdates und Reset-Skripte |
| [backend-einstieg.md](backend-einstieg.md) | PHP-Backend, API-Endpunkte, Services und Datenmodell |
| [technische-architektur.md](technische-architektur.md) | Gemeinsame Browser-/Smartphone-Architektur |
| [sicherheitsarchitektur.md](sicherheitsarchitektur.md) | Vertrauensmodell, Schutzmaßnahmen, Tests und offene Freigabepunkte |

## Fachliche Planung

| Dokument | Inhalt |
|---|---|
| [anforderungskonzept.md](anforderungskonzept.md) | Fachliche Anforderungen und Umsetzungsstand |
| [jahresplanung-berechnungslogik.md](jahresplanung-berechnungslogik.md) | Schichtblöcke, Belastungsziele, Ruhezeiten, Wochenenden und Optimierungsreihenfolge |
| [ROTATIONSPLAN-2027.md](ROTATIONSPLAN-2027.md) | Konkrete Sechs-Wochen-Matrix und Jahresbeginn 2027 |

## Versions- und Freigabehinweis

Vor jeder Installation oder Aktualisierung Branch und Commit kontrollieren und die Hinweise in `admin.md` sowie `manitu-installation.md` beachten. Die Anwendung ist noch nicht produktiv freigegeben. Bis zum Abschluss der Sicherheits-, Datenschutz- und Wiederherstellungsprüfungen ausschließlich synthetische Testdaten verwenden.

**Hinweis zur Dokumentationspflege:** Fachliche Regeln sollen nur an einer maßgeblichen Stelle ausführlich beschrieben werden. Die Bedienungs- und Betriebsdokumente verweisen darauf, statt dieselben Regeln mehrfach zu wiederholen.
