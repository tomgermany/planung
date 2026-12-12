# Fachkonzept – Dienstplanung und Jahresrotation

Dieses Dokument bündelt die fachlichen Anforderungen, die Bewertungslogik der Jahresplanung und die konkreten Regeln einzelner Planungsmodelle. Modellbezogene Details gelten nur für das jeweils bezeichnete Modell und dürfen nicht als allgemeine Einschränkung der gesamten Jahresplanung verstanden werden. Die Teamleitung bleibt für die abschließende fachliche Prüfung verantwortlich.

## Aktueller Stand der Jahresplanung (12.12.2026)

Die Anwendung bietet vier berechenbare Planungsvarianten: **zwei Rotationsmodelle, ein Blockmodell und ein Poolmodell**. Jedes dieser Modelle kann in der Jahresplanung unabhängig vom aktuell eingestellten Teammodell berechnet werden. Die Vorschau zeigt die Bewertung, die Verteilung und erkannte Kollisionen. Die Teamleitung kann anschließend das gewünschte berechnete Modell auswählen und in den Dienstplan übernehmen.

Die Jahresplanung ist daher ausdrücklich **nicht auf Rotationsteams beschränkt**. Die Auswahl der beteiligten Mitarbeiter und die jeweiligen Voraussetzungen richten sich nach dem gewählten Modell.

Der Generator darf bei fachlichen Kollisionen nicht einfach abbrechen und dadurch das gesamte Ergebnis verwerfen. Er soll einen bestmöglichen, auswertbaren Vorschlag erzeugen und Kollisionen mit Datum und nachvollziehbarem Hinweis ausweisen. Dazu gehören insbesondere Konflikte mit Abwesenheiten, Ruhezeiten, fehlender Besetzung oder erforderlichem Ersatz. Die Teamleitung bewertet diese Hinweise und entscheidet über die Übernahme und anschließende Korrekturen. Ein Konflikt darf dabei weder verschwiegen noch als regelkonforme Besetzung dargestellt werden.

Die vier Varianten sind unterschiedliche Berechnungswege, keine vier getrennten Anwendungen. Eine erfolgreiche Übernahme schreibt den ausgewählten Vorschlag als normalen Dienstplan. Vorhandene Dienste dürfen nicht stillschweigend überschrieben werden; technische Schutzprüfungen und fachliche Planungskonflikte sind getrennt zu behandeln.

## Fachliche Anforderungen

**Status:** Fachlicher Anforderungskatalog mit Umsetzungsabgleich  
**Stand:** 07.12.2026  
**Ziel:** Gemeinsame Grundlage für Fachkonzept, Architektur und weitere Entwicklung

### 1. Ziel und Gegenstand

Entwickelt wird eine Webanwendung zur Planung, Veröffentlichung und Verwaltung des Dienstplans eines Teams. Die Webanwendung wird zuerst entwickelt. Eine spätere Smartphone-App für Android und iOS soll dieselbe API und Datenbasis verwenden.

Dieses Dokument unterscheidet zwischen fachlichen Zielanforderungen und dem aktuell tatsächlich implementierten Stand. Eine beschriebene Zielanforderung ist nicht automatisch bereits umgesetzt.

### 2. Grundlegende Rahmenbedingungen

- Dienstbetrieb an sieben Wochentagen einschließlich Wochenenden und Feiertagen.
- Abdeckung von 24 Stunden täglich.
- Mindestbesetzung von mindestens einer Person.
- Flexible Einteilung weiterer Mitarbeiter.
- Unterschiedliche vertragliche Arbeitszeitumfänge.
- Vorausplanung mehrerer Monate.
- Schichtvorlagen mit individuell änderbaren Zeiten.

**Aktuell umgesetzt:** Monatskalender, zentrale Speicherung von Diensten, Nachtdienste über Mitternacht und minutengenaue Besetzungsprüfung. Eine vollständige arbeitszeitrechtliche Prüfung, Feiertagslogik und verbindliche Veröffentlichung sind noch nicht abgeschlossen.

### 3. Benutzerrollen und Berechtigungen

#### 3.1 Mitarbeiter

Zielanforderungen:
- veröffentlichte Dienstpläne einsehen;
- eigene Dienste und Monatsübersichten einsehen;
- Frei-Anträge stellen;
- Schichttausche vorschlagen und bestätigen;
- Status eigener Anträge und Tausche verfolgen.

**Aktuell umgesetzt:** Anmeldung, Kontoeinstellungen, persönlicher Kalender, Übernahme offener Dienste im Poolmodell, Frei-Anträge und Diensttausch. Urlaub, Fortbildung, Blocktage und allgemeine Änderungsanträge sind noch nicht umgesetzt.

#### 3.2 Teamleitung

Mehrere Personen können die Rolle `team_lead` besitzen. Jede Teamleitung nutzt ein eigenes Konto.

**Aktuell umgesetzt:** Teams anlegen und teambezogen verwalten, Dienstplanmodell festlegen, Teammitglieder verwalten, Dienste eintragen/löschen, Kalenderfarben pflegen, Monatsstatus setzen, Vertragssollstunden pflegen, Frei-Anträge entscheiden, beidseitig bestätigte Tausche umsetzen sowie Rotations- und Pooljahrespläne erzeugen.

#### 3.3 Technische Administration

Es gibt derzeit keine separate globale Superadmin-Rolle in der Anwendung. Die technische Administration von Webspace und Datenbank ist von den Teamrollen getrennt.

### 4. Schichtmodelle und Dienstplanung

Schichtvorlagen enthalten Kürzel, Bezeichnung, Beginn und Ende. Die Uhrzeiten eines konkreten Dienstes können nach Auswahl einer Vorlage angepasst werden.

**Aktuell umgesetzt:** Für die Jahresplanung stehen vier berechenbare Varianten bereit: zwei Rotationsmodelle, ein Blockmodell und ein Poolmodell. Jedes Modell kann unabhängig vom gespeicherten Teammodell in der Vorschau berechnet, bewertet, ausgewählt und übernommen werden. Die beiden Rotationsmodelle verwenden rotationsbasierte Zuteilungen; das Blockmodell berechnet Dienste anhand seiner Blockregeln; das Poolmodell erzeugt offene Dienste ohne feste Mitarbeiterzuordnung. Die konkrete Teilnehmerauswahl und die Voraussetzungen hängen vom jeweiligen Modell ab. Im Poolmodell können Mitarbeiter offene Dienste selbst übernehmen; die Teamleitung kann Dienste zuweisen oder Übernahmen wieder aufheben. Dienstart-Vorlagen und individuelle Vorlageneinstellungen liegen weiterhin lokal im Browser und werden nicht automatisch zwischen Geräten synchronisiert. Dienstzeiten und Poolstatus werden zentral in der konfigurierten Datenbank gespeichert. Die konkrete Sechs-Wochen-Matrix für das entsprechende Rotationsmodell ist weiter unten in diesem Dokument beschrieben.

Dienste über Mitternacht werden im Kalender auf Start- und Folgetag dargestellt. Die Stundenberechnung berücksichtigt Monatsgrenzen.

### 5. Besetzung und Arbeitszeit

Die Mindestbesetzung beträgt mindestens eine Person. Die Anwendung zeigt fehlende Zeiträume in einer kalenderbasierten Besetzungsprüfung.

**Aktuell umgesetzt:** Minutengenaue Lückenprüfung und Kalenderdarstellung der offenen Zeiträume. Die Prüfung ersetzt keine arbeitszeitrechtliche Bewertung und berücksichtigt nicht alle gesetzlichen, tariflichen, Pausen-, Ruhezeit- und Feiertagsregeln.

**Aktuell umgesetzt:** Ein Jahresmonitoring lädt die zwölf Monatspläne und stellt vier grafische Balkenübersichten (Dienste gesamt, Nachtdienste, vollständig freie Wochenenden und Verteilung der Dienststunden pro Woche) sowie drei Detailtabellen für jedes Quartal und die Jahressumme dar: Dienstbelastung nach Früh/Spät/Nacht/sonstige, Wochenendbelastung nach Dienstart einschließlich vollständig und teilweise freier Wochenenden sowie das Planungs-Stundenkonto (Soll, angerechnete Iststunden, Differenz).

Die Dienstbelastung zählt jeden Diensttag genau einmal. Im aktuellen Rotationsmodell umfassen Werktagsblöcke Montag bis Donnerstag und Wochenendblöcke Freitag bis Sonntag. Ein Wochenende ist vollständig frei, wenn an keinem dieser drei Tage ein Dienstblock zugeordnet ist. Ältere, vor der Umstellung gespeicherte Freitagnächte können in historischen Plänen weiterhin als ND erscheinen; neue Rotationspläne verwenden dafür ND-WE.

Vertragliche Sollstunden werden zentral in MySQL je Teammitglied mit Gültig-ab-Monat-Historie gespeichert. Wochenstunden werden als Hundertstelstunden gespeichert; die Monatsberechnung verwendet Wochenstunden × 52 ÷ 12 ohne vorzeitige Rundung. Alternativ kann ein festes Monatssoll hinterlegt werden. Nur das Planungs-Stundenkonto berücksichtigt die konfigurierte Nachtdienst-Anrechnung (standardmäßig 12,5 %); Dienstanzahl und Belastungsbewertung bleiben davon unberührt. Die Auswertung ist kein integriertes Arbeitszeitkonto und keine verbindliche Arbeitszeitabrechnung; tatsächliche Einsätze während Nachtbereitschaften werden nicht erfasst.

### 6. Monatsstatus und Veröffentlichung

Der Monatsstatus wird je Team und Kalendermonat getrennt geführt:
- Entwurf;
- Bearbeitung;
- Fertig.

**Aktuell umgesetzt:** Speicherung des Monatsstatus in MySQL und Änderung durch die Teamleitung. Genehmigte Frei-Anträge und umgesetzte Tausche setzen betroffene Monate automatisch auf Bearbeitung.

Der Status ist eine organisatorische Kennzeichnung. Eine vollständige Veröffentlichungshistorie, elektronische Freigabe oder rechtlich verbindliche Zustellung ist damit nicht verbunden.

### 7. Frei-Anträge

**Aktuell umgesetzt:** Mitarbeiter beantragen Frei für einen eigenen Dienst. Der Dienst bleibt bis zur Entscheidung bestehen. Die Teamleitung genehmigt oder lehnt ab. Bei Genehmigung wird der Dienst entfernt und der Monat auf Bearbeitung gesetzt; bei Ablehnung bleibt der Dienst bestehen. Abgelehnte Anträge bleiben für den Mitarbeiter sichtbar und können erneut beantragt werden, ohne die Historie zu löschen.

### 8. Schichttausch

Der fachlich vereinbarte Ablauf lautet:
1. Mitarbeiter A bietet einen eigenen Dienst gegen einen konkreten Dienst von Mitarbeiter B an.
2. B nimmt an oder lehnt ab.
3. Bei Ablehnung bleibt die Historie erhalten.
4. Bei Annahme erhält die Teamleitung einen Hinweis.
5. Die Teamleitung übernimmt den bestätigten Tausch administrativ in den Dienstplan.

**Aktuell umgesetzt:** Dieser Ablauf ist einschließlich erneuter Konfliktprüfung und transaktionaler Umsetzung serverseitig implementiert. Die Teamleitung genehmigt den Tausch nicht, sondern führt die Vereinbarung beider Mitarbeiter aus.

### 9. Abwesenheiten und Blocktage

Mehrtägige Abwesenheiten können durch die Teamleitung erfasst werden. Die Jahresplanung berücksichtigt feste und – je nach Vorschauoption – vorläufige Abwesenheiten. Mitarbeiterseitige Abwesenheitsanträge und persönliche Blocktage sind nicht umgesetzt.

Blocktage sollen nicht mit genehmigtem Urlaub gleichgesetzt werden. Anzahl, Vorlaufzeit und Änderungsregeln müssen fachlich noch festgelegt werden.

### 10. Benachrichtigungen

**Aktuell umgesetzt:** Tausch- und Antragsinformationen werden in der Anwendung angezeigt. Tauschübersichten aktualisieren sich bei geöffneter Anwendung ungefähr alle 30 Sekunden.

Optionale Push-Benachrichtigungen über ntfy sind serverseitig je Team konfigurierbar. Automatische E-Mail-Benachrichtigungen und ein unabhängiger Benachrichtigungskanal für administrative Zugriffe sind nicht umgesetzt.

### 11. Audit und Nachvollziehbarkeit

Die Anwendung speichert Audit-Ereignisse zu wesentlichen Aktionen, darunter Dienste, Mitarbeiterverwaltung, Frei-Anträge, Tauschvorgänge und Rotation. Identitäts-Schnappschüsse ermöglichen eine Zuordnung auch nach Kontolöschung.

**Einschränkung:** Die Audit-Tabelle ist nicht manipulationsgeschützt und nicht unabhängig gesichert. Sie ist derzeit kein revisionssicherer Nachweis.

### 12. Sicherheit und Datenschutz

Verbindliches Betriebsmodell: Manitu wird als vertrauenswürdiger, vertraglich gebundener Hosting-Anbieter behandelt. Vor Produktivbetrieb sind AVV nach Art. 28 DSGVO, TOM, Hostingbedingungen und Backup-Regelungen zu prüfen. Eine Ende-zu-Ende-Verschlüsselung mit dem Ziel, den Hoster technisch vom Klartext auszuschließen, ist ausdrücklich kein Projektziel.

HTTPS, Argon2id-Passwort-Hashing, serverseitige Sitzungen, CSRF-Schutz und Login-Rate-Limiting sind im Entwicklungsstand vorhanden. Gezielte Rollen- und Objektberechtigungstests für Services und HTTP-API sowie MySQL- und Parallelzugriffstests sind vorhanden. Eine vollständige Prüfung sämtlicher API-Routen und Grenzfälle, unabhängige Audit-Sicherung, sichere Wiederherstellung und unabhängiger Sicherheitsreview sind noch offen.

Dienstplandaten werden serverseitig verarbeitet und in der konfigurierten Datenbank gespeichert (MySQL/MariaDB für die bestehende Manitu-Working-Installation; zusätzlich SQLite-Unterstützung). Erforderlich bleiben angemessener Schutz der gespeicherten Daten und Backups, restriktive Berechtigungen, Protokollierung, Aufbewahrungs- und Löschregeln. Bis zur Produktivfreigabe ausschließlich synthetische Testdaten verwenden.

### 13. Plattform und technische Leitlinien

- Zuerst responsive Webanwendung.
- PHP-Backend und MySQL auf dem Manitu-Hosting.
- JavaScript-Frontend ohne Node.js-Laufzeit auf dem Webserver.
- Native Android- und iOS-Apps verwenden dieselbe zentrale API; Windows nutzt den Browser. Keine Windows-EXE oder Desktopinstallation.
- Serverseitige Berechtigungsprüfung ist verpflichtend.
- Keine selbst entwickelten kryptografischen Verfahren.
- Automatisierte Tests und nachvollziehbare Änderungen.

### 14. Noch offene fachliche und technische Entscheidungen

1. Regeln für Pausen, Ruhezeiten, maximale Arbeitszeiten und Feiertage.
2. Verbindliche Monatsstundenberechnung bei Teilzeit, Eintritt/Austritt und Abwesenheiten.
3. Anzahl und Vorlaufzeit persönlicher Blocktage.
4. Genehmigungs- und Abbildungsregeln für Urlaub und Fortbildung.
5. Vollständige Veröffentlichung und Benachrichtigung.
6. Externes Arbeitszeitkonto und Erfassung tatsächlicher Nachtbereitschaftseinsätze.
7. Backup-, Wiederherstellungs- und Speicherschutzkonzept.
8. Unabhängige Audit-Sicherung und Benachrichtigung.
9. Aufbewahrungsfristen und Löschung.
10. Native Android- und iOS-Apps als Clients derselben PHP-API; Windows-Zugang ausschließlich über den Browser.

---

**Leitprinzip:** Die fachlichen Regeln und Berechtigungen müssen zentral und nachvollziehbar umgesetzt werden. Die Weboberfläche und spätere Apps sind unterschiedliche Zugänge zu derselben Anwendung. Der aktuelle Entwicklungsstand ist keine Produktivfreigabe.


### Plattform- und Hostingentscheidung

Die Browseranwendung bleibt der vollständige, installationsfreie Zugang. Native Apps für Android und iOS sind als spätere Clients vorgesehen und greifen auf dieselbe PHP-API und dieselbe MySQL-Datenbank zu. Für Windows wird keine EXE und keine installierbare Desktop-Anwendung entwickelt; Windows-Nutzer verwenden den Browser. Fachlogik und Berechtigungen werden ausschließlich zentral im PHP-Backend durchgesetzt.

Manitu wird als vertrauenswürdiger, vertraglich gebundener Hosting-Anbieter betrachtet. Vor Produktivbetrieb sind AVV nach Art. 28 DSGVO, TOM, Hostingbedingungen sowie Speicher- und Backup-Regelungen zu prüfen. Eine Ende-zu-Ende-Verschlüsselung mit dem Ziel, den Hoster technisch vom Klartext auszuschließen, ist kein Projektziel. Das entbindet nicht von HTTPS, sicherer Speicherung, restriktiven Berechtigungen, Protokollierung und unabhängiger Sicherheitsprüfung.

---

## Modellbezogene Berechnungs- und Bewertungslogik: Sechs-Wochen-Rotation

**Status:** Entwicklungs- und Testgrundlage, keine Produktivfreigabe.  
**Geltungsbereich:** Die folgenden konkreten Matrix-, Block- und Wochenenddetails beschreiben das hier dokumentierte Sechs-Wochen-Rotationsmodell. Sie sind nicht auf die anderen drei Planungsvarianten zu übertragen.

### 1. Dienstblöcke und Abdeckung (Sechs-Wochen-Rotationsmodell)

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

### 2. Belastung und Vertragsanteile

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

### 3. Ruhezeiten und Abwesenheiten

Die Regeln werden geprüft und als Ziel- bzw. Konfliktkriterien bewertet. Wenn eine vollständig regelkonforme Besetzung nicht möglich ist, muss der Generator dennoch einen auswertbaren Vorschlag liefern und die Kollisionen sichtbar machen:

- Nach einer Nachtdienstrunde müssen mindestens zwei vollständige Kalendertage ohne Dienst liegen. Der Morgen nach der letzten Nachtschicht zählt nicht als freier Tag.
- Nach Früh- und Spätdiensten muss mindestens ein vollständiger Kalendertag frei sein. Zwei freie Tage sind eine bevorzugte, nachrangige Verbesserung.
- Feste Abwesenheiten sollen möglichst nicht mit einem Dienst kollidieren.
- Vorläufige Abwesenheiten werden je nach Auswahl entweder als Planungshindernis behandelt oder als gesonderte Warnung angezeigt.

Eine Ruhezeit- oder Abwesenheitsverletzung wird als Konflikt in der Vorschau dokumentiert. Sie darf nicht zum pauschalen Abbruch der Berechnung führen. Die Teamleitung prüft die Hinweise und entscheidet, welche Änderungen vor oder nach der Übernahme manuell erforderlich sind. Die Übernahme macht einen ausgewiesenen Konflikt nicht automatisch regelkonform.

### 4. Freie Wochenenden

Ein Wochenendblock umfasst Freitag, Samstag und Sonntag. Ein Wochenende gilt vollständig frei, wenn keinem dieser drei Tage ein Dienst zugeordnet ist.

Mindestgrenze sind zwei vollständig freie Wochenenden je Mitarbeiter und vollständigem Sechs-Wochen-Zyklus. Die automatische Suche akzeptiert keinen Blocktausch, der diese Grenze unterschreitet. Zusätzlich soll die Zahl der gearbeiteten Wochenenden zwischen den Mitarbeitern möglichst ausgewogen sein. Die Wochenendbewertung darf die höher priorisierte Belastungsverteilung und die Ruhezeitprüfung nicht überstimmen.

Da ein vollständiger Wochenendblock nicht geteilt wird, gibt es in diesem Modell keine automatische Teilfreistellung einzelner Tage innerhalb eines zugeordneten Wochenendblocks.

### 5. Verteilung der Dienstfamilien

Erst nach Belastung, Abwesenheiten, Ruhezeiten und Wochenendverteilung wird die Zahl der Früh-, Spät- und Nachtdiensttage je Mitarbeiter möglichst ausgeglichen. Für diesen Vergleich zählt jeder einzelne Diensttag. Die ND-Stundengutschrift wird hier nicht verwendet.

### 6. Stundenkonto

Die Stundenbewertung ist das letzte Optimierungsziel:

- Früh- und Spätdienste werden mit ihrer vollen Dauer von acht Stunden berücksichtigt.
- Nachtdienste werden mit dem teamweit eingestellten Anrechnungsprozentsatz gutgeschrieben (Standard: 12,5 %, also eine Stunde je achtstündigem Nachtdienst).
- Für Überschneidungen und Ruhezeiten zählt dagegen immer die volle tatsächliche Dienstspanne.

Die Berechnung des Stundenkontos ist eine Planungsgröße. Sie ersetzt keine abschließende arbeitsrechtliche oder lohnabrechnungstechnische Bewertung von Urlaub, Krankheit, Fortbildung oder anderen Abwesenheiten.

### 7. Technische Bewertungsreihenfolge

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

### 8. Rolle der Teamleitung und Übernahme

Der Generator ist ein Entscheidungshilfsmittel. Er soll eine möglichst gute Ausgangsplanung liefern und die Teamleitung von Routinearbeit entlasten. Er kann nicht jeden betrieblichen Einzelfall und jede persönliche oder organisatorische Besonderheit automatisch lösen.

Die Teamleitung erhält deshalb:
- die erzeugte Dienstplanung,
- eine Übersicht der Belastungs- und Stundenverteilung,
- die Zahl freier und teilweise freier Wochenenden,
- eine Liste erkannter Abwesenheits- und Ruhezeitkonflikte,
- alternative Startphasen der Matrix.

Die Teamleitung kann das ausgewählte Modell nach Prüfung ausdrücklich übernehmen und Konflikte anschließend manuell korrigieren. Technische Schutzprüfungen bleiben bestehen: Die für das Modell erforderlichen Stammdaten müssen vorliegen, eine Vorschau muss unverändert sein und vorhandene Dienste dürfen nicht stillschweigend überschrieben werden. Die konkreten Voraussetzungen unterscheiden sich je Modell.

### 9. Bekannte Grenzen dieser Version

- Die automatische Optimierung tauscht vollständige Blöcke; eine automatische Teilung eines Vier-Tages-Blocks ist noch nicht implementiert.
- Die lokale Suche mit einem Optimierungsdurchlauf ist eine pragmatische Heuristik und findet nicht zwingend die bestmögliche Lösung.
- Die Teamleitung bleibt für die abschließende fachliche Prüfung und manuelle Korrektur verantwortlich.
- Die arbeitsrechtliche Bewertung der Sollstunden-Gutschrift bei Abwesenheiten ist noch nicht abschließend festgelegt.

---

## Konkrete Sechs-Wochen-Matrix und Jahresbeginn 2027

**Geltungsbereich:** Sechs feste Rotationsplätze des hier beschriebenen Rotationsmodells. Eine Teamleitung kann zugleich als Mitarbeiterin oder Mitarbeiter Dienste übernehmen, sofern sie im jeweiligen Team als planbare Person geführt und für das Modell ausgewählt ist.

### 1. Sechs-Wochen-Matrix

| Rotationsplatz | Woche 1 | Woche 2 | Woche 3 | Woche 4 | Woche 5 | Woche 6 |
|---|---|---|---|---|---|---|
| A | ND-WE | FD-WE | ND | FD | SD | SD-WE |
| B | FD-WE | ND | FD | SD | SD-WE | ND-WE |
| C | ND | FD | SD | SD-WE | ND-WE | FD-WE |
| D | FD | SD | SD-WE | ND-WE | FD-WE | ND |
| E | SD | SD-WE | ND-WE | FD-WE | ND | FD |
| F | SD-WE | ND-WE | FD-WE | ND | FD | SD |

Jede Woche enthält jede der sechs Blockarten genau einmal. Jeder Rotationsplatz durchläuft innerhalb von sechs Wochen jede Blockart genau einmal. Die Matrix ist im Backend in src/Services/YearPlanningRules.php hinterlegt und durch tests/year-planning-rules.php geprüft.

### 2. Schichtblöcke

| Kürzel | Wochentage | Zeit | Umfang |
|---|---|---|---:|
| FD | Montag–Donnerstag | 06:00–14:00 | 4 Tage |
| SD | Montag–Donnerstag | 14:00–22:00 | 4 Tage |
| ND | Montag–Donnerstag | 22:00–06:00 Folgetag | 4 Nächte |
| FD-WE | Freitag–Sonntag | 06:00–14:00 | 3 Tage |
| SD-WE | Freitag–Sonntag | 14:00–22:00 | 3 Tage |
| ND-WE | Freitag–Sonntag | 22:00–06:00 Folgetag | 3 Nächte |

Der ND-WE-Block besteht aus Freitag auf Samstag, Samstag auf Sonntag und Sonntag auf Montag. Die letzte Nacht endet am Montag um 06:00 Uhr. Wochenendblöcke werden nicht geteilt. Vier-Tages-Blöcke werden vom automatischen Optimierer ebenfalls nicht geteilt; Sonderaufteilungen bleiben eine manuelle Entscheidung der Teamleitung.

### 3. Belastung und Ruhezeiten

Jeder Diensttag zählt als eine Belastungseinheit. Ein Nachtdienst zählt für die Belastungsverteilung genauso wie ein Früh- oder Spätdienst. Die prozentuale Nachtanrechnung wirkt ausschließlich auf das Planungs-Stundenkonto.

- Nach einem abgeschlossenen ND- oder ND-WE-Block sind mindestens zwei vollständige Kalendertage ohne Dienst erforderlich.
- Nach Früh- und Spätdienstblöcken ist mindestens ein vollständiger Kalendertag ohne Dienst erforderlich; zwei Tage sind bevorzugt.
- Der Morgen nach der letzten Nachtschicht ist kein freier Kalendertag.
- Abwesenheiten und erkannte Ruhezeitkonflikte werden in der Jahresvorschau ausgewiesen. Die Teamleitung prüft und korrigiert sie fachlich.

### 4. Sechs-Wochen-Umfang

Eine vollständige Sechs-Wochen-Periode enthält 3 Werktagsblöcke × 4 Tage × 6 Wochen = 72 Diensttage und 3 Wochenendblöcke × 3 Tage × 6 Wochen = 54 Diensttage, insgesamt 126 Belastungseinheiten.

Die Rotation ist eine Ausgangsmatrix. Der Jahresplaner prüft sechs mögliche Startphasen und kann vollständige Blockzuordnungen tauschen, um die Belastung zu verbessern. Die Suche ist eine begrenzte Heuristik und garantiert kein mathematisches Optimum.

### 5. Kalenderbeginn 2027

- Rotationswoche 1 beginnt am Montag, 28.12.2026.
- Für das Kalenderjahr 2027 werden aus dieser ersten Woche nur Freitag, 01.01., bis Sonntag, 03.01., erzeugt.
- Ab Montag, 04.01.2027, wird die zweite Tabellenzeile als vollständige Kalenderwoche umgesetzt.
- Danach wiederholt sich die Sechs-Wochen-Matrix bis zum 31.12.2027.
- Es werden nur Dienste mit Datum im Kalenderjahr 2027 angelegt. Der Dezember 2026 bleibt unberührt.

### 6. Erzeugung und Übernahme

Die Übernahme erfolgt serverseitig transaktional. Dienste werden den ausgewählten Benutzerkonten zugeordnet; die Teamleitung wird als ausführende Person protokolliert. Bereits gespeicherte Dienste dürfen nicht überschrieben werden. Wenn der Zielzeitraum bereits Dienste enthält, muss die Anwendung dies als technische Übernahmevoraussetzung kenntlich machen; der Generator darf fachliche Kollisionen innerhalb eines berechneten Vorschlags nicht mit einem pauschalen Abbruch verwechseln.

Die Vorschau speichert noch keine Dienste. Konflikte sind kein generelles Übernahmeverbot: Die Teamleitung kann den Vorschlag nach Prüfung ausdrücklich übernehmen und anschließend manuell korrigieren. Technische Schutzprüfungen wie ausreichende Gesamtkapazität, vollständige Vertragsdaten und unveränderte Vorschau bleiben bestehen.

### 7. Abgrenzung zum Poolmodell

Dieses Dokument beschreibt ausschließlich das Rotationsmodell. Poolteams verwenden stattdessen den Jahres-Poolplan unter Verwaltung → Dienstplan – Vorlagen. Dort werden offene Dienste für das gewählte Kalenderjahr bereitgestellt und können von Mitarbeitern übernommen oder von der Teamleitung zugewiesen.
