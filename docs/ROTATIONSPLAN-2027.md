# Rotationsmodell – Jahresplan 2027

**Geltungsbereich:** Sechs feste Rotationsplätze eines Rotationsteams. Die Teamleitung gehört nicht zur Rotation und kann bei Bedarf manuell Dienste übernehmen.

## 1. Sechs-Wochen-Matrix

| Rotationsplatz | Woche 1 | Woche 2 | Woche 3 | Woche 4 | Woche 5 | Woche 6 |
|---|---|---|---|---|---|---|
| A | ND-WE | FD-WE | ND | FD | SD | SD-WE |
| B | FD-WE | ND | FD | SD | SD-WE | ND-WE |
| C | ND | FD | SD | SD-WE | ND-WE | FD-WE |
| D | FD | SD | SD-WE | ND-WE | FD-WE | ND |
| E | SD | SD-WE | ND-WE | FD-WE | ND | FD |
| F | SD-WE | ND-WE | FD-WE | ND | FD | SD |

Jede Woche enthält jede der sechs Blockarten genau einmal. Jeder Rotationsplatz durchläuft innerhalb von sechs Wochen jede Blockart genau einmal. Die Matrix ist im Backend in src/Services/YearPlanningRules.php hinterlegt und durch tests/year-planning-rules.php geprüft.

## 2. Schichtblöcke

| Kürzel | Wochentage | Zeit | Umfang |
|---|---|---|---:|
| FD | Montag–Donnerstag | 06:00–14:00 | 4 Tage |
| SD | Montag–Donnerstag | 14:00–22:00 | 4 Tage |
| ND | Montag–Donnerstag | 22:00–06:00 Folgetag | 4 Nächte |
| FD-WE | Freitag–Sonntag | 06:00–14:00 | 3 Tage |
| SD-WE | Freitag–Sonntag | 14:00–22:00 | 3 Tage |
| ND-WE | Freitag–Sonntag | 22:00–06:00 Folgetag | 3 Nächte |

Der ND-WE-Block besteht aus Freitag auf Samstag, Samstag auf Sonntag und Sonntag auf Montag. Die letzte Nacht endet am Montag um 06:00 Uhr. Wochenendblöcke werden nicht geteilt. Vier-Tages-Blöcke werden vom automatischen Optimierer ebenfalls nicht geteilt; Sonderaufteilungen bleiben eine manuelle Entscheidung der Teamleitung.

## 3. Belastung und Ruhezeiten

Jeder Diensttag zählt als eine Belastungseinheit. Ein Nachtdienst zählt für die Belastungsverteilung genauso wie ein Früh- oder Spätdienst. Die prozentuale Nachtanrechnung wirkt ausschließlich auf das Planungs-Stundenkonto.

- Nach einem abgeschlossenen ND- oder ND-WE-Block sind mindestens zwei vollständige Kalendertage ohne Dienst erforderlich.
- Nach Früh- und Spätdienstblöcken ist mindestens ein vollständiger Kalendertag ohne Dienst erforderlich; zwei Tage sind bevorzugt.
- Der Morgen nach der letzten Nachtschicht ist kein freier Kalendertag.
- Abwesenheiten und erkannte Ruhezeitkonflikte werden in der Jahresvorschau ausgewiesen. Die Teamleitung prüft und korrigiert sie fachlich.

## 4. Sechs-Wochen-Umfang

Eine vollständige Sechs-Wochen-Periode enthält 3 Werktagsblöcke × 4 Tage × 6 Wochen = 72 Diensttage und 3 Wochenendblöcke × 3 Tage × 6 Wochen = 54 Diensttage, insgesamt 126 Belastungseinheiten.

Die Rotation ist eine Ausgangsmatrix. Der Jahresplaner prüft sechs mögliche Startphasen und kann vollständige Blockzuordnungen tauschen, um die Belastung zu verbessern. Die Suche ist eine begrenzte Heuristik und garantiert kein mathematisches Optimum.

## 5. Kalenderbeginn 2027

- Rotationswoche 1 beginnt am Montag, 28.12.2026.
- Für das Kalenderjahr 2027 werden aus dieser ersten Woche nur Freitag, 01.01., bis Sonntag, 03.01., erzeugt.
- Ab Montag, 04.01.2027, wird die zweite Tabellenzeile als vollständige Kalenderwoche umgesetzt.
- Danach wiederholt sich die Sechs-Wochen-Matrix bis zum 31.12.2027.
- Es werden nur Dienste mit Datum im Kalenderjahr 2027 angelegt. Der Dezember 2026 bleibt unberührt.

## 6. Erzeugung und Übernahme

Die Erzeugung erfolgt serverseitig in einer MySQL-Transaktion. Dienste werden echten Benutzerkonten zugeordnet; die Teamleitung wird als Ersteller protokolliert. Eine erneute Erzeugung wird abgebrochen, wenn im Team bereits Dienste im Zieljahr vorhanden sind. Bestehende Dienste werden niemals überschrieben.

Die Vorschau speichert noch keine Dienste. Konflikte sind kein generelles Übernahmeverbot: Die Teamleitung kann den Vorschlag nach Prüfung ausdrücklich übernehmen und anschließend manuell korrigieren. Technische Schutzprüfungen wie ausreichende Gesamtkapazität, vollständige Vertragsdaten und unveränderte Vorschau bleiben bestehen.

## 7. Abgrenzung zum Poolmodell

Dieses Dokument beschreibt ausschließlich das Rotationsmodell. Poolteams verwenden stattdessen den Jahres-Poolplan unter Verwaltung → Dienstplan – Vorlagen. Dort werden offene Dienste für das gewählte Kalenderjahr bereitgestellt und können von Mitarbeitern übernommen oder von der Teamleitung zugewiesen.