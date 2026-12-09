# Lokaler Timefold-Optimierer

Der Solver läuft vollständig lokal auf Windows. Er greift weder auf Manitu noch auf die Datenbank zu. Die PHP-Anwendung liefert eine reduzierte JSON-Datei; das Ergebnis sind ein Prüfbericht, eine CSV-Datei und ein SQL-Skript für den manuellen Import.

## Voraussetzungen
- Windows 10/11, 64 Bit
- JDK 21 (JAVA_HOME muss gesetzt sein)
- Maven 3.9 oder neuer (mvn muss im PATH liegen)
- Internetverbindung beim ersten Maven-Build zum Laden der Open-Source-Abhängigkeiten

## Ablauf
1. Als Teamleitung in der Webanwendung anmelden.
2. Export aufrufen: https://DEINE-PLANUNGSDOMAIN/timefold-export.php?team_id=TEAM_ID&year=2027
   - Standard: bisherige Regel mit einem bzw. zwei vollständigen freien Kalendertagen.
   - Alternative: zusätzlich rest_variant=hours_24_48 an die URL anhängen.
3. JSON-Datei als input/planung.json in diesem Ordner speichern.
4. run.bat starten. Optional: run.bat 180 für eine längere Berechnung.
5. Unter output prüfen: report.md, plan.csv, result.json und import.sql.

## Import-Sicherheit
- Der Solver liest nur die lokale JSON-Datei und hat keine Datenbankverbindung.
- Die letzten drei Vorjahrestage werden als feste Ruhezeit-Information exportiert, damit der Jahreswechsel korrekt geprüft wird.
- Exportiert werden keine E-Mail-Adressen, Passwörter, Abwesenheitsgründe oder internen Notizen.
- SQL enthält nur INSERTs. Es werden keine vorhandenen Dienste gelöscht oder aktualisiert.
- Bereits vorhandene Team/Datum/Beginn/Dienstcode-Kombinationen werden übersprungen. Für einen sauberen Test das Zieljahr nach einem Backup vorher leeren.
- SQL wird niemals automatisch ausgeführt. Vor dem Import alle Ausgaben prüfen und ein Backup erstellen.

## Regeln im ersten Ausbau
- Sechs Rotationsplätze; Teamleitungen und Poolteams sind ausgeschlossen.
- Sechs Dienstarten aus YearPlanningRules.php: FD, SD, ND sowie FD-WE, SD-WE, ND-WE.
- FD/SD/ND laufen Montag bis Donnerstag; Wochenendblöcke Freitag bis Sonntag.
- Früh 06–14 Uhr, Spät 14–22 Uhr, Nacht 22–06 Uhr.
- Feste Abwesenheiten sind harte Einschränkungen. Vorläufige Abwesenheiten sind standardmäßig weiche Warnungen; mit run.bat 180 --include-provisional werden sie ebenfalls hart gesperrt.
- Werktagsblöcke dürfen nur in zwei Hälften geteilt werden (Montag/Dienstag und Mittwoch/Donnerstag); Wochenendblöcke bleiben unteilbar. Unnötige Teilungen werden vermieden.
- Mindestens zwei vollständig freie Wochenenden je vollständigem Sechs-Wochen-Zyklus sind ein stark gewichtetes Optimierungsziel.
- Feste Abwesenheiten sind harte Einschränkungen. Die Ruhezeitregeln folgen als zweites Optimierungsziel nach der vertraglich gewichteten Gesamtbelastung. Standardmäßig gilt die bisherige PHP-Regel mit einem vollständigen freien Kalendertag nach FD/SD und zwei nach ND. Die alternative Variante hours_24_48 prüft stattdessen mindestens 24 bzw. 48 Stunden.
- Optimierungsreihenfolge innerhalb der zulässigen Pläne: Belastung proportional zum Vertragsumfang, freie Wochenenden, Verteilung Früh/Spät/Nacht, angerechnete Stunden. Unzulässige Mehrfachbelegungen und Ruhezeitverletzungen bleiben unabhängig davon harte Konflikte.
- Nachtarbeit zählt bei der Belastung voll. Die eingestellte Nachtgutschrift wirkt nur auf das nachrangige Stundenkonto.

## Einschränkung
Der Solver erstellt einen bestmöglichen Vorschlag. Bei unlösbaren Abdeckungs- oder Abwesenheitslagen können harte Konflikte verbleiben; diese werden im Bericht ausgewiesen. Das Ergebnis ist keine automatische Freigabe und muss von der Teamleitung geprüft werden.
