# Handbuch – Mitarbeiter, Teamleitung und Administration

**Geltungsbereich:** Webanwendung und Smartphone-App „Dienstplanung“
**Stand:** 15.12.2026
**Freigabestatus:** Entwicklungsstand. Bis zur formellen Produktivfreigabe ausschließlich synthetische Testdaten verwenden (siehe [Architektur-und-Sicherheit.md](Architektur-und-Sicherheit.md), Abschnitt „Freigabekriterien“).

Dieses Handbuch hat drei Teile für drei Zielgruppen:

| Teil | Zielgruppe | Inhalt |
|---|---|---|
| [Teil A](#teil-a--mitarbeiter) | Mitarbeiter | Anmeldung, Dienstplan im Browser und in der Smartphone-App, Frei-Antrag, Diensttausch, Export und Teilen |
| [Teil B](#teil-b--teamleitung) | Teamleitung (`team_lead`) | Jahresplanung mit Modellauswahl, laufender Betrieb, Benachrichtigungen, Monitoring, Teamverwaltung |
| [Teil C](#teil-c--administration) | Technische Administration | Installation, Konfiguration, Updates, Datenbank, Sicherung, Wartung |

Anforderungen, Architektur, Planungslogik und Sicherheitskonzept stehen in [Architektur-und-Sicherheit.md](Architektur-und-Sicherheit.md).

---

# Teil A – Mitarbeiter

## A1. Anmeldung und Konto

1. Öffne die Dienstplan-Adresse deines Teams im Browser (nur HTTPS).
2. Melde dich mit E-Mail-Adresse und Passwort an.

Hat die Teamleitung dein Konto neu angelegt oder dein Passwort zurückgesetzt, musst du beim ersten Login ein eigenes Passwort festlegen. Das temporäre Passwort gilt nur für diesen ersten Zugang. Teile dein Passwort niemals mit anderen.

Unter **Kontoeinstellungen** änderst du Anzeigename, E-Mail-Adresse (zugleich Anmeldeadresse) und optional dein Passwort. Zum Speichern gibst du dein aktuelles Passwort ein. Ein neues Passwort braucht mindestens 14 Zeichen. Lässt du die Felder für das neue Passwort leer, bleibt es unverändert.

## A2. Dienstplan ansehen

- Der Dienstplan wird als Monatskalender angezeigt. Mit **Zurück** und **Weiter** wechselst du den Monat.
- Jeder Eintrag zeigt Dienstart, Mitarbeiter und Uhrzeit. Dienste über Mitternacht beginnen am eingetragenen Tag; der Teil nach Mitternacht erscheint auch am Folgetag.
- In deiner persönlichen Ansicht sind deine Dienste rot markiert, die anderer Teammitglieder neutral.
- Der Monatsstatus (Entwurf, Bearbeitung, Fertig) steht am Kalender. Die Teamleitung pflegt ihn.
- Bei Änderungen durch die Teamleitung kann es nötig sein, den Monat neu zu laden.

Hast du zusätzlich Teamleitungsrechte, wechselst du über **Eigener Dienstplan** in die Mitarbeiteransicht (nur deine Dienste, mit Frei-Antrag und Diensttausch) und über **Zur Teamleitungsansicht** zurück.

## A3. Offene Dienste im Poolmodell übernehmen

Verwendet dein Team das **Poolmodell**, zeigt der Kalender offene Früh-, Spät- und Nachtdienste. Wähle **Dienst übernehmen**.

- Der Dienst wird deinem Plan zugeordnet und ist auch für die Teamleitung sichtbar.
- Das System prüft, ob der Dienst noch offen ist, du aktives Teammitglied mit Mitarbeiterrolle bist und keine zeitliche Überschneidung mit deinen Diensten entsteht.
- Eine Genehmigung der Teamleitung ist nicht nötig. Die Teamleitung kann Dienste aber zuweisen oder eine Übernahme wieder freigeben; der Dienst wird dann erneut offen angeboten.

## A4. Antrag auf Frei

1. Suche deinen Dienst im Kalender und wähle **Antrag Frei**.
2. Prüfe die Dienstangaben und bestätige.
3. Der Dienst bleibt bis zur Entscheidung im Plan.

Anzeigen: **Frei beantragt** (offen; pro Dienst nur ein offener Antrag), **Frei abgelehnt** (Dienst bleibt bestehen), **Erneut Antrag Frei** (neuer Antrag möglich). Unter **Deine abgelehnten Frei-Anträge** siehst du frühere Ablehnungen mit Entscheidungszeitpunkt; ein neuer Antrag löscht sie nicht.

Bei Genehmigung wird der Dienst aus dem Plan entfernt und der Monat auf **Bearbeitung** gesetzt. Die Teamleitung plant die Lücke neu.

## A5. Diensttausch

1. Wähle bei deinem Dienst **Tausch anbieten**.
2. Wähle den Mitarbeiter und dessen Gegendienst, prüfe beide Dienste und sende das Angebot.
3. Dein Tauschpartner nimmt an oder lehnt ab.

| Status | Bedeutung |
|---|---|
| Abgelehnt | Der Plan bleibt unverändert, das Angebot bleibt in der Historie. |
| Angenommen | Beide haben zugestimmt; die Teamleitung erhält den Vorgang zur Umsetzung. |
| Umgesetzt | Die Teamleitung hat den Tausch in den Plan übernommen; die Dienste gehören jetzt dem jeweils anderen. |

Die Teamleitung entscheidet nicht über die Zustimmung, sie führt den beidseitig bestätigten Tausch nur aus. Vor der Umsetzung prüft das System erneut, ob die Dienste noch existieren und keine Überschneidung entsteht.

## A6. Hinweise und Benachrichtigungen

- Bei geöffneter Anwendung werden neue Hinweise etwa alle 30 Sekunden nachgeladen (Tausch- und Antragsübersichten).
- Zusätzlich kann dein Team **ntfy-Nachrichten** auf dem Smartphone nutzen, wenn die Administration sie eingerichtet hat. Es handelt sich um eine Teamnachricht pro Ereignis, nicht um persönliche Nachrichten. Gesendet werden: Änderung eines Monatsstatus, Entscheidung über einen Frei-Antrag (nur Vorname und Datum) und Umsetzung eines Tauschs (nur Vornamen und Datum). Ob jemand die Nachricht gelesen hat, ist nicht feststellbar. Verlass dich bei wichtigen Änderungen nicht allein darauf und schau in den Kalender.

## A7. Drucken und iCal-Export

- **Drucken** öffnet den Browser-Druckdialog (Querformat, Monatsübersicht). Dort kannst du auch **Als PDF speichern** wählen.
- **iCal exportieren** lädt die Dienste des angezeigten Monats als `.ics`-Datei (Zeitzone Europe/Berlin; Nachtdienste enden am Folgetag). In der Mitarbeiteransicht und in „Eigener Dienstplan“ enthält die Datei nur deine Dienste, in der Teamleitungsansicht den ganzen geladenen Monat.
- Der Export ist eine Momentaufnahme. Spätere Änderungen werden nicht in bereits importierte Kalender übertragen; exportiere dann erneut.

## A8. Smartphone-App

Die Smartphone-App bietet eine eigene mobile Oberfläche für den Dienstplan. Sie verwendet dieselben Konten, Teams und Berechtigungen wie die Webanwendung. Die Android-App ist auf Android-Geräten nutzbar. Die iOS-Plattform ist vorbereitet, aber noch nicht auf einem iPhone/iPad abgenommen. Auf Windows wird weiterhin der Browser verwendet.

### A8.1 Anmelden und Sitzung wiederherstellen

1. Öffne die installierte App und melde dich mit derselben E-Mail-Adresse und demselben Passwort wie in der Webanwendung an.
2. Wenn dein Gerät Biometrie unterstützt, kannst du die biometrische Entsperrung aktivieren. Beim nächsten App-Start wird dann zuerst die Gerätebiometrie abgefragt und die gespeicherte Sitzung anschließend wiederhergestellt.
3. Alternativ kannst du „Angemeldet bleiben“ ohne Biometrie wählen. Wenn du keine dauerhafte Anmeldung aktivierst, musst du dich nach einem vollständigen App-Neustart erneut mit deinem Passwort anmelden.

Die App speichert Zugangstokens nicht im normalen Webspeicher. Teile dein Gerät nicht ungeschützt mit anderen und melde dich auf gemeinsam genutzten Geräten ab.

### A8.2 Navigation und Kalender

Am unteren Rand stehen drei Bereiche zur Verfügung:

- **Kalender:** Monatskalender mit Wechsel zwischen persönlicher Ansicht und Teamübersicht. Tippe auf einen Tag, um die Tagesdetails zu öffnen.
- **Vorgänge:** Übersicht deiner Frei-Anträge, Tauschangebote, Dienstplanänderungen und Abwesenheiten.
- **Mehr:** Weitere App-Funktionen und Abmeldung.

In den Tagesdetails erscheinen bei deinen eigenen Diensten die Aktionen **Frei**, **Tausch** und **Teilen**. Mit **Frei** beantragst du die Freigabe des Dienstes. Für einen Tausch wählst du zuerst deinen Dienst über **Tausch** und tippst anschließend den gewünschten Gegendienst direkt im Teamkalender an. Der Tauschpartner kann das Angebot annehmen oder ablehnen; die Teamleitung setzt einen angenommenen Tausch anschließend im Dienstplan um.

### A8.3 Vorgänge

Die Vorgangsübersicht enthält:

- deine Frei-Anträge einschließlich offener, genehmigter und abgelehnter Vorgänge;
- deine ausgehenden und eingehenden Tauschangebote einschließlich ihres Bearbeitungsstands;
- Dienstplanänderungen, getrennt nach deinen eigenen Änderungen und – für Teamleitungen – den Änderungen des Teams;
- deine Abwesenheiten mit Zeitraum, Kategorie und Status.

Frei-Anträge, Tauschangebote und Dienstplanänderungen beziehen sich auf den im Kalender ausgewählten Monat. Abwesenheiten werden dagegen für das gesamte Kalenderjahr angezeigt. Wähle im Kalender einen anderen Monat, um den Vorgangszeitraum entsprechend zu wechseln.

Eingehende Tauschangebote kannst du in der App annehmen oder ablehnen. Die endgültige Umsetzung bleibt Aufgabe der Teamleitung und erfolgt in der Webanwendung.

### A8.4 Exportieren und Teilen

- Jeder Anwender kann den eigenen Monatsdienstplan als iCalendar-Datei exportieren.
- Nur Teamleitungen können zusätzlich den vollständigen Team-Monatsdienstplan als iCalendar-Datei exportieren.
- Einen einzelnen Dienst kannst du in den Tagesdetails als Text, Bild oder PDF über das Teilen-Menü des Smartphones weitergeben.

Ein Export ist eine Momentaufnahme. Nach späteren Dienstplanänderungen musst du die Datei erneut exportieren. Achte beim Teilen darauf, dass Dienstplandaten nur an berechtigte Empfänger gelangen.

### A8.5 Mehr, Kontoeinstellungen und Abmeldung

Unter **Mehr** kannst du dich aus der App abmelden. Kontoeinstellungen, Passwortänderung und die Verwaltung registrierter Geräte werden derzeit weiterhin in der Webanwendung vorgenommen. Öffne dafür die Dienstplan-Adresse im Browser und gehe zu den Kontoeinstellungen bzw. zur Teamverwaltung.

Die App speichert keine persönlichen Dienstplandaten für eine Offline-Nutzung. Eine Internetverbindung zum Server ist für die aktuellen Kalender- und Vorgangsdaten erforderlich. Native Push-Benachrichtigungen innerhalb der App sind derzeit nicht integriert; eingerichtete ntfy-Teamnachrichten sind davon getrennt.

## A9. Noch nicht verfügbar

- Urlaubs-, Fortbildungs- und sonstige Abwesenheitsanträge sowie persönliche Blocktage;
- freie Bearbeitung zugeordneter Dienste (Pooldienste übernehmen, Frei-Antrag und Tausch sind möglich);
- E-Mail- und persönliche Push-Benachrichtigungen;
- ein integriertes Arbeitszeitkonto und die Erfassung tatsächlicher Einsätze während einer Nachtbereitschaft.

Melde fachliche Fehler an die Teamleitung. Ändere Dienste nicht eigenmächtig außerhalb von Antrag und Tausch.

## A10. Datenschutz und sichere Nutzung

- Gib Zugangsdaten nicht weiter und melde dich auf gemeinsam genutzten Geräten ab.
- Exportierte Kalender und Ausdrucke liegen außerhalb der Anwendung. Bewahre sie geschützt auf.
- Trage im Entwicklungsstand keine echten sensiblen Daten ein.

---

# Teil B – Teamleitung

**Zielgruppe:** Konten mit der Teamrolle `team_lead`.

Die Arbeit der Teamleitung hat zwei Phasen:

1. **Planungsmodus** (am Jahresanfang): Stammdaten vervollständigen, Planungsmodelle berechnen und vergleichen, sich für ein Modell entscheiden und den Plan übernehmen.
2. **Betriebsmodus** (laufend): Abwesenheiten, Frei-Anträge und Tausche bearbeiten, Dienste korrigieren, Besetzung und Monatsstatus prüfen.

Auch ein sorgfältig erzeugter Jahresplan ist nur ein Ausgangsplan. Die Teamleitung bleibt für Prüfung, Anpassung und laufende Besetzung verantwortlich.

## B1. Planungsmodus – Voraussetzungen

Die Qualität der Berechnung hängt von den Stammdaten ab: **erst Daten vervollständigen, dann berechnen.**

### B1.1 Mitarbeiterkonten prüfen

- Sind alle Personen, die planen sollen, als aktive Teammitglieder mit Mitarbeiterrolle angelegt?
- Sind ausgeschiedene oder dauerhaft nicht verfügbare Personen deaktiviert oder entfernt?
- Die Teamleitung kann als Schichtkraft teilnehmen; ob sie in einer Berechnung mitplant, entscheidest du bei der Mitarbeiterauswahl (B2.2).

### B1.2 Vertragliche Wochenstunden hinterlegen

Unter **Verwaltung → Monatliche Sollstunden festlegen** trägst du je Mitarbeiter die vertraglichen **Wochenstunden** mit dem Monat ein, ab dem sie gelten.

| Beschäftigungsumfang | Wochenstunden (40-h-Basis) |
|---|---:|
| 100 % | 40,00 |
| 80 % | 32,00 |
| 50 % | 20,00 |

Wochenstunden sind die maßgebliche Eingabe. Daraus wird ein Monatswert berechnet: `Wochenstunden × 52 ÷ 12` (zum Beispiel 173,33 h bei 40 Wochenstunden). Ein Eintrag gilt ab seinem Monat und bleibt gültig, bis ein neuer folgt; frühere Monate behalten ihren damaligen Wert. Alternativ ist ein festes Monatssoll möglich.

Die Wochenstunden steuern in allen Modellen die proportionale Verteilung der Dienste und die Kapazitätsprüfung. Das Planungs-Stundenkonto ist ein Richtwert und ersetzt keine rechtlich maßgebliche Arbeitszeit- oder Entgeltabrechnung.

### B1.3 Bekannte Abwesenheiten erfassen

Unter **Verwaltung → Mehrtägige Abwesenheiten** erfasst du alle bekannten Zeiträume (Urlaub, Fortbildung, Elternzeit, Sonstiges). Das Enddatum ist der letzte Abwesenheitstag.

- **Status:** *fest* (sicher) oder *vorläufig* (noch nicht bestätigt). Feste Abwesenheiten sind harte Sperren. Vorläufige werden nur dann als Sperre behandelt, wenn du das bei der Berechnung ausdrücklich wählst, sonst erscheinen sie als Warnung.
- Eine Abwesenheit löscht keine vorhandenen Dienste. Dienste in einer Abwesenheit erscheinen als Konflikt.
- In der gemeinsamen Kalenderansicht sieht das Team nur „Abwesend“, nicht den Grund. Gründe und Notizen sind Teamleitungsdaten. Trage im Entwicklungsstand keine echten Gesundheitsdaten ein.

### B1.4 Zieljahr prüfen

Im Zieljahr dürfen noch keine Dienste gespeichert sein, sonst ist keine Übernahme möglich. Waren es nur Testdienste, setzt die Administration sie mit dem dafür vorgesehenen Verfahren zurück (Teil C, Abschnitt C8) – nach einer Sicherung.

## B2. Jahresplanung mit Modellauswahl

Die Seite **Jahresplanung** öffnest du über die Schaltfläche in der Verwaltung (`/jahresplanung.php`). Du kannst dort **jedes der drei Modelle berechnen**, die Ergebnisse vergleichen und dich danach für eines entscheiden. Das gespeicherte Dienstplanmodell des Teams muss vorher nicht festgelegt sein; es wird erst mit der Übernahme gesetzt.

### B2.1 Die drei Modelle

| Modell | Prinzip | Voraussetzung |
|---|---|---|
| **Rotation** (Sechs-Wochen-Matrix) | Sechs Rotationsplätze durchlaufen eine feste Matrix. Werktagsblöcke Mo–Do (FD, SD, ND), Wochenendblöcke Fr–So (FD-WE, SD-WE, ND-WE). Geprüft werden sechs Startphasen, dann tauscht eine lokale Suche ganze Blöcke. | Sechs gespeicherte Rotationsplätze mit ausgewählten Personen |
| **Block** (2-/4-Tage-Blöcke) | Tagesgenauer Generator. Jeden Tag je ein Früh-, Spät- und Nachtdienst, in Blöcken von zwei oder vier Tagen derselben Schichtart. | Genau sechs ausgewählte Mitarbeiter |
| **Pool** (offene Dienste) | Es werden keine Personen zugeordnet. Mitarbeiter übernehmen offene Dienste selbst. Berechnet wird, ob die Besetzung mit den vorhandenen Mitarbeitern, Wochenstunden und Abwesenheiten überhaupt gedeckt werden kann. | Mindestens ein ausgewählter Mitarbeiter |

Die Berechnung ist in allen Modellen **schreibfrei**: Sie zeigt nur eine Vorschau und ändert keine Dienste.

### B2.2 Ablauf

1. **Team** und **Planungsjahr** wählen (2027 bis 2035).
2. **Planungsmodell** wählen. Beschreibung und Regeln des Modells erscheinen darunter.
3. Unter **Beteiligte Mitarbeiter** die Personen ankreuzen, die in diese Berechnung eingehen (Standard: alle aktiven Teammitglieder). Die Teamleitung ist hier ein normales Mitglied und nimmt nur teil, wenn sie angekreuzt ist.
   - Block: genau sechs Personen.
   - Rotation: Die sechs Rotationsplätze müssen mit ausgewählten Personen belegt sein.
   - Pool: mindestens eine Person.
4. **Nur Rotation:** Im Bereich **Rotationsplätze** jedem der sechs Plätze eine Person zuordnen und **speichern**. Die Teamleitung kann einen der Plätze belegen.
5. Optional: **Vorläufige Abwesenheiten wie feste behandeln** aktivieren.
6. **[Modell] berechnen** wählen. Mit **Alle Modelle berechnen und vergleichen** werden alle drei nacheinander berechnet (Rotation dabei nur mit der Standard-Ruhezeitvariante). Die Berechnung kann einige Sekunden dauern.
7. Ergebnis prüfen (B2.3) und gegebenenfalls Auswahl, Modell oder Jahr ändern. Jede Änderung der Eingaben verwirft die berechneten Vorschauen; dann neu berechnen.
8. Mit **[Modell]-Plan übernehmen** entscheidest du dich für das Modell (B2.5).

### B2.3 Ergebnis lesen

- **Zusammenfassung:** Modell, Jahr, Zahl der Dienste, Zahl der Planungskonflikte, vertragliche Gesamtkapazität, Dienstbedarf in realen Stunden, Stundenpuffer, bereits vorhandene Dienste.
- **Planungskonflikte:** Liste mit Datum, Art und Hinweis (zum Beispiel Dienst in einer Abwesenheit, zu kurze Ruhezeit, Notbesetzung, im Pool: zu wenige verfügbare Mitarbeiter oder zu wenig Monatskapazität). Einige Konflikte nennen einen möglichen Ersatz.
- **Abwesenheiten im Jahresverlauf:** Tage mit mehreren gleichzeitig Abwesenden, Urlaubsüberschneidungen (Ziel: höchstens eine Person gleichzeitig im Urlaub) und vorläufige Abwesenheiten.
- **Mitarbeitertabelle:** je Person Wochenstunden, Sollstunden, Dienste (Ist/Soll), Nacht- und Wochenendbelastung, freie Wochenenden, Ruhe nach Nachtdienst, Vertragsdaten vorhanden. Im Pool stattdessen: Soll-Dienste nach Vertragsanteil und nach Abwesenheit.
- **Rotation:** Vergleich der sechs Startphasen und zwei Ruhezeitvarianten (bisherige Regel: 1 freier Tag nach Früh/Spät, 2 nach Nacht; strenge 24/48-Stunden-Regel).
- **Block:** Suchbewertung. Findet die Suche keine regelkonforme Fortsetzung, erstellt sie eine **Notbesetzung** und markiert die betroffenen Tage als Konflikt. Mit nur sechs Personen kann eine längere Abwesenheit die Besetzung rechnerisch unmöglich machen; dann ist eine Ersatzkraft oder eine Änderung der Rahmenbedingungen nötig.
- **Modellvergleich:** Gegenüberstellung der berechneten Modelle (Dienste, Konflikte, Warnungen, Urlaubsüberschneidungen, Kapazität, Übernahme möglich).

Ein angezeigter Konflikt verhindert die Übernahme nicht automatisch. Du kannst den Vorschlag nach Prüfung übernehmen und offene Punkte danach manuell bearbeiten. Prüfe vorher: Wird jemand in einer Abwesenheit eingeteilt? Sind Ruhezeiten vertretbar? Sind Nacht- und Wochenenddienste ausgewogen? Sind Dienste unbesetzt?

### B2.4 Regeln der Modelle im Überblick

| Thema | Rotation | Block | Pool |
|---|---|---|---|
| Ruhe nach Früh/Spät | 1 freier Kalendertag | 1 freier Kalendertag | – |
| Ruhe nach Nacht | 2 freie Kalendertage | 3 freie Kalendertage | – |
| Blöcke | 4 Tage (Mo–Do), 3 Tage (Fr–So), Wochenendblöcke werden nicht geteilt | 2 oder 4 Tage, gleiche Schichtart | – |
| Feste Abwesenheit | wird möglichst vermieden, sonst Konflikt | harte Sperre | reduziert Verfügbarkeit |
| Freie Wochenenden | mindestens zwei je Sechs-Wochen-Zyklus | möglichst viele, Wochenenddienste auf wenige Personen konzentriert | – |
| Belastung | proportional zu Wochenstunden | proportional zu Wochenstunden | fairer Anteil nach Wochenstunden und Verfügbarkeit |

Der Morgen nach der letzten Nachtschicht zählt nie als freier Kalendertag. Ein Nachtdienst zählt für Belastung, Abdeckung und Ruhezeiten als voller Dienst; die Nachtanrechnung (Standard 12,5 %) wirkt nur auf das Planungs-Stundenkonto. Die ausführliche Bewertungslogik steht in [Architektur-und-Sicherheit.md](Architektur-und-Sicherheit.md), Abschnitt 4.

### B2.5 Modell entscheiden und Plan übernehmen

Mit **Plan übernehmen** (nach einer Sicherheitsabfrage) passiert Folgendes:

- Das **Dienstplanmodell des Teams wird auf das gewählte Modell gesetzt** (Rotation und Block → Rotationsmodell, Pool → Poolmodell) und im Audit-Protokoll vermerkt.
- Der Dienstplan wird geschrieben. Beim Pool entstehen offene Dienste für das ganze Jahr, bei Rotation und Block Dienste mit Personenzuordnung.
- Bereits gespeicherte Dienste im Zieljahr werden **nie überschrieben**.

Technische Bedingungen, bei deren Fehlen die Übernahme gesperrt ist (die Seite nennt den Grund):

- Die Vorschau muss seit der Berechnung unverändert sein (Prüfkennung).
- Im Zieljahr sind noch keine Dienste gespeichert.
- Das Team hat noch keine Dienste unter einem anderen Modell. **Ein Modellwechsel ist nur möglich, solange das Team überhaupt noch keinen Dienst hat** (oder bereits dieses Modell nutzt). Danach bleibt die Berechnung als Vorschau nutzbar, eine Übernahme nicht.
- Rotation und Block: ausreichende vertragliche Gesamtkapazität und Wochenstunden ab Januar für alle beteiligten Schichtkräfte.
- Pool: keine Kapazitätsbedingung, Konflikte werden aber angezeigt.

Das Dienstplanmodell lässt sich zusätzlich unter **Verwaltung → Dienstplanmodell festlegen** setzen (ebenfalls nur ohne vorhandene Dienste).

### B2.6 Bestehende Dienste auf Konflikte prüfen

Unten auf der Jahresplanungsseite prüft **Aktuelle Konflikte prüfen** bereits gespeicherte Jahresdienste auf feste Abwesenheiten und zu kurze Ruhezeiten. Dabei gelten die Ruhetage des gewählten Modells. Ersatzvorschläge werden angezeigt, aber nie automatisch eingetragen.

## B3. Nach der Übernahme

Die Dienste sind normale Teamdienste. Prüfe Jahresplan und einzelne Monate, pflege Monatsstatus und wechsle in den Betriebsmodus. Die Übernahme ist der Ausgangspunkt für den laufenden Betrieb.

## B4. Betriebsmodus

Änderungen im Betriebsmodus verändern den echten Dienstplan. Prüfe nach jeder Änderung, ob die Besetzung vollständig bleibt.

### B4.1 Neue oder geänderte Abwesenheiten

Erfassen wie in B1.3. Bestehende Dienste bleiben sichtbar; Überschneidungen sind Konflikte, die du neu besetzt. Nach Änderung oder Löschung einer Abwesenheit betroffene Monate erneut prüfen. Ein Monat auf **Fertig** kann dadurch wieder auf **Bearbeitung** gehen.

### B4.2 Frei-Anträge

Offene Anträge stehen in **Offene Anträge auf Frei**. Prüfe Antragsteller, Dienst, Zeitraum und Auswirkung auf die Mindestbesetzung.

- **Genehmigen:** Der Dienst wird entfernt, der Monat geht auf **Bearbeitung**, es kann eine Lücke entstehen. Besetzung prüfen und Ersatz organisieren.
- **Ablehnen:** Der Dienst bleibt, der Mitarbeiter sieht die Ablehnung in seiner Historie.

Beide Entscheidungen werden protokolliert und lösen eine Teamnachricht aus, falls ntfy eingerichtet ist.

### B4.3 Diensttausche umsetzen

Ein Tausch erscheint unter **Angenommene Tausche – Umsetzung ausstehend**, sobald beide Mitarbeiter zugestimmt haben. Prüfe beide Dienste und die Besetzung, dann **In Dienstplan übernehmen**. Das System prüft erneut, ob die Dienste noch existieren und nicht kollidieren, tauscht die Zuordnung, setzt die betroffenen Monate auf **Bearbeitung** und protokolliert den Vorgang. Anders als ein Frei-Antrag entfernt ein Tausch keinen Dienst, sondern vertauscht nur die Personen.

### B4.4 Dienste manuell eintragen oder korrigieren

Im Teamleitungs-Kalender: Monat und Tag wählen, Mitarbeiter wählen, Dienstart-Vorlage oder eigene Uhrzeit festlegen, Beginn und Ende prüfen, optional Notiz, speichern, danach Kalender und Besetzungsprüfung kontrollieren.

| Kürzel | Bezeichnung | Standardzeit |
|---|---|---|
| FD | Frühdienst | 06:00–14:00 |
| SD | Spätdienst | 14:00–22:00 |
| ND | Nachtdienst | 22:00–06:00 |
| FD-WE / SD-WE / ND-WE | Wochenenddienste | wie FD / SD / ND |

Dienstart-Vorlagen werden im Browser gespeichert und nicht zwischen Geräten synchronisiert.

### B4.5 Besetzung und Monatsstatus

Die **Besetzungsprüfung** zeigt minutengenau, welche Zeiträume mit mindestens einer Person besetzt sind. Offene Pooldienste zählen nicht als besetzt. Die Prüfung ersetzt keine arbeitsrechtliche Bewertung von Ruhezeiten, Pausen oder Tarifregeln.

Monatsstatus: **Entwurf**, **Bearbeitung**, **Fertig**. Nach relevanten Änderungen geht ein Monat bewusst wieder auf Bearbeitung. **Fertig** ist eine organisatorische Kennzeichnung, keine Unterschrift und keine rechtlich verbindliche Freigabe. Jede Statusänderung löst eine Teamnachricht aus, falls ntfy eingerichtet ist.

### B4.6 ntfy-Benachrichtigungen kontrollieren

Ist ntfy eingerichtet (Teil C, C5), zeigt die Verwaltung unter **ntfy-Benachrichtigungen** alle Nachrichten, die der ntfy-Server noch nicht bestätigt hat.

- Der fachliche Vorgang (zum Beispiel die Genehmigung) ist immer schon gespeichert, bevor die Nachricht verschickt wird. Ein Versandfehler macht ihn nicht rückgängig.
- Gespeichert werden nur Art, Status, Zahl der Versuche und eine kurze Fehlerursache. Der Nachrichtentext wird nach erfolgreichem Versand gelöscht.
- Bei Status **fehlgeschlagen** oder **ausstehend** informierst du das Team anderweitig und startest mit **Erneut senden** einen weiteren Versuch. Die Meldung „Nicht konfiguriert“ bedeutet, dass die Administration ntfy für dieses Team noch einrichten muss.
- Direkt nach Aktionen weist die Oberfläche ausdrücklich darauf hin, wenn eine Nachricht nicht bestätigt wurde.

### B4.7 Monitoring

Das **Monitoring** wertet Team und Kalenderjahr aus: vier Balkenübersichten und drei Detailtabellen mit Quartals- und Jahreswerten.

1. **Dienste gesamt** je Mitarbeiter.
2. **Nachtdienste**, einschließlich Wochenendnächten.
3. **Vollständig freie Wochenenden:** kein Dienst von Freitag bis Sonntag. *Teilweise frei* ist ein Wochenende, an dem nur ein Teil der drei Tage belastet ist.
4. **Dienststunden pro Woche:** proportionale Verteilung der 168 Abdeckungsstunden nach Wochenstunden. In dieser Darstellung wird ein Mitglied mit Teamleitungsrolle bisher nicht berücksichtigt, auch wenn es im Blockmodell als Schichtkraft plant.

Detailtabellen: **Dienstbelastung** (Früh/Spät/Nacht/sonstige; jeder Diensttag zählt eine Einheit), **Wochenendbelastung** und **Planungs-Stundenkonto** (Soll, angerechnete Ist-Stunden, Differenz; Nachtdienste mit dem eingestellten Anteil, Standard 12,5 %; Dienste über Mitternacht und Quartalsgrenzen werden zeitanteilig zugeordnet).

Ein ausgeglichenes Stundenkonto bedeutet nicht automatisch eine ausgewogene Verteilung von Nacht- und Wochenenddiensten. Das Stundenkonto ist ein Orientierungswert, keine Lohnabrechnung.

Der Anrechnungsanteil für Nachtdienste ist teamweit unter **Verwaltung → Vergütung des Nachtdienstes** einstellbar.

## B5. Teams, Modell und Poolverwaltung

- **Weiteres Team einrichten:** Eine Teamleitung kann ein weiteres Team anlegen. Es startet ohne Dienstplanmodell, das sich mit der Jahresplanung (B2.5) oder unter **Dienstplanmodell festlegen** bestimmen lässt. Die anlegende Person wird Teamleitung des neuen Teams. Mehrere Teamleitungen pro Team sind möglich; jede Person nutzt ein eigenes Konto.
- **Poolteam:** Mit **Dienstplan – Vorlagen** lässt sich alternativ zur Jahresplanung der Jahres-Poolplan erzeugen (offene Früh-, Spät- und Nachtdienste je Tag, am Wochenende mit -WE-Kürzeln). Die Erzeugung bricht ab, wenn im Jahr schon Dienste existieren. Du kannst offene Dienste zuweisen, Zuordnungen aufheben (der Dienst bleibt offen) oder einen Dienst löschen (er verschwindet).

## B6. Teammitglieder verwalten

Unter **Teammitglieder verwalten**:

- Konto mit Anzeigename, E-Mail und Initialpasswort anlegen, optional mit Teamleitungsrolle;
- Teamzugang aktivieren oder deaktivieren (wirkt nur auf das aktuelle Team, nicht auf das globale Konto und nicht auf andere Teams);
- temporäres Passwort setzen (beim nächsten Login Änderung erzwungen);
- Kalenderfarbe ändern;
- Mitglied aus dem Team entfernen.

Initial- und temporäre Passwörter brauchen mindestens 14 Zeichen und gehören über einen getrennten sicheren Kanal zum Mitarbeiter. Das alte Passwort ist nicht auslesbar. Die **letzte aktive Teamleitung** eines Teams kann weder deaktiviert noch entfernt werden, und niemand kann sich selbst aus dem Team entfernen.

## B7. Empfohlener Arbeitsrhythmus

**Vor dem Planungsjahr**

1. Mitarbeiterkonten und Teamzusammensetzung prüfen.
2. Wochenstunden für alle Beteiligten mit richtigem Gültigkeitsmonat hinterlegen.
3. Alle bekannten Abwesenheiten (fest oder vorläufig) erfassen.
4. In der Jahresplanung Beteiligte auswählen und **alle Modelle berechnen und vergleichen**.
5. Konflikte, Belastung und Wochenenden bewerten; vorläufige Abwesenheiten mit und ohne Sperre durchrechnen.
6. Für ein Modell entscheiden und übernehmen; Monate kontrollieren.

**Im laufenden Betrieb**

1. Neue Abwesenheiten zeitnah erfassen.
2. Frei-Anträge regelmäßig entscheiden.
3. Beidseitig angenommene Tausche prüfen und umsetzen.
4. Nach jeder Änderung Besetzung und Kalender kontrollieren.
5. ntfy-Versandstatus beachten.
6. Monitoring für Dienst-, Nacht- und Wochenendbelastung nutzen.
7. Monatsstatus erst nach erneuter Prüfung auf **Fertig** setzen.

## B8. Grenzen und Verantwortung

Die Teamleitung verantwortet die fachliche Prüfung des Plans und die laufende Dienstorganisation. Die Anwendung unterstützt die Planung, ersetzt aber keine Prüfung gesetzlicher, tariflicher oder betrieblicher Arbeitszeitvorgaben. Die Planer garantieren nicht, dass jeder Konflikt erkannt oder vermieden wird, und die Suchverfahren liefern keine mathematisch optimale Lösung. Die rechtliche Bewertung der Sollstunden-Gutschrift bei Urlaub, Fortbildung und Elternzeit ist noch nicht festgelegt und wird in der Planungsrechnung nicht zusätzlich abgezogen.

---

# Teil C – Administration

**Zielgruppe:** Personen, die Installation, Datenbank, Webspace und technische Wartung verantworten. Die fachliche Bedienung steht in Teil B.

## C1. Rollen

- `employee`: Mitarbeiterfunktionen. `team_lead`: zusätzliche Planungs- und Verwaltungsfunktionen. Ein Konto kann beide Rollen haben; Rollen und Mitgliedschaften gelten je Team.
- Es gibt keine globale Superadmin-Rolle in der Anwendung. Wer Zugriff auf Hosting-Konto, Dateien oder Datenbank hat, besitzt weitreichende technische Macht und muss entsprechend geschützt werden. Konten sollen nicht per SQL bearbeitet werden, solange die Anwendung eine Verwaltungsfunktion bietet.

## C2. Voraussetzungen

- PHP 8.2 oder neuer mit PDO, PDO-MySQL und Argon2id-Unterstützung (in der tatsächlich verwendeten PHP-Umgebung prüfen); empfohlen zusätzlich cURL (für ntfy);
- MySQL 8.0 oder kompatibles MariaDB;
- HTTPS für die gesamte Domain;
- SFTP/FTP und phpMyAdmin (oder gleichwertige Werkzeuge) für die beschriebenen manuellen Schritte.

Node.js ist auf dem Server nicht nötig. Das Frontend besteht aus nativen JavaScript-Modulen.

## C3. Verzeichnisse und Webroot

```text
planung/
├── config.local.php          # lokale Geheimnisse, nicht öffentlich, nicht in Git
├── config.local.example.php  # Vorlage ohne Zugangsdaten
├── src/  database/  bin/  docs/  tests/
└── public/                   # DocumentRoot der Domain
    ├── index.php  verwaltung.php  jahresplanung.php  monitoring.php  setup.php
    ├── api/
    └── assets/
```

Der DocumentRoot der Domain soll auf `planung/public` zeigen. Dann sind Konfiguration, Quellcode, SQL-Dateien und Dokumentation nicht per HTTP erreichbar. Nur wenn der Hoster das nicht erlaubt, ist die Repository-Wurzel eine Ausweichlösung: Die mitgelieferte Apache-Konfiguration (`.htaccess`) sperrt dann interne Verzeichnisse und `config.local.php`. Diese Variante nach dem Upload ausdrücklich testen. Ein frei erreichbares Projektverzeichnis ohne funktionierende Sperre ist nicht akzeptabel.

## C4. Erstinstallation

1. Das ausdrücklich freigegebene Anwendungspaket bzw. den freigegebenen Versionsstand beziehen und entpacken. Nicht freigegebene Entwicklungsstände sind nicht für den produktiven Einsatz bestimmt.
2. Dateien per SFTP/FTP hochladen und den DocumentRoot auf `public/` setzen.
3. Eigene MySQL-Datenbank und eigenen Datenbankbenutzer anlegen. Zugangsdaten notieren, aber nirgends in Git oder SQL-Dateien eintragen.
4. `database/mysql-mariadb/schema.sql` einmalig in eine leere MySQL-/MariaDB-Datenbank importieren (zum Beispiel über phpMyAdmin → Importieren). Für SQLite gilt `database/sqlite/schema.sql`.
5. `config.local.example.php` nach `config.local.php` kopieren (außerhalb von `public/`) und Datenbankwerte eintragen. Zusätzlich einen zufälligen `installer_key` mit mindestens 64 Zeichen setzen (Passwortmanager verwenden, nicht selbst ausdenken).
6. `https://DEINE-DOMAIN/setup.php` aufrufen. Die Seite prüft Datenbankverbindung und Argon2id, verlangt den Installationsschlüssel und legt Team, erstes Teamleiterkonto, Mitgliedschaft und die Rollen `employee` und `team_lead` in einer Transaktion an. Das Passwort braucht mindestens 14 Zeichen.
7. Danach den Eintrag `installer_key` vollständig aus `config.local.php` entfernen.
8. Mit dem Teamleiterkonto anmelden und die Installation mit Testdaten prüfen: Testkonto anlegen, Passwortwechsel beim ersten Login, Testdienst eintragen, Frei-Antrag und Tausch mit zwei Konten, Druck und iCal.

Die Installationsseite akzeptiert nur HTTPS, prüft ein sitzungsgebundenes CSRF-Token, vergleicht den Schlüssel mit konstanter Laufzeit und verhindert per MySQL-Advisory-Lock parallele Installationen. Sie verweigert die Einrichtung, sobald ein Benutzer oder Team existiert. Ein unsicherer Passwort-Hash-Fallback existiert nicht. Mit SSH-Zugang gibt es als Alternative `bin/create-first-team.php`.

## C5. Konfiguration (`config.local.php`)

```php
<?php
declare(strict_types=1);

return [
    'database' => [
        'host' => 'DB_HOST', 'name' => 'DB_NAME',
        'user' => 'DB_USER', 'password' => 'DB_PASSWORD',
        // 'port' => 3306,
    ],
    // Nur bis zum Abschluss der Ersteinrichtung vorhanden:
    'installer_key' => 'ZUFALLSWERT_MIT_MINDESTENS_64_ZEICHEN',

    // Optional: nur nach bestätigter Proxy-Konfiguration eintragen.
    // Unterstützt einzelne IPs und CIDR-Netze; keine pauschalen Netze freigeben.
    'mobile' => [
        'allowed_origins' => ['https://localhost', 'capacitor://localhost'],
        // 'trusted_proxies' => ['203.0.113.10'],
    ],

    // Optionale ntfy-Benachrichtigungen (siehe unten):
    'ntfy' => [
        'enabled' => false,
        'base_url' => 'https://ntfy.sh',
        'teams' => [
            '1' => ['topic' => 'EIGENER_PRIVATER_TOPIC_TEAM_1', 'token' => 'OPTIONALER_TOKEN'],
        ],
    ],
];
```

- Die Datei liegt außerhalb von `public/`, steht in `.gitignore` und darf nicht in GitHub, Tickets, Screenshots oder Chats landen. Dateirechte nach Möglichkeit auf den Eigentümer beschränken (`chmod 600`).
- Alternativ lesen die Anwendung die Umgebungsvariablen `APP_DB_HOST`, `APP_DB_NAME`, `APP_DB_USER`, `APP_DB_PASSWORD` und optional `APP_DB_PORT`. Sie haben Vorrang vor der Datei.

**ntfy einrichten**

1. Pro Team einen eigenen, schwer erratbaren Topic anlegen (Zeichen `A–Z a–z 0–9 _ -`, höchstens 128). Als Schlüssel dient die **Team-ID**.
2. Bei geschützten Topics einen Zugriffstoken eintragen; öffentliche Topics brauchen keinen.
3. `base_url` muss mit `https://` beginnen. Ohne Eintrag wird `https://ntfy.sh` verwendet; ein eigener Server ist möglich.
4. `'enabled' => true` setzen. Die Teammitglieder abonnieren den Topic in der ntfy-App.
5. Die Tabelle `ntfy_notifications` ist Bestandteil der vollständigen Datenbankschemata. Für die bestehende Working-Datenbank muss sie bereits vorhanden sein; ein separates ntfy-Upgrade-Skript wird nicht mehr gepflegt.

Versendet wird per cURL (Zertifikatsprüfung aktiv), ersatzweise über PHP-Streams. Nachrichten enthalten nur Vornamen, Datum und Ereignisart. Der Versandstatus ist für die Teamleitung in der Verwaltung sichtbar (B4.6). Wer Zugriff auf den Topic hat, kann die Nachrichten lesen; behandle ihn wie ein Geheimnis. Ohne Konfiguration wird jede Nachricht als „Nicht konfiguriert“ markiert; die Anwendung funktioniert unverändert weiter.

## C6. Updates und Datenbankmigrationen

**Vor jedem Update**

1. Den freigegebenen Versionsstand und die dazugehörigen Änderungs- und Migrationshinweise prüfen.
2. Dateien und Datenbank sichern.
3. Änderungen und Migrationshinweise lesen.
4. Geänderte PHP-, JS- und CSS-Dateien hochladen, **ohne `config.local.php` zu überschreiben**. Die Einstiegsseiten enthalten Versionsparameter für den Browser-Cache; sie müssen mitkommen, sonst laden Browser alte Skripte.
5. Eine Datenbankanpassung nur ausführen, wenn sie für den vorhandenen Datenbestand ausdrücklich vorgesehen ist. Vorher Backup erstellen und den tatsächlichen Datenbankstand prüfen. Nach erfolgreicher Ausführung und Kontrolle wird das einmalige Anpassungsskript aus dem Repository entfernt.
6. Anmeldung, Mitarbeiteransicht, Teamleitungsansicht und die geänderte Funktion testen.

Für eine **neue, leere** Datenbank wird das passende vollständige Schema importiert. Ein vollständiges Schema niemals über eine bestehende Datenbank importieren.

**Working-Datenbank und temporäre Anpassungsskripte**

Auf Manitu existiert derzeit nur eine Working-/Testdatenbank und keine getrennte Produktionsdatenbank. Die erforderlichen bisherigen Datenmigrationen wurden auf dieser Datenbank bereits durchgeführt und kontrolliert. Deshalb werden keine Anpassungs- oder Upgrade-Skripte dauerhaft im Repository gesammelt.

Die vollständigen Schemata enthalten den aktuellen Tabellen-, Spalten-, Index- und Constraint-Stand. Reset-Skripte bleiben erhalten. Wenn künftig eine Änderung an der bestehenden Datenbank nötig ist, wird dafür bei Bedarf ein einmaliges Skript erstellt. Nach erfolgreicher Ausführung und Kontrolle wird dieses Skript entfernt; die resultierende Struktur wird im vollständigen Schema nachgeführt.

Die Modellauswahl in der Jahresplanung benötigt **keine** zusätzliche Migration. Ältere Einzelmigrationen (001–006) gibt es nicht mehr.

**Update-Checkliste**

- [ ] Freigegebenen Versionsstand geprüft
- [ ] Datenbank und Anwendung gesichert
- [ ] `config.local.php` geschützt und nicht überschrieben
- [ ] Erforderliche einmalige Datenbankanpassung ausgeführt und kontrolliert; Skript anschließend entfernt
- [ ] PHP-, JS- und CSS-Dateien samt Versionsparametern hochgeladen, Browser-Cache neu geladen
- [ ] Anmeldung und Abmeldung geprüft
- [ ] Mitarbeiteransicht, Teamleitungsansicht, Verwaltung und Jahresplanung geprüft
Zweck |
|---|---|---|
| MySQL/MariaDB | `database/mysql-mariadb/upgrade-absence-categories.sql` | Überführt alte Kategorie `elternzeit` nach `sonstiges` und setzt die aktuelle Kategorienprüfung |
| MySQL/MariaDB | `database/mysql-mariadb/upgrade-month-plan-published-at.sql` | Ergänzt bei älteren Datenbanken `published_at` und rekonstruiert den ersten Veröffentlichungszeitpunkt aus dem Audit |
| SQLite | `database/sqlite/upgrade-month-plan-published-at.sql` | Entsprechende Ergänzung und Rekonstruktion für ältere SQLite-Datenbanken |

Diese Skripte sind keine regulären Update-Schritte und dürfen nicht auf eine frisch mit dem vollständigen Schema angelegte Datenbank angewendet werden. Auf Manitu ist ausschließlich die MySQL-/MariaDB-Variante relevant. Vor einer erforderlichen Datenmigration ein vollständiges Backup erstellen. Niemals das vollständige Schema über eine bestehende Datenbank importieren.

Die Modellauswahl in der Jahresplanung benötigt **keine** zusätzliche Migration. Ältere Einzelmigrationen (001–006) gibt es nicht mehr.

**Update-Checkliste**

- [ ] Freigegebenen Versionsstand geprüft
- [ ] Datenbank und Anwendung gesichert
- [ ] `config.local.php` geschützt und nicht überschrieben
- [ ] Erforderliche Migrationen in richtiger Reihenfolge ausgeführt
- [ ] PHP-, JS- und CSS-Dateien samt Versionsparametern hochgeladen, Browser-Cache neu geladen
- [ ] Anmeldung und Abmeldung geprüft
- [ ] Mitarbeiteransicht, Teamleitungsansicht, Verwaltung und Jahresplanung geprüft
- [ ] Geänderte Funktion mit Testdaten geprüft
- [ ] Wiederherstellbarkeit der Sicherung nicht ungeprüft vorausgesetzt

## C7. Benutzer- und Teamverwaltung

Den Alltag erledigen die Teamleitungen in der Anwendung (siehe B6). Wichtige Regeln, die serverseitig erzwungen werden:

- Mindestens 14 Zeichen für Initial- und temporäre Passwörter; beim ersten Login wird der Wechsel erzwungen.
- Die letzte aktive Teamleitung eines Teams kann nicht entfernt oder deaktiviert werden; Deaktivierung und Entfernung laufen unter Sperre der Teamzeile, damit parallele Änderungen nicht alle Teamleitungen entfernen.
- Beim Entfernen aus einem Team bleibt das globale Konto bestehen, solange weitere Mitgliedschaften existieren; ohne weitere Mitgliedschaft wird es vollständig entfernt.
- Der Passwort-Reset betrifft das globale Konto und wird protokolliert.

## C8. Wartung und Reset-Skripte (nur Test- und Entwicklungsdaten)

Wartung nur mit aktueller Sicherung. Direkte SQL-Löschungen wirken sofort und sind in der Oberfläche nicht umkehrbar. Die folgenden Skripte sind **destruktiv** und nur für Daten bestimmt, die ausdrücklich als Testdaten freigegeben und gesichert sind:

| Datei | Wirkung |
|---|---|
| `reset-testdaten.sql` | löscht alle Dienste und Audit-Ereignisse aller Teams; Konten, Teams, Mitgliedschaften bleiben |
| `reset-rotation-2027.sql` | löscht alle Dienste des Jahres 2027 in allen Teams |
| `preview-reset-rotation.sql` | nur lesende Vorschau der Rotationsteams und Datensatzzahlen |
| `reset-rotation-all.sql` | entfernt alle Dienstplandaten (Dienste, Frei-Anträge, Tauschangebote, Monatsstatus, zugehörige Audit-Ereignisse) nur für Teams mit `schedule_model = 'rotation'`; Pool-Teams bleiben unberührt |

Ablauf für `reset-rotation-all.sql`: Datenbank wählen, zuerst `preview-reset-rotation.sql` ausführen, Team-IDs und Zahlen prüfen, erst bei stimmender Vorschau das Löschskript ausführen; danach müssen alle Restzähler 0 zeigen. Wird ein Team nach dem Reset in der Jahresplanung auf ein anderes Modell umgestellt, ist das möglich, sobald es keine Dienste mehr hat.

## C9. Sicherung und Wiederherstellung

Vor produktivem Betrieb ist ein dokumentierter Prozess nötig: regelmäßige Datenbanksicherung, getrennte und zugriffsgeschützte Ablage, Verschlüsselung der Sicherungen, Sicherung von Anwendungsversion und Konfiguration (Geheimnisse nicht ungeschützt ablegen), definierte Aufbewahrungsfristen und regelmäßige Wiederherstellungstests. Eine Sicherung gilt erst nach einer erfolgreich getesteten Wiederherstellung als verlässlich. Die Anwendung enthält keinen automatisierten Backup-/Restore-Ablauf.

## C10. Protokollierung

Audit-Ereignisse gibt es unter anderem für Dienständerungen, Mitarbeiterverwaltung, Frei-Anträge und Entscheidungen, Tauschumsetzung, Rotationsplätze, Jahresplan-Übernahmen (zusätzlich Tabelle `year_plan_runs`) und Wechsel des Dienstplanmodells. Einträge enthalten Identitäts-Schnappschüsse, sodass sie auch nach Löschen eines Kontos zuordenbar bleiben.

**Einschränkung:** Die Audit-Tabelle liegt in derselben Datenbank, ist nicht manipulationsgeschützt und wird nicht extern gespiegelt. Ein Datenbankadministrator kann Einträge ändern. Das Protokoll ist ein Nachvollziehbarkeitsmechanismus, kein revisionssicherer Nachweis. ntfy-Fehler schreiben zusätzlich eine Zeile ins PHP-Fehlerprotokoll (ohne Zugangsdaten).

## C11. Tests und Qualitätsprüfung

GitHub Actions (`.github/workflows/tests.yml`) führt PHP- und JavaScript-Prüfungen sowie MySQL-Integrationstests aus. Lokal oder auf einem Testserver:

| Befehl | Prüft |
|---|---|
| `npm test` | JavaScript-Domänenlogik |
| `php tests/year-planning-rules.php` | Rotationsmatrix, Blockarten, Ruhetage je Modell |
| `php tests/block-planning-rules.php`, `php tests/block-roster-generator.php` | Regeln und Generator des Blockmodells |
| `php tests/authorization.php` | zentrale Rollenentscheidung (SQLite) |
| `php tests/authorization-mysql.php`, `php tests/api-authorization.php`, `php tests/concurrency-team-membership.php` | Berechtigungen, HTTP-API, Parallelzugriff (MySQL 8) |
| `php tests/year-planning-models.php` | Jahresplanung: Rotation, Block, Pool, Mitarbeiterauswahl, Modellwechsel bei Übernahme |

Die MySQL-Tests benötigen eine Test-Datenbank mit frischem `schema.sql` und die Umgebungsvariablen `PLANUNG_TEST_DSN`, `PLANUNG_TEST_DB_USER`, `PLANUNG_TEST_DB_PASSWORD`. Der Modelltest legt eigene Teams an und läuft deshalb zuletzt. **Niemals gegen eine Produktivdatenbank ausführen.** Tests verwenden synthetische Daten.

## C12. Sicherheitsstatus

Der Stand ist ein Entwicklungsprototyp. Offene Punkte und Freigabekriterien (sicherer Passwort-Reset, unabhängige Audit-Sicherung, getestete Wiederherstellung, AVV/TOM und Hostingbedingungen, unabhängiger Sicherheitsreview, Datenschutzprüfung) stehen in [Architektur-und-Sicherheit.md](Architektur-und-Sicherheit.md). Bis dahin dürfen keine echten sensiblen Mitarbeiter- oder Dienstplandaten verarbeitet werden. HTTPS, Argon2id, CSRF-Schutz oder zentrale Speicherung allein bedeuten keine Produktivfreigabe.
