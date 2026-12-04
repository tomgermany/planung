# Anforderungskonzept – Dienstplanung

**Status:** Fachlicher Erstentwurf  
**Stand:** 04.12.2026  
**Ziel:** Gemeinsame Grundlage für Fachkonzept, Architektur und spätere Umsetzung

## 1. Ziel und Gegenstand

Entwickelt werden soll eine Webanwendung zur Planung, Veröffentlichung und Verwaltung des Dienstplans eines Teams. Die Anwendung soll den laufenden Dienstbetrieb unterstützen und später zusätzlich über Smartphone-Apps für Android und iOS nutzbar sein.

Die Webanwendung wird zuerst entwickelt. Die spätere App greift auf dieselbe Anwendungslogik und Datenbasis zu. Es darf keine voneinander unabhängigen Dienstplanstände geben.

Dieses Dokument hält die bisher besprochenen Anforderungen fest. Es ist ein fachlicher Entwurf und noch keine abschließende technische Spezifikation.

## 2. Grundlegende Rahmenbedingungen

- Der Betrieb muss an allen sieben Wochentagen einschließlich Samstagen, Sonntagen und Feiertagen abgedeckt werden.
- Die abzudeckende Zeitspanne beträgt 24 Stunden täglich.
- Zu jeder Zeit muss mindestens eine Person eingeteilt sein.
- Der Teamleiter kann abhängig vom Bedarf weitere Mitarbeiter einteilen.
- Mitarbeiter haben unterschiedliche vertragliche Arbeitszeitumfänge.
- Die Anwendung muss mehrere Monate im Voraus planbar sein.
- Der Teamleiter kann Schichtmodelle als Vorlagen hinterlegen und verwalten.

## 3. Benutzerrollen und Berechtigungen

### 3.1 Mitarbeiter

Mitarbeiter können:

- veröffentlichte Dienstpläne einsehen;
- ihre eigenen Dienste und Monatsübersichten einsehen;
- Änderungswünsche an den Teamleiter richten;
- Abwesenheiten wie Urlaub oder Fortbildung beantragen;
- persönliche Blocktage im Rahmen des festgelegten Monatskontingents eintragen;
- Schichttausche mit anderen Mitarbeitern vorschlagen und bestätigen;
- den Status ihrer Anträge und Tausche verfolgen;
- für sie bestimmte Änderungs- und Zugriffsbenachrichtigungen einsehen.

### 3.2 Teamleiter

Die Rolle **Teamleiter** kann mehreren Mitarbeitern gleichzeitig zugewiesen werden. Es gibt keine technisch festgelegte Einzelperson als alleinigen Teamleiter.

Teamleiter können zusätzlich zu den Mitarbeiterfunktionen:

- Mitarbeiterkonten und Rollen verwalten;
- individuelle Arbeitszeitumfänge hinterlegen;
- Schichtmodelle einrichten und ändern;
- Dienstpläne erstellen, bearbeiten und abschnittsweise veröffentlichen;
- Änderungs- und Abwesenheitsanträge genehmigen oder ablehnen;
- administrative Zugriffe im Rahmen des Sicherheitskonzepts ausführen;
- Planungs- und Änderungsprotokolle einsehen.

Bei jeder Aktion muss eindeutig erkennbar sein, welcher angemeldete Teamleiter sie ausgeführt hat. Gemeinsame oder anonyme Administratorkonten sind daher nicht vorgesehen.

## 4. Schichtmodelle und Dienstplanung

### 4.1 Schichtvorlagen

Der Teamleiter kann zu Beginn und später bei Bedarf feste Schichtmodelle definieren. Eine Vorlage enthält mindestens:

- Bezeichnung der Schicht;
- Beginn;
- Ende;
- daraus berechnete Dauer;
- gegebenenfalls eine Kennzeichnung für Dienste über Mitternacht.

Beispielhafte Vorlagen (nur zur Illustration):

| Schicht | Beginn | Ende |
|---|---:|---:|
| Frühdienst | 06:00 | 14:00 |
| Spätdienst | 14:00 | 22:00 |
| Nachtdienst | 22:00 | 06:00 |

Die tatsächlichen Zeiten werden vom Teamleiter festgelegt. Vorlagen sind Hilfsmittel und keine unveränderlichen Vorgaben. Der Teamleiter kann bei Bedarf auch individuelle Anfangs- und Endzeiten für einen Dienst eintragen, ohne die Vorlage dauerhaft zu verändern.

Dienste über Mitternacht müssen korrekt berechnet und eindeutig einem Diensttag zugeordnet werden. Die fachliche Regel für die Zuordnung ist in der Detailkonzeption festzulegen.

### 4.2 Besetzung

- Die Mindestbesetzung beträgt zu jeder Zeit eine Person.
- Der Teamleiter kann weitere Mitarbeiter einteilen.
- Die Anwendung soll Zeiträume mit fehlender Mindestbesetzung deutlich anzeigen.
- Zusätzlicher Personalbedarf wird durch den Teamleiter festgelegt.
- Die Anwendung soll Überschneidungen, fehlende Besetzung und relevante Konflikte sichtbar machen. Welche Konflikte eine Veröffentlichung blockieren, wird in der Detailkonzeption festgelegt.

### 4.3 Vorausplanung und Veröffentlichung

Der Teamleiter kann mehrere Kalendermonate im Voraus planen.

Die Veröffentlichung kann abschnittsweise erfolgen. Beispielsweise kann ein Monat bereits verbindlich veröffentlicht sein, während der folgende Monat noch im Entwurf ist.

Für Dienstplanabschnitte gelten mindestens diese Zustände:

1. **Entwurf:** Nur für Teamleiter sichtbar.
2. **Veröffentlicht:** Für die Mitarbeiter sichtbar und als gültiger Plan gekennzeichnet.
3. **Nachträglich geändert:** Eine Änderung an einem bereits veröffentlichten Plan ist erfolgt und wird nachvollziehbar angezeigt.

Ein unveröffentlichter Entwurf darf nicht versehentlich als verbindlicher Dienstplan erscheinen. Der Status muss in der Oberfläche klar erkennbar sein.

## 5. Arbeitszeit und Monatsübersicht

Ein eigenes Arbeitszeitkonto ist zunächst kein Muss.

Für jeden Mitarbeiter soll der Dienstplan je Kalendermonat mindestens anzeigen:

- vertragliche bzw. hinterlegte monatliche Sollstunden;
- Summe der geplanten Dienststunden;
- Differenz zwischen Soll und geplanter Zeit.

Die Berechnung muss unterschiedliche Arbeitszeitumfänge berücksichtigen. Die konkrete Berechnungsregel für Monats-Sollstunden (z. B. Umgang mit Teilzeit, Eintritt/Austritt und Abwesenheiten) ist noch festzulegen.

Die Architektur soll eine spätere Anbindung an ein externes Arbeitszeitkonto ermöglichen. Dafür sollen geeignete Schnittstellen vorgesehen werden, insbesondere zum Import von Zeitkontenwerten und zum Export geplanter Dienste bzw. Stunden. Ein bestimmtes Fremdsystem ist derzeit nicht vorgegeben.

## 6. Änderungswünsche von Mitarbeitern

Ein Mitarbeiter kann eine Änderung seines Dienstes beantragen oder ein Problem bzw. einen Änderungsbedarf melden.

Ablauf:

1. Der Mitarbeiter übermittelt den Änderungswunsch.
2. Der bestehende Dienstplan bleibt zunächst unverändert.
3. Ein Teamleiter prüft den Antrag.
4. Der Teamleiter genehmigt oder lehnt ihn ab.
5. Nur eine Genehmigung führt zur entsprechenden Änderung des Dienstplans.
6. Entscheidung und resultierende Planänderung werden protokolliert.

Der Mitarbeiter kann den Bearbeitungsstatus seines Antrags einsehen.

## 7. Schichttausch zwischen Mitarbeitern

Ein Schichttausch ist ein eigener Vorgang und benötigt keine zusätzliche Genehmigung durch einen Teamleiter.

Ablauf:

1. Ein Mitarbeiter schlägt einem anderen Mitarbeiter einen konkreten Tausch vor.
2. Der zweite Mitarbeiter muss dem Tausch ausdrücklich zustimmen.
3. Erst nach Zustimmung beider Beteiligten wird der Tausch in den Dienstplan übernommen.
4. Der Tausch wird mit beiden Personen, den betroffenen Diensten und Zeitpunkten dokumentiert.

Ein einseitiger Vorschlag darf den Dienstplan nicht verändern. Die Anwendung soll vor Übernahme prüfen, ob der Tausch zu einer Unterbesetzung oder einem sonstigen erkennbaren Planungskonflikt führt. Die genaue Behandlung eines Konflikts (Warnung oder technische Sperre) ist noch festzulegen.

## 8. Abwesenheiten und Blocktage

### 8.1 Genehmigungspflichtige Abwesenheiten

Mitarbeiter können Abwesenheiten wie insbesondere folgende beantragen:

- Urlaub;
- Fortbildung;
- sonstige Abwesenheit.

Der Teamleiter entscheidet über den Antrag. Erst nach Genehmigung wird die Abwesenheit als genehmigt im Dienstplan bzw. in der Verfügbarkeitsübersicht geführt. Der Status muss eindeutig erkennbar sein.

### 8.2 Persönliche Blocktage

Mitarbeiter können eine noch festzulegende Anzahl von Tagen je Monat im Voraus blockieren. Diese Tage signalisieren, dass der Mitarbeiter an diesen Tagen unbedingt frei benötigt.

Regeln:

- Das monatliche Kontingent wird zentral durch die Anwendung begrenzt.
- Blocktage sind für Teamleiter und Team sichtbar.
- Der Teamleiter berücksichtigt sie bei der Planung und respektiert sie grundsätzlich.
- Ein Blocktag ist nicht mit genehmigtem Urlaub gleichzusetzen.
- Eine Einteilung an einem Blocktag ist nur nach vorheriger Absprache zwischen Teamleiter und betroffenem Mitarbeiter möglich.
- Eine vereinbarte Änderung bzw. Aufhebung des Blocktags wird dokumentiert.

Die Anzahl der Blocktage, der Zeitraum für die Vorausmeldung und der Umgang mit nachträglichen Änderungen sind noch festzulegen.

## 9. Benachrichtigungen

Die Anwendung soll relevante Vorgänge für die jeweils betroffenen Personen sichtbar machen. Dazu gehören mindestens:

- Veröffentlichung eines Dienstplanabschnitts;
- nachträgliche Änderung eines veröffentlichten Dienstes;
- Eingang und Entscheidung eines Änderungs- oder Abwesenheitsantrags;
- Vorschlag, Bestätigung oder Ablehnung eines Schichttauschs;
- administrative Zugriffe auf Mitarbeiterdaten.

Benachrichtigungen sollen später auch auf Smartphones nutzbar sein. Bei sicherheitsrelevanten administrativen Zugriffen muss die Benachrichtigung so gestaltet werden, dass sie nicht allein vom zugreifenden Teamleiter unterdrückt werden kann. Der konkrete Benachrichtigungskanal und die Absicherung gegen Manipulation sind technisch zu spezifizieren.

## 10. Änderungs- und Zugriffsprotokoll

Die Anwendung benötigt ein nachvollziehbares Protokoll. Es soll insbesondere enthalten:

- handelnde Benutzeridentität;
- Rolle zum Zeitpunkt der Aktion;
- Datum und Uhrzeit;
- Art der Aktion;
- betroffene Person bzw. betroffener Dienstplaneintrag;
- vorheriger und neuer Wert, soweit anwendbar;
- Entscheidung und Begründung, sofern vorhanden;
- bei administrativen Datenzugriffen: Anlass und Umfang des Zugriffs.

Es muss durchgängig erkennbar sein, welcher Teamleiter welche Aktion ausgeführt hat. Auch Mitarbeiteraktionen wie Schichttausch und Blocktagänderungen sind zu dokumentieren.

Normale Benutzer und Teamleiter dürfen Protokolleinträge nicht nachträglich unbemerkt verändern oder löschen können. Die technische Umsetzung muss Manipulationsversuche erkennbar machen. Ein vollständig unabhängiger, manipulationssicherer Nachweis erfordert gegebenenfalls eine zusätzliche Vertrauensinstanz außerhalb des normalen Hosting-Kontos.

## 11. Sicherheits- und Datenschutzanforderungen

Die Sicherheitsanforderungen sind eine grundlegende Architekturvorgabe und müssen von Anfang an berücksichtigt werden.

### 11.1 Verschlüsselte Kommunikation

- Sämtliche Verbindungen zwischen Browser bzw. Smartphone und Anwendung müssen verschlüsselt erfolgen.
- Es ist ausschließlich HTTPS mit zeitgemäßem TLS vorzusehen.
- Unsichere unverschlüsselte Zugriffe dürfen nicht zugelassen werden.
- Auch Verbindungen zu externen Schnittstellen müssen verschlüsselt sein.

### 11.2 Verschlüsselte Speicherung

Alle gespeicherten personenbezogenen und dienstplanbezogenen Inhalte müssen verschlüsselt sein. Das umfasst insbesondere:

- Datenbankinhalte;
- Dateien und Anhänge, falls später vorgesehen;
- Sicherungen und Backups;
- Exporte und temporäre Ablagen;
- Protokolle, soweit sie vertrauliche Inhalte enthalten.

Schlüssel und Klartext dürfen nicht gemeinsam so abgelegt werden, dass der Hosting-Anbieter beides eigenständig nutzen kann.

### 11.3 Kein Klartextzugriff durch den Hosting-Anbieter

Die Zielanforderung lautet, dass der Webspace-Anbieter die fachlichen Inhalte der Anwendung nicht im Klartext lesen kann.

Eine reine Festplatten- oder Datenbankverschlüsselung erfüllt diese Anforderung nicht, wenn der Server während der Verarbeitung auf Klartext und Schlüssel zugreifen kann.

Deshalb ist eine Architektur mit clientseitiger Verschlüsselung und Entschlüsselung zu prüfen. Der Server soll verschlüsselte Nutzdaten speichern und übertragen, ohne regulär über die Entschlüsselungsschlüssel zu verfügen. Fachliche Berechnungen, die Klartext benötigen, sollen soweit möglich auf den berechtigten Endgeräten erfolgen.

### 11.4 Administrativer Zugriff und Wiederherstellung

Der Teamleiter darf Mitarbeiterpasswörter zurücksetzen und muss bei Ausfall, Krankheit oder Ausscheiden eines Mitarbeiters auf erforderliche dienstplanbezogene Daten zugreifen können.

Dafür ist ein kontrollierter administrativer Wiederherstellungs- bzw. Entschlüsselungsmechanismus vorzusehen:

- Der Zugriff ist ausdrücklich auszulösen und zu begründen.
- Er muss auf den notwendigen Umfang begrenzt sein.
- Jeder Zugriff wird protokolliert.
- Der betroffene Mitarbeiter wird über den Zugriff informiert.
- Die Benachrichtigung darf nicht durch den zugreifenden Teamleiter unterdrückt werden.
- Der Hosting-Anbieter darf nicht selbstständig auf diesen administrativen Schlüssel zugreifen können.

Passwörter werden nicht im Klartext gespeichert. Ein Zurücksetzen bedeutet die Vergabe bzw. Aktivierung eines neuen Zugangsmittels, nicht das Auslesen des bisherigen Passworts.

### 11.5 Wichtige technische Einschränkung

Eine absolute Garantie, dass ein Hosting-Anbieter niemals Klartext erlangen kann, ist bei einer Webanwendung besonders anspruchsvoll: Der Anbieter kontrolliert typischerweise die Auslieferung der Webdateien und könnte theoretisch manipulierten Programmcode ausliefern, der Daten oder Schlüssel abgreift.

Die Architektur muss dieses Bedrohungsmodell ausdrücklich berücksichtigen. Zu untersuchen sind unter anderem signierte und überprüfbare Software-Releases, eine vertrauenswürdige Auslieferung der Client-Anwendung, Schlüsselverwaltung außerhalb des Hostings sowie zusätzliche Schutzmöglichkeiten der späteren nativen Apps.

Die konkrete Sicherheitsarchitektur darf erst nach einer nachvollziehbaren Bedrohungsanalyse festgelegt werden. Es darf keine unbelegte Zusage gegeben werden, der Hosting-Anbieter könne technisch unter allen Umständen niemals Klartext sehen.

## 12. Plattform und technische Leitlinien

- Zuerst wird eine responsive Webanwendung entwickelt.
- Die Oberfläche soll auf Desktop, Tablet und Smartphone bedienbar sein.
- Später sollen native oder geeignete hybride Apps für Android und iOS hinzukommen.
- Webanwendung und Apps verwenden dieselbe zentrale API und dieselben fachlichen Regeln.
- Rollen und Berechtigungen müssen serverseitig und – soweit die Ende-zu-Ende-Verschlüsselung dies erfordert – zusätzlich in der Client-Anwendung konsistent umgesetzt werden.
- Die Architektur muss eine spätere externe Arbeitszeitkonto-Schnittstelle ermöglichen.
- Die technische Auswahl von Frameworks, Datenbank, Hosting und Kryptografie erfolgt erst nach Prüfung der Anforderungen und Sicherheitsziele.

## 13. Noch offene fachliche Entscheidungen

Folgende Punkte sind noch nicht abschließend festgelegt und dürfen bei der Implementierung nicht stillschweigend angenommen werden:

1. Genaue Teamgröße und Mitarbeiterdaten.
2. Arbeitszeitmodelle und Berechnung der monatlichen Sollstunden.
3. Regeln für Pausen, Ruhezeiten, maximale Arbeitszeiten und gesetzliche bzw. tarifliche Vorgaben.
4. Zuordnung eines Nachtdienstes zu einem Kalendertag und Behandlung von Feiertagen.
5. Konkrete Schichtvorlagen und Möglichkeit individueller Dienste.
6. Anzahl der monatlich zulässigen Blocktage und Vorlaufzeit.
7. Regeln bei Konflikten durch Schichttausch oder Blocktage.
8. Welche Konflikte eine Veröffentlichung verhindern und welche nur Warnungen auslösen.
9. Benachrichtigungskanäle und sichere Wiederherstellung.
10. Technische Ausgestaltung der administrativen Entschlüsselung und des unabhängigen Zugriffsprotokolls.
11. Anforderungen an Datenschutz, Aufbewahrungsfristen und Löschung.
12. Schnittstelle zu einem möglicherweise bereits vorhandenen Arbeitszeitkonto.

## 14. Vorgeschlagene Umsetzungsreihenfolge

1. Fachkonzept vervollständigen und offene Regeln klären.
2. Bedrohungsmodell und Sicherheitsarchitektur entwerfen und überprüfen.
3. Datenmodell, Rollenmodell und API spezifizieren.
4. Grundlegende Webanwendung mit Anmeldung und Mitarbeiterverwaltung erstellen.
5. Schichtmodelle und Dienstplaneditor implementieren.
6. Vorausplanung, abschnittsweise Veröffentlichung und Monatsübersichten ergänzen.
7. Änderungsanträge, Abwesenheiten, Blocktage und Schichttausch umsetzen.
8. Protokollierung und Benachrichtigungen integrieren.
9. Sicherheitsprüfung und Tests durchführen.
10. Erst danach die Smartphone-Apps auf derselben API aufbauen.

---

**Leitprinzip:** Die fachlichen Regeln, insbesondere Mindestbesetzung, Genehmigungsabläufe, Blocktage, Schichttausch, Rollen und Sicherheitsanforderungen, müssen zentral und nachvollziehbar umgesetzt werden. Die Weboberfläche und spätere Apps sind unterschiedliche Zugänge zu derselben Anwendung.
