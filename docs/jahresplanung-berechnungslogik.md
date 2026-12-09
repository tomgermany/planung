# Jahresplanung: Berechnungs- und Bewertungslogik

**Status:** Entwicklungs- und Testgrundlage, keine Produktivfreigabe.  
**Geltungsbereich:** Rotationsteam mit sechs Rotationsplätzen; Jahresvorschau und Übernahme durch die Teamleitung.

## 1. Dienstblöcke und Abdeckung

Jeder Kalendertag benötigt drei Dienste:

| Dienst | Tage | Uhrzeit |
|---|---|---|
| FD | Montag–Donnerstag | 06:00–14:00 |
| SD | Montag–Donnerstag | 14:00–22:00 |
| ND | Montag–Donnerstag | 22:00–06:00 am Folgetag |
| FD-WE | Freitag–Sonntag | 06:00–14:00 |
| SD-WE | Freitag–Sonntag | 14:00–22:00 |
| ND-WE | Freitag–Sonntag | 22:00–06:00 am Folgetag |

Der ND-WE-Block umfasst drei Nächte: Freitag auf Samstag, Samstag auf Sonntag und Sonntag auf Montag. Die letzte Nacht endet am Montag um 06:00 Uhr.

Ein Werktagsblock umfasst vier aufeinanderfolgende Dienste; ein Wochenendblock umfasst drei. Wochenendblöcke werden nicht geteilt. Die automatische Suche tauscht vollständige Blöcke. Vier-Tages-Blöcke werden in dieser Version nicht automatisch geteilt; eine notwendige Sonderaufteilung bleibt eine manuelle Entscheidung der Teamleitung.

Damit entstehen in einer vollständigen Sechs-Wochen-Periode 18 Werktagsblöcke und 18 Wochenendblöcke. Die Belastung beträgt 72 Werktags-Diensttage plus 54 Wochenend-Diensttage, insgesamt 126 Belastungseinheiten.

## 2. Belastung und Vertragsanteile

Für die Belastungsverteilung zählt jeder tatsächlich zugeordnete Diensttag als eine Einheit:

- FD = 1 Belastungseinheit
- SD = 1 Belastungseinheit
- ND = 1 Belastungseinheit

Die Dauer oder die spätere Stundenanrechnung verändert diese Zählung nicht. Insbesondere zählt ein Nachtdienst für die Belastungsverteilung vollständig wie ein Früh- oder Spätdienst.

Der Zielanteil eines Mitarbeiters wird aus seinem vertraglichen Stundenanteil berechnet:

`Zielbelastung = alle Belastungseinheiten × individuelle Vertragsstunden / Vertragsstunden des gesamten Teams`

Beispiel für 126 Einheiten und 184 Wochenstunden im Team:

| Rotationsplatz | Wochenstunden | Rechnerischer Zielwert |
|---|---:|---:|
| A | 40 | 27,39 |
| B | 40 | 27,39 |
| C | 32 | 21,91 |
| D | 32 | 21,91 |
| E | 20 | 13,70 |
| F | 20 | 13,70 |

Die Werte sind Zielgrößen, keine starren Zuteilungsgrenzen. Abweichungen können sinnvoll sein, wenn dadurch Ruhezeiten, freie Wochenenden oder die Abdeckung verbessert werden. Der Generator sucht die kleinste Gesamtabweichung zwischen tatsächlicher und proportionaler Belastung.

## 3. Ruhezeiten und Abwesenheiten

Die Regeln werden geprüft, aber nicht als unerreichbare Perfektionsbedingung verwendet:

- Nach einer Nachtdienstrunde müssen mindestens zwei vollständige Kalendertage ohne Dienst liegen. Der Morgen nach der letzten Nachtschicht zählt nicht als freier Tag.
- Nach Früh- und Spätdiensten muss mindestens ein vollständiger Kalendertag frei sein. Zwei freie Tage sind eine bevorzugte, nachrangige Verbesserung.
- Feste Abwesenheiten sollen möglichst nicht mit einem Dienst kollidieren.
- Vorläufige Abwesenheiten werden je nach Auswahl entweder als Planungshindernis behandelt oder als gesonderte Warnung angezeigt.

Eine Ruhezeit- oder Abwesenheitsverletzung wird als Konflikt in der Vorschau dokumentiert. Sie verhindert nicht automatisch die Erzeugung oder Übernahme des Vorschlags. Die Teamleitung prüft die Hinweise und entscheidet, welche Änderungen manuell erforderlich sind.

## 4. Freie Wochenenden

Ein Wochenendblock umfasst Freitag, Samstag und Sonntag. Ein Wochenende gilt vollständig frei, wenn keinem dieser drei Tage ein Dienst zugeordnet ist.

Mindestgrenze sind zwei vollständig freie Wochenenden je Mitarbeiter und vollständigem Sechs-Wochen-Zyklus. Die automatische Suche akzeptiert keinen Blocktausch, der diese Grenze unterschreitet. Zusätzlich soll die Zahl der gearbeiteten Wochenenden zwischen den Mitarbeitern möglichst ausgewogen sein. Die Wochenendbewertung darf die höher priorisierte Belastungsverteilung und die Ruhezeitprüfung nicht überstimmen.

Da ein vollständiger Wochenendblock nicht geteilt wird, gibt es in diesem Modell keine automatische Teilfreistellung einzelner Tage innerhalb eines zugeordneten Wochenendblocks.

## 5. Verteilung der Dienstfamilien

Erst nach Belastung, Abwesenheiten, Ruhezeiten und Wochenendverteilung wird die Zahl der Früh-, Spät- und Nachtdiensttage je Mitarbeiter möglichst ausgeglichen. Für diesen Vergleich zählt jeder einzelne Diensttag. Die ND-Stundengutschrift wird hier nicht verwendet.

## 6. Stundenkonto

Die Stundenbewertung ist das letzte Optimierungsziel:

- Früh- und Spätdienste werden mit ihrer vollen Dauer von acht Stunden berücksichtigt.
- Nachtdienste werden mit dem teamweit eingestellten Anrechnungsprozentsatz gutgeschrieben (Standard: 12,5 %, also eine Stunde je achtstündigem Nachtdienst).
- Für Überschneidungen und Ruhezeiten zählt dagegen immer die volle tatsächliche Dienstspanne.

Die Berechnung des Stundenkontos ist eine Planungsgröße. Sie ersetzt keine abschließende arbeitsrechtliche oder lohnabrechnungstechnische Bewertung von Urlaub, Krankheit, Fortbildung oder anderen Abwesenheiten.

## 7. Technische Bewertungsreihenfolge

Die Vergleichsfunktion verwendet eine lexikografische Reihenfolge. Das bedeutet: Ein besseres Ergebnis in einem nachrangigen Kriterium kann ein schlechteres Ergebnis in einem vorrangigen Kriterium nicht ausgleichen.

1. Abweichung der tatsächlichen Belastung von den proportionalen Vertragszielen minimieren.
2. Konflikte mit festen Abwesenheiten minimieren.
3. Verletzungen der zwei vollständigen freien Tage nach Nachtdienst minimieren.
4. Verletzungen der Mindestfreizeit nach Früh- und Spätdienst minimieren.
5. Fälle reduzieren, in denen nach Früh- oder Spätdienst nur ein statt bevorzugt zwei freie Tage liegen.
6. Fehlende Mindestzahl vollständig freier Wochenenden im Sechs-Wochen-Zyklus reduzieren.
7. Zahl der gearbeiteten Wochenenden zwischen den Mitarbeitern ausgleichen.
8. Früh-, Spät- und Nachtdiensttage möglichst gleichmäßig verteilen.
9. Abweichung des angerechneten Stundenkontos von den Sollstunden minimieren.

Die Mindestgrenze von zwei freien Wochenenden wird als Zulässigkeitsprüfung vor jedem Blocktausch geschützt. Unter den zulässigen Varianten werden die sechs möglichen Startphasen der Sechs-Wochen-Matrix verglichen. Anschließend versucht eine lokale Suche, durch Tausch vollständiger Blöcke innerhalb derselben Planwoche das Ergebnis zu verbessern. Die Suche ist bewusst begrenzt, damit sie auch auf einfachem PHP-Webhosting ausführbar bleibt. Sie garantiert kein mathematisches Optimum.

## 8. Rolle der Teamleitung und Übernahme

Der Generator ist ein Entscheidungshilfsmittel. Er soll eine möglichst gute Ausgangsplanung liefern und die Teamleitung von Routinearbeit entlasten. Er kann nicht jeden betrieblichen Einzelfall und jede persönliche oder organisatorische Besonderheit automatisch lösen.

Die Teamleitung erhält deshalb:
- die erzeugte Dienstplanung,
- eine Übersicht der Belastungs- und Stundenverteilung,
- die Zahl freier und teilweise freier Wochenenden,
- eine Liste erkannter Abwesenheits- und Ruhezeitkonflikte,
- alternative Startphasen der Matrix.

Die Teamleitung kann den Vorschlag nach Prüfung ausdrücklich übernehmen und Konflikte anschließend manuell korrigieren. Technische Schutzprüfungen bleiben bestehen: Im Zieljahr dürfen noch keine Dienste gespeichert sein, für alle sechs Rotationsmitglieder müssen Vertragsdaten vorliegen und die vertragliche Gesamtkapazität muss ausreichen. Bestehende Dienste werden niemals überschrieben.

## 9. Bekannte Grenzen dieser Version

- Die automatische Optimierung tauscht vollständige Blöcke; eine automatische Teilung eines Vier-Tages-Blocks ist noch nicht implementiert.
- Die lokale Suche mit einem Optimierungsdurchlauf ist eine pragmatische Heuristik und findet nicht zwingend die bestmögliche Lösung.
- Die Teamleitung bleibt für die abschließende fachliche Prüfung und manuelle Korrektur verantwortlich.
- Die arbeitsrechtliche Bewertung der Sollstunden-Gutschrift bei Abwesenheiten ist noch nicht abschließend festgelegt.
