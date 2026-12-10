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

BlockRosterGenerator verwendet eine deterministische Beam Search über Tagesbelegungen. Pro Tag wird zunächst eine regelkonforme Besetzung mit je einer unterschiedlichen Person für Früh, Spät und Nacht gesucht. Laufende 2-/4-Tage-Blöcke werden nicht freiwillig verkürzt.

Wenn keine vollständige regelkonforme Tagesbesetzung möglich ist, erzeugt die Suche eine bestmögliche Teilbelegung. Nicht besetzbare Dienstpositionen bleiben ohne Mitarbeiter offen; sie werden in der Vorschau einzeln als Kollisionen mit Datum, Dienstfamilie und Konflikthinweis ausgegeben. Es werden keine Mitarbeiter entgegen ihrer Abwesenheit oder Ruhezeit zugewiesen, nur um eine scheinbar vollständige Besetzung zu erzeugen. Die Teamleitung kann den Entwurf trotzdem übernehmen und die offenen Dienste anschließend manuell klären. Im Kalender erscheinen sie als „Offen“.

Die Vorschau bleibt schreibfrei. Erst commit() übernimmt die bestätigte Vorschau nach erneuter Berechnung und Prüfung des Vorschau-Hashes. Offene Positionen werden mit employee_user_id = NULL und dem Legacy-Schlüssel „open“ gespeichert. Es sind keine zusätzlichen Datenbanktabellen oder Migrationen erforderlich.

## Tests

- tests/block-planning-rules.php: Blocklängen, Übergangspräferenzen und Ruhezeiten.
- tests/block-roster-generator.php: Vollbesetzung, zweiwöchige feste Abwesenheit, Nachtdienst-Überschneidung und Block-/Ruhezeitregeln.
- Beide Tests laufen in GitHub Actions auf dem Branch viererBlock.
