# Dokumentationsübersicht

Diese Dokumentation beschreibt den aktuellen Entwicklungs- und Working-Stand der Dienstplananwendung. Sie ist zusammen mit dem Quellcode zu pflegen; Aussagen über Funktionen und Freigabestatus sind vom tatsächlichen Produktivbetrieb zu unterscheiden.

## Bedienung

| Dokument | Zielgruppe | Inhalt |
|---|---|---|
| [benutzer.md](benutzer.md) | Mitarbeitende | Anmeldung, eigener Dienstplan, offene Pooldienste, Frei-Anträge, Diensttausch, Drucken und iCal |
| [teamleitung.md](teamleitung.md) | Teamleitungen | Planungsmodelle, Jahresvorschau und Übernahme, Vertragssollstunden, Abwesenheiten, Dienstplanpflege, Monitoring und Teamverwaltung |

## Fachlichkeit und Technik

| Dokument | Inhalt |
|---|---|
| [fachkonzept.md](fachkonzept.md) | Fachliche Anforderungen, die vier Planungsvarianten, Bewertungslogik, Belastung, Ruhezeiten, Wochenenden und die konkrete Rotationsmatrix 2027 |
| [BlockPlanning.md](BlockPlanning.md) | Einordnung des älteren Blockplanungs-Entwurfs; nicht als aktuelle Bedienungs- oder Regelreferenz verwenden |
| [technik.md](technik.md) | Architektur, Projektstruktur, PHP-Backend, API, Datenhaltung und Tests |
| [sqlite.md](sqlite.md) | SQLite-Konfiguration, Schema, Dateischutz, Parallelzugriffe und Prüfstatus |
| [sicherheitsarchitektur.md](sicherheitsarchitektur.md) | Vertrauensmodell, Schutzmaßnahmen, Berechtigungstests und offene Freigabepunkte |

## Betrieb und Datenbank

| Dokument | Inhalt |
|---|---|
| [betrieb.md](betrieb.md) | Manitu-Working-Modell, Installation einer neuen Instanz, Updates, Sicherungen und Reset-Skripte |
| [../database/README.md](../database/README.md) | Datenbankschemata und Wartungsskripte nach Datenbankdialekt |

## Lizenz

Die Projektlizenz ist in der Datei [`../LICENSE`](../LICENSE) festgehalten: Apache License 2.0 mit Commons Clause License Condition v1.0. Bei Weitergabe des Projekts müssen die Lizenzbedingungen und erforderlichen Hinweise mitgegeben werden. Drittanbieter-Abhängigkeiten behalten ihre jeweiligen eigenen Lizenzen.

## Verbindliche Pflegehinweise

- Die Anwendung bietet vier Planungsvarianten: zwei Rotationsmodelle, ein Blockmodell und ein Poolmodell.
- Jedes berechnete Modell kann in der Jahresplanung als Vorschau geprüft und bewertet, ausgewählt und anschließend übernommen werden. Die Jahresplanung ist nicht auf Rotationsteams beschränkt.
- Die Teamleitung entscheidet nach Prüfung der Bewertung und der angezeigten Konflikte über die Übernahme. Konflikte sind sichtbar zu machen und dürfen nicht durch stillschweigenden Abbruch oder stillschweigende Regelverletzung verborgen werden.
- Fachliche Regeln und die genaue Bewertungslogik werden zentral in `fachkonzept.md` gepflegt. Das Teamleitungshandbuch beschreibt die Bedienung.
- Technische Architektur und Backendbeschreibung stehen in `technik.md`; Installation und Wartung in `betrieb.md`.
- Die Anwendung ist ein Entwicklungs- und Working-Modell und nicht produktiv freigegeben. Bis zur ausdrücklichen Freigabe ausschließlich synthetische Testdaten verwenden.
- Vor Änderungen an der bestehenden Manitu-Working-Datenbank sind eine Sicherung und eine ausdrückliche, konkrete Migrationsanweisung erforderlich. Vollständige Schemata und Reset-Skripte dürfen nicht ungeprüft auf eine bereits befüllte Datenbank angewendet werden.
