# Jahresplanung: 2-/4-Tage-Blockmodell

## Besetzung

- Es werden genau sechs aktive Teammitglieder berücksichtigt.
- Die Teamleitung ist eine reguläre Schichtkraft und wird nicht aus der Rotation herausgefiltert.
- Jeder Kalendertag erhält genau drei Dienste:
  - Frühdienst: 06:00–14:00
  - Spätdienst: 14:00–22:00
  - Nachtdienst: 22:00–06:00 am Folgetag

## Block- und Ruhezeitregeln

- Ein zusammenhängender Block umfasst zwei oder vier Tage derselben Schichtfamilie.
- Nach Früh- und Spätblöcken ist mindestens ein vollständig dienstfreier Kalendertag erforderlich.
- Nach einem Nachtblock sind drei vollständig freie Kalendertage erforderlich. Der Folgetag mit Arbeitsende um 06:00 zählt nicht als voller freier Tag.
- Blöcke und Ruhezeiten werden über den Jahreswechsel fortgeführt. Die letzten Dienste des Vorjahres werden als Startzustand eingelesen.
- Feste Abwesenheiten sind harte Sperren. Vorläufige Abwesenheiten können über die Vorschau zusätzlich als harte Sperren aktiviert werden.
- Wenn sich keine vollständige Besetzung unter diesen Regeln finden lässt, wird die Vorschau mit Datum und Hinweis auf die unvereinbaren Abwesenheiten/Ruhezeiten abgebrochen. Es werden keine stillschweigenden Ruhezeitverletzungen erzeugt.
- Eine längere Abwesenheit kann mit nur sechs Teammitgliedern die Besetzung mathematisch unmöglich machen: Dann bleiben nur fünf Kräfte für drei tägliche Dienste, während Blocklängen und Ruhezeiten gleichzeitig eingehalten werden müssen. In diesem Fall ist eine zusätzliche Ersatzkraft oder eine bewusste Änderung der Rahmenbedingungen erforderlich.

## Optimierungsziele

Die Suche bewertet die folgenden Ziele:

1. **Belastung:** Die Anzahl der Dienste wird proportional zu den vertraglichen Wochenstunden verteilt. Früh-, Spät- und Nachtdienst zählen jeweils als eine volle Belastungseinheit. Die reduzierte Nachtanrechnung verändert diese Belastungseinheit nicht.
2. **Ruhezeiten und Abwesenheiten:** Diese Regeln sind harte Bedingungen und können nicht durch ein besseres weiches Ergebnis ausgeglichen werden.
3. **Wochenenden:** Die Zahl der unterschiedlichen Mitarbeiter pro Wochenende wird möglichst klein gehalten, damit mehr vollständig freie Wochenenden entstehen. Über das Jahr wird die Wochenendbelastung proportional zum Vertragsumfang ausgeglichen.
4. **Schichtfamilien und Übergänge:** Früh, Spät und Nacht werden proportional verteilt. Bevorzugt wird Früh → Spät → Nacht → Früh. Früh → Nacht ist weniger günstig; Rückwärtswechsel wie Spät → Früh und Nacht → Spät werden stark vermieden, bleiben aber als Ausweichfolge möglich.
5. **Angerechnete Stunden:** Erst mit geringer Gewichtung wird die Abweichung der gutgeschriebenen Stunden berücksichtigt. Nachtdienste werden hierfür mit dem konfigurierten Prozentsatz (Standard 12,5 %) angerechnet.

## Suchverfahren

BlockRosterGenerator verwendet eine deterministische Beam Search über Tagesbelegungen. Pro Tag werden nur Besetzungen mit je einer unterschiedlichen Person für Früh, Spät und Nacht erzeugt. Die Suche bewahrt unterschiedliche zukünftige Verfügbarkeitszustände und prüft, ob am Folgetag noch mindestens eine vollständige Besetzung möglich ist.

Die Vorschau bleibt schreibfrei. Erst commit() übernimmt die bestätigte Vorschau nach erneuter Berechnung und Prüfung des Vorschau-Hashes. Es sind keine zusätzlichen Datenbanktabellen oder Migrationen erforderlich.

## Tests

- tests/block-planning-rules.php: Blocklängen, Übergangspräferenzen und Ruhezeiten.
- tests/block-roster-generator.php: Vollbesetzung, zweiwöchige feste Abwesenheit, Nachtdienst-Überschneidung und Block-/Ruhezeitregeln.
- Beide Tests laufen in GitHub Actions auf dem Branch viererBlock.

## Modellauswahl in der Jahresplanung

Die Seite „Jahresplanung“ bietet der Teamleitung drei Planungsmodelle an. Jedes Modell wird auf Basis der aktiven Mitarbeiter, ihrer Wochenstunden und der Abwesenheiten berechnet und zeigt die entstehenden Konflikte. Die Berechnung ist schreibfrei und unabhängig vom gespeicherten Dienstplanmodell des Teams.

| Modell | Berechnung | Voraussetzung | Konflikte |
|---|---|---|---|
| Rotation | Sechs-Wochen-Matrix mit sechs Rotationsplätzen, sechs Startphasen, Blocktausch; zwei Ruhezeitvarianten | sechs gespeicherte Rotationsplätze, mindestens sechs aktive Mitglieder | Abwesenheit, Ruhezeit (1 Tag nach FD/SD, 2 nach ND), Urlaubsüberschneidung |
| Block | tagesgenaue 2-/4-Tage-Blöcke | genau sechs aktive Mitglieder einschließlich Teamleitung | Notbesetzung, Ruhezeit (1 Tag nach FD/SD, 3 nach ND), Urlaubsüberschneidung |
| Pool | offene Dienste, keine Personenzuordnung | aktive Mitglieder mit Mitarbeiterrolle | Tage mit weniger als drei verfügbaren Mitarbeitern; Monate, in denen die vertragliche Kapazität den Dienstbedarf (24 Stunden je Tag) nicht deckt |

„Alle Modelle berechnen und vergleichen“ stellt Dienste, Konflikte, Kapazität und Übernahmefähigkeit nebeneinander.

**Mitarbeiterauswahl:** Die Teamleitung wählt für jede Berechnung die beteiligten Mitarbeiter aus den aktiven Teammitgliedern aus (Standard: alle). Das Blockmodell braucht genau sechs ausgewählte Personen, die Rotation belegt ihre sechs Plätze mit ausgewählten Personen (die Teamleitung kann einen Platz belegen), der Pool rechnet mit mindestens einer Person.

**Übernahme:** Mit der Übernahme entscheidet sich die Teamleitung für ein Modell. Dabei wird das Dienstplanmodell des Teams gesetzt (Rotation und Block → `rotation`, Pool → `pool`; Eintrag im Audit-Protokoll) und der Dienstplan geschrieben. Der Wechsel ist nur möglich, solange das Team noch keine Dienste hat oder bereits dieses Modell nutzt. Bereits gespeicherte Dienste im Zieljahr werden nie überschrieben. Die manuelle Modellwahl in der Verwaltung bleibt zusätzlich bestehen.

**API:** `POST /api/v1/team/year-planning/preview` und `.../commit` sowie `GET .../operational-conflicts` akzeptieren den Parameter `model` (`rotation`, `block`, `pool`; Standard `block`) sowie optional `employee_ids` (Liste der beteiligten Mitarbeiter-IDs; ohne Angabe nehmen alle teil).
