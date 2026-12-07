# Handbuch für Teamleitungen

**Geltungsbereich:** Webanwendung im Entwicklungsstand auf dem Branch `finetuning`  
**Zielgruppe:** Benutzerkonten mit der Teamrolle `team_lead`

Teamleitungen haben zusätzlich zu den Mitarbeiterfunktionen Zugriff auf die Dienstplanung und die Verwaltungsseite. Es können mehrere Teamleitungen für ein Team eingerichtet werden. Jede Person meldet sich mit einem eigenen Konto an; gemeinsame Teamleiterkonten sind nicht vorgesehen.

## 1. Teams und Dienstplanmodell

Eine bestehende Teamleitung kann in der Verwaltung ein weiteres Team anlegen. Das neue Team wird zunächst ohne Dienstplanmodell angelegt. Anschließend kann die Teamleitung des neuen Teams unter **Verwaltung → Dienstplanmodell festlegen** zwischen diesen Varianten wählen:

- **Rotationsmodell:** feste Sechs-Wochen-Rotation mit Jahresvorlage.
- **Poolmodell:** offene Früh-, Spät- und Nachtdienste, die Mitarbeiter selbst übernehmen können.

Die Auswahl kann geändert werden, solange im Team noch kein Dienst gespeichert wurde. Sobald mindestens ein Dienst vorhanden ist, sperrt das Backend einen Modellwechsel. Bestehende Teams behalten ihr bereits festgelegtes Modell.

Die anlegende Teamleitung wird zunächst ebenfalls Teamleitung des neuen Teams. Sie kann als Vertretung im Team bleiben oder von einer anderen Teamleitung aus genau diesem Team entfernt werden. Dazu wird die neue Teamleitung als Mitglied mit Teamleiterrechten angelegt. Das Entfernen aus einem Team löscht kein Benutzerkonto, das noch anderen Teams angehört.

## 2. Anmeldung und Ansichten

Nach der Anmeldung öffnet sich die Teamleitungsansicht mit dem Monatskalender.

- **Eigener Dienstplan** wechselt in die persönliche Mitarbeiteransicht.
- **Zur Teamleitungsansicht** führt zurück zur Planungsoberfläche.
- **Verwaltung** öffnet die separate Verwaltungsseite.
- **Kontoeinstellungen** erlaubt die Änderung des eigenen Namens, der E-Mail-Adresse und optional des Passworts.

Die separate Verwaltungsseite ist zusätzlich serverseitig auf aktive Teamleiterrechte geschützt. Das Ausblenden eines Links in der Oberfläche ist nicht die eigentliche Zugriffskontrolle.

## Mehrtägige Abwesenheiten verwalten

Unter **Verwaltung → Mehrtägige Abwesenheiten** kannst du für jedes aktive Teammitglied einen zusammenhängenden Zeitraum eintragen. Das Ende ist einschließlich des letzten Abwesenheitstages zu verstehen. Der Abwesenheitsgrund ist ein freies Textfeld; feste Kategorien sind nicht vorgeschrieben. Beispiele sind Urlaub, Krankheit, Fortbildung, Kur/Reha, unbezahlter Urlaub, Sonderurlaub, Elternzeit oder sonstige Abwesenheit.

Optional kannst du eine interne Notiz hinterlegen. Grund und Notiz sind ausschließlich über die Teamleitungsverwaltung abrufbar. **Wichtiger Sicherheitshinweis:** Die Angaben werden derzeit wie die übrigen Fachdaten unverschlüsselt in MySQL gespeichert. Bis zur Umsetzung der Ende-zu-Ende-Verschlüsselung dürfen hier keine echten Krankheits- oder sonstigen sensiblen Beschäftigtendaten eingetragen werden. Der Abruf der vertraulichen Abwesenheitsliste und jede Änderung werden im Audit-Protokoll festgehalten; eine automatische Benachrichtigung des betroffenen Mitarbeiters ist noch nicht eingerichtet. Im gemeinsamen Dienstplan sehen Teamleitung und Beschäftigte auf jedem betroffenen Tag nur die Markierung **Abwesend: Name** in der Mitarbeiterfarbe.

Ein Eintrag kann nachträglich geändert oder gelöscht werden. Für denselben Mitarbeiter sind sich überschneidende Abwesenheitseinträge nicht zulässig. Eine Abwesenheit löscht keine bereits geplanten Dienste. Ein Dienst, der während einer Abwesenheit liegt, bleibt sichtbar, wird aber in der Besetzungsprüfung als Abwesenheitskonflikt markiert und nicht als verfügbare Besetzung gewertet. Im Poolmodell können Beschäftigte offene Dienste während einer eingetragenen Abwesenheit nicht selbst übernehmen. Die Teamleitung kann weiterhin bewusst einen Dienst zuweisen; der Konflikt bleibt dann sichtbar. Betroffene Monate, die bereits auf „Fertig“ standen, wechseln bei einer Änderung automatisch zurück auf „Bearbeitung“.

## 3. Monatskalender und Dienste eintragen

Der Kalender zeigt die zentral in MySQL gespeicherten Dienste des ausgewählten Monats. Änderungen stehen dadurch nach dem Neuladen auch auf anderen Geräten zur Verfügung.

Zum Eintragen eines Dienstes:

1. Wähle den Diensttag.
2. Wähle das Teammitglied.
3. Wähle eine Dienstart-Vorlage oder **Individuelle Uhrzeit**.
4. Prüfe Beginn und Ende. Die Zeiten bleiben auch nach Auswahl einer Vorlage bearbeitbar.
5. Ergänze bei Bedarf eine interne Notiz.
6. Speichere den Dienst.

Die verfügbaren Standardkürzel sind derzeit:

| Kürzel | Bezeichnung | Standardzeit |
|---|---|---|
| FD | Frühdienst | 06:00–14:00 |
| SD | Spätdienst | 14:00–22:00 |
| FD-WE | Frühdienst Wochenende | 06:00–14:00 |
| SD-WE | Spätdienst Wochenende | 14:00–22:00 |
| ND | Nachtdienst / Nachtbereitschaft | 22:00–06:00 |
| ND-WE | Nachtbereitschaft Wochenende | 22:00–06:00 |

Die Vorlagen dienen als Ausgangspunkt. Die Zeiten eines einzelnen Dienstes können beim Eintragen angepasst werden. Dienste über Mitternacht werden im Kalender auf Start- und Folgetag verteilt. Die Stundenberechnung berücksichtigt Monatsgrenzen.

**Wichtige Einschränkung:** Dienstart-Vorlagen werden in dieser Version im lokalen Speicher des verwendeten Browsers verwaltet. Sie sind nicht zentral in der Datenbank gespeichert und werden nicht automatisch auf andere Geräte oder Browser übertragen. Pflege sie daher nicht parallel in mehreren Browsern als vermeintlich gemeinsame Stammdaten.

## 4. Kalenderfarben

Die Kalenderfarben werden je Teammitglied in der Teamverwaltung festgelegt und serverseitig in der Teammitgliedschaft gespeichert.

- In der Teamleitungsansicht werden Dienste in der Farbe des zugeordneten Mitarbeiters dargestellt.
- In der persönlichen Mitarbeiteransicht werden eigene Dienste rot und die Dienste anderer Teammitglieder neutral angezeigt.
- Die Farben dienen der visuellen Orientierung; sie ändern keine Rechte oder Dienstzuordnungen.

## 5. Besetzungsprüfung und offene Dienste

Die Anwendung prüft die Besetzung des Monats minutengenau gegen die Mindestbesetzung von mindestens einer Person.

- **Besetzungsprüfung:** zeigt Tage mit fehlender Besetzung rot und weist die betroffenen Zeiträume aus.
- **Noch offene Dienste:** zeigt in einer eigenen Monatskalenderansicht die noch unbesetzten Zeiträume.

Die Prüfung erkennt zeitliche Lücken anhand der eingetragenen Dienste. Sie ersetzt keine arbeitszeitrechtliche Prüfung und bewertet derzeit nicht vollständig Ruhezeiten, Pausen, Tarifregeln oder Feiertagsbesonderheiten.

## 6. Monatsstatus

Der Status wird für jeden Teammonat separat geführt. Die verfügbaren Werte sind:

- **Entwurf:** Der Monat befindet sich im Planungsentwurf.
- **Bearbeitung:** Der Monat wird bearbeitet oder nach einer Änderung erneut geprüft.
- **Fertig:** Die Teamleitung kennzeichnet den aktuellen Monatsstand als fertig.

Ein Statuswechsel erfolgt über den Bereich **Monatsstatus ändern** im Kalender. Wähle den Status und übernimm ihn. Der Status eines anderen Monats wird dadurch nicht geändert.

Eine Genehmigung eines Frei-Antrags setzt den betroffenen Monat automatisch auf **Bearbeitung**, da durch das Entfernen des Dienstes eine neue Lücke entstehen kann.

Die Statuskennzeichnung ist eine organisatorische Planmarkierung. Sie ist nicht mit einer elektronischen Unterschrift oder einem rechtlich verbindlichen Freigabeverfahren gleichzusetzen.

## 7. Frei-Anträge bearbeiten

Offene Frei-Anträge werden in einer Liste angezeigt. Die Liste umfasst alle Monate und ist nicht auf den aktuell ausgewählten Kalendermonat beschränkt.

Für jeden Antrag siehst du Mitarbeiter, Monat, Diensttag, Uhrzeit und Dienstart.

- **Genehmigen:** Der beantragte Dienst wird in einer Datenbanktransaktion entfernt und der betroffene Monat auf **Bearbeitung** gesetzt. Anschließend muss die Besetzung neu geplant und geprüft werden.
- **Ablehnen:** Der Dienst bleibt unverändert im Kalender. Der Mitarbeiter sieht die Ablehnung und den Entscheidungszeitpunkt in seiner Historie.

Vor der Entscheidung erscheint eine Bestätigungsabfrage. Entscheidungen werden als Audit-Ereignis protokolliert. Eine erneute Antragstellung nach Ablehnung ist möglich; die vorherige Ablehnung bleibt für den Mitarbeiter sichtbar.

## 8. Diensttausch umsetzen

Der Diensttausch ist ein zweistufiger Vorgang zwischen Mitarbeitern und Teamleitung.

1. Mitarbeiter A bietet einen eigenen Dienst gegen einen konkreten Dienst von Mitarbeiter B an.
2. Mitarbeiter B nimmt an oder lehnt ab.
3. Nur nach Zustimmung beider Mitarbeiter erscheint der Vorgang in **Angenommene Tausche – Umsetzung ausstehend**.
4. Die Teamleitung prüft die angezeigten Dienste und wählt **In Dienstplan übernehmen**.

Die Teamleitung genehmigt den Tausch nicht. Ihre Aufgabe ist die administrative Umsetzung der beidseitig bestätigten Vereinbarung.

Bei der Umsetzung sperrt das Backend den Tauschvorgang und die betroffenen Dienste innerhalb einer Transaktion und prüft erneut, ob beide Dienste noch vorhanden sind und keine zeitliche Überschneidung entsteht. Bei Erfolg werden die Mitarbeiterzuordnungen getauscht und die betroffenen Monatsstatus auf **Bearbeitung** gesetzt. Die Umsetzung wird protokolliert.

Ein abgelehnter Tausch bleibt in der Historie der Beteiligten sichtbar. Die Hinweise werden bei geöffneter Anwendung ungefähr alle 30 Sekunden aktualisiert. E-Mail- und Push-Mitteilungen sind nicht enthalten.

## 9. Dienstplan – Vorlagen: Rotationsmodell

Die Verwaltungsseite zeigt im Rotationsteam den Bereich **Dienstplan – Vorlagen** mit der Funktion **Rotationsplan 2027 erzeugen**. Sie setzt die festgelegte Sechs-Wochen-Matrix für die sechs fest zugeordneten Konten um.

| Platz | Konto |
|---|---|
| A | TeamA |
| B | TeamB |
| C | TeamC |
| D | TeamD |
| E | TeamF |
| F | teamG |

Die Matrix und die Blockdefinitionen stehen ausführlich in [ROTATIONSPLAN-2027.md](ROTATIONSPLAN-2027.md).

Wichtige Regeln:

- Rotationswoche 1 beginnt am Montag, 28.12.2026; im Jahr 2027 werden daraus nur die Tage 01.–03.01. erzeugt.
- Ab Montag, 04.01.2027, laufen vollständige Montag-bis-Sonntag-Wochen.
- Die Teamleitung ist nicht Teil der festen Rotation und kann manuell Dienste übernehmen.
- ND und ND-WE sind Nachtbereitschaften und zählen mit 0 regulären Sollstunden.
- Tatsächliche Einsätze während einer Bereitschaft können derzeit nicht als Überstunden in einem Arbeitszeitkonto erfasst werden.
- Die Funktion bricht ab, wenn im Team bereits Dienste für 2027 vorhanden sind. Sie überschreibt keine vorhandenen 2027-Dienste.

Vor dem Auslösen die Bestätigungsabfrage sorgfältig lesen. Die Erzeugung ist eine Serveraktion und wird protokolliert. Wenn ein fehlerhafter Rotationslauf zurückgesetzt werden muss, darf dies nur nach abgestimmter Datensicherung und mit dem dafür vorgesehenen SQL-Skript erfolgen. Das Skript `database/reset-rotation-2027.sql` löscht 2027-Dienste teamübergreifend und ist kein normaler Bedienknopf.

Die zusätzliche automatische Kontrollausgabe für Blockvollständigkeit, Wochenendverteilung und Ruhezeiten ist noch nicht implementiert.

## 10. Dienstplan – Vorlagen: Poolmodell

Im Poolteam erscheint im Bereich **Dienstplan – Vorlagen** die Funktion zur Erzeugung eines vollständigen Jahres-Poolplans. Das Kalenderjahr kann zwischen 2027 und 2035 gewählt werden.

- Für jeden Kalendertag werden drei zunächst offene Dienste erzeugt: Frühdienst (06:00–14:00), Spätdienst (14:00–22:00) und Nachtdienst (22:00–06:00).
- Samstag und Sonntag erhalten die Dienstarten mit dem Zusatz **Wochenende**. Ein am Freitag beginnender Nachtdienst bleibt ein regulärer ND, auch wenn er am Samstag endet.
- Alle erzeugten Dienste bleiben zunächst unbesetzt. Mitarbeiter können sie selbst übernehmen. Die Teamleitung kann offene Dienste im normalen Monatskalender ebenfalls gezielt einem Mitarbeiter zuweisen.
- Bei bereits übernommenen Diensten kann die Teamleitung über **Zuordnung aufheben** die Mitarbeiterzuordnung entfernen. Der Dienst bleibt mit Datum und Uhrzeit bestehen und wird wieder als offen angezeigt. Der Vorgang wird protokolliert; ein bereits auf „Fertig“ gesetzter Monat wechselt bei der Änderung zurück auf „Bearbeitung“.
- **Dienst löschen** entfernt dagegen den Pooldienst vollständig aus dem Kalender. Diese Aktion ist von der Freigabe einer Mitarbeiterzuordnung zu unterscheiden.
- Die Jahreserzeugung wird abgebrochen, wenn im gewählten Jahr bereits Dienste im Team vorhanden sind. Vorhandene Einträge werden nicht überschrieben.
- Für ein vollständiges Jahr entstehen 1.095 offene Dienste, in einem Schaltjahr 1.098.

Die Erzeugung erfolgt in einer Datenbanktransaktion und wird als zusammenfassendes Audit-Ereignis protokolliert.

## 11. Verwaltungsseite

Die Verwaltungsseite bündelt selten benötigte Teamfunktionen. Sie ist über den Link **Verwaltung** erreichbar.

### 9.1 Monatliche Sollstunden

Du kannst für ein Teammitglied ab einem ausgewählten Monat entweder die vertraglichen Wochenstunden oder ein abweichendes festes Monatssoll hinterlegen. Der Eintrag gilt ab diesem Monat und bleibt für Folgemonate gültig, bis ein neuer Wert gesetzt wird. Frühere Monate behalten den damals gültigen Wert.

Bei einem 50-%-Vertrag auf Basis einer 40-Stunden-Woche trägst du beispielsweise **20,00 Wochenstunden** ein. Die Anwendung berechnet daraus das Monatssoll mit Wochenstunden × 52 ÷ 12. Angezeigt werden zwei Nachkommastellen; intern bleibt der Wochenwert exakt erhalten und Quartals-/Jahressummen werden ohne vorzeitige Rundung berechnet. Die Historie wird zentral in MySQL gespeichert und ist auf allen Geräten des Teams verfügbar.

### 9.2 Dienstarten festlegen

Du kannst Vorlagen hinzufügen, bearbeiten und löschen. Es muss mindestens eine Dienstart verbleiben. Kürzel und Standardzeiten werden lokal im Browser gespeichert (siehe Abschnitt 3); eine zentrale Team-Synchronisierung fehlt noch.

### 9.3 Teammitglieder verwalten

Die Teamverwaltung bietet folgende Funktionen:

- Mitarbeiterkonto mit Anzeigename, E-Mail-Adresse und Initialpasswort anlegen;
- optional zusätzlich Teamleiterrechte vergeben;
- Konten aktivieren oder deaktivieren;
- temporäres Passwort setzen und beim nächsten Login eine Passwortänderung erzwingen;
- Kalenderfarbe ändern;
- Mitglied aus dem aktuell verwalteten Team entfernen. Bestehende Mitgliedschaften in anderen Teams bleiben erhalten; ein globales Benutzerkonto wird nur entfernt, wenn keine weiteren Teammitgliedschaften bestehen.

Initial- und temporäre Passwörter müssen mindestens 14 Zeichen lang sein. Übermittle sie dem Mitarbeiter über einen getrennten sicheren Kanal. Das bisherige Passwort kann nicht ausgelesen werden.

Beim Deaktivieren wird das Benutzerkonto gesperrt. Die letzte aktive Teamleitung kann nicht deaktiviert oder gelöscht werden. Das eigene Teamleiterkonto kann sich nicht selbst deaktivieren oder löschen.

Beim Entfernen aus einem Team werden nur die Mitgliedschaft und die diesem Team zugeordneten Dienste entfernt. Mitgliedschaften in anderen Teams bleiben erhalten. Nur wenn das Konto danach keiner weiteren Teammitgliedschaft angehört, wird auch das globale Benutzerkonto gelöscht. Audit-Einträge bleiben mit den gespeicherten Identitäts-Schnappschüssen erhalten.

## 12. Drucken und iCal-Export

Am Kalender stehen Druckfunktionen zur Verfügung. Die Druckschaltfläche druckt gezielt den ausgewählten Kalender statt der gesamten Verwaltungsseite. Der Browserdruckdialog ermöglicht auch die Ausgabe als PDF.

Der iCal-Export lädt die Dienste des aktuell ausgewählten Monats als `.ics`-Datei herunter:
- Teamleitungsansicht: alle im Monat geladenen Teamdienste;
- Eigener Dienstplan: nur Dienste der angemeldeten Teamleitung.

Es handelt sich um einen einmaligen Export, nicht um ein abonnierbares Live-Kalenderfeed. Nach Änderungen muss erneut exportiert werden.

## 13. Empfohlener monatlicher Ablauf

1. Den gewünschten Monat öffnen.
2. Bestehende Dienste und Monatsstatus prüfen.
3. Dienste eintragen bzw. Rotationsplan verwenden, falls die festgelegten Voraussetzungen zutreffen.
4. Besetzungsprüfung und Kalender der offenen Dienste kontrollieren.
5. Frei-Anträge bearbeiten und angenommene Tausche umsetzen.
6. Nach jeder Änderung Besetzung erneut prüfen.
7. Zentrale Sollstundenübersicht prüfen; ein integriertes Arbeitszeitkonto ist weiterhin nicht vorhanden.
8. Status auf **Fertig** setzen, wenn der Monat organisatorisch abgeschlossen ist.
9. Bei Bedarf drucken oder iCal exportieren.

## 14. Grenzen und Verantwortlichkeit

Die Teamleitung ist für die fachliche Prüfung des Plans verantwortlich. Die Anwendung unterstützt die Planung, ersetzt aber keine Prüfung gesetzlicher, tariflicher oder betrieblicher Arbeitszeitvorgaben.

Der aktuelle Stand ist ein Entwicklungsprototyp. Die zentrale Dienstspeicherung und die getesteten Antrags-/Tauschabläufe bedeuten keine Produktivfreigabe. Insbesondere fehlen clientseitige Verschlüsselung, vollständige serverseitige Berechtigungsprüfungen für alle Aktionen, unabhängige Audit-Sicherung, Rate-Limiting und eine vollständige Sicherheitsprüfung. Bis zur Freigabe ausschließlich Testdaten verwenden.

