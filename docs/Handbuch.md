# Handbuch – Mitarbeiter und Teamleitung

**Geltungsbereich:** Webanwendung und Smartphone-App „Dienstplanung“
**Stand:** 20.12.2026
**Freigabestatus:** Entwicklungsstand. Bis zur formellen Produktivfreigabe ausschließlich synthetische Testdaten verwenden (siehe [Architektur-und-Sicherheit.md](Architektur-und-Sicherheit.md), Abschnitt 7).

| Teil | Zielgruppe |
|---|---|
| [Teil A](#teil-a--mitarbeiter) | Mitarbeiter: Dienstplan, Frei-Antrag, Diensttausch, Export, Smartphone-App |
| [Teil B](#teil-b--teamleitung) | Teamleitung (`team_lead`): Jahresplanung, laufender Betrieb, Monitoring, Teamverwaltung |

Installation, Konfiguration und Wartung stehen in [betrieb.md](betrieb.md); Planungslogik und Sicherheitskonzept in [Architektur-und-Sicherheit.md](Architektur-und-Sicherheit.md).

---

# Teil A – Mitarbeiter

## A1. Anmeldung und Konto

Öffne die Dienstplan-Adresse deines Teams (nur HTTPS) und melde dich mit E-Mail-Adresse und Passwort an. Hat die Teamleitung dein Konto neu angelegt oder dein Passwort zurückgesetzt, musst du beim ersten Login ein eigenes Passwort festlegen (mindestens 14 Zeichen). Teile dein Passwort niemals mit anderen.

Unter **Kontoeinstellungen** änderst du Anzeigename, E-Mail-Adresse (zugleich Anmeldeadresse) und Passwort. Zum Speichern ist das aktuelle Passwort nötig. Dort siehst du auch deine registrierten App-Geräte und kannst sie widerrufen.

## A2. Dienstplan ansehen

- Der Dienstplan ist ein Monatskalender; mit **Zurück** und **Weiter** wechselst du den Monat.
- Dienste über Mitternacht beginnen am eingetragenen Tag; der Teil nach Mitternacht erscheint auch am Folgetag.
- In deiner persönlichen Ansicht sind deine Dienste rot markiert.
- Der Monatsstatus (Entwurf, Bearbeitung, Fertig) steht am Kalender und wird von der Teamleitung gepflegt.
- Mit Teamleitungsrechten wechselst du über **Eigener Dienstplan** in die Mitarbeiteransicht und über **Zur Teamleitungsansicht** zurück.

## A3. Offene Dienste im Poolmodell übernehmen

Im **Poolmodell** zeigt der Kalender offene Früh-, Spät- und Nachtdienste. Wähle **Dienst übernehmen**. Das System prüft, ob der Dienst noch offen ist und keine Überschneidung mit deinen Diensten entsteht. Eine Genehmigung ist nicht nötig; die Teamleitung kann Dienste aber zuweisen oder eine Übernahme wieder freigeben.

## A4. Antrag auf Frei

1. Wähle bei deinem Dienst **Antrag Frei** und bestätige.
2. Der Dienst bleibt bis zur Entscheidung im Plan (pro Dienst nur ein offener Antrag).
3. Bei Genehmigung wird der Dienst entfernt und der Monat auf **Bearbeitung** gesetzt; die Teamleitung plant die Lücke neu. Bei Ablehnung bleibt der Dienst bestehen; du kannst erneut beantragen. Frühere Ablehnungen siehst du unter **Deine abgelehnten Frei-Anträge**.

## A5. Diensttausch

1. Wähle bei deinem Dienst **Tausch anbieten**, dann Tauschpartner und Gegendienst, und sende das Angebot.
2. Dein Tauschpartner nimmt an oder lehnt ab.
3. Nach beidseitiger Zustimmung setzt die Teamleitung den Tausch im Plan um. Sie entscheidet nicht über die Zustimmung. Vor der Umsetzung prüft das System erneut, ob die Dienste noch existieren und keine Überschneidung entsteht.

Status: *Abgelehnt* (Plan unverändert), *Angenommen* (wartet auf Umsetzung), *Umgesetzt*.

## A6. Benachrichtigungen

Bei geöffneter Anwendung werden neue Hinweise etwa alle 30 Sekunden nachgeladen. Zusätzlich kann dein Team **ntfy-Teamnachrichten** nutzen, wenn die Administration sie eingerichtet hat: bei Änderung des Monatsstatus, Entscheidung über einen Frei-Antrag und Umsetzung eines Tauschs (nur Vorname und Datum). Ob jemand eine Nachricht gelesen hat, ist nicht feststellbar – schau bei wichtigen Änderungen in den Kalender.

## A7. Drucken und iCal-Export

- **Drucken** öffnet den Browser-Druckdialog (Querformat); dort ist auch „Als PDF speichern“ möglich.
- **iCal exportieren** lädt die Dienste des angezeigten Monats als `.ics`-Datei (Europe/Berlin). Mitarbeiter erhalten nur ihre eigenen Dienste, die Teamleitungsansicht den ganzen Monat.
- Ein Export ist eine Momentaufnahme; nach Änderungen erneut exportieren.

## A8. Smartphone-App

Die App nutzt dieselben Konten, Teams und Berechtigungen wie die Webanwendung. Sie ist für Android verfügbar; die iOS-Plattform ist vorbereitet, aber noch nicht abgenommen. Auf Windows und macOS wird der Browser verwendet. Eine Internetverbindung ist erforderlich; es werden keine Dienstplandaten offline gespeichert.

**Anmelden.** Melde dich mit denselben Zugangsdaten wie im Browser an. Du wählst, ob die Sitzung nach einem App-Neustart wiederhergestellt wird: per **biometrischer Entsperrung**, per **„Angemeldet bleiben“** ohne Biometrie oder gar nicht (dann ist nach einem Neustart eine neue Anmeldung nötig). Melde dich auf gemeinsam genutzten Geräten ab.

**Navigation.** Unten stehen **Kalender**, **Vorgänge** und **Mehr** (Abmeldung).

- *Kalender:* Monatskalender mit Wechsel zwischen persönlicher Ansicht und Teamübersicht. Ein Tipp auf den Tag öffnet die Tagesdetails mit den Aktionen **Frei**, **Tausch** und **Teilen** für eigene Dienste. Für einen Tausch wählst du zuerst deinen Dienst und tippst dann den gewünschten Gegendienst im Teamkalender an.
- *Vorgänge:* Frei-Anträge, Tauschangebote (eingehende kannst du annehmen oder ablehnen) und Dienstplanänderungen beziehen sich auf den im Kalender gewählten Monat; Abwesenheiten werden für das ganze Jahr angezeigt. Teamleitungen sehen Änderungen getrennt nach eigenen und Teamänderungen.
- *Export und Teilen:* Den eigenen Monatsplan kannst du als iCal exportieren (den Team-Monatsplan nur als Teamleitung). Einzelne Dienste lassen sich als Text, Bild oder PDF über das Teilen-Menü weitergeben. Gib Dienstplandaten nur an Berechtigte weiter.

Kontoeinstellungen, Passwortänderung und Geräteverwaltung erfolgen weiterhin in der Webanwendung. Native Push-Nachrichten gibt es nicht; ntfy-Teamnachrichten sind davon unabhängig.

## A9. Noch nicht verfügbar

- Urlaubs-/Fortbildungsanträge und persönliche Blocktage;
- E-Mail- und persönliche Push-Benachrichtigungen;
- Arbeitszeitkonto und Erfassung tatsächlicher Einsätze während einer Nachtbereitschaft.

Melde fachliche Fehler der Teamleitung und ändere Dienste nicht eigenmächtig außerhalb von Antrag und Tausch. Exportierte Kalender und Ausdrucke liegen außerhalb der Anwendung – bewahre sie geschützt auf und trage im Entwicklungsstand keine echten sensiblen Daten ein.

---

# Teil B – Teamleitung

Die Arbeit hat zwei Phasen: der **Planungsmodus** am Jahresanfang (Stammdaten, Modelle berechnen und vergleichen, übernehmen) und der **Betriebsmodus** (Abwesenheiten, Anträge, Tausche, Korrekturen). Auch ein sorgfältig erzeugter Jahresplan ist nur ein Ausgangsplan; Prüfung, Anpassung und Besetzung bleiben bei der Teamleitung.

## B1. Voraussetzungen für die Planung

Erst Daten vervollständigen, dann berechnen.

1. **Konten prüfen.** Alle Planenden sind aktive Teammitglieder mit Mitarbeiterrolle; Ausgeschiedene sind deaktiviert oder entfernt. Die Teamleitung plant nur mit, wenn du sie bei der Mitarbeiterauswahl ankreuzt.
2. **Wochenstunden hinterlegen** (Verwaltung → *Monatliche Sollstunden festlegen*): je Mitarbeiter die vertraglichen Wochenstunden mit dem Monat, ab dem sie gelten (z. B. 40,00 h = 100 %, 32,00 h = 80 %). Ein Eintrag gilt, bis ein neuer folgt; frühere Monate behalten ihren Wert. Der Monatswert ist `Wochenstunden × 52 ÷ 12`; alternativ ist ein festes Monatssoll möglich. Die Wochenstunden steuern die proportionale Dienstverteilung und die Kapazitätsprüfung. Das Planungs-Stundenkonto ist ein Richtwert, keine Abrechnung.
3. **Abwesenheiten erfassen** (Verwaltung → *Mehrtägige Abwesenheiten*): Urlaub, Fortbildung, Sonstiges; Enddatum ist der letzte Abwesenheitstag. *Fest* ist eine harte Sperre, *vorläufig* nur bei entsprechender Option bei der Berechnung. Eine Abwesenheit löscht keine Dienste – Überschneidungen erscheinen als Konflikt. Das Team sieht nur „Abwesend“, Gründe und Notizen sehen nur Teamleitungen; trage keine echten Gesundheitsdaten ein.
4. **Zieljahr prüfen.** Im Zieljahr dürfen noch keine Dienste gespeichert sein. Testdienste setzt die Administration zurück ([betrieb.md](betrieb.md), Abschnitt 7).

## B2. Jahresplanung mit Modellauswahl

Die Seite **Jahresplanung** (Verwaltung → Schaltfläche, `/jahresplanung.php`) berechnet **jedes Modell schreibfrei** als Vorschau. Das gespeicherte Teammodell muss vorher nicht festgelegt sein; es wird erst mit der Übernahme gesetzt.

| Modell | Prinzip | Voraussetzung |
|---|---|---|
| **Rotation** | Sechs Rotationsplätze durchlaufen eine feste Sechs-Wochen-Matrix; Werktagsblöcke Mo–Do (FD/SD/ND), Wochenendblöcke Fr–So (-WE). | Sechs Rotationsplätze mit ausgewählten Personen |
| **Block** | Tagesgenauer Generator; jeden Tag je ein Früh-, Spät- und Nachtdienst in Blöcken von zwei oder vier Tagen derselben Schichtart. | Genau sechs ausgewählte Mitarbeiter |
| **Pool** | Es werden keine Personen zugeordnet; Mitarbeiter übernehmen offene Dienste selbst. Geprüft wird, ob die Besetzung mit Mitarbeitern, Wochenstunden und Abwesenheiten gedeckt werden kann. | Mindestens ein Mitarbeiter |

**Ablauf**

1. Team und Planungsjahr (2027–2035) wählen, dann das Modell.
2. Unter **Beteiligte Mitarbeiter** die Personen ankreuzen (Standard: alle aktiven Mitglieder).
3. Nur Rotation: den sechs Rotationsplätzen je eine Person zuordnen und speichern.
4. Optional: **Vorläufige Abwesenheiten wie feste behandeln**.
5. **[Modell] berechnen** oder **Alle Modelle berechnen und vergleichen** (Rotation dabei nur mit der Standard-Ruhezeitvariante). Jede Änderung der Eingaben verwirft die Vorschauen.
6. Ergebnis prüfen und mit **[Modell]-Plan übernehmen** entscheiden.

**Ergebnis lesen.** Die Vorschau zeigt Zusammenfassung (Dienste, Konflikte, Kapazität, Stundenpuffer), Planungskonflikte mit Datum und Hinweis (Dienst in Abwesenheit, zu kurze Ruhezeit, Notbesetzung, im Pool zu wenige Verfügbare oder zu wenig Monatskapazität), Abwesenheiten im Jahresverlauf, eine Mitarbeitertabelle (Dienste Ist/Soll, Nacht- und Wochenendbelastung, freie Wochenenden) und den Modellvergleich. Bei Rotation werden die sechs Startphasen und zwei Ruhezeitvarianten (1/2 freie Tage bzw. strenge 24/48-Stunden-Regel) verglichen. Findet das Blockmodell keine regelkonforme Fortsetzung, erstellt es eine **Notbesetzung** und markiert die Tage als Konflikt; mit nur sechs Personen kann eine längere Abwesenheit die Besetzung rechnerisch unmöglich machen. Ein Konflikt verhindert die Übernahme nicht – prüfe vorher, ob jemand in einer Abwesenheit eingeteilt ist, Ruhezeiten vertretbar und Nacht-/Wochenenddienste ausgewogen sind.

**Regeln im Überblick**

| Thema | Rotation | Block | Pool |
|---|---|---|---|
| Ruhe nach Früh/Spät | 1 freier Kalendertag | 1 freier Kalendertag | – |
| Ruhe nach Nacht | 2 freie Kalendertage | 3 freie Kalendertage | – |
| Blöcke | 4 Tage (Mo–Do), 3 Tage (Fr–So), Wochenendblöcke ungeteilt | 2 oder 4 Tage, gleiche Schichtart | – |
| Feste Abwesenheit | möglichst vermieden, sonst Konflikt | harte Sperre | reduziert Verfügbarkeit |
| Freie Wochenenden | mind. zwei je Sechs-Wochen-Zyklus | möglichst viele | – |
| Belastung | proportional zu Wochenstunden | proportional zu Wochenstunden | fairer Anteil nach Stunden und Verfügbarkeit |

Der Morgen nach der letzten Nachtschicht zählt nie als freier Tag. Ein Nachtdienst zählt für Belastung, Abdeckung und Ruhezeiten als voller Dienst; die Nachtanrechnung (Standard 12,5 %) wirkt nur auf das Planungs-Stundenkonto. Die Bewertungslogik steht in [Architektur-und-Sicherheit.md](Architektur-und-Sicherheit.md), Abschnitt 4.

**Übernehmen.** Nach einer Sicherheitsabfrage wird das Teammodell gesetzt (Rotation und Block → Rotationsmodell, Pool → Poolmodell, im Audit vermerkt) und der Plan geschrieben. Bereits vorhandene Dienste werden **nie überschrieben**. Die Übernahme ist gesperrt (die Seite nennt den Grund), wenn

- sich die Vorschau seit der Berechnung geändert hat,
- im Zieljahr schon Dienste existieren,
- das Team bereits Dienste unter einem anderen Modell hat (ein Modellwechsel geht nur, solange das Team keinen Dienst hat – das Modell lässt sich auch unter Verwaltung → *Dienstplanmodell festlegen* setzen),
- bei Rotation/Block die vertragliche Kapazität oder die Wochenstunden ab Januar nicht ausreichen.

**Konflikte bestehender Dienste.** **Aktuelle Konflikte prüfen** (unten auf der Seite) prüft gespeicherte Dienste auf feste Abwesenheiten und zu kurze Ruhezeiten und zeigt Ersatzvorschläge an, trägt aber nie automatisch etwas ein.

## B3. Betriebsmodus

Änderungen verändern den echten Dienstplan; prüfe danach die Besetzung.

- **Abwesenheiten:** erfassen wie in B1. Überschneidende Dienste musst du neu besetzen; ein Monat auf *Fertig* kann dadurch auf *Bearbeitung* zurückgehen.
- **Frei-Anträge** (*Offene Anträge auf Frei*): Genehmigen entfernt den Dienst und kann eine Lücke erzeugen; Ablehnen lässt ihn bestehen. Beide Entscheidungen werden protokolliert und lösen eine ntfy-Nachricht aus.
- **Diensttausche** (*Angenommene Tausche – Umsetzung ausstehend*): beide Dienste und die Besetzung prüfen, dann **In Dienstplan übernehmen**. Ein Tausch vertauscht nur die Personen, entfernt aber keinen Dienst.
- **Dienste manuell eintragen:** Tag und Mitarbeiter wählen, Dienstart-Vorlage oder eigene Uhrzeit festlegen, speichern, Besetzungsprüfung kontrollieren. Dienstart-Vorlagen werden nur im Browser gespeichert und nicht zwischen Geräten synchronisiert.

| Kürzel | Dienst | Standardzeit |
|---|---|---|
| FD / FD-WE | Frühdienst | 06:00–14:00 |
| SD / SD-WE | Spätdienst | 14:00–22:00 |
| ND / ND-WE | Nachtdienst | 22:00–06:00 |

- **Besetzung und Monatsstatus:** Die Besetzungsprüfung zeigt minutengenau, ob jederzeit mindestens eine Person im Dienst ist; offene Pooldienste zählen nicht als besetzt. Der Monatsstatus *Entwurf / Bearbeitung / Fertig* ist eine organisatorische Kennzeichnung, keine rechtsverbindliche Freigabe. Setze einen Monat erst nach erneuter Prüfung auf *Fertig*; jede Statusänderung löst eine ntfy-Nachricht aus.
- **ntfy kontrollieren** (Verwaltung → *ntfy-Benachrichtigungen*): zeigt nur nicht bestätigte Nachrichten. Der Fachvorgang ist immer vorher gespeichert; ein Versandfehler macht ihn nicht rückgängig. Bei *fehlgeschlagen* oder *ausstehend* informierst du das Team anderweitig und startest **Erneut senden**. „Nicht konfiguriert“ bedeutet, dass die Administration ntfy für das Team noch einrichten muss.

## B4. Dienstplansicherung

Unter Verwaltung → **Dienstplansicherung** sicherst du alle im gewählten Kalenderjahr als *Fertig* markierten Monate mit **Fertige Monate jetzt sichern**. Unveränderte Monate werden nicht erneut gespeichert; ein geänderter und erneut fertiggestellter Monat erhält eine neue, unveränderliche Version (mit Zeitpunkt, Ersteller und SHA-256-Prüfsumme). Mit **Ausgewählte Monate wiederherstellen** ersetzt du die aktuellen Dienste der gewählten Monate (bis zu zwölf Sicherungen gleichzeitig) atomar durch die gewählten Versionen. Die Wiederherstellung wird protokolliert und ist nicht automatisch umkehrbar; frühere Versionen bleiben erhalten. Sichere vor größeren Änderungen und nach Fertigstellung eines Monats.

## B5. Monitoring

**Monitoring** wertet Team und Kalenderjahr aus: Balkenübersichten für *Dienste gesamt*, *Nachtdienste*, *vollständig freie Wochenenden* (kein Dienst Fr–So) und *Dienststunden pro Woche* (proportionale Verteilung der 168 Abdeckungsstunden nach Wochenstunden; Mitglieder mit Teamleitungsrolle fehlen hier bisher, auch wenn sie im Blockmodell planen) sowie Detailtabellen zu Dienstbelastung, Wochenendbelastung und **Planungs-Stundenkonto** (Soll, angerechnete Ist-Stunden, Differenz; Nachtanteil teamweit unter Verwaltung → *Vergütung des Nachtdienstes*, Standard 12,5 %; Dienste über Mitternacht und Quartalsgrenzen werden zeitanteilig zugeordnet). Ein ausgeglichenes Stundenkonto bedeutet nicht automatisch eine ausgewogene Verteilung von Nacht- und Wochenenddiensten.

## B6. Teams und Mitglieder

- **Weiteres Team anlegen:** Es startet ohne Modell; die anlegende Person wird dessen Teamleitung. Mehrere Teamleitungen pro Team sind möglich, jede mit eigenem Konto.
- **Poolteam:** Alternativ zur Jahresplanung erzeugt **Dienstplan – Vorlagen** den Jahres-Poolplan (bricht ab, wenn im Jahr schon Dienste existieren). Offene Dienste lassen sich zuweisen, Zuordnungen aufheben (Dienst bleibt offen) oder löschen.
- **Teammitglieder verwalten:** Konto mit Name, E-Mail und Initialpasswort anlegen (optional mit Teamleitungsrolle), Teamzugang aktivieren/deaktivieren (wirkt nur auf dieses Team), temporäres Passwort setzen (Wechsel beim nächsten Login erzwungen), Kalenderfarbe ändern, Mitglied entfernen, App-Geräte des Teams einsehen und für das Team sperren oder dauerhaft widerrufen.

Initial- und temporäre Passwörter brauchen mindestens 14 Zeichen und gehören über einen getrennten sicheren Kanal zum Mitarbeiter. Die **letzte aktive Teamleitung** kann weder deaktiviert noch entfernt werden; niemand kann sich selbst aus dem Team entfernen. Entfernst du ein Mitglied, bleibt sein globales Konto bestehen, solange es weitere Mitgliedschaften hat.

## B7. Empfohlener Arbeitsrhythmus

**Vor dem Planungsjahr:** Konten prüfen → Wochenstunden mit Gültigkeitsmonat hinterlegen → alle Abwesenheiten erfassen → in der Jahresplanung Beteiligte wählen und alle Modelle berechnen (vorläufige Abwesenheiten mit und ohne Sperre) → Konflikte, Belastung und Wochenenden bewerten → übernehmen und Monate kontrollieren.

**Laufend:** Abwesenheiten zeitnah erfassen → Frei-Anträge regelmäßig entscheiden → angenommene Tausche umsetzen → nach jeder Änderung Besetzung prüfen → ntfy-Status beachten → fertige Monate sichern → Monitoring nutzen.

## B8. Grenzen und Verantwortung

Die Anwendung unterstützt die Planung, ersetzt aber keine Prüfung gesetzlicher, tariflicher oder betrieblicher Arbeitszeitvorgaben (Pausen, Höchstarbeitszeit, Feiertage). Die Suchverfahren sind Heuristiken ohne Optimalitätsgarantie, und es ist nicht garantiert, dass jeder Konflikt erkannt wird. Die Gutschrift von Sollstunden bei Urlaub, Fortbildung und Elternzeit ist rechtlich noch nicht festgelegt und wird nicht zusätzlich abgezogen.
