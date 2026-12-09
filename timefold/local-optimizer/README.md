# Lokaler Timefold-Dienstplanoptimierer

Dieses eigenständige Maven-Projekt wird lokal unter Windows ausgeführt. Es verändert keine Dateien der bestehenden PHP-Anwendung und greift nicht direkt auf die Manitu-Datenbank zu.

## Zielablauf

1. Die PHP-Anwendung stellt einen JSON-Export der für die Jahresplanung benötigten Daten bereit.
2. Der Export wird unter `input/planung.json` abgelegt.
3. Timefold berechnet lokal einen Jahresplan.
4. Das Programm schreibt einen Ergebnisbericht und eine SQL-Datei nach `output/`.
5. Die SQL-Datei wird geprüft und anschließend über phpMyAdmin importiert.

## Voraussetzungen

- Windows 10 oder 11
- JDK 21 (JAVA_HOME muss gesetzt sein)
- Apache Maven 3.9 oder neuer

## Start

Im Verzeichnis `timefold/local-optimizer`:

```bat
run.bat
```

Alternativ:

```bash
mvn clean package
java -jar target/local-optimizer.jar input/planung.json output
```

## Datenaustausch

Der JSON-Export enthält ausschließlich die für die Optimierung notwendigen Daten. Keine Passwörter, E-Mail-Adressen, internen Abwesenheitsnotizen oder sonstige nicht benötigte personenbezogene Angaben exportieren.

Das konkrete JSON-Schema und der SQL-Export werden in den nächsten Entwicklungsschritten an die vorhandenen Tabellen und fachlichen Regeln angepasst.

## Sicherheit beim Import

Die erzeugte SQL-Datei ist zunächst ein Vorschlag. Sie wird nicht automatisch ausgeführt. Vor dem Import:

- Datenbank sichern.
- Team und Planungsjahr kontrollieren.
- Ergebnisbericht auf harte Regelverletzungen prüfen.
- SQL-Datei auf Plausibilität prüfen.

Der Import darf nur die neu erzeugten Dienste des ausgewählten Teams und Jahres betreffen. Bestehende Abwesenheiten, Benutzer, Vertragsstunden und andere Teams bleiben unangetastet.

## Projektstatus

Derzeit wird die lokale Projektstruktur vorbereitet. Die vollständige Abbildung der Planungsregeln und der Import wird schrittweise ergänzt und getestet, bevor die SQL-Datei für einen echten Datenbankimport freigegeben wird.
