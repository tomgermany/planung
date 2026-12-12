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
| [fachkonzept.md](fachkonzept.md) | Gemeinsame fachliche Anforderungen, die vier Planungsvarianten, Bewertungslogik, Belastung, Ruhezeiten, Wochenenden und die konkrete Rotationsmatrix 2027 |
| [BlockPlanning.md](BlockPlanning.md) | Einordnung des älteren Blockplanungs-Entwurfs; nicht als aktuelle Bedienungs- oder Regelreferenz verwenden |
| [technik.md](technik.md) | Gesamtarchitektur, PHP-Backend, API, Datenhaltung und Tests |
| [sqlite.md](sqlite.md) | SQLite-Konfiguration, Schema, Dateischutz, Parallelzugriffe und Prüfstatus |
| [sicherheitsarchitektur.md](sicherheitsarchitektur.md) | Sicherheitsanforderungen, Vertrauensmodell, Schutzmaßnahmen, Berechtigungstests und offene Freigabepunkte |
| [aspnet-webforms.md](aspnet-webforms.md) | Eigenständige ASP.NET-Web-Forms-Ausführung, Projektgerüst, Zielannahmen und offene Server-/Datenbankfragen |

## Betrieb und Datenbank

| Dokument | Inhalt |
|---|---|
| [betrieb.md](betrieb.md) | Manitu-Working-Modell der PHP-Ausführung, Installation einer neuen Instanz, Updates, Sicherungen und Reset-Skripte |
| [../database/README.md](../database/README.md) | Datenbankschemata und Wartungsskripte der PHP-Ausführung nach Datenbankdialekt |

## Lizenz

Die Projektlizenz ist in der Datei [../LICENSE](../LICENSE) festgehalten: Apache License 2.0 mit Commons Clause License Condition v1.0. Bei Weitergabe des Projekts müssen die Lizenzbedingungen und erforderlichen Hinweise mitgegeben werden. Drittanbieter-Abhängigkeiten behalten ihre jeweiligen eigenen Lizenzen.

## Verbindliche Pflegehinweise

- Das Projekt enthält zwei eigenständige Anwendungen: PHP für Manitu und klassisches ASP.NET Web Forms für die noch zu bestätigende Windows-/IIS-Umgebung.
- Die ASP.NET-Ausführung ist derzeit nur ein Gerüst. .NET Framework 4.8 ist eine vorläufige Annahme, keine bestätigte Servervoraussetzung.
- Die Anwendung bietet vier Planungsvarianten: zwei Rotationsmodelle, ein Blockmodell und ein Poolmodell.
- Jedes berechnete Modell kann in der Jahresplanung als Vorschau geprüft und bewertet, ausgewählt und anschließend übernommen werden. Die Jahresplanung ist nicht auf Rotationsteams beschränkt.
- Die Teamleitung entscheidet nach Prüfung der Bewertung und der angezeigten Konflikte über die Übernahme. Konflikte sind sichtbar zu machen und dürfen nicht durch stillschweigenden Abbruch oder stillschweigende Regelverletzung verborgen werden.
- Fachliche Regeln und die genaue Bewertungslogik werden zentral in fachkonzept.md gepflegt. Beide technischen Ausführungen müssen diese Regeln mit gemeinsamen Testfällen nachweisen.
- Technische Architektur und Backendbeschreibung stehen in technik.md; Installation und Wartung der PHP-Ausführung in betrieb.md.
- Die Anwendungen sind Entwicklungs- und Working-Modelle und nicht produktiv freigegeben. Bis zur ausdrücklichen Freigabe ausschließlich synthetische Testdaten verwenden.
- Vor Änderungen an der bestehenden Manitu-Working-Datenbank sind eine Sicherung und eine ausdrückliche, konkrete Migrationsanweisung erforderlich. Vollständige Schemata und Reset-Skripte dürfen nicht ungeprüft auf eine bereits befüllte Datenbank angewendet werden.
