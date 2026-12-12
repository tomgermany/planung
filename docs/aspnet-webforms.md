# Zweite Ausführung: ASP.NET Web Forms

**Status:** Projektgerüst angelegt; noch keine fachlich nutzbare Anwendung.  
**Ziel:** Eigenständige Microsoft-/Windows-Ausführung neben der PHP-Anwendung.

## 1. Ausgangslage und Technologieentscheidung

Im vorgesehenen Zielumfeld werden bereits Seiten mit der Endung .aspx verwendet. Deshalb wird zunächst klassisches ASP.NET Web Forms angenommen. Das Projektgerüst unter aspnet-webforms zielt vorläufig auf .NET Framework 4.8 und verwendet C# mit Code-behind.

Diese Entscheidung ist bewusst vorläufig: Eine .aspx-Datei allein beweist noch nicht, dass die vorhandenen Seiten Web Forms mit serverseitigen Web-Controls und Code-behind verwenden. Ebenso sind Windows-Server-Version, IIS-Version und installierte .NET-Framework-Version noch unbekannt.

ASP.NET Core ist nicht kompatibel mit klassischen Web-Forms-Seiten. Ein späterer Wechsel zu ASP.NET Core wäre eine eigenständige Migration der Oberfläche und darf nicht stillschweigend mit der vorhandenen .aspx-Anwendung gleichgesetzt werden.

## 2. Eigenständigkeit

Die beiden Anwendungen bleiben getrennt:

| Bereich | PHP-Ausführung | ASP.NET-Ausführung |
|---|---|---|
| Projektpfad | Repository-Root | aspnet-webforms/ |
| Laufzeit | PHP 8.2+ | ASP.NET Web Forms / .NET Framework (vorläufig 4.8) |
| Hosting | Manitu Shared Hosting | Windows Server / IIS (noch zu bestätigen) |
| Datenzugriff | PDO | ADO.NET (Provider noch offen) |
| Konfiguration | lokale PHP-Konfiguration | separate .NET-Konfiguration / geschützte Serverkonfiguration |
| Deployment | PHP-Webroot | IIS-Webanwendung |

Die ASP.NET-Anwendung bindet keine PHP-Dateien ein und benötigt weder PHP noch Node.js. Die PHP-Anwendung wird durch die neue Ausführung nicht ersetzt oder verändert.

Eine gemeinsame Datenbank ist nicht vorausgesetzt. Insbesondere wird die bestehende Manitu-Working-Datenbank nicht automatisch mit dem Microsoft-Server verbunden. Datenbanktyp, Hosting, Netzwerkzugriff und gewünschte Trennung müssen zuerst geklärt werden.

## 3. Gemeinsame fachliche Grundlage

Das Fachkonzept in fachkonzept.md bleibt die gemeinsame fachliche Referenz. Die ASP.NET-Ausführung muss die gleichen fachlichen Ergebnisse liefern wie die PHP-Ausführung. Dazu gehören insbesondere:

- zwei Rotationsmodelle, ein Blockmodell und ein Poolmodell;
- modellunabhängige Jahresvorschau, Bewertung, Auswahl und kontrollierte Übernahme;
- Konflikte mit Datum und nachvollziehbarem Grund; fachliche Konflikte dürfen die gesamte Vorschau nicht verwerfen;
- keine stillschweigende Überschreibung vorhandener Dienste;
- Beschäftigungsumfang und Vertragssollstunden mit Gültig-ab-Monat-Historie;
- mehrtägige Abwesenheiten;
- Ruhezeit- und Besetzungsprüfung;
- Monatsstatus, Frei-Anträge und Diensttausch;
- Monitoring, Druckansicht und iCalendar-Export;
- Teamleitung als regulär planbare Person, sofern das jeweilige Modell sie einbezieht.

Die Portierung erfolgt fachlich serviceorientiert. Für beide Anwendungen werden gemeinsame, synthetische Eingabe-/Erwartungsfälle gepflegt. Ein bloß ähnliches Aussehen der Oberfläche genügt nicht als Nachweis der Parität.

## 4. Datenzugriff

Der Datenzugriff wird über eine klar abgegrenzte ADO.NET-Schicht implementiert. Fachliche Services sollen nicht direkt an SQL-Server-spezifische Syntax oder an einen konkreten Provider gekoppelt werden.

Erst nach Kenntnis der vorhandenen Datenbank wird entschieden, ob ein SQL-Server-Provider, MySQL-/MariaDB-Provider oder ein anderer Provider benötigt wird. Danach werden Schema, Datentypen, Indizes, Constraints, Transaktionsverhalten, Sperrkonzept und Integrationstests festgelegt.

Es werden keine SQL-Schema-Dateien erzeugt, die einen nicht bestätigten Datenbanktyp nur scheinbar unterstützen. Ebenso werden keine Zugangsdaten oder Servernamen im Repository abgelegt.

## 5. Sicherheit

Die ASP.NET-Ausführung erhält eine eigenständige Sicherheitsimplementierung. Die Sicherheitsmaßnahmen der PHP-Version werden nicht automatisch durch das Projektgerüst übernommen.

Vor einer produktiven Nutzung sind mindestens erforderlich:
- sichere Passwortspeicherung mit einem aktuellen, geeigneten Password-Hasher;
- serverseitige Sitzungen und sichere Cookie-Einstellungen;
- Schutz vor CSRF, XSS, SQL-Injection und Session-Fixation;
- Login-Rate-Limiting und sichere Passwort-Wiederherstellung;
- team- und objektbezogene Autorisierung bei jedem Datenzugriff;
- Auditierung sensibler Änderungen;
- sichere Geheimnisverwaltung außerhalb des Repositories;
- HTTPS, Backup-/Restore-Prüfung und unabhängiger Sicherheitsreview.

## 6. Aktueller Projektumfang

Angelegt sind das klassische Web-Forms-Projekt, eine minimale Startseite, Global.asax und eine vorläufige Web.config. Zusätzlich existiert eine erste eigenständige C#-Fachschicht mit Domänenmodellen, effektiver Vertragsstundenauflösung und einer Vorschauprüfung für ungültige Intervalle, fehlende Teamzugehörigkeit, Doppelbelegung, Abwesenheitskollisionen, Besetzungslücken und Überschneidungen mit bereits gespeicherten Diensten. Konflikte werden gesammelt; der Vorschlag bleibt auswertbar. Der erste konkrete Generator erzeugt Pooldienste aus konfigurierbaren Schichtvorlagen und behandelt Nachtdienste über Mitternacht korrekt. Noch offene Pooldienste werden als solche ausgewiesen und nicht fälschlich als fehlende Dienstvorlage behandelt.

Ein paketfreies .NET-Regressionstestprojekt prüft Vertragsstundenhistorie, Nachtdienste über Mitternacht, Besetzungslücken, Abwesenheitskollisionen und Doppelbelegungen. GitHub Actions kompiliert die Web-Forms-Anwendung und führt diese Tests auf einem Windows-Runner aus.

Noch nicht implementiert sind Anmeldung, produktiver Datenbankzugriff, die beiden Rotationsgeneratoren, der Blockgenerator, kontrollierte transaktionale Übernahme, vollständige Dienstplanoberflächen, Teamverwaltung, Monitoring und API. Das Projekt ist daher weiterhin nicht produktiv einsetzbar.

## 7. Benötigte Angaben aus der Zielumgebung

Vor der nächsten Implementierungsstufe sind folgende technische Angaben einzuholen:

1. Exakte Windows-Server-Version.
2. Exakte IIS-Version.
3. Installierte .NET-Framework-Version(en), insbesondere ob .NET Framework 4.8 verfügbar ist.
4. Ob die vorhandenen .aspx-Seiten ASP.NET Web Forms sind (z. B. Code-behind-Dateien .aspx.cs und serverseitige Controls).
5. Datenbanktyp und Version.
6. Ob die neue Anwendung eine eigene Datenbank erhalten soll oder ob eine vorhandene Datenbank vorgesehen ist.
7. Ob auf dem Zielserver zusätzliche Komponenten installiert werden dürfen.

Sobald diese Informationen vorliegen, wird das Projektziel bestätigt oder angepasst, bevor Datenbankschema und Deployment festgelegt werden.
