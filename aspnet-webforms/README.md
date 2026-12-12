# ASP.NET Web Forms – zweite Anwendung

Dieses Verzeichnis enthält die eigenständige Microsoft/.NET-Ausführung der Dienstplananwendung. Die PHP-Anwendung im Repository-Root bleibt davon getrennt und weiterhin die Manitu-Ausführung.

## Technische Ausgangsannahme

Da im Zielumfeld bereits `.aspx`-Seiten verwendet werden, beginnt diese Ausführung bewusst mit **klassischem ASP.NET Web Forms auf .NET Framework 4.8**. ASP.NET Core kann bestehende Web-Forms-Seiten nicht direkt ausführen. Die Zielversion 4.8 ist zunächst eine Entwicklungsannahme und muss anhand des tatsächlichen Windows-/IIS-Servers sowie der installierten .NET-Framework-Version bestätigt werden.

Diese Anwendung ist kein PHP-Add-on und wird nicht auf dem Manitu-PHP-Webspace ausgeführt. Sie benötigt eine Windows-Serverumgebung mit IIS und ASP.NET/.NET Framework-Unterstützung.

## Projektstatus

Das Projektgerüst und die erste unabhängige Fachschicht sind angelegt. Es gibt bereits C#-Domänenmodelle für Personen, Dienste, Abwesenheiten, Vertragsstunden und Planungskonflikte sowie einen Prüfdienst für Vorschauen. Der Prüfdienst sammelt Kollisionen, statt einen Vorschlag beim ersten Problem abzubrechen. Er erkennt auch Überschneidungen mit vorhandenen Diensten, damit eine spätere Übernahme nichts stillschweigend überschreibt. Für das Poolmodell gibt es bereits einen konfigurierbaren Generator, der tägliche Schichtvorlagen einschließlich Nachtdiensten über Mitternacht in offene Dienste umsetzt. Ein Windows-Build und paketfreie .NET-Regressionstests sind in GitHub Actions eingerichtet.

Noch fehlen:
- Anmeldung, Sitzungsverwaltung und Rollen-/Team-Berechtigungen;
- konkrete Datenbankprovider und ein bestätigtes Zielschema;
- die beiden Rotationsgeneratoren und der Blockgenerator;
- kontrollierte, transaktionale Übernahme einer Vorschau;
- Mitarbeiter-, Teamleitungs-, Kalender-, Monitoring- und Verwaltungsoberflächen.

Die vorhandene PHP-Anwendung ist die fachliche Referenz. Funktionen werden schrittweise portiert und anhand gemeinsamer fachlicher Testfälle abgeglichen. Die PHP-Dateien werden dabei nicht in dieses Projekt eingebunden oder verändert.

## Verbindliche fachliche Parität

Die .NET-Ausführung muss dieselben fachlichen Regeln und Ergebnisse wie die PHP-Ausführung abbilden:
- vier Jahresplanungsvarianten: zwei Rotationsmodelle, ein Blockmodell und ein Poolmodell;
- Vorschau, Bewertung, Auswahl und kontrollierte Übernahme;
- Konflikte mit Datum und nachvollziehbarem Grund anzeigen; fachliche Konflikte dürfen die gesamte Vorschau nicht verwerfen;
- keine stillschweigende Überschreibung vorhandener Dienste;
- Vertragsstunden mit Gültig-ab-Monat-Historie und Beschäftigungsumfang;
- mehrtägige Abwesenheiten;
- Ruhezeit-/Besetzungsprüfung, Monatsstatus, Frei-Anträge, Diensttausch und Monitoring;
- Teamleitung kann – sofern dem jeweiligen Modell zugeordnet – selbst Dienste übernehmen.

Die maßgeblichen Anforderungen stehen in `../docs/fachkonzept.md`. Die gemeinsame .NET-Vorschauprüfung liegt in `Services/PlanningPreviewService.cs`; die Domänenmodelle und die Vertragsstundenhistorie liegen unter `Domain/`.

## Datenbank

Der Datenbankserver im Zielumfeld ist noch nicht bekannt. Deshalb wird noch kein SQL-Server-Schema und kein Datenbankprovider als verbindlich festgelegt. Die Datenzugriffsschicht soll providerneutral über ADO.NET abstrahiert werden. Nach Klärung des vorhandenen Datenbankservers werden Provider, Schema, Transaktionen, Datentypen und Integrationstests festgelegt.

Es wird keine Verbindung zur bestehenden Manitu-Working-Datenbank vorausgesetzt. Beide Anwendungen sind eigenständige Deployments; eine gemeinsame Datenbank wird erst nach einer ausdrücklichen Architekturentscheidung vorgesehen.

## Nächste technische Klärung

Vor der produktiven Datenzugriffsschicht benötigen wir:
1. Windows Server-Version;
2. IIS-Version;
3. installierte .NET-Framework-Version(en);
4. Bestätigung, ob die vorhandenen `.aspx`-Seiten tatsächlich ASP.NET Web Forms mit Code-behind sind;
5. Datenbanktyp und Version sowie die Frage, ob die bestehende Datenbank weiterverwendet werden soll.

Bis dahin bleibt das Projektgerüst bewusst klein und enthält keine Annahmen über produktive Zugangsdaten oder Serverkonfiguration.
