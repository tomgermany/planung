# Mobiles Dienstplanungstool – Testprotokoll

Stand: 14.12.2026

Dieses Dokument hält manuell durchgeführte Funktionstests auf einem Android-Gerät fest. Es beschreibt den bestätigten Funktionsstand, nicht die vollständige Abnahme aller denkbaren Sonderfälle.

## Erfolgreich getestete Funktionen

### Anmeldung und Sitzung

- Anmeldung mit Benutzername/E-Mail und Passwort.
- Optionale biometrische Entsperrung.
- Gespeicherte Sitzung kann nach einem vollständigen Neustart der App biometrisch wiederhergestellt werden.
- Die Entscheidung, ob biometrische Entsperrung bzw. „Angemeldet bleiben“ verwendet wird, liegt beim Anwender.

### Dienstplan und Kalender

- Monatskalender wird angezeigt.
- Mitarbeiterfarben und persönliche Dienste werden korrekt dargestellt.
- Wechsel zwischen Monaten funktioniert.
- Wechsel zwischen persönlicher und Teamansicht funktioniert.
- Der Status des ausgewählten Monats wird unter der Monatsüberschrift als farbiges Badge angezeigt:
  - Entwurf
  - Bearbeitung
  - Fertig

### Frei beantragen

- Frei kann aus den Tagesdetails für einen eigenen Dienst beantragt werden.
- Die Anfrage wird an die bestehende PHP-Anwendung übermittelt.
- Die Anfrage erscheint dort und kann von der Teamleitung bearbeitet werden.
- Nach Genehmigung wird die Änderung im mobilen Dienstplan sichtbar.

### Diensttausch – Ende-zu-Ende-Test

Der Tausch wurde praktisch mit mehreren Rollen getestet:

1. Ein Mitarbeiter wählt in den Tagesdetails einen eigenen Dienst über die Aktion „Tausch“ aus.
2. Anschließend wird der gewünschte Tauschdienst direkt im Teamkalender per Klick ausgewählt.
3. Das Tauschangebot wird an den betroffenen Mitarbeiter übermittelt und ist dort angekommen.
4. Die Teamleitung setzt den Tausch in der Webanwendung um.
5. Der geänderte Dienstplan wird anschließend auch in der mobilen App korrekt angezeigt.

**Ergebnis:** Der vollständige Ablauf vom mobilen Tauschangebot über die Rückmeldung des Mitarbeiters bis zur Umsetzung durch die Teamleitung und Aktualisierung des mobilen Dienstplans wurde erfolgreich bestätigt.


### Kalenderexport und Teilen einzelner Dienste

Die Export- und Teilen-Funktionen wurden nach dem Einbau auf einem Android-Gerät praktisch getestet:

- Jeder Anwender kann den persönlichen Monatsdienstplan als iCal-Datei exportieren.
- Zusätzlich kann ausschließlich die Teamleitung den gesamten Team-Monatsdienstplan als iCal-Datei exportieren.
- In den Tagesdetails kann jeder Anwender einen einzelnen Dienst teilen.
- Für einen einzelnen Dienst stehen drei Formate zur Auswahl: Text, Bild und PDF.
- Die Formatauswahl erfolgt über ein eigenes Auswahlfenster mit direkt antippbaren Schaltflächen; eine Texteingabe oder zusätzliche OK-Bestätigung ist nicht erforderlich.
- Die Dateien bzw. der Text werden über die native Android-Teilen-Funktion an die verfügbaren Apps übergeben.

**Ergebnis:** Der Anwender hat die Export- und Teilen-Funktionen einschließlich der überarbeiteten direkten Formatauswahl erfolgreich getestet und bestätigt.

### Vorgänge und Monatsfilter

- Die Vorgangsübersicht zeigt Frei-Anträge, Tauschangebote und Dienstplanänderungen für den im Kalender ausgewählten Monat.
- Persönliche Abwesenheiten werden unabhängig vom ausgewählten Monat für das gesamte Kalenderjahr angezeigt.
- Die Teamleitung kann zwischen den eigenen Dienstplanänderungen und den Änderungen des Teams unterscheiden.

**Ergebnis:** Die monatsbezogene Anzeige der Vorgänge und die jahresweite Abwesenheitsübersicht wurden im mobilen Client erfolgreich geprüft.

## Architekturhinweis

Die mobile App verwendet für Frei-Anträge und Diensttausche die vorhandenen PHP-API-Endpunkte. Die PHP-Anwendung bleibt maßgeblich für Berechtigungen, Prüfungen und Geschäftsregeln. Die mobile App bildet diese Regeln nicht eigenständig nach.

## Abgrenzung

Die hier aufgeführten Punkte sind manuell auf einem Android-Gerät bestätigte Abläufe. Sie ersetzen keine systematische Prüfung aller Randfälle und keine gesonderte iOS-Abnahme.
